<?php
/**
 * The log of the plugin, when the store turns it on (Settings → Advanced): what happens to the carts,
 * one line each, in the WooCommerce logs (source crestaproject-cart-recovery). Carts by number only, never
 * an email or a name. Errors are logged anyway, by the code that meets them.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The log of the plugin.
 */
final class Cresta_CR_Log {

	/**
	 * Source of the lines in the WooCommerce logs.
	 */
	const SOURCE = 'crestaproject-cart-recovery';

	/**
	 * Hook in, only when the log is on.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings.
	 */
	public function __construct( Cresta_CR_Settings $settings ) {
		if ( ! $settings->get( 'log' ) ) {
			return;
		}
		add_action( 'cresta_cr_cart_captured', array( $this, 'captured' ), 10, 2 );
		add_action( 'cresta_cr_cart_abandoned', array( $this, 'abandoned' ) );
		add_action( 'cresta_cr_message_sent', array( $this, 'sent' ), 10, 2 );
		add_action( 'cresta_cr_cart_restored', array( $this, 'restored' ) );
		add_action( 'cresta_cr_cart_closed', array( $this, 'closed' ), 10, 3 );
		add_action( 'cresta_cr_cart_anonymized', array( $this, 'anonymized' ) );
		add_action( 'cresta_cr_cart_deleted', array( $this, 'deleted' ) );
	}

	/**
	 * Write a line.
	 *
	 * @since  1.0.0
	 * @param string $message Line, in English like the rest of the WooCommerce logs.
	 * @return void
	 */
	public static function write( $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info( $message, array( 'source' => self::SOURCE ) );
		}
	}

	/**
	 * A cart was saved.
	 *
	 * @param int    $cart_id Cart.
	 * @param string $source  Where.
	 * @return void
	 */
	public function captured( $cart_id, $source ) {
		self::write( sprintf( 'Cart #%d saved (%s).', (int) $cart_id, sanitize_key( $source ) ) );
	}

	/**
	 * A cart became abandoned.
	 *
	 * @param int $cart_id Cart.
	 * @return void
	 */
	public function abandoned( $cart_id ) {
		self::write( sprintf( 'Cart #%d abandoned.', (int) $cart_id ) );
	}

	/**
	 * A message went out.
	 *
	 * @param int   $cart_id Cart.
	 * @param array $step    Step.
	 * @return void
	 */
	public function sent( $cart_id, $step ) {
		self::write( sprintf( 'Cart #%1$d: %2$s of step %3$s sent.', (int) $cart_id, isset( $step['channel'] ) ? sanitize_key( $step['channel'] ) : 'message', isset( $step['id'] ) ? sanitize_key( $step['id'] ) : '?' ) );
	}

	/**
	 * A cart was restored from its link.
	 *
	 * @param int $cart_id Cart.
	 * @return void
	 */
	public function restored( $cart_id ) {
		self::write( sprintf( 'Cart #%d restored from its link.', (int) $cart_id ) );
	}

	/**
	 * A cart closed.
	 *
	 * @param int    $cart_id Cart.
	 * @param string $status  New state.
	 * @param string $reason  Reason.
	 * @return void
	 */
	public function closed( $cart_id, $status, $reason ) {
		self::write( sprintf( 'Cart #%1$d closed: %2$s%3$s.', (int) $cart_id, sanitize_key( $status ), '' !== (string) $reason ? ' (' . sanitize_key( $reason ) . ')' : '' ) );
	}

	/**
	 * A cart lost its personal data.
	 *
	 * @param int $cart_id Cart.
	 * @return void
	 */
	public function anonymized( $cart_id ) {
		self::write( sprintf( 'Cart #%d: personal data removed.', (int) $cart_id ) );
	}

	/**
	 * A cart was deleted.
	 *
	 * @param int $cart_id Cart.
	 * @return void
	 */
	public function deleted( $cart_id ) {
		self::write( sprintf( 'Cart #%d deleted.', (int) $cart_id ) );
	}
}
