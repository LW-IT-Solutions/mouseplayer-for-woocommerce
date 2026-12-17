<?php
/**
 * WP-CLI: wp mouseplayer …
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage MousePlayer for WooCommerce from the command line.
 *
 * Only "wp mouseplayer check" sends a request to MousePlayer (the same connection check as the button on the
 * settings page). All other commands work on the settings of this site.
 *
 * ## EXAMPLES
 *
 *     wp mouseplayer status
 *     wp mouseplayer set channel_id ABCD1234
 *     wp mouseplayer enable
 *     wp mouseplayer check
 *     wp mouseplayer doctor
 *     wp mouseplayer preset privacy --dry-run
 *     wp mouseplayer order 1042
 *     wp mouseplayer log
 */
class MousePlayer_WC_CLI {

	/**
	 * Settings that can be read and changed with get and set, and their kind.
	 *
	 * @return array Key => flag, number, text or list.
	 */
	private static function keys() {
		$keys = array(
			'channel_id'     => 'text',
			'consent_mode'   => 'text',
			'consent_cmp'    => 'text',
			'verify_token'   => 'text',
			'exclude_paths'  => 'text',
			'exclude_roles'  => 'list',
			'record_until'   => 'text',
			'mask_selectors' => 'text',
		);
		foreach ( mouseplayer_wc_defaults() as $key => $default ) {
			if ( is_int( $default ) ) {
				$keys[ $key ] = 'flag';
			}
		}
		$keys['link_retention']       = 'number';
		$keys['purchase_statuses']    = 'list';
		$keys['exclude_post_types']   = 'list';
		$keys['exclude_product_cats'] = 'list';
		return $keys;
	}

	/**
	 * Save settings through the validation of the settings page and print its notices.
	 *
	 * @param array $changes Changed settings.
	 */
	private static function save( $changes ) {
		$current = mouseplayer_wc_get_settings();
		$input   = array_merge( array_intersect_key( $current, mouseplayer_wc_defaults() ), $changes );
		unset( $input['api_key'] );
		$settings = new MousePlayer_WC_Settings( false );
		update_option( MOUSEPLAYER_WC_OPTION, $settings->sanitize( $input ) );
		foreach ( get_settings_errors( MOUSEPLAYER_WC_OPTION ) as $error ) {
			WP_CLI::warning( wp_strip_all_tags( (string) $error['message'] ) );
		}
	}

	/**
	 * Show the setup: score, steps and settings (without the API key).
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function status( $args, $assoc_args ) {
		$s = mouseplayer_wc_get_settings();
		if ( isset( $assoc_args['format'] ) && 'json' === $assoc_args['format'] ) {
			$data          = MousePlayer_WC_Admin_Tools::export_data();
			$data['score'] = MousePlayer_WC_Setup::score( $s );
			$data['check'] = MousePlayer_WC_Setup::check_status();
			WP_CLI::line( (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI::line( MousePlayer_WC_Setup::summary( $s ) );
		$rows = array();
		foreach ( MousePlayer_WC_Setup::steps( $s ) as $i => $step ) {
			$rows[] = array(
				'step'  => $i + 1,
				'title' => $step['title'],
				'done'  => $step['done'] ? 'yes' : 'no',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'step', 'title', 'done' ) );
	}

	/**
	 * Switch tracking on.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function enable( $args, $assoc_args ) {
		$s = mouseplayer_wc_get_settings();
		if ( '' === (string) $s['channel_id'] ) {
			WP_CLI::error( 'Set the Channel ID first: wp mouseplayer set channel_id <id>' );
		}
		self::save( array( 'enabled' => 1 ) );
		WP_CLI::success( 'Tracking is on.' );
	}

	/**
	 * Switch tracking off.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function disable( $args, $assoc_args ) {
		self::save( array( 'enabled' => 0 ) );
		WP_CLI::success( 'Tracking is off.' );
	}

	/**
	 * Show one setting.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Name of the setting, for example channel_id or ev_purchase.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function get( $args, $assoc_args ) {
		$keys = self::keys();
		$key  = (string) $args[0];
		if ( ! isset( $keys[ $key ] ) ) {
			WP_CLI::error( 'Unknown setting. Known: ' . implode( ', ', array_keys( $keys ) ) );
		}
		$s     = mouseplayer_wc_get_settings();
		$value = $s[ $key ];
		WP_CLI::line( is_array( $value ) ? implode( ',', $value ) : (string) $value );
	}

	/**
	 * Change one setting. Values go through the same validation as the settings page.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Name of the setting.
	 *
	 * <value>
	 * : New value. Flags: 1 or 0. Lists (exclude_roles, purchase_statuses, exclude_post_types,
	 * exclude_product_cats): comma-separated. Dates (record_until): YYYY-MM-DD or ''.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mouseplayer set channel_id ABCD1234
	 *     wp mouseplayer set consent_mode cmp_block
	 *     wp mouseplayer set consent_cmp cookiebot
	 *     wp mouseplayer set ev_view_cart 1
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function set( $args, $assoc_args ) {
		$keys = self::keys();
		$key  = (string) $args[0];
		if ( ! isset( $keys[ $key ] ) ) {
			WP_CLI::error( 'Unknown setting. Known: ' . implode( ', ', array_keys( $keys ) ) );
		}
		$raw = isset( $args[1] ) ? (string) $args[1] : '';
		if ( 'flag' === $keys[ $key ] ) {
			$value = in_array( strtolower( $raw ), array( '1', 'on', 'yes', 'true' ), true ) ? 1 : 0;
		} elseif ( 'number' === $keys[ $key ] ) {
			$value = absint( $raw );
		} elseif ( 'list' === $keys[ $key ] ) {
			$value = array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
		} else {
			$value = str_replace( '\n', "\n", $raw );
		}
		self::save( array( $key => $value ) );
		$s     = mouseplayer_wc_get_settings();
		$saved = is_array( $s[ $key ] ) ? implode( ',', $s[ $key ] ) : (string) $s[ $key ];
		WP_CLI::success( $key . ' = ' . $saved );
	}

	/**
	 * Run the connection check (sends a request to MousePlayer, with the API key if one is saved).
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function check( $args, $assoc_args ) {
		$s = mouseplayer_wc_get_settings();
		if ( '' === (string) $s['channel_id'] ) {
			WP_CLI::error( 'No Channel ID yet.' );
		}
		$rows = MousePlayer_WC_Connection::run( $s );
		set_transient(
			MousePlayer_WC_Settings::CHECK_KEY,
			array(
				'time' => time(),
				'rows' => $rows,
			),
			DAY_IN_SECONDS
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'status', 'label', 'message' ) );
		if ( 'error' === MousePlayer_WC_Setup::check_status() ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Print the settings as JSON (without the API key).
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function export( $args, $assoc_args ) {
		WP_CLI::line( (string) wp_json_encode( MousePlayer_WC_Admin_Tools::export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Import settings from a JSON file made with export.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the JSON file, or - for standard input.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function import( $args, $assoc_args ) {
		$file = (string) $args[0];
		if ( '-' === $file ) {
			$json = (string) stream_get_contents( STDIN );
		} elseif ( is_readable( $file ) && is_file( $file ) ) {
			$json = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file given on the command line.
		} else {
			WP_CLI::error( 'The file cannot be read.' );
		}
		$result = MousePlayer_WC_Admin_Tools::import_data( json_decode( $json, true ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		foreach ( get_settings_errors( MOUSEPLAYER_WC_OPTION ) as $error ) {
			WP_CLI::warning( wp_strip_all_tags( (string) $error['message'] ) );
		}
		WP_CLI::success( 'Settings imported.' );
	}

	/**
	 * Explain whether and why MousePlayer runs: settings, rules, consent, the last check and the shop pages.
	 * Sends nothing to MousePlayer.
	 *
	 * ## OPTIONS
	 *
	 * [--url=<url>]
	 * : Also explain one address of this site (the rules of the settings, the "Do not record" flag).
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function doctor( $args, $assoc_args ) {
		$s    = mouseplayer_wc_get_settings();
		$rows = array();
		$add  = function ( $status, $label, $message ) use ( &$rows ) {
			$rows[] = array(
				'status'  => $status,
				'label'   => $label,
				'message' => $message,
			);
		};
		$add( $s['enabled'] ? 'ok' : 'warning', 'Tracking', $s['enabled'] ? 'on' : 'off' );
		$add( '' !== (string) $s['channel_id'] ? 'ok' : 'error', 'Channel ID', '' !== (string) $s['channel_id'] ? (string) $s['channel_id'] : 'missing' );
		$add( 'ok', 'Consent', (string) $s['consent_mode'] . ( 'cmp_block' === $s['consent_mode'] ? ' (' . $s['consent_cmp'] . ')' : '' ) );
		$time = MousePlayer_WC_Rules::time_exclusion( $s );
		$add( '' === $time ? 'ok' : 'warning', 'Time and environment', '' === $time ? wp_get_environment_type() : MousePlayer_WC_Rules::reason_text( $time ) );
		$check = get_transient( MousePlayer_WC_Settings::CHECK_KEY );
		$state = MousePlayer_WC_Setup::check_status();
		$add( 'error' === $state ? 'error' : ( 'ok' === $state ? 'ok' : 'warning' ), 'Last check', is_array( $check ) && ! empty( $check['time'] ) ? human_time_diff( (int) $check['time'] ) . ' ago, ' . $state : 'never (wp mouseplayer check)' );
		$add( 'ok', 'Browser signals', 'GPC ' . ( $s['respect_gpc'] ? 'respected' : 'ignored' ) . ', DNT ' . ( $s['respect_dnt'] ? 'respected' : 'ignored' ) . ', bots ' . ( $s['skip_bots'] ? 'skipped' : 'recorded' ) );
		$add( 'ok', 'Orders and recordings', $s['link_orders'] ? 'linked, kept ' . (int) $s['link_retention'] . ' days, ' . MousePlayer_WC_Replay::recent_count() . ' in 30 days' : 'off' );
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $page ) : 0;
			if ( $id > 0 ) {
				$skip = get_post_meta( $id, MOUSEPLAYER_WC_SKIP_META, true );
				$rule = MousePlayer_WC_Rules::post_excluded( $s, $id );
				$add( $skip || $rule ? 'warning' : 'ok', 'Page ' . $page, $skip ? 'not recorded (Do not record)' : ( $rule ? MousePlayer_WC_Rules::reason_text( $rule ) : 'recorded after consent' ) );
			}
		}
		if ( ! empty( $assoc_args['url'] ) ) {
			$url  = esc_url_raw( (string) $assoc_args['url'] );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$id   = url_to_postid( $url );
			$why  = mouseplayer_wc_path_excluded( $s, $path ) ? MousePlayer_WC_Rules::reason_text( 'path' ) : '';
			if ( '' === $why && $id ) {
				$rule = MousePlayer_WC_Rules::post_excluded( $s, $id );
				if ( get_post_meta( $id, MOUSEPLAYER_WC_SKIP_META, true ) ) {
					$why = MousePlayer_WC_Rules::reason_text( 'meta' );
				} elseif ( '' !== $rule ) {
					$why = MousePlayer_WC_Rules::reason_text( $rule );
				}
			}
			$add( '' === $why ? 'ok' : 'warning', 'URL', $url . ': ' . ( '' === $why ? 'recorded after consent' : $why ) );
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'status', 'label', 'message' ) );
	}

	/**
	 * Apply a preset: privacy, balanced or insight. Consent, Channel ID, roles and paths stay.
	 *
	 * ## OPTIONS
	 *
	 * <preset>
	 * : privacy, balanced or insight.
	 *
	 * [--dry-run]
	 * : Only list the settings that would change.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function preset( $args, $assoc_args ) {
		$presets = MousePlayer_WC_History::presets();
		$key     = (string) $args[0];
		if ( ! isset( $presets[ $key ] ) ) {
			WP_CLI::error( 'Unknown preset. Known: ' . implode( ', ', array_keys( $presets ) ) );
		}
		$changes = MousePlayer_WC_History::preset_changes( $key, mouseplayer_wc_get_settings() );
		if ( ! $changes ) {
			WP_CLI::success( 'The settings already match this preset.' );
			return;
		}
		WP_CLI::line( 'Changes: ' . implode( ', ', $changes ) );
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			return;
		}
		self::save( array_intersect_key( $presets[ $key ]['values'], array_flip( $changes ) ) );
		WP_CLI::success( 'Preset applied. Undo with: wp mouseplayer undo' );
	}

	/**
	 * Restore the settings from before the last save.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function undo( $args, $assoc_args ) {
		$log = MousePlayer_WC_History::entries();
		if ( ! $log || ! isset( $log[0]['before'] ) || ! is_array( $log[0]['before'] ) ) {
			WP_CLI::error( 'There is no save to undo.' );
		}
		MousePlayer_WC_History::save( $log[0]['before'] );
		WP_CLI::success( 'Restored: ' . implode( ', ', (array) $log[0]['keys'] ) );
	}

	/**
	 * Show the last changes of the settings.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function log( $args, $assoc_args ) {
		$rows = array();
		foreach ( MousePlayer_WC_History::entries() as $entry ) {
			$user   = ! empty( $entry['user'] ) ? get_userdata( (int) $entry['user'] ) : false;
			$rows[] = array(
				'time'    => wp_date( 'Y-m-d H:i', (int) $entry['time'] ),
				'user'    => $user ? $user->user_login : ( ! empty( $entry['cli'] ) ? 'wp-cli' : '-' ),
				'changed' => implode( ', ', isset( $entry['keys'] ) ? (array) $entry['keys'] : array() ),
			);
		}
		if ( ! $rows ) {
			WP_CLI::line( 'No changes saved yet.' );
			return;
		}
		WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table', $rows, array( 'time', 'user', 'changed' ) );
	}

	/**
	 * Show the MousePlayer recording of an order (if orders are linked with recordings).
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Order number.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function order( $args, $assoc_args ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $args[0] ) ) : false;
		if ( ! $order ) {
			WP_CLI::error( 'Order not found.' );
		}
		$url = MousePlayer_WC_Replay::order_url( $order );
		if ( '' === $url ) {
			WP_CLI::error( 'This order has no linked recording.' );
		}
		WP_CLI::line( $url );
	}

	/**
	 * Reset all settings: tracking off, Channel ID, API key and the last check removed.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array $args       Arguments.
	 * @param array $assoc_args Options.
	 */
	public function reset( $args, $assoc_args ) {
		WP_CLI::confirm( 'Reset all settings of MousePlayer for WooCommerce?', $assoc_args );
		MousePlayer_WC_Admin_Tools::reset_all();
		WP_CLI::success( 'Settings reset. Tracking is off.' );
	}
}
