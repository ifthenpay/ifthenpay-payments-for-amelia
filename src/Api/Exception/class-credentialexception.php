<?php
/**
 * The credentials were rejected by ifthenpay.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api\Exception;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP 401/403. Terminal, and the only failure that says something about the key itself.
 */
class CredentialException extends ApiException {}
