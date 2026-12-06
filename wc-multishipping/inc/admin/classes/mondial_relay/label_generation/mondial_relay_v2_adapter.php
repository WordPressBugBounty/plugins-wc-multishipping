<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

use WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper;

class mondial_relay_v2_adapter implements mondial_relay_label_generator_interface {
	const PRODUCTION_URL = 'https://connect-api.mondialrelay.com/api/shipment';
	const SANDBOX_URL = 'https://connect-api-sandbox.mondialrelay.com/api/shipment';

	public function register_parcels( $params, $context = [] ) {
		if ( ! empty( $context['is_return_order'] ) ) {
			return $this->error( __( 'Mondial Relay API V2 returns are not supported yet. No request was sent.', 'wc-multishipping' ), 'not_dispatched' );
		}
		try {
			$request = $this->build_request( $params );
		} catch ( \InvalidArgumentException $exception ) {
			return $this->error( $exception->getMessage(), 'not_dispatched' );
		}

		$environment = in_array( $context['environment'] ?? null, [ 'sandbox', 'production' ], true ) ? $context['environment']
			: ( 'sandbox' === get_option( 'wms_mondial_relay_v2_environment', 'production' ) ? 'sandbox' : 'production' );
		$url = 'sandbox' === $environment ? self::SANDBOX_URL : self::PRODUCTION_URL;
		$response = $this->post( $url, $request );
		if ( is_wp_error( $response ) ) {
			return $this->uncertain_response();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return $this->uncertain_response();
		}
		return $this->parse_response( wp_remote_retrieve_body( $response ), $environment );
	}

	public function verify_credentials( array $credentials, $environment = 'production' ) {
		$login = is_string( $credentials['login'] ?? null ) ? trim( $credentials['login'] ) : '';
		$password = is_string( $credentials['password'] ?? null ) ? $credentials['password'] : '';
		$customer_id = is_string( $credentials['customer_id'] ?? null ) ? trim( $credentials['customer_id'] ) : '';
		if ( '' === $login || '' === $password || ! preg_match( '/^[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*$/uD', $login . $password ) || ! preg_match( '/^[0-9A-Z]{2}[0-9A-Z ]{0,6}$/D', $customer_id ) ) {
			return $this->credential_result( 'incomplete' );
		}
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			return $this->credential_result( 'unavailable' );
		}
		$xml = new \SimpleXMLElement( '<?xml version="1.0" encoding="utf-8"?><ShipmentCreationRequest xmlns="http://www.example.org/Request" />' );
		$context = $xml->addChild( 'Context' );
		foreach ( [ 'Login' => $login, 'Password' => $password, 'CustomerId' => $customer_id, 'Culture' => 'fr-FR', 'VersionAPI' => '1.0' ] as $name => $value ) {
			$this->text( $context, $name, $value );
		}
		$output = $xml->addChild( 'OutputOptions' );
		$this->text( $output, 'OutputFormat', '10x15' );
		$this->text( $output, 'OutputType', 'PdfUrl' );
		$xml->addChild( 'ShipmentsList' );
		$request = $xml->asXML();
		$expected_metadata = [
			'Context' => [ 'Login' => $login, 'Password' => $password, 'CustomerId' => $customer_id, 'Culture' => 'fr-FR', 'VersionAPI' => '1.0' ],
			'OutputOptions' => [ 'OutputFormat' => '10x15', 'OutputType' => 'PdfUrl' ],
		];
		$is_sandbox = 'sandbox' === $environment;
		$selected_url = $is_sandbox ? self::SANDBOX_URL : self::PRODUCTION_URL;
		$selected = $this->credential_probe( $selected_url, $request, $expected_metadata );
		if ( 'recognised' === $selected ) {
			return $this->credential_result( $is_sandbox ? 'test' : 'production' );
		}
		if ( 'rejected' !== $selected ) {
			return $this->credential_result( 'unavailable' );
		}
		$alternate = $this->credential_probe( $is_sandbox ? self::PRODUCTION_URL : self::SANDBOX_URL, $request, $expected_metadata );
		return $this->credential_result( 'recognised' === $alternate ? ( $is_sandbox ? 'production' : 'test' ) : ( 'rejected' === $alternate ? 'invalid' : 'unavailable' ) );
	}

	private function credential_result( $state ) {
		$messages = [
			'production' => __( 'Production access recognised. No shipment was created. Delivery services and label creation still depend on your Mondial Relay contract.', 'wc-multishipping' ),
			'test' => __( 'Sandbox access recognised. No shipment was created. Test labels can be created when Sandbox is selected.', 'wc-multishipping' ),
			'invalid' => __( 'Mondial Relay rejected these credentials. Check the customer ID, login and password. No shipment was created.', 'wc-multishipping' ),
			'incomplete' => __( 'Enter a valid Mondial Relay API V2 customer ID, login and password before checking access.', 'wc-multishipping' ),
			'unavailable' => __( 'Unable to verify Mondial Relay access right now. Try again later. No shipment was created.', 'wc-multishipping' ),
		];
		return [ 'state' => $state, 'message' => $messages[ $state ] ];
	}

	private function credential_probe( $url, $request, array $expected_metadata ) {
		$response = $this->post( $url, $request );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 'unavailable';
		}
		$xml = $this->response_xml( wp_remote_retrieve_body( $response ) );
		if ( false === $xml || 1 !== count( $xml->xpath( '/*[namespace-uri()="" or namespace-uri()="http://www.example.org/Response"]' ) ) ||
			$xml->xpath( '//*[namespace-uri()!=namespace-uri(/*)]' ) ) {
			return 'unavailable';
		}
		if ( $xml->xpath( './@*' ) || $xml->xpath( './*[local-name()!="ShipmentsList" and local-name()!="StatusList" and local-name()!="Context" and local-name()!="OutputOptions"]' ) ||
			$xml->xpath( './*[local-name()="ShipmentsList"]/* | ./*/@* | ./*[local-name()="ShipmentsList"]/text()[normalize-space(.)!=""]' ) ||
			1 !== count( $xml->xpath( './*[local-name()="StatusList"]' ) ) ||
			count( $xml->xpath( './*[local-name()="ShipmentsList"]' ) ) > 1 ) {
			return 'unavailable';
		}
		foreach ( $expected_metadata as $block_name => $fields ) {
			$blocks = $xml->xpath( './*[local-name()="' . $block_name . '"]' );
			if ( count( $blocks ) > 1 ) {
				return 'unavailable';
			}
			if ( ! $blocks ) {
				continue;
			}
			if ( count( $blocks[0]->xpath( './*' ) ) !== count( $fields ) ) {
				return 'unavailable';
			}
			foreach ( $fields as $name => $expected ) {
				$values = $blocks[0]->xpath( './*[local-name()="' . $name . '"]' );
				if ( 1 !== count( $values ) || $values[0]->xpath( './* | ./@*' ) || $expected !== (string) $values[0] ) {
					return 'unavailable';
				}
			}
		}
		$statuses = $xml->xpath( './*[local-name()="StatusList"]/*' );
		$codes = [];
		foreach ( $statuses as $status ) {
			if ( ! $this->is_well_formed_status( $status ) ) {
				return 'unavailable';
			}
			$code = $this->status_value( $status, 'Code' );
			$level = strtolower( $this->status_value( $status, 'Level' ) );
			if ( ! in_array( $code, [ '0', '10001', '10005', '10011' ], true ) ||
				( '0' === $code ? '' !== $level : ! in_array( $level, '10011' === $code ? [ '', 'error', 'critical error', 'warning' ] : [ '', 'error', 'critical error' ], true ) ) ||
				( self::PRODUCTION_URL === $url && preg_match( '/\bsandbox\b/i', $this->status_value( $status, 'Message' ) ) ) ) {
				return 'unavailable';
			}
			$codes[] = $code;
		}
		$codes = array_unique( array_diff( $codes, [ '0' ] ) );
		if ( [ '10011' ] === array_values( $codes ) ) {
			return 'recognised';
		}
		return 1 === count( $codes ) && in_array( reset( $codes ), [ '10001', '10005' ], true ) ? 'rejected' : 'unavailable';
	}

	protected function post( $url, $body ) {
		return wp_remote_post( $url, [
			'headers' => [ 'Accept' => 'application/xml', 'Content-Type' => 'text/xml; charset=utf-8' ],
			'body' => $body,
			'timeout' => 45,
			'redirection' => 0,
			'sslverify' => true,
		] );
	}

	public function build_request( array $params ) {
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			throw new \InvalidArgumentException( __( 'The PHP SimpleXML extension is required for Mondial Relay API V2.', 'wc-multishipping' ) );
		}
		$login = (string) get_option( 'wms_mondial_relay_v2_login', '' );
		$password = (string) get_option( 'wms_mondial_relay_v2_password', '' );
		$customer_id = (string) get_option( 'wms_mondial_relay_v2_customer_id', '' );
		if ( '' === trim( $login ) || '' === $password || ! preg_match( '/^[0-9A-Z]{2}[0-9A-Z ]{0,6}$/D', $customer_id ) ) {
			throw new \InvalidArgumentException( __( 'Complete the Mondial Relay API V2 login, password and customer ID in the carrier settings.', 'wc-multishipping' ) );
		}
		if ( 1 !== (int) ( $params['NbColis'] ?? 0 ) || '1' !== (string) ( $params['NbColis'] ?? '' ) ) {
			throw new \InvalidArgumentException( __( 'Mondial Relay API V2 currently supports one parcel per shipment in WcMultiShipping.', 'wc-multishipping' ) );
		}
		$mode = $params['ModeLiv'] ?? '';
		if ( ! in_array( $mode, [ '24R', 'HOM', 'HOC', 'LD1', 'LDS' ], true ) || 'CCC' !== ( $params['ModeCol'] ?? '' ) ) {
			throw new \InvalidArgumentException( __( 'This delivery or collection mode is not supported by the Mondial Relay API V2 integration.', 'wc-multishipping' ) );
		}
		$location = '';
		if ( '24R' === $mode ) {
			$country = $params['LIV_Rel_Pays'] ?? '';
			$pickup = $params['LIV_Rel'] ?? '';
			if ( ! preg_match( '/^[A-Z]{2}$/D', $country ) || ! preg_match( '/^[0-9]{6}$/D', (string) $pickup ) ) {
				throw new \InvalidArgumentException( __( 'Select a valid Mondial Relay pickup point or locker before creating the label.', 'wc-multishipping' ) );
			}
			$location = $country . '-' . $pickup;
		}
		$weight = $params['Poids'] ?? '';
		if ( ! preg_match( '/^[0-9]{2,7}$/D', (string) $weight ) || (int) $weight < 15 ) {
			throw new \InvalidArgumentException( __( 'Mondial Relay requires a valid parcel weight in whole grams.', 'wc-multishipping' ) );
		}
		$dimensions = $this->parcel_dimensions( $params['_wms_v2_dimensions_cm'] ?? [], $mode );

		$xml = new \SimpleXMLElement( '<?xml version="1.0" encoding="utf-8"?><ShipmentCreationRequest xmlns="http://www.example.org/Request" />' );
		$context = $xml->addChild( 'Context' );
		foreach ( [ 'Login' => $login, 'Password' => $password, 'CustomerId' => $customer_id, 'Culture' => 'fr-FR', 'VersionAPI' => '1.0' ] as $name => $value ) {
			$this->text( $context, $name, $value );
		}
		$output = $xml->addChild( 'OutputOptions' );
		$this->text( $output, 'OutputFormat', mondial_relay_api_helper::get_label_format() );
		$this->text( $output, 'OutputType', 'PdfUrl' );
		$shipment = $xml->addChild( 'ShipmentsList' )->addChild( 'Shipment' );
		foreach ( [ 'OrderNo' => 'NDossier', 'CustomerNo' => 'NClient' ] as $name => $key ) {
			$value = (string) ( $params[ $key ] ?? '' );
			if ( ! preg_match( 'OrderNo' === $name ? '/^[0-9A-Z_ -]{0,15}$/D' : '/^[0-9A-Z]{0,9}$/D', $value ) ) {
				throw new \InvalidArgumentException( __( 'The order or customer reference is invalid for Mondial Relay API V2.', 'wc-multishipping' ) );
			}
			$this->text( $shipment, $name, $value );
		}
		$this->text( $shipment, 'ParcelCount', '1' );
		$delivery = $shipment->addChild( 'DeliveryMode' );
		$delivery->addAttribute( 'Mode', $mode );
		$delivery->addAttribute( 'Location', $location );
		$collection = $shipment->addChild( 'CollectionMode' );
		$collection->addAttribute( 'Mode', 'CCC' );
		$collection->addAttribute( 'Location', '' );
		$parcel = $shipment->addChild( 'Parcels' )->addChild( 'Parcel' );
		$parcel_weight = $parcel->addChild( 'Weight' );
		$parcel_weight->addAttribute( 'Value', (string) $weight );
		$parcel_weight->addAttribute( 'Unit', 'gr' );
		foreach ( $dimensions as $name => $value ) {
			$dimension = $parcel->addChild( $name );
			$dimension->addAttribute( 'Value', $value );
			$dimension->addAttribute( 'Unit', 'cm' );
		}
		$this->text( $shipment, 'DeliveryInstruction', '' );
		$this->address( $shipment->addChild( 'Sender' )->addChild( 'Address' ), $params, 'Expe' );
		$this->address( $shipment->addChild( 'Recipient' )->addChild( 'Address' ), $params, 'Dest' );
		$insurance = (string) ( $params['Assurance'] ?? '' );
		if ( '' !== $insurance && '0' !== $insurance ) {
			if ( ! preg_match( '/^[1-9]$/D', $insurance ) ) {
				throw new \InvalidArgumentException( __( 'The insurance option is invalid for Mondial Relay API V2.', 'wc-multishipping' ) );
			}
			$option = $shipment->addChild( 'Options' )->addChild( 'Option' );
			$option->addAttribute( 'Key', 'ASS' );
			$option->addAttribute( 'Value', $insurance );
		}
		return $xml->asXML();
	}

	private function parcel_dimensions( $dimensions, $mode ) {
		$message = __( 'Enter a positive length, width and height for the parcel before creating a Mondial Relay API V2 label.', 'wc-multishipping' );
		if ( ! is_array( $dimensions ) ) {
			throw new \InvalidArgumentException( $message );
		}
		$fields = [ 'Length' => 'length', 'Width' => 'width', 'Depth' => 'height' ];
		$has_dimensions = false;
		foreach ( $fields as $key ) {
			$has_dimensions = $has_dimensions || ! in_array( $dimensions[ $key ] ?? null, [ null, '', 0, '0', 0.0 ], true );
		}
		if ( ! $has_dimensions && ! in_array( $mode, [ 'HOM', 'HOC' ], true ) ) {
			return [];
		}
		$result = [];
		foreach ( $fields as $name => $key ) {
			$value = $dimensions[ $key ] ?? null;
			if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value <= 0 || ceil( (float) $value ) > 9999999999 ) {
				throw new \InvalidArgumentException( $message );
			}
			$result[ $name ] = number_format( max( 1, ceil( round( (float) $value, 6 ) ) ), 0, '.', '' );
		}
		return $result;
	}

	private function address( $xml, $params, $prefix ) {
		foreach ( [ 'Title', 'Firstname', 'Lastname' ] as $name ) {
			$this->text( $xml, $name, '' );
		}
		$fields = [ 'Streetname' => [ 'Ad3', 30 ], 'CountryCode' => [ 'Pays', 2 ], 'PostCode' => [ 'CP', 10 ], 'City' => [ 'Ville', 30 ], 'AddressAdd1' => [ 'Ad1', 30 ], 'AddressAdd2' => [ 'Ad2', 30 ], 'AddressAdd3' => [ 'Ad4', 30 ], 'PhoneNo' => [ 'Tel1', 20 ], 'MobileNo' => [ 'Tel2', 20 ], 'Email' => [ 'Mail', 70 ] ];
		foreach ( $fields as $name => $definition ) {
			[ $key, $limit ] = $definition;
			$value = (string) ( $params[ $prefix . '_' . $key ] ?? '' );
			if ( mb_strlen( $value, 'UTF-8' ) > $limit || ( in_array( $name, [ 'Streetname', 'CountryCode', 'PostCode', 'City', 'AddressAdd1' ], true ) && '' === trim( $value ) ) ) {
				throw new \InvalidArgumentException( __( 'Check the sender and recipient addresses for API V2: name, street and city must contain no more than 30 characters; country and postcode are required.', 'wc-multishipping' ) );
			}
			$this->text( $xml, $name, $value );
		}
	}

	private function text( $xml, $name, $value ) {
		$xml->addChild( $name, htmlspecialchars( (string) $value, ENT_XML1 | ENT_COMPAT, 'UTF-8' ) );
	}

	private function response_xml( $body ) {
		if ( ! is_string( $body ) || '' === $body || false !== strpos( $body, "\0" ) || preg_match( '/<!DOCTYPE|<!ENTITY/i', $body ) ) {
			return false;
		}
		$previous = libxml_use_internal_errors( true );
		try {
			$xml = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
		if ( false === $xml || 'ShipmentCreationResponse' !== $xml->getName() ) {
			return false;
		}
		return $xml;
	}

	public function parse_response( $body, $environment = null ) {
		$xml = $this->response_xml( $body );
		if ( false === $xml ) {
			return $this->uncertain_response();
		}
		$shipments = $xml->xpath( '/*[local-name()="ShipmentCreationResponse"]/*[local-name()="ShipmentsList"]/*[local-name()="Shipment"]' );
		$has_reference = 1 === count( $shipments ) && preg_match( '/^[0-9]{1,20}$/D', (string) $shipments[0]['ShipmentNumber'] ) && (int) (string) $shipments[0]['ShipmentNumber'] > 0;
		$error = '';
		$warnings = [];
		$requires_review = false;
		$is_sandbox = 'sandbox' === ( null === $environment ? get_option( 'wms_mondial_relay_v2_environment', 'production' ) : $environment );
		foreach ( $xml->xpath( '//*[local-name()="ModeSandbox"] | //@*[local-name()="ModeSandbox"]' ) as $sandbox_mode ) {
			$requires_review = $requires_review || ( ! $is_sandbox && in_array( strtolower( trim( (string) $sandbox_mode ) ), [ 'true', '1' ], true ) );
		}
		$statuses = $xml->xpath( '//*[local-name()="StatusList"]/*' );
		foreach ( $statuses as $status ) {
			if ( ! $this->is_well_formed_status( $status ) ) {
				$requires_review = true;
				continue;
			}
			$code = $this->status_value( $status, 'Code' );
			$level = strtolower( $this->status_value( $status, 'Level' ) );
			$requires_review = $requires_review || ( ! $is_sandbox && (bool) preg_match( '/\bsandbox\b/i', $this->status_value( $status, 'Message' ) ) );
			if ( '0' === $code && '' === $level ) {
				continue;
			}
			if ( ! preg_match( '/^[0-9]{1,5}$/D', $code ) || (int) $code < 1 || ! in_array( $level, [ 'error', 'critical error', 'warning' ], true ) ) {
				$requires_review = true;
				continue;
			}
			if ( 'warning' === $level ) {
				$warnings[] = $code;
				$requires_review = $requires_review || '10025' === $code;
			} else {
				$error = sprintf( __( 'Mondial Relay API V2 rejected the shipment (code %s). Check the account, delivery service and shipment details.', 'wc-multishipping' ), $code );
				$requires_review = $requires_review || ! $status->xpath( '../parent::*[local-name()="ShipmentCreationResponse" and not(parent::*)]' );
			}
		}
		if ( ! $has_reference ) {
			$shipment_numbers = $xml->xpath( '//@*[local-name()="ShipmentNumber"][normalize-space(.)!=""] | //*[local-name()="ShipmentNumber"][normalize-space(.)!=""]' );
			return ! $requires_review && ! $shipment_numbers && '' !== $error
				? $this->error( $error, 'provider_rejected' )
				: $this->uncertain_response();
		}
		if ( $requires_review || '' !== $error ) {
			return (object) [ 'STAT' => '0', 'ExpeditionNum' => (string) $shipments[0]['ShipmentNumber'], 'URL_Etiquette' => '', 'wms_api_version' => 'v2', 'wms_v2_environment' => $is_sandbox ? 'sandbox' : 'production', 'wms_v2_review_required' => true, 'wms_v2_warning_codes' => $warnings ];
		}
		$outputs = $shipments[0]->xpath( './*[local-name()="LabelList"]/*[local-name()="Label"]/*[local-name()="Output"]' );
		$url = 1 === count( $outputs ) ? self::normalise_label_url( (string) $outputs[0] ) : '';
		return (object) [
			'STAT' => '0',
			'ExpeditionNum' => (string) $shipments[0]['ShipmentNumber'],
			'URL_Etiquette' => $url,
			'wms_api_version' => 'v2',
			'wms_v2_environment' => $is_sandbox ? 'sandbox' : 'production',
			'wms_trial_outcome' => 'success',
			'wms_v2_warning_codes' => $warnings,
			'wms_v2_review_required' => '' === $url,
		];
	}

	private function is_well_formed_status( $status ) {
		return 'Status' === $status->getName()
			&& ! $status->xpath( './*[local-name()!="Code" and local-name()!="Level" and local-name()!="Message"] | ./*/* | ./@*[local-name()!="Code" and local-name()!="Level" and local-name()!="Message"]' )
			&& 1 === count( $status->xpath( './*[local-name()="Code"] | ./@*[local-name()="Code"]' ) )
			&& count( $status->xpath( './*[local-name()="Level"] | ./@*[local-name()="Level"]' ) ) <= 1
			&& count( $status->xpath( './*[local-name()="Message"] | ./@*[local-name()="Message"]' ) ) <= 1;
	}

	private function status_value( $status, $name ) {
		foreach ( $status->attributes() as $key => $value ) {
			if ( 0 === strcasecmp( $name, $key ) ) {
				return trim( (string) $value );
			}
		}
		foreach ( $status->xpath( './*' ) as $child ) {
			if ( 0 === strcasecmp( $name, $child->getName() ) ) {
				return trim( (string) $child );
			}
		}
		return '';
	}

	private function error( $message, $outcome ) {
		return (object) [ 'STAT' => 'WMS_V2', 'error_message' => $message, 'wms_trial_outcome' => $outcome ];
	}

	private function uncertain_response() {
		return $this->error( __( 'Unable to confirm whether Mondial Relay API V2 created the shipment. Check Mondial Relay Connect before trying again to avoid a duplicate shipment.', 'wc-multishipping' ), 'ambiguous' );
	}

	private static function normalise_label_url( $url ) {
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), [ 'http', 'https' ], true ) ) {
			return '';
		}
		if ( ! preg_match( '/(?:^|\.)mondialrelay\.(?:com|fr)$/D', strtolower( $parts['host'] ) ) ) {
			return '';
		}
		return preg_replace( '/^http:/i', 'https:', $url );
	}

	public static function download_label( $url ) {
		$url = self::normalise_label_url( $url );
		if ( '' === $url ) {
			wms_enqueue_message( __( 'The API V2 shipment exists but its label URL is missing or invalid. Retrieve the label in Mondial Relay Connect; do not create the shipment again.', 'wc-multishipping' ), 'error' );
			return false;
		}
		$response = wp_safe_remote_get( $url, [ 'timeout' => 30, 'redirection' => 0, 'sslverify' => true ] );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}
		$pdf = wp_remote_retrieve_body( $response );
		return is_string( $pdf ) && 0 === strncmp( $pdf, '%PDF-', 5 ) ? $pdf : false;
	}
}
