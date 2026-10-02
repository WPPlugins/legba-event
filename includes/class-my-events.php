<?php
/**
 * "My events" page for logged-in members, and the "trusted partner" user setting.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * My events.
 */
class My_Events {

	const PAGE_OPTION = 'cevreg_my_events_page';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register_shortcode' ) );
		add_action( 'admin_post_cevreg_withdraw', array( __CLASS__, 'withdraw' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile_field' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile_field' ) );
	}

	/**
	 * Registers [cevreg_my_events lang="both"].
	 */
	public static function register_shortcode() {
		add_shortcode( 'cevreg_my_events', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * URL of the page holding [cevreg_my_events], or ''.
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) get_option( self::PAGE_OPTION );
		if ( $id && 'publish' === get_post_status( $id ) && has_shortcode( (string) get_post_field( 'post_content', $id ), 'cevreg_my_events' ) ) {
			return (string) get_permalink( $id );
		}
		$found = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				's'              => '[cevreg_my_events',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $found ) {
			update_option( self::PAGE_OPTION, (int) $found[0], false );
			return (string) get_permalink( $found[0] );
		}
		return '';
	}

	/**
	 * Login prompt for visitors.
	 *
	 * @param string $mode Language mode.
	 * @return string
	 */
	public static function login_prompt( $mode ) {
		Assets::enqueue_front();
		$t     = static fn( callable $cb ) => I18n::text( $cb, $mode );
		$html  = '<section class="cevreg-form"><p>' . esc_html( $t( static fn() => __( 'Log in to see and edit the events you proposed.', 'legba-event' ) ) ) . '</p><p>';
		$html .= '<a class="cevreg-btn cevreg-btn--primary" href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html( $t( static fn() => __( 'Log in', 'legba-event' ) ) ) . '</a> ';
		if ( get_option( 'users_can_register' ) ) {
			$html .= '<a class="cevreg-btn" href="' . esc_url( wp_registration_url() ) . '">' . esc_html( $t( static fn() => __( 'Create an account', 'legba-event' ) ) ) . '</a>';
		}
		return $html . '</p></section>';
	}

	/**
	 * Shortcode: list of the member's events, or the edit form (?cevreg_edit=ID).
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'lang' => '' ), $atts, 'cevreg_my_events' );
		$mode = I18n::normalize_mode( '' !== $atts['lang'] ? $atts['lang'] : Settings::get( 'lang' ) );
		if ( get_the_ID() && (int) get_option( self::PAGE_OPTION ) !== get_the_ID() ) {
			update_option( self::PAGE_OPTION, get_the_ID(), false );
		}
		if ( ! is_user_logged_in() ) {
			return self::login_prompt( $mode );
		}
		Assets::enqueue_front();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only; actions are nonce-checked.
		$edit_id = isset( $_GET['cevreg_edit'] ) ? absint( $_GET['cevreg_edit'] ) : 0;
		$notice  = isset( $_GET['cevreg_my'] ) ? sanitize_key( wp_unslash( $_GET['cevreg_my'] ) ) : '';
		// phpcs:enable
		if ( $edit_id ) {
			$post = get_post( $edit_id );
			if ( Submission::can_manage( $post ) ) {
				return Submission::render_form( $mode, $post );
			}
		}

		$t      = static fn( callable $cb ) => I18n::text( $cb, $mode );
		$lang   = I18n::date_lang( $mode );
		$events = get_posts(
			array(
				'post_type'      => Event_Post_Type::POST_TYPE,
				'post_status'    => array( 'pending', 'publish', 'draft', 'future' ),
				'author'         => get_current_user_id(),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$labels = array(
			'pending' => $t( static fn() => __( 'Awaiting review', 'legba-event' ) ),
			'publish' => $t( static fn() => __( 'Published', 'legba-event' ) ),
			'draft'   => $t( static fn() => __( 'To be corrected', 'legba-event' ) ),
			'future'  => $t( static fn() => __( 'Scheduled', 'legba-event' ) ),
		);

		$html = '<section class="cevreg-form cevreg-my"><h2 class="cevreg-form__title">' . esc_html( $t( static fn() => __( 'My events', 'legba-event' ) ) ) . '</h2>';
		if ( 'withdrawn' === $notice ) {
			$html .= '<div class="cevreg-notice cevreg-notice--success" role="alert"><p>' . esc_html( $t( static fn() => __( 'The event was withdrawn.', 'legba-event' ) ) ) . '</p></div>';
		}
		if ( Submission::is_trusted( get_current_user_id() ) ) {
			$html .= '<p class="cevreg-form__intro">' . esc_html( $t( static fn() => __( 'As a trusted partner, your events are published right away.', 'legba-event' ) ) ) . '</p>';
		}
		$submit = self::submit_url();
		if ( $submit ) {
			$html .= '<p><a class="cevreg-btn cevreg-btn--primary" href="' . esc_url( $submit ) . '">+ ' . esc_html( $t( static fn() => __( 'Propose an event', 'legba-event' ) ) ) . '</a></p>';
		}
		if ( ! $events ) {
			$html .= '<p class="cevreg-empty">' . esc_html( $t( static fn() => __( 'You have not proposed any events yet.', 'legba-event' ) ) ) . '</p></section>';
			return $html;
		}

		$html .= '<ul class="cevreg-my__list">';
		foreach ( $events as $post ) {
			$event = Event::get( $post->ID );
			$when  = $event ? ucfirst( I18n::date( $event->start, 'date_medium', $lang ) ) . ( $event->all_day ? '' : ' · ' . I18n::date( $event->start, 'time', $lang ) ) : '';
			$edit  = add_query_arg( 'cevreg_edit', $post->ID, (string) get_permalink() ) . '#cevreg-submit';
			$del   = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'cevreg_withdraw',
						'id'     => $post->ID,
					),
					admin_url( 'admin-post.php' )
				),
				'cevreg_withdraw_' . $post->ID
			);
			$count = $event && 'publish' === $post->post_status && $event->registration['enabled'] ? Registration_Repository::totals( $post->ID )['confirmed'] : null;

			$html .= '<li class="cevreg-my__item"><div class="cevreg-my__main">';
			$html .= '<span class="cevreg-badge cevreg-badge--st-' . esc_attr( $post->post_status ) . '">' . esc_html( isset( $labels[ $post->post_status ] ) ? $labels[ $post->post_status ] : $post->post_status ) . '</span>';
			$html .= '<strong class="cevreg-my__title">' . esc_html( get_the_title( $post ) ) . '</strong>';
			$html .= '<span class="cevreg-meta">' . esc_html( $when );
			if ( null !== $count ) {
				/* translators: %d: number of registered people. */
				$html .= ' · ' . esc_html( sprintf( $t( static fn() => _n( '%1$d person registered', '%1$d people registered', $count, 'legba-event' ) ), $count ) );
			}
			$html .= '</span></div><div class="cevreg-actions">';
			if ( 'publish' === $post->post_status ) {
				$html .= '<a class="cevreg-btn" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( $t( static fn() => __( 'View', 'legba-event' ) ) ) . '</a>';
			}
			$html .= '<a class="cevreg-btn" href="' . esc_url( $edit ) . '">' . esc_html( $t( static fn() => __( 'Edit', 'legba-event' ) ) ) . '</a>';
			$html .= '<a class="cevreg-btn cevreg-btn--ghost" href="' . esc_url( $del ) . '" onclick="return confirm(this.dataset.confirm)" data-confirm="' . esc_attr( $t( static fn() => __( 'Withdraw this event? It will be removed from the calendar.', 'legba-event' ) ) ) . '">' . esc_html( $t( static fn() => __( 'Withdraw', 'legba-event' ) ) ) . '</a>';
			$html .= '</div></li>';
		}
		return $html . '</ul></section>';
	}

	/**
	 * URL of the page holding [cevreg_submit_form], or ''.
	 *
	 * @return string
	 */
	public static function submit_url() {
		$found = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				's'              => '[cevreg_submit_form',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $found ? (string) get_permalink( $found[0] ) : '';
	}

	/**
	 * Withdraws (trashes) one of the member's own events.
	 */
	public static function withdraw() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cevreg_withdraw_' . $id );
		$post = get_post( $id );
		if ( ! Submission::can_manage( $post ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-event' ), 403 );
		}
		wp_trash_post( $id );
		$back = self::page_url() ? self::page_url() : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'cevreg_my', 'withdrawn', $back ) );
		exit;
	}

	/**
	 * "Trusted partner" checkbox on user profiles (administrators only).
	 *
	 * @param \WP_User $user User.
	 */
	public static function profile_field( $user ) {
		if ( ! current_user_can( 'promote_users' ) ) {
			return;
		}
		wp_nonce_field( 'cevreg_trusted', 'cevreg_trusted_nonce' );
		?>
		<h2><?php esc_html_e( 'Events', 'legba-event' ); ?></h2>
		<table class="form-table" role="presentation"><tr>
			<th scope="row"><?php esc_html_e( 'Trusted partner', 'legba-event' ); ?></th>
			<td><label><input type="checkbox" name="cevreg_trusted" value="1" <?php checked( '1', get_user_meta( $user->ID, 'cevreg_trusted', true ) ); ?>> <?php esc_html_e( 'Events proposed by this person are published without review', 'legba-event' ); ?></label></td>
		</tr></table>
		<?php
	}

	/**
	 * Saves the checkbox.
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_profile_field( $user_id ) {
		$nonce = isset( $_POST['cevreg_trusted_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['cevreg_trusted_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'cevreg_trusted' ) || ! current_user_can( 'promote_users' ) ) {
			return;
		}
		if ( empty( $_POST['cevreg_trusted'] ) ) {
			delete_user_meta( $user_id, 'cevreg_trusted' );
		} else {
			update_user_meta( $user_id, 'cevreg_trusted', '1' );
		}
	}
}
