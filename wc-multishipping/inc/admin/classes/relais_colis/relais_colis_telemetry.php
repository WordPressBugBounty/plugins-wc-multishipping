<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

class relais_colis_telemetry {
	const ORDER_META = '_wms_relais_colis_telemetry';
	const CONFIG_DEDUPE_KEY = 'relais_colis_validated';

	private static function telemetry_class() {
		$class = '\WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry';
		return class_exists( $class ) ? $class : '';
	}

	private static function is_test_mode( $data = null ) {
		if ( is_array( $data ) && isset( $data['test'] ) ) {
			return 'no' !== $data['test'];
		}
		return 'yes' === get_option( 'wms_relais_colis_test_mode', 'no' );
	}

	private static function measured( $data = null ) {
		return '' !== self::telemetry_class() && ! self::is_test_mode( $data );
	}

	public static function current_plan() {
		return wms_is_pro_package() ? 'pro' : 'free';
	}

	private static function base_properties( $data = null ) {
		$plan = is_array( $data ) && in_array( $data['plan'] ?? '', [ 'free', 'pro' ], true ) ? $data['plan'] : self::current_plan();
		return [
			'carrier' => 'relais_colis',
			'plan_tier' => $plan,
			'direction' => 'outward',
		];
	}

	private static function track_order_once( $order, $key, $event, $properties, $data ) {
		$telemetry = self::telemetry_class();
		if ( ! self::measured( $data ) || '' === (string) $key ) {
			return false;
		}
		$sent = $order->get_meta( self::ORDER_META );
		$sent = is_array( $sent ) ? $sent : [];
		if ( isset( $sent[ $key ] ) ) {
			return false;
		}
		$sent[ $key ] = 1;
		$order->update_meta_data( self::ORDER_META, $sent );
		$order->save_meta_data();
		$telemetry::track( $event, $properties );
		return true;
	}

	public static function label_confirmed( $order, $number, $data, $reconciled = false ) {
		return self::track_order_once( $order, 'outward_' . $number, 'shipping_label_generation_completed',
			self::base_properties( $data ) + [ 'result' => $reconciled ? 'reconciled' : 'announced' ], $data );
	}

	public static function announcement_failed( $order, $attempt, $error, $data ) {
		if ( ! self::measured( $data ) ) {
			return false;
		}
		$details = $error->get_error_data();
		$uncertain = ! is_array( $details ) || ! array_key_exists( 'uncertain', $details ) || false !== $details['uncertain'];
		$properties = self::base_properties( $data ) + [ 'failure_stage' => $uncertain ? 'carrier_uncertain' : 'carrier_refused' ];
		if ( ! $uncertain ) {
			$properties['error_category'] = self::error_category( $error );
		}
		return self::track_order_once( $order, 'attempt_' . $attempt, 'shipping_label_generation_failed', $properties, $data );
	}

	public static function announcement_reconciled( $order, $attempt, $parcel_found, $data ) {
		return self::track_order_once( $order, 'reconciled_' . $attempt, 'shipping_label_reconciled',
			self::base_properties( $data ) + [ 'result' => $parcel_found ? 'parcel_associated' : 'no_parcel_confirmed' ], $data );
	}

	public static function error_category( $error, $default = 'parcel_rejected' ) {
		$details = $error->get_error_data();
		$code = is_array( $details ) && is_string( $details['reason'] ?? null ) && '' !== $details['reason'] ? $details['reason'] : $error->get_error_code();
		$status = is_array( $details ) ? (int) ( $details['provider_status'] ?? 0 ) : 0;
		if ( in_array( $code, [ 'rc_transport_error', 'rc_rate_limited', 'rc_response_too_large', 'rc_empty_response', 'rc_invalid_content_type' ], true )
			|| ( 'rc_http_error' === $code && ( $status >= 500 || 408 === $status || ( $status >= 300 && $status < 400 ) ) ) ) {
			return 'service_unavailable';
		}
		$categories = [
			'rc_quota_exhausted' => 'quota_exhausted',
			'free_label_quota_exhausted' => 'quota_exhausted',
			'rc_credit_restore' => 'credit_not_restored',
			'rc_registration' => 'missing_registration',
			'free_customer_not_found' => 'missing_registration',
			'rc_quota_busy' => 'service_unavailable',
			'quota_unavailable' => 'service_unavailable',
			'rc_insufficient_balance' => 'carrier_balance',
			'insufficient_balance' => 'carrier_balance',
			'rc_balance' => 'carrier_balance',
			'rc_credentials' => 'credentials_error',
			'rc_auth_error' => 'credentials_error',
			'rc_missing_activation_key' => 'missing_credentials',
			'rc_missing_hash' => 'missing_credentials',
			'rc_invalid_c2c_configuration' => 'credentials_error',
			'rc_account_inactive' => 'credentials_error',
			'rc_relay_not_enabled' => 'credentials_error',
		];
		return $categories[ $code ] ?? $default;
	}

	public static function credentials_tested( $config ) {
		$telemetry = self::telemetry_class();
		if ( '' === $telemetry || self::is_test_mode() ) {
			return;
		}
		$properties = [ 'carrier' => 'relais_colis', 'result' => is_wp_error( $config ) ? 'error' : 'success' ];
		if ( is_wp_error( $config ) ) {
			$details = $config->get_error_data();
			$properties['error_category'] = is_array( $details ) && ! empty( $details['uncertain'] ) ? 'service_unavailable' : self::error_category( $config, 'credentials_error' );
		}
		$telemetry::track( 'carrier_credentials_tested', $properties );
	}

	public static function configuration_saved() {
		$telemetry = self::telemetry_class();
		if ( '' === $telemetry || self::is_test_mode() || 'yes' !== get_option( 'wms_relais_colis_enable', 'no' )
			|| '' === trim( (string) get_option( 'wms_relais_colis_activation_key', '' ) )
			|| $telemetry::has_tracked( 'carrier_config_saved', self::CONFIG_DEDUPE_KEY ) ) {
			return false;
		}
		if ( is_wp_error( relais_colis_api::validate_account() ) ) {
			return false;
		}
		global $wpdb;
		$lock = 'wms_rc_cfg_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return false;
		}
		try {
			wp_cache_delete( $telemetry::OPTION_SEEN_EVENTS, 'options' );
			if ( $telemetry::has_tracked( 'carrier_config_saved', self::CONFIG_DEDUPE_KEY ) ) {
				return false;
			}
			$telemetry::track_once( 'carrier_config_saved', self::CONFIG_DEDUPE_KEY, [
				'carrier' => 'relais_colis',
				'result' => 'validated',
				'plan_tier' => wms_is_pro_package() ? 'pro' : 'free',
			] );
			return true;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
