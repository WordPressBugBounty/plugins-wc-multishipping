<?php

namespace WCMultiShipping\inc\admin\classes\telemetry;

defined( 'ABSPATH' ) || die( 'Restricted Access' );

class wms_telemetry {
	const OPTION_ENABLED = 'wms_telemetry_enabled';
	const OPTION_INSTALL_ID = 'wms_telemetry_install_id';
	const OPTION_QUEUE = 'wms_telemetry_queue';
	const OPTION_SEEN_EVENTS = 'wms_telemetry_seen_events';
	const ENDPOINT = 'https://www.wcmultishipping.com/api/webhook/plugin-telemetry';
	const SECURITY_TOKEN = 'GmYCImJAK61qWO8WVDa64AK7IaXghfAorZtS-RpW8';
	const SCHEMA_VERSION = 1;
	const MAX_QUEUE_SIZE = 30;
	const MAX_ATTEMPTS = 2;
	const MAX_RETRY_PER_REQUEST = 1;
	const PRO_GATE_SEEN_EVENT_RETENTION_DAYS = 35;
	const HTTP_TIMEOUT = 1.5;
	const PRO_PRICING_URL = 'https://www.wcmultishipping.com/fr/tarifs';

	private static $is_flushing = false;

	private static $allowed_events = [
		'plugin_onboarding_started',
		'plugin_onboarding_step_viewed',
		'plugin_onboarding_step_completed',
		'plugin_onboarding_completed',
		'plugin_onboarding_dismissed',
		'carrier_config_saved',
		'carrier_credentials_tested',
		'shipping_rate_preview_run',
		'shipping_rate_preview_result',
		'shipping_rate_error_seen',
		'plugin_settings_saved',
		'pro_gate_viewed',
		'pro_gate_clicked',
		'plugin_first_observed',
		'plugin_pro_activated',
		'shipping_label_generation_completed',
		'shipping_label_generation_failed',
		'pickup_checkout_daily',
		'shipping_label_reconciled',
	];

	private static $allowed_properties = [
		'carrier',
		'step',
		'result',
		'error_category',
		'configured_carriers_count',
		'is_pro_known',
		'gate_location',
		'remaining_trials',
		'feature',
		'plan_tier',
		'cohort_kind',
		'previous_plan',
		'direction',
		'failure_stage',
		'provider_error_code',
		'account_kind',
		'credentials_verified',
		'weight_valid',
		'api_version',
		'carrier_environment',
		'measured_day',
		'eligible_consigne_single',
		'eligible_relay_single',
		'eligible_relay_multi',
		'orders_consigne_single',
		'orders_consigne_multi',
		'orders_relay_single',
		'orders_relay_multi',
		'chosen_consigne_single',
		'chosen_relay_single',
		'chosen_relay_multi',
		'converted_consigne_single',
		'converted_relay_single',
		'converted_relay_multi',
		'orders_consigne_locker',
		'orders_consigne_merchant',
		'orders_relay_locker',
		'orders_relay_merchant',
		'coverage',
		'send_lag_days',
	];

	public static function register_hooks() {
		add_action( 'admin_post_wms_save_telemetry_settings', [ __CLASS__, 'handle_save_settings' ] );
		add_action( 'admin_post_wms_pro_upgrade', [ __CLASS__, 'handle_pro_upgrade' ] );
		self::register_retry_hooks();
	}

	public static function get_pro_upgrade_url( $gate_location, $feature, $eligible_orders_count = 0, $remaining_trials = null ) {
		return add_query_arg(
			array_merge(
				[ 'action' => 'wms_pro_upgrade' ],
				self::get_pro_gate_properties( $gate_location, $feature, $remaining_trials ),
				[ '_wpnonce' => wp_create_nonce( 'wms_pro_upgrade' ) ]
			),
			admin_url( 'admin-post.php' )
		);
	}

	public static function track_pro_gate_view( $gate_location, $feature, $eligible_orders_count = 0, $remaining_trials = null ) {
		$properties = self::get_pro_gate_properties( $gate_location, $feature, $remaining_trials );
		$dedupe = [ $properties['gate_location'], $properties['feature'] ];
		if ( isset( $properties['remaining_trials'] ) ) {
			$dedupe[] = 'r' . $properties['remaining_trials'];
		}
		$dedupe[] = gmdate( 'Ymd' );
		self::track_once( 'pro_gate_viewed', implode( '_', $dedupe ), $properties );
	}

	public static function handle_pro_upgrade() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WCMultiShipping settings.', 'wc-multishipping' ) );
		}

		check_admin_referer( 'wms_pro_upgrade' );

		$gate_location = sanitize_key( wp_unslash( $_GET['gate_location'] ?? '' ) );
		$feature = sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) );

		$remaining_trials = sanitize_key( wp_unslash( $_GET['remaining_trials'] ?? '' ) );

		self::track( 'pro_gate_clicked', self::get_pro_gate_properties( $gate_location, $feature, $remaining_trials ) );

		$destination = add_query_arg(
			[
				'utm_source' => 'wms_plugin',
				'utm_campaign' => 'go_pro',
				'utm_medium' => $gate_location ?: 'unknown_gate',
			],
			self::PRO_PRICING_URL
		);

		wp_redirect( esc_url_raw( $destination ) );
		exit;
	}

	private static function get_pro_gate_properties( $gate_location, $feature, $remaining_trials = null ) {
		$properties = [
			'gate_location' => sanitize_key( $gate_location ),
			'feature' => sanitize_key( $feature ),
		];
		if ( is_numeric( $remaining_trials ) ) {
			$properties['remaining_trials'] = max( 0, min( 3, (int) $remaining_trials ) );
		}
		return $properties;
	}

	public static function register_retry_hooks() {
		add_action( 'admin_init', [ __CLASS__, 'flush_queue' ] );
		add_action( 'admin_init', [ __CLASS__, 'observe_installation' ] );
	}

	public static function observe_installation( $fresh_activation = false ) {
		$plan = function_exists( 'wms_is_pro_package' ) && wms_is_pro_package() ? 'pro' : 'free';
		if ( 'free' === $plan ) {
			update_option( 'wms_telemetry_free_observed', 'yes', false );
		}
		self::track_once( 'plugin_first_observed', 'installation', [
			'plan_tier' => $plan,
			'cohort_kind' => true === $fresh_activation ? 'activation_observed' : 'existing_installation',
		] );
	}

	public static function track_pro_activation() {
		self::track_once( 'plugin_pro_activated', 'installation', [
			'plan_tier' => 'pro',
			'previous_plan' => 'yes' === get_option( 'wms_telemetry_free_observed', '' ) ? 'free' : 'unknown',
		] );
	}

	public static function is_enabled() {
		return true;
	}

	public static function has_saved_preference() {
		return false !== get_option( self::OPTION_ENABLED, false );
	}

	public static function set_enabled( $enabled ) {
		update_option( self::OPTION_ENABLED, 'yes', false );
	}

	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WCMultiShipping settings.', 'wc-multishipping' ) );
		}

		check_admin_referer( 'wms_telemetry_settings', 'wms_telemetry_nonce' );

		self::set_enabled( true );
		self::track( 'plugin_settings_saved', [ 'result' => 'telemetry_enabled' ] );

		wms_enqueue_message( __( 'Telemetry preference saved.', 'wc-multishipping' ), 'success' );
		wp_safe_redirect( admin_url( 'admin.php?page=wc-multishipping&view=dashboard' ) );
		exit;
	}

	public static function get_install_id() {
		$install_id = (string) get_option( self::OPTION_INSTALL_ID, '' );

		if ( '' === $install_id ) {
			$install_id = str_replace( '-', '', wp_generate_uuid4() );
			update_option( self::OPTION_INSTALL_ID, $install_id, false );
		}

		return $install_id;
	}

	public static function has_tracked( $event, $dedupe_key ) {
		$seen = get_option( self::OPTION_SEEN_EVENTS, [] );
		return is_array( $seen ) && isset( $seen[ sanitize_key( $event . '_' . $dedupe_key ) ] );
	}

	public static function track_once( $event, $dedupe_key, $properties = [] ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		$seen = get_option( self::OPTION_SEEN_EVENTS, [] );
		if ( ! is_array( $seen ) ) {
			$seen = [];
		}

		$stored_seen = $seen;
		$seen = self::prune_seen_events( $seen );
		$key = sanitize_key( $event . '_' . $dedupe_key );
		if ( isset( $seen[ $key ] ) ) {
			if ( $seen !== $stored_seen ) {
				update_option( self::OPTION_SEEN_EVENTS, $seen, false );
			}
			return;
		}

		$seen[ $key ] = current_time( 'mysql' );
		update_option( self::OPTION_SEEN_EVENTS, $seen, false );

		self::track( $event, $properties );
	}

	private static function prune_seen_events( $seen ) {
		$cutoff = gmdate( 'Ymd', strtotime( '-' . self::PRO_GATE_SEEN_EVENT_RETENTION_DAYS . ' days' ) );

		foreach ( $seen as $key => $timestamp ) {
			if (
				preg_match( '/^pro_gate_viewed_.+_(\d{8})$/', (string) $key, $matches )
				&& $matches[1] < $cutoff
			) {
				unset( $seen[ $key ] );
			}
		}

		return $seen;
	}

	public static function track( $event, $properties = [] ) {
		if ( ! self::is_enabled() || ! in_array( $event, self::$allowed_events, true ) ) {
			return;
		}

		$payload = [
			'schema_version' => self::SCHEMA_VERSION,
			'event_id' => wp_generate_uuid4(),
			'occurred_at' => gmdate( 'c' ),
			'event' => $event,
			'anonymous_install_id' => self::get_install_id(),
			'context' => self::get_context(),
			'properties' => self::sanitize_properties( $properties ),
		];

		self::flush_queue( self::MAX_RETRY_PER_REQUEST );

		if ( ! self::send_payload( $payload ) ) {
			self::enqueue( $payload, 1 );
		}
	}

	public static function send_now( $event, $properties, $event_id, $occurred_at ) {
		if ( ! self::is_enabled() || ! in_array( $event, self::$allowed_events, true ) ) {
			return 'rejected';
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			[
				'body' => wp_json_encode( self::sanitize_payload( [
					'schema_version' => self::SCHEMA_VERSION,
					'event_id' => (string) $event_id,
					'occurred_at' => (string) $occurred_at,
					'event' => $event,
					'anonymous_install_id' => self::get_install_id(),
					'context' => self::get_context(),
					'properties' => $properties,
				] ) ),
				'headers' => [
					'Content-Type' => 'application/json',
					'X-WMS-Security-Token' => self::SECURITY_TOKEN,
				],
				'timeout' => self::HTTP_TIMEOUT,
				'sslverify' => true,
			]
		);
		if ( is_wp_error( $response ) ) {
			return 'failed';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return 'accepted';
		}
		return ( $code >= 400 && $code < 500 && ! in_array( $code, [ 408, 429 ], true ) ) ? 'rejected' : 'failed';
	}

	public static function flush_queue( $limit = self::MAX_RETRY_PER_REQUEST ) {
		if ( self::$is_flushing ) {
			return;
		}

		$queue = self::get_queue();
		if ( empty( $queue ) ) {
			return;
		}

		$remaining = [];
		$sent_count = 0;
		self::$is_flushing = true;

		foreach ( $queue as $entry ) {
			$payload = self::sanitize_payload( $entry['payload'] ?? [] );
			$attempts = (int) ( $entry['attempts'] ?? 0 );

			if ( null !== $limit && $sent_count >= $limit ) {
				$remaining[] = [
					'payload' => $payload,
					'attempts' => $attempts,
				];
				continue;
			}

			$sent_count++;
			if ( self::send_payload( $payload ) ) {
				continue;
			}

			$attempts++;
			if ( $attempts < self::MAX_ATTEMPTS ) {
				$remaining[] = [
					'payload' => $payload,
					'attempts' => $attempts,
				];
			}
		}

		update_option( self::OPTION_QUEUE, array_slice( $remaining, -self::MAX_QUEUE_SIZE ), false );
		self::$is_flushing = false;
	}

	private static function send_payload( $payload ) {
		$response = wp_remote_post(
			self::ENDPOINT,
			[
				'body' => wp_json_encode( self::sanitize_payload( $payload ) ),
				'headers' => [
					'Content-Type' => 'application/json',
					'X-WMS-Security-Token' => self::SECURITY_TOKEN,
				],
				'timeout' => self::HTTP_TIMEOUT,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$response_code = (int) wp_remote_retrieve_response_code( $response );
		return $response_code >= 200 && $response_code < 300;
	}

	private static function sanitize_payload( $payload ) {
		$payload = is_array( $payload ) ? $payload : [];

		unset( $payload['license_key'] );
		$payload['properties'] = self::sanitize_properties( $payload['properties'] ?? [] );

		return $payload;
	}

	private static function get_context() {
		return [
			'plugin_version' => defined( 'WMS_VERSION' ) ? WMS_VERSION : '',
			'updater_auth_version' => function_exists( 'wms_is_pro_package' ) && wms_is_pro_package() ? 1 : 0,
			'plan_tier' => function_exists( 'wms_is_pro_package' ) && wms_is_pro_package() ? 'pro' : 'free',
			'wp_version_major' => self::major_version( get_bloginfo( 'version' ) ),
			'wc_version_major' => self::major_version( defined( 'WC_VERSION' ) ? WC_VERSION : '' ),
			'php_version_major' => self::major_version( PHP_VERSION ),
			'locale' => get_locale(),
			'is_pro_known' => self::has_license_key(),
		];
	}

	private static function major_version( $version ) {
		$parts = explode( '.', (string) $version );
		return isset( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
	}

	private static function has_license_key() {
		$stored_key = (string) get_option( 'wms_api_key', '' );
		return '' !== trim( $stored_key );
	}

	private static function sanitize_properties( $properties ) {
		$sanitized = [];

		foreach ( (array) $properties as $key => $value ) {
			if ( ! in_array( $key, self::$allowed_properties, true ) ) {
				continue;
			}

			if ( 'coverage' === $key ) {
				if ( in_array( $value, [ 'complete', 'over_cap', 'expired' ], true ) ) {
					$sanitized[ $key ] = $value;
				}
				continue;
			}

			if ( 1 === preg_match( '/^(eligible|chosen|converted|orders)_/', $key ) || 'send_lag_days' === $key ) {
				$sanitized[ $key ] = max( 0, (int) $value );
				continue;
			}

			if ( 'measured_day' === $key ) {
				if ( is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
					$sanitized[ $key ] = $value;
				}
				continue;
			}

			if ( 'provider_error_code' === $key ) {
				if ( is_string( $value ) && 1 === preg_match( '/^[0-9]{1,3}$/D', $value ) ) {
					$sanitized[ $key ] = $value;
				}
				continue;
			}

			if ( 'account_kind' === $key ) {
				if ( in_array( $value, [ 'demo', 'merchant', 'empty' ], true ) ) {
					$sanitized[ $key ] = $value;
				}
				continue;
			}

			if ( 'credentials_verified' === $key || 'weight_valid' === $key ) {
				if ( is_bool( $value ) ) {
					$sanitized[ $key ] = $value;
				}
				continue;
			}

			if ( 'configured_carriers_count' === $key || 'remaining_trials' === $key ) {
				$sanitized[ $key ] = max( 0, (int) $value );
				continue;
			}

			if ( 'is_pro_known' === $key ) {
				$sanitized[ $key ] = (bool) $value;
				continue;
			}

			$sanitized[ $key ] = sanitize_key( (string) $value );
		}

		return $sanitized;
	}

	private static function enqueue( $payload, $attempts = 0 ) {
		$queue = self::get_queue();
		$queue[] = [
			'payload' => $payload,
			'attempts' => max( 0, (int) $attempts ),
		];

		update_option( self::OPTION_QUEUE, array_slice( $queue, -self::MAX_QUEUE_SIZE ), false );
	}

	private static function get_queue() {
		$queue = get_option( self::OPTION_QUEUE, [] );
		return is_array( $queue ) ? $queue : [];
	}

}
