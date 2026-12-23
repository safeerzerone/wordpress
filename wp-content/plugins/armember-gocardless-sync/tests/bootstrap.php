<?php
/**
 * WordPress-free test bootstrap. Run:  php tests/run-tests.php
 * The pure core (reconciler, policy, status) and the GoCardless client/directory run against in-memory fakes.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

// Minimal WordPress stubs used by Gc_Directory's cache.
$GLOBALS['__transients'] = array();
function get_transient( $k ) {
	return isset( $GLOBALS['__transients'][ $k ] ) ? $GLOBALS['__transients'][ $k ] : false;
}
function delete_transient( $k ) {
	unset( $GLOBALS['__transients'][ $k ] );
	return true;
}
function set_transient( $k, $v, $t = 0 ) {
	$GLOBALS['__transients'][ $k ] = $v;
	return true;
}

$root = dirname( __DIR__ ) . '/includes/';
require_once $root . 'core/interfaces.php';
require_once $root . 'core/class-gc-status.php';
require_once $root . 'core/class-policy.php';
require_once $root . 'core/class-reconciler.php';
require_once $root . 'class-wp-store.php';   // Logger lives here; nothing WordPress runs on load.
require_once $root . 'class-http.php';
require_once $root . 'class-gc-client.php';
require_once $root . 'class-gc-directory.php';

use ARMGCS\Arm;
use ARMGCS\Gc_Source;
use ARMGCS\Store;
use ARMGCS\Http;

final class Mem_Store implements Store {
	public $payments = array();
	public $history  = array();
	public $audit    = array();
	public $members  = array();
	public $owners   = array();
	public function payment( $id ) {
		return isset( $this->payments[ $id ] ) ? $this->payments[ $id ] : null;
	}
	public function save_payment( array $row ) {
		$this->payments[ $row['gc_payment_id'] ] = $row;
	}
	public function add_history( $id, $prev, $new, $source, $exec ) {
		$this->history[] = array( $id, $prev, $new, $source );
	}
	public function add_audit( array $e ) {
		$this->audit[] = $e;
	}
	public function member_state( $u, $p ) {
		return isset( $this->members[ $u . ':' . $p ] ) ? $this->members[ $u . ':' . $p ] : null;
	}
	public function save_member_state( array $s ) {
		$this->members[ $s['user_id'] . ':' . $s['plan_id'] ] = $s;
	}
	public function other_owner( $cid, $uid ) {
		return isset( $this->owners[ $cid ] ) && (int) $this->owners[ $cid ] !== (int) $uid ? (int) $this->owners[ $cid ] : 0;
	}
}

/** Emulates the parts of ARMember the reconciler depends on, and records every write. */
final class Fake_Arm implements Arm {
	public $plan;
	public $logs        = array();
	public $next_log    = 100;
	public $calls       = array();
	public $synth       = array();
	public $renew_error = '';
	public $restore     = array( 'ok' => true, 'restored' => true, 'why' => '', 'error' => '' );
	public function plan_state( $u, $p ) {
		return $this->plan;
	}
	public function synthetic_failed( $u, $p ) {
		return $this->synth;
	}
	public function log_by_transaction( $t ) {
		foreach ( $this->logs as $id => $l ) {
			if ( isset( $l['arm_transaction_id'] ) && $l['arm_transaction_id'] === $t ) {
				return array( 'id' => $id, 'status' => $l['arm_transaction_status'] );
			}
		}
		return null;
	}
	public function log_by_order( $o, $u ) {
		foreach ( $this->logs as $id => $l ) {
			if ( isset( $l['arm_transaction_id'] ) && (string) $l['arm_transaction_id'] === (string) $o && 'woocommerce' === $l['arm_payment_gateway'] ) {
				return array( 'id' => $id, 'status' => $l['arm_transaction_status'] );
			}
		}
		return null;
	}
	public function insert_log( array $d ) {
		$id                = $this->next_log++;
		$this->logs[ $id ] = $d;
		$this->calls[]     = array( 'insert', $id, $d['arm_transaction_status'] );
		return $id;
	}
	public function update_log( $id, array $f ) {
		unset( $f['__extra_note'], $f['__gc'] );
		$this->logs[ $id ] = array_merge( isset( $this->logs[ $id ] ) ? $this->logs[ $id ] : array(), $f );
		$this->calls[]     = array( 'update', $id, isset( $f['arm_transaction_status'] ) ? $f['arm_transaction_status'] : '' );
		return true;
	}
	public function renew( $u, $p, $preserve ) {
		$this->calls[] = array( 'renew', $preserve );
		if ( '' !== $this->renew_error ) {
			return array( 'ok' => false, 'error' => $this->renew_error, 'changed' => false );
		}
		$was                       = $this->plan['suspended'];
		$this->plan['completed']  += 1;
		$this->plan['next_due']   += 30 * 86400;
		$this->plan['suspended']   = $preserve && $was;
		return array( 'ok' => true, 'error' => '', 'changed' => true );
	}
	public function restore_after_recovery( $u, $p ) {
		$this->calls[] = array( 'restore' );
		if ( ! empty( $this->restore['restored'] ) ) {
			$this->plan['suspended'] = false;
		}
		return $this->restore;
	}
	public function count( $type ) {
		return count( array_filter( $this->calls, function ( $c ) use ( $type ) {
			return $c[0] === $type;
		} ) );
	}
}

final class Fake_Gc implements Gc_Source {
	public $customer;
	public $arr;
	public $reason = 'AUTHORISATION_DISABLED: Direct debit disabled';
	public function __construct() {
		$this->customer = array( 'status' => 'ok', 'customer_id' => 'CU1', 'via' => 'user_meta', 'candidates' => array(), 'error_type' => '', 'message' => '' );
		$this->arr      = array( 'ok' => true, 'error_type' => '', 'message' => '', 'mandates' => array( array( 'id' => 'MD1', 'status' => 'active', 'scheme' => 'bacs' ) ), 'subscriptions' => array( array( 'id' => 'SB1', 'status' => 'active', 'mandate' => 'MD1' ) ), 'payments' => array() );
	}
	public function resolve_customer( array $h ) {
		return $this->customer;
	}
	public function arrangement( $c ) {
		return $this->arr;
	}
	public function failure_reason( $p ) {
		return $this->reason;
	}
}

/** Fake HTTP: routes by URL substring (longest wins); each route may be a list consumed in order. */
final class Fake_Http implements Http {
	public $calls  = array();
	public $routes = array();
	public function route( $needle, $resp ) {
		$this->routes[ $needle ] = $resp;
	}
	public function get( $url, array $headers = array() ) {
		$this->calls[] = $url;
		$best          = null;
		foreach ( $this->routes as $n => $r ) {
			if ( false !== strpos( $url, $n ) && ( null === $best || strlen( $n ) > strlen( $best ) ) ) {
				$best = $n;
			}
		}
		if ( null === $best ) {
			return array( 'code' => 404, 'body' => null, 'retry_after' => 0, 'error' => '' );
		}
		$r = $this->routes[ $best ];
		if ( isset( $r[0] ) && is_array( $r[0] ) && isset( $r[0]['code'] ) ) { // A sequence of responses.
			$next = array_shift( $this->routes[ $best ] );
			if ( ! $this->routes[ $best ] ) {
				$this->routes[ $best ] = array( $next );
			}
			return $next + array( 'retry_after' => 0, 'error' => '', 'body' => null );
		}
		return $r + array( 'retry_after' => 0, 'error' => '', 'body' => null );
	}
}
