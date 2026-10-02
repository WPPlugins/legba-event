<?php
/**
 * Stripe Checkout (hosted payment page: cards, Apple Pay, Google Pay…).
 * Payment is confirmed by retrieving the session on return and by a signed webhook.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Stripe gateway.
 */
class Gateway_Stripe {

	const API = 'https://api.stripe.com/v1';

	/**
	 * Hooks the webhook route.
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers POST /cevreg/v1/stripe-webhook.
	 */
	public static function routes() {
		register_rest_route(
			Rest::NS,
			'/stripe-webhook',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Webhook URL to paste in the Stripe dashboard.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( Rest::NS . '/stripe-webhook' );
	}

	/**
	 * Checkout Session parameters. Pure.
	 *
	 * @param array $a reg_id, amount_cents (unit), seats, currency, name, email, success_url, cancel_url, locale; optional ref (other payments, e.g. "fee-12").
	 * @return array
	 */
	public static function session_params( array $a ) {
		$ref = isset( $a['ref'] ) ? (string) $a['ref'] : (string) (int) $a['reg_id'];
		return array(
			'mode'                                      => 'payment',
			'client_reference_id'                       => $ref,
			'metadata[cevreg_reg]'                      => $ref,
			'payment_intent_data[metadata][cevreg_reg]' => $ref,
			'customer_email'                            => $a['email'],
			'line_items[0][quantity]'                   => (string) max( 1, (int) $a['seats'] ),
			'line_items[0][price_data][currency]'       => strtolower( $a['currency'] ),
			'line_items[0][price_data][unit_amount]'    => (string) (int) $a['amount_cents'],
			'line_items[0][price_data][product_data][name]' => mb_substr( (string) $a['name'], 0, 250 ),
			'success_url'                               => $a['success_url'],
			'cancel_url'                                => $a['cancel_url'],
			'locale'                                    => 'fr' === $a['locale'] ? 'fr-CA' : 'en',
			'expires_at'                                => (string) ( time() + 31 * MINUTE_IN_SECONDS ),
		);
	}

	/**
	 * Whether a Checkout Session pays this registration in full. Pure.
	 *
	 * @param array      $session      Decoded session.
	 * @param int|string $reg_id   Registration ID (or add-on reference such as "fee-12").
	 * @param int        $total_cents  Expected total.
	 * @param string     $currency     Expected currency.
	 * @return string Payment reference, or '' when not valid.
	 */
	public static function verify_session( array $session, $reg_id, $total_cents, $currency ) {
		if ( ! isset( $session['payment_status'], $session['client_reference_id'], $session['amount_total'], $session['currency'] ) ) {
			return '';
		}
		if ( 'paid' !== $session['payment_status'] || (string) $reg_id !== (string) $session['client_reference_id'] ) {
			return '';
		}
		if ( (int) $session['amount_total'] !== (int) $total_cents || strtolower( $currency ) !== strtolower( $session['currency'] ) ) {
			return '';
		}
		$ref = isset( $session['payment_intent'] ) && is_string( $session['payment_intent'] ) ? $session['payment_intent'] : ( isset( $session['id'] ) ? $session['id'] : '' );
		return (string) $ref;
	}

	/**
	 * Verifies a Stripe-Signature header. Pure.
	 *
	 * @param string $payload   Raw body.
	 * @param string $header    Header value (t=…,v1=…).
	 * @param string $secret    Endpoint secret (whsec_…).
	 * @param int    $now       Now.
	 * @param int    $tolerance Seconds.
	 * @return bool
	 */
	public static function verify_signature( $payload, $header, $secret, $now, $tolerance = 300 ) {
		if ( '' === (string) $secret || '' === (string) $header ) {
			return false;
		}
		$time = null;
		$sigs = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$time = ctype_digit( $kv[1] ) ? (int) $kv[1] : null;
			} elseif ( 'v1' === $kv[0] ) {
				$sigs[] = $kv[1];
			}
		}
		if ( null === $time || ! $sigs || abs( $now - $time ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * API request.
	 *
	 * @param string $method GET|POST.
	 * @param string $path   Path.
	 * @param array  $params Form params.
	 * @return array|\WP_Error
	 */
	private static function request( $method, $path, array $params = array() ) {
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization'  => 'Bearer ' . Settings::get( 'stripe_secret' ),
				'Stripe-Version' => '2024-06-20',
			),
		);
		if ( 'POST' === $method ) {
			$args['body'] = $params;
		}
		$res = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			return new \WP_Error( 'cevreg_stripe', 'Stripe: ' . $msg );
		}
		return $body;
	}

	/**
	 * Creates a Checkout Session.
	 *
	 * @param array $a See session_params().
	 * @return array{id: string, url: string}|\WP_Error
	 */
	public static function create_session( array $a ) {
		$body = self::request( 'POST', '/checkout/sessions', self::session_params( $a ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( empty( $body['id'] ) || empty( $body['url'] ) ) {
			return new \WP_Error( 'cevreg_stripe', 'Stripe: no checkout URL.' );
		}
		return array(
			'id'  => (string) $body['id'],
			'url' => (string) $body['url'],
		);
	}

	/**
	 * Retrieves a session.
	 *
	 * @param string $id Session ID.
	 * @return array|\WP_Error
	 */
	public static function retrieve( $id ) {
		if ( ! preg_match( '/^cs_[A-Za-z0-9_]{8,200}$/', (string) $id ) ) {
			return new \WP_Error( 'cevreg_stripe', 'Invalid session.' );
		}
		return self::request( 'GET', '/checkout/sessions/' . rawurlencode( $id ) );
	}

	/**
	 * Webhook: checkout.session.completed / async_payment_succeeded.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function webhook( \WP_REST_Request $request ) {
		$payload = (string) $request->get_body();
		if ( ! self::verify_signature( $payload, (string) $request->get_header( 'stripe_signature' ), (string) Settings::get( 'stripe_webhook' ), time() ) ) {
			return new \WP_REST_Response( array( 'error' => 'bad signature' ), 400 );
		}
		$event = json_decode( $payload, true );
		$type  = is_array( $event ) && isset( $event['type'] ) ? $event['type'] : '';
		if ( in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) && isset( $event['data']['object'] ) ) {
			$session = $event['data']['object'];
			$cref    = isset( $session['client_reference_id'] ) ? (string) $session['client_reference_id'] : '';
			if ( ! ctype_digit( $cref ) ) {
				/**
				 * Fires for a paid Checkout Session that is not a registration (add-on payments).
				 *
				 * @param array  $session Session.
				 * @param string $cref    client_reference_id.
				 */
				do_action( 'cevreg_stripe_session', $session, $cref );
				return new \WP_REST_Response( array( 'received' => true ), 200 );
			}
			$row = Registration_Repository::find( (int) $cref );
			if ( $row ) {
				$ref = self::verify_session( $session, (int) $row->id, Payments::to_cents( $row->amount ), $row->currency );
				if ( '' !== $ref ) {
					Payments::complete( $row, 'stripe', $ref );
				}
			}
		}
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}
}
