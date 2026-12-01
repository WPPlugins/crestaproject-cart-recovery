<?php
/**
 * A flow: the sequence of messages a cart receives, and the coupon they may carry.
 *
 * Plain PHP, tested without WordPress. The store chooses how many emails and when (delays count
 * from the moment the cart is abandoned), and ticks "Include the coupon" on the steps that carry
 * it. The coupon is one per cart: its settings belong to the flow, not to a step.
 *
 * A step: id (stable: scheduled sends point to it), enabled, delay_minutes, channel, subject,
 * preheader, heading, body (HTML, filtered by the admin before saving), button_text,
 * include_coupon, extras (settings of other plugins, kept as they are).
 *
 * @package CrestaProject Cart Recovery
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Steps and coupon of a flow.
 */
final class Cresta_CR_Flow {

	/**
	 * Longest delay of a step: one year, in minutes.
	 */
	const MAX_DELAY = 525600;

	/**
	 * Delay of a step added without one, in minutes.
	 */
	const DEFAULT_DELAY = 60;

	/**
	 * Starting points of the guided setup and of "Add email": delays from the abandonment, in
	 * minutes, by number of emails. Every one can be changed.
	 */
	const PRESETS = array(
		1 => array( 60 ),
		2 => array( 60, 1440 ),
		3 => array( 60, 1440, 4320 ),
		4 => array( 60, 1440, 4320, 10080 ),
		5 => array( 60, 360, 1440, 4320, 10080 ),
	);

	/**
	 * Beyond the presets, each new email comes this long after the previous one: 7 days, in minutes.
	 */
	const EXTRA_GAP = 10080;

	/**
	 * One-line texts of a step and their longest length.
	 */
	const TEXT_FIELDS = array(
		'subject'     => 255,
		'preheader'   => 255,
		'heading'     => 255,
		'button_text' => 100,
	);

	/**
	 * Coupon types: a percentage or a fixed amount off the cart. The first is the default.
	 */
	const COUPON_TYPES = array( 'percent', 'fixed_cart' );

	/**
	 * Delays of a sequence of a number of emails, from the presets.
	 *
	 * @since  1.0.0
	 * @param int $count Number of emails, at least 1.
	 * @return int[] Minutes from the abandonment, growing.
	 */
	public static function preset_delays( $count ) {
		$count = max( 1, (int) $count );
		if ( isset( self::PRESETS[ $count ] ) ) {
			return self::PRESETS[ $count ];
		}
		$delays = self::PRESETS[ count( self::PRESETS ) ];
		$last   = end( $delays );
		for ( $i = count( $delays ); $i < $count; $i++ ) {
			$last    += self::EXTRA_GAP;
			$delays[] = $last;
		}
		return $delays;
	}

	/**
	 * Delay of an email added at the end of a sequence.
	 *
	 * @since  1.0.0
	 * @param array $steps Clean steps.
	 * @return int Minutes from the abandonment.
	 */
	public static function next_delay( array $steps ) {
		$count = count( $steps );
		if ( 0 === $count ) {
			return self::PRESETS[1][0];
		}
		$last   = max( array_column( $steps, 'delay_minutes' ) );
		$preset = self::preset_delays( $count + 1 );
		$wanted = end( $preset );
		return min( self::MAX_DELAY, $wanted > $last ? $wanted : $last + self::EXTRA_GAP );
	}

	/**
	 * A new step id.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public static function new_step_id() {
		return 's' . bin2hex( random_bytes( 6 ) );
	}

	/**
	 * Clean steps, in sending order: by delay, and in their order when two delays are the same.
	 *
	 * Ids are kept when valid and unique, otherwise a new one is given. Unknown keys are dropped,
	 * extras are kept as they are. The body is kept as given: the admin filters it before saving.
	 *
	 * @since  1.0.0
	 * @param mixed $steps Steps.
	 * @return array
	 */
	public static function sanitize_steps( $steps ) {
		$clean = array();
		$ids   = array();
		$index = 0;
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$id = isset( $step['id'] ) && is_string( $step['id'] ) && preg_match( '/^[a-z0-9\-]{1,40}$/', $step['id'] ) ? $step['id'] : '';
			while ( '' === $id || isset( $ids[ $id ] ) ) {
				$id = self::new_step_id();
			}
			$ids[ $id ] = true;

			$item = array(
				'id'             => $id,
				'enabled'        => ! isset( $step['enabled'] ) || self::to_bool( $step['enabled'] ),
				'delay_minutes'  => isset( $step['delay_minutes'] ) && is_numeric( $step['delay_minutes'] ) ? max( 0, min( self::MAX_DELAY, (int) round( (float) $step['delay_minutes'] ) ) ) : self::DEFAULT_DELAY,
				'channel'        => isset( $step['channel'] ) && is_string( $step['channel'] ) && preg_match( '/^[a-z0-9_]{1,20}$/', $step['channel'] ) ? $step['channel'] : 'email',
				'body'           => isset( $step['body'] ) && is_string( $step['body'] ) ? $step['body'] : '',
				'include_coupon' => isset( $step['include_coupon'] ) && self::to_bool( $step['include_coupon'] ),
				'extras'         => isset( $step['extras'] ) && is_array( $step['extras'] ) ? $step['extras'] : array(),
				'_index'         => $index++,
			);
			foreach ( self::TEXT_FIELDS as $field => $length ) {
				$item[ $field ] = Cresta_CR_Text::plain( isset( $step[ $field ] ) ? $step[ $field ] : '', $length );
			}
			$clean[] = $item;
		}

		usort(
			$clean,
			function ( $a, $b ) {
				return array( $a['delay_minutes'], $a['_index'] ) <=> array( $b['delay_minutes'], $b['_index'] );
			}
		);
		foreach ( $clean as $key => $item ) {
			unset( $clean[ $key ]['_index'] );
		}
		return $clean;
	}

	/**
	 * Problems that block saving a sequence.
	 *
	 * @since  1.0.0
	 * @param array $steps Clean steps.
	 * @return array Step id => error codes: duplicate_delay (same delay as an earlier step),
	 *               empty_subject (emails only). Key "" for the whole sequence: no_steps (no enabled step).
	 */
	public static function validate_steps( array $steps ) {
		$errors  = array();
		$delays  = array();
		$enabled = 0;
		foreach ( $steps as $step ) {
			if ( isset( $delays[ $step['delay_minutes'] ] ) ) {
				$errors[ $step['id'] ][] = 'duplicate_delay';
			}
			$delays[ $step['delay_minutes'] ] = true;
			if ( '' === $step['subject'] && 'email' === $step['channel'] ) {
				$errors[ $step['id'] ][] = 'empty_subject';
			}
			if ( $step['enabled'] ) {
				++$enabled;
			}
		}
		if ( 0 === $enabled ) {
			$errors[''][] = 'no_steps';
		}
		return $errors;
	}

	/**
	 * Ids of the enabled steps that carry the coupon.
	 *
	 * @since  1.0.0
	 * @param array $steps Clean steps.
	 * @return string[]
	 */
	public static function coupon_steps( array $steps ) {
		$ids = array();
		foreach ( $steps as $step ) {
			if ( $step['enabled'] && $step['include_coupon'] ) {
				$ids[] = $step['id'];
			}
		}
		return $ids;
	}

	/**
	 * Default coupon of a flow: 10% off, valid 3 days from every email that shows it.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public static function default_coupon() {
		return array(
			'type'           => 'percent',
			'amount'         => 10.0,
			'days'           => 3,
			'exclude_sale'   => false,
			'individual_use' => false,
		);
	}

	/**
	 * Clean coupon settings. An amount that is not a positive number takes the default; a
	 * percentage is at most 100.
	 *
	 * @since  1.0.0
	 * @param mixed $coupon Coupon settings.
	 * @return array
	 */
	public static function sanitize_coupon( $coupon ) {
		$coupon   = is_array( $coupon ) ? $coupon : array();
		$defaults = self::default_coupon();

		$type   = isset( $coupon['type'] ) && in_array( $coupon['type'], self::COUPON_TYPES, true ) ? $coupon['type'] : self::COUPON_TYPES[0];
		$amount = isset( $coupon['amount'] ) && is_numeric( $coupon['amount'] ) && (float) $coupon['amount'] > 0 ? round( (float) $coupon['amount'], 4 ) : $defaults['amount'];
		if ( 'percent' === $type ) {
			$amount = min( 100.0, $amount );
		}

		return array(
			'type'           => $type,
			'amount'         => $amount,
			'days'           => isset( $coupon['days'] ) && is_numeric( $coupon['days'] ) ? max( 1, min( 365, (int) $coupon['days'] ) ) : $defaults['days'],
			'exclude_sale'   => isset( $coupon['exclude_sale'] ) ? self::to_bool( $coupon['exclude_sale'] ) : $defaults['exclude_sale'],
			'individual_use' => isset( $coupon['individual_use'] ) ? self::to_bool( $coupon['individual_use'] ) : $defaults['individual_use'],
		);
	}

	/**
	 * A yes/no value from a form or from JSON.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function to_bool( $value ) {
		if ( is_string( $value ) && 'yes' === strtolower( trim( $value ) ) ) {
			return true;
		}
		return true === filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	}
}
