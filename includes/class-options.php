<?php
/**
 * Declarative settings: each option is described once (tab, section, type, default, label)
 * and gets its default value, sanitizing and admin field from this schema.
 *
 * Add-ons register more options with the cevreg_option_fields filter.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Options schema.
 */
class Options {

	/**
	 * Map tile providers: key => [url, attribution, max zoom].
	 *
	 * @return array
	 */
	public static function tile_providers() {
		$osm = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
		return array(
			'osm'           => array( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', $osm, 19 ),
			'carto_light'   => array( 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', $osm . ' &copy; <a href="https://carto.com/attributions">CARTO</a>', 20 ),
			'carto_dark'    => array( 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', $osm . ' &copy; <a href="https://carto.com/attributions">CARTO</a>', 20 ),
			'carto_voyager' => array( 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', $osm . ' &copy; <a href="https://carto.com/attributions">CARTO</a>', 20 ),
			'osm_hot'       => array( 'https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', $osm . ', Humanitarian OpenStreetMap Team', 19 ),
			'topo'          => array( 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', $osm . ', SRTM | &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)', 17 ),
		);
	}

	/**
	 * Font stacks for the "Font" option.
	 *
	 * @return array
	 */
	public static function font_stacks() {
		return array(
			'inherit'  => '',
			'system'   => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
			'humanist' => 'Seravek,"Gill Sans Nova",Ubuntu,Calibri,"DejaVu Sans",source-sans-pro,sans-serif',
			'rounded'  => 'ui-rounded,"SF Pro Rounded","Hiragino Maru Gothic ProN",Quicksand,Comfortaa,Manjari,"Arial Rounded MT","Arial Rounded MT Bold",Calibri,source-sans-pro,sans-serif',
			'serif'    => 'Charter,"Bitstream Charter","Sitka Text",Cambria,Georgia,serif',
			'mono'     => 'ui-monospace,"Cascadia Code","Source Code Pro",Menlo,Consolas,"DejaVu Sans Mono",monospace',
		);
	}

	/**
	 * Every option (core + add-ons).
	 *
	 * Field keys: tab, section, type (bool|int|select|text|textarea|color|email|url|page|term|image|slug),
	 * default, label, desc, choices (select), min/max/suffix (int), taxonomy (term), placeholder.
	 *
	 * @return array
	 */
	public static function fields() {
		/**
		 * Filters the option schema (add-ons add their own options).
		 *
		 * @param array $fields key => field.
		 */
		return (array) apply_filters( 'cevreg_option_fields', self::core_fields() );
	}

	/**
	 * Default values of every option.
	 *
	 * @return array
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::fields() as $key => $f ) {
			$out[ $key ] = $f['default'];
		}
		return $out;
	}

	/**
	 * Core options (10 per tab: General, Appearance, Maps, Registrations, Proposals).
	 *
	 * @return array
	 */
	private static function core_fields() {
		$g  = __( 'Calendar behavior', 'legba-event' );
		$a1 = __( 'Typography and colors', 'legba-event' );
		$a2 = __( 'Cards and buttons', 'legba-event' );
		$m1 = __( 'Map look', 'legba-event' );
		$m2 = __( 'Where maps appear', 'legba-event' );
		$r1 = __( 'Registration form', 'legba-event' );
		$r2 = __( 'After registration', 'legba-event' );
		$s1 = __( 'Proposal form', 'legba-event' );
		$s2 = __( 'Review and follow-up', 'legba-event' );

		return array(
			/* ---------- General ---------- */
			'week_start'         => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'select',
				'default' => 'site',
				'label'   => __( 'First day of the week', 'legba-event' ),
				'choices' => array(
					'site' => __( 'Same as the site (Settings → General)', 'legba-event' ),
					'1'    => __( 'Monday', 'legba-event' ),
					'0'    => __( 'Sunday', 'legba-event' ),
					'6'    => __( 'Saturday', 'legba-event' ),
				),
			),
			'time_format'        => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'select',
				'default' => 'auto',
				'label'   => __( 'Time format', 'legba-event' ),
				'choices' => array(
					'auto' => __( 'By language (18 h 30 in French, 6:30 PM in English)', 'legba-event' ),
					'24'   => __( '24-hour clock (18:30)', 'legba-event' ),
					'12'   => __( '12-hour clock (6:30 PM)', 'legba-event' ),
				),
			),
			'list_limit'         => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'int',
				'default' => 10,
				'min'     => 1,
				'max'     => 100,
				'label'   => __( 'Events per page in lists', 'legba-event' ),
				'desc'    => __( 'Used by the "Upcoming list" view when the shortcode sets no limit.', 'legba-event' ),
			),
			'months_ahead'       => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'int',
				'default' => 24,
				'min'     => 1,
				'max'     => 60,
				'suffix'  => __( 'months', 'legba-event' ),
				'label'   => __( 'How far ahead lists look', 'legba-event' ),
			),
			'excerpt_words'      => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'int',
				'default' => 45,
				'min'     => 0,
				'max'     => 200,
				'suffix'  => __( 'words', 'legba-event' ),
				'label'   => __( 'Summary length in cards', 'legba-event' ),
				'desc'    => __( '0 hides the summary. An excerpt written on the event is always used as is.', 'legba-event' ),
			),
			'empty_message'      => array(
				'tab'         => 'general',
				'section'     => $g,
				'type'        => 'text',
				'default'     => '',
				'label'       => __( 'Message when there are no events', 'legba-event' ),
				'placeholder' => __( 'No events for this period.', 'legba-event' ),
				'desc'        => __( 'Leave empty for the bilingual default message.', 'legba-event' ),
			),
			'show_filters'       => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Filter bar', 'legba-event' ),
				'desc'    => __( 'Show the type, location and organizer filters by default (a shortcode can still override it).', 'legba-event' ),
			),
			'show_search'        => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Search box', 'legba-event' ),
				'desc'    => __( 'Show the search box by default.', 'legba-event' ),
			),
			'show_add_calendar'  => array(
				'tab'     => 'general',
				'section' => $g,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( '"Add to calendar" button', 'legba-event' ),
				'desc'    => __( 'Google Calendar link and .ics file for Apple and Outlook.', 'legba-event' ),
			),
			'event_slug'         => array(
				'tab'         => 'general',
				'section'     => $g,
				'type'        => 'slug',
				'default'     => '',
				'label'       => __( 'Address of event pages', 'legba-event' ),
				'placeholder' => 'events',
				'desc'        => __( 'The word in event links, e.g. /evenements/my-event/. Leave empty for the default. Links update automatically.', 'legba-event' ),
			),

			/* ---------- Appearance ---------- */
			'font_family'        => array(
				'tab'     => 'appearance',
				'section' => $a1,
				'type'    => 'select',
				'default' => 'inherit',
				'label'   => __( 'Font', 'legba-event' ),
				'choices' => array(
					'inherit'  => __( 'Same as the theme', 'legba-event' ),
					'system'   => __( 'System (clean, fast)', 'legba-event' ),
					'humanist' => __( 'Humanist (friendly)', 'legba-event' ),
					'rounded'  => __( 'Rounded', 'legba-event' ),
					'serif'    => __( 'Serif (classic)', 'legba-event' ),
					'mono'     => __( 'Monospace', 'legba-event' ),
				),
				'desc'    => __( 'Fonts already installed on devices: nothing is downloaded.', 'legba-event' ),
			),
			'font_scale'         => array(
				'tab'     => 'appearance',
				'section' => $a1,
				'type'    => 'int',
				'default' => 100,
				'min'     => 80,
				'max'     => 130,
				'suffix'  => '%',
				'label'   => __( 'Text size', 'legba-event' ),
			),
			'color_scheme'       => array(
				'tab'     => 'appearance',
				'section' => $a1,
				'type'    => 'select',
				'default' => 'auto',
				'label'   => __( 'Color scheme', 'legba-event' ),
				'choices' => array(
					'auto'  => __( 'Follow the theme', 'legba-event' ),
					'light' => __( 'Always light', 'legba-event' ),
					'dark'  => __( 'Always dark', 'legba-event' ),
				),
			),
			'surface_color'      => array(
				'tab'     => 'appearance',
				'section' => $a1,
				'type'    => 'color',
				'default' => '',
				'label'   => __( 'Card background', 'legba-event' ),
				'desc'    => __( 'Leave empty for a transparent background that blends with the theme.', 'legba-event' ),
			),
			'shadow'             => array(
				'tab'     => 'appearance',
				'section' => $a2,
				'type'    => 'select',
				'default' => 'soft',
				'label'   => __( 'Shadows', 'legba-event' ),
				'choices' => array(
					'none'   => __( 'None (flat)', 'legba-event' ),
					'soft'   => __( 'Soft', 'legba-event' ),
					'medium' => __( 'Medium', 'legba-event' ),
					'strong' => __( 'Strong', 'legba-event' ),
				),
			),
			'date_style'         => array(
				'tab'     => 'appearance',
				'section' => $a2,
				'type'    => 'select',
				'default' => 'rounded',
				'label'   => __( 'Date badge shape', 'legba-event' ),
				'choices' => array(
					'rounded' => __( 'Rounded square', 'legba-event' ),
					'square'  => __( 'Square', 'legba-event' ),
					'circle'  => __( 'Circle', 'legba-event' ),
					'outline' => __( 'Outline', 'legba-event' ),
				),
			),
			'button_style'       => array(
				'tab'     => 'appearance',
				'section' => $a2,
				'type'    => 'select',
				'default' => 'rounded',
				'label'   => __( 'Button shape', 'legba-event' ),
				'choices' => array(
					'rounded' => __( 'Rounded', 'legba-event' ),
					'pill'    => __( 'Pill', 'legba-event' ),
					'square'  => __( 'Square', 'legba-event' ),
				),
			),
			'density'            => array(
				'tab'     => 'appearance',
				'section' => $a2,
				'type'    => 'select',
				'default' => 'comfortable',
				'label'   => __( 'Spacing', 'legba-event' ),
				'choices' => array(
					'compact'     => __( 'Compact', 'legba-event' ),
					'comfortable' => __( 'Comfortable', 'legba-event' ),
					'spacious'    => __( 'Spacious', 'legba-event' ),
				),
			),
			'hover_effect'       => array(
				'tab'     => 'appearance',
				'section' => $a2,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Hover effect', 'legba-event' ),
				'desc'    => __( 'Cards lift slightly under the mouse.', 'legba-event' ),
			),
			'animation'          => array(
				'tab'     => 'appearance',
				'section' => $a2,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Animations', 'legba-event' ),
				'desc'    => __( 'Events fade in when the calendar changes. Turned off for visitors who ask their device for less motion.', 'legba-event' ),
			),

			/* ---------- Maps ---------- */
			'map_tiles'          => array(
				'tab'     => 'maps',
				'section' => $m1,
				'type'    => 'select',
				'default' => 'osm',
				'label'   => __( 'Map style', 'legba-event' ),
				'choices' => array(
					'osm'           => __( 'OpenStreetMap (standard)', 'legba-event' ),
					'carto_light'   => __( 'Light (CARTO Positron)', 'legba-event' ),
					'carto_dark'    => __( 'Dark (CARTO Dark Matter)', 'legba-event' ),
					'carto_voyager' => __( 'Colorful (CARTO Voyager)', 'legba-event' ),
					'osm_hot'       => __( 'Humanitarian (HOT)', 'legba-event' ),
					'topo'          => __( 'Topographic (OpenTopoMap)', 'legba-event' ),
				),
				'desc'    => __( 'All free, no API key. Tiles are loaded from the chosen provider when a visitor opens a map.', 'legba-event' ),
			),
			'map_height'         => array(
				'tab'     => 'maps',
				'section' => $m1,
				'type'    => 'int',
				'default' => 240,
				'min'     => 150,
				'max'     => 700,
				'suffix'  => 'px',
				'label'   => __( 'Map height', 'legba-event' ),
			),
			'marker_color'       => array(
				'tab'     => 'maps',
				'section' => $m1,
				'type'    => 'color',
				'default' => '',
				'label'   => __( 'Marker color', 'legba-event' ),
				'desc'    => __( 'Leave empty for the classic blue pin. With a color, pins take this color.', 'legba-event' ),
			),
			'map_grayscale'      => array(
				'tab'     => 'maps',
				'section' => $m1,
				'type'    => 'bool',
				'default' => 0,
				'label'   => __( 'Black and white map', 'legba-event' ),
				'desc'    => __( 'Discreet background that makes colored markers stand out.', 'legba-event' ),
			),
			'map_scroll_zoom'    => array(
				'tab'     => 'maps',
				'section' => $m1,
				'type'    => 'bool',
				'default' => 0,
				'label'   => __( 'Zoom with the mouse wheel', 'legba-event' ),
				'desc'    => __( 'Off by default so the page scrolls normally over maps.', 'legba-event' ),
			),
			'map_in_cards'       => array(
				'tab'     => 'maps',
				'section' => $m2,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Map in calendar cards', 'legba-event' ),
			),
			'map_on_single'      => array(
				'tab'     => 'maps',
				'section' => $m2,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Map on event pages', 'legba-event' ),
			),
			'directions'         => array(
				'tab'     => 'maps',
				'section' => $m2,
				'type'    => 'select',
				'default' => 'osm',
				'label'   => __( '"Directions" link opens', 'legba-event' ),
				'choices' => array(
					'osm'    => 'OpenStreetMap',
					'google' => 'Google Maps',
					'apple'  => 'Apple Plans / Maps',
					'waze'   => 'Waze',
					'none'   => __( 'No directions link', 'legba-event' ),
				),
			),
			'map_link'           => array(
				'tab'     => 'maps',
				'section' => $m2,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( '"Larger map" link', 'legba-event' ),
				'desc'    => __( 'Adds a link under each map to open it full screen with the same service as directions.', 'legba-event' ),
			),
			'geocode_country'    => array(
				'tab'         => 'maps',
				'section'     => $m2,
				'type'        => 'text',
				'default'     => '',
				'label'       => __( 'Address search limited to', 'legba-event' ),
				'placeholder' => 'ca',
				'desc'        => __( 'Two-letter country codes separated by commas (ca, us, fr, ht) for the "Find on map" button of locations. Empty = whole world.', 'legba-event' ),
			),

			/* ---------- Registrations ---------- */
			'phone_field'        => array(
				'tab'     => 'reg',
				'section' => $r1,
				'type'    => 'select',
				'default' => 'optional',
				'label'   => __( 'Phone field', 'legba-event' ),
				'choices' => array(
					'optional' => __( 'Optional', 'legba-event' ),
					'required' => __( 'Required', 'legba-event' ),
					'hidden'   => __( 'Hidden', 'legba-event' ),
				),
			),
			'notes_field'        => array(
				'tab'     => 'reg',
				'section' => $r1,
				'type'    => 'bool',
				'default' => 0,
				'label'   => __( 'Comments field', 'legba-event' ),
				'desc'    => __( 'Lets people add a note (allergies, accessibility needs…). Shown in the registration list, the CSV export and the notification email.', 'legba-event' ),
			),
			'consent'            => array(
				'tab'     => 'reg',
				'section' => $r1,
				'type'    => 'bool',
				'default' => 0,
				'label'   => __( 'Consent checkbox', 'legba-event' ),
				'desc'    => __( 'People must tick it to register (privacy law, photo release…).', 'legba-event' ),
			),
			'consent_text'       => array(
				'tab'         => 'reg',
				'section'     => $r1,
				'type'        => 'textarea',
				'default'     => '',
				'label'       => __( 'Consent text', 'legba-event' ),
				'placeholder' => __( 'I agree that my information is used to manage my registration.', 'legba-event' ),
				'desc'        => __( 'Leave empty for the bilingual default text.', 'legba-event' ),
			),
			'show_seats_left'    => array(
				'tab'     => 'reg',
				'section' => $r1,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Show seats left', 'legba-event' ),
				'desc'    => __( '"5 seats left" under the button and in cards.', 'legba-event' ),
			),
			'close_hours'        => array(
				'tab'     => 'reg',
				'section' => $r1,
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 720,
				'suffix'  => __( 'hours before the start', 'legba-event' ),
				'label'   => __( 'Close registrations', 'legba-event' ),
				'desc'    => __( '0 = open until the event starts.', 'legba-event' ),
			),
			'default_capacity'   => array(
				'tab'     => 'reg',
				'section' => $r1,
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 100000,
				'label'   => __( 'Capacity of new events', 'legba-event' ),
				'desc'    => __( 'Pre-filled on new events. 0 = unlimited.', 'legba-event' ),
			),
			'thank_you_page'     => array(
				'tab'     => 'reg',
				'section' => $r2,
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Thank-you page', 'legba-event' ),
				'desc'    => __( 'After a free registration, send people to this page instead of showing the message on the form.', 'legba-event' ),
			),
			'bcc_email'          => array(
				'tab'     => 'reg',
				'section' => $r2,
				'type'    => 'email',
				'default' => '',
				'label'   => __( 'Copy of confirmations (Bcc)', 'legba-event' ),
				'desc'    => __( 'Receive a hidden copy of every confirmation, reminder and ticket sent to registrants.', 'legba-event' ),
			),
			'self_cancel'        => array(
				'tab'     => 'reg',
				'section' => $r2,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Cancel link in emails', 'legba-event' ),
				'desc'    => __( 'People can cancel their own registration until the event starts. The seat goes to the waitlist automatically.', 'legba-event' ),
			),

			/* ---------- Proposals ---------- */
			'sub_guidelines'     => array(
				'tab'     => 'sub',
				'section' => $s1,
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Guidelines shown above the form', 'legba-event' ),
				'desc'    => __( 'What kind of events you accept, deadlines, rules…', 'legba-event' ),
			),
			'sub_desc_min'       => array(
				'tab'     => 'sub',
				'section' => $s1,
				'type'    => 'int',
				'default' => 10,
				'min'     => 0,
				'max'     => 2000,
				'suffix'  => __( 'characters', 'legba-event' ),
				'label'   => __( 'Minimum description length', 'legba-event' ),
			),
			'sub_default_type'   => array(
				'tab'      => 'sub',
				'section'  => $s1,
				'type'     => 'term',
				'taxonomy' => 'cevreg_type',
				'default'  => 0,
				'label'    => __( 'Default event type', 'legba-event' ),
				'desc'     => __( 'Given to proposals when the person chooses no type.', 'legba-event' ),
			),
			'sub_allow_online'   => array(
				'tab'     => 'sub',
				'section' => $s1,
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Online meeting link field', 'legba-event' ),
			),
			'sub_image_required' => array(
				'tab'     => 'sub',
				'section' => $s1,
				'type'    => 'bool',
				'default' => 0,
				'label'   => __( 'Image required', 'legba-event' ),
			),
			'sub_image_mb'       => array(
				'tab'     => 'sub',
				'section' => $s1,
				'type'    => 'int',
				'default' => 3,
				'min'     => 1,
				'max'     => 20,
				'suffix'  => __( 'MB', 'legba-event' ),
				'label'   => __( 'Maximum image size', 'legba-event' ),
			),
			'sub_max_hourly'     => array(
				'tab'     => 'sub',
				'section' => $s2,
				'type'    => 'int',
				'default' => 5,
				'min'     => 1,
				'max'     => 100,
				'suffix'  => __( 'per hour', 'legba-event' ),
				'label'   => __( 'Proposals allowed per visitor', 'legba-event' ),
				'desc'    => __( 'Protection against spam. Trusted partners have no limit.', 'legba-event' ),
			),
			'sub_notify_email'   => array(
				'tab'     => 'sub',
				'section' => $s2,
				'type'    => 'email',
				'default' => '',
				'label'   => __( 'Send new proposals to', 'legba-event' ),
				'desc'    => __( 'Leave empty to use the registration notification address.', 'legba-event' ),
			),
			'sub_success_msg'    => array(
				'tab'     => 'sub',
				'section' => $s2,
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Thank-you message', 'legba-event' ),
				'desc'    => __( 'Shown after a proposal is sent. Leave empty for the bilingual default message.', 'legba-event' ),
			),
			'sub_trash_days'     => array(
				'tab'     => 'sub',
				'section' => $s2,
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 365,
				'suffix'  => __( 'days', 'legba-event' ),
				'label'   => __( 'Move old pending proposals to the trash after', 'legba-event' ),
				'desc'    => __( '0 = never. Proposals whose date has passed and that are still waiting for review go to the trash (you can restore them for 30 days).', 'legba-event' ),
			),
		);
	}

	/**
	 * Sanitizes one value against its field. Pure apart from WP sanitizers.
	 *
	 * @param array $f   Field.
	 * @param mixed $raw Raw value (null when absent from the form).
	 * @return mixed
	 */
	public static function clean( array $f, $raw ) {
		switch ( $f['type'] ) {
			case 'bool':
				return empty( $raw ) ? 0 : 1;
			case 'int':
				if ( null === $raw || '' === $raw ) {
					return (int) $f['default'];
				}
				return min( isset( $f['max'] ) ? (int) $f['max'] : PHP_INT_MAX, max( isset( $f['min'] ) ? (int) $f['min'] : 0, (int) $raw ) );
			case 'select':
				$raw = is_scalar( $raw ) ? (string) $raw : '';
				return isset( $f['choices'][ $raw ] ) ? $raw : $f['default'];
			case 'color':
				return Event::sanitize_color( is_scalar( $raw ) ? (string) $raw : '' );
			case 'email':
				$email = is_scalar( $raw ) ? sanitize_email( (string) $raw ) : '';
				return is_email( $email ) ? $email : '';
			case 'url':
				return is_scalar( $raw ) ? esc_url_raw( trim( (string) $raw ), array( 'http', 'https' ) ) : '';
			case 'page':
			case 'term':
			case 'image':
				return is_scalar( $raw ) ? absint( $raw ) : 0;
			case 'slug':
				return is_scalar( $raw ) ? mb_substr( sanitize_title( (string) $raw ), 0, 40 ) : '';
			case 'textarea':
				return is_scalar( $raw ) ? mb_substr( sanitize_textarea_field( (string) $raw ), 0, 3000 ) : '';
			default:
				return is_scalar( $raw ) ? mb_substr( sanitize_text_field( (string) $raw ), 0, 250 ) : '';
		}
	}

	/**
	 * Sanitizes every schema option from the submitted form.
	 *
	 * @param array $out Values sanitized so far.
	 * @param array $in  Raw input.
	 * @return array
	 */
	public static function sanitize( array $out, array $in ) {
		foreach ( self::fields() as $key => $f ) {
			$out[ $key ] = self::clean( $f, isset( $in[ $key ] ) ? $in[ $key ] : null );
		}
		return $out;
	}

	/**
	 * Tabs that hold at least one schema option, with their sections.
	 *
	 * @param string $tab Tab key.
	 * @return array section label => [key => field]
	 */
	public static function sections( $tab ) {
		$out = array();
		foreach ( self::fields() as $key => $f ) {
			if ( $tab === $f['tab'] ) {
				$out[ $f['section'] ][ $key ] = $f;
			}
		}
		return $out;
	}

	/**
	 * Prints the options of a tab as cards.
	 *
	 * @param string $tab  Tab key.
	 * @param array  $s    Settings.
	 * @param string $name Option name.
	 */
	public static function render( $tab, array $s, $name ) {
		foreach ( self::sections( $tab ) as $section => $fields ) {
			echo '<div class="cevreg-box"><h2 class="cevreg-box__h">' . esc_html( $section ) . '</h2><table class="form-table" role="presentation">';
			foreach ( $fields as $key => $f ) {
				self::row( $key, $f, isset( $s[ $key ] ) ? $s[ $key ] : $f['default'], $name );
			}
			echo '</table></div>';
		}
	}

	/**
	 * One settings row.
	 *
	 * @param string $key   Key.
	 * @param array  $f     Field.
	 * @param mixed  $value Value.
	 * @param string $name  Option name.
	 */
	private static function row( $key, array $f, $value, $name ) {
		$id    = 'cevreg-o-' . $key;
		$field = $name . '[' . $key . ']';
		$desc  = isset( $f['desc'] ) ? '<p class="description">' . esc_html( $f['desc'] ) . '</p>' : '';
		$ph    = isset( $f['placeholder'] ) ? ' placeholder="' . esc_attr( $f['placeholder'] ) . '"' : '';
		echo '<tr class="cevreg-o cevreg-o--' . esc_attr( $f['type'] ) . '"><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label></th><td>';
		switch ( $f['type'] ) {
			case 'bool':
				echo '<label class="cevreg-switch"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="1"' . checked( ! empty( $value ), true, false ) . '><span class="cevreg-switch__ui" aria-hidden="true"></span></label>';
				break;
			case 'int':
				echo '<input type="number" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( (int) $value ) . '" min="' . esc_attr( isset( $f['min'] ) ? (int) $f['min'] : 0 ) . '"' . ( isset( $f['max'] ) ? ' max="' . esc_attr( (int) $f['max'] ) . '"' : '' ) . '>';
				if ( isset( $f['suffix'] ) ) {
					echo ' <span class="cevreg-suffix">' . esc_html( $f['suffix'] ) . '</span>';
				}
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '">';
				foreach ( $f['choices'] as $v => $label ) {
					echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
				break;
			case 'color':
				echo '<input type="text" class="cevreg-color" data-default-color="" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '">';
				break;
			case 'textarea':
				echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '"' . $ph . '>' . esc_textarea( (string) $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph escaped above.
				break;
			case 'page':
				wp_dropdown_pages(
					array(
						'name'              => esc_attr( $field ),
						'id'                => esc_attr( $id ),
						'selected'          => (int) $value,
						'show_option_none'  => esc_html__( '— None —', 'legba-event' ),
						'option_none_value' => '0',
					)
				);
				break;
			case 'term':
				$terms = get_terms(
					array(
						'taxonomy'   => $f['taxonomy'],
						'hide_empty' => false,
					)
				);
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '"><option value="0">' . esc_html__( '— None —', 'legba-event' ) . '</option>';
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					echo '<option value="' . esc_attr( $term->term_id ) . '"' . selected( (int) $value, (int) $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
				}
				echo '</select>';
				break;
			case 'image':
				$src = $value ? wp_get_attachment_image_url( (int) $value, 'thumbnail' ) : '';
				echo '<div class="cevreg-media" data-cevreg-media><input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( (int) $value ) . '">';
				echo '<img src="' . esc_url( $src ? $src : '' ) . '" alt=""' . ( $src ? '' : ' hidden' ) . '> ';
				echo '<button type="button" class="button" data-cevreg-media-pick>' . esc_html__( 'Choose an image', 'legba-event' ) . '</button> ';
				echo '<button type="button" class="button-link" data-cevreg-media-clear' . ( $value ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'legba-event' ) . '</button></div>';
				break;
			default:
				$type = 'email' === $f['type'] ? 'email' : ( 'url' === $f['type'] ? 'url' : 'text' );
				echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( (string) $value ) . '"' . $ph . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph escaped above.
		}
		echo $desc . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Front-end CSS built from the Appearance and Maps options. Values are whitelisted or numeric.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function front_css( array $s ) {
		$w   = '.cevreg-cal,.cevreg-single,.cevreg-form';
		$css = '';

		$fonts = self::font_stacks();
		if ( ! empty( $fonts[ $s['font_family'] ] ) ) {
			$css .= $w . ',.cevreg-cal .cevreg-btn,.cevreg-cal .cevreg-input,.cevreg-form .cevreg-btn{font-family:' . $fonts[ $s['font_family'] ] . '}';
		}
		if ( 100 !== (int) $s['font_scale'] ) {
			$css .= $w . '{font-size:' . ( (int) $s['font_scale'] ) . '%}';
		}
		if ( 'dark' === $s['color_scheme'] ) {
			$css .= $w . '{color-scheme:dark;background:#0f172a;color:#e2e8f0}.cevreg-cal{padding:1.25rem;border-radius:var(--cevreg-radius,12px)}';
		} elseif ( 'light' === $s['color_scheme'] ) {
			$css .= $w . '{color-scheme:light;background:#fff;color:#1e293b}.cevreg-cal{padding:1.25rem;border-radius:var(--cevreg-radius,12px)}';
		}
		if ( '' !== $s['surface_color'] ) {
			$css .= '.cevreg-card,.cevreg-tile,.cevreg-grid,.cevreg-form,.cevreg-single .cevreg-details,.cevreg-my__item{background:' . $s['surface_color'] . '}';
		}

		$shadows = array(
			'none'   => 'none',
			'soft'   => '0 1px 2px rgba(15,23,42,.05),0 4px 14px rgba(15,23,42,.06)',
			'medium' => '0 2px 4px rgba(15,23,42,.06),0 10px 28px rgba(15,23,42,.12)',
			'strong' => '0 4px 8px rgba(15,23,42,.10),0 18px 44px rgba(15,23,42,.20)',
		);
		$sh      = isset( $shadows[ $s['shadow'] ] ) ? $shadows[ $s['shadow'] ] : 'none';
		$css    .= ':root{--cevreg-shadow:' . $sh . '}';

		if ( 'square' === $s['date_style'] ) {
			$css .= '.cevreg-date,.cevreg-tile__date{border-radius:3px}';
		} elseif ( 'circle' === $s['date_style'] ) {
			$css .= '.cevreg-date{width:3.9rem;height:3.9rem;border-radius:50%;align-content:center;padding:0}.cevreg-date .cevreg-date__dow{display:none}.cevreg-date--lg{width:5rem;height:5rem}.cevreg-tile__date{border-radius:50%;width:3.4rem;height:3.4rem;align-content:center;padding:0}';
		} elseif ( 'outline' === $s['date_style'] ) {
			$css .= '.cevreg-cal .cevreg-date,.cevreg-single .cevreg-date{background:transparent;color:inherit;box-shadow:inset 0 0 0 2px var(--cevreg-event-color)}';
		}

		if ( 'pill' === $s['button_style'] ) {
			$css .= '.cevreg-btn,.cevreg-input{border-radius:999px}.cevreg-btn--seg{border-radius:0}.cevreg-btn--seg:first-child{border-radius:999px 0 0 999px}.cevreg-btn--seg:last-child{border-radius:0 999px 999px 0}';
		} elseif ( 'square' === $s['button_style'] ) {
			$css .= '.cevreg-btn,.cevreg-btn--seg:first-child,.cevreg-btn--seg:last-child,.cevreg-input{border-radius:3px}';
		}

		if ( 'compact' === $s['density'] ) {
			$css .= '.cevreg-cards{gap:.4rem}.cevreg-card__head{padding:.55rem .75rem;gap:.7rem}.cevreg-card__panel{padding:0 .75rem .75rem}.cevreg-tiles{gap:.6rem}.cevreg-form{padding:1rem}';
		} elseif ( 'spacious' === $s['density'] ) {
			$css .= '.cevreg-cards{gap:1rem}.cevreg-card__head{padding:1.2rem 1.4rem;gap:1.25rem}.cevreg-card__panel{padding:0 1.4rem 1.4rem}.cevreg-tiles{gap:1.5rem}.cevreg-form{padding:2.25rem}';
		}

		if ( $s['hover_effect'] ) {
			$css .= '@media (hover:hover){.cevreg-card{transition:transform .18s ease,box-shadow .18s ease}.cevreg-card:hover{transform:translateY(-2px);box-shadow:0 12px 30px rgba(15,23,42,.14)}.cevreg-card:has(.cevreg-card__head[aria-expanded=true]):hover{transform:none}}';
		} else {
			$css .= '.cevreg-tile:hover{transform:none}';
		}
		if ( $s['animation'] ) {
			$css .= '@media (prefers-reduced-motion:no-preference){.cevreg-cal__body .cevreg-card,.cevreg-cal__body .cevreg-tile,.cevreg-cal__body .cevreg-schedule__day{animation:cevreg-in .38s cubic-bezier(.2,.7,.3,1) both}.cevreg-cal__body .cevreg-card:nth-child(2),.cevreg-cal__body .cevreg-tile:nth-child(2){animation-delay:.04s}.cevreg-cal__body .cevreg-card:nth-child(3),.cevreg-cal__body .cevreg-tile:nth-child(3){animation-delay:.08s}.cevreg-cal__body .cevreg-card:nth-child(n+4),.cevreg-cal__body .cevreg-tile:nth-child(n+4){animation-delay:.12s}}@keyframes cevreg-in{from{opacity:0;transform:translateY(8px)}}';
		}

		$css .= '.cevreg-map{height:' . (int) $s['map_height'] . 'px}';
		if ( $s['map_grayscale'] ) {
			$css .= '.cevreg-map .leaflet-tile-pane{filter:grayscale(1) contrast(1.05)}';
		}
		return $css;
	}
}
