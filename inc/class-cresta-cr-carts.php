<?php
/**
 * Storage of the carts: one row per tracked cart.
 *
 * Rows come back as arrays with customer and contents already decoded from JSON. Dates are UTC,
 * as MySQL datetimes.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage of the carts.
 */
final class Cresta_CR_Carts {

	/**
	 * Columns stored as JSON.
	 */
	const JSON_COLUMNS = array( 'customer', 'contents' );

	/**
	 * Columns that may be written.
	 */
	const COLUMNS = array( 'status', 'close_reason', 'session_key', 'user_id', 'email', 'customer', 'contents', 'contents_hash', 'subtotal', 'total', 'currency', 'locale', 'consent', 'consent_at', 'token_salt', 'token_expires_at', 'coupon_code', 'order_id', 'order_total', 'flow_id', 'created_at', 'updated_at', 'abandoned_at', 'closed_at', 'next_at' );

	/**
	 * Events of the carts, deleted with them.
	 *
	 * @var Cresta_CR_Events
	 */
	private $events;

	/**
	 * Set up.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Events $events Events of the carts.
	 */
	public function __construct( Cresta_CR_Events $events ) {
		$this->events = $events;
	}

	/**
	 * A time as stored: UTC datetime.
	 *
	 * @since  1.0.0
	 * @param int|null $timestamp Time, now when null.
	 * @return string
	 */
	public static function now( $timestamp = null ) {
		return gmdate( 'Y-m-d H:i:s', null === $timestamp ? time() : (int) $timestamp );
	}

	/**
	 * A stored time as a timestamp.
	 *
	 * @since  1.0.0
	 * @param string|null $datetime UTC datetime.
	 * @return int|null
	 */
	public static function timestamp( $datetime ) {
		if ( ! is_string( $datetime ) || '' === $datetime ) {
			return null;
		}
		$time = strtotime( $datetime . ' UTC' );
		return false === $time ? null : $time;
	}

	/**
	 * Move a cart to the state that follows an event (see Cresta_CR_Lifecycle), only if it is still in
	 * the state it was read in. A closed cart gets its closing time, loses next_at, and its "closed" event.
	 *
	 * @since  1.0.0
	 * @param array  $cart    Cart as read.
	 * @param string $event   Event.
	 * @param array  $columns Other columns to write with the move.
	 * @param string $outcome For "paid": recovered, returned or converted.
	 * @param string $reason  Why it closed: for excluded carts, or "unavailable" for a lost one.
	 * @param int    $now     Current time.
	 * @return string|null New state, null when nothing moved.
	 */
	public function move( array $cart, $event, array $columns = array(), $outcome = '', $reason = '', $now = null ) {
		$next = Cresta_CR_Lifecycle::next( $cart['status'], $event, $outcome );
		if ( null === $next ) {
			return null;
		}
		$data   = array_merge( $columns, array( 'status' => $next ) );
		$closed = ! Cresta_CR_Lifecycle::is_open( $next );
		if ( $closed ) {
			$data['closed_at']    = self::now( $now );
			$data['next_at']      = null;
			$data['close_reason'] = (string) $reason;
		}
		if ( ! $this->update( $cart['id'], $data, array( $cart['status'] ) ) ) {
			return null;
		}
		if ( $closed ) {
			$this->events->add(
				$cart['id'],
				'closed',
				array_filter(
					array(
						'status' => $next,
						'reason' => (string) $reason,
						'order'  => isset( $columns['order_id'] ) ? (int) $columns['order_id'] : 0,
					)
				)
			);
			/**
			 * Fires when a cart is closed.
			 *
			 * @since 1.0.0
			 * @param int    $cart_id Cart.
			 * @param string $status  New state.
			 * @param string $reason  Reason, for an excluded or lost cart.
			 */
			do_action( 'cresta_cr_cart_closed', (int) $cart['id'], $next, (string) $reason );
		}
		return $next;
	}

	/**
	 * Active carts with no activity since a time: the ones to abandon. A cart with an order placed is
	 * not abandoned: its order closes it.
	 *
	 * @since  1.0.0
	 * @param string $before UTC datetime.
	 * @param int    $limit  Most ids.
	 * @return int[]
	 */
	public function ids_to_abandon( $before, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND updated_at < %s AND order_id = 0 ORDER BY updated_at ASC LIMIT %d', Cresta_CR_Install::table( 'carts' ), Cresta_CR_Lifecycle::ACTIVE, $before, (int) $limit ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Abandoned carts the job must look at: next_at reached, no order placed.
	 *
	 * @since  1.0.0
	 * @param string $now   UTC datetime.
	 * @param int    $limit Most ids.
	 * @return int[]
	 */
	public function ids_due( $now, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status IN (%s, %s) AND next_at IS NOT NULL AND next_at <= %s AND order_id = 0 ORDER BY next_at ASC LIMIT %d', Cresta_CR_Install::table( 'carts' ), Cresta_CR_Lifecycle::ABANDONED, Cresta_CR_Lifecycle::RECOVERING, $now, (int) $limit ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Open carts with an order placed and still not paid when the wait for the payment is over
	 * (next_at, set when the order was linked).
	 *
	 * @since  1.0.0
	 * @param string $now   UTC datetime.
	 * @param int    $limit Most ids.
	 * @return int[]
	 */
	public function ids_awaiting_payment( $now, $limit ) {
		global $wpdb;
		$open = Cresta_CR_Lifecycle::OPEN;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status IN (%s, %s, %s) AND next_at IS NOT NULL AND next_at <= %s AND order_id > 0 ORDER BY next_at ASC LIMIT %d', Cresta_CR_Install::table( 'carts' ), $open[0], $open[1], $open[2], $now, (int) $limit ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Closed carts of a state that an add-on still follows with next_at, when it is reached: the free
	 * plugin never reads next_at of a closed cart (the Pro follows unpaid carts with its payment reminders).
	 *
	 * @since  1.0.0
	 * @param string $status Closed state.
	 * @param string $now    UTC datetime.
	 * @param int    $limit  Most ids.
	 * @return int[]
	 */
	public function ids_due_closed( $status, $now, $limit ) {
		global $wpdb;
		if ( Cresta_CR_Lifecycle::is_open( $status ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND next_at IS NOT NULL AND next_at <= %s ORDER BY next_at ASC LIMIT %d', Cresta_CR_Install::table( 'carts' ), (string) $status, $now, (int) $limit ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Carts saved since a time that closed in a state with a reason, and what their orders cost, by
	 * currency: the payments recovered by the Pro (recovered, reason "payment") counted apart.
	 *
	 * @since  1.0.0
	 * @param string $status State.
	 * @param string $reason Reason kept with it.
	 * @param string $since  UTC datetime, "" for all.
	 * @return array count, revenue (currency => amount).
	 */
	public function closed_with_reason( $status, $reason, $since ) {
		global $wpdb;
		$since = '' !== (string) $since ? (string) $since : '1970-01-01 00:00:00';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT currency, COUNT(*) AS carts, SUM(COALESCE(order_total, total)) AS amount FROM %i WHERE status = %s AND close_reason = %s AND created_at >= %s GROUP BY currency', self::table_of_carts(), (string) $status, (string) $reason, $since ), ARRAY_A );
		$count   = 0;
		$revenue = array();
		foreach ( (array) $rows as $row ) {
			$count += (int) $row['carts'];
			$revenue[ '' !== (string) $row['currency'] ? $row['currency'] : get_woocommerce_currency() ] = (float) $row['amount'];
		}
		return array(
			'count'   => $count,
			'revenue' => $revenue,
		);
	}

	/**
	 * Carts of an order.
	 *
	 * @since  1.0.0
	 * @param int $order_id Order.
	 * @return int[]
	 */
	public function ids_by_order( $order_id ) {
		global $wpdb;
		if ( (int) $order_id <= 0 ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE order_id = %d', Cresta_CR_Install::table( 'carts' ), (int) $order_id ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Take a cart for a while, so two runs of the job never handle it together: next_at moves from the
	 * value read to a later one only if nobody changed it meanwhile.
	 *
	 * @since  1.0.0
	 * @param int         $id    Cart.
	 * @param string|null $read  next_at as read.
	 * @param string      $until UTC datetime until which the cart is taken.
	 * @return bool Whether this run has it.
	 */
	public function claim( $id, $read, $until ) {
		global $wpdb;
		$table = Cresta_CR_Install::table( 'carts' );
		if ( null === $read ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_at = %s WHERE id = %d AND next_at IS NULL', $table, $until, (int) $id ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_at = %s WHERE id = %d AND next_at = %s', $table, $until, (int) $id, $read ) );
	}

	/**
	 * After a flow changes, its abandoned carts are looked at again on the next run.
	 *
	 * @since  1.0.0
	 * @param int $flow_id Flow.
	 * @return void
	 */
	public function reset_next_for_flow( $flow_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_at = %s WHERE flow_id = %d AND status IN (%s, %s)', Cresta_CR_Install::table( 'carts' ), self::now(), (int) $flow_id, Cresta_CR_Lifecycle::ABANDONED, Cresta_CR_Lifecycle::RECOVERING ) );
	}

	/**
	 * Closed carts that still hold personal data and were closed before a time.
	 *
	 * @since  1.0.0
	 * @param string $before UTC datetime.
	 * @param int    $limit  Most ids.
	 * @return int[]
	 */
	public function ids_to_anonymize( $before, $limit ) {
		global $wpdb;
		$open = Cresta_CR_Lifecycle::OPEN;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status NOT IN (%s, %s, %s) AND closed_at IS NOT NULL AND closed_at < %s AND (email <> %s OR customer IS NOT NULL) LIMIT %d', Cresta_CR_Install::table( 'carts' ), $open[0], $open[1], $open[2], $before, '', (int) $limit ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Remove the personal data of a cart: email, account, customer fields, session, token, the extra
	 * data of its lines (an engraved name, a message), and the same values wherever its events repeat
	 * them (the subject of an email). What stays (state, dates, amounts, products) is not personal and
	 * keeps the statistics true. The coupon of the cart follows (Cresta_CR_Coupons).
	 *
	 * @since  1.0.0
	 * @param int $id Cart.
	 * @return void
	 */
	public function anonymize( $id ) {
		$cart = $this->get( $id );
		if ( ! $cart ) {
			return;
		}
		$customer = $cart['customer'];
		$this->events->redact_for_cart(
			$id,
			array(
				$cart['email'],
				isset( $customer['first_name'] ) ? $customer['first_name'] : '',
				isset( $customer['last_name'] ) ? $customer['last_name'] : '',
				isset( $customer['phone'] ) ? $customer['phone'] : '',
			)
		);
		$lines = array();
		foreach ( $cart['contents'] as $line ) {
			if ( is_array( $line ) ) {
				$line['item_data'] = array();
				$lines[]           = $line;
			}
		}
		$this->update(
			$id,
			array(
				'email'            => '',
				'user_id'          => 0,
				'customer'         => null,
				'contents'         => $lines,
				'session_key'      => '',
				'token_salt'       => '',
				'token_expires_at' => null,
			)
		);
		$this->events->add( $id, 'anonymized' );
		/**
		 * Fires after the personal data of a cart was removed.
		 *
		 * @since 1.0.0
		 * @param int   $cart_id Cart.
		 * @param array $cart    The cart as it was before.
		 */
		do_action( 'cresta_cr_cart_anonymized', (int) $id, $cart );
	}

	/**
	 * Ids of the carts that still hold the personal data of someone: by email, or by account.
	 *
	 * @since  1.0.0
	 * @param string $email   Email.
	 * @param int    $user_id Account, 0 when none.
	 * @param int    $limit   Most ids.
	 * @param int    $offset  Ids to skip.
	 * @return int[]
	 */
	public function ids_of_person( $email, $user_id, $limit, $offset = 0 ) {
		global $wpdb;
		$email = Cresta_CR_Token::normalize_email( $email );
		if ( '' === $email && (int) $user_id <= 0 ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE ( email = %s AND email <> %s ) OR ( user_id = %d AND user_id > 0 ) ORDER BY id ASC LIMIT %d OFFSET %d', Cresta_CR_Install::table( 'carts' ), $email, '', (int) $user_id, (int) $limit, (int) $offset ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * One cart.
	 *
	 * @since  1.0.0
	 * @param int $id Cart.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		if ( (int) $id <= 0 ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Cresta_CR_Install::table( 'carts' ), (int) $id ), ARRAY_A );
		return $row ? $this->decode( $row ) : null;
	}

	/**
	 * Ids of the carts still followed with an email.
	 *
	 * @since  1.0.0
	 * @param string $email    Email, normalized.
	 * @param int    $except_id Cart to leave out.
	 * @return int[]
	 */
	public function open_ids_by_email( $email, $except_id = 0 ) {
		global $wpdb;
		$open = Cresta_CR_Lifecycle::OPEN;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE email = %s AND id <> %d AND status IN (%s, %s, %s)',
				Cresta_CR_Install::table( 'carts' ),
				$email,
				(int) $except_id,
				$open[0],
				$open[1],
				$open[2]
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Add a cart.
	 *
	 * @since  1.0.0
	 * @param array $data Columns.
	 * @return int Id, 0 on failure.
	 */
	public function create( array $data ) {
		global $wpdb;
		$now  = self::now();
		$data = array_merge(
			array(
				'status'     => Cresta_CR_Lifecycle::ACTIVE,
				'created_at' => $now,
				'updated_at' => $now,
			),
			$data
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( Cresta_CR_Install::table( 'carts' ), $this->encode( $data ) );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Change a cart.
	 *
	 * @since  1.0.0
	 * @param int   $id   Cart.
	 * @param array $data Columns.
	 * @param array $where_status Change it only while it is in one of these states. Empty: any.
	 * @return bool Whether a row changed.
	 */
	public function update( $id, array $data, array $where_status = array() ) {
		global $wpdb;
		$data = $this->encode( $data );
		if ( ! $data ) {
			return false;
		}
		$table = Cresta_CR_Install::table( 'carts' );
		if ( ! $where_status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (bool) $wpdb->update( $table, $data, array( 'id' => (int) $id ) );
		}

		// Guarded change: the state is checked in the same query, so two requests cannot both move a cart.
		$sets   = array();
		$values = array( $table );
		foreach ( $data as $column => $value ) {
			$sets[]   = '%i = ' . ( null === $value ? 'NULL' : '%s' );
			$values[] = $column;
			if ( null !== $value ) {
				$values[] = $value;
			}
		}
		$values[] = (int) $id;
		$values   = array_merge( $values, array_values( $where_status ) );
		$in       = implode( ', ', array_fill( 0, count( $where_status ), '%s' ) );
		// $sets and $in hold only placeholders built above; every value goes through prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . " WHERE id = %d AND status IN ({$in})", $values ) );
	}

	/**
	 * Delete a cart and its events. Its coupon follows (Cresta_CR_Coupons).
	 *
	 * @since  1.0.0
	 * @param int $id Cart.
	 * @return void
	 */
	public function delete( $id ) {
		global $wpdb;
		$cart = $this->get( $id );
		$this->events->delete_for_cart( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( Cresta_CR_Install::table( 'carts' ), array( 'id' => (int) $id ) );
		if ( $cart ) {
			/**
			 * Fires after a cart was deleted.
			 *
			 * @since 1.0.0
			 * @param int   $cart_id Cart.
			 * @param array $cart    The cart as it was.
			 */
			do_action( 'cresta_cr_cart_deleted', (int) $id, $cart );
		}
	}

	/**
	 * Number of carts.
	 *
	 * @since  1.0.0
	 * @return int
	 */
	public function count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Cresta_CR_Install::table( 'carts' ) ) );
	}

	/**
	 * Columns ready for the database: only known ones, JSON encoded.
	 *
	 * @param array $data Columns.
	 * @return array
	 */
	private function encode( array $data ) {
		$data = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		foreach ( self::JSON_COLUMNS as $column ) {
			if ( array_key_exists( $column, $data ) && null !== $data[ $column ] && ! is_string( $data[ $column ] ) ) {
				$data[ $column ] = wp_json_encode( $data[ $column ] );
			}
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
		foreach ( self::JSON_COLUMNS as $column ) {
			$decoded        = is_string( $row[ $column ] ) ? json_decode( $row[ $column ], true ) : null;
			$row[ $column ] = is_array( $decoded ) ? $decoded : array();
		}
		foreach ( array( 'id', 'user_id', 'order_id', 'flow_id' ) as $column ) {
			$row[ $column ] = (int) $row[ $column ];
		}
		$row['subtotal']    = (float) $row['subtotal'];
		$row['total']       = (float) $row['total'];
		$row['order_total'] = isset( $row['order_total'] ) && null !== $row['order_total'] ? (float) $row['order_total'] : null;
		return $row;
	}

	/**
	 * Carts for the admin list.
	 *
	 * The SQL is fixed: every filter has its placeholder, and an empty value means "no filter".
	 *
	 * @since  1.0.0
	 * @param array $args status (a state, or a list with one state; empty for all), search (part of the
	 *                    email), since (UTC datetime, saved from then), orderby (updated_at, created_at,
	 *                    total), order (ASC, DESC), limit, offset.
	 * @return array[] Carts.
	 */
	public function query( array $args ) {
		global $wpdb;
		$args = array_merge(
			array(
				'orderby' => 'updated_at',
				'order'   => 'DESC',
				'limit'   => 20,
				'offset'  => 0,
			),
			$args
		);
		list( $state, $state2, $like, $like2, $since, $since2 ) = $this->filters( $args );
		$orderby = in_array( $args['orderby'], array( 'updated_at', 'created_at', 'total' ), true ) ? $args['orderby'] : 'updated_at';
		$table   = self::table_of_carts();
		$limit   = (int) $args['limit'];
		$offset  = (int) $args['offset'];
		if ( 'ASC' === strtoupper( (string) $args['order'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR email LIKE %s ) AND ( %s = '' OR created_at >= %s ) ORDER BY %i ASC, id ASC LIMIT %d OFFSET %d", $table, $state, $state2, $like, $like2, $since, $since2, $orderby, $limit, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR email LIKE %s ) AND ( %s = '' OR created_at >= %s ) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d", $table, $state, $state2, $like, $like2, $since, $since2, $orderby, $limit, $offset ), ARRAY_A );
		}
		return array_map( array( $this, 'decode' ), (array) $rows );
	}

	/**
	 * Number of carts matching the filters of query().
	 *
	 * @since  1.0.0
	 * @param array $args status, search, since.
	 * @return int
	 */
	public function count_matching( array $args ) {
		global $wpdb;
		list( $state, $state2, $like, $like2, $since, $since2 ) = $this->filters( $args );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR email LIKE %s ) AND ( %s = '' OR created_at >= %s )", self::table_of_carts(), $state, $state2, $like, $like2, $since, $since2 ) );
	}

	/**
	 * Carts per state, with the search and the period of the list.
	 *
	 * @since  1.0.0
	 * @param array $args search, since.
	 * @return int[] State => number.
	 */
	public function count_by_status( array $args ) {
		global $wpdb;
		unset( $args['status'] );
		list( $state, $state2, $like, $like2, $since, $since2 ) = $this->filters( $args );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR email LIKE %s ) AND ( %s = '' OR created_at >= %s ) GROUP BY status", self::table_of_carts(), $state, $state2, $like, $like2, $since, $since2 ), ARRAY_A );
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * The indicators of the carts saved since a time (see the honest statistics of the spec):
	 * abandoned, reminded (abandoned with at least one message sent), recovered with the revenue of
	 * their orders by currency, returned on their own. Recovered and returned count only the carts closed
	 * without a reason: a paid cart with a reason was recovered by an add-on with its own messages (the
	 * payments of the Pro), counted apart by that add-on.
	 *
	 * @since  1.0.0
	 * @param string $since UTC datetime; "" for every cart.
	 * @return array abandoned, reminded, recovered, returned (numbers), revenue (currency => amount).
	 */
	public function stats( $since ) {
		global $wpdb;
		$carts  = self::table_of_carts();
		$events = Cresta_CR_Install::table( 'events' );
		$since  = '' !== (string) $since ? (string) $since : '1970-01-01 00:00:00';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row      = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT SUM(CASE WHEN abandoned_at IS NOT NULL THEN 1 ELSE 0 END) AS abandoned, SUM(CASE WHEN status = %s AND close_reason = %s THEN 1 ELSE 0 END) AS recovered, SUM(CASE WHEN status = %s AND close_reason = %s THEN 1 ELSE 0 END) AS returned FROM %i WHERE created_at >= %s',
				Cresta_CR_Lifecycle::RECOVERED,
				'',
				Cresta_CR_Lifecycle::RETURNED,
				'',
				$carts,
				$since
			),
			ARRAY_A
		);
		$reminded = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT c.id) FROM %i c INNER JOIN %i e ON e.cart_id = c.id WHERE e.type = %s AND c.created_at >= %s', $carts, $events, 'sent', $since ) );
		$money    = $wpdb->get_results( $wpdb->prepare( 'SELECT currency, SUM(COALESCE(order_total, total)) AS amount FROM %i WHERE status = %s AND close_reason = %s AND created_at >= %s GROUP BY currency', $carts, Cresta_CR_Lifecycle::RECOVERED, '', $since ), ARRAY_A );
		// phpcs:enable
		$revenue = array();
		foreach ( (array) $money as $line ) {
			$revenue[ '' !== (string) $line['currency'] ? $line['currency'] : get_woocommerce_currency() ] = (float) $line['amount'];
		}
		return array(
			'abandoned' => (int) ( $row ? $row['abandoned'] : 0 ),
			'reminded'  => $reminded,
			'recovered' => (int) ( $row ? $row['recovered'] : 0 ),
			'returned'  => (int) ( $row ? $row['returned'] : 0 ),
			'revenue'   => $revenue,
		);
	}

	/**
	 * The carts abandoned last, whatever happened to them after.
	 *
	 * @since  1.0.0
	 * @param int $limit How many.
	 * @return array[]
	 */
	public function latest_abandoned( $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE abandoned_at IS NOT NULL ORDER BY abandoned_at DESC, id DESC LIMIT %d', self::table_of_carts(), (int) $limit ), ARRAY_A );
		return array_map( array( $this, 'decode' ), (array) $rows );
	}

	/**
	 * Carts closed since a time because their order was never paid (failed, still waiting, cancelled), with
	 * their value by currency.
	 *
	 * @since  1.0.0
	 * @param string $since UTC datetime.
	 * @return array count, amounts (currency => amount).
	 */
	public function unpaid_since( $since ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT currency, COUNT(*) AS n, SUM(total) AS amount FROM %i WHERE status = %s AND closed_at >= %s GROUP BY currency', self::table_of_carts(), Cresta_CR_Lifecycle::UNPAID, (string) $since ), ARRAY_A );
		$count   = 0;
		$amounts = array();
		foreach ( (array) $rows as $row ) {
			$currency             = '' !== (string) $row['currency'] ? (string) $row['currency'] : get_woocommerce_currency();
			$count               += (int) $row['n'];
			$amounts[ $currency ] = ( isset( $amounts[ $currency ] ) ? $amounts[ $currency ] : 0.0 ) + (float) $row['amount'];
		}
		return array(
			'count'   => $count,
			'amounts' => $amounts,
		);
	}

	/**
	 * Values of the admin filters for the fixed WHERE of query(), count_matching() and count_by_status():
	 * each filter twice, once to say whether it is on ("" = off), once to compare.
	 *
	 * @param array $args status (a state, or a list with one state), search, since.
	 * @return string[] Six values, in the order of the placeholders.
	 */
	private function filters( array $args ) {
		global $wpdb;
		$states = isset( $args['status'] ) ? array_values( array_intersect( (array) $args['status'], Cresta_CR_Lifecycle::states() ) ) : array();
		$state  = $states ? $states[0] : '';
		$search = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		$like   = '' !== $search ? '%' . $wpdb->esc_like( Cresta_CR_Token::normalize_email( $search ) ) . '%' : '';
		$since  = ! empty( $args['since'] ) ? (string) $args['since'] : '';
		return array( $state, $state, $like, $like, $since, $since );
	}

	/**
	 * Name of the carts table.
	 *
	 * @return string
	 */
	private static function table_of_carts() {
		return Cresta_CR_Install::table( 'carts' );
	}
}
