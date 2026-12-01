<?php
/**
 * Variables of the messages: {customer_first_name}, {cart_items}, {coupon_code}…
 *
 * Plain PHP, tested without WordPress. Replacements happen in one pass: a value that contains a
 * placeholder (a customer named "{coupon_code}") is printed as it is, never expanded. Placeholders
 * that are not variables stay as written, so braces in the store's own text survive.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Variables of the messages.
 */
final class Cresta_CR_Template {

	/**
	 * A placeholder: a name in braces, lowercase letters, digits and "_".
	 */
	const PATTERN = '/\{([a-z][a-z0-9_]*)\}/';

	/**
	 * Variables that only make sense in an email with the coupon.
	 */
	const COUPON_VARIABLES = array( 'coupon_code', 'coupon_amount', 'coupon_expiry' );

	/**
	 * Longest value of a variable in a one-line text, in characters.
	 */
	const PLAIN_LENGTH = 1000;

	/**
	 * The placeholders a text uses, once each, in order of appearance.
	 *
	 * @since  1.0.0
	 * @param string $text Text.
	 * @return string[] Names, without braces.
	 */
	public static function placeholders( $text ) {
		preg_match_all( self::PATTERN, (string) $text, $matches );
		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Whether a text uses a placeholder.
	 *
	 * @since  1.0.0
	 * @param string $text Text.
	 * @param string $name Name, without braces.
	 * @return bool
	 */
	public static function uses( $text, $name ) {
		return in_array( $name, self::placeholders( $text ), true );
	}

	/**
	 * Fill an HTML text (the body of an email).
	 *
	 * @since  1.0.0
	 * @param string $text      HTML written by the store.
	 * @param array  $vars      Name => plain text value, escaped here.
	 * @param array  $html_vars Name => HTML value built by the plugin (product table, button), printed as it is.
	 * @return string
	 */
	public static function html( $text, array $vars, array $html_vars = array() ) {
		return (string) preg_replace_callback(
			self::PATTERN,
			function ( $found ) use ( $vars, $html_vars ) {
				if ( array_key_exists( $found[1], $html_vars ) ) {
					return (string) $html_vars[ $found[1] ];
				}
				if ( array_key_exists( $found[1], $vars ) ) {
					return Cresta_CR_Text::escape( $vars[ $found[1] ] );
				}
				return $found[0];
			},
			(string) $text
		);
	}

	/**
	 * Fill a one-line text (subject, preheader): values without tags, the result on one line, so
	 * nothing can add a line to the headers of the email.
	 *
	 * @since  1.0.0
	 * @param string $text Text.
	 * @param array  $vars Name => value. HTML values lose their tags.
	 * @return string
	 */
	public static function plain( $text, array $vars ) {
		$filled = preg_replace_callback(
			self::PATTERN,
			function ( $found ) use ( $vars ) {
				return array_key_exists( $found[1], $vars ) ? Cresta_CR_Text::plain( $vars[ $found[1] ], self::PLAIN_LENGTH ) : $found[0];
			},
			(string) $text
		);
		return trim( preg_replace( '/[\r\n\t]+/', ' ', (string) $filled ) );
	}
}
