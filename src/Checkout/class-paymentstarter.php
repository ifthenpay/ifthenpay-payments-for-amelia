<?php
/**
 * Starts and reports the ifthenpay payment for the booking just made.
 *
 * @package Ifthenpay\Amelia\Checkout
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Checkout;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Api\Amount;
use Ifthenpay\Amelia\Api\Exception\TransportException;
use Ifthenpay\Amelia\Api\GatewayDataset;
use Ifthenpay\Amelia\Api\MbWayPayment;
use Ifthenpay\Amelia\Api\MultibancoReference;
use Ifthenpay\Amelia\Api\PayByLink;
use Ifthenpay\Amelia\Api\PayshopReference;
use Ifthenpay\Amelia\Payment\Settler;
use Ifthenpay\Amelia\Repository\TransactionRepository;
use Ifthenpay\Amelia\Support\Settings;

/**
 * The booking form talks to this after the booking is saved. The customer is found by
 * the token cookie the booking guard set, so there is nothing to guess in a request.
 */
class PaymentStarter {

	public const NONCE = 'iftp_am_pay';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array( 'start', 'status' ) as $action ) {
			add_action( 'wp_ajax_iftp_am_pay_' . $action, array( $this, $action ) );
			add_action( 'wp_ajax_nopriv_iftp_am_pay_' . $action, array( $this, $action ) );
		}
	}

	/**
	 * Creates the payment at ifthenpay, once. A second call returns what the first made.
	 *
	 * @return void
	 */
	public function start(): void {
		check_ajax_referer( self::NONCE, 'nonce' );

		$repo = new TransactionRepository();
		$row  = $this->current_row( $repo );
		if ( null === $row ) {
			wp_send_json_error( array( 'message' => __( 'We could not find your booking.', 'ifthenpay-payments-for-amelia' ) ), 404 );
		}
		if ( 'PENDING' !== $row['status'] || $this->is_expired( $row ) ) {
			wp_send_json_error( array( 'message' => __( 'This booking is no longer held. Please book again.', 'ifthenpay-payments-for-amelia' ) ), 410 );
		}
		if ( '' !== $row['reference'] || '' !== (string) $row['request_id'] || '' !== $row['pay_url'] ) {
			wp_send_json_success( $this->view( $row ) );
		}

		try {
			$this->create_payment( $repo, $row );
		} catch ( TransportException $e ) {
			wp_send_json_error( array( 'message' => $this->friendly( $row, $e ) ), 502 );
		}

		$fresh = $repo->find( (int) $row['id'] );
		wp_send_json_success( $this->view( null === $fresh ? $row : $fresh ) );
	}

	/**
	 * Reports where the payment stands.
	 *
	 * @return void
	 */
	public function status(): void {
		check_ajax_referer( self::NONCE, 'nonce' );

		$row = $this->current_row( new TransactionRepository() );
		if ( null === $row ) {
			wp_send_json_error( array( 'message' => __( 'We could not find your booking.', 'ifthenpay-payments-for-amelia' ) ), 404 );
		}

		if ( 'MBWAY' === $row['method'] && 'PENDING' === $row['status'] && '' !== (string) $row['request_id'] ) {
			$row = $this->ask_mbway( $row );
		}

		wp_send_json_success( $this->view( $row ) );
	}

	/**
	 * Asks ifthenpay where the MB WAY request stands, so a refusal on the phone shows up
	 * here without waiting for the hold to run out. The callback stays the real
	 * confirmation. At most one question every few seconds per payment.
	 *
	 * @param array<string, mixed> $row Pending MB WAY row.
	 *
	 * @return array<string, mixed> The row, refreshed when something changed.
	 */
	private function ask_mbway( array $row ): array {
		$id  = (int) $row['id'];
		$gap = 'iftp_am_mbs_' . $id;
		if ( false !== get_transient( $gap ) ) {
			return $row;
		}
		set_transient( $gap, 1, 5 );

		$s       = Settings::all();
		$dataset = GatewayDataset::get( (string) $s['backoffice_key'] );
		$key     = null === $dataset ? '' : (string) ( $dataset['accounts'][ (string) $s['gateway_key'] ]['MBWAY'] ?? '' );
		if ( '' === $key ) {
			return $row;
		}

		try {
			$body = MbWayPayment::status( $key, (string) $row['request_id'] );
		} catch ( TransportException $e ) {
			return $row;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$seen = md5( (string) wp_json_encode( $body ) );
			if ( get_transient( $gap . '_log' ) !== $seen ) {
				set_transient( $gap . '_log', $seen, HOUR_IN_SECONDS );
				error_log( 'ifthenpay-amelia MB WAY status: ' . wp_json_encode( $body ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug only, shows the real field names.
			}
		}

		if ( MbWayPayment::is_paid( $body ) ) {
			Settler::settle( $id, 'poll' );
		} elseif ( MbWayPayment::is_declined( $body ) ) {
			Settler::cancel( $id, 'declined' );
		} else {
			return $row;
		}

		$fresh = ( new TransactionRepository() )->find( $id );
		return null === $fresh ? $row : $fresh;
	}

	/**
	 * Calls ifthenpay for the row's method and stores the result.
	 *
	 * @param TransactionRepository $repo Repository.
	 * @param array<string, mixed>  $row  Transaction row.
	 *
	 * @return void
	 *
	 * @throws TransportException When ifthenpay refuses or cannot be reached.
	 */
	private function create_payment( TransactionRepository $repo, array $row ): void {
		$s       = Settings::all();
		$gateway = (string) $s['gateway_key'];
		$dataset = GatewayDataset::get( (string) $s['backoffice_key'] );
		$keys    = null === $dataset ? array() : ( $dataset['accounts'][ $gateway ] ?? array() );
		$amount  = Amount::format( $row['amount'] );
		$token   = (string) $row['token'];
		$id      = (int) $row['id'];

		switch ( $row['method'] ) {
			case 'MBWAY':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in start().
				$phone = MbWayPayment::normalize_phone( isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '' );
				if ( '' === $phone ) {
					wp_send_json_error( array( 'message' => __( 'Enter a valid Portuguese mobile number.', 'ifthenpay-payments-for-amelia' ) ), 422 );
				}
				$sent = MbWayPayment::create( (string) ( $keys['MBWAY'] ?? '' ), $token, $amount, $phone, $this->description(), (string) $row['customer_email'] );
				$repo->update(
					$id,
					array(
						'request_id' => $sent->request_id,
						'expires_at' => gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $s['mbway_hold_min'] ) * MINUTE_IN_SECONDS ),
					)
				);
				$repo->update( $id, array( 'method_data' => wp_json_encode( array( 'phone_tail' => substr( $phone, -3 ) ) ) ) );
				break;

			case 'MB':
				$days = max( 1, (int) $s['mb_expiry_days'] );
				$ref  = MultibancoReference::create( (string) ( $keys['MB'] ?? '' ), $token, $amount, $days, (bool) $s['sandbox'] );
				$repo->update(
					$id,
					array(
						'entity'     => $ref->entity,
						'reference'  => $ref->reference,
						'request_id' => '' !== $ref->request_id ? $ref->request_id : null,
					)
				);
				break;

			case 'PAYSHOP':
				$until = gmdate( 'Ymd', (int) strtotime( (string) $row['expires_at'] . ' UTC' ) );
				$ref   = PayshopReference::create( (string) ( $keys['PAYSHOP'] ?? '' ), $token, $amount, $until );
				$repo->update(
					$id,
					array(
						'reference'  => $ref->reference,
						'request_id' => '' !== $ref->request_id ? $ref->request_id : null,
					)
				);
				break;

			default:
				$link = PayByLink::create( $gateway, $this->link_payload( $row, $s, $keys, $amount ) );
				$repo->update(
					$id,
					array(
						'pin_code' => $link->pin_code,
						'pay_url'  => $link->redirect_url,
					)
				);
		}
	}

	/**
	 * The Pay by Link request body.
	 *
	 * @param array<string, mixed>  $row    Transaction row.
	 * @param array<string, mixed>  $s      Settings.
	 * @param array<string, string> $keys   Bare account keys by method code.
	 * @param string                $amount Formatted amount.
	 *
	 * @return array<string, mixed>
	 */
	private function link_payload( array $row, array $s, array $keys, string $amount ): array {
		$picked   = is_array( $s['pbl_methods'] ) ? $s['pbl_methods'] : array();
		$accounts = array();
		foreach ( $picked as $code ) {
			if ( isset( $keys[ $code ] ) ) {
				$accounts[] = $code . '|' . $keys[ $code ];
			}
		}

		// Visa / Mastercard is always the preselected one, ifthenpay wants its position number (4).
		$selected = in_array( 'CCARD', $picked, true ) && isset( $keys['CCARD'] ) ? '4' : '';

		$done = add_query_arg( PayPage::QUERY_VAR, 'done', home_url( '/' ) );

		$payload = array(
			'id'          => (string) $row['token'],
			'amount'      => $amount,
			'description' => $this->description(),
			'lang'        => 0 === strpos( determine_locale(), 'pt' ) ? 'pt' : 'en',
			'accounts'    => implode( ';', $accounts ),
			'otp'         => 'true',
			'expiredate'  => gmdate( 'Ymd', (int) strtotime( (string) $row['expires_at'] . ' UTC' ) ),
			'success_url' => $done,
			'cancel_url'  => $done,
			'error_url'   => $done,
		);
		if ( '' !== $selected ) {
			$payload['selected_method'] = $selected;
		}

		return $payload;
	}

	/**
	 * What the customer sees in the app or on the link page.
	 *
	 * @return string
	 */
	private function description(): string {
		return mb_substr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 0, 60 );
	}

	/**
	 * A message for the customer, never ifthenpay's raw error.
	 *
	 * @param array<string, mixed> $row Transaction row.
	 * @param \Exception           $e   What went wrong.
	 *
	 * @return string
	 */
	private function friendly( array $row, \Exception $e ): string {
		if ( 'MBWAY' === $row['method'] && false !== stripos( $e->getMessage(), 'mb way' ) ) {
			return __( 'This number is not an MB WAY user. Check it and try again.', 'ifthenpay-payments-for-amelia' );
		}

		return __( 'We could not start the payment. Please try again in a moment.', 'ifthenpay-payments-for-amelia' );
	}

	/**
	 * The transaction behind the token cookie.
	 *
	 * @param TransactionRepository $repo Repository.
	 *
	 * @return array<string, mixed>|null
	 */
	private function current_row( TransactionRepository $repo ): ?array {
		$token = isset( $_COOKIE[ BookingGuard::COOKIE ] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_COOKIE[ BookingGuard::COOKIE ] ) ) ) : '';

		return '' === $token ? null : $repo->find_by_token( (string) $token );
	}

	/**
	 * Whether the hold has run out.
	 *
	 * @param array<string, mixed> $row Transaction row.
	 *
	 * @return bool
	 */
	private function is_expired( array $row ): bool {
		return ! empty( $row['expires_at'] ) && strtotime( $row['expires_at'] . ' UTC' ) < time();
	}

	/**
	 * What the booking form needs to draw the right screen.
	 *
	 * @param array<string, mixed> $row Transaction row.
	 *
	 * @return array<string, mixed>
	 */
	private function view( array $row ): array {
		$state = strtolower( (string) $row['status'] );
		if ( 'pending' === $state && $this->is_expired( $row ) ) {
			// The customer is looking at it, so the slot goes back right away.
			Settler::release_if_expired( (int) $row['id'] );
			$state = 'expired';
		}
		if ( 'cancelled' === $state ) {
			$state = 'declined' === ( $row['reason'] ?? '' ) ? 'declined' : 'expired';
		}

		$expires = empty( $row['expires_at'] ) ? 0 : (int) strtotime( $row['expires_at'] . ' UTC' );
		$started = '' !== $row['reference'] || '' !== (string) $row['request_id'] || '' !== $row['pay_url'];

		return array(
			'state'      => $state,
			'method'     => $row['method'],
			'orderId'    => (string) $row['token'],
			'started'    => $started,
			'amount'     => number_format_i18n( (float) $row['amount'], 2 ),
			'remaining'  => max( 0, $expires - time() ),
			'validUntil' => $expires ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires ) : '',
			'entity'     => (string) $row['entity'],
			'reference'  => (string) $row['reference'],
			'payUrl'     => (string) $row['pay_url'],
			'phoneTail'  => '',
		);
	}
}
