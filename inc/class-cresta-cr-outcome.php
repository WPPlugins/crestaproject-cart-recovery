<?php
/**
 * What a paid order means for its cart: recovered, returned on its own, or converted.
 *
 * Plain PHP, tested without WordPress. The honest count of the plugin rests here: a cart is
 * recovered only when the order comes from the session opened by the restore link, or uses the
 * coupon generated for the cart. A click alone is not enough: spam filters open links too, and
 * their session never orders.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outcome of a paid order.
 */
final class Cresta_CR_Outcome {

	/**
	 * Outcome of a paid order for its cart.
	 *
	 * @since  1.0.0
	 * @param bool     $was_abandoned  Whether the cart had been abandoned before the order.
	 * @param bool     $restored       Whether the order comes from a session opened by the restore link.
	 * @param string   $cart_coupon    Coupon generated for the cart, "" when none.
	 * @param string[] $order_coupons  Coupon codes used by the order.
	 * @return string recovered, returned or converted.
	 */
	public static function of( $was_abandoned, $restored, $cart_coupon, array $order_coupons ) {
		if ( $restored || self::uses_coupon( $cart_coupon, $order_coupons ) ) {
			return Cresta_CR_Lifecycle::RECOVERED;
		}
		return $was_abandoned ? Cresta_CR_Lifecycle::RETURNED : Cresta_CR_Lifecycle::CONVERTED;
	}

	/**
	 * Whether the order uses the coupon of the cart. WooCommerce stores codes in lowercase.
	 *
	 * @since  1.0.0
	 * @param string   $cart_coupon   Coupon of the cart.
	 * @param string[] $order_coupons Codes used by the order.
	 * @return bool
	 */
	public static function uses_coupon( $cart_coupon, array $order_coupons ) {
		$cart_coupon = strtolower( trim( (string) $cart_coupon ) );
		if ( '' === $cart_coupon ) {
			return false;
		}
		foreach ( $order_coupons as $code ) {
			if ( is_scalar( $code ) && strtolower( trim( (string) $code ) ) === $cart_coupon ) {
				return true;
			}
		}
		return false;
	}
}
