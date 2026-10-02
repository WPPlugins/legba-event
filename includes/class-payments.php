<?php
/**
 * Paid registrations: money helpers, payment methods, checkout flow, confirmation and expiry.
 *
 * A paid registration is stored as "pending" (its seats are held) until the payment is
 * verified with the provider (PayPal, Stripe) or marked paid by the team (Interac, on site).
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Payments.
 */
class Payments {

	const METHODS = array( 'paypal', 'stripe', 'interac', 'onsite' );
	const ONLINE  = array( 'paypal', 'stripe' );

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'template_redirect', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_post_cevreg_pay_start', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_nopriv_cevreg_pay_start', array( __CLASS__, 'handle_start' ) );
		add_action( 'cevreg_hourly', array( __CLASS__, 'expire_stale' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		Gateway_Stripe::hooks();
	}

	/**
	 * Schedules the hourly cleanup.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'cevreg_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'cevreg_hourly' );
		}
	}

	/**
	 * Capability needed to set prices.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters who may set event prices.
		 *
		 * @param string $cap Default manage_options (administrators).
		 */
		return (string) apply_filters( 'cevreg_payments_capability', 'manage_options' );
	}

	/* ---------- Money (pure) ---------- */

	/**
	 * "25", "25.5", "25,50", "1 234,50 $" → cents.
	 *
	 * @param mixed $value Amount.
	 * @return int
	 */
	public static function to_cents( $value ) {
		$v = preg_replace( '/[^0-9.,]/', '', (string) $value );
		if ( '' === $v ) {
			return 0;
		}
		$last = max( strrpos( $v, '.' ), strrpos( $v, ',' ) );
		if ( false !== $last && strlen( $v ) - $last - 1 <= 2 ) {
			$int  = preg_replace( '/[.,]/', '', substr( $v, 0, $last ) );
			$frac = str_pad( substr( $v, $last + 1 ), 2, '0' );
		} else {
			$int  = preg_replace( '/[.,]/', '', $v );
			$frac = '00';
		}
		return max( 0, (int) $int * 100 + (int) $frac );
	}

	/**
	 * Cents → "25.00".
	 *
	 * @param int $cents Cents.
	 * @return string
	 */
	public static function decimal( $cents ) {
		$cents = (int) $cents;
		return intdiv( $cents, 100 ) . '.' . str_pad( (string) ( $cents % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/**
	 * Localized amount: fr "1 234,50 $", en "$1,234.50".
	 *
	 * @param int    $cents    Cents.
	 * @param string $currency ISO code.
	 * @param string $lang     fr|en.
	 * @return string
	 */
	public static function format( $cents, $currency, $lang ) {
		$symbols = array(
			'CAD' => '$',
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'HTG' => 'G',
		);
		$code    = strtoupper( (string) $currency );
		$sym     = isset( $symbols[ $code ] ) ? $symbols[ $code ] : $code;
		$whole   = intdiv( (int) $cents, 100 );
		$frac    = str_pad( (string) ( (int) $cents % 100 ), 2, '0', STR_PAD_LEFT );
		if ( 'fr' === $lang ) {
			return number_format( $whole, 0, ',', "\u{202F}" ) . ',' . $frac . "\u{00A0}" . $sym;
		}
		return $sym . number_format( $whole, 0, '.', ',' ) . '.' . $frac;
	}

	/**
	 * Currency code from settings.
	 *
	 * @return string
	 */
	public static function currency() {
		$c = strtoupper( (string) Settings::get( 'currency' ) );
		return preg_match( '/^[A-Z]{3}$/', $c ) ? $c : 'CAD';
	}

	/* ---------- Methods ---------- */

	/**
	 * Enabled and configured methods.
	 *
	 * @return string[]
	 */
	public static function methods() {
		$s   = Settings::get();
		$out = array();
		if ( ! empty( $s['pay_paypal'] ) && '' !== $s['paypal_client'] && '' !== $s['paypal_secret'] ) {
			$out[] = 'paypal';
		}
		if ( ! empty( $s['pay_stripe'] ) && '' !== $s['stripe_secret'] ) {
			$out[] = 'stripe';
		}
		if ( ! empty( $s['pay_interac'] ) ) {
			$out[] = 'interac';
		}
		if ( ! empty( $s['pay_onsite'] ) ) {
			$out[] = 'onsite';
		}
		return $out;
	}

	/**
	 * Method label.
	 *
	 * @param string $method Method.
	 * @param string $mode   Language mode.
	 * @return string
	 */
	public static function method_label( $method, $mode = 'auto' ) {
		switch ( $method ) {
			case 'paypal':
				return 'PayPal';
			case 'stripe':
				return I18n::text( static fn() => __( 'Credit card, Apple Pay, Google Pay', 'legba-event' ), $mode );
			case 'interac':
				return I18n::text( static fn() => __( 'Interac e-Transfer', 'legba-event' ), $mode );
			case 'onsite':
				return I18n::text( static fn() => __( 'Pay on site', 'legba-event' ), $mode );
			case 'manual':
				return I18n::text( static fn() => __( 'Recorded by the team', 'legba-event' ), $mode );
		}
		return (string) $method;
	}

	/**
	 * Offline payment instructions.
	 *
	 * @param string $method  interac|onsite.
	 * @param object $row     Registration.
	 * @param string $lang    fr|en.
	 * @return string Plain text.
	 */
	public static function instructions( $method, $row, $lang ) {
		$amount = self::format( self::to_cents( $row->amount ), $row->currency, $lang );
		return I18n::with_language(
			$lang,
			static function () use ( $method, $row, $amount ) {
				if ( 'interac' === $method ) {
					$email = (string) Settings::get( 'interac_email' );
					/* translators: 1: amount, 2: email address, 3: registration number. */
					$text = sprintf( __( 'Send an Interac e-Transfer of %1$s to %2$s. In the message, write your registration number: %3$s. Your seat is confirmed when we receive the payment.', 'legba-event' ), $amount, $email, '#' . $row->id );
					$more = (string) Settings::get( 'interac_notes' );
				} else {
					/* translators: 1: amount, 2: registration number. */
					$text = sprintf( __( 'Pay %1$s on site before the event starts. Mention your registration number: %2$s.', 'legba-event' ), $amount, '#' . $row->id );
					$more = (string) Settings::get( 'onsite_notes' );
				}
				return trim( $text . ( '' !== $more ? "\n" . $more : '' ) );
			}
		);
	}

	/* ---------- Links ---------- */

	/**
	 * Secret key for a registration's payment links.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function token( $row ) {
		return substr( wp_hash( 'cevreg_pay_' . $row->id . '_' . $row->email . '_' . $row->created_at ), 0, 20 );
	}

	/**
	 * Registration from ID + key, or null.
	 *
	 * @param int    $id  ID.
	 * @param string $key Key.
	 * @return object|null
	 */
	public static function row_from_link( $id, $key ) {
		$row = Registration_Repository::find( (int) $id );
		return ( $row && hash_equals( self::token( $row ), (string) $key ) ) ? $row : null;
	}

	/**
	 * Payment page URL (event page with the payment panel).
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function pay_url( $row ) {
		$event = Event::get( (int) $row->event_id );
		$occ   = $event ? $event->occurrence( (string) $row->occurrence ) : null;
		$base  = $occ ? $occ->url() : get_permalink( (int) $row->event_id );
		return add_query_arg(
			array(
				'cevreg_pay' => $row->id,
				'k'          => self::token( $row ),
			),
			$base
		) . '#cevreg-pay';
	}

	/* ---------- Checkout ---------- */

	/**
	 * Starts payment for a pending registration. Returns the URL to send the visitor to.
	 *
	 * @param object $row    Registration (status pending).
	 * @param string $method Method.
	 * @return string
	 */
	public static function start( $row, $method ) {
		$event = Event::get( (int) $row->event_id );
		if ( ! $event || ! in_array( $method, self::methods(), true ) ) {
			return add_query_arg( 'cevreg_payres', 'error', self::pay_url( $row ) );
		}
		Registration_Repository::update(
			$row->id,
			array(
				'pay_method' => $method,
				'pay_status' => 'unpaid',
			)
		);
		$row   = Registration_Repository::find( $row->id );
		$key   = self::token( $row );
		$lang  = 'fr' === $row->lang ? 'fr' : 'en';
		$back  = static function ( $gateway, array $extra = array() ) use ( $row, $key ) {
			return add_query_arg(
				array_merge(
					array(
						'cevreg_return' => $gateway,
						'r'             => $row->id,
						'k'             => $key,
					),
					$extra
				),
				home_url( '/' )
			);
		};
		$cents = self::to_cents( $row->amount );
		$desc  = $event->title . ' – ' . Admin::occurrence_label( $event, (string) $row->occurrence );

		if ( 'paypal' === $method ) {
			$order = Gateway_PayPal::create_order(
				array(
					'reg_id'       => $row->id,
					'amount_cents' => $cents,
					'currency'     => $row->currency,
					'description'  => $desc,
					'return_url'   => $back( 'paypal' ),
					'cancel_url'   => $back( 'cancel' ),
					'locale'       => 'fr' === $lang ? 'fr-CA' : 'en-CA',
					'brand'        => get_bloginfo( 'name' ),
				)
			);
			if ( is_wp_error( $order ) ) {
				self::log( $order );
				return add_query_arg( 'cevreg_payres', 'error', self::pay_url( $row ) );
			}
			Registration_Repository::update( $row->id, array( 'pay_ref' => $order['id'] ) );
			return $order['url'];
		}

		if ( 'stripe' === $method ) {
			$seats   = max( 1, (int) $row->seats );
			$session = Gateway_Stripe::create_session(
				array(
					'reg_id'       => $row->id,
					'amount_cents' => intdiv( $cents, $seats ),
					'seats'        => $seats,
					'currency'     => $row->currency,
					'name'         => $desc,
					'email'        => $row->email,
					'success_url'  => $back( 'stripe' ) . '&session_id={CHECKOUT_SESSION_ID}',
					'cancel_url'   => $back( 'cancel' ),
					'locale'       => $lang,
				)
			);
			if ( is_wp_error( $session ) ) {
				self::log( $session );
				return add_query_arg( 'cevreg_payres', 'error', self::pay_url( $row ) );
			}
			Registration_Repository::update( $row->id, array( 'pay_ref' => $session['id'] ) );
			return $session['url'];
		}

		// Offline: send instructions by email; the seat stays held until the team marks it paid.
		Mailer::payment_instructions( $row );
		Mailer::notify_admin( $row );
		return add_query_arg( 'cevreg_payres', 'offline', self::pay_url( $row ) );
	}

	/**
	 * Visitor chose a method on the payment page.
	 */
	public static function handle_start() {
		$id  = isset( $_POST['r'] ) ? absint( $_POST['r'] ) : 0;
		$key = isset( $_POST['k'] ) ? sanitize_text_field( wp_unslash( $_POST['k'] ) ) : '';
		if ( ! isset( $_POST['cevreg_pay_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cevreg_pay_nonce'] ) ), 'cevreg_pay_' . $id ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$row    = self::row_from_link( $id, $key );
		$method = isset( $_POST['pay_method'] ) ? sanitize_key( wp_unslash( $_POST['pay_method'] ) ) : '';
		if ( ! $row || Registration_Service::STATUS_PENDING !== $row->status ) {
			wp_safe_redirect( $row ? self::pay_url( $row ) : home_url( '/' ) );
			exit;
		}
		wp_redirect( self::start( $row, $method ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- PayPal/Stripe checkout hosts.
		exit;
	}

	/**
	 * Return from PayPal / Stripe (or cancel).
	 */
	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed link (k) + provider verification.
		if ( ! isset( $_GET['cevreg_return'], $_GET['r'], $_GET['k'] ) ) {
			return;
		}
		$gateway = sanitize_key( wp_unslash( $_GET['cevreg_return'] ) );
		$row     = self::row_from_link( absint( $_GET['r'] ), sanitize_text_field( wp_unslash( $_GET['k'] ) ) );
		if ( ! $row ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$result = 'cancel';
		if ( Registration_Service::STATUS_PENDING !== $row->status ) {
			$result = Registration_Service::STATUS_CONFIRMED === $row->status ? 'paid' : 'expired';
		} elseif ( 'paypal' === $gateway ) {
			$order   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
			$capture = ( $order && $order === $row->pay_ref ) ? Gateway_PayPal::capture( $order ) : new \WP_Error( 'cevreg', 'order mismatch' );
			$ref     = is_wp_error( $capture ) ? '' : Gateway_PayPal::verify_capture( $capture, (int) $row->id, self::to_cents( $row->amount ), $row->currency );
			if ( is_wp_error( $capture ) ) {
				self::log( $capture );
			}
			$result = '' !== $ref && self::complete( $row, 'paypal', $ref ) ? 'paid' : 'error';
		} elseif ( 'stripe' === $gateway ) {
			$sid     = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : '';
			$session = ( $sid && $sid === $row->pay_ref ) ? Gateway_Stripe::retrieve( $sid ) : new \WP_Error( 'cevreg', 'session mismatch' );
			$ref     = is_wp_error( $session ) ? '' : Gateway_Stripe::verify_session( $session, (int) $row->id, self::to_cents( $row->amount ), $row->currency );
			$result  = '' !== $ref && self::complete( $row, 'stripe', $ref ) ? 'paid' : 'error';
		}
		// phpcs:enable
		wp_safe_redirect( add_query_arg( 'cevreg_payres', $result, self::pay_url( Registration_Repository::find( $row->id ) ) ) );
		exit;
	}

	/**
	 * Marks a pending registration paid and confirmed, then sends the confirmation (once).
	 *
	 * @param object $row    Registration.
	 * @param string $method Method.
	 * @param string $ref    Provider reference.
	 * @return bool True when the registration is (now) paid.
	 */
	public static function complete( $row, $method, $ref ) {
		$fresh = Registration_Repository::find( $row->id );
		if ( ! $fresh ) {
			return false;
		}
		if ( 'paid' === $fresh->pay_status ) {
			return true;
		}
		if ( Registration_Service::STATUS_PENDING !== $fresh->status && ! in_array( $method, self::ONLINE, true ) ) {
			return false;
		}
		// A late online payment for an expired hold still counts: the person paid.
		Registration_Repository::update(
			$fresh->id,
			array(
				'status'     => Registration_Service::STATUS_CONFIRMED,
				'pay_method' => $method,
				'pay_status' => 'paid',
				'pay_ref'    => mb_substr( (string) $ref, 0, 100 ),
			)
		);
		$fresh = Registration_Repository::find( $fresh->id );
		Mailer::registration( $fresh );
		Mailer::notify_admin( $fresh );

		/**
		 * Fires when a registration is paid.
		 *
		 * @param object $row Registration.
		 */
		do_action( 'cevreg_payment_completed', $fresh );
		return true;
	}

	/**
	 * Cancels online payments left unfinished, then offers the seats to the waitlist.
	 */
	public static function expire_stale() {
		$minutes = max( 15, (int) Settings::get( 'pay_hold' ) );
		foreach ( Registration_Repository::stale_pending( $minutes ) as $row ) {
			Registration_Repository::update(
				$row->id,
				array(
					'status'     => Registration_Service::STATUS_CANCELLED,
					'pay_status' => 'expired',
				)
			);
			self::promote( (int) $row->event_id, (string) $row->occurrence );
		}
	}

	/**
	 * Offers freed seats to the waitlist, first come first served.
	 * Free events: confirmed right away. Paid events: seat held and a payment link emailed.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $key      Occurrence key.
	 * @return int Number of people promoted.
	 */
	public static function promote( $event_id, $key ) {
		$event = Event::get( $event_id );
		if ( ! $event ) {
			return 0;
		}
		$ids = Registration_Service::promotable( $event->registration['capacity'], Registration_Repository::taken( $event_id, $key ), Registration_Repository::waitlist_queue( $event_id, $key ) );
		foreach ( $ids as $id ) {
			$row   = Registration_Repository::find( $id );
			$price = $event->ticket_price( isset( $row->ticket ) ? $row->ticket : '' );
			if ( $price > 0 ) {
				Registration_Repository::update(
					$id,
					array(
						'status'     => Registration_Service::STATUS_PENDING,
						'amount'     => self::decimal( $price * (int) $row->seats ),
						'currency'   => self::currency(),
						'pay_status' => 'unpaid',
						'created_at' => current_time( 'mysql', true ),
					)
				);
				Mailer::promoted_pay( Registration_Repository::find( $id ) );
			} else {
				Registration_Repository::set_status( $id, Registration_Service::STATUS_CONFIRMED );
				Mailer::promoted( $row );
			}
		}
		return count( $ids );
	}

	/**
	 * Logs gateway errors when WP_DEBUG_LOG is on.
	 *
	 * @param \WP_Error $error Error.
	 */
	private static function log( \WP_Error $error ) {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[cevreg] ' . $error->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/* ---------- Payment panel on the event page ---------- */

	/**
	 * Panel shown on the event page for ?cevreg_pay=ID&k=KEY.
	 *
	 * @param object $row  Registration.
	 * @param string $mode Language mode.
	 * @return string
	 */
	public static function panel( $row, $mode ) {
		$t     = static fn( callable $cb ) => I18n::text( $cb, $mode );
		$lang  = 'fr' === $row->lang ? 'fr' : I18n::date_lang( $mode );
		$event = Event::get( (int) $row->event_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$res  = isset( $_GET['cevreg_payres'] ) ? sanitize_key( wp_unslash( $_GET['cevreg_payres'] ) ) : '';
		$html = '<section class="cevreg-form cevreg-pay" id="cevreg-pay"><h2 class="cevreg-form__title">' . esc_html( $t( static fn() => __( 'Payment', 'legba-event' ) ) ) . '</h2>';

		$notices = array(
			'paid'    => array( 'success', static fn() => __( 'Payment received. Your registration is confirmed and a confirmation email is on its way.', 'legba-event' ) ),
			'cancel'  => array( 'info', static fn() => __( 'The payment was cancelled. Your seat is held for a short time: you can try again below.', 'legba-event' ) ),
			'error'   => array( 'error', static fn() => __( 'The payment could not be completed. No amount was charged. Please try again or choose another method.', 'legba-event' ) ),
			'expired' => array( 'error', static fn() => __( 'This registration expired before the payment was completed. Please register again.', 'legba-event' ) ),
		);
		if ( isset( $notices[ $res ] ) ) {
			$html .= '<div class="cevreg-notice cevreg-notice--' . esc_attr( $notices[ $res ][0] ) . '" role="alert"><p>' . esc_html( $t( $notices[ $res ][1] ) ) . '</p></div>';
		}

		$rows  = array(
			array( $t( static fn() => __( 'Registration', 'legba-event' ) ), '#' . $row->id . ' · ' . $row->first_name . ' ' . $row->last_name ),
			array( $t( static fn() => __( 'Date', 'legba-event' ) ), $event ? Admin::occurrence_label( $event, (string) $row->occurrence ) : '' ),
			array( $t( static fn() => __( 'People', 'legba-event' ) ), (string) $row->seats ),
			array( $t( static fn() => __( 'Total', 'legba-event' ) ), self::format( self::to_cents( $row->amount ), $row->currency, $lang ) ),
		);
		$html .= '<dl class="cevreg-info">';
		foreach ( $rows as $r ) {
			$html .= '<div><dt>' . esc_html( $r[0] ) . '</dt><dd>' . esc_html( $r[1] ) . '</dd></div>';
		}
		$html .= '</dl>';

		if ( 'paid' === $row->pay_status ) {
			if ( 'paid' !== $res ) {
				$html .= '<p class="cevreg-notice cevreg-notice--success">' . esc_html( $t( static fn() => __( 'This registration is paid and confirmed.', 'legba-event' ) ) ) . '</p>';
			}
			return $html . '</section>';
		}
		if ( Registration_Service::STATUS_PENDING !== $row->status ) {
			if ( 'expired' !== $res ) {
				$html .= '<p class="cevreg-notice cevreg-notice--error">' . esc_html( $t( static fn() => __( 'This registration expired before the payment was completed. Please register again.', 'legba-event' ) ) ) . '</p>';
			}
			return $html . '</section>';
		}
		if ( in_array( $row->pay_method, array( 'interac', 'onsite' ), true ) ) {
			$html .= '<div class="cevreg-notice cevreg-notice--info"><p><strong>' . esc_html( self::method_label( $row->pay_method, $mode ) ) . '</strong></p><p>' . nl2br( esc_html( self::instructions( $row->pay_method, $row, $lang ) ) ) . '</p></div>';
			$html .= '<p class="description">' . esc_html( $t( static fn() => __( 'These instructions were also sent to you by email. You can also pay another way:', 'legba-event' ) ) ) . '</p>';
		}
		return $html . self::method_form( $row, $mode, 'Pay now' ) . '</section>';
	}

	/**
	 * Method choice + button, posting to handle_start().
	 *
	 * @param object $row    Registration.
	 * @param string $mode   Mode.
	 * @param string $button Unused label key.
	 * @return string
	 */
	private static function method_form( $row, $mode, $button ) {
		unset( $button );
		$methods = self::methods();
		if ( ! $methods ) {
			return '';
		}
		$t     = static fn( callable $cb ) => I18n::text( $cb, $mode );
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cevreg-pay__form">';
		$html .= '<input type="hidden" name="action" value="cevreg_pay_start"><input type="hidden" name="r" value="' . esc_attr( $row->id ) . '"><input type="hidden" name="k" value="' . esc_attr( self::token( $row ) ) . '">';
		$html .= wp_nonce_field( 'cevreg_pay_' . $row->id, 'cevreg_pay_nonce', true, false );
		$html .= self::method_radios( $mode, $row->pay_method ? $row->pay_method : $methods[0] );
		$html .= '<p><button type="submit" class="cevreg-btn cevreg-btn--primary">' . esc_html( $t( static fn() => __( 'Pay now', 'legba-event' ) ) ) . '</button></p></form>';
		return $html;
	}

	/**
	 * Radio buttons for the enabled methods.
	 *
	 * @param string $mode    Mode.
	 * @param string $checked Checked method.
	 * @return string
	 */
	public static function method_radios( $mode, $checked ) {
		$methods = self::methods();
		if ( ! $methods ) {
			return '';
		}
		$html = '<fieldset class="cevreg-form__pay"><legend>' . esc_html( I18n::text( static fn() => __( 'Payment method', 'legba-event' ), $mode ) ) . '</legend>';
		foreach ( $methods as $m ) {
			$html .= '<label class="cevreg-paym"><input type="radio" name="pay_method" value="' . esc_attr( $m ) . '"' . checked( $checked, $m, false ) . '> <span class="cevreg-paym__name cevreg-paym--' . esc_attr( $m ) . '">' . esc_html( self::method_label( $m, $mode ) ) . '</span></label>';
		}
		return $html . '</fieldset>';
	}
}
