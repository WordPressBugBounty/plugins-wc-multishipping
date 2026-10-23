<?php

namespace WCMultiShipping\inc\shipping_methods\mondial_relay;

use WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_shipping_methods;
use WCMultiShipping\inc\shipping_methods\abstract_shipping;

class mondial_relay_abstract_shipping extends abstract_shipping {
	const WMS_ALL_SHIPPING_CLASS_CODE = 'all';

	protected $country_capabilities;

	protected $product_code;

	protected $return_product_code;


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
				'title' => __( 'Title if free', 'woocommerce' ),
				'type' => 'text',
				'description' => __( 'This controls the title seen by the user during checkout if shipping is free.', 'woocommerce' ),
				'default' => __( 'Free Shipping', 'woocommerce' ),
				'desc_tip' => true,
			],
			'pricing_condition' => [ 
				'title' => __( 'Pricing Condition', 'wc-multishipping' ),
				'type' => 'pricing_condition_radio',
				'description' => __( 'Decide whether pricing is calculated based on weight or cart amount', 'wc-multishipping' ),
				'default' => '',
				'desc_tip' => true,
			],
			'free_shipping' => [ 
				'title' => __( 'Always free', 'wc-multishipping' ),
				'type' => 'checkbox',
				'description' => __( 'Check if you want this shipping methods to be always free', 'wc-multishipping' ),
				'default' => '',
				'label' => ' ',
				'desc_tip' => true,
			],
			'free_shipping_condition' => [ 
				'title' => __( 'Free if the amount is superior than', 'wc-multishipping' ),
				'type' => 'free_shipping_condition',
				'description' => __( 'Set the minimal amount of the order for shipping price to be free', 'wc-multishipping' ),
				'default' => '',
				'desc_tip' => true,
			],
			'management_fees' => [ 
				'title' => __( 'Add management fees', 'wc-multishipping' ),
				'type' => 'number',
				'description' => __( 'Add fix management fees to the shipping price', 'wc-multishipping' ),
				'default' => 0,
				'desc_tip' => true,
				'custom_attributes' => [ 
					'step' => 0.01,
					'min' => 0,
				],
			],
			'packaging_weight' => [ 
				'title' => __( 'Packaging weight (kg)', 'wc-multishipping' ),
				'type' => 'number',
				'description' => __( 'Add a fix weight (kg) to the order to include it in the final weight', 'wc-multishipping' ),
				'default' => 0,
				'desc_tip' => true,
				'custom_attributes' => [ 
					'min' => 0,
					'step' => 0.001,
				],
			],
			'shipping_rates' => [ 
				'title' => __( 'Rates', 'wc-multishipping' ),
				'type' => 'shipping_rates',
				'description' => __( 'Rates by weight', 'wc-multishipping' ),
				'default' => '',
				'desc_tip' => true,
			],
		];
	}


	public function calculate_shipping( $package = [] ) {
		$cost = null;
		$debug_mode = get_option( 'wms_mondial_relay_debug_mode', true );
		$is_admin = current_user_can( 'manage_woocommerce' );
		
		if ( mondial_relay_shipping_methods::get_one_country_capabilities_info( $package['destination']['country'], $this->id ) ) {
			$woocommerce_weight_unit = get_option( 'woocommerce_weight_unit', 'kg' );
			$total_weight_in_woocommerce_unit = wc_get_weight(
				(float) $this->get_option( 'packaging_weight', 0 ),
				$woocommerce_weight_unit,
				'kg'
			);

			$total_price = get_option( 'wms_mondial_relay_price_before_discount', 'yes' ) === 'no' ? $package['contents_cost'] : $package['cart_subtotal'];

			$cart_shipping_classes = [];
			$rates = $this->get_rates();
			$pricing_condition = $this->get_pricing_condition();

			foreach ( $rates as $id => $one_rate ) {
				$shipping_class = $one_rate['shipping_class'] ?? [ self::WMS_ALL_SHIPPING_CLASS_CODE ];
				$rates[ $id ]['shipping_class'] = is_array( $shipping_class ) ? $shipping_class : [ $shipping_class ];
			}

			foreach ( $package['contents'] as $item ) {
				$product = $item['data'];
				$total_weight_in_woocommerce_unit += (float) $product->get_weight() * $item['quantity'];
				$cart_shipping_classes[] = $product->get_shipping_class_id();
			}
			$total_weight = self::weight_in_kg( $total_weight_in_woocommerce_unit, $woocommerce_weight_unit );

			$cart_shipping_classes = array_unique( $cart_shipping_classes );

			$free_shipping_amount = $this->get_option( 'free_shipping_condition', -1 );


			$matching_rates = [];

			foreach ( $rates as $one_rate ) {
				if ( ! empty( array_intersect( $one_rate['shipping_class'], $cart_shipping_classes ) ) || in_array( self::WMS_ALL_SHIPPING_CLASS_CODE, $one_rate['shipping_class'] ) ) {
					if ( 'weight' == $pricing_condition ) {
						$rate_min_weight = self::weight_in_kg( $one_rate['min'], $woocommerce_weight_unit );
						$rate_max_weight = self::weight_in_kg( $one_rate['max'], $woocommerce_weight_unit );

						if ( $total_weight >= $rate_min_weight && $total_weight < $rate_max_weight ) {
							$matching_rates[] = $one_rate;
						}
					} elseif ( 'cart_amount' == $pricing_condition ) {
						if ( $total_price >= $one_rate['min'] && $total_price < $one_rate['max'] ) {
							$matching_rates[] = $one_rate;
						}
					}
				}
			}

			if ( empty( $matching_rates ) ) {
				$this->add_debug_message( [
					'debug_mode' => $debug_mode,
					'is_admin' => $is_admin,
					'total_weight' => $total_weight,
					'total_price' => $total_price,
					'pricing_condition' => $pricing_condition,
					'rates' => self::rates_in_kg_for_debug( $rates, $woocommerce_weight_unit, $pricing_condition ),
					'weight_unit' => 'kg',
					'reason' => 'no_matching_rates',
					'carrier_name' => 'Mondial Relay'
				] );

				return;
			}

			$matching_rates_shipping_classes = [];

			foreach ( $cart_shipping_classes as $one_shipping_class_id ) {

				if ( ! empty( $one_shipping_class_id ) ) {
					$matching_rates_shipping_classes[ $one_shipping_class_id ] = array_filter(
						$matching_rates,
						function ($rate) use ($one_shipping_class_id) {
							return in_array( $one_shipping_class_id, $rate['shipping_class'] );
						}
					);
				}

				if ( empty( $matching_rates_shipping_classes[ $one_shipping_class_id ] ) || '0' == $one_shipping_class_id ) {
					$matching_rates_shipping_classes[ $one_shipping_class_id ] = array_filter(
						$matching_rates,
						function ($rate) use ($one_shipping_class_id) {
							return in_array( self::WMS_ALL_SHIPPING_CLASS_CODE, $rate['shipping_class'] );
						}
					);
				}
			}

			if ( empty( $matching_rates_shipping_classes ) ) {
				$this->add_debug_message( [
					'debug_mode' => $debug_mode,
					'is_admin' => $is_admin,
					'total_weight' => $total_weight,
					'total_price' => $total_price,
					'pricing_condition' => $pricing_condition,
					'cart_shipping_classes' => $cart_shipping_classes,
					'rates' => self::rates_in_kg_for_debug( $rates, $woocommerce_weight_unit, $pricing_condition ),
					'weight_unit' => 'kg',
					'reason' => 'no_matching_shipping_classes',
					'carrier_name' => 'Mondial Relay'
				] );
				return;
			}


			$shipping_method_prices = [];
			foreach ( $matching_rates_shipping_classes as $shipping_class_id => $one_shipping_method_rate ) {
				foreach ( $one_shipping_method_rate as $one_rate ) {
					if ( ! isset( $shipping_method_prices[ $shipping_class_id ] ) || $shipping_method_prices[ $shipping_class_id ] > $one_rate['price'] ) {
						$shipping_method_prices[ $shipping_class_id ] = $one_rate['price'];
					}
				}
			}
			foreach ( $shipping_method_prices as $onePrice ) {
				if ( null === $cost || $onePrice > $cost ) {
					$cost = $onePrice;
				}
			}

			$free_shipping_amount = $this->get_option( 'free_shipping_condition', -1 );
			if ( $this->get_option( 'free_shipping', 'no' ) == 'yes' || ( $free_shipping_amount > 0 && $total_price >= $free_shipping_amount ) ) {
				$cost = 0;
			}


			$management_fees = $this->get_option( 'management_fees', 0 );
			if ( ! empty( $management_fees ) && null !== $cost ) {
				$cost += $management_fees;
			}

			if ( null !== $cost ) {
				$rate = [ 
					'id' => $this->get_rate_id(),
					'label' => ( $cost == 0 && $this->get_option( 'title_if_free', 0 ) ? $this->get_option( 'title_if_free' ) : $this->title ),
					'cost' => $cost,
				];
				$this->add_rate( $rate );
			}
		}
	}

	private static function weight_in_kg( $weight, $from_unit ) {
		return (float) wc_get_weight( (float) $weight, 'kg', $from_unit ?: 'kg' );
	}

	private static function rates_in_kg_for_debug( $rates, $from_unit, $pricing_condition ) {
		if ( 'weight' !== $pricing_condition ) {
			return $rates;
		}

		foreach ( $rates as $id => $rate ) {
			if ( isset( $rate['min'] ) ) {
				$rates[ $id ]['min'] = self::weight_in_kg( $rate['min'], $from_unit );
			}
			if ( isset( $rate['max'] ) ) {
				$rates[ $id ]['max'] = self::weight_in_kg( $rate['max'], $from_unit );
			}
		}

		return $rates;
	}

}
