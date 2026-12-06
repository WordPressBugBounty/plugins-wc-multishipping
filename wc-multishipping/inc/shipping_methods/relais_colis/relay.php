<?php

namespace WCMultiShipping\inc\shipping_methods\relais_colis;

use WCMultiShipping\inc\admin\classes\relais_colis\relais_colis_shipping_methods;
use WCMultiShipping\inc\shipping_methods\abstract_shipping;

class relay extends abstract_shipping {
	const ID = 'relais_colis_relay';
	const WMS_ALL_SHIPPING_CLASS_CODE = 'all';
	const MAX_WEIGHT_KG = 20;

	public function __construct( $instance_id = 0 ) {
		$this->id = self::ID;
		$this->method_title = __( 'Relais Colis - Point Relais', 'wc-multishipping' );
		$this->method_description = '';
		parent::__construct( $instance_id );
	}

	public function init_form_fields() {
		$this->instance_form_fields = [
			'title' => [
				'title' => __( 'Title', 'woocommerce' ),
				'type' => 'text',
				'description' => __( 'This controls the title seen by the user during checkout.', 'woocommerce' ),
				'default' => $this->method_title,
				'desc_tip' => true,
			],
			'title_if_free' => [
				'title' => __( 'Title if free', 'wc-multishipping' ),
				'type' => 'text',
				'default' => __( 'Free Shipping', 'woocommerce' ),
			],
			'packaging_weight' => [
				'title' => __( 'Packaging weight (kg)', 'wc-multishipping' ),
				'type' => 'number',
				'default' => 0,
				'custom_attributes' => [ 'min' => 0, 'step' => 0.001 ],
			],
			'management_fees' => [
				'title' => __( 'Add management fees', 'wc-multishipping' ),
				'type' => 'number',
				'default' => 0,
				'custom_attributes' => [ 'min' => 0, 'step' => 0.01 ],
			],
			'shipping_rates' => [
				'title' => __( 'Rates', 'wc-multishipping' ),
				'type' => 'shipping_rates',
				'description' => __( 'Rates by weight', 'wc-multishipping' ),
				'default' => [],
			],
		];
	}

	public function calculate_shipping( $package = [] ) {
		if ( ! get_option( 'wms_relais_colis_activation_key' ) || 'yes' !== get_option( 'wms_relais_colis_enable', 'no' ) || 'FR' !== ( $package['destination']['country'] ?? '' ) || ! relais_colis_shipping_methods::get_one_country_capabilities_info( 'FR', self::ID ) ) {
			return;
		}

		if ( WC()->cart && count( WC()->cart->get_shipping_packages() ) > 1 ) return;

		$unit = get_option( 'woocommerce_weight_unit', 'kg' );
		$total_weight = (float) $this->get_option( 'packaging_weight', 0 );
		$shipping_classes = [];
		foreach ( ( $package['contents'] ?? [] ) as $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product ) {
				continue;
			}
			$total_weight += (float) wc_get_weight( (float) $product->get_weight() * (float) ( $item['quantity'] ?? 1 ), 'kg', $unit ?: 'kg' );
			$shipping_classes[] = (string) $product->get_shipping_class_id();
		}
		if ( $total_weight > self::MAX_WEIGHT_KG ) {
			return;
		}
		$shipping_classes = array_unique( $shipping_classes );

		$matching_rates = [];
		foreach ( (array) $this->get_rates() as $rate ) {
			if ( ! is_array( $rate ) ) continue;
			$classes = $rate['shipping_class'] ?? [ self::WMS_ALL_SHIPPING_CLASS_CODE ];
			$classes = is_array( $classes ) ? $classes : [ $classes ];
			$min = (float) wc_get_weight( (float) ( $rate['min'] ?? 0 ), 'kg', $unit ?: 'kg' );
			$max = (float) wc_get_weight( (float) ( $rate['max'] ?? 0 ), 'kg', $unit ?: 'kg' );
			if ( $total_weight >= $min && $total_weight < $max && ( in_array( self::WMS_ALL_SHIPPING_CLASS_CODE, $classes, true ) || array_intersect( $classes, $shipping_classes ) ) ) {
				$matching_rates[] = $rate;
			}
		}
		if ( empty( $matching_rates ) ) {
			return;
		}

		$cost = max( array_map( 'floatval', array_column( $matching_rates, 'price' ) ) );
		$cost += (float) $this->get_option( 'management_fees', 0 );
		$rate = [
			'id' => $this->get_rate_id(),
			'label' => ( 0.0 === $cost && $this->get_option( 'title_if_free' ) ) ? $this->get_option( 'title_if_free' ) : $this->title,
			'cost' => $cost,
		];
		$this->add_rate( $rate );
	}
}
