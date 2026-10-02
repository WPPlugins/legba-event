<?php
/**
 * Event value object built from post meta.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Event.
 */
class Event {

	const STATUSES = array( 'scheduled', 'cancelled', 'postponed', 'rescheduled', 'online' );

	/**
	 * Post ID.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Title.
	 *
	 * @var string
	 */
	public $title = '';

	/**
	 * First start (site timezone).
	 *
	 * @var \DateTimeImmutable
	 */
	public $start;

	/**
	 * First end (site timezone).
	 *
	 * @var \DateTimeImmutable
	 */
	public $end;

	/**
	 * All-day event.
	 *
	 * @var bool
	 */
	public $all_day = false;

	/**
	 * Hide end time.
	 *
	 * @var bool
	 */
	public $hide_end = false;

	/**
	 * Subtitle.
	 *
	 * @var string
	 */
	public $subtitle = '';

	/**
	 * Hex colour or empty.
	 *
	 * @var string
	 */
	public $color = '';

	/**
	 * Featured.
	 *
	 * @var bool
	 */
	public $featured = false;

	/**
	 * Status (see STATUSES).
	 *
	 * @var string
	 */
	public $status = 'scheduled';

	/**
	 * Online meeting URL.
	 *
	 * @var string
	 */
	public $virtual_url = '';

	/**
	 * External "learn more" URL.
	 *
	 * @var string
	 */
	public $more_url = '';

	/**
	 * Free-text location (legacy, when no location term).
	 *
	 * @var string
	 */
	public $location_text = '';

	/**
	 * Normalized recurrence rule.
	 *
	 * @var array
	 */
	public $rule = array();

	/**
	 * Registration settings.
	 *
	 * @var array{enabled: bool, capacity: int, waitlist: bool, max_seats: int, price: int, lang: string, reminders: bool, reminder_note: string} Price in cents.
	 */
	public $registration = array();

	/**
	 * Per-request cache.
	 *
	 * @var array<int, Event>
	 */
	private static $cache = array();

	/**
	 * Loads an event by post ID (cached per request).
	 *
	 * @param int $post_id Post ID.
	 * @return Event|null
	 */
	public static function get( $post_id ) {
		$post_id = (int) $post_id;
		if ( isset( self::$cache[ $post_id ] ) ) {
			return self::$cache[ $post_id ];
		}
		if ( Event_Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return null;
		}
		$meta = array();
		foreach ( get_post_meta( $post_id ) as $key => $values ) {
			if ( 0 === strpos( $key, '_cevreg_' ) ) {
				$meta[ substr( $key, 8 ) ] = maybe_unserialize( $values[0] );
			}
		}
		self::$cache[ $post_id ] = self::from_meta( $post_id, get_the_title( $post_id ), $meta, wp_timezone() );
		return self::$cache[ $post_id ];
	}

	/**
	 * Clears the cache (after saving).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function forget( $post_id ) {
		unset( self::$cache[ (int) $post_id ] );
	}

	/**
	 * Builds an event from raw meta (keys without the _cevreg_ prefix). Pure.
	 *
	 * @param int           $id    Post ID.
	 * @param string        $title Title.
	 * @param array         $meta  Meta.
	 * @param \DateTimeZone $tz    Site timezone.
	 * @return Event
	 */
	public static function from_meta( $id, $title, array $meta, \DateTimeZone $tz ) {
		$e        = new self();
		$e->id    = (int) $id;
		$e->title = (string) $title;

		$m = static function ( $key, $fallback = '' ) use ( $meta ) {
			return isset( $meta[ $key ] ) ? $meta[ $key ] : $fallback;
		};

		$e->all_day = '1' === (string) $m( 'all_day' );
		$start      = self::parse( (string) $m( 'start' ), $tz );
		$e->start   = $start ? $start : new \DateTimeImmutable( 'today 00:00', $tz );
		$end        = self::parse( (string) $m( 'end' ), $tz );
		$e->end     = ( $end && $end >= $e->start ) ? $end : $e->start->modify( '+1 hour' );

		if ( $e->all_day ) {
			$e->start = $e->start->setTime( 0, 0 );
			$e->end   = $e->end->setTime( 23, 59 );
		}

		$e->hide_end      = '1' === (string) $m( 'hide_end' );
		$e->subtitle      = (string) $m( 'subtitle' );
		$e->color         = self::sanitize_color( (string) $m( 'color' ) );
		$e->featured      = '1' === (string) $m( 'featured' );
		$status           = (string) $m( 'status', 'scheduled' );
		$e->status        = in_array( $status, self::STATUSES, true ) ? $status : 'scheduled';
		$e->virtual_url   = (string) $m( 'virtual_url' );
		$e->more_url      = (string) $m( 'more_url' );
		$e->location_text = (string) $m( 'location' );
		$e->rule          = Recurrence::normalize( $m( 'repeat', array() ) );

		$max_seats       = $m( 'max_seats', '' );
		$e->registration = array(
			'enabled'       => '0' !== (string) $m( 'reg_enabled', '1' ),
			'capacity'      => max( 0, (int) $m( 'capacity', 0 ) ),
			'waitlist'      => '1' === (string) $m( 'waitlist' ),
			'max_seats'     => '' === $max_seats ? 4 : max( 1, (int) $max_seats ),
			'price'         => max( 0, (int) $m( 'price', 0 ) ),
			'lang'          => I18n::normalize_mode( $m( 'lang', 'both' ) ? $m( 'lang', 'both' ) : 'both' ),
			'reminders'     => '0' !== (string) $m( 'reminders', '1' ),
			'reminder_note' => (string) $m( 'reminder_note' ),
		);
		return $e;
	}

	/**
	 * Parses a datetime-local value (Y-m-d\TH:i).
	 *
	 * @param string        $value Value.
	 * @param \DateTimeZone $tz    Timezone.
	 * @return \DateTimeImmutable|null
	 */
	public static function parse( $value, \DateTimeZone $tz ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, $tz );
		return $date ? $date : null;
	}

	/**
	 * Returns a #rrggbb colour or ''.
	 *
	 * @param string $color Raw.
	 * @return string
	 */
	public static function sanitize_color( $color ) {
		$color = strtolower( trim( (string) $color ) );
		return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '';
	}

	/**
	 * Duration in seconds.
	 *
	 * @return int
	 */
	public function duration() {
		return max( 0, $this->end->getTimestamp() - $this->start->getTimestamp() );
	}

	/**
	 * Ticket types offered for one date (filled by add-ons).
	 *
	 * Each option: id => array{label: string, price: int (cents), remaining: int|null, on_sale: bool, note: string}.
	 *
	 * @param Occurrence $occ  Occurrence.
	 * @param string     $mode Language mode for the notes ('' = site setting).
	 * @return array
	 */
	public function ticket_options( Occurrence $occ, $mode = '' ) {
		/**
		 * Filters the ticket types of an event date.
		 *
		 * @param array      $options Options.
		 * @param Occurrence $occ     Occurrence.
		 * @param string     $mode    Language mode.
		 */
		return (array) apply_filters( 'cevreg_ticket_options', array(), $occ, '' === $mode ? Settings::get( 'lang' ) : $mode );
	}

	/**
	 * Price per seat in cents for a ticket type ('' = the event price).
	 *
	 * @param string $ticket Ticket ID.
	 * @return int
	 */
	public function ticket_price( $ticket = '' ) {
		/**
		 * Filters the price of a ticket type.
		 *
		 * @param int    $price  Cents.
		 * @param Event  $event  Event.
		 * @param string $ticket Ticket ID.
		 */
		return max( 0, (int) apply_filters( 'cevreg_ticket_price', (int) $this->registration['price'], $this, (string) $ticket ) );
	}

	/**
	 * Lowest paid price shown in listings (cents, 0 = free).
	 *
	 * @return int
	 */
	public function price_from() {
		/**
		 * Filters the "from" price shown for an event.
		 *
		 * @param int   $price Cents.
		 * @param Event $event Event.
		 */
		return max( 0, (int) apply_filters( 'cevreg_price_from', (int) $this->registration['price'], $this ) );
	}

	/**
	 * Whether the event repeats.
	 *
	 * @return bool
	 */
	public function repeats() {
		return Recurrence::repeats( $this->rule );
	}

	/**
	 * Occurrences overlapping a range.
	 *
	 * @param \DateTimeImmutable $from From.
	 * @param \DateTimeImmutable $to   To (exclusive).
	 * @return Occurrence[]
	 */
	public function occurrences_between( \DateTimeImmutable $from, \DateTimeImmutable $to ) {
		$out = array();
		foreach ( Recurrence::between( $this->start, $this->duration(), $this->rule, $from, $to ) as $start ) {
			$out[] = new Occurrence( $this, $start );
		}
		return $out;
	}

	/**
	 * All occurrences of the series (capped).
	 *
	 * @return Occurrence[]
	 */
	public function all_occurrences() {
		$out = array();
		foreach ( Recurrence::all( $this->start, $this->rule ) as $start ) {
			$out[] = new Occurrence( $this, $start );
		}
		return $out;
	}

	/**
	 * The occurrence for a key, or null when the key is not valid.
	 * Non-repeating events use the empty key.
	 *
	 * @param string $key Occurrence key (Y-m-d\TH:i) or ''.
	 * @return Occurrence|null
	 */
	public function occurrence( $key ) {
		if ( ! $this->repeats() ) {
			return '' === (string) $key ? new Occurrence( $this, $this->start ) : null;
		}
		$start = self::parse( (string) $key, $this->start->getTimezone() );
		if ( ! $start || ! Recurrence::is_occurrence( $this->start, $this->rule, $start ) ) {
			return null;
		}
		return new Occurrence( $this, $start );
	}

	/**
	 * The occurrence in progress or the next one; falls back to the last one.
	 *
	 * @param int $now Timestamp.
	 * @return Occurrence
	 */
	public function current_or_next( $now ) {
		if ( ! $this->repeats() ) {
			return new Occurrence( $this, $this->start );
		}
		$last = null;
		foreach ( $this->all_occurrences() as $occ ) {
			$last = $occ;
			if ( $occ->end->getTimestamp() > $now ) {
				return $occ;
			}
		}
		return $last ? $last : new Occurrence( $this, $this->start );
	}

	/**
	 * Timestamps used to index the series for range queries.
	 *
	 * @return array{start: int, end: int}
	 */
	public function index_range() {
		return array(
			'start' => $this->start->getTimestamp(),
			'end'   => Recurrence::series_end( $this->start, $this->duration(), $this->rule ),
		);
	}
}
