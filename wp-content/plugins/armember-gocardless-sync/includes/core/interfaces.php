<?php
/**
 * Ports used by the reconciler. The WordPress implementations live in includes/; tests use in-memory fakes.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Our own tables: payment mapping, history, audit, per-member state. */
interface Store {
	/** @return array|null */
	public function payment( $gc_payment_id );
	public function save_payment( array $row );
	public function add_history( $gc_payment_id, $previous, $new, $source, $execution_id );
	public function add_audit( array $entry );
	/** @return array|null */
	public function member_state( $user_id, $plan_id );
	public function save_member_state( array $state );
	/** @return int Another member (WP user id) this GoCardless customer is already linked to, or 0. */
	public function other_owner( $customer_id, $user_id );
}

/** Everything that touches ARMember. Uses ARMember's own functions; never raw plan-meta writes. */
interface Arm {
	/**
	 * @return array|null { gateway, mode, recurring, cancelled, completed, next_due, start, expire, suspended,
	 *                      primary_active, amount, currency, email }
	 */
	public function plan_state( $user_id, $plan_id );
	/** @return array[] Synthetic "Paid By system" failed rows: { id, date_ts, amount } */
	public function synthetic_failed( $user_id, $plan_id );
	/** @return array|null { id, status } */
	public function log_by_transaction( $transaction_id );
	/** @return array|null { id, status } The WooCommerce order's own payment-log row (initial payment). */
	public function log_by_order( $order_id, $user_id );
	/** @return int Log id; throws on failure. */
	public function insert_log( array $data );
	public function update_log( $log_id, array $fields );
	/** @return array { ok, error, changed } Applies one counted renewal through ARMember. */
	public function renew( $user_id, $plan_id, $preserve_suspension );
	/** @return array { ok, restored, why, error } Lifts a suspension that was caused by the synthetic failure, without counting the cycle again. */
	public function restore_after_recovery( $user_id, $plan_id );
}

/** Read-only GoCardless data. */
interface Gc_Source {
	/**
	 * @param array $hints { user_id, email, known_customer, user_meta_customer, order_customers_strong[], orders: { ids, mandates, payments, strong } }
	 * @return array { status: ok|none|multiple|error, customer_id, via, candidates[], error_type, message }
	 */
	public function resolve_customer( array $hints );
	/**
	 * @return array { ok, error_type, message, mandates[], subscriptions[], payments[] } Payments are normalised
	 *               ( id, status, amount, currency, charge_ts, created_ts, mandate, subscription, kind, scheme, description ).
	 */
	public function arrangement( $customer_id );
	/** @return string Failure / cancellation reason from the payment's events, or ''. */
	public function failure_reason( $payment_id );
}
