<?php
/**
 * Event post type: registration, edit screen fields, list columns, duplication.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Event post type.
 */
class Event_Post_Type {

	const POST_TYPE = 'cevreg_event';
	const NONCE     = 'cevreg_event_meta';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_cevreg_duplicate', array( __CLASS__, 'duplicate' ) );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'classic_editor' ), 10, 2 );
	}

	/**
	 * Events use the classic edit screen so date, repeat and registration fields are in plain view.
	 *
	 * @param bool   $use_block Use the block editor.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function classic_editor( $use_block, $post_type ) {
		/**
		 * Filters whether events are edited with the block editor.
		 *
		 * @param bool $block_editor Default false.
		 */
		return self::POST_TYPE === $post_type ? (bool) apply_filters( 'cevreg_use_block_editor', false ) : $use_block;
	}

	/**
	 * Registers the post type.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Events', 'legba-event' ),
					'singular_name' => __( 'Event', 'legba-event' ),
					'add_new_item'  => __( 'Add new event', 'legba-event' ),
					'edit_item'     => __( 'Edit event', 'legba-event' ),
					'all_items'     => __( 'All events', 'legba-event' ),
				),
				'public'       => true,
				'has_archive'  => true,
				'menu_icon'    => 'dashicons-calendar-alt',
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
				'rewrite'      => array( 'slug' => '' !== (string) Settings::get( 'event_slug' ) ? (string) Settings::get( 'event_slug' ) : _x( 'events', 'URL slug', 'legba-event' ) ),
			)
		);
	}

	/**
	 * Legacy accessor kept for the registration code: settings of an event.
	 *
	 * @param int $post_id Event ID.
	 * @return array{capacity: int, waitlist: bool, max_seats: int, lang: string, enabled: bool}
	 */
	public static function settings( $post_id ) {
		$event = Event::get( $post_id );
		return $event ? $event->registration : array(
			'enabled'   => false,
			'capacity'  => 0,
			'waitlist'  => false,
			'max_seats' => 1,
			'lang'      => 'both',
		);
	}

	/**
	 * Adds the meta box.
	 */
	public static function add_meta_box() {
		add_meta_box( 'cevreg_event_settings', __( 'Event details', 'legba-event' ), array( __CLASS__, 'render_meta_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Meta box markup.
	 *
	 * @param \WP_Post $post Event.
	 */
	public static function render_meta_box( $post ) {
		$e    = Event::get( $post->ID );
		$meta = static function ( $key, $fallback = '' ) use ( $post ) {
			$value = get_post_meta( $post->ID, '_cevreg_' . $key, true );
			return '' === $value ? $fallback : $value;
		};
		$rule = $e ? $e->rule : Recurrence::normalize( array() );
		$reg  = $e ? $e->registration : Event::from_meta( 0, '', array(), wp_timezone() )->registration;
		if ( 'auto-draft' === $post->post_status ) {
			$reg['capacity'] = max( 0, (int) Settings::get( 'default_capacity' ) );
		}
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );

		$statuses = array(
			'scheduled'   => __( 'Scheduled', 'legba-event' ),
			'cancelled'   => __( 'Cancelled', 'legba-event' ),
			'postponed'   => __( 'Postponed', 'legba-event' ),
			'rescheduled' => __( 'Rescheduled', 'legba-event' ),
			'online'      => __( 'Moved online', 'legba-event' ),
		);
		$freqs    = array(
			'none'    => __( 'Does not repeat', 'legba-event' ),
			'daily'   => __( 'Daily', 'legba-event' ),
			'weekly'  => __( 'Weekly', 'legba-event' ),
			'monthly' => __( 'Monthly', 'legba-event' ),
			'yearly'  => __( 'Yearly', 'legba-event' ),
		);
		$weekdays = array(
			1 => __( 'Mon', 'legba-event' ),
			2 => __( 'Tue', 'legba-event' ),
			3 => __( 'Wed', 'legba-event' ),
			4 => __( 'Thu', 'legba-event' ),
			5 => __( 'Fri', 'legba-event' ),
			6 => __( 'Sat', 'legba-event' ),
			7 => __( 'Sun', 'legba-event' ),
		);
		$langs    = array(
			'both' => __( 'Bilingual (French / English)', 'legba-event' ),
			'fr'   => __( 'French only', 'legba-event' ),
			'en'   => __( 'English only', 'legba-event' ),
			'auto' => __( 'Site language', 'legba-event' ),
		);
		?>
		<div class="cevreg-mb">
			<fieldset class="cevreg-mb__section">
				<legend><?php esc_html_e( 'Date and time', 'legba-event' ); ?></legend>
				<div class="cevreg-mb__row">
					<label><?php esc_html_e( 'Start', 'legba-event' ); ?><br>
						<input type="datetime-local" name="cevreg[start]" value="<?php echo esc_attr( $meta( 'start' ) ); ?>" required></label>
					<label><?php esc_html_e( 'End', 'legba-event' ); ?><br>
						<input type="datetime-local" name="cevreg[end]" value="<?php echo esc_attr( $meta( 'end' ) ); ?>"></label>
				</div>
				<label><input type="checkbox" name="cevreg[all_day]" value="1" <?php checked( '1', $meta( 'all_day' ) ); ?> data-cevreg-allday> <?php esc_html_e( 'All-day event', 'legba-event' ); ?></label>
				<label><input type="checkbox" name="cevreg[hide_end]" value="1" <?php checked( '1', $meta( 'hide_end' ) ); ?>> <?php esc_html_e( 'Hide end time', 'legba-event' ); ?></label>
			</fieldset>

			<fieldset class="cevreg-mb__section" data-cevreg-repeat>
				<legend><?php esc_html_e( 'Repeat', 'legba-event' ); ?></legend>
				<div class="cevreg-mb__row">
					<label><?php esc_html_e( 'Frequency', 'legba-event' ); ?><br>
						<select name="cevreg[repeat][freq]" data-cevreg-freq>
							<?php foreach ( $freqs as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rule['freq'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></label>
					<label data-cevreg-show="daily weekly monthly yearly"><?php esc_html_e( 'Every', 'legba-event' ); ?><br>
						<input type="number" min="1" max="99" class="small-text" name="cevreg[repeat][interval]" value="<?php echo esc_attr( $rule['interval'] ); ?>"></label>
				</div>
				<p data-cevreg-show="weekly"><?php esc_html_e( 'On', 'legba-event' ); ?>:
					<?php foreach ( $weekdays as $num => $label ) : ?>
						<label class="cevreg-mb__day"><input type="checkbox" name="cevreg[repeat][byday][]" value="<?php echo esc_attr( $num ); ?>" <?php checked( in_array( $num, $rule['byday'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
					<span class="description"><?php esc_html_e( 'None checked = same weekday as the start date.', 'legba-event' ); ?></span>
				</p>
				<p data-cevreg-show="monthly">
					<label><input type="radio" name="cevreg[repeat][monthly]" value="day" <?php checked( 'day', $rule['monthly'] ); ?>> <?php esc_html_e( 'Same day of the month (e.g. the 15th)', 'legba-event' ); ?></label><br>
					<label><input type="radio" name="cevreg[repeat][monthly]" value="weekday" <?php checked( 'weekday', $rule['monthly'] ); ?>> <?php esc_html_e( 'Same weekday of the month (e.g. 2nd Tuesday, last Friday)', 'legba-event' ); ?></label>
				</p>
				<div data-cevreg-show="daily weekly monthly yearly">
					<p><?php esc_html_e( 'Ends', 'legba-event' ); ?>:
						<label><input type="radio" name="cevreg[repeat][end]" value="count" <?php checked( 'count', $rule['end'] ); ?>> <?php esc_html_e( 'after', 'legba-event' ); ?></label>
						<input type="number" min="1" max="<?php echo esc_attr( Recurrence::MAX_OCCURRENCES ); ?>" class="small-text" name="cevreg[repeat][count]" value="<?php echo esc_attr( $rule['count'] ); ?>"> <?php esc_html_e( 'occurrences', 'legba-event' ); ?>
						&nbsp; <label><input type="radio" name="cevreg[repeat][end]" value="until" <?php checked( 'until', $rule['end'] ); ?>> <?php esc_html_e( 'on', 'legba-event' ); ?></label>
						<input type="date" name="cevreg[repeat][until]" value="<?php echo esc_attr( $rule['until'] ); ?>">
						&nbsp; <label><input type="radio" name="cevreg[repeat][end]" value="never" <?php checked( 'never', $rule['end'] ); ?>> <?php esc_html_e( 'never', 'legba-event' ); ?></label>
					</p>
					<p><label><?php esc_html_e( 'Skip these dates (YYYY-MM-DD, one per line)', 'legba-event' ); ?><br>
						<textarea name="cevreg[repeat][exdates]" rows="2" cols="30"><?php echo esc_textarea( implode( "\n", $rule['exdates'] ) ); ?></textarea></label></p>
					<?php if ( $e && $e->repeats() ) : ?>
						<p class="description"><?php esc_html_e( 'Next dates', 'legba-event' ); ?>:
							<?php
							$next = array();
							foreach ( $e->occurrences_between( new \DateTimeImmutable( 'now', wp_timezone() ), new \DateTimeImmutable( '+2 years', wp_timezone() ) ) as $occ ) {
								$next[] = I18n::date( $occ->start, 'date_medium', I18n::date_lang( 'auto' ) ) . ' ' . I18n::date( $occ->start, 'time', I18n::date_lang( 'auto' ) );
								if ( count( $next ) >= 6 ) {
									break;
								}
							}
							echo esc_html( $next ? implode( ' · ', $next ) : '—' );
							?>
						</p>
					<?php endif; ?>
				</div>
			</fieldset>

			<fieldset class="cevreg-mb__section">
				<legend><?php esc_html_e( 'Details', 'legba-event' ); ?></legend>
				<p><label><?php esc_html_e( 'Subtitle', 'legba-event' ); ?><br>
					<input type="text" class="widefat" name="cevreg[subtitle]" value="<?php echo esc_attr( $meta( 'subtitle' ) ); ?>"></label></p>
				<div class="cevreg-mb__row">
					<label><?php esc_html_e( 'Color', 'legba-event' ); ?><br>
						<input type="text" class="cevreg-color" name="cevreg[color]" value="<?php echo esc_attr( $meta( 'color' ) ); ?>"></label>
					<label><?php esc_html_e( 'Status', 'legba-event' ); ?><br>
						<select name="cevreg[status]">
							<?php foreach ( $statuses as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $meta( 'status', 'scheduled' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></label>
				</div>
				<p><label><input type="checkbox" name="cevreg[featured]" value="1" <?php checked( '1', $meta( 'featured' ) ); ?>> <?php esc_html_e( 'Featured event (highlighted, can be shown first)', 'legba-event' ); ?></label></p>
				<p><label><?php esc_html_e( 'Online meeting link (Zoom, Teams, Jitsi…)', 'legba-event' ); ?><br>
					<input type="url" class="widefat" name="cevreg[virtual_url]" value="<?php echo esc_attr( $meta( 'virtual_url' ) ); ?>" placeholder="https://"></label></p>
				<p><label><?php esc_html_e( '"Learn more" link', 'legba-event' ); ?><br>
					<input type="url" class="widefat" name="cevreg[more_url]" value="<?php echo esc_attr( $meta( 'more_url' ) ); ?>" placeholder="https://"></label></p>
				<p class="description"><?php esc_html_e( 'Location, organizers and event types are set in the side panels.', 'legba-event' ); ?></p>
				<?php
				/**
				 * Prints extra fields in the "Details" section of the event screen.
				 *
				 * @param \WP_Post $post Event.
				 */
				do_action( 'cevreg_event_details_fields', $post );
				?>
			</fieldset>

			<fieldset class="cevreg-mb__section">
				<legend><?php esc_html_e( 'Registrations', 'legba-event' ); ?></legend>
				<p><label><input type="checkbox" name="cevreg[reg_enabled]" value="1" <?php checked( $reg['enabled'] ); ?>> <?php esc_html_e( 'Accept registrations for this event', 'legba-event' ); ?></label></p>
				<div class="cevreg-mb__row">
					<label><?php esc_html_e( 'Capacity (seats per date)', 'legba-event' ); ?><br>
						<input type="number" min="0" class="small-text" name="cevreg[capacity]" value="<?php echo esc_attr( $reg['capacity'] ); ?>">
						<span class="description"><?php esc_html_e( '0 = unlimited', 'legba-event' ); ?></span></label>
					<label><?php esc_html_e( 'Max seats per registration', 'legba-event' ); ?><br>
						<input type="number" min="1" max="50" class="small-text" name="cevreg[max_seats]" value="<?php echo esc_attr( $reg['max_seats'] ); ?>"></label>
					<label><?php esc_html_e( 'Form language', 'legba-event' ); ?><br>
						<select name="cevreg[lang]">
							<?php foreach ( $langs as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $reg['lang'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></label>
				</div>
				<p><label><input type="checkbox" name="cevreg[waitlist]" value="1" <?php checked( $reg['waitlist'] ); ?>> <?php esc_html_e( 'Enable waitlist when full', 'legba-event' ); ?></label></p>
				<p><label><input type="checkbox" name="cevreg[reminders]" value="1" <?php checked( $reg['reminders'] ); ?>> <?php esc_html_e( 'Email reminders to registrants before the event', 'legba-event' ); ?></label>
					<span class="description">
					<?php
					$reminder_days = Reminders::offsets();
					echo esc_html(
						Settings::get( 'reminders' ) && $reminder_days
							/* translators: %s: list of days, e.g. "7, 3, 1". */
							? sprintf( __( '(%s day(s) before, set in Settings → Registrations)', 'legba-event' ), implode( ', ', $reminder_days ) )
							: __( '(automatic reminders are turned off in Settings → Registrations)', 'legba-event' )
					);
					?>
					</span></p>
				<p><label for="cevreg-reminder-note"><?php esc_html_e( 'Note added to the reminders (optional)', 'legba-event' ); ?></label><br>
					<textarea id="cevreg-reminder-note" name="cevreg[reminder_note]" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'E.g. Bring your laptop. Free parking behind the building.', 'legba-event' ); ?>"><?php echo esc_textarea( $reg['reminder_note'] ); ?></textarea></p>
				<?php if ( current_user_can( Payments::capability() ) ) : ?>
					<p><label><?php esc_html_e( 'Price per person', 'legba-event' ); ?> (<?php echo esc_html( Payments::currency() ); ?>)<br>
						<input type="text" inputmode="decimal" class="small-text" name="cevreg[price]" value="<?php echo esc_attr( $reg['price'] > 0 ? str_replace( '.', ',', Payments::decimal( $reg['price'] ) ) : '' ); ?>" placeholder="0">
						<span class="description"><?php esc_html_e( 'Empty or 0 = free.', 'legba-event' ); ?></span></label></p>
					<?php if ( ! Payments::methods() ) : ?>
						<p class="description"><?php esc_html_e( 'No payment method is set up yet: paid registrations stay closed until you enable one.', 'legba-event' ); ?>
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=' . Settings::PAGE . '#cevreg-tab-pay' ) ); ?>"><?php esc_html_e( 'Payment settings', 'legba-event' ); ?></a></p>
					<?php endif; ?>
				<?php elseif ( $reg['price'] > 0 ) : ?>
					<p class="description"><?php esc_html_e( 'Price per person', 'legba-event' ); ?>: <?php echo esc_html( Payments::format( $reg['price'], Payments::currency(), I18n::date_lang( 'auto' ) ) ); ?></p>
				<?php endif; ?>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Sanitizes the meta box input. Pure apart from WP sanitizers.
	 *
	 * @param array $in Raw (unslashed) input.
	 * @return array Meta key (without prefix) => value.
	 */
	public static function sanitize_input( array $in ) {
		$dt   = static function ( $v ) {
			$v = is_string( $v ) ? trim( $v ) : '';
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $v ) ) {
				return substr( $v, 0, 16 );
			}
			return '';
		};
		$txt  = static function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) ? sanitize_text_field( (string) $in[ $key ] ) : '';
		};
		$url  = static function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) ? esc_url_raw( trim( (string) $in[ $key ] ), array( 'http', 'https' ) ) : '';
		};
		$flag = static function ( $key ) use ( $in ) {
			return empty( $in[ $key ] ) ? '0' : '1';
		};

		$start = $dt( isset( $in['start'] ) ? $in['start'] : '' );
		$end   = $dt( isset( $in['end'] ) ? $in['end'] : '' );
		if ( '' !== $start && '' !== $end && $end < $start ) {
			$end = $start;
		}
		$status = $txt( 'status' );

		return array(
			'start'         => $start,
			'end'           => $end,
			'all_day'       => $flag( 'all_day' ),
			'hide_end'      => $flag( 'hide_end' ),
			'subtitle'      => $txt( 'subtitle' ),
			'color'         => Event::sanitize_color( $txt( 'color' ) ),
			'featured'      => $flag( 'featured' ),
			'status'        => in_array( $status, Event::STATUSES, true ) ? $status : 'scheduled',
			'virtual_url'   => $url( 'virtual_url' ),
			'more_url'      => $url( 'more_url' ),
			'repeat'        => Recurrence::normalize( isset( $in['repeat'] ) && is_array( $in['repeat'] ) ? map_deep( $in['repeat'], 'sanitize_text_field' ) : array() ),
			'reg_enabled'   => $flag( 'reg_enabled' ),
			'capacity'      => isset( $in['capacity'] ) ? absint( $in['capacity'] ) : 0,
			'max_seats'     => isset( $in['max_seats'] ) ? min( 50, max( 1, absint( $in['max_seats'] ) ) ) : 4,
			'waitlist'      => $flag( 'waitlist' ),
			'price'         => isset( $in['price'] ) ? Payments::to_cents( $in['price'] ) : 0,
			'lang'          => I18n::normalize_mode( $txt( 'lang' ) ),
			'reminders'     => $flag( 'reminders' ),
			'reminder_note' => isset( $in['reminder_note'] ) ? mb_substr( sanitize_textarea_field( (string) $in['reminder_note'] ), 0, 1000 ) : '',
		);
	}

	/**
	 * Saves the meta box and refreshes the date index.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ) : '';
		if ( wp_verify_nonce( $nonce, self::NONCE ) && current_user_can( 'edit_post', $post_id ) && isset( $_POST['cevreg'] ) && is_array( $_POST['cevreg'] ) ) {
			$clean  = map_deep( wp_unslash( $_POST['cevreg'] ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep().
			$values = self::sanitize_input( $clean );
			if ( ! current_user_can( Payments::capability() ) ) {
				unset( $values['price'] ); // Only administrators set prices.
			}
			foreach ( $values as $key => $value ) {
				update_post_meta( $post_id, '_cevreg_' . $key, $value );
			}
			/**
			 * Saves add-on event fields (nonce and capability already checked).
			 *
			 * @param int   $post_id Event ID.
			 * @param array $input   Sanitized cevreg[] input (text fields; add-ons validate their own keys).
			 */
			do_action( 'cevreg_event_save', $post_id, $clean );
		}
		Event_Query::reindex( $post_id );
	}

	/**
	 * Adds list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$date = isset( $columns['date'] ) ? $columns['date'] : null;
		unset( $columns['date'] );
		$columns['cevreg_start'] = __( 'Event date', 'legba-event' );
		$columns['cevreg_seats'] = __( 'Registrations', 'legba-event' );
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * Renders list columns.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Event ID.
	 */
	public static function column( $column, $post_id ) {
		$e = Event::get( $post_id );
		if ( ! $e ) {
			return;
		}
		$lang = I18n::date_lang( 'auto' );
		if ( 'cevreg_start' === $column ) {
			$occ = $e->current_or_next( time() );
			echo esc_html( I18n::date( $occ->start, 'date_medium', $lang ) . ( $e->all_day ? '' : ' · ' . I18n::date( $occ->start, 'time', $lang ) ) );
			if ( $e->repeats() ) {
				echo '<br><span class="description">↻ ' . esc_html__( 'Repeats', 'legba-event' ) . '</span>';
			}
			if ( 'scheduled' !== $e->status ) {
				echo '<br><span class="description">' . esc_html( Calendar::status_label( $e->status, 'auto' ) ) . '</span>';
			}
		} elseif ( 'cevreg_seats' === $column ) {
			if ( ! $e->registration['enabled'] ) {
				echo '—';
				return;
			}
			$t   = Registration_Repository::totals( $post_id );
			$url = add_query_arg(
				array(
					'post_type' => self::POST_TYPE,
					'page'      => Admin::PAGE,
					'event'     => $post_id,
				),
				admin_url( 'edit.php' )
			);
			$cap = ( ! $e->repeats() && $e->registration['capacity'] > 0 ) ? ' / ' . $e->registration['capacity'] : '';
			printf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $t['confirmed'] . $cap ) );
			if ( $t['waitlist'] > 0 ) {
				/* translators: %d: number of waitlisted seats. */
				echo '<br><span class="description">' . esc_html( sprintf( __( '+%d waitlisted', 'legba-event' ), $t['waitlist'] ) ) . '</span>';
			}
		}
	}

	/**
	 * "Duplicate" row action.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( self::POST_TYPE === $post->post_type && current_user_can( 'edit_posts' ) ) {
			$url                 = wp_nonce_url( admin_url( 'admin-post.php?action=cevreg_duplicate&post=' . $post->ID ), 'cevreg_duplicate_' . $post->ID );
			$actions['cevreg_d'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'legba-event' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Creates a draft copy of an event (content, meta, terms, image) and opens it.
	 */
	public static function duplicate() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'cevreg_duplicate_' . $id );
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_posts' ) || ! current_user_can( 'read_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-event' ), 403 );
		}
		$new_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'draft',
				/* translators: %s: original title. */
				'post_title'   => sprintf( __( '%s (copy)', 'legba-event' ), $post->post_title ),
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}
		foreach ( get_post_meta( $id ) as $key => $values ) {
			if ( 0 === strpos( $key, '_cevreg_' ) || '_thumbnail_id' === $key ) {
				update_post_meta( $new_id, $key, maybe_unserialize( $values[0] ) );
			}
		}
		foreach ( get_object_taxonomies( self::POST_TYPE ) as $taxonomy ) {
			$terms = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( $terms && ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $new_id, $terms, $taxonomy );
			}
		}
		Event_Query::reindex( $new_id );
		wp_safe_redirect( get_edit_post_link( $new_id, 'url' ) );
		exit;
	}
}
