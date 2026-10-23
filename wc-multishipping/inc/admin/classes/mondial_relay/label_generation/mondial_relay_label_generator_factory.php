<?php

namespace WCMultiShipping\inc\admin\classes\mondial_relay\label_generation;

class mondial_relay_label_generator_factory {
	public static function create() {

		return new mondial_relay_free_trial_adapter();
	}
}
