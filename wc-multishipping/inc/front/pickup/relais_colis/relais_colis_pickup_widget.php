<?php

namespace WCMultiShipping\inc\front\pickup\relais_colis;

use WCMultiShipping\inc\admin\classes\relais_colis\relais_colis_api;
use WCMultiShipping\inc\admin\classes\relais_colis\relais_colis_order;
use WCMultiShipping\inc\admin\classes\relais_colis\relais_colis_shipping_methods;
use WCMultiShipping\inc\front\pickup\abstract_classes\abstract_pickup_widget;

class relais_colis_pickup_widget extends abstract_pickup_widget {
	const PICKUP_LOCATION_SESSION_VAR_NAME = 'wms_selected_relais_colis_pickup_info';
	const SHIPPING_PROVIDER_ID = 'relais_colis';
	const SHIPPING_PROVIDER_NAME = 'Relais Colis';
	const SHIPPING_METHOD_ID = 'relais_colis_relay';
	const MAX_WEIGHT_KG = 20;
	const MAX_LOOKUPS_PER_MINUTE = 12;

	public static function register_hooks() {
		parent::register_hooks();
		if ( ! self::is_shipping_method_enabled() ) return;
		$page = new self();
		add_action( 'woocommerce_checkout_create_order', [ $page, 'attach_to_checkout_order' ] );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ $page, 'attach_to_checkout_order' ] );
	}

	public function attach_to_checkout_order( $order ) {
		if ( ! relais_colis_order::is_wms_shipping_method( $order ) ) {
			$order->delete_meta_data( relais_colis_order::PICKUP_INFO_META_KEY );
			return;
		}
		$pickup = WC()->session ? WC()->session->get( self::PICKUP_LOCATION_SESSION_VAR_NAME ) : null;
		if ( $this->is_valid_session_pickup( $pickup ) && $this->matches_order_address( $order, $pickup ) ) {
			$order->update_meta_data( relais_colis_order::PICKUP_INFO_META_KEY, $pickup );
		} else {
			$order->delete_meta_data( relais_colis_order::PICKUP_INFO_META_KEY );
			if ( 'woocommerce_checkout_create_order' === current_filter() ) {
				throw new \Exception( __( 'Choisissez un relais pour l’adresse de cette commande.', 'wc-multishipping' ) );
			}
		}
	}

	private function matches_order_address( $order, $pickup ) {
		$address = $order->get_address( 'shipping' );
		if ( empty( $address['postcode'] ) ) $address = $order->get_address( 'billing' );
		return is_array( $pickup ) && ! empty( $pickup['rc_agency_id'] )
			&& ( $pickup['recipient_postcode'] ?? '' ) === strtoupper( preg_replace( '/\s+/', '', $address['postcode'] ) )
			&& ( $pickup['recipient_city'] ?? '' ) === sanitize_text_field( $address['city'] )
			&& ( $pickup['recipient_country'] ?? '' ) === strtoupper( $address['country'] );
	}

	public static function is_shipping_method_enabled() {
		return 'yes' === get_option( 'wms_relais_colis_enable', 'no' );
	}

	public function get_pickup_point() {
		$this->verify_request();
		if ( self::SHIPPING_PROVIDER_ID !== sanitize_key( wms_get_var( 'cmd', 'shipping_provider', '' ) ) ) {
			return;
		}
		if ( ! $this->is_selected_method() ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Sélectionnez Relais Colis comme mode de livraison.', 'wc-multishipping' ) ] );
		}

		$country = strtoupper( sanitize_text_field( wms_get_var( 'cmd', 'country', '' ) ) );
		$postcode = strtoupper( sanitize_text_field( wms_get_var( 'cmd', 'zipcode', '' ) ) );
		$city = sanitize_text_field( wms_get_var( 'string', 'city', '' ) );
		if ( 'FR' !== $country || ! preg_match( '/^\d{5}$/', $postcode ) || '' === trim( $city ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Saisissez un code postal et une ville en France.', 'wc-multishipping' ) ] );
		}
		if ( ! $this->allow_lookup() ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Patientez un instant avant de relancer la recherche.', 'wc-multishipping' ) ], 429 );
		}
		$destination = $this->get_checkout_destination();
		if ( 'FR' !== $destination['country'] || $postcode !== $destination['postcode'] ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Utilisez le code postal de votre adresse de livraison.', 'wc-multishipping' ) ] );
		}

		$pickups = relais_colis_api::pickups( $postcode, $city, $country );
		if ( is_wp_error( $pickups ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => $pickups->get_error_message() ] );
		}
		if ( ! is_array( $pickups ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Liste des relais indisponible. Réessayez.', 'wc-multishipping' ) ] );
		}
		$pickups = array_map( [ $this, 'normalize_pickup_row' ], $pickups );
		WC()->session->set( 'wms_relais_colis_last_pickup_search', [ 'postcode' => $postcode, 'city' => $city, 'country' => $country ] );

		wp_send_json( [ 'error' => false, 'error_message' => '', 'data' => $pickups ] );
	}

	public function select_pickup_point() {
		if ( self::SHIPPING_PROVIDER_ID !== sanitize_key( wms_get_var( 'cmd', 'pickup_provider', '' ) ) ) return;
		$this->verify_request();
		if ( ! $this->is_selected_method() ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Sélectionnez à nouveau la livraison Relais Colis.', 'wc-multishipping' ) ] );
		}
		if ( ! $this->allow_lookup() ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Patientez un instant avant de choisir un relais.', 'wc-multishipping' ) ], 429 );
		}

		$agency_id = sanitize_text_field( wms_get_var( 'cmd', 'pickup_id', '' ) );
		$destination = $this->get_checkout_destination();
		$search = WC()->session ? WC()->session->get( 'wms_relais_colis_last_pickup_search' ) : [];
		if ( '' === $agency_id || 'FR' !== $destination['country'] || ! preg_match( '/^\d{5}$/', $destination['postcode'] ) || ! is_array( $search ) || $destination['postcode'] !== ( $search['postcode'] ?? '' ) || 'FR' !== ( $search['country'] ?? '' ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Renseignez votre adresse de livraison en France.', 'wc-multishipping' ) ] );
		}

		$candidates = relais_colis_api::pickups( $search['postcode'], $search['city'], $search['country'] );
		if ( is_wp_error( $candidates ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => $candidates->get_error_message() ] );
		}
		$pickup = null;
		foreach ( is_array( $candidates ) ? $candidates : [] as $candidate ) {
			$candidate_id = (string) ( $candidate['rc_agency_id'] ?? $candidate['id'] ?? '' );
			if ( '' !== $candidate_id && hash_equals( $candidate_id, $agency_id ) ) {
				$pickup = $candidate;
				break;
			}
		}
		if ( ! is_array( $pickup ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Ce relais est indisponible pour cette adresse. Choisissez-en un autre.', 'wc-multishipping' ) ] );
		}
		$pickup = $this->normalize_pickup_row( $pickup );

		$pickup['id'] = (string) ( $pickup['rc_agency_id'] ?? $pickup['id'] );
		$pickup['rc_agency_id'] = $pickup['id'];
		$pickup['provider'] = self::SHIPPING_PROVIDER_ID;
		$pickup['shipping_method'] = self::SHIPPING_METHOD_ID;
		$pickup['recipient_postcode'] = $destination['postcode'];
		$pickup['recipient_city'] = $destination['city'];
		$pickup['recipient_country'] = $destination['country'];
		$pickup['pickup_id'] = $pickup['id'];
		$pickup['pickup_name'] = (string) ( $pickup['name'] ?? '' );
		$pickup['pickup_address'] = (string) ( $pickup['address'] ?? '' );
		$pickup['pickup_city'] = (string) ( $pickup['city'] ?? '' );
		$pickup['pickup_zipcode'] = (string) ( $pickup['zip_code'] ?? '' );
		$pickup['pickup_country'] = (string) ( $pickup['country'] ?? 'FR' );
		$pickup['pickup_provider'] = self::SHIPPING_PROVIDER_ID;

		if ( '' === $pickup['pickup_name'] || '' === $pickup['pickup_address'] || '' === $pickup['pickup_city'] || '' === $pickup['pickup_zipcode'] || 'FR' !== $pickup['pickup_country'] || empty( $pickup['rc_agency_code'] ) || empty( $pickup['rc_pseudo_rvc'] ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Les coordonnées du relais sont incomplètes. Choisissez-en un autre.', 'wc-multishipping' ) ] );
		}

		WC()->session->set( self::PICKUP_LOCATION_SESSION_VAR_NAME, $pickup );
		wp_send_json( [ 'error' => false, 'error_message' => '', 'data' => $pickup ] );
	}

	public function clear_pickup_point() {
		if ( self::SHIPPING_PROVIDER_ID !== sanitize_key( wms_get_var( 'cmd', 'pickup_provider', '' ) ) ) return;
		$this->verify_request();
		if ( WC()->session ) {
			WC()->session->set( self::PICKUP_LOCATION_SESSION_VAR_NAME, null );
			WC()->session->set( 'wms_relais_colis_last_pickup_search', null );
		}
		wp_send_json( [ 'error' => false, 'error_message' => '' ] );
	}

	public function prevent_place_order_button( $order_button ) {
		if ( ! $this->is_selected_method() ) {
			return $order_button;
		}
		$pickup = WC()->session ? WC()->session->get( self::PICKUP_LOCATION_SESSION_VAR_NAME ) : null;
		if ( $this->is_valid_session_pickup( $pickup ) ) {
			return $order_button;
		}
		return '<button type="submit" disabled class="button alt" name="woocommerce_checkout_place_order" id="place_order">' . esc_html__( 'Please select a pickup point', 'wc-multishipping' ) . '</button>';
	}

	public function prevent_checkout_process( $fields = [], $errors = null ) {
		if ( is_a( $fields, 'WC_Order' ) ) {
			if ( ! relais_colis_order::is_wms_shipping_method( $fields ) ) return;
			if ( $this->matches_order_address( $fields, $fields->get_meta( relais_colis_order::PICKUP_INFO_META_KEY ) ) ) return;
			throw new \Exception( __( 'Choisissez un relais pour l’adresse de cette commande.', 'wc-multishipping' ) );
		}
		if ( ! $this->is_selected_method() ) return;
		$pickup = WC()->session ? WC()->session->get( self::PICKUP_LOCATION_SESSION_VAR_NAME ) : null;
		if ( $this->is_valid_session_pickup( $pickup ) ) {
			return;
		}
		$message = esc_html__( 'Choisissez un point Relais Colis pour poursuivre.', 'wc-multishipping' );
		if ( $errors ) {
			$errors->add( 'wms_relais_colis_pickup_required', $message );
			return;
		}
		throw new \Exception( $message );
	}

	public function apply_pickup_address( $order ) {
		return;
	}

	public function save_pickup_info( $order_id ) {
		if ( 'woocommerce_order_status_processing' === current_filter() ) return;
		$order = is_object( $order_id ) ? $order_id : wc_get_order( absint( $order_id ) );
		if ( ! $order || ! relais_colis_order::is_wms_shipping_method( $order ) ) return;
		if ( $this->matches_order_address( $order, $order->get_meta( relais_colis_order::PICKUP_INFO_META_KEY ) ) ) return;
		$this->attach_to_checkout_order( $order );
		$order->save_meta_data();
	}

	public static function get_order_class() {
		return new relais_colis_order();
	}

	public static function get_shipping_methods_class() {
		return new relais_colis_shipping_methods();
	}

	private function verify_request() {
		if ( 1 !== wp_verify_nonce( wms_get_var( 'cmd', 'wms_nonce', '' ), 'wms_pickup_selection' ) ) {
			wp_send_json( [ 'error' => true, 'error_message' => __( 'Votre session a expiré. Rechargez la page.', 'wc-multishipping' ) ], 403 );
		}
	}

	private function is_selected_method() {
		$methods = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : [];
		if ( ! is_array( $methods ) ) {
			return false;
		}
		foreach ( $methods as $method ) {
			if ( self::SHIPPING_METHOD_ID === explode( ':', (string) $method )[0] ) {
				return true;
			}
		}
		return false;
	}

	private function is_valid_session_pickup( $pickup ) {
		$destination = $this->get_checkout_destination();
		return is_array( $pickup )
			&& self::SHIPPING_PROVIDER_ID === ( $pickup['provider'] ?? '' )
			&& self::SHIPPING_METHOD_ID === ( $pickup['shipping_method'] ?? '' )
			&& ! empty( $pickup['rc_agency_id'] )
			&& ( $pickup['id'] ?? '' ) === $pickup['rc_agency_id']
			&& 'FR' === ( $pickup['pickup_country'] ?? '' )
			&& $destination['country'] === ( $pickup['recipient_country'] ?? '' )
			&& $destination['postcode'] === ( $pickup['recipient_postcode'] ?? '' )
			&& $destination['city'] === ( $pickup['recipient_city'] ?? '' )
			&& 'FR' === $destination['country']
			&& preg_match( '/^\d{5}$/', $destination['postcode'] )
			&& $this->is_eligible_checkout_weight()
			&& $this->is_selected_method();
	}

	private function is_eligible_checkout_weight() {
		if ( ! WC()->cart ) {
			return false;
		}
		$unit = get_option( 'woocommerce_weight_unit', 'kg' );
		$total_weight = 0.0;
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			if ( $product && ! $product->is_virtual() ) {
				$total_weight += (float) wc_get_weight( (float) $product->get_weight() * (float) ( $item['quantity'] ?? 1 ), 'kg', $unit ?: 'kg' );
			}
		}
		return $total_weight <= self::MAX_WEIGHT_KG;
	}

	private function get_checkout_destination() {
		$customer = WC()->customer;
		$shipping_country = $customer ? $customer->get_shipping_country() : '';
		$shipping_postcode = $customer ? $customer->get_shipping_postcode() : '';
		$use_shipping = '' !== $shipping_country && '' !== $shipping_postcode;
		return [
			'country' => strtoupper( $use_shipping ? $shipping_country : ( $customer ? $customer->get_billing_country() : '' ) ),
			'postcode' => strtoupper( preg_replace( '/\s+/', '', $use_shipping ? $customer->get_shipping_postcode() : ( $customer ? $customer->get_billing_postcode() : '' ) ) ),
			'city' => sanitize_text_field( $use_shipping ? $customer->get_shipping_city() : ( $customer ? $customer->get_billing_city() : '' ) ),
		];
	}

	private function allow_lookup() {
		global $wpdb;
		$minute = intdiv( time(), MINUTE_IN_SECONDS );
		$ip = sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? 'unknown' );
		$key = 'wms_rc_checkout_lookup_' . hash_hmac( 'sha256', $ip . ':' . $minute, wp_salt( 'nonce' ) );
		$table = $wpdb->prefix . 'wc_rate_limits';

		$seeded = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$table} (rate_limit_key, rate_limit_expiry, rate_limit_remaining) VALUES (%s, %d, %d)",
			$key, ( $minute + 1 ) * MINUTE_IN_SECONDS, self::MAX_LOOKUPS_PER_MINUTE
		) );
		if ( false === $seeded ) {
			return false;
		}

		return 1 === $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET rate_limit_remaining = rate_limit_remaining - 1
			 WHERE rate_limit_key = %s AND rate_limit_remaining > 0 AND rate_limit_expiry > %d",
			$key, time()
		) );
	}

	private function normalize_pickup_row( $pickup ) {
		if ( ! is_array( $pickup ) ) {
			return [];
		}
		if ( isset( $pickup['opening_time'] ) && is_array( $pickup['opening_time'] ) ) {
			$opening_time = [];
			foreach ( $pickup['opening_time'] as $hours ) {
				if ( is_array( $hours ) ) {
					$morning = trim( (string) ( $hours['morning'] ?? '' ) );
					$afternoon = trim( (string) ( $hours['afternoon'] ?? '' ) );
					$hours = trim( $morning . ( '' !== $morning && '' !== $afternoon ? ' / ' : '' ) . $afternoon );
				}
				$opening_time[] = (string) $hours;
			}
			$pickup['opening_time'] = array_values( $opening_time );
		}
		return $pickup;
	}
}
