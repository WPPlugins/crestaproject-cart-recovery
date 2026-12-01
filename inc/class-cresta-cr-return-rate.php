<?php
/**
 * How many orders of the store arrive on a later visit: customers who come back on their own.
 *
 * Plain PHP, tested without WordPress. Since 8.5 WooCommerce saves with each order the number of
 * visits of the customer (order attribution, meta _wc_order_attribution_session_count). More than
 * one visit means the order came on a later visit. The time it took to come back cannot be read
 * from those data, so the guided setup keeps the standard delays and uses this share to explain
 * why the coupon is suggested only in the last email.
 *
 * Orders without the data (attribution off, or blocked by the cookie banner) are left out.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share of orders placed on a later visit.
 */
final class Cresta_CR_Return_Rate {

	/**
	 * Fewest orders with the data before the share is shown: below this it says little.
	 */
	const MIN_ORDERS = 20;

	/**
	 * Share of orders placed on a later visit.
	 *
	 * @since  1.0.0
	 * @param array $session_counts Number of visits of each paid order, as saved by WooCommerce.
	 * @return array orders (with valid data), returning (on a later visit), share (0 to 1, null
	 *               without orders) and enough (at least MIN_ORDERS orders).
	 */
	public static function analyze( array $session_counts ) {
		$orders    = 0;
		$returning = 0;
		foreach ( $session_counts as $count ) {
			if ( ! is_numeric( $count ) || (int) $count < 1 || (float) (int) $count !== (float) $count ) {
				continue;
			}
			++$orders;
			if ( (int) $count > 1 ) {
				++$returning;
			}
		}
		return array(
			'orders'    => $orders,
			'returning' => $returning,
			'share'     => $orders > 0 ? (float) $returning / $orders : null,
			'enough'    => $orders >= self::MIN_ORDERS,
		);
	}
}
