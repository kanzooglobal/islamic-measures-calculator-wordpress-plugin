<?php
/**
 * Composition root. A single readable place where every collaborator is
 * constructed and wired -- the same role class-plugin.php plays in
 * raf-prayer-timings, organised under PSR-4.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc;

use ShariaBoard\IslamicCalc\Admin\Menu as AdminMenu;
use ShariaBoard\IslamicCalc\Rest\Controller as RestController;
use ShariaBoard\IslamicCalc\Services\PricingService;
use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Services\StandardsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @var SettingsRepository */
	private $settings;

	/** @var StandardsRepository */
	private $standards;

	/** @var PricingService */
	private $pricing;

	/** @var bool Guard against double-boot. */
	private $booted = false;

	private function __construct() {
		$this->settings  = new SettingsRepository();
		$this->standards = new StandardsRepository();
		$this->pricing   = new PricingService( $this->settings );
	}

	/** Singleton accessor. */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function settings(): SettingsRepository {
		return $this->settings;
	}

	public function standards(): StandardsRepository {
		return $this->standards;
	}

	public function pricing(): PricingService {
		return $this->pricing;
	}

	/** Wire everything into WordPress. */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain(
			'islamic-measures-calculator',
			false,
			dirname( plugin_basename( IMC_FILE ) ) . '/languages'
		);

		// Run any pending data migrations (e.g. plugin files updated without re-activation).
		Activator::maybe_upgrade();

		( new Assets() )->hooks();
		( new Shortcode( $this->settings, $this->standards, $this->pricing ) )->hooks();
		( new RestController( $this->settings, $this->standards, $this->pricing ) )->hooks();

		if ( is_admin() ) {
			( new AdminMenu( $this->settings, $this->standards, $this->pricing ) )->hooks();
		}
	}
}
