<?php
/**
 * The ONLY place that writes WooCommerce-side data: links an EXISTING Stripe customer id to the member's WordPress
 * user via the user option the WooCommerce Stripe gateway itself uses (_stripe_customer_id), so a later checkout
 * reuses that customer instead of creating a duplicate.
 *
 * Guarantees: strict id format, never overwrites a different existing value, idempotent, re-read verified and
 * audited (before/after). Creates nothing in Stripe and no WooCommerce payment token / order.
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wc_Writer {

	const RE_CUS = '/^cus_[A-Za-z0-9]+$/';

	/**
	 * @return array { applied: bool, skipped: string, verified: bool, error: string }
	 */
	public function link_customer( $user_id, $customer_id, Logger $log ) {
		$out = array( 'applied' => false, 'skipped' => '', 'verified' => false, 'error' => '' );
		if ( ! preg_match( self::RE_CUS, (string) $customer_id ) ) {
			$out['skipped'] = 'Not a valid Stripe customer id.';
			$log->write( 'WooCommerce customer link', Status::STEP_SKIPPED, $out['skipped'] );
			return $out;
		}
		$cur = get_user_option( '_stripe_customer_id', $user_id );
		$cur = is_string( $cur ) ? trim( $cur ) : '';
		if ( $cur === $customer_id ) {
			$out['verified'] = true;
			return $out; // Idempotent.
		}
		if ( '' !== $cur ) {
			$out['skipped'] = 'The WooCommerce user already has a different Stripe customer (' . $cur . '); never overwritten.';
			$log->write( 'WooCommerce customer link', Status::STEP_SKIPPED, $out['skipped'] );
			return $out;
		}
		update_user_option( $user_id, '_stripe_customer_id', $customer_id );
		$saved           = get_user_option( '_stripe_customer_id', $user_id );
		$out['applied']  = true;
		$out['verified'] = is_string( $saved ) && trim( $saved ) === $customer_id;
		$log->change( 'wc_stripe_customer_id @ user option _stripe_customer_id', '', $customer_id, 'sync_write' );
		$log->write( 'WooCommerce customer link', $out['verified'] ? Status::STEP_COMPLETED : Status::STEP_FAILED, $out['verified'] ? 'Existing Stripe customer linked to the WordPress user; re-read and confirmed.' : 'Re-read after saving did not match.', $customer_id );
		if ( ! $out['verified'] ) {
			$out['error'] = 'Saved WooCommerce customer link could not be verified.';
		}
		return $out;
	}
}
