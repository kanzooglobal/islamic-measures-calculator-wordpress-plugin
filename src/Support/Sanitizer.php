<?php
/**
 * Shared field rules, used by BOTH the REST layer and the storage layer.
 *
 * Defining them once means a value written through any path (REST, admin, a future
 * WP-CLI command) is coerced the same way. The repositories re-run these on write --
 * an authenticated caller is still not a trusted caller.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Support;

use ShariaBoard\IslamicCalc\Services\StandardsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sanitizer {

	/** Allowed cache TTLs, in hours. */
	public const TTL_CHOICES = array( 1, 6, 12, 24 );

	/** Text with a hard length cap, to keep option rows sane. */
	public static function text( $value, int $max = 200 ): string {
		return mb_substr( sanitize_text_field( (string) $value ), 0, $max );
	}

	/** A non-negative, finite float. Anything else becomes 0.0. */
	public static function money( $value ): float {
		$num = is_numeric( $value ) ? (float) $value : 0.0;

		if ( ! is_finite( $num ) || $num < 0 ) {
			return 0.0;
		}
		return $num;
	}

	/** A non-negative float, or null when the field is genuinely unset. */
	public static function nullable_number( $value ): ?float {
		if ( null === $value || '' === $value ) {
			return null;
		}
		return self::money( $value );
	}

	/** An ISO-4217-ish currency code. */
	public static function currency( $value ): string {
		return strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $value ) );
	}

	/** A Y-m-d date, or '' if it is not a real date. */
	public static function date( $value ): string {
		$raw = trim( (string) $value );
		$dt  = \DateTime::createFromFormat( 'Y-m-d', $raw );

		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $raw ) {
			return '';
		}
		return $raw;
	}

	/** One of an allow-list, falling back to a default. */
	public static function enum( $value, array $allowed, string $default ): string {
		$key = sanitize_key( (string) $value );
		return in_array( $key, $allowed, true ) ? $key : $default;
	}

	/**
	 * Coerce one standards row into the canonical schema.
	 *
	 * Allow-list, not deny-list: unknown keys are dropped rather than persisted.
	 *
	 * @param array<string,mixed> $row Raw row.
	 * @return array<string,mixed>
	 */
	public static function standards_row( array $row ): array {
		$basis = self::enum(
			$row['monetary_basis'] ?? 'none',
			StandardsRepository::BASES,
			'none'
		);

		return array(
			'id'             => sanitize_key( $row['id'] ?? '' ),
			'label'          => self::text( $row['label'] ?? '' ),
			'metric_value'   => self::text( $row['metric_value'] ?? '', 100 ),
			'metric_grams'   => self::nullable_number( $row['metric_grams'] ?? null ),
			'imperial_value' => self::text( $row['imperial_value'] ?? '', 100 ),
			'monetary_basis' => $basis,
			// Only meaningful for the "amount" basis; forced to null otherwise so a
			// stale amount can never leak into a metal-derived row.
			'amount_value'   => 'amount' === $basis ? self::nullable_number( $row['amount_value'] ?? null ) : null,
			'amount_unit'    => 'amount' === $basis ? self::text( $row['amount_unit'] ?? '', 40 ) : null,
			'source'         => self::text( $row['source'] ?? '' ),
			'last_reviewed'  => self::date( $row['last_reviewed'] ?? '' ),
			'note'           => self::text( $row['note'] ?? '', 300 ),
			'module_ref'     => self::text( $row['module_ref'] ?? '', 40 ),
		);
	}
}
