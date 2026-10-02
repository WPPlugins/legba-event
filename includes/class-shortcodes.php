<?php
/**
 * Shortcodes, the "Event calendar" block and the classic widget.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes and block.
 */
class Shortcodes {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'widgets_init', array( __CLASS__, 'widget' ) );
	}

	/**
	 * Registers shortcodes and the dynamic block.
	 */
	public static function register() {
		add_shortcode( 'cevreg_calendar', array( __CLASS__, 'calendar' ) );
		add_shortcode( 'cevreg_registration_form', array( Form::class, 'shortcode' ) );

		$string = array(
			'type'    => 'string',
			'default' => '',
		);
		$bool   = array(
			'type'    => 'boolean',
			'default' => true,
		);
		register_block_type(
			'cevreg/calendar',
			array(
				'api_version'     => 2,
				'title'           => __( 'Event calendar', 'legba-event' ),
				'category'        => 'widgets',
				'icon'            => 'calendar-alt',
				'editor_script'   => 'cevreg-block',
				'style'           => 'cevreg-front',
				'render_callback' => array( __CLASS__, 'block' ),
				'attributes'      => array(
					'view'      => $string,
					'open'      => $string,
					'lang'      => $string,
					'type'      => $string,
					'location'  => $string,
					'organizer' => $string,
					'featured'  => $string,
					'limit'     => array(
						'type'    => 'number',
						'default' => 0,
					),
					'filters'   => $bool,
					'search'    => $bool,
					'switcher'  => $bool,
					'grid'      => $bool,
				),
			)
		);
	}

	/**
	 * [cevreg_calendar view="month|tiles|schedule|list|now" lang="" type="" location="" organizer=""
	 *  featured="only|first" limit="10" filters="yes" search="yes" switcher="yes" grid="yes" hide_past="no" month="2026-10"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function calendar( $atts ) {
		return Calendar::render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	public static function block( $attrs ) {
		$atts = array();
		foreach ( (array) $attrs as $key => $value ) {
			if ( is_bool( $value ) ) {
				$atts[ $key ] = $value ? 'yes' : 'no';
			} elseif ( '' !== $value && 0 !== $value ) {
				$atts[ $key ] = $value;
			}
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . Calendar::render( $atts ) . '</div>';
	}

	/**
	 * Registers the widget.
	 */
	public static function widget() {
		register_widget( Widget::class );
	}
}
