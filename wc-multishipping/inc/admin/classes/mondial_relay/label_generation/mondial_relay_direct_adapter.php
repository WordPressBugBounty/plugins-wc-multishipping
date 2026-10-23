<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

use SoapClient;

class mondial_relay_direct_adapter implements mondial_relay_label_generator_interface {
	const API_URL = 'https://api.mondialrelay.com/Web_Services.asmx?wsdl';

	public function is_available() {
		return class_exists( SoapClient::class );
	}

	public function register_parcels( $params, $context = [] ) {
		try {
			$client = $this->create_client();
			$result = $client->WSI2_CreationEtiquette( $params );
		} catch ( \Throwable $exception ) {
			wms_logger( sprintf( __( 'Mondial Relay label generation failed: %s', 'wc-multishipping' ), $exception->getMessage() ) );

			return $this->ambiguous_error( __( 'Unable to connect to Mondial Relay. Please try again.', 'wc-multishipping' ) );
		}

		if ( ! is_object( $result ) || ! isset( $result->WSI2_CreationEtiquetteResult ) || ! is_object( $result->WSI2_CreationEtiquetteResult ) ) {
			return $this->ambiguous_error( __( 'Mondial Relay did not return a valid response. Please try again.', 'wc-multishipping' ) );
		}

		$api_result = $result->WSI2_CreationEtiquetteResult;
		if ( ! isset( $api_result->STAT ) ) {
			return $this->ambiguous_error( __( 'Mondial Relay did not return a valid response. Please try again.', 'wc-multishipping' ) );
		}

		if ( '0' !== (string) $api_result->STAT ) {
			$api_result->wms_trial_outcome = 'provider_rejected';
			wms_logger(
				sprintf(
					__( 'Order %s : Parcel not generated. %s', 'wc-multishipping' ),
					isset( $params['NDossier'] ) ? $params['NDossier'] : '',
					print_r( $api_result, true )
				)
			);
		}
		else {
			$api_result->wms_trial_outcome = 'success';
		}

		return $api_result;
	}

	protected function create_client() {
		return new SoapClient( self::API_URL, [ 'trace' => true ] );
	}

	private function ambiguous_error( $message ) {
		$error = new \stdClass();
		$error->STAT = '999';
		$error->error_message = $message;
		$error->wms_trial_outcome = 'ambiguous';
		return $error;
	}
}
