<?php
/**
 * ICalendar (RFC 5545) export and "add to Google Calendar" links.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * ICS builder.
 */
class Ics {

	/**
	 * Hooks the download endpoints (?cevreg_ics=ID[&occ=] and ?cevreg_ics_feed=1).
	 */
	public static function hooks() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ) );
	}

	/**
	 * Builds a VCALENDAR document. Pure.
	 *
	 * @param array  $items Items: uid, start, end (DateTimeImmutable), all_day, summary, description, location, url, status, stamp (int).
	 * @param string $name  Calendar name.
	 * @return string
	 */
	public static function build( array $items, $name ) {
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Community Event Registration//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escape( $name ),
		);
		foreach ( $items as $item ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . $item['uid'];
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z', isset( $item['stamp'] ) ? (int) $item['stamp'] : time() );
			if ( ! empty( $item['all_day'] ) ) {
				$lines[] = 'DTSTART;VALUE=DATE:' . $item['start']->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . $item['end']->modify( '+1 day' )->format( 'Ymd' );
			} else {
				$lines[] = 'DTSTART:' . self::utc( $item['start'] );
				$lines[] = 'DTEND:' . self::utc( $item['end'] );
			}
			$lines[] = 'SUMMARY:' . self::escape( $item['summary'] );
			if ( ! empty( $item['description'] ) ) {
				$lines[] = 'DESCRIPTION:' . self::escape( $item['description'] );
			}
			if ( ! empty( $item['location'] ) ) {
				$lines[] = 'LOCATION:' . self::escape( $item['location'] );
			}
			if ( ! empty( $item['url'] ) ) {
				$lines[] = 'URL:' . $item['url'];
			}
			$lines[] = 'STATUS:' . ( isset( $item['status'] ) && 'cancelled' === $item['status'] ? 'CANCELLED' : 'CONFIRMED' );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Google Calendar "add event" URL. Pure.
	 *
	 * @param array $item Same shape as build() items.
	 * @return string
	 */
	public static function google_url( array $item ) {
		if ( ! empty( $item['all_day'] ) ) {
			$dates = $item['start']->format( 'Ymd' ) . '/' . $item['end']->modify( '+1 day' )->format( 'Ymd' );
		} else {
			$dates = self::utc( $item['start'] ) . '/' . self::utc( $item['end'] );
		}
		$args = array(
			'action'   => 'TEMPLATE',
			'text'     => $item['summary'],
			'dates'    => $dates,
			'details'  => trim( ( isset( $item['description'] ) ? $item['description'] : '' ) . "\n\n" . ( isset( $item['url'] ) ? $item['url'] : '' ) ),
			'location' => isset( $item['location'] ) ? $item['location'] : '',
		);
		return 'https://calendar.google.com/calendar/render?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * UTC basic format.
	 *
	 * @param \DateTimeImmutable $date Date.
	 * @return string
	 */
	private static function utc( \DateTimeImmutable $date ) {
		return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/**
	 * Escapes TEXT values.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function escape( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $text );
	}

	/**
	 * Folds lines longer than 75 octets without splitting UTF-8 characters.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	public static function fold( $line ) {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		$limit = 75;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( strlen( $chunk ) + strlen( $char ) > $limit ) {
				$out  .= $chunk . "\r\n ";
				$chunk = '';
				$limit = 74;
			}
			$chunk .= $char;
		}
		return $out . $chunk;
	}

	/**
	 * Converts an occurrence into a build() item.
	 *
	 * @param Occurrence $occ Occurrence.
	 * @return array
	 */
	public static function item( Occurrence $occ ) {
		$e    = $occ->event;
		$post = get_post( $e->id );
		return array(
			'uid'         => $e->id . ( '' === $occ->key() ? '' : '-' . $occ->start->format( 'YmdHi' ) ) . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'start'       => $occ->start,
			'end'         => $occ->end,
			'all_day'     => $e->all_day,
			'summary'     => $e->title,
			'description' => $post ? wp_strip_all_tags( has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( strip_shortcodes( $post->post_content ), 60 ) ) : '',
			'location'    => Taxonomies::location_label( $e ),
			'url'         => $occ->url(),
			'status'      => $e->status,
			'stamp'       => $post ? strtotime( $post->post_modified_gmt . ' UTC' ) : time(),
		);
	}

	/**
	 * Download URL for one occurrence.
	 *
	 * @param Occurrence $occ Occurrence.
	 * @return string
	 */
	public static function download_url( Occurrence $occ ) {
		$args = array( 'cevreg_ics' => $occ->event->id );
		if ( '' !== $occ->key() ) {
			$args['occ'] = $occ->key();
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Feed URL (all upcoming events).
	 *
	 * @return string
	 */
	public static function feed_url() {
		return add_query_arg( 'cevreg_ics_feed', '1', home_url( '/' ) );
	}

	/**
	 * Serves .ics files.
	 */
	public static function maybe_serve() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only downloads.
		if ( isset( $_GET['cevreg_ics'] ) ) {
			$event = Event::get( absint( $_GET['cevreg_ics'] ) );
			$occ   = $event ? $event->occurrence( isset( $_GET['occ'] ) ? sanitize_text_field( wp_unslash( $_GET['occ'] ) ) : '' ) : null;
			if ( ! $occ || 'publish' !== get_post_status( $event->id ) ) {
				return;
			}
			self::send( array( self::item( $occ ) ), $event->title, sanitize_file_name( get_post_field( 'post_name', $event->id ) ) );
		}
		if ( isset( $_GET['cevreg_ics_feed'] ) && Settings::get( 'ics_feed' ) ) {
			$now   = new \DateTimeImmutable( 'now', wp_timezone() );
			$items = array();
			foreach ( Event_Query::occurrences(
				array(
					'from' => $now->modify( '-1 month' ),
					'to'   => $now->modify( '+12 months' ),
				)
			) as $occ ) {
				$items[] = self::item( $occ );
			}
			self::send( $items, get_bloginfo( 'name' ), 'events' );
		}
		// phpcs:enable
	}

	/**
	 * Outputs the file and exits.
	 *
	 * @param array  $items    Items.
	 * @param string $name     Calendar name.
	 * @param string $filename File name without extension.
	 */
	private static function send( array $items, $name, $filename ) {
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . ( $filename ? $filename : 'event' ) . '.ics"' );
		echo self::build( $items, $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/calendar body, values escaped per RFC 5545.
		exit;
	}
}
