/**
 * MousePlayer for WooCommerce, block editor: the blocks "MousePlayer privacy link" and "Masked content", and the
 * switch "Mask in MousePlayer recordings" under Advanced of every block. Masked blocks are marked in the canvas.
 *
 * No build step: plain wp.element.createElement. Both blocks are rendered on the server; title, icon, attributes
 * and supports come from block.json. Nothing here sends a request.
 *
 * @package MousePlayer_For_WooCommerce
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components || ! wp.i18n || ! wp.hooks || ! wp.compose ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InnerBlocks = wp.blockEditor.InnerBlocks;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var InspectorAdvancedControls = wp.blockEditor.InspectorAdvancedControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;

	var ATTR = 'mouseplayerMask';
	var MASKED = 'mouseplayer-for-woocommerce/masked';
	var TEXT_MAX = 200;
	var DEFAULT_TEXT = __( 'Show the data MousePlayer has recorded about this browser', 'mouseplayer-for-woocommerce' );

	// Inline icons: the canvas is an iframe without the Dashicons font.
	function icon( d ) {
		return el( 'svg', { width: 14, height: 14, viewBox: '0 0 24 24', 'aria-hidden': 'true', focusable: 'false', className: 'mouseplayer-wc-icon' }, el( 'path', { d: d, fill: 'currentColor' } ) );
	}
	var SHIELD = 'M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3Zm0 2.2 6 2.2V11c0 3.9-2.6 7.6-6 8.8-3.4-1.2-6-4.9-6-8.8V6.4l6-2.2Z';
	var HIDDEN = 'M2.3 3.7 3.7 2.3l18 18-1.4 1.4-3.2-3.2A10.8 10.8 0 0 1 12 20C6.5 20 2.6 15.8 1 12c.8-1.9 2.2-3.9 4.1-5.4L2.3 3.7Zm4.2 4.2C5.1 9 4 10.4 3.2 12 4.7 15 8 18 12 18c1.3 0 2.6-.3 3.7-.8l-2-2A3.5 3.5 0 0 1 8.8 10.2L6.5 7.9ZM12 4c5.5 0 9.4 4.2 11 8-.6 1.5-1.6 3-2.8 4.2l-1.4-1.4c.9-.9 1.6-1.8 2-2.8C19.3 9 16 6 12 6c-.8 0-1.6.1-2.4.3L8 4.7C9.3 4.3 10.6 4 12 4Z';

	// ---------------------------------------------------------------
	// Block: MousePlayer privacy link
	// ---------------------------------------------------------------
	wp.blocks.registerBlockType( 'mouseplayer-for-woocommerce/privacy-link', {
		edit: function ( props ) {
			var text = props.attributes.text || '';
			var blockProps = useBlockProps( { className: 'mouseplayer-wc-privacy-block' } );
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Link', 'mouseplayer-for-woocommerce' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Link text', 'mouseplayer-for-woocommerce' ),
							help: __( 'Empty: the default text. On the page, the link already contains the visitor ID of the current browser once MousePlayer has recorded it.', 'mouseplayer-for-woocommerce' ),
							value: text,
							maxLength: TEXT_MAX,
							placeholder: DEFAULT_TEXT,
							onChange: function ( value ) {
								props.setAttributes( { text: String( value || '' ).slice( 0, TEXT_MAX ) } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true
						} )
					)
				),
				el(
					'p',
					blockProps,
					el( 'span', { className: 'mouseplayer-wc-privacy-icon' }, icon( SHIELD ) ),
					el( 'a', { href: '#', onClick: function ( e ) { e.preventDefault(); } }, text || DEFAULT_TEXT )
				)
			);
		},
		save: function () {
			return null;
		}
	} );

	// ---------------------------------------------------------------
	// Block: Masked content
	// ---------------------------------------------------------------
	wp.blocks.registerBlockType( MASKED, {
		edit: function ( props ) {
			var typing = !! props.attributes.ignoreTyping;
			var blockProps = useBlockProps( { className: 'mouseplayer-wc-masked-block' } );
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Recording', 'mouseplayer-for-woocommerce' ), initialOpen: true },
						el( ToggleControl, {
							label: __( 'Also keep typing out', 'mouseplayer-for-woocommerce' ),
							help: __( 'Form fields inside this block are not recorded at all, not even as asterisks. For forms with personal data.', 'mouseplayer-for-woocommerce' ),
							checked: typing,
							onChange: function ( value ) {
								props.setAttributes( { ignoreTyping: !! value } );
							},
							__nextHasNoMarginBottom: true
						} )
					)
				),
				el(
					'div',
					blockProps,
					el(
						'span',
						{ className: 'mouseplayer-wc-masked-badge' },
						icon( HIDDEN ),
						typing ? __( 'Masked, typing not recorded', 'mouseplayer-for-woocommerce' ) : __( 'Masked in MousePlayer recordings', 'mouseplayer-for-woocommerce' )
					),
					el( InnerBlocks, { templateLock: false } )
				)
			);
		},
		save: function () {
			return el( InnerBlocks.Content );
		},
		// A new block starts with one paragraph (a default variation instead of the template prop of InnerBlocks).
		variations: [
			{
				name: 'paragraph',
				isDefault: true,
				title: __( 'Masked content', 'mouseplayer-for-woocommerce' ),
				scope: [ 'inserter' ],
				innerBlocks: [ [ 'core/paragraph', { placeholder: __( 'Content that appears as asterisks in recordings…', 'mouseplayer-for-woocommerce' ) } ] ]
			}
		]
	} );

	// ---------------------------------------------------------------
	// Block: MousePlayer opt-out
	// ---------------------------------------------------------------
	var OUT_TEXT = __( 'Do not record my visits in this browser', 'mouseplayer-for-woocommerce' );
	var IN_TEXT = __( 'Allow recording again', 'mouseplayer-for-woocommerce' );
	wp.blocks.registerBlockType( 'mouseplayer-for-woocommerce/opt-out', {
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = useBlockProps( { className: 'mouseplayer-wc-opt-out-block' } );
			var field = function ( key, label, placeholder ) {
				return el( TextControl, {
					label: label,
					value: a[ key ] || '',
					maxLength: 120,
					placeholder: placeholder,
					onChange: function ( value ) {
						var next = {};
						next[ key ] = String( value || '' ).slice( 0, 120 );
						props.setAttributes( next );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true
				} );
			};
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Button', 'mouseplayer-for-woocommerce' ), initialOpen: true },
						field( 'textOut', __( 'Text to opt out', 'mouseplayer-for-woocommerce' ), OUT_TEXT ),
						el( 'div', { style: { height: '12px' } } ),
						field( 'textIn', __( 'Text to opt in again', 'mouseplayer-for-woocommerce' ), IN_TEXT ),
						el( 'p', { className: 'components-base-control__help' }, __( 'The choice is stored only in the browser of the visitor. Without JavaScript the button is not shown.', 'mouseplayer-for-woocommerce' ) )
					)
				),
				el(
					'div',
					blockProps,
					el( 'span', { className: 'mouseplayer-wc-privacy-icon' }, icon( SHIELD ) ),
					el( 'button', { type: 'button', className: 'wp-element-button', onClick: function ( e ) { e.preventDefault(); } }, a.textOut || OUT_TEXT ),
					el( 'span', { className: 'mouseplayer-wc-opt-out-note' }, __( 'Your visits can be recorded after your consent.', 'mouseplayer-for-woocommerce' ) )
				)
			);
		},
		save: function () {
			return null;
		}
	} );

	// ---------------------------------------------------------------
	// Document panel "MousePlayer": do not record this page.
	// ---------------------------------------------------------------
	var edCfg = window.mouseplayerWcEditor || {};
	var editorApi = wp.editor && wp.editor.PluginDocumentSettingPanel ? wp.editor : ( wp.editPost && wp.editPost.PluginDocumentSettingPanel ? wp.editPost : null );
	if ( edCfg.panel && edCfg.skipMeta && editorApi && wp.plugins && wp.data ) {
		var Panel = editorApi.PluginDocumentSettingPanel;
		wp.plugins.registerPlugin( 'mouseplayer-for-woocommerce-panel', {
			icon: el( 'svg', { width: 20, height: 20, viewBox: '0 0 24 24', 'aria-hidden': 'true', focusable: 'false' }, el( 'path', { d: SHIELD, fill: 'currentColor' } ) ),
			render: function () {
				var meta = wp.data.useSelect( function ( select ) {
					return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || null;
				}, [] );
				var editPost = wp.data.useDispatch( 'core/editor' ).editPost;
				if ( ! meta || ! Object.prototype.hasOwnProperty.call( meta, edCfg.skipMeta ) ) {
					return null;
				}
				var skip = !! meta[ edCfg.skipMeta ];
				return el(
					Panel,
					{ name: 'mouseplayer-for-woocommerce', title: __( 'MousePlayer', 'mouseplayer-for-woocommerce' ), className: 'mouseplayer-wc-doc-panel' },
					el( ToggleControl, {
						label: __( 'Do not record this page', 'mouseplayer-for-woocommerce' ),
						help: skip ? __( 'The MousePlayer script is not loaded on this page.', 'mouseplayer-for-woocommerce' ) : __( 'This page is recorded after consent, unless a rule of the settings excludes it.', 'mouseplayer-for-woocommerce' ),
						checked: skip,
						onChange: function ( value ) {
							var next = {};
							next[ edCfg.skipMeta ] = !! value;
							editPost( { meta: next } );
						},
						__nextHasNoMarginBottom: true
					} ),
					edCfg.settings ? el( 'p', null, el( 'a', { href: edCfg.settings }, __( 'MousePlayer settings', 'mouseplayer-for-woocommerce' ) ) ) : null
				);
			}
		} );
	}

	// ---------------------------------------------------------------
	// Switch "Mask in MousePlayer recordings" on every block
	// ---------------------------------------------------------------
	function canMask( name ) {
		return name !== MASKED && name !== 'core/freeform' && name !== 'core/missing';
	}

	wp.hooks.addFilter( 'blocks.registerBlockType', 'mouseplayer-for-woocommerce/mask-attribute', function ( settings, name ) {
		if ( ! canMask( name ) || ! settings ) {
			return settings;
		}
		var attributes = {};
		for ( var key in settings.attributes || {} ) {
			if ( Object.prototype.hasOwnProperty.call( settings.attributes, key ) ) {
				attributes[ key ] = settings.attributes[ key ];
			}
		}
		attributes[ ATTR ] = { type: 'boolean', default: false };
		var copy = {};
		for ( var k in settings ) {
			if ( Object.prototype.hasOwnProperty.call( settings, k ) ) {
				copy[ k ] = settings[ k ];
			}
		}
		copy.attributes = attributes;
		return copy;
	} );

	var withMaskControl = createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( ! canMask( props.name ) || ! props.isSelected || ! InspectorAdvancedControls ) {
				return el( BlockEdit, props );
			}
			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				el(
					InspectorAdvancedControls,
					null,
					el( ToggleControl, {
						label: __( 'Mask in MousePlayer recordings', 'mouseplayer-for-woocommerce' ),
						help: __( 'The content of this block appears as asterisks in recordings. Visitors see it normally.', 'mouseplayer-for-woocommerce' ),
						checked: !! props.attributes[ ATTR ],
						onChange: function ( value ) {
							var next = {};
							next[ ATTR ] = !! value;
							props.setAttributes( next );
						},
						__nextHasNoMarginBottom: true
					} )
				)
			);
		};
	}, 'withMousePlayerMaskControl' );
	wp.hooks.addFilter( 'editor.BlockEdit', 'mouseplayer-for-woocommerce/mask-control', withMaskControl );

	var withMaskMark = createHigherOrderComponent( function ( BlockListBlock ) {
		return function ( props ) {
			if ( ! props.attributes || ! props.attributes[ ATTR ] ) {
				return el( BlockListBlock, props );
			}
			var next = {};
			for ( var k in props ) {
				if ( Object.prototype.hasOwnProperty.call( props, k ) ) {
					next[ k ] = props[ k ];
				}
			}
			next.className = ( props.className ? props.className + ' ' : '' ) + 'mouseplayer-wc-is-masked';
			return el( BlockListBlock, next );
		};
	}, 'withMousePlayerMaskMark' );
	wp.hooks.addFilter( 'editor.BlockListBlock', 'mouseplayer-for-woocommerce/mask-mark', withMaskMark );
}( window.wp ) );
