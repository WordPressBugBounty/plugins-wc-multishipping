<?php


namespace Composer\Autoload;

class ComposerStaticInitc1838129a0c2f26030dbfde21ff4245d
{
    public static $prefixLengthsPsr4 = array (
        'W' =>
        array (
            'WCMultiShipping\\' => 16,
        ),
        'P' =>
        array (
            'Psr\\Container\\' => 14,
        ),
    );

    public static $prefixDirsPsr4 = array (
        'WCMultiShipping\\' =>
        array (
            0 => __DIR__ . '/../..' . '/',
        ),
        'Psr\\Container\\' =>
        array (
            0 => __DIR__ . '/..' . '/psr/container/src',
        ),
    );

    public static $classMap = array (
        'Composer\\InstalledVersions' => __DIR__ . '/..' . '/composer/InstalledVersions.php',
        'Psr\\Container\\ContainerExceptionInterface' => __DIR__ . '/..' . '/psr/container/src/ContainerExceptionInterface.php',
        'Psr\\Container\\ContainerInterface' => __DIR__ . '/..' . '/psr/container/src/ContainerInterface.php',
        'Psr\\Container\\NotFoundExceptionInterface' => __DIR__ . '/..' . '/psr/container/src/NotFoundExceptionInterface.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_email' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_email.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_helper' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_helper.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_label' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_label.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_meta_box' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_meta_box.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_order' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_order.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_parcel' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_parcel.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_settings' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_settings.php',
        'WCMultiShipping\\inc\\admin\\classes\\abstract_classes\\abstract_shipping_methods' => __DIR__ . '/../..' . '/inc/admin/classes/abstract_classes/abstract_shipping_methods.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\auth\\chronopost_auth_interface' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/auth/chronopost_auth_interface.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\auth\\chronopost_auth_jwt' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/auth/chronopost_auth_jwt.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\auth\\chronopost_auth_soap' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/auth/chronopost_auth_soap.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_api_helper' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_api_helper.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_checkout_telemetry' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_checkout_telemetry.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_connection_manager' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_connection_manager.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_email' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_email.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_helper' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_helper.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_label' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_label.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_meta_box' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_meta_box.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_order' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_order.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_parcel' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_parcel.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_pro_order_model' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_pro_order_model.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_pro_rest_api' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_pro_rest_api.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_settings' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_settings.php',
        'WCMultiShipping\\inc\\admin\\classes\\chronopost\\chronopost_shipping_methods' => __DIR__ . '/../..' . '/inc/admin/classes/chronopost/chronopost_shipping_methods.php',
        'WCMultiShipping\\inc\\admin\\classes\\config\\config_class' => __DIR__ . '/../..' . '/inc/admin/classes/config/config_class.php',
        'WCMultiShipping\\inc\\admin\\classes\\config\\wms_onboarding' => __DIR__ . '/../..' . '/inc/admin/classes/config/wms_onboarding.php',
        'WCMultiShipping\\inc\\admin\\classes\\customer\\wms_customer_registration' => __DIR__ . '/../..' . '/inc/admin/classes/customer/wms_customer_registration.php',
        'WCMultiShipping\\inc\\admin\\classes\\deactivation\\wms_deactivation_feedback' => __DIR__ . '/../..' . '/inc/admin/classes/deactivation/wms_deactivation_feedback.php',
        'WCMultiShipping\\inc\\admin\\classes\\free_label_generation\\wms_free_label_proxy_client' => __DIR__ . '/../..' . '/inc/admin/classes/free_label_generation/wms_free_label_proxy_client.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_direct_adapter' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_direct_adapter.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_free_trial_adapter' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_free_trial_adapter.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_free_v2_adapter' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_free_v2_adapter.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_label_generator_factory' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_label_generator_factory.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_label_generator_interface' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_label_generator_interface.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_pro_direct_adapter' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_pro_direct_adapter.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\label_generation\\mondial_relay_v2_adapter' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/label_generation/mondial_relay_v2_adapter.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_api_helper' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_api_helper.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_email' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_email.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_helper' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_helper.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_label' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_label.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_meta_box' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_meta_box.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_order' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_order.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_parcel' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_parcel.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_settings' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_settings.php',
        'WCMultiShipping\\inc\\admin\\classes\\mondial_relay\\mondial_relay_shipping_methods' => __DIR__ . '/../..' . '/inc/admin/classes/mondial_relay/mondial_relay_shipping_methods.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_admin_pickup' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_admin_pickup.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_api' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_api.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_email' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_email.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_helper' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_helper.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_label' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_label.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_meta_box' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_meta_box.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_order' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_order.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_parcel' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_parcel.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_settings' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_settings.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_shipping_methods' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_shipping_methods.php',
        'WCMultiShipping\\inc\\admin\\classes\\relais_colis\\relais_colis_telemetry' => __DIR__ . '/../..' . '/inc/admin/classes/relais_colis/relais_colis_telemetry.php',
        'WCMultiShipping\\inc\\admin\\classes\\telemetry\\wms_telemetry' => __DIR__ . '/../..' . '/inc/admin/classes/telemetry/wms_telemetry.php',
        'WCMultiShipping\\inc\\admin\\classes\\tracking\\wms_tracking_notifier' => __DIR__ . '/../..' . '/inc/admin/classes/tracking/wms_tracking_notifier.php',
        'WCMultiShipping\\inc\\admin\\classes\\update_class' => __DIR__ . '/../..' . '/inc/admin/classes/update_class.php',
        'WCMultiShipping\\inc\\admin\\partials\\orders\\abstract_classes\\wms_orders_list_table' => __DIR__ . '/../..' . '/inc/admin/partials/orders/abstract_classes/wms_orders_list_table.php',
        'WCMultiShipping\\inc\\admin\\partials\\orders\\chronopost\\chronopost_orders_list_table' => __DIR__ . '/../..' . '/inc/admin/partials/orders/chronopost/chronopost_orders_list_table.php',
        'WCMultiShipping\\inc\\admin\\partials\\orders\\mondial_relay\\mondial_relay_orders_list_table' => __DIR__ . '/../..' . '/inc/admin/partials/orders/mondial_relay/mondial_relay_orders_list_table.php',
        'WCMultiShipping\\inc\\admin\\partials\\orders\\relais_colis\\relais_colis_orders_list_table' => __DIR__ . '/../..' . '/inc/admin/partials/orders/relais_colis/relais_colis_orders_list_table.php',
        'WCMultiShipping\\inc\\admin\\partials\\settings\\wms_partial_settings_button' => __DIR__ . '/../..' . '/inc/admin/partials/settings/wms_partial_settings_button.php',
        'WCMultiShipping\\inc\\admin\\partials\\shipping\\wms_partial_shipping_rates' => __DIR__ . '/../..' . '/inc/admin/partials/shipping/wms_partial_shipping_rates.php',
        'WCMultiShipping\\inc\\admin\\views\\wms_view_order' => __DIR__ . '/../..' . '/inc/admin/views/wms_view_order.php',
        'WCMultiShipping\\inc\\admin\\wms_admin_init' => __DIR__ . '/../..' . '/inc/admin/wms_admin_init.php',
        'WCMultiShipping\\inc\\front\\pickup\\abstract_classes\\abstract_pickup_widget' => __DIR__ . '/../..' . '/inc/front/pickup/abstract_classes/abstract_pickup_widget.php',
        'WCMultiShipping\\inc\\front\\pickup\\chronopost\\chronopost_pickup_widget' => __DIR__ . '/../..' . '/inc/front/pickup/chronopost/chronopost_pickup_widget.php',
        'WCMultiShipping\\inc\\front\\pickup\\mondial_relay\\mondial_relay_pickup_widget' => __DIR__ . '/../..' . '/inc/front/pickup/mondial_relay/mondial_relay_pickup_widget.php',
        'WCMultiShipping\\inc\\front\\pickup\\relais_colis\\relais_colis_pickup_widget' => __DIR__ . '/../..' . '/inc/front/pickup/relais_colis/relais_colis_pickup_widget.php',
        'WCMultiShipping\\inc\\front\\wms_front_init' => __DIR__ . '/../..' . '/inc/front/wms_front_init.php',
        'WCMultiShipping\\inc\\helpers\\classes\\wms_asset_manager' => __DIR__ . '/../..' . '/inc/helpers/classes/wms_asset_manager.php',
        'WCMultiShipping\\inc\\shipping_methods\\abstract_shipping' => __DIR__ . '/../..' . '/inc/shipping_methods/abstract_shipping.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_10' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_10.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_13' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_13.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_13_fresh' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_13_fresh.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_13_instance_agence' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_13_instance_agence.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_18' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_18.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_18_ambient' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_18_ambient.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_18_freeze' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_18_freeze.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_18_fresh' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_18_fresh.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_2shop' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_2shop.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_2shop_europe' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_2shop_europe.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_abstract_shipping' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_abstract_shipping.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_ambient_13' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_ambient_13.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_ambient_relais_13' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_ambient_relais_13.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_classic' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_classic.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_classic_fresh' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_classic_fresh.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_consigne' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_consigne.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_express' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_express.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_relais' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_relais.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_relais_dom' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_relais_dom.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_relais_europe' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_relais_europe.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_relais_fresh_13' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_relais_fresh_13.php',
        'WCMultiShipping\\inc\\shipping_methods\\chronopost\\chronopost_same_day' => __DIR__ . '/../..' . '/inc/shipping_methods/chronopost/chronopost_same_day.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\colis_drive' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/colis_drive.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\domicile_1_livreur' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/domicile_1_livreur.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\domicile_inf_30' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/domicile_inf_30.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\lockers' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/lockers.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\mondial_relay_abstract_shipping' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/mondial_relay_abstract_shipping.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\point_relais' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/point_relais.php',
        'WCMultiShipping\\inc\\shipping_methods\\mondial_relay\\point_relais_lockers' => __DIR__ . '/../..' . '/inc/shipping_methods/mondial_relay/point_relais_lockers.php',
        'WCMultiShipping\\inc\\shipping_methods\\relais_colis\\relay' => __DIR__ . '/../..' . '/inc/shipping_methods/relais_colis/relay.php',
    );

    public static function getInitializer(ClassLoader $loader)
    {
        return \Closure::bind(function () use ($loader) {
            $loader->prefixLengthsPsr4 = ComposerStaticInitc1838129a0c2f26030dbfde21ff4245d::$prefixLengthsPsr4;
            $loader->prefixDirsPsr4 = ComposerStaticInitc1838129a0c2f26030dbfde21ff4245d::$prefixDirsPsr4;
            $loader->classMap = ComposerStaticInitc1838129a0c2f26030dbfde21ff4245d::$classMap;

        }, null, ClassLoader::class);
    }
}
