<?php
/**
 * Checkout block integration for the wrap block's front-end script.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations\Blocks;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Makes the Checkout block load the script that registers the wrap component, before the
 * Checkout block renders its inner blocks. Only loaded when WooCommerce fires
 * `woocommerce_blocks_checkout_block_registration`.
 */
final class WrapBlockIntegration implements IntegrationInterface {

	/**
	 * Integration name.
	 *
	 * @return string
	 */
	public function get_name() {
		return WrapBlock::INTEGRATION_NAME;
	}

	/**
	 * Nothing to set up: scripts are registered on init by WrapBlock.
	 *
	 * @return void
	 */
	public function initialize() {
	}

	/**
	 * Front-end scripts.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( WrapBlock::FRONTEND_SCRIPT );
	}

	/**
	 * Editor scripts: the block type's own editorScript covers the editor.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * No extra data: the component reads the cart's `extensions.giftwell`.
	 *
	 * @return array<string, mixed>
	 */
	public function get_script_data() {
		return array();
	}
}
