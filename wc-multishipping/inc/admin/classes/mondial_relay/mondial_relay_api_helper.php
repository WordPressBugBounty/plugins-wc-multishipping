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

	public static function use_v2_for_labels() {

		return false;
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

	public function register_parcels( $params, $context = [] ) {
		$generator = mondial_relay_label_generator_factory::create();
		return $generator->register_parcels( $params, $context );
	}

	public function get_labels_from_api( $label_URL, $expedition_number = '', $api_version = 'v1' ) {
		if ( ! wms_is_pro_package() ) {
			return ( new wms_free_label_proxy_client() )->get_label_pdf( 'mondial_relay', $expedition_number );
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


	public function get_label_error_message( $error_code, $provider_message = '', $validated_weight = null ) {
		$error_code = is_int( $error_code ) || is_string( $error_code ) ? (string) $error_code : '999';
		$provider_message = is_string( $provider_message ) ? $provider_message : '';

		if ( in_array( $error_code, [ '20', '92' ], true ) ) {
			$message = esc_html( __( 'Mondial Relay n’a pas pu créer l’étiquette.', 'wc-multishipping' ) );
			if ( '20' === $error_code ) {
				if ( is_int( $validated_weight ) && $validated_weight >= 15 && $validated_weight <= 9999999 ) {
					$message .= '<br/>' . esc_html( sprintf( __( 'Le poids envoyé (%s g, emballage compris) a passé les contrôles de poids du module.', 'wc-multishipping' ), $validated_weight ) );
				}
				else {
					$message .= '<br/>' . esc_html( __( 'Vérifiez le poids du colis, emballage compris, et l’unité de poids WooCommerce.', 'wc-multishipping' ) );
				}
				$message .= '<br/>' . esc_html( __( 'Ce refus peut aussi se produire lorsque les crédits du compte prépayé sont insuffisants.', 'wc-multishipping' ) );
			}
			else {
				$message .= '<br/>' . esc_html( __( 'Ce refus peut être lié à un solde prépayé insuffisant ou à une incohérence entre le pays du destinataire et celui du Point Relais.', 'wc-multishipping' ) );
			}

			$message .= '<br/>' . sprintf(
				esc_html( __( 'Vous utilisez un compte prépayé ? %s, rechargez-le si nécessaire, puis relancez la création de l’étiquette.', 'wc-multishipping' ) ),
				'<a href="https://www.mondialrelay.fr/mon-profil-mondial-relay/compte-prepaye/" target="_blank" rel="noopener noreferrer">' . esc_html( __( 'Vérifiez votre solde Mondial Relay', 'wc-multishipping' ) ) . '</a>'
			);
			$message .= '<br/>' . esc_html( sprintf( __( 'Si votre solde est suffisant ou si vous payez sur facture, contactez Mondial Relay avec le code %s et le poids du colis pour vérifier les conditions de votre contrat.', 'wc-multishipping' ), $error_code ) );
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
