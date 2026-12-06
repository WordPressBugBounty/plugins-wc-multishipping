<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_label;

class relais_colis_label extends abstract_label {
	const SHIPPING_PROVIDER_ID = 'relais_colis';
	const DOWNLOAD_NAME = 'Relais-Colis';

	public static function download_label_PDF( $tracking_number, $order_id = null ) {
		$rows = static::authorized_labels( [ $tracking_number ] );
		$row = $rows[0]['row'];
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'Relais-Colis-' . $tracking_number . '.pdf' ) . '"' );
		echo $row->outward_label;
		exit;
	}

	public static function store_pdf( $order_id, $number, $pdf ) {
		global $wpdb;
		if ( ! is_string( $pdf ) || 0 !== strncmp( $pdf, '%PDF-', 5 ) ) return false;
		return false !== $wpdb->insert( $wpdb->prefix . self::WMS_TABLE_NAME, [
			'order_id' => $order_id, 'shipping_provider' => self::SHIPPING_PROVIDER_ID,
			'outward_label' => $pdf, 'outward_label_format' => self::LABEL_FORMAT_PDF,
			'outward_tracking_number' => $number, 'outward_label_created_at' => current_time( 'mysql' ),
		] );
	}
}
