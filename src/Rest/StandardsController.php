<?php
/**
 * GET /standards -- the editable standards rows that feed both the persistent table
 * and every module. Monetary equivalents are intentionally NOT included; the client
 * computes them from /pricing so figures update live with the currency.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Rest;

use ShariaBoard\IslamicCalc\Services\StandardsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StandardsController {

	/** @var StandardsRepository */
	private $standards;

	public function __construct( StandardsRepository $standards ) {
		$this->standards = $standards;
	}

	public function register( string $namespace ): void {
		register_rest_route(
			$namespace,
			'/standards',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( $this, 'get_standards' ),
			)
		);
	}

	public function get_standards(): \WP_REST_Response {
		return Responder::ok(
			array(
				'rows'         => $this->standards->to_client(),
				'generated_at' => time(),
			),
			200,
			300
		);
	}
}
