<?php
/**
 * Registrations screen: list per event and date, cancel, promote waitlist, export CSV.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Registrations admin.
 */
class Admin {

	const PAGE = 'cevreg-registrations';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_cevreg_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_cevreg_cancel', array( __CLASS__, 'cancel' ) );
		add_action( 'admin_post_cevreg_mark_paid', array( __CLASS__, 'mark_paid' ) );
	}

	/**
	 * Capability needed to see personal data.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability required to manage registrations.
		 *
		 * @param string $cap Default edit_others_posts (editors and admins).
		 */
		return (string) apply_filters( 'cevreg_manage_capability', 'edit_others_posts' );
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		switch ( $status ) {
			case Registration_Service::STATUS_CONFIRMED:
				return __( 'Confirmed', 'legba-event' );
			case Registration_Service::STATUS_WAITLIST:
				return __( 'Waitlist', 'legba-event' );
			case Registration_Service::STATUS_PENDING:
				return __( 'Awaiting payment', 'legba-event' );
			case Registration_Service::STATUS_CANCELLED:
				return __( 'Cancelled', 'legba-event' );
		}
		return (string) $status;
	}

	/**
	 * Human label for a payment status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function pay_status_label( $status ) {
		switch ( $status ) {
			case 'paid':
				return __( 'Paid', 'legba-event' );
			case 'unpaid':
				return __( 'Unpaid', 'legba-event' );
			case 'expired':
				return __( 'Expired', 'legba-event' );
		}
		return '';
	}

	/**
	 * Name of a ticket type.
	 *
	 * @param Event|null $event  Event.
	 * @param string     $ticket Ticket ID.
	 * @return string
	 */
	public static function ticket_label( $event, $ticket ) {
		/**
		 * Filters the display name of a ticket type.
		 *
		 * @param string     $label  Label (defaults to the ID).
		 * @param Event|null $event  Event.
		 * @param string     $ticket Ticket ID.
		 */
		return (string) apply_filters( 'cevreg_ticket_label', (string) $ticket, $event, (string) $ticket );
	}

	/**
	 * Readable label for an occurrence key.
	 *
	 * @param Event  $event Event.
	 * @param string $key   Key.
	 * @return string
	 */
	public static function occurrence_label( Event $event, $key ) {
		$lang = I18n::date_lang( 'auto' );
		$date = '' === $key ? $event->start : Event::parse( $key, wp_timezone() );
		if ( ! $date ) {
			return $key;
		}
		return I18n::date( $date, 'date_medium', $lang ) . ( $event->all_day ? '' : ' · ' . I18n::date( $date, 'time', $lang ) );
	}

	/**
	 * Adds the submenu.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Event_Post_Type::POST_TYPE,
			__( 'Registrations', 'legba-event' ),
			__( 'Registrations', 'legba-event' ),
			self::capability(),
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Renders the page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$events = get_posts(
			array(
				'post_type'      => Event_Post_Type::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'future', 'private' ),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only selection.
		$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : ( $events ? $events[0]->ID : 0 );
		$occ_key  = isset( $_GET['occ'] ) ? sanitize_text_field( wp_unslash( $_GET['occ'] ) ) : null;
		// phpcs:enable
		$event = Event::get( $event_id );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Registrations', 'legba-event' ); ?></h1>
			<?php self::admin_notice(); ?>
			<?php if ( ! $events || ! $event ) : ?>
				<p><?php esc_html_e( 'Create an event first.', 'legba-event' ); ?></p></div>
				<?php
				return;
			endif;

			$keys = Registration_Repository::occurrence_keys( $event_id );
			if ( null !== $occ_key && ! in_array( $occ_key, $keys, true ) ) {
				$occ_key = null;
			}
			?>
			<form method="get" style="margin:1em 0">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( Event_Post_Type::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<label for="cevreg-event" class="screen-reader-text"><?php esc_html_e( 'Event', 'legba-event' ); ?></label>
				<select id="cevreg-event" name="event" onchange="this.form.occ && (this.form.occ.value='');this.form.submit()">
					<?php foreach ( $events as $post ) : ?>
						<option value="<?php echo esc_attr( $post->ID ); ?>" <?php selected( $event_id, $post->ID ); ?>><?php echo esc_html( get_the_title( $post ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $event->repeats() ) : ?>
					<label for="cevreg-occ" class="screen-reader-text"><?php esc_html_e( 'Date', 'legba-event' ); ?></label>
					<select id="cevreg-occ" name="occ">
						<option value=""><?php esc_html_e( 'All dates', 'legba-event' ); ?></option>
						<?php foreach ( $keys as $key ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $occ_key, $key ); ?>><?php echo esc_html( self::occurrence_label( $event, $key ) ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<?php submit_button( __( 'Show', 'legba-event' ), 'secondary', '', false ); ?>
				<a class="button button-primary" href="
				<?php
				echo esc_url(
					wp_nonce_url(
						add_query_arg(
							array_filter(
								array(
									'action' => 'cevreg_export',
									'event'  => $event_id,
									'occ'    => (string) $occ_key,
								),
								'strlen'
							),
							admin_url( 'admin-post.php' )
						),
						'cevreg_export_' . $event_id
					)
				);
				?>
														"><?php esc_html_e( 'Export CSV', 'legba-event' ); ?></a>
				<?php self::reminder_button( $event, $occ_key ); ?>
			</form>
			<?php
			$rows = Registration_Repository::for_event( $event_id, ( null === $occ_key || '' === $occ_key ) && $event->repeats() ? null : (string) $occ_key );
			if ( ! $event->repeats() ) {
				printf(
					'<p>%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: confirmed seats, 2: capacity, 3: waitlisted seats. */
							__( 'Confirmed: %1$d / %2$s — Waitlist: %3$d', 'legba-event' ),
							Registration_Repository::seats( $event_id, '' ),
							$event->registration['capacity'] > 0 ? (string) $event->registration['capacity'] : '∞',
							Registration_Repository::seats( $event_id, '', Registration_Service::STATUS_WAITLIST )
						)
					)
				);
			} elseif ( null !== $occ_key && '' !== $occ_key ) {
				printf(
					'<p>%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: confirmed seats, 2: capacity, 3: waitlisted seats. */
							__( 'Confirmed: %1$d / %2$s — Waitlist: %3$d', 'legba-event' ),
							Registration_Repository::seats( $event_id, $occ_key ),
							$event->registration['capacity'] > 0 ? (string) $event->registration['capacity'] : '∞',
							Registration_Repository::seats( $event_id, $occ_key, Registration_Service::STATUS_WAITLIST )
						)
					)
				);
			}
			?>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Name', 'legba-event' ); ?></th>
					<th><?php esc_html_e( 'Email', 'legba-event' ); ?></th>
					<th><?php esc_html_e( 'Phone', 'legba-event' ); ?></th>
					<?php if ( $event->repeats() ) : ?>
						<th><?php esc_html_e( 'Date', 'legba-event' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( 'People', 'legba-event' ); ?></th>
					<th><?php esc_html_e( 'Status', 'legba-event' ); ?></th>
					<?php if ( $event->price_from() > 0 ) : ?>
						<th><?php esc_html_e( 'Payment', 'legba-event' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( 'Language', 'legba-event' ); ?></th>
					<th><?php esc_html_e( 'Registered on', 'legba-event' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="10"><?php esc_html_e( 'No registrations yet.', 'legba-event' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo esc_html( $r->first_name . ' ' . $r->last_name ); ?>
							<?php if ( ! empty( $r->notes ) ) : ?>
								<br><span class="cevreg-note" title="<?php esc_attr_e( 'Comments', 'legba-event' ); ?>"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> <?php echo esc_html( $r->notes ); ?></span>
							<?php endif; ?>
						</td>
						<td><a href="mailto:<?php echo esc_attr( $r->email ); ?>"><?php echo esc_html( $r->email ); ?></a></td>
						<td><?php echo esc_html( $r->phone ); ?></td>
						<?php if ( $event->repeats() ) : ?>
							<td><?php echo esc_html( self::occurrence_label( $event, $r->occurrence ) ); ?></td>
						<?php endif; ?>
						<td><?php echo esc_html( (string) $r->seats ); ?>
							<?php if ( ! empty( $r->ticket ) ) : ?>
								<br><span class="description"><?php echo esc_html( self::ticket_label( $event, $r->ticket ) ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( self::status_label( $r->status ) ); ?>
							<?php
							$reminded = Reminders::parse_sent( isset( $r->reminders ) ? $r->reminders : '' );
							if ( $reminded && Registration_Service::STATUS_CONFIRMED === $r->status ) {
								/* translators: %s: list of days, e.g. "7, 3". */
								echo '<br><span class="description">' . esc_html( sprintf( __( 'Reminders: %s d', 'legba-event' ), implode( ', ', $reminded ) ) ) . '</span>';
							}
							if ( ! empty( $r->checked_in ) ) {
								/* translators: %s: date and time. */
								echo '<br><strong class="cevreg-checked">✓ ' . esc_html( sprintf( __( 'Checked in %s', 'legba-event' ), get_date_from_gmt( $r->checked_in, 'H:i' ) ) ) . '</strong>';
							}
							?>
						</td>
						<?php if ( $event->price_from() > 0 ) : ?>
							<td>
								<?php
								$cents = Payments::to_cents( $r->amount );
								if ( $cents > 0 ) {
									echo '<strong>' . esc_html( Payments::format( $cents, $r->currency, I18n::date_lang( 'auto' ) ) ) . '</strong> · ' . esc_html( self::pay_status_label( $r->pay_status ) );
									if ( '' !== $r->pay_method ) {
										echo '<br><span class="description">' . esc_html( Payments::method_label( $r->pay_method ) ) . ( '' !== $r->pay_ref && 'paid' === $r->pay_status ? ' · ' . esc_html( $r->pay_ref ) : '' ) . '</span>';
									}
								} else {
									echo '—';
								}
								?>
							</td>
						<?php endif; ?>
						<td><?php echo esc_html( strtoupper( $r->lang ) ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $r->created_at, get_option( 'date_format' ) . ' H:i' ) ); ?></td>
						<td>
							<?php if ( Registration_Service::STATUS_PENDING === $r->status ) : ?>
								<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cevreg_mark_paid&id=' . $r->id ), 'cevreg_mark_paid_' . $r->id ) ); ?>"><?php esc_html_e( 'Mark as paid', 'legba-event' ); ?></a>
								<button type="button" class="button-link" data-cevreg-copy-admin="<?php echo esc_attr( Payments::pay_url( $r ) ); ?>"><?php esc_html_e( 'Copy payment link', 'legba-event' ); ?></button><br>
							<?php endif; ?>
							<?php if ( Registration_Service::STATUS_CANCELLED !== $r->status ) : ?>
								<a class="button-link-delete" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e( 'Cancel this registration?', 'legba-event' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cevreg_cancel&id=' . $r->id ), 'cevreg_cancel_' . $r->id ) ); ?>"><?php esc_html_e( 'Cancel', 'legba-event' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * "Send a reminder now" button for a one-off event or a chosen date.
	 *
	 * @param Event       $event Event.
	 * @param string|null $key   Selected occurrence key.
	 */
	private static function reminder_button( Event $event, $key ) {
		if ( $event->repeats() && ( null === $key || '' === $key ) ) {
			echo ' <span class="description">' . esc_html__( 'Choose a date to send a reminder.', 'legba-event' ) . '</span>';
			return;
		}
		$key = $event->repeats() ? (string) $key : '';
		$occ = $event->occurrence( $key );
		if ( ! $occ || $occ->start->getTimestamp() <= time() ) {
			return;
		}
		$url = wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action' => 'cevreg_remind',
						'event'  => $event->id,
						'occ'    => $key,
					),
					'strlen'
				),
				admin_url( 'admin-post.php' )
			),
			'cevreg_remind_' . $event->id
		);
		echo ' <a class="button" href="' . esc_url( $url ) . '" onclick="return confirm(this.dataset.confirm)" data-confirm="' . esc_attr__( 'Email a reminder now to every confirmed registrant of this date?', 'legba-event' ) . '">' . esc_html__( 'Send a reminder now', 'legba-event' ) . '</a>';
	}

	/**
	 * Notice after cancel.
	 */
	private static function admin_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['cevreg_reminded'] ) ) {
			$reminded = sanitize_key( wp_unslash( $_GET['cevreg_reminded'] ) );
			$parts    = array_map( 'intval', explode( '-', $reminded . '-0' ) );
			if ( 'past' === $reminded ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'This date has already started: no reminder was sent.', 'legba-event' ) . '</p></div>';
			} elseif ( 0 === $parts[1] ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Nobody is confirmed for this date yet: no reminder was sent.', 'legba-event' ) . '</p></div>';
			} elseif ( $parts[0] < $parts[1] ) {
				/* translators: 1: emails sent, 2: people to remind. */
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sprintf( __( 'Only %1$d of %2$d reminders could be sent. The site could not send the other emails: check its email setup (an SMTP plugin is recommended).', 'legba-event' ), $parts[0], $parts[1] ) ) . '</p></div>';
			} else {
				/* translators: %d: number of emails. */
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'Reminder sent to %d registrant.', 'Reminder sent to %d registrants.', $parts[0], 'legba-event' ), $parts[0] ) ) . '</p></div>';
			}
		}
		if ( isset( $_GET['cevreg_paid'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Payment recorded. The registration is confirmed and the person was notified.', 'legba-event' ) . '</p></div>';
		}
		if ( ! isset( $_GET['cevreg_cancelled'] ) ) {
			return;
		}
		$promoted = isset( $_GET['cevreg_promoted'] ) ? absint( $_GET['cevreg_promoted'] ) : 0;
		// phpcs:enable
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Registration cancelled.', 'legba-event' );
		if ( $promoted ) {
			/* translators: %d: number of people moved from the waitlist. */
			echo ' ' . esc_html( sprintf( _n( '%d registration moved from the waitlist and notified.', '%d registrations moved from the waitlist and notified.', $promoted, 'legba-event' ), $promoted ) );
		}
		echo '</p></div>';
	}

	/**
	 * CSV export endpoint.
	 */
	public static function export() {
		$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
		check_admin_referer( 'cevreg_export_' . $event_id );
		$event = Event::get( $event_id );
		if ( ! $event || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-event' ), 403 );
		}
		$occ = isset( $_GET['occ'] ) ? sanitize_text_field( wp_unslash( $_GET['occ'] ) ) : null;
		Csv_Exporter::download( $event, $occ );
	}

	/**
	 * "Mark as paid" for Interac / on-site payments.
	 */
	public static function mark_paid() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cevreg_mark_paid_' . $id );
		$reg = Registration_Repository::find( $id );
		if ( ! $reg || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-event' ), 403 );
		}
		$user = wp_get_current_user();
		Payments::complete( $reg, '' !== $reg->pay_method ? $reg->pay_method : 'manual', 'manual-' . $user->user_login . '-' . gmdate( 'Ymd' ) );
		$args = array(
			'post_type'   => Event_Post_Type::POST_TYPE,
			'page'        => self::PAGE,
			'event'       => (int) $reg->event_id,
			'cevreg_paid' => 1,
		);
		if ( '' !== (string) $reg->occurrence ) {
			$args['occ'] = $reg->occurrence;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Cancel endpoint: frees seats and promotes that date's waitlist in order.
	 */
	public static function cancel() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cevreg_cancel_' . $id );
		$reg = Registration_Repository::find( $id );
		if ( ! $reg || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-event' ), 403 );
		}

		$event_id = (int) $reg->event_id;
		$key      = (string) $reg->occurrence;
		Registration_Repository::set_status( $id, Registration_Service::STATUS_CANCELLED );
		/**
		 * Fires after a registration is cancelled by the team.
		 *
		 * @param object $reg Registration row (before cancellation).
		 */
		do_action( 'cevreg_registration_cancelled', $reg );

		$promoted = Payments::promote( $event_id, $key );

		$args = array(
			'post_type'        => Event_Post_Type::POST_TYPE,
			'page'             => self::PAGE,
			'event'            => $event_id,
			'cevreg_cancelled' => 1,
			'cevreg_promoted'  => $promoted,
		);
		if ( '' !== $key ) {
			$args['occ'] = $key;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php' ) ) );
		exit;
	}
}
