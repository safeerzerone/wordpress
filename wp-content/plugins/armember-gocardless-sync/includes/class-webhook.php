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
			if ( ! $m['members'] ) {
				$store->add_audit( array( 'execution_id' => 0, 'user_id' => 0, 'plan_id' => 0, 'gc_payment_id' => $pid, 'result' => 'webhook_event_unmatched', 'error_type' => $m['error_type'], 'message' => $m['message'] ) );
				continue;
			}
			foreach ( $m['members'] as $row ) {
				Scheduler::enqueue_member( $row[0], $row[1], 'webhook' );
			}
		}
	}

	/**
	 * A payment already synced keeps its member. Otherwise the member is the one whose ARMember (account) e-mail
	 * equals the GoCardless customer e-mail of the payment.
	 *
	 * @return array { members: [ [user_id, plan_id], ... ], error_type, message }
	 */
	private static function members_for_payment( $gc_payment_id, Wp_Store $store ) {
		$out = array( 'members' => array(), 'error_type' => 'matching', 'message' => '' );
		$row = $store->payment( $gc_payment_id );
		if ( $row ) {
			$out['members'][] = array( (int) $row['user_id'], (int) $row['plan_id'] );
			return $out;
		}
		$settings = Settings::get();
		$client   = Gc_Client::from_woocommerce( new Wp_Http(), $settings );
		if ( ! $client ) {
			return array_merge( $out, array( 'error_type' => 'auth', 'message' => 'GoCardless is not connected, so the payment could not be matched.' ) );
		}
		$found = ( new Gc_Directory( $client, $settings['scan_pages'] ) )->payment_email( $gc_payment_id );
		if ( '' !== $found['error_type'] ) {
			return array_merge( $out, array( 'error_type' => $found['error_type'], 'message' => $found['message'] ) );
		}
		if ( '' === $found['email'] ) {
			return array_merge( $out, array( 'message' => 'GoCardless has no customer e-mail for this payment.' ) );
		}
		$user = get_user_by( 'email', $found['email'] );
		if ( ! $user ) {
			return array_merge( $out, array( 'message' => 'No ARMember member has the same e-mail as the GoCardless customer of this payment.' ) );
		}
		foreach ( Eligibility::plans_for( (int) $user->ID, $settings ) as $p ) {
			$out['members'][] = array( (int) $user->ID, $p['plan_id'] );
		}
		if ( ! $out['members'] ) {
			$out['message'] = 'Member #' . (int) $user->ID . ' matches the GoCardless e-mail but has no eligible recurring plan.';
		}
		return $out;
	}
}
