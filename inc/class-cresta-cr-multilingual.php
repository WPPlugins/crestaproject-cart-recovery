<?php
/**
 * Multilingual stores: WPML with WooCommerce Multilingual, and Polylang through the WPML API it implements.
 * Only the documented hooks of that API are used, and only when a multilingual plugin answers them: without
 * one nothing changes.
 *
 * - The texts the store writes (the emails of every sequence, the privacy notice and checkbox, the name of the
 *   sender, and those an add-on adds) are registered with String Translation in the group "Cresta Cart
 *   Recovery", when they change. The editors always show the originals.
 * - Each reminder goes out in the language of its cart (saved with the cart when the email was captured): its
 *   texts translated, the site switched to that language while the email is made, so the link of the button
 *   leads to the checkout of that language. An untranslated text goes out as written.
 * - The privacy texts at checkout follow the language of the page.
 * - A product in another language counts as its original for the exclusions (and for the conditions of the
 *   Pro), so a product or category chosen once covers its translations.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Multilingual stores.
 */
final class Cresta_CR_Multilingual {

	/**
	 * Group of the strings in String Translation. Translations are filed under it: never change it.
	 */
	const CONTEXT = 'CrestaProject Cart Recovery';

	/**
	 * Fingerprint of the texts last registered, so that they are registered again only when they change.
	 */
	const HASH_OPTION = 'cresta_cr_strings_hash';

	/**
	 * Fields of a step written by the store.
	 */
	const STEP_FIELDS = array( 'subject', 'preheader', 'heading', 'body', 'button_text' );

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Storage of the flows.
	 *
	 * @var Cresta_CR_Flows
	 */
	private $flows;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings.
	 * @param Cresta_CR_Flows    $flows    Flows.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Flows $flows ) {
		$this->settings = $settings;
		$this->flows    = $flows;
		add_action( 'admin_init', array( $this, 'register_strings' ) );
	}

	/**
	 * Whether a multilingual plugin answers the WPML API.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public static function active() {
		// The hooks of the WPML API keep their own names, here and below.
		return has_filter( 'wpml_translate_single_string' ) || has_filter( 'wpml_object_id' ) || has_filter( 'wpml_current_language' );
	}

	/**
	 * The texts written by the store, by name: the steps of every flow (names such as "flow-3/s1a2b3/subject",
	 * so a translation stays attached to its place when the original is edited), the privacy texts and the name of
	 * the sender. Empty texts are left out: the default ones come translated from the files of the language.
	 *
	 * @since  1.0.0
	 * @return array Name => text.
	 */
	public function strings() {
		$strings = array();
		foreach ( array_keys( Cresta_CR_Flows::types() ) as $type ) {
			foreach ( $this->flows->of_type( $type ) as $flow ) {
				foreach ( $flow['steps'] as $step ) {
					foreach ( self::STEP_FIELDS as $field ) {
						if ( isset( $step[ $field ] ) && '' !== trim( (string) $step[ $field ] ) ) {
							$strings[ self::step_name( $flow, $step, $field ) ] = (string) $step[ $field ];
						}
					}
				}
			}
		}
		foreach ( array( 'notice_text', 'optin_text', 'sender_name' ) as $key ) {
			$value = (string) $this->settings->get( $key );
			if ( '' !== trim( $value ) ) {
				$strings[ 'settings/' . $key ] = $value;
			}
		}
		/**
		 * Filters the texts written by the store that go to String Translation: an add-on adds its own (the
		 * window of the Pro), and translates them where it prints them with Cresta_CR_Multilingual::translate().
		 *
		 * @since 1.0.0
		 * @param array $strings Name => text.
		 */
		$strings = apply_filters( 'cresta_cr_strings', $strings );
		return array_filter( is_array( $strings ) ? $strings : array(), 'is_string' );
	}

	/**
	 * Hand the texts to String Translation, when they changed since the last time. On the admin screens.
	 *
	 * @since  1.0.0
	 * @return int How many were registered (0 when nothing changed, or without String Translation).
	 */
	public function register_strings() {
		if ( ! has_action( 'wpml_register_single_string' ) ) {
			return 0;
		}
		$strings = $this->strings();
		$hash    = md5( (string) wp_json_encode( $strings ) );
		if ( get_option( self::HASH_OPTION ) === $hash ) {
			return 0;
		}
		foreach ( $strings as $name => $value ) {
			do_action( 'wpml_register_single_string', self::CONTEXT, $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}
		update_option( self::HASH_OPTION, $hash, false );
		return count( $strings );
	}

	/**
	 * A text written by the store, in a language: its translation, or itself.
	 *
	 * @since  1.0.0
	 * @param string      $value    The original.
	 * @param string      $name     Its name (see strings()).
	 * @param string|null $language Code of the language; null for the current one.
	 * @return string
	 */
	public static function translate( $value, $name, $language = null ) {
		if ( '' === trim( (string) $value ) || ! has_filter( 'wpml_translate_single_string' ) ) {
			return (string) $value;
		}
		$translated = apply_filters( 'wpml_translate_single_string', (string) $value, self::CONTEXT, (string) $name, '' !== (string) $language ? $language : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return is_string( $translated ) && '' !== $translated ? $translated : (string) $value;
	}

	/**
	 * Name of a text of a step.
	 *
	 * @param array  $flow  Flow.
	 * @param array  $step  Step.
	 * @param string $field Field.
	 * @return string
	 */
	private static function step_name( array $flow, array $step, $field ) {
		return 'flow-' . ( isset( $flow['id'] ) ? (int) $flow['id'] : 0 ) . '/' . ( isset( $step['id'] ) ? (string) $step['id'] : '' ) . '/' . $field;
	}

	/**
	 * A step with its texts in a language.
	 *
	 * @since  1.0.0
	 * @param array  $step     Step.
	 * @param array  $flow     Flow.
	 * @param string $language Code of the language.
	 * @return array
	 */
	public static function step( array $step, array $flow, $language ) {
		if ( '' === (string) $language ) {
			return $step;
		}
		foreach ( self::STEP_FIELDS as $field ) {
			if ( isset( $step[ $field ] ) ) {
				$step[ $field ] = self::translate( $step[ $field ], self::step_name( $flow, $step, $field ), $language );
			}
		}
		return $step;
	}

	/**
	 * Code of the language of a cart, from the locale saved with it ("it" for it_IT); "" when none fits.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return string
	 */
	public static function language_of( array $cart ) {
		$locale = isset( $cart['locale'] ) ? (string) $cart['locale'] : '';
		if ( '' === $locale || ! has_filter( 'wpml_active_languages' ) ) {
			return '';
		}
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$languages = is_array( $languages ) ? $languages : array();
		foreach ( $languages as $code => $language ) {
			if ( is_array( $language ) && isset( $language['default_locale'] ) && $language['default_locale'] === $locale ) {
				return (string) $code;
			}
		}
		// The same language with another region: en_GB for a site in en_US.
		$short = strtolower( substr( $locale, 0, 2 ) );
		return isset( $languages[ $short ] ) ? $short : '';
	}

	/**
	 * Switch the site to a language, for what is made in it (links, products, texts).
	 *
	 * @since  1.0.0
	 * @param string $language Code of the language; "" for none.
	 * @return string|null The language to go back to with leave(); null when nothing changed.
	 */
	public static function enter( $language ) {
		if ( '' === (string) $language || ! has_action( 'wpml_switch_language' ) ) {
			return null;
		}
		$previous = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		if ( $previous === $language ) {
			return null;
		}
		do_action( 'wpml_switch_language', $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return is_string( $previous ) ? $previous : '';
	}

	/**
	 * Back to the language before enter().
	 *
	 * @since  1.0.0
	 * @param string|null $previous What enter() returned.
	 * @return void
	 */
	public static function leave( $previous ) {
		if ( null !== $previous ) {
			do_action( 'wpml_switch_language', '' !== $previous ? $previous : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}
	}

	/**
	 * Ids with their originals in the default language: a product (or term) chosen in that language covers
	 * its translations.
	 *
	 * @since  1.0.0
	 * @param int[]  $ids  Ids.
	 * @param string $type Type: product, product_variation, product_cat.
	 * @return int[]
	 */
	public static function with_originals( array $ids, $type ) {
		$ids = array_map( 'intval', $ids );
		if ( ! $ids || ! has_filter( 'wpml_object_id' ) ) {
			return $ids;
		}
		$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		foreach ( $ids as $id ) {
			$original = (int) apply_filters( 'wpml_object_id', $id, $type, true, $default ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			if ( $original > 0 ) {
				$ids[] = $original;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * A product in the current language: its translation, or itself.
	 *
	 * @since  1.0.0
	 * @param int    $id   Id.
	 * @param string $type Type.
	 * @return int
	 */
	public static function current( $id, $type = 'product' ) {
		if ( ! has_filter( 'wpml_object_id' ) ) {
			return (int) $id;
		}
		$translated = (int) apply_filters( 'wpml_object_id', (int) $id, $type, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return $translated > 0 ? $translated : (int) $id;
	}
}
