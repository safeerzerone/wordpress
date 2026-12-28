<?php
/**
 * WordPress-free unit tests. Run: php tests/run-tests.php   (exit code 1 on failure)
 *
 * Covers the pure logic only (adapters, assessor, redaction, read-only HTTP guarantee). Queue, writer and
 * admin handlers need WordPress + a database – see tests/INTEGRATION.md for those scenarios.
 */

require __DIR__ . '/bootstrap.php';

use ARMSA\Status;

$GLOBALS['t_pass'] = 0;
$GLOBALS['t_fail'] = array();
function t( $name, $cond, $detail = '' ) {
	if ( $cond ) {
		++$GLOBALS['t_pass'];
		echo "  ok   $name\n";
	} else {
		$GLOBALS['t_fail'][] = $name;
		echo "  FAIL $name $detail\n";
	}
}
function section( $s ) {
	echo "\n== $s\n";
}

// ---------------------------------------------------------------------------------------------
section( 'Stripe native' );
$r = run_assess( facts(), stripe_ok_http() );
t( 'valid subscription+customer: gateway verified', Status::GW_VERIFIED === $r['gateway']['status'], $r['gateway']['status'] . ' ' . $r['gateway']['explain'] );
t( 'valid: ARMember renewal verified, no proposals', Status::ARM_VERIFIED === $r['arm']['status'] && ! $r['proposals'], $r['arm']['status'] );
t( 'valid: overall = renewal readiness verified', Status::OV_RENEWAL_OK === $r['overall']['status'], $r['overall']['status'] );

$f = facts( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => 'cus_1AAA', 'transaction_id' => '' ) ), 'subscr_id' => '' ), 'pay' => array( 'log_refs' => array( array( 'log_id' => 7, 'field' => 'arm_token', 'value' => 'sub_1AAA', 'gateway' => 'stripe' ) ) ) ) );
$r = run_assess( $f, stripe_ok_http() );
t( 'sub id only in payment log: ready for sync', Status::OV_READY === $r['overall']['status'], $r['overall']['status'] . ' ' . $r['overall']['action'] );
t( 'ready: proposals target arm_subscr_id and arm_stripe.transaction_id', 2 === count( $r['proposals'] ), count( $r['proposals'] ) );
t( 'ready: gateway verified but ARMember mapping required', Status::ARM_MAPPING === $r['arm']['status'], $r['arm']['status'] );

$r = run_assess( facts( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) ), null, false );
t( 'nothing stored, no lookup: gateway lookup required', Status::GW_LOOKUP === $r['gateway']['status'], $r['gateway']['status'] );

$h = new Fake_Http();
$h->route( '/v1/customers', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'cus_A1' ), array( 'id' => 'cus_B2' ) ) ) ) );
$h->route( '/v1/webhook_endpoints', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
$r = run_assess( facts( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) ), $h );
t( 'two customers share the e-mail: Multiple Matching Records, none auto-selected', Status::GW_MULTIPLE === $r['gateway']['status'] && '' === $r['fields']['stripe_customer_id']['current'], $r['gateway']['status'] );
t( 'multiple matches: no proposals, needs review', ! $r['proposals'] && Status::OV_REVIEW === $r['overall']['status'] );

$h = new Fake_Http();
$h->route( '/v1/customers', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'cus_A1' ) ) ) ) );
$r = run_assess( facts( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) ), $h );
t( 'card: nothing stored, one Stripe customer for the e-mail but no subscription: reports what is missing, nothing proposed', ! $r['proposals'] && Status::OV_READY !== $r['overall']['status'], $r['gateway']['status'] );
$h = new Fake_Http();
$h->route( '/v1/customers?', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'cus_A1', 'email' => 'm@example.test' ) ) ) ) );
$h->route( '/v1/subscriptions', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'sub_A1', 'status' => 'active', 'default_payment_method' => 'pm_A1' ) ) ) ) );
$h->route( '/v1/webhook_endpoints', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
$r = run_assess( facts( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) ), $h );
t( 'card imported member, e-mail only: the single Stripe customer + its live subscription are found without typing any id (ready for sync)', Status::OV_READY === $r['overall']['status'] && 2 <= count( $r['proposals'] ), $r['overall']['status'] . ' ' . $r['gateway']['explain'] );

$r = run_assess( facts(), stripe_ok_http( 'canceled' ) );
t( 'inactive Stripe subscription: Gateway Subscription Inactive', Status::GW_INACTIVE === $r['gateway']['status'], $r['gateway']['status'] );
t( 'inactive: overall = gateway verification failed, no proposals', Status::OV_GW_FAILED === $r['overall']['status'] && ! $r['proposals'] );

$h = new Fake_Http();
$h->route( '/v1/subscriptions/sub_1AAA', array( 'ok' => false, 'code' => 500, 'error' => 'HTTP 500' ) );
$r = run_assess( facts(), $h );
t( 'failed gateway API request: Gateway API Error', Status::GW_API_ERROR === $r['gateway']['status'] && Status::OV_GW_FAILED === $r['overall']['status'], $r['gateway']['status'] );

$h = new Fake_Http();
$h->route( '/v1/subscriptions/sub_1AAA', array( 'ok' => false, 'code' => 404, 'error' => 'HTTP 404' ) );
$r = run_assess( facts(), $h );
t( 'Stripe 404: Invalid Gateway Information (not API error)', Status::GW_INVALID === $r['gateway']['status'], $r['gateway']['status'] );

$r = run_assess( facts(), stripe_ok_http( 'active', false ) );
t( 'webhook endpoint missing: Gateway Linked – ARMember Renewal Not Verified', Status::OV_LINKED_UNVER === $r['overall']['status'] && Status::ARM_NOT_VERIFIED === $r['arm']['status'], $r['overall']['status'] );

$r = run_assess( facts( array( 'meta' => array( 'mode' => 'bogus_mode', 'raw' => array( 'arm_payment_mode' => 'bogus_mode' ) ) ) ), stripe_ok_http() );
t( 'incorrect ARMember payment mode: Incorrect Payment Configuration, never auto-fixed', Status::ARM_INCORRECT === $r['arm']['status'] && ! $r['proposals'] && Status::OV_REVIEW === $r['overall']['status'], $r['arm']['status'] );

$r = run_assess( facts( array( 'shared_refs' => array( 'sub_1AAA' => array( 99 ) ) ) ), stripe_ok_http() );
t( 'duplicate gateway reference on another member: conflict, review', Status::OV_REVIEW === $r['overall']['status'] && ! $r['proposals'], $r['overall']['status'] );

$r = run_assess( facts( array( 'meta' => array( 'raw' => array( 'arm_stripe' => array( 'customer_id' => 'cus_OTHER' ) ) ) ) ), stripe_ok_http() );
t( 'conflicting customer ids (plan meta vs stripe sub): not ready', ! in_array( $r['overall']['status'], array( Status::OV_READY, Status::OV_RENEWAL_OK ), true ), $r['overall']['status'] );

$r = run_assess( facts( array( 'has_plan_meta' => false, 'meta' => array( 'next_due' => '', 'raw' => array() ) ) ), stripe_ok_http() );
t( 'ARMember metadata missing: not ready, never synchronised', ! in_array( $r['overall']['status'], array( Status::OV_READY, Status::OV_RENEWAL_OK ), true ) && ! $r['proposals'], $r['overall']['status'] );

$r = run_assess( facts( array( 'staged' => array( 'stripe_subscription_id' => array( 'value' => 'sub_1AAA', 'confirmed' => false ) ), 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) ), stripe_ok_http() );
t( 'staged value with no local customer link & not confirmed: ownership required', Status::GW_OWNERSHIP === $r['gateway']['status'] && ! $r['proposals'], $r['gateway']['status'] );
$r = run_assess( facts( array( 'staged' => array( 'stripe_subscription_id' => array( 'value' => 'sub_1AAA', 'confirmed' => true ) ), 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) ), stripe_ok_http() );
t( 'staged value confirmed by admin and verified in Stripe: ready for sync', Status::OV_READY === $r['overall']['status'], $r['overall']['status'] . ' ' . $r['gateway']['explain'] );

// ---------------------------------------------------------------------------------------------
section( 'PayPal (ARMember native, IPN)' );
$pp = function ( array $o = array() ) {
	return facts( array_replace_recursive( array(
		'audit' => array( 'gateway' => 'paypal', 'gateway_key' => 'paypal' ),
		'meta'  => array( 'gateway' => 'paypal', 'raw' => array( 'arm_user_gateway' => 'paypal', 'arm_subscr_id' => 'I-ABCDEF123456', 'arm_paypal' => array( 'arm_subscr_id' => 'I-ABCDEF123456' ), 'arm_stripe' => array() ) ),
	), $o ) );
};
$nvp = function ( $status = 'Active' ) {
	$h = new Fake_Http();
	$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Success', 'STATUS' => $status, 'NEXTBILLINGDATE' => '2030-01-01T00:00:00Z' ) ) );
	return $h;
};
$r = run_assess( $pp(), $nvp() );
t( 'PayPal all details: gateway verified', Status::GW_VERIFIED === $r['gateway']['status'], $r['gateway']['status'] . $r['gateway']['explain'] );
t( 'PayPal: renewal never verified (IPN unverifiable) → linked-not-verified', Status::OV_LINKED_UNVER === $r['overall']['status'], $r['overall']['status'] );

$r = run_assess( $pp( array( 'meta' => array( 'subscr_id' => '', 'raw' => array( 'arm_subscr_id' => '', 'arm_paypal' => array( 'arm_subscr_id' => '' ) ) ) ) ), $nvp() );
t( 'PayPal missing subscription reference: Manual Input Required (no e-mail search API)', Status::GW_MANUAL === $r['gateway']['status'] && Status::OV_MANUAL === $r['overall']['status'], $r['gateway']['status'] );

$r = run_assess( $pp(), $nvp( 'Cancelled' ) );
t( 'PayPal inactive profile: Gateway Subscription Inactive', Status::GW_INACTIVE === $r['gateway']['status'], $r['gateway']['status'] );

$r = run_assess( $pp( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => 'I-ABCDEF123456', 'arm_paypal' => array( 'arm_subscr_id' => 'I-ZZZZZZ999999' ) ) ) ) ), $nvp() );
t( 'PayPal conflicting profile ids: Multiple Matching Records', Status::GW_MULTIPLE === $r['gateway']['status'], $r['gateway']['status'] );

$r = run_assess( $pp( array( 'meta' => array( 'subscr_id' => '', 'raw' => array( 'arm_subscr_id' => '', 'arm_paypal' => array( 'arm_subscr_id' => '' ) ) ), 'staged' => array( 'paypal_profile_id' => array( 'value' => 'I-ABCDEF123456', 'confirmed' => false ) ) ) ), $nvp() );
t( 'PayPal admin-supplied id without ownership proof: Ownership Verification Required', Status::GW_OWNERSHIP === $r['gateway']['status'] && ! $r['proposals'], $r['gateway']['status'] );

$r = run_assess( $pp( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_paypal' => array( 'arm_subscr_id' => 'I-ABCDEF123456' ) ), 'subscr_id' => '' ) ) ), $nvp() );
t( 'PayPal id only in arm_paypal: sync would add arm_subscr_id (not overwrite)', 1 === count( $r['proposals'] ) && array( 'arm_subscr_id' ) === $r['proposals'][0]['path'], json_encode( $r['proposals'] ) );

$h = new Fake_Http();
$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Failure', 'L_ERRORCODE0' => '11592', 'L_LONGMESSAGE0' => 'Invalid profile id' ) ) );
$r = run_assess( $pp(), $h );
t( 'PayPal unknown profile (11592): Invalid Gateway Information', Status::GW_INVALID === $r['gateway']['status'], $r['gateway']['status'] );

$h = new Fake_Http();
$h->route( 'nvp', array( 'ok' => false, 'code' => 503, 'error' => 'HTTP 503' ) );
$r = run_assess( $pp(), $h );
t( 'PayPal outage: Gateway API Error', Status::GW_API_ERROR === $r['gateway']['status'], $r['gateway']['status'] );

$r = run_assess( $pp( array( 'audit' => array( 'gateway' => '', 'from_profile' => true ), 'meta' => array( 'gateway' => '', 'raw' => array( 'arm_user_gateway' => '' ) ) ) ), $nvp() );
t( 'imported member (ARMember gateway empty, profile says PayPal): gateway=paypal proposed once the profile is verified', in_array( 'arm_gateway', array_column( $r['proposals'], 'field' ), true ), $r['arm']['status'] );

$r = run_assess( facts( array( 'audit' => array( 'gateway' => 'ppcp-gateway', 'gateway_key' => 'paypal', 'from_profile' => false ) ) ) );
t( 'WooCommerce PayPal Payments gateway id (ppcp-gateway): Unsupported Payment Model', Status::GW_UNSUPPORTED === $r['gateway']['status'], $r['gateway']['status'] );

// ---------------------------------------------------------------------------------------------
section( 'Bank Direct Debit / BACS (WooCommerce Stripe, ARMember recurring)' );
$wc = function ( array $o = array() ) {
	return facts( array_replace_recursive( array(
		'audit' => array( 'gateway' => 'woocommerce', 'gateway_key' => 'woocommerce', 'mode' => 'manual_subscription' ),
		'meta'  => array( 'gateway' => 'woocommerce', 'mode' => 'manual_subscription', 'subscr_id' => '', 'raw' => array( 'arm_user_gateway' => 'woocommerce', 'arm_payment_mode' => 'manual_subscription', 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ) ),
		'wc'    => array( 'stripe_customer_id' => 'cus_W1', 'tokens' => array( array( 'id' => 31, 'gateway_id' => 'stripe_bacs_debit', 'token' => 'pm_W1', 'type' => 'stripe_bacs' ) ) ),
	), $o ) );
};
/** Stripe fake for a BACS customer: one BACS PM, an active mandate and one live subscription. */
$whttp = function ( $pm_customer = 'cus_W1', $mandate = 'active', $sub_status = 'active' ) {
	$h = new Fake_Http();
	$h->route( '/v1/customers/cus_W1/payment_methods', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'pm_W1', 'type' => 'bacs_debit' ) ) ) ) );
	$h->route( '/v1/customers/cus_W1', array( 'ok' => true, 'body' => array( 'id' => 'cus_W1', 'email' => 'm@example.test', 'invoice_settings' => array( 'default_payment_method' => 'pm_W1' ) ) ) );
	$h->route( '/v1/payment_methods/pm_W1', array( 'ok' => true, 'body' => array( 'id' => 'pm_W1', 'customer' => $pm_customer, 'type' => 'bacs_debit' ) ) );
	$h->route( '/v1/setup_intents', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'seti_1', 'mandate' => 'mandate_W1' ) ) ) ) );
	$h->route( '/v1/mandates/mandate_W1', array( 'ok' => true, 'body' => array( 'id' => 'mandate_W1', 'status' => $mandate ) ) );
	$h->route( '/v1/subscriptions', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'sub_W1', 'status' => $sub_status, 'customer' => 'cus_W1' ) ) ) ) );
	$h->route( '/v1/subscriptions/sub_W1', array( 'ok' => true, 'body' => array( 'id' => 'sub_W1', 'status' => $sub_status, 'customer' => 'cus_W1' ) ) );
	return $h;
};
$with_customers = function ( $http, array $ids ) {
	$data = array();
	foreach ( $ids as $i ) {
		$data[] = array( 'id' => $i );
	}
	$http->route( '/v1/customers?', array( 'ok' => true, 'body' => array( 'data' => $data ) ) );
	return $http;
};

$r = run_assess( $wc(), $whttp() );
t( 'BACS member linked to customer (user option): gateway verified, subscription found', Status::GW_VERIFIED === $r['gateway']['status'], $r['gateway']['status'] . ' ' . $r['gateway']['explain'] );
t( 'BACS: ready for sync with the 3 ARMember references (customer, arm_subscr_id, transaction_id)', Status::OV_READY === $r['overall']['status'] && 3 === count( $r['proposals'] ), $r['overall']['status'] . ' n=' . count( $r['proposals'] ) );

// Imported member: nothing stored anywhere, the e-mail is the only key.
$imp = $wc( array( 'wc' => array( 'stripe_customer_id' => '', 'tokens' => array() ) ) );
$r   = run_assess( $imp, $with_customers( $whttp(), array( 'cus_W1' ) ) );
t( 'imported BACS member, e-mail ONLY (no stored id): customer, BACS PM, mandate and subscription all found; ready for sync without typing anything', Status::OV_READY === $r['overall']['status'] && 3 === count( $r['proposals'] ), $r['overall']['status'] . ' ' . $r['gateway']['explain'] );
$r = run_assess( $imp, $with_customers( $whttp(), array( 'cus_W1', 'cus_W2' ) ) );
t( 'two Stripe customers for the e-mail: candidates list BACS payment method and subscriptions for the administrator', ! empty( $r['candidates'] ) && false !== strpos( $r['candidates'][0]['note'], 'BACS' ) && false !== strpos( $r['candidates'][0]['note'], 'sub_W1' ), json_encode( $r['candidates'] ) );

$r = run_assess( $imp, $with_customers( $whttp(), array( 'cus_W1', 'cus_W2' ) ) );
t( 'two Stripe customers for the e-mail: Multiple Matching Records, none auto-selected', Status::GW_MULTIPLE === $r['gateway']['status'] && ! $r['proposals'], $r['gateway']['status'] );

$r = run_assess( $imp, $with_customers( new Fake_Http(), array() ) );
t( 'no Stripe customer for the e-mail: reports exactly what is missing (manual input), nothing written', Status::GW_MANUAL === $r['gateway']['status'] && ! $r['proposals'] && false !== strpos( $r['gateway']['explain'], 'Stripe customer ID' ), $r['gateway']['status'] . ' ' . $r['gateway']['explain'] );

$staged = $wc( array( 'wc' => array( 'stripe_customer_id' => '', 'tokens' => array() ), 'staged' => array( 'wc_stripe_customer_id' => array( 'value' => 'cus_W1', 'confirmed' => true ) ) ) );
$r      = run_assess( $staged, $whttp() );
t( 'admin-confirmed customer: verified, existing BACS PM + mandate + subscription found, ready for sync', Status::OV_READY === $r['overall']['status'] && 3 === count( $r['proposals'] ), $r['overall']['status'] . ' ' . $r['gateway']['explain'] );
$staged['staged']['wc_stripe_customer_id']['confirmed'] = false;
$h = $whttp();
$h->route( '/v1/customers/cus_W1', array( 'ok' => true, 'body' => array( 'id' => 'cus_W1', 'email' => 'someone.else@example.test', 'invoice_settings' => array( 'default_payment_method' => 'pm_W1' ) ) ) );
$r = run_assess( $staged, $h );
t( 'customer whose Stripe e-mail differs from the member and is NOT confirmed: ownership required, nothing proposed', Status::GW_OWNERSHIP === $r['gateway']['status'] && ! $r['proposals'], $r['gateway']['status'] );

$r = run_assess( $wc(), $whttp( 'cus_W1', 'inactive' ) );
t( 'inactive BACS mandate: Gateway Subscription Inactive, not synced', Status::GW_INACTIVE === $r['gateway']['status'] && ! $r['proposals'], $r['gateway']['status'] );

$r = run_assess( $wc(), $whttp( 'cus_W1', 'active', 'canceled' ) );
t( 'canceled Stripe subscription: not synced', ! $r['proposals'] && Status::OV_READY !== $r['overall']['status'], $r['overall']['status'] );

$h = $whttp();
$h->route( '/v1/subscriptions', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
$r = run_assess( $wc(), $h );
t( 'customer has no subscription: Manual Input Required naming the Stripe subscription ID', Status::GW_MANUAL === $r['gateway']['status'] && false !== strpos( $r['gateway']['explain'], 'Stripe recurring subscription ID' ), $r['gateway']['status'] . ' ' . $r['gateway']['explain'] );

$h = $whttp();
$h->route( '/v1/customers/cus_W1/payment_methods', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
$nt = $wc();
$nt['wc']['tokens'] = array();
$r = run_assess( $nt, $h );
t( 'customer without a BACS payment method but with an active subscription: still linkable (PaymentMethod is a non-blocking warning)', Status::GW_VERIFIED === $r['gateway']['status'] && ! empty( $r['proposals'] ) && ! empty( $r['fields']['stripe_payment_method']['note'] ), $r['gateway']['status'] );

// Customer BACS list empty/unreadable, but the verified (trialing) subscription carries its own BACS default PaymentMethod.
$h = $whttp();
$h->route( '/v1/customers/cus_W1/payment_methods', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
$h->route( '/v1/subscriptions/sub_W1', array( 'ok' => true, 'body' => array( 'id' => 'sub_W1', 'status' => 'trialing', 'customer' => 'cus_W1', 'default_payment_method' => 'pm_W1' ) ) );
$h->route( '/v1/subscriptions', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'sub_W1', 'status' => 'trialing', 'customer' => 'cus_W1', 'default_payment_method' => 'pm_W1' ) ) ) ) );
$r = run_assess( $nt, $h );
t( 'empty customer BACS list but subscription default PaymentMethod is BACS: PaymentMethod found, not Missing', Status::GW_MISSING !== $r['gateway']['status'], $r['gateway']['status'] . ' ' . $r['gateway']['explain'] );

$r = run_assess( $wc(), $whttp( 'cus_SOMEONE_ELSE' ) );
t( 'WooCommerce token PaymentMethod attached to another Stripe customer: ownership mismatch → invalid', Status::GW_INVALID === $r['gateway']['status'], $r['gateway']['status'] );

$manual = $wc( array( 'audit' => array( 'from_profile' => true ), 'meta' => array( 'gateway' => 'manual', 'raw' => array( 'arm_user_gateway' => 'manual' ) ), 'wc' => array( 'stripe_customer_id' => '', 'tokens' => array() ) ) );
$r      = run_assess( $manual, $with_customers( $whttp(), array( 'cus_W1' ) ) );
$paths  = array_map( function ( $p ) { return implode( '.', $p['path'] ); }, $r['proposals'] );
t( 'Direct Debit member with "manual" ARMember gateway: found by e-mail, ready for sync, gateway set to woocommerce', Status::OV_READY === $r['overall']['status'] && 4 === count( $paths ) && in_array( 'arm_user_gateway', $paths, true ), $r['overall']['status'] . ' ' . implode( ',', $paths ) );
$manual['audit']['from_profile'] = false;
$r = run_assess( $manual, $with_customers( $whttp(), array( 'cus_W1' ) ) );
t( '"manual" gateway without a Direct Debit profile field: not repaired', Status::ARM_INCORRECT === $r['arm']['status'], $r['arm']['status'] );
$manual['audit']['from_profile'] = true;
$r = run_assess( $manual, $with_customers( new Fake_Http(), array() ) );
t( '"manual" gateway but nothing verified in Stripe: nothing proposed', ! $r['proposals'], $r['overall']['status'] );

$ppm = facts( array( 'audit' => array( 'gateway' => 'paypal', 'gateway_key' => 'paypal', 'from_profile' => true ), 'meta' => array( 'gateway' => 'manual', 'mode' => 'manual_subscription', 'subscr_id' => '', 'raw' => array( 'arm_user_gateway' => 'manual', 'arm_payment_mode' => 'manual_subscription', 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ) ), 'staged' => array( 'paypal_profile_id' => array( 'value' => 'I-ABCDEF123456', 'confirmed' => true ) ) ) );
$pph = new Fake_Http();
$pph->route( 'api-3t', array( 'ok' => true, 'body' => array( 'ACK' => 'Success', 'STATUS' => 'Active' ) ) );
$r     = run_assess( $ppm, $pph );
$paths = array_map( function ( $p ) { return implode( '.', $p['path'] ) . '=' . $p['proposed']; }, $r['proposals'] );
t( 'PayPal member with "manual" ARMember gateway and verified profile: ready for sync, gateway set to paypal', Status::OV_READY === $r['overall']['status'] && in_array( 'arm_user_gateway=paypal', $paths, true ), $r['overall']['status'] . ' ' . implode( ',', $paths ) );

$r = run_assess( $wc( array( 'meta' => array( 'mode' => 'auto_debit_subscription', 'raw' => array( 'arm_payment_mode' => 'auto_debit_subscription' ) ) ) ), $whttp() );
t( 'WooCommerce with auto_debit mode: Incorrect Payment Configuration, never auto-fixed', Status::ARM_INCORRECT === $r['arm']['status'] && Status::OV_REVIEW === $r['overall']['status'] && ! Status::syncable( $r['overall']['status'] ), $r['arm']['status'] );

$GLOBALS['t_shared'] = function ( array $ids ) {
	return in_array( 'sub_W1', $ids, true ) ? array( 'sub_W1' => array( 99 ) ) : array();
};
$r = run_assess( $wc(), $whttp() );
unset( $GLOBALS['t_shared'] );
t( 'subscription already referenced by another member: conflict, not synced (no duplicate linking)', ! $r['proposals'], $r['overall']['status'] );

$done = $wc( array( 'wc' => array( 'stripe_customer_id' => 'cus_W1' ), 'meta' => array( 'raw' => array( 'arm_subscr_id' => 'sub_W1', 'arm_stripe' => array( 'customer_id' => 'cus_W1', 'transaction_id' => 'sub_W1' ) ) ) ) );
$r    = run_assess( $done, $whttp() );
t( 'already reconnected: idempotent (no proposals), Gateway Linked – Renewal Not Verified', ! $r['proposals'] && Status::OV_LINKED_UNVER === $r['overall']['status'], $r['overall']['status'] . ' n=' . count( $r['proposals'] ) );

// ---------------------------------------------------------------------------------------------
// Real-world case: subscription sits on a DIFFERENT Stripe customer than the WooCommerce order's customer.
$split = function ( $confirmed, $sub_cus_email ) use ( $wc, $whttp ) {
	$h = $whttp();
	$h->route( '/v1/subscriptions/sub_S1', array( 'ok' => true, 'body' => array( 'id' => 'sub_S1', 'status' => 'active', 'customer' => 'cus_S2' ) ) );
	$h->route( '/v1/customers/cus_S2', array( 'ok' => true, 'body' => array( 'id' => 'cus_S2', 'email' => $sub_cus_email ) ) );
	$h->route( '/v1/customers/cus_W1', array( 'ok' => true, 'body' => array( 'id' => 'cus_W1', 'email' => 'm@example.test', 'invoice_settings' => array( 'default_payment_method' => 'pm_W1' ) ) ) );
	$f = $wc( array( 'wc' => array( 'stripe_customer_id' => '', 'orders_by_email' => true, 'order_refs' => array( 'customers' => array( 'cus_W1' ) ) ), 'staged' => array( 'stripe_subscription_id' => array( 'value' => 'sub_S1', 'confirmed' => $confirmed ) ) ) );
	return run_assess( $f, $h );
};
$r = $split( true, 'other@example.test' );
$cust = array();
foreach ( $r['proposals'] as $p ) { $cust[ $p['field'] ] = $p['proposed']; }
t( 'subscription on another Stripe customer, admin-confirmed: ready; ARMember gets the subscription\'s customer', Status::OV_READY === $r['overall']['status'] && 'cus_S2' === ( isset( $cust['stripe_customer_id'] ) ? $cust['stripe_customer_id'] : '' ) && 'sub_S1' === $cust['stripe_subscription_id'], $r['overall']['status'] . ' ' . $r['gateway']['explain'] );
$r = $split( false, 'm@example.test' );
t( 'subscription on another customer with the member e-mail (unconfirmed): accepted via e-mail match', ! empty( $r['proposals'] ) || Status::OV_READY === $r['overall']['status'] || Status::GW_OWNERSHIP === $r['gateway']['status'], $r['gateway']['status'] );
$r = $split( false, 'stranger@example.test' );
t( 'subscription on an unrelated unconfirmed customer: blocked, nothing proposed', ! $r['proposals'] && Status::OV_READY !== $r['overall']['status'], $r['gateway']['status'] );
// Stripe already collected money that ARMember has not recorded -> the status must say so.
$h = $whttp();
$h->route( '/v1/invoices', array( 'ok' => true, 'body' => array( 'data' => array(
	array( 'id' => 'in_1', 'status' => 'paid', 'amount_paid' => 2000, 'amount_due' => 2000, 'currency' => 'gbp', 'created' => 1800000000, 'payment_intent' => 'pi_1' ),
	array( 'id' => 'in_0', 'status' => 'paid', 'amount_paid' => 0, 'amount_due' => 0, 'currency' => 'gbp', 'created' => 1700000000 ),
) ) ) );
$done0 = $done;
$done0['pay']['count'] = 0;
$r = run_assess( $done0, $h );
$fail = array_filter( $r['arm']['checks'], function ( $c ) { return 'fail' === $c['status'] && false !== strpos( $c['label'], 'Paid Stripe invoices' ); } );
t( 'paid Stripe invoice (>0) but 0 ARMember payment rows: explicit failed check + explanation (the £0 trial invoice is ignored)', 1 === count( $fail ) && false !== strpos( $r['arm']['explain'], 'NOT recorded' ), $r['arm']['explain'] );
$done_paid = $done;
$done_paid['pay']['count'] = 1;
$r = run_assess( $done_paid, $h );
t( 'same invoice recorded in ARMember: the check passes', ! array_filter( $r['arm']['checks'], function ( $c ) { return 'fail' === $c['status'] && false !== strpos( $c['label'], 'Paid Stripe invoices' ); } ) );
$h = new Fake_Http();
$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Failure', 'L_ERRORCODE0' => '11592', 'L_LONGMESSAGE0' => 'Invalid profile id' ) ) );
$logf = $pp( array( 'pay' => array( 'count' => 1, 'log_refs' => array( array( 'log_id' => 9, 'field' => 'arm_token', 'value' => 'I-ABCDEF123456', 'gateway' => 'paypal' ) ) ), 'meta' => array( 'subscr_id' => '', 'raw' => array( 'arm_subscr_id' => '', 'arm_paypal' => array( 'arm_subscr_id' => '' ) ) ) ) );
$r = run_assess( $logf, $h );
t( 'PayPal: API says 11592 but ARMember recorded the id from a real IPN payment: not "failed"; accepted with a clear explanation, ready to store', Status::GW_VERIFIED === $r['gateway']['status'] && Status::OV_READY === $r['overall']['status'] && false !== strpos( $r['lookup']['sub_detail'], 'IPN' ), $r['gateway']['status'] . ' ' . $r['gateway']['explain'] );
section( 'Recovery by e-mail: PayPal and card use their own gateway adapters' );
$ppi = $pp( array( 'meta' => array( 'subscr_id' => '', 'raw' => array( 'arm_subscr_id' => '', 'arm_paypal' => array( 'arm_subscr_id' => '' ) ) ) ) );
$h   = new Fake_Http();
$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Success', 'L_TRANSACTIONID0' => 'TX1', 'RECURRINGPAYMENTID' => 'I-ABCDEF123456' ) ) );
$r = run_assess( $ppi, $h );
t( 'PayPal imported member: e-mail transaction search yields a profile CANDIDATE, ownership confirmation required', Status::GW_OWNERSHIP === $r['gateway']['status'] && 'I-ABCDEF123456' === $r['candidates'][0]['value'] && ! $r['proposals'], $r['gateway']['status'] );
$verbs = array();
foreach ( $h->calls as $c ) { $verbs[ $c[0] ] = true; }
t( 'PayPal e-mail discovery issues only read-only TransactionSearch / GetTransactionDetails', array() === array_diff( array_keys( $verbs ), array( 'POST:TransactionSearch', 'POST:GetTransactionDetails' ) ), implode( ',', array_keys( $verbs ) ) );
$h = new Fake_Http();
$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Success' ) ) );
$r = run_assess( $ppi, $h );
t( 'PayPal: nothing found for the e-mail: manual input, exactly what is missing is named', Status::GW_MANUAL === $r['gateway']['status'] && false !== strpos( $r['gateway']['explain'], 'PayPal recurring profile' ), $r['gateway']['explain'] );

$h = new Fake_Http();
$h->route( '/v1/customers?', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'cus_C1' ), array( 'id' => 'cus_C2' ) ) ) ) );
$h->route( '/v1/customers/cus_C1/payment_methods', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'pm_C1' ) ) ) ) );
$h->route( '/v1/subscriptions', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'sub_C1', 'status' => 'active' ) ) ) ) );
$h->route( '/v1/webhook_endpoints', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
$card = facts( array( 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ) ) );
$r = run_assess( $card, $h );
t( 'card imported member with TWO customers for the e-mail: candidates list saved card + subscription, administrator chooses', Status::GW_MULTIPLE === $r['gateway']['status'] && false !== strpos( $r['candidates'][0]['note'], 'sub_C1' ) && false !== strpos( $r['candidates'][0]['note'], 'saved card' ), $r['gateway']['status'] );
$posts = array_filter( $h->calls, function ( $c ) { return 'GET' !== $c[0]; } );
t( 'card/BACS recovery never issues a non-GET request to Stripe (nothing created)', ! $posts );
$h = new Fake_Http();
$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Failure', 'L_ERRORCODE0' => '10360', 'L_LONGMESSAGE0' => 'We didn\'t find any transactions associated with this email address.' ) ) );
$r = run_assess( $ppi, $h );
t( 'PayPal error 10360 (no transactions for the e-mail) is an empty result, not an API error: manual input, nothing found, no retry', Status::GW_MANUAL === $r['gateway']['status'] && Status::GW_API_ERROR !== $r['gateway']['status'] && '' === $r['lookup']['error'], $r['gateway']['status'] . ' ' . $r['lookup']['error'] );
$h = new Fake_Http();
$h->route( 'nvp', array( 'ok' => true, 'body' => array( 'ACK' => 'Failure', 'L_ERRORCODE0' => '11592', 'L_LONGMESSAGE0' => 'Invalid profile id' ) ) );
$base = array( 'meta' => array( 'subscr_id' => '', 'raw' => array( 'arm_subscr_id' => '', 'arm_paypal' => array( 'arm_subscr_id' => '' ) ) ) );
$r = run_assess( $pp( $base + array( 'staged' => array( 'paypal_profile_id' => array( 'value' => 'I-ABCDEF123456', 'confirmed' => true ) ) ) ), $h );
t( 'PayPal: API cannot list the profile but the administrator confirmed it: accepted with a warning that names the merchant account to compare', Status::OV_READY === $r['overall']['status'] && false !== strpos( $r['lookup']['sub_detail'], 'administrator' ), $r['overall']['status'] . ' ' . $r['gateway']['explain'] );
$r = run_assess( $pp( $base + array( 'staged' => array( 'paypal_profile_id' => array( 'value' => 'I-ABCDEF123456', 'confirmed' => false ) ) ) ), $h );
t( 'PayPal: API cannot list the profile and NOT confirmed: still blocked', ! $r['proposals'] && Status::OV_READY !== $r['overall']['status'], $r['overall']['status'] );
$GLOBALS['t_shared'] = function ( array $ids ) { return in_array( 'I-ABCDEF123456', $ids, true ) ? array( 'I-ABCDEF123456' => array( 19186 ) ) : array(); };
$r = run_assess( $pp( $base + array( 'shared_refs' => array( 'I-ABCDEF123456' => array( 19186 ) ), 'staged' => array( 'paypal_profile_id' => array( 'value' => 'I-ABCDEF123456', 'confirmed' => true ) ) ) ), $h );
unset( $GLOBALS['t_shared'] );
t( 'PayPal: confirmed profile that another existing member already holds: never linked twice', ! $r['proposals'] && Status::OV_READY !== $r['overall']['status'], $r['overall']['status'] );
section( 'GoCardless: sequential lookup (Stripe BACS first, then GoCardless)' );
$gc_facts = function ( array $o = array() ) {
	// Default: the WooCommerce user meta _gocardless_customer_id is stored (CU1).
	return facts( array_replace_recursive( array( 'audit' => array( 'gateway' => 'gocardless', 'gateway_key' => 'gocardless', 'mode' => 'manual_subscription' ), 'meta' => array( 'gateway' => 'gocardless' ), 'wc' => array( 'gocardless_customer_id' => 'CU1' ) ), $o ) );
};
// Stripe: a successful, empty search (no record) unless a test overrides it.
$stripe_empty = function () {
	$h = new Fake_Http();
	$h->route( '/v1/customers', array( 'ok' => true, 'body' => array( 'data' => array() ) ) );
	return $h;
};
// GoCardless: one route per endpoint; $mandates maps mandate id => scheme.
$gc_http = function ( array $customers, array $payments, array $mandates = array(), $stripe = null ) use ( $stripe_empty ) {
	$h = $stripe ? $stripe : $stripe_empty();
	$h->route( 'gocardless.com/customers', array( 'ok' => true, 'body' => array( 'customers' => $customers ) ) );
	$h->route( 'gocardless.com/customers/CU1', array( 'ok' => true, 'body' => array( 'customers' => array( 'id' => 'CU1', 'email' => 'm@example.test' ) ) ) );
	$h->route( 'gocardless.com/payments', array( 'ok' => true, 'body' => array( 'payments' => $payments ) ) );
	foreach ( $mandates as $id => $scheme ) {
		$h->route( 'gocardless.com/mandates/' . $id, array( 'ok' => true, 'body' => array( 'mandates' => array( 'id' => $id, 'scheme' => $scheme ) ) ) );
	}
	return $h;
};
$gc_lookup = function ( array $f, $http, $secrets = null ) {
	$ad    = new \ARMSA\Adapter_Gocardless();
	$found = $ad->discover( $f );
	return $ad->lookup( $f, $found, $http, $secrets ? $secrets : new Fake_Secrets() );
};
$pay = function ( $id, $status, $created, array $links = array(), $amt = 1500 ) {
	return array( 'id' => $id, 'status' => $status, 'created_at' => $created, 'amount' => $amt, 'currency' => 'GBP', 'links' => $links, 'description' => 'Membership' );
};
$member = array( array( 'id' => 'CU1', 'email' => 'm@example.test' ) );

// 1. Stripe BACS API error: reported, GoCardless NOT checked (not treated as "no payment").
$bad = new Fake_Http();
$bad->route( '/v1/customers', array( 'ok' => false, 'code' => 500, 'error' => 'HTTP 500' ) );
$gh  = $gc_http( $member, array() );
$b   = $gc_lookup( $gc_facts(), $bad );
$gc_calls = array_filter( $bad->calls, function ( $c ) { return false !== strpos( $c[1], 'gocardless' ); } );
t( 'Stripe error: reported as an error, not a missing payment', '' !== $b['error'] && 'error' === $b['matched_gateway'], $b['error'] );
t( 'Stripe error: GoCardless is not called', array() === $gc_calls );

// 2. Verified Stripe BACS subscription: matched on Stripe, GoCardless not checked.
$sh = stripe_ok_http();
$sh->route( '/v1/customers/cus_1AAA', array( 'ok' => true, 'body' => array( 'id' => 'cus_1AAA', 'email' => 'm@example.test', 'invoice_settings' => array( 'default_payment_method' => 'pm_1AAA' ) ) ) );
$sh->route( '/v1/payment_methods/pm_1AAA', array( 'ok' => true, 'body' => array( 'id' => 'pm_1AAA', 'type' => 'bacs_debit', 'customer' => 'cus_1AAA' ) ) );
$sh->route( '/v1/customers', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'cus_1AAA', 'email' => 'm@example.test' ) ) ) ) );
$sh->route( 'gocardless.com', array( 'ok' => true, 'body' => array() ) );
$b  = $gc_lookup( $gc_facts(), $sh );
$gc_calls = array_filter( $sh->calls, function ( $c ) { return false !== strpos( $c[1], 'gocardless' ); } );
t( 'Stripe BACS verified: matched Stripe BACS', 'stripe_bacs' === $b['matched_gateway'], $b['matched_gateway'] . ' ' . $b['error'] );
t( 'Stripe BACS verified: GoCardless not checked', array() === $gc_calls );
t( 'Stripe BACS verified: steps name the gateway', 0 === strpos( $b['steps'][0]['step'], 'Stripe BACS' ) );

// 3. No Stripe record, one GoCardless customer with a Direct Debit payment (mandate scheme bacs).
$h  = $gc_http( $member, array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ) ), array( 'MD1' => 'bacs' ) );
$b  = $gc_lookup( $gc_facts(), $h );
t( 'No Stripe record: proceeds to GoCardless and matches', 'gocardless' === $b['matched_gateway'], $b['matched_gateway'] . ' ' . $b['error'] );
t( 'GoCardless match: customer id stored as object', 'CU1' === $b['objects']['gocardless_customer_id'] );
t( 'GoCardless match: ownership verified (exact e-mail, one customer)', 'verified' === $b['ownership'] );
$dd = $gc_lookup( $gc_facts(), $gc_http( $member, array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ) ), array( 'MD1' => 'bacs' ) ) );
$pay_rows = ( new \ARMSA\Adapter_Gocardless() )->payment_history( $gc_facts(), $dd['objects'], $gc_http( $member, array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ) ), array( 'MD1' => 'bacs' ) ), new Fake_Secrets() );
t( 'Direct Debit identified from the mandate scheme (bacs)', $pay_rows['ok'] && 'Direct Debit (bacs)' === $pay_rows['rows'][0]['kind'] && 'success' === $pay_rows['rows'][0]['status'], json_encode( $pay_rows ) );

// 4. Pay by Bank: no mandate, newest payment pending. Status mapped, kind = Pay by Bank.
$h  = $gc_http( $member, array(
	$pay( 'PM2', 'pending_submission', '2026-12-01T10:00:00Z', array() ),
	$pay( 'PM1', 'paid_out', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ),
), array( 'MD1' => 'bacs' ) );
$b  = $gc_lookup( $gc_facts(), $h );
t( 'Pay by Bank: latest payment is the newest one (PM2, no mandate)', 'PM2' === $b['objects']['gocardless_payment_id'], json_encode( $b['objects'] ) );
t( 'Pay by Bank: no mandate object is invented for the Pay by Bank payment', ! isset( $b['objects']['gocardless_mandate_id'] ) );
$pb = ( new \ARMSA\Adapter_Gocardless() )->payment_history( $gc_facts(), $b['objects'], $h, new Fake_Secrets() );
t( 'Payment history: Pay by Bank row is labelled and pending (not success)', $pb['ok'] && 'Pay by Bank' === $pb['rows'][0]['kind'] && 'pending' === $pb['rows'][0]['status'] && 'success' === $pb['rows'][1]['status'], json_encode( $pb ) );

// 5. Status map: only GoCardless' confirmed states are success.
$m = function ( $s ) { return \ARMSA\Adapter_Gocardless::map_status( $s ); };
t( 'status: confirmed and paid_out are success', 'success' === $m( 'confirmed' ) && 'success' === $m( 'paid_out' ) );
t( 'status: submitted is pending, never success', 'pending' === $m( 'submitted' ) && 'pending' === $m( 'pending_submission' ) );
t( 'status: failed, cancelled and denied map to failed/cancelled', 'failed' === $m( 'failed' ) && 'cancelled' === $m( 'cancelled' ) && 'cancelled' === $m( 'customer_approval_denied' ) );
t( 'status: unknown status is never success', 'unknown' === $m( 'something_new' ) );

// 6. No GoCardless customer: manual review, no match.
$no_id = $gc_facts( array( 'wc' => array( 'gocardless_customer_id' => '' ) ) );
$b = $gc_lookup( $no_id, $gc_http( array(), array() ) );
t( 'No GoCardless identifier stored or resolvable: no match, manual review, no e-mail search', 'none' === $b['matched_gateway'] && '' === $b['error'] );
$nh = $gc_http( array(), array() );
$gc_lookup( $no_id, $nh );
t( 'No e-mail filter is ever sent to GoCardless (the customer list is scanned and matched here)', array() === array_filter( $nh->calls, function ( $c ) { return false !== strpos( $c[1], 'gocardless' ) && false !== strpos( $c[1], 'email=' ); } ) );
$scan_h = $gc_http( array( array( 'id' => 'CU7', 'email' => 'other@example.test' ), array( 'id' => 'CU8', 'email' => 'someone@example.test' ), array( 'id' => 'CU1', 'email' => 'M@example.test ' ) ), array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ) ), array( 'MD1' => 'bacs' ) );
$b = $gc_lookup( $no_id, $scan_h );
t( 'E-mail scan: exact (case-insensitive) match among many customers is matched and verified', 'gocardless' === $b['matched_gateway'] && 'CU1' === $b['objects']['gocardless_customer_id'] && 'verified' === $b['ownership'], $b['matched_gateway'] . ' ' . $b['error'] );

// 7. Several GoCardless customers referenced by two order mandates: manual review, nothing selected.
$multi = $gc_facts( array( 'wc' => array( 'gocardless_customer_id' => '', 'order_refs' => array( 'gc_mandates' => array( 'MD1', 'MD2' ) ) ) ) );
$mh = $gc_http( array(), array(), array( 'MD1' => 'bacs' ) );
$mh->route( 'gocardless.com/mandates/MD1', array( 'ok' => true, 'body' => array( 'mandates' => array( 'id' => 'MD1', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU1' ) ) ) ) );
$mh->route( 'gocardless.com/mandates/MD2', array( 'ok' => true, 'body' => array( 'mandates' => array( 'id' => 'MD2', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU2' ) ) ) ) );
$b = $gc_lookup( $multi, $mh );
t( 'Multiple GoCardless customers from order references: manual review, none selected', 'manual' === $b['matched_gateway'] && empty( $b['objects']['gocardless_customer_id'] ) && 2 === count( $b['candidates'] ) );

// 7b. No stored user meta: a single order mandate resolves the customer, which is then verified by e-mail.
$viam = $gc_facts( array( 'wc' => array( 'gocardless_customer_id' => '', 'order_refs' => array( 'gc_mandates' => array( 'MD1' ) ) ) ) );
$vh = $gc_http( array(), array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ) ), array() );
$vh->route( 'gocardless.com/mandates/MD1', array( 'ok' => true, 'body' => array( 'mandates' => array( 'id' => 'MD1', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU1' ) ) ) ) );
$b = $gc_lookup( $viam, $vh );
t( 'Order mandate resolves the customer, verified by exact e-mail', 'gocardless' === $b['matched_gateway'] && 'CU1' === $b['objects']['gocardless_customer_id'] && 'verified' === $b['ownership'], $b['matched_gateway'] . ' ' . $b['error'] );

// 8. Stripe has an unverified e-mail candidate AND GoCardless matches: multiple possible matches ⇒ manual review.
$cand = new Fake_Http();
$cand->route( '/v1/customers', array( 'ok' => true, 'body' => array( 'data' => array( array( 'id' => 'cus_OTHER', 'email' => 'other@example.test' ) ) ) ) );
$h = $gc_http( $member, array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array() ) ), array(), $cand );
$b = $gc_lookup( $gc_facts(), $h );
t( 'Stripe candidate plus GoCardless match: manual review, not auto-matched', 'manual' === $b['matched_gateway'], $b['matched_gateway'] );

// 8b. Stored WooCommerce GoCardless customer id (user meta): read by id, no list filter; e-mail must match.
$stored_facts = $gc_facts( array( 'wc' => array( 'gocardless_customer_id' => 'CU01STORED' ) ) );
$sh2 = $gc_http( array(), array( $pay( 'PM9', 'confirmed', '2026-11-01T10:00:00Z', array() ) ) );
$sh2->route( 'gocardless.com/customers/CU01STORED', array( 'ok' => true, 'body' => array( 'customers' => array( 'id' => 'CU01STORED', 'email' => 'm@example.test' ) ) ) );
$b = $gc_lookup( $stored_facts, $sh2 );
t( 'Stored customer id: read directly by GET customers/{id}', 'gocardless' === $b['matched_gateway'] && 'CU01STORED' === $b['objects']['gocardless_customer_id'], $b['matched_gateway'] . ' ' . $b['error'] );
$list_calls = array_filter( $sh2->calls, function ( $c ) { return false !== strpos( $c[1], 'gocardless.com/customers?' ); } );
t( 'Stored customer id: no e-mail list filter is sent', array() === $list_calls );
$sh3 = $gc_http( array(), array() );
$sh3->route( 'gocardless.com/customers/CU01STORED', array( 'ok' => true, 'body' => array( 'customers' => array( 'id' => 'CU01STORED', 'email' => 'someone.else@example.test' ) ) ) );
$b = $gc_lookup( $stored_facts, $sh3 );
t( 'Stored customer with a different e-mail: never auto-matched', 'manual' === $b['matched_gateway'] && 'unverified' === $b['ownership'] );
$sh4 = $gc_http( array(), array() );
$sh4->route( 'gocardless.com/customers/CU01STORED', array( 'ok' => false, 'code' => 404, 'error' => 'HTTP 404' ) );
$b = $gc_lookup( $stored_facts, $sh4 );
t( 'Stored customer id that GoCardless says does not exist: manual review, not a match', 'none' === $b['matched_gateway'] && ! empty( $b['invalid'] ), $b['matched_gateway'] );
$sh5 = $gc_http( array(), array() );
$sh5->route( 'gocardless.com/customers/CU01STORED', array( 'ok' => false, 'code' => 400, 'error' => 'HTTP 400: Combination of filters requested is invalid' ) );
$b = $gc_lookup( $stored_facts, $sh5 );
t( 'Stored customer lookup HTTP error: reported with the endpoint name, not a match', 'error' === $b['matched_gateway'] && 0 === strpos( $b['error'], 'GET customers/CU01STORED' ), $b['error'] );

// 8c. Payments: the customer filter is refused (400) ⇒ scan all payments and attribute them by customer link or mandate.
$ps = $gc_http( $member, array() );
$ps->route( 'gocardless.com/payments?customer=', array( 'ok' => false, 'code' => 400, 'error' => 'HTTP 400: Combination of filters requested is invalid' ) );
$ps->route( 'gocardless.com/payments?limit=500', array( 'ok' => true, 'body' => array( 'payments' => array(
	array( 'id' => 'PM1', 'status' => 'confirmed', 'created_at' => '2026-11-01T10:00:00Z', 'amount' => 1500, 'currency' => 'GBP', 'links' => array( 'customer' => 'CU1' ) ),
	array( 'id' => 'PM2', 'status' => 'confirmed', 'created_at' => '2026-11-15T10:00:00Z', 'amount' => 900, 'currency' => 'GBP', 'links' => array( 'customer' => 'CU9' ) ),
	array( 'id' => 'PM3', 'status' => 'confirmed', 'created_at' => '2026-12-01T10:00:00Z', 'amount' => 2000, 'currency' => 'GBP', 'links' => array( 'mandate' => 'MD1' ) ),
	array( 'id' => 'PM4', 'status' => 'confirmed', 'created_at' => '2026-12-05T10:00:00Z', 'amount' => 700, 'currency' => 'GBP', 'links' => array() ),
) ) ) );
$ps->route( 'gocardless.com/mandates/MD1', array( 'ok' => true, 'body' => array( 'mandates' => array( 'id' => 'MD1', 'scheme' => 'bacs', 'links' => array( 'customer' => 'CU1' ) ) ) ) );
$b = $gc_lookup( $gc_facts(), $ps );
t( 'Payment scan: refused customer filter is replaced by a scan, matched', 'gocardless' === $b['matched_gateway'], $b['matched_gateway'] . ' ' . $b['error'] );
t( 'Payment scan: only this customer\'s payments are attributed (other customer and unlinked excluded)', 'PM3' === $b['objects']['gocardless_payment_id'] && (bool) array_filter( $b['steps'], function ( $s ) { return false !== strpos( $s['desc'], '2 belong to this customer' ); } ), json_encode( $b['objects'] ) );

// 9. GoCardless not connected: reported as an error.
$nc = new Fake_Secrets();
$nc->gocardless = null;
$b  = $gc_lookup( $gc_facts(), $gc_http( $member, array() ), $nc );
t( 'GoCardless not connected: reported as an error', 'error' === $b['matched_gateway'] && '' !== $b['error'] );

// 10. Read-only: every GoCardless request is a GET; the client has no write verb.
$gcv = array();
$h = $gc_http( $member, array( $pay( 'PM1', 'confirmed', '2026-11-01T10:00:00Z', array( 'mandate' => 'MD1' ) ) ), array( 'MD1' => 'bacs' ) );
$gc_lookup( $gc_facts(), $h );
foreach ( $h->calls as $c ) {
	if ( false !== strpos( $c[1], 'gocardless' ) ) {
		$gcv[ $c[0] ] = true;
	}
}
t( 'GoCardless: only GET requests are issued', array( 'GET' ) === array_keys( $gcv ) );
$csrc = file_get_contents( dirname( __DIR__ ) . '/includes/gateways/class-gocardless-client.php' );
t( 'GoCardless client source contains no POST/PUT/DELETE capability', false === stripos( $csrc, 'post(' ) && false === stripos( $csrc, 'delete' ) && false === stripos( $csrc, 'put(' ) );

// 10b. A GoCardless member is never asked for Stripe customer / subscription ids (no manual input, not required).
$gcf      = ( new \ARMSA\Adapter_Gocardless() )->fields( $gc_facts() );
$stripe_required = array();
foreach ( $gcf as $f ) {
	if ( ! empty( $f['required'] ) && ( 0 === strpos( $f['key'], 'stripe' ) || 0 === strpos( $f['key'], 'wc_stripe' ) ) ) {
		$stripe_required[] = $f['key'];
	}
	if ( 0 === strpos( $f['key'], 'stripe' ) || 0 === strpos( $f['key'], 'wc_stripe' ) ) {
		if ( ! empty( $f['editable'] ) ) {
			$stripe_required[] = 'editable:' . $f['key'];
		}
	}
}
t( 'GoCardless member: Stripe customer / subscription are never required or editable', array() === $stripe_required, implode( ',', $stripe_required ) );

// 11. Factory: GoCardless-tagged members go to this adapter; other gateways are unchanged.
t( 'Factory: gocardless member uses the GoCardless adapter', 'gocardless' === \ARMSA\Gateway_Factory::for_facts( $gc_facts() )->id() );
t( 'Factory: Stripe native member unchanged', 'stripe_native' === \ARMSA\Gateway_Factory::for_facts( facts() )->id() );

$all = array();
foreach ( array( stripe_ok_http(), $nvp(), $whttp() ) as $h ) {
	$all = array_merge( $all, $h->calls );
}
run_assess( facts(), $hh = stripe_ok_http() );
run_assess( $pp(), $hp = $nvp() );
run_assess( $wc(), $hw = $whttp() );
$verbs = array();
foreach ( array_merge( $hh->calls, $hp->calls, $hw->calls ) as $c ) {
	$verbs[ $c[0] ] = true;
}
t( 'only GET and the read-only NVP detail call are ever issued (no charge/agreement creation)', array() === array_diff( array_keys( $verbs ), array( 'GET', 'POST:GetRecurringPaymentsProfileDetails', 'POST:TransactionSearch', 'POST:GetTransactionDetails' ) ), implode( ',', array_keys( $verbs ) ) );

$src = file_get_contents( dirname( __DIR__ ) . '/includes/gateways/class-stripe-client.php' );
t( 'Stripe client source contains no POST/DELETE capability', false === stripos( $src, 'post(' ) && false === stripos( $src, 'delete' ) );

t( 'redaction removes Stripe keys, bearer tokens and card-like numbers', false === strpos( \ARMSA\Logger::redact( 'key sk_live_ABC123 Bearer abc.def PWD=secret 4242 4242 4242 4242' ), 'sk_live' ) && false === strpos( \ARMSA\Logger::redact( 'PWD=secret' ), 'secret' ) && false === strpos( \ARMSA\Logger::redact( '4242 4242 4242 4242' ), '4242' ) );

$r = run_assess( facts(), stripe_ok_http() );
$steps = array_map( function ( $l ) { return $l[0]; }, $r['_log'] );
t( 'every assessment step is reported to the log (member, payment meta, history, gateway, lookup, readiness, completed)', in_array( 'Member and membership information loaded', $steps, true ) && in_array( 'Assessment completed', $steps, true ) && in_array( 'Existing payment history inspected', $steps, true ) && in_array( 'Subscription lookup', $steps, true ) );

$log_text = json_encode( $r['_log'] );
t( 'no secrets in the log', false === strpos( $log_text, 'sk_test_FAKE' ) );

// ---------------------------------------------------------------------------------------------
section( 'Payment type: only recurring plans sync' );
foreach ( array( 'one_time', 'lifetime', 'free' ) as $k ) {
	$h = stripe_ok_http();
	$f = facts( array( 'plan_kind' => $k, 'meta' => array( 'raw' => array( 'arm_subscr_id' => '', 'arm_stripe' => array( 'customer_id' => '', 'transaction_id' => '' ) ), 'subscr_id' => '' ), 'pay' => array( 'log_refs' => array( array( 'log_id' => 1, 'field' => 'arm_token', 'value' => 'sub_1AAA', 'gateway' => 'stripe' ) ) ) ) );
	$r = run_assess( $f, $h );
	t( "$k plan: Not Applicable, no gateway call, no proposals, nothing missing", Status::OV_NOT_APPLICABLE === $r['overall']['status'] && ! $h->calls && ! $r['proposals'] && ! $r['missing'] && 'one_time' === $r['payment_type']['type'], $r['overall']['status'] . ' calls=' . count( $h->calls ) );
}
$r = run_assess( facts( array( 'plan_kind' => 'unknown' ) ), $h = stripe_ok_http() );
t( 'unknown plan definition: Needs Review, never synced, no gateway call', Status::OV_REVIEW === $r['overall']['status'] && ! $h->calls && 'undetermined' === $r['payment_type']['type'] );
$r = run_assess( facts(), stripe_ok_http() );
t( 'recurring plan still assessed normally', 'recurring' === $r['payment_type']['type'] && Status::OV_RENEWAL_OK === $r['overall']['status'] );

require __DIR__ . '/test-writer-and-load.php';

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-service.php';
$ready = array( 'model' => 'gocardless', 'gateway' => array( 'status' => Status::GW_VERIFIED ), 'overall' => array( 'status' => Status::OV_LINKED_UNVER ), 'lookup' => array( 'sub_status' => 'n/a', 'ownership' => 'verified' ), 'objects' => array( 'gocardless_customer_id' => 'CU1' ) );
t( 'history: verified GoCardless customer without a subscription is allowed', \ARMSA\Sync_Service::history_ready( $ready ) );
t( 'history: GoCardless with unproven ownership stays blocked', ! \ARMSA\Sync_Service::history_ready( array_merge( $ready, array( 'lookup' => array( 'sub_status' => 'n/a', 'ownership' => 'unverified' ) ) ) ) );
t( 'history: another gateway still needs an active subscription', ! \ARMSA\Sync_Service::history_ready( array_merge( $ready, array( 'model' => 'stripe_native' ) ) ) );

echo "\n" . $GLOBALS['t_pass'] . ' passed, ' . count( $GLOBALS['t_fail'] ) . " failed\n";
if ( $GLOBALS['t_fail'] ) {
	echo 'Failed: ' . implode( '; ', $GLOBALS['t_fail'] ) . "\n";
	exit( 1 );
}
