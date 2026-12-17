<?php
/**
 * GoCardless payment status handling.
 *
 * Payment statuses (GoCardless API): pending_customer_approval, pending_submission, submitted, confirmed,
 * paid_out, cancelled, customer_approval_denied, failed, charged_back. A payment that fails after it was
 * confirmed (late failure) comes back with status "failed"; the plugin therefore re-reads the status every run.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Gc_Status {

	const CLASS_SUCCESS = 'success';
	const CLASS_PENDING = 'pending';
	const CLASS_FAILED  = 'failed';
	const CLASS_CANCEL  = 'cancelled';
	const CLASS_DENIED  = 'denied';
	const CLASS_REVERSE = 'reversed';
	const CLASS_UNKNOWN = 'unknown';

	/** @return string One of the CLASS_* constants. */
	public static function classify( $raw ) {
		switch ( strtolower( trim( (string) $raw ) ) ) {
			case 'confirmed':
			case 'paid_out':
				return self::CLASS_SUCCESS;
			case 'pending_customer_approval':
			case 'pending_submission':
			case 'submitted':
				return self::CLASS_PENDING;
			case 'failed':
				return self::CLASS_FAILED;
			case 'cancelled':
				return self::CLASS_CANCEL;
			case 'customer_approval_denied':
				return self::CLASS_DENIED;
			case 'charged_back':
				return self::CLASS_REVERSE;
		}
		return self::CLASS_UNKNOWN;
	}

	/** ARMember payment-log status string for a class. Pending and unknown are never "success". */
	public static function to_arm( $class ) {
		switch ( $class ) {
			case self::CLASS_SUCCESS:
				return 'success';
			case self::CLASS_PENDING:
				return 'pending';
			case self::CLASS_CANCEL:
				return 'canceled';
			case self::CLASS_FAILED:
			case self::CLASS_DENIED:
			case self::CLASS_REVERSE:
				return 'failed';
		}
		return 'pending';
	}

	/** A confirmed, final payment failure (not pending, not unknown). */
	public static function is_failure( $class ) {
		return in_array( $class, array( self::CLASS_FAILED, self::CLASS_CANCEL, self::CLASS_DENIED, self::CLASS_REVERSE ), true );
	}

	/** Statuses that need no further daily monitoring on their own. */
	public static function is_final( $class ) {
		return self::CLASS_SUCCESS === $class || self::is_failure( $class );
	}

	/** Mandate statuses that allow future collections. */
	public static function mandate_usable( $status ) {
		return in_array( strtolower( (string) $status ), array( 'active', 'pending_customer_approval', 'pending_submission', 'submitted' ), true );
	}

	/** Subscription statuses that mean "a recurring schedule exists". */
	public static function subscription_live( $status ) {
		return in_array( strtolower( (string) $status ), array( 'active', 'pending_customer_approval', 'paused' ), true );
	}
}
