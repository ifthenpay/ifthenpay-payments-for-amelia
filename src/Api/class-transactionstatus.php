<?php
/**
 * Confirms a paid transaction directly with ifthenpay.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\TransportException;

/**
 * A completed transaction answers 200 with `{TransactionId, PaymentMethod, Amount,
 * OrderId}`, and OrderId echoes back the `id` we created the link with. An unknown id
 * is a 404 with an empty body.
 */
class TransactionStatus {

	private const URL = 'https://api.ifthenpay.com/gateway/transaction/status/get';

	/**
	 * Looks a transaction up.
	 *
	 * @param string $transaction_id ifthenpay's id, our request_id.
	 *
	 * @return object{payment_method:string,amount:string,order_id:string,raw:array<string,mixed>}|null Null when ifthenpay does not know it. The caller must still compare order_id and amount with its own row.
	 * @throws TransportException On an outage or an answer missing a required field.
	 */
	public static function check( string $transaction_id ): ?object {
		$raw = ApiClient::get( add_query_arg( array( 'transactionId' => rawurlencode( $transaction_id ) ), self::URL ), ApiClient::TIMEOUT_GENERAL, false );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$response = json_decode( $raw, true );
		if ( ! is_array( $response ) || empty( $response['PaymentMethod'] ) || ! isset( $response['Amount'] ) || '' === $response['Amount'] || empty( $response['OrderId'] ) ) {
			throw new TransportException( esc_html__( 'ifthenpay returned an unexpected answer while checking this payment.', 'ifthenpay-payments-for-amelia' ) );
		}

		return (object) array(
			'payment_method' => (string) $response['PaymentMethod'],
			'amount'         => (string) $response['Amount'],
			'order_id'       => (string) $response['OrderId'],
			'raw'            => $response,
		);
	}
}
