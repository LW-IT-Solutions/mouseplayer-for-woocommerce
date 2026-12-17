/**
 * MousePlayer for WooCommerce: hands shop events, page context and consent to MousePlayer.
 *
 * Events wait in this page until MousePlayer reports that the recording has started
 * (event "mouseplayer:ready", which only happens after consent). Without consent they are
 * dropped with the page and never leave the browser.
 */
( function ( w, d ) {
	'use strict';

	var cfg = w.mouseplayerWc || {};
	var SENT_KEY = 'mouseplayer_wc_sent';
	var waiting = [];
	// IDs of events that wait in this page, so that a refreshed cart fragment does not queue them twice.
	var queued = {};

	function ready() {
		return !! ( w.MousePlayer && typeof w.MousePlayer.trackEvent === 'function' );
	}

	// Hands an event to MousePlayer, or keeps it in this page until the recording has started.
	// Only an event that was handed over is remembered in the session storage (see remember()).
	// With "Log in the browser console" switched on, every hand-over is also written to the console. Nothing extra
	// is sent; the log only shows what goes to MousePlayer.
	function log( what, name, data ) {
		if ( cfg.log && w.console && typeof w.console.info === 'function' ) {
			w.console.info( '[MousePlayer for WooCommerce] ' + what, name, data );
		}
	}

	function track( name, params, id ) {
		if ( ready() ) {
			try {
				w.MousePlayer.trackEvent( name, params );
				log( 'event', name, params );
				if ( id ) {
					remember( id );
				}
				// For themes and other scripts: an event was handed over (after consent only).
				if ( typeof w.CustomEvent === 'function' ) {
					d.dispatchEvent( new w.CustomEvent( 'mouseplayer_wc:event', { detail: { name: name, params: params } } ) );
				}
			} catch ( e ) {}
		} else {
			waiting.push( [ name, params, id ] );
		}
	}

	function flush() {
		if ( ! ready() ) {
			return;
		}
		var list = waiting;
		waiting = [];
		for ( var i = 0; i < list.length; i++ ) {
			track( list[ i ][ 0 ], list[ i ][ 1 ], list[ i ][ 2 ] );
		}
	}

	w.addEventListener( 'mouseplayer:ready', flush );

	// Consent goes through the documented queue, which MousePlayer reads before and after loading.
	function consent( value ) {
		try {
			( w.mp_q = w.mp_q || [] ).push( [ 'consent', value ] );
		} catch ( e ) {}
	}

	// IDs of events already handed over to MousePlayer in this tab (session storage, key mouseplayer_wc_sent,
	// at most 50), so that a refreshed cart fragment or a reload is not sent twice. Written only after
	// MousePlayer has started recording, that is after consent.
	function sentIds() {
		try {
			return JSON.parse( w.sessionStorage.getItem( SENT_KEY ) || '[]' ) || [];
		} catch ( e ) {
			return [];
		}
	}

	function remember( id ) {
		try {
			var ids = sentIds();
			ids.push( id );
			w.sessionStorage.setItem( SENT_KEY, JSON.stringify( ids.slice( -50 ) ) );
		} catch ( e ) {}
	}

	function send( list ) {
		if ( ! list || ! list.length ) {
			return;
		}
		var ids = sentIds();
		for ( var i = 0; i < list.length; i++ ) {
			var ev = list[ i ];
			if ( ! ev || typeof ev.n !== 'string' ) {
				continue;
			}
			if ( ev.id && ( ids.indexOf( ev.id ) !== -1 || queued[ ev.id ] ) ) {
				continue;
			}
			if ( ev.id ) {
				queued[ ev.id ] = true;
			}
			track( ev.n, ev.p || {}, ev.id || '' );
		}
	}

	function sendPending() {
		var el = d.querySelector( 'div.mouseplayer-wc-pending' );
		if ( ! el ) {
			return;
		}
		try {
			send( JSON.parse( el.getAttribute( 'data-events' ) || '[]' ) );
		} catch ( e ) {}
	}

	// 1. Consent from the WP Consent API (statistics category).
	// Without a consent type no consent tool is active, and the API then answers "yes" for everything.
	// That is not a decision of the visitor, so it is not passed on: MousePlayer keeps waiting.
	if ( cfg.consentApi ) {
		var askApi = function () {
			var type = w.wp_consent_type || w.wp_fallback_consent_type || '';
			if ( typeof w.wp_has_consent === 'function' && type ) {
				consent( !! w.wp_has_consent( 'statistics' ) );
			}
		};
		d.addEventListener( 'wp_listen_for_consent_change', function ( e ) {
			var c = e && e.detail;
			if ( c && Object.prototype.hasOwnProperty.call( c, 'statistics' ) ) {
				consent( c.statistics === 'allow' );
			}
		} );
		if ( d.readyState === 'loading' ) {
			d.addEventListener( 'DOMContentLoaded', askApi );
		} else {
			askApi();
		}
		// Some consent tools set the consent type only after their own script has loaded.
		w.addEventListener( 'load', askApi );
	}

	// 2. Events of this page view.
	send( cfg.events );

	// 3. add_to_cart without page reload: the shop sends the event with the cart fragments.
	if ( w.jQuery ) {
		w.jQuery( d.body ).on( 'added_to_cart removed_from_cart wc_fragments_refreshed updated_cart_totals updated_checkout applied_coupon removed_coupon applied_coupon_in_checkout removed_coupon_in_checkout', function () {
			// WooCommerce replaces the fragment in the page right after this event.
			w.setTimeout( sendPending, 0 );
		} );
	}

	// Product and cart blocks: ask the cart fragments endpoint of this shop for the pending events.
	var refreshPending = function () {};
	if ( cfg.fragments && w.fetch && d.body ) {
		var fetching = false;
		var fromFragments = function () {
			if ( fetching ) {
				return;
			}
			fetching = true;
			w.fetch( cfg.fragments, { method: 'POST', credentials: 'same-origin' } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( data ) {
					var html = data && data.fragments ? data.fragments[ 'div.mouseplayer-wc-pending' ] : '';
					if ( html && w.DOMParser ) {
						var el = new w.DOMParser().parseFromString( html, 'text/html' ).querySelector( 'div.mouseplayer-wc-pending' );
						if ( el ) {
							send( JSON.parse( el.getAttribute( 'data-events' ) || '[]' ) );
						}
					}
				} )
				.catch( function () {} )
				.then( function () {
					fetching = false;
				} );
		};
		d.body.addEventListener( 'wc-blocks_added_to_cart', fromFragments );
		d.body.addEventListener( 'wc-blocks_removed_from_cart', fromFragments );
		refreshPending = fromFragments;
	}

	// 4. select_item: click on a product in a product list (classic templates and blocks).
	if ( cfg.selectItem ) {
		d.addEventListener( 'click', function ( e ) {
			var a = e.target && e.target.closest ? e.target.closest( 'a' ) : null;
			if ( ! a || a.closest( '.add_to_cart_button, .wp-block-button, .wc-block-components-product-button' ) ) {
				return;
			}
			var item = a.closest( 'ul.products li.product, .wc-block-product, .wc-block-grid__product' );
			if ( ! item ) {
				return;
			}
			var m = /(?:^|\s)post-(\d+)(?:\s|$)/.exec( item.className || '' );
			var t = item.querySelector( '.woocommerce-loop-product__title, .wp-block-post-title, .wc-block-grid__product-title' );
			var p = { item_name: ( t ? t.textContent : '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 120 ) };
			if ( m ) {
				p.item_id = m[ 1 ];
			}
			track( 'select_item', p );
		}, true );
	}

	// 5. Page context, once the recording has started.
	if ( cfg.context && typeof cfg.context === 'object' && Object.keys( cfg.context ).length ) {
		var current = cfg.context;
		var started = !! ( w.__mpBus && w.__mpBus[ 'mouseplayer:ready' ] );
		var setContext = function () {
			try {
				if ( w.MousePlayer && typeof w.MousePlayer.setContext === 'function' ) {
					w.MousePlayer.setContext( current );
					log( 'context', current.page_type || '', current );
				}
			} catch ( e ) {}
		};
		w.addEventListener( 'mouseplayer:ready', function () {
			started = true;
			setContext();
		} );
		if ( started ) {
			setContext();
		}

		// Variable products: MousePlayer asks for the context again on every change of the variation
		// (variant_id, and with prices switched on the price of the variation).
		if ( cfg.variations && w.jQuery ) {
			var base = cfg.context;
			var change = function ( next ) {
				current = next;
				if ( started ) {
					setContext();
				}
			};
			w.jQuery( d ).on( 'found_variation', 'form.variations_form', function ( e, variation ) {
				if ( ! variation || ! variation.variation_id ) {
					return;
				}
				var next = {};
				for ( var k in base ) {
					if ( Object.prototype.hasOwnProperty.call( base, k ) ) {
						next[ k ] = base[ k ];
					}
				}
				next.variant_id = String( variation.variation_id );
				if ( typeof variation.is_in_stock === 'boolean' ) {
					next.in_stock = variation.is_in_stock;
				}
				if ( cfg.sendValue && typeof variation.display_price === 'number' ) {
					next.price = Math.round( variation.display_price * 100 ) / 100;
				}
				change( next );
			} );
			w.jQuery( d ).on( 'reset_data', 'form.variations_form', function () {
				if ( current !== base ) {
					change( base );
				}
			} );
		}
	}

	// 6. Typing in checkout, address and account forms is not recorded at all - classic and block checkout,
	// login, registration, lost password, account details, addresses and order tracking - and in every
	// masked area. Independent of the masking setting.
	if ( cfg.ignoreTyped ) {
		var ROOTS = [
			'[data-mp-mask]',
			'form.checkout',
			'.wc-block-checkout',
			'.wp-block-woocommerce-checkout',
			'.woocommerce-form-login',
			'.woocommerce-form-register',
			'.woocommerce-ResetPassword',
			'.woocommerce-EditAccountForm',
			'.woocommerce-address-fields',
			'.woocommerce-form-track-order'
		];
		var SEL = ROOTS.map( function ( r ) {
			return r + ' input, ' + r + ' textarea, ' + r + ' select';
		} ).join( ', ' );
		var mark = function ( root ) {
			var list = ( root || d ).querySelectorAll( SEL );
			for ( var i = 0; i < list.length; i++ ) {
				if ( ! list[ i ].hasAttribute( 'data-mp-ignore' ) ) {
					list[ i ].setAttribute( 'data-mp-ignore', '1' );
				}
			}
		};
		var start = function () {
			mark( d );
			if ( typeof w.MutationObserver === 'function' && d.querySelector( ROOTS.join( ', ' ) ) ) {
				var waiting = false;
				new w.MutationObserver( function () {
					if ( waiting ) {
						return;
					}
					waiting = true;
					w.setTimeout( function () {
						waiting = false;
						mark( d );
					}, 50 );
				} ).observe( d.body, { childList: true, subtree: true } );
			}
		};
		// Before the input event: fields that appear between two observer runs.
		d.addEventListener( 'focusin', function ( e ) {
			var el = e.target;
			if ( el && el.matches && el.matches( SEL ) && ! el.hasAttribute( 'data-mp-ignore' ) ) {
				el.setAttribute( 'data-mp-ignore', '1' );
			}
		}, true );
		if ( d.readyState === 'loading' ) {
			d.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	}

	// 7. Masking and typing rules that work with any page builder: the CSS classes mouseplayer-mask and
	// mouseplayer-ignore, product reviewer names, search fields and the selectors from the settings. The elements
	// are marked before the MousePlayer script reads the page, and again when the page changes.
	var maskSel = ( cfg.maskSelectors || [] ).join( ', ' );
	var ignoreSel = ( cfg.ignoreSelectors || [] ).map( function ( r ) {
		return r + ', ' + r + ' input, ' + r + ' textarea, ' + r + ' select';
	} ).join( ', ' );
	var markRules = function () {
		var i, list;
		try {
			if ( maskSel ) {
				list = d.querySelectorAll( maskSel );
				for ( i = 0; i < list.length; i++ ) {
					if ( ! list[ i ].hasAttribute( 'data-mp-mask' ) ) {
						list[ i ].setAttribute( 'data-mp-mask', '1' );
					}
				}
			}
			if ( ignoreSel ) {
				list = d.querySelectorAll( ignoreSel );
				for ( i = 0; i < list.length; i++ ) {
					if ( /^(INPUT|TEXTAREA|SELECT)$/.test( list[ i ].tagName ) && ! list[ i ].hasAttribute( 'data-mp-ignore' ) ) {
						list[ i ].setAttribute( 'data-mp-ignore', '1' );
					}
				}
			}
		} catch ( e ) {}
	};
	if ( maskSel || ignoreSel ) {
		markRules();
		var markLater = false;
		if ( typeof w.MutationObserver === 'function' && d.body ) {
			new w.MutationObserver( function () {
				if ( markLater ) {
					return;
				}
				markLater = true;
				w.setTimeout( function () {
					markLater = false;
					markRules();
				}, 50 );
			} ).observe( d.body, { childList: true, subtree: true } );
		}
		d.addEventListener( 'DOMContentLoaded', markRules );
	}

	// 8. Checkout: shipping and payment choice, checkout errors and the checkout sections as MousePlayer steps.
	var once = {};
	var trackOnce = function ( name, key, params ) {
		if ( once[ name + ':' + key ] ) {
			return;
		}
		once[ name + ':' + key ] = true;
		track( name, params );
	};
	var cleanKey = function ( v ) {
		return String( v || '' ).replace( /[^A-Za-z0-9_:\-]/g, '' ).slice( 0, 60 );
	};
	if ( cfg.shipPay && cfg.isCheckout ) {
		d.addEventListener( 'change', function ( e ) {
			var el = e.target;
			if ( ! el || 'radio' !== el.type || ! el.checked ) {
				return;
			}
			var name = el.name || '';
			if ( 'payment_method' === name || 'radio-control-wc-payment-method-options' === name ) {
				trackOnce( 'add_payment_info', el.value, { payment_type: cleanKey( el.value ) } );
			} else if ( /^shipping_method\[/.test( name ) || /^radio-control-\d+$/.test( name ) ) {
				trackOnce( 'add_shipping_info', el.value, { shipping_tier: cleanKey( el.value ) } );
			}
		}, true );
	}

	// Fields of the checkout that show an error: their names (for example billing_email), never their content
	// and never the text of the error message.
	var errorFields = function () {
		var out = [];
		var list = d.querySelectorAll( '.woocommerce-invalid, .has-error' );
		for ( var i = 0; i < list.length && out.length < 10; i++ ) {
			var field = list[ i ].querySelector( 'input, select, textarea' );
			var key = cleanKey( field ? ( field.name || field.id ) : list[ i ].id );
			if ( key && out.indexOf( key ) === -1 ) {
				out.push( key );
			}
		}
		return out;
	};
	if ( cfg.checkoutError && cfg.isCheckout ) {
		var lastError = 0;
		var reportError = function ( count ) {
			var now = Date.now();
			if ( now - lastError < 1500 ) {
				return;
			}
			lastError = now;
			var fields = errorFields();
			track( 'checkout_error', { errors: Math.max( count, fields.length, 1 ), fields: fields.join( ',' ) } );
		};
		if ( w.jQuery ) {
			w.jQuery( d.body ).on( 'checkout_error', function () {
				w.setTimeout( function () {
					reportError( d.querySelectorAll( '.woocommerce-NoticeGroup-checkout .woocommerce-error li, .woocommerce-error li' ).length );
				}, 0 );
			} );
		}
		// Block checkout: after a click on "Place order", count the error notices and invalid fields.
		d.addEventListener( 'click', function ( e ) {
			var b = e.target && e.target.closest ? e.target.closest( '.wc-block-components-checkout-place-order-button' ) : null;
			if ( ! b ) {
				return;
			}
			w.setTimeout( function () {
				var notices = d.querySelectorAll( '.wc-block-components-notice-banner.is-error, .wc-block-components-validation-error' ).length;
				if ( notices ) {
					reportError( notices );
				}
			}, 1200 );
		}, true );
	}

	// The sections of the checkout as steps of MousePlayer, so that the funnel and the replay show where in the
	// checkout a visitor was: contact, billing, shipping, shipping method, payment.
	if ( cfg.steps && cfg.isCheckout ) {
		var SECTIONS = [
			[ '.wc-block-checkout__contact-fields', 'checkout-contact' ],
			[ '.wc-block-checkout__shipping-option, .woocommerce-shipping-methods', 'checkout-shipping-method' ],
			[ '.wc-block-checkout__shipping-fields, .woocommerce-shipping-fields', 'checkout-shipping' ],
			[ '.wc-block-checkout__billing-fields, .woocommerce-billing-fields', 'checkout-billing' ],
			[ '.wc-block-checkout__payment-method, #payment', 'checkout-payment' ]
		];
		var currentStep = '';
		var setStep = function ( step ) {
			if ( step === currentStep ) {
				return;
			}
			currentStep = step;
			try {
				if ( w.MousePlayer && typeof w.MousePlayer.step === 'function' ) {
					w.MousePlayer.step( step );
				} else {
					( w.mp_q = w.mp_q || [] ).push( [ 'step', step ] );
				}
				log( 'step', step, {} );
			} catch ( e ) {}
		};
		d.addEventListener( 'focusin', function ( e ) {
			var el = e.target;
			if ( ! el || ! el.closest ) {
				return;
			}
			for ( var i = 0; i < SECTIONS.length; i++ ) {
				if ( el.closest( SECTIONS[ i ][ 0 ] ) ) {
					setStep( SECTIONS[ i ][ 1 ] );
					return;
				}
			}
		}, true );
	}

	// 9. Block cart and checkout: coupons and shipping or payment changes run through the Store API without the
	// jQuery events of the classic templates. A change of the cart data fetches the pending events.
	if ( cfg.isCheckout || cfg.isCart ) {
		var watchStore = function () {
			var wpData = w.wp && w.wp.data;
			if ( ! wpData || typeof wpData.subscribe !== 'function' || typeof wpData.select !== 'function' ) {
				return;
			}
			var coupons = null;
			wpData.subscribe( function () {
				try {
					var store = wpData.select( 'wc/store/cart' );
					var cart = store && store.getCartData ? store.getCartData() : null;
					if ( ! cart || ! cart.coupons ) {
						return;
					}
					var now = cart.coupons.map( function ( c ) {
						return c.code;
					} ).join( '|' );
					if ( null !== coupons && now !== coupons ) {
						w.setTimeout( refreshPending, 300 );
					}
					coupons = now;
				} catch ( e ) {}
			} );
		};
		if ( d.readyState === 'complete' ) {
			watchStore();
		} else {
			w.addEventListener( 'load', watchStore );
		}
	}

	// 10. Link the order with its recording: once the recording has started on the checkout page, the session ID
	// of MousePlayer goes to this shop (not to MousePlayer) and is stored with the order when it is placed.
	if ( cfg.link && cfg.link.url && cfg.isCheckout && w.fetch ) {
		var linked = false;
		var linkSession = function () {
			if ( linked || ! w.MousePlayer || typeof w.MousePlayer.getSessionId !== 'function' ) {
				return;
			}
			var sid = String( w.MousePlayer.getSessionId() || '' );
			if ( ! /^[A-Za-z0-9_\-]{8,64}$/.test( sid ) ) {
				return;
			}
			linked = true;
			var body = new w.FormData();
			body.append( 'action', 'mouseplayer_wc_session' );
			body.append( 'nonce', cfg.link.nonce );
			body.append( 'session', sid );
			w.fetch( cfg.link.url, { method: 'POST', body: body, credentials: 'same-origin' } ).catch( function () {} );
			log( 'session link', sid, {} );
		};
		w.addEventListener( 'mouseplayer:ready', linkSession );
		if ( w.__mpBus && w.__mpBus[ 'mouseplayer:ready' ] ) {
			linkSession();
		}
	}

	// 11. Exit risk: MousePlayer estimates when a visitor is about to leave. Themes can react to the DOM event
	// mouseplayer_wc:exit_risk (for example to show help); nothing is sent by this.
	var onExitRisk = function ( data ) {
		if ( typeof w.CustomEvent === 'function' ) {
			d.dispatchEvent( new w.CustomEvent( 'mouseplayer_wc:exit_risk', { detail: data || {} } ) );
		}
	};
	try {
		if ( w.MousePlayer && typeof w.MousePlayer.on === 'function' ) {
			w.MousePlayer.on( 'exit_risk', onExitRisk );
		} else {
			( w.mp_q = w.mp_q || [] ).push( [ 'on', 'exit_risk', onExitRisk ] );
		}
	} catch ( e ) {}

	// 12. For themes and other plugins: mouseplayerWc.track( 'name', { key: value } ). The event waits for the
	// recording (after consent) like the shop events. Names: a-z, 0-9 and _, up to 40 characters; values:
	// text up to 200 characters, numbers or true/false.
	cfg.track = function ( name, params ) {
		if ( typeof name !== 'string' || ! /^[a-z0-9_]{1,40}$/.test( name ) ) {
			return false;
		}
		var clean = {};
		var n = 0;
		for ( var k in params || {} ) {
			if ( Object.prototype.hasOwnProperty.call( params, k ) && /^[a-z0-9_]{1,40}$/.test( k ) && n < 25 ) {
				var v = params[ k ];
				if ( typeof v === 'number' || typeof v === 'boolean' ) {
					clean[ k ] = v;
					n++;
				} else if ( typeof v === 'string' ) {
					clean[ k ] = v.slice( 0, 200 );
					n++;
				}
			}
		}
		track( name, clean );
		return true;
	};
	w.mouseplayerWc = cfg;
}( window, document ) );
