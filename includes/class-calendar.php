<?php
/**
 * Calendar views: month (accordion cards + optional grid), tiles, schedule, list and "happening now".
 *
 * Output is rendered on the server; calendar.js swaps the body through the REST API
 * when visitors navigate, filter or search.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Calendar renderer.
 */
class Calendar {

	const VIEWS = array( 'month', 'tiles', 'schedule', 'list', 'now' );

	/**
	 * Instance counter for unique IDs.
	 *
	 * @var int
	 */
	private static $instance = 0;

	/**
	 * View labels (admin, site language).
	 *
	 * @return array
	 */
	public static function view_labels() {
		/**
		 * Filters the available calendar views (key => admin label).
		 *
		 * @param array $labels Labels.
		 */
		return (array) apply_filters(
			'cevreg_view_labels',
			array(
				'month'    => __( 'Month', 'legba-event' ),
				'tiles'    => __( 'Tiles', 'legba-event' ),
				'schedule' => __( 'Schedule', 'legba-event' ),
				'list'     => __( 'Upcoming list', 'legba-event' ),
				'now'      => __( 'Happening now', 'legba-event' ),
			)
		);
	}

	/**
	 * Valid view keys.
	 *
	 * @return string[]
	 */
	public static function views() {
		return array_keys( self::view_labels() );
	}

	/**
	 * Navigation unit of a view (month, week, day, year) or '' when it has no period navigation.
	 *
	 * @param string $view View.
	 * @return string
	 */
	public static function view_unit( $view ) {
		$units = array(
			'month'    => 'month',
			'tiles'    => 'month',
			'schedule' => 'month',
		);
		/**
		 * Filters the navigation unit per view.
		 *
		 * @param array $units View => month|week|day|year.
		 */
		$units = (array) apply_filters( 'cevreg_view_units', $units );
		return isset( $units[ $view ] ) ? (string) $units[ $view ] : '';
	}

	/**
	 * Moves an anchor date by $delta units (0 = today). Pure.
	 *
	 * @param string $date  Y-m-d.
	 * @param string $unit  month|week|day|year.
	 * @param int    $delta Steps.
	 * @param string $today Y-m-d.
	 * @return string Y-m-d.
	 */
	public static function shift( $date, $unit, $delta, $today ) {
		if ( 0 === (int) $delta || '' === $unit ) {
			return 0 === (int) $delta ? $today : $date;
		}
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );
		if ( ! $d ) {
			return $today;
		}
		$delta = (int) $delta;
		switch ( $unit ) {
			case 'month':
				$d = $d->modify( 'first day of this month' )->modify( ( $delta > 0 ? '+' : '' ) . $delta . ' months' );
				break;
			case 'year':
				$d = $d->setDate( (int) $d->format( 'Y' ) + $delta, 1, 1 );
				break;
			case 'week':
				$d = $d->modify( ( $delta > 0 ? '+' : '' ) . ( 7 * $delta ) . ' days' );
				break;
			default:
				$d = $d->modify( ( $delta > 0 ? '+' : '' ) . $delta . ' days' );
		}
		return $d->format( 'Y-m-d' );
	}

	/**
	 * First day of the week: 0 (Sunday) … 6 (Saturday), from the plugin setting or the site.
	 *
	 * @return int
	 */
	public static function start_of_week() {
		$set = (string) Settings::get( 'week_start' );
		return in_array( $set, array( '0', '1', '2', '3', '4', '5', '6' ), true ) ? (int) $set : (int) get_option( 'start_of_week', 1 );
	}

	/**
	 * Whether registrations are closed for a date (started, or inside the closing window).
	 *
	 * @param Occurrence $occ Occurrence.
	 * @param int|null   $now Timestamp.
	 * @return bool
	 */
	public static function registration_closed( Occurrence $occ, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		return $occ->start->getTimestamp() - max( 0, (int) Settings::get( 'close_hours' ) ) * HOUR_IN_SECONDS <= $now;
	}

	/**
	 * Directions link for a location with the chosen service ('' when turned off).
	 *
	 * @param array $loc Location (address, lat, lng).
	 * @return string
	 */
	public static function directions_url( array $loc ) {
		$service = (string) Settings::get( 'directions' );
		$has_ll  = '' !== (string) $loc['lat'] && '' !== (string) $loc['lng'];
		$ll      = $has_ll ? (float) $loc['lat'] . ',' . (float) $loc['lng'] : '';
		$q       = rawurlencode( '' !== (string) $loc['address'] ? (string) $loc['address'] : $ll );
		switch ( $service ) {
			case 'none':
				return '';
			case 'google':
				return 'https://www.google.com/maps/dir/?api=1&destination=' . ( $has_ll ? rawurlencode( $ll ) : $q );
			case 'apple':
				return 'https://maps.apple.com/?daddr=' . ( $has_ll ? rawurlencode( $ll ) : $q );
			case 'waze':
				return $has_ll ? 'https://waze.com/ul?ll=' . rawurlencode( $ll ) . '&navigate=yes' : 'https://waze.com/ul?q=' . $q . '&navigate=yes';
		}
		return $has_ll
			? 'https://www.openstreetmap.org/directions?route=%3B' . rawurlencode( $ll ) . '#map=15/' . (float) $loc['lat'] . '/' . (float) $loc['lng']
			: 'https://www.openstreetmap.org/search?query=' . $q;
	}

	/**
	 * "Larger map" link for a point with the chosen service.
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return string
	 */
	public static function larger_map_url( $lat, $lng ) {
		$lat = (float) $lat;
		$lng = (float) $lng;
		switch ( (string) Settings::get( 'directions' ) ) {
			case 'google':
				return 'https://www.google.com/maps/search/?api=1&query=' . $lat . '%2C' . $lng;
			case 'apple':
				return 'https://maps.apple.com/?ll=' . $lat . ',' . $lng . '&q=' . $lat . ',' . $lng;
			case 'waze':
				return 'https://waze.com/ul?ll=' . $lat . '%2C' . $lng;
		}
		return 'https://www.openstreetmap.org/?mlat=' . $lat . '&mlon=' . $lng . '#map=16/' . $lat . '/' . $lng;
	}

	/**
	 * Ways to open event details.
	 *
	 * @return string[]
	 */
	public static function open_modes() {
		/**
		 * Filters the ways event details can open (accordion, page, …).
		 *
		 * @param string[] $modes Modes.
		 */
		return (array) apply_filters( 'cevreg_open_modes', array( 'accordion', 'page' ) );
	}

	/**
	 * Admin labels of the available opening modes.
	 *
	 * @return array
	 */
	public static function open_labels() {
		$all = array(
			'accordion' => __( 'In a sliding panel (accordion)', 'legba-event' ),
			'lightbox'  => __( 'In a pop-up window (lightbox)', 'legba-event' ),
			'page'      => __( 'On the event page', 'legba-event' ),
		);
		$out = array();
		foreach ( self::open_modes() as $mode ) {
			$out[ $mode ] = isset( $all[ $mode ] ) ? $all[ $mode ] : $mode;
		}
		return $out;
	}

	/**
	 * Translated string in a language mode.
	 *
	 * @param string   $mode Mode.
	 * @param callable $cb   Returns __( ... ).
	 * @return string
	 */
	private static function t( $mode, callable $cb ) {
		return I18n::text( $cb, $mode );
	}

	/**
	 * Status label.
	 *
	 * @param string $status Status.
	 * @param string $mode   Language mode.
	 * @return string
	 */
	public static function status_label( $status, $mode ) {
		switch ( $status ) {
			case 'cancelled':
				return self::t( $mode, static fn() => __( 'Cancelled', 'legba-event' ) );
			case 'postponed':
				return self::t( $mode, static fn() => __( 'Postponed', 'legba-event' ) );
			case 'rescheduled':
				return self::t( $mode, static fn() => __( 'Rescheduled', 'legba-event' ) );
			case 'online':
				return self::t( $mode, static fn() => __( 'Moved online', 'legba-event' ) );
		}
		return '';
	}

	/**
	 * Normalizes shortcode / block / REST attributes into a calendar state.
	 *
	 * @param array $atts Raw attributes.
	 * @return array
	 */
	public static function normalize( array $atts ) {
		$yes  = static function ( $key, $fallback ) use ( $atts ) {
			if ( ! isset( $atts[ $key ] ) || '' === $atts[ $key ] ) {
				return $fallback;
			}
			return in_array( strtolower( (string) $atts[ $key ] ), array( '1', 'yes', 'true', 'on' ), true );
		};
		$list = static function ( $key ) use ( $atts ) {
			if ( empty( $atts[ $key ] ) ) {
				return array();
			}
			$raw = is_array( $atts[ $key ] ) ? $atts[ $key ] : explode( ',', (string) $atts[ $key ] );
			return array_values( array_filter( array_map( 'sanitize_title', $raw ) ) );
		};
		$slug = static function ( $key ) use ( $atts ) {
			return isset( $atts[ $key ] ) ? sanitize_title( (string) $atts[ $key ] ) : '';
		};

		$views   = self::views();
		$default = in_array( Settings::get( 'default_view' ), $views, true ) ? Settings::get( 'default_view' ) : 'month';
		$view    = isset( $atts['view'] ) && in_array( $atts['view'], $views, true ) ? $atts['view'] : $default;
		$today   = wp_date( 'Y-m-d' );
		$date    = isset( $atts['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $atts['date'] ) ? (string) $atts['date'] : '';
		if ( '' === $date && isset( $atts['month'] ) && preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', (string) $atts['month'] ) ) {
			$date = $atts['month'] . '-01';
		}
		$date = '' === $date ? $today : $date;
		if ( isset( $atts['nav'] ) && '' !== $atts['nav'] ) {
			$date = self::shift( $date, self::view_unit( $view ), max( -120, min( 120, (int) $atts['nav'] ) ), $today );
		}
		$feat  = isset( $atts['featured'] ) && in_array( $atts['featured'], array( 'only', 'first' ), true ) ? $atts['featured'] : 'normal';
		$modes = self::open_modes();
		$open  = isset( $atts['open'] ) && in_array( $atts['open'], $modes, true ) ? $atts['open'] : ( in_array( Settings::get( 'open' ), $modes, true ) ? Settings::get( 'open' ) : 'accordion' );

		$state = array(
			'view'        => $view,
			'lang'        => I18n::normalize_mode( isset( $atts['lang'] ) && '' !== $atts['lang'] ? $atts['lang'] : Settings::get( 'lang' ) ),
			'date'        => $date,
			'month'       => substr( $date, 0, 7 ),
			'open'        => $open,
			'type'        => $list( 'type' ),
			'location'    => $list( 'location' ),
			'organizer'   => $list( 'organizer' ),
			'featured'    => $feat,
			'limit'       => isset( $atts['limit'] ) && (int) $atts['limit'] > 0 ? min( 100, (int) $atts['limit'] ) : ( 'now' === $view ? 3 : max( 1, (int) Settings::get( 'list_limit' ) ) ),
			'filters'     => $yes( 'filters', (bool) Settings::get( 'show_filters' ) ),
			'search'      => $yes( 'search', (bool) Settings::get( 'show_search' ) ),
			'switcher'    => $yes( 'switcher', true ),
			'grid'        => $yes( 'grid', true ),
			'hide_past'   => $yes( 'hide_past', (bool) Settings::get( 'hide_past' ) ),
			'compact'     => $yes( 'compact', false ),
			'page'        => isset( $atts['page'] ) ? max( 1, (int) $atts['page'] ) : 1,
			'f_type'      => $slug( 'f_type' ),
			'f_location'  => $slug( 'f_location' ),
			'f_organizer' => $slug( 'f_organizer' ),
			's'           => isset( $atts['s'] ) ? mb_substr( sanitize_text_field( (string) $atts['s'] ), 0, 80 ) : '',
		);
		/**
		 * Filters the normalized calendar state (add-on attributes go here).
		 *
		 * @param array $state State.
		 * @param array $atts  Raw attributes.
		 */
		return (array) apply_filters( 'cevreg_calendar_state', $state, $atts );
	}

	/**
	 * Full calendar markup (toolbar + body).
	 *
	 * @param array $atts Raw attributes.
	 * @return string
	 */
	public static function render( array $atts ) {
		$a    = self::normalize( $atts );
		$mode = $a['lang'];
		$id   = 'cevreg-cal-' . ( ++self::$instance );
		Assets::enqueue_front();

		$body  = self::body( $a );
		$state = $a;
		unset( $state['page'] );

		/**
		 * Filters extra CSS classes on the calendar wrapper.
		 *
		 * @param string[] $classes Classes.
		 * @param array    $a       State.
		 */
		$classes = (array) apply_filters( 'cevreg_calendar_classes', array( 'cevreg-cal', 'cevreg-style-' . Settings::get( 'card_style' ) ), $a );
		if ( $a['compact'] ) {
			$classes[] = 'is-compact';
		}
		$html  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" id="' . esc_attr( $id ) . '" data-view="' . esc_attr( $a['view'] ) . '" data-open="' . esc_attr( $a['open'] ) . '" data-has-nav="' . ( '' !== self::view_unit( $a['view'] ) ? '1' : '0' ) . '" data-cevreg-state="' . esc_attr( wp_json_encode( $state ) ) . '">';
		$html .= self::toolbar( $a, $body['title'] );
		$html .= '<div class="cevreg-cal__body" aria-live="polite">' . $body['html'] . '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * Toolbar: month navigation, view switcher, filters, search.
	 *
	 * @param array  $a     State.
	 * @param string $title Current title.
	 * @return string
	 */
	private static function toolbar( array $a, $title ) {
		$mode = $a['lang'];
		if ( $a['compact'] ) {
			return '';
		}
		$html  = '<div class="cevreg-cal__toolbar">';
		$html .= '<div class="cevreg-cal__nav">';
		$html .= '<button type="button" class="cevreg-btn cevreg-btn--icon" data-cevreg-nav="-1" aria-label="' . esc_attr( self::t( $mode, static fn() => __( 'Previous', 'legba-event' ) ) ) . '">‹</button>';
		$html .= '<h2 class="cevreg-cal__title">' . esc_html( $title ) . '</h2>';
		$html .= '<button type="button" class="cevreg-btn cevreg-btn--icon" data-cevreg-nav="1" aria-label="' . esc_attr( self::t( $mode, static fn() => __( 'Next', 'legba-event' ) ) ) . '">›</button>';
		$html .= '<button type="button" class="cevreg-btn cevreg-btn--ghost" data-cevreg-nav="0">' . esc_html( self::t( $mode, static fn() => __( 'Today', 'legba-event' ) ) ) . '</button>';
		$html .= '</div>';

		if ( $a['switcher'] ) {
			/**
			 * Filters the views offered in the view switcher (key => label in the calendar language).
			 *
			 * @param array  $labels Labels.
			 * @param string $mode   Language mode.
			 */
			$labels = (array) apply_filters(
				'cevreg_switcher_views',
				array(
					'month'    => self::t( $mode, static fn() => __( 'Month', 'legba-event' ) ),
					'tiles'    => self::t( $mode, static fn() => __( 'Tiles', 'legba-event' ) ),
					'schedule' => self::t( $mode, static fn() => __( 'Schedule', 'legba-event' ) ),
					'list'     => self::t( $mode, static fn() => __( 'Upcoming', 'legba-event' ) ),
				),
				$mode
			);
			$html  .= '<div class="cevreg-cal__views" role="group" aria-label="' . esc_attr( self::t( $mode, static fn() => __( 'View', 'legba-event' ) ) ) . '">';
			foreach ( $labels as $view => $label ) {
				$html .= '<button type="button" class="cevreg-btn cevreg-btn--seg" data-cevreg-view="' . esc_attr( $view ) . '" aria-pressed="' . ( $view === $a['view'] ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
			}
			$html .= '</div>';
		}

		if ( $a['filters'] || $a['search'] ) {
			$html .= '<div class="cevreg-cal__filters">';
			if ( $a['filters'] ) {
				$html .= self::filter_select( $a, 'f_type', Taxonomies::TYPE, $a['type'], self::t( $mode, static fn() => __( 'All types', 'legba-event' ) ) );
				$html .= self::filter_select( $a, 'f_location', Taxonomies::LOCATION, $a['location'], self::t( $mode, static fn() => __( 'All locations', 'legba-event' ) ) );
				$html .= self::filter_select( $a, 'f_organizer', Taxonomies::ORGANIZER, $a['organizer'], self::t( $mode, static fn() => __( 'All organizers', 'legba-event' ) ) );
			}
			if ( $a['search'] ) {
				$label = self::t( $mode, static fn() => __( 'Search events', 'legba-event' ) );
				$html .= '<input type="search" class="cevreg-input" data-cevreg-filter="s" value="' . esc_attr( $a['s'] ) . '" placeholder="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * One taxonomy filter (hidden when the calendar is already restricted to that taxonomy).
	 *
	 * @param array    $a          State.
	 * @param string   $key        State key.
	 * @param string   $taxonomy   Taxonomy.
	 * @param string[] $restricted Restriction from attributes.
	 * @param string   $all_label  "All" label.
	 * @return string
	 */
	private static function filter_select( array $a, $key, $taxonomy, array $restricted, $all_label ) {
		if ( count( $restricted ) === 1 ) {
			return '';
		}
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		);
		if ( $restricted ) {
			$args['slug'] = $restricted;
		}
		$terms = get_terms( $args );
		if ( ! is_array( $terms ) || count( $terms ) < 2 ) {
			return '';
		}
		$html = '<select class="cevreg-input" data-cevreg-filter="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $all_label ) . '"><option value="">' . esc_html( $all_label ) . '</option>';
		foreach ( $terms as $term ) {
			$html .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $a[ $key ], $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Body for the current state.
	 *
	 * @param array $a State.
	 * @return array{title: string, html: string}
	 */
	public static function body( array $a ) {
		$tz   = wp_timezone();
		$now  = new \DateTimeImmutable( 'now', $tz );
		$lang = I18n::date_lang( $a['lang'] );

		$base = array(
			'type'      => array_filter( array_merge( $a['type'], '' !== $a['f_type'] ? array( $a['f_type'] ) : array() ) ),
			'location'  => array_filter( array_merge( $a['location'], '' !== $a['f_location'] ? array( $a['f_location'] ) : array() ) ),
			'organizer' => array_filter( array_merge( $a['organizer'], '' !== $a['f_organizer'] ? array( $a['f_organizer'] ) : array() ) ),
			'search'    => $a['s'],
			'featured'  => $a['featured'],
		);
		// A filter narrows within the restriction: when both are set, keep only the filter value.
		foreach ( array( 'type', 'location', 'organizer' ) as $tax ) {
			if ( '' !== $a[ 'f_' . $tax ] ) {
				$base[ $tax ] = array( $a[ 'f_' . $tax ] );
			}
		}

		/**
		 * Renders an add-on view. Return array{title: string, html: string} to take over.
		 *
		 * @param array|null         $result Null.
		 * @param array              $a      State.
		 * @param array              $base   Query filters for Event_Query::occurrences().
		 * @param \DateTimeImmutable $now    Now.
		 */
		$custom = apply_filters( 'cevreg_render_view', null, $a, $base, $now );
		if ( is_array( $custom ) ) {
			return $custom;
		}

		switch ( $a['view'] ) {
			case 'list':
				$occs  = Event_Query::occurrences(
					$base + array(
						'from'   => $now,
						'to'     => $now->modify( '+' . max( 1, (int) Settings::get( 'months_ahead' ) ) . ' months' ),
						'limit'  => $a['limit'] + 1,
						'offset' => ( $a['page'] - 1 ) * $a['limit'],
					)
				);
				$more  = count( $occs ) > $a['limit'];
				$occs  = array_slice( $occs, 0, $a['limit'] );
				$title = self::t( $a['lang'], static fn() => __( 'Upcoming events', 'legba-event' ) );
				return array(
					'title' => $title,
					'html'  => self::view_list( $a, $occs, $more ),
				);

			case 'now':
				$live = array();
				foreach ( Event_Query::occurrences(
					$base + array(
						'from' => $now->modify( '-45 days' ),
						'to'   => $now->modify( '+1 minute' ),
					)
				) as $occ ) {
					if ( $occ->is_live( $now->getTimestamp() ) ) {
						$live[] = $occ;
					}
				}
				$next = Event_Query::occurrences(
					$base + array(
						'from'           => $now->modify( '+1 minute' ),
						'to'             => $now->modify( '+1 year' ),
						'limit'          => $a['limit'],
						'hide_cancelled' => true,
					)
				);
				$next = array_values(
					array_filter(
						$next,
						static function ( $o ) use ( $now ) {
							return $o->start > $now;
						}
					)
				);
				return array(
					'title' => self::t( $a['lang'], static fn() => __( 'Happening now', 'legba-event' ) ),
					'html'  => self::view_now( $a, $live, $next ),
				);
		}

		$first = \DateTimeImmutable::createFromFormat( '!Y-m-d', $a['month'] . '-01', $tz );
		$next  = $first->modify( 'first day of next month' );
		$occs  = Event_Query::occurrences(
			$base + array(
				'from' => $first,
				'to'   => $next,
			)
		);
		if ( $a['hide_past'] ) {
			$occs = array_values(
				array_filter(
					$occs,
					static function ( Occurrence $o ) use ( $now ) {
						return ! $o->is_past( $now->getTimestamp() );
					}
				)
			);
		}
		$title = I18n::date( $first, 'month_year', $lang );
		$title = mb_strtoupper( mb_substr( $title, 0, 1 ) ) . mb_substr( $title, 1 );

		if ( 'tiles' === $a['view'] ) {
			$html = self::view_tiles( $a, $occs );
		} elseif ( 'schedule' === $a['view'] ) {
			$html = self::view_schedule( $a, $occs );
		} else {
			$html = ( $a['grid'] && ! $a['compact'] ? self::grid( $a, $first, $occs, $now ) : '' ) . self::cards( $a, $occs );
		}
		return array(
			'title' => $title,
			'html'  => $html,
		);
	}

	/**
	 * Empty-state message.
	 *
	 * @param array $a State.
	 * @return string
	 */
	public static function empty_state( array $a ) {
		$has_filter = '' !== $a['s'] || '' !== $a['f_type'] || '' !== $a['f_location'] || '' !== $a['f_organizer'];
		$custom     = trim( (string) Settings::get( 'empty_message' ) );
		$text       = $has_filter
			? self::t( $a['lang'], static fn() => __( 'No events match your search.', 'legba-event' ) )
			: ( '' !== $custom ? $custom : self::t( $a['lang'], static fn() => __( 'No events for this period.', 'legba-event' ) ) );
		return '<div class="cevreg-empty"><span class="cevreg-empty__icon" aria-hidden="true"></span><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Month grid with event dots; clicking a day filters the cards below (calendar.js).
	 *
	 * @param array              $a     State.
	 * @param \DateTimeImmutable $first First day of the month.
	 * @param Occurrence[]       $occs  Occurrences.
	 * @param \DateTimeImmutable $now   Now.
	 * @return string
	 */
	private static function grid( array $a, \DateTimeImmutable $first, array $occs, \DateTimeImmutable $now ) {
		$lang   = I18n::date_lang( $a['lang'] );
		$by_day = array();
		foreach ( $occs as $occ ) {
			foreach ( $occ->days() as $day ) {
				$by_day[ $day ][] = $occ;
			}
		}
		$sow   = self::start_of_week();
		$sow   = 0 === $sow ? 7 : $sow;
		$lead  = ( (int) $first->format( 'N' ) - $sow + 7 ) % 7;
		$start = $first->modify( '-' . $lead . ' days' );
		$month = $first->format( 'm' );
		$today = $now->format( 'Y-m-d' );

		$html = '<div class="cevreg-grid" role="grid" aria-label="' . esc_attr( I18n::date( $first, 'month_year', $lang ) ) . '"><div class="cevreg-grid__head" role="row">';
		for ( $i = 0; $i < 7; $i++ ) {
			$html .= '<span role="columnheader">' . esc_html( I18n::date( $start->modify( '+' . $i . ' days' ), 'dow_short', $lang ) ) . '</span>';
		}
		$html .= '</div><div class="cevreg-grid__body">';

		$weeks = (int) ceil( ( $lead + (int) $first->format( 't' ) ) / 7 );
		for ( $i = 0; $i < $weeks * 7; $i++ ) {
			$day   = $start->modify( '+' . $i . ' days' );
			$key   = $day->format( 'Y-m-d' );
			$items = isset( $by_day[ $key ] ) ? $by_day[ $key ] : array();
			$class = 'cevreg-grid__day' . ( $day->format( 'm' ) !== $month ? ' is-out' : '' ) . ( $key === $today ? ' is-today' : '' ) . ( $items ? ' has-events' : '' );
			$label = I18n::date( $day, 'date_long', $lang );
			if ( $items ) {
				$dots = '';
				foreach ( array_slice( $items, 0, 3 ) as $occ ) {
					$color = Taxonomies::color( $occ->event );
					$dots .= '<i style="' . ( $color ? '--cevreg-event-color:' . esc_attr( $color ) : '' ) . '"></i>';
				}
				$count = count( $items );
				$html .= '<button type="button" role="gridcell" class="' . esc_attr( $class ) . '" data-cevreg-day="' . esc_attr( $key ) . '" aria-pressed="false" aria-label="' . esc_attr( $label . ' — ' . $count ) . '"><span>' . esc_html( $day->format( 'j' ) ) . '</span><span class="cevreg-grid__dots">' . $dots . '</span></button>';
			} else {
				$html .= '<span role="gridcell" class="' . esc_attr( $class ) . '"><span>' . esc_html( $day->format( 'j' ) ) . '</span></span>';
			}
		}
		return $html . '</div></div>';
	}

	/**
	 * Accordion cards.
	 *
	 * @param array        $a    State.
	 * @param Occurrence[] $occs Occurrences.
	 * @return string
	 */
	private static function cards( array $a, array $occs ) {
		if ( ! $occs ) {
			return self::empty_state( $a );
		}
		$html = '<div class="cevreg-cards">';
		foreach ( $occs as $occ ) {
			$html .= self::card( $occ, $a );
		}
		$reset = self::t( $a['lang'], static fn() => __( 'Show the whole month', 'legba-event' ) );
		return $html . '</div><p class="cevreg-dayfilter" hidden><button type="button" class="cevreg-btn cevreg-btn--ghost" data-cevreg-day-reset>' . esc_html( $reset ) . '</button></p>';
	}

	/**
	 * Badges for an occurrence.
	 *
	 * @param Occurrence $occ  Occurrence.
	 * @param string     $mode Mode.
	 * @return string
	 */
	public static function badges( Occurrence $occ, $mode ) {
		$e    = $occ->event;
		$html = '';
		if ( $occ->is_live( time() ) ) {
			$html .= '<span class="cevreg-badge cevreg-badge--live">' . esc_html( self::t( $mode, static fn() => __( 'Happening now', 'legba-event' ) ) ) . '</span>';
		}
		if ( 'scheduled' !== $e->status ) {
			$html .= '<span class="cevreg-badge cevreg-badge--' . esc_attr( $e->status ) . '">' . esc_html( self::status_label( $e->status, $mode ) ) . '</span>';
		}
		if ( $e->featured ) {
			/**
			 * Filters the label of the "Featured" badge.
			 *
			 * @param string $label Label in the calendar language.
			 * @param string $mode  Language mode.
			 */
			$html .= '<span class="cevreg-badge cevreg-badge--featured">★ ' . esc_html( (string) apply_filters( 'cevreg_featured_label', self::t( $mode, static fn() => __( 'Featured', 'legba-event' ) ), $mode ) ) . '</span>';
		}
		if ( '' !== $e->virtual_url && 'online' !== $e->status ) {
			$html .= '<span class="cevreg-badge cevreg-badge--virtual">' . esc_html( self::t( $mode, static fn() => __( 'Online', 'legba-event' ) ) ) . '</span>';
		}
		return $html ? '<span class="cevreg-badges">' . $html . '</span>' : '';
	}

	/**
	 * Time label for an occurrence.
	 *
	 * @param Occurrence $occ  Occurrence.
	 * @param string     $mode Mode.
	 * @return string
	 */
	public static function time_label( Occurrence $occ, $mode ) {
		return I18n::time_range(
			$occ->start,
			$occ->end,
			$occ->event->all_day,
			$occ->event->hide_end,
			I18n::date_lang( $mode ),
			self::t( $mode, static fn() => __( 'All day', 'legba-event' ) )
		);
	}

	/**
	 * Inline style carrying the event colour.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	public static function color_style( Event $event ) {
		$color = Taxonomies::color( $event );
		/**
		 * Filters the inline CSS of an event card/tile (custom properties only).
		 *
		 * @param string $style CSS.
		 * @param Event  $event Event.
		 */
		$style = (string) apply_filters( 'cevreg_card_style', $color ? '--cevreg-event-color:' . $color : '', $event );
		return '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';
	}

	/**
	 * One accordion card.
	 *
	 * @param Occurrence $occ Occurrence.
	 * @param array      $a   State.
	 * @return string
	 */
	public static function card( Occurrence $occ, array $a ) {
		$e     = $occ->event;
		$mode  = $a['lang'];
		$lang  = I18n::date_lang( $mode );
		$uid   = 'cevreg-p-' . $e->id . '-' . $occ->start->format( 'YmdHi' ) . '-' . wp_rand( 100, 999 );
		$loc   = Taxonomies::first( $e->id, Taxonomies::LOCATION );
		$where = $loc ? $loc['name'] : $e->location_text;
		$types = Taxonomies::types( $e->id );
		$class = 'cevreg-card' . ( $e->featured ? ' is-featured' : '' ) . ( 'cancelled' === $e->status ? ' is-cancelled' : '' ) . ( $occ->is_past( time() ) ? ' is-past' : '' );
		/**
		 * Filters a card's CSS classes.
		 *
		 * @param string     $class Classes.
		 * @param Occurrence $occ   Occurrence.
		 * @param array      $a     State.
		 */
		$class = (string) apply_filters( 'cevreg_card_class', $class, $occ, $a );
		/**
		 * Filters extra HTML placed before a card's title (icons…). Must be escaped.
		 *
		 * @param string     $html Html.
		 * @param Occurrence $occ  Occurrence.
		 */
		$icon = (string) apply_filters( 'cevreg_card_icon', '', $occ );

		$date  = '<span class="cevreg-date" aria-hidden="true"><span class="cevreg-date__dow">' . esc_html( I18n::date( $occ->start, 'dow_short', $lang ) ) . '</span>';
		$date .= '<span class="cevreg-date__day">' . esc_html( I18n::date( $occ->start, 'day', $lang ) ) . ( $occ->is_multiday() ? '<small>–' . esc_html( I18n::date( $occ->end, 'day', $lang ) ) . '</small>' : '' ) . '</span>';
		$date .= '<span class="cevreg-date__mon">' . esc_html( I18n::date( $occ->start, 'mon_short', $lang ) ) . '</span></span>';

		$meta = array( '<span class="cevreg-meta__time">' . esc_html( self::time_label( $occ, $mode ) ) . '</span>' );
		if ( '' !== $where ) {
			$meta[] = '<span class="cevreg-meta__where">' . esc_html( $where ) . '</span>';
		}
		if ( $e->registration['enabled'] && $e->price_from() > 0 ) {
			$meta[] = '<span class="cevreg-meta__price">' . esc_html( Payments::format( $e->price_from(), Payments::currency(), $lang ) ) . '</span>';
		}
		if ( $types && ! $a['compact'] ) {
			$meta[] = '<span class="cevreg-meta__types">' . esc_html( implode( ', ', wp_list_pluck( $types, 'name' ) ) ) . '</span>';
		}

		$page  = isset( $a['open'] ) && 'page' === $a['open'];
		$html  = '<article class="' . esc_attr( $class ) . '"' . self::color_style( $e ) . ' data-cevreg-days="' . esc_attr( implode( ' ', $occ->days() ) ) . '">';
		$html .= $page
			? '<h3 class="cevreg-card__h"><a class="cevreg-card__head" href="' . esc_url( $occ->url() ) . '">'
			: '<h3 class="cevreg-card__h"><button type="button" class="cevreg-card__head" aria-expanded="false" aria-controls="' . esc_attr( $uid ) . '">';
		$html .= $date . '<span class="cevreg-card__main">' . self::badges( $occ, $mode );
		$html .= '<span class="cevreg-card__title">' . $icon . esc_html( $e->title ) . '</span>';
		if ( '' !== $e->subtitle && ! $a['compact'] ) {
			$html .= '<span class="cevreg-card__subtitle">' . esc_html( $e->subtitle ) . '</span>';
		}
		$html .= '<span class="cevreg-meta">' . implode( '<span aria-hidden="true"> · </span>', $meta ) . '</span></span>';
		if ( $page ) {
			return $html . '<span class="cevreg-card__chev is-link" aria-hidden="true"></span></a></h3></article>';
		}
		$html .= '<span class="cevreg-card__chev" aria-hidden="true"></span></button></h3>';
		$html .= '<div class="cevreg-card__panel" id="' . esc_attr( $uid ) . '" hidden>' . self::details( $occ, $mode, true ) . '</div>';
		return $html . '</article>';
	}

	/**
	 * Detail block shared by cards and the single event page.
	 *
	 * @param Occurrence $occ     Occurrence.
	 * @param string     $mode    Language mode.
	 * @param bool       $in_card Inside a calendar card (adds image, excerpt, "more info").
	 * @return string
	 */
	public static function details( Occurrence $occ, $mode, $in_card ) {
		$e    = $occ->event;
		$lang = I18n::date_lang( $mode );
		$locs = Taxonomies::all( $e->id, Taxonomies::LOCATION );
		$orgs = Taxonomies::all( $e->id, Taxonomies::ORGANIZER );
		$now  = time();
		$html = '<div class="cevreg-details">';

		if ( 'scheduled' !== $e->status ) {
			$notices = array(
				'cancelled'   => self::t( $mode, static fn() => __( 'This event has been cancelled.', 'legba-event' ) ),
				'postponed'   => self::t( $mode, static fn() => __( 'This event has been postponed. A new date will be announced.', 'legba-event' ) ),
				'rescheduled' => self::t( $mode, static fn() => __( 'This event has a new date.', 'legba-event' ) ),
				'online'      => self::t( $mode, static fn() => __( 'This event now takes place online.', 'legba-event' ) ),
			);
			$html   .= '<p class="cevreg-notice cevreg-notice--' . esc_attr( $e->status ) . '">' . esc_html( $notices[ $e->status ] ) . '</p>';
		}

		if ( $in_card ) {
			$post = get_post( $e->id );
			if ( has_post_thumbnail( $e->id ) ) {
				$html .= '<div class="cevreg-details__img">' . get_the_post_thumbnail( $e->id, 'medium_large', array( 'loading' => 'lazy' ) ) . '</div>';
			}
			if ( $post ) {
				$words = (int) Settings::get( 'excerpt_words' );
				$text  = has_excerpt( $post ) ? $post->post_excerpt : ( $words > 0 ? wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), $words ) : '' );
				if ( '' !== trim( $text ) ) {
					$html .= '<p class="cevreg-details__desc">' . esc_html( $text ) . '</p>';
				}
			}
		}

		$rows   = array();
		$rows[] = array(
			self::t( $mode, static fn() => __( 'When', 'legba-event' ) ),
			esc_html( ucfirst( I18n::date( $occ->start, 'date_long', $lang ) ) . ( $occ->is_multiday() ? '' : ' · ' . self::time_label( $occ, $mode ) ) . ( $occ->is_multiday() ? ' → ' . I18n::date( $occ->end, 'date_long', $lang ) : '' ) ),
		);
		if ( $locs ) {
			$places = array();
			foreach ( $locs as $loc ) {
				$where = '<strong>' . esc_html( $loc['name'] ) . '</strong>';
				$route = self::directions_url( $loc );
				if ( '' !== $loc['address'] ) {
					$where .= '<br>' . esc_html( $loc['address'] );
				}
				if ( '' !== $route && ( '' !== $loc['address'] || '' !== (string) $loc['lat'] ) ) {
					$where .= ( '' !== $loc['address'] ? ' · ' : '<br>' ) . '<a class="cevreg-route" href="' . esc_url( $route ) . '" target="_blank" rel="noopener">' . esc_html( self::t( $mode, static fn() => __( 'Directions', 'legba-event' ) ) ) . ' ↗</a>';
				}
				$places[] = $where;
			}
			$rows[] = array( self::t( $mode, static fn() => __( 'Where', 'legba-event' ) ), implode( '<br><br>', $places ) );
		} elseif ( '' !== $e->location_text ) {
			$rows[] = array( self::t( $mode, static fn() => __( 'Where', 'legba-event' ) ), esc_html( $e->location_text ) );
		}
		if ( $orgs ) {
			$blocks = array();
			foreach ( $orgs as $org ) {
				$who = array( '<strong>' . esc_html( $org['name'] ) . '</strong>' );
				if ( '' !== $org['email'] ) {
					$who[] = '<a href="mailto:' . esc_attr( $org['email'] ) . '">' . esc_html( $org['email'] ) . '</a>';
				}
				if ( '' !== $org['phone'] ) {
					$who[] = '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $org['phone'] ) ) . '">' . esc_html( $org['phone'] ) . '</a>';
				}
				if ( '' !== $org['url'] ) {
					$who[] = '<a href="' . esc_url( $org['url'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $org['url'], PHP_URL_HOST ) ) . '</a>';
				}
				$blocks[] = implode( '<br>', $who );
			}
			$rows[] = array( count( $orgs ) > 1 ? self::t( $mode, static fn() => __( 'Organizers', 'legba-event' ) ) : self::t( $mode, static fn() => __( 'Organizer', 'legba-event' ) ), implode( '<br><br>', $blocks ) );
		}
		$types = Taxonomies::types( $e->id );
		if ( $types ) {
			$chips = '';
			foreach ( $types as $type ) {
				$chips .= '<span class="cevreg-chip"' . ( '' !== $type['color'] ? ' style="--cevreg-event-color:' . esc_attr( $type['color'] ) . '"' : '' ) . '>' . esc_html( $type['name'] ) . '</span>';
			}
			$rows[] = array( self::t( $mode, static fn() => __( 'Type', 'legba-event' ) ), $chips );
		}
		if ( $e->registration['enabled'] && $e->price_from() > 0 ) {
			/**
			 * Filters whether the price is a starting price (several ticket types).
			 *
			 * @param bool  $from  From price.
			 * @param Event $event Event.
			 */
			$from   = (bool) apply_filters( 'cevreg_price_is_from', false, $e );
			$amount = Payments::format( $e->price_from(), Payments::currency(), $lang );
			$rows[] = array(
				self::t( $mode, static fn() => __( 'Price', 'legba-event' ) ),
				esc_html(
					$from
						/* translators: %s: lowest price. */
						? sprintf( self::t( $mode, static fn() => __( 'From %1$s per person', 'legba-event' ) ), $amount )
						: $amount . ' ' . self::t( $mode, static fn() => __( 'per person', 'legba-event' ) )
				),
			);
		}
		if ( '' !== $e->virtual_url && 'cancelled' !== $e->status && ! $occ->is_past( $now ) ) {
			$rows[] = array(
				self::t( $mode, static fn() => __( 'Online', 'legba-event' ) ),
				'<a href="' . esc_url( $e->virtual_url ) . '" target="_blank" rel="noopener">' . esc_html( self::t( $mode, static fn() => __( 'Join the online meeting', 'legba-event' ) ) ) . ' ↗</a>',
			);
		}

		$html .= '<dl class="cevreg-info">';
		foreach ( $rows as $row ) {
			$html .= '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . $row[1] . '</dd></div>';
		}
		$html .= '</dl>';

		$points = array();
		foreach ( $locs as $loc ) {
			if ( '' !== $loc['lat'] && '' !== $loc['lng'] ) {
				$points[] = array(
					'lat'   => (float) $loc['lat'],
					'lng'   => (float) $loc['lng'],
					'title' => $loc['name'],
				);
			}
		}
		if ( $points && Settings::get( 'maps' ) && Settings::get( $in_card ? 'map_in_cards' : 'map_on_single' ) ) {
			$html .= '<div class="cevreg-mapwrap">' . self::map_html( $points, self::t( $mode, static fn() => __( 'Map', 'legba-event' ) ) . ': ' . implode( ', ', wp_list_pluck( $points, 'title' ) ) );
			if ( Settings::get( 'map_link' ) ) {
				$html .= '<a class="cevreg-map__more" href="' . esc_url( self::larger_map_url( $points[0]['lat'], $points[0]['lng'] ) ) . '" target="_blank" rel="noopener">' . esc_html( self::t( $mode, static fn() => __( 'Larger map', 'legba-event' ) ) ) . ' ↗</a>';
			}
			$html .= '</div>';
		}

		$html .= self::actions( $occ, $mode, $in_card );
		return $html . '</div>';
	}

	/**
	 * Map container read by calendar.js. Points: lat, lng, title, optional url and html (escaped).
	 *
	 * @param array  $points Points.
	 * @param string $label  Accessible label.
	 * @param string $extra  Extra class.
	 * @return string
	 */
	public static function map_html( array $points, $label, $extra = '' ) {
		$first = $points[0];
		return '<div class="cevreg-map ' . esc_attr( $extra ) . '" data-lat="' . esc_attr( $first['lat'] ) . '" data-lng="' . esc_attr( $first['lng'] ) . '" data-zoom="' . esc_attr( Settings::get( 'map_zoom' ) ) . '" data-title="' . esc_attr( $first['title'] ) . '" data-points="' . esc_attr( wp_json_encode( $points ) ) . '" role="region" aria-label="' . esc_attr( $label ) . '"></div>';
	}

	/**
	 * Registration status text and link for an occurrence, or '' when closed.
	 *
	 * @param Occurrence $occ  Occurrence.
	 * @param string     $mode Mode.
	 * @return array{label: string, note: string}|null
	 */
	public static function registration_state( Occurrence $occ, $mode ) {
		$e = $occ->event;
		if ( ! $e->registration['enabled'] || in_array( $e->status, array( 'cancelled', 'postponed' ), true ) || self::registration_closed( $occ ) ) {
			return null;
		}
		if ( $e->price_from() > 0 && ! Payments::methods() ) {
			return null;
		}
		$cap = $e->registration['capacity'];
		if ( $cap <= 0 ) {
			return array(
				'label' => self::t( $mode, static fn() => __( 'Register', 'legba-event' ) ),
				'note'  => '',
			);
		}
		$left = max( 0, $cap - Registration_Repository::taken( $e->id, $occ->key() ) );
		if ( $left > 0 ) {
			return array(
				'label' => self::t( $mode, static fn() => __( 'Register', 'legba-event' ) ),
				/* translators: %d: seats left. */
				'note'  => Settings::get( 'show_seats_left' ) ? sprintf( self::t( $mode, static fn() => _n( '%1$d seat left', '%1$d seats left', $left, 'legba-event' ) ), $left ) : '',
			);
		}
		if ( $e->registration['waitlist'] ) {
			return array(
				'label' => self::t( $mode, static fn() => __( 'Join the waitlist', 'legba-event' ) ),
				'note'  => self::t( $mode, static fn() => __( 'Full', 'legba-event' ) ),
			);
		}
		return array(
			'label' => '',
			'note'  => self::t( $mode, static fn() => __( 'Full', 'legba-event' ) ),
		);
	}

	/**
	 * Action buttons: register, more info, add to calendar, share.
	 *
	 * @param Occurrence $occ     Occurrence.
	 * @param string     $mode    Mode.
	 * @param bool       $in_card In a card.
	 * @return string
	 */
	private static function actions( Occurrence $occ, $mode, $in_card ) {
		$e    = $occ->event;
		$url  = $occ->url();
		$item = Ics::item( $occ );
		$html = '<div class="cevreg-actions">';

		$reg = self::registration_state( $occ, $mode );
		if ( $reg && $in_card ) {
			if ( '' !== $reg['label'] ) {
				$html .= '<a class="cevreg-btn cevreg-btn--primary" href="' . esc_url( $url . '#cevreg-form-' . $e->id ) . '">' . esc_html( $reg['label'] ) . '</a>';
			}
			if ( '' !== $reg['note'] ) {
				$html .= '<span class="cevreg-seats">' . esc_html( $reg['note'] ) . '</span>';
			}
		}
		if ( $in_card ) {
			$html .= '<a class="cevreg-btn" href="' . esc_url( $url ) . '">' . esc_html( self::t( $mode, static fn() => __( 'Event page', 'legba-event' ) ) ) . '</a>';
		}
		if ( '' !== $e->more_url ) {
			$html .= '<a class="cevreg-btn" href="' . esc_url( $e->more_url ) . '" target="_blank" rel="noopener">' . esc_html( self::t( $mode, static fn() => __( 'Learn more', 'legba-event' ) ) ) . ' ↗</a>';
		}
		if ( 'cancelled' !== $e->status && ! $occ->is_past( time() ) && Settings::get( 'show_add_calendar' ) ) {
			$html .= '<details class="cevreg-menu"><summary class="cevreg-btn">' . esc_html( self::t( $mode, static fn() => __( 'Add to calendar', 'legba-event' ) ) ) . '</summary><div class="cevreg-menu__list">';
			$html .= '<a href="' . esc_url( Ics::google_url( $item ) ) . '" target="_blank" rel="noopener">Google Agenda / Calendar</a>';
			$html .= '<a href="' . esc_url( Ics::download_url( $occ ) ) . '">Apple / Outlook (.ics)</a>';
			$html .= '</div></details>';
		}
		if ( Settings::get( 'share' ) ) {
			$share = rawurlencode( $url );
			$title = rawurlencode( $e->title );
			$links = array(
				'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $share,
				'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $share,
				'X'        => 'https://x.com/intent/post?url=' . $share . '&text=' . $title,
			);
			$html .= '<details class="cevreg-menu"><summary class="cevreg-btn">' . esc_html( self::t( $mode, static fn() => __( 'Share', 'legba-event' ) ) ) . '</summary><div class="cevreg-menu__list">';
			foreach ( $links as $name => $link ) {
				$html .= '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html( $name ) . '</a>';
			}
			$html .= '<a href="' . esc_url( 'mailto:?subject=' . $title . '&body=' . $share ) . '">' . esc_html( self::t( $mode, static fn() => __( 'Email', 'legba-event' ) ) ) . '</a>';
			$html .= '<button type="button" data-cevreg-copy="' . esc_attr( $url ) . '">' . esc_html( self::t( $mode, static fn() => __( 'Copy link', 'legba-event' ) ) ) . '</button>';
			$html .= '</div></details>';
		}
		/**
		 * Filters extra buttons in the event actions (escaped HTML).
		 *
		 * @param string     $extra   Html.
		 * @param Occurrence $occ     Occurrence.
		 * @param string     $mode    Language mode.
		 * @param bool       $in_card In a card.
		 */
		$html .= (string) apply_filters( 'cevreg_detail_actions', '', $occ, $mode, $in_card );
		return $html . '</div>';
	}

	/**
	 * Tiles view.
	 *
	 * @param array        $a    State.
	 * @param Occurrence[] $occs Occurrences.
	 * @return string
	 */
	private static function view_tiles( array $a, array $occs ) {
		if ( ! $occs ) {
			return self::empty_state( $a );
		}
		$lang = I18n::date_lang( $a['lang'] );
		$html = '<div class="cevreg-tiles">';
		foreach ( $occs as $occ ) {
			$e     = $occ->event;
			$img   = get_the_post_thumbnail_url( $e->id, 'medium_large' );
			$loc   = Taxonomies::first( $e->id, Taxonomies::LOCATION );
			$class = 'cevreg-tile' . ( $img ? ' has-image' : '' ) . ( $e->featured ? ' is-featured' : '' ) . ( 'cancelled' === $e->status ? ' is-cancelled' : '' );
			$html .= '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $occ->url() ) . '"' . self::color_style( $e ) . '>';
			$html .= '<span class="cevreg-tile__media"' . ( $img ? ' style="background-image:url(' . esc_url( $img ) . ')"' : '' ) . '></span>';
			$html .= '<span class="cevreg-tile__date"><b>' . esc_html( I18n::date( $occ->start, 'day', $lang ) ) . '</b>' . esc_html( I18n::date( $occ->start, 'mon_short', $lang ) ) . '</span>';
			$html .= '<span class="cevreg-tile__body">' . self::badges( $occ, $a['lang'] );
			$html .= '<span class="cevreg-tile__title">' . esc_html( $e->title ) . '</span>';
			$html .= '<span class="cevreg-meta">' . esc_html( self::time_label( $occ, $a['lang'] ) ) . ( $loc ? ' · ' . esc_html( $loc['name'] ) : '' ) . '</span>';
			$html .= '</span></a>';
		}
		return $html . '</div>';
	}

	/**
	 * Schedule (agenda) view: grouped by day.
	 *
	 * @param array        $a    State.
	 * @param Occurrence[] $occs Occurrences.
	 * @return string
	 */
	private static function view_schedule( array $a, array $occs ) {
		if ( ! $occs ) {
			return self::empty_state( $a );
		}
		$lang   = I18n::date_lang( $a['lang'] );
		$groups = array();
		foreach ( $occs as $occ ) {
			$groups[ $occ->start->format( 'Y-m-d' ) ][] = $occ;
		}
		$today = wp_date( 'Y-m-d' );
		$html  = '<div class="cevreg-schedule">';
		foreach ( $groups as $day => $items ) {
			$date  = $items[0]->start;
			$html .= '<section class="cevreg-schedule__day' . ( $day === $today ? ' is-today' : '' ) . '">';
			$html .= '<h3 class="cevreg-schedule__date"><span>' . esc_html( I18n::date( $date, 'day', $lang ) ) . '</span>' . esc_html( ucfirst( I18n::date( $date, 'dow', $lang ) ) . ' · ' . I18n::date( $date, 'mon_short', $lang ) ) . '</h3><div class="cevreg-cards">';
			foreach ( $items as $occ ) {
				$html .= self::card( $occ, array( 'compact' => true ) + $a );
			}
			$html .= '</div></section>';
		}
		return $html . '</div>';
	}

	/**
	 * Upcoming list with "load more".
	 *
	 * @param array        $a    State.
	 * @param Occurrence[] $occs Occurrences.
	 * @param bool         $more More pages.
	 * @return string
	 */
	private static function view_list( array $a, array $occs, $more ) {
		if ( ! $occs && 1 === $a['page'] ) {
			return self::empty_state( $a );
		}
		$html = '<div class="cevreg-cards" data-cevreg-list>';
		foreach ( $occs as $occ ) {
			$html .= self::card( $occ, $a );
		}
		$html .= '</div>';
		if ( $more ) {
			$html .= '<p class="cevreg-more"><button type="button" class="cevreg-btn" data-cevreg-more="' . esc_attr( $a['page'] + 1 ) . '">' . esc_html( self::t( $a['lang'], static fn() => __( 'Load more events', 'legba-event' ) ) ) . '</button></p>';
		}
		return $html;
	}

	/**
	 * "Happening now" view.
	 *
	 * @param array        $a    State.
	 * @param Occurrence[] $live Live occurrences.
	 * @param Occurrence[] $next Next occurrences.
	 * @return string
	 */
	private static function view_now( array $a, array $live, array $next ) {
		$mode = $a['lang'];
		$html = '<div class="cevreg-now">';
		if ( $live ) {
			$html .= '<div class="cevreg-cards">';
			foreach ( $live as $occ ) {
				$mins = (int) ceil( ( $occ->end->getTimestamp() - time() ) / 60 );
				$left = $mins >= 120 ? sprintf(
					/* translators: %d: hours. */
					self::t( $mode, static fn() => __( 'Ends in about %1$d h', 'legba-event' ) ),
					(int) round( $mins / 60 )
				) : sprintf(
					/* translators: %d: minutes. */
					self::t( $mode, static fn() => __( 'Ends in %1$d min', 'legba-event' ) ),
					$mins
				);
				$html .= '<div class="cevreg-now__item"><p class="cevreg-now__left"><span class="cevreg-pulse" aria-hidden="true"></span>' . esc_html( $left ) . '</p>' . self::card( $occ, $a ) . '</div>';
			}
			$html .= '</div>';
		} else {
			$html .= '<p class="cevreg-empty">' . esc_html( self::t( $mode, static fn() => __( 'Nothing is happening right now.', 'legba-event' ) ) ) . '</p>';
		}
		if ( $next ) {
			$html .= '<h3 class="cevreg-now__next">' . esc_html( self::t( $mode, static fn() => __( 'Coming up next', 'legba-event' ) ) ) . '</h3><div class="cevreg-cards">';
			foreach ( $next as $occ ) {
				$html .= self::card( $occ, $a );
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}
}
