<?php
/**
 * Public event submission form: anyone can propose an event, which waits for approval.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Event submissions.
 */
class Submission {

	const ACTION   = 'cevreg_submit_event';
	const MIN_SECS = 4;

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register_shortcode' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 10, 3 );
		add_action( 'admin_menu', array( __CLASS__, 'menu_bubble' ), 99 );
		add_action( 'add_meta_boxes_' . Event_Post_Type::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'cevreg_hourly', array( __CLASS__, 'trash_stale' ) );
	}

	/**
	 * Largest accepted image in bytes (setting, in MB).
	 *
	 * @return int
	 */
	public static function max_bytes() {
		return max( 1, (int) Settings::get( 'sub_image_mb' ) ) * 1048576;
	}

	/**
	 * Moves pending proposals whose date passed more than N days ago to the trash (once a day).
	 *
	 * @return int Number trashed.
	 */
	public static function trash_stale() {
		$days = (int) Settings::get( 'sub_trash_days' );
		if ( $days <= 0 || get_transient( 'cevreg_trash_stale' ) ) {
			return 0;
		}
		set_transient( 'cevreg_trash_stale', 1, DAY_IN_SECONDS );
		$ids   = get_posts(
			array(
				'post_type'      => Event_Post_Type::POST_TYPE,
				'post_status'    => 'pending',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_key'       => '_cevreg_submitter', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		$limit = time() - $days * DAY_IN_SECONDS;
		$count = 0;
		foreach ( $ids as $id ) {
			$event = Event::get( $id );
			if ( $event && $event->index_range()['end'] < $limit && wp_trash_post( $id ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Registers [cevreg_submit_form lang="both"].
	 */
	public static function register_shortcode() {
		add_shortcode( 'cevreg_submit_form', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Validates and cleans a submission. Pure apart from WP sanitizers.
	 *
	 * @param array $in       Raw (unslashed) input.
	 * @param int   $desc_min Minimum description length.
	 * @return array{data: array, errors: string[]}
	 */
	public static function validate( array $in, $desc_min = 10 ) {
		$text = static function ( $key, $max ) use ( $in ) {
			return isset( $in[ $key ] ) ? mb_substr( sanitize_text_field( (string) $in[ $key ] ), 0, $max ) : '';
		};
		$date = static function ( $key ) use ( $in ) {
			$v = isset( $in[ $key ] ) ? trim( (string) $in[ $key ] ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		};
		$time = static function ( $key ) use ( $in ) {
			$v = isset( $in[ $key ] ) ? trim( (string) $in[ $key ] ) : '';
			return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : '';
		};

		$all_day    = ! empty( $in['all_day'] );
		$start_date = $date( 'start_date' );
		$end_date   = $date( 'end_date' );
		$start_time = $all_day ? '00:00' : $time( 'start_time' );
		$end_time   = $all_day ? '23:59' : $time( 'end_time' );
		$url        = isset( $in['virtual_url'] ) ? esc_url_raw( trim( (string) $in['virtual_url'] ), array( 'http', 'https' ) ) : '';
		$more_url   = isset( $in['more_url'] ) ? esc_url_raw( trim( (string) $in['more_url'] ), array( 'http', 'https' ) ) : '';
		$types      = array();
		if ( isset( $in['types'] ) && is_array( $in['types'] ) ) {
			$types = array_values( array_unique( array_filter( array_map( 'absint', $in['types'] ) ) ) );
		}

		$data = array(
			'title'       => $text( 'title', 150 ),
			'description' => isset( $in['description'] ) ? mb_substr( sanitize_textarea_field( (string) $in['description'] ), 0, 5000 ) : '',
			'all_day'     => $all_day,
			'start'       => '' !== $start_date && '' !== $start_time ? $start_date . 'T' . $start_time : '',
			'end'         => '',
			'location_id' => isset( $in['location_id'] ) ? absint( $in['location_id'] ) : 0,
			'location'    => $text( 'location', 200 ),
			'types'       => array_slice( $types, 0, 5 ),
			'virtual_url' => $url,
			'more_url'    => $more_url,
			'name'        => $text( 'name', 100 ),
			'email'       => isset( $in['email'] ) ? sanitize_email( (string) $in['email'] ) : '',
			'phone'       => $text( 'phone', 40 ),
			'org'         => $text( 'org', 150 ),
			'consent'     => ! empty( $in['consent'] ),
		);

		if ( '' !== $data['start'] ) {
			$end_day     = '' !== $end_date ? $end_date : $start_date;
			$data['end'] = '' !== $end_time ? $end_day . 'T' . $end_time : ( $all_day ? $end_day . 'T23:59' : '' );
			if ( '' !== $data['end'] && $data['end'] < $data['start'] ) {
				$data['end'] = '';
			}
		}

		$errors = array();
		if ( mb_strlen( $data['title'] ) < 3 ) {
			$errors[] = 'title';
		}
		if ( '' === $data['start'] ) {
			$errors[] = 'start';
		}
		if ( '' !== $end_date && '' !== $start_date && $end_date < $start_date ) {
			$errors[] = 'end';
		}
		if ( mb_strlen( trim( $data['description'] ) ) < max( 0, (int) $desc_min ) || ( (int) $desc_min > 0 && '' === trim( $data['description'] ) ) ) {
			$errors[] = 'description';
		}
		if ( '' === $data['name'] ) {
			$errors[] = 'name';
		}
		if ( ! is_email( $data['email'] ) ) {
			$errors[] = 'email';
		}
		if ( ! $data['consent'] ) {
			$errors[] = 'consent';
		}
		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/**
	 * Signed timestamp used to reject forms posted too fast (bots).
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	public static function time_token( $time ) {
		return $time . '.' . substr( wp_hash( 'cevreg_sub_' . $time ), 0, 12 );
	}

	/**
	 * Seconds since the form was displayed, or -1 when the token is invalid.
	 *
	 * @param string $token Token.
	 * @param int    $now   Now.
	 * @return int
	 */
	public static function token_age( $token, $now ) {
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( self::time_token( (int) $parts[0] ), $token ) ) {
			return -1;
		}
		return $now - (int) $parts[0];
	}

	/**
	 * Shortcode output.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'lang' => '' ), $atts, 'cevreg_submit_form' );
		$mode = I18n::normalize_mode( '' !== $atts['lang'] ? $atts['lang'] : Settings::get( 'lang' ) );
		if ( ! Settings::get( 'submit_public' ) && ! is_user_logged_in() ) {
			return My_Events::login_prompt( $mode );
		}
		return self::render_form( $mode, null );
	}

	/**
	 * Whether a user may publish without review.
	 *
	 * @param int $user_id User ID (0 = visitor).
	 * @return bool
	 */
	public static function is_trusted( $user_id ) {
		if ( ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'edit_others_posts' ) || '1' === (string) get_user_meta( $user_id, 'cevreg_trusted', true ) ) {
			return true;
		}
		$user  = get_userdata( $user_id );
		$roles = (array) Settings::get( 'trusted_roles' );
		return $user && (bool) array_intersect( (array) $user->roles, $roles );
	}

	/**
	 * Values to prefill: from an event being edited, else from the logged-in user.
	 *
	 * @param \WP_Post|null $post Event being edited.
	 * @return array
	 */
	private static function prefill( $post ) {
		$v                = array_fill_keys( array( 'title', 'description', 'start_date', 'start_time', 'end_date', 'end_time', 'location', 'virtual_url', 'more_url', 'name', 'email', 'phone', 'org' ), '' );
		$v['all_day']     = false;
		$v['location_id'] = 0;
		$v['types']       = array();
		$user             = wp_get_current_user();
		if ( $user && $user->exists() ) {
			$v['name']  = $user->display_name;
			$v['email'] = $user->user_email;
		}
		if ( ! $post ) {
			return $v;
		}
		$m                = static function ( $key ) use ( $post ) {
			return (string) get_post_meta( $post->ID, '_cevreg_' . $key, true );
		};
		$start            = $m( 'start' );
		$end              = $m( 'end' );
		$v['title']       = $post->post_title;
		$v['description'] = trim( wp_strip_all_tags( str_replace( array( '</p>', '<br />', '<br>' ), "\n", $post->post_content ) ) );
		$v['all_day']     = '1' === $m( 'all_day' );
		$v['start_date']  = substr( $start, 0, 10 );
		$v['start_time']  = $v['all_day'] ? '' : substr( $start, 11, 5 );
		$v['end_date']    = substr( $end, 0, 10 ) !== $v['start_date'] ? substr( $end, 0, 10 ) : '';
		$v['end_time']    = $v['all_day'] ? '' : substr( $end, 11, 5 );
		$v['location']    = $m( 'location' );
		$v['virtual_url'] = $m( 'virtual_url' );
		$v['more_url']    = $m( 'more_url' );
		$loc              = wp_get_object_terms( $post->ID, Taxonomies::LOCATION, array( 'fields' => 'ids' ) );
		$v['location_id'] = $loc && ! is_wp_error( $loc ) ? (int) $loc[0] : 0;
		$types            = wp_get_object_terms( $post->ID, Taxonomies::TYPE, array( 'fields' => 'ids' ) );
		$v['types']       = $types && ! is_wp_error( $types ) ? array_map( 'intval', $types ) : array();
		$sub              = get_post_meta( $post->ID, '_cevreg_submitter', true );
		if ( is_array( $sub ) ) {
			foreach ( array( 'name', 'email', 'phone', 'org' ) as $key ) {
				$v[ $key ] = isset( $sub[ $key ] ) ? (string) $sub[ $key ] : $v[ $key ];
			}
		}
		return $v;
	}

	/**
	 * The proposal form (new event, or editing one's own event).
	 *
	 * @param string        $mode Language mode.
	 * @param \WP_Post|null $post Event being edited.
	 * @return string
	 */
	public static function render_form( $mode, $post ) {
		Assets::enqueue_front();
		$t       = static fn( callable $cb ) => I18n::text( $cb, $mode );
		$v       = self::prefill( $post );
		$trusted = self::is_trusted( get_current_user_id() );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$result = isset( $_GET['cevreg_sub'] ) ? sanitize_key( wp_unslash( $_GET['cevreg_sub'] ) ) : '';
		$codes  = isset( $_GET['cevreg_sub_err'] ) ? array_filter( explode( ',', sanitize_text_field( wp_unslash( $_GET['cevreg_sub_err'] ) ) ) ) : array();
		// phpcs:enable

		ob_start();
		echo '<section class="cevreg-form cevreg-submit" id="cevreg-submit">';
		echo '<h2 class="cevreg-form__title">' . esc_html( $post ? $t( static fn() => __( 'Edit my event', 'legba-event' ) ) : $t( static fn() => __( 'Propose an event', 'legba-event' ) ) ) . '</h2>';

		$done = array(
			'ok'        => static fn() => __( 'Thank you! Your event was received. Our team will review it and you will get an email when it is published.', 'legba-event' ),
			'published' => static fn() => __( 'Thank you! Your event is published in the calendar.', 'legba-event' ),
			'updated'   => static fn() => __( 'Your changes were saved. They will be visible after review by our team.', 'legba-event' ),
			'updatedp'  => static fn() => __( 'Your changes were saved and are online.', 'legba-event' ),
		);
		if ( isset( $done[ $result ] ) ) {
			$custom = trim( (string) Settings::get( 'sub_success_msg' ) );
			echo '<div class="cevreg-notice cevreg-notice--success" role="alert">' . ( 'ok' === $result && '' !== $custom ? wpautop( esc_html( $custom ) ) : '<p>' . esc_html( $t( $done[ $result ] ) ) . '</p>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped before wpautop.
			if ( is_user_logged_in() && My_Events::page_url() ) {
				echo '<p><a class="cevreg-btn" href="' . esc_url( My_Events::page_url() ) . '">' . esc_html( $t( static fn() => __( 'See my events', 'legba-event' ) ) ) . '</a></p>';
			}
			echo '</section>';
			return (string) ob_get_clean();
		}

		if ( $post ) {
			if ( 'publish' === $post->post_status && ! $trusted ) {
				echo '<p class="cevreg-notice cevreg-notice--info">' . esc_html( $t( static fn() => __( 'This event is published. If you change it, it will go back to review before your changes appear.', 'legba-event' ) ) ) . '</p>';
			}
		} elseif ( $trusted ) {
			echo '<p class="cevreg-form__intro">' . esc_html( $t( static fn() => __( 'As a trusted partner, your event will be published right away.', 'legba-event' ) ) ) . '</p>';
		} else {
			echo '<p class="cevreg-form__intro">' . esc_html( $t( static fn() => __( 'Suggest an event for our calendar. It will be published after review by our team.', 'legba-event' ) ) ) . '</p>';
			if ( ! is_user_logged_in() ) {
				echo '<p class="cevreg-form__intro"><a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html( $t( static fn() => __( 'Have an account? Log in to follow and edit your proposals.', 'legba-event' ) ) ) . '</a></p>';
			}
		}

		$guide = trim( (string) Settings::get( 'sub_guidelines' ) );
		if ( '' !== $guide && ! $post ) {
			echo '<div class="cevreg-guidelines">' . wpautop( esc_html( $guide ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped before wpautop.
		}

		if ( $result ) {
			$messages = array(
				'invalid' => static fn() => __( 'Please correct the fields below.', 'legba-event' ),
				'expired' => static fn() => __( 'The form expired. Please try again.', 'legba-event' ),
				'limit'   => static fn() => __( 'Too many submissions. Please try again later.', 'legba-event' ),
				'image'   => static fn() => __( 'The image could not be uploaded (JPG, PNG or WebP, too large or damaged). Your event was still received.', 'legba-event' ),
			);
			$fields   = array(
				'title'       => static fn() => __( 'Enter a title (3 characters or more).', 'legba-event' ),
				'start'       => static fn() => __( 'Enter the start date and time.', 'legba-event' ),
				'end'         => static fn() => __( 'The end date must be after the start date.', 'legba-event' ),
				'description' => static fn() => __( 'Describe the event in a few words.', 'legba-event' ),
				'name'        => static fn() => __( 'Enter your name.', 'legba-event' ),
				'email'       => static fn() => __( 'Enter a valid email address.', 'legba-event' ),
				'consent'     => static fn() => __( 'Please accept the conditions.', 'legba-event' ),
				'image'       => static fn() => __( 'Add an image or poster of the event.', 'legba-event' ),
			);
			if ( isset( $messages[ $result ] ) ) {
				echo '<div class="cevreg-notice cevreg-notice--error" role="alert"><p>' . esc_html( $t( $messages[ $result ] ) ) . '</p>';
				if ( $codes ) {
					echo '<ul>';
					foreach ( $codes as $code ) {
						if ( isset( $fields[ $code ] ) ) {
							echo '<li>' . esc_html( $t( $fields[ $code ] ) ) . '</li>';
						}
					}
					echo '</ul>';
				}
				echo '</div>';
			}
		}

		$locations = get_terms(
			array(
				'taxonomy'   => Taxonomies::LOCATION,
				'hide_empty' => false,
			)
		);
		$types     = get_terms(
			array(
				'taxonomy'   => Taxonomies::TYPE,
				'hide_empty' => false,
			)
		);
		$req       = ' <span aria-hidden="true">*</span>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="cevreg_t" value="<?php echo esc_attr( self::time_token( time() ) ); ?>">
			<?php if ( $post ) : ?>
				<input type="hidden" name="cevreg_edit" value="<?php echo esc_attr( $post->ID ); ?>">
			<?php endif; ?>
			<?php wp_nonce_field( self::ACTION, 'cevreg_sub_nonce' ); ?>
			<p class="cevreg-hp" aria-hidden="true"><label>Website <input type="text" name="cevreg_website" tabindex="-1" autocomplete="off"></label></p>

			<fieldset class="cevreg-fieldset">
				<legend><?php echo esc_html( $t( static fn() => __( 'The event', 'legba-event' ) ) ); ?></legend>
				<p><label for="cevreg-s-title"><?php echo esc_html( $t( static fn() => __( 'Event title', 'legba-event' ) ) ) . $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
					<input type="text" id="cevreg-s-title" name="title" required maxlength="150" value="<?php echo esc_attr( $v['title'] ); ?>"></p>
				<div class="cevreg-form__grid">
					<p><label for="cevreg-s-sd"><?php echo esc_html( $t( static fn() => __( 'Start date', 'legba-event' ) ) ) . $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="date" id="cevreg-s-sd" name="start_date" required value="<?php echo esc_attr( $v['start_date'] ); ?>"<?php echo $post ? '' : ' min="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"'; ?>></p>
					<p><label for="cevreg-s-st"><?php echo esc_html( $t( static fn() => __( 'Start time', 'legba-event' ) ) ); ?></label>
						<input type="time" id="cevreg-s-st" name="start_time" step="300" value="<?php echo esc_attr( $v['start_time'] ); ?>"></p>
					<p><label for="cevreg-s-ed"><?php echo esc_html( $t( static fn() => __( 'End date', 'legba-event' ) ) ); ?></label>
						<input type="date" id="cevreg-s-ed" name="end_date" value="<?php echo esc_attr( $v['end_date'] ); ?>"></p>
					<p><label for="cevreg-s-et"><?php echo esc_html( $t( static fn() => __( 'End time', 'legba-event' ) ) ); ?></label>
						<input type="time" id="cevreg-s-et" name="end_time" step="300" value="<?php echo esc_attr( $v['end_time'] ); ?>"></p>
				</div>
				<p><label class="cevreg-check"><input type="checkbox" name="all_day" value="1" <?php checked( $v['all_day'] ); ?>> <?php echo esc_html( $t( static fn() => __( 'All-day event', 'legba-event' ) ) ); ?></label></p>
				<p><label for="cevreg-s-desc"><?php echo esc_html( $t( static fn() => __( 'Description', 'legba-event' ) ) ) . $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
					<textarea id="cevreg-s-desc" name="description" rows="6" required maxlength="5000"><?php echo esc_textarea( $v['description'] ); ?></textarea></p>
				<div class="cevreg-form__grid">
					<?php if ( is_array( $locations ) && $locations ) : ?>
					<p><label for="cevreg-s-loc"><?php echo esc_html( $t( static fn() => __( 'Location', 'legba-event' ) ) ); ?></label>
						<select id="cevreg-s-loc" name="location_id">
							<option value="0"><?php echo esc_html( $t( static fn() => __( 'Other location (write below)', 'legba-event' ) ) ); ?></option>
							<?php foreach ( $locations as $term ) : ?>
								<option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $v['location_id'], $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
							<?php endforeach; ?>
						</select></p>
					<?php endif; ?>
					<p><label for="cevreg-s-where"><?php echo esc_html( $t( static fn() => __( 'Location name and address', 'legba-event' ) ) ); ?></label>
						<input type="text" id="cevreg-s-where" name="location" maxlength="200" value="<?php echo esc_attr( $v['location'] ); ?>"></p>
				</div>
				<?php if ( is_array( $types ) && $types ) : ?>
				<fieldset class="cevreg-form__types">
					<legend><?php echo esc_html( $t( static fn() => __( 'Event type', 'legba-event' ) ) ); ?></legend>
					<?php foreach ( $types as $term ) : ?>
						<label class="cevreg-check"><input type="checkbox" name="types[]" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $v['types'], true ) ); ?>> <?php echo esc_html( $term->name ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<?php endif; ?>
				<div class="cevreg-form__grid">
					<?php if ( Settings::get( 'sub_allow_online' ) ) : ?>
					<p><label for="cevreg-s-url"><?php echo esc_html( $t( static fn() => __( 'Online meeting link (optional)', 'legba-event' ) ) ); ?></label>
						<input type="url" id="cevreg-s-url" name="virtual_url" placeholder="https://" value="<?php echo esc_attr( $v['virtual_url'] ); ?>"></p>
					<?php endif; ?>
					<p><label for="cevreg-s-more"><?php echo esc_html( $t( static fn() => __( 'Website or ticket link (optional)', 'legba-event' ) ) ); ?></label>
						<input type="url" id="cevreg-s-more" name="more_url" placeholder="https://" value="<?php echo esc_attr( $v['more_url'] ); ?>"></p>
				</div>
				<?php
				$img_mb   = max( 1, (int) Settings::get( 'sub_image_mb' ) );
				$img_need = Settings::get( 'sub_image_required' ) && ! ( $post && has_post_thumbnail( $post ) );
				if ( $post && has_post_thumbnail( $post ) ) {
					/* translators: %1$d: maximum size in megabytes. */
					$img_label = sprintf( $t( static fn() => __( 'Replace the image (optional, JPG/PNG/WebP, %1$d MB max)', 'legba-event' ) ), $img_mb );
				} elseif ( $img_need ) {
					/* translators: %1$d: maximum size in megabytes. */
					$img_label = sprintf( $t( static fn() => __( 'Image or poster (JPG/PNG/WebP, %1$d MB max)', 'legba-event' ) ), $img_mb ) . ' *';
				} else {
					/* translators: %1$d: maximum size in megabytes. */
					$img_label = sprintf( $t( static fn() => __( 'Image or poster (optional, JPG/PNG/WebP, %1$d MB max)', 'legba-event' ) ), $img_mb );
				}
				?>
				<p class="cevreg-file"><label for="cevreg-s-img"><?php echo esc_html( $img_label ); ?></label>
					<input type="file" id="cevreg-s-img" name="image" accept="image/jpeg,image/png,image/webp"<?php echo $img_need ? ' required' : ''; ?>></p>
			</fieldset>

			<fieldset class="cevreg-fieldset">
				<legend><?php echo esc_html( $t( static fn() => __( 'Your contact details', 'legba-event' ) ) ); ?></legend>
				<p class="description"><?php echo esc_html( $t( static fn() => __( 'Only our team sees these details. We use them to contact you about this event.', 'legba-event' ) ) ); ?></p>
				<div class="cevreg-form__grid">
					<p><label for="cevreg-s-name"><?php echo esc_html( $t( static fn() => __( 'Your name', 'legba-event' ) ) ) . $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="text" id="cevreg-s-name" name="name" required autocomplete="name" maxlength="100" value="<?php echo esc_attr( $v['name'] ); ?>"></p>
					<p><label for="cevreg-s-email"><?php echo esc_html( $t( static fn() => __( 'Email', 'legba-event' ) ) ) . $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="email" id="cevreg-s-email" name="email" required autocomplete="email" maxlength="190" value="<?php echo esc_attr( $v['email'] ); ?>"></p>
					<p><label for="cevreg-s-phone"><?php echo esc_html( $t( static fn() => __( 'Phone (optional)', 'legba-event' ) ) ); ?></label>
						<input type="tel" id="cevreg-s-phone" name="phone" autocomplete="tel" maxlength="40" value="<?php echo esc_attr( $v['phone'] ); ?>"></p>
					<p><label for="cevreg-s-org"><?php echo esc_html( $t( static fn() => __( 'Organization (optional)', 'legba-event' ) ) ); ?></label>
						<input type="text" id="cevreg-s-org" name="org" autocomplete="organization" maxlength="150" value="<?php echo esc_attr( $v['org'] ); ?>"></p>
				</div>
				<p><label class="cevreg-check"><input type="checkbox" name="consent" value="1" required <?php checked( (bool) $post ); ?>> <?php echo esc_html( $t( static fn() => __( 'I confirm this information is accurate and I agree that it may be published on this site after review.', 'legba-event' ) ) ) . $req; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label></p>
			</fieldset>

			<p><button type="submit" class="cevreg-btn cevreg-btn--primary">
				<?php
				if ( $post ) {
					echo esc_html( $t( static fn() => __( 'Save changes', 'legba-event' ) ) );
				} elseif ( $trusted ) {
					echo esc_html( $t( static fn() => __( 'Publish', 'legba-event' ) ) );
				} else {
					echo esc_html( $t( static fn() => __( 'Send for review', 'legba-event' ) ) );
				}
				?>
			</button>
			<?php if ( $post && My_Events::page_url() ) : ?>
				<a class="cevreg-btn cevreg-btn--ghost" href="<?php echo esc_url( My_Events::page_url() ); ?>"><?php echo esc_html( $t( static fn() => __( 'Cancel', 'legba-event' ) ) ); ?></a>
			<?php endif; ?>
			</p>
		</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Rate-limit key for the visitor (hashed IP, never stored in clear).
	 *
	 * @return string
	 */
	private static function rate_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'cevreg_sub_' . substr( wp_hash( $ip ), 0, 20 );
	}

	/**
	 * Whether the current user may edit or withdraw this event from the front end.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public static function can_manage( $post ) {
		return $post instanceof \WP_Post
			&& Event_Post_Type::POST_TYPE === $post->post_type
			&& is_user_logged_in()
			&& get_current_user_id() === (int) $post->post_author
			&& in_array( $post->post_status, array( 'pending', 'publish', 'draft', 'future' ), true );
	}

	/**
	 * Handles a submission or an edit.
	 */
	public static function handle() {
		$nonce = isset( $_POST['cevreg_sub_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['cevreg_sub_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			self::back( 'expired' );
		}
		$user_id = get_current_user_id();
		$trusted = self::is_trusted( $user_id );
		$edit    = isset( $_POST['cevreg_edit'] ) ? get_post( absint( $_POST['cevreg_edit'] ) ) : null;
		if ( $edit && ! self::can_manage( $edit ) ) {
			self::back( 'expired' );
		}
		if ( ! $user_id && ! Settings::get( 'submit_public' ) ) {
			self::back( 'expired' );
		}

		// Bots: honeypot filled or form posted faster than a human could. Pretend success.
		$age = self::token_age( isset( $_POST['cevreg_t'] ) ? sanitize_text_field( wp_unslash( $_POST['cevreg_t'] ) ) : '', time() );
		if ( ! empty( $_POST['cevreg_website'] ) || ( $age >= 0 && $age < self::MIN_SECS ) ) {
			self::back( 'ok' );
		}
		if ( $age < 0 || $age > DAY_IN_SECONDS ) {
			self::back( 'expired' );
		}
		$rate  = self::rate_key();
		$count = (int) get_transient( $rate );
		if ( ! $trusted && ! $edit && $count >= max( 1, (int) Settings::get( 'sub_max_hourly' ) ) ) {
			self::back( 'limit' );
		}

		$input = map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep(), then validated in validate().
		$check = self::validate( is_array( $input ) ? $input : array(), (int) Settings::get( 'sub_desc_min' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$has_file = ! empty( $_FILES['image']['name'] );
		if ( Settings::get( 'sub_image_required' ) && ! $has_file && ! ( $edit && has_post_thumbnail( $edit ) ) ) {
			$check['errors'][] = 'image';
		}
		if ( $check['errors'] ) {
			self::back( 'invalid', $check['errors'] );
		}
		$d      = $check['data'];
		$status = $trusted ? 'publish' : 'pending';
		$args   = array(
			'post_type'    => Event_Post_Type::POST_TYPE,
			'post_status'  => $status,
			'post_title'   => $d['title'],
			'post_content' => wpautop( esc_html( $d['description'] ) ),
		);

		if ( $edit ) {
			$args['ID'] = $edit->ID;
			$post_id    = wp_update_post( $args, true );
		} else {
			$args['post_author'] = $user_id;
			$post_id             = wp_insert_post( $args, true );
		}
		if ( is_wp_error( $post_id ) ) {
			self::back( 'invalid' );
		}
		if ( ! $edit ) {
			set_transient( $rate, $count + 1, HOUR_IN_SECONDS );
		}

		$meta = array(
			'start'       => $d['start'],
			'end'         => $d['end'],
			'all_day'     => $d['all_day'] ? '1' : '0',
			'virtual_url' => $d['virtual_url'],
			'more_url'    => $d['more_url'],
			'location'    => $d['location'],
			'submitter'   => array(
				'name'  => $d['name'],
				'email' => $d['email'],
				'phone' => $d['phone'],
				'org'   => $d['org'],
				'date'  => current_time( 'mysql' ),
			),
		);
		if ( ! $edit ) {
			$meta['status']      = 'scheduled';
			$meta['reg_enabled'] = '0';
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, '_cevreg_' . $key, $value );
		}
		if ( $trusted ) {
			// Published directly: the submitter is already informed on screen.
			update_post_meta( $post_id, '_cevreg_submitter_notified', '1' );
		} else {
			delete_post_meta( $post_id, '_cevreg_submitter_notified' );
		}
		$location = $d['location_id'] && term_exists( $d['location_id'], Taxonomies::LOCATION ) ? array( $d['location_id'] ) : array();
		wp_set_object_terms( $post_id, $location, Taxonomies::LOCATION );
		$types    = array_values(
			array_filter(
				$d['types'],
				static function ( $id ) {
					return (bool) term_exists( $id, Taxonomies::TYPE );
				}
			)
		);
		$fallback = (int) Settings::get( 'sub_default_type' );
		if ( ! $types && $fallback && term_exists( $fallback, Taxonomies::TYPE ) ) {
			$types = array( $fallback );
		}
		wp_set_object_terms( $post_id, $types, Taxonomies::TYPE );
		Event_Query::reindex( $post_id );

		$image_error = ! self::attach_image( $post_id );

		/**
		 * Filters whether a new submission is put on hold before the usual notifications (e.g. a fee to pay).
		 *
		 * @param bool  $hold    Hold.
		 * @param int   $post_id Event ID.
		 * @param array $data    Cleaned data.
		 * @param bool  $trusted Trusted submitter.
		 * @param bool  $edit    Edit of an existing event.
		 */
		$hold = (bool) apply_filters( 'cevreg_submission_hold', false, $post_id, $d, $trusted, (bool) $edit );
		if ( ! $hold ) {
			self::notify_team( $post_id, $d, $trusted, (bool) $edit );
			if ( ! $edit && ! $trusted ) {
				self::notify_submitter( $d, 'received', $post_id );
			}
		}

		/**
		 * Fires after a front-end event submission or edit is stored.
		 *
		 * @param int    $post_id Event ID.
		 * @param array  $data    Cleaned data.
		 * @param string $status  publish|pending.
		 * @param bool   $edit    Whether an existing event was edited.
		 */
		do_action( 'cevreg_event_submitted', $post_id, $d, $status, (bool) $edit );

		if ( $image_error ) {
			self::back( 'image' );
		}
		if ( $edit ) {
			self::back( $trusted ? 'updatedp' : 'updated' );
		}
		self::back( $trusted ? 'published' : 'ok' );
	}

	/**
	 * Attaches the uploaded image as featured image. Returns false only when a file was sent and rejected.
	 *
	 * @param int $post_id Event ID.
	 * @return bool
	 */
	private static function attach_image( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle().
		if ( empty( $_FILES['image']['name'] ) || empty( $_FILES['image']['tmp_name'] ) ) {
			return true;
		}
		$size = isset( $_FILES['image']['size'] ) ? (int) $_FILES['image']['size'] : 0;
		$tmp  = sanitize_text_field( $_FILES['image']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$name = sanitize_file_name( wp_unslash( $_FILES['image']['name'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		// phpcs:enable
		$check = wp_check_filetype_and_ext(
			$tmp,
			$name,
			array(
				'jpg|jpeg' => 'image/jpeg',
				'png'      => 'image/png',
				'webp'     => 'image/webp',
			)
		);
		if ( $size <= 0 || $size > self::max_bytes() || empty( $check['type'] ) || ! @getimagesize( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment = media_handle_upload(
			'image',
			$post_id,
			array(),
			array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg' => 'image/jpeg',
					'png'      => 'image/png',
					'webp'     => 'image/webp',
				),
			)
		);
		if ( is_wp_error( $attachment ) ) {
			return false;
		}
		set_post_thumbnail( $post_id, $attachment );
		return true;
	}

	/**
	 * Emails the organization about a new or edited submission.
	 *
	 * @param int   $post_id   Event ID.
	 * @param array $d         Data.
	 * @param bool  $published Published directly (trusted partner).
	 * @param bool  $edited    An existing event was edited.
	 */
	public static function notify_team( $post_id, array $d, $published, $edited ) {
		$to = Settings::get( 'sub_notify_email' ) ? Settings::get( 'sub_notify_email' ) : ( Settings::get( 'notify_email' ) ? Settings::get( 'notify_email' ) : get_option( 'admin_email' ) );
		if ( $published ) {
			/* translators: %s: event title. */
			$subject = sprintf( __( 'Event published by a trusted partner: %s', 'legba-event' ), $d['title'] );
			$intro   = __( 'A trusted partner published or updated this event. No action is needed.', 'legba-event' );
		} elseif ( $edited ) {
			/* translators: %s: event title. */
			$subject = sprintf( __( 'Event changed, to review: %s', 'legba-event' ), $d['title'] );
			$intro   = __( 'The person who proposed this event changed it. It is waiting for your approval again.', 'legba-event' );
		} else {
			/* translators: %s: event title. */
			$subject = sprintf( __( 'Event to review: %s', 'legba-event' ), $d['title'] );
			$intro   = __( 'A new event was proposed on the site and is waiting for your approval.', 'legba-event' );
		}
		$lines = array(
			$intro,
			'',
			$d['title'],
			/* translators: %s: date. */
			sprintf( __( 'Date: %s', 'legba-event' ), str_replace( 'T', ' ', $d['start'] ) ),
			/* translators: %s: name and organization. */
			sprintf( __( 'Proposed by: %s', 'legba-event' ), $d['name'] . ( '' !== $d['org'] ? ' (' . $d['org'] . ')' : '' ) ),
			/* translators: %s: email address. */
			sprintf( __( 'Email: %s', 'legba-event' ), $d['email'] ),
			'',
			/* translators: %s: link to the edit screen. */
			sprintf( __( 'Review and publish: %s', 'legba-event' ), admin_url( 'post.php?post=' . $post_id . '&action=edit' ) ),
		);
		wp_mail( $to, $subject, implode( "\n", $lines ), array( 'Reply-To: ' . $d['name'] . ' <' . $d['email'] . '>' ) );
	}

	/**
	 * Emails the person who proposed the event (received / published), in the calendar language.
	 *
	 * @param array  $d       Data with name, email, title.
	 * @param string $what    received|published.
	 * @param int    $post_id Event ID.
	 */
	public static function notify_submitter( array $d, $what, $post_id ) {
		$lang = I18n::date_lang( Settings::get( 'lang' ) );
		I18n::with_language(
			$lang,
			static function () use ( $d, $what, $post_id ) {
				if ( 'published' === $what ) {
					/* translators: %s: event title. */
					$subject = sprintf( __( 'Your event is published: %s', 'legba-event' ), $d['title'] );
					$body    = __( 'Good news: your event is now published in our calendar.', 'legba-event' ) . "\n\n" . get_permalink( $post_id );
				} else {
					/* translators: %s: event title. */
					$subject = sprintf( __( 'Event received: %s', 'legba-event' ), $d['title'] );
					$body    = __( 'Thank you! We received your event. Our team will review it and you will get an email when it is published.', 'legba-event' );
				}
				$lines = array(
					/* translators: %s: first name. */
					sprintf( __( 'Hello %s,', 'legba-event' ), $d['name'] ),
					'',
					$body,
					'',
					get_bloginfo( 'name' ),
				);
				return wp_mail( $d['email'], $subject, implode( "\n", $lines ) );
			}
		);
	}

	/**
	 * Tells the submitter when their pending event gets published.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || Event_Post_Type::POST_TYPE !== $post->post_type ) {
			return;
		}
		$sub = get_post_meta( $post->ID, '_cevreg_submitter', true );
		if ( ! is_array( $sub ) || empty( $sub['email'] ) || get_post_meta( $post->ID, '_cevreg_submitter_notified', true ) ) {
			return;
		}
		update_post_meta( $post->ID, '_cevreg_submitter_notified', '1' );
		self::notify_submitter(
			array(
				'name'  => $sub['name'],
				'email' => $sub['email'],
				'title' => $post->post_title,
			),
			'published',
			$post->ID
		);
	}

	/**
	 * Pending count bubble on the Events menu.
	 */
	public static function menu_bubble() {
		global $menu;
		$count = (int) wp_count_posts( Event_Post_Type::POST_TYPE )->pending;
		if ( ! $count || ! is_array( $menu ) ) {
			return;
		}
		foreach ( $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'edit.php?post_type=' . Event_Post_Type::POST_TYPE === $item[2] ) {
				$menu[ $i ][0] .= ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . number_format_i18n( $count ) . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
	}

	/**
	 * "Proposed by" box on submitted events.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function add_meta_box( $post ) {
		if ( is_array( get_post_meta( $post->ID, '_cevreg_submitter', true ) ) ) {
			add_meta_box( 'cevreg_submitter', __( 'Proposed by', 'legba-event' ), array( __CLASS__, 'render_meta_box' ), Event_Post_Type::POST_TYPE, 'side', 'high' );
		}
	}

	/**
	 * Box content.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_meta_box( $post ) {
		$s = get_post_meta( $post->ID, '_cevreg_submitter', true );
		echo '<p><strong>' . esc_html( $s['name'] ) . '</strong>';
		if ( ! empty( $s['org'] ) ) {
			echo '<br>' . esc_html( $s['org'] );
		}
		echo '<br><a href="mailto:' . esc_attr( $s['email'] ) . '">' . esc_html( $s['email'] ) . '</a>';
		if ( ! empty( $s['phone'] ) ) {
			echo '<br>' . esc_html( $s['phone'] );
		}
		echo '</p>';
		if ( ! empty( $s['date'] ) ) {
			/* translators: %s: date. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Received on %s', 'legba-event' ), $s['date'] ) ) . '</p>';
		}
		if ( 'pending' === $post->post_status ) {
			echo '<p class="description">' . esc_html__( 'Check the details, add a location or organizer if needed, then click Publish. The person will be notified by email.', 'legba-event' ) . '</p>';
		}
	}

	/**
	 * Redirects back to the form.
	 *
	 * @param string   $result Result.
	 * @param string[] $errors Field errors.
	 */
	private static function back( $result, array $errors = array() ) {
		$url  = wp_get_referer();
		$url  = $url ? remove_query_arg( array( 'cevreg_sub', 'cevreg_sub_err' ), $url ) : home_url( '/' );
		$args = array( 'cevreg_sub' => $result );
		if ( $errors ) {
			$args['cevreg_sub_err'] = implode( ',', $errors );
		}
		wp_safe_redirect( add_query_arg( $args, $url ) . '#cevreg-submit' );
		exit;
	}
}
