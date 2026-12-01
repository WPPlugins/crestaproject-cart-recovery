<?php
/**
 * Widget of the WordPress dashboard: the abandoned carts at a glance, for who manages the store. The numbers of
 * the last 7 days as on the screen of the carts (abandoned, recovered with their revenue, recovery rate), the
 * carts abandoned last with their state, the link to the list. Says when the plugin is off or the site does not
 * send. No invitation to the Pro here: WordPress.org asks plugins not to take over the dashboard.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard widget.
 */
final class Cresta_CR_Admin_Dashboard {

	/**
	 * Id of the widget.
	 */
	const ID = 'cresta_cr_dashboard';

	/**
	 * Days of the numbers.
	 */
	const DAYS = 7;

	/**
	 * Carts in the list.
	 */
	const LATEST = 5;

	/**
	 * The plugin, for its objects.
	 *
	 * @var Cresta_Cart_Recovery
	 */
	private $plugin;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_Cart_Recovery $plugin The plugin.
	 */
	public function __construct( Cresta_Cart_Recovery $plugin ) {
		$this->plugin = $plugin;
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the widget for who manages WooCommerce.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function register() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			wp_add_dashboard_widget( self::ID, __( 'Abandoned carts', 'crestaproject-cart-recovery' ), array( $this, 'render' ) );
		}
	}

	/**
	 * Its style, on the dashboard only.
	 *
	 * @since  1.0.0
	 * @param string $hook Current admin screen.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( 'index.php' === $hook && current_user_can( 'manage_woocommerce' ) ) {
			wp_enqueue_style( 'cresta-cr-dashboard', CRESTA_CR_URL . 'assets/css/dashboard.css', array(), CRESTA_CR_VERSION );
		}
	}

	/**
	 * The widget.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render() {
		$carts    = $this->plugin->carts();
		$settings = $this->plugin->settings();
		echo '<div class="cresta-cr-dash">';
		if ( ! $settings->get( 'enabled' ) ) {
			printf(
				'<p class="cresta-cr-dash__note cresta-cr-dash__note--warning">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'Cart Recovery is off: no new cart is saved and no email goes out.', 'crestaproject-cart-recovery' ),
				esc_url( Cresta_CR_Admin::url( array( 'view' => 'settings' ) ) ),
				esc_html__( 'Turn it on in the settings', 'crestaproject-cart-recovery' )
			);
		} elseif ( ! Cresta_CR_Environment::can_send() ) {
			echo '<p class="cresta-cr-dash__note">' . esc_html__( 'This site is not the live store: carts are saved and followed, but no email goes out to customers.', 'crestaproject-cart-recovery' ) . '</p>';
		}

		if ( 0 === $carts->count() ) {
			echo '<p class="cresta-cr-dash__empty">' . esc_html__( 'No carts yet. Carts show up here when a customer types their email at checkout and leaves without ordering.', 'crestaproject-cart-recovery' ) . '</p>';
			echo '<p class="cresta-cr-dash__links"><a href="' . esc_url( Cresta_CR_Admin::url() ) . '">' . esc_html__( 'Open Cart Recovery', 'crestaproject-cart-recovery' ) . '</a></p>';
			echo '</div>';
			return;
		}

		$stats   = $carts->stats( Cresta_CR_Carts::now( time() - self::DAYS * DAY_IN_SECONDS ) );
		$revenue = array();
		foreach ( $stats['revenue'] as $currency => $amount ) {
			$revenue[] = wc_price( $amount, array( 'currency' => $currency ) );
		}
		$numbers = array(
			array( _x( 'Abandoned', 'indicator: number of carts', 'crestaproject-cart-recovery' ), number_format_i18n( $stats['abandoned'] ), '' ),
			array( _x( 'Recovered', 'indicator: number of carts', 'crestaproject-cart-recovery' ), number_format_i18n( $stats['recovered'] ), $revenue ? implode( ' · ', $revenue ) : wc_price( 0 ) ),
			array( __( 'Recovery rate', 'crestaproject-cart-recovery' ), $stats['reminded'] ? number_format_i18n( 100 * $stats['recovered'] / $stats['reminded'], 1 ) . '%' : '—', '' ),
		);
		?>
		<ul class="cresta-cr-dash__numbers">
			<?php foreach ( $numbers as $number ) : ?>
				<li>
					<span class="cresta-cr-dash__label"><?php echo esc_html( $number[0] ); ?></span>
					<strong class="cresta-cr-dash__value"><?php echo esc_html( $number[1] ); ?></strong>
					<?php if ( '' !== $number[2] ) : ?>
						<span class="cresta-cr-dash__hint"><?php echo wp_kses_post( $number[2] ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="cresta-cr-dash__period">
			<?php
			/* translators: %d: number of days */
			echo esc_html( sprintf( _n( 'Carts saved in the last %d day.', 'Carts saved in the last %d days.', self::DAYS, 'crestaproject-cart-recovery' ), self::DAYS ) );
			?>
		</p>
		<?php
		$latest = $carts->latest_abandoned( self::LATEST );
		if ( $latest ) :
			?>
			<h3 class="cresta-cr-dash__title"><?php esc_html_e( 'Abandoned last', 'crestaproject-cart-recovery' ); ?></h3>
			<ul class="cresta-cr-dash__carts">
				<?php foreach ( $latest as $cart ) : ?>
					<?php $currency = '' !== (string) $cart['currency'] ? $cart['currency'] : get_woocommerce_currency(); ?>
					<li>
						<span class="cresta-cr-dash__who">
							<a href="<?php echo esc_url( Cresta_CR_Admin::cart_url( $cart['id'] ) ); ?>"><?php echo esc_html( '' !== $cart['email'] ? $cart['email'] : __( 'Personal data removed', 'crestaproject-cart-recovery' ) ); ?></a>
							<span class="cresta-cr-dash__meta"><?php echo wp_kses_post( wc_price( $cart['total'], array( 'currency' => $currency ) ) ); ?> · <?php echo wp_kses_post( Cresta_CR_Admin::relative_time( $cart['abandoned_at'] ) ); ?></span>
						</span>
						<?php echo Cresta_CR_Admin::status_pill( $cart['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_pill(). ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="cresta-cr-dash__links">
			<a href="<?php echo esc_url( Cresta_CR_Admin::url() ); ?>"><?php esc_html_e( 'All carts', 'crestaproject-cart-recovery' ); ?></a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( Cresta_CR_Admin::url( array( 'view' => 'sequence' ) ) ); ?>"><?php esc_html_e( 'Sequence', 'crestaproject-cart-recovery' ); ?></a>
		</p>
		<?php
		echo '</div>';
	}
}
