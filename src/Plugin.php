<?php
/**
 * Plugin bootstrap.
 *
 * @package Ifthenpay\Amelia
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Admin\AmeliaPaymentsSettings;
use Ifthenpay\Amelia\Callback\CallbackController;
use Ifthenpay\Amelia\Payment\Sweeper;
use Ifthenpay\Amelia\Admin\SettingsPage;
use Ifthenpay\Amelia\Checkout\BookingGuard;
use Ifthenpay\Amelia\Checkout\CheckoutAssets;
use Ifthenpay\Amelia\Checkout\PayPage;
use Ifthenpay\Amelia\Checkout\PaymentStarter;
use Ifthenpay\Amelia\Repository\TransactionRepository;

/**
 * Boots every part of the integration. I keep it free of business logic,
 * each collaborator owns its own hooks.
 */
class Plugin {

	/**
	 * Boots every collaborator.
	 *
	 * @return void
	 */
	public function boot(): void {
		( new TransactionRepository() )->maybe_upgrade();
		if ( is_admin() ) {
			( new SettingsPage() )->register();
			( new AmeliaPaymentsSettings() )->register();
		}
		( new CheckoutAssets() )->register();
		( new BookingGuard() )->register();
		( new PayPage() )->register();
		( new PaymentStarter() )->register();
		( new CallbackController() )->register();
		( new Sweeper() )->register();
		// The rest gets wired in here as each build step lands.
	}
}
