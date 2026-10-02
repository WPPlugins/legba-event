<?php
/**
 * Bootstrap: wires every component to WordPress hooks.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
class Plugin {

	/**
	 * Registers all hooks. Runs on plugins_loaded.
	 */
	public static function init() {

		Installer::maybe_upgrade();
		add_action( 'init', array( __CLASS__, 'on_init' ), 1 );
		add_action( 'init', array( Settings::class, 'maybe_flush' ), 99 );

		Event_Post_Type::hooks();
		Taxonomies::hooks();
		Assets::hooks();
		Shortcodes::hooks();
		Single_Event::hooks();
		Form::hooks();
		Submission::hooks();
		My_Events::hooks();
		Payments::hooks();
		Reminders::hooks();
		Self_Cancel::hooks();
		Rest::hooks();
		Ics::hooks();

		if ( is_admin() ) {
			Admin::hooks();
			Settings::hooks();
		}
	}

	/**
	 * Early init: settings that shape every rendering.
	 */
	public static function on_init() {
		I18n::load_bundled();
		I18n::set_clock( (string) Settings::get( 'time_format' ) );
	}
}
