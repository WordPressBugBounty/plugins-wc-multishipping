<?php


namespace WCMultiShipping\inc\front\pickup\abstract_classes;


abstract class abstract_pickup_widget {
	const PICKUP_LOCATION_SESSION_VAR_NAME = '';

	const SHIPPING_PROVIDER_ID = '';

	abstract protected static function get_order_class();

	abstract protected function get_pickup_point();

	abstract protected static function is_shipping_method_enabled();

	public static function register_hooks() {

		$page = new static();

		if ( ! $page::is_shipping_method_enabled() )
			return;

		add_filter( 'woocommerce_shipping_methods', [ $page, 'add_wms_shipping_methods' ] );

		add_action( 'woocommerce_after_shipping_rate', [ $page, 'add_widget_pickup_point' ], 10, 2 );

		add_action( 'wp_ajax_wms_get_pickup_point', [ $page, 'get_pickup_point' ] );
		add_action( 'wp_ajax_nopriv_wms_get_pickup_point', [ $page, 'get_pickup_point' ] );

		add_action( 'wp_ajax_wms_select_pickup_point', [ $page, 'select_pickup_point' ] );
		add_action( 'wp_ajax_nopriv_wms_select_pickup_point', [ $page, 'select_pickup_point' ] );
		add_action( 'wp_ajax_wms_clear_pickup_point', [ $page, 'clear_pickup_point' ] );
		add_action( 'wp_ajax_nopriv_wms_clear_pickup_point', [ $page, 'clear_pickup_point' ] );

		add_filter( 'woocommerce_order_button_html', [ $page, 'prevent_place_order_button' ], 10, 2 );

		add_action( 'woocommerce_checkout_order_created', [ $page, 'apply_pickup_address' ], 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', [ $page, 'apply_pickup_address' ], 20, 1 );

		add_filter( 'woocommerce_cart_shipping_packages', [ $page, 'add_consigne_package_context' ], PHP_INT_MAX );
		add_action( 'woocommerce_store_api_cart_errors', [ $page, 'validate_consigne_packages' ], 10, 1 );
		add_action( 'woocommerce_after_checkout_validation', [ $page, 'prevent_checkout_process' ], 10, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', [ $page, 'prevent_checkout_process' ], 10, 2 );

		add_action( 'woocommerce_order_status_processing', [ $page, 'save_pickup_info' ], 10, 1 );
		add_action( 'woocommerce_checkout_order_processed', [ $page, 'save_pickup_info' ], 10, 1 );
		add_action( 'woocommerce_checkout_order_created', [ $page, 'apply_pickup_address' ], 10, 1 );

		add_action( 'woocommerce_store_api_checkout_order_processed', [ $page, 'save_pickup_info' ], 30, 1 );

		add_action( 'init', [ $page, 'register_wms_post_statuses' ] );
		add_filter( 'wc_order_statuses', [ $page, 'register_wms_order_statuses' ] );
	}

	public function add_wms_shipping_methods( $shipping_methods ) {
		$shipping_methods_class = static::get_shipping_methods_class();

		$provider_shipping_methods = $shipping_methods_class::load_shipping_methods();

		foreach ( $provider_shipping_methods as $one_shipping_method ) {
			$shipping_methods[ $one_shipping_method::ID ] = get_class( $one_shipping_method );
		}

		return $shipping_methods;
	}


	public function select_pickup_point() {

		if ( 1 !== wp_verify_nonce( wms_get_var( 'cmd', 'wms_nonce', '' ), 'wms_pickup_selection' ) )
			wp_die( 'Invalid nonce' );

		$pickup_id = wms_get_var( 'cmd', 'pickup_id', '' );
		$pickup_name = wms_get_var( 'string', 'pickup_name', '' );
		$pickup_address = wms_get_var( 'string', 'pickup_address', '' );
		$pickup_city = wms_get_var( 'string', 'pickup_city', '' );
		$pickup_zip_code = wms_get_var( 'cmd', 'pickup_zipcode', '' );
		$pickup_country = wms_get_var( 'cmd', 'pickup_country', 'FR' );
		$pickup_provider = wms_get_var( 'cmd', 'pickup_provider', '' );

		if( $pickup_provider != static::SHIPPING_PROVIDER_ID ) {
			return;
		}

		if ( strlen( 4 == $pickup_zip_code ) )
			$pickup_country = "0" . strval( $pickup_zip_code );

		$shipping_method_name   = '';
		if ( 'chronopost' === static::SHIPPING_PROVIDER_ID && WC()->cart ) {
			$shipping = WC()->shipping();
			if ( $shipping && empty( $shipping->get_packages() ) ) {
				$shipping->calculate_shipping( WC()->cart->get_shipping_packages() );
			}
		}
		$chosen_shipping_methods = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : [];
		$chosen_shipping_methods = static::active_package_rates( $chosen_shipping_methods );
		if ( ! empty( $chosen_shipping_methods ) && is_array( $chosen_shipping_methods ) ) {
			$selected_shipping_method_value = reset( $chosen_shipping_methods );
			if ( ! empty( $selected_shipping_method_value ) ) {
				$shipping_method_name = explode( ":", $selected_shipping_method_value )[0];
			}
		}

		$lookup_rate = wms_get_var( 'string', 'shipping_method_id', '' );
		if ( ! is_string( $lookup_rate ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Please select a pick-up point', 'wc-multishipping' ) ] );
			return;
		}
		if ( 'chronopost' !== static::SHIPPING_PROVIDER_ID && '' !== $lookup_rate ) {
			$posted_method = explode( ':', $lookup_rate )[0];
			$order_class   = static::get_order_class();
			if ( ! in_array( $posted_method, $order_class::ID_SHIPPING_METHODS_RELAY, true ) ) {
				wp_send_json( [ 'error' => true, 'error_message' => __( 'Please select a pick-up point', 'wc-multishipping' ) ] );
				return;
			}
			$shipping_method_name = $posted_method;
		}
		if ( 'chronopost' !== static::SHIPPING_PROVIDER_ID && '' === $lookup_rate ) {
			$order_class = static::get_order_class();
			if ( ! in_array( $shipping_method_name, $order_class::ID_SHIPPING_METHODS_RELAY, true ) ) {
				wp_send_json( [ 'error' => true, 'error_message' => __( 'Please select a pick-up point', 'wc-multishipping' ) ] );
				return;
			}
		}
		$active_rate = ! empty( $chosen_shipping_methods ) ? (string) reset( $chosen_shipping_methods ) : '';
		$lookup_method = explode( ':', $lookup_rate )[0];
		if ( 'chronopost' === static::SHIPPING_PROVIDER_ID
			&& ( in_array( $lookup_method, [ 'chronopost_relais', 'chronopost_consigne' ], true )
				|| in_array( $shipping_method_name, [ 'chronopost_relais', 'chronopost_consigne' ], true ) ) ) {
			$packages = static::current_pickup_packages();
			$first_package = reset( $packages );
			$rate_unavailable = is_array( $first_package ) && isset( $first_package['rates'] )
				&& ! isset( $first_package['rates'][ $active_rate ] );
			if ( $rate_unavailable || '' === $lookup_rate || ( false !== strpos( $lookup_rate, ':' ) && $lookup_rate !== $active_rate ) ) {
				wp_send_json( [ 'error' => true, 'error_message' => __( 'Please select a pick-up point', 'wc-multishipping' ) ] );
				return;
			}
			$shipping_method_name = $lookup_method;
		}

		if ( 'chronopost' === static::SHIPPING_PROVIDER_ID && 'chronopost_consigne' === $shipping_method_name ) {
			$point = static::verify_consigne_point( wms_get_var( 'string', 'pickup_proof', '' ), $active_rate, $pickup_id );
			if ( ! is_array( $point ) ) {
				wp_send_json( [ 'error' => true, 'error_message' => __( 'Please search again and select a pick-up point', 'wc-multishipping' ) ] );
				return;
			}
			$pickup_name = $point['name'] ?? '';
			$pickup_address = $point['address'] ?? '';
			$pickup_city = $point['city'] ?? '';
			$pickup_zip_code = $point['zip_code'] ?? '';
			$pickup_country = $point['country'] ?? '';
		}

		$pickup_info = [ 
			'pickup_id'       => $pickup_id,
			'pickup_name'     => $pickup_name,
			'pickup_address'  => $pickup_address,
			'pickup_city'     => $pickup_city,
			'pickup_zipcode'  => $pickup_zip_code,
			'pickup_country'  => $pickup_country,
			'pickup_provider' => $pickup_provider,
			'shipping_method' => $shipping_method_name,
			'shipping_rate'   => (string) ( $lookup_rate ?: ( $selected_shipping_method_value ?? '' ) ),
		];

		if ( empty( $pickup_id ) || empty( $pickup_name ) || empty( $pickup_address ) || empty( $pickup_city ) || empty( $pickup_zip_code ) || empty( $pickup_country ) ) {
			wp_send_json( [ 
				'error' => true,
				'error_message' => __( 'A parameter is missing', 'wc-multishipping' ),
			] );
		}

		WC()->session->set( static::PICKUP_LOCATION_SESSION_VAR_NAME, $pickup_info );

		wp_send_json( static::pickup_saved_response( $pickup_info ) );
	}

	protected static function pickup_saved_response( $pickup_info ) {
		return [ 'error' => false, 'error_message' => '' ];
	}

	protected static function pickup_matches_rate( $pickup, $method, $rate ) {
		$saved = $pickup['shipping_rate'] ?? '';
		if ( in_array( $method, [ 'chronopost_relais', 'chronopost_consigne' ], true ) ) {
			return $saved === $rate;
		}
		return 'mondial_relay' !== static::SHIPPING_PROVIDER_ID || false === strpos( $saved, ':' ) || $saved === $rate;
	}

	public function clear_pickup_point() {

		if ( 1 !== wp_verify_nonce( wms_get_var( 'cmd', 'wms_nonce', '' ), 'wms_pickup_selection' ) )
			wp_die( 'Invalid nonce' );

		$pickup_provider = wms_get_var( 'cmd', 'pickup_provider', '' );

		if ( empty( $pickup_provider ) || $pickup_provider !== static::SHIPPING_PROVIDER_ID ) {
			return;
		}

		$session = WC()->session;
		if ( $session ) {
			$session->set( static::PICKUP_LOCATION_SESSION_VAR_NAME, null );
		}

		wp_send_json( [
			'error' => false,
			'error_message' => '',
		] );
	}

	public static function add_widget_pickup_point( $method, $index ) {

		if ( ! is_checkout() )
			return;

		$order_class = static::get_order_class();

		$method_id = $method->get_id();
		$method_id = substr( $method_id, 0, strpos( $method_id, ':' ) );
		$available_relay_shipping_methods = $order_class::ID_SHIPPING_METHODS_RELAY;
		if ( ! in_array( $method_id, $available_relay_shipping_methods ) )
			return;


		$wc_session = WC()->session;
		if ( in_array( $method_id, [ 'chronopost_relais', 'chronopost_consigne' ], true )
			&& ( $wc_session->chosen_shipping_methods[ $index ] ?? '' ) !== $method->get_id() ) {
			return;
		}
		$selected_rates = static::active_package_rates( $wc_session->chosen_shipping_methods );
		reset( $selected_rates );
		if ( in_array( $method_id, [ 'chronopost_relais', 'chronopost_consigne' ], true )
			&& (string) $index !== (string) key( $selected_rates ) ) {
			echo '<p class="wms-pickup-package-unavailable">' . esc_html__( 'Chronopost pickup selection is available only for the first shipping package. Please choose another delivery method for this package.', 'wc-multishipping' ) . '</p>';
			return;
		}
		$chosen_shipping_methods = substr( $wc_session->chosen_shipping_methods[ $index ], 0, strpos( $wc_session->chosen_shipping_methods[ $index ], ':' ) );

		if ( ! in_array( $chosen_shipping_methods, $available_relay_shipping_methods ) || $chosen_shipping_methods != $method_id ) {
			return;
		}

		wp_enqueue_script( 'backbone-modal', WMS_PLUGINS_URL . '/woocommerce/assets/js/admin/backbone-modal.js', [ 'jquery', 'wp-util', 'backbone' ] );

		global $woocommerce;
		$countries_obj = new \WC_Countries();
		$countries = $countries_obj->__get( 'countries' );

		$pickup_info = WC()->session->get( static::PICKUP_LOCATION_SESSION_VAR_NAME );
		if ( ! static::pickup_matches_rate( $pickup_info, $method_id, $method->get_id() ) ) {
			$pickup_info = [];
		}


		$map_to_use = get_option( 'wms_' . static::SHIPPING_PROVIDER_ID . '_section_pickup_points_map_type', 'openstreetmap' );

		if ( 'mondial_relay_map' == $map_to_use && static::SHIPPING_PROVIDER_ID == 'mondial_relay' ) {

			$modal_id = 'wms_pickup_open_modal_mondial_relay';
			include WMS_SHARED_PARTIALS . 'pickups' . DS . 'mondial_relay' . DS . 'widget.php';
		} else if ( 'openstreetmap' == $map_to_use ) {

			$modal_id = 'wms_pickup_open_modal_openstreetmap';
			include WMS_SHARED_PARTIALS . 'pickups' . DS . 'openstreetmap' . DS . 'widget.php';
		} else {

			$google_maps_api_key = get_option( 'wms_' . static::SHIPPING_PROVIDER_ID . '_section_pickup_points_google_maps_api_key' );
			if ( ! empty( $google_maps_api_key ) ) {

				$modal_id = 'wms_pickup_open_modal_google_maps';
				include WMS_SHARED_PARTIALS . 'pickups' . DS . 'google_maps' . DS . 'widget.php';
			} else {
				if ( current_user_can( 'administrator' ) ) {
					echo '<div id="wms_google_maps_issue">' . sprintf( __( 'Can\'t display the pick up selection button. No Google Maps Api Key set in your %s plugin configuration.', 'wc-multishipping' ), static::SHIPPING_PROVIDER_NAME ) . '</div>';
					echo '<div id="wms_google_maps_access_config"><a href="' . admin_url( 'admin.php?page=wc-settings&tab=' . static::SHIPPING_PROVIDER_ID ) . '" >' . __( 'Access configuration', 'wc-multishipping' ) . '</a></div>';
				} else {
					echo '<div id="wms_google_maps_issue">' . sprintf( __( 'Can\'t display the pick up selection button. No Google Maps Api Key set in the %s plugin configuration. Please contact the website admin.', 'wc-multishipping' ), static::SHIPPING_PROVIDER_NAME ) . '</div>';
				}

				return;
			}
		}
	}

	public function save_pickup_info( $order_id ) {

		if ( ! is_int( $order_id ) )
			$order_id = $order_id->get_id();

		$order_class = static::get_order_class();

		$method_id = $order_class::get_shipping_method_name( wc_get_order( $order_id ) );
		$available_relay_shipping_methods = $order_class::ID_SHIPPING_METHODS_RELAY;
		if ( ! in_array( $method_id, $available_relay_shipping_methods ) )
			return;

		$session = WC()->session;
		if ( ! $session )
			return;

		$pickup_info = $session->get( static::PICKUP_LOCATION_SESSION_VAR_NAME );
		if ( empty( $pickup_info ) )
			return;
		if ( isset( $pickup_info['shipping_method'] ) && $pickup_info['shipping_method'] !== $method_id )
			return;

		array_walk(
			$pickup_info, function ($one_info) {
				esc_sql( wms_display_value( $one_info ) );
			}
		);

		$order = wc_get_order( $order_id );
		$order->update_meta_data( $order_class::PICKUP_INFO_META_KEY, $pickup_info );
		$order->save();

		if($order->status == 'processing') {
			WC()->session->set( static::PICKUP_LOCATION_SESSION_VAR_NAME, null );
		}
	}

	public function prevent_place_order_button( $order_button ) {
		$order_class = static::get_order_class();

		if ( ! WC()->cart->needs_shipping() ) {
			return $order_button;
		}

		$selected_shipping_method = WC()->session->get( 'chosen_shipping_methods' );
		$selected_shipping_method = static::active_package_rates( $selected_shipping_method );
		if ( empty( $selected_shipping_method ) || ! is_array( $selected_shipping_method ) ) {
			return $order_button;
		}

		$selected_shipping_method_value = reset( $selected_shipping_method );
		$method_id = '';
		if ( false !== strpos( $selected_shipping_method_value, ':' ) ) {
			$method_id = substr( $selected_shipping_method_value, 0, strpos( $selected_shipping_method_value, ':' ) );
		}

		if ( empty( $method_id ) || ! in_array( $method_id, $order_class::ID_SHIPPING_METHODS_RELAY ) ) {
			return $order_button;
		}

		$pickup_info     = WC()->session->get( static::PICKUP_LOCATION_SESSION_VAR_NAME );
		$has_valid_pickup = ! empty( $pickup_info );
		if ( $has_valid_pickup && isset( $pickup_info['shipping_method'] ) ) {
			if ( $pickup_info['shipping_method'] !== $method_id ) {
				$has_valid_pickup = false;
			}
		} elseif ( $has_valid_pickup && ! isset( $pickup_info['shipping_method'] ) ) {
			if ( 'chronopost_consigne' === $method_id || strpos( $method_id, $pickup_info['pickup_provider'] ) === false ) {
				$has_valid_pickup = false;
			}
		}

		if ( ! static::pickup_matches_rate( $pickup_info, $method_id, $selected_shipping_method_value ) ) {
			$has_valid_pickup = false;
		}

		if ( $has_valid_pickup ) {
			return $order_button;
		}

		$textButton = esc_html__( 'Please select a pick-up point', 'wc-multishipping' );

		return '<button type="submit" disabled class="button alt" name="woocommerce_checkout_place_order" id="place_order">' . wms_display_value( $textButton ) . '</button>';
	}

	public static function sign_consigne_point( $rate, array $point ) {
		$session = WC()->session;
		if ( ! $session || ! $session->get_customer_id() ) { return ''; }
		$payload = base64_encode( wp_json_encode( [ 'rate' => $rate, 'point' => $point, 'tick' => (int) wp_nonce_tick( 'wms_consigne_lookup' ) ] ) );
		$signature = hash_hmac( 'sha256', $session->get_customer_id() . '|' . $payload, wp_salt( 'nonce' ) );
		return $payload . '.' . $signature;
	}

	public static function verify_consigne_point( $proof, $rate, $id ) {
		$session = WC()->session;
		if ( ! is_string( $proof ) || strlen( $proof ) > 8192 || ! $session || ! $session->get_customer_id() ) { return null; }
		$parts = explode( '.', $proof );
		if ( count( $parts ) !== 2 || ! hash_equals( hash_hmac( 'sha256', $session->get_customer_id() . '|' . $parts[0], wp_salt( 'nonce' ) ), $parts[1] ) ) { return null; }
		$data = json_decode( base64_decode( $parts[0], true ), true );
		$tick = (int) wp_nonce_tick( 'wms_consigne_lookup' );
		if ( ! is_array( $data ) || ! in_array( $data['tick'] ?? null, [ $tick, $tick - 1 ], true )
			|| ( $data['rate'] ?? '' ) !== $rate || ! is_array( $data['point'] ?? null )
			|| (string) ( $data['point']['id'] ?? '' ) !== (string) $id ) { return null; }
		return $data['point'];
	}

	public static function current_pickup_packages() {
		$shipping = WC()->shipping();
		$packages = $shipping ? $shipping->get_packages() : [];
		return ! empty( $packages ) ? $packages : ( WC()->cart ? WC()->cart->get_shipping_packages() : [] );
	}

	public static function active_package_rates( $rates ) {
		if ( 'chronopost' !== static::SHIPPING_PROVIDER_ID || ! is_array( $rates ) ) {
			return $rates;
		}
		$active = [];
		foreach ( static::current_pickup_packages() as $key => $package ) {
			$active[ $key ] = $rates[ $key ] ?? '';
		}
		return $active;
	}

	public function add_consigne_package_context( $packages ) {
		if ( 'chronopost' === static::SHIPPING_PROVIDER_ID && is_array( $packages ) ) {
			foreach ( $packages as &$package ) {
				$package['wms_consigne_single_package'] = 1 === count( $packages );
			}
			unset( $package );
		}
		return $packages;
	}

	public function validate_consigne_packages( $errors = null ) {
		$selected_shipping_method = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : [];
		$selected_shipping_method = static::active_package_rates( $selected_shipping_method );
		if ( ! is_array( $selected_shipping_method ) ) { return; }

		$packages = static::current_pickup_packages();
		if ( 'chronopost' === static::SHIPPING_PROVIDER_ID && count( $packages ) > 1 ) {
			foreach ( $packages as $package_key => $package ) {
				$rate = $selected_shipping_method[ $package_key ] ?? '';
				if ( is_string( $rate ) && 'chronopost_consigne' === explode( ':', $rate )[0] ) {
					$message = __( 'Chronopost Consigne is unavailable for orders with multiple shipping packages. Please choose another shipping method.', 'wc-multishipping' );
					if ( $errors ) {
						$errors->add( 'validation', $message );
						return;
					}
					throw new \Exception( $message );
				}
			}
		}

	}

	public function prevent_checkout_process( $fields = [], $errors = null ) {
	
		if ( ! WC()->cart->needs_shipping() ) {
			return;
		}

		$selected_shipping_method = WC()->session->get( 'chosen_shipping_methods' );
		$selected_shipping_method = static::active_package_rates( $selected_shipping_method );
		if ( empty( $selected_shipping_method ) || ! is_array( $selected_shipping_method ) ) {
			return;
		}

		$this->validate_consigne_packages( $errors );

		$selected_shipping_method_value = reset( $selected_shipping_method );
		$selected_shipping_method_name = explode( ':', $selected_shipping_method_value )[0];

		$order_class = static::get_order_class();
		if ( empty( $selected_shipping_method_name ) || ! in_array( $selected_shipping_method_name, $order_class::ID_SHIPPING_METHODS_RELAY ) ) {
			return;
		}

		$pickup_info      = WC()->session->get( static::PICKUP_LOCATION_SESSION_VAR_NAME );
		$has_valid_pickup = ! empty( $pickup_info );
		if ( $has_valid_pickup && isset( $pickup_info['shipping_method'] ) ) {
			if ( $pickup_info['shipping_method'] !== $selected_shipping_method_name ) {
				$has_valid_pickup = false;
			}
		} elseif ( $has_valid_pickup && ! isset( $pickup_info['shipping_method'] ) ) {
			if ( 'chronopost_consigne' === $selected_shipping_method_name || strpos( $selected_shipping_method_name, $pickup_info['pickup_provider'] ) === false ) {
				$has_valid_pickup = false;
			}
		}

		if ( ! static::pickup_matches_rate( $pickup_info, $selected_shipping_method_name, $selected_shipping_method_value ) ) {
			$has_valid_pickup = false;
		}

		if ( ! $has_valid_pickup ) {
			if ( $errors ) {
				$errors->add( 'validation', esc_html__( 'Please select a pick-up point', 'wc-multishipping' ) );
			} else {
				throw new \Exception( esc_html__( 'Please select a pick-up point', 'wc-multishipping' ) );
			}
		}
	}

	public function apply_pickup_address( $order ) {

		$order_class = static::get_order_class();
		if ( ! $order_class::is_wms_shipping_method( $order ) )
			return;


		$pickup_data = WC()->session->get( static::PICKUP_LOCATION_SESSION_VAR_NAME );

		$order->set_shipping_company( $pickup_data['pickup_name'] );
		$order->set_shipping_address_1( $pickup_data['pickup_address'] );
		$order->set_shipping_address_2( '' );
		$order->set_shipping_postcode( $pickup_data['pickup_zipcode'] );
		$order->set_shipping_city( $pickup_data['pickup_city'] );
		$order->set_shipping_country( $pickup_data['pickup_country'] );

		$order->save();
	}

	public function register_wms_post_statuses() {
		$order_class = static::get_order_class();

		register_post_status( $order_class::WC_WMS_TRANSIT, [ 
			'label' => $order_class::WC_WMS_TRANSIT_LABEL,
			'public' => true,
			'show_in_admin_status_list' => true,
			'show_in_admin_all_list' => true,
			'exclude_from_search' => false,
			'label_count' => _n_noop(
				'In-Transit <span class="count">(%s)</span>',
				'In-Transit <span class="count">(%s)</span>',
				'wc-multishipping'
			),
		] );
		register_post_status( $order_class::WC_WMS_DELIVERED, [ 
			'label' => $order_class::WC_WMS_DELIVERED_LABEL,
			'public' => true,
			'show_in_admin_status_list' => true,
			'show_in_admin_all_list' => true,
			'exclude_from_search' => false,
			'label_count' => _n_noop(
				$order_class::WC_WMS_DELIVERED_LABEL . ' <span class="count">(%s)</span>',
				$order_class::WC_WMS_DELIVERED_LABEL . ' <span class="count">(%s)</span>',
				'wc-multishipping'
			),
		] );
		register_post_status( $order_class::WC_WMS_ANOMALY, [ 
			'label' => $order_class::WC_WMS_ANOMALY_LABEL,
			'public' => true,
			'show_in_admin_status_list' => true,
			'show_in_admin_all_list' => true,
			'exclude_from_search' => false,
			'label_count' => _n_noop(
				$order_class::WC_WMS_ANOMALY_LABEL . ' <span class="count">(%s)</span>',
				$order_class::WC_WMS_ANOMALY_LABEL . ' <span class="count">(%s)</span>',
				'wc-multishipping'
			),
		] );
		register_post_status( $order_class::WC_WMS_READY_TO_SHIP, [ 
			'label' => $order_class::WC_WMS_READY_TO_SHIP_LABEL,
			'public' => true,
			'show_in_admin_status_list' => true,
			'show_in_admin_all_list' => true,
			'exclude_from_search' => false,
			'label_count' => _n_noop(
				$order_class::WC_WMS_READY_TO_SHIP_LABEL . ' <span class="count">(%s)</span>',
				$order_class::WC_WMS_READY_TO_SHIP_LABEL . ' <span class="count">(%s)</span>',
				'Ready to ship <span class="count">(%s)</span>',
				'wc-multishipping'
			),
		] );
	}

	public function register_wms_order_statuses( $woo_statuses ) {
		$order_class = static::get_order_class();

		$new_statuses = [];
		$new_statuses[ $order_class::WC_WMS_TRANSIT ] = __( $order_class::WC_WMS_TRANSIT_LABEL, 'wc-multishipping' );
		$new_statuses[ $order_class::WC_WMS_DELIVERED ] = __( $order_class::WC_WMS_DELIVERED_LABEL, 'wc-multishipping' );
		$new_statuses[ $order_class::WC_WMS_ANOMALY ] = __( $order_class::WC_WMS_ANOMALY_LABEL, 'wc-multishipping' );
		$new_statuses[ $order_class::WC_WMS_READY_TO_SHIP ] = __( $order_class::WC_WMS_READY_TO_SHIP_LABEL, 'wc-multishipping' );

		return array_merge( $woo_statuses, $new_statuses );
	}
}
