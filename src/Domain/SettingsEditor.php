<?php
/**
 * Edits settings for the Giftwell abilities.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

/**
 * Partial edits to settings, as the abilities make them (D-014). Every edit is rebuilt
 * through Settings and WrapStyle, so an ability can never store a value the settings page
 * could not. Values that the settings page would silently reset (an empty wrap style name,
 * an invalid price) are refused here instead, so the caller learns about them.
 *
 * The AI switch and the uninstall switch are never editable here: only a person on the
 * settings page can change them.
 */
final class SettingsEditor {

	/**
	 * Top-level settings an ability may change.
	 */
	public const EDITABLE_KEYS = array(
		'enabled',
		'checkbox_label',
		'recipient_label',
		'message_label',
		'message_max_length',
		'receipt_enabled',
		'wrap_gift_only',
	);

	/**
	 * Wrap style fields an ability may set. The id is always chosen by Giftwell.
	 */
	public const WRAP_STYLE_KEYS = array( 'name', 'image_id', 'price', 'tax_class', 'enabled' );

	/**
	 * Settings as the abilities show them: real booleans, without the switches only a person may change.
	 *
	 * @param Settings $settings Settings.
	 * @return array{enabled: bool, checkbox_label: string, recipient_label: string, message_label: string, message_max_length: int, receipt_enabled: bool, wrap_gift_only: bool, wrap_styles: list<array{id: string, name: string, image_id: int, price: string, tax_class: string, enabled: bool}>}
	 */
	public static function describe( Settings $settings ): array {
		return array(
			'enabled'            => $settings->is_enabled(),
			'checkbox_label'     => $settings->checkbox_label(),
			'recipient_label'    => $settings->recipient_label(),
			'message_label'      => $settings->message_label(),
			'message_max_length' => $settings->message_max_length(),
			'receipt_enabled'    => $settings->is_receipt_enabled(),
			'wrap_gift_only'     => $settings->is_wrap_gift_only(),
			'wrap_styles'        => array_values( array_map( array( self::class, 'describe_style' ), $settings->wrap_styles() ) ),
		);
	}

	/**
	 * A wrap style as the abilities show it.
	 *
	 * @param WrapStyle $style Wrap style.
	 * @return array{id: string, name: string, image_id: int, price: string, tax_class: string, enabled: bool}
	 */
	public static function describe_style( WrapStyle $style ): array {
		return array(
			'id'        => $style->id(),
			'name'      => $style->name(),
			'image_id'  => $style->image_id(),
			'price'     => $style->price(),
			'tax_class' => $style->tax_class(),
			'enabled'   => $style->is_enabled(),
		);
	}

	/**
	 * Changes the given top-level settings; other keys are ignored.
	 *
	 * @param Settings             $settings Current settings.
	 * @param array<string, mixed> $changes  New values by key.
	 * @return SettingsEdit
	 */
	public static function update( Settings $settings, array $changes ): SettingsEdit {
		$raw = $settings->to_array();
		foreach ( self::EDITABLE_KEYS as $key ) {
			if ( array_key_exists( $key, $changes ) ) {
				$raw[ $key ] = $changes[ $key ];
			}
		}

		return new SettingsEdit( $settings, Settings::from_array( $raw ) );
	}

	/**
	 * Adds a wrap style at the end, with a new id.
	 *
	 * @param Settings             $settings Current settings.
	 * @param array<string, mixed> $fields   Name (required), image_id, price, tax_class, enabled.
	 * @return SettingsEdit
	 * @throws SettingsEditError When the name or price cannot be stored as given.
	 */
	public static function add_wrap_style( Settings $settings, array $fields ): SettingsEdit {
		$style = self::style_from( self::style_fields( $fields ) );

		$raw                  = $settings->to_array();
		$raw['wrap_styles'][] = $style->to_array();
		$after                = Settings::from_array( $raw );
		$styles               = $after->wrap_styles();

		// The new style is always the last one; Settings may give it another id if its id was taken.
		return new SettingsEdit( $settings, $after, $styles[ count( $styles ) - 1 ] );
	}

	/**
	 * Changes the given fields of one wrap style; its id and position stay.
	 *
	 * @param Settings             $settings Current settings.
	 * @param string               $id       Wrap style id.
	 * @param array<string, mixed> $fields   Fields to change.
	 * @return SettingsEdit
	 * @throws SettingsEditError When the style is unknown or a value cannot be stored as given.
	 */
	public static function update_wrap_style( Settings $settings, string $id, array $fields ): SettingsEdit {
		$raw   = $settings->to_array();
		$index = self::index_of( $raw['wrap_styles'], $id );

		$row       = array_merge( $raw['wrap_styles'][ $index ], self::style_fields( $fields ) );
		$row['id'] = $id;
		$style     = self::style_from( $row );

		$raw['wrap_styles'][ $index ] = $style->to_array();
		$after                        = Settings::from_array( $raw );

		return new SettingsEdit( $settings, $after, $after->find_wrap_style( $id ) );
	}

	/**
	 * Removes one wrap style. Past orders keep their own copy of it (D-008).
	 *
	 * @param Settings $settings Current settings.
	 * @param string   $id       Wrap style id.
	 * @return SettingsEdit
	 * @throws SettingsEditError When the style is unknown.
	 */
	public static function delete_wrap_style( Settings $settings, string $id ): SettingsEdit {
		$raw   = $settings->to_array();
		$index = self::index_of( $raw['wrap_styles'], $id );

		$deleted = $settings->find_wrap_style( $id );
		array_splice( $raw['wrap_styles'], $index, 1 );

		return new SettingsEdit( $settings, Settings::from_array( $raw ), $deleted );
	}

	/**
	 * Keeps only the wrap style fields a caller may set.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @return array<string, mixed>
	 * @throws SettingsEditError When the price is not valid.
	 */
	private static function style_fields( array $fields ): array {
		$fields = array_intersect_key( $fields, array_flip( self::WRAP_STYLE_KEYS ) );
		if ( array_key_exists( 'price', $fields ) && ( null === $fields['price'] || ! WrapStyle::is_valid_price( $fields['price'] ) ) ) {
			throw SettingsEditError::invalid_price();
		}
		if ( array_key_exists( 'enabled', $fields ) ) {
			$fields['enabled'] = in_array( $fields['enabled'], array( false, 'no', 0, '0' ), true ) ? 'no' : 'yes';
		}
		return $fields;
	}

	/**
	 * Builds a wrap style from a row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return WrapStyle
	 * @throws SettingsEditError When the name is empty once cleaned.
	 */
	private static function style_from( array $row ): WrapStyle {
		$style = WrapStyle::from_array( $row );
		if ( null === $style ) {
			throw SettingsEditError::invalid_name();
		}
		return $style;
	}

	/**
	 * Position of a wrap style in the stored rows.
	 *
	 * @param list<array{id: string}> $rows Stored rows.
	 * @param string                  $id   Wrap style id.
	 * @return int
	 * @throws SettingsEditError When no row has the id.
	 */
	private static function index_of( array $rows, string $id ): int {
		foreach ( $rows as $index => $row ) {
			if ( $row['id'] === $id ) {
				return $index;
			}
		}
		throw SettingsEditError::not_found();
	}
}
