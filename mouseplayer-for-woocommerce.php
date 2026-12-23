<?php
/**
 * Plugin Name:       MousePlayer for WooCommerce
 * Plugin URI:        https://github.com/LW-IT-Solutions/mouseplayer-for-woocommerce
 * Description:       Session replay and heatmaps from MousePlayer for WooCommerce, with consent handling, masking of checkout and account pages, and the six ecommerce funnel events.
 * Version:           1.5.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            LW IT Solutions
 * Author URI:        https://www.lukaswojcik.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mouseplayer-for-woocommerce
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MOUSEPLAYER_WC_VERSION', '1.5.0' );
define( 'MOUSEPLAYER_WC_FILE', __FILE__ );
define( 'MOUSEPLAYER_WC_PATH', plugin_dir_path( __FILE__ ) );
define( 'MOUSEPLAYER_WC_URL', plugin_dir_url( __FILE__ ) );
define( 'MOUSEPLAYER_WC_OPTION', 'mouseplayer_wc_settings' );
define( 'MOUSEPLAYER_WC_KEY_OPTION', 'mouseplayer_wc_api_key' );
define( 'MOUSEPLAYER_WC_SKIP_META', '_mouseplayer_wc_skip' );

/**
 * Address of a page on the MousePlayer website (privacy policy, terms, data access).
 *
 * @param string $path Path starting with a slash.
 * @return string
 */
function mouseplayer_wc_site_url( $path ) {
	return 'https://www.mouseplayer.com' . $path;
}

/**
 * Hidden text for links that open in a new tab, for screen readers.
 *
 * @return string HTML: a screen reader text, escaped.
 */
function mouseplayer_wc_new_tab() {
	return '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'mouseplayer-for-woocommerce' ) . '</span>';
}

/**
 * Link that opens in a new tab, with the hidden note for screen readers.
 *
 * @param string $url   Address.
 * @param string $text  Link text (plain text).
 * @param string $css_class Optional class.
 * @return string Escaped HTML.
 */
function mouseplayer_wc_ext_link( $url, $text, $css_class = '' ) {
	return '<a' . ( '' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '' ) . ' href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . mouseplayer_wc_new_tab() . '</a>';
}

require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-connection.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-setup.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-settings.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-tracker.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-admin-tools.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-blocks.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-health.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-rules.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-replay.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-inspector.php';
require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-history.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MOUSEPLAYER_WC_PATH . 'includes/class-mouseplayer-wc-cli.php';
}

/**
 * Default settings. Tracking is off until a Channel ID is entered and tracking is switched on.
 *
 * @return array
 */
function mouseplayer_wc_defaults() {
	return array(
		'enabled'              => 0,
		'channel_id'           => '',
		'api_key'              => '',
		'consent_mode'         => 'auto',
		'consent_cmp'          => '',
		'exclude_roles'        => array( 'administrator', 'shop_manager' ),
		'mask_checkout'        => 1,
		'mask_cart'            => 0,
		'ignore_typing'        => 1,
		'identify_customers'   => 0,
		'ev_view_item_list'    => 1,
		'ev_select_item'       => 1,
		'ev_view_item'         => 1,
		'ev_add_to_cart'       => 1,
		'ev_begin_checkout'    => 1,
		'ev_purchase'          => 1,
		'ev_view_cart'         => 0,
		'ev_remove_from_cart'  => 0,
		'purchase_statuses'    => array( 'processing', 'completed', 'on-hold' ),
		'send_value'           => 1,
		'send_context'         => 1,
		'mark_roles'           => 1,
		'console_log'          => 0,
		'exclude_paths'        => '',
		'verify_token'         => '',
		// Since 1.4.0. New kinds of data are off until switched on.
		'link_orders'          => 0,
		'link_retention'       => 90,
		'ev_shipping_payment'  => 0,
		'ev_checkout_error'    => 0,
		'ev_coupon'            => 0,
		'send_coupon_code'     => 0,
		'ev_search'            => 0,
		'send_search_term'     => 0,
		'ev_filter'            => 0,
		'send_customer_type'   => 0,
		'checkout_steps'       => 0,
		'skip_bots'            => 1,
		'respect_gpc'          => 1,
		'respect_dnt'          => 0,
		'production_only'      => 0,
		'record_until'         => '',
		'exclude_post_types'   => array(),
		'exclude_product_cats' => array(),
		'mask_reviews'         => 1,
		'ignore_search_typing' => 0,
		'mask_selectors'       => '',
		'daily_check'          => 0,
	);
}

/**
 * Settings merged with the defaults.
 *
 * The API key is kept in an option of its own that is not autoloaded
 * (MOUSEPLAYER_WC_KEY_OPTION); version 1.0.0 stored it in the settings array,
 * which is still read until mouseplayer_wc_move_api_key() has moved it.
 *
 * @return array
 */
function mouseplayer_wc_get_settings() {
	$saved = get_option( MOUSEPLAYER_WC_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$settings = wp_parse_args( $saved, mouseplayer_wc_defaults() );
	$key      = (string) get_option( MOUSEPLAYER_WC_KEY_OPTION, '' );
	if ( '' !== $key ) {
		$settings['api_key'] = $key;
	}
	$settings['api_key'] = (string) $settings['api_key'];
	return $settings;
}

/**
 * Moves an API key saved by version 1.0.0 out of the autoloaded settings into
 * its own option. Runs before the setting is registered, so that the
 * settings sanitizer is not involved.
 */
function mouseplayer_wc_move_api_key() {
	$saved = get_option( MOUSEPLAYER_WC_OPTION, array() );
	if ( ! is_array( $saved ) || ! array_key_exists( 'api_key', $saved ) ) {
		return;
	}
	$key = sanitize_text_field( (string) $saved['api_key'] );
	if ( '' !== $key && '' === (string) get_option( MOUSEPLAYER_WC_KEY_OPTION, '' ) ) {
		update_option( MOUSEPLAYER_WC_KEY_OPTION, $key, false );
	}
	unset( $saved['api_key'] );
	update_option( MOUSEPLAYER_WC_OPTION, $saved );
}
add_action( 'admin_init', 'mouseplayer_wc_move_api_key', 5 );

/**
 * Consent tools and the script attributes MousePlayer documents for blocking the snippet until consent.
 *
 * @return array Key => array( 'name' => label, 'attributes' => array ).
 */
function mouseplayer_wc_cmps() {
	$cmps = array(
		'consented'      => array(
			'name'       => 'Consented.eu',
			'attributes' => array(
				'type'           => 'text/plain',
				'data-consented' => 'mouseplayer',
			),
		),
		'usercentrics'   => array(
			'name'       => 'Usercentrics',
			'attributes' => array(
				'type'              => 'text/plain',
				'data-usercentrics' => 'MousePlayer',
			),
		),
		'cookiebot'      => array(
			'name'       => 'Cookiebot',
			'attributes' => array(
				'type'               => 'text/plain',
				'data-cookieconsent' => 'statistics',
			),
		),
		'onetrust'       => array(
			'name'       => 'OneTrust',
			'attributes' => array(
				'type'  => 'text/plain',
				'class' => 'optanon-category-C0002',
			),
		),
		'consentmanager' => array(
			'name'       => 'consentmanager',
			'attributes' => array(
				'type'             => 'text/plain',
				'class'            => 'cmplazyload',
				'data-cmp-purpose' => '1',
			),
		),
		'borlabs'        => array(
			'name'       => 'Borlabs Cookie',
			'attributes' => array(
				'type'                        => 'text/template',
				'data-borlabs-cookie-blocker' => '',
			),
		),
		'complianz'      => array(
			'name'       => 'Complianz',
			'attributes' => array(
				'type'          => 'text/plain',
				'data-category' => 'statistics',
			),
		),
	);

	/**
	 * Filters the list of consent tools and the attributes used to block the MousePlayer snippet.
	 *
	 * @param array $cmps Key => array( 'name' => string, 'attributes' => array ).
	 */
	return (array) apply_filters( 'mouseplayer_wc_cmps', $cmps );
}

/**
 * Is the current visitor excluded from recording by role?
 *
 * @param array $s Settings.
 * @return bool
 */
function mouseplayer_wc_is_excluded_user( $s ) {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$roles = (array) wp_get_current_user()->roles;
	// In a network a super admin is an administrator on every site, also without a role there.
	if ( is_multisite() && is_super_admin() ) {
		$roles[] = 'administrator';
	}
	return (bool) array_intersect( $roles, (array) $s['exclude_roles'] );
}

/**
 * Excluded paths from the settings: one per line, each starting with a slash.
 *
 * @param array $s Settings.
 * @return string[]
 */
function mouseplayer_wc_excluded_paths( $s ) {
	$paths = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['exclude_paths'] ) as $line ) {
		$line = trim( $line );
		if ( '' !== $line && '/' === $line[0] ) {
			$paths[] = strtolower( $line );
		}
	}
	return array_slice( array_values( array_unique( $paths ) ), 0, 50 );
}

/**
 * Is the current front-end page excluded from recording, by its "Do not record" setting or by an excluded path?
 *
 * @param array $s Settings.
 * @return string 'meta', 'path' or '' if the page is not excluded.
 */
function mouseplayer_wc_page_exclusion( $s ) {
	if ( is_singular() && get_post_meta( (int) get_queried_object_id(), MOUSEPLAYER_WC_SKIP_META, true ) ) {
		return 'meta';
	}
	if ( isset( $_SERVER['REQUEST_URI'] ) && mouseplayer_wc_path_excluded( $s, sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ) {
		return 'path';
	}
	return '';
}

/**
 * Does an address of this site start with one of the excluded paths?
 *
 * @param array  $s   Settings.
 * @param string $url Address or path.
 * @return bool
 */
function mouseplayer_wc_path_excluded( $s, $url ) {
	$paths = mouseplayer_wc_excluded_paths( $s );
	if ( ! $paths ) {
		return false;
	}
	$path = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
	$base = rtrim( strtolower( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ), '/' );
	if ( '' !== $base && 0 === strpos( $path, $base ) ) {
		$path = (string) substr( $path, strlen( $base ) );
	}
	foreach ( $paths as $prefix ) {
		if ( 0 === strpos( $path, $prefix ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Is the page a cart event comes from excluded ("Do not record" or an excluded path)? Cart events are also
 * recorded in AJAX and Store API requests; there the page is the referring page of this site.
 *
 * @param array $s Settings.
 * @return bool
 */
function mouseplayer_wc_source_page_excluded( $s ) {
	if ( '' !== MousePlayer_WC_Rules::time_exclusion( $s ) ) {
		return true;
	}
	// WooCommerce AJAX (wc-ajax) defines DOING_AJAX as well, so wp_doing_ajax() covers it.
	$home = wp_parse_url( home_url() );
	$host = strtolower( isset( $home['host'] ) ? (string) $home['host'] : '' );
	if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		$url = (string) wp_get_referer();
		if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host ) {
			return false;
		}
	} elseif ( isset( $_SERVER['REQUEST_URI'] ) ) {
		$port = isset( $home['port'] ) ? ':' . (int) $home['port'] : '';
		$url  = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . $host . $port . sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	} else {
		return false;
	}
	if ( mouseplayer_wc_path_excluded( $s, $url ) ) {
		return true;
	}
	$post_id = url_to_postid( $url );
	if ( $post_id > 0 && ( get_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META, true ) || '' !== MousePlayer_WC_Rules::post_excluded( $s, $post_id ) ) ) {
		return true;
	}
	return false;
}

/**
 * Is tracking active for the current front-end request?
 *
 * @return bool
 */
function mouseplayer_wc_is_active() {
	return '' === mouseplayer_wc_inactive_reason();
}

/**
 * Why tracking is not active for the current front-end request.
 *
 * Every reason here is the same for all visitors of a page (settings, role of a logged-in user, the page
 * itself), so cached pages stay correct. Decisions that depend on the browser (Global Privacy Control, Do Not
 * Track, bots, the visitor's own opt-out) are made in the browser by assets/loader.js.
 *
 * @return string Empty if active, otherwise a reason code: off, request, role, meta, path, post_type,
 *                category, environment, ended or filter.
 */
function mouseplayer_wc_inactive_reason( $as_visitor = false ) {
	$s = mouseplayer_wc_get_settings();

	if ( empty( $s['enabled'] ) || '' === (string) $s['channel_id'] ) {
		return 'off';
	}
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_embed() || is_customize_preview() || is_robots() ) {
		return 'request';
	}
	if ( ! $as_visitor && mouseplayer_wc_is_excluded_user( $s ) ) {
		return 'role';
	}
	$page = mouseplayer_wc_page_exclusion( $s );
	if ( '' !== $page ) {
		return $page;
	}
	$rule = MousePlayer_WC_Rules::request_exclusion( $s );
	if ( '' !== $rule ) {
		return $rule;
	}

	/**
	 * Lets a shop switch tracking off for a request, for example for test orders.
	 *
	 * @param bool $active Whether the snippet and events are printed.
	 */
	return (bool) apply_filters( 'mouseplayer_wc_is_active', true ) ? '' : 'filter';
}

/**
 * Hand a custom event of a theme or another plugin to MousePlayer, together with the shop events of the current
 * page view. Like the shop events it waits in the browser until the recording has started (after consent).
 *
 * Example: mouseplayer_wc_track_event( 'size_guide_opened', array( 'product_id' => 42 ) );
 *
 * @param string $name   Event name: a-z, 0-9 and _, up to 40 characters.
 * @param array  $params Flat parameters: text (up to 200 characters), numbers, true/false; at most 25.
 * @return bool Whether the event was added (false if tracking is not active on this page or the name is invalid).
 */
function mouseplayer_wc_track_event( $name, $params = array() ) {
	$tracker = MousePlayer_WC_Tracker::instance();
	return $tracker ? $tracker->track_custom( $name, $params ) : false;
}

/**
 * Declare compatibility with order tables (HPOS) and the cart and checkout blocks.
 */
function mouseplayer_wc_declare_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MOUSEPLAYER_WC_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MOUSEPLAYER_WC_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'mouseplayer_wc_declare_compatibility' );

/**
 * Tell the WP Consent API that this plugin asks for consent through it.
 */
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

/**
 * Settings link in the plugin list.
 *
 * @param array $links Existing links.
 * @return array
 */
function mouseplayer_wc_action_links( $links ) {
	$url = admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'mouseplayer-for-woocommerce' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mouseplayer_wc_action_links' );

/**
 * Suggested text for the privacy policy guide (Settings > Privacy).
 */
function mouseplayer_wc_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	wp_add_privacy_policy_content( 'MousePlayer for WooCommerce', wp_kses_post( mouseplayer_wc_privacy_policy_text( mouseplayer_wc_get_settings() ) ) );
}
add_action( 'admin_init', 'mouseplayer_wc_privacy_policy_content' );

/**
 * The suggested privacy policy text, following the current settings.
 *
 * @param array $s Settings.
 * @return string HTML.
 */
function mouseplayer_wc_privacy_policy_text( $s ) {
	$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'With tracking switched on, every shop page loads the MousePlayer script from mouseplayer.com, which transmits the visitor\'s IP address and browser information to MousePlayer. With the option "My consent tool blocks the snippet" this happens only after consent; with the other consent options the script loads with the page and waits. The MousePlayer script records the visit and the plugin hands shop events to it only after the visitor has consented. The suggested text below follows the current settings of the plugin; adapt it to your consent tool.', 'mouseplayer-for-woocommerce' ) . '</p>';
	$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'mouseplayer-for-woocommerce' ) . ' </strong>';
	$text .= esc_html__( 'With your consent, this shop uses MousePlayer, a session replay and analytics service, to understand how visitors use the shop. MousePlayer records page views, clicks, scrolling, mouse movements and the content of the pages as you see them, together with browser, device and approximate location derived from the IP address.', 'mouseplayer-for-woocommerce' ) . ' ';
	if ( ! empty( $s['ignore_typing'] ) ) {
		$text .= esc_html__( 'Typed text in checkout and account forms is not recorded.', 'mouseplayer-for-woocommerce' ) . ' ';
	}
	if ( ! empty( $s['mask_checkout'] ) ) {
		$text .= esc_html__( 'The content of the checkout, order confirmation and account pages is masked before it leaves your browser.', 'mouseplayer-for-woocommerce' ) . ' ';
	}
	$text .= esc_html__( 'What is typed into password and payment fields is replaced by asterisks before it is sent.', 'mouseplayer-for-woocommerce' ) . ' ';
	if ( MousePlayer_WC_Setup::funnel_count( $s ) > 0 || ! empty( $s['ev_view_cart'] ) || ! empty( $s['ev_remove_from_cart'] ) ) {
		$text .= ( ! empty( $s['send_value'] )
			? esc_html__( 'The shop also sends shopping steps such as product views, add to cart, checkout and purchase with prices, order value and currency.', 'mouseplayer-for-woocommerce' )
			: esc_html__( 'The shop also sends shopping steps such as product views, add to cart, checkout and purchase, without prices.', 'mouseplayer-for-woocommerce' ) ) . ' ';
	}
	$extras = array();
	if ( ! empty( $s['ev_shipping_payment'] ) ) {
		$extras[] = __( 'the chosen shipping and payment method', 'mouseplayer-for-woocommerce' );
	}
	if ( ! empty( $s['ev_checkout_error'] ) ) {
		$extras[] = __( 'the names of checkout fields with an error (never what was typed)', 'mouseplayer-for-woocommerce' );
	}
	if ( ! empty( $s['ev_coupon'] ) ) {
		$extras[] = ! empty( $s['send_coupon_code'] ) ? __( 'applied coupons with their code', 'mouseplayer-for-woocommerce' ) : __( 'that a coupon was applied, without its code', 'mouseplayer-for-woocommerce' );
	}
	if ( ! empty( $s['ev_search'] ) ) {
		$extras[] = ! empty( $s['send_search_term'] ) ? __( 'searches with the search term and the number of results', 'mouseplayer-for-woocommerce' ) : __( 'the number of results of searches, without the search term', 'mouseplayer-for-woocommerce' );
	}
	if ( ! empty( $s['ev_filter'] ) ) {
		$extras[] = __( 'the sorting and number of filters of product lists', 'mouseplayer-for-woocommerce' );
	}
	if ( ! empty( $s['send_customer_type'] ) ) {
		$extras[] = __( 'whether a buyer is a new or returning customer', 'mouseplayer-for-woocommerce' );
	}
	if ( $extras ) {
		/* translators: %s: list of data. */
		$text .= esc_html( sprintf( __( 'In addition: %s.', 'mouseplayer-for-woocommerce' ), implode( '; ', $extras ) ) ) . ' ';
	}
	if ( ! empty( $s['identify_customers'] ) ) {
		$text .= esc_html__( 'If you are logged in to a customer account, a pseudonym derived from your account (never your email address) links your visits.', 'mouseplayer-for-woocommerce' ) . ' ';
	}
	if ( ! empty( $s['link_orders'] ) ) {
		/* translators: %d: number of days. */
		$text .= esc_html( sprintf( __( 'When you place an order, the shop stores the ID of your MousePlayer session with the order, so that the shop team can watch the recording of the visit that led to it. The link is removed after %d days, and it is part of the personal data export and erasure of this shop.', 'mouseplayer-for-woocommerce' ), (int) $s['link_retention'] ) ) . ' ';
	}
	if ( ! empty( $s['respect_gpc'] ) || ! empty( $s['respect_dnt'] ) ) {
		$text .= esc_html( ! empty( $s['respect_dnt'] ) ? __( 'If your browser sends Global Privacy Control or Do Not Track, MousePlayer is not loaded at all.', 'mouseplayer-for-woocommerce' ) : __( 'If your browser sends Global Privacy Control, MousePlayer is not loaded at all.', 'mouseplayer-for-woocommerce' ) ) . ' ';
	}
	$text .= esc_html__( 'MousePlayer stores a random visitor ID in your browser\'s local storage, and the shop keeps the IDs of shopping steps already sent in your browser\'s session storage until the tab is closed, so that none is sent twice. You can withdraw your consent at any time in the consent settings of this shop.', 'mouseplayer-for-woocommerce' ) . ' ';
	$text .= esc_html__( 'With the button "Do not record my visits in this browser" (block "MousePlayer opt-out" or shortcode [mouseplayer_opt_out]) you can switch MousePlayer off in your browser for good; the choice is stored only in its local storage.', 'mouseplayer-for-woocommerce' ) . '</p>';
	$text .= '<p>' . sprintf(
		/* translators: 1: MousePlayer privacy policy URL, 2: MousePlayer self-service data access URL. */
		wp_kses_post( __( 'Privacy policy of MousePlayer: <a href="%1$s">%1$s</a>. Visitors can see the data recorded about their browser at <a href="%2$s">%2$s</a>; the shortcode [mouseplayer_privacy_link] and the block "MousePlayer privacy link" print a link that already contains the visitor ID of the current browser.', 'mouseplayer-for-woocommerce' ) ),
		esc_url( mouseplayer_wc_site_url( '/en/company/privacy-policy' ) ),
		esc_url( mouseplayer_wc_site_url( '/my-data' ) )
	) . '</p>';

	return $text;
}

/**
 * Remember since when the plugin is active; uninstall only has to look at orders from then on.
 */
function mouseplayer_wc_activate() {
	add_option( 'mouseplayer_wc_since', time(), '', false );
}
register_activation_hook( __FILE__, 'mouseplayer_wc_activate' );

/**
 * Remove the scheduled tasks of the plugin (daily connection check, clean-up of order links).
 */
function mouseplayer_wc_deactivate() {
	wp_clear_scheduled_hook( 'mouseplayer_wc_daily' );
}
register_deactivation_hook( __FILE__, 'mouseplayer_wc_deactivate' );

new MousePlayer_WC_Settings();
new MousePlayer_WC_Tracker();
MousePlayer_WC_Admin_Tools::init();
MousePlayer_WC_Blocks::init();
MousePlayer_WC_Health::init();
MousePlayer_WC_Rules::init();
MousePlayer_WC_Replay::init();
MousePlayer_WC_Inspector::init();
MousePlayer_WC_History::init();
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'mouseplayer', 'MousePlayer_WC_CLI' );
}
