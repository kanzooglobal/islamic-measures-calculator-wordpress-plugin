<?php
/**
 * Standards repository -- the single source of truth for the fixed Islamic standards.
 *
 * The persistent Standards table at the top of the widget AND every calculator module
 * read from here, so the table and a module can never disagree (decision D7).
 *
 * Weights are authored in grams (`metric_grams`) for maths; `metric_value` and
 * `imperial_value` are the human-readable strings the board authored. The imperial
 * string is display-only (avoirdupois) and is never parsed -- see Support\Units.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Services;

use ShariaBoard\IslamicCalc\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StandardsRepository {

	public const OPTION = 'islamic_calc_standards';

	/** Allowed values for a row's monetary_basis. */
	public const BASES = array( 'gold', 'silver', 'amount', 'none' );

	/**
	 * The board's confirmed standards, used to seed a fresh install.
	 *
	 * Every field stays admin-editable afterwards -- the board can revise any value,
	 * conversion, source or review date with no code change.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function seed(): array {
		return array(
			array(
				'id'             => 'nisab_gold',
				'label'          => 'Zakat Nisab (Gold)',
				'metric_value'   => '87.48 g',
				'metric_grams'   => 87.48,
				'imperial_value' => '3.09 oz',
				'monetary_basis' => 'gold',
				'amount_value'   => null,
				'amount_unit'    => null,
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'The gold threshold at which Zakat becomes due.',
				'module_ref'     => 'zakat',
			),
			array(
				'id'             => 'nisab_silver',
				'label'          => 'Zakat Nisab (Silver)',
				'metric_value'   => '612.36 g',
				'metric_grams'   => 612.36,
				'imperial_value' => '21.60 oz',
				'monetary_basis' => 'silver',
				'amount_value'   => null,
				'amount_unit'    => null,
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'The silver threshold. Lower than gold, so more wealth qualifies.',
				'module_ref'     => 'zakat',
			),
			array(
				'id'             => 'nisab_qurbani',
				'label'          => 'Qurbani Nisab',
				'metric_value'   => '612.36 g',
				'metric_grams'   => 612.36,
				'imperial_value' => '21.60 oz',
				'monetary_basis' => 'silver',
				'amount_value'   => null,
				'amount_unit'    => null,
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'Eligibility for Qurbani uses the silver threshold.',
				'module_ref'     => 'qurbani',
			),
			array(
				'id'             => 'fitr_wheat',
				'label'          => 'Sadaqat al-Fitr (wheat)',
				'metric_value'   => '1.574 kg',
				'metric_grams'   => 1574.0,
				'imperial_value' => '55.53 oz',
				'monetary_basis' => 'amount',
				'amount_value'   => 12.0,
				'amount_unit'    => 'per_person',
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'Per household member, given before Eid.',
				'module_ref'     => 'fitr',
			),
			array(
				'id'             => 'fitr_dates',
				'label'          => 'Sadaqat al-Fitr (dates/raisins)',
				'metric_value'   => '3.149 kg',
				'metric_grams'   => 3149.0,
				'imperial_value' => '111.09 oz',
				'monetary_basis' => 'amount',
				'amount_value'   => 12.0,
				'amount_unit'    => 'per_person',
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'Per household member, given before Eid.',
				'module_ref'     => 'fitr',
			),
			array(
				'id'             => 'fidya',
				'label'          => 'Fidya (per missed fast/prayer)',
				'metric_value'   => 'Same as Sadaqat al-Fitr',
				'metric_grams'   => null,
				'imperial_value' => '',
				'monetary_basis' => 'amount',
				'amount_value'   => 12.0,
				'amount_unit'    => 'per_fast',
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'For those unable to fast. Distinct from Sadaqat al-Fitr.',
				'module_ref'     => 'fidya',
			),
			array(
				'id'             => 'mahr_fatimi',
				'label'          => 'Mahr Fatimi',
				'metric_value'   => '1,530.9 g silver',
				'metric_grams'   => 1530.9,
				'imperial_value' => '54.00 oz',
				'monetary_basis' => 'silver',
				'amount_value'   => null,
				'amount_unit'    => null,
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'The silver weight of the Mahr of Sayyidah Fatimah (RA).',
				'module_ref'     => 'mahr',
			),
			array(
				'id'             => 'safar',
				'label'          => 'Distance of Safar',
				'metric_value'   => '77.25 km',
				'metric_grams'   => null,
				'imperial_value' => 'approximately 48 miles',
				'monetary_basis' => 'none',
				'amount_value'   => null,
				'amount_unit'    => null,
				'source'         => 'Sharia Board of America',
				'last_reviewed'  => '2025-03-01',
				'note'           => 'The travel distance at which a traveller shortens prayers.',
				'module_ref'     => 'safar',
			),
		);
	}

	/**
	 * All rows, in display order. Falls back to the seed if the option is missing
	 * or corrupt, so the widget can never render an empty Standards table.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all(): array {
		$rows = get_option( self::OPTION, null );

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return self::seed();
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$clean[] = Sanitizer::standards_row( $row );
			}
		}

		return empty( $clean ) ? self::seed() : $clean;
	}

	/**
	 * One row by id.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get( string $id ): ?array {
		foreach ( $this->all() as $row ) {
			if ( $row['id'] === $id ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Replace the full ordered set. Every row is re-validated on write -- we never
	 * trust a caller, even an authenticated one.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows to persist.
	 */
	public function save( array $rows ): bool {
		$clean = array();
		$seen  = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row = Sanitizer::standards_row( $row );

			if ( '' === $row['id'] || isset( $seen[ $row['id'] ] ) ) {
				continue; // Drop rows with no id or a duplicate id.
			}
			$seen[ $row['id'] ] = true;
			$clean[]            = $row;
		}

		return update_option( self::OPTION, $clean, false );
	}

	/** Seed the option if it does not exist yet. Idempotent. */
	public function install(): void {
		if ( null === get_option( self::OPTION, null ) ) {
			add_option( self::OPTION, self::seed(), '', false );
		}
	}

	/**
	 * Client projection: exactly the fields the browser needs, nothing more.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function to_client(): array {
		return array_values( $this->all() );
	}
}
