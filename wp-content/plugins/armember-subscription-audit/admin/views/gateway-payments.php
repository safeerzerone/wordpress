<?php
/**
 * "Sync payment history from the gateway" button + the last fetched gateway payments, for ONE membership row.
 * Shown above the ARMember payment-log table. Read-only: nothing is written to ARMember or the gateway.
 *
 * @var array $row  Phase 1 audit row.
 * @var array $user
 * @var array $p2   Per-plan Phase 2 data.
 *
 * @package ARMSA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ARMSA\Status;
use ARMSA\Sync_Admin;
use ARMSA\Sync_Service;

$pd   = $p2[ $row['plan_id'] ];
$a    = $pd['a'];
$uid  = (int) $user['id'];
$pid  = (int) $row['plan_id'];
$data = Sync_Service::gateway_payments( $uid, $pid );

// Enabled only when the gateway is verified AND ARMember is correctly connected (stored, live-verified assessment).
$ready = $pd['is_stored'] && Sync_Service::history_ready( $a );
if ( ! $a || 'unsupported' === $a['model'] ) {
	$why = __( 'No supported gateway integration for this payment model.', 'armember-subscription-audit' );
} elseif ( isset( $a['payment_type']['type'] ) && 'recurring' !== $a['payment_type']['type'] ) {
	$why = __( 'Only recurring plans are connected to a payment gateway.', 'armember-subscription-audit' );
} elseif ( ! $pd['is_stored'] ) {
	$why = __( 'Run "Retrieve / Verify" first: the gateway must be verified and connected to ARMember.', 'armember-subscription-audit' );
} elseif ( isset( $a['lookup']['sub_status'] ) && 'unknown' === $a['lookup']['sub_status'] ) {
	$why = __( 'The gateway API could not list this subscription (it was accepted from an administrator confirmation / ARMember records), so its payments cannot be read. Check that the gateway credentials and sandbox/live mode in ARMember belong to the account that owns it.', 'armember-subscription-audit' );
} else {
	$why = sprintf(
		/* translators: 1: gateway readiness, 2: overall status */
		__( 'Gateway is not verified and connected yet (%1$s / %2$s). Complete the Gateway Sync steps first.', 'armember-subscription-audit' ),
		$a['gateway']['label'],
		$a['overall']['label']
	);
}
$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
?>
<div class="armsa-gwpay">
	<div class="armsa-gwpay-head">
		<div>
			<strong><?php echo esc_html( count( $p2 ) > 1 ? sprintf( /* translators: plan name */ __( 'Gateway payment history – %s', 'armember-subscription-audit' ), $row['plan_name'] ) : __( 'Gateway payment history', 'armember-subscription-audit' ) ); ?></strong>
			<p class="description"><?php esc_html_e( 'Reads the payments the payment gateway holds for this member (read-only). Nothing is changed in ARMember or the gateway.', 'armember-subscription-audit' ); ?></p>
		</div>
		<div>
			<?php Sync_Admin::form_open( 'fetch_payments', $uid, $pid ); ?>
				<button type="submit" class="button button-primary" <?php echo $ready ? '' : 'disabled'; ?>><?php esc_html_e( 'Sync payment history', 'armember-subscription-audit' ); ?></button>
			</form>
		</div>
	</div>
	<?php if ( ! $ready ) : ?>
		<p class="armsa-act-why">⚠ <?php echo esc_html( $why ); ?></p>
	<?php endif; ?>

	<?php if ( $data ) : ?>
		<p class="description"><?php echo esc_html( sprintf( /* translators: 1: gateway, 2: date */ __( 'Last retrieved from %1$s on %2$s.', 'armember-subscription-audit' ), $data['gateway'], wp_date( $fmt, (int) $data['fetched_at'] ) ) ); ?></p>
		<?php if ( ! empty( $data['note'] ) ) : ?><p class="description"><?php echo esc_html( $data['note'] ); ?></p><?php endif; ?>
		<div class="armsa-scroll">
		<table class="widefat striped armsa-table">
			<thead><tr>
				<th><?php esc_html_e( 'Date (UTC)', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Type', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Gateway reference', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'Description', 'armember-subscription-audit' ); ?></th>
				<th><?php esc_html_e( 'In ARMember log', 'armember-subscription-audit' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $data['rows'] ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'The gateway returned no payments for this member.', 'armember-subscription-audit' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $data['rows'] as $g ) : ?>
				<tr>
					<td><?php echo esc_html( '' !== $g['date'] ? $g['date'] : '—' ); ?></td>
					<td><?php echo esc_html( $g['kind'] ); ?></td>
					<td><?php echo esc_html( '' !== $g['status'] ? $g['status'] : '—' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( (float) $g['amount'], 2 ) . ' ' . $g['currency'] ); ?></strong></td>
					<td class="armsa-break"><code><?php echo esc_html( $g['id'] ); ?></code></td>
					<td><?php echo esc_html( '' !== $g['description'] ? $g['description'] : '—' ); ?></td>
					<td><?php echo $g['in_armember'] ? '✔ ' . esc_html__( 'Yes', 'armember-subscription-audit' ) : '✖ ' . esc_html__( 'Not found', 'armember-subscription-audit' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	<?php endif; ?>
</div>
