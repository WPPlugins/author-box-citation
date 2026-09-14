/*!
 * Author Box with Citation — front-end script
 * Vanilla JS, no dependencies.
 */
( function () {
	'use strict';

	var i18n = ( typeof window.CITEKIT_ABC_I18N === 'object' && window.CITEKIT_ABC_I18N ) || {};
	var COPIED_LABEL = i18n.copied     || 'Copied';
	var COPY_LABEL   = i18n.copy       || 'Copy';
	var FAIL_LABEL   = i18n.copyFailed || 'Press Ctrl+C to copy';

	/**
	 * Toggle the citation panel open/closed.
	 * @param {HTMLButtonElement} btn
	 */
	function handleToggle( btn ) {
		var controlsId = btn.getAttribute( 'aria-controls' );
		if ( ! controlsId ) { return; }
		var panel = document.getElementById( controlsId );
		if ( ! panel ) { return; }

		var expanded = btn.getAttribute( 'aria-expanded' ) === 'true';
		if ( expanded ) {
			panel.setAttribute( 'hidden', '' );
			btn.setAttribute( 'aria-expanded', 'false' );
		} else {
			panel.removeAttribute( 'hidden' );
			btn.setAttribute( 'aria-expanded', 'true' );
		}
	}

	/**
	 * Legacy fallback copy using a hidden textarea + execCommand.
	 * @param {string} text
	 * @returns {boolean} success
	 */
	function legacyCopy( text ) {
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.setAttribute( 'readonly', '' );
		ta.style.position = 'absolute';
		ta.style.left = '-9999px';
		ta.style.top = '0';
		document.body.appendChild( ta );
		ta.select();
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( e ) {
			ok = false;
		}
		document.body.removeChild( ta );
		return ok;
	}

	/**
	 * Flash temporary label on the copy button.
	 * @param {HTMLButtonElement} btn
	 * @param {string} label
	 * @param {boolean} success
	 */
	function flashLabel( btn, label, success ) {
		var labelEl = btn.querySelector( '.ck-abc__copy-label' );
		if ( ! labelEl ) { return; }

		if ( btn._ckAbcResetTimer ) {
			clearTimeout( btn._ckAbcResetTimer );
		}

		labelEl.textContent = label;
		if ( success ) {
			btn.classList.add( 'is-copied' );
		}

		btn._ckAbcResetTimer = setTimeout( function () {
			labelEl.textContent = COPY_LABEL;
			btn.classList.remove( 'is-copied' );
			btn._ckAbcResetTimer = null;
		}, 2000 );
	}

	/**
	 * Copy citation text to clipboard.
	 * @param {HTMLButtonElement} btn
	 */
	function handleCopy( btn ) {
		var text = btn.getAttribute( 'data-citation' );
		if ( ! text ) { return; }

		if (
			navigator.clipboard &&
			typeof navigator.clipboard.writeText === 'function' &&
			window.isSecureContext !== false
		) {
			navigator.clipboard.writeText( text ).then(
				function () { flashLabel( btn, COPIED_LABEL, true ); },
				function () {
					var ok = legacyCopy( text );
					flashLabel( btn, ok ? COPIED_LABEL : FAIL_LABEL, ok );
				}
			);
		} else {
			var ok = legacyCopy( text );
			flashLabel( btn, ok ? COPIED_LABEL : FAIL_LABEL, ok );
		}
	}



	/**
	 * Switch the visible citation to another style.
	 * @param {HTMLButtonElement} btn
	 */
	function handleStyle( btn ) {
		var panelId = btn.getAttribute( 'data-panel' );
		var text    = btn.getAttribute( 'data-citation' );
		if ( ! panelId || ! text ) { return; }
		var panel = document.getElementById( panelId );
		if ( ! panel ) { return; }

		var out = panel.querySelector( '.ck-abc__citation-text' );
		if ( out ) { out.textContent = text; }

		var copy = panel.querySelector( '.ck-abc__copy' );
		if ( copy ) { copy.setAttribute( 'data-citation', text ); }

		var group = btn.parentNode;
		if ( group ) {
			var all = group.querySelectorAll( '.ck-abc__style-btn' );
			for ( var i = 0; i < all.length; i++ ) {
				var on = all[ i ] === btn;
				all[ i ].classList.toggle( 'is-active', on );
				all[ i ].setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			}
		}
	}

	/**
	 * Delegated click handler so dynamically-inserted boxes work too.
	 */
	function onClick( e ) {
		if ( ! e.target || ! e.target.closest ) { return; }

		var toggle = e.target.closest( '.ck-abc__cite-toggle' );
		if ( toggle ) {
			e.preventDefault();
			handleToggle( toggle );
			return;
		}
		var styleBtn = e.target.closest( '.ck-abc__style-btn' );
		if ( styleBtn ) {
			e.preventDefault();
			handleStyle( styleBtn );
			return;
		}
		var copy = e.target.closest( '.ck-abc__copy' );
		if ( copy ) {
			e.preventDefault();
			handleCopy( copy );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {

			document.addEventListener( 'click', onClick );
		} );
	} else {

		document.addEventListener( 'click', onClick );
	}
}() );
