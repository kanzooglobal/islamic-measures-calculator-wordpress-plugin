<?php
/**
 * wp-admin surface. Registers the settings page (capability-gated), mounts the admin
 * React app, and hands it the current standards + masked settings via window.IMC_ADMIN.
 *
 * The admin bundle is enqueued ONLY on our screen, so it never loads elsewhere in
 * wp-admin. The pricing API key is never sent to the browser (masked by the Projector).
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc\Admin;

use ShariaBoard\IslamicCalc\Assets;
use ShariaBoard\IslamicCalc\Rest\Controller;
use ShariaBoard\IslamicCalc\Services\PricingService;
use ShariaBoard\IslamicCalc\Services\SettingsRepository;
use ShariaBoard\IslamicCalc\Services\StandardsRepository;
use ShariaBoard\IslamicCalc\Support\Projector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Menu {

	private const SLUG   = 'islamic-calculator';
	private const HANDLE = 'imc-admin';

	/** @var SettingsRepository */
	private $settings;

	/** @var StandardsRepository */
	private $standards;

	/** @var PricingService */
	private $pricing;

	/** @var string Screen hook suffix, set on registration. */
	private $hook = '';

	public function __construct( SettingsRepository $settings, StandardsRepository $standards, PricingService $pricing ) {
		$this->settings  = $settings;
		$this->standards = $standards;
		$this->pricing   = $pricing;
	}

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function register(): void {
		$this->hook = add_menu_page(
			__( 'Islamic Calculator', 'islamic-measures-calculator' ),
			__( 'Islamic Calculator', 'islamic-measures-calculator' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-calculator',
			58
		);
	}

	public function render(): void {
		echo '<div class="wrap"><div id="imc-admin"></div></div>';
	}

	/**
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue( string $hook ): void {
		if ( $hook !== $this->hook ) {
			return; // Only our screen.
		}

		$asset = Assets::asset_meta( 'admin' );

		wp_enqueue_script(
			self::HANDLE,
			IMC_BUILD_URL . 'admin.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( IMC_BUILD . 'admin.css' ) ) {
			wp_enqueue_style(
				self::HANDLE,
				IMC_BUILD_URL . 'admin.css',
				array(),
				$asset['version']
			);
		}

		wp_set_script_translations( self::HANDLE, 'islamic-measures-calculator', IMC_DIR . 'languages' );

		wp_add_inline_script(
			self::HANDLE,
			'window.IMC_ADMIN = ' . wp_json_encode( $this->boot_payload() ) . ';',
			'before'
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function boot_payload(): array {
		$settings = $this->settings->all();

		return array(
			'restUrl'    => esc_url_raw( rest_url( Controller::REST_NAMESPACE ) ),
			'buildUrl'   => esc_url_raw( IMC_BUILD_URL ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'version'    => IMC_VERSION,
			'standards'  => $this->standards->to_client(),
			'settings'   => Projector::admin_settings( $settings ),
			'currencies' => Projector::config( $settings )['currencies'],
		);
	}
}
