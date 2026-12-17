<?php
/**
 * Blocks: "MousePlayer privacy link", "Masked content" and the switch "Mask in MousePlayer recordings" on every block.
 *
 * @package MousePlayer_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The blocks only add markup: the privacy link, and the attribute data-mp-mask that the MousePlayer script reads.
 * They load nothing and send nothing on their own.
 */
class MousePlayer_WC_Blocks {

	/**
	 * Handle of the editor script.
	 */
	const EDITOR_HANDLE = 'mouseplayer-wc-blocks';

	/**
	 * Name of the block attribute of the mask switch.
	 */
	const MASK_ATTRIBUTE = 'mouseplayerMask';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ), 9 );
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'canvas_style' ) );
		add_filter( 'register_block_type_args', array( __CLASS__, 'add_mask_attribute' ), 10, 2 );
		add_filter( 'render_block', array( __CLASS__, 'mask_marked_block' ), 9, 2 );
	}

	/**
	 * Register (not enqueue) the editor script and style.
	 */
	public static function register_assets() {
		wp_register_script(
			self::EDITOR_HANDLE,
			MOUSEPLAYER_WC_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-hooks', 'wp-compose', 'wp-data', 'wp-plugins' ),
			MOUSEPLAYER_WC_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR_HANDLE, 'mouseplayer-for-woocommerce' );
		wp_register_style( 'mouseplayer-wc-editor', MOUSEPLAYER_WC_URL . 'assets/editor.css', array(), MOUSEPLAYER_WC_VERSION );
	}

	/**
	 * Register both blocks from their block.json.
	 */
	public static function register_blocks() {
		register_block_type( MOUSEPLAYER_WC_PATH . 'blocks/privacy-link', array( 'render_callback' => array( __CLASS__, 'render_privacy_link' ) ) );
		register_block_type( MOUSEPLAYER_WC_PATH . 'blocks/masked', array( 'render_callback' => array( __CLASS__, 'render_masked' ) ) );
		register_block_type( MOUSEPLAYER_WC_PATH . 'blocks/opt-out', array( 'render_callback' => array( __CLASS__, 'render_opt_out' ) ) );
	}

	/**
	 * The mask switch works on every block, so the editor script is loaded in every block editor.
	 */
	public static function editor_assets() {
		wp_enqueue_script( self::EDITOR_HANDLE );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$type   = $screen && ! empty( $screen->post_type ) ? $screen->post_type : '';
		wp_localize_script(
			self::EDITOR_HANDLE,
			'mouseplayerWcEditor',
			array(
				'skipMeta' => MOUSEPLAYER_WC_SKIP_META,
				'panel'    => '' !== $type && in_array( $type, MousePlayer_WC_Admin_Tools::skip_types(), true ) && post_type_supports( $type, 'custom-fields' ),
				'settings' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . MousePlayer_WC_Settings::PAGE_SLUG ) : '',
			)
		);
	}

	/**
	 * The marks of masked blocks are drawn inside the editor canvas, so their styles are added with the block
	 * assets (only in the editor, never on the front end).
	 */
	public static function canvas_style() {
		if ( is_admin() ) {
			wp_enqueue_style( 'mouseplayer-wc-editor' );
		}
	}

	/**
	 * Declare the attribute of the mask switch for blocks registered on the server, so that server side
	 * rendering in the editor accepts it.
	 *
	 * @param array  $args Block type arguments.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function add_mask_attribute( $args, $name ) {
		if ( ! is_array( $args ) || 'mouseplayer-for-woocommerce/masked' === $name ) {
			return $args;
		}
		if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
			$args['attributes'] = array();
		}
		if ( ! isset( $args['attributes'][ self::MASK_ATTRIBUTE ] ) ) {
			$args['attributes'][ self::MASK_ATTRIBUTE ] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		}
		return $args;
	}

	/**
	 * A block with "Mask in MousePlayer recordings" switched on gets data-mp-mask on its outer element.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function mask_marked_block( $content, $block ) {
		if ( '' === $content || empty( $block['attrs'][ self::MASK_ATTRIBUTE ] ) ) {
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
	 * Render the privacy link block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_privacy_link( $attributes ) {
		$text = isset( $attributes['text'] ) ? trim( wp_strip_all_tags( (string) $attributes['text'] ) ) : '';
		$atts = '' !== $text ? array( 'text' => mb_substr( $text, 0, 200 ) ) : array();
		return '<p ' . get_block_wrapper_attributes() . '>' . MousePlayer_WC_Tracker::privacy_link( $atts ) . '</p>';
	}

	/**
	 * Render the masked content block.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner blocks.
	 * @return string
	 */
	public static function render_masked( $attributes, $content ) {
		if ( '' === trim( (string) $content ) ) {
			return '';
		}
		$extra = ! empty( $attributes['ignoreTyping'] ) ? array( 'class' => 'mouseplayer-ignore' ) : array();
		return '<div ' . get_block_wrapper_attributes( $extra ) . ' data-mp-mask>' . $content . '</div>';
	}

	/**
	 * Render the opt-out block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_opt_out( $attributes ) {
		$atts = array();
		$map  = array(
			'textOut' => 'out',
			'textIn'  => 'in',
		);
		foreach ( $map as $attr => $key ) {
			$text = isset( $attributes[ $attr ] ) ? trim( wp_strip_all_tags( (string) $attributes[ $attr ] ) ) : '';
			if ( '' !== $text ) {
				$atts[ $key ] = mb_substr( $text, 0, 120 );
			}
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . MousePlayer_WC_Tracker::opt_out( $atts ) . '</div>';
	}
}
