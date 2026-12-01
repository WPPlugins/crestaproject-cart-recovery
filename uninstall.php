<?php
/**
 * Removes the plugin data when it is deleted from WordPress.
 *
 * Scheduled jobs always go: without the plugin nobody would run them. Tables, settings and the
 * coupons the plugin created and nobody used go only if the store chose "Delete the data when the
 * plugin is deleted", as in Cresta Smart Sell: CrestaProject Cart Recovery Pro keeps its flows in the same
 * tables, and deleting the free plugin to reinstall it should not wipe them. Orders keep what they
 * say about a recovered cart: it is order history.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the data of the current site.
 *
 * @return void
 */
function cresta_cr_uninstall_site() {
	global $wpdb;

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'cresta-cr' );
	}

	$settings = get_option( 'cresta_cr_settings' );
	if ( ! is_array( $settings ) || ! isset( $settings['delete_data'] ) || true !== $settings['delete_data'] ) {
		return;
	}

	// Coupons created by the plugin and never used.
	$coupons = get_posts(
		array(
			'post_type'   => 'shop_coupon',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_key'    => '_cresta_cr_cart_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);
	foreach ( $coupons as $coupon_id ) {
		if ( 0 === (int) get_post_meta( $coupon_id, 'usage_count', true ) ) {
			wp_delete_post( $coupon_id, true );
		}
	}

	foreach ( array( 'carts', 'events', 'suppressions', 'flows' ) as $cresta_cr_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cresta_cr_' . $cresta_cr_table ) );
	}

	foreach ( array( 'cresta_cr_settings', 'cresta_cr_db_version', 'cresta_cr_secret' ) as $cresta_cr_option ) {
		delete_option( $cresta_cr_option );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $cresta_cr_site_id ) {
		switch_to_blog( $cresta_cr_site_id );
		cresta_cr_uninstall_site();
		restore_current_blog();
	}
} else {
	cresta_cr_uninstall_site();
}
