<?php
/**
 * Collects the identifiers WordPress / WooCommerce already hold for a member (no GoCardless calls here).
 *
 * "strong" orders are those placed by this WordPress user. Orders found only through the billing e-mail are
 * "weak": they are accepted only when the GoCardless customer e-mail also matches.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Hints {

	public static function for_member( $user_id ) {
		$u     = get_userdata( $user_id );
		$email = $u ? strtolower( trim( $u->user_email ) ) : '';
		$meta  = get_user_meta( $user_id, '_gocardless_customer_id', true );
		$h     = array(
			'user_id'            => (int) $user_id,
			'email'              => $email,
			'user_meta_customer' => is_string( $meta ) ? trim( $meta ) : '',
			'orders'             => array( 'mandates' => array(), 'payments' => array(), 'by_payment' => array() ),
		);
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $h;
		}
		$strong_ids = (array) wc_get_orders( array( 'customer_id' => (int) $user_id, 'limit' => 50, 'return' => 'ids' ) );
		$weak_ids   = array();
		if ( '' !== $email ) {
			$weak_ids = array_diff( (array) wc_get_orders( array( 'billing_email' => $email, 'limit' => 50, 'return' => 'ids' ) ), $strong_ids );
		}
		foreach ( array( true => $strong_ids, false => $weak_ids ) as $is_strong => $ids ) {
			foreach ( $ids as $oid ) {
				$o = wc_get_order( $oid );
				if ( ! $o ) {
					continue;
				}
				$m = (string) $o->get_meta( '_gocardless_mandate_id' );
				$p = (string) $o->get_meta( '_gocardless_payment_id' );
				if ( '' !== $m ) {
					$h['orders']['mandates'][ $m ] = ! empty( $h['orders']['mandates'][ $m ] ) || (bool) $is_strong;
				}
				if ( '' !== $p ) {
					$h['orders']['payments'][ $p ] = ! empty( $h['orders']['payments'][ $p ] ) || (bool) $is_strong;
					$h['orders']['by_payment'][ $p ] = (int) $oid;
				}
			}
		}
		return $h;
	}
}
