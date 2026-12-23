<?php
/**
 * Gift receipt value object.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

/**
 * What a gift receipt shows (F3): the store, the order number and date, the recipient,
 * the gift message, the wrap and the items with quantities and options. There is no
 * field for prices, totals, fees, payment or billing details, so they cannot be shown.
 *
 * Immutable. Text is plain; the template escapes it. No WordPress calls.
 */
final class GiftReceipt {

	private const TEXT_KEYS = array( 'store_name', 'logo_url', 'order_number', 'order_date', 'recipient', 'message', 'wrap_name' );

	/**
	 * Text fields by key.
	 *
	 * @var array<string, string>
	 */
	private array $text = array();

	/**
	 * Items.
	 *
	 * @var list<array{name: string, quantity: int, meta: list<array{label: string, value: string}>}>
	 */
	private array $items = array();

	/**
	 * Use from_array().
	 */
	private function __construct() {
	}

	/**
	 * Builds a receipt, keeping only the receipt fields and normalising them.
	 *
	 * @param mixed $raw Keys: store_name, logo_url, order_number, order_date, recipient,
	 *                   message, wrap_name, items (name, quantity, meta: label, value).
	 * @return self
	 */
	public static function from_array( $raw ): self {
		$receipt = new self();
		$raw     = is_array( $raw ) ? $raw : array();

		foreach ( self::TEXT_KEYS as $key ) {
			$receipt->text[ $key ] = self::text( $raw[ $key ] ?? '' );
		}

		$items = isset( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array();
		foreach ( $items as $item ) {
			$item = self::item( $item );
			if ( null !== $item ) {
				$receipt->items[] = $item;
			}
		}

		return $receipt;
	}

	/**
	 * All fields.
	 *
	 * @return array{store_name: string, logo_url: string, order_number: string, order_date: string, recipient: string, message: string, wrap_name: string, items: list<array{name: string, quantity: int, meta: list<array{label: string, value: string}>}>}
	 */
	public function to_array(): array {
		return array(
			'store_name'   => $this->store_name(),
			'logo_url'     => $this->logo_url(),
			'order_number' => $this->order_number(),
			'order_date'   => $this->order_date(),
			'recipient'    => $this->recipient(),
			'message'      => $this->message(),
			'wrap_name'    => $this->wrap_name(),
			'items'        => $this->items,
		);
	}

	/**
	 * Store name.
	 *
	 * @return string
	 */
	public function store_name(): string {
		return $this->text['store_name'];
	}

	/**
	 * Store logo URL, '' for none.
	 *
	 * @return string
	 */
	public function logo_url(): string {
		return $this->text['logo_url'];
	}

	/**
	 * Order number as shown to the customer.
	 *
	 * @return string
	 */
	public function order_number(): string {
		return $this->text['order_number'];
	}

	/**
	 * Order date, formatted for display.
	 *
	 * @return string
	 */
	public function order_date(): string {
		return $this->text['order_date'];
	}

	/**
	 * Recipient name, '' for none.
	 *
	 * @return string
	 */
	public function recipient(): string {
		return $this->text['recipient'];
	}

	/**
	 * Gift message, '' for none.
	 *
	 * @return string
	 */
	public function message(): string {
		return $this->text['message'];
	}

	/**
	 * Wrap style name, '' for no wrap.
	 *
	 * @return string
	 */
	public function wrap_name(): string {
		return $this->text['wrap_name'];
	}

	/**
	 * Items: name, quantity and options such as variation attributes.
	 *
	 * @return list<array{name: string, quantity: int, meta: list<array{label: string, value: string}>}>
	 */
	public function items(): array {
		return $this->items;
	}

	/**
	 * One item, or null when it has no name.
	 *
	 * @param mixed $raw Item.
	 * @return array{name: string, quantity: int, meta: list<array{label: string, value: string}>}|null
	 */
	private static function item( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$name = self::text( $raw['name'] ?? '' );
		if ( '' === $name ) {
			return null;
		}

		$meta = array();
		foreach ( isset( $raw['meta'] ) && is_array( $raw['meta'] ) ? $raw['meta'] : array() as $row ) {
			$label = is_array( $row ) ? self::text( $row['label'] ?? '' ) : '';
			$value = is_array( $row ) ? self::text( $row['value'] ?? '' ) : '';
			if ( '' !== $label && '' !== $value ) {
				$meta[] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}

		$quantity = $raw['quantity'] ?? 1;

		return array(
			'name'     => $name,
			'quantity' => max( 1, is_numeric( $quantity ) ? (int) $quantity : 1 ),
			'meta'     => $meta,
		);
	}

	/**
	 * Trimmed text, '' for anything that is not text or a number.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_string( $value ) || is_int( $value ) ? trim( (string) $value ) : '';
	}
}
