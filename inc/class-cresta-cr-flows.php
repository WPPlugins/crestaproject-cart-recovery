<?php
/**
 * Storage of the flows: the sequences of messages.
 *
 * The free plugin uses one flow of type "cart"; the Pro adds conditional flows and the "payment"
 * type in the same table. Steps and coupon are cleaned with Cresta_CR_Flow when saved and when read.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage of the flows.
 */
final class Cresta_CR_Flows {

	const STATUS_ACTIVE = 'active';
	const STATUS_PAUSED = 'paused';

	/**
	 * Storage of the carts: their schedule is looked at again when a flow changes.
	 *
	 * @var Cresta_CR_Carts
	 */
	private $carts;

	/**
	 * Flows read in this request.
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Carts $carts Storage of the carts.
	 */
	public function __construct( Cresta_CR_Carts $carts ) {
		$this->carts = $carts;
	}

	/**
	 * One flow.
	 *
	 * @since  1.0.0
	 * @param int $id Flow.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}
		if ( ! array_key_exists( $id, $this->cache ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row                = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Cresta_CR_Install::table( 'flows' ), $id ), ARRAY_A );
			$this->cache[ $id ] = $row ? $this->decode( $row ) : null;
		}
		return $this->cache[ $id ];
	}

	/**
	 * The active flow of a type: the first by priority.
	 *
	 * @since  1.0.0
	 * @param string $type Flow type.
	 * @return array|null
	 */
	public function active( $type = 'cart' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s AND status = %s ORDER BY priority ASC, id ASC LIMIT 1', Cresta_CR_Install::table( 'flows' ), $type, self::STATUS_ACTIVE ) );
		return $id ? $this->get( (int) $id ) : null;
	}

	/**
	 * The flow a cart follows, chosen when it becomes abandoned: the first active flow of the type, by
	 * priority, that accepts the cart. The flows of the free plugin accept every cart; the Pro adds its
	 * conditions with the cresta_cr_flow_matches filter.
	 *
	 * @since  1.0.0
	 * @param array  $cart Cart.
	 * @param string $type Flow type.
	 * @return array|null
	 */
	public function for_cart( array $cart, $type = 'cart' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s AND status = %s ORDER BY priority ASC, id ASC', Cresta_CR_Install::table( 'flows' ), $type, self::STATUS_ACTIVE ) );
		foreach ( $ids as $id ) {
			$flow = $this->get( (int) $id );
			/**
			 * Filters whether a flow takes a cart. The first active flow of the type, by priority, that
			 * takes it is the one the cart follows; the choice stays when the conditions change later.
			 *
			 * @since 1.0.0
			 * @param bool  $matches Whether the flow takes the cart. True in the free plugin.
			 * @param array $flow    Flow.
			 * @param array $cart    Cart.
			 */
			if ( $flow && apply_filters( 'cresta_cr_flow_matches', true, $flow, $cart ) ) {
				return $flow;
			}
		}
		return null;
	}

	/**
	 * Types of flows: "cart" in the free plugin, others from add-ons (the payments of the Pro).
	 *
	 * @since  1.0.0
	 * @return array Type => name.
	 */
	public static function types() {
		/**
		 * Filters the types of flows.
		 *
		 * @since 1.0.0
		 * @param array $types Type => name.
		 */
		$types = apply_filters( 'cresta_cr_flow_types', array( 'cart' => __( 'Abandoned carts', 'crestaproject-cart-recovery' ) ) );
		return is_array( $types ) && $types ? $types : array( 'cart' => __( 'Abandoned carts', 'crestaproject-cart-recovery' ) );
	}

	/**
	 * The first flow of a type, active or not: the one the free plugin edits.
	 *
	 * @since  1.0.0
	 * @param string $type Flow type.
	 * @return array|null
	 */
	public function first( $type = 'cart' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s ORDER BY priority ASC, id ASC LIMIT 1', Cresta_CR_Install::table( 'flows' ), $type ) );
		return $id ? $this->get( (int) $id ) : null;
	}

	/**
	 * Every flow of a type, active or not, by priority.
	 *
	 * @since  1.0.0
	 * @param string $type Flow type.
	 * @return array[]
	 */
	public function of_type( $type = 'cart' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s ORDER BY priority ASC, id ASC', Cresta_CR_Install::table( 'flows' ), $type ) );
		$flows = array();
		foreach ( $ids as $id ) {
			$flow = $this->get( (int) $id );
			if ( $flow ) {
				$flows[] = $flow;
			}
		}
		return $flows;
	}

	/**
	 * Delete a flow. The carts that followed it keep its id: their history still names it as "a removed
	 * email", and an open cart gets nothing more from it.
	 *
	 * @since  1.0.0
	 * @param int $id Flow.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		unset( $this->cache[ (int) $id ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->delete( Cresta_CR_Install::table( 'flows' ), array( 'id' => (int) $id ) );
	}

	/**
	 * The flow a step belongs to: step ids are unique across flows.
	 *
	 * @since  1.0.0
	 * @param string $step_id Step.
	 * @return array|null
	 */
	public function with_step( $step_id ) {
		global $wpdb;
		$step_id = (string) $step_id;
		if ( '' === $step_id ) {
			return null;
		}
		// The steps are JSON in their column: a LIKE narrows the rows, the decoded steps decide.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE steps LIKE %s ORDER BY id ASC', Cresta_CR_Install::table( 'flows' ), '%' . $wpdb->esc_like( '"' . $step_id . '"' ) . '%' ) );
		foreach ( $ids as $id ) {
			$flow = $this->get( (int) $id );
			if ( $flow && in_array( $step_id, array_map( 'strval', array_column( (array) $flow['steps'], 'id' ) ), true ) ) {
				return $flow;
			}
		}
		return null;
	}

	/**
	 * Add a flow.
	 *
	 * @since  1.0.0
	 * @param array $data name, type, status, priority, steps, coupon, extras.
	 * @return int Id, 0 on failure.
	 */
	public function create( array $data ) {
		global $wpdb;
		$now = Cresta_CR_Carts::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			Cresta_CR_Install::table( 'flows' ),
			$this->encode(
				array_merge(
					array(
						'name'     => '',
						'type'     => 'cart',
						'status'   => self::STATUS_ACTIVE,
						'priority' => 10,
						'steps'    => array(),
						'coupon'   => Cresta_CR_Flow::default_coupon(),
						'extras'   => array(),
					),
					$data,
					array(
						'created_at' => $now,
						'updated_at' => $now,
					)
				)
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Change a flow. Its abandoned carts are looked at again on the next run of the job, so a new
	 * delay or a new step counts for them too.
	 *
	 * @since  1.0.0
	 * @param int   $id   Flow.
	 * @param array $data Columns to change.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		unset( $this->cache[ (int) $id ] );
		$data['updated_at'] = Cresta_CR_Carts::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = false !== $wpdb->update( Cresta_CR_Install::table( 'flows' ), $this->encode( $data ), array( 'id' => (int) $id ) );
		if ( $ok ) {
			$this->carts->reset_next_for_flow( $id );
		}
		return $ok;
	}

	/**
	 * Columns ready for the database.
	 *
	 * @param array $data Columns.
	 * @return array
	 */
	private function encode( array $data ) {
		$data = array_intersect_key( $data, array_flip( array( 'name', 'type', 'status', 'priority', 'steps', 'coupon', 'extras', 'created_at', 'updated_at' ) ) );
		if ( isset( $data['name'] ) ) {
			$data['name'] = Cresta_CR_Text::plain( $data['name'], 191 );
		}
		if ( array_key_exists( 'steps', $data ) ) {
			$data['steps'] = wp_json_encode( Cresta_CR_Flow::sanitize_steps( $data['steps'] ) );
		}
		if ( array_key_exists( 'coupon', $data ) ) {
			$data['coupon'] = wp_json_encode( Cresta_CR_Flow::sanitize_coupon( $data['coupon'] ) );
		}
		if ( array_key_exists( 'extras', $data ) ) {
			$data['extras'] = wp_json_encode( is_array( $data['extras'] ) ? $data['extras'] : array() );
		}
		return $data;
	}

	/**
	 * A row as the plugin uses it.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private function decode( array $row ) {
		$steps  = json_decode( (string) $row['steps'], true );
		$coupon = json_decode( (string) $row['coupon'], true );
		$extras = json_decode( (string) $row['extras'], true );

		$row['id']       = (int) $row['id'];
		$row['priority'] = (int) $row['priority'];
		$row['steps']    = Cresta_CR_Flow::sanitize_steps( is_array( $steps ) ? $steps : array() );
		$row['coupon']   = Cresta_CR_Flow::sanitize_coupon( $coupon );
		$row['extras']   = is_array( $extras ) ? $extras : array();
		return $row;
	}
}
