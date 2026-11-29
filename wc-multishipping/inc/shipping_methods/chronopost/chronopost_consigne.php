<?php


namespace WCMultiShipping\inc\shipping_methods\chronopost;

require_once __DIR__ . DS . 'chronopost_abstract_shipping.php';

class chronopost_consigne extends chronopost_abstract_shipping {

	const ID = 'chronopost_consigne';

	public function __construct( $instance_id = 0 ) {
		$this->id = self::ID;

		$this->method_title = __( 'Chronopost - Consigne', 'wc-multishipping' );

		$this->method_description = 'Livraison en consigne automatique Pickup avec Chrono Relais. Choisissez votre consigne lors de la commande.';

		$this->product_code = '86';

		$this->return_product_code = '01';

		parent::__construct( $instance_id );
	}

	public function is_available( $package ) {
		if ( WC()->cart && count( WC()->cart->get_shipping_packages() ) > 1 ) {
			return false;
		}
		return parent::is_available( $package );
	}

}
