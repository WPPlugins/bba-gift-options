/**
 * The wrap block on the Checkout block: reads the cart, keeps the gift flag in step with
 * the "This is a gift" checkbox and sends the shopper's choice to the Store API.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from 'react';
import { formatPrice, updateCart, useCheckoutWrapState } from './wc-api.js';
import WrapSelector from './wrap-selector.jsx';

const MAX_TRIES = 3;

/**
 * Checkout inner block component.
 *
 * The cart is brought in line with what the shopper wants (the chosen wrap and the gift
 * checkbox), one request at a time. The choice lives in the WooCommerce session, and a
 * checkout request from WooCommerce that runs at the same time can save an older session
 * over it, so a choice the cart comes back without is sent again, up to three times.
 *
 * @return {Object|null} Element.
 */
export default function Block() {
	const { data, isGift, isPlacing } = useCheckoutWrapState();
	const [ chosen, setChosen ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const tries = useRef( 0 );

	useEffect( () => {
		tries.current = 0;
	}, [ chosen, isGift ] );

	useEffect( () => {
		if ( ! data || busy || tries.current >= MAX_TRIES ) {
			return;
		}

		const update = {};
		if ( null !== chosen && chosen !== ( data.wrap || '' ) ) {
			update.wrap = chosen;
		}
		if ( 'wrap' in update || data.is_gift !== isGift ) {
			update.is_gift = isGift;
		}
		if ( 0 === Object.keys( update ).length ) {
			return;
		}
		// Placing the order sends the gift flag itself (and the fee follows it), so a flag-only
		// cart update then would just change the session under WooCommerce's checkout request.
		if ( isPlacing && ! ( 'wrap' in update ) ) {
			return;
		}

		tries.current++;
		setBusy( true );
		updateCart( update )
			.catch( ( response ) => {
				if ( 'wrap' in update ) {
					setChosen( null );
					setError(
						response?.message ||
							__(
								'This gift wrap could not be chosen. Please try again.',
								'bba-gift-options'
							)
					);
				}
			} )
			.finally( () => setBusy( false ) );
	}, [ data, isGift, isPlacing, chosen, busy ] );

	if (
		! data ||
		! Array.isArray( data.styles ) ||
		0 === data.styles.length
	) {
		return null;
	}

	if ( data.gift_only && ! isGift ) {
		return null;
	}

	const choose = ( wrap ) => {
		setError( '' );
		setChosen( wrap );
	};

	return (
		<WrapSelector
			styles={ data.styles }
			selected={ null === chosen ? data.wrap || '' : chosen }
			onChange={ choose }
			error={ error }
			formatPrice={ ( price ) => formatPrice( price, data ) }
		/>
	);
}
