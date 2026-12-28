<?php
/**
 * Settings page under the Amelia menu.
 *
 * @package Ifthenpay\Amelia\Admin
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Admin;

defined( 'ABSPATH' ) || exit;

use Ifthenpay\Amelia\Amelia\AmeliaSettings;
use Ifthenpay\Amelia\Api\CallbackRegistration;
use Ifthenpay\Amelia\Api\Exception\CredentialException;
use Ifthenpay\Amelia\Api\Exception\TransportException;
use Ifthenpay\Amelia\Api\GatewayDataset;
use Ifthenpay\Amelia\Api\KeyValidator;
use Ifthenpay\Amelia\Api\MethodCatalog;
use Ifthenpay\Amelia\Payment\Settler;
use Ifthenpay\Amelia\Repository\TransactionRepository;
use Ifthenpay\Amelia\Support\Messages;
use Ifthenpay\Amelia\Support\Settings;

/**
 * Connect popup, the three methods and the slot protection. Server-rendered, but with
 * Amelia's own stylesheet loaded so it wears Amelia's `am-*` and `el-*` classes.
 */
class SettingsPage {

	public const SLUG = 'wpamelia-ifthenpay';

	/**
	 * Hooks the page.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_iftp_am_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_iftp_am_release', array( $this, 'handle_release' ) );
		add_action( 'wp_ajax_iftp_am_fetch_gateways', array( $this, 'ajax_fetch_gateways' ) );
		add_action( 'wp_ajax_iftp_am_connect', array( $this, 'ajax_connect' ) );
		add_action( 'wp_ajax_iftp_am_disconnect', array( $this, 'ajax_disconnect' ) );
		add_action( 'wp_ajax_iftp_am_request_activation', array( $this, 'ajax_request_activation' ) );
	}

	/**
	 * Adds the submenu under Amelia.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			'amelia',
			__( 'ifthenpay', 'ifthenpay-payments-for-amelia' ),
			__( 'ifthenpay', 'ifthenpay-payments-for-amelia' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Loads Amelia's stylesheet plus ours, on this page only.
	 *
	 * @param string $hook Admin page hook.
	 *
	 * @return void
	 */
	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'iftp-am-amelia', AMELIA_URL . 'redesign/dist/index.css', array(), AMELIA_VERSION );
		wp_enqueue_style( 'iftp-am-admin', IFTP_AM_CSS_URL . '/admin.css', array( 'iftp-am-amelia' ), ifthenpay_am_asset_version( 'css/admin.css' ) );
		wp_enqueue_script( 'iftp-am-admin', IFTP_AM_JS_URL . '/admin.js', array(), ifthenpay_am_asset_version( 'js/admin.js' ), true );
		wp_localize_script(
			'iftp-am-admin',
			'iftpAm',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'iftp_am_admin' ),
				'i18n'    => array(
					'checking'    => __( 'Checking the key…', 'ifthenpay-payments-for-amelia' ),
					'pickGateway' => __( 'Pick a Gateway Key', 'ifthenpay-payments-for-amelia' ),
					'failed'      => __( 'Something went wrong, try again.', 'ifthenpay-payments-for-amelia' ),
					'requested'   => __( 'Requested', 'ifthenpay-payments-for-amelia' ),
				),
			)
		);
	}

	/**
	 * Eligible Pay by Link methods for the connected gateway key: visible in the catalog,
	 * provisioned on the key, and not one of the methods with their own flow.
	 *
	 * @return array<string, array{label:string,image:string}>|null Null when ifthenpay could not be reached.
	 */
	public static function pbl_methods(): ?array {
		$catalog = MethodCatalog::get();
		$dataset = GatewayDataset::get( (string) Settings::get( 'backoffice_key' ) );
		if ( null === $catalog || null === $dataset ) {
			return null;
		}

		$accounts = $dataset['accounts'][ (string) Settings::get( 'gateway_key' ) ] ?? array();
		$out      = array();
		foreach ( $catalog as $code => $info ) {
			if ( in_array( $code, Settings::NON_PBL, true ) || ! isset( $accounts[ $code ] ) ) {
				continue;
			}
			$out[ $code ] = array(
				'label' => $info['label'],
				'image' => $info['image'],
			);
		}

		return $out;
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s         = Settings::all();
		$connected = Settings::is_connected();
		$accounts  = array();
		$pbl       = array();
		$unreached = false;

		if ( $connected ) {
			$dataset  = GatewayDataset::get( (string) $s['backoffice_key'] );
			$pbl_list = self::pbl_methods();
			if ( null === $dataset || null === $pbl_list ) {
				$unreached = true;
			} else {
				$accounts = $dataset['accounts'][ (string) $s['gateway_key'] ] ?? array();
				$pbl      = $pbl_list;
			}
		}

		$tab         = $this->current_tab( $connected );
		$enabled_pbl = array() === $s['pbl_methods'] ? array_keys( $pbl ) : (array) $s['pbl_methods'];
		$status      = $connected ? CallbackRegistration::get_status( (string) $s['gateway_key'] ) : null;
		?>
		<div class="iftp-am">
			<script>
				// Same cookie Amelia's own pages read, so the dark theme carries over.
				if ( /(?:^|;\s*)amelia_theme=dark/.test( document.cookie ) ) { document.body.classList.add( 'am-theme-dark' ); }
			</script>

			<div class="iftp-am__header am-flex am-gap-12">
				<img src="<?php echo esc_url( IFTP_AM_IMAGES_URL . '/icon-color.svg' ); ?>" alt="" width="36" height="36">
				<h1 class="iftp-am__title"><?php esc_html_e( 'ifthenpay', 'ifthenpay-payments-for-amelia' ); ?></h1>
			</div>

			<?php $this->render_notices( $connected ); ?>

			<?php $this->render_tabs( $tab, $connected ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="iftp-am__form">
				<input type="hidden" name="action" value="iftp_am_save">
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
				<?php wp_nonce_field( 'iftp_am_save' ); ?>

				<?php if ( 'connection' === $tab ) : ?>
				<section class="iftp-am__card">
					<h2><?php esc_html_e( 'Connection', 'ifthenpay-payments-for-amelia' ); ?></h2>
					<?php if ( $connected ) : ?>
						<p class="iftp-am__muted">
							<?php
							printf(
								/* translators: %s: gateway key */
								esc_html__( 'Connected with Gateway Key %s.', 'ifthenpay-payments-for-amelia' ),
								'<strong>' . esc_html( (string) $s['gateway_key'] ) . '</strong>'
							);
							?>
						</p>
						<?php $this->render_callback_status( $status ); ?>
						<div class="am-flex am-gap-12">
							<button type="button" class="am-button-action am-button-action--secondary iftp-am__btn" data-iftp-open="connect"><?php esc_html_e( 'Change key', 'ifthenpay-payments-for-amelia' ); ?></button>
							<button type="button" class="am-button-action am-button-action--secondary iftp-am__btn" data-iftp-disconnect="1"><?php esc_html_e( 'Disconnect', 'ifthenpay-payments-for-amelia' ); ?></button>
						</div>
					<?php else : ?>
						<p class="iftp-am__muted"><?php esc_html_e( 'Connect your ifthenpay Backoffice Key and pick a Gateway Key. The Multibanco and MB WAY keys are read from it.', 'ifthenpay-payments-for-amelia' ); ?></p>
						<button type="button" class="am-button-action am-button-action--primary iftp-am__btn" data-iftp-open="connect"><?php esc_html_e( 'Connect ifthenpay', 'ifthenpay-payments-for-amelia' ); ?></button>
					<?php endif; ?>
				</section>

				<?php elseif ( 'payment' === $tab ) : ?>
					<?php if ( $unreached ) : ?>
						<div class="iftp-am__notice iftp-am__notice--warn"><?php esc_html_e( 'I could not reach ifthenpay just now, so the methods below are not shown. Reload in a moment.', 'ifthenpay-payments-for-amelia' ); ?></div>
					<?php else : ?>
						<?php $this->render_methods( $s, $accounts, $pbl, $enabled_pbl ); ?>
						<?php $this->render_protection( $s ); ?>
					<?php endif; ?>
				<?php else : ?>
					<?php $this->render_status_messages(); ?>
				<?php endif; ?>

				<?php if ( 'connection' !== $tab && ! ( 'payment' === $tab && $unreached ) ) : ?>
					<div class="iftp-am__actions">
						<button type="submit" class="am-button-action am-button-action--primary iftp-am__btn"><?php esc_html_e( 'Save settings', 'ifthenpay-payments-for-amelia' ); ?></button>
					</div>
				<?php endif; ?>
			</form>

			<?php $this->render_connect_dialog(); ?>
		</div>
		<?php
	}

	/**
	 * The tab to show. Only Connection exists until a key is connected.
	 *
	 * @param bool $connected Whether a key is connected.
	 *
	 * @return string
	 */
	private function current_tab( bool $connected ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab choice.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';

		return $connected && in_array( $tab, array( 'payment', 'status' ), true ) ? $tab : 'connection';
	}

	/**
	 * The tab links.
	 *
	 * @param string $current   Current tab.
	 * @param bool   $connected Whether a key is connected.
	 *
	 * @return void
	 */
	private function render_tabs( string $current, bool $connected ): void {
		$tabs = array(
			'connection' => __( 'Connection', 'ifthenpay-payments-for-amelia' ),
			'payment'    => __( 'Payment Configuration', 'ifthenpay-payments-for-amelia' ),
			'status'     => __( 'Status Configuration', 'ifthenpay-payments-for-amelia' ),
		);
		?>
		<nav class="iftp-am__tabs" aria-label="<?php esc_attr_e( 'ifthenpay settings', 'ifthenpay-payments-for-amelia' ); ?>">
			<?php foreach ( $tabs as $slug => $label ) : ?>
				<?php if ( 'connection' !== $slug && ! $connected ) : ?>
					<span class="iftp-am__tab is-disabled"><?php echo esc_html( $label ); ?></span>
				<?php else : ?>
					<a class="iftp-am__tab<?php echo $slug === $current ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', $slug, admin_url( 'admin.php?page=' . self::SLUG ) ) ); ?>"<?php echo $slug === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * The Status Configuration tab: every text the payer sees, with its default as the hint.
	 *
	 * @return void
	 */
	private function render_status_messages(): void {
		$saved = Settings::get( 'messages' );
		$saved = is_array( $saved ) ? $saved : array();
		?>
		<section class="iftp-am__card">
			<h2><?php esc_html_e( 'What payers read', 'ifthenpay-payments-for-amelia' ); ?></h2>
			<p class="iftp-am__muted"><?php esc_html_e( 'Write the messages payers see in the payment window while their payment is waiting, done or refused. Leave a box empty to keep the default, which is shown greyed out inside it. Plain text only.', 'ifthenpay-payments-for-amelia' ); ?></p>
		</section>
		<?php foreach ( Messages::groups() as $group => $fields ) : ?>
			<section class="iftp-am__card">
				<h2><?php echo esc_html( $group ); ?></h2>
				<div class="iftp-am__fields iftp-am__fields--stack">
					<?php foreach ( $fields as $key => $def ) : ?>
						<div class="am-form-item iftp-am__field">
							<label class="iftp-am__label" for="iftp-msg-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $def['label'] ); ?></label>
							<?php if ( $def['long'] ) : ?>
								<textarea class="iftp-am__textarea" id="iftp-msg-<?php echo esc_attr( $key ); ?>" name="messages[<?php echo esc_attr( $key ); ?>]" rows="3" maxlength="<?php echo esc_attr( (string) Messages::MAX_LENGTH ); ?>" placeholder="<?php echo esc_attr( $def['default'] ); ?>"><?php echo esc_textarea( (string) ( $saved[ $key ] ?? '' ) ); ?></textarea>
							<?php else : ?>
								<div class="el-input">
									<div class="el-input__wrapper">
										<input class="el-input__inner" id="iftp-msg-<?php echo esc_attr( $key ); ?>" type="text" name="messages[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) ( $saved[ $key ] ?? '' ) ); ?>" maxlength="<?php echo esc_attr( (string) Messages::MAX_LENGTH ); ?>" placeholder="<?php echo esc_attr( $def['default'] ); ?>">
									</div>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Notices: save result, and the Amelia settings that break an unpaid hold.
	 *
	 * @param bool $connected Whether a key is connected.
	 *
	 * @return void
	 */
	private function render_notices( bool $connected ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by our own redirect.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="iftp-am__notice iftp-am__notice--ok">' . esc_html__( 'Settings saved.', 'ifthenpay-payments-for-amelia' ) . '</div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only count after our own redirect.
		$released = isset( $_GET['iftp_am_released'] ) ? absint( wp_unslash( $_GET['iftp_am_released'] ) ) : null;
		if ( null !== $released ) {
			/* translators: %d: number of bookings released. */
			$text = _n( '%d unpaid booking released.', '%d unpaid bookings released.', $released, 'ifthenpay-payments-for-amelia' );
			echo '<div class="iftp-am__notice iftp-am__notice--ok">' . esc_html( sprintf( $text, $released ) ) . '</div>';
		}

		if ( ! $connected ) {
			return;
		}

		if ( AmeliaSettings::pending_frees_slot() ) {
			echo '<div class="iftp-am__notice iftp-am__notice--warn">' . esc_html__( 'Amelia is set to treat pending bookings as free slots. An unpaid booking would not hold its slot, so two customers could book the same time. Turn off "Allow booking if pending" in Amelia, or set the default status to Approved.', 'ifthenpay-payments-for-amelia' ) . '</div>';
		}
		if ( 'pending' !== AmeliaSettings::default_status() ) {
			echo '<div class="iftp-am__notice iftp-am__notice--info">' . esc_html__( 'Amelia approves new bookings straight away. I set bookings paid with ifthenpay to pending until the payment arrives, so this does not affect them.', 'ifthenpay-payments-for-amelia' ) . '</div>';
		}
	}

	/**
	 * Callback registration line.
	 *
	 * @param array{success:bool,message:string,registered_at:int,callback_url:string}|null $status Stored status.
	 *
	 * @return void
	 */
	private function render_callback_status( ?array $status ): void {
		if ( null === $status ) {
			echo '<p class="iftp-am__muted">' . esc_html__( 'Callback: not registered yet. Save to register it.', 'ifthenpay-payments-for-amelia' ) . '</p>';
			return;
		}

		if ( $status['success'] ) {
			echo '<p class="iftp-am__muted">' . esc_html__( 'Callback: registered with ifthenpay.', 'ifthenpay-payments-for-amelia' ) . '</p>';
			return;
		}

		echo '<div class="iftp-am__notice iftp-am__notice--warn">' . esc_html(
			sprintf(
				/* translators: %s: reason */
				__( 'Callback registration failed: %s', 'ifthenpay-payments-for-amelia' ),
				'' !== $status['message'] ? $status['message'] : __( 'unknown reason', 'ifthenpay-payments-for-amelia' )
			)
		) . '</div>';
	}

	/**
	 * The method cards: one small table each for Multibanco, Payshop and MB WAY, then the Pay by Link one.
	 *
	 * @param array<string, mixed>                            $s           Settings.
	 * @param array<string, string>                           $accounts    Method => bare key for the connected gateway key.
	 * @param array<string, array{label:string,image:string}> $pbl         Eligible Pay by Link methods.
	 * @param array<int|string, mixed>                        $enabled_pbl Enabled Pay by Link method codes.
	 *
	 * @return void
	 */
	private function render_methods( array $s, array $accounts, array $pbl, array $enabled_pbl ): void {
		$catalog = MethodCatalog::get() ?? array();
		$single  = array(
			'MB'      => array(
				'label'  => __( 'Multibanco reference', 'ifthenpay-payments-for-amelia' ),
				'about'  => __( 'Pays offline, can take days. Only offered when the appointment is far enough away, and the reference expires before the appointment.', 'ifthenpay-payments-for-amelia' ),
				'fields' => array(
					array( 'mb_lead_days', __( 'Offer from (days before the appointment)', 'ifthenpay-payments-for-amelia' ), 1, 30 ),
					array( 'mb_expiry_days', __( 'Reference valid for (days)', 'ifthenpay-payments-for-amelia' ), 1, 30 ),
				),
			),
			'PAYSHOP' => array(
				'label'  => __( 'Payshop reference', 'ifthenpay-payments-for-amelia' ),
				'about'  => __( 'Pays in store, can take days. Offered like Multibanco, only when the appointment is far enough away.', 'ifthenpay-payments-for-amelia' ),
				'fields' => array(
					array( 'payshop_lead_days', __( 'Offer from (days before the appointment)', 'ifthenpay-payments-for-amelia' ), 1, 30 ),
					array( 'payshop_expiry_days', __( 'Reference valid for (days)', 'ifthenpay-payments-for-amelia' ), 1, 30 ),
				),
			),
			'MBWAY'   => array(
				'label'  => __( 'MB WAY', 'ifthenpay-payments-for-amelia' ),
				'about'  => __( 'Almost instant, so it is always offered, even for same-day appointments. The slot is released if it is not paid in time.', 'ifthenpay-payments-for-amelia' ),
				'fields' => array(
					array( 'mbway_hold_min', __( 'Hold the slot for (minutes)', 'ifthenpay-payments-for-amelia' ), 2, 30 ),
				),
			),
		);
		$gateway = (string) $s['gateway_key'];
		?>
		<section class="iftp-am__card">
			<h2><?php esc_html_e( 'Payment methods', 'ifthenpay-payments-for-amelia' ); ?></h2>

			<?php foreach ( $single as $code => $info ) : ?>
				<?php $has = isset( $accounts[ $code ] ); ?>
				<div class="iftp-am__method">
					<table class="iftp-am__table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Enabled', 'ifthenpay-payments-for-amelia' ); ?></th>
								<th><?php esc_html_e( 'Method', 'ifthenpay-payments-for-amelia' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ifthenpay-payments-for-amelia' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr<?php echo $has ? '' : ' class="iftp-am__row--off"'; ?>>
								<td><?php $this->switch_field( strtolower( $code ) . '_enabled', (bool) $s[ strtolower( $code ) . '_enabled' ], $has ); ?></td>
								<?php $this->method_cells( $code, $info['label'], $catalog, $has, $gateway ); ?>
							</tr>
						</tbody>
					</table>
					<?php if ( $has ) : ?>
						<p class="iftp-am__muted"><?php echo esc_html( $info['about'] ); ?></p>
						<div class="iftp-am__fields">
							<?php foreach ( $info['fields'] as $field ) : ?>
								<?php $this->number_field( $field[0], $field[1], (int) $s[ $field[0] ], $field[2], $field[3] ); ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<div class="iftp-am__method">
				<div class="iftp-am__method-head">
					<?php $this->switch_field( 'pbl_enabled', (bool) $s['pbl_enabled'], array() !== $pbl ); ?>
					<strong><?php esc_html_e( 'Card, Apple Pay, Google Pay and Pix', 'ifthenpay-payments-for-amelia' ); ?></strong>
				</div>
				<p class="iftp-am__muted"><?php esc_html_e( 'Paid on ifthenpay\'s hosted page through Pay by Link. Multibanco, Payshop and MB WAY are left out here, they have their own flow above. Visa / Mastercard is always the one preselected on that page.', 'ifthenpay-payments-for-amelia' ); ?></p>
				<div class="iftp-am__fields">
					<?php $this->number_field( 'pbl_lead_days', __( 'Offer from (days before the appointment)', 'ifthenpay-payments-for-amelia' ), (int) $s['pbl_lead_days'], 0, 30 ); ?>
					<?php $this->number_field( 'pbl_hold_hours', __( 'Hold the slot for (hours)', 'ifthenpay-payments-for-amelia' ), (int) $s['pbl_hold_hours'], 1, 72 ); ?>
				</div>
				<table class="iftp-am__table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Enabled', 'ifthenpay-payments-for-amelia' ); ?></th>
							<th><?php esc_html_e( 'Method', 'ifthenpay-payments-for-amelia' ); ?></th>
							<th><?php esc_html_e( 'Status', 'ifthenpay-payments-for-amelia' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $pbl as $code => $info ) : ?>
							<tr>
								<td>
									<label class="iftp-am__check">
										<input type="checkbox" name="pbl_methods[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $enabled_pbl, true ) ); ?>>
									</label>
								</td>
								<?php $this->method_cells( $code, $info['label'], array( $code => $info ), true, $gateway ); ?>
							</tr>
						<?php endforeach; ?>
						<?php foreach ( array( 'PIX' => __( 'Pix', 'ifthenpay-payments-for-amelia' ) ) as $code => $label ) : ?>
							<?php if ( ! isset( $accounts[ $code ] ) ) : ?>
								<tr class="iftp-am__row--off">
									<td><input type="checkbox" disabled></td>
									<?php $this->method_cells( $code, $label, $catalog, false, $gateway ); ?>
								</tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * The Method and Status cells of a methods row. A method the key lacks gets the activation button.
	 *
	 * @param string                                          $code    Method code.
	 * @param string                                          $label   Name to show.
	 * @param array<string, array{label:string,image:string}> $catalog Catalog, for the logo.
	 * @param bool                                            $has     Whether the Gateway Key has the method.
	 * @param string                                          $gateway Gateway Key, for the cooldown.
	 *
	 * @return void
	 */
	private function method_cells( string $code, string $label, array $catalog, bool $has, string $gateway ): void {
		$image = $catalog[ $code ]['image'] ?? '';
		?>
		<td>
			<?php if ( '' !== $image ) : ?>
				<img class="iftp-am__logo" src="<?php echo esc_url( $image ); ?>" alt="" loading="lazy">
			<?php endif; ?>
			<?php echo esc_html( $label ); ?>
		</td>
		<td>
			<?php if ( $has ) : ?>
				<span class="iftp-am__pill iftp-am__pill--on"><?php esc_html_e( 'Active', 'ifthenpay-payments-for-amelia' ); ?></span>
			<?php else : ?>
				<?php $asked = false !== get_transient( ActivationRequest::cooldown_key( $gateway, $code ) ); ?>
				<span class="iftp-am__pill"><?php esc_html_e( 'Not activated', 'ifthenpay-payments-for-amelia' ); ?></span>
				<button type="button" class="am-button-action am-button-action--secondary iftp-am__btn iftp-am__ask" data-iftp-activate="<?php echo esc_attr( $code ); ?>" <?php disabled( $asked ); ?>><?php echo $asked ? esc_html__( 'Requested', 'ifthenpay-payments-for-amelia' ) : esc_html__( 'Request activation', 'ifthenpay-payments-for-amelia' ); ?></button>
			<?php endif; ?>
		</td>
		<?php
	}

	/**
	 * Slot protection and advanced settings.
	 *
	 * @param array<string, mixed> $s Settings.
	 *
	 * @return void
	 */
	private function render_protection( array $s ): void {
		?>
		<section class="iftp-am__card">
			<h2><?php esc_html_e( 'Slot protection', 'ifthenpay-payments-for-amelia' ); ?></h2>
			<p class="iftp-am__muted"><?php esc_html_e( 'An unpaid booking holds its slot, so one visitor could fill a whole week. These limits stop that.', 'ifthenpay-payments-for-amelia' ); ?></p>
			<div class="iftp-am__fields">
				<?php $this->number_field( 'cap_holds', __( 'Unpaid bookings allowed at once, per email, IP and user', 'ifthenpay-payments-for-amelia' ), (int) $s['cap_holds'], 1, 20 ); ?>
				<?php $this->number_field( 'cap_window_min', __( 'Counted over the last (minutes)', 'ifthenpay-payments-for-amelia' ), (int) $s['cap_window_min'], 5, 1440 ); ?>
			</div>
			<p class="iftp-am__muted"><?php esc_html_e( 'Unpaid bookings are released by themselves when their time runs out. This frees every one of them right now.', 'ifthenpay-payments-for-amelia' ); ?></p>
			<a class="am-button-action am-button-action--secondary iftp-am__btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=iftp_am_release' ), 'iftp_am_release' ) ); ?>"><?php esc_html_e( 'Release unpaid bookings now', 'ifthenpay-payments-for-amelia' ); ?></a>
		</section>

		<section class="iftp-am__card">
			<h2><?php esc_html_e( 'Advanced', 'ifthenpay-payments-for-amelia' ); ?></h2>
			<div class="iftp-am__fields iftp-am__fields--stack">
				<label class="iftp-am__inline"><?php $this->switch_field( 'sandbox', (bool) $s['sandbox'], true ); ?> <?php esc_html_e( 'Sandbox mode (Multibanco references only)', 'ifthenpay-payments-for-amelia' ); ?></label>
				<label class="iftp-am__inline"><?php $this->switch_field( 'debug', (bool) $s['debug'], true ); ?> <?php esc_html_e( 'Debug log', 'ifthenpay-payments-for-amelia' ); ?></label>
			</div>
		</section>
		<?php
	}

	/**
	 * Amelia-style switch.
	 *
	 * @param string $name    Field name.
	 * @param bool   $checked Current value.
	 * @param bool   $enabled Whether it can be toggled.
	 *
	 * @return void
	 */
	private function switch_field( string $name, bool $checked, bool $enabled ): void {
		?>
		<span class="el-switch am-switch<?php echo $checked && $enabled ? ' is-checked' : ''; ?><?php echo $enabled ? '' : ' is-disabled'; ?>">
			<input class="el-switch__input" type="checkbox" role="switch" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked && $enabled ); ?> <?php disabled( ! $enabled ); ?>>
			<span class="el-switch__core"><span class="el-switch__action"></span></span>
		</span>
		<?php
	}

	/**
	 * Amelia-style number input.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param int    $value Current value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 *
	 * @return void
	 */
	private function number_field( string $name, string $label, int $value, int $min, int $max ): void {
		?>
		<div class="am-form-item iftp-am__field">
			<label class="iftp-am__label" for="iftp-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="el-input">
				<div class="el-input__wrapper">
					<input class="el-input__inner" id="iftp-<?php echo esc_attr( $name ); ?>" type="number" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>">
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The connect popup.
	 *
	 * @return void
	 */
	private function render_connect_dialog(): void {
		?>
		<div class="iftp-am__overlay" data-iftp-dialog="connect" hidden>
			<div class="iftp-am__dialog am-dialog-wrapper" role="dialog" aria-modal="true" aria-labelledby="iftp-am-connect-title">
				<h2 id="iftp-am-connect-title"><?php esc_html_e( 'Connect ifthenpay', 'ifthenpay-payments-for-amelia' ); ?></h2>
				<div class="am-form-item iftp-am__field">
					<label class="iftp-am__label" for="iftp-am-bokey"><?php esc_html_e( 'Backoffice Key', 'ifthenpay-payments-for-amelia' ); ?></label>
					<div class="el-input"><div class="el-input__wrapper">
						<input class="el-input__inner" id="iftp-am-bokey" type="text" placeholder="0000-0000-0000-0000" autocomplete="off" inputmode="numeric">
					</div></div>
				</div>
				<div class="am-form-item iftp-am__field" data-iftp-step="gateway" hidden>
					<label class="iftp-am__label" for="iftp-am-gwkey"><?php esc_html_e( 'Gateway Key', 'ifthenpay-payments-for-amelia' ); ?></label>
					<select id="iftp-am-gwkey" class="iftp-am__select"></select>
				</div>
				<p class="iftp-am__error" data-iftp-error hidden></p>
				<div class="am-flex am-gap-12 iftp-am__dialog-actions">
					<button type="button" class="am-button-action am-button-action--secondary iftp-am__btn" data-iftp-close="1"><?php esc_html_e( 'Cancel', 'ifthenpay-payments-for-amelia' ); ?></button>
					<button type="button" class="am-button-action am-button-action--primary iftp-am__btn" data-iftp-next="1"><?php esc_html_e( 'Continue', 'ifthenpay-payments-for-amelia' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves the form, then bounces back.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'ifthenpay-payments-for-amelia' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'iftp_am_save' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer() above.
		$int  = static function ( string $name, int $min, int $max, int $fallback ): int {
			$raw = isset( $_POST[ $name ] ) ? absint( wp_unslash( $_POST[ $name ] ) ) : $fallback;

			return max( $min, min( $max, $raw ) );
		};
		$flag = static function ( string $name ): int {
			return empty( $_POST[ $name ] ) ? 0 : 1;
		};

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'payment';

		if ( 'status' === $tab ) {
			$messages = isset( $_POST['messages'] ) && is_array( $_POST['messages'] ) ? array_map( 'sanitize_textarea_field', wp_unslash( $_POST['messages'] ) ) : array();
			Settings::update( array( 'messages' => Messages::sanitize( $messages ) ) );
		} else {
			$eligible = self::pbl_methods();
			$picked   = isset( $_POST['pbl_methods'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['pbl_methods'] ) ) : array();
			$picked   = null === $eligible ? $picked : array_values( array_intersect( $picked, array_keys( $eligible ) ) );

			Settings::update(
				array(
					'mb_enabled'          => $flag( 'mb_enabled' ),
					'mb_lead_days'        => $int( 'mb_lead_days', 1, 30, 3 ),
					'mb_expiry_days'      => $int( 'mb_expiry_days', 1, 30, 3 ),
					'payshop_enabled'     => $flag( 'payshop_enabled' ),
					'payshop_lead_days'   => $int( 'payshop_lead_days', 1, 30, 3 ),
					'payshop_expiry_days' => $int( 'payshop_expiry_days', 1, 30, 3 ),
					'mbway_enabled'       => $flag( 'mbway_enabled' ),
					'mbway_hold_min'      => $int( 'mbway_hold_min', 2, 30, 5 ),
					'pbl_enabled'         => $flag( 'pbl_enabled' ),
					'pbl_lead_days'       => $int( 'pbl_lead_days', 0, 30, 1 ),
					'pbl_hold_hours'      => $int( 'pbl_hold_hours', 1, 72, 24 ),
					'pbl_methods'         => $picked,
					'cap_holds'           => $int( 'cap_holds', 1, 20, 2 ),
					'cap_window_min'      => $int( 'cap_window_min', 5, 1440, 60 ),
					'sandbox'             => $flag( 'sandbox' ),
					'debug'               => $flag( 'debug' ),
				)
			);
		}
		// phpcs:enable

		// Saving is also when the callback gets (re)registered.
		$gateway_key = (string) Settings::get( 'gateway_key' );
		if ( '' !== $gateway_key ) {
			CallbackRegistration::register( $gateway_key );
		}

		wp_safe_redirect( add_query_arg( array( 'saved' => '1', 'tab' => 'status' === $tab ? 'status' : 'payment' ), admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Checks the Backoffice Key and lists its Gateway Keys.
	 *
	 * @return void
	 */
	public function ajax_fetch_gateways(): void {
		$this->guard_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard_ajax().
		$key = isset( $_POST['backoffice_key'] ) ? sanitize_text_field( wp_unslash( $_POST['backoffice_key'] ) ) : '';

		if ( ! KeyValidator::has_valid_format( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'That is not a Backoffice Key. It looks like 0000-0000-0000-0000.', 'ifthenpay-payments-for-amelia' ) ) );
		}

		try {
			KeyValidator::verify_remote( $key );
		} catch ( CredentialException $e ) {
			wp_send_json_error( array( 'message' => __( 'ifthenpay does not recognise that Backoffice Key.', 'ifthenpay-payments-for-amelia' ) ) );
		} catch ( TransportException $e ) {
			// Says nothing about the key, so let it through and let the gateway fetch decide.
			unset( $e );
		}

		GatewayDataset::invalidate( $key );
		$dataset = GatewayDataset::get( $key );
		if ( null === $dataset ) {
			wp_send_json_error( array( 'message' => __( 'I could not reach ifthenpay. Try again in a moment.', 'ifthenpay-payments-for-amelia' ) ) );
		}
		if ( array() === $dataset['gatewaykeys'] ) {
			wp_send_json_error( array( 'message' => __( 'This Backoffice Key has no Gateway Key yet. Create one in your ifthenpay Backoffice first.', 'ifthenpay-payments-for-amelia' ) ) );
		}

		wp_send_json_success( array( 'gatewaykeys' => $dataset['gatewaykeys'] ) );
	}

	/**
	 * Saves the connection and registers the callback.
	 *
	 * @return void
	 */
	public function ajax_connect(): void {
		$this->guard_ajax();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard_ajax().
		$key     = isset( $_POST['backoffice_key'] ) ? sanitize_text_field( wp_unslash( $_POST['backoffice_key'] ) ) : '';
		$gateway = isset( $_POST['gateway_key'] ) ? sanitize_text_field( wp_unslash( $_POST['gateway_key'] ) ) : '';
		// phpcs:enable

		$dataset = KeyValidator::has_valid_format( $key ) ? GatewayDataset::get( $key ) : null;
		if ( null === $dataset || ! isset( $dataset['gatewaykeys'][ $gateway ] ) ) {
			wp_send_json_error( array( 'message' => __( 'That Gateway Key does not belong to this Backoffice Key.', 'ifthenpay-payments-for-amelia' ) ) );
		}

		$changed = Settings::get( 'gateway_key' ) !== $gateway;
		Settings::update(
			array(
				'backoffice_key' => $key,
				'gateway_key'    => $gateway,
				// A new gateway key has different methods, so the old picks no longer apply.
				'pbl_methods'    => $changed ? array() : Settings::get( 'pbl_methods' ),
			)
		);
		CallbackRegistration::register( $gateway );

		wp_send_json_success();
	}

	/**
	 * Asks ifthenpay support to activate a method on the connected Gateway Key.
	 *
	 * @return void
	 */
	public function ajax_request_activation(): void {
		$this->guard_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard_ajax().
		$code = isset( $_POST['entity'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['entity'] ) ) ) : '';
		if ( ! Settings::is_connected() || ! in_array( $code, array( 'MB', 'MBWAY', 'PAYSHOP', 'PIX' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Missing method or Gateway Key.', 'ifthenpay-payments-for-amelia' ) ), 400 );
		}

		$result = ActivationRequest::send( $code );
		if ( 'cooldown' === $result ) {
			wp_send_json_error( array( 'message' => __( 'An activation request for this method was already sent in the last 24 hours.', 'ifthenpay-payments-for-amelia' ) ), 429 );
		}
		if ( 'sent' !== $result ) {
			wp_send_json_error( array( 'message' => __( 'I could not send the request. Check that this site can send email, then try again.', 'ifthenpay-payments-for-amelia' ) ), 500 );
		}

		wp_send_json_success();
	}

	/**
	 * Forgets the connection.
	 *
	 * @return void
	 */
	public function ajax_disconnect(): void {
		$this->guard_ajax();

		Settings::update(
			array(
				'backoffice_key' => '',
				'gateway_key'    => '',
				'pbl_methods'    => array(),
			)
		);

		wp_send_json_success();
	}

	/**
	 * Cancels every unpaid ifthenpay booking and frees its slot.
	 *
	 * @return void
	 */
	public function handle_release(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'ifthenpay-payments-for-amelia' ), 403 );
		}
		check_admin_referer( 'iftp_am_release' );

		$released = 0;
		foreach ( ( new TransactionRepository() )->find_pending() as $row ) {
			if ( Settler::cancel( (int) $row['id'], 'manual' ) ) {
				++$released;
			}
		}

		wp_safe_redirect( add_query_arg( 'iftp_am_released', $released, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Capability and nonce check shared by the AJAX handlers.
	 *
	 * @return void
	 */
	private function guard_ajax(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'ifthenpay-payments-for-amelia' ) ), 403 );
		}
		check_ajax_referer( 'iftp_am_admin', 'nonce' );
	}
}
