<?php
/**
 * Plugin Name:         ifthenpay | Payments for Amelia
 * Plugin URI:          https://github.com/ifthenpay/ifthenpay-payments-for-amelia
 * Description:         Amelia integration for payments with ifthenpay: MB WAY, Multibanco reference and Pay by Link (cards, Apple Pay, Google Pay, Pix).
 * Version:             1.0.0
 * Requires at least:   6.5
 * Requires PHP:        7.4
 * Requires Plugins:    ameliabooking
 * Author:              ifthenpay
 * Author URI:          https://ifthenpay.com/
 * License:             GPLv3 or later
 * License URI:         https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:         ifthenpay-payments-for-amelia
 * Domain Path:         /languages
 *
 * @package Ifthenpay\Amelia
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You shall not pass!' );
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';

/** Single source of truth. */
define( 'IFTP_AM_VERSION', '1.0.0' );
define( 'IFTP_AM_FILE', __FILE__ );
define( 'IFTP_AM_PATH', untrailingslashit( plugin_dir_path( __FILE__ ) ) );
define( 'IFTP_AM_URL', untrailingslashit( plugin_dir_url( __FILE__ ) ) );
define( 'IFTP_AM_ASSETS_URL', IFTP_AM_URL . '/assets' );
define( 'IFTP_AM_CSS_URL', IFTP_AM_ASSETS_URL . '/css' );
define( 'IFTP_AM_JS_URL', IFTP_AM_ASSETS_URL . '/js' );
define( 'IFTP_AM_IMAGES_URL', IFTP_AM_ASSETS_URL . '/img' );

/**
 * The ifthenpay API has no Amelia gateway type yet, so for now I borrow Forminator's.
 * Both values live here only, swapping them later is a one-line change.
 */
define( 'IFTP_AM_GATEWAY_TYPE', 'Forminator' );
define( 'IFTP_AM_CALLBACK_CMS', 'forminator' );

/**
 * Cache-busting version for one enqueued asset: its on-disk mtime, so editing
 * a CSS/JS file changes the query string right away.
 *
 * @param string $relative_path Path relative to the plugin's `assets/` dir, e.g. `css/admin.css`.
 *
 * @return string
 */
function ifthenpay_am_asset_version( string $relative_path ): string {
	$file  = IFTP_AM_PATH . '/assets/' . $relative_path;
	$mtime = file_exists( $file ) ? filemtime( $file ) : false;

	return false !== $mtime ? (string) $mtime : IFTP_AM_VERSION;
}

/** PSR-4 autoload (Composer). */
$iftp_am_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $iftp_am_autoload ) ) {
	require_once $iftp_am_autoload;
}

/**
 * Only run once Amelia is active. Wiring runs on 'plugins_loaded' so every
 * plugin (Amelia included) has registered itself first.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! is_plugin_active( 'ameliabooking/ameliabooking.php' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-warning"><p>' .
						esc_html__( 'ifthenpay | Payments for Amelia requires the Amelia booking plugin to be installed and active.', 'ifthenpay-payments-for-amelia' ) .
						'</p></div>';
				}
			);
			return;
		}

		( new Ifthenpay\Amelia\Plugin() )->boot();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		// The sweep is ours, so it stops with the plugin.
		wp_clear_scheduled_hook( 'iftp_am_sweep' );
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
			require_once __DIR__ . '/vendor/autoload.php';
		}
		( new Ifthenpay\Amelia\Repository\TransactionRepository() )->install_table();
		update_option( 'iftp_am_activated', true );
	}
);
