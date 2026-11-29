<?php
namespace WCMultiShipping;

defined( 'ABSPATH' ) || exit;

function wms_version_shipping_packages( $packages ) {
    foreach ( $packages as &$package ) {
        $package['wms_shipping_registry_revision'] = '20261123';
    }
    unset( $package );
    return $packages;
}

add_filter( 'woocommerce_cart_shipping_packages', __NAMESPACE__ . '\\wms_version_shipping_packages', 1000 );
