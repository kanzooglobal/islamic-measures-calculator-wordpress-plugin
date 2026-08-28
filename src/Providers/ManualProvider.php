<?php
/**
 * Manual provider -- always available, needs no connectivity.
 *
 * The board types today's gold/silver price per troy ounce in settings. This is a
 * legitimate, scholar-used approach (traditional calculators ask the user to get the
 * price from a jeweler) and it is our ultimate fallback: the tool can launch and keep
 * working with no external API at all.
 *
 * @package ShariaBoard\IslamicCalc\Providers
 */

namespace ShariaBoard\IslamicCalc\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ManualProvider implements PriceProvider {

	/** @var array<string,mixed> The pricing.manual settings block. */
	private $manual;

	/**
	 * @param array<string,mixed> $manual { enabled, gold_per_oz, silver_per_oz, currency }
	 */
	public function __construct( array $manual ) {
		$this->manual = $manual;
	}

	public function id(): string {
		return 'manual';
	}

	public function label(): string {
		return __( 'Manual (admin-entered)', 'islamic-measures-calculator' );
	}

	public function is_multi_currency(): bool {
		return false; // Quotes only in the admin-configured currency.
	}

	/**
	 * @param string $currency Ignored; returns the admin-configured currency.
	 * @return array{gold_per_oz:float,silver_per_oz:float,currency:string,source:string}|\WP_Error
	 */
	public function fetch( string $currency ) {
		$gold   = isset( $this->manual['gold_per_oz'] ) ? (float) $this->manual['gold_per_oz'] : 0.0;
		$silver = isset( $this->manual['silver_per_oz'] ) ? (float) $this->manual['silver_per_oz'] : 0.0;

		if ( $gold <= 0 && $silver <= 0 ) {
			return new \WP_Error( 'manual_unset', 'No manual metal prices have been entered.' );
		}

		return array(
			'gold_per_oz'   => $gold,
			'silver_per_oz' => $silver,
			'currency'      => ! empty( $this->manual['currency'] ) ? (string) $this->manual['currency'] : 'USD',
			'source'        => $this->label(),
		);
	}
}
