<?php
/**
 * "Synchronisation Actions" (Assess / Retrieve / Queue Sync / Retry + job list) for ONE membership row.
 * Rendered above the tabs on the member details page and re-rendered after every AJAX action.
 *
 * @var array $row  Phase 1 audit row.
 * @var array $user
 * @var array $p2   Per-plan Phase 2 data (stored, a, is_stored, jobs).
 *
 * @package ARMSA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ARMSA\Status;
use ARMSA\Sync_Admin;

$pd      = $p2[ $row['plan_id'] ];
$a       = $pd['a'];
$uid     = (int) $user['id'];
$pid     = (int) $row['plan_id'];
$local_t = function ( $gmt ) {
	return $gmt ? get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '—';
};
$stored_row = $pd['stored'];
$sync_state = $stored_row ? $stored_row['sync_status'] : Status::SYNC_NONE;
if ( ! $a ) {
	return;
}
?>
<div class="armsa-p2-panel armsa-actions-panel">
	<?php /* ---------------- Sync actions ---------------- */ ?>
	<h4><?php esc_html_e( 'Synchronisation Actions', 'armember-subscription-audit' ); ?></h4>
	<?php
	$jobs        = $pd['jobs'];
	$active      = function ( $type ) use ( $jobs ) {
		foreach ( $jobs as $j ) {
			if ( $j['job_type'] === $type && in_array( $j['status'], array( 'queued', 'processing' ), true ) ) {
				return true;
			}
		}
		return false;
	};
	$last_sync   = null;
	foreach ( $jobs as $j ) {
		if ( 'sync' === $j['job_type'] ) {
			$last_sync = $j;
			break;
		}
	}
	$ptype       = isset( $a['payment_type'] ) ? $a['payment_type'] : array( 'type' => 'recurring', 'label' => 'Recurring', 'reason' => '' );
	$is_rec      = 'recurring' === $ptype['type'];
	$unsupported = 'unsupported' === $a['model'] || ! $is_rec;
	$can_lookup  = ! $unsupported && ! $active( 'assess' );
	$why_lookup  = ! $is_rec ? __( 'Only recurring plans are synchronised with a payment gateway.', 'armember-subscription-audit' ) : ( $unsupported ? __( 'No supported gateway integration for this payment model.', 'armember-subscription-audit' ) : __( 'A gateway lookup is already queued or running.', 'armember-subscription-audit' ) );
	$can_sync    = $pd['is_stored'] && Status::OV_READY === $a['overall']['status'] && ! $active( 'sync' ) && Status::SYNC_QUEUED !== $sync_state && Status::SYNC_RUNNING !== $sync_state;
	$why_sync    = ! $pd['is_stored'] ? __( 'Not assessed with the gateway yet — run "Retrieve Gateway Information" first.', 'armember-subscription-audit' ) : ( in_array( $a['overall']['status'], array( Status::OV_LINKED_UNVER, Status::OV_RENEWAL_OK ), true ) ? __( 'Already synchronised: the gateway references are stored in ARMember, nothing is left to write.', 'armember-subscription-audit' ) : ( Status::OV_READY !== $a['overall']['status'] ? $a['overall']['action'] : __( 'A synchronisation is already queued or running.', 'armember-subscription-audit' ) ) );
	$can_retry   = $last_sync && 'failed' === $last_sync['status'];
	?>
	<?php
	// One action card: step number, title, what it does, button, and (when disabled) why.
	$card = function ( $step, $title, $desc, $action, $label, $enabled, $why = '', $primary = false, $hidden = '' ) use ( $uid, $pid ) {
		echo '<div class="armsa-act' . ( $enabled ? '' : ' is-off' ) . '"><span class="armsa-act-n">' . esc_html( $step ) . '</span>';
		echo '<div class="armsa-act-body"><strong class="armsa-act-t">' . esc_html( $title ) . '</strong><p class="armsa-act-d">' . esc_html( $desc ) . '</p></div>';
		echo '<div class="armsa-act-foot">';
		Sync_Admin::form_open( $action, $uid, $pid );
		echo $hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped values below.
		printf( '<button type="submit" class="button%s" %s>%s</button>', $primary ? ' button-primary' : '', $enabled ? '' : 'disabled', esc_html( $label ) );
		echo '</form>';
		if ( ! $enabled && '' !== $why ) {
			echo '<p class="armsa-act-why">⚠ ' . esc_html( $why ) . '</p>';
		}
		echo '</div></div>';
	};
	?>
	<div class="armsa-acts">
		<?php
		$card( '1', __( 'Assess Member', 'armember-subscription-audit' ), __( 'Checks WordPress, ARMember and WooCommerce data instantly. No gateway is contacted.', 'armember-subscription-audit' ), 'assess_local', __( 'Assess Member', 'armember-subscription-audit' ), $is_rec, __( 'Only recurring (Subscription / Recurring Payment) plans are assessed.', 'armember-subscription-audit' ) );
		$card( '2', __( 'Retrieve Gateway Information', 'armember-subscription-audit' ), __( 'Queued background lookup that retrieves and verifies the gateway records (read-only).', 'armember-subscription-audit' ), 'queue_assess', __( 'Retrieve / Verify', 'armember-subscription-audit' ), $can_lookup, $why_lookup );
		$card( '3', __( 'Queue Synchronisation', 'armember-subscription-audit' ), __( 'Stores the verified references in ARMember. Re-checked live before anything is written.', 'armember-subscription-audit' ), 'queue_sync', __( 'Queue Synchronisation', 'armember-subscription-audit' ), $can_sync, $why_sync, true );
		$card( '4', __( 'Retry Synchronisation', 'armember-subscription-audit' ), __( 'Re-queues the latest sync job if it failed.', 'armember-subscription-audit' ), 'retry_jobs', __( 'Retry Synchronisation', 'armember-subscription-audit' ), (bool) $can_retry, __( 'Nothing to retry: the latest sync job did not fail.', 'armember-subscription-audit' ), false, '<input type="hidden" name="job_ids[]" value="' . esc_attr( $last_sync ? $last_sync['id'] : 0 ) . '">' );
		?>
	</div>
	<?php if ( Sync_Admin::has_pending_job( $jobs ) ) : ?>
		<?php /* Visual indicator only (not a completion percentage): the section is re-fetched every 30 s while a job is queued/running. Driven by the script on the member details page. */ ?>
		<div class="armsa-queue-loader" role="status" aria-live="polite" data-user="<?php echo esc_attr( $uid ); ?>" data-plan="<?php echo esc_attr( $pid ); ?>" data-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( Sync_Admin::NONCE ) ); ?>">
			<span class="armsa-ql-spin" aria-hidden="true"></span>
			<div class="armsa-ql-body">
				<strong><?php esc_html_e( 'Synchronisation in progress. Please wait...', 'armember-subscription-audit' ); ?></strong>
				<span class="armsa-ql-count"><?php esc_html_e( 'Next update in 30 seconds', 'armember-subscription-audit' ); ?></span>
				<span class="armsa-ql-err" hidden><?php esc_html_e( 'Unable to refresh status. Retrying...', 'armember-subscription-audit' ); ?></span>
				<div class="armsa-ql-bar" aria-hidden="true"><span></span></div>
			</div>
		</div>
	<?php endif; ?>
	<?php if ( $jobs ) : ?>
		<table class="widefat striped armsa-jobs"><thead><tr><th>#</th><th><?php esc_html_e( 'Type', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Status', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Attempts', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Result / error', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Updated', 'armember-subscription-audit' ); ?></th></tr></thead><tbody>
		<?php foreach ( $jobs as $j ) : ?>
			<tr><td><?php echo esc_html( $j['id'] ); ?></td><td><?php echo esc_html( $j['job_type'] ); ?></td><td><?php echo esc_html( $j['status'] ); ?></td><td><?php echo esc_html( $j['attempts'] . '/' . $j['max_attempts'] ); ?></td><td class="armsa-break"><?php echo esc_html( trim( (string) $j['result'] . ' ' . (string) $j['last_error'] ) ); ?></td><td><?php echo esc_html( $local_t( $j['updated_at'] ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>
</div>
