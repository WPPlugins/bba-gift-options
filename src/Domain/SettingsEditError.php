<?php
/**
 * Why a settings edit was refused.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

/**
 * Thrown by SettingsEditor when an edit cannot be stored as asked. The code says why.
 */
final class SettingsEditError extends \DomainException {

	public const NOT_FOUND = 1;

	public const INVALID_NAME = 2;

	public const INVALID_PRICE = 3;

	/**
	 * No wrap style has the id.
	 *
	 * @return self
	 */
	public static function not_found(): self {
		return new self( 'No wrap style has this id.', self::NOT_FOUND );
	}

	/**
	 * The wrap style name is empty once cleaned.
	 *
	 * @return self
	 */
	public static function invalid_name(): self {
		return new self( 'The wrap style name is empty once HTML and extra spaces are removed.', self::INVALID_NAME );
	}

	/**
	 * The price is not a decimal of zero or more.
	 *
	 * @return self
	 */
	public static function invalid_price(): self {
		return new self( 'The wrap style price must be a number of 0 or more, with "." as the decimal separator.', self::INVALID_PRICE );
	}
}
