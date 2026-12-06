<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay;

use WCMultiShipping\inc\admin\classes\tracking\wms_tracking_notifier;
use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_parcel;

class mondial_relay_parcel extends abstract_parcel {
	const INWARD_PARCEL_NUMBER_META_KEY = '_wms_inward_parcel_number';
	const OUTWARD_PARCEL_NUMBER_META_KEY = '_wms_outward_parcel_number';

	const IS_DELIVERED_META_VALUE_TRUE = '1';
	const IS_DELIVERED_META_VALUE_FALSE = '0';

	const LAST_EVENT_CODE_META_KEY = '_wms_last_event_code';
	const LAST_EVENT_DATE_META_KEY = '_wms_last_event_date';
	const LAST_EVENT_LABEL_META_KEY = '_wms_last_event_label';

	const IS_DELIVERED_META_KEY = '_wms_is_delivered';

	const ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME = 'wms_mondial_relay_order_ids_to_update_tracking';


	const TRACKING_URL = 'https://www.mondialrelay.com/public/permanent/tracking.aspx?ens={ens}&exp={tracking_number}&language=fr';

	public static function get_integration_helper() {
		return new mondial_relay_helper();
	}


	public static function update_all_status() {
		$encoded_orders_to_update = get_option( mondial_relay_order::ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME );
		if ( empty( $encoded_orders_to_update ) )
			return;


		$orders_to_update = json_decode( $encoded_orders_to_update );
		if ( empty( $orders_to_update ) )
			return;

		if ( ! is_array( $orders_to_update ) ) {
			$orders_to_update = [ $orders_to_update ];
		}

		$splitted_order_ids = array_splice( $orders_to_update, 0, 100 );

		$mondial_relay_label_class = new mondial_relay_label();
		$mondial_relay_api_helper = new mondial_relay_api_helper();

		foreach ( $splitted_order_ids as $one_order_id ) {
			if ( empty( $one_order_id ) ) {
				continue;
			}

			$order = wc_get_order( $one_order_id );
			if ( empty( $order ) )
				continue;

			$shipment_data = $order->get_meta( '_wms_mondial_relay_shipment_data' );
			if ( 'sandbox' === ( $shipment_data['_wms_outward_parcels']['_wms_label_environment'] ?? '' ) ) {
				continue;
			}
			if ( empty( $shipment_data ) || empty( $shipment_data['_wms_outward_parcels'] || empty( $shipment_data['_wms_outward_parcels']['_wms_parcels'] ) ) ) {
				unset( $orders_to_update[ array_search( $one_order_id, $orders_to_update ) ] );
				$orders_to_update[] = $one_order_id;
				continue;
			}

			foreach ( $shipment_data['_wms_outward_parcels']['_wms_parcels'] as $one_outward_parcel ) {
				$tracking_number = $one_outward_parcel['_wms_parcel_skybill_number'];
				if ( empty( $tracking_number ) ) {
					unset( $orders_to_update[ array_search( $one_order_id, $orders_to_update ) ] );
					$orders_to_update[] = $one_order_id;
					continue;
				}

				$mondial_relay_label_class->payload = [];
				$mondial_relay_label_class->build_tracking_payload( $order );
				$api_result = $mondial_relay_api_helper->get_status( $mondial_relay_label_class->payload );

				$valid_status = [ '0', '80', '81', '82', '83', '84', '85', '86', '87', '88', '89' ];
				if ( ! in_array( $api_result->STAT, $valid_status ) ) {
					unset( $orders_to_update[ array_search( $one_order_id, $orders_to_update ) ] );
					$orders_to_update[] = $one_order_id;
					continue;
				}

				foreach ( $api_result->Tracing->ret_WSI2_sub_TracingColisDetaille as $one_tracking_status ) {
					if ( empty( $one_tracking_status->Date ) )
						continue;

					$last_event_date = strtotime( str_replace( '/', '-', $one_tracking_status->Date ) );
					$last_event_label = $one_tracking_status->Libelle;
				}

				$event_last_code = $api_result->STAT;
				$is_delivered = ( '82' == $event_last_code ) ? true : false;

				$order->update_meta_data( self::LAST_EVENT_CODE_META_KEY, $event_last_code );
				$order->update_meta_data( self::LAST_EVENT_DATE_META_KEY, $last_event_date );
				$order->update_meta_data( self::LAST_EVENT_LABEL_META_KEY, $last_event_label );
				$order->update_meta_data(
					self::IS_DELIVERED_META_KEY,
					$is_delivered ? self::IS_DELIVERED_META_VALUE_TRUE : self::IS_DELIVERED_META_VALUE_FALSE
				);
				$order->save();

				if ( $is_delivered ) {
					$change_order_status = mondial_relay_order::WC_WMS_DELIVERED;
					unset( $orders_to_update[ array_search( $one_order_id, $orders_to_update ) ] );
				} else {
					$change_order_status = self::get_status_from_code( $event_last_code );
				}
			}
			if ( ! empty( $change_order_status ) ) {
				$order->set_status( $change_order_status );
				$order->save();
			}
		}

		update_option( mondial_relay_order::ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME, json_encode( $orders_to_update ) );

		return;
	}

	public static function register_parcels_from_order( $order, $is_return_order = false ) {
		$uses_v2 = mondial_relay_api_helper::use_v2_for_labels();
		if ( $is_return_order && $uses_v2 ) {
			wms_enqueue_message( __( 'Mondial Relay API V2 returns are not supported yet. No request was sent.', 'wc-multishipping' ), 'error' );
			return false;
		}
		if ( empty( $order ) ) {
			wms_enqueue_message( __( 'Error while registering parcels for order => Order is empty.' ), 'error' );

			return false;
		}
		$replace_sandbox = false;
		$initial_lock = 'wms_mr_v2_initial_dispatch_' . $order->get_id();
		$replacement_lock = self::production_replacement_lock( $order );
		if ( ! $is_return_order && class_exists( label_generation\mondial_relay_free_v2_adapter::class )
			&& label_generation\mondial_relay_free_v2_adapter::settle_owed( $order->get_id() ) ) {
			delete_option( $initial_lock );
			delete_option( $replacement_lock );
			$existing = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
			if ( is_array( $existing ) && ! empty( $existing['_wms_outward_parcels']['_wms_production_replacement_pending'] ) ) {
				unset( $existing['_wms_outward_parcels']['_wms_production_replacement_pending'] );
				$order->update_meta_data( '_wms_mondial_relay_shipment_data', $existing );
				$order->save();
			}
		}
		if ( ! $is_return_order ) {
			$existing = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
			$outward = $existing['_wms_outward_parcels'] ?? [];
			$has_reservation = ! empty( $outward['_wms_reservation_number'] );
			$saved_v2 = 'v2' === ( $outward['_wms_label_api_version'] ?? '' );
			$saved_environment = $outward['_wms_label_environment'] ?? '';
			$configured_environment = get_option( 'wms_mondial_relay_v2_environment', '' );
			$confirmed_production = $has_reservation && $saved_v2 && 'production' === $saved_environment;
			if ( ! empty( $outward['_wms_production_replacement_pending'] )
				|| ( ! $confirmed_production && get_option( $replacement_lock ) ) ) {
				self::enqueue_pending_label_request();
				return false;
			}
			$replace_sandbox = $has_reservation && $saved_v2 && 'sandbox' === $saved_environment
				&& $uses_v2 && 'production' === $configured_environment;
			if ( ! $replace_sandbox && $has_reservation && ( $uses_v2 || $saved_v2 ) ) {
				if ( $saved_v2 && self::saved_v2_environment_matches( $saved_environment, $uses_v2 )
					&& self::can_download_saved_v2_label( $outward ) && ! self::has_stored_v2_pdf( $order, $outward ) ) {
					return true;
				}
				wms_enqueue_message( __( 'A Mondial Relay shipment is already registered for this order. Retrieve its existing label instead of creating another shipment.', 'wc-multishipping' ), 'error' );
				return false;
			}
			if ( ! $replace_sandbox && get_option( $initial_lock ) ) {
				self::enqueue_pending_label_request();
				return false;
			}
		}

		if ( ! mondial_relay_parcel::check_parcel_dimensions( $order ) )
			return false;

		$whitelist = [ "DE", "BE", "ES", "FR", "IT", "LU", "PT", "GB", "IE", "NL", "AT" ];

		if ( ! in_array( $order->get_shipping_country(), $whitelist ) ) {
			wms_enqueue_message( __( 'Shipping not available for this country', 'wc-multishipping' ), 'error' );

			return false;
		}

		$mondial_relay_label_class = new mondial_relay_label();
		$mondial_relay_api_helper = new mondial_relay_api_helper();

		$result = ! $is_return_order ? $mondial_relay_label_class->build_outcome_payload( $order ) : $mondial_relay_label_class->build_income_payload( $order );

		if ( empty( $result ) ) {
			if ( ! empty( $mondial_relay_label_class->errors ) )
				wms_enqueue_message( $mondial_relay_label_class->errors, 'error' );

			return false;
		}

		$weight = $mondial_relay_label_class->payload['Poids'] ?? null;
		$mode = $mondial_relay_label_class->payload['ModeLiv'] ?? '';
		$weight_error = self::get_weight_error( $weight, $mode );
		if ( '' === $weight_error && ( ! is_int( $weight ) && ( ! is_string( $weight ) || ! preg_match( '/^[0-9]{2,7}$/D', $weight ) ) ) ) {
			$weight_error = __( 'Le poids à envoyer à Mondial Relay doit être un nombre entier de grammes. Vérifiez le poids du colis et l’unité dans WooCommerce, puis réessayez.', 'wc-multishipping' );
		}
		if ( '' !== $weight_error ) {
			mondial_relay_api_helper::$label_failure_context['weight_valid'] = false;
			wms_enqueue_message( esc_html( $weight_error ), 'error' );
			return false;
		}
		mondial_relay_api_helper::$label_failure_context['weight_valid'] = true;
		mondial_relay_api_helper::$label_failure_context['enseigne'] = $mondial_relay_label_class->payload['Enseigne'] ?? '';
		$signing_key = (string) ( $mondial_relay_label_class->signing_private_key ?? get_option( 'wms_mondial_relay_private_key', '' ) );
		mondial_relay_api_helper::$label_failure_context['private_key'] = $signing_key;

		$dispatch_lock = $replace_sandbox ? $replacement_lock : $initial_lock;
		if ( $uses_v2 && ! add_option( $dispatch_lock, 'pending', '', false ) ) {
			self::enqueue_pending_label_request();
			return false;
		}
		if ( $replace_sandbox ) {
			$existing['_wms_outward_parcels']['_wms_production_replacement_pending'] = true;
			$order->update_meta_data( '_wms_mondial_relay_shipment_data', $existing );
			$order->save();
		}

		$api_result = $mondial_relay_api_helper->register_parcels(
			$mondial_relay_label_class->payload,
			[
				'is_return_order' => (bool) $is_return_order,
				'order_id' => (int) $order->get_id(),
			]
		);

		$error_code = is_object( $api_result ) && isset( $api_result->STAT ) && ( is_string( $api_result->STAT ) || is_int( $api_result->STAT ) )
			? (string) $api_result->STAT : '999';
		if ( 'v1' === ( mondial_relay_api_helper::$last_dispatch_dimensions['api_version'] ?? '' )
			&& ( '0' === $error_code || in_array( $api_result->wms_error_code ?? '', [ 'wms_free_label_pdf_missing', 'wms_free_label_pdf_invalid' ], true ) ) ) {
			mondial_relay_api_helper::remember_verified_credentials( $mondial_relay_label_class->payload['Enseigne'] ?? '', $signing_key );
		}
		if ( '0' !== $error_code ) {
			if ( $uses_v2 && in_array( $api_result->wms_trial_outcome ?? '', [ 'not_dispatched', 'provider_rejected' ], true ) ) {
				if ( $replace_sandbox ) {
					unset( $existing['_wms_outward_parcels']['_wms_production_replacement_pending'] );
					$order->update_meta_data( '_wms_mondial_relay_shipment_data', $existing );
					$order->save();
				}
				delete_option( $dispatch_lock );
			}
			mondial_relay_api_helper::$label_failure_context['provider_error_code'] = $error_code;
			$provider_message = is_object( $api_result ) && isset( $api_result->error_message ) ? $api_result->error_message : '';
			$error_message = $mondial_relay_api_helper->get_label_error_message( $error_code, $provider_message, (int) $weight, $mondial_relay_label_class->payload['Enseigne'] ?? '' );
			$notice = in_array( $error_code, [ '20', '92' ], true ) ? $error_message : sprintf( __( 'Error while registering parcels for order => %s', 'wc-multishipping' ), $error_message );
			wms_enqueue_message( $notice, 'error' );

			return false;
		}

		if ( is_object( $api_result ) && 'v1' === ( mondial_relay_api_helper::$last_dispatch_dimensions['api_version'] ?? '' ) ) {
			$api_result->wms_v1_environment = mondial_relay_api_helper::$last_dispatch_dimensions['carrier_environment'];
			$api_result->wms_unverified_environment = mondial_relay_api_helper::$last_dispatch_unverified;
		}
		if ( ! self::store_parcels_information( $order, $api_result, $is_return_order ) )
			return false;
		if ( ! $is_return_order && class_exists( label_generation\mondial_relay_free_v2_adapter::class ) ) {
			label_generation\mondial_relay_free_v2_adapter::settle_owed( $order->get_id() );
		}
		if ( ! empty( $api_result->wms_v2_review_required ) ) {
			wms_enqueue_message( __( 'Mondial Relay API V2 returned a shipment reference but the label needs review (missing PDF, routing warning or error). Its reference was saved. Check the selected pickup and label in Mondial Relay Connect; do not recreate the shipment.', 'wc-multishipping' ), 'error' );
			return false;
		}
		if ( ! empty( $api_result->wms_v2_warning_codes ) ) {
			wms_enqueue_message( esc_html( sprintf( __( 'Mondial Relay API V2 created the shipment with warnings (codes %s). Check its details in Mondial Relay Connect.', 'wc-multishipping' ), implode( ', ', $api_result->wms_v2_warning_codes ) ) ), 'notice' );
		}

		if ( ! $uses_v2 ) {
			self::update_post_generation_status( $order );
		}

		return true;
	}

	private static function enqueue_pending_label_request() {
		wms_enqueue_message( __( 'A Mondial Relay label request is pending reconciliation. Check Mondial Relay Connect before trying again to avoid a duplicate shipment.', 'wc-multishipping' ), 'error' );
	}

	private static function production_replacement_lock( $order ) {
		return 'wms_mr_production_replacement_' . $order->get_id();
	}

	private static function update_post_generation_status( $order ) {
	}

	public static function get_number_of_parcels( $order ) {
		return $order->get_meta( '_wms_mondial_relay_parcels_number', true ) ?: 1;
	}

	public static function get_total_weight( $order_items, $round = false ) {
		if ( empty( $order_items ) ) {
			wms_enqueue_message( __( 'Error while getting dimensions => No order items.' ), 'error' );

			return false;
		}

		$weight = 0;

		foreach ( $order_items as $item_id => $values ) {

			if ( ! $values->get_product_id() && ! $values->product_id )
				continue;
			$variation_id = $values->get_variation_id();
			$product_id = ! empty( $variation_id ) ? $values->get_variation_id() : ( isset( $values->product_id ) ? $values->product_id : $values->get_product_id() );
			$product = wc_get_product( $product_id );

			$items_weight = wc_get_weight( $product->get_weight(), get_option( 'woocommerce_weight_unit' ) );

			if ( $round ) {
				$items_weight = round( $items_weight );
			}
			$weight += $values->get_quantity() * $items_weight;
		}

		return $weight;
	}

	public static function get_packaging_weight_in_grams( $order ) {
		if ( empty( $order ) ) {
			return 0;
		}

		$shipping_method_id = mondial_relay_order::get_shipping_method_name( $order );
		$order_shipping_method = $order->get_shipping_methods();
		$shipping_method = reset( $order_shipping_method );
		if ( empty( $shipping_method_id ) || ! is_object( $shipping_method ) || ! method_exists( $shipping_method, 'get_instance_id' ) ) {
			return 0;
		}

		$method_settings = get_option( 'woocommerce_' . $shipping_method_id . '_' . $shipping_method->get_instance_id() . '_settings' );
		if ( ! is_array( $method_settings ) || empty( $method_settings['packaging_weight'] ) ) {
			return 0;
		}

		$weight = $method_settings['packaging_weight'];
		if ( ! is_numeric( $weight ) || ! is_finite( (float) $weight ) || (float) $weight < 0 ) {
			return false;
		}

		return (float) wc_get_weight( (float) $weight, 'g', 'kg' );
	}

	public static function check_parcel_dimensions( $order ) {
		if ( empty( $order ) ) {
			wms_enqueue_message( __( 'Can\'t check dimensions => No order selected', 'wc-multishipping' ), 'error' );

			return false;
		}

		$shipping_method_id = mondial_relay_order::get_shipping_method_name( $order );
		if ( empty( $shipping_method_id ) )
			return false;

		$parcels_dimensions = self::get_parcels_dimensions( $order );
		if ( empty( $parcels_dimensions ) )
			return false;

		if ( ! in_array( get_option( 'woocommerce_weight_unit', 'kg' ), [ 'g', 'kg', 'lbs', 'oz' ], true ) ) {
			mondial_relay_api_helper::$label_failure_context['weight_valid'] = false;
			wms_enqueue_message( __( 'L’unité de poids WooCommerce est invalide. Choisissez g, kg, lbs ou oz dans les réglages produits, puis réessayez.', 'wc-multishipping' ), 'error' );
			return false;
		}

		$total_weight = 0;

		foreach ( $parcels_dimensions as $one_parcel_dimension ) {

			if ( ! isset( $one_parcel_dimension['weight'] ) || ! is_numeric( $one_parcel_dimension['weight'] ) || ! is_finite( (float) $one_parcel_dimension['weight'] ) || (float) $one_parcel_dimension['weight'] <= 0 ) {
				mondial_relay_api_helper::$label_failure_context['weight_valid'] = false;
				wms_enqueue_message(
					__( 'Le poids du colis est invalide. Dans la commande, indiquez un poids supérieur à zéro, sans unité dans le champ, puis réessayez.', 'wc-multishipping' ),
					'error'
				);

				return false;
			}

			$total_weight += (float) wc_get_weight( $one_parcel_dimension['weight'], 'g' );
		}

		$packaging_weight = self::get_packaging_weight_in_grams( $order );
		if ( false === $packaging_weight ) {
			mondial_relay_api_helper::$label_failure_context['weight_valid'] = false;
			wms_enqueue_message( __( 'Le poids de l’emballage est invalide. Dans le mode de livraison Mondial Relay, indiquez un poids en kg supérieur ou égal à zéro, puis réessayez.', 'wc-multishipping' ), 'error' );
			return false;
		}
		$total_weight += $packaging_weight;

		$all_shipping_methods_class = WC()->shipping()->load_shipping_methods();
		$product_code = $all_shipping_methods_class[ $shipping_method_id ]->get_product_code();
		$error = self::get_weight_error( $total_weight, $product_code );
		if ( '' !== $error ) {
			mondial_relay_api_helper::$label_failure_context['weight_valid'] = false;
			wms_enqueue_message( esc_html( $error ), 'error' );
			return false;
		}

		return true;
	}

	public static function get_weight_error( $weight, $product_code ) {
		if ( ! is_numeric( $weight ) || ! is_finite( (float) $weight ) || (float) $weight <= 0 ) {
			return __( 'Le poids du colis est invalide. Vérifiez sa valeur et l’unité de poids WooCommerce, puis réessayez.', 'wc-multishipping' );
		}
		if ( $weight < 15 ) {
			return __( 'Le colis doit peser au moins 15 g, emballage compris. Corrigez son poids dans la commande, puis réessayez.', 'wc-multishipping' );
		}

		$limits = [ '24R' => 30000, 'HOM' => 30000, 'HOC' => 30000, 'HOD' => 30000, 'LD1' => 70000, 'DRI' => 130000, 'LDS' => 130000 ];
		$maximum = is_string( $product_code ) && isset( $limits[ $product_code ] ) ? $limits[ $product_code ] : 9999999;
		if ( $weight > $maximum ) {
			return sprintf( __( 'Le poids du colis, emballage compris, dépasse la limite de %s g pour cet envoi. Vérifiez le poids et l’unité WooCommerce, ou choisissez un mode de livraison adapté.', 'wc-multishipping' ), $maximum );
		}

		return '';
	}

	public static function store_parcels_information( $order, $api_result, $return = false ) {
		if ( empty( $order ) || empty( $api_result ) || empty( $api_result->ExpeditionNum ) || empty( $api_result->ExpeditionNum ) ) {
			wms_enqueue_message( __( 'Error while storing information => Missing parameter.' ), 'error' );

			return false;
		}
		$labels_type = ( ! $return ? '_wms_outward_parcels' : '_wms_inward_parcels' );

		$shipping_method_id = mondial_relay_order::get_shipping_method_name( $order );
		if ( empty( $shipping_method_id ) )
			return false;

		if ( ! self::check_parcel_dimensions( $order ) )
			return false;
		$parcels_dimensions = self::get_parcels_dimensions( $order );

		$new_shipment_data = [ 
			'_wms_shipping_provider' => 'mondial_relay',
			$labels_type => [ 
				'_wms_shipping_provider_method_id' => $shipping_method_id,
				'_wms_reservation_number' => $api_result->ExpeditionNum,
				'_wms_label_URL' => ! empty( $api_result->URL_Etiquette ) ? ( 'v2' === ( $api_result->wms_api_version ?? '' ) ? $api_result->URL_Etiquette : mondial_relay_api_helper::format_label_url( $api_result->URL_Etiquette ) ) : '',
				'_wms_label_api_version' => $api_result->wms_api_version ?? 'v1',
				'_wms_label_environment' => 'v2' === ( $api_result->wms_api_version ?? '' ) ? ( $api_result->wms_v2_environment ?? '' ) : '',
				'_wms_label_measured_environment' => 'v2' === ( $api_result->wms_api_version ?? '' )
					? ( $api_result->wms_v2_environment ?? '' )
					: ( $api_result->wms_v1_environment ?? mondial_relay_api_helper::v1_account_environment() ),
			],
		];

		if ( empty( $api_result->ExpeditionNum ) ) {
			wms_logger( 'Error in function: store_outward_parcels_information ' );
			wms_logger( sprintf( '---- Details : Skybill Number is empty => %d', wms_display_value( $api_result->ExpeditionNum ) ) );

			return false;
		}

		$new_parcel = [ 
			'_wms_parcel_skybill_number' => $api_result->ExpeditionNum,
			'_wms_parcel' => (array) $api_result,
			'_wms_parcel_dimensions' => $parcels_dimensions[0],
		];
		$new_shipment_data[ $labels_type ]['_wms_parcels'][] = $new_parcel;


		$is_withheld = ! empty( $api_result->wms_unverified_environment ) || ! empty( $api_result->wms_v2_review_required );
		if ( ! $return && $is_withheld ) {
			$new_shipment_data[ $labels_type ]['_wms_label_unannounced'] = true;
		}
		$stored_outward = $return ? [] : wms_tracking_notifier::stored_outward( $order->get_id(), '_wms_mondial_relay_shipment_data' );
		$old_shipment_data = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
		$shipment_data_to_save = ( is_array( $old_shipment_data ) ? array_merge( $old_shipment_data, $new_shipment_data ) : $new_shipment_data );

		$old_outward = $old_shipment_data['_wms_outward_parcels'] ?? [];
		if ( ! $return && 'sandbox' === ( $old_outward['_wms_label_environment'] ?? '' )
			&& 'v2' === ( $old_outward['_wms_label_api_version'] ?? '' )
			&& 'production' === ( $api_result->wms_v2_environment ?? '' )
			&& (string) ( $old_outward['_wms_reservation_number'] ?? '' ) === (string) $api_result->ExpeditionNum
			&& false === mondial_relay_label::invalidate_sandbox_pdf( $order->get_id(), $api_result->ExpeditionNum ) ) {
			$old_shipment_data['_wms_outward_parcels']['_wms_production_replacement_pending'] = true;
			$old_shipment_data['_wms_outward_parcels']['_wms_production_replacement_reference'] = $api_result->ExpeditionNum;
			$order->update_meta_data( '_wms_mondial_relay_shipment_data', $old_shipment_data );
			$order->save();
			self::enqueue_pending_label_request();
			return false;
		}
		$order->update_meta_data( '_wms_mondial_relay_shipment_data', $shipment_data_to_save );
		wms_tracking_notifier::save_order( $order, '_wms_mondial_relay_shipment_data' );
		if ( ! $return && ! $is_withheld ) {
			$old_numbers = wms_tracking_notifier::live_numbers( $stored_outward );
			wms_tracking_notifier::outward_saved( $order, '_wms_mondial_relay_shipment_data', 'mondial_relay', array_diff( [ trim( (string) $api_result->ExpeditionNum ) ], $old_numbers ) );
		}

		return true;
	}

	public static function has_recoverable_v2_label( $order ) {
		$shipment = $order ? $order->get_meta( '_wms_mondial_relay_shipment_data', true ) : [];
		return self::is_missing_v2_pdf( $order )
			&& self::saved_v2_environment_matches( $shipment['_wms_outward_parcels']['_wms_label_environment'] ?? '', mondial_relay_api_helper::use_v2_for_labels() );
	}

	public static function is_missing_v2_pdf( $order ) {
		$shipment = $order ? $order->get_meta( '_wms_mondial_relay_shipment_data', true ) : [];
		$outward = is_array( $shipment ) && is_array( $shipment['_wms_outward_parcels'] ?? null ) ? $shipment['_wms_outward_parcels'] : [];
		return 'v2' === ( $outward['_wms_label_api_version'] ?? '' ) && ! empty( $outward['_wms_reservation_number'] )
			&& empty( $outward['_wms_production_replacement_pending'] )
			&& self::can_download_saved_v2_label( $outward ) && ! self::has_stored_v2_pdf( $order, $outward );
	}

	public static function get_switched_v2_environment( $order ) {
		$shipment = $order ? $order->get_meta( '_wms_mondial_relay_shipment_data', true ) : [];
		$outward = is_array( $shipment ) && is_array( $shipment['_wms_outward_parcels'] ?? null ) ? $shipment['_wms_outward_parcels'] : [];
		$saved = $outward['_wms_label_environment'] ?? '';
		return 'v2' === ( $outward['_wms_label_api_version'] ?? '' ) && in_array( $saved, [ 'sandbox', 'production' ], true )
			&& ! self::saved_v2_environment_matches( $saved, mondial_relay_api_helper::use_v2_for_labels() ) ? $saved : '';
	}

	private static function saved_v2_environment_matches( $saved_environment, $uses_v2 ) {
		$configured = 'sandbox' === get_option( 'wms_mondial_relay_v2_environment', '' ) ? 'sandbox' : 'production';
		return in_array( $saved_environment, [ 'sandbox', 'production' ], true )
			&& ( ! $uses_v2 || $saved_environment === $configured );
	}

	private static function can_download_saved_v2_label( $outward ) {
		$parcel = $outward['_wms_parcels'][0] ?? [];
		$url = $outward['_wms_label_URL'] ?? '';
		return is_string( $url ) && '' !== $url
			&& empty( $parcel['_wms_parcel']['wms_v2_review_required'] )
			&& ! empty( $parcel['_wms_parcel_skybill_number'] )
			&& (string) $parcel['_wms_parcel_skybill_number'] === (string) ( $outward['_wms_reservation_number'] ?? '' );
	}

	private static function has_stored_v2_pdf( $order, $outward ) {
		$reservation = (string) $outward['_wms_reservation_number'];
		$rows = mondial_relay_label::get_info_from_tracking_numbers( $reservation, $order->get_id() );
		foreach ( $rows ?: [] as $row ) {
			if ( $reservation === (string) $row->outward_tracking_number && ! empty( $row->outward_label ) ) {
				return true;
			}
		}
		return false;
	}

	public static function store_parcel_labels_from_order( $order, $is_return_order = false ) {
		$shipment_data = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
		$label_type = ( ! $is_return_order ? '_wms_outward_parcels' : '_wms_inward_parcels' );
		if ( empty( $shipment_data ) || empty( $shipment_data[ $label_type ]['_wms_parcels'] ) ) {
			wms_enqueue_message( sprintf( __( 'Error while storing parcel labels for order %s => Shipment information are missing.', 'wc-multishipping' ), $order->get_id() ), 'error' );

			return false;
		}

		$outward_v2 = ! $is_return_order && 'v2' === ( $shipment_data[ $label_type ]['_wms_label_api_version'] ?? '' );
		if ( $outward_v2 && ! self::can_download_saved_v2_label( $shipment_data[ $label_type ] ) ) {
			return false;
		}
		$label_URL = $shipment_data[ $label_type ]['_wms_label_URL'] ?? '';
		$reservation_number = $shipment_data[ $label_type ]['_wms_reservation_number'];

		if ( empty( $reservation_number ) ) {
			wms_enqueue_message( sprintf( __( 'Error while storing parcel labels for order %s => Reservation number is missing.', 'wc-multishipping' ), $order->get_id() ), 'error' );

			return false;
		}
		if ( empty( $label_URL ) ) {
			$label_URL = $reservation_number;
		}

		$label_class = new mondial_relay_label();
		$label = $label_class->generate_labels_from_api( $label_URL, $reservation_number, $shipment_data[ $label_type ]['_wms_label_api_version'] ?? 'v1' );
		if ( empty( $label ) )
			return false;


		if ( ! class_exists( 'PDF_lib' ) )
			include ( WMS_LIB . 'PDF_lib.class.php' );

		$label_file = tempnam( sys_get_temp_dir(), 'wms_mr_' );
		if ( false === $label_file ) { return false; }
		if ( false === file_put_contents( $label_file, $label ) ) { unlink( $label_file ); return false; }
		$file_to_download_name = get_temp_dir() . 'wms_mondial_relay.label_(' . $reservation_number . ').pdf';
		ob_start();
		try {
			$splitted_pdf_pages = @\PDF_lib::split_pdf( $label_file, \PDF_lib::DESTINATION__STRING, $file_to_download_name );
		} finally {
			ob_end_clean();
			unlink( $label_file );
		}

		if ( empty( $splitted_pdf_pages ) ) {
			wms_enqueue_message( sprintf( __( 'Error while storing parcel labels for order %s => Can\'t split pages.', 'wc-multishipping' ), $order->get_id() ), 'error' );

			return false;
		}

		if ( ! $outward_v2 ) {
			return self::store_label_pages( $order, $shipment_data, $label_type, $splitted_pdf_pages, $label_class, $is_return_order );
		}

		$outward = $shipment_data[ $label_type ];
		$is_sandbox = 'sandbox' === ( $outward['_wms_label_environment'] ?? '' );
		$storage_lock = $is_sandbox ? self::production_replacement_lock( $order ) : 'wms_mr_v2_pdf_storage_' . $order->get_id();
		if ( ! add_option( $storage_lock, 'pending', '', false ) ) {
			wms_enqueue_message( __( 'The Mondial Relay label is already being stored or replaced. Try retrieving it again shortly.', 'wc-multishipping' ), 'error' );
			return false;
		}
		try {
			if ( self::has_stored_v2_pdf( $order, $outward )
				|| ! self::store_label_pages( $order, $shipment_data, $label_type, $splitted_pdf_pages, $label_class, false ) ) {
				return false;
			}
		} finally {
			delete_option( $storage_lock );
		}
		if ( 'production' === ( $outward['_wms_label_environment'] ?? '' ) ) {
			self::update_post_generation_status( $order );
		}
		return true;
	}

	private static function store_label_pages( $order, $shipment_data, $label_type, $splitted_pdf_pages, $label_class, $is_return_order ) {
		$tracking_number = '';
		$reservation_number = $shipment_data[ $label_type ]['_wms_reservation_number'];
		foreach ( $shipment_data[ $label_type ]['_wms_parcels'] as $parcel_number => $one_parcel ) {

			if ( $is_return_order ) {
				if ( empty( $shipment_data['_wms_outward_parcels']['_wms_parcels'][ $parcel_number ]['_wms_parcel_skybill_number'] ) ) {
					wms_enqueue_message( sprintf( __( 'Error while storing parcel labels for order %s => Can\'t find outward order to attach inward label to.', 'wc-multishipping' ), $order->get_id() ), 'error' );
					break;
				}
				$tracking_number = $shipment_data['_wms_outward_parcels']['_wms_parcels'][ $parcel_number ]['_wms_parcel_skybill_number'];
			}

			if ( empty( $one_parcel['_wms_parcel_skybill_number'] ) ) {
				wms_enqueue_message( sprintf( __( 'Error while storing parcel labels for order %s => Can\'t find inward skybill number.', 'wc-multishipping' ), $order->get_id() ), 'error' );
				continue;
			}

			if ( ! $is_return_order && 'v2' !== ( $shipment_data[ $label_type ]['_wms_label_api_version'] ?? 'v1' ) && ! empty( $label_class::get_info_from_order( $one_parcel['_wms_parcel_skybill_number'], $order->get_id() ) ) ) {
				continue;
			}

			$sql_result = $label_class->save_label_in_db(
				$order->get_id(),
				$splitted_pdf_pages[ $parcel_number ],
					$label_class::LABEL_FORMAT_PDF,
				$one_parcel['_wms_parcel_skybill_number'],
				$reservation_number,
				$is_return_order,
				$tracking_number
			);
			if ( empty( $sql_result ) ) {
				wms_enqueue_message( sprintf( __( 'Error while storing parcel labels for order %s => SQL issue.', 'wc-multishipping' ), $order->get_id() ), 'error' );

				return false;
			}
		}

		return true;
	}

	public static function get_formated_tracking_number_from_orders( $order_IDs = [] ) {
		if ( empty( $order_IDs ) )
			return false;
		if ( ! is_array( $order_IDs ) )
			$order_IDs = [ $order_IDs ];

		$label_types = [ '_wms_outward_parcels', '_wms_inward_parcels' ];

		$all_parcel_labels = [];

		foreach ( $order_IDs as $one_order_id ) {
			$order = wc_get_order( $one_order_id );
			$shipment_data = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
			if ( empty( $shipment_data ) )
				continue;


			foreach ( $label_types as $one_label_type ) {

				if ( empty( $shipment_data[ $one_label_type ] ) || empty( $shipment_data[ $one_label_type ]['_wms_parcels'] ) || ! is_array( $shipment_data[ $one_label_type ]['_wms_parcels'] ) )
					continue;


				foreach ( $shipment_data[ $one_label_type ]['_wms_parcels'] as $one_parcel_number => $one_parcel ) {
					if ( empty( $one_parcel['_wms_parcel_skybill_number'] ) )
						continue;


					$one_parcel_information = new \stdClass();
					$one_parcel_information->order_id = $one_order_id;
					$one_parcel_information->tracking_number = $one_parcel['_wms_parcel_skybill_number'];

					$all_parcel_labels[ $one_order_id ][ $one_parcel_number ][ $one_label_type ] = $one_parcel_information;
				}
			}
		}

		return $all_parcel_labels;
	}

	public static function get_tracking_numbers_from_order_ids( $order_ids ) {
		if ( empty( $order_ids ) ) {
			wms_enqueue_message( __( 'Error while getting tracking numbers: No order(s) selected' ), 'error' );

			return false;
		}

		$label_type = [ '_wms_outward_parcels', '_wms_inward_parcels' ];
		if ( ! is_array( $order_ids ) )
			$order_ids = [ $order_ids ];

		$tracking_numbers = [];
		foreach ( $order_ids as $one_order_id ) {

			$order = wc_get_order( $one_order_id );
			$shipment_data = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
			if ( empty( $shipment_data ) || empty( $shipment_data['_wms_outward_parcels'] ) && empty( $shipment_data['_wms_inward_parcels'] ) )
				continue;

			foreach ( $label_type as $one_label_type ) {

				if ( empty( $shipment_data[ $one_label_type ] ) )
					continue;

				foreach ( $shipment_data[ $one_label_type ]['_wms_parcels'] as $one_shipment ) {
					if ( empty( $one_shipment['_wms_parcel_skybill_number'] ) ) {
						wms_enqueue_message( sprintf( __( 'Error while getting tracking numbers from order %s => No skybill number found for this order.', 'wc-multishipping' ), $one_order_id ), 'error' );
						break;
					}
					$tracking_numbers[] = $one_shipment['_wms_parcel_skybill_number'];
				}
			}
		}

		return $tracking_numbers;
	}

	public static function get_parcels_dimensions( $order ) {
		if ( empty( $order ) ) {
			wms_enqueue_message( __( 'Error while getting dimensions => Order is empty.' ), 'error' );

			return false;
		}

		$parcels_number = $order->get_meta( '_wms_mondial_relay_parcels_number', true ) ?: 0;

		$parcels_dimensions = $order->get_meta( '_wms_mondial_relay_parcels_dimensions', true );
		if ( empty( $parcels_dimensions ) )
			$parcels_dimensions = [];

		if ( empty( $parcels_dimensions ) || ! is_array( $parcels_dimensions ) ) {
			$default_dimension = mondial_relay_api_helper::use_v2_for_labels() ? 0 : 1;
			for ( $i = 0; $i <= $parcels_number; $i++ ) {

				$parcels_dimensions[ $i ] = [ 
					'weight' => self::get_total_weight( $order->get_items() ),
					'length' => $default_dimension,
					'height' => $default_dimension,
					'width' => $default_dimension,
				];
			}
		}

		return $parcels_dimensions;
	}

	public static function get_insurance( $order ) {
		$order_insurance_enable = $order->get_meta( '_wms_mondial_relay_insurance', true );
		if ( '' === $order_insurance_enable )
			$order_insurance_enable = get_option( 'wms_mondial_relay_section_parcel_insurance', '0' );

		return $order_insurance_enable;
	}

	public static function get_installation_duration( $order ) {
		$installation_duration = $order->get_meta( '_wms_mondial_relay_installation_duration', true );

		if ( '' === $installation_duration )
			$installation_duration = get_option( 'wms_mondial_relay_section_parcel_installation_duration', '0' );

		return $installation_duration;
	}

	public static function get_shipping_value( $order ) {
		$shipping_value = $order->get_meta( '_wms_mondial_relay_shipping_value', true );

		if ( '' === $shipping_value )
			$shipping_value = get_option( 'wms_mondial_relay_section_parcel_shipping_value', '0' );

		return $shipping_value;
	}

	private static function get_status_from_code( $code ) {
		if ( empty( $code ) )
			return false;

		$status_from_code = [ 
			'80' => mondial_relay_order::WC_WMS_READY_TO_SHIP,
			'81' => mondial_relay_order::WC_WMS_TRANSIT,
			'82' => mondial_relay_order::WC_WMS_DELIVERED,
			'83' => mondial_relay_order::WC_WMS_ANOMALY,
		];

		if ( empty( $status_from_code[ $code ] ) )
			return false;

		return $status_from_code[ $code ];
	}

	public static function get_tracking_url( $tracking_number ) {
		$customer_code = get_option( 'wms_mondial_relay_customer_code', '' );
		$brand_code = get_option( 'wms_mondial_relay_brand_code', '' );

		return str_replace( [ '{ens}', '{tracking_number}' ], [ $customer_code . $brand_code, $tracking_number ], static::TRACKING_URL );
	}
}
