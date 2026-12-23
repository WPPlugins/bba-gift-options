/**
 * The few WooCommerce and WordPress globals the wrap block uses, in one place so the
 * components can be tested with a mock of this module.
 */
import { useSelect } from '@wordpress/data';

export const NAMESPACE = 'giftwell';
export const IS_GIFT_FIELD = 'giftwell/is-gift';

// Read once when the script loads, while WooCommerce can see which script uses them.
const { blocksCheckout, priceFormat } = window.wc || {};

/**
 * Reads the wrap data from the cart and the gift checkbox from the checkout.
 *
 * @return {{ data: Object|undefined, isGift: boolean, isPlacing: boolean }} Cart extension data,
 *                                                                       gift flag and whether
 *                                                                       the order is being placed.
 */
export function useCheckoutWrapState() {
	// Two selects returning store values as they are, so React re-renders only on change.
	const data = useSelect(
		( select ) =>
			select( 'wc/store/cart' ).getCartData()?.extensions?.[ NAMESPACE ],
		[]
	);
	const isGift = useSelect(
		( select ) =>
			true ===
			select( 'wc/store/checkout' ).getAdditionalFields?.()?.[
				IS_GIFT_FIELD
			],
		[]
	);
	// From the click on "Place order" until the page moves on.
	const isPlacing = useSelect( ( select ) => {
		const checkout = select( 'wc/store/checkout' );
		return [
			'isBeforeProcessing',
			'isProcessing',
			'isAfterProcessing',
			'isComplete',
		].some( ( name ) => true === checkout[ name ]?.() );
	}, [] );
	return { data, isGift, isPlacing };
}

/**
 * Sends data to Giftwell's Store API update callback; totals refresh afterwards.
 *
 * @param {Object} data Data for the callback: `wrap` and/or `is_gift`.
 * @return {Promise} Resolves when the cart is updated, rejects with the error.
 */
export function updateCart( data ) {
	return blocksCheckout.extensionCartUpdate( {
		namespace: NAMESPACE,
		data,
		// Without this the cart response can replace an address the shopper is still typing.
		overwriteDirtyCustomerData: false,
	} );
}

/**
 * Formats a price in minor units with the store currency from the cart data.
 *
 * @param {string} price Price in minor units.
 * @param {Object} data  Cart extension data with currency_* fields.
 * @return {string} Formatted price.
 */
export function formatPrice( price, data ) {
	const { formatPrice: format, getCurrencyFromPriceResponse } = priceFormat;
	return format( price, getCurrencyFromPriceResponse( data ) );
}
