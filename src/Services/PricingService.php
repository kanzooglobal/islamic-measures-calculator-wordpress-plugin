<?php
/**
 * PricingService -- the cache-and-fallback brain for metal prices.
 *
 * Responsibilities:
 *   - resolve the configured source + FX providers from settings;
 *   - build a price snapshot for every enabled currency (native, or USD + FX);
 *   - cache the snapshot in a transient (TTL) AND persist it as last-known-good;
 *   - serve reads from cache, falling back to last-known-good (flagged stale) so a
 *     visitor never sees a blank or a stale-but-unlabelled number.
 *
 * Only cron (or an admin "refresh now") ever calls refresh_all(); visitor reads go
 * through get_for_currency(), which never touches the network. That is what makes the
 * running cost independent of traffic.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Services;

use ShariaBoard\IslamicCalc\Activator;
use ShariaBoard\IslamicCalc\Providers\ErApiFxProvider;
use ShariaBoard\IslamicCalc\Providers\FrankfurterFxProvider;
use ShariaBoard\IslamicCalc\Providers\FxProvider;
use ShariaBoard\IslamicCalc\Providers\GoldApiFreeProvider;
use ShariaBoard\IslamicCalc\Providers\GoldApiProvider;
use ShariaBoard\IslamicCalc\Providers\ManualProvider;
use ShariaBoard\IslamicCalc\Providers\MetalPriceApiProvider;
use ShariaBoard\IslamicCalc\Providers\PriceProvider;
use ShariaBoard\IslamicCalc\Support\Projector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PricingService {

	/** Transient holding the current fresh snapshot for all enabled currencies. */
	public const TRANSIENT = 'imc_pricing_snapshot';

	/** Short lock so a manual "refresh now" cannot hammer the upstream quota. */
	private const REFRESH_LOCK = 'imc_pricing_refresh_lock';

	/** @var SettingsRepository */
	private $settings;

	public function __construct( ?SettingsRepository $settings = null ) {
		$this->settings = $settings ?: new SettingsRepository();
	}

	/**
	 * Refresh every enabled currency and update the cache + last-known-good.
	 *
	 * On upstream failure the previous last-known-good option is left untouched, so a
	 * flaky API can never destroy a good value.
	 *
	 * @param bool $force Bypass the manual-refresh lock (cron always forces).
	 * @return array<string,mixed>|\WP_Error The new snapshot, or an error (cache intact).
	 */
	public function refresh_all( bool $force = false ) {
		if ( ! $force && get_transient( self::REFRESH_LOCK ) ) {
			return new \WP_Error( 'refresh_throttled', 'A refresh ran very recently; try again shortly.' );
		}
		set_transient( self::REFRESH_LOCK, 1, MINUTE_IN_SECONDS );

		$settings   = $this->settings->all();
		$currencies = $this->settings->enabled_currencies();
		$provider   = $this->resolve_provider( $settings );

		$gold        = array();
		$silver      = array();
		$fx_derived  = array();
		$source      = $provider->label();

		if ( $provider->is_multi_currency() ) {
			// Native per-currency quotes: one fetch per currency, no FX.
			foreach ( $currencies as $code ) {
				$quote = $provider->fetch( $code );
				if ( is_wp_error( $quote ) ) {
					return $quote; // Keep last-known-good.
				}
				// Only store a positive price. A zero (e.g. a one-sided manual entry, or a
				// bad upstream field) must render as "unavailable", never a valid $0 -- a $0
				// silver price would drive the Nisab threshold to zero.
				$g = (float) $quote['gold_per_oz'];
				$s = (float) $quote['silver_per_oz'];
				if ( $g > 0 ) {
					$gold[ $code ] = $g;
				}
				if ( $s > 0 ) {
					$silver[ $code ] = $s;
				}
				$fx_derived[ $code ] = false;
			}
			$anchor_currency = $currencies[0];
			$fx_rates        = array();
		} else {
			// USD-only source: fetch once, then FX-convert to the rest.
			$anchor = $provider->fetch( $currencies[0] );
			if ( is_wp_error( $anchor ) ) {
				return $anchor; // Keep last-known-good.
			}

			$anchor_currency = (string) $anchor['currency'];
			$fx_rates        = $this->resolve_fx_rates( $settings, $anchor_currency, $currencies );

			if ( is_wp_error( $fx_rates ) ) {
				// FX failed but we do have the anchor currency's prices; publish just that,
				// so (e.g.) USD keeps working even if the FX feed is down.
				$fx_rates = array( $anchor_currency => 1.0 );
			}

			foreach ( $currencies as $code ) {
				if ( ! isset( $fx_rates[ $code ] ) ) {
					continue; // No rate for this currency this cycle; leave it out (UI shows "not available").
				}
				$rate = (float) $fx_rates[ $code ];
				// Only store positive prices (see the multi-currency branch): a zero metal
				// price must show as "unavailable", not a valid $0 that zeroes the Nisab.
				$g = (float) $anchor['gold_per_oz'] * $rate;
				$s = (float) $anchor['silver_per_oz'] * $rate;
				if ( $g > 0 ) {
					$gold[ $code ] = $g;
				}
				if ( $s > 0 ) {
					$silver[ $code ] = $s;
				}
				$fx_derived[ $code ] = ( $code !== $anchor_currency );
			}
		}

		if ( empty( $gold ) && empty( $silver ) ) {
			return new \WP_Error( 'pricing_unavailable', 'No prices could be fetched.' );
		}

		// Never drop a currency we already had a good price for. If this cycle covered fewer
		// currencies than before -- e.g. a transient FX outage that yielded only the anchor
		// currency -- keep the earlier values for the rest. A momentary hiccup must not
		// degrade the calculator to one currency or discard the last-known-good. The `+`
		// union keeps this cycle's fresh values and backfills only the missing keys.
		$previous = get_option( Activator::PRICING_OPTION, array() );
		if ( is_array( $previous ) ) {
			if ( ! empty( $previous['gold'] ) ) {
				$gold = $gold + (array) $previous['gold'];
			}
			if ( ! empty( $previous['silver'] ) ) {
				$silver = $silver + (array) $previous['silver'];
			}
			if ( ! empty( $previous['fx'] ) ) {
				$fx_rates = $fx_rates + (array) $previous['fx'];
			}
			if ( ! empty( $previous['fx_derived'] ) ) {
				$fx_derived = $fx_derived + (array) $previous['fx_derived'];
			}
		}

		$snapshot = array(
			'base_currency' => $anchor_currency,
			'gold'          => $gold,
			'silver'        => $silver,
			'fx'            => $fx_rates,
			'fx_derived'    => $fx_derived,
			'unit'          => 'troy_ounce',
			'source'        => $source,
			'fetched_at'    => time(),
			'stale'         => false,
			'last_good_at'  => time(),
		);

		set_transient( self::TRANSIENT, $snapshot, $this->settings->ttl_seconds() );
		update_option( Activator::PRICING_OPTION, $snapshot, false );

		return $snapshot;
	}

	/**
	 * The best snapshot we have right now, and whether it is stale.
	 *
	 * @return array{0:array<string,mixed>|null,1:bool} [snapshot|null, isStale]
	 */
	public function current_snapshot(): array {
		$fresh = get_transient( self::TRANSIENT );
		if ( is_array( $fresh ) && ! empty( $fresh ) ) {
			return array( $fresh, false );
		}

		$good = get_option( Activator::PRICING_OPTION, array() );
		if ( is_array( $good ) && ! empty( $good ) && ! empty( $good['gold'] ) ) {
			return array( $good, true );
		}

		return array( null, false );
	}

	/**
	 * Client-facing pricing for one currency, or null if nothing is available yet.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_for_currency( string $currency ) {
		list( $snapshot, $stale ) = $this->current_snapshot();

		if ( null === $snapshot ) {
			return null;
		}

		$snapshot['stale'] = $stale || ! empty( $snapshot['stale'] );

		return Projector::pricing( $snapshot, $currency );
	}

	/**
	 * Choose the metal provider. If manual pricing is enabled it wins (an explicit
	 * board decision to run offline); otherwise the configured source is used.
	 *
	 * @param array<string,mixed> $settings Full settings.
	 */
	private function resolve_provider( array $settings ): PriceProvider {
		$pricing = $settings['pricing'] ?? array();
		$manual  = $pricing['manual'] ?? array();

		if ( ! empty( $manual['enabled'] ) ) {
			return new ManualProvider( $manual );
		}

		$key = (string) ( $pricing['api_key'] ?? '' );

		switch ( $pricing['source'] ?? 'goldapi_free' ) {
			case 'metalpriceapi':
				return new MetalPriceApiProvider( $key );
			case 'goldapi':
				return new GoldApiProvider( $key );
			case 'manual':
				return new ManualProvider( $manual );
			case 'goldapi_free':
			default:
				return new GoldApiFreeProvider();
		}
	}

	/**
	 * Fetch FX rates from the configured provider, with the backup as a fallback.
	 *
	 * @param array<string,mixed> $settings   Full settings.
	 * @param string              $base       Currency the metal is priced in.
	 * @param array<int,string>   $currencies Enabled currencies.
	 * @return array<string,float>|\WP_Error
	 */
	private function resolve_fx_rates( array $settings, string $base, array $currencies ) {
		$primary = $this->fx_provider( (string) ( $settings['pricing']['fx_source'] ?? 'fx_frankfurter' ) );
		$backup  = ( $primary instanceof FrankfurterFxProvider ) ? new ErApiFxProvider() : new FrankfurterFxProvider();

		$rates = $primary->rates( $base, $currencies );

		if ( is_wp_error( $rates ) ) {
			// Primary FX failed entirely -- fall back to the other free source.
			return $backup->rates( $base, $currencies );
		}

		// Primary succeeded but may not cover every currency (e.g. Frankfurter carries ECB
		// currencies only, so PKR/SAR are absent). Fill any gaps from the backup source so
		// every enabled currency gets a rate.
		$missing = array();
		foreach ( $currencies as $code ) {
			if ( ! isset( $rates[ $code ] ) ) {
				$missing[] = $code;
			}
		}

		if ( ! empty( $missing ) ) {
			$extra = $backup->rates( $base, $missing );
			if ( ! is_wp_error( $extra ) ) {
				foreach ( $missing as $code ) {
					if ( isset( $extra[ $code ] ) && is_numeric( $extra[ $code ] ) && (float) $extra[ $code ] > 0 ) {
						$rates[ $code ] = (float) $extra[ $code ];
					}
				}
			}
		}

		return $rates;
	}

	private function fx_provider( string $id ): FxProvider {
		return 'fx_erapi' === $id ? new ErApiFxProvider() : new FrankfurterFxProvider();
	}
}
