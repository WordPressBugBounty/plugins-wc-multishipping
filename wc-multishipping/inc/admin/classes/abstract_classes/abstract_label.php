<?php

namespace WCMultiShipping\inc\admin\classes\abstract_classes;

abstract class abstract_label {
	const WMS_TABLE_NAME = 'wms_labels';

	const LABEL_FORMAT_PDF = 'PDF';

	const TRACKING_NUMBER_VAR_NAME = 'wms_tracking_numbers';

	const DOWNLOAD_NAME = '';

	const SHIPPING_PROVIDER_ID = '';

	var $payload = [];

	var $errors = [];


	public function save_label_in_db( $order_id, $label, $label_format, $tracking_number, $reservation_number, $is_return_label = false, $outward_tracking_number = '' ) {
		$function_params = [ $order_id, $label, $label_format, $tracking_number, $reservation_number, $is_return_label, $outward_tracking_number ];

		array_walk(
			$function_params,
			function ($one_param) {
				if ( ! isset( $one_param ) ) {
					wms_enqueue_message( __( 'Error while storing label in DB => A parameter is missing' ), 'error' );

					return false;
				}
			}
		);

		global $wpdb;

		$table_name = $wpdb->prefix . self::WMS_TABLE_NAME;

		if ( $is_return_label ) {
			if ( ! is_int( $order_id ) && ! is_string( $order_id ) ) {
				return false;
			}
			$label_order_id = (int) $order_id;
			if ( $label_order_id <= 0 || (string) $label_order_id !== (string) $order_id || ! is_scalar( $outward_tracking_number ) || '' === trim( (string) $outward_tracking_number ) ) {
				return false;
			}
			return $wpdb->update( $table_name, [
				'inward_label' => $label,
				'inward_label_format' => $label_format,
				'inward_tracking_number' => $tracking_number,
				'inward_label_created_at' => current_time( 'mysql' ),
				'inward_reservation_number' => $reservation_number,
			], [
				'order_id' => $label_order_id,
				'shipping_provider' => static::SHIPPING_PROVIDER_ID,
				'outward_tracking_number' => $outward_tracking_number,
			] );
		}

		$sql = <<<END_SQL
                     INSERT INTO $table_name SET
                        order_id = %d,
                        shipping_provider = %s,
                        outward_label= %s,
                        outward_label_format= %s,
                        outward_tracking_number= %s,
                        outward_label_created_at= %d,
                        outward_reservation_number= %d
                        
                        
END_SQL;

		$sql = $wpdb->prepare(
			$sql,
			[
				$order_id,
				static::SHIPPING_PROVIDER_ID,
				$label,
				$label_format,
				$tracking_number,
				current_time( 'mysql' ),
				$reservation_number,
			]
		);

		return $wpdb->query( $sql );
	}

	public static function get_info_from_order( $tracking_numbers, $order_id ) {
		return static::get_info_from_tracking_numbers( $tracking_numbers, $order_id );
	}

	public static function get_info_from_tracking_numbers( $tracking_numbers, $order_id = null ) {
		if ( empty( $tracking_numbers ) ) {
			wms_enqueue_message( __( 'Unable to get info from tracking number => Tracking numbers are empty', 'wc-multishipping' ), 'error' );

			return false;
		}

		if ( ! is_array( $tracking_numbers ) )
			$tracking_numbers = [ $tracking_numbers ];

		array_walk(
			$tracking_numbers,
			function ($one_tracking_number) {
				esc_sql( wms_display_value( $one_tracking_number ) );
			}
		);


		$prepare_in_condition = implode( ',', array_fill( 0, count( $tracking_numbers ), '%s' ) );

		global $wpdb;
		$table_name = $wpdb->prefix . self::WMS_TABLE_NAME;

		$query = <<<END_SQL
SELECT *
FROM $table_name
WHERE (outward_tracking_number IN ($prepare_in_condition)
OR inward_tracking_number IN ($prepare_in_condition))
AND shipping_provider = %s
END_SQL;

		$args = array_merge( $tracking_numbers, $tracking_numbers, [ static::SHIPPING_PROVIDER_ID ] );
		if ( null !== $order_id ) {
			$query .= ' AND order_id = %d';
			$args[] = $order_id;
		}
		$query = $wpdb->prepare( $query, $args );

		$pdf_labels = wms_load_object_list( $query, 'order_id' );
		if ( empty( $pdf_labels ) )
			return [];
		if ( null === $order_id && 'mondial_relay' === static::SHIPPING_PROVIDER_ID ) {
			$owners = [];
			foreach ( $pdf_labels as $row ) {
				foreach ( $tracking_numbers as $number ) {
					if ( (string) $number !== (string) ( $row->outward_tracking_number ?? '' ) && (string) $number !== (string) ( $row->inward_tracking_number ?? '' ) ) { continue; }
					if ( isset( $owners[ (string) $number ] ) && $owners[ (string) $number ] !== (string) $row->order_id ) { return []; }
					$owners[ (string) $number ] = (string) $row->order_id;
				}
			}
		}

		return $pdf_labels;
	}

	public static function get_authorized_label_orders( $tracking_numbers, $order_ids = null ) {
		$tracking_numbers = array_values( (array) $tracking_numbers );
		$scoped = 'mondial_relay' === static::SHIPPING_PROVIDER_ID && null !== $order_ids;
		if ( $scoped && ( ! is_array( $order_ids ) || count( $order_ids ) !== count( $tracking_numbers ) ) ) {
			wp_die( esc_html__( 'The label order list is invalid.', 'wc-multishipping' ), '', [ 'response' => 400 ] );
		}
		$order_ids = array_values( (array) $order_ids );
		global $wpdb;
		$table = $wpdb->prefix . self::WMS_TABLE_NAME;
		$owners = [];
		$seen = [];
		foreach ( $tracking_numbers as $index => $tracking ) {
			if ( ! is_scalar( $tracking ) || '' === (string) $tracking ) {
				wp_die( esc_html__( 'The label tracking number is invalid.', 'wc-multishipping' ), '', [ 'response' => 400 ] );
			}
			$tracking = (string) $tracking;
			$sql = "SELECT DISTINCT order_id FROM $table WHERE shipping_provider = %s AND (outward_tracking_number = %s OR inward_tracking_number = %s)";
			$args = [ static::SHIPPING_PROVIDER_ID, $tracking, $tracking ];
			$scope = 0;
			if ( $scoped ) {
				$order_id = $order_ids[ $index ];
				if ( ! is_scalar( $order_id ) || ! ctype_digit( (string) $order_id ) || (int) $order_id <= 0 || (string) (int) $order_id !== (string) $order_id ) {
					wp_die( esc_html__( 'The label order list is invalid.', 'wc-multishipping' ), '', [ 'response' => 400 ] );
				}
				$scope = (int) $order_id;
				$sql .= ' AND order_id = %d';
				$args[] = $scope;
			}
			if ( isset( $seen[ $scope ][ $tracking ] ) ) {
				continue;
			}
			$matching_ids = $wpdb->get_col( $wpdb->prepare( $sql, ...$args ) );
			if ( ! is_array( $matching_ids ) || count( $matching_ids ) !== 1 || (int) $matching_ids[0] <= 0 || ! current_user_can( 'edit_shop_order', (int) $matching_ids[0] ) ) {
				wp_die( esc_html__( 'You cannot access this label.', 'wc-multishipping' ), '', [ 'response' => 403 ] );
			}
			$seen[ $scope ][ $tracking ] = true;
			$owners[] = [ 'tracking_number' => $tracking, 'order_id' => (int) $matching_ids[0] ];
		}
		return $owners;
	}

	protected static function authorized_labels( $tracking_numbers, $order_ids = null ) {
		$labels = [];
		foreach ( self::get_authorized_label_orders( $tracking_numbers, $order_ids ) as $owner ) {
			$tracking_number = $owner['tracking_number'];
			$rows = self::get_info_from_tracking_numbers( $tracking_number, $owner['order_id'] );
			$row = $rows ? reset( $rows ) : null;
			if ( $tracking_number !== (string) ( $row->outward_tracking_number ?? '' ) && $tracking_number !== (string) ( $row->inward_tracking_number ?? '' ) ) {
				wp_die( esc_html__( 'Label unavailable.', 'wc-multishipping' ), '', [ 'response' => 404 ] );
			}
			$labels[] = [ 'tracking_number' => $tracking_number, 'row' => $row ];
		}
		return $labels;
	}

	public static function delete( $tracking_number, $order_ids = [] ) {
		if ( empty( $tracking_number ) ) {
			wms_enqueue_message( __( 'Can\'t delete label => No tracking number selected', 'wc-multishipping' ) );

			return false;
		}

		$order_scope_sql = '';
		$normalized_order_ids = [];
		$has_explicit_order_ids = null !== $order_ids && [] !== $order_ids && '' !== $order_ids;
		if ( 'mondial_relay' === static::SHIPPING_PROVIDER_ID && ( ! $has_explicit_order_ids || count( (array) $order_ids ) !== 1 ) )
			return false;

		if ( in_array( static::SHIPPING_PROVIDER_ID, [ 'chronopost', 'mondial_relay' ], true ) && $has_explicit_order_ids ) {
			if ( ! is_array( $order_ids ) )
				$order_ids = [ $order_ids ];

			foreach ( $order_ids as $order_id ) {
				if ( ! is_scalar( $order_id ) || ! preg_match( '/^[1-9][0-9]*$/', (string) $order_id ) )
					return false;

				$normalized_order_ids[] = (int) $order_id;
			}
			$normalized_order_ids = array_values( array_unique( $normalized_order_ids ) );
			if ( empty( $normalized_order_ids ) )
				return false;

			$order_placeholders = implode( ',', array_fill( 0, count( $normalized_order_ids ), '%d' ) );
			$order_scope_sql = " AND order_id IN ($order_placeholders)";
		}

		global $wpdb;
		$table_name = $wpdb->prefix . self::WMS_TABLE_NAME;

		$query = <<<END_SQL
DELETE FROM $table_name 
WHERE outward_tracking_number IN (%s)
AND shipping_provider = %s$order_scope_sql
END_SQL;

		$query = $wpdb->prepare(
			$query,
			array_merge(
				[
					$tracking_number,
					static::SHIPPING_PROVIDER_ID,
				],
				$normalized_order_ids
			)
		);
		$wpdb->query( $query );

		$query = <<<END_SQL
UPDATE $table_name 

SET inward_reservation_number = null,
inward_label = null, 
inward_label_format = null, 
inward_tracking_number = null,
inward_label_created_at = null 

WHERE inward_tracking_number IN (%s)
AND shipping_provider = %s$order_scope_sql
END_SQL;

		$query = $wpdb->prepare(
			$query,
			array_merge(
				[
					$tracking_number,
					static::SHIPPING_PROVIDER_ID,
				],
				$normalized_order_ids
			)
		);
		$wpdb->query( $query );

		return true;
	}

	public function generate_labels_from_api( $api_parameter, ...$extra_parameters ) {
		if ( empty( $api_parameter ) ) {
			wms_enqueue_message( __( 'Error while generating label from API => Parameter is empty.' ), 'error' );

			return false;
		}


		$api_helper = static::get_api_helper();
		$label = $api_helper->get_labels_from_api( $api_parameter, ...$extra_parameters );

		if ( empty( $label ) || ! empty( $label->errorCode ) ) {

			wms_logger( 'Provider label lookup failed; request and response payloads omitted.' );

			wms_enqueue_message( __( 'Error while generating label from tracking number => API return is invalid.' ), 'error' );

			return false;
		}

		return $label;
	}

	public static function get_url_for_download_label( $tracking_numbers = [], $order_id = null ) {
		if ( empty( $tracking_numbers ) )
			return '';

		if ( ! is_array( $tracking_numbers ) )
			$tracking_numbers = [ $tracking_numbers ];

		$tracking_numbers_params = implode( ',', $tracking_numbers );

		array_walk(
			$tracking_numbers,
			function ($one_tracking_number) {
				wms_display_value( $one_tracking_number );
			}
		);

		$wms_nonce = wp_create_nonce( 'wms_download_label' );

		$order_scope = 'mondial_relay' === static::SHIPPING_PROVIDER_ID && (int) $order_id > 0 ? '&wms_order_id=' . (int) $order_id : '';
		return admin_url( 'admin-post.php?action=wms_download_label&wms_shipping_provider=' . static::SHIPPING_PROVIDER_ID . '&' . self::TRACKING_NUMBER_VAR_NAME . '=' . $tracking_numbers_params . '&wms_nonce=' . $wms_nonce . $order_scope );
	}

	public static function download_label_PDF( $tracking_number, $order_id = null ) {
		$labels = self::authorized_labels( [ $tracking_number ], null === $order_id ? null : [ $order_id ] );
		$row = $labels[0]['row'];
		$content = (string) $tracking_number === (string) ( $row->outward_tracking_number ?? '' ) ? $row->outward_label : $row->inward_label;
		$temp = wp_tempnam( 'wms-label.pdf' );
		if ( ! $temp ) {
			return false;
		}
		try {
			if ( false === file_put_contents( $temp, $content ) ) {
				return false;
			}
			if ( ! class_exists( 'PDF_lib' ) ) {
				include WMS_LIB . 'PDF_lib.class.php';
			}
			$name = sanitize_file_name( static::DOWNLOAD_NAME . '.outward(' . $tracking_number . ').pdf' );
			\PDF_lib::merge( [ $temp ], \PDF_lib::DESTINATION__DOWNLOAD, $name );
		} finally {
			unlink( $temp );
		}
	}

	public static function get_url_for_download_labels_zip( $tracking_numbers = [], $tracking_order_ids = [] ) {
		if ( empty( $tracking_numbers ) )
			return '';

		if ( ! is_array( $tracking_numbers ) )
			$tracking_numbers = [ $tracking_numbers ];

		$tracking_numbers_params = implode( ',', $tracking_numbers );

		array_walk(
			$tracking_numbers,
			function ($one_tracking_number) {
				wms_display_value( $one_tracking_number );
			}
		);

		$wms_nonce = wp_create_nonce( 'wms_download_labels_zip' );

		return admin_url( 'admin-post.php?action=wms_download_labels_zip&wms_shipping_provider=' . static::SHIPPING_PROVIDER_ID . '&' . self::TRACKING_NUMBER_VAR_NAME . '=' . rawurlencode( $tracking_numbers_params ) . '&wms_nonce=' . $wms_nonce . self::mondial_relay_order_scope_query( $tracking_order_ids ) );
	}

	public static function download_labels_zip( $tracking_numbers, $tracking_order_ids = null ) {

		if ( empty( $tracking_numbers ) || ! is_array( $tracking_numbers ) )
			return false;

		$labels = self::authorized_labels( $tracking_numbers, $tracking_order_ids );
		$zip_file = static::generate_zip( $labels );
		if ( empty( $zip_file ) )
			return false;

		try {
			$filename = basename( static::DOWNLOAD_NAME . '_' . date( 'Y-m-d_H-i' ) . '.zip' );
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Transfer-Encoding: Binary' );
			header( "Content-disposition: attachment; filename=\"$filename\"" );
			readfile( $zip_file );
		} catch (\Throwable $e) {
			header( 'HTTP/1.0 404 Not Found' );
		} finally {
			unlink( $zip_file );
		}
		exit;
	}


	public static function get_url_for_print_labels( $tracking_numbers = [], $tracking_order_ids = [] ) {
		if ( empty( $tracking_numbers ) )
			return '';

		if ( ! is_array( $tracking_numbers ) )
			$tracking_numbers = [ $tracking_numbers ];

		array_walk(
			$tracking_numbers,
			function ($one_tracking_number) {
				wms_display_value( $one_tracking_number );
			}
		);

		$tracking_numbers_params = implode( ',', $tracking_numbers );

		$wms_nonce = wp_create_nonce( 'wms_print_labels' );

		return admin_url( 'admin-post.php?action=wms_print_label&wms_shipping_provider=' . static::SHIPPING_PROVIDER_ID . '&' . self::TRACKING_NUMBER_VAR_NAME . '=' . rawurlencode( $tracking_numbers_params ) . '&wms_nonce=' . $wms_nonce . self::mondial_relay_order_scope_query( $tracking_order_ids ) );
	}

	private static function mondial_relay_order_scope_query( $tracking_order_ids ) {
		if ( 'mondial_relay' !== static::SHIPPING_PROVIDER_ID || empty( $tracking_order_ids ) ) {
			return '';
		}
		return '&wms_order_ids=' . rawurlencode( implode( ',', (array) $tracking_order_ids ) );
	}

	public static function print_label_PDF( $tracking_numbers, $tracking_order_ids = null ) {
		if ( empty( $tracking_numbers ) ) {
			return false;
		}

		$tracking_numbers = explode( ',', $tracking_numbers );
		$labels = self::authorized_labels( $tracking_numbers, $tracking_order_ids );
		$label_types = [ 'outward', 'inward' ];
		$files_to_merge = [];

		try {
			foreach ( $labels as [ 'tracking_number' => $tracking_number, 'row' => $label ] ) {
				if ( empty( $label->outward_label ) && empty( $label->inward_label ) ) {
					continue;
				}

				foreach ( $label_types as $label_type ) {
					$label_property = "{$label_type}_label";
					$tracking_property = "{$label_type}_tracking_number";

					if ( ! empty( $label->$label_property ) && $tracking_number === (string) $label->$tracking_property ) {
						$label_file_name = wp_tempnam( 'wms-print-label.pdf' );
						if ( ! $label_file_name ) {
							throw new \RuntimeException( 'Cannot create temporary label file' );
						}
						$files_to_merge[] = $label_file_name;
						if ( false === file_put_contents( $label_file_name, $label->$label_property ) ) {
							throw new \RuntimeException( 'Cannot write temporary label file' );
						}
					}
				}
			}

			if ( ! empty( $files_to_merge ) ) {
				if ( ! class_exists( 'PDF_lib' ) ) {
					require_once( WMS_LIB . 'PDF_lib.class.php' );
				}

				\PDF_lib::merge( $files_to_merge, \PDF_lib::DESTINATION__INLINE );

			}
		} catch (\Throwable $e) {
			error_log( 'Error printing label PDF: ' . $e->getMessage() );
			header( 'HTTP/1.0 404 Not Found' );
		} finally {
			array_map( 'unlink', $files_to_merge );
		}
	}

	public static function get_url_for_delete_label( $tracking_numbers = [], $order_ids = [] ) {
		if ( empty( $tracking_numbers ) )
			return '';

		if ( ! is_array( $tracking_numbers ) )
			$tracking_numbers = [ $tracking_numbers ];

		array_walk(
			$tracking_numbers,
			function ($one_tracking_number) {
				wms_display_value( $one_tracking_number );
			}
		);

		$string_tracking_numbers = implode( ',', $tracking_numbers );
		$order_ids_query = self::mondial_relay_order_scope_query( $order_ids );
		if ( 'chronopost' === static::SHIPPING_PROVIDER_ID ) {
			if ( ! is_array( $order_ids ) )
				$order_ids = [ $order_ids ];

			$order_ids = array_values(
				array_unique(
					array_filter(
						array_map(
							static function ( $order_id ) {
								if ( ! is_scalar( $order_id ) || ! preg_match( '/^[1-9][0-9]*$/', (string) $order_id ) )
									return 0;

								return (int) $order_id;
							},
							$order_ids
						)
					)
				)
			);

			if ( ! empty( $order_ids ) )
				$order_ids_query = '&wms_order_ids=' . rawurlencode( implode( ',', $order_ids ) );
		}

		$wms_nonce = wp_create_nonce( 'wms_delete_labels' );

		return admin_url( 'admin-post.php?action=wms_delete_label&wms_shipping_provider=' . static::SHIPPING_PROVIDER_ID . '&' . self::TRACKING_NUMBER_VAR_NAME . '=' . rawurlencode( $string_tracking_numbers ) . $order_ids_query . '&wms_nonce=' . $wms_nonce );
	}

	public static function delete_label_PDF_from_tracking_number( $tracking_number, $order_ids = [] ) {

		$result = static::delete( $tracking_number, $order_ids );

		if ( ! $result ) {
			wms_enqueue_message( sprintf( __( 'Unable to delete label %s', 'wc-multishipping' ), $tracking_number ), 'error', true );
		} else {
			wms_enqueue_message( sprintf( __( 'Label %s successfully deleted', 'wc-multishipping' ), $tracking_number ), 'success', true );
		}
	}

	private static function generate_zip( $labels ) {
		$zip = new \ZipArchive();
		$filename = tempnam( sys_get_temp_dir(), static::DOWNLOAD_NAME . '_' );
		if ( false === $filename ) {
			return false;
		}
		$ready = false;
		$entry_count = 0;
		try {
			if ( true !== $zip->open( $filename, \ZipArchive::OVERWRITE ) ) {
				return false;
			}
			foreach ( $labels as [ 'tracking_number' => $one_tracking_number, 'row' => $order_labels ] ) {
				$zip_dir_name = 'order_' . $order_labels->order_id;

				$order_labels_format = ! empty( $order_labels->outward_format ) ? $order_labels->outward_format : 'PDF';

				if ( ! empty( $order_labels->outward_label ) && (string) $order_labels->outward_tracking_number === $one_tracking_number ) {
					if ( ! $zip->addFromString(
						$zip_dir_name . '/outward_labels/outward_label(' . $one_tracking_number . ').' . strtolower( $order_labels_format ),
						$order_labels->outward_label
					) ) {
						throw new \RuntimeException( 'Cannot add outward label to archive' );
					}
					++$entry_count;
				}
				if ( ! empty( $order_labels->inward_label ) && (string) $order_labels->inward_tracking_number === $one_tracking_number ) {
					if ( ! $zip->addFromString(
						$zip_dir_name . '/inward_labels/inward_label(' . $one_tracking_number . ').' . strtolower( $order_labels_format ),
						$order_labels->inward_label
					) ) {
						throw new \RuntimeException( 'Cannot add inward label to archive' );
					}
					++$entry_count;
				}
			}

			$closed = $zip->close();
			$ready = $entry_count > 0 && $closed;
			return $ready ? $filename : false;
		} catch ( \Throwable $e ) {
			$zip->close();
			return false;
		} finally {
			if ( ! $ready && is_file( $filename ) ) {
				unlink( $filename );
			}
		}
	}

	public static function save_label_PDF( $tracking_number ) {
		return static::save_label_PDF_for_order( $tracking_number, null );
	}

	public static function save_label_PDF_for_order( $tracking_number, $order_id ) {
		if ( ! current_user_can( 'edit_posts' ) )
			return false;

		try {
			$label = null === $order_id ? static::get_info_from_tracking_numbers( $tracking_number ) : static::get_info_from_order( $tracking_number, $order_id );
			if ( empty( $label ) ) {
				return;
			}
			$label = reset( $label )->outward_label;

			if ( ! class_exists( 'PDF_lib' ) )
				include( WMS_LIB . 'PDF_lib.class.php' );

			$file_to_save_name = get_temp_dir() . static::DOWNLOAD_NAME . '.outward(' . $tracking_number . ').pdf';
			if ( null !== $order_id && 'mondial_relay' === static::SHIPPING_PROVIDER_ID ) {
				$file_to_save_name = tempnam( sys_get_temp_dir(), 'wms_mr_attachment_' );
				$label_file = tempnam( sys_get_temp_dir(), 'wms_mr_source_' );
				if ( false === $file_to_save_name || false === $label_file ) {
					if ( $file_to_save_name ) { unlink( $file_to_save_name ); }
					if ( $label_file ) { unlink( $label_file ); }
					return false;
				}
			} else {
				$label_file = sys_get_temp_dir() . DS . 'outward_label.pdf';
			}
			$files_to_merge = [];
			$label_content_file = fopen( $label_file, 'w' );
			fwrite( $label_content_file, $label );
			fclose( $label_content_file );

			$files_to_merge[] = $label_file;

			@\PDF_lib::merge( $files_to_merge, \PDF_lib::DESTINATION__DISK, $file_to_save_name );
			foreach ( $files_to_merge as $one_file_to_merge ) {
				unlink( $one_file_to_merge );
			}

			return $file_to_save_name;
		} catch (\Exception $e) {
			return false;
		}
	}

}
