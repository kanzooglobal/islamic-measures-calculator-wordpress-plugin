<?php
/**
 * Unit conversions.
 *
 * THE IMPORTANT ONE (decision D1):
 *
 * Precious metals are traded and quoted per TROY ounce (31.1035 g). The imperial
 * "oz" figures shown in the board's standards table are AVOIRDUPOIS ounces
 * (28.3495 g) -- e.g. 87.48 g / 3.09 oz => 28.35 g/oz. Those are a human-readable
 * display conversion ONLY.
 *
 * Using the displayed avoirdupois oz to value gold or silver would overstate every
 * Nisab by ~9.7%. All monetary maths therefore goes: grams -> TROY oz -> price.
 * Weights are stored in grams; the displayed oz string is never parsed for maths.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Units {

	/** Grams in one troy ounce. The ONLY correct divisor for gold/silver money. */
	public const GRAMS_PER_TROY_OUNCE = 31.1034768;

	/** Grams in one avoirdupois ounce. DISPLAY ONLY -- never use for metal pricing. */
	public const GRAMS_PER_AVOIRDUPOIS_OUNCE = 28.349523125;

	/** Grams in one tola (South-Asian unit; not used for US display, kept for future i18n). */
	public const GRAMS_PER_TOLA = 11.6638038;

	/** Kilometres in one mile (Safar conversion). */
	public const KM_PER_MILE = 1.609344;

	/** Grams -> troy ounces. Use this for all gold/silver valuation. */
	public static function grams_to_troy_oz( float $grams ): float {
		return $grams / self::GRAMS_PER_TROY_OUNCE;
	}

	/** Troy ounces -> grams. */
	public static function troy_oz_to_grams( float $troy_oz ): float {
		return $troy_oz * self::GRAMS_PER_TROY_OUNCE;
	}

	/** Grams -> avoirdupois ounces. Display only (matches the board's table). */
	public static function grams_to_avoirdupois_oz( float $grams ): float {
		return $grams / self::GRAMS_PER_AVOIRDUPOIS_OUNCE;
	}

	/** Kilometres -> miles. */
	public static function km_to_miles( float $km ): float {
		return $km / self::KM_PER_MILE;
	}

	/** Miles -> kilometres. */
	public static function miles_to_km( float $miles ): float {
		return $miles * self::KM_PER_MILE;
	}

	/**
	 * Value a weight of metal, given a price quoted per TROY ounce.
	 *
	 * @param float $grams        Weight in grams (as stored in the standards rows).
	 * @param float $price_per_oz Metal price per troy ounce, in the target currency.
	 * @return float Monetary value in the same currency as $price_per_oz.
	 */
	public static function value_of_metal( float $grams, float $price_per_oz ): float {
		if ( $grams <= 0 || $price_per_oz <= 0 ) {
			return 0.0;
		}
		return self::grams_to_troy_oz( $grams ) * $price_per_oz;
	}
}
