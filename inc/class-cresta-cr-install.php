<?php
/**
 * Creates and updates the database tables, and the options the plugin needs from the start.
 *
 * Loaded by the main file before anything else, because the activation hook runs
 * in a request where the main class has not booted.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and updates the database tables.
 */
final class Cresta_CR_Install {

	/**
	 * Version of the table schema. Raise it whenever a CREATE TABLE below changes.
	 *
	 * 1: carts, events, suppressions, flows. 2: next_at of the carts, when the job looks at them again.
	 * 3: token_salt instead of token_hash: the restore link is a signature, the same in every email (see Cresta_CR_Token).
	 */
	const DB_VERSION = '4';

	/**
	 * Transient set once the recurring jobs are known to be scheduled (see Cresta_CR_Jobs).
	 */
	const JOBS_CHECKED = 'cresta_cr_jobs_checked';

	/**
	 * Transient set on the first activation: the next admin page opens the guided setup.
	 */
	const SETUP_REDIRECT = 'cresta_cr_setup_redirect';

	/**
	 * Option holding the schema version installed on this site.
	 */
	const DB_VERSION_OPTION = 'cresta_cr_db_version';

	/**
	 * Option holding the secret key of the plugin: it signs the unsubscribe links and hashes the
	 * suppressed emails. A key of its own, not the WordPress salts, which some security plugins
	 * change: the suppression list would stop matching.
	 */
	const SECRET_OPTION = 'cresta_cr_secret';

	/**
	 * Tables of the plugin, without the site prefix.
	 */
	const TABLES = array( 'cresta_cr_carts', 'cresta_cr_events', 'cresta_cr_suppressions', 'cresta_cr_flows' );

	/**
	 * Name of a table, with the site prefix.
	 *
	 * @since  1.0.0
	 * @param string $name carts, events, suppressions or flows.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'cresta_cr_' . $name;
	}

	/**
	 * Activation hook.
	 *
	 * On a network activation only the current site is installed here: every other site
	 * creates its tables the first time the plugin loads there, through maybe_upgrade().
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function activate() {
		self::install();
		delete_transient( self::JOBS_CHECKED );
		// The guided setup opens on the next admin page, unless it was done before (a reactivation).
		$settings = get_option( Cresta_CR_Settings::OPTION );
		if ( ! is_array( $settings ) || empty( $settings['setup_done'] ) ) {
			set_transient( self::SETUP_REDIRECT, 1, 60 );
		}
	}

	/**
	 * Deactivation hook: the recurring jobs go, so Action Scheduler does not run them without the
	 * plugin. Nothing is lost: each cart keeps in next_at when it is due, and the jobs come back
	 * with the plugin.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'cresta-cr' );
		}
		delete_transient( self::JOBS_CHECKED );
	}

	/**
	 * Install or update the tables when the stored schema version is not the current one.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Create or update the tables with dbDelta, and add the options the plugin needs.
	 *
	 * The dbDelta function is picky: one column per line, two spaces after PRIMARY KEY, KEY instead of INDEX.
	 * Dates are stored in UTC. Emails are at most 190 characters, so their index fits utf8mb4 on old MySQL.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	private static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate      = $wpdb->get_charset_collate();
		$carts        = self::table( 'carts' );
		$events       = self::table( 'events' );
		$suppressions = self::table( 'suppressions' );
		$flows        = self::table( 'flows' );

		/*
		 * carts: one row per tracked cart. status and close_reason: see the lifecycle in the spec.
		 * customer and contents are JSON; contents_hash avoids writing an unchanged cart. token_salt goes into
		 * the signature of the restore link: a new salt makes the old links invalid. flow_id: the flow the cart follows.
		 * next_at: when the job looks at the cart again
		 * (next message, retry, or the moment it counts as lost). order_total: what the paid order cost, for the
		 * recovered revenue (schema 4).
		 */
		dbDelta(
			"CREATE TABLE {$carts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  status varchar(20) NOT NULL DEFAULT 'active',
  close_reason varchar(20) NOT NULL DEFAULT '',
  session_key varchar(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  customer longtext DEFAULT NULL,
  contents longtext DEFAULT NULL,
  contents_hash char(32) NOT NULL DEFAULT '',
  subtotal decimal(19,4) NOT NULL DEFAULT 0,
  total decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT '',
  locale varchar(20) NOT NULL DEFAULT '',
  consent varchar(10) NOT NULL DEFAULT '',
  consent_at datetime DEFAULT NULL,
  token_salt char(32) NOT NULL DEFAULT '',
  token_expires_at datetime DEFAULT NULL,
  coupon_code varchar(50) NOT NULL DEFAULT '',
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_total decimal(19,4) DEFAULT NULL,
  flow_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  abandoned_at datetime DEFAULT NULL,
  closed_at datetime DEFAULT NULL,
  next_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status_updated (status,updated_at),
  KEY status_next (status,next_at),
  KEY email (email),
  KEY session_key (session_key),
  KEY user_id (user_id),
  KEY order_id (order_id)
) {$collate};

CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  cart_id bigint(20) unsigned NOT NULL,
  type varchar(30) NOT NULL,
  step_id varchar(40) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT '',
  data longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY cart_id (cart_id),
  KEY type_created (type,created_at)
) {$collate};

CREATE TABLE {$suppressions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email_hash char(64) NOT NULL,
  channel varchar(20) NOT NULL DEFAULT '',
  reason varchar(20) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email_channel (email_hash,channel)
) {$collate};

CREATE TABLE {$flows} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'cart',
  status varchar(20) NOT NULL DEFAULT 'active',
  priority int(11) NOT NULL DEFAULT 10,
  steps longtext NOT NULL,
  coupon longtext DEFAULT NULL,
  extras longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY type_status (type,status,priority)
) {$collate};"
		);

		// Settings stay off until the guided setup: stored now so they load with the other autoloaded options.
		add_option( Cresta_CR_Settings::OPTION, Cresta_CR_Settings::defaults(), '', true );
		add_option( self::SECRET_OPTION, bin2hex( random_bytes( 32 ) ), '', false );

		// Store the version only once every table is there, so a failed attempt is retried on the next load.
		foreach ( array( $carts, $events, $suppressions, $flows ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return;
			}
		}
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}
}
