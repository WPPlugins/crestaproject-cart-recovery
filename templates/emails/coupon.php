<?php
/**
 * Coupon box of a reminder email, added when the step includes the coupon and the text does not use {coupon_code}.
 *
 * Override it by copying it to yourtheme/woocommerce/crestaproject-cart-recovery/emails/coupon.php.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 *
 * @var string $code   Coupon code.
 * @var string $amount Discount, such as "10%" or "5,00 €".
 * @var string $expiry Last day of validity, already formatted; "" when it does not expire.
 */

defined( 'ABSPATH' ) || exit;
?>
<table cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:0 0 8px;border:2px dashed #c3c4c7;border-radius:6px;">
	<tr>
		<td style="padding:16px;text-align:center;">
			<p style="margin:0 0 6px;">
				<?php
				/* translators: %s: discount, such as "10%" or "5,00 €" */
				echo esc_html( sprintf( __( 'Your discount: %s', 'crestaproject-cart-recovery' ), $amount ) );
				?>
			</p>
			<p style="margin:0;font-size:22px;font-weight:bold;letter-spacing:2px;"><?php echo esc_html( $code ); ?></p>
			<?php if ( '' !== $expiry ) : ?>
				<p style="margin:6px 0 0;font-size:13px;">
					<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Valid until %s', 'crestaproject-cart-recovery' ), $expiry ) );
					?>
				</p>
			<?php endif; ?>
		</td>
	</tr>
</table>
