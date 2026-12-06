<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_meta_box;

class relais_colis_meta_box extends abstract_meta_box {
	const SHIPPING_PROVIDER_ID = 'relais_colis';

	public function __construct() { $this->helper = new relais_colis_helper(); }

	public function wms_order_meta_box_display( $post_or_order ) {
		$this->order_id = method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : $post_or_order->ID;
		$this->order = wc_get_order( $this->order_id );
		wp_enqueue_script( 'wms_meta_box', WMS_ADMIN_JS_URL . 'wms_meta_box.js', [ 'jquery' ], WMS_VERSION, true );
		wp_localize_script( 'wms_meta_box', 'wmsajaxurl', admin_url( 'admin-ajax.php' ) );
		echo '<table class="widefat wms_meta_box_options">';
		$data = (array) $this->order->get_meta( relais_colis_parcel::META );
		$number = $data['_wms_outward_parcels']['_wms_parcels'][0]['_wms_parcel_skybill_number'] ?? '';
		$has_pdf = $number && relais_colis_label::get_info_from_tracking_numbers( $number );
		if ( $has_pdf ) {
			$this->display_shipment_data();
		} elseif ( $number ) {
			printf( '<tr><td colspan="2">%s</td></tr>', esc_html( sprintf( __( 'Colis %s enregistré. Relancez la génération pour récupérer son PDF.', 'wc-multishipping' ), $number ) ) );
		} elseif ( ! empty( $data['pending'] ) ) {
			?>
			<tr><td colspan="2">
				<strong><?php esc_html_e( 'Annonce à vérifier', 'wc-multishipping' ); ?></strong>
				<?php if ( ! empty( $data['announcement_reference'] ) && ! empty( $data['announcement_started_at'] ) ) : ?>
					<p><?php echo esc_html( sprintf(
						__( 'Référence de commande %1$s · tentative du %2$s UTC · %3$s', 'wc-multishipping' ),
						$data['announcement_reference'],
						gmdate( 'Y-m-d H:i:s', (int) $data['announcement_started_at'] ),
						'yes' === $data['test'] ? __( 'Préproduction', 'wc-multishipping' ) : __( 'Production', 'wc-multishipping' )
					) ); ?></p>
				<?php endif; ?>
				<p><?php esc_html_e( 'Recherchez la commande dans votre espace Relais Colis. Si elle existe, saisissez son numéro de colis. Si son absence est confirmée, laissez le champ vide.', 'wc-multishipping' ); ?></p>
				<label><?php esc_html_e( 'Numéro de colis', 'wc-multishipping' ); ?><input type="text" name="wms_rc_reference" class="widefat"></label>
				<input type="hidden" name="wms_rc_attempt" value="<?php echo esc_attr( $data['pending'] ); ?>">
				<label><input type="checkbox" name="wms_rc_checked" value="yes"><?php esc_html_e( 'J’ai vérifié cette commande chez Relais Colis.', 'wc-multishipping' ); ?></label>
			</td></tr>
			<?php
		}
		$last_event = $this->order->get_meta( '_wms_last_event_label' );
		if ( $last_event ) printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Dernier suivi', 'wc-multishipping' ), esc_html( $last_event ) );
		if ( ! $number && empty( $data['pending'] ) ) {
			$this->display_parcel_information();
			$this->display_generate_outward_label_button();
		} elseif ( ! $has_pdf ) {
			$title = $number ? __( 'Récupérer le PDF', 'wc-multishipping' ) : __( 'Enregistrer la vérification', 'wc-multishipping' );
			echo '<tr><td colspan="2">';
			wms_display_messages( true, false );
			printf( '<button type="button" id="wms_generate_outward_label_button" class="button button-primary">%s</button>', esc_html( $title ) );
			echo '</td></tr>';
		}
		if ( ! empty( $data['return_document']['url'] ) ) {
			printf( '<tr><td colspan="2"><a target="_blank" rel="noopener noreferrer" href="%s">%s</a></td></tr>',
				esc_url( $data['return_document']['url'] ), esc_html( sprintf( __( 'Ouvrir le retour %s', 'wc-multishipping' ), $data['return_document']['number'] ) ) );
		} elseif ( ! empty( $data['return_document']['number'] ) ) {
			printf( '<tr><td colspan="2">%s</td></tr>', esc_html( sprintf( __( 'Retour %s enregistré. Retrouvez le document dans votre espace Relais Colis.', 'wc-multishipping' ), $data['return_document']['number'] ) ) );
		} elseif ( ! empty( $data['return_pending'] ) ) {
			echo '<tr><td colspan="2">' . esc_html__( 'Retour à vérifier chez Relais Colis.', 'wc-multishipping' ) . '</td></tr>';
		} elseif ( $has_pdf && wms_is_pro_package() && ! empty( $data['return_enabled'] ) ) {
			$this->display_generate_inward_label_button();
		}
		$this->display_hidden_inputs();
		echo '</table>';
	}

	protected function display_parcel_information() {
		$relay = (array) $this->order->get_meta( relais_colis_order::PICKUP_INFO_META_KEY );
		echo '<tr><td colspan="2">' . esc_html( $relay['pickup_name'] ?? $relay['name'] ?? '' ) . '</td></tr>';
		printf( '<tr><td><label for="wms_rc_weight">%s</label></td><td><input id="wms_rc_weight" type="number" min="1" max="20000" name="wms_relais_colis_weight" value="%d"></td></tr>',
			esc_html__( 'Poids du colis emballé (g)', 'wc-multishipping' ), relais_colis_parcel::weight( $this->order ) );
	}

	public static function save_meta_box_values( $post_id ) {
		if ( ! isset( $_POST['wms_relais_colis_weight'] ) ) return true;
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( wms_get_var( 'cmd', 'wms_nonce', '' ), 'wms_generate_label_nonce' ) ) return false;
		$weight = filter_var( wp_unslash( $_POST['wms_relais_colis_weight'] ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1, 'max_range' => 20000 ] ] );
		if ( false === $weight ) {
			wms_enqueue_message( __( 'Le poids du colis doit être compris entre 1 et 20 000 g.', 'wc-multishipping' ), 'error' );
			return false;
		}
		$order = wc_get_order( $post_id );
		$order->update_meta_data( '_wms_relais_colis_weight', $weight );
		$order->save_meta_data();
		return true;
	}
}
