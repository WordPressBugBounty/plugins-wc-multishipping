<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_settings;
use WCMultiShipping\inc\admin\classes\mondial_relay\mondialrelay_api_helper;
use WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry;
use WCMultiShipping\inc\admin\partials\settings\wms_partial_settings_button;

class mondial_relay_settings extends abstract_settings {
	const CONFIG_FILE = WMS_RESOURCES . 'mondial_relay' . DS . 'option_settings.json';

	const SHIPPING_METHOD_ID = 'mondial_relay';
	const SHIPPING_METHOD_DISPLAYED_NAME = 'Mondial Relay';
	const ACCOUNT_DOCUMENTATION_URL = 'https://www.wcmultishipping.com/installer-mondial-relay-woocommerce#configurer';

	public function __construct() {
		add_action( 'admin_init', [ self::class, 'load_connection_translations' ] );
		add_filter( 'woocommerce_settings_tabs_array', [ $this, 'add_settings_tab' ], 50 );
		add_action( 'woocommerce_settings_tabs_' . self::SHIPPING_METHOD_ID, [ $this, 'settings_tab' ] );
		add_action( 'woocommerce_update_options_' . self::SHIPPING_METHOD_ID, [ $this, 'update_settings' ] );
		new wms_partial_settings_button();

		add_action( 'wp_ajax_wms_mondial_relay_test_credentials', [ $this, 'wms_mondial_relay_test_credentials_ajax' ] );
		add_action( 'wp_ajax_wms_mondial_relay_log_export', [ $this, 'wms_export_log' ] );
	}

	public static function load_connection_translations() {
		$locale = determine_locale();
		if ( 'fr' === substr( $locale, 0, 2 ) ) {
			get_translations_for_domain( 'wc-multishipping' );
			load_textdomain( 'wc-multishipping', WMS_RESOURCES . 'mondial_relay/translations/wc-multishipping-fr_FR.mo', $locale );
		}
	}

	public static function settings_tab() {
		self::load_connection_translations();
		wp_enqueue_script( 'wms_mondial_relay_settings', WMS_ADMIN_JS_URL . 'mondial_relay/mondial_relay_woocommerce_settings.js?t=' . time(), [ 'jquery' ] );
		wp_localize_script( 'wms_mondial_relay_settings', 'wmsSettings', [ 
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'credentialsNonce' => wp_create_nonce( 'wms_mondial_relay_credentials' ),
			'settings_nonce' => wp_create_nonce( self::SETTINGS_NONCE_ACTION ),
		] );
		wp_enqueue_style( 'wms_mondial_relay_settings', WMS_ADMIN_CSS_URL . 'mondial_relay/mondial_relay_woocommerce_settings.min.css?t=' . time() );
		$settings = self::get_settings();
		$connection_ids = [
			'wms_mondial_relay_customer_code',
			'wms_mondial_relay_private_key',
			'wms_mondial_relay_brand_code',
			'wms_mondial_relay_account_test_credentials',
			'wms_mondial_relay_v2_enabled',
			'wms_mondial_relay_v2_environment',
			'wms_mondial_relay_v2_customer_id',
			'wms_mondial_relay_v2_login',
			'wms_mondial_relay_v2_password',
		];
		$connection_fields = [];
		$global_fields = [];
		$pickup_fields = [];
		$remaining_fields = [];
		$group = 'remaining';
		foreach ( $settings as $field ) {
			$id = isset( $field['id'] ) ? $field['id'] : '';
			if ( 'wms_mondial_relay_section_global_configuration' === $id && 'title' === $field['type'] ) {
				$group = 'global';
			}
			if ( 'wms_mondial_relay_section_account_information' === $id ) {
				$group = 'title' === $field['type'] ? 'connection' : 'remaining';
				continue;
			}
			if ( in_array( $id, $connection_ids, true ) ) {
				$connection_fields[ $id ] = $field;
				continue;
			}
			if ( 'wms_mondial_relay_section_pickup_points' === $id && 'title' === $field['type'] ) {
				$group = 'pickup';
			}
			if ( 'connection' === $group ) {
				$connection_fields[ $id ?: 'extra_' . count( $connection_fields ) ] = $field;
			} elseif ( 'global' === $group ) {
				$global_fields[] = $field;
			} elseif ( 'pickup' === $group ) {
				$pickup_fields[] = $field;
			} elseif ( 'remaining' === $group ) {
				$remaining_fields[] = $field;
			}
			if ( 'wms_mondial_relay_section_global_configuration' === $id && 'sectionend' === $field['type'] ) {
				$group = 'remaining';
			}
			if ( 'wms_mondial_relay_section_pickup_points' === $id && 'sectionend' === $field['type'] ) {
				$group = 'remaining';
			}
		}

		woocommerce_admin_fields( $global_fields );
		$connection_fields['wms_mondial_relay_brand_code']['desc'] = '';
		$connection_fields['wms_mondial_relay_private_key']['type'] = 'password';
		$connection_fields['wms_mondial_relay_private_key']['value'] = '';
		$connection_fields['wms_mondial_relay_private_key']['desc'] = __( 'Leave blank to keep the saved value.', 'wc-multishipping' );
		$connection_fields['wms_mondial_relay_private_key']['custom_attributes'] = [
			'autocomplete' => 'new-password',
			'data-has-saved-secret' => get_option( 'wms_mondial_relay_private_key', '' ) ? 'yes' : 'no',
		];
		if ( isset( $connection_fields['wms_mondial_relay_v2_password'] ) ) {
			$connection_fields['wms_mondial_relay_v2_password']['desc'] = __( 'Leave blank to keep the saved value.', 'wc-multishipping' );
			$connection_fields['wms_mondial_relay_v2_password']['custom_attributes']['data-has-saved-secret'] = '' !== (string) get_option( 'wms_mondial_relay_v2_password', '' ) ? 'yes' : 'no';
		}
		foreach ( [
			'v2_customer_id' => __( 'Brand identifier', 'wc-multishipping' ),
			'v2_login' => __( 'Connection login', 'wc-multishipping' ),
			'v2_password' => __( 'Password', 'wc-multishipping' ),
		] as $key => $title ) {
			if ( isset( $connection_fields[ 'wms_mondial_relay_' . $key ] ) ) {
				$connection_fields[ 'wms_mondial_relay_' . $key ]['title'] = $title;
			}
		}
		$connection_fields['wms_mondial_relay_account_test_credentials']['desc'] = '';
		$connection_fields['wms_mondial_relay_account_test_credentials']['title'] = __( 'Verify access', 'wc-multishipping' );
		$v2_enabled_field = $connection_fields['wms_mondial_relay_v2_enabled'] ?? null;
		unset( $connection_fields['wms_mondial_relay_v2_enabled'] );
		$test_field = $connection_fields['wms_mondial_relay_account_test_credentials'];
		unset( $connection_fields['wms_mondial_relay_account_test_credentials'] );
		$v1_fields = array_diff_key( $connection_fields, array_flip( [
			'wms_mondial_relay_v2_enabled',
			'wms_mondial_relay_v2_environment',
			'wms_mondial_relay_v2_customer_id',
			'wms_mondial_relay_v2_login',
			'wms_mondial_relay_v2_password',
		] ) );
		$v2_fields = array_intersect_key( $connection_fields, array_flip( [
			'wms_mondial_relay_v2_enabled',
			'wms_mondial_relay_v2_environment',
			'wms_mondial_relay_v2_customer_id',
			'wms_mondial_relay_v2_login',
			'wms_mondial_relay_v2_password',
		] ) );
		require WMS_PARTIALS . 'settings/mondial_relay_connection.php';
		woocommerce_admin_fields( $pickup_fields );
		woocommerce_admin_fields( $remaining_fields );
	}

	public static function get_settings() {
		$first_status = [ '' => __( 'Do not change status', 'wc-multishipping' ) ];
		$all_status = array_unique( array_merge( $first_status, wc_get_order_statuses() ) );

		$wc_status = array_filter( $all_status, function ($one_value) {
			return false === strpos( $one_value, 'Colissimo' );
		} );

		$value = get_option( 'wms_mondial_relay_enable', 'yes' );
		$price_before_discount = get_option( 'wms_mondial_relay_price_before_discount', 'yes' );
		$has_saved_private_key = '' !== trim( (string) get_option( 'wms_mondial_relay_private_key', '' ) );

		$config_fields = [ 
			[ 
				"id" => "wms_mondial_relay_section_global_configuration",
				"type" => "title",
				"title" => __( "Global configuration", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_enable",
				"type" => "checkbox",
				"title" => __( "Enable this shipping method?", "wc-multishipping" ),
				"class" => "",
				"value" => $value,
			],
			[ 
				"id" => "wms_mondial_relay_section_global_configuration",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_account_information",
				"type" => "title",
				"title" => __( "Account information", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_customer_code",
				"type" => "text",
				"title" => __( "Customer Code", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_private_key",
				"type" => "text",
				"title" => __( "Private Key", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_brand_code",
				"type" => "text",
				"title" => __( "Brand Code", "wc-multishipping" ),
				"class" => "",
				"default" => "",
				"desc" => self::get_account_documentation_html(),
			],
			[ 
				"id" => "wms_mondial_relay_account_test_credentials",
				"type" => "button",
				"title" => __( "Test Mondial Relay credentials", "wc-multishipping" ),
				"class" => "button-secondary",
				"default" => "",
				"desc" => __( 'This button only tests API V1 pickup-point access. API V2 authentication is checked when creating a sandbox shipment.', 'wc-multishipping' ),
			],
			[ 
				"id" => "wms_mondial_relay_section_account_information",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_pickup_points",
				"type" => "title",
				"title" => __( "Pickup Points Map", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_section_pickup_points_map_type",
				"type" => "select",

				"title" => __( "Display pickup points map via  (Pro Version only)", "wc-multishipping" ),
				"class" => "",
				"default" => "mondial_relay_map",
				"options" => [ 
					"openstreetmap" => "OpenStreetMap",
					"google_maps" => "Google Maps",
					"mondial_relay_map" => "Mondial Relay Widget",
				],
				"custom_attributes" => [ 
					"disabled" => "disabled",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_pickup_points_google_maps_api_key",
				"type" => "text",
				"title" => __( "Google Maps API Key (No need to fill this one if you use another solution than Google Maps)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_section_pickup_points",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_label",
				"type" => "title",
				"title" => __( "Label", "wc-multishipping" ),
			],
			[
				'id' => 'wms_mondial_relay_v2_enabled',
				'type' => 'checkbox',
				'title' => __( 'Use API V2 to generate labels', 'wc-multishipping' ),
				'default' => 'no',
				'value' => mondial_relay_api_helper::use_v2_for_labels() ? 'yes' : 'no',
			],
			[
				'id' => 'wms_mondial_relay_v2_environment',
				'type' => 'select',
				'title' => __( 'Environment', 'wc-multishipping' ),
				'default' => 'production',
				'options' => [ 'production' => __( 'Production', 'wc-multishipping' ), 'sandbox' => __( 'Test (sandbox)', 'wc-multishipping' ) ],
				'desc' => __( 'Test labels cannot be used to ship parcels.', 'wc-multishipping' ),
			],
			[
				'id' => 'wms_mondial_relay_v2_customer_id',
				'type' => 'text',
				'title' => __( 'API V2 Customer ID', 'wc-multishipping' ),
				'default' => '',
			],
			[
				'id' => 'wms_mondial_relay_v2_login',
				'type' => 'text',
				'title' => __( 'API V2 Login', 'wc-multishipping' ),
				'default' => '',
			],
			[
				'id' => 'wms_mondial_relay_v2_password',
				'type' => 'password',
				'title' => __( 'API V2 Password', 'wc-multishipping' ),
				'value' => '',
				'default' => '',
				'custom_attributes' => [ 'autocomplete' => 'new-password' ],
				'desc' => __( 'Leave blank to keep the saved password. Enter credentials here rather than sharing them by email.', 'wc-multishipping' ),
			],
			[ 
				"id" => "wms_mondial_relay_label_format",
				"type" => "select",
				"title" => __( "Format", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "A4",
				"options" => [ 
					"A4" => "A4",
					"A5" => "A5",
					"10x15" => "10x15",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_label_generation_status",
				"type" => "multiselect",
				"title" => __( "Automatically generate label on these order status (Pro Version only)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
				"options" => $wc_status,
				"custom_attributes" => [ 
					"disabled" => "disabled",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_label_status_post_generation",
				"type" => "select",
				"title" => __( "Status to set after label generation (Pro version only)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
				"options" => $wc_status,
				"custom_attributes" => [ 
					"disabled" => "disabled",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_label_send_email",
				"type" => "checkbox",
				"title" => __( "Send tracking link via email once the label is generated? (Pro version only)", "wc-multishipping" ),
				"class" => "",
				"custom_attributes" => [ 
					"disabled" => "disabled",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_label",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_shipping",
				"type" => "title",
				"title" => __( "Shipping Methods", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_price_before_discount",
				"type" => "checkbox",
				"title" => __( "Calculate shipping price before applying the discount?", "wc-multishipping" ),
				"class" => "",
				"value" => $price_before_discount,
			],
			[ 
				"id" => "wms_mondial_relay_section_shipping",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_sender_information",
				"type" => "title",
				"title" => __( "Your Sender Address", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_shipper_civility",
				"type" => "select",
				"title" => __( "Civility", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "MLLE",
				"options" => [ 
					"" => "",
					"MLLE" => "MLLE",
					"MR" => "MR",
					"MME" => "MME",
				],
			],
			[ 
				"id" => "wms_mondial_relay_shipper_name",
				"type" => "text",
				"title" => __( "First Name", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_name_2",
				"type" => "text",
				"title" => __( "Last Name", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_address_1",
				"type" => "text",
				"title" => __( "Address", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_address_2",
				"type" => "text",
				"title" => __( "Address 2", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_zip_code",
				"type" => "text",
				"title" => __( "Zip Code", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_city",
				"type" => "text",
				"title" => __( "City", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_country",
				"type" => "single_select_country",
				"title" => __( "Country", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_email",
				"type" => "text",
				"title" => __( "Email", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_phone",
				"type" => "text",
				"title" => __( "Phone", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_shipper_mobile_phone",
				"type" => "text",
				"title" => __( "Mobile Phone", "wc-multishipping" ) . " " . __( "(required)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_section_sender_information",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_parcel",
				"type" => "title",
				"title" => __( "Parcels", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_section_parcel_insurance",
				"type" => "select",
				"title" => __( "Insurance", "wc-multishipping" ),
				"class" => "",
				"default" => "0",
				"options" => [ 
					"Sans assurance",
					"Assurance complémentaire N1",
					"Assurance complémentaire N2",
					"Assurance complémentaire N3",
					"Assurance complémentaire N4",
					"Assurance complémentaire N5",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_parcel_installation_duration",
				"type" => "number",
				"title" => __( "Installation Duration", "wc-multishipping" ),
				"class" => "",
				"default" => "",
				"custom_attributes" => [ 
					"min" => "0",
					"max" => "180",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_parcel_shipping_value",
				"type" => "number",
				"title" => __( "Default Shipping Value (in cents)", "wc-multishipping" ),
				"class" => "",
				"default" => "",
				"custom_attributes" => [ 
					"min" => "0",
					"max" => "9999999",
				],
			],
			[ 
				"id" => "wms_mondial_relay_section_parcel",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_log",
				"type" => "title",
				"title" => __( "Error Logs", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_log_export",
				"type" => "button",
				"title" => __( "Export error logs", "wc-multishipping" ),
				"class" => "button-secondary",
				"default" => "",
			],
			[ 
				"id" => "wms_mondial_relay_section_log",
				"type" => "sectionend",
			],
			[ 
				"id" => "wms_mondial_relay_section_debug",
				"type" => "title",
				"title" => __( "Debug mode", "wc-multishipping" ),
			],
			[ 
				"id" => "wms_mondial_relay_debug_mode",
				"title" => __( "Enable debug mode", "wc-multishipping" ),
				"default" => "1",
				"type" => "select",
				"options" => [ "No", "Yes" ],
			],
			[ 
				"id" => "wms_mondial_relay_section_debug",
				"type" => "sectionend",
			],
		];

		add_filter( 'woocommerce_create_account_default_checked', '__return_true' );


		return apply_filters( 'wc_settings_' . static::SHIPPING_METHOD_ID . '_settings', $config_fields );
	}

	public static function get_account_documentation_html() {
		return sprintf(
			esc_html( "Vous n'avez pas encore de compte ? Vous devez en créer un %s. (Etape 1 de la documentation)" ),
			'<a href="' . esc_url( self::ACCOUNT_DOCUMENTATION_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'ici' ) . '</a>'
		);
	}

	public static function update_settings() {
		$v2_password = isset( $_POST['wms_mondial_relay_v2_password'] ) && is_string( $_POST['wms_mondial_relay_v2_password'] )
			? filter_var( wp_unslash( $_POST['wms_mondial_relay_v2_password'] ), FILTER_UNSAFE_RAW ) : '';
		$v2_password = is_string( $v2_password ) ? $v2_password : '';
		if ( '' === $v2_password ) {
			$v2_password = (string) get_option( 'wms_mondial_relay_v2_password', '' );
		}
		if ( isset( $_POST['wms_mondial_relay_private_key'] ) ) {
			$private_key = sanitize_text_field( wp_unslash( $_POST['wms_mondial_relay_private_key'] ) );

			if ( '' === $private_key ) {
				$_POST['wms_mondial_relay_private_key'] = get_option( 'wms_mondial_relay_private_key', '' );
			}
		}

		$fields = static::get_settings();
		$toggle_present = isset( $_POST['wms_mondial_relay_v2_toggle_present'] ) || isset( $_POST['wms_mondial_relay_v2_enabled'] );
		$disabled = $toggle_present && ( empty( $_POST['wms_mondial_relay_v2_enabled'] ) || 'no' === $_POST['wms_mondial_relay_v2_enabled'] );
		$fields = array_values( array_filter( $fields, static function ( $field ) use ( $toggle_present, $disabled ) {
			if ( ! $toggle_present && 'wms_mondial_relay_v2_enabled' === $field['id'] ) { return false; }
			return ! $disabled || ! in_array( $field['id'], [ 'wms_mondial_relay_v2_customer_id', 'wms_mondial_relay_v2_login', 'wms_mondial_relay_v2_password', 'wms_mondial_relay_v2_environment' ], true );
		} ) );
		if ( $disabled ) { $v2_password = (string) get_option( 'wms_mondial_relay_v2_password', '' ); }
		woocommerce_update_options( $fields );
		update_option( 'wms_mondial_relay_v2_password', $v2_password, false );
	}

	public function wms_mondial_relay_test_credentials_ajax() {
		self::load_connection_translations();
		if ( ! current_user_can( 'administrator' ) ) {
			wp_send_json( [ 'message' => __( 'You are not allowed to verify these credentials.', 'wc-multishipping' ), 'error' => true ], 403 );
		}
		$this->wms_verify_settings_nonce();
		$check_v2 = false;
		$only_v2 = false;
		$only_v2 = isset( $_POST['check_api'] ) && 'v2' === $_POST['check_api'];
		$only_v1 = isset( $_POST['check_api'] ) && 'v1' === $_POST['check_api'];
		$check_v2 = ! $only_v1 && ( $only_v2 || ( isset( $_POST['check_v2'] ) && '1' === $_POST['check_v2'] ) );
		if ( $check_v2 && ! wp_verify_nonce( isset( $_POST['credentials_nonce'] ) && is_string( $_POST['credentials_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['credentials_nonce'] ) ) : '', 'wms_mondial_relay_credentials' ) ) {
			wp_send_json( [ 'message' => __( 'This page has expired. Reload it before verifying your credentials.', 'wc-multishipping' ), 'error' => true ], 403 );
		}
		$private_key = wms_get_var( 'cmd', 'private_key', '' );
		$code_enseigne = wms_get_var( 'cmd', 'code_enseigne', '' );
		if ( '' === $private_key && '1' === wms_get_var( 'cmd', 'use_saved_secret', '' ) ) {
			$private_key = (string) get_option( 'wms_mondial_relay_private_key', '' );
		}
		$missing_credentials = ! $only_v2 && ( '' === trim( (string) $code_enseigne ) || '' === (string) $private_key );
		$response = $only_v2 ? [ 'message' => '', 'error' => false ] : $this->verify_v1_credentials( $code_enseigne, $private_key );
		if ( $check_v2 ) {
			$credentials = [];
			foreach ( [ 'customer_id', 'login', 'password' ] as $key ) {
				$post_key = 'v2_' . $key;
				if ( 'password' === $key ) {
					$posted_value = isset( $_POST[ $post_key ] ) && is_string( $_POST[ $post_key ] ) ? filter_var( wp_unslash( $_POST[ $post_key ] ), FILTER_UNSAFE_RAW ) : '';
				} else {
					$posted_value = isset( $_POST[ $post_key ] ) && is_string( $_POST[ $post_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) ) : '';
				}
				$credentials[ $key ] = is_string( $posted_value ) ? $posted_value : '';
			}
			if ( '' === $credentials['password'] && '1' === wms_get_var( 'cmd', 'use_saved_v2_secret', '' ) ) {
				$credentials['password'] = (string) get_option( 'wms_mondial_relay_v2_password', '' );
			}
			$adapter = new \WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_v2_adapter();
			$environment = isset( $_POST['v2_environment'] ) && 'sandbox' === $_POST['v2_environment'] ? 'sandbox' : 'production';
			$result = $adapter->verify_credentials( $credentials, $environment );
			$expected_state = 'sandbox' === $environment ? 'test' : 'production';
			if ( 'test' === $result['state'] && 'sandbox' === $environment ) {
				$result['message'] = __( 'Test access recognised. Test labels cannot be used to ship parcels. No shipment was created.', 'wc-multishipping' );
			} elseif ( 'production' === $result['state'] && 'sandbox' === $environment ) {
				$result['message'] = __( 'Production access recognised. Select Production or enter your test credentials. No shipment was created.', 'wc-multishipping' );
			}
			$missing_credentials = $missing_credentials || 'incomplete' === $result['state'];
			$response['message'] = $only_v2 ? $result['message'] : 'API V1 : ' . $response['message'] . "\nAPI V2 : " . $result['message'];
			$response['error'] = $response['error'] || $expected_state !== $result['state'];
			$response['v2_state'] = $result['state'];
		}
		$telemetry = [ 'carrier' => 'mondial_relay', 'result' => $response['error'] ? 'error' : 'success' ];
		if ( $response['error'] ) {
			$telemetry['error_category'] = $missing_credentials ? 'missing_credentials' : 'credentials_error';
		}
		wms_telemetry::track( 'carrier_credentials_tested', $telemetry );
		wp_send_json( $response );
	}

	protected function verify_v1_credentials( $code_enseigne, $private_key ) {
		if ( '' === trim( (string) $code_enseigne ) || '' === (string) $private_key ) {
			return [ 'message' => __( 'Credentials not found', 'wc-multishipping' ), 'error' => true ];
		}
		if ( 'BDTEST13' === strtoupper( trim( $code_enseigne ) ) ) {
			return [ 'message' => __( 'Test account detected. Enter your production credentials.', 'wc-multishipping' ), 'error' => true ];
		}
		if ( ! class_exists( 'SoapClient' ) ) {
			return [ 'message' => __( 'The PHP SOAP extension is required to verify API V1 access.', 'wc-multishipping' ), 'error' => true ];
		}
		$params = [ 'Enseigne' => str_pad( $code_enseigne, 8 ), 'Pays' => 'FR', 'Ville' => '', 'CP' => '35000', 'Taille' => '', 'Poids' => '', 'Action' => '', 'RayonRecherche' => '', 'TypeActivite' => '', 'DelaiEnvoi' => '' ];
		$params['Security'] = strtoupper( md5( implode( '', $params ) . $private_key ) );
		$helper = new mondial_relay_api_helper();
		$data = $helper->get_pickup_point( $params );
		if ( isset( $data->STAT ) && '0' === (string) $data->STAT ) {
			mondial_relay_api_helper::remember_verified_credentials( $params['Enseigne'], $private_key );
			return [ 'message' => __( 'These account information are valid', 'wc-multishipping' ), 'error' => false ];
		}
		$error_message = ! empty( $data->error_message ) ? $data->error_message : $helper->get_error_message( $data->STAT ?? '' );
		return [ 'message' => sprintf( __( 'Error with Mondial Relay API: %s', 'wc-multishipping' ), $error_message ), 'error' => true ];
	}
}
