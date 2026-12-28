<?php
/**
 * Read-only view of the Amelia settings this plugin depends on.
 *
 * @package Ifthenpay\Amelia\Amelia
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Amelia;

defined( 'ABSPATH' ) || exit;

/**
 * Amelia keeps its settings as one JSON option. I only read it, never write it.
 */
class AmeliaSettings {

	/**
	 * Decoded `amelia_settings`.
	 *
	 * @return array<string, mixed>
	 */
	private static function all(): array {
		$raw = get_option( 'amelia_settings', '' );
		$all = is_string( $raw ) ? json_decode( $raw, true ) : $raw;

		return is_array( $all ) ? $all : array();
	}

	/**
	 * Amelia's "allow booking if pending": when on together with a pending default status,
	 * pending bookings stop blocking their slot, which breaks an unpaid hold.
	 *
	 * @return bool
	 */
	public static function allow_booking_if_pending(): bool {
		return ! empty( self::all()['appointments']['allowBookingIfPending'] );
	}

	/**
	 * The status Amelia gives a new booking, `approved` by default.
	 *
	 * @return string
	 */
	public static function default_status(): string {
		return (string) ( self::all()['general']['defaultAppointmentStatus'] ?? 'approved' );
	}

	/**
	 * Whether pending bookings are treated as free slots, the one combination that lets
	 * two customers book the same slot while the first one has not paid.
	 *
	 * @return bool
	 */
	public static function pending_frees_slot(): bool {
		return self::allow_booking_if_pending() && 'pending' === self::default_status();
	}
}
