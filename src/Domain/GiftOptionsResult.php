<?php
/**
 * Result of building gift options from raw input.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

/**
 * Gift options plus validation error codes keyed by field (recipient, message).
 */
final class GiftOptionsResult {

	/**
	 * Gift options built from the input.
	 *
	 * @var GiftOptions
	 */
	private GiftOptions $options;

	/**
	 * Error codes per field.
	 *
	 * @var array<string, list<string>>
	 */
	private array $errors;

	/**
	 * Constructor.
	 *
	 * @param GiftOptions                 $options Gift options.
	 * @param array<string, list<string>> $errors  Error codes per field.
	 */
	public function __construct( GiftOptions $options, array $errors ) {
		$this->options = $options;
		$this->errors  = $errors;
	}

	/**
	 * Gift options built from the input.
	 *
	 * @return GiftOptions
	 */
	public function options(): GiftOptions {
		return $this->options;
	}

	/**
	 * Error codes per field; empty when valid.
	 *
	 * @return array<string, list<string>>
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
