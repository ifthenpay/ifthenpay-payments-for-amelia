<?php
/**
 * HTTP transport for every call to ifthenpay.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\ApiException;
use Ifthenpay\Amelia\Api\Exception\CredentialException;
use Ifthenpay\Amelia\Api\Exception\TransportException;

/**
 * One place for the timeout policy and the error model, so nothing else calls
 * wp_remote_*() directly.
 */
class ApiClient {

	/** Settings-page calls: an outage must not keep the merchant waiting. */
	public const TIMEOUT_SHORT = 5;

	/** Every other call. */
	public const TIMEOUT_GENERAL = 10;

	/**
	 * GET request.
	 *
	 * @param string $url          Full URL.
	 * @param int    $timeout      Seconds.
	 * @param bool   $expects_json False for plain-text endpoints, the raw body is returned.
	 *
	 * @return array<mixed>|string
	 * @throws ApiException On 401/403 or a transport failure.
	 */
	public static function get( string $url, int $timeout = self::TIMEOUT_GENERAL, bool $expects_json = true ) {
		return self::request( 'GET', $url, null, $timeout, $expects_json );
	}

	/**
	 * POST request with a JSON body.
	 *
	 * @param string               $url          Full URL.
	 * @param array<string, mixed> $body         Payload.
	 * @param int                  $timeout      Seconds.
	 * @param bool                 $expects_json False for plain-text endpoints.
	 *
	 * @return array<mixed>|string
	 * @throws ApiException On 401/403 or a transport failure.
	 */
	public static function post( string $url, array $body, int $timeout = self::TIMEOUT_GENERAL, bool $expects_json = true ) {
		return self::request( 'POST', $url, $body, $timeout, $expects_json );
	}

	/**
	 * Shared by get() and post().
	 *
	 * @param string                    $method       HTTP method.
	 * @param string                    $url          Full URL.
	 * @param array<string, mixed>|null $body         Payload or null.
	 * @param int                       $timeout      Seconds.
	 * @param bool                      $expects_json Parse the body as JSON.
	 *
	 * @return array<mixed>|string
	 * @throws CredentialException On 401/403.
	 * @throws TransportException On a transport failure.
	 */
	private static function request( string $method, string $url, ?array $body, int $timeout, bool $expects_json ) {
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
		);

		if ( null !== $body ) {
			$encoded = wp_json_encode( $body );
			if ( false === $encoded ) {
				throw new TransportException( esc_html__( 'The request could not be encoded.', 'ifthenpay-payments-for-amelia' ) );
			}
			$args['headers'] = array( 'Content-Type' => 'application/json' );
			$args['body']    = $encoded;
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new TransportException( esc_html( $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $status || 403 === $status ) {
			throw new CredentialException( esc_html__( 'ifthenpay rejected the credentials.', 'ifthenpay-payments-for-amelia' ) );
		}
		if ( $status >= 500 ) {
			throw new TransportException(
				esc_html(
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'ifthenpay returned a server error (%d).', 'ifthenpay-payments-for-amelia' ),
						$status
					)
				)
			);
		}

		$raw = wp_remote_retrieve_body( $response );
		if ( ! $expects_json ) {
			return $raw;
		}

		$decoded = json_decode( $raw, true );
		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			throw new TransportException( esc_html__( 'ifthenpay returned something I could not read.', 'ifthenpay-payments-for-amelia' ) );
		}

		return is_array( $decoded ) ? $decoded : array();
	}
}
