<?php
/**
 * Tokens of the restore links, signatures of the unsubscribe links, hashed emails, coupon codes.
 *
 * Plain PHP, tested without WordPress.
 * - Restore token of a cart: a signature of cart, email and a salt kept with the cart, made with the
 *   secret key. The same in every email (older links keep working), not stored anywhere; a new salt
 *   invalidates the links sent so far.
 * - Random token (generate()): 32 random bytes in base64url, for anything that must not be derived.
 * - Signature: HMAC-SHA256 of purpose, cart and email with the secret key of the plugin. An
 *   unsubscribe link needs no column of its own and cannot be forged for another cart.
 * - Email hash: HMAC-SHA256 of the normalized email, for the suppression list, which must work
 *   without keeping the address.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tokens, signatures and codes.
 */
final class Cresta_CR_Token {

	/**
	 * Characters of the coupon codes: no 0/O and 1/I, which a customer may confuse.
	 */
	const COUPON_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * Characters after the prefix of a coupon code.
	 */
	const COUPON_LENGTH = 8;

	/**
	 * Longest prefix of a coupon code.
	 */
	const PREFIX_LENGTH = 12;

	/**
	 * A new restore token.
	 *
	 * @since  1.0.0
	 * @return string 43 characters, letters, digits, "-" and "_".
	 */
	public static function generate() {
		return self::base64url( random_bytes( 32 ) );
	}

	/**
	 * Whether a string has the shape of a token, before looking it up.
	 *
	 * @since  1.0.0
	 * @param mixed $token Token.
	 * @return bool
	 */
	public static function is_well_formed( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[A-Za-z0-9_\-]{43}$/', $token );
	}

	/**
	 * What the database keeps of a token.
	 *
	 * @since  1.0.0
	 * @param string $token Token.
	 * @return string sha256, 64 hexadecimal characters.
	 */
	public static function hash( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * Whether a token matches a stored hash, in constant time.
	 *
	 * @since  1.0.0
	 * @param mixed  $token Token.
	 * @param string $hash  Stored hash.
	 * @return bool
	 */
	public static function matches( $token, $hash ) {
		return self::is_well_formed( $token ) && is_string( $hash ) && '' !== $hash && hash_equals( $hash, self::hash( $token ) );
	}

	/**
	 * Signature of an action on a cart, for a link that needs no stored token.
	 *
	 * @since  1.0.0
	 * @param string $purpose What the link does, such as "unsubscribe".
	 * @param int    $cart_id Cart.
	 * @param string $email   Email of the cart.
	 * @param string $secret  Secret key of the plugin.
	 * @return string 43 characters, or "" without a secret.
	 */
	public static function sign( $purpose, $cart_id, $email, $secret ) {
		if ( ! is_string( $secret ) || '' === $secret ) {
			return '';
		}
		return self::base64url( hash_hmac( 'sha256', $purpose . '|' . (int) $cart_id . '|' . self::normalize_email( $email ), $secret, true ) );
	}

	/**
	 * Whether a signature is the one of an action on a cart, in constant time.
	 *
	 * @since  1.0.0
	 * @param mixed  $signature Signature from the link.
	 * @param string $purpose   What the link does.
	 * @param int    $cart_id   Cart.
	 * @param string $email     Email of the cart.
	 * @param string $secret    Secret key of the plugin.
	 * @return bool
	 */
	public static function verify( $signature, $purpose, $cart_id, $email, $secret ) {
		$expected = self::sign( $purpose, $cart_id, $email, $secret );
		return '' !== $expected && is_string( $signature ) && hash_equals( $expected, $signature );
	}

	/**
	 * A new salt for the restore link of a cart.
	 *
	 * @since  1.0.0
	 * @return string 32 hexadecimal characters.
	 */
	public static function new_salt() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Token of the restore link of a cart: a signature of cart, email and salt with the secret key.
	 *
	 * The same in every email, so the link of an older email keeps working; nothing in the database is
	 * enough to rebuild it without the key. A new salt makes every link sent so far invalid.
	 *
	 * @since  1.0.0
	 * @param int    $cart_id Cart.
	 * @param string $email   Email of the cart.
	 * @param string $salt    Salt of the cart.
	 * @param string $secret  Secret key of the plugin.
	 * @return string 43 characters, or "" without a salt or a secret.
	 */
	public static function restore_token( $cart_id, $email, $salt, $secret ) {
		if ( ! is_string( $salt ) || '' === $salt ) {
			return '';
		}
		return self::sign( 'restore|' . $salt, $cart_id, $email, $secret );
	}

	/**
	 * Whether a token from a link is the restore token of a cart, in constant time.
	 *
	 * @since  1.0.0
	 * @param mixed  $token   Token from the link.
	 * @param int    $cart_id Cart.
	 * @param string $email   Email of the cart.
	 * @param string $salt    Salt of the cart.
	 * @param string $secret  Secret key of the plugin.
	 * @return bool
	 */
	public static function verify_restore( $token, $cart_id, $email, $salt, $secret ) {
		$expected = self::restore_token( $cart_id, $email, $salt, $secret );
		return '' !== $expected && is_string( $token ) && hash_equals( $expected, $token );
	}

	/**
	 * Hash of an email for the suppression list.
	 *
	 * @since  1.0.0
	 * @param string $email  Email.
	 * @param string $secret Secret key of the plugin.
	 * @return string 64 hexadecimal characters.
	 */
	public static function email_hash( $email, $secret ) {
		return hash_hmac( 'sha256', 'email|' . self::normalize_email( $email ), (string) $secret );
	}

	/**
	 * An email as it is compared: no spaces around, lowercase.
	 *
	 * @since  1.0.0
	 * @param mixed $email Email.
	 * @return string
	 */
	public static function normalize_email( $email ) {
		return is_scalar( $email ) ? strtolower( trim( (string) $email ) ) : '';
	}

	/**
	 * A new coupon code: PREFIX-XXXXXXXX, or XXXXXXXX without a prefix.
	 *
	 * @since  1.0.0
	 * @param string $prefix Prefix, such as the translated word for "cart". Letters and digits are kept, uppercase.
	 * @return string
	 */
	public static function coupon_code( $prefix = '' ) {
		$prefix = substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( self::ascii( $prefix ) ) ), 0, self::PREFIX_LENGTH );
		$code   = '';
		$max    = strlen( self::COUPON_ALPHABET ) - 1;
		for ( $i = 0; $i < self::COUPON_LENGTH; $i++ ) {
			$code .= self::COUPON_ALPHABET[ random_int( 0, $max ) ];
		}
		return '' === $prefix ? $code : $prefix . '-' . $code;
	}

	/**
	 * Bytes in base64url, without padding.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes random bytes for a URL, nothing hidden.
	}

	/**
	 * Accented letters without their accent ("CARRELLO", "PANIER" stay; "Ü" becomes "U").
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function ascii( $text ) {
		$text = is_scalar( $text ) ? (string) $text : '';
		if ( function_exists( 'iconv' ) ) {
			$converted = @iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input gives "", handled below.
			if ( false !== $converted ) {
				return $converted;
			}
		}
		return $text;
	}
}
