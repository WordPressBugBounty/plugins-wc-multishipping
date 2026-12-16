<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

class mondial_relay_free_v2_adapter extends mondial_relay_v2_adapter {
	private $proxy_adapter;

	public function __construct( $proxy_adapter = null ) {
		$this->proxy_adapter = $proxy_adapter ?: new mondial_relay_free_trial_adapter();
	}

	public function register_parcels( $params, $context = [] ) {
		if ( ! empty( $context['is_return_order'] ) ) {
			return parent::register_parcels( $params, $context );
		}
		try {
			$request = $this->build_request( $params );
		} catch ( \InvalidArgumentException $exception ) {
			return (object) [ 'STAT' => 'WMS_V2', 'error_message' => $exception->getMessage(), 'wms_trial_outcome' => 'not_dispatched' ];
		}
		$environment = in_array( $context['environment'] ?? null, [ 'sandbox', 'production' ], true ) ? $context['environment']
			: ( 'sandbox' === get_option( 'wms_mondial_relay_v2_environment', 'production' ) ? 'sandbox' : 'production' );

		$result = $this->proxy_adapter->register_parcels( [ 'api' => 'v2', 'environment' => $environment, 'request' => $request ], $context );
		if ( ! is_object( $result ) || 'v2' !== ( $result->wms_api_version ?? '' ) ) {
			return $result;
		}
		if ( '0' !== (string) ( $result->STAT ?? '' ) ) {
			return (object) [
				'STAT' => 'WMS_V2',
				'error_message' => sprintf( __( 'Mondial Relay API V2 rejected the shipment (code %s). Check the account, delivery service and shipment details.', 'wc-multishipping' ), sanitize_text_field( (string) ( $result->STAT ?? '' ) ) ),
				'wms_trial_outcome' => 'provider_rejected',
			];
		}
		if ( $environment !== ( $result->wms_v2_environment ?? '' ) ) {
			$result->wms_v2_environment = $environment;
			$result->wms_v2_review_required = true;
		}
		return $result;
	}
}
