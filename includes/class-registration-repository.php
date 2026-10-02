<?php
/**
 * Database access for registrations.
 *
 * Registrations belong to an event and an occurrence key ('' for one-off events).
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Registration repository.
 *
 * Direct queries are intentional: the data lives in a custom table.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 */
class Registration_Repository {

	/**
	 * Inserts a registration and returns its ID (0 on failure).
	 *
	 * @param int    $event_id   Event post ID.
	 * @param string $occurrence Occurrence key.
	 * @param array  $data       Validated data.
	 * @param string $status     Status.
	 * @param array  $payment    Optional amount, currency, pay_method, pay_status, ticket.
	 * @return int
	 */
	public static function insert( $event_id, $occurrence, array $data, $status, array $payment = array() ) {
		global $wpdb;
		$ok = $wpdb->insert(
			Installer::table_name(),
			array(
				'event_id'   => (int) $event_id,
				'occurrence' => (string) $occurrence,
				'first_name' => $data['first_name'],
				'last_name'  => $data['last_name'],
				'email'      => $data['email'],
				'phone'      => $data['phone'],
				'seats'      => (int) $data['seats'],
				'status'     => $status,
				'lang'       => $data['lang'],
				'amount'     => isset( $payment['amount'] ) ? $payment['amount'] : '0.00',
				'currency'   => isset( $payment['currency'] ) ? $payment['currency'] : '',
				'pay_method' => isset( $payment['pay_method'] ) ? $payment['pay_method'] : '',
				'pay_status' => isset( $payment['pay_status'] ) ? $payment['pay_status'] : '',
				'ticket'     => isset( $payment['ticket'] ) ? (string) $payment['ticket'] : '',
				'notes'      => isset( $data['notes'] ) ? (string) $data['notes'] : '',
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Seats used by an occurrence for a status.
	 *
	 * @param int    $event_id   Event ID.
	 * @param string $occurrence Occurrence key.
	 * @param string $status     Status.
	 * @return int
	 */
	public static function seats( $event_id, $occurrence = '', $status = Registration_Service::STATUS_CONFIRMED ) {
		global $wpdb;
		$table = Installer::table_name();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(seats),0) FROM {$table} WHERE event_id = %d AND occurrence = %s AND status = %s",
				$event_id,
				(string) $occurrence,
				$status
			)
		);
	}

	/**
	 * Seats held for an occurrence: confirmed plus awaiting payment.
	 *
	 * @param int    $event_id   Event ID.
	 * @param string $occurrence Occurrence key.
	 * @return int
	 */
	public static function taken( $event_id, $occurrence = '' ) {
		return self::seats( $event_id, $occurrence ) + self::seats( $event_id, $occurrence, Registration_Service::STATUS_PENDING );
	}

	/**
	 * Updates columns of a registration.
	 *
	 * @param int   $id     Registration ID.
	 * @param array $fields Column => value (status, amount, currency, pay_method, pay_status, pay_ref, created_at).
	 * @return bool
	 */
	public static function update( $id, array $fields ) {
		global $wpdb;
		$allowed = array( 'status', 'amount', 'currency', 'pay_method', 'pay_status', 'pay_ref', 'created_at', 'reminders', 'ticket', 'code', 'checked_in' );
		$fields  = array_intersect_key( $fields, array_flip( $allowed ) );
		if ( ! $fields ) {
			return false;
		}
		return false !== $wpdb->update( Installer::table_name(), $fields, array( 'id' => (int) $id ), array_fill( 0, count( $fields ), '%s' ), array( '%d' ) );
	}

	/**
	 * Online payments started more than $minutes ago and still unpaid, and waitlist offers older than a day.
	 *
	 * @param int $minutes Hold time.
	 * @return array<int, object>
	 */
	public static function stale_pending( $minutes ) {
		global $wpdb;
		$table = Installer::table_name();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s AND ( ( pay_method IN ('paypal','stripe') AND created_at < %s ) OR ( pay_method = '' AND created_at < %s ) ) LIMIT 200",
				Registration_Service::STATUS_PENDING,
				gmdate( 'Y-m-d H:i:s', time() - (int) $minutes * MINUTE_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			)
		);
	}

	/**
	 * Seats per status over all occurrences of an event.
	 *
	 * @param int $event_id Event ID.
	 * @return array{confirmed: int, waitlist: int, pending: int}
	 */
	public static function totals( $event_id ) {
		global $wpdb;
		$table = Installer::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT status, COALESCE(SUM(seats),0) AS seats FROM {$table} WHERE event_id = %d GROUP BY status", $event_id )
		);
		$out   = array(
			'confirmed' => 0,
			'waitlist'  => 0,
			'pending'   => 0,
		);
		foreach ( $rows as $row ) {
			if ( isset( $out[ $row->status ] ) ) {
				$out[ $row->status ] = (int) $row->seats;
			}
		}
		return $out;
	}

	/**
	 * Whether this email already holds an active registration for the occurrence.
	 *
	 * @param int    $event_id   Event ID.
	 * @param string $occurrence Occurrence key.
	 * @param string $email      Email.
	 * @return bool
	 */
	public static function email_exists( $event_id, $occurrence, $email ) {
		global $wpdb;
		$table = Installer::table_name();
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE event_id = %d AND occurrence = %s AND email = %s AND status <> %s LIMIT 1",
				$event_id,
				(string) $occurrence,
				$email,
				Registration_Service::STATUS_CANCELLED
			)
		);
	}

	/**
	 * Registrations for an event, oldest first; null occurrence = all dates.
	 *
	 * @param int         $event_id   Event ID.
	 * @param string|null $occurrence Occurrence key or null.
	 * @return array<int, object>
	 */
	public static function for_event( $event_id, $occurrence = null ) {
		global $wpdb;
		$table = Installer::table_name();
		if ( null === $occurrence ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY occurrence ASC, created_at ASC, id ASC", $event_id )
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND occurrence = %s ORDER BY created_at ASC, id ASC", $event_id, (string) $occurrence )
		);
	}

	/**
	 * Distinct occurrence keys that have registrations.
	 *
	 * @param int $event_id Event ID.
	 * @return string[]
	 */
	public static function occurrence_keys( $event_id ) {
		global $wpdb;
		$table = Installer::table_name();
		return array_map(
			'strval',
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT occurrence FROM {$table} WHERE event_id = %d ORDER BY occurrence ASC", $event_id ) )
		);
	}

	/**
	 * One registration.
	 *
	 * @param int $id Registration ID.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Installer::table_name();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
	}

	/**
	 * Waitlist queue in arrival order: id => seats.
	 *
	 * @param int    $event_id   Event ID.
	 * @param string $occurrence Occurrence key.
	 * @return array<int, int>
	 */
	public static function waitlist_queue( $event_id, $occurrence ) {
		$queue = array();
		foreach ( self::for_event( $event_id, $occurrence ) as $row ) {
			if ( Registration_Service::STATUS_WAITLIST === $row->status ) {
				$queue[ (int) $row->id ] = (int) $row->seats;
			}
		}
		return $queue;
	}

	/**
	 * Updates a registration status.
	 *
	 * @param int    $id     Registration ID.
	 * @param string $status New status.
	 * @return bool
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		return false !== $wpdb->update(
			Installer::table_name(),
			array( 'status' => $status ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Seats taken per ticket type (confirmed + awaiting payment) for one date.
	 *
	 * @param int    $event_id   Event ID.
	 * @param string $occurrence Occurrence key.
	 * @return array<string, int>
	 */
	public static function seats_by_ticket( $event_id, $occurrence ) {
		global $wpdb;
		$table = Installer::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ticket, COALESCE(SUM(seats),0) AS seats FROM {$table} WHERE event_id = %d AND occurrence = %s AND status IN (%s, %s) GROUP BY ticket",
				$event_id,
				(string) $occurrence,
				Registration_Service::STATUS_CONFIRMED,
				Registration_Service::STATUS_PENDING
			)
		);
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->ticket ] = (int) $row->seats;
		}
		return $out;
	}

	/**
	 * Registration with a ticket code.
	 *
	 * @param string $code Code.
	 * @return object|null
	 */
	public static function find_by_code( $code ) {
		global $wpdb;
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
		if ( '' === $code ) {
			return null;
		}
		$table = Installer::table_name();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE code = %s LIMIT 1", $code ) );
	}
}
