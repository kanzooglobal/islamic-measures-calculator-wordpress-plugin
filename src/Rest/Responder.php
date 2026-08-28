<?php
/**
 * Shared REST response helpers. One place maps a WP_Error to an HTTP status and the
 * documented { error, message } body, mirroring the respond() mapper in
 * raf-prayer-timings' Rest class.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Responder {

	/** error code -> HTTP status (doc 05). */
	private const STATUS = array(
		'invalid_currency'    => 400,
		'invalid_params'      => 400,
		'unknown_row'         => 404,
		'row_in_use'          => 409,
		'validation_failed'   => 422,
		'order_mismatch'      => 422,
		'refresh_throttled'   => 429,
		'pricing_unavailable' => 503,
		'upstream_error'      => 502,
	);

	/**
	 * A success response with optional cache header.
	 *
	 * @param mixed $data       Payload.
	 * @param int   $status     HTTP status.
	 * @param int   $cache_secs Cache-Control max-age (0 = no cache header).
	 */
	public static function ok( $data, int $status = 200, int $cache_secs = 0 ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, $status );

		if ( $cache_secs > 0 ) {
			$response->header( 'Cache-Control', 'public, max-age=' . $cache_secs );
		}

		return $response;
	}

	/** A structured error response. */
	public static function error( string $code, string $message, ?int $status = null, array $extra = array() ): \WP_REST_Response {
		$status = $status ?? ( self::STATUS[ $code ] ?? 400 );
		$body   = array_merge(
			array(
				'error'   => $code,
				'message' => $message,
			),
			$extra
		);

		return new \WP_REST_Response( $body, $status );
	}

	/** Map a WP_Error (from a service) to a response. */
	public static function from_wp_error( \WP_Error $error ): \WP_REST_Response {
		$code    = $error->get_error_code() ?: 'error';
		$data    = $error->get_error_data();
		$status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : ( self::STATUS[ $code ] ?? 500 );

		return self::error( (string) $code, $error->get_error_message(), $status );
	}
}
