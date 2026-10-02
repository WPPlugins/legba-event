<?php
/**
 * Script and style registration.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Assets.
 */
class Assets {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'register' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin' ) );
	}

	/**
	 * Registers every handle.
	 */
	public static function register() {
		if ( wp_style_is( 'cevreg-front', 'registered' ) ) {
			return;
		}
		$url = CEVREG_URL . 'assets/';
		$ver = CEVREG_VERSION;
		wp_register_style( 'cevreg-leaflet', $url . 'vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_register_script( 'cevreg-leaflet', $url . 'vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_register_style( 'cevreg-front', $url . 'css/frontend.css', array(), $ver );
		wp_add_inline_style( 'cevreg-front', Settings::css_variables() );
		wp_register_script( 'cevreg-calendar', $url . 'js/calendar.js', array(), $ver, true );
		$tiles = Options::tile_providers();
		$tile  = isset( $tiles[ Settings::get( 'map_tiles' ) ] ) ? $tiles[ Settings::get( 'map_tiles' ) ] : $tiles['osm'];
		wp_localize_script(
			'cevreg-calendar',
			'cevregCalendar',
			array(
				'rest'    => esc_url_raw( rest_url( Rest::NS . '/calendar' ) ),
				'leaflet' => array(
					'js'  => $url . 'vendor/leaflet/leaflet.js?ver=1.9.4',
					'css' => $url . 'vendor/leaflet/leaflet.css?ver=1.9.4',
				),
				'tiles'   => $tile[0],
				'attrib'  => $tile[1],
				'maxZoom' => $tile[2],
				'scroll'  => (bool) Settings::get( 'map_scroll_zoom' ),
				'marker'  => (string) Settings::get( 'marker_color' ),
				'copied'  => I18n::text( static fn() => __( 'Link copied', 'legba-event' ), Settings::get( 'lang' ) ),
			)
		);
		wp_register_script( 'cevreg-block', $url . 'js/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), $ver, true );
		wp_localize_script(
			'cevreg-block',
			'cevregBlock',
			array(
				'views' => Calendar::view_labels(),
				'opens' => Calendar::open_labels(),
				'terms' => self::term_options(),
			)
		);
		wp_set_script_translations( 'cevreg-block', 'legba-event', CEVREG_DIR . 'languages' );
	}

	/**
	 * Term choices for the block inspector.
	 *
	 * @return array
	 */
	private static function term_options() {
		if ( ! is_admin() ) {
			return array();
		}
		$out = array();
		foreach ( array(
			'type'      => Taxonomies::TYPE,
			'location'  => Taxonomies::LOCATION,
			'organizer' => Taxonomies::ORGANIZER,
		) as $key => $taxonomy ) {
			$terms       = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);
			$out[ $key ] = array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$out[ $key ][] = array(
					'value' => $term->slug,
					'label' => $term->name,
				);
			}
		}
		return $out;
	}

	/**
	 * Front-end assets (the calendar script lazy-loads Leaflet when a map is shown).
	 */
	public static function enqueue_front() {
		self::register();
		wp_enqueue_style( 'cevreg-front' );
		wp_enqueue_script( 'cevreg-calendar' );
	}

	/**
	 * Admin assets on event screens.
	 */
	public static function admin() {
		$screen = get_current_screen();
		if ( ! $screen || Event_Post_Type::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		if ( false !== strpos( (string) $screen->id, Settings::PAGE ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'cevreg-leaflet' );
		wp_enqueue_style( 'cevreg-admin', CEVREG_URL . 'assets/css/admin.css', array(), CEVREG_VERSION );
		wp_enqueue_script( 'cevreg-admin', CEVREG_URL . 'assets/js/admin.js', array( 'wp-color-picker', 'cevreg-leaflet' ), CEVREG_VERSION, true );
		wp_localize_script(
			'cevreg-admin',
			'cevregAdmin',
			array(
				'tiles'    => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'maps'     => (bool) Settings::get( 'maps' ),
				'country'  => strtolower( preg_replace( '/[^a-zA-Z,]/', '', (string) Settings::get( 'geocode_country' ) ) ),
				'notFound' => __( 'Address not found. Check the spelling or enter the coordinates.', 'legba-event' ),
				'found'    => __( 'Coordinates found. Drag the marker to adjust.', 'legba-event' ),
				'copied'   => __( 'Copied!', 'legba-event' ),
				'fonts'    => Options::font_stacks(),
			)
		);
	}
}
