<?php
/**
 * Builds a gift receipt from an order.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Receipt;

use BuiltByAmit\Giftwell\Domain\GiftReceipt;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use BuiltByAmit\Giftwell\Repositories\OrderWrapRepository;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Reads only what a gift receipt shows: the store name and logo, the order number and
 * date, the recipient, the message, the wrap name and the products with quantities and
 * options (such as variation attributes). Prices, fees, shipping, payment and billing
 * details are never read.
 */
final class GiftReceiptBuilder {

	/**
	 * Builds the receipt.
	 *
	 * @param WC_Order $order Order.
	 * @return GiftReceipt
	 */
	public function build( WC_Order $order ): GiftReceipt {
		$text = ( new OrderGiftRepository() )->personal_text( $order );
		$wrap = ( new OrderWrapRepository() )->get( $order );

		return GiftReceipt::from_array(
			array(
				'store_name'   => $this->plain( get_bloginfo( 'name' ) ),
				'logo_url'     => $this->logo_url(),
				'order_number' => (string) $order->get_order_number(),
				'order_date'   => wc_format_datetime( $order->get_date_created() ),
				'recipient'    => $text['recipient'],
				'message'      => $text['message'],
				'wrap_name'    => null !== $wrap ? $wrap['name'] : '',
				'items'        => $this->items( $order ),
			)
		);
	}

	/**
	 * Products with the quantity the customer kept and their visible options.
	 *
	 * @param WC_Order $order Order.
	 * @return list<array{name: string, quantity: int, meta: list<array{label: string, value: string}>}>
	 */
	private function items( WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$quantity = (int) $item->get_quantity() - absint( $order->get_qty_refunded_for_item( $item->get_id() ) );
			if ( $quantity <= 0 ) {
				continue;
			}

			$meta = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $row ) {
				$meta[] = array(
					'label' => $this->plain( (string) $row->display_key ),
					'value' => $this->plain( (string) $row->display_value ),
				);
			}

			$items[] = array(
				'name'     => $this->plain( $item->get_name() ),
				'quantity' => $quantity,
				'meta'     => $meta,
			);
		}

		return $items;
	}

	/**
	 * The site logo (Customizer or Site Editor), or '' when there is none.
	 *
	 * @return string
	 */
	private function logo_url(): string {
		$logo = (int) get_theme_mod( 'custom_logo' );
		if ( $logo <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $logo, 'medium' );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Plain text from a value that may hold markup or entities.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function plain( string $value ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
	}
}
