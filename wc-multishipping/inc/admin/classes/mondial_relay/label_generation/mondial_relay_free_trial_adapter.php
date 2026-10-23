<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

use WCMultiShipping\inc\admin\classes\free_label_generation\wms_free_label_proxy_client;

class mondial_relay_free_trial_adapter implements mondial_relay_label_generator_interface {
	private $proxy_client;

	public function __construct( $proxy_client = null ) {
		$this->proxy_client = $proxy_client ?: new wms_free_label_proxy_client();
	}

	public function register_parcels( $params, $context = [] ) {
		$result = $this->proxy_client->create_label(
			'mondial_relay',
			$params,
			\WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::get_label_format()
		);
		if ( is_wp_error( $result ) ) {
			if ( 'wms_free_label_carrier_error' === $result->get_error_code() ) {
				return $this->ambiguous_error( $result->get_error_message() );
			}

			return $this->error( $result->get_error_message(), $result->get_error_code() );
		}

		return $result;
	}

	private function error( $message, $code = 'wms_free_label_proxy_error' ) {
		$error = new \stdClass();
		$error->STAT = 'WMS_TRIAL';
		$error->error_message = $message;
		$error->wms_error_code = $code;
		return $error;
	}

	private function ambiguous_error( $message ) {
		$error = new \stdClass();
		$error->STAT = '999';
		$error->error_message = $message;
		$error->wms_trial_outcome = 'ambiguous';
		return $error;
	}
}
