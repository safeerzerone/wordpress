<?php
/**
 * Gc_Source implementation: finds the GoCardless customer of a member and that customer's mandates, subscriptions
 * and payments. Read-only.
 *
 * Customer resolution order (stronger identifiers first; e-mail is a last resort and must be exact and unique):
 *   1. customer id already verified in an earlier run,
 *   2. user meta _gocardless_customer_id (set by the WooCommerce GoCardless plugin),
 *   3. WooCommerce orders placed by the member: _gocardless_mandate_id / _gocardless_payment_id -> customer,
 *   4. orders found only by billing e-mail (accepted only when the GoCardless customer e-mail matches),
 *   5. exact e-mail match in the GoCardless customer list (cached scan; the list API has no e-mail filter).
 * Two different customers from strong sources, or several e-mail matches, are returned as "multiple" (manual review).
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Gc_Directory implements Gc_Source {

	const PBB_SCHEMES = array( 'faster_payments', 'sepa_credit_transfer', 'sepa_instant_credit_transfer' );

	/** @var Gc_Client */
	private $api;
	private $scan_pages;
	/** @var array Per-process cache of scans. */
	private $mem = array();

	public function __construct( Gc_Client $api, $scan_pages = 20 ) {
		$this->api        = $api;
		$this->scan_pages = (int) $scan_pages;
	}

	private function err( $type, $msg ) {
		return array( 'status' => 'error', 'customer_id' => '', 'via' => '', 'candidates' => array(), 'error_type' => $type, 'message' => $msg );
	}

	public function resolve_customer( array $h ) {
		$email  = strtolower( trim( (string) $h['email'] ) );
		$strong = array(); // id => via
		$weak   = array();
		if ( ! empty( $h['known_customer'] ) ) {
			$strong[ $h['known_customer'] ] = 'prior_mapping';
		}
		if ( ! empty( $h['user_meta_customer'] ) ) {
			$strong[ $h['user_meta_customer'] ] = isset( $strong[ $h['user_meta_customer'] ] ) ? $strong[ $h['user_meta_customer'] ] : 'user_meta';
		}
		$orders = isset( $h['orders'] ) ? $h['orders'] : array();
		foreach ( array( 'mandates' => 'mandate', 'payments' => 'payment' ) as $bucket => $kind ) {
			foreach ( isset( $orders[ $bucket ] ) ? $orders[ $bucket ] : array() as $ref => $is_strong ) {
				$cid = $this->customer_of( $kind, $ref );
				if ( is_array( $cid ) ) {
					return $cid; // Technical error.
				}
				if ( '' === $cid ) {
					continue;
				}
				if ( $is_strong ) {
					$strong[ $cid ] = isset( $strong[ $cid ] ) ? $strong[ $cid ] : 'order_' . $kind;
				} else {
					$weak[ $cid ] = 'order_' . $kind . '_by_email';
				}
			}
		}

		// Validate every candidate exists; weak ones must also carry the member e-mail.
		$accepted = array();
		foreach ( $strong as $cid => $via ) {
			$c = $this->api->get( 'customers/' . $cid );
			if ( ! $c['ok'] ) {
				if ( 404 === (int) $c['code'] ) {
					continue;
				}
				return $this->err( $c['type'], 'GET customers/' . $cid . ': ' . $c['message'] );
			}
			$accepted[ $cid ] = $via;
		}
		foreach ( $weak as $cid => $via ) {
			if ( isset( $accepted[ $cid ] ) ) {
				continue;
			}
			$c = $this->api->get( 'customers/' . $cid );
			if ( ! $c['ok'] ) {
				if ( 404 === (int) $c['code'] ) {
					continue;
				}
				return $this->err( $c['type'], 'GET customers/' . $cid . ': ' . $c['message'] );
			}
			$ce = isset( $c['body']['customers']['email'] ) ? strtolower( trim( (string) $c['body']['customers']['email'] ) ) : '';
			if ( '' !== $email && $ce === $email ) {
				$accepted[ $cid ] = $via;
			}
		}

		if ( count( $accepted ) > 1 ) {
			return array( 'status' => 'multiple', 'customer_id' => '', 'via' => '', 'candidates' => array_keys( $accepted ), 'error_type' => '', 'message' => '' );
		}
		if ( 1 === count( $accepted ) ) {
			$cid = key( $accepted );
			return array( 'status' => 'ok', 'customer_id' => $cid, 'via' => $accepted[ $cid ], 'candidates' => array(), 'error_type' => '', 'message' => '' );
		}

		// Last resort: exact e-mail in the cached customer list.
		if ( '' === $email ) {
			return array( 'status' => 'none', 'customer_id' => '', 'via' => '', 'candidates' => array(), 'error_type' => '', 'message' => '' );
		}
		$idx = $this->customer_index();
		if ( isset( $idx['error'] ) ) {
			return $this->err( $idx['error']['type'], $idx['error']['message'] );
		}
		$ids = isset( $idx['map'][ $email ] ) ? array_values( array_unique( $idx['map'][ $email ] ) ) : array();
		if ( count( $ids ) > 1 ) {
			return array( 'status' => 'multiple', 'customer_id' => '', 'via' => '', 'candidates' => $ids, 'error_type' => '', 'message' => '' );
		}
		if ( 1 === count( $ids ) ) {
			return array( 'status' => 'ok', 'customer_id' => $ids[0], 'via' => 'email_scan', 'candidates' => array(), 'error_type' => '', 'message' => '' );
		}
		return array( 'status' => 'none', 'customer_id' => '', 'via' => '', 'candidates' => array(), 'error_type' => '', 'message' => '' );
	}

	/** @return string|array Customer id, '' when unknown, or an error result array. */
	private function customer_of( $kind, $ref ) {
		if ( 'payment' === $kind ) {
			if ( ! preg_match( '/^PM[A-Z0-9]+$/', $ref ) ) {
				return '';
			}
			$p = $this->api->get( 'payments/' . $ref );
			if ( ! $p['ok'] ) {
				return 404 === (int) $p['code'] ? '' : $this->err( $p['type'], 'GET payments/' . $ref . ': ' . $p['message'] );
			}
			$l = isset( $p['body']['payments']['links'] ) ? $p['body']['payments']['links'] : array();
			if ( ! empty( $l['customer'] ) ) {
				return (string) $l['customer'];
			}
			$ref = isset( $l['mandate'] ) ? (string) $l['mandate'] : '';
		}
		if ( ! preg_match( '/^MD[A-Z0-9]+$/', $ref ) ) {
			return '';
		}
		$m = $this->api->get( 'mandates/' . $ref );
		if ( ! $m['ok'] ) {
			return 404 === (int) $m['code'] ? '' : $this->err( $m['type'], 'GET mandates/' . $ref . ': ' . $m['message'] );
		}
		return isset( $m['body']['mandates']['links']['customer'] ) ? (string) $m['body']['mandates']['links']['customer'] : '';
	}

	/** E-mail => customer ids, cached for an hour. A scan larger than the safety limit is reported, never guessed. */
	private function customer_index() {
		if ( isset( $this->mem['cust'] ) ) {
			return $this->mem['cust'];
		}
		$cached = get_transient( 'armgcs_cust_idx' );
		if ( is_array( $cached ) ) {
			return $this->mem['cust'] = array( 'map' => $cached );
		}
		$r = $this->api->list_all( 'customers', 'customers', array(), $this->scan_pages, 500 );
		if ( ! $r['ok'] ) {
			return array( 'error' => array( 'type' => $r['type'], 'message' => $r['message'] ) );
		}
		if ( $r['truncated'] ) {
			return array( 'error' => array( 'type' => 'api_error', 'message' => 'GoCardless customer list is larger than the scan limit (' . $this->scan_pages * 500 . ').' ) );
		}
		$map = array();
		foreach ( $r['items'] as $c ) {
			if ( ! empty( $c['email'] ) && ! empty( $c['id'] ) ) {
				$map[ strtolower( trim( (string) $c['email'] ) ) ][] = (string) $c['id'];
			}
		}
		set_transient( 'armgcs_cust_idx', $map, HOUR_IN_SECONDS );
		return $this->mem['cust'] = array( 'map' => $map );
	}

	public function arrangement( $customer_id ) {
		$fail = function ( $r ) {
			return array( 'ok' => false, 'error_type' => $r['type'], 'message' => $r['message'], 'mandates' => array(), 'subscriptions' => array(), 'payments' => array() );
		};
		$m = $this->list_for( 'mandates', 'mandates', 'customer', $customer_id, function ( $i ) use ( $customer_id ) {
			return isset( $i['links']['customer'] ) && $i['links']['customer'] === $customer_id;
		} );
		if ( ! $m['ok'] ) {
			return $fail( $m );
		}
		$mandates  = array();
		$mandate_i = array();
		foreach ( $m['items'] as $i ) {
			$mandates[]            = array( 'id' => (string) $i['id'], 'status' => isset( $i['status'] ) ? (string) $i['status'] : '', 'scheme' => isset( $i['scheme'] ) ? (string) $i['scheme'] : '' );
			$mandate_i[ $i['id'] ] = isset( $i['scheme'] ) ? (string) $i['scheme'] : '';
		}
		$in_set = function ( $i ) use ( $customer_id, $mandate_i ) {
			return ( isset( $i['links']['customer'] ) && $i['links']['customer'] === $customer_id ) || ( isset( $i['links']['mandate'] ) && isset( $mandate_i[ $i['links']['mandate'] ] ) );
		};
		$s = $this->list_for( 'subscriptions', 'subscriptions', 'customer', $customer_id, $in_set );
		if ( ! $s['ok'] ) {
			return $fail( $s );
		}
		$subs = array();
		foreach ( $s['items'] as $i ) {
			$subs[] = array( 'id' => (string) $i['id'], 'status' => isset( $i['status'] ) ? (string) $i['status'] : '', 'mandate' => isset( $i['links']['mandate'] ) ? (string) $i['links']['mandate'] : '' );
		}

		$raw = array();
		$sets = array( array( 'customer', $customer_id ) );
		foreach ( array_keys( $mandate_i ) as $mid ) {
			$sets[] = array( 'mandate', $mid );
		}
		foreach ( $sets as $f ) {
			$r = $this->list_for( 'payments', 'payments', $f[0], $f[1], $in_set );
			if ( ! $r['ok'] ) {
				return $fail( $r );
			}
			foreach ( $r['items'] as $i ) {
				$raw[ $i['id'] ] = $i;
			}
		}
		$payments = array();
		foreach ( $raw as $i ) {
			$mid    = isset( $i['links']['mandate'] ) ? (string) $i['links']['mandate'] : '';
			$scheme = '' !== $mid && isset( $mandate_i[ $mid ] ) ? $mandate_i[ $mid ] : '';
			$kind   = ( '' === $mid || in_array( $scheme, self::PBB_SCHEMES, true ) ) ? 'pay_by_bank' : 'direct_debit';
			$payments[] = array(
				'id' => (string) $i['id'], 'status' => isset( $i['status'] ) ? (string) $i['status'] : '', 'amount' => round( ( (int) ( isset( $i['amount'] ) ? $i['amount'] : 0 ) ) / 100, 2 ),
				'currency' => strtoupper( (string) ( isset( $i['currency'] ) ? $i['currency'] : '' ) ),
				'charge_ts' => ! empty( $i['charge_date'] ) ? (int) strtotime( $i['charge_date'] . ' 00:00:00 UTC' ) : 0,
				'created_ts' => ! empty( $i['created_at'] ) ? (int) strtotime( $i['created_at'] ) : 0,
				'mandate' => $mid, 'subscription' => isset( $i['links']['subscription'] ) ? (string) $i['links']['subscription'] : '',
				'kind' => $kind, 'scheme' => $scheme, 'description' => isset( $i['description'] ) ? (string) $i['description'] : '',
			);
		}
		return array( 'ok' => true, 'error_type' => '', 'message' => '', 'mandates' => $mandates, 'subscriptions' => $subs, 'payments' => $payments );
	}

	/**
	 * Filtered list; when GoCardless refuses the filter (HTTP 400) the resource is scanned once (cached) and filtered here.
	 */
	private function list_for( $path, $key, $filter, $value, callable $keep ) {
		$r = $this->api->list_all( $path, $key, array( $filter => $value ), 10 );
		if ( $r['ok'] ) {
			return $r;
		}
		if ( 'invalid_filter' !== $r['type'] ) {
			return $r;
		}
		$scan = $this->scan( $path, $key );
		if ( ! $scan['ok'] ) {
			return $scan;
		}
		$scan['items'] = array_values( array_filter( $scan['items'], $keep ) );
		return $scan;
	}

	private function scan( $path, $key ) {
		if ( isset( $this->mem[ 'scan_' . $path ] ) ) {
			return $this->mem[ 'scan_' . $path ];
		}
		$cached = get_transient( 'armgcs_scan_' . $path );
		if ( is_array( $cached ) ) {
			return $this->mem[ 'scan_' . $path ] = array( 'ok' => true, 'type' => '', 'message' => '', 'items' => $cached, 'truncated' => false );
		}
		$r = $this->api->list_all( $path, $key, array(), $this->scan_pages, 500 );
		if ( $r['ok'] && $r['truncated'] ) {
			return array( 'ok' => false, 'type' => 'api_error', 'message' => 'GoCardless ' . $path . ' list is larger than the scan limit.', 'items' => array(), 'truncated' => true );
		}
		if ( $r['ok'] ) {
			set_transient( 'armgcs_scan_' . $path, $r['items'], 10 * MINUTE_IN_SECONDS );
		}
		return $this->mem[ 'scan_' . $path ] = $r;
	}

	public function failure_reason( $payment_id ) {
		$r = $this->api->get( 'events', array( 'payment' => $payment_id ) );
		if ( ! $r['ok'] || empty( $r['body']['events'] ) ) {
			return '';
		}
		foreach ( $r['body']['events'] as $e ) {
			if ( isset( $e['resource_type'], $e['action'] ) && 'payments' === $e['resource_type'] && in_array( $e['action'], array( 'failed', 'cancelled', 'customer_approval_denied', 'charged_back', 'late_failure_settled' ), true ) ) {
				$d = isset( $e['details'] ) ? $e['details'] : array();
				return trim( ( isset( $d['reason_code'] ) ? $d['reason_code'] . ': ' : '' ) . ( isset( $d['description'] ) ? $d['description'] : ( isset( $d['cause'] ) ? $d['cause'] : '' ) ) );
			}
		}
		return '';
	}
}
