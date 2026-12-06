<?php

namespace WCMultiShipping\inc\admin\classes\tracking;

class wms_tracking_notifier {

	public static function save_order( $order, $meta_keys ) {
		$expected = [];
		foreach ( (array) $meta_keys as $meta_key ) {
			$expected[ $meta_key ] = serialize( $order->get_meta( $meta_key, true, 'edit' ) );
		}
		$hook_stack = $GLOBALS['wp_current_filter'] ?? null;
		try {
			$order->save();
		} catch ( \Throwable $error ) {
			if ( null !== $hook_stack ) {
				$GLOBALS['wp_current_filter'] = $hook_stack;
			}
			$stored = wc_get_order( $order->get_id() );
			if ( ! $stored ) {
				throw $error;
			}
			$stored->read_meta_data( true );
			foreach ( $expected as $meta_key => $value ) {
				if ( serialize( $stored->get_meta( $meta_key, true, 'edit' ) ) !== $value ) {
					throw $error;
				}
			}
			wms_logger( sprintf( 'Order save listener failed for order %d: %s', $order->get_id(), get_class( $error ) ) );
		}
	}

	public static function stored_outward( $order_id, $meta_key ) {
		$stored = wc_get_order( $order_id );
		if ( ! $stored ) {
			return [];
		}
		$stored->read_meta_data( true );
		$shipment = $stored->get_meta( $meta_key, true, 'edit' );

		return (array) ( $shipment['_wms_outward_parcels'] ?? [] );
	}

	public static function is_test_outward( array $outward ) {
		return ! empty( $outward['_wms_label_test_account'] )
			|| in_array( 'sandbox', [ $outward['_wms_label_environment'] ?? '', $outward['_wms_label_measured_environment'] ?? '' ], true );
	}

	public static function live_numbers( array $outward ) {
		$only_pushed = self::is_test_outward( $outward ) || ! empty( $outward['_wms_label_unannounced'] );
		$numbers = [];
		foreach ( (array) ( $outward['_wms_parcels'] ?? [] ) as $parcel ) {
			if ( ! $only_pushed || ! empty( $parcel['_wms_parcel_pushed'] ) ) {
				$numbers[] = trim( (string) ( $parcel['_wms_parcel_skybill_number'] ?? '' ) );
			}
		}

		return $numbers;
	}

	public static function outward_saved( $order, $meta_key, $provider, array $numbers ) {
		$order_id = (int) $order->get_id();
		$stored = wc_get_order( $order_id );
		if ( ! $stored ) {
			return;
		}
		$stored->read_meta_data( true );
		$shipment = $stored->get_meta( $meta_key, true, 'edit' );
		$saved = self::live_numbers( (array) ( $shipment['_wms_outward_parcels'] ?? [] ) );

		foreach ( array_unique( array_map( 'trim', array_map( 'strval', $numbers ) ) ) as $number ) {
			if ( '' === $number || ! in_array( $number, $saved, true ) ) {
				continue;
			}
			$hook_stack = $GLOBALS['wp_current_filter'] ?? null;
			try {
				do_action( 'wms_tracking_saved', $order_id, $provider, $number );
			} catch ( \Throwable $error ) {
				if ( null !== $hook_stack ) {
					$GLOBALS['wp_current_filter'] = $hook_stack;
				}
				wms_logger( sprintf( 'wms_tracking_saved listener failed for order %d: %s', $order_id, get_class( $error ) ) );
			}
		}
	}
}
