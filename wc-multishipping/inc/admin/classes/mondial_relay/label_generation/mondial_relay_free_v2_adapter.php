<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;

class mondial_relay_free_v2_adapter extends mondial_relay_v2_adapter {
	const CREDIT_KEY_OPTION = 'wms_mr_v2_free_credit_';
	const INTERRUPTED_AFTER = 600;
	private $quota;

	public function __construct( $quota = null ) {
		$this->quota = $quota ?: new wms_free_label_proxy_client();
	}

	public function register_parcels( $params, $context = [] ) {
		$order_id = (int) ( $context['order_id'] ?? 0 );
		if ( $order_id > 0 && $this->quota::has_dispatched_operation( 'mondial_relay', $order_id, ! empty( $context['is_return_order'] ) ) ) {
			return $this->refusal( __( 'Une demande d’étiquette envoyée via WcMultiShipping est encore en attente pour cette commande. Décochez « Utiliser l’API V2 », relancez la génération pour récupérer son résultat, puis réactivez la V2. Aucun envoi n’a été créé.', 'wc-multishipping' ) );
		}

		$environment = 'sandbox' === get_option( 'wms_mondial_relay_v2_environment', 'production' ) ? 'sandbox' : 'production';
		$context['environment'] = $environment;
		if ( ! empty( $context['is_return_order'] ) || 'sandbox' === $environment ) {
			return parent::register_parcels( $params, $context );
		}

		$key_option = self::CREDIT_KEY_OPTION . $order_id;
		$owed = (string) get_option( $key_option . '_settle', '' );
		if ( '' !== $owed ) {
			$settled = $this->quota->direct_credit( 'finish_direct', (string) get_option( $key_option, '' ), $owed, (string) get_option( $key_option . '_attempt', '' ), (string) get_option( $key_option . '_email', '' ) );
			if ( 'settled' !== $settled['status'] ) {
				return $this->refusal( __( 'Unable to confirm the previous free label credit with WcMultiShipping. No shipment was created; try again later.', 'wc-multishipping' ) );
			}
			self::forget_credit( $key_option );
		}

		$key = (string) get_option( $key_option, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = str_replace( '-', '', wp_generate_uuid4() );
			update_option( $key_option . '_email', sanitize_email( (string) get_option( 'wms_customer_email', '' ) ), false );
			update_option( $key_option . '_reserved_at', time(), false );
			update_option( $key_option, $key, false );
		}
		$email = (string) get_option( $key_option . '_email', '' );
		if ( '' === (string) get_option( $key_option . '_dispatched', '' ) ) {
			update_option( $key_option . '_reserved_at', time(), false );
		}
		$credit = $this->quota->direct_credit( 'reserve_direct', $key, null, '', $email );
		if ( 'uncertain' === $credit['status'] && '' !== ( $credit['attempt_id'] ?? '' ) && '' === (string) get_option( $key_option . '_dispatched', '' ) ) {
			$credit['status'] = 'reserved';
		}
		if ( 'reserved' !== $credit['status'] ) {
			if ( 'complete' === $credit['status'] || 'uncertain' === $credit['status'] ) {
				return (object) [ 'STAT' => 'WMS_V2', 'error_message' => 'complete' === $credit['status']
					? __( 'A Mondial Relay shipment was already created with this free label credit. Check Mondial Relay Connect before trying again to avoid a duplicate shipment.', 'wc-multishipping' )
					: $credit['message'], 'wms_trial_outcome' => 'ambiguous' ];
			}
			if ( 'exhausted' === $credit['status'] ) {
				self::forget_credit( $key_option );
			}
			return $this->refusal( $credit['message'] );
		}
		update_option( $key_option . '_attempt', (string) ( $credit['attempt_id'] ?? '' ), false );

		update_option( $key_option . '_dispatched', $key, false );
		$result = parent::register_parcels( $params, $context );
		$created = is_object( $result ) && '0' === (string) ( $result->STAT ?? '' );
		$outcome = is_object( $result ) ? ( $result->wms_trial_outcome ?? '' ) : '';
		$settlement = $created ? 'created' : ( in_array( $outcome, [ 'not_dispatched', 'provider_rejected' ], true ) ? 'failed' : 'unknown' );
		update_option( $key_option . '_settle', $settlement, false );
		if ( 'created' !== $settlement ) {
			self::settle_owed( $order_id, $this->quota );
		}
		return $result;
	}

	public static function settle_owed( $order_id, $quota = null ) {
		$key_option = self::CREDIT_KEY_OPTION . (int) $order_id;
		if ( '' !== (string) get_option( $key_option, '' ) && '' === (string) get_option( $key_option . '_dispatched', '' )
			&& '' === (string) get_option( $key_option . '_settle', '' )
			&& (int) get_option( $key_option . '_reserved_at', 0 ) < time() - self::INTERRUPTED_AFTER ) {
			return true;
		}
		$owed = (string) get_option( $key_option . '_settle', '' );
		if ( ! in_array( $owed, [ 'created', 'failed', 'unknown' ], true ) ) {
			return false;
		}
		$quota = $quota ?: new wms_free_label_proxy_client();
		$settled = $quota->direct_credit( 'finish_direct', (string) get_option( $key_option, '' ), $owed, (string) get_option( $key_option . '_attempt', '' ), (string) get_option( $key_option . '_email', '' ) );
		if ( 'settled' !== $settled['status'] ) {
			return false;
		}
		self::forget_credit( $key_option );
		return 'failed' === $owed;
	}

	public static function has_open_credit( $order_id ) {
		return '' !== (string) get_option( self::CREDIT_KEY_OPTION . (int) $order_id, '' );
	}

	private static function forget_credit( $key_option ) {
		foreach ( [ '', '_attempt', '_email', '_reserved_at', '_dispatched', '_settle' ] as $suffix ) {
			delete_option( $key_option . $suffix );
		}
	}

	private function refusal( $message ) {
		return (object) [ 'STAT' => 'WMS_V2', 'error_message' => $message, 'wms_trial_outcome' => 'not_dispatched' ];
	}
}
