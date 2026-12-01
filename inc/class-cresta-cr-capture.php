<?php
/**
 * Capture: saves a cart once there is an email to write to, with the consent the store chose.
 *
 * Three ways in, one rule (capture()):
 * - classic checkout and Cresta Checkout: capture.js sends the fields to ?wc-ajax=cresta_cr_capture
 *   (wc-ajax loads the WooCommerce session and cart, a plain REST request does not);
 * - Checkout block: the block already sends the billing fields, email included, to the Store API
 *   (cart/update-customer): the plugin listens there, with no script of its own;
 * - registered customers: the email is known, the cart is saved when they add a product.
 *
 * Privacy: a notice under the email field with "Don't remember me" (default), or an explicit
 * consent checkbox. "Don't remember me" deletes the cart at once and stops capturing for the
 * session; the email goes on the suppression list. Unticking the consent deletes the cart.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capture of the carts.
 */
final class Cresta_CR_Capture {

	/**
	 * Keys of the WooCommerce session.
	 */
	const SESSION_CART   = 'cresta_cr_cart_id';
	const SESSION_HASH   = 'cresta_cr_cart_hash';
	const SESSION_OPTIN  = 'cresta_cr_optin';
	const SESSION_FORGET = 'cresta_cr_forget';

	/**
	 * User meta of a registered customer who gave the consent once.
	 */
	const USER_OPTIN = 'cresta_cr_optin';

	/**
	 * Nonce action of the requests of capture.js.
	 */
	const NONCE = 'cresta-cr-capture';

	/**
	 * Requests of capture.js allowed per minute from one address.
	 */
	const RATE_LIMIT = 30;

	/**
	 * Customer fields kept with a cart: only what fills in the checkout again.
	 */
	const CUSTOMER_FIELDS = array( 'first_name', 'last_name', 'phone', 'country', 'postcode' );

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Storage of the carts.
	 *
	 * @var Cresta_CR_Carts
	 */
	private $carts;

	/**
	 * Storage of the events.
	 *
	 * @var Cresta_CR_Events
	 */
	private $events;

	/**
	 * Suppression list.
	 *
	 * @var Cresta_CR_Suppressions
	 */
	private $suppressions;

	/**
	 * Secret key of the plugin, for the rate limit key.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings     $settings     Settings.
	 * @param Cresta_CR_Carts        $carts        Carts.
	 * @param Cresta_CR_Events       $events       Events.
	 * @param Cresta_CR_Suppressions $suppressions Suppression list.
	 * @param string                 $secret       Secret key of the plugin.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, Cresta_CR_Events $events, Cresta_CR_Suppressions $suppressions, $secret ) {
		$this->settings     = $settings;
		$this->carts        = $carts;
		$this->events       = $events;
		$this->suppressions = $suppressions;
		$this->secret       = (string) $secret;

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'woocommerce_form_field', array( $this, 'classic_field' ), 10, 2 );
		add_action( 'wc_ajax_cresta_cr_capture', array( $this, 'ajax_capture' ) );
		add_action( 'wc_ajax_cresta_cr_optin', array( $this, 'ajax_optin' ) );
		add_action( 'wc_ajax_cresta_cr_forget', array( $this, 'ajax_forget' ) );
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( $this, 'store_api_customer' ) );
		add_action( 'woocommerce_add_to_cart', array( $this, 'registered_customer' ), 20 );
	}

	/**
	 * Whether the plugin is capturing: turned on by the guided setup.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function enabled() {
		return (bool) $this->settings->get( 'enabled' );
	}

	/**
	 * Texts shown to the customer: the store's own, or the defaults.
	 *
	 * @since  1.0.0
	 * @return array notice, forget, forgotten, optin.
	 */
	public function texts() {
		// A multilingual store: the store's own texts in the language of the page.
		$notice   = Cresta_CR_Multilingual::translate( (string) $this->settings->get( 'notice_text' ), 'settings/notice_text' );
		$optin    = Cresta_CR_Multilingual::translate( (string) $this->settings->get( 'optin_text' ), 'settings/optin_text' );
		$defaults = self::default_texts();
		return array(
			'notice'    => '' !== $notice ? $notice : $defaults['notice'],
			'forget'    => __( "Don't remember me", 'crestaproject-cart-recovery' ),
			'forgotten' => __( "Done: we won't save your cart.", 'crestaproject-cart-recovery' ),
			'optin'     => '' !== $optin ? $optin : $defaults['optin'],
		);
	}

	/**
	 * The texts of the notice and of the checkbox when the store writes none, in the language of the site.
	 *
	 * @since  1.0.0
	 * @return array notice, optin.
	 */
	public static function default_texts() {
		return array(
			'notice' => __( "We save your email and cart so we can remind you if you don't complete your order.", 'crestaproject-cart-recovery' ),
			'optin'  => __( "Remind me about my cart by email if I don't complete my order", 'crestaproject-cart-recovery' ),
		);
	}

	/**
	 * Privacy state of the current customer, for the Checkout block (Store API cart data).
	 *
	 * @since  1.0.0
	 * @return array optin, forgotten.
	 */
	public function privacy_state() {
		$session = $this->session();
		return array(
			'optin'     => $this->has_optin(),
			'forgotten' => $session ? (bool) $session->get( self::SESSION_FORGET ) : false,
		);
	}

	/**
	 * Whether the notice or the checkbox is shown to the current visitor.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function shows_privacy() {
		return $this->enabled() && ! $this->user_excluded();
	}

	/**
	 * Save the current cart with an email, or update the cart already saved for this session.
	 *
	 * @since  1.0.0
	 * @param string $source   classic, blocks, registered, optin, or popup (the window of the Pro).
	 * @param string $email    Email.
	 * @param array  $customer Customer fields (see CUSTOMER_FIELDS).
	 * @return int Cart id, 0 when nothing was saved.
	 */
	public function capture( $source, $email, array $customer ) {
		$session = $this->session();
		if ( ! $this->enabled() || ! $session || ! WC()->cart || WC()->cart->is_empty() ) {
			return 0;
		}
		$email = Cresta_CR_Token::normalize_email( $email );
		if ( ! is_email( $email ) || $session->get( self::SESSION_FORGET ) ) {
			return 0;
		}
		$mode = $this->settings->get( 'privacy_mode' );
		if ( 'optin' === $mode && ! $this->has_optin() ) {
			return 0;
		}
		if ( $this->user_excluded() || Cresta_CR_Settings::is_email_excluded( $email, $this->settings->get( 'excluded_emails' ) ) || $this->suppressions->contains( $email ) ) {
			return 0;
		}
		/**
		 * Filters whether a cart is saved.
		 *
		 * @since 1.0.0
		 * @param bool   $capture Whether to save it.
		 * @param string $email   Email of the customer.
		 * @param string $source  classic, blocks, registered or optin; popup from the Pro.
		 */
		if ( ! apply_filters( 'cresta_cr_should_capture', true, $email, $source ) ) {
			return 0;
		}

		$snapshot = $this->snapshot();
		$now      = Cresta_CR_Carts::now();
		/**
		 * Filters the customer fields saved with the cart, already cleaned: an add-on adds its own (the
		 * consent to SMS given next to the phone). They are saved again at every capture, and removed with
		 * the other personal data of the cart.
		 *
		 * @since 1.0.0
		 * @param array  $fields Field => plain text value.
		 * @param string $email  Email of the customer.
		 * @param string $source classic, blocks, registered or optin; popup from the Pro.
		 */
		$fields = apply_filters( 'cresta_cr_capture_customer', $this->clean_customer( $customer ), $email, $source );
		$data   = array_merge(
			$snapshot['columns'],
			array(
				'email'       => $email,
				'user_id'     => get_current_user_id(),
				'session_key' => substr( (string) $session->get_customer_id(), 0, 64 ),
				'customer'    => is_array( $fields ) ? $fields : array(),
				'currency'    => get_woocommerce_currency(),
				'locale'      => substr( determine_locale(), 0, 20 ),
				'updated_at'  => $now,
			)
		);

		$cart = $this->tracked_cart();
		if ( $cart ) {
			if ( $cart['consent'] !== $mode ) {
				$data['consent']    = $mode;
				$data['consent_at'] = $now;
			}
			$this->carts->update( $cart['id'], $data, Cresta_CR_Lifecycle::OPEN );
			if ( $cart['email'] !== $email ) {
				$this->replace_others( $email, $cart['id'] );
			}
			$id = $cart['id'];
		} else {
			if ( $this->restored_closed( $email ) ) {
				return 0;
			}
			$this->replace_others( $email, 0 );
			$data['consent']    = $mode;
			$data['consent_at'] = $now;
			$id                 = $this->carts->create( $data );
			if ( ! $id ) {
				return 0;
			}
			$this->events->add(
				$id,
				'captured',
				array(
					'source'  => $source,
					'consent' => $mode,
				)
			);
			$session->set( self::SESSION_CART, $id );
			/**
			 * Fires when a cart is saved for the first time.
			 *
			 * @since 1.0.0
			 * @param int    $cart_id Cart.
			 * @param string $source  classic, blocks, registered or optin; popup from the Pro.
			 */
			do_action( 'cresta_cr_cart_captured', $id, $source );
		}
		$session->set( self::SESSION_HASH, $snapshot['columns']['contents_hash'] );
		return $id;
	}

	/**
	 * The consent of the current customer, from the checkbox.
	 *
	 * Given: kept for the session (and for the account of a registered customer), and the cart is
	 * saved if the email is already known. Withdrawn: the saved cart is deleted.
	 *
	 * @since  1.0.0
	 * @param bool $given Whether the box is ticked.
	 * @return void
	 */
	public function set_optin( $given ) {
		$session = $this->session();
		if ( ! $session ) {
			return;
		}
		$session->set( self::SESSION_OPTIN, (bool) $given );
		if ( is_user_logged_in() ) {
			if ( $given ) {
				update_user_meta( get_current_user_id(), self::USER_OPTIN, '1' );
			} else {
				delete_user_meta( get_current_user_id(), self::USER_OPTIN );
			}
		}
		if ( ! $given ) {
			$this->delete_tracked();
			return;
		}
		$customer = WC()->customer;
		if ( $customer && is_email( $customer->get_billing_email() ) ) {
			$this->capture( 'optin', $customer->get_billing_email(), $this->customer_from_wc() );
		}
	}

	/**
	 * "Don't remember me": delete the saved cart, stop capturing for the session, put the email on
	 * the suppression list when it is known.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function forget() {
		$session = $this->session();
		if ( ! $session ) {
			return;
		}
		$cart  = $this->tracked_cart();
		$email = $cart ? $cart['email'] : '';
		if ( '' === $email && WC()->customer ) {
			$email = WC()->customer->get_billing_email();
		}
		$session->set( self::SESSION_FORGET, true );
		$this->delete_tracked();
		if ( is_email( $email ) ) {
			$this->suppressions->add( $email, 'forget' );
		}
	}

	/**
	 * The open cart saved for this session.
	 *
	 * @since  1.0.0
	 * @return array|null
	 */
	public function tracked_cart() {
		$session = $this->session();
		$id      = $session ? (int) $session->get( self::SESSION_CART ) : 0;
		if ( ! $id ) {
			return null;
		}
		$cart = $this->carts->get( $id );
		if ( ! $cart || ! Cresta_CR_Lifecycle::is_open( $cart['status'] ) ) {
			$session->set( self::SESSION_CART, null );
			$session->set( self::SESSION_HASH, null );
			return null;
		}
		return $cart;
	}

	/**
	 * Close a cart that is still followed: the customer emptied it, a newer cart replaced it, a rule
	 * or the store excluded it.
	 *
	 * @since  1.0.0
	 * @param int    $id     Cart.
	 * @param string $reason One of Cresta_CR_Lifecycle::REASONS.
	 * @return bool Whether it was closed.
	 */
	public function exclude( $id, $reason ) {
		$cart = $this->carts->get( $id );
		return $cart && null !== $this->carts->move( $cart, 'exclude', array(), '', $reason );
	}

	/**
	 * Lines, fingerprint and totals of the current cart, as columns of the carts table.
	 *
	 * @since  1.0.0
	 * @return array columns (contents, contents_hash, subtotal, total).
	 */
	public function snapshot() {
		$cart  = WC()->cart;
		$lines = array();
		foreach ( $cart->get_cart() as $item ) {
			$product = isset( $item['data'] ) && $item['data'] instanceof WC_Product ? $item['data'] : null;
			$lines[] = Cresta_CR_Snapshot::line( $item, $product ? $product->get_name() : '' );
		}
		$total    = (float) $cart->get_total( 'edit' );
		$subtotal = (float) $cart->get_subtotal() + ( $cart->display_prices_including_tax() ? (float) $cart->get_subtotal_tax() : 0.0 );
		return array(
			'columns' => array(
				'contents'      => $lines,
				'contents_hash' => Cresta_CR_Snapshot::hash( $lines, $total ),
				'subtotal'      => round( $subtotal, 4 ),
				'total'         => round( $total, 4 ),
			),
		);
	}

	/**
	 * Script of the classic checkout and the style of the notice, on the checkout page.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function enqueue() {
		if ( ! $this->shows_privacy() || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		wp_enqueue_style( 'cresta-cr-checkout', CRESTA_CR_URL . 'assets/css/checkout.css', array(), CRESTA_CR_VERSION );
		wp_enqueue_script( 'cresta-cr-capture', CRESTA_CR_URL . 'assets/js/capture.js', array(), CRESTA_CR_VERSION, true );
		wp_add_inline_script(
			'cresta-cr-capture',
			'window.crestaCrCapture = ' . wp_json_encode(
				array(
					'endpoint' => WC_AJAX::get_endpoint( '%%endpoint%%' ),
					'nonce'    => wp_create_nonce( self::NONCE ),
					'mode'     => $this->settings->get( 'privacy_mode' ),
					'texts'    => $this->texts(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The notice or the checkbox under the email field of the classic checkout (Cresta Checkout too).
	 *
	 * @since  1.0.0
	 * @param string $field Field HTML.
	 * @param string $key   Field key.
	 * @return string
	 */
	public function classic_field( $field, $key ) {
		if ( 'billing_email' !== $key || ! $this->shows_privacy() || ! is_checkout() ) {
			return $field;
		}
		$texts = $this->texts();
		$state = $this->privacy_state();

		if ( 'optin' === $this->settings->get( 'privacy_mode' ) ) {
			return $field . '<p class="form-row form-row-wide cresta-cr-optin"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">'
				. '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="cresta_cr_optin" value="1"' . ( $state['optin'] ? ' checked' : '' ) . '> '
				. '<span>' . esc_html( $texts['optin'] ) . '</span></label></p>';
		}
		if ( $state['forgotten'] ) {
			return $field . '<p class="form-row form-row-wide cresta-cr-notice" id="cresta-cr-notice">' . esc_html( $texts['forgotten'] ) . '</p>';
		}
		return $field . '<p class="form-row form-row-wide cresta-cr-notice" id="cresta-cr-notice">' . esc_html( $texts['notice'] )
			. ' <a href="#" class="cresta-cr-forget" role="button">' . esc_html( $texts['forget'] ) . '</a></p>';
	}

	/**
	 * Fields sent by capture.js.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function ajax_capture() {
		$this->verify_request();
		$customer = array();
		foreach ( self::CUSTOMER_FIELDS as $field ) {
			$customer[ $field ] = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request().
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request().
		$this->capture( 'classic', $email, $customer );
		wp_send_json_success();
	}

	/**
	 * The consent checkbox of the classic checkout.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function ajax_optin() {
		$this->verify_request();
		$this->set_optin( isset( $_POST['value'] ) && '1' === $_POST['value'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request().
		wp_send_json_success();
	}

	/**
	 * "Don't remember me" of the classic checkout.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function ajax_forget() {
		$this->verify_request();
		$this->forget();
		wp_send_json_success();
	}

	/**
	 * Billing fields sent by the Checkout block.
	 *
	 * @since  1.0.0
	 * @param WC_Customer $customer Customer, updated from the request.
	 * @return void
	 */
	public function store_api_customer( $customer ) {
		if ( ! $this->enabled() || ! $customer instanceof WC_Customer ) {
			return;
		}
		$this->capture( 'blocks', $customer->get_billing_email(), $this->customer_from_wc( $customer ) );
	}

	/**
	 * A registered customer added a product: the email is known.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function registered_customer() {
		if ( ! $this->enabled() || ! is_user_logged_in() || ! WC()->customer ) {
			return;
		}
		$email = WC()->customer->get_billing_email();
		if ( ! is_email( $email ) ) {
			$email = wp_get_current_user()->user_email;
		}
		$this->capture( 'registered', $email, $this->customer_from_wc() );
	}

	/**
	 * Close the other open carts with an email: one cart per email, the newest.
	 *
	 * @param string $email     Email.
	 * @param int    $except_id Cart that stays.
	 * @return void
	 */
	private function replace_others( $email, $except_id ) {
		foreach ( $this->carts->open_ids_by_email( $email, $except_id ) as $id ) {
			$this->exclude( $id, 'replaced' );
		}
	}

	/**
	 * Whether this session restored, through its link, a closed cart of the same email (lost, unpaid,
	 * excluded). That cart takes the order if one comes; a new cart would start the reminders again
	 * for a customer who already had them all, and count the same purchase twice.
	 *
	 * @param string $email Email, normalized.
	 * @return bool
	 */
	private function restored_closed( $email ) {
		$session = $this->session();
		$id      = $session ? (int) $session->get( Cresta_CR_Recovery::SESSION_RESTORED ) : 0;
		$cart    = $id ? $this->carts->get( $id ) : null;
		return $cart && $cart['email'] === $email && ! Cresta_CR_Lifecycle::is_open( $cart['status'] ) && ! in_array( $cart['status'], Cresta_CR_Lifecycle::PAID, true );
	}

	/**
	 * Delete the cart saved for this session.
	 *
	 * @return void
	 */
	private function delete_tracked() {
		$session = $this->session();
		$cart    = $this->tracked_cart();
		if ( $cart ) {
			$this->carts->delete( $cart['id'] );
		}
		if ( $session ) {
			$session->set( self::SESSION_CART, null );
			$session->set( self::SESSION_HASH, null );
		}
	}

	/**
	 * Whether the current customer gave the consent: in this session, or once with their account.
	 *
	 * @return bool
	 */
	private function has_optin() {
		$session = $this->session();
		if ( $session && $session->get( self::SESSION_OPTIN ) ) {
			return true;
		}
		return is_user_logged_in() && '1' === get_user_meta( get_current_user_id(), self::USER_OPTIN, true );
	}

	/**
	 * Whether the visitor has a role the store excluded.
	 *
	 * @return bool
	 */
	private function user_excluded() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		return (bool) array_intersect( (array) wp_get_current_user()->roles, (array) $this->settings->get( 'excluded_roles' ) );
	}

	/**
	 * Customer fields from the WooCommerce customer.
	 *
	 * @param WC_Customer|null $customer Customer, the current one when null.
	 * @return array
	 */
	private function customer_from_wc( $customer = null ) {
		$customer = $customer ? $customer : WC()->customer;
		if ( ! $customer instanceof WC_Customer ) {
			return array();
		}
		return array(
			'first_name' => $customer->get_billing_first_name(),
			'last_name'  => $customer->get_billing_last_name(),
			'phone'      => $customer->get_billing_phone(),
			'country'    => $customer->get_billing_country(),
			'postcode'   => $customer->get_billing_postcode(),
		);
	}

	/**
	 * Customer fields as stored: known fields only, plain text, empty ones left out.
	 *
	 * @param array $customer Fields.
	 * @return array
	 */
	private function clean_customer( array $customer ) {
		$clean = array();
		foreach ( self::CUSTOMER_FIELDS as $field ) {
			$value = isset( $customer[ $field ] ) ? Cresta_CR_Text::plain( $customer[ $field ], 100 ) : '';
			if ( '' !== $value ) {
				$clean[ $field ] = $value;
			}
		}
		return $clean;
	}

	/**
	 * Nonce (action NONCE, field "security") and rate limit of the requests of capture.js, and of the window
	 * of the Pro. Stops the request when they fail.
	 *
	 * The limit counts requests per address for a minute, under a keyed hash of the address: the
	 * address itself is never stored.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function verify_request() {
		if ( ! check_ajax_referer( self::NONCE, 'security', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$key   = 'cresta_cr_rl_' . substr( hash_hmac( 'sha256', (string) WC_Geolocation::get_ip_address(), $this->secret ), 0, 24 );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATE_LIMIT ) {
			wp_send_json_error( null, 429 );
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
	}

	/**
	 * The WooCommerce session, when there is one.
	 *
	 * @return WC_Session|null
	 */
	private function session() {
		return function_exists( 'WC' ) && WC()->session ? WC()->session : null;
	}
}
