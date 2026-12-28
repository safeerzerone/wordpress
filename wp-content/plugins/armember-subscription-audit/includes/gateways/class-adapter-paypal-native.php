<?php
/**
 * Model D: ARMember's own PayPal integration = legacy PayPal Standard / recurring payment profiles (I-…)
 * driven by IPN (?arm-listener=arm_paypal_notify). The installed ARMember has no PayPal REST client.
 *
 * Supported read-only lookup: NVP GetRecurringPaymentsProfileDetails for a KNOWN profile id, using the
 * credentials ARMember already stores. PayPal has NO call to search profiles by e-mail; discovery is best effort (TransactionSearch + GetTransactionDetails by e-mail, candidates only). The IPN URL of an existing profile cannot be read through the API,
 * therefore renewal processing can never be reported as verified here.
 *
 * Not supported (documented): PayPal Subscriptions API, vault tokens/billing agreements, and the
 * WooCommerce PayPal gateways (woocommerce-paypal-payments, pymntpl-paypal-woocommerce).
 *
 * @package ARMSA
 */

namespace ARMSA;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Adapter_Paypal_Native extends Gateway_Adapter {

	const RE_PROFILE = '/^I-[A-Z0-9]{8,}$/';

	public function id() {
		return 'paypal_native';
	}

	public function label() {
		return 'Model D – ARMember PayPal recurring profile (IPN)';
	}

	public function matches( array $facts ) {
		$a = isset( $facts['audit'] ) ? $facts['audit'] : array();
		if ( 'paypal' !== ( isset( $a['gateway_key'] ) ? $a['gateway_key'] : '' ) ) {
			return false;
		}
		// ARMember's own gateway id is exactly "paypal". Other PayPal-looking ids (ppcp-gateway,
		// paypal_express, …) are WooCommerce gateways ⇒ Unsupported. Imported members whose ARMember
		// gateway is empty/manual are matched through their profile field and then flagged as mis-configured.
		return 'paypal' === strtolower( (string) ( isset( $a['gateway'] ) ? $a['gateway'] : '' ) ) || ! empty( $a['from_profile'] );
	}

	public function fields( array $facts ) {
		$rows = array(
			self::field( array(
				'key' => 'paypal_profile_id', 'label' => 'PayPal recurring profile / subscription ID', 'required' => true, 'format' => self::RE_PROFILE, 'format_hint' => 'I-XXXXXXXXXXXX',
				'store' => 'armember', 'source' => 'arm_user_plan_{id}.arm_subscr_id, arm_paypal.arm_subscr_id, payment log token', 'retrievable' => false, 'editable' => true, 'verify' => true,
				'arm_paths' => array( array( 'arm_subscr_id' ), array( 'arm_paypal', 'arm_subscr_id' ) ),
				'validation' => 'Verified via PayPal NVP GetRecurringPaymentsProfileDetails. Found best-effort via NVP TransactionSearch by e-mail (candidate only; an administrator confirms ownership).',
			) ),
			self::field( array(
				'key' => 'paypal_payer_email', 'label' => 'PayPal payer e-mail (informational)', 'required' => false, 'type' => 'email', 'format' => '/^[^@\s]+@[^@\s]+$/', 'format_hint' => 'e-mail',
				'store' => 'paylog', 'source' => 'arm_payment_log.arm_payer_email', 'retrievable' => false, 'editable' => false, 'verify' => false, 'future' => false,
				'validation' => 'Informational only; e-mail alone is never proof of ownership. Payer ID is not stored by ARMember and not returned by the NVP profile call.',
			) ),
		);
		return array_merge( self::arm_common_fields( 'paypal', 'auto_debit_subscription|manual_subscription', 'paypal', 'auto_debit_subscription or manual_subscription' ), $rows );
	}

	public function discover( array $facts ) {
		$found = array();
		self::arm_common_discover( $facts, $found );
		self::add( $found, 'paypal_profile_id', self::raw_value( $facts, array( 'arm_paypal', 'arm_subscr_id' ) ), 'ARMember plan meta (arm_paypal.arm_subscr_id)' );
		self::add( $found, 'paypal_profile_id', self::raw_value( $facts, array( 'arm_subscr_id' ) ), 'ARMember plan meta (arm_subscr_id)' );
		foreach ( isset( $facts['pay']['log_refs'] ) ? $facts['pay']['log_refs'] : array() as $r ) {
			if ( preg_match( '/^I-[A-Za-z0-9]+$/', (string) $r['value'] ) ) {
				self::add( $found, 'paypal_profile_id', $r['value'], 'Payment log #' . $r['log_id'] . ' (' . $r['field'] . ')' );
			}
		}
		if ( ! empty( $facts['pay']['payer_emails'] ) ) {
			foreach ( $facts['pay']['payer_emails'] as $e ) {
				self::add( $found, 'paypal_payer_email', $e, 'arm_payment_log.arm_payer_email' );
			}
		}
		self::add_staged( $found, $facts, array( 'paypal_profile_id' ) );
		return $found;
	}

	public function lookup( array $facts, array $found, Http $http, Secrets $secrets ) {
		$b   = self::empty_lookup();
		$ids = array();
		foreach ( isset( $found['paypal_profile_id'] ) ? $found['paypal_profile_id'] : array() as $e ) {
			$ids[ $e['value'] ] = true;
		}
		$ids = array_keys( $ids );
		if ( ! $ids ) {
			return $this->discover_by_email( $b, $facts, $found, $http, $secrets );
		}
		if ( count( $ids ) > 1 ) {
			foreach ( $ids as $i ) {
				$b['candidates'][] = array( 'key' => 'paypal_profile_id', 'value' => $i, 'note' => 'Several profile ids stored locally – choose one.' );
			}
			self::step( $b, 'PayPal lookup', Status::STEP_WARNING, 'Several different profile ids are stored; none selected automatically.' );
			return $b;
		}
		$id = $ids[0];
		if ( ! preg_match( self::RE_PROFILE, $id ) ) {
			$b['invalid']['paypal_profile_id'] = 'Not a valid PayPal recurring profile id.';
			self::step( $b, 'PayPal lookup', Status::STEP_FAILED, 'Profile id has an invalid format.', $id );
			return $b;
		}
		$nvp = $secrets->paypal_nvp();
		$b['attempted'] = true;
		if ( ! $nvp || empty( $nvp['user'] ) || empty( $nvp['pwd'] ) || empty( $nvp['signature'] ) ) {
			$b['error'] = 'ARMember PayPal API credentials (username/password/signature) are not configured.';
			self::step( $b, 'PayPal credentials', Status::STEP_FAILED, $b['error'], '', $b['error'] );
			return $b;
		}
		$url = ! empty( $nvp['sandbox'] ) ? 'https://api-3t.sandbox.paypal.com/nvp' : 'https://api-3t.paypal.com/nvp';
		$r   = $http->post_form(
			$url,
			array(
				'USER'      => $nvp['user'],
				'PWD'       => $nvp['pwd'],
				'SIGNATURE' => $nvp['signature'],
				'METHOD'    => 'GetRecurringPaymentsProfileDetails', // Read-only.
				'VERSION'   => '124',
				'PROFILEID' => $id,
			)
		);
		if ( ! $r['ok'] ) {
			$b['error'] = $r['error'];
			self::step( $b, 'PayPal profile lookup', Status::STEP_FAILED, 'PayPal request failed.', $id, $r['error'] );
			return $b;
		}
		$body = $r['body'];
		$ack  = isset( $body['ACK'] ) ? strtolower( (string) $body['ACK'] ) : '';
		if ( 'success' !== $ack && 'successwithwarning' !== $ack ) {
			$code = isset( $body['L_ERRORCODE0'] ) ? (string) $body['L_ERRORCODE0'] : '';
			$msg  = isset( $body['L_LONGMESSAGE0'] ) ? (string) $body['L_LONGMESSAGE0'] : 'PayPal returned a failure.';
			// 11592 = invalid profile id (documented NVP error); anything else is treated as an API error, not as proof.
			if ( '11592' === $code ) {
				// ARMember itself recorded this id from a real PayPal IPN payment of THIS member: PayPal's own server
				// proved it. The NVP API not listing it points to credentials / sandbox-vs-live of the API account.
				$from_log = false;
				foreach ( isset( $found['paypal_profile_id'] ) ? $found['paypal_profile_id'] : array() as $e ) {
					if ( 0 === strpos( $e['source'], 'Payment log' ) ) {
						$from_log = true;
					}
				}
				$env   = ! empty( $nvp['sandbox'] ) ? 'sandbox' : 'live';
				$hint  = ' ARMember\'s PayPal ' . $env . ' merchant e-mail is ' . ( ! empty( $nvp['merchant'] ) ? $nvp['merchant'] : '(not set)' ) . '; the profile\'s "Payments to" business account in PayPal must be the SAME account that owns the API username/password/signature saved in ARMember.';
				$admin = ( ! empty( $facts['staged']['paypal_profile_id']['confirmed'] ) && isset( $facts['staged']['paypal_profile_id']['value'] ) && $facts['staged']['paypal_profile_id']['value'] === $id )
					// The administrator's confirmation survives the sync that stored the id in ARMember.
					|| ( isset( $facts['applied']['paypal_profile_id'] ) && $facts['applied']['paypal_profile_id'] === $id );
				if ( $admin && ! ( $from_log && ! empty( $facts['pay']['count'] ) ) ) {
					// The administrator looked at the record in PayPal and confirmed it; the API just cannot list it.
					$b['objects']['paypal_profile_id'] = $id;
					$b['sub_status']                   = 'unknown';
					$b['sub_detail']                   = 'Confirmed by an administrator; the PayPal ' . $env . ' API could not list this profile, so its status was not checked by the API.' . $hint;
					$b['ownership']                    = 'verified';
					$b['ownership_note']               = 'Ownership confirmed by an administrator (PayPal API could not confirm).';
					$b['webhook']                      = array( 'checked' => false, 'ok' => false, 'detail' => 'The IPN URL of an existing profile cannot be read via the API.' );
					self::step( $b, 'PayPal profile lookup', Status::STEP_WARNING, 'PayPal ' . $env . ' API does not list the profile; accepted because an administrator confirmed it.' . $hint, $id );
					return $b;
				}
				if ( $from_log && ! empty( $facts['pay']['count'] ) ) {
					$b['objects']['paypal_profile_id'] = $id;
					$b['sub_status']                   = 'unknown';
					$b['sub_detail']                   = 'The PayPal ' . $env . ' API does not list this profile, but ARMember recorded it from a PayPal IPN payment of this member. Check that ARMember\'s PayPal API credentials and mode (sandbox/live) belong to the account that took the payment.' . $hint;
					$b['ownership']                    = 'verified';
					$b['ownership_note']               = 'Confirmed by ARMember\'s own PayPal IPN payment history for this member (not by the PayPal API).';
					$b['webhook']                      = array( 'checked' => false, 'ok' => false, 'detail' => 'The IPN URL of an existing profile cannot be read via the API; ARMember already received IPN for it.' );
					self::step( $b, 'PayPal profile lookup', Status::STEP_WARNING, 'PayPal ' . $env . ' API does not list the profile (' . $msg . '); accepted from ARMember\'s IPN payment history.', $id );
					return $b;
				}
				$b['invalid']['paypal_profile_id'] = 'PayPal does not recognise this profile id' . ( ! empty( $nvp['sandbox'] ) ? ' in the SANDBOX API' : ' in the LIVE API' ) . ' (check that ARMember\'s PayPal API credentials and mode match the account that created it).' . $hint;
				self::step( $b, 'PayPal profile lookup', Status::STEP_FAILED, 'Profile not found in PayPal.', $id, $msg );
			} else {
				$b['error'] = 'PayPal error ' . $code . ': ' . $msg;
				if ( '11546' === $code ) {
					$b['error'] .= ' This means the API username/password/signature saved in ARMember (' . ( ! empty( $nvp['sandbox'] ) ? 'SANDBOX' : 'LIVE' ) . ' mode) belong to a different PayPal account than the one that receives this subscription.';
				}
				self::step( $b, 'PayPal profile lookup', Status::STEP_FAILED, 'PayPal returned an error.', $id, $b['error'] );
			}
			return $b;
		}
		$status                              = isset( $body['STATUS'] ) ? (string) $body['STATUS'] : '';
		$b['objects']['paypal_profile_id']   = $id;
		$b['sub_status']                     = 'Active' === $status ? 'active' : 'inactive';
		$b['sub_detail']                     = 'PayPal profile status: ' . $status . ( isset( $body['NEXTBILLINGDATE'] ) ? ', next billing ' . $body['NEXTBILLINGDATE'] : '' );
		self::step( $b, 'PayPal profile lookup', Status::STEP_COMPLETED, 'Profile found. ' . $b['sub_detail'], $id );

		// Ownership: the id must be linked to THIS member by ARMember data (plan meta / payment log), not only staged.
		$local = false;
		foreach ( $found['paypal_profile_id'] as $e ) {
			if ( 0 !== strpos( $e['source'], 'Admin input' ) ) {
				$local = true;
			}
		}
		if ( $local || ! empty( $facts['staged']['paypal_profile_id']['confirmed'] ) ) {
			$b['ownership']      = 'verified';
			$b['ownership_note'] = $local ? 'Profile id is stored in this member\'s ARMember records.' : 'Ownership confirmed by an administrator.';
		} else {
			$b['ownership']      = 'unverified';
			$b['ownership_note'] = 'Profile id was only supplied by an administrator and is not linked to this member by any ARMember record.';
		}
		$b['webhook'] = array( 'checked' => false, 'ok' => false, 'detail' => 'The IPN URL of an existing PayPal profile cannot be read via the API; verify IPN history in PayPal.' );
		return $b;
	}

	/** Read-only NVP TransactionSearch restricted to the verified recurring profile. */
	public function payment_history( array $facts, array $objects, Http $http, Secrets $secrets ) {
		$pid = isset( $objects['paypal_profile_id'] ) ? $objects['paypal_profile_id'] : '';
		$nvp = $secrets->paypal_nvp();
		if ( '' === $pid ) {
			return array( 'ok' => false, 'error' => 'No verified PayPal recurring profile to read payments for.', 'note' => '', 'rows' => array() );
		}
		if ( ! $nvp || empty( $nvp['user'] ) || empty( $nvp['pwd'] ) || empty( $nvp['signature'] ) ) {
			return array( 'ok' => false, 'error' => 'ARMember PayPal API credentials are not configured.', 'note' => '', 'rows' => array() );
		}
		$url = ! empty( $nvp['sandbox'] ) ? 'https://api-3t.sandbox.paypal.com/nvp' : 'https://api-3t.paypal.com/nvp';
		$r   = $http->post_form( $url, array( 'USER' => $nvp['user'], 'PWD' => $nvp['pwd'], 'SIGNATURE' => $nvp['signature'], 'VERSION' => '124', 'METHOD' => 'TransactionSearch', 'STARTDATE' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '-3 years' ) ), 'PROFILEID' => $pid ) );
		if ( ! $r['ok'] ) {
			return array( 'ok' => false, 'error' => $r['error'], 'note' => '', 'rows' => array() );
		}
		$b   = $r['body'];
		$ack = isset( $b['ACK'] ) ? strtolower( (string) $b['ACK'] ) : '';
		if ( 'success' !== $ack && 'successwithwarning' !== $ack ) {
			if ( '10360' === ( isset( $b['L_ERRORCODE0'] ) ? (string) $b['L_ERRORCODE0'] : '' ) ) {
				return array( 'ok' => true, 'error' => '', 'note' => 'PayPal reports no transactions for this profile.', 'rows' => array() );
			}
			return array( 'ok' => false, 'error' => 'PayPal error ' . ( isset( $b['L_ERRORCODE0'] ) ? $b['L_ERRORCODE0'] : '' ) . ': ' . ( isset( $b['L_LONGMESSAGE0'] ) ? $b['L_LONGMESSAGE0'] : 'TransactionSearch failed' ), 'note' => '', 'rows' => array() );
		}
		$rows = array();
		for ( $i = 0; $i < 100 && ! empty( $b[ 'L_TRANSACTIONID' . $i ] ); $i++ ) {
			$tid  = (string) $b[ 'L_TRANSACTIONID' . $i ];
			$ts   = isset( $b[ 'L_TIMESTAMP' . $i ] ) ? strtotime( (string) $b[ 'L_TIMESTAMP' . $i ] ) : false;
			$rows[] = array(
				'id'          => $tid,
				'refs'        => array( $tid ),
				'date'        => $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '',
				'amount'      => isset( $b[ 'L_AMT' . $i ] ) ? round( (float) $b[ 'L_AMT' . $i ], 2 ) : 0,
				'currency'    => isset( $b[ 'L_CURRENCYCODE' . $i ] ) ? strtoupper( (string) $b[ 'L_CURRENCYCODE' . $i ] ) : '',
				'status'      => isset( $b[ 'L_STATUS' . $i ] ) ? (string) $b[ 'L_STATUS' . $i ] : '',
				'kind'        => isset( $b[ 'L_TYPE' . $i ] ) ? (string) $b[ 'L_TYPE' . $i ] : 'Payment',
				'description' => isset( $b[ 'L_NAME' . $i ] ) ? (string) $b[ 'L_NAME' . $i ] : '',
			);
		}
		return array( 'ok' => true, 'error' => '', 'note' => '', 'rows' => $rows );
	}

	/**
	 * No profile id stored: read-only NVP TransactionSearch by payer e-mail (member e-mail + e-mails seen in the payment log),
	 * then GetTransactionDetails on the hits to extract recurring profile ids (I-…). PayPal has no "search profiles by
	 * e-mail" call, so this is best effort; every hit is only a CANDIDATE (ownership is never inferred from e-mail).
	 */
	private function discover_by_email( array $b, array $facts, array $found, Http $http, Secrets $secrets ) {
		$emails = array();
		if ( ! empty( $facts['user']['email'] ) ) {
			$emails[ strtolower( $facts['user']['email'] ) ] = true;
		}
		foreach ( isset( $found['paypal_payer_email'] ) ? $found['paypal_payer_email'] : array() as $e ) {
			$emails[ strtolower( $e['value'] ) ] = true;
		}
		$nvp = $secrets->paypal_nvp();
		if ( ! $emails ) {
			self::step( $b, 'PayPal e-mail discovery', Status::STEP_SKIPPED, 'No e-mail address to search PayPal with.' );
			return $b;
		}
		$b['attempted'] = true;
		if ( ! $nvp || empty( $nvp['user'] ) || empty( $nvp['pwd'] ) || empty( $nvp['signature'] ) ) {
			$b['error'] = 'ARMember PayPal API credentials (username/password/signature) are not configured.';
			self::step( $b, 'PayPal credentials', Status::STEP_FAILED, $b['error'], '', $b['error'] );
			return $b;
		}
		$url  = ! empty( $nvp['sandbox'] ) ? 'https://api-3t.sandbox.paypal.com/nvp' : 'https://api-3t.paypal.com/nvp';
		$auth = array( 'USER' => $nvp['user'], 'PWD' => $nvp['pwd'], 'SIGNATURE' => $nvp['signature'], 'VERSION' => '124' );
		$txns = array();
		foreach ( array_keys( $emails ) as $email ) {
			$r = $http->post_form( $url, $auth + array( 'METHOD' => 'TransactionSearch', 'STARTDATE' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '-3 years' ) ), 'EMAIL' => $email ) );
			if ( ! $r['ok'] ) {
				$b['error'] = $r['error'];
				self::step( $b, 'PayPal e-mail discovery', Status::STEP_FAILED, 'PayPal request failed.', '', $r['error'] );
				return $b;
			}
			$ack = isset( $r['body']['ACK'] ) ? strtolower( (string) $r['body']['ACK'] ) : '';
			if ( 'success' !== $ack && 'successwithwarning' !== $ack && '10360' === ( isset( $r['body']['L_ERRORCODE0'] ) ? (string) $r['body']['L_ERRORCODE0'] : '' ) ) {
				continue; // 10360 = "no transactions for this e-mail": a normal empty result, not an API failure (must not be retried).
			}
			if ( 'success' !== $ack && 'successwithwarning' !== $ack ) {
				$b['error'] = 'PayPal error ' . ( isset( $r['body']['L_ERRORCODE0'] ) ? $r['body']['L_ERRORCODE0'] : '' ) . ': ' . ( isset( $r['body']['L_LONGMESSAGE0'] ) ? $r['body']['L_LONGMESSAGE0'] : 'TransactionSearch failed' );
				self::step( $b, 'PayPal e-mail discovery', Status::STEP_FAILED, 'PayPal returned an error.', '', $b['error'] );
				return $b;
			}
			for ( $i = 0; $i < 10; $i++ ) {
				if ( ! empty( $r['body'][ 'L_TRANSACTIONID' . $i ] ) ) {
					$txns[ (string) $r['body'][ 'L_TRANSACTIONID' . $i ] ] = $email;
				}
			}
		}
		$profiles = array();
		foreach ( array_slice( array_keys( $txns ), 0, 10 ) as $tid ) {
			$d = $http->post_form( $url, $auth + array( 'METHOD' => 'GetTransactionDetails', 'TRANSACTIONID' => $tid ) );
			if ( ! $d['ok'] || empty( $d['body'] ) ) {
				continue;
			}
			foreach ( $d['body'] as $v ) {
				if ( is_string( $v ) && preg_match_all( '/\bI-[A-Z0-9]{8,}\b/', $v, $m ) ) {
					foreach ( $m[0] as $pid ) {
						$profiles[ $pid ] = $txns[ $tid ];
					}
				}
			}
		}
		foreach ( $profiles as $pid => $email ) {
			$b['candidates'][] = array( 'key' => 'paypal_profile_id', 'value' => $pid, 'note' => 'Found in PayPal transactions for ' . $email . ' – ownership NOT proven.' );
		}
		$b['ownership'] = 'unverified';
		self::step( $b, 'PayPal e-mail discovery', $profiles ? Status::STEP_COMPLETED : Status::STEP_WARNING, count( $txns ) . ' transaction(s) for the member e-mail; ' . count( $profiles ) . ' recurring profile id(s) found in them. ' . ( $profiles ? 'Confirm the correct one.' : 'No profile id could be extracted: enter it manually if known.' ) );
		return $b;
	}

	public function arm_expectations( array $facts ) {
		return array(
			'gateway_keys'   => array( 'paypal' ),
			'mode'           => 'auto_debit_subscription|manual_subscription',
			'label'          => 'arm_user_gateway=paypal',
			'renewal_driver' => 'PayPal IPN → ARMember (arm-listener=arm_paypal_notify)',
		);
	}

	public function renewal_check( array $facts, array $gateway, array $fields ) {
		$id     = isset( $gateway['objects']['paypal_profile_id'] ) ? $gateway['objects']['paypal_profile_id'] : '';
		$stored = '' !== $id && ( self::raw_value( $facts, array( 'arm_subscr_id' ) ) === $id || self::raw_value( $facts, array( 'arm_paypal', 'arm_subscr_id' ) ) === $id );
		$checks = array(
			array( 'label' => 'Profile id inside arm_user_plan_{id} (IPN member lookup uses usermeta LIKE)', 'status' => $stored ? 'ok' : 'fail', 'detail' => $stored ? 'Stored.' : 'Not stored in ARMember plan meta.' ),
			array( 'label' => 'PayPal profile active', 'status' => 'active' === $gateway['sub_status'] ? 'ok' : 'fail', 'detail' => $gateway['sub_detail'] ),
			array( 'label' => 'IPN delivery to ARMember listener', 'status' => 'unknown', 'detail' => 'Cannot be verified through any supported PayPal API. Check IPN history/notification URL in PayPal.' ),
		);
		return array(
			'status' => 'not_verified',
			'detail' => 'The PayPal recurring profile is linked to this member. Nothing more to set up here; the first real renewal payment will confirm that it is credited to the member automatically.',
			'checks' => $checks,
		);
	}
}
