<?php
/**
 * Rules of the store that stop a cart, and whether its products can still be bought.
 *
 * Checked when a cart becomes abandoned and before every message, not at capture: a cart that
 * changes may start or stop matching them.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rules of the store.
 */
final class Cresta_CR_Rules {

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Excluded categories with their subcategories, by the chosen ones: worked out again only when
	 * the setting changes.
	 *
	 * @var array
	 */
	private $categories = array();

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings $settings Settings of the store.
	 */
	public function __construct( Cresta_CR_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether a rule of the store excludes the cart: total below the minimum, an excluded product or
	 * variation, a product in an excluded category (subcategories included).
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return bool
	 */
	public function excluded( array $cart ) {
		$minimum = (float) $this->settings->get( 'min_cart_total' );
		if ( $minimum > 0 && (float) $cart['total'] < $minimum ) {
			return true;
		}

		$products   = (array) $this->settings->get( 'excluded_products' );
		$categories = $this->excluded_categories();
		$products   = array_map( 'intval', $products );
		foreach ( $cart['contents'] as $line ) {
			$product_id = isset( $line['product_id'] ) ? (int) $line['product_id'] : 0;
			if ( ! $product_id ) {
				continue;
			}
			// A multilingual store: a product counts as its original too, so a choice made once covers the translations.
			$ids = Cresta_CR_Multilingual::with_originals( array( $product_id ), 'product' );
			if ( ! empty( $line['variation_id'] ) ) {
				$ids = array_merge( $ids, Cresta_CR_Multilingual::with_originals( array( (int) $line['variation_id'] ), 'product_variation' ) );
			}
			if ( array_intersect( $ids, $products ) ) {
				return true;
			}
			if ( $categories ) {
				foreach ( Cresta_CR_Multilingual::with_originals( array( $product_id ), 'product' ) as $id ) {
					if ( array_intersect( array_map( 'intval', wc_get_product_term_ids( $id, 'product_cat' ) ), $categories ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Whether at least one product of the cart can still be bought: it exists, is for sale and in stock.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return bool
	 */
	public function purchasable( array $cart ) {
		foreach ( $cart['contents'] as $line ) {
			$id      = ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : ( isset( $line['product_id'] ) ? (int) $line['product_id'] : 0 );
			$product = $id ? wc_get_product( $id ) : null;
			if ( $product && $product->is_purchasable() && $product->is_in_stock() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Excluded categories and all their subcategories.
	 *
	 * @return int[]
	 */
	private function excluded_categories() {
		$chosen = array_map( 'intval', (array) $this->settings->get( 'excluded_categories' ) );
		$key    = implode( ',', $chosen );
		if ( ! isset( $this->categories[ $key ] ) ) {
			$ids = array();
			foreach ( $chosen as $id ) {
				$ids[]    = $id;
				$children = get_term_children( $id, 'product_cat' );
				if ( is_array( $children ) ) {
					$ids = array_merge( $ids, array_map( 'intval', $children ) );
				}
			}
			$this->categories = array( $key => array_values( array_unique( $ids ) ) );
		}
		return $this->categories[ $key ];
	}
}
