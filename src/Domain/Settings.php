<?php
/**
 * Giftwell settings.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

use BuiltByAmit\Giftwell\Services\GiftMessageSanitizer;

/**
 * Immutable, always-valid settings. Built from whatever is stored; invalid values fall back
 * to defaults or are clamped, so callers never see an out-of-range value.
 *
 * Empty labels mean "use the default translated label"; translation happens where labels are shown.
 */
final class Settings {

	public const MESSAGE_MAX_LENGTH_MIN = 20;

	public const MESSAGE_MAX_LENGTH_MAX = 500;

	public const LABEL_MAX_LENGTH = 100;

	private const LABEL_KEYS = array( 'checkbox_label', 'recipient_label', 'message_label' );

	/**
	 * Whether gift options are shown at checkout.
	 *
	 * @var bool
	 */
	private bool $enabled = true;

	/**
	 * Custom labels keyed by setting name; empty means default.
	 *
	 * @var array<string, string>
	 */
	private array $labels = array(
		'checkbox_label'  => '',
		'recipient_label' => '',
		'message_label'   => '',
	);

	/**
	 * Maximum gift message length in characters.
	 *
	 * @var int
	 */
	private int $message_max_length = GiftMessageSanitizer::DEFAULT_MAX_LENGTH;

	/**
	 * Whether the gift receipt is available.
	 *
	 * @var bool
	 */
	private bool $receipt_enabled = true;

	/**
	 * Whether wrap is offered only when the order is marked as a gift.
	 *
	 * @var bool
	 */
	private bool $wrap_gift_only = true;

	/**
	 * Configured wrap styles, in order. There is no limit on how many (D-013).
	 *
	 * @var WrapStyle[]
	 */
	private array $wrap_styles = array();

	/**
	 * Whether deleting the plugin also deletes these settings. Opt-in; orders are never deleted.
	 *
	 * @var bool
	 */
	private bool $delete_data_on_uninstall = false;

	/**
	 * Whether AI tools and MCP clients may use the Giftwell abilities (D-014). Opt-in.
	 *
	 * @var bool
	 */
	private bool $abilities_enabled = false;

	/**
	 * Use defaults() or from_array().
	 */
	private function __construct() {
	}

	/**
	 * Default settings.
	 *
	 * @return self
	 */
	public static function defaults(): self {
		return new self();
	}

	/**
	 * Builds settings from a stored or submitted value, normalising every field.
	 *
	 * @param mixed $raw Stored option value; anything but an array gives the defaults.
	 * @return self
	 */
	public static function from_array( $raw ): self {
		$settings = new self();
		if ( ! is_array( $raw ) ) {
			return $settings;
		}

		$settings->enabled            = self::to_bool( $raw['enabled'] ?? null, $settings->enabled );
		$settings->receipt_enabled    = self::to_bool( $raw['receipt_enabled'] ?? null, $settings->receipt_enabled );
		$settings->message_max_length = self::to_length( $raw['message_max_length'] ?? null, $settings->message_max_length );
		$settings->wrap_gift_only     = self::to_bool( $raw['wrap_gift_only'] ?? null, $settings->wrap_gift_only );
		$settings->wrap_styles        = self::to_wrap_styles( $raw['wrap_styles'] ?? array() );

		$settings->delete_data_on_uninstall = self::to_bool( $raw['delete_data_on_uninstall'] ?? null, $settings->delete_data_on_uninstall );
		$settings->abilities_enabled        = self::to_bool( $raw['abilities_enabled'] ?? null, $settings->abilities_enabled );

		$sanitizer = new GiftMessageSanitizer( self::LABEL_MAX_LENGTH );
		foreach ( self::LABEL_KEYS as $key ) {
			$value                    = $raw[ $key ] ?? '';
			$text                     = is_scalar( $value ) ? $sanitizer->sanitize( (string) $value )->value() : '';
			$settings->labels[ $key ] = mb_substr( $text, 0, self::LABEL_MAX_LENGTH, 'UTF-8' );
		}

		return $settings;
	}

	/**
	 * Storage format: WooCommerce yes/no for booleans.
	 *
	 * @return array{enabled: string, checkbox_label: string, recipient_label: string, message_label: string, message_max_length: int, receipt_enabled: string, wrap_gift_only: string, wrap_styles: list<array{id: string, name: string, image_id: int, price: string, tax_class: string, enabled: string}>, delete_data_on_uninstall: string, abilities_enabled: string}
	 */
	public function to_array(): array {
		return array(
			'enabled'                  => $this->enabled ? 'yes' : 'no',
			'checkbox_label'           => $this->labels['checkbox_label'],
			'recipient_label'          => $this->labels['recipient_label'],
			'message_label'            => $this->labels['message_label'],
			'message_max_length'       => $this->message_max_length,
			'receipt_enabled'          => $this->receipt_enabled ? 'yes' : 'no',
			'wrap_gift_only'           => $this->wrap_gift_only ? 'yes' : 'no',
			'wrap_styles'              => array_values( array_map( static fn( WrapStyle $style ): array => $style->to_array(), $this->wrap_styles ) ),
			'delete_data_on_uninstall' => $this->delete_data_on_uninstall ? 'yes' : 'no',
			'abilities_enabled'        => $this->abilities_enabled ? 'yes' : 'no',
		);
	}

	/**
	 * Whether gift options are shown at checkout.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->enabled;
	}

	/**
	 * Custom "This is a gift" label; empty for the default.
	 *
	 * @return string
	 */
	public function checkbox_label(): string {
		return $this->labels['checkbox_label'];
	}

	/**
	 * Custom recipient field label; empty for the default.
	 *
	 * @return string
	 */
	public function recipient_label(): string {
		return $this->labels['recipient_label'];
	}

	/**
	 * Custom message field label; empty for the default.
	 *
	 * @return string
	 */
	public function message_label(): string {
		return $this->labels['message_label'];
	}

	/**
	 * Maximum gift message length in characters (20–500).
	 *
	 * @return int
	 */
	public function message_max_length(): int {
		return $this->message_max_length;
	}

	/**
	 * Whether the gift receipt is available.
	 *
	 * @return bool
	 */
	public function is_receipt_enabled(): bool {
		return $this->receipt_enabled;
	}

	/**
	 * Whether wrap is offered only when the order is marked as a gift.
	 *
	 * @return bool
	 */
	public function is_wrap_gift_only(): bool {
		return $this->wrap_gift_only;
	}

	/**
	 * Whether deleting the plugin also deletes these settings.
	 *
	 * @return bool
	 */
	public function deletes_data_on_uninstall(): bool {
		return $this->delete_data_on_uninstall;
	}

	/**
	 * Whether AI tools and MCP clients may use the Giftwell abilities.
	 *
	 * @return bool
	 */
	public function are_abilities_enabled(): bool {
		return $this->abilities_enabled;
	}

	/**
	 * All configured wrap styles, in order.
	 *
	 * @return WrapStyle[]
	 */
	public function wrap_styles(): array {
		return $this->wrap_styles;
	}

	/**
	 * Wrap styles shoppers can choose.
	 *
	 * @return WrapStyle[]
	 */
	public function enabled_wrap_styles(): array {
		return array_values( array_filter( $this->wrap_styles, static fn( WrapStyle $style ): bool => $style->is_enabled() ) );
	}

	/**
	 * Wrap style by id, enabled or not.
	 *
	 * @param string $id Style id.
	 * @return WrapStyle|null
	 */
	public function find_wrap_style( string $id ): ?WrapStyle {
		foreach ( $this->wrap_styles as $style ) {
			if ( $style->id() === $id ) {
				return $style;
			}
		}
		return null;
	}

	/**
	 * Reads wrap style rows: drops rows without a name, keeps ids unique. No limit (D-013).
	 *
	 * @param mixed $rows Raw rows.
	 * @return WrapStyle[]
	 */
	private static function to_wrap_styles( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$styles = array();
		$ids    = array();
		foreach ( $rows as $row ) {
			$style = WrapStyle::from_array( $row );
			if ( null === $style ) {
				continue;
			}
			while ( isset( $ids[ $style->id() ] ) ) {
				$style = $style->with_new_id();
			}
			$ids[ $style->id() ] = true;
			$styles[]            = $style;
		}

		return $styles;
	}

	/**
	 * Reads yes/no, booleans and 1/0; anything else gives the default.
	 *
	 * @param mixed $value    Raw value.
	 * @param bool  $fallback Value when the input is not recognised.
	 * @return bool
	 */
	private static function to_bool( $value, bool $fallback ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( in_array( $value, array( 'yes', '1', 1 ), true ) ) {
			return true;
		}
		if ( in_array( $value, array( 'no', '0', 0 ), true ) ) {
			return false;
		}
		return $fallback;
	}

	/**
	 * Reads a number and clamps it to the allowed range; non-numbers give the default.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $fallback Value when the input is not a number.
	 * @return int
	 */
	private static function to_length( $value, int $fallback ): int {
		if ( ! is_int( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) && ! is_float( $value ) ) {
			return $fallback;
		}

		$number = (float) $value;

		return (int) max( self::MESSAGE_MAX_LENGTH_MIN, min( self::MESSAGE_MAX_LENGTH_MAX, floor( $number ) ) );
	}
}
