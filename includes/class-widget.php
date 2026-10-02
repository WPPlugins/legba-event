<?php
/**
 * "Upcoming events" classic widget.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class Widget extends \WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'cevreg_upcoming',
			__( 'Upcoming events', 'legba-event' ),
			array( 'description' => __( 'Next events as compact cards.', 'legba-event' ) )
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : '';
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( '' !== $title ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $title ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		$html = Calendar::render(
			array(
				'view'    => isset( $instance['view'] ) && 'now' === $instance['view'] ? 'now' : 'list',
				'limit'   => isset( $instance['limit'] ) ? (int) $instance['limit'] : 5,
				'lang'    => isset( $instance['lang'] ) ? I18n::normalize_mode( $instance['lang'] ) : '',
				'type'    => isset( $instance['type'] ) ? sanitize_title( $instance['type'] ) : '',
				'compact' => 'yes',
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the renderer.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$v = wp_parse_args(
			$instance,
			array(
				'title' => __( 'Upcoming events', 'legba-event' ),
				'limit' => 5,
				'view'  => 'list',
				'lang'  => '',
				'type'  => '',
			)
		);
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title', 'legba-event' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $v['title'] ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Number of events', 'legba-event' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" type="number" min="1" max="20" value="<?php echo esc_attr( $v['limit'] ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'view' ) ); ?>"><?php esc_html_e( 'Show', 'legba-event' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'view' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'view' ) ); ?>">
				<option value="list" <?php selected( $v['view'], 'list' ); ?>><?php esc_html_e( 'Upcoming list', 'legba-event' ); ?></option>
				<option value="now" <?php selected( $v['view'], 'now' ); ?>><?php esc_html_e( 'Happening now', 'legba-event' ); ?></option>
			</select></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>"><?php esc_html_e( 'Event type (slug, optional)', 'legba-event' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'type' ) ); ?>" type="text" value="<?php echo esc_attr( $v['type'] ); ?>"></p>
		<?php
		return '';
	}

	/**
	 * Saves settings.
	 *
	 * @param array $new_instance New.
	 * @param array $old_instance Old.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title' => sanitize_text_field( isset( $new_instance['title'] ) ? $new_instance['title'] : '' ),
			'limit' => min( 20, max( 1, isset( $new_instance['limit'] ) ? (int) $new_instance['limit'] : 5 ) ),
			'view'  => isset( $new_instance['view'] ) && 'now' === $new_instance['view'] ? 'now' : 'list',
			'lang'  => isset( $new_instance['lang'] ) ? I18n::normalize_mode( $new_instance['lang'] ) : '',
			'type'  => sanitize_title( isset( $new_instance['type'] ) ? $new_instance['type'] : '' ),
		);
	}
}
