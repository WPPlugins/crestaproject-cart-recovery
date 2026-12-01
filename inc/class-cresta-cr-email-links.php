<?php
/**
 * Links of the reminder emails that come back to the store: unsubscribe and the open pixel.
 *
 * Both are signed with the secret key for their cart and email (see Cresta_CR_Token::sign()): they
 * need no stored token and cannot be made up for another cart. Both go through wc-ajax, which page
 * caches leave alone and WooCommerce answers with no-cache headers.
 *
 * Unsubscribe: opened from the email (GET) it shows a page with a confirmation button, because spam
 * filters open links on their own; the button, or the mail app with List-Unsubscribe-Post, sends a
 * POST that unsubscribes. The email goes on the suppression list and its cart stops.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unsubscribe and open pixel.
 */
final class Cresta_CR_Email_Links {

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
	 * Storage of the events.
	 *
	 * @var Cresta_CR_Events
	 */
	private $events;

	/**
	 * Suppression list.
	 *
	 * @var Cresta_CR_Suppressions
	 */
	private $suppressions;

	/**
	 * Secret key of the plugin.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings     $settings     Settings.
	 * @param Cresta_CR_Carts        $carts        Carts.
	 * @param Cresta_CR_Events       $events       Events.
	 * @param Cresta_CR_Suppressions $suppressions Suppression list.
	 * @param string                 $secret       Secret key of the plugin.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, Cresta_CR_Events $events, Cresta_CR_Suppressions $suppressions, $secret ) {
		$this->settings     = $settings;
		$this->carts        = $carts;
		$this->events       = $events;
		$this->suppressions = $suppressions;
		$this->secret       = (string) $secret;

		add_action( 'wc_ajax_cresta_cr_unsubscribe', array( $this, 'unsubscribe' ) );
		add_action( 'wc_ajax_cresta_cr_open', array( $this, 'open' ) );
	}

	/**
	 * The unsubscribe link: confirmation page on GET, unsubscribe on POST.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function unsubscribe() {
		// phpcs:disable WordPress.Security.NonceVerification -- the signature of the link is the check.
		$id        = isset( $_REQUEST['c'] ) ? absint( $_REQUEST['c'] ) : 0;
		$signature = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		// phpcs:enable
		$cart  = $this->carts->get( $id );
		$store = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		if ( ! $cart || '' === $cart['email'] || ! Cresta_CR_Token::verify( $signature, 'unsubscribe', $id, $cart['email'], $this->secret ) ) {
			$this->page( 400, __( 'This link is not valid.', 'crestaproject-cart-recovery' ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method ) {
			$this->suppressions->add( $cart['email'], 'unsubscribe' );
			$this->events->add( $id, 'unsubscribed' );
			$this->carts->move( $cart, 'exclude', array(), '', 'unsubscribed' );
			/* translators: %s: name of the store */
			$this->page( 200, sprintf( __( "Done: you won't receive reminder emails from %s anymore.", 'crestaproject-cart-recovery' ), $store ) );
		}

		$action = add_query_arg(
			array(
				'c' => $id,
				's' => $signature,
			),
			Cresta_CR_Messages::endpoint( 'cresta_cr_unsubscribe' )
		);
		/* translators: %s: name of the store */
		$this->page( 200, sprintf( __( 'Stop the reminder emails about your cart at %s?', 'crestaproject-cart-recovery' ), $store ), $action );
	}

	/**
	 * The open pixel: records the first opening of each message, when the store turned it on.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function open() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the signature of the link is the check.
		$id        = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0;
		$step_id   = isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '';
		$signature = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$cart = $this->settings->get( 'open_tracking' ) ? $this->carts->get( $id ) : null;
		if ( $cart && '' !== $cart['email'] && Cresta_CR_Token::verify( $signature, 'open|' . $step_id, $id, $cart['email'], $this->secret ) ) {
			$opened = false;
			foreach ( $this->events->for_cart( $id, 'opened' ) as $event ) {
				$opened = $opened || $event['step_id'] === $step_id;
			}
			if ( ! $opened ) {
				$this->events->add( $id, 'opened', array(), $step_id, 'email' );
			}
		}
		nocache_headers();
		header( 'Content-Type: image/gif' );
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode, WordPress.Security.EscapeOutput.OutputNotEscaped -- a transparent 1×1 GIF.
		exit;
	}

	/**
	 * A small page of its own: wc-ajax requests would get wp_die() as plain text.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Message.
	 * @param string $action  Address of the confirmation form; "" for no form.
	 * @return void
	 */
	private function page( $status, $message, $action = '' ) {
		status_header( $status );
		header( 'Content-Type: text/html; charset=UTF-8' );
		$title = __( 'Reminder emails', 'crestaproject-cart-recovery' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $title . ' – ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
<style>
body{margin:0;background:#f6f7f7;color:#1d2327;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
main{max-width:460px;margin:12vh auto;padding:32px 28px;background:#fff;border:1px solid #dcdcde;border-radius:8px;text-align:center}
h1{margin:0 0 12px;font-size:20px}
p{margin:0 0 20px}
button{padding:12px 24px;border:0;border-radius:6px;background:#1d2327;color:#fff;font:inherit;font-weight:600;cursor:pointer}
a{color:inherit}
</style>
</head>
<body>
<main>
<h1><?php echo esc_html( $title ); ?></h1>
<p><?php echo esc_html( $message ); ?></p>
		<?php if ( '' !== $action ) : ?>
<form method="post" action="<?php echo esc_url( $action ); ?>"><button type="submit"><?php esc_html_e( 'Unsubscribe', 'crestaproject-cart-recovery' ); ?></button></form>
		<?php endif; ?>
<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to the store', 'crestaproject-cart-recovery' ); ?></a></p>
</main>
</body>
</html>
		<?php
		exit;
	}
}
