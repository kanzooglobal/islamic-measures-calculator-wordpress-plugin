<?php
/**
 * Activation: seed the options, schedule the refresh, record the schema version.
 *
 * Idempotent by design -- re-activating an existing install must never clobber the
 * board's curated standards. We only ever *add* options that are missing.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc;

use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Services\StandardsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Activator {

	/** Where the last-known-good price snapshot lives. */
	public const PRICING_OPTION = 'islamic_calc_pricing';

	/** Tracks the installed data schema, so upgrades can migrate. */
	public const VERSION_OPTION = 'islamic_calc_schema_version';

	public static function activate(): void {
		self::install_options();

		Cron::schedule();

		update_option( self::VERSION_OPTION, SettingsRepository::SCHEMA_VERSION, false );
	}

	/**
	 * Create any option that does not exist yet.
	 *
	 * add_option() is a no-op when the key already exists, so an upgrade or a
	 * re-activation leaves edited standards and settings untouched.
	 */
	public static function install_options(): void {
		( new SettingsRepository() )->install();
		( new StandardsRepository() )->install();

		// The price cache starts empty; it is populated by Cron (or a manual refresh).
		// Until then the UI shows monetary values as unavailable rather than zero.
		if ( null === get_option( self::PRICING_OPTION, null ) ) {
			add_option( self::PRICING_OPTION, array(), '', false );
		}
	}

	/**
	 * Run on every boot: catch installs whose files were updated without the
	 * activation hook firing (a plain FTP/Git deploy, for instance), and migrate
	 * data forward when the schema version moves.
	 */
	public static function maybe_upgrade(): void {
		$installed = (int) get_option( self::VERSION_OPTION, 0 );

		if ( $installed === SettingsRepository::SCHEMA_VERSION ) {
			return;
		}

		// Fresh files on a site that never ran activate(): make sure options exist
		// and the cron event is registered.
		self::install_options();
		Cron::schedule();

		// v1 -> v2: broaden the currency list. Union the newly supported currencies into
		// whatever is already enabled, so existing installs gain them without losing the
		// board's own selection (and USD stays first as the FX anchor).
		if ( $installed < 2 ) {
			$repo    = new SettingsRepository();
			$current = (array) ( $repo->all()['regions']['enabled_currencies'] ?? array() );
			$union   = array_values( array_unique( array_merge( $current, SettingsRepository::SUPPORTED_CURRENCIES ) ) );
			$repo->save( array( 'regions' => array( 'enabled_currencies' => $union ) ) );
		}

		// v2 -> v3: refresh the default brand primary. Only touch installs that never
		// customised it (still on the legacy default), so a board's own colour is never
		// clobbered.
		if ( $installed < 3 ) {
			$repo    = new SettingsRepository();
			$primary = strtolower( (string) ( $repo->all()['appearance']['primary'] ?? '' ) );
			if ( $primary === strtolower( SettingsRepository::LEGACY_PRIMARY ) ) {
				$repo->save( array(
					'appearance' => array(
						'primary'      => SettingsRepository::DEFAULT_PRIMARY,
						'primary_dark' => SettingsRepository::DEFAULT_PRIMARY_DARK,
					),
				) );
			}
		}

		update_option( self::VERSION_OPTION, SettingsRepository::SCHEMA_VERSION, false );
	}
}
