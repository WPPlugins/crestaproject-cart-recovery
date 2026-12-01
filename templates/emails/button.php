<?php
/**
 * Button that restores the cart in a reminder email: {recovery_button}.
 *
 * Override it by copying it to yourtheme/woocommerce/crestaproject-cart-recovery/emails/button.php.
 * Colours: the base colour of the WooCommerce emails, with readable text on it.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 *
 * @var string $url   Restore link.
 * @var string $label Text of the button.
 */

defined( 'ABSPATH' ) || exit;

$cresta_cr_bg   = get_option( 'woocommerce_email_base_color', '#7f54b3' );
$cresta_cr_bg   = $cresta_cr_bg ? $cresta_cr_bg : '#7f54b3';
$cresta_cr_text = wc_hex_is_light( $cresta_cr_bg ) ? '#000000' : '#ffffff';
?>
<p style="margin:24px 0;"><a href="<?php echo esc_url( $url ); ?>" style="display:inline-block;padding:14px 28px;background-color:<?php echo esc_attr( $cresta_cr_bg ); ?>;color:<?php echo esc_attr( $cresta_cr_text ); ?>;border-radius:4px;font-weight:bold;font-size:15px;text-decoration:none;"><?php echo esc_html( $label ); ?></a></p>
