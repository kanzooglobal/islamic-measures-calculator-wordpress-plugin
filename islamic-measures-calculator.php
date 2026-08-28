<?php
/**
 * Plugin Name:       Islamic Measures & Calculator
 * Plugin URI:        https://kanzooglobal.com/
 * Description:       Official Sharia standards and live Zakat, Qurbani, Fitr & Fidya, Mahr and Safar calculators in one interactive widget. Fixed Islamic standards stay authoritative and admin-editable; monetary equivalents update automatically from cached metal prices. Single shortcode: [islamic_calculator].
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Kanzoo Global
 * Author URI:        https://kanzooglobal.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       islamic-measures-calculator
 * Domain Path:       /languages
 *
 * Built for the Sharia Board of America. Architecture follows the house pattern
 * (provider -> cached service -> WP-Cron -> REST; the browser never calls upstream
 * feeds directly), with a bundled React frontend for the interactive experience.
 *
 * @package ShariaBoard\IslamicCalc
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'IMC_VERSION', '1.0.0' );
define( 'IMC_FILE', __FILE__ );
define( 'IMC_DIR', plugin_dir_path( __FILE__ ) );
define( 'IMC_URL', plugin_dir_url( __FILE__ ) );
define( 'IMC_BUILD', IMC_DIR . 'build/' );
define( 'IMC_BUILD_URL', IMC_URL . 'build/' );

/**
 * Autoloading.
 *
 * PSR-4 is declared in composer.json so the codebase is standards-compliant and
 * `composer dump-autoload` works for anyone who wants it. But the plugin has no
 * runtime Composer dependencies, so we ship a tiny PSR-4 SPL autoloader and use
 * Composer's only when a vendor/ directory is actually present. Result: drop the
 * plugin into WordPress and it just works -- no install step, nothing to build on
 * the server. (Same "predictable and fast" spirit as the explicit class manifest
 * in raf-prayer-timings, without hand-maintaining a require list.)
 */
if ( is_readable( IMC_DIR . 'vendor/autoload.php' ) ) {
	require_once IMC_DIR . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( $class ) {
			$prefix = 'ShariaBoard\\IslamicCalc\\';
			$len    = strlen( $prefix );

			if ( 0 !== strncmp( $prefix, $class, $len ) ) {
				return; // Not ours.
			}

			$relative = substr( $class, $len );
			$path     = IMC_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	);
}

/**
 * Cron wiring -- registered on every load so WP-Cron always sees the recurrence and
 * the handler when it fires, and so the schedule name exists during activation.
 */
add_filter( 'cron_schedules', array( '\ShariaBoard\IslamicCalc\Cron', 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
add_action( \ShariaBoard\IslamicCalc\Cron::HOOK, array( '\ShariaBoard\IslamicCalc\Cron', 'run' ) );

/**
 * Lifecycle.
 */
register_activation_hook( IMC_FILE, array( '\ShariaBoard\IslamicCalc\Activator', 'activate' ) );
register_deactivation_hook( IMC_FILE, array( '\ShariaBoard\IslamicCalc\Deactivator', 'deactivate' ) );

/**
 * Boot.
 */
add_action(
	'plugins_loaded',
	static function () {
		\ShariaBoard\IslamicCalc\Plugin::instance()->boot();
	}
);
