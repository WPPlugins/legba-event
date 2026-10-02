<?php
/**
 * One dated occurrence of an event.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Occurrence.
 */
class Occurrence {

	/**
	 * Parent event.
	 *
	 * @var Event
	 */
	public $event;

	/**
	 * Start.
	 *
	 * @var \DateTimeImmutable
	 */
	public $start;

	/**
	 * End.
	 *
	 * @var \DateTimeImmutable
	 */
	public $end;

	/**
	 * Constructor.
	 *
	 * @param Event              $event Event.
	 * @param \DateTimeImmutable $start Start.
	 */
	public function __construct( Event $event, \DateTimeImmutable $start ) {
		$this->event = $event;
		$this->start = $start;
		$this->end   = $start->modify( '+' . $event->duration() . ' seconds' );
	}

	/**
	 * Key identifying this occurrence ('' for non-repeating events).
	 *
	 * @return string
	 */
	public function key() {
		return $this->event->repeats() ? $this->start->format( 'Y-m-d\TH:i' ) : '';
	}

	/**
	 * Whether it spans several calendar days.
	 *
	 * @return bool
	 */
	public function is_multiday() {
		return $this->start->format( 'Y-m-d' ) !== $this->end->format( 'Y-m-d' );
	}

	/**
	 * Every calendar day (Y-m-d) the occurrence touches.
	 *
	 * @return string[]
	 */
	public function days() {
		$days = array();
		$day  = $this->start->setTime( 0, 0 );
		$last = $this->end->format( 'Y-m-d' );
		for ( $i = 0; $i < 62; $i++ ) {
			$days[] = $day->format( 'Y-m-d' );
			if ( $day->format( 'Y-m-d' ) >= $last ) {
				break;
			}
			$day = $day->modify( '+1 day' );
		}
		return $days;
	}

	/**
	 * Whether it has ended.
	 *
	 * @param int $now Timestamp.
	 * @return bool
	 */
	public function is_past( $now ) {
		return $this->end->getTimestamp() <= $now;
	}

	/**
	 * Whether it is happening now.
	 *
	 * @param int $now Timestamp.
	 * @return bool
	 */
	public function is_live( $now ) {
		return $this->start->getTimestamp() <= $now && $now < $this->end->getTimestamp() && 'cancelled' !== $this->event->status;
	}

	/**
	 * Permalink to the event page for this occurrence.
	 *
	 * @return string
	 */
	public function url() {
		$url = get_permalink( $this->event->id );
		return '' === $this->key() ? $url : add_query_arg( 'occ', $this->key(), $url );
	}
}
