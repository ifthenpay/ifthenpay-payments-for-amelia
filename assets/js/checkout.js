/**
 * ifthenpay picker for Amelia's payment step. Amelia's form is compiled Vue, so I
 * work on the rendered DOM and add my choice to the booking request. The server
 * re-checks everything, this only decides what to show.
 */
( function () {
	'use strict';

	var cfg = window.iftpAmCheckout;
	if ( ! cfg ) {
		return;
	}

	var t = cfg.i18n;
	var ORDER = [ 'MBWAY', 'MB', 'PAYSHOP', 'PBL' ];
	var choice = null; // { method }
	var BOX_ID = 'iftp-am-picker';

	/** Minutes from now to the chosen slot, or null when the sidebar text is not in a format I know. */
	function minutesToSlot() {
		var wrap = document.querySelector( '.am-fs__wrapper' );
		var m = wrap && wrap.innerText.match( /([A-Z][a-z]+ \d{1,2}, \d{4})\s*-\s*(\d{1,2}:\d{2}\s*[AP]M)/ );
		if ( ! m ) {
			return null;
		}
		var when = Date.parse( m[ 1 ] + ' ' + m[ 2 ] );
		return isNaN( when ) ? null : ( when - Date.now() ) / 60000;
	}

	function offered() {
		var mins = minutesToSlot();
		return ORDER.filter( function ( key ) {
			var m = cfg.methods[ key ];
			return m && m.enabled && ( null === mins || mins >= m.leadMin );
		} );
	}

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function img( src, alt, cls ) {
		var node = document.createElement( 'img' );
		node.src = src;
		node.alt = alt;
		node.className = cls || '';
		return node;
	}

	function setContinueEnabled() {
		var btn = document.querySelector( '.am-fs__wrapper .am-button-continue' );
		if ( ! btn ) {
			return;
		}
		btn.classList.toggle( 'iftp-am-blocked', ! choice );
		btn.setAttribute( 'aria-disabled', choice ? 'false' : 'true' );
	}

	/** The mark on the right of a row. MB WAY and Multibanco use ifthenpay's own logo when it has one. */
	function mark( key ) {
		var wrap = el( 'span', 'iftp-am__logos' );
		if ( 'PBL' === key ) {
			( cfg.methods.PBL.children || [] ).forEach( function ( child ) {
				if ( child.image ) {
					wrap.appendChild( img( child.image, child.label, 'iftp-am__logo' ) );
				}
			} );
			return wrap;
		}
		if ( cfg.logos[ key ] ) {
			wrap.appendChild( img( cfg.logos[ key ], t[ key ], 'iftp-am__logo' ) );
			return wrap;
		}
		// No logo from ifthenpay for this one, so a plain text mark.
		wrap.appendChild( el( 'span', 'iftp-am__badge iftp-am__badge--' + key.toLowerCase(), { MBWAY: 'MB WAY', MB: 'MB', PAYSHOP: 'payshop' }[ key ] ) );
		return wrap;
	}

	function lockIcon() {
		var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'width', '16' );
		svg.setAttribute( 'height', '16' );
		svg.setAttribute( 'aria-hidden', 'true' );
		var path = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		path.setAttribute( 'd', 'M17 9V7a5 5 0 0 0-10 0v2H5v12h14V9h-2zm-8-2a3 3 0 0 1 6 0v2H9V7z' );
		path.setAttribute( 'fill', 'currentColor' );
		svg.appendChild( path );
		return svg;
	}

	function head() {
		var bar = el( 'div', 'iftp-am__head' );
		var left = el( 'span', 'iftp-am__secure' );
		left.appendChild( lockIcon() );
		left.appendChild( document.createTextNode( ' ' + t.secure ) );
		bar.appendChild( left );
		return bar;
	}

	function build( methods ) {
		var box = el( 'div', 'iftp-am' );
		box.id = BOX_ID;
		box.appendChild( head() );

		var list = el( 'div', 'iftp-am__list' );
		methods.forEach( function ( key ) {
			var row = el( 'label', 'iftp-am__option' );
			var radio = document.createElement( 'input' );
			radio.type = 'radio';
			radio.name = 'iftp-am-method';
			radio.value = key;
			radio.checked = !! choice && choice.method === key;

			var text = el( 'span', 'iftp-am__text' );
			text.appendChild( el( 'span', 'iftp-am__name', t[ key ] ) );
			text.appendChild( el( 'span', 'iftp-am__sub', t[ key + '_help' ] ) );

			row.appendChild( radio );
			row.appendChild( text );
			row.appendChild( mark( key ) );

			radio.addEventListener( 'change', function () {
				choice = { method: key };
				box.querySelectorAll( '.iftp-am__option' ).forEach( function ( o ) {
					o.classList.toggle( 'is-active', o === row );
				} );
				var title = box.querySelector( '.iftp-am__secure' );
				title.classList.remove( 'is-error' );
				setContinueEnabled();
			} );

			row.classList.toggle( 'is-active', radio.checked );
			list.appendChild( row );
		} );
		box.appendChild( list );

		var hidden = ORDER.filter( function ( key ) {
			return cfg.methods[ key ].enabled && methods.indexOf( key ) === -1;
		} );
		if ( hidden.length ) {
			box.appendChild( el( 'p', 'iftp-am__more', t.moreAhead ) );
		}

		return box;
	}

	/** Puts the picker where Amelia's "paid on-site" sentence is. */
	function render() {
		var host = document.querySelector( '.am-fs__payments' );
		if ( ! host ) {
			return;
		}

		var methods = offered();
		var existing = document.getElementById( BOX_ID );
		var signature = methods.join( ',' );
		if ( existing && existing.getAttribute( 'data-sig' ) === signature ) {
			setContinueEnabled();
			return;
		}
		if ( existing ) {
			existing.remove();
		}
		if ( ! methods.length ) {
			return;
		}

		if ( choice && methods.indexOf( choice.method ) === -1 ) {
			choice = null;
		}
		if ( ! choice && cfg.isDefault ) {
			choice = { method: methods[ 0 ] };
		}

		var box = build( methods );
		box.setAttribute( 'data-sig', signature );
		var sentence = host.querySelector( '.am-fs__payments-sentence' );
		if ( sentence ) {
			sentence.hidden = true;
		}
		host.appendChild( box );
		setContinueEnabled();
	}

	/** Stops Continue on the payment step until a method is picked. */
	document.addEventListener(
		'click',
		function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.am-button-continue' ) : null;
			if ( btn && choice && 'PBL' === choice.method && ! btn.classList.contains( 'iftp-am-blocked' ) && document.getElementById( BOX_ID ) ) {
				payWin = window.open( 'about:blank', '_blank' );
				if ( payWin ) {
					payWin.document.write( '<p style="font:16px sans-serif;padding:24px">' + t.redirecting + '</p>' );
				}
			}
			if ( btn && btn.classList.contains( 'iftp-am-blocked' ) && document.getElementById( BOX_ID ) ) {
				e.preventDefault();
				e.stopPropagation();
				var title = document.querySelector( '#' + BOX_ID + ' .iftp-am__secure' );
				if ( title ) {
					title.classList.add( 'is-error' );
					title.lastChild.textContent = ' ' + t.pickOne;
				}
			}
		},
		true
	);

	/** Drops the tab opened on Continue when the booking does not go through, so it is not left on "redirecting". */
	function closePayWin() {
		if ( payWin && ! payWin.closed ) {
			payWin.close();
		}
		payWin = null;
	}

	/** Adds our choice to Amelia's booking request. */
	function isBooking( url ) {
		return typeof url === 'string' && /call=\/bookings(&|$)/.test( url );
	}

	function withChoice( body ) {
		if ( ! choice || typeof body !== 'string' ) {
			return body;
		}
		try {
			var data = JSON.parse( body );
			data.ifthenpay = { method: choice.method };
			return JSON.stringify( data );
		} catch ( err ) {
			return body;
		}
	}

	var payWin = null; // Pay by Link window, opened on the click so it is not blocked
	var timers = [];

	function clearTimers() {
		timers.forEach( function ( id ) {
			if ( id && id.clear ) {
				id.clear();
			} else {
				window.clearInterval( id );
			}
		} );
		timers = [];
	}

	function api( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	function mmss( total ) {
		var h = Math.floor( total / 3600 );
		var m = Math.floor( ( total % 3600 ) / 60 );
		var s = total % 60;
		var pad = function ( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		};
		return ( h ? h + ':' : '' ) + pad( m ) + ':' + pad( s );
	}

	var SVG = 'http://www.w3.org/2000/svg';

	function svgNode( tag, attrs ) {
		var node = document.createElementNS( SVG, tag );
		Object.keys( attrs ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		return node;
	}

	/** Round countdown: the arc runs down with the time, the digits sit in the middle. */
	function ring( total ) {
		var r = 52;
		var c = 2 * Math.PI * r;
		var wrap = el( 'div', 'iftp-am__ring' );
		var svg = svgNode( 'svg', { viewBox: '0 0 120 120', 'aria-hidden': 'true' } );
		svg.appendChild( svgNode( 'circle', { cx: 60, cy: 60, r: r, 'class': 'iftp-am__ring-track' } ) );
		var arc = svgNode( 'circle', { cx: 60, cy: 60, r: r, 'class': 'iftp-am__ring-arc', transform: 'rotate(-90 60 60)', 'stroke-dasharray': c } );
		svg.appendChild( arc );
		wrap.appendChild( svg );

		var tick = el( 'span', 'iftp-am__count' );
		var inner = el( 'div', 'iftp-am__ring-inner' );
		inner.appendChild( tick );
		inner.appendChild( el( 'span', 'iftp-am__ring-label', t.timeLeft ) );
		wrap.appendChild( inner );

		tick.paint = function ( left ) {
			tick.textContent = mmss( left );
			arc.setAttribute( 'stroke-dashoffset', c * ( 1 - Math.min( 1, left / Math.max( 1, total ) ) ) );
		};
		wrap.tick = tick;
		return wrap;
	}

	function statusIcon( kind ) {
		var wrap = el( 'div', 'iftp-am__icon iftp-am__icon--' + kind );
		var svg = svgNode( 'svg', { viewBox: '0 0 24 24', width: 28, height: 28, 'aria-hidden': 'true' } );
		svg.appendChild( svgNode( 'path', {
			d: 'ok' === kind ? 'M5 12.5l4.5 4.5L19 7.5' : 'M7 7l10 10M17 7L7 17',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': 2.6,
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
		} ) );
		wrap.appendChild( svg );
		return wrap;
	}

	function details( rows ) {
		var card = el( 'div', 'iftp-am__details' );
		rows.forEach( function ( r ) {
			card.appendChild( r );
		} );
		return card;
	}

	function infoRow( label, value, key ) {
		var row = el( 'div', 'iftp-am__info-row' + ( key ? ' iftp-am__info-row--key' : '' ) );
		row.appendChild( el( 'span', 'iftp-am__info-label', label ) );
		row.appendChild( el( 'span', 'iftp-am__info-value', value ) );
		return row;
	}

	function button( text, handler, secondary ) {
		var btn = el( 'button', 'iftp-am__btn' + ( secondary ? ' iftp-am__btn--ghost' : '' ), text );
		btn.type = 'button';
		btn.addEventListener( 'click', handler );
		return btn;
	}

	/** The screen that covers Amelia's form once the booking is saved. */
	function openPanel() {
		var host = document.querySelector( '.am-fs__wrapper' );
		if ( ! host ) {
			window.location.href = cfg.payUrl;
			return null;
		}
		host.style.position = 'relative';
		var panel = el( 'div', 'iftp-am-panel' );
		panel.appendChild( head() );
		var body = el( 'div', 'iftp-am-panel__body' );
		panel.appendChild( body );
		host.appendChild( panel );
		return body;
	}

	function setBody( body, nodes ) {
		body.textContent = '';
		nodes.forEach( function ( n ) {
			body.appendChild( n );
		} );
	}

	/** A few bursts of confetti sparks around the tick. Pure CSS, skipped for reduced motion. */
	function fireworks() {
		var wrap = el( 'div', 'iftp-am__fireworks' );
		wrap.setAttribute( 'aria-hidden', 'true' );
		if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			return wrap;
		}
		var colors = [ 'var(--am-c-sb-bgr, #17295a)', '#1b8a4b', '#f5b301', '#e30613', '#2f80ed' ];
		[ [ -90, -30, 0 ], [ 90, -50, 0.25 ], [ 0, -90, 0.5 ], [ -60, 40, 0.75 ], [ 70, 30, 1 ] ].forEach( function ( origin ) {
			for ( var i = 0; i < 14; i++ ) {
				var angle = ( Math.PI * 2 * i ) / 14;
				var dist = 34 + Math.random() * 26;
				var spark = el( 'span', 'iftp-am__spark' );
				spark.style.setProperty( '--x0', origin[ 0 ] + 'px' );
				spark.style.setProperty( '--y0', origin[ 1 ] + 'px' );
				spark.style.setProperty( '--dx', Math.round( Math.cos( angle ) * dist ) + 'px' );
				spark.style.setProperty( '--dy', Math.round( Math.sin( angle ) * dist ) + 'px' );
				spark.style.animationDelay = origin[ 2 ] * 0.45 + 's';
				spark.style.background = colors[ ( i + Math.round( origin[ 2 ] * 4 ) ) % colors.length ];
				wrap.appendChild( spark );
			}
		} );
		return wrap;
	}

	function message( kind, title, text, view ) {
		var box = el( 'div', 'iftp-am__state iftp-am__state--' + kind );
		var top = el( 'div', 'iftp-am__state-top' );
		if ( 'ok' === kind ) {
			top.appendChild( fireworks() );
		}
		top.appendChild( statusIcon( kind ) );
		box.appendChild( top );
		box.appendChild( el( 'div', 'iftp-am__state-title', title ) );
		if ( text ) {
			box.appendChild( el( 'p', 'iftp-am__state-text', text ) );
		}
		if ( view && view.orderId ) {
			box.appendChild( details( [ infoRow( t.orderId, view.orderId ), infoRow( t.amount, view.amount + ' €' ) ] ) );
		}
		return box;
	}

	function showFinal( body, view ) {
		clearTimers();
		// I close the Pay by Link tab once there is an outcome, so the result in this tab is what the payer sees.
		if ( payWin && ! payWin.closed ) {
			closePayWin();
			window.focus();
		}
		if ( 'paid' === view.state ) {
			setBody( body, [ message( 'ok', t.paidTitle, t.paidText, view ) ] );
			return;
		}
		var declined = 'declined' === view.state;
		setBody( body, [
			message( 'bad', declined ? t.declinedTitle : t.expiredTitle, declined ? t.declinedText : t.expiredText, view ),
			button( t.bookAgain, function () {
				window.location.reload();
			} ),
		] );
	}

	/** Polls our server for the state, and counts down locally in between. */
	function watch( body, view, draw, every ) {
		clearTimers();
		var deadline = Date.now() + view.remaining * 1000;
		// Only MB WAY has a short window worth counting down, the card page has no timer.
		var dial = 'MBWAY' === view.method ? ring( view.remaining ) : el( 'div', 'iftp-am__spinner' );
		var tick = dial.tick;
		if ( tick ) {
			tick.paint( view.remaining );
		}
		draw( dial );

		if ( tick ) {
			timers.push( window.setInterval( function () {
				tick.paint( Math.max( 0, Math.round( ( deadline - Date.now() ) / 1000 ) ) );
			}, 1000 ) );
		}
		function poll() {
			api( 'iftp_am_pay_status' ).then( function ( res ) {
				if ( res && res.success && 'pending' !== res.data.state ) {
					showFinal( body, res.data );
				}
			} );
		}
		timers.push( window.setInterval( poll, every * 1000 ) );

		// The return page pings when the payer lands back, so I don't wait for the next tick.
		if ( 'PBL' === view.method && window.BroadcastChannel ) {
			var channel = new BroadcastChannel( 'iftp_am_pay' );
			channel.onmessage = poll;
			timers.push( { clear: function () { channel.close(); } } );
		}
	}

	function showMbWayPhone( body, error ) {
		var input = document.createElement( 'input' );
		input.type = 'tel';
		input.inputMode = 'numeric';
		input.autocomplete = 'tel-national';
		input.placeholder = t.phoneHint;
		input.className = 'iftp-am__input';
		var label = el( 'label', 'iftp-am__field', t.phoneLabel );
		label.appendChild( input );
		var err = el( 'p', 'iftp-am__error', error || '' );
		err.hidden = ! error;
		var go = button( t.send, function () {
			go.disabled = true;
			go.textContent = t.sending;
			start( body, { phone: input.value }, function ( msg ) {
				showMbWayPhone( body, msg );
			} );
		} );
		setBody( body, [ el( 'div', 'iftp-am__state-title', t.mbwayTitle ), el( 'p', 'iftp-am__state-text', t.mbwayAsk ), label, err, go ] );
		input.focus();
	}

	function showView( body, view ) {
		if ( 'pending' !== view.state ) {
			showFinal( body, view );
			return;
		}
		if ( 'MBWAY' === view.method ) {
			watch( body, view, function ( dial ) {
				setBody( body, [
					dial,
					el( 'div', 'iftp-am__state-title', t.waitTitle ),
					el( 'p', 'iftp-am__state-text', t.waitText ),
					details( [ infoRow( t.orderId, view.orderId ), infoRow( t.amount, view.amount + ' €' ) ] ),
				] );
			}, 4 );
		} else if ( 'PBL' === view.method ) {
			watch( body, view, function ( dial ) {
				setBody( body, [
					dial,
					el( 'div', 'iftp-am__state-title', t.pblTitle ),
					el( 'p', 'iftp-am__state-text', t.pblText ),
					details( [ infoRow( t.orderId, view.orderId ), infoRow( t.amount, view.amount + ' €' ) ] ),
					button( t.openAgain, function () {
						payWin = window.open( view.payUrl, '_blank' );
					}, true ),
				] );
			}, 4 );
		} else {
			var isMb = 'MB' === view.method;
			var rows = [ el( 'div', 'iftp-am__state-title', isMb ? t.mbTitle : t.psTitle ), el( 'p', 'iftp-am__state-text', isMb ? t.mbText : t.psText ) ];
			var lines = [];
			if ( isMb ) {
				lines.push( infoRow( t.entity, view.entity, true ) );
			}
			lines.push( infoRow( t.reference, view.reference, true ), infoRow( t.amount, view.amount + ' €', true ), infoRow( t.orderId, view.orderId ), infoRow( t.validUntil, view.validUntil ) );
			rows.push( details( lines ) );
			setBody( body, rows );
			clearTimers();
			timers.push( window.setInterval( function () {
				api( 'iftp_am_pay_status' ).then( function ( res ) {
					if ( res && res.success && 'pending' !== res.data.state ) {
						showFinal( body, res.data );
					}
				} );
			}, 15000 ) );
		}
	}

	/** Asks the server to create the payment, then draws what came back. */
	function start( body, data, onError ) {
		api( 'iftp_am_pay_start', data ).then( function ( res ) {
			if ( res && res.success ) {
				if ( 'PBL' === res.data.method && res.data.payUrl && payWin && ! payWin.closed ) {
					payWin.location.href = res.data.payUrl;
				}
				showView( body, res.data );
				return;
			}
			var msg = res && res.data && res.data.message ? res.data.message : t.errorGeneric;
			if ( payWin && ! payWin.closed ) {
				payWin.close();
			}
			if ( onError ) {
				onError( msg );
			} else {
				setBody( body, [ message( 'bad', t.errorGeneric, msg ) ] );
			}
		} ).catch( function () {
			setBody( body, [ message( 'bad', t.errorGeneric, '' ) ] );
		} );
	}

	/** Covers Amelia's success screen and runs the payment for the chosen method. */
	function goToPayment() {
		var body = openPanel();
		if ( ! body ) {
			return;
		}
		if ( choice && 'MBWAY' === choice.method ) {
			showMbWayPhone( body );
			return;
		}
		setBody( body, [ el( 'div', 'iftp-am__spinner' ), el( 'div', 'iftp-am__state-title', t.redirecting ) ] );
		start( body, {} );
	}

	/** Says why the server refused the booking, when it left a reason. */
	function showRefusal() {
		var m = document.cookie.match( /(?:^|; )iftp_am_notice=([a-z]+)/ );
		if ( ! m ) {
			return;
		}
		document.cookie = 'iftp_am_notice=; Max-Age=0; path=/';
		var title = document.querySelector( '#' + BOX_ID + ' .iftp-am__secure' );
		var text = 'cap' === m[ 1 ] ? t.capNotice : t.methodNotice;
		var box = document.querySelector( '#' + BOX_ID );
		if ( box && title ) {
			var old = box.querySelector( '.iftp-am__refusal' );
			if ( old ) {
				old.remove();
			}
			box.appendChild( el( 'p', 'iftp-am__refusal', text ) );
			box.scrollIntoView( { block: 'nearest' } );
		}
	}

	var open = XMLHttpRequest.prototype.open;
	var send = XMLHttpRequest.prototype.send;
	XMLHttpRequest.prototype.open = function ( method, url ) {
		this._iftpBooking = 'POST' === String( method ).toUpperCase() && isBooking( String( url ) );
		return open.apply( this, arguments );
	};
	XMLHttpRequest.prototype.send = function ( body ) {
		if ( this._iftpBooking && choice ) {
			this.addEventListener( 'error', closePayWin );
			this.addEventListener( 'load', function () {
				try {
					var res = JSON.parse( this.responseText );
					if ( this.status < 300 && res && res.data && res.data.appointment && res.data.booking ) {
						goToPayment();
					} else {
						closePayWin();
						showRefusal();
					}
				} catch ( err ) {
					// Not a booking result, leave Amelia's own screen alone.
				}
			} );
		}
		return send.call( this, this._iftpBooking ? withChoice( body ) : body );
	};

	var nativeFetch = window.fetch;
	if ( nativeFetch ) {
		window.fetch = function ( input, init ) {
			var url = 'string' === typeof input ? input : input && input.url;
			if ( init && init.body && isBooking( url ) ) {
				init = Object.assign( {}, init, { body: withChoice( init.body ) } );
			}
			return nativeFetch.call( this, input, init );
		};
	}

	var queued = false;
	new MutationObserver( function () {
		if ( queued ) {
			return;
		}
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			render();
		} );
	} ).observe( document.body, { childList: true, subtree: true } );
}() );
