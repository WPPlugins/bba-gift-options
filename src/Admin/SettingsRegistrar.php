<?php
/**
 * Adds the Gift options tab to WooCommerce → Settings.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Admin;

use BuiltByAmit\Giftwell\Contracts\Registrable;

/**
 * Registers the settings page with WooCommerce. The page class, which extends
 * WC_Settings_Page, is only loaded in wp-admin when WooCommerce asks for its pages.
 */
final class SettingsRegistrar implements Registrable {

	/**
	 * The page, created on first use.
	 *
	 * @var SettingsPage|null
	 */
	private ?SettingsPage $page = null;

	/**
	 * Adds the WooCommerce filter.
	 */
	public function register(): void {
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_page' ) );
	}

	/**
	 * Filter callback: appends the Gift options page in wp-admin only.
	 *
	 * @param mixed $pages WooCommerce settings pages.
	 * @return mixed
	 */
	public function add_page( $pages ) {
		if ( ! is_admin() || ! is_array( $pages ) || ! class_exists( 'WC_Settings_Page' ) ) {
			return $pages;
		}

		if ( null === $this->page ) {
			$this->page = new SettingsPage();
		}

		$pages[] = $this->page;

		return $pages;
	}
}
