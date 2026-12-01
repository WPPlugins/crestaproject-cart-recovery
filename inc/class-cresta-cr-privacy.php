<?php
/**
 * Personal data in the WordPress privacy tools: export, erasure, and the text for the privacy policy.
 *
 * - Export (Tools → Export Personal Data), by email and by the account with that email: every cart that
 *   still holds personal data, with its products, details, dates and timeline; the do-not-contact list
 *   and the consent given with the account.
 * - Erasure (Tools → Erase Personal Data): open carts close as excluded / erased, then every cart of the
 *   person is anonymized as the daily job does after [retention] days (statistics stay true, nothing
 *   personal is left, the coupon loses the email). The consent of the account is removed. The
 *   do-not-contact list is kept, as a keyed hash: removing it would make the person reachable again.
 * - Privacy policy guide (Settings → Privacy): a suggested text that follows the settings.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal data in the WordPress privacy tools.
 */
final class Cresta_CR_Privacy {

	/**
	 * Carts per page of an export or an erasure.
	 */
	const PAGE = 20;

	/**
	 * Key of the exporter and of the eraser.
	 */
	const KEY = 'crestaproject-cart-recovery';

	/**
	 * Settings of the store.
	 *
	 * @var Cresta_CR_Settings
	 */
	private $settings;

	/**
	 * Storage of the carts.
	 *
	 * @var Cresta_CR_Carts
	 */
	private $carts;

	/**
	 * Storage of the events.
	 *
	 * @var Cresta_CR_Events
	 */
	private $events;

	/**
	 * The do-not-contact list.
	 *
	 * @var Cresta_CR_Suppressions
	 */
	private $suppressions;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings     $settings     Settings.
	 * @param Cresta_CR_Carts        $carts        Carts.
	 * @param Cresta_CR_Events       $events       Events.
	 * @param Cresta_CR_Suppressions $suppressions Do-not-contact list.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, Cresta_CR_Events $events, Cresta_CR_Suppressions $suppressions ) {
		$this->settings     = $settings;
		$this->carts        = $carts;
		$this->events       = $events;
		$this->suppressions = $suppressions;

		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'policy_content' ) );
	}

	/**
	 * Add the exporter.
	 *
	 * @since  1.0.0
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'CrestaProject Cart Recovery', 'crestaproject-cart-recovery' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @since  1.0.0
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => __( 'CrestaProject Cart Recovery', 'crestaproject-cart-recovery' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export the personal data of an email, one page of carts at a time.
	 *
	 * @since  1.0.0
	 * @param string $email Email.
	 * @param int    $page  Page, from 1.
	 * @return array data, done.
	 */
	public function export( $email, $page = 1 ) {
		$page    = max( 1, (int) $page );
		$user_id = $this->user_id( $email );
		$ids     = $this->carts->ids_of_person( $email, $user_id, self::PAGE, ( $page - 1 ) * self::PAGE );
		$items   = array();
		foreach ( $ids as $id ) {
			$cart = $this->carts->get( $id );
			if ( ! $cart ) {
				continue;
			}
			$items[] = array(
				'group_id'          => 'cresta-cr-carts',
				'group_label'       => __( 'Saved carts', 'crestaproject-cart-recovery' ),
				'group_description' => __( 'Carts saved at checkout to send reminders about orders not completed (CrestaProject Cart Recovery).', 'crestaproject-cart-recovery' ),
				'item_id'           => 'cresta-cr-cart-' . $cart['id'],
				'data'              => $this->cart_data( $cart ),
			);
		}
		if ( 1 === $page ) {
			$preferences = $this->preferences( $email, $user_id );
			if ( $preferences ) {
				$items[] = array(
					'group_id'          => 'cresta-cr-preferences',
					'group_label'       => __( 'Cart reminders', 'crestaproject-cart-recovery' ),
					'group_description' => __( 'Your choices about the reminders of abandoned carts (CrestaProject Cart Recovery).', 'crestaproject-cart-recovery' ),
					'item_id'           => 'cresta-cr-preferences',
					'data'              => $preferences,
				);
			}
		}
		return array(
			'data' => $items,
			'done' => count( $ids ) < self::PAGE,
		);
	}

	/**
	 * Erase the personal data of an email, one page of carts at a time. Erased carts no longer match,
	 * so every page reads from the start.
	 *
	 * @since  1.0.0
	 * @param string $email Email.
	 * @param int    $page  Page, from 1.
	 * @return array items_removed, items_retained, messages, done.
	 */
	public function erase( $email, $page = 1 ) {
		$page    = max( 1, (int) $page );
		$user_id = $this->user_id( $email );
		$ids     = $this->carts->ids_of_person( $email, $user_id, self::PAGE );
		$removed = false;
		foreach ( $ids as $id ) {
			$cart = $this->carts->get( $id );
			if ( ! $cart ) {
				continue;
			}
			if ( Cresta_CR_Lifecycle::is_open( $cart['status'] ) ) {
				$this->carts->move( $cart, 'exclude', array(), '', 'erased' );
			}
			$this->carts->anonymize( $id );
			$removed = true;
		}

		// A page that fails to anonymize would come back forever: stop after many.
		$done     = count( $ids ) < self::PAGE || $page >= 500;
		$retained = false;
		$messages = array();
		if ( $done ) {
			if ( $user_id && get_user_meta( $user_id, Cresta_CR_Capture::USER_OPTIN, true ) ) {
				delete_user_meta( $user_id, Cresta_CR_Capture::USER_OPTIN );
				$removed = true;
			}
			if ( $this->suppressions->rows( $email ) ) {
				$retained   = true;
				$messages[] = __( 'CrestaProject Cart Recovery keeps this email on its do-not-contact list, as a code the address cannot be read back from, so that it never receives reminders again.', 'crestaproject-cart-recovery' );
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * The suggested text for the privacy policy, in Settings → Privacy → Policy guide.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function policy_content() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'CrestaProject Cart Recovery', 'crestaproject-cart-recovery' ), wp_kses_post( $this->policy_text() ) );
		}
	}

	/**
	 * The text for the privacy policy, as it follows the settings.
	 *
	 * @since  1.0.0
	 * @return string HTML.
	 */
	public function policy_text() {
		$optin     = 'optin' === $this->settings->get( 'privacy_mode' );
		$lost      = (int) $this->settings->get( 'lost_after_days' );
		$retention = (int) $this->settings->get( 'retention_days' );

		$paragraphs = array(
			$optin
				? __( 'When you type your email address at checkout and tick the box that allows it, we save the address together with the contents of your cart, so that we can remind you by email if you do not complete your order.', 'crestaproject-cart-recovery' )
				: __( 'When you type your email address at checkout, we save it together with the contents of your cart, so that we can remind you by email if you do not complete your order. A notice under the email field says so.', 'crestaproject-cart-recovery' ),
			__( 'With the cart we save the name, phone number, country and postcode you have already typed, the language of the site and the time of your visit. We do not save your IP address.', 'crestaproject-cart-recovery' ),
			__( 'If you do not complete the order, you may receive one or more emails with a link that puts your cart back as it was, and sometimes a discount code that only your email address can use. The reminders stop as soon as you place an order. Every email has a link to unsubscribe, and "Don\'t remember me" at checkout deletes the saved cart at once.', 'crestaproject-cart-recovery' ),
			sprintf(
				/* translators: 1: days after the last reminder, 2: days after the cart is closed */
				__( 'A cart with no order counts as closed %1$d days after the last reminder. %2$d days after a cart is closed, we remove from it your email address, name, phone number and the other personal details, and keep only anonymous data (products, amounts, dates) for our statistics.', 'crestaproject-cart-recovery' ),
				$lost,
				$retention
			),
			__( 'If you unsubscribe or choose "Don\'t remember me", we keep a code computed from your email address, not the address itself, so that we never contact you again about a cart.', 'crestaproject-cart-recovery' ),
			__( 'You can ask us for a copy of these data or for their erasure, as for the other personal data we hold.', 'crestaproject-cart-recovery' ),
		);

		$html  = '<p class="privacy-policy-tutorial">' . esc_html__( 'CrestaProject Cart Recovery saves the email address and the cart of customers who start the checkout without completing the order, to send them reminders. The suggested text below follows your current settings: update your policy when you change them, and check it with your legal advisor.', 'crestaproject-cart-recovery' ) . '</p>';
		$html .= '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'crestaproject-cart-recovery' ) . ' </strong>';
		foreach ( $paragraphs as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		return $html;
	}

	/**
	 * The details of a cart, as name and value pairs.
	 *
	 * @param array $cart Cart.
	 * @return array[]
	 */
	private function cart_data( array $cart ) {
		$status   = Cresta_CR_Labels::status( $cart['status'] );
		$reason   = Cresta_CR_Labels::reason( $cart['close_reason'] );
		$customer = $cart['customer'];
		$country  = isset( $customer['country'] ) ? (string) $customer['country'] : '';
		$names    = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();

		$rows = array(
			__( 'Cart', 'crestaproject-cart-recovery' )    => '#' . $cart['id'],
			__( 'Status', 'crestaproject-cart-recovery' )  => '' !== $reason ? $status . ' (' . $reason . ')' : $status,
			__( 'Email', 'crestaproject-cart-recovery' )   => $cart['email'],
			__( 'First name', 'crestaproject-cart-recovery' ) => isset( $customer['first_name'] ) ? $customer['first_name'] : '',
			__( 'Last name', 'crestaproject-cart-recovery' ) => isset( $customer['last_name'] ) ? $customer['last_name'] : '',
			__( 'Phone', 'crestaproject-cart-recovery' )   => isset( $customer['phone'] ) ? $customer['phone'] : '',
			__( 'Country', 'crestaproject-cart-recovery' ) => isset( $names[ $country ] ) ? html_entity_decode( $names[ $country ], ENT_QUOTES, 'UTF-8' ) : $country,
			__( 'Postcode', 'crestaproject-cart-recovery' ) => isset( $customer['postcode'] ) ? $customer['postcode'] : '',
			__( 'Products', 'crestaproject-cart-recovery' ) => $this->lines( $cart['contents'] ),
			__( 'Total', 'crestaproject-cart-recovery' )   => Cresta_CR_Messages::plain_price( $cart['total'], '' !== (string) $cart['currency'] ? $cart['currency'] : get_woocommerce_currency() ),
			__( 'Language', 'crestaproject-cart-recovery' ) => $cart['locale'],
			__( 'How it was saved', 'crestaproject-cart-recovery' ) => '' !== (string) $cart['consent'] ? Cresta_CR_Labels::consent( $cart['consent'] ) : '',
			__( 'Saved on', 'crestaproject-cart-recovery' ) => Cresta_CR_Labels::date( $cart['created_at'] ),
			__( 'Last activity', 'crestaproject-cart-recovery' ) => Cresta_CR_Labels::date( $cart['updated_at'] ),
			__( 'Abandoned on', 'crestaproject-cart-recovery' ) => Cresta_CR_Labels::date( $cart['abandoned_at'] ),
			__( 'Closed on', 'crestaproject-cart-recovery' ) => Cresta_CR_Labels::date( $cart['closed_at'] ),
			__( 'Coupon', 'crestaproject-cart-recovery' )  => $cart['coupon_code'],
			__( 'Order', 'crestaproject-cart-recovery' )   => $cart['order_id'] ? '#' . $cart['order_id'] : '',
			__( 'History', 'crestaproject-cart-recovery' ) => $this->history( $cart['id'] ),
		);
		/**
		 * Filters the details of a cart in the export of personal data (an add-on adds the fields it saves).
		 *
		 * @since 1.0.0
		 * @param array $rows Name => plain text value; empty values are left out.
		 * @param array $cart Cart.
		 */
		$rows = (array) apply_filters( 'cresta_cr_export_cart_data', $rows, $cart );
		$data = array();
		foreach ( $rows as $name => $value ) {
			if ( '' !== trim( (string) $value ) ) {
				$data[] = array(
					'name'  => $name,
					'value' => (string) $value,
				);
			}
		}
		return $data;
	}

	/**
	 * Products of a cart: name × quantity, with the extra data a customer typed (an engraving).
	 *
	 * @param array $lines Stored lines.
	 * @return string
	 */
	private function lines( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$name  = isset( $line['name'] ) && '' !== $line['name'] ? $line['name'] : '#' . ( isset( $line['product_id'] ) ? (int) $line['product_id'] : 0 );
			$text  = $name . ' × ' . ( isset( $line['quantity'] ) ? $line['quantity'] : 1 );
			$extra = array();
			foreach ( isset( $line['item_data'] ) && is_array( $line['item_data'] ) ? $line['item_data'] : array() as $key => $value ) {
				$extra[] = $key . ': ' . ( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) );
			}
			$out[] = $text . ( $extra ? ' (' . implode( ', ', $extra ) . ')' : '' );
		}
		return implode( '; ', $out );
	}

	/**
	 * Timeline of a cart: date and what happened, the subject of each reminder sent.
	 *
	 * @param int $cart_id Cart.
	 * @return string
	 */
	private function history( $cart_id ) {
		$out = array();
		foreach ( $this->events->for_cart( $cart_id ) as $event ) {
			$text = Cresta_CR_Labels::date( $event['created_at'] ) . ' — ' . Cresta_CR_Labels::event( $event['type'] );
			if ( 'sent' === $event['type'] && ! empty( $event['data']['subject'] ) && is_string( $event['data']['subject'] ) ) {
				$text .= ': ' . $event['data']['subject'];
			}
			$out[] = $text;
		}
		return implode( '; ', $out );
	}

	/**
	 * Do-not-contact list and consent of the account, as name and value pairs.
	 *
	 * @param string $email   Email.
	 * @param int    $user_id Account, 0 when none.
	 * @return array[]
	 */
	private function preferences( $email, $user_id ) {
		$data = array();
		foreach ( $this->suppressions->rows( $email ) as $row ) {
			$data[] = array(
				'name'  => __( 'No reminders', 'crestaproject-cart-recovery' ),
				'value' => sprintf(
					/* translators: 1: date, 2: the reason, such as Unsubscribed */
					__( 'Since %1$s (%2$s)', 'crestaproject-cart-recovery' ),
					Cresta_CR_Labels::date( $row['created_at'] ),
					Cresta_CR_Labels::reason( $row['reason'] )
				),
			);
		}
		if ( $user_id && get_user_meta( $user_id, Cresta_CR_Capture::USER_OPTIN, true ) ) {
			$data[] = array(
				'name'  => __( 'Consent to save the cart', 'crestaproject-cart-recovery' ),
				'value' => __( 'Given with your account', 'crestaproject-cart-recovery' ),
			);
		}
		return $data;
	}

	/**
	 * The account with an email.
	 *
	 * @param string $email Email.
	 * @return int 0 when none.
	 */
	private function user_id( $email ) {
		$user = is_email( $email ) ? get_user_by( 'email', $email ) : false;
		return $user ? (int) $user->ID : 0;
	}
}
