<?php
/**
 * Member details view – tabbed layout (Overview · Gateway Sync · Payment History · Timeline).
 *
 * @var array  $rows     One audit row per plan.
 * @var array  $history  Payment log rows, newest first.
 * @var array  $user
 * @var string $back_url
 * @var array  $p2       Phase 2 data per plan.
 * @var array  $timeline
 *
 * @package ARMSA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ARMSA\Payment_History;
use ARMSA\Status;
use ARMSA\Subscription_Audit;

$dt_fmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$fmt_date = function ( $value ) use ( $dt_fmt ) {
	return $value ? mysql2date( $dt_fmt, $value ) : '—';
};
$show     = function ( $value ) {
	if ( is_array( $value ) ) {
		return $value ? wp_json_encode( $value ) : '—';
	}
	return '' === trim( (string) $value ) ? '—' : (string) $value;
};
$ts_date  = function ( $value ) use ( $fmt_date, $dt_fmt ) {
	if ( is_numeric( $value ) && (int) $value > 0 ) {
		return wp_date( $dt_fmt, (int) $value );
	}
	return '' === trim( (string) $value ) ? '—' : $fmt_date( (string) $value );
};
// One tile of the key-facts grid.
$tile = function ( $label, $value, $code = false ) {
	echo '<div class="armsa-tile"><span class="armsa-tile-l">' . esc_html( $label ) . '</span><span class="armsa-tile-v">';
	echo $code && '—' !== $value ? '<code>' . esc_html( $value ) . '</code>' : esc_html( $value );
	echo '</span></div>';
};
?>
<?php
include ARMSA_DIR . 'admin/views/details-styles.php';

// Profile statistics from the payment log.
$st_total = 0.0;
$st_ok    = 0;
$st_fail  = 0;
$st_last  = '';
foreach ( $history as $h ) {
	$n = Payment_History::normalize_status( isset( $h['arm_transaction_status'] ) ? $h['arm_transaction_status'] : '' );
	if ( Payment_History::STATUS_SUCCESS === $n ) {
		++$st_ok;
		$st_total += isset( $h['arm_amount'] ) ? (float) $h['arm_amount'] : 0;
	} elseif ( Payment_History::STATUS_FAILED === $n ) {
		++$st_fail;
	}
	if ( '' === $st_last ) {
		$st_last = Payment_History::effective_date( $h );
	}
}
?>
<div class="wrap armsa-wrap armsa-details">
	<div class="armsa-toolbar">
		<a href="<?php echo esc_url( $back_url ); ?>" class="button">← <?php esc_html_e( 'Back to members', 'armember-subscription-audit' ); ?></a>
	</div>

	<header class="armsa-hero">
		<div class="armsa-avatar"><?php echo get_avatar( (int) $user['id'], 64 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		<div class="armsa-hero-main">
			<h1><?php echo esc_html( $user['name'] ); ?></h1>
			<p class="armsa-hero-meta">
				<span>✉ <?php echo esc_html( $user['email'] ); ?></span>
				<span>ID <strong>#<?php echo esc_html( $user['id'] ); ?></strong></span>
				<?php if ( ! empty( $user['login'] ) ) : ?><span>@<?php echo esc_html( $user['login'] ); ?></span><?php endif; ?>
				<span><?php esc_html_e( 'Registered', 'armember-subscription-audit' ); ?> <?php echo esc_html( $fmt_date( $user['registered'] ) ); ?></span>
			</p>
		</div>
		<div class="armsa-hero-badges">
			<?php include ARMSA_DIR . 'admin/views/hero-badges.php'; ?>
		</div>
		<div class="armsa-stats">
			<div class="armsa-stat"><b><?php echo esc_html( count( $rows ) ); ?></b><span><?php esc_html_e( 'Memberships', 'armember-subscription-audit' ); ?></span></div>
			<div class="armsa-stat"><b><?php echo esc_html( $st_ok ); ?></b><span><?php esc_html_e( 'Successful payments', 'armember-subscription-audit' ); ?></span></div>
			<div class="armsa-stat"><b><?php echo esc_html( $st_fail ); ?></b><span><?php esc_html_e( 'Failed payments', 'armember-subscription-audit' ); ?></span></div>
			<div class="armsa-stat"><b><?php echo esc_html( number_format_i18n( $st_total, 2 ) ); ?></b><span><?php esc_html_e( 'Total paid (logged)', 'armember-subscription-audit' ); ?></span></div>
			<div class="armsa-stat"><b><?php echo esc_html( $st_last ? mysql2date( get_option( 'date_format' ), $st_last ) : '—' ); ?></b><span><?php esc_html_e( 'Last payment', 'armember-subscription-audit' ); ?></span></div>
		</div>
	</header>

	<section class="armsa-actions-top" aria-label="<?php esc_attr_e( 'Synchronisation Actions', 'armember-subscription-audit' ); ?>">
		<?php foreach ( $rows as $row ) : ?>
			<?php if ( count( $rows ) > 1 ) : ?><h2 class="armsa-pane-title"><?php echo esc_html( $row['plan_name'] ); ?></h2><?php endif; ?>
			<?php include ARMSA_DIR . 'admin/views/sync-actions.php'; ?>
		<?php endforeach; ?>
	</section>

	<nav class="armsa-tabs" role="tablist">
		<button type="button" class="armsa-tab is-active" data-tab="overview" role="tab"><?php esc_html_e( 'Overview', 'armember-subscription-audit' ); ?></button>
		<button type="button" class="armsa-tab" data-tab="sync" role="tab"><?php esc_html_e( 'Gateway Sync & Readiness', 'armember-subscription-audit' ); ?></button>
		<button type="button" class="armsa-tab" data-tab="history" role="tab"><?php esc_html_e( 'Payment History', 'armember-subscription-audit' ); ?> <span class="armsa-count-pill"><?php echo esc_html( count( $history ) ); ?></span></button>
		<button type="button" class="armsa-tab" data-tab="timeline" role="tab"><?php esc_html_e( 'Timeline & Audit', 'armember-subscription-audit' ); ?></button>
	</nav>

	<section class="armsa-pane is-active" data-pane="overview">
		<?php foreach ( $rows as $row ) :
			$a = $row['audit'];
			$m = $row['meta'];
			$s = is_array( $m['stripe'] ) ? $m['stripe'] : array();
			?>
			<article class="armsa-card">
				<div class="armsa-card-head">
					<h2><?php echo esc_html( $row['plan_name'] ); ?> <small>#<?php echo esc_html( $row['plan_id'] ); ?> · <?php echo esc_html( $row['plan_kind'] ); ?></small></h2>
					<span class="armsa-badge armsa-badge-<?php echo esc_attr( $a['status'] ); ?>"><?php echo esc_html( $a['label'] ); ?></span>
				</div>

				<div class="armsa-tiles">
					<?php
					$tile( __( 'Gateway', 'armember-subscription-audit' ), Subscription_Audit::gateway_label( $a['gateway'] ) . ( '' !== $a['gateway'] ? ' (' . $a['gateway'] . ')' : '' ) );
					$tile( __( 'Selected payment method', 'armember-subscription-audit' ), $show( $m['selected_payment_method'] ) );
					$tile( __( 'Payment mode', 'armember-subscription-audit' ),Subscription_Audit::mode_label( $a['mode'] ) );
					$tile( __( 'Next due payment', 'armember-subscription-audit' ), $ts_date( $m['next_due'] ) );
					$tile( __( 'Completed recurring', 'armember-subscription-audit' ), $show( $m['completed'] ) );
					$tile( __( 'Payment cycle', 'armember-subscription-audit' ), $show( $m['cycle'] ) );
					$tile( __( 'Detected model', 'armember-subscription-audit' ), $show( $a['model'] ) );
					$pt_o = \ARMSA\Assessor::payment_type( array( 'plan_kind' => $row['plan_kind'], 'meta' => array( 'mode' => $m['mode'] ) ) );
					$tile( __( 'Plan type (ARMember)', 'armember-subscription-audit' ), '' !== $row['plan_def']['type'] ? $row['plan_def']['type'] : '—' );
					$tile( __( 'Setup type', 'armember-subscription-audit' ), '' !== $row['plan_def']['setup'] ? $row['plan_def']['setup'] . ( 'subscription' === $row['plan_def']['setup'] ? ' (Subscription / Recurring Payment)' : '' ) : '—' );
					$tile( __( 'Payment type', 'armember-subscription-audit' ), $pt_o['label'] );
					$tile( __( 'Subscription ID (arm_subscr_id)', 'armember-subscription-audit' ), $show( $m['subscr_id'] ), true );
					$tile( __( 'Reference used by audit', 'armember-subscription-audit' ), '' !== $a['reference'] ? $a['reference'] : '—', true );
					$tile( __( 'Cancellation', 'armember-subscription-audit' ), ! empty( $m['cancelled'] ) ? 'Cancelled (' . $show( $m['cancelled'] ) . ')' : __( 'Not cancelled', 'armember-subscription-audit' ) );
					?>
				</div>

				<?php if ( $s ) : ?>
					<details class="armsa-more"><summary><?php esc_html_e( 'Stripe metadata (arm_stripe)', 'armember-subscription-audit' ); ?></summary>
						<ul class="armsa-kvlist">
						<?php foreach ( $s as $k => $v ) : ?>
							<li><span><?php echo esc_html( $k ); ?></span><code><?php echo esc_html( is_scalar( $v ) ? $v : wp_json_encode( $v ) ); ?></code></li>
						<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>

				<h3><?php esc_html_e( 'Audit summary', 'armember-subscription-audit' ); ?></h3>
				<?php
				$groups  = array(
					array( __( 'Reasons', 'armember-subscription-audit' ), $a['reasons'], 'info' ),
					array( __( 'Missing fields', 'armember-subscription-audit' ), $a['missing'], 'warn' ),
					array( __( 'Inconsistencies', 'armember-subscription-audit' ), $a['inconsistencies'], 'bad' ),
					array( __( 'Notes', 'armember-subscription-audit' ), $a['notes'], 'muted' ),
				);
				$printed = false;
				foreach ( $groups as $g ) :
					if ( ! $g[1] ) {
						continue;
					}
					$printed = true;
					?>
					<div class="armsa-alert armsa-alert-<?php echo esc_attr( $g[2] ); ?>">
						<strong><?php echo esc_html( $g[0] ); ?></strong>
						<ul><?php foreach ( $g[1] as $item ) : ?><li><?php echo esc_html( $item ); ?></li><?php endforeach; ?></ul>
					</div>
				<?php endforeach; ?>
				<?php if ( ! $printed ) : ?><p class="description"><?php esc_html_e( 'Nothing to flag.', 'armember-subscription-audit' ); ?></p><?php endif; ?>
			</article>
		<?php endforeach; ?>
	</section>

	<section class="armsa-pane" data-pane="sync">
		<?php foreach ( $rows as $row ) : ?>
			<h2 class="armsa-pane-title"><?php echo esc_html( $row['plan_name'] ); ?></h2>
			<?php include ARMSA_DIR . 'admin/views/sync-panel.php'; ?>
		<?php endforeach; ?>
	</section>

	<section class="armsa-pane" data-pane="history">
		<div class="armsa-gwpay-wrap">
			<?php foreach ( $rows as $row ) { include ARMSA_DIR . 'admin/views/gateway-payments.php'; } ?>
		</div>
		<div class="armsa-scroll">
		<table class="wp-list-table widefat striped armsa-table">
			<thead><tr>
				<th><?php esc_html_e( 'Date', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Plan', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Gateway', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Type', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Transaction ID', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Token / reference', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Log', 'armember-subscription-audit' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $history ) : ?>
				<tr><td colspan="9"><?php esc_html_e( 'No payment log records for this member.', 'armember-subscription-audit' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $history as $h ) :
				$norm = Payment_History::normalize_status( isset( $h['arm_transaction_status'] ) ? $h['arm_transaction_status'] : '' );
				$get  = function ( $k ) use ( $h ) {
					return isset( $h[ $k ] ) && '' !== (string) $h[ $k ] ? (string) $h[ $k ] : '—';
				};
				?>
				<tr>
					<td><?php echo esc_html( $fmt_date( Payment_History::effective_date( $h ) ) ); ?></td>
					<td><span class="armsa-pay armsa-pay-<?php echo esc_attr( $norm ); ?>"><?php echo esc_html( $get( 'arm_transaction_status' ) ); ?></span></td>
					<td><strong><?php echo esc_html( isset( $h['arm_amount'] ) ? number_format_i18n( (float) $h['arm_amount'], 2 ) . ' ' . $get( 'arm_currency' ) : '—' ); ?></strong></td>
					<td><?php echo esc_html( $get( 'arm_plan_id' ) ); ?></td>
					<td><?php echo esc_html( $get( 'arm_payment_gateway' ) ); ?></td>
					<td><?php echo esc_html( $get( 'arm_payment_type' ) ); ?></td>
					<td class="armsa-break"><code><?php echo esc_html( $get( 'arm_transaction_id' ) ); ?></code></td>
					<td class="armsa-break"><code><?php echo esc_html( $get( 'arm_token' ) ); ?></code></td>
					<td>#<?php echo esc_html( $get( 'arm_log_id' ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	</section>

	<section class="armsa-pane" data-pane="timeline">
		<?php include ARMSA_DIR . 'admin/views/sync-timeline.php'; ?>
	</section>
</div>

<script>
(function () {
	var root = document.querySelector('.armsa-details');
	if (!root) { return; }
	root.classList.add('armsa-js');
	var tabs = root.querySelectorAll('.armsa-tab'), panes = root.querySelectorAll('.armsa-pane');
	function show(name) {
		tabs.forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === name); });
		panes.forEach(function (p) { p.classList.toggle('is-active', p.dataset.pane === name); });
		try { history.replaceState(null, '', '#' + name); } catch (e) {}
	}
	tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.tab); }); });
	var h = (location.hash || '').replace('#', '');
	if (h && root.querySelector('[data-pane="' + h + '"]')) { show(h); }
	root.addEventListener('click', function (e) {
		var a = e.target.closest('a[href^="#armsa-enter-"]');
		if (a) { show('sync'); }
	});

	// ---- AJAX submission for the Gateway Sync tab (no page reload, toast + loader) ----
	var toasts = document.createElement('div');
	toasts.className = 'armsa-toasts';
	document.body.appendChild(toasts);
	function toast(msg, type) {
		var t = document.createElement('div');
		t.className = 'armsa-toast armsa-toast-' + (type || 'success');
		t.setAttribute('role', 'status');
		t.textContent = msg;
		var x = document.createElement('button');
		x.type = 'button'; x.className = 'armsa-toast-x'; x.setAttribute('aria-label', 'Dismiss'); x.textContent = '×';
		x.addEventListener('click', function () { t.remove(); });
		t.appendChild(x);
		toasts.appendChild(t);
		setTimeout(function () { if (t.parentNode) { t.remove(); } }, type === 'error' ? 9000 : 6000);
	}
	var busy = false;
	function setBadges(html) {
		var hb = root.querySelector('.armsa-hero-badges');
		if (hb && html) { hb.innerHTML = html; }
	}

	// ---- Queued-job loader: while a job is queued/running, re-fetch ONLY the Synchronisation Actions section every 30 s ----
	// Visual indicator only (countdown + bar are not a completion percentage). One timer, one request at a time.
	var INTERVAL = 30, poll = { timer: null, left: INTERVAL, fetching: false, failed: false };
	function qLoader() { return root.querySelector('.armsa-actions-top .armsa-queue-loader'); }
	function qRender() {
		var l = qLoader();
		if (!l) { return; }
		var c = l.querySelector('.armsa-ql-count'), er = l.querySelector('.armsa-ql-err'), b = l.querySelector('.armsa-ql-bar span');
		if (c) { c.textContent = poll.fetching ? 'Refreshing status...' : 'Next update in ' + poll.left + ' second' + (poll.left === 1 ? '' : 's'); }
		if (er) { er.hidden = !poll.failed; }
		if (b) { b.style.width = Math.round(((INTERVAL - poll.left) / INTERVAL) * 100) + '%'; }
	}
	function qStop() {
		if (poll.timer) { clearInterval(poll.timer); poll.timer = null; }
		poll.fetching = false; poll.failed = false; poll.left = INTERVAL;
	}
	function qReset() { poll.left = INTERVAL; qRender(); }
	function qRefresh() {
		var l = qLoader();
		if (!l || poll.fetching) { return; }
		poll.fetching = true; qRender();
		var fd = new FormData();
		fd.append('action', 'armsa_refresh_actions');
		fd.append('_wpnonce', l.dataset.nonce);
		fd.append('user_id', l.dataset.user);
		fd.append('plan_id', l.dataset.plan);
		fetch(l.dataset.url, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.text().then(function (txt) { try { return JSON.parse(txt); } catch (err) { throw new Error('bad response'); } }); })
			.then(function (d) {
				if (!d || !d.success || typeof d.actions !== 'string') { throw new Error('bad response'); }
				var ap = root.querySelector('.armsa-actions-top');
				if (ap) { ap.innerHTML = d.actions; }
				setBadges(d.badges);
				// Once the job has finished, replace the Gateway Sync pane so it does not keep the pre-lookup result.
				var sp = root.querySelector('.armsa-pane[data-pane="sync"]');
				if (sp && d.sync) { sp.innerHTML = d.sync; }
				var gp = root.querySelector('.armsa-gwpay-wrap');
				if (gp && d.gwpay) { gp.innerHTML = d.gwpay; }
				poll.failed = false; poll.fetching = false;
				if (d.queued && qLoader()) { qReset(); } else { qStop(); }
			})
			.catch(function () {
				poll.fetching = false; poll.failed = true; qReset(); // keep the loader; retry after a full interval
			});
	}
	function qTick() {
		if (!qLoader()) { qStop(); return; }
		if (poll.fetching || busy) { return; }
		poll.left -= 1;
		if (poll.left <= 0) { poll.left = 0; qRender(); qRefresh(); return; }
		qRender();
	}
	/** Start/stop the timer to match the section on screen (also called after every pane replacement). */
	function qSync() {
		if (qLoader()) {
			if (!poll.timer) { poll.left = INTERVAL; poll.failed = false; poll.timer = setInterval(qTick, 1000); }
			qRender();
		} else {
			qStop();
		}
	}

	root.addEventListener('submit', function (e) {
		var form = e.target;
		var pane = form.closest('.armsa-pane[data-pane="sync"], .armsa-actions-top, .armsa-gwpay-wrap');
		if (!pane || !form.querySelector('input[name="action"][value^="armsa_"]')) { return; }
		e.preventDefault();
		if (busy) { return; }
		busy = true;
		var fd = new FormData(form);
		fd.append('armsa_ajax', '1');
		var btn = form.querySelector('button[type="submit"]');
		if (btn) { btn.classList.add('is-loading'); btn.disabled = true; }
		pane.classList.add('armsa-loading');
		pane.setAttribute('aria-busy', 'true');
		fetch(form.getAttribute('action'), { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.text().then(function (txt) { try { return JSON.parse(txt); } catch (err) { throw new Error('Unexpected response (HTTP ' + r.status + ').'); } }); })
			.then(function (d) {
				var sp = root.querySelector('.armsa-pane[data-pane="sync"]'), ap = root.querySelector('.armsa-actions-top');
					if (sp && typeof d.sync === 'string' && d.sync !== '') { sp.innerHTML = d.sync; }
					if (ap && typeof d.actions === 'string' && d.actions !== '') { ap.innerHTML = d.actions; qSync(); }
				var gp = root.querySelector('.armsa-gwpay-wrap');
				if (gp && typeof d.gwpay === 'string' && d.gwpay !== '') { gp.innerHTML = d.gwpay; }
				setBadges(d.badges);
				var tl = root.querySelector('.armsa-pane[data-pane="timeline"]');
				if (tl && typeof d.timeline === 'string' && d.timeline !== '') { tl.innerHTML = d.timeline; }
				toast(d.message || 'Done.', d.type || (d.success ? 'success' : 'error'));
			})
			.catch(function (err) {
				if (btn) { btn.classList.remove('is-loading'); btn.disabled = false; }
				toast(err.message || 'Request failed. Please try again.', 'error');
			})
			.then(function () {
				busy = false;
				pane.classList.remove('armsa-loading');
				pane.removeAttribute('aria-busy');
			});
	});
	qSync(); // a job may already be queued when the page loads
})();
</script>
<style>
.armsa-pane[data-pane="sync"], .armsa-actions-top { position: relative; }
.armsa-actions-top { margin: 14px 0 6px; }
.armsa-actions-top .armsa-p2-panel { margin-top: 0; }
.armsa-actions-top.armsa-loading::after { content: ""; position: absolute; inset: 0; background: rgba(255,255,255,.6); z-index: 5; cursor: progress; }
.armsa-pane.armsa-loading::after { content: ""; position: absolute; inset: 0; background: rgba(255,255,255,.6); z-index: 5; cursor: progress; }
.armsa-pane.armsa-loading::before { content: ""; position: absolute; top: 80px; left: 50%; width: 34px; height: 34px; margin-left: -17px; border: 3px solid #c3c4c7; border-top-color: #2271b1; border-radius: 50%; animation: armsa-spin .7s linear infinite; z-index: 6; }
.armsa-pane .button.is-loading, .armsa-actions-top .button.is-loading { position: relative; color: transparent !important; pointer-events: none; }
.armsa-pane .button.is-loading::after, .armsa-actions-top .button.is-loading::after { content: ""; position: absolute; top: 50%; left: 50%; width: 14px; height: 14px; margin: -8px 0 0 -8px; border: 2px solid #8c8f94; border-top-color: #2271b1; border-radius: 50%; animation: armsa-spin .7s linear infinite; }
.armsa-gwpay-wrap { position: relative; }
.armsa-gwpay { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 12px 16px; margin: 0 0 14px; }
.armsa-gwpay-head { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
.armsa-gwpay-head p { margin: 2px 0 0; }
.armsa-gwpay-wrap.armsa-loading::after { content: ""; position: absolute; inset: 0; background: rgba(255,255,255,.6); z-index: 5; cursor: progress; }
.armsa-gwpay .button.is-loading { position: relative; color: transparent !important; pointer-events: none; }
@keyframes armsa-spin { to { transform: rotate(360deg); } }
.armsa-queue-loader { display: flex; align-items: center; gap: 12px; margin: 12px 0; padding: 10px 14px; background: #f6f7f7; border: 1px solid #dcdcde; border-left: 4px solid #2271b1; border-radius: 4px; }
.armsa-ql-spin { flex: 0 0 auto; width: 20px; height: 20px; border: 3px solid #c3c4c7; border-top-color: #2271b1; border-radius: 50%; animation: armsa-spin .8s linear infinite; }
.armsa-ql-body { flex: 1 1 auto; display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.armsa-ql-count { color: #50575e; font-size: 12px; }
.armsa-ql-err { color: #996800; font-size: 12px; }
.armsa-ql-bar { height: 4px; background: #dcdcde; border-radius: 2px; overflow: hidden; }
.armsa-ql-bar span { display: block; height: 100%; width: 0; background: #2271b1; transition: width 1s linear; }
@media (prefers-reduced-motion: reduce) { .armsa-ql-spin { animation: none; } .armsa-ql-bar span { transition: none; } }
.armsa-toasts { position: fixed; top: 44px; right: 20px; z-index: 100000; display: flex; flex-direction: column; gap: 8px; max-width: 420px; }
.armsa-toast { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; background: #fff; border-left: 4px solid #00a32a; border-radius: 4px; box-shadow: 0 4px 14px rgba(0,0,0,.18); font-size: 13px; line-height: 1.45; }
.armsa-toast-warning { border-left-color: #dba617; }
.armsa-toast-error { border-left-color: #d63638; }
.armsa-toast-x { margin-left: auto; background: none; border: 0; font-size: 18px; line-height: 1; cursor: pointer; color: #787c82; }
</style>
