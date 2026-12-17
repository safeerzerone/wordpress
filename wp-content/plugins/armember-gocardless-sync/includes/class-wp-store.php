<?php
/**
 * WordPress implementation of the Store port, plus the queries the admin dashboard needs.
 * Database errors are raised as Sync_Exception('database'): they are never a payment outcome.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wp_Store implements Store {

	const PAYMENT_COLS = array(
		'gc_payment_id', 'user_id', 'plan_id', 'gc_customer_id', 'gc_mandate_id', 'gc_subscription_id', 'wc_order_id', 'cycle_key', 'cycle_type',
		'amount', 'currency', 'charge_ts', 'payment_kind', 'scheme', 'gc_status', 'arm_status', 'arm_log_id', 'success_applied', 'recovered',
		'completed_before', 'needs_review', 'review_reason', 'failure_reason', 'sync_error', 'status_changed_ts', 'last_checked',
	);
	const MEMBER_COLS = array(
		'user_id', 'plan_id', 'state', 'reason', 'gc_customer_id', 'gc_mandate_id', 'gc_subscription_id', 'schedule_state', 'link_source', 'guard',
		'guard_reason', 'pending_count', 'review_count', 'last_status', 'last_error', 'review_note', 'next_due_ts', 'last_checked',
	);

	private function check( $ok ) {
		global $wpdb;
		if ( false === $ok || '' !== (string) $wpdb->last_error ) {
			throw new Sync_Exception( 'Database error: ' . Logger::redact( $wpdb->last_error ), 'database' );
		}
	}

	private static function pick( array $row, array $cols ) {
		return array_intersect_key( $row, array_flip( $cols ) );
	}

	public function payment( $gc_payment_id ) {
		global $wpdb;
		$t   = Installer::t( 'payments' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE gc_payment_id = %s", $gc_payment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->check( null === $row && '' !== $wpdb->last_error ? false : true );
		return $row ? $row : null;
	}

	public function save_payment( array $row ) {
		global $wpdb;
		$t   = Installer::t( 'payments' );
		$now = time();
		$d   = self::pick( $row, self::PAYMENT_COLS );
		$d['updated_ts'] = $now;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE gc_payment_id = %s", $d['gc_payment_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $id ) {
			$this->check( $wpdb->update( $t, $d, array( 'id' => $id ) ) );
			return;
		}
		$d['created_ts'] = $now;
		$res             = $wpdb->insert( $t, $d );
		if ( false === $res && false !== stripos( (string) $wpdb->last_error, 'duplicate' ) ) {
			// Concurrent insert of the same GoCardless payment: the UNIQUE key wins, update instead.
			$wpdb->last_error = '';
			unset( $d['created_ts'] );
			$this->check( $wpdb->update( $t, $d, array( 'gc_payment_id' => $d['gc_payment_id'] ) ) );
			return;
		}
		$this->check( $res );
	}

	public function add_history( $gc_payment_id, $previous, $new, $source, $execution_id ) {
		global $wpdb;
		$this->check( $wpdb->insert( Installer::t( 'history' ), array(
			'gc_payment_id' => $gc_payment_id, 'previous_status' => $previous, 'new_status' => $new, 'source' => $source,
			'execution_id' => (int) $execution_id, 'created_ts' => time(),
		) ) );
	}

	public function add_audit( array $e ) {
		global $wpdb;
		$e['message']    = Logger::redact( isset( $e['message'] ) ? $e['message'] : '' );
		$e['created_ts'] = time();
		$wpdb->insert( Installer::t( 'audit' ), $e ); // An audit write failure must not abort reconciliation.
	}

	public function member_state( $user_id, $plan_id ) {
		global $wpdb;
		$t   = Installer::t( 'members' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d AND plan_id = %d", $user_id, $plan_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	public function save_member_state( array $s ) {
		global $wpdb;
		$t = Installer::t( 'members' );
		$d = self::pick( $s, self::MEMBER_COLS );
		$d['updated_ts'] = time();
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id = %d AND plan_id = %d", $d['user_id'], $d['plan_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->check( $id ? $wpdb->update( $t, $d, array( 'id' => $id ) ) : $wpdb->insert( $t, $d ) );
		Failure_Guard::forget( $d['user_id'], $d['plan_id'] );
	}

	public function other_owner( $customer_id, $user_id ) {
		global $wpdb;
		$t = Installer::t( 'members' );
		$o = (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_gocardless_customer_id' AND meta_value = %s AND user_id <> %d LIMIT 1", $customer_id, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $o ) {
			return $o;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$t} WHERE gc_customer_id = %s AND user_id <> %d AND plan_id > 0 AND state NOT IN ('investigate') LIMIT 1", $customer_id, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// ---- runs ---------------------------------------------------------------------------------------------

	public function create_run( $trigger ) {
		global $wpdb;
		$now = time();
		$wpdb->insert( Installer::t( 'runs' ), array( 'trigger_type' => $trigger, 'status' => 'running', 'started_ts' => $now, 'last_activity_ts' => $now ) );
		return (int) $wpdb->insert_id;
	}

	public function run( $id ) {
		global $wpdb;
		$t = Installer::t( 'runs' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function bump_run( $id, array $add ) {
		global $wpdb;
		$t   = Installer::t( 'runs' );
		$set = array( 'last_activity_ts = %d' );
		$arg = array( time() );
		foreach ( array( 'members_checked', 'payments_checked', 'updated', 'pending', 'failed', 'skipped', 'errors' ) as $k ) {
			if ( ! empty( $add[ $k ] ) ) {
				$set[] = "{$k} = {$k} + %d";
				$arg[] = (int) $add[ $k ];
			}
		}
		$arg[] = (int) $id;
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET " . implode( ', ', $set ) . ' WHERE id = %d', $arg ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function end_run( $id, $status, $note = '' ) {
		global $wpdb;
		$wpdb->update( Installer::t( 'runs' ), array( 'status' => $status, 'ended_ts' => time(), 'note' => $note ), array( 'id' => (int) $id ) );
	}

	// ---- queries for scheduler and dashboard -------------------------------------------------------------

	/** Members worth checking first: anything pending, flagged, errored, guarded with open items, or due soon. */
	public function priority_members( $after_id, $limit, $due_before ) {
		global $wpdb;
		$t = Installer::t( 'members' );
		return $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$t} WHERE id > %d AND plan_id > 0 AND (state IN ('pending','attention','error') OR pending_count > 0 OR (next_due_ts > 0 AND next_due_ts <= %d)) ORDER BY id ASC LIMIT %d",
			$after_id, $due_before, $limit
		), ARRAY_A );
	}

	public function checked_since( $user_id, $plan_id, $ts ) {
		global $wpdb;
		$t = Installer::t( 'members' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id = %d AND plan_id = %d AND last_checked >= %d", $user_id, $plan_id, $ts ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function count( $table, $where = '1=1', array $args = array() ) {
		global $wpdb;
		$t   = Installer::t( $table );
		$sql = "SELECT COUNT(*) FROM {$t} WHERE {$where}";
		return (int) $wpdb->get_var( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function rows( $table, $where, array $args, $order, $limit, $offset ) {
		global $wpdb;
		$t   = Installer::t( $table );
		$sql = "SELECT * FROM {$t} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
		$args[] = (int) $limit;
		$args[] = (int) $offset;
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function purge( $days ) {
		global $wpdb;
		$cut = time() - (int) $days * 86400;
		foreach ( array( 'audit', 'history' ) as $t ) {
			$tbl = Installer::t( $t );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$tbl} WHERE created_ts < %d", $cut ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}
}

/** Redacts secrets from anything stored or shown. */
final class Logger {
	public static function redact( $text ) {
		$text = preg_replace( '/Bearer\s+[A-Za-z0-9_\-\.=]+/i', 'Bearer [redacted]', (string) $text );
		$text = preg_replace( '/\b(live|sandbox)_[A-Za-z0-9_\-]{12,}\b/', '[redacted]', $text );
		return $text;
	}
}
