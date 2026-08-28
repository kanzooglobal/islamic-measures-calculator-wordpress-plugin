<?php
/**
 * Metal price provider contract.
 *
 * Each source maps its upstream API into a normalized quote (gold + silver per TROY
 * ounce). A provider that can quote the target currency natively should do so; a
 * USD-only provider (e.g. gold-api.com) returns USD and PricingService applies FX.
 *
 * Return a WP_Error on any failure -- the service turns that into a graceful
 * last-known-good fallback, never a blank or a wrong number.
 *
 * (Return types are docblocked rather than declared: union types like array|WP_Error
 * are PHP 8.0+, and this plugin targets 7.4 for parity with the existing plugins.)
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface PriceProvider {

	/** Stable id, matching SettingsRepository::SOURCES. */
	public function id(): string;

	/** Human-readable source label shown to users as provenance. */
	public function label(): string;

	/**
	 * True if this provider quotes metals directly in arbitrary target currencies
	 * (so the service fetches per-currency and skips FX). False for USD-only sources.
	 */
	public function is_multi_currency(): bool;

	/**
	 * Fetch a metal quote. Multi-currency providers honour $currency; USD-only
	 * providers may ignore it and return USD (the returned `currency` says which).
	 *
	 * @param string $currency Requested ISO-4217 currency.
	 * @return array{gold_per_oz:float,silver_per_oz:float,currency:string,source:string}|\WP_Error
	 */
	public function fetch( string $currency );
}
