<?php
/**
 * Emails sent in the registrant's own language.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Mailer.
 */
class Mailer {

	/**
	 * Occurrence for a registration row.
	 *
	 * @param object $reg Row.
	 * @return Occurrence|null
	 */
	private static function occurrence( $reg ) {
		$event = Event::get( (int) $reg->event_id );
		return $event ? $event->occurrence( (string) $reg->occurrence ) : null;
	}

	/**
	 * Confirmation or waitlist email to the registrant.
	 *
	 * @param object|null $reg Registration row.
	 * @return bool
	 */
	public static function registration( $reg ) {
		$occ = $reg ? self::occurrence( $reg ) : null;
		if ( ! $occ ) {
			return false;
		}
		$waitlist = Registration_Service::STATUS_WAITLIST === $reg->status;

		return I18n::with_language(
			$reg->lang,
			static function () use ( $reg, $occ, $waitlist ) {
				$title   = $occ->event->title;
				$subject = $waitlist
					/* translators: %s: event title. */
					? sprintf( __( 'Waitlist: %s', 'legba-event' ), $title )
					/* translators: %s: event title. */
					: sprintf( __( 'Registration confirmed: %s', 'legba-event' ), $title );

				$intro = $waitlist
					? __( 'The event is currently full. You are on the waitlist and will receive an email if a seat opens up.', 'legba-event' )
					: __( 'Your registration is confirmed. We look forward to seeing you!', 'legba-event' );

				return self::send( $reg, $occ, $subject, $intro );
			}
		);
	}

	/**
	 * Email to a registrant promoted from the waitlist.
	 *
	 * @param object|null $reg Registration row.
	 * @return bool
	 */
	public static function promoted( $reg ) {
		$occ = $reg ? self::occurrence( $reg ) : null;
		if ( ! $occ ) {
			return false;
		}
		return I18n::with_language(
			$reg->lang,
			static function () use ( $reg, $occ ) {
				/* translators: %s: event title. */
				$subject = sprintf( __( 'A seat opened up: %s', 'legba-event' ), $occ->event->title );
				$intro   = __( 'Good news: a seat opened up and your registration is now confirmed.', 'legba-event' );
				return self::send( $reg, $occ, $subject, $intro );
			}
		);
	}

	/**
	 * Notification to the organization.
	 *
	 * @param object|null $reg Registration row.
	 * @return bool
	 */
	public static function notify_admin( $reg ) {
		/**
		 * Filters whether the organization is notified of each registration.
		 *
		 * @param bool $notify Setting value.
		 */
		if ( ! $reg || ! apply_filters( 'cevreg_notify_admin', (bool) Settings::get( 'notify_admin' ) ) ) {
			return false;
		}
		$occ  = self::occurrence( $reg );
		$lang = I18n::date_lang( 'auto' );
		$when = $occ ? I18n::date( $occ->start, 'date_medium', $lang ) . ' ' . I18n::date( $occ->start, 'time', $lang ) : '';
		$to   = Settings::get( 'notify_email' ) ? Settings::get( 'notify_email' ) : get_option( 'admin_email' );

		/* translators: 1: event title, 2: registrant name. */
		$subject = sprintf( __( 'New registration for %1$s: %2$s', 'legba-event' ), get_the_title( (int) $reg->event_id ), $reg->first_name . ' ' . $reg->last_name );
		$body    = implode(
			"\n",
			array(
				/* translators: %s: registrant name. */
				sprintf( __( 'Name: %s', 'legba-event' ), $reg->first_name . ' ' . $reg->last_name ),
				/* translators: %s: email address. */
				sprintf( __( 'Email: %s', 'legba-event' ), $reg->email ),
				/* translators: %s: date and time. */
				sprintf( __( 'Date: %s', 'legba-event' ), $when ),
				/* translators: %d: number of people. */
				sprintf( __( 'People: %d', 'legba-event' ), (int) $reg->seats ),
				/* translators: %s: status. */
				sprintf( __( 'Status: %s', 'legba-event' ), Admin::status_label( $reg->status ) ),
			)
		);
		if ( ! empty( $reg->notes ) ) {
			/* translators: %s: comments left by the registrant. */
			$body .= "\n" . sprintf( __( 'Comments: %s', 'legba-event' ), $reg->notes );
		}
		if ( isset( $reg->amount ) && Payments::to_cents( $reg->amount ) > 0 ) {
			/* translators: 1: amount, 2: payment method, 3: payment status. */
			$body .= "\n" . sprintf( __( 'Payment: %1$s — %2$s — %3$s', 'legba-event' ), Payments::format( Payments::to_cents( $reg->amount ), $reg->currency, $lang ), Payments::method_label( $reg->pay_method, 'auto' ), Admin::pay_status_label( $reg->pay_status ) );
			if ( 'paid' !== $reg->pay_status ) {
				$body .= "\n" . admin_url( 'edit.php?post_type=' . Event_Post_Type::POST_TYPE . '&page=' . Admin::PAGE . '&event=' . (int) $reg->event_id );
			}
		}
		return wp_mail( $to, $subject, $body );
	}

	/**
	 * Offline payment instructions (Interac, on site).
	 *
	 * @param object|null $reg Registration row.
	 * @return bool
	 */
	public static function payment_instructions( $reg ) {
		$occ = $reg ? self::occurrence( $reg ) : null;
		if ( ! $occ ) {
			return false;
		}
		return I18n::with_language(
			$reg->lang,
			static function () use ( $reg, $occ ) {
				$lang = 'fr' === $reg->lang ? 'fr' : 'en';
				/* translators: %s: event title. */
				$subject = sprintf( __( 'Payment to complete: %s', 'legba-event' ), $occ->event->title );
				$intro   = __( 'Your seat is held. To confirm your registration, please complete the payment:', 'legba-event' ) . "\n\n" . Payments::instructions( $reg->pay_method, $reg, $lang ) . "\n\n" . __( 'You can also pay another way from this page:', 'legba-event' ) . "\n" . Payments::pay_url( $reg );
				return self::send( $reg, $occ, $subject, $intro );
			}
		);
	}

	/**
	 * Waitlist promotion for a paid event: the seat is held, payment link included.
	 *
	 * @param object|null $reg Registration row.
	 * @return bool
	 */
	public static function promoted_pay( $reg ) {
		$occ = $reg ? self::occurrence( $reg ) : null;
		if ( ! $occ ) {
			return false;
		}
		return I18n::with_language(
			$reg->lang,
			static function () use ( $reg, $occ ) {
				/* translators: %s: event title. */
				$subject = sprintf( __( 'A seat opened up: %s', 'legba-event' ), $occ->event->title );
				$intro   = __( 'Good news: a seat opened up for you. It is held for 24 hours: complete the payment to confirm your registration.', 'legba-event' ) . "\n\n" . Payments::pay_url( $reg );
				return self::send( $reg, $occ, $subject, $intro );
			}
		);
	}

	/**
	 * Reminder before the event (message from the settings, event note, full details).
	 *
	 * @param object|null $reg  Registration row.
	 * @param int         $days Days before the event.
	 * @return bool
	 */
	public static function reminder( $reg, $days ) {
		$occ = $reg ? self::occurrence( $reg ) : null;
		if ( ! $occ ) {
			return false;
		}
		return I18n::with_language(
			$reg->lang,
			static function () use ( $reg, $occ, $days ) {
				$lang  = 'fr' === $reg->lang ? 'fr' : 'en';
				$title = $occ->event->title;
				if ( 1 === (int) $days ) {
					/* translators: %s: event title. */
					$subject = sprintf( __( 'Reminder: %s is tomorrow', 'legba-event' ), $title );
				} elseif ( (int) $days <= 0 ) {
					/* translators: %s: event title. */
					$subject = sprintf( __( 'Reminder: %s is today', 'legba-event' ), $title );
				} else {
					/* translators: 1: event title, 2: number of days. */
					$subject = sprintf( __( 'Reminder: %1$s in %2$d days', 'legba-event' ), $title, (int) $days );
				}
				$custom   = (string) Settings::get( 'fr' === $lang ? 'reminder_msg_fr' : 'reminder_msg_en' );
				$template = '' !== trim( $custom ) ? $custom : Reminders::default_message();
				$intro    = Reminders::fill(
					$template,
					array(
						'first_name' => $reg->first_name,
						'event'      => $title,
						'days'       => Reminders::days_label( $days ),
						'date'       => I18n::date( $occ->start, 'date_long', $lang ),
						'time'       => Calendar::time_label( $occ, $lang ),
						'location'   => Taxonomies::location_label( $occ->event ),
					)
				);
				$note     = trim( (string) $occ->event->registration['reminder_note'] );
				if ( '' !== $note ) {
					$intro .= "\n\n" . $note;
				}
				return self::send( $reg, $occ, $subject, $intro );
			}
		);
	}

	/**
	 * Builds and sends a plain-text email (strings already in the right language).
	 *
	 * @param object     $reg     Registration row.
	 * @param Occurrence $occ     Occurrence.
	 * @param string     $subject Subject.
	 * @param string     $intro   Opening paragraph.
	 * @return bool
	 */
	private static function send( $reg, Occurrence $occ, $subject, $intro ) {
		$lang  = 'fr' === $reg->lang ? 'fr' : 'en';
		$e     = $occ->event;
		$lines = array(
			/* translators: %s: first name. */
			sprintf( __( 'Hello %s,', 'legba-event' ), $reg->first_name ),
			'',
			$intro,
			'',
			$e->title,
			/* translators: %s: date and time. */
			sprintf( __( 'Date: %s', 'legba-event' ), ucfirst( I18n::date( $occ->start, 'date_long', $lang ) ) . ' · ' . Calendar::time_label( $occ, $lang ) ),
		);
		$where = Taxonomies::location_label( $e );
		if ( '' !== $where ) {
			/* translators: %s: location. */
			$lines[] = sprintf( __( 'Location: %s', 'legba-event' ), $where );
		}
		if ( '' !== $e->virtual_url && Registration_Service::STATUS_CONFIRMED === $reg->status ) {
			/* translators: %s: meeting URL. */
			$lines[] = sprintf( __( 'Online meeting: %s', 'legba-event' ), $e->virtual_url );
		}
		/* translators: %d: number of people. */
		$lines[] = sprintf( __( 'People: %d', 'legba-event' ), (int) $reg->seats );
		if ( isset( $reg->pay_status ) && 'paid' === $reg->pay_status ) {
			/* translators: 1: amount, 2: payment method, 3: reference. */
			$lines[] = sprintf( __( 'Payment received: %1$s (%2$s, ref. %3$s)', 'legba-event' ), Payments::format( Payments::to_cents( $reg->amount ), $reg->currency, $lang ), Payments::method_label( $reg->pay_method, $lang ), $reg->pay_ref );
		}
		$lines[] = $occ->url();
		$lines[] = '';
		/* translators: %s: link to an .ics file. */
		$lines[] = sprintf( __( 'Add to your calendar: %s', 'legba-event' ), Ics::download_url( $occ ) );
		/**
		 * Filters the lines of a registrant email (add-ons add ticket links…). Strings are already in the right language.
		 *
		 * @param string[]   $lines Lines.
		 * @param object     $reg   Registration row.
		 * @param Occurrence $occ   Occurrence.
		 */
		$lines = (array) apply_filters( 'cevreg_mail_lines', $lines, $reg, $occ );
		if ( isset( $reg->id ) && Self_Cancel::allowed( $reg ) ) {
			$lines[] = '';
			/* translators: %s: cancellation link. */
			$lines[] = sprintf( __( 'Can no longer come? Cancel your registration: %s', 'legba-event' ), Self_Cancel::url( $reg ) );
		}
		$lines[] = '';
		$lines[] = get_bloginfo( 'name' );
		/**
		 * Filters the files attached to a registrant email (absolute paths).
		 *
		 * @param string[]   $files Files.
		 * @param object     $reg   Registration row.
		 * @param Occurrence $occ   Occurrence.
		 */
		$files = (array) apply_filters( 'cevreg_mail_attachments', array(), $reg, $occ );
		$bcc   = (string) Settings::get( 'bcc_email' );
		$sent  = wp_mail( $reg->email, $subject, implode( "\n", $lines ), is_email( $bcc ) ? array( 'Bcc: ' . $bcc ) : '', $files );
		/**
		 * Fires after a registrant email (clean-up of temporary attachments).
		 *
		 * @param string[] $files Attached files.
		 * @param bool     $sent  Whether it was sent.
		 */
		do_action( 'cevreg_mail_sent', $files, $sent );
		return $sent;
	}
}
