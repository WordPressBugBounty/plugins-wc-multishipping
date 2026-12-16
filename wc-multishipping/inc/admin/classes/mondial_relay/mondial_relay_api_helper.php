<?php


namespace WCMultiShipping\inc\admin\classes\mondial_relay;


use SoapClient;
use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;
use WCMultiShipping\inc\admin\classes\mondial_relay\label_generation\mondial_relay_label_generator_factory;

class mondial_relay_api_helper {
	const TRACKING_API_KEY = "";

	const API_URL = 'https://api.mondialrelay.com/Web_Services.asmx?wsdl';
	const LABEL_BASE_URL = 'https://www.mondialrelay.fr/';
	const LABEL_FORMAT_A4 = 'A4';
	const LABEL_FORMAT_A5 = 'A5';
	const LABEL_FORMAT_10X15 = '10x15';

	var $error_code = 1;

	var $error_message = '';

	const VERIFIED_CREDENTIALS_OPTION = 'wms_mondial_relay_verified_credentials';

	public static $label_failure_context = [];

	private static function credentials_fingerprint( $enseigne, $private_key ) {
		$enseigne = (string) $enseigne;
		if ( '' === trim( $enseigne ) || '' === (string) $private_key ) {
			return '';
		}
		return hash_hmac( 'sha256', $enseigne . "\n" . (string) $private_key, wp_salt( 'auth' ) );
	}

	public static function remember_verified_credentials( $enseigne, $private_key ) {
		$fingerprint = self::credentials_fingerprint( $enseigne, $private_key );
		$known = (array) get_option( self::VERIFIED_CREDENTIALS_OPTION, [] );
		if ( '' === $fingerprint || in_array( $fingerprint, $known, true ) ) {
			return;
		}
		$known[] = $fingerprint;
		update_option( self::VERIFIED_CREDENTIALS_OPTION, array_slice( $known, -5 ), false );
	}

	public static function label_failure_diagnostics() {
		$context = self::$label_failure_context;
		$enseigne = (string) ( $context['enseigne'] ?? get_option( 'wms_mondial_relay_customer_code', '' ) );
		$private_key = (string) ( $context['private_key'] ?? get_option( 'wms_mondial_relay_private_key', '' ) );
		if ( 'sandbox' === self::v1_environment_for_enseigne( $enseigne ) ) {
			$account_kind = 'demo';
		}
		else {
			$account_kind = '' !== trim( $enseigne ) && '' !== trim( $private_key ) ? 'merchant' : 'empty';
		}
		$fingerprint = self::credentials_fingerprint( $enseigne, $private_key );
		$diagnostics = [
			'account_kind' => $account_kind,
			'credentials_verified' => '' !== $fingerprint
				&& in_array( $fingerprint, (array) get_option( self::VERIFIED_CREDENTIALS_OPTION, [] ), true ),
		];
		$code = (string) ( $context['provider_error_code'] ?? '' );
		if ( 1 === preg_match( '/^[0-9]{1,3}$/D', $code ) && ! in_array( $code, [ '0', '999' ], true ) ) {
			$diagnostics['provider_error_code'] = $code;
		}
		if ( isset( $context['weight_valid'] ) ) {
			$diagnostics['weight_valid'] = (bool) $context['weight_valid'];
		}
		return $diagnostics;
	}

	public static function use_v2_for_labels() {
		return 'yes' === get_option( 'wms_mondial_relay_v2_enabled', 'no' );
	}

	public static function label_telemetry_dimensions( $order = null, $is_return_order = false ) {
		if ( $order && ! $is_return_order && is_object( $order ) && method_exists( $order, 'get_meta' ) ) {
			$shipment = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
			$outward = is_array( $shipment ) && is_array( $shipment['_wms_outward_parcels'] ?? null ) ? $shipment['_wms_outward_parcels'] : [];
			$saved_environment = $outward['_wms_label_environment'] ?? '';
			if ( ! empty( $outward['_wms_reservation_number'] ) && 'v2' === ( $outward['_wms_label_api_version'] ?? '' )
				&& in_array( $saved_environment, [ 'sandbox', 'production' ], true ) ) {
				$replacing_sandbox = 'sandbox' === $saved_environment && self::use_v2_for_labels()
					&& 'production' === get_option( 'wms_mondial_relay_v2_environment', '' );
				if ( ! $replacing_sandbox ) {
					return [ 'api_version' => 'v2', 'carrier_environment' => $saved_environment ];
				}
			}
		}
		if ( self::use_v2_for_labels() ) {
			return [
				'api_version' => 'v2',
				'carrier_environment' => 'sandbox' === get_option( 'wms_mondial_relay_v2_environment', 'production' ) ? 'sandbox' : 'production',
			];
		}
		return [
			'api_version' => 'v1',
			'carrier_environment' => self::v1_account_environment(),
		];
	}

	public static function v1_account_environment() {
		return self::v1_environment_for_enseigne( get_option( 'wms_mondial_relay_customer_code', '' ) );
	}

	public static function v1_environment_for_enseigne( $enseigne ) {
		return 'BDTEST13' === strtoupper( trim( (string) $enseigne ) ) ? 'sandbox' : 'unattested';
	}

	public static function saved_label_dimensions( $order, $is_return_order = false ) {
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return null;
		}
		$shipment = $order->get_meta( '_wms_mondial_relay_shipment_data', true );
		$saved = is_array( $shipment ) ? ( $shipment[ $is_return_order ? '_wms_inward_parcels' : '_wms_outward_parcels' ] ?? null ) : null;
		if ( ! is_array( $saved ) || empty( $saved['_wms_reservation_number'] ) ) {
			return null;
		}
		$api = $saved['_wms_label_api_version'] ?? '';
		if ( 'v2' === $api && in_array( $saved['_wms_label_environment'] ?? '', [ 'sandbox', 'production' ], true ) ) {
			return [ 'api_version' => 'v2', 'carrier_environment' => $saved['_wms_label_environment'] ];
		}
		if ( 'v1' === $api || '' === $api ) {
			return [
				'api_version' => 'v1',
				'carrier_environment' => 'sandbox' === ( $saved['_wms_label_measured_environment'] ?? '' ) ? 'sandbox' : 'unattested',
			];
		}
		return null;
	}

	public static function get_label_format() {
		$label_format = get_option( 'wms_mondial_relay_label_format', self::LABEL_FORMAT_A4 );
		$allowed_formats = [ 
			self::LABEL_FORMAT_A4,
			self::LABEL_FORMAT_A5,
			self::LABEL_FORMAT_10X15,
		];

		if ( ! in_array( $label_format, $allowed_formats, true ) ) {
			return self::LABEL_FORMAT_A4;
		}

		return $label_format;
	}

	public static function format_label_url( $label_url, $label_format = '' ) {
		if ( empty( $label_url ) ) {
			return '';
		}

		if ( empty( $label_format ) ) {
			$label_format = self::get_label_format();
		}

		if ( false !== strpos( $label_url, 'format=' ) ) {
			return preg_replace( '/format=(A4|A5|10x15)/i', 'format=' . $label_format, $label_url );
		}

		return add_query_arg( 'format', $label_format, $label_url );
	}

	private function get_absolute_label_url( $label_url ) {
		if ( empty( $label_url ) ) {
			return '';
		}

		if ( 0 === strpos( $label_url, 'http://' ) || 0 === strpos( $label_url, 'https://' ) ) {
			return $label_url;
		}

		return self::LABEL_BASE_URL . ltrim( $label_url, '/' );
	}

	private function build_security_key( $params ) {
		$code = implode( "", $params );
		$code .= get_option( 'wms_mondial_relay_private_key', '' );

		return strtoupper( md5( $code ) );
	}

	private function normalize_language( $language = '' ) {
		$language = strtoupper( $language );
		$allowed_languages = [ 'FR', 'ES', 'NL' ];

		if ( ! in_array( $language, $allowed_languages, true ) ) {
			return 'FR';
		}

		return $language;
	}

	public function get_label_url_from_expedition( $expedition_number, $language = '' ) {
		if ( empty( $expedition_number ) ) {
			return false;
		}

		$language = ! empty( $language ) ? $language : substr( get_locale(), -2 );
		$language = $this->normalize_language( $language );
		$params = [ 
			'Enseigne' => get_option( 'wms_mondial_relay_customer_code', '' ),
			'Expeditions' => $expedition_number,
			'Langue' => $language,
		];
		$params['Security'] = $this->build_security_key( $params );

		try {
			$client = new SoapClient( self::API_URL, [ 'trace' => true ] );
			$result = $client->WSI3_GetEtiquettes( $params )->WSI3_GetEtiquettesResult;
		} catch ( \Exception $e ) {
			wms_logger( sprintf( __( 'Mondial Relay label URL retrieval failed: %s', 'wc-multishipping' ), $e->getMessage() ) );

			return false;
		}

		if ( empty( $result->STAT ) || '0' !== (string) $result->STAT ) {
			wms_logger( sprintf( __( 'Mondial Relay label URL retrieval returned an invalid status: %s', 'wc-multishipping' ), isset( $result->STAT ) ? $result->STAT : 'unknown' ) );

			return false;
		}

		$url_field_by_format = [ 
			self::LABEL_FORMAT_A4 => 'URL_PDF_A4',
			self::LABEL_FORMAT_A5 => 'URL_PDF_A5',
			self::LABEL_FORMAT_10X15 => 'URL_PDF_10x15',
		];
		$label_format = self::get_label_format();
		$url_field = $url_field_by_format[ $label_format ];

		if ( empty( $result->$url_field ) ) {
			return false;
		}

		return $this->get_absolute_label_url( $result->$url_field );
	}

	public function get_pickup_point( $params ) {
		if ( empty( $params ) )
			return false;

		if ( ! extension_loaded( 'curl' ) ) {
			$error_obj = new \stdClass();
			$error_obj->STAT = '999';
			$error_obj->error_message = __( 'The CURL extension is not enabled on this server. Please contact your hosting provider to enable it. This extension is required to retrieve pickup points.', 'wc-multishipping' );
			return $error_obj;
		}

		try {
			ini_set( 'default_socket_timeout', 5000 );
			$client = new SoapClient( self::API_URL, [ 
				'trace' => true,
				'cache_wsdl' => WSDL_CACHE_NONE,
				'connection_timeout' => 5000,
			] );
			$result = $client->WSI4_PointRelais_Recherche( $params );

			return $result->WSI4_PointRelais_RechercheResult;
		} catch ( \SoapFault $e ) {
			wms_logger( sprintf( __( 'Mondial Relay SOAP Error: %s', 'wc-multishipping' ), $e->getMessage() ) );
			$error_obj = new \stdClass();
			$error_obj->STAT = '999';
			$error_obj->error_message = __( 'Unable to connect to Mondial Relay API. Please try again later.', 'wc-multishipping' );
			return $error_obj;
		} catch ( \Exception $e ) {
			wms_logger( sprintf( __( 'Mondial Relay Error: %s', 'wc-multishipping' ), $e->getMessage() ) );
			$error_obj = new \stdClass();
			$error_obj->STAT = '999';
			$error_obj->error_message = __( 'An unexpected error occurred while retrieving pickup points.', 'wc-multishipping' );
			return $error_obj;
		}
	}

	public static $last_dispatch_dimensions = null;
	public static $last_dispatch_unverified = false;

	public function register_parcels( $params, $context = [] ) {
		$generator = mondial_relay_label_generator_factory::create();
		$is_v2 = $generator instanceof label_generation\mondial_relay_v2_adapter;
		$environment = $is_v2
			? ( 'sandbox' === get_option( 'wms_mondial_relay_v2_environment', 'production' ) ? 'sandbox' : 'production' )
			: self::v1_environment_for_enseigne( is_array( $params ) && isset( $params['Enseigne'] ) ? $params['Enseigne'] : get_option( 'wms_mondial_relay_customer_code', '' ) );
		self::$last_dispatch_unverified = false;
		if ( ! wms_is_pro_package() ) {
			$api_version = $is_v2 ? 'v2' : 'v1';
			$pinned_api = wms_free_label_proxy_client::pin_operation_dimension( 'api_version', $api_version, 'v1' );
			if ( $pinned_api !== $api_version ) {
				return self::pending_intent_refusal( $pinned_api, '' );
			}
			$pinned = wms_free_label_proxy_client::pin_operation_dimension( 'carrier_environment', $environment, 'unrecorded' );
			if ( $is_v2 && $pinned !== $environment ) {
				return self::pending_intent_refusal( 'v2', $pinned );
			}
			self::$last_dispatch_unverified = 'unrecorded' === $pinned;
			$environment = self::$last_dispatch_unverified ? $environment : $pinned;
			$context['environment'] = $environment;
		}
		$result = $generator->register_parcels( $params, $context );
		if ( $is_v2 && is_object( $result ) && in_array( $result->wms_v2_environment ?? '', [ 'sandbox', 'production' ], true ) ) {
			$environment = $result->wms_v2_environment;
		}
		self::$last_dispatch_dimensions = [ 'api_version' => $is_v2 ? 'v2' : 'v1', 'carrier_environment' => $environment ];
		return $result;
	}

	public static function pending_intent_refusal( $api_version, $environment ) {
		if ( 'v1' === $api_version ) {
			$message = __( 'Une demande d’étiquette envoyée avec l’API V1 est en attente pour cette commande. Décochez « Utiliser l’API V2 », relancez la génération pour récupérer son résultat, puis réactivez la V2. Aucun envoi n’a été créé.', 'wc-multishipping' );
		} elseif ( '' === $environment ) {
			$message = __( 'Une demande d’étiquette envoyée avec l’API V2 est en attente pour cette commande. Cochez « Utiliser l’API V2 », relancez la génération pour récupérer son résultat, puis revenez à l’API V1 si besoin. Aucun envoi n’a été créé.', 'wc-multishipping' );
		} else {
			$message = sprintf( __( 'Une demande d’étiquette envoyée en mode %s est en attente pour cette commande. Rétablissez ce mode dans les réglages API V2 et relancez la génération pour récupérer son résultat. Aucun envoi n’a été créé.', 'wc-multishipping' ), 'sandbox' === $environment ? 'Sandbox' : 'Production' );
		}
		return (object) [ 'STAT' => 'WMS_TRIAL', 'error_message' => $message, 'wms_trial_outcome' => 'not_dispatched' ];
	}

	public function get_labels_from_api( $label_URL, $expedition_number = '', $api_version = 'v1' ) {
		if ( ! wms_is_pro_package() ) {
			$pdf = ( new wms_free_label_proxy_client() )->get_label_pdf( 'mondial_relay', $expedition_number );
			if ( false !== $pdf || 'v2' !== $api_version ) {
				return $pdf;
			}
		}

		if ( 'v2' === $api_version ) {
			return label_generation\mondial_relay_v2_adapter::download_label( $label_URL );
		}

		$formatted_label_url = $label_URL;
		if ( ! empty( $expedition_number ) ) {
			$formatted_label_url = $this->get_label_url_from_expedition( $expedition_number );
		}

		if ( empty( $formatted_label_url ) ) {
			$formatted_label_url = self::format_label_url( $label_URL );
			$formatted_label_url = $this->get_absolute_label_url( $formatted_label_url );
		}

		$mondial_relay_url = $formatted_label_url;

		$response = wp_remote_get( $mondial_relay_url );
		$http_code = wp_remote_retrieve_response_code( $response );
		$pdf_body = wp_remote_retrieve_body( $response );

		if ( 200 != $http_code ) {

			wms_logger( sprintf( __( 'Mondial Relay direct download failed (HTTP %d).', 'wc-multishipping' ), (int) $http_code ) );
			return false;
		}
		return $pdf_body;
	}


	public function get_label_error_message( $error_code, $provider_message = '', $validated_weight = null, $sent_enseigne = '' ) {
		$error_code = is_int( $error_code ) || is_string( $error_code ) ? (string) $error_code : '999';
		$provider_message = is_string( $provider_message ) ? $provider_message : '';

		if ( in_array( $error_code, [ '20', '92' ], true ) ) {
			$message = esc_html( __( 'Mondial Relay n’a pas pu créer l’étiquette.', 'wc-multishipping' ) );
			$prepaid_url = 'https://www.mondialrelay.fr/mon-profil-mondial-relay/compte-prepaye/';
			$is_demo_account = 'sandbox' === self::v1_environment_for_enseigne( $sent_enseigne );
			if ( $is_demo_account ) {
				$message .= '<br/><strong>' . esc_html( __( 'L’enseigne utilisée, BDTEST13, est le compte de démonstration public de Mondial Relay : il ne permet pas d’expédier vos colis.', 'wc-multishipping' ) ) . '</strong>';
				$message .= '<br/>' . esc_html( __( '1. Dans les réglages Mondial Relay du module, remplacez le code enseigne, la clé privée et le code marque par ceux de votre propre contrat professionnel.', 'wc-multishipping' ) );
				$message .= '<br/>' . esc_html( __( '2. Enregistrez, revenez sur la commande et relancez la création de l’étiquette.', 'wc-multishipping' ) );
			}
			elseif ( '20' === $error_code ) {
				$message .= '<br/><strong>' . esc_html( __( 'Vous utilisez un compte prépayé ? Vérifiez d’abord son solde : ce refus peut aussi se produire lorsque les crédits du compte prépayé sont insuffisants.', 'wc-multishipping' ) ) . '</strong>';
				$message .= '<br/>' . sprintf(
					esc_html( __( '1. %s et connectez-vous avec votre compte professionnel.', 'wc-multishipping' ) ),
					'<a href="' . $prepaid_url . '" target="_blank" rel="noopener noreferrer">' . esc_html( __( 'Ouvrez votre compte prépayé Mondial Relay', 'wc-multishipping' ) ) . '</a>'
				);
				$message .= '<br/>' . esc_html( __( '2. Créditez-le d’un montant couvrant au moins le prix de cet envoi.', 'wc-multishipping' ) );
				$message .= '<br/>' . esc_html( __( '3. Revenez sur la commande et relancez la création de l’étiquette.', 'wc-multishipping' ) );
				if ( is_int( $validated_weight ) && $validated_weight >= 15 && $validated_weight <= 9999999 ) {
					$message .= '<br/>' . esc_html( sprintf( __( 'Le poids envoyé (%s g, emballage compris) a passé les contrôles de poids du module.', 'wc-multishipping' ), $validated_weight ) );
				}
				else {
					$message .= '<br/>' . esc_html( __( 'Vérifiez le poids du colis, emballage compris, et l’unité de poids WooCommerce.', 'wc-multishipping' ) );
				}
			}
			else {
				$message .= '<br/>' . esc_html( __( 'Ce refus peut être lié à un solde prépayé insuffisant ou à une incohérence entre le pays du destinataire et celui du Point Relais.', 'wc-multishipping' ) );
				$message .= '<br/>' . sprintf(
					esc_html( __( 'Vous utilisez un compte prépayé ? %s, rechargez-le si nécessaire, puis relancez la création de l’étiquette.', 'wc-multishipping' ) ),
					'<a href="' . $prepaid_url . '" target="_blank" rel="noopener noreferrer">' . esc_html( __( 'Vérifiez votre solde Mondial Relay', 'wc-multishipping' ) ) . '</a>'
				);
			}

			if ( ! $is_demo_account ) {
				$message .= '<br/>' . esc_html( sprintf( __( 'Si votre solde est suffisant ou si vous payez sur facture, contactez Mondial Relay avec le code %s et le poids du colis pour vérifier les conditions de votre contrat.', 'wc-multishipping' ), $error_code ) );
			}
			if ( '20' === $error_code && ! wms_is_pro_package() ) {
				$message .= '<br/>' . esc_html( __( 'Ce refus n’a décompté aucune étiquette gratuite.', 'wc-multishipping' ) );
			}
			$message .= '<br/>' . esc_html( sprintf( __( 'Réponse Mondial Relay : %1$s (STAT %2$s)', 'wc-multishipping' ), $this->get_error_message( $error_code ), $error_code ) );
			if ( '' !== $provider_message ) {
				$message .= ' — ' . esc_html( $provider_message );
			}
			return $message;
		}

		if ( '' !== $provider_message ) {
			return esc_html( $provider_message );
		}

		$message = $this->get_error_message( $error_code );
		if ( '' === $message ) {
			$message = __( 'Mondial Relay did not return a valid response. Please try again.', 'wc-multishipping' );
		}
		return esc_html( $message );
	}

	public function get_error_message( $error_code ) {

		$error_messages = [ 
			'0' => "Opération effectuée avec succès",
			'1' => 'Enseigne invalide',
			'2' => 'Numéro d\'enseigne vide ou inexistant',
			'3' => 'Numéro de compte enseigne invalide',
			'8' => 'Mot de passe ou hachage invalide',
			'5' => 'Numéro de dossier enseigne invalide',
			'7' => 'Numéro de client enseigne invalide(champ NCLIENT)',
			'9' => 'Ville non reconnu ou non unique',
			'10' => 'Type de collecte invalide',
			'11' => 'Numéro de Relais de Collecte invalide',
			'12' => 'Pays de Relais de collecte invalide',
			'13' => 'Type de livraison invalide',
			'14' => 'Numéro de Relais de livraison invalide',
			'15' => 'Pays de Relais de livraison invalide',
			'20' => 'Poids du colis invalide',
			'21' => 'Taille(Longueur + Hauteur) du colis invalide',
			'22' => 'Taille du Colis invalide',
			'24' => 'Numéro d\'expédition ou de suivi invalide',
			'26' => 'Temps de montage invalide',
			'27' => 'Mode de collecte ou de livraison invalide',
			'28' => 'Mode de collecte invalide',
			'29' => 'Mode de livraison invalide. Rappel : 1 Colis max pour l\'offre "Start"',
			'30' => 'Adresse(L1) invalide',
			'31' => 'Adresse(L2) invalide',
			'33' => 'Adresse(L3) invalide',
			'34' => 'Adresse(L4) invalide',
			'35' => 'Ville invalide',
			'36' => 'Code postal invalide',
			'37' => 'Pays invalide',
			'38' => 'Numéro de téléphone invalide',
			'39' => 'Adresse e-mail invalide',
			'40' => 'Paramètres manquants',
			'42' => 'Montant CRT invalide',
			'43' => 'Devise CRT invalide',
			'44' => 'Valeur du colis invalide',
			'45' => 'Devise de la valeur du colis invalide',
			'46' => 'Plage de numéro d\'expédition épuisée',
			'47' => 'Nombre de colis invalide',
			'48' => 'Multi - Colis Relais Interdit',
			'49' => 'Action invalide',
			'60' => 'Champ texte libre invalide(Ce code erreur n\'est pas invalidant)',
			'61' => 'Top avisage invalide',
			'62' => 'Instruction de livraison invalide',
			'63' => 'Assurance invalide',
			'64' => 'Temps de montage invalide',
			'65' => 'Top rendez - vous invalide',
			'66' => 'Top reprise invalide',
			'67' => 'Latitude invalide',
			'68' => 'Longitude invalide',
			'69' => 'Code Enseigne invalide',
			'70' => 'Numéro de Point Relais invalide',
			'71' => 'Nature de point de vente non valide',
			'74' => 'Langue invalide',
			'78' => 'Pays de Collecte invalide',
			'79' => 'Pays de Livraison invalide',
			'80' => 'Code tracing : Colis enregistré',
			'81' => 'Code tracing : Colis en traitement chez Mondial Relay',
			'82' => 'Code tracing : Colis livré',
			'83' => 'Code tracing : Anomalie',
			'84' => '(Réservé Code Tracing)',
			'85' => '(Réservé Code Tracing)',
			'86' => '(Réservé Code Tracing)',
			'87' => '(Réservé Code Tracing)',
			'88' => '(Réservé Code Tracing)',
			'89' => '(Réservé Code Tracing)',
			'92' => 'Le code pays du destinataire et le code pays du Point Relais doivent être identiques ou Solde insuffisant(comptes prépayés)',
			'93' => 'Aucun élément retourné par le plan de tri Si vous effectuez une collecte ou une livraison en Point Relais, vérifiez que les Point Relais sont bien disponibles.Si vous effectuez une livraison à domicile, il est probable que le code postal que vous avez indiqué n\'existe pas.',
			'94' => 'Colis Inexistant',
			'95' => 'Compte Enseigne non activé',
			'96' => 'Type d\'enseigne incorrect en Base',
			'97' => 'Clé de sécurité invalide Cf. : § «Génération de la clé de sécurité»',
			'98' => 'Erreur générique(Paramètres invalides) Cette erreur masque une autre erreur de la liste et ne peut se produire que dans le cas où le compte utilisé est en mode «Production».Cf. : § «Fonctionnement normal et débogage»',
			'99' => 'Erreur générique du service. Cette erreur peut être due à un problème technique du service. Veuillez notifier cette erreur à Mondial Relay en précisant la date et l\'heure de la requête ainsi que les paramètres envoyés afin d\'effectuer une vérification.',
		];

		if ( isset( $error_messages[ $error_code ] ) )
			return $error_messages[ $error_code ];

		return '';
	}


	public function get_status( $params ) {
		if ( empty( $params ) )
			return false;
		$client = new SoapClient( self::API_URL );
		$result = $client->WSI2_TracingColisDetaille( $params );

		return $result->WSI2_TracingColisDetailleResult;
	}

}
