/**
 * Gift receipt page: the "Print this receipt" button opens the browser's print dialog.
 */
( function () {
	const button = document.querySelector( '[data-giftwell-print]' );
	if ( button ) {
		button.addEventListener( 'click', function () {
			window.print();
		} );
	}
} )();
