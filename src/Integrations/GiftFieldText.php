<?php
/**
 * Translated labels and error messages for the gift fields.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations;

use BuiltByAmit\Giftwell\Domain\GiftOptions;
use BuiltByAmit\Giftwell\Domain\Settings;
use BuiltByAmit\Giftwell\Services\GiftMessageSanitizer;

/**
 * Turns settings and error codes into shopper-facing text. Shared by both checkouts.
 */
final class GiftFieldText {

	/**
	 * Current settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Current settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * "This is a gift" checkbox label.
	 *
	 * @return string
	 */
	public function checkbox_label(): string {
		return '' !== $this->settings->checkbox_label() ? $this->settings->checkbox_label() : __( 'This is a gift', 'bba-gift-options' );
	}

	/**
	 * Recipient field label.
	 *
	 * @return string
	 */
	public function recipient_label(): string {
		return '' !== $this->settings->recipient_label() ? $this->settings->recipient_label() : __( 'Recipient name', 'bba-gift-options' );
	}

	/**
	 * Message field label.
	 *
	 * @return string
	 */
	public function message_label(): string {
		return '' !== $this->settings->message_label() ? $this->settings->message_label() : __( 'Gift message', 'bba-gift-options' );
	}

	/**
	 * Error message for a field and an error code.
	 *
	 * @param string $field 'recipient' or 'message'.
	 * @param string $code  Error code from GiftOptions or GiftMessageSanitizer.
	 * @return string
	 */
	public function error( string $field, string $code ): string {
		$label = 'recipient' === $field ? $this->recipient_label() : $this->message_label();

		switch ( $code ) {
			case GiftOptions::ERROR_REQUIRED:
				/* translators: %s: field label, for example "Gift message". */
				return sprintf( __( '%s is required.', 'bba-gift-options' ), $label );
			case GiftMessageSanitizer::ERROR_TOO_LONG:
				$max = 'recipient' === $field ? GiftOptions::RECIPIENT_MAX_LENGTH : $this->settings->message_max_length();
				return sprintf(
					/* translators: 1: field label, for example "Gift message"; 2: maximum number of characters. */
					_n( '%1$s must be %2$d character or fewer.', '%1$s must be %2$d characters or fewer.', $max, 'bba-gift-options' ),
					$label,
					$max
				);
			default:
				/* translators: %s: field label, for example "Gift message". */
				return sprintf( __( '%s contains characters that cannot be saved. Please retype it.', 'bba-gift-options' ), $label );
		}
	}
}
