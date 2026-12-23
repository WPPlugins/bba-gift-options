<?php
/**
 * Result of a settings edit.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Domain;

/**
 * The settings after an edit, which top-level keys really changed, and the wrap style
 * the edit was about, if any.
 */
final class SettingsEdit {

	/**
	 * Settings after the edit.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Top-level setting keys whose stored value changed.
	 *
	 * @var list<string>
	 */
	private array $changed;

	/**
	 * The wrap style added, updated or deleted.
	 *
	 * @var WrapStyle|null
	 */
	private ?WrapStyle $style;

	/**
	 * Constructor.
	 *
	 * @param Settings       $before Settings before the edit.
	 * @param Settings       $after  Settings after the edit.
	 * @param WrapStyle|null $style  The wrap style the edit was about.
	 */
	public function __construct( Settings $before, Settings $after, ?WrapStyle $style = null ) {
		$old = $before->to_array();
		$new = $after->to_array();

		$this->settings = $after;
		$this->style    = $style;
		$this->changed  = array_values( array_filter( array_keys( $new ), static fn( string $key ): bool => $old[ $key ] !== $new[ $key ] ) );
	}

	/**
	 * Settings after the edit.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Top-level setting keys whose stored value changed, in storage order.
	 *
	 * @return list<string>
	 */
	public function changed(): array {
		return $this->changed;
	}

	/**
	 * The wrap style added, updated or deleted, as stored.
	 *
	 * @return WrapStyle|null
	 */
	public function style(): ?WrapStyle {
		return $this->style;
	}
}
