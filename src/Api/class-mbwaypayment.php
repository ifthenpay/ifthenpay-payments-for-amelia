<?php
/**
 * MB WAY payment requests.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\ApiException;
use Ifthenpay\Amelia\Api\Exception\TransportException;

/**
 * Direct MB WAY, not through Pay by Link, so the customer answers on their phone while
 * we hold the slot for a few minutes only.
 */
class MbWayPayment {

	private const URL        = 'https://api.ifthenpay.com/spg/payment/mbway';
	private const STATUS_URL = 'https://api.ifthenpay.com/spg/payment/mbway/status';

	/** Status code for "request sent". */
	private const STATUS_OK = '000';

	/** Status code for "this number is not an MB WAY user". */
	private const STATUS_NOT_USER = '999';

	/**
	 * Normalises a phone to `351#9XXXXXXXX`. Returns an empty string when it is not a
	 * Portuguese mobile number.
	 *
	 * @param string $phone Whatever the customer typed.
	 *
	 * @return string
	 */
	public static function normalize_phone( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone ) ?? '';

		if ( 0 === strpos( $digits, '00351' ) ) {
			$digits = substr( $digits, 5 );
		} elseif ( 0 === strpos( $digits, '351' ) && 12 === strlen( $digits ) ) {
			$digits = substr( $digits, 3 );
		}

		return 1 === preg_match( '/^9\d{8}$/', $digits ) ? '351#' . $digits : '';
	}

	/**
	 * Sends the payment request to the customer's phone.
	 *
	 * @param string $mbway_key   Bare MB WAY key.
	 * @param string $order_id    Our token, at most 15 characters.
	 * @param string $amount      Amount already formatted with Amount::format().
	 * @param string $phone       Result of normalize_phone().
	 * @param string $description Shown in the app, cut to 70 characters.
	 * @param string $email       Optional customer email.
	 *
	 * @return object{request_id:string}
	 * @throws TransportException When refused, not an MB WAY user, or an outage.
	 */
	public static function create( string $mbway_key, string $order_id, string $amount, string $phone, string $description, string $email = '' ): object {
		$response = ApiClient::post(
			self::URL,
			array(
				'mbWayKey'     => $mbway_key,
				'orderId'      => $order_id,
				'amount'       => $amount,
				'mobileNumber' => $phone,
				'email'        => $email,
				'description'  => mb_substr( $description, 0, 70 ),
			)
		);

		$status = is_array( $response ) ? (string) ( $response['Status'] ?? '' ) : '';

		if ( self::STATUS_NOT_USER === $status ) {
			throw new TransportException( esc_html__( 'That number is not registered with MB WAY.', 'ifthenpay-payments-for-amelia' ) );
		}
		if ( self::STATUS_OK !== $status || empty( $response['RequestId'] ) ) {
			throw new TransportException(
				esc_html( ! empty( $response['Message'] ) ? (string) $response['Message'] : __( 'ifthenpay could not send the MB WAY request.', 'ifthenpay-payments-for-amelia' ) )
			);
		}

		return (object) array( 'request_id' => (string) $response['RequestId'] );
	}

	/**
	 * Asks ifthenpay where a request stands. The connector's status call takes the MB WAY
	 * key and the request id, so that is what I send. Returns the decoded body untouched:
	 * the real field names still need one sandbox run, and until then `Status` `000` is
	 * NOT read as paid (it may only mean "call ok"), see is_paid().
	 *
	 * @param string $mbway_key  Bare MB WAY key.
	 * @param string $request_id RequestId from create().
	 *
	 * @return array<mixed>
	 * @throws ApiException On a rejected key or an outage.
	 */
	public static function status( string $mbway_key, string $request_id ): array {
		$response = ApiClient::get(
			add_query_arg(
				array(
					'mbWayKey'  => rawurlencode( $mbway_key ),
					'requestId' => rawurlencode( $request_id ),
				),
				self::STATUS_URL
			)
		);

		return is_array( $response ) ? $response : array();
	}

	/**
	 * Whether a status() body says paid. Only an explicit paid word counts. The callback
	 * stays the real confirmation, this only speeds up the waiting screen.
	 *
	 * @param array<mixed> $body Result of status().
	 *
	 * @return bool
	 */
	public static function is_paid( array $body ): bool {
		foreach ( array( 'Estado', 'estado', 'State', 'state', 'Message', 'message' ) as $field ) {
			if ( isset( $body[ $field ] ) && in_array( strtoupper( (string) $body[ $field ] ), array( 'PAGO', 'PAID', 'SUCCESS' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a status() body says the customer refused or cancelled the request. Seen
	 * for real: Status 020 with Message "Declined by user", while a waiting request is
	 * Status 123 "Pending". Anything not clearly a refusal keeps waiting.
	 *
	 * @param array<mixed> $body Result of status().
	 *
	 * @return bool
	 */
	public static function is_declined( array $body ): bool {
		if ( '020' === (string) ( $body['Status'] ?? $body['status'] ?? '' ) ) {
			return true;
		}

		foreach ( array( 'Message', 'message', 'Estado', 'estado', 'State', 'state' ) as $field ) {
			if ( isset( $body[ $field ] ) && 1 === preg_match( '/declin|reject|refus|cancel|recus|rejeit|cancelad/i', (string) $body[ $field ] ) ) {
				return true;
			}
		}

		return false;
	}
}
