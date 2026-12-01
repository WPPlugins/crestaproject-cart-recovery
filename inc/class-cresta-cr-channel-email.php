<?php
/**
 * The email channel: reminder emails in the style of the WooCommerce emails.
 *
 * The text of the step (written by the store, filtered with wp_kses_post) gets its variables, then the
 * plugin adds what every email needs: the coupon box when the step carries the coupon and the text
 * does not show the code, the button when the text has no restore link, the unsubscribe line always.
 * Header, footer, colours, sender and inline styles come from WooCommerce (its email header and footer
 * around the content, WC_Emails::send()); wp_mail delivers, so any SMTP plugin works.
 *
 * Headers: List-Unsubscribe and List-Unsubscribe-Post, for one-click unsubscribe from the mail app.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The email channel.
 */
final class Cresta_CR_Channel_Email implements Cresta_CR_Channel {

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Variables and links of the messages.
	 *
	 * @var Cresta_CR_Messages
	 */
	private $messages;

	/**
	 * Error reported by wp_mail during a send.
	 *
	 * @var string
	 */
	private $mail_error = '';

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings.
	 * @param Cresta_CR_Messages $messages Variables and links.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Messages $messages ) {
		$this->settings = $settings;
		$this->messages = $messages;
	}

	/**
	 * Key of the channel.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function key() {
		return 'email';
	}

	/**
	 * Send the email of a step.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @param array $step Step.
	 * @param array $flow Flow.
	 * @return array ok, error, data (subject).
	 */
	public function send( array $cart, array $step, array $flow ) {
		if ( ! is_email( $cart['email'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'no_email',
			);
		}
		// A multilingual store: the email is made in the language of the cart, so its links lead to that language.
		// The translations of WordPress switch first: once the multilingual plugin has switched, the locale already
		// reads as the one of the cart and WordPress would not load them again.
		$language = Cresta_CR_Multilingual::language_of( $cart );
		$switched = '' !== $language && '' !== (string) $cart['locale'] && determine_locale() !== $cart['locale'] && switch_to_locale( $cart['locale'] );
		$previous = Cresta_CR_Multilingual::enter( $language );
		$cart     = $this->messages->prepare_link( $cart, time() );
		$email    = $this->render( $cart, $step, $flow );

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'List-Unsubscribe: <' . esc_url_raw( $this->messages->unsubscribe_url( $cart ) ) . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);

		$error = $this->mail( $cart['email'], $email['subject'], $email['html'], $headers );
		Cresta_CR_Multilingual::leave( $previous );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( '' !== $error ) {
			wc_get_logger()->error( sprintf( 'Reminder email of cart #%d not sent: %s', (int) $cart['id'], $error ), array( 'source' => 'crestaproject-cart-recovery' ) );
			return array(
				'ok'    => false,
				'error' => $error,
			);
		}
		return array(
			'ok'   => true,
			'data' => array( 'subject' => $email['subject'] ),
		);
	}

	/**
	 * Send a test of a step to an address (the editor of the sequence): the same email, with the
	 * sender of the settings, "[Test]" before the subject. Nothing is recorded on any cart.
	 *
	 * @since  1.0.0
	 * @param array  $cart Cart of the preview (its links do not work).
	 * @param array  $step Step.
	 * @param array  $flow Flow.
	 * @param string $to   Address.
	 * @return string "" when it went out, the error otherwise.
	 */
	public function send_test( array $cart, array $step, array $flow, $to ) {
		if ( ! is_email( $to ) ) {
			return 'no_email';
		}
		$email = $this->render( $cart, $step, $flow );
		/* translators: %s: subject of the email */
		return $this->mail( $to, sprintf( __( '[Test] %s', 'crestaproject-cart-recovery' ), $email['subject'] ), $email['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Send an email of the plugin that is not a reminder (the store alert of the Pro): the content inside the
	 * header and footer of the WooCommerce emails, with the sender of the settings. Nothing is recorded.
	 *
	 * @since  1.0.0
	 * @param string $to      Address, or addresses separated by commas.
	 * @param string $subject Subject.
	 * @param string $heading Heading of the email.
	 * @param string $content Content, HTML already safe.
	 * @param array  $headers More headers (Reply-To…).
	 * @return string "" when it went out, the error otherwise.
	 */
	public function deliver( $to, $subject, $heading, $content, array $headers = array() ) {
		return $this->mail( $to, $subject, $this->wrap( $heading, $content ), array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $headers ) );
	}

	/**
	 * Hand an email to WooCommerce, with the sender of the settings when the store set one.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $html    Whole HTML.
	 * @param array  $headers Headers.
	 * @return string "" when it went out, the error otherwise (without the address: the error of the
	 *                mailer often names it, and it goes into events and logs).
	 */
	private function mail( $to, $subject, $html, array $headers ) {
		$this->mail_error = '';
		$from_name        = Cresta_CR_Multilingual::translate( (string) $this->settings->get( 'sender_name' ), 'settings/sender_name' );
		$from_email       = (string) $this->settings->get( 'sender_email' );
		$name_filter      = function ( $name ) use ( $from_name ) {
			return '' !== $from_name ? $from_name : $name;
		};
		$email_filter     = function ( $address ) use ( $from_email ) {
			return '' !== $from_email ? $from_email : $address;
		};
		add_filter( 'woocommerce_email_from_name', $name_filter, 99 );
		add_filter( 'woocommerce_email_from_address', $email_filter, 99 );
		add_action( 'wp_mail_failed', array( $this, 'mail_failed' ) );

		$sent = WC()->mailer()->send( $to, $subject, $html, $headers );

		remove_filter( 'woocommerce_email_from_name', $name_filter, 99 );
		remove_filter( 'woocommerce_email_from_address', $email_filter, 99 );
		remove_action( 'wp_mail_failed', array( $this, 'mail_failed' ) );

		return $sent ? '' : Cresta_CR_Text::redact( '' !== $this->mail_error ? $this->mail_error : 'wp_mail returned false', array( $to ) );
	}

	/**
	 * Build the email of a step: subject, preheader and the whole HTML. Also used by the preview.
	 *
	 * Texts of the plugin (greeting, coupon box, footer, prices and dates) follow the language of the cart.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @param array $step Step.
	 * @param array $flow Flow.
	 * @return array subject, preheader, html.
	 */
	public function render( array $cart, array $step, array $flow ) {
		$switched = '' !== (string) $cart['locale'] && determine_locale() !== $cart['locale'] && switch_to_locale( $cart['locale'] );
		// A multilingual store: the texts of the store in the language of the cart. The preview (no cart) shows the originals.
		if ( ! empty( $cart['id'] ) ) {
			$step = Cresta_CR_Multilingual::step( $step, $flow, Cresta_CR_Multilingual::language_of( $cart ) );
		}

		$vars      = $this->messages->variables( $cart, $step, $flow );
		$all       = array_merge( $vars['text'], $vars['html'] );
		$subject   = Cresta_CR_Template::plain( $step['subject'], $all );
		$preheader = Cresta_CR_Template::plain( $step['preheader'], $all );
		$heading   = Cresta_CR_Template::plain( $step['heading'], $all );

		$body = wpautop( wp_kses_post( (string) $step['body'] ) );
		// Block parts on a line of their own must not end up inside a paragraph.
		$body = preg_replace( '#<p>\s*(\{(?:cart_items|recovery_button)\})\s*</p>#', '$1', $body );

		$vars['html']['coupon_box'] = '';
		if ( ! empty( $step['include_coupon'] ) && '' !== $vars['text']['coupon_code'] && ! Cresta_CR_Template::uses( $body, 'coupon_code' ) ) {
			$vars['html']['coupon_box'] = $this->messages->template(
				'coupon.php',
				array(
					'code'   => $vars['text']['coupon_code'],
					'amount' => $vars['text']['coupon_amount'],
					'expiry' => $vars['text']['coupon_expiry'],
				)
			);
			$body                       = Cresta_CR_Template::uses( $body, 'recovery_button' ) ? str_replace( '{recovery_button}', '{coupon_box}{recovery_button}', $body ) : $body . '{coupon_box}';
		}
		if ( ! Cresta_CR_Template::uses( $body, 'recovery_button' ) && ! Cresta_CR_Template::uses( $body, 'recovery_url' ) ) {
			$body .= '{recovery_button}';
		}
		/**
		 * Filters the body of an email with its variables still to replace: an add-on places blocks of its own
		 * (the dynamic content of the Pro, after {cart_items} or after {recovery_button}), whose HTML it gives
		 * with cresta_cr_template_vars.
		 *
		 * @since 1.0.0
		 * @param string $body Body, HTML with {variables}.
		 * @param array  $step Step.
		 * @param array  $flow Flow.
		 * @param array  $cart Cart (id 0 in the preview of the editor).
		 */
		$body = (string) apply_filters( 'cresta_cr_email_body', $body, $step, $flow, $cart );

		$content  = Cresta_CR_Template::html( $body, $vars['text'], $vars['html'] );
		$content .= $this->messages->template(
			'footer.php',
			array(
				'store_name'      => $vars['text']['store_name'],
				'unsubscribe_url' => $vars['text']['unsubscribe_url'],
			)
		);
		if ( $this->settings->get( 'open_tracking' ) ) {
			$content .= '<img src="' . esc_url( $this->messages->open_url( $cart, $step['id'] ) ) . '" alt="" width="1" height="1" style="display:block;width:1px;height:1px;border:0;">';
		}

		$html = $this->wrap( $heading, $content );
		if ( '' !== $preheader ) {
			// First text of the body: the line the mail app shows next to the subject. Hidden without
			// display:none, which the inline-style step of WooCommerce removes together with the element.
			$hidden = '<div class="cresta-cr-preheader" style="max-height:0;max-width:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:transparent;opacity:0;">' . esc_html( $preheader ) . '</div>';
			$html   = preg_replace_callback(
				'/<body[^>]*>/i',
				function ( $found ) use ( $hidden ) {
					return $found[0] . $hidden;
				},
				$html,
				1
			);
		}

		if ( $switched ) {
			restore_previous_locale();
		}
		return array(
			'subject'   => $subject,
			'preheader' => $preheader,
			'html'      => $html,
		);
	}

	/**
	 * Remember the error of wp_mail.
	 *
	 * @since  1.0.0
	 * @param WP_Error $error Error.
	 * @return void
	 */
	public function mail_failed( $error ) {
		if ( is_wp_error( $error ) ) {
			$this->mail_error = Cresta_CR_Text::plain( $error->get_error_message(), 255 );
		}
	}

	/**
	 * Header and footer of the WooCommerce emails around the content, as its own emails do.
	 * WC_Emails::wrap_message() is not used: it passes the content through wpautop and wptexturize,
	 * which would break the product table.
	 *
	 * @param string $heading Heading.
	 * @param string $content Content, already safe.
	 * @return string
	 */
	private function wrap( $heading, $content ) {
		WC()->mailer();
		ob_start();
		/** This action is documented in WooCommerce: includes/class-wc-emails.php. */
		do_action( 'woocommerce_email_header', $heading, null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the WooCommerce email header, as WC_Emails::wrap_message() calls it.
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text filtered with wp_kses_post, variables escaped, templates escape their output.
		/** This action is documented in WooCommerce: includes/class-wc-emails.php. */
		do_action( 'woocommerce_email_footer', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the WooCommerce email footer.
		return (string) ob_get_clean();
	}
}
