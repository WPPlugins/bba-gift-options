<?php
/**
 * The gift wrap block on the Checkout block.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations\Blocks;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;

/**
 * Registers `giftwell/checkout-wrap`, an inner block of the Checkout fields block, and its
 * scripts. The scripts come from build/checkout-wrap (`npm run build`; built at release).
 *
 * Stores keep their saved Checkout page: when the page has no wrap block, one is added
 * on the server right after the Additional information block (where the gift fields
 * are), or before the Place order block. A block the merchant placed stays where it is.
 * Nothing is added or shown while gift options are off or no style is offered.
 */
final class WrapBlock implements Registrable {

	public const BLOCK_NAME = 'giftwell/checkout-wrap';

	public const EDITOR_SCRIPT = 'giftwell-checkout-wrap-editor';

	public const FRONTEND_SCRIPT = 'giftwell-checkout-wrap';

	public const STYLE = 'giftwell-checkout-wrap';

	public const INTEGRATION_NAME = 'giftwell-checkout-wrap';

	private const PARENT_BLOCK = 'woocommerce/checkout-fields-block';

	private const AFTER_BLOCK = 'woocommerce/checkout-additional-information-block';

	private const BEFORE_BLOCK = 'woocommerce/checkout-actions-block';

	/**
	 * Scripts the front end uses from WooCommerce, which its build cannot detect.
	 */
	private const FRONTEND_DEPENDENCIES = array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wc-price-format' );

	/**
	 * Settings.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Main plugin file.
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings    Settings repository.
	 * @param string             $plugin_file Main plugin file.
	 */
	public function __construct( SettingsRepository $settings, string $plugin_file ) {
		$this->settings    = $settings;
		$this->plugin_file = $plugin_file;
	}

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		if ( did_action( 'init' ) ) {
			$this->register_assets();
			$this->register_block();
		} else {
			add_action( 'init', array( $this, 'register_assets' ) );
			add_action( 'init', array( $this, 'register_block' ) );
		}

		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
		add_filter( 'render_block_data', array( $this, 'add_to_checkout' ) );
	}

	/**
	 * Registers the scripts and the style from the build.
	 */
	public function register_assets(): void {
		$dir = plugin_dir_path( $this->plugin_file ) . 'build/checkout-wrap/';
		$url = plugin_dir_url( $this->plugin_file ) . 'build/checkout-wrap/';

		$scripts = array(
			self::EDITOR_SCRIPT   => array( 'index', array() ),
			self::FRONTEND_SCRIPT => array( 'frontend', self::FRONTEND_DEPENDENCIES ),
		);

		$version = '';
		foreach ( $scripts as $handle => list( $name, $extra ) ) {
			$asset_file = $dir . $name . '.asset.php';
			if ( ! is_readable( $asset_file ) ) {
				continue;
			}
			$asset   = require $asset_file;
			$deps    = is_array( $asset ) && isset( $asset['dependencies'] ) ? (array) $asset['dependencies'] : array();
			$version = is_array( $asset ) && isset( $asset['version'] ) ? (string) $asset['version'] : '';

			wp_register_script( $handle, $url . $name . '.js', array_values( array_unique( array_merge( $deps, $extra ) ) ), $version, true );
			wp_set_script_translations( $handle, 'bba-gift-options' );
		}

		if ( is_readable( $dir . 'style-index.css' ) ) {
			wp_register_style( self::STYLE, $url . 'style-index.css', array(), $version );
			wp_style_add_data( self::STYLE, 'rtl', 'replace' );
		}
	}

	/**
	 * Registers the block type from block.json.
	 */
	public function register_block(): void {
		register_block_type(
			plugin_dir_path( $this->plugin_file ) . 'assets/blocks/checkout-wrap',
			array( 'render_callback' => array( $this, 'render' ) )
		);
	}

	/**
	 * Adds the front-end script to the Checkout block.
	 *
	 * @param mixed $registry WooCommerce integration registry.
	 */
	public function register_integration( $registry ): void {
		if ( is_object( $registry ) && method_exists( $registry, 'register' ) && ! $registry->is_registered( self::INTEGRATION_NAME ) ) {
			$registry->register( new WrapBlockIntegration() );
		}
	}

	/**
	 * Renders the element the Checkout block mounts the component on, or nothing when the
	 * wrap is not offered. The saved markup is never printed: the element is built here
	 * and escaped, so nothing stored in post content reaches the page.
	 *
	 * @param mixed $attributes Block attributes; only a custom class name is used.
	 * @param mixed $content    Saved markup (ignored).
	 * @return string
	 */
	public function render( $attributes = array(), $content = '' ): string {
		unset( $content );
		if ( ! $this->is_offered() ) {
			return '';
		}

		$classes = array( 'wp-block-giftwell-checkout-wrap' );
		if ( is_array( $attributes ) && isset( $attributes['className'] ) && is_string( $attributes['className'] ) ) {
			$names = preg_split( '/\s+/', $attributes['className'] );
			foreach ( false === $names ? array() : $names as $name ) {
				// Keep only names that are already valid; drop anything sanitizing would change.
				if ( '' !== $name && sanitize_html_class( $name ) === $name ) {
					$classes[] = $name;
				}
			}
		}

		return '<div class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '" data-block-name="' . esc_attr( self::BLOCK_NAME ) . '"></div>';
	}

	/**
	 * `render_block_data`: adds the wrap block to the Checkout fields block when missing.
	 *
	 * @param mixed $block Parsed block.
	 * @return mixed
	 */
	public function add_to_checkout( $block ) {
		if ( ! is_array( $block ) || self::PARENT_BLOCK !== ( $block['blockName'] ?? null ) ) {
			return $block;
		}

		$inner = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
		$names = array_column( $inner, 'blockName' );
		if ( in_array( self::BLOCK_NAME, $names, true ) || ! $this->is_offered() ) {
			return $block;
		}

		$after = array_search( self::AFTER_BLOCK, $names, true );
		if ( false !== $after ) {
			$position = (int) $after + 1;
		} else {
			$before   = array_search( self::BEFORE_BLOCK, $names, true );
			$position = false !== $before ? (int) $before : count( $inner );
		}

		array_splice( $inner, $position, 0, array( $this->parsed_block() ) );
		$block['innerBlocks']  = $inner;
		$block['innerContent'] = $this->insert_placeholder(
			isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array(),
			$position
		);

		return $block;
	}

	/**
	 * Whether the wrap is offered at all: gift options on and at least one style enabled.
	 *
	 * @return bool
	 */
	private function is_offered(): bool {
		$settings = $this->settings->get();
		return $settings->is_enabled() && array() !== $settings->enabled_wrap_styles();
	}

	/**
	 * The wrap block as parse_blocks() would return it.
	 *
	 * @return array<string, mixed>
	 */
	private function parsed_block(): array {
		$html = $this->render();
		return array(
			'blockName'    => self::BLOCK_NAME,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $html,
			'innerContent' => array( $html ),
		);
	}

	/**
	 * Inserts a null placeholder (one per inner block) for the block at $position.
	 *
	 * @param array<int, string|null> $content  Inner content.
	 * @param int                     $position Inner block index of the new block.
	 * @return array<int, string|null>
	 */
	private function insert_placeholder( array $content, int $position ): array {
		$seen = 0;
		foreach ( $content as $index => $chunk ) {
			if ( null !== $chunk ) {
				continue;
			}
			if ( $seen === $position ) {
				array_splice( $content, $index, 0, array( null ) );
				return $content;
			}
			++$seen;
		}

		// After the last inner block: before the parent's closing markup.
		$last = count( $content ) - 1;
		if ( $last >= 0 && null !== $content[ $last ] ) {
			array_splice( $content, $last, 0, array( null ) );
			return $content;
		}

		$content[] = null;
		return $content;
	}
}
