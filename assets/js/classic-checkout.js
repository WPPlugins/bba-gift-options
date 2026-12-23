/**
 * Giftwell – classic checkout.
 *
 * - Shows recipient and message (and the wrap choice, when wrap is for gift orders only)
 *   only while "This is a gift" is ticked.
 * - Refreshes the order totals when a wrap is chosen, so the wrap fee shows at once.
 *   WooCommerce refreshes on checkbox and select changes, but not on radio buttons.
 * - Ties a server error for a gift field to the field itself (aria-invalid and the message
 *   as its description), as WooCommerce does for its own notices. WooCommerce only does
 *   this for list-style notices; block themes show notice banners, which it skips.
 *
 * Progressive enhancement: without this script every field stays visible, the server
 * ignores recipient, message and gift-only wrap unless the box is ticked, and the wrap fee
 * is added when the order is placed.
 */
( function () {
	'use strict';

	function refreshTotals() {
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'update_checkout' );
		}
	}

	function markErrors() {
		const notices = document.querySelectorAll(
			'.woocommerce-NoticeGroup-checkout [data-id^="giftwell_"]'
		);
		notices.forEach( function ( notice ) {
			const id = notice.getAttribute( 'data-id' );
			const field = document.getElementById( id );
			const errorId = id + '_description';
			// WooCommerce already did it (list-style notices).
			if ( ! field || document.getElementById( errorId ) ) {
				return;
			}

			const row = field.closest( '.form-row' );
			const message = document.createElement( 'p' );
			message.id = errorId;
			// WooCommerce's class: styled as an error and removed when the shopper types.
			message.className = 'checkout-inline-error-message';
			message.textContent = notice.textContent.trim();
			( row || field.parentNode ).appendChild( message );

			// WooCommerce drops aria-describedby when it re-validates a field, so the field's
			// own description is linked again before the error.
			const described = ( field.getAttribute( 'aria-describedby' ) || '' )
				.split( ' ' )
				.filter( Boolean );
			const help = id + '-description';
			if (
				document.getElementById( help ) &&
				described.indexOf( help ) === -1
			) {
				described.push( help );
			}
			described.push( errorId );
			field.setAttribute( 'aria-describedby', described.join( ' ' ) );
			field.setAttribute( 'aria-invalid', 'true' );
			if ( row ) {
				row.classList.add( 'woocommerce-invalid' );
				row.classList.remove( 'woocommerce-validated' );
			}
		} );
	}

	function init() {
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'checkout_error', markErrors );
		}

		const box = document.getElementById( 'giftwell_is_gift' );
		const details = document.getElementById( 'giftwell-gift-details' );
		if ( ! box || ! details ) {
			return;
		}

		function sync() {
			details.hidden = ! box.checked;
			box.setAttribute( 'aria-expanded', box.checked ? 'true' : 'false' );
		}

		box.addEventListener( 'change', sync );
		sync();

		document.addEventListener( 'change', function ( event ) {
			if ( event.target && event.target.name === 'giftwell_wrap' ) {
				refreshTotals();
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
