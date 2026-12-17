<?php
/**
 * Holds ARMember's own failed-payment cron off members this plugin is monitoring.
 *
 * ARMember's cron (arm_handle_failed_payment_for_subscription_plan) fails a manual subscription 24 hours after its
 * due date: it writes a failed payment-log row, advances the cycle and suspends the plan. A BACS payment can still be
 * pending then. Only the members marked guard=1 in this plugin's table are held; all other members and gateways run
 * exactly as before, and ARMember's recurring functionality stays enabled.
 *
 * Mechanism (no ARMember file is modified):
 *  - manual_subscription: while that single cron callback runs, reads of the guarded member's arm_user_plan_{id}
 *    meta report a next-due date that is not yet overdue. The cron only writes back inside its overdue branch, so
 *    nothing stored is altered. The stored value is untouched everywhere else.
 *  - auto_debit_subscription: ARMember's documented veto filter arm_auto_debit_skip_failed_payment.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Failure_Guard {

	const CRON_HOOK = 'arm_handle_failed_payment_for_subscription_plan';

	/** @var array Request cache: "uid:pid" => bool. */
	private static $cache = array();
	private static $active = false;

	public static function hooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'begin' ), 1 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'end' ), PHP_INT_MAX );
		add_filter( 'arm_auto_debit_skip_failed_payment', array( __CLASS__, 'skip_auto_debit' ), 10, 4 );
	}

	public static function forget( $uid, $pid ) {
		unset( self::$cache[ $uid . ':' . $pid ] );
	}

	public static function is_guarded( $uid, $pid ) {
		$k = $uid . ':' . $pid;
		if ( ! isset( self::$cache[ $k ] ) ) {
			global $wpdb;
			$t = Installer::t( 'members' );
			self::$cache[ $k ] = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT guard FROM {$t} WHERE user_id = %d AND plan_id = %d", $uid, $pid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return self::$cache[ $k ];
	}

	public static function begin() {
		if ( ! Settings::get()['guard_enabled'] ) {
			return;
		}
		self::$active = true;
		add_filter( 'get_user_metadata', array( __CLASS__, 'shield_meta' ), 10, 5 );
	}

	public static function end() {
		self::$active = false;
		remove_filter( 'get_user_metadata', array( __CLASS__, 'shield_meta' ), 10 );
	}

	/**
	 * @param mixed $value Null to continue with the normal read.
	 */
	public static function shield_meta( $value, $user_id, $meta_key, $single, $meta_type = 'user' ) {
		if ( null !== $value || ! self::$active || ! $single || ! is_string( $meta_key ) || 0 !== strpos( $meta_key, 'arm_user_plan_' ) ) {
			return $value;
		}
		if ( ! preg_match( '/^arm_user_plan_(\d+)$/', $meta_key, $m ) || ! self::is_guarded( (int) $user_id, (int) $m[1] ) ) {
			return $value;
		}
		remove_filter( 'get_user_metadata', array( __CLASS__, 'shield_meta' ), 10 );
		$real = get_user_meta( $user_id, $meta_key, true );
		add_filter( 'get_user_metadata', array( __CLASS__, 'shield_meta' ), 10, 5 );
		if ( is_array( $real ) && ! empty( $real['arm_next_due_payment'] ) && (int) $real['arm_next_due_payment'] + DAY_IN_SECONDS <= current_time( 'timestamp' ) ) {
			$real['arm_next_due_payment'] = current_time( 'timestamp' ) + 2 * DAY_IN_SECONDS;
		}
		return array( $real );
	}

	public static function skip_auto_debit( $skip, $user_id, $plan_id, $plan_data = array() ) {
		return $skip || ( Settings::get()['guard_enabled'] && self::is_guarded( (int) $user_id, (int) $plan_id ) );
	}
}
