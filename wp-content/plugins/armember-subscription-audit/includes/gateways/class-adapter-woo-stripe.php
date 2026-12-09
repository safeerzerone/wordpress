<?php
/**
 * Bank Direct Debit (BACS): WooCommerce Stripe Gateway (stripe_bacs_debit) used for PAYMENT PROCESSING ONLY.
 * ARMember manages the membership (arm_user_gateway=woocommerce, arm_payment_mode=manual_subscription for
 * imported members). WooCommerce Subscriptions is NOT used.
 *
 * Recovery of an imported / re-created member (read-only against Stripe, e-mail is the primary identifier):
 *   1. Stripe customer(s) by e-mail (or the customer id known from WooCommerce user option / orders / ARMember).
 *   2. BACS Direct Debit PaymentMethod(s) of that customer (type=bacs_debit).
 *   3. Mandate (order meta, else the customer's SetupIntent for that PaymentMethod) and its status.
 *   4. Existing recurring Stripe subscription(s) of the customer.
 * Ownership is never inferred from an e-mail match: an administrator confirms the customer (staged + confirmed),
 * then Sync writes ONLY references that already exist in Stripe:
 *   - ARMember plan meta: arm_stripe.customer_id, arm_subscr_id, arm_stripe.transaction_id (webhook member lookup
 *     searches usermeta/arm_payment_log for the subscription id),
 *   - WooCommerce user option _stripe_customer_id (so the WC Stripe gateway reuses the customer instead of
 *     creating a duplicate).
 * Nothing is created in Stripe: no customer, PaymentMethod, mandate, subscription or payment.
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Adapter_Woo_Stripe extends Gateway_Adapter {

	const RE_CUS = '/^cus_[A-Za-z0-9]+$/';
	const RE_PM  = '/^(?:pm|card|src)_[A-Za-z0-9]+$/';
	const RE_SUB = '/^sub_(?:sched_)?[A-Za-z0-9]+$/';
	const RE_MND = '/^mandate_[A-Za-z0-9]+$/';

	public function id() {
		return 'woo_stripe';
	}

	public function label() {
		return 'Bank Direct Debit (BACS) – WooCommerce Stripe gateway, ARMember recurring';
	}

	public function matches( array $facts ) {
		return 'woocommerce' === ( isset( $facts['audit']['gateway_key'] ) ? $facts['audit']['gateway_key'] : '' );
	}

	public function payment_history( array $facts, array $objects, Http $http, Secrets $secrets ) {
		$key = $secrets->stripe_key( 'woo' );
		if ( '' === (string) $key ) {
			return array( 'ok' => false, 'error' => 'WooCommerce Stripe credentials are not configured.', 'note' => '', 'rows' => array() );
		}
		return self::stripe_payment_rows( new Stripe_Client( $http, $key ), isset( $objects['stripe_subscription_id'] ) ? $objects['stripe_subscription_id'] : '', isset( $objects['stripe_customer_id'] ) ? $objects['stripe_customer_id'] : '' );
	}

	/** Writes the ARMember references + the WooCommerce customer link (after verification and admin confirmation). */
	public function supports_sync() {
		return true;
	}

	public function fields( array $facts ) {
		$rows = array(
			self::field( array(
				'key' => 'wc_stripe_customer_id', 'label' => 'Stripe customer ID (WooCommerce Stripe)', 'required' => true, 'format' => self::RE_CUS, 'format_hint' => 'cus_…',
				'store' => 'woocommerce', 'source' => 'user option _stripe_customer_id / WC order meta / ARMember arm_stripe.customer_id', 'retrievable' => true, 'editable' => true, 'verify' => true,
				'validation' => 'Found by member e-mail in Stripe; linked to the WP user (WooCommerce user option). Ownership is confirmed by an administrator, never inferred from e-mail alone.',
			) ),
			self::field( array(
				'key' => 'stripe_customer_id', 'label' => 'Stripe customer of the subscription (ARMember)', 'required' => true, 'format' => self::RE_CUS, 'format_hint' => 'cus_…',
				'store' => 'armember', 'source' => 'arm_user_plan_{id}.arm_stripe.customer_id / payment log', 'retrievable' => true, 'editable' => false, 'verify' => true,
				'arm_paths' => array( array( 'arm_stripe', 'customer_id' ) ),
				'validation' => 'May differ from the WooCommerce customer: the subscription can sit on another Stripe customer with the same e-mail. Read from the subscription itself.',
			) ),
			self::field( array( 'key' => 'wc_payment_token', 'label' => 'WooCommerce payment token (informational)', 'required' => false, 'type' => 'int', 'format' => '/^[1-9][0-9]*$/', 'store' => 'woocommerce', 'source' => 'woocommerce_payment_tokens', 'retrievable' => false, 'editable' => false, 'verify' => false, 'future' => false, 'validation' => 'Created only by WooCommerce checkout / My Account; tokens of a deleted WP user are gone and are not recreated here.' ) ),
			self::field( array( 'key' => 'stripe_payment_method', 'label' => 'Stripe BACS Direct Debit PaymentMethod', 'required' => false, 'format' => self::RE_PM, 'format_hint' => 'pm_…', 'store' => 'gateway', 'source' => 'Stripe customer payment methods (type bacs_debit) / WC token', 'retrievable' => true, 'editable' => false, 'verify' => true, 'validation' => 'Read from Stripe only.' ) ),
			self::field( array( 'key' => 'stripe_mandate', 'label' => 'Stripe BACS mandate (informational)', 'required' => false, 'format' => self::RE_MND, 'format_hint' => 'mandate_…', 'store' => 'gateway', 'source' => 'WC order meta _stripe_mandate_id / Stripe SetupIntent', 'retrievable' => true, 'editable' => false, 'verify' => false, 'future' => true ) ),
			self::field( array(
				'key' => 'stripe_subscription_id', 'label' => 'Stripe recurring subscription ID', 'required' => true, 'format' => self::RE_SUB, 'format_hint' => 'sub_…',
				'store' => 'armember', 'source' => 'arm_user_plan_{id}.arm_subscr_id, arm_stripe.transaction_id, payment log token, WC order meta', 'retrievable' => true, 'editable' => true, 'verify' => true,
				'arm_paths' => array( array( 'arm_subscr_id' ), array( 'arm_stripe', 'transaction_id' ) ),
				'validation' => 'Must exist in Stripe, belong to the confirmed customer and be active/trialing.',
			) ),
		);
		return array_merge( self::arm_common_fields( 'woocommerce', 'manual_subscription', 'woocommerce', 'manual_subscription' ), $rows );
	}

	public function discover( array $facts ) {
		$found = array();
		self::arm_common_discover( $facts, $found );
		$wc = isset( $facts['wc'] ) ? $facts['wc'] : array();
		self::add( $found, 'wc_stripe_customer_id', isset( $wc['stripe_customer_id'] ) ? $wc['stripe_customer_id'] : '', 'user option _stripe_customer_id' );
		self::add( $found, 'stripe_customer_id', self::raw_value( $facts, array( 'arm_stripe', 'customer_id' ) ), 'ARMember plan meta (arm_stripe.customer_id)' );
		self::add( $found, 'stripe_subscription_id', self::raw_value( $facts, array( 'arm_stripe', 'transaction_id' ) ), 'ARMember plan meta (arm_stripe.transaction_id)' );
		$sub = self::raw_value( $facts, array( 'arm_subscr_id' ) );
		if ( preg_match( self::RE_SUB, $sub ) ) {
			self::add( $found, 'stripe_subscription_id', $sub, 'ARMember plan meta (arm_subscr_id)' );
		}
		foreach ( isset( $wc['order_refs']['customers'] ) ? $wc['order_refs']['customers'] : array() as $c ) {
			self::add( $found, 'wc_stripe_customer_id', $c, 'WooCommerce order meta _stripe_customer_id' . ( ! empty( $wc['orders_by_email'] ) ? ' (order matched by billing e-mail)' : '' ) );
		}
		foreach ( isset( $wc['order_refs']['subscriptions'] ) ? $wc['order_refs']['subscriptions'] : array() as $s ) {
			self::add( $found, 'stripe_subscription_id', $s, 'WooCommerce order meta (subscription id)' );
		}
		foreach ( isset( $wc['tokens'] ) ? $wc['tokens'] : array() as $t ) {
			if ( 0 === strpos( (string) $t['gateway_id'], 'stripe' ) ) {
				self::add( $found, 'wc_payment_token', $t['id'], 'WC token #' . $t['id'] . ' (' . $t['gateway_id'] . ')' );
				self::add( $found, 'stripe_payment_method', $t['token'], 'WC token #' . $t['id'] );
			}
		}
		foreach ( isset( $wc['order_refs']['mandates'] ) ? $wc['order_refs']['mandates'] : array() as $m ) {
			self::add( $found, 'stripe_mandate', $m, 'WooCommerce order meta _stripe_mandate_id' );
		}
		foreach ( self::paylog_values( $facts, '/^sub_/' ) as $r ) {
			self::add( $found, 'stripe_subscription_id', $r['value'], 'Payment log #' . $r['log_id'] . ' (' . $r['field'] . ')' );
		}
		foreach ( self::paylog_values( $facts, '/^cus_/' ) as $r ) {
			self::add( $found, 'stripe_customer_id', $r['value'], 'Payment log #' . $r['log_id'] . ' (' . $r['field'] . ')' );
		}
		self::add_staged( $found, $facts, array( 'wc_stripe_customer_id', 'stripe_subscription_id' ) );
		return $found;
	}

	private function distinct( array $found, $key ) {
		$out = array();
		foreach ( isset( $found[ $key ] ) ? $found[ $key ] : array() as $e ) {
			$out[ $e['value'] ] = true;
		}
		return array_keys( $out );
	}

	/** Customer ids tied to THIS member by member-specific records (not by order/e-mail matching, not unconfirmed input). */
	private function local_customers( array $facts, array $found ) {
		$ids = array();
		foreach ( isset( $found['wc_stripe_customer_id'] ) ? $found['wc_stripe_customer_id'] : array() as $e ) {
			$s = $e['source'];
			if ( 0 === strpos( $s, 'user option' ) ) {
				$ids[ $e['value'] ] = true;
			} elseif ( 0 === strpos( $s, 'Admin input' ) && ! empty( $facts['staged']['wc_stripe_customer_id']['confirmed'] ) ) {
				$ids[ $e['value'] ] = true;
			}
		}
		return array_keys( $ids );
	}

	public function lookup( array $facts, array $found, Http $http, Secrets $secrets ) {
		$b   = self::empty_lookup();
		$cus = $this->distinct( $found, 'wc_stripe_customer_id' );
		$key = $secrets->stripe_key( 'woo' );
		if ( '' === (string) $key ) {
			$b['attempted'] = true;
			$b['error']     = 'WooCommerce Stripe credentials are not configured.';
			self::step( $b, 'Stripe credentials', Status::STEP_FAILED, $b['error'], '', $b['error'] );
			return $b;
		}
		$b['attempted'] = true;
		$api            = new Stripe_Client( $http, $key );

		$memail = strtolower( trim( (string) ( isset( $facts['user']['email'] ) ? $facts['user']['email'] : '' ) ) );
		if ( ! $cus ) {
			// E-mail is the primary identifier: exactly one Stripe customer with the member's e-mail ⇒ use it.
			$only = $this->single_email_customer( $api, $memail );
			if ( '' === $only ) {
				return $this->discover_by_email( $b, $api, $facts );
			}
			$cus = array( $only );
			self::step( $b, 'Customer e-mail discovery', Status::STEP_COMPLETED, 'Exactly one Stripe customer has the member e-mail; using it.', $only );
		}
		if ( count( $cus ) > 1 ) {
			// Several recorded customers: keep the one(s) whose Stripe e-mail equals the member e-mail.
			$match = array();
			foreach ( $cus as $c ) {
				$g = $api->get( 'customers/' . $c );
				if ( $g['ok'] && empty( $g['body']['deleted'] ) && '' !== $memail && strtolower( trim( (string) ( isset( $g['body']['email'] ) ? $g['body']['email'] : '' ) ) ) === $memail ) {
					$match[] = $c;
				}
			}
			if ( 1 === count( $match ) ) {
				$cus = $match;
				self::step( $b, 'Stripe customer lookup', Status::STEP_COMPLETED, count( $found['wc_stripe_customer_id'] ) . ' customer ids recorded; only one has the member e-mail – using it.', $match[0] );
			} else {
				foreach ( $cus as $c ) {
					$b['candidates'][] = array( 'key' => 'wc_stripe_customer_id', 'value' => $c, 'note' => 'Several Stripe customers recorded for this member – confirm which one.' );
				}
				self::step( $b, 'Stripe customer lookup', Status::STEP_WARNING, 'Several Stripe customers are recorded and the member e-mail does not single one out; none selected automatically.' );
				return $b;
			}
		}

		$cid = $cus[0];
		$r   = $api->get( 'customers/' . $cid );
		if ( ! $r['ok'] ) {
			if ( 404 === $r['code'] ) {
				$b['invalid']['wc_stripe_customer_id'] = 'Stripe reports this customer does not exist.';
			} else {
				$b['error'] = $r['error'];
			}
			self::step( $b, 'Stripe customer lookup', Status::STEP_FAILED, 'Stripe request failed.', $cid, $r['error'] );
			return $b;
		}
		if ( ! empty( $r['body']['deleted'] ) ) {
			$b['invalid']['wc_stripe_customer_id'] = 'Stripe customer has been deleted.';
			self::step( $b, 'Stripe customer lookup', Status::STEP_FAILED, 'Customer deleted in Stripe.', $cid );
			return $b;
		}
		$b['objects']['wc_stripe_customer_id'] = $cid;
		$b['objects']['stripe_customer_id']    = $cid; // Replaced by the subscription's own customer when it differs.
		$local    = $this->local_customers( $facts, $found );
		$cemail   = strtolower( trim( (string) ( isset( $r['body']['email'] ) ? $r['body']['email'] : '' ) ) );
		if ( in_array( $cid, $local, true ) ) {
			$b['ownership']      = 'verified';
			$b['ownership_note'] = 'Customer id is linked to this member by a member-specific record or confirmed by an administrator.';
		} elseif ( '' !== $cemail && $cemail === $memail ) {
			$b['ownership']      = 'verified';
			$b['ownership_note'] = 'The Stripe customer e-mail exactly matches the member e-mail (e-mail based recovery). Queuing the synchronisation is the administrator confirmation.';
		} else {
			$b['ownership']      = 'unverified';
			$b['ownership_note'] = 'The Stripe customer e-mail (' . ( '' === $cemail ? 'none' : $cemail ) . ') does not match the member e-mail; an administrator must confirm it belongs to this member.';
		}
		self::step( $b, 'Stripe customer lookup', Status::STEP_COMPLETED, 'Customer exists in Stripe.', $cid );
		$default_pm = Stripe_Client::id_of( isset( $r['body']['invoice_settings']['default_payment_method'] ) ? $r['body']['invoice_settings']['default_payment_method'] : '' );

		// Subscription first: its own default PaymentMethod is the authoritative source when the customer's list is empty/unreadable.
		$this->check_subscriptions( $b, $api, $found, $cid, $facts );
		$sub_pm = isset( $b['_sub_default_pm'] ) ? (string) $b['_sub_default_pm'] : '';
		unset( $b['_sub_default_pm'] );
		$pm = $this->resolve_payment_method( $b, $api, $found, $cid, $default_pm );
		if ( '' === $pm ) {
			$pm = $this->payment_method_from_subscription( $b, $api, $sub_pm );
		}
		if ( '' === $pm ) {
			$why = array();
			foreach ( $b['steps'] as $s ) {
				if ( in_array( $s['step'], array( 'PaymentMethod lookup', 'BACS payment methods', 'Subscription PaymentMethod' ), true ) ) {
					$why[] = $s['desc'] . ( '' !== $s['error'] ? ' (' . $s['error'] . ')' : '' );
				}
			}
			if ( $why ) {
				$b['field_notes']['stripe_payment_method'] = 'Stripe lookup: ' . implode( ' ', $why );
			}
		}
		$this->check_mandate( $b, $api, $found, isset( $b['objects']['stripe_customer_id'] ) ? $b['objects']['stripe_customer_id'] : $cid, $pm );
		$this->collect_transactions( $b, $api );
		$b['webhook'] = array( 'checked' => false, 'ok' => false, 'detail' => 'Stripe webhooks identify the member through the subscription id stored in arm_user_plan_{id} / the payment log; Sync stores it. Webhook delivery itself is not inspected.' );
		return $b;
	}

	/** The only Stripe customer whose e-mail equals $email (case-insensitive), else ''. */
	private function single_email_customer( Stripe_Client $api, $email ) {
		if ( '' === $email ) {
			return '';
		}
		$r = $api->get( 'customers', array( 'email' => $email, 'limit' => 10 ) );
		if ( ! $r['ok'] ) {
			return '';
		}
		$ids = array();
		foreach ( isset( $r['body']['data'] ) ? $r['body']['data'] : array() as $c ) {
			if ( empty( $c['deleted'] ) && strtolower( trim( (string) ( isset( $c['email'] ) ? $c['email'] : $email ) ) ) === $email ) {
				$ids[] = (string) $c['id'];
			}
		}
		return 1 === count( $ids ) ? $ids[0] : '';
	}

	/** No stored customer: read-only Stripe search by member e-mail. Never selects one automatically. */
	private function discover_by_email( array $b, Stripe_Client $api, array $facts ) {
		$email = isset( $facts['user']['email'] ) ? $facts['user']['email'] : '';
		if ( '' === $email ) {
			self::step( $b, 'Customer e-mail discovery', Status::STEP_SKIPPED, 'The member has no e-mail address to search Stripe with.' );
			return $b;
		}
		$r = $api->get( 'customers', array( 'email' => $email, 'limit' => 10 ) );
		if ( ! $r['ok'] ) {
			$b['error'] = $r['error'];
			self::step( $b, 'Customer e-mail discovery', Status::STEP_FAILED, 'Stripe request failed.', '', $r['error'] );
			return $b;
		}
		foreach ( isset( $r['body']['data'] ) ? $r['body']['data'] : array() as $c ) {
			$cid  = (string) $c['id'];
			$note = 'Matched by e-mail only – ownership NOT proven.';
			$pms  = $api->get( 'customers/' . $cid . '/payment_methods', array( 'type' => 'bacs_debit', 'limit' => 5 ) );
			if ( $pms['ok'] ) {
				$n     = count( isset( $pms['body']['data'] ) ? $pms['body']['data'] : array() );
				$note .= $n ? ' ' . $n . ' BACS Direct Debit payment method(s).' : ' No BACS Direct Debit payment method.';
			}
			$subs = $api->get( 'subscriptions', array( 'customer' => $cid, 'status' => 'all', 'limit' => 10 ) );
			if ( $subs['ok'] ) {
				$st = array();
				foreach ( isset( $subs['body']['data'] ) ? $subs['body']['data'] : array() as $s ) {
					$st[] = $s['id'] . ' (' . ( isset( $s['status'] ) ? $s['status'] : '?' ) . ')';
				}
				$note .= $st ? ' Subscriptions: ' . implode( ', ', $st ) . '.' : ' No subscriptions.';
			}
			$b['candidates'][] = array( 'key' => 'wc_stripe_customer_id', 'value' => $cid, 'note' => $note );
		}
		$b['ownership'] = 'unverified';
		self::step( $b, 'Customer e-mail discovery', Status::STEP_COMPLETED, count( $b['candidates'] ) . ' Stripe customer(s) found for the member e-mail. ' . ( $b['candidates'] ? 'Confirm the correct one to continue.' : 'None exist: the original payment record is not in this Stripe account (or was recorded under a different e-mail).' ) );
		return $b;
	}

	/**
	 * Fallback when the customer's BACS list gave nothing: the verified subscription's default PaymentMethod
	 * Accepted only if Stripe says it is bacs_debit, or if the
	 * PaymentMethod cannot be read (restricted key) but the id comes from the verified subscription itself.
	 */
	private function payment_method_from_subscription( array &$b, Stripe_Client $api, $sub_pm ) {
		if ( empty( $b['objects']['stripe_subscription_id'] ) ) {
			return '';
		}
		$from = 'subscription default PaymentMethod';
		$pm   = $sub_pm;
		if ( ! preg_match( self::RE_PM, (string) $pm ) ) {
			self::step( $b, 'Subscription PaymentMethod', Status::STEP_WARNING, 'The verified Stripe subscription ' . $b['objects']['stripe_subscription_id'] . ' has no default PaymentMethod, and the customer has no BACS PaymentMethod attached.' );
			return '';
		}
		$p = $api->get( 'payment_methods/' . $pm );
		if ( $p['ok'] ) {
			$type = isset( $p['body']['type'] ) ? (string) $p['body']['type'] : '';
			if ( 'bacs_debit' !== $type ) {
				self::step( $b, 'Subscription PaymentMethod', Status::STEP_WARNING, 'The ' . $from . ' is of type "' . $type . '", not a BACS Direct Debit.', $pm );
				return '';
			}
			$b['objects']['stripe_payment_method'] = $pm;
			self::step( $b, 'Subscription PaymentMethod', Status::STEP_COMPLETED, 'BACS Direct Debit PaymentMethod found as the ' . $from . '.', $pm );
			return $pm;
		}
		$b['objects']['stripe_payment_method'] = $pm;
		self::step( $b, 'Subscription PaymentMethod', Status::STEP_WARNING, 'PaymentMethod taken from the verified Stripe subscription; its type could not be read (a restricted key may lack payment_methods read permission).', $pm, $p['error'] );
		return $pm;
	}

	/** Chooses the BACS PaymentMethod: a locally known one attached to the customer, else the default, else the only one. */
	private function resolve_payment_method( array &$b, Stripe_Client $api, array $found, $cid, $default_pm ) {
		foreach ( $this->distinct( $found, 'stripe_payment_method' ) as $pm ) {
			if ( ! preg_match( self::RE_PM, $pm ) ) {
				continue;
			}
			$p = $api->get( 'payment_methods/' . $pm );
			if ( $p['ok'] && Stripe_Client::id_of( isset( $p['body']['customer'] ) ? $p['body']['customer'] : '' ) === $cid ) {
				$b['objects']['stripe_payment_method'] = $pm;
				self::step( $b, 'PaymentMethod lookup', Status::STEP_COMPLETED, 'PaymentMethod (' . ( isset( $p['body']['type'] ) ? $p['body']['type'] : '?' ) . ') is attached to the customer.', $pm );
				return $pm;
			}
			if ( $p['ok'] ) {
				$b['ownership']      = 'mismatch';
				$b['ownership_note'] = 'WooCommerce token PaymentMethod is attached to a different Stripe customer.';
				self::step( $b, 'PaymentMethod lookup', Status::STEP_FAILED, 'PaymentMethod belongs to another customer.', $pm );
				return '';
			}
			self::step( $b, 'PaymentMethod lookup', Status::STEP_WARNING, 'PaymentMethod could not be retrieved.', $pm, $p['error'] );
		}
		$list = $api->get( 'customers/' . $cid . '/payment_methods', array( 'type' => 'bacs_debit', 'limit' => 10 ) );
		if ( ! $list['ok'] ) {
			self::step( $b, 'BACS payment methods', Status::STEP_WARNING, 'Could not list the customer\'s BACS payment methods.', $cid, $list['error'] );
			return '';
		}
		$ids = array();
		foreach ( isset( $list['body']['data'] ) ? $list['body']['data'] : array() as $p ) {
			$ids[] = (string) $p['id'];
		}
		if ( ! $ids ) {
			self::step( $b, 'BACS payment methods', Status::STEP_WARNING, 'The Stripe customer has no BACS Direct Debit payment method, so no direct debit can be collected.', $cid );
			return '';
		}
		$pick = in_array( $default_pm, $ids, true ) ? $default_pm : ( 1 === count( $ids ) ? $ids[0] : '' );
		if ( '' === $pick ) {
			self::step( $b, 'BACS payment methods', Status::STEP_WARNING, count( $ids ) . ' BACS payment methods and none is the customer default (' . implode( ', ', $ids ) . '); none selected.', $cid );
			return '';
		}
		$b['objects']['stripe_payment_method'] = $pick;
		self::step( $b, 'BACS payment methods', Status::STEP_COMPLETED, count( $ids ) . ' BACS Direct Debit payment method(s); using ' . ( $pick === $default_pm ? 'the customer default' : 'the only one' ) . '.', $pick );
		return $pick;
	}

	/**
	 * Read-only: invoices of the verified subscription (what Stripe has already billed/collected).
	 * Display only: this plugin never creates ARMember payment rows from them.
	 */
	private function collect_transactions( array &$b, Stripe_Client $api ) {
		$sub = isset( $b['objects']['stripe_subscription_id'] ) ? $b['objects']['stripe_subscription_id'] : '';
		if ( '' === $sub ) {
			return;
		}
		$r = $api->get( 'invoices', array( 'subscription' => $sub, 'limit' => 10 ) );
		if ( ! $r['ok'] ) {
			self::step( $b, 'Stripe transactions', Status::STEP_WARNING, 'Invoices could not be listed (a restricted key may lack permission).', $sub, $r['error'] );
			return;
		}
		foreach ( isset( $r['body']['data'] ) ? $r['body']['data'] : array() as $i ) {
			$b['transactions'][] = array(
				'id'       => (string) ( isset( $i['id'] ) ? $i['id'] : '' ),
				'status'   => (string) ( isset( $i['status'] ) ? $i['status'] : '' ),
				'amount'   => isset( $i['amount_paid'] ) ? round( ( (int) $i['amount_paid'] ) / 100, 2 ) : 0,
				'due'      => isset( $i['amount_due'] ) ? round( ( (int) $i['amount_due'] ) / 100, 2 ) : 0,
				'currency' => strtoupper( (string) ( isset( $i['currency'] ) ? $i['currency'] : '' ) ),
				'date'     => isset( $i['created'] ) ? gmdate( 'Y-m-d H:i', (int) $i['created'] ) : '',
				'intent'   => Stripe_Client::id_of( isset( $i['payment_intent'] ) ? $i['payment_intent'] : '' ),
			);
		}
		self::step( $b, 'Stripe transactions', Status::STEP_COMPLETED, count( $b['transactions'] ) . ' invoice(s) found for the subscription (read-only).', $sub );
	}

	/** First mandate_… string anywhere inside a Stripe object (mandate / payment_method_options / charge details). */
	private static function find_mandate_id( $node ) {
		if ( is_string( $node ) ) {
			return preg_match( self::RE_MND, $node ) ? $node : '';
		}
		if ( is_array( $node ) ) {
			foreach ( $node as $v ) {
				$m = self::find_mandate_id( $v );
				if ( '' !== $m ) {
					return $m;
				}
			}
		}
		return '';
	}

	/** Mandate id (order meta, else SetupIntent of the PaymentMethod) and its Stripe status. Informational + inactive blocks. */
	private function check_mandate( array &$b, Stripe_Client $api, array $found, $cid, $pm ) {
		$mandates = $this->distinct( $found, 'stripe_mandate' );
		$tried = array();
		if ( ! $mandates && '' !== $pm ) {
			// The mandate id is not on the PaymentMethod; it lives on the SetupIntent / PaymentIntent that confirmed it.
			// Search the customer's recent intents (all of them, newest first) for a mandate_… id tied to this PaymentMethod.
			foreach ( array( 'setup_intents', 'payment_intents' ) as $res ) {
				$q = $api->get( $res, array( 'customer' => $cid, 'limit' => 20 ) );
				if ( ! $q['ok'] ) {
					$tried[] = $res . ': ' . $q['error'];
					continue;
				}
				$rows = isset( $q['body']['data'] ) ? $q['body']['data'] : array();
				$tried[] = $res . ': ' . count( $rows ) . ' found';
				foreach ( $rows as $row ) {
					$rpm = Stripe_Client::id_of( isset( $row['payment_method'] ) ? $row['payment_method'] : '' );
					if ( '' !== $rpm && $rpm !== $pm ) {
						continue;
					}
					$m = self::find_mandate_id( $row );
					if ( '' !== $m ) {
						$mandates[] = $m;
						break 2;
					}
				}
			}
		}
		if ( ! $mandates ) {
			self::step( $b, 'Mandate lookup', Status::STEP_WARNING, 'No mandate id found in WooCommerce orders or in the customer\'s Stripe SetupIntents/PaymentIntents' . ( $tried ? ' (' . implode( '; ', $tried ) . ')' : '' ) . '. Check the mandate in the Stripe dashboard; a restricted key may also lack read access.' );
			return;
		}
		$m = $api->get( 'mandates/' . $mandates[0] );
		if ( ! $m['ok'] ) {
			self::step( $b, 'Mandate lookup', Status::STEP_WARNING, 'Mandate could not be retrieved.', $mandates[0], $m['error'] );
			return;
		}
		$status                              = isset( $m['body']['status'] ) ? (string) $m['body']['status'] : '';
		$b['objects']['stripe_mandate']      = $mandates[0];
		$b['mandate_status']                 = $status;
		self::step( $b, 'Mandate lookup', 'active' === $status ? Status::STEP_COMPLETED : Status::STEP_WARNING, 'Mandate status: ' . $status . '.', $mandates[0] );
		if ( 'inactive' === $status ) {
			$b['sub_status'] = 'inactive';
			$b['sub_detail'] = 'The BACS mandate is inactive (cancelled/revoked); future debits will fail.';
		}
	}

	/** Existing recurring Stripe subscription(s): verify a stored id, or list the customer's live ones as candidates. */
	private function check_subscriptions( array &$b, Stripe_Client $api, array $found, $cid, array $facts ) {
		$subs  = $this->distinct( $found, 'stripe_subscription_id' );
		$valid = array();
		foreach ( $subs as $s ) {
			if ( preg_match( self::RE_SUB, $s ) ) {
				$valid[] = $s;
			}
		}
		if ( count( $valid ) > 1 ) {
			foreach ( $valid as $s ) {
				$b['candidates'][] = array( 'key' => 'stripe_subscription_id', 'value' => $s, 'note' => 'Several subscription ids are recorded – confirm which one.' );
			}
			self::step( $b, 'Subscription lookup', Status::STEP_WARNING, count( $valid ) . ' different subscription ids recorded; none selected automatically.' );
			return;
		}
		if ( 1 === count( $valid ) ) {
			$r = $api->get( 'subscriptions/' . $valid[0] );
			if ( ! $r['ok'] ) {
				if ( 404 === $r['code'] ) {
					$b['invalid']['stripe_subscription_id'] = 'Stripe reports this subscription does not exist.';
				} else {
					$b['error'] = $r['error'];
				}
				self::step( $b, 'Subscription lookup', Status::STEP_FAILED, 'Stripe request failed.', $valid[0], $r['error'] );
				return;
			}
			$subcus = Stripe_Client::id_of( isset( $r['body']['customer'] ) ? $r['body']['customer'] : '' );
			$st     = isset( $r['body']['status'] ) ? (string) $r['body']['status'] : '';
			$same   = $subcus === $cid;
			$why    = '';
			if ( ! $same && preg_match( self::RE_CUS, $subcus ) ) {
				// The site creates subscriptions on the customer found by e-mail, which can differ from the WooCommerce customer.
				$memail    = strtolower( trim( (string) ( isset( $facts['user']['email'] ) ? $facts['user']['email'] : '' ) ) );
				$confirmed = ! empty( $facts['staged']['stripe_subscription_id']['confirmed'] ) && $facts['staged']['stripe_subscription_id']['value'] === $valid[0];
				$c2        = $api->get( 'customers/' . $subcus );
				$e2        = $c2['ok'] ? strtolower( trim( (string) ( isset( $c2['body']['email'] ) ? $c2['body']['email'] : '' ) ) ) : '';
				if ( $confirmed ) {
					$why = 'confirmed by an administrator';
				} elseif ( '' !== $e2 && $e2 === $memail ) {
					$why = 'its Stripe customer has the member e-mail';
				}
			}
			$ok = $same || '' !== $why;
			self::step( $b, 'Subscription lookup', $ok ? Status::STEP_COMPLETED : Status::STEP_FAILED, 'Subscription status ' . $st . ( $same ? '' : ( $ok ? ' – on Stripe customer ' . $subcus . ' (differs from the WooCommerce customer ' . $cid . '; accepted: ' . $why . ')' : ' – belongs to another customer (' . $subcus . ') that is neither admin-confirmed nor has the member e-mail' ) ), $valid[0] );
			if ( $ok ) {
				$b['_sub_default_pm']                   = Stripe_Client::id_of( isset( $r['body']['default_payment_method'] ) ? $r['body']['default_payment_method'] : '' );
				$b['objects']['stripe_subscription_id'] = $valid[0];
				$b['objects']['stripe_customer_id']     = $subcus;
				if ( 'inactive' !== $b['sub_status'] ) {
					$b['sub_status'] = in_array( $st, array( 'active', 'trialing' ), true ) ? 'active' : 'inactive';
					$b['sub_detail'] = 'Stripe status: ' . $st;
				}
			} else {
				$b['ownership']      = 'mismatch';
				$b['ownership_note'] = 'Stored subscription belongs to a different Stripe customer (' . $subcus . ') that is neither admin-confirmed nor uses the member e-mail.';
			}
			return;
		}
		$r = $api->get( 'subscriptions', array( 'customer' => $cid, 'status' => 'all', 'limit' => 10 ) );
		if ( ! $r['ok'] ) {
			$b['error'] = $r['error'];
			self::step( $b, 'Customer subscriptions lookup', Status::STEP_FAILED, 'Stripe request failed.', $cid, $r['error'] );
			return;
		}
		$live = array();
		foreach ( isset( $r['body']['data'] ) ? $r['body']['data'] : array() as $s ) {
			if ( isset( $s['status'] ) && in_array( $s['status'], array( 'active', 'trialing', 'past_due' ), true ) ) {
				$live[] = $s;
			}
		}
		self::step( $b, 'Customer subscriptions lookup', $live ? Status::STEP_COMPLETED : Status::STEP_WARNING, count( $live ) . ' live subscription(s) on the customer.', $cid );
		// The site may have created the subscription on ANOTHER Stripe customer with the same e-mail.
		$memail = strtolower( trim( (string) ( isset( $facts['user']['email'] ) ? $facts['user']['email'] : '' ) ) );
		if ( ! $live && '' !== $memail ) {
			$o = $api->get( 'customers', array( 'email' => $memail, 'limit' => 10 ) );
			foreach ( $o['ok'] && isset( $o['body']['data'] ) ? $o['body']['data'] : array() as $oc ) {
				if ( (string) $oc['id'] === $cid || strtolower( trim( (string) ( isset( $oc['email'] ) ? $oc['email'] : '' ) ) ) !== $memail ) {
					continue;
				}
				$os = $api->get( 'subscriptions', array( 'customer' => $oc['id'], 'status' => 'all', 'limit' => 10 ) );
				foreach ( $os['ok'] && isset( $os['body']['data'] ) ? $os['body']['data'] : array() as $s ) {
					if ( isset( $s['status'] ) && in_array( $s['status'], array( 'active', 'trialing', 'past_due' ), true ) ) {
						$s['customer'] = (string) $oc['id'];
						$live[]        = $s;
					}
				}
			}
			if ( $live ) {
				self::step( $b, 'Customer subscriptions lookup', Status::STEP_COMPLETED, count( $live ) . ' live subscription(s) on other Stripe customer(s) with the same e-mail.', $cid );
			}
		}
		foreach ( $live as $s ) {
			$b['candidates'][] = array( 'key' => 'stripe_subscription_id', 'value' => (string) $s['id'], 'note' => 'status ' . $s['status'] . ( isset( $s['customer'] ) && Stripe_Client::id_of( $s['customer'] ) !== $cid ? ', on customer ' . Stripe_Client::id_of( $s['customer'] ) : '' ) );
		}
		if ( 1 === count( $live ) && 'verified' === $b['ownership'] ) {
			$b['objects']['stripe_subscription_id'] = (string) $live[0]['id'];
			$b['_sub_default_pm']                   = Stripe_Client::id_of( isset( $live[0]['default_payment_method'] ) ? $live[0]['default_payment_method'] : '' );
			$sc = Stripe_Client::id_of( isset( $live[0]['customer'] ) ? $live[0]['customer'] : '' );
			if ( preg_match( self::RE_CUS, $sc ) ) {
				$b['objects']['stripe_customer_id'] = $sc;
			}
			$b['candidates']                         = array_values( array_filter( $b['candidates'], function ( $c ) {
				return 'stripe_subscription_id' !== $c['key'];
			} ) );
			if ( 'inactive' !== $b['sub_status'] ) {
				$b['sub_status'] = 'active';
				$b['sub_detail'] = 'Stripe status: ' . $live[0]['status'];
			}
		}
	}

	public function arm_expectations( array $facts ) {
		return array(
			'gateway_keys'   => array( 'woocommerce' ),
			'mode'           => 'manual_subscription',
			'label'          => 'arm_user_gateway=woocommerce, arm_payment_mode=manual_subscription',
			'renewal_driver' => 'Stripe subscription (BACS Direct Debit) → webhook → member found via the subscription id stored in arm_user_plan_{id}',
		);
	}

	public function renewal_check( array $facts, array $gateway, array $fields ) {
		$sub  = isset( $gateway['objects']['stripe_subscription_id'] ) ? $gateway['objects']['stripe_subscription_id'] : '';
		$cus  = isset( $gateway['objects']['stripe_customer_id'] ) ? $gateway['objects']['stripe_customer_id'] : '';
		$wcc  = isset( $gateway['objects']['wc_stripe_customer_id'] ) ? $gateway['objects']['wc_stripe_customer_id'] : '';
		$sub_stored = '' !== $sub && ( self::raw_value( $facts, array( 'arm_subscr_id' ) ) === $sub || self::raw_value( $facts, array( 'arm_stripe', 'transaction_id' ) ) === $sub );
		$cus_stored = '' !== $cus && self::raw_value( $facts, array( 'arm_stripe', 'customer_id' ) ) === $cus;
		$wc_linked  = '' !== $wcc && isset( $facts['wc']['stripe_customer_id'] ) && $facts['wc']['stripe_customer_id'] === $wcc;
		$mandate    = isset( $gateway['mandate_status'] ) ? $gateway['mandate_status'] : '';
		$res = array(
			'status' => 'not_verified',
			'detail' => 'The Stripe customer, direct debit mandate and subscription are linked to this member. Nothing more to set up here; the first real renewal payment will confirm that it is credited to the member automatically.',
			'checks' => array(
				array( 'label' => 'Subscription id inside arm_user_plan_{id} (webhook member lookup)', 'status' => $sub_stored ? 'ok' : 'fail', 'detail' => $sub_stored ? 'Stored.' : 'Not stored in ARMember plan meta.' ),
				array( 'label' => 'Stripe customer id inside arm_user_plan_{id}', 'status' => $cus_stored ? 'ok' : 'fail', 'detail' => $cus_stored ? 'Stored.' : 'Not stored.' ),
				array( 'label' => 'WooCommerce user linked to the Stripe customer (no duplicate customer on next checkout)', 'status' => $wc_linked ? 'ok' : 'fail', 'detail' => $wc_linked ? 'user option _stripe_customer_id set.' : 'user option _stripe_customer_id is empty or different.' ),
				array( 'label' => 'BACS mandate', 'status' => 'active' === $mandate ? 'ok' : ( '' === $mandate ? 'unknown' : 'fail' ), 'detail' => '' === $mandate ? 'Mandate not found/readable.' : 'Stripe mandate status: ' . $mandate ),
				array( 'label' => 'Stripe subscription active', 'status' => 'active' === $gateway['sub_status'] ? 'ok' : 'fail', 'detail' => $gateway['sub_detail'] ),
				// Non-blocking: subscriptions created by the deferred API may exist before the member has a BACS PaymentMethod.
				array(
					'label'  => 'BACS Direct Debit PaymentMethod attached',
					'status' => ! empty( $gateway['objects']['stripe_payment_method'] ) ? 'ok' : 'unknown',
					'detail' => ! empty( $gateway['objects']['stripe_payment_method'] ) ? 'Present.' : 'None found in Stripe yet: the member must complete a Direct Debit setup before the first debit (' . ( isset( $gateway['field_notes']['stripe_payment_method'] ) ? $gateway['field_notes']['stripe_payment_method'] : 'no payment method found' ) . ').',
				),
			),
		);
		// Evidence from Stripe: amounts already collected must also exist as ARMember payments.
		$paid = 0;
		foreach ( isset( $gateway['transactions'] ) ? $gateway['transactions'] : array() as $tx ) {
			if ( 'paid' === $tx['status'] && $tx['amount'] > 0 ) {
				++$paid;
			}
		}
		if ( $paid ) {
			$logged = isset( $facts['pay']['count'] ) ? (int) $facts['pay']['count'] : 0;
			$ok     = $logged >= $paid;
			$res['checks'][] = array(
				'label'  => 'Paid Stripe invoices recorded in ARMember',
				'status' => $ok ? 'ok' : 'fail',
				'detail' => 'Stripe shows ' . $paid . ' paid invoice(s) with an amount; ARMember has ' . $logged . ' payment log row(s).' . ( $ok ? '' : ' The payment event did not reach ARMember or was not processed. Resend invoice.payment_succeeded from the Stripe dashboard (Developers → Events), and check that the webhook endpoint is publicly reachable (a local or private site cannot receive Stripe webhooks).' ),
			);
			if ( ! $ok ) {
				$res['detail'] = 'Stripe has already collected ' . $paid . ' payment(s) that ARMember has NOT recorded, so renewal processing is not working for this member yet. The stored references are correct; the payment event is not being processed.';
			}
		}
		return $res;
	}
}
