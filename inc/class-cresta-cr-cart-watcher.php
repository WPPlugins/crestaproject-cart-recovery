<?php
/**
 * Keeps a saved cart in step with the WooCommerce cart of its session.
 *
 * - The cart changes (products, quantities, totals): the stored lines follow. WooCommerce saves its
 *   session often; a fingerprint kept in the session avoids writing an unchanged cart.
 * - The customer empties the cart: the saved cart closes as excluded / emptied. Not when WooCommerce
 *   empties it for an order: the cart of the order is already linked to it (order_id) when the order
 *   is placed, before the payment, and the order closes it (Cresta_CR_Orders). Paying another order
 *   ("Pay for order", the thank-you page) empties the cart too: that cart stays as it is.
 * - A visit to the cart or the checkout counts as activity: an active cart is not abandoned while
 *   the customer is still there. One write per page, not per request.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps a saved cart in step with the WooCommerce cart.
 */
final class Cresta_CR_Cart_Watcher {

	/**
	 * Capture of the carts.
	 *
	 * @var Cresta_CR_Capture
	 */
	private $capture;

	/**
	 * Storage of the carts.
	 *
	 * @var Cresta_CR_Carts
	 */
	private $carts;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Capture $capture Capture of the carts.
	 * @param Cresta_CR_Carts   $carts   Storage of the carts.
	 */
	public function __construct( Cresta_CR_Capture $capture, Cresta_CR_Carts $carts ) {
		$this->capture = $capture;
		$this->carts   = $carts;

		add_action( 'woocommerce_cart_updated', array( $this, 'cart_updated' ) );
		add_action( 'template_redirect', array( $this, 'page_visit' ) );
	}

	/**
	 * The WooCommerce cart was saved in the session.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function cart_updated() {
		$session = WC()->session;
		if ( ! $session || ! $session->get( Cresta_CR_Capture::SESSION_CART ) || ! WC()->cart ) {
			return;
		}

		if ( WC()->cart->is_empty() ) {
			if ( $this->emptied_for_an_order() ) {
				return;
			}
			$cart = $this->capture->tracked_cart();
			if ( $cart && ! $cart['order_id'] ) {
				$this->capture->exclude( $cart['id'], 'emptied' );
			}
			$session->set( Cresta_CR_Capture::SESSION_CART, null );
			$session->set( Cresta_CR_Capture::SESSION_HASH, null );
			return;
		}

		$snapshot = $this->capture->snapshot();
		if ( $session->get( Cresta_CR_Capture::SESSION_HASH ) === $snapshot['columns']['contents_hash'] ) {
			return;
		}
		$cart = $this->capture->tracked_cart();
		if ( ! $cart ) {
			return;
		}
		$this->carts->update( $cart['id'], array_merge( $snapshot['columns'], array( 'updated_at' => Cresta_CR_Carts::now() ) ), Cresta_CR_Lifecycle::OPEN );
		$session->set( Cresta_CR_Capture::SESSION_HASH, $snapshot['columns']['contents_hash'] );
	}

	/**
	 * A visit to the cart or the checkout keeps an active cart active.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function page_visit() {
		$session = WC()->session;
		$id      = $session ? (int) $session->get( Cresta_CR_Capture::SESSION_CART ) : 0;
		if ( ! $id || ! ( is_cart() || is_checkout() ) || is_order_received_page() ) {
			return;
		}
		$this->carts->update( $id, array( 'updated_at' => Cresta_CR_Carts::now() ), array( Cresta_CR_Lifecycle::ACTIVE ) );
	}

	/**
	 * Whether WooCommerce is emptying the cart for an order, not the customer: a checkout, the payment
	 * of an existing order (classic or Store API), or the thank-you page.
	 *
	 * @return bool
	 */
	private function emptied_for_an_order() {
		foreach ( array( 'woocommerce_checkout_order_processed', 'woocommerce_store_api_checkout_order_processed', 'woocommerce_before_pay_action', 'woocommerce_payment_complete' ) as $action ) {
			if ( did_action( $action ) ) {
				return true;
			}
		}
		return function_exists( 'is_order_received_page' ) && is_order_received_page();
	}
}
