<?php
/**
 * Texts the plugin writes for a new sequence, by position: the first email is a reminder, the ones in
 * between offer help, the last one is the last reminder. The store changes them as it likes; once
 * saved they are its own texts, in the language it wrote them.
 *
 * The coupon box, the button and the footer are added by the email itself (see Cresta_CR_Channel_Email),
 * so these texts only use the variables that make sense to move around.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default texts of the emails.
 */
final class Cresta_CR_Email_Texts {

	/**
	 * Steps of a new sequence: the preset delays, the texts by position, the coupon only in the last email.
	 *
	 * @since  1.0.0
	 * @param int $count Number of emails, at least 1.
	 * @return array Clean steps.
	 */
	public static function default_steps( $count ) {
		$delays = Cresta_CR_Flow::preset_delays( $count );
		$steps  = array();
		foreach ( $delays as $index => $delay ) {
			$steps[] = array_merge(
				self::texts( self::position( $index, count( $delays ) ) ),
				array(
					'id'             => Cresta_CR_Flow::new_step_id(),
					'enabled'        => true,
					'delay_minutes'  => $delay,
					'channel'        => 'email',
					'include_coupon' => count( $delays ) - 1 === $index,
				)
			);
		}
		return Cresta_CR_Flow::sanitize_steps( $steps );
	}

	/**
	 * Position of an email in a sequence: reminder (the first, or the only one), help (in between), last.
	 *
	 * @since  1.0.0
	 * @param int $index Index, from 0.
	 * @param int $count Emails in the sequence.
	 * @return string reminder, help or last.
	 */
	public static function position( $index, $count ) {
		if ( 0 === (int) $index ) {
			return 'reminder';
		}
		return (int) $index === (int) $count - 1 ? 'last' : 'help';
	}

	/**
	 * Texts of an email by position.
	 *
	 * @since  1.0.0
	 * @param string $position reminder, help or last.
	 * @return array subject, preheader, heading, body, button_text.
	 */
	public static function texts( $position ) {
		switch ( $position ) {
			case 'help':
				return array(
					'subject'     => __( 'Any questions about your order?', 'crestaproject-cart-recovery' ),
					'preheader'   => __( "Reply to this email, we're happy to help.", 'crestaproject-cart-recovery' ),
					'heading'     => __( 'Can we help?', 'crestaproject-cart-recovery' ),
					/* translators: keep the variables in braces as they are. */
					'body'        => __( "<p>{greeting}</p><p>your cart is still saved. If something stopped you, such as a question about sizes, shipping or payment, reply to this email: we'll get back to you.</p><p>{cart_items}</p><p>{recovery_button}</p>", 'crestaproject-cart-recovery' ),
					'button_text' => __( 'Back to my cart', 'crestaproject-cart-recovery' ),
				);
			case 'last':
				return array(
					'subject'     => __( 'Last reminder about your cart', 'crestaproject-cart-recovery' ),
					'preheader'   => __( 'This is the last email about your cart.', 'crestaproject-cart-recovery' ),
					'heading'     => __( 'Still thinking about it?', 'crestaproject-cart-recovery' ),
					/* translators: keep the variables in braces as they are. */
					'body'        => __( '<p>{greeting}</p><p>this is our last reminder about the products you left at {store_name}.</p><p>{cart_items}</p><p>{recovery_button}</p>', 'crestaproject-cart-recovery' ),
					'button_text' => __( 'Complete your order', 'crestaproject-cart-recovery' ),
				);
			default:
				return array(
					'subject'     => __( 'You left something in your cart', 'crestaproject-cart-recovery' ),
					'preheader'   => __( 'Your products are still waiting for you.', 'crestaproject-cart-recovery' ),
					'heading'     => __( 'Your cart is waiting', 'crestaproject-cart-recovery' ),
					/* translators: keep the variables in braces as they are. */
					'body'        => __( '<p>{greeting}</p><p>you left these products in your cart at {store_name}. We saved them for you, so you can pick up where you left off.</p><p>{cart_items}</p><p>{recovery_button}</p>', 'crestaproject-cart-recovery' ),
					'button_text' => __( 'Complete your order', 'crestaproject-cart-recovery' ),
				);
		}
	}
}
