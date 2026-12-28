<?php
/**
 * The texts the payer sees while a payment is waiting, done or refused.
 *
 * @package Ifthenpay\Amelia\Support
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Support;

defined( 'ABSPATH' ) || exit;

/**
 * The merchant can rewrite these on the Status Configuration tab. Only the texts that
 * differ from the default are stored, so a default (or its translation) can still change.
 */
class Messages {

	public const MAX_LENGTH = 300;

	/**
	 * Every editable text, grouped by the moment the payer sees it.
	 *
	 * @return array<string, array<string, array{label:string,default:string,long:bool}>>
	 */
	public static function groups(): array {
		$title = __( 'Title', 'ifthenpay-payments-for-amelia' );
		$text  = __( 'Text', 'ifthenpay-payments-for-amelia' );

		return array(
			__( 'MB WAY: waiting for the approval', 'ifthenpay-payments-for-amelia' )        => array(
				'waitTitle' => self::def( $title, __( 'Payment request sent', 'ifthenpay-payments-for-amelia' ) ),
				'waitText'  => self::def( $text, __( 'Open your MB WAY app and approve the payment. This screen updates by itself.', 'ifthenpay-payments-for-amelia' ), true ),
			),
			__( 'Multibanco: reference shown', 'ifthenpay-payments-for-amelia' )            => array(
				'mbTitle' => self::def( $title, __( 'Pay with Multibanco', 'ifthenpay-payments-for-amelia' ) ),
				'mbText'  => self::def( $text, __( 'Pay at an ATM or in your banking app. We confirm your appointment as soon as the payment arrives, you can close this window.', 'ifthenpay-payments-for-amelia' ), true ),
			),
			__( 'Payshop: reference shown', 'ifthenpay-payments-for-amelia' )               => array(
				'psTitle' => self::def( $title, __( 'Pay with Payshop', 'ifthenpay-payments-for-amelia' ) ),
				'psText'  => self::def( $text, __( 'Pay at any Payshop agent or CTT with this reference. We confirm your appointment as soon as the payment arrives, you can close this window.', 'ifthenpay-payments-for-amelia' ), true ),
			),
			__( 'Card and more: paying in the other window', 'ifthenpay-payments-for-amelia' ) => array(
				'pblTitle' => self::def( $title, __( 'Complete the payment in the other window', 'ifthenpay-payments-for-amelia' ) ),
				'pblText'  => self::def( $text, __( 'Finish paying on the ifthenpay page we opened. This screen updates by itself.', 'ifthenpay-payments-for-amelia' ), true ),
			),
			__( 'Payment received', 'ifthenpay-payments-for-amelia' )                        => array(
				'paidTitle' => self::def( $title, __( 'Payment received', 'ifthenpay-payments-for-amelia' ) ),
				'paidText'  => self::def( $text, __( 'Your appointment is confirmed.', 'ifthenpay-payments-for-amelia' ), true ),
			),
			__( 'Time ran out', 'ifthenpay-payments-for-amelia' )                            => array(
				'expiredTitle' => self::def( $title, __( 'Time ran out', 'ifthenpay-payments-for-amelia' ) ),
				'expiredText'  => self::def( $text, __( 'The payment was not completed in time and the slot was released.', 'ifthenpay-payments-for-amelia' ), true ),
			),
			__( 'Booking not allowed', 'ifthenpay-payments-for-amelia' )                     => array(
				'capNotice'    => self::def( __( 'Too many unpaid bookings', 'ifthenpay-payments-for-amelia' ), __( 'You already have bookings waiting for payment. Pay for them, or wait until they expire, before booking again.', 'ifthenpay-payments-for-amelia' ), true ),
				'methodNotice' => self::def( __( 'Method not available for that time', 'ifthenpay-payments-for-amelia' ), __( 'That payment method is not available for this appointment time. Please choose another one.', 'ifthenpay-payments-for-amelia' ), true ),
			),
		);
	}

	/**
	 * One definition.
	 *
	 * @param string $label   Field label.
	 * @param string $fallback Default text.
	 * @param bool   $long    Whether it is a paragraph.
	 *
	 * @return array{label:string,default:string,long:bool}
	 */
	private static function def( string $label, string $fallback, bool $long = false ): array {
		return array(
			'label'   => $label,
			'default' => $fallback,
			'long'    => $long,
		);
	}

	/**
	 * Key => definition, without the groups.
	 *
	 * @return array<string, array{label:string,default:string,long:bool}>
	 */
	public static function definitions(): array {
		return array_merge( ...array_values( self::groups() ) );
	}

	/**
	 * The text to show: the merchant's own, or the default.
	 *
	 * @param string $key Text key.
	 *
	 * @return string
	 */
	public static function text( string $key ): string {
		$saved = Settings::get( 'messages' );
		$own   = is_array( $saved ) && isset( $saved[ $key ] ) ? trim( (string) $saved[ $key ] ) : '';
		if ( '' !== $own ) {
			return $own;
		}

		return self::definitions()[ $key ]['default'] ?? '';
	}

	/**
	 * Cleans submitted texts down to the ones that differ from the default.
	 *
	 * @param array<string, mixed> $raw Submitted values, by key.
	 *
	 * @return array<string, string>
	 */
	public static function sanitize( array $raw ): array {
		$out = array();
		foreach ( self::definitions() as $key => $def ) {
			$value = isset( $raw[ $key ] ) ? sanitize_textarea_field( (string) $raw[ $key ] ) : '';
			$value = trim( mb_substr( $value, 0, self::MAX_LENGTH ) );
			if ( '' !== $value && $value !== $def['default'] ) {
				$out[ $key ] = $value;
			}
		}

		return $out;
	}
}
