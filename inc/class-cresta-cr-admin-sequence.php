<?php
/**
 * The sequence on the admin screen: the emails of the flow and the coupon they may carry.
 *
 * - Sequence (&view=sequence): the steps in sending order (when, subject, coupon box ticked right there),
 *   with Add email, Edit, Duplicate, Delete, and the panel of the coupon of the sequence. One form: every
 *   button saves the ticks and the coupon first, so nothing typed is lost.
 * - Email (&view=step&step={id}): the editor of a step in panels (When · Subject and preview text ·
 *   Content · Coupon, then the sections of other plugins), with the preview always on the page,
 *   "Update preview" for the unsaved texts and a test sent to the administrator.
 *
 * The preview and the test use the most recent cart with products (or an example one), as a copy whose
 * links lead nowhere: clicking them never touches a real cart. Nothing is recorded on any cart.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sequence on the admin screen.
 */
final class Cresta_CR_Admin_Sequence {

	/**
	 * Units of a delay, in minutes.
	 */
	const UNITS = array(
		'minutes' => 1,
		'hours'   => 60,
		'days'    => 1440,
	);

	/**
	 * The plugin, for its objects.
	 *
	 * @var Cresta_Cart_Recovery
	 */
	private $plugin;

	/**
	 * The step as sent by the editor, when the page shows it again without saving (preview, test, errors).
	 *
	 * @var array|null
	 */
	private $posted = null;

	/**
	 * Errors of the step as sent: error codes (see Cresta_CR_Flow::validate_steps()).
	 *
	 * @var string[]
	 */
	private $errors = array();

	/**
	 * Notice of an action shown without a redirect: type and text.
	 *
	 * @var array|null
	 */
	private $notice = null;

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_Cart_Recovery $plugin The plugin.
	 */
	public function __construct( Cresta_Cart_Recovery $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Run the actions of the sequence views before the page is printed.
	 *
	 * @since  1.0.0
	 * @param string $view sequence or step.
	 * @return void
	 */
	public function handle( $view ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- each branch checks its own nonce.
		if ( 'sequence' === $view && isset( $_POST['cresta_cr_create'] ) ) {
			$this->create();
		} elseif ( 'sequence' === $view && isset( $_POST['cresta_cr_sequence'] ) ) {
			$this->save_sequence();
		} elseif ( 'step' === $view && isset( $_POST['cresta_cr_step'] ) ) {
			$this->save_step();
		}
		// phpcs:enable
	}

	/**
	 * A delay as the store reads it: "1 hour after the abandonment".
	 *
	 * @since  1.0.0
	 * @param int    $minutes Minutes from the abandonment.
	 * @param string $type    Type of the flow: for a type of an add-on, the add-on says what delays count from.
	 * @return string
	 */
	public static function delay_text( $minutes, $type = 'cart' ) {
		list( $value, $unit ) = self::split_delay( $minutes );
		if ( 0 === $value ) {
			$text = __( 'Right after the abandonment', 'crestaproject-cart-recovery' );
		} elseif ( 'days' === $unit ) {
			/* translators: %d: number of days */
			$text = sprintf( _n( '%d day after the abandonment', '%d days after the abandonment', $value, 'crestaproject-cart-recovery' ), $value );
		} elseif ( 'hours' === $unit ) {
			/* translators: %d: number of hours */
			$text = sprintf( _n( '%d hour after the abandonment', '%d hours after the abandonment', $value, 'crestaproject-cart-recovery' ), $value );
		} else {
			/* translators: %d: number of minutes */
			$text = sprintf( _n( '%d minute after the abandonment', '%d minutes after the abandonment', $value, 'crestaproject-cart-recovery' ), $value );
		}
		if ( 'cart' === $type ) {
			return $text;
		}
		/**
		 * Filters a delay as the store reads it, for a flow type of an add-on ("1 hour after the failed payment").
		 *
		 * @since 1.0.0
		 * @param string $text    Delay, counted from the abandonment.
		 * @param int    $minutes Minutes.
		 * @param string $type    Type of the flow.
		 */
		return (string) apply_filters( 'cresta_cr_delay_text', $text, (int) $minutes, (string) $type );
	}

	/**
	 * Texts of the editor that depend on the type of the flow, and whether its emails can carry the coupon.
	 *
	 * @since  1.0.0
	 * @param array $flow Flow.
	 * @return array intro (of the list), when (intro of the delay), after (word after the delay), button
	 *               (help of the button), coupons (bool), variables (name => meaning).
	 */
	public function flow_texts( array $flow ) {
		$texts = array(
			/* translators: %d: minutes without activity */
			'intro'     => sprintf( __( 'The emails an abandoned cart receives, in sending order. Delays count from the abandonment: %d minutes without activity in the cart. Customers who order, unsubscribe or empty the cart get nothing more.', 'crestaproject-cart-recovery' ), (int) $this->plugin->settings()->get( 'abandon_after' ) ),
			'when'      => __( 'Counted from the abandonment of the cart. The emails go out in the order of their delays.', 'crestaproject-cart-recovery' ),
			'after'     => __( 'after the abandonment', 'crestaproject-cart-recovery' ),
			'button'    => __( 'The button restores the cart with one click. If the text has no {recovery_button}, it is added at the end.', 'crestaproject-cart-recovery' ),
			'coupons'   => true,
			'variables' => self::variables(),
		);
		if ( isset( $flow['type'] ) && 'cart' === $flow['type'] ) {
			return $texts;
		}
		/**
		 * Filters the texts of the sequence editor for a flow type of an add-on (the failed payments of the
		 * Pro): what the delays count from, what the button does, its variables, whether the emails can carry
		 * the coupon of the flow.
		 *
		 * @since 1.0.0
		 * @param array $texts See flow_texts().
		 * @param array $flow  Flow.
		 */
		$filtered = apply_filters( 'cresta_cr_editor_texts', $texts, $flow );
		return is_array( $filtered ) ? array_merge( $texts, $filtered ) : $texts;
	}

	/**
	 * A delay in its largest whole unit: 1440 → 1 day, 90 → 90 minutes.
	 *
	 * @since  1.0.0
	 * @param int $minutes Minutes.
	 * @return array Value and unit (minutes, hours, days).
	 */
	public static function split_delay( $minutes ) {
		$minutes = max( 0, (int) $minutes );
		foreach ( array( 'days', 'hours' ) as $unit ) {
			if ( $minutes > 0 && 0 === $minutes % self::UNITS[ $unit ] ) {
				return array( intdiv( $minutes, self::UNITS[ $unit ] ), $unit );
			}
		}
		return array( $minutes, 'minutes' );
	}

	/**
	 * URL of the editor of a step.
	 *
	 * @since  1.0.0
	 * @param string $step_id Step.
	 * @param array  $args    More query arguments.
	 * @return string
	 */
	public static function step_url( $step_id, array $args = array() ) {
		return Cresta_CR_Admin::url(
			array_merge(
				array(
					'view' => 'step',
					'step' => $step_id,
				),
				$args
			)
		);
	}

	/**
	 * The sequence view.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render_sequence() {
		$flow = $this->current_flow();
		if ( $flow ) {
			/**
			 * Fires above the title of the emails of a flow: an add-on with more flows links back to them.
			 *
			 * @since 1.0.0
			 * @param array $flow Flow.
			 */
			do_action( 'cresta_cr_sequence_header', $flow );
		}
		// A flow opened by its address shows its own name: the store may have more than one.
		echo '<h1 class="wp-heading-inline">' . esc_html( $flow && $this->flow_id() ? $flow['name'] : __( 'Sequence', 'crestaproject-cart-recovery' ) ) . '</h1>';
		echo '<hr class="wp-header-end">';
		$this->render_notice();

		if ( ! $flow && $this->flow_id() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This sequence no longer exists.', 'crestaproject-cart-recovery' ) . '</p></div>';
			return;
		}
		if ( ! $flow ) {
			?>
			<div class="cresta-cr-empty">
				<span class="cresta-cr-icon cresta-cr-icon--large"><?php echo wp_kses( Cresta_CR_Admin::icon( 'mail' ), Cresta_CR_Admin::icon_kses() ); ?></span>
				<h2><?php esc_html_e( 'No sequence yet', 'crestaproject-cart-recovery' ); ?></h2>
				<p><?php esc_html_e( 'Start from three emails (1 hour, 24 hours and 3 days after the abandonment, the coupon in the last one): you can change everything afterwards.', 'crestaproject-cart-recovery' ); ?></p>
				<form method="post" action="<?php echo esc_url( Cresta_CR_Admin::url( array( 'view' => 'sequence' ) ) ); ?>">
					<?php wp_nonce_field( 'cresta_cr_create' ); ?>
					<p><button type="submit" class="button button-primary" name="cresta_cr_create" value="1"><?php esc_html_e( 'Create the sequence', 'crestaproject-cart-recovery' ); ?></button></p>
				</form>
			</div>
			<?php
			return;
		}

		$steps   = $flow['steps'];
		$coupon  = $flow['coupon'];
		$texts   = $this->flow_texts( $flow );
		$coupons = ! empty( $texts['coupons'] );
		$ticked  = $coupons ? Cresta_CR_Flow::coupon_steps( $steps ) : array();
		$enabled = count( array_filter( array_column( $steps, 'enabled' ) ) );
		?>
		<p class="cresta-cr-intro"><?php echo esc_html( $texts['intro'] ); ?></p>
		<?php if ( has_action( 'wpml_register_single_string' ) ) : // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound ?>
			<div class="notice notice-info inline"><p>
				<?php
				/* translators: %s: name of the group in String Translation */
				echo esc_html( sprintf( __( 'Multilingual store: translate the texts of these emails in WPML → String Translation, group "%s". Each customer gets them in the language of their cart; a text not translated goes out as written here.', 'crestaproject-cart-recovery' ), Cresta_CR_Multilingual::CONTEXT ) );
				?>
			</p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $this->sequence_url() ); ?>" class="cresta-cr-sequence">
			<?php wp_nonce_field( 'cresta_cr_sequence' ); ?>
			<input type="hidden" name="cresta_cr_sequence" value="1">
			<?php // Enter in a field presses the first button of the form: let it be Save, not the Edit of the first email. ?>
			<button type="submit" name="step_action" value="save" class="screen-reader-text" tabindex="-1"><?php esc_html_e( 'Save', 'crestaproject-cart-recovery' ); ?></button>
			<div class="cresta-cr-sequence__main">
				<?php Cresta_CR_Admin::panel_open( __( 'Emails', 'crestaproject-cart-recovery' ), $coupons ? __( 'Tick "Coupon" on the emails that carry it: one, more or all. The first ticked email creates the code; the next ones show the same code and its validity starts again.', 'crestaproject-cart-recovery' ) : '', true ); ?>
				<table class="widefat cresta-cr-steps">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Email', 'crestaproject-cart-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'When', 'crestaproject-cart-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Subject', 'crestaproject-cart-recovery' ); ?></th>
							<?php if ( $coupons ) : ?>
								<th scope="col" class="cresta-cr-steps__coupon"><?php esc_html_e( 'Coupon', 'crestaproject-cart-recovery' ); ?></th>
							<?php endif; ?>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'crestaproject-cart-recovery' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php
					foreach ( $steps as $index => $step ) :
						$name = Cresta_CR_Labels::step( $step, $index + 1 );
						?>
						<tr class="<?php echo $step['enabled'] ? '' : 'is-off'; ?>">
							<td class="cresta-cr-steps__name">
								<strong><?php echo esc_html( $name ); ?></strong>
								<?php if ( ! $step['enabled'] ) : ?>
									<span class="cresta-cr-status"><?php esc_html_e( 'Off', 'crestaproject-cart-recovery' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( self::delay_text( $step['delay_minutes'], $flow['type'] ) ); ?></td>
							<td>
								<?php echo esc_html( $step['subject'] ); ?>
								<?php if ( '' !== $step['preheader'] ) : ?>
									<span class="cresta-cr-muted"><?php echo esc_html( $step['preheader'] ); ?></span>
								<?php endif; ?>
								<?php if ( $coupons && ! $step['include_coupon'] && self::uses_coupon_variables( $step ) ) : ?>
									<span class="cresta-cr-warning"><?php esc_html_e( 'The text shows the coupon, but this email does not carry it: the code would be empty.', 'crestaproject-cart-recovery' ); ?></span>
								<?php endif; ?>
							</td>
							<?php if ( $coupons ) : ?>
								<td class="cresta-cr-steps__coupon">
									<label>
										<input type="checkbox" name="coupon_steps[]" value="<?php echo esc_attr( $step['id'] ); ?>" <?php checked( $step['include_coupon'] ); ?>>
										<span class="screen-reader-text">
											<?php
											/* translators: %s: name of the email, such as "Email 2" */
											echo esc_html( sprintf( __( 'Include the coupon in %s', 'crestaproject-cart-recovery' ), $name ) );
											?>
										</span>
									</label>
								</td>
							<?php endif; ?>
							<td class="cresta-cr-steps__actions">
								<button type="submit" class="button button-small" name="step_action" value="<?php echo esc_attr( 'edit:' . $step['id'] ); ?>"><?php esc_html_e( 'Edit', 'crestaproject-cart-recovery' ); ?></button>
								<button type="submit" class="button-link" name="step_action" value="<?php echo esc_attr( 'duplicate:' . $step['id'] ); ?>"><?php esc_html_e( 'Duplicate', 'crestaproject-cart-recovery' ); ?></button>
								<?php if ( count( $steps ) > 1 ) : ?>
									<button type="submit" class="button-link button-link-delete" name="step_action" value="<?php echo esc_attr( 'delete:' . $step['id'] ); ?>" data-cresta-cr-confirm="<?php echo esc_attr( sprintf( /* translators: %s: name of the email */ __( 'Delete %s from the sequence?', 'crestaproject-cart-recovery' ), $name ) ); ?>"><?php esc_html_e( 'Delete', 'crestaproject-cart-recovery' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="cresta-cr-steps__add">
					<button type="submit" class="button" name="step_action" value="add"><?php esc_html_e( '+ Add email', 'crestaproject-cart-recovery' ); ?></button>
				</p>
				<?php
				Cresta_CR_Admin::panel_close();
				if ( $coupons ) {
					$this->render_coupon_panel( $coupon, count( $ticked ), $flow );
				}
				?>
				<div class="cresta-cr-savebar">
					<p class="cresta-cr-savebar__summary">
						<?php
						/* translators: %d: number of emails */
						$parts = array( sprintf( _n( '%d email in the sequence', '%d emails in the sequence', count( $steps ), 'crestaproject-cart-recovery' ), count( $steps ) ) );
						if ( count( $steps ) !== $enabled ) {
							/* translators: %d: number of emails switched on */
							$parts[] = sprintf( _n( '%d is sent', '%d are sent', $enabled, 'crestaproject-cart-recovery' ), $enabled );
						}
						if ( $coupons ) {
							/* translators: %d: number of emails with the coupon */
							$parts[] = $ticked ? sprintf( _n( 'The coupon is in %d email', 'The coupon is in %d emails', count( $ticked ), 'crestaproject-cart-recovery' ), count( $ticked ) ) : __( 'No email carries the coupon', 'crestaproject-cart-recovery' );
						}
						echo esc_html( implode( ' · ', $parts ) );
						?>
					</p>
					<button type="submit" class="button button-primary button-large" name="step_action" value="save"><?php esc_html_e( 'Save', 'crestaproject-cart-recovery' ); ?></button>
				</div>
			</div>
		</form>
		<?php
		Cresta_CR_Admin_Pro::render_sequence();
	}

	/**
	 * Panel of the coupon of the sequence.
	 *
	 * @param array $coupon Coupon settings.
	 * @param int   $ticked Emails that carry it.
	 * @param array $flow   Flow.
	 * @return void
	 */
	private function render_coupon_panel( array $coupon, $ticked, array $flow ) {
		Cresta_CR_Admin::panel_open( __( 'Coupon of the sequence', 'crestaproject-cart-recovery' ), __( 'One coupon per cart, made when the first ticked email goes out: single use, only for the email of the cart.', 'crestaproject-cart-recovery' ) );
		if ( ! $ticked ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'No email carries the coupon: no coupon is made. Tick "Coupon" on an email to use it.', 'crestaproject-cart-recovery' ) . '</p></div>';
		}
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cresta-cr-coupon-amount"><?php esc_html_e( 'Discount', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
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
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-coupon-days"><?php esc_html_e( 'Valid for', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="number" min="1" max="365" step="1" class="small-text" id="cresta-cr-coupon-days" name="coupon_days" value="<?php echo esc_attr( (string) $coupon['days'] ); ?>">
					<?php esc_html_e( 'days from each email that shows it', 'crestaproject-cart-recovery' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Limits', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="checkbox" name="coupon_exclude_sale" value="1" <?php checked( $coupon['exclude_sale'] ); ?>> <?php esc_html_e( 'Not on products on sale', 'crestaproject-cart-recovery' ); ?></label>
					<label class="cresta-cr-choice"><input type="checkbox" name="coupon_individual_use" value="1" <?php checked( $coupon['individual_use'] ); ?>> <?php esc_html_e( 'Not together with other coupons', 'crestaproject-cart-recovery' ); ?></label>
				</td>
			</tr>
			<?php
			/**
			 * Fires inside the table of the coupon panel of a flow, after the fields of Cart Recovery: an add-on
			 * prints rows of its own (the smart coupon of the Pro) and saves them with cresta_cr_sequence_save.
			 *
			 * @since 1.0.0
			 * @param array $flow Flow.
			 */
			do_action( 'cresta_cr_coupon_panel', $flow );
			?>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * Subject, preview text and content of an email, in the editor of a step.
	 *
	 * @param array $step   Step.
	 * @param array $errors Error codes of the step.
	 * @param array $texts  Texts of the editor for the type of the flow.
	 * @return void
	 */
	private function render_email_fields( array $step, array $errors, array $texts ) {
		Cresta_CR_Admin::panel_open( __( 'Subject and preview text', 'crestaproject-cart-recovery' ), __( 'The preview text is the line the mail app shows next to the subject. Both can use {customer_first_name}, {store_name} and {cart_total}.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cresta-cr-subject"><?php esc_html_e( 'Subject', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="cresta-cr-subject" name="subject" maxlength="255" value="<?php echo esc_attr( $step['subject'] ); ?>"<?php echo in_array( 'empty_subject', $errors, true ) ? ' aria-invalid="true" aria-describedby="cresta-cr-subject-error"' : ''; ?>>
					<?php if ( in_array( 'empty_subject', $errors, true ) ) : ?>
						<p class="cresta-cr-field-error" id="cresta-cr-subject-error"><?php esc_html_e( 'Write a subject.', 'crestaproject-cart-recovery' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-preheader"><?php esc_html_e( 'Preview text', 'crestaproject-cart-recovery' ); ?></label></th>
				<td><input type="text" class="large-text" id="cresta-cr-preheader" name="preheader" maxlength="255" value="<?php echo esc_attr( $step['preheader'] ); ?>"></td>
			</tr>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();

		Cresta_CR_Admin::panel_open( __( 'Content', 'crestaproject-cart-recovery' ), __( 'Header, text and button of the email, inside the email design of WooCommerce. The unsubscribe line is always added at the bottom.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cresta-cr-heading"><?php esc_html_e( 'Header', 'crestaproject-cart-recovery' ); ?></label></th>
				<td><input type="text" class="large-text" id="cresta-cr-heading" name="heading" maxlength="255" value="<?php echo esc_attr( $step['heading'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-body"><?php esc_html_e( 'Text', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<?php
					wp_editor(
						$step['body'],
						'cresta-cr-body',
						array(
							'textarea_name' => 'body',
							'media_buttons' => false,
							'teeny'         => true,
							'textarea_rows' => 12,
						)
					);
					?>
					<details class="cresta-cr-variables">
						<summary><?php esc_html_e( 'Variables you can use', 'crestaproject-cart-recovery' ); ?></summary>
						<dl>
							<?php foreach ( (array) $texts['variables'] as $variable => $meaning ) : ?>
								<dt><code><?php echo esc_html( '{' . $variable . '}' ); ?></code></dt>
								<dd><?php echo esc_html( $meaning ); ?></dd>
							<?php endforeach; ?>
						</dl>
					</details>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-button"><?php esc_html_e( 'Button', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="cresta-cr-button" name="button_text" maxlength="100" value="<?php echo esc_attr( $step['button_text'] ); ?>">
					<p class="description"><?php echo esc_html( $texts['button'] ); ?></p>
				</td>
			</tr>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * The editor of a step.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the step.
		$id    = isset( $_GET['step'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_GET['step'] ) ) ) : '';
		$flow  = $this->current_flow();
		$index = $flow ? self::index_of( $flow['steps'], $id ) : null;
		echo '<p class="cresta-cr-back"><a href="' . esc_url( $this->sequence_url() ) . '">&larr; ' . esc_html__( 'Sequence', 'crestaproject-cart-recovery' ) . '</a></p>';
		if ( null === $index ) {
			echo '<h1 class="wp-heading-inline">' . esc_html__( 'Email', 'crestaproject-cart-recovery' ) . '</h1><hr class="wp-header-end">';
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That email is no longer in the sequence.', 'crestaproject-cart-recovery' ) . '</p></div>';
			return;
		}
		$stored               = $flow['steps'][ $index ];
		$step                 = null !== $this->posted ? $this->posted : $stored;
		$errors               = $this->errors;
		$texts                = $this->flow_texts( $flow );
		list( $delay, $unit ) = self::split_delay( $step['delay_minutes'] );
		$preview              = $this->preview( $step, $flow );
		?>
		<h1 class="wp-heading-inline cresta-cr-card-title">
			<?php
			/* translators: 1: place of the email in the sequence, 2: number of emails */
			echo esc_html( sprintf( __( 'Email %1$d of %2$d', 'crestaproject-cart-recovery' ), $index + 1, count( $flow['steps'] ) ) );
			?>
		</h1>
		<hr class="wp-header-end">
		<?php $this->render_notice(); ?>
		<form method="post" action="<?php echo esc_url( self::step_url( $stored['id'], $this->flow_args() ) ); ?>" class="cresta-cr-editor">
			<?php wp_nonce_field( 'cresta_cr_step_' . $stored['id'] ); ?>
			<input type="hidden" name="cresta_cr_step" value="<?php echo esc_attr( $stored['id'] ); ?>">
			<div class="cresta-cr-editor__main">
				<?php Cresta_CR_Admin::panel_open( __( 'When', 'crestaproject-cart-recovery' ), $texts['when'] ); ?>
				<p class="cresta-cr-delay">
					<label for="cresta-cr-delay" class="screen-reader-text"><?php esc_html_e( 'Delay', 'crestaproject-cart-recovery' ); ?></label>
					<input type="number" min="0" step="1" class="small-text" id="cresta-cr-delay" name="delay_value" value="<?php echo esc_attr( (string) $delay ); ?>"<?php echo in_array( 'duplicate_delay', $errors, true ) ? ' aria-invalid="true" aria-describedby="cresta-cr-delay-error"' : ''; ?>>
					<label for="cresta-cr-unit" class="screen-reader-text"><?php esc_html_e( 'Unit', 'crestaproject-cart-recovery' ); ?></label>
					<select id="cresta-cr-unit" name="delay_unit">
						<option value="minutes" <?php selected( $unit, 'minutes' ); ?>><?php esc_html_e( 'minutes', 'crestaproject-cart-recovery' ); ?></option>
						<option value="hours" <?php selected( $unit, 'hours' ); ?>><?php esc_html_e( 'hours', 'crestaproject-cart-recovery' ); ?></option>
						<option value="days" <?php selected( $unit, 'days' ); ?>><?php esc_html_e( 'days', 'crestaproject-cart-recovery' ); ?></option>
					</select>
					<?php echo esc_html( $texts['after'] ); ?>
				</p>
				<?php if ( in_array( 'duplicate_delay', $errors, true ) ) : ?>
					<p class="cresta-cr-field-error" id="cresta-cr-delay-error"><?php esc_html_e( 'Another email of the sequence has the same delay: choose a different one.', 'crestaproject-cart-recovery' ); ?></p>
				<?php endif; ?>
				<p><label class="cresta-cr-choice"><input type="checkbox" name="enabled" value="1" <?php checked( $step['enabled'] ); ?>> <?php esc_html_e( 'Send this email', 'crestaproject-cart-recovery' ); ?></label></p>
				<?php
				Cresta_CR_Admin::panel_close();

				$this->render_email_fields( $step, $errors, $texts );

				if ( ! empty( $texts['coupons'] ) ) {
					$coupon = $flow['coupon'];
					Cresta_CR_Admin::panel_open( __( 'Coupon', 'crestaproject-cart-recovery' ), __( 'Type, amount and validity belong to the whole sequence.', 'crestaproject-cart-recovery' ) );
					?>
					<p>
						<label class="cresta-cr-choice">
							<input type="checkbox" name="include_coupon" value="1" <?php checked( $step['include_coupon'] ); ?>>
							<?php esc_html_e( 'Include the coupon in this email', 'crestaproject-cart-recovery' ); ?>
						</label>
					</p>
					<p class="description">
						<?php
						/**
						 * Filters the coupon of an email in words, in its editor (the Pro says how much this email
						 * gives when the coupon grows, or depends on the value of the cart).
						 *
						 * @since 1.0.0
						 * @param string $summary "10% off, valid 3 days from each email that shows it."
						 * @param array  $step    Step.
						 * @param array  $flow    Flow.
						 */
						echo esc_html( (string) apply_filters( 'cresta_cr_coupon_summary', self::coupon_summary( $coupon ), $step, $flow ) ) . ' ';
						echo '<a href="' . esc_url( $this->sequence_url() . '#cresta-cr-coupon-amount' ) . '">' . esc_html__( 'Change the coupon of the sequence', 'crestaproject-cart-recovery' ) . '</a>';
						?>
					</p>
					<?php if ( ! $step['include_coupon'] && self::uses_coupon_variables( $step ) ) : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'The texts use {coupon_code}, {coupon_amount} or {coupon_expiry}, but this email does not carry the coupon: they would be empty. Tick the box or take them out.', 'crestaproject-cart-recovery' ); ?></p></div>
					<?php endif; ?>
					<?php
					Cresta_CR_Admin::panel_close();
				}

				foreach ( self::sections() as $section ) {
					Cresta_CR_Admin::panel_open( $section['title'], isset( $section['intro'] ) ? $section['intro'] : '' );
					call_user_func( $section['render'], $step, $flow );
					Cresta_CR_Admin::panel_close();
				}
				?>
				<section class="cresta-cr-panel cresta-cr-preview" id="cresta-cr-preview">
					<h2><?php esc_html_e( 'Preview', 'crestaproject-cart-recovery' ); ?></h2>
					<p class="cresta-cr-muted"><?php echo esc_html( $preview['source'] ); ?></p>
					<dl class="cresta-cr-details cresta-cr-preview__head">
						<dt><?php esc_html_e( 'Subject', 'crestaproject-cart-recovery' ); ?></dt>
						<dd><strong><?php echo esc_html( $preview['subject'] ); ?></strong></dd>
						<?php if ( '' !== $preview['preheader'] ) : ?>
							<dt><?php esc_html_e( 'Preview text', 'crestaproject-cart-recovery' ); ?></dt>
							<dd><?php echo esc_html( $preview['preheader'] ); ?></dd>
						<?php endif; ?>
					</dl>
					<?php
					// srcdoc holds a whole document: every entity of it must survive one more decoding, so it is
					// encoded again (esc_attr() leaves existing entities alone). The frame runs no script.
					?>
					<iframe class="cresta-cr-preview__frame" title="<?php esc_attr_e( 'Preview of the email', 'crestaproject-cart-recovery' ); ?>" sandbox="" srcdoc="<?php echo htmlspecialchars( $preview['html'], ENT_QUOTES, 'UTF-8', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- encoded right here, see above. ?>"></iframe>
				</section>
			</div>
			<aside class="cresta-cr-editor__side">
				<div class="cresta-cr-side">
					<button type="submit" class="button button-primary button-large" name="step_action" value="save"><?php esc_html_e( 'Save email', 'crestaproject-cart-recovery' ); ?></button>
					<button type="submit" class="button" name="step_action" value="preview"><?php esc_html_e( 'Update the preview', 'crestaproject-cart-recovery' ); ?></button>
					<button type="submit" class="button" name="step_action" value="test"><?php esc_html_e( 'Send a test', 'crestaproject-cart-recovery' ); ?></button>
					<p class="cresta-cr-muted">
						<?php
						/* translators: %s: email address of the administrator */
						echo esc_html( sprintf( __( 'The test goes to %s, with the texts as they are now, saved or not. Its links do not restore any cart.', 'crestaproject-cart-recovery' ), wp_get_current_user()->user_email ) );
						?>
					</p>
				</div>
			</aside>
		</form>
		<?php
	}

	/**
	 * The coupon of a sequence in words: "10% off, valid 3 days from each email that shows it."
	 *
	 * @since  1.0.0
	 * @param array $coupon Coupon settings.
	 * @return string
	 */
	public static function coupon_summary( array $coupon ) {
		$amount = 'percent' === $coupon['type'] ? wc_format_localized_decimal( $coupon['amount'] ) . '%' : Cresta_CR_Messages::plain_price( $coupon['amount'], get_woocommerce_currency() );
		/* translators: 1: discount, such as "10%", 2: number of days */
		return sprintf( _n( '%1$s off, valid %2$d day from each email that shows it.', '%1$s off, valid %2$d days from each email that shows it.', (int) $coupon['days'], 'crestaproject-cart-recovery' ), $amount, (int) $coupon['days'] );
	}

	/**
	 * Whether the texts of a step show the coupon.
	 *
	 * @since  1.0.0
	 * @param array $step Step.
	 * @return bool
	 */
	public static function uses_coupon_variables( array $step ) {
		$text = $step['subject'] . ' ' . $step['preheader'] . ' ' . $step['heading'] . ' ' . $step['body'];
		foreach ( Cresta_CR_Template::COUPON_VARIABLES as $variable ) {
			if ( Cresta_CR_Template::uses( $text, $variable ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The email of a step as the preview shows it, with the cart of the preview. Its links lead
	 * nowhere, and in an email with the coupon the code is an example.
	 *
	 * @param array $step Step.
	 * @param array $flow Flow.
	 * @return array subject, preheader, html, source (which cart).
	 */
	private function preview( array $step, array $flow ) {
		list( $cart, $source ) = $this->preview_cart();
		$filter                = $this->sample_coupon_filter( $flow['coupon'], $cart['currency'] );
		add_filter( 'cresta_cr_template_vars', $filter, 1, 3 );
		$email = $this->plugin->email()->render( $cart, $step, $flow );
		remove_filter( 'cresta_cr_template_vars', $filter, 1 );
		// WooCommerce brings its email styles in line only when it sends (WC_Email::send()): the preview
		// does the same, so it looks like the email that arrives.
		WC()->mailer();
		$email['html']   = ( new WC_Email() )->style_inline( $email['html'] );
		$email['html']   = preg_replace( '/\shref=("|\')[^"\']*\1/i', ' href="#"', $email['html'] );
		$email['source'] = $source;
		return $email;
	}

	/**
	 * A filter that puts an example coupon into the variables of a step that carries the coupon.
	 *
	 * @since  1.0.0
	 * @param array  $coupon   Coupon settings of the flow.
	 * @param string $currency Currency of the cart.
	 * @return callable
	 */
	public function sample_coupon_filter( array $coupon, $currency ) {
		return function ( $variables, $cart, $step ) use ( $coupon, $currency ) {
			if ( ! empty( $step['include_coupon'] ) && is_array( $variables ) && isset( $variables['text'] ) ) {
				$variables['text']['coupon_code']   = Cresta_CR_Token::coupon_code( _x( 'CART', 'coupon code prefix', 'crestaproject-cart-recovery' ) );
				$variables['text']['coupon_amount'] = 'percent' === $coupon['type'] ? wc_format_localized_decimal( $coupon['amount'] ) . '%' : Cresta_CR_Messages::plain_price( $coupon['amount'], $currency );
				$variables['text']['coupon_expiry'] = date_i18n( wc_date_format(), time() + (int) $coupon['days'] * DAY_IN_SECONDS );
			}
			return $variables;
		};
	}

	/**
	 * The cart of the preview and of the test: the most recent one with products and an email, or an
	 * example made of products of the store. A copy: id 0 and its own salt, so its links lead nowhere.
	 *
	 * @since  1.0.0
	 * @return array Cart and a line saying which one it is.
	 */
	public function preview_cart() {
		foreach ( $this->plugin->carts()->query( array( 'limit' => 10 ) ) as $cart ) {
			if ( '' !== $cart['email'] && $cart['contents'] ) {
				$copy = array_merge(
					$cart,
					array(
						'id'          => 0,
						'order_id'    => 0,
						'token_salt'  => 'preview',
						'coupon_code' => '',
						'currency'    => '' !== (string) $cart['currency'] ? $cart['currency'] : get_woocommerce_currency(),
					)
				);
				/* translators: %d: number of the cart */
				return array( $copy, sprintf( __( 'With the products and the name of cart #%d, the most recent one. The links of the preview lead nowhere.', 'crestaproject-cart-recovery' ), $cart['id'] ) );
			}
		}

		$user  = wp_get_current_user();
		$lines = array();
		$total = 0.0;
		foreach ( wc_get_products(
			array(
				'status'       => 'publish',
				'limit'        => 2,
				'type'         => array( 'simple' ),
				'stock_status' => 'instock',
			)
		) as $product ) {
			$price   = (float) $product->get_price();
			$total  += $price;
			$lines[] = array(
				'product_id'        => $product->get_id(),
				'variation_id'      => 0,
				'variation'         => array(),
				'quantity'          => 1,
				'name'              => $product->get_name(),
				'line_subtotal'     => $price,
				'line_subtotal_tax' => 0,
				'item_data'         => array(),
			);
		}
		$cart = array(
			'id'          => 0,
			'email'       => $user->user_email,
			'customer'    => array( 'first_name' => '' !== (string) $user->first_name ? $user->first_name : $user->display_name ),
			'contents'    => $lines,
			'subtotal'    => $total,
			'total'       => $total,
			'currency'    => get_woocommerce_currency(),
			'locale'      => '',
			'token_salt'  => 'preview',
			'coupon_code' => '',
		);
		return array( $cart, __( 'With an example cart made of products of your store. The links of the preview lead nowhere.', 'crestaproject-cart-recovery' ) );
	}

	/**
	 * The variables of the texts and what they become.
	 *
	 * @return array Name => meaning.
	 */
	private static function variables() {
		return array(
			'greeting'            => __( '"Hi Anna," or "Hi," when the name is not known', 'crestaproject-cart-recovery' ),
			'customer_first_name' => __( 'First name of the customer', 'crestaproject-cart-recovery' ),
			'cart_items'          => __( 'Table of the products, with pictures and prices', 'crestaproject-cart-recovery' ),
			'cart_total'          => __( 'Total of the products', 'crestaproject-cart-recovery' ),
			'recovery_button'     => __( 'Button that restores the cart', 'crestaproject-cart-recovery' ),
			'recovery_url'        => __( 'The restore link alone, for a link of your own', 'crestaproject-cart-recovery' ),
			'coupon_code'         => __( 'Code of the coupon (only in emails with the coupon)', 'crestaproject-cart-recovery' ),
			'coupon_amount'       => __( 'Discount of the coupon, such as 10%', 'crestaproject-cart-recovery' ),
			'coupon_expiry'       => __( 'Last day of the coupon', 'crestaproject-cart-recovery' ),
			'store_name'          => __( 'Name of your store', 'crestaproject-cart-recovery' ),
			'unsubscribe_url'     => __( 'Unsubscribe link (already at the bottom of every email)', 'crestaproject-cart-recovery' ),
		);
	}

	/**
	 * Sections of the editor added by other plugins (the Pro).
	 *
	 * @return array[] Each with key, title, intro, render (step, flow), save (step, posted fields → step).
	 */
	private static function sections() {
		/**
		 * Filters the sections of the editor of a step: each one adds a panel and saves into the step
		 * (its extras).
		 *
		 * @since 1.0.0
		 * @param array $sections Sections: key, title, intro, render (callable: step, flow), save (callable: step, posted → step).
		 */
		$sections = apply_filters( 'cresta_cr_step_sections', array() );
		$valid    = array();
		foreach ( is_array( $sections ) ? $sections : array() as $section ) {
			if ( is_array( $section ) && isset( $section['title'], $section['render'], $section['save'] ) && is_callable( $section['render'] ) && is_callable( $section['save'] ) ) {
				$valid[] = $section;
			}
		}
		return $valid;
	}

	/**
	 * Create the starting sequence: three emails, the coupon in the last one.
	 *
	 * @return void
	 */
	private function create() {
		check_admin_referer( 'cresta_cr_create' );
		if ( ! $this->plugin->flows()->first( 'cart' ) ) {
			$this->plugin->flows()->create(
				array(
					'name'  => __( 'Abandoned carts', 'crestaproject-cart-recovery' ),
					'steps' => Cresta_CR_Email_Texts::default_steps( 3 ),
				)
			);
		}
		$this->redirect(
			array(
				'view'    => 'sequence',
				'message' => 'created',
			)
		);
	}

	/**
	 * Save the list of the sequence (coupon boxes and coupon), then the button that was pressed: add,
	 * edit, duplicate or delete an email.
	 *
	 * @return void
	 */
	private function save_sequence() {
		check_admin_referer( 'cresta_cr_sequence' );
		$flows = $this->plugin->flows();
		$flow  = $this->current_flow();
		if ( ! $flow ) {
			$this->redirect( array( 'view' => 'sequence' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$ticked                  = isset( $_POST['coupon_steps'] ) ? array_map( array( __CLASS__, 'clean_id' ), array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['coupon_steps'] ) ) ) : array();
		$coupon                  = array(
			'type'           => isset( $_POST['coupon_type'] ) ? sanitize_key( wp_unslash( $_POST['coupon_type'] ) ) : '',
			'amount'         => isset( $_POST['coupon_amount'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['coupon_amount'] ) ) ) : '',
			'days'           => isset( $_POST['coupon_days'] ) ? absint( $_POST['coupon_days'] ) : 0,
			'exclude_sale'   => ! empty( $_POST['coupon_exclude_sale'] ),
			'individual_use' => ! empty( $_POST['coupon_individual_use'] ),
		);
		list( $action, $target ) = array_pad( explode( ':', isset( $_POST['step_action'] ) ? sanitize_text_field( wp_unslash( $_POST['step_action'] ) ) : 'save', 2 ), 2, '' );
		// phpcs:enable
		$target = self::clean_id( $target );

		// A flow whose emails cannot carry the coupon keeps its coupon settings as they are.
		$coupons = ! empty( $this->flow_texts( $flow )['coupons'] );
		$coupon  = $coupons ? $coupon : $flow['coupon'];
		$steps   = $flow['steps'];
		foreach ( $steps as $key => $step ) {
			$steps[ $key ]['include_coupon'] = $coupons && in_array( $step['id'], $ticked, true );
		}
		$message = 'sequence_saved';
		switch ( $action ) {
			case 'add':
				$target = Cresta_CR_Flow::new_step_id();
				$added  = array_merge(
					Cresta_CR_Email_Texts::texts( $steps ? 'help' : 'reminder' ),
					array(
						'id'             => $target,
						'enabled'        => true,
						'delay_minutes'  => Cresta_CR_Flow::next_delay( $steps ),
						'channel'        => 'email',
						'include_coupon' => false,
					)
				);
				if ( 'cart' !== $flow['type'] ) {
					/**
					 * Filters an email added to a flow of an add-on type, before it is saved: its own texts.
					 *
					 * @since 1.0.0
					 * @param array $step  The new email, with the texts of an abandoned cart.
					 * @param array $flow  Flow.
					 * @param int   $count Emails the flow had before.
					 */
					$filtered = apply_filters( 'cresta_cr_new_step', $added, $flow, count( $steps ) );
					$added    = is_array( $filtered ) ? array_merge( $added, $filtered, array( 'id' => $target ) ) : $added;
				}
				$steps[] = $added;
				$message = 'step_added';
				break;
			case 'duplicate':
				$index = self::index_of( $steps, $target );
				if ( null === $index ) {
					$this->redirect(
						array(
							'view'    => 'sequence',
							'message' => 'step_missing',
						)
					);
				}
				$copy                  = $steps[ $index ];
				$copy['id']            = Cresta_CR_Flow::new_step_id();
				$copy['delay_minutes'] = Cresta_CR_Flow::next_delay( $steps );
				$steps[]               = $copy;
				$target                = $copy['id'];
				$message               = 'step_duplicated';
				break;
			case 'delete':
				$index = self::index_of( $steps, $target );
				if ( null !== $index ) {
					array_splice( $steps, $index, 1 );
				}
				$message = 'step_deleted';
				break;
			case 'edit':
				$message = '';
				break;
		}

		$steps  = Cresta_CR_Flow::sanitize_steps( $steps );
		$errors = Cresta_CR_Flow::validate_steps( $steps );
		if ( isset( $errors[''] ) ) {
			$this->redirect(
				array(
					'view'    => 'sequence',
					'message' => 'need_one',
				)
			);
		}
		$data = array(
			'steps'  => $steps,
			'coupon' => $coupon,
		);
		if ( $coupons ) {
			/**
			 * Filters what the list of a flow saves: an add-on adds the fields it printed in the coupon panel
			 * (the smart coupon of the Pro, in the extras of the flow).
			 *
			 * @since 1.0.0
			 * @param array $data   steps and coupon; add extras to change them.
			 * @param array $flow   Flow before the change.
			 * @param array $posted Fields sent, unslashed and cleaned as text (the add-on cleans its own again for what they hold).
			 */
			$filtered = apply_filters( 'cresta_cr_sequence_save', $data, $flow, self::posted_text() );
			$data     = is_array( $filtered ) ? array_intersect_key( array_merge( $data, $filtered ), array_flip( array( 'steps', 'coupon', 'extras' ) ) ) : $data;
		}
		$flows->update( $flow['id'], $data );

		if ( in_array( $action, array( 'add', 'duplicate', 'edit' ), true ) && null !== self::index_of( $steps, $target ) ) {
			$this->redirect(
				array_filter(
					array(
						'view'    => 'step',
						'step'    => $target,
						'message' => $message,
					)
				)
			);
		}
		$this->redirect(
			array(
				'view'    => 'sequence',
				'message' => $message,
			)
		);
	}

	/**
	 * The fields of the form for the add-ons that save their own (filter cresta_cr_sequence_save, sections of the
	 * editor): unslashed and cleaned as text, arrays included. Called only after the nonce of the form was checked.
	 *
	 * @return array
	 */
	private static function posted_text() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers check the nonce first.
		return (array) map_deep( wp_unslash( $_POST ), 'sanitize_text_field' );
	}

	/**
	 * Save the editor of a step, or show its preview, or send its test.
	 *
	 * @return void
	 */
	private function save_step() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked below, before anything is used.
		$id = isset( $_POST['cresta_cr_step'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['cresta_cr_step'] ) ) ) : '';
		check_admin_referer( 'cresta_cr_step_' . $id );
		$flows = $this->plugin->flows();
		$flow  = $this->current_flow();
		$index = $flow ? self::index_of( $flow['steps'], $id ) : null;
		if ( null === $index ) {
			$this->redirect(
				array(
					'view'    => 'sequence',
					'message' => 'step_missing',
				)
			);
		}

		$unit   = isset( $_POST['delay_unit'] ) ? sanitize_key( wp_unslash( $_POST['delay_unit'] ) ) : 'minutes';
		$unit   = isset( self::UNITS[ $unit ] ) ? $unit : 'minutes';
		$step   = array_merge(
			$flow['steps'][ $index ],
			array(
				'delay_minutes'  => min( Cresta_CR_Flow::MAX_DELAY, ( isset( $_POST['delay_value'] ) ? absint( $_POST['delay_value'] ) : 0 ) * self::UNITS[ $unit ] ),
				'enabled'        => ! empty( $_POST['enabled'] ),
				'subject'        => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
				'preheader'      => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
				'heading'        => isset( $_POST['heading'] ) ? sanitize_text_field( wp_unslash( $_POST['heading'] ) ) : '',
				'body'           => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
				'button_text'    => isset( $_POST['button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['button_text'] ) ) : '',
				'include_coupon' => ! empty( $_POST['include_coupon'] ) && ! empty( $this->flow_texts( $flow )['coupons'] ),
			)
		);
		$posted = self::posted_text();
		foreach ( self::sections() as $section ) {
			$changed = call_user_func( $section['save'], $step, $posted );
			$step    = is_array( $changed ) ? $changed : $step;
		}
		$action = isset( $_POST['step_action'] ) ? sanitize_key( wp_unslash( $_POST['step_action'] ) ) : 'save';
		// phpcs:enable
		$step = Cresta_CR_Flow::sanitize_steps( array( $step ) )[0];

		if ( 'preview' === $action ) {
			$this->posted = $step;
			$this->notice = array( 'info', __( 'Preview updated with the texts as they are now: they are not saved yet.', 'crestaproject-cart-recovery' ) );
			return;
		}
		if ( 'test' === $action ) {
			$this->posted = $step;
			list( $cart ) = $this->preview_cart();
			$filter       = $this->sample_coupon_filter( $flow['coupon'], $cart['currency'] );
			$to           = wp_get_current_user()->user_email;
			add_filter( 'cresta_cr_template_vars', $filter, 1, 3 );
			$error = $this->plugin->email()->send_test( $cart, $step, $flow, $to );
			remove_filter( 'cresta_cr_template_vars', $filter, 1 );
			$this->notice = '' === $error
				/* translators: %s: email address */
				? array( 'success', sprintf( __( 'Test sent to %s.', 'crestaproject-cart-recovery' ), $to ) )
				/* translators: %s: error of the mailer */
				: array( 'error', sprintf( __( 'The test could not be sent: %s. Check the email settings of the site (an SMTP plugin helps).', 'crestaproject-cart-recovery' ), $error ) );
			return;
		}

		$steps           = $flow['steps'];
		$steps[ $index ] = $step;
		$steps           = Cresta_CR_Flow::sanitize_steps( $steps );
		$errors          = Cresta_CR_Flow::validate_steps( $steps );
		$mine            = isset( $errors[ $step['id'] ] ) ? $errors[ $step['id'] ] : array();
		// The earlier one of two steps with the same delay is not flagged: flag this one, the one being edited.
		foreach ( $steps as $other ) {
			if ( $other['id'] !== $step['id'] && $other['delay_minutes'] === $step['delay_minutes'] && ! in_array( 'duplicate_delay', $mine, true ) ) {
				$mine[] = 'duplicate_delay';
			}
		}
		if ( isset( $errors[''] ) ) {
			$this->posted = $step;
			$this->notice = array( 'error', __( 'The sequence needs at least one email that is sent.', 'crestaproject-cart-recovery' ) );
			return;
		}
		if ( $mine ) {
			$this->posted = $step;
			$this->errors = $mine;
			$this->notice = array( 'error', __( 'The email was not saved: check the fields marked below.', 'crestaproject-cart-recovery' ) );
			return;
		}
		$flows->update( $flow['id'], array( 'steps' => $steps ) );
		$this->redirect(
			array(
				'view'    => 'step',
				'step'    => $step['id'],
				'message' => 'step_saved',
			)
		);
	}

	/**
	 * Notice of the last action: one kept from this request, or the one in the address.
	 *
	 * @return void
	 */
	private function render_notice() {
		if ( $this->notice ) {
			Cresta_CR_Admin::notice( $this->notice[0], $this->notice[1] );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a message.
		$message  = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
		$messages = array(
			'created'         => array( 'success', __( 'Sequence created: three emails, the coupon in the last one. Change them as you like.', 'crestaproject-cart-recovery' ) ),
			'sequence_saved'  => array( 'success', __( 'Sequence saved. Carts already in the sequence follow the new settings from the next run.', 'crestaproject-cart-recovery' ) ),
			'step_saved'      => array( 'success', __( 'Email saved.', 'crestaproject-cart-recovery' ) ),
			'step_added'      => array( 'success', __( 'Email added at the end of the sequence: write its texts and save.', 'crestaproject-cart-recovery' ) ),
			'step_duplicated' => array( 'success', __( 'Email duplicated at the end of the sequence: change its delay and texts and save.', 'crestaproject-cart-recovery' ) ),
			'step_deleted'    => array( 'success', __( 'Email deleted. Carts that already received it keep their place in the sequence.', 'crestaproject-cart-recovery' ) ),
			'step_missing'    => array( 'error', __( 'That email is no longer in the sequence.', 'crestaproject-cart-recovery' ) ),
			'need_one'        => array( 'error', __( 'The sequence needs at least one email that is sent: nothing was changed.', 'crestaproject-cart-recovery' ) ),
		);
		if ( isset( $messages[ $message ] ) ) {
			Cresta_CR_Admin::notice( $messages[ $message ][0], $messages[ $message ][1] );
		}
	}

	/**
	 * Place of a step in a list, null when missing.
	 *
	 * @param array  $steps Steps.
	 * @param string $id    Step.
	 * @return int|null
	 */
	private static function index_of( array $steps, $id ) {
		foreach ( array_values( $steps ) as $index => $step ) {
			if ( '' !== $id && isset( $step['id'] ) && $step['id'] === $id ) {
				return $index;
			}
		}
		return null;
	}

	/**
	 * A step id from a form or an address.
	 *
	 * @param mixed $value Value.
	 * @return string "" when not valid.
	 */
	private static function clean_id( $value ) {
		return is_string( $value ) && preg_match( '/^[a-z0-9\-]{1,40}$/', $value ) ? $value : '';
	}

	/**
	 * Redirect to the screen and stop.
	 *
	 * @param array $args Query arguments.
	 * @return void
	 */
	private function redirect( array $args ) {
		wp_safe_redirect( Cresta_CR_Admin::url( array_merge( $args, $this->flow_args() ) ) );
		exit;
	}

	/**
	 * The flow the editor works on: the one in the address (&flow=ID: an add-on with more flows opens
	 * each one here), else the first flow of abandoned carts.
	 *
	 * @return array|null Null when there is none, or the one in the address no longer exists.
	 */
	private function current_flow() {
		$id = $this->flow_id();
		return $id ? $this->plugin->flows()->get( $id ) : $this->plugin->flows()->first( 'cart' );
	}

	/**
	 * The flow in the address.
	 *
	 * @return int 0 when there is none.
	 */
	private function flow_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the flow; the forms check their nonces.
		return isset( $_GET['flow'] ) ? absint( $_GET['flow'] ) : 0;
	}

	/**
	 * Query arguments that keep the flow in the address, in links, forms and redirects.
	 *
	 * @return array
	 */
	private function flow_args() {
		$id = $this->flow_id();
		return $id ? array( 'flow' => $id ) : array();
	}

	/**
	 * URL of the sequence view of the current flow.
	 *
	 * @return string
	 */
	private function sequence_url() {
		return Cresta_CR_Admin::url( array_merge( array( 'view' => 'sequence' ), $this->flow_args() ) );
	}
}
