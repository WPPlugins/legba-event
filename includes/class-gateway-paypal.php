<?php
/**
 * PayPal Checkout (Orders API v2): the order is created and captured on the server,
 * so no payment is recorded unless PayPal confirms the capture.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * PayPal gateway.
 */
class Gateway_PayPal {

	/**
	 * API base URL.
	 *
	 * @return string
	 */
	public static function base() {
		return 'live' === Settings::get( 'paypal_mode' ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
	}

	/**
	 * Order payload. Pure.
	 *
	 * @param array $a reg_id, amount_cents, currency, description, return_url, cancel_url, locale, brand.
	 * @return array
	 */
	public static function order_payload( array $a ) {
		return array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(
				array(
					'reference_id' => 'reg-' . (int) $a['reg_id'],
					'custom_id'    => (string) (int) $a['reg_id'],
					'description'  => mb_substr( (string) $a['description'], 0, 127 ),
					'amount'       => array(
						'currency_code' => strtoupper( $a['currency'] ),
						'value'         => Payments::decimal( (int) $a['amount_cents'] ),
					),
				),
			),
			'payment_source' => array(
				'paypal' => array(
					'experience_context' => array(
						'brand_name'          => mb_substr( (string) $a['brand'], 0, 127 ),
						'locale'              => $a['locale'],
						'shipping_preference' => 'NO_SHIPPING',
						'user_action'         => 'PAY_NOW',
						'return_url'          => $a['return_url'],
						'cancel_url'          => $a['cancel_url'],
					),
				),
			),
		);
	}

	/**
	 * Whether a capture response pays this registration in full. Pure.
	 *
	 * @param array  $capture      Decoded capture response.
	 * @param int    $reg_id       Registration ID.
	 * @param int    $amount_cents Expected amount.
	 * @param string $currency    Expected currency.
	 * @return string Capture ID, or '' when not valid.
	 */
	public static function verify_capture( array $capture, $reg_id, $amount_cents, $currency ) {
		if ( ! isset( $capture['status'] ) || 'COMPLETED' !== $capture['status'] ) {
			return '';
		}
		$unit = isset( $capture['purchase_units'][0] ) ? $capture['purchase_units'][0] : array();
		$cap  = isset( $unit['payments']['captures'][0] ) ? $unit['payments']['captures'][0] : array();
		if ( ! $cap || ! isset( $cap['status'], $cap['amount']['value'], $cap['amount']['currency_code'] ) || 'COMPLETED' !== $cap['status'] ) {
			return '';
		}
		$custom = isset( $cap['custom_id'] ) ? $cap['custom_id'] : ( isset( $unit['custom_id'] ) ? $unit['custom_id'] : '' );
		if ( (string) (int) $reg_id !== (string) $custom ) {
			return '';
		}
		if ( Payments::to_cents( $cap['amount']['value'] ) !== (int) $amount_cents || strtoupper( $currency ) !== strtoupper( $cap['amount']['currency_code'] ) ) {
			return '';
		}
		return isset( $cap['id'] ) ? (string) $cap['id'] : '';
	}

	/**
	 * OAuth access token (cached).
	 *
	 * @return string|\WP_Error
	 */
	private static function token() {
		$key    = 'cevreg_pp_token_' . md5( self::base() . Settings::get( 'paypal_client' ) );
		$cached = get_transient( $key );
		if ( $cached ) {
			return $cached;
		}
		$res  = wp_remote_post(
			self::base() . '/v1/oauth2/token',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( Settings::get( 'paypal_client' ) . ':' . Settings::get( 'paypal_secret' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
					'Accept'        => 'application/json',
				),
				'body'    => array( 'grant_type' => 'client_credentials' ),
			)
		);
		$body = self::decode( $res );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( empty( $body['access_token'] ) ) {
			return new \WP_Error( 'cevreg_paypal', 'PayPal authentication failed.' );
		}
		set_transient( $key, $body['access_token'], max( 60, (int) ( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) - 120 ) );
		return $body['access_token'];
	}

	/**
	 * Decodes an API response.
	 *
	 * @param array|\WP_Error $res Response.
	 * @return array|\WP_Error
	 */
	private static function decode( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = is_array( $body ) && isset( $body['message'] ) ? $body['message'] : 'HTTP ' . $code;
			return new \WP_Error( 'cevreg_paypal', 'PayPal: ' . $msg );
		}
		return $body;
	}

	/**
	 * Authorized JSON request.
	 *
	 * @param string $path Path.
	 * @param array  $data Payload.
	 * @param string $idem Idempotency key.
	 * @return array|\WP_Error
	 */
	private static function post( $path, array $data, $idem ) {
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		return self::decode(
			wp_remote_post(
				self::base() . $path,
				array(
					'timeout' => 30,
					'headers' => array(
						'Authorization'     => 'Bearer ' . $token,
						'Content-Type'      => 'application/json',
						'Prefer'            => 'return=representation',
						'PayPal-Request-Id' => $idem,
					),
					'body'    => $data ? wp_json_encode( $data ) : '{}',
				)
			)
		);
	}

	/**
	 * Creates an order and returns [order_id, approve_url].
	 *
	 * @param array $a See order_payload().
	 * @return array{id: string, url: string}|\WP_Error
	 */
	public static function create_order( array $a ) {
		$body = self::post( '/v2/checkout/orders', self::order_payload( $a ), 'cevreg-order-' . $a['reg_id'] . '-' . wp_generate_password( 8, false ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		foreach ( isset( $body['links'] ) ? $body['links'] : array() as $link ) {
			if ( isset( $link['rel'], $link['href'] ) && in_array( $link['rel'], array( 'payer-action', 'approve' ), true ) ) {
				return array(
					'id'  => (string) $body['id'],
					'url' => (string) $link['href'],
				);
			}
		}
		return new \WP_Error( 'cevreg_paypal', 'PayPal: no approval link.' );
	}

	/**
	 * Captures an approved order.
	 *
	 * @param string $order_id Order ID.
	 * @return array|\WP_Error Decoded response.
	 */
	public static function capture( $order_id ) {
		if ( ! preg_match( '/^[A-Z0-9]{5,40}$/', (string) $order_id ) ) {
			return new \WP_Error( 'cevreg_paypal', 'Invalid order.' );
		}
		return self::post( '/v2/checkout/orders/' . rawurlencode( $order_id ) . '/capture', array(), 'cevreg-capture-' . $order_id );
	}
}
