<?php
/**
 * Products of the cart in a reminder email: {cart_items}.
 *
 * Override it by copying it to yourtheme/woocommerce/crestaproject-cart-recovery/emails/cart-items.php.
 * Cells use the "td" class of the WooCommerce emails, so they take the colours set in WooCommerce → Settings → Emails.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 *
 * @var array  $lines    Lines: name, quantity, price (HTML), image (URL or "").
 * @var string $subtotal Subtotal of the products (HTML).
 */

defined( 'ABSPATH' ) || exit;
?>
<table class="td cresta-cr-items" cellspacing="0" cellpadding="6" border="1" style="width:100%;border-collapse:collapse;margin:0 0 16px;">
	<tbody>
		<?php foreach ( $lines as $cresta_cr_line ) : ?>
			<tr>
				<td class="td" style="vertical-align:middle;width:64px;">
					<?php if ( '' !== $cresta_cr_line['image'] ) : ?>
						<img src="<?php echo esc_url( $cresta_cr_line['image'] ); ?>" alt="" width="56" height="56" style="display:block;width:56px;height:56px;object-fit:cover;border:0;">
					<?php endif; ?>
				</td>
				<td class="td" style="vertical-align:middle;">
					<?php echo esc_html( $cresta_cr_line['name'] ); ?>
					<?php if ( 1 !== (int) $cresta_cr_line['quantity'] ) : ?>
						<br><small>&times; <?php echo esc_html( (string) $cresta_cr_line['quantity'] ); ?></small>
					<?php endif; ?>
				</td>
				<td class="td" style="vertical-align:middle;text-align:right;white-space:nowrap;">
					<?php echo wp_kses_post( $cresta_cr_line['price'] ); ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
	<tfoot>
		<tr>
			<th class="td" colspan="2" style="text-align:left;"><?php esc_html_e( 'Subtotal', 'crestaproject-cart-recovery' ); ?></th>
			<td class="td" style="text-align:right;white-space:nowrap;"><?php echo wp_kses_post( $subtotal ); ?></td>
		</tr>
	</tfoot>
</table>
