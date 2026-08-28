<?php
/**
 * GET /pricing?currency=USD -- cached metal prices for one currency.
 *
 * Never errors on a stale cache: it returns the last-known-good value flagged
 * stale:true. It only errors when the currency is invalid (400) or nothing has ever
 * been cached and no manual price exists (503).
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Rest;

use ShariaBoard\IslamicCalc\Services\PricingService;
use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PricingController {

	/** @var SettingsRepository */
	private $settings;

	/** @var PricingService */
	private $pricing;

	public function __construct( SettingsRepository $settings, PricingService $pricing ) {
		$this->settings = $settings;
		$this->pricing  = $pricing;
	}

	public function register( string $namespace ): void {
		register_rest_route(
			$namespace,
			'/pricing',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'args'                => array(
					'currency' => array(
						'required'          => false,
						'sanitize_callback' => static function ( $v ) {
							return Sanitizer::currency( $v );
						},
					),
				),
				'callback'            => array( $this, 'get_pricing' ),
			)
		);
	}

	public function get_pricing( \WP_REST_Request $request ): \WP_REST_Response {
		$enabled  = $this->settings->enabled_currencies();
		$requested = Sanitizer::currency( (string) $request->get_param( 'currency' ) );

		if ( '' === $requested ) {
			$settings  = $this->settings->all();
			$default   = (string) ( $settings['regions']['default_country'] ?? 'US' );
			$requested = (string) ( $settings['regions']['countries'][ $default ]['currency'] ?? $enabled[0] );
		}

		if ( ! in_array( $requested, $enabled, true ) ) {
			return Responder::error(
				'invalid_currency',
				sprintf( 'Currency "%s" is not enabled.', $requested )
			);
		}

		$data = $this->pricing->get_for_currency( $requested );

		if ( null === $data ) {
			return Responder::error(
				'pricing_unavailable',
				'Prices are not available yet. They are refreshed on a schedule; please check back shortly.'
			);
		}

		// Short cache: the real cache is the server-side transient; this just lets a
		// CDN/browser absorb bursts. Stale snapshots get an even shorter window.
		$cache = empty( $data['stale'] ) ? 300 : 60;

		return Responder::ok( $data, 200, $cache );
	}
}
