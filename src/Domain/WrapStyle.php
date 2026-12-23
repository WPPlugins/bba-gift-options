<?php
/**
 * A gift wrap style.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

use BuiltByAmit\Giftwell\Services\GiftMessageSanitizer;

/**
 * Immutable, always-valid wrap style as configured in settings.
 *
 * Orders never point at a style for their data: they keep a snapshot of id, name and price
 * (D-008), so editing or deleting a style here does not change past orders.
 *
 * Prices are plain decimal strings with "." as separator, zero or more. Converting the
 * store's decimal separator happens before this class (SettingsRepository).
 */
final class WrapStyle {

	public const NAME_MAX_LENGTH = 100;

	private const ID_PATTERN = '/^[a-z0-9]{6,32}$/';

	private const PRICE_PATTERN = '/^\d+(\.\d+)?$/';

	private const PRICE_MAX_LENGTH = 20;

	/**
	 * Stable id, generated once.
	 *
	 * @var string
	 */
	private string $id;

	/**
	 * Name shown to shoppers and on the fee line.
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * Media library attachment id, 0 for none.
	 *
	 * @var int
	 */
	private int $image_id;

	/**
	 * Price as a decimal string, "." separator.
	 *
	 * @var string
	 */
	private string $price;

	/**
	 * Tax class slug; empty is the standard rate.
	 *
	 * @var string
	 */
	private string $tax_class;

	/**
	 * Whether shoppers can choose it.
	 *
	 * @var bool
	 */
	private bool $enabled;

	/**
	 * Use from_array().
	 *
	 * @param string $id        Id.
	 * @param string $name      Name.
	 * @param int    $image_id  Attachment id.
	 * @param string $price     Price.
	 * @param string $tax_class Tax class slug.
	 * @param bool   $enabled   Enabled.
	 */
	private function __construct( string $id, string $name, int $image_id, string $price, string $tax_class, bool $enabled ) {
		$this->id        = $id;
		$this->name      = $name;
		$this->image_id  = $image_id;
		$this->price     = $price;
		$this->tax_class = $tax_class;
		$this->enabled   = $enabled;
	}

	/**
	 * Builds a style from a stored or submitted row. A row without a name is not a style.
	 *
	 * @param mixed $raw Row.
	 * @return self|null Null when the row has no usable name.
	 */
	public static function from_array( $raw ): ?self {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$name = $raw['name'] ?? '';
		$name = is_scalar( $name ) ? ( new GiftMessageSanitizer( PHP_INT_MAX ) )->sanitize( (string) $name )->value() : '';
		$name = mb_substr( $name, 0, self::NAME_MAX_LENGTH, 'UTF-8' );
		if ( '' === $name ) {
			return null;
		}

		$id = $raw['id'] ?? '';
		$id = is_string( $id ) && 1 === preg_match( self::ID_PATTERN, $id ) ? $id : self::new_id();

		$image_id = $raw['image_id'] ?? 0;
		$image_id = is_numeric( $image_id ) ? max( 0, (int) $image_id ) : 0;

		$tax_class = $raw['tax_class'] ?? '';
		$tax_class = is_string( $tax_class ) && 1 === preg_match( '/^[a-z0-9-]+$/', $tax_class ) ? $tax_class : '';

		return new self(
			$id,
			$name,
			$image_id,
			self::to_price( $raw['price'] ?? '' ),
			$tax_class,
			! in_array( $raw['enabled'] ?? 'yes', array( 'no', false ), true )
		);
	}

	/**
	 * Whether a submitted price can be stored as given: empty (free) or a decimal of zero or more.
	 *
	 * @param mixed $raw Price with "." as decimal separator.
	 * @return bool
	 */
	public static function is_valid_price( $raw ): bool {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			return $raw >= 0 && is_finite( (float) $raw );
		}
		if ( ! is_string( $raw ) ) {
			return null === $raw;
		}
		$raw = trim( $raw );
		return '' === $raw || ( strlen( $raw ) <= self::PRICE_MAX_LENGTH && 1 === preg_match( self::PRICE_PATTERN, $raw ) );
	}

	/**
	 * Same style with a new id.
	 *
	 * @return self
	 */
	public function with_new_id(): self {
		return new self( self::new_id(), $this->name, $this->image_id, $this->price, $this->tax_class, $this->enabled );
	}

	/**
	 * Storage format.
	 *
	 * @return array{id: string, name: string, image_id: int, price: string, tax_class: string, enabled: string}
	 */
	public function to_array(): array {
		return array(
			'id'        => $this->id,
			'name'      => $this->name,
			'image_id'  => $this->image_id,
			'price'     => $this->price,
			'tax_class' => $this->tax_class,
			'enabled'   => $this->enabled ? 'yes' : 'no',
		);
	}

	/**
	 * What an order keeps of the style, so it reads the same after settings change.
	 *
	 * @return array{id: string, name: string, price: string}
	 */
	public function snapshot(): array {
		return array(
			'id'    => $this->id,
			'name'  => $this->name,
			'price' => $this->price,
		);
	}

	/**
	 * Stable id.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Attachment id, 0 for none.
	 *
	 * @return int
	 */
	public function image_id(): int {
		return $this->image_id;
	}

	/**
	 * Price, decimal string with "." separator.
	 *
	 * @return string
	 */
	public function price(): string {
		return $this->price;
	}

	/**
	 * Tax class slug; empty is standard.
	 *
	 * @return string
	 */
	public function tax_class(): string {
		return $this->tax_class;
	}

	/**
	 * Whether shoppers can choose it.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->enabled;
	}

	/**
	 * New random id: 12 lowercase hex characters.
	 *
	 * @return string
	 */
	private static function new_id(): string {
		return bin2hex( random_bytes( 6 ) );
	}

	/**
	 * Canonical price string; invalid or negative input gives "0".
	 *
	 * @param mixed $raw Raw price.
	 * @return string
	 */
	private static function to_price( $raw ): string {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			$raw = $raw >= 0 && is_finite( (float) $raw ) ? rtrim( rtrim( sprintf( '%.6F', $raw ), '0' ), '.' ) : '';
		}
		if ( ! is_string( $raw ) || ! self::is_valid_price( $raw ) ) {
			return '0';
		}

		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '0';
		}

		$parts    = explode( '.', $raw, 2 );
		$parts[0] = ltrim( $parts[0], '0' );
		$parts[0] = '' === $parts[0] ? '0' : $parts[0];

		return implode( '.', $parts );
	}
}
