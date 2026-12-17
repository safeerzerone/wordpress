<?php
/**
 * Run: php tests/run-tests.php
 */

require __DIR__ . '/bootstrap.php';

use ARMGCS\Gc_Client;
use ARMGCS\Gc_Directory;
use ARMGCS\Gc_Status;
use ARMGCS\Policy;
use ARMGCS\Reconciler;

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = array();
function t( $name, $cond, $detail = '' ) {
	if ( $cond ) {
		++$GLOBALS['pass'];
		echo "  ok   $name\n";
	} else {
		$GLOBALS['fail'][] = $name;
		echo "  FAIL $name $detail\n";
	}
}
function section( $s ) {
	echo "\n== $s\n";
}

$NOW = strtotime( '2026-12-16 20:00:00 UTC' );
$DAY = 86400;

function settings( array $o = array() ) {
	return array_merge( array(
		'write_enabled' => 1, 'match_window_days' => 10, 'amount_tolerance' => 0.01, 'lookahead_days' => 7, 'guard_enabled' => 1,
		'allow_failure_release' => 0, 'failure_grace_days' => 7, 'method_labels' => array( 'gocardless', 'pay by bank', 'pay_by_bank' ), 'ambiguous_labels' => array( 'bank direct debit' ),
	), $o );
}
function plan( $NOW, array $o = array() ) {
	return array_merge( array(
		'gateway' => 'gocardless', 'mode' => 'manual_subscription', 'recurring' => true, 'cancelled' => false, 'completed' => 2, 'rec_time' => 'infinite',
		'next_due' => $NOW, 'start' => $NOW - 60 * 86400, 'expire' => 0, 'suspended' => false, 'primary_active' => true, 'amount' => 20.0, 'currency' => 'GBP', 'email' => 'm@example.test',
	), $o );
}
function pay( $id, $status, $charge, array $o = array() ) {
	return array_merge( array(
		'id' => $id, 'status' => $status, 'amount' => 20.0, 'currency' => 'GBP', 'charge_ts' => $charge, 'created_ts' => $charge - 3 * 86400,
		'mandate' => 'MD1', 'subscription' => 'SB1', 'kind' => 'direct_debit', 'scheme' => 'bacs', 'description' => 'Membership',
	), $o );
}
/** Builds a reconciler world. */
function world( $NOW, array $plan_o = array(), array $payments = array(), array $set_o = array() ) {
	$w        = new stdClass();
	$w->store = new Mem_Store();
	$w->arm   = new Fake_Arm();
	$w->gc    = new Fake_Gc();
	$w->arm->plan      = plan( $NOW, $plan_o );
	$w->gc->arr['payments'] = $payments;
	$w->clock = $NOW;
	$w->rec   = new Reconciler( $w->store, $w->arm, $w->gc, settings( $set_o ), function () use ( $w ) {
		return $w->clock;
	} );
	$w->run   = function () use ( $w ) {
		return $w->rec->reconcile_member( 10, 1, array( 'email' => 'm@example.test' ), 'cron', 1 );
	};
	return $w;
}

// ------------------------------------------------------------------------------------------------------------------
section( 'Status mapping' );
t( 'confirmed and paid_out are success', Gc_Status::CLASS_SUCCESS === Gc_Status::classify( 'confirmed' ) && Gc_Status::CLASS_SUCCESS === Gc_Status::classify( 'paid_out' ) );
t( 'pending_submission, submitted and pending_customer_approval stay pending', 3 === count( array_filter( array( 'pending_submission', 'submitted', 'pending_customer_approval' ), function ( $s ) { return Gc_Status::CLASS_PENDING === Gc_Status::classify( $s ); } ) ) );
t( 'failed / cancelled / denied / charged_back are final failures', Gc_Status::is_failure( Gc_Status::classify( 'failed' ) ) && Gc_Status::is_failure( Gc_Status::classify( 'cancelled' ) ) && Gc_Status::is_failure( Gc_Status::classify( 'customer_approval_denied' ) ) && Gc_Status::is_failure( Gc_Status::classify( 'charged_back' ) ) );
t( 'unknown status is neither success nor failure', Gc_Status::CLASS_UNKNOWN === Gc_Status::classify( 'brand_new' ) && ! Gc_Status::is_final( 'unknown' ) );
t( 'pending and unknown never map to an ARMember success', 'pending' === Gc_Status::to_arm( 'pending' ) && 'pending' === Gc_Status::to_arm( 'unknown' ) && 'success' === Gc_Status::to_arm( 'success' ) );

section( 'Eligibility (plan gateway + payment-method metadata + evidence)' );
$S = settings();
t( 'gateway gocardless is eligible', Policy::eligibility( 'gocardless', array(), false, $S )['eligible'] );
t( 'payment method "Pay by bank" is eligible (case-insensitive)', Policy::eligibility( 'woocommerce', array( 'Pay by bank' ), false, $S )['eligible'] );
t( 'payment method "gocardless" with an empty ARMember gateway is eligible', Policy::eligibility( '', array( 'gocardless' ), false, $S )['eligible'] );
t( '"Bank Direct Debit" alone (Stripe BACS) is NOT eligible', ! Policy::eligibility( 'woocommerce', array( 'Bank Direct Debit' ), false, $S )['eligible'] );
t( '"Bank Direct Debit" with GoCardless evidence is eligible', Policy::eligibility( 'woocommerce', array( 'Bank Direct Debit' ), true, $S )['eligible'] );
t( 'Stripe / PayPal gateways are never touched, even with a matching label', ! Policy::eligibility( 'stripe', array( 'Pay by bank' ), true, $S )['eligible'] && ! Policy::eligibility( 'paypal', array( 'gocardless' ), true, $S )['eligible'] );
t( 'unrelated card member is not eligible', ! Policy::eligibility( 'woocommerce', array( 'card' ), false, $S )['eligible'] );

section( 'Failure guard decision' );
$g = function ( $s, $f ) { return Policy::guard( settings( $s ), $f + array( 'error' => false, 'pending' => false, 'failure_ts' => 0, 'now' => 1000000 ) ); };
t( 'pending payment: held', $g( array(), array( 'pending' => true ) )['guard'] );
t( 'technical error: held (not a payment failure)', $g( array(), array( 'error' => true ) )['guard'] );
t( 'confirmed failure, release OFF (default): still held and flagged', $g( array(), array( 'failure_ts' => 1 ) )['guard'] );
t( 'confirmed failure, release ON but inside grace: held', $g( array( 'allow_failure_release' => 1 ), array( 'failure_ts' => 1000000 - 86400 ) )['guard'] );
t( 'confirmed failure, release ON and grace passed: released', ! $g( array( 'allow_failure_release' => 1 ), array( 'failure_ts' => 1000000 - 9 * 86400 ) )['guard'] );
t( 'pending beats a confirmed failure: held', $g( array( 'allow_failure_release' => 1 ), array( 'pending' => true, 'failure_ts' => 1 ) )['guard'] );
t( 'guard switched off: never held', ! $g( array( 'guard_enabled' => 0 ), array( 'pending' => true ) )['guard'] );

// ------------------------------------------------------------------------------------------------------------------
section( 'Reconciler: success path' );
$w = world( $NOW, array(), array( pay( 'PM1', 'confirmed', $NOW - 1 * $DAY ) ) );
$s = ( $w->run )();
t( 'confirmed payment: one log row created with the GoCardless id as transaction id', 1 === $w->arm->count( 'insert' ) && 'PM1' === $w->arm->logs[100]['arm_transaction_id'] && 'success' === $w->arm->logs[100]['arm_transaction_status'] );
t( 'confirmed payment: exactly one counted renewal through ARMember', 1 === $w->arm->count( 'renew' ) && 3 === $w->arm->plan['completed'] );
t( 'mapping stored, applied once, ARMember log linked', 1 === (int) $w->store->payments['PM1']['success_applied'] && 100 === (int) $w->store->payments['PM1']['arm_log_id'] );
for ( $i = 0; $i < 5; $i++ ) {
	( $w->run )();
}
t( 'retrieved 6 times: still one log row and one renewal (idempotent)', 1 === $w->arm->count( 'insert' ) && 1 === $w->arm->count( 'renew' ) && 3 === $w->arm->plan['completed'] );
t( 'status history has one entry for the single status', 1 === count( $w->store->history ) );

section( 'Reconciler: pending monitoring' );
$w = world( $NOW, array(), array( pay( 'PM2', 'submitted', $NOW + 2 * $DAY ) ) );
( $w->run )();
t( 'pending payment: pending log row, NO renewal, completed cycle untouched', 0 === $w->arm->count( 'renew' ) && 2 === $w->arm->plan['completed'] && 'pending' === $w->arm->logs[100]['arm_transaction_status'] );
t( 'pending payment: member held from the ARMember failure cron', 1 === (int) $w->store->members['10:1']['guard'] && 'payment_pending' === $w->store->members['10:1']['guard_reason'] && 'pending' === $w->store->members['10:1']['state'] );
( $w->run )();
t( 'checked again while pending: still one row, still no renewal', 1 === $w->arm->count( 'insert' ) && 0 === $w->arm->count( 'renew' ) );
$w->gc->arr['payments'] = array( pay( 'PM2', 'confirmed', $NOW + 2 * $DAY ) );
$w->clock += 3 * $DAY;
$w->arm->plan['next_due'] = $NOW; // Not yet advanced by anything else.
( $w->run )();
t( 'confirmed days later: the SAME log row becomes success (no second row) and renews once', 1 === $w->arm->count( 'insert' ) && 'success' === $w->arm->logs[100]['arm_transaction_status'] && 1 === $w->arm->count( 'renew' ) );
t( 'status history keeps both transitions', 2 === count( $w->store->history ) );

section( 'Reconciler: failures never suspend or renew' );
foreach ( array( 'failed' => 'failed', 'cancelled' => 'canceled', 'customer_approval_denied' => 'failed', 'charged_back' => 'failed' ) as $gs => $arm_status ) {
	$w = world( $NOW, array(), array( pay( 'PMF', $gs, $NOW - 1 * $DAY ) ) );
	( $w->run )();
	t( "GoCardless $gs: recorded as ARMember '$arm_status', flagged, no renewal, not suspended", 1 === $w->arm->count( 'insert' ) && $arm_status === $w->arm->logs[100]['arm_transaction_status'] && 0 === $w->arm->count( 'renew' ) && ! $w->arm->plan['suspended'] && 1 === (int) $w->store->payments['PMF']['needs_review'] );
}
t( 'failure reason from GoCardless is preserved', false !== strpos( $w->store->payments['PMF']['failure_reason'], 'AUTHORISATION_DISABLED' ) );
t( 'failure: member state is attention and stays held by default (flag, not suspend)', 'attention' === $w->store->members['10:1']['state'] && 1 === (int) $w->store->members['10:1']['guard'] );

section( 'Reconciler: reversal after success' );
$w = world( $NOW, array(), array( pay( 'PMR', 'confirmed', $NOW - $DAY ) ) );
( $w->run )();
$w->gc->arr['payments'] = array( pay( 'PMR', 'charged_back', $NOW - $DAY ) );
( $w->run )();
t( 'late reversal: log row updated to failed, flagged, membership untouched', 'failed' === $w->arm->logs[100]['arm_transaction_status'] && 1 === $w->arm->count( 'renew' ) && 'reversal_after_success' === $w->store->payments['PMR']['review_reason'] );
t( 'late reversal: still only one log row', 1 === $w->arm->count( 'insert' ) );

section( 'Reconciler: ARMember synthetic failure recovery' );
$w = world( $NOW, array( 'completed' => 3, 'next_due' => $NOW + 29 * $DAY, 'suspended' => true ), array( pay( 'PMS', 'confirmed', $NOW - 1 * $DAY ) ) );
$w->arm->synth = array( array( 'id' => 77, 'date_ts' => $NOW - 1 * $DAY, 'amount' => 20.0 ) );
$w->arm->logs[77] = array( 'arm_transaction_status' => 'failed', 'arm_transaction_id' => '-', 'arm_payment_gateway' => 'gocardless' );
( $w->run )();
t( 'synthetic failed row is reconciled in place (no new row inserted)', 0 === $w->arm->count( 'insert' ) && 'success' === $w->arm->logs[77]['arm_transaction_status'] && 'PMS' === $w->arm->logs[77]['arm_transaction_id'] );
t( 'cycle already counted by ARMember is NOT counted again (no renew call, count unchanged)', 0 === $w->arm->count( 'renew' ) && 3 === $w->arm->plan['completed'] );
t( 'membership restored through ARMember when the suspension came from that failure', 1 === $w->arm->count( 'restore' ) && ! $w->arm->plan['suspended'] );
t( 'mapping marked recovered', 1 === (int) $w->store->payments['PMS']['recovered'] );
$w2 = world( $NOW, array( 'completed' => 3, 'next_due' => $NOW + 29 * $DAY, 'suspended' => true ), array( pay( 'PMS', 'confirmed', $NOW - 1 * $DAY ) ) );
$w2->arm->synth   = array( array( 'id' => 77, 'date_ts' => $NOW - 1 * $DAY, 'amount' => 20.0 ) );
$w2->arm->logs[77] = array( 'arm_transaction_status' => 'failed', 'arm_transaction_id' => '-', 'arm_payment_gateway' => 'gocardless' );
$w2->arm->restore = array( 'ok' => true, 'restored' => false, 'why' => 'member_inactive_for_another_reason', 'error' => '' );
( $w2->run )();
t( 'suspension with another reason is left alone and flagged for review', $w2->arm->plan['suspended'] && 1 === (int) $w2->store->payments['PMS']['needs_review'] && 0 === strpos( $w2->store->payments['PMS']['review_reason'], 'recovered_not_unsuspended' ) );
$w3 = world( $NOW, array( 'completed' => 3, 'next_due' => $NOW + 29 * $DAY, 'suspended' => true ), array( pay( 'PMS', 'submitted', $NOW - 1 * $DAY ) ) );
$w3->arm->synth   = array( array( 'id' => 77, 'date_ts' => $NOW - 1 * $DAY, 'amount' => 20.0 ) );
$w3->arm->logs[77] = array( 'arm_transaction_status' => 'failed', 'arm_transaction_id' => '-', 'arm_payment_gateway' => 'gocardless' );
( $w3->run )();
t( 'pending payment after an ARMember failure: failure row kept, nothing marked successful, flagged', 'failed' === $w3->arm->logs[77]['arm_transaction_status'] && 0 === $w3->arm->count( 'restore' ) && 'pending_after_armember_failure' === $w3->store->payments['PMS']['review_reason'] );

section( 'Reconciler: suspension and duplicates' );
$w = world( $NOW, array( 'suspended' => true ), array( pay( 'PMX', 'confirmed', $NOW - $DAY ) ) );
( $w->run )();
t( 'suspended for another reason (no synthetic failure): renewal counted, existing suspension preserved', 1 === $w->arm->count( 'renew' ) && true === $w->arm->calls[1][1] && $w->arm->plan['suspended'] );
$w = world( $NOW, array(), array( pay( 'PMD', 'confirmed', $NOW - $DAY ) ) );
$w->arm->logs[55] = array( 'arm_transaction_id' => 'PMD', 'arm_transaction_status' => 'success', 'arm_payment_gateway' => 'manual' );
( $w->run )();
t( 'a payment-log row that already carries the GoCardless id is reused, never duplicated', 0 === $w->arm->count( 'insert' ) && 55 === (int) $w->store->payments['PMD']['arm_log_id'] );
$w = world( $NOW, array(), array( pay( 'PMM', 'confirmed', $NOW - $DAY ) ) );
$w->store->payments['PMM'] = array( 'gc_payment_id' => 'PMM', 'user_id' => 999, 'plan_id' => 1, 'cycle_key' => 'x', 'cycle_type' => 'open', 'arm_log_id' => 5, 'gc_status' => 'confirmed', 'success_applied' => 1 );
( $w->run )();
t( 'a payment already mapped to a different member is never reassigned', 999 === (int) $w->store->payments['PMM']['user_id'] && 0 === $w->arm->count( 'insert' ) && 0 === $w->arm->count( 'renew' ) );

section( 'Reconciler: initial payment and unmatched payments' );
$w = world( $NOW, array( 'next_due' => $NOW + 20 * $DAY, 'start' => $NOW - 1 * $DAY ), array( pay( 'PMI', 'confirmed', $NOW - 1 * $DAY ) ) );
$w->arm->logs[60] = array( 'arm_transaction_id' => '3926', 'arm_transaction_status' => 'success', 'arm_payment_gateway' => 'woocommerce' );
$s = $w->rec->reconcile_member( 10, 1, array( 'email' => 'm@example.test', 'orders' => array( 'by_payment' => array( 'PMI' => 3926 ) ) ), 'cron', 1 );
t( 'initial (sign-up) payment links to the WooCommerce order log: no duplicate row, no extra renewal', 0 === $w->arm->count( 'insert' ) && 0 === $w->arm->count( 'renew' ) && 60 === (int) $w->store->payments['PMI']['arm_log_id'] );
$w = world( $NOW, array(), array( pay( 'PMU', 'confirmed', $NOW - 120 * $DAY ) ) );
( $w->run )();
t( 'a payment that fits no billing cycle is stored as unmatched and never applied', 'unmatched' === $w->store->payments['PMU']['cycle_type'] && 0 === $w->arm->count( 'insert' ) && 0 === $w->arm->count( 'renew' ) );
$w = world( $NOW, array(), array( pay( 'PMA', 'confirmed', $NOW - $DAY, array( 'amount' => 35.0 ) ) ) );
( $w->run )();
t( 'amount differing from the plan is not applied automatically', 'amount_mismatch' === $w->store->payments['PMA']['review_reason'] && 0 === $w->arm->count( 'renew' ) );
$w = world( $NOW, array(), array( pay( 'PMB', 'confirmed', $NOW - $DAY, array( 'mandate' => '', 'subscription' => '', 'kind' => 'pay_by_bank', 'scheme' => '' ) ) ) );
( $w->run )();
t( 'Pay by Bank payment without a mandate is reconciled and recorded as pay_by_bank', 'pay_by_bank' === $w->store->payments['PMB']['payment_kind'] && '' === $w->store->payments['PMB']['gc_mandate_id'] && 1 === $w->arm->count( 'renew' ) );

section( 'Reconciler: ownership and initial payment (found by the sandbox smoke test)' );
$w = world( $NOW, array(), array( pay( 'PMO', 'confirmed', $NOW - $DAY ) ) );
$w->store->owners['CU1'] = 999;
$w->gc->customer['via']  = 'order_payment_by_email';
( $w->run )();
t( 'a GoCardless customer already linked to another member is never assigned: flagged, nothing saved or applied', 'customer_linked_to_other_member' === $w->store->members['10:1']['reason'] && array() === $w->store->payments && array() === $w->arm->calls );
$w = world( $NOW, array(), array( pay( 'PMO', 'confirmed', $NOW - $DAY ) ) );
$w->store->owners['CU1'] = 10;
( $w->run )();
t( 'a customer linked to this same member is accepted', 1 === $w->arm->count( 'renew' ) );
$w = world( $NOW, array( 'start' => $NOW - 3 * $DAY, 'next_due' => $NOW ), array( pay( 'PMN', 'confirmed', $NOW - 12 * 3600, array( 'created_ts' => $NOW - 3 * $DAY ) ) ) );
$w->rec->reconcile_member( 10, 1, array( 'email' => 'm@example.test', 'orders' => array( 'by_payment' => array( 'PMN' => 3926 ) ) ), 'cron', 1 );
t( 'earliest payment placed through a WooCommerce order at plan start is the initial payment even when its charge date is near the next due date: no renewal counted', 'initial' === $w->store->payments['PMN']['cycle_type'] && 0 === $w->arm->count( 'renew' ) && 1 === $w->arm->count( 'insert' ) && 2 === $w->arm->plan['completed'] );
$w = world( $NOW, array( 'start' => $NOW - 3 * $DAY, 'next_due' => $NOW ), array( pay( 'PMNR', 'confirmed', $NOW - 12 * 3600, array( 'created_ts' => $NOW - 3 * $DAY ) ) ) );
( $w->run )();
t( 'the same payment WITHOUT an order link is not assumed to be the initial one: it renews the open cycle (no silent skip)', 'open' === $w->store->payments['PMNR']['cycle_type'] && 1 === $w->arm->count( 'renew' ) );
$w = world( $NOW, array( 'start' => $NOW - 60 * $DAY ), array( pay( 'PMQ1', 'confirmed', $NOW - 31 * $DAY, array( 'created_ts' => $NOW - 34 * $DAY ) ), pay( 'PMQ2', 'confirmed', $NOW - 12 * 3600, array( 'created_ts' => $NOW - 3 * $DAY ) ) ) );
( $w->run )();
t( 'a later payment is not mistaken for the initial one', 'open' === $w->store->payments['PMQ2']['cycle_type'] && 1 === $w->arm->count( 'renew' ) );
section( 'Reconciler: member-level outcomes' );
$w = world( $NOW );
$w->arm->plan = null;
( $w->run )();
t( 'member without a valid ARMember subscription: investigate, nothing written', 'investigate' === $w->store->members['10:1']['state'] && array() === $w->arm->calls );
$w = world( $NOW );
$w->gc->customer = array( 'status' => 'none', 'customer_id' => '', 'via' => '', 'candidates' => array(), 'error_type' => '', 'message' => '' );
( $w->run )();
t( 'no GoCardless record: flagged for investigation, no ARMember change', 'no_gocardless_record' === $w->store->members['10:1']['reason'] && array() === $w->arm->calls );
$w = world( $NOW );
$w->gc->customer = array( 'status' => 'multiple', 'customer_id' => '', 'via' => '', 'candidates' => array( 'CU1', 'CU2' ), 'error_type' => '', 'message' => '' );
( $w->run )();
t( 'several possible customers: flagged, nothing applied', 'multiple_possible_matches' === $w->store->members['10:1']['reason'] && array() === $w->arm->calls );
$w = world( $NOW, array(), array( pay( 'PM0', 'confirmed', $NOW - 10 * $DAY ) ) );
$w->gc->arr['subscriptions'] = array();
$w->gc->arr['payments']      = array();
( $w->run )();
t( 'mandate but no recurring schedule or payment while a cycle is due: investigate', 'mandate_only' === $w->store->members['10:1']['schedule_state'] && 'investigate' === $w->store->members['10:1']['state'] );
$w = world( $NOW, array(), array() );
( $w->run )();
t( 'active GoCardless subscription recognised as the recurring arrangement', 'subscription' === $w->store->members['10:1']['schedule_state'] && 'SB1' === $w->store->members['10:1']['gc_subscription_id'] );

section( 'Reconciler: technical errors are never payment failures' );
foreach ( array( 'connection' => 'Could not reach GoCardless.', 'auth' => 'rejected the access token', 'rate_limit' => 'rate limit', 'api_server' => 'server error' ) as $type => $msg ) {
	$w = world( $NOW );
	$w->gc->arr = array( 'ok' => false, 'error_type' => $type, 'message' => $msg, 'mandates' => array(), 'subscriptions' => array(), 'payments' => array() );
	( $w->run )();
	t( "$type: state error, member held, no payment row, no ARMember write", 'error' === $w->store->members['10:1']['state'] && 1 === (int) $w->store->members['10:1']['guard'] && array() === $w->store->payments && array() === $w->arm->calls && $type === $w->store->audit[0]['error_type'] );
}
$w = world( $NOW );
$w->gc->customer = array( 'status' => 'error', 'customer_id' => '', 'via' => '', 'candidates' => array(), 'error_type' => 'connection', 'message' => 'timeout', 'error_type' => 'connection' );
( $w->run )();
t( 'identity lookup timeout: error, not "no GoCardless record"', 'error' === $w->store->members['10:1']['state'] );

section( 'Reconciler: ARMember-side technical failure and safe retry' );
$w = world( $NOW, array(), array( pay( 'PMT', 'confirmed', $NOW - $DAY ) ) );
$w->arm->renew_error = 'ARMember made no change to the subscription.';
$s = ( $w->run )();
t( 'renewal failure is a sync error: payment fact stored, not applied, not a payment failure', 1 === $s['errors'] && 'confirmed' === $w->store->payments['PMT']['gc_status'] && 0 === (int) $w->store->payments['PMT']['success_applied'] && '' !== $w->store->payments['PMT']['sync_error'] && 'armember' === $w->store->audit[0]['error_type'] );
$w->arm->renew_error = '';
$w->arm->plan['completed'] = 3; // ARMember did advance the count in the failed attempt.
( $w->run )();
t( 'retry after a partial attempt does not count the cycle twice', 3 === $w->arm->plan['completed'] && 1 === (int) $w->store->payments['PMT']['success_applied'] && 1 === $w->arm->count( 'insert' ) );

section( 'Reconciler: review mode' );
$w = world( $NOW, array(), array( pay( 'PMV', 'confirmed', $NOW - $DAY ), pay( 'PMW', 'failed', $NOW - 40 * $DAY ) ), array( 'write_enabled' => 0 ) );
( $w->run )();
t( 'review mode never writes to ARMember', array() === $w->arm->calls && 2 === $w->arm->plan['completed'] );
t( 'review mode still records GoCardless facts and history in the plugin tables', 'confirmed' === $w->store->payments['PMV']['gc_status'] && count( $w->store->history ) >= 1 );
t( 'review mode audit says it would have acted', (bool) array_filter( $w->store->audit, function ( $e ) { return false !== strpos( $e['result'], 'review_mode' ); } ) );

// ------------------------------------------------------------------------------------------------------------------
section( 'GoCardless client' );
$sleeps = array();
$sleeper = function ( $us ) use ( &$sleeps ) { $sleeps[] = $us; };
$h = new Fake_Http();
$h->route( 'api-sandbox.gocardless.com/payments/PM1', array( array( 'code' => 429, 'retry_after' => 1 ), array( 'code' => 200, 'body' => array( 'payments' => array( 'id' => 'PM1' ) ) ) ) );
$c = new Gc_Client( $h, 'tok', true, 0, $sleeper );
$r = $c->get( 'payments/PM1' );
t( 'rate limit (429) is retried and then succeeds', $r['ok'] && 2 === count( $h->calls ) );
$h = new Fake_Http();
$h->route( 'payments/PM1', array( 'code' => 401, 'body' => array( 'error' => array( 'message' => 'Access token not active' ) ) ) );
$r = ( new Gc_Client( $h, 'tok', false, 0, $sleeper ) )->get( 'payments/PM1' );
t( '401 is classified as an authentication error', 'auth' === $r['type'] && 1 === count( $h->calls ) );
$h = new Fake_Http();
$h->route( 'payments', array( 'code' => 500 ) );
$r = ( new Gc_Client( $h, 'tok', false, 0, $sleeper ) )->get( 'payments' );
t( 'persistent 5xx: retried twice, then classified as a GoCardless server error', 'api_server' === $r['type'] && 3 === count( $h->calls ) );
$h = new Fake_Http();
$h->route( 'payments', array( 'code' => 0, 'error' => 'cURL error 28: timeout' ) );
$r = ( new Gc_Client( $h, 'tok', false, 0, $sleeper ) )->get( 'payments' );
t( 'timeout: classified as a connection error', 'connection' === $r['type'] );
$h = new Fake_Http();
$h->route( 'customers', array( 'code' => 400, 'body' => array( 'error' => array( 'type' => 'invalid_api_usage', 'message' => 'Combination of filters requested is invalid' ) ) ) );
t( 'refused filter combination is classified as invalid_filter', 'invalid_filter' === ( new Gc_Client( $h, 'tok', false, 0, $sleeper ) )->get( 'customers', array( 'email' => 'x' ) )['type'] );
$h = new Fake_Http();
$h->route( 'payments?limit=2', array( 'code' => 200, 'body' => array( 'payments' => array( array( 'id' => 'A' ), array( 'id' => 'B' ) ), 'meta' => array( 'cursors' => array( 'after' => 'B' ) ) ) ) );
$h->route( 'payments?limit=2&after=B', array( 'code' => 200, 'body' => array( 'payments' => array( array( 'id' => 'C' ) ), 'meta' => array( 'cursors' => array( 'after' => null ) ) ) ) );
$r = ( new Gc_Client( $h, 'tok', false, 0, $sleeper ) )->list_all( 'payments', 'payments', array(), 5, 2 );
t( 'cursor pagination follows meta.cursors.after to the end', $r['ok'] && 3 === count( $r['items'] ) && ! $r['truncated'] );
t( 'malformed paths are refused (no request sent)', false === ( new Gc_Client( new Fake_Http(), 'tok', false, 0, $sleeper ) )->get( 'payments/../x' )['ok'] );
$src = file_get_contents( dirname( __DIR__ ) . '/includes/class-gc-client.php' ) . file_get_contents( dirname( __DIR__ ) . '/includes/class-http.php' ) . file_get_contents( dirname( __DIR__ ) . '/includes/class-gc-directory.php' );
t( 'GoCardless code has no write verb (GET only)', false === stripos( $src, 'wp_remote_post' ) && false === stripos( $src, 'create_payment' ) && false === stripos( $src, 'create_subscription' ) && false === stripos( $src, 'create_mandate' ) && false === stripos( $src, 'CURLOPT_POST' ) && false === stripos( $src, "'method'" ) );
$all = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes' ) ) as $f ) {
	if ( substr( $f, -4 ) === '.php' ) {
		$all .= file_get_contents( $f );
	}
}
t( 'no code path can create a payment, mandate or subscription at GoCardless', ! preg_match( '/(create_payment|create_mandate|create_subscription|retry_payment|billing_requests|redirect_flows)/i', $all ) );
t( 'ARMember payment-log rows are only inserted through arm_add_transaction', false === stripos( $all, "insert( \$this->log_table()" ) && false !== stripos( $all, 'arm_add_transaction' ) );

section( 'GoCardless directory: customer resolution' );
function dir_with( Fake_Http $h ) {
	return new Gc_Directory( new Gc_Client( $h, 'tok', true, 0, function () {} ), 5 );
}
$GLOBALS['__transients'] = array();
$h = new Fake_Http();
$h->route( 'customers/CU1', array( 'code' => 200, 'body' => array( 'customers' => array( 'id' => 'CU1', 'email' => 'm@example.test' ) ) ) );
$r = dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => 'CU1', 'orders' => array() ) );
t( 'stored user-meta customer id is used directly', 'ok' === $r['status'] && 'CU1' === $r['customer_id'] && 'user_meta' === $r['via'] );
$h = new Fake_Http();
$h->route( 'mandates/MD1', array( 'code' => 200, 'body' => array( 'mandates' => array( 'id' => 'MD1', 'links' => array( 'customer' => 'CU5' ) ) ) ) );
$h->route( 'customers/CU5', array( 'code' => 200, 'body' => array( 'customers' => array( 'id' => 'CU5', 'email' => 'other@example.test' ) ) ) );
$r = dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => '', 'orders' => array( 'mandates' => array( 'MD1' => true ), 'payments' => array() ) ) );
t( 'an order placed by the member resolves the customer through its mandate (stronger than e-mail)', 'ok' === $r['status'] && 'CU5' === $r['customer_id'] && 'order_mandate' === $r['via'] );
$r = dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => '', 'orders' => array( 'mandates' => array( 'MD1' => false ), 'payments' => array() ) ) );
t( 'an order found only by billing e-mail is rejected when the GoCardless e-mail differs', 'ok' !== $r['status'] );
$h = new Fake_Http();
$h->route( 'customers/CU1', array( 'code' => 200, 'body' => array( 'customers' => array( 'id' => 'CU1', 'email' => 'a@x.test' ) ) ) );
$h->route( 'customers/CU2', array( 'code' => 200, 'body' => array( 'customers' => array( 'id' => 'CU2', 'email' => 'b@x.test' ) ) ) );
$r = dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => 'CU1', 'known_customer' => 'CU2', 'orders' => array() ) );
t( 'two different customers from strong sources: multiple (manual review)', 'multiple' === $r['status'] && 2 === count( $r['candidates'] ) );
$h = new Fake_Http();
$h->route( 'api-sandbox.gocardless.com/customers?limit=500', array( 'code' => 200, 'body' => array( 'customers' => array( array( 'id' => 'CU7', 'email' => 'M@Example.test ' ), array( 'id' => 'CU8', 'email' => 'x@y.test' ) ) ) ) );
$GLOBALS['__transients'] = array();
$r = dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => '', 'orders' => array() ) );
t( 'no stronger identifier: exact e-mail match in the scanned list (no e-mail filter sent)', 'ok' === $r['status'] && 'CU7' === $r['customer_id'] && 'email_scan' === $r['via'] && ! array_filter( $h->calls, function ( $u ) { return false !== strpos( $u, 'email=' ); } ) );
$h = new Fake_Http();
$h->route( 'customers?limit=500', array( 'code' => 200, 'body' => array( 'customers' => array( array( 'id' => 'CU7', 'email' => 'm@example.test' ), array( 'id' => 'CU9', 'email' => 'm@example.test' ) ) ) ) );
$GLOBALS['__transients'] = array();
t( 'two customers with the same e-mail: multiple, never guessed', 'multiple' === dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => '', 'orders' => array() ) )['status'] );
$h = new Fake_Http();
$h->route( 'customers/CU1', array( 'code' => 500 ) );
$r = dir_with( $h )->resolve_customer( array( 'email' => 'm@example.test', 'user_meta_customer' => 'CU1', 'orders' => array() ) );
t( 'GoCardless outage while resolving: error, not "none"', 'error' === $r['status'] && 'api_server' === $r['error_type'] );

section( 'GoCardless directory: arrangement (mandates, subscriptions, payments)' );
$GLOBALS['__transients'] = array();
$h = new Fake_Http();
$h->route( 'mandates?customer=CU1', array( 'code' => 200, 'body' => array( 'mandates' => array( array( 'id' => 'MD1', 'status' => 'active', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU1' ) ) ) ) ) );
$h->route( 'subscriptions?customer=CU1', array( 'code' => 200, 'body' => array( 'subscriptions' => array() ) ) );
$h->route( 'payments?customer=CU1', array( 'code' => 200, 'body' => array( 'payments' => array( array( 'id' => 'PMP', 'status' => 'confirmed', 'amount' => 2000, 'currency' => 'gbp', 'charge_date' => '2026-12-10', 'created_at' => '2026-12-05T10:00:00Z', 'links' => array() ) ) ) ) );
$h->route( 'payments?mandate=MD1', array( 'code' => 200, 'body' => array( 'payments' => array( array( 'id' => 'PMD', 'status' => 'pending_submission', 'amount' => 2000, 'currency' => 'GBP', 'charge_date' => '2026-12-16', 'created_at' => '2026-12-12T10:00:00Z', 'links' => array( 'mandate' => 'MD1' ) ) ) ) ) );
$r  = dir_with( $h )->arrangement( 'CU1' );
$by = array();
foreach ( $r['payments'] as $p ) {
	$by[ $p['id'] ] = $p;
}
t( 'payments of the customer and of its mandates are merged without duplicates', $r['ok'] && 2 === count( $r['payments'] ) );
t( 'payment on a bacs mandate is Direct Debit; one without a mandate is Pay by Bank', 'direct_debit' === $by['PMD']['kind'] && 'bacs' === $by['PMD']['scheme'] && 'pay_by_bank' === $by['PMP']['kind'] && '' === $by['PMP']['mandate'] );
t( 'amounts are converted from minor units and statuses kept raw', 20.0 === $by['PMP']['amount'] && 'GBP' === $by['PMP']['currency'] && 'pending_submission' === $by['PMD']['status'] );
$GLOBALS['__transients'] = array();
$h = new Fake_Http();
$bad = array( 'code' => 400, 'body' => array( 'error' => array( 'type' => 'invalid_api_usage', 'message' => 'Combination of filters requested is invalid' ) ) );
$h->route( 'mandates?customer=CU1', $bad );
$h->route( 'mandates?limit=500', array( 'code' => 200, 'body' => array( 'mandates' => array( array( 'id' => 'MD1', 'status' => 'active', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU1' ) ), array( 'id' => 'MD2', 'status' => 'active', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU2' ) ) ) ) ) );
$h->route( 'subscriptions?customer=', $bad );
$h->route( 'subscriptions?limit=500', array( 'code' => 200, 'body' => array( 'subscriptions' => array() ) ) );
$h->route( 'payments?customer=', $bad );
$h->route( 'payments?mandate=', $bad );
$h->route( 'payments?limit=500', array( 'code' => 200, 'body' => array( 'payments' => array(
	array( 'id' => 'PM_A', 'status' => 'confirmed', 'amount' => 2000, 'currency' => 'GBP', 'charge_date' => '2026-12-10', 'created_at' => '2026-12-05T10:00:00Z', 'links' => array( 'mandate' => 'MD1' ) ),
	array( 'id' => 'PM_B', 'status' => 'confirmed', 'amount' => 2000, 'currency' => 'GBP', 'charge_date' => '2026-12-10', 'created_at' => '2026-12-05T10:00:00Z', 'links' => array( 'mandate' => 'MD2' ) ),
) ) ) );
$r = dir_with( $h )->arrangement( 'CU1' );
t( 'refused filters fall back to a scan and keep only this customer\'s records', $r['ok'] && 1 === count( $r['payments'] ) && 'PM_A' === $r['payments'][0]['id'] && 1 === count( $r['mandates'] ) );
$h = new Fake_Http();
$h->route( 'mandates?customer=CU1', array( 'code' => 401, 'body' => null ) );
$r = dir_with( $h )->arrangement( 'CU1' );
t( 'authentication failure while reading the arrangement is reported as auth', ! $r['ok'] && 'auth' === $r['error_type'] );

echo "\n" . $GLOBALS['pass'] . ' passed, ' . count( $GLOBALS['fail'] ) . " failed\n";
if ( $GLOBALS['fail'] ) {
	echo 'Failed: ' . implode( '; ', $GLOBALS['fail'] ) . "\n";
	exit( 1 );
}
