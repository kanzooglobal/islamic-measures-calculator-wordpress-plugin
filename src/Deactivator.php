<?php
/**
 * Deactivation: stop the scheduled work, leave the data alone.
 *
 * Deactivation is not uninstall. The board's standards, settings and the price cache
 * all survive, so re-activating restores the exact prior state. Data removal is
 * handled only by uninstall.php, and only when the admin opts in.
 *
 * @package ShariaBoard\IslamicCalc
 */

namespace ShariaBoard\IslamicCalc;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Deactivator {

	public static function deactivate(): void {
		Cron::unschedule();
	}
}
