<?php
/**
 * goldapi.io -- paid, per-currency native quotes. Kept as a drop-in alternative if the
 * board ever funds a key. Not the default.
 *
 *   GET https://www.goldapi.io/api/XAU/{CUR}   header: x-access-token: {KEY}
 *   -> { "price": <per troy ounce in CUR>, ... }
 *
 * @package ShariaBoard\IslamicCalc\Providers
 */

namespace ShariaBoard\IslamicCalc\Providers;

use ShariaBoard\IslamicCalc\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GoldApiProvider implements PriceProvider {

	private const BASE = 'https://www.goldapi.io/api/';

	/** @var string */
	private $api_key;

	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	public function id(): string {
		return 'goldapi';
	}

	public function label(): string {
		return 'GoldAPI.io';
	}

	public function is_multi_currency(): bool {
		return true; // Native per-currency endpoints.
	}

	/**
	 * @return array{gold_per_oz:float,silver_per_oz:float,currency:string,source:string}|\WP_Error
	 */
	public function fetch( string $currency ) {
		if ( '' === $this->api_key ) {
			return new \WP_Error( 'no_key', 'GoldAPI.io requires an API key.' );
		}

		$gold = $this->price( 'XAU', $currency );
		if ( is_wp_error( $gold ) ) {
			return $gold;
		}

		$silver = $this->price( 'XAG', $currency );
		if ( is_wp_error( $silver ) ) {
			return $silver;
		}

		return array(
			'gold_per_oz'   => $gold,
			'silver_per_oz' => $silver,
			'currency'      => $currency,
			'source'        => $this->label(),
		);
	}

	/**
	 * @return float|\WP_Error
	 */
	private function price( string $symbol, string $currency ) {
		$data = Http::get_json(
			self::BASE . $symbol . '/' . rawurlencode( $currency ),
			array( 'headers' => array( 'x-access-token' => $this->api_key ) )
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! isset( $data['price'] ) || ! is_numeric( $data['price'] ) || (float) $data['price'] <= 0 ) {
			return new \WP_Error( 'bad_price', sprintf( 'GoldAPI.io returned no usable price for %s/%s.', $symbol, $currency ) );
		}

		return (float) $data['price'];
	}
}
