<?php
/**
 * Pure recurrence engine: expands a repeat rule into occurrences.
 *
 * All dates are DateTimeImmutable in the site timezone; wall-clock time is
 * preserved across daylight-saving changes.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Recurrence rules.
 */
class Recurrence {

	const FREQUENCIES = array( 'none', 'daily', 'weekly', 'monthly', 'yearly' );

	/** Safety cap on generated occurrences per series. */
	const MAX_OCCURRENCES = 730;

	/** Horizon for open-ended series, in years. */
	const OPEN_ENDED_YEARS = 3;

	/**
	 * Returns a complete, validated rule.
	 *
	 * @param mixed $raw Raw rule (array) from the database or a form.
	 * @return array{freq: string, interval: int, byday: int[], monthly: string, end: string, count: int, until: string, exdates: string[]}
	 */
	public static function normalize( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$freq = isset( $raw['freq'] ) && in_array( $raw['freq'], self::FREQUENCIES, true ) ? $raw['freq'] : 'none';

		$byday = array();
		if ( isset( $raw['byday'] ) && is_array( $raw['byday'] ) ) {
			foreach ( $raw['byday'] as $day ) {
				$day = (int) $day;
				if ( $day >= 1 && $day <= 7 ) {
					$byday[] = $day;
				}
			}
		}
		$byday = array_values( array_unique( $byday ) );
		sort( $byday );

		$end = isset( $raw['end'] ) && in_array( $raw['end'], array( 'never', 'count', 'until' ), true ) ? $raw['end'] : 'count';

		$until = isset( $raw['until'] ) && is_string( $raw['until'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw['until'] ) ? $raw['until'] : '';
		if ( 'until' === $end && '' === $until ) {
			$end = 'count';
		}

		$exdates = array();
		if ( isset( $raw['exdates'] ) ) {
			$list = is_array( $raw['exdates'] ) ? $raw['exdates'] : preg_split( '/[\s,;]+/', (string) $raw['exdates'] );
			foreach ( $list as $date ) {
				$date = trim( (string) $date );
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
					$exdates[] = $date;
				}
			}
		}
		$exdates = array_values( array_unique( $exdates ) );
		sort( $exdates );

		return array(
			'freq'     => $freq,
			'interval' => isset( $raw['interval'] ) ? min( 99, max( 1, (int) $raw['interval'] ) ) : 1,
			'byday'    => $byday,
			'monthly'  => isset( $raw['monthly'] ) && 'weekday' === $raw['monthly'] ? 'weekday' : 'day',
			'end'      => $end,
			'count'    => isset( $raw['count'] ) ? min( self::MAX_OCCURRENCES, max( 1, (int) $raw['count'] ) ) : 10,
			'until'    => $until,
			'exdates'  => $exdates,
		);
	}

	/**
	 * Whether the rule repeats.
	 *
	 * @param array $rule Normalized rule.
	 * @return bool
	 */
	public static function repeats( array $rule ) {
		return isset( $rule['freq'] ) && 'none' !== $rule['freq'];
	}

	/**
	 * Occurrence starts overlapping [$from, $to).
	 *
	 * @param \DateTimeImmutable $start    First occurrence start.
	 * @param int                $duration Duration in seconds (>= 0).
	 * @param array              $rule     Normalized rule.
	 * @param \DateTimeImmutable $from     Range start.
	 * @param \DateTimeImmutable $to       Range end (exclusive).
	 * @return \DateTimeImmutable[]
	 */
	public static function between( \DateTimeImmutable $start, $duration, array $rule, \DateTimeImmutable $from, \DateTimeImmutable $to ) {
		$out  = array();
		$from = $from->getTimestamp();
		$to   = $to->getTimestamp();
		foreach ( self::generate( $start, $rule, $to ) as $occ ) {
			$s = $occ->getTimestamp();
			$e = $s + max( 0, (int) $duration );
			if ( $s < $to && ( $e > $from || ( 0 === (int) $duration && $s >= $from ) ) ) {
				$out[] = $occ;
			}
		}
		return $out;
	}

	/**
	 * Every occurrence start of the series (capped), in order.
	 *
	 * @param \DateTimeImmutable $start First occurrence start.
	 * @param array              $rule  Normalized rule.
	 * @return \DateTimeImmutable[]
	 */
	public static function all( \DateTimeImmutable $start, array $rule ) {
		return self::generate( $start, $rule, null );
	}

	/**
	 * End timestamp of the last occurrence (for indexing the series).
	 *
	 * @param \DateTimeImmutable $start    First start.
	 * @param int                $duration Duration in seconds.
	 * @param array              $rule     Normalized rule.
	 * @return int
	 */
	public static function series_end( \DateTimeImmutable $start, $duration, array $rule ) {
		$all  = self::all( $start, $rule );
		$last = $all ? end( $all ) : $start;
		return $last->getTimestamp() + max( 0, (int) $duration );
	}

	/**
	 * Whether $candidate is one of the series' occurrence starts.
	 *
	 * @param \DateTimeImmutable $start     First start.
	 * @param array              $rule      Normalized rule.
	 * @param \DateTimeImmutable $candidate Candidate start.
	 * @return bool
	 */
	public static function is_occurrence( \DateTimeImmutable $start, array $rule, \DateTimeImmutable $candidate ) {
		$target = $candidate->getTimestamp();
		foreach ( self::generate( $start, $rule, $candidate->modify( '+1 minute' )->getTimestamp() ) as $occ ) {
			if ( $occ->getTimestamp() === $target ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Core generator.
	 *
	 * @param \DateTimeImmutable $start First start.
	 * @param array              $rule  Normalized rule.
	 * @param int|null           $stop  Stop once a candidate starts at or after this timestamp (null = no range limit).
	 * @return \DateTimeImmutable[]
	 */
	private static function generate( \DateTimeImmutable $start, array $rule, $stop ) {
		if ( ! self::repeats( $rule ) ) {
			return ( null === $stop || $start->getTimestamp() < $stop ) ? array( $start ) : array();
		}

		$exdates = array_flip( $rule['exdates'] );
		$limit   = self::limit_timestamp( $start, $rule );
		$max     = 'count' === $rule['end'] ? $rule['count'] : self::MAX_OCCURRENCES;
		$out     = array();
		$counted = 0;

		foreach ( self::candidates( $start, $rule ) as $candidate ) {
			$ts = $candidate->getTimestamp();
			if ( $ts > $limit || ( null !== $stop && $ts >= $stop ) || $counted >= $max ) {
				break;
			}
			++$counted;
			if ( ! isset( $exdates[ $candidate->format( 'Y-m-d' ) ] ) ) {
				$out[] = $candidate;
			}
		}
		return $out;
	}

	/**
	 * Latest allowed start timestamp.
	 *
	 * @param \DateTimeImmutable $start First start.
	 * @param array              $rule  Rule.
	 * @return int
	 */
	private static function limit_timestamp( \DateTimeImmutable $start, array $rule ) {
		if ( 'until' === $rule['end'] ) {
			$until = \DateTimeImmutable::createFromFormat( '!Y-m-d', $rule['until'], $start->getTimezone() );
			return $until ? $until->setTime( 23, 59, 59 )->getTimestamp() : $start->getTimestamp();
		}
		return $start->modify( '+' . self::OPEN_ENDED_YEARS . ' years' )->getTimestamp();
	}

	/**
	 * Lazily yields candidate starts in chronological order (at most MAX_OCCURRENCES * 7 iterations).
	 *
	 * @param \DateTimeImmutable $start First start.
	 * @param array              $rule  Rule.
	 * @return \Generator<\DateTimeImmutable>
	 */
	private static function candidates( \DateTimeImmutable $start, array $rule ) {
		$h        = (int) $start->format( 'G' );
		$i        = (int) $start->format( 'i' );
		$interval = $rule['interval'];
		$guard    = self::MAX_OCCURRENCES * 12;

		switch ( $rule['freq'] ) {
			case 'daily':
				for ( $n = 0; $n < $guard; $n++ ) {
					yield $start->modify( '+' . ( $n * $interval ) . ' days' )->setTime( $h, $i );
				}
				return;

			case 'weekly':
				$days = $rule['byday'] ? $rule['byday'] : array( (int) $start->format( 'N' ) );
				$week = $start->modify( '-' . ( (int) $start->format( 'N' ) - 1 ) . ' days' )->setTime( $h, $i );
				for ( $n = 0; $n < $guard; $n++ ) {
					$base = $week->modify( '+' . ( $n * $interval ) . ' weeks' );
					foreach ( $days as $day ) {
						$candidate = $base->modify( '+' . ( $day - 1 ) . ' days' )->setTime( $h, $i );
						if ( $candidate->getTimestamp() >= $start->getTimestamp() ) {
							yield $candidate;
						}
					}
				}
				return;

			case 'monthly':
				$y   = (int) $start->format( 'Y' );
				$m   = (int) $start->format( 'n' );
				$d   = (int) $start->format( 'j' );
				$dow = (int) $start->format( 'N' );
				$nth = intdiv( $d - 1, 7 ) + 1;
				if ( 5 === $nth ) {
					$nth = -1;
				}
				for ( $n = 0; $n < $guard; $n++ ) {
					$month_index = ( $m - 1 ) + $n * $interval;
					$year        = $y + intdiv( $month_index, 12 );
					$month       = ( $month_index % 12 ) + 1;
					$first       = $start->setDate( $year, $month, 1 )->setTime( $h, $i );
					$dim         = (int) $first->format( 't' );

					if ( 'weekday' === $rule['monthly'] ) {
						$day = self::nth_weekday( $first, $dow, $nth );
					} else {
						$day = $d <= $dim ? $d : 0;
					}
					if ( $day > 0 ) {
						yield $first->setDate( $year, $month, $day )->setTime( $h, $i );
					}
				}
				return;

			case 'yearly':
				$y = (int) $start->format( 'Y' );
				$m = (int) $start->format( 'n' );
				$d = (int) $start->format( 'j' );
				for ( $n = 0; $n < $guard; $n++ ) {
					$year = $y + $n * $interval;
					if ( checkdate( $m, $d, $year ) ) {
						yield $start->setDate( $year, $m, $d )->setTime( $h, $i );
					}
				}
				return;
		}
	}

	/**
	 * Day of month of the nth ISO weekday (-1 = last), 0 if none.
	 *
	 * @param \DateTimeImmutable $first First day of the month.
	 * @param int                $dow   ISO weekday 1-7.
	 * @param int                $nth   1-4 or -1.
	 * @return int
	 */
	private static function nth_weekday( \DateTimeImmutable $first, $dow, $nth ) {
		$dim    = (int) $first->format( 't' );
		$offset = ( $dow - (int) $first->format( 'N' ) + 7 ) % 7;
		if ( -1 === $nth ) {
			$day = 1 + $offset;
			while ( $day + 7 <= $dim ) {
				$day += 7;
			}
			return $day;
		}
		$day = 1 + $offset + ( $nth - 1 ) * 7;
		return $day <= $dim ? $day : 0;
	}
}
