<?php
/**
 * Locations, organizers and event types, with their extra fields.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Taxonomies.
 */
class Taxonomies {

	const LOCATION  = 'cevreg_location';
	const ORGANIZER = 'cevreg_organizer';
	const TYPE      = 'cevreg_type';

	/**
	 * Extra term fields per taxonomy: key => [label callback, input type].
	 *
	 * @return array
	 */
	private static function fields() {
		return array(
			self::LOCATION  => array(
				'address' => array( __( 'Address', 'legba-event' ), 'text' ),
				'lat'     => array( __( 'Latitude', 'legba-event' ), 'text' ),
				'lng'     => array( __( 'Longitude', 'legba-event' ), 'text' ),
				'url'     => array( __( 'Website', 'legba-event' ), 'url' ),
			),
			self::ORGANIZER => array(
				'email' => array( __( 'Email', 'legba-event' ), 'email' ),
				'phone' => array( __( 'Phone', 'legba-event' ), 'text' ),
				'url'   => array( __( 'Website', 'legba-event' ), 'url' ),
			),
			self::TYPE      => array(
				'color' => array( __( 'Color', 'legba-event' ), 'color' ),
			),
		);
	}

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		foreach ( array( self::LOCATION, self::ORGANIZER, self::TYPE ) as $taxonomy ) {
			add_action( $taxonomy . '_add_form_fields', array( __CLASS__, 'add_fields' ) );
			add_action( $taxonomy . '_edit_form_fields', array( __CLASS__, 'edit_fields' ), 10, 2 );
			add_action( 'created_' . $taxonomy, array( __CLASS__, 'save' ) );
			add_action( 'edited_' . $taxonomy, array( __CLASS__, 'save' ) );
		}
	}

	/**
	 * Registers the three taxonomies.
	 */
	public static function register() {
		$common = array(
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
		);
		register_taxonomy(
			self::LOCATION,
			Event_Post_Type::POST_TYPE,
			$common + array(
				'labels'       => array(
					'name'          => __( 'Locations', 'legba-event' ),
					'singular_name' => __( 'Location', 'legba-event' ),
					'add_new_item'  => __( 'Add new location', 'legba-event' ),
					'edit_item'     => __( 'Edit location', 'legba-event' ),
				),
				'hierarchical' => false,
				/**
				 * Filters whether an event can have several locations (checkboxes instead of radio buttons).
				 *
				 * @param bool $multiple Default false.
				 */
				'meta_box_cb'  => apply_filters( 'cevreg_multiple_locations', false ) ? null : array( __CLASS__, 'single_select_box' ),
				'rewrite'      => array( 'slug' => _x( 'event-location', 'URL slug', 'legba-event' ) ),
			)
		);
		register_taxonomy(
			self::ORGANIZER,
			Event_Post_Type::POST_TYPE,
			$common + array(
				'labels'       => array(
					'name'          => __( 'Organizers', 'legba-event' ),
					'singular_name' => __( 'Organizer', 'legba-event' ),
					'add_new_item'  => __( 'Add new organizer', 'legba-event' ),
					'edit_item'     => __( 'Edit organizer', 'legba-event' ),
				),
				'hierarchical' => false,
				'rewrite'      => array( 'slug' => _x( 'event-organizer', 'URL slug', 'legba-event' ) ),
			)
		);
		register_taxonomy(
			self::TYPE,
			Event_Post_Type::POST_TYPE,
			$common + array(
				'labels'       => array(
					'name'          => __( 'Event types', 'legba-event' ),
					'singular_name' => __( 'Event type', 'legba-event' ),
					'add_new_item'  => __( 'Add new event type', 'legba-event' ),
					'edit_item'     => __( 'Edit event type', 'legba-event' ),
				),
				'hierarchical' => true,
				'rewrite'      => array( 'slug' => _x( 'event-type', 'URL slug', 'legba-event' ) ),
			)
		);
	}

	/**
	 * Location meta box: one location per event (radio list).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function single_select_box( $post ) {
		$terms   = get_terms(
			array(
				'taxonomy'   => self::LOCATION,
				'hide_empty' => false,
			)
		);
		$current = wp_get_object_terms( $post->ID, self::LOCATION, array( 'fields' => 'ids' ) );
		$current = $current && ! is_wp_error( $current ) ? (int) $current[0] : 0;
		echo '<div style="max-height:200px;overflow:auto">';
		printf( '<label style="display:block"><input type="radio" name="tax_input[%1$s][]" value="" %2$s> %3$s</label>', esc_attr( self::LOCATION ), checked( 0, $current, false ), esc_html__( 'None', 'legba-event' ) );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			printf( '<label style="display:block"><input type="radio" name="tax_input[%1$s][]" value="%2$s" %3$s> %4$s</label>', esc_attr( self::LOCATION ), esc_attr( $term->name ), checked( $term->term_id, $current, false ), esc_html( $term->name ) );
		}
		echo '</div>';
		printf(
			'<p><a href="%1$s" target="_blank">%2$s</a></p>',
			esc_url( admin_url( 'edit-tags.php?taxonomy=' . self::LOCATION . '&post_type=' . Event_Post_Type::POST_TYPE ) ),
			esc_html__( 'Manage locations', 'legba-event' )
		);
	}

	/**
	 * Fields on the "add term" form.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public static function add_fields( $taxonomy ) {
		wp_nonce_field( 'cevreg_term', 'cevreg_term_nonce' );
		foreach ( self::fields()[ $taxonomy ] as $key => $conf ) {
			echo '<div class="form-field">';
			self::input( $taxonomy, $key, $conf, '' );
			echo '</div>';
		}
		if ( self::LOCATION === $taxonomy ) {
			self::geocode_ui();
		}
	}

	/**
	 * Fields on the "edit term" form.
	 *
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 */
	public static function edit_fields( $term, $taxonomy ) {
		wp_nonce_field( 'cevreg_term', 'cevreg_term_nonce' );
		foreach ( self::fields()[ $taxonomy ] as $key => $conf ) {
			echo '<tr class="form-field"><th scope="row">';
			printf( '<label for="cevreg_term_%1$s">%2$s</label></th><td>', esc_attr( $key ), esc_html( $conf[0] ) );
			self::input( $taxonomy, $key, $conf, (string) get_term_meta( $term->term_id, 'cevreg_' . $key, true ), false );
			echo '</td></tr>';
		}
		if ( self::LOCATION === $taxonomy ) {
			echo '<tr class="form-field"><th></th><td>';
			self::geocode_ui();
			echo '</td></tr>';
		}
	}

	/**
	 * One input.
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $key        Field key.
	 * @param array  $conf       [label, type].
	 * @param string $value      Value.
	 * @param bool   $with_label Print a label.
	 */
	private static function input( $taxonomy, $key, array $conf, $value, $with_label = true ) {
		if ( $with_label ) {
			printf( '<label for="cevreg_term_%1$s">%2$s</label>', esc_attr( $key ), esc_html( $conf[0] ) );
		}
		$type  = 'color' === $conf[1] ? 'text' : $conf[1];
		$class = 'color' === $conf[1] ? 'cevreg-color' : '';
		printf(
			'<input type="%1$s" id="cevreg_term_%2$s" name="cevreg_term[%2$s]" value="%3$s" class="%4$s">',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( $value ),
			esc_attr( $class )
		);
	}

	/**
	 * "Find on map" button and preview (admin.js).
	 */
	private static function geocode_ui() {
		printf(
			'<p><button type="button" class="button" id="cevreg-geocode">%1$s</button> <span id="cevreg-geocode-status" class="description"></span></p><div id="cevreg-admin-map" style="height:220px;max-width:600px;display:none"></div><p class="description">%2$s</p>',
			esc_html__( 'Find coordinates from the address', 'legba-event' ),
			esc_html__( 'Uses the free OpenStreetMap Nominatim service. You can also drag the marker.', 'legba-event' )
		);
	}

	/**
	 * Saves term fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save( $term_id ) {
		$nonce = isset( $_POST['cevreg_term_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['cevreg_term_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'cevreg_term' ) || ! current_user_can( 'manage_categories' ) || ! isset( $_POST['cevreg_term'] ) || ! is_array( $_POST['cevreg_term'] ) ) {
			return;
		}
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) || ! isset( self::fields()[ $term->taxonomy ] ) ) {
			return;
		}
		$input = map_deep( wp_unslash( $_POST['cevreg_term'] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( self::fields()[ $term->taxonomy ] as $key => $conf ) {
			$value = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
			switch ( $conf[1] ) {
				case 'email':
					$value = is_email( $value ) ? sanitize_email( $value ) : '';
					break;
				case 'url':
					$value = esc_url_raw( $value );
					break;
				case 'color':
					$value = Event::sanitize_color( $value );
					break;
				default:
					if ( in_array( $key, array( 'lat', 'lng' ), true ) ) {
						$value = is_numeric( $value ) && abs( (float) $value ) <= ( 'lat' === $key ? 90 : 180 ) ? (string) round( (float) $value, 6 ) : '';
					}
			}
			update_term_meta( $term_id, 'cevreg_' . $key, $value );
		}
	}

	/**
	 * First term of a taxonomy for an event, with its meta.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $taxonomy Taxonomy.
	 * @return array|null name, slug, url(archive), description, meta...
	 */
	public static function first( $event_id, $taxonomy ) {
		$terms = get_the_terms( $event_id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}
		return self::term_data( $terms[0] );
	}

	/**
	 * Every term of a taxonomy for an event, with meta.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $taxonomy Taxonomy.
	 * @return array[]
	 */
	public static function all( $event_id, $taxonomy ) {
		$terms = get_the_terms( $event_id, $taxonomy );
		return ( $terms && ! is_wp_error( $terms ) ) ? array_map( array( __CLASS__, 'term_data' ), $terms ) : array();
	}

	/**
	 * Term data with meta.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	public static function term_data( \WP_Term $term ) {
		$data = array(
			'id'          => $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'link'        => get_term_link( $term ),
		);
		foreach ( array_keys( self::fields()[ $term->taxonomy ] ) as $key ) {
			$data[ $key ] = (string) get_term_meta( $term->term_id, 'cevreg_' . $key, true );
		}
		return $data;
	}

	/**
	 * All type terms of an event.
	 *
	 * @param int $event_id Event ID.
	 * @return array[]
	 */
	public static function types( $event_id ) {
		$terms = get_the_terms( $event_id, self::TYPE );
		return ( $terms && ! is_wp_error( $terms ) ) ? array_map( array( __CLASS__, 'term_data' ), $terms ) : array();
	}

	/**
	 * Plain-text location: "Name, address" (or legacy free text).
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	public static function location_label( Event $event ) {
		$loc = self::first( $event->id, self::LOCATION );
		if ( $loc ) {
			return trim( $loc['name'] . ( '' !== $loc['address'] ? ', ' . $loc['address'] : '' ) );
		}
		return $event->location_text;
	}

	/**
	 * Effective colour: event colour, else first type colour, else ''.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	public static function color( Event $event ) {
		if ( '' !== $event->color ) {
			return $event->color;
		}
		foreach ( self::types( $event->id ) as $type ) {
			if ( '' !== $type['color'] ) {
				return $type['color'];
			}
		}
		return '';
	}
}
