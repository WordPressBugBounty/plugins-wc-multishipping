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

	private $trial_card_displayed = false;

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
						<h4><?php esc_html_e( 'Outward Labels', 'wc-multishipping' ) ?></h4>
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
						<h4><?php esc_html_e( 'Inward Labels', 'wc-multishipping' ) ?></h4>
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
				<td class="wms-label-actions" colspan="2">
					<?php $this->display_label_actions( false, $can_generate ); ?>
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
				<td class="wms-label-actions" colspan="2">
					<?php $this->display_label_actions( true, $can_generate ); ?>
				</td>
			</tr>
		</tbody>
		<?php
	}

	private function display_label_actions( $is_return, $can_generate ) {
		$is_free = ! wms_is_pro_package();
		$is_blocked = $is_free && ! $can_generate && wms_table_exists();
		if ( ! $is_free && ! wms_table_exists() ) {
			$this->enqueue_missing_label_table_message();
		}
		wms_display_messages( true, false );
		if ( ! $is_blocked ) :
			?>
			<button type="<?php echo $is_return ? 'submit' : 'button'; ?>" id="<?php echo $is_return ? 'wms_generate_inward_label_button' : 'wms_generate_outward_label_button'; ?>"
				class="button button-primary wms_generate_labels wms-label-actions__main"
				data-order-id="<?php echo wms_display_value( $this->order->get_id() ); ?>" <?php if ( ! $can_generate )
						 echo 'disabled'; ?>>
				<?php
				if ( $is_return ) {
					esc_html_e( 'Generate inward labels', 'wc-multishipping' );
				} else {
					esc_html_e( 'Generate label', 'wc-multishipping' );
				}
				?>
			</button>
			<?php
		endif;
		if ( $is_free ) {
			if ( ! $is_blocked && ! $this->sends_no_new_data( $is_return ) ) {
				$this->display_label_privacy_note( $is_return );
			}
			$this->display_label_upgrade_gate( $is_return ? 'inward_label' : 'outward_label' );
		}
	}

	private function sends_no_new_data( $is_return ) {
		return $this->has_recoverable_saved_label( $is_return )
			|| '' !== $this->get_switched_v2_environment( $is_return )
			|| $this->needs_v2_to_resume( $is_return )
			|| ( $this->needs_v1_to_resume()
				&& wms_free_label_proxy_client::has_dispatched_operation( static::SHIPPING_PROVIDER_ID, $this->order->get_id(), $is_return ) );
	}

	private function display_label_privacy_note( $is_return ) {
		if ( ! in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost', 'relais_colis' ], true ) ) {
			return;
		}
		$is_direct = 'mondial_relay' === static::SHIPPING_PROVIDER_ID && \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::use_v2_for_labels();
		?>
		<p class="wms-label-actions__note">
			<?php if ( $is_direct && $is_return ) : ?>
				<?php esc_html_e( 'L’API Mondial Relay V2 ne gère pas encore les retours : aucune demande n’est envoyée.', 'wc-multishipping' ); ?>
			<?php elseif ( $is_direct ) : ?>
				<?php esc_html_e( 'Données envoyées directement à Mondial Relay avec vos accès API V2.', 'wc-multishipping' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'Données transmises via WcMultiShipping au transporteur, sans conservation.', 'wc-multishipping' ); ?>
			<?php endif; ?>
		</p>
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
		$is_return = 'inward_label' === $feature;
		$supports_free_labels = in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost', 'relais_colis' ], true );

		if ( ! $supports_free_labels ) {
			wms_telemetry::track_pro_gate_view( 'order_metabox', $feature, 1 );
			$upgrade_url = wms_telemetry::get_pro_upgrade_url( 'order_metabox', $feature, 1 );
			?>
			<div class="wms-pro-gate wms-pro-gate--metabox">
				<strong><?php esc_html_e( 'This order is ready for its label.', 'wc-multishipping' ); ?></strong>
				<p><?php esc_html_e( 'The PRO version generates, prints, and downloads the label directly from WooCommerce.', 'wc-multishipping' ); ?></p>
				<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Generate labels with the PRO version', 'wc-multishipping' ); ?>
				</a>
			</div>
			<?php
			return;
		}

		$is_replayable = wms_free_label_proxy_client::has_dispatched_operation( static::SHIPPING_PROVIDER_ID, $this->order->get_id(), $is_return );
		$has_open_credit = $this->has_open_direct_credit( $is_return );
		$switched_from = $this->get_switched_v2_environment( $is_return );
		if ( $is_replayable || $has_open_credit || '' !== $switched_from || $this->has_recoverable_saved_label( $is_return ) ) {
			?>
			<div class="wms-pro-gate wms-pro-gate--metabox">
				<?php if ( '' !== $switched_from ) : ?>
					<p><?php echo esc_html( sprintf( __( 'L’envoi Mondial Relay API V2 de cette commande a été fait en mode %s. Rétablissez ce mode dans les réglages pour récupérer son étiquette.', 'wc-multishipping' ), 'sandbox' === $switched_from ? 'Sandbox' : 'Production' ) ); ?></p>
				<?php elseif ( $this->needs_v2_to_resume( $is_return ) ) : ?>
					<p><?php esc_html_e( 'Une étiquette Mondial Relay API V2 gratuite est en cours pour cette commande. Réactivez « Utiliser l’API V2 » dans les réglages, puis relancez la génération pour la finaliser.', 'wc-multishipping' ); ?></p>
				<?php elseif ( $is_replayable && $this->needs_v1_to_resume() ) : ?>
					<p><?php esc_html_e( 'Une demande d’étiquette envoyée via WcMultiShipping est encore en attente. Décochez « Utiliser l’API V2 » dans les réglages, relancez la génération pour récupérer son résultat, puis réactivez la V2.', 'wc-multishipping' ); ?></p>
				<?php elseif ( $is_replayable ) : ?>
					<p><?php esc_html_e( 'Une génération précédente n’a pas abouti. Relancez-la : si l’envoi a déjà été créé, son résultat est récupéré sans second envoi.', 'wc-multishipping' ); ?></p>
				<?php elseif ( $this->has_recoverable_saved_label( $is_return ) ) : ?>
					<p><?php esc_html_e( 'L’envoi Mondial Relay de cette commande est déjà créé. Relancez la génération pour récupérer son étiquette : aucun nouvel envoi n’est créé et aucun crédit n’est utilisé.', 'wc-multishipping' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Une étiquette Mondial Relay API V2 est restée en cours pour cette commande. Vérifiez dans Mondial Relay Connect si l’envoi existe avant de relancer la génération.', 'wc-multishipping' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
			return;
		}

		if ( $this->trial_card_displayed ) {
			return;
		}
		$this->trial_card_displayed = true;

		$remaining = ( new wms_free_label_proxy_client() )->get_remaining();
		wms_telemetry::track_pro_gate_view( 'order_metabox', $feature, 1, $remaining );
		$upgrade_url = wms_telemetry::get_pro_upgrade_url( 'order_metabox', $feature, 1, $remaining );
		$state_class = $remaining > 1 ? '' : ( $remaining > 0 ? ' is-last' : ' is-exhausted' );
		?>
		<div class="wms-pro-gate wms-pro-gate--metabox wms-trial-card<?php echo $state_class; ?>">
			<div class="wms-trial-card__head">
				<strong><?php $remaining > 0 ? esc_html_e( 'Essai gratuit', 'wc-multishipping' ) : esc_html_e( 'Essai terminé', 'wc-multishipping' ); ?></strong>
				<span class="wms-trial-card__pill"><?php echo esc_html( sprintf( _n( '%d / 3 restante', '%d / 3 restantes', max( 1, (int) $remaining ), 'wc-multishipping' ), $remaining ) ); ?></span>
			</div>
			<?php // One segment per label still available; the pill says the same in words. ?>
			<div class="wms-trial-card__gauge" aria-hidden="true">
				<?php for ( $slot = 0; $slot < 3; $slot ++ ) : ?>
					<span class="wms-trial-card__segment<?php echo $slot < $remaining ? ' is-available' : ''; ?>"></span>
				<?php endfor; ?>
			</div>
			<?php if ( $remaining > 0 ) : ?>
				<p><?php esc_html_e( 'Passez en illimité pour générer toutes vos étiquettes dans WooCommerce.', 'wc-multishipping' ); ?></p>
				<a href="<?php echo esc_url( $upgrade_url ); ?>" class="wms-trial-card__link"><?php esc_html_e( 'Passer en Pro →', 'wc-multishipping' ); ?></a>
			<?php else : ?>
				<?php // The count is the outward backlog: it says nothing about a return label. ?>
				<?php $eligible_orders = $is_return ? 0 : $this->count_eligible_orders(); ?>
				<?php if ( $eligible_orders > 0 ) : ?>
					<p class="wms-trial-card__backlog"><?php echo esc_html( sprintf( _n( '%1$d commande en attente d’étiquette (≈ %2$d min de saisie manuelle)', '%1$d commandes en attente d’étiquette (≈ %2$d min de saisie manuelle)', $eligible_orders, 'wc-multishipping' ), $eligible_orders, $eligible_orders * 5 ) ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Débloquez la génération illimitée pour Mondial Relay, Chronopost et Relais Colis.', 'wc-multishipping' ); ?></p>
				<?php endif; ?>
				<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary wms-trial-card__cta"><?php esc_html_e( 'Débloquer les étiquettes illimitées', 'wc-multishipping' ); ?></a>
				<p class="wms-trial-card__reassurance"><?php esc_html_e( 'Abonnement annuel résiliable · Remboursement sous 7 jours', 'wc-multishipping' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	protected function count_eligible_orders() {
		$order_class = sprintf( '\\WCMultiShipping\\inc\\admin\\classes\\%1$s\\%1$s_order', static::SHIPPING_PROVIDER_ID );

		return class_exists( $order_class ) ? max( 0, (int) $order_class::count_label_eligible_orders() ) : 0;
	}

	protected function needs_v2_to_resume( $is_return_order = false ) {
		return $this->has_open_direct_credit( $is_return_order )
			&& ! \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::use_v2_for_labels();
	}

	protected function needs_v1_to_resume() {
		return 'mondial_relay' === static::SHIPPING_PROVIDER_ID
			&& \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::use_v2_for_labels();
	}

	protected function has_recoverable_saved_label( $is_return_order = false ) {
		return ! $is_return_order && 'mondial_relay' === static::SHIPPING_PROVIDER_ID
			&& \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_parcel::has_recoverable_v2_label( $this->order );
	}

	protected function get_switched_v2_environment( $is_return_order = false ) {
		if ( $is_return_order || 'mondial_relay' !== static::SHIPPING_PROVIDER_ID ) {
			return '';
		}
		$parcel = \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_parcel::class;
		$saved = $parcel::get_switched_v2_environment( $this->order );

		return 'production' === $saved && ( $this->has_open_direct_credit( $is_return_order ) || $parcel::is_missing_v2_pdf( $this->order ) ) ? $saved : '';
	}

	protected function has_open_direct_credit( $is_return_order = false ) {
		return ! $is_return_order && 'mondial_relay' === static::SHIPPING_PROVIDER_ID
			&& class_exists( \WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_free_v2_adapter::class )
			&& \WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_free_v2_adapter::has_open_credit( $this->order->get_id() );
	}

	private function can_generate_label( $is_return_order = false ) {
		if ( ! wms_table_exists() ) {
			return false;
		}

		if ( wms_is_pro_package() ) {
			return true;
		}

		if ( ! in_array( static::SHIPPING_PROVIDER_ID, [ 'mondial_relay', 'chronopost', 'relais_colis' ], true ) ) {
			return false;
		}

		return ( new wms_free_label_proxy_client() )->get_remaining() > 0
			|| wms_free_label_proxy_client::has_dispatched_operation( static::SHIPPING_PROVIDER_ID, $this->order->get_id(), $is_return_order )
			|| $this->has_recoverable_saved_label( $is_return_order )
			|| $this->has_open_direct_credit( $is_return_order );
	}

	protected function display_hidden_inputs() {
		?>
		<input type="hidden" name="wms_nonce" value="<?php echo wp_create_nonce( 'wms_generate_label_nonce' ) ?>" />
		<input type="hidden" name="wms_shipping_method" value="<?php echo static::SHIPPING_PROVIDER_ID; ?>" />
		<input type="hidden" name="wms_order_id" value="<?php echo wms_display_value( $this->order->get_id() ); ?>" />

		<?php
	}
}
