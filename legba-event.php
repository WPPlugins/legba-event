<?php
/**
 * Plugin Name:       Legba Event
 * Description:       Bilingual (French/English) event calendar with month, tiles, schedule and list views, repeating events, locations with OpenStreetMap, organizers, filters, add-to-calendar and registrations with waitlist.
 * Version:           0.7.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Legba Father
 * Author URI:        https://getlegba.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       legba-event
 * Domain Path:       /languages
 *
 * @package CommunityEventRegistration
 */

defined( 'ABSPATH' ) || exit;

// Another copy (free or Pro) is already loaded: stop here instead of declaring everything twice.
if ( defined( 'CEVREG_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Legba Event is installed twice (free and Pro). Deactivate one of the two copies.', 'legba-event' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'CEVREG_VERSION', '0.7.1' );
define( 'CEVREG_FILE', __FILE__ );
define( 'CEVREG_DIR', plugin_dir_path( __FILE__ ) );
define( 'CEVREG_URL', plugin_dir_url( __FILE__ ) );

require_once CEVREG_DIR . 'includes/class-i18n.php';
require_once CEVREG_DIR . 'includes/class-recurrence.php';
require_once CEVREG_DIR . 'includes/class-event.php';
require_once CEVREG_DIR . 'includes/class-occurrence.php';
require_once CEVREG_DIR . 'includes/class-settings.php';
require_once CEVREG_DIR . 'includes/class-options.php';
require_once CEVREG_DIR . 'includes/class-installer.php';
require_once CEVREG_DIR . 'includes/class-taxonomies.php';
require_once CEVREG_DIR . 'includes/class-event-query.php';
require_once CEVREG_DIR . 'includes/class-event-post-type.php';
require_once CEVREG_DIR . 'includes/class-ics.php';
require_once CEVREG_DIR . 'includes/class-calendar.php';
require_once CEVREG_DIR . 'includes/class-registration-service.php';
require_once CEVREG_DIR . 'includes/class-registration-repository.php';
require_once CEVREG_DIR . 'includes/class-mailer.php';
require_once CEVREG_DIR . 'includes/class-form.php';
require_once CEVREG_DIR . 'includes/class-csv-exporter.php';
require_once CEVREG_DIR . 'includes/class-admin.php';
require_once CEVREG_DIR . 'includes/class-single-event.php';
require_once CEVREG_DIR . 'includes/class-submission.php';
require_once CEVREG_DIR . 'includes/class-my-events.php';
require_once CEVREG_DIR . 'includes/class-payments.php';
require_once CEVREG_DIR . 'includes/class-reminders.php';
require_once CEVREG_DIR . 'includes/class-self-cancel.php';
require_once CEVREG_DIR . 'includes/class-gateway-paypal.php';
require_once CEVREG_DIR . 'includes/class-gateway-stripe.php';
require_once CEVREG_DIR . 'includes/class-rest.php';
require_once CEVREG_DIR . 'includes/class-assets.php';
require_once CEVREG_DIR . 'includes/class-widget.php';
require_once CEVREG_DIR . 'includes/class-shortcodes.php';
require_once CEVREG_DIR . 'includes/class-plugin.php';

// Pro features ship only in the Pro package (the free build excludes the pro/ folder).
if ( file_exists( CEVREG_DIR . 'pro/pro.php' ) ) {
	require_once CEVREG_DIR . 'pro/pro.php';
}

register_activation_hook( __FILE__, array( 'CevReg\Installer', 'activate' ) );
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'cevreg_hourly' );
		flush_rewrite_rules();
	}
);

add_action( 'plugins_loaded', array( 'CevReg\Plugin', 'init' ) );
