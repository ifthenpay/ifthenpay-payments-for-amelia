<?php
/**
 * Backoffice Key checks.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\ApiException;

/**
 * Two checks kept apart: nobody should wait on the network for an obviously malformed
 * key, and the two failures mean different things to the caller.
 */
class KeyValidator {

	private const PATTERN = '/^\d{4}(?:-\d{4}){3}$/';

	/** A known key answers 200 with a JSON array, empty or not. An unknown one answers 403. */
	private const URL = 'https://www.ifthenpay.com/IfmbWS/ifmbws.asmx/getEntidadeSubentidadeJsonV2';

	/**
	 * Local format check, `1234-5678-9012-3456`.
	 *
	 * @param string $key Backoffice Key.
	 *
	 * @return bool
	 */
	public static function has_valid_format( string $key ): bool {
		return 1 === preg_match( self::PATTERN, $key );
	}

	/**
	 * Asks ifthenpay whether it knows the key. Returning at all means it does.
	 *
	 * @param string $key Backoffice Key.
	 *
	 * @return void
	 * @throws ApiException A CredentialException when unknown, a TransportException when the answer says nothing about the key.
	 */
	public static function verify_remote( string $key ): void {
		ApiClient::get( self::URL . '?chavebackoffice=' . rawurlencode( $key ), ApiClient::TIMEOUT_SHORT );
	}
}
