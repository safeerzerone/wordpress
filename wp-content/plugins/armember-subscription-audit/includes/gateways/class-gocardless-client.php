<?php
/**
 * Read-only GoCardless REST helper: GET requests only (the unit tests assert no other verb is issued).
 *
 * Uses the access token already configured for the WooCommerce GoCardless gateway; it is kept in memory only.
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GoCardless_Client {

	const BASE         = 'https://api.gocardless.com/';
	const SANDBOX_BASE = 'https://api-sandbox.gocardless.com/';
	const VERSION      = '2015-07-06';

	/** @var Http */
	private $http;
	/** @var string Access token (memory only; never logged or rendered). */
	private $token;
	/** @var bool */
	private $sandbox;

	public function __construct( Http $http, $token, $sandbox = false ) {
		$this->http    = $http;
		$this->token   = (string) $token;
		$this->sandbox = (bool) $sandbox;
	}

	/**
	 * @param string $path  e.g. "customers" or "payments/PM123" (validated).
	 * @param array  $query Query args.
	 * @return array { ok, code, body, error }
	 */
	public function get( $path, array $query = array() ) {
		if ( ! preg_match( '#^[a-z_]+(/[A-Za-z0-9_]+)?$#', $path ) ) {
			return array( 'ok' => false, 'code' => 0, 'body' => null, 'error' => 'Refused to request a malformed GoCardless path.' );
		}
		$url = ( $this->sandbox ? self::SANDBOX_BASE : self::BASE ) . $path;
		if ( $query ) {
			$url .= '?' . http_build_query( $query );
		}
		return $this->http->get(
			$url,
			array(
				'Authorization'      => 'Bearer ' . $this->token,
				'GoCardless-Version' => self::VERSION,
				'Accept'             => 'application/json',
			)
		);
	}

	/**
	 * Follows GoCardless cursor pagination (meta.cursors.after) for a list endpoint.
	 *
	 * @param string $path      List endpoint, e.g. "payments".
	 * @param string $key       Collection key in the body, e.g. "payments".
	 * @param array  $query     Filters (limit is set here).
	 * @param int    $max_pages Safety cap.
	 * @param bool   $with_limit Send a page size. Off by default for filtered lists: GoCardless rejects some
	 *                           filter/parameter combinations with HTTP 400 "Combination of filters … is invalid".
	 * @return array { ok, error, items[], truncated }
	 */
	public function list_all( $path, $key, array $query, $max_pages = 10, $with_limit = true ) {
		$items = array();
		$after = '';
		for ( $page = 0; $page < $max_pages; $page++ ) {
			$q = $with_limit ? array_merge( $query, array( 'limit' => 500 ) ) : $query;
			if ( '' !== $after ) {
				$q['after'] = $after;
			}
			$r = $this->get( $path, $q );
			if ( ! $r['ok'] ) {
				return array( 'ok' => false, 'error' => 'GET ' . $path . ': ' . $r['error'], 'items' => array(), 'truncated' => false );
			}
			foreach ( isset( $r['body'][ $key ] ) && is_array( $r['body'][ $key ] ) ? $r['body'][ $key ] : array() as $i ) {
				$items[] = $i;
			}
			$after = isset( $r['body']['meta']['cursors']['after'] ) ? (string) $r['body']['meta']['cursors']['after'] : '';
			if ( '' === $after ) {
				return array( 'ok' => true, 'error' => '', 'items' => $items, 'truncated' => false );
			}
		}
		return array( 'ok' => true, 'error' => '', 'items' => $items, 'truncated' => true );
	}
}
