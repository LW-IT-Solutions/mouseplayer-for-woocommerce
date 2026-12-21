<?php
/**
 * Admin tools around the settings page: connection check without reload, export, import and reset of the
 * settings, the dashboard widget, the admin bar status, the setup notice, the "Do not record" box in the editor
 * and the MousePlayer box on orders.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything here works on the site itself. The only request to MousePlayer is the connection check, and it runs
 * only when an administrator clicks "Check connection" (or runs wp mouseplayer check).
 */
class MousePlayer_WC_Admin_Tools {

	/**
	 * User meta that hides the setup notice.
	 */
	const NOTICE_META = 'mouseplayer_wc_notice_hidden';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_mouseplayer_wc_check', array( __CLASS__, 'ajax_check' ) );
		add_action( 'admin_post_mouseplayer_wc_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_mouseplayer_wc_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_post_mouseplayer_wc_reset', array( __CLASS__, 'reset' ) );
		add_action( 'admin_post_mouseplayer_wc_hide_notice', array( __CLASS__, 'hide_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_setup' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'admin_bar_style' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_skip' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'list_hooks' ) );
	}

	/**
	 * Column "MousePlayer" and bulk actions in the lists of pages, posts and products.
	 */
	public static function list_hooks() {
		foreach ( self::skip_types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'list_column' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'list_cell' ), 10, 2 );
			add_filter( 'bulk_actions-edit-' . $type, array( __CLASS__, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-' . $type, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		}
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
		add_filter( 'default_hidden_columns', array( __CLASS__, 'hidden_column' ), 10, 2 );
	}

	/**
	 * Add the column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function list_column( $columns ) {
		$columns['mouseplayer_wc'] = '<span class="dashicons dashicons-video-alt3" aria-hidden="true" title="' . esc_attr__( 'MousePlayer', 'mouseplayer-for-woocommerce' ) . '"></span><span class="screen-reader-text">' . esc_html__( 'MousePlayer', 'mouseplayer-for-woocommerce' ) . '</span>';
		return $columns;
	}

	/**
	 * The column is hidden until it is switched on under Screen Options, unless a page of the list is excluded.
	 *
	 * @param string[]  $hidden Hidden columns.
	 * @param WP_Screen $screen Screen.
	 * @return string[]
	 */
	public static function hidden_column( $hidden, $screen ) {
		if ( $screen && 'edit' === $screen->base && in_array( $screen->post_type, self::skip_types(), true ) ) {
			$hidden[] = 'mouseplayer_wc';
		}
		return $hidden;
	}

	/**
	 * Cell of the column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function list_cell( $column, $post_id ) {
		if ( 'mouseplayer_wc' !== $column ) {
			return;
		}
		if ( get_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META, true ) ) {
			echo '<span class="dashicons dashicons-hidden" aria-hidden="true"></span> ' . esc_html__( 'Not recorded', 'mouseplayer-for-woocommerce' );
			return;
		}
		$s    = mouseplayer_wc_get_settings();
		$rule = MousePlayer_WC_Rules::post_excluded( $s, (int) $post_id );
		if ( $rule ) {
			echo '<span class="dashicons dashicons-filter" aria-hidden="true"></span> ' . esc_html__( 'Excluded by a rule', 'mouseplayer-for-woocommerce' );
			return;
		}
		echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'Recorded after consent', 'mouseplayer-for-woocommerce' ) . '</span>';
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['mouseplayer_wc_skip']   = __( 'MousePlayer: do not record', 'mouseplayer-for-woocommerce' );
		$actions['mouseplayer_wc_record'] = __( 'MousePlayer: record again', 'mouseplayer-for-woocommerce' );
		return $actions;
	}

	/**
	 * Run a bulk action (WordPress has checked the nonce of the list).
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Post IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'mouseplayer_wc_skip', 'mouseplayer_wc_record' ), true ) ) {
			return $redirect;
		}
		$done = 0;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			if ( 'mouseplayer_wc_skip' === $action ) {
				update_post_meta( $id, MOUSEPLAYER_WC_SKIP_META, 1 );
			} else {
				delete_post_meta( $id, MOUSEPLAYER_WC_SKIP_META );
			}
			++$done;
		}
		return add_query_arg(
			array(
				'mouseplayer_wc_bulk' => 'mouseplayer_wc_skip' === $action ? 'skip' : 'record',
				'mouseplayer_wc_n'    => $done,
			),
			remove_query_arg( array( 'mouseplayer_wc_bulk', 'mouseplayer_wc_n' ), $redirect )
		);
	}

	/**
	 * Result of a bulk action.
	 */
	public static function bulk_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows the result of a bulk action WordPress has verified.
		if ( empty( $_GET['mouseplayer_wc_bulk'] ) || ! is_string( $_GET['mouseplayer_wc_bulk'] ) || ! isset( $_GET['mouseplayer_wc_n'] ) || ! is_scalar( $_GET['mouseplayer_wc_n'] ) ) {
			return;
		}
		$kind = sanitize_key( wp_unslash( $_GET['mouseplayer_wc_bulk'] ) );
		$n    = absint( $_GET['mouseplayer_wc_n'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		/* translators: %s: number of entries. */
		$text = 'skip' === $kind ? _n( 'MousePlayer no longer records %s entry.', 'MousePlayer no longer records %s entries.', $n, 'mouseplayer-for-woocommerce' ) : _n( 'MousePlayer records %s entry again.', 'MousePlayer records %s entries again.', $n, 'mouseplayer-for-woocommerce' );
		wp_admin_notice(
			esc_html( sprintf( $text, number_format_i18n( $n ) ) ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Post types with the "Do not record" box.
	 *
	 * @return string[]
	 */
	public static function skip_types() {
		return array_values( array_intersect( array( 'page', 'post', 'product' ), get_post_types( array( 'public' => true ) ) ) );
	}

	// ------------------------------------------------------------------
	// Connection check without reload
	// ------------------------------------------------------------------

	/**
	 * Run the connection check for admin.js and answer with the rendered result.
	 */
	public static function ajax_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ) ), 403 );
		}
		check_ajax_referer( 'mouseplayer_wc_check' );

		$s = mouseplayer_wc_get_settings();
		if ( '' === (string) $s['channel_id'] ) {
			wp_send_json_error( array( 'message' => __( 'No Channel ID yet. Copy it from your MousePlayer project (Project > Code).', 'mouseplayer-for-woocommerce' ) ), 400 );
		}
		$check = array(
			'time' => time(),
			'rows' => MousePlayer_WC_Connection::run( $s ),
		);
		set_transient( MousePlayer_WC_Settings::CHECK_KEY, $check, DAY_IN_SECONDS );

		ob_start();
		MousePlayer_WC_Settings::check_result( $check );
		$html = (string) ob_get_clean();

		$statuses = array();
		foreach ( $check['rows'] as $row ) {
			$statuses[] = isset( $row['status'] ) ? (string) $row['status'] : 'info';
		}
		wp_send_json_success(
			array(
				'html'     => $html,
				'status'   => MousePlayer_WC_Setup::check_status(),
				'statuses' => $statuses,
				'score'    => MousePlayer_WC_Setup::score( $s ),
				'tile'     => self::connection_tile( $s, $check ),
			)
		);
	}

	/**
	 * The connection tile after a check: the worse of the saved setup and the check, as on the settings page.
	 *
	 * @param array $s     Settings.
	 * @param array $check Connection check.
	 * @return string HTML.
	 */
	private static function connection_tile( $s, $check ) {
		$status = empty( $s['enabled'] ) ? 'warning' : 'ok';
		$status = MousePlayer_WC_Settings::worse_status( $status, $check );
		ob_start();
		MousePlayer_WC_Settings::tile( $status, __( 'Connection', 'mouseplayer-for-woocommerce' ), MousePlayer_WC_Settings::tile_word( $status ), 'connection' );
		return (string) ob_get_clean();
	}

	// ------------------------------------------------------------------
	// Export, import, reset
	// ------------------------------------------------------------------

	/**
	 * Settings as an exportable array, without the API key.
	 *
	 * @return array
	 */
	public static function export_data() {
		$s = mouseplayer_wc_get_settings();
		unset( $s['api_key'] );
		return array(
			'plugin'   => 'mouseplayer-for-woocommerce',
			'version'  => MOUSEPLAYER_WC_VERSION,
			'settings' => array_intersect_key( $s, mouseplayer_wc_defaults() ),
		);
	}

	/**
	 * Apply imported settings through the same validation as the settings form.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return true|WP_Error
	 */
	public static function import_data( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['plugin'], $data['settings'] ) || 'mouseplayer-for-woocommerce' !== $data['plugin'] || ! is_array( $data['settings'] ) ) {
			return new WP_Error( 'mouseplayer_wc_import', __( 'This is not an export of MousePlayer for WooCommerce.', 'mouseplayer-for-woocommerce' ) );
		}
		$input = array_intersect_key( $data['settings'], mouseplayer_wc_defaults() );
		unset( $input['api_key'] );
		// Missing keys keep their current value; checkboxes are sent as on or off by the form, so fill them in.
		$current = mouseplayer_wc_get_settings();
		foreach ( mouseplayer_wc_defaults() as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$input[ $key ] = $current[ $key ];
			}
		}
		$settings = new MousePlayer_WC_Settings( false );
		update_option( MOUSEPLAYER_WC_OPTION, $settings->sanitize( $input ) );
		return true;
	}

	/**
	 * Download the settings as JSON.
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_export' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="mouseplayer-for-woocommerce-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( self::export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import pasted settings.
	 */
	public static function import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_import' );
		// The JSON is decoded and every value then goes through the sanitize callback of the settings.
		$raw = isset( $_POST['mouseplayer_wc_json'] ) && is_string( $_POST['mouseplayer_wc_json'] ) ? sanitize_textarea_field( wp_unslash( $_POST['mouseplayer_wc_json'] ) ) : '';
		if ( '' === trim( $raw ) ) {
			self::back( 'import_empty' );
		}
		$data = json_decode( $raw, true );
		if ( null === $data ) {
			self::back( 'import_json' );
		}
		$result = self::import_data( $data );
		self::back( is_wp_error( $result ) ? 'import_failed' : 'imported' );
	}

	/**
	 * Reset all settings.
	 */
	public static function reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_reset' );
		self::reset_all();
		self::back( 'reset' );
	}

	/**
	 * Delete settings, API key and the last check.
	 */
	public static function reset_all() {
		// Log the reset, so that "Undo the last save" brings the settings back (the API key is not kept).
		MousePlayer_WC_History::changed( mouseplayer_wc_get_settings(), mouseplayer_wc_defaults() );
		delete_option( MOUSEPLAYER_WC_OPTION );
		delete_option( MOUSEPLAYER_WC_KEY_OPTION );
		delete_transient( MousePlayer_WC_Settings::CHECK_KEY );
	}

	/**
	 * Back to the settings page with a notice.
	 *
	 * @param string $code Notice code.
	 */
	private static function back( $code ) {
		$texts = array(
			'imported'      => array( 'success', __( 'Settings imported.', 'mouseplayer-for-woocommerce' ) ),
			'import_failed' => array( 'error', __( 'The settings could not be imported. Paste the complete content of an exported file.', 'mouseplayer-for-woocommerce' ) ),
			'import_empty'  => array( 'error', __( 'Paste the exported settings first.', 'mouseplayer-for-woocommerce' ) ),
			'import_json'   => array( 'error', __( 'The pasted text is not valid JSON. Paste the complete content of an exported file, from { to }.', 'mouseplayer-for-woocommerce' ) ),
			'reset'         => array( 'success', __( 'All settings were reset. Tracking is off.', 'mouseplayer-for-woocommerce' ) ),
		);
		if ( isset( $texts[ $code ] ) ) {
			add_settings_error( MOUSEPLAYER_WC_OPTION, 'mouseplayer_wc_' . $code, $texts[ $code ][1], $texts[ $code ][0] );
			set_transient( 'settings_errors', get_settings_errors(), 30 );
		}
		wp_safe_redirect( add_query_arg( 'settings-updated', 'mp', admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) ) );
		exit;
	}

	// ------------------------------------------------------------------
	// Setup notice
	// ------------------------------------------------------------------

	/**
	 * After activation, as long as no Channel ID is set: a notice on the plugin list and the dashboard.
	 */
	public static function setup_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = mouseplayer_wc_get_settings();
		if ( '' !== (string) $s['channel_id'] || get_user_meta( get_current_user_id(), self::NOTICE_META, true ) ) {
			return;
		}
		$hide = wp_nonce_url( add_query_arg( 'action', 'mouseplayer_wc_hide_notice', admin_url( 'admin-post.php' ) ), 'mouseplayer_wc_hide_notice' );
		echo '<div class="notice notice-info is-dismissible mouseplayer-wc-setup-notice" data-hide="' . esc_url( $hide ) . '"><p><strong>' . esc_html__( 'MousePlayer for WooCommerce is active.', 'mouseplayer-for-woocommerce' ) . '</strong> ';
		echo esc_html__( 'Nothing is recorded until you connect your MousePlayer project and switch tracking on.', 'mouseplayer-for-woocommerce' ) . '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) ) . '">' . esc_html__( 'Set up MousePlayer', 'mouseplayer-for-woocommerce' ) . '</a> ';
		echo '<a class="button-link" href="' . esc_url( $hide ) . '">' . esc_html__( 'Hide this notice', 'mouseplayer-for-woocommerce' ) . '</a></p></div>';
		// The X of the notice hides it for good as well (same nonce-protected address as the link).
		wp_print_inline_script_tag( "document.addEventListener('click',function(e){var b=e.target&&e.target.closest?e.target.closest('.mouseplayer-wc-setup-notice .notice-dismiss'):null;if(b&&window.fetch){window.fetch(b.closest('.mouseplayer-wc-setup-notice').getAttribute('data-hide'),{credentials:'same-origin'});}});" );
	}

	/**
	 * Hide the setup notice for the current user.
	 */
	public static function hide_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_hide_notice' );
		update_user_meta( get_current_user_id(), self::NOTICE_META, 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	// ------------------------------------------------------------------
	// Dashboard widget
	// ------------------------------------------------------------------

	/**
	 * Register the dashboard widget for administrators.
	 */
	public static function dashboard_setup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'mouseplayer_wc_dashboard', esc_html__( 'MousePlayer for WooCommerce', 'mouseplayer-for-woocommerce' ), array( __CLASS__, 'dashboard_widget' ) );
		wp_enqueue_style( 'mouseplayer-wc-dashboard', MOUSEPLAYER_WC_URL . 'assets/dashboard.css', array(), MOUSEPLAYER_WC_VERSION );
		wp_enqueue_script( 'mouseplayer-wc-recordings', MOUSEPLAYER_WC_URL . 'assets/recordings.js', array(), MOUSEPLAYER_WC_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * The dashboard widget: setup score, state and next step. Local values only.
	 */
	public static function dashboard_widget() {
		$s      = mouseplayer_wc_get_settings();
		$score  = MousePlayer_WC_Setup::score( $s );
		$level  = MousePlayer_WC_Setup::score_level( $score );
		$events = MousePlayer_WC_Setup::funnel_count( $s );
		$check  = MousePlayer_WC_Setup::last_check();
		$next   = '';
		foreach ( MousePlayer_WC_Setup::steps( $s ) as $step ) {
			if ( ! $step['done'] ) {
				$next = $step['title'];
				break;
			}
		}
		echo '<div class="mouseplayer-wc-dash mouseplayer-wc-dash-' . esc_attr( $level[0] ) . '">';
		/* translators: %d: setup score from 0 to 100. */
		echo '<div class="mouseplayer-wc-dash-ring" style="' . esc_attr( '--mp-score:' . $score ) . '"><strong aria-hidden="true">' . esc_html( (string) $score ) . '</strong><span aria-hidden="true">/100</span><span class="screen-reader-text">' . esc_html( sprintf( __( 'Setup score %d of 100', 'mouseplayer-for-woocommerce' ), $score ) ) . '</span></div>';
		echo '<div class="mouseplayer-wc-dash-text"><p class="mouseplayer-wc-dash-word">' . esc_html( $level[1] ) . '</p><ul>';
		echo '<li>' . esc_html( ! empty( $s['enabled'] ) && '' !== (string) $s['channel_id'] ? __( 'Tracking is on', 'mouseplayer-for-woocommerce' ) : __( 'Tracking is off', 'mouseplayer-for-woocommerce' ) ) . '</li>';
		/* translators: 1: number of funnel steps switched on, 2: number of funnel steps. */
		echo '<li>' . esc_html( sprintf( __( '%1$d of %2$d funnel events', 'mouseplayer-for-woocommerce' ), $events, 6 ) ) . '</li>';
		if ( $check ) {
			/* translators: %s: time span such as "40 mins". */
			echo '<li>' . esc_html( sprintf( __( 'Last connection check %s ago', 'mouseplayer-for-woocommerce' ), human_time_diff( (int) $check['time'] ) ) ) . '</li>';
		}
		if ( MousePlayer_WC_Replay::has_links() ) {
			$linked = MousePlayer_WC_Replay::recent_count();
			/* translators: %s: number of orders. */
			echo '<li>' . esc_html( sprintf( _n( '%s order with recording in the last 30 days', '%s orders with recording in the last 30 days', $linked, 'mouseplayer-for-woocommerce' ), number_format_i18n( $linked ) ) ) . '</li>';
		}
		echo '</ul>';
		if ( '' !== $next ) {
			/* translators: %s: title of the next setup step. */
			echo '<p class="mouseplayer-wc-dash-next">' . esc_html( sprintf( __( 'Next step: %s', 'mouseplayer-for-woocommerce' ), $next ) ) . '</p>';
		}
		echo '</div></div>';
		MousePlayer_WC_Replay::recordings_box( $s );
		echo '<p class="mouseplayer-wc-dash-links"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) ) . '">' . esc_html__( 'Open settings', 'mouseplayer-for-woocommerce' ) . '</a> ';
		echo wp_kses_post( mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/' ), __( 'Open MousePlayer', 'mouseplayer-for-woocommerce' ) ) ) . '</p>';
	}

	// ------------------------------------------------------------------
	// Admin bar
	// ------------------------------------------------------------------

	/**
	 * On front-end pages: whether this page is recorded, for administrators and shop managers.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( is_admin() || ! is_object( $bar ) || ! ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) ) {
			return;
		}
		$s     = mouseplayer_wc_get_settings();
		$state = MousePlayer_WC_Setup::front_state( $s );
		$on    = in_array( $state[0], array( '', 'role' ), true );
		$bar->add_node(
			array(
				'id'    => 'mouseplayer-wc',
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html( $on ? __( 'Recorded', 'mouseplayer-for-woocommerce' ) : __( 'Not recorded', 'mouseplayer-for-woocommerce' ) ) . '</span>',
				'href'  => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) : false,
				'meta'  => array(
					'class' => 'mouseplayer-wc-ab ' . ( $on ? 'mouseplayer-wc-ab-on' : 'mouseplayer-wc-ab-off' ),
					'title' => __( 'MousePlayer on this page', 'mouseplayer-for-woocommerce' ),
				),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'mouseplayer-wc',
				'id'     => 'mouseplayer-wc-state',
				'title'  => esc_html( $state[1] ),
			)
		);
		if ( is_singular( self::skip_types() ) && current_user_can( 'edit_post', (int) get_queried_object_id() ) ) {
			$bar->add_node(
				array(
					'parent' => 'mouseplayer-wc',
					'id'     => 'mouseplayer-wc-edit',
					'title'  => esc_html__( 'Do not record this page…', 'mouseplayer-for-woocommerce' ),
					'href'   => get_edit_post_link( (int) get_queried_object_id() ),
				)
			);
		}
	}

	/**
	 * Icon colours of the admin bar item (front end, only when the admin bar is shown).
	 */
	public static function admin_bar_style() {
		if ( ! is_admin_bar_showing() || ! ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) ) {
			return;
		}
		wp_add_inline_style( 'admin-bar', '#wpadminbar .mouseplayer-wc-ab .ab-icon:before{content:"\f234";top:2px}#wpadminbar .mouseplayer-wc-ab-on>.ab-item .ab-icon:before{color:#4ade80}#wpadminbar .mouseplayer-wc-ab-off>.ab-item .ab-icon:before{color:#a7aaad}@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-mouseplayer-wc{display:block}#wpadminbar .mouseplayer-wc-ab .ab-label{display:none}}' );
	}

	// ------------------------------------------------------------------
	// "Do not record" per page, MousePlayer box on orders
	// ------------------------------------------------------------------

	/**
	 * The "Do not record" flag as post meta.
	 */
	public static function register_meta() {
		foreach ( self::skip_types() as $type ) {
			register_post_meta(
				$type,
				MOUSEPLAYER_WC_SKIP_META,
				array(
					'type'              => 'boolean',
					'single'            => true,
					'default'           => false,
					'show_in_rest'      => true,
					'sanitize_callback' => 'rest_sanitize_boolean',
					'auth_callback'     => function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', (int) $post_id );
					},
				)
			);
		}
	}

	/**
	 * Boxes in the editor of pages, posts and products, and on orders.
	 */
	public static function meta_boxes() {
		foreach ( self::skip_types() as $type ) {
			// In the block editor the panel "MousePlayer" of the document settings replaces the box (assets/blocks.js).
			$args = post_type_supports( $type, 'custom-fields' ) ? array( '__back_compat_meta_box' => true ) : null;
			add_meta_box( 'mouseplayer-wc-skip', esc_html__( 'MousePlayer', 'mouseplayer-for-woocommerce' ), array( __CLASS__, 'skip_box' ), $type, 'side', 'low', $args );
		}
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'mouseplayer-wc-order', esc_html__( 'MousePlayer', 'mouseplayer-for-woocommerce' ), array( __CLASS__, 'order_box' ), $screen, 'side', 'low' );
		}
	}

	/**
	 * The "Do not record" box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function skip_box( $post ) {
		wp_nonce_field( 'mouseplayer_wc_skip', 'mouseplayer_wc_skip_nonce' );
		echo '<p><label><input type="checkbox" name="mouseplayer_wc_skip" value="1" ' . checked( (bool) get_post_meta( $post->ID, MOUSEPLAYER_WC_SKIP_META, true ), true, false ) . ' /> ' . esc_html__( 'Do not record this page', 'mouseplayer-for-woocommerce' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'MousePlayer is not loaded on this page and no shop events are sent from it. To mask only a part, use the block "Masked content" or the switch "Mask in MousePlayer recordings" of a block.', 'mouseplayer-for-woocommerce' ) . '</p>';
	}

	/**
	 * Save the "Do not record" box (classic editor and the meta box area of the block editor).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_skip( $post_id, $post ) {
		if ( ! isset( $_POST['mouseplayer_wc_skip_nonce'] ) || ! is_string( $_POST['mouseplayer_wc_skip_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mouseplayer_wc_skip_nonce'] ) ), 'mouseplayer_wc_skip' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, self::skip_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['mouseplayer_wc_skip'] ) ) {
			update_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META, true );
		} else {
			delete_post_meta( $post_id, MOUSEPLAYER_WC_SKIP_META );
		}
	}

	/**
	 * On an order: whether and when the purchase was handed to MousePlayer.
	 *
	 * @param mixed $post_or_order Post (classic order screen) or order (order tables).
	 */
	public static function order_box( $post_or_order ) {
		$order = ( $post_or_order instanceof WC_Order ) ? $post_or_order : ( function_exists( 'wc_get_order' ) && isset( $post_or_order->ID ) ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order ) {
			return;
		}
		$mark = (string) $order->get_meta( MousePlayer_WC_Tracker::ORDER_META );
		$time = '' !== $mark ? strtotime( $mark ) : false;
		if ( $time ) {
			/* translators: %s: date and time. */
			echo '<p><span class="dashicons dashicons-yes-alt" style="color:#00a32a" aria-hidden="true"></span> ' . esc_html( sprintf( __( 'Purchase handed to MousePlayer on the order confirmation page on %s.', 'mouseplayer-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) ) . '</p>';
			echo '<p class="description">' . esc_html__( 'It arrives in MousePlayer only if the customer had consented on that page.', 'mouseplayer-for-woocommerce' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'No purchase event for this order yet. It is sent when the customer sees the order confirmation page with a status that counts as a purchase.', 'mouseplayer-for-woocommerce' ) . '</p>';
		}
		MousePlayer_WC_Replay::order_box_part( $order );
	}

	/**
	 * Links in the plugin list.
	 *
	 * @param array  $links Links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( MOUSEPLAYER_WC_FILE ) !== $file ) {
			return $links;
		}
		$links[] = mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/' ), __( 'MousePlayer', 'mouseplayer-for-woocommerce' ) );
		$links[] = mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/en/company/privacy-policy' ), __( 'Privacy policy', 'mouseplayer-for-woocommerce' ) );
		return $links;
	}
}
