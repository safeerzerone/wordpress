<?php
/**
 * Pure decision rules: eligibility, cycle anchoring, failure-guard decision.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Policy {

	/** ARMember gateways that must never be touched by this plugin. */
	const EXCLUDED_GATEWAYS = array( 'stripe', 'paypal', 'authorize_net', '2checkout', 'bank_transfer' );

	/**
	 * Is this member/plan a GoCardless (or Pay by Bank) member?
	 *
	 * Uses the ARMember plan gateway, the payment-method metadata and GoCardless evidence together.
	 * "Ambiguous" labels (for example "Bank Direct Debit", which Stripe BACS members also carry) count only with GoCardless evidence.
	 *
	 * @param string   $gateway     arm_user_gateway.
	 * @param string[] $methods     Payment-method metadata values.
	 * @param bool     $gc_evidence _gocardless_customer_id user meta or GoCardless order meta present.
	 * @param array    $settings    method_labels, ambiguous_labels.
	 * @return array { eligible:bool, why:string }
	 */
	public static function eligibility( $gateway, array $methods, $gc_evidence, array $settings ) {
		$gateway = strtolower( trim( (string) $gateway ) );
		if ( 'gocardless' === $gateway ) {
			return array( 'eligible' => true, 'why' => 'gateway=gocardless' );
		}
		if ( in_array( $gateway, self::EXCLUDED_GATEWAYS, true ) ) {
			return array( 'eligible' => false, 'why' => 'other_gateway' );
		}
		$labels = array_map( 'strtolower', (array) $settings['method_labels'] );
		$amb    = array_map( 'strtolower', (array) $settings['ambiguous_labels'] );
		foreach ( $methods as $m ) {
			$m = strtolower( trim( (string) $m ) );
			if ( '' !== $m && in_array( $m, $labels, true ) ) {
				return array( 'eligible' => true, 'why' => 'method=' . $m );
			}
		}
		if ( $gc_evidence ) {
			return array( 'eligible' => true, 'why' => 'gocardless_evidence' );
		}
		foreach ( $methods as $m ) {
			if ( in_array( strtolower( trim( (string) $m ) ), $amb, true ) ) {
				return array( 'eligible' => false, 'why' => 'ambiguous_method_without_gocardless_evidence' );
			}
		}
		return array( 'eligible' => false, 'why' => 'not_gocardless' );
	}

	/**
	 * Attributes a payment to the nearest billing-cycle anchor within the window.
	 *
	 * @param int   $charge_ts Payment charge (or creation) time.
	 * @param array $anchors   List of { key, type: initial|open|synthetic, ts, [log_id] }.
	 * @param int   $window    Seconds.
	 * @return array|null
	 */
	public static function anchor_for( $charge_ts, array $anchors, $window ) {
		$best = null;
		$gap  = null;
		foreach ( $anchors as $a ) {
			if ( empty( $a['ts'] ) ) {
				continue;
			}
			$d = abs( (int) $charge_ts - (int) $a['ts'] );
			if ( $d <= $window && ( null === $gap || $d < $gap ) ) {
				$best = $a;
				$gap  = $d;
			}
		}
		return $best;
	}

	/**
	 * Failure guard: should ARMember's own failed-payment cron be held off for this member?
	 *
	 * Default is to protect (flag for review instead of suspending). Release requires an explicit setting, a confirmed
	 * GoCardless failure, no pending payment, and the configured grace period.
	 *
	 * @param array $settings guard_enabled, allow_failure_release, failure_grace_days.
	 * @param array $facts    error:bool, pending:bool, failure_ts:int (0 when none), now:int.
	 * @return array { guard:bool, reason:string }
	 */
	public static function guard( array $settings, array $facts ) {
		if ( empty( $settings['guard_enabled'] ) ) {
			return array( 'guard' => false, 'reason' => 'guard_disabled' );
		}
		if ( ! empty( $facts['error'] ) ) {
			return array( 'guard' => true, 'reason' => 'technical_error_not_a_payment_failure' );
		}
		if ( ! empty( $facts['pending'] ) ) {
			return array( 'guard' => true, 'reason' => 'payment_pending' );
		}
		$ts = (int) ( isset( $facts['failure_ts'] ) ? $facts['failure_ts'] : 0 );
		if ( $ts > 0 && ! empty( $settings['allow_failure_release'] ) && (int) $facts['now'] >= $ts + (int) $settings['failure_grace_days'] * 86400 ) {
			return array( 'guard' => false, 'reason' => 'confirmed_failure_after_grace' );
		}
		if ( $ts > 0 ) {
			return array( 'guard' => true, 'reason' => 'confirmed_failure_flagged_for_review' );
		}
		return array( 'guard' => true, 'reason' => 'no_confirmed_failure' );
	}
}
