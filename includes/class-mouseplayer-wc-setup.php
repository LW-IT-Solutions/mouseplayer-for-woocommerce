<?php
/**
 * State of the setup: the checks behind the setup score, the setup steps, Site Health, the dashboard widget,
 * the admin bar and WP-CLI. Local only: nothing here sends a request.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One place that decides what "set up" means.
 */
class MousePlayer_WC_Setup {

	/**
	 * The six funnel events.
	 */
	const FUNNEL = array( 'ev_view_item_list', 'ev_select_item', 'ev_view_item', 'ev_add_to_cart', 'ev_begin_checkout', 'ev_purchase' );

	/**
	 * Number of funnel events that are switched on.
	 *
	 * @param array $s Settings.
	 * @return int
	 */
	public static function funnel_count( $s ) {
		$on = 0;
		foreach ( self::FUNNEL as $key ) {
			$on += empty( $s[ $key ] ) ? 0 : 1;
		}
		return $on;
	}

	/**
	 * The stored connection check, if it is still valid.
	 *
	 * @return array|null Array with time and rows.
	 */
	public static function last_check() {
		$check = get_transient( MousePlayer_WC_Settings::CHECK_KEY );
		return ( is_array( $check ) && ! empty( $check['rows'] ) && isset( $check['time'] ) ) ? $check : null;
	}

	/**
	 * Worst status of the last connection check: ok, warning, error, or empty if there is none.
	 *
	 * @return string
	 */
	public static function check_status() {
		$check = self::last_check();
		if ( null === $check ) {
			return '';
		}
		$worst = 'ok';
		foreach ( (array) $check['rows'] as $row ) {
			$status = is_array( $row ) && isset( $row['status'] ) ? (string) $row['status'] : '';
			if ( 'error' === $status ) {
				return 'error';
			}
			if ( 'warning' === $status ) {
				$worst = 'warning';
			}
		}
		return $worst;
	}

	/**
	 * Is the consent setup complete for the chosen option?
	 *
	 * @param array $s Settings.
	 * @return string ok, partial or missing.
	 */
	public static function consent_state( $s ) {
		if ( 'cmp_block' === $s['consent_mode'] ) {
			return array_key_exists( (string) $s['consent_cmp'], mouseplayer_wc_cmps() ) ? 'ok' : 'partial';
		}
		if ( 'wp_consent_api' === $s['consent_mode'] ) {
			if ( ! function_exists( 'wp_has_consent' ) ) {
				return 'missing';
			}
			return ( function_exists( 'wp_get_consent_type' ) && ! wp_get_consent_type() ) ? 'partial' : 'ok';
		}
		return 'partial';
	}

	/**
	 * The checks of the setup score. Points add up to 100.
	 *
	 * @param array $s Settings.
	 * @return array Key => array( 'points' => int, 'max' => int, 'label' => string, 'hint' => string ).
	 */
	public static function checks( $s ) {
		$consent = self::consent_state( $s );
		$events  = self::funnel_count( $s );
		$check   = self::check_status();
		$checks  = array(
			'channel' => array(
				'max'    => 30,
				'points' => '' !== (string) $s['channel_id'] ? 30 : 0,
				'label'  => __( 'Channel ID', 'mouseplayer-for-woocommerce' ),
				'hint'   => __( 'Copy the Channel ID from your MousePlayer project (Project > Code).', 'mouseplayer-for-woocommerce' ),
			),
			'enabled' => array(
				'max'    => 20,
				'points' => ! empty( $s['enabled'] ) ? 20 : 0,
				'label'  => __( 'Tracking switched on', 'mouseplayer-for-woocommerce' ),
				'hint'   => __( 'Switch on "Record sessions on this shop" and save.', 'mouseplayer-for-woocommerce' ),
			),
			'consent' => array(
				'max'    => 20,
				'points' => 'ok' === $consent ? 20 : ( 'partial' === $consent ? 10 : 0 ),
				'label'  => __( 'Consent', 'mouseplayer-for-woocommerce' ),
				'hint'   => __( 'Let your consent tool block the snippet until the visitor agrees, or use the WP Consent API.', 'mouseplayer-for-woocommerce' ),
			),
			'privacy' => array(
				'max'    => 15,
				'points' => ( ! empty( $s['mask_checkout'] ) ? 10 : 0 ) + ( ! empty( $s['ignore_typing'] ) ? 5 : 0 ),
				'label'  => __( 'Masking', 'mouseplayer-for-woocommerce' ),
				'hint'   => __( 'Mask checkout and account pages and keep typing out of the recording.', 'mouseplayer-for-woocommerce' ),
			),
			'events'  => array(
				'max'    => 10,
				'points' => (int) round( $events / 6 * 10 ),
				'label'  => __( 'Funnel events', 'mouseplayer-for-woocommerce' ),
				'hint'   => __( 'Switch on all six funnel events for a complete funnel in MousePlayer.', 'mouseplayer-for-woocommerce' ),
			),
			'check'   => array(
				'max'    => 5,
				'points' => 'ok' === $check ? 5 : ( 'warning' === $check ? 2 : 0 ),
				'label'  => __( 'Connection check', 'mouseplayer-for-woocommerce' ),
				'hint'   => __( 'Run "Check connection" after saving.', 'mouseplayer-for-woocommerce' ),
			),
		);
		return $checks;
	}

	/**
	 * Setup score from 0 to 100.
	 *
	 * @param array $s Settings.
	 * @return int
	 */
	public static function score( $s ) {
		$sum = 0;
		foreach ( self::checks( $s ) as $check ) {
			$sum += (int) $check['points'];
		}
		return max( 0, min( 100, $sum ) );
	}

	/**
	 * Word and level for a score.
	 *
	 * @param int $score Score.
	 * @return array Level (ok, warning, error), word.
	 */
	public static function score_level( $score ) {
		if ( $score >= 85 ) {
			return array( 'ok', __( 'Well set up', 'mouseplayer-for-woocommerce' ) );
		}
		if ( $score >= 50 ) {
			return array( 'warning', __( 'Almost there', 'mouseplayer-for-woocommerce' ) );
		}
		return array( 'error', __( 'Not set up yet', 'mouseplayer-for-woocommerce' ) );
	}

	/**
	 * The four setup steps and whether each is done.
	 *
	 * @param array $s Settings.
	 * @return array List of array( 'done' => bool, 'title' => string, 'text' => string, 'anchor' => string ).
	 */
	public static function steps( $s ) {
		$check = self::check_status();
		return array(
			array(
				'done'   => '' !== (string) $s['channel_id'],
				'title'  => __( 'Connect the project', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'Paste the Channel ID or the whole MousePlayer snippet.', 'mouseplayer-for-woocommerce' ),
				'anchor' => 'mouseplayer-wc-connection',
			),
			array(
				'done'   => 'missing' !== self::consent_state( $s ),
				'title'  => __( 'Choose the consent', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'Recording starts only after the visitor has agreed.', 'mouseplayer-for-woocommerce' ),
				'anchor' => 'mouseplayer-wc-consent',
			),
			array(
				'done'   => ! empty( $s['enabled'] ) && '' !== (string) $s['channel_id'],
				'title'  => __( 'Switch tracking on', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'Save with "Record sessions on this shop" switched on.', 'mouseplayer-for-woocommerce' ),
				'anchor' => 'mouseplayer-wc-connection',
			),
			array(
				'done'   => 'ok' === $check,
				'title'  => __( 'Check the connection', 'mouseplayer-for-woocommerce' ),
				'text'   => __( 'Then visit the shop in a private window and accept the banner.', 'mouseplayer-for-woocommerce' ),
				'anchor' => 'mouseplayer-wc-status',
			),
		);
	}

	/**
	 * Why tracking does not run on the current front-end request, as a short sentence; empty if it runs.
	 * Used by the admin bar, so the role of the current user is reported but does not end the search.
	 *
	 * @param array $s Settings.
	 * @return array Code and sentence; code '' if tracking runs.
	 */
	public static function front_state( $s ) {
		if ( '' === (string) $s['channel_id'] ) {
			return array( 'no_channel', __( 'No Channel ID: nothing is recorded.', 'mouseplayer-for-woocommerce' ) );
		}
		if ( empty( $s['enabled'] ) ) {
			return array( 'off', __( 'Tracking is switched off.', 'mouseplayer-for-woocommerce' ) );
		}
		$page = mouseplayer_wc_page_exclusion( $s );
		if ( 'meta' === $page ) {
			return array( 'page', __( 'This page is set to "Do not record".', 'mouseplayer-for-woocommerce' ) );
		}
		if ( 'path' === $page ) {
			return array( 'path', __( 'This address matches an excluded path.', 'mouseplayer-for-woocommerce' ) );
		}
		$rule = MousePlayer_WC_Rules::request_exclusion( $s );
		if ( '' !== $rule ) {
			return array( $rule, MousePlayer_WC_Rules::reason_text( $rule ) );
		}
		if ( mouseplayer_wc_is_excluded_user( $s ) ) {
			return array( 'role', __( 'Recorded for visitors after consent. Your own visits are not recorded (excluded role).', 'mouseplayer-for-woocommerce' ) );
		}
		return array( '', __( 'Recorded after consent.', 'mouseplayer-for-woocommerce' ) );
	}

	/**
	 * Short summary of the setup for a support request: no API key, no visitor data.
	 *
	 * @param array $s Settings.
	 * @return string Plain text.
	 */
	public static function summary( $s ) {
		$lines   = array();
		$lines[] = 'MousePlayer for WooCommerce ' . MOUSEPLAYER_WC_VERSION;
		$lines[] = 'WordPress ' . get_bloginfo( 'version' ) . ', WooCommerce ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : '-' ) . ', PHP ' . PHP_VERSION;
		$lines[] = 'Channel ID: ' . ( '' !== (string) $s['channel_id'] ? $s['channel_id'] : '-' );
		$lines[] = 'Tracking: ' . ( ! empty( $s['enabled'] ) ? 'on' : 'off' );
		$lines[] = 'Consent: ' . $s['consent_mode'] . ( 'cmp_block' === $s['consent_mode'] ? ' (' . ( '' !== (string) $s['consent_cmp'] ? $s['consent_cmp'] : '-' ) . ')' : '' );
		$lines[] = 'WP Consent API: ' . ( function_exists( 'wp_has_consent' ) ? 'active' : 'not active' );
		$lines[] = 'Masking: checkout ' . ( empty( $s['mask_checkout'] ) ? 'off' : 'on' ) . ', cart ' . ( empty( $s['mask_cart'] ) ? 'off' : 'on' ) . ', typing ' . ( empty( $s['ignore_typing'] ) ? 'recorded' : 'not recorded' );
		$lines[] = 'Funnel events: ' . self::funnel_count( $s ) . '/6, extra: view_cart ' . ( empty( $s['ev_view_cart'] ) ? 'off' : 'on' ) . ', remove_from_cart ' . ( empty( $s['ev_remove_from_cart'] ) ? 'off' : 'on' );
		$lines[] = 'Prices: ' . ( empty( $s['send_value'] ) ? 'off' : 'on' ) . ', page context: ' . ( empty( $s['send_context'] ) ? 'off' : 'on' ) . ', element roles: ' . ( empty( $s['mark_roles'] ) ? 'off' : 'on' );
		$lines[] = 'Excluded roles: ' . ( $s['exclude_roles'] ? implode( ', ', (array) $s['exclude_roles'] ) : '-' );
		$lines[] = 'Excluded paths: ' . count( mouseplayer_wc_excluded_paths( $s ) );
		$lines[] = 'API key: ' . ( '' !== (string) $s['api_key'] ? 'saved' : 'none' );
		$lines[] = 'Last connection check: ' . ( '' !== self::check_status() ? self::check_status() : '-' );
		$lines[] = 'Setup score: ' . self::score( $s ) . '/100';
		return implode( "\n", $lines );
	}
}
