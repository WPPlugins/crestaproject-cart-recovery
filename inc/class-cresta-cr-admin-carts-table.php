<?php
/**
 * Table of the carts on the admin screen.
 *
 * A GET form, like the lists of WordPress: search, state, period and bulk actions travel in the
 * address, and the bulk actions carry the nonce of the table (bulk-carts).
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Table of the carts.
 */
final class Cresta_CR_Admin_Carts_Table extends WP_List_Table {

	const PER_PAGE = 20;

	/**
	 * Admin screen.
	 *
	 * @var Cresta_CR_Admin
	 */
	private $admin;

	/**
	 * Storage of the carts.
	 *
	 * @var Cresta_CR_Carts
	 */
	private $carts;

	/**
	 * Filters of the list: status, search, since, and the period they come from.
	 *
	 * @var array
	 */
	private $filters;

	/**
	 * Build the table.
	 *
	 * @param Cresta_CR_Admin $admin   Admin screen.
	 * @param Cresta_CR_Carts $carts   Carts.
	 * @param array           $filters status, search, since, period.
	 */
	public function __construct( Cresta_CR_Admin $admin, Cresta_CR_Carts $carts, array $filters ) {
		parent::__construct(
			array(
				'singular' => 'cart',
				'plural'   => 'carts',
				'ajax'     => false,
			)
		);
		$this->admin   = $admin;
		$this->carts   = $carts;
		$this->filters = $filters;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'products' => __( 'Products', 'crestaproject-cart-recovery' ),
			'total'    => __( 'Value', 'crestaproject-cart-recovery' ),
			'status'   => __( 'Status', 'crestaproject-cart-recovery' ),
			'activity' => __( 'Last activity', 'crestaproject-cart-recovery' ),
			'next'     => __( 'Next', 'crestaproject-cart-recovery' ),
		);
		/**
		 * Filters the columns of the list of the carts, after the customer: an add-on adds its own and
		 * fills them with cresta_cr_carts_column.
		 *
		 * @since 1.0.0
		 * @param array $columns Key => title.
		 */
		$columns = (array) apply_filters( 'cresta_cr_carts_columns', $columns );
		unset( $columns['cb'], $columns['customer'] );
		return array_merge(
			array(
				'cb'       => '<input type="checkbox">',
				'customer' => __( 'Customer', 'crestaproject-cart-recovery' ),
			),
			array_map( 'strval', $columns )
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'total'    => array( 'total', true ),
			'activity' => array( 'updated_at', true ),
		);
	}

	/**
	 * Load the carts of the page.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only sorts the list.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'updated_at';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		// phpcs:enable
		$args        = array(
			'status' => '' !== $this->filters['status'] ? array( $this->filters['status'] ) : array(),
			'search' => $this->filters['search'],
			'since'  => $this->filters['since'],
		);
		$total       = $this->carts->count_matching( $args );
		$this->items = $this->carts->query(
			array_merge(
				$args,
				array(
					'orderby' => $orderby,
					'order'   => $order,
					'limit'   => self::PER_PAGE,
					'offset'  => ( $this->get_pagenum() - 1 ) * self::PER_PAGE,
				)
			)
		);
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'customer' );
	}

	/**
	 * Links to filter by state, with counts in the period and search of the list.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts = $this->carts->count_by_status(
			array(
				'search' => $this->filters['search'],
				'since'  => $this->filters['since'],
			)
		);
		$base   = array_filter(
			array(
				'period' => $this->filters['period'],
				's'      => $this->filters['search'],
			)
		);
		$views  = array(
			'all' => sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( Cresta_CR_Admin::url( $base ) ),
				'' === $this->filters['status'] ? ' class="current" aria-current="page"' : '',
				esc_html__( 'All', 'crestaproject-cart-recovery' ),
				esc_html( number_format_i18n( array_sum( $counts ) ) )
			),
		);
		foreach ( Cresta_CR_Lifecycle::states() as $state ) {
			if ( empty( $counts[ $state ] ) && $state !== $this->filters['status'] ) {
				continue;
			}
			$views[ $state ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( Cresta_CR_Admin::url( array_merge( $base, array( 'status' => $state ) ) ) ),
				$state === $this->filters['status'] ? ' class="current" aria-current="page"' : '',
				esc_html( Cresta_CR_Labels::status( $state ) ),
				esc_html( number_format_i18n( isset( $counts[ $state ] ) ? $counts[ $state ] : 0 ) )
			);
		}
		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'bulk_exclude' => __( 'Exclude', 'crestaproject-cart-recovery' ),
			'bulk_delete'  => __( 'Delete', 'crestaproject-cart-recovery' ),
		);
	}

	/**
	 * Message of an empty list.
	 *
	 * @return void
	 */
	public function no_items() {
		if ( '' !== $this->filters['status'] || '' !== $this->filters['search'] ) {
			esc_html_e( 'No carts match these filters.', 'crestaproject-cart-recovery' );
			return;
		}
		esc_html_e( 'No carts in this period.', 'crestaproject-cart-recovery' );
	}

	/**
	 * Checkbox.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="cresta-cr-cb-%1$d">%2$s</label><input type="checkbox" id="cresta-cr-cb-%1$d" name="cart_ids[]" value="%1$d">',
			$item['id'],
			/* translators: %d: number of the cart */
			esc_html( sprintf( __( 'Select cart #%d', 'crestaproject-cart-recovery' ), $item['id'] ) )
		);
	}

	/**
	 * Email and name, with the row actions.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_customer( $item ) {
		$url     = Cresta_CR_Admin::cart_url( $item['id'] );
		$actions = array(
			'view' => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'View', 'crestaproject-cart-recovery' ) ),
		);
		if ( Cresta_CR_Lifecycle::is_open( $item['status'] ) ) {
			// The key is only the class of the link: not "exclude", which Plugin Check takes for a query of posts.
			$actions['exclude_cart'] = $this->action_link( 'exclude', $item['id'], __( 'Exclude', 'crestaproject-cart-recovery' ) );
		}
		$actions['delete'] = $this->action_link( 'delete', $item['id'], __( 'Delete', 'crestaproject-cart-recovery' ), __( 'Delete this cart and its history? This cannot be undone.', 'crestaproject-cart-recovery' ) );

		$name  = trim( ( isset( $item['customer']['first_name'] ) ? $item['customer']['first_name'] : '' ) . ' ' . ( isset( $item['customer']['last_name'] ) ? $item['customer']['last_name'] : '' ) );
		$email = '' !== $item['email'] ? $item['email'] : __( 'Personal data removed', 'crestaproject-cart-recovery' );
		return sprintf(
			'<strong><a class="row-title" href="%1$s">%2$s</a></strong><span class="cresta-cr-muted">#%3$d%4$s</span>%5$s',
			esc_url( $url ),
			esc_html( $email ),
			$item['id'],
			'' !== $name ? ' · ' . esc_html( $name ) : '',
			$this->row_actions( $actions )
		);
	}

	/**
	 * Products: the first two, then how many more.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_products( $item ) {
		$names = array();
		foreach ( $item['contents'] as $line ) {
			if ( is_array( $line ) ) {
				$names[] = ( isset( $line['name'] ) && '' !== $line['name'] ? $line['name'] : '#' . ( isset( $line['product_id'] ) ? (int) $line['product_id'] : 0 ) ) . ' × ' . ( isset( $line['quantity'] ) ? (float) $line['quantity'] : 1 );
			}
		}
		if ( ! $names ) {
			return '—';
		}
		$more = count( $names ) - 2;
		$text = esc_html( implode( ', ', array_slice( $names, 0, 2 ) ) );
		if ( $more > 0 ) {
			/* translators: %d: number of other products */
			$text .= ' <span class="cresta-cr-muted">' . esc_html( sprintf( _n( '+ %d more', '+ %d more', $more, 'crestaproject-cart-recovery' ), $more ) ) . '</span>';
		}
		return $text;
	}

	/**
	 * Value of the cart, and what the order cost when there is one.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_total( $item ) {
		$out = wp_kses_post( wc_price( $item['total'], array( 'currency' => $this->currency( $item ) ) ) );
		if ( null !== $item['order_total'] ) {
			/* translators: %s: amount of the order */
			$out .= '<span class="cresta-cr-muted">' . wp_kses_post( sprintf( __( 'Order: %s', 'crestaproject-cart-recovery' ), wc_price( $item['order_total'], array( 'currency' => $this->currency( $item ) ) ) ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * State as a pill, with the reason of a closed cart.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_status( $item ) {
		$reason = Cresta_CR_Labels::reason( $item['close_reason'] );
		return Cresta_CR_Admin::status_pill( $item['status'] ) . ( '' !== $reason ? '<span class="cresta-cr-muted">' . esc_html( $reason ) . '</span>' : '' );
	}

	/**
	 * Last activity, as time ago.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_activity( $item ) {
		return Cresta_CR_Admin::relative_time( $item['updated_at'] );
	}

	/**
	 * What comes next for the cart.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	protected function column_next( $item ) {
		return esc_html( $this->admin->next_text( $item, true ) );
	}

	/**
	 * A column added with cresta_cr_carts_columns.
	 *
	 * @param array  $item        Cart.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		/**
		 * Filters the content of a column added to the list of the carts.
		 *
		 * @since 1.0.0
		 * @param string $html        HTML of the cell, "" by default.
		 * @param string $column_name Column.
		 * @param array  $item        Cart.
		 */
		return wp_kses_post( (string) apply_filters( 'cresta_cr_carts_column', '', $column_name, $item ) );
	}

	/**
	 * Currency of a cart, the store one when missing.
	 *
	 * @param array $item Cart.
	 * @return string
	 */
	private function currency( array $item ) {
		return '' !== (string) $item['currency'] ? $item['currency'] : get_woocommerce_currency();
	}

	/**
	 * Row action link with its nonce.
	 *
	 * @param string $action  Action.
	 * @param int    $id      Cart.
	 * @param string $label   Link text.
	 * @param string $confirm Question asked before following the link, if any.
	 * @return string
	 */
	private function action_link( $action, $id, $label, $confirm = '' ) {
		$url = wp_nonce_url(
			Cresta_CR_Admin::url(
				array(
					'do'   => $action,
					'cart' => $id,
				)
			),
			'cresta_cr_' . $action . '_' . $id
		);
		return sprintf(
			'<a href="%1$s"%2$s>%3$s</a>',
			esc_url( $url ),
			$confirm ? ' data-cresta-cr-confirm="' . esc_attr( $confirm ) . '"' : '',
			esc_html( $label )
		);
	}
}
