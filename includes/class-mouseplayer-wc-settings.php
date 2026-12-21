<?php
/**
 * Settings page (WooCommerce > MousePlayer).
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, status and connection check.
 */
class MousePlayer_WC_Settings {

	const PAGE_SLUG = 'mouseplayer-wc';
	const GROUP     = 'mouseplayer_wc_group';
	const CHECK_KEY = 'mouseplayer_wc_last_check';

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register hooks.
	 *
	 * @param bool $hooks Register the hooks of the settings page (false: only use sanitize()).
	 */
	public function __construct( $hooks = true ) {
		if ( ! $hooks ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'add_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_mouseplayer_wc_check', array( $this, 'handle_check' ) );
	}

	/**
	 * Menu entry below WooCommerce.
	 */
	public function add_menu() {
		$this->hook = (string) add_submenu_page(
			'woocommerce',
			esc_html__( 'MousePlayer', 'mouseplayer-for-woocommerce' ),
			esc_html__( 'MousePlayer', 'mouseplayer-for-woocommerce' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( '' !== $this->hook ) {
			add_action( 'load-' . $this->hook, array( $this, 'add_help' ) );
		}
	}

	/**
	 * Styles and the small script that shows the consent tool list only when it is needed.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue( $hook ) {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'mouseplayer-wc-admin', MOUSEPLAYER_WC_URL . 'assets/admin.css', array(), MOUSEPLAYER_WC_VERSION );
		wp_enqueue_script( 'mouseplayer-wc-admin', MOUSEPLAYER_WC_URL . 'assets/admin.js', array(), MOUSEPLAYER_WC_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'mouseplayer-wc-recordings', MOUSEPLAYER_WC_URL . 'assets/recordings.js', array(), MOUSEPLAYER_WC_VERSION, array( 'in_footer' => true ) );
		$data = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mouseplayer_wc_check' ),
			'labels'  => self::key_labels(),
			'text'    => array(
				'copied'      => __( 'Copied', 'mouseplayer-for-woocommerce' ),
				'copyFailed'  => __( 'Select the text and copy it with Ctrl+C.', 'mouseplayer-for-woocommerce' ),
				'unsaved'     => __( 'Unsaved changes', 'mouseplayer-for-woocommerce' ),
				'saved'       => __( 'Changes take effect on the shop pages after saving.', 'mouseplayer-for-woocommerce' ),
				'fromSnippet' => __( 'Channel ID taken from the pasted snippet.', 'mouseplayer-for-woocommerce' ),
				'fromMeta'    => __( 'Token taken from the pasted meta element.', 'mouseplayer-for-woocommerce' ),
				'checkFailed' => __( 'The check could not run here. The page is reloaded to run it the classic way.', 'mouseplayer-for-woocommerce' ),
				'cancel'      => __( 'Cancel', 'mouseplayer-for-woocommerce' ),
				'close'       => __( 'Close', 'mouseplayer-for-woocommerce' ),
				'search'      => __( 'Search settings', 'mouseplayer-for-woocommerce' ),
				'found'       => self::found_texts(),
				'notFound'    => __( 'No setting found', 'mouseplayer-for-woocommerce' ),
				'collapse'    => __( 'Collapse section', 'mouseplayer-for-woocommerce' ),
				'expand'      => __( 'Expand section', 'mouseplayer-for-woocommerce' ),
				'downloaded'  => __( 'Downloaded', 'mouseplayer-for-woocommerce' ),
				'useThis'     => __( 'Use this setting', 'mouseplayer-for-woocommerce' ),
				'applied'     => __( 'Applied. Save the changes to keep them.', 'mouseplayer-for-woocommerce' ),
				'steps'       => array(
					__( 'Is the MousePlayer script reachable?', 'mouseplayer-for-woocommerce' ),
					__( 'Does MousePlayer accept the API key?', 'mouseplayer-for-woocommerce' ),
					__( 'Does the project belong to this domain?', 'mouseplayer-for-woocommerce' ),
					__( 'Have recordings arrived?', 'mouseplayer-for-woocommerce' ),
				),
			),
		);
		wp_add_inline_script( 'mouseplayer-wc-admin', 'window.mouseplayerWcAdmin=' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Help tabs.
	 */
	public function add_help() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'mouseplayer-wc-start',
				'title'   => __( 'Getting started', 'mouseplayer-for-woocommerce' ),
				'content' => '<p>' . esc_html__( '1. Create a project for this shop in MousePlayer and copy its Channel ID (Project > Code). 2. Paste it here and choose how your consent tool works. 3. Switch tracking on and save. 4. Open the shop in a private window, accept the consent banner and click around. The session then appears in your MousePlayer project.', 'mouseplayer-for-woocommerce' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'mouseplayer-wc-consent',
				'title'   => __( 'Consent', 'mouseplayer-for-woocommerce' ),
				'content' => '<p>' . esc_html__( 'The MousePlayer script, loaded from mouseplayer.com, waits for a positive consent signal before it starts recording. Loading the script itself transmits the IP address and browser information of the visitor to MousePlayer. The safest setup is therefore to let your consent tool block the snippet until the visitor agrees. Automatic detection reads the decision from Consented.eu, Usercentrics, Cookiebot, OneTrust, consentmanager, Borlabs Cookie and Complianz. With your own banner, call MousePlayer.setConsent(true) or setConsent(false). The MousePlayer script treats a Global Privacy Control signal of the browser as no consent.', 'mouseplayer-for-woocommerce' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'mouseplayer-wc-developers',
				'title'   => __( 'Developers', 'mouseplayer-for-woocommerce' ),
				'content' => '<p>' . esc_html__( 'Filters: mouseplayer_wc_is_active (switch tracking off for a request), mouseplayer_wc_script_attributes (type, class and data-* attributes of the snippet element; the script source is fixed), mouseplayer_wc_cmps (consent tools and their attributes), mouseplayer_wc_purchase_statuses (order statuses that count as a purchase), mouseplayer_wc_element_roles (selectors of the shop elements), mouseplayer_wc_event_params (parameters of an event), mouseplayer_wc_page_context (page context), mouseplayer_wc_mask_selectors (masked selectors). Add data-mp-mask or the class mouseplayer-mask to any element to mask its content, and data-mp-ignore or the class mouseplayer-ignore to a field to keep its input out of the recording.', 'mouseplayer-for-woocommerce' ) . '</p>'
					. '<p>' . esc_html__( 'Actions: mouseplayer_wc_settings_changed (settings saved), mouseplayer_wc_order_linked (an order was linked with its recording). PHP: mouseplayer_wc_track_event( $name, $params ) adds an event to the current page. JavaScript: mouseplayerWc.track( name, params ); the DOM events mouseplayer_wc:event (an event was handed over) and mouseplayer_wc:exit_risk (MousePlayer expects the visitor to leave).', 'mouseplayer-for-woocommerce' ) . '</p>'
					. '<p>' . esc_html__( 'WP-CLI: wp mouseplayer status, doctor, enable, disable, get, set, preset, undo, check, order, log, export, import and reset.', 'mouseplayer-for-woocommerce' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'mouseplayer-wc-blocks',
				'title'   => __( 'Blocks and pages', 'mouseplayer-for-woocommerce' ),
				'content' => '<p>' . esc_html__( 'Block "Masked content": everything inside it appears as asterisks in recordings. Every block also has the switch "Mask in MousePlayer recordings" under Advanced. Block "MousePlayer privacy link": the same link as the shortcode [mouseplayer_privacy_link]. In the editor of pages, posts and products, the box "MousePlayer" switches recording off for that page. Block "MousePlayer opt-out" (shortcode [mouseplayer_opt_out]): a button for visitors who do not want to be recorded in their browser. Shortcode [mouseplayer_masked]…[/mouseplayer_masked]: masks the enclosed content in the classic editor and page builders.', 'mouseplayer-for-woocommerce' ) . '</p>',
			)
		);
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'More information', 'mouseplayer-for-woocommerce' ) . '</strong></p>'
			. '<p>' . mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/' ), 'MousePlayer' ) . '</p>'
			. '<p>' . mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/en/company/privacy-policy' ), __( 'Privacy policy', 'mouseplayer-for-woocommerce' ) ) . '</p>'
			. '<p>' . mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/en/company/terms-of-service' ), __( 'Terms of service', 'mouseplayer-for-woocommerce' ) ) . '</p>'
		);
	}

	/**
	 * Register the option and the fields.
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			MOUSEPLAYER_WC_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => mouseplayer_wc_defaults(),
			)
		);

		$sections = array(
			'connection' => __( 'Connection', 'mouseplayer-for-woocommerce' ),
			'consent'    => __( 'Consent', 'mouseplayer-for-woocommerce' ),
			'privacy'    => __( 'Privacy', 'mouseplayer-for-woocommerce' ),
			'rules'      => __( 'Where and when', 'mouseplayer-for-woocommerce' ),
			'events'     => __( 'Shop events', 'mouseplayer-for-woocommerce' ),
			'orders'     => __( 'Orders and recordings', 'mouseplayer-for-woocommerce' ),
			'verify'     => __( 'Domain verification', 'mouseplayer-for-woocommerce' ),
			'advanced'   => __( 'Testing', 'mouseplayer-for-woocommerce' ),
		);
		foreach ( $sections as $id => $title ) {
			add_settings_section( 'mouseplayer_wc_' . $id, $title, array( $this, 'section_intro' ), self::PAGE_SLUG );
		}

		$fields = array(
			array( 'enabled', __( 'Tracking', 'mouseplayer-for-woocommerce' ), 'connection' ),
			array( 'channel_id', __( 'Channel ID', 'mouseplayer-for-woocommerce' ), 'connection' ),
			array( 'api_key', __( 'API key (optional)', 'mouseplayer-for-woocommerce' ), 'connection' ),
			array( 'consent_mode', __( 'How consent is given', 'mouseplayer-for-woocommerce' ), 'consent' ),
			array( 'consent_cmp', __( 'Consent tool', 'mouseplayer-for-woocommerce' ), 'consent' ),
			array( 'exclude_roles', __( 'Do not record', 'mouseplayer-for-woocommerce' ), 'privacy' ),
			array( 'masking', __( 'Masking', 'mouseplayer-for-woocommerce' ), 'privacy' ),
			array( 'mask_more', __( 'More masking', 'mouseplayer-for-woocommerce' ), 'privacy' ),
			array( 'mask_selectors', __( 'Mask by CSS selector', 'mouseplayer-for-woocommerce' ), 'privacy' ),
			array( 'browser_signals', __( 'Browser signals', 'mouseplayer-for-woocommerce' ), 'privacy' ),
			array( 'identify_customers', __( 'Customer accounts', 'mouseplayer-for-woocommerce' ), 'privacy' ),
			array( 'exclude_paths', __( 'Excluded paths', 'mouseplayer-for-woocommerce' ), 'rules' ),
			array( 'exclude_post_types', __( 'Content types not recorded', 'mouseplayer-for-woocommerce' ), 'rules' ),
			array( 'exclude_product_cats', __( 'Product categories not recorded', 'mouseplayer-for-woocommerce' ), 'rules' ),
			array( 'record_window', __( 'Recording period', 'mouseplayer-for-woocommerce' ), 'rules' ),
			array( 'events', __( 'Events', 'mouseplayer-for-woocommerce' ), 'events' ),
			array( 'more_events', __( 'More events', 'mouseplayer-for-woocommerce' ), 'events' ),
			array( 'checkout_events', __( 'Checkout events', 'mouseplayer-for-woocommerce' ), 'events' ),
			array( 'browse_events', __( 'Browsing events', 'mouseplayer-for-woocommerce' ), 'events' ),
			array( 'purchase_statuses', __( 'Counts as a purchase', 'mouseplayer-for-woocommerce' ), 'events' ),
			array( 'event_data', __( 'Data sent with events', 'mouseplayer-for-woocommerce' ), 'events' ),
			array( 'link_orders', __( 'Link orders', 'mouseplayer-for-woocommerce' ), 'orders' ),
			array( 'verify_token', __( 'Verification token', 'mouseplayer-for-woocommerce' ), 'verify' ),
			array( 'console_log', __( 'Browser console', 'mouseplayer-for-woocommerce' ), 'advanced' ),
			array( 'daily_check', __( 'Daily check', 'mouseplayer-for-woocommerce' ), 'advanced' ),
		);
		foreach ( $fields as $field ) {
			$args = array( 'key' => $field[0] );
			if ( in_array( $field[0], array( 'channel_id', 'api_key', 'consent_cmp', 'verify_token', 'exclude_paths', 'mask_selectors' ), true ) ) {
				$args['label_for'] = 'mouseplayer_wc_' . $field[0];
			}
			if ( 'consent_cmp' === $field[0] ) {
				$args['class'] = 'mouseplayer-wc-cmp-row';
			}
			add_settings_field( 'mouseplayer_wc_' . $field[0], $field[1], array( $this, 'field' ), self::PAGE_SLUG, 'mouseplayer_wc_' . $field[2], $args );
		}
	}

	/**
	 * Short introduction under each section title.
	 *
	 * @param array $section Section.
	 */
	public function section_intro( $section ) {
		$texts = array(
			'mouseplayer_wc_connection' => __( 'The Channel ID connects this shop with your MousePlayer project. No visitor data is sent to MousePlayer until tracking is switched on; before that, only a click on Check connection contacts MousePlayer.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_consent'    => __( 'Session replay needs the consent of your visitors. The MousePlayer script waits for a positive consent signal before it starts recording.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_privacy'    => __( 'MousePlayer replaces what is typed into password and payment fields with asterisks before it is sent. Card fields of payment services such as Stripe or PayPal usually run in their own frames and are not part of the recording.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_events'     => __( 'The six steps of the Standard Ecommerce Funnel in MousePlayer. They are only sent together with a recording, that is after consent.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_rules'      => __( 'Pages, content types, categories and times without recording. These rules are the same for every visitor, so they also work with a page cache.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_orders'     => __( 'Watch the session in which an order was placed, right from the order. Off by default.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_verify'     => __( 'Only needed if MousePlayer asks you to prove that you own this domain. The plugin then adds the verification meta element to the home page.', 'mouseplayer-for-woocommerce' ),
			'mouseplayer_wc_advanced'   => __( 'Helps you test the setup. Nothing here changes what is sent to MousePlayer. On any shop page, the admin bar item "MousePlayer > Inspect this page" shows what the plugin would hand over there.', 'mouseplayer-for-woocommerce' ),
		);
		if ( isset( $texts[ $section['id'] ] ) ) {
			echo '<p class="mouseplayer-wc-intro">' . esc_html( $texts[ $section['id'] ] ) . '</p>';
		}
	}

	/**
	 * Name attribute of a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function name( $key ) {
		return MOUSEPLAYER_WC_OPTION . '[' . $key . ']';
	}

	/**
	 * A checkbox with label and optional description.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $hint  Description.
	 */
	private function checkbox( $s, $key, $label, $hint = '' ) {
		$id = 'mouseplayer_wc_' . $key;
		echo '<p class="mouseplayer-wc-check"><label for="' . esc_attr( $id ) . '">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $this->name( $key ) ) . '" value="1" ' . checked( ! empty( $s[ $key ] ), true, false ) . ( '' !== $hint ? ' aria-describedby="' . esc_attr( $id . '_hint' ) . '"' : '' ) . ' /> ';
		echo esc_html( $label ) . '</label>';
		if ( '' !== $hint ) {
			echo '<span class="description" id="' . esc_attr( $id . '_hint' ) . '">' . esc_html( $hint ) . '</span>';
		}
		echo '</p>';
	}

	/**
	 * A checkbox shown as a switch, with label and description.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $hint  Description.
	 */
	private function toggle( $s, $key, $label, $hint = '' ) {
		$id = 'mouseplayer_wc_' . $key;
		echo '<p class="mouseplayer-wc-check mouseplayer-wc-toggle"><label for="' . esc_attr( $id ) . '">';
		echo '<input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" name="' . esc_attr( $this->name( $key ) ) . '" value="1" ' . checked( ! empty( $s[ $key ] ), true, false ) . ( '' !== $hint ? ' aria-describedby="' . esc_attr( $id . '_hint' ) . '"' : '' ) . ' />';
		echo '<span class="mouseplayer-wc-switch" aria-hidden="true"></span>' . esc_html( $label ) . '</label>';
		if ( '' !== $hint ) {
			echo '<span class="description" id="' . esc_attr( $id . '_hint' ) . '">' . esc_html( $hint ) . '</span>';
		}
		echo '</p>';
	}

	/**
	 * Labels of the six event checkboxes: event name and where it is sent.
	 *
	 * @return array Setting key => label.
	 */
	private function event_labels() {
		return array(
			'ev_view_item_list' => __( 'view_item_list: shop, category, tag and product search pages', 'mouseplayer-for-woocommerce' ),
			'ev_select_item'    => __( 'select_item: click on a product in a list', 'mouseplayer-for-woocommerce' ),
			'ev_view_item'      => __( 'view_item: product page', 'mouseplayer-for-woocommerce' ),
			'ev_add_to_cart'    => __( 'add_to_cart: product page, lists and blocks', 'mouseplayer-for-woocommerce' ),
			'ev_begin_checkout' => __( 'begin_checkout: checkout page with a filled cart', 'mouseplayer-for-woocommerce' ),
			'ev_purchase'       => __( 'purchase: order confirmation, once per order', 'mouseplayer-for-woocommerce' ),
		);
	}

	/**
	 * When the MousePlayer script loads and when recording starts, per consent
	 * option, as two bars on a time line (page opened - consent - page left).
	 * admin.js follows the radio buttons.
	 *
	 * @param string $mode Saved consent mode.
	 */
	private function consent_timeline( $mode ) {
		$mode = in_array( $mode, array( 'cmp_block', 'wp_consent_api', 'auto' ), true ) ? $mode : 'auto';
		echo '<div class="mouseplayer-wc-timeline" id="mouseplayer-wc-timeline" data-mode="' . esc_attr( $mode ) . '">';
		echo '<p class="mouseplayer-wc-timeline-title">' . esc_html__( 'On a visit', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<div class="mouseplayer-wc-tl-axis" aria-hidden="true"><span class="mouseplayer-wc-tl-mark mouseplayer-wc-tl-open">' . esc_html__( 'Page opened', 'mouseplayer-for-woocommerce' ) . '</span><span class="mouseplayer-wc-tl-mark mouseplayer-wc-tl-yes">' . esc_html__( 'Visitor consents', 'mouseplayer-for-woocommerce' ) . '</span><span class="mouseplayer-wc-tl-mark mouseplayer-wc-tl-end">' . esc_html__( 'Page left', 'mouseplayer-for-woocommerce' ) . '</span></div>';
		echo '<div class="mouseplayer-wc-tl-row" aria-hidden="true"><span class="mouseplayer-wc-tl-label">' . esc_html__( 'Script from mouseplayer.com (IP address, browser)', 'mouseplayer-for-woocommerce' ) . '</span><span class="mouseplayer-wc-tl-track"><span class="mouseplayer-wc-tl-bar mouseplayer-wc-tl-script"></span></span></div>';
		echo '<div class="mouseplayer-wc-tl-row" aria-hidden="true"><span class="mouseplayer-wc-tl-label">' . esc_html__( 'Recording and shop events', 'mouseplayer-for-woocommerce' ) . '</span><span class="mouseplayer-wc-tl-track"><span class="mouseplayer-wc-tl-bar mouseplayer-wc-tl-rec"></span></span></div>';
		$texts = $this->timeline_texts();
		echo '<p class="description mouseplayer-wc-tl-text" id="mouseplayer-wc-tl-text" aria-live="polite"';
		foreach ( $texts as $key => $text ) {
			echo ' data-' . esc_attr( str_replace( '_', '-', $key ) ) . '="' . esc_attr( $text ) . '"';
		}
		echo '>' . esc_html( $texts[ $mode ] ) . '</p></div>';
	}

	/**
	 * The time line as a sentence, per consent option.
	 *
	 * @return array Mode => sentence.
	 */
	private function timeline_texts() {
		return array(
			'cmp_block'      => __( 'Before consent nothing loads from mouseplayer.com. After consent the script loads and recording starts.', 'mouseplayer-for-woocommerce' ),
			'wp_consent_api' => __( 'The script loads with the page (IP address and browser information reach mouseplayer.com). Recording starts only after consent in the statistics category.', 'mouseplayer-for-woocommerce' ),
			'auto'           => __( 'The script loads with the page (IP address and browser information reach mouseplayer.com) and waits. Recording starts only after a consent signal.', 'mouseplayer-for-woocommerce' ),
		);
	}

	/**
	 * What a recording shows of the checkout and the cart, with the masking
	 * options applied. Made-up values; admin.js follows the checkboxes.
	 *
	 * @param array $s Settings.
	 */
	private function masking_preview( $s ) {
		$star = function ( $text ) {
			return preg_replace( '/\S/u', '*', $text );
		};
		$rows = array(
			'checkout' => array(
				__( 'Checkout in the recording', 'mouseplayer-for-woocommerce' ),
				array(
					array( __( 'Name', 'mouseplayer-for-woocommerce' ), __( 'Alex Example', 'mouseplayer-for-woocommerce' ) ),
					array( __( 'Address', 'mouseplayer-for-woocommerce' ), __( '12 Example Street', 'mouseplayer-for-woocommerce' ) ),
					array( __( 'Email', 'mouseplayer-for-woocommerce' ), 'alex@example.com' ),
				),
			),
			'cart'     => array(
				__( 'Cart in the recording', 'mouseplayer-for-woocommerce' ),
				array(
					array( __( 'Product', 'mouseplayer-for-woocommerce' ), __( 'Example product', 'mouseplayer-for-woocommerce' ) ),
					array( __( 'Price', 'mouseplayer-for-woocommerce' ), '49.90' ),
					array( __( 'Postcode', 'mouseplayer-for-woocommerce' ), '12345' ),
				),
			),
		);
		$cls  = 'mouseplayer-wc-mask' . ( empty( $s['mask_checkout'] ) ? '' : ' mask-checkout' ) . ( empty( $s['mask_cart'] ) ? '' : ' mask-cart' ) . ( empty( $s['ignore_typing'] ) ? '' : ' ignore-typing' );
		echo '<div class="' . esc_attr( $cls ) . '" id="mouseplayer-wc-mask">';
		foreach ( $rows as $area => $box ) {
			echo '<div class="mouseplayer-wc-mask-box mouseplayer-wc-mask-' . esc_attr( $area ) . '"><p class="mouseplayer-wc-mask-title"><span class="dashicons dashicons-video-alt3" aria-hidden="true"></span>' . esc_html( $box[0] ) . '</p><dl>';
			foreach ( $box[1] as $row ) {
				echo '<div><dt>' . esc_html( $row[0] ) . '</dt><dd><span class="mouseplayer-wc-clear">' . esc_html( $row[1] ) . '</span><span class="mouseplayer-wc-starred">' . esc_html( $star( $row[1] ) ) . '</span></dd></div>';
			}
			if ( 'checkout' === $area ) {
				echo '<div class="mouseplayer-wc-mask-typing"><dt>' . esc_html__( 'Typed phone number', 'mouseplayer-for-woocommerce' ) . '</dt><dd><span class="mouseplayer-wc-typed">*********<i aria-hidden="true"></i></span><span class="mouseplayer-wc-untyped">' . esc_html__( 'not recorded', 'mouseplayer-for-woocommerce' ) . '</span></dd></div>';
			}
			echo '</dl><p class="mouseplayer-wc-mask-state"><span class="mouseplayer-wc-state-on">' . esc_html__( 'Masked before it leaves the browser', 'mouseplayer-for-woocommerce' ) . '</span><span class="mouseplayer-wc-state-off">' . esc_html__( 'Visible in the recording', 'mouseplayer-for-woocommerce' ) . '</span></p></div>';
		}
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Example values. The preview follows the three options above.', 'mouseplayer-for-woocommerce' ) . '</p>';

		// The other masking options of this section, so that the preview tells the whole story.
		$own  = '' === trim( (string) $s['mask_selectors'] ) ? 0 : count( array_filter( array_map( 'trim', explode( "\n", (string) $s['mask_selectors'] ) ) ) );
		$more = array(
			'mask_reviews'         => array( ! empty( $s['mask_reviews'] ), __( 'Names of reviewers on product pages are masked.', 'mouseplayer-for-woocommerce' ) ),
			'ignore_search_typing' => array( ! empty( $s['ignore_search_typing'] ), __( 'Typing in search fields is not recorded.', 'mouseplayer-for-woocommerce' ) ),
		);
		/* translators: %s: number of CSS selectors. */
		$own_text = __( 'Own CSS selectors masked on every page: %s', 'mouseplayer-for-woocommerce' );
		echo '<ul class="mouseplayer-wc-mask-more" id="mouseplayer-wc-mask-more">';
		foreach ( $more as $key => $item ) {
			echo '<li data-need="' . esc_attr( $key ) . '"' . ( $item[0] ? '' : ' hidden' ) . '><span class="dashicons dashicons-hidden" aria-hidden="true"></span>' . esc_html( $item[1] ) . '</li>';
		}
		echo '<li data-need="mask_selectors" data-text="' . esc_attr( $own_text ) . '"' . ( $own ? '' : ' hidden' ) . '><span class="dashicons dashicons-hidden" aria-hidden="true"></span><span>' . esc_html( sprintf( $own_text, number_format_i18n( $own ) ) ) . '</span></li>';
		echo '</ul>';
	}

	/**
	 * An example of what one shop event and the page context contain, with
	 * the switches for prices and page context applied - the keys are those
	 * the tracker sends on a product page. Made-up values.
	 *
	 * @param array $s Settings.
	 */
	private function payload_preview( $s ) {
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR';
		$lines    = array(
			array( '', 'view_item', '{' ),
			array( '', 'item_id', '"123"' ),
			array( '', 'item_name', '"' . __( 'Example product', 'mouseplayer-for-woocommerce' ) . '"' ),
			array( '', 'sku', '"EX-123"' ),
			array( 'value', 'price', '49.9' ),
			array( 'value', 'currency', '"' . $currency . '"' ),
			array( 'context', 'setContext', '{' ),
			array( 'context', 'page_type', '"product"' ),
			array( 'context', 'product_id', '"123"' ),
			array( 'context', 'in_stock', 'true' ),
			array( 'context', 'category', '"' . __( 'Example category', 'mouseplayer-for-woocommerce' ) . '"' ),
			array( 'context value', 'price', '49.9' ),
			array( 'context value', 'currency', '"' . $currency . '"' ),
		);
		$cls      = 'mouseplayer-wc-payload' . ( empty( $s['send_value'] ) ? '' : ' send-value' ) . ( empty( $s['send_context'] ) ? '' : ' send-context' );
		echo '<div class="' . esc_attr( $cls ) . '" id="mouseplayer-wc-payload"><p class="mouseplayer-wc-payload-title">' . esc_html__( 'Example: a product page view', 'mouseplayer-for-woocommerce' ) . '</p><div class="mouseplayer-wc-code">';
		$count = count( $lines );
		$need  = '';
		foreach ( $lines as $n => $line ) {
			if ( '{' === $line[2] ) {
				$label = 'view_item' === $line[1] ? 'trackEvent( "view_item", {' : 'setContext( {';
				$need  = $line[0];
				echo '<div class="mouseplayer-wc-code-head" data-need="' . esc_attr( $need ) . '">' . esc_html( $label ) . '</div>';
				continue;
			}
			// A comma after every property but the last of its call, then the call is closed: valid JavaScript.
			$last = $n + 1 >= $count || '{' === $lines[ $n + 1 ][2];
			echo '<div class="mouseplayer-wc-code-line" data-need="' . esc_attr( $line[0] ) . '"><span class="mouseplayer-wc-code-key">' . esc_html( $line[1] ) . '</span>: <span class="mouseplayer-wc-code-val">' . esc_html( $line[2] ) . '</span>' . ( $last ? '' : ',' ) . '</div>';
			if ( $last ) {
				echo '<div class="mouseplayer-wc-code-head mouseplayer-wc-code-end" data-need="' . esc_attr( $need ) . '">} );</div>';
			}
		}
		echo '</div><p class="mouseplayer-wc-payload-legend"><span class="mouseplayer-wc-legend-on">' . esc_html__( 'sent', 'mouseplayer-for-woocommerce' ) . '</span> <span class="mouseplayer-wc-legend-off">' . esc_html__( 'not sent with the current settings', 'mouseplayer-for-woocommerce' ) . '</span></p></div>';
	}

	/**
	 * The six funnel steps as a small diagram. Steps that are switched off are
	 * shown as gaps; admin.js follows the checkboxes, and with JavaScript a
	 * click on a step switches its checkbox.
	 *
	 * @param array $s Settings.
	 */
	private function funnel( $s ) {
		$steps = array(
			'ev_view_item_list' => array( 'list-view', __( 'Product lists', 'mouseplayer-for-woocommerce' ) ),
			'ev_select_item'    => array( 'admin-links', __( 'Product clicked', 'mouseplayer-for-woocommerce' ) ),
			'ev_view_item'      => array( 'visibility', __( 'Product page', 'mouseplayer-for-woocommerce' ) ),
			'ev_add_to_cart'    => array( 'cart', __( 'Added to cart', 'mouseplayer-for-woocommerce' ) ),
			'ev_begin_checkout' => array( 'clipboard', __( 'Checkout', 'mouseplayer-for-woocommerce' ) ),
			'ev_purchase'       => array( 'yes-alt', __( 'Purchase', 'mouseplayer-for-woocommerce' ) ),
		);
		$on    = 0;
		foreach ( array_keys( $steps ) as $key ) {
			$on += empty( $s[ $key ] ) ? 0 : 1;
		}
		echo '<div class="mouseplayer-wc-funnel-box">';
		/* translators: 1: number of funnel steps switched on, 2: number of funnel steps. */
		echo '<p class="mouseplayer-wc-funnel-summary" id="mouseplayer-wc-funnel-summary" aria-live="polite" data-text="' . esc_attr__( '%1$d of %2$d funnel steps are sent.', 'mouseplayer-for-woocommerce' ) . '">' . esc_html( sprintf( __( '%1$d of %2$d funnel steps are sent.', 'mouseplayer-for-woocommerce' ), $on, count( $steps ) ) ) . '</p>';
		$labels = $this->event_labels();
		echo '<ol class="mouseplayer-wc-funnel" aria-label="' . esc_attr__( 'Funnel steps – a click switches the step', 'mouseplayer-for-woocommerce' ) . '">';
		$i = 0;
		foreach ( $steps as $key => $step ) {
			++$i;
			$width = 100 - ( $i - 1 ) * 9;
			$tip   = 'mouseplayer-wc-tip-' . $key;
			echo '<li class="' . esc_attr( empty( $s[ $key ] ) ? 'is-off' : 'is-on' ) . '" data-step="' . esc_attr( $key ) . '"><button type="button" class="mouseplayer-wc-funnel-bar" style="' . esc_attr( 'width:' . $width . '%' ) . '" aria-pressed="' . ( empty( $s[ $key ] ) ? 'false' : 'true' ) . '" aria-describedby="' . esc_attr( $tip ) . '" disabled><span class="dashicons dashicons-' . esc_attr( $step[0] ) . '" aria-hidden="true"></span><span class="mouseplayer-wc-funnel-name">' . esc_html( $step[1] ) . '</span></button>';
			echo '<span class="mouseplayer-wc-funnel-tip" role="tooltip" id="' . esc_attr( $tip ) . '">' . esc_html( $labels[ $key ] ) . '</span></li>';
		}
		echo '</ol>';
		echo '<p class="description">' . esc_html__( 'Steps that are switched off stay empty in the funnel in MousePlayer.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Render one settings field.
	 *
	 * @param array $args Field arguments.
	 */
	public function field( $args ) {
		$s   = mouseplayer_wc_get_settings();
		$key = $args['key'];

		switch ( $key ) {
			case 'enabled':
				$this->toggle( $s, 'enabled', __( 'Record sessions on this shop', 'mouseplayer-for-woocommerce' ), __( 'Adds the MousePlayer snippet to every page of the shop. The MousePlayer script starts recording only after consent.', 'mouseplayer-for-woocommerce' ) );
				break;

			case 'channel_id':
				echo '<input type="text" class="regular-text code" id="mouseplayer_wc_channel_id" name="' . esc_attr( $this->name( 'channel_id' ) ) . '" value="' . esc_attr( $s['channel_id'] ) . '" autocomplete="off" spellcheck="false" pattern="[A-Za-z0-9_\-]{4,64}" aria-describedby="mouseplayer_wc_channel_hint mouseplayer_wc_channel_check" />';
				echo '<p class="mouseplayer-wc-field-check" id="mouseplayer_wc_channel_check" aria-live="polite" data-bad="' . esc_attr__( 'Only letters, digits, hyphens and underscores, 4 to 64 characters.', 'mouseplayer-for-woocommerce' ) . '"></p>';
				echo '<p class="description" id="mouseplayer_wc_channel_hint">' . esc_html__( 'In MousePlayer: open the project and click Code. The Channel ID is the value after channel: in the snippet.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'api_key':
				$saved = '' !== (string) $s['api_key'];
				echo '<input type="password" class="regular-text code" id="mouseplayer_wc_api_key" name="' . esc_attr( $this->name( 'api_key' ) ) . '" value="" autocomplete="new-password" spellcheck="false" aria-describedby="mouseplayer_wc_api_key_hint" placeholder="' . esc_attr( $saved ? __( 'Saved. Leave empty to keep it.', 'mouseplayer-for-woocommerce' ) : 'mp_ro_…' ) . '" />';
				if ( $saved ) {
					$this->checkbox( array( 'api_key_remove' => 0 ), 'api_key_remove', __( 'Remove the saved key', 'mouseplayer-for-woocommerce' ) );
				}
				echo '<p class="description" id="mouseplayer_wc_api_key_hint">' . esc_html__( 'Business and Enterprise plans: a read-only key (starts with mp_ro_) lets the connection check confirm the project, its domain and the latest recording. Tracking works without a key.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'consent_mode':
				$modes = array(
					'cmp_block'      => array( __( 'My consent tool blocks the snippet until the visitor agrees (recommended)', 'mouseplayer-for-woocommerce' ), __( 'The snippet is printed as a blocked script with the attributes of your consent tool. Before consent it does not even run.', 'mouseplayer-for-woocommerce' ) ),
					'wp_consent_api' => array( __( 'WP Consent API', 'mouseplayer-for-woocommerce' ), __( 'For consent plugins that support the WP Consent API. Recording follows the statistics category.', 'mouseplayer-for-woocommerce' ) ),
					'auto'           => array( __( 'Automatic detection or my own banner', 'mouseplayer-for-woocommerce' ), __( 'The snippet loads and waits. It reads the decision of a supported consent tool, or your banner calls MousePlayer.setConsent(true) and MousePlayer.setConsent(false).', 'mouseplayer-for-woocommerce' ) ),
				);
				echo '<fieldset class="mouseplayer-wc-options"><legend class="screen-reader-text">' . esc_html__( 'How consent is given', 'mouseplayer-for-woocommerce' ) . '</legend>';
				foreach ( $modes as $mode => $texts ) {
					echo '<label class="mouseplayer-wc-option"><input type="radio" name="' . esc_attr( $this->name( 'consent_mode' ) ) . '" value="' . esc_attr( $mode ) . '" ' . checked( $s['consent_mode'], $mode, false ) . ' />';
					echo '<span class="mouseplayer-wc-option-body"><span class="mouseplayer-wc-option-title">' . esc_html( $texts[0] ) . '</span>';
					echo '<span class="description">' . esc_html( $texts[1] ) . '</span>';
					if ( 'wp_consent_api' === $mode ) {
						echo '<span class="description">' . esc_html( function_exists( 'wp_has_consent' ) ? __( 'Status: the WP Consent API is active on this site.', 'mouseplayer-for-woocommerce' ) : __( 'Status: the WP Consent API plugin is not active on this site.', 'mouseplayer-for-woocommerce' ) ) . '</span>';
					}
					echo '</span></label>';
				}
				echo '</fieldset>';
				$this->consent_timeline( $s['consent_mode'] );
				break;

			case 'consent_cmp':
				echo '<select id="mouseplayer_wc_consent_cmp" name="' . esc_attr( $this->name( 'consent_cmp' ) ) . '" aria-describedby="mouseplayer_wc_consent_cmp_hint">';
				echo '<option value="">' . esc_html__( 'Choose your consent tool', 'mouseplayer-for-woocommerce' ) . '</option>';
				foreach ( mouseplayer_wc_cmps() as $cmp => $info ) {
					echo '<option value="' . esc_attr( $cmp ) . '" ' . selected( $s['consent_cmp'], $cmp, false ) . '>' . esc_html( $info['name'] ) . '</option>';
				}
				echo '</select>';
				echo '<p class="description" id="mouseplayer_wc_consent_cmp_hint">' . esc_html__( 'Used with the first option. In Consented.eu, add the MousePlayer service; in the other tools, MousePlayer belongs to the statistics category. The attributes can change between major versions of a consent tool: check its documentation if no sessions arrive after consent.', 'mouseplayer-for-woocommerce' ) . '</p>';
				$this->detected_cmps( $s );
				break;

			case 'mask_more':
				$this->checkbox( $s, 'mask_reviews', __( 'Mask the names of reviewers on product pages', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'ignore_search_typing', __( 'Do not record typing in search fields', 'mouseplayer-for-woocommerce' ), __( 'Searches can contain names or order numbers. The search itself and its results stay visible.', 'mouseplayer-for-woocommerce' ) );
				echo '<p class="description">' . esc_html__( 'In any page builder: add the CSS class mouseplayer-mask to an element to mask it, or mouseplayer-ignore to a field to keep its typing out of the recording. In the classic editor: [mouseplayer_masked]…[/mouseplayer_masked].', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'mask_selectors':
				echo '<textarea class="large-text code" rows="3" id="mouseplayer_wc_mask_selectors" name="' . esc_attr( $this->name( 'mask_selectors' ) ) . '" spellcheck="false" aria-describedby="mouseplayer_wc_mask_selectors_hint" placeholder=".customer-name&#10;#loyalty-card">' . esc_textarea( (string) $s['mask_selectors'] ) . '</textarea>';
				echo '<p class="description" id="mouseplayer_wc_mask_selectors_hint">' . esc_html__( 'One CSS selector per line, up to 30. The content of matching elements appears as asterisks in recordings, on every page.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'browser_signals':
				echo '<fieldset aria-describedby="mouseplayer_wc_signals_hint"><legend class="screen-reader-text">' . esc_html__( 'Browser signals', 'mouseplayer-for-woocommerce' ) . '</legend>';
				$this->checkbox( $s, 'respect_gpc', __( 'Respect Global Privacy Control: do not even load the MousePlayer script', 'mouseplayer-for-woocommerce' ), __( 'MousePlayer treats the signal as no consent anyway; this also keeps the IP address of these visitors away from mouseplayer.com.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'respect_dnt', __( 'Respect Do Not Track as well', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'skip_bots', __( 'Skip bots, link previews and test robots', 'mouseplayer-for-woocommerce' ), __( 'Saves recordings of your plan for real visitors.', 'mouseplayer-for-woocommerce' ) );
				echo '</fieldset>';
				echo '<p class="description" id="mouseplayer_wc_signals_hint">' . esc_html__( 'Decided in the browser of the visitor, so it works with a page cache. Visitors can also opt out themselves: add the block "MousePlayer opt-out" or the shortcode [mouseplayer_opt_out] to your privacy policy. Team members exclude their own browser in the admin bar (MousePlayer > Exclude this browser).', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'exclude_post_types':
				echo '<fieldset class="mouseplayer-wc-chips" aria-describedby="mouseplayer_wc_types_hint"><legend class="screen-reader-text">' . esc_html__( 'Content types not recorded', 'mouseplayer-for-woocommerce' ) . '</legend>';
				foreach ( MousePlayer_WC_Rules::post_types() as $type => $label ) {
					echo '<label class="mouseplayer-wc-role"><input type="checkbox" name="' . esc_attr( $this->name( 'exclude_post_types' ) ) . '[]" value="' . esc_attr( $type ) . '" ' . checked( in_array( $type, (array) $s['exclude_post_types'], true ), true, false ) . ' /><span class="mouseplayer-wc-role-name">' . esc_html( $label ) . '</span></label>';
				}
				echo '</fieldset><p class="description" id="mouseplayer_wc_types_hint">' . esc_html__( 'Single entries and archives of these types are not recorded, for example blog posts. Cart, checkout and My Account are pages: excluding pages excludes them as well.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'exclude_product_cats':
				$terms = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => false,
						'number'     => 500,
						'orderby'    => 'name',
					)
				);
				if ( ! is_array( $terms ) || ! $terms ) {
					echo '<p class="description">' . esc_html__( 'No product categories yet.', 'mouseplayer-for-woocommerce' ) . '</p>';
					break;
				}
				// Subcategories show their parent, so that equal names stay apart ("Women › Shoes").
				$names = array();
				foreach ( $terms as $term ) {
					$names[ (int) $term->term_id ] = $term->name;
				}
				$chosen = array_map( 'intval', (array) $s['exclude_product_cats'] );
				echo '<fieldset class="mouseplayer-wc-chips" aria-describedby="mouseplayer_wc_cats_hint"><legend class="screen-reader-text">' . esc_html__( 'Product categories not recorded', 'mouseplayer-for-woocommerce' ) . '</legend>';
				foreach ( $terms as $term ) {
					$name = isset( $names[ (int) $term->parent ] ) ? $names[ (int) $term->parent ] . ' › ' . $term->name : $term->name;
					/* translators: %s: number of products. */
					$title = sprintf( _n( '%s product', '%s products', (int) $term->count, 'mouseplayer-for-woocommerce' ), number_format_i18n( (int) $term->count ) );
					echo '<label class="mouseplayer-wc-role"><input type="checkbox" name="' . esc_attr( $this->name( 'exclude_product_cats' ) ) . '[]" value="' . esc_attr( (string) $term->term_id ) . '" ' . checked( in_array( (int) $term->term_id, $chosen, true ), true, false ) . ' /><span class="mouseplayer-wc-role-name">' . esc_html( $name ) . '</span><span class="mouseplayer-wc-role-count" title="' . esc_attr( $title ) . '"><span aria-hidden="true">' . esc_html( number_format_i18n( (int) $term->count ) ) . '</span><span class="screen-reader-text">' . esc_html( $title ) . '</span></span></label>';
				}
				echo '</fieldset><p class="description" id="mouseplayer_wc_cats_hint">' . esc_html__( 'Product pages and category pages of these categories and their subcategories are not recorded, for example for sensitive products.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'record_window':
				$env      = wp_get_environment_type();
				$env_text = sprintf(
					/* translators: %s: environment type of the site, for example production or staging. */
					__( 'This site reports the environment type "%s" (WP_ENVIRONMENT_TYPE). Copies for staging and development then never record.', 'mouseplayer-for-woocommerce' ),
					$env
				);
				$this->checkbox( $s, 'production_only', __( 'Record only on the production site', 'mouseplayer-for-woocommerce' ), $env_text );
				echo '<p class="mouseplayer-wc-inline"><label for="mouseplayer_wc_record_until">' . esc_html__( 'Record until (including this day)', 'mouseplayer-for-woocommerce' ) . '</label> ';
				echo '<input type="date" id="mouseplayer_wc_record_until" name="' . esc_attr( $this->name( 'record_until' ) ) . '" value="' . esc_attr( (string) $s['record_until'] ) . '" aria-describedby="mouseplayer_wc_record_until_hint" /></p>';
				if ( MousePlayer_WC_Rules::has_ended( $s ) ) {
					echo '<p class="mouseplayer-wc-field-check is-bad">' . esc_html__( 'The end date has passed: nothing is recorded at the moment.', 'mouseplayer-for-woocommerce' ) . '</p>';
				}
				echo '<p class="description" id="mouseplayer_wc_record_until_hint">' . esc_html__( 'Optional, for a campaign or a test week. Empty: no end. The time zone of the site applies.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'checkout_events':
				echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Checkout events', 'mouseplayer-for-woocommerce' ) . '</legend>';
				$this->checkbox( $s, 'ev_shipping_payment', __( 'add_shipping_info and add_payment_info: the chosen shipping and payment method', 'mouseplayer-for-woocommerce' ), __( 'Only the key of the method, for example flat_rate or stripe.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'ev_checkout_error', __( 'checkout_error: the checkout shows an error', 'mouseplayer-for-woocommerce' ), __( 'The number of errors and the names of the affected fields (for example billing_email), never what was typed and never the text of the message. Find failed checkouts in MousePlayer and watch them.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'ev_coupon', __( 'coupon_applied and coupon_removed', 'mouseplayer-for-woocommerce' ) );
				echo '<div class="mouseplayer-wc-sub">';
				$this->checkbox( $s, 'send_coupon_code', __( 'Send the coupon code with coupon and purchase events', 'mouseplayer-for-woocommerce' ), __( 'Leave it off if you hand out personal codes.', 'mouseplayer-for-woocommerce' ) );
				echo '</div>';
				$this->checkbox( $s, 'checkout_steps', __( 'Checkout sections as MousePlayer steps', 'mouseplayer-for-woocommerce' ), __( 'Contact, billing, shipping, shipping method and payment become steps of the page in MousePlayer, so funnels and replays show where in the checkout a visitor stopped.', 'mouseplayer-for-woocommerce' ) );
				echo '</fieldset>';
				break;

			case 'browse_events':
				echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Browsing events', 'mouseplayer-for-woocommerce' ) . '</legend>';
				$this->checkbox( $s, 'ev_search', __( 'search: the number of results of a search', 'mouseplayer-for-woocommerce' ) );
				echo '<div class="mouseplayer-wc-sub">';
				$this->checkbox( $s, 'send_search_term', __( 'Send the search term as well', 'mouseplayer-for-woocommerce' ), __( 'Search terms can contain personal data. Shows what visitors looked for and did not find.', 'mouseplayer-for-woocommerce' ) );
				echo '</div>';
				$this->checkbox( $s, 'ev_filter', __( 'filter_products: sorting and number of filters of a product list', 'mouseplayer-for-woocommerce' ), __( 'The sort key and how many filters are active, not their values.', 'mouseplayer-for-woocommerce' ) );
				echo '</fieldset>';
				break;

			case 'link_orders':
				$this->toggle( $s, 'link_orders', __( 'Link orders with their recording', 'mouseplayer-for-woocommerce' ), __( 'After consent, the checkout page reports the MousePlayer session ID to this shop (not to MousePlayer), and the new order keeps it. The order, the order list and the order preview then show "Watch the recording".', 'mouseplayer-for-woocommerce' ) );
				echo '<p class="mouseplayer-wc-inline"><label for="mouseplayer_wc_link_retention">' . esc_html__( 'Remove the link after', 'mouseplayer-for-woocommerce' ) . '</label> ';
				echo '<input type="number" class="small-text" min="1" max="3650" id="mouseplayer_wc_link_retention" name="' . esc_attr( $this->name( 'link_retention' ) ) . '" aria-describedby="mouseplayer_wc_link_retention_hint" value="' . esc_attr( (string) (int) $s['link_retention'] ) . '" /> ' . esc_html__( 'days', 'mouseplayer-for-woocommerce' ) . '</p>';
				echo '<div class="mouseplayer-wc-order-preview" aria-hidden="true"><span class="mouseplayer-wc-order-preview-head">' . esc_html__( 'Order #1042', 'mouseplayer-for-woocommerce' ) . '</span><span class="button button-primary"><span class="dashicons dashicons-controls-play"></span> ' . esc_html__( 'Watch the recording', 'mouseplayer-for-woocommerce' ) . '</span></div>';
				echo '<p class="description" id="mouseplayer_wc_link_retention_hint">' . esc_html__( 'The session ID links an identified buyer with a recording; describe it in your privacy policy (the suggested text follows this setting). The personal data export and erasure tools of WordPress include the link.', 'mouseplayer-for-woocommerce' ) . '</p>';
				if ( MousePlayer_WC_Replay::has_links() ) {
					$linked = MousePlayer_WC_Replay::recent_count();
					/* translators: %s: number of orders. */
					echo '<p class="mouseplayer-wc-field-check is-good">' . esc_html( sprintf( _n( '%s order with recording in the last 30 days.', '%s orders with recording in the last 30 days.', $linked, 'mouseplayer-for-woocommerce' ), number_format_i18n( $linked ) ) ) . '</p>';
				}
				break;

			case 'daily_check':
				$this->checkbox( $s, 'daily_check', __( 'Check the connection once a day', 'mouseplayer-for-woocommerce' ), __( 'Your server runs Check connection once a day (with the API key, if saved) and the status shows the result. Sends the same requests as the button, no visitor data.', 'mouseplayer-for-woocommerce' ) );
				break;

			case 'exclude_roles':
				echo '<fieldset aria-describedby="mouseplayer_wc_roles_hint"><legend class="screen-reader-text">' . esc_html__( 'Do not record', 'mouseplayer-for-woocommerce' ) . '</legend>';
				// Accounts per role (count_users() - numbers only, no user data).
				$users    = count_users();
				$per_role = isset( $users['avail_roles'] ) ? (array) $users['avail_roles'] : array();
				$total    = isset( $users['total_users'] ) ? (int) $users['total_users'] : 0;
				$excluded = 0;
				foreach ( wp_roles()->get_names() as $role => $label ) {
					$count     = isset( $per_role[ $role ] ) ? (int) $per_role[ $role ] : 0;
					$is_on     = in_array( $role, (array) $s['exclude_roles'], true );
					$excluded += $is_on ? $count : 0;
					/* translators: %s: number of user accounts */
					$title = sprintf( _n( '%s account', '%s accounts', $count, 'mouseplayer-for-woocommerce' ), number_format_i18n( $count ) );
					echo '<label class="mouseplayer-wc-role"><input type="checkbox" name="' . esc_attr( $this->name( 'exclude_roles' ) ) . '[]" value="' . esc_attr( $role ) . '" data-count="' . esc_attr( (string) $count ) . '" ' . checked( $is_on, true, false ) . ' /><span class="mouseplayer-wc-role-name">' . esc_html( translate_user_role( $label ) ) . '</span><span class="mouseplayer-wc-role-count" title="' . esc_attr( $title ) . '"><span aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="screen-reader-text">' . esc_html( $title ) . '</span></span></label>';
				}
				$excluded = min( $excluded, $total );
				/* translators: 1: number of user accounts that are never recorded, 2: number of all user accounts */
				$sentence = __( '%1$s of %2$s user accounts are never recorded.', 'mouseplayer-for-woocommerce' );
				echo '<div class="mouseplayer-wc-roles-meter" data-total="' . esc_attr( (string) $total ) . '"><span class="mouseplayer-wc-meter" aria-hidden="true"><span class="mouseplayer-wc-meter-fill" style="' . esc_attr( 'width:' . ( $total ? round( $excluded / $total * 100 ) : 0 ) . '%' ) . '"></span></span>';
				echo '<span class="mouseplayer-wc-meter-text" id="mouseplayer-wc-roles-text" aria-live="polite" data-text="' . esc_attr( $sentence ) . '">' . esc_html( sprintf( $sentence, number_format_i18n( $excluded ), number_format_i18n( $total ) ) ) . '</span></div>';
				echo '<p class="description" id="mouseplayer_wc_roles_hint">' . esc_html__( 'Logged-in users with these roles are never recorded and send no events. Visitors who are not logged in are recorded after consent.', 'mouseplayer-for-woocommerce' ) . '</p>';
				echo '</fieldset>';
				break;

			case 'masking':
				$this->checkbox( $s, 'mask_checkout', __( 'Mask checkout, order confirmation, order tracking and My Account', 'mouseplayer-for-woocommerce' ), __( 'The content of these pages is replaced by asterisks before it leaves the browser: names, addresses, email addresses and order details. Clicks and scrolling stay visible.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'mask_cart', __( 'Mask the cart page as well', 'mouseplayer-for-woocommerce' ), __( 'Hides product names, prices and the postcode of the shipping calculator on the cart page.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'ignore_typing', __( 'Do not record typing in shop forms', 'mouseplayer-for-woocommerce' ), __( 'Typing in checkout, address and account fields is not recorded at all, not even as asterisks. Applies to the classic and the block checkout.', 'mouseplayer-for-woocommerce' ) );
				$this->masking_preview( $s );
				break;

			case 'identify_customers':
				$this->checkbox( $s, 'identify_customers', __( 'Link recordings of logged-in customers with a pseudonym', 'mouseplayer-for-woocommerce' ), __( 'Sends a stable pseudonym derived from the user ID and a secret key of this site, never the email address. Lets you follow the visits of one customer account. Leave it off if you do not need it.', 'mouseplayer-for-woocommerce' ) );
				break;

			case 'events':
				echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Events', 'mouseplayer-for-woocommerce' ) . '</legend>';
				foreach ( $this->event_labels() as $ev_key => $ev_label ) {
					$this->checkbox( $s, $ev_key, $ev_label );
				}
				echo '</fieldset>';
				$this->funnel( $s );
				break;

			case 'event_data':
				$this->checkbox( $s, 'send_value', __( 'Send prices, order value and currency', 'mouseplayer-for-woocommerce' ), __( 'Needed for the revenue under the Purchase step of the funnel.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'send_context', __( 'Send the page context', 'mouseplayer-for-woocommerce' ), __( 'Page type, product ID, category, stock status and cart size; with prices switched on also the product price, the cart value and the currency. On variable products the context follows the chosen variation. MousePlayer uses it to describe sessions, for example "compared three products of the same category".', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'send_customer_type', __( 'Send whether a buyer is a new or returning customer', 'mouseplayer-for-woocommerce' ), __( 'With the purchase: new or returning, worked out in the shop from earlier paid orders of the same account or email address. Only the answer is sent.', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'mark_roles', __( 'Mark the shop elements for MousePlayer', 'mouseplayer-for-woocommerce' ), __( 'Tells MousePlayer where prices, buttons, product images, variations, coupons and filters of WooCommerce are, so that clicks and heatmaps name them correctly. Only CSS selectors are passed; no additional data is read from the page.', 'mouseplayer-for-woocommerce' ) );
				$this->payload_preview( $s );
				break;

			case 'exclude_paths':
				echo '<textarea class="large-text code" rows="3" id="mouseplayer_wc_exclude_paths" name="' . esc_attr( $this->name( 'exclude_paths' ) ) . '" spellcheck="false" aria-describedby="mouseplayer_wc_exclude_paths_hint" placeholder="/wholesale/&#10;/members/">' . esc_textarea( (string) $s['exclude_paths'] ) . '</textarea>';
				echo '<p class="description" id="mouseplayer_wc_exclude_paths_hint">' . esc_html__( 'One path per line, starting with a slash. Pages whose address starts with one of them are never recorded and send no events. Single pages, posts and products can also be excluded in their editor (box "MousePlayer").', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'more_events':
				echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'More events', 'mouseplayer-for-woocommerce' ) . '</legend>';
				$this->checkbox( $s, 'ev_view_cart', __( 'view_cart: cart page with products in the cart', 'mouseplayer-for-woocommerce' ) );
				$this->checkbox( $s, 'ev_remove_from_cart', __( 'remove_from_cart: a product is removed from the cart', 'mouseplayer-for-woocommerce' ), __( 'Not part of the six funnel steps. MousePlayer shows them in the event timeline of a session. remove_from_cart is handed over with the next page or cart refresh.', 'mouseplayer-for-woocommerce' ) );
				echo '</fieldset>';
				break;

			case 'purchase_statuses':
				$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
				echo '<fieldset class="mouseplayer-wc-chips" aria-describedby="mouseplayer_wc_statuses_hint"><legend class="screen-reader-text">' . esc_html__( 'Counts as a purchase', 'mouseplayer-for-woocommerce' ) . '</legend>';
				foreach ( $statuses as $status => $label ) {
					$status = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
					if ( in_array( $status, array( 'pending', 'cancelled', 'failed', 'refunded', 'checkout-draft' ), true ) ) {
						continue;
					}
					echo '<label class="mouseplayer-wc-role"><input type="checkbox" name="' . esc_attr( $this->name( 'purchase_statuses' ) ) . '[]" value="' . esc_attr( $status ) . '" ' . checked( in_array( $status, (array) $s['purchase_statuses'], true ), true, false ) . ' /><span class="mouseplayer-wc-role-name">' . esc_html( $label ) . '</span></label>';
				}
				echo '</fieldset>';
				echo '<p class="description" id="mouseplayer_wc_statuses_hint">' . esc_html__( 'The purchase event is sent once per order when its confirmation page shows one of these statuses. Unpaid pending, cancelled, failed and refunded orders never count.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;

			case 'console_log':
				$this->toggle( $s, 'console_log', __( 'Log what the plugin hands to MousePlayer in the browser console', 'mouseplayer-for-woocommerce' ), __( 'For testing: open the shop in a private window, accept the banner and open the developer tools. Every shop event and page context is shown with the prefix [MousePlayer for WooCommerce]. Switch it off again after testing.', 'mouseplayer-for-woocommerce' ) );
				break;

			case 'verify_token':
				echo '<input type="text" class="regular-text code" id="mouseplayer_wc_verify_token" name="' . esc_attr( $this->name( 'verify_token' ) ) . '" value="' . esc_attr( $s['verify_token'] ) . '" placeholder="mp-verify-…" spellcheck="false" autocomplete="off" aria-describedby="mouseplayer_wc_verify_token_hint" />';
				echo '<p class="description" id="mouseplayer_wc_verify_token_hint">' . esc_html__( 'Copy the token from the domain verification in your MousePlayer project settings, save here, then start the check in MousePlayer.', 'mouseplayer-for-woocommerce' ) . '</p>';
				break;
		}
	}

	/**
	 * Add a settings notice once. On the very first save the option does not exist yet, and WordPress runs the
	 * sanitize callback twice (update_option, then add_option), which would show every notice twice.
	 *
	 * @param string $code    Notice code.
	 * @param string $message Notice text.
	 * @param string $type    error or warning.
	 */
	private static function settings_error( $code, $message, $type = 'error' ) {
		foreach ( get_settings_errors( MOUSEPLAYER_WC_OPTION ) as $known ) {
			if ( isset( $known['code'] ) && $code === $known['code'] ) {
				return;
			}
		}
		add_settings_error( MOUSEPLAYER_WC_OPTION, $code, $message, $type );
	}

	/**
	 * Validate everything that comes in.
	 *
	 * @param mixed $input Raw form data.
	 * @return array
	 */
	public function sanitize( $input ) {
		$old = mouseplayer_wc_get_settings();
		$out = $old;
		if ( ! is_array( $input ) ) {
			return $old;
		}

		$channel = trim( sanitize_text_field( self::input_text( $input, 'channel_id' ) ) );
		if ( '' === $channel || preg_match( '/^[A-Za-z0-9_-]{4,64}$/', $channel ) ) {
			$out['channel_id'] = $channel;
		} else {
			self::settings_error( 'channel', __( 'The Channel ID may only contain letters, digits, hyphens and underscores. The previous value was kept.', 'mouseplayer-for-woocommerce' ) );
		}

		// The API key lives in its own option that is not autoloaded (MOUSEPLAYER_WC_KEY_OPTION).
		if ( ! empty( $input['api_key_remove'] ) ) {
			delete_option( MOUSEPLAYER_WC_KEY_OPTION );
		} elseif ( '' !== trim( self::input_text( $input, 'api_key' ) ) ) {
			$key = trim( sanitize_text_field( self::input_text( $input, 'api_key' ) ) );
			if ( preg_match( '/^mp_ro_[A-Za-z0-9]{16,128}$/', $key ) ) {
				update_option( MOUSEPLAYER_WC_KEY_OPTION, $key, false );
			} elseif ( preg_match( '/^mp_[a-z]{2,4}_[A-Za-z0-9]{16,128}$/', $key ) ) {
				self::settings_error( 'api_key', __( 'Only a read-only API key (it starts with mp_ro_) can be saved here. The key was not saved.', 'mouseplayer-for-woocommerce' ) );
			} else {
				self::settings_error( 'api_key', __( 'This does not look like a read-only MousePlayer API key (it starts with mp_ro_). The key was not saved.', 'mouseplayer-for-woocommerce' ) );
			}
		}

		$mode                = sanitize_key( self::input_text( $input, 'consent_mode' ) );
		$out['consent_mode'] = in_array( $mode, array( 'cmp_block', 'wp_consent_api', 'auto' ), true ) ? $mode : 'auto';
		$cmp                 = sanitize_key( self::input_text( $input, 'consent_cmp' ) );
		$out['consent_cmp']  = array_key_exists( $cmp, mouseplayer_wc_cmps() ) ? $cmp : '';
		if ( 'cmp_block' === $out['consent_mode'] && '' === $out['consent_cmp'] ) {
			self::settings_error( 'cmp', __( 'Choose the consent tool that blocks the snippet. Until then the snippet is printed without blocking attributes and waits for a consent signal.', 'mouseplayer-for-woocommerce' ), 'warning' );
		}

		$roles                = isset( $input['exclude_roles'] ) && is_array( $input['exclude_roles'] ) ? array_map( 'sanitize_key', array_filter( $input['exclude_roles'], 'is_scalar' ) ) : array();
		$out['exclude_roles'] = array_values( array_intersect( $roles, array_keys( wp_roles()->get_names() ) ) );

		$flags = array( 'enabled', 'mask_checkout', 'mask_cart', 'ignore_typing', 'identify_customers', 'ev_view_item_list', 'ev_select_item', 'ev_view_item', 'ev_add_to_cart', 'ev_begin_checkout', 'ev_purchase', 'ev_view_cart', 'ev_remove_from_cart', 'send_value', 'send_context', 'mark_roles', 'console_log', 'link_orders', 'ev_shipping_payment', 'ev_checkout_error', 'ev_coupon', 'send_coupon_code', 'ev_search', 'send_search_term', 'ev_filter', 'send_customer_type', 'checkout_steps', 'skip_bots', 'respect_gpc', 'respect_dnt', 'production_only', 'mask_reviews', 'ignore_search_typing', 'daily_check' );
		foreach ( $flags as $flag ) {
			$out[ $flag ] = ! empty( $input[ $flag ] ) ? 1 : 0;
		}

		$known                    = function_exists( 'wc_get_order_statuses' ) ? array_map(
			function ( $status ) {
				return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
			},
			array_keys( wc_get_order_statuses() )
		) : mouseplayer_wc_defaults()['purchase_statuses'];
		$known                    = array_diff( $known, array( 'pending', 'cancelled', 'failed', 'refunded', 'checkout-draft' ) );
		$statuses                 = isset( $input['purchase_statuses'] ) && is_array( $input['purchase_statuses'] ) ? array_map( 'sanitize_key', array_filter( $input['purchase_statuses'], 'is_scalar' ) ) : array();
		$out['purchase_statuses'] = array_values( array_intersect( $statuses, $known ) );
		if ( ! empty( $out['ev_purchase'] ) && array() === $out['purchase_statuses'] ) {
			self::settings_error( 'statuses', __( 'No order status counts as a purchase, so no purchase event is sent.', 'mouseplayer-for-woocommerce' ), 'warning' );
		}

		$paths = array();
		$bad   = 0;
		$raw   = sanitize_textarea_field( self::input_text( $input, 'exclude_paths' ) );
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $path_line ) {
			$path_line = trim( $path_line );
			if ( '' === $path_line ) {
				continue;
			}
			if ( '/' === $path_line[0] && strlen( $path_line ) <= 200 && preg_match( '#^/[^\s?\#]*$#', $path_line ) ) {
				$paths[] = $path_line;
			} else {
				++$bad;
			}
		}
		$out['exclude_paths'] = implode( "\n", array_slice( array_values( array_unique( $paths ) ), 0, 50 ) );
		if ( $bad ) {
			self::settings_error( 'paths', __( 'Some excluded paths were left out: each line must start with a slash and contain no spaces, ? or #.', 'mouseplayer-for-woocommerce' ), 'warning' );
		}

		$retention             = absint( self::input_text( $input, 'link_retention' ) );
		$out['link_retention'] = min( 3650, max( 1, $retention ? $retention : 90 ) );

		$until = trim( sanitize_text_field( self::input_text( $input, 'record_until' ) ) );
		if ( '' === $until || ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $until, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ) {
			$out['record_until'] = $until;
		} else {
			self::settings_error( 'until', __( 'The end date of the recording is not a valid date. The previous value was kept.', 'mouseplayer-for-woocommerce' ) );
		}

		$types                     = isset( $input['exclude_post_types'] ) && is_array( $input['exclude_post_types'] ) ? array_map( 'sanitize_key', array_filter( $input['exclude_post_types'], 'is_scalar' ) ) : array();
		$out['exclude_post_types'] = array_values( array_intersect( $types, array_keys( MousePlayer_WC_Rules::post_types() ) ) );

		$cats = isset( $input['exclude_product_cats'] ) && is_array( $input['exclude_product_cats'] ) ? array_filter( array_map( 'absint', array_filter( $input['exclude_product_cats'], 'is_scalar' ) ) ) : array();
		$ok   = array();
		foreach ( $cats as $cat ) {
			if ( term_exists( (int) $cat, 'product_cat' ) ) {
				$ok[] = (int) $cat;
			}
		}
		$out['exclude_product_cats'] = array_values( array_unique( $ok ) );

		$selectors = array();
		$rejected  = 0;
		$raw_sel   = sanitize_textarea_field( self::input_text( $input, 'mask_selectors' ) );
		foreach ( preg_split( '/\r\n|\r|\n/', $raw_sel ) as $sel_line ) {
			$sel_line = trim( $sel_line );
			if ( '' === $sel_line ) {
				continue;
			}
			if ( MousePlayer_WC_Tracker::valid_selectors( array( $sel_line ) ) ) {
				$selectors[] = $sel_line;
			} else {
				++$rejected;
			}
		}
		$out['mask_selectors'] = implode( "\n", array_slice( array_values( array_unique( $selectors ) ), 0, 30 ) );
		if ( $rejected ) {
			self::settings_error( 'selectors', __( 'Some CSS selectors were left out: they may not contain < > { } ; or a backslash and may be at most 300 characters long.', 'mouseplayer-for-woocommerce' ), 'warning' );
		}
		if ( ! empty( $out['send_coupon_code'] ) && empty( $out['ev_coupon'] ) && empty( $out['ev_purchase'] ) ) {
			$out['send_coupon_code'] = 0;
		}
		if ( ! empty( $out['send_search_term'] ) && empty( $out['ev_search'] ) ) {
			$out['send_search_term'] = 0;
		}

		$token = trim( sanitize_text_field( self::input_text( $input, 'verify_token' ) ) );
		if ( '' === $token || preg_match( '/^mp-verify-[a-f0-9]{32}$/', $token ) ) {
			$out['verify_token'] = $token;
		} else {
			self::settings_error( 'verify', __( 'The verification token looks like mp-verify- followed by 32 characters. The previous value was kept.', 'mouseplayer-for-woocommerce' ) );
		}

		if ( ! empty( $out['enabled'] ) && '' === $out['channel_id'] ) {
			self::settings_error( 'nochannel', __( 'Tracking is switched on, but without a Channel ID nothing is recorded.', 'mouseplayer-for-woocommerce' ), 'warning' );
		}

		// A changed setup makes the last connection check meaningless.
		delete_transient( self::CHECK_KEY );

		unset( $out['api_key'] );
		return array_intersect_key( $out, mouseplayer_wc_defaults() );
	}

	/**
	 * Run the connection check and go back to the settings page.
	 */
	public function handle_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mouseplayer-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mouseplayer_wc_check' );

		$s = mouseplayer_wc_get_settings();
		set_transient(
			self::CHECK_KEY,
			array(
				'time' => time(),
				'rows' => MousePlayer_WC_Connection::run( $s ),
			),
			DAY_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) . '#mouseplayer-wc-status' );
		exit;
	}

	/**
	 * Local checks of the setup, without any request to MousePlayer.
	 *
	 * @param array $s Settings.
	 * @return array Rows: status, label, message.
	 */
	private function local_status( $s ) {
		$rows = array();
		$cmps = mouseplayer_wc_cmps();

		if ( '' === (string) $s['channel_id'] ) {
			$rows[] = array( 'error', __( 'Connection', 'mouseplayer-for-woocommerce' ), __( 'No Channel ID yet. Copy it from your MousePlayer project (Project > Code).', 'mouseplayer-for-woocommerce' ), 'connection' );
		} elseif ( empty( $s['enabled'] ) ) {
			$rows[] = array( 'warning', __( 'Connection', 'mouseplayer-for-woocommerce' ), __( 'Channel ID saved, tracking is switched off. No visitor data is sent to MousePlayer.', 'mouseplayer-for-woocommerce' ), 'connection' );
		} else {
			/* translators: 1: Channel ID, 2: host name. */
			$text   = sprintf( __( 'Tracking is on for channel %1$s via %2$s.', 'mouseplayer-for-woocommerce' ), $s['channel_id'], MousePlayer_WC_Connection::HOST );
			$rows[] = array( 'ok', __( 'Connection', 'mouseplayer-for-woocommerce' ), $text, 'connection' );
		}

		if ( 'cmp_block' === $s['consent_mode'] ) {
			if ( isset( $cmps[ $s['consent_cmp'] ] ) ) {
				/* translators: %s: name of the consent tool. */
				$text   = sprintf( __( 'The snippet is blocked until %s reports consent.', 'mouseplayer-for-woocommerce' ), $cmps[ $s['consent_cmp'] ]['name'] );
				$rows[] = array( 'ok', __( 'Consent', 'mouseplayer-for-woocommerce' ), $text, 'consent' );
			} else {
				$rows[] = array( 'warning', __( 'Consent', 'mouseplayer-for-woocommerce' ), __( 'No consent tool chosen. The snippet waits for a consent signal, but is not blocked.', 'mouseplayer-for-woocommerce' ), 'consent' );
			}
		} elseif ( 'wp_consent_api' === $s['consent_mode'] ) {
			if ( function_exists( 'wp_has_consent' ) && function_exists( 'wp_get_consent_type' ) && ! wp_get_consent_type() ) {
				$rows[] = array( 'warning', __( 'Consent', 'mouseplayer-for-woocommerce' ), __( 'The WP Consent API is active, but no consent plugin sets a consent type. Until one does, nothing is recorded.', 'mouseplayer-for-woocommerce' ), 'consent' );
			} elseif ( function_exists( 'wp_has_consent' ) ) {
				$rows[] = array( 'ok', __( 'Consent', 'mouseplayer-for-woocommerce' ), __( 'Recording follows the statistics category of the WP Consent API.', 'mouseplayer-for-woocommerce' ), 'consent' );
			} else {
				$rows[] = array( 'error', __( 'Consent', 'mouseplayer-for-woocommerce' ), __( 'The WP Consent API plugin is not active. Without it nothing is recorded. Install it or choose another consent option.', 'mouseplayer-for-woocommerce' ), 'consent' );
			}
		} else {
			$rows[] = array( 'info', __( 'Consent', 'mouseplayer-for-woocommerce' ), __( 'Automatic detection. Recording starts when a supported consent tool or your own banner reports consent.', 'mouseplayer-for-woocommerce' ), 'consent' );
		}

		if ( mouseplayer_wc_is_excluded_user( $s ) ) {
			$rows[] = array( 'info', __( 'Your visits', 'mouseplayer-for-woocommerce' ), __( 'Your role is excluded, so your own visits are not recorded. Test in a private window without logging in.', 'mouseplayer-for-woocommerce' ), 'own' );
		}

		if ( ! empty( $s['mask_checkout'] ) ) {
			$rows[] = array( 'ok', __( 'Privacy', 'mouseplayer-for-woocommerce' ), __( 'Checkout, order confirmation and account pages are masked.', 'mouseplayer-for-woocommerce' ), 'privacy' );
		} else {
			$rows[] = array( 'warning', __( 'Privacy', 'mouseplayer-for-woocommerce' ), __( 'Checkout and account pages are not masked. Names and addresses shown on these pages become part of the recording.', 'mouseplayer-for-woocommerce' ), 'privacy' );
		}

		return $rows;
	}

	/**
	 * One status line.
	 *
	 * @param string $status  ok, warning, error or info.
	 * @param string $label   Label.
	 * @param string $message Message.
	 */
	private function status_row( $status, $label, $message ) {
		self::status_line( $status, $label, $message );
	}

	/**
	 * One status line (static, for the AJAX check).
	 *
	 * @param string $status  ok, warning, error or info.
	 * @param string $label   Label.
	 * @param string $message Message.
	 */
	public static function status_line( $status, $label, $message ) {
		$icons  = array(
			'ok'      => 'dashicons-yes-alt',
			'warning' => 'dashicons-warning',
			'error'   => 'dashicons-dismiss',
			'info'    => 'dashicons-info',
		);
		$words  = array(
			'ok'      => __( 'OK', 'mouseplayer-for-woocommerce' ),
			'warning' => __( 'Warning', 'mouseplayer-for-woocommerce' ),
			'error'   => __( 'Problem', 'mouseplayer-for-woocommerce' ),
			'info'    => __( 'Note', 'mouseplayer-for-woocommerce' ),
		);
		$status = isset( $icons[ $status ] ) ? $status : 'info';
		echo '<li class="mouseplayer-wc-status-' . esc_attr( $status ) . '">';
		echo '<span class="dashicons ' . esc_attr( $icons[ $status ] ) . '" aria-hidden="true"></span>';
		echo '<span class="screen-reader-text">' . esc_html( $words[ $status ] ) . ': </span>';
		echo '<strong>' . esc_html( $label ) . '</strong> ' . esc_html( $message );
		echo '</li>';
	}

	/**
	 * Overall state for the page title, from the saved settings only.
	 *
	 * @param array $s Settings.
	 * @return array Level, dashicon, text.
	 */
	private function overall( $s ) {
		if ( '' === (string) $s['channel_id'] ) {
			return array( 'error', 'dismiss', __( 'No Channel ID', 'mouseplayer-for-woocommerce' ) );
		}
		if ( empty( $s['enabled'] ) ) {
			return array( 'off', 'controls-pause', __( 'Tracking off', 'mouseplayer-for-woocommerce' ) );
		}
		return array( 'ok', 'controls-play', __( 'Tracking on', 'mouseplayer-for-woocommerce' ) );
	}

	/**
	 * The settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = mouseplayer_wc_get_settings();
		$check   = get_transient( self::CHECK_KEY );
		$rows    = $this->local_status( $s );
		$overall = $this->overall( $s );
		$events  = 0;
		foreach ( array( 'ev_view_item_list', 'ev_select_item', 'ev_view_item', 'ev_add_to_cart', 'ev_begin_checkout', 'ev_purchase' ) as $ev ) {
			$events += empty( $s[ $ev ] ) ? 0 : 1;
		}
		$icons    = array(
			'mouseplayer_wc_connection' => 'admin-links',
			'mouseplayer_wc_consent'    => 'shield',
			'mouseplayer_wc_privacy'    => 'hidden',
			'mouseplayer_wc_events'     => 'chart-bar',
			'mouseplayer_wc_rules'      => 'calendar-alt',
			'mouseplayer_wc_orders'     => 'cart',
			'mouseplayer_wc_verify'     => 'yes-alt',
			'mouseplayer_wc_advanced'   => 'admin-tools',
		);
		$sections = isset( $GLOBALS['wp_settings_sections'][ self::PAGE_SLUG ] ) ? (array) $GLOBALS['wp_settings_sections'][ self::PAGE_SLUG ] : array();
		?>
		<div class="wrap mouseplayer-wc">
			<?php $this->hero( $s, $overall ); ?>

			<?php settings_errors(); ?>

			<nav class="mouseplayer-wc-nav" aria-label="<?php esc_attr_e( 'Sections of this page', 'mouseplayer-for-woocommerce' ); ?>">
				<a href="#mouseplayer-wc-status"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span><?php esc_html_e( 'Status', 'mouseplayer-for-woocommerce' ); ?></a>
				<a href="#mouseplayer-wc-presets"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><?php esc_html_e( 'Presets', 'mouseplayer-for-woocommerce' ); ?></a>
				<?php foreach ( $sections as $section ) : ?>
					<a href="#<?php echo esc_attr( str_replace( '_', '-', $section['id'] ) ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $icons[ $section['id'] ] ?? 'admin-generic' ); ?>" aria-hidden="true"></span><?php echo esc_html( $section['title'] ); ?></a>
				<?php endforeach; ?>
				<span class="mouseplayer-wc-search"><label class="screen-reader-text" for="mouseplayer-wc-search"><?php esc_html_e( 'Search settings', 'mouseplayer-for-woocommerce' ); ?></label><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" id="mouseplayer-wc-search" placeholder="<?php esc_attr_e( 'Search settings', 'mouseplayer-for-woocommerce' ); ?>" autocomplete="off" aria-describedby="mouseplayer-wc-search-result" aria-keyshortcuts="/" title="<?php esc_attr_e( 'Shortcut: /', 'mouseplayer-for-woocommerce' ); ?>" /><span id="mouseplayer-wc-search-result" class="screen-reader-text" aria-live="polite"></span></span>
			</nav>

			<?php $this->steps( $s ); ?>

			<div class="mouseplayer-wc-card" id="mouseplayer-wc-status">
				<h2><?php esc_html_e( 'Status', 'mouseplayer-for-woocommerce' ); ?></h2>
				<div class="mouseplayer-wc-tiles">
					<?php
					foreach ( $rows as $row ) {
						$row_key = isset( $row[3] ) ? $row[3] : '';
						if ( 'own' === $row_key ) {
							continue;
						}
						$status = $row[0];
						if ( 'connection' === $row_key ) {
							// The tile shows the worse of the saved setup and the last connection check.
							$status = self::worse_status( $status, $check );
						}
						self::tile( $status, $row[1], self::tile_word( $status ), 'connection' === $row_key ? 'connection' : '' );
					}
					/* translators: 1: number of funnel steps switched on, 2: number of funnel steps. */
					$events_value = sprintf( __( '%1$d of %2$d', 'mouseplayer-for-woocommerce' ), $events, 6 );
					self::tile( 6 === $events ? 'ok' : ( $events ? 'warning' : 'error' ), __( 'Shop events', 'mouseplayer-for-woocommerce' ), $events_value );
					?>
				</div>
				<ul class="mouseplayer-wc-status">
					<?php
					foreach ( $rows as $row ) {
						$this->status_row( $row[0], $row[1], $row[2] );
					}
					?>
				</ul>
				<div id="mouseplayer-wc-check-result" aria-live="polite"><?php self::check_result( $check ); ?></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mouseplayer-wc-check-form">
					<input type="hidden" name="action" value="mouseplayer_wc_check" />
					<?php self::nonce_field( 'mouseplayer_wc_check' ); ?>
					<?php submit_button( __( 'Check connection', 'mouseplayer-for-woocommerce' ), 'secondary', 'mouseplayer_wc_check_button', false, '' === (string) $s['channel_id'] ? array( 'disabled' => 'disabled' ) : array( 'data-busy' => __( 'Checking…', 'mouseplayer-for-woocommerce' ) ) ); ?>
					<?php if ( '' === (string) $s['channel_id'] ) : ?>
						<span class="mouseplayer-wc-field-check is-bad"><?php esc_html_e( 'Save a Channel ID first.', 'mouseplayer-for-woocommerce' ); ?></span>
					<?php endif; ?>
					<span class="description"><?php esc_html_e( 'Only on click: your server asks MousePlayer whether the tracking script is reachable and, with an API key, sends the key and the Channel ID to ask whether the project receives recordings. No visitor data is sent.', 'mouseplayer-for-woocommerce' ); ?></span>
				</form>
				<?php MousePlayer_WC_Replay::recordings_box( $s ); ?>
				<?php $this->flow( $s ); ?>
				<p class="mouseplayer-wc-privacy-hint">
					<?php
					printf(
						/* translators: %s: link to the privacy policy guide. */
						esc_html__( 'Suggested text for your privacy policy: %s.', 'mouseplayer-for-woocommerce' ),
						'<a href="' . esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ) . '">' . esc_html__( 'Settings > Privacy > Policy guide', 'mouseplayer-for-woocommerce' ) . '</a>'
					);
					?>
				</p>
			</div>

			<?php $this->presets( $s ); ?>

			<form method="post" action="options.php" class="mouseplayer-wc-form">
				<?php settings_fields( self::GROUP ); ?>
				<?php foreach ( $sections as $section ) : ?>
					<section class="mouseplayer-wc-card mouseplayer-wc-section" id="<?php echo esc_attr( str_replace( '_', '-', $section['id'] ) ); ?>">
						<h2><span class="dashicons dashicons-<?php echo esc_attr( $icons[ $section['id'] ] ?? 'admin-generic' ); ?>" aria-hidden="true"></span><?php echo esc_html( $section['title'] ); ?></h2>
						<?php
						if ( is_callable( $section['callback'] ) ) {
							call_user_func( $section['callback'], $section );
						}
						?>
						<table class="form-table" role="presentation">
							<?php do_settings_fields( self::PAGE_SLUG, $section['id'] ); ?>
						</table>
					</section>
				<?php endforeach; ?>
				<div class="mouseplayer-wc-savebar">
					<?php submit_button( null, 'primary', 'submit', false, array( 'aria-keyshortcuts' => 'Control+S Meta+S' ) ); ?>
					<span class="description mouseplayer-wc-savestate" aria-live="polite"><?php esc_html_e( 'Changes take effect on the shop pages after saving.', 'mouseplayer-for-woocommerce' ); ?></span>
				</div>
			</form>

			<?php $this->tools( $s ); ?>
		</div>
		<?php
	}

	/**
	 * Results of a stored connection check (also returned by the AJAX check).
	 *
	 * @param array|false|null $check Stored connection check.
	 */
	public static function check_result( $check ) {
		if ( ! is_array( $check ) || empty( $check['rows'] ) ) {
			return;
		}
		echo '<h3>';
		/* translators: %s: date and time of the check. */
		echo esc_html( sprintf( __( 'Connection check of %s', 'mouseplayer-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $check['time'] ) ) );
		/* translators: %s: time span such as "40 mins". */
		echo ' <span class="mouseplayer-wc-ago">' . esc_html( sprintf( __( '%s ago', 'mouseplayer-for-woocommerce' ), human_time_diff( (int) $check['time'] ) ) ) . '</span></h3>';
		echo '<ul class="mouseplayer-wc-status mouseplayer-wc-checked">';
		foreach ( (array) $check['rows'] as $row ) {
			if ( is_array( $row ) && isset( $row['status'], $row['label'], $row['message'] ) ) {
				self::status_line( (string) $row['status'], (string) $row['label'], (string) $row['message'] );
			}
		}
		echo '</ul>';
	}

	/**
	 * Page head: title, state, an animated replay of a short visit, and the setup score.
	 *
	 * @param array $s       Settings.
	 * @param array $overall Overall state.
	 */
	private function hero( $s, $overall ) {
		$score = MousePlayer_WC_Setup::score( $s );
		$level = MousePlayer_WC_Setup::score_level( $score );
		$dash  = round( 2 * M_PI * 52, 2 );
		echo '<div class="mouseplayer-wc-hero">';
		echo '<div class="mouseplayer-wc-hero-text">';
		echo '<div class="mouseplayer-wc-head"><h1>' . esc_html__( 'MousePlayer for WooCommerce', 'mouseplayer-for-woocommerce' ) . '</h1>';
		echo '<span class="mouseplayer-wc-pill mouseplayer-wc-pill-' . esc_attr( $overall[0] ) . '"><span class="dashicons dashicons-' . esc_attr( $overall[1] ) . '" aria-hidden="true"></span>' . esc_html( $overall[2] ) . '</span>';
		/* translators: %s: version number of the plugin. */
		echo '<span class="mouseplayer-wc-version" title="' . esc_attr( sprintf( __( 'Version %s', 'mouseplayer-for-woocommerce' ), MOUSEPLAYER_WC_VERSION ) ) . '"><span class="screen-reader-text">' . esc_html__( 'Version', 'mouseplayer-for-woocommerce' ) . ' </span>' . esc_html( MOUSEPLAYER_WC_VERSION ) . '</span></div>';
		echo '<p class="mouseplayer-wc-lead">' . esc_html__( 'Session replay, heatmaps and the ecommerce funnel for this shop. MousePlayer is an external service. When tracking is switched on, every shop page loads the MousePlayer script from mouseplayer.com – with the blocking consent option only after consent, otherwise with the page, which transmits the IP address and browser information of the visitor. Recordings and shop events are sent only after the visitor has consented.', 'mouseplayer-for-woocommerce' ) . ' ';
		echo wp_kses_post( mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/en/company/privacy-policy' ), __( 'Privacy policy', 'mouseplayer-for-woocommerce' ) ) ) . ' &middot; ';
		echo wp_kses_post( mouseplayer_wc_ext_link( mouseplayer_wc_site_url( '/en/company/terms-of-service' ), __( 'Terms of service', 'mouseplayer-for-woocommerce' ) ) ) . '</p>';
		echo '</div>';

		// A short visit replayed: a cursor moves over a product, clicks "add to cart" and goes to the checkout,
		// whose fields appear as asterisks. Pure CSS; still with reduced motion.
		echo '<div class="mouseplayer-wc-replay" aria-hidden="true"><div class="mouseplayer-wc-replay-bar"><i></i><i></i><i></i><span>shop.example</span></div>';
		echo '<div class="mouseplayer-wc-replay-page"><div class="mouseplayer-wc-replay-img"></div><div class="mouseplayer-wc-replay-lines"><b></b><b></b><em>49.90</em><span class="mouseplayer-wc-replay-btn"></span></div>';
		echo '<div class="mouseplayer-wc-replay-mask"><b>*****</b><b>********</b><b>****</b></div>';
		echo '<span class="mouseplayer-wc-replay-ripple"></span><span class="mouseplayer-wc-replay-cursor"></span></div>';
		echo '<div class="mouseplayer-wc-replay-timeline"><span></span></div></div>';

		echo '<div class="mouseplayer-wc-score mouseplayer-wc-score-' . esc_attr( $level[0] ) . '" style="' . esc_attr( '--mp-score:' . $score ) . '">';
		echo '<svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle class="mouseplayer-wc-score-track" cx="60" cy="60" r="52"/><circle class="mouseplayer-wc-score-bar" cx="60" cy="60" r="52" style="' . esc_attr( 'stroke-dasharray:' . $dash . ';stroke-dashoffset:' . round( $dash * ( 1 - $score / 100 ), 2 ) ) . '"/></svg>';
		/* translators: %d: setup score from 0 to 100. */
		echo '<span class="mouseplayer-wc-score-num"><strong data-count="' . esc_attr( (string) $score ) . '">' . esc_html( (string) $score ) . '</strong><span class="screen-reader-text">' . esc_html( sprintf( __( 'Setup score %d of 100', 'mouseplayer-for-woocommerce' ), $score ) ) . '</span></span>';
		echo '<span class="mouseplayer-wc-score-word">' . esc_html( $level[1] ) . '</span>';
		$missing = array();
		foreach ( MousePlayer_WC_Setup::checks( $s ) as $item ) {
			if ( $item['points'] < $item['max'] ) {
				$missing[] = $item['hint'];
			}
		}
		if ( $missing ) {
			echo '<span class="mouseplayer-wc-score-tip">' . esc_html( $missing[0] ) . '</span>';
		}
		echo '</div></div>';
		echo '<hr class="wp-header-end">';
	}

	/**
	 * The four setup steps.
	 *
	 * @param array $s Settings.
	 */
	private function steps( $s ) {
		$steps = MousePlayer_WC_Setup::steps( $s );
		$done  = 0;
		foreach ( $steps as $step ) {
			$done += $step['done'] ? 1 : 0;
		}
		if ( count( $steps ) === $done ) {
			return;
		}
		echo '<div class="mouseplayer-wc-card mouseplayer-wc-steps-card">';
		/* translators: 1: number of finished setup steps, 2: number of setup steps. */
		echo '<h2><span class="dashicons dashicons-flag" aria-hidden="true"></span>' . esc_html( sprintf( __( 'Setup: %1$d of %2$d steps done', 'mouseplayer-for-woocommerce' ), $done, count( $steps ) ) ) . '</h2>';
		echo '<span class="mouseplayer-wc-meter mouseplayer-wc-steps-meter" aria-hidden="true"><span class="mouseplayer-wc-meter-fill" style="' . esc_attr( 'width:' . round( $done / count( $steps ) * 100 ) . '%' ) . '"></span></span>';
		echo '<ol class="mouseplayer-wc-steps">';
		$current = false;
		foreach ( $steps as $i => $step ) {
			$state = $step['done'] ? 'done' : ( $current ? 'todo' : 'now' );
			if ( 'now' === $state ) {
				$current = true;
			}
			echo '<li class="is-' . esc_attr( $state ) . '"><a href="#' . esc_attr( $step['anchor'] ) . '"' . ( 'now' === $state ? ' aria-current="step"' : '' ) . '><span class="mouseplayer-wc-step-num">' . ( $step['done'] ? '<span class="dashicons dashicons-yes" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Done:', 'mouseplayer-for-woocommerce' ) . '</span>' : esc_html( (string) ( $i + 1 ) ) ) . '</span>';
			echo '<span class="mouseplayer-wc-step-body"><strong>' . esc_html( $step['title'] ) . '</strong><span>' . esc_html( $step['text'] ) . '</span></span></a></li>';
		}
		echo '</ol></div>';
	}

	/**
	 * Where data goes: the shop, the browser of the visitor and MousePlayer, with the flows of the current
	 * settings. admin.js follows the form.
	 *
	 * @param array $s Settings.
	 */
	private function flow( $s ) {
		$on     = ! empty( $s['enabled'] ) && '' !== (string) $s['channel_id'];
		$block  = 'cmp_block' === $s['consent_mode'];
		$events = MousePlayer_WC_Setup::funnel_count( $s ) > 0 || ! empty( $s['ev_view_cart'] ) || ! empty( $s['ev_remove_from_cart'] );
		$cls    = 'mouseplayer-wc-flow' . ( $on ? ' is-on' : '' ) . ( $block ? ' is-blocking' : '' ) . ( $events ? ' has-events' : '' ) . ( ! empty( $s['send_context'] ) ? ' has-context' : '' );
		$nodes  = array(
			'shop'    => array( 'store', __( 'Your shop', 'mouseplayer-for-woocommerce' ) ),
			'browser' => array( 'desktop', __( 'Browser of the visitor', 'mouseplayer-for-woocommerce' ) ),
			'mp'      => array( 'video-alt3', 'mouseplayer.com' ),
		);
		echo '<div class="' . esc_attr( $cls ) . '" id="mouseplayer-wc-flow"><h3>' . esc_html__( 'Where data goes', 'mouseplayer-for-woocommerce' ) . '</h3>';
		echo '<div class="mouseplayer-wc-flow-grid">';
		foreach ( $nodes as $id => $node ) {
			echo '<div class="mouseplayer-wc-flow-node mouseplayer-wc-flow-' . esc_attr( $id ) . '"><span class="dashicons dashicons-' . esc_attr( $node[0] ) . '" aria-hidden="true"></span>' . esc_html( $node[1] ) . '</div>';
			if ( 'mp' !== $id ) {
				echo '<div class="mouseplayer-wc-flow-link mouseplayer-wc-flow-link-' . esc_attr( $id ) . '" aria-hidden="true"><span></span></div>';
			}
		}
		echo '</div><ul class="mouseplayer-wc-flow-list">';
		$flows = array(
			'events' => __( 'Shop → browser: shop events and page context, handed to MousePlayer only after consent', 'mouseplayer-for-woocommerce' ),
			'script' => $block ? __( 'Browser → mouseplayer.com: the script loads after consent (IP address, browser information)', 'mouseplayer-for-woocommerce' ) : __( 'Browser → mouseplayer.com: the script loads with the page (IP address, browser information)', 'mouseplayer-for-woocommerce' ),
			'record' => __( 'Browser → mouseplayer.com: the recording, masked areas as asterisks, after consent', 'mouseplayer-for-woocommerce' ),
			'check'  => __( 'Shop server → mouseplayer.com: only when you click Check connection', 'mouseplayer-for-woocommerce' ),
		);
		foreach ( $flows as $key => $text ) {
			echo '<li class="mouseplayer-wc-flow-' . esc_attr( $key ) . '"><span class="mouseplayer-wc-flow-dot" aria-hidden="true"></span>' . esc_html( $text ) . '<span class="mouseplayer-wc-flow-off">' . esc_html__( '(not active)', 'mouseplayer-for-woocommerce' ) . '</span></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Tools: copy the setup summary, export, import and reset the settings.
	 *
	 * @param array $s Settings.
	 */
	private function tools( $s ) {
		$post = admin_url( 'admin-post.php' );
		echo '<div class="mouseplayer-wc-card mouseplayer-wc-tools" id="mouseplayer-wc-tools"><h2><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>' . esc_html__( 'Tools', 'mouseplayer-for-woocommerce' ) . '</h2>';
		echo '<div class="mouseplayer-wc-tool-grid">';

		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'Setup summary', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'For a support request: versions and settings, without the API key and without visitor data.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<textarea class="large-text code mouseplayer-wc-summary" id="mouseplayer-wc-summary" rows="5" readonly>' . esc_textarea( MousePlayer_WC_Setup::summary( $s ) ) . '</textarea>';
		echo '<button type="button" class="button mouseplayer-wc-copy" data-copy="mouseplayer-wc-summary"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' . esc_html__( 'Copy', 'mouseplayer-for-woocommerce' ) . '</button></div>';

		// Change log and undo.
		$log   = MousePlayer_WC_History::entries();
		$users = array();
		echo '<div class="mouseplayer-wc-tool mouseplayer-wc-tool-wide"><h3>' . esc_html__( 'Change log', 'mouseplayer-for-woocommerce' ) . '</h3>';
		if ( ! $log ) {
			echo '<p class="mouseplayer-wc-empty"><span class="dashicons dashicons-backup" aria-hidden="true"></span>' . esc_html__( 'No changes saved yet. From now on every save is listed here with time, user and the changed settings.', 'mouseplayer-for-woocommerce' ) . '</p>';
		} else {
			echo '<ol class="mouseplayer-wc-log">';
			$after  = $s;
			$labels = self::key_labels();
			foreach ( array_slice( $log, 0, 10 ) as $entry ) {
				$uid = isset( $entry['user'] ) ? (int) $entry['user'] : 0;
				if ( ! isset( $users[ $uid ] ) ) {
					$user          = $uid ? get_userdata( $uid ) : false;
					$users[ $uid ] = $user ? $user->display_name : ( ! empty( $entry['cli'] ) ? 'WP-CLI' : __( 'System', 'mouseplayer-for-woocommerce' ) );
				}
				$keys   = isset( $entry['keys'] ) ? (array) $entry['keys'] : array();
				$before = isset( $entry['before'] ) && is_array( $entry['before'] ) ? $entry['before'] : array();
				$stamp  = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] );
				/* translators: %s: time span such as "40 mins". */
				echo '<li><time datetime="' . esc_attr( gmdate( 'c', (int) $entry['time'] ) ) . '" title="' . esc_attr( (string) $stamp ) . '">' . esc_html( sprintf( __( '%s ago', 'mouseplayer-for-woocommerce' ), human_time_diff( (int) $entry['time'] ) ) ) . '</time> <strong>' . esc_html( $users[ $uid ] ) . '</strong> ';
				echo '<details class="mouseplayer-wc-log-details"><summary>' . esc_html( self::labels_of( $keys ) ) . '</summary><ul>';
				foreach ( $keys as $key ) {
					if ( ! is_string( $key ) || ! array_key_exists( $key, $before ) ) {
						continue;
					}
					$new = array_key_exists( $key, $after ) ? $after[ $key ] : '';
					echo '<li><span class="mouseplayer-wc-log-key">' . esc_html( isset( $labels[ $key ] ) ? $labels[ $key ] : $key ) . '</span> <del>' . esc_html( self::value_text( $before[ $key ], $key ) ) . '</del> <span aria-hidden="true">&rarr;</span><span class="screen-reader-text">' . esc_html__( 'changed to', 'mouseplayer-for-woocommerce' ) . '</span> <ins>' . esc_html( self::value_text( $new, $key ) ) . '</ins></li>';
				}
				echo '</ul></details></li>';
				// The settings before this save are the settings after the next older one.
				$after = $before ? $before : $after;
			}
			echo '</ol>';
			echo '<form method="post" action="' . esc_url( $post ) . '" data-confirm="' . esc_attr__( 'Restore the settings from before the last save?', 'mouseplayer-for-woocommerce' ) . '" data-confirm-button="' . esc_attr__( 'Undo', 'mouseplayer-for-woocommerce' ) . '"><input type="hidden" name="action" value="mouseplayer_wc_undo" />';
			self::nonce_field( 'mouseplayer_wc_undo' );
			echo '<button type="submit" class="button"><span class="dashicons dashicons-undo" aria-hidden="true"></span>' . esc_html__( 'Undo the last save', 'mouseplayer-for-woocommerce' ) . '</button></form>';
		}
		echo '</div>';

		echo '<div class="mouseplayer-wc-tool mouseplayer-wc-tool-wide"><h3>' . esc_html__( 'Record of processing', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'A draft for your privacy documentation (Art. 30 GDPR) that follows the current settings. Not legal advice.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<textarea class="large-text code" id="mouseplayer-wc-record" rows="8" readonly>' . esc_textarea( MousePlayer_WC_History::record_of_processing( $s ) ) . '</textarea>';
		echo '<button type="button" class="button mouseplayer-wc-copy" data-copy="mouseplayer-wc-record"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' . esc_html__( 'Copy', 'mouseplayer-for-woocommerce' ) . '</button> ';
		echo '<button type="button" class="button mouseplayer-wc-download" data-copy="mouseplayer-wc-record" data-file="mouseplayer-record-of-processing.txt"><span class="dashicons dashicons-download" aria-hidden="true"></span>' . esc_html__( 'Download as text', 'mouseplayer-for-woocommerce' ) . '</button></div>';

		$tracker = MousePlayer_WC_Tracker::instance();
		$snippet = sprintf(
			/* translators: 1: address of the loader script, 2: inline configuration, 3: address of mp.js. */
			__( "Script (async): %1\$s\nInline before it: %2\$s\nAdded by the loader after its checks: %3\$s", 'mouseplayer-for-woocommerce' ),
			MOUSEPLAYER_WC_URL . 'assets/loader.js?ver=' . MOUSEPLAYER_WC_VERSION,
			$tracker ? $tracker->config_js( $s, true ) : '',
			MousePlayer_WC_Connection::script_url()
		);
		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'Snippet preview', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'What the plugin adds to the pages of the shop (for a visitor who is not logged in). The Channel ID is public by design.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<textarea class="large-text code" id="mouseplayer-wc-snippet" rows="5" readonly>' . esc_textarea( $snippet ) . '</textarea>';
		echo '<button type="button" class="button mouseplayer-wc-copy" data-copy="mouseplayer-wc-snippet"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' . esc_html__( 'Copy', 'mouseplayer-for-woocommerce' ) . '</button></div>';

		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'Content Security Policy', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'If your site sends a Content Security Policy, add these sources. The scripts of the plugin come from your own domain.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<textarea class="large-text code" id="mouseplayer-wc-csp" rows="3" readonly>' . esc_textarea( "script-src https://www.mouseplayer.com;\nconnect-src https://www.mouseplayer.com wss://www.mouseplayer.com;" ) . '</textarea>';
		echo '<button type="button" class="button mouseplayer-wc-copy" data-copy="mouseplayer-wc-csp"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' . esc_html__( 'Copy', 'mouseplayer-for-woocommerce' ) . '</button></div>';

		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'WP-CLI commands', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'The settings that differ from the defaults as commands, for example for a staging copy. Without the API key.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<textarea class="large-text code" id="mouseplayer-wc-cli" rows="5" readonly>' . esc_textarea( MousePlayer_WC_History::cli_commands( $s ) ) . '</textarea>';
		echo '<button type="button" class="button mouseplayer-wc-copy" data-copy="mouseplayer-wc-cli"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' . esc_html__( 'Copy', 'mouseplayer-for-woocommerce' ) . '</button></div>';

		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'Export', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'Downloads the settings as a JSON file, for example to use them in another shop. The API key is not included.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'action', 'mouseplayer_wc_export', $post ), 'mouseplayer_wc_export' ) ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span>' . esc_html__( 'Export settings', 'mouseplayer-for-woocommerce' ) . '</a></div>';

		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'Import', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'Paste an exported JSON file. Settings that are not in it keep their current value; the API key stays as it is.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $post ) . '" class="mouseplayer-wc-import" data-confirm="' . esc_attr__( 'Replace the current settings with the pasted ones?', 'mouseplayer-for-woocommerce' ) . '" data-confirm-button="' . esc_attr__( 'Import', 'mouseplayer-for-woocommerce' ) . '">';
		echo '<input type="hidden" name="action" value="mouseplayer_wc_import" />';
		self::nonce_field( 'mouseplayer_wc_import' );
		echo '<label class="screen-reader-text" for="mouseplayer-wc-import-json">' . esc_html__( 'Exported settings (JSON)', 'mouseplayer-for-woocommerce' ) . '</label>';
		echo '<textarea class="large-text code" id="mouseplayer-wc-import-json" name="mouseplayer_wc_json" rows="3" spellcheck="false" placeholder="{ &quot;plugin&quot;: &quot;mouseplayer-for-woocommerce&quot;, … }" required></textarea>';
		// Read in this browser only: admin.js puts the content of the file into the field above.
		echo '<p class="mouseplayer-wc-import-file" hidden><label for="mouseplayer-wc-import-file">' . esc_html__( 'Or read an exported file:', 'mouseplayer-for-woocommerce' ) . '</label> <input type="file" id="mouseplayer-wc-import-file" accept=".json,application/json" /></p>';
		echo '<button type="submit" class="button"><span class="dashicons dashicons-upload" aria-hidden="true"></span>' . esc_html__( 'Import settings', 'mouseplayer-for-woocommerce' ) . '</button></form></div>';

		echo '<div class="mouseplayer-wc-tool"><h3>' . esc_html__( 'Reset', 'mouseplayer-for-woocommerce' ) . '</h3><p>' . esc_html__( 'Back to the defaults: tracking off, Channel ID, API key and the last connection check removed.', 'mouseplayer-for-woocommerce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $post ) . '" class="mouseplayer-wc-reset" data-confirm="' . esc_attr__( 'Reset all settings of MousePlayer for WooCommerce? Tracking stops until you set it up again.', 'mouseplayer-for-woocommerce' ) . '" data-confirm-button="' . esc_attr__( 'Reset', 'mouseplayer-for-woocommerce' ) . '" data-danger="1">';
		echo '<input type="hidden" name="action" value="mouseplayer_wc_reset" />';
		self::nonce_field( 'mouseplayer_wc_reset' );
		echo '<button type="submit" class="button mouseplayer-wc-danger"><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>' . esc_html__( 'Reset settings', 'mouseplayer-for-woocommerce' ) . '</button></form></div>';

		echo '</div></div>';
	}

	/**
	 * Consent plugins active on this site, with the matching consent option.
	 *
	 * @param array $s Settings.
	 */
	private function detected_cmps( $s ) {
		$found = self::cmps_found();
		if ( ! $found ) {
			return;
		}
		echo '<div class="mouseplayer-wc-detected"><span class="dashicons dashicons-search" aria-hidden="true"></span><div>';
		foreach ( $found as $item ) {
			$mode = 'cmp_block' === $item[1] ? __( 'blocking until consent', 'mouseplayer-for-woocommerce' ) : __( 'WP Consent API', 'mouseplayer-for-woocommerce' );
			$same = $s['consent_mode'] === $item[1] && ( '' === $item[2] || $s['consent_cmp'] === $item[2] );
			/* translators: 1: name of a consent plugin, 2: recommended consent option. */
			echo '<p>' . esc_html( sprintf( __( 'Found on this site: %1$s. Recommended: %2$s.', 'mouseplayer-for-woocommerce' ), $item[0], $mode ) ) . ' ';
			if ( $same ) {
				echo '<span class="mouseplayer-wc-field-check is-good">' . esc_html__( 'In use.', 'mouseplayer-for-woocommerce' ) . '</span>';
			} else {
				echo '<button type="button" class="button button-small mouseplayer-wc-use-cmp" data-mode="' . esc_attr( $item[1] ) . '" data-cmp="' . esc_attr( $item[2] ) . '">' . esc_html__( 'Use this setting', 'mouseplayer-for-woocommerce' ) . '</button>';
			}
			echo '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Consent plugins active on this site.
	 *
	 * @return array List of array( name, recommended consent mode, consent tool key ).
	 */
	public static function cmps_found() {
		$found = array();
		if ( defined( 'BORLABS_COOKIE_VERSION' ) || class_exists( 'BorlabsCookie\\Cookie\\Frontend\\Init' ) ) {
			$found[] = array( 'Borlabs Cookie', 'cmp_block', 'borlabs' );
		}
		if ( defined( 'cmplz_version' ) || class_exists( 'COMPLIANZ' ) ) {
			$found[] = array( 'Complianz', 'cmp_block', 'complianz' );
		}
		if ( defined( 'CYBOT_COOKIEBOT_VERSION' ) || class_exists( 'Cybot\\Cookiebot\\Lib\\Cookiebot_WP' ) ) {
			$found[] = array( 'Cookiebot', 'cmp_block', 'cookiebot' );
		}
		// CookieYes: CLI_VERSION alone is too generic a name, so the class of the old plugin is checked as well.
		if ( ( defined( 'CLI_VERSION' ) && class_exists( 'Cookie_Law_Info' ) ) || defined( 'CKY_APP_VERSION' ) ) {
			$found[] = array( 'CookieYes', 'wp_consent_api', '' );
		}
		if ( defined( 'RCB_VERSION' ) ) {
			$found[] = array( 'Real Cookie Banner', 'wp_consent_api', '' );
		}
		return $found;
	}

	/**
	 * Short names of the settings, for the change log, the presets and the save bar.
	 *
	 * @return array Key => label.
	 */
	public static function key_labels() {
		$labels = array(
			'enabled'              => __( 'Tracking', 'mouseplayer-for-woocommerce' ),
			'channel_id'           => __( 'Channel ID', 'mouseplayer-for-woocommerce' ),
			'consent_mode'         => __( 'How consent is given', 'mouseplayer-for-woocommerce' ),
			'consent_cmp'          => __( 'Consent tool', 'mouseplayer-for-woocommerce' ),
			'exclude_roles'        => __( 'Do not record', 'mouseplayer-for-woocommerce' ),
			'mask_checkout'        => __( 'Mask checkout and account', 'mouseplayer-for-woocommerce' ),
			'mask_cart'            => __( 'Mask the cart', 'mouseplayer-for-woocommerce' ),
			'ignore_typing'        => __( 'Typing in shop forms', 'mouseplayer-for-woocommerce' ),
			'identify_customers'   => __( 'Customer pseudonym', 'mouseplayer-for-woocommerce' ),
			'ev_view_item_list'    => 'view_item_list',
			'ev_select_item'       => 'select_item',
			'ev_view_item'         => 'view_item',
			'ev_add_to_cart'       => 'add_to_cart',
			'ev_begin_checkout'    => 'begin_checkout',
			'ev_purchase'          => 'purchase',
			'ev_view_cart'         => 'view_cart',
			'ev_remove_from_cart'  => 'remove_from_cart',
			'purchase_statuses'    => __( 'Counts as a purchase', 'mouseplayer-for-woocommerce' ),
			'send_value'           => __( 'Prices', 'mouseplayer-for-woocommerce' ),
			'send_context'         => __( 'Page context', 'mouseplayer-for-woocommerce' ),
			'mark_roles'           => __( 'Shop elements', 'mouseplayer-for-woocommerce' ),
			'console_log'          => __( 'Browser console', 'mouseplayer-for-woocommerce' ),
			'exclude_paths'        => __( 'Excluded paths', 'mouseplayer-for-woocommerce' ),
			'verify_token'         => __( 'Verification token', 'mouseplayer-for-woocommerce' ),
			'link_orders'          => __( 'Link orders', 'mouseplayer-for-woocommerce' ),
			'link_retention'       => __( 'Link retention', 'mouseplayer-for-woocommerce' ),
			'ev_shipping_payment'  => __( 'Shipping and payment', 'mouseplayer-for-woocommerce' ),
			'ev_checkout_error'    => 'checkout_error',
			'ev_coupon'            => __( 'Coupon events', 'mouseplayer-for-woocommerce' ),
			'send_coupon_code'     => __( 'Coupon codes', 'mouseplayer-for-woocommerce' ),
			'ev_search'            => 'search',
			'send_search_term'     => __( 'Search terms', 'mouseplayer-for-woocommerce' ),
			'ev_filter'            => 'filter_products',
			'send_customer_type'   => __( 'Customer type', 'mouseplayer-for-woocommerce' ),
			'checkout_steps'       => __( 'Checkout steps', 'mouseplayer-for-woocommerce' ),
			'skip_bots'            => __( 'Skip bots', 'mouseplayer-for-woocommerce' ),
			'respect_gpc'          => 'Global Privacy Control',
			'respect_dnt'          => 'Do Not Track',
			'production_only'      => __( 'Only production', 'mouseplayer-for-woocommerce' ),
			'record_until'         => __( 'Record until', 'mouseplayer-for-woocommerce' ),
			'exclude_post_types'   => __( 'Content types', 'mouseplayer-for-woocommerce' ),
			'exclude_product_cats' => __( 'Product categories', 'mouseplayer-for-woocommerce' ),
			'mask_reviews'         => __( 'Reviewer names', 'mouseplayer-for-woocommerce' ),
			'ignore_search_typing' => __( 'Typing in search', 'mouseplayer-for-woocommerce' ),
			'mask_selectors'       => __( 'Masked selectors', 'mouseplayer-for-woocommerce' ),
			'daily_check'          => __( 'Daily check', 'mouseplayer-for-woocommerce' ),
		);
		// Event switches carry the technical event name; say that it is an event, so "search" is not read as the settings search.
		foreach ( $labels as $key => $label ) {
			if ( 0 === strpos( $key, 'ev_' ) && preg_match( '/^[a-z_]+$/', $label ) ) {
				/* translators: %s: technical name of a shop event, for example view_cart. */
				$labels[ $key ] = sprintf( __( 'Event %s', 'mouseplayer-for-woocommerce' ), $label );
			}
		}
		return $labels;
	}

	/**
	 * Nonce field of a form of this page. Like wp_nonce_field(), but without id="_wpnonce", because the page has
	 * several forms and an ID may appear only once. The handlers redirect to a fixed address, so no referer field.
	 *
	 * @param string $action Nonce action.
	 */
	public static function nonce_field( $action ) {
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
	}

	/**
	 * A setting value as short text for the change log.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Setting key.
	 * @return string
	 */
	public static function value_text( $value, $key = '' ) {
		if ( 'link_retention' === $key ) {
			/* translators: %s: number of days. */
			return sprintf( _n( '%s day', '%s days', (int) $value, 'mouseplayer-for-woocommerce' ), number_format_i18n( (int) $value ) );
		}
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
			return '' === $value ? __( 'none', 'mouseplayer-for-woocommerce' ) : self::shorten( $value );
		}
		if ( is_int( $value ) || is_bool( $value ) || '0' === $value || '1' === $value ) {
			return (int) $value ? __( 'on', 'mouseplayer-for-woocommerce' ) : __( 'off', 'mouseplayer-for-woocommerce' );
		}
		$value = str_replace( array( "\r\n", "\n" ), ', ', (string) $value );
		return '' === $value ? __( 'empty', 'mouseplayer-for-woocommerce' ) : self::shorten( $value );
	}

	/**
	 * Cut a text after 60 characters (multibyte safe).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function shorten( $text ) {
		return mb_strlen( $text ) > 60 ? mb_substr( $text, 0, 59 ) . '…' : $text;
	}

	/**
	 * Texts of the search result for 0 to 80 hits, so that admin.js uses the plural forms of every language.
	 *
	 * @return string[]
	 */
	public static function found_texts() {
		$out = array();
		for ( $n = 0; $n <= 80; $n++ ) {
			/* translators: %s: number of settings rows that match the search. */
			$out[] = sprintf( _n( '%s setting found', '%s settings found', $n, 'mouseplayer-for-woocommerce' ), number_format_i18n( $n ) );
		}
		return $out;
	}

	/**
	 * A text value of the submitted form, or '' (arrays and other types are ignored).
	 *
	 * @param array  $input Submitted values.
	 * @param string $key   Key.
	 * @return string Raw, unslashed by the Settings API; sanitized by the caller.
	 */
	private static function input_text( $input, $key ) {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
	}

	/**
	 * Names of settings keys, joined.
	 *
	 * @param string[] $keys Setting keys.
	 * @return string
	 */
	public static function labels_of( $keys ) {
		$labels = self::key_labels();
		$out    = array();
		foreach ( (array) $keys as $key ) {
			$out[] = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
		}
		return implode( ', ', $out );
	}

	/**
	 * Presets card.
	 *
	 * @param array $s Settings.
	 */
	private function presets( $s ) {
		$post = admin_url( 'admin-post.php' );
		echo '<div class="mouseplayer-wc-card mouseplayer-wc-presets" id="mouseplayer-wc-presets"><h2><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>' . esc_html__( 'Presets', 'mouseplayer-for-woocommerce' ) . '</h2>';
		echo '<p class="mouseplayer-wc-intro">' . esc_html__( 'Start from a tested combination. A preset changes masking, events and data, never consent, Channel ID, roles or paths. The last save can be undone under Tools.', 'mouseplayer-for-woocommerce' ) . '</p><div class="mouseplayer-wc-preset-grid">';
		foreach ( MousePlayer_WC_History::presets() as $key => $preset ) {
			$changes = MousePlayer_WC_History::preset_changes( $key, $s );
			echo '<form method="post" action="' . esc_url( $post ) . '" class="mouseplayer-wc-preset' . ( $changes ? '' : ' is-current' ) . '"';
			if ( $changes ) {
				$question = sprintf(
					/* translators: 1: preset name, 2: list of settings. */
					__( 'Apply "%1$s"? It changes: %2$s.', 'mouseplayer-for-woocommerce' ),
					$preset['title'],
					self::labels_of( $changes )
				);
				echo ' data-confirm="' . esc_attr( $question ) . '" data-confirm-button="' . esc_attr__( 'Apply', 'mouseplayer-for-woocommerce' ) . '"';
			}
			echo '><input type="hidden" name="action" value="mouseplayer_wc_preset" /><input type="hidden" name="preset" value="' . esc_attr( $key ) . '" />';
			self::nonce_field( 'mouseplayer_wc_preset' );
			echo '<span class="dashicons dashicons-' . esc_attr( $preset['icon'] ) . '" aria-hidden="true"></span><h3>' . esc_html( $preset['title'] ) . '</h3><p>' . esc_html( $preset['text'] ) . '</p>';
			if ( $changes ) {
				/* translators: %d: number of settings. */
				echo '<p class="mouseplayer-wc-preset-diff">' . esc_html( sprintf( _n( 'Changes %d setting', 'Changes %d settings', count( $changes ), 'mouseplayer-for-woocommerce' ), count( $changes ) ) ) . '</p>';
				echo '<button type="submit" class="button">' . esc_html__( 'Apply', 'mouseplayer-for-woocommerce' ) . '</button>';
			} else {
				echo '<p class="mouseplayer-wc-preset-diff is-current"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__( 'Matches your settings', 'mouseplayer-for-woocommerce' ) . '</p>';
			}
			echo '</form>';
		}
		echo '</div></div>';
	}

	/**
	 * One tile of the status overview.
	 *
	 * @param string $status ok, warning, error or info.
	 * @param string $label  Label.
	 * @param string $value  Short value.
	 * @param string $key    Optional key for admin.js.
	 */
	public static function tile( $status, $label, $value, $key = '' ) {
		$icons  = array(
			'ok'      => 'yes-alt',
			'warning' => 'warning',
			'error'   => 'dismiss',
			'info'    => 'info',
		);
		$status = isset( $icons[ $status ] ) ? $status : 'info';
		echo '<div class="mouseplayer-wc-tile mouseplayer-wc-tile-' . esc_attr( $status ) . '"' . ( '' !== $key ? ' data-tile="' . esc_attr( $key ) . '"' : '' ) . '><span class="dashicons dashicons-' . esc_attr( $icons[ $status ] ) . '" aria-hidden="true"></span>';
		echo '<span class="mouseplayer-wc-tile-label">' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong></div>';
	}

	/**
	 * The worse of a status and the results of the last connection check.
	 * Saving the settings deletes the check, so a stored check always
	 * belongs to the current setup.
	 *
	 * @param string      $status ok, warning, error or info.
	 * @param array|false $check  Stored connection check.
	 * @return string
	 */
	public static function worse_status( $status, $check ) {
		$rank = array(
			'info'    => 0,
			'ok'      => 0,
			'warning' => 1,
			'error'   => 2,
		);
		if ( ! is_array( $check ) || empty( $check['rows'] ) ) {
			return $status;
		}
		foreach ( (array) $check['rows'] as $row ) {
			$found = is_array( $row ) && isset( $row['status'] ) ? (string) $row['status'] : '';
			if ( isset( $rank[ $found ], $rank[ $status ] ) && $rank[ $found ] > $rank[ $status ] ) {
				$status = $found;
			}
		}
		return $status;
	}

	/**
	 * Short word for a status.
	 *
	 * @param string $status ok, warning, error or info.
	 * @return string
	 */
	public static function tile_word( $status ) {
		$words = array(
			'ok'      => __( 'OK', 'mouseplayer-for-woocommerce' ),
			'warning' => __( 'Check', 'mouseplayer-for-woocommerce' ),
			'error'   => __( 'Problem', 'mouseplayer-for-woocommerce' ),
			'info'    => __( 'Note', 'mouseplayer-for-woocommerce' ),
		);
		return isset( $words[ $status ] ) ? $words[ $status ] : $words['info'];
	}
}
