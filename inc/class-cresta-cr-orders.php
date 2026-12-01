<?php
/**
 * Orders and carts: the order of a session is linked to its cart, and the order closes the cart.
 *
 * - Link: when the customer places the order (classic checkout, Cresta Checkout, Checkout block), the
 *   cart of the session goes on the order (meta _cresta_cr_cart_id, plus _cresta_cr_restored when the
 *   session came through the restore link) and the order on the cart (order_id). Placed, not created:
 *   the Checkout block makes a draft order as soon as the page opens. From then on the cart gets no
 *   more messages: its order speaks for it. One order closes one cart: another open cart of the same
 *   session closes as excluded / replaced.
 * - Close, on every change of status: paid → recovered, returned or converted (Cresta_CR_Outcome);
 *   failed or cancelled → unpaid. An order still waiting for payment [unpaid_after] minutes after it
 *   was placed → unpaid, through the cart job. A paid order later still turns an unpaid cart into a
 *   paid one.
 * - Orders placed without the session (another device, the phone, the admin) are found by email
 *   before every message (Cresta_CR_Jobs).
 * - The order screen says "Recovered by CrestaProject Cart Recovery", with the cart.
 *
 * Orders only through CRUD and wc_get_orders: HPOS and the old tables alike.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orders and carts.
 */
final class Cresta_CR_Orders {

	/**
	 * Order meta: the cart the order comes from, and the cart restored by the link in its session.
	 */
	const META_CART     = '_cresta_cr_cart_id';
	const META_RESTORED = '_cresta_cr_restored';

	/**
	 * Statuses of an order that will not be paid as it is.
	 */
	const UNPAID = array( 'failed', 'cancelled' );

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
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings.
	 * @param Cresta_CR_Carts    $carts    Carts.
	 * @param Cresta_CR_Events   $events   Events.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, Cresta_CR_Events $events ) {
		$this->settings = $settings;
		$this->carts    = $carts;
		$this->events   = $events;

		add_action( 'woocommerce_checkout_order_processed', array( $this, 'classic_order' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'link' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'order_details' ) );
	}

	/**
	 * Statuses of an order the customer finished: the paid ones, plus "on hold" (bank transfer, cash
	 * on delivery: the checkout is done, the money comes later).
	 *
	 * @since  1.0.0
	 * @return string[]
	 */
	public static function paid_statuses() {
		return array_values( array_unique( array_merge( wc_get_is_paid_statuses(), array( 'on-hold' ) ) ) );
	}

	/**
	 * An order placed from the classic checkout (and Cresta Checkout).
	 *
	 * @since  1.0.0
	 * @param int           $order_id    Order.
	 * @param array         $posted_data Fields of the checkout.
	 * @param WC_Order|null $order       Order.
	 * @return void
	 */
	public function classic_order( $order_id, $posted_data = array(), $order = null ) {
		$this->link( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	/**
	 * Link a placed order and the cart of the session, before the payment.
	 *
	 * Only an order made from the cart of the session: the Store API fires the same action when an
	 * existing order is paid ("Pay for order"), and that order has nothing to do with this cart.
	 *
	 * @since  1.0.0
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function link( $order ) {
		$session = WC()->session;
		$wc_cart = WC()->cart;
		if ( ! $order instanceof WC_Order || ! $session || ! $wc_cart || '' === (string) $order->get_cart_hash() || $order->get_cart_hash() !== $wc_cart->get_cart_hash() ) {
			return;
		}
		$restored = (int) $session->get( Cresta_CR_Recovery::SESSION_RESTORED );
		$tracked  = (int) $session->get( Cresta_CR_Capture::SESSION_CART );

		// A new attempt at the same order keeps its cart; then the cart of the link; then the tracked one.
		$cart = null;
		foreach ( array_unique( array( (int) $order->get_meta( self::META_CART ), $restored, $tracked ) ) as $id ) {
			$found = $id ? $this->carts->get( $id ) : null;
			if ( $found && ! in_array( $found['status'], Cresta_CR_Lifecycle::PAID, true ) ) {
				$cart = $found;
				break;
			}
		}
		if ( ! $cart ) {
			return;
		}

		$order->update_meta_data( self::META_CART, $cart['id'] );
		if ( $restored === $cart['id'] ) {
			$order->update_meta_data( self::META_RESTORED, $cart['id'] );
		} else {
			$order->delete_meta_data( self::META_RESTORED );
		}
		$order->save();

		$data = array( 'order_id' => $order->get_id() );
		if ( Cresta_CR_Lifecycle::is_open( $cart['status'] ) ) {
			$data['next_at'] = Cresta_CR_Carts::now( time() + (int) $this->settings->get( 'unpaid_after' ) * MINUTE_IN_SECONDS );
		}
		$this->carts->update( $cart['id'], $data, self::not_paid() );
		if ( $cart['order_id'] !== $order->get_id() ) {
			$this->events->add(
				$cart['id'],
				'order_linked',
				array_filter(
					array(
						'order'    => $order->get_id(),
						'restored' => $restored === $cart['id'],
					)
				)
			);
		}

		// One order, one cart: another open cart of the session is the same purchase.
		if ( $tracked && $tracked !== $cart['id'] ) {
			$other = $this->carts->get( $tracked );
			if ( $other && ! $other['order_id'] ) {
				$this->carts->move( $other, 'exclude', array(), '', 'replaced' );
			}
			$session->set( Cresta_CR_Capture::SESSION_CART, Cresta_CR_Lifecycle::is_open( $cart['status'] ) ? $cart['id'] : null );
			$session->set( Cresta_CR_Capture::SESSION_HASH, null );
		}
	}

	/**
	 * The status of an order changed: paid, failed or cancelled closes its carts.
	 *
	 * @since  1.0.0
	 * @param int           $order_id Order.
	 * @param string        $from     Old status.
	 * @param string        $to       New status.
	 * @param WC_Order|null $order    Order.
	 * @return void
	 */
	public function status_changed( $order_id, $from, $to, $order = null ) {
		if ( ! in_array( $to, self::paid_statuses(), true ) && ! in_array( $to, self::UNPAID, true ) ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( $this->linked_carts( $order ) as $cart ) {
			$this->settle( $cart, $order );
		}
	}

	/**
	 * Close a cart by its order: paid → recovered, returned or converted; anything else → unpaid,
	 * with the status of the order as the reason ("missing" when the order is gone). The cart job
	 * calls it when the wait for the payment is over.
	 *
	 * @since  1.0.0
	 * @param array          $cart  Cart.
	 * @param WC_Order|false $order Its order.
	 * @param int|null       $now   Current time.
	 * @return string|null New state, null when nothing moved.
	 */
	public function settle( array $cart, $order, $now = null ) {
		if ( $order instanceof WC_Order && $order->has_status( self::paid_statuses() ) ) {
			return $this->carts->move( $cart, 'paid', self::paid_columns( $order ), $this->outcome( $cart, $order ), $this->paid_reason( $cart, $order ), $now );
		}
		$reason = $order instanceof WC_Order ? $order->get_status() : 'missing';
		return $this->carts->move( $cart, 'unpaid', array(), '', $reason, $now );
	}

	/**
	 * Columns a cart takes from the paid order that closes it: the order, and what it cost (the
	 * recovered revenue counts orders, not carts: shipping and discounts change the amount).
	 *
	 * @since  1.0.0
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function paid_columns( WC_Order $order ) {
		return array(
			'order_id'    => $order->get_id(),
			'order_total' => (float) $order->get_total(),
		);
	}

	/**
	 * The first finished order with an email, created since a time.
	 *
	 * @since  1.0.0
	 * @param string $email Email.
	 * @param int    $since Timestamp.
	 * @return WC_Order|null
	 */
	public function paid_since( $email, $since ) {
		if ( ! is_email( $email ) ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'billing_email' => $email,
				'status'        => self::paid_statuses(),
				'date_created'  => '>=' . (int) $since,
				'limit'         => 1,
				'orderby'       => 'date',
				'order'         => 'ASC',
				'type'          => 'shop_order',
			)
		);
		return $orders && $orders[0] instanceof WC_Order ? $orders[0] : null;
	}

	/**
	 * What a finished order means for a cart.
	 *
	 * @since  1.0.0
	 * @param array    $cart  Cart.
	 * @param WC_Order $order Order.
	 * @return string recovered, returned or converted.
	 */
	public function outcome( array $cart, WC_Order $order ) {
		$restored = (int) $order->get_meta( self::META_RESTORED ) === (int) $cart['id'];
		$outcome  = Cresta_CR_Outcome::of( ! empty( $cart['abandoned_at'] ), $restored, (string) $cart['coupon_code'], $order->get_coupon_codes() );
		/**
		 * Filters what a paid order means for its cart.
		 *
		 * @since 1.0.0
		 * @param string   $outcome recovered, returned or converted.
		 * @param array    $cart    Cart.
		 * @param WC_Order $order   Order.
		 */
		$filtered = apply_filters( 'cresta_cr_order_outcome', $outcome, $cart, $order );
		return in_array( $filtered, Cresta_CR_Lifecycle::PAID, true ) ? $filtered : $outcome;
	}

	/**
	 * The reason a cart keeps when a paid order closes it: "" in the free plugin. An add-on that recovered
	 * the order with messages of its own (the payment recovery of the Pro) gives its own reason, and the
	 * indicators of the free plugin leave those carts out of the recovered carts and of their revenue.
	 *
	 * @since  1.0.0
	 * @param array    $cart  Cart.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function paid_reason( array $cart, WC_Order $order ) {
		/**
		 * Filters the reason kept with the paid outcome of a cart.
		 *
		 * @since 1.0.0
		 * @param string   $reason "" in the free plugin.
		 * @param array    $cart   Cart.
		 * @param WC_Order $order  Order.
		 */
		return substr( sanitize_key( (string) apply_filters( 'cresta_cr_paid_reason', '', $cart, $order ) ), 0, 20 );
	}

	/**
	 * The carts of an order: linked when it was placed, or closed by it.
	 *
	 * @since  1.0.0
	 * @param WC_Order $order Order.
	 * @return array[]
	 */
	public function linked_carts( WC_Order $order ) {
		$ids   = $this->carts->ids_by_order( $order->get_id() );
		$ids[] = (int) $order->get_meta( self::META_CART );
		$carts = array();
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$cart = $this->carts->get( $id );
			if ( $cart ) {
				$carts[] = $cart;
			}
		}
		return $carts;
	}

	/**
	 * On the order screen, under the order details: the cart the order recovered.
	 *
	 * @since  1.0.0
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function order_details( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( $this->linked_carts( $order ) as $cart ) {
			if ( Cresta_CR_Lifecycle::RECOVERED !== $cart['status'] ) {
				continue;
			}
			$url = class_exists( 'Cresta_CR_Admin' ) ? Cresta_CR_Admin::url( array( 'cart' => $cart['id'] ) ) : '';
			printf(
				'<p class="form-field form-field-wide cresta-cr-order-recovered">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'Recovered by CrestaProject Cart Recovery:', 'crestaproject-cart-recovery' ),
				esc_url( $url ),
				/* translators: %d: number of the cart */
				esc_html( sprintf( __( 'cart #%d', 'crestaproject-cart-recovery' ), $cart['id'] ) )
			);
			return;
		}
	}

	/**
	 * Every state but the paid ones: a cart can still take an order.
	 *
	 * @return string[]
	 */
	private static function not_paid() {
		return array_values( array_diff( Cresta_CR_Lifecycle::states(), Cresta_CR_Lifecycle::PAID ) );
	}
}
