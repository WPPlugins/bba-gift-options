<?php
/**
 * Plugin Name:          BBA Gift Options for WooCommerce
 * Plugin URI:           https://builtbyamit.com/projects/bba-gift-options/
 * Description:          Gift messages, gift wrap and gift receipts for the WooCommerce Cart and Checkout blocks.
 * Version:              1.0.1
 * Requires at least:    6.9
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               Amit
 * Author URI:           https://builtbyamit.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          bba-gift-options
 * WC requires at least: 10.1
 * WC tested up to:      11.3
 *
 * @package Giftwell
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use BuiltByAmit\Giftwell\Plugin;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;

defined( 'ABSPATH' ) || exit;

define( 'GIFTWELL_VERSION', '1.0.1' );
define( 'GIFTWELL_FILE', __FILE__ );
define( 'GIFTWELL_PATH', plugin_dir_path( __FILE__ ) );

// A missing autoloader means an incomplete install; stay inactive rather than fatal.
if ( ! is_readable( GIFTWELL_PATH . 'vendor/autoload.php' ) ) {
	return;
}

require_once GIFTWELL_PATH . 'vendor/autoload.php';

/**
 * Returns the plugin's single composition root.
 *
 * @return Plugin
 */
function giftwell(): Plugin {
	static $plugin = null;

	if ( null === $plugin ) {
		$plugin = Plugin::create( GIFTWELL_FILE, GIFTWELL_VERSION );
	}

	return $plugin;
}

register_activation_hook(
	GIFTWELL_FILE,
	static function (): void {
		( new SettingsRepository() )->install_defaults();
	}
);

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( FeaturesUtil::class ) ) {
			FeaturesUtil::declare_compatibility( 'custom_order_tables', GIFTWELL_FILE, true );
			FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', GIFTWELL_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		// WooCommerce fires woocommerce_loaded earlier on plugins_loaded; without it, do nothing.
		if ( ! did_action( 'woocommerce_loaded' ) ) {
			return;
		}

		if ( giftwell()->boot() ) {
			/**
			 * Fires once after Giftwell has booted.
			 *
			 * @since 0.1.0
			 *
			 * @param Plugin $plugin The plugin instance.
			 */
			do_action( 'giftwell_loaded', giftwell() );
		}
	}
);
