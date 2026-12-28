<?php
/**
 * The one place a payment becomes paid, or a hold is released.
 *
 * @package Ifthenpay\Amelia\Payment
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Payment;

defined( 'ABSPATH' ) || exit;

use AmeliaBooking\Application\Commands\CommandResult;
use AmeliaBooking\Infrastructure\WP\EventListeners\Booking\Appointment\BookingStatusUpdatedEventHandler;
use Ifthenpay\Amelia\Repository\TransactionRepository;

/**
 * The callback, the sweep and the customer's polling all end up here, each under a lock
 * and each re-reading the row first, so two of them never act on the same payment.
 */
class Settler {

	public const SETTLED_PAID    = 'paid';
	public const SETTLED_LATE    = 'paid_late';
	public const SETTLED_ALREADY = 'already';
	public const SETTLED_FAILED  = 'failed';

	/**
	 * Marks a payment received and approves the booking.
	 *
	 * @param int    $id    Transaction id.
	 * @param string $by    What reported it: callback, poll or manual.
	 *
	 * @return string One of the SETTLED_* values.
	 */
	public static function settle( int $id, string $by ): string {
		return self::locked(
			$id,
			static function ( TransactionRepository $repo ) use ( $id, $by ): string {
				$row = $repo->find( $id );
				if ( null === $row ) {
					return self::SETTLED_FAILED;
				}
				if ( TransactionRepository::STATUS_PAID === $row['status'] ) {
					return self::SETTLED_ALREADY;
				}

				$released = TransactionRepository::STATUS_CANCELLED === $row['status'];
				$approved = self::set_booking_status( (int) $row['amelia_booking_id'], 'approved' );

				// Amelia keeps the money side as its own row, so it is told too.
				self::mark_amelia_payment_paid( (int) $row['amelia_payment_id'], (float) $row['amount'] );

				$now = current_time( 'mysql', true );
				$repo->update(
					$id,
					array(
						'status'      => TransactionRepository::STATUS_PAID,
						'reason'      => ( $released && ! $approved ) ? 'paid_late' : '',
						'settled_at'  => $now,
						'settled_by'  => $by,
						'resolved_at' => $now,
					)
				);

				if ( $released && ! $approved ) {
					// The slot was given away before the money arrived, someone has to sort it out.
					$sent = wp_mail(
						get_option( 'admin_email' ),
						__( 'ifthenpay payment arrived after the slot was released', 'ifthenpay-payments-for-amelia' ),
						sprintf(
							/* translators: 1: customer name, 2: customer email, 3: amount. */
							__( '%1$s (%2$s) paid %3$s for an appointment whose slot was already released and is no longer free. Please contact the customer or refund the payment.', 'ifthenpay-payments-for-amelia' ),
							$row['customer_name'],
							$row['customer_email'],
							$row['amount']
						)
					);
					if ( ! $sent ) {
						// The row stays marked paid_late, so the entries screen still shows it; this lets a site log or retry.
						do_action( 'iftp_am_late_payment_mail_failed', $id );
					}

					return self::SETTLED_LATE;
				}

				return $approved ? self::SETTLED_PAID : self::SETTLED_FAILED;
			}
		);
	}

	/**
	 * Gives the slot back when the hold has run out unpaid.
	 *
	 * @param int $id Transaction id.
	 *
	 * @return bool Whether this call released it.
	 */
	public static function release_if_expired( int $id ): bool {
		return 'released' === self::locked(
			$id,
			static function ( TransactionRepository $repo ) use ( $id ): string {
				$row = $repo->find( $id );
				if ( null === $row || TransactionRepository::STATUS_PENDING !== $row['status'] || empty( $row['expires_at'] ) || strtotime( $row['expires_at'] . ' UTC' ) >= time() ) {
					return 'kept';
				}

				self::set_booking_status( (int) $row['amelia_booking_id'], 'canceled', false );

				$now = current_time( 'mysql', true );
				$repo->update(
					$id,
					array(
						'status'      => TransactionRepository::STATUS_CANCELLED,
						'reason'      => 'expired',
						'resolved_at' => $now,
					)
				);

				return 'released';
			}
		);
	}

	/**
	 * Gives the slot back now, whether or not the hold has run out. The admin's manual Cancel.
	 *
	 * @param int    $id     Transaction id.
	 * @param string $reason Short reason stored on the row.
	 *
	 * @return bool Whether this call cancelled it.
	 */
	public static function cancel( int $id, string $reason ): bool {
		return 'released' === self::locked(
			$id,
			static function ( TransactionRepository $repo ) use ( $id, $reason ): string {
				$row = $repo->find( $id );
				if ( null === $row || TransactionRepository::STATUS_PENDING !== $row['status'] ) {
					return 'kept';
				}

				self::set_booking_status( (int) $row['amelia_booking_id'], 'canceled', false );
				$repo->update(
					$id,
					array(
						'status'      => TransactionRepository::STATUS_CANCELLED,
						'reason'      => $reason,
						'resolved_at' => current_time( 'mysql', true ),
					)
				);

				return 'released';
			}
		);
	}

	/**
	 * Runs a step while holding a per-payment lock.
	 *
	 * @param int      $id   Transaction id.
	 * @param callable $step Receives the repository, returns a string.
	 *
	 * @return string
	 */
	private static function locked( int $id, callable $step ): string {
		global $wpdb;

		$name = 'iftp_am_tx_' . $id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock, there is no API for it.
		$got = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 8)', $name ) );
		if ( 1 !== $got ) {
			return self::SETTLED_FAILED;
		}

		try {
			return $step( new TransactionRepository() );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- releases the lock taken above.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * Changes an Amelia booking's status the way its own admin screen does.
	 *
	 * @param int    $booking_id Amelia customer booking id.
	 * @param string $status     approved or canceled.
	 * @param bool   $notify     Whether to run Amelia's status-change notifications.
	 *
	 * @return bool False when Amelia refused, for example the slot is gone.
	 */
	private static function set_booking_status( int $booking_id, string $status, bool $notify = true ): bool {
		if ( $booking_id <= 0 || ! defined( 'AMELIA_PATH' ) ) {
			return false;
		}

		try {
			$container = require AMELIA_PATH . '/src/Infrastructure/ContainerConfig/container.php';
			$booking   = $container->get( 'domain.booking.customerBooking.repository' )->getById( $booking_id );
			if ( ! $booking ) {
				return false;
			}
			if ( $booking->getStatus()->getValue() === $status ) {
				return true;
			}

			$service = $container->get( 'application.reservation.service' )->get( 'appointment' );

			do_action( 'amelia_before_booking_' . $status, $booking->toArray() );
			$data = $service->updateStatus( $booking, $status, false );

			if ( $notify ) {
				$result = new CommandResult();
				$result->setResult( CommandResult::RESULT_SUCCESS );
				$result->setData(
					array_merge(
						$data,
						array(
							'type'   => 'appointment',
							'status' => $status,
						)
					)
				);
				BookingStatusUpdatedEventHandler::handle( $result, $container );
			}

			do_action( 'amelia_after_booking_' . $status, $data );

			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Flags Amelia's own payment row as paid.
	 *
	 * @param int   $payment_id Amelia payment id.
	 * @param float $amount     Amount received.
	 *
	 * @return void
	 */
	private static function mark_amelia_payment_paid( int $payment_id, float $amount ): void {
		global $wpdb;

		if ( $payment_id <= 0 ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Amelia has no public call to settle a payment, this is its own table and one row.
		$wpdb->update(
			$wpdb->prefix . 'amelia_payments',
			array(
				'status' => 'paid',
				'amount' => $amount,
			),
			array( 'id' => $payment_id )
		);
	}
}
