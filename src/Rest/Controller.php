<?php
/**
 * REST registrar for the islamic-calc/v1 namespace.
 *
 * The browser talks ONLY to this namespace -- never to a third-party feed -- so keys
 * stay server-side and caching/rate-limiting are centralized. Public reads are
 * cache-backed and open; every write requires manage_options + the wp_rest nonce.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Rest;

use ShariaBoard\IslamicCalc\Services\PricingService;
use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Services\StandardsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Controller {

	public const REST_NAMESPACE = 'islamic-calc/v1';

	/** @var SettingsRepository */
	private $settings;

	/** @var StandardsRepository */
	private $standards;

	/** @var PricingService */
	private $pricing;

	public function __construct( SettingsRepository $settings, StandardsRepository $standards, PricingService $pricing ) {
		$this->settings  = $settings;
		$this->standards = $standards;
		$this->pricing   = $pricing;
	}

	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	public function register(): void {
		$public = array( new ConfigController( $this->settings ), new StandardsController( $this->standards ), new PricingController( $this->settings, $this->pricing ) );
		$admin  = new AdminController( $this->settings, $this->standards, $this->pricing );

		foreach ( $public as $controller ) {
			$controller->register( self::REST_NAMESPACE );
		}
		$admin->register( self::REST_NAMESPACE );
	}

	/**
	 * Capability gate for every write route. WordPress separately validates the
	 * wp_rest nonce for cookie-authenticated requests, so this + the nonce together
	 * satisfy the "capability check plus nonce" requirement.
	 */
	public static function require_admin(): bool {
		return current_user_can( 'manage_options' );
	}
}
