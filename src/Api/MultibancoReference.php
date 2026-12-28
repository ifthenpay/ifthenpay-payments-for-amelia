<?php
/**
 * Multibanco reference generation.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\TransportException;

/**
 * The expiry is always sent. Leaving it out means a reference that never expires, and
 * here that would be a slot held forever.
 */
class MultibancoReference {

	private const BASE_URL = 'https://api.ifthenpay.com/multibanco/reference';

	/**
	 * Requests a reference.
	 *
	 * @param string $mb_key      Bare MB key.
	 * @param string $order_id    Our token, sent as `orderId`.
	 * @param string $amount      Amount already formatted with Amount::format().
	 * @param int    $expiry_days Days the reference stays valid, at least 1.
	 * @param bool   $sandbox     Use the sandbox endpoint.
	 *
	 * @return object{entity:string,reference:string,amount:string,expiry_date:string,request_id:string}
	 * @throws TransportException On a refusal or an outage.
	 */
	public static function create( string $mb_key, string $order_id, string $amount, int $expiry_days, bool $sandbox = false ): object {
		$response = ApiClient::post(
			self::BASE_URL . '/' . ( $sandbox ? 'sandbox' : 'init' ),
			array(
				'mbKey'      => $mb_key,
				'orderId'    => $order_id,
				'amount'     => $amount,
				'expiryDays' => max( 1, $expiry_days ),
			)
		);

		if ( ! is_array( $response ) || '0' !== (string) ( $response['Status'] ?? '' ) || empty( $response['Reference'] ) ) {
			throw new TransportException(
				esc_html( ! empty( $response['Message'] ) ? (string) $response['Message'] : __( 'ifthenpay refused the Multibanco reference.', 'ifthenpay-payments-for-amelia' ) )
			);
		}

		return (object) array(
			'entity'      => (string) ( $response['Entity'] ?? '' ),
			'reference'   => (string) $response['Reference'],
			'amount'      => (string) ( $response['Amount'] ?? $amount ),
			'expiry_date' => (string) ( $response['ExpiryDate'] ?? '' ),
			'request_id'  => (string) ( $response['RequestId'] ?? '' ),
		);
	}
}
