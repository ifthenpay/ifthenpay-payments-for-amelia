<?php
/**
 * Pay by Link creation.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\TransportException;

/**
 * Card, Apple Pay, Google Pay and Pix. The payload is the caller's job, this class
 * only owns the call and the response contract.
 */
class PayByLink {

	private const URL = 'https://api.ifthenpay.com/gateway/pinpay';

	/**
	 * Creates a link.
	 *
	 * @param string               $gateway_key Gateway key.
	 * @param array<string, mixed> $payload     id (numeric, at most 15), amount, description, lang, accounts, selected_method, otp, expiredate, return URLs.
	 *
	 * @return object{pin_code:string,pinpay_url:string,redirect_url:string}
	 * @throws TransportException On an outage or an incomplete answer.
	 */
	public static function create( string $gateway_key, array $payload ): object {
		$response = ApiClient::post( self::URL . '/' . rawurlencode( $gateway_key ), $payload );

		if ( ! is_array( $response ) || empty( $response['PinCode'] ) || empty( $response['PinpayUrl'] ) || empty( $response['RedirectUrl'] ) ) {
			throw new TransportException( esc_html__( 'ifthenpay returned an incomplete Pay by Link answer.', 'ifthenpay-payments-for-amelia' ) );
		}

		return (object) array(
			'pin_code'     => (string) $response['PinCode'],
			'pinpay_url'   => (string) $response['PinpayUrl'],
			'redirect_url' => (string) $response['RedirectUrl'],
		);
	}
}
