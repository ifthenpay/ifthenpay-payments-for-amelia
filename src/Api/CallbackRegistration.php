<?php
/**
 * Callback URL registration.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\ApiException;

/**
 * One registration per gateway key covers every method on it. ifthenpay keeps a single
 * callback URL per key, so another plugin on the same key (Forminator, while I borrow its
 * type) overwrites ours, and the status below lets the settings page say so.
 */
class CallbackRegistration {

	private const URL           = 'https://api.ifthenpay.com/endpoint/callback/activation/';
	private const MAX_URL_LEN   = 300;
	private const STATUS_OPTION = 'iftp_am_callback_status';

	/**
	 * Registers the callback for a gateway key. Never throws, the outcome is stored for
	 * get_status() so a failure can't block the settings save it runs after.
	 *
	 * @param string $gateway_key Gateway key.
	 *
	 * @return bool
	 */
	public static function register( string $gateway_key ): bool {
		$callback_url = self::build_callback_url();

		if ( strlen( $callback_url ) > self::MAX_URL_LEN ) {
			self::store_status( $gateway_key, false, __( 'The callback URL is over 300 characters, usually a long domain on a subdirectory install.', 'ifthenpay-payments-for-amelia' ), $callback_url );
			return false;
		}

		try {
			$response = ApiClient::post(
				self::URL . '?cms=' . IFTP_AM_CALLBACK_CMS,
				array(
					'apKey' => base64_encode( $gateway_key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the callback API's own contract, not obfuscation.
					'chave' => $gateway_key,
					'urlCb' => $callback_url,
				),
				ApiClient::TIMEOUT_GENERAL,
				false
			);
		} catch ( ApiException $e ) {
			self::store_status( $gateway_key, false, $e->getMessage(), $callback_url );
			return false;
		}

		// A bare JSON string literal, quotes included, but plain `OK` is accepted too.
		$ok = is_string( $response ) && in_array( trim( $response ), array( 'OK', '"OK"' ), true );
		self::store_status( $gateway_key, $ok, $ok ? '' : __( 'ifthenpay did not accept this callback URL.', 'ifthenpay-payments-for-amelia' ), $callback_url );

		return $ok;
	}

	/**
	 * Last registration outcome for a key, or null if never tried. `callback_url` is what
	 * that attempt really sent, which may differ from what the site would send today.
	 *
	 * @param string $gateway_key Gateway key.
	 *
	 * @return array{success:bool,message:string,registered_at:int,callback_url:string}|null
	 */
	public static function get_status( string $gateway_key ): ?array {
		$statuses = get_option( self::STATUS_OPTION, array() );

		return is_array( $statuses ) ? ( $statuses[ $gateway_key ] ?? null ) : null;
	}

	/**
	 * The callback URL. Built by hand, add_query_arg() would encode the literal `[...]`
	 * tokens ifthenpay substitutes itself.
	 *
	 * @return string
	 */
	public static function build_callback_url(): string {
		$base = rest_url( 'ifthenpay-amelia/v1/callback' );

		return $base . ( false === strpos( $base, '?' ) ? '?' : '&' )
			. 'amount=[AMOUNT]&reference=[ORDER_ID]&apk=[ANTI_PHISHING_KEY]&method=[PAYMENT_METHOD]&request_id=[REQUEST_ID]&entity=[ENTITY]&payment_reference=[REFERENCE]';
	}

	/**
	 * Stores one outcome, replacing the previous one for the key.
	 *
	 * @param string $gateway_key  Gateway key.
	 * @param bool   $success      Accepted or not.
	 * @param string $message      Reason on failure.
	 * @param string $callback_url URL that was sent.
	 *
	 * @return void
	 */
	private static function store_status( string $gateway_key, bool $success, string $message, string $callback_url ): void {
		$statuses = get_option( self::STATUS_OPTION, array() );
		$statuses = is_array( $statuses ) ? $statuses : array();

		$statuses[ $gateway_key ] = array(
			'success'       => $success,
			'message'       => $message,
			'registered_at' => time(),
			'callback_url'  => $callback_url,
		);
		update_option( self::STATUS_OPTION, $statuses );
	}
}
