<?php
/**
 * Orders and their recordings: the MousePlayer session ID of the checkout is stored with the order (setting
 * "Link orders with their recording", off by default), and the order screens link to the replay in MousePlayer.
 * Includes the personal data exporter and eraser, and the clean-up after the retention period.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order ↔ recording.
 */
class MousePlayer_WC_Replay {

	/**
	 * Order meta: MousePlayer session ID.
	 */
	const META = '_mouseplayer_wc_session';

	/**
	 * Order meta: when the session was linked (Unix time).
	 */
	const META_TIME = '_mouseplayer_wc_session_time';

	/**
	 * WooCommerce session key for the session ID until the order is placed.
	 */
	const SESSION_KEY = 'mouseplayer_wc_mp_session';

	/**
	 * Option that remembers that orders carry links (so that the clean-up keeps running after switching off).
	 */
	const FLAG = 'mouseplayer_wc_has_links';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_mouseplayer_wc_session', array( __CLASS__, 'ajax_session' ) );
		add_action( 'wp_ajax_nopriv_mouseplayer_wc_session', array( __CLASS__, 'ajax_session' ) );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'link_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'link_order' ) );
		add_action( 'wp_ajax_mouseplayer_wc_recordings', array( __CLASS__, 'ajax_recordings' ) );

		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( __CLASS__, 'filter_select' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_select_legacy' ) );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( __CLASS__, 'filter_query' ) );
		add_filter( 'request', array( __CLASS__, 'filter_request_legacy' ) );
		add_filter( 'woocommerce_admin_order_preview_get_order_details', array( __CLASS__, 'preview_data' ), 10, 2 );
		add_action( 'woocommerce_admin_order_preview_end', array( __CLASS__, 'preview_template' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Do orders carry recording links (now or from earlier)?
	 *
	 * @return bool
	 */
	public static function has_links() {
		return (bool) get_option( self::FLAG, false );
	}

	/**
	 * Address of the replay of a session in MousePlayer. Built only from the fixed MousePlayer address, the
	 * Channel ID of the settings and a checked session ID.
	 *
	 * @param string $session Session ID.
	 * @param array  $s       Settings.
	 * @return string Empty if the session ID or the Channel ID is not valid.
	 */
	public static function player_url( $session, $s = null ) {
		$s       = is_array( $s ) ? $s : mouseplayer_wc_get_settings();
		$session = (string) $session;
		$channel = (string) $s['channel_id'];
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $session ) || ! preg_match( '/^[A-Za-z0-9_-]{4,64}$/', $channel ) ) {
			return '';
		}
		return 'https://' . MousePlayer_WC_Connection::HOST . '/player?id=' . rawurlencode( $channel ) . '&session=' . rawurlencode( $session );
	}

	/**
	 * Settings for the event script on the checkout page, or '' if orders are not linked.
	 *
	 * @param array $s Settings.
	 * @return array|string
	 */
	public static function browser_data( $s ) {
		if ( empty( $s['link_orders'] ) || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return '';
		}
		return array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'mouseplayer_wc_session' ),
		);
	}

	/**
	 * The event script reports the MousePlayer session ID of the checkout page. It is kept in the WooCommerce
	 * session of the visitor until the order is placed. Nothing is sent to MousePlayer.
	 */
	public static function ajax_session() {
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['link_orders'] ) || empty( $s['enabled'] ) || '' === (string) $s['channel_id'] || mouseplayer_wc_is_excluded_user( $s ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! check_ajax_referer( 'mouseplayer_wc_session', 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$session = isset( $_POST['session'] ) && is_string( $_POST['session'] ) ? sanitize_text_field( wp_unslash( $_POST['session'] ) ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $session ) || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->session->has_session() ) {
			wp_send_json_error( null, 400 );
		}
		WC()->session->set( self::SESSION_KEY, $session );
		wp_send_json_success();
	}

	/**
	 * Store the session ID with a new order (classic checkout and block checkout).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function link_order( $order ) {
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['link_orders'] ) || ! ( $order instanceof WC_Order ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$session = (string) WC()->session->get( self::SESSION_KEY, '' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $session ) ) {
			return;
		}
		$order->update_meta_data( self::META, $session );
		$order->update_meta_data( self::META_TIME, time() );
		$order->save_meta_data();
		WC()->session->set( self::SESSION_KEY, null );
		if ( ! self::has_links() ) {
			update_option( self::FLAG, 1, false );
		}

		/**
		 * An order was linked with its MousePlayer recording.
		 *
		 * @param WC_Order $order   The order.
		 * @param string   $session MousePlayer session ID.
		 * @param string   $url     Address of the replay in MousePlayer.
		 */
		do_action( 'mouseplayer_wc_order_linked', $order, $session, self::player_url( $session, $s ) );
	}

	/**
	 * Address of the replay of an order, or ''.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function order_url( $order ) {
		return ( $order instanceof WC_Order ) ? self::player_url( (string) $order->get_meta( self::META ) ) : '';
	}

	/**
	 * Part of the MousePlayer box on orders: the button to the replay.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_box_part( $order ) {
		$url = self::order_url( $order );
		if ( '' !== $url ) {
			echo '<p><a class="button button-primary mouseplayer-wc-watch" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span> ' . esc_html__( 'Watch the recording', 'mouseplayer-for-woocommerce' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'mouseplayer-for-woocommerce' ) . '</span></a></p>';
			echo '<p class="description">' . esc_html__( 'The session in which the customer placed this order. You need to be logged in to MousePlayer.', 'mouseplayer-for-woocommerce' ) . '</p>';
			return;
		}
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['link_orders'] ) ) {
			echo '<p class="description">' . esc_html__( 'Switch on "Link orders with their recording" in the MousePlayer settings to watch the session of new orders from here.', 'mouseplayer-for-woocommerce' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'No recording is linked with this order: the customer had not consented, or the order was not placed in the shop.', 'mouseplayer-for-woocommerce' ) . '</p>';
		}
	}

	/**
	 * Show the column only while linking is on or orders carry links.
	 *
	 * @return bool
	 */
	private static function show_column() {
		$s = mouseplayer_wc_get_settings();
		return ! empty( $s['link_orders'] ) || self::has_links();
	}

	/**
	 * Column "Recording" in the order list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		if ( ! self::show_column() || ! is_array( $columns ) ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['mouseplayer_wc'] = __( 'Recording', 'mouseplayer-for-woocommerce' );
			}
		}
		if ( ! isset( $out['mouseplayer_wc'] ) ) {
			$out['mouseplayer_wc'] = __( 'Recording', 'mouseplayer-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * Content of the column: a play button with the replay, or a dash.
	 *
	 * @param string       $column   Column key.
	 * @param WC_Order|int $order    Order (order tables) or post ID (classic screen).
	 */
	public static function column( $column, $order ) {
		if ( 'mouseplayer_wc' !== $column ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( absint( $order ) );
		$url   = $order ? self::order_url( $order ) : '';
		if ( '' === $url ) {
			echo '<span aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'No recording', 'mouseplayer-for-woocommerce' ) . '</span>';
			return;
		}
		/* translators: %s: order number. */
		$label = sprintf( __( 'Watch the recording of order %s', 'mouseplayer-for-woocommerce' ), $order->get_order_number() );
		echo '<a class="mouseplayer-wc-play" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="' . esc_attr( $label ) . '"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $label ) . '</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'mouseplayer-for-woocommerce' ) . '</span></a>';
	}

	/**
	 * Current value of the list filter "Recording".
	 *
	 * @return string with, without or ''.
	 */
	private static function filter_value() {
		// Read-only list filter of the order screen, like the other filters there.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$value = isset( $_GET['mouseplayer_wc_recording'] ) && is_string( $_GET['mouseplayer_wc_recording'] ) ? sanitize_key( wp_unslash( $_GET['mouseplayer_wc_recording'] ) ) : '';
		return in_array( $value, array( 'with', 'without' ), true ) ? $value : '';
	}

	/**
	 * Filter "Recording" above the order list (order tables).
	 *
	 * @param string $order_type Order type.
	 */
	public static function filter_select( $order_type = 'shop_order' ) {
		if ( 'shop_order' !== $order_type || ! self::show_column() ) {
			return;
		}
		$value = self::filter_value();
		echo '<label for="mouseplayer-wc-recording" class="screen-reader-text">' . esc_html__( 'Recording', 'mouseplayer-for-woocommerce' ) . '</label>';
		echo '<select name="mouseplayer_wc_recording" id="mouseplayer-wc-recording">';
		echo '<option value="">' . esc_html__( 'With and without recording', 'mouseplayer-for-woocommerce' ) . '</option>';
		echo '<option value="with" ' . selected( $value, 'with', false ) . '>' . esc_html__( 'With recording', 'mouseplayer-for-woocommerce' ) . '</option>';
		echo '<option value="without" ' . selected( $value, 'without', false ) . '>' . esc_html__( 'Without recording', 'mouseplayer-for-woocommerce' ) . '</option>';
		echo '</select>';
	}

	/**
	 * Filter "Recording" above the classic order list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function filter_select_legacy( $post_type ) {
		if ( 'shop_order' === $post_type ) {
			self::filter_select( 'shop_order' );
		}
	}

	/**
	 * Meta query of the filter.
	 *
	 * @return array|null
	 */
	private static function meta_query() {
		$value = self::filter_value();
		if ( '' === $value ) {
			return null;
		}
		return array(
			'key'     => self::META,
			'compare' => 'with' === $value ? 'EXISTS' : 'NOT EXISTS',
		);
	}

	/**
	 * Apply the filter to the order list (order tables).
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function filter_query( $args ) {
		$query = self::meta_query();
		if ( $query && is_array( $args ) ) {
			$args['meta_query']   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- filter chosen by the user.
			$args['meta_query'][] = $query;
		}
		return $args;
	}

	/**
	 * Apply the filter to the classic order list.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function filter_request_legacy( $vars ) {
		global $typenow;
		$query = self::meta_query();
		if ( $query && is_admin() && 'shop_order' === $typenow && is_array( $vars ) ) {
			$vars['meta_query']   = isset( $vars['meta_query'] ) && is_array( $vars['meta_query'] ) ? $vars['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- filter chosen by the user.
			$vars['meta_query'][] = $query;
		}
		return $vars;
	}

	/**
	 * Replay address in the data of the order preview.
	 *
	 * @param array    $data  Preview data.
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function preview_data( $data, $order ) {
		if ( is_array( $data ) ) {
			$data['mouseplayer_url'] = self::order_url( $order );
		}
		return $data;
	}

	/**
	 * Button in the order preview (Backbone template of WooCommerce; {{ }} escapes the value).
	 */
	public static function preview_template() {
		echo '<# if ( data.mouseplayer_url ) { #><div class="wc-order-preview-note mouseplayer-wc-preview"><a class="button" href="{{ data.mouseplayer_url }}" target="_blank" rel="noopener"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span> ' . esc_html__( 'Watch the recording', 'mouseplayer-for-woocommerce' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'mouseplayer-for-woocommerce' ) . '</span></a></div><# } #>';
	}

	/**
	 * Remove links older than the retention period (daily task).
	 *
	 * @param array $s Settings.
	 * @return int Number of orders cleaned.
	 */
	public static function clean_up( $s ) {
		if ( ! self::has_links() || ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$days  = max( 1, (int) $s['link_retention'] );
		$ids   = wc_get_orders(
			array(
				'limit'      => 200,
				'return'     => 'ids',
				'type'       => 'shop_order',
				'status'     => 'any',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily clean-up, at most 200 orders.
					array(
						'key'     => self::META_TIME,
						'value'   => time() - $days * DAY_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$count = 0;
		foreach ( (array) $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete_meta_data( self::META );
				$order->delete_meta_data( self::META_TIME );
				$order->save_meta_data();
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Number of orders linked with a recording in the last 30 days (local, no request).
	 *
	 * @return int
	 */
	public static function recent_count() {
		if ( ! self::has_links() || ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$result = wc_get_orders(
			array(
				'limit'      => 1,
				'paginate'   => true,
				'return'     => 'ids',
				'type'       => 'shop_order',
				'status'     => 'any',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one count for the dashboard.
					array(
						'key'     => self::META_TIME,
						'value'   => time() - 30 * DAY_IN_SECONDS,
						'compare' => '>=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	// ------------------------------------------------------------------
	// Personal data export and erasure (Tools > Export / Erase Personal Data)
	// ------------------------------------------------------------------

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['mouseplayer-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'MousePlayer for WooCommerce', 'mouseplayer-for-woocommerce' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['mouseplayer-for-woocommerce'] = array(
			'eraser_friendly_name' => __( 'MousePlayer for WooCommerce', 'mouseplayer-for-woocommerce' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Orders of an email address, page by page.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, starting with 1.
	 * @return WC_Order[]
	 */
	private static function orders_of( $email, $page ) {
		if ( ! function_exists( 'wc_get_orders' ) || ! is_email( $email ) ) {
			return array();
		}
		$args = array(
			'limit'  => 20,
			'page'   => max( 1, (int) $page ),
			'type'   => 'shop_order',
			'status' => 'any',
		);
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			$args['customer'] = array( $email, (int) $user->ID );
		} else {
			$args['billing_email'] = $email;
		}
		return (array) wc_get_orders( $args );
	}

	/**
	 * What this plugin stored about the orders of an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export_personal_data( $email, $page = 1 ) {
		$orders = self::orders_of( $email, $page );
		$items  = array();
		foreach ( $orders as $order ) {
			$data     = array();
			$reported = (string) $order->get_meta( MousePlayer_WC_Tracker::ORDER_META );
			if ( '' !== $reported ) {
				$data[] = array(
					'name'  => __( 'Purchase handed to MousePlayer', 'mouseplayer-for-woocommerce' ),
					'value' => $reported,
				);
			}
			$session = (string) $order->get_meta( self::META );
			if ( '' !== $session ) {
				$data[] = array(
					'name'  => __( 'MousePlayer session ID', 'mouseplayer-for-woocommerce' ),
					'value' => $session,
				);
			}
			if ( $data ) {
				$items[] = array(
					'group_id'    => 'mouseplayer-wc',
					'group_label' => __( 'MousePlayer', 'mouseplayer-for-woocommerce' ),
					'item_id'     => 'mouseplayer-wc-order-' . $order->get_id(),
					'data'        => array_merge(
						array(
							array(
								'name'  => __( 'Order', 'mouseplayer-for-woocommerce' ),
								'value' => $order->get_order_number(),
							),
						),
						$data
					),
				);
			}
		}
		return array(
			'data' => $items,
			'done' => count( $orders ) < 20,
		);
	}

	/**
	 * Remove what this plugin stored about the orders of an email address. The recording itself is kept by
	 * MousePlayer and is deleted there (data access page of MousePlayer or MousePlayer support).
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase_personal_data( $email, $page = 1 ) {
		$orders  = self::orders_of( $email, $page );
		$removed = false;
		foreach ( $orders as $order ) {
			$changed = false;
			foreach ( array( self::META, self::META_TIME, MousePlayer_WC_Tracker::ORDER_META ) as $key ) {
				if ( '' !== (string) $order->get_meta( $key ) ) {
					$order->delete_meta_data( $key );
					$changed = true;
				}
			}
			if ( $changed ) {
				$order->save_meta_data();
				$removed = true;
			}
		}
		$messages = $removed ? array( __( 'MousePlayer links were removed from the orders. Recordings in MousePlayer are deleted in MousePlayer.', 'mouseplayer-for-woocommerce' ) ) : array();
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $orders ) < 20,
		);
	}

	// ------------------------------------------------------------------
	// Latest recordings (dashboard and settings, on click, with API key)
	// ------------------------------------------------------------------

	/**
	 * Load the latest recordings from the MousePlayer API (button on the dashboard and the settings page).
	 */
	public static function ajax_recordings() {
		// Same right as the two places that show the button (settings page and dashboard widget).
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'mouseplayer_wc_recordings', 'nonce' );
		$s = mouseplayer_wc_get_settings();
		wp_send_json_success( array( 'html' => self::recordings_html( MousePlayer_WC_Connection::recent_sessions( $s ), $s ) ) );
	}

	/**
	 * The list of the latest recordings.
	 *
	 * @param array $result Result of MousePlayer_WC_Connection::recent_sessions().
	 * @param array $s      Settings.
	 * @return string HTML.
	 */
	public static function recordings_html( $result, $s ) {
		if ( isset( $result['error'] ) ) {
			return '<p class="mouseplayer-wc-rec-error">' . esc_html( $result['error'] ) . '</p>';
		}
		$html = '<p class="mouseplayer-wc-rec-total">' . esc_html(
			sprintf(
				/* translators: %s: number of recordings. */
				_n( '%s recording in the last 7 days', '%s recordings in the last 7 days', (int) $result['week'], 'mouseplayer-for-woocommerce' ),
				number_format_i18n( (int) $result['week'] )
			)
		) . '</p>';
		if ( ! $result['sessions'] ) {
			return $html . '<p class="mouseplayer-wc-empty">' . esc_html__( 'No recording yet. Visit the shop in a private window, accept the consent banner and click around.', 'mouseplayer-for-woocommerce' ) . '</p>';
		}
		$devices = array(
			'desktop' => __( 'Desktop', 'mouseplayer-for-woocommerce' ),
			'mobile'  => __( 'Phone', 'mouseplayer-for-woocommerce' ),
			'tablet'  => __( 'Tablet', 'mouseplayer-for-woocommerce' ),
		);
		$html   .= '<ul class="mouseplayer-wc-rec-list">';
		foreach ( $result['sessions'] as $row ) {
			$url    = self::player_url( $row['id'], $s );
			$device = isset( $devices[ $row['device'] ] ) ? $devices[ $row['device'] ] : __( 'Unknown device', 'mouseplayer-for-woocommerce' );
			/* translators: %s: duration such as "2 mins". */
			$length = $row['duration'] > 0 ? sprintf( __( '%s long', 'mouseplayer-for-woocommerce' ), human_time_diff( 0, $row['duration'] ) ) : '';
			$html  .= '<li><span class="dashicons dashicons-' . esc_attr( 'mobile' === $row['device'] ? 'smartphone' : ( 'tablet' === $row['device'] ? 'tablet' : 'desktop' ) ) . '" aria-hidden="true"></span>';
			$html  .= '<span class="mouseplayer-wc-rec-meta"><strong>' . esc_html( $row['start'] ) . '</strong> ' . esc_html( trim( $device . ( '' !== $row['country'] ? ' · ' . $row['country'] : '' ) . ( '' !== $length ? ' · ' . $length : '' ) ) ) . '</span>';
			if ( '' !== $url ) {
				$html .= ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Watch', 'mouseplayer-for-woocommerce' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'mouseplayer-for-woocommerce' ) . '</span></a>';
			}
			$html .= '</li>';
		}
		return $html . '</ul><p class="description">' . esc_html__( 'Times in the time zone of MousePlayer.', 'mouseplayer-for-woocommerce' ) . '</p>';
	}

	/**
	 * Button and container for the latest recordings.
	 *
	 * @param array $s Settings.
	 */
	public static function recordings_box( $s ) {
		echo '<div class="mouseplayer-wc-recordings" data-nonce="' . esc_attr( wp_create_nonce( 'mouseplayer_wc_recordings' ) ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
		if ( '' === (string) $s['api_key'] || '' === (string) $s['channel_id'] ) {
			echo '<p class="description">' . esc_html__( 'With a read-only API key (Business and Enterprise plans) the latest recordings can be shown here.', 'mouseplayer-for-woocommerce' ) . '</p></div>';
			return;
		}
		echo '<button type="button" class="button mouseplayer-wc-load-recordings" data-busy="' . esc_attr__( 'Loading…', 'mouseplayer-for-woocommerce' ) . '" data-failed="' . esc_attr__( 'The recordings could not be loaded. Reload the page and try again.', 'mouseplayer-for-woocommerce' ) . '">' . esc_html__( 'Show the latest recordings', 'mouseplayer-for-woocommerce' ) . '</button>';
		echo '<p class="description">' . esc_html__( 'Asks the MousePlayer API with your API key; nothing is requested before the click.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<div class="mouseplayer-wc-recordings-out" aria-live="polite"></div></div>';
	}
}
