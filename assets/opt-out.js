/**
 * MousePlayer for WooCommerce: the opt-out button (block "MousePlayer opt-out" and shortcode [mouseplayer_opt_out]).
 *
 * A visitor who clicks it is no longer recorded in this browser: the key mouseplayer_wc_opt_out is stored in the
 * local storage of the browser, the MousePlayer script is not loaded on the next pages, and a recording that is
 * running stops at once (consent withdrawn). Clicking again removes the key.
 */
( function ( w, d ) {
	'use strict';

	var KEY = 'mouseplayer_wc_opt_out';

	function isOut() {
		try {
			return '1' === w.localStorage.getItem( KEY );
		} catch ( e ) {
			return false;
		}
	}

	// Some browsers block the local storage (for example with all site data blocked); then the choice cannot be kept.
	function canStore() {
		try {
			w.localStorage.setItem( KEY + '_test', '1' );
			w.localStorage.removeItem( KEY + '_test' );
			return true;
		} catch ( e ) {
			return false;
		}
	}

	function paint( box ) {
		var out = isOut();
		var button = box.querySelector( 'button' );
		var status = box.querySelector( '.mouseplayer-wc-opt-out-status' );
		if ( button ) {
			button.textContent = out ? box.getAttribute( 'data-in' ) : box.getAttribute( 'data-out' );
			button.setAttribute( 'aria-pressed', out ? 'true' : 'false' );
		}
		if ( status ) {
			status.textContent = out ? box.getAttribute( 'data-is-out' ) : box.getAttribute( 'data-is-in' );
		}
		box.classList.toggle( 'is-opted-out', out );
	}

	function toggle( box ) {
		try {
			if ( isOut() ) {
				w.localStorage.removeItem( KEY );
			} else {
				w.localStorage.setItem( KEY, '1' );
				// Stop a recording that is already running on this page.
				( w.mp_q = w.mp_q || [] ).push( [ 'consent', false ] );
			}
		} catch ( e ) {}
		var all = d.querySelectorAll( '.mouseplayer-wc-opt-out' );
		for ( var i = 0; i < all.length; i++ ) {
			paint( all[ i ] );
		}
	}

	function start() {
		var boxes = d.querySelectorAll( '.mouseplayer-wc-opt-out' );
		for ( var i = 0; i < boxes.length; i++ ) {
			( function ( box ) {
				var button = box.querySelector( 'button' );
				if ( ! button ) {
					return;
				}
				if ( ! canStore() ) {
					var status = box.querySelector( '.mouseplayer-wc-opt-out-status' );
					if ( status ) {
						status.textContent = box.getAttribute( 'data-no-storage' ) || '';
					}
					return;
				}
				button.hidden = false;
				button.addEventListener( 'click', function () {
					toggle( box );
				} );
				paint( box );
			}( boxes[ i ] ) );
		}
	}

	if ( d.readyState === 'loading' ) {
		d.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document ) );
