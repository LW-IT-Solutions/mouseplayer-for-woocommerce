/**
 * MousePlayer for WooCommerce: "Show the latest recordings" on the dashboard and the settings page.
 * Nothing is requested before the click; the list is built and escaped by the server of the shop.
 */
( function ( w, d ) {
	'use strict';

	d.addEventListener( 'click', function ( e ) {
		var button = e.target && e.target.closest ? e.target.closest( '.mouseplayer-wc-load-recordings' ) : null;
		if ( ! button || ! w.fetch ) {
			return;
		}
		var box = button.closest( '.mouseplayer-wc-recordings' );
		var out = box ? box.querySelector( '.mouseplayer-wc-recordings-out' ) : null;
		if ( ! box || ! out ) {
			return;
		}
		var label = button.textContent;
		button.disabled = true;
		button.setAttribute( 'aria-busy', 'true' );
		out.setAttribute( 'aria-busy', 'true' );
		button.textContent = button.getAttribute( 'data-busy' ) || label;
		var body = new w.FormData();
		body.append( 'action', 'mouseplayer_wc_recordings' );
		body.append( 'nonce', box.getAttribute( 'data-nonce' ) || '' );
		w.fetch( box.getAttribute( 'data-url' ), { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success || ! json.data ) {
					throw new Error( 'recordings' );
				}
				// The list is built and escaped by the server of the shop (MousePlayer_WC_Replay::recordings_html).
				out.innerHTML = json.data.html;
			} )
			.catch( function () {
				var p = d.createElement( 'p' );
				p.className = 'mouseplayer-wc-rec-error';
				p.textContent = button.getAttribute( 'data-failed' ) || '';
				out.innerHTML = '';
				out.appendChild( p );
			} )
			.then( function () {
				out.removeAttribute( 'aria-busy' );
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
				button.textContent = label;
			} );
	} );
}( window, document ) );
