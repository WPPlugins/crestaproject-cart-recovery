<?php
/**
 * States of a cart and the moves allowed between them.
 *
 * Plain PHP, tested without WordPress.
 *
 *   active ──abandon──▶ abandoned ──send──▶ recovering ──send──▶ recovering
 *   active, abandoned, recovering ──unpaid──▶ unpaid      (order failed, cancelled or never paid)
 *   abandoned, recovering ──expire──▶ lost                (nothing ordered in time)
 *   active, abandoned, recovering ──exclude──▶ excluded   (with a reason)
 *   any state but a paid one ──paid──▶ recovered | returned | converted (see Cresta_CR_Outcome)
 *
 * A closed state changes only towards a paid order: an unpaid order paid later, a lost or excluded
 * cart whose customer orders after all. Paid states are final.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * States of a cart.
 */
final class Cresta_CR_Lifecycle {

	const ACTIVE     = 'active';
	const ABANDONED  = 'abandoned';
	const RECOVERING = 'recovering';
	const RECOVERED  = 'recovered';
	const RETURNED   = 'returned';
	const CONVERTED  = 'converted';
	const UNPAID     = 'unpaid';
	const LOST       = 'lost';
	const EXCLUDED   = 'excluded';

	/**
	 * States in which the cart is still followed.
	 */
	const OPEN = array( self::ACTIVE, self::ABANDONED, self::RECOVERING );

	/**
	 * States of a cart that ended with a paid order.
	 */
	const PAID = array( self::RECOVERED, self::RETURNED, self::CONVERTED );

	/**
	 * Why a cart was excluded: the customer unsubscribed or chose "Don't remember me", emptied the
	 * cart, another cart took its place (a newer one with the same email, or the cart the order of the
	 * session went to), a rule of the store, the store itself, a request to erase the personal data
	 * (WordPress privacy tools).
	 *
	 * An unpaid cart keeps the status of its order as the reason: failed, cancelled, pending…
	 */
	const REASONS = array( 'unsubscribed', 'forget', 'emptied', 'replaced', 'rule', 'admin', 'erased' );

	/**
	 * Every state.
	 *
	 * @since  1.0.0
	 * @return string[]
	 */
	public static function states() {
		return array( self::ACTIVE, self::ABANDONED, self::RECOVERING, self::RECOVERED, self::RETURNED, self::CONVERTED, self::UNPAID, self::LOST, self::EXCLUDED );
	}

	/**
	 * Whether the cart is still followed.
	 *
	 * @since  1.0.0
	 * @param string $state State.
	 * @return bool
	 */
	public static function is_open( $state ) {
		return in_array( $state, self::OPEN, true );
	}

	/**
	 * Whether the cart may receive a message.
	 *
	 * @since  1.0.0
	 * @param string $state State.
	 * @return bool
	 */
	public static function can_send( $state ) {
		return in_array( $state, array( self::ABANDONED, self::RECOVERING ), true );
	}

	/**
	 * The state after an event.
	 *
	 * @since  1.0.0
	 * @param string $state   Current state.
	 * @param string $event   abandon, send, unpaid, expire, exclude or paid.
	 * @param string $outcome For "paid": recovered, returned or converted.
	 * @return string|null New state, or null when the event does not apply to the state: nothing changes.
	 */
	public static function next( $state, $event, $outcome = '' ) {
		if ( ! in_array( $state, self::states(), true ) ) {
			return null;
		}
		switch ( $event ) {
			case 'abandon':
				return self::ACTIVE === $state ? self::ABANDONED : null;
			case 'send':
				return self::can_send( $state ) ? self::RECOVERING : null;
			case 'unpaid':
				return self::is_open( $state ) ? self::UNPAID : null;
			case 'expire':
				return self::can_send( $state ) ? self::LOST : null;
			case 'exclude':
				return self::is_open( $state ) ? self::EXCLUDED : null;
			case 'paid':
				return ! in_array( $state, self::PAID, true ) && in_array( $outcome, self::PAID, true ) ? $outcome : null;
		}
		return null;
	}
}
