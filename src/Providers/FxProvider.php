<?php
/**
 * FX provider contract. Used only when the metal provider quotes in a single currency
 * and the tool needs other currencies (e.g. gold-api.com is USD-only, so CAD/GBP are
 * derived from central-bank reference rates).
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface FxProvider {

	/** Stable id, matching SettingsRepository::FX_SOURCES. */
	public function id(): string;

	/**
	 * Conversion rates FROM $base TO each requested symbol.
	 *
	 * The returned map is "1 unit of $base = rate units of symbol". $base itself is
	 * always present with a rate of 1.0.
	 *
	 * @param string             $base    Base currency (what the metal is priced in).
	 * @param array<int,string>  $symbols Target currencies.
	 * @return array<string,float>|\WP_Error
	 */
	public function rates( string $base, array $symbols );
}
