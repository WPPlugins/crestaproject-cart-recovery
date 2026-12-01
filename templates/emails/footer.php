<?php
/**
 * Last line of every reminder email: why it arrived, and the link to stop them.
 * Always added, even when the text does not use {unsubscribe_url}.
 *
 * Override it by copying it to yourtheme/woocommerce/crestaproject-cart-recovery/emails/footer.php, keeping the link.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 *
 * @var string $store_name      Name of the store.
 * @var string $unsubscribe_url Unsubscribe link.
 */

defined( 'ABSPATH' ) || exit;
?>
<p style="margin:24px 0 0;font-size:12px;color:#646970;">
	<?php
	/* translators: %s: name of the store */
	echo esc_html( sprintf( __( 'You received this email because you left a cart at %s.', 'crestaproject-cart-recovery' ), $store_name ) );
	?>
	<a href="<?php echo esc_url( $unsubscribe_url ); ?>" style="color:#646970;"><?php esc_html_e( 'Unsubscribe', 'crestaproject-cart-recovery' ); ?></a>
</p>
