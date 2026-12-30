<?php
/**
 * GoCardless (Direct Debit and Pay by Bank) with a SEQUENTIAL lookup for members tagged `gocardless`
 * or with imported GoCardless payment records.
 *
 *   Step 1  WooCommerce Stripe BACS (Adapter_Woo_Stripe::lookup, unchanged logic).
 *           - Stripe error / missing credentials  ⇒ report the error, STOP (not treated as "no payment").
 *           - verified Stripe payment or subscription ⇒ use Stripe's own status, STOP (GoCardless not checked).
 *           - no record, or only unverified e-mail candidates ⇒ continue to step 2.
 *   Step 2  GoCardless (read-only, WooCommerce GoCardless access token, customers by e-mail, then payments).
 *           - no connection / token ⇒ report the error, manual review.
 *           - exactly one customer with the exact member e-mail and at least one payment ⇒ matched.
 *           - no customer or no payment ⇒ manual review.
 *           - several customers, or candidates across both gateways ⇒ manual review.
 *
 * Payment scheme: a payment with a mandate is Direct Debit (scheme read from the mandate). A payment without a
 * mandate is treated as Pay by Bank; a Pay by Bank payment is never assumed to have a reusable mandate.
 *
 * This adapter is report-only for now (supports_sync() = false): no ARMember or WooCommerce data is written.
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Adapter_Gocardless extends Gateway_Adapter {

	const RE_CUS = '/^CU[A-Z0-9]+$/';
	const RE_PAY = '/^PM[A-Z0-9]+$/';
	const RE_MND = '/^MD[A-Z0-9]+$/';
	/** Pages of 500 customers read when scanning for an e-mail (read-only). */
	const SCAN_PAGES = 20;

	/** Schemes that identify Pay by Bank (instant bank payment) rather than Direct Debit. */
	const PBB_SCHEMES = array( 'faster_payments', 'sepa_credit_transfer', 'sepa_instant_credit_transfer' );

	public function id() {
		return 'gocardless';
	}

	public function label() {
		return 'GoCardless (Direct Debit / Pay by Bank) – after Stripe BACS check';
	}

	public function matches( array $facts ) {
		$key = isset( $facts['audit']['gateway_key'] ) ? $facts['audit']['gateway_key'] : '';
		if ( 'gocardless' === $key ) {
			return true;
		}
		$gws = isset( $facts['pay']['gateways'] ) && is_array( $facts['pay']['gateways'] ) ? $facts['pay']['gateways'] : array();
		return '' === (string) $key && in_array( 'gocardless', $gws, true );
	}

	public function supports_sync() {
		return false;
	}

	public function fields( array $facts ) {
		$rows = array(
			self::field( array( 'key' => 'gocardless_customer_id', 'label' => 'GoCardless customer ID', 'required' => true, 'format' => self::RE_CUS, 'format_hint' => 'CU…', 'store' => 'gateway', 'source' => 'user meta _gocardless_customer_id, or WooCommerce order mandate/payment → customer', 'retrievable' => true, 'verify' => true, 'validation' => 'Read from the stored WooCommerce GoCardless customer or from an order reference, and confirmed by an exact member e-mail match. Never found by e-mail search.' ) ),
			self::field( array( 'key' => 'gocardless_payment_id', 'label' => 'GoCardless payment ID (latest)', 'required' => false, 'format' => self::RE_PAY, 'format_hint' => 'PM…', 'store' => 'gateway', 'source' => 'GoCardless payments of the customer', 'retrievable' => true, 'verify' => true ) ),
			self::field( array( 'key' => 'gocardless_mandate_id', 'label' => 'GoCardless Direct Debit mandate (informational)', 'required' => false, 'format' => self::RE_MND, 'format_hint' => 'MD…', 'store' => 'gateway', 'source' => 'GoCardless payment links.mandate (Direct Debit only)', 'retrievable' => true, 'verify' => false, 'future' => false ) ),
		);
		// Stripe BACS rows are part of step 1; the ARMember rows stay owned by this adapter (arm_gateway = gocardless).
		// Stripe BACS rows are only the step-1 check. A GoCardless member is never required to have a Stripe
		// customer or subscription, so these rows are optional, read-only and never prompt for manual input.
		$stripe = array();
		foreach ( ( new Adapter_Woo_Stripe() )->fields( $facts ) as $f ) {
			if ( 0 === strpos( $f['key'], 'arm_' ) ) {
				continue;
			}
			$f['required']    = false;
			$f['editable']    = false;
			$f['verify']      = false;
			$f['retrievable'] = false;
			$f['future']      = false;
			$f['validation']  = 'Checked in step 1 (Stripe BACS). Not required for a GoCardless member.';
			$stripe[]         = $f;
		}
		// ARMember has no GoCardless gateway of its own, so the "manual" placeholder is not an error for these members.
		return array_merge( self::arm_common_fields( 'gocardless|manual', 'manual_subscription|auto_debit_subscription', 'gocardless or manual', 'manual_subscription or auto_debit_subscription' ), $stripe, $rows );
	}

	public function discover( array $facts ) {
		$found = array();
		self::arm_common_discover( $facts, $found );
		$stripe = ( new Adapter_Woo_Stripe() )->discover( $facts );
		foreach ( $stripe as $key => $entries ) {
			if ( 0 === strpos( $key, 'arm_' ) ) {
				continue;
			}
			foreach ( $entries as $e ) {
				$found[ $key ][] = $e;
			}
		}
		$wc_gc = isset( $facts['wc']['gocardless_customer_id'] ) ? $facts['wc']['gocardless_customer_id'] : '';
		self::add( $found, 'gocardless_customer_id', $wc_gc, 'WordPress user meta _gocardless_customer_id (WooCommerce GoCardless)' );
		self::add( $found, 'gocardless_customer_id', self::raw_value( $facts, array( 'gocardless_customer_id' ) ), 'ARMember plan meta' );
		$wc_refs = isset( $facts['wc']['order_refs'] ) ? $facts['wc']['order_refs'] : array();
		foreach ( isset( $wc_refs['gc_mandates'] ) ? $wc_refs['gc_mandates'] : array() as $m ) {
			self::add( $found, 'gocardless_mandate_id', $m, 'WooCommerce order meta _gocardless_mandate_id' );
		}
		foreach ( isset( $wc_refs['gc_payments'] ) ? $wc_refs['gc_payments'] : array() as $p ) {
			self::add( $found, 'gocardless_payment_id', $p, 'WooCommerce order meta _gocardless_payment_id' );
		}
		self::add_staged( $found, $facts, array( 'gocardless_customer_id' ) );
		return $found;
	}

	/**
	 * Sequential lookup. See the class comment for the decision rules.
	 */
	public function lookup( array $facts, array $found, Http $http, Secrets $secrets ) {
		$b = self::empty_lookup();
		$b['attempted'] = true;

		// ---- Step 1: WooCommerce Stripe BACS -------------------------------------------------------------
		$woo    = new Adapter_Woo_Stripe();
		$stripe = $woo->lookup( $facts, $found, $http, $secrets );
		$stripe_steps = array();
		foreach ( $stripe['steps'] as $s ) {
			$s['step']      = 'Stripe BACS › ' . $s['step'];
			$stripe_steps[] = $s;
		}
		$stripe['steps'] = $stripe_steps;
		$b['steps']      = $stripe_steps;

		if ( '' !== (string) $stripe['error'] ) {
			$b['error'] = 'Stripe BACS lookup failed (not treated as a missing payment): ' . $stripe['error'];
			self::step( $b, 'Gateway result', Status::STEP_FAILED, 'Checked Stripe BACS; the lookup failed. GoCardless was not checked.', '', $stripe['error'] );
			$b['matched_gateway'] = 'error';
			return $b;
		}

		if ( $this->stripe_verified( $stripe ) ) {
			self::step( $stripe, 'Gateway result', Status::STEP_COMPLETED, 'Matched Stripe BACS. GoCardless was not checked.' );
			$stripe['matched_gateway'] = 'stripe_bacs';
			return $stripe;
		}

		$stripe_candidates = count( $stripe['candidates'] );
		self::step( $b, 'Gateway result', Status::STEP_SKIPPED, 'No verified Stripe BACS payment or subscription for this member. Continuing to GoCardless.' );

		// ---- Step 2: GoCardless fallback -----------------------------------------------------------------
		$conn = $secrets->gocardless_connection();
		if ( ! is_array( $conn ) || '' === (string) $conn['token'] ) {
			$b['error'] = 'GoCardless is not connected (no access token in the WooCommerce GoCardless settings).';
			self::step( $b, 'GoCardless › connection', Status::STEP_FAILED, 'GoCardless connection unavailable.', '', $b['error'] );
			$b['matched_gateway'] = 'error';
			return $b;
		}
		$api = new GoCardless_Client( $http, $conn['token'], ! empty( $conn['sandbox'] ) );

		$memail = strtolower( trim( (string) ( isset( $facts['user']['email'] ) ? $facts['user']['email'] : '' ) ) );
		if ( '' === $memail ) {
			self::step( $b, 'GoCardless › customer e-mail', Status::STEP_SKIPPED, 'The member has no e-mail address to search GoCardless with. Manual review.' );
			$b['matched_gateway'] = 'none';
			return $b;
		}

		// 2a. Stored customer id (WooCommerce GoCardless saves it as user meta _gocardless_customer_id).
		//     Read it directly with GET customers/{id}: no list filter is involved.
		$stored = self::distinct_values( $found, 'gocardless_customer_id' );
		if ( ! $stored ) {
			// No customer id in user meta: follow the WooCommerce order references (mandate, then payment) to the customer.
			$stored = $this->customers_from_references( $api, $found, $b );
			if ( null === $stored ) {
				$b['matched_gateway'] = 'error';
				return $b;
			}
		}

		if ( count( $stored ) > 1 ) {
			foreach ( $stored as $c ) {
				$b['candidates'][] = array( 'key' => 'gocardless_customer_id', 'value' => $c, 'note' => 'Several GoCardless customer ids are stored for this member – manual review.' );
			}
			self::step( $b, 'GoCardless › customer lookup', Status::STEP_WARNING, count( $stored ) . ' customer ids are stored. Manual review; none selected automatically.' );
			$b['matched_gateway'] = 'manual';
			return $b;
		}

		if ( 1 === count( $stored ) ) {
			$cid = $stored[0];
			$g   = $api->get( 'customers/' . $cid );
			if ( ! $g['ok'] ) {
				$err = 'GET customers/' . $cid . ': ' . $g['error'];
				if ( 404 === (int) $g['code'] ) {
					$b['invalid']['gocardless_customer_id'] = 'GoCardless reports this customer does not exist.';
					self::step( $b, 'GoCardless › customer lookup', Status::STEP_WARNING, 'The stored GoCardless customer id does not exist. Manual review.', $cid );
					$b['matched_gateway'] = 'none';
					return $b;
				}
				$b['error'] = $err;
				self::step( $b, 'GoCardless › customer lookup', Status::STEP_FAILED, 'GoCardless customer request failed.', $cid, $err );
				$b['matched_gateway'] = 'error';
				return $b;
			}
			$cemail = strtolower( trim( (string) ( isset( $g['body']['customers']['email'] ) ? $g['body']['customers']['email'] : '' ) ) );
			if ( '' === $cemail || $cemail !== $memail || $stripe_candidates > 0 ) {
				$b['objects']['gocardless_customer_id'] = $cid;
				$b['ownership']      = 'unverified';
				$b['ownership_note'] = 'The stored GoCardless customer e-mail (' . ( '' === $cemail ? 'none' : $cemail ) . ') does not exactly match the member e-mail, or Stripe BACS has candidates. Manual review.';
				self::step( $b, 'GoCardless › customer lookup', Status::STEP_WARNING, 'Stored customer found, but its e-mail does not match the member. Manual review.', $cid );
				$b['matched_gateway'] = 'manual';
				return $b;
			}
			self::step( $b, 'GoCardless › customer lookup', Status::STEP_COMPLETED, 'Stored GoCardless customer id exists and its e-mail matches the member.', $cid );
		} else {
			// 2b. Nothing stored or resolvable: read-only scan of the customer list, matched on the exact e-mail here.
			//     GoCardless rejected the e-mail filter (HTTP 400), so the filter is not sent; the list is paged.
			$scan = $api->list_all( 'customers', 'customers', array(), self::SCAN_PAGES );
			if ( ! $scan['ok'] ) {
				$b['error'] = $scan['error'];
				self::step( $b, 'GoCardless › customer e-mail scan', Status::STEP_FAILED, 'GoCardless customer list could not be read.', '', $scan['error'] );
				$b['matched_gateway'] = 'error';
				return $b;
			}
			if ( $scan['truncated'] ) {
				self::step( $b, 'GoCardless › customer e-mail scan', Status::STEP_WARNING, 'The GoCardless customer list is larger than the scan limit (' . self::SCAN_PAGES * 500 . ' customers). Manual review.' );
				$b['matched_gateway'] = 'manual';
				return $b;
			}
			$exact = array();
			foreach ( $scan['items'] as $c ) {
				if ( isset( $c['email'] ) && strtolower( trim( (string) $c['email'] ) ) === $memail && ! empty( $c['id'] ) ) {
					$exact[] = (string) $c['id'];
				}
			}
			if ( 0 === count( $exact ) ) {
				self::step( $b, 'GoCardless › customer e-mail scan', Status::STEP_WARNING, 'No GoCardless customer has the member e-mail (' . count( $scan['items'] ) . ' customers checked). Manual review.' );
				$b['matched_gateway'] = 'none';
				return $this->with_candidates( $b, $stripe_candidates );
			}
			if ( count( $exact ) > 1 || $stripe_candidates > 0 ) {
				foreach ( $exact as $c ) {
					$b['candidates'][] = array( 'key' => 'gocardless_customer_id', 'value' => $c, 'note' => 'Several possible matches for this member e-mail – manual review.' );
				}
				self::step( $b, 'GoCardless › customer e-mail scan', Status::STEP_WARNING, count( $exact ) . ' GoCardless customers match the e-mail. Manual review; none selected automatically.' );
				$b['matched_gateway'] = 'manual';
				return $b;
			}
			$cid = $exact[0];
			self::step( $b, 'GoCardless › customer e-mail scan', Status::STEP_COMPLETED, 'One GoCardless customer has the exact member e-mail (' . count( $scan['items'] ) . ' customers checked).', $cid );
		}

		$b['objects']['gocardless_customer_id'] = $cid;
		$b['ownership']      = 'verified';
		$b['ownership_note'] = 'The GoCardless customer is the stored one (or the only one with the exact member e-mail). Ownership is confirmed by an administrator before any write.';

		$rows = $this->payment_rows( $api, $cid, $b );
		if ( null === $rows ) {
			$b['matched_gateway'] = 'error';
			return $b;
		}
		if ( ! $rows ) {
			self::step( $b, 'GoCardless › payments', Status::STEP_WARNING, 'The GoCardless customer exists but has no payment records. Manual review.', $cid );
			$b['ownership'] = 'unverified';
			$b['matched_gateway'] = 'none';
			return $b;
		}

		$latest = $rows[0]; // Newest first.
		$b['objects']['gocardless_payment_id'] = $latest['id'];
		if ( '' !== $latest['mandate'] ) {
			$b['objects']['gocardless_mandate_id'] = $latest['mandate'];
		}
		self::step( $b, 'GoCardless › payments', Status::STEP_COMPLETED, count( $rows ) . ' GoCardless payment(s) found. Latest: ' . $latest['kind'] . ' (' . $latest['status'] . ').', $latest['id'] );
		$b['matched_gateway'] = 'gocardless';
		self::step( $b, 'Gateway result', Status::STEP_COMPLETED, 'Matched GoCardless (' . $latest['kind'] . ').' );
		return $b;
	}

	/**
	 * Lists the customer's GoCardless payments, newest first, with the scheme/kind and the mapped status.
	 *
	 * @return array|null Rows, or null when the request failed (the error is recorded on $b).
	 */
	private function payment_rows( GoCardless_Client $api, $cid, array &$b ) {
		$mand = array(); // mandate id => { scheme, customer }, cached for this lookup.
		$pr   = $api->list_all( 'payments', 'payments', array( 'customer' => $cid ), 10, false );
		$scan = false;
		if ( ! $pr['ok'] ) {
			// The customer filter is refused: scan the payment list and attribute each payment to the customer.
			self::step( $b, 'GoCardless › payments', Status::STEP_WARNING, 'Payment list by customer was refused (' . $pr['error'] . '). Scanning payments instead.', $cid );
			$pr   = $api->list_all( 'payments', 'payments', array(), self::SCAN_PAGES );
			$scan = true;
			if ( ! $pr['ok'] ) {
				$b['error'] = $pr['error'];
				self::step( $b, 'GoCardless › payments', Status::STEP_FAILED, 'GoCardless payment scan failed.', $cid, $pr['error'] );
				return null;
			}
		}
		if ( $pr['truncated'] ) {
			self::step( $b, 'GoCardless › payments', Status::STEP_WARNING, 'More payments than the safety limit; the list is incomplete. Manual review.', $cid );
		}
		$rows    = array();
		$scanned = count( $pr['items'] );
		foreach ( $pr['items'] as $p ) {
			$mid  = isset( $p['links']['mandate'] ) && is_scalar( $p['links']['mandate'] ) ? (string) $p['links']['mandate'] : '';
			$info = $this->mandate_info( $api, $mid, $mand );
			if ( $scan ) {
				// Attribute by the payment's own customer link, else by its mandate's customer. Unlinked payments are skipped.
				$owner = isset( $p['links']['customer'] ) && is_scalar( $p['links']['customer'] ) ? (string) $p['links']['customer'] : '';
				if ( '' === $owner ) {
					$owner = $info['customer'];
				}
				if ( $owner !== (string) $cid ) {
					continue;
				}
			}
			$scheme = $info['scheme'];
			$kind = ( '' === $mid || in_array( $scheme, self::PBB_SCHEMES, true ) ) ? 'Pay by Bank' : 'Direct Debit' . ( '' !== $scheme ? ' (' . $scheme . ')' : '' );
			$rows[] = array(
				'id'          => (string) ( isset( $p['id'] ) ? $p['id'] : '' ),
				'refs'        => array_values( array_filter( array( (string) ( isset( $p['id'] ) ? $p['id'] : '' ), $mid ) ) ),
				'mandate'     => $mid,
				'date'        => isset( $p['created_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) strtotime( (string) $p['created_at'] ) ) : '',
				'amount'      => round( ( (int) ( isset( $p['amount'] ) ? $p['amount'] : 0 ) ) / 100, 2 ),
				'currency'    => strtoupper( (string) ( isset( $p['currency'] ) ? $p['currency'] : '' ) ),
				'status'      => self::map_status( isset( $p['status'] ) ? (string) $p['status'] : '' ),
				'raw_status'  => isset( $p['status'] ) ? (string) $p['status'] : '',
				'kind'        => $kind,
				'description' => (string) ( isset( $p['description'] ) ? $p['description'] : '' ),
			);
		}
		if ( $scan ) {
			self::step( $b, 'GoCardless › payments', Status::STEP_COMPLETED, 'Scanned ' . $scanned . ' payment(s); ' . count( $rows ) . ' belong to this customer (via the payment or its mandate).', $cid );
		}
		usort( $rows, function ( $a, $b2 ) {
			return strcmp( $b2['date'], $a['date'] );
		} );
		return $rows;
	}

	/**
	 * Read-only mandate facts (scheme and customer), cached per lookup. Empty values when unknown.
	 *
	 * @param array $cache Mandate id => { scheme, customer }.
	 * @return array { scheme, customer }
	 */
	private function mandate_info( GoCardless_Client $api, $mid, array &$cache ) {
		if ( '' === $mid || ! preg_match( self::RE_MND, $mid ) ) {
			return array( 'scheme' => '', 'customer' => '' );
		}
		if ( ! isset( $cache[ $mid ] ) ) {
			$m            = $api->get( 'mandates/' . $mid );
			$cache[ $mid ] = array(
				'scheme'   => $m['ok'] && isset( $m['body']['mandates']['scheme'] ) ? (string) $m['body']['mandates']['scheme'] : '',
				'customer' => $m['ok'] && isset( $m['body']['mandates']['links']['customer'] ) ? (string) $m['body']['mandates']['links']['customer'] : '',
			);
		}
		return $cache[ $mid ];
	}

	/**
	 * Maps a GoCardless payment status to an ARMember-facing status. Only GoCardless' confirmed states count as success.
	 */
	public static function map_status( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		if ( in_array( $raw, array( 'confirmed', 'paid_out' ), true ) ) {
			return 'success';
		}
		if ( in_array( $raw, array( 'pending_customer_approval', 'pending_submission', 'submitted' ), true ) ) {
			return 'pending';
		}
		if ( in_array( $raw, array( 'cancelled', 'customer_approval_denied' ), true ) ) {
			return 'cancelled';
		}
		if ( in_array( $raw, array( 'failed', 'late_failure_settled', 'charged_back', 'chargeback_cancelled' ), true ) ) {
			return 'failed';
		}
		return 'unknown';
	}

	/** Distinct non-empty values of one discovery key. */
	private static function distinct_values( array $found, $key ) {
		$out = array();
		foreach ( isset( $found[ $key ] ) ? $found[ $key ] : array() as $e ) {
			$out[ $e['value'] ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Resolves GoCardless customer ids from WooCommerce order references: mandate (GET mandates/{id}, links.customer),
	 * then payment (GET payments/{id}, its links.customer or its mandate's customer). Read-only; at most 5 of each.
	 *
	 * @return array|null Distinct customer ids, or null when a request failed (recorded on $b).
	 */
	private function customers_from_references( GoCardless_Client $api, array $found, array &$b ) {
		$out = array();
		foreach ( array_slice( self::distinct_values( $found, 'gocardless_mandate_id' ), 0, 5 ) as $mid ) {
			if ( ! preg_match( self::RE_MND, $mid ) ) {
				continue;
			}
			$m = $api->get( 'mandates/' . $mid );
			if ( ! $m['ok'] ) {
				if ( 404 === (int) $m['code'] ) {
					self::step( $b, 'GoCardless › order mandate', Status::STEP_WARNING, 'The order mandate does not exist in GoCardless.', $mid );
					continue;
				}
				$b['error'] = 'GET mandates/' . $mid . ': ' . $m['error'];
				self::step( $b, 'GoCardless › order mandate', Status::STEP_FAILED, 'GoCardless mandate request failed.', $mid, $b['error'] );
				return null;
			}
			$c = isset( $m['body']['mandates']['links']['customer'] ) ? (string) $m['body']['mandates']['links']['customer'] : '';
			if ( '' !== $c ) {
				$out[ $c ] = true;
				self::step( $b, 'GoCardless › order mandate', Status::STEP_COMPLETED, 'Order mandate belongs to a GoCardless customer.', $mid );
			}
		}
		if ( ! $out ) {
			foreach ( array_slice( self::distinct_values( $found, 'gocardless_payment_id' ), 0, 5 ) as $pid ) {
				if ( ! preg_match( self::RE_PAY, $pid ) ) {
					continue;
				}
				$p = $api->get( 'payments/' . $pid );
				if ( ! $p['ok'] ) {
					if ( 404 === (int) $p['code'] ) {
						self::step( $b, 'GoCardless › order payment', Status::STEP_WARNING, 'The order payment does not exist in GoCardless.', $pid );
						continue;
					}
					$b['error'] = 'GET payments/' . $pid . ': ' . $p['error'];
					self::step( $b, 'GoCardless › order payment', Status::STEP_FAILED, 'GoCardless payment request failed.', $pid, $b['error'] );
					return null;
				}
				$c   = isset( $p['body']['payments']['links']['customer'] ) ? (string) $p['body']['payments']['links']['customer'] : '';
				$mid = isset( $p['body']['payments']['links']['mandate'] ) ? (string) $p['body']['payments']['links']['mandate'] : '';
				if ( '' === $c && '' !== $mid && preg_match( self::RE_MND, $mid ) ) {
					$m = $api->get( 'mandates/' . $mid );
					if ( $m['ok'] && isset( $m['body']['mandates']['links']['customer'] ) ) {
						$c = (string) $m['body']['mandates']['links']['customer'];
					}
				}
				if ( '' !== $c ) {
					$out[ $c ] = true;
					self::step( $b, 'GoCardless › order payment', Status::STEP_COMPLETED, 'Order payment belongs to a GoCardless customer.', $pid );
				}
			}
		}
		if ( ! $out ) {
			self::step( $b, 'GoCardless › order references', Status::STEP_SKIPPED, 'No WooCommerce order mandate or payment resolved to a GoCardless customer.' );
		}
		return array_keys( $out );
	}

	/** Verified Stripe BACS match: ownership verified and a real payment reference (subscription or BACS PaymentMethod). */
	private function stripe_verified( array $stripe ) {
		if ( 'verified' !== $stripe['ownership'] ) {
			return false;
		}
		return ! empty( $stripe['objects']['stripe_subscription_id'] ) || ! empty( $stripe['objects']['stripe_payment_method'] );
	}

	private function with_candidates( array $b, $stripe_candidates ) {
		if ( $stripe_candidates > 0 ) {
			self::step( $b, 'Gateway result', Status::STEP_WARNING, 'Manual review: Stripe BACS has unverified candidate(s) and GoCardless has no match.' );
		} else {
			self::step( $b, 'Gateway result', Status::STEP_WARNING, 'Manual review: neither Stripe BACS nor GoCardless has a matching record.' );
		}
		return $b;
	}

	/**
	 * Read-only payment history for display. Stripe-matched members use the Stripe BACS history; GoCardless-matched
	 * members are read again from GoCardless (nothing is stored).
	 */
	public function payment_history( array $facts, array $objects, Http $http, Secrets $secrets ) {
		if ( ! empty( $objects['stripe_subscription_id'] ) || ! empty( $objects['stripe_payment_method'] ) ) {
			return ( new Adapter_Woo_Stripe() )->payment_history( $facts, $objects, $http, $secrets );
		}
		$conn = $secrets->gocardless_connection();
		if ( ! is_array( $conn ) || '' === (string) $conn['token'] || empty( $objects['gocardless_customer_id'] ) ) {
			return array( 'ok' => false, 'error' => 'GoCardless is not connected or no GoCardless customer is matched.', 'note' => '', 'rows' => array() );
		}
		$api = new GoCardless_Client( $http, $conn['token'], ! empty( $conn['sandbox'] ) );
		$b   = self::empty_lookup();
		$rows = $this->payment_rows( $api, (string) $objects['gocardless_customer_id'], $b );
		if ( null === $rows ) {
			return array( 'ok' => false, 'error' => $b['error'], 'note' => '', 'rows' => array() );
		}
		$out = array();
		foreach ( $rows as $r ) {
			unset( $r['raw_status'], $r['mandate'] );
			$out[] = $r;
		}
		return array( 'ok' => true, 'error' => '', 'note' => 'Pay by Bank payments have no mandate; Direct Debit payments show their scheme.', 'rows' => $out );
	}

	public function arm_expectations( array $facts ) {
		return array( 'gateway_keys' => array( 'gocardless' ), 'mode' => 'manual_subscription|auto_debit_subscription', 'label' => 'arm_user_gateway=gocardless', 'renewal_driver' => 'unknown' );
	}

	public function renewal_check( array $facts, array $gateway, array $fields ) {
		return array( 'status' => 'manual', 'detail' => 'GoCardless renewal is not verified by this plugin – manual review.', 'checks' => array() );
	}
}
