<?php
/**
 * Read-only GoCardless REST client. GET only: there is no method that can create a payment, mandate or subscription.
 *
 * It reuses the access token of the official WooCommerce GoCardless plugin (WC_GoCardless_API::get_settings()),
 * so no second connection or credential is introduced.
 *
 * Errors are classified so a technical failure is never mistaken for a payment failure:
 *   auth | rate_limit | connection | api_server | invalid_filter | api_error
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Gc_Client {

	const LIVE    = 'https://api.gocardless.com/';
	const SANDBOX = 'https://api-sandbox.gocardless.com/';
	const VERSION = '2015-07-06';

	/** @var Http */
	private $http;
	/** @var string Token: memory only. */
	private $token;
	private $sandbox;
	private $delay_ms;
	/** @var callable */
	private $sleeper;

	public function __construct( Http $http, $token, $sandbox, $delay_ms = 80, $sleeper = null ) {
		$this->http     = $http;
		$this->token    = (string) $token;
		$this->sandbox  = (bool) $sandbox;
		$this->delay_ms = (int) $delay_ms;
		$this->sleeper  = $sleeper ? $sleeper : 'usleep';
	}

	/** Builds a client from the WooCommerce GoCardless connection; null when it is not connected. */
	public static function from_woocommerce( Http $http, array $settings ) {
		if ( ! class_exists( 'WC_GoCardless_API' ) ) {
			return null;
		}
		$s = \WC_GoCardless_API::get_settings();
		if ( empty( $s['access_token'] ) || ! is_string( $s['access_token'] ) ) {
			return null;
		}
		return new self( $http, trim( $s['access_token'] ), isset( $s['testmode'] ) && 'yes' === $s['testmode'], $settings['request_delay_ms'] );
	}

	public function is_sandbox() {
		return $this->sandbox;
	}

	/**
	 * @return array { ok, code, body, type, message }
	 */
	public function get( $path, array $query = array() ) {
		if ( ! preg_match( '#^[a-z_]+(/[A-Za-z0-9_]+)?$#', $path ) ) {
			return $this->fail( 0, 'api_error', 'Refused a malformed GoCardless path.' );
		}
		$url = ( $this->sandbox ? self::SANDBOX : self::LIVE ) . $path . ( $query ? '?' . http_build_query( $query ) : '' );
		$hdr = array( 'Authorization' => 'Bearer ' . $this->token, 'GoCardless-Version' => self::VERSION, 'Accept' => 'application/json' );

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			if ( $this->delay_ms > 0 ) {
				call_user_func( $this->sleeper, $this->delay_ms * 1000 );
			}
			$r    = $this->http->get( $url, $hdr );
			$code = (int) $r['code'];
			if ( $code >= 200 && $code < 300 && is_array( $r['body'] ) ) {
				return array( 'ok' => true, 'code' => $code, 'body' => $r['body'], 'type' => '', 'message' => '' );
			}
			$transient = ( 0 === $code || 429 === $code || $code >= 500 );
			if ( $transient && $attempt < 2 ) {
				$wait = 429 === $code && $r['retry_after'] > 0 ? min( 10, (int) $r['retry_after'] ) : ( $attempt + 1 );
				call_user_func( $this->sleeper, $wait * 1000000 );
				continue;
			}
			return $this->classify( $code, $r );
		}
		return $this->fail( 0, 'connection', 'GoCardless request failed.' );
	}

	private function classify( $code, array $r ) {
		$msg = $r['error'];
		$err = isset( $r['body']['error'] ) && is_array( $r['body']['error'] ) ? $r['body']['error'] : array();
		if ( isset( $err['message'] ) ) {
			$msg = Logger::redact( (string) $err['message'] );
		}
		if ( 0 === $code ) {
			return $this->fail( 0, 'connection', '' !== $msg ? $msg : 'Could not reach GoCardless.' );
		}
		if ( 401 === $code || 403 === $code ) {
			return $this->fail( $code, 'auth', '' !== $msg ? $msg : 'GoCardless rejected the access token (authentication or permissions).' );
		}
		if ( 429 === $code ) {
			return $this->fail( $code, 'rate_limit', 'GoCardless rate limit reached.' );
		}
		if ( $code >= 500 ) {
			return $this->fail( $code, 'api_server', 'GoCardless server error (HTTP ' . $code . ').' );
		}
		$is_filter = 400 === $code && ( ( isset( $err['type'] ) && 'invalid_api_usage' === $err['type'] && false !== stripos( $msg, 'filter' ) ) || false !== stripos( $msg, 'filters' ) );
		return $this->fail( $code, $is_filter ? 'invalid_filter' : 'api_error', 'HTTP ' . $code . ( '' !== $msg ? ': ' . $msg : '' ) );
	}

	private function fail( $code, $type, $msg ) {
		return array( 'ok' => false, 'code' => $code, 'body' => null, 'type' => $type, 'message' => $msg );
	}

	/**
	 * Cursor-paginated list. A page size is sent only when asked for (filtered lists are sent without it).
	 *
	 * @return array { ok, type, message, items[], truncated }
	 */
	public function list_all( $path, $key, array $query = array(), $max_pages = 10, $limit = null ) {
		$items = array();
		$after = '';
		for ( $page = 0; $page < $max_pages; $page++ ) {
			$q = $query;
			if ( null !== $limit ) {
				$q['limit'] = (int) $limit;
			}
			if ( '' !== $after ) {
				$q['after'] = $after;
			}
			$r = $this->get( $path, $q );
			if ( ! $r['ok'] ) {
				return array( 'ok' => false, 'type' => $r['type'], 'message' => 'GET ' . $path . ': ' . $r['message'], 'items' => array(), 'truncated' => false );
			}
			foreach ( isset( $r['body'][ $key ] ) && is_array( $r['body'][ $key ] ) ? $r['body'][ $key ] : array() as $i ) {
				$items[] = $i;
			}
			$after = isset( $r['body']['meta']['cursors']['after'] ) ? (string) $r['body']['meta']['cursors']['after'] : '';
			if ( '' === $after ) {
				return array( 'ok' => true, 'type' => '', 'message' => '', 'items' => $items, 'truncated' => false );
			}
		}
		return array( 'ok' => true, 'type' => '', 'message' => '', 'items' => $items, 'truncated' => true );
	}
}
