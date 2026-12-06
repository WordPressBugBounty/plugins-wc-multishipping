<?php

namespace WCMultiShipping\inc\admin\classes\abstract_classes;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WCMultiShipping\inc\admin\classes\config\config_class;
use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;

abstract class abstract_order {
	const PICKUP_INFO_META_KEY = '';

	const UPDATE_STATUS_PERIOD = '-90 days';
	const ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME = 'wms_order_ids_to_update_tracking';

	const SHIPPING_PROVIDER_DISPLAYED_NAME = '';
	const SHIPPING_PROVIDER_ID = '';

	public $helper;

	public $from = '';
	public $join = [];
	public $where = [];

	abstract static protected function get_integration_helper();

	abstract static protected function delete_label_meta_from_tracking_numbers( $tracking_numbers );

	public function __construct() {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {

			$this->from = "{$wpdb->prefix}wc_orders";

			$this->join[ "{$wpdb->prefix}woocommerce_order_items" ] = "INNER JOIN {$wpdb->prefix}woocommerce_order_items
            ON {$wpdb->prefix}wc_orders.id = {$wpdb->prefix}woocommerce_order_items.order_id";

			$this->join[ "{$wpdb->prefix}woocommerce_order_itemmeta" ] = "JOIN {$wpdb->prefix}woocommerce_order_itemmeta 
		    ON {$wpdb->prefix}woocommerce_order_itemmeta.order_item_id = {$wpdb->prefix}woocommerce_order_items.order_item_id";

			$this->join[ "{$wpdb->prefix}wc_orders_addresses" ] = "INNER JOIN {$wpdb->prefix}wc_order_addresses
            ON {$wpdb->prefix}wc_orders.id = {$wpdb->prefix}wc_order_addresses.order_id";

			$this->where[] = "({$wpdb->prefix}woocommerce_order_itemmeta.meta_key = 'method_id'
            AND {$wpdb->prefix}woocommerce_order_itemmeta.meta_value IN " . self::get_shipping_method_sql_condition() . "
            AND ({$wpdb->prefix}wc_orders.status <> 'trash' AND {$wpdb->prefix}wc_orders.status <> 'auto-draft' AND {$wpdb->prefix}wc_orders.status <> 'wc-checkout-draft'))";
		} else {
			$this->from = "{$wpdb->prefix}posts";

			$this->join[ "{$wpdb->prefix}woocommerce_order_items" ] = "INNER JOIN {$wpdb->prefix}woocommerce_order_items
            ON {$wpdb->prefix}woocommerce_order_items.order_id = {$wpdb->prefix}posts.ID";

			$this->join[ "{$wpdb->prefix}woocommerce_order_itemmeta" ] = "INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS {$wpdb->prefix}woocommerce_order_itemmeta
            ON {$wpdb->prefix}woocommerce_order_itemmeta.order_item_id = {$wpdb->prefix}woocommerce_order_items.order_item_id";

			$this->join[ "{$wpdb->prefix}postmeta" ] = "INNER JOIN {$wpdb->prefix}postmeta
            ON {$wpdb->prefix}postmeta.post_id = {$wpdb->prefix}woocommerce_order_items.order_id";

			$this->where[] = "({$wpdb->prefix}posts.post_type = 'shop_order' OR {$wpdb->prefix}posts.post_type = 'shop_order_placehold') 
        	AND ({$wpdb->prefix}woocommerce_order_itemmeta.meta_key = 'method_id'
			AND {$wpdb->prefix}woocommerce_order_itemmeta.meta_value IN " . self::get_shipping_method_sql_condition() . ")
			AND ({$wpdb->prefix}posts.post_status <> 'trash' AND {$wpdb->prefix}posts.post_status <> 'auto-draft')";
		}
	}

	public function get_orders( $current_page = 10, $per_page = 0, $args = [], $filters = [] ) {
		global $wpdb;

		$current_page = absint( $current_page );
		$per_page = absint( $per_page );

		$additional_where_conditions = $this->add_where_conditions( $filters );
		if ( ! empty( $additional_where_conditions ) )
			$this->where = array_merge( $additional_where_conditions, $this->where );

		$query = "SELECT DISTINCT {$wpdb->prefix}woocommerce_order_items.order_id, " . $this->from . ".*";
		$query .= " FROM $this->from ";
		$query .= implode( ' ', $this->join );
		$query .= ' WHERE ' . implode( ' AND ', $this->where );

		$query .= $this->add_order_by( $args );

		if ( 0 < $current_page && 0 < $per_page ) {
			$offset = absint( ( $current_page - 1 ) * $per_page );
			$query .= " LIMIT $per_page OFFSET $offset";
		}

		$results = $wpdb->get_results( $query );

		$orders_id = [];
		if ( $results ) {
			foreach ( $results as $result ) {
				$orders_id[] = $result->order_id;
			}
		}

		return $orders_id;
	}

	public static function count_all_orders() {
		$order_query = new static();

		return $order_query->count_orders();
	}

	public static function count_label_eligible_orders( $filters = [] ) {
		$terminal_statuses = [
			'wc-completed',
			'wc-cancelled',
			'wc-refunded',
			'wc-failed',
			'wc-checkout-draft',
			static::WC_WMS_READY_TO_SHIP,
			static::WC_WMS_TRANSIT,
			static::WC_WMS_DELIVERED,
			static::WC_WMS_ANOMALY,
		];
		$eligible_statuses = array_values( array_diff( array_keys( wc_get_order_statuses() ), $terminal_statuses ) );
		$requested_statuses = array_values( array_filter( (array) ( $filters['woo_status'] ?? [] ) ) );

		if ( ! empty( $requested_statuses ) ) {
			$eligible_statuses = array_values( array_intersect( $eligible_statuses, $requested_statuses ) );
			if ( empty( $eligible_statuses ) ) {
				return 0;
			}
		}

		$filters['woo_status'] = $eligible_statuses;
		$order_query = new static();
		$order_query->exclude_orders_with_outward_labels();

		return $order_query->count_orders( $filters );
	}

	private function exclude_orders_with_outward_labels() {
		global $wpdb;

		$is_hpos = OrderUtil::custom_orders_table_usage_is_enabled();
		$meta_table = $is_hpos ? "{$wpdb->prefix}wc_orders_meta" : "{$wpdb->prefix}postmeta";
		$order_id_column = $is_hpos ? 'order_id' : 'post_id';
		$shipment_meta_key = '_wms_' . static::SHIPPING_PROVIDER_ID . '_shipment_data';
		$non_empty_outward_parcels_pattern = 's:20:"_wms_outward_parcels";a:[0-9]+:\\{[^{}]*s:12:"_wms_parcels";a:[1-9][0-9]*:\\{';

		$this->where[] = $wpdb->prepare(
			"NOT EXISTS (
				SELECT 1
				FROM {$meta_table} AS wms_label_meta
				WHERE wms_label_meta.{$order_id_column} = {$wpdb->prefix}woocommerce_order_items.order_id
				AND wms_label_meta.meta_key = %s
				AND wms_label_meta.meta_value REGEXP %s
			)",
			$shipment_meta_key,
			$non_empty_outward_parcels_pattern
		);
	}

	private function count_orders( $filters = [] ) {
		global $wpdb;

		$additional_where_conditions = $this->add_where_conditions( $filters );
		$where = $this->where;
		if ( ! empty( $additional_where_conditions ) ) {
			$where = array_merge( $additional_where_conditions, $where );
		}

		$query = "SELECT COUNT(DISTINCT {$wpdb->prefix}woocommerce_order_items.order_id) AS nb";
		$query .= " FROM $this->from ";
		$query .= implode( ' ', $this->get_count_joins( $filters ) );
		$query .= ' WHERE ' . implode( ' AND ', $where );

		$result = $wpdb->get_row( $query );

		if ( ! empty( $result ) && property_exists( $result, 'nb' ) ) {
			return (int) $result->nb;
		}

		return 0;
	}

	private function get_count_joins( $filters ) {
		$requires_address_join = ! empty( $filters['search'] ) || ! empty( $filters['shipping_country'] );
		if ( $requires_address_join ) {
			return $this->join;
		}

		global $wpdb;
		$joins = $this->join;
		$unused_join = OrderUtil::custom_orders_table_usage_is_enabled()
			? "{$wpdb->prefix}wc_orders_addresses"
			: "{$wpdb->prefix}postmeta";
		unset( $joins[ $unused_join ] );

		return $joins;
	}


	static function get_shipping_method_sql_condition() {
		$class_to_call = get_called_class();
		$chrono_shipping_methods = array_keys( $class_to_call::AVAILABLE_SHIPPING_METHODS );

		array_walk( $chrono_shipping_methods, function (&$text) {
			$text = "'" . $text . "'";
		} );

		return '(' . implode( ',', $chrono_shipping_methods ) . ')';
	}

	private function prepare_in_condition( $values ) {
		global $wpdb;

		$values = array_values(
			array_filter( (array) $values, function ( $value ) {
				return '' !== $value;
			} )
		);

		if ( empty( $values ) ) {
			return '';
		}

		$placeholders = implode( ', ', array_fill( 0, count( $values ), '%s' ) );
		$args = array_merge( [ '(' . $placeholders . ')' ], $values );

		return call_user_func_array( [ $wpdb, 'prepare' ], $args );
	}

	private function add_where_conditions( $request_filters = [] ) {
		$filters = [];
		global $wpdb;

		if ( empty( $request_filters ) )
			return $filters;

		if ( ! empty( $request_filters['search'] ) ) {

			$search = sanitize_text_field( $request_filters['search'] );
			$search_like = '%' . $wpdb->esc_like( $search ) . '%';

			$search_conditions = [
				$wpdb->prepare( "CAST({$wpdb->prefix}woocommerce_order_items.order_id AS CHAR) LIKE %s", $search_like ),
			];


			if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {

				$search_conditions[] = $wpdb->prepare( "DATE_FORMAT({$wpdb->prefix}wc_orders.date_created_gmt, '%%m-%%d-%%Y') LIKE %s", $search_like );


				$search_columns = [
					"{$wpdb->prefix}wc_order_addresses.first_name",
					"{$wpdb->prefix}wc_order_addresses.last_name",
					"{$wpdb->prefix}wc_order_addresses.address_1",
					"{$wpdb->prefix}wc_order_addresses.address_2",
					"{$wpdb->prefix}wc_order_addresses.city",
					"{$wpdb->prefix}wc_order_addresses.state",
					"{$wpdb->prefix}wc_order_addresses.postcode",
					"{$wpdb->prefix}wc_order_addresses.country",
					"{$wpdb->prefix}wc_order_addresses.email",
				];

				foreach ( $search_columns as $search_column ) {
					$search_conditions[] = $wpdb->prepare( "$search_column LIKE %s", $search_like );
				}

				$search_conditions[] = $wpdb->prepare(
					"({$wpdb->prefix}woocommerce_order_items.order_item_type = 'shipping'
	            AND {$wpdb->prefix}woocommerce_order_items.order_item_name LIKE %s)",
					$search_like
				);

				$search_conditions[] = $wpdb->prepare( "{$wpdb->prefix}wc_orders.status LIKE %s", $search_like );
			} else {

				$search_conditions[] = $wpdb->prepare( "DATE_FORMAT({$wpdb->prefix}posts.post_date_gmt, '%%m-%%d-%%Y') LIKE %s", $search_like );

				$shipping_meta_keys = $this->prepare_in_condition( [
					'_shipping_first_name',
					'_shipping_last_name',
					'_shipping_address_1',
					'_shipping_address_2',
					'_shipping_city',
					'_shipping_country',
					'_shipping_postcode',
				] );

				$search_conditions[] = $wpdb->prepare(
					"({$wpdb->prefix}postmeta.meta_key IN {$shipping_meta_keys}
				AND {$wpdb->prefix}postmeta.meta_value LIKE %s)",
					$search_like
				);

				$search_conditions[] = $wpdb->prepare(
					"({$wpdb->prefix}woocommerce_order_items.order_item_type = 'shipping'
	            AND {$wpdb->prefix}woocommerce_order_items.order_item_name LIKE %s)",
					$search_like
				);

				$search_conditions[] = $wpdb->prepare( "{$wpdb->prefix}posts.post_status LIKE %s", $search_like );
			}

			$filters['search'] = '(' . implode( ' OR ', $search_conditions ) . ')';
		}

		foreach ( $request_filters as $one_filter_type => $one_filter_value ) {

			$filter_values = is_array( $one_filter_value ) ? $one_filter_value : [ $one_filter_value ];

			$filter_values = array_filter( $filter_values, function ($value) {
				return ! empty( $value );
			} );

			$request_filters[ $one_filter_type ] = array_map( 'sanitize_text_field', $filter_values );
		}

		if ( ! empty( $request_filters['shipping_country'] ) && ( is_array( $request_filters['shipping_country'] ) ) ) {
			$shipping_countries = $this->prepare_in_condition( $request_filters['shipping_country'] );

			if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
				$filters[] = "{$wpdb->prefix}wc_order_addresses.country IN {$shipping_countries}";
			} else {
				$join_alias = "{$wpdb->prefix}postmeta";

				if ( ! empty( $filters['search'] ) ) {
					$this->join[ $join_alias ] = "INNER JOIN {$wpdb->prefix}postmeta AS postmeta2
				ON {$wpdb->prefix}postmeta.post_id = postmeta2.post_id";
					$join_alias = "postmeta2";
				}

				$filters[] = "($join_alias.meta_key = '_shipping_country'
	            AND $join_alias.meta_value IN {$shipping_countries})";
			}
		}

		if ( ! empty( $request_filters['shipping_methods'] ) && ( is_array( $request_filters['shipping_methods'] ) ) ) {
			$shipping_methods = $this->prepare_in_condition( $request_filters['shipping_methods'] );

			$filters[] = "{$wpdb->prefix}woocommerce_order_itemmeta.meta_key = 'method_id'
	            AND {$wpdb->prefix}woocommerce_order_itemmeta.meta_value
	            IN {$shipping_methods}";
		}

		if ( ! empty( $request_filters['woo_status'] ) && ( is_array( $request_filters['woo_status'] ) ) ) {
			$woo_statuses = $this->prepare_in_condition( $request_filters['woo_status'] );

			if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
				$filters[] = "{$wpdb->prefix}wc_orders.status IN {$woo_statuses}";
			} else {
				$filters[] = "{$wpdb->prefix}posts.post_status IN {$woo_statuses}";
			}
		}


		return $filters;
	}

	private function add_order_by( $args ) {
		global $wpdb;

		if ( empty( $args['orderby'] ) )
			return OrderUtil::custom_orders_table_usage_is_enabled() ? " ORDER BY {$wpdb->prefix}wc_orders.date_created_gmt DESC " : " ORDER BY {$wpdb->prefix}posts.post_date DESC ";


		switch ( $args['orderby'] ) {
			case 'wms_id':
				$ord = 'woocommerce_order_items.order_id';
				break;
			case 'wms_date':
				$ord = OrderUtil::custom_orders_table_usage_is_enabled() ? "wc_orders.date_created_gmt" : "posts.post_date";
				break;
			case 'wms_shipping_method':
				$ord = 'woocommerce_order_items.order_item_name';
				break;
			case 'wms_woo_status':
				$ord = OrderUtil::custom_orders_table_usage_is_enabled() ? "wc_orders.status" : "posts.post_status";
				break;
			default:
				$ord = OrderUtil::custom_orders_table_usage_is_enabled() ? "wc_orders.date_created_gmt" : "posts.post_date";
				break;
		}
		if ( empty( $ord ) ) {
			switch ( $args['orderby'] ) {
				case 'wms_customer':
					$where = OrderUtil::custom_orders_table_usage_is_enabled() ? "{$wpdb->prefix}wc_order_addresses.first_name = " : "postmeta.meta_key = '_shipping_first_name'";
					break;
				case 'wms_address':
					$where = "postmeta.meta_key = '_shipping_address_1'";
					break;
				case 'wms_country':
					$where = "postmeta.meta_key = '_shipping_country'";
					break;
				case 'wms_shipping_method':
					$where = "woocommerce_order_items.order_item_type = 'shipping'";
					break;
				default:
					$where = '';
					break;
			}
			if ( ! empty( $this->where ) ) {
				$this->join[ "{$wpdb->prefix}postmeta" ] = "INNER JOIN {$wpdb->prefix}postmeta ON {$wpdb->prefix}postmeta.post_id = {$wpdb->prefix}order_id.id AND " . $wpdb->prefix . $where;
				$ord = 'postmeta.meta_value';
			}
		}

		$ord = " ORDER BY {$wpdb->prefix}" . $ord . ' ';

		if ( ! empty( $args['order'] ) ) {
			$order = strtoupper( sanitize_text_field( $args['order'] ) );
			if ( in_array( $order, [ 'ASC', 'DESC' ], true ) ) {
				$ord .= $order . ' ';
			}
		}

		return $ord;
	}

	public static function get_all_countries() {
		global $wpdb;
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return $wpdb->get_results(
				"SELECT DISTINCT country
						FROM {$wpdb->prefix}wc_order_addresses
						INNER JOIN {$wpdb->prefix}wc_orders
						ON {$wpdb->prefix}wc_orders.id = {$wpdb->prefix}wc_order_addresses.order_id
						JOIN {$wpdb->prefix}woocommerce_order_items
        				ON {$wpdb->prefix}wc_orders.id = {$wpdb->prefix}woocommerce_order_items.order_id
        			JOIN {$wpdb->prefix}woocommerce_order_itemmeta
        				ON {$wpdb->prefix}woocommerce_order_itemmeta.order_item_id = {$wpdb->prefix}woocommerce_order_items.order_item_id
					WHERE {$wpdb->prefix}woocommerce_order_itemmeta.meta_key = 'method_id'
  						AND {$wpdb->prefix}woocommerce_order_itemmeta.meta_value IN " . self::get_shipping_method_sql_condition()
			);
		} else {
			return $wpdb->get_col(
				"SELECT DISTINCT meta_value
						FROM {$wpdb->prefix}posts
						INNER JOIN {$wpdb->prefix}postmeta
						ON {$wpdb->prefix}postmeta.post_id = {$wpdb->prefix}posts.ID
						WHERE meta_key = '_shipping_country'"
			);
		}
	}

	public static function get_all_woo_status() {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return $wpdb->get_col(
				"SELECT DISTINCT {$wpdb->prefix}wc_orders.status
					FROM {$wpdb->prefix}wc_orders
         			JOIN {$wpdb->prefix}woocommerce_order_items
        				ON {$wpdb->prefix}wc_orders.id = {$wpdb->prefix}woocommerce_order_items.order_id
        			JOIN {$wpdb->prefix}woocommerce_order_itemmeta
        				ON {$wpdb->prefix}woocommerce_order_itemmeta.order_item_id = {$wpdb->prefix}woocommerce_order_items.order_item_id
					WHERE {$wpdb->prefix}woocommerce_order_itemmeta.meta_key = 'method_id'
  						AND {$wpdb->prefix}woocommerce_order_itemmeta.meta_value IN " . self::get_shipping_method_sql_condition() . "
					ORDER BY {$wpdb->prefix}wc_orders.status ASC"
			);
		} else {
			return $wpdb->get_col(
				"SELECT DISTINCT {$wpdb->prefix}posts.post_status
					FROM {$wpdb->prefix}posts
         			JOIN {$wpdb->prefix}woocommerce_order_items
        				ON {$wpdb->prefix}posts.id = {$wpdb->prefix}woocommerce_order_items.order_id
        			JOIN {$wpdb->prefix}woocommerce_order_itemmeta
        				ON {$wpdb->prefix}woocommerce_order_itemmeta.order_item_id = {$wpdb->prefix}woocommerce_order_items.order_item_id
					WHERE {$wpdb->prefix}woocommerce_order_itemmeta.meta_key = 'method_id'
  						AND {$wpdb->prefix}woocommerce_order_itemmeta.meta_value IN " . self::get_shipping_method_sql_condition() . "
					ORDER BY {$wpdb->prefix}posts.post_status ASC"
			);
		}
	}


	public static function get_shipping_method_name( $order ) {
		if ( empty( $order ) ) {
			wms_enqueue_message( __( 'Can not get shipping method name => No order selected.', 'wc-multishipping' ) );

			return false;
		}

		if ( is_int( $order ) )
			$order = wc_get_order( $order );

		$order_shipping_method = $order->get_shipping_methods();
		$shipping_method = reset( $order_shipping_method );

		return empty( $shipping_method ) ? false : $shipping_method->get_method_id();
	}


	public static function has_recoverable_saved_label( $order, $is_return_order = false ) {
		return false;
	}

	public static function can_resume_without_credit( $order, $is_return_order = false ) {
		if ( empty( $order ) ) {
			return false;
		}
		if ( static::has_recoverable_saved_label( $order, $is_return_order ) ) {
			return true;
		}
		if ( wms_free_label_proxy_client::has_dispatched_operation( static::SHIPPING_PROVIDER_ID, $order->get_id(), $is_return_order ) ) {
			return true;
		}
		if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID && ! $is_return_order
			&& \WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_free_v2_adapter::has_open_credit( $order->get_id() ) ) {
			return true;
		}
		return false;
	}

	private static function label_failure_diagnostics( $properties ) {
		if ( 'mondial_relay' !== static::SHIPPING_PROVIDER_ID || 'v1' !== ( $properties['api_version'] ?? '' ) ) {
			return [];
		}
		return \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::label_failure_diagnostics();
	}

	public static function register_parcels_labels( $order, $is_return_order = false ) {
		if ( empty( $order ) || ! isset( $is_return_order ) )
			return false;

		if ( wms_is_pro_package() ) {
			$license = config_class::is_license_valid();
			if ( empty( $license->status ) ) {
				wms_enqueue_message( __( 'Unable to generate label : ', 'wc-multishipping' ) . $license->message, 'error' );
				return false;
			}
		}

		$labels_information = static::get_labels_from_order( $order->get_id() );
		if ( empty( $labels_information ) && $is_return_order ) {
			wms_enqueue_message( sprintf( __( 'Inward label can not be generated for order n°%s as the order has not been sent yet', 'wc-multishipping' ), $order->get_id() ), 'error' );

			return false;
		}

		$integration_helper = static::get_integration_helper();
		$parcel_class = $integration_helper->get_parcel_class();

		$telemetry = '\WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry';
		$properties = [
			'carrier' => static::SHIPPING_PROVIDER_ID,
			'plan_tier' => wms_is_pro_package() ? 'pro' : 'free',
			'direction' => $is_return_order ? 'return' : 'outward',
		];
		if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID ) {
			$properties += \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::label_telemetry_dimensions( $order, $is_return_order );
		}
		$free_quota_lock = '';
		if ( ! wms_is_pro_package() && in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost' ], true ) ) {
			$free_quota_lock = ( new wms_free_label_proxy_client() )->acquire_quota_lock();
			if ( '' === $free_quota_lock ) {
				wms_enqueue_message( __( 'Une autre génération d’étiquette gratuite est en cours. Réessayez dans un instant. Aucun envoi n’a été créé.', 'wc-multishipping' ), 'warning' );
				return false;
			}
			if ( ( new wms_free_label_proxy_client() )->get_remaining() < 1 && ! static::can_resume_without_credit( $order, $is_return_order ) ) {
				( new wms_free_label_proxy_client() )->release_quota_lock( $free_quota_lock );
				wms_enqueue_message( __( 'Votre quota d’étiquettes gratuites est épuisé. Les nouvelles générations n’ont pas été traitées.', 'wc-multishipping' ), 'warning' );
				return false;
			}
			$uses_direct_v2 = 'mondial_relay' === static::SHIPPING_PROVIDER_ID && \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::use_v2_for_labels();
			if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID && ! $uses_direct_v2 && ! $is_return_order
				&& class_exists( \WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_free_v2_adapter::class )
				&& \WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_free_v2_adapter::has_open_credit( $order->get_id() ) ) {
				( new wms_free_label_proxy_client() )->release_quota_lock( $free_quota_lock );
				wms_enqueue_message( __( 'Une étiquette Mondial Relay API V2 gratuite est en cours pour cette commande. Réactivez « Utiliser l’API V2 » et relancez la génération pour la finaliser. Aucun envoi n’a été créé.', 'wc-multishipping' ), 'error' );
				return false;
			}
			if ( ! $uses_direct_v2 && ! wms_free_label_proxy_client::begin_operation( static::SHIPPING_PROVIDER_ID, $order->get_id(), $is_return_order ) ) {
				( new wms_free_label_proxy_client() )->release_quota_lock( $free_quota_lock );
				wms_enqueue_message( __( 'Unable to prepare this label request. Please try again.', 'wc-multishipping' ), 'error' );
				return false;
			}
		}
		try {
			if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID ) {
				\WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::$last_dispatch_dimensions = null;
				\WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::$label_failure_context = [];
			}
			if ( ! $parcel_class::register_parcels_from_order( $order, $is_return_order ) ) {
				if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID && is_array( \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::$last_dispatch_dimensions ) ) {
					$properties = array_merge( $properties, \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::$last_dispatch_dimensions );
				}
				$telemetry::track( 'shipping_label_generation_failed', array_merge( $properties, self::label_failure_diagnostics( $properties ), [ 'failure_stage' => 'carrier_registration' ] ) );
				return false;
			}
			if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID ) {
				$saved_dimensions = \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::saved_label_dimensions( wc_get_order( $order->get_id() ), $is_return_order );
				if ( $saved_dimensions ) {
					$properties = array_merge( $properties, $saved_dimensions );
				}
			}
			if ( ! $parcel_class::store_parcel_labels_from_order( $order, $is_return_order ) ) {
				$telemetry::track( 'shipping_label_generation_failed', array_merge( $properties, self::label_failure_diagnostics( $properties ), [ 'failure_stage' => 'label_storage' ] ) );
				return false;
			}
			if ( ! wms_is_pro_package() && in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost' ], true ) ) {
				wms_free_label_proxy_client::complete_operation();
			}
		} finally {
			if ( '' !== $free_quota_lock ) {
				( new wms_free_label_proxy_client() )->release_quota_lock( $free_quota_lock );
			}
		}
		$telemetry::track( 'shipping_label_generation_completed', $properties );

		if ( ! wms_is_pro_package() ) {
			( new wms_free_label_proxy_client() )->clear_label_pdfs();
		}

		wms_enqueue_message( __( 'Label successfully generated', 'wc-multishipping' ) );


		if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID ) {
			$shipment = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
			$outward = $shipment['_wms_outward_parcels'] ?? [];
			if ( 'v2' === ( $outward['_wms_label_api_version'] ?? '' ) && 'sandbox' === ( $outward['_wms_label_environment'] ?? '' ) ) {
				return true;
			}
		}


		return true;
	}

	public static function is_wms_shipping_method( $order ) {
		$method_id = self::get_shipping_method_name( $order );
		$available_relay_shipping_methods = static::ID_SHIPPING_METHODS_RELAY;

		if ( ! in_array( $method_id, $available_relay_shipping_methods ) )
			return false;

		return true;
	}

	public static function get_tracking_numbers_from_order( $order_id, $is_return_order = false ) {
		if ( empty( $order_id ) )
			return [];

		$order = wc_get_order( $order_id );
		if ( empty( $order ) )
			return [];
		
		$shipment_data = $order->get_meta( '_wms_' . static::SHIPPING_PROVIDER_ID . '_shipment_data', true );
		if ( empty( $shipment_data ) || empty( $shipment_data['_wms_outward_parcels']['_wms_parcels'] ) )
			return false;


		$label_type = ( ! $is_return_order ? '_wms_outward_parcels' : '_wms_inward_parcels' );
		$tracking_numbers = [];

		foreach ( $shipment_data[ $label_type ]['_wms_parcels'] as $one_parcel ) {
			if ( empty( $one_parcel ) || empty( $one_parcel['_wms_parcel_skybill_number'] ) )
				continue;

			$tracking_numbers[] = $one_parcel['_wms_parcel_skybill_number'];
		}

		return $tracking_numbers;
	}

	protected static function get_label_order_scope( $order_id ) {
		return 'mondial_relay' === static::SHIPPING_PROVIDER_ID ? (int) $order_id : null;
	}

	public static function get_labels_from_order( $order_id, $is_return_order = false ) {

		$tracking_numbers = self::get_tracking_numbers_from_order( $order_id, $is_return_order );
		if ( empty( $tracking_numbers ) )
			return false;

		$integration_helper = static::get_integration_helper();
		$label_class = $integration_helper->get_label_class();
		$labels = [];
		$label_order_scope = static::get_label_order_scope( $order_id );

		foreach ( $tracking_numbers as $one_tracking_number ) {
			if ( empty( $one_tracking_number ) )
				continue;

			$label_information = null === $label_order_scope ? $label_class::get_info_from_tracking_numbers( $one_tracking_number ) : $label_class::get_info_from_order( $one_tracking_number, $label_order_scope );
			if ( empty( $label_information ) )
				continue;


			$labels[ $one_tracking_number ]['outward'] = $label_information;
		}

		return $labels;
	}

	function add_orders_to_update() {
		global $wpdb;

		$fromDate = date( 'Y-m-d', strtotime( self::UPDATE_STATUS_PERIOD ) );

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$this->where[] = "{$wpdb->prefix}wc_orders.date_created_gmt > '" . $fromDate . "'";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'wc-completed')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'wc-cancelled')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'wc-refunded')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'wc-failed')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'wc-checkout-draft')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'wc-pending')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'trash')";
			$this->where[] = "({$wpdb->prefix}wc_orders.status <> 'auto-draft')";
		} else {
			$this->where[] = "{$wpdb->prefix}posts.post_date > '" . $fromDate . "'";
			$this->where[] = "({$wpdb->prefix}postmeta.meta_value IS NULL OR {$wpdb->prefix}postmeta.meta_value = '0')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'wc-completed')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'wc-cancelled')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'wc-refunded')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'wc-failed')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'wc-checkout-draft')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'wc-pending')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'trash')";
			$this->where[] = "({$wpdb->prefix}posts.post_status <> 'auto-draft')";
		}

		$matching_order_ids = $this->get_orders();
		if ( empty( $matching_order_ids ) )
			return;

		$url_id_to_update_encoded = get_option( static::ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME );
		if ( ! empty( $url_id_to_update_encoded ) ) {
			$url_id_to_update = json_decode( $url_id_to_update_encoded, true );

			if ( ! is_array( $url_id_to_update ) ) {
				$url_id_to_update = [ $url_id_to_update ];
			}

			$new_order_ids_to_update = array_merge( $url_id_to_update, $matching_order_ids );
			$new_order_ids_to_update = array_unique( $new_order_ids_to_update );
		} else {
			$new_order_ids_to_update = $matching_order_ids;
		}

		$encoded_matching_orders_ids = is_array( $new_order_ids_to_update ) ? json_encode( $new_order_ids_to_update ) : '[]';

		update_option( static::ORDER_IDS_TO_UPDATE_NAME_OPTION_NAME, $encoded_matching_orders_ids );
	}
}
