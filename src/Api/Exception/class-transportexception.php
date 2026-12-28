<?php
/**
 * No usable answer from ifthenpay.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api\Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Network failure, timeout, 5xx or unparseable body. Says nothing about the key, so the
 * settings page fails open on it and checkout fails closed.
 */
class TransportException extends ApiException {}
