<?php
/**
 * The global ifthenpay method catalog.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\ApiException;

/**
 * `IsVisible` is the authority on what ifthenpay offers right now, so a method the
 * catalog hides never reaches the caller whatever the gateway record holds.
 */
class MethodCatalog {

	private const URL       = 'https://api.ifthenpay.com/gateway/methods/available';
	private const CACHE_TTL = 12 * HOUR_IN_SECONDS;
	private const CACHE_KEY = 'iftp_am_method_catalog';

	/**
	 * Per-request layer.
	 *
	 * @var array<string, array{position:int,image:string,tooltip:string,label:string}>|null
	 */
	private static ?array $cache = null;

	/**
	 * Whether get() already ran this request, so a null result is not re-fetched.
	 *
	 * @var bool
	 */
	private static bool $fetched = false;

	/**
	 * Catalog keyed by `Entity` code, hidden methods dropped, sorted by position.
	 *
	 * @return array<string, array{position:int,image:string,tooltip:string,label:string}>|null Null when the fetch failed.
	 */
	public static function get(): ?array {
		if ( self::$fetched ) {
			return self::$cache;
		}
		self::$fetched = true;

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			self::$cache = $cached;
			return $cached;
		}

		try {
			$raw = ApiClient::get( self::URL );
		} catch ( ApiException $e ) {
			return null;
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$methods = array();
		foreach ( $raw as $entry ) {
			$code = is_array( $entry ) ? ( $entry['Entity'] ?? '' ) : '';
			if ( ! is_string( $code ) || '' === $code || ! ( $entry['IsVisible'] ?? true ) ) {
				continue;
			}
			$methods[ $code ] = array(
				'position' => (int) ( $entry['Position'] ?? 0 ),
				'image'    => (string) ( $entry['SmallImageUrl'] ?? '' ),
				'tooltip'  => (string) ( $entry['DescriptionEN'] ?? '' ),
				'label'    => (string) ( $entry['Method'] ?? $code ),
			);
		}
		uasort(
			$methods,
			static function ( array $a, array $b ): int {
				return $a['position'] <=> $b['position'];
			}
		);

		set_transient( self::CACHE_KEY, $methods, self::CACHE_TTL );
		self::$cache = $methods;

		return $methods;
	}
}
