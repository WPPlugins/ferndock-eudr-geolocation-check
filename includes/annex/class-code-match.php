<?php
/**
 * An HS code read against Annex I: listed, partly listed, not listed, or no code.
 *
 * @package Ferndock
 */

namespace Ferndock\Annex;

defined( 'ABSPATH' ) || exit;

/**
 * The answer for one HS code, from the table Ferndock carries (Annex). The code is read as
 * digits only (its spaces and dots left out; anything else, or fewer than 4 or more than
 * 14 digits, is no code). The longest Annex entry the code starts with answers: `listed`,
 * or `partly` when the Annex marks that entry "ex" (only part of it is listed: the
 * Annex's own description says which). A code no entry covers, but that entries of the
 * Annex start with (a heading of 4 digits whose subheadings are listed), is `partly` too,
 * with those entries. Anything else is `not_listed`. The answer is a fact with the table's
 * date and source, never advice: whether the regulation applies to a shop is not
 * Ferndock's to say. (Named Code_Match: a class called Match cannot be written in PHP 8.)
 */
final class Code_Match {

	/**
	 * The answers, in the order the Products list and the Overview show them.
	 */
	const LISTED     = 'listed';
	const PARTLY     = 'partly';
	const NOT_LISTED = 'not_listed';
	const NO_CODE    = 'no_code';
	const STATES     = array( self::LISTED, self::PARTLY, self::NOT_LISTED, self::NO_CODE );

	/**
	 * The table could not be read: no answer is given.
	 */
	const NO_TABLE = 'no_table';

	/**
	 * The fewest and the most digits of a code read against the table: a heading has 4,
	 * WooCommerce's own commodity code up to 14.
	 */
	const DIGITS_MIN = 4;
	const DIGITS_MAX = 14;

	/**
	 * The answer for one code.
	 *
	 * @param mixed                     $code  The HS code (a product's record keeps digits only).
	 * @param array<string, mixed>|null $table A table standing in for the plugin's (the tests).
	 * @return array{state: string, code: string, rows: array<int, array<string, mixed>>, read_on: string, later: string}
	 *         rows: the Annex entries that answer, by code; later: the first day any entry of
	 *         the table applies from, so an entry that applies from a later day says so.
	 */
	public static function answer( $code, $table = null ) {
		$table  = null === $table ? Annex::table() : $table;
		$digits = self::digits( $code );
		$out    = array(
			'state'   => self::NO_CODE,
			'code'    => $digits,
			'rows'    => array(),
			'read_on' => is_array( $table ) && isset( $table['read_on'] ) ? (string) $table['read_on'] : '',
			'later'   => '',
		);
		// The plugin's own table is checked once, as it loads; one handed in is checked here.
		if ( ! is_array( $table ) || ( func_num_args() > 1 && null !== func_get_arg( 1 ) && '' !== Annex::check( $table ) ) ) {
			$out['state'] = self::NO_TABLE;
			return $out;
		}
		$out['later'] = self::first_day( $table['rows'] );
		if ( '' === $digits ) {
			return $out;
		}
		$covers = null;
		$under  = array();
		foreach ( $table['rows'] as $row ) {
			$entry = (string) $row['code'];
			if ( 0 === strpos( $digits, $entry ) ) {
				if ( null === $covers || strlen( $entry ) > strlen( (string) $covers['code'] ) ) {
					$covers = $row;
				}
			} elseif ( 0 === strpos( $entry, $digits ) ) {
				$under[ $entry ] = $row;
			}
		}
		if ( null !== $covers ) {
			$out['state'] = $covers['ex'] ? self::PARTLY : self::LISTED;
			$out['rows']  = array( $covers );
		} elseif ( array() !== $under ) {
			ksort( $under, SORT_STRING );
			$out['state'] = self::PARTLY;
			$out['rows']  = array_values( $under );
		} else {
			$out['state'] = self::NOT_LISTED;
		}
		return $out;
	}

	/**
	 * A code as digits only: '' when it is not DIGITS_MIN to DIGITS_MAX digits once its
	 * spaces and dots are left out (the same spaces, of any width, and invisible joiners the
	 * product box leaves out).
	 *
	 * @param mixed $code The code.
	 * @return string
	 */
	public static function digits( $code ) {
		if ( ! is_scalar( $code ) || is_bool( $code ) ) {
			return '';
		}
		$folded = preg_replace( '/[\s.\x{00A0}\x{2007}\x{202F}\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]+/u', '', (string) $code );
		if ( ! is_string( $folded ) || 1 !== preg_match( '/\A[0-9]{' . self::DIGITS_MIN . ',' . self::DIGITS_MAX . '}\z/', $folded ) ) {
			return '';
		}
		return $folded;
	}

	/**
	 * The answer as one sentence: a fact, with the table's date.
	 *
	 * @param array<string, mixed> $answer What answer() gave.
	 * @return string
	 */
	public static function sentence( array $answer ) {
		$state = isset( $answer['state'] ) ? (string) $answer['state'] : self::NO_TABLE;
		$code  = isset( $answer['code'] ) ? (string) $answer['code'] : '';
		$day   = Annex::day( isset( $answer['read_on'] ) ? (string) $answer['read_on'] : '' );
		$rows  = isset( $answer['rows'] ) && is_array( $answer['rows'] ) ? $answer['rows'] : array();
		if ( self::NO_TABLE === $state ) {
			/* translators: %s: why the table could not be read. */
			return sprintf( __( 'Ferndock\'s Annex I table could not be read, so no answer is given: %s', 'ferndock-eudr-geolocation-check' ), Annex::error() );
		}
		if ( self::NO_CODE === $state ) {
			return __( 'No HS code yet. With one, Ferndock says whether Annex I of Regulation (EU) 2023/1115, as amended, lists it.', 'ferndock-eudr-geolocation-check' );
		}
		if ( self::LISTED === $state ) {
			/* translators: 1: the product's HS code, 2: the day the table was read. */
			return sprintf( __( 'Its HS code %1$s is listed in Annex I of Regulation (EU) 2023/1115, as amended (table checked on %2$s).', 'ferndock-eudr-geolocation-check' ), $code, $day );
		}
		if ( self::PARTLY === $state && 1 === count( $rows ) && 0 === strpos( $code, (string) $rows[0]['code'] ) ) {
			/* translators: 1: the product's HS code, 2: the Annex's entry, 3: the day the table was read. */
			return sprintf( __( 'Its HS code %1$s is partly listed in Annex I of Regulation (EU) 2023/1115, as amended: the Annex lists only part of %2$s (marked "ex") (table checked on %3$s). Read the Annex\'s description:', 'ferndock-eudr-geolocation-check' ), $code, (string) $rows[0]['code'], $day );
		}
		if ( self::PARTLY === $state ) {
			/* translators: 1: the product's HS code, 2: the Annex's entries under it, 3: the day the table was read. */
			return sprintf( __( 'Its HS code %1$s is partly listed in Annex I of Regulation (EU) 2023/1115, as amended: the Annex lists %2$s, under it (table checked on %3$s). Read the Annex\'s description:', 'ferndock-eudr-geolocation-check' ), $code, implode( ', ', wp_list_pluck( $rows, 'code' ) ), $day );
		}
		/* translators: 1: the product's HS code, 2: the day the table was read. */
		return sprintf( __( 'Its HS code %1$s is not listed in Annex I of Regulation (EU) 2023/1115, as amended (table checked on %2$s).', 'ferndock-eudr-geolocation-check' ), $code, $day );
	}

	/**
	 * One Annex entry in words: its code, the Annex's description, what the Annex leaves out
	 * of it, and the day it applies from when that is later than the table's first.
	 *
	 * @param array<string, mixed> $row   The entry.
	 * @param string               $later The table's first day (answer()'s `later`).
	 * @return string
	 */
	public static function entry( array $row, $later = '' ) {
		$ex    = ! empty( $row['ex'] ) ? 'ex ' : '';
		$words = $ex . (string) $row['code'] . ' — ' . (string) $row['description'];
		$left  = isset( $row['not_including'] ) && is_array( $row['not_including'] ) ? $row['not_including'] : array();
		foreach ( $left as $note ) {
			$words .= ' (' . (string) $note . ')';
		}
		$from = isset( $row['applies_from'] ) ? (string) $row['applies_from'] : '';
		if ( '' !== $later && '' !== $from && strcmp( $from, $later ) > 0 ) {
			/* translators: %s: the day the entry applies from. */
			$words .= ' ' . sprintf( __( '— this entry applies from %s.', 'ferndock-eudr-geolocation-check' ), Annex::day( $from ) );
		}
		return $words;
	}

	/**
	 * An answer's short name, as the Products list shows it.
	 *
	 * @param string $state The answer.
	 * @return string
	 */
	public static function label( $state ) {
		if ( self::LISTED === $state ) {
			return __( 'Listed', 'ferndock-eudr-geolocation-check' );
		}
		if ( self::PARTLY === $state ) {
			return __( 'Partly listed', 'ferndock-eudr-geolocation-check' );
		}
		if ( self::NOT_LISTED === $state ) {
			return __( 'Not listed', 'ferndock-eudr-geolocation-check' );
		}
		if ( self::NO_CODE === $state ) {
			return __( 'No HS code', 'ferndock-eudr-geolocation-check' );
		}
		return __( 'No answer', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * The answer, in the product box and in a variation's panel: the sentence and, under it,
	 * the Annex's entries that answer.
	 *
	 * @param array<string, mixed> $answer What answer() gave.
	 * @param string               $wrap   Each paragraph's class (WooCommerce's own, so it lines up with the fields).
	 * @return void
	 */
	public static function show( array $answer, $wrap = 'form-field' ) {
		$state = isset( $answer['state'] ) ? (string) $answer['state'] : self::NO_TABLE;
		$later = isset( $answer['later'] ) ? (string) $answer['later'] : '';
		echo '<div class="ferndock-annex" data-ferndock="annex" data-ferndock-annex="' . esc_attr( $state ) . '">';
		echo '<p class="' . esc_attr( $wrap ) . '"><strong>' . esc_html__( 'Annex I:', 'ferndock-eudr-geolocation-check' ) . '</strong> ' . esc_html( self::sentence( $answer ) ) . '</p>';
		$rows = isset( $answer['rows'] ) && is_array( $answer['rows'] ) ? $answer['rows'] : array();
		foreach ( $rows as $row ) {
			echo '<p class="' . esc_attr( $wrap . ' ferndock-annex__entry' ) . '" data-ferndock-entry="' . esc_attr( (string) $row['code'] ) . '">' . esc_html( self::entry( $row, $later ) ) . '</p>';
		}
		if ( self::NO_TABLE !== $state ) {
			// Never WooCommerce's .description: in its product panel that class draws a paragraph
			// inline, and the source's second line ran under the field labels.
			echo '<p class="' . esc_attr( $wrap . ' ferndock-annex__source' ) . '">' . esc_html__( 'From EUR-Lex: Annex I of Regulation (EU) 2023/1115, as amended. A fact about the code, not advice: whether the regulation applies to your shop is not something Ferndock decides.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The first day any entry applies from.
	 *
	 * @param array<int, array<string, mixed>> $rows The table's rows.
	 * @return string
	 */
	private static function first_day( array $rows ) {
		$first = '';
		foreach ( $rows as $row ) {
			$from = isset( $row['applies_from'] ) ? (string) $row['applies_from'] : '';
			if ( '' !== $from && ( '' === $first || strcmp( $from, $first ) < 0 ) ) {
				$first = $from;
			}
		}
		return $first;
	}
}
