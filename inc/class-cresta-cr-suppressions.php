<?php
/**
 * The suppression list: emails that must never be saved or written to again.
 *
 * Emails are kept only as a keyed hash (see Cresta_CR_Token::email_hash()): the list works without
 * keeping the addresses. A row with channel "" covers every channel.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The suppression list.
 */
final class Cresta_CR_Suppressions {

	/**
	 * Secret key of the plugin.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param string $secret Secret key of the plugin.
	 */
	public function __construct( $secret ) {
		$this->secret = (string) $secret;
	}

	/**
	 * Whether an email is on the list.
	 *
	 * @since  1.0.0
	 * @param string $email   Email.
	 * @param string $channel Channel to check; rows for every channel always count.
	 * @return bool
	 */
	public function contains( $email, $channel = '' ) {
		global $wpdb;
		if ( '' === Cresta_CR_Token::normalize_email( $email ) ) {
			return false;
		}
		$hash = Cresta_CR_Token::email_hash( $email, $this->secret );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email_hash = %s AND channel IN (%s, %s) LIMIT 1', Cresta_CR_Install::table( 'suppressions' ), $hash, '', (string) $channel ) );
		return null !== $found;
	}

	/**
	 * The rows of an email: channel, reason, date. For the export of personal data.
	 *
	 * @since  1.0.0
	 * @param string $email Email.
	 * @return array[]
	 */
	public function rows( $email ) {
		global $wpdb;
		if ( '' === Cresta_CR_Token::normalize_email( $email ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT channel, reason, created_at FROM %i WHERE email_hash = %s ORDER BY id ASC', Cresta_CR_Install::table( 'suppressions' ), Cresta_CR_Token::email_hash( $email, $this->secret ) ), ARRAY_A );
	}

	/**
	 * Put an email on the list. Already there: nothing changes.
	 *
	 * @since  1.0.0
	 * @param string $email   Email.
	 * @param string $reason  unsubscribe, forget or admin.
	 * @param string $channel Channel, "" for every channel.
	 * @return void
	 */
	public function add( $email, $reason, $channel = '' ) {
		global $wpdb;
		if ( '' === Cresta_CR_Token::normalize_email( $email ) || $this->contains( $email, $channel ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Cresta_CR_Install::table( 'suppressions' ),
			array(
				'email_hash' => Cresta_CR_Token::email_hash( $email, $this->secret ),
				'channel'    => (string) $channel,
				'reason'     => (string) $reason,
				'created_at' => Cresta_CR_Carts::now(),
			)
		);
	}
}
