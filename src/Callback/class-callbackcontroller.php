<?php
/**
 * The URL ifthenpay calls when a payment arrives.
 *
 * @package Ifthenpay\Amelia\Callback
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Callback;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Amount;
use Ifthenpay\Amelia\Api\Exception\TransportException;
use Ifthenpay\Amelia\Api\TransactionStatus;
use Ifthenpay\Amelia\Payment\Settler;
use Ifthenpay\Amelia\Repository\TransactionRepository;

/**
 * Not for logged-in users, ifthenpay is the caller. The gate is the anti-phishing key,
 * checked in authorize() against the gateway key stored on the payment before anything
 * else runs. 400 means missing parameters, 404 not ours, 403 a wrong key, 409 a wrong
 * amount, 500 asks ifthenpay to try again.
 */
class CallbackController {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_route(): void {
		register_rest_route(
			'ifthenpay-amelia/v1',
			'/callback',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'authorize' ),
			)
		);
	}

	/**
	 * Lets the request in only when its anti-phishing key matches the one stored on the payment.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return true|\WP_Error
	 */
	public function authorize( \WP_REST_Request $request ) {
		$token = (string) $request->get_param( 'reference' );
		$apk   = (string) $request->get_param( 'apk' );

		if ( '' === $token || '' === $apk || '' === (string) $request->get_param( 'amount' ) ) {
			return new \WP_Error( 'iftp_am_missing', 'missing parameters', array( 'status' => 400 ) );
		}

		$row = ( new TransactionRepository() )->find_by_token( $token );
		if ( null === $row ) {
			return new \WP_Error( 'iftp_am_unknown', 'unknown reference', array( 'status' => 404 ) );
		}

		// The key before anything else, so a stranger learns nothing about our payments.
		$decoded = base64_decode( $apk, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the callback API's own contract.
		if ( false === $decoded || '' === (string) $row['gateway_key'] || ! hash_equals( (string) $row['gateway_key'], $decoded ) ) {
			return new \WP_Error( 'iftp_am_key', 'invalid key', array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Handles one callback, already past authorize().
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$token      = (string) $request->get_param( 'reference' );
		$amount     = (string) $request->get_param( 'amount' );
		$request_id = (string) $request->get_param( 'request_id' );

		if ( '' === $token || '' === $amount ) {
			return $this->reply( 400, 'missing parameters' );
		}

		$repo = new TransactionRepository();
		$row  = $repo->find_by_token( $token );
		if ( null === $row ) {
			return $this->reply( 404, 'unknown reference' );
		}

		if ( Amount::format( $amount ) !== Amount::format( $row['amount'] ) ) {
			return $this->reply( 409, 'amount mismatch' );
		}

		// A Multibanco or Payshop payment also comes back with the reference it was made with,
		// and for Multibanco the entity, which must be the ones we handed out.
		if ( in_array( $row['method'], array( 'MB', 'PAYSHOP' ), true ) ) {
			$mismatch = $this->reference_mismatch( $row, $request );
			if ( '' !== $mismatch ) {
				return $this->reply( 409, $mismatch );
			}
		}

		// The transaction id, when ifthenpay sends one, must belong to this order.
		if ( '' !== $request_id && false === strpos( $request_id, '[' ) ) {
			try {
				$tx = TransactionStatus::check( $request_id );
				if ( null !== $tx && (string) $tx->order_id !== $token ) {
					return $this->reply( 409, 'transaction belongs to another order' );
				}
			} catch ( TransportException $e ) {
				// ifthenpay is unreachable, the key and amount already checked out so I carry on.
				unset( $e );
			}
			if ( '' === (string) $row['transaction_id'] ) {
				$repo->update( (int) $row['id'], array( 'transaction_id' => $request_id ) );
			}
		}

		$outcome = Settler::settle( (int) $row['id'], 'callback' );

		return Settler::SETTLED_FAILED === $outcome ? $this->reply( 500, 'could not apply the payment' ) : $this->reply( 200, $outcome );
	}

	/**
	 * Compares the entity and reference ifthenpay sends with the ones stored, digits only so
	 * spacing never matters. An empty or still-bracketed value counts as missing.
	 *
	 * @param array<string, mixed> $row     Our transaction.
	 * @param \WP_REST_Request     $request Request.
	 *
	 * @return string Empty when they match, otherwise the reason.
	 */
	private function reference_mismatch( array $row, \WP_REST_Request $request ): string {
		$digits = static function ( $value ): string {
			return (string) preg_replace( '/\D+/', '', (string) $value );
		};

		$sent_ref = $digits( $request->get_param( 'payment_reference' ) );
		if ( '' === $sent_ref ) {
			return 'missing reference';
		}
		if ( $sent_ref !== $digits( $row['reference'] ) ) {
			return 'reference mismatch';
		}

		if ( 'MB' === $row['method'] ) {
			$sent_entity = $digits( $request->get_param( 'entity' ) );
			if ( '' === $sent_entity ) {
				return 'missing entity';
			}
			if ( $sent_entity !== $digits( $row['entity'] ) ) {
				return 'entity mismatch';
			}
		}

		return '';
	}

	/**
	 * A small JSON answer.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Short text.
	 *
	 * @return \WP_REST_Response
	 */
	private function reply( int $status, string $message ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'message' => $message ), $status );
	}
}
