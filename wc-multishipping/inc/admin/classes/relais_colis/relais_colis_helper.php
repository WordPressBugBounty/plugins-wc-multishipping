<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_helper;
use WCMultiShipping\inc\admin\partials\orders\relais_colis\relais_colis_orders_list_table;

class relais_colis_helper extends abstract_helper {
	const SHIPPING_PROVIDER_DISPLAYED_NAME = 'Relais Colis';
	const SHIPPING_PROVIDER_ID = 'relais_colis';

	public function __construct() {
		static $registered = false;
		if ( $registered ) return;
		$registered = true;
		if ( is_admin() ) {
			new relais_colis_settings();
			add_action( 'wp_ajax_wms_rc_admin_pickup', [ relais_colis_admin_pickup::class, 'ajax' ] );
		}
		add_action( relais_colis_parcel::TRACK_HOOK, [ relais_colis_parcel::class, 'track' ] );
		add_action( 'woocommerce_before_order_object_save', [ relais_colis_parcel::class, 'record_order_status_source' ], PHP_INT_MAX );
	}

	public function add_admin_shipping_method_selection( $item_id, $item ) {
		relais_colis_admin_pickup::render( $item_id, $item );
	}

	public function save_admin_shipping_method_selection( $post_id ) {
	}

	public function add_admin_order_page_assets( $order ) {
	}

	public function clean_labels( $id ) {
		if ( ! wc_get_order( $id ) || ! wms_table_exists() ) return;
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'wms_labels', [ 'order_id' => $id, 'shipping_provider' => self::SHIPPING_PROVIDER_ID ] );
		wp_clear_scheduled_hook( relais_colis_parcel::TRACK_HOOK, [ (int) $id ] );
	}

	public static function ensure_label_table() {
		if ( is_admin() && ! wms_table_exists() ) {
			\WCMultiShipping\inc\admin\classes\update_class::create_wms_db();
		}
	}

	public static function is_shipping_method_enabled() {
		return 'yes' === get_option( 'wms_relais_colis_enable', 'no' );
	}

	public function display_order_tables_relais_colis() {
		static::ensure_label_table();
		$orders_table = new relais_colis_orders_list_table();
		$orders_table->helper_class = $this;

		$params = [];
		$orders_table->prepare_items( $params );

		return $orders_table->display_table();
	}

	public function do_order_status_changed_actions( $order_id, $status_from, $status_to, $order ) {
	}

	public function generate_woocommerce_email( $emails ) {
		$emails[ 'wms_' . static::SHIPPING_PROVIDER_ID . '_tracking' ] = new relais_colis_email();

		return $emails;
	}

	public static function get_order_class() {
		return new relais_colis_order();
	}

	public static function get_meta_box_class() {
		return new relais_colis_meta_box();
	}

	public static function get_label_class() {
		return new relais_colis_label();
	}

	public static function get_parcel_class() {
		return new relais_colis_parcel();
	}

	public static function get_api_helper_class() {
		return new relais_colis_api();
	}

	public static function get_shipping_methods_class() {
		return new relais_colis_shipping_methods();
	}

}
