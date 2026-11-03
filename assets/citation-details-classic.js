( function () {
	'use strict';

	var cfg = window.CITEKIT_ABC_DETAILS_CLASSIC || {};
	var box = document.getElementById( 'citekit-abc-citation-details' );
	if ( ! box || ! cfg.endpoint || ! window.fetch ) { return; }

	var noDate = document.getElementById( 'citekit-abc-cite-no-date' );
	var publishedField = document.getElementById( 'citekit-abc-cite-published-field' );
	var preview = document.getElementById( 'citekit-abc-cite-preview' );
	var label = preview ? preview.querySelector( '.ck-abc-cd__preview-label' ) : null;
	var text = preview ? preview.querySelector( 'p' ) : null;

	function val( id ) {
		var el = document.getElementById( id );
		return el ? el.value : '';
	}

	var authorType = document.getElementById( 'citekit-abc-cite-author-type' );
	var authorField = document.getElementById( 'citekit-abc-cite-author-field' );

	function syncDate() {
		if ( noDate && publishedField ) {
			publishedField.hidden = noDate.checked;
		}
		if ( authorType && authorField ) {
			authorField.hidden = authorType.value === 'none';
		}
	}

	var timer = null;
	var seq = 0;
	function refresh() {
		if ( timer ) { clearTimeout( timer ); }
		timer = setTimeout( function () {
			var mine = ++seq;
			window.fetch( cfg.endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify( {
					author: val( 'citekit-abc-cite-author' ),
					author_type: val( 'citekit-abc-cite-author-type' ),
					title: val( 'citekit-abc-cite-title' ),
					published: val( 'citekit-abc-cite-published' ),
					no_date: noDate && noDate.checked ? '1' : '0',
					site: val( 'citekit-abc-cite-site' )
				} )
			} )
				.then( function ( r ) { return r.ok ? r.json() : null; } )
				.then( function ( res ) {
					if ( mine !== seq || ! preview ) { return; }
					if ( res && res.citation ) {
						label.textContent = res.style ? ( cfg.preview || 'Preview' ) + ' · ' + res.style : ( cfg.preview || 'Preview' );
						text.textContent = res.citation;
						preview.hidden = false;
					} else {
						preview.hidden = true;
					}
				} )
				.catch( function () {
					if ( mine === seq && preview ) { preview.hidden = true; }
				} );
		}, 400 );
	}

	box.addEventListener( 'input', refresh );
	box.addEventListener( 'change', function ( e ) {
		if ( e.target === noDate || e.target === authorType ) { syncDate(); }
		refresh();
	} );

	syncDate();
	refresh();
}() );
