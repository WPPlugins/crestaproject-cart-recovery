<?php
/**
 * Cresta Hub: the "Cresta" menu shared by the CrestaProject plugins.
 *
 * Every Cresta plugin ships this same folder and includes this file from its main file. Each copy
 * says its version here; the newest copy loads once, whatever plugin carries it, so plugins with
 * older copies keep working next to newer ones.
 *
 * A plugin then:
 * - puts its pages under the menu: add_submenu_page( 'cresta', … ) on admin_menu;
 * - lists itself on the page with the cresta_hub_plugins filter;
 * - gives the texts of the page in its own language with the cresta_hub_labels filter;
 * - as a PRO add-on, puts its license key in the Licenses tab with the cresta_hub_licenses filter.
 * See README.md of the package.
 *
 * Version: 1.2.2
 *
 * @package Cresta Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $GLOBALS['cresta_hub_copies'] ) || ! is_array( $GLOBALS['cresta_hub_copies'] ) ) {
	$GLOBALS['cresta_hub_copies'] = array();
}
$GLOBALS['cresta_hub_copies'][ __DIR__ ] = '1.2.2';

if ( ! function_exists( 'cresta_hub_load' ) ) {
	/**
	 * Load the newest copy of the hub, once.
	 *
	 * Kept the same in every version: the copy that defines it may be an old one.
	 *
	 * @return void
	 */
	function cresta_hub_load() {
		if ( class_exists( 'Cresta_Hub', false ) || empty( $GLOBALS['cresta_hub_copies'] ) ) {
			return;
		}
		$copies = $GLOBALS['cresta_hub_copies'];
		uasort( $copies, 'version_compare' );
		$dirs = array_keys( $copies );
		$dir  = end( $dirs );
		require_once $dir . '/class-cresta-hub.php';
		Cresta_Hub::instance( $dir );
	}

	// Before the plugins hook into admin_menu; at once when a plugin is loaded later (activation).
	if ( did_action( 'plugins_loaded' ) ) {
		cresta_hub_load();
	} else {
		add_action( 'plugins_loaded', 'cresta_hub_load', 0 );
	}
}
