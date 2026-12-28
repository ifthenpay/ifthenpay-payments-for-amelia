/**
 * Adds ifthenpay to Amelia's Settings > Payments: a card next to On-site and an
 * entry in the "Default payment method" list. Amelia's screen is compiled Vue, so
 * I work on the rendered DOM and re-apply whenever it re-renders.
 */
( function () {
	'use strict';

	var cfg = window.iftpAmPayments;
	if ( ! cfg ) {
		return;
	}

	var isDefault = !! cfg.isDefault;
	var CARD_ID = 'iftp-am-card';

	function save( value ) {
		isDefault = !! value;
		var body = new URLSearchParams( { action: 'iftp_am_set_default', nonce: cfg.nonce, value: value ? '1' : '0' } );
		fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } );
	}

	/** The select that holds the default method, found by its label. */
	function defaultSelect() {
		var labels = document.querySelectorAll( '.el-form-item__label' );
		for ( var i = 0; i < labels.length; i++ ) {
			if ( /default payment method/i.test( labels[ i ].textContent ) ) {
				return labels[ i ].closest( '.el-form-item' ).querySelector( '.el-select' );
			}
		}
		return null;
	}

	function shownValue( select ) {
		return select ? select.querySelector( '.el-select__placeholder span' ) : null;
	}

	/** Keeps the closed select showing ifthenpay while it is the default. */
	function syncLabel() {
		var span = shownValue( defaultSelect() );
		if ( span && isDefault && span.textContent !== cfg.i18n.name ) {
			span.textContent = cfg.i18n.name;
		}
	}

	function addOption( list ) {
		if ( list.querySelector( '.iftp-am-option' ) ) {
			return;
		}
		var template = list.querySelector( '.el-select-dropdown__item' );
		if ( ! template ) {
			return;
		}
		var li = template.cloneNode( true );
		li.removeAttribute( 'id' );
		li.classList.add( 'iftp-am-option' );
		li.classList.toggle( 'is-selected', isDefault );
		li.setAttribute( 'aria-selected', isDefault ? 'true' : 'false' );
		li.querySelector( 'span' ).textContent = cfg.i18n.name;
		if ( isDefault ) {
			template.classList.remove( 'is-selected' );
		}
		li.addEventListener( 'click', function () {
			save( true );
			var span = shownValue( defaultSelect() );
			if ( span ) {
				span.textContent = cfg.i18n.name;
			}
			document.body.click();
		} );
		list.appendChild( li );

		// Picking any of Amelia's own options clears ours.
		list.querySelectorAll( '.el-select-dropdown__item:not(.iftp-am-option)' ).forEach( function ( item ) {
			item.addEventListener( 'click', function () {
				save( false );
			} );
		} );
	}

	/** Our card, cloned from the On-site one so it wears the same markup. */
	function addCard() {
		if ( document.getElementById( CARD_ID ) ) {
			return;
		}
		var title = Array.prototype.find.call( document.querySelectorAll( '.am-switch__text-block__title > div' ), function ( el ) {
			return ! el.closest( '.el-select' ) && /on-site/i.test( el.textContent );
		} );
		var section = title ? title.closest( '.amd-form-section' ) : null;
		if ( ! section ) {
			return;
		}

		var card = section.cloneNode( true );
		card.id = CARD_ID;
		card.querySelector( '.am-switch__text-block__title > div' ).textContent = cfg.i18n.name;

		var sw = card.querySelector( '.am-switch' );
		sw.classList.add( 'is-disabled' );
		sw.classList.toggle( 'is-checked', cfg.connected );
		card.querySelectorAll( '.el-switch' ).forEach( function ( el ) {
			el.classList.toggle( 'is-checked', cfg.connected );
		} );
		var input = card.querySelector( 'input[type="checkbox"]' );
		if ( input ) {
			input.checked = cfg.connected;
			input.disabled = true;
		}

		var link = document.createElement( 'a' );
		link.href = cfg.pageUrl;
		link.textContent = cfg.connected ? cfg.i18n.configure : cfg.i18n.connect;
		link.style.cssText = 'margin-left:auto;font-weight:500;color:var(--theme-main-brand-0,#4a3bd6);text-decoration:none;';
		var row = card.querySelector( '.am-switch' );
		row.style.display = 'flex';
		row.style.alignItems = 'center';
		row.style.width = '100%';
		row.appendChild( link );

		section.parentNode.insertBefore( card, section.nextSibling );
	}

	function apply() {
		if ( ! /#\/payment/.test( window.location.hash ) ) {
			return;
		}
		addCard();
		syncLabel();
		document.querySelectorAll( '.el-select-dropdown__list' ).forEach( function ( list ) {
			// Only the list that belongs to the default method select.
			var select = defaultSelect();
			var input = select ? select.querySelector( 'input[aria-controls]' ) : null;
			if ( input && list.id === input.getAttribute( 'aria-controls' ) ) {
				addOption( list );
			}
		} );
	}

	var queued = false;
	new MutationObserver( function () {
		if ( queued ) {
			return;
		}
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			apply();
		} );
	} ).observe( document.body, { childList: true, subtree: true } );

	apply();
}() );
