<?php
/**
 * Small text helpers shared by the plain PHP classes, which run without WordPress.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text helpers.
 */
final class Cresta_CR_Text {

	/**
	 * Plain text on one line: no tags, spaces collapsed, cut to a length.
	 *
	 * Tags go as with wp_strip_all_tags(), scripts and styles with their content, written here so
	 * the classes run without WordPress.
	 *
	 * @since  1.0.0
	 * @param mixed $value  Text.
	 * @param int   $length Longest length, in characters.
	 * @return string
	 */
	public static function plain( $value, $length ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $value );
		$text = trim( preg_replace( '/\s+/u', ' ', strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- see above.
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	/**
	 * Text safe to print inside HTML, as esc_html() does.
	 *
	 * @since  1.0.0
	 * @param mixed $value Text.
	 * @return string
	 */
	public static function escape( $value ) {
		return is_scalar( $value ) ? htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * Personal values taken out of stored details: every text inside, at any depth, loses each value
	 * (case does not count), replaced by "***". Values shorter than 2 characters are left alone: a
	 * one-letter name would blank half the text.
	 *
	 * @since  1.0.0
	 * @param mixed    $data   Details: an array, a text, anything else.
	 * @param string[] $values Personal values (email, names, phone).
	 * @return mixed The details without the values.
	 */
	public static function redact( $data, array $values ) {
		$values = array_values(
			array_filter(
				array_map(
					function ( $value ) {
						return is_scalar( $value ) ? trim( (string) $value ) : '';
					},
					$values
				),
				function ( $value ) {
					return strlen( $value ) >= 2;
				}
			)
		);
		if ( ! $values ) {
			return $data;
		}
		// Longest first: an email goes as a whole before the name inside it.
		usort(
			$values,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $item ) {
				$data[ $key ] = self::redact( $item, $values );
			}
			return $data;
		}
		return is_string( $data ) ? str_ireplace( $values, '***', $data ) : $data;
	}
}
