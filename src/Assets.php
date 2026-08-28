<?php
/**
 * Asset registration.
 *
 * Scripts and styles are REGISTERED here but only ENQUEUED when the shortcode
 * actually renders (see Shortcode), so a page without the widget ships none of this
 * plugin's JS/CSS. Dependencies and the cache-busting version string are read from
 * the build/*.asset.php files that @wordpress/scripts generates, so we never hand-
 * maintain a dependency list or a version query arg.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Assets {

	public const HANDLE_FRONTEND = 'imc-frontend';
	public const HANDLE_ADMIN    = 'imc-admin';

	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend' ) );
	}

	/**
	 * Register (not enqueue) the public bundle. Shortcode enqueues it on demand.
	 */
	public function register_frontend(): void {
		$asset = self::asset_meta( 'frontend' );

		wp_register_script(
			self::HANDLE_FRONTEND,
			IMC_BUILD_URL . 'frontend.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations(
			self::HANDLE_FRONTEND,
			'islamic-measures-calculator',
			IMC_DIR . 'languages'
		);

		// A stylesheet is only emitted if the entry imports CSS/SCSS; guard for it.
		if ( file_exists( IMC_BUILD . 'frontend.css' ) ) {
			wp_register_style(
				self::HANDLE_FRONTEND,
				IMC_BUILD_URL . 'frontend.css',
				array(),
				$asset['version']
			);
		}

		// Stylesheets are printed in <head> during wp_head. A shortcode renders later, in
		// the body, which is too late for a <head> stylesheet -- so when the current
		// singular post contains the shortcode, enqueue here on wp_enqueue_scripts. The
		// shortcode callback also enqueues (idempotent) to cover widget/block placements
		// and reusable blocks that this early check cannot see.
		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, 'islamic_calculator' ) ) {
				wp_enqueue_script( self::HANDLE_FRONTEND );
				if ( wp_style_is( self::HANDLE_FRONTEND, 'registered' ) ) {
					wp_enqueue_style( self::HANDLE_FRONTEND );
				}
			}
		}
	}

	/**
	 * Read a build entry's generated dependency/version metadata.
	 *
	 * Falls back to a sensible default (wp-element + plugin version) when the build
	 * has not run yet, so activating before `npm run build` degrades gracefully
	 * instead of fataling.
	 *
	 * @param string $entry Build entry name, e.g. "frontend".
	 * @return array{dependencies:array<int,string>,version:string}
	 */
	public static function asset_meta( string $entry ): array {
		$file = IMC_BUILD . $entry . '.asset.php';

		if ( is_readable( $file ) ) {
			$meta = require $file;
			if ( is_array( $meta ) ) {
				return array(
					'dependencies' => isset( $meta['dependencies'] ) ? (array) $meta['dependencies'] : array(),
					'version'      => isset( $meta['version'] ) ? (string) $meta['version'] : IMC_VERSION,
				);
			}
		}

		return array(
			'dependencies' => array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
			'version'      => IMC_VERSION,
		);
	}
}
