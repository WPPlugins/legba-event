<?php
/**
 * Single event page: header, details, other dates, registration form and JSON-LD.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Single event.
 */
class Single_Event {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'json_ld' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * The occurrence being viewed (?occ=), else the current or next one.
	 *
	 * @param Event $event Event.
	 * @return Occurrence
	 */
	public static function current( Event $event ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public view parameter.
		$key = isset( $_GET['occ'] ) ? sanitize_text_field( wp_unslash( $_GET['occ'] ) ) : '';
		$occ = '' !== $key ? $event->occurrence( $key ) : null;
		return $occ ? $occ : $event->current_or_next( time() );
	}

	/**
	 * Enqueues assets on event pages.
	 */
	public static function enqueue() {
		if ( is_singular( Event_Post_Type::POST_TYPE ) ) {
			Assets::enqueue_front();
		}
	}

	/**
	 * Wraps the event content.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content( $content ) {
		if ( ! is_singular( Event_Post_Type::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$event = Event::get( get_the_ID() );
		if ( ! $event ) {
			return $content;
		}
		$occ  = self::current( $event );
		$mode = Settings::get( 'lang' );
		$lang = I18n::date_lang( $mode );
		$t    = static fn( callable $cb ) => I18n::text( $cb, $mode );

		$head  = '<div class="cevreg-single"' . ( Taxonomies::color( $event ) ? ' style="--cevreg-event-color:' . esc_attr( Taxonomies::color( $event ) ) . '"' : '' ) . '>';
		$head .= '<div class="cevreg-single__head"><span class="cevreg-date cevreg-date--lg" aria-hidden="true"><span class="cevreg-date__dow">' . esc_html( I18n::date( $occ->start, 'dow_short', $lang ) ) . '</span><span class="cevreg-date__day">' . esc_html( I18n::date( $occ->start, 'day', $lang ) ) . '</span><span class="cevreg-date__mon">' . esc_html( I18n::date( $occ->start, 'mon_short', $lang ) ) . '</span></span>';
		$head .= '<div>';
		if ( '' !== $event->subtitle ) {
			$head .= '<p class="cevreg-single__subtitle">' . esc_html( $event->subtitle ) . '</p>';
		}
		$head .= '<p class="cevreg-single__when">' . esc_html( ucfirst( I18n::date( $occ->start, 'date_long', $lang ) ) ) . '<br>' . esc_html( Calendar::time_label( $occ, $mode ) ) . '</p></div></div>';

		if ( $event->repeats() ) {
			$others = array();
			foreach ( $event->occurrences_between( new \DateTimeImmutable( 'now', wp_timezone() ), new \DateTimeImmutable( '+1 year', wp_timezone() ) ) as $other ) {
				$current  = $other->key() === $occ->key();
				$others[] = $current
					? '<li aria-current="date"><strong>' . esc_html( I18n::date( $other->start, 'date_medium', $lang ) ) . '</strong></li>'
					: '<li><a href="' . esc_url( $other->url() ) . '">' . esc_html( I18n::date( $other->start, 'date_medium', $lang ) ) . '</a></li>';
				if ( count( $others ) >= 12 ) {
					break;
				}
			}
			if ( $others ) {
				$head .= '<nav class="cevreg-dates" aria-label="' . esc_attr( $t( static fn() => __( 'Other dates', 'legba-event' ) ) ) . '"><span>' . esc_html( $t( static fn() => __( 'Other dates', 'legba-event' ) ) ) . ':</span><ul>' . implode( '', $others ) . '</ul></nav>';
			}
		}

		/**
		 * Filters the header of the event page (add-ons append countdowns etc.).
		 *
		 * @param string     $head Html.
		 * @param Occurrence $occ  Occurrence.
		 * @param string     $mode Language mode.
		 */
		$head  = (string) apply_filters( 'cevreg_single_head', $head, $occ, $mode );
		$after = Calendar::details( $occ, $mode, false );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed payment link.
		$pay_row = isset( $_GET['cevreg_pay'], $_GET['k'] ) ? Payments::row_from_link( absint( $_GET['cevreg_pay'] ), sanitize_text_field( wp_unslash( $_GET['k'] ) ) ) : null;
		// phpcs:enable
		if ( $pay_row && (int) $pay_row->event_id === $event->id ) {
			$after .= Payments::panel( $pay_row, $event->registration['lang'] );
		} elseif ( ! has_shortcode( $content, 'cevreg_registration_form' ) ) {
			$after .= Form::render( $occ, $event->registration['lang'], false );
		}
		/**
		 * Filters the blocks after the event details (add-ons add reviews, polls…).
		 *
		 * @param string     $after Html.
		 * @param Occurrence $occ   Occurrence.
		 * @param string     $mode  Language mode.
		 */
		$after = (string) apply_filters( 'cevreg_single_after', $after, $occ, $mode );
		return $head . '<div class="cevreg-single__content">' . $content . '</div>' . $after . '</div>';
	}

	/**
	 * Schema.org Event data. Pure apart from WP getters.
	 *
	 * @param Occurrence $occ Occurrence.
	 * @return array
	 */
	public static function schema( Occurrence $occ ) {
		$e        = $occ->event;
		$statuses = array(
			'scheduled'   => 'EventScheduled',
			'cancelled'   => 'EventCancelled',
			'postponed'   => 'EventPostponed',
			'rescheduled' => 'EventRescheduled',
			'online'      => 'EventMovedOnline',
		);
		$loc      = Taxonomies::first( $e->id, Taxonomies::LOCATION );
		$places   = array();
		if ( $loc || '' !== $e->location_text ) {
			$place = array(
				'@type'   => 'Place',
				'name'    => $loc ? $loc['name'] : $e->location_text,
				'address' => $loc && '' !== $loc['address'] ? $loc['address'] : ( $loc ? $loc['name'] : $e->location_text ),
			);
			if ( $loc && '' !== $loc['lat'] ) {
				$place['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $loc['lat'],
					'longitude' => (float) $loc['lng'],
				);
			}
			$places[] = $place;
		}
		if ( '' !== $e->virtual_url ) {
			$places[] = array(
				'@type' => 'VirtualLocation',
				'url'   => $e->virtual_url,
			);
		}
		$online = '' !== $e->virtual_url || 'online' === $e->status;
		$mode   = $online ? ( ( $loc && 'online' !== $e->status ) ? 'MixedEventAttendanceMode' : 'OnlineEventAttendanceMode' ) : 'OfflineEventAttendanceMode';
		$format = $e->all_day ? 'Y-m-d' : 'c';
		$data   = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => $e->title,
			'startDate'           => $occ->start->format( $format ),
			'endDate'             => $occ->end->format( $format ),
			'eventStatus'         => 'https://schema.org/' . $statuses[ $e->status ],
			'eventAttendanceMode' => 'https://schema.org/' . $mode,
			'url'                 => $occ->url(),
		);
		if ( $places ) {
			$data['location'] = 1 === count( $places ) ? $places[0] : $places;
		}
		$desc = get_the_excerpt( $e->id );
		if ( $desc ) {
			$data['description'] = wp_strip_all_tags( $desc );
		}
		$img = get_the_post_thumbnail_url( $e->id, 'full' );
		if ( $img ) {
			$data['image'] = array( $img );
		}
		$org = Taxonomies::first( $e->id, Taxonomies::ORGANIZER );
		if ( $org ) {
			$data['organizer'] = array_filter(
				array(
					'@type' => 'Organization',
					'name'  => $org['name'],
					'url'   => $org['url'],
				)
			);
		}
		if ( $e->registration['enabled'] ) {
			$data['offers'] = array(
				'@type'         => 'Offer',
				'price'         => Payments::decimal( $e->price_from() ),
				'priceCurrency' => Payments::currency(),
				'url'           => $occ->url(),
				'availability'  => 'https://schema.org/' . ( Calendar::registration_state( $occ, 'en' ) ? 'InStock' : 'SoldOut' ),
			);
		}
		/**
		 * Filters the JSON-LD of an event.
		 *
		 * @param array      $data Data.
		 * @param Occurrence $occ  Occurrence.
		 */
		return apply_filters( 'cevreg_schema', $data, $occ );
	}

	/**
	 * Prints JSON-LD on event pages.
	 */
	public static function json_ld() {
		if ( ! is_singular( Event_Post_Type::POST_TYPE ) || ! Settings::get( 'schema' ) ) {
			return;
		}
		$event = Event::get( get_queried_object_id() );
		if ( $event ) {
			wp_print_inline_script_tag(
				(string) wp_json_encode( self::schema( self::current( $event ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ),
				array( 'type' => 'application/ld+json' )
			);
		}
	}
}
