<?php
/**
 * Settings repository.
 *
 * Holds the one and only secret in this plugin (pricing.api_key), which is why every
 * read that reaches a browser goes through Support\Projector rather than straight out
 * of here. See src/Support/Projector.php.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Services;

use ShariaBoard\IslamicCalc\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsRepository {

	public const OPTION = 'islamic_calc_settings';

	/** Current settings schema version; bumping this triggers a migration. */
	public const SCHEMA_VERSION = 3;

	/** The default brand primary + hover, so a migration can refresh un-customised installs. */
	public const DEFAULT_PRIMARY      = '#4a3c2f';
	public const DEFAULT_PRIMARY_DARK = '#382e24';
	/** The previous default, used only to detect installs that never customised the colour. */
	public const LEGACY_PRIMARY = '#7a6653';

	/**
	 * Currencies enabled out of the box. Must be a subset of Projector::CURRENCY_META.
	 * USD stays first so it is the FX anchor. The v2 migration unions this into existing
	 * installs so they gain the newer currencies without losing admin choices.
	 */
	public const SUPPORTED_CURRENCIES = array( 'USD', 'CAD', 'GBP', 'EUR', 'AUD', 'SAR', 'AED', 'PKR', 'INR', 'BDT', 'IDR', 'MYR', 'ZAR', 'NGN', 'TRY', 'EGP' );

	/** Metal price sources. "manual" is always available and needs no key. */
	public const SOURCES = array( 'goldapi_free', 'metalpriceapi', 'goldapi', 'manual' );

	/** FX sources, used when the metal source quotes in one currency only. */
	public const FX_SOURCES = array( 'fx_frankfurter', 'fx_erapi' );

	/** Nisab bases. */
	public const NISAB_BASES = array( 'silver', 'gold' );

	/**
	 * Shipped defaults.
	 *
	 * Pricing defaults to gold-api.com + frankfurter.dev: both are free, need no API
	 * key and have no rate limit. Because visitors read a server-side cache and only
	 * WP-Cron talks upstream, traffic volume does not affect API usage at all -- the
	 * tool costs $0/month whether it serves ten people a day or a hundred thousand.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'pricing'    => array(
				'source'    => 'goldapi_free',
				'fx_source' => 'fx_frankfurter',
				'api_key'   => '', // Not needed by the free default. NEVER sent to the browser.
				'ttl_hours' => 12,
				'manual'    => array(
					'enabled'      => false,
					'gold_per_oz'  => null,
					'silver_per_oz'=> null,
					'currency'     => 'USD',
				),
			),
			'zakat'      => array(
				'default_nisab_basis' => 'silver', // Confirmed by the client: lower threshold, more wealth qualifies.
				'zakat_rate'          => 0.025,
				'rounding'            => 'cents',
			),
			'regions'    => array(
				'default_country'    => 'US',
				'enabled_currencies' => self::SUPPORTED_CURRENCIES,
				'countries'          => array(
					'US' => array(
						'currency'  => 'USD',
						'label'     => 'United States',
						'overrides' => array(
							'fitr_amount'  => 12.0,
							'fidya_amount' => 12.0,
						),
					),
					'CA' => array(
						'currency'  => 'CAD',
						'label'     => 'Canada',
						'overrides' => array(
							'fitr_amount'  => 15.0,
							'fidya_amount' => 15.0,
						),
					),
					'GB' => array(
						'currency'  => 'GBP',
						'label'     => 'United Kingdom',
						'overrides' => array(
							'fitr_amount'  => 5.0,
							'fidya_amount' => 5.0,
						),
					),
				),
			),
			'modules'    => array(
				'zakat'      => true,
				'qurbani'    => true,
				'fitr_fidya' => true,
				'mahr'       => true,
				'safar'      => true,
			),
			'season'     => array(
				'enabled'         => false, // Off by default: never surprise a returning user.
				'ramadan_tab'     => 'zakat',
				'dhul_hijjah_tab' => 'qurbani',
			),
			'appearance' => array(
				'primary'      => self::DEFAULT_PRIMARY,
				'primary_dark' => self::DEFAULT_PRIMARY_DARK,
				'radius'       => '14px',
				'density'      => 'comfortable',
			),
			'schema_version' => self::SCHEMA_VERSION,
		);
	}

	/**
	 * Full settings, defaults deep-merged under whatever is stored.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::merge( self::defaults(), $stored );
	}

	/**
	 * Persist a (possibly partial) settings array, deep-merged over what is stored.
	 *
	 * @param array<string,mixed> $patch Partial settings.
	 * @return array<string,mixed> The full, sanitized settings after the write.
	 */
	public function save( array $patch ): array {
		$merged = self::merge( $this->all(), $patch );
		$clean  = $this->sanitize( $merged );

		update_option( self::OPTION, $clean, false );

		return $clean;
	}

	/** Seed the option if absent. Idempotent. */
	public function install(): void {
		if ( null === get_option( self::OPTION, null ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}

	/** Cache TTL in seconds; the cron interval mirrors this. */
	public function ttl_seconds(): int {
		$hours = (int) ( $this->all()['pricing']['ttl_hours'] ?? 12 );

		if ( ! in_array( $hours, Sanitizer::TTL_CHOICES, true ) ) {
			$hours = 12;
		}
		return $hours * HOUR_IN_SECONDS;
	}

	/**
	 * Currencies we fetch and cache. Always a non-empty list.
	 *
	 * @return array<int,string>
	 */
	public function enabled_currencies(): array {
		$list = $this->all()['regions']['enabled_currencies'] ?? array();
		$out  = array();

		foreach ( (array) $list as $code ) {
			$code = Sanitizer::currency( $code );
			if ( 3 === strlen( $code ) ) {
				$out[ $code ] = $code;
			}
		}

		return empty( $out ) ? array( 'USD' ) : array_values( $out );
	}

	/**
	 * Validate/coerce the whole settings tree.
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return array<string,mixed>
	 */
	private function sanitize( array $s ): array {
		$d = self::defaults();

		// --- Pricing -------------------------------------------------------------
		$ttl = (int) ( $s['pricing']['ttl_hours'] ?? 12 );

		$s['pricing']['source']    = Sanitizer::enum( $s['pricing']['source'] ?? '', self::SOURCES, 'goldapi_free' );
		$s['pricing']['fx_source'] = Sanitizer::enum( $s['pricing']['fx_source'] ?? '', self::FX_SOURCES, 'fx_frankfurter' );
		$s['pricing']['api_key']   = Sanitizer::text( $s['pricing']['api_key'] ?? '', 200 );
		$s['pricing']['ttl_hours'] = in_array( $ttl, Sanitizer::TTL_CHOICES, true ) ? $ttl : 12;

		$s['pricing']['manual'] = array(
			'enabled'       => ! empty( $s['pricing']['manual']['enabled'] ),
			'gold_per_oz'   => Sanitizer::nullable_number( $s['pricing']['manual']['gold_per_oz'] ?? null ),
			'silver_per_oz' => Sanitizer::nullable_number( $s['pricing']['manual']['silver_per_oz'] ?? null ),
			'currency'      => Sanitizer::currency( $s['pricing']['manual']['currency'] ?? 'USD' ) ?: 'USD',
		);

		// --- Zakat ---------------------------------------------------------------
		$rate = isset( $s['zakat']['zakat_rate'] ) ? (float) $s['zakat']['zakat_rate'] : 0.025;

		$s['zakat']['default_nisab_basis'] = Sanitizer::enum( $s['zakat']['default_nisab_basis'] ?? '', self::NISAB_BASES, 'silver' );
		// Guard the rate: a fat-fingered 25 instead of 0.025 must not ship.
		$s['zakat']['zakat_rate'] = ( $rate > 0 && $rate <= 1 ) ? $rate : 0.025;
		$s['zakat']['rounding']   = Sanitizer::enum( $s['zakat']['rounding'] ?? '', array( 'cents', 'up' ), 'cents' );

		// --- Regions -------------------------------------------------------------
		$s['regions']['default_country'] = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $s['regions']['default_country'] ?? 'US' ) ) ) ?: 'US';

		$currencies = array();
		foreach ( (array) ( $s['regions']['enabled_currencies'] ?? array() ) as $code ) {
			$code = Sanitizer::currency( $code );
			if ( 3 === strlen( $code ) ) {
				$currencies[ $code ] = $code;
			}
		}
		$s['regions']['enabled_currencies'] = ! empty( $currencies ) ? array_values( $currencies ) : $d['regions']['enabled_currencies'];

		$countries = array();
		foreach ( (array) ( $s['regions']['countries'] ?? array() ) as $code => $c ) {
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
			if ( 2 !== strlen( $code ) || ! is_array( $c ) ) {
				continue;
			}
			$countries[ $code ] = array(
				'currency'  => Sanitizer::currency( $c['currency'] ?? 'USD' ) ?: 'USD',
				'label'     => Sanitizer::text( $c['label'] ?? $code, 80 ),
				'overrides' => array(
					'fitr_amount'  => Sanitizer::nullable_number( $c['overrides']['fitr_amount'] ?? null ),
					'fidya_amount' => Sanitizer::nullable_number( $c['overrides']['fidya_amount'] ?? null ),
				),
			);
		}
		$s['regions']['countries'] = ! empty( $countries ) ? $countries : $d['regions']['countries'];

		// --- Modules -------------------------------------------------------------
		foreach ( array_keys( $d['modules'] ) as $key ) {
			$s['modules'][ $key ] = ! empty( $s['modules'][ $key ] );
		}

		// --- Season --------------------------------------------------------------
		$s['season']['enabled']         = ! empty( $s['season']['enabled'] );
		$s['season']['ramadan_tab']     = Sanitizer::text( $s['season']['ramadan_tab'] ?? 'zakat', 40 );
		$s['season']['dhul_hijjah_tab'] = Sanitizer::text( $s['season']['dhul_hijjah_tab'] ?? 'qurbani', 40 );

		// --- Appearance ----------------------------------------------------------
		$s['appearance']['primary']      = sanitize_hex_color( $s['appearance']['primary'] ?? '' ) ?: $d['appearance']['primary'];
		$s['appearance']['primary_dark'] = sanitize_hex_color( $s['appearance']['primary_dark'] ?? '' ) ?: $d['appearance']['primary_dark'];
		$s['appearance']['radius']       = Sanitizer::text( $s['appearance']['radius'] ?? '14px', 12 );
		$s['appearance']['density']      = Sanitizer::enum( $s['appearance']['density'] ?? '', array( 'comfortable', 'compact' ), 'comfortable' );

		$s['schema_version'] = self::SCHEMA_VERSION;

		return $s;
	}

	/**
	 * Recursive array merge where $patch wins. Lists (e.g. enabled_currencies) are
	 * replaced wholesale rather than merged index-by-index, which is what you want
	 * when an admin removes a currency.
	 *
	 * @param array<string,mixed> $base  Base array.
	 * @param array<string,mixed> $patch Overrides.
	 * @return array<string,mixed>
	 */
	private static function merge( array $base, array $patch ): array {
		foreach ( $patch as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! self::is_list( $value ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/** array_is_list(), but available on PHP 7.4. */
	private static function is_list( array $arr ): bool {
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
