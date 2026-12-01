<?php
/**
 * Invitations to CrestaProject Cart Recovery Pro, only inside the screens of Cart Recovery and where the need shows:
 * the orders not paid of the last 30 days on the carts view (the store's own numbers, hidden with one click),
 * more sequences under the sequence, the smart coupon in the coupon panel, the dynamic content in the editor
 * of an email, the settings of the Pro in one panel, the payment reminders on the card of an unpaid cart.
 *
 * Never on the dashboard or on other screens, never a control that looks like it works: a "Pro" badge, one
 * sentence, a link to the page of the Pro. None shows while the Pro is active, or when the filter
 * cresta_cr_pro_hints says no.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invitations to the Pro.
 */
final class Cresta_CR_Admin_Pro {

	/**
	 * Query argument and nonce action of the link that hides an invitation.
	 */
	const HIDE_ARG = 'cresta_cr_hide_hint';

	/**
	 * User meta with the invitations the user hid.
	 */
	const HIDDEN_META = 'cresta_cr_hidden_hints';

	/**
	 * Invitations that can be hidden.
	 */
	const HIDEABLE = array( 'payments' );

	/**
	 * The plugin, for its objects.
	 *
	 * @var Cresta_Cart_Recovery
	 */
	private $plugin;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_Cart_Recovery $plugin The plugin.
	 */
	public function __construct( Cresta_Cart_Recovery $plugin ) {
		$this->plugin = $plugin;
		add_action( 'cresta_cr_coupon_panel', array( $this, 'coupon_row' ), 100 );
		add_filter( 'cresta_cr_step_sections', array( $this, 'step_section' ), 100 );
		add_action( 'cresta_cr_settings_panels', array( $this, 'settings_panel' ), 100 );
	}

	/**
	 * Whether the invitations show: the Pro is not active and nothing turned them off.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public static function active() {
		/**
		 * Filters whether Cart Recovery shows its invitations to the Pro (false: never).
		 *
		 * @since 1.0.0
		 * @param bool $show Whether they show; never while the Pro is active.
		 */
		return ! class_exists( 'Cresta_Cart_Recovery_Pro', false ) && (bool) apply_filters( 'cresta_cr_pro_hints', true );
	}

	/**
	 * One invitation: the badge, the sentence, the link to the Pro and, for one that can be hidden, the link
	 * that hides it.
	 *
	 * @param string $html  The sentence, as HTML already escaped.
	 * @param string $variant Extra class.
	 * @param string $hide  Key of the invitation, for the link that hides it; "" for none.
	 * @return void
	 */
	private static function line( $html, $variant = '', $hide = '' ) {
		?>
		<div class="cresta-cr-pro-hint<?php echo '' !== $variant ? ' ' . esc_attr( $variant ) : ''; ?>">
			<span class="cresta-cr-pro-badge"><?php echo esc_html_x( 'Pro', 'badge of a feature of the Pro', 'crestaproject-cart-recovery' ); ?></span>
			<span class="cresta-cr-pro-hint__text"><?php echo wp_kses_post( $html ); ?></span>
			<span class="cresta-cr-pro-hint__links">
				<a href="<?php echo esc_url( CRESTA_CR_PREMIUM_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Discover Cart Recovery Pro', 'crestaproject-cart-recovery' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'crestaproject-cart-recovery' ); ?></span></a>
				<?php if ( '' !== $hide ) : ?>
					<a class="cresta-cr-pro-hint__hide" href="<?php echo esc_url( wp_nonce_url( Cresta_CR_Admin::url( array( self::HIDE_ARG => $hide ) ), self::HIDE_ARG . '_' . $hide ) ); ?>"><?php esc_html_e( 'Hide', 'crestaproject-cart-recovery' ); ?></a>
				<?php endif; ?>
			</span>
		</div>
		<?php
	}

	/**
	 * Next to the name in the header of every view, as in Cresta Checkout: "LITE" and the link to buy the Pro,
	 * or "PRO" while the Pro is active. The filter cresta_cr_pro_hints takes away the link, not the badge.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function render_edition() {
		if ( class_exists( 'Cresta_Cart_Recovery_Pro', false ) ) {
			echo '<span class="cresta-cr-edition cresta-cr-edition--pro" title="CrestaProject Cart Recovery Pro">' . esc_html_x( 'PRO', 'badge of the PRO add-on', 'crestaproject-cart-recovery' ) . '</span>';
			return;
		}
		echo '<span class="cresta-cr-edition">' . esc_html_x( 'LITE', 'badge of the free plugin', 'crestaproject-cart-recovery' ) . '</span>';
		if ( ! self::active() ) {
			return;
		}
		?>
		<a class="cresta-cr-upgrade" href="<?php echo esc_url( CRESTA_CR_PREMIUM_URL ); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Failed payment recovery, more sequences, smart coupons, dynamic content and more', 'crestaproject-cart-recovery' ); ?>">
			<?php echo wp_kses( Cresta_CR_Admin::icon( 'crown' ), Cresta_CR_Admin::icon_kses() ); ?>
			<span><?php esc_html_e( 'Upgrade to PRO', 'crestaproject-cart-recovery' ); ?></span>
			<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'crestaproject-cart-recovery' ); ?></span>
		</a>
		<?php
	}

	/**
	 * Hide an invitation for the current user, then back to the carts. The nonce is checked first.
	 *
	 * @since  1.0.0
	 * @param string $key Invitation.
	 * @return void
	 */
	public function hide( $key ) {
		$key = in_array( $key, self::HIDEABLE, true ) ? $key : '';
		check_admin_referer( self::HIDE_ARG . '_' . $key );
		if ( '' !== $key ) {
			// Only the known keys: no meta yet reads as "", which is not one.
			$hidden = array_intersect( self::HIDEABLE, array_merge( (array) get_user_meta( get_current_user_id(), self::HIDDEN_META, true ), array( $key ) ) );
			update_user_meta( get_current_user_id(), self::HIDDEN_META, array_values( $hidden ) );
		}
		wp_safe_redirect( Cresta_CR_Admin::url() );
		exit;
	}

	/**
	 * Whether the current user hid an invitation.
	 *
	 * @param string $key Invitation.
	 * @return bool
	 */
	private static function hidden( $key ) {
		return in_array( $key, (array) get_user_meta( get_current_user_id(), self::HIDDEN_META, true ), true );
	}

	/**
	 * On the carts view: the orders not paid in the last 30 days, when there are some.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render_payments() {
		if ( ! self::active() || self::hidden( 'payments' ) ) {
			return;
		}
		$unpaid = $this->plugin->carts()->unpaid_since( Cresta_CR_Carts::now( time() - 30 * DAY_IN_SECONDS ) );
		if ( $unpaid['count'] < 1 ) {
			return;
		}
		$amounts = array();
		foreach ( $unpaid['amounts'] as $currency => $amount ) {
			$amounts[] = wc_price( $amount, array( 'currency' => $currency ) );
		}
		$html = sprintf(
			/* translators: 1: number of orders, 2: their value */
			_n( '<strong>%1$s order was not paid</strong> in the last 30 days (%2$s): the payment failed or never came.', '<strong>%1$s orders were not paid</strong> in the last 30 days (%2$s): the payment failed or never came.', $unpaid['count'], 'crestaproject-cart-recovery' ),
			esc_html( number_format_i18n( $unpaid['count'] ) ),
			implode( ' · ', $amounts )
		) . ' ' . esc_html__( 'Pro sends their customers a reminder with a button to pay that same order, and counts the payments recovered apart.', 'crestaproject-cart-recovery' );
		self::line( $html, 'cresta-cr-pro-hint--numbers', 'payments' );
	}

	/**
	 * Under the sequence: more sequences.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function render_sequence() {
		if ( self::active() ) {
			self::line( esc_html__( 'More sequences, each for the carts that meet its conditions: value, products, new or returning customer, country, language.', 'crestaproject-cart-recovery' ) );
		}
	}

	/**
	 * In the coupon panel of a sequence: the smart coupon.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function coupon_row() {
		if ( ! self::active() ) {
			return;
		}
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Smart coupon', 'crestaproject-cart-recovery' ); ?></th>
			<td><?php self::line( esc_html__( 'A bigger discount at each email with the same code, an amount for each value of the cart, free shipping, only for who has not clicked a link yet.', 'crestaproject-cart-recovery' ), 'cresta-cr-pro-hint--plain' ); ?></td>
		</tr>
		<?php
	}

	/**
	 * In the editor of an email: the dynamic content.
	 *
	 * @since  1.0.0
	 * @param array $sections Sections of the editor.
	 * @return array
	 */
	public function step_section( $sections ) {
		$sections = is_array( $sections ) ? $sections : array();
		if ( self::active() ) {
			$sections[] = array(
				'key'    => 'pro_dynamic',
				'title'  => __( 'Dynamic content', 'crestaproject-cart-recovery' ),
				'render' => function () {
					self::line( esc_html__( 'The email shows a lower price, the last pieces left or products to go with the cart, only when they are true for that cart.', 'crestaproject-cart-recovery' ), 'cresta-cr-pro-hint--plain' );
				},
				'save'   => function ( $step ) {
					return $step;
				},
			);
		}
		return $sections;
	}

	/**
	 * In the settings: what the Pro adds there, in one panel.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function settings_panel() {
		if ( ! self::active() ) {
			return;
		}
		$features = array(
			__( 'Quiet hours', 'crestaproject-cart-recovery' )    => __( 'no reminder reaches your customers at night: one due then goes out in the morning.', 'crestaproject-cart-recovery' ),
			__( 'Store alert', 'crestaproject-cart-recovery' )    => __( 'an email to you when a big cart is abandoned, to call the customer.', 'crestaproject-cart-recovery' ),
			__( 'Weekly summary', 'crestaproject-cart-recovery' ) => __( 'every Monday, last week\'s carts, recoveries and revenue.', 'crestaproject-cart-recovery' ),
			__( 'Early capture', 'crestaproject-cart-recovery' )  => __( 'a small window asks for the email before checkout, so more carts can be reminded.', 'crestaproject-cart-recovery' ),
		);
		Cresta_CR_Admin::panel_open( __( 'More with Pro', 'crestaproject-cart-recovery' ), __( 'Settings that Cart Recovery Pro adds to this page.', 'crestaproject-cart-recovery' ) );
		?>
		<ul class="cresta-cr-pro-list">
			<?php foreach ( $features as $name => $text ) : ?>
				<li><strong><?php echo esc_html( $name ); ?></strong>: <?php echo esc_html( $text ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
		self::line( esc_html__( 'Also failed payment recovery, statistics for each email with CSV export, and more sequences.', 'crestaproject-cart-recovery' ), 'cresta-cr-pro-hint--plain' );
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * On the card of a cart whose order was not paid: the payment reminders.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return void
	 */
	public static function render_unpaid( array $cart ) {
		if ( self::active() && Cresta_CR_Lifecycle::UNPAID === $cart['status'] ) {
			self::line( esc_html__( 'A payment that fails can get its own reminders, with a button to pay this same order.', 'crestaproject-cart-recovery' ), 'cresta-cr-pro-hint--plain' );
		}
	}
}
