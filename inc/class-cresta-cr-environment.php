<?php
/**
 * Whether this site may send messages to customers.
 *
 * A staging, development or local copy of a store holds the carts and emails of its real customers: from
 * there nothing goes to them. WordPress says what the site is with wp_get_environment_type()
 * (WP_ENVIRONMENT_TYPE in wp-config.php, or set by the host): only "production" sends. Everything else
 * keeps working (carts saved, abandoned, followed): each message passes as skipped, at its time, so the
 * carts keep their path and a copy that later goes live does not send a pile of old reminders. Tests to
 * the address of the administrator still go out.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Environment of the site.
 */
final class Cresta_CR_Environment {

	/**
	 * Reason of a message skipped because the site does not send.
	 */
	const SKIPPED = 'environment';

	/**
	 * Type of the site: production, staging, development or local.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public static function type() {
		return function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'production';
	}

	/**
	 * Whether messages may go to customers.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public static function can_send() {
		$type = self::type();
		/**
		 * Filters whether reminders go to customers. True only on a production site: a staging copy of the
		 * store must not write to its real customers. A developer who wants the real path on a test site
		 * returns true here, knowing whom the emails reach.
		 *
		 * @since 1.0.0
		 * @param bool   $can_send Whether messages go out.
		 * @param string $type     Environment type of the site.
		 */
		return (bool) apply_filters( 'cresta_cr_can_send', 'production' === $type, $type );
	}
}
