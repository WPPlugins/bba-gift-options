<?php
/**
 * The wrap price as shoppers see it.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations;

use BuiltByAmit\Giftwell\Domain\WrapStyle;
use WC_Customer;
use WC_Tax;

/**
 * The wrap fee is added before tax and is taxable with the style's tax class
 * (WrapSelection). This works out the price to show next to a style the way WooCommerce
 * shows cart prices: including tax when the cart displays prices including tax (never
 * for a tax-exempt customer), with the customer's tax location and the style's tax class,
 * so the shown price matches what the fee adds to the total.
 */
final class WrapPrice {

	/**
	 * Price to show and WooCommerce's "(incl. tax)" suffix when tax is included.
	 *
	 * @param WrapStyle $style Wrap style.
	 * @return array{amount: float, suffix: string}
	 */
	public static function display( WrapStyle $style ): array {
		$price = (float) $style->price();
		/**
		 * Not set outside a shopper request (for example in wp-admin).
		 *
		 * @var WC_Customer|null $customer
		 */
		$customer = WC()->customer;

		if ( $price <= 0.0 || ! wc_tax_enabled() || ( null !== $customer && $customer->get_is_vat_exempt() ) || ! self::displays_including_tax( $customer ) ) {
			return array(
				'amount' => $price,
				'suffix' => '',
			);
		}

		$tax = (float) array_sum( WC_Tax::calc_tax( $price, WC_Tax::get_rates( $style->tax_class(), $customer ), false ) );
		if ( $tax <= 0.0 ) {
			return array(
				'amount' => $price,
				'suffix' => '',
			);
		}

		return array(
			'amount' => (float) wc_format_decimal( $price + $tax, wc_get_price_decimals() ),
			'suffix' => WC()->countries->inc_tax_or_vat(),
		);
	}

	/**
	 * Whether the cart shows prices including tax for this customer.
	 *
	 * @param WC_Customer|null $customer Customer.
	 * @return bool
	 */
	private static function displays_including_tax( ?WC_Customer $customer ): bool {
		if ( null !== WC()->cart ) {
			return WC()->cart->display_prices_including_tax();
		}

		return ( null === $customer || ! $customer->get_is_vat_exempt() ) && 'incl' === get_option( 'woocommerce_tax_display_cart' );
	}
}
