<?php
/**
 * What a message says about its cart: the variables, the restore and unsubscribe links, the HTML parts.
 *
 * Shared by every channel: the email uses all of it, SMS and WhatsApp of the Pro the plain variables.
 *
 * Variables (see Cresta_CR_Template): plain text {greeting}, {customer_first_name}, {cart_total},
 * {recovery_url}, {coupon_code}, {coupon_amount}, {coupon_expiry}, {store_name}, {unsubscribe_url};
 * HTML built by the plugin {cart_items}, {recovery_button}.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a message says about its cart.
 */
final class Cresta_CR_Messages {

	/**
	 * Where a theme overrides the templates: yourtheme/woocommerce/crestaproject-cart-recovery/.
	 */
	const TEMPLATE_PATH = 'woocommerce/crestaproject-cart-recovery/';

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Storage of the carts.
	 *
	 * @var Cresta_CR_Carts
	 */
	private $carts;

	/**
	 * Secret key of the plugin.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings.
	 * @param Cresta_CR_Carts    $carts    Carts.
	 * @param string             $secret   Secret key of the plugin.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, $secret ) {
		$this->settings = $settings;
		$this->carts    = $carts;
		$this->secret   = (string) $secret;
	}

	/**
	 * Get the restore link of a cart ready for a message: a salt when it has none, and the validity
	 * counted again from now ([link_days] after the last message).
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @param int   $now  Current time.
	 * @return array The cart, updated.
	 */
	public function prepare_link( array $cart, $now ) {
		$data = array( 'token_expires_at' => Cresta_CR_Carts::now( $now + (int) $this->settings->get( 'link_days' ) * DAY_IN_SECONDS ) );
		if ( '' === (string) $cart['token_salt'] ) {
			$data['token_salt'] = Cresta_CR_Token::new_salt();
		}
		$this->carts->update( $cart['id'], $data );
		return array_merge( $cart, $data );
	}

	/**
	 * Full address of a wc-ajax endpoint. WC_AJAX::get_endpoint() gives a relative one, fine for the
	 * scripts of the store but not for an email.
	 *
	 * @since  1.0.0
	 * @param string $action Endpoint.
	 * @return string
	 */
	public static function endpoint( $action ) {
		return add_query_arg( 'wc-ajax', $action, home_url( '/' ) );
	}

	/**
	 * Restore link of a cart.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart, with its salt (see prepare_link()).
	 * @return string "" when the cart has no salt yet.
	 */
	public function recovery_url( array $cart ) {
		$token = Cresta_CR_Token::restore_token( $cart['id'], $cart['email'], (string) $cart['token_salt'], $this->secret );
		if ( '' === $token ) {
			return '';
		}
		return add_query_arg(
			array(
				'c' => (int) $cart['id'],
				't' => $token,
			),
			self::endpoint( 'cresta_cr_restore' )
		);
	}

	/**
	 * Unsubscribe link of a cart.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return string
	 */
	public function unsubscribe_url( array $cart ) {
		return add_query_arg(
			array(
				'c' => (int) $cart['id'],
				's' => Cresta_CR_Token::sign( 'unsubscribe', $cart['id'], $cart['email'], $this->secret ),
			),
			self::endpoint( 'cresta_cr_unsubscribe' )
		);
	}

	/**
	 * Address of the open pixel of a message.
	 *
	 * @since  1.0.0
	 * @param array  $cart    Cart.
	 * @param string $step_id Step.
	 * @return string
	 */
	public function open_url( array $cart, $step_id ) {
		return add_query_arg(
			array(
				'c' => (int) $cart['id'],
				'p' => rawurlencode( $step_id ),
				's' => Cresta_CR_Token::sign( 'open|' . $step_id, $cart['id'], $cart['email'], $this->secret ),
			),
			self::endpoint( 'cresta_cr_open' )
		);
	}

	/**
	 * Variables of a message.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @param array $step Step of the flow.
	 * @param array $flow Flow.
	 * @return array text (name => plain value) and html (name => HTML built by the plugin).
	 */
	public function variables( array $cart, array $step, array $flow ) {
		$name     = isset( $cart['customer']['first_name'] ) ? (string) $cart['customer']['first_name'] : '';
		$currency = (string) $cart['currency'];
		$recovery = $this->recovery_url( $cart );

		$text = array(
			/* translators: %s: first name of the customer */
			'greeting'            => '' !== $name ? sprintf( __( 'Hi %s,', 'crestaproject-cart-recovery' ), $name ) : __( 'Hi,', 'crestaproject-cart-recovery' ),
			'customer_first_name' => $name,
			'cart_total'          => self::plain_price( (float) $cart['subtotal'], $currency ),
			'recovery_url'        => $recovery,
			'store_name'          => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'unsubscribe_url'     => $this->unsubscribe_url( $cart ),
			'coupon_code'         => '',
			'coupon_amount'       => '',
			'coupon_expiry'       => '',
		);
		if ( ! empty( $step['include_coupon'] ) && '' !== (string) $cart['coupon_code'] ) {
			$text = array_merge( $text, $this->coupon_variables( (string) $cart['coupon_code'], $currency ) );
		}

		$html = array(
			'cart_items'      => $this->template(
				'cart-items.php',
				array(
					'lines'    => $this->lines( $cart ),
					'subtotal' => wc_price( (float) $cart['subtotal'], array( 'currency' => $currency ) ),
				)
			),
			'recovery_button' => '' === $recovery ? '' : $this->template(
				'button.php',
				array(
					'url'   => $recovery,
					'label' => '' !== (string) $step['button_text'] ? $step['button_text'] : __( 'Complete your order', 'crestaproject-cart-recovery' ),
				)
			),
		);

		/**
		 * Filters the variables of a message.
		 *
		 * @since 1.0.0
		 * @param array $variables text (plain values, escaped later) and html (HTML printed as it is).
		 * @param array $cart      Cart.
		 * @param array $step      Step of the flow.
		 * @param array $flow      Flow.
		 */
		$variables = apply_filters(
			'cresta_cr_template_vars',
			array(
				'text' => $text,
				'html' => $html,
			),
			$cart,
			$step,
			$flow
		);
		return array(
			'text' => isset( $variables['text'] ) && is_array( $variables['text'] ) ? $variables['text'] : $text,
			'html' => isset( $variables['html'] ) && is_array( $variables['html'] ) ? $variables['html'] : $html,
		);
	}

	/**
	 * A template of the plugin, as overridden by the theme.
	 *
	 * @since  1.0.0
	 * @param string $name Template file, in templates/emails/.
	 * @param array  $args Variables of the template.
	 * @return string
	 */
	public function template( $name, array $args ) {
		return trim( wc_get_template_html( 'emails/' . $name, $args, self::TEMPLATE_PATH, CRESTA_CR_PATH . 'templates/' ) );
	}

	/**
	 * A price as plain text, in a currency: "95,00 €".
	 *
	 * @since  1.0.0
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function plain_price( $amount, $currency ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Variables of a coupon: code, discount and last day.
	 *
	 * @param string $code     Coupon code.
	 * @param string $currency Currency of the cart.
	 * @return array
	 */
	private function coupon_variables( $code, $currency ) {
		$coupon = new WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			return array();
		}
		$amount  = 'percent' === $coupon->get_discount_type()
			? wc_format_localized_decimal( (float) $coupon->get_amount() ) . '%'
			: self::plain_price( (float) $coupon->get_amount(), $currency );
		$expires = $coupon->get_date_expires();
		return array(
			'coupon_code'   => strtoupper( $coupon->get_code() ),
			'coupon_amount' => $amount,
			'coupon_expiry' => $expires ? wc_format_datetime( $expires ) : '',
		);
	}

	/**
	 * Lines of the cart as the email shows them: current product name and image when the product
	 * still exists, the stored ones otherwise. For the template cart-items.php.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return array name, quantity, price (HTML), image (URL or "").
	 */
	public function lines( array $cart ) {
		$with_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		$lines    = array();
		foreach ( $cart['contents'] as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			// Lines stored by an older version or changed by a filter may miss a key.
			$line    = array_merge(
				array(
					'product_id'        => 0,
					'variation_id'      => 0,
					'quantity'          => 1,
					'name'              => '',
					'line_subtotal'     => 0,
					'line_subtotal_tax' => 0,
				),
				$line
			);
			$id      = ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : (int) $line['product_id'];
			$product = $id ? wc_get_product( $id ) : null;
			$image   = '';
			if ( $product ) {
				$image_id = $product->get_image_id();
				if ( ! $image_id && $product->get_parent_id() ) {
					$parent   = wc_get_product( $product->get_parent_id() );
					$image_id = $parent ? $parent->get_image_id() : 0;
				}
				$image = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'woocommerce_gallery_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
			}
			$amount  = (float) $line['line_subtotal'] + ( $with_tax ? (float) $line['line_subtotal_tax'] : 0.0 );
			$lines[] = array(
				'name'     => $product ? wp_strip_all_tags( $product->get_name() ) : (string) $line['name'],
				'quantity' => $line['quantity'],
				'price'    => wc_price( $amount, array( 'currency' => (string) $cart['currency'] ) ),
				'image'    => $image,
			);
		}
		return $lines;
	}
}
