<?php
/**
 * ARMember Pro 8.x adapter. All changes go through ARMember's own functions:
 *   - $arm_transaction->arm_add_transaction()                payment-log row (invoice id, hooks),
 *   - $arm_subscription_plans->arm_update_user_subscription() one counted renewal (cycle count, next due, expiry,
 *                                                              grace/suspension reset, hooks, e-mails).
 * The only direct SQL on an ARMember table is a targeted UPDATE of an existing payment-log row's status/ids
 * (ARMember itself does the same when a bank transfer is approved). Plan usermeta is never written directly,
 * except re-adding a suspension that ARMember's renewal would have lifted for an unrelated reason.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Arm_Adapter implements Arm {

	private function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'arm_payment_log';
	}

	private static function norm_status( $s ) {
		$s = strtolower( trim( (string) $s ) );
		$m = array( '0' => 'pending', '1' => 'success', '2' => 'canceled' );
		return isset( $m[ $s ] ) ? $m[ $s ] : $s;
	}

	public function plan_state( $user_id, $plan_id ) {
		global $arm_subscription_plans, $arm_payment_gateways;
		if ( ! is_object( $arm_subscription_plans ) || ! class_exists( 'ARM_Plan' ) ) {
			return null;
		}
		$ids = get_user_meta( $user_id, 'arm_user_plan_ids', true );
		if ( ! is_array( $ids ) || ! in_array( (int) $plan_id, array_map( 'intval', $ids ), true ) ) {
			return null;
		}
		$raw  = get_user_meta( $user_id, 'arm_user_plan_' . $plan_id, true );
		$pd   = shortcode_atts( $arm_subscription_plans->arm_default_plan_array(), is_array( $raw ) ? $raw : array() );
		$plan = new \ARM_Plan( 0 );
		if ( ! empty( $pd['arm_current_plan_detail'] ) ) {
			$plan->init( (object) $pd['arm_current_plan_detail'] );
		} else {
			$plan = new \ARM_Plan( $plan_id );
		}
		$rec  = $plan->is_recurring() ? $plan->prepare_recurring_data( $pd['arm_payment_cycle'] ) : array();
		$susp = get_user_meta( $user_id, 'arm_user_suspended_plan_ids', true );
		$u    = get_userdata( $user_id );
		return array(
			'gateway'        => strtolower( (string) $pd['arm_user_gateway'] ),
			'mode'           => (string) $pd['arm_payment_mode'],
			'recurring'      => $plan->is_recurring(),
			'cancelled'      => ! empty( $pd['arm_cencelled_plan'] ),
			'completed'      => (int) $pd['arm_completed_recurring'],
			'rec_time'       => isset( $rec['rec_time'] ) ? $rec['rec_time'] : '',
			'next_due'       => (int) $pd['arm_next_due_payment'],
			'start'          => (int) $pd['arm_start_plan'],
			'expire'         => (int) $pd['arm_expire_plan'],
			'suspended'      => is_array( $susp ) && in_array( (int) $plan_id, array_map( 'intval', $susp ), true ),
			'primary_active' => 1 === (int) get_user_meta( $user_id, 'arm_primary_status', true ),
			'amount'         => isset( $rec['amount'] ) ? (float) $rec['amount'] : 0.0,
			'currency'       => is_object( $arm_payment_gateways ) ? strtoupper( (string) $arm_payment_gateways->arm_get_global_currency() ) : '',
			'email'          => $u ? $u->user_email : '',
		);
	}

	public function synthetic_failed( $user_id, $plan_id ) {
		global $wpdb;
		$t    = $this->log_table();
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT arm_log_id, arm_payment_date, arm_amount FROM {$t} WHERE arm_user_id = %d AND arm_plan_id = %d AND LOWER(arm_transaction_status) = 'failed'
			 AND (arm_transaction_id IS NULL OR arm_transaction_id IN ('', '-')) AND arm_extra_vars LIKE %s ORDER BY arm_payment_date DESC LIMIT 20",
			$user_id, $plan_id, '%Paid By system%'
		), ARRAY_A );
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( 'id' => (int) $r['arm_log_id'], 'date_ts' => (int) strtotime( $r['arm_payment_date'] . ' UTC' ) ?: (int) strtotime( $r['arm_payment_date'] ), 'amount' => (float) $r['arm_amount'] );
		}
		return $out;
	}

	public function log_by_transaction( $transaction_id ) {
		global $wpdb;
		$t = $this->log_table();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT arm_log_id, arm_transaction_status FROM {$t} WHERE arm_transaction_id = %s LIMIT 1", $transaction_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $r ? array( 'id' => (int) $r['arm_log_id'], 'status' => self::norm_status( $r['arm_transaction_status'] ) ) : null;
	}

	public function log_by_order( $order_id, $user_id ) {
		global $wpdb;
		$t = $this->log_table();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT arm_log_id, arm_transaction_status FROM {$t} WHERE arm_transaction_id = %s AND arm_user_id = %d AND arm_payment_gateway = 'woocommerce' LIMIT 1", (string) $order_id, $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $r ? array( 'id' => (int) $r['arm_log_id'], 'status' => self::norm_status( $r['arm_transaction_status'] ) ) : null;
	}

	public function insert_log( array $data ) {
		global $arm_transaction;
		if ( ! is_object( $arm_transaction ) ) {
			throw new Sync_Exception( 'ARMember transaction class is not available.', 'armember' );
		}
		$u = get_userdata( $data['arm_user_id'] );
		$data['arm_payer_email']  = $u ? $u->user_email : '';
		$data['arm_extra_vars']   = maybe_serialize( $data['arm_extra_vars'] );
		$data['arm_is_trial']     = 0;
		$data['arm_display_log']  = 1;
		$id = $arm_transaction->arm_add_transaction( $data );
		if ( ! $id ) {
			throw new Sync_Exception( 'ARMember could not store the payment log row.', 'database' );
		}
		return (int) $id;
	}

	public function update_log( $log_id, array $fields ) {
		global $wpdb;
		$t   = $this->log_table();
		$old = $wpdb->get_row( $wpdb->prepare( "SELECT arm_transaction_status, arm_transaction_id, arm_payment_date, arm_extra_vars FROM {$t} WHERE arm_log_id = %d", $log_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $old ) {
			throw new Sync_Exception( 'ARMember payment-log row #' . (int) $log_id . ' no longer exists.', 'database' );
		}
		$note = isset( $fields['__extra_note'] ) ? (string) $fields['__extra_note'] : '';
		$gc   = isset( $fields['__gc'] ) ? (array) $fields['__gc'] : array();
		unset( $fields['__extra_note'], $fields['__gc'] );

		// Preserve the audit trail inside the row itself: what it was before this plugin touched it.
		$extra = maybe_unserialize( $old['arm_extra_vars'] );
		$extra = is_array( $extra ) ? $extra : array();
		$extra = array_merge( $extra, $gc );
		$extra['armgcs_history'][] = array( 'at' => gmdate( 'c' ), 'was_status' => $old['arm_transaction_status'], 'was_transaction_id' => $old['arm_transaction_id'], 'was_date' => $old['arm_payment_date'], 'note' => $note );
		$fields['arm_extra_vars'] = maybe_serialize( $extra );

		$allowed = array( 'arm_transaction_id', 'arm_token', 'arm_transaction_status', 'arm_payment_date', 'arm_amount', 'arm_currency', 'arm_extra_vars' );
		$data    = array_intersect_key( $fields, array_flip( $allowed ) );
		$res     = $wpdb->update( $t, $data, array( 'arm_log_id' => (int) $log_id ) );
		if ( false === $res ) {
			throw new Sync_Exception( 'Could not update the ARMember payment-log row: ' . Logger::redact( $wpdb->last_error ), 'database' );
		}
		return true;
	}

	/** ARMember would treat a finished term as a brand-new term; this plugin never starts one. */
	private function cycles_exhausted( array $st ) {
		return '' !== $st['rec_time'] && 'infinite' !== $st['rec_time'] && (int) $st['completed'] >= (int) $st['rec_time'];
	}

	public function renew( $user_id, $plan_id, $preserve_suspension ) {
		global $arm_subscription_plans;
		$before = $this->plan_state( $user_id, $plan_id );
		if ( ! $before ) {
			return array( 'ok' => false, 'error' => 'Member no longer holds the plan.', 'changed' => false );
		}
		if ( $this->cycles_exhausted( $before ) ) {
			return array( 'ok' => false, 'error' => 'All billing cycles are already completed; ARMember would start a new term. Manual review.', 'changed' => false );
		}
		ob_start();
		try {
			$arm_subscription_plans->arm_update_user_subscription( $user_id, $plan_id, '', false, 'success' );
		} catch ( \Throwable $e ) {
			ob_end_clean();
			return array( 'ok' => false, 'error' => 'ARMember renewal raised: ' . Logger::redact( $e->getMessage() ), 'changed' => false );
		}
		ob_end_clean();
		$after   = $this->plan_state( $user_id, $plan_id );
		$changed = $after && ( $after['completed'] !== $before['completed'] || $after['next_due'] !== $before['next_due'] || $after['expire'] !== $before['expire'] );
		if ( $preserve_suspension && $after && ! $after['suspended'] ) {
			$s   = get_user_meta( $user_id, 'arm_user_suspended_plan_ids', true );
			$s   = is_array( $s ) ? $s : array();
			$s[] = (int) $plan_id;
			update_user_meta( $user_id, 'arm_user_suspended_plan_ids', array_values( array_unique( $s ) ) );
		}
		return array( 'ok' => (bool) $changed, 'error' => $changed ? '' : 'ARMember made no change to the subscription.', 'changed' => (bool) $changed );
	}

	public function restore_after_recovery( $user_id, $plan_id ) {
		global $arm_subscription_plans;
		$st = $this->plan_state( $user_id, $plan_id );
		if ( ! $st ) {
			return array( 'ok' => false, 'restored' => false, 'why' => '', 'error' => 'Member no longer holds the plan.' );
		}
		$no = function ( $why ) {
			return array( 'ok' => true, 'restored' => false, 'why' => $why, 'error' => '' );
		};
		if ( ! $st['suspended'] ) {
			return array( 'ok' => true, 'restored' => true, 'why' => 'not_suspended', 'error' => '' ); // Nothing left to lift.
		}
		if ( ! $st['primary_active'] ) {
			return $no( 'member_inactive_for_another_reason' );
		}
		if ( $this->synthetic_failed( $user_id, $plan_id ) ) {
			return $no( 'other_unresolved_arm_failures' );
		}
		if ( $this->cycles_exhausted( $st ) || $st['next_due'] <= time() ) {
			return $no( 'cycle_state_needs_manual_review' );
		}
		// ARMember already counted the failed cycle (count + next due date). The 'failed' status makes
		// arm_update_user_subscription lift the suspension, reset grace and send the payment e-mail WITHOUT counting again.
		ob_start();
		try {
			$arm_subscription_plans->arm_update_user_subscription( $user_id, $plan_id, '', false, 'failed' );
		} catch ( \Throwable $e ) {
			ob_end_clean();
			return array( 'ok' => false, 'restored' => false, 'why' => '', 'error' => 'ARMember raised: ' . Logger::redact( $e->getMessage() ) );
		}
		ob_end_clean();
		$after = $this->plan_state( $user_id, $plan_id );
		if ( ! $after || $after['completed'] !== $st['completed'] || $after['next_due'] !== $st['next_due'] ) {
			return array( 'ok' => false, 'restored' => false, 'why' => '', 'error' => 'Cycle count or next payment date changed unexpectedly; review the member.' );
		}
		return array( 'ok' => true, 'restored' => ! $after['suspended'], 'why' => $after['suspended'] ? 'still_suspended' : '', 'error' => '' );
	}
}
