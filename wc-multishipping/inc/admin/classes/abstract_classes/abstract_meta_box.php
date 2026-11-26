<?php

namespace WCMultiShipping\inc\admin\classes\abstract_classes;

use WCMultiShipping\inc\admin\classes\label_class;
use WCMultiShipping\inc\admin\classes\parcel_class;
use WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry;
use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;

abstract class abstract_meta_box {

	const SHIPPING_PROVIDER_ID = '';

	var $order;

	var $order_id = 0;

	var $shipping_method_id = '';

	var $helper;

	private $missing_label_table_message_enqueued = false;

	abstract protected function __construct();

	abstract protected static function save_meta_box_values( $post_id );

	abstract protected function display_parcel_information();


	protected function display_shipment_data() {
		$order = wc_get_order( $this->order_id );
		$shipment_data = $order->get_meta( '_wms_' . static::SHIPPING_PROVIDER_ID . '_shipment_data', true );

		$skybill_number_list = [];
		$download_link = [];
		$tracking_numbers = [];

		$parcel_class = $this->helper->get_parcel_class();
		$label_class = $this->helper->get_label_class();


		$label_types = [ '_wms_outward_parcels', '_wms_inward_parcels' ];
		foreach ( $label_types as $one_label_type ) {
			if ( empty( $shipment_data[ $one_label_type ]['_wms_parcels'] ) )
				continue;

			foreach ( $shipment_data[ $one_label_type ]['_wms_parcels'] as $one_shipment ) {

				$meta_name = '_wms_parcel_skybill_number';
				if ( empty( $one_shipment[ $meta_name ] ) )
					continue;

				$tracking_numbers[ $one_label_type ][] = $one_shipment[ $meta_name ];

				$tracking_URL = $parcel_class::get_tracking_url( $one_shipment[ $meta_name ] );
				$skybill_number_list[ $one_label_type ][] = '<a target="_blank" href="' . wms_display_value( $tracking_URL ) . '">' . wms_display_value(
					$one_shipment['_wms_parcel_skybill_number']
				) . '</a>';
			}
			if ( ! empty( $tracking_numbers[ $one_label_type ] ) ) {
				$order_id = 'mondial_relay' === static::SHIPPING_PROVIDER_ID ? $order->get_id() : null;
				$numbers = $tracking_numbers[ $one_label_type ];
				$download_link[ $one_label_type ] = count( $numbers ) === 1
					? $label_class::get_url_for_download_label( $numbers[0], $order_id )
					: $label_class::get_url_for_download_labels_zip( $numbers, null === $order_id ? [] : array_fill( 0, count( $numbers ), $order_id ) );
			}
		}

		?>

		<tbody id="wms_meta_box_shipment_data">
			<?php if ( ! empty( $skybill_number_list['_wms_outward_parcels'] ) ) : ?>
				<tr>
					<td colspan="2">
						<h4 style="text-align:center"><?php esc_html_e( 'Outward Labels', 'wc-multishipping' ) ?></h4>
					</td>
				</tr>
				<tr>
					<td colspan="2">
						<div>
							<div class="wms_chrono_tracking_numbers">
								<?php echo implode( '<br/> ', $skybill_number_list['_wms_outward_parcels'] ); ?>
							</div>
							<a class="button button-small" target="_blank"
								href="<?php echo wms_display_value( $download_link['_wms_outward_parcels'] ); ?>">
								<?php echo esc_html_e( 'Download outward labels', 'wc-multishipping' ); ?>
							</a>
						</div>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( ! empty( $skybill_number_list['_wms_inward_parcels'] ) ) : ?>
				<tr>
					<td colspan="2">
						<h4 style="text-align:center"><?php esc_html_e( 'Inward Labels', 'wc-multishipping' ) ?></h4>
						<div>
							<div class="wms_chrono_tracking_numbers">
								<?php echo implode( '<br/> ', $skybill_number_list['_wms_inward_parcels'] ); ?>
							</div>
							<a class="button button-small" target="_blank"
								href="<?php echo wms_display_value( $download_link['_wms_inward_parcels'] ); ?>">
								<?php echo esc_html_e( 'Download inward label', 'wc-multishipping' ); ?>
							</a>
						</div>
					</td>
				</tr>
			<?php endif; ?>
		</tbody>
		<?php
	}

	protected function display_generate_outward_label_button() {
		$can_generate = $this->can_generate_label();
		?>
		<tbody id="wms_meta_box_generate_outward_label_button">
			<tr>
				<td style="text-align:center" colspan="2">
					<?php
					if ( ! wms_is_pro_package() ) {
						$this->display_label_upgrade_gate( 'outward_label' );
					} else if ( ! wms_table_exists() ) {
						$this->enqueue_missing_label_table_message();
					}
					wms_display_messages( true, false );
					?>
				</td>
			</tr>
			<tr>
				<td style="text-align:center" colspan="2">
					<button type="button" id="wms_generate_outward_label_button"
						class="button button-primary wms_generate_labels"
					data-order-id="<?php echo wms_display_value( $this->order->get_id() ); ?>" <?php if ( ! $can_generate )
							 echo 'disabled'; ?>>
						<?php
						esc_html_e( 'Generate label', 'wc-multishipping' );
						?>
					</button>
				</td>
			</tr>
		</tbody>
		<?php
	}

	protected function display_generate_inward_label_button() {
		$order = wc_get_order( $this->order_id );
		$shipment_data = $order->get_meta( '_wms_' . static::SHIPPING_PROVIDER_ID . '_shipment_data', true );
		if ( empty( $shipment_data['_wms_outward_parcels']['_wms_parcels'] ) )
			return;

		$can_generate = $this->can_generate_label( true );
		?>
		<tbody id="wms_meta_box_generate_inward_label_button">
			<tr>
				<td style="text-align:center" colspan="2">
					<?php
					if ( ! wms_is_pro_package() ) {
						$this->display_label_upgrade_gate( 'inward_label' );
					} else if ( ! wms_table_exists() ) {
						$this->enqueue_missing_label_table_message();
					}
					wms_display_messages( true, false );
					?>
				</td>
			</tr>
			<tr>
				<td style="text-align:center" colspan="2">
					<button type="submit" id="wms_generate_inward_label_button"
						class="button button-primary wms_generate_labels"
						data-order-id="<?php echo wms_display_value( $this->order->get_id() ); ?>" <?php if ( ! $can_generate )
								 echo 'disabled'; ?>>
						<?php esc_html_e( 'Generate inward labels', 'wc-multishipping' ); ?>
					</button>
				</td>
			</tr>
		</tbody>
		<?php
	}

	private function enqueue_missing_label_table_message() {
		if ( $this->missing_label_table_message_enqueued ) {
			return;
		}

		$this->missing_label_table_message_enqueued = true;
		wms_enqueue_message(
			__(
				'The label database table is missing. Reactivate WcMultiShipping PRO to recreate it, then reload this order. Contact support if the problem persists.',
				'wc-multishipping'
			),
			'error'
		);
	}

	private function display_label_upgrade_gate( $feature ) {
		wms_telemetry::track_pro_gate_view( 'order_metabox', $feature, 1 );
		$upgrade_url = wms_telemetry::get_pro_upgrade_url( 'order_metabox', $feature, 1 );
		$supports_free_labels = in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost' ], true );
		$remaining = $supports_free_labels ? ( new wms_free_label_proxy_client() )->get_remaining() : 0;
		$has_pending = $supports_free_labels && wms_free_label_proxy_client::has_pending_operation( static::SHIPPING_PROVIDER_ID, $this->order->get_id(), 'inward_label' === $feature );

		if ( $supports_free_labels ) {
			?>
			<div class="wms-pro-gate wms-pro-gate--metabox">
				<?php if ( $remaining > 0 ) : ?>
					<strong><?php echo esc_html( sprintf( _n( '%d génération d’étiquette gratuite restante', '%d générations d’étiquettes gratuites restantes', $remaining, 'wc-multishipping' ), $remaining ) ); ?></strong>
					<p><?php esc_html_e( 'Créez cette étiquette dans WooCommerce. Les données nécessaires sont transmises de façon sécurisée à WcMultiShipping puis au transporteur, sans être conservées.', 'wc-multishipping' ); ?></p>
					<p><strong><?php esc_html_e( 'Besoin de plus ? La version PRO permet des générations illimitées.', 'wc-multishipping' ); ?></strong></p>
				<?php elseif ( $has_pending ) : ?>
					<p><?php esc_html_e( 'A previous generation is pending. Retry to recover its result without creating another shipment.', 'wc-multishipping' ); ?></p>
				<?php else : ?>
					<strong><?php esc_html_e( 'Vos 3 générations gratuites ont été utilisées.', 'wc-multishipping' ); ?></strong>
					<p><?php esc_html_e( 'Passez à la version PRO pour continuer à créer toutes vos étiquettes directement dans WooCommerce, sans limite.', 'wc-multishipping' ); ?></p>
					<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Passer à la version PRO', 'wc-multishipping' ); ?>
					</a>
				<?php endif; ?>
			</div>
			<?php
			return;
		}
		?>
		<div class="wms-pro-gate wms-pro-gate--metabox">
			<strong><?php esc_html_e( 'This order is ready for its label.', 'wc-multishipping' ); ?></strong>
			<p><?php esc_html_e( 'The PRO version generates, prints, and downloads the label directly from WooCommerce.', 'wc-multishipping' ); ?></p>
			<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary">
				<?php esc_html_e( 'Generate labels with the PRO version', 'wc-multishipping' ); ?>
			</a>
		</div>
		<?php
	}

	private function can_generate_label( $is_return_order = false ) {
		if ( ! wms_table_exists() ) {
			return false;
		}

		if ( wms_is_pro_package() ) {
			return true;
		}

		if ( ! in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost' ], true ) ) {
			return false;
		}

		return ( new wms_free_label_proxy_client() )->get_remaining() > 0
			|| wms_free_label_proxy_client::has_pending_operation( static::SHIPPING_PROVIDER_ID, $this->order->get_id(), $is_return_order );
	}

	protected function display_hidden_inputs() {
		?>
		<input type="hidden" name="wms_nonce" value="<?php echo wp_create_nonce( 'wms_generate_label_nonce' ) ?>" />
		<input type="hidden" name="wms_shipping_method" value="<?php echo static::SHIPPING_PROVIDER_ID; ?>" />
		<input type="hidden" name="wms_order_id" value="<?php echo wms_display_value( $this->order->get_id() ); ?>" />

		<?php
	}
}
