/* Settings page: connect popup, disconnect, switch state. */
( function () {
	'use strict';

	var cfg = window.iftpAm || {};
	var overlay = document.querySelector( '[data-iftp-dialog="connect"]' );

	function post( action, data ) {
		var body = new URLSearchParams( Object.assign( { action: action, nonce: cfg.nonce }, data ) );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } );
	}

	// Switches are server-rendered, so I mirror the checkbox into Element's is-checked class.
	document.querySelectorAll( '.el-switch' ).forEach( function ( sw ) {
		var input = sw.querySelector( 'input' );
		if ( ! input || input.disabled ) { return; }
		input.addEventListener( 'change', function () {
			sw.classList.toggle( 'is-checked', input.checked );

			// The Active / Inactive badge in the same row follows the switch, no save needed.
			var head = sw.closest( '.iftp-am__head' );
			var badge = head ? head.querySelector( '[data-iftp-badge]' ) : null;
			if ( badge ) {
				badge.classList.toggle( 'color-leaf', input.checked );
				badge.classList.toggle( 'iftp-am__badge--off', ! input.checked );
				badge.querySelector( '.am-badge__content' ).textContent = badge.getAttribute( input.checked ? 'data-on' : 'data-off' );
			}
		} );
	} );

	document.querySelectorAll( '[data-iftp-activate]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			btn.disabled = true;
			post( 'iftp_am_request_activation', { entity: btn.getAttribute( 'data-iftp-activate' ) } ).then( function ( res ) {
				if ( res.success ) { btn.textContent = cfg.i18n.requested; return; }
				btn.disabled = false;
				window.alert( res.data && res.data.message ? res.data.message : cfg.i18n.failed );
			} ).catch( function () { btn.disabled = false; window.alert( cfg.i18n.failed ); } );
		} );
	} );

	// Releasing every unpaid booking needs a second, explicit yes.
	var releaseBtn = document.querySelector( '[data-iftp-release]' );
	var releaseBox = document.querySelector( '[data-iftp-dialog="release"]' );
	if ( releaseBtn && releaseBox ) {
		var closeRelease = function () { releaseBox.hidden = true; };
		releaseBtn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			releaseBox.querySelector( '[data-iftp-confirm-release]' ).href = releaseBtn.href;
			releaseBox.hidden = false;
		} );
		releaseBox.querySelector( '[data-iftp-close]' ).addEventListener( 'click', closeRelease );
		releaseBox.addEventListener( 'click', function ( e ) { if ( e.target === releaseBox ) { closeRelease(); } } );
		document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && ! releaseBox.hidden ) { closeRelease(); } } );
	}

	if ( ! overlay ) { return; }

	var bokey = overlay.querySelector( '#iftp-am-bokey' );
	var gwStep = overlay.querySelector( '[data-iftp-step="gateway"]' );
	var gwSelect = overlay.querySelector( '#iftp-am-gwkey' );
	var errorEl = overlay.querySelector( '[data-iftp-error]' );
	var next = overlay.querySelector( '[data-iftp-next]' );
	var step = 'key';

	function showError( msg ) {
		errorEl.textContent = msg || '';
		errorEl.hidden = ! msg;
	}

	function open() {
		step = 'key';
		gwStep.hidden = true;
		showError( '' );
		overlay.hidden = false;
		bokey.focus();
	}

	function close() { overlay.hidden = true; }

	document.querySelectorAll( '[data-iftp-open="connect"]' ).forEach( function ( b ) { b.addEventListener( 'click', open ); } );
	overlay.querySelector( '[data-iftp-close]' ).addEventListener( 'click', close );
	overlay.addEventListener( 'click', function ( e ) { if ( e.target === overlay ) { close(); } } );
	document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && ! overlay.hidden ) { close(); } } );

	next.addEventListener( 'click', function () {
		showError( '' );
		next.disabled = true;

		if ( 'key' === step ) {
			post( 'iftp_am_fetch_gateways', { backoffice_key: bokey.value.trim() } ).then( function ( res ) {
				next.disabled = false;
				if ( ! res.success ) { showError( res.data && res.data.message ? res.data.message : cfg.i18n.failed ); return; }
				gwSelect.innerHTML = '';
				Object.keys( res.data.gatewaykeys ).forEach( function ( key ) {
					var opt = document.createElement( 'option' );
					opt.value = key;
					opt.textContent = res.data.gatewaykeys[ key ] + ' (' + key + ')';
					gwSelect.appendChild( opt );
				} );
				gwStep.hidden = false;
				step = 'gateway';
				gwSelect.focus();
			} ).catch( function () { next.disabled = false; showError( cfg.i18n.failed ); } );
			return;
		}

		post( 'iftp_am_connect', { backoffice_key: bokey.value.trim(), gateway_key: gwSelect.value } ).then( function ( res ) {
			if ( ! res.success ) { next.disabled = false; showError( res.data && res.data.message ? res.data.message : cfg.i18n.failed ); return; }
			window.location.reload();
		} ).catch( function () { next.disabled = false; showError( cfg.i18n.failed ); } );
	} );

	var disconnect = document.querySelector( '[data-iftp-disconnect]' );
	if ( disconnect ) {
		disconnect.addEventListener( 'click', function () {
			disconnect.disabled = true;
			post( 'iftp_am_disconnect', {} ).then( function () { window.location.reload(); } );
		} );
	}
} )();
