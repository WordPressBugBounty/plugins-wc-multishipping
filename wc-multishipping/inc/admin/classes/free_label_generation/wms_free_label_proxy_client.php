<?php
namespace WCMultiShipping\inc\admin\classes\free_label_generation;

use WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry;
use WCMultiShipping\inc\admin\classes\relais_colis\relais_colis_parcel;

class wms_free_label_proxy_client {
	const API_URL = 'https://www.wcmultishipping.com/api/shipping_labels/generate';
	const OPTION_REMAINING = 'wms_free_label_generation_available';
	const DEFAULT_REMAINING = 3;
	const QUOTA_LOCK_TTL = 300;
	private static $label_pdfs = [];
	private static $operation = null;

	public static function begin_operation( $carrier, $order_id, $is_return_order = false ) {
		$option = self::operation_option( $carrier, $order_id, $is_return_order );
		$id = str_replace( '-', '', wp_generate_uuid4() );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $option, 'options' );
		if ( '' === (string) get_option( $option, '' ) ) {
			wp_cache_delete( $option . '_sent', 'options' );
			update_option( $option . '_sent', 'unsent:' . $id, false );
			wp_cache_delete( $option . '_sent', 'options' );
			if ( 'unsent:' . $id !== (string) get_option( $option . '_sent', '' ) ) {
				self::$operation = null;
				return false;
			}
			add_option( $option, $id, '', false );
		}
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $option, 'options' );
		$id = (string) get_option( $option, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
			self::$operation = null;
			return false;
		}
		self::$operation = [ 'option' => $option, 'id' => $id, 'carrier' => $carrier ];
		return true;
	}

	private static function operation_option( $carrier, $order_id, $is_return_order ) {
		return 'wms_free_label_intent_' . hash( 'sha256', $carrier . ':' . (int) $order_id . ':' . ( $is_return_order ? 'return' : 'outward' ) );
	}

	public static function has_pending_operation( $carrier, $order_id, $is_return_order = false ) {
		if ( 'relais_colis' === $carrier && ! $is_return_order ) {
			$order = wc_get_order( $order_id );
			$shipment = $order ? $order->get_meta( relais_colis_parcel::META ) : [];
			return ! empty( $shipment['pending'] ) || ! empty( $shipment['_wms_outward_parcels']['_wms_parcels'][0]['_wms_parcel_skybill_number'] );
		}
		$id = (string) get_option( self::operation_option( $carrier, $order_id, $is_return_order ), '' );
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $id );
	}

	public static function has_dispatched_operation( $carrier, $order_id, $is_return_order = false ) {
		if ( ! self::has_pending_operation( $carrier, $order_id, $is_return_order ) ) {
			return false;
		}
		if ( 'relais_colis' === $carrier && ! $is_return_order ) {
			return true;
		}
		$option = self::operation_option( $carrier, $order_id, $is_return_order );
		return 'unsent:' . (string) get_option( $option, '' ) !== (string) get_option( $option . '_sent', '' );
	}

	public static function pin_operation_dimension( $key, $value, $if_unrecorded = null ) {
		if ( null === self::$operation ) {
			return $value;
		}
		$name = self::$operation['option'] . '_dim_' . $key;
		$prefix = self::$operation['id'] . ':';
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( self::$operation['option'] . '_sent', 'options' );
		$stored = (string) get_option( $name, '' );
		$dispatched = self::$operation['id'] === (string) get_option( self::$operation['option'] . '_sent', '' );
		if ( $dispatched && 0 === strpos( $stored, $prefix ) ) {
			return substr( $stored, strlen( $prefix ) );
		}
		if ( $dispatched && null !== $if_unrecorded ) {
			return $if_unrecorded;
		}
		update_option( $name, $prefix . $value, false );
		return $value;
	}

	private static function mark_dispatched() {
		$name = self::$operation['option'] . '_sent';
		update_option( $name, self::$operation['id'], false );
		wp_cache_delete( $name, 'options' );

		return self::$operation['id'] === (string) get_option( $name, '' );
	}

	public static function complete_operation() {
		if ( null === self::$operation ) { return; }
		global $wpdb;
		$operation = self::$operation;
		if ( $wpdb->delete( $wpdb->options, [ 'option_name' => $operation['option'], 'option_value' => $operation['id'] ] ) ) {
			wp_cache_delete( $operation['option'], 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		foreach ( [ $operation['id'], 'unsent:' . $operation['id'] ] as $marker ) {
			if ( $wpdb->delete( $wpdb->options, [ 'option_name' => $operation['option'] . '_sent', 'option_value' => $marker ] ) ) {
				wp_cache_delete( $operation['option'] . '_sent', 'options' );
				wp_cache_delete( 'notoptions', 'options' );
			}
		}
		$dimension = $operation['option'] . '_dim_carrier_environment';
		if ( 0 === strpos( (string) get_option( $dimension, '' ), $operation['id'] . ':' ) ) {
			delete_option( $dimension );
		}
		self::$operation = null;
	}

	public function get_remaining() {
		wp_cache_delete( $this->remaining_option_name(), 'options' );
		$remaining = (int) get_option( $this->remaining_option_name(), self::DEFAULT_REMAINING );
		return max( 0, min( self::DEFAULT_REMAINING, $remaining ) );
	}

	public function direct_credit( $operation, $request_key, $result = null, $attempt_id = '', $email = '' ) {
		$email = sanitize_email( '' !== (string) $email ? (string) $email : (string) get_option( 'wms_customer_email', '' ) );
		if ( empty( $email ) || ! is_email( $email ) ) {
			return [ 'status' => 'unavailable', 'message' => __( 'Complete the WcMultiShipping onboarding email before creating a free label.', 'wc-multishipping' ) ];
		}
		$response = wp_remote_post(
			self::API_URL,
			[
				'body' => wp_json_encode( [
					'email' => $email,
					'carrier' => 'mondial_relay',
					'operation' => $operation,
					'label_format' => 'A4',
					'request_key' => (string) $request_key,
					'payload' => null === $result ? new \stdClass() : [ 'result' => $result, 'attempt_id' => (string) $attempt_id ],
				] ),
				'headers' => [
					'Content-Type' => 'application/json',
					'X-WMS-Security-Token' => wms_telemetry::SECURITY_TOKEN,
				],
				'timeout' => 20,
				'sslverify' => true,
			]
		);
		if ( is_wp_error( $response ) ) {
			return [ 'status' => 'unavailable', 'message' => __( 'Unable to verify your free label quota with WcMultiShipping. No shipment was created; try again later.', 'wc-multishipping' ) ];
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ) );
		if ( is_object( $decoded ) && isset( $decoded->label_generation_available ) ) {
			$this->set_remaining( $decoded->label_generation_available, $email );
		}
		$state = is_object( $decoded ) && is_string( $decoded->generation_status ?? null ) ? $decoded->generation_status : '';
		$attempt = is_object( $decoded ) && is_string( $decoded->attempt_id ?? null ) && preg_match( '/^[0-9a-f-]{36}$/i', $decoded->attempt_id ) ? $decoded->attempt_id : '';
		if ( 200 === $http_code && 'reserve_direct' === $operation && in_array( $state, [ 'reserved', 'complete' ], true ) ) {
			return [ 'status' => $state, 'message' => '', 'attempt_id' => $attempt, 'email' => $email ];
		}
		if ( 200 === $http_code && 'finish_direct' === $operation && '' !== $state ) {
			return [ 'status' => 'settled', 'message' => '' ];
		}
		if ( 402 === $http_code ) {
			return [ 'status' => 'exhausted', 'message' => __( 'Votre quota d’étiquettes gratuites est épuisé. Passez à la version PRO pour continuer à créer vos étiquettes Mondial Relay.', 'wc-multishipping' ) ];
		}
		if ( 409 === $http_code ) {
			return [ 'status' => 'uncertain', 'attempt_id' => 'pending' === $state ? $attempt : '', 'email' => $email, 'message' => __( 'A free label credit for this shipment is pending or uncertain. Check Mondial Relay Connect before trying again to avoid a duplicate shipment.', 'wc-multishipping' ) ];
		}
		return [ 'status' => 'unavailable', 'message' => is_object( $decoded ) && ! empty( $decoded->message ) ? sanitize_text_field( $decoded->message )
			: __( 'Unable to verify your free label quota with WcMultiShipping. No shipment was created; try again later.', 'wc-multishipping' ) ];
	}

	public function acquire_quota_lock() {
		global $wpdb;
		$name = $this->remaining_option_name() . '_quota_lock';
		$token = time() . ':' . str_replace( '-', '', wp_generate_uuid4() );
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $token ) );
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( 1 === (int) $inserted ) {
				return $token;
			}
			$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( 0 === $attempt && (int) strtok( $current, ':' ) < time() - self::QUOTA_LOCK_TTL ) {
				$wpdb->delete( $wpdb->options, [ 'option_name' => $name, 'option_value' => $current ] );
				continue;
			}
			break;
		}
		return '';
	}

	public function release_quota_lock( $token ) {
		global $wpdb;
		$name = $this->remaining_option_name() . '_quota_lock';
		$wpdb->delete( $wpdb->options, [ 'option_name' => $name, 'option_value' => (string) $token ] );
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	public function create_label( $carrier, array $payload, $label_format = '' ) {
		return $this->request( $carrier, $payload, $label_format );
	}

	public function announce_relais_colis( $path, $parcels, $attempt ) {
		$email = sanitize_email( (string) get_option( 'wms_customer_email', '' ) );
		if ( 'api/package/placeAdvertisement' !== $path || ! is_email( $email ) ) {
			return new \WP_Error( 'rc_registration', __( 'Enregistrez votre boutique dans WcMultiShipping avant de générer une étiquette gratuite.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$quota_lock = $this->acquire_quota_lock();
		if ( '' === $quota_lock ) {
			return new \WP_Error( 'rc_quota_busy', __( 'Une autre génération d’étiquette gratuite est en cours. Réessayez dans un instant. Aucun envoi n’a été créé.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		try {
			if ( $this->get_remaining() < 1 ) {
				return new \WP_Error( 'rc_quota_exhausted', __( 'Vos trois étiquettes gratuites ont été utilisées.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			}
			$request_body = [
				'email' => $email, 'carrier' => 'relais_colis', 'operation' => 'create', 'label_format' => 'A4',
				'payload' => [ 'test' => 'yes' === get_option( 'wms_relais_colis_test_mode', 'no' ), 'parcels' => $parcels ],
			];
			if ( null !== self::$operation && 'relais_colis' === self::$operation['carrier'] ) {
				$request_body['request_key'] = self::$operation['id'];
				if ( ! self::mark_dispatched() ) {
					return new \WP_Error( 'rc_state_unsaved', __( 'Impossible d’enregistrer cette génération sur votre boutique. Aucun envoi n’a été créé ; réessayez.', 'wc-multishipping' ), [ 'uncertain' => false ] );
				}
			} else {
				$request_body['request_key'] = $attempt;
			}
			$response = wp_remote_post( self::API_URL, [
				'timeout' => 35, 'redirection' => 0, 'limit_response_size' => 16384, 'sslverify' => true,
				'headers' => [ 'Content-Type' => 'application/json', 'X-WMS-Security-Token' => wms_telemetry::SECURITY_TOKEN ],
				'body' => wp_json_encode( $request_body ),
			] );
			$reply = is_wp_error( $response ) ? [] : json_decode( wp_remote_retrieve_body( $response ), true );
			if ( isset( $reply['label_generation_available'] ) ) $this->set_remaining( $reply['label_generation_available'], $email );
		} finally {
			$this->release_quota_lock( $quota_lock );
		}
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) && isset( $reply['entry'] ) ) return [ 'entry' => $reply['entry'] ];
		$messages = [
			'free_label_quota_exhausted' => __( 'Vos trois étiquettes gratuites ont été utilisées.', 'wc-multishipping' ),
			'free_customer_not_found' => __( 'Enregistrez votre boutique dans WcMultiShipping.', 'wc-multishipping' ),
			'rc_credentials' => __( 'Vérifiez les accès Relais Colis dans les réglages.', 'wc-multishipping' ),
			'rc_invalid_parcel' => __( 'Relais Colis a refusé les données du colis. Vérifiez le relais et les coordonnées.', 'wc-multishipping' ),
			'rc_credit_restore' => __( 'Colis refusé. Contactez le support WcMultiShipping pour rétablir votre crédit gratuit.', 'wc-multishipping' ),
			'rc_balance' => __( 'Solde Relais Colis insuffisant. Rechargez votre compte.', 'wc-multishipping' ),
			'quota_unavailable' => __( 'Quota momentanément indisponible. Réessayez plus tard.', 'wc-multishipping' ),
			'invalid_request' => __( 'Le service d’étiquettes gratuites ne prend pas en charge cette demande.', 'wc-multishipping' ),
			'pro_proxy_not_available' => __( 'Installez la version PRO associée à votre compte.', 'wc-multishipping' ),
		];
		$code = is_string( $reply['code'] ?? null ) ? $reply['code'] : '';
		return new \WP_Error( 'rc_free_announcement', $messages[ $code ] ?? __( 'Annonce non confirmée. Vérifiez le colis dans votre espace Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => ! isset( $messages[ $code ] ), 'reason' => isset( $messages[ $code ] ) ? $code : '' ] );
	}

	public function get_label_pdf( $carrier, $reference ) {
		$key = $this->label_key( $carrier, $reference );
		if ( empty( self::$label_pdfs[ $key ] ) ) {
			return false;
		}

		return self::$label_pdfs[ $key ];
	}

	public function clear_label_pdfs() {
		self::$label_pdfs = [];
	}

	protected function request( $carrier, array $payload, $label_format ) {
		$email = sanitize_email( (string) get_option( 'wms_customer_email', '' ) );
		if ( empty( $email ) || ! is_email( $email ) ) {
			return new \WP_Error(
				'wms_free_label_email_missing',
				__( 'Complete the WcMultiShipping onboarding email before creating a free label.', 'wc-multishipping' )
			);
		}

		$request_body = [
			'email' => $email,
			'carrier' => sanitize_key( $carrier ),
			'operation' => 'create',
			'label_format' => sanitize_text_field( $label_format ),
			'payload' => $payload,
		];
		if ( null !== self::$operation && $carrier === self::$operation['carrier'] ) {
			$request_body['request_key'] = self::$operation['id'];
			if ( ! self::mark_dispatched() ) {
				return new \WP_Error( 'wms_free_label_state_unsaved', __( 'Unable to record this generation in your store. No shipment was created; try again.', 'wc-multishipping' ) );
			}
		}
		$response = wp_remote_post(
			self::API_URL,
			[
				'body' => wp_json_encode( $request_body ),
				'headers' => [
					'Content-Type' => 'application/json',
					'X-WMS-Security-Token' => wms_telemetry::SECURITY_TOKEN,
				],
				'timeout' => 45,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'wms_free_label_proxy_unavailable',
				__( 'Unable to confirm whether the label was created. Reload this page before trying again.', 'wc-multishipping' )
			);
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ) );
		if ( 402 === $http_code && is_object( $decoded ) && 'free_label_quota_exhausted' === ( $decoded->code ?? '' ) ) {
			self::complete_operation();
		}

		if ( is_object( $decoded ) && isset( $decoded->label_generation_available ) ) {
			$this->set_remaining( $decoded->label_generation_available, $email );
		}

		if ( 200 !== $http_code ) {
			$error_code = is_object( $decoded ) && isset( $decoded->code ) && is_string( $decoded->code ) && '' !== trim( $decoded->code )
				? sanitize_key( $decoded->code )
				: '';
			if ( '' === $error_code ) {
				$error_code = 'wms_free_label_proxy_error';
			}
			$error_message = is_object( $decoded ) && ! empty( $decoded->message )
				? sanitize_text_field( $decoded->message )
				: __( 'WcMultiShipping could not create this free label.', 'wc-multishipping' );

			return new \WP_Error( $error_code, $error_message );
		}

		if ( ! is_object( $decoded ) ) {
			return new \WP_Error(
				'wms_free_label_invalid_response',
				__( 'WcMultiShipping returned an invalid carrier response.', 'wc-multishipping' )
			);
		}

		$has_carrier_response = property_exists( $decoded, 'carrier_response' ) && is_object( $decoded->carrier_response );
		$has_carrier_error = property_exists( $decoded, 'carrier_error' ) && is_object( $decoded->carrier_error );
		if ( property_exists( $decoded, 'carrier_error' ) && ! $has_carrier_error ) {
			return new \WP_Error(
				'wms_free_label_invalid_response',
				__( 'WcMultiShipping returned an invalid carrier response.', 'wc-multishipping' )
			);
		}

		if ( $has_carrier_error && ! $has_carrier_response ) {
			$error_message = $this->get_carrier_error_message( $carrier, $decoded->carrier_error );

			return new \WP_Error( 'wms_free_label_carrier_error', $error_message, $decoded->carrier_error );
		}

		if ( ! $has_carrier_response ) {
			return new \WP_Error(
				'wms_free_label_invalid_response',
				__( 'WcMultiShipping returned an invalid carrier response.', 'wc-multishipping' )
			);
		}

		if ( $this->is_successful_carrier_response( $carrier, $decoded->carrier_response ) ) {
			if ( $has_carrier_error ) {
				return $decoded->carrier_response;
			}

			if ( empty( $decoded->label_pdf_base64 ) || ! is_string( $decoded->label_pdf_base64 ) ) {
				return new \WP_Error(
					'wms_free_label_pdf_missing',
					__( 'The carrier created the shipment but did not return a valid PDF label.', 'wc-multishipping' )
				);
			}

			$pdf = base64_decode( $decoded->label_pdf_base64, true );
			if ( false === $pdf || 0 !== strncmp( $pdf, '%PDF', 4 ) ) {
				return new \WP_Error(
					'wms_free_label_pdf_invalid',
					__( 'The carrier returned an invalid PDF label.', 'wc-multishipping' )
				);
			}

			$reference = 'mondial_relay' === $carrier
				? ( $decoded->carrier_response->ExpeditionNum ?? '' )
				: ( $decoded->carrier_response->reservationNumber ?? '' );
			self::$label_pdfs[ $this->label_key( $carrier, $reference ) ] = $pdf;
		}

		return $decoded->carrier_response;
	}

	private function get_carrier_error_message( $carrier, $carrier_error ) {
		$error_message = $this->find_carrier_error_message( $carrier_error );
		if ( '' !== $error_message && $this->is_safe_carrier_error_message( $carrier, $error_message ) ) {
			return $error_message;
		}

		return 'mondial_relay' === $carrier
			? __( 'Unable to connect to Mondial Relay. Please try again.', 'wc-multishipping' )
			: __( 'Unable to connect to Chronopost. Please try again.', 'wc-multishipping' );
	}

	private function find_carrier_error_message( $value, $depth = 0 ) {
		if ( $depth > 6 ) {
			return '';
		}

		if ( is_string( $value ) ) {
			return $this->sanitize_carrier_error_message( $value );
		}

		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}

		if ( ! is_array( $value ) ) {
			return '';
		}

		foreach ( [ 'faultstring', 'errorMessage', 'ErrorMessage', 'message', 'Message' ] as $message_key ) {
			if ( array_key_exists( $message_key, $value ) ) {
				$message = $this->find_carrier_error_message( $value[ $message_key ], $depth + 1 );
				if ( '' !== $message ) {
					return $message;
				}
			}
		}

		foreach ( [ '$value', '_', 'Text', 'text' ] as $value_key ) {
			if ( array_key_exists( $value_key, $value ) ) {
				$message = $this->find_carrier_error_message( $value[ $value_key ], $depth + 1 );
				if ( '' !== $message ) {
					return $message;
				}
			}
		}

		foreach ( [ 'payload', 'Fault', 'fault', 'Reason', 'reason', 'Detail', 'detail' ] as $container_key ) {
			if ( array_key_exists( $container_key, $value ) ) {
				$message = $this->find_carrier_error_message( $value[ $container_key ], $depth + 1 );
				if ( '' !== $message ) {
					return $message;
				}
			}
		}

		foreach ( $value as $key => $item ) {
			if ( is_int( $key ) ) {
				$message = $this->find_carrier_error_message( $item, $depth + 1 );
				if ( '' !== $message ) {
					return $message;
				}
			}
		}

		return '';
	}

	private function sanitize_carrier_error_message( $message ) {
		$message = sanitize_text_field( $message );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $message, 0, 500 );
		}

		return substr( $message, 0, 500 );
	}

	private function is_safe_carrier_error_message( $carrier, $message ) {
		$allowed_messages = [
			'mondial_relay' => [
				'Code enseigne non activé',
			],
			'chronopost' => [
				'Compte Chronopost non activé',
			],
		];

		return isset( $allowed_messages[ $carrier ] )
			&& in_array( $message, $allowed_messages[ $carrier ], true );
	}

	private function is_successful_carrier_response( $carrier, $response ) {
		if ( 'mondial_relay' === $carrier ) {
			return isset( $response->STAT, $response->ExpeditionNum )
				&& $this->has_successful_mondial_relay_status( $response->STAT )
				&& $this->has_non_empty_scalar_reference( $response->ExpeditionNum );
		}

		return isset( $response->errorCode, $response->reservationNumber, $response->resultParcelValue )
			&& $this->has_successful_chronopost_error_code( $response->errorCode )
			&& $this->has_non_empty_scalar_reference( $response->reservationNumber )
			&& $this->has_valid_chronopost_parcels( $response->resultParcelValue );
	}

	private function has_valid_chronopost_parcels( $parcel_results ) {
		if ( empty( $parcel_results ) ) {
			return false;
		}

		$parcels = is_array( $parcel_results ) ? $parcel_results : [ $parcel_results ];
		foreach ( $parcels as $parcel ) {
			if ( ! is_object( $parcel ) || ! $this->has_non_empty_scalar_reference( $parcel->skybillNumber ?? null ) ) {
				return false;
			}
		}

		return true;
	}

	private function has_successful_chronopost_error_code( $error_code ) {
		return ( is_int( $error_code ) && 0 === $error_code ) || ( is_string( $error_code ) && '0' === $error_code );
	}

	private function has_successful_mondial_relay_status( $status ) {
		return ( is_int( $status ) && 0 === $status ) || ( is_string( $status ) && '0' === $status );
	}

	private function has_non_empty_scalar_reference( $reference ) {
		if ( is_int( $reference ) ) {
			return 0 !== $reference;
		}

		if ( ! is_string( $reference ) ) {
			return false;
		}

		$reference = trim( $reference );
		return '' !== $reference && ! preg_match( '/^0+$/', $reference );
	}

	private function label_key( $carrier, $reference ) {
		return sanitize_key( $carrier ) . ':' . trim( (string) $reference );
	}

	private function set_remaining( $remaining, $email ) {
		if ( is_int( $remaining ) ) {
			$normalized_remaining = $remaining;
		} elseif ( is_string( $remaining ) && preg_match( '/^(?:0|[1-9][0-9]*)$/', $remaining ) ) {
			$normalized_remaining = (int) $remaining;
		} else {
			return;
		}

		if ( $normalized_remaining < 0 || $normalized_remaining > self::DEFAULT_REMAINING ) {
			return;
		}

		$remaining = $normalized_remaining;
		update_option( $this->remaining_option_name( $email ), $remaining, false );
	}

	private function remaining_option_name( $email = '' ) {
		if ( '' === $email ) {
			$email = (string) get_option( 'wms_customer_email', '' );
		}
		$email = strtolower( sanitize_email( $email ) );
		return self::OPTION_REMAINING . '_' . md5( $email );
	}
}
