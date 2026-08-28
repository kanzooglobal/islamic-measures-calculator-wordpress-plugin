<?php
/**
 * Uninstall.
 *
 * Runs only when the user deletes the plugin from the Plugins screen. By default we
 * KEEP the board's data -- a curated set of Islamic standards is expensive to recreate
 * and deleting a plugin is rarely meant to destroy it. Data is removed only if the
 * admin explicitly turned on "remove all data on uninstall" in settings.
 *
 * There is no user financial data to remove: none is ever stored (all Zakat maths runs
 * in the browser).
 *
 * @package ShariaBoard\IslamicCalc
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$imc_settings = get_option( 'islamic_calc_settings', array() );
$imc_purge    = is_array( $imc_settings ) && ! empty( $imc_settings['advanced']['delete_on_uninstall'] );

if ( ! $imc_purge ) {
	return;
}

delete_option( 'islamic_calc_settings' );
delete_option( 'islamic_calc_standards' );
delete_option( 'islamic_calc_pricing' );
delete_option( 'islamic_calc_schema_version' );

// Clear any cached price transients we created.
global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\_transient\_imc\_pricing\_%'
	    OR option_name LIKE '\_transient\_timeout\_imc\_pricing\_%'"
);

wp_clear_scheduled_hook( 'imc_pricing_refresh_event' );
