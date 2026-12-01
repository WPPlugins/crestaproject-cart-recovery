<?php
/**
 * Plugin Name: CrestaProject Cart Recovery
 * Plugin URI: https://crestaproject.com/downloads/crestaproject-cart-recovery/
 * Description: Recover abandoned WooCommerce carts with reminder emails, a one-click restore link and optional coupons, with honest numbers and privacy built in.
 * Version: 1.0.1
 * Author: CrestaProject - Rizzo Andrea
 * Author URI: https://crestaproject.com
 * Domain Path: /languages
 * Text Domain: crestaproject-cart-recovery
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 * License: GPL2
 *
 * @package CrestaProject Cart Recovery
 */

/* Exit if accessed directly */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Another copy is already running, for instance a second folder of the plugin: this one waits. */
if ( defined( 'CRESTA_CR_FILE' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				/* translators: %s: folder and file of the copy already active */
				echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'CrestaProject Cart Recovery is waiting: another copy is already active (%s). Deactivate it, your carts and settings stay.', 'crestaproject-cart-recovery' ), plugin_basename( CRESTA_CR_FILE ) ) ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'CRESTA_CR_VERSION', '1.0.1' );
define( 'CRESTA_CR_FILE', __FILE__ );
define( 'CRESTA_CR_PATH', plugin_dir_path( __FILE__ ) );
define( 'CRESTA_CR_URL', plugin_dir_url( __FILE__ ) );
define( 'CRESTA_CR_BASENAME', plugin_basename( __FILE__ ) );
define( 'CRESTA_CR_PREMIUM_URL', 'https://crestaproject.com/downloads/crestaproject-cart-recovery/' );

/* The "Cresta" menu shared by the CrestaProject plugins: the newest copy among them runs. */
require_once CRESTA_CR_PATH . 'cresta-hub/cresta-hub.php';

/* Needed on activation, when the main class has not booted yet. */
require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-text.php';
require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-settings.php';
require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-install.php';

register_activation_hook( __FILE__, array( 'Cresta_CR_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Cresta_CR_Install', 'deactivate' ) );

/**
 * Returns the main instance of Cresta_Cart_Recovery to prevent the need to use globals.
 *
 * @since  1.0.0
 * @return Cresta_Cart_Recovery
 */
function Cresta_Cart_Recovery() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	return Cresta_Cart_Recovery::instance();
}

add_action( 'plugins_loaded', 'Cresta_Cart_Recovery', 5 );

/* Declare compatibility with the WooCommerce features this plugin was built for. */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CRESTA_CR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CRESTA_CR_FILE, true );
		}
	}
);

/**
 * Main class: loads the classes and hooks once WooCommerce is known to be active.
 */
final class Cresta_Cart_Recovery {

	/**
	 * The single instance of Cresta_Cart_Recovery.
	 *
	 * @var Cresta_Cart_Recovery|null
	 */
	private static $_instance = null; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore

	/**
	 * Settings of the store, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Settings|null
	 */
	private $settings = null;

	/**
	 * Storage of the carts, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Carts|null
	 */
	private $carts = null;

	/**
	 * Storage of the events, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Events|null
	 */
	private $events = null;

	/**
	 * Capture of the carts, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Capture|null
	 */
	private $capture = null;

	/**
	 * Suppression list, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Suppressions|null
	 */
	private $suppressions = null;

	/**
	 * Storage of the flows, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Flows|null
	 */
	private $flows = null;

	/**
	 * Scheduled work, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Jobs|null
	 */
	private $jobs = null;

	/**
	 * Orders and their carts, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Orders|null
	 */
	private $orders = null;

	/**
	 * Variables and links of the messages, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Messages|null
	 */
	private $messages = null;

	/**
	 * The email channel, null until WooCommerce is confirmed active.
	 *
	 * @var Cresta_CR_Channel_Email|null
	 */
	private $email = null;

	/**
	 * Use Cresta_Cart_Recovery() or Cresta_Cart_Recovery::instance().
	 */
	private function __construct() {}

	/**
	 * Main Cresta_Cart_Recovery instance.
	 *
	 * The instance is stored before boot() runs, so code hooked to cresta_cr_loaded
	 * (the Pro add-on) can call Cresta_Cart_Recovery() without building a second one.
	 *
	 * @since  1.0.0
	 * @return Cresta_Cart_Recovery
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
			self::$_instance->boot();
		}
		return self::$_instance;
	}

	/**
	 * Load the classes and hooks, once WooCommerce is known to be active.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	private function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		// Translations: WordPress loads them on its own (the language packs of WordPress.org, or the languages
		// folder of the plugin), as for Cresta Smart Sell and Cresta Checkout.
		$this->includes();

		/* The activation hook does not run on updates: bring the tables up to date here. */
		Cresta_CR_Install::maybe_upgrade();

		/**
		 * Fires once the free classes are loaded, before the free plugin builds its objects:
		 * add-ons (the Pro) start here, so their channels and flow types are in place when it does.
		 *
		 * @since 1.0.0
		 * @param Cresta_Cart_Recovery $plugin Main instance.
		 */
		do_action( 'cresta_cr_init', $this );

		$this->settings     = new Cresta_CR_Settings();
		$this->events       = new Cresta_CR_Events();
		$this->carts        = new Cresta_CR_Carts( $this->events );
		$this->flows        = new Cresta_CR_Flows( $this->carts );
		$secret             = (string) get_option( Cresta_CR_Install::SECRET_OPTION, '' );
		$suppressions       = new Cresta_CR_Suppressions( $secret );
		$this->suppressions = $suppressions;
		$this->capture      = new Cresta_CR_Capture( $this->settings, $this->carts, $this->events, $suppressions, $secret );
		new Cresta_CR_Cart_Watcher( $this->capture, $this->carts );
		new Cresta_CR_Blocks( $this->capture );
		new Cresta_CR_Multilingual( $this->settings, $this->flows );
		$this->orders = new Cresta_CR_Orders( $this->settings, $this->carts, $this->events );
		$this->jobs   = new Cresta_CR_Jobs( $this->settings, $this->carts, $this->events, $this->flows, $suppressions, new Cresta_CR_Rules( $this->settings ), $this->orders );

		$this->messages = new Cresta_CR_Messages( $this->settings, $this->carts, $secret );
		$this->email    = new Cresta_CR_Channel_Email( $this->settings, $this->messages );
		new Cresta_CR_Email_Links( $this->settings, $this->carts, $this->events, $suppressions, $secret );
		new Cresta_CR_Coupons( $this->carts, $this->events );
		new Cresta_CR_Recovery( $this->settings, $this->carts, $this->events, $secret );
		new Cresta_CR_Privacy( $this->settings, $this->carts, $this->events, $suppressions );
		new Cresta_CR_Log( $this->settings );
		add_filter( 'cresta_cr_channels', array( $this, 'add_email_channel' ), 5 );

		if ( is_admin() ) {
			new Cresta_CR_Admin( $this );
		}

		/**
		 * Fires once every object of the free plugin is built (the Pro started earlier, on cresta_cr_init).
		 *
		 * @since 1.0.0
		 * @param Cresta_Cart_Recovery $plugin Main instance.
		 */
		do_action( 'cresta_cr_loaded', $this );
	}

	/**
	 * Load all the classes of the plugin. Text, settings and installer are already loaded by the main file.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	private function includes() {
		/* Plain PHP: the rules of flows, calendar, states, outcomes, messages and tokens. */
		foreach ( array( 'flow', 'schedule', 'lifecycle', 'outcome', 'template', 'token', 'return-rate', 'snapshot' ) as $class ) {
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-' . $class . '.php';
		}
		/* WordPress: storage, capture, Checkout block, scheduled work. */
		require_once CRESTA_CR_PATH . 'inc/interface-cresta-cr-channel.php';
		foreach ( array( 'environment', 'events', 'carts', 'flows', 'suppressions', 'rules', 'orders', 'capture', 'cart-watcher', 'blocks', 'jobs', 'email-texts', 'messages', 'channel-email', 'email-links', 'coupons', 'recovery', 'labels', 'privacy', 'log', 'multilingual' ) as $class ) {
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-' . $class . '.php';
		}
		if ( is_admin() ) {
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin.php';
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin-sequence.php';
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin-settings.php';
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin-setup.php';
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin-pro.php';
			require_once CRESTA_CR_PATH . 'inc/class-cresta-cr-admin-dashboard.php';
		}
	}

	/**
	 * Settings of the store.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Settings|null Null when WooCommerce is not active.
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Storage of the carts.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Carts|null Null when WooCommerce is not active.
	 */
	public function carts() {
		return $this->carts;
	}

	/**
	 * Storage of the events.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Events|null Null when WooCommerce is not active.
	 */
	public function events() {
		return $this->events;
	}

	/**
	 * Capture of the carts.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Capture|null Null when WooCommerce is not active.
	 */
	public function capture() {
		return $this->capture;
	}

	/**
	 * Suppression list: emails that unsubscribed.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Suppressions|null Null when WooCommerce is not active.
	 */
	public function suppressions() {
		return $this->suppressions;
	}

	/**
	 * Storage of the flows.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Flows|null Null when WooCommerce is not active.
	 */
	public function flows() {
		return $this->flows;
	}

	/**
	 * Scheduled work.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Jobs|null Null when WooCommerce is not active.
	 */
	public function jobs() {
		return $this->jobs;
	}

	/**
	 * Orders and their carts.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Orders|null Null when WooCommerce is not active.
	 */
	public function orders() {
		return $this->orders;
	}

	/**
	 * Variables and links of the messages.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Messages|null Null when WooCommerce is not active.
	 */
	public function messages() {
		return $this->messages;
	}

	/**
	 * The email channel.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Channel_Email|null Null when WooCommerce is not active.
	 */
	public function email() {
		return $this->email;
	}

	/**
	 * Add the email channel to the channels of the messages.
	 *
	 * @since  1.0.0
	 * @param array $channels Channels.
	 * @return array
	 */
	public function add_email_channel( $channels ) {
		$channels   = is_array( $channels ) ? $channels : array();
		$channels[] = $this->email;
		return $channels;
	}

	/**
	 * Admin notice if WooCommerce is not active.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'CrestaProject Cart Recovery needs WooCommerce to be installed and active.', 'crestaproject-cart-recovery' ) . '</p></div>';
	}

	/**
	 * Cloning is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __clone() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'crestaproject-cart-recovery' ), '1.0.0' );
	}

	/**
	 * Unserializing instances of this class is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'crestaproject-cart-recovery' ), '1.0.0' );
	}
}
