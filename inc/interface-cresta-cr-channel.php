<?php
/**
 * A channel that delivers the messages of a flow: email in the free plugin, SMS and WhatsApp in the Pro.
 *
 * Channels are registered with the cresta_cr_channels filter, by key; a step says which channel it uses.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A channel of the messages.
 */
interface Cresta_CR_Channel {

	/**
	 * Key of the channel, as written in the steps: email, sms, whatsapp.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function key();

	/**
	 * Deliver the message of a step to the customer of a cart.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @param array $step Step of the flow.
	 * @param array $flow Flow.
	 * @return array ok (bool), error (string, when not ok), data (array, kept with the "sent" event).
	 */
	public function send( array $cart, array $step, array $flow );
}
