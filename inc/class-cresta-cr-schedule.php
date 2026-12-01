<?php
/**
 * When a cart gets its next message.
 *
 * Plain PHP, tested without WordPress. Times are Unix timestamps.
 *
 * Steps go out in order of delay, each delay counted from the abandonment. A cart remembers what it
 * received (step id, the delay the step had then, when it went out), so editing the sequence while
 * carts are in it never repeats or reorders messages:
 * - a step already sent is never sent again, even with a new delay;
 * - a step that now sits before the last one sent is skipped: the cart has moved past it;
 * - a step removed after being sent still marks where the cart is, through the delay it had.
 *
 * When a message went out late (the site had no visits, the plugin was off), the next one keeps its
 * distance from it instead of following at once: at least the gap between the two delays.
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calendar of the messages of a cart.
 */
final class Cresta_CR_Schedule {

	/**
	 * The next message of a cart.
	 *
	 * @since  1.0.0
	 * @param int   $abandoned_at When the cart was abandoned.
	 * @param array $steps        Steps of the flow (see Cresta_CR_Flow), in any order.
	 * @param array $sent         Messages already sent: arrays with step_id, delay (minutes, as the
	 *                            step had it then) and at (timestamp).
	 * @param int   $now          Current time.
	 * @return array|null Step, at (when to send it, never before now) and due (when it was meant to
	 *                    go out, possibly past); null when nothing is left to send.
	 */
	public static function next( $abandoned_at, array $steps, array $sent, $now ) {
		$position = -1;
		$last_at  = null;
		$sent_ids = array();
		foreach ( $sent as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['step_id'] ) ) {
				continue;
			}
			$sent_ids[ (string) $item['step_id'] ] = true;
			$delay                                 = isset( $item['delay'] ) ? (int) $item['delay'] : 0;
			$at                                    = isset( $item['at'] ) ? (int) $item['at'] : (int) $abandoned_at;
			if ( $delay > $position || ( $delay === $position && $at > $last_at ) ) {
				$position = $delay;
				$last_at  = $at;
			}
		}

		foreach ( self::in_order( $steps ) as $step ) {
			if ( empty( $step['enabled'] ) || isset( $sent_ids[ (string) $step['id'] ] ) || (int) $step['delay_minutes'] <= $position ) {
				continue;
			}
			$delay = (int) $step['delay_minutes'];
			$due   = (int) $abandoned_at + $delay * 60;
			if ( null !== $last_at ) {
				$due = max( $due, $last_at + ( $delay - $position ) * 60 );
			}
			return array(
				'step' => $step,
				'at'   => max( $due, (int) $now ),
				'due'  => $due,
			);
		}
		return null;
	}

	/**
	 * When the last message went out.
	 *
	 * @since  1.0.0
	 * @param array $sent Messages already sent, as in next().
	 * @return int|null Null when none was sent.
	 */
	public static function last_sent_at( array $sent ) {
		$last = null;
		foreach ( $sent as $item ) {
			if ( is_array( $item ) && isset( $item['at'] ) && ( null === $last || (int) $item['at'] > $last ) ) {
				$last = (int) $item['at'];
			}
		}
		return $last;
	}

	/**
	 * When a cart with nothing left to send counts as lost.
	 *
	 * @since  1.0.0
	 * @param int $from            Last message sent, or the abandonment when none was sent.
	 * @param int $lost_after_days Days.
	 * @return int
	 */
	public static function lost_at( $from, $lost_after_days ) {
		return (int) $from + max( 1, (int) $lost_after_days ) * 86400;
	}

	/**
	 * Steps by delay, keeping their order when two delays are the same.
	 *
	 * @param array $steps Steps.
	 * @return array
	 */
	private static function in_order( array $steps ) {
		$list = array();
		foreach ( array_values( $steps ) as $index => $step ) {
			if ( is_array( $step ) && isset( $step['id'], $step['delay_minutes'] ) ) {
				$step['_index'] = $index;
				$list[]         = $step;
			}
		}
		usort(
			$list,
			function ( $a, $b ) {
				return array( (int) $a['delay_minutes'], $a['_index'] ) <=> array( (int) $b['delay_minutes'], $b['_index'] );
			}
		);
		foreach ( $list as $key => $step ) {
			unset( $list[ $key ]['_index'] );
		}
		return $list;
	}
}
