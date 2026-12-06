<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_email;

class relais_colis_email extends abstract_email
{
    const SHIPPING_PROVIDER_DISPLAYED_NAME = 'Relais Colis';
    const SHIPPING_PROVIDER_ID = 'relais_colis';

    protected function delete_attachment( $file_name ) {
    }

    public static function get_order_class()
    {
        return new relais_colis_order();
    }

    public static function get_parcel_class()
    {
        return new relais_colis_parcel();
    }
}
