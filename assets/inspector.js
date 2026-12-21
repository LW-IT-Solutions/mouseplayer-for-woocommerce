/**
 * MousePlayer for WooCommerce: admin bar menu ("Exclude this browser") and the shop inspector.
 *
 * Loaded only for administrators and shop managers. The inspector is a dry run: it shows what the plugin would
 * hand to MousePlayer on this page, without loading anything from MousePlayer and without sending anything.
 */
( function ( w, d, n ) {
	'use strict';

	var KEY = 'mouseplayer_wc_opt_out';
	var bar = w.mouseplayerWcBar || {};

	function isOut() {
		try {
			return '1' === w.localStorage.getItem( KEY );
		} catch ( e ) {
			return false;
		}
	}

	// 1. Admin bar: exclude this browser (team devices). Kept in the local storage of the browser.
	function paintBar() {
		var link = d.querySelector( '#wp-admin-bar-mouseplayer-wc-browser > a' );
		if ( link ) {
			link.textContent = isOut() ? bar.isOut + ' ✓' : bar.goOut;
			link.setAttribute( 'role', 'switch' );
			link.setAttribute( 'aria-checked', isOut() ? 'true' : 'false' );
		}
	}
	d.addEventListener( 'click', function ( e ) {
		var link = e.target && e.target.closest ? e.target.closest( '#wp-admin-bar-mouseplayer-wc-browser > a' ) : null;
		if ( ! link ) {
			return;
		}
		e.preventDefault();
		try {
			if ( isOut() ) {
				w.localStorage.removeItem( KEY );
			} else {
				w.localStorage.setItem( KEY, '1' );
			}
		} catch ( err ) {}
		paintBar();
	} );

	var data = w.mouseplayerWcInspector;
	if ( ! data ) {
		if ( d.readyState === 'loading' ) {
			d.addEventListener( 'DOMContentLoaded', paintBar );
		} else {
			paintBar();
		}
		return;
	}
	var t = data.text || {};

	// 2. The inspector.
	function el( tag, cls, text ) {
		var node = d.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = String( text );
		}
		return node;
	}

	function count( selectors, fields ) {
		var found = [];
		( selectors || [] ).forEach( function ( sel ) {
			try {
				var list = d.querySelectorAll( fields ? sel + ', ' + sel + ' input, ' + sel + ' textarea, ' + sel + ' select' : sel );
				for ( var i = 0; i < list.length; i++ ) {
					if ( ! fields || /^(INPUT|TEXTAREA|SELECT)$/.test( list[ i ].tagName ) ) {
						if ( found.indexOf( list[ i ] ) === -1 ) {
							found.push( list[ i ] );
						}
					}
				}
			} catch ( e ) {}
		} );
		return found;
	}

	// Same rules as the loader (assets/loader.js).
	function browserReason() {
		if ( isOut() ) {
			return 'opt_out';
		}
		if ( data.loader.gpc && true === n.globalPrivacyControl ) {
			return 'gpc';
		}
		if ( data.loader.dnt && ( '1' === n.doNotTrack || '1' === w.doNotTrack || 'yes' === n.doNotTrack ) ) {
			return 'dnt';
		}
		// The same list as assets/loader.js.
		if ( data.loader.bots && ( true === n.webdriver || /bot\b|bot\/|crawl|spider|slurp|headless|lighthouse|pagespeed|ptst\/|facebookexternalhit|embedly|preview|semrush|ahrefs|mj12|petalbot|bingpreview|googleother|google-inspectiontool|python-requests|curl\/|wget\//i.test( n.userAgent || '' ) ) ) {
			return 'bot';
		}
		return '';
	}

	function build() {
		var masked = count( [ '[data-mp-mask]' ].concat( data.mask || [] ) );
		var fieldSel = [ '[data-mp-ignore]' ].concat( data.ignore || [] );
		if ( data.typing ) {
			fieldSel = fieldSel.concat( [ 'form.checkout', '.wc-block-checkout', '.woocommerce-form-login', '.woocommerce-form-register', '.woocommerce-EditAccountForm', '.woocommerce-address-fields', '.woocommerce-form-track-order' ] );
		}
		var ignored = count( fieldSel, true );
		var report = [];

		var open = el( 'button', 'mpwc-insp-open', t.open );
		open.type = 'button';
		open.setAttribute( 'aria-haspopup', 'dialog' );
		open.setAttribute( 'aria-expanded', 'false' );
		open.classList.add( data.recorded ? 'is-on' : 'is-off' );

		var dialog = el( 'div', 'mpwc-insp' );
		dialog.setAttribute( 'role', 'dialog' );
		dialog.setAttribute( 'aria-modal', 'true' );
		dialog.setAttribute( 'aria-labelledby', 'mpwc-insp-title' );
		dialog.hidden = true;

		var head = el( 'div', 'mpwc-insp-head' );
		var title = el( 'h2', '', t.title );
		title.id = 'mpwc-insp-title';
		var close = el( 'button', 'mpwc-insp-close' );
		close.type = 'button';
		close.setAttribute( 'aria-label', t.close );
		close.setAttribute( 'title', t.close );
		close.appendChild( el( 'span', '', '×' ) ).setAttribute( 'aria-hidden', 'true' );
		head.appendChild( title );
		head.appendChild( close );
		dialog.appendChild( head );

		var body = el( 'div', 'mpwc-insp-body' );
		dialog.appendChild( body );

		var verdict = el( 'p', 'mpwc-insp-verdict ' + ( data.recorded ? 'is-on' : 'is-off' ), data.recorded ? t.yes : t.no );
		body.appendChild( verdict );
		body.appendChild( el( 'p', 'mpwc-insp-why', data.reason ) );
		report.push( ( data.recorded ? t.yes : t.no ) + ': ' + data.reason );
		if ( data.own ) {
			body.appendChild( el( 'p', 'mpwc-insp-note', data.own ) );
		}
		body.appendChild( el( 'p', 'mpwc-insp-note', t.dry ) );

		function section( label ) {
			var box = el( 'section', 'mpwc-insp-sec' );
			box.appendChild( el( 'h3', '', label ) );
			body.appendChild( box );
			report.push( '', label );
			return box;
		}

		var b = browserReason();
		var sec = section( t.browser );
		var line = t[ 'b_' + ( b || 'ok' ) ];
		sec.appendChild( el( 'p', b ? 'is-off' : 'is-on', line ) );
		report.push( line );

		sec = section( t.consent );
		sec.appendChild( el( 'p', '', data.consent ) );
		report.push( data.consent );

		sec = section( t.events );
		if ( data.events.length ) {
			var list = el( 'ul', 'mpwc-insp-list' );
			data.events.forEach( function ( ev ) {
				var item = el( 'li' );
				item.appendChild( el( 'code', '', ev.name ) );
				var keys = Object.keys( ev.params || {} );
				var txt = keys.map( function ( k ) {
					return k + ': ' + ev.params[ k ];
				} ).join( ', ' );
				item.appendChild( el( 'span', '', ' ' + txt ) );
				list.appendChild( item );
				report.push( ev.name + ' ' + txt );
			} );
			sec.appendChild( list );
		} else {
			sec.appendChild( el( 'p', '', t.no_events ) );
			report.push( t.no_events );
		}

		sec = section( t.context );
		var ctxKeys = Object.keys( data.context || {} );
		if ( ctxKeys.length ) {
			var dl = el( 'dl', 'mpwc-insp-dl' );
			ctxKeys.forEach( function ( k ) {
				dl.appendChild( el( 'dt', '', k ) );
				dl.appendChild( el( 'dd', '', String( data.context[ k ] ) ) );
				report.push( k + ': ' + data.context[ k ] );
			} );
			sec.appendChild( dl );
		} else {
			sec.appendChild( el( 'p', '', t.no_context ) );
		}

		function highlighter( label, nodes, cls ) {
			var box = section( label + ': ' + nodes.length );
			report.push( String( nodes.length ) );
			if ( ! nodes.length ) {
				return;
			}
			var id = 'mpwc-insp-' + cls;
			var lab = el( 'label', 'mpwc-insp-toggle' );
			var box2 = el( 'input' );
			box2.type = 'checkbox';
			box2.id = id;
			box2.addEventListener( 'change', function () {
				nodes.forEach( function ( node ) {
					node.classList.toggle( 'mpwc-insp-' + cls + '-on', box2.checked );
				} );
			} );
			lab.appendChild( box2 );
			lab.appendChild( d.createTextNode( ' ' + t.show ) );
			box.appendChild( lab );
		}
		highlighter( t.masked, masked, 'mask' );
		highlighter( t.ignored, ignored, 'ignore' );

		sec = section( t.roles );
		if ( ! Object.keys( data.roles || {} ).length ) {
			sec.appendChild( el( 'p', '', t.roles_off ) );
			report.push( t.roles_off );
		}
		var roleList = el( 'ul', 'mpwc-insp-roles' );
		Object.keys( data.roles || {} ).forEach( function ( role ) {
			var num = 0;
			try {
				num = d.querySelectorAll( data.roles[ role ] ).length;
			} catch ( e ) {}
			if ( num ) {
				var li = el( 'li' );
				li.appendChild( el( 'code', '', role ) );
				li.appendChild( el( 'span', '', ' ' + num ) );
				roleList.appendChild( li );
				report.push( role + ': ' + num );
			}
		} );
		if ( roleList.children.length ) {
			sec.appendChild( roleList );
		} else if ( Object.keys( data.roles || {} ).length ) {
			sec.appendChild( el( 'p', '', t.no_roles ) );
			report.push( t.no_roles );
		}

		var foot = el( 'div', 'mpwc-insp-foot' );
		var copy = el( 'button', 'mpwc-insp-btn', t.copy );
		copy.type = 'button';
		var status = el( 'span', 'mpwc-insp-status' );
		status.setAttribute( 'role', 'status' );
		var settings = el( 'a', 'mpwc-insp-btn', t.settings );
		settings.href = data.settings;
		foot.appendChild( copy );
		foot.appendChild( settings );
		foot.appendChild( status );
		dialog.appendChild( foot );

		copy.addEventListener( 'click', function () {
			var text = t.title + '\n' + w.location.pathname + '\n\n' + report.join( '\n' );
			if ( n.clipboard && n.clipboard.writeText ) {
				n.clipboard.writeText( text ).then( function () {
					status.textContent = t.copied;
				}, function () {
					status.textContent = t.copyFailed || '';
				} );
			} else {
				status.textContent = t.copyFailed || '';
			}
		} );

		var last = null;
		function focusables() {
			return dialog.querySelectorAll( 'button, a[href], input, select, textarea, summary' );
		}
		function show() {
			last = d.activeElement;
			dialog.hidden = false;
			open.setAttribute( 'aria-expanded', 'true' );
			close.focus();
		}
		function hide() {
			dialog.hidden = true;
			open.setAttribute( 'aria-expanded', 'false' );
			// Opened by the page itself (no button pressed): focus goes to the button that opens it again.
			( last && last !== d.body && d.contains( last ) ? last : open ).focus();
		}
		open.addEventListener( 'click', show );
		close.addEventListener( 'click', hide );
		dialog.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				hide();
			} else if ( 'Tab' === e.key ) {
				var f = focusables();
				if ( ! f.length ) {
					return;
				}
				if ( e.shiftKey && d.activeElement === f[ 0 ] ) {
					e.preventDefault();
					f[ f.length - 1 ].focus();
				} else if ( ! e.shiftKey && d.activeElement === f[ f.length - 1 ] ) {
					e.preventDefault();
					f[ 0 ].focus();
				}
			}
		} );

		d.body.appendChild( open );
		d.body.appendChild( dialog );
		paintBar();
		show();
	}

	if ( d.readyState === 'complete' ) {
		build();
	} else {
		w.addEventListener( 'load', build );
	}
}( window, document, navigator ) );
