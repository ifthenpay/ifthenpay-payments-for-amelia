<?php
/**
 * Front-end assets for the Amelia booking form.
 *
 * @package Ifthenpay\Amelia\Checkout
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Checkout;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Admin\SettingsPage;
use Ifthenpay\Amelia\Api\MethodCatalog;
use Ifthenpay\Amelia\Support\Accounts;
use Ifthenpay\Amelia\Support\Messages;
use Ifthenpay\Amelia\Support\Settings;

/**
 * Amelia's booking form is compiled Vue, so the method picker is added by a small
 * script that works on the rendered payment step. The server stays the authority:
 * the booking guard re-checks every rule the picker applies.
 */
class CheckoutAssets {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Loads the picker on pages that carry an Amelia booking form.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! Settings::is_connected() || ! $this->page_has_booking_form() ) {
			return;
		}

		wp_enqueue_style(
			'iftp-am-checkout',
			IFTP_AM_CSS_URL . '/checkout.css',
			array(),
			ifthenpay_am_asset_version( 'css/checkout.css' )
		);
		wp_enqueue_script(
			'iftp-am-checkout',
			IFTP_AM_JS_URL . '/checkout.js',
			array(),
			ifthenpay_am_asset_version( 'js/checkout.js' ),
			true
		);

		wp_localize_script( 'iftp-am-checkout', 'iftpAmCheckout', $this->config() );
	}

	/**
	 * What the script needs to build the picker.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		$s       = Settings::all();
		$pbl     = SettingsPage::pbl_methods();
		$pbl_on  = array();
		$enabled = is_array( $s['pbl_methods'] ) ? $s['pbl_methods'] : array();

		foreach ( is_array( $pbl ) ? $pbl : array() as $code => $info ) {
			if ( in_array( $code, $enabled, true ) ) {
				$pbl_on[] = array(
					'code'  => $code,
					'label' => $info['label'],
					'image' => $info['image'],
				);
			}
		}

		$catalog = MethodCatalog::get();
		$logos   = array(
			'MBWAY'   => is_array( $catalog ) && isset( $catalog['MBWAY'] ) ? $catalog['MBWAY']['image'] : '',
			'MB'      => is_array( $catalog ) && isset( $catalog['MB'] ) ? $catalog['MB']['image'] : '',
			'PAYSHOP' => is_array( $catalog ) && isset( $catalog['PAYSHOP'] ) ? $catalog['PAYSHOP']['image'] : '',
		);

		return array(
			'logos'      => $logos,
			'supportUrl' => 'https://helpdesk.ifthenpay.com/',
			'brandLogo'  => IFTP_AM_IMAGES_URL . '/logo-color.svg',
			'siteName'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'isDefault'  => (bool) $s['is_default'],
			'payUrl'     => PayPage::url(),
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( PaymentStarter::NONCE ),
			'methods'    => array(
				'MBWAY'   => array(
					'enabled' => (bool) $s['mbway_enabled'] && Accounts::has( 'MBWAY' ),
					'leadMin' => 0,
				),
				'PBL'     => array(
					'enabled'  => (bool) $s['pbl_enabled'] && array() !== $pbl_on,
					'leadMin'  => (int) $s['pbl_lead_days'] * 1440,
					'children' => $pbl_on,
				),
				'MB'      => array(
					'enabled' => (bool) $s['mb_enabled'] && Accounts::has( 'MB' ),
					'leadMin' => (int) $s['mb_lead_days'] * 1440,
				),
				'PAYSHOP' => array(
					'enabled' => (bool) $s['payshop_enabled'] && Accounts::has( 'PAYSHOP' ),
					'leadMin' => (int) $s['payshop_lead_days'] * 1440,
				),
			),
			'i18n'       => array(
				'secure'        => __( 'Secure payment', 'ifthenpay-payments-for-amelia' ),
				'via'           => __( 'via', 'ifthenpay-payments-for-amelia' ),
				'whatIs'        => __( 'What is ifthenpay?', 'ifthenpay-payments-for-amelia' ),
				'about'         => __( 'A Portuguese payment institution licensed by Banco de Portugal. Your card and phone details are never shared with the business.', 'ifthenpay-payments-for-amelia' ),
				'licensed'      => __( 'Licensed by Banco de Portugal', 'ifthenpay-payments-for-amelia' ),
				'pci'           => __( 'PCI DSS certified', 'ifthenpay-payments-for-amelia' ),
				'scope'         => __( 'ifthenpay only handles the payment. It does not sell or deliver anything. Questions about your appointment go to the business, questions about the payment itself go to ifthenpay support.', 'ifthenpay-payments-for-amelia' ),
				'support'       => __( 'ifthenpay support', 'ifthenpay-payments-for-amelia' ),
				/* translators: %s: name of the business the customer is booking with. */
				'statement'     => __( 'On your phone or statement the payment appears as ifthenpay, the payment provider for %s.', 'ifthenpay-payments-for-amelia' ),
				'MBWAY'         => __( 'MB WAY', 'ifthenpay-payments-for-amelia' ),
				'MBWAY_help'    => __( 'Approve on your phone', 'ifthenpay-payments-for-amelia' ),
				'MB'            => __( 'Multibanco', 'ifthenpay-payments-for-amelia' ),
				'MB_help'       => __( 'Pay with a reference', 'ifthenpay-payments-for-amelia' ),
				'PAYSHOP'       => __( 'Payshop', 'ifthenpay-payments-for-amelia' ),
				'PAYSHOP_help'  => __( 'Pay in store', 'ifthenpay-payments-for-amelia' ),
				'PBL'           => __( 'Card and more', 'ifthenpay-payments-for-amelia' ),
				'PBL_help'      => __( 'Visa, Mastercard, Apple Pay, Google Pay', 'ifthenpay-payments-for-amelia' ),
				'moreAhead'     => __( 'More ways to pay are offered for appointments further ahead.', 'ifthenpay-payments-for-amelia' ),
				'redirecting'   => __( 'Taking you to the payment…', 'ifthenpay-payments-for-amelia' ),
				'pickOne'       => __( 'Choose a payment method to continue.', 'ifthenpay-payments-for-amelia' ),
				'phoneLabel'    => __( 'MB WAY phone number', 'ifthenpay-payments-for-amelia' ),
				'phoneHint'     => __( '9XX XXX XXX', 'ifthenpay-payments-for-amelia' ),
				'send'          => __( 'Send payment request', 'ifthenpay-payments-for-amelia' ),
				'sending'       => __( 'Sending…', 'ifthenpay-payments-for-amelia' ),
				'mbwayTitle'    => __( 'Pay with MB WAY', 'ifthenpay-payments-for-amelia' ),
				'mbwayAsk'      => __( 'Enter the phone number of your MB WAY account. We send the payment request to the app.', 'ifthenpay-payments-for-amelia' ),
				'waitTitle'     => Messages::text( 'waitTitle' ),
				'waitText'      => Messages::text( 'waitText' ),
				'timeLeft'      => __( 'Time left', 'ifthenpay-payments-for-amelia' ),
				'orderId'       => __( 'Payment ID', 'ifthenpay-payments-for-amelia' ),
				'amount'        => __( 'Amount', 'ifthenpay-payments-for-amelia' ),
				'entity'        => __( 'Entity', 'ifthenpay-payments-for-amelia' ),
				'reference'     => __( 'Reference', 'ifthenpay-payments-for-amelia' ),
				'validUntil'    => __( 'Valid until', 'ifthenpay-payments-for-amelia' ),
				'mbTitle'       => Messages::text( 'mbTitle' ),
				'mbText'        => Messages::text( 'mbText' ),
				'psTitle'       => Messages::text( 'psTitle' ),
				'psText'        => Messages::text( 'psText' ),
				'pblTitle'      => Messages::text( 'pblTitle' ),
				'pblText'       => Messages::text( 'pblText' ),
				'openAgain'     => __( 'Open the payment page', 'ifthenpay-payments-for-amelia' ),
				'paidTitle'     => Messages::text( 'paidTitle' ),
				'paidText'      => Messages::text( 'paidText' ),
				'expiredTitle'  => Messages::text( 'expiredTitle' ),
				'expiredText'   => Messages::text( 'expiredText' ),
				'declinedTitle' => __( 'Payment declined', 'ifthenpay-payments-for-amelia' ),
				'declinedText'  => __( 'The MB WAY request was declined or cancelled, so nothing was charged and the slot was released.', 'ifthenpay-payments-for-amelia' ),
				'bookAgain'     => __( 'Book again', 'ifthenpay-payments-for-amelia' ),
				'errorGeneric'  => __( 'Something went wrong. Please try again.', 'ifthenpay-payments-for-amelia' ),
				'capNotice'     => Messages::text( 'capNotice' ),
				'methodNotice'  => Messages::text( 'methodNotice' ),
				'close'         => __( 'Close', 'ifthenpay-payments-for-amelia' ),
			),
		);
	}

	/**
	 * Whether the current page renders an Amelia booking shortcode or block.
	 *
	 * @return bool
	 */
	private function page_has_booking_form(): bool {
		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		return false !== strpos( $post->post_content, '[ameliastepbooking' )
			|| false !== strpos( $post->post_content, '[ameliabooking' )
			|| false !== strpos( $post->post_content, '[ameliacatalogbooking' )
			|| false !== strpos( $post->post_content, 'wp:amelia/' );
	}
}
