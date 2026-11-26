<?php
$has_v2_fields = ! empty( $v2_fields );
?>
<section id="wms-mr-connection">
	<div id="wms-mr-v1-panel">
		<h2><?php esc_html_e( 'API V1 access', 'wc-multishipping' ); ?></h2>
		<table class="form-table"><tbody>
			<?php woocommerce_admin_fields( array_values( $v1_fields ) );
			woocommerce_admin_fields( [ array_merge( $test_field, [ 'title' => __( 'Verify API V1 access', 'wc-multishipping' ) ] ) ] ); ?>
		</tbody></table>
	</div>
	<?php if ( $has_v2_fields ) : ?>
	<div id="wms-mr-v2-panel">
		<h2><?php esc_html_e( 'API V2 access', 'wc-multishipping' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Only fill in credentials provided by Mondial Relay. Production is selected by default; choose Test to try the integration.', 'wc-multishipping' ); ?></p>
		<input type="hidden" name="wms_mondial_relay_v2_toggle_present" value="1">
		<table class="form-table"><tbody><?php if ( $v2_enabled_field ) { woocommerce_admin_fields( [ $v2_enabled_field ] ); } ?></tbody></table>
		<div id="wms-mr-v2-fields" <?php echo \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::use_v2_for_labels() ? '' : 'hidden'; ?>>
		<table class="form-table"><tbody>
			<?php woocommerce_admin_fields( array_values( $v2_fields ) );
			woocommerce_admin_fields( [ array_merge( $test_field, [ 'id' => 'wms_mondial_relay_v2_test_credentials', 'title' => __( 'Verify API V2 access', 'wc-multishipping' ) ] ) ] ); ?>
		</tbody></table>
		</div>
	</div>
	<?php endif; ?>
</section>
