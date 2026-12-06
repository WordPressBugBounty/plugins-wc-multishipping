<?php


namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_order;

class relais_colis_order extends abstract_order
{
    const SHIPPING_PROVIDER_DISPLAYED_NAME = 'Relais Colis';
    const SHIPPING_PROVIDER_ID = 'relais_colis';

    const PICKUP_INFO_META_KEY = '_wms_relais_colis_pickup_info';

    const WC_WMS_TRANSIT = 'wc-wms_rc_transit';
    const WC_WMS_DELIVERED = 'wc-wms_rc_delivered';
    const WC_WMS_ANOMALY = 'wc-wms_rc_anomaly';
    const WC_WMS_READY_TO_SHIP = 'wc-wms_rc_ready';

    const WC_WMS_TRANSIT_LABEL = 'En transit';
    const WC_WMS_DELIVERED_LABEL = 'Livré';
    const WC_WMS_ANOMALY_LABEL = 'Anomalie';
    const WC_WMS_READY_TO_SHIP_LABEL = 'Prêt pour la livraison';

    const AVAILABLE_SHIPPING_METHODS = [ 'relais_colis_relay' => 'Relais Colis' ];
    const ID_SHIPPING_METHODS_RELAY = [ 'relais_colis_relay' ];

    public static function get_integration_helper() { return new relais_colis_helper(); }
    public static function get_label_class() { return new relais_colis_label(); }

    public static function delete_label_meta_from_tracking_numbers( $tracking_numbers ) {
        return ! empty( relais_colis_label::get_info_from_tracking_numbers( $tracking_numbers ) );
    }

    public static function register_parcels_labels( $order, $is_return_order = false, $automated = false ) {
        if ( ! $order || ! isset( self::AVAILABLE_SHIPPING_METHODS[ self::get_shipping_method_name( $order ) ] ) ) return false;
        $result = relais_colis_parcel::generate( $order, $is_return_order );
        if ( is_wp_error( $result ) ) {
            wms_enqueue_message( esc_html( $result->get_error_message() ), 'error' );
            if ( $automated ) {
                $order->add_order_note( sprintf( __( 'Étiquette Relais Colis non générée automatiquement : %s', 'wc-multishipping' ), $result->get_error_message() ) );
            }
            return false;
        }
        return true;
    }
}
