<?php
/**
 * Read-only assessment: facts + adapter (+ optional gateway lookup) → fields, readiness, proposals.
 *
 * Pure with respect to WordPress storage: it never writes to ARMember, WooCommerce or the database.
 * Every step is reported through the $log callable(step, status, description, ref, error).
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Assessor {

	/**
	 * @param array           $facts   Collector facts.
	 * @param Gateway_Adapter $adapter Adapter.
	 * @param array           $opts    lookup(bool), http(Http), secrets(Secrets), log(callable).
	 * @return array Assessment.
	 */
	public function assess( array $facts, Gateway_Adapter $adapter, array $opts = array() ) {
		$log = isset( $opts['log'] ) && is_callable( $opts['log'] ) ? $opts['log'] : function () {};
		$log( 'Member and membership information loaded', Status::STEP_COMPLETED, 'User #' . $facts['user']['id'] . ', plan #' . $facts['plan_id'] . ' (' . $facts['plan_name'] . ').', (string) $facts['user']['id'] );
		$log( 'Existing ARMember payment metadata inspected', Status::STEP_COMPLETED, 'arm_user_plan_' . $facts['plan_id'] . ' ' . ( ! empty( $facts['has_plan_meta'] ) ? 'present' : 'MISSING' ) . '.' );
		$log( 'Existing payment history inspected', Status::STEP_COMPLETED, (int) $facts['pay']['count'] . ' payment log row(s).' );
		$log( 'Gateway identified', Status::STEP_COMPLETED, $adapter->label() . ' (ARMember gateway "' . ( isset( $facts['audit']['gateway'] ) ? $facts['audit']['gateway'] : '' ) . '").', $adapter->id() );

		$registry = $adapter->fields( $facts );
		$found    = $adapter->discover( $facts );
		$log( 'Local information discovery', Status::STEP_COMPLETED, count( $found ) . ' field(s) have at least one stored value.' );

		// ---- Payment type: only recurring plans are ever looked up or synchronised -----------------
		$ptype = self::payment_type( $facts );
		if ( 'recurring' !== $ptype['type'] ) {
			$opts['lookup'] = false;
			$log( 'Payment type identified', Status::STEP_COMPLETED, $ptype['label'] . ' – ' . $ptype['reason'] );
			$log( 'Gateway lookup', Status::STEP_SKIPPED, 'Skipped: only recurring membership plans are synchronised with a payment gateway.' );
		} else {
			$log( 'Payment type identified', Status::STEP_COMPLETED, $ptype['label'] . ' – ' . $ptype['reason'] );
		}

		// ---- Optional read-only gateway lookup -------------------------------------------------
		$gateway = Gateway_Adapter::empty_lookup();
		if ( ! empty( $opts['lookup'] ) && isset( $opts['http'], $opts['secrets'] ) && $adapter->id() !== 'unsupported' ) {
			$log( 'Gateway lookup', Status::STEP_PROCESSING, 'Read-only requests to the gateway.' );
			try {
				$gateway = $adapter->lookup( $facts, $found, $opts['http'], $opts['secrets'] );
			} catch ( \Throwable $e ) {
				$gateway['attempted'] = true;
				$gateway['error']     = Logger::redact( $e->getMessage() );
			}
			foreach ( $gateway['steps'] as $s ) {
				$log( $s['step'], $s['status'], $s['desc'], $s['ref'], $s['error'] );
			}
		} else {
			$log( 'Gateway lookup', Status::STEP_SKIPPED, 'Not requested for this assessment (local data only).' );
		}

		// ---- Duplicate guard: ids the GATEWAY returned must not already belong to another existing member -----
		if ( ! empty( $opts['shared_lookup'] ) && is_callable( $opts['shared_lookup'] ) && ! empty( $gateway['objects'] ) ) {
			$ids = array();
			foreach ( array( 'wc_stripe_customer_id', 'stripe_customer_id', 'stripe_subscription_id', 'paypal_profile_id' ) as $k ) {
				if ( ! empty( $gateway['objects'][ $k ] ) ) {
					$ids[] = (string) $gateway['objects'][ $k ];
				}
			}
			$extra = $ids ? call_user_func( $opts['shared_lookup'], $ids ) : array();
			foreach ( (array) $extra as $val => $users ) {
				$cur                          = isset( $facts['shared_refs'][ $val ] ) ? $facts['shared_refs'][ $val ] : array();
				$facts['shared_refs'][ $val ] = array_values( array_unique( array_merge( $cur, (array) $users ) ) );
			}
		}

		// ---- Field evaluation ------------------------------------------------------------------
		$fields = array();
		foreach ( $registry as $f ) {
			$fields[ $f['key'] ] = $this->evaluate_field( $f, isset( $found[ $f['key'] ] ) ? $found[ $f['key'] ] : array(), $gateway, $facts );
		}
		$log( 'Required fields validated', Status::STEP_COMPLETED, 'Field registry evaluated.' );

		$gw  = $this->gateway_readiness( $adapter, $fields, $gateway, $facts );
		$log( 'Gateway readiness determined', 'gw_verified' === $gw['status'] || 'gw_found' === $gw['status'] ? Status::STEP_COMPLETED : Status::STEP_WARNING, $gw['label'] . ': ' . $gw['explain'] );

		$props = $this->proposals( $adapter, $fields, $gateway, $gw, $facts );
		$arm   = $this->arm_readiness( $adapter, $registry, $fields, $gateway, $gw, $props, $facts );
		$log( 'ARMember renewal readiness determined', Status::ARM_VERIFIED === $arm['status'] || Status::ARM_COMPLETE === $arm['status'] ? Status::STEP_COMPLETED : Status::STEP_WARNING, $arm['label'] . ': ' . $arm['explain'] );

		$overall = $this->overall( $adapter, $gw, $arm, $props );
		if ( 'recurring' !== $ptype['type'] ) {
			$one   = 'one_time' === $ptype['type'];
			$gw    = array( 'status' => Status::GW_NA, 'label' => 'Not applicable', 'explain' => $ptype['reason'] );
			$arm   = array( 'status' => Status::ARM_NA, 'label' => 'Not applicable', 'explain' => $ptype['reason'], 'checks' => array() );
			$props = array();
			$overall = $one
				? array( 'status' => Status::OV_NOT_APPLICABLE, 'label' => Status::label( 'overall', Status::OV_NOT_APPLICABLE ), 'action' => $ptype['reason'] . ' Nothing to synchronise with a payment gateway.' )
				: array( 'status' => Status::OV_REVIEW, 'label' => Status::label( 'overall', Status::OV_REVIEW ), 'action' => $ptype['reason'] );
			foreach ( $fields as $k => $f ) {
				$fields[ $k ]['actions'] = array( 'view' );
				if ( ! in_array( $f['store'], array( 'wordpress', 'armember' ), true ) || ! empty( $f['verify'] ) ) {
					$fields[ $k ]['required'] = false;
				}
			}
		}
		$log( 'Assessment completed', Status::STEP_COMPLETED, $overall['label'] . ' – ' . $overall['action'] );

		$missing = array();
		foreach ( $fields as $f ) {
			if ( $f['required'] && in_array( $f['status'], array( Status::F_MISSING, Status::F_INVALID ), true ) ) {
				$missing[] = $f['label'] . ( Status::F_INVALID === $f['status'] ? ' (invalid)' : '' );
			}
		}

		return array(
			'payment_type' => $ptype,
			'model'      => $adapter->id(),
			'model_label' => $adapter->label(),
			'fields'     => $fields,
			'gateway'    => $gw,
			'arm'        => $arm,
			'overall'    => $overall,
			'proposals'  => $props,
			'missing'    => 'recurring' === $ptype['type'] ? $missing : array(),
			'candidates' => $gateway['candidates'],
			'objects'    => $gateway['objects'], // Verified gateway identifiers only (used to read payment history).
			'lookup'     => array( 'attempted' => $gateway['attempted'], 'error' => $gateway['error'], 'sub_status' => $gateway['sub_status'], 'sub_detail' => $gateway['sub_detail'], 'ownership' => $gateway['ownership'], 'ownership_note' => $gateway['ownership_note'], 'transactions' => isset( $gateway['transactions'] ) ? $gateway['transactions'] : array(), 'matched_gateway' => isset( $gateway['matched_gateway'] ) ? $gateway['matched_gateway'] : '' ),
			'assessed_at' => time(),
		);
	}

	/**
	 * Recurring vs one-time, from the plan DEFINITION (authoritative), not from member meta.
	 *
	 * @return array { type: recurring|one_time|undetermined, label, reason }
	 */
	public static function payment_type( array $facts ) {
		$kind = isset( $facts['plan_kind'] ) ? $facts['plan_kind'] : 'unknown';
		$mode = isset( $facts['meta']['mode'] ) ? (string) $facts['meta']['mode'] : '';
		$rec_mode = in_array( $mode, array( 'auto_debit_subscription', 'manual_subscription' ), true );
		if ( 'recurring' === $kind ) {
			return array( 'type' => 'recurring', 'label' => 'Recurring', 'reason' => 'The plan is defined as a recurring subscription.' );
		}
		if ( in_array( $kind, array( 'one_time', 'lifetime', 'free' ), true ) ) {
			$names = array( 'one_time' => 'one-time (finite) payment', 'lifetime' => 'lifetime (single payment)', 'free' => 'free' );
			return array(
				'type'   => 'one_time',
				'label'  => 'One-time payment',
				'reason' => 'The plan is a ' . $names[ $kind ] . ' plan' . ( $rec_mode ? ' (member meta shows a recurring payment mode, which is inconsistent and ignored)' : '' ) . '.',
			);
		}
		return array( 'type' => 'undetermined', 'label' => 'Undetermined', 'reason' => 'The plan definition was not found, so recurring vs one-time cannot be determined. Manual review required.' );
	}

	// =========================================================================================
	// Fields
	// =========================================================================================

	private function evaluate_field( array $f, array $entries, array $gateway, array $facts ) {
		$key      = $f['key'];
		$distinct = array();
		$sources  = array();
		foreach ( $entries as $e ) {
			$distinct[ $e['value'] ] = true;
			$sources[]               = $e['source'];
		}
		$values  = array_keys( $distinct );
		$current = 1 === count( $values ) ? $values[0] : '';
		$status  = Status::F_MISSING;
		$note    = '';
		$gwv     = isset( $gateway['objects'][ $key ] ) ? $gateway['objects'][ $key ] : '';
		$actions = array();

		if ( ! $values ) {
			$status = $f['required'] ? Status::F_MISSING : Status::F_OPTIONAL;
		} elseif ( count( $values ) > 1 ) {
			$status = Status::F_CONFLICT;
			$note   = 'Conflicting values: ' . implode( ', ', $values ) . '.';
		} elseif ( '' !== $f['format'] && ! preg_match( $f['format'], $current ) ) {
			$status = Status::F_INVALID;
			$note   = 'Does not match the expected format' . ( '' !== $f['format_hint'] ? ' (' . $f['format_hint'] . ')' : '' ) . '.';
		} elseif ( isset( $gateway['invalid'][ $key ] ) ) {
			$status = Status::F_INVALID;
			$note   = $gateway['invalid'][ $key ];
		} elseif ( $f['verify'] ) {
			if ( '' !== $gwv && $gwv === $current ) {
				$status = Status::F_VERIFIED;
				$note   = 'Confirmed by the gateway.';
			} elseif ( '' !== $gwv && $gwv !== $current ) {
				$status = Status::F_CONFLICT;
				$note   = 'Gateway reports ' . $gwv . '.';
			} else {
				$status = Status::F_FOUND;
				$note   = $gateway['attempted'] ? 'Not confirmed by the gateway.' : 'Not yet verified with the gateway.';
			}
		} else {
			$status = Status::F_VERIFIED; // Local value, format valid.
			$note   = 'Valid local value.';
		}

		// Shared reference across members (duplicate gateway references).
		if ( $values && isset( $facts['shared_refs'][ $current ] ) && 1 === count( $values ) ) {
			$status = Status::F_CONFLICT;
			$note   = trim( $note . ' Also referenced by member(s) #' . implode( ', #', array_map( 'intval', $facts['shared_refs'][ $current ] ) ) . '.' );
		}

		// Missing but the gateway offers a verified value or candidates.
		$proposed = '';
		if ( ! $values && '' !== $gwv ) {
			$proposed = $gwv;
			$note     = 'Retrieved from the gateway; not stored yet.';
			if ( isset( $facts['shared_refs'][ $gwv ] ) ) {
				$proposed = '';
				$status   = Status::F_CONFLICT;
				$note     = 'Already referenced by existing member(s) #' . implode( ', #', array_map( 'intval', $facts['shared_refs'][ $gwv ] ) ) . '; not linked again (no duplicates).';
			} elseif ( 'gateway' === $f['store'] && 'verified' === $gateway['ownership'] ) {
				// Held only by the gateway (ARMember never stores it): found in the gateway = satisfied, not "missing".
				$proposed = '';
				$status   = Status::F_VERIFIED;
				$note     = 'Confirmed in the gateway (ARMember does not store this value).';
			}
		}
		$cands = array();
		foreach ( $gateway['candidates'] as $c ) {
			if ( $c['key'] === $key ) {
				$cands[] = $c;
			}
		}
		if ( ! $values && $cands ) {
			$status = Status::F_AMBIGUOUS;
			$note   = count( $cands ) . ' candidate(s); ownership must be confirmed by an administrator.';
		}

		if ( in_array( $status, array( Status::F_MISSING, Status::F_OPTIONAL ), true ) && '' === $note && ! empty( $gateway['attempted'] ) && ! empty( $gateway['field_notes'][ $key ] ) ) {
			$note = $gateway['field_notes'][ $key ];
		}

		// Actions (only what is safe/technically supported).
		if ( $f['retrievable'] && ( ! $values || Status::F_FOUND === $status ) ) {
			$actions[] = 'retrieve';
		}
		if ( $f['verify'] && $values && Status::F_VERIFIED !== $status ) {
			$actions[] = 'verify';
		}
		if ( $f['editable'] && ( Status::F_MISSING === $status || Status::F_INVALID === $status || Status::F_CONFLICT === $status || Status::F_AMBIGUOUS === $status ) ) {
			$actions[] = 'enter';
		}
		$actions[] = 'view';

		return array_merge(
			$f,
			array(
				'values'   => $values,
				'current'  => $current,
				'sources'  => array_values( array_unique( $sources ) ),
				'status'   => $status,
				'note'     => $note,
				'proposed' => $proposed,
				'cands'    => $cands,
				'actions'  => $actions,
			)
		);
	}

	// =========================================================================================
	// Gateway readiness
	// =========================================================================================

	private function gateway_readiness( Gateway_Adapter $adapter, array $fields, array $gateway, array $facts ) {
		$mk = function ( $status, $explain ) {
			return array( 'status' => $status, 'label' => Status::label( 'gateway', $status ), 'explain' => $explain );
		};
		if ( 'unsupported' === $adapter->id() ) {
			$g = isset( $facts['audit']['gateway'] ) ? $facts['audit']['gateway'] : '';
			return $mk( Status::GW_UNSUPPORTED, 'No verified integration exists for gateway "' . ( '' === $g ? 'none' : $g ) . '". Handle manually.' );
		}
		$gw_fields = array();
		foreach ( $fields as $f ) {
			if ( in_array( $f['store'], array( 'gateway', 'woocommerce' ), true ) || ( in_array( $f['store'], array( 'armember', 'paylog' ), true ) && $f['verify'] ) ) {
				$gw_fields[ $f['key'] ] = $f;
			}
		}
		foreach ( $gw_fields as $f ) {
			if ( Status::F_INVALID === $f['status'] ) {
				return $mk( Status::GW_INVALID, $f['label'] . ': ' . $f['note'] );
			}
		}
		if ( $gateway['attempted'] && '' !== $gateway['error'] ) {
			return $mk( Status::GW_API_ERROR, $gateway['error'] );
		}
		if ( 'mismatch' === $gateway['ownership'] ) {
			return $mk( Status::GW_INVALID, 'Ownership check failed: ' . $gateway['ownership_note'] );
		}
		foreach ( $gw_fields as $f ) {
			if ( Status::F_CONFLICT === $f['status'] ) {
				return $mk( Status::GW_MULTIPLE, $f['label'] . ': ' . $f['note'] );
			}
		}
		foreach ( $gw_fields as $f ) {
			if ( Status::F_AMBIGUOUS === $f['status'] ) {
				return $mk( count( $f['cands'] ) > 1 ? Status::GW_MULTIPLE : Status::GW_OWNERSHIP, $f['label'] . ': ' . $f['note'] );
			}
		}
		if ( $gateway['attempted'] && 'unverified' === $gateway['ownership'] && ! empty( $gateway['objects'] ) ) {
			return $mk( Status::GW_OWNERSHIP, '' !== $gateway['ownership_note'] ? $gateway['ownership_note'] : 'Ownership of the gateway record is not proven.' );
		}
		$missing_required = array();
		foreach ( $gw_fields as $f ) {
			// A locally missing value that the gateway returned (and ownership allows) counts as obtained.
			if ( $f['required'] && Status::F_MISSING === $f['status'] && ( '' === $f['proposed'] || 'verified' !== $gateway['ownership'] ) ) {
				$missing_required[] = $f;
			}
		}
		if ( $missing_required ) {
			$names      = implode( ', ', wp_list_pluck_compat( $missing_required, 'label' ) );
			$retrieve   = false;
			$editable   = false;
			foreach ( $missing_required as $f ) {
				$retrieve = $retrieve || ! empty( $f['proposed'] ) || ( $f['retrievable'] && ! $gateway['attempted'] );
				$editable = $editable || $f['editable'];
			}
			if ( $retrieve && ! $gateway['attempted'] ) {
				return $mk( Status::GW_LOOKUP, 'Missing: ' . $names . '. Run "Retrieve Gateway Information" to look it up.' );
			}
			if ( $editable ) {
				return $mk( Status::GW_MANUAL, 'Missing: ' . $names . '. Not obtainable automatically – an administrator must supply it.' );
			}
			return $mk( Status::GW_MISSING, 'Missing: ' . $names . '. It cannot be entered here (created by the gateway plugin itself).' );
		}
		if ( ! $gateway['attempted'] ) {
			return $mk( Status::GW_FOUND, 'Required gateway information exists locally but was not verified with the gateway.' );
		}
		if ( 'inactive' === $gateway['sub_status'] ) {
			return $mk( Status::GW_INACTIVE, $gateway['sub_detail'] );
		}
		if ( 'verified' !== $gateway['ownership'] ) {
			return $mk( Status::GW_OWNERSHIP, '' !== $gateway['ownership_note'] ? $gateway['ownership_note'] : 'Ownership of the gateway record is not proven.' );
		}
		foreach ( $gw_fields as $f ) {
			if ( $f['required'] && Status::F_VERIFIED !== $f['status'] && '' === $f['proposed'] ) {
				return $mk( Status::GW_FOUND, $f['label'] . ' is present but not confirmed by the gateway.' );
			}
		}
		return $mk( Status::GW_VERIFIED, 'Gateway records exist, belong to this member and are active.' );
	}

	// =========================================================================================
	// Mapping proposals (what Sync would write to ARMember)
	// =========================================================================================

	private function proposals( Gateway_Adapter $adapter, array $fields, array $gateway, array $gw, array $facts ) {
		$out = array();
		if ( ! $adapter->supports_sync() || Status::GW_VERIFIED !== $gw['status'] ) {
			return $out;
		}
		foreach ( $fields as $f ) {
			if ( empty( $f['arm_paths'] ) || ! isset( $gateway['objects'][ $f['key'] ] ) ) {
				continue;
			}
			$verified = $gateway['objects'][ $f['key'] ];
			foreach ( $f['arm_paths'] as $path ) {
				$current = Gateway_Adapter::raw_value( $facts, $path );
				if ( $current === $verified ) {
					continue;
				}
				if ( '' !== $current ) {
					continue; // Never overwrite; a differing value is reported as a conflict field instead.
				}
				$out[] = array(
					'field'    => $f['key'],
					'label'    => $f['label'],
					'path'     => $path,
					'location' => 'usermeta arm_user_plan_' . $facts['plan_id'] . ' → ' . implode( ' → ', $path ),
					'current'  => $current,
					'proposed' => $verified,
					'reason'   => 'ARMember resolves webhook renewals by searching the member\'s arm_user_plan_{id} meta (and payment log token) for this id; it is not stored there yet.',
				);
			}
		}
		$repair = $this->gateway_repair( $adapter, $facts );
		if ( $repair ) {
			$out[] = $repair;
		}
		return $out;
	}

	/**
	 * Bank Direct Debit or PayPal member whose ARMember gateway is only the "manual" / empty placeholder (import or
	 * admin assignment) while the profile names the method: Sync sets arm_user_gateway. Reached only once the gateway
	 * lookup is verified. A real gateway value is never replaced.
	 */
	private function gateway_repair( Gateway_Adapter $adapter, array $facts ) {
		$targets = array( 'woo_stripe' => 'woocommerce', 'paypal_native' => 'paypal' );
		$current = Gateway_Adapter::raw_value( $facts, array( 'arm_user_gateway' ) );
		$mode    = isset( $facts['meta']['mode'] ) ? $facts['meta']['mode'] : '';
		$exp     = $adapter->arm_expectations( $facts );
		if ( ! isset( $targets[ $adapter->id() ] ) || empty( $facts['audit']['from_profile'] ) || empty( $facts['has_plan_meta'] )
			|| ! in_array( strtolower( $current ), array( '', 'manual' ), true )
			|| ! in_array( $mode, explode( '|', $exp['mode'] ), true ) ) {
			return null;
		}
		return array(
			'field'    => 'arm_gateway',
			'label'    => 'ARMember gateway (arm_user_gateway)',
			'path'     => array( 'arm_user_gateway' ),
			'location' => 'usermeta arm_user_plan_' . $facts['plan_id'] . ' → arm_user_gateway',
			'current'  => $current,
			'proposed' => $targets[ $adapter->id() ],
			'reason'   => 'The payment gateway records are verified, but ARMember only holds a placeholder gateway.',
		);
	}

	// =========================================================================================
	// ARMember renewal readiness
	// =========================================================================================

	private function arm_readiness( Gateway_Adapter $adapter, array $registry, array $fields, array $gateway, array $gw, array $props, array $facts ) {
		$mk = function ( $status, $explain, array $checks = array() ) {
			return array( 'status' => $status, 'label' => Status::label( 'arm', $status ), 'explain' => $explain, 'checks' => $checks );
		};
		$exp    = $adapter->arm_expectations( $facts );
		$checks = array();
		if ( 'unsupported' === $adapter->id() ) {
			return $mk( Status::ARM_MANUAL, 'Unsupported payment model.' );
		}
		if ( 'recurring' !== $facts['plan_kind'] && empty( $facts['audit']['is_recurring'] ) ) {
			return $mk( Status::ARM_MANUAL, 'The plan is not recurring (' . $facts['plan_kind'] . '); no recurring payment configuration is expected.' );
		}
		if ( 'gocardless' === $adapter->id() ) {
			return $mk( Status::ARM_MANUAL, 'This audit only reports on GoCardless members and never syncs them. Use ARMember → GoCardless Sync to record their payments; the ARMember gateway does not need changing here.' );
		}
		$add = function ( $label, $ok, $detail ) use ( &$checks ) {
			$checks[] = array( 'label' => $label, 'status' => $ok ? 'ok' : 'fail', 'detail' => $detail );
			return $ok;
		};
		$add( 'ARMember plan meta exists', ! empty( $facts['has_plan_meta'] ), 'arm_user_plan_' . $facts['plan_id'] );
		$gw_ok = isset( $fields['arm_gateway'] ) && Status::F_VERIFIED === $fields['arm_gateway']['status'];
		$repair = in_array( 'arm_gateway', wp_list_pluck_compat( $props, 'field' ), true );
		$found  = isset( $facts['meta']['gateway'] ) ? $facts['meta']['gateway'] : '';
		$add( 'Gateway identifier', $gw_ok || $repair, $gw_ok ? 'arm_user_gateway is correct for this model.' : ( $repair ? 'ARMember holds "' . $found . '"; Sync will correct it.' : 'Expected ' . $exp['label'] . '; found "' . $found . '". Not changed automatically.' ) );
		$gw_ok = $gw_ok || $repair;
		$mode_ok = isset( $fields['arm_payment_mode'] ) && Status::F_VERIFIED === $fields['arm_payment_mode']['status'];
		$add( 'Payment mode', $mode_ok, $mode_ok ? 'arm_payment_mode is correct for this model.' : 'Expected ' . $exp['mode'] . '; found "' . ( isset( $facts['meta']['mode'] ) ? $facts['meta']['mode'] : '' ) . '". Never changed to satisfy this check.' );
		$nd_ok = isset( $fields['arm_next_due'] ) && Status::F_VERIFIED === $fields['arm_next_due']['status'];
		$add( 'Next payment due date', $nd_ok, $nd_ok ? 'Present.' : 'arm_next_due_payment is empty/invalid.' );
		$add( 'Payment history', ! empty( $facts['pay']['count'] ), (int) $facts['pay']['count'] . ' payment log row(s).' );
		if ( ! empty( $facts['meta']['cancelled'] ) ) {
			$add( 'Plan not cancelled in ARMember', false, 'arm_cencelled_plan is set.' );
		}

		$block = function ( $status, $explain ) use ( $mk, &$checks ) {
			return $mk( $status, $explain, $checks );
		};
		if ( ! $gw_ok || ! $mode_ok ) {
			$wrong = array();
			if ( ! $gw_ok ) {
				$wrong[] = 'ARMember gateway is "' . $found . '" (expected ' . implode( ' or ', $exp['gateway_keys'] ) . ')';
			}
			if ( ! $mode_ok ) {
				$wrong[] = 'ARMember payment mode is "' . ( isset( $facts['meta']['mode'] ) ? $facts['meta']['mode'] : '' ) . '" (expected ' . str_replace( '|', ' or ', $exp['mode'] ) . ')';
			}
			return $block( Status::ARM_INCORRECT, implode( '; ', $wrong ) . '. Sync cannot correct this – manual review.' );
		}
		if ( empty( $facts['has_plan_meta'] ) || ! $nd_ok ) {
			return $block( Status::ARM_MISSING, 'Required ARMember data is missing (plan meta or next due date).' );
		}
		if ( $props ) {
			return $block( Status::ARM_MAPPING, count( $props ) . ' ARMember reference(s) must be stored before renewals can be matched.' );
		}
		if ( ! $adapter->supports_sync() ) {
			$r = $adapter->renewal_check( $facts, $gateway, $fields );
			foreach ( $r['checks'] as $c ) {
				$checks[] = $c;
			}
			return $block( 'verified' === $r['status'] ? Status::ARM_VERIFIED : Status::ARM_NOT_VERIFIED, $r['detail'] );
		}
		if ( Status::GW_VERIFIED !== $gw['status'] ) {
			return $block( Status::ARM_COMPLETE, 'ARMember data looks complete, but the gateway side is not verified, so renewal readiness cannot be concluded.' );
		}
		$r = $adapter->renewal_check( $facts, $gateway, $fields );
		foreach ( $r['checks'] as $c ) {
			$checks[] = $c;
		}
		return $block( 'verified' === $r['status'] ? Status::ARM_VERIFIED : ( 'manual' === $r['status'] ? Status::ARM_MANUAL : Status::ARM_NOT_VERIFIED ), $r['detail'] );
	}

	// =========================================================================================
	// Overall
	// =========================================================================================

	private function overall( Gateway_Adapter $adapter, array $gw, array $arm, array $props ) {
		$mk = function ( $status, $action ) {
			return array( 'status' => $status, 'label' => Status::label( 'overall', $status ), 'action' => $action );
		};
		switch ( $gw['status'] ) {
			case Status::GW_UNSUPPORTED:
				return $mk( Status::OV_REVIEW, 'Unsupported payment model – review and handle manually.' );
			case Status::GW_API_ERROR:
				return $mk( Status::OV_GW_FAILED, 'Gateway request failed: ' . $gw['explain'] . ' Retry later or check credentials.' );
			case Status::GW_INVALID:
			case Status::GW_INACTIVE:
				return $mk( Status::OV_GW_FAILED, $gw['explain'] );
			case Status::GW_MULTIPLE:
			case Status::GW_OWNERSHIP:
				return $mk( Status::OV_REVIEW, $gw['explain'] );
			case Status::GW_LOOKUP:
				return $mk( Status::OV_LOOKUP, $gw['explain'] );
			case Status::GW_MANUAL:
				return $mk( Status::OV_MANUAL, $gw['explain'] );
			case Status::GW_MISSING:
				return $mk( Status::OV_MISSING, $gw['explain'] );
			case Status::GW_FOUND:
				return $mk( Status::OV_LOOKUP, 'Verify the stored gateway information with the gateway (Retrieve Gateway Information).' );
		}
		// Gateway verified.
		switch ( $arm['status'] ) {
			case Status::ARM_INCORRECT:
			case Status::ARM_MANUAL:
				return $mk( Status::OV_REVIEW, $arm['explain'] );
			case Status::ARM_MISSING:
				return $mk( Status::OV_MISSING, $arm['explain'] );
			case Status::ARM_MAPPING:
				return $mk( Status::OV_READY, 'Safe to queue synchronisation: ' . count( $props ) . ' ARMember reference(s) will be stored.' );
			case Status::ARM_VERIFIED:
				return $mk( Status::OV_RENEWAL_OK, 'Nothing to do – ARMember can process future renewals for this member.' );
			default:
				return $mk( Status::OV_LINKED_UNVER, $arm['explain'] );
		}
	}
}

/** wp_list_pluck without requiring WordPress (keeps the assessor unit-testable). */
function wp_list_pluck_compat( array $rows, $key ) {
	$out = array();
	foreach ( $rows as $r ) {
		$out[] = $r[ $key ];
	}
	return $out;
}
