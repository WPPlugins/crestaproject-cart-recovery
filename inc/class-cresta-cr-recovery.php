<?php
/**
 * The restore link of the emails: ?wc-ajax=cresta_cr_restore&c=<cart>&t=<token>.
 *
 * The wc-ajax endpoint always reaches PHP with the WooCommerce session and cart loaded, and WooCommerce answers it
 * with no-cache headers: page caches leave it alone. The link:
 * 1. checks the token (a signature of cart, email and salt, see Cresta_CR_Token) and its validity;
 *    a cart already ordered sends the customer to the shop with a notice;
 * 2. empties the current cart and puts the products back, variations and extra data included;
 *    products no longer for sale are listed in a notice;
 * 3. fills in the customer fields (billing, and the shipping name when empty: the Checkout block shows
 *    the shipping address first); the email first, because the coupon may be limited to it;
 * 4. applies the coupon of the cart when it is still valid;
 * 5. records "clicked" and "restored", marks the session (Cresta_CR_Orders links the order to this cart);
 * 6. redirects to the checkout (or the cart) without the token in the address, with a notice of its own.
 *
 * It never logs anyone in: a forwarded email must not open an account.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The restore link.
 */
final class Cresta_CR_Recovery {

	/**
	 * Session key: the cart restored in this session through its link.
	 */
	const SESSION_RESTORED = 'cresta_cr_restored';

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
	 * Secret key of the plugin.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings.
	 * @param Cresta_CR_Carts    $carts    Carts.
	 * @param Cresta_CR_Events   $events   Events.
	 * @param string             $secret   Secret key of the plugin.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, Cresta_CR_Events $events, $secret ) {
		$this->settings = $settings;
		$this->carts    = $carts;
		$this->events   = $events;
		$this->secret   = (string) $secret;

		add_action( 'wc_ajax_cresta_cr_restore', array( $this, 'restore' ) );
	}

	/**
	 * Handle a click on the restore link.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function restore() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the signature in the link is the check.
		$id    = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0;
		$token = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '';
		// phpcs:enable
		$cart = $this->valid_cart( $id, $token );

		// A new visitor has no session yet: without one, even the notices below would be lost.
		$session = WC()->session;
		if ( ! $session->has_session() ) {
			$session->set_customer_session_cookie( true );
		}

		if ( ! $cart ) {
			wc_add_notice( __( 'This link is not valid or has expired.', 'crestaproject-cart-recovery' ), 'error' );
			$this->redirect( wc_get_page_permalink( 'shop' ) );
		}
		$this->events->add( $cart['id'], 'clicked' );

		if ( in_array( $cart['status'], Cresta_CR_Lifecycle::PAID, true ) ) {
			wc_add_notice( __( 'This order has already been completed.', 'crestaproject-cart-recovery' ), 'notice' );
			$this->redirect( wc_get_page_permalink( 'shop' ) );
		}

		/**
		 * Filters where the link of a valid cart leads instead of restoring it: an add-on that recovers the
		 * payment of the order of the cart sends the customer to pay that same order.
		 *
		 * @since 1.0.0
		 * @param string $url  Address on this site, "" to restore the cart.
		 * @param array  $cart Cart.
		 */
		$target = (string) apply_filters( 'cresta_cr_restore_target', '', $cart );
		if ( '' !== $target ) {
			$this->redirect( $target );
		}

		WC()->cart->empty_cart();
		$missing = $this->restore_lines( $cart );
		$this->fill_customer( $cart );
		$coupon = $this->apply_coupon( $cart );

		// Only the notices of the plugin: not WooCommerce's own about each product or the coupon.
		wc_clear_notices();
		if ( WC()->cart->is_empty() ) {
			wc_add_notice( __( 'The products of your cart are no longer available.', 'crestaproject-cart-recovery' ), 'error' );
		} else {
			wc_add_notice( '' !== $coupon ? __( 'We restored your cart and applied your discount.', 'crestaproject-cart-recovery' ) : __( 'We restored your cart.', 'crestaproject-cart-recovery' ), 'success' );
			if ( $missing ) {
				/* translators: %s: names of the products, separated by commas */
				wc_add_notice( sprintf( __( 'No longer available: %s.', 'crestaproject-cart-recovery' ), implode( ', ', $missing ) ), 'notice' );
			}
		}
		if ( ! is_user_logged_in() && email_exists( $cart['email'] ) ) {
			wc_add_notice( __( 'This email belongs to an account: log in to see your details and orders.', 'crestaproject-cart-recovery' ), 'notice' );
		}

		// The session now holds this cart: an open one is tracked again; a closed one (lost, unpaid,
		// unsubscribed) takes the order if one comes, without starting a new cart (see Capture).
		$session->set( self::SESSION_RESTORED, (int) $cart['id'] );
		$session->set( Cresta_CR_Capture::SESSION_CART, Cresta_CR_Lifecycle::is_open( $cart['status'] ) ? (int) $cart['id'] : null );
		$session->set( Cresta_CR_Capture::SESSION_HASH, null );
		$this->events->add(
			$cart['id'],
			'restored',
			array_filter(
				array(
					'missing' => count( $missing ),
					'coupon'  => $coupon,
				)
			)
		);
		/**
		 * Fires after a cart was restored from its link.
		 *
		 * @since 1.0.0
		 * @param int $cart_id Cart.
		 */
		do_action( 'cresta_cr_cart_restored', (int) $cart['id'] );

		$this->redirect( 'cart' === $this->settings->get( 'landing' ) ? wc_get_cart_url() : wc_get_checkout_url() );
	}

	/**
	 * The cart of a link, if the token is its own and still valid.
	 *
	 * @param int    $id    Cart.
	 * @param string $token Token.
	 * @return array|null
	 */
	private function valid_cart( $id, $token ) {
		$cart = $id ? $this->carts->get( $id ) : null;
		if ( ! $cart || '' === $cart['email'] || ! Cresta_CR_Token::verify_restore( $token, $cart['id'], $cart['email'], (string) $cart['token_salt'], $this->secret ) ) {
			return null;
		}
		$expires = Cresta_CR_Carts::timestamp( $cart['token_expires_at'] );
		return null !== $expires && $expires >= time() ? $cart : null;
	}

	/**
	 * Put the lines of the cart back in the WooCommerce cart.
	 *
	 * @param array $cart Cart.
	 * @return string[] Names of the products that could not be added.
	 */
	private function restore_lines( array $cart ) {
		$missing = array();
		foreach ( $cart['contents'] as $line ) {
			if ( ! is_array( $line ) || empty( $line['product_id'] ) ) {
				continue;
			}
			/**
			 * Filters the extra data of a line before it goes back in the cart (add-ons, personalisations).
			 *
			 * @since 1.0.0
			 * @param array $item_data Extra data of the line.
			 * @param array $line      Stored line.
			 * @param array $cart      Cart.
			 */
			$item_data = apply_filters( 'cresta_cr_restore_item_data', isset( $line['item_data'] ) && is_array( $line['item_data'] ) ? $line['item_data'] : array(), $line, $cart );
			$added     = false;
			try {
				$added = WC()->cart->add_to_cart(
					(int) $line['product_id'],
					isset( $line['quantity'] ) ? $line['quantity'] : 1,
					isset( $line['variation_id'] ) ? (int) $line['variation_id'] : 0,
					isset( $line['variation'] ) && is_array( $line['variation'] ) ? $line['variation'] : array(),
					is_array( $item_data ) ? $item_data : array()
				);
			} catch ( Exception $e ) {
				$added = false;
			}
			if ( ! $added ) {
				$missing[] = isset( $line['name'] ) && '' !== $line['name'] ? (string) $line['name'] : '#' . (int) $line['product_id'];
			}
		}
		return $missing;
	}

	/**
	 * Fill in the checkout with the customer fields of the cart. The email comes first: the coupon
	 * may be limited to it.
	 *
	 * @param array $cart Cart.
	 * @return void
	 */
	private function fill_customer( array $cart ) {
		$customer = WC()->customer;
		if ( ! $customer ) {
			return;
		}
		$fields = $cart['customer'];
		if ( ! is_user_logged_in() || '' === $customer->get_billing_email() ) {
			$customer->set_billing_email( $cart['email'] );
		}
		$setters = array(
			'first_name' => array( 'set_billing_first_name', 'get_billing_first_name' ),
			'last_name'  => array( 'set_billing_last_name', 'get_billing_last_name' ),
			'phone'      => array( 'set_billing_phone', 'get_billing_phone' ),
			'country'    => array( 'set_billing_country', 'get_billing_country' ),
			'postcode'   => array( 'set_billing_postcode', 'get_billing_postcode' ),
		);
		foreach ( $setters as $field => $methods ) {
			if ( ! empty( $fields[ $field ] ) && '' === (string) $customer->{$methods[1]}() ) {
				$customer->{$methods[0]}( (string) $fields[ $field ] );
			}
		}
		if ( ! empty( $fields['first_name'] ) && '' === $customer->get_shipping_first_name() ) {
			$customer->set_shipping_first_name( (string) $fields['first_name'] );
		}
		if ( ! empty( $fields['last_name'] ) && '' === $customer->get_shipping_last_name() ) {
			$customer->set_shipping_last_name( (string) $fields['last_name'] );
		}
		if ( ! empty( $fields['postcode'] ) && '' === $customer->get_shipping_postcode() && ( empty( $fields['country'] ) || $customer->get_shipping_country() === $fields['country'] ) ) {
			$customer->set_shipping_postcode( (string) $fields['postcode'] );
		}
		$customer->save();
	}

	/**
	 * Apply the coupon of the cart, quietly skipped when it is no longer valid (expired, used).
	 *
	 * @param array $cart Cart.
	 * @return string Code applied, "" when none.
	 */
	private function apply_coupon( array $cart ) {
		$code = (string) $cart['coupon_code'];
		if ( '' === $code || WC()->cart->is_empty() ) {
			return '';
		}
		$coupon = new WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			return '';
		}
		$valid = ( new WC_Discounts( WC()->cart ) )->is_coupon_valid( $coupon );
		if ( true !== $valid || WC()->cart->has_discount( $coupon->get_code() ) ) {
			return WC()->cart->has_discount( $coupon->get_code() ) ? $code : '';
		}
		return WC()->cart->apply_coupon( $coupon->get_code() ) ? $code : '';
	}

	/**
	 * Send the customer on and stop.
	 *
	 * @param string $url Destination.
	 * @return void
	 */
	private function redirect( $url ) {
		wp_safe_redirect( $url ? $url : home_url( '/' ) );
		exit;
	}
}
