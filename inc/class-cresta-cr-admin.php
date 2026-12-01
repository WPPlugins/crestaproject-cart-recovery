<?php
/**
 * Admin screen of Cart Recovery, under the Cresta menu.
 *
 * Plain WordPress screens with a header bar on top. Views are reached with &view={slug}:
 * - Carts (default): the indicators of the period, then the list of the carts (Cresta_CR_Admin_Carts_Table)
 *   with states, search, bulk actions;
 * - the card of one cart (&view=cart&cart={id}): products, customer, history, what comes next, and the
 *   actions send now, new link, exclude, delete.
 * Other plugins (the Pro) add their views with the cresta_cr_admin_views filter.
 *
 * Every action runs before the page is printed (load-{hook}), checks its nonce and redirects with a
 * message, so a reload never repeats it.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen of Cart Recovery.
 */
final class Cresta_CR_Admin {

	const SLUG = 'crestaproject-cart-recovery';

	/**
	 * Periods of the indicators and of the list, in days; "all" for every cart.
	 */
	const PERIODS = array( '7', '30', '90', 'all' );

	/**
	 * Period shown when none is chosen.
	 */
	const DEFAULT_PERIOD = '30';

	/**
	 * The plugin, for its objects.
	 *
	 * @var Cresta_Cart_Recovery
	 */
	private $plugin;

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Views of the sequence.
	 *
	 * @var Cresta_CR_Admin_Sequence
	 */
	private $sequence;

	/**
	 * View of the settings.
	 *
	 * @var Cresta_CR_Admin_Settings
	 */
	private $settings_view;

	/**
	 * The guided setup.
	 *
	 * @var Cresta_CR_Admin_Setup
	 */
	private $setup;

	/**
	 * Invitations to the Pro.
	 *
	 * @var Cresta_CR_Admin_Pro
	 */
	private $pro;

	/**
	 * Views of the plugin itself, never taken by an extra view.
	 */
	const OWN_VIEWS = array( 'cart', 'sequence', 'step', 'settings', 'setup' );

	/**
	 * Hook into the admin.
	 *
	 * @since 1.0.0
	 * @param Cresta_Cart_Recovery $plugin The plugin.
	 */
	public function __construct( Cresta_Cart_Recovery $plugin ) {
		$this->plugin        = $plugin;
		$this->settings      = $plugin->settings();
		$this->sequence      = new Cresta_CR_Admin_Sequence( $plugin );
		$this->settings_view = new Cresta_CR_Admin_Settings( $plugin );
		$this->setup         = new Cresta_CR_Admin_Setup( $plugin, $this->sequence );
		$this->pro           = new Cresta_CR_Admin_Pro( $plugin );
		new Cresta_CR_Admin_Dashboard( $plugin );

		add_action( 'admin_init', array( $this->setup, 'maybe_redirect' ) );
		add_action( 'admin_notices', array( $this->setup, 'admin_notice' ) );

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_filter( 'woocommerce_screen_ids', array( $this, 'screen_ids' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_filter( 'plugin_action_links_' . CRESTA_CR_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'cresta_hub_plugins', array( $this, 'hub_plugin' ) );
		add_filter( 'cresta_hub_labels', array( $this, 'hub_labels' ) );
	}

	/**
	 * The box of Cart Recovery on the page of the Cresta menu.
	 *
	 * @param array $plugins Plugins of the page.
	 * @return array
	 */
	public function hub_plugin( $plugins ) {
		$plugins                                = is_array( $plugins ) ? $plugins : array();
		$plugins['crestaproject-cart-recovery'] = array(
			'file'        => CRESTA_CR_BASENAME,
			'name'        => 'CrestaProject Cart Recovery',
			'description' => __( 'Abandoned cart recovery for WooCommerce: reminder emails, a one-click restore link and coupons where you choose, with honest numbers and privacy built in.', 'crestaproject-cart-recovery' ),
			'version'     => CRESTA_CR_VERSION,
			'icon'        => self::mark( 26 ),
			'links'       => array(
				array(
					'label' => __( 'Carts', 'crestaproject-cart-recovery' ),
					'url'   => self::url(),
				),
				array(
					'label' => __( 'Sequence', 'crestaproject-cart-recovery' ),
					'url'   => self::url( array( 'view' => 'sequence' ) ),
				),
			),
			'addon'       => array(
				'file' => 'crestaproject-cart-recovery-pro/crestaproject-cart-recovery-pro.php',
				'name' => 'CrestaProject Cart Recovery Pro',
			),
		);
		return $plugins;
	}

	/**
	 * Texts of the page of the Cresta menu, in the language of the site.
	 *
	 * @param array $sets Arrays of texts.
	 * @return array
	 */
	public function hub_labels( $sets ) {
		$sets   = is_array( $sets ) ? $sets : array();
		$sets[] = array(
			'title'            => __( 'Cresta plugins', 'crestaproject-cart-recovery' ),
			'overview'         => __( 'Overview', 'crestaproject-cart-recovery' ),
			'intro'            => __( 'The CrestaProject plugins installed on this site, with their pages, add-ons and licenses.', 'crestaproject-cart-recovery' ),
			'tab_plugins'      => __( 'Plugins', 'crestaproject-cart-recovery' ),
			'tab_licenses'     => __( 'Licenses', 'crestaproject-cart-recovery' ),
			'licenses_intro'   => __( 'The license keys of your PRO plugins. A license enables automatic updates and support; every feature keeps working without it.', 'crestaproject-cart-recovery' ),
			'no_licenses'      => __( 'No PRO plugin is active.', 'crestaproject-cart-recovery' ),
			'inactive'         => _x( 'Not active', 'plugin status', 'crestaproject-cart-recovery' ),
			'activate'         => __( 'Activate', 'crestaproject-cart-recovery' ),
			'activate_pro'     => __( 'Activate PRO', 'crestaproject-cart-recovery' ),
			/* translators: %s: version number */
			'version'          => __( 'Version %s', 'crestaproject-cart-recovery' ),
			'pro'              => _x( 'PRO', 'badge of the PRO add-on', 'crestaproject-cart-recovery' ),
			'pro_inactive'     => __( 'PRO installed, not active', 'crestaproject-cart-recovery' ),
			'license_valid'    => __( 'License active', 'crestaproject-cart-recovery' ),
			'license_inactive' => __( 'License not active', 'crestaproject-cart-recovery' ),
			'license_expired'  => __( 'License expired', 'crestaproject-cart-recovery' ),
			'license_disabled' => __( 'License disabled', 'crestaproject-cart-recovery' ),
			'license_invalid'  => __( 'License not valid', 'crestaproject-cart-recovery' ),
			'license_limit'    => __( 'No activations left', 'crestaproject-cart-recovery' ),
			'license_nokey'    => __( 'No license key', 'crestaproject-cart-recovery' ),
			'new_tab'          => __( '(opens in a new tab)', 'crestaproject-cart-recovery' ),
			'none'             => __( 'No CrestaProject plugin is installed.', 'crestaproject-cart-recovery' ),
			'inactive_details' => __( 'Activate it to see its pages here.', 'crestaproject-cart-recovery' ),
		);
		return $sets;
	}

	/**
	 * Add the screen under the Cresta menu (Cresta Hub, shipped in the plugin), or under WooCommerce
	 * should the hub be missing.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hook = (string) add_submenu_page(
			class_exists( 'Cresta_Hub', false ) ? Cresta_Hub::SLUG : 'woocommerce',
			__( 'Cart Recovery', 'crestaproject-cart-recovery' ),
			__( 'Cart Recovery', 'crestaproject-cart-recovery' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'page' )
		);
		if ( '' !== $this->hook ) {
			add_action( 'load-' . $this->hook, array( $this, 'handle' ) );
		}
	}

	/**
	 * Tell WooCommerce the screen is one of its own, so it loads its styles and the product search.
	 *
	 * @param array $ids Screen ids.
	 * @return array
	 */
	public function screen_ids( $ids ) {
		$ids   = is_array( $ids ) ? $ids : array();
		$ids[] = '' !== $this->hook ? $this->hook : 'woocommerce_page_' . self::SLUG;
		return $ids;
	}

	/**
	 * Styles and script of the screen.
	 *
	 * @param string $hook Current admin screen.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( ! $this->hook || $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'cresta-cr-admin', CRESTA_CR_URL . 'assets/css/admin.css', array(), CRESTA_CR_VERSION );
		wp_enqueue_script( 'cresta-cr-admin', CRESTA_CR_URL . 'assets/js/admin.js', array(), CRESTA_CR_VERSION, true );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the view.
		if ( isset( $_GET['view'] ) && 'settings' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) {
			// Product search and category picker of WooCommerce (registered on its own screens, as this one is).
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
	}

	/**
	 * Link to the screen on the plugins screen, and to the Pro when it is not installed.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Carts', 'crestaproject-cart-recovery' ) . '</a>', '<a href="' . esc_url( self::url( array( 'view' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'crestaproject-cart-recovery' ) . '</a>' );

		// The Pro loads with all the other plugins, so by now it is known whether it is active.
		if ( ! class_exists( 'Cresta_Cart_Recovery_Pro', false ) ) {
			$links[] = '<a href="' . esc_url( CRESTA_CR_PREMIUM_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'crestaproject-cart-recovery' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Extra views of the screen, added by other plugins (the Pro license and settings).
	 *
	 * @since 1.0.0
	 * @return array Slug => title (heading and link text), render (callable that prints the view) and,
	 *               optionally, handle (callable that runs its actions before the page is printed) and nav
	 *               (false: no link in the header, for a view reached from another one).
	 */
	public function views() {
		/**
		 * Filters the extra views of the Cart Recovery screen, reached with &view={slug}.
		 *
		 * @since 1.0.0
		 * @param array $views Slug => title, render and handle.
		 */
		$views = apply_filters( 'cresta_cr_admin_views', array() );
		$valid = array();
		foreach ( is_array( $views ) ? $views : array() as $slug => $view ) {
			$slug = sanitize_key( $slug );
			if ( ! in_array( $slug, self::OWN_VIEWS, true ) && is_array( $view ) && isset( $view['title'], $view['render'] ) && is_callable( $view['render'] ) ) {
				$valid[ $slug ] = $view;
			}
		}
		return $valid;
	}

	/**
	 * URL of the screen.
	 *
	 * @since 1.0.0
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * URL of the card of a cart.
	 *
	 * @since 1.0.0
	 * @param int $id Cart.
	 * @return string
	 */
	public static function cart_url( $id ) {
		return self::url(
			array(
				'view' => 'cart',
				'cart' => (int) $id,
			)
		);
	}

	/**
	 * Run the requested action before the page is printed.
	 *
	 * @return void
	 */
	public function handle() {
		// WordPress opens the screen only to who can manage WooCommerce; said here too, before any action.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'crestaproject-cart-recovery' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- each branch checks its own nonce.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$views = $this->views();
		if ( isset( $_GET[ Cresta_CR_Admin_Pro::HIDE_ARG ] ) ) {
			$this->pro->hide( sanitize_key( wp_unslash( $_GET[ Cresta_CR_Admin_Pro::HIDE_ARG ] ) ) );
			return;
		}
		if ( isset( $views[ $view ]['handle'] ) && is_callable( $views[ $view ]['handle'] ) ) {
			call_user_func( $views[ $view ]['handle'] );
			return;
		}
		if ( 'sequence' === $view || 'step' === $view ) {
			$this->sequence->handle( $view );
			return;
		}
		if ( 'settings' === $view ) {
			$this->settings_view->handle();
			return;
		}
		if ( 'setup' === $view ) {
			$this->setup->handle();
			return;
		}
		if ( isset( $_POST['cresta_cr_cart_action'], $_POST['cart'] ) ) {
			$this->cart_action( sanitize_key( wp_unslash( $_POST['cresta_cr_cart_action'] ) ), absint( $_POST['cart'] ) );
			return;
		}
		foreach ( array( 'action', 'action2' ) as $field ) {
			$bulk = isset( $_GET[ $field ] ) ? sanitize_key( wp_unslash( $_GET[ $field ] ) ) : '';
			if ( in_array( $bulk, array( 'bulk_exclude', 'bulk_delete' ), true ) ) {
				$this->bulk( $bulk );
				return;
			}
		}
		if ( isset( $_GET['do'], $_GET['cart'] ) ) {
			$this->row_action( sanitize_key( wp_unslash( $_GET['do'] ) ), absint( $_GET['cart'] ) );
		}
		// A search or a page of the list comes from the form: drop what only the bulk actions need.
		if ( isset( $_GET['_wp_http_referer'] ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			wp_safe_redirect( remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'action', 'action2' ), esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) );
			exit;
		}
		// phpcs:enable
	}

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks the view.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$cart = isset( $_GET['cart'] ) ? absint( $_GET['cart'] ) : 0;
		// phpcs:enable
		$views = $this->views();

		echo '<div class="wrap cresta-cr">';
		$this->render_header( in_array( $view, array( 'sequence', 'step' ), true ) ? 'sequence' : ( in_array( $view, array( 'settings', 'setup' ), true ) || isset( $views[ $view ] ) ? $view : '' ) );
		$this->render_environment();
		if ( 'cart' === $view ) {
			$this->render_cart( $cart );
		} elseif ( 'sequence' === $view ) {
			$this->sequence->render_sequence();
		} elseif ( 'step' === $view ) {
			$this->sequence->render_step();
		} elseif ( 'settings' === $view ) {
			$this->settings_view->render();
		} elseif ( 'setup' === $view ) {
			$this->setup->render();
		} elseif ( isset( $views[ $view ] ) ) {
			echo '<h1 class="wp-heading-inline">' . esc_html( $views[ $view ]['title'] ) . '</h1>';
			echo '<hr class="wp-header-end">';
			call_user_func( $views[ $view ]['render'] );
		} else {
			$this->render_carts();
		}
		echo '</div>';
	}

	/**
	 * A state as a coloured pill.
	 *
	 * @since 1.0.0
	 * @param string $state State.
	 * @return string HTML.
	 */
	public static function status_pill( $state ) {
		return sprintf( '<span class="cresta-cr-status cresta-cr-status--%1$s">%2$s</span>', esc_attr( sanitize_key( $state ) ), esc_html( Cresta_CR_Labels::status( $state ) ) );
	}

	/**
	 * A stored UTC date as "3 hours ago" or "in 2 days", with the full date on hover.
	 *
	 * @since 1.0.0
	 * @param string|null $datetime UTC datetime.
	 * @return string HTML, "—" when there is no date.
	 */
	public static function relative_time( $datetime ) {
		$time = Cresta_CR_Carts::timestamp( $datetime );
		if ( null === $time ) {
			return '—';
		}
		return sprintf(
			'<time datetime="%1$s" title="%2$s">%3$s</time>',
			esc_attr( gmdate( 'c', $time ) ),
			esc_attr( Cresta_CR_Labels::date( $datetime ) ),
			esc_html( self::relative( $time ) )
		);
	}

	/**
	 * A time as "3 hours ago" or "in 2 days".
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function relative( $time ) {
		$now = time();
		/* translators: %s: time span, such as "3 hours" */
		return $time <= $now ? sprintf( __( '%s ago', 'crestaproject-cart-recovery' ), human_time_diff( $time, $now ) ) : sprintf( __( 'in %s', 'crestaproject-cart-recovery' ), human_time_diff( $now, $time ) );
	}

	/**
	 * What comes next for a cart, in a few words: abandonment, next reminder, payment, or nothing.
	 *
	 * @since 1.0.0
	 * @param array $cart  Cart.
	 * @param bool  $short For the list: fewer words.
	 * @return string Plain text, "—" for a closed cart.
	 */
	public function next_text( array $cart, $short = false ) {
		if ( ! Cresta_CR_Lifecycle::is_open( $cart['status'] ) ) {
			/**
			 * Filters what comes next for a closed cart: an add-on that still follows it says so (the payment
			 * reminders of the Pro for an unpaid cart).
			 *
			 * @since 1.0.0
			 * @param string $text  Plain text, "—" when nothing comes.
			 * @param array  $cart  Cart.
			 * @param bool   $short For the list: fewer words.
			 */
			return (string) apply_filters( 'cresta_cr_next_text', '—', $cart, (bool) $short );
		}
		if ( $cart['order_id'] ) {
			/* translators: %d: number of the order */
			return $short ? __( 'Waiting for payment', 'crestaproject-cart-recovery' ) : sprintf( __( 'Waiting for the payment of order #%d', 'crestaproject-cart-recovery' ), $cart['order_id'] );
		}
		if ( Cresta_CR_Lifecycle::ACTIVE === $cart['status'] ) {
			$at = (int) Cresta_CR_Carts::timestamp( $cart['updated_at'] ) + (int) $this->settings->get( 'abandon_after' ) * MINUTE_IN_SECONDS;
			/* translators: %s: time span, such as "in 20 minutes" */
			return $at > time() ? sprintf( __( 'Abandoned %s', 'crestaproject-cart-recovery' ), self::relative( $at ) ) : __( 'Abandoned at the next run', 'crestaproject-cart-recovery' );
		}
		$next = $this->plugin->jobs()->next_message( $cart );
		if ( $next ) {
			$flow = $this->plugin->flows()->get( $cart['flow_id'] );
			$name = $this->step_name( $flow, $next['step']['id'] );
			/* translators: 1: name of the reminder, such as "Email 2", 2: time span, such as "in 3 hours" */
			return $next['due'] > time() ? sprintf( __( '%1$s %2$s', 'crestaproject-cart-recovery' ), $name, self::relative( $next['due'] ) ) : sprintf( __( '%s at the next run', 'crestaproject-cart-recovery' ), $name );
		}
		$lost = Cresta_CR_Carts::timestamp( $cart['next_at'] );
		/* translators: %s: time span, such as "in 5 days" */
		return null !== $lost && $lost > time() ? sprintf( __( 'No reminder left: lost %s', 'crestaproject-cart-recovery' ), self::relative( $lost ) ) : __( 'No reminder left', 'crestaproject-cart-recovery' );
	}

	/**
	 * Name of a step of a flow: "Email 2", by its place in the sequence.
	 *
	 * @param array|null $flow    Flow.
	 * @param string     $step_id Step.
	 * @return string
	 */
	private function step_name( $flow, $step_id ) {
		// A step of another flow (the payment reminders of the Pro, a flow changed since): looked up by its id.
		$flows = array( $flow );
		if ( ! $flow || ! in_array( (string) $step_id, array_map( 'strval', array_column( (array) $flow['steps'], 'id' ) ), true ) ) {
			$flows[] = $this->plugin->flows()->with_step( $step_id );
		}
		foreach ( $flows as $candidate ) {
			$number = 0;
			foreach ( $candidate && is_array( $candidate['steps'] ) ? $candidate['steps'] : array() as $step ) {
				++$number;
				if ( isset( $step['id'] ) && (string) $step['id'] === (string) $step_id ) {
					return Cresta_CR_Labels::step( $step, $number );
				}
			}
		}
		return __( 'A removed email', 'crestaproject-cart-recovery' );
	}

	/**
	 * Filters of the list and of the indicators, from the address.
	 *
	 * @return array status, search, period, since.
	 */
	private function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only filters the list.
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : self::DEFAULT_PERIOD;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$period = in_array( $period, self::PERIODS, true ) ? $period : self::DEFAULT_PERIOD;
		return array(
			'status' => in_array( $status, Cresta_CR_Lifecycle::states(), true ) ? $status : '',
			'search' => $search,
			'period' => $period,
			'since'  => 'all' === $period ? '' : Cresta_CR_Carts::now( time() - (int) $period * DAY_IN_SECONDS ),
		);
	}

	/**
	 * Bar on top of every view: name and links to the views.
	 *
	 * @param string $current Current view: "" for the carts (and the card of a cart), or an extra view.
	 * @return void
	 */
	private function render_header( $current ) {
		$links = array(
			''         => __( 'Carts', 'crestaproject-cart-recovery' ),
			'sequence' => __( 'Sequence', 'crestaproject-cart-recovery' ),
			'settings' => __( 'Settings', 'crestaproject-cart-recovery' ),
		);
		if ( ! $this->setup->done() || 'setup' === $current ) {
			$links['setup'] = __( 'Guided setup', 'crestaproject-cart-recovery' );
		}
		foreach ( $this->views() as $slug => $view ) {
			if ( ! isset( $view['nav'] ) || false !== $view['nav'] ) {
				$links[ $slug ] = $view['title'];
			}
		}
		/**
		 * Filters the links of the header of the screen and the current one: an add-on puts its own view in
		 * place of one of the free plugin (the Sequences of the Pro instead of the Sequence).
		 *
		 * @since 1.0.0
		 * @param array $nav links (view slug => label, "" for the carts) and current (slug).
		 */
		$nav = apply_filters(
			'cresta_cr_admin_nav',
			array(
				'links'   => $links,
				'current' => $current,
			)
		);
		if ( is_array( $nav ) && isset( $nav['links'] ) && is_array( $nav['links'] ) ) {
			$links   = $nav['links'];
			$current = isset( $nav['current'] ) ? (string) $nav['current'] : $current;
		}
		?>
		<div class="cresta-cr-header">
			<div class="cresta-cr-header__side">
				<a class="cresta-cr-header__brand" href="<?php echo esc_url( self::url() ); ?>">
					<span class="cresta-cr-header__logo"><?php echo wp_kses( self::mark(), self::icon_kses() ); ?></span>
					<?php esc_html_e( 'Cart Recovery', 'crestaproject-cart-recovery' ); ?>
				</a>
				<?php Cresta_CR_Admin_Pro::render_edition(); ?>
			</div>
			<nav class="cresta-cr-header__nav" aria-label="<?php esc_attr_e( 'Cart Recovery', 'crestaproject-cart-recovery' ); ?>">
				<?php foreach ( $links as $slug => $label ) : ?>
					<a href="<?php echo esc_url( '' === $slug ? self::url() : self::url( array( 'view' => $slug ) ) ); ?>"<?php echo $slug === $current ? ' class="is-current" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	/**
	 * The carts view: indicators and list. Until the first cart is captured, it says where carts come from.
	 *
	 * @return void
	 */
	private function render_carts() {
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Carts', 'crestaproject-cart-recovery' ) . '</h1>';
		echo '<hr class="wp-header-end">';
		$this->render_notice();

		if ( 0 === $this->plugin->carts()->count() ) {
			?>
			<div class="cresta-cr-empty">
				<span class="cresta-cr-icon cresta-cr-icon--large"><?php echo wp_kses( self::icon( 'cart' ), self::icon_kses() ); ?></span>
				<h2><?php esc_html_e( 'No carts yet', 'crestaproject-cart-recovery' ); ?></h2>
				<p><?php esc_html_e( 'Carts show up here when a customer types their email at checkout and leaves without ordering.', 'crestaproject-cart-recovery' ); ?></p>
				<?php if ( ! $this->setup->done() ) : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( Cresta_CR_Admin_Setup::url() ); ?>"><?php esc_html_e( 'Start the setup', 'crestaproject-cart-recovery' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php
			return;
		}

		if ( ! $this->settings->get( 'enabled' ) ) {
			printf(
				'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Cart Recovery is off: no new cart is saved and no email goes out.', 'crestaproject-cart-recovery' ),
				esc_url( self::url( array( 'view' => 'settings' ) ) ),
				esc_html__( 'Turn it on in the settings', 'crestaproject-cart-recovery' )
			);
		}
		$filters = $this->filters();
		$this->render_stats( $filters );
		$this->pro->render_payments();

		require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin-carts-table.php';
		$table = new Cresta_CR_Admin_Carts_Table( $this, $this->plugin->carts(), $filters );
		$table->prepare_items();
		$table->views();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="period" value="<?php echo esc_attr( $filters['period'] ); ?>">
			<?php if ( '' !== $filters['status'] ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $filters['status'] ); ?>">
			<?php endif; ?>
			<?php $table->search_box( __( 'Search by email', 'crestaproject-cart-recovery' ), 'cresta-cr-search' ); ?>
			<?php $table->display(); ?>
		</form>
		<?php
	}

	/**
	 * The indicators of the period: abandoned, reminded, recovered with the revenue, recovery rate,
	 * returned on their own (shown apart: not counted as recovered).
	 *
	 * @param array $filters Filters of the list.
	 * @return void
	 */
	private function render_stats( array $filters ) {
		$stats   = $this->plugin->carts()->stats( $filters['since'] );
		$revenue = array();
		foreach ( $stats['revenue'] as $currency => $amount ) {
			$revenue[] = wc_price( $amount, array( 'currency' => $currency ) );
		}
		$periods = array(
			'7'   => __( 'Last 7 days', 'crestaproject-cart-recovery' ),
			'30'  => __( 'Last 30 days', 'crestaproject-cart-recovery' ),
			'90'  => __( 'Last 90 days', 'crestaproject-cart-recovery' ),
			'all' => __( 'All time', 'crestaproject-cart-recovery' ),
		);
		$tiles   = array(
			'abandoned' => array(
				'label' => _x( 'Abandoned', 'indicator: number of carts', 'crestaproject-cart-recovery' ),
				'value' => number_format_i18n( $stats['abandoned'] ),
				'hint'  => __( 'Left without ordering', 'crestaproject-cart-recovery' ),
			),
			'reminded'  => array(
				'label' => __( 'Reminded', 'crestaproject-cart-recovery' ),
				'value' => number_format_i18n( $stats['reminded'] ),
				'hint'  => __( 'Received at least one email', 'crestaproject-cart-recovery' ),
			),
			'recovered' => array(
				'label' => _x( 'Recovered', 'indicator: number of carts', 'crestaproject-cart-recovery' ),
				'value' => number_format_i18n( $stats['recovered'] ),
				'hint'  => $revenue ? implode( ' · ', $revenue ) : wc_price( 0 ),
				'html'  => true,
				'main'  => true,
			),
			'rate'      => array(
				'label' => __( 'Recovery rate', 'crestaproject-cart-recovery' ),
				'value' => $stats['reminded'] ? number_format_i18n( 100 * $stats['recovered'] / $stats['reminded'], 1 ) . '%' : '—',
				'hint'  => __( 'Recovered out of reminded', 'crestaproject-cart-recovery' ),
			),
			'returned'  => array(
				'label' => __( 'Returned on their own', 'crestaproject-cart-recovery' ),
				'value' => number_format_i18n( $stats['returned'] ),
				'hint'  => __( 'Ordered without the link or the coupon: not counted as recovered', 'crestaproject-cart-recovery' ),
			),
		);
		/**
		 * Filters the indicators above the list of the carts: an add-on adds its own, or changes these.
		 *
		 * @since 1.0.0
		 * @param array $tiles   Key => label, value, hint (text; HTML when "html" is true), main (bool).
		 * @param array $stats   Counts of the period, from Cresta_CR_Carts::stats().
		 * @param array $filters Filters of the list: period, since, status, search.
		 */
		$tiles = array_filter(
			(array) apply_filters( 'cresta_cr_admin_stats', $tiles, $stats, $filters ),
			static function ( $tile ) {
				return is_array( $tile ) && isset( $tile['label'], $tile['value'] );
			}
		);
		?>
		<div class="cresta-cr-toolbar">
			<nav class="cresta-cr-periods" aria-label="<?php esc_attr_e( 'Period', 'crestaproject-cart-recovery' ); ?>">
				<?php foreach ( $periods as $key => $label ) : ?>
					<a href="
					<?php
					echo esc_url(
						self::url(
							array_filter(
								array(
									'period' => (string) $key,
									'status' => $filters['status'],
									's'      => $filters['search'],
								)
							)
						)
					);
					?>
								"<?php echo (string) $key === $filters['period'] ? ' class="is-current" aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<span class="cresta-cr-muted"><?php esc_html_e( 'Carts saved in the period', 'crestaproject-cart-recovery' ); ?></span>
		</div>
		<ul class="cresta-cr-stats">
			<?php foreach ( $tiles as $tile ) : ?>
				<li class="cresta-cr-stat<?php echo empty( $tile['main'] ) ? '' : ' cresta-cr-stat--main'; ?>">
					<span class="cresta-cr-stat__label"><?php echo esc_html( $tile['label'] ); ?></span>
					<strong class="cresta-cr-stat__value"><?php echo esc_html( $tile['value'] ); ?></strong>
					<span class="cresta-cr-stat__hint"><?php echo empty( $tile['html'] ) ? esc_html( isset( $tile['hint'] ) ? $tile['hint'] : '' ) : wp_kses_post( isset( $tile['hint'] ) ? $tile['hint'] : '' ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * The card of a cart.
	 *
	 * @param int $id Cart.
	 * @return void
	 */
	private function render_cart( $id ) {
		$cart = $this->plugin->carts()->get( $id );
		if ( ! $cart ) {
			echo '<h1 class="wp-heading-inline">' . esc_html__( 'Cart', 'crestaproject-cart-recovery' ) . '</h1><hr class="wp-header-end">';
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That cart no longer exists.', 'crestaproject-cart-recovery' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to the carts', 'crestaproject-cart-recovery' ) . '</a></p></div>';
			return;
		}
		$flow = $cart['flow_id'] ? $this->plugin->flows()->get( $cart['flow_id'] ) : null;
		?>
		<p class="cresta-cr-back"><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All carts', 'crestaproject-cart-recovery' ); ?></a></p>
		<h1 class="wp-heading-inline cresta-cr-card-title">
			<?php
			/* translators: %d: number of the cart */
			echo esc_html( sprintf( __( 'Cart #%d', 'crestaproject-cart-recovery' ), $cart['id'] ) );
			echo ' ' . self::status_pill( $cart['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_pill().
			?>
		</h1>
		<hr class="wp-header-end">
		<?php $this->render_notice(); ?>
		<div class="cresta-cr-card">
			<div class="cresta-cr-card__main">
				<?php
				$this->render_products( $cart );
				$this->render_customer( $cart );
				$this->render_history( $cart, $flow );
				?>
			</div>
			<aside class="cresta-cr-card__side">
				<?php $this->render_side( $cart ); ?>
			</aside>
		</div>
		<?php
	}

	/**
	 * Panel of the products of a cart.
	 *
	 * @param array $cart Cart.
	 * @return void
	 */
	private function render_products( array $cart ) {
		$currency = '' !== (string) $cart['currency'] ? $cart['currency'] : get_woocommerce_currency();
		$with_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		?>
		<section class="cresta-cr-panel">
			<h2><?php esc_html_e( 'Products', 'crestaproject-cart-recovery' ); ?></h2>
			<?php if ( ! $cart['contents'] ) : ?>
				<p class="cresta-cr-muted"><?php esc_html_e( 'No products.', 'crestaproject-cart-recovery' ); ?></p>
			<?php else : ?>
				<table class="cresta-cr-lines">
					<tbody>
					<?php
					foreach ( $cart['contents'] as $line ) :
						if ( ! is_array( $line ) ) {
							continue;
						}
						$id      = ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : ( isset( $line['product_id'] ) ? (int) $line['product_id'] : 0 );
						$product = $id ? wc_get_product( $id ) : null;
						$name    = isset( $line['name'] ) && '' !== $line['name'] ? $line['name'] : ( $product ? $product->get_name() : '#' . $id );
						$edit    = $product ? get_edit_post_link( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ) : '';
						$details = ! empty( $line['variation'] ) && is_array( $line['variation'] ) ? wc_get_formatted_variation( $line['variation'], true ) : '';
						$extra   = array();
						foreach ( isset( $line['item_data'] ) && is_array( $line['item_data'] ) ? $line['item_data'] : array() as $key => $value ) {
							$extra[] = $key . ': ' . ( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) );
						}
						$amount = ( isset( $line['line_subtotal'] ) ? (float) $line['line_subtotal'] : 0.0 ) + ( $with_tax && isset( $line['line_subtotal_tax'] ) ? (float) $line['line_subtotal_tax'] : 0.0 );
						?>
						<tr>
							<td class="cresta-cr-lines__image"><?php echo $product ? wp_kses_post( $product->get_image( array( 40, 40 ) ) ) : ''; ?></td>
							<td class="cresta-cr-lines__name">
								<?php echo $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ); ?>
								<?php if ( '' !== $details ) : ?>
									<span class="cresta-cr-muted"><?php echo esc_html( wp_strip_all_tags( $details ) ); ?></span>
								<?php endif; ?>
								<?php if ( $extra ) : ?>
									<span class="cresta-cr-muted"><?php echo esc_html( implode( ', ', $extra ) ); ?></span>
								<?php endif; ?>
								<?php if ( ! $product ) : ?>
									<span class="cresta-cr-muted"><?php esc_html_e( 'No longer in the store', 'crestaproject-cart-recovery' ); ?></span>
								<?php endif; ?>
							</td>
							<td class="cresta-cr-lines__qty">&times; <?php echo esc_html( isset( $line['quantity'] ) ? (string) $line['quantity'] : '1' ); ?></td>
							<td class="cresta-cr-lines__price"><?php echo wp_kses_post( wc_price( $amount, array( 'currency' => $currency ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th colspan="3"><?php esc_html_e( 'Cart total', 'crestaproject-cart-recovery' ); ?></th>
							<td class="cresta-cr-lines__price"><?php echo wp_kses_post( wc_price( $cart['total'], array( 'currency' => $currency ) ) ); ?></td>
						</tr>
					</tfoot>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Panel of the customer of a cart.
	 *
	 * @param array $cart Cart.
	 * @return void
	 */
	private function render_customer( array $cart ) {
		$customer = $cart['customer'];
		$country  = isset( $customer['country'] ) ? (string) $customer['country'] : '';
		$names    = WC()->countries ? WC()->countries->get_countries() : array();
		$user     = $cart['user_id'] ? get_userdata( $cart['user_id'] ) : false;
		$rows     = array(
			__( 'Email', 'crestaproject-cart-recovery' )   => '' !== $cart['email'] ? '<a href="mailto:' . esc_attr( $cart['email'] ) . '">' . esc_html( $cart['email'] ) . '</a>' : '',
			__( 'Name', 'crestaproject-cart-recovery' )    => esc_html( trim( ( isset( $customer['first_name'] ) ? $customer['first_name'] : '' ) . ' ' . ( isset( $customer['last_name'] ) ? $customer['last_name'] : '' ) ) ),
			__( 'Phone', 'crestaproject-cart-recovery' )   => isset( $customer['phone'] ) ? esc_html( $customer['phone'] ) : '',
			__( 'Country', 'crestaproject-cart-recovery' ) => esc_html( isset( $names[ $country ] ) ? html_entity_decode( $names[ $country ], ENT_QUOTES, 'UTF-8' ) : $country ),
			__( 'Postcode', 'crestaproject-cart-recovery' ) => isset( $customer['postcode'] ) ? esc_html( $customer['postcode'] ) : '',
			__( 'Account', 'crestaproject-cart-recovery' ) => $user ? '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->display_name ) . '</a>' : '',
			__( 'Language', 'crestaproject-cart-recovery' ) => esc_html( $cart['locale'] ),
			__( 'Saved with', 'crestaproject-cart-recovery' ) => '' !== (string) $cart['consent'] ? esc_html( Cresta_CR_Labels::consent( $cart['consent'] ) ) : '',
		);
		/**
		 * Filters the rows of the customer panel of a cart (an add-on shows the fields it saves).
		 *
		 * @since 1.0.0
		 * @param array $rows Label => HTML value; empty values are not shown.
		 * @param array $cart Cart.
		 */
		$rows = (array) apply_filters( 'cresta_cr_admin_customer_rows', $rows, $cart );
		?>
		<section class="cresta-cr-panel">
			<h2><?php esc_html_e( 'Customer', 'crestaproject-cart-recovery' ); ?></h2>
			<?php if ( '' === $cart['email'] ) : ?>
				<p class="cresta-cr-muted"><?php esc_html_e( 'The personal data of this cart was removed. What is left (products, amounts, dates) keeps the numbers true.', 'crestaproject-cart-recovery' ); ?></p>
			<?php endif; ?>
			<dl class="cresta-cr-details">
				<?php foreach ( $rows as $label => $value ) : ?>
					<?php if ( '' !== trim( wp_strip_all_tags( $value ) ) ) : ?>
						<dt><?php echo esc_html( $label ); ?></dt>
						<dd><?php echo wp_kses_post( $value ); ?></dd>
					<?php endif; ?>
				<?php endforeach; ?>
			</dl>
		</section>
		<?php
	}

	/**
	 * Panel of the history of a cart, oldest first.
	 *
	 * @param array      $cart Cart.
	 * @param array|null $flow Its flow.
	 * @return void
	 */
	private function render_history( array $cart, $flow ) {
		$sources = array(
			'blocks'     => __( 'from the Checkout block', 'crestaproject-cart-recovery' ),
			'classic'    => __( 'from the classic checkout', 'crestaproject-cart-recovery' ),
			'registered' => __( 'from the account of the customer', 'crestaproject-cart-recovery' ),
			'optin'      => __( 'when the consent box was ticked', 'crestaproject-cart-recovery' ),
		);
		?>
		<section class="cresta-cr-panel">
			<h2><?php esc_html_e( 'History', 'crestaproject-cart-recovery' ); ?></h2>
			<ol class="cresta-cr-timeline">
				<?php
				foreach ( $this->plugin->events()->for_cart( $cart['id'] ) as $event ) :
					$data   = $event['data'];
					$detail = '';
					switch ( $event['type'] ) {
						case 'captured':
							$detail = isset( $data['source'], $sources[ $data['source'] ] ) ? esc_html( $sources[ $data['source'] ] ) : '';
							break;
						case 'sent':
						case 'send_failed':
						case 'skipped':
						case 'opened':
							$detail = esc_html( $this->step_name( $flow, $event['step_id'] ) );
							if ( 'sent' === $event['type'] && ! empty( $data['subject'] ) && is_string( $data['subject'] ) ) {
								$detail .= ' · ' . esc_html( $data['subject'] );
							}
							if ( 'send_failed' === $event['type'] && ! empty( $data['error'] ) && is_string( $data['error'] ) ) {
								$detail .= ' · ' . esc_html( $data['error'] );
							}
							if ( 'skipped' === $event['type'] && isset( $data['reason'] ) && Cresta_CR_Environment::SKIPPED === $data['reason'] ) {
								$detail .= ' · ' . esc_html__( 'not sent: the site is not the live store', 'crestaproject-cart-recovery' );
							}
							break;
						default:
							// Events of an add-on about a message: its name, then its subject or error.
							if ( '' !== (string) $event['step_id'] ) {
								$detail = esc_html( $this->step_name( $flow, $event['step_id'] ) );
								foreach ( array( 'subject', 'error' ) as $key ) {
									if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
										$detail .= ' · ' . esc_html( $data[ $key ] );
									}
								}
							}
							break;
						case 'restored':
							$parts = array();
							if ( ! empty( $data['coupon'] ) ) {
								$parts[] = __( 'with the coupon', 'crestaproject-cart-recovery' );
							}
							if ( ! empty( $data['missing'] ) ) {
								/* translators: %d: number of products */
								$parts[] = sprintf( _n( '%d product no longer available', '%d products no longer available', (int) $data['missing'], 'crestaproject-cart-recovery' ), (int) $data['missing'] );
							}
							$detail = esc_html( implode( ', ', $parts ) );
							break;
						case 'coupon_created':
							$detail = ! empty( $data['code'] ) ? '<code>' . esc_html( $data['code'] ) . '</code>' : '';
							break;
						case 'order_linked':
							$detail = self::order_link( isset( $data['order'] ) ? (int) $data['order'] : 0 ) . ( ! empty( $data['restored'] ) ? ' · ' . esc_html__( 'through the link', 'crestaproject-cart-recovery' ) : '' );
							break;
						case 'closed':
							$reason = isset( $data['reason'] ) ? Cresta_CR_Labels::reason( $data['reason'] ) : '';
							$detail = esc_html( Cresta_CR_Labels::status( isset( $data['status'] ) ? $data['status'] : '' ) . ( '' !== $reason ? ' · ' . $reason : '' ) );
							if ( ! empty( $data['order'] ) ) {
								$detail .= ' · ' . self::order_link( (int) $data['order'] );
							}
							break;
					}
					/**
					 * Filters the detail of an event in the history of a cart (an add-on describes its own events).
					 *
					 * @since 1.0.0
					 * @param string $detail HTML, already escaped; "" for none.
					 * @param array  $event  Event: type, step_id, channel, data, created_at.
					 * @param array  $cart   Cart.
					 */
					$detail = (string) apply_filters( 'cresta_cr_history_detail', $detail, $event, $cart );
					?>
					<li class="cresta-cr-timeline__item cresta-cr-timeline__item--<?php echo esc_attr( sanitize_key( $event['type'] ) ); ?>">
						<span class="cresta-cr-timeline__what"><?php echo esc_html( Cresta_CR_Labels::event( $event['type'] ) ); ?></span>
						<?php if ( '' !== $detail ) : ?>
							<span class="cresta-cr-timeline__detail"><?php echo wp_kses_post( $detail ); ?></span>
						<?php endif; ?>
						<span class="cresta-cr-timeline__when"><?php echo esc_html( Cresta_CR_Labels::date( $event['created_at'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
	}

	/**
	 * Side box of the card: state, dates, what comes next, order, coupon, actions.
	 *
	 * @param array $cart Cart.
	 * @return void
	 */
	private function render_side( array $cart ) {
		$currency = '' !== (string) $cart['currency'] ? $cart['currency'] : get_woocommerce_currency();
		$reason   = Cresta_CR_Labels::reason( $cart['close_reason'] );
		$dates    = array(
			__( 'Saved', 'crestaproject-cart-recovery' )  => $cart['created_at'],
			__( 'Last activity', 'crestaproject-cart-recovery' ) => $cart['updated_at'],
			__( 'Abandoned', 'crestaproject-cart-recovery' ) => $cart['abandoned_at'],
			__( 'Closed', 'crestaproject-cart-recovery' ) => $cart['closed_at'],
		);
		$next     = $this->next_text( $cart );
		$sendable = null !== $this->plugin->jobs()->next_message( $cart );
		$coupon   = '' !== (string) $cart['coupon_code'] ? wc_get_coupon_id_by_code( $cart['coupon_code'] ) : 0;
		$link_end = '' !== (string) $cart['token_salt'] ? Cresta_CR_Carts::timestamp( $cart['token_expires_at'] ) : null;
		?>
		<div class="cresta-cr-side">
			<p class="cresta-cr-side__state">
				<?php echo self::status_pill( $cart['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_pill(). ?>
				<?php if ( '' !== $reason ) : ?>
					<span class="cresta-cr-muted"><?php echo esc_html( $reason ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( '—' !== $next ) : ?>
				<p class="cresta-cr-side__next"><strong><?php esc_html_e( 'Next:', 'crestaproject-cart-recovery' ); ?></strong> <?php echo esc_html( $next ); ?></p>
			<?php endif; ?>
			<?php Cresta_CR_Admin_Pro::render_unpaid( $cart ); ?>
			<dl class="cresta-cr-details cresta-cr-details--side">
				<?php foreach ( $dates as $label => $date ) : ?>
					<?php if ( $date ) : ?>
						<dt><?php echo esc_html( $label ); ?></dt>
						<dd><?php echo esc_html( Cresta_CR_Labels::date( $date ) ); ?></dd>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( $cart['order_id'] ) : ?>
					<dt><?php esc_html_e( 'Order', 'crestaproject-cart-recovery' ); ?></dt>
					<dd>
						<?php
						echo wp_kses_post( self::order_link( $cart['order_id'] ) );
						if ( null !== $cart['order_total'] ) {
							echo ' · ' . wp_kses_post( wc_price( $cart['order_total'], array( 'currency' => $currency ) ) );
						}
						?>
					</dd>
				<?php endif; ?>
				<?php if ( '' !== (string) $cart['coupon_code'] ) : ?>
					<dt><?php esc_html_e( 'Coupon', 'crestaproject-cart-recovery' ); ?></dt>
					<dd><?php echo $coupon ? '<a href="' . esc_url( (string) get_edit_post_link( $coupon ) ) . '"><code>' . esc_html( $cart['coupon_code'] ) . '</code></a>' : '<code>' . esc_html( $cart['coupon_code'] ) . '</code>'; ?></dd>
				<?php endif; ?>
				<?php if ( null !== $link_end ) : ?>
					<dt><?php esc_html_e( 'Restore link', 'crestaproject-cart-recovery' ); ?></dt>
					<dd>
						<?php
						/* translators: %s: date */
						echo esc_html( $link_end > time() ? sprintf( __( 'Valid until %s', 'crestaproject-cart-recovery' ), Cresta_CR_Labels::date( $cart['token_expires_at'] ) ) : __( 'Expired', 'crestaproject-cart-recovery' ) );
						?>
					</dd>
				<?php endif; ?>
			</dl>
			<div class="cresta-cr-side__actions">
				<?php
				if ( $sendable ) {
					$this->action_button( $cart['id'], 'send_now', __( 'Send the next reminder now', 'crestaproject-cart-recovery' ), 'button button-primary' );
				}
				if ( null !== $link_end && '' !== $cart['email'] ) {
					$this->action_button( $cart['id'], 'new_link', __( 'Generate a new link', 'crestaproject-cart-recovery' ), 'button', __( 'The links in the emails already sent will stop working. Go on?', 'crestaproject-cart-recovery' ) );
				}
				if ( Cresta_CR_Lifecycle::is_open( $cart['status'] ) ) {
					$this->action_button( $cart['id'], 'exclude', __( 'Exclude from the reminders', 'crestaproject-cart-recovery' ), 'button' );
				}
				$this->action_button( $cart['id'], 'delete', __( 'Delete', 'crestaproject-cart-recovery' ), 'button-link button-link-delete', __( 'Delete this cart and its history? This cannot be undone.', 'crestaproject-cart-recovery' ) );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * A button of the card, in its own small form with the nonce of the cart.
	 *
	 * @param int    $id      Cart.
	 * @param string $action  Action.
	 * @param string $label   Text.
	 * @param string $classes Classes of the button.
	 * @param string $confirm Question asked first, if any.
	 * @return void
	 */
	private function action_button( $id, $action, $label, $classes, $confirm = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( self::cart_url( $id ) ); ?>">
			<?php wp_nonce_field( 'cresta_cr_cart_' . $id ); ?>
			<input type="hidden" name="cart" value="<?php echo esc_attr( (string) $id ); ?>">
			<button type="submit" name="cresta_cr_cart_action" value="<?php echo esc_attr( $action ); ?>" class="<?php echo esc_attr( $classes ); ?>"<?php echo '' !== $confirm ? ' data-cresta-cr-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Link to an order in the admin, "#123".
	 *
	 * @since 1.0.0
	 *
	 * @param int $order_id Order.
	 * @return string HTML.
	 */
	public static function order_link( $order_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order ) {
			/* translators: %d: number of the order */
			return $order_id ? esc_html( sprintf( __( 'Order #%d (deleted)', 'crestaproject-cart-recovery' ), $order_id ) ) : '';
		}
		return sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( $order->get_id() ) ),
			/* translators: %s: number of the order */
			esc_html( sprintf( __( 'Order #%s', 'crestaproject-cart-recovery' ), $order->get_order_number() ) )
		);
	}

	/**
	 * An action of the card of a cart.
	 *
	 * @param string $action send_now, new_link, exclude or delete.
	 * @param int    $id     Cart.
	 * @return void
	 */
	private function cart_action( $action, $id ) {
		check_admin_referer( 'cresta_cr_cart_' . $id );
		$carts = $this->plugin->carts();
		$cart  = $carts->get( $id );
		if ( ! $cart ) {
			$this->redirect( array( 'message' => 'not_found' ) );
		}
		$back = array(
			'view' => 'cart',
			'cart' => $id,
		);
		switch ( $action ) {
			case 'send_now':
				$this->redirect( array_merge( $back, array( 'message' => 'send_' . $this->plugin->jobs()->send_now( $id ) ) ) );
				break;
			case 'new_link':
				$carts->update( $id, array( 'token_salt' => Cresta_CR_Token::new_salt() ) );
				$this->plugin->events()->add( $id, 'link_renewed' );
				$this->redirect( array_merge( $back, array( 'message' => 'new_link' ) ) );
				break;
			case 'exclude':
				$moved = $carts->move( $cart, 'exclude', array(), '', 'admin' );
				$this->redirect( array_merge( $back, array( 'message' => $moved ? 'excluded' : 'failed' ) ) );
				break;
			case 'delete':
				$carts->delete( $id );
				$this->redirect( array( 'message' => 'deleted' ) );
				break;
		}
		$this->redirect( $back );
	}

	/**
	 * An action from a row of the list.
	 *
	 * @param string $action exclude or delete.
	 * @param int    $id     Cart.
	 * @return void
	 */
	private function row_action( $action, $id ) {
		if ( ! in_array( $action, array( 'exclude', 'delete' ), true ) ) {
			return;
		}
		check_admin_referer( 'cresta_cr_' . $action . '_' . $id );
		$carts = $this->plugin->carts();
		$cart  = $carts->get( $id );
		if ( ! $cart ) {
			$this->redirect( array( 'message' => 'not_found' ) );
		}
		if ( 'delete' === $action ) {
			$carts->delete( $id );
			$this->redirect( array( 'message' => 'deleted' ) );
		}
		$this->redirect( array( 'message' => $carts->move( $cart, 'exclude', array(), '', 'admin' ) ? 'excluded' : 'failed' ) );
	}

	/**
	 * A bulk action on the ticked carts.
	 *
	 * @param string $action bulk_exclude or bulk_delete.
	 * @return void
	 */
	private function bulk( $action ) {
		check_admin_referer( 'bulk-carts' );
		$ids   = isset( $_GET['cart_ids'] ) ? array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_GET['cart_ids'] ) ) ) ) : array();
		$carts = $this->plugin->carts();
		$count = 0;
		foreach ( $ids as $id ) {
			$cart = $carts->get( $id );
			if ( ! $cart ) {
				continue;
			}
			if ( 'bulk_delete' === $action ) {
				$carts->delete( $id );
				++$count;
			} elseif ( $carts->move( $cart, 'exclude', array(), '', 'admin' ) ) {
				++$count;
			}
		}
		$this->redirect(
			array(
				'message' => $action,
				'count'   => $count,
			)
		);
	}

	/**
	 * Redirect to the screen and stop.
	 *
	 * @param array $args Query arguments.
	 * @return void
	 */
	private function redirect( array $args ) {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * On a site that does not send (staging, development, local, or the filter), what that means, at the top of
	 * every view; also when a copy sends anyway.
	 *
	 * @return void
	 */
	private function render_environment() {
		$type = Cresta_CR_Environment::type();
		$send = Cresta_CR_Environment::can_send();
		if ( 'production' === $type && $send ) {
			return;
		}
		if ( 'production' === $type ) {
			$text = __( 'Reminders to customers are switched off on this site by code (filter cresta_cr_can_send): carts are saved and followed, every reminder passes as skipped. Tests to your address still go out.', 'crestaproject-cart-recovery' );
		} elseif ( $send ) {
			/* translators: %s: environment type of the site, such as staging */
			$text = sprintf( __( 'This site is not the live store (environment: %s), but reminders go to customers anyway (filter cresta_cr_can_send): make sure the emails of these carts are yours to write to.', 'crestaproject-cart-recovery' ), $type );
		} else {
			/* translators: %s: environment type of the site, such as staging */
			$text = sprintf( __( 'This site is not the live store (environment: %s): Cart Recovery saves and follows carts, but sends no email to customers. Every reminder passes as skipped. Tests to your address still go out.', 'crestaproject-cart-recovery' ), $type );
		}
		echo '<div class="notice notice-warning inline cresta-cr-environment"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The message after an action of the screen.
	 *
	 * @return void
	 */
	private function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks a message.
		$message = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
		$count   = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		// phpcs:enable
		$messages = array(
			'setup_done'          => array( 'success', __( 'Cart Recovery is on: from now on carts are saved at checkout and the emails follow your sequence.', 'crestaproject-cart-recovery' ) ),
			'excluded'            => array( 'success', __( 'Cart excluded: it gets no more reminders.', 'crestaproject-cart-recovery' ) ),
			'deleted'             => array( 'success', __( 'Cart deleted.', 'crestaproject-cart-recovery' ) ),
			'new_link'            => array( 'success', __( 'New link generated: the links in the emails already sent no longer work. The next reminder carries the new one.', 'crestaproject-cart-recovery' ) ),
			'send_sent'           => array( 'success', __( 'Reminder sent.', 'crestaproject-cart-recovery' ) ),
			'send_failed'         => array( 'error', __( 'The reminder could not be sent: the error is in the history. The plugin tries again in an hour.', 'crestaproject-cart-recovery' ) ),
			'send_stopped'        => array( 'warning', __( 'No reminder sent: the cart has just closed (the customer ordered, unsubscribed, or the products are no longer for sale).', 'crestaproject-cart-recovery' ) ),
			'send_none'           => array( 'warning', __( 'No reminder left to send for this cart.', 'crestaproject-cart-recovery' ) ),
			'send_busy'           => array( 'warning', __( 'The plugin is handling this cart right now: try again in a minute.', 'crestaproject-cart-recovery' ) ),
			'send_not_allowed'    => array( 'warning', __( 'This cart cannot receive reminders now.', 'crestaproject-cart-recovery' ) ),
			'send_not_production' => array( 'warning', __( 'Not sent: this site is not the live store, so no email goes to customers.', 'crestaproject-cart-recovery' ) ),
			'not_found'           => array( 'error', __( 'That cart no longer exists.', 'crestaproject-cart-recovery' ) ),
			'failed'              => array( 'error', __( 'The cart could not be changed: it may have closed meanwhile.', 'crestaproject-cart-recovery' ) ),
			/* translators: %d: number of carts */
			'bulk_exclude'        => array( 'success', sprintf( _n( '%d cart excluded.', '%d carts excluded.', $count, 'crestaproject-cart-recovery' ), $count ) ),
			/* translators: %d: number of carts */
			'bulk_delete'         => array( 'success', sprintf( _n( '%d cart deleted.', '%d carts deleted.', $count, 'crestaproject-cart-recovery' ), $count ) ),
		);
		if ( isset( $messages[ $message ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $messages[ $message ][0] ),
				esc_html( $messages[ $message ][1] )
			);
		}
	}

	/**
	 * Open a panel of an editor: title and explanation on the left, fields on the right (one above
	 * the other on narrow screens). Close it with panel_close().
	 *
	 * @since 1.0.0
	 * @param string $title Title, plain text.
	 * @param string $intro Explanation, plain text. Optional.
	 * @param bool   $wide  Title above the content instead of beside it, for a table.
	 * @return void
	 */
	public static function panel_open( $title, $intro = '', $wide = false ) {
		echo '<section class="cresta-cr-panel cresta-cr-panel--form' . ( $wide ? ' cresta-cr-panel--wide' : '' ) . '"><div class="cresta-cr-panel__head"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $intro ) {
			echo '<p class="cresta-cr-panel__intro">' . esc_html( $intro ) . '</p>';
		}
		echo '</div><div class="cresta-cr-panel__body">';
	}

	/**
	 * Close a panel opened with panel_open().
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function panel_close() {
		echo '</div></section>';
	}

	/**
	 * Print an admin notice.
	 *
	 * @since 1.0.0
	 * @param string $type success, info, warning or error.
	 * @param string $text Plain text.
	 * @return void
	 */
	public static function notice( $type, $text ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}

	/**
	 * An icon of the screen, as inline SVG drawn in the colour of the text.
	 *
	 * @since 1.0.0
	 * @param string $name Icon: cart, mail, clock, check, ticket, shield, gear. Unknown names give the cart.
	 * @return string SVG.
	 */
	public static function icon( $name ) {
		$paths = array(
			'cart'   => '<circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6.2"/>',
			'mail'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5L12 13l8.5-6.5"/>',
			'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
			'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8.5 12l2.5 2.5 4.5-4.5"/>',
			'ticket' => '<path d="M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4z"/><path d="M14 7v2M14 11v2M14 15v2"/>',
			'shield' => '<path d="M12 3l8 3v6c0 4.5-3.4 8.2-8 9-4.6-.8-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
			'gear'   => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9L7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1L7 17M17 7l2.1-2.1"/>',
			'crown'  => '<path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5L3 8z"/>',
		);
		$path  = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['cart'];
		return '<svg class="cresta-cr-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}

	/**
	 * The mark of Cart Recovery (brand/logo-mark.svg): a cart inside a return arrow, with the sparkle of the
	 * Cresta plugins. Fills only, in the colour of the text, like the marks of Cresta Checkout and Smart Sell.
	 *
	 * @since  1.0.0
	 * @param int $size Width and height in pixels.
	 * @return string SVG.
	 */
	public static function mark( $size = 20 ) {
		return '<svg class="cresta-cr-svg cresta-cr-mark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="' . (int) $size . '" height="' . (int) $size . '" fill="currentColor" aria-hidden="true" focusable="false">'
			. '<path fill-rule="evenodd" d="M17.67 22.09L23.02 22.09L24.39 26.42L48.56 26.42L45.14 38.73L27.58 38.73L20.4 25.28L17.67 25.28ZM26.97 30.07L43.76 30.07L42.36 35.08L29.77 35.08Z"/>'
			. '<circle cx="29.86" cy="43.98" r="2.96"/><circle cx="42.86" cy="43.98" r="2.96"/>'
			. '<path d="M42.98 8.33A27 27 0 1 0 58.2 26.47L62.66 25.36L52.52 19.16L50.71 28.34L53.83 27.56A22.5 22.5 0 1 1 41.15 12.45A2.25 2.25 0 0 0 42.98 8.33Z"/>'
			. '<path d="M49.63 9.22Q50.22 12.83 53.83 13.42Q50.22 14.01 49.63 17.62Q49.04 14.01 45.43 13.42Q49.04 12.83 49.63 9.22Z"/>'
			. '</svg>';
	}

	/**
	 * Allowed tags of the icons, for wp_kses().
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function icon_kses() {
		$shape = array(
			'fill-rule' => true,
			'd'         => true,
			'cx'        => true,
			'cy'        => true,
			'r'         => true,
			'x'         => true,
			'y'         => true,
			'width'     => true,
			'height'    => true,
			'rx'        => true,
		);
		return array(
			'svg'    => array(
				'class'           => true,
				'xmlns'           => true,
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => $shape,
			'circle' => $shape,
			'rect'   => $shape,
		);
	}
}
