<?php
/**
 * Pure business rules: validation, seat allocation, waitlist promotion.
 * Kept free of database access so it can be unit-tested.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Registration rules.
 */
class Registration_Service {

	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_WAITLIST  = 'waitlist';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_PENDING   = 'pending';
	const RESULT_FULL      = 'full';

	/**
	 * Sanitizes and validates submitted form data.
	 *
	 * @param array $input     Raw (unslashed) input.
	 * @param int   $max_seats Maximum seats per registration.
	 * @param array $opts      phone (optional|required|hidden), notes (bool), consent (bool).
	 * @return array{data: array, errors: string[]} Error codes, empty when valid.
	 */
	public static function validate( array $input, $max_seats, array $opts = array() ) {
		$opts  = $opts + array(
			'phone'   => 'optional',
			'notes'   => false,
			'consent' => false,
		);
		$notes = isset( $input['notes'] ) && $opts['notes'] ? (string) $input['notes'] : '';
		$data  = array(
			'first_name' => sanitize_text_field( isset( $input['first_name'] ) ? $input['first_name'] : '' ),
			'last_name'  => sanitize_text_field( isset( $input['last_name'] ) ? $input['last_name'] : '' ),
			'email'      => sanitize_email( isset( $input['email'] ) ? $input['email'] : '' ),
			'phone'      => 'hidden' === $opts['phone'] ? '' : sanitize_text_field( isset( $input['phone'] ) ? $input['phone'] : '' ),
			'seats'      => absint( isset( $input['seats'] ) ? $input['seats'] : 1 ),
			'lang'       => I18n::normalize_single( isset( $input['lang'] ) ? $input['lang'] : '' ),
			'notes'      => '' === $notes ? '' : mb_substr( trim( sanitize_textarea_field( $notes ) ), 0, 1000 ),
		);

		$errors = array();

		if ( '' === $data['first_name'] || '' === $data['last_name'] ) {
			$errors[] = 'name';
		}
		if ( ! is_email( $data['email'] ) ) {
			$errors[] = 'email';
		}
		if ( ( '' !== $data['phone'] && ! preg_match( '/^[0-9 +().\-]{7,25}$/', $data['phone'] ) ) || ( 'required' === $opts['phone'] && '' === $data['phone'] ) ) {
			$errors[] = 'phone';
		}
		if ( $opts['consent'] && empty( $input['consent'] ) ) {
			$errors[] = 'consent';
		}
		$max_seats = max( 1, (int) $max_seats );
		if ( $data['seats'] < 1 || $data['seats'] > $max_seats ) {
			$errors[] = 'seats';
		}

		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/**
	 * Decides the status of a new registration.
	 *
	 * @param int  $capacity Event capacity in seats; 0 means unlimited.
	 * @param int  $taken    Seats already confirmed.
	 * @param int  $seats    Seats requested.
	 * @param bool $waitlist Whether the event accepts a waitlist.
	 * @return string confirmed|waitlist|full
	 */
	public static function decide_status( $capacity, $taken, $seats, $waitlist ) {
		if ( $capacity <= 0 || ( $taken + $seats ) <= $capacity ) {
			return self::STATUS_CONFIRMED;
		}
		return $waitlist ? self::STATUS_WAITLIST : self::RESULT_FULL;
	}

	/**
	 * Picks waitlisted registrations to promote, strictly first come first served:
	 * stops at the first entry that does not fit so nobody jumps the queue.
	 *
	 * @param int   $capacity Event capacity; 0 means unlimited.
	 * @param int   $taken    Seats currently confirmed.
	 * @param array $queue    Waitlist in arrival order: id => seats.
	 * @return int[] Registration IDs to confirm.
	 */
	public static function promotable( $capacity, $taken, array $queue ) {
		$promote = array();
		foreach ( $queue as $id => $seats ) {
			if ( $capacity > 0 && ( $taken + $seats ) > $capacity ) {
				break;
			}
			$taken    += $seats;
			$promote[] = (int) $id;
		}
		return $promote;
	}
}
