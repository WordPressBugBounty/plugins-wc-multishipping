<?php

namespace WCMultiShipping\inc\admin\classes\chronopost;

class chronopost_checkout_telemetry {
	const SEEN_PREFIX = 'wms_cpms_';
	const DONE_PREFIX = 'wms_cpmd_';
	const ORDER_PREFIX = 'wms_cpmo_';
	const CAP_SUFFIX = '_cap';
	const MAX_CLAIMS_PER_DAY = 20000;
	const MAX_UNSENT_AGE_DAYS = 7;
	const EXPIRED_PREFIX = 'wms_cpmx_';
	const MAX_EXPIRED_MARKER_AGE_DAYS = 390;
	const ORDER_CLEANUP_BATCH = 200;
	const ORDER_PROOF_RETENTION_DAYS = 30;
	const ORDER_CURSOR_PREFIX = 'wms_cpmk_';
	const CLEANUP_CURSOR_OPTION = 'wms_cpm_cleanup_cursor';
	const FLUSH_LOCK = 'wms_cpm_flush';
	const MAX_STORED_ROWS = 60000;
	const STORED_CHECK_EVERY = 1000;
	const FULL_OPTION = 'wms_cpm_storage_full';
	const CLEANUP_HOOK = 'wms_chronopost_checkout_cleanup';
	const CLEANUP_BATCH = 5000;
	const CLEANUP_BATCHES_PER_RUN = 20;
	const MAX_DAYS_PER_FLUSH = 3;
	const MAX_DAYS_EXAMINED = 10;
	const MAX_CLOSED_DAYS_PER_FLUSH = 50;
	const INLINE_CLEANUP_BUDGET = 5000;
	const ORDER_META = '_wms_chronopost_checkout_measured';
	const SESSION_KEY = 'wms_chronopost_checkout_measured';
	const CONSIGNE = 'chronopost_consigne';
	const ELIGIBLE_COUNTERS = [ 'eligible_consigne_single', 'eligible_relay_single', 'eligible_relay_multi' ];
	const CHOSEN_COUNTERS = [ 'chosen_consigne_single', 'chosen_relay_single', 'chosen_relay_multi' ];
	const COUNTERS = [
		'eligible_consigne_single',
		'eligible_relay_single',
		'eligible_relay_multi',
		'chosen_consigne_single',
		'chosen_relay_single',
		'chosen_relay_multi',
		'converted_consigne_single',
		'converted_relay_single',
		'converted_relay_multi',
		'orders_consigne_single',
		'orders_consigne_multi',
		'orders_relay_single',
		'orders_relay_multi',
		'orders_consigne_locker',
		'orders_consigne_merchant',
		'orders_relay_locker',
		'orders_relay_merchant',
	];

	public static function register_front_hooks() {
		add_action( 'woocommerce_after_calculate_totals', [ __CLASS__, 'observe_cart' ], 999, 1 );
		add_action( 'woocommerce_checkout_order_processed', [ __CLASS__, 'observe_order' ], 50, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', [ __CLASS__, 'observe_order' ], 50, 1 );
	}

	public static function register_cleanup_hook() {
		if ( ! has_action( self::CLEANUP_HOOK, [ __CLASS__, 'cleanup' ] ) ) {
			add_action( self::CLEANUP_HOOK, [ __CLASS__, 'cleanup' ] );
		}
	}

	public static function register_admin_hooks() {
		add_action( 'admin_init', [ __CLASS__, 'flush' ], 20 );
		self::register_cleanup_hook();
	}

	private static function relay_methods() {
		return array_values( array_diff( chronopost_order::ID_SHIPPING_METHODS_RELAY, [ self::CONSIGNE ] ) );
	}

	public static function observe_cart( $cart = null ) {
		try {
			if ( ( is_admin() && ! wp_doing_ajax() ) || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart || ! WC()->shipping() ) {
				return;
			}
			$offered = [];
			$rate_ids = [];
			$packages = (array) WC()->shipping()->get_packages();
			reset( $packages );
			$first_key = key( $packages );
			if ( null === $first_key ) {
				return;
			}
			foreach ( (array) ( $packages[ $first_key ]['rates'] ?? [] ) as $rate ) {
				$method = is_object( $rate ) && method_exists( $rate, 'get_method_id' ) ? $rate->get_method_id() : '';
				$kind = self::kind_of( $method );
				if ( '' !== $kind ) {
					$offered[ $kind ] = true;
					$rate_ids[ (string) ( method_exists( $rate, 'get_id' ) ? $rate->get_id() : $method ) ] = $kind;
				}
			}
			if ( empty( $offered ) ) {
				return;
			}
			$mode = count( $packages ) > 1 ? 'multi' : 'single';
			$counters = [];
			foreach ( array_keys( $offered ) as $kind ) {
				$counters[] = 'eligible_' . $kind . '_' . $mode;
			}
			$chosen = (array) WC()->session->get( 'chosen_shipping_methods' );
			$chosen_rate = (string) ( $chosen[ $first_key ] ?? '' );
			if ( isset( $rate_ids[ $chosen_rate ] ) && self::in_checkout_context() ) {
				$counters[] = 'chosen_' . $rate_ids[ $chosen_rate ] . '_' . $mode;
			}
			$day = gmdate( 'Ymd' );
			$seen = WC()->session->get( self::SESSION_KEY );
			$seen = is_array( $seen ) && ( $seen['day'] ?? '' ) === $day ? $seen : [ 'day' => $day, 'kinds' => [] ];
			foreach ( $counters as $counter ) {
				if ( ! in_array( $counter, array_merge( self::ELIGIBLE_COUNTERS, self::CHOSEN_COUNTERS ), true ) || in_array( $counter, $seen['kinds'], true ) ) {
					continue;
				}
				if ( ! self::reserve( $day ) ) {
					break;
				}
				if ( self::claim_session( $day, $counter ) ) {
					$seen['kinds'][] = $counter;
				}
			}
			WC()->session->set( self::SESSION_KEY, $seen );
		} catch ( \Throwable $error ) {
		}
	}

	public static function observe_order( $order ) {
		try {
			$id = is_object( $order ) ? $order->get_id() : absint( $order );
			$order = $id ? wc_get_order( $id ) : null;
			if ( ! $order ) {
				return;
			}
			if ( method_exists( $order, 'read_meta_data' ) ) {
				$order->read_meta_data( true );
			}
			$kind = self::kind_of( chronopost_order::get_shipping_method_name( $order ) );
			$point = $order->get_meta( chronopost_order::PICKUP_INFO_META_KEY );
			if ( '' === $kind || '' === self::point_field( $point, 'id' ) || $order->get_meta( self::ORDER_META ) ) {
				return;
			}
			$mode = count( $order->get_shipping_methods() ) > 1 ? 'multi' : 'single';
			$counter = 'orders_' . $kind . '_' . $mode;
			$type_counter = 'orders_' . $kind . '_' . self::point_type( $point );
			$day = gmdate( 'Ymd' );
			$lock = self::order_lock( $id );
			if ( ! self::acquire( $lock, 0 ) ) {
				return;
			}
			try {
				$fresh = wc_get_order( $id );
				if ( $fresh && method_exists( $fresh, 'read_meta_data' ) ) {
					$fresh->read_meta_data( true );
				}
				if ( ! $fresh || $fresh->get_meta( self::ORDER_META ) ) {
					return;
				}
				self::count_order( $fresh, $id, $kind, $mode, $counter, $type_counter, $day );
			} finally {
				self::release( $lock );
			}
		} catch ( \Throwable $error ) {
		}
	}

	private static function count_order( $order, $id, $kind, $mode, $counter, $type_counter, $day ) {
		{
			$order_key = self::ORDER_PREFIX . md5( wp_salt( 'nonce' ) . '|order|' . $id );
			global $wpdb;
			$session_hash = function_exists( 'WC' ) && WC()->session ? self::session_hash() : '';
			$row = self::row_value( $order_key );
			if ( '' !== (string) $wpdb->last_error ) {
				return;
			}
			if ( null === $row ) {
				if ( ! self::reserve( $day ) || false === self::insert( $order_key, $day . '|' . $counter . '|' . $id . '|' . $session_hash . '|' . $type_counter ) ) {
					return;
				}
				$row = self::row_value( $order_key );
			}
			$row = (string) $row;
			if ( '' !== (string) $wpdb->last_error || 1 !== preg_match( '/^(\d{8})\|orders_(consigne|relay)_(single|multi)\|\d+\|([a-f0-9]{32})?\|/', $row, $match ) ) {
				return;
			}
			[ , $row_day, $kind, $mode, $row_session ] = $match + [ 4 => '' ];
			$chosen = 'chosen_' . $kind . '_' . $mode;
			if ( '' !== $row_session && $row_day >= self::days_ago( 1 ) && in_array( $chosen, self::CHOSEN_COUNTERS, true ) ) {
				if ( ! self::reserve( $row_day ) || ! self::claim_session( $row_day, $chosen, $row_session ) ) {
					return;
				}
				if ( ! self::reserve( $row_day ) || ! self::claim_session( $row_day, 'converted_' . $kind . '_' . $mode, $row_session ) ) {
					return;
				}
			}
			$order->update_meta_data( self::ORDER_META, 1 );
			$order->save_meta_data();
		}
	}

	private static function session_identity() {
		return (string) WC()->session->get_customer_id();
	}

	private static function kind_of( $method ) {
		return self::CONSIGNE === $method ? 'consigne' : ( in_array( $method, self::relay_methods(), true ) ? 'relay' : '' );
	}

	public static function point_type( $point ) {
		$id = strtoupper( self::point_field( $point, 'id' ) );
		$name = strtolower( self::point_field( $point, 'name' ) );
		return ( '' !== $id && 'X' === substr( $id, -1 ) ) || false !== strpos( $name, 'consigne' ) ? 'locker' : 'merchant';
	}

	private static function point_field( $point, $field ) {
		if ( ! is_array( $point ) ) {
			return '';
		}
		return trim( (string) ( $point[ 'pickup_' . $field ] ?? $point[ $field ] ?? '' ) );
	}

	private static function in_checkout_context() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		$referer = function_exists( 'wp_get_raw_referer' ) ? (string) wp_get_raw_referer() : '';
		$checkout = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : '';
		if ( '' === $referer || '' === $checkout ) {
			return false;
		}
		$from = wp_parse_url( $referer );
		$to = wp_parse_url( $checkout );
		if ( ! is_array( $from ) || ! is_array( $to ) || strtolower( (string) ( $from['host'] ?? '' ) ) !== strtolower( (string) ( $to['host'] ?? '' ) ) ) {
			return false;
		}
		if ( rtrim( (string) ( $from['path'] ?? '' ), '/' ) !== rtrim( (string) ( $to['path'] ?? '' ), '/' ) ) {
			return false;
		}
		return empty( $to['query'] ) || false !== strpos( '&' . (string) ( $from['query'] ?? '' ) . '&', '&' . $to['query'] . '&' );
	}

	private static function session_hash() {
		return md5( wp_salt( 'nonce' ) . '|' . self::session_identity() );
	}

	private static function claim_session( $day, $counter, $session_hash = null ) {
		$session_hash = null === $session_hash ? self::session_hash() : $session_hash;
		return self::claim( self::SEEN_PREFIX . $day . '_' . $counter . '_' . md5( $session_hash . '|' . $counter ) );
	}

	private static function insert( $name, $value = '1' ) {
		global $wpdb;
		$result = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
			$name,
			(string) $value
		) );
		return false === $result ? false : ( (int) $result > 0 ? 1 : 0 );
	}

	private static function claim( $name, $value = '1' ) {
		return false !== self::insert( $name, $value );
	}

	private static function reserve( $day ) {
		global $wpdb;
		$name = self::SEEN_PREFIX . $day . self::CAP_SUFFIX;
		if ( false === $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1",
			$name
		) ) ) {
			return false;
		}
		$used = (int) self::row_value( $name );
		self::schedule_cleanup( DAY_IN_SECONDS );
		if ( 1 === $used || ( $used > 0 && 0 === $used % self::STORED_CHECK_EVERY ) ) {
			self::refresh_storage_flag();
		}
		if ( '1' === (string) get_option( self::FULL_OPTION, '0' ) ) {
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %d WHERE option_name = %s",
				self::MAX_CLAIMS_PER_DAY + 1,
				$name
			) );
			return false;
		}
		return $used > 0 && $used <= self::MAX_CLAIMS_PER_DAY;
	}

	private static function lock_name( $scope ) {
		global $wpdb;
		return $scope . ':' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->prefix );
	}

	private static function order_lock( $order_id ) {
		return 'wms_cpm_o_' . md5( self::lock_name( 'order' ) . '|' . (int) $order_id );
	}

	private static function acquire( $name, $timeout ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $timeout ) );
	}

	private static function release( $name ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	private static function refresh_storage_flag() {
		global $wpdb;
		$total = 0;
		foreach ( [ self::SEEN_PREFIX, self::ORDER_PREFIX ] as $prefix ) {
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
			if ( '' !== (string) $wpdb->last_error ) {
				return;
			}
			$total += (int) $count;
		}
		update_option( self::FULL_OPTION, $total >= self::MAX_STORED_ROWS ? '1' : '0', false );
	}

	private static function row_value( $name ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	private static function days_ago( $days ) {
		return gmdate( 'Ymd', strtotime( gmdate( 'Ymd' ) . ' -' . (int) $days . ' days' ) );
	}

	private static function next_day( $cursor, $before ) {
		global $wpdb;
		$next = $wpdb->get_var( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name >= %s AND option_name < %s ORDER BY option_name LIMIT 1",
			$cursor,
			self::SEEN_PREFIX . $before
		) );
		if ( '' !== (string) $wpdb->last_error ) {
			return false;
		}
		if ( ! is_string( $next ) || 0 !== strpos( $next, self::SEEN_PREFIX ) || ! preg_match( '/^\d{8}$/', $day = substr( $next, strlen( self::SEEN_PREFIX ), 8 ) ) ) {
			return null;
		}
		return $day;
	}

	private static function after_day( $day ) {
		return self::SEEN_PREFIX . gmdate( 'Ymd', strtotime( $day . ' +1 day' ) );
	}

	public static function flush() {
		global $wpdb;
		$telemetry = '\WCMultiShipping\inc\admin\classes\telemetry\wms_telemetry';
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ! class_exists( $telemetry ) ) {
			return;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock_name( self::FLUSH_LOCK ) ) ) ) {
			return;
		}
		try {
			$yesterday = self::days_ago( 1 );
			$pending = [];
			$cursor = self::SEEN_PREFIX;
			$looked = 0;
			$closed_seen = 0;
			$inline_budget = self::INLINE_CLEANUP_BUDGET;
			$read_error = false;
			while ( $looked < self::MAX_DAYS_EXAMINED && $closed_seen < self::MAX_CLOSED_DAYS_PER_FLUSH && count( $pending ) < self::MAX_DAYS_PER_FLUSH ) {
				$day = self::next_day( $cursor, $yesterday );
				if ( false === $day ) {
					$read_error = true;
					break;
				}
				if ( null === $day ) {
					break;
				}
				$cursor = self::after_day( $day );
				if ( false !== get_option( self::DONE_PREFIX . $day, false ) ) {
					$closed_seen++;
					if ( $inline_budget > 0 ) {
						$deleted = $wpdb->query( $wpdb->prepare(
							"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d",
							$wpdb->esc_like( self::SEEN_PREFIX . $day . '_' ) . '%',
							$inline_budget
						) );
						if ( false !== $deleted ) {
							$inline_budget -= (int) $deleted;
						}
					}
					continue;
				}
				$looked++;
				$groups = $wpdb->get_results( $wpdb->prepare(
					"SELECT SUBSTRING_INDEX(SUBSTRING(option_name, %d), '_', 3) AS counter, COUNT(*) AS total FROM {$wpdb->options} WHERE option_name LIKE %s GROUP BY counter",
					strlen( self::SEEN_PREFIX ) + 10,
					$wpdb->esc_like( self::SEEN_PREFIX . $day . '_' ) . '%'
				) );
				if ( ! is_array( $groups ) || empty( $groups ) || '' !== (string) $wpdb->last_error ) {
					$read_error = true;
					break;
				}
				$orders = $wpdb->get_results( $wpdb->prepare(
					"SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(option_value, '|', 2), '|', -1) AS counter, COUNT(*) AS total FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s GROUP BY counter",
					$wpdb->esc_like( self::ORDER_PREFIX ) . '%',
					$wpdb->esc_like( $day . '|' ) . '%'
				) );
				if ( ! is_array( $orders ) || '' !== (string) $wpdb->last_error ) {
					$read_error = true;
					break;
				}
				$types = $wpdb->get_results( $wpdb->prepare(
					"SELECT SUBSTRING_INDEX(option_value, '|', -1) AS counter, COUNT(*) AS total FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s GROUP BY counter",
					$wpdb->esc_like( self::ORDER_PREFIX ) . '%',
					$wpdb->esc_like( $day . '|' ) . '%'
				) );
				if ( ! is_array( $types ) || '' !== (string) $wpdb->last_error ) {
					$read_error = true;
					break;
				}
				$used = self::row_value( self::SEEN_PREFIX . $day . self::CAP_SUFFIX );
				if ( '' !== (string) $wpdb->last_error ) {
					$read_error = true;
					break;
				}
				$counts = [];
				foreach ( array_merge( $groups, $orders, $types ) as $group ) {
					if ( in_array( (string) $group->counter, self::COUNTERS, true ) ) {
						$counts[ (string) $group->counter ] = (int) $group->total;
					}
				}
				$coverage = (int) $used > self::MAX_CLAIMS_PER_DAY ? 'over_cap' : 'complete';
				$pending[ $day ] = [ 'counts' => $counts, 'coverage' => $coverage, 'empty' => 'complete' === $coverage && 0 === array_sum( $counts ) ];
			}
			if ( $read_error ) {
				return;
			}
			$markers = $wpdb->get_col( $wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name LIMIT %d",
				$wpdb->esc_like( self::EXPIRED_PREFIX ) . '%',
				self::MAX_DAYS_PER_FLUSH
			) );
			if ( ! is_array( $markers ) || '' !== (string) $wpdb->last_error ) {
				return;
			}
			foreach ( $markers as $marker ) {
				$day = substr( (string) $marker, strlen( self::EXPIRED_PREFIX ) );
				if ( ! preg_match( '/^\d{8}$/', $day ) || $day < self::days_ago( self::MAX_EXPIRED_MARKER_AGE_DAYS ) ) {
					delete_option( (string) $marker );
				} elseif ( ! isset( $pending[ $day ] ) ) {
					$pending[ $day ] = [ 'counts' => [], 'coverage' => 'expired' ];
				}
			}
			ksort( $pending );
			$closed_any = false;
			foreach ( array_slice( $pending, 0, self::MAX_DAYS_PER_FLUSH, true ) as $day => $data ) {
				$day = (string) $day;
				if ( ! empty( $data['empty'] ) ) {
					add_option( self::DONE_PREFIX . $day, '1', '', 'no' );
					delete_option( self::EXPIRED_PREFIX . $day );
					$closed_any = true;
					continue;
				}
				$counts = array_fill_keys( self::COUNTERS, 0 );
				foreach ( (array) $data['counts'] as $counter => $total ) {
					$counts[ $counter ] = max( 0, (int) $total );
				}
				$measured_day = substr( $day, 0, 4 ) . '-' . substr( $day, 4, 2 ) . '-' . substr( $day, 6, 2 );
				$lag = (int) floor( ( strtotime( gmdate( 'Ymd' ) ) - strtotime( $day ) ) / DAY_IN_SECONDS );
				$status = $telemetry::send_now(
					'pickup_checkout_daily',
					[ 'carrier' => 'chronopost', 'measured_day' => $measured_day, 'coverage' => $data['coverage'], 'send_lag_days' => max( 0, $lag ) ] + $counts,
					'cpm' . md5( 'pickup_checkout_daily|' . $telemetry::get_install_id() . '|' . $day ),
					$measured_day . 'T23:59:59+00:00'
				);
				if ( 'failed' === $status ) {
					break;
				}
				if ( 'expired' === $data['coverage'] ) {
					delete_option( self::EXPIRED_PREFIX . $day );
					continue;
				}
				add_option( self::DONE_PREFIX . $day, '1', '', 'no' );
				delete_option( self::EXPIRED_PREFIX . $day );
				$closed_any = true;
			}
			if ( $closed_any || self::closed_days() ) {
				self::schedule_cleanup();
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( self::FLUSH_LOCK ) ) );
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			self::cleanup();
		}
	}

	private static function expired_markers_remain() {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1",
			$wpdb->esc_like( self::EXPIRED_PREFIX ) . '%'
		) );
		return null !== $found || '' !== (string) $wpdb->last_error;
	}

	private static function closed_days() {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT SUBSTRING(option_name, %d, 8) FROM {$wpdb->options} WHERE option_name LIKE %s",
			strlen( self::DONE_PREFIX ) + 1,
			$wpdb->esc_like( self::DONE_PREFIX ) . '%'
		) ) );
	}

	private static function schedule_cleanup( $delay = 60 ) {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::CLEANUP_HOOK );
		}
	}

	public static function cleanup() {
		global $wpdb;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock_name( self::FLUSH_LOCK ) ) ) ) {
			self::schedule_cleanup();
			return;
		}
		try {
			$cursor = self::SEEN_PREFIX;
			$expired = self::days_ago( self::MAX_UNSENT_AGE_DAYS );
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s LIMIT %d",
				$wpdb->esc_like( self::EXPIRED_PREFIX ) . '%',
				self::EXPIRED_PREFIX . self::days_ago( self::MAX_EXPIRED_MARKER_AGE_DAYS ),
				self::CLEANUP_BATCH
			) );
			for ( $i = 0; $i < self::MAX_CLOSED_DAYS_PER_FLUSH && is_string( $day = self::next_day( $cursor, $expired ) ); $i++ ) {
				$cursor = self::after_day( $day );
				if ( false !== get_option( self::DONE_PREFIX . $day, false ) ) {
					continue;
				}
				add_option( self::EXPIRED_PREFIX . $day, '1', '', 'no' );
				if ( '1' !== (string) self::row_value( self::EXPIRED_PREFIX . $day ) ) {
					continue;
				}
				add_option( self::DONE_PREFIX . $day, '1', '', 'no' );
			}
			$batches = 0;
			$days = self::closed_days();
			sort( $days );
			$resume = (string) get_option( self::CLEANUP_CURSOR_OPTION, '' );
			if ( '' !== $resume ) {
				$after = array_values( array_filter( $days, static function ( $day ) use ( $resume ) { return $day > $resume; } ) );
				$days = array_merge( $after, array_values( array_diff( $days, $after ) ) );
			}
			foreach ( $days as $day ) {
				do {
					$deleted = $wpdb->query( $wpdb->prepare(
						"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d",
						$wpdb->esc_like( self::SEEN_PREFIX . $day . '_' ) . '%',
						self::CLEANUP_BATCH
					) );
					if ( false === $deleted ) {
						self::schedule_cleanup();
						return;
					}
					$batches += (int) $deleted > 0 ? 1 : 0;
				} while ( (int) $deleted >= self::CLEANUP_BATCH && $batches < self::CLEANUP_BATCHES_PER_RUN );
				if ( (int) $deleted < self::CLEANUP_BATCH ) {
					[ $handled, $remaining ] = self::finalize_orders( $day );
					$batches += $handled > 0 ? 1 : 0;
					if ( 0 <= $handled && ! $remaining ) {
						delete_option( self::DONE_PREFIX . $day );
					}
				}
				if ( $batches >= self::CLEANUP_BATCHES_PER_RUN ) {
					update_option( self::CLEANUP_CURSOR_OPTION, $day, false );
					self::schedule_cleanup( 0 );
					return;
				}
			}
			delete_option( self::CLEANUP_CURSOR_OPTION );
			self::refresh_storage_flag();
			if ( self::closed_days() ) {
				self::schedule_cleanup( HOUR_IN_SECONDS );
			} elseif ( null !== self::next_day( self::SEEN_PREFIX, gmdate( 'Ymd', strtotime( gmdate( 'Ymd' ) . ' +1 day' ) ) ) || self::expired_markers_remain() ) {
				self::schedule_cleanup( DAY_IN_SECONDS );
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( self::FLUSH_LOCK ) ) );
		}
	}

	private static function finalize_orders( $day ) {
		global $wpdb;
		if ( ! function_exists( 'wc_get_order' ) ) {
			return [ -1, true ];
		}
		$cursor_option = self::ORDER_CURSOR_PREFIX . $day;
		$cursor = (string) get_option( $cursor_option, '' );
		$cursor = 0 === strpos( $cursor, self::ORDER_PREFIX ) ? $cursor : self::ORDER_PREFIX;
		$wrapped = self::ORDER_PREFIX === $cursor;
		$handled = 0;
		$remaining = false;
		while ( $handled < self::ORDER_CLEANUP_BATCH ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name > %s AND option_value LIKE %s ORDER BY option_name LIMIT %d",
				$wpdb->esc_like( self::ORDER_PREFIX ) . '%',
				$cursor,
				$wpdb->esc_like( $day . '|' ) . '%',
				self::ORDER_CLEANUP_BATCH - $handled
			) );
			if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
				return [ -1, true ];
			}
			if ( empty( $rows ) ) {
				if ( $wrapped ) {
					break;
				}
				$cursor = self::ORDER_PREFIX;
				$wrapped = true;
				continue;
			}
			foreach ( $rows as $row ) {
				$cursor = (string) $row->option_name;
				$handled++;
				$parts = explode( '|', (string) $row->option_value );
				$order_id = absint( $parts[2] ?? 0 );
				$lock = self::order_lock( $order_id );
				if ( ! self::acquire( $lock, 0 ) ) {
					$remaining = true;
					continue;
				}
				try {
					$done = self::finalize_order_row( $row, $order_id );
				} finally {
					self::release( $lock );
				}
				if ( ! $done ) {
					$remaining = true;
				}
			}
		}
		if ( $handled >= self::ORDER_CLEANUP_BATCH ) {
			$remaining = true;
		}
		if ( $remaining ) {
			update_option( $cursor_option, $cursor, false );
		} else {
			delete_option( $cursor_option );
		}
		return [ $handled, $remaining ];
	}

	private static function finalize_order_row( $row, $order_id ) {
		{
			$order = $order_id ? wc_get_order( $order_id ) : null;
			if ( ! $order ) {
				$row_day = substr( (string) $row->option_value, 0, 8 );
				if ( $order_id && ( 1 !== preg_match( '/^\d{8}$/', $row_day ) || $row_day >= self::days_ago( self::ORDER_PROOF_RETENTION_DAYS ) ) ) {
					return false;
				}
				return (bool) delete_option( $row->option_name );
			}
			if ( method_exists( $order, 'read_meta_data' ) ) {
				$order->read_meta_data( true );
			}
			if ( $order && ! $order->get_meta( self::ORDER_META ) ) {
				$order->update_meta_data( self::ORDER_META, 1 );
				$order->save_meta_data();
				$stored = wc_get_order( $order->get_id() );
				if ( $stored && method_exists( $stored, 'read_meta_data' ) ) {
					$stored->read_meta_data( true );
				}
				if ( ! $stored || ! $stored->get_meta( self::ORDER_META ) ) {
					return false;
				}
			}
			return (bool) delete_option( $row->option_name );
		}
	}
}
