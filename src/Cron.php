<?php
/**
 * Cron -- the ONLY thing that talks to an upstream price API.
 *
 * This is what decouples cost from traffic. Visitors read a server-side cache and
 * never trigger an upstream fetch, so the number of API calls depends on the refresh
 * interval, not on how many people use the tool. Ten visitors a day or a hundred
 * thousand: the same handful of calls.
 *
 * The recurrence interval mirrors the cache TTL, so the cache is re-warmed at roughly
 * the moment it would otherwise go stale (same approach as raf-prayer-timings::Cron).
 *
 * All methods are static so scheduling works cleanly from the activation hook.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc;

use ShariaBoard\IslamicCalc\Services\SettingsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cron {

	public const HOOK     = 'imc_pricing_refresh_event';
	public const SCHEDULE = 'imc_pricing_refresh';

	/** Refresh cadence in seconds, mirroring the configured cache TTL. */
	public static function interval_seconds(): int {
		$settings = new SettingsRepository();
		return max( HOUR_IN_SECONDS, $settings->ttl_seconds() );
	}

	/**
	 * Register our custom recurrence.
	 *
	 * @param array<string,array<string,mixed>> $schedules Existing schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}

		$schedules[ self::SCHEDULE ] = array(
			'interval' => self::interval_seconds(),
			'display'  => __( 'Islamic Calculator price refresh', 'islamic-measures-calculator' ),
		);

		return $schedules;
	}

	/**
	 * Cron handler: refresh cached metal prices for every enabled currency.
	 *
	 * This is the only place (besides an admin "refresh now") that talks upstream.
	 * On failure PricingService keeps the last-known-good value, so a flaky API never
	 * produces a blank or a wrong number for visitors.
	 */
	public static function run(): void {
		$result = ( new Services\PricingService() )->refresh_all( true );

		if ( is_wp_error( $result ) && ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			// Non-fatal: the cache still holds the previous good value.
			error_log( 'IMC pricing refresh failed: ' . $result->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		/**
		 * Fires after the Islamic Calculator attempts a price refresh.
		 *
		 * @since 1.0.0
		 * @param array|\WP_Error $result The new snapshot or the error.
		 */
		do_action( 'imc_pricing_refresh', $result );
	}

	/** Schedule the event if it is not already scheduled. */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::HOOK );
		}
	}

	/** Remove the scheduled event. */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** Apply a changed interval immediately (called when settings are saved). */
	public static function reschedule(): void {
		self::unschedule();
		self::schedule();
	}
}
