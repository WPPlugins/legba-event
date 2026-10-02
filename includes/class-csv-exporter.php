<?php
/**
 * CSV export of registrations (Excel-friendly, formula-injection safe).
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * CSV exporter.
 */
class Csv_Exporter {

	/**
	 * Neutralises spreadsheet formulas (CSV injection): a cell starting with
	 * = + - @ tab or carriage return is prefixed with an apostrophe.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function sanitize_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Builds the rows (header first).
	 *
	 * @param array      $registrations Registration rows.
	 * @param Event|null $event         Event (adds the date column).
	 * @return array<int, string[]>
	 */
	public static function rows( array $registrations, $event = null ) {
		$rows = array(
			array(
				__( 'First name', 'legba-event' ),
				__( 'Last name', 'legba-event' ),
				__( 'Email', 'legba-event' ),
				__( 'Phone', 'legba-event' ),
				__( 'Date', 'legba-event' ),
				__( 'People', 'legba-event' ),
				__( 'Status', 'legba-event' ),
				__( 'Language', 'legba-event' ),
				__( 'Amount', 'legba-event' ),
				__( 'Payment method', 'legba-event' ),
				__( 'Payment', 'legba-event' ),
				__( 'Payment reference', 'legba-event' ),
				__( 'Registered on', 'legba-event' ),
				__( 'Ticket', 'legba-event' ),
				__( 'Checked in', 'legba-event' ),
				__( 'Comments', 'legba-event' ),
			),
		);
		foreach ( $registrations as $r ) {
			$rows[] = array_map(
				array( __CLASS__, 'sanitize_cell' ),
				array(
					$r->first_name,
					$r->last_name,
					$r->email,
					$r->phone,
					$event ? Admin::occurrence_label( $event, (string) $r->occurrence ) : '',
					(int) $r->seats,
					Admin::status_label( $r->status ),
					strtoupper( $r->lang ),
					isset( $r->amount ) && Payments::to_cents( $r->amount ) > 0 ? str_replace( '.', ',', Payments::decimal( Payments::to_cents( $r->amount ) ) ) . ' ' . $r->currency : '',
					isset( $r->pay_method ) && '' !== $r->pay_method ? Payments::method_label( $r->pay_method ) : '',
					isset( $r->pay_status ) ? Admin::pay_status_label( $r->pay_status ) : '',
					isset( $r->pay_ref ) ? $r->pay_ref : '',
					get_date_from_gmt( $r->created_at, 'Y-m-d H:i' ),
					isset( $r->ticket ) && '' !== $r->ticket ? Admin::ticket_label( $event, $r->ticket ) : '',
					! empty( $r->checked_in ) ? get_date_from_gmt( $r->checked_in, 'Y-m-d H:i' ) : '',
					isset( $r->notes ) ? (string) $r->notes : '',
				)
			);
		}
		return $rows;
	}

	/**
	 * Streams the CSV download and exits.
	 *
	 * @param Event       $event Event.
	 * @param string|null $occ   Occurrence key, or null for every date.
	 */
	public static function download( Event $event, $occ = null ) {
		$filename = sanitize_file_name( get_post_field( 'post_name', $event->id ) . '-registrations-' . gmdate( 'Y-m-d' ) . '.csv' );
		$rows     = Registration_Repository::for_event( $event->id, ( null === $occ || '' === $occ ) && $event->repeats() ? null : (string) $occ );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel shows accents.
		foreach ( self::rows( $rows, $event ) as $row ) {
			fputcsv( $out, $row, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
