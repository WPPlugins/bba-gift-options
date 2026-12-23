<?php
/**
 * Rules for the shopper's wrap choice.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Services;

use BuiltByAmit\Giftwell\Domain\Settings;
use BuiltByAmit\Giftwell\Domain\WrapStyle;

/**
 * Decides which choices are accepted and which style, if any, is charged (D-008).
 * Prices always come from settings, never from the request.
 */
final class WrapChoice {

	public const ERROR_UNAVAILABLE = 'wrap_unavailable';

	/**
	 * Checks a submitted choice: empty for no wrap, or the id of an enabled style.
	 *
	 * @param Settings $settings Current settings.
	 * @param mixed    $choice   Submitted choice.
	 * @return string|null Error code, or null when accepted.
	 */
	public function validate( Settings $settings, $choice ): ?string {
		if ( '' === $choice ) {
			return null;
		}
		if ( ! is_string( $choice ) ) {
			return self::ERROR_UNAVAILABLE;
		}

		$style = $settings->find_wrap_style( $choice );

		return null !== $style && $style->is_enabled() ? null : self::ERROR_UNAVAILABLE;
	}

	/**
	 * The style to add a fee for, or null for no fee.
	 *
	 * No fee without a choice, for a style that was disabled or deleted after it was
	 * chosen, for a free style, or for a non-gift order while "gift orders only" is on.
	 *
	 * @param Settings $settings Current settings.
	 * @param string   $choice   Stored choice.
	 * @param bool     $is_gift  Whether the order is marked as a gift.
	 * @return WrapStyle|null
	 */
	public function style_to_charge( Settings $settings, string $choice, bool $is_gift ): ?WrapStyle {
		$style = $this->chosen_style( $settings, $choice, $is_gift );

		return null !== $style && (float) $style->price() > 0.0 ? $style : null;
	}

	/**
	 * The style that applies to the order, free styles included, or null.
	 *
	 * None without a choice, for a style that was disabled or deleted after it was
	 * chosen, or for a non-gift order while "gift orders only" is on.
	 *
	 * @param Settings $settings Current settings.
	 * @param string   $choice   Stored choice.
	 * @param bool     $is_gift  Whether the order is marked as a gift.
	 * @return WrapStyle|null
	 */
	public function chosen_style( Settings $settings, string $choice, bool $is_gift ): ?WrapStyle {
		if ( '' === $choice || ( $settings->is_wrap_gift_only() && ! $is_gift ) ) {
			return null;
		}

		$style = $settings->find_wrap_style( $choice );

		return null !== $style && $style->is_enabled() ? $style : null;
	}
}
