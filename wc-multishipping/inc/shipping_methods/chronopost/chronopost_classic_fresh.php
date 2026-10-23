<?php


namespace WCMultiShipping\inc\shipping_methods\chronopost;

require_once __DIR__ . DS . 'chronopost_abstract_shipping.php';

class chronopost_classic_fresh extends chronopost_abstract_shipping {

	const ID = 'chronopost_classic_fresh';

	public function __construct( $instance_id = 0 ) {
		$this->id = self::ID;

		$this->method_title = __( 'Chronopost Classic Fresh', 'wc-multishipping' );

		$this->method_description = __( 'Temperature-controlled delivery to Belgium, Luxembourg and Spain', 'wc-multishipping' );

		$this->product_code = '4X';

		$this->return_product_code = '4T';

		parent::__construct( $instance_id );
	}
}
