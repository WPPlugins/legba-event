<?php
/**
 * Removes plugin data when the plugin is deleted from the admin.
 * Events (posts) are kept; the registrations table and options are removed.
 * Called by uninstall.php (free version) and by Freemius' after_uninstall hook (Pro version).
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Uninstaller.
 */
class Uninstaller {

	/**
	 * Clean-up.
	 */
	public static function run() {
		global $wpdb;
		// %i (identifier placeholder) needs WordPress 6.2, the plugin's minimum version.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cevreg_registrations' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		delete_option( 'cevreg_db_version' );
		delete_option( 'cevreg_settings' );
		delete_option( 'cevreg_my_events_page' );
		delete_option( 'cevreg_flush_rules' );
		wp_clear_scheduled_hook( 'cevreg_hourly' );
	}
}
