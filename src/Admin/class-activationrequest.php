<?php
/**
 * Asks ifthenpay to switch on a method for the connected Gateway Key.
 *
 * @package Ifthenpay\Amelia\Admin
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Admin;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Support\Settings;

/**
 * One email to ifthenpay support, at most one per method every 24 hours.
 */
class ActivationRequest {

	public const SUPPORT_EMAIL = 'suporte@ifthenpay.com';

	/**
	 * Transient that holds the 24 hour cooldown of one method.
	 *
	 * @param string $gateway Gateway Key.
	 * @param string $code    Method code.
	 *
	 * @return string
	 */
	public static function cooldown_key( string $gateway, string $code ): string {
		return 'iftp_am_activation_' . md5( $gateway . '|' . strtoupper( $code ) );
	}

	/**
	 * Sends the request.
	 *
	 * @param string $code Method code.
	 *
	 * @return string `sent`, `cooldown` or `failed`.
	 */
	public static function send( string $code ): string {
		$gateway = (string) Settings::get( 'gateway_key' );
		$key     = self::cooldown_key( $gateway, $code );
		if ( false !== get_transient( $key ) ) {
			return 'cooldown';
		}

		$site  = home_url( '/' );
		$items = array(
			'Chave de acesso ao backoffice:' => (string) Settings::get( 'backoffice_key' ),
			'Gateway Key:'                   => $gateway,
			'Email Cliente:'                 => wp_get_current_user()->user_email,
			'Metodo a ativar:'               => $code,
			'Loja online:'                   => $site,
			'Plataforma ecommerce:'          => sprintf( 'WordPress %s / Amelia %s', get_bloginfo( 'version' ), defined( 'AMELIA_VERSION' ) ? AMELIA_VERSION : '' ),
			'Versao do Modulo ifthenpay:'    => IFTP_AM_VERSION,
		);

		$rows = '';
		foreach ( $items as $label => $value ) {
			$rows .= '<tr><td style="padding:8px 0;width:200px;font-weight:bold;">' . esc_html( $label ) . '</td><td style="padding:8px 0;">' . esc_html( $value ) . '</td></tr>';
		}
		$body = '<div style="font-family:Arial,sans-serif;color:#333;max-width:600px;"><h2>Ativar metodo de pagamento para a Gateway <span style="color:#d32f2f;">' . esc_html( $gateway ) . '</span></h2><table role="presentation" style="width:100%;border-collapse:collapse;">' . $rows . '</table><p style="font-size:12px;color:#777;">Pedido gerado automaticamente pelo modulo ifthenpay</p></div>';

		$host    = wp_parse_url( $site, PHP_URL_HOST );
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) . ' <no-reply@' . ( is_string( $host ) ? $host : 'localhost' ) . '>',
		);

		if ( ! wp_mail( self::SUPPORT_EMAIL, '[ifthenpay] [' . $code . ']: Ativacao de Servico', $body, $headers ) ) {
			return 'failed';
		}

		set_transient( $key, 1, DAY_IN_SECONDS );

		return 'sent';
	}
}
