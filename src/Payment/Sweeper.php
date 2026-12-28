<?php
/**
 * Releases the slots of bookings that were never paid.
 *
 * @package Ifthenpay\Amelia\Payment
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Payment;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Repository\TransactionRepository;

/**
 * Every five minutes, because an MB WAY hold is only five. The pay screen also releases
 * its own booking as soon as it sees the time is up, this is the safety net.
 */
class Sweeper {

	public const HOOK     = 'iftp_am_sweep';
	public const SCHEDULE = 'iftp_am_five_minutes';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- five minutes is the point, see the class comment.
		add_action( self::HOOK, array( $this, 'run' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Adds the five-minute schedule.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function add_schedule( array $schedules ): array {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes', 'ifthenpay-payments-for-amelia' ),
		);

		return $schedules;
	}

	/**
	 * Releases what has expired.
	 *
	 * @return void
	 */
	public function run(): void {
		foreach ( ( new TransactionRepository() )->find_expired_pending( 50 ) as $row ) {
			Settler::release_if_expired( (int) $row['id'] );
		}
	}
}
