<?php
/**
 * Runs when Giftwell is deleted from the Plugins screen.
 *
 * Deletes the `giftwell_settings` option only on sites where the store owner turned on
 * "Delete Giftwell settings when the plugin is deleted" (off by default). Orders and order
 * meta (gift fields, wrap snapshots) are never touched: they are the store's records.
 *
 * Standalone on purpose: it does not need the plugin's autoloader or WooCommerce.
 *
 * @package Giftwell
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$giftwell_uninstall_site = static function (): void {
	$settings = get_option( 'giftwell_settings' );
	if ( is_array( $settings ) && 'yes' === ( $settings['delete_data_on_uninstall'] ?? 'no' ) ) {
		delete_option( 'giftwell_settings' );
	}
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $giftwell_site_id ) {
		switch_to_blog( (int) $giftwell_site_id );
		$giftwell_uninstall_site();
		restore_current_blog();
	}
} else {
	$giftwell_uninstall_site();
}
