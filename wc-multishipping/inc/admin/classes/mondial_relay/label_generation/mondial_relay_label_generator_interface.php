<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

interface mondial_relay_label_generator_interface {
	public function register_parcels( $params, $context = [] );
}
