<?php
/**
 * Change log of the settings (who changed what and when, last 25 saves), undo of the last save, presets, the
 * settings as WP-CLI commands, and the record of processing for the privacy documentation of the shop.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings history and helpers around it.
 */
class MousePlayer_WC_History {

	/**
	 * Option with the change log (not autoloaded).
	 */
	const OPTION = 'mouseplayer_wc_history';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'update_option_' . MOUSEPLAYER_WC_OPTION, array( __CLASS__, 'changed' ), 10, 2 );
		add_action( 'add_option_' . MOUSEPLAYER_WC_OPTION, array( __CLASS__, 'added' ), 10, 2 );
		add_action( 'admin_post_mouseplayer_wc_undo', array( __CLASS__, 'undo' ) );
		add_action( 'admin_post_mouseplayer_wc_preset', array( __CLASS__, 'apply_preset' ) );
	}

	/**
	 * The settings were saved for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public static function added( $option, $value ) {
		self::changed( mouseplayer_wc_defaults(), $value );
	}

	/**
	 * Settings keys whose values differ.
	 *
	 * @param array $old Old settings.
	 * @param array $after New settings.
	 * @return string[]
	 */
	public static function diff( $old, $after ) {
		$old   = wp_parse_args( is_array( $old ) ? $old : array(), mouseplayer_wc_defaults() );
		$after = wp_parse_args( is_array( $after ) ? $after : array(), mouseplayer_wc_defaults() );
		$keys  = array();
		foreach ( mouseplayer_wc_defaults() as $key => $default ) {
			if ( 'api_key' === $key ) {
				continue;
			}
			$a = $old[ $key ];
			$b = $after[ $key ];
			if ( is_array( $a ) || is_array( $b ) ) {
				$a = (array) $a;
				$b = (array) $b;
				sort( $a );
				sort( $b );
			}
			if ( $a != $b ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 1 and "1" are the same setting.
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * Log a save: time, user and changed keys, and the settings before it (for undo). No API key is logged.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $after New value.
	 */
	public static function changed( $old, $after ) {
		$keys = self::diff( $old, $after );
		if ( ! $keys ) {
			return;
		}
		$before = array_intersect_key( wp_parse_args( is_array( $old ) ? $old : array(), mouseplayer_wc_defaults() ), mouseplayer_wc_defaults() );
		unset( $before['api_key'] );
		$log = self::entries();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'user'   => get_current_user_id(),
				'cli'    => defined( 'WP_CLI' ) && WP_CLI ? 1 : 0,
				'keys'   => $keys,
				'before' => $before,
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, 25 ), false );

		/**
		 * The settings of MousePlayer for WooCommerce were changed.
		 *
		 * @param array    $after  New settings.
		 * @param array    $old  Old settings.
		 * @param string[] $keys Changed setting keys.
		 */
		do_action( 'mouseplayer_wc_settings_changed', (array) $after, (array) $old, $keys );
	}

	/**
	 * The change log, newest first.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_values( array_filter( $log, 'is_array' ) ) : array();
	}

	/**
	 * Restore the settings from before the last save.
	 */
	public static function undo() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_undo' );
		$log = self::entries();
		if ( ! $log || empty( $log[0]['before'] ) ) {
			self::back( 'undo_none' );
		}
		self::save( (array) $log[0]['before'] );
		self::back( 'undone' );
	}

	/**
	 * Save settings through the validation of the settings page.
	 *
	 * @param array $values Settings without API key.
	 */
	public static function save( $values ) {
		$current = mouseplayer_wc_get_settings();
		unset( $current['api_key'] );
		$input = array_merge( $current, array_intersect_key( (array) $values, mouseplayer_wc_defaults() ) );
		unset( $input['api_key'] );
		$settings = new MousePlayer_WC_Settings( false );
		update_option( MOUSEPLAYER_WC_OPTION, $settings->sanitize( $input ) );
	}

	/**
	 * Back to the settings page with a notice.
	 *
	 * @param string $code Notice code.
	 */
	private static function back( $code ) {
		$texts = array(
			'undone'      => array( 'success', __( 'The last save was undone.', 'mouseplayer-for-woocommerce' ) ),
			'undo_none'   => array( 'warning', __( 'There is no save to undo.', 'mouseplayer-for-woocommerce' ) ),
			'preset'      => array( 'success', __( 'The preset was applied. Consent, Channel ID, roles and paths were not changed.', 'mouseplayer-for-woocommerce' ) ),
			'preset_none' => array( 'error', __( 'Unknown preset.', 'mouseplayer-for-woocommerce' ) ),
		);
		if ( isset( $texts[ $code ] ) ) {
			add_settings_error( MOUSEPLAYER_WC_OPTION, 'mouseplayer_wc_' . $code, $texts[ $code ][1], $texts[ $code ][0] );
			set_transient( 'settings_errors', get_settings_errors(), 30 );
		}
		wp_safe_redirect( add_query_arg( 'settings-updated', 'mp', admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) ) );
		exit;
	}

	/**
	 * Presets: which settings each one sets. Consent mode, Channel ID, roles and paths are never changed.
	 *
	 * @return array Key => array( 'title', 'text', 'values' ).
	 */
	public static function presets() {
		$extra_off = array(
			'ev_view_cart'        => 0,
			'ev_remove_from_cart' => 0,
			'ev_shipping_payment' => 0,
			'ev_checkout_error'   => 0,
			'ev_coupon'           => 0,
			'ev_search'           => 0,
			'ev_filter'           => 0,
			'checkout_steps'      => 0,
			'send_coupon_code'    => 0,
			'send_search_term'    => 0,
			'send_customer_type'  => 0,
			'link_orders'         => 0,
			'identify_customers'  => 0,
		);
		return array(
			'privacy'  => array(
				'title'  => __( 'Maximum privacy', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'Masks checkout, account and cart, keeps search typing out, respects Do Not Track, sends no prices and no extra events.', 'mouseplayer-for-woocommerce' ),
				'icon'   => 'shield',
				'values' => array_merge(
					$extra_off,
					array(
						'mask_checkout'        => 1,
						'mask_cart'            => 1,
						'ignore_typing'        => 1,
						'mask_reviews'         => 1,
						'ignore_search_typing' => 1,
						'respect_gpc'          => 1,
						'respect_dnt'          => 1,
						'skip_bots'            => 1,
						'send_value'           => 0,
						'send_context'         => 1,
						'mark_roles'           => 1,
					)
				),
			),
			'balanced' => array(
				'title'  => __( 'Balanced', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'The defaults of the plugin: the six funnel events with prices, masked checkout and account, no extra data.', 'mouseplayer-for-woocommerce' ),
				'icon'   => 'performance',
				'values' => array_merge(
					$extra_off,
					array(
						'ev_view_item_list'    => 1,
						'ev_select_item'       => 1,
						'ev_view_item'         => 1,
						'ev_add_to_cart'       => 1,
						'ev_begin_checkout'    => 1,
						'ev_purchase'          => 1,
						'mask_checkout'        => 1,
						'mask_cart'            => 0,
						'ignore_typing'        => 1,
						'mask_reviews'         => 1,
						'ignore_search_typing' => 0,
						'respect_gpc'          => 1,
						'respect_dnt'          => 0,
						'skip_bots'            => 1,
						'send_value'           => 1,
						'send_context'         => 1,
						'mark_roles'           => 1,
					)
				),
			),
			'insight'  => array(
				'title'  => __( 'Full insight', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'All events including checkout steps, errors, coupons, search and filters, orders linked with their recording. Masking of checkout and account stays on.', 'mouseplayer-for-woocommerce' ),
				'icon'   => 'chart-area',
				'values' => array(
					'ev_view_item_list'   => 1,
					'ev_select_item'      => 1,
					'ev_view_item'        => 1,
					'ev_add_to_cart'      => 1,
					'ev_begin_checkout'   => 1,
					'ev_purchase'         => 1,
					'ev_view_cart'        => 1,
					'ev_remove_from_cart' => 1,
					'ev_shipping_payment' => 1,
					'ev_checkout_error'   => 1,
					'ev_coupon'           => 1,
					'ev_search'           => 1,
					'ev_filter'           => 1,
					'checkout_steps'      => 1,
					'send_value'          => 1,
					'send_context'        => 1,
					'send_customer_type'  => 1,
					'mark_roles'          => 1,
					'link_orders'         => 1,
					'mask_checkout'       => 1,
					'ignore_typing'       => 1,
					'mask_reviews'        => 1,
					'respect_gpc'         => 1,
					'skip_bots'           => 1,
				),
			),
		);
	}

	/**
	 * Settings keys that a preset would change.
	 *
	 * @param string $preset Preset key.
	 * @param array  $s      Current settings.
	 * @return string[]
	 */
	public static function preset_changes( $preset, $s ) {
		$presets = self::presets();
		if ( ! isset( $presets[ $preset ] ) ) {
			return array();
		}
		$out = array();
		foreach ( $presets[ $preset ]['values'] as $key => $value ) {
			if ( (int) $s[ $key ] !== (int) $value ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Apply a preset (button on the settings page, confirmed in the plugin's dialog).
	 */
	public static function apply_preset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_preset' );
		$preset  = isset( $_POST['preset'] ) && is_string( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$presets = self::presets();
		if ( ! isset( $presets[ $preset ] ) ) {
			self::back( 'preset_none' );
		}
		self::save( $presets[ $preset ]['values'] );
		self::back( 'preset' );
	}

	/**
	 * The settings as WP-CLI commands, for example to copy them to a staging site. Without the API key.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function cli_commands( $s ) {
		$lines = array();
		foreach ( mouseplayer_wc_defaults() as $key => $default ) {
			if ( 'api_key' === $key || 'enabled' === $key ) {
				continue;
			}
			$value = $s[ $key ];
			if ( is_array( $value ) ) {
				$a = $value;
				$b = (array) $default;
				sort( $a );
				sort( $b );
				if ( $a === $b ) {
					continue;
				}
				$value = implode( ',', $value );
			} elseif ( (string) $value === (string) $default ) {
				continue;
			}
			$value   = str_replace( "\n", '\\n', (string) $value );
			$lines[] = 'wp mouseplayer set ' . $key . ' ' . ( '' === $value ? "''" : escapeshellarg( $value ) );
		}
		$lines[] = ! empty( $s['enabled'] ) ? 'wp mouseplayer enable' : 'wp mouseplayer disable';
		return implode( "\n", $lines );
	}

	/**
	 * Record of processing (Art. 30 GDPR) for the privacy documentation of the shop, following the settings.
	 * A starting point for the person responsible for data protection, not legal advice.
	 *
	 * @param array $s Settings.
	 * @return string Plain text.
	 */
	public static function record_of_processing( $s ) {
		$data = array(
			__( 'Page addresses, clicks, taps, scrolling, mouse movements and the content of the pages as the visitor sees them (masked areas replaced by asterisks)', 'mouseplayer-for-woocommerce' ),
			__( 'IP address (when the script loads), browser and device characteristics, window size, referrer, a random visitor ID in the local storage of the browser', 'mouseplayer-for-woocommerce' ),
		);
		if ( MousePlayer_WC_Setup::funnel_count( $s ) > 0 ) {
			$data[] = ! empty( $s['send_value'] ) ? __( 'Shop events with product data, quantities, prices, order number, order value and currency', 'mouseplayer-for-woocommerce' ) : __( 'Shop events with product data and quantities, without prices', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['ev_shipping_payment'] ) || ! empty( $s['ev_checkout_error'] ) || ! empty( $s['ev_coupon'] ) || ! empty( $s['ev_search'] ) || ! empty( $s['ev_filter'] ) ) {
			$data[] = __( 'Checkout and browsing events: chosen shipping and payment method, names of fields with errors, coupon use, number of search results, sorting and number of filters', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['send_coupon_code'] ) ) {
			$data[] = __( 'Coupon codes', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['send_search_term'] ) ) {
			$data[] = __( 'Search terms of the product search', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['send_customer_type'] ) ) {
			$data[] = __( 'Whether a buyer has ordered before (new or returning customer)', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['identify_customers'] ) ) {
			$data[] = __( 'A pseudonym of logged-in customer accounts (derived from the user ID and a secret key of the site)', 'mouseplayer-for-woocommerce' );
		}
		$lines   = array();
		$lines[] = __( 'Record of processing – session replay with MousePlayer', 'mouseplayer-for-woocommerce' );
		/* translators: %s: name of the website. */
		$lines[] = sprintf( __( 'Controller: %s (fill in name and contact details)', 'mouseplayer-for-woocommerce' ), get_bloginfo( 'name' ) );
		$lines[] = '';
		$lines[] = __( 'Purpose: understanding how visitors use the shop (session replay, heatmaps, conversion funnel) to improve usability and find errors.', 'mouseplayer-for-woocommerce' );
		$lines[] = __( 'Legal basis: consent of the visitor (Art. 6(1)(a) GDPR; for storing and reading information in the browser also Art. 5(3) of the ePrivacy Directive and its national implementation).', 'mouseplayer-for-woocommerce' );
		$lines[] = __( 'Data subjects: visitors of the shop who have consented; logged-in users with excluded roles are not recorded.', 'mouseplayer-for-woocommerce' );
		$lines[] = __( 'Categories of data:', 'mouseplayer-for-woocommerce' );
		foreach ( $data as $item ) {
			$lines[] = '- ' . $item;
		}
		$lines[] = __( 'Recipient (processor): LW IT Solutions Company Lukas Wójcik, Łódź, Poland (MousePlayer). Data processing agreement: see the MousePlayer account.', 'mouseplayer-for-woocommerce' );
		$lines[] = __( 'Transfer to third countries: according to the privacy policy of MousePlayer.', 'mouseplayer-for-woocommerce' );
		$lines[] = __( 'Retention: according to the plan of the MousePlayer project.', 'mouseplayer-for-woocommerce' );
		if ( ! empty( $s['link_orders'] ) ) {
			/* translators: %d: number of days. */
			$lines[] = sprintf( __( 'Orders keep the MousePlayer session ID of their checkout for %d days, then it is removed automatically.', 'mouseplayer-for-woocommerce' ), (int) $s['link_retention'] );
		}
		$lines[]  = __( 'Technical and organisational measures:', 'mouseplayer-for-woocommerce' );
		$measures = array( __( 'Recording only after consent', 'mouseplayer-for-woocommerce' ) );
		if ( ! empty( $s['mask_checkout'] ) ) {
			$measures[] = __( 'Checkout, order confirmation, order tracking and account pages masked in the browser', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['mask_cart'] ) ) {
			$measures[] = __( 'Cart page masked', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['ignore_typing'] ) ) {
			$measures[] = __( 'Typing in checkout, address and account forms not recorded', 'mouseplayer-for-woocommerce' );
		}
		$measures[] = __( 'Password and payment fields replaced by asterisks by the MousePlayer script', 'mouseplayer-for-woocommerce' );
		if ( ! empty( $s['respect_gpc'] ) ) {
			$measures[] = __( 'Browsers with Global Privacy Control do not load the MousePlayer script', 'mouseplayer-for-woocommerce' );
		}
		if ( ! empty( $s['respect_dnt'] ) ) {
			$measures[] = __( 'Browsers with Do Not Track do not load the MousePlayer script', 'mouseplayer-for-woocommerce' );
		}
		$measures[] = __( 'Visitors can opt out in their browser (button "MousePlayer opt-out") and see their data on the MousePlayer data access page', 'mouseplayer-for-woocommerce' );
		foreach ( $measures as $item ) {
			$lines[] = '- ' . $item;
		}
		/* translators: %s: date. */
		$lines[] = sprintf( __( 'Generated by MousePlayer for WooCommerce on %s from the current settings. Check it against your setup; it is not legal advice.', 'mouseplayer-for-woocommerce' ), wp_date( get_option( 'date_format' ) ) );
		return implode( "\n", $lines );
	}
}
