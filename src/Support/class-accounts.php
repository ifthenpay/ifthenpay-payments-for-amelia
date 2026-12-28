<?php
/**
 * What the connected Gateway Key can actually do.
 *
 * @package Ifthenpay\Amelia\Support
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Support;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\GatewayDataset;

/**
 * A method switched on in the settings is only offered when the key has an account
 * for it. When ifthenpay cannot be reached I fail open, the payment call reports it.
 */
class Accounts {

	/**
	 * Whether the Gateway Key has an account for a method code.
	 *
	 * @param string $code Catalog code such as MB, MBWAY or PAYSHOP.
	 *
	 * @return bool
	 */
	public static function has( string $code ): bool {
		$dataset = GatewayDataset::get( (string) Settings::get( 'backoffice_key' ) );
		if ( null === $dataset ) {
			return true;
		}

		return isset( $dataset['accounts'][ (string) Settings::get( 'gateway_key' ) ][ $code ] );
	}
}
