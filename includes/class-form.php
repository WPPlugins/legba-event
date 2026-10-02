<?php
/**
 * Public registration form: rendering and submission handling, per occurrence.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Registration form.
 */
class Form {

	const ACTION = 'cevreg_register';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Shortcode [cevreg_registration_form id="123" occ="2026-10-06T18:30" lang="both"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts  = shortcode_atts(
			array(
				'id'   => 0,
				'occ'  => '',
				'lang' => '',
			),
			$atts,
			'cevreg_registration_form'
		);
		$id    = absint( $atts['id'] );
		$event = Event::get( $id ? $id : get_the_ID() );
		if ( ! $event ) {
			return '';
		}
		$occ  = '' !== $atts['occ'] ? $event->occurrence( sanitize_text_field( $atts['occ'] ) ) : $event->current_or_next( time() );
		$mode = '' === $atts['lang'] ? $event->registration['lang'] : I18n::normalize_mode( $atts['lang'] );
		return $occ ? self::render( $occ, $mode, true ) : '';
	}

	/**
	 * Form markup for one occurrence.
	 *
	 * @param Occurrence $occ        Occurrence.
	 * @param string     $mode       Language mode.
	 * @param bool       $with_title Show the event title and date.
	 * @return string
	 */
	public static function render( Occurrence $occ, $mode, $with_title ) {
		Assets::enqueue_front();
		$e  = $occ->event;
		$id = $e->id;
		$r  = $e->registration;
		$t  = static fn( callable $cb ) => I18n::text( $cb, $mode );
		$fa = 'cevreg-form-' . $id;

		if ( ! $r['enabled'] ) {
			return '';
		}

		ob_start();
		echo '<section class="cevreg-form" id="' . esc_attr( $fa ) . '">';
		if ( $with_title ) {
			echo '<h3>' . esc_html( $e->title ) . '</h3>';
		}
		echo '<h2 class="cevreg-form__title">' . esc_html( $t( static fn() => __( 'Register', 'legba-event' ) ) ) . '</h2>';
		if ( $e->repeats() || $with_title ) {
			echo '<p class="cevreg-form__when">' . esc_html( ucfirst( I18n::date( $occ->start, 'date_long', I18n::date_lang( $mode ) ) ) . ' · ' . Calendar::time_label( $occ, $mode ) ) . '</p>';
		}

		echo self::notice( $id, $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice().

		if ( in_array( $e->status, array( 'cancelled', 'postponed' ), true ) || Calendar::registration_closed( $occ ) ) {
			echo '<p class="cevreg-notice cevreg-notice--info">' . esc_html( $t( static fn() => __( 'Registrations are closed for this event.', 'legba-event' ) ) ) . '</p></section>';
			return (string) ob_get_clean();
		}

		Payments::expire_stale();
		$options = $e->ticket_options( $occ, $mode );
		$choice  = '';
		foreach ( $options as $tid => $opt ) {
			if ( $opt['on_sale'] && ( null === $opt['remaining'] || $opt['remaining'] > 0 ) ) {
				$choice = (string) $tid;
				break;
			}
		}
		if ( $options && '' === $choice ) {
			echo '<p class="cevreg-notice cevreg-notice--info">' . esc_html( $t( static fn() => __( 'No tickets are on sale right now.', 'legba-event' ) ) ) . '</p>';
			echo self::ticket_list( $options, $mode, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in ticket_list().
			echo '</section>';
			return (string) ob_get_clean();
		}
		$price = $options ? (int) $options[ $choice ]['price'] : (int) $r['price'];
		$paid  = $options ? max( wp_list_pluck( $options, 'price' ) ) > 0 : $r['price'] > 0;
		if ( $paid && ! Payments::methods() ) {
			echo '<p class="cevreg-notice cevreg-notice--info">' . esc_html( $t( static fn() => __( 'Online registration will open soon.', 'legba-event' ) ) ) . '</p></section>';
			return (string) ob_get_clean();
		}
		$taken = Registration_Repository::taken( $id, $occ->key() );
		$full  = $r['capacity'] > 0 && $taken >= $r['capacity'];
		if ( $full && ! $r['waitlist'] ) {
			echo '<p class="cevreg-notice cevreg-notice--info">' . esc_html( $t( static fn() => __( 'This event is full.', 'legba-event' ) ) ) . '</p></section>';
			return (string) ob_get_clean();
		}
		if ( $full ) {
			echo '<p class="cevreg-notice cevreg-notice--info">' . esc_html( $t( static fn() => __( 'This event is full. You can join the waitlist below.', 'legba-event' ) ) ) . '</p>';
		} elseif ( $r['capacity'] > 0 && Settings::get( 'show_seats_left' ) ) {
			$left = $r['capacity'] - $taken;
			/* translators: %d: seats left. */
			echo '<p class="cevreg-seats">' . esc_html( sprintf( $t( static fn() => _n( '%1$d seat left', '%1$d seats left', $left, 'legba-event' ) ), $left ) ) . '</p>';
		}

		$default_lang = I18n::normalize_single( 'both' === $mode ? '' : $mode, get_locale() );
		$phone_mode   = (string) Settings::get( 'phone_field' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( $id ); ?>">
			<input type="hidden" name="occurrence" value="<?php echo esc_attr( $occ->key() ); ?>">
			<?php wp_nonce_field( self::ACTION . '_' . $id, 'cevreg_nonce' ); ?>
			<p class="cevreg-hp" aria-hidden="true"><label>Website <input type="text" name="cevreg_website" tabindex="-1" autocomplete="off"></label></p>

			<div class="cevreg-form__grid">
				<p>
					<label for="<?php echo esc_attr( $fa ); ?>-first"><?php echo esc_html( $t( static fn() => __( 'First name', 'legba-event' ) ) ); ?> *</label>
					<input type="text" id="<?php echo esc_attr( $fa ); ?>-first" name="first_name" required autocomplete="given-name" maxlength="100">
				</p>
				<p>
					<label for="<?php echo esc_attr( $fa ); ?>-last"><?php echo esc_html( $t( static fn() => __( 'Last name', 'legba-event' ) ) ); ?> *</label>
					<input type="text" id="<?php echo esc_attr( $fa ); ?>-last" name="last_name" required autocomplete="family-name" maxlength="100">
				</p>
				<p>
					<label for="<?php echo esc_attr( $fa ); ?>-email"><?php echo esc_html( $t( static fn() => __( 'Email', 'legba-event' ) ) ); ?> *</label>
					<input type="email" id="<?php echo esc_attr( $fa ); ?>-email" name="email" required autocomplete="email" maxlength="190">
				</p>
				<?php if ( 'hidden' !== $phone_mode ) : ?>
				<p>
					<label for="<?php echo esc_attr( $fa ); ?>-phone"><?php echo esc_html( 'required' === $phone_mode ? $t( static fn() => __( 'Phone', 'legba-event' ) ) . ' *' : $t( static fn() => __( 'Phone (optional)', 'legba-event' ) ) ); ?></label>
					<input type="tel" id="<?php echo esc_attr( $fa ); ?>-phone" name="phone" autocomplete="tel" maxlength="25"<?php echo 'required' === $phone_mode ? ' required' : ''; ?>>
				</p>
				<?php endif; ?>
				<?php if ( $r['max_seats'] > 1 ) : ?>
				<p>
					<label for="<?php echo esc_attr( $fa ); ?>-seats"><?php echo esc_html( $t( static fn() => __( 'Number of people', 'legba-event' ) ) ); ?></label>
					<input type="number" id="<?php echo esc_attr( $fa ); ?>-seats" name="seats" min="1" max="<?php echo esc_attr( $r['max_seats'] ); ?>" value="1">
				</p>
				<?php else : ?>
					<input type="hidden" name="seats" value="1">
				<?php endif; ?>
			</div>

			<?php
			if ( $options ) {
				echo self::ticket_list( $options, $mode, $choice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in ticket_list().
			}
			if ( $paid ) :
				$lang_price = I18n::date_lang( $mode );
				?>
				<div data-cevreg-paid-only<?php echo 0 === $price ? ' hidden' : ''; ?>>
				<p class="cevreg-price" data-cevreg-price="<?php echo esc_attr( $price ); ?>" data-cevreg-currency="<?php echo esc_attr( Payments::currency() ); ?>" data-cevreg-lang="<?php echo esc_attr( $lang_price ); ?>">
					<?php echo esc_html( $t( static fn() => __( 'Price per person', 'legba-event' ) ) ); ?>: <strong data-cevreg-unit><?php echo esc_html( Payments::format( $price, Payments::currency(), $lang_price ) ); ?></strong>
					<?php if ( $r['max_seats'] > 1 ) : ?>
						· <?php echo esc_html( $t( static fn() => __( 'Total', 'legba-event' ) ) ); ?>: <strong data-cevreg-total><?php echo esc_html( Payments::format( $price, Payments::currency(), $lang_price ) ); ?></strong>
					<?php endif; ?>
				</p>
				<?php
				if ( ! $full ) {
					echo Payments::method_radios( $mode, Payments::methods()[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method_radios().
				}
				?>
				</div>
				<?php
			endif;
			?>

			<?php if ( Settings::get( 'notes_field' ) ) : ?>
			<p class="cevreg-form__notes">
				<label for="<?php echo esc_attr( $fa ); ?>-notes"><?php echo esc_html( $t( static fn() => __( 'Comments (optional)', 'legba-event' ) ) ); ?></label>
				<textarea id="<?php echo esc_attr( $fa ); ?>-notes" name="notes" rows="3" maxlength="1000" placeholder="<?php echo esc_attr( $t( static fn() => __( 'Allergies, accessibility needs, questions…', 'legba-event' ) ) ); ?>"></textarea>
			</p>
			<?php endif; ?>

			<?php if ( 'both' === $mode ) : ?>
			<fieldset class="cevreg-form__lang">
				<legend><?php echo esc_html( $t( static fn() => __( 'Preferred language for emails', 'legba-event' ) ) ); ?></legend>
				<label><input type="radio" name="lang" value="fr" <?php checked( $default_lang, 'fr' ); ?>> Français</label>
				<label><input type="radio" name="lang" value="en" <?php checked( $default_lang, 'en' ); ?>> English</label>
			</fieldset>
			<?php else : ?>
				<input type="hidden" name="lang" value="<?php echo esc_attr( $default_lang ); ?>">
			<?php endif; ?>

			<?php
			if ( Settings::get( 'consent' ) ) :
				$consent = trim( (string) Settings::get( 'consent_text' ) );
				?>
			<p class="cevreg-form__consent"><label class="cevreg-check"><input type="checkbox" name="consent" value="1" required> <span><?php echo esc_html( '' !== $consent ? $consent : $t( static fn() => __( 'I agree that my information is used to manage my registration.', 'legba-event' ) ) ); ?> *</span></label></p>
			<?php endif; ?>

			<p><button type="submit" class="cevreg-btn cevreg-btn--primary cevreg-btn--lg"<?php echo $options && ! $full ? ' data-label-pay="' . esc_attr( $t( static fn() => __( 'Register and pay', 'legba-event' ) ) ) . '" data-label-free="' . esc_attr( $t( static fn() => __( 'Register', 'legba-event' ) ) ) . '"' : ''; ?>>
				<?php
				if ( $full ) {
					echo esc_html( $t( static fn() => __( 'Join the waitlist', 'legba-event' ) ) );
				} elseif ( $price > 0 ) {
					echo esc_html( $t( static fn() => __( 'Register and pay', 'legba-event' ) ) );
				} else {
					echo esc_html( $t( static fn() => __( 'Register', 'legba-event' ) ) );
				}
				?>
			</button></p>
		</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Ticket type choices.
	 *
	 * @param array  $options Options (see Event::ticket_options()).
	 * @param string $mode    Language mode.
	 * @param string $choice  Checked ticket ('' = none can be chosen).
	 * @return string
	 */
	private static function ticket_list( array $options, $mode, $choice ) {
		$lang = I18n::date_lang( $mode );
		$html = '<fieldset class="cevreg-tickets"><legend>' . esc_html( I18n::text( static fn() => __( 'Ticket', 'legba-event' ), $mode ) ) . '</legend>';
		foreach ( $options as $tid => $opt ) {
			$ok    = $opt['on_sale'] && ( null === $opt['remaining'] || $opt['remaining'] > 0 );
			$price = (int) $opt['price'] > 0 ? Payments::format( (int) $opt['price'], Payments::currency(), $lang ) : I18n::text( static fn() => __( 'Free', 'legba-event' ), $mode );
			$html .= '<label class="cevreg-ticket' . ( $ok ? '' : ' is-off' ) . '"><input type="radio" name="ticket" value="' . esc_attr( $tid ) . '" data-price="' . esc_attr( (int) $opt['price'] ) . '"' . checked( $choice, (string) $tid, false ) . disabled( $ok, false, false ) . '>';
			$html .= '<span class="cevreg-ticket__main"><strong>' . esc_html( $opt['label'] ) . '</strong>';
			if ( '' !== (string) $opt['note'] ) {
				$html .= '<small>' . esc_html( $opt['note'] ) . '</small>';
			}
			$html .= '</span><span class="cevreg-ticket__price">' . esc_html( $price ) . '</span></label>';
		}
		return $html . '</fieldset>';
	}

	/**
	 * Result message after a redirect.
	 *
	 * @param int    $id   Event ID.
	 * @param string $mode Language mode.
	 * @return string Escaped HTML.
	 */
	private static function notice( $id, $mode ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET['cevreg_result'], $_GET['cevreg_eid'] ) || absint( $_GET['cevreg_eid'] ) !== $id ) {
			return '';
		}
		$result = sanitize_key( wp_unslash( $_GET['cevreg_result'] ) );
		$codes  = isset( $_GET['cevreg_errors'] ) ? array_filter( explode( ',', sanitize_text_field( wp_unslash( $_GET['cevreg_errors'] ) ) ) ) : array();
		// phpcs:enable

		$messages = array(
			'confirmed' => array( 'success', static fn() => __( 'Thank you! Your registration is confirmed. A confirmation email is on its way.', 'legba-event' ) ),
			'waitlist'  => array( 'info', static fn() => __( 'The event is full: you are on the waitlist. We will email you if a seat opens up.', 'legba-event' ) ),
			'full'      => array( 'error', static fn() => __( 'Sorry, the event is full.', 'legba-event' ) ),
			'duplicate' => array( 'info', static fn() => __( 'This email address is already registered for this event.', 'legba-event' ) ),
			'closed'    => array( 'error', static fn() => __( 'Registrations are closed for this event.', 'legba-event' ) ),
			'invalid'   => array( 'error', static fn() => __( 'Please correct the fields below.', 'legba-event' ) ),
			'expired'   => array( 'error', static fn() => __( 'The form expired. Please try again.', 'legba-event' ) ),
		);
		if ( ! isset( $messages[ $result ] ) ) {
			return '';
		}

		$field_errors = array(
			'name'    => static fn() => __( 'First and last name are required.', 'legba-event' ),
			'email'   => static fn() => __( 'Enter a valid email address.', 'legba-event' ),
			'phone'   => static fn() => __( 'Enter a valid phone number.', 'legba-event' ),
			'seats'   => static fn() => __( 'The number of people is not allowed.', 'legba-event' ),
			'ticket'  => static fn() => __( 'This ticket is no longer available. Please choose another one.', 'legba-event' ),
			'consent' => static fn() => __( 'Please accept the conditions.', 'legba-event' ),
		);

		$html = '<div class="cevreg-notice cevreg-notice--' . esc_attr( $messages[ $result ][0] ) . '" role="alert"><p>' . esc_html( I18n::text( $messages[ $result ][1], $mode ) ) . '</p>';
		if ( $codes ) {
			$html .= '<ul>';
			foreach ( $codes as $code ) {
				if ( isset( $field_errors[ $code ] ) ) {
					$html .= '<li>' . esc_html( I18n::text( $field_errors[ $code ], $mode ) ) . '</li>';
				}
			}
			$html .= '</ul>';
		}
		return $html . '</div>';
	}

	/**
	 * Handles a submission (admin-post.php) and redirects back to the form.
	 */
	public static function handle() {
		$id    = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$nonce = isset( $_POST['cevreg_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['cevreg_nonce'] ) ) : '';
		$key   = isset( $_POST['occurrence'] ) ? sanitize_text_field( wp_unslash( $_POST['occurrence'] ) ) : '';
		$event = Event::get( $id );

		if ( ! $event || 'publish' !== get_post_status( $id ) || ! $event->registration['enabled'] ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$occ = $event->occurrence( $key );
		if ( ! $occ ) {
			self::back( $id, 'closed' );
		}
		if ( ! wp_verify_nonce( $nonce, self::ACTION . '_' . $id ) ) {
			self::back( $id, 'expired' );
		}
		// Honeypot: bots fill every field. Pretend success, store nothing.
		if ( ! empty( $_POST['cevreg_website'] ) ) {
			self::back( $id, 'confirmed' );
		}
		if ( in_array( $event->status, array( 'cancelled', 'postponed' ), true ) || Calendar::registration_closed( $occ ) ) {
			self::back( $id, 'closed' );
		}

		$r     = $event->registration;
		$input = map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep(), then validated in validate().
		$check = Registration_Service::validate(
			is_array( $input ) ? $input : array(),
			$r['max_seats'],
			array(
				'phone'   => (string) Settings::get( 'phone_field' ),
				'notes'   => (bool) Settings::get( 'notes_field' ),
				'consent' => (bool) Settings::get( 'consent' ),
			)
		);
		if ( $check['errors'] ) {
			self::back( $id, 'invalid', $check['errors'] );
		}
		$data = $check['data'];

		if ( Registration_Repository::email_exists( $id, $occ->key(), $data['email'] ) ) {
			self::back( $id, 'duplicate' );
		}

		Payments::expire_stale();
		$options = $event->ticket_options( $occ );
		$ticket  = '';
		$price   = (int) $r['price'];
		if ( $options ) {
			$ticket = isset( $_POST['ticket'] ) ? sanitize_text_field( wp_unslash( $_POST['ticket'] ) ) : '';
			$opt    = isset( $options[ $ticket ] ) ? $options[ $ticket ] : null;
			if ( ! $opt || ! $opt['on_sale'] || ( null !== $opt['remaining'] && $opt['remaining'] < $data['seats'] ) ) {
				self::back( $id, 'invalid', array( 'ticket' ) );
			}
			$price = (int) $opt['price'];
		}
		$status = Registration_Service::decide_status( $r['capacity'], Registration_Repository::taken( $id, $occ->key() ), $data['seats'], $r['waitlist'] );
		if ( Registration_Service::RESULT_FULL === $status ) {
			self::back( $id, 'full' );
		}

		$payment = array( 'ticket' => $ticket );
		$method  = '';
		if ( $price > 0 && Registration_Service::STATUS_CONFIRMED === $status ) {
			$methods = Payments::methods();
			$method  = isset( $_POST['pay_method'] ) ? sanitize_key( wp_unslash( $_POST['pay_method'] ) ) : '';
			if ( ! $methods ) {
				self::back( $id, 'closed' );
			}
			if ( ! in_array( $method, $methods, true ) ) {
				$method = $methods[0];
			}
			$status  = Registration_Service::STATUS_PENDING;
			$payment = array(
				'amount'     => Payments::decimal( $price * $data['seats'] ),
				'currency'   => Payments::currency(),
				'pay_status' => 'unpaid',
				'ticket'     => $ticket,
			);
		}

		$reg_id = Registration_Repository::insert( $id, $occ->key(), $data, $status, $payment );
		if ( ! $reg_id ) {
			self::back( $id, 'invalid' );
		}

		$row = Registration_Repository::find( $reg_id );
		if ( Registration_Service::STATUS_PENDING === $status ) {
			// Paid event: the seat is held; confirmation is sent once the payment is verified.
			wp_redirect( Payments::start( $row, $method ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- PayPal/Stripe checkout hosts.
			exit;
		}
		Mailer::registration( $row );
		Mailer::notify_admin( $row );

		/**
		 * Fires after a registration is stored.
		 *
		 * @param int    $reg_id Registration ID.
		 * @param int    $id     Event ID.
		 * @param string $status confirmed|waitlist.
		 * @param string $key    Occurrence key.
		 */
		do_action( 'cevreg_registered', $reg_id, $id, $status, $occ->key() );

		$thanks = (int) Settings::get( 'thank_you_page' );
		if ( $thanks && Registration_Service::STATUS_CONFIRMED === $status && 'publish' === get_post_status( $thanks ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'cevreg_result' => 'confirmed',
						'cevreg_eid'    => $id,
					),
					get_permalink( $thanks )
				)
			);
			exit;
		}
		self::back( $id, $status );
	}

	/**
	 * Redirects back to the form with a result code and exits.
	 *
	 * @param int      $id     Event ID.
	 * @param string   $result Result code.
	 * @param string[] $errors Field error codes.
	 */
	private static function back( $id, $result, array $errors = array() ) {
		$url = wp_get_referer();
		if ( ! $url ) {
			$url = get_permalink( $id );
		}
		$url  = remove_query_arg( array( 'cevreg_result', 'cevreg_eid', 'cevreg_errors' ), $url );
		$args = array(
			'cevreg_result' => $result,
			'cevreg_eid'    => $id,
		);
		if ( $errors ) {
			$args['cevreg_errors'] = implode( ',', $errors );
		}
		wp_safe_redirect( add_query_arg( $args, $url ) . '#cevreg-form-' . $id );
		exit;
	}
}
