<?php
/**
 * The wrap snapshot on an order.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Repositories;

use BuiltByAmit\Giftwell\Domain\WrapStyle;
use WC_Order;

/**
 * Reads and writes `_giftwell_wrap` (D-008): the id, name and price of the chosen style
 * as they were when the order was placed. Uses WooCommerce CRUD, so it works with HPOS
 * on and off. The caller saves the order.
 */
final class OrderWrapRepository {

	public const META_KEY = '_giftwell_wrap';

	/**
	 * The snapshot, or null when the order has no wrap.
	 *
	 * @param WC_Order $order Order.
	 * @return array{id: string, name: string, price: string}|null
	 */
	public function get( WC_Order $order ): ?array {
		$value = $order->get_meta( self::META_KEY );
		if ( ! is_array( $value ) ) {
			return null;
		}

		foreach ( array( 'id', 'name', 'price' ) as $key ) {
			if ( ! isset( $value[ $key ] ) || ! is_string( $value[ $key ] ) ) {
				return null;
			}
		}

		return array(
			'id'    => $value['id'],
			'name'  => $value['name'],
			'price' => $value['price'],
		);
	}

	/**
	 * Sets the snapshot from a style, or removes it for null. Replaces any earlier value,
	 * so calling it on every draft update leaves one value.
	 *
	 * @param WC_Order       $order Order.
	 * @param WrapStyle|null $style Chosen style, or null for no wrap.
	 */
	public function set( WC_Order $order, ?WrapStyle $style ): void {
		if ( null === $style ) {
			$order->delete_meta_data( self::META_KEY );
			return;
		}

		$order->update_meta_data( self::META_KEY, $style->snapshot() );
	}
}
