<?php

namespace WCMultiShipping\inc\admin\partials\orders\relais_colis;

use WCMultiShipping\inc\admin\partials\orders\mondial_relay\mondial_relay_orders_list_table;

class relais_colis_orders_list_table extends mondial_relay_orders_list_table {
    const SHIPPING_PROVIDER_NAME = 'Relais Colis';

    protected function supports_free_label_generation() {
        return true;
    }
}
