<?php
/**
 * Stores Giftwell settings in one WordPress option.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Repositories;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Domain\Settings;

/**
 * Reads and writes the non-autoloaded `giftwell_settings` option. Every write is normalised.
 */
final class SettingsRepository implements Registrable {

	public const OPTION = 'giftwell_settings';

	/**
	 * Normalises every write to the option, including the WooCommerce settings form.
	 */
	public function register(): void {
		add_filter( 'pre_update_option_' . self::OPTION, array( $this, 'normalise' ) );
	}

	/**
	 * Filter callback: turns any value into the normalised storage array.
	 *
	 * Wrap style prices are converted from the store's decimal separator, and tax classes
	 * and images that do not exist on this site are reset, before the domain rules apply.
	 *
	 * @param mixed $value Value about to be stored.
	 * @return array<string, mixed>
	 */
	public function normalise( $value ): array {
		if ( is_array( $value ) && isset( $value['wrap_styles'] ) && is_array( $value['wrap_styles'] ) ) {
			$tax_classes = \WC_Tax::get_tax_class_slugs();
			foreach ( $value['wrap_styles'] as $key => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( isset( $row['price'] ) && is_string( $row['price'] ) ) {
					$row['price'] = self::price_from_input( $row['price'] );
				}
				if ( isset( $row['tax_class'] ) && ! in_array( $row['tax_class'], $tax_classes, true ) ) {
					$row['tax_class'] = '';
				}
				if ( isset( $row['image_id'] ) && is_numeric( $row['image_id'] ) && (int) $row['image_id'] > 0 && ! wp_attachment_is_image( (int) $row['image_id'] ) ) {
					$row['image_id'] = 0;
				}
				$value['wrap_styles'][ $key ] = $row;
			}
		}

		return Settings::from_array( $value )->to_array();
	}

	/**
	 * Converts a price typed with the store's decimal separator to "." format. Thousand
	 * separators are not removed, so "1.250,00" stays invalid instead of being guessed.
	 *
	 * @param string $price Typed price.
	 * @return string
	 */
	public static function price_from_input( string $price ): string {
		$price     = trim( $price );
		$separator = wc_get_price_decimal_separator();

		return '.' === $separator || '' === $separator ? $price : str_replace( $separator, '.', $price );
	}

	/**
	 * Current settings, with defaults for anything missing or invalid.
	 *
	 * @return Settings
	 */
	public function get(): Settings {
		return Settings::from_array( get_option( self::OPTION, array() ) );
	}

	/**
	 * Saves settings, not autoloaded.
	 *
	 * @param Settings $settings Settings to store.
	 */
	public function save( Settings $settings ): void {
		update_option( self::OPTION, $settings->to_array(), false );
	}

	/**
	 * Creates the default settings on activation. Never overwrites existing settings.
	 */
	public function install_defaults(): void {
		add_option( self::OPTION, Settings::defaults()->to_array(), '', false );
	}
}
