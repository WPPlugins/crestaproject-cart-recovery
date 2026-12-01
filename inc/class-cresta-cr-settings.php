<?php
/**
 * Settings of the store: defaults, cleaning of what is saved, reading.
 *
 * The defaults() and sanitize() methods are plain PHP, tested without WordPress; only all(), get() and
 * update() read and write the option. Every value read goes through sanitize(), so a missing,
 * old or hand-edited option always gives a complete and valid set.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings of the store.
 */
final class Cresta_CR_Settings {

	/**
	 * Option holding the settings.
	 */
	const OPTION = 'cresta_cr_settings';

	/**
	 * Whole numbers: minimum, maximum and default.
	 *
	 * Minutes: abandon_after (no activity before a cart counts as abandoned), unpaid_after (an
	 * order still waiting for payment counts as unpaid). Days: link_days (validity of the restore
	 * link, from the last message), lost_after_days (a cart with no order after the last message
	 * counts as lost), retention_days (closed carts lose their personal data).
	 */
	const NUMBERS = array(
		'abandon_after'   => array( 15, 1440, 30 ),
		'unpaid_after'    => array( 15, 10080, 60 ),
		'link_days'       => array( 1, 365, 30 ),
		'lost_after_days' => array( 1, 90, 7 ),
		'retention_days'  => array( 1, 3650, 90 ),
	);

	/**
	 * Yes/no settings and their default.
	 *
	 * The plugin captures nothing until the guided setup turns it on (enabled, setup_done).
	 * open_tracking: tracking pixel, off as opens are only indicative. delete_data: removing the
	 * plugin from WordPress also deletes its tables and settings; off, as in Cresta Smart Sell, so
	 * deleting the free plugin to reinstall it does not wipe the carts and the flows of the Pro.
	 */
	const FLAGS = array(
		'enabled'       => false,
		'setup_done'    => false,
		'open_tracking' => false,
		'log'           => false,
		'delete_data'   => false,
	);

	/**
	 * Choices among fixed values: allowed values, the first is the default.
	 */
	const CHOICES = array(
		'landing'      => array( 'checkout', 'cart' ),
		'privacy_mode' => array( 'notice', 'optin' ),
	);

	/**
	 * Longest free texts, in characters.
	 */
	const TEXT_LENGTH   = 500;
	const SENDER_LENGTH = 100;

	/**
	 * Settings read in this request.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Default settings.
	 *
	 * Empty texts and sender mean "the default": the translated text of the plugin, the sender of
	 * the WooCommerce emails.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public static function defaults() {
		$settings = array();
		foreach ( self::FLAGS as $key => $default ) {
			$settings[ $key ] = $default;
		}
		foreach ( self::NUMBERS as $key => $limits ) {
			$settings[ $key ] = $limits[2];
		}
		foreach ( self::CHOICES as $key => $values ) {
			$settings[ $key ] = $values[0];
		}
		return array_merge(
			$settings,
			array(
				'excluded_roles'      => array( 'administrator', 'shop_manager' ),
				'excluded_emails'     => array(),
				'min_cart_total'      => 0.0,
				'excluded_products'   => array(),
				'excluded_categories' => array(),
				'notice_text'         => '',
				'optin_text'          => '',
				'sender_name'         => '',
				'sender_email'        => '',
			)
		);
	}

	/**
	 * Clean settings: every key of defaults(), each one valid. Unknown keys are dropped, missing
	 * or invalid ones take the default, numbers are kept within their limits.
	 *
	 * @since  1.0.0
	 * @param mixed $input Settings to clean, usually the stored option or a sent form.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();

		foreach ( self::FLAGS as $key => $default ) {
			$clean[ $key ] = array_key_exists( $key, $input ) ? self::to_bool( $input[ $key ], $default ) : $default;
		}

		foreach ( self::NUMBERS as $key => $limits ) {
			$value         = isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ? (int) round( (float) $input[ $key ] ) : $limits[2];
			$clean[ $key ] = max( $limits[0], min( $limits[1], $value ) );
		}

		foreach ( self::CHOICES as $key => $values ) {
			$value         = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? strtolower( trim( $input[ $key ] ) ) : '';
			$clean[ $key ] = in_array( $value, $values, true ) ? $value : $values[0];
		}

		$clean['excluded_roles']      = array_key_exists( 'excluded_roles', $input ) ? self::slugs( $input['excluded_roles'] ) : $defaults['excluded_roles'];
		$clean['excluded_emails']     = self::email_rules( isset( $input['excluded_emails'] ) ? $input['excluded_emails'] : array() );
		$clean['min_cart_total']      = isset( $input['min_cart_total'] ) && is_numeric( $input['min_cart_total'] ) ? max( 0.0, round( (float) $input['min_cart_total'], 4 ) ) : 0.0;
		$clean['excluded_products']   = self::ids( isset( $input['excluded_products'] ) ? $input['excluded_products'] : array() );
		$clean['excluded_categories'] = self::ids( isset( $input['excluded_categories'] ) ? $input['excluded_categories'] : array() );
		$clean['notice_text']         = self::text( isset( $input['notice_text'] ) ? $input['notice_text'] : '', self::TEXT_LENGTH );
		$clean['optin_text']          = self::text( isset( $input['optin_text'] ) ? $input['optin_text'] : '', self::TEXT_LENGTH );
		$clean['sender_name']         = self::text( isset( $input['sender_name'] ) ? $input['sender_name'] : '', self::SENDER_LENGTH );
		$clean['sender_email']        = self::email( isset( $input['sender_email'] ) ? $input['sender_email'] : '' );

		return $clean;
	}

	/**
	 * Whether an email matches the excluded emails: the same address, or an "@domain" rule with
	 * exactly that domain (subdomains need their own rule).
	 *
	 * @since  1.0.0
	 * @param string   $email Email.
	 * @param string[] $rules Excluded emails, clean (see sanitize()).
	 * @return bool
	 */
	public static function is_email_excluded( $email, array $rules ) {
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';
		$at    = strrpos( $email, '@' );
		if ( '' === $email || false === $at ) {
			return false;
		}
		$domain = substr( $email, $at );
		foreach ( $rules as $rule ) {
			if ( $rule === $email || $rule === $domain ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every setting, read once per request.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public function all() {
		if ( null === $this->cache ) {
			$this->cache = self::sanitize( get_option( self::OPTION, array() ) );
		}
		return $this->cache;
	}

	/**
	 * One setting.
	 *
	 * @since  1.0.0
	 * @param string $key Setting, a key of defaults().
	 * @return mixed Null for an unknown key.
	 */
	public function get( $key ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Change some settings and save them all, cleaned.
	 *
	 * @since  1.0.0
	 * @param array $changes Settings to change.
	 * @return array The saved settings.
	 */
	public function update( array $changes ) {
		$this->cache = self::sanitize( array_merge( $this->all(), $changes ) );
		update_option( self::OPTION, $this->cache, true );
		return $this->cache;
	}

	/**
	 * A yes/no value: booleans, 1/0, "yes"/"no", "on"/"off", "true"/"false".
	 *
	 * @param mixed $value    Value.
	 * @param bool  $fallback Value when it is none of those.
	 * @return bool
	 */
	private static function to_bool( $value, $fallback ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && 'yes' === strtolower( trim( $value ) ) ) {
			return true;
		}
		if ( is_string( $value ) && 'no' === strtolower( trim( $value ) ) ) {
			return false;
		}
		$bool = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		return null === $bool ? $fallback : $bool;
	}

	/**
	 * A list given as an array or as text, one item per line or separated by commas.
	 *
	 * @param mixed $value List.
	 * @return string[] Trimmed, non-empty items.
	 */
	private static function to_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,;]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$items = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$items[] = trim( (string) $item );
			}
		}
		return $items;
	}

	/**
	 * Role slugs: lowercase letters, digits, "_" and "-".
	 *
	 * @param mixed $value Roles.
	 * @return string[]
	 */
	private static function slugs( $value ) {
		$slugs = array();
		foreach ( self::to_list( $value ) as $item ) {
			$slug = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $item ) );
			if ( '' !== $slug ) {
				$slugs[] = $slug;
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Excluded emails: full addresses, or whole domains written as "@example.com" or "example.com".
	 *
	 * @since  1.0.0
	 * @param mixed $value Rules.
	 * @return string[] Lowercase addresses and "@domain" rules.
	 */
	public static function email_rules( $value ) {
		$rules = array();
		foreach ( self::to_list( $value ) as $item ) {
			$item = strtolower( $item );
			if ( false !== filter_var( $item, FILTER_VALIDATE_EMAIL ) ) {
				$rules[] = $item;
				continue;
			}
			$domain = ltrim( $item, '@' );
			if ( preg_match( '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain ) ) {
				$rules[] = '@' . $domain;
			}
		}
		return array_values( array_unique( $rules ) );
	}

	/**
	 * Positive whole numbers, without repeats.
	 *
	 * @param mixed $value Ids.
	 * @return int[]
	 */
	private static function ids( $value ) {
		$ids = array();
		foreach ( self::to_list( $value ) as $item ) {
			if ( ctype_digit( $item ) && (int) $item > 0 ) {
				$ids[] = (int) $item;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Plain text on one line: no tags, spaces collapsed, cut to a length.
	 *
	 * @param mixed $value  Text.
	 * @param int   $length Longest length, in characters.
	 * @return string
	 */
	private static function text( $value, $length ) {
		return Cresta_CR_Text::plain( $value, $length );
	}

	/**
	 * An email address, or "" when it is not one.
	 *
	 * @param mixed $value Address.
	 * @return string
	 */
	private static function email( $value ) {
		$email = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}
}
