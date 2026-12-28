<?php
/**
 * Phase 2: "Payment Gateway Sync & Readiness" panel for ONE membership row.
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
$fstat   = array(
	Status::F_VERIFIED  => array( 'Verified', 'ok' ),
	Status::F_FOUND     => array( 'Found – not verified', 'warn' ),
	Status::F_MISSING   => array( 'Missing', 'bad' ),
	Status::F_INVALID   => array( 'Invalid', 'bad' ),
	Status::F_CONFLICT  => array( 'Conflict', 'bad' ),
	Status::F_AMBIGUOUS => array( 'Multiple matches', 'bad' ),
	Status::F_OPTIONAL  => array( 'Optional – empty', 'muted' ),
	Status::F_UNKNOWN   => array( 'Unverified', 'warn' ),
);
$stored_row = $pd['stored'];
$sync_state = $stored_row ? $stored_row['sync_status'] : Status::SYNC_NONE;
$overall_k  = $a ? Status::effective_overall( $a['overall']['status'], $sync_state ) : Status::OV_NOT_ASSESSED;
?>
<div class="armsa-p2-panel">
	<h3><?php esc_html_e( 'Payment Gateway Sync & Readiness', 'armember-subscription-audit' ); ?>
		<span class="armsa-p2 armsa-p2-<?php echo esc_attr( $overall_k ); ?>"><?php echo esc_html( Status::label( 'overall', $overall_k ) ); ?></span>
	</h3>

	<?php if ( ! $a ) : ?>
		<p><?php esc_html_e( 'This membership could not be assessed (no ARMember membership row).', 'armember-subscription-audit' ); ?></p>
		<?php return; ?>
	<?php endif; ?>

	<p class="description">
		<?php
		echo esc_html(
			$pd['is_stored']
				? sprintf( /* translators: %s: date */ __( 'Showing the stored assessment from %s (UTC-converted to site time). It never contacts the gateway on page load.', 'armember-subscription-audit' ), $local_t( $stored_row['assessed_at'] ) )
				: __( 'Not assessed yet — showing a live local preview (WordPress/ARMember/WooCommerce data only; no gateway contacted, nothing saved).', 'armember-subscription-audit' )
		);
		?>
		<strong><?php echo esc_html( $a['model_label'] ); ?></strong>
	</p>

	<?php $pt = isset( $a['payment_type'] ) ? $a['payment_type'] : null; if ( $pt ) : ?><p class="armsa-alert armsa-alert-<?php echo 'recurring' === $pt['type'] ? 'info' : 'warn'; ?>"><strong><?php esc_html_e( 'Payment type:', 'armember-subscription-audit' ); ?> <?php echo esc_html( $pt['label'] ); ?></strong> — <?php echo esc_html( $pt['reason'] ); ?></p><?php endif; ?>
	<p><strong><?php esc_html_e( 'What is required next:', 'armember-subscription-audit' ); ?></strong> <?php echo esc_html( $a['overall']['action'] ); ?></p>

	<?php /* ---------------- A. Member payment information ---------------- */ ?>
	<h4><?php esc_html_e( 'A. Member Payment Information', 'armember-subscription-audit' ); ?></h4>
	<?php
	$f        = $a['fields'];
	$token    = '';
	foreach ( array( 'stripe_payment_method', 'wc_payment_token', 'paypal_profile_id' ) as $tk ) {
		if ( isset( $f[ $tk ] ) && '' !== $f[ $tk ]['current'] ) {
			$token = $f[ $tk ]['current'];
			break;
		}
	}
	?>
	<table class="widefat striped armsa-kv"><tbody>
		<tr><th><?php esc_html_e( 'Member name', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( $user['name'] ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Member email', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( $user['email'] ); ?></td></tr>
		<tr><th><?php esc_html_e( 'ARMember member ID', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( $uid ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Membership plan', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( $row['plan_name'] . ' (#' . $pid . ')' ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Current payment gateway', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( \ARMSA\Subscription_Audit::gateway_label( $row['audit']['gateway'] ) . ( '' !== $row['audit']['gateway'] ? ' (' . $row['audit']['gateway'] . ')' : '' ) ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Current payment mode', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( \ARMSA\Subscription_Audit::mode_label( $row['audit']['mode'] ) ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Existing subscription reference', 'armember-subscription-audit' ); ?></th><td><?php echo '' !== $row['audit']['reference'] ? '<code>' . esc_html( $row['audit']['reference'] ) . '</code> — ' . esc_html( $row['audit']['reference_source'] ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<tr><th><?php esc_html_e( 'Existing payment token / reference', 'armember-subscription-audit' ); ?></th><td><?php echo '' !== $token ? '<code>' . esc_html( $token ) . '</code>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<tr><th><?php esc_html_e( 'Last payment status', 'armember-subscription-audit' ); ?></th><td><?php echo esc_html( ucfirst( $row['audit']['latest_status'] ) ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Next payment due date', 'armember-subscription-audit' ); ?></th><td><?php echo is_numeric( $row['meta']['next_due'] ) && (int) $row['meta']['next_due'] > 0 ? esc_html( wp_date( get_option( 'date_format' ), (int) $row['meta']['next_due'] ) ) : '—'; ?></td></tr>
	</tbody></table>

	<?php /* ---------------- B. Discovered information ---------------- */ ?>
	<h4><?php esc_html_e( 'B. Discovered Gateway Information', 'armember-subscription-audit' ); ?></h4>
	<table class="wp-list-table widefat fixed striped armsa-table">
		<thead><tr>
			<th><?php esc_html_e( 'Field', 'armember-subscription-audit' ); ?></th>
			<th><?php esc_html_e( 'Current value', 'armember-subscription-audit' ); ?></th>
			<th><?php esc_html_e( 'Source', 'armember-subscription-audit' ); ?></th>
			<th><?php esc_html_e( 'Verification status', 'armember-subscription-audit' ); ?></th>
			<th><?php esc_html_e( 'Required / Optional', 'armember-subscription-audit' ); ?></th>
			<th><?php esc_html_e( 'Action', 'armember-subscription-audit' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $a['fields'] as $fk => $fd ) :
			$st = isset( $fstat[ $fd['status'] ] ) ? $fstat[ $fd['status'] ] : array( $fd['status'], 'muted' );
			?>
			<tr>
				<td><strong><?php echo esc_html( $fd['label'] ); ?></strong><br><span class="description"><?php echo esc_html( ucfirst( $fd['store'] ) ); ?> · <?php echo $fd['future'] ? esc_html__( 'needed for future payments', 'armember-subscription-audit' ) : esc_html__( 'informational', 'armember-subscription-audit' ); ?></span></td>
				<td class="armsa-break">
					<?php
					if ( count( $fd['values'] ) > 1 ) {
						echo esc_html( implode( ' | ', $fd['values'] ) );
					} elseif ( '' !== $fd['current'] ) {
						echo '<code>' . esc_html( $fd['current'] ) . '</code>';
					} elseif ( '' !== $fd['proposed'] ) {
						echo '<em>' . esc_html__( 'from gateway:', 'armember-subscription-audit' ) . '</em> <code>' . esc_html( $fd['proposed'] ) . '</code>';
					} else {
						echo '—';
					}
					?>
				</td>
				<td class="armsa-break"><?php echo $fd['sources'] ? esc_html( implode( '; ', $fd['sources'] ) ) : esc_html( $fd['source'] ); ?></td>
				<td><span class="armsa-f armsa-f-<?php echo esc_attr( $st[1] ); ?>"><?php echo esc_html( $st[0] ); ?></span><?php echo '' !== $fd['note'] ? '<br><span class="description">' . esc_html( $fd['note'] ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
				<td><?php echo $fd['required'] ? esc_html__( 'Required', 'armember-subscription-audit' ) : esc_html__( 'Optional', 'armember-subscription-audit' ); ?></td>
				<td>
					<?php
					$labels = array( 'retrieve' => __( 'Retrieve', 'armember-subscription-audit' ), 'verify' => __( 'Verify', 'armember-subscription-audit' ), 'enter' => __( 'Enter manually', 'armember-subscription-audit' ), 'view' => __( 'View', 'armember-subscription-audit' ) );
					foreach ( $fd['actions'] as $act ) {
						if ( 'retrieve' === $act || 'verify' === $act ) {
							Sync_Admin::form_open( 'queue_assess', $uid, $pid );
							echo '<button type="submit" class="button button-small">' . esc_html( $labels[ $act ] ) . '</button></form> ';
						} elseif ( 'enter' === $act ) {
							echo '<a class="button button-small" href="#armsa-enter-' . esc_attr( $pid . '-' . $fk ) . '">' . esc_html( $labels[ $act ] ) . '</a> ';
						}
					}
					?>
					<details><summary><?php esc_html_e( 'View', 'armember-subscription-audit' ); ?></summary>
						<div class="description">
							<?php esc_html_e( 'Storage:', 'armember-subscription-audit' ); ?> <?php echo esc_html( $fd['source'] ); ?><br>
							<?php if ( '' !== $fd['format_hint'] ) : ?><?php esc_html_e( 'Format:', 'armember-subscription-audit' ); ?> <?php echo esc_html( $fd['format_hint'] ); ?><br><?php endif; ?>
							<?php esc_html_e( 'Retrievable automatically:', 'armember-subscription-audit' ); ?> <?php echo $fd['retrievable'] ? esc_html__( 'yes', 'armember-subscription-audit' ) : esc_html__( 'no', 'armember-subscription-audit' ); ?> ·
							<?php esc_html_e( 'Admin input allowed:', 'armember-subscription-audit' ); ?> <?php echo $fd['editable'] ? esc_html__( 'yes (validated, staged)', 'armember-subscription-audit' ) : esc_html__( 'no', 'armember-subscription-audit' ); ?> ·
							<?php esc_html_e( 'Needs gateway verification:', 'armember-subscription-audit' ); ?> <?php echo $fd['verify'] ? esc_html__( 'yes', 'armember-subscription-audit' ) : esc_html__( 'no', 'armember-subscription-audit' ); ?><br>
							<?php if ( '' !== $fd['validation'] ) : ?><?php echo esc_html( $fd['validation'] ); ?><?php endif; ?>
						</div>
					</details>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php /* ---------------- C. Missing information management ---------------- */ ?>
	<h4><?php esc_html_e( 'C. Missing Information / Manual Input', 'armember-subscription-audit' ); ?></h4>
	<?php
	$any = false;
	foreach ( $a['fields'] as $fk => $fd ) :
		if ( ! in_array( 'enter', $fd['actions'], true ) ) {
			continue;
		}
		$any = true;
		?>
		<div class="armsa-enter" id="armsa-enter-<?php echo esc_attr( $pid . '-' . $fk ); ?>">
			<strong><?php echo esc_html( $fd['label'] ); ?></strong>
			<?php if ( $fd['cands'] ) : ?>
				<p class="description"><?php esc_html_e( 'Candidates found at the gateway (matched by e-mail or stored locally). Ownership is NOT proven by e-mail — confirm only after checking the record yourself:', 'armember-subscription-audit' ); ?></p>
				<ul class="armsa-list">
				<?php foreach ( $fd['cands'] as $c ) : ?>
					<li><code><?php echo esc_html( $c['value'] ); ?></code> — <?php echo esc_html( $c['note'] ); ?>
							<?php if ( ! empty( $fd['editable'] ) ) : ?>
								<?php Sync_Admin::form_open( 'stage', $uid, $pid ); ?>
									<input type="hidden" name="field_key" value="<?php echo esc_attr( $fk ); ?>">
									<input type="hidden" name="field_value" value="<?php echo esc_attr( $c['value'] ); ?>">
									<input type="hidden" name="confirm_ownership" value="1">
									<input type="hidden" name="confirm_replace" value="1">
									<input type="hidden" name="confirm_stage" value="1">
									<button type="submit" class="button button-small"><?php esc_html_e( 'Use this one (I verified it belongs to this member)', 'armember-subscription-audit' ); ?></button>
								</form>
							<?php endif; ?>
						</li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php Sync_Admin::form_open( 'stage', $uid, $pid ); ?>
				<input type="hidden" name="field_key" value="<?php echo esc_attr( $fk ); ?>">
				<input type="text" name="field_value" class="regular-text" placeholder="<?php echo esc_attr( $fd['format_hint'] ); ?>" required>
				<label><input type="checkbox" name="confirm_ownership" value="1"> <?php esc_html_e( 'I verified this record belongs to this member', 'armember-subscription-audit' ); ?></label>
				<label><input type="checkbox" name="confirm_replace" value="1"> <?php esc_html_e( 'Replace an existing staged value', 'armember-subscription-audit' ); ?></label>
				<label><input type="checkbox" name="confirm_stage" value="1" required> <?php esc_html_e( 'Save (validated, audited, verified with the gateway before any sync)', 'armember-subscription-audit' ); ?></label>
				<?php Sync_Admin::button( __( 'Save value', 'armember-subscription-audit' ), true ); ?>
			</form>
			<?php
			$staged_val = '';
			if ( $pd['stored'] ) {
				global $wpdb;
				$mt         = \ARMSA\Installer::table( 'mappings' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$staged_val = (string) $wpdb->get_var( $wpdb->prepare( "SELECT value FROM `{$mt}` WHERE user_id=%d AND plan_id=%d AND field_key=%s AND status IN ('pending','verified')", $uid, $pid, $fk ) );
			}
			if ( '' !== $staged_val ) :
				Sync_Admin::form_open( 'discard_staged', $uid, $pid );
				?>
				<input type="hidden" name="field_key" value="<?php echo esc_attr( $fk ); ?>">
				<span class="description"><?php esc_html_e( 'Staged (not in ARMember yet):', 'armember-subscription-audit' ); ?> <code><?php echo esc_html( $staged_val ); ?></code></span>
				<?php Sync_Admin::button( __( 'Discard staged value', 'armember-subscription-audit' ), true ); ?>
				</form>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
	<?php if ( ! $any ) : ?>
		<p class="description"><?php esc_html_e( 'No field needs manual input (or manual entry is not supported/safe for this payment model: such identifiers are created only by the gateway or by WooCommerce).', 'armember-subscription-audit' ); ?></p>
	<?php endif; ?>

	<?php /* ---------------- D. ARMember updates ---------------- */ ?>
	<h4><?php esc_html_e( 'D. ARMember Information Update (what Sync would store)', 'armember-subscription-audit' ); ?></h4>
	<?php if ( empty( $a['proposals'] ) ) : ?>
		<p class="description"><?php echo esc_html( 'ready_for_sync' === $a['overall']['status'] ? '' : __( 'No ARMember update is proposed. Updates are proposed only when the gateway record is verified, ownership is proven and the ARMember field is empty. Existing values are never overwritten, except a "manual" gateway placeholder on a verified Bank Direct Debit or PayPal member; payment mode is never changed.', 'armember-subscription-audit' ) ); ?></p>
	<?php else : ?>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'ARMember location', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Existing value', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Proposed value', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Why it is required', 'armember-subscription-audit' ); ?></th></tr></thead><tbody>
		<?php foreach ( $a['proposals'] as $pr ) : ?>
			<tr><td class="armsa-break"><?php echo esc_html( $pr['location'] ); ?></td><td><?php echo '' === $pr['current'] ? '—' : '<code>' . esc_html( $pr['current'] ) . '</code>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td><code><?php echo esc_html( $pr['proposed'] ); ?></code></td><td><?php echo esc_html( $pr['reason'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>

	<?php /* ---------------- Readiness ---------------- */ ?>
	<h4><?php esc_html_e( 'Gateway Readiness', 'armember-subscription-audit' ); ?></h4>
	<p><span class="armsa-p2 armsa-p2-<?php echo esc_attr( $a['gateway']['status'] ); ?>"><?php echo esc_html( $a['gateway']['label'] ); ?></span> <?php echo esc_html( $a['gateway']['explain'] ); ?></p>
	<?php if ( ! empty( $a['lookup']['attempted'] ) ) : ?>
		<p class="description"><?php echo esc_html( trim( $a['lookup']['sub_detail'] . ' ' . $a['lookup']['ownership_note'] ) ); ?></p>
	<?php endif; ?>

	<h4><?php esc_html_e( 'ARMember Renewal Readiness', 'armember-subscription-audit' ); ?></h4>
	<p><span class="armsa-p2 armsa-p2-<?php echo esc_attr( $a['arm']['status'] ); ?>"><?php echo esc_html( $a['arm']['label'] ); ?></span> <?php echo esc_html( $a['arm']['explain'] ); ?></p>
	<?php if ( ! empty( $a['arm']['checks'] ) ) : ?>
		<ul class="armsa-list armsa-checks">
		<?php foreach ( $a['arm']['checks'] as $c ) : ?>
			<li class="armsa-check-<?php echo esc_attr( $c['status'] ); ?>"><strong><?php echo esc_html( strtoupper( $c['status'] ) ); ?></strong> — <?php echo esc_html( $c['label'] ); ?>: <?php echo esc_html( $c['detail'] ); ?></li>
		<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php /* ---------------- E. Payment history of the former record ---------------- */ ?>
	<?php
	if ( 'recurring' === ( isset( $a['payment_type']['type'] ) ? $a['payment_type']['type'] : '' ) ) :
		$orph = ( new \ARMSA\Payment_Relinker( new \ARMSA\Payment_History() ) )->candidates( $uid, $pid, \ARMSA\Payment_Relinker::refs_from_assessment( $a ), isset( $user['email'] ) ? $user['email'] : '' );
		?>
		<h4><?php esc_html_e( 'E. Payment History of a Former Record', 'armember-subscription-audit' ); ?></h4>
		<?php if ( ! $orph ) : ?>
			<p class="description"><?php esc_html_e( 'No orphaned ARMember payment rows (belonging to a deleted user) match this member by payer e-mail or by the recovered gateway references, so there is no history to reconnect. Payment history is never invented.', 'armember-subscription-audit' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'These payment-log rows belong to a user that no longer exists and match this member. Re-attaching changes only their user id; amounts, dates and tokens are untouched.', 'armember-subscription-audit' ); ?></p>
			<?php Sync_Admin::form_open( 'relink_payments', $uid, $pid ); ?>
			<table class="widefat striped"><thead><tr><th></th><th>#</th><th><?php esc_html_e( 'Former user', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Gateway', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Amount', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Date', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Status', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Matched by', 'armember-subscription-audit' ); ?></th></tr></thead><tbody>
			<?php foreach ( $orph as $o ) : ?>
				<tr><td><input type="checkbox" name="log_ids[]" value="<?php echo esc_attr( $o['log_id'] ); ?>" checked></td><td><?php echo esc_html( $o['log_id'] ); ?></td><td>#<?php echo esc_html( $o['old_user_id'] ); ?></td><td><?php echo esc_html( $o['gateway'] ); ?></td><td><?php echo esc_html( $o['amount'] ); ?></td><td><?php echo esc_html( $o['date'] ); ?></td><td><?php echo esc_html( $o['status'] ); ?></td><td class="armsa-break"><?php echo esc_html( $o['reason'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<p><label><input type="checkbox" name="confirm_relink" value="1" required> <?php esc_html_e( 'I verified these payments belong to this member', 'armember-subscription-audit' ); ?></label></p>
			<?php Sync_Admin::button( __( 'Re-attach selected payments', 'armember-subscription-audit' ), true ); ?>
			</form>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( ! empty( $a['lookup']['transactions'] ) ) : ?>
		<h4><?php esc_html_e( 'F. Stripe Transactions for this Subscription (read-only)', 'armember-subscription-audit' ); ?></h4>
		<p class="description"><?php esc_html_e( 'What Stripe has already billed. These are NOT copied into ARMember by this plugin: ARMember records a payment when Stripe\'s event for it reaches the site. If an invoice below is paid but ARMember shows no payment, resend that event from the Stripe dashboard (Developers → Events → invoice.payment_succeeded → Resend) now that the subscription id is stored.', 'armember-subscription-audit' ); ?></p>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Invoice', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Status', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Paid', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Due', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'Date (UTC)', 'armember-subscription-audit' ); ?></th><th><?php esc_html_e( 'PaymentIntent', 'armember-subscription-audit' ); ?></th></tr></thead><tbody>
		<?php foreach ( $a['lookup']['transactions'] as $tx ) : ?>
			<tr><td><code><?php echo esc_html( $tx['id'] ); ?></code></td><td><?php echo esc_html( $tx['status'] ); ?></td><td><?php echo esc_html( $tx['amount'] . ' ' . $tx['currency'] ); ?></td><td><?php echo esc_html( $tx['due'] . ' ' . $tx['currency'] ); ?></td><td><?php echo esc_html( $tx['date'] ); ?></td><td><code><?php echo esc_html( $tx['intent'] ); ?></code></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>

	</div>
