<?php
/**
 * The "Cresta" menu and its page, with two tabs.
 *
 * - Plugins: a box for every Cresta plugin installed on the site. A Cresta plugin is one that
 *   carries this cresta-hub folder: nothing else is shown, so the page advertises nothing.
 *   Active plugins tell their name, icon, version, links and their PRO add-on with the
 *   cresta_hub_plugins filter; inactive ones get an "Activate" button. A PRO add-on installed
 *   shows as a badge next to the name of its plugin.
 * - Licenses: one place for the license keys of every PRO add-on. Each add-on prints its own
 *   field and buttons (cresta_hub_licenses filter) and keeps handling them; its form sends the
 *   user back to this tab.
 * - No text of its own to translate: the plugins give the texts in their language with the
 *   cresta_hub_labels filter, and the first translated one wins.
 *
 * @package Cresta Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Cresta" menu and its page.
 */
final class Cresta_Hub {

	/**
	 * Version of this copy.
	 */
	const VERSION = '1.2.2';

	/**
	 * Slug of the menu: plugins add their pages with add_submenu_page( Cresta_Hub::SLUG, … ).
	 */
	const SLUG = 'cresta';

	/**
	 * Tab of the license keys: admin.php?page=cresta&tab=licenses.
	 */
	const LICENSES_TAB = 'licenses';

	/**
	 * Capability to see and change the license keys.
	 */
	const LICENSE_CAPABILITY = 'manage_options';

	/**
	 * The instance.
	 *
	 * @var Cresta_Hub|null
	 */
	private static $instance = null;

	/**
	 * URL of the folder of the loaded copy.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Start the hub, once.
	 *
	 * @param string $dir Folder of the copy to use.
	 * @return Cresta_Hub
	 */
	public static function instance( $dir = '' ) {
		if ( null === self::$instance ) {
			self::$instance = new self( '' !== $dir ? $dir : __DIR__ );
		}
		return self::$instance;
	}

	/**
	 * Hook into the admin.
	 *
	 * @param string $dir Folder of the copy.
	 */
	private function __construct( $dir ) {
		$this->url = plugin_dir_url( $dir . '/cresta-hub.php' );

		// Before the plugins (10), so the menu is there when they add their pages.
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Who sees the menu: who manages the shop, or the administrators without WooCommerce.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed to see the Cresta menu and its page.
		 *
		 * @param string $capability Capability.
		 */
		return (string) apply_filters( 'cresta_hub_capability', class_exists( 'WooCommerce', false ) ? 'manage_woocommerce' : 'manage_options' );
	}

	/**
	 * URL of the page.
	 *
	 * @param array $args More query arguments, for instance array( 'tab' => 'licenses' ).
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * The menu, with the page as its first item.
	 *
	 * @return void
	 */
	public function menu() {
		$labels     = self::labels();
		$this->hook = (string) add_menu_page(
			$labels['title'],
			'Cresta',
			self::capability(),
			self::SLUG,
			array( $this, 'page' ),
			'data:image/svg+xml;base64,' . base64_encode( self::mark( 'black' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress reads menu icons as data URIs.
			56
		);
		add_submenu_page( self::SLUG, $labels['title'], $labels['overview'], self::capability(), self::SLUG, array( $this, 'page' ) );
	}

	/**
	 * Style of the page.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( '' !== $this->hook && $hook === $this->hook ) {
			wp_enqueue_style( 'cresta-hub', $this->url . 'assets/hub.css', array(), self::VERSION );
		}
	}

	/**
	 * The CrestaProject logo: a square with "CP" cut out, in one colour (the menu paints it with
	 * the admin colour scheme; on a white page the letters look white).
	 *
	 * @param string $color Fill colour.
	 * @return string SVG.
	 */
	public static function mark( $color = 'currentColor' ) {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 80" width="20" height="20" aria-hidden="true" focusable="false">'
			. '<path fill="' . esc_attr( $color ) . '" fill-rule="evenodd" d="M2 0h76a2 2 0 0 1 2 2v76a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2Z'
			. 'M35.26 44.46A16.5 16.5 0 1 0 35.26 66.54L28.94 60.85A8 8 0 1 1 28.94 50.15Z'
			. 'M44 39H61A12 12 0 0 1 61 63H53V72H44Z'
			. 'M53 47H62A4 4 0 0 1 62 55H53Z"/>'
			. '</svg>';
	}

	/**
	 * Texts of the page, in English, translated by the plugins.
	 *
	 * @return array
	 */
	public static function labels() {
		$defaults = array(
			'title'            => 'Cresta plugins',
			'overview'         => 'Overview',
			'intro'            => 'The CrestaProject plugins installed on this site, with their pages, add-ons and licenses.',
			'tab_plugins'      => 'Plugins',
			'tab_licenses'     => 'Licenses',
			'licenses_intro'   => 'The license keys of your PRO plugins. A license enables automatic updates and support; every feature keeps working without it.',
			'no_licenses'      => 'No PRO plugin is active.',
			'inactive'         => 'Not active',
			'activate'         => 'Activate',
			'activate_pro'     => 'Activate PRO',
			/* The %s is the version number. */
			'version'          => 'Version %s',
			'pro'              => 'PRO',
			'pro_inactive'     => 'PRO installed, not active',
			'license_valid'    => 'License active',
			'license_inactive' => 'License not active',
			'license_expired'  => 'License expired',
			'license_disabled' => 'License disabled',
			'license_invalid'  => 'License not valid',
			'license_limit'    => 'No activations left',
			'license_nokey'    => 'No license key',
			'new_tab'          => '(opens in a new tab)',
			'none'             => 'No CrestaProject plugin is installed.',
			'inactive_details' => 'Activate it to see its pages here.',
		);

		/**
		 * Filters the texts of the page: each plugin adds one array of them, translated with its
		 * own text domain. For every text the first one that differs from English is used.
		 *
		 * @param array[] $sets Arrays of texts, key => text.
		 */
		$sets   = (array) apply_filters( 'cresta_hub_labels', array() );
		$labels = $defaults;
		foreach ( $defaults as $key => $english ) {
			foreach ( $sets as $set ) {
				if ( is_array( $set ) && isset( $set[ $key ] ) && is_string( $set[ $key ] ) && '' !== $set[ $key ] && $english !== $set[ $key ] ) {
					$labels[ $key ] = $set[ $key ];
					break;
				}
			}
		}
		return $labels;
	}

	/**
	 * The Cresta plugins of the site: the installed plugins that carry a cresta-hub folder, with
	 * what the active ones tell about themselves, by name.
	 *
	 * @return array[] file, name, description, version, icon, links, active, activate_url and pro
	 *                 (empty, or name, active and activate_url of the PRO add-on installed).
	 */
	public function plugins() {
		/**
		 * Filters what the active Cresta plugins show on the page.
		 *
		 * @param array $plugins Key => file (plugin basename), name, description, version, icon
		 *                       (inline SVG), links (label, url; the first is the main one) and
		 *                       addon (file and name of the PRO add-on).
		 */
		$registered = array();
		foreach ( (array) apply_filters( 'cresta_hub_plugins', array() ) as $plugin ) {
			if ( is_array( $plugin ) && ! empty( $plugin['file'] ) ) {
				$registered[ (string) $plugin['file'] ] = $plugin;
			}
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = get_plugins();

		$plugins = array();
		foreach ( $installed as $file => $header ) {
			if ( ! self::carries_hub( $file ) ) {
				continue;
			}
			$active = is_plugin_active( $file );
			$plugin = $active && isset( $registered[ $file ] ) ? $registered[ $file ] : array();
			$plugin = array(
				'file'         => $file,
				'name'         => ! empty( $plugin['name'] ) ? (string) $plugin['name'] : $header['Name'],
				'description'  => isset( $plugin['description'] ) ? (string) $plugin['description'] : wp_strip_all_tags( $header['Description'] ),
				'version'      => ! empty( $plugin['version'] ) ? (string) $plugin['version'] : $header['Version'],
				'icon'         => isset( $plugin['icon'] ) ? (string) $plugin['icon'] : '',
				'links'        => isset( $plugin['links'] ) && is_array( $plugin['links'] ) ? $plugin['links'] : array(),
				'active'       => $active,
				'activate_url' => $active ? '' : self::activate_url( $file ),
				'pro'          => array(),
			);

			// The PRO add-on, when installed: a badge next to the name.
			$addon = isset( $registered[ $file ]['addon']['file'] ) ? (string) $registered[ $file ]['addon']['file'] : '';
			if ( $active && '' !== $addon && isset( $installed[ $addon ] ) ) {
				$pro_active    = is_plugin_active( $addon );
				$plugin['pro'] = array(
					'file'         => $addon,
					'name'         => ! empty( $registered[ $file ]['addon']['name'] ) ? (string) $registered[ $file ]['addon']['name'] : $installed[ $addon ]['Name'],
					'active'       => $pro_active,
					'activate_url' => $pro_active ? '' : self::activate_url( $addon ),
				);
			}
			$plugins[ $file ] = $plugin;
		}

		uasort(
			$plugins,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $plugins;
	}

	/**
	 * The license keys of the active PRO add-ons.
	 *
	 * @return array[] Key => file (plugin basename of the PRO), name, status (see license_badge())
	 *                 and render (callable that prints the field, the buttons and the last result).
	 */
	public function licenses() {
		/**
		 * Filters the license keys shown in the Licenses tab. Each PRO add-on prints its own
		 * form, posting to its own handler, which sends the user back to self::url( array(
		 * 'tab' => 'licenses', 'license' => key, 'result' => code ) ).
		 *
		 * @param array $licenses Key => file, name, status and render.
		 */
		$licenses = array();
		foreach ( (array) apply_filters( 'cresta_hub_licenses', array() ) as $key => $license ) {
			if ( is_array( $license ) && ! empty( $license['name'] ) && isset( $license['render'] ) && is_callable( $license['render'] ) ) {
				$licenses[ sanitize_key( $key ) ] = array_merge(
					array(
						'file'   => '',
						'status' => '',
					),
					$license
				);
			}
		}
		uasort(
			$licenses,
			function ( $a, $b ) {
				return strcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);
		return $licenses;
	}

	/**
	 * How a license status looks: the colour of its pill and its text.
	 *
	 * The PRO add-ons pass the status their store gave (Easy Digital Downloads Software
	 * Licensing): "valid", "expired", "disabled", "revoked", "inactive", "site_inactive",
	 * "deactivated", "no_activations_left", "invalid", "missing"…, or "nokey" when no key is
	 * entered, or "" when the license is not checked at all.
	 *
	 * @param string $status License status.
	 * @param array  $labels Texts.
	 * @return array|null Kind (active, warning, error) and text; null for no pill.
	 */
	public static function license_badge( $status, array $labels ) {
		$status = (string) $status;
		if ( '' === $status ) {
			return null;
		}
		$map   = array(
			'valid'               => array( 'active', 'license_valid' ),
			'inactive'            => array( 'warning', 'license_inactive' ),
			'site_inactive'       => array( 'warning', 'license_inactive' ),
			'deactivated'         => array( 'warning', 'license_inactive' ),
			'nokey'               => array( 'warning', 'license_nokey' ),
			'expired'             => array( 'error', 'license_expired' ),
			'disabled'            => array( 'error', 'license_disabled' ),
			'revoked'             => array( 'error', 'license_disabled' ),
			'no_activations_left' => array( 'error', 'license_limit' ),
		);
		$badge = isset( $map[ $status ] ) ? $map[ $status ] : array( 'error', 'license_invalid' );
		return array( $badge[0], $labels[ $badge[1] ] );
	}

	/**
	 * Whether a plugin carries a copy of the hub: that makes it a Cresta plugin.
	 *
	 * @param string $file Plugin basename.
	 * @return bool
	 */
	private static function carries_hub( $file ) {
		$folder = dirname( $file );
		return '.' !== $folder && is_file( WP_PLUGIN_DIR . '/' . $folder . '/cresta-hub/cresta-hub.php' );
	}

	/**
	 * Link that activates a plugin, when the user may.
	 *
	 * @param string $file Plugin basename.
	 * @return string Empty when the user cannot activate it.
	 */
	private static function activate_url( $file ) {
		if ( ! current_user_can( 'activate_plugin', $file ) ) {
			return '';
		}
		return wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
	}

	/**
	 * Tags allowed in the icons of the plugins.
	 *
	 * @return array
	 */
	private static function svg_kses() {
		$shape = array_fill_keys( array( 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'width', 'height', 'points', 'fill', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform', 'opacity' ), true );
		return array(
			'svg'      => array_fill_keys( array( 'xmlns', 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'class', 'aria-hidden', 'focusable', 'role' ), true ),
			'g'        => $shape,
			'path'     => $shape,
			'circle'   => $shape,
			'ellipse'  => $shape,
			'rect'     => $shape,
			'line'     => $shape,
			'polyline' => $shape,
			'polygon'  => $shape,
		);
	}

	/**
	 * Print the page.
	 *
	 * @return void
	 */
	public function page() {
		$labels   = self::labels();
		$licenses = current_user_can( self::LICENSE_CAPABILITY ) ? $this->licenses() : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the tab.
		$tab = isset( $_GET['tab'] ) && self::LICENSES_TAB === $_GET['tab'] && current_user_can( self::LICENSE_CAPABILITY ) ? self::LICENSES_TAB : '';
		// Current tab: class and aria-current ("false" is the ARIA default, for the other tab).
		$current = array(
			'plugins'  => '' === $tab,
			'licenses' => self::LICENSES_TAB === $tab,
		);
		?>
		<div class="wrap cresta-hub">
			<div class="cresta-hub__header">
				<a class="cresta-hub__home" href="https://crestaproject.com" target="_blank" rel="noopener">
					<span class="cresta-hub__logo"><?php echo wp_kses( self::mark(), self::svg_kses() ); ?></span>
					<span class="cresta-hub__brand">CrestaProject</span>
					<span class="screen-reader-text"><?php echo esc_html( $labels['new_tab'] ); ?></span>
				</a>
				<nav class="cresta-hub__tabs" aria-label="<?php echo esc_attr( $labels['title'] ); ?>">
					<a href="<?php echo esc_url( self::url() ); ?>" class="<?php echo esc_attr( $current['plugins'] ? 'is-current' : '' ); ?>" aria-current="<?php echo esc_attr( $current['plugins'] ? 'page' : 'false' ); ?>"><?php echo esc_html( $labels['tab_plugins'] ); ?></a>
					<?php if ( current_user_can( self::LICENSE_CAPABILITY ) ) : ?>
						<a href="<?php echo esc_url( self::url( array( 'tab' => self::LICENSES_TAB ) ) ); ?>" class="<?php echo esc_attr( $current['licenses'] ? 'is-current' : '' ); ?>" aria-current="<?php echo esc_attr( $current['licenses'] ? 'page' : 'false' ); ?>">
							<?php echo esc_html( $labels['tab_licenses'] ); ?>
							<?php if ( $licenses ) : ?>
								<span class="cresta-hub__count"><?php echo esc_html( (string) count( $licenses ) ); ?></span>
							<?php endif; ?>
						</a>
					<?php endif; ?>
				</nav>
			</div>
			<h1 class="wp-heading-inline"><?php echo esc_html( self::LICENSES_TAB === $tab ? $labels['tab_licenses'] : $labels['title'] ); ?></h1>
			<hr class="wp-header-end">
			<?php
			if ( self::LICENSES_TAB === $tab ) {
				$this->licenses_tab( $licenses, $labels );
			} else {
				$this->plugins_tab( $labels );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The Plugins tab.
	 *
	 * @param array $labels Texts.
	 * @return void
	 */
	private function plugins_tab( array $labels ) {
		$plugins = $this->plugins();

		// License of each active PRO, by its file, for the pill of its plugin.
		$licenses = array();
		foreach ( $this->licenses() as $key => $license ) {
			if ( '' !== (string) $license['file'] ) {
				$licenses[ (string) $license['file'] ] = array_merge( $license, array( 'key' => $key ) );
			}
		}
		?>
		<p class="cresta-hub__intro"><?php echo esc_html( $labels['intro'] ); ?></p>
		<?php if ( ! $plugins ) : ?>
			<p><?php echo esc_html( $labels['none'] ); ?></p>
		<?php else : ?>
			<ul class="cresta-hub__grid">
				<?php foreach ( $plugins as $plugin ) : ?>
					<?php $this->card( $plugin, $labels, ! empty( $plugin['pro']['active'] ) && isset( $licenses[ $plugin['pro']['file'] ] ) ? $licenses[ $plugin['pro']['file'] ] : array() ); ?>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * The Licenses tab: one box per active PRO add-on, with its own form.
	 *
	 * @param array $licenses Licenses, see licenses().
	 * @param array $labels   Texts.
	 * @return void
	 */
	private function licenses_tab( array $licenses, array $labels ) {
		?>
		<p class="cresta-hub__intro"><?php echo esc_html( $labels['licenses_intro'] ); ?></p>
		<?php if ( ! $licenses ) : ?>
			<p><?php echo esc_html( $labels['no_licenses'] ); ?></p>
			<?php
			return;
		endif;
		?>
		<div class="cresta-hub__licenses">
			<?php foreach ( $licenses as $key => $license ) : ?>
				<section class="cresta-hub__license" id="cresta-license-<?php echo esc_attr( $key ); ?>">
					<div class="cresta-hub__license-head">
						<h2><?php echo esc_html( $license['name'] ); ?></h2>
						<?php $badge = self::license_badge( $license['status'], $labels ); ?>
						<?php if ( $badge ) : ?>
							<span class="cresta-hub__status cresta-hub__status--<?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="cresta-hub__license-body">
						<?php call_user_func( $license['render'] ); ?>
					</div>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Print the box of a plugin.
	 *
	 * @param array $plugin  Plugin, see plugins().
	 * @param array $labels  Texts.
	 * @param array $license License of its active PRO, see licenses(), with its key; empty for none.
	 * @return void
	 */
	private function card( array $plugin, array $labels, array $license = array() ) {
		$icon  = '' !== $plugin['icon'] ? $plugin['icon'] : self::mark();
		$links = array_values( array_filter( $plugin['links'], array( __CLASS__, 'is_link' ) ) );
		$pro   = $plugin['pro'];
		$badge = $license ? self::license_badge( $license['status'], $labels ) : null;
		?>
		<li class="<?php echo esc_attr( $plugin['active'] ? 'cresta-hub__card' : 'cresta-hub__card is-inactive' ); ?>">
			<div class="cresta-hub__top">
				<span class="cresta-hub__icon"><?php echo wp_kses( $icon, self::svg_kses() ); ?></span>
				<div class="cresta-hub__name">
					<h2>
						<?php echo esc_html( $plugin['name'] ); ?>
						<?php if ( $pro ) : ?>
							<span class="<?php echo esc_attr( $pro['active'] ? 'cresta-hub__pro' : 'cresta-hub__pro is-inactive' ); ?>" title="<?php echo esc_attr( $pro['active'] ? $pro['name'] : $labels['pro_inactive'] ); ?>"><?php echo esc_html( $labels['pro'] ); ?></span>
						<?php endif; ?>
					</h2>
					<div class="cresta-hub__meta">
						<?php if ( '' !== $plugin['version'] ) : ?>
							<span class="cresta-hub__version"><?php echo esc_html( sprintf( $labels['version'], $plugin['version'] ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! $plugin['active'] ) : ?>
							<span class="cresta-hub__status cresta-hub__status--inactive"><?php echo esc_html( $labels['inactive'] ); ?></span>
						<?php elseif ( $badge && current_user_can( self::LICENSE_CAPABILITY ) ) : ?>
							<a class="cresta-hub__status cresta-hub__status--<?php echo esc_attr( $badge[0] ); ?>" href="<?php echo esc_url( self::url( array( 'tab' => self::LICENSES_TAB ) ) . '#cresta-license-' . $license['key'] ); ?>"><?php echo esc_html( $badge[1] ); ?></a>
						<?php elseif ( $badge ) : ?>
							<span class="cresta-hub__status cresta-hub__status--<?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<?php if ( '' !== $plugin['description'] ) : ?>
				<p class="cresta-hub__description"><?php echo esc_html( $plugin['description'] ); ?></p>
			<?php endif; ?>

			<div class="cresta-hub__actions">
				<?php if ( ! $plugin['active'] ) : ?>
					<?php if ( '' !== $plugin['activate_url'] ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( $plugin['activate_url'] ); ?>"><?php echo esc_html( $labels['activate'] ); ?></a>
					<?php endif; ?>
					<span class="cresta-hub__hint"><?php echo esc_html( $labels['inactive_details'] ); ?></span>
				<?php else : ?>
					<?php foreach ( $links as $index => $link ) : ?>
						<a class="<?php echo esc_attr( 0 === $index ? 'button button-primary' : 'button' ); ?>" href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a>
					<?php endforeach; ?>
					<?php if ( $pro && ! $pro['active'] && '' !== $pro['activate_url'] ) : ?>
						<a class="button" href="<?php echo esc_url( $pro['activate_url'] ); ?>"><?php echo esc_html( $labels['activate_pro'] ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</li>
		<?php
	}

	/**
	 * Whether a link given by a plugin can be shown.
	 *
	 * @param mixed $link Link.
	 * @return bool
	 */
	private static function is_link( $link ) {
		return is_array( $link ) && ! empty( $link['label'] ) && ! empty( $link['url'] );
	}
}
