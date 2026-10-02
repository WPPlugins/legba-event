<?php
/**
 * Renders plugin strings in a forced language (fr / en / both),
 * independently of the site locale and of installed core language packs.
 *
 * @package CommunityEventRegistration
 */

namespace CevReg;

defined( 'ABSPATH' ) || exit;

/**
 * Language helpers.
 */
class I18n {

	const DOMAIN = 'legba-event';

	/**
	 * Supported language modes.
	 *
	 * @var string[]
	 */
	const MODES = array( 'auto', 'fr', 'en', 'both' );

	/**
	 * Clock used for times: '' or 'auto' (by language), '24' or '12'.
	 *
	 * @var string
	 */
	private static $clock = 'auto';

	/**
	 * Sets the clock used for times.
	 *
	 * @param string $clock auto|24|12.
	 */
	public static function set_clock( $clock ) {
		self::$clock = in_array( $clock, array( '24', '12' ), true ) ? $clock : 'auto';
	}

	/**
	 * Cached French translations.
	 *
	 * @var \MO|null
	 */
	private static $mo_fr = null;

	/**
	 * Loads the bundled translation for the site language when no language pack from
	 * translate.wordpress.org is installed yet (WordPress loads language packs by itself).
	 */
	public static function load_bundled() {
		$locale  = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$pack    = WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-' . $locale . '.mo';
		$bundled = CEVREG_DIR . 'languages/' . self::DOMAIN . '-' . $locale . '.mo';
		if ( ! is_readable( $pack ) && is_readable( $bundled ) ) {
			load_textdomain( self::DOMAIN, $bundled, $locale );
		}
	}

	/**
	 * Returns a valid language mode, defaulting to "auto".
	 *
	 * @param mixed $lang Raw value.
	 * @return string
	 */
	public static function normalize_mode( $lang ) {
		$lang = is_string( $lang ) ? strtolower( trim( $lang ) ) : '';
		return in_array( $lang, self::MODES, true ) ? $lang : 'auto';
	}

	/**
	 * Returns "fr" or "en" for a single-language context (emails, stored preference).
	 *
	 * @param mixed  $lang   Raw value.
	 * @param string $locale Site locale used when $lang is not fr/en.
	 * @return string
	 */
	public static function normalize_single( $lang, $locale = '' ) {
		if ( 'fr' === $lang || 'en' === $lang ) {
			return $lang;
		}
		return 0 === strpos( (string) $locale, 'fr' ) ? 'fr' : 'en';
	}

	/**
	 * Runs $callback with plugin strings forced to $lang ("fr" or "en").
	 * Any other value runs the callback with the site's normal translations.
	 *
	 * Uses the domain-specific gettext filters, which receive the original
	 * English string, so it works even when the site has no French core pack.
	 *
	 * @param string   $lang     Language code.
	 * @param callable $callback Callback producing output.
	 * @return mixed Callback result.
	 */
	public static function with_language( $lang, callable $callback ) {
		if ( 'fr' !== $lang && 'en' !== $lang ) {
			return $callback();
		}

		$mo = 'fr' === $lang ? self::french() : null;

		$single  = static function ( $translation, $text ) use ( $mo ) {
			return $mo ? $mo->translate( $text ) : $text;
		};
		$context = static function ( $translation, $text, $ctx ) use ( $mo ) {
			return $mo ? $mo->translate( $text, $ctx ) : $text;
		};
		$plural  = static function ( $translation, $single_text, $plural_text, $number ) use ( $mo ) {
			return $mo ? $mo->translate_plural( $single_text, $plural_text, $number ) : ( 1 === (int) $number ? $single_text : $plural_text );
		};

		add_filter( 'gettext_' . self::DOMAIN, $single, 99, 2 );
		add_filter( 'gettext_with_context_' . self::DOMAIN, $context, 99, 3 );
		add_filter( 'ngettext_' . self::DOMAIN, $plural, 99, 4 );

		try {
			return $callback();
		} finally {
			remove_filter( 'gettext_' . self::DOMAIN, $single, 99 );
			remove_filter( 'gettext_with_context_' . self::DOMAIN, $context, 99 );
			remove_filter( 'ngettext_' . self::DOMAIN, $plural, 99 );
		}
	}

	/**
	 * Returns a string in the requested mode; "both" gives "Français / English".
	 *
	 * @param callable $string_fn Callback returning a translated string, e.g. fn() => __( 'Email', DOMAIN ).
	 * @param string   $mode      Language mode.
	 * @return string
	 */
	public static function text( callable $string_fn, $mode ) {
		if ( 'both' === $mode ) {
			$fr = self::with_language( 'fr', $string_fn );
			$en = self::with_language( 'en', $string_fn );
			return $fr === $en ? $fr : $fr . ' / ' . $en;
		}
		return self::with_language( $mode, $string_fn );
	}

	/**
	 * Language used for dates in a mode: "both"/"auto" follow the site locale.
	 *
	 * @param string $mode   Language mode.
	 * @param string $locale Site locale.
	 * @return string fr|en
	 */
	public static function date_lang( $mode, $locale = '' ) {
		if ( 'fr' === $mode || 'en' === $mode ) {
			return $mode;
		}
		return self::normalize_single( '', '' === $locale && function_exists( 'get_locale' ) ? get_locale() : $locale );
	}

	/**
	 * Locale-independent date formatting in French or English. Pure.
	 *
	 * Formats: day, dow, dow_short, mon_short, day_month, date_medium, date_long, month_year, time.
	 *
	 * @param \DateTimeInterface $date   Date.
	 * @param string             $format Format name.
	 * @param string             $lang   fr|en.
	 * @return string
	 */
	public static function date( \DateTimeInterface $date, $format, $lang ) {
		$fr     = 'fr' === $lang;
		$months = $fr
			? array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' )
			: array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' );
		$short  = $fr
			? array( 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.' )
			: array( 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' );
		$days   = $fr
			? array( 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche' )
			: array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
		$dshort = $fr
			? array( 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.' )
			: array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' );

		$d   = (int) $date->format( 'j' );
		$m   = (int) $date->format( 'n' ) - 1;
		$y   = $date->format( 'Y' );
		$dow = (int) $date->format( 'N' ) - 1;

		switch ( $format ) {
			case 'day':
				return (string) $d;
			case 'dow':
				return $days[ $dow ];
			case 'dow_short':
				return $dshort[ $dow ];
			case 'mon_short':
				return $short[ $m ];
			case 'day_month':
				return $fr ? ( 1 === $d ? '1er' : $d ) . ' ' . $months[ $m ] : $months[ $m ] . ' ' . $d;
			case 'date_medium':
				return $fr ? $d . ' ' . $short[ $m ] . ' ' . $y : $short[ $m ] . ' ' . $d . ', ' . $y;
			case 'date_long':
				return $fr ? $days[ $dow ] . ' ' . ( 1 === $d ? '1er' : $d ) . ' ' . $months[ $m ] . ' ' . $y : $days[ $dow ] . ', ' . $months[ $m ] . ' ' . $d . ', ' . $y;
			case 'month_year':
				return $fr ? $months[ $m ] . ' ' . $y : $months[ $m ] . ' ' . $y;
			case 'time':
				$h   = (int) $date->format( 'G' );
				$min = $date->format( 'i' );
				if ( '12' === self::$clock ) {
					return ( 0 === $h % 12 ? 12 : $h % 12 ) . ':' . $min . ' ' . ( $h < 12 ? 'AM' : 'PM' );
				}
				if ( '24' === self::$clock ) {
					return $fr ? $h . ' h ' . $min : $date->format( 'H:i' );
				}
				if ( $fr ) {
					return $h . ' h' . ( '00' === $min ? '' : ' ' . $min );
				}
				return ( 0 === $h % 12 ? 12 : $h % 12 ) . ( '00' === $min ? '' : ':' . $min ) . ' ' . ( $h < 12 ? 'AM' : 'PM' );
		}
		return $date->format( 'Y-m-d' );
	}

	/**
	 * Human time range for an occurrence ("18 h – 20 h", "All day", multi-day ranges).
	 *
	 * @param \DateTimeImmutable $start    Start.
	 * @param \DateTimeImmutable $end      End.
	 * @param bool               $all_day  All day.
	 * @param bool               $hide_end Hide end time.
	 * @param string             $lang     fr|en.
	 * @param string             $all_day_label Translated "All day" label.
	 * @return string
	 */
	public static function time_range( \DateTimeImmutable $start, \DateTimeImmutable $end, $all_day, $hide_end, $lang, $all_day_label ) {
		$multi = $start->format( 'Y-m-d' ) !== $end->format( 'Y-m-d' );
		if ( $all_day ) {
			return $multi
				? self::date( $start, 'day_month', $lang ) . ' – ' . self::date( $end, 'day_month', $lang )
				: $all_day_label;
		}
		if ( $multi ) {
			$from = self::date( $start, 'day_month', $lang ) . ', ' . self::date( $start, 'time', $lang );
			return $hide_end ? $from : $from . ' – ' . self::date( $end, 'day_month', $lang ) . ', ' . self::date( $end, 'time', $lang );
		}
		return $hide_end ? self::date( $start, 'time', $lang ) : self::date( $start, 'time', $lang ) . ' – ' . self::date( $end, 'time', $lang );
	}

	/**
	 * Loads the bundled French catalogue once.
	 *
	 * @return \MO|null
	 */
	private static function french() {
		if ( null === self::$mo_fr ) {
			self::$mo_fr = new \MO();
			// Bundled catalogue (lets an English site show its calendar in French or side by side),
			// then the community language pack from translate.wordpress.org on top when installed.
			$bundled = CEVREG_DIR . 'languages/' . self::DOMAIN . '-fr_FR.mo';
			if ( is_readable( $bundled ) ) {
				self::$mo_fr->import_from_file( $bundled );
			}
			if ( defined( 'WP_LANG_DIR' ) ) {
				foreach ( array( 'fr_FR', 'fr_CA' ) as $locale ) {
					$pack = WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-' . $locale . '.mo';
					if ( is_readable( $pack ) ) {
						$mo = new \MO();
						if ( $mo->import_from_file( $pack ) ) {
							self::$mo_fr->merge_with( $mo );
						}
						break;
					}
				}
			}
		}
		return self::$mo_fr;
	}
}
