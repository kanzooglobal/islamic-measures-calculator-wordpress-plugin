<?php
/**
 * gold-api.com -- the recommended free default. No API key, no rate limit.
 *
 *   GET https://api.gold-api.com/price/XAU  -> gold,   USD per troy ounce
 *   GET https://api.gold-api.com/price/XAG  -> silver, USD per troy ounce
 *
 * USD-only, so it is not multi-currency; PricingService derives CAD/GBP via FX.
 * Because visitors read a server-side cache and only cron fetches, this costs nothing
 * at any traffic level.
 *
 * @package ShariaBoard\IslamicCalc\Providers
 */

namespace ShariaBoard\IslamicCalc\Providers;

use ShariaBoard\IslamicCalc\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GoldApiFreeProvider implements PriceProvider {

	private const BASE = 'https://api.gold-api.com/price/';

	public function id(): string {
		return 'goldapi_free';
	}

	public function label(): string {
		return 'gold-api.com';
	}

	public function is_multi_currency(): bool {
		return false; // Quotes USD only.
	}

	/**
	 * @param string $currency Ignored; always returns USD.
	 * @return array{gold_per_oz:float,silver_per_oz:float,currency:string,source:string}|\WP_Error
	 */
	public function fetch( string $currency ) {
		$gold = $this->price( 'XAU' );
		if ( is_wp_error( $gold ) ) {
			return $gold;
		}

		$silver = $this->price( 'XAG' );
		if ( is_wp_error( $silver ) ) {
			return $silver;
		}

		return array(
			'gold_per_oz'   => $gold,
			'silver_per_oz' => $silver,
			'currency'      => 'USD',
			'source'        => $this->label(),
		);
	}

	/**
	 * One symbol's spot price. gold-api returns e.g.
	 * { "price": 4053.7, "currency": "USD", "symbol": "XAU", ... }
	 *
	 * @return float|\WP_Error
	 */
	private function price( string $symbol ) {
		$data = Http::get_json( self::BASE . $symbol );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! isset( $data['price'] ) || ! is_numeric( $data['price'] ) || (float) $data['price'] <= 0 ) {
			return new \WP_Error( 'bad_price', sprintf( 'gold-api.com returned no usable price for %s.', $symbol ) );
		}

		return (float) $data['price'];
	}
}
