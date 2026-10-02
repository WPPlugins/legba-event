<?php
/**
 * Public read-only REST API: calendar HTML fragments and event occurrences as JSON.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes under /wp-json/cevreg/v1.
 */
class Rest {

	const NS = 'cevreg/v1';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/calendar',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'calendar' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/events',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'events' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'start' => array(
						'type'   => 'string',
						'format' => 'date',
					),
					'end'   => array(
						'type'   => 'string',
						'format' => 'date',
					),
				),
			)
		);
	}

	/**
	 * GET /calendar — the calendar body for a state (used by calendar.js).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function calendar( \WP_REST_Request $request ) {
		$params = array();
		/**
		 * Filters the calendar attributes accepted by the REST endpoint.
		 *
		 * @param string[] $keys Keys.
		 */
		$keys = (array) apply_filters( 'cevreg_rest_calendar_keys', array( 'view', 'lang', 'month', 'date', 'nav', 'open', 'type', 'location', 'organizer', 'featured', 'limit', 'grid', 'hide_past', 'compact', 'page', 'f_type', 'f_location', 'f_organizer', 's', 'filters', 'search', 'switcher' ) );
		foreach ( $keys as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value && ! is_array( $value ) ) {
				$params[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		$state = Calendar::normalize( $params );
		$body  = Calendar::body( $state );
		return new \WP_REST_Response(
			array(
				'title'   => $body['title'],
				'html'    => $body['html'],
				'month'   => $state['month'],
				'date'    => $state['date'],
				'has_nav' => '' !== Calendar::view_unit( $state['view'] ),
			)
		);
	}

	/**
	 * GET /events?start=YYYY-MM-DD&end=YYYY-MM-DD&type=&location=&organizer=&search=
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function events( \WP_REST_Request $request ) {
		$tz    = wp_timezone();
		$start = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $request->get_param( 'start' ), $tz );
		$end   = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $request->get_param( 'end' ), $tz );
		$start = $start ? $start : new \DateTimeImmutable( 'today', $tz );
		$end   = $end && $end > $start ? $end->modify( '+1 day' ) : $start->modify( '+3 months' );
		if ( $end > $start->modify( '+13 months' ) ) {
			$end = $start->modify( '+13 months' );
		}

		$occs = Event_Query::occurrences(
			array(
				'from'      => $start,
				'to'        => $end,
				'type'      => array_filter( explode( ',', (string) $request->get_param( 'type' ) ) ),
				'location'  => array_filter( explode( ',', (string) $request->get_param( 'location' ) ) ),
				'organizer' => array_filter( explode( ',', (string) $request->get_param( 'organizer' ) ) ),
				'search'    => sanitize_text_field( (string) $request->get_param( 'search' ) ),
				'limit'     => 500,
			)
		);

		$out = array();
		foreach ( $occs as $occ ) {
			$e     = $occ->event;
			$loc   = Taxonomies::first( $e->id, Taxonomies::LOCATION );
			$out[] = array(
				'id'         => $e->id,
				'occurrence' => $occ->key(),
				'title'      => $e->title,
				'subtitle'   => $e->subtitle,
				'start'      => $occ->start->format( 'c' ),
				'end'        => $occ->end->format( 'c' ),
				'all_day'    => $e->all_day,
				'status'     => $e->status,
				'featured'   => $e->featured,
				'color'      => Taxonomies::color( $e ),
				'url'        => $occ->url(),
				'image'      => get_the_post_thumbnail_url( $e->id, 'medium_large' ) ? get_the_post_thumbnail_url( $e->id, 'medium_large' ) : null,
				'location'   => $loc ? array(
					'name'    => $loc['name'],
					'address' => $loc['address'],
					'lat'     => '' !== $loc['lat'] ? (float) $loc['lat'] : null,
					'lng'     => '' !== $loc['lng'] ? (float) $loc['lng'] : null,
				) : null,
				'types'      => wp_list_pluck( Taxonomies::types( $e->id ), 'name' ),
				'online'     => '' !== $e->virtual_url,
				'ics'        => Ics::download_url( $occ ),
			);
		}
		return new \WP_REST_Response( $out );
	}
}
