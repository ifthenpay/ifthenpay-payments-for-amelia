<?php
/**
 * Amount formatting shared by every call and the callback compare.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

/**
 * The two-decimal string ifthenpay expects, so the amount we send and the amount we
 * compare against in the callback come from one formula.
 */
class Amount {

	/**
	 * Formats an amount.
	 *
	 * @param float|int|string $raw Value.
	 *
	 * @return string
	 */
	public static function format( $raw ): string {
		return number_format( (float) $raw, 2, '.', '' );
	}
}
