<?php
/**
 * The settings on the admin screen (&view=settings): General · Exclusions · Privacy · Email · Advanced,
 * in panels, one form with the save bar at the bottom.
 *
 * Values outside their limits are not changed quietly: the page comes back with the fields marked and
 * what was typed, and nothing is saved until every field is right.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings on the admin screen.
 */
final class Cresta_CR_Admin_Settings {

	/**
	 * The plugin, for its objects.
	 *
	 * @var Cresta_Cart_Recovery
	 */
	private $plugin;

	/**
	 * Settings as sent, when the page shows them again with errors.
	 *
	 * @var array|null
	 */
	private $posted = null;

	/**
	 * The whole form as sent (each value through sanitize_text_field), when the page shows it again with
	 * errors: the panels of add-ons read their own fields from it.
	 *
	 * @var array|null
	 */
	private $form = null;

	/**
	 * Errors of the fields: setting => message.
	 *
	 * @var array
	 */
	private $errors = array();

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_Cart_Recovery $plugin The plugin.
	 */
	public function __construct( Cresta_Cart_Recovery $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Save the settings, before the page is printed.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in save().
		if ( isset( $_POST['cresta_cr_settings'] ) ) {
			$this->save();
		}
	}

	/**
	 * The settings view.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render() {
		$s = null !== $this->posted ? $this->posted : $this->plugin->settings()->all();
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Settings', 'crestaproject-cart-recovery' ) . '</h1>';
		echo '<hr class="wp-header-end">';
		$this->render_notice( $s );
		?>
		<form method="post" action="<?php echo esc_url( Cresta_CR_Admin::url( array( 'view' => 'settings' ) ) ); ?>" class="cresta-cr-sequence cresta-cr-settings">
			<?php wp_nonce_field( 'cresta_cr_settings' ); ?>
			<input type="hidden" name="cresta_cr_settings" value="1">
			<div class="cresta-cr-sequence__main">
				<?php
				$this->render_general( $s );
				$this->render_exclusions( $s );
				$this->render_privacy( $s );
				$this->render_email( $s );
				/**
				 * Fires among the panels of the settings, inside the form: an add-on prints its own panel (with
				 * Cresta_CR_Admin::panel_open() and panel_close()) and saves it on cresta_cr_settings_saved.
				 *
				 * @since 1.0.0
				 * @param array      $errors Errors of the form: field => message.
				 * @param array|null $form   The form as sent, when the page shows it again with errors; null otherwise.
				 */
				do_action( 'cresta_cr_settings_panels', $this->errors, $this->form );
				$this->render_advanced( $s );
				?>
				<div class="cresta-cr-savebar">
					<p class="cresta-cr-savebar__summary"><?php echo esc_html( $s['enabled'] ? __( 'Cart Recovery is on.', 'crestaproject-cart-recovery' ) : __( 'Cart Recovery is off.', 'crestaproject-cart-recovery' ) ); ?></p>
					<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save settings', 'crestaproject-cart-recovery' ); ?></button>
				</div>
			</div>
		</form>
		<?php
	}

	/**
	 * Panel General: on/off, abandonment, landing page, link, lost cart, payment.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_general( array $s ) {
		$hold = 'yes' === get_option( 'woocommerce_manage_stock' ) ? (int) get_option( 'woocommerce_hold_stock_minutes' ) : 0;
		Cresta_CR_Admin::panel_open( __( 'General', 'crestaproject-cart-recovery' ), __( 'When a cart counts as abandoned, where its link leads, when the plugin stops.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Cart Recovery', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Save the carts and send the reminders', 'crestaproject-cart-recovery' ); ?></label>
					<p class="description"><?php esc_html_e( 'Off: nothing new is saved and no email goes out. The carts already saved keep their data and wait.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<?php
			$this->number_row( 'abandon_after', __( 'Abandoned after', 'crestaproject-cart-recovery' ), __( 'minutes without activity in the cart', 'crestaproject-cart-recovery' ), $s );
			?>
			<tr>
				<th scope="row"><?php esc_html_e( 'The link leads to', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="radio" name="landing" value="checkout" <?php checked( $s['landing'], 'checkout' ); ?>> <?php esc_html_e( 'Checkout: the customer pays at once (recommended)', 'crestaproject-cart-recovery' ); ?></label>
					<label class="cresta-cr-choice"><input type="radio" name="landing" value="cart" <?php checked( $s['landing'], 'cart' ); ?>> <?php esc_html_e( 'Cart: the customer can change it first', 'crestaproject-cart-recovery' ); ?></label>
				</td>
			</tr>
			<?php
			$this->number_row( 'link_days', __( 'Link valid for', 'crestaproject-cart-recovery' ), __( 'days from the last email', 'crestaproject-cart-recovery' ), $s );
			$this->number_row( 'lost_after_days', __( 'Lost after', 'crestaproject-cart-recovery' ), __( 'days from the last email, when nothing was ordered', 'crestaproject-cart-recovery' ), $s );
			$this->number_row(
				'unpaid_after',
				__( 'Waiting for payment', 'crestaproject-cart-recovery' ),
				__( 'minutes: an order still not paid then closes its cart as "Order not paid"', 'crestaproject-cart-recovery' ),
				$s,
				/* translators: %d: minutes */
				$hold ? sprintf( __( 'WooCommerce cancels unpaid orders after %d minutes (Hold stock): a similar time works well here.', 'crestaproject-cart-recovery' ), $hold ) : ''
			);
			?>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * Panel Exclusions: minimum value, products, categories, roles, emails.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_exclusions( array $s ) {
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		$emails     = is_array( $s['excluded_emails'] ) ? implode( "\n", $s['excluded_emails'] ) : (string) $s['excluded_emails'];
		Cresta_CR_Admin::panel_open( __( 'Exclusions', 'crestaproject-cart-recovery' ), __( 'Carts that get no reminders, and customers whose cart is never saved.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cresta-cr-min-total"><?php esc_html_e( 'Minimum value', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="text" inputmode="decimal" class="cresta-cr-amount" id="cresta-cr-min-total" name="min_cart_total" value="<?php echo esc_attr( is_numeric( $s['min_cart_total'] ) ? wc_format_localized_decimal( $s['min_cart_total'] ) : (string) $s['min_cart_total'] ); ?>"<?php $this->invalid( 'min_cart_total' ); ?>>
					<?php echo esc_html( html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ); ?>
					<?php $this->error( 'min_cart_total' ); ?>
					<p class="description"><?php esc_html_e( 'Carts worth less get no reminders. 0: every cart.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-products"><?php esc_html_e( 'Products', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<select id="cresta-cr-products" class="wc-product-search cresta-cr-select" name="excluded_products[]" multiple="multiple" style="width: 100%;" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'crestaproject-cart-recovery' ); ?>" data-action="woocommerce_json_search_products_and_variations">
						<?php
						foreach ( (array) $s['excluded_products'] as $product_id ) {
							$product = wc_get_product( (int) $product_id );
							if ( $product ) {
								echo '<option value="' . esc_attr( (string) $product->get_id() ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ) . '</option>';
							}
						}
						?>
					</select>
					<p class="description"><?php esc_html_e( 'A cart with one of these products gets no reminders (gift cards, made-to-order products…).', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-categories"><?php esc_html_e( 'Categories', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<select id="cresta-cr-categories" class="wc-enhanced-select cresta-cr-select" name="excluded_categories[]" multiple="multiple" style="width: 100%;" data-placeholder="<?php esc_attr_e( 'Choose categories…', 'crestaproject-cart-recovery' ); ?>">
						<?php foreach ( is_array( $categories ) ? $categories : array() as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( in_array( (int) $term->term_id, array_map( 'intval', (array) $s['excluded_categories'] ), true ) ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Their subcategories too.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Roles', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<fieldset class="cresta-cr-roles">
						<legend class="screen-reader-text"><?php esc_html_e( 'Roles whose carts are never saved', 'crestaproject-cart-recovery' ); ?></legend>
						<?php foreach ( wp_roles()->get_names() as $role => $name ) : ?>
							<label class="cresta-cr-choice"><input type="checkbox" name="excluded_roles[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) $s['excluded_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $name ) ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Logged-in users with these roles are never saved: you and your staff, while testing the store.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-emails"><?php esc_html_e( 'Emails and domains', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<textarea id="cresta-cr-emails" class="large-text code" rows="4" name="excluded_emails"<?php $this->invalid( 'excluded_emails' ); ?>><?php echo esc_textarea( $emails ); ?></textarea>
					<?php $this->error( 'excluded_emails' ); ?>
					<p class="description"><?php esc_html_e( 'One per line: an address (anna@example.com) or a whole domain (@example.com). Never saved, never written to.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * Panel Privacy: notice or consent, texts.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_privacy( array $s ) {
		$defaults = Cresta_CR_Capture::default_texts();
		Cresta_CR_Admin::panel_open( __( 'Privacy', 'crestaproject-cart-recovery' ), __( 'How customers are told under the email field at checkout. Ask your legal advisor which one fits your store.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'At checkout', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="radio" name="privacy_mode" value="notice" <?php checked( $s['privacy_mode'], 'notice' ); ?>> <?php esc_html_e( 'Notice, with "Don\'t remember me": the cart is saved unless the customer says no', 'crestaproject-cart-recovery' ); ?></label>
					<label class="cresta-cr-choice"><input type="radio" name="privacy_mode" value="optin" <?php checked( $s['privacy_mode'], 'optin' ); ?>> <?php esc_html_e( 'Checkbox: the cart is saved only if the customer ticks it (fewer carts, the most careful choice)', 'crestaproject-cart-recovery' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-notice-text"><?php esc_html_e( 'Text of the notice', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="cresta-cr-notice-text" name="notice_text" maxlength="<?php echo esc_attr( (string) Cresta_CR_Settings::TEXT_LENGTH ); ?>" value="<?php echo esc_attr( $s['notice_text'] ); ?>" placeholder="<?php echo esc_attr( $defaults['notice'] ); ?>">
					<p class="description"><?php esc_html_e( 'Empty: the text above, in the language of the store. "Don\'t remember me" follows it.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-optin-text"><?php esc_html_e( 'Text of the checkbox', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="cresta-cr-optin-text" name="optin_text" maxlength="<?php echo esc_attr( (string) Cresta_CR_Settings::TEXT_LENGTH ); ?>" value="<?php echo esc_attr( $s['optin_text'] ); ?>" placeholder="<?php echo esc_attr( $defaults['optin'] ); ?>">
					<p class="description"><?php esc_html_e( 'Empty: the text above, in the language of the store.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
		</table>
		<p class="description">
			<?php esc_html_e( 'A suggested text for your privacy policy, that follows these settings, is in Settings → Privacy → Policy guide.', 'crestaproject-cart-recovery' ); ?>
			<a href="<?php echo esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ); ?>"><?php esc_html_e( 'Open the policy guide', 'crestaproject-cart-recovery' ); ?></a>
		</p>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * Panel Email: sender, open pixel.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_email( array $s ) {
		Cresta_CR_Admin::panel_open( __( 'Email', 'crestaproject-cart-recovery' ), __( 'The reminders use the email design and the sender of WooCommerce, unless you set a sender here.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cresta-cr-sender-name"><?php esc_html_e( 'Sender name', 'crestaproject-cart-recovery' ); ?></label></th>
				<td><input type="text" class="regular-text" id="cresta-cr-sender-name" name="sender_name" maxlength="<?php echo esc_attr( (string) Cresta_CR_Settings::SENDER_LENGTH ); ?>" value="<?php echo esc_attr( $s['sender_name'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'woocommerce_email_from_name' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="cresta-cr-sender-email"><?php esc_html_e( 'Sender address', 'crestaproject-cart-recovery' ); ?></label></th>
				<td>
					<input type="email" class="regular-text" id="cresta-cr-sender-email" name="sender_email" value="<?php echo esc_attr( $s['sender_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'woocommerce_email_from_address' ) ); ?>"<?php $this->invalid( 'sender_email' ); ?>>
					<?php $this->error( 'sender_email' ); ?>
					<p class="description"><?php esc_html_e( 'Empty: the sender of the WooCommerce emails. Use an address of your domain, or the emails may end up in spam.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Opens', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="checkbox" name="open_tracking" value="1" <?php checked( $s['open_tracking'] ); ?>> <?php esc_html_e( 'Count the opened emails with an invisible image', 'crestaproject-cart-recovery' ); ?></label>
					<p class="description"><?php esc_html_e( 'Only indicative: Apple Mail opens every email by itself, other apps block images. Off by default.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * Panel Advanced: retention, log, data on uninstall.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_advanced( array $s ) {
		Cresta_CR_Admin::panel_open( __( 'Advanced', 'crestaproject-cart-recovery' ), __( 'How long personal data is kept, the log, what happens when the plugin is deleted.', 'crestaproject-cart-recovery' ) );
		?>
		<table class="form-table" role="presentation">
			<?php $this->number_row( 'retention_days', __( 'Keep personal data', 'crestaproject-cart-recovery' ), __( 'days after a cart closes; then email, name and phone are removed, the numbers stay', 'crestaproject-cart-recovery' ), $s ); ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Guided setup', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<a class="button" href="<?php echo esc_url( Cresta_CR_Admin_Setup::url() ); ?>"><?php esc_html_e( 'Open the guided setup again', 'crestaproject-cart-recovery' ); ?></a>
					<p class="description"><?php esc_html_e( 'Sender, privacy and emails in four steps. With the same number of emails, your texts stay.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Log', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="checkbox" name="log" value="1" <?php checked( $s['log'] ); ?>> <?php esc_html_e( 'Write what happens to the carts in the WooCommerce logs', 'crestaproject-cart-recovery' ); ?></label>
					<p class="description">
						<?php esc_html_e( 'For support: carts by number, never an email. Errors are always written.', 'crestaproject-cart-recovery' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs&source=' . Cresta_CR_Log::SOURCE ) ); ?>"><?php esc_html_e( 'See the logs', 'crestaproject-cart-recovery' ); ?></a>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Deleting the plugin', 'crestaproject-cart-recovery' ); ?></th>
				<td>
					<label class="cresta-cr-choice"><input type="checkbox" name="delete_data" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Also delete carts, history, sequence and settings', 'crestaproject-cart-recovery' ); ?></label>
					<p class="description"><?php esc_html_e( 'Off: deleting and installing the plugin again keeps everything. Coupons already used and the notes on the orders always stay.', 'crestaproject-cart-recovery' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
		Cresta_CR_Admin::panel_close();
	}

	/**
	 * A row with a whole number between the limits of the setting.
	 *
	 * @param string $key   Setting.
	 * @param string $label Label.
	 * @param string $unit  Words after the field.
	 * @param array  $s     Settings.
	 * @param string $note  Explanation under the field, if any.
	 * @return void
	 */
	private function number_row( $key, $label, $unit, array $s, $note = '' ) {
		list( $min, $max ) = Cresta_CR_Settings::NUMBERS[ $key ];
		$id                = 'cresta-cr-' . str_replace( '_', '-', $key );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" step="1" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>"<?php $this->invalid( $key ); ?>>
				<?php echo esc_html( $unit ); ?>
				<?php $this->error( $key ); ?>
				<?php if ( '' !== $note ) : ?>
					<p class="description"><?php echo esc_html( $note ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Attributes of a field with an error.
	 *
	 * @param string $key Setting.
	 * @return void
	 */
	private function invalid( $key ) {
		if ( isset( $this->errors[ $key ] ) ) {
			echo ' aria-invalid="true" aria-describedby="' . esc_attr( 'cresta-cr-error-' . $key ) . '"';
		}
	}

	/**
	 * Message of a field with an error.
	 *
	 * @param string $key Setting.
	 * @return void
	 */
	private function error( $key ) {
		if ( isset( $this->errors[ $key ] ) ) {
			echo '<p class="cresta-cr-field-error" id="' . esc_attr( 'cresta-cr-error-' . $key ) . '">' . esc_html( $this->errors[ $key ] ) . '</p>';
		}
	}

	/**
	 * Notice of the page: the result of saving, or that the plugin is off.
	 *
	 * @param array $s Settings shown.
	 * @return void
	 */
	private function render_notice( array $s ) {
		if ( $this->errors ) {
			Cresta_CR_Admin::notice( 'error', __( 'The settings were not saved: check the fields marked below.', 'crestaproject-cart-recovery' ) );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a message.
		if ( isset( $_GET['message'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['message'] ) ) ) {
			Cresta_CR_Admin::notice( 'success', __( 'Settings saved.', 'crestaproject-cart-recovery' ) );
		}
		if ( ! $s['enabled'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Cart Recovery is off: no cart is saved and no email goes out. Tick "Save the carts and send the reminders" to turn it on.', 'crestaproject-cart-recovery' ) . '</p></div>';
		}
	}

	/**
	 * Read the form, check it, save it.
	 *
	 * @return void
	 */
	private function save() {
		check_admin_referer( 'cresta_cr_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$text  = function ( $key ) {
			return isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : '';
		};
		$input = array(
			'enabled'             => ! empty( $_POST['enabled'] ),
			'landing'             => isset( $_POST['landing'] ) ? sanitize_key( wp_unslash( $_POST['landing'] ) ) : '',
			'privacy_mode'        => isset( $_POST['privacy_mode'] ) ? sanitize_key( wp_unslash( $_POST['privacy_mode'] ) ) : '',
			'excluded_roles'      => isset( $_POST['excluded_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['excluded_roles'] ) ) : array(),
			'excluded_emails'     => isset( $_POST['excluded_emails'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excluded_emails'] ) ) : '',
			'min_cart_total'      => $text( 'min_cart_total' ),
			'excluded_products'   => isset( $_POST['excluded_products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['excluded_products'] ) ) : array(),
			'excluded_categories' => isset( $_POST['excluded_categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['excluded_categories'] ) ) : array(),
			'notice_text'         => $text( 'notice_text' ),
			'optin_text'          => $text( 'optin_text' ),
			'sender_name'         => $text( 'sender_name' ),
			'sender_email'        => $text( 'sender_email' ),
			'open_tracking'       => ! empty( $_POST['open_tracking'] ),
			'log'                 => ! empty( $_POST['log'] ),
			'delete_data'         => ! empty( $_POST['delete_data'] ),
		);
		foreach ( array_keys( Cresta_CR_Settings::NUMBERS ) as $key ) {
			$input[ $key ] = $text( $key );
		}
		$form = map_deep( wp_unslash( $_POST ), 'sanitize_text_field' );
		// phpcs:enable

		/**
		 * Filters the errors of the settings form: an add-on checks the fields of its own panel. With an error
		 * nothing is saved, neither the settings of Cart Recovery nor those of the add-ons.
		 *
		 * @since 1.0.0
		 * @param array $errors Field => message.
		 * @param array $form   The form as sent, each value through sanitize_text_field.
		 */
		$errors = (array) apply_filters( 'cresta_cr_settings_errors', self::validate( $input ), $form );
		if ( $errors ) {
			$this->posted = array_merge( $this->plugin->settings()->all(), $input );
			$this->form   = $form;
			$this->errors = $errors;
			return;
		}
		$input['min_cart_total'] = '' === $input['min_cart_total'] ? 0 : wc_format_decimal( $input['min_cart_total'] );
		$this->plugin->settings()->update( $input );
		/**
		 * Fires after the settings were saved: an add-on saves the fields of its own panel.
		 *
		 * @since 1.0.0
		 * @param array $form The form as sent, each value through sanitize_text_field.
		 */
		do_action( 'cresta_cr_settings_saved', $form );
		wp_safe_redirect(
			Cresta_CR_Admin::url(
				array(
					'view'    => 'settings',
					'message' => 'saved',
				)
			)
		);
		exit;
	}

	/**
	 * Errors of a sent form, field by field.
	 *
	 * @since  1.0.0
	 * @param array $input Settings as sent.
	 * @return array Setting => message.
	 */
	public static function validate( array $input ) {
		$errors = array();
		foreach ( Cresta_CR_Settings::NUMBERS as $key => $limits ) {
			$value = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
			if ( ! preg_match( '/^\d+$/', $value ) || (int) $value < $limits[0] || (int) $value > $limits[1] ) {
				/* translators: 1: smallest number, 2: largest number */
				$errors[ $key ] = sprintf( __( 'Write a whole number from %1$d to %2$d.', 'crestaproject-cart-recovery' ), $limits[0], $limits[1] );
			}
		}
		$min = isset( $input['min_cart_total'] ) ? (string) $input['min_cart_total'] : '';
		if ( '' !== $min && ( ! is_numeric( wc_format_decimal( $min ) ) || (float) wc_format_decimal( $min ) < 0 ) ) {
			$errors['min_cart_total'] = __( 'Write an amount, such as 20 or 19.90; 0 for every cart.', 'crestaproject-cart-recovery' );
		}
		$sender = isset( $input['sender_email'] ) ? (string) $input['sender_email'] : '';
		if ( '' !== $sender && ! is_email( $sender ) ) {
			$errors['sender_email'] = __( 'This is not an email address.', 'crestaproject-cart-recovery' );
		}
		$wrong = array();
		foreach ( preg_split( '/[\r\n,;]+/', isset( $input['excluded_emails'] ) ? (string) $input['excluded_emails'] : '' ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && ! Cresta_CR_Settings::email_rules( $line ) ) {
				$wrong[] = $line;
			}
		}
		if ( $wrong ) {
			/* translators: %s: lines that are not emails or domains */
			$errors['excluded_emails'] = sprintf( __( 'Not an email or a domain: %s', 'crestaproject-cart-recovery' ), implode( ', ', $wrong ) );
		}
		return $errors;
	}
}
