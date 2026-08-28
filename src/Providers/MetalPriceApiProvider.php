<?php
/**
 * metalpriceapi.com -- paid/limited, per-currency native quotes. The intended upgrade
 * path when the board wants FX-free target-currency pricing.
 *
 *   GET https://api.metalpriceapi.com/v1/latest?api_key={KEY}&base={CUR}&currencies=XAU,XAG
 *
 * metalpriceapi returns `rates` as "how many units of the currency equals 1 base unit".
 * For a metal symbol that is troy-ounces-per-base-unit, so the price of one troy ounce
 * in the base currency is 1 / rate.
 *
 * NOTE: the exact rate orientation should be confirmed with a live key before this is
 * made the default; the free gold-api.com path (the shipped default) is fully verified.
 *
 * @package ShariaBoard\IslamicCalc\Providers
 */

namespace ShariaBoard\IslamicCalc\Providers;

use ShariaBoard\IslamicCalc\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MetalPriceApiProvider implements PriceProvider {

	private const BASE = 'https://api.metalpriceapi.com/v1/latest';

	/** @var string */
	private $api_key;

	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	public function id(): string {
		return 'metalpriceapi';
	}

	public function label(): string {
		return 'metalpriceapi.com';
	}

	public function is_multi_currency(): bool {
		return true;
	}

	/**
	 * @return array{gold_per_oz:float,silver_per_oz:float,currency:string,source:string}|\WP_Error
	 */
	public function fetch( string $currency ) {
		if ( '' === $this->api_key ) {
			return new \WP_Error( 'no_key', 'metalpriceapi.com requires an API key.' );
		}

		$url = add_query_arg(
			array(
				'api_key'    => $this->api_key,
				'base'       => $currency,
				'currencies' => 'XAU,XAG',
			),
			self::BASE
		);

		$data = Http::get_json( $url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data['success'] ) || ! isset( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : 'metalpriceapi.com returned an error.';
			return new \WP_Error( 'upstream_error', $msg );
		}

		$gold   = $this->per_oz( $data['rates'], 'XAU' );
		$silver = $this->per_oz( $data['rates'], 'XAG' );

		if ( null === $gold || null === $silver ) {
			return new \WP_Error( 'bad_price', 'metalpriceapi.com response was missing XAU/XAG rates.' );
		}

		return array(
			'gold_per_oz'   => $gold,
			'silver_per_oz' => $silver,
			'currency'      => $currency,
			'source'        => $this->label(),
		);
	}

	/**
	 * Convert a metal rate to a price per troy ounce in the base currency.
	 * Handles both orientations metalpriceapi exposes (rate, or an explicit inverse).
	 */
	private function per_oz( array $rates, string $symbol ): ?float {
		// Preferred: an explicit per-ounce field, when present.
		if ( isset( $rates[ $symbol . 'USD' ] ) && is_numeric( $rates[ $symbol . 'USD' ] ) && (float) $rates[ $symbol . 'USD' ] > 0 ) {
			return (float) $rates[ $symbol . 'USD' ];
		}

		if ( isset( $rates[ $symbol ] ) && is_numeric( $rates[ $symbol ] ) && (float) $rates[ $symbol ] > 0 ) {
			return 1.0 / (float) $rates[ $symbol ];
		}

		return null;
	}
}
