<?php
/**
 * Site Health: tests of the setup and a section in the Info tab.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Direct tests only, read from the saved settings. Site Health never makes a request to MousePlayer through this
 * plugin; the connection check stays a button on the settings page.
 */
class MousePlayer_WC_Health {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
		add_filter( 'debug_information', array( __CLASS__, 'debug_information' ) );
	}

	/**
	 * Add the tests.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function tests( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}
		if ( ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			$tests['direct'] = array();
		}
		$tests['direct']['mouseplayer_wc_connection'] = array(
			'label' => __( 'MousePlayer connection', 'mouseplayer-for-woocommerce' ),
			'test'  => array( __CLASS__, 'test_connection' ),
		);
		$tests['direct']['mouseplayer_wc_consent']    = array(
			'label' => __( 'MousePlayer consent', 'mouseplayer-for-woocommerce' ),
			'test'  => array( __CLASS__, 'test_consent' ),
		);
		$tests['direct']['mouseplayer_wc_masking']    = array(
			'label' => __( 'MousePlayer masking of checkout and account pages', 'mouseplayer-for-woocommerce' ),
			'test'  => array( __CLASS__, 'test_masking' ),
		);
		$tests['direct']['mouseplayer_wc_rules']      = array(
			'label' => __( 'MousePlayer recording rules', 'mouseplayer-for-woocommerce' ),
			'test'  => array( __CLASS__, 'test_rules' ),
		);
		return $tests;
	}

	/**
	 * Rules that stop all recording, a consent plugin that does not match, a failed daily check.
	 *
	 * @return array
	 */
	public static function test_rules() {
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['enabled'] ) || '' === (string) $s['channel_id'] ) {
			return self::result( 'mouseplayer_wc_rules', 'good', __( 'MousePlayer recording rules', 'mouseplayer-for-woocommerce' ), __( 'Tracking is off, so no rule needs checking.', 'mouseplayer-for-woocommerce' ), false );
		}
		$time = MousePlayer_WC_Rules::time_exclusion( $s );
		if ( '' !== $time ) {
			return self::result( 'mouseplayer_wc_rules', 'recommended', __( 'MousePlayer records nothing at the moment', 'mouseplayer-for-woocommerce' ), MousePlayer_WC_Rules::reason_text( $time ), true );
		}
		foreach ( MousePlayer_WC_Settings::cmps_found() as $item ) {
			if ( 'wp_consent_api' === $s['consent_mode'] && 'cmp_block' === $item[1] ) {
				$text = sprintf(
					/* translators: %s: name of a consent plugin. */
					__( '%s is active. The option "blocking until consent" keeps the MousePlayer script back until the visitor agrees in its banner.', 'mouseplayer-for-woocommerce' ),
					$item[0]
				);
				return self::result( 'mouseplayer_wc_rules', 'recommended', __( 'MousePlayer could use your consent plugin directly', 'mouseplayer-for-woocommerce' ), $text, true );
			}
		}
		$check = get_transient( MousePlayer_WC_Settings::CHECK_KEY );
		if ( is_array( $check ) && ! empty( $check['daily'] ) && 'error' === MousePlayer_WC_Setup::check_status() ) {
			return self::result( 'mouseplayer_wc_rules', 'recommended', __( 'The daily MousePlayer check failed', 'mouseplayer-for-woocommerce' ), __( 'The connection check that runs once a day found a problem. Open the settings to see it.', 'mouseplayer-for-woocommerce' ), true );
		}
		return self::result( 'mouseplayer_wc_rules', 'good', __( 'MousePlayer recording rules allow recording', 'mouseplayer-for-woocommerce' ), __( 'No time or environment rule stops the recording.', 'mouseplayer-for-woocommerce' ), false );
	}

	/**
	 * One test result.
	 *
	 * @param string $test        Test ID.
	 * @param string $status      good, recommended or critical.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @param bool   $link        Whether to link the settings page.
	 * @return array
	 */
	private static function result( $test, $status, $label, $description, $link ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'MousePlayer', 'mouseplayer-for-woocommerce' ),
				'color' => 'good' === $status ? 'blue' : ( 'critical' === $status ? 'red' : 'orange' ),
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => $link ? '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) ) . '">' . esc_html__( 'Open the MousePlayer settings', 'mouseplayer-for-woocommerce' ) . '</a></p>' : '',
			'test'        => $test,
		);
	}

	/**
	 * Channel ID and tracking.
	 *
	 * @return array
	 */
	public static function test_connection() {
		$s = mouseplayer_wc_get_settings();
		if ( '' === (string) $s['channel_id'] ) {
			return self::result( 'mouseplayer_wc_connection', 'recommended', __( 'MousePlayer is not connected yet', 'mouseplayer-for-woocommerce' ), __( 'Without the Channel ID of your MousePlayer project nothing is recorded.', 'mouseplayer-for-woocommerce' ), true );
		}
		if ( empty( $s['enabled'] ) ) {
			return self::result( 'mouseplayer_wc_connection', 'recommended', __( 'MousePlayer tracking is switched off', 'mouseplayer-for-woocommerce' ), __( 'The Channel ID is saved, but tracking is off, so no sessions are recorded.', 'mouseplayer-for-woocommerce' ), true );
		}
		if ( 'error' === MousePlayer_WC_Setup::check_status() ) {
			return self::result( 'mouseplayer_wc_connection', 'recommended', __( 'The last MousePlayer connection check found a problem', 'mouseplayer-for-woocommerce' ), __( 'Open the settings page to see the result of the last check and run it again.', 'mouseplayer-for-woocommerce' ), true );
		}
		return self::result( 'mouseplayer_wc_connection', 'good', __( 'MousePlayer is connected and tracking is on', 'mouseplayer-for-woocommerce' ), __( 'Sessions are recorded after the visitors have consented.', 'mouseplayer-for-woocommerce' ), false );
	}

	/**
	 * Consent setup.
	 *
	 * @return array
	 */
	public static function test_consent() {
		$s     = mouseplayer_wc_get_settings();
		$state = MousePlayer_WC_Setup::consent_state( $s );
		if ( 'ok' === $state ) {
			return self::result( 'mouseplayer_wc_consent', 'good', __( 'MousePlayer waits for consent', 'mouseplayer-for-woocommerce' ), __( 'Recording starts only after a consent signal of the chosen consent option.', 'mouseplayer-for-woocommerce' ), false );
		}
		if ( 'missing' === $state && ! empty( $s['enabled'] ) ) {
			return self::result( 'mouseplayer_wc_consent', 'critical', __( 'MousePlayer uses the WP Consent API, which is not active', 'mouseplayer-for-woocommerce' ), __( 'Without the WP Consent API plugin no consent signal arrives, so nothing is recorded. Install it or choose another consent option.', 'mouseplayer-for-woocommerce' ), true );
		}
		return self::result( 'mouseplayer_wc_consent', 'recommended', __( 'MousePlayer consent could be set up more strictly', 'mouseplayer-for-woocommerce' ), __( 'With the current option the MousePlayer script loads with the page and waits for a consent signal. Letting your consent tool block the snippet keeps even the script request back until the visitor agrees.', 'mouseplayer-for-woocommerce' ), true );
	}

	/**
	 * Masking.
	 *
	 * @return array
	 */
	public static function test_masking() {
		$s = mouseplayer_wc_get_settings();
		if ( ! empty( $s['mask_checkout'] ) && ! empty( $s['ignore_typing'] ) ) {
			return self::result( 'mouseplayer_wc_masking', 'good', __( 'MousePlayer masks checkout and account pages', 'mouseplayer-for-woocommerce' ), __( 'Names, addresses and typing on these pages are not part of the recordings.', 'mouseplayer-for-woocommerce' ), false );
		}
		return self::result( 'mouseplayer_wc_masking', empty( $s['enabled'] ) ? 'recommended' : 'critical', __( 'MousePlayer records checkout or account pages unmasked', 'mouseplayer-for-woocommerce' ), __( 'Switch on the masking of checkout and account pages and "Do not record typing in shop forms", so that customer data is not part of the recordings.', 'mouseplayer-for-woocommerce' ), true );
	}

	/**
	 * Section in Site Health > Info.
	 *
	 * @param array $info Debug information.
	 * @return array
	 */
	public static function debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$s      = mouseplayer_wc_get_settings();
		$fields = array();
		foreach ( explode( "\n", MousePlayer_WC_Setup::summary( $s ) ) as $i => $line ) {
			if ( 0 === $i ) {
				continue;
			}
			$parts = explode( ': ', $line, 2 );
			if ( 2 === count( $parts ) ) {
				$fields[ 'mp_' . $i ] = array(
					'label' => $parts[0],
					'value' => $parts[1],
				);
			}
		}
		$on_off = function ( $value ) {
			return $value ? __( 'on', 'mouseplayer-for-woocommerce' ) : __( 'off', 'mouseplayer-for-woocommerce' );
		};
		$days   = (int) $s['link_retention'];
		// Label, value shown in the admin language, value for the copied report (English, as WordPress expects).
		$extra = array(
			'mp_env'     => array( __( 'Environment', 'mouseplayer-for-woocommerce' ), wp_get_environment_type() . ( ! empty( $s['production_only'] ) ? ' (' . __( 'record only on the production site', 'mouseplayer-for-woocommerce' ) . ')' : '' ), wp_get_environment_type() . ( ! empty( $s['production_only'] ) ? ' (production only)' : '' ) ),
			'mp_until'   => array( __( 'Record until', 'mouseplayer-for-woocommerce' ), '' !== (string) $s['record_until'] ? (string) $s['record_until'] : '-', '' !== (string) $s['record_until'] ? (string) $s['record_until'] : '-' ),
			'mp_signals' => array( __( 'Browser signals', 'mouseplayer-for-woocommerce' ), 'Global Privacy Control: ' . $on_off( ! empty( $s['respect_gpc'] ) ) . ', Do Not Track: ' . $on_off( ! empty( $s['respect_dnt'] ) ) . ', ' . __( 'Skip bots', 'mouseplayer-for-woocommerce' ) . ': ' . $on_off( ! empty( $s['skip_bots'] ) ), 'GPC ' . (int) $s['respect_gpc'] . ', DNT ' . (int) $s['respect_dnt'] . ', bots ' . (int) $s['skip_bots'] ),
			'mp_types'   => array( __( 'Excluded content types', 'mouseplayer-for-woocommerce' ), $s['exclude_post_types'] ? implode( ', ', (array) $s['exclude_post_types'] ) : '-', $s['exclude_post_types'] ? implode( ', ', (array) $s['exclude_post_types'] ) : '-' ),
			'mp_cats'    => array( __( 'Excluded product categories', 'mouseplayer-for-woocommerce' ), number_format_i18n( count( (array) $s['exclude_product_cats'] ) ), (string) count( (array) $s['exclude_product_cats'] ) ),
			/* translators: %s: number of days. */
			'mp_links'   => array( __( 'Orders linked with recordings', 'mouseplayer-for-woocommerce' ), ! empty( $s['link_orders'] ) ? sprintf( _n( '%s day', '%s days', $days, 'mouseplayer-for-woocommerce' ), number_format_i18n( $days ) ) : $on_off( false ), ! empty( $s['link_orders'] ) ? $days . ' days' : 'off' ),
			'mp_daily'   => array( __( 'Daily check', 'mouseplayer-for-woocommerce' ), $on_off( ! empty( $s['daily_check'] ) ), ! empty( $s['daily_check'] ) ? 'on' : 'off' ),
		);
		foreach ( $extra as $key => $triple ) {
			$fields[ $key ] = array(
				'label' => $triple[0],
				'value' => $triple[1],
				'debug' => $triple[2],
			);
		}
		$info['mouseplayer-for-woocommerce'] = array(
			'label'  => __( 'MousePlayer for WooCommerce', 'mouseplayer-for-woocommerce' ),
			'fields' => $fields,
		);
		return $info;
	}
}
