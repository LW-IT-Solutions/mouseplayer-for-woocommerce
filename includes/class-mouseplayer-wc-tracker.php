<?php
/**
 * Front end: tracking snippet, consent bridge, masking and ecommerce events.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the MousePlayer snippet and hands WooCommerce events to it.
 */
class MousePlayer_WC_Tracker {

	/**
	 * WooCommerce session key for add_to_cart events waiting for the next page view.
	 */
	const SESSION_KEY = 'mouseplayer_wc_pending';

	/**
	 * Order meta key that marks a reported purchase.
	 */
	const ORDER_META = '_mouseplayer_wc_reported';

	/**
	 * Events for this page view.
	 *
	 * @var array
	 */
	private $events = array();

	/**
	 * Page context for MousePlayer.setContext().
	 *
	 * @var array
	 */
	private $context = array();

	/**
	 * Attributes of the blocked snippet, when a consent tool has to release it (see enqueue()).
	 *
	 * @var array|null
	 */
	private $blocked_snippet = null;

	/**
	 * The instance that collects the events of this request (for mouseplayer_wc_track_event()).
	 *
	 * @var MousePlayer_WC_Tracker|null
	 */
	private static $instance = null;

	/**
	 * The instance that collects the events of this request.
	 *
	 * @return MousePlayer_WC_Tracker|null
	 */
	public static function instance() {
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function __construct() {
		self::$instance = $this;
		add_action( 'wp_head', array( $this, 'print_head' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp', array( $this, 'collect_page_events' ) );
		add_action( 'woocommerce_thankyou', array( $this, 'on_thankyou' ), 20 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'on_add_to_cart' ), 20, 4 );
		add_action( 'woocommerce_remove_cart_item', array( $this, 'on_remove_from_cart' ), 20, 2 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'cart_fragments' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'cart_fragments' ) );
		add_action( 'woocommerce_applied_coupon', array( $this, 'on_coupon_applied' ) );
		add_action( 'woocommerce_removed_coupon', array( $this, 'on_coupon_removed' ) );
		add_action( 'wp_footer', array( $this, 'hand_over' ), 5 );
		add_filter( 'do_shortcode_tag', array( $this, 'mask_shortcode' ), 10, 2 );
		add_filter( 'render_block', array( $this, 'mask_block' ), 10, 2 );
		add_filter( 'woocommerce_form_field_args', array( $this, 'ignore_field' ) );
		add_shortcode( 'mouseplayer_privacy_link', array( $this, 'privacy_link_shortcode' ) );
		add_shortcode( 'mouseplayer_masked', array( $this, 'masked_shortcode' ) );
		add_shortcode( 'mouseplayer_opt_out', array( __CLASS__, 'opt_out' ) );
	}

	/**
	 * Events of this page view so far (for the shop inspector).
	 *
	 * @return array
	 */
	public function events() {
		return $this->events;
	}

	/**
	 * Page context of this page view (for the shop inspector).
	 *
	 * @return array
	 */
	public function context() {
		return $this->context;
	}

	/**
	 * Are events collected in this request: tracking is active, or an administrator inspects the page?
	 *
	 * @return bool
	 */
	private function collecting() {
		return mouseplayer_wc_is_active() || MousePlayer_WC_Inspector::is_on();
	}

	/**
	 * Add an event of a theme or another plugin to this page view (see mouseplayer_wc_track_event()).
	 *
	 * @param string $name   Event name: a-z, 0-9 and _, up to 40 characters.
	 * @param array  $params Flat parameters: text, numbers, true/false.
	 * @return bool Whether the event was added.
	 */
	public function track_custom( $name, $params ) {
		$name = (string) $name;
		if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $name ) || ! $this->collecting() ) {
			return false;
		}
		$clean = array();
		foreach ( (array) $params as $key => $value ) {
			if ( count( $clean ) >= 25 || ! is_string( $key ) || ! preg_match( '/^[a-z0-9_]{1,40}$/', $key ) ) {
				continue;
			}
			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( is_string( $value ) ) {
				$clean[ $key ] = mb_substr( sanitize_text_field( $value ), 0, 200 );
			}
		}
		$this->add_event( $name, $clean );
		return true;
	}

	/**
	 * Settings and the WooCommerce state allow recording events in this request (also AJAX and Store API).
	 *
	 * @param string $event Event setting key, for example ev_add_to_cart.
	 * @return bool
	 */
	private function may_queue( $event ) {
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['enabled'] ) || '' === (string) $s['channel_id'] || empty( $s[ $event ] ) ) {
			return false;
		}
		if ( mouseplayer_wc_is_excluded_user( $s ) || mouseplayer_wc_source_page_excluded( $s ) ) {
			return false;
		}
		/** This filter is documented in mouseplayer-for-woocommerce.php */
		return (bool) apply_filters( 'mouseplayer_wc_is_active', true );
	}

	/**
	 * Domain verification meta element, and the blocked snippet for a consent tool (see enqueue()).
	 */
	public function print_head() {
		$s = mouseplayer_wc_get_settings();

		if ( '' !== (string) $s['verify_token'] && ( is_front_page() || is_home() ) ) {
			echo '<meta name="mouseplayer-verify" content="' . esc_attr( $s['verify_token'] ) . '" />' . "\n";
		}

		if ( null === $this->blocked_snippet || ! mouseplayer_wc_is_active() ) {
			return;
		}

		// The consent tool keeps this element inert (for example type="text/plain") and runs it only after the
		// visitor has agreed; only then the loader (assets/loader.js) adds mp.js from www.mouseplayer.com.
		$js = $this->config_js( $s )
			. 'if(window.mouseplayerWcLoad){window.mouseplayerWcLoad();}else{window.mouseplayerWcPending=1;}';

		wp_print_inline_script_tag( $js, $this->blocked_snippet );
	}

	/**
	 * Configuration that mp.js reads: window.mp_config, the command queue window.mp and window.mp_channelid.
	 * These global names are the documented interface of mp.js and cannot be renamed by the plugin.
	 *
	 * @param array $s          Settings.
	 * @param bool  $as_visitor Leave out the pseudonym of the current user (preview on the settings page).
	 * @return string JavaScript.
	 */
	public function config_js( $s, $as_visitor = false ) {
		$config = array(
			'channel' => (string) $s['channel_id'],
			'mode'    => 'web_only',
		);
		if ( ! empty( $s['mark_roles'] ) ) {
			$config['roles'] = self::element_roles();
		}
		if ( ! $as_visitor && ! empty( $s['identify_customers'] ) && is_user_logged_in() ) {
			// A stable pseudonym, never the email address or the user ID itself.
			$config['user_id'] = 'wp_' . substr( hash_hmac( 'sha256', (string) get_current_user_id(), wp_salt( 'auth' ) ), 0, 32 );
		}
		return 'window.mp_config=' . wp_json_encode( $config ) . ';'
			. 'window.mp=window.mp||function(){(window.mp.q=window.mp.q||[]).push(arguments);};'
			. 'window.mp_channelid=' . wp_json_encode( (string) $s['channel_id'] ) . ';';
	}

	/**
	 * Where the shop elements of WooCommerce (classic templates and blocks) are, as a selector per element role of
	 * MousePlayer (window.mp_config.roles). MousePlayer uses it to tell prices, buttons and product images apart
	 * in clicks and heatmaps; no additional data is read from the page.
	 *
	 * @return array Role => CSS selector.
	 */
	public static function element_roles() {
		$roles = array(
			'price'           => '.single-product div.product .summary .price, .wc-block-components-product-price',
			'price_old'       => '.single-product div.product .summary .price del',
			'cta_cart'        => '.single_add_to_cart_button, .add_to_cart_button, .wc-block-components-product-button__button',
			'cta_checkout'    => '.checkout-button, #place_order, .wc-block-cart__submit-button, .wc-block-components-checkout-place-order-button',
			'product_image'   => '.woocommerce-product-gallery img, .wc-block-components-product-image img, .wp-block-woocommerce-product-image-gallery img',
			'product_scope'   => '.single-product div.product',
			'variant'         => '.variations_form .variations select, .wc-block-add-to-cart-form select',
			'shipping_info'   => '.woocommerce-shipping-totals, .woocommerce-shipping-calculator, .wc-block-components-totals-shipping',
			'reviews'         => '#reviews, .wp-block-woocommerce-product-reviews',
			'rating'          => '.woocommerce-product-rating, .wc-block-components-product-rating',
			'stock'           => '.single-product div.product .stock, .wc-block-components-product-stock-indicator',
			'coupon'          => '.woocommerce-form-coupon, .actions .coupon, .wc-block-components-totals-coupon',
			'payment_methods' => '#payment, .wc-block-checkout__payment-method',
			'search'          => '.woocommerce-product-search, .wp-block-search',
			'filter'          => '.widget_layered_nav, .woocommerce-ordering, .wc-block-product-filters, .wp-block-woocommerce-product-filters',
		);

		/**
		 * Filters the element roles passed to MousePlayer. Only the roles MousePlayer knows are used; values must
		 * be CSS selectors.
		 *
		 * @param array $roles Role => CSS selector.
		 */
		$roles = (array) apply_filters( 'mouseplayer_wc_element_roles', $roles );
		$known = array( 'price', 'price_old', 'cta_cart', 'cta_checkout', 'product_image', 'product_scope', 'variant', 'shipping_info', 'returns_info', 'reviews', 'rating', 'stock', 'coupon', 'payment_methods', 'search', 'filter' );
		$out   = array();
		foreach ( $roles as $role => $selector ) {
			if ( in_array( $role, $known, true ) && is_string( $selector ) && '' !== trim( $selector ) && strlen( $selector ) <= 500 && false === strpbrk( $selector, '<>{};' ) ) {
				$out[ $role ] = trim( $selector );
			}
		}
		return $out;
	}

	/**
	 * Attributes of the snippet element: those of the chosen consent tool, if it blocks the snippet.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private function snippet_attributes( $s ) {
		$attributes = array( 'id' => 'mouseplayer-snippet' );
		$cmps       = mouseplayer_wc_cmps();
		if ( 'cmp_block' === $s['consent_mode'] && isset( $cmps[ $s['consent_cmp'] ]['attributes'] ) ) {
			$attributes = array_merge( $attributes, (array) $cmps[ $s['consent_cmp'] ]['attributes'] );
		}

		/**
		 * Filters the attributes of the snippet script element, for example to block it with another consent tool.
		 * Only type, class and data-* attributes are kept; attributes that could name a script source (src,
		 * data-src and similar) or event handlers are dropped, so mp.js always comes from www.mouseplayer.com.
		 *
		 * @param array $attributes Attribute name => value.
		 * @param array $s          Plugin settings.
		 */
		return self::safe_attributes( (array) apply_filters( 'mouseplayer_wc_script_attributes', $attributes, $s ) );
	}

	/**
	 * Attributes that a consent tool needs to block and release the snippet: type, class and data-* with plain
	 * values. Everything that could point to another script source or run code is removed.
	 *
	 * @param array $attributes Attribute name => value.
	 * @return array
	 */
	public static function safe_attributes( $attributes ) {
		$out = array( 'id' => 'mouseplayer-snippet' );
		foreach ( (array) $attributes as $name => $value ) {
			$name = strtolower( trim( (string) $name ) );
			if ( ! preg_match( '/^(type|class|data-[a-z0-9_-]{1,60})$/', $name ) ) {
				continue;
			}
			if ( preg_match( '/(src|url|href|load|import)/', $name ) || ! is_scalar( $value ) ) {
				continue;
			}
			$value = (string) $value;
			if ( strlen( $value ) > 200 || preg_match( '#(://|^//|javascript:|data:)#i', $value ) ) {
				continue;
			}
			$out[ $name ] = $value;
		}
		return $out;
	}

	/**
	 * Load mp.js and the event script.
	 *
	 * Without blocking attributes, mp.js from the MousePlayer host is enqueued (async, in the head) with its
	 * configuration as an inline script before it. If a consent tool has to block it, the snippet is printed
	 * as one blocked inline element in print_head() instead, because consent tools release such elements.
	 * The data for the event script is added in the footer, after the page content has run.
	 */
	public function enqueue() {
		if ( ! mouseplayer_wc_is_active() ) {
			return;
		}
		$s          = mouseplayer_wc_get_settings();
		$attributes = $this->snippet_attributes( $s );
		$blocked    = array( 'id' => 'mouseplayer-snippet' ) !== $attributes;
		$loader     = array(
			'auto' => ! $blocked,
			'gpc'  => ! empty( $s['respect_gpc'] ),
			'dnt'  => ! empty( $s['respect_dnt'] ),
			'bots' => ! empty( $s['skip_bots'] ),
		);

		// The loader decides in the browser whether mp.js is loaded (Global Privacy Control, Do Not Track, bots,
		// the visitor's own opt-out) and then adds it from the fixed address https://www.mouseplayer.com/mp.js.
		wp_enqueue_script(
			'mouseplayer-wc-loader',
			MOUSEPLAYER_WC_URL . 'assets/loader.js',
			array(),
			MOUSEPLAYER_WC_VERSION,
			array(
				'in_footer' => false,
				'strategy'  => 'async',
			)
		);
		$inline = 'window.mouseplayerWcLoader=' . wp_json_encode( $loader ) . ';';
		if ( $blocked ) {
			// The configuration goes into the blocked snippet, which the consent tool runs after consent.
			$this->blocked_snippet = $attributes;
		} else {
			$inline = $this->config_js( $s ) . $inline;
		}
		wp_add_inline_script( 'mouseplayer-wc-loader', $inline, 'before' );

		wp_enqueue_script(
			'mouseplayer-wc',
			MOUSEPLAYER_WC_URL . 'assets/frontend.js',
			array(),
			MOUSEPLAYER_WC_VERSION,
			array( 'in_footer' => true )
		);
	}

	/**
	 * Add price and currency when allowed.
	 *
	 * @param array $params Event parameters.
	 * @param mixed $value  Amount.
	 * @return array
	 */
	private function with_value( $params, $value ) {
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['send_value'] ) || '' === (string) $value ) {
			return $params;
		}
		$params['price']    = round( (float) $value, 2 );
		$params['currency'] = get_woocommerce_currency();
		return $params;
	}

	/**
	 * Add an event for this page view.
	 *
	 * @param string $name   Event name.
	 * @param array  $params Flat parameters.
	 * @param string $id     Unique ID, so that the browser does not send it twice.
	 */
	private function add_event( $name, $params, $id = '' ) {
		$this->events[] = array(
			'id' => '' !== $id ? $id : wp_generate_uuid4(),
			'n'  => (string) $name,
			'p'  => self::filter_params( $name, $params ),
		);
	}

	/**
	 * Let themes and plugins change the parameters of an event, and keep them flat.
	 *
	 * @param string $name   Event name.
	 * @param array  $params Parameters.
	 * @return array
	 */
	private static function filter_params( $name, $params ) {
		/**
		 * Filters the parameters of a shop event before it is handed to the browser. Values must be text,
		 * numbers or true/false; everything else is removed.
		 *
		 * @param array  $params Parameter => value.
		 * @param string $name   Event name, for example add_to_cart.
		 */
		$params = (array) apply_filters( 'mouseplayer_wc_event_params', (array) $params, (string) $name );
		foreach ( $params as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				unset( $params[ $key ] );
			}
		}
		return $params;
	}

	/**
	 * Product data of an event: ID, name, SKU, category, brand and variant.
	 *
	 * @param WC_Product $product    Product or variation.
	 * @param int        $product_id ID of the parent product.
	 * @return array
	 */
	private function item_params( $product, $product_id ) {
		$params = array(
			'item_id'   => (string) $product_id,
			'item_name' => $product->get_name(),
		);
		$sku    = (string) $product->get_sku();
		if ( '' !== $sku ) {
			$params['sku'] = $sku;
		}
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( is_array( $terms ) && $terms ) {
			$params['item_category'] = $terms[0]->name;
		}
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = get_the_terms( $product_id, 'product_brand' );
			if ( is_array( $brands ) && $brands ) {
				$params['item_brand'] = $brands[0]->name;
			}
		}
		if ( $product->is_type( 'variation' ) && function_exists( 'wc_get_formatted_variation' ) ) {
			$variant = trim( wp_strip_all_tags( (string) wc_get_formatted_variation( $product, true, false, false ) ) );
			if ( '' !== $variant ) {
				$params['item_variant'] = mb_substr( $variant, 0, 100 );
			}
		}
		return $params;
	}

	/**
	 * Events and context that depend on the page.
	 */
	public function collect_page_events() {
		if ( ! function_exists( 'WC' ) || ! $this->collecting() ) {
			return;
		}
		$s = mouseplayer_wc_get_settings();

		$is_list = is_shop() || is_product_taxonomy() || ( is_search() && 'product' === get_query_var( 'post_type' ) );
		if ( ! empty( $s['ev_view_item_list'] ) && $is_list ) {
			$this->add_event( 'view_item_list', array( 'list_name' => $this->list_name() ) );
		}
		if ( ! empty( $s['ev_search'] ) && is_search() && ! is_admin() ) {
			global $wp_query;
			$params = array( 'results' => isset( $wp_query->found_posts ) ? (int) $wp_query->found_posts : 0 );
			if ( ! empty( $s['send_search_term'] ) ) {
				$params['search_term'] = mb_substr( get_search_query( false ), 0, 100 );
			}
			$this->add_event( 'search', $params );
		}
		if ( ! empty( $s['ev_filter'] ) && $is_list ) {
			$filter = $this->filter_params_of_request();
			if ( $filter ) {
				$this->add_event( 'filter_products', $filter );
			}
		}

		if ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$price = wc_get_price_to_display( $product );
				if ( ! empty( $s['ev_view_item'] ) ) {
					$this->add_event( 'view_item', $this->with_value( $this->item_params( $product, $product->get_id() ), $price ) );
				}
				$context = array(
					'page_type'  => 'product',
					'product_id' => (string) $product->get_id(),
					'in_stock'   => $product->is_in_stock(),
				);
				$terms   = get_the_terms( $product->get_id(), 'product_cat' );
				if ( is_array( $terms ) && $terms ) {
					$context['category'] = $terms[0]->name;
				}
				if ( ! empty( $s['send_value'] ) ) {
					$context['price']    = round( (float) $price, 2 );
					$context['currency'] = get_woocommerce_currency();
				}
				$this->context = $context;
			}
		}

		$cart = WC()->cart;
		if ( is_cart() && $cart ) {
			if ( ! empty( $s['ev_view_cart'] ) && ! $cart->is_empty() ) {
				$this->add_event(
					'view_cart',
					$this->with_value( array( 'items' => (int) $cart->get_cart_contents_count() ), $cart->get_total( 'edit' ) )
				);
			}
			$this->context = $this->cart_context( 'cart', $s );
		}

		if ( is_checkout() && ! is_order_received_page() && $cart ) {
			if ( ! empty( $s['ev_begin_checkout'] ) && ! $cart->is_empty() ) {
				$this->add_event(
					'begin_checkout',
					$this->with_value( array( 'items' => (int) $cart->get_cart_contents_count() ), $cart->get_total( 'edit' ) )
				);
			}
			$this->context = $this->cart_context( 'checkout', $s );
		}

		// add_to_cart events from form posts and AJAX requests that were not delivered yet.
		if ( WC()->session ) {
			$pending = WC()->session->get( self::SESSION_KEY, array() );
			if ( is_array( $pending ) && $pending ) {
				$this->events = array_merge( $this->events, $pending );
				WC()->session->set( self::SESSION_KEY, array() );
			}
		}
	}

	/**
	 * Context for cart and checkout.
	 *
	 * @param string $type Page type.
	 * @param array  $s    Settings.
	 * @return array
	 */
	private function cart_context( $type, $s ) {
		$cart    = WC()->cart;
		$context = array(
			'page_type'  => $type,
			'cart_items' => (int) $cart->get_cart_contents_count(),
		);
		if ( ! empty( $s['send_value'] ) ) {
			$context['cart_value'] = round( (float) $cart->get_total( 'edit' ), 2 );
			$context['currency']   = get_woocommerce_currency();
		}
		return $context;
	}

	/**
	 * Name of the product list on archive pages.
	 *
	 * @return string
	 */
	private function list_name() {
		if ( is_search() ) {
			return 'search';
		}
		if ( is_product_taxonomy() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				return $term->name;
			}
		}
		return 'shop';
	}

	/**
	 * Remember add_to_cart for the next page view or the next cart fragment refresh.
	 *
	 * @param string $cart_item_key Cart item key.
	 * @param int    $product_id    Product ID.
	 * @param int    $quantity      Quantity added.
	 * @param int    $variation_id  Variation ID.
	 */
	public function on_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id ) {
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$quantity     = max( 0, (int) $quantity );
		if ( ! $product_id || ! $this->may_queue( 'ev_add_to_cart' ) || ! WC()->session ) {
			return;
		}
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product ) {
			return;
		}
		$params             = $this->item_params( $product, $product_id );
		$params['quantity'] = (int) $quantity;
		if ( $variation_id ) {
			$params['variant_id'] = (string) $variation_id;
		}
		$params = $this->with_value( $params, (float) wc_get_price_to_display( $product ) * (int) $quantity );

		$this->queue( 'add_to_cart', $params );
	}

	/**
	 * Keep an event in the WooCommerce session until the next page or cart refresh hands it over.
	 *
	 * @param string $name   Event name.
	 * @param array  $params Event parameters.
	 */
	private function queue( $name, $params ) {
		$pending = WC()->session->get( self::SESSION_KEY, array() );
		if ( ! is_array( $pending ) ) {
			$pending = array();
		}
		$pending[] = array(
			'id' => wp_generate_uuid4(),
			'n'  => (string) $name,
			'p'  => self::filter_params( $name, $params ),
		);
		WC()->session->set( self::SESSION_KEY, array_slice( $pending, -20 ) );
	}

	/**
	 * A product was removed from the cart (classic cart, mini cart and the cart block through the Store API).
	 * Handed over with the next page or cart refresh, like add_to_cart.
	 *
	 * @param string  $cart_item_key Cart item key.
	 * @param WC_Cart $cart          Cart.
	 */
	public function on_remove_from_cart( $cart_item_key, $cart ) {
		if ( ! $this->may_queue( 'ev_remove_from_cart' ) || ! WC()->session || ! is_object( $cart ) || ! isset( $cart->cart_contents[ $cart_item_key ] ) ) {
			return;
		}
		$item         = (array) $cart->cart_contents[ $cart_item_key ];
		$product_id   = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
		$variation_id = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
		$quantity     = isset( $item['quantity'] ) ? max( 0, (int) $item['quantity'] ) : 0;
		$product      = $product_id ? wc_get_product( $variation_id ? $variation_id : $product_id ) : null;
		if ( ! $product ) {
			return;
		}
		$params             = $this->item_params( $product, $product_id );
		$params['quantity'] = $quantity;
		if ( $variation_id ) {
			$params['variant_id'] = (string) $variation_id;
		}
		$this->queue( 'remove_from_cart', $this->with_value( $params, (float) wc_get_price_to_display( $product ) * $quantity ) );
	}

	/**
	 * A coupon was applied to the cart (classic and block cart and checkout).
	 *
	 * @param string $code Coupon code.
	 */
	public function on_coupon_applied( $code ) {
		$this->coupon_event( 'coupon_applied', $code );
	}

	/**
	 * A coupon was removed from the cart.
	 *
	 * @param string $code Coupon code.
	 */
	public function on_coupon_removed( $code ) {
		$this->coupon_event( 'coupon_removed', $code );
	}

	/**
	 * Queue a coupon event; the code itself only with "Send coupon codes".
	 *
	 * @param string $name Event name.
	 * @param string $code Coupon code.
	 */
	private function coupon_event( $name, $code ) {
		if ( ! $this->may_queue( 'ev_coupon' ) || ! WC()->session ) {
			return;
		}
		$s      = mouseplayer_wc_get_settings();
		$params = array();
		if ( ! empty( $s['send_coupon_code'] ) ) {
			$params['coupon'] = mb_substr( wc_format_coupon_code( (string) $code ), 0, 60 );
		}
		$this->queue( $name, $params );
	}

	/**
	 * Sorting and filters of a product list from the address: the sort key and the number of filters, never
	 * their values.
	 *
	 * @return array Empty if the list is neither sorted nor filtered.
	 */
	private function filter_params_of_request() {
		// Read-only use of public query parameters of a product list; nothing is changed or stored.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filters = 0;
		foreach ( array_keys( $_GET ) as $param ) {
			$param = sanitize_key( (string) $param );
			if ( 0 === strpos( $param, 'filter_' ) || 0 === strpos( $param, 'query_type_' ) || in_array( $param, array( 'min_price', 'max_price', 'rating_filter', 'instock_filter', 'stock_status' ), true ) ) {
				++$filters;
			}
		}
		$orderby = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $filters && '' === $orderby ) {
			return array();
		}
		$params = array( 'filters' => $filters );
		if ( '' !== $orderby ) {
			$params['orderby'] = substr( $orderby, 0, 30 );
		}
		return $params;
	}

	/**
	 * Hand waiting events to the browser with the cart fragments of an AJAX add to cart.
	 *
	 * @param array $fragments Fragments.
	 * @return array
	 */
	public function cart_fragments( $fragments ) {
		if ( ! is_array( $fragments ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return $fragments;
		}
		$pending = WC()->session->get( self::SESSION_KEY, array() );
		if ( ! is_array( $pending ) ) {
			$pending = array();
		}
		if ( $pending ) {
			WC()->session->set( self::SESSION_KEY, array() );
		}
		$fragments['div.mouseplayer-wc-pending'] = '<div class="mouseplayer-wc-pending" hidden data-events="' . esc_attr( (string) wp_json_encode( $pending ) ) . '"></div>';
		return $fragments;
	}

	/**
	 * Report a purchase on the order confirmation page, once per order.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_thankyou( $order_id ) {
		if ( ! $order_id || ! $this->collecting() ) {
			return;
		}
		// The shop inspector only shows the purchase; the order is not marked and nothing is sent.
		$dry_run = ! mouseplayer_wc_is_active();
		$s       = mouseplayer_wc_get_settings();
		if ( empty( $s['ev_purchase'] ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ( ! $dry_run && $order->get_meta( self::ORDER_META ) ) ) {
			return;
		}

		/**
		 * Filters the order statuses that count as a purchase. Failed, cancelled and pending (payment not completed)
		 * orders are not reported by default.
		 *
		 * @param array    $statuses Order statuses without the wc- prefix.
		 * @param WC_Order $order    The order.
		 */
		$statuses = (array) apply_filters( 'mouseplayer_wc_purchase_statuses', (array) $s['purchase_statuses'], $order );
		if ( ! in_array( $order->get_status(), $statuses, true ) ) {
			return;
		}

		// The order is marked when its confirmation page is generated for the first time; a reload does not
		// hand the purchase over again. If the visitor has not consented on that page, it is not sent at all.
		if ( ! $dry_run ) {
			$order->update_meta_data( self::ORDER_META, gmdate( 'c' ) );
			$order->save_meta_data();
		}

		$this->add_event( 'purchase', $this->purchase_params( $order, $s ), 'purchase-' . $order->get_id() );
		$this->context = array(
			'page_type'  => 'purchase',
			'cart_items' => (int) $order->get_item_count(),
		);
	}

	/**
	 * Parameters of the purchase event.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $s     Settings.
	 * @return array
	 */
	private function purchase_params( $order, $s ) {
		$params  = array(
			'transaction_id' => (string) $order->get_order_number(),
			'items'          => (int) $order->get_item_count(),
		);
		$payment = sanitize_key( (string) $order->get_payment_method() );
		if ( '' !== $payment ) {
			$params['payment_type'] = substr( $payment, 0, 60 );
		}
		$coupons = $order->get_coupon_codes();
		if ( $coupons ) {
			$params['coupons'] = count( $coupons );
			if ( ! empty( $s['send_coupon_code'] ) ) {
				$params['coupon'] = mb_substr( implode( ',', array_map( 'wc_format_coupon_code', $coupons ) ), 0, 100 );
			}
		}
		if ( ! empty( $s['send_customer_type'] ) ) {
			$params['customer_type'] = $this->is_returning( $order ) ? 'returning' : 'new';
		}
		$params = $this->with_value( $params, $order->get_total() );
		if ( ! empty( $s['send_value'] ) ) {
			$params['shipping'] = round( (float) $order->get_shipping_total(), 2 );
			$params['tax']      = round( (float) $order->get_total_tax(), 2 );
		}
		return $params;
	}

	/**
	 * Has the customer of an order bought before (an earlier paid order with the same account or email)?
	 * Only the answer yes or no is sent, never the email address.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function is_returning( $order ) {
		$args = array(
			'limit'  => 2,
			'return' => 'ids',
			'status' => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
		);
		if ( $order->get_customer_id() ) {
			$args['customer_id'] = $order->get_customer_id();
		} elseif ( '' !== (string) $order->get_billing_email() ) {
			$args['billing_email'] = $order->get_billing_email();
		} else {
			return false;
		}
		$ids = array_map( 'absint', (array) wc_get_orders( $args ) );
		return (bool) array_diff( $ids, array( (int) $order->get_id() ) );
	}

	/**
	 * CSS selectors whose content appears as asterisks in recordings, in addition to the masked pages.
	 *
	 * @param array $s Settings.
	 * @return string[]
	 */
	public static function mask_selectors( $s ) {
		$list = array( '.mouseplayer-mask' );
		if ( ! empty( $s['mask_reviews'] ) ) {
			$list[] = '.woocommerce-review__author';
			$list[] = '#reviews .comment-author';
			$list[] = '.wc-block-components-review-list-item__author';
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['mask_selectors'] ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$list[] = $line;
			}
		}
		/**
		 * Filters the CSS selectors whose content is masked in recordings.
		 *
		 * @param string[] $list CSS selectors.
		 * @param array    $s    Plugin settings.
		 */
		$list = (array) apply_filters( 'mouseplayer_wc_mask_selectors', $list, $s );
		return self::valid_selectors( $list );
	}

	/**
	 * CSS selectors of fields whose typing is not recorded, in addition to the shop forms.
	 *
	 * @param array $s Settings.
	 * @return string[]
	 */
	public static function ignore_selectors( $s ) {
		$list = array( '.mouseplayer-ignore' );
		if ( ! empty( $s['ignore_search_typing'] ) ) {
			$list[] = '.woocommerce-product-search';
			$list[] = '.wp-block-search';
			$list[] = 'form[role="search"]';
		}
		return self::valid_selectors( $list );
	}

	/**
	 * Keep only plausible CSS selectors: no markup or style characters, at most 300 characters, at most 30.
	 *
	 * @param array $selectors Selectors.
	 * @return string[]
	 */
	public static function valid_selectors( $selectors ) {
		$out = array();
		foreach ( (array) $selectors as $selector ) {
			$selector = is_string( $selector ) ? trim( $selector ) : '';
			if ( '' !== $selector && strlen( $selector ) <= 300 && false === strpbrk( $selector, '<>{};\\' ) ) {
				$out[] = $selector;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 30 );
	}

	/**
	 * Hand events, context and options to the event script before it is printed.
	 */
	public function hand_over() {
		if ( ! wp_script_is( 'mouseplayer-wc', 'enqueued' ) ) {
			return;
		}
		$s    = mouseplayer_wc_get_settings();
		$data = array(
			'events'          => $this->events,
			'context'         => ! empty( $s['send_context'] ) ? self::filter_context( $this->context ) : array(),
			'selectItem'      => ! empty( $s['ev_select_item'] ),
			'addToCart'       => ! empty( $s['ev_add_to_cart'] ),
			'consentApi'      => 'wp_consent_api' === $s['consent_mode'],
			'ignoreTyped'     => ! empty( $s['ignore_typing'] ),
			'variations'      => ! empty( $s['send_context'] ) && is_product(),
			'sendValue'       => ! empty( $s['send_value'] ),
			'log'             => ! empty( $s['console_log'] ),
			'isCheckout'      => is_checkout() && ! is_order_received_page(),
			'isCart'          => is_cart(),
			'shipPay'         => ! empty( $s['ev_shipping_payment'] ),
			'checkoutError'   => ! empty( $s['ev_checkout_error'] ),
			'steps'           => ! empty( $s['checkout_steps'] ),
			'maskSelectors'   => self::mask_selectors( $s ),
			'ignoreSelectors' => self::ignore_selectors( $s ),
			'link'            => MousePlayer_WC_Replay::browser_data( $s ),
			// Product and cart blocks change the cart through the Store API without the jQuery events of the
			// classic templates; the script then reads the pending events from the cart fragments of this shop.
			'fragments'       => ( ! empty( $s['ev_add_to_cart'] ) || ! empty( $s['ev_remove_from_cart'] ) ) && class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'get_refreshed_fragments' ) : '',
		);
		wp_add_inline_script( 'mouseplayer-wc', 'window.mouseplayerWc=' . wp_json_encode( $data ) . ';', 'before' );
		echo '<div class="mouseplayer-wc-pending" hidden data-events="[]"></div>' . "\n";
	}

	/**
	 * Let themes and plugins change the page context, and keep it flat.
	 *
	 * @param array $context Page context.
	 * @return array
	 */
	public static function filter_context( $context ) {
		/**
		 * Filters the page context handed to MousePlayer.setContext(). Values must be text, numbers or
		 * true/false; everything else is removed.
		 *
		 * @param array $context Key => value.
		 */
		$context = (array) apply_filters( 'mouseplayer_wc_page_context', (array) $context );
		foreach ( $context as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				unset( $context[ $key ] );
			}
		}
		return $context;
	}

	/**
	 * [mouseplayer_masked]…[/mouseplayer_masked]: the enclosed content appears as asterisks in recordings.
	 *
	 * @param array|string $atts    Shortcode attributes (none).
	 * @param string|null  $content Enclosed content.
	 * @return string
	 */
	public function masked_shortcode( $atts, $content = null ) {
		return '<div class="mouseplayer-wc-masked" data-mp-mask="1">' . do_shortcode( (string) $content ) . '</div>';
	}

	/**
	 * Opt-out button of the shortcode [mouseplayer_opt_out] and the block "MousePlayer opt-out". Without
	 * JavaScript it shows only the text, because the choice is kept in the browser.
	 *
	 * @param array|string $atts Shortcode attributes: out, in.
	 * @return string HTML.
	 */
	public static function opt_out( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'out' => __( 'Do not record my visits in this browser', 'mouseplayer-for-woocommerce' ),
				'in'  => __( 'Allow recording again', 'mouseplayer-for-woocommerce' ),
			),
			is_array( $atts ) ? $atts : array(),
			'mouseplayer_opt_out'
		);
		wp_enqueue_script( 'mouseplayer-wc-opt-out', MOUSEPLAYER_WC_URL . 'assets/opt-out.js', array(), MOUSEPLAYER_WC_VERSION, array( 'in_footer' => true ) );
		return '<div class="mouseplayer-wc-opt-out" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5em 1em" data-out="' . esc_attr( $atts['out'] ) . '" data-in="' . esc_attr( $atts['in'] ) . '" data-is-in="' . esc_attr__( 'Your visits can be recorded after your consent.', 'mouseplayer-for-woocommerce' ) . '" data-is-out="' . esc_attr__( 'Your visits are not recorded in this browser.', 'mouseplayer-for-woocommerce' ) . '" data-no-storage="' . esc_attr__( 'This browser does not allow storing the choice. Block cookies and site data for this site, or use the consent banner.', 'mouseplayer-for-woocommerce' ) . '">'
			. '<button type="button" class="wp-element-button" aria-pressed="false" hidden>' . esc_html( $atts['out'] ) . '</button>'
			. '<span class="mouseplayer-wc-opt-out-status" role="status"></span>'
			. '<noscript><span>' . esc_html__( 'With JavaScript switched off, MousePlayer cannot record visits in this browser.', 'mouseplayer-for-woocommerce' ) . '</span></noscript></div>';
	}

	/**
	 * Wrap WooCommerce shortcodes with personal data in a masked area.
	 *
	 * @param string $output Shortcode output.
	 * @param string $tag    Shortcode name.
	 * @return string
	 */
	public function mask_shortcode( $output, $tag ) {
		if ( ! in_array( $tag, $this->masked_shortcodes(), true ) || ! is_string( $output ) || '' === $output ) {
			return $output;
		}
		return '<div class="mouseplayer-wc-masked" data-mp-mask>' . $output . '</div>';
	}

	/**
	 * Mark WooCommerce blocks with personal data as masked.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public function mask_block( $content, $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( '' === $name || '' === $content || 0 !== strpos( $name, 'woocommerce/' ) ) {
			return $content;
		}
		$s       = mouseplayer_wc_get_settings();
		$classic = ( 'woocommerce/classic-shortcode' === $name && isset( $block['attrs']['shortcode'] ) ) ? (string) $block['attrs']['shortcode'] : '';
		$mask    = false;
		if ( ! empty( $s['mask_checkout'] ) && ( 'woocommerce/checkout' === $name || 'checkout' === $classic || 0 === strpos( $name, 'woocommerce/order-confirmation' ) ) ) {
			$mask = true;
		}
		if ( ! empty( $s['mask_cart'] ) && ( 'woocommerce/cart' === $name || 'cart' === $classic ) ) {
			$mask = true;
		}
		if ( ! $mask ) {
			return $content;
		}
		$tags = new WP_HTML_Tag_Processor( $content );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-mp-mask', true );
			return $tags->get_updated_html();
		}
		return $content;
	}

	/**
	 * Shortcodes that are masked with the current settings.
	 *
	 * @return array
	 */
	private function masked_shortcodes() {
		$s    = mouseplayer_wc_get_settings();
		$list = array();
		if ( ! empty( $s['mask_checkout'] ) ) {
			$list = array( 'woocommerce_checkout', 'woocommerce_my_account', 'woocommerce_order_tracking' );
		}
		if ( ! empty( $s['mask_cart'] ) ) {
			$list[] = 'woocommerce_cart';
		}
		return $list;
	}

	/**
	 * Keep typing in WooCommerce form fields out of the recording.
	 *
	 * @param array $args Field arguments.
	 * @return array
	 */
	public function ignore_field( $args ) {
		$s = mouseplayer_wc_get_settings();
		if ( empty( $s['ignore_typing'] ) || ! is_array( $args ) ) {
			return $args;
		}
		if ( ! isset( $args['custom_attributes'] ) || ! is_array( $args['custom_attributes'] ) ) {
			$args['custom_attributes'] = array();
		}
		$args['custom_attributes']['data-mp-ignore'] = '1';
		return $args;
	}

	/**
	 * [mouseplayer_privacy_link] prints a link to MousePlayer's self-service data access page.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function privacy_link_shortcode( $atts ) {
		return self::privacy_link( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * The privacy link of the shortcode and of the block "MousePlayer privacy link".
	 *
	 * @param array $atts Attributes: text.
	 * @return string HTML.
	 */
	public static function privacy_link( $atts ) {
		$atts = shortcode_atts(
			array(
				'text' => __( 'Show the data MousePlayer has recorded about this browser', 'mouseplayer-for-woocommerce' ),
			),
			$atts,
			'mouseplayer_privacy_link'
		);
		wp_enqueue_script( 'mouseplayer-wc-privacy', MOUSEPLAYER_WC_URL . 'assets/privacy-link.js', array(), MOUSEPLAYER_WC_VERSION, array( 'in_footer' => true ) );
		return '<a class="mouseplayer-privacy-link" href="' . esc_url( mouseplayer_wc_site_url( '/my-data' ) ) . '" rel="noopener" target="_blank">' . esc_html( $atts['text'] ) . mouseplayer_wc_new_tab() . '</a>';
	}
}
