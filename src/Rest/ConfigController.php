<?php
/**
 * GET /config -- region defaults, currencies, enabled modules, zakat defaults,
 * appearance. Never includes the pricing block or any secret (built via Projector).
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Rest;

use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Support\Projector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ConfigController {

	/** @var SettingsRepository */
	private $settings;

	public function __construct( SettingsRepository $settings ) {
		$this->settings = $settings;
	}

	public function register( string $namespace ): void {
		register_rest_route(
			$namespace,
			'/config',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( $this, 'get_config' ),
			)
		);
	}

	public function get_config(): \WP_REST_Response {
		return Responder::ok( Projector::config( $this->settings->all() ), 200, 300 );
	}
}
