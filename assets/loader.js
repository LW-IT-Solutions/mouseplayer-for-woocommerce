/**
 * MousePlayer for WooCommerce: decides in the browser whether the MousePlayer script is loaded at all.
 *
 * These decisions depend on the browser, not on the page, so they are made here and not on the server: a page
 * cache would otherwise hand one visitor's decision to the next. The script address is fixed.
 *
 * Not loaded when
 * - the visitor has opted out in this browser (local storage key mouseplayer_wc_opt_out, set only by the
 *   opt-out button or the admin bar of a team member),
 * - the browser sends Global Privacy Control (setting "Respect Global Privacy Control", on by default),
 * - the browser sends Do Not Track (setting "Respect Do Not Track", off by default),
 * - the browser is an automated one: a crawler, a link preview or a test robot (setting "Skip bots", on).
 */
( function ( w, d, n ) {
	'use strict';

	var SRC = 'https://www.mouseplayer.com/mp.js';
	var OPT_OUT = 'mouseplayer_wc_opt_out';
	// Keep in step with assets/inspector.js.
	var BOTS = /bot\b|bot\/|crawl|spider|slurp|headless|lighthouse|pagespeed|ptst\/|facebookexternalhit|embedly|preview|semrush|ahrefs|mj12|petalbot|bingpreview|googleother|google-inspectiontool|python-requests|curl\/|wget\//i;
	var cfg = w.mouseplayerWcLoader || {};
	var state = { reason: '', loaded: false };

	function optedOut() {
		try {
			return !! ( w.localStorage && '1' === w.localStorage.getItem( OPT_OUT ) );
		} catch ( e ) {
			return false;
		}
	}

	// Why the script is not loaded in this browser, or '' if it may be loaded.
	function reason( settings ) {
		var c = settings || cfg;
		if ( optedOut() ) {
			return 'opt_out';
		}
		if ( c.gpc && true === n.globalPrivacyControl ) {
			return 'gpc';
		}
		if ( c.dnt && ( '1' === n.doNotTrack || '1' === w.doNotTrack || 'yes' === n.doNotTrack ) ) {
			return 'dnt';
		}
		if ( c.bots && ( true === n.webdriver || BOTS.test( n.userAgent || '' ) ) ) {
			return 'bot';
		}
		return '';
	}

	function load() {
		if ( state.loaded ) {
			return state.reason;
		}
		state.reason = reason();
		if ( state.reason ) {
			return state.reason;
		}
		state.loaded = true;
		var j = d.createElement( 'script' );
		j.async = true;
		j.src = SRC;
		j.id = 'mouseplayer-mp-js';
		( d.head || d.documentElement ).appendChild( j );
		return '';
	}

	load.state = state;
	load.reason = reason;
	w.mouseplayerWcLoad = load;

	// The blocked snippet of a consent tool calls mouseplayerWcLoad(); if it ran before this file, it left a flag.
	if ( cfg.auto || w.mouseplayerWcPending ) {
		load();
	}
}( window, document, navigator ) );
