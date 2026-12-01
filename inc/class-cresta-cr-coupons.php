<?php
/**
 * Coupons of the carts: one per cart, created when the first email that carries it goes out.
 *
 * The store ticks "Include the coupon" on the steps that carry it; type, amount, validity and
 * exclusions belong to the flow. The first ticked step creates a WooCommerce coupon: single use, only
 * for the email of the cart, valid [days] days. Each later ticked step shows the same code and starts
 * the validity again from its own send, so "valid until" in the email is always true. A coupon
 * deleted meanwhile (see cleanup()) is created again.
 *
 * Every day, coupons of the plugin expired for more than 7 days and never used are deleted, so the
 * coupon list of the store does not fill up. When a cart loses its personal data, its coupon loses
 * the email.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coupons of the carts.
 */
final class Cresta_CR_Coupons {

	/**
	 * Coupon meta: the cart the coupon was made for.
	 */
	const META_CART = '_cresta_cr_cart_id';

	/**
	 * Days after their expiry before unused coupons are deleted.
	 */
	const CLEANUP_AFTER_DAYS = 7;

	/**
	 * Coupons deleted per daily run at most.
	 */
	const CLEANUP_BATCH = 200;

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
	 * @param Cresta_CR_Carts  $carts  Carts.
	 * @param Cresta_CR_Events $events Events.
	 */
	public function __construct( Cresta_CR_Carts $carts, Cresta_CR_Events $events ) {
		$this->carts  = $carts;
		$this->events = $events;

		add_action( 'cresta_cr_before_send', array( $this, 'prepare' ), 10, 3 );
		add_action( 'cresta_cr_daily_work', array( $this, 'cleanup' ) );
		add_action( 'cresta_cr_cart_anonymized', array( $this, 'anonymized' ), 10, 2 );
		add_action( 'cresta_cr_cart_deleted', array( $this, 'anonymized' ), 10, 2 );
	}

	/**
	 * The personal data of a cart was removed, or the cart deleted: its coupon still names the email.
	 * Never used → deleted; used → the email goes and the coupon expires now, so it cannot be used by
	 * anyone else.
	 *
	 * @since  1.0.0
	 * @param int   $cart_id Cart.
	 * @param array $cart    The cart before.
	 * @return void
	 */
	public function anonymized( $cart_id, $cart ) {
		$code   = is_array( $cart ) && isset( $cart['coupon_code'] ) ? (string) $cart['coupon_code'] : '';
		$coupon = '' !== $code ? new WC_Coupon( $code ) : null;
		if ( ! $coupon || ! $coupon->get_id() || (int) $coupon->get_meta( self::META_CART ) !== (int) $cart_id ) {
			return;
		}
		if ( 0 === (int) $coupon->get_usage_count() ) {
			$coupon->delete( true );
			return;
		}
		$coupon->set_email_restrictions( array() );
		if ( ! $coupon->get_date_expires() || $coupon->get_date_expires()->getTimestamp() > time() ) {
			$coupon->set_date_expires( time() );
		}
		$coupon->save();
	}

	/**
	 * Before a message goes out: the coupon of the cart is ready when the step carries it.
	 *
	 * @since  1.0.0
	 * @param int        $cart_id Cart.
	 * @param array      $step    Step of the flow.
	 * @param array|null $flow    Flow.
	 * @return string Code of the coupon, "" when the step carries none.
	 */
	public function prepare( $cart_id, $step, $flow ) {
		if ( empty( $step['include_coupon'] ) ) {
			return '';
		}
		$cart = $this->carts->get( $cart_id );
		if ( ! $cart || ! is_email( $cart['email'] ) ) {
			return '';
		}
		$settings = Cresta_CR_Flow::sanitize_coupon( is_array( $flow ) && isset( $flow['coupon'] ) ? $flow['coupon'] : array() );
		$expires  = time() + $settings['days'] * DAY_IN_SECONDS;

		$existing = '' !== (string) $cart['coupon_code'] ? new WC_Coupon( $cart['coupon_code'] ) : null;
		if ( $existing && $existing->get_id() && (int) $existing->get_meta( self::META_CART ) === (int) $cart['id'] ) {
			$existing->set_date_expires( $expires );
			/** This filter is documented below: here the coupon is the one the cart already has. */
			$changed  = apply_filters( 'cresta_cr_coupon_args', $existing, $cart, $step, (array) $flow, false );
			$existing = $changed instanceof WC_Coupon ? $changed : $existing;
			$existing->save();
			return strtoupper( $existing->get_code() );
		}

		$code   = $this->unique_code();
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( $settings['type'] );
		$coupon->set_amount( $settings['amount'] );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_email_restrictions( array( $cart['email'] ) );
		$coupon->set_date_expires( $expires );
		$coupon->set_exclude_sale_items( $settings['exclude_sale'] );
		$coupon->set_individual_use( $settings['individual_use'] );
		/* translators: %d: number of the cart */
		$coupon->set_description( sprintf( __( 'Cart Recovery: coupon of cart #%d', 'crestaproject-cart-recovery' ), (int) $cart['id'] ) );
		$coupon->update_meta_data( self::META_CART, (int) $cart['id'] );
		/**
		 * Filters the coupon of a cart before it is saved for a step that carries it: a new one, or the one
		 * the cart already has, its validity started again (an escalating coupon changes its amount here).
		 *
		 * @since 1.0.0
		 * @param WC_Coupon $coupon Coupon.
		 * @param array     $cart   Cart.
		 * @param array     $step   Step that carries it.
		 * @param array     $flow   Flow.
		 * @param bool      $is_new Whether the coupon is being created now.
		 */
		$coupon = apply_filters( 'cresta_cr_coupon_args', $coupon, $cart, $step, (array) $flow, true );
		if ( ! $coupon instanceof WC_Coupon || ! $coupon->save() ) {
			return '';
		}

		$this->carts->update( $cart['id'], array( 'coupon_code' => strtoupper( $coupon->get_code() ) ) );
		$this->events->add( $cart['id'], 'coupon_created', array( 'code' => strtoupper( $coupon->get_code() ) ), (string) $step['id'] );
		return strtoupper( $coupon->get_code() );
	}

	/**
	 * Delete the coupons of the plugin expired for more than 7 days and never used.
	 *
	 * @since  1.0.0
	 * @param int|null $now Current time.
	 * @return int Coupons deleted.
	 */
	public function cleanup( $now = null ) {
		$now   = is_int( $now ) ? $now : time();
		$ids   = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => self::CLEANUP_BATCH,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily job, on the plugin's own coupons.
					'relation' => 'AND',
					array(
						'key'     => self::META_CART,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'date_expires',
						'value'   => $now - self::CLEANUP_AFTER_DAYS * DAY_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$count = 0;
		foreach ( $ids as $id ) {
			$coupon = new WC_Coupon( $id );
			if ( $coupon->get_id() && 0 === (int) $coupon->get_usage_count() && $coupon->get_date_expires() ) {
				$coupon->delete( true );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * A code no other coupon of the store uses: PREFIX-XXXXXXXX, the prefix in the language of the site.
	 *
	 * @return string
	 */
	private function unique_code() {
		/* translators: prefix of the coupon codes made for abandoned carts, uppercase letters only (CART-AB12CD34). */
		$prefix = _x( 'CART', 'coupon code prefix', 'crestaproject-cart-recovery' );
		do {
			$code = Cresta_CR_Token::coupon_code( $prefix );
		} while ( wc_get_coupon_id_by_code( $code ) );
		return $code;
	}
}
