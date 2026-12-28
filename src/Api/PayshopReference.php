<?php
/**
 * Payshop reference creation.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\TransportException;

/**
 * Like Multibanco, the expiry is always sent so an unpaid reference cannot hold a slot forever.
 * Unlike the newer endpoints, this one still takes the Portuguese field names.
 */
class PayshopReference {

	private const URL = 'https://api.ifthenpay.com/payshop/reference/';

	/**
	 * Requests a reference.
	 *
	 * @param string $payshop_key Bare Payshop key.
	 * @param string $order_id    Our token.
	 * @param string $amount      Amount already formatted with Amount::format().
	 * @param string $expiry_date Last valid day, YYYYMMDD.
	 *
	 * @return object{reference:string,amount:string,expiry_date:string,request_id:string}
	 * @throws TransportException On a refusal or an outage.
	 */
	public static function create( string $payshop_key, string $order_id, string $amount, string $expiry_date ): object {
		$response = ApiClient::post(
			self::URL,
			array(
				'payshopkey' => $payshop_key,
				'id'         => $order_id,
				'valor'      => $amount,
				'validade'   => $expiry_date,
			)
		);

		if ( ! is_array( $response ) || '0' !== (string) ( $response['Code'] ?? '' ) || empty( $response['Reference'] ) ) {
			throw new TransportException(
				esc_html( ! empty( $response['Message'] ) ? (string) $response['Message'] : __( 'ifthenpay refused the Payshop reference.', 'ifthenpay-payments-for-amelia' ) )
			);
		}

		return (object) array(
			'reference'   => (string) $response['Reference'],
			'amount'      => $amount,
			'expiry_date' => $expiry_date,
			'request_id'  => (string) ( $response['RequestId'] ?? '' ),
		);
	}
}
