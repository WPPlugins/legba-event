<?php
/**
 * Lets registrants cancel their own registration from a signed link in their emails.
 *
 * The link opens a confirmation page (so mail scanners that follow links cancel nothing);
 * the button posts to admin-post.php, frees the seats and promotes the waitlist.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Self cancellation.
 */
class Self_Cancel {

	const ACTION = 'cevreg_self_cancel';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'template_redirect', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Secret token of a registration.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function token( $row ) {
		return substr( wp_hash( 'cevreg-cancel|' . (int) $row->id . '|' . strtolower( (string) $row->email ) . '|' . (string) $row->created_at ), 0, 24 );
	}

	/**
	 * Cancellation link.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function url( $row ) {
		return add_query_arg(
			array(
				'cevreg_cancel' => (int) $row->id,
				'k'             => self::token( $row ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Whether a registration can still be cancelled by its owner.
	 *
	 * @param object $row Registration.
	 * @return bool
	 */
	public static function allowed( $row ) {
		if ( ! Settings::get( 'self_cancel' ) || ! $row || ! in_array( $row->status, array( Registration_Service::STATUS_CONFIRMED, Registration_Service::STATUS_WAITLIST, Registration_Service::STATUS_PENDING ), true ) ) {
			return false;
		}
		$event = Event::get( (int) $row->event_id );
		$occ   = $event ? $event->occurrence( (string) $row->occurrence ) : null;
		return $occ && $occ->start->getTimestamp() > time();
	}

	/**
	 * Row from the link parameters, or null.
	 *
	 * @param int    $id  ID.
	 * @param string $key Token.
	 * @return object|null
	 */
	private static function row( $id, $key ) {
		$row = $id ? Registration_Repository::find( $id ) : null;
		return $row && hash_equals( self::token( $row ), (string) $key ) ? $row : null;
	}

	/**
	 * Small standalone page.
	 *
	 * @param string $lang  fr|en.
	 * @param string $title Title.
	 * @param string $body  Escaped HTML.
	 */
	private static function screen( $lang, $title, $body ) {
		wp_die(
			'<div class="cevreg-sc" lang="' . esc_attr( $lang ) . '"><h1>' . esc_html( $title ) . '</h1>' . $body . '</div>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by callers.
			esc_html( $title ),
			array( 'response' => 200 )
		);
	}

	/**
	 * ?cevreg_cancel=ID&k=TOKEN → confirmation page.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed link.
		if ( ! isset( $_GET['cevreg_cancel'], $_GET['k'] ) ) {
			return;
		}
		$row = self::row( absint( $_GET['cevreg_cancel'] ), sanitize_text_field( wp_unslash( $_GET['k'] ) ) );
		$ok  = isset( $_GET['done'] );
		// phpcs:enable
		$lang = $row && 'fr' === $row->lang ? 'fr' : ( $row ? 'en' : I18n::date_lang( 'auto' ) );
		I18n::with_language(
			$lang,
			static function () use ( $row, $lang, $ok ) {
				if ( ! $row ) {
					self::screen( $lang, __( 'Link not valid', 'legba-event' ), '<p>' . esc_html__( 'This cancellation link is not valid.', 'legba-event' ) . '</p>' );
				}
				$event = Event::get( (int) $row->event_id );
				$occ   = $event ? $event->occurrence( (string) $row->occurrence ) : null;
				$info  = $occ ? '<p><strong>' . esc_html( $event->title ) . '</strong><br>' . esc_html( ucfirst( I18n::date( $occ->start, 'date_long', $lang ) ) . ' · ' . Calendar::time_label( $occ, $lang ) ) . '</p>' : '';
				if ( $ok || Registration_Service::STATUS_CANCELLED === $row->status ) {
					self::screen( $lang, __( 'Registration cancelled', 'legba-event' ), $info . '<p>' . esc_html__( 'Your registration is cancelled. Thank you for letting us know: your seat goes to someone else.', 'legba-event' ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a></p>' );
				}
				if ( ! self::allowed( $row ) ) {
					self::screen( $lang, __( 'Cancellation not possible', 'legba-event' ), $info . '<p>' . esc_html__( 'This registration can no longer be cancelled online. Please contact the organizers.', 'legba-event' ) . '</p>' );
				}
				$paid = isset( $row->pay_status ) && 'paid' === $row->pay_status;
				$body = $info . '<p>' . esc_html(
					sprintf(
						/* translators: %s: first name. */
						__( '%s, do you want to cancel your registration?', 'legba-event' ),
						$row->first_name
					)
				) . '</p>';
				if ( $paid ) {
					$body .= '<p>' . esc_html__( 'You paid for this registration: the organizers will contact you about a refund.', 'legba-event' ) . '</p>';
				}
				$body .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="id" value="' . esc_attr( (int) $row->id ) . '"><input type="hidden" name="k" value="' . esc_attr( self::token( $row ) ) . '">' . wp_nonce_field( self::ACTION, '_cevreg_sc', true, false ) . '<p><button type="submit" class="button button-large">' . esc_html__( 'Yes, cancel my registration', 'legba-event' ) . '</button></p></form>';
				self::screen( $lang, __( 'Cancel my registration', 'legba-event' ), $body );
			}
		);
	}

	/**
	 * Confirmation button.
	 */
	public static function handle() {
		$nonce = isset( $_POST['_cevreg_sc'] ) ? sanitize_text_field( wp_unslash( $_POST['_cevreg_sc'] ) ) : '';
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$key   = isset( $_POST['k'] ) ? sanitize_text_field( wp_unslash( $_POST['k'] ) ) : '';
		$row   = self::row( $id, $key );
		if ( ! $row || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		if ( self::allowed( $row ) ) {
			Registration_Repository::set_status( (int) $row->id, Registration_Service::STATUS_CANCELLED );
			/** This action is documented in includes/class-admin.php */
			do_action( 'cevreg_registration_cancelled', $row );
			if ( Registration_Service::STATUS_WAITLIST !== $row->status ) {
				Payments::promote( (int) $row->event_id, (string) $row->occurrence );
			}
			self::notify( $row );
		}
		wp_safe_redirect( add_query_arg( 'done', 1, self::url( $row ) ) );
		exit;
	}

	/**
	 * Tells the organization about the cancellation.
	 *
	 * @param object $row Registration.
	 */
	private static function notify( $row ) {
		if ( ! Settings::get( 'notify_admin' ) ) {
			return;
		}
		$to = Settings::get( 'notify_email' ) ? Settings::get( 'notify_email' ) : get_option( 'admin_email' );
		/* translators: 1: event title, 2: person. */
		$subject = sprintf( __( 'Cancellation for %1$s: %2$s', 'legba-event' ), get_the_title( (int) $row->event_id ), $row->first_name . ' ' . $row->last_name );
		$body    = implode(
			"\n",
			array(
				/* translators: %s: registrant name. */
				sprintf( __( 'Name: %s', 'legba-event' ), $row->first_name . ' ' . $row->last_name ),
				/* translators: %s: email address. */
				sprintf( __( 'Email: %s', 'legba-event' ), $row->email ),
				/* translators: %d: number of people. */
				sprintf( __( 'People: %d', 'legba-event' ), (int) $row->seats ),
				__( 'The person cancelled from the link in their email.', 'legba-event' ),
				admin_url( 'edit.php?post_type=' . Event_Post_Type::POST_TYPE . '&page=' . Admin::PAGE . '&event=' . (int) $row->event_id ),
			)
		);
		wp_mail( $to, $subject, $body );
	}
}
