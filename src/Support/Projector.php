<?php
/**
 * Client projections -- the ONE place server state is turned into something a browser
 * is allowed to see.
 *
 * Security posture: `pricing.api_key` is the only secret in this plugin. Rather than
 * remembering to strip it at each of the several places data reaches the client (the
 * boot payload, GET /config, the admin app), every path goes through here and builds
 * an explicit allow-list. A new secret added to settings tomorrow is invisible to the
 * browser by default, because it simply will not appear in these arrays.
 *
 * Mirrors the PrayerDay::to_client() idiom already used in raf-prayer-timings.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Support;

use ShariaBoard\IslamicCalc\Services\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Projector {

	/** Currency display metadata for the currencies we support. */
	private const CURRENCY_META = array(
		'USD' => array( 'symbol' => '$', 'label' => 'US Dollar' ),
		'CAD' => array( 'symbol' => 'CA$', 'label' => 'Canadian Dollar' ),
		'GBP' => array( 'symbol' => '£', 'label' => 'British Pound' ),
		'EUR' => array( 'symbol' => '€', 'label' => 'Euro' ),
		'AUD' => array( 'symbol' => 'A$', 'label' => 'Australian Dollar' ),
		'SAR' => array( 'symbol' => 'SR', 'label' => 'Saudi Riyal' ),
		'AED' => array( 'symbol' => 'DH', 'label' => 'UAE Dirham' ),
		'PKR' => array( 'symbol' => '₨', 'label' => 'Pakistani Rupee' ),
		'INR' => array( 'symbol' => '₹', 'label' => 'Indian Rupee' ),
		'BDT' => array( 'symbol' => '৳', 'label' => 'Bangladeshi Taka' ),
		'IDR' => array( 'symbol' => 'Rp', 'label' => 'Indonesian Rupiah' ),
		'MYR' => array( 'symbol' => 'RM', 'label' => 'Malaysian Ringgit' ),
		'ZAR' => array( 'symbol' => 'R', 'label' => 'South African Rand' ),
		'NGN' => array( 'symbol' => '₦', 'label' => 'Nigerian Naira' ),
		'TRY' => array( 'symbol' => '₺', 'label' => 'Turkish Lira' ),
		'EGP' => array( 'symbol' => 'E£', 'label' => 'Egyptian Pound' ),
	);

	/**
	 * Public config: regions, currencies, modules, zakat defaults, season, appearance.
	 * Deliberately does NOT include `pricing` -- prices go through pricing() and the
	 * key never goes anywhere.
	 *
	 * @param array<string,mixed> $settings Full settings from SettingsRepository::all().
	 * @return array<string,mixed>
	 */
	public static function config( array $settings ): array {
		$countries = array();
		foreach ( (array) ( $settings['regions']['countries'] ?? array() ) as $code => $c ) {
			$countries[] = array(
				'code'      => (string) $code,
				'label'     => (string) ( $c['label'] ?? $code ),
				'currency'  => (string) ( $c['currency'] ?? 'USD' ),
				'overrides' => array(
					'fitr_amount'  => $c['overrides']['fitr_amount'] ?? null,
					'fidya_amount' => $c['overrides']['fidya_amount'] ?? null,
				),
			);
		}

		$currencies = array();
		foreach ( (array) ( $settings['regions']['enabled_currencies'] ?? array() ) as $code ) {
			$meta         = self::CURRENCY_META[ $code ] ?? array( 'symbol' => $code, 'label' => $code );
			$currencies[] = array(
				'code'   => (string) $code,
				'symbol' => $meta['symbol'],
				'label'  => $meta['label'],
			);
		}

		return array(
			'regions'    => array(
				'default_country' => (string) ( $settings['regions']['default_country'] ?? 'US' ),
				'countries'       => $countries,
			),
			'currencies' => $currencies,
			'modules'    => (array) ( $settings['modules'] ?? array() ),
			'zakat'      => array(
				'default_nisab_basis' => (string) ( $settings['zakat']['default_nisab_basis'] ?? 'silver' ),
				'zakat_rate'          => (float) ( $settings['zakat']['zakat_rate'] ?? 0.025 ),
				'rounding'            => (string) ( $settings['zakat']['rounding'] ?? 'cents' ),
			),
			'season'     => array(
				'enabled'            => ! empty( $settings['season']['enabled'] ),
				'active_default_tab' => null, // Computed server-side in Phase 5.
			),
			'appearance' => array(
				'primary'      => (string) ( $settings['appearance']['primary'] ?? '#4a3c2f' ),
				'primary_dark' => (string) ( $settings['appearance']['primary_dark'] ?? '#382e24' ),
				'radius'       => (string) ( $settings['appearance']['radius'] ?? '14px' ),
				'density'      => (string) ( $settings['appearance']['density'] ?? 'comfortable' ),
			),
		);
	}

	/**
	 * Settings for the ADMIN app. Full settings so every field is editable, but with the
	 * pricing API key masked to "set"/"unset" -- the real key never reaches the browser,
	 * even for an administrator.
	 *
	 * @param array<string,mixed> $settings Full settings from SettingsRepository::all().
	 * @return array<string,mixed>
	 */
	public static function admin_settings( array $settings ): array {
		$has_key = ! empty( $settings['pricing']['api_key'] );
		$settings['pricing']['api_key'] = ''; // Never send the value.
		$settings['pricing']['api_key_set'] = $has_key;
		return $settings;
	}

	/**
	 * Public pricing snapshot for one currency.
	 *
	 * Returns null when no price has ever been cached AND no manual price is set --
	 * the client renders monetary columns as "not yet available" rather than a zero,
	 * because a wrong number here is far worse than a missing one.
	 *
	 * @param array<string,mixed>|null $snapshot The islamic_calc_pricing option, if any.
	 * @param string                   $currency Target currency.
	 * @return array<string,mixed>|null
	 */
	public static function pricing( ?array $snapshot, string $currency ): ?array {
		if ( empty( $snapshot ) || ! is_array( $snapshot ) ) {
			return null;
		}

		$gold   = $snapshot['gold'][ $currency ] ?? null;
		$silver = $snapshot['silver'][ $currency ] ?? null;

		if ( null === $gold && null === $silver ) {
			return null;
		}

		$fetched_at    = (int) ( $snapshot['fetched_at'] ?? 0 );
		$base_currency = (string) ( $snapshot['base_currency'] ?? '' );

		// Rate to convert a base-currency figure (e.g. the board's flat Fitr/Fidya amount)
		// into this currency. Prefer the stored FX rate; if the source quotes each currency
		// natively (no FX table), derive it from the gold ratio against the base currency.
		$fx_rate = null;
		if ( isset( $snapshot['fx'][ $currency ] ) && is_numeric( $snapshot['fx'][ $currency ] ) && (float) $snapshot['fx'][ $currency ] > 0 ) {
			$fx_rate = (float) $snapshot['fx'][ $currency ];
		} elseif ( $currency === $base_currency ) {
			$fx_rate = 1.0;
		} else {
			$gold_base = $snapshot['gold'][ $base_currency ] ?? null;
			if ( '' !== $base_currency && $gold_base && $gold && (float) $gold_base > 0 ) {
				$fx_rate = (float) $gold / (float) $gold_base;
			}
		}

		return array(
			'currency'      => $currency,
			'base_currency' => $base_currency,
			'gold_per_oz'   => null !== $gold ? (float) $gold : null,
			'silver_per_oz' => null !== $silver ? (float) $silver : null,
			'fx_rate'       => null !== $fx_rate ? (float) $fx_rate : null,
			'unit'          => 'troy_ounce', // Always. See Support\Units (decision D1).
			'source'        => (string) ( $snapshot['source'] ?? '' ),
			'fx_derived'    => ! empty( $snapshot['fx_derived'][ $currency ] ),
			'fetched_at'    => $fetched_at,
			'age_seconds'   => $fetched_at > 0 ? max( 0, time() - $fetched_at ) : null,
			'stale'         => ! empty( $snapshot['stale'] ),
		);
	}
}
