<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

class mondial_relay_label_generator_factory {
	public static function create() {
		$use_v2 = \WCMultiShipping\inc\admin\classes\mondial_relay\mondial_relay_api_helper::use_v2_for_labels();

		if ( $use_v2 ) {
			return new mondial_relay_free_v2_adapter();
		}
		return new mondial_relay_free_trial_adapter();
	}
}
