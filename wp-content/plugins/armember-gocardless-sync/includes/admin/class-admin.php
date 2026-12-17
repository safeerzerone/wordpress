<?php
/**
 * ARMember -> GoCardless Sync admin page (capability manage_options; every action nonce-protected).
 * There is deliberately no action that creates a GoCardless payment, mandate or subscription.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {

	const SLUG = 'armgcs';
	const PER  = 25;

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 100 );
		add_action( 'admin_init', array( 'ARMGCS\\Installer', 'maybe_install' ) );
		foreach ( array( 'run_all', 'sync_member', 'sync_payment', 'retry_failed', 'save_settings' ) as $a ) {
			add_action( 'admin_post_armgcs_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function menu() {
		global $arm_slugs;
		$parent = ( isset( $arm_slugs ) && is_object( $arm_slugs ) && ! empty( $arm_slugs->main ) ) ? $arm_slugs->main : 'arm_manage_members';
		add_submenu_page( $parent, 'GoCardless Sync', 'GoCardless Sync', 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	// ---- actions ------------------------------------------------------------------------------------------

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'armgcs' ), 403 );
		}
		check_admin_referer( 'armgcs_' . $action );
	}

	private static function back( $tab, $msg, $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab, 'armgcs_msg' => rawurlencode( $msg ) ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_run_all() {
		self::guard( 'run_all' );
		$id = Scheduler::run_all( 'manual' );
		self::back( 'dashboard', $id ? 'Reconciliation started (run #' . $id . '). Batches are processed in the background.' : 'Not started: a run is already in progress or a required plugin is missing.' );
	}

	public static function handle_sync_member() {
		self::guard( 'sync_member' );
		$uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		$pid = isset( $_POST['plan_id'] ) ? (int) $_POST['plan_id'] : 0;
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'investigation';
		if ( ! $uid || ! $pid ) {
			self::back( $tab, 'This record has no ARMember subscription, so it cannot be synchronised.' );
		}
		$store  = new Wp_Store();
		$run_id = $store->create_run( 'manual-member' );
		$sum    = Scheduler::process_member( $uid, $pid, 'manual', $run_id, $store );
		$store->end_run( $run_id, null === $sum ? 'completed_with_errors' : 'completed' );
		self::back( $tab, null === $sum ? 'Member was busy or GoCardless is not connected. See the logs.' : sprintf( 'Synchronised: %d payment(s) checked, %d applied, %d pending, %d flagged, %d error(s).', $sum['payments'], $sum['applied'], $sum['pending'], $sum['flagged'], $sum['errors'] ) );
	}

	public static function handle_sync_payment() {
		self::guard( 'sync_payment' );
		$gc  = isset( $_POST['gc_payment_id'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_POST['gc_payment_id'] ) ) : '';
		$row = ( new Wp_Store() )->payment( $gc );
		if ( ! $row ) {
			self::back( 'transactions', 'Unknown payment.' );
		}
		$_POST['user_id'] = $row['user_id'];
		$_POST['plan_id'] = $row['plan_id'];
		$_POST['tab']     = 'transactions';
		self::handle_sync_member_inner( (int) $row['user_id'], (int) $row['plan_id'] );
	}

	private static function handle_sync_member_inner( $uid, $pid ) {
		$store  = new Wp_Store();
		$run_id = $store->create_run( 'manual-payment' );
		$sum    = Scheduler::process_member( $uid, $pid, 'manual', $run_id, $store );
		$store->end_run( $run_id, null === $sum ? 'completed_with_errors' : 'completed' );
		self::back( 'transactions', null === $sum ? 'Member was busy or GoCardless is not connected.' : 'Payment re-checked through its member.' );
	}

	/** Retries everything that failed for a technical reason (never payment failures: those are GoCardless facts). */
	public static function handle_retry_failed() {
		self::guard( 'retry_failed' );
		global $wpdb;
		$m = Installer::t( 'members' );
		$p = Installer::t( 'payments' );
		$rows = $wpdb->get_results( "SELECT user_id, plan_id FROM {$m} WHERE plan_id > 0 AND state = 'error' UNION SELECT user_id, plan_id FROM {$p} WHERE sync_error <> '' AND plan_id > 0", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = 0;
		foreach ( (array) $rows as $r ) {
			$n += Scheduler::enqueue_member( (int) $r['user_id'], (int) $r['plan_id'], 'retry' ) ? 1 : 0;
		}
		self::back( 'dashboard', $n . ' member(s) queued for retry.' );
	}

	public static function handle_save_settings() {
		self::guard( 'save_settings' );
		$old = Settings::get();
		$new = Settings::save( wp_unslash( $_POST ) );
		if ( $old['run_time'] !== $new['run_time'] ) {
			Scheduler::schedule();
		}
		self::back( 'settings', 'Settings saved.' );
	}

	// ---- rendering ----------------------------------------------------------------------------------------

	private static function form( $action, array $hidden, $label, $class = 'button' ) {
		$h = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		$h .= '<input type="hidden" name="action" value="armgcs_' . esc_attr( $action ) . '">' . wp_nonce_field( 'armgcs_' . $action, '_wpnonce', true, false );
		foreach ( $hidden as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $h . '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function ts( $ts ) {
		return $ts ? esc_html( wp_date( 'Y-m-d H:i', (int) $ts ) ) : '&ndash;';
	}

	private static function table( array $head, array $rows ) {
		$h = '<table class="widefat striped"><thead><tr>';
		foreach ( $head as $c ) {
			$h .= '<th>' . esc_html( $c ) . '</th>';
		}
		$h .= '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$h .= '<tr><td>' . implode( '</td><td>', $r ) . '</td></tr>';
		}
		if ( ! $rows ) {
			$h .= '<tr><td colspan="' . count( $head ) . '">Nothing to show.</td></tr>';
		}
		return $h . '</tbody></table>';
	}

	private static function pager( $total, $page, array $args ) {
		$pages = max( 1, (int) ceil( $total / self::PER ) );
		if ( $pages < 2 ) {
			return '';
		}
		$h = '<p>';
		for ( $i = 1; $i <= min( $pages, 40 ); $i++ ) {
			$h .= $i === $page ? '<strong>' . $i . '</strong> ' : '<a href="' . esc_url( add_query_arg( array_merge( $args, array( 'paged' => $i ) ), admin_url( 'admin.php' ) ) ) . '">' . $i . '</a> ';
		}
		return $h . '</p>';
	}

	private static function member_cell( $uid ) {
		$u = get_userdata( (int) $uid );
		if ( ! $u ) {
			return '#' . (int) $uid . ' (deleted)';
		}
		return '<a href="' . esc_url( get_edit_user_link( $uid ) ) . '">#' . (int) $uid . ' ' . esc_html( $u->display_name ) . '</a><br><small>' . esc_html( $u->user_email ) . '</small>';
	}

	private static function plan_name( $pid ) {
		global $wpdb;
		static $c = array();
		if ( ! $pid ) {
			return '&ndash;';
		}
		if ( ! isset( $c[ $pid ] ) ) {
			$c[ $pid ] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT arm_subscription_plan_name FROM {$wpdb->prefix}arm_subscription_plans WHERE arm_subscription_plan_id = %d", $pid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return esc_html( '#' . $pid . ' ' . $c[ $pid ] );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'armgcs' ), 403 );
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$tabs = array( 'dashboard' => 'Dashboard', 'transactions' => 'Transactions', 'investigation' => 'Investigation', 'unmatched' => 'Unmatched', 'runs' => 'Runs', 'logs' => 'Logs', 'settings' => 'Settings' );
		echo '<div class="wrap"><h1>GoCardless Sync</h1>';
		if ( ! empty( $_GET['armgcs_msg'] ) ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( rawurldecode( wp_unslash( $_GET['armgcs_msg'] ) ) ) . '</p></div>';
		}
		$miss = Scheduler::dependencies();
		if ( $miss ) {
			echo '<div class="notice notice-error"><p>Required but not available: ' . esc_html( implode( ', ', $miss ) ) . '. Nothing will run.</p></div>';
		}
		$s = Settings::get();
		if ( empty( $s['write_enabled'] ) ) {
			echo '<div class="notice notice-warning"><p><strong>Review mode.</strong> GoCardless is read and this plugin\'s tables are updated, but <em>nothing is written to ARMember</em>. Enable writes in Settings after validating a run.</p></div>';
		}
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $l ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => $k ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</h2>';
		$fn = 'tab_' . ( isset( $tabs[ $tab ] ) ? $tab : 'dashboard' );
		self::$fn();
		echo '</div>';
	}

	private static function tab_dashboard() {
		$st   = new Wp_Store();
		$end  = strtotime( 'tomorrow', current_time( 'timestamp' ) ) - 1;
		$run  = $st->rows( 'runs', '1=1', array(), 'id DESC', 1, 0 );
		$card = function ( $label, $n, $note = '' ) {
			return '<div style="background:#fff;border:1px solid #ccd0d4;padding:12px 16px;min-width:150px"><div style="font-size:26px;font-weight:600">' . esc_html( $n ) . '</div>' . esc_html( $label ) . ( $note ? '<br><small>' . esc_html( $note ) . '</small>' : '' ) . '</div>';
		};
		$ok   = "gc_status IN ('confirmed','paid_out')";
		$pend = "gc_status IN ('pending_customer_approval','pending_submission','submitted')";
		$fail = "gc_status IN ('failed','cancelled','customer_approval_denied','charged_back')";
		echo '<div style="display:flex;gap:12px;flex-wrap:wrap;margin:16px 0">';
		echo $card( 'Eligible members', $st->count( 'members', 'plan_id > 0' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Payments due today or overdue', $st->count( 'members', 'plan_id > 0 AND next_due_ts > 0 AND next_due_ts <= %d', array( $end ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Successful payments', $st->count( 'payments', $ok ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Pending payments', $st->count( 'payments', $pend ), 'monitored daily' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Failed / cancelled / reversed', $st->count( 'payments', $fail ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Unmatched transactions', $st->count( 'payments', "cycle_type = 'unmatched'" ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Members requiring investigation', $st->count( 'members', "state = 'investigate'" ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Members with sync errors', $st->count( 'members', "state = 'error'" ), 'technical, not payment failures' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $card( 'Held from ARMember failure cron', $st->count( 'members', 'guard = 1 AND plan_id > 0' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
		$next = wp_next_scheduled( Scheduler::DAILY );
		echo '<p><strong>Last run:</strong> ' . ( $run ? '#' . (int) $run[0]['id'] . ' ' . esc_html( $run[0]['status'] ) . ' &ndash; ' . self::ts( $run[0]['started_ts'] ) . ' (' . (int) $run[0]['members_checked'] . ' members, ' . (int) $run[0]['payments_checked'] . ' payments, ' . (int) $run[0]['errors'] . ' errors)' : 'never' ) . '<br><strong>Next scheduled:</strong> ' . ( $next ? self::ts( $next ) : 'not scheduled' ) . '</p>';
		echo self::form( 'run_all', array(), 'Run full reconciliation now', 'button button-primary' ) . ' ' . self::form( 'retry_failed', array(), 'Retry technical failures' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function tab_transactions() {
		global $wpdb;
		$st    = new Wp_Store();
		$page  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		$q     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$f     = isset( $_GET['f'] ) ? sanitize_key( wp_unslash( $_GET['f'] ) ) : '';
		$id    = isset( $_GET['id'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['id'] ) ) : '';
		if ( '' !== $id ) {
			return self::payment_detail( $id );
		}
		$where = '1=1';
		$args  = array();
		$sets  = array(
			'success' => "gc_status IN ('confirmed','paid_out')", 'pending' => "gc_status IN ('pending_customer_approval','pending_submission','submitted')",
			'failed' => "gc_status IN ('failed','cancelled','customer_approval_denied','charged_back')", 'review' => 'needs_review = 1', 'error' => "sync_error <> ''",
		);
		if ( isset( $sets[ $f ] ) ) {
			$where .= ' AND ' . $sets[ $f ];
		}
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$uids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_email LIKE %s OR display_name LIKE %s OR user_login LIKE %s LIMIT 100", $like, $like, $like ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$where .= ' AND (gc_payment_id LIKE %s OR gc_mandate_id LIKE %s' . ( $uids ? ' OR user_id IN (' . implode( ',', $uids ) . ')' : '' ) . ')';
			array_push( $args, $like, $like );
		}
		$total = $st->count( 'payments', $where, $args );
		$rows  = $st->rows( 'payments', $where, $args, 'charge_ts DESC, id DESC', self::PER, ( $page - 1 ) * self::PER );
		echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="transactions"><input name="s" value="' . esc_attr( $q ) . '" placeholder="Member, e-mail, payment or mandate id"> <select name="f">';
		foreach ( array( '' => 'All', 'success' => 'Successful', 'pending' => 'Pending', 'failed' => 'Failed / cancelled', 'review' => 'Needs review', 'error' => 'Sync error' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $f, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> <button class="button">Filter</button></form>';
		$out = array();
		foreach ( $rows as $r ) {
			$u    = get_userdata( (int) $r['user_id'] );
			$out[] = array(
				self::member_cell( $r['user_id'] ), self::plan_name( $r['plan_id'] ),
				esc_html( 'pay_by_bank' === $r['payment_kind'] ? 'Pay by Bank' : 'Direct Debit' . ( $r['scheme'] ? ' (' . $r['scheme'] . ')' : '' ) ),
				'<a href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'transactions', 'id' => $r['gc_payment_id'] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $r['gc_payment_id'] ) . '</a><br><small>' . esc_html( $r['gc_mandate_id'] ?: 'no mandate' ) . '</small>',
				esc_html( number_format( (float) $r['amount'], 2 ) . ' ' . $r['currency'] ), self::ts( $r['charge_ts'] ), esc_html( $r['gc_status'] ), esc_html( $r['arm_status'] ?: '–' ),
				self::ts( $r['last_checked'] ), esc_html( $r['sync_error'] ?: ( $r['review_reason'] ?: 'ok' ) ),
			);
		}
		echo self::table( array( 'Member', 'Plan', 'Method', 'GoCardless payment / mandate', 'Amount', 'Charge date', 'GoCardless status', 'ARMember status', 'Last synced', 'Result' ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::pager( $total, $page, array( 'page' => self::SLUG, 'tab' => 'transactions', 's' => $q, 'f' => $f ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function payment_detail( $gc ) {
		$st  = new Wp_Store();
		$p   = $st->payment( $gc );
		if ( ! $p ) {
			echo '<p>Unknown payment.</p>';
			return;
		}
		echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'transactions' ), admin_url( 'admin.php' ) ) ) . '">&larr; Transactions</a></p><h3>' . esc_html( $gc ) . '</h3>';
		$rows = array();
		foreach ( array( 'user_id', 'plan_id', 'gc_customer_id', 'gc_mandate_id', 'gc_subscription_id', 'wc_order_id', 'cycle_type', 'cycle_key', 'amount', 'currency', 'payment_kind', 'scheme', 'gc_status', 'arm_status', 'arm_log_id', 'success_applied', 'recovered', 'needs_review', 'review_reason', 'failure_reason', 'sync_error' ) as $k ) {
			$rows[] = array( esc_html( $k ), esc_html( (string) $p[ $k ] ) );
		}
		echo self::table( array( 'Field', 'Value' ), $rows ) . '<h3>Status history</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$h = array();
		foreach ( $st->rows( 'history', 'gc_payment_id = %s', array( $gc ), 'id DESC', 100, 0 ) as $r ) {
			$h[] = array( self::ts( $r['created_ts'] ), esc_html( $r['previous_status'] ?: '–' ), esc_html( $r['new_status'] ), esc_html( $r['source'] ), (int) $r['execution_id'] );
		}
		echo self::table( array( 'When', 'From', 'To', 'Source', 'Run' ), $h ) . '<h3>Synchronisation log</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$a = array();
		foreach ( $st->rows( 'audit', 'gc_payment_id = %s', array( $gc ), 'id DESC', 100, 0 ) as $r ) {
			$a[] = array( self::ts( $r['created_ts'] ), esc_html( $r['result'] ), esc_html( $r['error_type'] ), esc_html( $r['message'] ) );
		}
		echo self::table( array( 'When', 'Result', 'Error type', 'Message' ), $a ) . '<p>' . self::form( 'sync_payment', array( 'gc_payment_id' => $gc ), 'Re-check this payment now' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function member_list( $where, array $args, $tab ) {
		$st   = new Wp_Store();
		$page = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		$rows = $st->rows( 'members', $where, $args, 'updated_ts DESC', self::PER, ( $page - 1 ) * self::PER );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				self::member_cell( $r['user_id'] ), self::plan_name( $r['plan_id'] ), esc_html( $r['state'] . ': ' . $r['reason'] ), esc_html( $r['schedule_state'] ?: '–' ),
				esc_html( $r['gc_customer_id'] ?: '–' ), esc_html( $r['guard'] ? 'held (' . $r['guard_reason'] . ')' : 'not held' ), self::ts( $r['last_checked'] ), esc_html( $r['last_error'] ),
				$r['plan_id'] ? self::form( 'sync_member', array( 'user_id' => $r['user_id'], 'plan_id' => $r['plan_id'], 'tab' => $tab ), 'Sync now' ) : '<em>no ARMember subscription</em>',
			);
		}
		echo self::table( array( 'Member', 'Plan', 'State', 'GoCardless arrangement', 'Customer', 'ARMember failure cron', 'Last checked', 'Last technical error', '' ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::pager( $st->count( 'members', $where, $args ), $page, array( 'page' => self::SLUG, 'tab' => $tab ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function tab_investigation() {
		echo '<p>Members needing a human decision: no GoCardless record, several possible matches, a mandate without a recurring schedule, flagged payments, technical errors, and payment-method members with no ARMember subscription (no subscription is ever created automatically).</p>';
		self::member_list( "state IN ('investigate','attention','error')", array(), 'investigation' );
	}

	private static function tab_unmatched() {
		$st   = new Wp_Store();
		$rows = $st->rows( 'payments', "cycle_type = 'unmatched'", array(), 'id DESC', 100, 0 );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array( self::member_cell( $r['user_id'] ), esc_html( $r['gc_payment_id'] ), esc_html( number_format( (float) $r['amount'], 2 ) . ' ' . $r['currency'] ), self::ts( $r['charge_ts'] ), esc_html( $r['gc_status'] ), esc_html( $r['review_reason'] ) );
		}
		echo '<p>GoCardless payments that belong to a matched customer but could not be tied to a billing cycle (or whose amount differs). They are never applied automatically.</p>';
		echo self::table( array( 'Member', 'Payment', 'Amount', 'Charge date', 'Status', 'Reason' ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function tab_runs() {
		$st  = new Wp_Store();
		$out = array();
		foreach ( $st->rows( 'runs', '1=1', array(), 'id DESC', 50, 0 ) as $r ) {
			$out[] = array( (int) $r['id'], esc_html( $r['trigger_type'] ), esc_html( $r['status'] ), self::ts( $r['started_ts'] ), self::ts( $r['ended_ts'] ), (int) $r['members_checked'], (int) $r['payments_checked'], (int) $r['updated'], (int) $r['pending'], (int) $r['failed'], (int) $r['skipped'], (int) $r['errors'], esc_html( (string) $r['note'] ) );
		}
		echo self::table( array( 'Run', 'Trigger', 'Status', 'Started', 'Ended', 'Members', 'Payments', 'Updated', 'Pending', 'Failed', 'Skipped', 'Errors', 'Note' ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function tab_logs() {
		$st   = new Wp_Store();
		$page = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		$t    = isset( $_GET['et'] ) ? sanitize_key( wp_unslash( $_GET['et'] ) ) : '';
		$where = '1=1';
		$args  = array();
		if ( '' !== $t ) {
			$where = 'error_type = %s';
			$args  = array( $t );
		}
		echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="logs"><select name="et">';
		foreach ( array( '' => 'All entries', 'none' => 'No error (payment outcomes)', 'matching' => 'Matching', 'auth' => 'Authentication', 'connection' => 'Connection', 'rate_limit' => 'Rate limit', 'api_server' => 'GoCardless server', 'api_error' => 'API error', 'database' => 'Database', 'armember' => 'ARMember update' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $t, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> <button class="button">Filter</button></form>';
		$out = array();
		foreach ( $st->rows( 'audit', $where, $args, 'id DESC', self::PER, ( $page - 1 ) * self::PER ) as $r ) {
			$out[] = array( self::ts( $r['created_ts'] ), (int) $r['execution_id'], $r['user_id'] ? self::member_cell( $r['user_id'] ) : '&ndash;', esc_html( $r['gc_payment_id'] ), esc_html( ( $r['previous_status'] ?: '–' ) . ' → ' . ( $r['new_status'] ?: '–' ) ), esc_html( $r['result'] ), esc_html( $r['error_type'] ), esc_html( (string) $r['message'] ) );
		}
		echo self::table( array( 'When', 'Run', 'Member', 'Payment', 'GoCardless status', 'Result', 'Error type', 'Message' ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::pager( $st->count( 'audit', $where, $args ), $page, array( 'page' => self::SLUG, 'tab' => 'logs', 'et' => $t ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function tab_settings() {
		$s  = Settings::get();
		$n  = function ( $k, $label, $help = '', $step = '1' ) use ( $s ) {
			return '<tr><th>' . esc_html( $label ) . '</th><td><input type="number" step="' . esc_attr( $step ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $s[ $k ] ) . '">' . ( $help ? ' <span class="description">' . esc_html( $help ) . '</span>' : '' ) . '</td></tr>';
		};
		$c  = function ( $k, $label, $help ) use ( $s ) {
			return '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $help ) . '</label></td></tr>';
		};
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="armgcs_save_settings">' . wp_nonce_field( 'armgcs_save_settings', '_wpnonce', true, false ) . '<table class="form-table">'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo $c( 'write_enabled', 'Write to ARMember', 'Apply confirmed payments to ARMember (off = review mode).' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>Daily run time</th><td><input name="run_time" value="' . esc_attr( $s['run_time'] ) . '" size="6"> <span class="description">HH:MM, site time</span></td></tr>';
		echo $n( 'batch_size', 'Members per batch' ) . $n( 'match_window_days', 'Cycle match window (days)', 'A payment is attributed to the nearest due date within this window.' ) . $n( 'amount_tolerance', 'Amount tolerance', 'A differing amount is never applied automatically.', '0.01' ) . $n( 'lookahead_days', 'Flag missing schedule within (days)' ) . $n( 'scan_pages', 'List scan limit (pages of 500)' ) . $n( 'request_delay_ms', 'Delay between API calls (ms)' ) . $n( 'log_retention_days', 'Keep logs (days)' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $c( 'guard_enabled', 'Hold ARMember failure cron', 'Stop ARMember from failing/suspending monitored members while payments are processing.' ) . $c( 'allow_failure_release', 'Allow release after confirmed failure', 'After a CONFIRMED GoCardless failure and the grace period, let ARMember\'s normal failure handling run. Off = flag only.' ) . $n( 'failure_grace_days', 'Failure grace (days)' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr><th>Payment-method labels</th><td><textarea name="method_labels" rows="3" cols="40">' . esc_textarea( implode( "\n", $s['method_labels'] ) ) . '</textarea><br><span class="description">Treated as GoCardless / Pay by Bank.</span></td></tr>';
		echo '<tr><th>Ambiguous labels</th><td><textarea name="ambiguous_labels" rows="2" cols="40">' . esc_textarea( implode( "\n", $s['ambiguous_labels'] ) ) . '</textarea><br><span class="description">Used only together with GoCardless evidence (e.g. "Bank Direct Debit" also appears for Stripe BACS).</span></td></tr>';
		echo '</table><p><button class="button button-primary">Save settings</button></p></form>';
	}
}
