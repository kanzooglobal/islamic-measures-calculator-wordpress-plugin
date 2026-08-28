<?php
/**
 * open.er-api.com -- free, keyless FX backup (exchangerate-api's open endpoint).
 *
 *   GET https://open.er-api.com/v6/latest/USD
 *   -> { "result": "success", "rates": { "CAD": 1.41, "GBP": 0.75, ... } }
 *
 * @package ShariaBoard\IslamicCalc\Providers
 */

namespace ShariaBoard\IslamicCalc\Providers;

use ShariaBoard\IslamicCalc\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ErApiFxProvider implements FxProvider {

	private const BASE = 'https://open.er-api.com/v6/latest/';

	public function id(): string {
		return 'fx_erapi';
	}

	/**
	 * @param string            $base    Base currency.
	 * @param array<int,string> $symbols Target currencies.
	 * @return array<string,float>|\WP_Error
	 */
	public function rates( string $base, array $symbols ) {
		$data = Http::get_json( self::BASE . rawurlencode( $base ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ( isset( $data['result'] ) && 'success' !== $data['result'] ) || ! isset( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
			return new \WP_Error( 'bad_fx', 'open.er-api.com returned no usable rates.' );
		}

		$out    = array( $base => 1.0 );
		$wanted = array_unique( $symbols );

		foreach ( $wanted as $code ) {
			if ( isset( $data['rates'][ $code ] ) && is_numeric( $data['rates'][ $code ] ) && (float) $data['rates'][ $code ] > 0 ) {
				$out[ (string) $code ] = (float) $data['rates'][ $code ];
			}
		}

		return $out;
	}
}
