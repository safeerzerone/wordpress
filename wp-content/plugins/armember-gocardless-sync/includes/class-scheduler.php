<?php
/**
 * Full run every 10 minutes, processed in Action Scheduler batches.
 *
 * Flow:   WP-Cron "armgcs_daily" (name kept from the old daily schedule)  ->  Scheduler::run_all()  (lock + run row + investigation pass)
 *         -> Action Scheduler "armgcs_batch" (phase "priority": pending/flagged/due members first; phase "sweep": every
 *            other eligible member by user id) -> "armgcs_finish".
 * Locking: one run at a time (atomic add_option lock with a TTL), plus a per-member lock so a webhook job, a manual
 * sync and the batch never process the same member together. Every step is idempotent, so an interrupted run can
 * simply be started again.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scheduler {

	const DAILY  = 'armgcs_daily';
	const BATCH  = 'armgcs_batch';
	const FINISH = 'armgcs_finish';
	const MEMBER = 'armgcs_member';
	const GROUP  = 'armgcs';
	const LOCK   = 'armgcs_run_lock';
	const EVERY  = 'armgcs_ten_minutes';

	public static function hooks() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( self::DAILY, array( __CLASS__, 'on_daily' ) );
		add_action( self::BATCH, array( __CLASS__, 'on_batch' ), 10, 3 );
		add_action( self::FINISH, array( __CLASS__, 'on_finish' ), 10, 1 );
		add_action( self::MEMBER, array( __CLASS__, 'on_member_job' ), 10, 3 );
	}

	// ---- schedule -----------------------------------------------------------------------------------------

	public static function cron_schedules( $schedules ) {
		$schedules[ self::EVERY ] = array( 'interval' => 600, 'display' => 'Every 10 minutes (GoCardless sync)' );
		return $schedules;
	}

	public static function schedule() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // Activation runs before hooks().
		wp_clear_scheduled_hook( self::DAILY );
		wp_schedule_event( time() + 60, self::EVERY, self::DAILY );
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::DAILY );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::BATCH, array(), self::GROUP );
		}
	}

	public static function on_daily() {
		// A long run can outlast the interval: leave it to finish without recording a "skipped" run.
		$lock = get_option( self::LOCK );
		if ( is_array( $lock ) && time() - (int) $lock['ts'] <= (int) Settings::get()['lock_ttl'] ) {
			return;
		}
		self::run_all( 'cron' );
	}

	// ---- run lifecycle ------------------------------------------------------------------------------------

	public static function dependencies() {
		$missing = array();
		if ( ! class_exists( 'ARM_Plan' ) || ! isset( $GLOBALS['arm_subscription_plans'] ) ) {
			$missing[] = 'ARMember Pro';
		}
		if ( ! class_exists( 'WC_GoCardless_API' ) ) {
			$missing[] = 'WooCommerce GoCardless gateway';
		}
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			$missing[] = 'Action Scheduler (WooCommerce)';
		}
		return $missing;
	}

	private static function acquire_lock( Wp_Store $store, $run_id ) {
		$ttl = (int) Settings::get()['lock_ttl'];
		for ( $i = 0; $i < 2; $i++ ) {
			if ( add_option( self::LOCK, array( 'run' => $run_id, 'ts' => time() ), '', 'no' ) ) {
				return true;
			}
			$cur = get_option( self::LOCK );
			if ( is_array( $cur ) && time() - (int) $cur['ts'] > $ttl ) {
				$store->end_run( (int) $cur['run'], 'interrupted', 'Lock expired; the run stopped unexpectedly and was superseded.' );
				delete_option( self::LOCK );
				continue;
			}
			return false;
		}
		return false;
	}

	/**
	 * Starts a full reconciliation. Returns the run id, or 0 when another run is active / dependencies are missing.
	 */
	public static function run_all( $trigger ) {
		if ( self::dependencies() ) {
			return 0;
		}
		$store  = new Wp_Store();
		$run_id = $store->create_run( $trigger );
		if ( ! self::acquire_lock( $store, $run_id ) ) {
			$store->end_run( $run_id, 'skipped', 'Another run is still in progress.' );
			return 0;
		}
		$store->purge( Settings::get()['log_retention_days'] );
		self::investigate_without_plan( $store );
		as_schedule_single_action( time(), self::BATCH, array( $run_id, 'priority', 0 ), self::GROUP );
		return $run_id;
	}

	private static function investigate_without_plan( Wp_Store $store ) {
		foreach ( Eligibility::without_plan( Settings::get() ) as $uid ) {
			$store->save_member_state( array(
				'user_id' => $uid, 'plan_id' => 0, 'state' => 'investigate', 'reason' => 'payment_method_without_arm_subscription',
				'guard' => 0, 'guard_reason' => '', 'last_checked' => time(), 'last_error' => '',
			) );
		}
	}

	public static function on_batch( $run_id, $phase, $cursor ) {
		$store = new Wp_Store();
		$run   = $store->run( $run_id );
		if ( ! $run || 'running' !== $run['status'] ) {
			return;
		}
		$s       = Settings::get();
		$started = time();
		$limit   = (int) $s['batch_size'];

		if ( 'priority' === $phase ) {
			$rows = $store->priority_members( (int) $cursor, $limit, time() + (int) $s['lookahead_days'] * DAY_IN_SECONDS );
			$broke = false;
			foreach ( $rows as $r ) {
				self::process_member( (int) $r['user_id'], (int) $r['plan_id'], 'cron', $run_id, $store );
				$cursor = (int) $r['id'];
				if ( time() - $started > 40 ) {
					$broke = true;
					break;
				}
			}
			$done = count( $rows ) < $limit && ! $broke;
			$next = array( $run_id, $done ? 'sweep' : 'priority', $done ? 0 : $cursor );
		} else {
			$users = Eligibility::user_batch( (int) $cursor, $limit );
			foreach ( $users as $uid ) {
				foreach ( Eligibility::plans_for( $uid, $s ) as $p ) {
					if ( ! $store->checked_since( $uid, $p['plan_id'], (int) $run['started_ts'] ) ) {
						self::process_member( $uid, $p['plan_id'], 'cron', $run_id, $store );
					} else {
						$store->bump_run( $run_id, array( 'skipped' => 1 ) );
					}
				}
				$cursor = $uid;
				if ( time() - $started > 40 ) {
					break;
				}
			}
			$more = count( $users ) >= $limit || time() - $started > 40;
			$next = $more ? array( $run_id, 'sweep', $cursor ) : null;
		}

		if ( $next ) {
			as_schedule_single_action( time() + 2, self::BATCH, $next, self::GROUP );
		} else {
			as_schedule_single_action( time() + 2, self::FINISH, array( $run_id ), self::GROUP );
		}
	}

	public static function on_finish( $run_id ) {
		$store = new Wp_Store();
		$run   = $store->run( $run_id );
		if ( ! $run || 'running' !== $run['status'] ) {
			return;
		}
		$store->end_run( $run_id, (int) $run['errors'] > 0 ? 'completed_with_errors' : 'completed' );
		delete_option( self::LOCK );
	}

	// ---- one member ---------------------------------------------------------------------------------------

	private static function member_lock( $uid, $pid ) {
		$name = 'armgcs_mlock_' . (int) $uid . '_' . (int) $pid;
		if ( add_option( $name, time(), '', 'no' ) ) {
			return $name;
		}
		if ( time() - (int) get_option( $name ) > 300 ) {
			update_option( $name, time(), false );
			return $name;
		}
		return '';
	}

	public static function reconciler( Wp_Store $store ) {
		$settings = Settings::get();
		$client   = Gc_Client::from_woocommerce( new Wp_Http(), $settings );
		if ( ! $client ) {
			return null;
		}
		return new Reconciler( $store, new Arm_Adapter(), new Gc_Directory( $client, $settings['scan_pages'] ), $settings );
	}

	/**
	 * @return array|null Summary, or null when the member was busy / GoCardless is not connected.
	 */
	public static function process_member( $uid, $pid, $source, $run_id, ?Wp_Store $store = null ) {
		$store = $store ? $store : new Wp_Store();
		$lock  = self::member_lock( $uid, $pid );
		if ( '' === $lock ) {
			return null;
		}
		try {
			$rec = self::reconciler( $store );
			if ( ! $rec ) {
				$store->add_audit( array( 'execution_id' => $run_id, 'user_id' => $uid, 'plan_id' => $pid, 'result' => 'sync_error', 'error_type' => 'auth', 'message' => 'GoCardless is not connected in the WooCommerce GoCardless settings.' ) );
				$store->bump_run( $run_id, array( 'errors' => 1 ) );
				return null;
			}
			$sum = $rec->reconcile_member( $uid, $pid, Hints::for_member( $uid ), $source, $run_id );
			$store->bump_run( $run_id, array(
				'members_checked' => 1, 'payments_checked' => $sum['payments'], 'updated' => $sum['applied'], 'pending' => $sum['pending'],
				'failed' => $sum['failed'], 'errors' => $sum['errors'],
			) );
			return $sum;
		} catch ( \Throwable $e ) {
			$store->add_audit( array( 'execution_id' => $run_id, 'user_id' => $uid, 'plan_id' => $pid, 'result' => 'sync_error', 'error_type' => $e instanceof Sync_Exception ? $e->error_type : 'armember', 'message' => $e->getMessage() ) );
			$store->bump_run( $run_id, array( 'errors' => 1 ) );
			return null;
		} finally {
			delete_option( $lock );
		}
	}

	/** Action Scheduler job: webhook event, manual sync or retry for one member. */
	public static function on_member_job( $uid, $pid, $source ) {
		$store  = new Wp_Store();
		$run_id = $store->create_run( 'member:' . $source );
		self::process_member( (int) $uid, (int) $pid, $source, $run_id, $store );
		$store->end_run( $run_id, 'completed' );
	}

	public static function enqueue_member( $uid, $pid, $source ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return false;
		}
		$args = array( (int) $uid, (int) $pid, (string) $source );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::MEMBER, $args, self::GROUP ) ) {
			return true;
		}
		as_enqueue_async_action( self::MEMBER, $args, self::GROUP );
		return true;
	}
}
