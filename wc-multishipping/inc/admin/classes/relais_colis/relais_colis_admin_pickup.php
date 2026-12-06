<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

class relais_colis_admin_pickup {
	public static function render( $item_id, $item ) {
		if ( ! is_a( $item, 'WC_Order_Item_Shipping' ) || ! wms_is_pro_package() ) return;
		$order = $item->get_order();
		if ( ! $order || count( $order->get_shipping_methods() ) !== 1 || self::has_shipment( $order ) ) return;
		$address = self::address( $order );
		if ( 'FR' !== $address['country'] || ! $address['postcode'] ) return;
		wp_enqueue_script( 'wms-rc-admin-pickup', WMS_ADMIN_JS_URL . 'relais-colis-order.js', [], WMS_VERSION, true );
		?>
		<details class="wms-rc-admin-pickup" data-order="<?php echo esc_attr( $order->get_id() ); ?>" data-item="<?php echo esc_attr( $item_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wms_rc_pickup_' . $order->get_id() ) ); ?>">
			<summary><?php esc_html_e( 'Choisir un point Relais Colis', 'wc-multishipping' ); ?></summary>
			<p><?php echo esc_html( trim( $address['postcode'] . ' ' . $address['city'] ) ); ?></p>
			<button class="button wms-rc-find" type="button"><?php esc_html_e( 'Rechercher les relais', 'wc-multishipping' ); ?></button>
			<p role="status" aria-live="polite"></p>
			<label hidden><?php esc_html_e( 'Relais disponible', 'wc-multishipping' ); ?> <select class="wms-rc-candidates"></select></label>
			<button hidden class="button wms-rc-apply" type="button"><?php esc_html_e( 'Affecter ce relais à la commande', 'wc-multishipping' ); ?></button>
		</details>
		<?php
	}

	private static function address( $order ) {
		$address = $order->get_address( 'shipping' );
		return ! empty( $address['postcode'] ) ? $address : $order->get_address( 'billing' );
	}

	private static function has_shipment( $order ) {
		foreach ( [ 'relais_colis', 'mondial_relay', 'chronopost' ] as $provider ) {
			$data = $order->get_meta( '_wms_' . $provider . '_shipment_data' );
			if ( ! empty( $data['pending'] ) || ! empty( $data['_wms_outward_parcels']['_wms_parcels'] ) ) return true;
		}
		return false;
	}

	public static function ajax() {
		$id = absint( $_POST['order_id'] ?? 0 );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_order', $id ) ) {
			wp_send_json_error( __( 'Accès refusé.', 'wc-multishipping' ), 403 );
		}
		check_ajax_referer( 'wms_rc_pickup_' . $id, 'nonce' );
		$order = wc_get_order( $id );
		$item = $order ? $order->get_item( absint( $_POST['item_id'] ?? 0 ) ) : false;
		if ( ! $order || ! is_a( $item, 'WC_Order_Item_Shipping' ) || count( $order->get_shipping_methods() ) !== 1 || ! relais_colis_helper::is_shipping_method_enabled() || ! wms_is_pro_package() || self::has_shipment( $order ) ) {
			wp_send_json_error( __( 'Cette expédition ne peut plus être modifiée.', 'wc-multishipping' ), 409 );
		}
		$address = self::address( $order );
		if ( 'FR' !== $address['country'] ) wp_send_json_error( __( 'Une adresse de livraison en France est requise.', 'wc-multishipping' ), 400 );
		$rows = relais_colis_api::pickups( $address['postcode'], $address['city'], $address['country'] );
		if ( is_wp_error( $rows ) ) wp_send_json_error( $rows->get_error_message(), 422 );
		$selection = sanitize_text_field( wp_unslash( $_POST['relay'] ?? '' ) );
		$choices = [];
		foreach ( $rows as $row ) {
			if ( empty( $row['rc_agency_id'] ) || empty( $row['rc_agency_code'] ) || empty( $row['rc_pseudo_rvc'] ) ) continue;
			$choices[] = [ 'id' => $row['rc_agency_id'], 'name' => $row['name'] . ' – ' . $row['address'] . ', ' . $row['zip_code'] . ' ' . $row['city'] ];
			if ( '' !== $selection && $selection === (string) $row['rc_agency_id'] ) {
				$result = relais_colis_parcel::with_order_lock( $id, static function () use ( $order, $item, $row, $selection ) {
					$order->read_meta_data( true );
					if ( self::has_shipment( $order ) ) return new \WP_Error( 'already_announced', __( 'Cette expédition a déjà été annoncée.', 'wc-multishipping' ) );
					$row += [ 'provider' => 'relais_colis', 'shipping_method' => 'relais_colis_relay', 'pickup_id' => $selection,
						'pickup_name' => $row['name'], 'pickup_address' => $row['address'], 'pickup_zipcode' => $row['zip_code'],
						'pickup_city' => $row['city'], 'pickup_country' => 'FR' ];
					$order->update_meta_data( relais_colis_order::PICKUP_INFO_META_KEY, $row );
					$order->save_meta_data();
					if ( 'relais_colis_relay' !== $item->get_method_id() ) {
						$item->set_instance_id( 0 );
					}
					$item->set_method_id( 'relais_colis_relay' );
					$item->set_method_title( 'Relais Colis' );
					$item->save();
					return true;
				} );
				if ( is_wp_error( $result ) ) wp_send_json_error( $result->get_error_message(), 409 );
				wp_send_json_success( __( 'Relais enregistré. Rechargez la commande pour accéder à son étiquette.', 'wc-multishipping' ) );
			}
		}
		if ( $selection ) wp_send_json_error( __( 'Ce relais est indisponible. Relancez la recherche.', 'wc-multishipping' ), 409 );
		wp_send_json_success( $choices );
	}
}
