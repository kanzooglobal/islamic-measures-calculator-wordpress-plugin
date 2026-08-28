<?php
/**
 * Admin write endpoints. Every route requires manage_options (Controller::require_admin)
 * and, for cookie-authenticated requests, the wp_rest nonce that WordPress validates.
 *
 * The pricing API key can be written here but is NEVER returned -- responses echo it as
 * "set" / "unset" only.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Rest;

use ShariaBoard\IslamicCalc\Cron;
use ShariaBoard\IslamicCalc\Services\PricingService;
use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Services\StandardsRepository;
use ShariaBoard\IslamicCalc\Support\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminController {

	/** @var SettingsRepository */
	private $settings;

	/** @var StandardsRepository */
	private $standards;

	/** @var PricingService */
	private $pricing;

	public function __construct( SettingsRepository $settings, StandardsRepository $standards, PricingService $pricing ) {
		$this->settings  = $settings;
		$this->standards = $standards;
		$this->pricing   = $pricing;
	}

	public function register( string $namespace ): void {
		$guard = array( Controller::class, 'require_admin' );

		register_rest_route(
			$namespace,
			'/admin/standards',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $guard,
				'callback'            => array( $this, 'replace_standards' ),
			)
		);

		register_rest_route(
			$namespace,
			'/admin/standards/reorder',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $guard,
				'callback'            => array( $this, 'reorder_standards' ),
			)
		);

		register_rest_route(
			$namespace,
			'/admin/standards/(?P<id>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'permission_callback' => $guard,
					'callback'            => array( $this, 'update_standard' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'permission_callback' => $guard,
					'callback'            => array( $this, 'delete_standard' ),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/admin/settings',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'permission_callback' => $guard,
				'callback'            => array( $this, 'update_settings' ),
			)
		);

		register_rest_route(
			$namespace,
			'/admin/pricing/refresh',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => $guard,
				'callback'            => array( $this, 'refresh_pricing' ),
			)
		);
	}

	/** POST /admin/standards -- replace the full ordered set. */
	public function replace_standards( \WP_REST_Request $request ): \WP_REST_Response {
		$rows = $request->get_param( 'rows' );

		if ( ! is_array( $rows ) ) {
			return Responder::error( 'invalid_params', 'Expected a "rows" array.' );
		}

		$errors = $this->validate_rows( $rows );
		if ( ! empty( $errors ) ) {
			return Responder::error( 'validation_failed', 'One or more rows are invalid.', 422, array( 'fields' => $errors ) );
		}

		$this->standards->save( $rows );

		return Responder::ok(
			array(
				'rows'         => $this->standards->to_client(),
				'generated_at' => time(),
			)
		);
	}

	/** PUT /admin/standards/{id} -- patch one row. */
	public function update_standard( \WP_REST_Request $request ): \WP_REST_Response {
		$id   = sanitize_key( (string) $request->get_param( 'id' ) );
		$rows = $this->standards->all();
		$hit  = false;

		foreach ( $rows as &$row ) {
			if ( $row['id'] === $id ) {
				$patch = $request->get_json_params();
				$patch = is_array( $patch ) ? $patch : array();
				$patch['id'] = $id; // id is immutable.
				$row = Sanitizer::standards_row( array_merge( $row, $patch ) );
				$hit = true;
				break;
			}
		}
		unset( $row );

		if ( ! $hit ) {
			return Responder::error( 'unknown_row', sprintf( 'No standard with id "%s".', $id ) );
		}

		$this->standards->save( $rows );

		return Responder::ok( array( 'row' => $this->standards->get( $id ) ) );
	}

	/** DELETE /admin/standards/{id}. */
	public function delete_standard( \WP_REST_Request $request ): \WP_REST_Response {
		$id       = sanitize_key( (string) $request->get_param( 'id' ) );
		$override = (bool) $request->get_param( 'override' );
		$rows     = $this->standards->all();

		$row = null;
		foreach ( $rows as $candidate ) {
			if ( $candidate['id'] === $id ) {
				$row = $candidate;
				break;
			}
		}

		if ( null === $row ) {
			return Responder::error( 'unknown_row', sprintf( 'No standard with id "%s".', $id ) );
		}

		if ( ! $override && $this->is_row_in_use( $row ) ) {
			return Responder::error(
				'row_in_use',
				'This standard is used by an active calculator (the current Zakat Nisab basis). Pass override=true to delete it anyway.',
				409,
				array( 'row' => $row )
			);
		}

		$remaining = array_values(
			array_filter(
				$rows,
				static function ( $r ) use ( $id ) {
					return $r['id'] !== $id;
				}
			)
		);

		$this->standards->save( $remaining );

		return Responder::ok( array( 'deleted' => $id ) );
	}

	/** POST /admin/standards/reorder -- { order: [id, id, ...] }. */
	public function reorder_standards( \WP_REST_Request $request ): \WP_REST_Response {
		$order = $request->get_param( 'order' );

		if ( ! is_array( $order ) ) {
			return Responder::error( 'invalid_params', 'Expected an "order" array of row ids.' );
		}

		$order   = array_map( 'sanitize_key', $order );
		$rows    = $this->standards->all();
		$by_id   = array();
		foreach ( $rows as $row ) {
			$by_id[ $row['id'] ] = $row;
		}

		if ( count( $order ) !== count( $by_id ) || array_diff( array_keys( $by_id ), $order ) ) {
			return Responder::error( 'order_mismatch', 'The provided order does not match the stored rows.', 422 );
		}

		$reordered = array();
		foreach ( $order as $id ) {
			$reordered[] = $by_id[ $id ];
		}

		$this->standards->save( $reordered );

		return Responder::ok( array( 'order' => $order ) );
	}

	/** PUT /admin/settings -- deep-merge a patch; reschedule cron if TTL changed. */
	public function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$patch = $request->get_json_params();
		if ( ! is_array( $patch ) ) {
			return Responder::error( 'invalid_params', 'Expected a settings object.' );
		}

		$before = (int) ( $this->settings->all()['pricing']['ttl_hours'] ?? 12 );
		$saved  = $this->settings->save( $patch );
		$after  = (int) ( $saved['pricing']['ttl_hours'] ?? 12 );

		if ( $before !== $after ) {
			Cron::reschedule();
		}

		return Responder::ok( array( 'settings' => $this->mask_settings( $saved ) ) );
	}

	/** POST /admin/pricing/refresh -- force an upstream refresh (rate-limited). */
	public function refresh_pricing(): \WP_REST_Response {
		$result = $this->pricing->refresh_all( false );

		if ( is_wp_error( $result ) ) {
			return Responder::from_wp_error( $result );
		}

		$settings = $this->settings->all();
		$default  = (string) ( $settings['regions']['default_country'] ?? 'US' );
		$currency = (string) ( $settings['regions']['countries'][ $default ]['currency'] ?? 'USD' );

		return Responder::ok( array( 'pricing' => $this->pricing->get_for_currency( $currency ) ) );
	}

	// --- helpers -------------------------------------------------------------------

	/**
	 * Collect validation errors for a set of rows, keyed "index.field".
	 *
	 * @param array<int,mixed> $rows Raw rows.
	 * @return array<string,string>
	 */
	private function validate_rows( array $rows ): array {
		$errors = array();
		$seen   = array();

		foreach ( $rows as $i => $row ) {
			if ( ! is_array( $row ) ) {
				$errors[ "$i" ] = 'Row must be an object.';
				continue;
			}

			$id = sanitize_key( $row['id'] ?? '' );
			if ( '' === $id ) {
				$errors[ "$i.id" ] = 'A non-empty id is required.';
			} elseif ( isset( $seen[ $id ] ) ) {
				$errors[ "$i.id" ] = 'Duplicate id.';
			}
			$seen[ $id ] = true;

			$basis = $row['monetary_basis'] ?? 'none';
			if ( ! in_array( $basis, StandardsRepository::BASES, true ) ) {
				$errors[ "$i.monetary_basis" ] = 'Must be one of: gold, silver, amount, none.';
			}

			if ( isset( $row['metric_grams'] ) && '' !== $row['metric_grams'] && null !== $row['metric_grams'] ) {
				if ( ! is_numeric( $row['metric_grams'] ) || (float) $row['metric_grams'] < 0 ) {
					$errors[ "$i.metric_grams" ] = 'Must be a non-negative number.';
				}
			}

			if ( ! empty( $row['last_reviewed'] ) && '' === Sanitizer::date( $row['last_reviewed'] ) ) {
				$errors[ "$i.last_reviewed" ] = 'Must be a valid Y-m-d date.';
			}
		}

		return $errors;
	}

	/**
	 * A row is "in use" if deleting it would break the active Zakat Nisab basis
	 * (e.g. removing the silver Nisab row while silver is the default basis).
	 *
	 * @param array<string,mixed> $row Row.
	 */
	private function is_row_in_use( array $row ): bool {
		if ( 'zakat' !== ( $row['module_ref'] ?? '' ) ) {
			return false;
		}
		$basis = (string) ( $this->settings->all()['zakat']['default_nisab_basis'] ?? 'silver' );
		return ( $row['monetary_basis'] ?? '' ) === $basis;
	}

	/**
	 * Mask secrets before returning settings to the browser. The api_key becomes
	 * "set"/"unset"; nothing sensitive leaves the server.
	 *
	 * @param array<string,mixed> $settings Full settings.
	 * @return array<string,mixed>
	 */
	private function mask_settings( array $settings ): array {
		$has_key = ! empty( $settings['pricing']['api_key'] );
		$settings['pricing']['api_key'] = $has_key ? 'set' : 'unset';
		return $settings;
	}
}
