<?php
/**
 * Reminder emails to confirmed registrants 7, 3 and 1 day(s) before the event, plus "send now".
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Reminders.
 */
class Reminders {

	/**
	 * Offsets that can be chosen, in days.
	 */
	const OFFSETS = array( 7, 3, 1 );

	/**
	 * Emails sent per run at most (the next hourly run continues).
	 */
	const BATCH = 150;

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'cevreg_hourly', array( __CLASS__, 'run' ), 20 );
		add_action( 'admin_post_cevreg_remind', array( __CLASS__, 'handle_send_now' ) );
	}

	/**
	 * Offsets enabled in the settings, largest first.
	 *
	 * @return int[]
	 */
	public static function offsets() {
		$days = array_map( 'intval', (array) Settings::get( 'reminder_days' ) );
		$days = array_values( array_intersect( self::OFFSETS, $days ) );
		rsort( $days );
		return $days;
	}

	/**
	 * Parses the stored list of offsets already sent ("7,3").
	 *
	 * @param string $raw Raw column value.
	 * @return int[]
	 */
	public static function parse_sent( $raw ) {
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) $raw ) ) ) );
	}

	/**
	 * Decides which reminder is due for one registration. Pure.
	 *
	 * A reminder is due once its moment (start − N days) has passed and the event has not started.
	 * People who registered after that moment do not get it (they just received their confirmation).
	 * If several are due at once (site asleep), only the closest one is sent and the others are skipped.
	 *
	 * @param int[] $offsets Enabled offsets in days.
	 * @param int   $start   Occurrence start timestamp.
	 * @param int   $now     Current timestamp.
	 * @param int   $created Registration timestamp.
	 * @param int[] $sent    Offsets already handled.
	 * @return array{send: int, mark: int[]} send = offset to email now (0 = none); mark = offsets to record.
	 */
	public static function plan( array $offsets, $start, $now, $created, array $sent ) {
		$result = array(
			'send' => 0,
			'mark' => array(),
		);
		if ( $now >= $start ) {
			return $result;
		}
		$due = array();
		foreach ( $offsets as $days ) {
			$days   = (int) $days;
			$moment = $start - $days * DAY_IN_SECONDS;
			if ( $days > 0 && ! in_array( $days, $sent, true ) && $now >= $moment ) {
				$due[] = $days;
				if ( $created < $moment ) {
					$result['send'] = 0 === $result['send'] ? $days : min( $result['send'], $days );
				}
			}
		}
		$result['mark'] = $due;
		return $result;
	}

	/**
	 * Whether an event sends reminders.
	 *
	 * @param Event $event Event.
	 * @return bool
	 */
	public static function event_enabled( Event $event ) {
		return $event->registration['enabled'] && $event->registration['reminders'] && ! in_array( $event->status, array( 'cancelled', 'postponed' ), true );
	}

	/**
	 * Hourly job.
	 *
	 * @param int|null $now Timestamp (tests).
	 * @return int Emails sent.
	 */
	public static function run( $now = null ) {
		$offsets = self::offsets();
		if ( ! Settings::get( 'reminders' ) || ! $offsets || get_transient( 'cevreg_reminders_lock' ) ) {
			return 0;
		}
		set_transient( 'cevreg_reminders_lock', 1, 10 * MINUTE_IN_SECONDS );
		$now  = null === $now ? time() : (int) $now;
		$from = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() );
		$occs = Event_Query::occurrences(
			array(
				'from'           => $from,
				'to'             => $from->modify( '+' . ( max( $offsets ) * 24 + 2 ) . ' hours' ),
				'hide_cancelled' => true,
			)
		);
		$sent = 0;
		foreach ( $occs as $occ ) {
			$start = $occ->start->getTimestamp();
			if ( $start <= $now || ! self::event_enabled( $occ->event ) ) {
				continue;
			}
			foreach ( Registration_Repository::for_event( $occ->event->id, $occ->key() ) as $reg ) {
				if ( Registration_Service::STATUS_CONFIRMED !== $reg->status ) {
					continue;
				}
				$done = self::parse_sent( isset( $reg->reminders ) ? $reg->reminders : '' );
				$plan = self::plan( $offsets, $start, $now, (int) strtotime( $reg->created_at . ' UTC' ), $done );
				if ( ! $plan['mark'] ) {
					continue;
				}
				Registration_Repository::update( (int) $reg->id, array( 'reminders' => implode( ',', array_unique( array_merge( $done, $plan['mark'] ) ) ) ) );
				if ( $plan['send'] && Mailer::reminder( $reg, $plan['send'] ) ) {
					++$sent;
				}
				if ( $sent >= self::BATCH ) {
					break 2;
				}
			}
		}
		delete_transient( 'cevreg_reminders_lock' );
		return $sent;
	}

	/**
	 * Sends a reminder now to every confirmed registrant of one date.
	 *
	 * @param Event  $event Event.
	 * @param string $key   Occurrence key.
	 * @return array{sent: int, total: int}|false Emails sent / people to remind, false when the date is past or unknown.
	 */
	public static function send_now( Event $event, $key ) {
		$occ = $event->occurrence( (string) $key );
		if ( ! $occ || $occ->start->getTimestamp() <= time() ) {
			return false;
		}
		$days = (int) ceil( ( $occ->start->getTimestamp() - time() ) / DAY_IN_SECONDS );
		$out  = array(
			'sent'  => 0,
			'total' => 0,
		);
		foreach ( Registration_Repository::for_event( $event->id, $occ->key() ) as $reg ) {
			if ( Registration_Service::STATUS_CONFIRMED !== $reg->status ) {
				continue;
			}
			++$out['total'];
			if ( Mailer::reminder( $reg, $days ) ) {
				++$out['sent'];
			}
		}
		return $out;
	}

	/**
	 * Admin action: "Send a reminder now".
	 */
	public static function handle_send_now() {
		$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
		$key      = isset( $_GET['occ'] ) ? sanitize_text_field( wp_unslash( $_GET['occ'] ) ) : '';
		check_admin_referer( 'cevreg_remind_' . $event_id );
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-event' ) );
		}
		$event  = Event::get( $event_id );
		$result = $event ? self::send_now( $event, $key ) : false;
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'post_type'       => Event_Post_Type::POST_TYPE,
						'page'            => Admin::PAGE,
						'event'           => $event_id,
						'occ'             => $key,
						'cevreg_reminded' => false === $result ? 'past' : $result['sent'] . '-' . $result['total'],
					),
					'strlen'
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Default message in the current language.
	 *
	 * @return string
	 */
	public static function default_message() {
		return __( 'This is a friendly reminder: {event} takes place in {days}. We look forward to seeing you!', 'legba-event' );
	}

	/**
	 * Replaces the placeholders of a reminder message. Pure.
	 *
	 * @param string $template Template.
	 * @param array  $vars     Placeholder => value (without braces).
	 * @return string
	 */
	public static function fill( $template, array $vars ) {
		$pairs = array();
		foreach ( $vars as $key => $value ) {
			$pairs[ '{' . $key . '}' ] = (string) $value;
		}
		return strtr( (string) $template, $pairs );
	}

	/**
	 * "in 3 days" / "tomorrow" wording in the current language.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	public static function days_label( $days ) {
		$days = (int) $days;
		if ( $days <= 0 ) {
			return __( 'a few hours', 'legba-event' );
		}
		/* translators: %d: number of days. */
		return sprintf( _n( '%d day', '%d days', $days, 'legba-event' ), $days );
	}
}
