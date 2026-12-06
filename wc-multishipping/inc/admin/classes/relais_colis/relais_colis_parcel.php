<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\config\config_class;
use WCMultiShipping\inc\admin\classes\tracking\wms_tracking_notifier;

class relais_colis_parcel {
	const META = '_wms_relais_colis_shipment_data';
	const TRACK_HOOK = 'wms_relais_colis_track_shipment';
	private const TRACKING_STATUS_META = '_wms_relais_colis_tracking_status';

	private static $tracking_status_update = null;

	public static function get_tracking_url( $number ) {
		return 'https://service.relaiscolis.com/wssuivicoliscritere/PageSuivi.aspx?Ref=' . rawurlencode( $number );
	}

	public static function weight( $order ) {
		$override = (int) $order->get_meta( '_wms_relais_colis_weight' );
		if ( $override > 0 ) return $override;
		$methods = $order->get_shipping_methods();
		$method = reset( $methods );
		if ( is_object( $method ) && ! $method->get_instance_id() ) return 0;
		$settings = $method && is_object( $method ) ? get_option( 'woocommerce_relais_colis_relay_' . $method->get_instance_id() . '_settings', [] ) : [];
		$weight = max( 0, (float) ( $settings['packaging_weight'] ?? 0 ) ) * 1000;
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product && $product->is_virtual() ) continue;
			if ( ! $product || (float) $product->get_weight() <= 0 ) return 0;
			$weight += wc_get_weight( (float) $product->get_weight(), 'g' ) * $item->get_quantity();
		}
		return (int) ceil( $weight );
	}

	private static function payload( $order ) {
		$address = $order->get_address( 'shipping' );
		if ( empty( $address['country'] ) ) $address = $order->get_address( 'billing' );
		$recipient = [
			'first_name' => $address['first_name'], 'last_name' => $address['last_name'],
			'name' => trim( $address['first_name'] . ' ' . $address['last_name'] ),
			'address' => $address['address_1'], 'address2' => $address['address_2'],
			'zip_code' => $address['postcode'], 'city' => $address['city'], 'country' => $address['country'],
			'company' => $address['company'] ?? '', 'email' => $order->get_billing_email(), 'phone' => ! empty( $address['phone'] ) ? $address['phone'] : $order->get_billing_phone(),
		];
		$sender = [
			'first_name' => get_option( 'wms_relais_colis_sender_first_name', '' ),
			'last_name' => get_option( 'wms_relais_colis_sender_last_name', '' ),
			'name' => trim( get_option( 'wms_relais_colis_sender_first_name', '' ) . ' ' . get_option( 'wms_relais_colis_sender_last_name', '' ) ) ?: get_bloginfo( 'name' ), 'email' => get_option( 'wms_relais_colis_sender_email', get_option( 'admin_email' ) ), 'phone' => get_option( 'wms_relais_colis_sender_phone', '' ),
			'address' => get_option( 'woocommerce_store_address' ), 'address2' => get_option( 'woocommerce_store_address_2' ),
			'zip_code' => get_option( 'woocommerce_store_postcode' ), 'city' => get_option( 'woocommerce_store_city' ),
			'country' => WC()->countries->get_base_country(),
		];
		return [
			'reference' => (string) $order->get_id(), 'customer_id' => (string) ( $order->get_customer_id() ?: $order->get_id() ), 'weight_grams' => self::weight( $order ),
			'relay' => (array) $order->get_meta( relais_colis_order::PICKUP_INFO_META_KEY ),
			'sender' => $sender, 'recipient' => $recipient,
		];
	}

	public static function generate( $order, $return = false ) {
		if ( ! relais_colis_helper::is_shipping_method_enabled() ) {
			return new \WP_Error( 'rc_disabled', __( 'Activez Relais Colis dans les réglages WooCommerce.', 'wc-multishipping' ) );
		}
		if ( wms_is_pro_package() && ! config_class::is_license_valid()->status ) {
			return new \WP_Error( 'rc_license', __( 'Activez votre licence WcMultiShipping PRO pour générer les étiquettes.', 'wc-multishipping' ) );
		}
		if ( ! wms_table_exists() ) return new \WP_Error( 'rc_storage', __( 'La table des étiquettes est indisponible.', 'wc-multishipping' ) );

		return self::with_order_lock( $order->get_id(), static function () use ( $order, $return ) {
			$order = wc_get_order( $order->get_id() );
			$order->read_meta_data( true );
			return $return ? self::return_locked( $order ) : self::generate_locked( $order );
		} );
	}

	public static function with_order_lock( $id, $operation ) {
		global $wpdb;
		$lock = 'wms_rc_' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . $id );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new \WP_Error( 'rc_busy', __( 'Une génération est déjà en cours. Rechargez la commande.', 'wc-multishipping' ) );
		}
		try {
			return $operation();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function generate_locked( $order, $recovered_pdf = null ) {
		$data = (array) $order->get_meta( self::META );
		$number = $data['_wms_outward_parcels']['_wms_parcels'][0]['_wms_parcel_skybill_number'] ?? '';
		if ( ! $number ) {
			if ( count( $order->get_shipping_methods() ) !== 1 ) {
				return new \WP_Error( 'rc_split_order', __( 'Séparez les expéditions avant de créer cette étiquette.', 'wc-multishipping' ) );
			}
			if ( ! empty( $data['pending'] ) ) {
				return self::reconcile( $order, $data );
			}
			$payload = self::payload( $order );
			if ( $payload['weight_grams'] < 1 || $payload['weight_grams'] > 20000 || ! $payload['relay'] ) {
				return new \WP_Error( 'rc_parcel', __( 'Renseignez le relais et un poids compris entre 1 et 20 000 g.', 'wc-multishipping' ) );
			}
			$data = [
				'pending' => wp_generate_uuid4(),
				'test' => get_option( 'wms_relais_colis_test_mode', 'no' ),
				'announcement_reference' => $payload['reference'],
				'announcement_started_at' => time(),
				'plan' => relais_colis_telemetry::current_plan(),
			];
			if ( ! self::save( $order, $data ) ) {
				return new \WP_Error( 'rc_storage', __( 'Impossible d’enregistrer la commande. Aucune annonce transmise.', 'wc-multishipping' ) );
			}
			$attempt_id = $data['pending'];
			$transport = null;
			if ( ! wms_is_pro_package() ) {
				$proxy = new \WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client();
				$attempt = $data['pending'];
				$transport = static function ( $path, $parcels ) use ( $proxy, $attempt ) {
					return $proxy->announce_relais_colis( $path, $parcels, $attempt );
				};
			}
			$number = relais_colis_api::announce_parcel( $payload, $transport );
			if ( is_wp_error( $number ) ) {
				$details = $number->get_error_data();
				if ( isset( $details['uncertain'] ) && false === $details['uncertain'] ) self::save( $order, [] );
				relais_colis_telemetry::announcement_failed( $order, $attempt_id, $number, $data );
				return $number;
			}
			$data['pending'] = false;
			$data = self::with_account_options( $data );
			$data['_wms_outward_parcels']['_wms_parcels'][] = [ '_wms_parcel_skybill_number' => $number ];
			if ( ! self::save( $order, $data, 'no' === $data['test'] ) ) {
				return new \WP_Error( 'rc_storage', sprintf( __( 'Colis %s enregistré chez Relais Colis. Conservez ce numéro pour le rapprocher de la commande.', 'wc-multishipping' ), $number ) );
			}
			self::notify_tracking( $order, $data, $number );
			relais_colis_telemetry::label_confirmed( $order, $number, $data );
		}
		if ( $data['test'] !== get_option( 'wms_relais_colis_test_mode', 'no' ) ) {
			return new \WP_Error( 'rc_environment', __( 'Rétablissez l’environnement Relais Colis utilisé pour cette commande.', 'wc-multishipping' ) );
		}
		if ( wms_is_pro_package() && ! $order->get_meta( '_wms_relais_colis_tracking_finished' ) ) self::schedule_tracking( $order->get_id() );
		if ( relais_colis_label::get_info_from_tracking_numbers( $number ) ) return true;
		$pdf = $recovered_pdf ?? relais_colis_api::get_label( $number, $data['label_format'] ?? 'A4' );
		if ( is_wp_error( $pdf ) ) return $pdf;
		if ( ! relais_colis_label::store_pdf( $order->get_id(), $number, $pdf ) ) {
			return new \WP_Error( 'rc_pdf', __( 'Annonce enregistrée. Réessayez pour récupérer le PDF.', 'wc-multishipping' ) );
		}
		if ( wms_is_pro_package() && empty( $data['notified'] ) && 'yes' === get_option( 'wms_relais_colis_section_label_send_email', 'no' ) ) {
			$data['notified'] = true;
			self::save( $order, $data );
			WC()->mailer();
			do_action( 'wms_relais_colis_send_tracking_email', $order, '' );
		}
		return true;
	}

	private static function with_account_options( $data ) {
		$config = relais_colis_api::get_account_configuration();
		$data['label_format'] = 'thermal' === get_option( 'wms_relais_colis_label_layout', 'sheet' ) && ! is_wp_error( $config )
			? ( 'c2c' === $config['mode'] ? 'A6' : 'ZEBRA' ) : 'A4';
		$data['return_enabled'] = ! is_wp_error( $config ) && ! empty( $config['return_enabled'] );
		return $data;
	}

	private static function return_locked( $order ) {
		$data = (array) $order->get_meta( self::META );
		if ( ! wms_is_pro_package() || empty( $data['return_enabled'] ) || empty( $data['_wms_outward_parcels']['_wms_parcels'] ) ) {
			return new \WP_Error( 'rc_return_disabled', __( 'Le retour en relais nécessite un contrat B2C avec l’option retour.', 'wc-multishipping' ) );
		}
		if ( ! empty( $data['return_document'] ) ) return true;
		if ( ! empty( $data['return_pending'] ) ) {
			return new \WP_Error( 'rc_return_uncertain', __( 'Retour déjà demandé. Vérifiez son état dans votre espace Relais Colis.', 'wc-multishipping' ) );
		}
		if ( $data['test'] !== get_option( 'wms_relais_colis_test_mode', 'no' ) ) {
			return new \WP_Error( 'rc_environment', __( 'Rétablissez l’environnement de l’expédition aller.', 'wc-multishipping' ) );
		}
		$data['return_pending'] = true;
		if ( ! self::save( $order, $data ) ) {
			return new \WP_Error( 'rc_storage', __( 'Commande indisponible. Aucune demande de retour transmise.', 'wc-multishipping' ) );
		}
		$result = relais_colis_api::request_return( self::payload( $order ) );
		if ( is_wp_error( $result ) ) {
			$details = $result->get_error_data();
			if ( ! empty( $details['return_number'] ) ) {
				$data['return_document'] = [ 'number' => $details['return_number'], 'url' => '' ];
				$data['return_pending'] = false;
				self::save( $order, $data );
			} elseif ( isset( $details['uncertain'] ) && false === $details['uncertain'] ) {
				$data['return_pending'] = false;
				self::save( $order, $data );
			}
			return $result;
		}
		$data['return_pending'] = false;
		$data['return_document'] = $result;
		if ( ! self::save( $order, $data ) ) {
			return new \WP_Error( 'rc_storage', sprintf( __( 'Retour %s créé chez Relais Colis. Conservez ce numéro.', 'wc-multishipping' ), $result['number'] ) );
		}
		return true;
	}

	private static function reconcile( $order, $data ) {
		$attempt = wms_get_var( 'string', 'wms_rc_attempt', '' );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! is_string( $data['pending'] ) || ! hash_equals( $data['pending'], $attempt )
			|| $order->get_id() !== absint( wms_get_var( 'int', 'wms_order_id', 0 ) )
			|| ! wp_verify_nonce( wms_get_var( 'cmd', 'wms_nonce', '' ), 'wms_generate_label_nonce' )
			|| 'yes' !== wms_get_var( 'cmd', 'wms_rc_checked', '' ) ) {
			return new \WP_Error( 'rc_uncertain', __( 'Vérifiez dans votre espace Relais Colis si la commande a été annoncée.', 'wc-multishipping' ) );
		}
		if ( $data['test'] !== get_option( 'wms_relais_colis_test_mode', 'no' ) ) {
			return new \WP_Error( 'rc_environment', __( 'Rétablissez l’environnement de cette annonce avant de la vérifier.', 'wc-multishipping' ) );
		}
		$number = trim( wms_get_var( 'string', 'wms_rc_reference', '' ) );
		if ( '' === $number ) {
			if ( self::save( $order, [] ) ) {
				relais_colis_telemetry::announcement_reconciled( $order, $data['pending'], false, $data );
			}
			$order->add_order_note( __( 'Absence de colis confirmée manuellement auprès de Relais Colis. Une nouvelle annonce est possible.', 'wc-multishipping' ) );
			return new \WP_Error( 'rc_reset', __( 'Vérification enregistrée. Vous pouvez maintenant générer l’étiquette.', 'wc-multishipping' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9-]{6,40}$/D', $number ) || relais_colis_label::get_info_from_tracking_numbers( $number ) ) {
			return new \WP_Error( 'rc_reference', __( 'Ce numéro est invalide ou déjà associé à une étiquette.', 'wc-multishipping' ) );
		}
		$pdf = relais_colis_api::get_label( $number, $data['label_format'] ?? 'A4' );
		if ( is_wp_error( $pdf ) ) return $pdf;
		$data['pending'] = false;
		$data = self::with_account_options( $data );
		$data['_wms_outward_parcels']['_wms_parcels'][] = [ '_wms_parcel_skybill_number' => $number ];
		if ( ! self::save( $order, $data, 'no' === $data['test'] ) ) {
			return new \WP_Error( 'rc_storage', __( 'Le rapprochement n’a pas été enregistré. Réessayez.', 'wc-multishipping' ) );
		}
		self::notify_tracking( $order, $data, $number );
		relais_colis_telemetry::announcement_reconciled( $order, $attempt, true, $data );
		relais_colis_telemetry::label_confirmed( $order, $number, $data, true );
		$order->add_order_note( sprintf( __( 'Colis Relais Colis %s associé après vérification manuelle.', 'wc-multishipping' ), $number ) );
		return self::generate_locked( $order, $pdf );
	}

	private static function notify_tracking( $order, $data, $number ) {
		if ( 'no' === $data['test'] ) {
			wms_tracking_notifier::outward_saved( $order, self::META, 'relais_colis', [ $number ] );
		}
	}

	private static function save( $order, $data, $full_order_save = false ) {
		$order->update_meta_data( self::META, $data );
		if ( $full_order_save ) {
			$hook_stack = $GLOBALS['wp_current_filter'] ?? null;
			try {
				$order->save_meta_data();
			} catch ( \Throwable $error ) {
				if ( null !== $hook_stack ) {
					$GLOBALS['wp_current_filter'] = $hook_stack;
				}
				$order->read_meta_data( true );
				if ( $data !== $order->get_meta( self::META, true, 'edit' ) ) {
					throw $error;
				}
				wms_logger( sprintf( 'Relais Colis metadata listener failed for order %d: %s', $order->get_id(), get_class( $error ) ) );
			}
			try {
				$order->save();
			} catch ( \Throwable $error ) {
				if ( null !== $hook_stack ) {
					$GLOBALS['wp_current_filter'] = $hook_stack;
				}
				wms_logger( sprintf( 'Relais Colis order save listener failed for order %d: %s', $order->get_id(), get_class( $error ) ) );
			}
		} else {
			$order->save_meta_data();
		}
		$order->read_meta_data( true );
		return $data === $order->get_meta( self::META, true, 'edit' );
	}

	private static function schedule_tracking( $id ) {
		if ( ! wp_next_scheduled( self::TRACK_HOOK, [ $id ] ) ) {
			wp_schedule_single_event( time() + 6 * HOUR_IN_SECONDS, self::TRACK_HOOK, [ $id ] );
		}
	}

	public static function record_order_status_source( $order ) {
		if ( ! isset( $order->get_changes()['status'] ) ) {
			return;
		}

		$status = $order->get_status( 'edit' );
		if ( [ $order, $status ] === self::$tracking_status_update ) {
			self::$tracking_status_update = null;
			$order->update_meta_data( self::TRACKING_STATUS_META, $status );
		} elseif ( '' !== $order->get_meta( self::TRACKING_STATUS_META ) ) {
			$order->delete_meta_data( self::TRACKING_STATUS_META );
		}
	}

	private static function update_tracking_status( $order, $status ) {
		self::$tracking_status_update = [ $order, $status ];
		try {
			return false !== $order->update_status( $status );
		} finally {
			self::$tracking_status_update = null;
		}
	}

	public static function track( $id ) {
		$order = wc_get_order( $id );
		if ( ! $order || $order->get_meta( '_wms_relais_colis_tracking_finished' ) || ! relais_colis_helper::is_shipping_method_enabled() || ! wms_is_pro_package() ) return;
		$data = (array) $order->get_meta( self::META );
		$number = $data['_wms_outward_parcels']['_wms_parcels'][0]['_wms_parcel_skybill_number'] ?? '';
		if ( ! $number || $order->has_status( [ 'cancelled', 'refunded' ] ) ) return;
		if ( $data['test'] !== get_option( 'wms_relais_colis_test_mode', 'no' ) ) {
			self::schedule_tracking( $id );
			return;
		}
		$result = relais_colis_api::get_tracking( [ $number ] );
		$event = is_wp_error( $result ) ? [] : ( $result[ $number ] ?? [] );
		if ( ! empty( $event['status'] ) ) {
			$date = ! empty( $event['date'] ) ? strtotime( $event['date'] ) : false;
			$last = (int) $order->get_meta( '_wms_relais_colis_event_time' );
			if ( $last && ( ! $date || $date < $last ) ) {
				self::schedule_tracking( $id );
				return;
			}
			if ( $date ) $order->update_meta_data( '_wms_relais_colis_event_time', $date );
			$order->update_meta_data( '_wms_last_event_label', sanitize_text_field( $event['label'] ) );
			$finished = in_array( $event['status'], [ 'delivered', 'returned' ], true );
			$order->save_meta_data();
			$target = get_option( 'wms_relais_colis_status_' . $event['status'], '' );
			if ( $target && array_key_exists( $target, wc_get_order_statuses() ) ) {
				$target = substr( $target, 3 );
				$protected_status = $order->has_status( [ 'completed', 'failed', 'on-hold', 'pending' ] )
					&& $order->get_status( 'edit' ) !== $order->get_meta( self::TRACKING_STATUS_META );
				if ( ! $protected_status && ! $order->has_status( $target ) && ! self::update_tracking_status( $order, $target ) ) {
					self::schedule_tracking( $id );
					return;
				}
			}
			if ( $finished ) {
				$order->update_meta_data( '_wms_relais_colis_tracking_finished', $event['status'] );
				$order->save_meta_data();
				wp_clear_scheduled_hook( self::TRACK_HOOK, [ $id ] );
				return;
			}
		}
		self::schedule_tracking( $id );
	}

	public static function get_formated_tracking_number_from_orders( $order_ids = [] ) {
		$rows = [];
		foreach ( (array) $order_ids as $id ) {
			foreach ( (array) relais_colis_order::get_tracking_numbers_from_order( $id ) as $i => $number ) {
				if ( $number && relais_colis_label::get_info_from_tracking_numbers( $number ) ) $rows[ $id ][ $i ]['_wms_outward_parcels'] = (object) [ 'order_id' => $id, 'tracking_number' => $number ];
			}
		}
		return $rows;
	}

	public static function get_tracking_numbers_from_order_ids( $order_ids ) {
		$numbers = [];
		foreach ( (array) $order_ids as $id ) {
			$numbers = array_merge( $numbers, array_filter( (array) relais_colis_order::get_tracking_numbers_from_order( $id ) ) );
		}
		return $numbers;
	}
}
