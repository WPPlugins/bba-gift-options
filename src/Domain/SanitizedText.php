<?php
/**
 * Result of sanitizing a piece of shopper text.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

/**
 * Sanitized value plus validation error codes. Codes are stable identifiers, not translated text.
 */
final class SanitizedText {

	/**
	 * Sanitized value.
	 *
	 * @var string
	 */
	private string $value;

	/**
	 * Validation error codes.
	 *
	 * @var list<string>
	 */
	private array $errors;

	/**
	 * Constructor.
	 *
	 * @param string   $value  Sanitized value.
	 * @param string[] $errors Validation error codes, as a list.
	 */
	public function __construct( string $value, array $errors = array() ) {
		$this->value  = $value;
		$this->errors = $errors;
	}

	/**
	 * Sanitized value.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * Length of the value in characters (Unicode code points).
	 *
	 * @return int
	 */
	public function length(): int {
		return mb_strlen( $this->value, 'UTF-8' );
	}

	/**
	 * Validation error codes; empty when valid.
	 *
	 * @return list<string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Whether there are no validation errors.
	 *
	 * @return bool
	 */
	public function is_valid(): bool {
		return array() === $this->errors;
	}
}
