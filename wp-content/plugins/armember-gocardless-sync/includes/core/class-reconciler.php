<?php
/**
 * Reconciles ONE ARMember member/plan with the member's existing GoCardless payments.
 *
 * Rules (see the plugin README):
 *  - GoCardless payment id is the primary key; a payment is mapped once and then only updated.
 *  - A pending payment is never treated as success and never causes a failure.
 *  - ARMember is changed only through the Arm port (its own functions). In "review mode" (write_enabled = 0)
 *    nothing is written to ARMember; only this plugin's own tables.
 *  - Technical errors (API, connection, database, ARMember call) are recorded separately from payment failures
 *    and never become a payment outcome.
 *  - When ownership or the billing cycle is not certain, the record is flagged for manual review, not updated.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sync_Exception extends \Exception {
	/** @var string database|armember|api */
	public $error_type;

	public function __construct( $message, $error_type = 'armember' ) {
		parent::__construct( $message );
		$this->error_type = $error_type;
	}
}

final class Reconciler {

	/** @var Store */
	private $store;
	/** @var Arm */
	private $arm;
	/** @var Gc_Source */
	private $gc;
	/** @var array */
	private $s;
	/** @var callable */
	private $clock;

	public function __construct( Store $store, Arm $arm, Gc_Source $gc, array $settings, $clock = null ) {
		$this->store = $store;
		$this->arm   = $arm;
		$this->gc    = $gc;
		$this->s     = $settings;
		$this->clock = $clock ? $clock : 'time';
	}

	private function now() {
		return (int) call_user_func( $this->clock );
	}

	/**
	 * @param array $hints  Member hints (see Gc_Source::resolve_customer).
	 * @return array Summary counters + final member state.
	 */
	public function reconcile_member( $uid, $pid, array $hints, $source, $exec ) {
		$sum  = array( 'payments' => 0, 'success' => 0, 'pending' => 0, 'failed' => 0, 'applied' => 0, 'flagged' => 0, 'errors' => 0, 'state' => 'ok' );
		$prev = $this->store->member_state( $uid, $pid );
		$plan = $this->arm->plan_state( $uid, $pid );
		$base = array(
			'user_id'      => (int) $uid,
			'plan_id'      => (int) $pid,
			'last_checked' => $this->now(),
			'next_due_ts'  => $plan ? (int) $plan['next_due'] : 0,
			'last_error'   => '',
		);
		if ( ! $plan ) {
			return $this->finish_member( $base, $sum, 'investigate', 'no_valid_arm_subscription', array(), $this->facts( false, false, 0 ) );
		}

		$hints['known_customer'] = $prev && ! empty( $prev['gc_customer_id'] ) ? $prev['gc_customer_id'] : '';
		$id = $this->gc->resolve_customer( $hints );
		if ( 'error' === $id['status'] ) {
			return $this->technical( $base, $sum, $exec, $uid, $pid, '', $id['error_type'], $id['message'] );
		}
		if ( 'none' === $id['status'] ) {
			return $this->finish_member( $base, $sum, 'investigate', 'no_gocardless_record', array(), $this->facts( false, false, 0 ) );
		}
		if ( 'multiple' === $id['status'] ) {
			return $this->finish_member( $base, $sum, 'investigate', 'multiple_possible_matches', array( 'review_note' => implode( ',', (array) $id['candidates'] ) ), $this->facts( false, false, 0 ) );
		}
		$cid = $id['customer_id'];
		if ( 'prior_mapping' !== $id['via'] ) {
			$other = $this->store->other_owner( $cid, $uid );
			if ( $other ) {
				// The customer is already linked to another member: never assign its payments to this one.
				return $this->finish_member( $base, $sum, 'investigate', 'customer_linked_to_other_member', array( 'review_note' => 'GoCardless customer ' . $cid . ' is linked to member #' . $other ), $this->facts( false, false, 0 ) );
			}
		}

		$arr = $this->gc->arrangement( $cid );
		if ( empty( $arr['ok'] ) ) {
			return $this->technical( $base, $sum, $exec, $uid, $pid, '', $arr['error_type'], $arr['message'] );
		}

		$schedule = $this->schedule_state( $arr );
		$info     = array(
			'gc_customer_id'     => $cid,
			'link_source'        => $id['via'],
			'schedule_state'     => $schedule['state'],
			'gc_mandate_id'      => $schedule['mandate'],
			'gc_subscription_id' => $schedule['subscription'],
		);

		$anchors = array();
		if ( ! empty( $plan['start'] ) ) {
			$anchors[] = array( 'key' => 'initial', 'type' => 'initial', 'ts' => (int) $plan['start'] );
		}
		if ( ! empty( $plan['next_due'] ) ) {
			$anchors[] = array( 'key' => 'due:' . gmdate( 'Y-m-d', (int) $plan['next_due'] ), 'type' => 'open', 'ts' => (int) $plan['next_due'] );
		}
		foreach ( $this->arm->synthetic_failed( $uid, $pid ) as $r ) {
			$anchors[] = array( 'key' => 'syn:' . $r['id'], 'type' => 'synthetic', 'ts' => (int) $r['date_ts'], 'log_id' => (int) $r['id'] );
		}

		$payments = $arr['payments'];
		usort( $payments, function ( $a, $b ) {
			return (int) $a['charge_ts'] <=> (int) $b['charge_ts'];
		} );

		// The earliest payment, created near the plan start AND placed through a WooCommerce order, is the sign-up (initial)
		// payment whatever its charge date. A payment with no order is never assumed to be the initial one: it is attributed by
		// its charge date, so a genuine first renewal can not be mistaken for it and silently skipped.
		$first_id = '';
		$first_ts = PHP_INT_MAX;
		foreach ( $payments as $p ) {
			$ts = $p['created_ts'] ? (int) $p['created_ts'] : (int) $p['charge_ts'];
			if ( $ts < $first_ts ) {
				$first_ts = $ts;
				$first_id = $p['id'];
			}
		}
		$hints['first_payment_id'] = $first_id;

		$facts = $this->facts( false, false, 0 );
		foreach ( $payments as $p ) {
			try {
				$this->sync_payment( $uid, $pid, $cid, $plan, $p, $anchors, $hints, $source, $exec, $sum, $facts );
			} catch ( Sync_Exception $e ) {
				$sum['errors']++;
				$facts['error'] = true;
				$this->audit( $exec, $uid, $pid, $p['id'], '', '', 'sync_error', $e->error_type, $e->getMessage() );
				$info['last_error'] = $e->getMessage();
			}
		}

		// An open schedule question: mandate (or nothing) but no recurring arrangement and a cycle close to due.
		$state  = 'ok';
		$reason = '';
		if ( in_array( $schedule['state'], array( 'mandate_only', 'none' ), true ) && $this->cycle_close( $plan ) ) {
			$state  = 'investigate';
			$reason = 'mandate_without_recurring_schedule';
		}
		if ( $sum['flagged'] > 0 && 'investigate' !== $state ) {
			$state  = 'attention';
			$reason = 'payments_flagged';
		}
		if ( $sum['pending'] > 0 && 'ok' === $state ) {
			$state = 'pending';
		}
		if ( ! empty( $facts['error'] ) ) {
			$state  = 'error';
			$reason = 'sync_error';
		}
		return $this->finish_member( array_merge( $base, $info ), $sum, $state, $reason, array(), $facts, $payments );
	}

	// ------------------------------------------------------------------------------------------------------

	private function sync_payment( $uid, $pid, $cid, array $plan, array $p, array $anchors, array $hints, $source, $exec, array &$sum, array &$facts ) {
		$sum['payments']++;
		$class = Gc_Status::classify( $p['status'] );
		$ex    = $this->store->payment( $p['id'] );
		$write = ! empty( $this->s['write_enabled'] );
		$now   = $this->now();

		if ( $ex && (int) $ex['user_id'] !== (int) $uid ) {
			$sum['flagged']++;
			$this->audit( $exec, $uid, $pid, $p['id'], '', $p['status'], 'conflict', 'matching', 'Payment is already mapped to member #' . (int) $ex['user_id'] . '; left untouched.' );
			return;
		}

		if ( $ex ) {
			$anchor = array( 'key' => $ex['cycle_key'], 'type' => $ex['cycle_type'], 'log_id' => (int) $ex['arm_log_id'] );
		} else {
			$window = (int) $this->s['match_window_days'] * 86400;
			$anchor = Policy::anchor_for( $p['charge_ts'] ? $p['charge_ts'] : $p['created_ts'], $anchors, $window );
			if ( ! empty( $plan['start'] ) && isset( $hints['first_payment_id'] ) && $hints['first_payment_id'] === $p['id'] && ! empty( $hints['orders']['by_payment'][ $p['id'] ] ) ) {
				$near = min( abs( (int) $p['created_ts'] - (int) $plan['start'] ), abs( (int) $p['charge_ts'] - (int) $plan['start'] ) );
				if ( $near <= $window ) {
					$anchor = array( 'key' => 'initial', 'type' => 'initial', 'ts' => (int) $plan['start'] );
				}
			}
		}

		$row = $ex ? $ex : array(
			'gc_payment_id' => $p['id'], 'user_id' => (int) $uid, 'plan_id' => (int) $pid, 'arm_log_id' => 0, 'success_applied' => 0,
			'recovered' => 0, 'arm_status' => '', 'needs_review' => 0, 'review_reason' => '', 'sync_error' => '', 'completed_before' => -1,
			'cycle_key' => '', 'cycle_type' => '', 'status_changed_ts' => 0, 'failure_reason' => '', 'wc_order_id' => 0,
		);
		$prev_status = $ex ? $ex['gc_status'] : '';
		$row         = array_merge( $row, array(
			'gc_customer_id' => $cid, 'gc_mandate_id' => $p['mandate'], 'gc_subscription_id' => $p['subscription'], 'amount' => $p['amount'],
			'currency' => $p['currency'], 'charge_ts' => (int) $p['charge_ts'], 'payment_kind' => $p['kind'], 'scheme' => $p['scheme'],
			'gc_status' => $p['status'], 'last_checked' => $now,
		) );
		if ( $prev_status !== $p['status'] ) {
			$row['status_changed_ts'] = $ex ? $now : min( $now, (int) $p['charge_ts'] ? (int) $p['charge_ts'] : $now );
			$this->store->add_history( $p['id'], $prev_status, $p['status'], $source, $exec );
		}
		if ( ! empty( $hints['orders']['by_payment'][ $p['id'] ] ) ) {
			$row['wc_order_id'] = (int) $hints['orders']['by_payment'][ $p['id'] ];
		}

		// Cycle / amount validation for payments seen for the first time.
		if ( ! $ex ) {
			$tol = (float) $this->s['amount_tolerance'];
			if ( ! $anchor ) {
				return $this->unmatched( $row, 'no_billing_cycle_match', $exec, $uid, $pid, $sum );
			}
			if ( ! empty( $plan['amount'] ) && abs( (float) $p['amount'] - (float) $plan['amount'] ) > $tol ) {
				return $this->unmatched( $row, 'amount_mismatch', $exec, $uid, $pid, $sum );
			}
			$row['cycle_key']  = $anchor['key'];
			$row['cycle_type'] = $anchor['type'];
		}

		$note = '';
		$row['sync_error'] = '';
		try {
		if ( Gc_Status::CLASS_PENDING === $class || Gc_Status::CLASS_UNKNOWN === $class ) {
			$sum['pending']++;
			$facts['pending'] = true;
			if ( Gc_Status::CLASS_UNKNOWN === $class ) {
				$row['needs_review']  = 1;
				$row['review_reason'] = 'unknown_gocardless_status:' . $p['status'];
				$sum['flagged']++;
			} else {
				$note = $this->on_pending( $row, $anchor, $p, $write, $hints );
			}
		} elseif ( Gc_Status::CLASS_SUCCESS === $class ) {
			$sum['success']++;
			$note = $this->on_success( $row, $anchor, $plan, $p, $write, $uid, $pid, $sum );
		} else {
			$sum['failed']++;
			$note = $this->on_failure( $row, $anchor, $class, $p, $write, $uid, $pid, $sum );
			if ( empty( $row['success_applied'] ) ) {
				$facts['failure_ts'] = max( (int) $facts['failure_ts'], (int) $row['status_changed_ts'] );
			}
		}
		} catch ( Sync_Exception $e ) {
			$row['sync_error'] = $e->getMessage();
			$this->store->save_payment( $row );
			throw $e;
		}

		$this->store->save_payment( $row );
		$this->audit( $exec, $uid, $pid, $p['id'], $prev_status, $p['status'], $write ? ( $note ? $note : 'synchronised' ) : 'review_mode: ' . $note, 'none', '' );
	}

	private function unmatched( array $row, $why, $exec, $uid, $pid, array &$sum ) {
		$row['cycle_type']    = 'unmatched';
		$row['needs_review']  = 1;
		$row['review_reason'] = $why;
		$this->store->save_payment( $row );
		$sum['flagged']++;
		$this->audit( $exec, $uid, $pid, $row['gc_payment_id'], '', $row['gc_status'], 'unmatched', 'matching', $why );
	}

	// ---- pending -----------------------------------------------------------------------------------------

	private function on_pending( array &$row, array $anchor, array $p, $write, array $hints ) {
		if ( ! $write ) {
			return 'would keep pending';
		}
		if ( empty( $row['arm_log_id'] ) ) {
			if ( 'synthetic' === $anchor['type'] ) {
				// ARMember already wrote a synthetic failure for this cycle; keep it until GoCardless confirms.
				$row['arm_log_id']    = (int) $anchor['log_id'];
				$row['needs_review']  = 1;
				$row['review_reason'] = 'pending_after_armember_failure';
				$row['arm_status']    = 'failed';
				return 'pending; ARMember failure record kept until confirmed';
			}
			if ( 'initial' === $anchor['type'] ) {
				$log = ! empty( $row['wc_order_id'] ) ? $this->arm->log_by_order( $row['wc_order_id'], $row['user_id'] ) : null;
				if ( $log ) {
					$row['arm_log_id'] = (int) $log['id'];
					$row['arm_status'] = $log['status'];
				}
				return 'initial payment pending';
			}
			$found = $this->arm->log_by_transaction( $p['id'] );
			if ( $found ) {
				$row['arm_log_id'] = (int) $found['id'];
			} else {
				$row['arm_log_id'] = $this->arm->insert_log( $this->log_data( $row, $p, 'pending' ) );
			}
		}
		$row['arm_status'] = 'pending';
		return 'pending';
	}

	// ---- success -----------------------------------------------------------------------------------------

	private function on_success( array &$row, array $anchor, array $plan, array $p, $write, $uid, $pid, array &$sum ) {
		if ( ! empty( $row['success_applied'] ) ) {
			if ( $write && ! empty( $row['arm_log_id'] ) && 'success' !== $row['arm_status'] ) {
				$this->arm->update_log( $row['arm_log_id'], array( 'arm_transaction_status' => 'success' ) );
				$row['arm_status'] = 'success';
			}
			return 'already applied';
		}
		if ( ! $write ) {
			return 'would apply confirmed payment (' . $anchor['type'] . ' cycle)';
		}
		$type = $anchor['type'];
		$log  = (int) $row['arm_log_id'];
		if ( ! $log ) {
			$by_txn = $this->arm->log_by_transaction( $p['id'] );
			$log    = $by_txn ? (int) $by_txn['id'] : 0;
		}

		if ( 'initial' === $type ) {
			if ( ! $log && ! empty( $row['wc_order_id'] ) ) {
				$o   = $this->arm->log_by_order( $row['wc_order_id'], $row['user_id'] );
				$log = $o ? (int) $o['id'] : 0;
			}
			if ( $log ) {
				$this->arm->update_log( $log, array( 'arm_transaction_status' => 'success' ) );
			} else {
				$log = $this->arm->insert_log( $this->log_data( $row, $p, 'success' ) );
			}
			$row['arm_log_id'] = $log;
			$row['arm_status'] = 'success';
			$row['success_applied'] = 1;
			$sum['applied']++;
			return 'initial payment confirmed (no renewal needed)';
		}

		if ( 'synthetic' === $type ) {
			$log = $log ? $log : (int) $anchor['log_id'];
			$this->arm->update_log( $log, $this->log_fields( $row, $p, 'success', 'Reconciled ARMember synthetic failure with GoCardless payment ' . $p['id'] ) );
			$row['arm_log_id']  = $log;
			$row['arm_status']  = 'success';
			$row['recovered']   = 1;
			$res                = $this->arm->restore_after_recovery( $uid, $pid );
			if ( empty( $res['ok'] ) ) {
				throw new Sync_Exception( 'Recovery failed: ' . $res['error'], 'armember' );
			}
			if ( empty( $res['restored'] ) ) {
				$row['needs_review']  = 1;
				$row['review_reason'] = 'recovered_not_unsuspended:' . $res['why'];
				$sum['flagged']++;
			}
			$row['success_applied'] = 1;
			$sum['applied']++;
			return 'synthetic failure reconciled' . ( ! empty( $res['restored'] ) ? '; membership restored' : '; ' . $res['why'] );
		}

		// Open cycle: payment log first, then one counted renewal through ARMember.
		if ( $log ) {
			$this->arm->update_log( $log, $this->log_fields( $row, $p, 'success', '' ) );
		} else {
			$log = $this->arm->insert_log( $this->log_data( $row, $p, 'success' ) );
		}
		$row['arm_log_id'] = $log;
		$row['arm_status'] = 'success';

		if ( (int) $row['completed_before'] >= 0 && (int) $plan['completed'] !== (int) $row['completed_before'] ) {
			// A previous attempt already advanced the cycle count; do not count it twice.
			$row['success_applied'] = 1;
			$row['needs_review']    = 1;
			$row['review_reason']   = 'verify_renewal_already_applied';
			$sum['flagged']++;
			return 'renewal already applied by an earlier attempt';
		}
		$row['completed_before'] = (int) $plan['completed'];
		$this->store->save_payment( $row ); // Persist the marker before the ARMember call.
		$preserve = ! empty( $plan['suspended'] );
		$res      = $this->arm->renew( $uid, $pid, $preserve );
		if ( empty( $res['ok'] ) ) {
			throw new Sync_Exception( 'Renewal not applied: ' . $res['error'], 'armember' );
		}
		$row['success_applied'] = 1;
		$sum['applied']++;
		return 'renewal applied' . ( $preserve ? ' (existing suspension kept: not caused by a synthetic failure)' : '' );
	}

	// ---- failure / cancellation / reversal ---------------------------------------------------------------

	private function on_failure( array &$row, array $anchor, $class, array $p, $write, $uid, $pid, array &$sum ) {
		if ( '' === (string) $row['failure_reason'] ) {
			$row['failure_reason'] = $this->gc->failure_reason( $p['id'] );
		}
		$row['needs_review']  = 1;
		$row['review_reason'] = ! empty( $row['success_applied'] ) ? 'reversal_after_success' : 'payment_' . $class;
		$sum['flagged']++;
		if ( ! $write ) {
			return 'would record ' . $class . ' (no membership change)';
		}
		$status = Gc_Status::to_arm( $class );
		$status = Gc_Status::CLASS_CANCEL === $class ? 'canceled' : $status;
		$extra  = 'GoCardless ' . $p['status'] . ( '' !== $row['failure_reason'] ? ': ' . $row['failure_reason'] : '' );
		$log    = (int) $row['arm_log_id'];
		if ( ! $log ) {
			$found = $this->arm->log_by_transaction( $p['id'] );
			$log   = $found ? (int) $found['id'] : 0;
		}
		if ( ! $log && 'synthetic' === $anchor['type'] ) {
			$log = (int) $anchor['log_id'];
		}
		if ( $log ) {
			$this->arm->update_log( $log, $this->log_fields( $row, $p, $status, $extra ) );
		} else {
			$log = $this->arm->insert_log( $this->log_data( $row, $p, $status, $extra ) );
		}
		$row['arm_log_id'] = $log;
		$row['arm_status'] = $status;
		// No suspension, no cycle change: the member is only flagged.
		return 'recorded ' . $class . '; flagged for review';
	}

	// ---- helpers -----------------------------------------------------------------------------------------

	private function log_data( array $row, array $p, $status, $extra = '' ) {
		return array(
			'arm_user_id' => (int) $row['user_id'], 'arm_plan_id' => (int) $row['plan_id'], 'arm_payment_gateway' => 'gocardless',
			'arm_payment_type' => 'subscription', 'arm_payment_mode' => 'manual_subscription', 'arm_token' => $p['id'],
			'arm_transaction_id' => $p['id'], 'arm_transaction_status' => $status,
			'arm_payment_date' => gmdate( 'Y-m-d H:i:s', $p['charge_ts'] ? (int) $p['charge_ts'] : (int) $p['created_ts'] ),
			'arm_amount' => (float) $p['amount'], 'arm_currency' => strtoupper( (string) $p['currency'] ),
			'arm_extra_vars' => array(
				'gocardless_payment_id' => $p['id'], 'gocardless_mandate_id' => $p['mandate'], 'gocardless_kind' => $p['kind'],
				'gocardless_status' => $p['status'], 'note' => $extra, 'synced_by' => 'armember-gocardless-sync',
			),
		);
	}

	/** Fields updated on an existing log row (only what reflects the GoCardless transaction). */
	private function log_fields( array $row, array $p, $status, $note ) {
		return array(
			'arm_transaction_id' => $p['id'], 'arm_token' => $p['id'], 'arm_transaction_status' => $status,
			'arm_payment_date' => gmdate( 'Y-m-d H:i:s', $p['charge_ts'] ? (int) $p['charge_ts'] : (int) $p['created_ts'] ),
			'arm_amount' => (float) $p['amount'], 'arm_currency' => strtoupper( (string) $p['currency'] ),
			'__extra_note' => $note, '__gc' => array( 'gocardless_payment_id' => $p['id'], 'gocardless_status' => $p['status'], 'gocardless_kind' => $p['kind'] ),
		);
	}

	private function schedule_state( array $arr ) {
		$mandate = '';
		foreach ( $arr['mandates'] as $m ) {
			if ( Gc_Status::mandate_usable( $m['status'] ) ) {
				$mandate = $m['id'];
			}
		}
		$sub = '';
		foreach ( $arr['subscriptions'] as $s ) {
			if ( Gc_Status::subscription_live( $s['status'] ) ) {
				$sub = $s['id'];
			}
		}
		$charges = array();
		foreach ( $arr['payments'] as $p ) {
			$charges[ gmdate( 'Y-m-d', $p['charge_ts'] ? (int) $p['charge_ts'] : (int) $p['created_ts'] ) ] = true;
		}
		if ( '' !== $sub ) {
			$state = 'subscription';
		} elseif ( count( $charges ) >= 2 ) {
			$state = 'payments_only'; // Payments exist on a recurring basis without a GoCardless subscription (created externally).
		} elseif ( '' !== $mandate ) {
			$state = 'mandate_only';
		} elseif ( $charges ) {
			$state = 'one_off_payments';
		} else {
			$state = 'none';
		}
		return array( 'state' => $state, 'mandate' => $mandate, 'subscription' => $sub );
	}

	private function cycle_close( array $plan ) {
		return ! empty( $plan['next_due'] ) && (int) $plan['next_due'] <= $this->now() + (int) $this->s['lookahead_days'] * 86400;
	}

	private function facts( $error, $pending, $failure_ts ) {
		return array( 'error' => $error, 'pending' => $pending, 'failure_ts' => $failure_ts, 'now' => $this->now() );
	}

	private function technical( array $base, array $sum, $exec, $uid, $pid, $payment, $type, $msg ) {
		$sum['errors']++;
		$this->audit( $exec, $uid, $pid, $payment, '', '', 'sync_error', $type, $msg );
		$base['last_error'] = $msg;
		return $this->finish_member( $base, $sum, 'error', $type, array(), $this->facts( true, false, 0 ) );
	}

	private function finish_member( array $state, array $sum, $st, $reason, array $extra, array $facts, array $payments = array() ) {
		$g = Policy::guard( $this->s, $facts );
		$latest = '';
		foreach ( $payments as $p ) {
			$latest = $p['status'];
		}
		$state = array_merge( $state, $extra, array(
			'state' => $st, 'reason' => $reason, 'guard' => $g['guard'] ? 1 : 0, 'guard_reason' => $g['reason'],
			'pending_count' => $sum['pending'], 'review_count' => $sum['flagged'], 'last_status' => $latest,
		) );
		$this->store->save_member_state( $state );
		$sum['state'] = $st;
		return $sum;
	}

	private function audit( $exec, $uid, $pid, $payment, $prev, $new, $result, $etype, $msg ) {
		$this->store->add_audit( array(
			'execution_id' => (int) $exec, 'user_id' => (int) $uid, 'plan_id' => (int) $pid, 'gc_payment_id' => (string) $payment,
			'previous_status' => (string) $prev, 'new_status' => (string) $new, 'result' => (string) $result, 'error_type' => (string) $etype,
			'message' => (string) $msg,
		) );
	}
}
