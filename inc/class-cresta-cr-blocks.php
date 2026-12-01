<?php
/**
 * The Checkout block: privacy notice or consent checkbox under the email field, and their answers.
 *
 * The notice is a forced inner block of the Contact information block (see assets/js/blocks.js):
 * WooCommerce draws forced blocks even when the page does not contain them, right after the email
 * field, so the store's page is never edited. "Don't remember me" and the checkbox talk to the
 * server through extensionCartUpdate (namespace cresta-cr); the cart data of the Store API tells the
 * block the current state, so a reload shows the checkbox as the customer left it.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Checkout block.
 */
final class Cresta_CR_Blocks {

	/**
	 * Namespace of the Store API data and of extensionCartUpdate.
	 */
	const NAMESPACE_NAME = 'cresta-cr';

	/**
	 * Capture of the carts.
	 *
	 * @var Cresta_CR_Capture
	 */
	private $capture;

	/**
	 * Hook into the blocks once WooCommerce has loaded them.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Capture $capture Capture of the carts.
	 */
	public function __construct( Cresta_CR_Capture $capture ) {
		$this->capture = $capture;
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register' ) );
		}
	}

	/**
	 * Register the Store API data, the update callback and the integration.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function register() {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => self::NAMESPACE_NAME,
					'callback'  => array( $this, 'update' ),
				)
			);
		}
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) && class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					'namespace'       => self::NAMESPACE_NAME,
					'data_callback'   => array( $this->capture, 'privacy_state' ),
					'schema_callback' => array( $this, 'schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
		if ( interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-blocks-integration.php';
			$capture = $this->capture;
			add_action(
				'woocommerce_blocks_checkout_block_registration',
				function ( $registry ) use ( $capture ) {
					if ( ! $registry->is_registered( 'crestaproject-cart-recovery' ) ) {
						$registry->register( new Cresta_CR_Blocks_Integration( $capture ) );
					}
				}
			);
		}
	}

	/**
	 * Answers of the block: "Don't remember me" (action forget) and the checkbox (action optin, value).
	 *
	 * @since  1.0.0
	 * @param array $data Data sent by the block.
	 * @return void
	 */
	public function update( $data ) {
		$action = is_array( $data ) && isset( $data['action'] ) ? $data['action'] : '';
		if ( 'forget' === $action ) {
			$this->capture->forget();
		} elseif ( 'optin' === $action ) {
			$this->capture->set_optin( ! empty( $data['value'] ) && true === filter_var( $data['value'], FILTER_VALIDATE_BOOLEAN ) );
		}
	}

	/**
	 * Schema of the Store API data.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public function schema() {
		return array(
			'optin'     => array(
				'description' => 'Whether the customer ticked the consent checkbox.',
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'forgotten' => array(
				'description' => 'Whether the customer chose "Don\'t remember me" in this session.',
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}
}
