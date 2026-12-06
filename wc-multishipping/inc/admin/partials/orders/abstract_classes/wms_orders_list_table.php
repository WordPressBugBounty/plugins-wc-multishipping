<?php

namespace WCMultiShipping\inc\admin\partials\orders\abstract_classes;

use WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry;
use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;


if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class wms_orders_list_table extends \WP_List_Table {
	const SHIPPING_PROVIDER_NAME = '';

	const BULK_ACTION_GENERATE_OUTWARD = 'bulk-label_generate_outward';
	const BULK_ACTION_GENERATE_INWARD = 'bulk-label_generate_inward';
	const BULK_ACTION_DOWNLOAD = 'bulk-label_download';
	const BULK_ACTION_PRINT = 'bulk-label_print';
	const BULK_ACTION_DELETE = 'bulk-label_delete';

	const CHECKBOX_IDS = 'bulk-wms_cb_id';

	public $helper_class;
	protected $order_list_actions_displayed = false;
	protected $eligible_order_count = 0;

	protected function column_default( $item, $column_name ) {
		return $item[ $column_name ];
	}

	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="%s[]" value="%s" />',
			self::CHECKBOX_IDS,
			$item['wms_data_id']
		);
	}

	public function prepare_items() {
		$this->process_bulk_action();



		$columns = $this->get_columns();
		$hidden = [];
		$sortable = $this->get_sortable_columns();
		$current_page = $this->get_pagenum();
		$user = get_current_user_id();
		$screen = get_current_screen();

		$option = $screen->get_option( 'per_page', 'option' );
		$per_page = get_user_meta( $user, $option, true );

		if ( empty( $per_page ) || $per_page < 1 ) {
			$per_page = $screen->get_option( 'per_page', 'default' );
		}

		$filters = $this->get_listing_filters();

		$args = [];
		$args['orderby'] = wms_get_var( 'string', 'orderby', '' );
		$args['order'] = wms_get_var( 'string', 'order', '' );

		$helper_class = $this->helper_class;
		$order_class = $helper_class->get_order_class();

		$this->_column_headers = [ $columns, $hidden, $sortable ];
		$this->items = $this->get_data( $current_page, $per_page, $args, $filters );
		$total_order = $order_class::count_all_orders();
		if ( $this->should_count_label_eligible_orders() ) {
			$this->eligible_order_count = max( 0, (int) $order_class::count_label_eligible_orders( $filters ) );
		}

		$this->set_pagination_args( [ 
			'total_items' => $total_order,
			'per_page' => $per_page,
		] );
	}


	protected function get_order_edit_link( $order_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : false;
		$orderUrl = $order ? esc_url( $order->get_edit_order_url() ) : '';

		return '<a href="' . $orderUrl . '">' . $order_id . '</a>';
	}

	protected function get_orders_intro_text() {
		return sprintf(
			__( 'On this page you can see all confirmed orders using %s as shipping method. You can also create, print, and download your shipping labels.', 'wc-multishipping' ),
			static::SHIPPING_PROVIDER_NAME
		);
	}

	protected function has_external_label_management() {
		return false;
	}

	protected function get_external_label_management_notice_title() {
		return '';
	}

	protected function get_external_label_management_notice_text() {
		return '';
	}

	protected function get_external_label_management_url() {
		return '';
	}

	protected function get_external_label_management_button_label() {
		return __( 'Open carrier shipping portal', 'wc-multishipping' );
	}

	protected function should_display_upgrade_action() {
		return ! $this->has_valid_pro_license();
	}

	protected function supports_free_label_generation() {
		return false;
	}

	protected function should_count_label_eligible_orders() {
		return ! wms_is_pro_package() && $this->supports_free_label_generation() && $this->should_display_upgrade_action();
	}

	protected function has_valid_pro_license() {
		$license = $this->get_pro_license_status();

		return ! empty( $license->status );
	}

	protected function get_pro_license_status() {
		$config_class = '\WCMultiShipping\inc\admin\classes\config\config_class';
		$result = new \stdClass();
		$result->status = false;
		$result->message = '';


		return $result;
	}

	protected function display_external_label_management_notice() {
		if ( ! $this->has_external_label_management() ) {
			return;
		}

		$notice_title = $this->get_external_label_management_notice_title();
		$notice_text  = $this->get_external_label_management_notice_text();
		$notice_url   = $this->get_external_label_management_url();

		if ( '' === $notice_title && '' === $notice_text && '' === $notice_url ) {
			return;
		}

		if ( '' === $notice_url ) {
			return;
		}
		?>
		<a class="button button-primary" href="<?php echo esc_url( $notice_url ); ?>" target="_blank" rel="noopener noreferrer">
			<?php echo esc_html( $this->get_external_label_management_button_label() ); ?>
		</a>
		<?php
	}

	protected function display_order_list_actions() {
		if ( $this->order_list_actions_displayed ) {
			return;
		}

		$this->order_list_actions_displayed = true;

		if ( $this->should_display_upgrade_action() ) {
			$this->display_label_upgrade_gate();
		}

		echo '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ) . '" target="_blank" class="button">' . esc_html__( 'Edit tracking notification email', 'wc-multishipping' ) . '</a>';
		echo '<a href="https://www.wcmultishipping.com/contact?utm_source=wms_plugin&utm_campaign=contact&utm_medium=wms_listing_button" target="_blank" class="button">' . esc_html__( 'Get help from support', 'wc-multishipping' ) . '</a>';
		echo '<a href="https://www.wcmultishipping.com/fr/docs?utm_source=wms_plugin&utm_campaign=check_doc&utm_medium=wms_listing_button" target="_blank" class="button">' . esc_html__( 'Check documentation', 'wc-multishipping' ) . '</a>';
	}

	protected function display_label_upgrade_gate() {
		if ( ! $this->supports_free_label_generation() ) {
			$this->display_pro_only_upgrade_gate();
			return;
		}

		$count = (int) $this->eligible_order_count;
		$remaining = ( new wms_free_label_proxy_client() )->get_remaining();
		wms_telemetry::track_pro_gate_view( 'orders_list', 'bulk_labels', $count, $remaining );
		$upgrade_url = wms_telemetry::get_pro_upgrade_url( 'orders_list', 'bulk_labels', $count, $remaining );
		?>
		<div class="wms-pro-gate wms-pro-gate--orders <?php echo $remaining > 0 ? 'is-available' : 'is-exhausted'; ?>">
			<div class="wms-pro-gate__content">
				<div class="wms-pro-gate__heading">
					<strong>
						<?php if ( $remaining > 0 ) : ?>
							<?php echo esc_html( sprintf( _n( 'Encore %d étiquette gratuite', 'Encore %d étiquettes gratuites', $remaining, 'wc-multishipping' ), $remaining ) ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Vos 3 étiquettes d’essai sont utilisées', 'wc-multishipping' ); ?>
						<?php endif; ?>
					</strong>
					<span class="wms-pro-gate__status" role="status"><?php echo esc_html( sprintf( '%d/3', $remaining ) ); ?></span>
				</div>
				<span>
					<?php if ( $remaining > 0 ) : ?>
						<?php esc_html_e( 'Ensuite, créez toutes vos étiquettes Mondial Relay, Chronopost et Relais Colis dans WooCommerce, sans limite.', 'wc-multishipping' ); ?>
					<?php elseif ( $count > 0 ) : ?>
						<?php echo esc_html( sprintf( _n( '%1$d commande en attente d’étiquette (≈ %2$d min de saisie manuelle). Remboursement sous 7 jours.', '%1$d commandes en attente d’étiquette (≈ %2$d min de saisie manuelle). Remboursement sous 7 jours.', $count, 'wc-multishipping' ), $count, $count * 5 ) ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Créez toutes vos étiquettes Mondial Relay, Chronopost et Relais Colis dans WooCommerce, sans limite, avec remboursement sous 7 jours.', 'wc-multishipping' ); ?>
					<?php endif; ?>
				</span>
			</div>
			<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button <?php echo $remaining > 0 ? 'button-secondary' : 'button-primary'; ?>">
				<?php if ( $remaining > 0 ) : ?>
					<?php esc_html_e( 'Passer en illimité', 'wc-multishipping' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'Débloquer les étiquettes illimitées', 'wc-multishipping' ); ?>
				<?php endif; ?>
			</a>
		</div>
		<?php
	}

	protected function display_pro_only_upgrade_gate() {
		$count = $this->eligible_order_count;
		$estimated_minutes_saved = $count * 5;
		$estimated_time_saved = $estimated_minutes_saved >= 60
			? sprintf( __( '~%1$d h %2$02d min', 'wc-multishipping' ), (int) floor( $estimated_minutes_saved / 60 ), $estimated_minutes_saved % 60 )
			: sprintf( __( '~%d min', 'wc-multishipping' ), $estimated_minutes_saved );
		wms_telemetry::track_pro_gate_view( 'orders_list', 'bulk_labels', $count );
		$upgrade_url = wms_telemetry::get_pro_upgrade_url( 'orders_list', 'bulk_labels', $count );
		?>
		<div class="wms-pro-gate wms-pro-gate--orders">
			<div class="wms-pro-gate__content">
				<strong>
					<?php
					echo esc_html(
						$count > 0
							? sprintf( __( 'Save %1$s across these %2$d %3$s labels', 'wc-multishipping' ), $estimated_time_saved, $count, static::SHIPPING_PROVIDER_NAME )
							: sprintf( __( 'Automate your %s labels', 'wc-multishipping' ), static::SHIPPING_PROVIDER_NAME )
					);
					?>
				</strong>
				<span><?php esc_html_e( 'Estimate: 5 min per label to re-enter the order, generate the label, and retrieve the PDF. The PRO version does it directly in WooCommerce.', 'wc-multishipping' ); ?></span>
			</div>
			<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary">
				<?php echo esc_html( $count > 0 ? sprintf( _n( 'Automate this label', 'Automate these %d labels', $count, 'wc-multishipping' ), $count ) : __( 'Discover the PRO version', 'wc-multishipping' ) ); ?>
			</a>
		</div>
		<?php
	}

	function display_table() {
		if ( ! $this->has_external_label_management() ) {
			wp_enqueue_script( 'wms_chronopost_settings', WMS_ADMIN_JS_URL . 'chronopost/chronopost_print_label.js?t=' . time(), [ 'jquery', 'wp-i18n' ] );
		}
		?>

		<div class="wrap">
			<?php
			$this->display_headers();
			echo '<h1>' . sprintf( __( 'Your %s orders', 'wc-multishipping' ), static::SHIPPING_PROVIDER_NAME ) . '</h1>';
			$orders_intro_text = $this->get_orders_intro_text();
			if ( '' !== $orders_intro_text ) {
				echo '<div style="font-weight: 600;margin: 1.33em 0;">' . esc_html( $orders_intro_text ) . '</div>';
			}

			wms_display_messages( true );

			echo '<div class="wms-orders-list-actions">';
			$this->display_external_label_management_notice();
			$this->display_order_list_actions();
			echo '</div>';
			?>
			<form method="post">
				<?php
				if ( isset( $_REQUEST['page'] ) ) {
					?>
					<input type="hidden" name="page" value="<?php echo wms_display_value( wp_unslash( $_REQUEST['page'] ) ); ?>" />
					<?php
				}
				$this->search_box( 'Search', 'search_id' );
				$this->display();
				?>
			</form>

		</div>

		<?php
	}

	function extra_tablenav( $which ) {
		if ( 'top' === $which ) {

			ob_start();

			$this->add_shipping_method_filter();
			$this->add_country_filter();
			$this->add_woo_status_filter();

			$output = ob_get_clean();

			if ( ! empty( $output ) ) {
				echo $output;
				submit_button( __( 'Filter', 'wc-multishipping' ), '', 'filter_action', false, [ 'id' => 'post-query-submit' ] );
			}
		}
		if ( $which == "bottom" ) {

		}
	}

	private function add_shipping_method_filter() {
		$available_shipping_methods = [ '' => __( 'Shipping Methods', 'wc-multishipping' ) ];

		$helper_class = $this->helper_class;
		$order_class = $helper_class->get_order_class();


		$available_shipping_methods = array_merge( $available_shipping_methods, $order_class::AVAILABLE_SHIPPING_METHODS );

		$selected_shipping_method = wms_get_var( 'string', 'shipping_methods', '' );

		?>
		<select name="shipping_methods" id="wms_shipping_method_filter" style="height:100%;">
			<?php
			foreach ( $available_shipping_methods as $value => $label ) { ?>
				<option value="<?php echo wms_display_value( $value ); ?>" <?php echo ( $value === $selected_shipping_method ) ? 'selected' : ''; ?>><?php echo wms_display_value( $label ); ?>
				</option>
			<?php } ?>
		</select>

		<?php
	}


	private function add_country_filter() {
		$helper_class = $this->helper_class;
		$order_class = $helper_class->get_order_class();

		$countries = array_column( $order_class::get_all_countries(), "country" );
		if ( empty( $countries ) )
			return;

		$countries_option = [ '' => __( 'Country', 'wc-multishipping' ) ];
		array_walk( $countries, function ($one_country) use (&$countries_option) {
			if ( ! empty( $one_country ) )
				$countries_option[ $one_country ] = WC()->countries->countries[ $one_country ];
		} );

		$selected_country = wms_get_var( 'cmd', 'shipping_country', '' );

		?>
		<select name="shipping_country" id="wms_country_filter" style="height:100%;">
			<?php
			foreach ( $countries_option as $value => $label ) { ?>
				<option value="<?php echo wms_display_value( $value ); ?>" <?php echo ( $value === $selected_country ) ? 'selected' : ''; ?>><?php echo wms_display_value( $label ); ?>
				</option>
			<?php } ?>
		</select>

		<?php
	}

	private function add_woo_status_filter() {
		$helper_class = $this->helper_class;
		$order_class = $helper_class->get_order_class();

		$status = $order_class::get_all_woo_status();
		if ( empty( $status ) )
			return;

		$status_options = [ '' => __( 'Order Status', 'wc-multishipping' ) ];
		array_walk( $status, function ($one_status) use (&$status_options) {
			$status_options[ $one_status ] = wc_get_order_status_name( $one_status );
		} );

		$selected_woo_status = wms_get_var( 'string', 'woo_status', '' );

		?>
		<select name="woo_status" id="wms_woo_status_filter" style="height:100%;">
			<?php
			foreach ( $status_options as $value => $label ) { ?>
				<option value="<?php echo wms_display_value( $value ); ?>" <?php echo ( $value === $selected_woo_status ) ? 'selected' : ''; ?>><?php echo wms_display_value( $label ); ?>
				</option>
			<?php } ?>
		</select>

		<?php
	}

	protected function get_formated_tracking_numbers( $orders_id = [] ) {
		$rendered_tracking_numbers_by_orders = [];

		$helper_class = $this->helper_class;
		$parcel_class = $helper_class->get_parcel_class();


		$tracking_numbers_by_orders = $parcel_class::get_formated_tracking_number_from_orders( $orders_id );
		if ( empty( $tracking_numbers_by_orders ) )
			return false;

		$helper_class = $this->helper_class;
		$label_class = $helper_class->get_label_class();

		foreach ( $tracking_numbers_by_orders as $one_order_id => $one_order ) {
			if ( ! is_array( $one_order ) )
				continue;

			$rendered_tracking_numbers_by_orders[ $one_order_id ] = '<div class="wms__orders_listing__tracking-numbers">';
			foreach ( $one_order as $one_parcel_number => $one_parcel ) {
				if ( ! is_array( $one_order ) )
					continue;

				foreach ( $one_parcel as $one_label_type => $one_label ) {
					if ( empty( $one_label->tracking_number ) )
						continue;
					if ( '_wms_outward_parcels' == $one_label_type ) {

						$rendered_tracking_numbers_by_orders[ $one_order_id ] .= '
                        <span class="wms__orders_listing__tracking-number" data-tracking-number="' . $one_label->tracking_number . '" data-label-type="outward">' . '
                        <span class="wms__orders_listing__tracking_number--outward">' . $one_label->tracking_number . '</span>' . '
                        <span class="dashicons dashicons-download wms_download_label" ' . $this->get_label_download_attr( $one_label->tracking_number, $one_order_id ) . '></span>' . '
                        <span class="dashicons dashicons-printer wms_print_label" ' . $this->get_label_print_attr(
									$one_label->tracking_number,
									$label_class::LABEL_FORMAT_PDF,
									$one_order_id
								) . ' ></span>' . '
						<span class="dashicons dashicons-trash wms_delete_label" ' . $this->get_label_deletion_attr( $one_label->tracking_number, $one_order_id ) . '></span>' . '
                        </span>
                        <br>';
					} else {
						$rendered_tracking_numbers_by_orders[ $one_order_id ] .= '
                    	<span class="wms__orders_listing__tracking-number" data-tracking-number="' . $one_label->tracking_number . '" data-label-type="inward">' . '
							<span class="dashicons dashicons-undo wms__orders_listing__inward_logo"></span>' . '
							<span class="wms__orders_listing__tracking_number--inward">' . $one_label->tracking_number . '</span>' . '
							<span class="dashicons dashicons-download wms_download_label" ' . $this->get_label_download_attr( $one_label->tracking_number, $one_order_id ) . '></span>' . '
							<span class="dashicons dashicons-printer wms_print_label" ' . $this->get_label_print_attr(
									$one_label->tracking_number,
									$label_class::LABEL_FORMAT_PDF,
									$one_order_id
								) . '></span>' . '
							<span class="dashicons dashicons-trash wms_delete_label" ' . $this->get_label_deletion_attr( $one_label->tracking_number, $one_order_id ) . '></span>' . '
						</span>
						<br>';
					}
					$rendered_tracking_numbers_by_orders[ $one_order_id ] .= '<br>';
				}
			}
			$rendered_tracking_numbers_by_orders[ $one_order_id ] .= '</div>';
		}

		return $rendered_tracking_numbers_by_orders;
	}


	protected function get_label_download_attr( $tracking_number, $order_id = null ) {
		if ( empty( $tracking_number ) )
			return '';

		$helper_class = $this->helper_class;
		$label_class = $helper_class->get_label_class();

		$outward_label_download_link = $label_class::get_url_for_download_label( $tracking_number, 'mondial_relay' === $label_class::SHIPPING_PROVIDER_ID ? $order_id : null );
		if ( empty( $outward_label_download_link ) )
			return '';

		return 'data-link="' . wms_display_value( $outward_label_download_link ) . '" title="' . esc_html__( 'Download label', 'wc-multishipping' ) . '"';
	}

	protected function get_label_print_attr( $tracking_number, $format, $order_id = null ) {
		if ( empty( $tracking_number ) || empty( $format ) )
			return '';

		$helper_class = $this->helper_class;
		$label_class = $helper_class->get_label_class();

		$outward_label_print_link = $label_class::get_url_for_print_labels( $tracking_number, $order_id );
		if ( empty( $outward_label_print_link ) )
			return '';

		return 'data-link="' . wms_display_value( $outward_label_print_link ) . '" data-label-type="outward" ' . 'data-format="' . wms_display_value( $format ) . '" ' . 'title="' . esc_html__( 'Print label', 'wc-multishipping' ) . '"';
	}

	protected function get_label_deletion_attr( $tracking_number, $order_id = 0 ) {
		if ( empty( $tracking_number ) )
			return '';

		$helper_class = $this->helper_class;
		$label_class = $helper_class->get_label_class();

		$outward_label_delete_link = $label_class::get_url_for_delete_label( $tracking_number, $order_id );
		if ( empty( $outward_label_delete_link ) )
			return '';

		return 'data-link="' . wms_display_value( $outward_label_delete_link ) . '" ' . 'title="' . esc_html__( 'Delete outward label', 'wc-multishipping' ) . '"';
	}

	protected function bulk_generate_outward_labels( $order_ids ) {
		if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
			wms_enqueue_message( __( 'Unable to generate label => No order selected.', 'wc-multishipping' ), 'error' );

			return false;
		}

		foreach ( $order_ids as $one_order_id ) {
			$helper_class = $this->helper_class;
			$order_class = $helper_class->get_order_class();
			$order_class = is_object( $order_class ) ? get_class( $order_class ) : $order_class;
			$provider = defined( $order_class . '::SHIPPING_PROVIDER_ID' ) ? constant( $order_class . '::SHIPPING_PROVIDER_ID' ) : '';
			if ( ! wms_is_pro_package() && $this->supports_free_label_generation() && ( new wms_free_label_proxy_client() )->get_remaining() < 1
				&& ! wms_free_label_proxy_client::has_dispatched_operation( $provider, $one_order_id, false )
				&& ! ( method_exists( $order_class, 'can_resume_without_credit' ) && $order_class::can_resume_without_credit( wc_get_order( $one_order_id ), false ) )
				&& ! ( method_exists( $order_class, 'has_recoverable_saved_label' ) && $order_class::has_recoverable_saved_label( wc_get_order( $one_order_id ), false ) ) ) {
				wms_enqueue_message( __( 'Votre quota d’étiquettes gratuites est épuisé. Les nouvelles générations n’ont pas été traitées.', 'wc-multishipping' ), 'warning' );
				continue;
			}

			$order = wc_get_order( $one_order_id );
			$free_error_count_before = wms_get_enqueued_message_count( 'error' );

			if ( $order_class::register_parcels_labels( $order, $return = false ) ) {
				wms_enqueue_message( sprintf( __( 'Outward labels for order n°%s successfully generated.', 'wc-multishipping' ), $one_order_id ), 'success' );
			} else
				if ( ! wms_is_pro_package() && $this->supports_free_label_generation() && wms_get_enqueued_message_count( 'error' ) > $free_error_count_before ) {
					continue;
				} else
				wms_enqueue_message( sprintf( __( 'Error while generating outward labels for order n°%s.', 'wc-multishipping' ), $one_order_id ), 'error' );
		}
	}

	protected function bulk_generate_inward_labels( $order_ids ) {
		if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
			wms_enqueue_message( __( 'Unable to generate label => No order selected.', 'wc-multishipping' ), 'error' );

			return false;
		}
		if ( empty( $order_ids ) || ! is_array( $order_ids ) )
			return;

		foreach ( $order_ids as $one_order_id ) {
			$helper_class = $this->helper_class;
			$order_class = $helper_class->get_order_class();
			$order_class = is_object( $order_class ) ? get_class( $order_class ) : $order_class;
			$provider = defined( $order_class . '::SHIPPING_PROVIDER_ID' ) ? constant( $order_class . '::SHIPPING_PROVIDER_ID' ) : '';
			if ( ! wms_is_pro_package() && $this->supports_free_label_generation() && ( new wms_free_label_proxy_client() )->get_remaining() < 1
				&& ! wms_free_label_proxy_client::has_dispatched_operation( $provider, $one_order_id, true ) ) {
				wms_enqueue_message( __( 'Votre quota d’étiquettes gratuites est épuisé. Les nouvelles générations n’ont pas été traitées.', 'wc-multishipping' ), 'warning' );
				continue;
			}

			$order = wc_get_order( $one_order_id );
			$free_error_count_before = wms_get_enqueued_message_count( 'error' );

			if ( $order_class::register_parcels_labels( $order, $return = true ) ) {
				wms_enqueue_message( sprintf( __( 'Inward labels for order n°%s successfully generated.', 'wc-multishipping' ), $one_order_id ), 'success' );
			} else
				if ( ! wms_is_pro_package() && $this->supports_free_label_generation() && wms_get_enqueued_message_count( 'error' ) > $free_error_count_before ) {
					continue;
				} else
				wms_enqueue_message( sprintf( __( 'Error while generating inward labels for order n°%s.', 'wc-multishipping' ), $one_order_id ), 'error' );
		}
	}

	protected function get_bulk_label_tracking_numbers( $order_ids, &$tracking_order_ids ) {
		$helper_class = $this->helper_class;
		$parcel_class = $helper_class->get_parcel_class();
		$label_class = $helper_class->get_label_class();
		if ( 'mondial_relay' !== $label_class::SHIPPING_PROVIDER_ID ) {
			return $parcel_class::get_tracking_numbers_from_order_ids( $order_ids );
		}

		$tracking_numbers = [];
		foreach ( $order_ids as $order_id ) {
			foreach ( (array) $parcel_class::get_tracking_numbers_from_order_ids( $order_id ) as $tracking_number ) {
				$tracking_numbers[] = $tracking_number;
				$tracking_order_ids[] = $order_id;
			}
		}
		return $tracking_numbers;
	}

	protected function bulk_download_labels( $order_ids ) {
		if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
			wms_enqueue_message( __( 'Unable to download label => No order selected.', 'wc-multishipping' ), 'error' );

			return false;
		}

		$helper_class = $this->helper_class;
		$tracking_order_ids = [];
		$tracking_numbers = $this->get_bulk_label_tracking_numbers( $order_ids, $tracking_order_ids );
		if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
			wms_enqueue_message( __( 'Unable to download label => No tracking number found', 'wc-multishipping' ), 'error' );

			return false;
		}

		$label_class = $helper_class->get_label_class();

		wp_redirect( $label_class::get_url_for_download_labels_zip( $tracking_numbers, $tracking_order_ids ) );
	}

	protected function bulk_print_labels( $order_ids ) {
		if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
			wms_enqueue_message( __( 'Unable to print label => No order selected.', 'wc-multishipping' ), 'error' );

			return false;
		}

		$helper_class = $this->helper_class;
		$tracking_order_ids = [];
		$tracking_numbers = $this->get_bulk_label_tracking_numbers( $order_ids, $tracking_order_ids );
		if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
			wms_enqueue_message( __( 'Unable to print label => No tracking number found for selected orders', 'wc-multishipping' ), 'error' );

			return false;
		}

		$label_class = $helper_class->get_label_class();

		$label_print_url = $label_class::get_url_for_print_labels( $tracking_numbers, $tracking_order_ids );

		echo <<<END_PRINT_SCRIPT
<script type="text/javascript">
        jQuery(function ($) {
            $(document).ready(function(){
                wms_print_PDF('$label_print_url');
            });
        });
</script>
END_PRINT_SCRIPT;
	}

	protected function bulk_delete_label( $order_ids ) {
		if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
			wms_enqueue_message( __( 'Unable to delete label => No order selected.', 'wc-multishipping' ), 'error' );

			return false;
		}

		$helper_class = $this->helper_class;
		$tracking_order_ids = [];
		$tracking_numbers = $this->get_bulk_label_tracking_numbers( $order_ids, $tracking_order_ids );
		if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) ) {
			wms_enqueue_message( __( 'Unable to delete label => No tracking number found for selected orders', 'wc-multishipping' ), 'error' );

			return false;
		}
		$label_class = $helper_class->get_label_class();

		$order_scope = 'mondial_relay' === $label_class::SHIPPING_PROVIDER_ID ? $tracking_order_ids : $order_ids;
		wp_redirect( $label_class::get_url_for_delete_label( $tracking_numbers, $order_scope ) );
	}
}
