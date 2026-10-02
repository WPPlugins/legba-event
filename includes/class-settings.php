<?php
/**
 * Plugin settings: storage, defaults and the tabbed settings screen.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const OPTION = 'cevreg_settings';
	const PAGE   = 'cevreg-settings';

	/**
	 * Cached values.
	 *
	 * @var array|null
	 */
	private static $values = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		/**
		 * Filters default settings (add-ons register their keys here).
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters( 'cevreg_settings_defaults', array_merge( self::core_defaults(), Options::defaults() ) );
	}

	/**
	 * Core default settings.
	 *
	 * @return array
	 */
	private static function core_defaults() {
		return array(
			'primary_color'   => '#1d4ed8',
			'accent_color'    => '#f59e0b',
			'card_style'      => 'stripe',
			'radius'          => 12,
			'lang'            => 'both',
			'default_view'    => 'month',
			'open'            => 'accordion',
			'hide_past'       => 0,
			'maps'            => 0,
			'map_zoom'        => 15,
			'share'           => 1,
			'ics_feed'        => 1,
			'schema'          => 1,
			'notify_admin'    => 1,
			'notify_email'    => '',
			'reminders'       => 1,
			'reminder_days'   => array( 7, 3, 1 ),
			'reminder_msg_fr' => '',
			'reminder_msg_en' => '',
			'submit_public'   => 1,
			'trusted_roles'   => array(),
			'currency'        => 'CAD',
			'pay_hold'        => 30,
			'pay_paypal'      => 0,
			'paypal_mode'     => 'sandbox',
			'paypal_client'   => '',
			'paypal_secret'   => '',
			'pay_stripe'      => 0,
			'stripe_secret'   => '',
			'stripe_webhook'  => '',
			'pay_interac'     => 0,
			'interac_email'   => '',
			'interac_notes'   => '',
			'pay_onsite'      => 0,
			'onsite_notes'    => '',
		);
	}

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
	}

	/**
	 * After saving: asks for a rewrite flush when the event address changed.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 */
	public static function on_update( $old_value, $value ) {
		$before = is_array( $old_value ) && isset( $old_value['event_slug'] ) ? (string) $old_value['event_slug'] : '';
		$after  = is_array( $value ) && isset( $value['event_slug'] ) ? (string) $value['event_slug'] : '';
		if ( $before !== $after ) {
			update_option( 'cevreg_flush_rules', 1, false );
		}
	}

	/**
	 * Flushes rewrite rules once after the event address changed (runs late on init).
	 */
	public static function maybe_flush() {
		if ( get_option( 'cevreg_flush_rules' ) ) {
			delete_option( 'cevreg_flush_rules' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * One setting (or all when $key is null).
	 *
	 * @param string|null $key Key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		if ( null === self::$values ) {
			$stored       = get_option( self::OPTION, array() );
			self::$values = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		if ( null === $key ) {
			return self::$values;
		}
		return isset( self::$values[ $key ] ) ? self::$values[ $key ] : null;
	}

	/**
	 * Resets the cache (after update).
	 */
	public static function flush() {
		self::$values = null;
	}

	/**
	 * Sanitizes submitted settings. Pure apart from WP sanitizers.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();
		$out   = array();

		foreach ( array( 'primary_color', 'accent_color' ) as $key ) {
			$color       = Event::sanitize_color( isset( $input[ $key ] ) ? $input[ $key ] : '' );
			$out[ $key ] = '' === $color ? $d[ $key ] : $color;
		}
		$out['card_style']   = isset( $input['card_style'] ) && in_array( $input['card_style'], array( 'stripe', 'filled', 'minimal' ), true ) ? $input['card_style'] : $d['card_style'];
		$out['radius']       = isset( $input['radius'] ) ? min( 24, max( 0, (int) $input['radius'] ) ) : $d['radius'];
		$out['lang']         = I18n::normalize_mode( isset( $input['lang'] ) ? $input['lang'] : $d['lang'] );
		$out['open']         = isset( $input['open'] ) && in_array( $input['open'], Calendar::open_modes(), true ) ? $input['open'] : 'accordion';
		$out['default_view'] = isset( $input['default_view'] ) && in_array( $input['default_view'], Calendar::views(), true ) ? $input['default_view'] : $d['default_view'];
		$out['map_zoom']     = isset( $input['map_zoom'] ) ? min( 19, max( 3, (int) $input['map_zoom'] ) ) : $d['map_zoom'];
		foreach ( array( 'hide_past', 'maps', 'share', 'ics_feed', 'schema', 'notify_admin' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$email               = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';
		$out['notify_email'] = is_email( $email ) ? $email : '';

		$out['reminders']     = empty( $input['reminders'] ) ? 0 : 1;
		$days                 = isset( $input['reminder_days'] ) && is_array( $input['reminder_days'] ) ? array_map( 'intval', $input['reminder_days'] ) : array();
		$out['reminder_days'] = array_values( array_intersect( Reminders::OFFSETS, $days ) );
		foreach ( array( 'reminder_msg_fr', 'reminder_msg_en' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_textarea_field( (string) $input[ $key ] ), 0, 2000 ) : '';
		}

		$out['submit_public'] = empty( $input['submit_public'] ) ? 0 : 1;
		$roles                = isset( $input['trusted_roles'] ) && is_array( $input['trusted_roles'] ) ? array_map( 'sanitize_key', $input['trusted_roles'] ) : array();
		$out['trusted_roles'] = array_values( array_intersect( $roles, array( 'author', 'contributor', 'subscriber' ) ) );

		$currency        = isset( $input['currency'] ) ? strtoupper( sanitize_text_field( $input['currency'] ) ) : 'CAD';
		$out['currency'] = in_array( $currency, array( 'CAD', 'USD', 'EUR', 'GBP', 'HTG' ), true ) ? $currency : 'CAD';
		$out['pay_hold'] = isset( $input['pay_hold'] ) ? min( 240, max( 15, (int) $input['pay_hold'] ) ) : 30;
		foreach ( array( 'pay_paypal', 'pay_stripe', 'pay_interac', 'pay_onsite' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$out['paypal_mode']   = isset( $input['paypal_mode'] ) && 'live' === $input['paypal_mode'] ? 'live' : 'sandbox';
		$out['paypal_client'] = isset( $input['paypal_client'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $input['paypal_client'] ) : '';
		$email                = isset( $input['interac_email'] ) ? sanitize_email( $input['interac_email'] ) : '';
		$out['interac_email'] = is_email( $email ) ? $email : '';
		$out['interac_notes'] = isset( $input['interac_notes'] ) ? sanitize_textarea_field( $input['interac_notes'] ) : '';
		$out['onsite_notes']  = isset( $input['onsite_notes'] ) ? sanitize_textarea_field( $input['onsite_notes'] ) : '';

		// Secrets: an empty field keeps the stored value; "-" clears it.
		$stored = get_option( self::OPTION, array() );
		foreach ( array( 'paypal_secret', 'stripe_secret', 'stripe_webhook' ) as $key ) {
			$new = isset( $input[ $key ] ) ? trim( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $input[ $key ] ) ) : '';
			if ( isset( $input[ $key ] ) && '-' === trim( (string) $input[ $key ] ) ) {
				$out[ $key ] = '';
			} elseif ( '' === $new ) {
				$out[ $key ] = is_array( $stored ) && isset( $stored[ $key ] ) ? (string) $stored[ $key ] : '';
			} else {
				$out[ $key ] = $new;
			}
		}
		if ( $out['pay_interac'] && '' === $out['interac_email'] ) {
			$out['pay_interac'] = 0;
		}

		$out = Options::sanitize( $out, $input );

		/**
		 * Filters sanitized settings (add-ons sanitize their keys here).
		 *
		 * @param array $out   Sanitized values.
		 * @param array $input Raw input.
		 */
		$out = (array) apply_filters( 'cevreg_settings_sanitize', $out, $input );

		self::flush();
		return $out;
	}

	/**
	 * CSS custom properties for the front end.
	 *
	 * @return string
	 */
	public static function css_variables() {
		$s = self::get();
		return sprintf(
			':root{--cevreg-primary:%1$s;--cevreg-accent:%2$s;--cevreg-radius:%3$dpx;}',
			esc_attr( $s['primary_color'] ),
			esc_attr( $s['accent_color'] ),
			(int) $s['radius']
		) . Options::front_css( $s );
	}

	/**
	 * Adds the submenu.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Event_Post_Type::POST_TYPE,
			__( 'Settings', 'legba-event' ),
			__( 'Settings', 'legba-event' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			'cevreg_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Icon (dashicon) of each settings tab.
	 *
	 * @return array
	 */
	private static function tab_icons() {
		/**
		 * Filters the dashicon of each settings tab.
		 *
		 * @param array $icons Tab key => dashicons class.
		 */
		return (array) apply_filters(
			'cevreg_settings_tab_icons',
			array(
				'general'      => 'dashicons-admin-generic',
				'appearance'   => 'dashicons-art',
				'maps'         => 'dashicons-location-alt',
				'reg'          => 'dashicons-groups',
				'sub'          => 'dashicons-megaphone',
				'pay'          => 'dashicons-money-alt',
				'shortcode'    => 'dashicons-shortcode',
				'pro'          => 'dashicons-star-filled',
				'integrations' => 'dashicons-admin-plugins',
			)
		);
	}

	/**
	 * Opens a settings card.
	 *
	 * @param string $title Title.
	 * @param string $intro Optional intro.
	 */
	public static function box_open( $title, $intro = '' ) {
		echo '<div class="cevreg-box"><h2 class="cevreg-box__h">' . esc_html( $title ) . '</h2>';
		if ( '' !== $intro ) {
			echo '<p class="cevreg-box__intro">' . esc_html( $intro ) . '</p>';
		}
	}

	/**
	 * Settings screen: header, side navigation, cards and a sticky save bar (single form).
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = self::get();
		$name = self::OPTION;
		$tabs = array(
			'general'    => __( 'General', 'legba-event' ),
			'appearance' => __( 'Appearance', 'legba-event' ),
			'maps'       => __( 'Maps', 'legba-event' ),
			'reg'        => __( 'Registrations', 'legba-event' ),
			'sub'        => __( 'Proposals', 'legba-event' ),
			'pay'        => __( 'Payments', 'legba-event' ),
			'shortcode'  => __( 'Shortcode builder', 'legba-event' ),
		);
		/**
		 * Filters settings tabs (key => label). Render content with the cevreg_settings_tab_{key} action.
		 *
		 * @param array $tabs Tabs.
		 */
		$tabs    = (array) apply_filters( 'cevreg_settings_tabs', $tabs );
		$icons   = self::tab_icons();
		$views   = Calendar::view_labels();
		$langs   = array(
			'both' => __( 'Bilingual (French / English)', 'legba-event' ),
			'fr'   => __( 'French only', 'legba-event' ),
			'en'   => __( 'English only', 'legba-event' ),
			'auto' => __( 'Site language', 'legba-event' ),
		);
		$check   = static function ( $key, $label ) use ( $s, $name ) {
			printf(
				'<label class="cevreg-switch-row"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> <span>%4$s</span></label>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( ! empty( $s[ $key ] ), true, false ),
				esc_html( $label )
			);
		};
		$pro     = class_exists( '\CevReg\Pro\Pro' );
		$pro_on  = $pro && \CevReg\Pro\Pro::active();
		$count   = wp_count_posts( Event_Post_Type::POST_TYPE );
		$events  = $count && isset( $count->publish ) ? (int) $count->publish : 0;
		$pending = $count && isset( $count->pending ) ? (int) $count->pending : 0;
		?>
		<div class="wrap cevreg-settings">
			<header class="cevreg-hero">
				<span class="cevreg-hero__logo" aria-hidden="true"><svg viewBox="0 0 48 48" width="44" height="44"><rect x="4" y="8" width="40" height="36" rx="9" fill="currentColor" opacity=".18"/><rect x="4" y="8" width="40" height="12" rx="6" fill="currentColor"/><rect x="13" y="3" width="4" height="10" rx="2" fill="currentColor"/><rect x="31" y="3" width="4" height="10" rx="2" fill="currentColor"/><circle cx="16" cy="29" r="3" fill="currentColor"/><circle cx="24" cy="29" r="3" fill="currentColor" opacity=".6"/><circle cx="32" cy="29" r="3" fill="currentColor" opacity=".6"/><circle cx="16" cy="37" r="3" fill="currentColor" opacity=".6"/><circle cx="24" cy="37" r="3" fill="currentColor"/></svg></span>
				<div class="cevreg-hero__text">
					<h1><?php echo esc_html( $pro ? 'Legba Event Pro' : 'Legba Event' ); ?> <span class="cevreg-hero__ver"><?php echo esc_html( CEVREG_VERSION ); ?></span></h1>
					<p><?php esc_html_e( 'Bilingual event calendar, registrations and payments. Changes apply to every calendar on the site.', 'legba-event' ); ?></p>
				</div>
				<div class="cevreg-hero__stats">
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Event_Post_Type::POST_TYPE ) ); ?>"><strong><?php echo esc_html( number_format_i18n( $events ) ); ?></strong><span><?php esc_html_e( 'published events', 'legba-event' ); ?></span></a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_status=pending&post_type=' . Event_Post_Type::POST_TYPE ) ); ?>"><strong><?php echo esc_html( number_format_i18n( $pending ) ); ?></strong><span><?php esc_html_e( 'proposals to review', 'legba-event' ); ?></span></a>
					<?php if ( $pro ) : ?>
						<span class="cevreg-hero__badge<?php echo $pro_on ? '' : ' is-off'; ?>"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span> <?php echo esc_html( $pro_on ? __( 'Pro active', 'legba-event' ) : __( 'License required', 'legba-event' ) ); ?></span>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>

			<div class="cevreg-layout">
				<nav class="cevreg-nav" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Settings sections', 'legba-event' ); ?>">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a href="#cevreg-tab-<?php echo esc_attr( $key ); ?>" class="cevreg-nav__item<?php echo 'general' === $key ? ' is-active' : ''; ?>" role="tab" aria-selected="<?php echo 'general' === $key ? 'true' : 'false'; ?>" data-cevreg-tab="<?php echo esc_attr( $key ); ?>"><span class="dashicons <?php echo esc_attr( isset( $icons[ $key ] ) ? $icons[ $key ] : 'dashicons-admin-settings' ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $label ); ?></span></a>
					<?php endforeach; ?>
				</nav>

				<form method="post" action="options.php" class="cevreg-main">
					<?php settings_fields( 'cevreg_settings_group' ); ?>

					<section id="cevreg-tab-general" class="cevreg-tab" role="tabpanel">
						<?php self::box_open( __( 'Language and display', 'legba-event' ) ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="cevreg-lang"><?php esc_html_e( 'Default calendar language', 'legba-event' ); ?></label></th>
								<td><select id="cevreg-lang" name="<?php echo esc_attr( $name ); ?>[lang]">
									<?php foreach ( $langs as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['lang'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select></td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-view"><?php esc_html_e( 'Default view', 'legba-event' ); ?></label></th>
								<td><select id="cevreg-view" name="<?php echo esc_attr( $name ); ?>[default_view]">
									<?php foreach ( $views as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['default_view'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select></td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-open"><?php esc_html_e( 'Open event details', 'legba-event' ); ?></label></th>
								<td><select id="cevreg-open" name="<?php echo esc_attr( $name ); ?>[open]">
									<?php foreach ( Calendar::open_labels() as $open_mode => $open_label ) : ?>
										<option value="<?php echo esc_attr( $open_mode ); ?>" <?php selected( $s['open'], $open_mode ); ?>><?php echo esc_html( $open_label ); ?></option>
									<?php endforeach; ?>
								</select></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Display', 'legba-event' ); ?></th>
								<td>
									<?php $check( 'hide_past', __( 'Hide past events in monthly views', 'legba-event' ) ); ?>
									<?php $check( 'share', __( 'Show share links', 'legba-event' ) ); ?>
									<?php $check( 'schema', __( 'Add structured data for search engines (JSON-LD)', 'legba-event' ) ); ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Calendar feed', 'legba-event' ); ?></th>
								<td>
									<?php $check( 'ics_feed', __( 'Publish an iCalendar feed of upcoming events', 'legba-event' ) ); ?>
									<p class="description"><code><?php echo esc_html( Ics::feed_url() ); ?></code></p>
								</td>
							</tr>
						</table></div>
						<?php Options::render( 'general', $s, $name ); ?>
					</section>

					<section id="cevreg-tab-appearance" class="cevreg-tab" role="tabpanel" hidden>
						<div class="cevreg-appearance">
						<div>
						<?php self::box_open( __( 'Colors and style', 'legba-event' ) ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="cevreg-primary"><?php esc_html_e( 'Main color', 'legba-event' ); ?></label></th>
								<td><input type="text" id="cevreg-primary" class="cevreg-color" name="<?php echo esc_attr( $name ); ?>[primary_color]" value="<?php echo esc_attr( $s['primary_color'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-accent"><?php esc_html_e( 'Accent color (featured events)', 'legba-event' ); ?></label></th>
								<td><input type="text" id="cevreg-accent" class="cevreg-color" name="<?php echo esc_attr( $name ); ?>[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-style"><?php esc_html_e( 'Event card style', 'legba-event' ); ?></label></th>
								<td><select id="cevreg-style" name="<?php echo esc_attr( $name ); ?>[card_style]">
									<option value="stripe" <?php selected( $s['card_style'], 'stripe' ); ?>><?php esc_html_e( 'Color stripe', 'legba-event' ); ?></option>
									<option value="filled" <?php selected( $s['card_style'], 'filled' ); ?>><?php esc_html_e( 'Colored date box', 'legba-event' ); ?></option>
									<option value="minimal" <?php selected( $s['card_style'], 'minimal' ); ?>><?php esc_html_e( 'Minimal', 'legba-event' ); ?></option>
								</select></td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-radius"><?php esc_html_e( 'Corner rounding (px)', 'legba-event' ); ?></label></th>
								<td><input type="range" min="0" max="24" id="cevreg-radius" name="<?php echo esc_attr( $name ); ?>[radius]" value="<?php echo esc_attr( $s['radius'] ); ?>" data-cevreg-range> <output for="cevreg-radius"><?php echo esc_html( $s['radius'] ); ?></output> px</td>
							</tr>
						</table></div>
						<?php Options::render( 'appearance', $s, $name ); ?>
						</div>
						<aside class="cevreg-preview" aria-label="<?php esc_attr_e( 'Preview', 'legba-event' ); ?>">
							<p class="cevreg-preview__label"><?php esc_html_e( 'Live preview', 'legba-event' ); ?></p>
							<div class="cevreg-preview__card" data-cevreg-preview>
								<span class="cevreg-preview__date"><small><?php esc_html_e( 'Sat', 'legba-event' ); ?></small><b>18</b><small><?php esc_html_e( 'Oct', 'legba-event' ); ?></small></span>
								<span class="cevreg-preview__main"><span class="cevreg-preview__badge">★ <?php esc_html_e( 'Featured', 'legba-event' ); ?></span><strong><?php esc_html_e( 'Community festival', 'legba-event' ); ?></strong><small>18 h – 22 h · <?php esc_html_e( 'Community centre', 'legba-event' ); ?></small></span>
							</div>
							<p class="cevreg-preview__btns"><span class="cevreg-preview__btn is-primary"><?php esc_html_e( 'Register', 'legba-event' ); ?></span> <span class="cevreg-preview__btn"><?php esc_html_e( 'Event page', 'legba-event' ); ?></span></p>
							<p class="description"><?php esc_html_e( 'Approximate preview. Save to see the result on your pages.', 'legba-event' ); ?></p>
						</aside>
						</div>
					</section>

					<section id="cevreg-tab-maps" class="cevreg-tab" role="tabpanel" hidden>
						<?php self::box_open( __( 'Maps', 'legba-event' ) ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Maps', 'legba-event' ); ?></th>
								<td>
									<?php $check( 'maps', __( 'Show a map for locations with coordinates', 'legba-event' ) ); ?>
									<p class="description"><?php esc_html_e( 'Off by default. When on, the visitor’s browser loads map images from the map provider chosen below (OpenStreetMap by default), which receives the visitor’s IP address. Free, no API key.', 'legba-event' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-zoom"><?php esc_html_e( 'Zoom level', 'legba-event' ); ?></label></th>
								<td><input type="range" min="3" max="19" id="cevreg-zoom" name="<?php echo esc_attr( $name ); ?>[map_zoom]" value="<?php echo esc_attr( $s['map_zoom'] ); ?>" data-cevreg-range> <output for="cevreg-zoom"><?php echo esc_html( $s['map_zoom'] ); ?></output></td>
							</tr>
						</table></div>
						<?php Options::render( 'maps', $s, $name ); ?>
					</section>

					<section id="cevreg-tab-reg" class="cevreg-tab" role="tabpanel" hidden>
						<?php self::box_open( __( 'Notifications and reminders', 'legba-event' ) ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Notifications', 'legba-event' ); ?></th>
								<td><?php $check( 'notify_admin', __( 'Email a notification for each new registration', 'legba-event' ) ); ?></td>
							</tr>
							<tr>
								<th scope="row"><label for="cevreg-notify"><?php esc_html_e( 'Notification address', 'legba-event' ); ?></label></th>
								<td>
									<input type="email" id="cevreg-notify" class="regular-text" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
									<p class="description"><?php esc_html_e( 'Leave empty to use the site administrator address.', 'legba-event' ); ?></p>
								</td>
							</tr>
							<?php self::render_reminder_rows( $s, $name, $check ); ?>
						</table></div>
						<?php Options::render( 'reg', $s, $name ); ?>
					</section>

					<section id="cevreg-tab-sub" class="cevreg-tab" role="tabpanel" hidden>
						<?php self::render_submissions_tab( $s, $name, $check ); ?>
						<?php Options::render( 'sub', $s, $name ); ?>
					</section>

					<section id="cevreg-tab-pay" class="cevreg-tab" role="tabpanel" hidden>
						<?php self::render_payments_tab( $s, $name, $check ); ?>
					</section>

					<?php foreach ( array_diff( array_keys( $tabs ), array( 'general', 'appearance', 'maps', 'reg', 'sub', 'pay', 'shortcode' ) ) as $extra_tab ) : ?>
						<section id="cevreg-tab-<?php echo esc_attr( $extra_tab ); ?>" class="cevreg-tab" role="tabpanel" hidden>
							<?php
							/**
							 * Renders an add-on settings tab.
							 *
							 * @param array    $s     Settings.
							 * @param string   $name  Option name.
							 * @param callable $check Checkbox printer.
							 */
							do_action( 'cevreg_settings_tab_' . $extra_tab, $s, $name, $check );
							?>
						</section>
					<?php endforeach; ?>

					<section id="cevreg-tab-shortcode" class="cevreg-tab" role="tabpanel" hidden>
						<?php self::box_open( __( 'Shortcode builder', 'legba-event' ) ); ?>
						<?php self::render_builder(); ?>
						</div>
					</section>

					<div class="cevreg-savebar">
						<span class="cevreg-savebar__hint" data-cevreg-dirty hidden><span class="dashicons dashicons-warning" aria-hidden="true"></span> <?php esc_html_e( 'Unsaved changes', 'legba-event' ); ?></span>
						<?php submit_button( __( 'Save changes', 'legba-event' ), 'primary large', 'submit', false ); ?>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * "Proposals" tab.
	 *
	 * @param array    $s     Settings.
	 * @param string   $name  Option name.
	 * @param callable $check Checkbox printer.
	 */
	private static function render_submissions_tab( array $s, $name, callable $check ) {
		$roles = array(
			'author'      => __( 'Authors', 'legba-event' ),
			'contributor' => __( 'Contributors', 'legba-event' ),
			'subscriber'  => __( 'Subscribers (all members)', 'legba-event' ),
		);
		self::box_open( __( 'Who can propose events', 'legba-event' ) );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Who can propose events', 'legba-event' ); ?></th>
				<td><?php $check( 'submit_public', __( 'Anyone, without an account (otherwise members must log in)', 'legba-event' ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Published without review', 'legba-event' ); ?></th>
				<td>
					<?php foreach ( $roles as $role => $label ) : ?>
						<label class="cevreg-switch-row"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[trusted_roles][]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) $s['trusted_roles'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Editors and administrators are always trusted. You can also mark a single person as "Trusted partner" on their user profile.', 'legba-event' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Pages', 'legba-event' ); ?></th>
				<td>
					<p><?php esc_html_e( 'Proposal form:', 'legba-event' ); ?> <code>[cevreg_submit_form]</code></p>
					<p><?php esc_html_e( '"My events" page for members:', 'legba-event' ); ?> <code>[cevreg_my_events]</code></p>
				</td>
			</tr>
		</table></div>
		<?php
	}

	/**
	 * "Payments" tab.
	 *
	 * @param array    $s     Settings.
	 * @param string   $name  Option name.
	 * @param callable $check Checkbox printer.
	 */
	private static function render_payments_tab( array $s, $name, callable $check ) {
		$secret = static function ( $key, $label, $placeholder ) use ( $s, $name ) {
			$has = '' !== (string) $s[ $key ];
			printf(
				'<tr><th scope="row"><label for="cevreg-%1$s">%2$s</label></th><td><input type="password" autocomplete="new-password" class="regular-text" id="cevreg-%1$s" name="%3$s[%1$s]" value="" placeholder="%4$s"><p class="description">%5$s</p></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $name ),
				esc_attr( $has ? '•••• ' . substr( (string) $s[ $key ], -4 ) : $placeholder ),
				esc_html( $has ? __( 'Saved. Leave empty to keep it, type - to remove it.', 'legba-event' ) : __( 'Not set.', 'legba-event' ) )
			);
		};
		?>
		<?php self::box_open( __( 'Currency and seat holding', 'legba-event' ), __( 'Administrators set a price per person on each event (Event details → Registrations). Seats are held while people pay.', 'legba-event' ) ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cevreg-currency"><?php esc_html_e( 'Currency', 'legba-event' ); ?></label></th>
				<td><select id="cevreg-currency" name="<?php echo esc_attr( $name ); ?>[currency]">
					<?php foreach ( array( 'CAD', 'USD', 'EUR', 'GBP', 'HTG' ) as $code ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'], $code ); ?>><?php echo esc_html( $code ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><label for="cevreg-hold"><?php esc_html_e( 'Hold seats during online payment (minutes)', 'legba-event' ); ?></label></th>
				<td><input type="number" min="15" max="240" class="small-text" id="cevreg-hold" name="<?php echo esc_attr( $name ); ?>[pay_hold]" value="<?php echo esc_attr( $s['pay_hold'] ); ?>"></td>
			</tr>
		</table></div>

		<?php self::box_open( 'PayPal' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Enable', 'legba-event' ); ?></th><td><?php $check( 'pay_paypal', __( 'Accept PayPal (PayPal account or card through PayPal)', 'legba-event' ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Mode', 'legba-event' ); ?></th><td>
				<label class="cevreg-radio"><input type="radio" name="<?php echo esc_attr( $name ); ?>[paypal_mode]" value="sandbox" <?php checked( $s['paypal_mode'], 'sandbox' ); ?>> <?php esc_html_e( 'Test (sandbox)', 'legba-event' ); ?></label>
				<label class="cevreg-radio"><input type="radio" name="<?php echo esc_attr( $name ); ?>[paypal_mode]" value="live" <?php checked( $s['paypal_mode'], 'live' ); ?>> <?php esc_html_e( 'Live', 'legba-event' ); ?></label></td></tr>
			<tr><th scope="row"><label for="cevreg-ppc"><?php esc_html_e( 'Client ID', 'legba-event' ); ?></label></th><td><input type="text" class="regular-text" id="cevreg-ppc" name="<?php echo esc_attr( $name ); ?>[paypal_client]" value="<?php echo esc_attr( $s['paypal_client'] ); ?>" autocomplete="off"></td></tr>
			<?php $secret( 'paypal_secret', __( 'Secret', 'legba-event' ), '' ); ?>
		</table>
		<p class="description"><?php esc_html_e( 'Get these keys at developer.paypal.com → Apps & Credentials (create an app for your business account).', 'legba-event' ); ?></p></div>

		<?php self::box_open( 'Stripe' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Enable', 'legba-event' ); ?></th><td><?php $check( 'pay_stripe', __( 'Accept credit cards, Apple Pay and Google Pay with Stripe', 'legba-event' ) ); ?></td></tr>
			<?php $secret( 'stripe_secret', __( 'Secret key', 'legba-event' ), 'sk_test_…' ); ?>
			<?php $secret( 'stripe_webhook', __( 'Webhook signing secret', 'legba-event' ), 'whsec_…' ); ?>
			<tr><th scope="row"><?php esc_html_e( 'Webhook URL', 'legba-event' ); ?></th><td><code><?php echo esc_html( Gateway_Stripe::webhook_url() ); ?></code>
				<p class="description"><?php esc_html_e( 'In Stripe → Developers → Webhooks, add this URL with the events checkout.session.completed and checkout.session.async_payment_succeeded, then paste the signing secret above. A test key (sk_test_…) runs in test mode.', 'legba-event' ); ?></p></td></tr>
		</table></div>

		<?php self::box_open( __( 'Interac e-Transfer', 'legba-event' ) ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Enable', 'legba-event' ); ?></th><td><?php $check( 'pay_interac', __( 'Accept Interac e-Transfers (you confirm each payment by hand)', 'legba-event' ) ); ?></td></tr>
			<tr><th scope="row"><label for="cevreg-ie"><?php esc_html_e( 'Email that receives transfers', 'legba-event' ); ?></label></th><td><input type="email" class="regular-text" id="cevreg-ie" name="<?php echo esc_attr( $name ); ?>[interac_email]" value="<?php echo esc_attr( $s['interac_email'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="cevreg-in"><?php esc_html_e( 'Extra instructions', 'legba-event' ); ?></label></th><td><textarea class="large-text" rows="2" id="cevreg-in" name="<?php echo esc_attr( $name ); ?>[interac_notes]"><?php echo esc_textarea( $s['interac_notes'] ); ?></textarea></td></tr>
		</table></div>

		<?php self::box_open( __( 'Pay on site', 'legba-event' ) ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Enable', 'legba-event' ); ?></th><td><?php $check( 'pay_onsite', __( 'Allow paying at the door (cash, debit…)', 'legba-event' ) ); ?></td></tr>
			<tr><th scope="row"><label for="cevreg-on"><?php esc_html_e( 'Extra instructions', 'legba-event' ); ?></label></th><td><textarea class="large-text" rows="2" id="cevreg-on" name="<?php echo esc_attr( $name ); ?>[onsite_notes]"><?php echo esc_textarea( $s['onsite_notes'] ); ?></textarea></td></tr>
		</table></div>
		<?php
	}

	/**
	 * Reminder settings (Registrations tab).
	 *
	 * @param array    $s     Settings.
	 * @param string   $name  Option name.
	 * @param callable $check Checkbox printer.
	 */
	private static function render_reminder_rows( array $s, $name, callable $check ) {
		$defaults = array(
			'reminder_msg_fr' => array( __( 'Reminder message (French)', 'legba-event' ), I18n::with_language( 'fr', array( Reminders::class, 'default_message' ) ) ),
			'reminder_msg_en' => array( __( 'Reminder message (English)', 'legba-event' ), I18n::with_language( 'en', array( Reminders::class, 'default_message' ) ) ),
		);
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Reminders', 'legba-event' ); ?></th>
			<td>
				<?php $check( 'reminders', __( 'Email automatic reminders to confirmed registrants', 'legba-event' ) ); ?>
				<fieldset style="margin-top:.5em">
					<legend class="screen-reader-text"><?php esc_html_e( 'When', 'legba-event' ); ?></legend>
					<?php foreach ( Reminders::OFFSETS as $days ) : ?>
						<label style="margin-right:1.2em"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[reminder_days][]" value="<?php echo esc_attr( $days ); ?>" <?php checked( in_array( $days, array_map( 'intval', (array) $s['reminder_days'] ), true ) ); ?>>
							<?php
							/* translators: %d: number of days. */
							echo esc_html( sprintf( _n( '%d day before', '%d days before', $days, 'legba-event' ), $days ) );
							?>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Sent in each person’s language with the event details (date, place, online link, calendar file). People who register after a reminder’s moment do not get that one. Each event can turn reminders off and add a note.', 'legba-event' ); ?></p>
			</td>
		</tr>
		<?php foreach ( $defaults as $key => $conf ) : ?>
		<tr>
			<th scope="row"><label for="cevreg-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $conf[0] ); ?></label></th>
			<td>
				<textarea id="cevreg-<?php echo esc_attr( $key ); ?>" class="large-text" rows="3" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $key ); ?>]" placeholder="<?php echo esc_attr( $conf[1] ); ?>"><?php echo esc_textarea( $s[ $key ] ); ?></textarea>
				<?php if ( 'reminder_msg_en' === $key ) : ?>
					<p class="description"><?php esc_html_e( 'Leave empty to use the message shown in grey. Tags: {first_name} {event} {days} {date} {time} {location}', 'legba-event' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
			<?php
		endforeach;
	}

	/**
	 * Shortcode builder (assembled in admin.js).
	 */
	private static function render_builder() {
		$terms   = static function ( $taxonomy ) {
			$list = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);
			return is_array( $list ) ? $list : array();
		};
		$selects = array(
			'type'      => array( __( 'Event type', 'legba-event' ), $terms( Taxonomies::TYPE ) ),
			'location'  => array( __( 'Location', 'legba-event' ), $terms( Taxonomies::LOCATION ) ),
			'organizer' => array( __( 'Organizer', 'legba-event' ), $terms( Taxonomies::ORGANIZER ) ),
		);
		?>
		<p><?php esc_html_e( 'Choose options, then copy the shortcode into any page. The "Event calendar" block in the editor offers the same options.', 'legba-event' ); ?></p>
		<table class="form-table cevreg-builder" role="presentation">
			<tr>
				<th scope="row"><label for="cevreg-b-view"><?php esc_html_e( 'View', 'legba-event' ); ?></label></th>
				<td><select id="cevreg-b-view" data-attr="view">
					<?php foreach ( Calendar::view_labels() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><label for="cevreg-b-lang"><?php esc_html_e( 'Language', 'legba-event' ); ?></label></th>
				<td><select id="cevreg-b-lang" data-attr="lang">
					<option value=""><?php esc_html_e( 'Default', 'legba-event' ); ?></option>
					<option value="both"><?php esc_html_e( 'Bilingual (French / English)', 'legba-event' ); ?></option>
					<option value="fr"><?php esc_html_e( 'French only', 'legba-event' ); ?></option>
					<option value="en"><?php esc_html_e( 'English only', 'legba-event' ); ?></option>
				</select></td>
			</tr>
			<?php foreach ( $selects as $attr => $conf ) : ?>
			<tr>
				<th scope="row"><label for="cevreg-b-<?php echo esc_attr( $attr ); ?>"><?php echo esc_html( $conf[0] ); ?></label></th>
				<td><select id="cevreg-b-<?php echo esc_attr( $attr ); ?>" data-attr="<?php echo esc_attr( $attr ); ?>">
					<option value=""><?php esc_html_e( 'All', 'legba-event' ); ?></option>
					<?php foreach ( $conf[1] as $term ) : ?>
						<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><label for="cevreg-b-limit"><?php esc_html_e( 'Number of events (list views)', 'legba-event' ); ?></label></th>
				<td><input type="number" min="1" max="100" id="cevreg-b-limit" data-attr="limit" class="small-text" placeholder="10"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Options', 'legba-event' ); ?></th>
				<td>
					<label><input type="checkbox" data-attr="filters" value="yes" checked> <?php esc_html_e( 'Filter bar', 'legba-event' ); ?></label><br>
					<label><input type="checkbox" data-attr="search" value="yes" checked> <?php esc_html_e( 'Search box', 'legba-event' ); ?></label><br>
					<label><input type="checkbox" data-attr="switcher" value="yes" checked> <?php esc_html_e( 'View switcher', 'legba-event' ); ?></label><br>
					<label><input type="checkbox" data-attr="grid" value="yes" checked> <?php esc_html_e( 'Month grid (month view)', 'legba-event' ); ?></label><br>
					<label><input type="checkbox" data-attr="featured" value="only"> <?php esc_html_e( 'Featured events only', 'legba-event' ); ?></label>
				</td>
			</tr>
		</table>
		<p><input type="text" id="cevreg-b-output" class="large-text code" readonly value="[cevreg_calendar]">
		<button type="button" class="button" id="cevreg-b-copy"><?php esc_html_e( 'Copy', 'legba-event' ); ?></button></p>
		<?php
	}
}
