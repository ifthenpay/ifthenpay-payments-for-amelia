<?php
/**
 * Gateway keys and per-method accounts for a Backoffice Key.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Exception\ApiException;

/**
 * Cached for a minute, enough to bridge the checkout render and the submit that follows
 * it. invalidate() clears it on save so the settings page never waits the TTL out.
 */
class GatewayDataset {

	private const URL       = 'https://api.ifthenpay.com/gateway/get';
	private const CACHE_TTL = MINUTE_IN_SECONDS;

	/** The one catalog code that differs from its gateway-record field name. */
	private const CATALOG_TO_FIELD = array(
		'MB' => 'Multibanco',
	);

	/**
	 * Per-request layer, keyed by Backoffice Key.
	 *
	 * @var array<string, array<string, array<mixed>>|null>
	 */
	private static array $cache = array();

	/**
	 * The dataset for a Backoffice Key.
	 *
	 * @param string $backoffice_key Backoffice Key.
	 *
	 * @return array<string, array<mixed>>|null Shape is `gatewaykeys` (key => alias) and `accounts` (key => method => bare key). Null when the fetch failed, which is not the same as "no gateway keys yet".
	 */
	public static function get( string $backoffice_key ): ?array {
		if ( array_key_exists( $backoffice_key, self::$cache ) ) {
			return self::$cache[ $backoffice_key ];
		}

		$cached = get_transient( self::transient_key( $backoffice_key ) );
		if ( is_array( $cached ) ) {
			self::$cache[ $backoffice_key ] = $cached;
			return $cached;
		}

		$dataset                        = self::fetch( $backoffice_key );
		self::$cache[ $backoffice_key ] = $dataset;

		// A failure is never cached, an outage heals on the next call.
		if ( null !== $dataset ) {
			set_transient( self::transient_key( $backoffice_key ), $dataset, self::CACHE_TTL );
		}

		return $dataset;
	}

	/**
	 * Drops both cache layers.
	 *
	 * @param string $backoffice_key Backoffice Key.
	 *
	 * @return void
	 */
	public static function invalidate( string $backoffice_key ): void {
		unset( self::$cache[ $backoffice_key ] );
		delete_transient( self::transient_key( $backoffice_key ) );
	}

	/**
	 * Transient name for a key.
	 *
	 * @param string $backoffice_key Backoffice Key.
	 *
	 * @return string
	 */
	private static function transient_key( string $backoffice_key ): string {
		return 'iftp_am_gateway_dataset_' . md5( $backoffice_key );
	}

	/**
	 * Fetches and formats, uncached.
	 *
	 * @param string $backoffice_key Backoffice Key.
	 *
	 * @return array{gatewaykeys:array<string,string>,accounts:array<string,array<string,string>>}|null
	 */
	private static function fetch( string $backoffice_key ): ?array {
		$catalog = MethodCatalog::get();
		if ( null === $catalog ) {
			return null;
		}

		$url = add_query_arg(
			array(
				'boKey' => rawurlencode( $backoffice_key ),
				'Type'  => IFTP_AM_GATEWAY_TYPE,
			),
			self::URL
		);

		try {
			$raw = ApiClient::get( $url );
		} catch ( ApiException $e ) {
			return null;
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$gatewaykeys = array();
		$accounts    = array();
		foreach ( $raw as $record ) {
			$gateway_key = is_array( $record ) ? ( $record['GatewayKey'] ?? '' ) : '';
			if ( ! is_string( $gateway_key ) || '' === $gateway_key ) {
				continue;
			}

			$gatewaykeys[ $gateway_key ] = is_string( $record['Alias'] ?? null ) ? $record['Alias'] : $gateway_key;

			$found = self::extract_accounts( $record, $catalog );
			if ( array() !== $found ) {
				$accounts[ $gateway_key ] = $found;
			}
		}

		return array(
			'gatewaykeys' => $gatewaykeys,
			'accounts'    => $accounts,
		);
	}

	/**
	 * Bare account key per catalog-visible method. The record carries a "METHOD | " display
	 * prefix that must go: Multibanco rejects the prefixed key outright and Pay by Link
	 * accepts it but then can't pick any method but the default. A static Multibanco key
	 * (`entity|subentity`) has no prefix and passes through.
	 *
	 * @param array<string, mixed>                                                        $record  One gateway record.
	 * @param array<string, array{position:int,image:string,tooltip:string,label:string}> $catalog Visible methods.
	 *
	 * @return array<string, string> Method code => bare key.
	 */
	private static function extract_accounts( array $record, array $catalog ): array {
		$accounts = array();

		foreach ( array_keys( $catalog ) as $code ) {
			$raw = $record[ self::CATALOG_TO_FIELD[ $code ] ?? $code ] ?? '';
			$key = is_string( $raw ) ? trim( $raw ) : '';

			$prefix = $code . ' | ';
			if ( 0 === strpos( $key, $prefix ) ) {
				$key = substr( $key, strlen( $prefix ) );
			}

			if ( '' !== $key ) {
				$accounts[ $code ] = $key;
			}
		}

		return $accounts;
	}
}
