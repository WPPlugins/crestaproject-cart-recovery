<?php
/**
 * Names of states, reasons, events and consent modes, as the store and the customer read them:
 * in the export of personal data, and in the admin.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Readable names.
 */
final class Cresta_CR_Labels {

	/**
	 * Name of a state of a cart.
	 *
	 * @since  1.0.0
	 * @param string $state State.
	 * @return string
	 */
	public static function status( $state ) {
		$labels = array(
			Cresta_CR_Lifecycle::ACTIVE     => __( 'Active', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::ABANDONED  => __( 'Abandoned', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::RECOVERING => __( 'Recovering', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::RECOVERED  => __( 'Recovered', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::RETURNED   => __( 'Returned on its own', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::CONVERTED  => __( 'Converted', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::UNPAID     => __( 'Order not paid', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::LOST       => __( 'Lost', 'crestaproject-cart-recovery' ),
			Cresta_CR_Lifecycle::EXCLUDED   => __( 'Excluded', 'crestaproject-cart-recovery' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : (string) $state;
	}

	/**
	 * Why a cart closed: excluded, unpaid (the status of the order) or lost.
	 *
	 * @since  1.0.0
	 * @param string $reason Reason.
	 * @return string "" when there is none.
	 */
	public static function reason( $reason ) {
		$labels = array(
			'unsubscribed' => __( 'Unsubscribed', 'crestaproject-cart-recovery' ),
			'unsubscribe'  => __( 'Unsubscribed', 'crestaproject-cart-recovery' ),
			'forget'       => __( '"Don\'t remember me"', 'crestaproject-cart-recovery' ),
			'emptied'      => __( 'Cart emptied', 'crestaproject-cart-recovery' ),
			'replaced'     => __( 'Replaced by another cart', 'crestaproject-cart-recovery' ),
			'rule'         => __( 'Exclusion rule', 'crestaproject-cart-recovery' ),
			'admin'        => __( 'Excluded by the store', 'crestaproject-cart-recovery' ),
			'erased'       => __( 'Personal data erased', 'crestaproject-cart-recovery' ),
			'unavailable'  => __( 'Products no longer available', 'crestaproject-cart-recovery' ),
			'missing'      => __( 'Order deleted', 'crestaproject-cart-recovery' ),
		);
		if ( '' === (string) $reason ) {
			return '';
		}
		/**
		 * Filters the names of the reasons a cart closes with (an add-on adds its own).
		 *
		 * @since 1.0.0
		 * @param array $labels Reason => name.
		 */
		$labels = (array) apply_filters( 'cresta_cr_reason_labels', $labels );
		if ( isset( $labels[ $reason ] ) ) {
			return $labels[ $reason ];
		}
		return function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $reason ) : (string) $reason;
	}

	/**
	 * Name of an event of the timeline.
	 *
	 * @since  1.0.0
	 * @param string $type Type.
	 * @return string
	 */
	public static function event( $type ) {
		$labels = array(
			'captured'       => __( 'Cart saved', 'crestaproject-cart-recovery' ),
			'abandoned'      => __( 'Abandoned', 'crestaproject-cart-recovery' ),
			'sent'           => __( 'Reminder sent', 'crestaproject-cart-recovery' ),
			'send_failed'    => __( 'Reminder not sent', 'crestaproject-cart-recovery' ),
			'skipped'        => __( 'Reminder skipped', 'crestaproject-cart-recovery' ),
			'opened'         => __( 'Email opened', 'crestaproject-cart-recovery' ),
			'clicked'        => __( 'Link clicked', 'crestaproject-cart-recovery' ),
			'restored'       => __( 'Cart restored', 'crestaproject-cart-recovery' ),
			'coupon_created' => __( 'Coupon created', 'crestaproject-cart-recovery' ),
			'order_linked'   => __( 'Order placed', 'crestaproject-cart-recovery' ),
			'closed'         => __( 'Closed', 'crestaproject-cart-recovery' ),
			'unsubscribed'   => __( 'Unsubscribed', 'crestaproject-cart-recovery' ),
			'anonymized'     => __( 'Personal data removed', 'crestaproject-cart-recovery' ),
			'link_renewed'   => __( 'New restore link', 'crestaproject-cart-recovery' ),
		);
		/**
		 * Filters the names of the events of the timeline (an add-on adds its own).
		 *
		 * @since 1.0.0
		 * @param array $labels Type => name.
		 */
		$labels = (array) apply_filters( 'cresta_cr_event_labels', $labels );
		return isset( $labels[ $type ] ) ? $labels[ $type ] : (string) $type;
	}

	/**
	 * Name of a channel of the messages.
	 *
	 * @since  1.0.0
	 * @param string $key Key: email, sms, whatsapp.
	 * @return string
	 */
	public static function channel( $key ) {
		/**
		 * Filters the names of the channels of the messages (the Pro adds SMS and WhatsApp).
		 *
		 * @since 1.0.0
		 * @param array $labels Key => name.
		 */
		$labels = (array) apply_filters( 'cresta_cr_channel_labels', array( 'email' => __( 'Email', 'crestaproject-cart-recovery' ) ) );
		return isset( $labels[ $key ] ) ? (string) $labels[ $key ] : (string) $key;
	}

	/**
	 * Name of a step of a flow, by its place: "Email 2", "SMS 3".
	 *
	 * @since  1.0.0
	 * @param array $step   Step.
	 * @param int   $number Place in the flow, from 1.
	 * @return string
	 */
	public static function step( array $step, $number ) {
		$channel = isset( $step['channel'] ) ? (string) $step['channel'] : 'email';
		if ( 'email' === $channel ) {
			/* translators: %d: place of the email in the sequence */
			return sprintf( __( 'Email %d', 'crestaproject-cart-recovery' ), (int) $number );
		}
		/* translators: 1: name of the channel, such as SMS, 2: place of the message in the sequence */
		return sprintf( __( '%1$s %2$d', 'crestaproject-cart-recovery' ), self::channel( $channel ), (int) $number );
	}

	/**
	 * How the cart was saved: the privacy mode of the checkout at that moment.
	 *
	 * @since  1.0.0
	 * @param string $mode notice or optin.
	 * @return string
	 */
	public static function consent( $mode ) {
		$labels = array(
			'notice' => __( 'Notice under the email field', 'crestaproject-cart-recovery' ),
			'optin'  => __( 'Consent given with the checkbox', 'crestaproject-cart-recovery' ),
		);
		return isset( $labels[ $mode ] ) ? $labels[ $mode ] : (string) $mode;
	}

	/**
	 * A stored UTC date in the date and time format of the site.
	 *
	 * @since  1.0.0
	 * @param string|null $datetime UTC datetime.
	 * @return string "" when there is none.
	 */
	public static function date( $datetime ) {
		$time = Cresta_CR_Carts::timestamp( $datetime );
		return null === $time ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
