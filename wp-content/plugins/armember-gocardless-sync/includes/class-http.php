<?php
/**
 * Minimal GET-only HTTP layer (injectable for tests). Secrets travel in headers and are never logged.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Http {
	/**
	 * @return array { code:int (0 = connection failure), body:array|null, retry_after:int, error:string }
	 */
	public function get( $url, array $headers = array() );
}

final class Wp_Http implements Http {

	public function get( $url, array $headers = array() ) {
		$r = wp_remote_get( $url, array( 'timeout' => 25, 'headers' => $headers ) );
		if ( is_wp_error( $r ) ) {
			return array( 'code' => 0, 'body' => null, 'retry_after' => 0, 'error' => Logger::redact( $r->get_error_message() ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return array(
			'code'        => (int) wp_remote_retrieve_response_code( $r ),
			'body'        => is_array( $body ) ? $body : null,
			'retry_after' => (int) wp_remote_retrieve_header( $r, 'retry-after' ),
			'error'       => '',
		);
	}
}
