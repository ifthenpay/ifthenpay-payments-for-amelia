<?php
/**
 * The page the customer lands on after booking.
 *
 * @package Ifthenpay\Amelia\Checkout
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Checkout;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Repository\TransactionRepository;

/**
 * Found by the token cookie the booking guard set, so there is nothing to guess in the URL.
 */
class PayPage {

	public const QUERY_VAR = 'iftp_am_pay';

	/**
	 * Address of the page.
	 *
	 * @return string
	 */
	public static function url(): string {
		return add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_render' ) );
	}

	/**
	 * Renders the page when asked for.
	 *
	 * @return void
	 */
	public function maybe_render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag, the token comes from the cookie.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}

		nocache_headers();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag.
		if ( 'done' === sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) ) {
			get_header();
			echo '<main class="iftp-am-pay" style="max-width:560px;margin:48px auto;padding:0 16px;"><h2>' . esc_html__( 'Thank you', 'ifthenpay-payments-for-amelia' ) . '</h2><p>' . esc_html__( 'You can close this window and go back to your booking, it updates by itself.', 'ifthenpay-payments-for-amelia' ) . '</p></main>';
			// I tell the booking tab to check at once, then close this one; the text stays if the browser refuses.
			wp_print_inline_script_tag( "try{new BroadcastChannel('iftp_am_pay').postMessage('done');}catch(e){}setTimeout(function(){window.close();},400);" );
			get_footer();
			exit;
		}

		$token = isset( $_COOKIE[ BookingGuard::COOKIE ] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_COOKIE[ BookingGuard::COOKIE ] ) ) ) : '';
		$row   = '' !== $token ? ( new TransactionRepository() )->find_by_token( (string) $token ) : null;

		status_header( null === $row ? 404 : 200 );
		get_header();

		echo '<main class="iftp-am-pay" style="max-width:560px;margin:48px auto;padding:0 16px;">';
		if ( null === $row ) {
			echo '<h2>' . esc_html__( 'We could not find your booking', 'ifthenpay-payments-for-amelia' ) . '</h2>';
			echo '<p>' . esc_html__( 'Open the booking page again to make a new one.', 'ifthenpay-payments-for-amelia' ) . '</p>';
		} else {
			$names = array(
				'MBWAY' => __( 'MB WAY', 'ifthenpay-payments-for-amelia' ),
				'PBL'   => __( 'Card and more', 'ifthenpay-payments-for-amelia' ),
				'MB'    => __( 'Multibanco reference', 'ifthenpay-payments-for-amelia' ),
			);
			echo '<h2>' . esc_html__( 'Your appointment is held', 'ifthenpay-payments-for-amelia' ) . '</h2>';
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: payment method name, 2: amount, 3: hold expiry time. */
					__( 'Pay %2$s with %1$s before %3$s to confirm it.', 'ifthenpay-payments-for-amelia' ),
					$names[ $row['method'] ] ?? $row['method'],
					number_format_i18n( (float) $row['amount'], 2 ) . ' €',
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['expires_at'] . ' UTC' ) )
				)
			) . '</p>';
		}
		echo '</main>';

		get_footer();
		exit;
	}
}
