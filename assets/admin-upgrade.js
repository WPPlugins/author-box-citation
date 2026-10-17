( function () {
	'use strict';

	function init() {
		var buy = document.getElementById( 'ck-up-buy' );
		if ( ! buy ) {
			return;
		}

		buy.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			if ( ! ( window.FS && window.FS.Checkout ) ) {
				return;
			}
			new window.FS.Checkout( {
				product_id: buy.getAttribute( 'data-product-id' ),
				plan_id: buy.getAttribute( 'data-plan-id' ),
				public_key: buy.getAttribute( 'data-public-key' )
			} ).open( {
				name: buy.getAttribute( 'data-name' ),
				billing_cycle: 'annual',
				licenses: buy.getAttribute( 'data-licenses' ) || '1',
				purchaseCompleted: function () {
					window.location.reload();
				}
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
