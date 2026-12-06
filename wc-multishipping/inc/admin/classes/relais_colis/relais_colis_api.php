<?php

namespace WCMultiShipping\inc\admin\classes\relais_colis;

class relais_colis_api {
	const LIVE_URL = 'https://ws-modules.relaiscolis.com/';
	const TEST_URL = 'https://preprod-ws-modules.relaiscolis.com/';
	const PICKUP_URL = 'https://service.relaiscolis.com/wslisterelaisproches/RelaisProches/Liste';
	const ADDRESS_API_URL = 'https://data.geopf.fr/geocodage/search/';
	const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/search';

	private static $shared_instance = null;
	private $configuration = null;
	private $configuration_error = null;
	private $mode = null;
	private $pickup_mapping_key = '';
	private $pickup_enseigne_code = '';
	private $connection_overrides = [];

	private static function instance() {
		if ( null === self::$shared_instance ) {
			self::$shared_instance = new self();
		}
		return self::$shared_instance;
	}

	public static function validate_account() {
		return self::instance()->load_account_configuration();
	}

	public static function get_account_configuration() {
		return self::instance()->load_account_configuration();
	}

	public static function test_connection( $activation_key, $hash ) {
		$client = new self();
		$client->connection_overrides = [
			'wms_relais_colis_activation_key' => $activation_key,
			'wms_relais_colis_hash'           => $hash,
		];
		return $client->load_account_configuration();
	}

	private function load_account_configuration() {
		if ( null !== $this->configuration ) {
			return $this->configuration;
		}
		if ( null !== $this->configuration_error ) {
			return $this->configuration_error;
		}

		$activation_key = $this->get_credential( 'wms_relais_colis_activation_key' );
		if ( '' === $activation_key ) {
			return $this->error( 'rc_missing_activation_key', __( 'La clé d’activation Relais Colis est manquante.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}

		$b2c = $this->post_json( 'api/enseigne/getConfiguration', [
			'activationKey' => $activation_key,
			'moduleName'    => 'WCMultiShipping',
			'moduleVersion' => defined( 'WMS_VERSION' ) ? WMS_VERSION : 'unknown',
			'cmsName'       => 'WordPress',
			'cmsVersion'    => isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '',
			'handleNewError' => true,
		], 'configuration' );

		if ( is_wp_error( $b2c ) ) {
			$this->configuration_error = $b2c;
			return $this->configuration_error;
		}
		$b2c_config = $this->parse_xml_configuration( $b2c );
		if ( null === $b2c_config ) {
			$this->configuration_error = $this->error( 'rc_invalid_configuration', __( 'Relais Colis a renvoyé une configuration de compte invalide.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			return $this->configuration_error;
		}

		$is_c2c_profile = 'CC' === strtoupper( (string) $b2c_config['ens_id'] );
		if ( $is_c2c_profile ) {
			$hash = $this->get_credential( 'wms_relais_colis_hash' );
			if ( '' === $hash ) {
				$this->configuration_error = $this->error( 'rc_missing_hash', __( 'Votre compte est prépayé. Saisissez le code « Hash » fourni par Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
				return $this->configuration_error;
			}
			$c2c = $this->post_json( 'api/enseigne/getConfiguration', [
				'activationKey' => $activation_key,
				'C2C_hashToken' => $hash,
				'moduleName'    => 'WCMultiShipping',
				'moduleVersion' => defined( 'WMS_VERSION' ) ? WMS_VERSION : 'unknown',
				'cmsName'       => 'WordPress',
				'cmsVersion'    => isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '',
				'handleNewError' => true,
			], 'configuration' );
			if ( is_wp_error( $c2c ) && 'rc_auth_error' !== $c2c->get_error_code() ) {
				$this->configuration_error = $c2c;
				return $this->configuration_error;
			}
			$c2c_config = is_wp_error( $c2c ) ? null : $this->parse_xml_configuration( $c2c );
			if ( null === $c2c_config || 'CC' !== strtoupper( (string) $c2c_config['ens_id'] ) ) {
				$this->configuration_error = $this->error( 'rc_invalid_c2c_configuration', __( 'Vérifiez le code « Hash » fourni par Relais Colis pour votre compte prépayé.', 'wc-multishipping' ), [ 'uncertain' => false ] );
				return $this->configuration_error;
			}
			$selected = $c2c_config;
			$mode = 'c2c';
		} else {
			$selected = $b2c_config;
			$mode = 'b2c';
		}
		$normalized_configuration = [
			'mode'          => $mode,
			'relay_enabled' => 'c2c' === $mode ? true : $this->configuration_option_enabled( $b2c_config, [ 'rc_delivery' ] ),
			'return_enabled' => 'b2c' === $mode && $this->configuration_option_enabled( $b2c_config, [ 'return' ] ),
			'return_version' => 'b2c' === $mode ? (string) ( $b2c_config['return_version'] ?? '' ) : '',
			'home_enabled'  => 'b2c' === $mode && $this->configuration_option_enabled( $b2c_config, [ 'home_delivery' ] ),
			'active'        => ! empty( $selected['active'] ),
		];

		if ( ! $normalized_configuration['active'] ) {
			$this->configuration_error = $this->error( 'rc_account_inactive', __( 'Le compte Relais Colis n’est pas actif.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			return $this->configuration_error;
		}
		if ( ! $normalized_configuration['relay_enabled'] ) {
			$this->configuration_error = $this->error( 'rc_relay_not_enabled', __( 'La livraison en relais n’est pas activée sur ce compte Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			return $this->configuration_error;
		}

		$this->mode = $mode;
		$configured_mapping_key = (string) ( $b2c_config['osm_live_mapping_key'] ?? $selected['osm_live_mapping_key'] ?? '' );
		$configured_enseigne_code = (string) ( $b2c_config['osm_live_mapping_ens'] ?? $selected['osm_live_mapping_ens'] ?? '' );
		$this->pickup_mapping_key = trim( (string) get_option( 'wms_relais_colis_map_api_key', '' ) ) ?: $configured_mapping_key;
		$this->pickup_enseigne_code = trim( (string) get_option( 'wms_relais_colis_enseigne_code', '' ) ) ?: $configured_enseigne_code;
		$this->configuration = $normalized_configuration;
		return $this->configuration;
	}

	public static function pickups( $postcode, $city, $country = 'FR', $latitude = null, $longitude = null ) {
		return self::instance()->load_pickups( $postcode, $city, $country, $latitude, $longitude );
	}

	private function load_pickups( $postcode, $city, $country = 'FR', $latitude = null, $longitude = null ) {
		$config = $this->get_account_configuration();
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$postcode = sanitize_text_field( (string) $postcode );
		$city     = sanitize_text_field( (string) $city );
		$country  = strtoupper( sanitize_text_field( (string) $country ) );
		if ( '' === $postcode || '' === $city || '' === $country ) {
			return $this->error( 'rc_invalid_pickup_address', __( 'Le code postal, la ville et le pays sont requis pour rechercher un relais.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}

		if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
			$coordinates = $this->geocode( $postcode, $city, $country );
			if ( is_wp_error( $coordinates ) ) {
				return $coordinates;
			}
			$latitude  = $coordinates['latitude'];
			$longitude = $coordinates['longitude'];
		}

		$mapping_key = $this->pickup_mapping_key;
		$ens_code    = $this->pickup_enseigne_code;
		if ( '' === $mapping_key || '' === $ens_code ) {
			return $this->error( 'rc_pickup_configuration_missing', __( 'La recherche de relais Relais Colis n’est pas configurée pour ce compte.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}

		$response = wp_remote_post( self::PICKUP_URL . '?key=' . rawurlencode( $mapping_key ), [
			'timeout'             => 15,
			'redirection'         => 0,
			'sslverify'           => true,
			'headers'             => [ 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json' ],
			'data_format'         => 'body',
			'body'                => wp_json_encode( [
				'Lon'              => (float) $longitude,
				'Lat'              => (float) $latitude,
				'EnsCode'          => $ens_code,
				'RelaisMax'        => '0',
				'RelaisSmart'      => '0',
				'RelaisActifouTF'  => '1',
				'RelaisCodeCountry' => $this->rc_country_code( $country ),
				'RayonRecherche'   => 100000,
				'Delailogistique'  => 5,
				'AdresseSaisie'    => trim( $postcode . ' ' . $city ),
				'NbRelais'         => 30,
				'Activity'         => '',
			] ),
		] );

		if ( is_wp_error( $response ) ) {
			return $this->error( 'rc_pickup_transport_error', __( 'Le service de recherche de relais Relais Colis est injoignable.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body      = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $http_code ) {
			return $this->error( 'rc_pickup_http_error', __( 'Le service de recherche de relais Relais Colis a renvoyé une erreur.', 'wc-multishipping' ), [ 'uncertain' => $http_code >= 500, 'http_status' => $http_code ] );
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || ! empty( $data['ErrorsList'] ) && empty( $data['PoisList'] ) ) {
			return $this->error( 'rc_pickup_invalid_response', __( 'Relais Colis a renvoyé une réponse de recherche invalide.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}

		$rows = [];
		foreach ( (array) ( $data['PoisList'] ?? [] ) as $relay ) {
			if ( ! is_array( $relay ) || empty( $relay['Xeett'] ) ) {
				continue;
			}
			$opening_time = [];
			$days = [ 'monday' => 'lundi', 'tuesday' => 'mardi', 'wednesday' => 'mercredi', 'thursday' => 'jeudi', 'friday' => 'vendredi', 'saturday' => 'samedi', 'sunday' => 'dimanche' ];
			foreach ( $days as $day => $source_day ) {
				$morning = trim( (string) ( $relay[ 'Horaire' . $source_day . 'matin' ] ?? '' ) );
				$afternoon = trim( (string) ( $relay[ 'Horaire' . $source_day . 'apm' ] ?? '' ) );
				$opening_time[] = trim( $morning . ( '' !== $morning && '' !== $afternoon ? ' / ' : '' ) . $afternoon );
			}
			$id = sanitize_text_field( (string) $relay['Xeett'] );
			$rows[] = [
				'id'              => $id,
				'rc_agency_id'    => $id,
				'rc_agency_code'  => sanitize_text_field( (string) ( $relay['Agencecode'] ?? '' ) ),
				'rc_pseudo_rvc'   => sanitize_text_field( (string) ( $relay['Pseudorvc'] ?? '' ) ),
				'name'            => sanitize_text_field( (string) ( $relay['Nomrelais'] ?? $relay['Nomdepositaire'] ?? '' ) ),
				'address'         => sanitize_text_field( trim( (string) ( $relay['Geocoadresse'] ?? '' ) . ' ' . (string) ( $relay['Complementadresse'] ?? '' ) ) ),
				'city'            => sanitize_text_field( (string) ( $relay['Commune'] ?? '' ) ),
				'zip_code'        => sanitize_text_field( (string) ( $relay['Postalcode'] ?? '' ) ),
				'country'         => $this->iso_country_code( (string) ( $relay['countryISO'] ?? $relay['Countrycode'] ?? '' ) ),
				'latitude'        => isset( $relay['Lat'] ) && is_numeric( $relay['Lat'] ) ? (float) $relay['Lat'] : null,
				'longitude'       => isset( $relay['Lon'] ) && is_numeric( $relay['Lon'] ) ? (float) $relay['Lon'] : null,
				'opening_time'    => $opening_time,
				'pseudo_rvc'      => sanitize_text_field( (string) ( $relay['Pseudorvc'] ?? '' ) ),
				'active'          => (string) ( $relay['Depositaireetat'] ?? '' ) === 'A',
			];
		}

		return $rows;
	}

	public static function search_relays( $postcode, $city, $country = 'FR', $latitude = null, $longitude = null ) {
		return self::pickups( $postcode, $city, $country, $latitude, $longitude );
	}

	public static function announce_parcel( $payload, $transport = null ) {
		return self::instance()->do_announce_parcel( $payload, $transport );
	}

	private function do_announce_parcel( $payload, $transport = null ) {
		$config = $this->get_account_configuration();
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( ! is_array( $payload ) ) {
			return $this->error( 'rc_invalid_parcel', __( 'Les données du colis Relais Colis sont invalides.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$relay = isset( $payload['relay'] ) && is_array( $payload['relay'] ) ? $payload['relay'] : [];
		$recipient = isset( $payload['recipient'] ) && is_array( $payload['recipient'] ) ? $payload['recipient'] : [];
		$sender = isset( $payload['sender'] ) && is_array( $payload['sender'] ) ? $payload['sender'] : [];
		$xeett = (string) ( $relay['rc_agency_id'] ?? $relay['id'] ?? '' );
		$agency_code = (string) ( $relay['rc_agency_code'] ?? '' );
		if ( '' === $xeett || ( 'b2c' === $this->mode && ( '' === $agency_code || empty( $relay['rc_pseudo_rvc'] ) ) ) ) {
			return $this->error( 'rc_relay_data_incomplete', __( 'Le relais sélectionné ne contient pas tous les identifiants Relais Colis requis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$weight = isset( $payload['weight_grams'] ) ? (int) $payload['weight_grams'] : 0;
		$reference = sanitize_text_field( (string) ( $payload['reference'] ?? '' ) );
		if ( $weight <= 0 || '' === $reference || '' === $this->person_name( $recipient ) || empty( $recipient['address'] ) || empty( $recipient['zip_code'] ) || empty( $recipient['city'] ) ) {
			return $this->error( 'rc_parcel_data_incomplete', __( 'La référence, le poids et l’adresse du destinataire sont requis pour créer le colis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}

		$common = [
			'activationKey'       => $this->get_credential( 'wms_relais_colis_activation_key' ),
			'handleNewError'      => true,
			'activityCode'        => '05',
			'agencyCode'          => $agency_code,
			'customerId'          => sanitize_text_field( (string) ( $payload['customer_id'] ?? $reference ) ),
			'customerFullname'    => $this->person_name( $recipient ),
			'customerEmail'       => sanitize_email( (string) ( $recipient['email'] ?? '' ) ),
			'customerPhone'       => sanitize_text_field( (string) ( $recipient['phone'] ?? '' ) ),
			'customerMobile'      => sanitize_text_field( (string) ( $recipient['phone'] ?? '' ) ),
			'deliveryPaymentMethod' => '3',
			'deliveryType'        => '00',
			'language'            => 'FR',
			'orderType'           => '1',
			'orderTypeSub'        => '1',
			'pickingSite'         => '0',
			'productFamily'       => '08',
			'orderReference'      => $reference,
			'sensitiveProduct'    => '0',
			'shippingAddress1'    => sanitize_text_field( (string) $relay['address'] ),
			'shippingAddress2'    => '',
			'shippingPostcode'    => sanitize_text_field( (string) $relay['zip_code'] ),
			'shippingCity'        => sanitize_text_field( (string) $relay['city'] ),
			'shippingCountryCode' => $this->iso_country_code( (string) ( $relay['country'] ?? $recipient['country'] ?? 'FR' ) ),
			'shippmentWeight'     => $weight,
			'weight'              => $weight,
			'xeett'               => $xeett,
		];

		if ( 'c2c' === $this->mode ) {
			if ( empty( $sender['address'] ) || empty( $sender['zip_code'] ) || empty( $sender['city'] ) || empty( $sender['email'] ) ) {
				return $this->error( 'rc_sender_data_incomplete', __( 'Le contrat Relais Colis C2C exige le nom, l’adresse, le code postal, la ville et l’e-mail de l’expéditeur.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			}
			$request = array_merge( $common, [
				'hash_token'         => $this->get_credential( 'wms_relais_colis_hash' ),
				'address1Expediteur' => sanitize_text_field( (string) $sender['address'] ),
				'address2Expediteur' => sanitize_text_field( (string) ( $sender['address2'] ?? '' ) ),
				'emailExpediteur'    => sanitize_email( (string) $sender['email'] ),
				'cityExpediteur'     => sanitize_text_field( (string) $sender['city'] ),
				'nameExpediteur'     => $this->person_name( $sender ),
				'phoneExpediteur'    => sanitize_text_field( (string) ( $sender['phone'] ?? '' ) ),
				'postcodeExpediteur' => sanitize_text_field( (string) $sender['zip_code'] ),
				'activityCode'       => '05',
				'deliveryPaymentMethod' => '3',
				'deliveryType'       => '00',
				'language'           => 'FR',
				'pickingSite'        => '0',
				'productFamily'      => '08',
				'orderType'          => '1',
				'orderTypeSub'       => '1',
				'sensitiveProduct'   => '0',
			] );
		} else {
			$request = array_merge( $common, [ 'pseudoRvc' => sanitize_text_field( (string) $relay['rc_pseudo_rvc'] ) ] );
		}

		if ( null !== $transport ) {
			if ( ! is_callable( $transport ) ) {
				return $this->error( 'rc_invalid_transport', __( 'Le transporteur Relais Colis configuré est invalide.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			}
			try {
				$result = call_user_func( $transport, 'api/package/placeAdvertisement', [ $request ] );
			} catch ( \Throwable $exception ) {
				return $this->error( 'rc_transport_error', __( 'Relais Colis est injoignable. Vérifiez le suivi avant de relancer la création.', 'wc-multishipping' ), [ 'uncertain' => true, 'phase' => 'advertisement' ] );
			}
		} else {
			$result = $this->post_json( 'api/package/placeAdvertisement', [ $request ], 'advertisement' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$entry = $this->announcement_entry( $result );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		if ( is_array( $entry ) ) {
			if ( 1 !== count( $entry ) ) {
				return $this->error( 'rc_invalid_announcement_response', __( 'Relais Colis a renvoyé plusieurs résultats pour un seul colis. Vérifiez le suivi avant toute nouvelle tentative.', 'wc-multishipping' ), [ 'uncertain' => true ] );
			}
			$entry = reset( $entry );
		}
		$entry = trim( (string) $entry );
		if ( '' === $entry || 0 === stripos( $entry, 'error:' ) || ! preg_match( '/^[A-Za-z0-9-]{6,40}$/', $entry ) ) {
			if ( is_string( $entry ) && 0 === stripos( trim( $entry ), 'error:' ) ) {
				if ( false !== stripos( $entry, 'not enough money in balance' ) ) {
					return $this->error( 'rc_insufficient_balance', __( 'Le solde Relais Colis est insuffisant. Vérifiez ou approvisionnez votre solde dans votre espace Relais Colis avant de relancer la génération.', 'wc-multishipping' ), [ 'uncertain' => false, 'reason' => 'insufficient_balance' ] );
				}
				return $this->error( 'rc_announcement_rejected', __( 'Relais Colis a refusé la création du colis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			}
			return $this->error( 'rc_invalid_announcement_response', __( 'La réponse de création Relais Colis est incomplète. Vérifiez le suivi avant de relancer la création.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		return $entry;
	}

	public static function request_return( $payload ) {
		return self::instance()->do_request_return( $payload );
	}

	private function do_request_return( $payload ) {
		$config = $this->get_account_configuration();
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( 'b2c' !== $this->mode ) {
			return $this->error( 'rc_return_unsupported_mode', __( 'La création de retours Relais Colis est disponible uniquement en B2C.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		if ( empty( $config['return_enabled'] ) ) {
			return $this->error( 'rc_return_not_enabled', __( 'Les retours ne sont pas activés sur ce compte Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$version = strtoupper( trim( (string) ( $config['return_version'] ?? '' ) ) );
		if ( ! in_array( $version, [ 'V2', 'V3' ], true ) ) {
			return $this->error( 'rc_return_version_unsupported', __( 'La version du service de retour Relais Colis n’est pas reconnue.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		if ( ! is_array( $payload ) ) {
			return $this->error( 'rc_invalid_return', __( 'Les données du retour Relais Colis sont invalides.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$relay = isset( $payload['relay'] ) && is_array( $payload['relay'] ) ? $payload['relay'] : [];
		$recipient = isset( $payload['recipient'] ) && is_array( $payload['recipient'] ) ? $payload['recipient'] : [];
		$number = (string) ( $relay['rc_agency_id'] ?? $relay['id'] ?? '' );
		$reference = sanitize_text_field( (string) ( $payload['reference'] ?? '' ) );
		$fullname = $this->person_name( $recipient );
		if ( '' === $number || '' === $reference || '' === $fullname || empty( $recipient['address'] ) || empty( $recipient['zip_code'] ) || empty( $recipient['city'] ) ) {
			return $this->error( 'rc_return_data_incomplete', __( 'La référence, le relais et l’adresse du client sont requis pour créer un retour.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$order_id = sanitize_text_field( (string) ( $payload['order_id'] ?? $reference ) );
		$customer_id = sanitize_text_field( (string) ( $payload['customer_id'] ?? $reference ) );
		$request = [
			'activationKey' => $this->get_credential( 'wms_relais_colis_activation_key' ),
			'handleNewError' => true,
			'requests' => [ [
				'orderId'          => $order_id,
				'customerId'       => $customer_id,
				'customerFullname' => $fullname,
				'xeett'            => $number,
				'xeettName'        => $number,
				'customerPhone'    => sanitize_text_field( (string) ( $recipient['phone'] ?? '' ) ),
				'customerMobile'   => sanitize_text_field( (string) ( $recipient['phone'] ?? '' ) ),
				'reference'        => $reference,
				'customerCompany'  => sanitize_text_field( (string) ( $recipient['company'] ?? '' ) ),
				'customerAddress1' => sanitize_text_field( (string) $recipient['address'] ),
				'customerAddress2' => sanitize_text_field( (string) ( $recipient['address2'] ?? '' ) ),
				'customerPostcode' => sanitize_text_field( (string) $recipient['zip_code'] ),
				'customerCity'     => sanitize_text_field( (string) $recipient['city'] ),
				'customerCountry'  => $this->iso_country_code( (string) ( $recipient['country'] ?? 'FR' ) ),
			] ],
		];
		if ( ! empty( $payload['prestations'] ) ) {
			$prestations = is_array( $payload['prestations'] ) ? implode( '-', array_map( 'sanitize_text_field', $payload['prestations'] ) ) : sanitize_text_field( (string) $payload['prestations'] );
			$request['requests'][0]['prestations'] = $prestations;
		}
		$path = 'V3' === $version ? 'api/return/placeReturnV3' : 'api/return/placeReturn';
		$response = $this->post_json( $path, $request, 'return' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			return $this->error( 'rc_xml_unavailable', __( 'Le serveur ne peut pas lire la réponse XML de Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		$xml = @simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		if ( false === $xml || ! isset( $xml->entry ) || count( $xml->entry ) !== 1 ) {
			return $this->error( 'rc_invalid_return_response', __( 'La réponse de retour Relais Colis est incomplète. Vérifiez le suivi avant toute nouvelle tentative.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		$entry = $xml->entry;
		if ( 'Error' === (string) ( $entry->response_status ?? '' ) ) {
			return $this->error( 'rc_return_rejected', __( 'Relais Colis a refusé la création du retour.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$return_number = sanitize_text_field( (string) ( $entry->return_number ?? '' ) );
		$image_url = trim( (string) ( $entry->image_url ?? '' ) );
		if ( '' === $return_number || ! preg_match( '/^[A-Za-z0-9-]{4,60}$/', $return_number ) ) {
			return $this->error( 'rc_invalid_return_response', __( 'La réponse de retour Relais Colis est incomplète. Vérifiez le suivi avant toute nouvelle tentative.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		if ( '' !== $image_url && ! $this->is_valid_return_label_url( $image_url ) ) {
			return $this->error( 'rc_invalid_return_url', __( 'Relais Colis a créé le retour mais renvoyé une adresse d’étiquette non sécurisée.', 'wc-multishipping' ), [ 'uncertain' => true, 'return_number' => $return_number ] );
		}
		return [ 'number' => $return_number, 'url' => $image_url ];
	}

	private function is_valid_return_label_url( $url ) {
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& isset( $parts['scheme'], $parts['host'] )
			&& 'https' === strtolower( $parts['scheme'] )
			&& 'service.relaiscolis.com' === strtolower( $parts['host'] )
			&& empty( $parts['user'] )
			&& empty( $parts['pass'] )
			&& empty( $parts['port'] );
	}

	public static function get_label( $parcel_id, $format = 'A4' ) {
		return self::instance()->load_label( $parcel_id, $format );
	}

	private function load_label( $parcel_id, $format = 'A4' ) {
		$config = $this->get_account_configuration();
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$parcel_id = sanitize_text_field( (string) $parcel_id );
		$format = strtoupper( sanitize_text_field( (string) $format ) );
		if ( '' === $parcel_id || ! in_array( $format, [ 'A4', 'A5', 'A6', 'ZEBRA' ], true ) ) {
			return $this->error( 'rc_invalid_label_request', __( 'La demande d’étiquette Relais Colis est invalide.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$response = $this->post_raw( 'etiquette/generate', [
			'activationKey' => $this->get_credential( 'wms_relais_colis_activation_key' ),
			'format'        => $format,
			'etiquette1'    => $parcel_id,
			'handleNewError' => true,
		], 'label' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$content_type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( false !== strpos( $content_type, 'application/octet-stream' ) && 0 !== strpos( $body, '%PDF-' ) ) {
			$decoded = base64_decode( $body, true );
			if ( false !== $decoded ) {
				$body = $decoded;
			}
		}
		if ( strlen( $body ) > 5242880 || ( false === strpos( $content_type, 'application/pdf' ) && false === strpos( $content_type, 'application/octet-stream' ) ) || 0 !== strpos( $body, '%PDF-' ) ) {
			return $this->error( 'rc_invalid_label_response', __( 'Relais Colis n’a pas renvoyé une étiquette PDF valide.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		return $body;
	}

	public static function get_tracking( $parcel_ids ) {
		return self::instance()->load_tracking( $parcel_ids );
	}

	private function load_tracking( $parcel_ids ) {
		$config = $this->get_account_configuration();
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$ids = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $parcel_ids ) ) ) );
		if ( empty( $ids ) ) {
			return $this->error( 'rc_invalid_tracking_request', __( 'Au moins un numéro de colis Relais Colis est requis.', 'wc-multishipping' ), [ 'uncertain' => false ] );
		}
		$result = $this->post_json( 'api/package/getPackagesStatus', [
			'activationKey' => $this->get_credential( 'wms_relais_colis_activation_key' ),
			'handleNewError' => true,
			'parcelNumbers' => $ids,
		], 'tracking' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$events = $this->parse_tracking_events( $result );
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		$normalized = [];
		foreach ( $events as $event ) {
			$number = (string) ( $event['parcelNumber'] ?? $event['parcel_number'] ?? '' );
			if ( '' === $number || ! in_array( $number, $ids, true ) ) {
				continue;
			}
			$date = sanitize_text_field( (string) ( $event['Date'] ?? '' ) );
			$timestamp = '' !== $date ? strtotime( $date ) : false;
			$step = isset( $event['Etape'] ) && is_numeric( $event['Etape'] ) ? (int) $event['Etape'] : -1;
			if ( isset( $normalized[ $number ] ) ) {
				$previous_timestamp = $normalized[ $number ]['_timestamp'];
				$previous_step = $normalized[ $number ]['_step'];
				if ( false === $timestamp && false !== $previous_timestamp ) {
					continue;
				}
				if ( false !== $timestamp && false !== $previous_timestamp && ( $timestamp < $previous_timestamp || ( $timestamp === $previous_timestamp && $step <= $previous_step ) ) ) {
					continue;
				}
				if ( false === $timestamp && false === $previous_timestamp && $step <= $previous_step ) {
					continue;
				}
			}
			$normalized[ $number ] = [
				'status' => $this->map_status( (string) ( $event['CodeEVT'] ?? '' ), (string) ( $event['CodeJUS'] ?? '' ) ),
				'label'  => sanitize_text_field( (string) ( $event['LibelleDetaille'] ?? $event['Libelle'] ?? '' ) ),
				'date'   => $date,
				'url'    => self::tracking_url( $number ),
				'_timestamp' => $timestamp,
				'_step' => $step,
			];
		}
		foreach ( $normalized as &$tracking_row ) {
			unset( $tracking_row['_timestamp'], $tracking_row['_step'] );
		}
		unset( $tracking_row );
		return $normalized;
	}

	public static function tracking_url( $parcel_id ) {
		return 'https://service.relaiscolis.com/wssuivicoliscritere/PageSuivi.aspx?Ref=' . rawurlencode( (string) $parcel_id );
	}

	private function post_json( $path, $payload, $operation ) {
		return $this->post_raw( $path, wp_json_encode( $payload ), $operation, true );
	}

	private function post_raw( $path, $payload, $operation, $already_encoded = false ) {
		$url = $this->base_url() . ltrim( $path, '/' );
		$max_response_size = 'label' === $operation ? 7340032 : 1048576;
		$response = wp_remote_post( $url, [
			'timeout'             => 20,
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => $max_response_size,
			'headers'             => [ 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json, text/xml, application/pdf, application/octet-stream' ],
			'data_format'         => 'body',
			'body'                => $already_encoded ? $payload : wp_json_encode( $payload ),
		] );
		if ( is_wp_error( $response ) ) {
			$is_creation = in_array( $operation, [ 'advertisement', 'return' ], true );
			$message = $is_creation ? __( 'Relais Colis est injoignable. Vérifiez le suivi avant de relancer la création.', 'wc-multishipping' ) : __( 'Relais Colis est injoignable. Réessayez plus tard.', 'wc-multishipping' );
			return $this->error( 'rc_transport_error', $message, [ 'uncertain' => $is_creation, 'phase' => $operation ] );
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		if ( $http_code < 200 || $http_code >= 300 ) {
			return $this->provider_status_error( $http_code, $operation, true );
		}
		$body = (string) wp_remote_retrieve_body( $response );
		$reported_length = (int) wp_remote_retrieve_header( $response, 'content-length' );
		if ( strlen( $body ) >= $max_response_size || $reported_length > $max_response_size ) {
			return $this->error( 'rc_response_too_large', __( 'La réponse Relais Colis dépasse la taille maximale autorisée.', 'wc-multishipping' ), [ 'uncertain' => in_array( $operation, [ 'advertisement', 'return' ], true ), 'phase' => $operation ] );
		}
		if ( '' === trim( $body ) ) {
			return $this->error( 'rc_empty_response', __( 'Relais Colis a renvoyé une réponse vide.', 'wc-multishipping' ), [ 'uncertain' => in_array( $operation, [ 'advertisement', 'return' ], true ), 'phase' => $operation ] );
		}
		$content_type = strtolower( trim( (string) wp_remote_retrieve_header( $response, 'content-type' ) ) );
		if ( 'label' !== $operation && false !== strpos( $content_type, 'application/json' ) ) {
			$decoded = json_decode( $body, true );
			if ( is_array( $decoded ) && isset( $decoded['title'], $decoded['status'] ) && is_numeric( $decoded['status'] ) ) {
				return $this->provider_status_error( (int) $decoded['status'], $operation, false );
			}
		}
		if ( 'label' === $operation ) {
			if ( false === strpos( $content_type, 'application/pdf' ) && false === strpos( $content_type, 'application/octet-stream' ) ) {
				return $this->error( 'rc_provider_error', __( 'Relais Colis a renvoyé une erreur à la place de l’étiquette.', 'wc-multishipping' ), [ 'uncertain' => false, 'phase' => $operation ] );
			}
		} elseif ( false === strpos( $content_type, 'text/xml' ) && false === strpos( $content_type, 'application/xml' ) ) {
			return $this->error( 'rc_invalid_content_type', __( 'Relais Colis a renvoyé un format de réponse inattendu.', 'wc-multishipping' ), [ 'uncertain' => in_array( $operation, [ 'advertisement', 'return' ], true ), 'phase' => $operation ] );
		}
		return $response;
	}

	private function provider_status_error( $status, $operation, $http_status ) {
		$status = (int) $status;
		$is_write = in_array( $operation, [ 'advertisement', 'return' ], true );
		$uncertain = $is_write && ( 408 === $status || ( $status >= 300 && $status < 400 ) || $status >= 500 );
		$code = 'rc_http_error';
		$message = __( 'Relais Colis a refusé la requête.', 'wc-multishipping' );
		if ( 401 === $status || 403 === $status ) {
			$code = 'rc_auth_error';
			$message = __( 'Les identifiants Relais Colis ont été refusés. Vérifiez la clé et le jeton Hash du contrat.', 'wc-multishipping' );
		} elseif ( 400 === $status || 422 === $status ) {
			$code = 'rc_invalid_provider_request';
			$message = __( 'Relais Colis a refusé les données transmises. Vérifiez les informations du colis et du relais.', 'wc-multishipping' );
		} elseif ( 429 === $status ) {
			$code = 'rc_rate_limited';
			$message = __( 'Relais Colis limite temporairement les requêtes. Réessayez dans quelques instants.', 'wc-multishipping' );
		} elseif ( $status >= 500 || 408 === $status || ( $status >= 300 && $status < 400 ) ) {
			$message = $is_write ? __( 'La création Relais Colis n’a pas pu être confirmée. Vérifiez le suivi avant de réessayer.', 'wc-multishipping' ) : __( 'Relais Colis est temporairement indisponible. Réessayez plus tard.', 'wc-multishipping' );
		}
		$data = [ 'uncertain' => $uncertain, 'phase' => $operation, 'provider_status' => $status ];
		if ( $http_status ) {
			$data['http_status'] = $status;
		}
		return $this->error( $code, $message, $data );
	}

	private function parse_xml_configuration( $response ) {
		$body = is_array( $response ) ? (string) wp_remote_retrieve_body( $response ) : (string) $response;
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			return null;
		}
		$xml = @simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		if ( false === $xml || ! isset( $xml->ens_id ) ) {
			return null;
		}
		$options = [];
		if ( isset( $xml->options->entry ) ) {
			foreach ( $xml->options->entry as $entry ) {
				$options[ (string) $entry->value ] = filter_var( (string) $entry->active, FILTER_VALIDATE_BOOLEAN );
			}
		}
		return [
			'active'                   => filter_var( (string) $xml->active, FILTER_VALIDATE_BOOLEAN ),
			'ens_id'                   => sanitize_text_field( (string) $xml->ens_id ),
			'options'                  => $options,
			'osm_live_mapping_key'     => sanitize_text_field( (string) ( $xml->osm_live_mapping_key ?? '' ) ),
			'osm_live_mapping_ens'     => sanitize_text_field( (string) ( $xml->osm_live_mapping_ens ?? '' ) ),
			'return_version'           => strtoupper( sanitize_text_field( (string) ( $xml->return_version ?? '' ) ) ),
			'return_enabled'           => ! empty( $options['return'] ),
		];
	}

	private function configuration_option_enabled( $configuration, $keys ) {
		if ( ! is_array( $configuration ) ) {
			return false;
		}
		foreach ( $keys as $key ) {
			if ( ! empty( $configuration['options'][ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	private function announcement_entry( $response ) {
		if ( is_array( $response ) && ! isset( $response['body'] ) ) {
			$entry = $response['result']['entry'] ?? $response['entry'] ?? null;
			if ( is_array( $entry ) ) {
				$entries = $entry;
			} elseif ( is_scalar( $entry ) ) {
				$entries = [ (string) $entry ];
			} else {
				$entries = [];
			}
			if ( ! empty( $entries ) ) {
				return 1 === count( $entries ) ? reset( $entries ) : $entries;
			}
			return $this->error( 'rc_invalid_announcement_response', __( 'Relais Colis a renvoyé une réponse de création invalide. Vérifiez le suivi avant de relancer la création.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		if ( is_array( $response ) ) {
			$body = (string) wp_remote_retrieve_body( $response );
			if ( '' === $body && isset( $response['body'] ) ) {
				$body = (string) $response['body'];
			}
		} else {
			$body = (string) $response;
		}
		if ( is_object( $response ) && method_exists( $response, '__toString' ) ) {
			$body = (string) $response;
		}
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			return $this->error( 'rc_xml_unavailable', __( 'Le serveur ne peut pas lire la réponse XML de Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		$xml = @simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		if ( false === $xml || ! isset( $xml->entry ) ) {
			return $this->error( 'rc_invalid_announcement_response', __( 'Relais Colis a renvoyé une réponse de création invalide. Vérifiez le suivi avant de relancer la création.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		$entries = [];
		foreach ( $xml->entry as $entry ) {
			$entries[] = (string) $entry;
		}
		return 1 === count( $entries ) ? $entries[0] : $entries;
	}

	private function parse_tracking_events( $response ) {
		$body = (string) wp_remote_retrieve_body( $response );
		if ( function_exists( 'simplexml_load_string' ) ) {
			$xml = @simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
			if ( false !== $xml ) {
				$events = [];
				$nodes = $xml->xpath( '//entry' );
				foreach ( (array) $nodes as $node ) {
					$event = [];
					foreach ( $node->children() as $key => $value ) {
						$event[ (string) $key ] = (string) $value;
					}
					if ( ! empty( $event ) ) {
						$events[] = $event;
					}
				}
				return $events;
			}
		}
		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) ) {
			return isset( $decoded['events'] ) && is_array( $decoded['events'] ) ? $decoded['events'] : $decoded;
		}
		return $this->error( 'rc_invalid_tracking_response', __( 'Relais Colis a renvoyé une réponse de suivi invalide.', 'wc-multishipping' ), [ 'uncertain' => false ] );
	}

	private function map_status( $event_code, $justification_code ) {
		$event_code = strtoupper( $event_code );
		$justification_code = strtoupper( $justification_code );
		if ( 'APF' === $event_code ) {
			return 'RDF' === $justification_code ? 'returned' : 'announced';
		}
		if ( 'RST' === $event_code ) {
			return 'REC' === $justification_code ? 'available' : 'transit';
		}
		if ( 'DEP' === $event_code && 'REL' === $justification_code ) {
			return 'available';
		}
		if ( 'SOL' === $event_code || ( in_array( $event_code, [ 'REN', 'SOR' ], true ) && 'LIV' === $justification_code ) ) {
			return 'delivered';
		}
		if ( 'REN' === $event_code ) {
			return 'returning';
		}
		if ( 'SOR' === $event_code ) {
			return 'RDF' === $justification_code ? 'returned' : 'exception';
		}
		return 'unknown';
	}

	private function geocode( $postcode, $city, $country ) {
		if ( 'FR' === $country ) {
			$url = add_query_arg( [ 'q' => $postcode . ' ' . $city, 'limit' => 1, 'index' => 'address' ], self::ADDRESS_API_URL );
			$args = [ 'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'headers' => [ 'Accept' => 'application/json' ] ];
		} else {
			$url = add_query_arg( [ 'postalcode' => $postcode, 'city' => $city, 'countrycodes' => strtolower( $country ), 'format' => 'json', 'limit' => 1 ], self::NOMINATIM_URL );
			$args = [ 'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'headers' => [ 'Accept' => 'application/json', 'User-Agent' => 'WCMultiShipping/' . ( defined( 'WMS_VERSION' ) ? WMS_VERSION : 'unknown' ) ] ];
		}
		$response = wp_remote_get( $url, $args );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $this->error( 'rc_geocoding_error', __( 'Impossible de localiser cette adresse pour rechercher un relais Relais Colis.', 'wc-multishipping' ), [ 'uncertain' => true ] );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 'FR' === $country ) {
			$coordinates = $data['features'][0]['geometry']['coordinates'] ?? null;
			if ( ! is_array( $coordinates ) || ! isset( $coordinates[0], $coordinates[1] ) ) {
				return $this->error( 'rc_address_not_found', __( 'Aucune position géographique n’a été trouvée pour cette adresse.', 'wc-multishipping' ), [ 'uncertain' => false ] );
			}
			return [ 'longitude' => (float) $coordinates[0], 'latitude' => (float) $coordinates[1] ];
		}
		if ( isset( $data[0]['lat'], $data[0]['lon'] ) && is_numeric( $data[0]['lat'] ) && is_numeric( $data[0]['lon'] ) ) {
			return [ 'latitude' => (float) $data[0]['lat'], 'longitude' => (float) $data[0]['lon'] ];
		}
		return $this->error( 'rc_address_not_found', __( 'Aucune position géographique n’a été trouvée pour cette adresse.', 'wc-multishipping' ), [ 'uncertain' => false ] );
	}

	private function person_name( $person ) {
		$name = trim( (string) ( $person['name'] ?? '' ) );
		if ( '' === $name ) {
			$name = trim( (string) ( $person['first_name'] ?? '' ) . ' ' . (string) ( $person['last_name'] ?? '' ) );
		}
		return sanitize_text_field( $name );
	}

	private function get_credential( $key ) {
		return trim( (string) ( $this->connection_overrides[ $key ] ?? get_option( $key, '' ) ) );
	}

	private function base_url() {
		return 'yes' === get_option( 'wms_relais_colis_test_mode', 'no' ) ? self::TEST_URL : self::LIVE_URL;
	}

	private function rc_country_code( $country ) {
		$country = strtoupper( (string) $country );
		$map = [ 'FR' => 'FRA', 'BE' => 'BEL', 'MC' => 'MCO' ];
		return $map[ $country ] ?? $country;
	}

	private function iso_country_code( $country ) {
		$country = strtoupper( (string) $country );
		$map = [ 'FRA' => 'FR', 'BEL' => 'BE', 'MCO' => 'MC' ];
		return $map[ $country ] ?? $country;
	}

	private function error( $code, $message, $data = [] ) {
		return new \WP_Error( $code, $message, $data );
	}
}
