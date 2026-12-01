<?php
/**
 * Storage of the events of the carts: the timeline of a cart and the base of the statistics.
 *
 * Types: captured, abandoned, sent, send_failed, skipped, opened, clicked, restored, coupon_created,
 * order_linked, closed, unsubscribed, anonymized. For "sent", data keeps the delay the step had then:
 * the calendar needs it (see Cresta_CR_Schedule).
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage of the events.
 */
final class Cresta_CR_Events {

	/**
	 * Add an event.
	 *
	 * @since  1.0.0
	 * @param int    $cart_id Cart.
	 * @param string $type    Type.
	 * @param array  $data    Details.
	 * @param string $step_id Step of the flow, if any.
	 * @param string $channel Channel, if any.
	 * @return int Id, 0 on failure.
	 */
	public function add( $cart_id, $type, array $data = array(), $step_id = '', $channel = '' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			Cresta_CR_Install::table( 'events' ),
			array(
				'cart_id'    => (int) $cart_id,
				'type'       => (string) $type,
				'step_id'    => (string) $step_id,
				'channel'    => (string) $channel,
				'data'       => $data ? wp_json_encode( $data ) : null,
				'created_at' => Cresta_CR_Carts::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Events of a cart, oldest first.
	 *
	 * @since  1.0.0
	 * @param int    $cart_id Cart.
	 * @param string $type    Only this type. Empty: every type.
	 * @return array Rows, with data decoded.
	 */
	public function for_cart( $cart_id, $type = '' ) {
		global $wpdb;
		$table = Cresta_CR_Install::table( 'events' );
		if ( '' === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_id = %d ORDER BY id ASC', $table, (int) $cart_id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_id = %d AND type = %s ORDER BY id ASC', $table, (int) $cart_id, $type ), ARRAY_A );
		}
		foreach ( $rows as $key => $row ) {
			$data                 = is_string( $row['data'] ) ? json_decode( $row['data'], true ) : null;
			$rows[ $key ]['data'] = is_array( $data ) ? $data : array();
		}
		return $rows;
	}

	/**
	 * Take personal values out of the details of the events of a cart (the subject of a sent email may
	 * hold the name of the customer). See Cresta_CR_Text::redact().
	 *
	 * @since  1.0.0
	 * @param int      $cart_id Cart.
	 * @param string[] $values  Personal values.
	 * @return void
	 */
	public function redact_for_cart( $cart_id, array $values ) {
		global $wpdb;
		$table = Cresta_CR_Install::table( 'events' );
		foreach ( $this->for_cart( $cart_id ) as $row ) {
			if ( ! $row['data'] ) {
				continue;
			}
			$clean = Cresta_CR_Text::redact( $row['data'], $values );
			if ( $clean !== $row['data'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $table, array( 'data' => wp_json_encode( $clean ) ), array( 'id' => (int) $row['id'] ) );
			}
		}
	}

	/**
	 * Delete the events of a cart.
	 *
	 * @since  1.0.0
	 * @param int $cart_id Cart.
	 * @return void
	 */
	public function delete_for_cart( $cart_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( Cresta_CR_Install::table( 'events' ), array( 'cart_id' => (int) $cart_id ) );
	}
}
