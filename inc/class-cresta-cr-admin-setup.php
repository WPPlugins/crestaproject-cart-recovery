<?php
/**
 * The guided setup (&view=setup&step=…): four short steps, then the plugin turns on.
 *
 * 1. Sender: name and address (empty: those of WooCommerce), a test email to the administrator, and a
 *    warning when no SMTP plugin is active.
 * 2. Privacy: notice (preselected) or checkbox, each shown as the customer sees it.
 * 3. Emails: how many (1 to 5, more later in Sequence), when, and which ones carry the coupon, with its
 *    value and validity. The share of the orders of the store placed on a later visit explains why the
 *    coupon is suggested only in the last email (Cresta_CR_Return_Rate).
 * 4. Turn on: a summary, then setup_done and enabled.
 *
 * Every step saves its choices when it moves on: leaving halfway keeps them. Until the last step the
 * plugin saves no cart. The setup opens by itself once, on the first activation, and can be run again.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The guided setup.
 */
final class Cresta_CR_Admin_Setup {

	/**
	 * Steps, in order.
	 */
	const STEPS = array( 'sender', 'privacy', 'sequence', 'activate' );

	/**
	 * Most emails the setup offers: more are added in Sequence.
	 */
	const MAX_EMAILS = 5;

	/**
	 * From this share of orders placed on a later visit, "many customers come back on their own".
	 */
	const MANY_RETURN = 0.2;

	/**
	 * The plugin, for its objects.
	 *
	 * @var Cresta_Cart_Recovery
	 */
	private $plugin;

	/**
	 * Views of the sequence, for the example cart of the test email.
	 *
	 * @var Cresta_CR_Admin_Sequence
	 */
	private $sequence;

	/**
	 * Notice shown without a redirect: type and text.
	 *
	 * @var array|null
	 */
	private $notice = null;

	/**
	 * Errors of the fields: field => message.
	 *
	 * @var array
	 */
	private $errors = array();

	/**
	 * Values as sent, when the step is shown again (errors, test email).
	 *
	 * @var array|null
	 */
	private $posted = null;

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_Cart_Recovery     $plugin   The plugin.
	 * @param Cresta_CR_Admin_Sequence $sequence Views of the sequence.
	 */
	public function __construct( Cresta_Cart_Recovery $plugin, Cresta_CR_Admin_Sequence $sequence ) {
		$this->plugin   = $plugin;
		$this->sequence = $sequence;
	}

	/**
	 * URL of a step.
	 *
	 * @since  1.0.0
	 * @param string $step Step.
	 * @param array  $args More query arguments.
	 * @return string
	 */
	public static function url( $step = 'sender', array $args = array() ) {
		return Cresta_CR_Admin::url(
			array_merge(
				array(
					'view' => 'setup',
					'step' => $step,
				),
				$args
			)
		);
	}

	/**
	 * Whether the setup was completed.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function done() {
		return (bool) $this->plugin->settings()->get( 'setup_done' );
	}

	/**
	 * Open the setup on the first admin page after the first activation. Not when several plugins were
	 * activated together; AJAX requests and users who cannot manage the store do not use it up.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function maybe_redirect() {
		// AJAX (the heartbeat of another admin tab) and users who cannot run the setup leave it for the
		// next real page of someone who can.
		if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_woocommerce' ) || ! get_transient( Cresta_CR_Install::SETUP_REDIRECT ) ) {
			return;
		}
		delete_transient( Cresta_CR_Install::SETUP_REDIRECT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads how the plugin was activated.
		if ( isset( $_GET['activate-multi'] ) || $this->done() ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Until the setup is done: a notice on the plugins screen and on the screen of the plugin.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function admin_notice() {
		if ( $this->done() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the view.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$ours = $screen && false !== strpos( (string) $screen->id, Cresta_CR_Admin::SLUG );
		if ( ! $screen || ( 'plugins' !== $screen->id && ! $ours ) || ( $ours && 'setup' === $view ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s <a class="button button-primary" href="%3$s">%4$s</a></p></div>',
			esc_html__( 'CrestaProject Cart Recovery is waiting for its setup.', 'crestaproject-cart-recovery' ),
			esc_html__( 'Four short steps: sender, privacy, emails, on. Until then no cart is saved.', 'crestaproject-cart-recovery' ),
			esc_url( self::url() ),
			esc_html__( 'Start the setup', 'crestaproject-cart-recovery' )
		);
	}

	/**
	 * Save a step, before the page is printed.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked right below.
		if ( ! isset( $_POST['cresta_cr_setup'] ) ) {
			return;
		}
		check_admin_referer( 'cresta_cr_setup' );
		$step   = sanitize_key( wp_unslash( $_POST['cresta_cr_setup'] ) );
		$action = isset( $_POST['setup_action'] ) ? sanitize_key( wp_unslash( $_POST['setup_action'] ) ) : 'next';
		// phpcs:enable
		switch ( $step ) {
			case 'sender':
				$this->save_sender( $action );
				break;
			case 'privacy':
				$this->save_privacy();
				break;
			case 'sequence':
				$this->save_sequence();
				break;
			case 'activate':
				$this->plugin->settings()->update(
					array(
						'setup_done' => true,
						'enabled'    => true,
					)
				);
				$this->redirect( Cresta_CR_Admin::url( array( 'message' => 'setup_done' ) ) );
				break;
		}
	}

	/**
	 * Print the current step.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render() {
		$step = $this->current_step();
		?>
		<div class="cresta-cr-setup">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Guided setup', 'crestaproject-cart-recovery' ); ?></h1>
			<hr class="wp-header-end">
			<?php
			$this->render_progress( $step );
			if ( $this->notice ) {
				Cresta_CR_Admin::notice( $this->notice[0], $this->notice[1] );
			}
			?>
			<form method="post" action="<?php echo esc_url( self::url( $step ) ); ?>" class="cresta-cr-setup__card">
				<?php wp_nonce_field( 'cresta_cr_setup' ); ?>
				<input type="hidden" name="cresta_cr_setup" value="<?php echo esc_attr( $step ); ?>">
				<?php
				switch ( $step ) {
					case 'privacy':
						$this->render_privacy();
						break;
					case 'sequence':
						$this->render_sequence();
						break;
					case 'activate':
						$this->render_activate();
						break;
					default:
						$this->render_sender();
				}
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * The step in the address, the first one when unknown.
	 *
	 * @return string
	 */
	private function current_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the step.
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		return in_array( $step, self::STEPS, true ) ? $step : self::STEPS[0];
	}

	/**
	 * The four steps on top: done, current, next.
	 *
	 * @param string $current Current step.
	 * @return void
	 */
	private function render_progress( $current ) {
		$names = array(
			'sender'   => __( 'Sender', 'crestaproject-cart-recovery' ),
			'privacy'  => __( 'Privacy', 'crestaproject-cart-recovery' ),
			'sequence' => __( 'Emails', 'crestaproject-cart-recovery' ),
			'activate' => __( 'Turn on', 'crestaproject-cart-recovery' ),
		);
		$index = array_search( $current, self::STEPS, true );
		echo '<ol class="cresta-cr-setup__steps">';
		foreach ( self::STEPS as $i => $step ) {
			$state = $i < $index ? 'is-done' : ( $i === $index ? 'is-current' : '' );
			$label = '<span class="cresta-cr-setup__number">' . ( $i + 1 ) . '</span> ' . esc_html( $names[ $step ] );
			printf(
				'<li class="%1$s"%2$s>%3$s</li>',
				esc_attr( $state ),
				$i === $index ? ' aria-current="step"' : '',
				$i < $index ? '<a href="' . esc_url( self::url( $step ) ) . '">' . $label . '</a>' : $label // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- number and escaped name.
			);
		}
		echo '</ol>';
	}

	/**
	 * Step 1: sender and test email.
	 *
	 * @return void
	 */
	private function render_sender() {
		$s        = null !== $this->posted ? $this->posted : $this->plugin->settings()->all();
		$wc_name  = (string) get_option( 'woocommerce_email_from_name' );
		$wc_email = (string) get_option( 'woocommerce_email_from_address' );
		?>
		<h2><?php esc_html_e( 'Who sends the reminders', 'crestaproject-cart-recovery' ); ?></h2>
		<p class="cresta-cr-setup__intro">
			<?php
			/* translators: 1: sender name of WooCommerce, 2: sender address of WooCommerce */
			echo esc_html( sprintf( __( 'The reminders use the email design of WooCommerce. Leave these empty to send them as %1$s <%2$s>, like the other emails of the store.', 'crestaproject-cart-recovery' ), $wc_name, $wc_email ) );
			?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cresta-cr-sender-name"><?php esc_html_e( 'Sender name', 'crestaproject-cart-recovery' ); ?></label></th>
				<td><input type="text" class="regular-text" id="cresta-cr-sender-name" name="sender_name" maxlength="<?php echo esc_attr( (string) Cresta_CR_Settings::SENDER_LENGTH ); ?>" value="<?php echo esc_attr( $s['sender_name'] ); ?>" placeholder="<?php echo esc_attr( $wc_name ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-sender-email"><?php esc_html_e( 'Sender address', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="email" class="regular-text" id="cresta-cr-sender-email" name="sender_email" value="<?php echo esc_attr( $s['sender_email'] ); ?>" placeholder="<?php echo esc_attr( $wc_email ); ?>"<?php echo isset( $this->errors['sender_email'] ) ? ' aria-invalid="true" aria-describedby="cresta-cr-error-sender_email"' : ''; ?>>
					<?php if ( isset( $this->errors['sender_email'] ) ) : ?>
						<p class="cresta-cr-field-error" id="cresta-cr-error-sender_email"><?php echo esc_html( $this->errors['sender_email'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php if ( self::smtp_detected() ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'The emails of this site go through an SMTP service: good, reminders reach the inbox more often.', 'crestaproject-cart-recovery' ); ?></p></div>
		<?php else : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'No SMTP plugin found. Emails sent straight from the server often end up in spam: an SMTP plugin, with the account of your email provider, fixes that. Send a test and look where it lands.', 'crestaproject-cart-recovery' ); ?></p></div>
		<?php endif; ?>
		<div class="cresta-cr-setup__nav">
			<span></span>
			<span class="cresta-cr-setup__buttons">
				<button type="submit" class="button" name="setup_action" value="test">
					<?php
					/* translators: %s: email address of the administrator */
					echo esc_html( sprintf( __( 'Send a test to %s', 'crestaproject-cart-recovery' ), wp_get_current_user()->user_email ) );
					?>
				</button>
				<button type="submit" class="button button-primary" name="setup_action" value="next"><?php esc_html_e( 'Continue', 'crestaproject-cart-recovery' ); ?></button>
			</span>
		</div>
		<?php
	}

	/**
	 * Step 2: notice or checkbox, as the customer sees them.
	 *
	 * @return void
	 */
	private function render_privacy() {
		$mode  = $this->plugin->settings()->get( 'privacy_mode' );
		$texts = $this->plugin->capture()->texts();
		?>
		<h2><?php esc_html_e( 'How customers are told', 'crestaproject-cart-recovery' ); ?></h2>
		<p class="cresta-cr-setup__intro"><?php esc_html_e( 'A line under the email field at checkout says that the cart is saved. Ask your legal advisor which one fits your store; you can change it and its text in Settings.', 'crestaproject-cart-recovery' ); ?></p>
		<div class="cresta-cr-setup__choices">
			<label class="cresta-cr-setup__choice">
				<input type="radio" name="privacy_mode" value="notice" <?php checked( $mode, 'notice' ); ?>>
				<span class="cresta-cr-setup__choice-title"><?php esc_html_e( 'Notice', 'crestaproject-cart-recovery' ); ?></span>
				<span class="cresta-cr-setup__choice-text"><?php esc_html_e( 'The cart is saved unless the customer clicks "Don\'t remember me".', 'crestaproject-cart-recovery' ); ?></span>
				<span class="cresta-cr-setup__mock" aria-hidden="true">
					<span class="cresta-cr-setup__mock-field">anna@example.com</span>
					<span class="cresta-cr-setup__mock-line"><?php echo esc_html( $texts['notice'] ); ?> <u><?php echo esc_html( $texts['forget'] ); ?></u></span>
				</span>
			</label>
			<label class="cresta-cr-setup__choice">
				<input type="radio" name="privacy_mode" value="optin" <?php checked( $mode, 'optin' ); ?>>
				<span class="cresta-cr-setup__choice-title"><?php esc_html_e( 'Checkbox', 'crestaproject-cart-recovery' ); ?></span>
				<span class="cresta-cr-setup__choice-text"><?php esc_html_e( 'The cart is saved only if the customer ticks the box: fewer carts, the most careful choice.', 'crestaproject-cart-recovery' ); ?></span>
				<span class="cresta-cr-setup__mock" aria-hidden="true">
					<span class="cresta-cr-setup__mock-field">anna@example.com</span>
					<span class="cresta-cr-setup__mock-line"><span class="cresta-cr-setup__mock-box"></span> <?php echo esc_html( $texts['optin'] ); ?></span>
				</span>
			</label>
		</div>
		<div class="cresta-cr-setup__nav">
			<a href="<?php echo esc_url( self::url( 'sender' ) ); ?>">&larr; <?php esc_html_e( 'Back', 'crestaproject-cart-recovery' ); ?></a>
			<button type="submit" class="button button-primary" name="setup_action" value="next"><?php esc_html_e( 'Continue', 'crestaproject-cart-recovery' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Step 3: how many emails, when, with the coupon.
	 *
	 * @return void
	 */
	private function render_sequence() {
		$flow   = $this->plugin->flows()->first( 'cart' );
		$rows   = null !== $this->posted ? $this->posted['rows'] : $this->rows( $flow );
		$count  = count( $rows );
		$coupon = null !== $this->posted ? $this->posted['coupon'] : ( $flow ? $flow['coupon'] : Cresta_CR_Flow::default_coupon() );
		$rate   = $this->return_rate();
		?>
		<h2><?php esc_html_e( 'How many emails?', 'crestaproject-cart-recovery' ); ?></h2>
		<p class="cresta-cr-setup__intro"><?php esc_html_e( 'Each email has its texts already written: a reminder first, help in between, a last reminder at the end. Delays count from the abandonment of the cart.', 'crestaproject-cart-recovery' ); ?></p>
		<nav class="cresta-cr-periods cresta-cr-setup__count" aria-label="<?php esc_attr_e( 'Number of emails', 'crestaproject-cart-recovery' ); ?>">
			<?php for ( $n = 1; $n <= self::MAX_EMAILS; $n++ ) : ?>
				<a href="<?php echo esc_url( self::url( 'sequence', array( 'count' => $n ) ) ); ?>"<?php echo $n === $count ? ' class="is-current" aria-current="true"' : ''; ?>><?php echo esc_html( (string) $n ); ?></a>
			<?php endfor; ?>
		</nav>
		<input type="hidden" name="count" value="<?php echo esc_attr( (string) $count ); ?>">
		<div class="notice notice-info inline cresta-cr-setup__rate"><p><?php echo esc_html( $this->rate_text( $rate ) ); ?></p></div>
		<?php if ( isset( $this->errors['delays'] ) ) : ?>
			<p class="cresta-cr-field-error"><?php echo esc_html( $this->errors['delays'] ); ?></p>
		<?php endif; ?>
		<table class="widefat cresta-cr-steps cresta-cr-setup__emails">
			<tbody>
			<?php foreach ( $rows as $i => $row ) : ?>
				<tr>
					<th scope="row" class="cresta-cr-steps__name">
						<?php
						/* translators: %d: place of the email in the sequence */
						echo esc_html( sprintf( __( 'Email %d', 'crestaproject-cart-recovery' ), $i + 1 ) );
						?>
					</th>
					<td class="cresta-cr-delay">
						<label class="screen-reader-text" for="<?php echo esc_attr( 'cresta-cr-delay-' . $i ); ?>"><?php esc_html_e( 'Delay', 'crestaproject-cart-recovery' ); ?></label>
						<input type="number" min="0" step="1" class="small-text" id="<?php echo esc_attr( 'cresta-cr-delay-' . $i ); ?>" name="delay_value[<?php echo esc_attr( (string) $i ); ?>]" value="<?php echo esc_attr( (string) $row['value'] ); ?>"<?php echo isset( $this->errors['delays'] ) ? ' aria-invalid="true"' : ''; ?>>
						<label class="screen-reader-text" for="<?php echo esc_attr( 'cresta-cr-unit-' . $i ); ?>"><?php esc_html_e( 'Unit', 'crestaproject-cart-recovery' ); ?></label>
						<select id="<?php echo esc_attr( 'cresta-cr-unit-' . $i ); ?>" name="delay_unit[<?php echo esc_attr( (string) $i ); ?>]">
							<option value="minutes" <?php selected( $row['unit'], 'minutes' ); ?>><?php esc_html_e( 'minutes', 'crestaproject-cart-recovery' ); ?></option>
							<option value="hours" <?php selected( $row['unit'], 'hours' ); ?>><?php esc_html_e( 'hours', 'crestaproject-cart-recovery' ); ?></option>
							<option value="days" <?php selected( $row['unit'], 'days' ); ?>><?php esc_html_e( 'days', 'crestaproject-cart-recovery' ); ?></option>
						</select>
						<?php esc_html_e( 'after the abandonment', 'crestaproject-cart-recovery' ); ?>
					</td>
					<td class="cresta-cr-setup__coupon">
						<label><input type="checkbox" name="coupon_email[<?php echo esc_attr( (string) $i ); ?>]" value="1" <?php checked( $row['coupon'] ); ?>> <?php esc_html_e( 'Coupon', 'crestaproject-cart-recovery' ); ?></label>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'More than five emails, or other texts? Change everything later in Sequence.', 'crestaproject-cart-recovery' ); ?></p>
		<h3><?php esc_html_e( 'The coupon', 'crestaproject-cart-recovery' ); ?></h3>
		<p class="cresta-cr-setup__coupon-fields">
			<label for="cresta-cr-coupon-amount"><?php esc_html_e( 'Discount', 'crestaproject-cart-recovery' ); ?></label>
			<input type="text" inputmode="decimal" class="small-text" id="cresta-cr-coupon-amount" name="coupon_amount" value="<?php echo esc_attr( wc_format_localized_decimal( $coupon['amount'] ) ); ?>">
			<label for="cresta-cr-coupon-type" class="screen-reader-text"><?php esc_html_e( 'Type of discount', 'crestaproject-cart-recovery' ); ?></label>
			<select id="cresta-cr-coupon-type" name="coupon_type">
				<option value="percent" <?php selected( $coupon['type'], 'percent' ); ?>><?php esc_html_e( '% off the cart', 'crestaproject-cart-recovery' ); ?></option>
				<option value="fixed_cart" <?php selected( $coupon['type'], 'fixed_cart' ); ?>>
					<?php
					/* translators: %s: currency symbol */
					echo esc_html( sprintf( __( '%s off the cart', 'crestaproject-cart-recovery' ), html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ) );
					?>
				</option>
			</select>
			<label for="cresta-cr-coupon-days"><?php esc_html_e( 'valid for', 'crestaproject-cart-recovery' ); ?></label>
			<input type="number" min="1" max="365" class="small-text" id="cresta-cr-coupon-days" name="coupon_days" value="<?php echo esc_attr( (string) $coupon['days'] ); ?>">
			<?php esc_html_e( 'days from each email that shows it', 'crestaproject-cart-recovery' ); ?>
		</p>
		<div class="cresta-cr-setup__nav">
			<a href="<?php echo esc_url( self::url( 'privacy' ) ); ?>">&larr; <?php esc_html_e( 'Back', 'crestaproject-cart-recovery' ); ?></a>
			<button type="submit" class="button button-primary" name="setup_action" value="next"><?php esc_html_e( 'Continue', 'crestaproject-cart-recovery' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Step 4: summary and the button that turns the plugin on.
	 *
	 * @return void
	 */
	private function render_activate() {
		$s      = $this->plugin->settings()->all();
		$flow   = $this->plugin->flows()->first( 'cart' );
		$steps  = $flow ? $flow['steps'] : array();
		$name   = '' !== $s['sender_name'] ? $s['sender_name'] : (string) get_option( 'woocommerce_email_from_name' );
		$email  = '' !== $s['sender_email'] ? $s['sender_email'] : (string) get_option( 'woocommerce_email_from_address' );
		$when   = array();
		$coupon = array();
		foreach ( $steps as $i => $step ) {
			if ( $step['enabled'] ) {
				$when[] = Cresta_CR_Admin_Sequence::delay_text( $step['delay_minutes'] );
				if ( $step['include_coupon'] ) {
					/* translators: %d: place of the email in the sequence */
					$coupon[] = sprintf( __( 'Email %d', 'crestaproject-cart-recovery' ), $i + 1 );
				}
			}
		}
		?>
		<h2><?php esc_html_e( 'Ready to start', 'crestaproject-cart-recovery' ); ?></h2>
		<dl class="cresta-cr-details cresta-cr-setup__summary">
			<dt><?php esc_html_e( 'Sender', 'crestaproject-cart-recovery' ); ?></dt>
			<dd><?php echo esc_html( $name . ' <' . $email . '>' ); ?> <a href="<?php echo esc_url( self::url( 'sender' ) ); ?>"><?php esc_html_e( 'Change', 'crestaproject-cart-recovery' ); ?></a></dd>
			<dt><?php esc_html_e( 'At checkout', 'crestaproject-cart-recovery' ); ?></dt>
			<dd><?php echo esc_html( 'optin' === $s['privacy_mode'] ? __( 'Checkbox', 'crestaproject-cart-recovery' ) : __( 'Notice, with "Don\'t remember me"', 'crestaproject-cart-recovery' ) ); ?> <a href="<?php echo esc_url( self::url( 'privacy' ) ); ?>"><?php esc_html_e( 'Change', 'crestaproject-cart-recovery' ); ?></a></dd>
			<dt><?php esc_html_e( 'Emails', 'crestaproject-cart-recovery' ); ?></dt>
			<dd>
				<?php
				echo $when ? esc_html( implode( '; ', $when ) ) : esc_html__( 'None yet', 'crestaproject-cart-recovery' );
				?>
				<a href="<?php echo esc_url( self::url( 'sequence' ) ); ?>"><?php esc_html_e( 'Change', 'crestaproject-cart-recovery' ); ?></a>
			</dd>
			<dt><?php esc_html_e( 'Coupon', 'crestaproject-cart-recovery' ); ?></dt>
			<dd>
				<?php
				echo esc_html(
					$coupon && $flow
						/* translators: 1: coupon in words, 2: emails that carry it */
						? sprintf( __( '%1$s In: %2$s.', 'crestaproject-cart-recovery' ), Cresta_CR_Admin_Sequence::coupon_summary( $flow['coupon'] ), implode( ', ', $coupon ) )
						: __( 'No email carries the coupon', 'crestaproject-cart-recovery' )
				);
				?>
			</dd>
		</dl>
		<h3><?php esc_html_e( 'What happens now', 'crestaproject-cart-recovery' ); ?></h3>
		<ul class="cresta-cr-setup__next">
			<li><?php esc_html_e( 'A cart is saved when a customer types their email at checkout.', 'crestaproject-cart-recovery' ); ?></li>
			<li>
				<?php
				/* translators: %d: minutes without activity */
				echo esc_html( sprintf( __( 'After %d minutes without activity it counts as abandoned; the emails follow at their delays.', 'crestaproject-cart-recovery' ), (int) $s['abandon_after'] ) );
				?>
			</li>
			<li><?php esc_html_e( 'An order, an unsubscription or an emptied cart stops the emails at once.', 'crestaproject-cart-recovery' ); ?></li>
			<li><?php esc_html_e( 'Carts, numbers and history are in Carts; texts in Sequence; everything else in Settings.', 'crestaproject-cart-recovery' ); ?></li>
		</ul>
		<div class="cresta-cr-setup__nav">
			<a href="<?php echo esc_url( self::url( 'sequence' ) ); ?>">&larr; <?php esc_html_e( 'Back', 'crestaproject-cart-recovery' ); ?></a>
			<button type="submit" class="button button-primary button-hero" name="setup_action" value="next"<?php disabled( ! $when ); ?>><?php esc_html_e( 'Turn on Cart Recovery', 'crestaproject-cart-recovery' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Rows of step 3: the count in the address, else the sequence of the store, else three emails.
	 *
	 * @param array|null $flow Flow of the store.
	 * @return array[] value, unit, coupon.
	 */
	private function rows( $flow ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the number of rows.
		$count = isset( $_GET['count'] ) ? max( 1, min( self::MAX_EMAILS, absint( $_GET['count'] ) ) ) : 0;
		$steps = $flow ? $flow['steps'] : array();
		if ( $steps && ( 0 === $count || count( $steps ) === $count ) ) {
			$rows = array();
			foreach ( $steps as $step ) {
				list( $value, $unit ) = Cresta_CR_Admin_Sequence::split_delay( $step['delay_minutes'] );
				$rows[]               = array(
					'value'  => $value,
					'unit'   => $unit,
					'coupon' => (bool) $step['include_coupon'],
				);
			}
			return $rows;
		}
		$count = $count ? $count : 3;
		$rows  = array();
		foreach ( Cresta_CR_Flow::preset_delays( $count ) as $i => $delay ) {
			list( $value, $unit ) = Cresta_CR_Admin_Sequence::split_delay( $delay );
			$rows[]               = array(
				'value'  => $value,
				'unit'   => $unit,
				'coupon' => $count - 1 === $i,
			);
		}
		return $rows;
	}

	/**
	 * Save step 1, or send its test email.
	 *
	 * @param string $action next or test.
	 * @return void
	 */
	private function save_sender( $action ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$input = array(
			'sender_name'  => isset( $_POST['sender_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['sender_name'] ) ) ) : '',
			'sender_email' => isset( $_POST['sender_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['sender_email'] ) ) ) : '',
		);
		// phpcs:enable
		if ( '' !== $input['sender_email'] && ! is_email( $input['sender_email'] ) ) {
			$this->posted                 = array_merge( $this->plugin->settings()->all(), $input );
			$this->errors['sender_email'] = __( 'This is not an email address.', 'crestaproject-cart-recovery' );
			return;
		}
		$this->plugin->settings()->update( $input );
		if ( 'test' !== $action ) {
			$this->redirect( self::url( 'privacy' ) );
		}

		list( $cart ) = $this->sequence->preview_cart();
		$steps        = Cresta_CR_Email_Texts::default_steps( 1 );
		$flow         = array(
			'id'     => 0,
			'steps'  => $steps,
			'coupon' => Cresta_CR_Flow::default_coupon(),
		);
		$to           = wp_get_current_user()->user_email;
		$error        = $this->plugin->email()->send_test( $cart, $steps[0], $flow, $to );
		$this->notice = '' === $error
			/* translators: %s: email address */
			? array( 'success', sprintf( __( 'Test sent to %s: check that it arrived, and not in spam.', 'crestaproject-cart-recovery' ), $to ) )
			/* translators: %s: error of the mailer */
			: array( 'error', sprintf( __( 'The test could not be sent: %s. Check the email settings of the site (an SMTP plugin helps).', 'crestaproject-cart-recovery' ), $error ) );
	}

	/**
	 * Save step 2.
	 *
	 * @return void
	 */
	private function save_privacy() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		$mode = isset( $_POST['privacy_mode'] ) ? sanitize_key( wp_unslash( $_POST['privacy_mode'] ) ) : '';
		$this->plugin->settings()->update( array( 'privacy_mode' => $mode ) );
		$this->redirect( self::url( 'sequence' ) );
	}

	/**
	 * Save step 3: the sequence of the store. With the same number of emails its texts stay; with
	 * another number the emails are written again, by position.
	 *
	 * @return void
	 */
	private function save_sequence() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$count  = isset( $_POST['count'] ) ? max( 1, min( self::MAX_EMAILS, absint( $_POST['count'] ) ) ) : 3;
		$values = isset( $_POST['delay_value'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['delay_value'] ) ) : array();
		$units  = isset( $_POST['delay_unit'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['delay_unit'] ) ) : array();
		$ticks  = isset( $_POST['coupon_email'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['coupon_email'] ) ) : array();
		$coupon = Cresta_CR_Flow::sanitize_coupon(
			array(
				'type'   => isset( $_POST['coupon_type'] ) ? sanitize_key( wp_unslash( $_POST['coupon_type'] ) ) : '',
				'amount' => isset( $_POST['coupon_amount'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['coupon_amount'] ) ) ) : '',
				'days'   => isset( $_POST['coupon_days'] ) ? absint( $_POST['coupon_days'] ) : 0,
			)
		);
		// phpcs:enable

		$rows = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$unit   = isset( $units[ $i ] ) && isset( Cresta_CR_Admin_Sequence::UNITS[ $units[ $i ] ] ) ? $units[ $i ] : 'hours';
			$value  = isset( $values[ $i ] ) && preg_match( '/^\d+$/', $values[ $i ] ) ? (int) $values[ $i ] : -1;
			$rows[] = array(
				'value'   => max( 0, $value ),
				'unit'    => $unit,
				'coupon'  => ! empty( $ticks[ $i ] ),
				'minutes' => $value < 0 ? -1 : min( Cresta_CR_Flow::MAX_DELAY, $value * Cresta_CR_Admin_Sequence::UNITS[ $unit ] ),
			);
		}
		$minutes = array_column( $rows, 'minutes' );
		if ( in_array( -1, $minutes, true ) || count( array_unique( $minutes ) ) !== count( $minutes ) ) {
			$this->posted           = array(
				'rows'   => $rows,
				'coupon' => $coupon,
			);
			$this->errors['delays'] = __( 'Each email needs its own delay, a whole number: two emails cannot leave at the same time.', 'crestaproject-cart-recovery' );
			return;
		}

		// Emails in sending order, so the texts by position (reminder, help, last) land where they belong.
		usort(
			$rows,
			function ( $a, $b ) {
				return $a['minutes'] - $b['minutes'];
			}
		);
		$flows = $this->plugin->flows();
		$flow  = $flows->first( 'cart' );
		$steps = $flow && count( $flow['steps'] ) === $count ? $flow['steps'] : Cresta_CR_Email_Texts::default_steps( $count );
		foreach ( $rows as $i => $row ) {
			$steps[ $i ]['delay_minutes']  = $row['minutes'];
			$steps[ $i ]['include_coupon'] = $row['coupon'];
			$steps[ $i ]['enabled']        = true;
		}
		$data = array(
			'steps'  => $steps,
			'coupon' => $coupon,
		);
		if ( $flow ) {
			$flows->update( $flow['id'], array_merge( $data, array( 'status' => Cresta_CR_Flows::STATUS_ACTIVE ) ) );
		} else {
			$flows->create( array_merge( $data, array( 'name' => __( 'Abandoned carts', 'crestaproject-cart-recovery' ) ) ) );
		}
		$this->redirect( self::url( 'activate' ) );
	}

	/**
	 * Share of the recent paid orders placed on a later visit.
	 *
	 * @return array See Cresta_CR_Return_Rate::analyze().
	 */
	private function return_rate() {
		$counts = array();
		foreach ( wc_get_orders(
			array(
				'status'  => Cresta_CR_Orders::paid_statuses(),
				'type'    => 'shop_order',
				'limit'   => 200,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		) as $order ) {
			$counts[] = $order->get_meta( '_wc_order_attribution_session_count' );
		}
		return Cresta_CR_Return_Rate::analyze( $counts );
	}

	/**
	 * What the share of returning customers means for the coupon.
	 *
	 * @param array $rate See Cresta_CR_Return_Rate::analyze().
	 * @return string
	 */
	private function rate_text( array $rate ) {
		if ( $rate['enough'] && $rate['share'] >= self::MANY_RETURN ) {
			/* translators: %d: percentage of orders */
			return sprintf( __( '%d%% of your recent orders came on a later visit: many customers come back on their own. That is why the coupon is suggested only in the last email: the first ones remind, the last one convinces.', 'crestaproject-cart-recovery' ), (int) round( 100 * $rate['share'] ) );
		}
		if ( $rate['enough'] ) {
			/* translators: %d: percentage of orders */
			return sprintf( __( 'Only %d%% of your recent orders came on a later visit: few customers come back on their own, so the reminders matter here. The coupon in the last email keeps the discount for those who need a push, without giving it to everyone.', 'crestaproject-cart-recovery' ), (int) round( 100 * $rate['share'] ) );
		}
		if ( $rate['orders'] > 0 ) {
			/* translators: %d: number of orders */
			return sprintf( _n( 'Only %d recent order says how many visits it took: too few to tell how many customers come back on their own. The standard delays and the coupon in the last email are a good start.', 'Only %d recent orders say how many visits they took: too few to tell how many customers come back on their own. The standard delays and the coupon in the last email are a good start.', $rate['orders'], 'crestaproject-cart-recovery' ), $rate['orders'] );
		}
		return __( 'Your orders do not say yet how many visits they took (the order attribution of WooCommerce may be off, or blocked by the cookie banner). The standard delays and the coupon in the last email are a good start.', 'crestaproject-cart-recovery' );
	}

	/**
	 * Whether the emails of the site go through an SMTP service: a plugin replaces wp_mail() or
	 * configures the mailer.
	 *
	 * @return bool
	 */
	private static function smtp_detected() {
		$found = (bool) has_action( 'phpmailer_init' );
		if ( ! $found && function_exists( 'wp_mail' ) ) {
			$file  = ( new ReflectionFunction( 'wp_mail' ) )->getFileName();
			$found = $file && false === strpos( wp_normalize_path( $file ), wp_normalize_path( ABSPATH . WPINC ) );
		}
		/**
		 * Filters whether the site sends its emails through an SMTP service, for the guided setup.
		 *
		 * @since 1.0.0
		 * @param bool $found Whether a known way was found.
		 */
		return (bool) apply_filters( 'cresta_cr_smtp_detected', $found );
	}

	/**
	 * Redirect and stop.
	 *
	 * @param string $url Destination.
	 * @return void
	 */
	private function redirect( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
