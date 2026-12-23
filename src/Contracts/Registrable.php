<?php
/**
 * Contract for services that hook into WordPress.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Contracts;

/**
 * A service that adds its WordPress/WooCommerce hooks when the plugin boots.
 */
interface Registrable {

	/**
	 * Adds the service's hooks. Called once per request by Plugin::boot().
	 */
	public function register(): void;
}
