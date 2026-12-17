<?php
/**
 * Rules that decide on which pages and when the shop is recorded: content types, product categories, the
 * environment of the site and an end date. They depend only on the page and the settings, never on the
 * visitor, so pages in a page cache stay correct.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recording rules.
 */
class MousePlayer_WC_Rules {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'mouseplayer_wc_daily', array( __CLASS__, 'daily' ) );
	}

	/**
	 * Schedule the daily task while something needs it (daily connection check or clean-up of order links).
	 */
	public static function schedule() {
		$s    = mouseplayer_wc_get_settings();
		$need = ! empty( $s['daily_check'] ) || ! empty( $s['link_orders'] ) || MousePlayer_WC_Replay::has_links();
		$next = wp_next_scheduled( 'mouseplayer_wc_daily' );
		if ( $need && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mouseplayer_wc_daily' );
		} elseif ( ! $need && $next ) {
			wp_clear_scheduled_hook( 'mouseplayer_wc_daily' );
		}
	}

	/**
	 * The daily task: connection check (only if switched on) and clean-up of old order links.
	 */
	public static function daily() {
		$s = mouseplayer_wc_get_settings();
		if ( ! empty( $s['daily_check'] ) && '' !== (string) $s['channel_id'] ) {
			set_transient(
				MousePlayer_WC_Settings::CHECK_KEY,
				array(
					'time'  => time(),
					'rows'  => MousePlayer_WC_Connection::run( $s ),
					'daily' => 1,
				),
				2 * DAY_IN_SECONDS
			);
		}
		MousePlayer_WC_Replay::clean_up( $s );
	}

	/**
	 * Content types a visitor can see, for the setting "Content types that are not recorded".
	 *
	 * @return array Post type => label.
	 */
	public static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$out[ $type ] = $object->labels->name;
		}
		return $out;
	}

	/**
	 * Is the request excluded by a page or time rule?
	 *
	 * @param array $s Settings.
	 * @return string Reason code (post_type, category, environment, ended) or '' if not excluded.
	 */
	public static function request_exclusion( $s ) {
		$time = self::time_exclusion( $s );
		if ( '' !== $time ) {
			return $time;
		}
		if ( is_singular() ) {
			return self::post_excluded( $s, (int) get_queried_object_id() );
		}
		$types = (array) $s['exclude_post_types'];
		if ( $types && is_post_type_archive( $types ) ) {
			return 'post_type';
		}
		if ( in_array( 'post', $types, true ) && ( is_home() || is_category() || is_tag() || is_date() || is_author() ) && ! is_front_page() ) {
			return 'post_type';
		}
		$cats = array_map( 'absint', (array) $s['exclude_product_cats'] );
		if ( $cats && function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term && array_intersect( array_merge( array( (int) $term->term_id ), get_ancestors( (int) $term->term_id, 'product_cat', 'taxonomy' ) ), $cats ) ) {
				return 'category';
			}
		}
		return '';
	}

	/**
	 * Rules that depend only on the time and the site: environment and end date.
	 *
	 * @param array $s Settings.
	 * @return string environment, ended or ''.
	 */
	public static function time_exclusion( $s ) {
		if ( ! empty( $s['production_only'] ) && 'production' !== wp_get_environment_type() ) {
			return 'environment';
		}
		if ( self::has_ended( $s ) ) {
			return 'ended';
		}
		return '';
	}

	/**
	 * Has the end date of the recording passed (in the time zone of the site)?
	 *
	 * @param array $s Settings.
	 * @return bool
	 */
	public static function has_ended( $s ) {
		$until = (string) $s['record_until'];
		if ( '' === $until || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ) {
			return false;
		}
		return wp_date( 'Y-m-d' ) > $until;
	}

	/**
	 * Is a single post, page or product excluded by its content type or its product category?
	 *
	 * @param array $s       Settings.
	 * @param int   $post_id Post ID.
	 * @return string post_type, category or ''.
	 */
	public static function post_excluded( $s, $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return '';
		}
		$type = get_post_type( $post_id );
		if ( $type && in_array( $type, (array) $s['exclude_post_types'], true ) ) {
			return 'post_type';
		}
		$cats = array_map( 'absint', (array) $s['exclude_product_cats'] );
		if ( $cats && 'product' === $type ) {
			$terms = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) ) {
				$all = array();
				foreach ( $terms as $term_id ) {
					$all[] = (int) $term_id;
					$all   = array_merge( $all, array_map( 'intval', get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) ) );
				}
				if ( array_intersect( $all, $cats ) ) {
					return 'category';
				}
			}
		}
		return '';
	}

	/**
	 * Human-readable explanation of a reason code of mouseplayer_wc_inactive_reason().
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function reason_text( $reason ) {
		$texts = array(
			''            => __( 'This page is recorded after consent.', 'mouseplayer-for-woocommerce' ),
			'off'         => __( 'Tracking is switched off or no Channel ID is set.', 'mouseplayer-for-woocommerce' ),
			'request'     => __( 'This kind of request is never recorded (admin, feed, embed, customizer).', 'mouseplayer-for-woocommerce' ),
			'role'        => __( 'Your user role is excluded, so your own visits are not recorded. Visitors see the page with MousePlayer.', 'mouseplayer-for-woocommerce' ),
			'meta'        => __( 'This page is set to "Do not record".', 'mouseplayer-for-woocommerce' ),
			'path'        => __( 'The address of this page starts with an excluded path.', 'mouseplayer-for-woocommerce' ),
			'post_type'   => __( 'This content type is not recorded.', 'mouseplayer-for-woocommerce' ),
			'category'    => __( 'This product category is not recorded.', 'mouseplayer-for-woocommerce' ),
			'environment' => __( 'This site is not a production site, and recording is limited to production.', 'mouseplayer-for-woocommerce' ),
			'ended'       => __( 'The end date of the recording has passed.', 'mouseplayer-for-woocommerce' ),
			'filter'      => __( 'The filter mouseplayer_wc_is_active switched tracking off for this request.', 'mouseplayer-for-woocommerce' ),
		);
		return isset( $texts[ $reason ] ) ? $texts[ $reason ] : '';
	}
}
