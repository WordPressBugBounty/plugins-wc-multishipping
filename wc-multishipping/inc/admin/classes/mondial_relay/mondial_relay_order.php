<?php


namespace WCMultiShipping\inc\admin\classes\mondial_relay;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_order;

class mondial_relay_order extends abstract_order
{
    const SHIPPING_PROVIDER_DISPLAYED_NAME = 'Mondial Relay';
    const SHIPPING_PROVIDER_ID = 'mondial_relay';

    const PICKUP_INFO_META_KEY = '_wms_mondial_relay_pickup_info';

    const WC_WMS_TRANSIT = 'wc-wms_mr_transit';
    const WC_WMS_DELIVERED = 'wc-wms_mr_delivered';
    const WC_WMS_ANOMALY = 'wc-wms_mr_anomaly';
    const WC_WMS_READY_TO_SHIP = 'wc-wms_mr_ready';

    const WC_WMS_TRANSIT_LABEL = 'En transit';
    const WC_WMS_DELIVERED_LABEL = 'Livré';
    const WC_WMS_ANOMALY_LABEL = 'Anomalie';
    const WC_WMS_READY_TO_SHIP_LABEL = 'Prêt pour la livraison';

    const AVAILABLE_SHIPPING_METHODS = [
        'mondial_relay_colis_drive' => 'Livraison en Colis Drive',
        'mondial_relay_domicile_1_livreur' => 'Livraison Domicile 1 Livreur',
        'mondial_relay_domicile_inf_30' => 'Livraison Domicile <30kg',
        'mondial_relay_point_relais' => 'Livraison Point Relais',
        'mondial_relay_lockers' => 'Livraison Lockers',
        'mondial_relay_point_relais_lockers' => 'Livraison Point Relais et Lockers',
    ];

    const ID_SHIPPING_METHODS_RELAY = [
        'mondial_relay_point_relais',
        'mondial_relay_lockers',
        'mondial_relay_point_relais_lockers',
    ];

    public static function has_recoverable_saved_label($order, $is_return_order = false)
    {
        return !$is_return_order && mondial_relay_parcel::has_recoverable_v2_label($order);
    }

    public static function get_integration_helper()
    {
        return new mondial_relay_helper();
    }

    public static function delete_label_meta_from_tracking_numbers($tracking_numbers, $tracking_order_ids = null, &$label_orders = null)
    {

        if (empty($tracking_numbers)) {
            wms_enqueue_message(__('Unable to delete => Nothing to delete', 'wc-multishipping'));

            return false;
        }

        $label_class = static::get_label_class();
        $authorized_orders = $label_class::get_authorized_label_orders($tracking_numbers, $tracking_order_ids);
        $tracking_by_order = [];
        foreach ($authorized_orders as $label_order) {
            $tracking_by_order[$label_order['order_id']][$label_order['tracking_number']] = true;
        }

        $updates = [];
        foreach ($tracking_by_order as $order_id => $order_tracking_numbers) {
            $order = wc_get_order($order_id);
            if (!$order) {
                return false;
            }
            $shipment_data = $order->get_meta('_wms_mondial_relay_shipment_data', true);
            $changed = false;
            foreach (['_wms_outward_parcels', '_wms_inward_parcels'] as $one_label_type) {
                foreach ($shipment_data[$one_label_type]['_wms_parcels'] ?? [] as $one_key => $one_parcel) {
                    $tracking_number = $one_parcel['_wms_parcel_skybill_number'] ?? '';
                    if (is_scalar($tracking_number) && isset($order_tracking_numbers[$tracking_number])) {
                        unset($shipment_data[$one_label_type]['_wms_parcels'][$one_key]);
                        if ('_wms_outward_parcels' === $one_label_type) {
                            unset($shipment_data['_wms_inward_parcels']['_wms_parcels'][$one_key]);
                        }
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                $updates[] = [$order, $shipment_data];
            }
        }

        foreach ($updates as [$order, $shipment_data]) {
            $order->update_meta_data('_wms_mondial_relay_shipment_data', $shipment_data);
            $saved = $order->save();
            if (false === $saved || is_wp_error($saved)) {
                return false;
            }
        }
        $label_orders = $authorized_orders;
        return true;
    }

    public static function get_label_class()
    {
        return new mondial_relay_label();
    }
}
