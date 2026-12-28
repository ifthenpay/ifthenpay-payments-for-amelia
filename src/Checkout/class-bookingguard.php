<?php
/**
 * Holds ifthenpay bookings as pending and records the payment attempt.
 *
 * @package Ifthenpay\Amelia\Checkout
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Checkout;

defined( 'ABSPATH' ) || exit;

use AmeliaBooking\Domain\Common\Exceptions\PaymentValidationException;
use Ifthenpay\Amelia\Api\MbWayPayment;
use Ifthenpay\Amelia\Repository\TransactionRepository;
use Ifthenpay\Amelia\Support\Accounts;
use Ifthenpay\Amelia\Support\Settings;

/**
 * A pending booking holds its slot, so the rules live here and not in the picker:
 * method on, far enough ahead, and the customer not sitting on too many unpaid holds.
 * Amelia books the appointment as on-site, I only force it to pending and keep the
 * ifthenpay side in our own table.
 */
class BookingGuard {

	public const COOKIE = 'iftp_am_token';

	/** How long I keep the slot while the customer types the MB WAY phone. The real hold starts when they send it. */
	private const PHONE_WAIT_MIN = 30;

	/** Short-lived cookie that tells the booking form why a booking was refused. */
	public const NOTICE_COOKIE = 'iftp_am_notice';

	/** One of Amelia's deferred gateways, only used while the booking is being saved. */
	private const DEFERRED_GATEWAY = 'razorpay';

	/**
	 * What the filter accepted, picked up again once Amelia has saved the booking.
	 *
	 * @var array<string, mixed>|null
	 */
	private $accepted = null;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'amelia_before_booking_added_filter', array( $this, 'check' ) );
		add_action( 'amelia_after_booking_added', array( $this, 'record' ) );
	}

	/**
	 * Validates our choice and forces the booking to pending.
	 *
	 * @param mixed $data Amelia's booking payload.
	 *
	 * @return mixed
	 *
	 * @throws PaymentValidationException When the choice is not allowed.
	 */
	public function check( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		// Amelia drops fields it does not know before this filter, so I read ours from the request itself.
		$choice = $this->requested_choice();
		if ( null === $choice ) {
			return $data;
		}
		$data['ifthenpay'] = $choice;

		$method = $choice['method'];
		$phone  = '';
		$s      = Settings::all();

		$flags = array(
			'MBWAY'   => 'mbway_enabled',
			'PBL'     => 'pbl_enabled',
			'MB'      => 'mb_enabled',
			'PAYSHOP' => 'payshop_enabled',
		);
		if ( ! Settings::is_connected() || ! isset( $flags[ $method ] ) || empty( $s[ $flags[ $method ] ] ) || ( 'PBL' !== $method && ! Accounts::has( $method ) ) ) {
			$this->notice( 'method' );
			throw new PaymentValidationException( 'ifthenpay method not available' );
		}

		$start = $this->slot_start( $data );
		if ( null === $start || $start->getTimestamp() < time() + $this->lead_minutes( $method, $s ) * MINUTE_IN_SECONDS ) {
			$this->notice( 'method' );
			throw new PaymentValidationException( 'ifthenpay method too close to the appointment' );
		}

		// The MB WAY number is asked for on the pay page, after the booking.
		if ( 'MBWAY' === $method && '' !== $choice['phone'] ) {
			$phone = MbWayPayment::normalize_phone( $choice['phone'] );
		}

		$email = isset( $data['bookings'][0]['customer']['email'] ) ? strtolower( (string) $data['bookings'][0]['customer']['email'] ) : '';
		$ip    = $this->client_ip();
		$user  = get_current_user_id();
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $s['cap_window_min'] ) * MINUTE_IN_SECONDS );

		if ( (int) $s['cap_holds'] > 0 && ( new TransactionRepository() )->count_open_holds( $email, $ip, $user, $since ) >= (int) $s['cap_holds'] ) {
			$this->notice( 'cap' );
			throw new PaymentValidationException( 'too many unpaid ifthenpay bookings' );
		}

		$this->accepted = array(
			'method' => $method,
			'phone'  => $phone,
			'start'  => $start,
			'ip'     => $ip,
			'user'   => $user,
		);

		// Pending until the money arrives, approval happens in the callback. Amelia only keeps a
		// booking pending for its own deferred gateways, so it is saved as one of those and put back
		// to on-site in record(), right after the save.
		$data['bookings'][0]['status'] = 'pending';
		$data['payment']['gateway']    = self::DEFERRED_GATEWAY;

		return $data;
	}

	/**
	 * Leaves the reason for a refusal in a cookie the booking form can read.
	 *
	 * @param string $code cap or method.
	 *
	 * @return void
	 */
	private function notice( string $code ): void {
		if ( headers_sent() ) {
			return;
		}

		// Strictly necessary: a 60 second flash message for the booking the customer just tried, no identifier.
		setcookie(
			self::NOTICE_COOKIE,
			$code,
			array(
				'expires'  => time() + 60,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Our field from the raw booking request, null when the customer did not pick ifthenpay.
	 *
	 * @return array{method:string,phone:string}|null
	 */
	private function requested_choice(): ?array {
		$raw  = file_get_contents( 'php://input' );
		$body = false !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $body ) || empty( $body['ifthenpay'] ) || ! is_array( $body['ifthenpay'] ) ) {
			return null;
		}

		return array(
			'method' => isset( $body['ifthenpay']['method'] ) ? sanitize_text_field( (string) $body['ifthenpay']['method'] ) : '',
			'phone'  => isset( $body['ifthenpay']['phone'] ) ? sanitize_text_field( (string) $body['ifthenpay']['phone'] ) : '',
		);
	}

	/**
	 * Stores the attempt once Amelia has the booking, and leaves the token in a cookie for the pay page.
	 *
	 * @param mixed $result Amelia's booking result data.
	 *
	 * @return void
	 */
	public function record( $result ): void {
		if ( null === $this->accepted || ! is_array( $result ) || empty( $result['booking']['id'] ) ) {
			return;
		}

		$a        = $this->accepted;
		$s        = Settings::all();
		$booking  = $result['booking'];
		$customer = isset( $booking['customer'] ) && is_array( $booking['customer'] ) ? $booking['customer'] : array();
		$persons  = max( 1, (int) ( $booking['persons'] ?? 1 ) );
		$amount   = (float) ( $result['payment']['amount'] ?? 0 );
		if ( $amount <= 0 ) {
			$amount = (float) ( $booking['price'] ?? 0 ) * $persons;
		}
		$now = time();

		if ( 'MBWAY' === $a['method'] ) {
			// The mbway_hold_min countdown only starts in PaymentStarter, once the phone is sent.
			$expires = $now + self::PHONE_WAIT_MIN * MINUTE_IN_SECONDS;
		} elseif ( 'PBL' === $a['method'] ) {
			$expires = $now + max( 1, (int) $s['pbl_hold_hours'] ) * HOUR_IN_SECONDS;
		} else {
			$days    = 'PAYSHOP' === $a['method'] ? (int) $s['payshop_expiry_days'] : (int) $s['mb_expiry_days'];
			$expires = min( $now + max( 1, $days ) * DAY_IN_SECONDS, $a['start']->getTimestamp() );
		}

		$repo       = new TransactionRepository();
		$order_ref  = '';
		$id         = 0;
		$payment_id = (int) ( $result['paymentId'] ?? 0 );
		for ( $try = 0; $try < 5 && 0 === $id; $try++ ) {
			// Amelia's payment id, so both sides show the same number. A random one of 15 digits at most
			// (ifthenpay's order id limit) only if that id is missing or already taken.
			$order_ref = 0 === $try && $payment_id > 0 ? (string) $payment_id : (string) wp_rand( 100000000000000, 999999999999999 );
			$id        = $repo->insert(
				array(
					'token'                 => $order_ref,
					'amelia_booking_id'     => (int) $booking['id'],
					'amelia_appointment_id' => (int) ( $result['appointment']['id'] ?? 0 ),
					'amelia_payment_id'     => $payment_id,
					'customer_name'         => trim( ( $customer['firstName'] ?? '' ) . ' ' . ( $customer['lastName'] ?? '' ) ),
					'customer_email'        => strtolower( (string) ( $customer['email'] ?? '' ) ),
					'customer_phone'        => $a['phone'],
					'user_id'               => (int) $a['user'],
					'ip'                    => $a['ip'],
					'slot_start'            => gmdate( 'Y-m-d H:i:s', $a['start']->getTimestamp() ),
					'kind'                  => in_array( $a['method'], array( 'MB', 'PAYSHOP' ), true ) ? TransactionRepository::KIND_DEFERRED : TransactionRepository::KIND_REALTIME,
					'method'                => $a['method'],
					'amount'                => $amount,
					'gateway_key'           => (string) $s['gateway_key'],
					'expires_at'            => gmdate( 'Y-m-d H:i:s', $expires ),
				)
			);
		}

		if ( 0 === $id ) {
			return;
		}

		$this->restore_payment( $payment_id, (string) $a['method'], $order_ref );

		if ( ! headers_sent() ) {
			// Strictly necessary: carries the booking's payment token to the pay page, HttpOnly and not shared.
			setcookie(
				self::COOKIE,
				$order_ref,
				array(
					'expires'  => $now + DAY_IN_SECONDS,
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * Turns the payment Amelia saved as deferred back into an on-site one titled ifthenpay.
	 *
	 * @param int    $payment_id Amelia payment id.
	 * @param string $method     Method key.
	 * @param string $token      Our token, the id ifthenpay knows the payment by.
	 *
	 * @return void
	 */
	private function restore_payment( int $payment_id, string $method, string $token ): void {
		global $wpdb;

		if ( $payment_id <= 0 ) {
			return;
		}

		$titles = array(
			'MBWAY'   => 'ifthenpay | MB WAY',
			'PBL'     => 'ifthenpay | Pay by Link',
			'MB'      => 'ifthenpay | Multibanco',
			'PAYSHOP' => 'ifthenpay | Payshop',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Amelia has no API to rename a payment's gateway, this is its own table and a single row.
		$wpdb->update(
			$wpdb->prefix . 'amelia_payments',
			array(
				'gateway'       => 'onSite',
				'gatewayTitle'  => $titles[ $method ] ?? 'ifthenpay',
				// The id ifthenpay shows, so a booking can be matched to its payment there.
				'transactionId' => $token,
			),
			array( 'id' => $payment_id )
		);
	}

	/**
	 * Minutes the appointment must be away for a method to be offered.
	 *
	 * @param string               $method Method key.
	 * @param array<string, mixed> $s      Settings.
	 *
	 * @return int
	 */
	private function lead_minutes( string $method, array $s ): int {
		if ( 'MB' === $method ) {
			return (int) $s['mb_lead_days'] * 1440;
		}
		if ( 'PAYSHOP' === $method ) {
			return (int) $s['payshop_lead_days'] * 1440;
		}

		return 'PBL' === $method ? (int) $s['pbl_lead_days'] * 1440 : 0;
	}

	/**
	 * The appointment start, read in the site's timezone as Amelia sends it.
	 *
	 * @param array<string, mixed> $data Amelia's booking payload.
	 *
	 * @return \DateTimeImmutable|null
	 */
	private function slot_start( array $data ): ?\DateTimeImmutable {
		$raw = isset( $data['bookingStart'] ) ? (string) $data['bookingStart'] : '';
		if ( '' === $raw ) {
			return null;
		}

		try {
			return new \DateTimeImmutable( $raw, wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * The visitor's address.
	 *
	 * @return string
	 */
	private function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
