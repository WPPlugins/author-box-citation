/*!
 * Cite This Article — Upgrade screen: tier picker + Freemius checkout.
 * Product configuration is read from data attributes on the buy button.
 */
( function () {
	'use strict';

	function init() {
		var tiers = [].slice.call( document.querySelectorAll( '#ck-up-tiers .tier' ) );
		var amount = document.getElementById( 'ck-up-amt' );
		var buy = document.getElementById( 'ck-up-buy' );
		if ( ! tiers.length || ! amount || ! buy ) {
			return;
		}

		var current = tiers[ 0 ];

		function pick( tier ) {
			current = tier;
			tiers.forEach( function ( t ) {
				t.setAttribute( 'aria-checked', t === tier ? 'true' : 'false' );
			} );
			amount.textContent = '$' + tier.getAttribute( 'data-price' );
		}

		tiers.forEach( function ( tier ) {
			tier.addEventListener( 'click', function () {
				pick( tier );
			} );
		} );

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
				licenses: current.getAttribute( 'data-licenses' ),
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
