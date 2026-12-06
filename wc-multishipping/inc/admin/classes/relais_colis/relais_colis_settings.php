<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

use WCMultiShipping\inc\admin\classes\abstract_classes\abstract_settings;

class relais_colis_settings extends abstract_settings {
	const SHIPPING_METHOD_ID = 'relais_colis';
	const SHIPPING_METHOD_DISPLAYED_NAME = 'Relais Colis';

	public function __construct() {
		parent::__construct();
		add_action( 'wp_ajax_wms_rc_test_connection', [ $this, 'test_connection' ] );
	}

	public function test_connection() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json( [ 'error' => true, 'message' => __( 'Vous ne pouvez pas gérer les réglages WooCommerce.', 'wc-multishipping' ) ], 403 );
		}
		$this->wms_verify_settings_nonce();

		$activation_key = self::get_posted_credential( 'wms_relais_colis_activation_key' );
		$hash = self::get_posted_credential( 'wms_relais_colis_hash' );
		$config = relais_colis_api::test_connection( $activation_key, $hash );
		relais_colis_telemetry::credentials_tested( $config );
		[ $status, $message ] = self::connection_feedback( $config );
		wp_send_json( [
			'error'        => 'error' === $status,
			'message'      => $message,
			'requires_hash' => is_wp_error( $config ) && in_array( $config->get_error_code(), [ 'rc_missing_hash', 'rc_invalid_c2c_configuration' ], true ),
		] );
	}

	private static function get_posted_credential( $option ) {
		$posted = $_POST[ $option ] ?? '';
		$value  = is_string( $posted ) ? trim( sanitize_text_field( wp_unslash( $posted ) ) ) : '';
		return '' !== $value ? $value : (string) get_option( $option, '' );
	}

	private static function connection_feedback( $config ) {
		if ( is_wp_error( $config ) ) {
			return [ 'error', $config->get_error_message() ];
		}
		return [ 'success', 'c2c' === $config['mode']
			? __( 'Identifiants du compte prépayé vérifiés.', 'wc-multishipping' )
			: __( 'Clé d’activation vérifiée.', 'wc-multishipping' ) ];
	}

	public static function settings_tab() {
		$advanced_groups = [
			'map'       => __( 'Cartographie de secours', 'wc-multishipping' ),
			'statuses'  => __( 'Correspondance des statuts WooCommerce', 'wc-multishipping' ),
			'test_mode' => __( 'Mode test Relais Colis', 'wc-multishipping' ),
		];
		foreach ( self::get_setting_groups() as $group => $fields ) {
			if ( 'prepaid' === $group ) {
				printf( '<details id="wms-rc-prepaid"><summary>%s</summary>', esc_html__( 'J’ai un compte prépayé', 'wc-multishipping' ) );
				woocommerce_admin_fields( $fields );
				echo '</details>';
				printf( '<p><button type="button" class="button" id="wms_relais_colis_test_connection" hidden>%s</button></p><p id="wms-rc-test-result" role="status"></p>',
					esc_html__( 'Tester la connexion', 'wc-multishipping' ) );
				continue;
			}
			if ( isset( $advanced_groups[ $group ] ) ) {
				$open = 'test_mode' === $group && 'yes' === get_option( 'wms_relais_colis_test_mode', 'no' );
				printf( '<details%s><summary>%s</summary>', $open ? ' open' : '', esc_html( $advanced_groups[ $group ] ) );
				woocommerce_admin_fields( $fields );
				echo '</details>';
				continue;
			}
			woocommerce_admin_fields( $fields );
		}
	}

	public static function get_settings() {
		return array_merge( ...array_values( self::get_setting_groups() ) );
	}

	private static function get_setting_groups() {
		$has_key = '' !== trim( (string) get_option( 'wms_relais_colis_activation_key', '' ) );
		$activation_field = self::password_field( 'wms_relais_colis_activation_key', __( 'Clé d’activation', 'wc-multishipping' ),
			$has_key ? '' : __( 'Copiez la clé fournie par Relais Colis.', 'wc-multishipping' ) );
		$activation_field['custom_attributes']['data-has-saved-secret'] = $has_key ? 'yes' : 'no';
		$fields = [
			[ 'type' => 'title', 'id' => 'wms_rc_connection', 'title' => __( 'Connexion Relais Colis', 'wc-multishipping' ) ],
			[ 'type' => 'checkbox', 'id' => 'wms_relais_colis_enable', 'title' => __( 'Activer Relais Colis', 'wc-multishipping' ), 'default' => 'no' ],
			$activation_field,
			[ 'type' => 'sectionend', 'id' => 'wms_rc_connection' ],
		];
		$groups = [ 'connection' => $fields ];
		$groups['prepaid'] = [
			[ 'type' => 'title', 'id' => 'wms_rc_prepaid' ],
			self::password_field( 'wms_relais_colis_hash', __( 'Code du compte prépayé', 'wc-multishipping' ), __( 'Relais Colis appelle ce code « Hash » dans vos identifiants.', 'wc-multishipping' ) ),
			[ 'type' => 'sectionend', 'id' => 'wms_rc_prepaid' ],
		];
		$fields = [
			[ 'type' => 'title', 'id' => 'wms_rc_sender', 'title' => __( 'Expéditeur', 'wc-multishipping' ), 'desc' => __( 'Pour les comptes prépayés. L’adresse provient des réglages généraux WooCommerce.', 'wc-multishipping' ) ],
		];
		$fields[] = [ 'type' => 'email', 'id' => 'wms_relais_colis_sender_email', 'title' => __( 'E-mail expéditeur', 'wc-multishipping' ), 'default' => get_option( 'admin_email' ) ];
		$fields[] = [ 'type' => 'text', 'id' => 'wms_relais_colis_sender_phone', 'title' => __( 'Téléphone expéditeur', 'wc-multishipping' ) ];
		$fields[] = [ 'type' => 'text', 'id' => 'wms_relais_colis_sender_first_name', 'title' => __( 'Prénom expéditeur', 'wc-multishipping' ) ];
		$fields[] = [ 'type' => 'text', 'id' => 'wms_relais_colis_sender_last_name', 'title' => __( 'Nom expéditeur', 'wc-multishipping' ) ];
		$fields[] = [ 'type' => 'sectionend', 'id' => 'wms_rc_sender' ];
		$groups['sender'] = $fields;
		$fields = [
			[ 'type' => 'title', 'id' => 'wms_rc_labels', 'title' => __( 'Étiquettes', 'wc-multishipping' ) ],
			[ 'type' => 'select', 'id' => 'wms_relais_colis_label_layout', 'title' => __( 'Format d’impression', 'wc-multishipping' ), 'default' => 'sheet',
				'options' => [ 'sheet' => 'A4', 'thermal' => __( 'Imprimante thermique (10 × 15 cm)', 'wc-multishipping' ) ] ],
		];
		if ( wms_is_pro_package() ) {
			$fields[] = [ 'type' => 'multiselect', 'id' => 'wms_relais_colis_section_label_generation_status', 'title' => __( 'Générer une étiquette à ces statuts', 'wc-multishipping' ), 'options' => wc_get_order_statuses(), 'default' => [] ];
			$fields[] = [ 'type' => 'checkbox', 'id' => 'wms_relais_colis_section_label_send_email', 'title' => __( 'E-mail de suivi', 'wc-multishipping' ), 'desc' => __( 'Envoyer le lien de suivi après la création de l’étiquette.', 'wc-multishipping' ), 'default' => 'no' ];
		}
		$fields[] = [ 'type' => 'sectionend', 'id' => 'wms_rc_labels' ];
		$groups['labels'] = $fields;
		if ( wms_is_pro_package() ) {
			$groups['statuses'] = self::get_status_settings();
		}
		$groups['map'] = [
			[ 'type' => 'title', 'id' => 'wms_rc_map', 'desc' => __( 'Relais Colis transmet normalement ces accès. Renseignez les valeurs de remplacement si votre interlocuteur Relais Colis vous les fournit.', 'wc-multishipping' ) ],
			self::password_field( 'wms_relais_colis_map_api_key', __( 'Clé cartographique', 'wc-multishipping' ) ),
			[ 'type' => 'text', 'id' => 'wms_relais_colis_enseigne_code', 'title' => __( 'Code enseigne cartographique', 'wc-multishipping' ) ],
			[ 'type' => 'sectionend', 'id' => 'wms_rc_map' ],
		];
		$groups['test_mode'] = [
			[ 'type' => 'title', 'id' => 'wms_rc_test_mode' ],
			[ 'type' => 'checkbox', 'id' => 'wms_relais_colis_test_mode', 'title' => __( 'Mode test', 'wc-multishipping' ), 'desc' => __( 'Utiliser les identifiants de test fournis par Relais Colis', 'wc-multishipping' ), 'default' => 'no' ],
			[ 'type' => 'sectionend', 'id' => 'wms_rc_test_mode' ],
		];
		return $groups;
	}

	private static function password_field( $id, $title, $description = '' ) {
		if ( get_option( $id ) ) {
			$description = trim( $description . ' ' . __( 'Laissez le champ vide pour conserver la valeur enregistrée.', 'wc-multishipping' ) );
		}
		return [ 'type' => 'password', 'id' => $id, 'title' => $title, 'value' => '',
			'custom_attributes' => [ 'autocomplete' => 'new-password' ], 'desc' => $description ];
	}

	private static function get_status_settings() {
		$fields = [
			[ 'type' => 'title', 'id' => 'wms_rc_tracking', 'desc' => __( 'Choisissez quels événements Relais Colis changent automatiquement le statut de la commande.', 'wc-multishipping' ) ],
		];
		$statuses = [ '' => __( 'Conserver le statut de commande', 'wc-multishipping' ) ] + wc_get_order_statuses();
		foreach ( [
			'transit'   => __( 'En transit', 'wc-multishipping' ),
			'available' => __( 'Disponible au relais', 'wc-multishipping' ),
			'delivered' => __( 'Livré', 'wc-multishipping' ),
			'exception' => __( 'Incident', 'wc-multishipping' ),
			'returning' => __( 'Retour en cours', 'wc-multishipping' ),
			'returned'  => __( 'Retourné', 'wc-multishipping' ),
		] as $event => $title ) {
			$fields[] = [ 'type' => 'select', 'id' => 'wms_relais_colis_status_' . $event, 'title' => $title, 'default' => '', 'options' => $statuses ];
		}
		$fields[] = [ 'type' => 'sectionend', 'id' => 'wms_rc_tracking' ];
		return $fields;
	}

	public static function update_settings() {
		$fields = array_filter( self::get_settings(), static function ( $field ) {
			return 'password' !== $field['type'] || ( isset( $_POST[ $field['id'] ] ) && is_string( $_POST[ $field['id'] ] ) && '' !== trim( wp_unslash( $_POST[ $field['id'] ] ) ) );
		} );
		woocommerce_update_options( $fields );
		relais_colis_telemetry::configuration_saved();
	}
}
