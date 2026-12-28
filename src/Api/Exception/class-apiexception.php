<?php
/**
 * Base for every failure of an ifthenpay call.
 *
 * @package Ifthenpay\Amelia\Api
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Api\Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Catch this to handle any ifthenpay failure, or a subclass to tell a bad key from an outage.
 */
class ApiException extends \Exception {}
