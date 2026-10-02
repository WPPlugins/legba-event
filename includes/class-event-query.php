<?php
/**
 * Finds events in a date range and expands them into occurrences.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Event query.
 */
class Event_Query {

	/**
	 * Occurrences matching the arguments, sorted by start.
	 *
	 * @param array $args Arguments: from and to (DateTimeImmutable, to is exclusive), type, location and organizer (slug lists), search, featured (normal|first|only), hide_cancelled, limit (0 = none), offset.
	 * @return Occurrence[]
	 */
	public static function occurrences( array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'type'           => array(),
				'location'       => array(),
				'organizer'      => array(),
				'search'         => '',
				'featured'       => 'normal',
				'hide_cancelled' => false,
				'limit'          => 0,
				'offset'         => 0,
			)
		);

		$from = $args['from'];
		$to   = $args['to'];

		$query = array(
			'post_type'              => Event_Post_Type::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded, IDs only.
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => true,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array(
					'key'     => '_cevreg_start_ts',
					'value'   => $to->getTimestamp(),
					'compare' => '<',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => '_cevreg_series_end_ts',
					'value'   => $from->getTimestamp(),
					'compare' => '>=',
					'type'    => 'NUMERIC',
				),
			),
		);

		$tax = array();
		foreach ( array(
			'type'      => Taxonomies::TYPE,
			'location'  => Taxonomies::LOCATION,
			'organizer' => Taxonomies::ORGANIZER,
		) as $arg => $taxonomy ) {
			$slugs = array_filter( array_map( 'sanitize_title', (array) $args[ $arg ] ) );
			if ( $slugs ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $slugs,
				);
			}
		}
		if ( $tax ) {
			$query['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$query['s'] = trim( (string) $args['search'] );
		}

		/**
		 * Filters the WP_Query arguments used to find events.
		 *
		 * @param array $query Query arguments.
		 * @param array $args  Calendar arguments.
		 */
		$query = apply_filters( 'cevreg_event_query_args', $query, $args );

		$ids = get_posts( $query );
		$out = array();
		foreach ( $ids as $id ) {
			$event = Event::get( $id );
			if ( ! $event ) {
				continue;
			}
			if ( 'only' === $args['featured'] && ! $event->featured ) {
				continue;
			}
			if ( $args['hide_cancelled'] && 'cancelled' === $event->status ) {
				continue;
			}
			foreach ( $event->occurrences_between( $from, $to ) as $occ ) {
				$out[] = $occ;
			}
		}

		$featured_first = 'first' === $args['featured'];
		usort(
			$out,
			static function ( Occurrence $a, Occurrence $b ) use ( $featured_first ) {
				if ( $featured_first && $a->event->featured !== $b->event->featured ) {
					return $a->event->featured ? -1 : 1;
				}
				$cmp = $a->start->getTimestamp() <=> $b->start->getTimestamp();
				return 0 !== $cmp ? $cmp : strcasecmp( $a->event->title, $b->event->title );
			}
		);

		if ( $args['offset'] > 0 || $args['limit'] > 0 ) {
			$out = array_slice( $out, max( 0, (int) $args['offset'] ), $args['limit'] > 0 ? (int) $args['limit'] : null );
		}
		return $out;
	}

	/**
	 * Stores the range index used by occurrences() for one event.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function reindex( $post_id ) {
		Event::forget( $post_id );
		$event = Event::get( $post_id );
		if ( ! $event ) {
			return;
		}
		$range = $event->index_range();
		update_post_meta( $post_id, '_cevreg_start_ts', $range['start'] );
		update_post_meta( $post_id, '_cevreg_series_end_ts', $range['end'] );
	}
}
