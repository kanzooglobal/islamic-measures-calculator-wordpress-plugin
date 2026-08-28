<?php
/**
 * frankfurter.dev -- free, keyless FX using European Central Bank reference rates.
 * The default FX source used to convert USD metal prices into CAD/GBP.
 *
 *   GET https://api.frankfurter.dev/v1/latest?base=USD&symbols=CAD,GBP
 *   -> { "base": "USD", "rates": { "CAD": 1.41, "GBP": 0.75 } }
 *
 * @package ShariaBoard\IslamicCalc\Providers
 */

namespace ShariaBoard\IslamicCalc\Providers;

use ShariaBoard\IslamicCalc\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FrankfurterFxProvider implements FxProvider {

	private const BASE = 'https://api.frankfurter.dev/v1/latest';

	public function id(): string {
		return 'fx_frankfurter';
	}

	/**
	 * @param string            $base    Base currency.
	 * @param array<int,string> $symbols Target currencies.
	 * @return array<string,float>|\WP_Error
	 */
	public function rates( string $base, array $symbols ) {
		// The base never needs converting; ask only for the others.
		$targets = array_values( array_diff( array_unique( $symbols ), array( $base ) ) );

		// Nothing to fetch -- everything is the base currency.
		if ( empty( $targets ) ) {
			return array( $base => 1.0 );
		}

		$url = add_query_arg(
			array(
				'base'    => $base,
				'symbols' => implode( ',', $targets ),
			),
			self::BASE
		);

		$data = Http::get_json( $url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! isset( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
			return new \WP_Error( 'bad_fx', 'frankfurter.dev returned no rates.' );
		}

		$out = array( $base => 1.0 );
		foreach ( $data['rates'] as $code => $rate ) {
			if ( is_numeric( $rate ) && (float) $rate > 0 ) {
				$out[ (string) $code ] = (float) $rate;
			}
		}

		return $out;
	}
}
