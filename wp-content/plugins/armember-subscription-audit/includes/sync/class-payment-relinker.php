<?php
/**
 * Re-attaches the EXISTING ARMember payment history of a deleted/re-created member to the new member.
 *
 * Situation: the member's WordPress user was deleted (e.g. via SQL) and re-imported, so the old
 * <prefix>arm_payment_log rows still carry the OLD arm_user_id, which no longer exists in wp_users ("orphans").
 *
 * Rules (this is the ONLY place that writes to the ARMember payment log, and it writes ONE column):
 *   - only rows whose arm_user_id has no wp_users row (never another existing member's history),
 *   - only rows for this plan (or no plan) that match the member by payer e-mail OR by a recovered gateway
 *     reference (subscription / customer / profile id) in arm_token / arm_transaction_id,
 *   - only on explicit administrator confirmation, only the rows the admin ticked and that still qualify,
 *   - arm_user_id only: amounts, dates, tokens, statuses and every other column are untouched,
 *   - idempotent (re-linked rows are no longer orphans), re-read verified, before/after audited.
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Payment_Relinker {

	const MAX = 50;

	/** @var Payment_History */
	private $history;

	public function __construct( Payment_History $history ) {
		$this->history = $history;
	}

	/** Gateway references of the member's assessment (local values only: plan meta / WooCommerce / confirmed input). */
	public static function refs_from_assessment( $a ) {
		$refs = array();
		foreach ( array( 'stripe_customer_id', 'wc_stripe_customer_id', 'stripe_subscription_id', 'paypal_profile_id' ) as $k ) {
			if ( is_array( $a ) && ! empty( $a['fields'][ $k ]['values'] ) ) {
				foreach ( (array) $a['fields'][ $k ]['values'] as $v ) {
					if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
						$refs[ trim( (string) $v ) ] = true;
					}
				}
			}
		}
		return array_keys( $refs );
	}

	/**
	 * Orphaned payment-log rows that belong to this member.
	 *
	 * @return array[] { log_id, old_user_id, plan_id, gateway, amount, date, status, reason }
	 */
	public function candidates( $user_id, $plan_id, array $refs, $email ) {
		global $wpdb;
		$user_id = absint( $user_id );
		$plan_id = absint( $plan_id );
		$email   = strtolower( trim( (string) $email ) );
		$refs    = array_values( array_filter( array_map( 'strval', $refs ), function ( $r ) {
			return (bool) preg_match( '/^(?:cus_|sub_|I-)[A-Za-z0-9]+$/', $r );
		} ) );
		if ( ! $user_id || ! $this->history->is_available() ) {
			return array();
		}
		$t     = $this->history->table();
		$has   = function ( $c ) {
			return $this->history->has_column( $c );
		};
		$conds = array();
		$args  = array();
		if ( '' !== $email && $has( 'arm_payer_email' ) ) {
			$conds[] = 'LOWER(l.`arm_payer_email`) = %s';
			$args[]  = $email;
		}
		if ( $refs ) {
			$ph = implode( ',', array_fill( 0, count( $refs ), '%s' ) );
			if ( $has( 'arm_token' ) ) {
				$conds[] = "l.`arm_token` IN ({$ph})";
				$args    = array_merge( $args, $refs );
			}
			if ( $has( 'arm_transaction_id' ) ) {
				$conds[] = "l.`arm_transaction_id` IN ({$ph})";
				$args    = array_merge( $args, $refs );
			}
		}
		if ( ! $conds ) {
			return array();
		}
		$opt = array();
		foreach ( array( 'arm_payment_gateway', 'arm_token', 'arm_transaction_id', 'arm_payer_email', 'arm_amount', 'arm_payment_date', 'arm_transaction_status' ) as $c ) {
			if ( $has( $c ) ) {
				$opt[] = 'l.`' . $c . '`';
			}
		}
		$sel  = 'l.`arm_log_id`, l.`arm_user_id`, l.`arm_plan_id`' . ( $opt ? ', ' . implode( ', ', $opt ) : '' );
		$sql  = "SELECT {$sel} FROM `{$t}` l LEFT JOIN `{$wpdb->users}` u ON u.`ID` = l.`arm_user_id` WHERE u.`ID` IS NULL AND l.`arm_user_id` <> %d AND l.`arm_plan_id` IN (%d, 0) AND (" . implode( ' OR ', $conds ) . ') ORDER BY l.`arm_log_id` DESC LIMIT ' . (int) self::MAX;
		$args = array_merge( array( $user_id, $plan_id ), $args );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$why = array();
			if ( '' !== $email && isset( $r['arm_payer_email'] ) && strtolower( trim( (string) $r['arm_payer_email'] ) ) === $email ) {
				$why[] = 'payer e-mail';
			}
			foreach ( array( 'arm_token', 'arm_transaction_id' ) as $c ) {
				if ( isset( $r[ $c ] ) && in_array( (string) $r[ $c ], $refs, true ) ) {
					$why[] = $c . ' ' . $r[ $c ];
				}
			}
			$out[] = array(
				'log_id'      => (int) $r['arm_log_id'],
				'old_user_id' => (int) $r['arm_user_id'],
				'plan_id'     => (int) $r['arm_plan_id'],
				'gateway'     => isset( $r['arm_payment_gateway'] ) ? (string) $r['arm_payment_gateway'] : '',
				'amount'      => isset( $r['arm_amount'] ) ? (string) $r['arm_amount'] : '',
				'date'        => isset( $r['arm_payment_date'] ) ? (string) $r['arm_payment_date'] : '',
				'status'      => isset( $r['arm_transaction_status'] ) ? (string) $r['arm_transaction_status'] : '',
				'reason'      => implode( ', ', $why ),
			);
		}
		return $out;
	}

	/**
	 * @param int[] $log_ids Rows the administrator ticked (each is re-validated against candidates()).
	 * @return array { moved: int, skipped: int, error: string }
	 */
	public function relink( $user_id, $plan_id, array $refs, $email, array $log_ids, Logger $log ) {
		global $wpdb;
		$out     = array( 'moved' => 0, 'skipped' => 0, 'error' => '' );
		$allowed = array();
		foreach ( $this->candidates( $user_id, $plan_id, $refs, $email ) as $c ) {
			$allowed[ $c['log_id'] ] = $c;
		}
		$t = $this->history->table();
		foreach ( array_unique( array_map( 'absint', $log_ids ) ) as $id ) {
			if ( ! isset( $allowed[ $id ] ) ) {
				++$out['skipped'];
				$log->write( 'Payment history re-link', Status::STEP_SKIPPED, 'Log #' . $id . ' is not an orphaned row matching this member; left unchanged.', (string) $id );
				continue;
			}
			$old = $allowed[ $id ]['old_user_id'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $t, array( 'arm_user_id' => (int) $user_id ), array( 'arm_log_id' => $id, 'arm_user_id' => $old ), array( '%d' ), array( '%d', '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$now = (int) $wpdb->get_var( $wpdb->prepare( "SELECT `arm_user_id` FROM `{$t}` WHERE `arm_log_id` = %d", $id ) );
			if ( $now === (int) $user_id ) {
				++$out['moved'];
				$log->change( 'arm_payment_log #' . $id . ' → arm_user_id', (string) $old, (string) $user_id, 'relink_payment_history' );
				$log->write( 'Payment history re-link', Status::STEP_COMPLETED, 'Log #' . $id . ' (' . $allowed[ $id ]['reason'] . ') re-attached from former user #' . $old . '; re-read and confirmed.', (string) $id );
			} else {
				++$out['skipped'];
				$out['error'] = 'Log #' . $id . ' could not be verified after saving.';
				$log->write( 'Payment history re-link', Status::STEP_FAILED, $out['error'], (string) $id );
			}
		}
		return $out;
	}
}
