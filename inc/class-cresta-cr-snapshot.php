<?php
/**
 * What a cart holds, in the shape the plugin stores and restores it.
 *
 * Plain PHP, tested without WordPress: the adapter that reads WC()->cart passes the cart items in.
 * A line keeps product, variation and its attributes, quantity, the data that other plugins add to
 * the line (add-ons, personalisations: needed to restore it), and the name and prices at capture
 * time, so the timeline and the emails can show a product that changed since.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lines of a stored cart.
 */
final class Cresta_CR_Snapshot {

	/**
	 * Keys of a cart item that WooCommerce rebuilds by itself: not stored as extra data.
	 */
	const INTERNAL_KEYS = array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax' );

	/**
	 * Deepest nesting kept in the extra data of a line.
	 */
	const MAX_DEPTH = 5;

	/**
	 * A stored line from a cart item.
	 *
	 * @since  1.0.0
	 * @param array  $item Cart item, as in WC()->cart->get_cart().
	 * @param string $name Product name at capture time.
	 * @return array
	 */
	public static function line( array $item, $name ) {
		$variation = array();
		foreach ( isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array() as $attribute => $value ) {
			if ( is_scalar( $value ) ) {
				$variation[ (string) $attribute ] = (string) $value;
			}
		}
		return array(
			'product_id'        => isset( $item['product_id'] ) ? (int) $item['product_id'] : 0,
			'variation_id'      => isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0,
			'variation'         => $variation,
			'quantity'          => isset( $item['quantity'] ) && is_numeric( $item['quantity'] ) ? 0 + $item['quantity'] : 1,
			'item_data'         => self::item_data( $item ),
			'name'              => Cresta_CR_Text::plain( $name, 255 ),
			'line_subtotal'     => isset( $item['line_subtotal'] ) ? round( (float) $item['line_subtotal'], 4 ) : 0.0,
			'line_subtotal_tax' => isset( $item['line_subtotal_tax'] ) ? round( (float) $item['line_subtotal_tax'], 4 ) : 0.0,
		);
	}

	/**
	 * Data that other plugins added to a cart item. Values that cannot be stored as JSON (objects,
	 * resources) are left out: the item would not restore with them anyway.
	 *
	 * @since  1.0.0
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function item_data( array $item ) {
		$data = array();
		foreach ( array_diff_key( $item, array_flip( self::INTERNAL_KEYS ) ) as $key => $value ) {
			if ( self::storable( $value, 0 ) ) {
				$data[ $key ] = $value;
			}
		}
		return $data;
	}

	/**
	 * Fingerprint of a cart: changes when lines or total change, so an unchanged cart is never written again.
	 *
	 * @since  1.0.0
	 * @param array $lines Stored lines.
	 * @param float $total Total of the cart.
	 * @return string 32 hexadecimal characters.
	 */
	public static function hash( array $lines, $total ) {
		$key = array();
		foreach ( $lines as $line ) {
			$key[] = array( $line['product_id'], $line['variation_id'], $line['variation'], $line['quantity'], $line['item_data'] );
		}
		return md5( (string) json_encode( array( $key, round( (float) $total, 4 ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- plain PHP class, a fingerprint only.
	}

	/**
	 * Whether a value can be stored as JSON and read back the same: scalars, null, arrays of those.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Current nesting.
	 * @return bool
	 */
	private static function storable( $value, $depth ) {
		if ( null === $value || is_scalar( $value ) ) {
			return ! is_float( $value ) || is_finite( $value );
		}
		if ( ! is_array( $value ) || $depth >= self::MAX_DEPTH ) {
			return false;
		}
		foreach ( $value as $child ) {
			if ( ! self::storable( $child, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}
}
