<?php
/**
 * Database table creation and schema migrations (dbDelta).
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
class Installer {

	const DB_VERSION = '6';
	const OPTION     = 'cevreg_db_version';

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::install_table();
		Event_Post_Type::register();
		Taxonomies::register();
		flush_rewrite_rules();
	}

	/**
	 * Runs migrations when the stored version is behind.
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::OPTION );
		if ( self::DB_VERSION === $stored ) {
			return;
		}
		self::install_table();
		if ( version_compare( $stored ? $stored : '0', '2', '<' ) ) {
			// 0.1 → 0.2: index every event for range queries.
			add_action( 'init', array( __CLASS__, 'reindex_all' ), 20 );
		}
	}

	/**
	 * Rebuilds the date index of every event.
	 */
	public static function reindex_all() {
		$ids = get_posts(
			array(
				'post_type'      => Event_Post_Type::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			Event_Query::reindex( $id );
		}
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'cevreg_registrations';
	}

	/**
	 * Creates or updates the registrations table.
	 */
	public static function install_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		// dbDelta formatting rules: two spaces after PRIMARY KEY, one field per line.
		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  occurrence varchar(16) NOT NULL DEFAULT '',
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  seats smallint(5) unsigned NOT NULL DEFAULT 1,
  status varchar(20) NOT NULL DEFAULT 'confirmed',
  lang varchar(5) NOT NULL DEFAULT 'fr',
  amount decimal(10,2) NOT NULL DEFAULT 0,
  currency varchar(3) NOT NULL DEFAULT '',
  pay_method varchar(20) NOT NULL DEFAULT '',
  pay_status varchar(20) NOT NULL DEFAULT '',
  pay_ref varchar(100) NOT NULL DEFAULT '',
  reminders varchar(20) NOT NULL DEFAULT '',
  ticket varchar(40) NOT NULL DEFAULT '',
  code varchar(20) NOT NULL DEFAULT '',
  checked_in datetime DEFAULT NULL,
  notes text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_occurrence_status (event_id,occurrence,status),
  KEY email (email),
  KEY code (code)
) {$charset};";

		dbDelta( $sql );
		update_option( self::OPTION, self::DB_VERSION, false );
	}
}
