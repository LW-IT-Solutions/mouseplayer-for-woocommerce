<?php
/**
 * Shop inspector: on any page of the shop, administrators and shop managers see whether visitors are recorded
 * there and why not, the shop events and the page context of the page, the masked areas and the fields whose
 * typing is not recorded. It is a dry run: nothing is loaded from MousePlayer, nothing is sent and no order is
 * marked. Also the admin bar menu with "Inspect this page", "Do not record this page" and "Exclude this browser".
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shop inspector and admin bar menu.
 */
class MousePlayer_WC_Inspector {

	/**
	 * Query parameter that opens the inspector.
	 */
	const PARAM = 'mouseplayer_wc_inspect';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'data' ), 1 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 91 );
		add_action( 'admin_post_mouseplayer_wc_toggle_skip', array( __CLASS__, 'toggle_skip' ) );
	}

	/**
	 * May the current user use the inspector?
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Is the inspector open on this front-end request (valid link of the admin bar)?
	 *
	 * @return bool
	 */
	public static function is_on() {
		static $on = null;
		if ( null !== $on ) {
			return $on;
		}
		$on = false;
		if ( is_admin() || wp_doing_ajax() || ! isset( $_GET[ self::PARAM ] ) || ! is_string( $_GET[ self::PARAM ] ) || ! function_exists( 'wp_get_current_user' ) || ! self::allowed() ) {
			return $on;
		}
		$on = (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ), 'mouseplayer_wc_inspect' );
		return $on;
	}

	/**
	 * Address of the current page with the inspector open.
	 *
	 * @return string
	 */
	public static function inspect_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$url = remove_query_arg( self::PARAM, home_url( $uri ) );
		return add_query_arg( self::PARAM, wp_create_nonce( 'mouseplayer_wc_inspect' ), $url );
	}

	/**
	 * Scripts of the admin bar menu (exclude this browser) and of the inspector.
	 */
	public static function enqueue() {
		if ( ! is_admin_bar_showing() || ! self::allowed() ) {
			return;
		}
		wp_enqueue_script( 'mouseplayer-wc-bar', MOUSEPLAYER_WC_URL . 'assets/inspector.js', array(), MOUSEPLAYER_WC_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'mouseplayer-wc-bar',
			'mouseplayerWcBar',
			array(
				'isOut' => __( 'This browser is excluded', 'mouseplayer-for-woocommerce' ),
				'goOut' => __( 'Exclude this browser', 'mouseplayer-for-woocommerce' ),
			)
		);
		if ( self::is_on() ) {
			wp_enqueue_style( 'mouseplayer-wc-inspector', MOUSEPLAYER_WC_URL . 'assets/inspector.css', array(), MOUSEPLAYER_WC_VERSION );
		}
	}

	/**
	 * Data of the page for the inspector, before the footer scripts are printed.
	 */
	public static function data() {
		if ( ! self::is_on() || ! wp_script_is( 'mouseplayer-wc-bar', 'enqueued' ) ) {
			return;
		}
		$s       = mouseplayer_wc_get_settings();
		$visitor = mouseplayer_wc_inactive_reason( true );
		$own     = mouseplayer_wc_inactive_reason();
		$tracker = MousePlayer_WC_Tracker::instance();
		$cmps    = mouseplayer_wc_cmps();
		$modes   = array(
			'cmp_block'      => __( 'The consent tool blocks the snippet until consent', 'mouseplayer-for-woocommerce' ),
			'wp_consent_api' => __( 'WP Consent API (statistics category)', 'mouseplayer-for-woocommerce' ),
			'auto'           => __( 'Automatic detection or own banner', 'mouseplayer-for-woocommerce' ),
		);
		$events  = array();
		foreach ( $tracker ? $tracker->events() : array() as $event ) {
			$events[] = array(
				'name'   => (string) $event['n'],
				'params' => (array) $event['p'],
			);
		}
		$data = array(
			'recorded' => '' === $visitor,
			'reason'   => MousePlayer_WC_Rules::reason_text( $visitor ),
			'own'      => 'role' === $own ? __( 'Your own visits are not recorded (excluded role). This inspector shows what a visitor gets.', 'mouseplayer-for-woocommerce' ) : '',
			'consent'  => ( isset( $modes[ $s['consent_mode'] ] ) ? $modes[ $s['consent_mode'] ] : '' ) . ( 'cmp_block' === $s['consent_mode'] && isset( $cmps[ $s['consent_cmp'] ] ) ? ' – ' . $cmps[ $s['consent_cmp'] ]['name'] : '' ),
			'loader'   => array(
				'gpc'  => ! empty( $s['respect_gpc'] ),
				'dnt'  => ! empty( $s['respect_dnt'] ),
				'bots' => ! empty( $s['skip_bots'] ),
			),
			'events'   => $events,
			'context'  => $tracker && ! empty( $s['send_context'] ) ? MousePlayer_WC_Tracker::filter_context( $tracker->context() ) : array(),
			'roles'    => ! empty( $s['mark_roles'] ) ? MousePlayer_WC_Tracker::element_roles() : array(),
			'mask'     => MousePlayer_WC_Tracker::mask_selectors( $s ),
			'ignore'   => MousePlayer_WC_Tracker::ignore_selectors( $s ),
			'typing'   => ! empty( $s['ignore_typing'] ),
			'settings' => admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ),
			'text'     => array(
				'title'      => __( 'MousePlayer inspector', 'mouseplayer-for-woocommerce' ),
				'open'       => __( 'Inspector', 'mouseplayer-for-woocommerce' ),
				'close'      => __( 'Close', 'mouseplayer-for-woocommerce' ),
				'dry'        => __( 'Dry run: nothing is loaded from MousePlayer and nothing is sent.', 'mouseplayer-for-woocommerce' ),
				'yes'        => __( 'Visitors are recorded on this page after consent', 'mouseplayer-for-woocommerce' ),
				'no'         => __( 'Visitors are not recorded on this page', 'mouseplayer-for-woocommerce' ),
				'browser'    => __( 'This browser', 'mouseplayer-for-woocommerce' ),
				'b_ok'       => __( 'The MousePlayer script would be loaded in this browser.', 'mouseplayer-for-woocommerce' ),
				'b_opt_out'  => __( 'Not loaded: this browser is excluded (opt-out).', 'mouseplayer-for-woocommerce' ),
				'b_gpc'      => __( 'Not loaded: this browser sends Global Privacy Control.', 'mouseplayer-for-woocommerce' ),
				'b_dnt'      => __( 'Not loaded: this browser sends Do Not Track.', 'mouseplayer-for-woocommerce' ),
				'b_bot'      => __( 'Not loaded: this browser looks automated (bot or test robot).', 'mouseplayer-for-woocommerce' ),
				'consent'    => __( 'Consent', 'mouseplayer-for-woocommerce' ),
				'events'     => __( 'Shop events of this page', 'mouseplayer-for-woocommerce' ),
				'no_events'  => __( 'No shop event on this page. Events of clicks and cart changes follow when they happen.', 'mouseplayer-for-woocommerce' ),
				'context'    => __( 'Page context', 'mouseplayer-for-woocommerce' ),
				'no_context' => __( 'No page context on this page.', 'mouseplayer-for-woocommerce' ),
				'masked'     => __( 'Masked areas', 'mouseplayer-for-woocommerce' ),
				'ignored'    => __( 'Fields whose typing is not recorded', 'mouseplayer-for-woocommerce' ),
				'show'       => __( 'Show on the page', 'mouseplayer-for-woocommerce' ),
				'roles'      => __( 'Shop elements found', 'mouseplayer-for-woocommerce' ),
				'copy'       => __( 'Copy report', 'mouseplayer-for-woocommerce' ),
				'copied'     => __( 'Copied', 'mouseplayer-for-woocommerce' ),
				'copyFailed' => __( 'Copying is not allowed here. Select the text of the inspector and copy it with Ctrl+C.', 'mouseplayer-for-woocommerce' ),
				'no_roles'   => __( 'None found on this page.', 'mouseplayer-for-woocommerce' ),
				'roles_off'  => __( 'Off: the shop elements are not marked (setting "Mark the shop elements for MousePlayer").', 'mouseplayer-for-woocommerce' ),
				'settings'   => __( 'Settings', 'mouseplayer-for-woocommerce' ),
			),
		);
		wp_add_inline_script( 'mouseplayer-wc-bar', 'window.mouseplayerWcInspector=' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Admin bar menu on front-end pages.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( is_admin() || ! is_object( $bar ) || ! self::allowed() || ! $bar->get_node( 'mouseplayer-wc' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'parent' => 'mouseplayer-wc',
				'id'     => 'mouseplayer-wc-inspect',
				'title'  => esc_html__( 'Inspect this page', 'mouseplayer-for-woocommerce' ),
				'href'   => self::inspect_url(),
			)
		);
		$post_id = is_singular( MousePlayer_WC_Admin_Tools::skip_types() ) ? (int) get_queried_object_id() : 0;
		if ( $post_id && current_user_can( 'edit_post', $post_id ) ) {
			$bar->remove_node( 'mouseplayer-wc-edit' );
			$skip = (bool) get_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META, true );
			$bar->add_node(
				array(
					'parent' => 'mouseplayer-wc',
					'id'     => 'mouseplayer-wc-toggle',
					'title'  => esc_html( $skip ? __( 'Record this page again', 'mouseplayer-for-woocommerce' ) : __( 'Do not record this page', 'mouseplayer-for-woocommerce' ) ),
					'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=mouseplayer_wc_toggle_skip&post=' . $post_id ), 'mouseplayer_wc_toggle_skip_' . $post_id ),
				)
			);
		}
		$bar->add_node(
			array(
				'parent' => 'mouseplayer-wc',
				'id'     => 'mouseplayer-wc-browser',
				'title'  => esc_html__( 'Exclude this browser', 'mouseplayer-for-woocommerce' ),
				'href'   => '#',
				'meta'   => array(
					'class' => 'mouseplayer-wc-browser-toggle',
					'title' => __( 'Team devices: the MousePlayer script is not loaded in this browser, also when you are logged out.', 'mouseplayer-for-woocommerce' ),
				),
			)
		);
		if ( current_user_can( 'manage_options' ) ) {
			$bar->add_node(
				array(
					'parent' => 'mouseplayer-wc',
					'id'     => 'mouseplayer-wc-settings',
					'title'  => esc_html__( 'Settings', 'mouseplayer-for-woocommerce' ),
					'href'   => admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ),
				)
			);
		}
	}

	/**
	 * Switch "Do not record" of a page from the admin bar and go back to the page.
	 */
	public static function toggle_skip() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'mouseplayer_wc_toggle_skip_' . $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! in_array( get_post_type( $post_id ), MousePlayer_WC_Admin_Tools::skip_types(), true ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		if ( get_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META, true ) ) {
			delete_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META );
		} else {
			update_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META, true );
		}
		$back = get_permalink( $post_id );
		wp_safe_redirect( $back ? $back : home_url( '/' ) );
		exit;
	}
}
