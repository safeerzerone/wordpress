<?php
/**
 * Plugin settings (single option). Safe defaults: review mode (no ARMember writes), guard on, no automatic suspension.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	const OPTION = 'armgcs_settings';

	public static function defaults() {
		return array(
			'write_enabled'         => 0,          // 0 = review mode: read GoCardless, update only this plugin's tables.
			'run_time'              => '20:00',    // Site time, HH:MM.
			'batch_size'            => 20,
			'match_window_days'     => 10,
			'amount_tolerance'      => 0.01,
			'lookahead_days'        => 7,
			'guard_enabled'         => 1,          // Hold ARMember's failed-payment cron off GoCardless members.
			'allow_failure_release' => 0,          // Only when 1 may a confirmed failure (after grace) release the guard.
			'failure_grace_days'    => 7,
			'scan_pages'            => 20,         // Pages of 500 read when a filtered GoCardless list is refused.
			'request_delay_ms'      => 80,
			'lock_ttl'              => 7200,
			'log_retention_days'    => 180,
			'method_labels'         => array( 'gocardless', 'pay by bank', 'pay_by_bank', 'paybybank' ),
			'ambiguous_labels'      => array( 'bank direct debit' ),
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function save( array $in ) {
		$d   = self::defaults();
		$out = array();
		$out['write_enabled']         = empty( $in['write_enabled'] ) ? 0 : 1;
		$out['guard_enabled']         = empty( $in['guard_enabled'] ) ? 0 : 1;
		$out['allow_failure_release'] = empty( $in['allow_failure_release'] ) ? 0 : 1;
		$time                         = isset( $in['run_time'] ) ? (string) $in['run_time'] : $d['run_time'];
		$out['run_time']              = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : $d['run_time'];
		foreach ( array( 'batch_size' => array( 1, 200 ), 'match_window_days' => array( 1, 60 ), 'lookahead_days' => array( 0, 60 ), 'failure_grace_days' => array( 0, 90 ), 'scan_pages' => array( 1, 100 ), 'request_delay_ms' => array( 0, 2000 ), 'log_retention_days' => array( 7, 3650 ) ) as $k => $r ) {
			$v        = isset( $in[ $k ] ) ? (int) $in[ $k ] : (int) $d[ $k ];
			$out[ $k ] = max( $r[0], min( $r[1], $v ) );
		}
		$out['amount_tolerance'] = isset( $in['amount_tolerance'] ) ? max( 0, min( 5, (float) $in['amount_tolerance'] ) ) : $d['amount_tolerance'];
		foreach ( array( 'method_labels', 'ambiguous_labels' ) as $k ) {
			$list      = isset( $in[ $k ] ) ? preg_split( '/[\r\n,]+/', (string) $in[ $k ] ) : $d[ $k ];
			$out[ $k ] = array_values( array_unique( array_filter( array_map( function ( $v ) {
				return strtolower( trim( sanitize_text_field( $v ) ) );
			}, (array) $list ) ) ) );
		}
		update_option( self::OPTION, $out, false );
		return self::get();
	}
}
