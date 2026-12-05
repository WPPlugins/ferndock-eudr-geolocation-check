<?php
/**
 * Annex I of Regulation (EU) 2023/1115, as amended: the table the plugin carries, loaded
 * and read whole before any answer is given from it.
 *
 * @package Ferndock
 */

namespace Ferndock\Annex;

defined( 'ABSPATH' ) || exit;

/**
 * The table in data/annex-i.json, read from EUR-Lex on the day it names (data/SOURCES.md
 * says from which pages, and data/LICENSE-EUR-LEX.txt how the EU lets it be reused). Each
 * row: a code of 2, 4, 6 or 8 digits, whether the Annex marks it "ex" (only part of it is
 * listed), its commodity, the Annex's own description, what the Annex leaves out of it, the
 * day it applies from and the source it was read from. One row out of its shape and the
 * whole table refuses to load, with the reason: no answer is ever given from a table with
 * a row left out.
 */
final class Annex {

	/**
	 * Where the table is, in the plugin's folder.
	 */
	const FILE = 'data/annex-i.json';

	/**
	 * The seven commodities of the regulation, as the table names them.
	 */
	const COMMODITIES = array( 'cattle', 'cocoa', 'coffee', 'oil palm', 'rubber', 'soya', 'wood' );

	/**
	 * The most characters of one description, one left-out note or one of the EU's dates'
	 * words. The Annex's longest description has 571.
	 */
	const WORDS_MAX = 2000;

	/**
	 * The table once read this request: [ table, reason ].
	 *
	 * @var array{0: array<string, mixed>|null, 1: string}|null
	 */
	private static $read = null;

	/**
	 * The table, or null when it cannot be read (error() says why).
	 *
	 * @return array{read_on: string, consolidated_on: string, sources: string[], dates: array<int, array{day: string, says: string, source: string}>, rows: array<int, array<string, mixed>>}|null
	 */
	public static function table() {
		if ( null === self::$read ) {
			self::$read = self::load();
		}
		return self::$read[0];
	}

	/**
	 * Why the table could not be read ('' when it was).
	 *
	 * @return string
	 */
	public static function error() {
		if ( null === self::$read ) {
			self::$read = self::load();
		}
		return self::$read[1];
	}

	/**
	 * Read the table again on the next call (the tests).
	 *
	 * @return void
	 */
	public static function forget() {
		self::$read = null;
	}

	/**
	 * Read a table file and check it whole.
	 *
	 * @param string|null $path The file (the plugin's own when not given).
	 * @return array{0: array<string, mixed>|null, 1: string} The table and '', or null and the reason.
	 */
	public static function load( $path = null ) {
		$path = null === $path ? FERNDOCK_DIR . self::FILE : (string) $path;
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array( null, __( 'the file data/annex-i.json is missing from the plugin.', 'ferndock-eudr-geolocation-check' ) );
		}
		$data   = wp_json_file_decode( $path, array( 'associative' => true ) );
		$reason = self::check( $data );
		return '' === $reason ? array( $data, '' ) : array( null, $reason );
	}

	/**
	 * What is wrong with a table, '' when nothing is.
	 *
	 * @param mixed $data The table as read.
	 * @return string The first fault found.
	 */
	public static function check( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['rows'] ) ) {
			return __( 'the file is not a table Ferndock can read.', 'ferndock-eudr-geolocation-check' );
		}
		if ( ! isset( $data['version'] ) || 1 !== $data['version'] ) {
			return __( 'the table is of a kind this version of Ferndock does not know.', 'ferndock-eudr-geolocation-check' );
		}
		foreach ( array( 'read_on', 'consolidated_on' ) as $field ) {
			if ( ! isset( $data[ $field ] ) || ! self::is_day( $data[ $field ] ) ) {
				/* translators: %s: the name of the table's field. */
				return sprintf( __( 'the table\'s %s is not a date.', 'ferndock-eudr-geolocation-check' ), $field );
			}
		}
		$sources = isset( $data['sources'] ) ? $data['sources'] : null;
		if ( ! is_array( $sources ) || array() === $sources || array_values( $sources ) !== $sources ) {
			return __( 'the table names no source it was read from.', 'ferndock-eudr-geolocation-check' );
		}
		foreach ( $sources as $source ) {
			if ( ! is_string( $source ) || 1 !== preg_match( '/\A[a-z0-9][a-z0-9-]{0,63}\z/', $source ) ) {
				return __( 'one of the table\'s sources is not a source\'s name.', 'ferndock-eudr-geolocation-check' );
			}
		}
		$dates = isset( $data['dates'] ) ? $data['dates'] : null;
		if ( ! is_array( $dates ) || array_values( $dates ) !== $dates ) {
			return __( 'the table\'s dates are not a list.', 'ferndock-eudr-geolocation-check' );
		}
		foreach ( $dates as $at => $date ) {
			if ( ! is_array( $date ) || ! isset( $date['day'], $date['says'], $date['source'] ) || ! self::is_day( $date['day'] ) || ! self::is_words( $date['says'] ) || ! in_array( $date['source'], $sources, true ) ) {
				/* translators: %d: the date's place in the table's list, from 1. */
				return sprintf( __( 'the table\'s date %d is not a day, its words and its source.', 'ferndock-eudr-geolocation-check' ), $at + 1 );
			}
		}
		$rows = $data['rows'];
		if ( ! is_array( $rows ) || array() === $rows || array_values( $rows ) !== $rows ) {
			return __( 'the table has no rows.', 'ferndock-eudr-geolocation-check' );
		}
		$seen = array();
		foreach ( $rows as $at => $row ) {
			$fault = self::row_fault( $row, $sources );
			if ( '' === $fault && isset( $seen[ $row['code'] ] ) ) {
				$fault = __( 'its code is in the table twice', 'ferndock-eudr-geolocation-check' );
			}
			if ( '' !== $fault ) {
				/* translators: 1: the row's place in the table, from 1, 2: what is wrong with it. */
				return sprintf( __( 'row %1$d of the table: %2$s.', 'ferndock-eudr-geolocation-check' ), $at + 1, $fault );
			}
			$seen[ $row['code'] ] = true;
		}
		return '';
	}

	/**
	 * A day of the table in the site's own date format (26 November 2026).
	 *
	 * @param string $day A day as the table writes it (YYYY-MM-DD).
	 * @return string '' when it is not a day.
	 */
	public static function day( $day ) {
		if ( ! self::is_day( $day ) ) {
			return '';
		}
		$format = get_option( 'date_format' );
		$at     = new \DateTimeImmutable( $day . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
		return (string) wp_date( is_string( $format ) && '' !== $format ? $format : 'j F Y', $at->getTimestamp(), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * What is wrong with one row, '' when nothing is.
	 *
	 * @param mixed    $row     The row.
	 * @param string[] $sources The table's sources.
	 * @return string
	 */
	private static function row_fault( $row, array $sources ) {
		if ( ! is_array( $row ) ) {
			return __( 'it is not a row', 'ferndock-eudr-geolocation-check' );
		}
		if ( ! isset( $row['code'] ) || ! is_string( $row['code'] ) || 1 !== preg_match( '/\A(?:[0-9]{2}){1,4}\z/', $row['code'] ) ) {
			return __( 'its code is not 2, 4, 6 or 8 digits', 'ferndock-eudr-geolocation-check' );
		}
		if ( ! isset( $row['ex'] ) || ! is_bool( $row['ex'] ) ) {
			return __( 'it does not say whether the Annex marks it "ex"', 'ferndock-eudr-geolocation-check' );
		}
		if ( ! isset( $row['commodity'] ) || ! in_array( $row['commodity'], self::COMMODITIES, true ) ) {
			return __( 'its commodity is not one of the seven', 'ferndock-eudr-geolocation-check' );
		}
		if ( ! isset( $row['description'] ) || ! self::is_words( $row['description'] ) ) {
			return __( 'it has no description', 'ferndock-eudr-geolocation-check' );
		}
		$left_out = isset( $row['not_including'] ) ? $row['not_including'] : null;
		if ( ! is_array( $left_out ) || array_values( $left_out ) !== $left_out ) {
			return __( 'what the Annex leaves out of it is not a list', 'ferndock-eudr-geolocation-check' );
		}
		foreach ( $left_out as $words ) {
			if ( ! self::is_words( $words ) ) {
				return __( 'what the Annex leaves out of it is not words', 'ferndock-eudr-geolocation-check' );
			}
		}
		if ( ! isset( $row['applies_from'] ) || ! self::is_day( $row['applies_from'] ) ) {
			return __( 'the day it applies from is not a date', 'ferndock-eudr-geolocation-check' );
		}
		if ( ! isset( $row['source'] ) || ! in_array( $row['source'], $sources, true ) ) {
			return __( 'its source is not one the table names', 'ferndock-eudr-geolocation-check' );
		}
		return '';
	}

	/**
	 * A real day written YYYY-MM-DD.
	 *
	 * @param mixed $day The value.
	 * @return bool
	 */
	private static function is_day( $day ) {
		if ( ! is_string( $day ) || 1 !== preg_match( '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $day, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Words of the Annex or the EU: a text of 1 to WORDS_MAX characters with no tag in it.
	 *
	 * @param mixed $words The value.
	 * @return bool
	 */
	private static function is_words( $words ) {
		if ( ! is_string( $words ) || '' === trim( $words ) || false !== strpbrk( $words, '<>' ) ) {
			return false;
		}
		return mb_strlen( $words, 'UTF-8' ) <= self::WORDS_MAX;
	}
}
