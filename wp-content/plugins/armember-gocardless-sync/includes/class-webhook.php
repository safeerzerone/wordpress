<?php
/**
 * Event-driven updates without a second webhook endpoint.
 *
 * The official WooCommerce GoCardless plugin verifies the webhook signature and then processes the payload through
 * the Action Scheduler action "woocommerce_gocardless_process_webhook_payload_async". This plugin listens to the same
 * action (after the official handler) and only QUEUES a reconcile of the affected member. It never trusts the status
 * in the payload: the reconciler re-reads the payment from GoCardless, so repeated deliveries are harmless.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Webhook {

	public static function hooks() {
		add_action( 'woocommerce_gocardless_process_webhook_payload_async', array( __CLASS__, 'on_payload' ), 20, 1 );
	}

	public static function on_payload( $payload ) {
		if ( ! is_array( $payload ) || empty( $payload['events'] ) || Scheduler::dependencies() ) {
			return;
		}
		$store = new Wp_Store();
		foreach ( $payload['events'] as $e ) {
			if ( ! is_array( $e ) || ( isset( $e['resource_type'] ) ? $e['resource_type'] : '' ) !== 'payments' || empty( $e['links']['payment'] ) ) {
				continue;
			}
			$pid = preg_replace( '/[^A-Za-z0-9]/', '', (string) $e['links']['payment'] );
			$m   = self::members_for_payment( $pid, $store );
			if ( ! $m ) {
				$store->add_audit( array( 'execution_id' => 0, 'user_id' => 0, 'plan_id' => 0, 'gc_payment_id' => $pid, 'result' => 'webhook_event_unmatched', 'error_type' => 'matching', 'message' => 'No ARMember member could be linked to this GoCardless payment event.' ) );
				continue;
			}
			foreach ( $m as $row ) {
				Scheduler::enqueue_member( $row[0], $row[1], 'webhook' );
			}
		}
	}

	/** @return array[] [ [user_id, plan_id], ... ] */
	private static function members_for_payment( $gc_payment_id, Wp_Store $store ) {
		$row = $store->payment( $gc_payment_id );
		if ( $row ) {
			return array( array( (int) $row['user_id'], (int) $row['plan_id'] ) );
		}
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$ids = wc_get_orders( array( 'limit' => 1, 'return' => 'ids', 'meta_key' => '_gocardless_payment_id', 'meta_value' => $gc_payment_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( empty( $ids ) ) {
			return array();
		}
		$o   = wc_get_order( $ids[0] );
		$uid = $o ? (int) $o->get_customer_id() : 0;
		if ( ! $uid && $o && $o->get_billing_email() ) {
			$u   = get_user_by( 'email', $o->get_billing_email() );
			$uid = $u ? (int) $u->ID : 0;
		}
		if ( ! $uid ) {
			return array();
		}
		$out = array();
		foreach ( Eligibility::plans_for( $uid, Settings::get() ) as $p ) {
			$out[] = array( $uid, $p['plan_id'] );
		}
		return $out;
	}
}
