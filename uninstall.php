<?php
/**
 * Removes the settings, the API key, the last connection check, the change log, the daily check, the purchase
 * marks and recording links of orders, the "Do not record" marks of pages and the hidden setup notice, on every
 * site of a network. The opt-out of visitors is stored only in their own browser (local storage key
 * mouseplayer_wc_opt_out) and cannot be removed from the server.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the "purchase reported" mark from orders, through the WooCommerce API so that it works with
 * order tables (HPOS) and with posts. Without WooCommerce the mark is removed from the post meta and, if they
 * exist, the WooCommerce order tables.
 */
function mouseplayer_wc_uninstall_order_marks() {
	$keys = array( '_mouseplayer_wc_reported', '_mouseplayer_wc_session', '_mouseplayer_wc_session_time' );
	if ( ! function_exists( 'wc_get_orders' ) ) {
		// WooCommerce is not loaded: remove the marks from its order tables (HPOS) directly, if they exist.
		global $wpdb;
		$table = $wpdb->prefix . 'wc_orders_meta';
		$hpos  = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time check on uninstall.
		foreach ( $keys as $key ) {
			delete_post_meta_by_key( $key );
			if ( $hpos ) {
				$wpdb->delete( $table, array( 'meta_key' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- uninstall without WooCommerce, no API available.
			}
		}
		return;
	}
	// Marks exist only on orders created since the plugin was activated; walk those in pages.
	$since = (int) get_option( 'mouseplayer_wc_since', 0 );
	for ( $page = 1; $page <= 500; $page++ ) {
		$args = array(
			'limit'   => 200,
			'page'    => $page,
			'type'    => 'shop_order',
			'orderby' => 'ID',
			'order'   => 'ASC',
		);
		if ( $since > 0 ) {
			$args['date_created'] = '>=' . ( $since - DAY_IN_SECONDS );
		}
		$orders = wc_get_orders( $args );
		if ( empty( $orders ) ) {
			break;
		}
		foreach ( $orders as $order ) {
			$changed = false;
			foreach ( $keys as $key ) {
				if ( $order->get_meta( $key ) ) {
					$order->delete_meta_data( $key );
					$changed = true;
				}
			}
			if ( $changed ) {
				$order->save_meta_data();
			}
		}
	}
	foreach ( $keys as $key ) {
		delete_post_meta_by_key( $key );
	}
}

/**
 * Everything the plugin stored on one site.
 */
function mouseplayer_wc_uninstall_site() {
	// The order marks first: they need mouseplayer_wc_since.
	mouseplayer_wc_uninstall_order_marks();
	delete_option( 'mouseplayer_wc_settings' );
	delete_option( 'mouseplayer_wc_api_key' );
	delete_option( 'mouseplayer_wc_since' );
	delete_option( 'mouseplayer_wc_history' );
	delete_option( 'mouseplayer_wc_has_links' );
	delete_transient( 'mouseplayer_wc_last_check' );
	delete_post_meta_by_key( '_mouseplayer_wc_skip' );
	wp_clear_scheduled_hook( 'mouseplayer_wc_daily' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $mouseplayer_wc_site_id ) {
		switch_to_blog( $mouseplayer_wc_site_id );
		mouseplayer_wc_uninstall_site();
		restore_current_blog();
	}
} else {
	mouseplayer_wc_uninstall_site();
}

// The hidden setup notice is stored per user (user meta is shared by all sites of a network).
delete_metadata( 'user', 0, 'mouseplayer_wc_notice_hidden', '', true );
