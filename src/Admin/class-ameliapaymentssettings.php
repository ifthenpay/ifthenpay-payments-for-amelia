<?php
/**
 * Our entry on Amelia's Settings > Payments screen.
 *
 * @package Ifthenpay\Amelia\Admin
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Admin;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Support\Settings;

/**
 * Amelia's settings screen is a compiled Vue app with no extension point, so I add
 * a small script that puts ifthenpay next to On-site and in the default method list.
 */
class AmeliaPaymentsSettings {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_iftp_am_set_default', array( $this, 'ajax_set_default' ) );
	}

	/**
	 * Loads the script on Amelia's settings page only.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'wpamelia-settings' !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_script(
			'iftp-am-amelia-settings',
			IFTP_AM_JS_URL . '/amelia-settings.js',
			array(),
			ifthenpay_am_asset_version( 'js/amelia-settings.js' ),
			true
		);

		wp_localize_script(
			'iftp-am-amelia-settings',
			'iftpAmPayments',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'iftp_am_admin' ),
				'connected' => Settings::is_connected(),
				'isDefault' => (bool) Settings::get( 'is_default' ),
				'pageUrl'   => admin_url( 'admin.php?page=' . SettingsPage::SLUG ),
				'i18n'      => array(
					'name'      => 'ifthenpay',
					'configure' => __( 'Configure', 'ifthenpay-payments-for-amelia' ),
					'connect'   => __( 'Connect', 'ifthenpay-payments-for-amelia' ),
				),
			)
		);
	}

	/**
	 * Stores whether ifthenpay is the preselected method at checkout.
	 *
	 * @return void
	 */
	public function ajax_set_default(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'ifthenpay-payments-for-amelia' ) ), 403 );
		}
		check_ajax_referer( 'iftp_am_admin', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$value = isset( $_POST['value'] ) ? absint( wp_unslash( $_POST['value'] ) ) : 0;

		Settings::update( array( 'is_default' => $value ? 1 : 0 ) );

		wp_send_json_success();
	}
}
