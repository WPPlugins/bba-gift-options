<?php
/**
 * Sanitizer for single-line gift text (message and recipient name).
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Services;

use BuiltByAmit\Giftwell\Domain\SanitizedText;
use InvalidArgumentException;

/**
 * Turns raw shopper input into safe single-line plain text and checks its length.
 *
 * Pure PHP, no WordPress calls. Length is counted in Unicode code points with mb_*,
 * so multibyte text (Hindi, emoji, RTL scripts) is never cut or over-counted by bytes.
 * Text over the limit is reported, not truncated, so the shopper can fix it.
 */
final class GiftMessageSanitizer {

	public const DEFAULT_MAX_LENGTH = 250;

	public const ERROR_TOO_LONG = 'too_long';

	public const ERROR_INVALID_ENCODING = 'invalid_encoding';

	/**
	 * Maximum length in characters.
	 *
	 * @var int
	 */
	private int $max_length;

	/**
	 * Constructor.
	 *
	 * @param int $max_length Maximum length in characters, at least 1.
	 *
	 * @throws InvalidArgumentException When the limit is below 1.
	 */
	public function __construct( int $max_length = self::DEFAULT_MAX_LENGTH ) {
		if ( $max_length < 1 ) {
			throw new InvalidArgumentException( 'Maximum length must be at least 1.' );
		}

		$this->max_length = $max_length;
	}

	/**
	 * Maximum length in characters.
	 *
	 * @return int
	 */
	public function max_length(): int {
		return $this->max_length;
	}

	/**
	 * Sanitizes raw text.
	 *
	 * Removes script/style elements with their content, strips other tags, removes control
	 * characters, collapses all whitespace (including newlines) to single spaces and trims.
	 * HTML entities are kept as typed; output must still be escaped where it is printed.
	 *
	 * @param string $raw Raw input, already unslashed.
	 * @return SanitizedText
	 */
	public function sanitize( string $raw ): SanitizedText {
		if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			return new SanitizedText( '', array( self::ERROR_INVALID_ENCODING ) );
		}

		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $raw );
		$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Domain code must not call WordPress (AGENTS.md); script/style content is removed above.
		$text = (string) preg_replace( '/[\s\p{Z}]+/u', ' ', $text );
		$text = (string) preg_replace( '/\p{Cc}/u', '', $text );
		$text = trim( $text );

		$result = new SanitizedText( $text );

		if ( $result->length() > $this->max_length ) {
			return new SanitizedText( $text, array( self::ERROR_TOO_LONG ) );
		}

		return $result;
	}
}
