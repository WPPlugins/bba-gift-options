<?php
/**
 * Gift options chosen for an order.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

use BuiltByAmit\Giftwell\Services\GiftMessageSanitizer;

/**
 * Immutable value: whether the order is a gift, the recipient name and the gift message.
 *
 * When the order is not a gift, recipient and message are always empty (D-007).
 */
final class GiftOptions {

	public const RECIPIENT_MAX_LENGTH = 100;

	public const ERROR_REQUIRED = 'required';

	private const TRUTHY = array( '1', 'on', 'yes', 'true' );

	/**
	 * Whether the order is a gift.
	 *
	 * @var bool
	 */
	private bool $is_gift;

	/**
	 * Recipient name.
	 *
	 * @var string
	 */
	private string $recipient;

	/**
	 * Gift message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Constructor.
	 *
	 * @param bool   $is_gift   Whether the order is a gift.
	 * @param string $recipient Recipient name.
	 * @param string $message   Gift message.
	 */
	private function __construct( bool $is_gift, string $recipient, string $message ) {
		$this->is_gift   = $is_gift;
		$this->recipient = $is_gift ? $recipient : '';
		$this->message   = $is_gift ? $message : '';
	}

	/**
	 * Creates gift options from already sanitized values.
	 *
	 * @param bool   $is_gift   Whether the order is a gift.
	 * @param string $recipient Recipient name.
	 * @param string $message   Gift message.
	 * @return self
	 */
	public static function create( bool $is_gift, string $recipient, string $message ): self {
		return new self( $is_gift, $recipient, $message );
	}

	/**
	 * Options for an order that is not a gift.
	 *
	 * @return self
	 */
	public static function none(): self {
		return new self( false, '', '' );
	}

	/**
	 * Builds gift options from raw shopper input and reports validation errors per field.
	 *
	 * Recipient and message are ignored, and not validated, when the order is not a gift.
	 * A gift needs a message; the recipient is optional.
	 *
	 * @param array<string, mixed> $input             Raw values under keys is_gift, recipient and message.
	 * @param GiftMessageSanitizer $message_sanitizer Sanitizer for the message (its limit is the message limit).
	 * @return GiftOptionsResult
	 */
	public static function from_input( array $input, GiftMessageSanitizer $message_sanitizer ): GiftOptionsResult {
		$is_gift = self::to_bool( $input['is_gift'] ?? false );

		if ( ! $is_gift ) {
			return new GiftOptionsResult( self::none(), array() );
		}

		$recipient = ( new GiftMessageSanitizer( self::RECIPIENT_MAX_LENGTH ) )->sanitize( self::to_text( $input['recipient'] ?? '' ) );
		$message   = $message_sanitizer->sanitize( self::to_text( $input['message'] ?? '' ) );

		$errors = array();
		if ( ! $recipient->is_valid() ) {
			$errors['recipient'] = $recipient->errors();
		}
		if ( ! $message->is_valid() ) {
			$errors['message'] = $message->errors();
		} elseif ( '' === $message->value() ) {
			$errors['message'] = array( self::ERROR_REQUIRED );
		}

		return new GiftOptionsResult( new self( true, $recipient->value(), $message->value() ), $errors );
	}

	/**
	 * Whether the order is a gift.
	 *
	 * @return bool
	 */
	public function is_gift(): bool {
		return $this->is_gift;
	}

	/**
	 * Recipient name; empty when not a gift.
	 *
	 * @return string
	 */
	public function recipient(): string {
		return $this->recipient;
	}

	/**
	 * Gift message; empty when not a gift.
	 *
	 * @return string
	 */
	public function message(): string {
		return $this->message;
	}

	/**
	 * Reads a checkbox value as sent by browsers, the Store API or the order meta.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function to_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return 1 === $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), self::TRUTHY, true );
		}
		return false;
	}

	/**
	 * Reads a text value; non-scalar values become empty.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function to_text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
