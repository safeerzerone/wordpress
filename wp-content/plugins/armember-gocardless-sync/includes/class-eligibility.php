<?php
/**
 * Finds eligible members: recurring, not cancelled, not expired, and a GoCardless / Pay by Bank payment method
 * (decided by Policy::eligibility from the plan gateway + payment-method metadata + GoCardless evidence).
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Eligibility {

	/** User-meta keys that carry the payment method label in this site's data. */
	public static function method_keys() {
		return apply_filters( 'armgcs_payment_method_meta_keys', array( 'selected_payment_method', 'payment_method_for_cms', 'order_payment_method' ) );
	}

	public static function methods( $user_id ) {
		$out = array();
		foreach ( self::method_keys() as $k ) {
			$v = get_user_meta( $user_id, $k, true );
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				$out[] = $v;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function gc_evidence( $user_id ) {
		$m = get_user_meta( $user_id, '_gocardless_customer_id', true );
		if ( is_string( $m ) && '' !== trim( $m ) ) {
			return true;
		}
		if ( function_exists( 'wc_get_orders' ) ) {
			$ids = wc_get_orders( array( 'customer_id' => (int) $user_id, 'limit' => 1, 'return' => 'ids', 'meta_key' => '_gocardless_payment_id', 'meta_compare' => 'EXISTS' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			return ! empty( $ids );
		}
		return false;
	}

	/**
	 * Eligible plans of one member.
	 *
	 * @return array[] { plan_id, why }
	 */
	public static function plans_for( $user_id, array $settings ) {
		global $arm_subscription_plans;
		$ids = get_user_meta( $user_id, 'arm_user_plan_ids', true );
		if ( ! is_array( $ids ) || ! is_object( $arm_subscription_plans ) ) {
			return array();
		}
		$out      = array();
		$methods  = self::methods( $user_id );
		$evidence = null;
		$adapter  = new Arm_Adapter();
		foreach ( $ids as $pid ) {
			$st = $adapter->plan_state( $user_id, (int) $pid );
			if ( ! $st || ! $st['recurring'] || $st['cancelled'] || ! in_array( $st['mode'], array( 'manual_subscription', 'auto_debit_subscription' ), true ) ) {
				continue;
			}
			if ( $st['expire'] > 0 && $st['expire'] < time() ) {
				continue; // Expired term: nothing recurring left to reconcile.
			}
			if ( null === $evidence ) {
				$evidence = self::gc_evidence( $user_id );
			}
			$d = Policy::eligibility( $st['gateway'], $methods, $evidence, $settings );
			if ( $d['eligible'] ) {
				$out[] = array( 'plan_id' => (int) $pid, 'why' => $d['why'] );
			}
		}
		return $out;
	}

	/** Next page of users holding any ARMember plan (keyset pagination on user id). */
	public static function user_batch( $after_id, $limit ) {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT u.ID FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} m ON m.user_id = u.ID
			 WHERE m.meta_key = 'arm_user_plan_ids' AND m.meta_value <> '' AND m.meta_value <> 'a:0:{}' AND u.ID > %d ORDER BY u.ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$after_id, $limit
		) ) );
	}

	/**
	 * Users with a GoCardless / Pay by Bank payment method but no ARMember plan: recorded for investigation only.
	 * No subscription is ever created for them.
	 */
	public static function without_plan( array $settings ) {
		global $wpdb;
		$labels = array_map( 'strtolower', (array) $settings['method_labels'] );
		$keys   = self::method_keys();
		if ( ! $labels || ! $keys ) {
			return array();
		}
		$kp = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$lp = implode( ',', array_fill( 0, count( $labels ), '%s' ) );
		$sql = "SELECT DISTINCT m.user_id FROM {$wpdb->usermeta} m
			WHERE m.meta_key IN ($kp) AND LOWER(m.meta_value) IN ($lp)
			AND NOT EXISTS (SELECT 1 FROM {$wpdb->usermeta} p WHERE p.user_id = m.user_id AND p.meta_key = 'arm_user_plan_ids' AND p.meta_value <> '' AND p.meta_value <> 'a:0:{}')
			LIMIT 500";
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $keys, $labels ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
