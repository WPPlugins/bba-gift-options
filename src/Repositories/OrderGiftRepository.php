<?php
/**
 * Reads and writes gift options on an order.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Repositories;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use BuiltByAmit\Giftwell\Domain\GiftOptions;
use WC_Order;

/**
 * Stores gift options through WooCommerce's additional checkout fields storage, so block
 * and classic orders hold identical data (D-007). Never touches the meta keys directly.
 */
final class OrderGiftRepository {

	public const IS_GIFT = 'giftwell/is-gift';

	public const RECIPIENT = 'giftwell/recipient';

	public const MESSAGE = 'giftwell/message';

	/**
	 * WooCommerce checkout fields service.
	 *
	 * @return CheckoutFields
	 */
	private function fields(): CheckoutFields {
		return Package::container()->get( CheckoutFields::class );
	}

	/**
	 * Gift options stored on the order. Call save() on the order yourself.
	 *
	 * @param WC_Order $order Order.
	 * @return GiftOptions
	 */
	public function get( WC_Order $order ): GiftOptions {
		$fields = $this->fields();

		return GiftOptions::create(
			true === $fields->get_field_from_object( self::IS_GIFT, $order, 'other' ),
			(string) $fields->get_field_from_object( self::RECIPIENT, $order, 'other' ),
			(string) $fields->get_field_from_object( self::MESSAGE, $order, 'other' )
		);
	}

	/**
	 * Writes gift options to the order object. The caller saves the order.
	 *
	 * @param WC_Order    $order   Order.
	 * @param GiftOptions $options Gift options.
	 */
	public function set( WC_Order $order, GiftOptions $options ): void {
		$fields = $this->fields();
		// A non-gift order stores an empty flag rather than "0", so WooCommerce shows no
		// "This is a gift: No" line anywhere (thank-you, My Account, emails, admin). D-007.
		$fields->persist_field_for_order( self::IS_GIFT, $options->is_gift() ? true : '', $order, 'other', false );
		$fields->persist_field_for_order( self::RECIPIENT, $options->recipient(), $order, 'other', false );
		$fields->persist_field_for_order( self::MESSAGE, $options->message(), $order, 'other', false );
	}

	/**
	 * Recipient and message as stored, whatever the is-gift flag says. Used for privacy
	 * export and erasure, so text left on a non-gift order is not missed.
	 *
	 * @param WC_Order $order Order.
	 * @return array{recipient: string, message: string}
	 */
	public function personal_text( WC_Order $order ): array {
		$fields = $this->fields();

		return array(
			'recipient' => (string) $fields->get_field_from_object( self::RECIPIENT, $order, 'other', false ),
			'message'   => (string) $fields->get_field_from_object( self::MESSAGE, $order, 'other', false ),
		);
	}

	/**
	 * Empties recipient and message on the order object, keeping the is-gift flag.
	 * The caller saves the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public function clear_personal_text( WC_Order $order ): void {
		$fields = $this->fields();
		$fields->persist_field_for_order( self::RECIPIENT, '', $order, 'other', false );
		$fields->persist_field_for_order( self::MESSAGE, '', $order, 'other', false );
	}
}
