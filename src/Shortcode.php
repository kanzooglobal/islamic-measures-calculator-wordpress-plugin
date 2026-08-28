<?php
/**
 * The one and only shortcode: [islamic_calculator].
 *
 * Renders a single mount node and hands the React app everything it needs for the
 * first paint via window.IMC_BOOT -- config, standards and a pricing snapshot are
 * inlined, so the widget renders immediately with zero REST round-trips. The app can
 * still call the REST API later (a currency change, background revalidation).
 *
 * IMC_BOOT is built exclusively from Support\Projector, so no secret (the pricing API
 * key) can reach the page.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc;

use ShariaBoard\IslamicCalc\Rest\Controller;
use ShariaBoard\IslamicCalc\Services\PricingService;
use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Services\StandardsRepository;
use ShariaBoard\IslamicCalc\Support\Projector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcode {

	private const TAG = 'islamic_calculator';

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

	public function hooks(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Render the mount node and enqueue the app.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes (reserved for future use).
	 * @return string
	 */
	public function render( $atts = array() ): string {
		wp_enqueue_script( Assets::HANDLE_FRONTEND );

		if ( wp_style_is( Assets::HANDLE_FRONTEND, 'registered' ) ) {
			wp_enqueue_style( Assets::HANDLE_FRONTEND );
		}

		// Emit the boot payload as a direct inline <script> right before the mount node.
		// It prints in the body, above the footer-loaded bundle, so IMC_BOOT is always
		// defined before frontend.js runs -- and, unlike a static-guarded
		// wp_add_inline_script(), it does not break when a block theme runs the_content
		// more than once. JSON_HEX_TAG/AMP hex-escape < > &, so admin-entered standards
		// text can never break out of the <script> tag (XSS-safe).
		$settings = $this->settings->all();

		$boot = wp_json_encode(
			$this->boot_payload( $settings ),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		// Apply the board's Appearance settings as inline CSS custom properties on the mount
		// node (server-side, so the brand colour is correct on the very first paint with no
		// flash of the default). Scoped to #imc-app, so nothing leaks into the host theme.
		$style   = $this->appearance_style( (array) ( $settings['appearance'] ?? array() ) );
		$style_a = '' !== $style ? sprintf( ' style="%s"', esc_attr( $style ) ) : '';
		$density = in_array( $settings['appearance']['density'] ?? '', array( 'comfortable', 'compact' ), true )
			? (string) $settings['appearance']['density'] : 'comfortable';

		return sprintf(
			'<script id="imc-boot">window.IMC_BOOT = %1$s;</script>' .
			'<div class="imc-app" id="imc-app" data-imc-version="%2$s" data-imc-density="%5$s"%6$s><noscript>%3$s</noscript><div class="imc-app__boot" aria-hidden="true">%4$s</div></div>',
			$boot,
			esc_attr( IMC_VERSION ),
			esc_html__( 'This calculator needs JavaScript enabled in your browser.', 'islamic-measures-calculator' ),
			esc_html__( 'Loading the Islamic Measures & Calculator…', 'islamic-measures-calculator' ),
			esc_attr( $density ),
			$style_a
		);
	}

	/**
	 * Build the inline CSS custom-property declarations from the appearance settings.
	 * Overrides the brand primary + hover, derives the light tints and focus ring from the
	 * chosen colour (so the whole widget re-themes cohesively, not just the solid buttons),
	 * and sets the base corner radius. Returns "" when nothing valid is set.
	 *
	 * @param array<string,mixed> $appearance The settings['appearance'] block.
	 */
	private function appearance_style( array $appearance ): string {
		$parts = array();

		$primary = sanitize_hex_color( (string) ( $appearance['primary'] ?? '' ) );
		if ( $primary ) {
			$parts[] = '--imc-primary:' . $primary;
			$rgb = self::hex_to_rgb( $primary );
			if ( $rgb ) {
				$parts[] = '--imc-primary-tint:' . self::mix_white( $rgb, 0.88 );
				$parts[] = '--imc-primary-tint-2:' . self::mix_white( $rgb, 0.93 );
				$parts[] = sprintf( '--imc-ring:0 0 0 3px rgba(%d,%d,%d,0.28)', $rgb[0], $rgb[1], $rgb[2] );
			}
		}

		$primary_dark = sanitize_hex_color( (string) ( $appearance['primary_dark'] ?? '' ) );
		if ( $primary_dark ) {
			$parts[] = '--imc-primary-dark:' . $primary_dark;
		}

		$radius = trim( (string) ( $appearance['radius'] ?? '' ) );
		if ( preg_match( '/^\d{1,3}(px|rem|em)?$/', $radius ) ) {
			$parts[] = '--imc-radius:' . $radius;
		}

		return implode( ';', $parts );
	}

	/**
	 * @param string $hex A #rrggbb or #rgb colour (already validated).
	 * @return array{0:int,1:int,2:int}|null
	 */
	private static function hex_to_rgb( string $hex ): ?array {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return null;
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Mix an RGB colour toward white. $white is the white share (0..1).
	 *
	 * @param array{0:int,1:int,2:int} $rgb
	 */
	private static function mix_white( array $rgb, float $white ): string {
		$mix = static function ( $c ) use ( $white ) {
			return max( 0, min( 255, (int) round( $c + ( 255 - $c ) * $white ) ) );
		};
		return sprintf( '#%02x%02x%02x', $mix( $rgb[0] ), $mix( $rgb[1] ), $mix( $rgb[2] ) );
	}

	/**
	 * Assemble window.IMC_BOOT. Everything here is safe for the browser -- built from
	 * the Projector allow-lists, never raw settings.
	 *
	 * @return array<string,mixed>
	 */
	private function boot_payload( array $settings ): array {
		$default_country = (string) ( $settings['regions']['default_country'] ?? 'US' );
		$currency        = (string) ( $settings['regions']['countries'][ $default_country ]['currency'] ?? 'USD' );

		return array(
			'restUrl'   => esc_url_raw( rest_url( Controller::REST_NAMESPACE ) ),
			'buildUrl'  => esc_url_raw( IMC_BUILD_URL ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'version'   => IMC_VERSION,
			'config'    => Projector::config( $settings ),
			'standards' => array(
				'rows'         => $this->standards->to_client(),
				'source'       => __( 'Sharia Board of America', 'islamic-measures-calculator' ),
				'generated_at' => time(),
			),
			// Uses the fresh transient when available, else last-known-good (flagged
			// stale) -- never a blank, never a stray secret.
			'pricing'   => $this->pricing->get_for_currency( $currency ),
		);
	}
}
