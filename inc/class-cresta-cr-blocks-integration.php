<?php
/**
 * Integration that makes the Checkout block load blocks.js.
 *
 * Loaded only once WooCommerce Blocks is there, since it implements one of its interfaces.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Integration that makes the Checkout block load blocks.js.
 */
final class Cresta_CR_Blocks_Integration implements IntegrationInterface {

	/**
	 * Capture of the carts.
	 *
	 * @var Cresta_CR_Capture
	 */
	private $capture;

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Capture $capture Capture of the carts.
	 */
	public function __construct( Cresta_CR_Capture $capture ) {
		$this->capture = $capture;
	}

	/**
	 * Integration name: the script data is read as getSetting( 'crestaproject-cart-recovery_data' ).
	 *
	 * @return string
	 */
	public function get_name() {
		return 'crestaproject-cart-recovery';
	}

	/**
	 * Register the script and the style.
	 *
	 * @return void
	 */
	public function initialize() {
		wp_register_script( 'cresta-cr-blocks', CRESTA_CR_URL . 'assets/js/blocks.js', array( 'wc-blocks-checkout', 'wc-blocks-components', 'wc-blocks-data-store', 'wc-settings', 'wp-data', 'wp-element' ), CRESTA_CR_VERSION, true );
		wp_register_style( 'cresta-cr-checkout', CRESTA_CR_URL . 'assets/css/checkout.css', array(), CRESTA_CR_VERSION );
	}

	/**
	 * Scripts of the block on the front end: none while the plugin is not capturing.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		if ( ! $this->capture->shows_privacy() ) {
			return array();
		}
		wp_enqueue_style( 'cresta-cr-checkout' );
		return array( 'cresta-cr-blocks' );
	}

	/**
	 * Scripts of the block in the editor: none for now.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data for the script: privacy mode and texts.
	 *
	 * @return array
	 */
	public function get_script_data() {
		return array(
			'mode'  => Cresta_Cart_Recovery()->settings()->get( 'privacy_mode' ),
			'texts' => $this->capture->texts(),
		);
	}
}
