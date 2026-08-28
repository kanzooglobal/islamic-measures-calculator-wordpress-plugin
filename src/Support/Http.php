<?php
/**
 * Tiny HTTP-JSON helper. The single place upstream feeds are fetched, so timeouts,
 * TLS verification, response-code handling and JSON decoding are consistent and
 * testable in one spot. Providers depend only on this.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Http {

	/**
	 * GET a URL and decode a JSON body to an associative array.
	 *
	 * @param string              $url  Absolute URL.
	 * @param array<string,mixed> $args Extra wp_remote_get args (merged over defaults).
	 * @return array<string,mixed>|\WP_Error Decoded array, or a WP_Error on any failure.
	 */
	public static function get_json( string $url, array $args = array() ) {
		$defaults = array(
			'timeout'    => 10,
			'sslverify'  => true,
			'user-agent' => 'IslamicMeasuresCalculator/' . ( defined( 'IMC_VERSION' ) ? IMC_VERSION : '1.0.0' ) . '; ' . home_url( '/' ),
			'headers'    => array( 'Accept' => 'application/json' ),
		);

		$response = wp_remote_get( $url, array_merge( $defaults, $args ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error(
				'http_error',
				sprintf( 'Upstream returned HTTP %d.', $code ),
				array( 'status' => $code )
			);
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'bad_json', 'Upstream returned a response that was not valid JSON.' );
		}

		return $data;
	}
}
