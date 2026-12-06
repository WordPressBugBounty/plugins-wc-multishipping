<?php

namespace WCMultiShipping\inc\admin\classes\chronopost;


use WCMultiShipping\inc\admin\classes\tracking\wms_tracking_notifier;
use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;
use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_parcel;

class chronopost_parcel extends abstract_parcel {
	const TEST_ACCOUNT_NUMBER = '19869502';
	const INWARD_PARCEL_NUMBER_META_KEY = '_wms_inward_parcel_number';
	const OUTWARD_PARCEL_NUMBER_META_KEY = '_wms_outward_parcel_number';

	const IS_DELIVERED_META_KEY = '_wms_is_delivered';

	const IS_DELIVERED_CODE = [ 'DI1', 'DI2' ];
	const IS_DELIVERED_META_VALUE_TRUE = '1';
	const IS_DELIVERED_META_VALUE_FALSE = '0';

	const UPDATE_STATUS_PERIOD = '-15 days';
	const STATUS_UPDATE_BATCH_SIZE = 10;
	const STATUS_UPDATE_MAX_SECONDS = 20;
	private static $tracking_in_progress = false;

	const LAST_EVENT_CODE_META_KEY = 'wms_last_event_code';
	const LAST_EVENT_DATE_META_KEY = 'wmd_last_event_date';

	const TRACKING_URL = 'https://www.chronopost.fr/fr/chrono_suivi_search?listeNumerosLT={tracking_number}';

	public function __construct() {
		$chrono_order_class = new chronopost_order();
		$orders = $chrono_order_class->get_orders();
	}

	public static function get_integration_helper() {
		return new chronopost_helper();
	}

	public static function get_tracking_order_queue() {
		return self::read_tracking_order_queue();
	}

	public static function merge_tracking_order_queue( $order_ids ) {
		$order_ids = self::normalize_tracking_order_ids( (array) $order_ids );
		return self::mutate_tracking_order_queue( function ( $queued_ids ) use ( $order_ids ) {
			foreach ( $order_ids as $order_id ) {
				if ( ! in_array( $order_id, $queued_ids, true ) ) {
					$queued_ids[] = $order_id;
				}
			}
			return $queued_ids;
		} );
	}

	public static function enqueue_order_for_tracking_update( $order_id ) {
		$order_ids = self::normalize_tracking_order_ids( [ $order_id ] );
		if ( empty( $order_ids ) ) {
			return false;
		}

		$order_id = reset( $order_ids );
		self::mutate_tracking_order_queue( function ( $queued_ids ) use ( $order_id ) {
			$occurrences = count( array_filter( $queued_ids, function ( $queued_id ) use ( $order_id ) {
				return $order_id === $queued_id;
			} ) );
			if ( $occurrences < 2 ) {
				$queued_ids[] = $order_id;
			}
			return $queued_ids;
		} );
		return true;
	}

	public static function checkpoint_tracking_order( $order_id, $retry ) {
		$order_ids = self::normalize_tracking_order_ids( [ $order_id ] );
		if ( empty( $order_ids ) ) {
			return false;
		}

		$order_id = reset( $order_ids );
		self::mutate_tracking_order_queue( function ( $queued_ids ) use ( $order_id, $retry ) {
			$queue_index = array_search( $order_id, $queued_ids, true );
			if ( false !== $queue_index ) {
				unset( $queued_ids[ $queue_index ] );
				$queued_ids = array_values( $queued_ids );
			}

			if ( $retry && ! in_array( $order_id, $queued_ids, true ) ) {
				$queued_ids[] = $order_id;
			}
			return $queued_ids;
		} );
		return true;
	}

	private static function mutate_tracking_order_queue( $mutation ) {
		global $wpdb;

		$option_name = chronopost_order::ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME;
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$option_row = self::read_tracking_queue_option_row( $option_name );
			$stored_value = null === $option_row ? null : $option_row->option_value;
			$autoloaded = null !== $option_row && self::is_tracking_option_autoloaded( $option_row->autoload );
			$queued_ids = self::normalize_tracking_order_ids( json_decode( null === $stored_value ? '[]' : $stored_value, true ), 2 );
			$updated_ids = self::normalize_tracking_order_ids( call_user_func( $mutation, $queued_ids ), 2 );
			$encoded_ids = wp_json_encode( $updated_ids );
			if ( ! is_string( $encoded_ids ) ) {
				throw new \RuntimeException( 'Chronopost tracking queue could not be encoded.' );
			}
			if ( $stored_value === $encoded_ids && ! $autoloaded ) {
				return $updated_ids;
			}

			if ( null === $stored_value ) {
				if ( add_option( $option_name, $encoded_ids, '', false ) ) {
					self::clear_tracking_option_cache( $option_name );
					return $updated_ids;
				}
				continue;
			}

			$query = $wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s AND BINARY autoload = BINARY %s",
				$encoded_ids,
				$option_name,
				$stored_value,
				$option_row->autoload
			);
			$rows_updated = $wpdb->query( $query );
			if ( false === $rows_updated ) {
				throw new \RuntimeException( 'Chronopost tracking queue database update failed.' );
			}
			if ( 1 === (int) $rows_updated ) {
				self::clear_tracking_option_cache( $option_name, $autoloaded );
				return $updated_ids;
			}
		}

		throw new \RuntimeException( 'Chronopost tracking queue changed too often to update safely.' );
	}

	private static function read_tracking_order_queue() {
		$option_row = self::read_tracking_queue_option_row( chronopost_order::ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME );
		$stored_value = null === $option_row ? null : $option_row->option_value;
		return self::normalize_tracking_order_ids( json_decode( null === $stored_value ? '[]' : $stored_value, true ) );
	}

	private static function read_tracking_queue_option_row( $option_name ) {
		global $wpdb;
		self::clear_tracking_option_cache( $option_name );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $option_name ) );
		if ( ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( 'Chronopost tracking queue database read failed.' );
		}
		return is_object( $row ) && isset( $row->option_value, $row->autoload ) ? $row : null;
	}

	private static function clear_tracking_option_cache( $option_name, $clear_alloptions = false ) {
		if ( $clear_alloptions ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $option_name, 'options' );
	}

	private static function is_tracking_option_autoloaded( $autoload ) {
		return in_array( strtolower( (string) $autoload ), [ 'yes', 'on', 'auto', 'auto-on' ], true );
	}

	private static function normalize_tracking_order_ids( $order_ids, $max_occurrences = 1 ) {
		if ( ! is_array( $order_ids ) ) {
			$order_ids = is_scalar( $order_ids ) ? [ $order_ids ] : [];
		}

		$normalized_ids = [];
		$occurrence_counts = [];
		foreach ( $order_ids as $order_id ) {
			if ( is_int( $order_id ) && $order_id > 0 ) {
				$normalized_id = $order_id;
			} elseif ( is_string( $order_id ) && ctype_digit( $order_id ) && (int) $order_id > 0 ) {
				$normalized_id = (int) $order_id;
			} else {
				continue;
			}

			$occurrences = $occurrence_counts[ $normalized_id ] ?? 0;
			if ( $occurrences < $max_occurrences ) {
				$normalized_ids[] = $normalized_id;
				$occurrence_counts[ $normalized_id ] = $occurrences + 1;
			}
		}

		return $normalized_ids;
	}

	public static function update_all_status( $refresh_queue = false ) {
		global $wpdb;

		if ( self::$tracking_in_progress ) {
			return;
		}

		$lock_name = 'wms_cp_tracking_' . md5( DB_NAME . $wpdb->prefix );
		$lock_acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );
		if ( '1' !== (string) $lock_acquired ) {
			if ( null === $lock_acquired ) {
				wms_logger( 'Chronopost tracking: database lock unavailable; synchronization deferred.' );
			}
			return;
		}
		self::$tracking_in_progress = true;

		try {
			if ( $refresh_queue ) {
				$order_class = new chronopost_order();
				$order_class->add_orders_to_update();
			}

			$orders_to_update = self::get_tracking_order_queue();
			$deadline = microtime( true ) + self::STATUS_UPDATE_MAX_SECONDS;
			$is_classic = 'jwt' !== chronopost_connection_manager::get_default_connection_type();

			foreach ( array_chunk( $orders_to_update, self::STATUS_UPDATE_BATCH_SIZE ) as $batch ) {
				foreach ( $batch as $order_id ) {
					if ( microtime( true ) >= $deadline || ! self::owns_tracking_lock( $lock_name ) ) {
						return;
					}

					try {
						$retry = self::update_order_tracking( $order_id, $is_classic, $lock_name );
					} catch ( \Throwable $exception ) {
						$retry = true;
						wms_logger( 'Chronopost tracking: order ' . $order_id . ' deferred after a processing error.' );
					}

					if ( ! self::owns_tracking_lock( $lock_name ) ) {
						return;
					}
					try {
						self::checkpoint_tracking_order( $order_id, $retry );
					} catch ( \Throwable $exception ) {
						wms_logger( 'Chronopost tracking: queue checkpoint failed; order ' . $order_id . ' remains queued.' );
						return;
					}
				}
			}
		} finally {
			self::$tracking_in_progress = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	private static function owns_tracking_lock( $lock_name ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $lock_name ) );
	}

	private static function update_order_tracking( $order_id, $is_classic, $lock_name ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || in_array( $order->get_status(), [ 'completed', 'cancelled', 'refunded', 'failed', 'checkout-draft', 'trash' ], true ) ) {
			return false;
		}
		if ( self::should_skip_delivered_order( $order, $is_classic ) ) {
			return false;
		}

		$shipment_data = $order->get_meta( '_wms_chronopost_shipment_data', true );
		$parcels = $shipment_data['_wms_outward_parcels']['_wms_parcels'] ?? [];
		if ( empty( $parcels ) || ! is_array( $parcels ) ) {
			return true;
		}

		$label = new chronopost_label();
		$api = new chronopost_api_helper();
		$statuses = [];
		$latest_event = null;
		$latest_date = 0;

		foreach ( $parcels as $parcel ) {
			if ( ! is_array( $parcel ) ) {
				$statuses[] = false;
				continue;
			}
			$tracking_number = $parcel['_wms_parcel_skybill_number'] ?? '';
			$label->payload = [];
			if ( ! $label->build_tracking_payload( $order, $tracking_number ) ) {
				$statuses[] = false;
				continue;
			}
			$result = $api->get_status( $label->payload );
			if ( ! is_object( $result ) || ! isset( $result->errorCode ) || 0 != $result->errorCode || empty( $result->listEventInfoComp->events ) ) {
				$statuses[] = false;
				continue;
			}
			$events = is_array( $result->listEventInfoComp->events ) ? $result->listEventInfoComp->events : [ $result->listEventInfoComp->events ];
			$statuses[] = self::get_status_from_events( $events );
			foreach ( $events as $event ) {
				if ( ! is_object( $event ) ) {
					continue;
				}
				$date = strtotime( str_replace( '/', '-', $event->eventDate ?? '' ) );
				if ( $date && $date >= $latest_date ) {
					$latest_event = $event;
					$latest_date = $date;
				}
			}
		}

		if ( ! self::owns_tracking_lock( $lock_name ) ) {
			return true;
		}
		$has_usable_status = false;
		foreach ( $statuses as $parcel_status ) {
			if ( false !== $parcel_status ) {
				$has_usable_status = true;
				break;
			}
		}
		if ( ! $has_usable_status ) {
			return true;
		}

		$status = self::aggregate_parcel_statuses( $statuses );
		$is_delivered = chronopost_order::WC_WMS_DELIVERED === $status;
		if ( $latest_event ) {
			$order->update_meta_data( self::LAST_EVENT_CODE_META_KEY, self::normalize_tracking_code( $latest_event->code ?? '' ) );
			$order->update_meta_data( self::LAST_EVENT_DATE_META_KEY, $latest_date );
			$order->update_meta_data( self::LAST_EVENT_LABEL_META_KEY, $latest_event->eventLabel ?? '' );
		}
		$order->update_meta_data( self::IS_DELIVERED_META_KEY, $is_delivered ? self::IS_DELIVERED_META_VALUE_TRUE : self::IS_DELIVERED_META_VALUE_FALSE );
		if ( $is_classic && $status && 'wc-' . $order->get_status() !== $status ) {
			$order->set_status( $status );
		}
		$order->save();

		return ! $is_delivered;
	}

	private static function aggregate_parcel_statuses( $statuses ) {
		if ( empty( $statuses ) ) {
			return false;
		}
		$unique_statuses = array_unique( $statuses, SORT_REGULAR );
		if ( 1 === count( $unique_statuses ) ) {
			return reset( $unique_statuses );
		}
		if ( in_array( chronopost_order::WC_WMS_DELIVERED, $statuses, true ) || in_array( chronopost_order::WC_WMS_TRANSIT, $statuses, true ) ) {
			return chronopost_order::WC_WMS_TRANSIT;
		}
		return false;
	}

	public static function register_parcels_from_order( $order, $is_return_order = false ) {
		if ( empty( $order ) ) {
			wms_enqueue_message( __( 'Error while registering parcels for order => Order is empty.' ), 'error' );

			return false;
		}

		if ( ! chronopost_parcel::check_parcel_dimensions( $order ) )
			return false;

		$whitelist = [ "FR", "DE", "AT", "BE", "EE", "LV", "LT", "LU", "NL", "PT", "CH", "GB" ];

		if ( $is_return_order && ! in_array( $order->get_shipping_country(), $whitelist ) ) {
			wms_enqueue_message( __( 'Return labels are not available for this country', 'wc-multishipping' ), 'error' );

			return false;
		}

		$label_class = new chronopost_label();
		$api_helper = new chronopost_api_helper();

		$result = ! $is_return_order ? $label_class->build_outcome_payload( $order ) : $label_class->build_income_payload( $order );

		if ( empty( $result ) ) {
			if ( ! empty( $label_class->errors ) )
				wms_enqueue_message( $label_class->errors, 'error' );

			return false;
		}

		$test_account = self::TEST_ACCOUNT_NUMBER === trim( (string) ( $label_class->payload['headerValue']['accountNumber'] ?? '' ) );
		if ( ! wms_is_pro_package() ) {
			$test_account = 'sandbox' === wms_free_label_proxy_client::pin_operation_dimension( 'carrier_environment', $test_account ? 'sandbox' : 'unattested', 'sandbox' );
		}

		$api_result = $api_helper->register_multishipphing_parcels( $label_class->payload );
		if ( is_object( $api_result ) ) {
			$api_result->wms_test_account = $test_account;
		}

		if ( empty( $api_result ) )
			return false;


		if ( ! self::store_parcels_information( $order, $api_result, $is_return_order ) )
			return false;


		return true;
	}

	public static function get_number_of_parcels( $order ) {
		return $order->get_meta( '_wms_chronopost_parcels_number', true ) ?: 1;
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

	public static function check_parcel_dimensions( $order ) {
		if ( empty( $order ) ) {
			wms_enqueue_message( __( 'Can\'t check dimensions => No order selected', 'wc-multishipping' ), 'error' );

			return false;
		}

		$shipping_method_id = chronopost_order::get_shipping_method_name( $order );
		if ( empty( $shipping_method_id ) )
			return false;

		$parcels_dimensions = static::get_parcels_dimensions( $order );
		if ( empty( $parcels_dimensions ) )
			return false;

		return static::check_dimensions_values( $shipping_method_id, $parcels_dimensions );
	}

	public static function check_dimensions_values( $shipping_method_id, $parcels_dimensions ) {
		foreach ( $parcels_dimensions as $one_parcel_dimension ) {

			if ( empty( $one_parcel_dimension['weight'] ) ) {
				wms_enqueue_message(
					__( 'Parcel weight is invalid. You should check the order\'s product weights or the parcel weight (in your order edition page).', 'wc-multishipping' ),
					'error'
				);

				return false;
			}

			if ( in_array( $shipping_method_id, chronopost_order::ID_SHIPPING_METHODS_RELAY, true ) ) {

				$max_weight_kg = 20;
				$max_size = 100; // cm
				$max_global_size = 250; //cm
			} else {
				$max_weight_kg = 30;
				$max_size = 150; // cm
				$max_global_size = 300; // cm
			}
			$max_weight = wc_get_weight( $max_weight_kg, get_option( 'woocommerce_weight_unit' ), 'kg' );
			if ( $one_parcel_dimension['weight'] > $max_weight ) {
				wms_enqueue_message( sprintf( __( 'Parcel dimensions exceed the weight limit (%s kg)', 'wc-multishipping' ), $max_weight_kg ), 'error' );

				return false;
			}
			if ( $one_parcel_dimension['width'] > $max_size || $one_parcel_dimension['height'] > $max_size || $one_parcel_dimension['length'] > $max_size ) {
				wms_enqueue_message( sprintf( __( 'Parcel dimensions exceed the size limit (%s cm)', 'wc-multishipping' ), $max_size ), 'error' );

				return false;
			}
			if ( $one_parcel_dimension['width'] + ( 2 * $one_parcel_dimension['height'] ) + ( 2 * $one_parcel_dimension['length'] ) > $max_global_size ) {
				wms_enqueue_message( sprintf( __( 'Parcel dimensions exceed the total (L+2H+2l) size limit (%s cm)', 'wc-multishipping' ), $max_global_size ), 'error' );

				return false;
			}
		}

		return true;
	}


	public static function store_parcels_information( $order, $api_result, $return = false ) {
		if ( empty( $order ) || empty( $api_result ) || empty( $api_result->reservationNumber ) || empty( $api_result->resultParcelValue ) ) {
			wms_enqueue_message( __( 'Error while storing information => Missing parameter.' ), 'error' );

			return false;
		}
		$labels_type = ( ! $return ? '_wms_outward_parcels' : '_wms_inward_parcels' );

		$shipping_method_id = chronopost_order::get_shipping_method_name( $order );
		if ( empty( $shipping_method_id ) )
			return false;

		if ( ! chronopost_parcel::check_parcel_dimensions( $order ) )
			return false;
		$parcels_dimensions = chronopost_parcel::get_parcels_dimensions( $order );

		$new_shipment_data = [ 
			'_wms_shipping_provider' => 'chronopost',
			$labels_type => [ 
				'_wms_shipping_provider_method_id' => $shipping_method_id,
				'_wms_reservation_number' => $api_result->reservationNumber,
			],
		];


		if ( ! is_array( $api_result->resultParcelValue ) )
			$api_result->resultParcelValue = [ $api_result->resultParcelValue ];

		$tracking_infos = [];
		foreach ( $api_result->resultParcelValue as $parcel_number => $one_parcel ) {
			if ( empty( $one_parcel->skybillNumber ) ) {
				wms_logger( 'Error in function: store_outward_parcels_information ' );
				wms_logger( sprintf( '---- Details : Skybill Number is empty => %d' ), wms_display_value( $one_parcel->skybillNumber ) );

				return false;
			}

			$new_parcel = [ 
				'_wms_parcel_skybill_number' => $one_parcel->skybillNumber,
				'_wms_parcel' => (array) $one_parcel,
				'_wms_chronopost_parcel_dimensions' => $parcels_dimensions[ $parcel_number ],
			];
			$new_shipment_data[ $labels_type ]['_wms_parcels'][] = $new_parcel;
		}


		if ( ! $return && ! empty( $api_result->wms_test_account ) ) {
			$new_shipment_data[ $labels_type ]['_wms_label_test_account'] = true;
		}
		$stored_outward = $return ? [] : wms_tracking_notifier::stored_outward( $order->get_id(), '_wms_chronopost_shipment_data' );
		$old_shipment_data = $order->get_meta( '_wms_chronopost_shipment_data', true );
		$shipment_data_to_save = ( is_array( $old_shipment_data ) ? array_merge( $old_shipment_data, $new_shipment_data ) : $new_shipment_data );

		$order->update_meta_data( '_wms_chronopost_shipment_data', $shipment_data_to_save );
		if ( ! $return ) {
			$order->update_meta_data( self::IS_DELIVERED_META_KEY, self::IS_DELIVERED_META_VALUE_FALSE );
		}
		wms_tracking_notifier::save_order( $order, $return ? '_wms_chronopost_shipment_data' : [ '_wms_chronopost_shipment_data', self::IS_DELIVERED_META_KEY ] );
		if ( ! $return && empty( $api_result->wms_test_account ) ) {
			$new_numbers = array_diff(
				array_map( 'trim', array_map( 'strval', array_column( $new_shipment_data[ $labels_type ]['_wms_parcels'], '_wms_parcel_skybill_number' ) ) ),
				wms_tracking_notifier::live_numbers( $stored_outward )
			);
			wms_tracking_notifier::outward_saved( $order, '_wms_chronopost_shipment_data', 'chronopost', $new_numbers );
		}

		return true;
	}

	public static function store_parcel_labels_from_order( $order, $is_return_order = false ) {
		$shipment_data = $order->get_meta( '_wms_chronopost_shipment_data', true );
		$label_type = ( ! $is_return_order ? '_wms_outward_parcels' : '_wms_inward_parcels' );

		if ( empty( $shipment_data ) || empty( $shipment_data[ $label_type ]['_wms_parcels'] ) ) {
			wms_enqueue_message( sprintf( 'Error while storing parcel labels for order %s => Shipment information are missing.', $order->get_id() ), 'error' );

			return false;
		}

		$reservation_number = $shipment_data[ $label_type ]['_wms_reservation_number'];
		if ( empty( $reservation_number ) ) {
			wms_enqueue_message( sprintf( 'Error while storing parcel labels for order %s => Reservation number is missing.', $order->get_id() ), 'error' );

			return false;
		}

		$label_class = new chronopost_label();

		$label = $label_class->generate_labels_from_api( $reservation_number );
		if ( empty( $label ) )
			return false;


		if ( ! class_exists( 'PDF_lib' ) )
			include( WMS_LIB . 'PDF_lib.class.php' );

		$tracking_number = '';
		ob_start();
		$label_file_name = 'parcel_labels.pdf';
		$label_content_file = fopen( sys_get_temp_dir() . DS . $label_file_name, 'w' );
		fwrite( $label_content_file, $label );
		fclose( $label_content_file );

		$file_to_download_name = get_temp_dir() . 'wms_chronopost.label_(' . $reservation_number . ').pdf';

		$splitted_pdf_pages = @\PDF_lib::split_pdf( sys_get_temp_dir() . DS . $label_file_name, \PDF_lib::DESTINATION__STRING, $file_to_download_name, 2 );

		if ( empty( $splitted_pdf_pages ) ) {
			wms_enqueue_message( sprintf( 'Error while storing parcel labels for order %s => Can\'t split pages.', $order->get_id() ), 'error' );

			return false;
		}

		foreach ( $shipment_data[ $label_type ]['_wms_parcels'] as $parcel_number => $one_parcel ) {

			if ( $is_return_order ) {
				if ( empty( $shipment_data['_wms_outward_parcels']['_wms_parcels'][ $parcel_number ]['_wms_parcel_skybill_number'] ) ) {
					wms_enqueue_message( sprintf( 'Error while storing parcel labels for order %s => Can\'t find outward order to attach inward label to.', $order->get_id() ), 'error' );
					break;
				}
				$tracking_number = $shipment_data['_wms_outward_parcels']['_wms_parcels'][ $parcel_number ]['_wms_parcel_skybill_number'];
			}

			if ( empty( $one_parcel['_wms_parcel_skybill_number'] ) ) {
				wms_enqueue_message( sprintf( 'Error while storing parcel labels for order %s => Can\'t find inward skybill number.', $order->get_id() ), 'error' );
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
				wms_enqueue_message( sprintf( 'Error while storing parcel labels for order %s => SQL issue.', $order->get_id() ), 'error' );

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
			$shipment_data = $order->get_meta( '_wms_chronopost_shipment_data', true );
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
			$shipment_data = $order->get_meta( '_wms_chronopost_shipment_data', true );
			if ( empty( $shipment_data ) || empty( $shipment_data['_wms_outward_parcels'] ) && empty( $shipment_data['_wms_inward_parcels'] ) )
				continue;

			foreach ( $label_type as $one_label_type ) {

				if ( empty( $shipment_data[ $one_label_type ] ) )
					continue;

				foreach ( $shipment_data[ $one_label_type ]['_wms_parcels'] as $one_shipment ) {
					if ( empty( $one_shipment['_wms_parcel_skybill_number'] ) ) {
						wms_enqueue_message( sprintf( 'Error while getting tracking numbers from order %s => No skybill number found for this order.', $one_order_id ), 'error' );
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

		$parcels_number = $order->get_meta( '_wms_chronopost_parcels_number', true ) ?: 0;

		$parcels_dimensions = $order->get_meta( '_wms_chronopost_parcels_dimensions', true );
		if ( empty( $parcels_dimensions ) )
			$parcels_dimensions = [];

		if ( empty( $parcels_dimensions ) || ! is_array( $parcels_dimensions ) ) {
			for ( $i = 0; $i <= $parcels_number; $i++ ) {

				$parcels_dimensions[ $i ] = [ 
					'weight' => self::get_total_weight( $order->get_items() ),
					'length' => 1,
					'height' => 1,
					'width' => 1,
				];
			}
		}

		return $parcels_dimensions;
	}

	public static function get_ad_valorem_insurance_amount( $order ) {
		$order_insurance_enable = $order->get_meta( '_wms_chronopost_add_insurance', true );
		if ( '' === $order_insurance_enable )
			$order_insurance_enable = get_option( 'wms_chronopost_section_insurance_ad_valorem_enabled' );

		if ( empty( $order_insurance_enable ) )
			return 0;

		$post_meta_insurance_amount = (float) $order->get_meta( '_wms_chronopost_insurance_amount', true );
		if ( $post_meta_insurance_amount === 0 )
			return 0;

		$order_total_amount = (float) $order->get_total() - $order->get_shipping_total();

		$amount_to_insure = ! empty( $post_meta_insurance_amount ) ? $post_meta_insurance_amount : $order_total_amount;

		$amount_to_insure = min( $amount_to_insure, 20000 );

		$wms_config_insurance_min_amount = (float) get_option( 'wms_chronopost_section_insurance_ad_valorem_min_amount' );
		if ( $amount_to_insure < $wms_config_insurance_min_amount )
			return 0;

		return (int) $amount_to_insure * 100;
	}

	public static function get_tracking_url( $tracking_number ) {
		return str_replace( '{tracking_number}', $tracking_number, static::TRACKING_URL );
	}

	private static function get_status_from_code( $code ) {
		$code = self::normalize_tracking_code( $code );
		if ( empty( $code ) )
			return false;

		$status_from_code = [ 
			'DC' => chronopost_order::WC_WMS_READY_TO_SHIP,
			'PC' => chronopost_order::WC_WMS_TRANSIT,
			'SC' => chronopost_order::WC_WMS_TRANSIT,
			'CL' => chronopost_order::WC_WMS_TRANSIT,
			'EC' => chronopost_order::WC_WMS_TRANSIT,
			'TS' => chronopost_order::WC_WMS_TRANSIT,
			'SD' => chronopost_order::WC_WMS_TRANSIT,
			'TA' => chronopost_order::WC_WMS_TRANSIT,
			'RB' => chronopost_order::WC_WMS_TRANSIT,
			'AB' => chronopost_order::WC_WMS_TRANSIT,
			'SM' => chronopost_order::WC_WMS_TRANSIT,
			'D' => chronopost_order::WC_WMS_DELIVERED,
			'D1' => chronopost_order::WC_WMS_DELIVERED,
			'D2' => chronopost_order::WC_WMS_DELIVERED,
			'D3' => chronopost_order::WC_WMS_DELIVERED,
			'D4' => chronopost_order::WC_WMS_DELIVERED,
			'D5' => chronopost_order::WC_WMS_DELIVERED,
			'R' => chronopost_order::WC_WMS_DELIVERED,
		];

		if ( empty( $status_from_code[ $code ] ) )
			return false;

		return $status_from_code[ $code ];
	}

	private static function get_status_from_events( $events ) {
		if ( empty( $events ) ) {
			return false;
		}

		$events = is_array( $events ) ? $events : [ $events ];
		$latest_known_status = false;

		foreach ( array_reverse( $events ) as $event ) {
			if ( ! is_object( $event ) || empty( $event->code ) ) {
				continue;
			}

			$status = self::get_status_from_code( $event->code );
			if ( chronopost_order::WC_WMS_DELIVERED === $status ) {
				return $status;
			}

			if ( false === $latest_known_status && false !== $status ) {
				$latest_known_status = $status;
			}
		}

		return $latest_known_status;
	}

	private static function normalize_tracking_code( $code ) {
		return trim( (string) $code );
	}

	private static function requeue_order( &$orders_to_update, $order_id ) {
		if ( ! in_array( $order_id, $orders_to_update, true ) ) {
			$orders_to_update[] = $order_id;
		}
	}

	private static function should_skip_delivered_order( $order, $is_classic_connection ) {
		return $is_classic_connection
			&& self::IS_DELIVERED_META_VALUE_TRUE === $order->get_meta( self::IS_DELIVERED_META_KEY, true );
	}

}
