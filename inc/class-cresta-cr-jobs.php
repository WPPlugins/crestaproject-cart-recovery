<?php
/**
 * The scheduled work: carts become abandoned, receive their messages, end as lost; orders never paid
 * close their carts; old carts lose their personal data.
 *
 * One recurring Action Scheduler job every 5 minutes does the cart work, reading from each cart when
 * it is due (next_at). There is no job per message: deactivating the plugin loses nothing, editing a
 * flow counts at once for the carts in it, and two runs never handle the same cart (claim()).
 * A daily job removes personal data from carts closed long ago.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The scheduled work.
 */
final class Cresta_CR_Jobs {

	const GROUP = 'cresta-cr';
	const TICK  = 'cresta_cr_tick';
	const DAILY = 'cresta_cr_daily';

	/**
	 * Minutes between two runs of the cart job.
	 */
	const TICK_MINUTES = 5;

	/**
	 * Carts made abandoned, and carts handled, per run. With more waiting, another run follows at once.
	 */
	const ABANDON_BATCH = 100;
	const DUE_BATCH     = 50;

	/**
	 * How long a run keeps a cart to itself, in seconds.
	 */
	const CLAIM_SECONDS = 600;

	/**
	 * A failed message is tried again after this many minutes, up to MAX_ATTEMPTS times, then skipped.
	 */
	const RETRY_MINUTES = 60;
	const MAX_ATTEMPTS  = 3;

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
	 * Storage of the flows.
	 *
	 * @var Cresta_CR_Flows
	 */
	private $flows;

	/**
	 * Suppression list.
	 *
	 * @var Cresta_CR_Suppressions
	 */
	private $suppressions;

	/**
	 * Rules of the store.
	 *
	 * @var Cresta_CR_Rules
	 */
	private $rules;

	/**
	 * Orders as seen by the carts.
	 *
	 * @var Cresta_CR_Orders
	 */
	private $orders;

	/**
	 * Hook in.
	 *
	 * @since 1.0.0
	 * @param Cresta_CR_Settings     $settings     Settings.
	 * @param Cresta_CR_Carts        $carts        Carts.
	 * @param Cresta_CR_Events       $events       Events.
	 * @param Cresta_CR_Flows        $flows        Flows.
	 * @param Cresta_CR_Suppressions $suppressions Suppression list.
	 * @param Cresta_CR_Rules        $rules        Rules of the store.
	 * @param Cresta_CR_Orders       $orders       Orders.
	 */
	public function __construct( Cresta_CR_Settings $settings, Cresta_CR_Carts $carts, Cresta_CR_Events $events, Cresta_CR_Flows $flows, Cresta_CR_Suppressions $suppressions, Cresta_CR_Rules $rules, Cresta_CR_Orders $orders ) {
		$this->settings     = $settings;
		$this->carts        = $carts;
		$this->events       = $events;
		$this->flows        = $flows;
		$this->suppressions = $suppressions;
		$this->rules        = $rules;
		$this->orders       = $orders;

		add_action( self::TICK, array( $this, 'tick' ) );
		add_action( self::DAILY, array( $this, 'daily' ) );
		add_action( 'init', array( $this, 'ensure_scheduled' ), 20 );
	}

	/**
	 * Schedule the two recurring jobs when they are missing. Checked at most once an hour.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function ensure_scheduled() {
		if ( get_transient( Cresta_CR_Install::JOBS_CHECKED ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::TICK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time(), self::TICK_MINUTES * MINUTE_IN_SECONDS, self::TICK, array(), self::GROUP );
		}
		if ( ! as_has_scheduled_action( self::DAILY, array(), self::GROUP ) ) {
			as_schedule_recurring_action( strtotime( 'tomorrow 03:00 UTC' ), DAY_IN_SECONDS, self::DAILY, array(), self::GROUP );
		}
		set_transient( Cresta_CR_Install::JOBS_CHECKED, 1, HOUR_IN_SECONDS );
	}

	/**
	 * The cart job: abandon the idle carts, handle the carts that are due, close the orders never paid.
	 *
	 * @since  1.0.0
	 * @param int|null $now Current time; tests pass their own. Action Scheduler passes nothing, or "more".
	 * @return array abandoned, handled and settled: how many carts.
	 */
	public function tick( $now = null ) {
		$now = is_int( $now ) ? $now : time();
		if ( ! $this->settings->get( 'enabled' ) ) {
			return array(
				'abandoned' => 0,
				'handled'   => 0,
				'settled'   => 0,
			);
		}
		$abandoned = $this->abandon( $now );
		$handled   = 0;
		foreach ( $this->carts->ids_due( Cresta_CR_Carts::now( $now ), self::DUE_BATCH ) as $id ) {
			$this->handle( $id, $now );
			++$handled;
		}
		$settled = $this->settle_unpaid( $now );

		// More work waiting: the next run starts now instead of in 5 minutes.
		if ( ( self::ABANDON_BATCH === $abandoned || self::DUE_BATCH === $handled || self::DUE_BATCH === $settled ) && function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( self::TICK, array( 'more' ), self::GROUP ) ) {
			as_enqueue_async_action( self::TICK, array( 'more' ), self::GROUP );
		}
		return array(
			'abandoned' => $abandoned,
			'handled'   => $handled,
			'settled'   => $settled,
		);
	}

	/**
	 * The daily job: personal data removed from carts closed more than [retention] days ago.
	 * Runs even while the plugin is not capturing: the data it already holds still has a deadline.
	 *
	 * @since  1.0.0
	 * @param int|null $now Current time; tests pass their own.
	 * @return int Carts anonymized.
	 */
	public function daily( $now = null ) {
		$now    = is_int( $now ) ? $now : time();
		$before = Cresta_CR_Carts::now( $now - (int) $this->settings->get( 'retention_days' ) * DAY_IN_SECONDS );
		$count  = 0;
		foreach ( $this->carts->ids_to_anonymize( $before, 500 ) as $id ) {
			$this->carts->anonymize( $id );
			++$count;
		}
		/**
		 * Fires after the daily work of the plugin, for more daily work (the coupons expired long ago).
		 *
		 * @since 1.0.0
		 * @param int $now Current time.
		 */
		do_action( 'cresta_cr_daily_work', $now );
		return $count;
	}

	/**
	 * The channels that deliver messages, by key.
	 *
	 * @since  1.0.0
	 * @return Cresta_CR_Channel[]
	 */
	public function channels() {
		/**
		 * Filters the channels of the messages. The free plugin adds email; the Pro adds SMS and WhatsApp.
		 *
		 * @since 1.0.0
		 * @param Cresta_CR_Channel[] $channels Key => channel.
		 */
		$channels = apply_filters( 'cresta_cr_channels', array() );
		$valid    = array();
		foreach ( is_array( $channels ) ? $channels : array() as $channel ) {
			if ( $channel instanceof Cresta_CR_Channel ) {
				$valid[ $channel->key() ] = $channel;
			}
		}
		return $valid;
	}

	/**
	 * Active carts idle for [abandon_after] minutes become abandoned. The moment of the abandonment is
	 * the last activity plus that time, even if the job runs later: delays count from there.
	 *
	 * @param int $now Current time.
	 * @return int Carts looked at.
	 */
	private function abandon( $now ) {
		$idle = (int) $this->settings->get( 'abandon_after' ) * MINUTE_IN_SECONDS;
		$ids  = $this->carts->ids_to_abandon( Cresta_CR_Carts::now( $now - $idle ), self::ABANDON_BATCH );
		foreach ( $ids as $id ) {
			$cart = $this->carts->get( $id );
			if ( ! $cart || Cresta_CR_Lifecycle::ACTIVE !== $cart['status'] || $this->stopped( $cart, $now ) ) {
				continue;
			}
			$flow         = $this->flows->for_cart( $cart, 'cart' );
			$abandoned_at = min( $now, (int) Cresta_CR_Carts::timestamp( $cart['updated_at'] ) + $idle );
			$state        = $this->carts->move(
				$cart,
				'abandon',
				array(
					'abandoned_at' => Cresta_CR_Carts::now( $abandoned_at ),
					'flow_id'      => $flow ? $flow['id'] : 0,
					'next_at'      => Cresta_CR_Carts::now( $now ),
				),
				'',
				'',
				$now
			);
			if ( $state ) {
				$this->events->add( $id, 'abandoned', array( 'flow' => $flow ? $flow['id'] : 0 ) );
				/**
				 * Fires when a cart becomes abandoned.
				 *
				 * @since 1.0.0
				 * @param int $cart_id Cart.
				 */
				do_action( 'cresta_cr_cart_abandoned', $id );
			}
		}
		return count( $ids );
	}

	/**
	 * Send the next message of a cart now, without waiting for its delay: "Send now" on the card of the
	 * cart. The same checks as the job apply (the email may have ordered or unsubscribed meanwhile), and
	 * the following messages keep their distance from this one.
	 *
	 * @since  1.0.0
	 * @param int      $id  Cart.
	 * @param int|null $now Current time; tests pass their own.
	 * @return string sent, failed, stopped (the cart closed), none (no message left), busy (a run of the
	 *                job has it), not_allowed (not abandoned, or an order is waiting), not_production (the site
	 *                does not send: Cresta_CR_Environment).
	 */
	public function send_now( $id, $now = null ) {
		$now  = is_int( $now ) ? $now : time();
		$cart = $this->carts->get( $id );
		if ( ! $cart || ! Cresta_CR_Lifecycle::can_send( $cart['status'] ) || $cart['order_id'] ) {
			return 'not_allowed';
		}
		if ( ! Cresta_CR_Environment::can_send() ) {
			return 'not_production';
		}
		return $this->handle( $id, $now, true );
	}

	/**
	 * The next message of a cart: step and time, null when none is left. For the card of the cart.
	 *
	 * @since  1.0.0
	 * @param array $cart Cart.
	 * @return array|null step, at, due (see Cresta_CR_Schedule::next()).
	 */
	public function next_message( array $cart ) {
		if ( ! Cresta_CR_Lifecycle::can_send( $cart['status'] ) || $cart['order_id'] ) {
			return null;
		}
		$flow  = $cart['flow_id'] ? $this->flows->get( $cart['flow_id'] ) : null;
		$steps = $flow && Cresta_CR_Flows::STATUS_ACTIVE === $flow['status'] ? $flow['steps'] : array();
		$next  = Cresta_CR_Schedule::next( (int) Cresta_CR_Carts::timestamp( $cart['abandoned_at'] ), $steps, $this->history( $cart['id'] )['done'], time() );
		if ( null === $next ) {
			return null;
		}
		$at = self::send_at( $next['at'], $cart, $next['step'], $flow );
		if ( $at > $next['at'] ) {
			// Moved later by an add-on: that is when it goes out, and when the card says it does.
			$next['at']  = $at;
			$next['due'] = $at;
		}
		return $next;
	}

	/**
	 * When the message of a step may go out: an add-on can move it later (the Pro keeps the night quiet),
	 * never earlier. The next messages keep their distance from the time it really goes out.
	 * "Send now" does not ask: the store sends at once.
	 *
	 * @since  1.0.0
	 * @param int        $at   When it would go out.
	 * @param array      $cart Cart.
	 * @param array      $step Step of the flow.
	 * @param array|null $flow Flow.
	 * @return int
	 */
	public static function send_at( $at, array $cart, array $step, $flow ) {
		/**
		 * Filters when the message of a step goes out for a cart. A time before the one passed in counts
		 * as that one.
		 *
		 * @since 1.0.0
		 * @param int   $at   When it would go out (timestamp).
		 * @param array $cart Cart.
		 * @param array $step Step of the flow.
		 * @param array $flow Flow.
		 */
		$later = apply_filters( 'cresta_cr_send_at', (int) $at, $cart, $step, (array) $flow );
		return is_numeric( $later ) ? max( (int) $at, (int) $later ) : (int) $at;
	}

	/**
	 * Handle a cart that is due: stop it, send its next message, or mark it lost.
	 *
	 * @param int  $id    Cart.
	 * @param int  $now   Current time.
	 * @param bool $force Send the next message even if its time has not come (send_now()).
	 * @return string What happened: see send_now(); "waiting" when the next message is later.
	 */
	private function handle( $id, $now, $force = false ) {
		$cart = $this->carts->get( $id );
		if ( ! $cart || ! Cresta_CR_Lifecycle::can_send( $cart['status'] ) ) {
			return 'not_allowed';
		}
		if ( ! $this->carts->claim( $id, $cart['next_at'], Cresta_CR_Carts::now( $now + self::CLAIM_SECONDS ) ) ) {
			return 'busy';
		}
		if ( $this->stopped( $cart, $now ) ) {
			return 'stopped';
		}

		$flow      = $cart['flow_id'] ? $this->flows->get( $cart['flow_id'] ) : null;
		$steps     = $flow && Cresta_CR_Flows::STATUS_ACTIVE === $flow['status'] ? $flow['steps'] : array();
		$history   = $this->history( $id );
		$abandoned = (int) Cresta_CR_Carts::timestamp( $cart['abandoned_at'] );
		$next      = Cresta_CR_Schedule::next( $abandoned, $steps, $history['done'], $now );

		if ( null === $next ) {
			$this->wait_or_lose( $cart, $abandoned, $history['done'], $now );
			return 'none';
		}
		if ( ! $force ) {
			$next['at'] = self::send_at( $next['at'], $cart, $next['step'], $flow );
		}
		if ( $next['at'] > $now && ! $force ) {
			$this->carts->update( $id, array( 'next_at' => Cresta_CR_Carts::now( $next['at'] ) ) );
			return 'waiting';
		}
		if ( ! $this->rules->purchasable( $cart ) ) {
			$this->carts->move( $cart, 'expire', array(), '', 'unavailable', $now );
			return 'stopped';
		}

		$step = $next['step'];
		// A site that does not send (staging, development, local): the step passes without a message, at the
		// same time as on the live store, so the carts keep their path (same moment of "lost", same chances to
		// come back on their own) and nothing is left to send later.
		$pass = Cresta_CR_Environment::can_send() ? '' : Cresta_CR_Environment::SKIPPED;
		if ( '' !== $pass ) {
			$this->events->add(
				$id,
				'skipped',
				array(
					'delay'  => (int) $step['delay_minutes'],
					'at'     => $now,
					'reason' => $pass,
				),
				$step['id'],
				$step['channel']
			);
			$history['done'][] = array(
				'step_id' => $step['id'],
				'delay'   => (int) $step['delay_minutes'],
				'at'      => $now,
			);

			$after = Cresta_CR_Schedule::next( $abandoned, $steps, $history['done'], $now );
			if ( null === $after ) {
				$this->wait_or_lose( $cart, $abandoned, $history['done'], $now );
			} else {
				$this->carts->update( $id, array( 'next_at' => Cresta_CR_Carts::now( self::send_at( $after['at'], $cart, $after['step'], $flow ) ) ) );
			}
			return 'held';
		}
		/**
		 * Filters the step about to go out for this cart: an add-on changes it for this send only (the Pro
		 * leaves the coupon out for a customer who already clicked a link).
		 *
		 * @since 1.0.0
		 * @param array $step Step of the flow.
		 * @param array $cart Cart.
		 * @param array $flow Flow.
		 */
		$filtered = apply_filters( 'cresta_cr_send_step', $step, $cart, (array) $flow );
		$step     = is_array( $filtered ) && isset( $filtered['id'] ) && $filtered['id'] === $step['id'] ? $filtered : $step;
		/**
		 * Fires before the message of a step goes out: the coupon of the cart is created here when the
		 * step carries it. The cart is read again afterwards.
		 *
		 * @since 1.0.0
		 * @param int   $cart_id Cart.
		 * @param array $step    Step of the flow.
		 * @param array $flow    Flow.
		 */
		do_action( 'cresta_cr_before_send', $id, $step, $flow );
		$cart   = $this->carts->get( $id );
		$result = $cart ? $this->deliver( $cart, $step, $flow ) : array(
			'ok'    => false,
			'error' => 'no_cart',
			'data'  => array(),
		);
		if ( ! $cart ) {
			return 'stopped';
		}
		if ( $result['ok'] ) {
			$this->events->add(
				$id,
				'sent',
				array_merge(
					$result['data'],
					array(
						'delay' => (int) $step['delay_minutes'],
						'at'    => $now,
					)
				),
				$step['id'],
				$step['channel']
			);
			$this->carts->move( $cart, 'send' );
			$history['done'][] = array(
				'step_id' => $step['id'],
				'delay'   => (int) $step['delay_minutes'],
				'at'      => $now,
			);
			/**
			 * Fires after a message went out.
			 *
			 * @since 1.0.0
			 * @param int   $cart_id Cart.
			 * @param array $step    Step of the flow.
			 * @param array $flow    Flow.
			 */
			do_action( 'cresta_cr_message_sent', $id, $step, $flow );
		} else {
			$this->events->add( $id, 'send_failed', array( 'error' => $result['error'] ), $step['id'], $step['channel'] );
			$attempts = ( isset( $history['failures'][ $step['id'] ] ) ? $history['failures'][ $step['id'] ] : 0 ) + 1;
			if ( $attempts < self::MAX_ATTEMPTS ) {
				$this->carts->update( $id, array( 'next_at' => Cresta_CR_Carts::now( $now + self::RETRY_MINUTES * MINUTE_IN_SECONDS ) ) );
				return 'failed';
			}
			// Given up: the step is skipped, the sequence goes on.
			$this->events->add(
				$id,
				'skipped',
				array(
					'delay'  => (int) $step['delay_minutes'],
					'at'     => $now,
					'reason' => 'failed',
				),
				$step['id'],
				$step['channel']
			);
			$history['done'][] = array(
				'step_id' => $step['id'],
				'delay'   => (int) $step['delay_minutes'],
				'at'      => $now,
			);
		}

		$after = Cresta_CR_Schedule::next( $abandoned, $steps, $history['done'], $now );
		if ( null === $after ) {
			$this->wait_or_lose( $this->carts->get( $id ), $abandoned, $history['done'], $now );
		} else {
			$this->carts->update( $id, array( 'next_at' => Cresta_CR_Carts::now( self::send_at( $after['at'], $cart, $after['step'], $flow ) ) ) );
		}
		return $result['ok'] ? 'sent' : 'failed';
	}

	/**
	 * Carts whose order is still not paid [unpaid_after] minutes after it was placed: the order closes
	 * them (unpaid, or paid if the change of status went unseen).
	 *
	 * @param int $now Current time.
	 * @return int Carts looked at.
	 */
	private function settle_unpaid( $now ) {
		$ids = $this->carts->ids_awaiting_payment( Cresta_CR_Carts::now( $now ), self::DUE_BATCH );
		foreach ( $ids as $id ) {
			$cart = $this->carts->get( $id );
			if ( ! $cart || ! $cart['order_id'] || ! $this->carts->claim( $id, $cart['next_at'], Cresta_CR_Carts::now( $now + self::CLAIM_SECONDS ) ) ) {
				continue;
			}
			$this->orders->settle( $cart, wc_get_order( $cart['order_id'] ), $now );
		}
		return count( $ids );
	}

	/**
	 * Nothing left to send: the cart counts as lost [lost_after_days] after the last message (or the
	 * abandonment, when none went out). Until then the job looks at it again at that moment.
	 *
	 * @param array|null $cart      Cart.
	 * @param int        $abandoned Moment of the abandonment.
	 * @param array      $done      Messages sent or skipped.
	 * @param int        $now       Current time.
	 * @return void
	 */
	private function wait_or_lose( $cart, $abandoned, array $done, $now ) {
		if ( ! $cart ) {
			return;
		}
		$last    = Cresta_CR_Schedule::last_sent_at( $done );
		$lost_at = Cresta_CR_Schedule::lost_at( null === $last ? $abandoned : $last, (int) $this->settings->get( 'lost_after_days' ) );
		if ( $now >= $lost_at ) {
			$this->carts->move( $cart, 'expire', array(), '', '', $now );
			return;
		}
		$this->carts->update( $cart['id'], array( 'next_at' => Cresta_CR_Carts::now( $lost_at ) ) );
	}

	/**
	 * Close the cart if something stops it: the email was suppressed, the customer ordered (another
	 * device, the phone, the admin), a rule of the store excludes it, or another plugin says so.
	 *
	 * @param array $cart Cart.
	 * @param int   $now  Current time.
	 * @return bool Whether it was stopped.
	 */
	private function stopped( array $cart, $now ) {
		if ( $this->suppressions->contains( $cart['email'] ) ) {
			$this->carts->move( $cart, 'exclude', array(), '', 'unsubscribed', $now );
			return true;
		}
		$order = $this->orders->paid_since( $cart['email'], (int) Cresta_CR_Carts::timestamp( $cart['created_at'] ) );
		if ( $order ) {
			$this->carts->move( $cart, 'paid', Cresta_CR_Orders::paid_columns( $order ), $this->orders->outcome( $cart, $order ), $this->orders->paid_reason( $cart, $order ), $now );
			return true;
		}
		/**
		 * Filters whether a cart may go on: become abandoned, receive its next message.
		 *
		 * @since 1.0.0
		 * @param bool  $go   Whether it goes on.
		 * @param array $cart Cart.
		 */
		if ( $this->rules->excluded( $cart ) || ! apply_filters( 'cresta_cr_should_send', true, $cart ) ) {
			$this->carts->move( $cart, 'exclude', array(), '', 'rule', $now );
			return true;
		}
		return false;
	}

	/**
	 * Messages already handled for a cart (sent, or skipped after failing), and failures by step.
	 *
	 * @param int $id Cart.
	 * @return array done (as Cresta_CR_Schedule wants them), failures (step id => count).
	 */
	private function history( $id ) {
		$done     = array();
		$failures = array();
		foreach ( $this->events->for_cart( $id ) as $event ) {
			if ( 'sent' === $event['type'] || 'skipped' === $event['type'] ) {
				$done[] = array(
					'step_id' => $event['step_id'],
					'delay'   => isset( $event['data']['delay'] ) ? (int) $event['data']['delay'] : 0,
					'at'      => isset( $event['data']['at'] ) ? (int) $event['data']['at'] : (int) Cresta_CR_Carts::timestamp( $event['created_at'] ),
				);
			} elseif ( 'send_failed' === $event['type'] ) {
				$failures[ $event['step_id'] ] = ( isset( $failures[ $event['step_id'] ] ) ? $failures[ $event['step_id'] ] : 0 ) + 1;
			}
		}
		return array(
			'done'     => $done,
			'failures' => $failures,
		);
	}

	/**
	 * Hand a message to its channel.
	 *
	 * @param array      $cart Cart.
	 * @param array      $step Step.
	 * @param array|null $flow Flow.
	 * @return array ok, error, data.
	 */
	private function deliver( array $cart, array $step, $flow ) {
		$channels = $this->channels();
		if ( ! isset( $channels[ $step['channel'] ] ) ) {
			return array(
				'ok'    => false,
				'error' => 'no_channel',
				'data'  => array(),
			);
		}
		try {
			$result = $channels[ $step['channel'] ]->send( $cart, $step, (array) $flow );
		} catch ( Throwable $e ) {
			$result = array(
				'ok'    => false,
				'error' => $e->getMessage(),
			);
		}
		return array(
			'ok'    => ! empty( $result['ok'] ),
			'error' => isset( $result['error'] ) ? Cresta_CR_Text::plain( $result['error'], 255 ) : '',
			'data'  => isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array(),
		);
	}
}
