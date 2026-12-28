<?php
/**
 * Plugin settings.
 *
 * @package Ifthenpay\Amelia\Support
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Everything lives in one option so a save is one write. Reads always merge over the
 * defaults, so a new setting never needs a migration.
 */
class Settings {

	public const OPTION = 'iftp_am_settings';

	/** Methods that have their own flow and never go through Pay by Link. */
	public const NON_PBL = array( 'MB', 'MBWAY', 'PAYSHOP' );

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'backoffice_key'      => '',
			'gateway_key'         => '',
			'mb_enabled'          => 1,
			'mb_lead_days'        => 3,
			'mb_expiry_days'      => 3,
			'payshop_enabled'     => 1,
			'payshop_lead_days'   => 3,
			'payshop_expiry_days' => 3,
			'mbway_enabled'       => 1,
			'mbway_hold_min'      => 5,
			'pbl_enabled'         => 1,
			'pbl_lead_days'       => 1,
			'pbl_hold_hours'      => 24,
			'pbl_methods'         => array(),
			'cap_holds'           => 2,
			'cap_window_min'      => 60,
			'messages'            => array(),
			'is_default'          => 0,
			'sandbox'             => 0,
			'debug'               => 0,
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 *
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Merges values into the stored settings. Unknown keys are dropped.
	 *
	 * @param array<string, mixed> $values New values.
	 *
	 * @return void
	 */
	public static function update( array $values ): void {
		$values = array_intersect_key( $values, self::defaults() );

		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	/**
	 * Whether a key is connected.
	 *
	 * @return bool
	 */
	public static function is_connected(): bool {
		return '' !== self::get( 'backoffice_key' ) && '' !== self::get( 'gateway_key' );
	}
}
