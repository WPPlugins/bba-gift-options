<?php
/**
 * Composition root.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell;

use BuiltByAmit\Giftwell\Admin\SettingsRegistrar;
use BuiltByAmit\Giftwell\Admin\WrapStylesField;
use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Integrations\Abilities;
use BuiltByAmit\Giftwell\Integrations\Blocks\GiftCheckoutFields;
use BuiltByAmit\Giftwell\Integrations\Blocks\WrapBlock;
use BuiltByAmit\Giftwell\Integrations\Blocks\WrapCartSchema;
use BuiltByAmit\Giftwell\Integrations\Classic\ClassicGiftFields;
use BuiltByAmit\Giftwell\Integrations\GiftDetailsFallback;
use BuiltByAmit\Giftwell\Integrations\WrapSelection;
use BuiltByAmit\Giftwell\Privacy\GiftPrivacy;
use BuiltByAmit\Giftwell\Receipt\GiftReceiptPage;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;

/**
 * Wires Giftwell's services and hooks. Built once by the bootstrap file.
 *
 * Services are added here as features land; this class holds no business logic.
 */
final class Plugin {

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Services whose hooks are added on boot.
	 *
	 * @var list<Registrable>
	 */
	private array $services;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Constructor.
	 *
	 * @param string        $file     Absolute path to the main plugin file.
	 * @param string        $version  Plugin version.
	 * @param Registrable[] $services Services to register on boot, as a list.
	 */
	public function __construct( string $file, string $version, array $services = array() ) {
		$this->file     = $file;
		$this->version  = $version;
		$this->services = $services;
	}

	/**
	 * Builds the plugin with its production services.
	 *
	 * @param string $file    Absolute path to the main plugin file.
	 * @param string $version Plugin version.
	 * @return self
	 */
	public static function create( string $file, string $version ): self {
		$settings = new SettingsRepository();

		return new self(
			$file,
			$version,
			array(
				$settings,
				new SettingsRegistrar(),
				new WrapStylesField( $file, $version ),
				new GiftCheckoutFields( $settings ),
				new ClassicGiftFields( $settings, $file, $version ),
				new GiftDetailsFallback(),
				new GiftPrivacy(),
				new WrapSelection( $settings ),
				new WrapCartSchema( $settings ),
				new WrapBlock( $settings, $file ),
				new GiftReceiptPage( $settings, $file, $version ),
				new Abilities( $settings ),
			)
		);
	}

	/**
	 * Boots the plugin once. Later calls do nothing.
	 *
	 * @return bool True if this call booted the plugin, false if it was already booted.
	 */
	public function boot(): bool {
		if ( $this->booted ) {
			return false;
		}

		$this->booted = true;

		foreach ( $this->services as $service ) {
			$service->register();
		}

		return true;
	}

	/**
	 * Whether the plugin has been booted.
	 *
	 * @return bool
	 */
	public function is_booted(): bool {
		return $this->booted;
	}

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @return string
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public function version(): string {
		return $this->version;
	}
}
