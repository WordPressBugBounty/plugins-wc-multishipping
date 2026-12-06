<?php

namespace WCMultiShipping\inc\admin;

use WCMultiShipping\inc\admin\classes\chronopost\chronopost_helper;

use WCMultiShipping\inc\admin\classes\config\config_class;
use WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_helper;
use WCMultiShipping\inc\admin\classes\relais_colis\relais_colis_helper;
use WCMultiShipping\inc\admin\partials\orders\wms_orders_list_table;
use WCMultiShipping\inc\admin\classes\customer\wms_customer_registration;
use WCMultiShipping\inc\admin\classes\deactivation\wms_deactivation_feedback;
use WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry;

use WCMultiShipping\inc\front\pickup\chronopost\chronopost_pickup_widget;
use WCMultiShipping\inc\front\pickup\mondial_relay\mondial_relay_pickup_widget;
use WCMultiShipping\inc\front\pickup\relais_colis\relais_colis_pickup_widget;

defined( 'ABSPATH' ) || die( 'Restricted Access' );

class wms_admin_init {

	public function __construct() {
		add_action(
			'admin_notices',
			function () {
				wms_display_messages();
			}
		);

		add_filter( 'plugin_action_links', [ $this, 'wms_action_links' ], 10, 2 );

		chronopost_helper::register_hooks();
		\WCMultiShipping\inc\admin\classes\chronopost\chronopost_checkout_telemetry::register_admin_hooks();
		mondial_relay_helper::register_hooks();
		relais_colis_helper::register_hooks();
		config_class::register_hooks();
		
		wms_customer_registration::register_hooks();
		
		wms_deactivation_feedback::register_hooks();

		wms_telemetry::register_hooks();
		

		chronopost_pickup_widget::register_hooks();
		mondial_relay_pickup_widget::register_hooks();
		relais_colis_pickup_widget::register_hooks();


	}


	function wms_action_links( $links, $file ) {
		static $this_plugin;

		if ( ! $this_plugin )
			$this_plugin = 'wc-multishipping/wc-multishipping.php';


		if ( $file == $this_plugin ) {
			$settings_link = '<a href="' . admin_url( 'admin.php?page=wc-multishipping' ) . '">' . __( 'Settings', 'wc-multishipping' ) . '</a>';

			array_unshift( $links, $settings_link );
		}

		return $links;
	}


}
