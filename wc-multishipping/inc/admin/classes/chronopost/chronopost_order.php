<?php


namespace WCMultiShipping\inc\admin\classes\chronopost;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_order;
use Automattic\WooCommerce\Utilities\OrderUtil;

class chronopost_order extends abstract_order {

	const SHIPPING_PROVIDER_DISPLAYED_NAME = 'Chronopost';
	const SHIPPING_PROVIDER_ID = 'chronopost';

	const IS_CHRONOPOST_META_KEY = '_wms_is_chronopost';
	const IS_CHRONOPOST_META_VALUE_TRUE = 'yes';

	const PICKUP_INFO_META_KEY = '_wms_chronopost_pickup_info';

	const WC_WMS_TRANSIT = 'wc-wms_cp_transit';
	const WC_WMS_DELIVERED = 'wc-wms_cp_delivered';
	const WC_WMS_ANOMALY = 'wc-wms_cp_anomaly';
	const WC_WMS_READY_TO_SHIP = 'wc-wms_cp_ready';

	const WC_WMS_TRANSIT_LABEL = 'En transit';
	const WC_WMS_DELIVERED_LABEL = 'Livré';
	const WC_WMS_ANOMALY_LABEL = 'Anomalie';
	const WC_WMS_READY_TO_SHIP_LABEL = 'Prêt pour la livraison';

	const ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME = 'wms_chronopost_order_ids_to_update_tracking';

	const AVAILABLE_SHIPPING_METHODS = [ 
		'chronopost_10' => 'Chronopost 10',
		'chronopost_13' => 'Chronopost 13',
		'chronopost_13_fresh' => 'Chronopost 13 Fresh',
		'chronopost_13_instance_agence' => 'Chronopost 13 Instance Agence',
		'chronopost_18' => 'Chronopost 18',
		'chronopost_18_fresh' => 'Chronopost 18 Fresh',
		'chronopost_18_freeze' => 'Chronopost 18 Freeze',
		'chronopost_18_ambient' => 'Chronopost 18 Ambient',
		'chronopost_ambient_13' => 'Chronopost 13 Ambient',
		'chronopost_ambient_relais_13' => 'Chronopost 13 Ambient Relais',
		'chronopost_relais_fresh_13' => 'Chronopost Relais Fresh 13',
		'chronopost_classic' => 'Chronopost Classic',
		'chronopost_classic_fresh' => 'Chronopost Classic Fresh',
		'chronopost_express' => 'Chronopost Express',
		'chronopost_precise' => 'Chronopost Precise',
		'chronopost_consigne' => 'Chronopost Consigne',
		'chronopost_relais' => 'Chronopost Relais',
		'chronopost_relais_dom' => 'Chronopost Relais DOM',
		'chronopost_relais_europe' => 'Chronopost Relais Europe',
		'chronopost_2shop' => 'Chronopost 2Shop',
		'chronopost_2shop_europe' => 'Chronopost 2Shop Europe',
		'chronopost_same_day' => 'Chronopost Same Day',
	];

	const ID_SHIPPING_METHODS_RELAY = [ 
		'chronopost_consigne',
		'chronopost_relais',
		'chronopost_relais_europe',
		'chronopost_relais_dom',
		'chronopost_ambient_relais_13',
		'chronopost_relais_fresh_13',
		'chronopost_2shop',
		'chronopost_2shop_europe'
	];

	public static function get_integration_helper() {
		return new chronopost_helper();
	}

	public function add_orders_to_update() {
		global $wpdb;

		$is_hpos = OrderUtil::custom_orders_table_usage_is_enabled();
		$table = $is_hpos ? "{$wpdb->prefix}wc_orders" : "{$wpdb->prefix}posts";
		$id_column = $is_hpos ? 'id' : 'ID';
		$date_column = $is_hpos ? 'date_created_gmt' : 'post_date';
		$status_column = $is_hpos ? 'status' : 'post_status';
		$meta_table = $is_hpos ? "{$wpdb->prefix}wc_orders_meta" : "{$wpdb->prefix}postmeta";
		$meta_id = $is_hpos ? 'order_id' : 'post_id';
		$non_empty_outward_parcels_pattern = 's:20:"_wms_outward_parcels";a:[0-9]+:\\{[^{}]*s:12:"_wms_parcels";a:[1-9][0-9]*:\\{';
		$original_where = $this->where;

		try {
			$this->where[] = $wpdb->prepare( "{$table}.{$date_column} > %s", date( 'Y-m-d', strtotime( static::UPDATE_STATUS_PERIOD ) ) );
			$this->where[] = "{$table}.{$status_column} NOT IN ('wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft', 'wc-pending', 'trash', 'auto-draft')";
			$this->where[] = $wpdb->prepare(
				"EXISTS (SELECT 1 FROM {$meta_table} AS tracking_shipment WHERE tracking_shipment.{$meta_id} = {$table}.{$id_column} AND tracking_shipment.meta_key = %s AND tracking_shipment.meta_value REGEXP %s)",
				'_wms_chronopost_shipment_data',
				$non_empty_outward_parcels_pattern
			);
			if ( 'jwt' !== chronopost_connection_manager::get_default_connection_type() ) {
				$this->where[] = $wpdb->prepare(
					"NOT EXISTS (SELECT 1 FROM {$meta_table} AS tracking_delivered WHERE tracking_delivered.{$meta_id} = {$table}.{$id_column} AND tracking_delivered.meta_key = %s AND tracking_delivered.meta_value = %s)",
					chronopost_parcel::IS_DELIVERED_META_KEY,
					chronopost_parcel::IS_DELIVERED_META_VALUE_TRUE
				);
			}
			$matching_ids = $this->get_orders();
		} finally {
			$this->where = $original_where;
		}

		chronopost_parcel::merge_tracking_order_queue( $matching_ids );
	}

	public static function delete_label_meta_from_tracking_numbers( $tracking_numbers, $order_ids = [], &$tracking_order_ids = null ) {
		if ( ! is_array( $tracking_numbers ) )
			$tracking_numbers = [ $tracking_numbers ];

		$normalized_tracking_numbers = [];
		foreach ( $tracking_numbers as $tracking_number ) {
			if ( ! is_scalar( $tracking_number ) )
				return false;

			$tracking_number = trim( (string) $tracking_number );
			if ( '' === $tracking_number )
				return false;

			$normalized_tracking_numbers[] = $tracking_number;
		}
		$normalized_tracking_numbers = array_values( array_unique( $normalized_tracking_numbers ) );
		if ( empty( $normalized_tracking_numbers ) )
			return false;

		$has_explicit_order_ids = null !== $order_ids && [] !== $order_ids && '' !== $order_ids;
		if ( $has_explicit_order_ids ) {
			if ( ! is_array( $order_ids ) )
				$order_ids = [ $order_ids ];

			$normalized_order_ids = [];
			foreach ( $order_ids as $order_id ) {
				if ( ! is_scalar( $order_id ) || ! preg_match( '/^[1-9][0-9]*$/', (string) $order_id ) )
					return false;

				$normalized_order_ids[] = (int) $order_id;
			}
			$normalized_order_ids = array_values( array_unique( $normalized_order_ids ) );
			if ( empty( $normalized_order_ids ) )
				return false;
		} else {
			$integration_helper = static::get_integration_helper();
			$label_class = $integration_helper->get_label_class();
			$label_entries = $label_class::get_info_from_tracking_numbers( $normalized_tracking_numbers );
			if ( empty( $label_entries ) || ! is_array( $label_entries ) )
				return false;

			$normalized_order_ids = [];
			foreach ( $label_entries as $label_entry ) {
				if ( ! is_object( $label_entry ) || ! isset( $label_entry->order_id ) || ! is_scalar( $label_entry->order_id ) )
					continue;

				$order_id = (string) $label_entry->order_id;
				if ( preg_match( '/^[1-9][0-9]*$/', $order_id ) )
					$normalized_order_ids[] = (int) $order_id;
			}
			$normalized_order_ids = array_values( array_unique( $normalized_order_ids ) );
			if ( empty( $normalized_order_ids ) )
				return false;
		}

		$requested_tracking_numbers = array_fill_keys( $normalized_tracking_numbers, false );
		$owners_by_tracking_number = array_fill_keys( $normalized_tracking_numbers, [] );
		$order_updates = [];
		foreach ( $normalized_order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) || ! method_exists( $order, 'update_meta_data' ) || ! method_exists( $order, 'save' ) )
				continue;

			$shipment_data = $order->get_meta( '_wms_chronopost_shipment_data', true );
			if ( ! is_array( $shipment_data ) )
				continue;

			$outward_data   = $shipment_data['_wms_outward_parcels'] ?? null;
			$inward_data    = $shipment_data['_wms_inward_parcels'] ?? null;
			$outward_parcels = is_array( $outward_data ) ? ( $outward_data['_wms_parcels'] ?? null ) : null;
			$inward_parcels  = is_array( $inward_data ) ? ( $inward_data['_wms_parcels'] ?? null ) : null;
			$delete_outward_keys = [];
			$delete_inward_keys  = [];

			if ( is_array( $outward_parcels ) ) {
				foreach ( $outward_parcels as $parcel_key => $parcel ) {
					if ( ! is_array( $parcel ) || ! isset( $parcel['_wms_parcel_skybill_number'] ) || ! is_scalar( $parcel['_wms_parcel_skybill_number'] ) )
						continue;

					$tracking_number = trim( (string) $parcel['_wms_parcel_skybill_number'] );
					if ( ! array_key_exists( $tracking_number, $requested_tracking_numbers ) )
						continue;

					$requested_tracking_numbers[$tracking_number] = true;
					if ( ! in_array( $order_id, $owners_by_tracking_number[$tracking_number], true ) )
						$owners_by_tracking_number[$tracking_number][] = $order_id;
					$delete_outward_keys[$parcel_key] = true;
					if ( is_array( $inward_parcels ) && array_key_exists( $parcel_key, $inward_parcels ) )
						$delete_inward_keys[$parcel_key] = true;
				}
			}

			if ( is_array( $inward_parcels ) ) {
				foreach ( $inward_parcels as $parcel_key => $parcel ) {
					if ( ! is_array( $parcel ) || ! isset( $parcel['_wms_parcel_skybill_number'] ) || ! is_scalar( $parcel['_wms_parcel_skybill_number'] ) )
						continue;

					$tracking_number = trim( (string) $parcel['_wms_parcel_skybill_number'] );
					if ( ! array_key_exists( $tracking_number, $requested_tracking_numbers ) )
						continue;

					$requested_tracking_numbers[$tracking_number] = true;
					if ( ! in_array( $order_id, $owners_by_tracking_number[$tracking_number], true ) )
						$owners_by_tracking_number[$tracking_number][] = $order_id;
					$delete_inward_keys[$parcel_key] = true;
				}
			}

			if ( empty( $delete_outward_keys ) && empty( $delete_inward_keys ) )
				continue;

			foreach ( array_keys( $delete_outward_keys ) as $parcel_key )
				unset( $shipment_data['_wms_outward_parcels']['_wms_parcels'][$parcel_key] );
			foreach ( array_keys( $delete_inward_keys ) as $parcel_key )
				unset( $shipment_data['_wms_inward_parcels']['_wms_parcels'][$parcel_key] );

			$order_updates[$order_id] = [
				'order'         => $order,
				'shipment_data' => $shipment_data,
			];
		}

		foreach ( $requested_tracking_numbers as $was_found ) {
			if ( ! $was_found )
				return false;
		}
		if ( empty( $order_updates ) )
			return false;

		foreach ( $order_updates as $order_update ) {
			$order_update['order']->update_meta_data( '_wms_chronopost_shipment_data', $order_update['shipment_data'] );
			$save_result = $order_update['order']->save();
			if ( false === $save_result || ( function_exists( 'is_wp_error' ) && is_wp_error( $save_result ) ) )
				return false;
		}

		if ( null !== $tracking_order_ids )
			$tracking_order_ids = $owners_by_tracking_number;

		return true;
	}

	public static function get_label_class() {
		return new chronopost_label();
	}

	public static function order_uses_chronopost( $order ) {
		$shipping_method = static::get_shipping_method_name( $order );

		return ! empty( $shipping_method ) && array_key_exists( $shipping_method, static::AVAILABLE_SHIPPING_METHODS );
	}

	public static function sync_chronopost_order_flag( $order, $save = true ) {
		if ( empty( $order ) ) {
			return false;
		}

		if ( is_int( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return false;
		}

		$uses_chronopost = static::order_uses_chronopost( $order );
		$current_flag    = $order->get_meta( static::IS_CHRONOPOST_META_KEY, true );

		if ( $uses_chronopost ) {
			if ( $current_flag !== static::IS_CHRONOPOST_META_VALUE_TRUE ) {
				$order->update_meta_data( static::IS_CHRONOPOST_META_KEY, static::IS_CHRONOPOST_META_VALUE_TRUE );
				if ( $save ) {
					$order->save();
				}
			}
		} elseif ( '' !== $current_flag ) {
			$order->delete_meta_data( static::IS_CHRONOPOST_META_KEY );
			if ( $save ) {
				$order->save();
			}
		}

		return $uses_chronopost;
	}

}
