/**
 * MousePlayer for WooCommerce settings: show the consent tool list only for the blocking option,
 * keep the funnel diagram in step with the event checkboxes (a click on a step switches it), check
 * the Channel ID format while typing, show that the connection check is running, and keep the
 * consent time line, the masking preview, the event example, the role counter and the data flow in step
 * with the form. It runs the connection check without reloading the page (only on click, through
 * admin-ajax.php of this site), asks for confirmation in its own dialog, copies the setup summary and
 * keeps only the Channel ID when the whole MousePlayer snippet is pasted.
 */
( function ( d ) {
	'use strict';

	function update() {
		var row = d.querySelector( 'tr.mouseplayer-wc-cmp-row' );
		var checked = d.querySelector( 'input[name="mouseplayer_wc_settings[consent_mode]"]:checked' );
		if ( row ) {
			row.hidden = ! checked || checked.value !== 'cmp_block';
		}
	}

	// Funnel diagram: one bar per event checkbox.
	function funnel() {
		var steps = d.querySelectorAll( '.mouseplayer-wc-funnel li[data-step]' );
		var on = 0;
		for ( var i = 0; i < steps.length; i++ ) {
			var box = d.getElementById( 'mouseplayer_wc_' + steps[ i ].getAttribute( 'data-step' ) );
			var active = !! ( box && box.checked );
			on += active ? 1 : 0;
			steps[ i ].classList.toggle( 'is-on', active );
			steps[ i ].classList.toggle( 'is-off', ! active );
			var bar = steps[ i ].querySelector( 'button' );
			if ( bar ) {
				bar.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
			}
		}
		var sum = d.getElementById( 'mouseplayer-wc-funnel-summary' );
		if ( sum && sum.getAttribute( 'data-text' ) ) {
			sum.textContent = sum.getAttribute( 'data-text' ).replace( '%1$d', on ).replace( '%2$d', steps.length );
		}
	}

	// Consent time line: when the script loads and when recording starts.
	var line = d.getElementById( 'mouseplayer-wc-timeline' );
	function timeline() {
		var checked = d.querySelector( 'input[name="mouseplayer_wc_settings[consent_mode]"]:checked' );
		if ( ! line || ! checked ) {
			return;
		}
		line.setAttribute( 'data-mode', checked.value );
		var text = d.getElementById( 'mouseplayer-wc-tl-text' );
		var sentence = text ? text.getAttribute( 'data-' + checked.value.replace( /_/g, '-' ) ) : '';
		if ( text && sentence ) {
			text.textContent = sentence;
		}
	}

	// Masking preview and event example follow their checkboxes.
	function flag( id ) {
		var box = d.getElementById( 'mouseplayer_wc_' + id );
		return !! ( box && box.checked );
	}
	function previews() {
		var mask = d.getElementById( 'mouseplayer-wc-mask' );
		if ( mask ) {
			mask.classList.toggle( 'mask-checkout', flag( 'mask_checkout' ) );
			mask.classList.toggle( 'mask-cart', flag( 'mask_cart' ) );
			mask.classList.toggle( 'ignore-typing', flag( 'ignore_typing' ) );
		}
		var more = d.getElementById( 'mouseplayer-wc-mask-more' );
		if ( more ) {
			var items = more.querySelectorAll( 'li[data-need]' );
			for ( var m = 0; m < items.length; m++ ) {
				var need = items[ m ].getAttribute( 'data-need' );
				if ( 'mask_selectors' === need ) {
					var area = d.getElementById( 'mouseplayer_wc_mask_selectors' );
					var lines = area ? area.value.split( /\r?\n/ ).filter( function ( l ) {
						return l.trim() !== '';
					} ).length : 0;
					items[ m ].hidden = ! lines;
					var span = items[ m ].querySelector( 'span:not(.dashicons)' );
					if ( span && items[ m ].getAttribute( 'data-text' ) ) {
						span.textContent = items[ m ].getAttribute( 'data-text' ).replace( '%s', Math.min( lines, 30 ) );
					}
				} else {
					items[ m ].hidden = ! flag( need );
				}
			}
		}
		var load = d.getElementById( 'mouseplayer-wc-payload' );
		if ( load ) {
			load.classList.toggle( 'send-value', flag( 'send_value' ) );
			load.classList.toggle( 'send-context', flag( 'send_context' ) );
		}
	}

	// Accounts that are never recorded: the sum of the excluded roles.
	var roleText = d.getElementById( 'mouseplayer-wc-roles-text' );
	function roles() {
		var meter = roleText ? roleText.closest( '.mouseplayer-wc-roles-meter' ) : null;
		if ( ! meter ) {
			return;
		}
		var total = parseInt( meter.getAttribute( 'data-total' ), 10 ) || 0;
		var sum = 0;
		var boxes = d.querySelectorAll( '.mouseplayer-wc-role input[data-count]' );
		for ( var i = 0; i < boxes.length; i++ ) {
			if ( boxes[ i ].checked ) {
				sum += parseInt( boxes[ i ].getAttribute( 'data-count' ), 10 ) || 0;
			}
		}
		sum = Math.min( sum, total );
		var fill = meter.querySelector( '.mouseplayer-wc-meter-fill' );
		if ( fill ) {
			fill.style.width = ( total ? Math.round( sum / total * 100 ) : 0 ) + '%';
		}
		var nf = window.Intl && Intl.NumberFormat ? new Intl.NumberFormat( d.documentElement.lang || undefined ) : null;
		roleText.textContent = roleText.getAttribute( 'data-text' )
			.replace( '%1$s', nf ? nf.format( sum ) : sum )
			.replace( '%2$s', nf ? nf.format( total ) : total );
	}

	d.addEventListener( 'change', function ( e ) {
		if ( ! e.target ) {
			return;
		}
		if ( e.target.name === 'mouseplayer_wc_settings[consent_mode]' ) {
			update();
			timeline();
		}
		if ( /^mouseplayer_wc_ev_/.test( e.target.id || '' ) ) {
			funnel();
		}
		if ( /^mouseplayer_wc_(mask_checkout|mask_cart|ignore_typing|send_value|send_context|mask_reviews|ignore_search_typing|mask_selectors)$/.test( e.target.id || '' ) ) {
			previews();
		}
		if ( e.target.closest && e.target.closest( '.mouseplayer-wc-role' ) ) {
			roles();
		}
	} );
	update();
	funnel();
	timeline();
	previews();
	roles();
	var selectorArea = d.getElementById( 'mouseplayer_wc_mask_selectors' );
	if ( selectorArea ) {
		selectorArea.addEventListener( 'input', previews );
	}

	// A click on a funnel step switches its checkbox (buttons are disabled without JavaScript).
	var bars = d.querySelectorAll( '.mouseplayer-wc-funnel li[data-step] button' );
	for ( var b = 0; b < bars.length; b++ ) {
		bars[ b ].disabled = false;
		bars[ b ].addEventListener( 'click', function () {
			var box = d.getElementById( 'mouseplayer_wc_' + this.parentNode.getAttribute( 'data-step' ) );
			if ( box ) {
				box.checked = ! box.checked;
				box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		} );
	}

	// One tooltip at a time: the step of the latest pointer or keyboard move. Leaving with the
	// pointer falls back to the focused step, leaving with the focus to the step under the pointer.
	// Esc hides it (WCAG 1.4.13) until the pointer or focus moves to another step.
	var tipList = d.querySelector( '.mouseplayer-wc-funnel' );
	if ( tipList ) {
		var hovered = null;
		var focused = null;
		var showTip = function ( li ) {
			var items = tipList.querySelectorAll( 'li[data-step]' );
			for ( var t = 0; t < items.length; t++ ) {
				items[ t ].classList.toggle( 'tip-on', items[ t ] === li );
			}
		};
		var stepOf = function ( el ) {
			return el && el.closest ? el.closest( 'li[data-step]' ) : null;
		};
		tipList.classList.add( 'has-tips' );
		tipList.addEventListener( 'mouseover', function ( e ) {
			var li = stepOf( e.target );
			if ( li && li !== hovered ) {
				hovered = li;
				showTip( li );
			}
		} );
		tipList.addEventListener( 'mouseleave', function () {
			hovered = null;
			showTip( focused );
		} );
		tipList.addEventListener( 'focusin', function ( e ) {
			focused = stepOf( e.target );
			showTip( focused );
		} );
		tipList.addEventListener( 'focusout', function () {
			focused = null;
			showTip( hovered );
		} );
		tipList.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				showTip( null );
			}
		} );
	}

	// The funnel bars grow once when they come into view (not with reduced motion).
	var funnelBox = d.querySelector( '.mouseplayer-wc-funnel' );
	var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	if ( funnelBox && ! still && 'IntersectionObserver' in window ) {
		funnelBox.classList.add( 'is-waiting' );
		var seen = new IntersectionObserver( function ( entries ) {
			if ( entries[ 0 ].isIntersecting ) {
				funnelBox.classList.remove( 'is-waiting' );
				funnelBox.classList.add( 'is-growing' );
				seen.disconnect();
			}
		}, { threshold: 0.3 } );
		seen.observe( funnelBox );
	}

	// Channel ID: the same rule as on saving (letters, digits, - and _, 4 to 64 characters).
	var ch = d.getElementById( 'mouseplayer_wc_channel_id' );
	var note = d.getElementById( 'mouseplayer_wc_channel_check' );
	if ( ch && note ) {
		var check = function () {
			var v = ch.value.trim();
			var bad = v !== '' && ! /^[A-Za-z0-9_-]{4,64}$/.test( v );
			note.textContent = bad ? note.getAttribute( 'data-bad' ) : '';
			ch.setAttribute( 'aria-invalid', bad ? 'true' : 'false' );
			ch.classList.toggle( 'mouseplayer-wc-invalid', bad );
		};
		ch.addEventListener( 'input', check );
		check();
	}

	// Connection check: the request runs on the server and can take some seconds.
	var cfg = window.mouseplayerWcAdmin || {};
	var txt = cfg.text || {};
	var still2 = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	// ---------------------------------------------------------------
	// Own modal dialog (no browser dialogs): Enter confirms, Esc
	// cancels, focus stays inside, focus returns afterwards.
	// ---------------------------------------------------------------
	function modal( message, confirmLabel, danger, onConfirm ) {
		var back = d.createElement( 'div' );
		back.className = 'mouseplayer-wc-modal-back';
		var box = d.createElement( 'div' );
		box.className = 'mouseplayer-wc-modal';
		box.setAttribute( 'role', 'dialog' );
		box.setAttribute( 'aria-modal', 'true' );
		var id = 'mouseplayer-wc-modal-text';
		box.setAttribute( 'aria-labelledby', id );
		var p = d.createElement( 'p' );
		p.id = id;
		p.textContent = message;
		var row = d.createElement( 'div' );
		row.className = 'mouseplayer-wc-modal-actions';
		var cancel = d.createElement( 'button' );
		cancel.type = 'button';
		cancel.className = 'button';
		cancel.textContent = txt.cancel || 'Cancel';
		var ok = d.createElement( 'button' );
		ok.type = 'button';
		ok.className = 'button button-primary' + ( danger ? ' mouseplayer-wc-danger-primary' : '' );
		ok.textContent = confirmLabel;
		row.appendChild( cancel );
		row.appendChild( ok );
		box.appendChild( p );
		box.appendChild( row );
		back.appendChild( box );
		var before = d.activeElement;
		d.body.appendChild( back );
		var close = function () {
			d.removeEventListener( 'keydown', keys, true );
			back.parentNode.removeChild( back );
			if ( before && before.focus ) {
				before.focus();
			}
		};
		var keys = function ( e ) {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				close();
			} else if ( e.key === 'Enter' && e.target !== cancel ) {
				e.preventDefault();
				close();
				onConfirm();
			} else if ( e.key === 'Tab' ) {
				var first = cancel;
				var last = ok;
				if ( e.shiftKey && d.activeElement === first ) {
					e.preventDefault();
					last.focus();
				} else if ( ! e.shiftKey && d.activeElement === last ) {
					e.preventDefault();
					first.focus();
				} else if ( d.activeElement !== first && d.activeElement !== last ) {
					e.preventDefault();
					first.focus();
				}
			}
		};
		d.addEventListener( 'keydown', keys, true );
		cancel.addEventListener( 'click', close );
		ok.addEventListener( 'click', function () {
			close();
			onConfirm();
		} );
		back.addEventListener( 'mousedown', function ( e ) {
			if ( e.target === back ) {
				close();
			}
		} );
		( danger ? cancel : ok ).focus();
	}

	var confirmForms = d.querySelectorAll( 'form[data-confirm]' );
	for ( var cf = 0; cf < confirmForms.length; cf++ ) {
		confirmForms[ cf ].addEventListener( 'submit', function ( e ) {
			var f = this;
			if ( f.getAttribute( 'data-confirmed' ) === '1' ) {
				return;
			}
			e.preventDefault();
			modal( f.getAttribute( 'data-confirm' ), f.getAttribute( 'data-confirm-button' ) || 'OK', f.getAttribute( 'data-danger' ) === '1', function () {
				f.setAttribute( 'data-confirmed', '1' );
				HTMLFormElement.prototype.submit.call( f );
			} );
		} );
	}

	// ---------------------------------------------------------------
	// Copy buttons.
	// ---------------------------------------------------------------
	var copyButtons = d.querySelectorAll( '.mouseplayer-wc-copy[data-copy]' );
	for ( var cb = 0; cb < copyButtons.length; cb++ ) {
		copyButtons[ cb ].addEventListener( 'click', function () {
			var btn = this;
			var src = d.getElementById( btn.getAttribute( 'data-copy' ) );
			if ( ! src ) {
				return;
			}
			var value = src.value !== undefined ? src.value : src.textContent;
			var done = function ( good ) {
				var old = btn.getAttribute( 'data-label' ) || btn.lastChild.textContent;
				btn.setAttribute( 'data-label', old );
				btn.lastChild.textContent = good ? ( txt.copied || 'Copied' ) : old;
				btn.classList.toggle( 'is-copied', good );
				if ( ! good ) {
					src.focus();
					if ( src.select ) {
						src.select();
					}
					var hint = btn.parentNode.querySelector( '.mouseplayer-wc-copy-hint' ) || d.createElement( 'span' );
					hint.className = 'description mouseplayer-wc-copy-hint';
					hint.textContent = txt.copyFailed || '';
					btn.parentNode.appendChild( hint );
				}
				window.setTimeout( function () {
					btn.lastChild.textContent = old;
					btn.classList.remove( 'is-copied' );
				}, 1800 );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( value ).then( function () {
					done( true );
				}, function () {
					done( false );
				} );
			} else {
				done( false );
			}
		} );
	}

	// ---------------------------------------------------------------
	// Pasting the whole MousePlayer snippet into the Channel ID field
	// (or the meta element into the token field) keeps only the value.
	// ---------------------------------------------------------------
	function pasteInto( input, patterns, message, after ) {
		if ( ! input ) {
			return;
		}
		input.addEventListener( 'paste', function ( e ) {
			var data = ( e.clipboardData || window.clipboardData );
			var text = data ? String( data.getData( 'text' ) || '' ) : '';
			for ( var i = 0; i < patterns.length; i++ ) {
				var m = patterns[ i ].exec( text );
				if ( m && m[ 1 ] && m[ 1 ] !== text.trim() ) {
					e.preventDefault();
					input.value = m[ 1 ];
					input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					if ( after ) {
						after( message );
					}
					return;
				}
			}
		} );
	}
	pasteInto( ch, [
		/channel['"]?\s*:\s*['"]([A-Za-z0-9_-]{4,64})['"]/,
		/mp_channelid\s*=\s*['"]([A-Za-z0-9_-]{4,64})['"]/,
		/[?&]channel=([A-Za-z0-9_-]{4,64})/
	], txt.fromSnippet, function ( msg ) {
		if ( note ) {
			note.textContent = msg || '';
			note.classList.add( 'is-good' );
		}
	} );
	var tokenField = d.getElementById( 'mouseplayer_wc_verify_token' );
	pasteInto( tokenField, [ /(mp-verify-[a-f0-9]{32})/ ], txt.fromMeta, function ( msg ) {
		var hint = tokenField.parentNode.querySelector( '.mouseplayer-wc-field-check' ) || d.createElement( 'p' );
		hint.className = 'mouseplayer-wc-field-check is-good';
		hint.setAttribute( 'aria-live', 'polite' );
		hint.textContent = msg || '';
		tokenField.parentNode.insertBefore( hint, tokenField.nextSibling );
	} );

	// ---------------------------------------------------------------
	// Unsaved changes: the save bar says so, and leaving the page asks.
	// ---------------------------------------------------------------
	var settingsForm = d.querySelector( '.mouseplayer-wc-form' );
	var saveState = d.querySelector( '.mouseplayer-wc-savestate' );
	var dirty = false;
	if ( settingsForm ) {
		var markDirty = function ( e ) {
			if ( ! e.target || ! e.target.name || e.target.name.indexOf( 'mouseplayer_wc_settings[' ) !== 0 ) {
				return;
			}
			if ( ! dirty ) {
				dirty = true;
				settingsForm.classList.add( 'is-dirty' );
				if ( d.title.indexOf( '• ' ) !== 0 ) {
					d.title = '• ' + d.title;
				}
				if ( saveState ) {
					saveState.textContent = txt.unsaved || '';
				}
			}
		};
		settingsForm.addEventListener( 'input', markDirty );
		settingsForm.addEventListener( 'change', markDirty );
		settingsForm.addEventListener( 'submit', function () {
			dirty = false;
		} );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	// ---------------------------------------------------------------
	// Where data goes: follows the form.
	// ---------------------------------------------------------------
	var flowBox = d.getElementById( 'mouseplayer-wc-flow' );
	function flowUpdate() {
		if ( ! flowBox ) {
			return;
		}
		var channel = ch ? ch.value.trim() !== '' : true;
		var mode = d.querySelector( 'input[name="mouseplayer_wc_settings[consent_mode]"]:checked' );
		var events = d.querySelectorAll( 'input[id^="mouseplayer_wc_ev_"]:checked' ).length > 0;
		flowBox.classList.toggle( 'is-on', flag( 'enabled' ) && channel );
		flowBox.classList.toggle( 'is-blocking', !! mode && mode.value === 'cmp_block' );
		flowBox.classList.toggle( 'has-events', events );
		flowBox.classList.toggle( 'has-context', flag( 'send_context' ) );
	}
	d.addEventListener( 'change', flowUpdate );
	if ( ch ) {
		ch.addEventListener( 'input', flowUpdate );
	}

	// ---------------------------------------------------------------
	// Setup score counts up once.
	// ---------------------------------------------------------------
	var scoreNum = d.querySelector( '.mouseplayer-wc-score-num strong[data-count]' );
	var scoreBox = d.querySelector( '.mouseplayer-wc-score' );
	if ( scoreNum && scoreBox && ! still2 && window.requestAnimationFrame ) {
		var target = parseInt( scoreNum.getAttribute( 'data-count' ), 10 ) || 0;
		var t0 = null;
		scoreBox.classList.add( 'is-counting' );
		var step = function ( ts ) {
			if ( t0 === null ) {
				t0 = ts;
			}
			var k = Math.min( 1, ( ts - t0 ) / 900 );
			var eased = 1 - Math.pow( 1 - k, 3 );
			scoreNum.textContent = String( Math.round( target * eased ) );
			if ( k < 1 ) {
				window.requestAnimationFrame( step );
			} else {
				scoreBox.classList.remove( 'is-counting' );
			}
		};
		window.requestAnimationFrame( step );
	}

	// ---------------------------------------------------------------
	// Connection check without reload, with the steps it goes through.
	// Falls back to the normal form post if the request fails.
	// ---------------------------------------------------------------
	var form = d.querySelector( '.mouseplayer-wc-check-form' );
	var result = d.getElementById( 'mouseplayer-wc-check-result' );
	if ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			var b = form.querySelector( '[type=submit]' );
			if ( ! b || ! b.getAttribute( 'data-busy' ) ) {
				return;
			}
			var busy = function () {
				b.setAttribute( 'data-label', b.value );
				b.value = b.getAttribute( 'data-busy' );
				b.classList.add( 'mouseplayer-wc-busy' );
				b.setAttribute( 'aria-disabled', 'true' );
				form.setAttribute( 'aria-busy', 'true' );
			};
			if ( form.getAttribute( 'data-classic' ) === '1' || ! window.fetch || ! cfg.ajaxUrl || ! result ) {
				busy();
				window.setTimeout( function () {
					b.disabled = true;
				}, 0 );
				return;
			}
			e.preventDefault();
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			busy();
			var list = d.createElement( 'ol' );
			list.className = 'mouseplayer-wc-checking';
			var steps = ( txt.steps || [] );
			for ( var i = 0; i < steps.length; i++ ) {
				var li = d.createElement( 'li' );
				li.textContent = steps[ i ];
				li.style.setProperty( '--i', i );
				list.appendChild( li );
			}
			result.innerHTML = '';
			result.appendChild( list );
			var started = Date.now();
			var body = new window.FormData();
			body.append( 'action', 'mouseplayer_wc_check' );
			body.append( '_ajax_nonce', cfg.nonce || '' );
			window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( json ) {
					if ( ! json || ! json.success || ! json.data ) {
						throw new Error( 'check' );
					}
					var wait = still2 ? 0 : Math.max( 0, 1200 - ( Date.now() - started ) );
					var marks = json.data.statuses || [];
					var items = list.querySelectorAll( 'li' );
					for ( var j = 0; j < items.length; j++ ) {
						items[ j ].className = 'is-' + ( marks[ j ] || 'skip' );
					}
					window.setTimeout( function () {
						result.innerHTML = json.data.html;
						b.value = b.getAttribute( 'data-label' ) || b.value;
						b.classList.remove( 'mouseplayer-wc-busy' );
						b.removeAttribute( 'aria-disabled' );
						form.removeAttribute( 'aria-busy' );
						var tile = d.querySelector( '.mouseplayer-wc-tile[data-tile="connection"]' );
						if ( tile && json.data.tile ) {
							var holder = d.createElement( 'div' );
							holder.innerHTML = json.data.tile;
							if ( holder.firstElementChild ) {
								tile.parentNode.replaceChild( holder.firstElementChild, tile );
							}
						}
						result.classList.add( 'is-fresh' );
					}, wait );
				} )
				.catch( function () {
					result.textContent = txt.checkFailed || '';
					form.setAttribute( 'data-classic', '1' );
					form.removeAttribute( 'aria-busy' );
					window.setTimeout( function () {
						HTMLFormElement.prototype.submit.call( form );
					}, 900 );
				} );
		} );
	}

	// ---------------------------------------------------------------
	// Toasts: short messages in a live region of the plugin.
	// ---------------------------------------------------------------
	var toastBox = d.createElement( 'div' );
	toastBox.className = 'mouseplayer-wc-toasts';
	toastBox.setAttribute( 'role', 'status' );
	toastBox.setAttribute( 'aria-live', 'polite' );
	d.body.appendChild( toastBox );
	function toast( message ) {
		if ( ! message ) {
			return;
		}
		var item = d.createElement( 'div' );
		item.className = 'mouseplayer-wc-toast';
		item.textContent = message;
		toastBox.appendChild( item );
		window.setTimeout( function () {
			item.classList.add( 'is-leaving' );
			window.setTimeout( function () {
				if ( item.parentNode ) {
					item.parentNode.removeChild( item );
				}
			}, 300 );
		}, 3200 );
	}

	// ---------------------------------------------------------------
	// Save bar: which settings changed since the page was loaded.
	// ---------------------------------------------------------------
	function settingKey( name ) {
		var m = /^mouseplayer_wc_settings\[([a-z_]+)\]/.exec( name || '' );
		return m ? m[ 1 ] : '';
	}
	function snapshot() {
		var out = {};
		if ( ! settingsForm ) {
			return out;
		}
		var fields = settingsForm.querySelectorAll( 'input, select, textarea' );
		for ( var i = 0; i < fields.length; i++ ) {
			var f = fields[ i ];
			var key = settingKey( f.name );
			if ( ! key || 'api_key' === key ) {
				continue;
			}
			var v;
			if ( 'checkbox' === f.type || 'radio' === f.type ) {
				v = f.checked ? f.value : '';
				if ( 'radio' === f.type && ! f.checked ) {
					continue;
				}
			} else {
				v = f.value;
			}
			out[ key ] = ( out[ key ] === undefined ? '' : out[ key ] + '|' ) + v;
		}
		return out;
	}
	var initial = snapshot();
	function changedKeys() {
		var now = snapshot();
		var keys = [];
		Object.keys( now ).concat( Object.keys( initial ) ).forEach( function ( k ) {
			if ( keys.indexOf( k ) === -1 && now[ k ] !== initial[ k ] ) {
				keys.push( k );
			}
		} );
		return keys;
	}
	function saveBar() {
		if ( ! saveState || ! dirty ) {
			return;
		}
		var keys = changedKeys();
		if ( ! keys.length ) {
			dirty = false;
			settingsForm.classList.remove( 'is-dirty' );
			if ( d.title.indexOf( '• ' ) === 0 ) {
				d.title = d.title.slice( 2 );
			}
			saveState.textContent = txt.saved || '';
			return;
		}
		var labels = cfg.labels || {};
		saveState.textContent = ( txt.unsaved || '' ) + ': ' + keys.map( function ( k ) {
			return labels[ k ] || k;
		} ).slice( 0, 6 ).join( ', ' ) + ( keys.length > 6 ? ', …' : '' );
	}
	if ( settingsForm ) {
		settingsForm.addEventListener( 'change', function () {
			window.setTimeout( saveBar, 0 );
		} );
		settingsForm.addEventListener( 'input', function () {
			window.setTimeout( saveBar, 0 );
		} );
	}

	// Ctrl+S / Cmd+S saves the settings.
	d.addEventListener( 'keydown', function ( e ) {
		if ( settingsForm && ( e.ctrlKey || e.metaKey ) && ! e.altKey && ( 's' === e.key || 'S' === e.key ) && ! d.querySelector( '.mouseplayer-wc-modal' ) ) {
			e.preventDefault();
			var submit = settingsForm.querySelector( '[type=submit]' );
			if ( settingsForm.requestSubmit ) {
				settingsForm.requestSubmit( submit || undefined );
			} else if ( submit ) {
				submit.click();
			}
		}
	} );

	// ---------------------------------------------------------------
	// Search: shows only the settings rows that contain the words.
	// ---------------------------------------------------------------
	var search = d.getElementById( 'mouseplayer-wc-search' );
	var searchResult = d.getElementById( 'mouseplayer-wc-search-result' );
	function runSearch() {
		var q = search.value.trim().toLowerCase();
		var rows = d.querySelectorAll( '.mouseplayer-wc-section .form-table tr' );
		var found = 0;
		for ( var i = 0; i < rows.length; i++ ) {
			var hit = ! q || rows[ i ].textContent.toLowerCase().indexOf( q ) !== -1;
			rows[ i ].classList.toggle( 'mouseplayer-wc-search-hidden', ! hit );
			rows[ i ].classList.toggle( 'mouseplayer-wc-search-hit', !! q && hit );
			found += q && hit ? 1 : 0;
		}
		var sections = d.querySelectorAll( '.mouseplayer-wc-section' );
		for ( var j = 0; j < sections.length; j++ ) {
			var any = sections[ j ].querySelector( '.form-table tr:not(.mouseplayer-wc-search-hidden)' );
			sections[ j ].classList.toggle( 'mouseplayer-wc-search-hidden', !! q && ! any );
			if ( q && any ) {
				sections[ j ].classList.remove( 'is-collapsed' );
			}
		}
		d.body.classList.toggle( 'mouseplayer-wc-searching', !! q );
		if ( searchResult ) {
			var foundText = Array.isArray( txt.found ) ? ( txt.found[ found ] || txt.found[ txt.found.length - 1 ] ) : String( txt.found || '' ).replace( '%d', found );
			searchResult.textContent = q ? ( found ? foundText : txt.notFound || '' ) : '';
		}
	}
	if ( search ) {
		search.addEventListener( 'input', runSearch );
		search.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && search.value ) {
				e.preventDefault();
				search.value = '';
				runSearch();
			} else if ( 'Enter' === e.key ) {
				e.preventDefault();
				var first = d.querySelector( '.mouseplayer-wc-search-hit' );
				if ( first ) {
					first.scrollIntoView( { block: 'center', behavior: still2 ? 'auto' : 'smooth' } );
					var field = first.querySelector( 'input, select, textarea' );
					if ( field ) {
						field.focus( { preventScroll: true } );
					}
				}
			}
		} );
	}

	// ---------------------------------------------------------------
	// Sections can be collapsed; the choice is kept in this browser.
	// ---------------------------------------------------------------
	var COLLAPSED = 'mouseplayer_wc_collapsed';
	var collapsed = [];
	try {
		collapsed = JSON.parse( window.localStorage.getItem( COLLAPSED ) || '[]' ) || [];
	} catch ( e ) {}
	var sectionCards = d.querySelectorAll( '.mouseplayer-wc-section' );
	for ( var sc = 0; sc < sectionCards.length; sc++ ) {
		( function ( card ) {
			var h = card.querySelector( 'h2' );
			if ( ! h || ! card.id ) {
				return;
			}
			var btn = d.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'mouseplayer-wc-collapse';
			var body = card.querySelector( '.form-table' );
			if ( body ) {
				body.id = body.id || card.id + '-body';
				btn.setAttribute( 'aria-controls', body.id );
			}
			var paint = function () {
				var closed = card.classList.contains( 'is-collapsed' );
				btn.setAttribute( 'aria-expanded', closed ? 'false' : 'true' );
				btn.setAttribute( 'aria-label', ( closed ? txt.expand : txt.collapse ) + ': ' + h.textContent );
			};
			if ( collapsed.indexOf( card.id ) !== -1 ) {
				card.classList.add( 'is-collapsed' );
			}
			btn.addEventListener( 'click', function () {
				card.classList.toggle( 'is-collapsed' );
				var i = collapsed.indexOf( card.id );
				if ( card.classList.contains( 'is-collapsed' ) && i === -1 ) {
					collapsed.push( card.id );
				} else if ( ! card.classList.contains( 'is-collapsed' ) && i !== -1 ) {
					collapsed.splice( i, 1 );
				}
				try {
					window.localStorage.setItem( COLLAPSED, JSON.stringify( collapsed ) );
				} catch ( err ) {}
				paint();
			} );
			h.appendChild( btn );
			paint();
		}( sectionCards[ sc ] ) );
	}

	// A link to a section (setup steps, menu, score) opens it and marks it for a moment.
	d.addEventListener( 'click', function ( e ) {
		var a = e.target && e.target.closest ? e.target.closest( 'a[href^="#mouseplayer-wc-"]' ) : null;
		if ( ! a ) {
			return;
		}
		var target = d.getElementById( a.getAttribute( 'href' ).slice( 1 ) );
		if ( ! target ) {
			return;
		}
		target.classList.remove( 'is-collapsed' );
		target.classList.remove( 'mouseplayer-wc-pulse' );
		void target.offsetWidth;
		target.classList.add( 'mouseplayer-wc-pulse' );
		// Setup steps lead to the first field of their section, so that typing can start at once.
		if ( a.closest( '.mouseplayer-wc-steps' ) && target.classList.contains( 'mouseplayer-wc-section' ) ) {
			var field = target.querySelector( 'input:not([type=hidden]):not([disabled]), select, textarea' );
			if ( field ) {
				window.setTimeout( function () {
					field.focus( { preventScroll: true } );
				}, 0 );
			}
		}
	} );

	// "/" moves to the search field (not while typing in a field).
	d.addEventListener( 'keydown', function ( e ) {
		var tag = e.target && e.target.tagName ? e.target.tagName : '';
		if ( '/' === e.key && search && ! e.ctrlKey && ! e.metaKey && ! e.altKey && ! /^(INPUT|TEXTAREA|SELECT)$/.test( tag ) && ! ( e.target && e.target.isContentEditable ) && ! d.querySelector( '.mouseplayer-wc-modal' ) ) {
			e.preventDefault();
			search.focus();
		}
	} );

	// Import: read an exported file in this browser and put its content into the field (nothing is uploaded).
	var importFile = d.getElementById( 'mouseplayer-wc-import-file' );
	var importArea = d.getElementById( 'mouseplayer-wc-import-json' );
	if ( importFile && importArea && window.FileReader ) {
		importFile.parentNode.hidden = false;
		importFile.addEventListener( 'change', function () {
			var file = importFile.files && importFile.files[ 0 ];
			if ( ! file || file.size > 200000 ) {
				return;
			}
			var reader = new window.FileReader();
			reader.onload = function () {
				importArea.value = String( reader.result || '' );
				importArea.focus();
			};
			reader.readAsText( file );
		} );
	}

	// ---------------------------------------------------------------
	// Download a text area as a file (record of processing).
	// ---------------------------------------------------------------
	var downloads = d.querySelectorAll( '.mouseplayer-wc-download[data-copy]' );
	for ( var dl = 0; dl < downloads.length; dl++ ) {
		downloads[ dl ].addEventListener( 'click', function () {
			var src = d.getElementById( this.getAttribute( 'data-copy' ) );
			if ( ! src || ! window.Blob || ! window.URL ) {
				return;
			}
			var url = window.URL.createObjectURL( new window.Blob( [ src.value ], { type: 'text/plain;charset=utf-8' } ) );
			var a = d.createElement( 'a' );
			a.href = url;
			a.download = this.getAttribute( 'data-file' ) || 'mouseplayer.txt';
			d.body.appendChild( a );
			a.click();
			a.parentNode.removeChild( a );
			window.setTimeout( function () {
				window.URL.revokeObjectURL( url );
			}, 1000 );
			toast( txt.downloaded );
		} );
	}

	// ---------------------------------------------------------------
	// Detected consent plugin: use the recommended consent option.
	// ---------------------------------------------------------------
	d.addEventListener( 'click', function ( e ) {
		var btn = e.target && e.target.closest ? e.target.closest( '.mouseplayer-wc-use-cmp' ) : null;
		if ( ! btn ) {
			return;
		}
		var radio = d.querySelector( 'input[name="mouseplayer_wc_settings[consent_mode]"][value="' + btn.getAttribute( 'data-mode' ) + '"]' );
		if ( radio ) {
			radio.checked = true;
			radio.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		var select = d.getElementById( 'mouseplayer_wc_consent_cmp' );
		if ( select && btn.getAttribute( 'data-cmp' ) ) {
			select.value = btn.getAttribute( 'data-cmp' );
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		toast( txt.applied );
	} );

	// Copy buttons also announce themselves.
	d.addEventListener( 'click', function ( e ) {
		if ( e.target && e.target.closest && e.target.closest( '.mouseplayer-wc-copy' ) && navigator.clipboard ) {
			window.setTimeout( function () {
				toast( txt.copied );
			}, 50 );
		}
	} );

	// Sub-options (coupon codes, search terms) follow their main option.
	function subOptions() {
		var pairs = [ [ 'ev_search', 'send_search_term' ] ];
		pairs.forEach( function ( pair ) {
			var main = d.getElementById( 'mouseplayer_wc_' + pair[ 0 ] );
			var sub = d.getElementById( 'mouseplayer_wc_' + pair[ 1 ] );
			if ( main && sub ) {
				sub.disabled = ! main.checked;
				var p = sub.closest( '.mouseplayer-wc-sub' );
				if ( p ) {
					p.classList.toggle( 'is-disabled', ! main.checked );
				}
			}
		} );
	}
	d.addEventListener( 'change', subOptions );
	subOptions();
}( document ) );
