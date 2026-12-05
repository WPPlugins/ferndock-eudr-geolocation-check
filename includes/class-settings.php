<?php
/**
 * The owner's choices, kept in one option of ours that is not loaded on every page, the
 * defaults filled in on read.
 *
 * @package Ferndock
 */

namespace Ferndock;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class Settings {

	/**
	 * The one settings option, kept out of the options WordPress loads at once.
	 */
	const OPTION = 'ferndock_settings';

	/**
	 * What a new shop starts with (ground rule 13): the statement numbers in the order
	 * e-mail, and every record kept when Ferndock is deleted.
	 *
	 * @return array{email_line: bool, remove_records: bool}
	 */
	public static function defaults() {
		return array(
			'email_line'     => true,
			'remove_records' => false,
		);
	}

	/**
	 * The settings, each one read as its type, the defaults filled in for anything missing
	 * or damaged (a list where a tick belongs, a stored value that is not a list at all).
	 *
	 * @return array{email_line: bool, remove_records: bool}
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = self::defaults();
		foreach ( array_keys( $out ) as $key ) {
			if ( array_key_exists( $key, $saved ) ) {
				$out[ $key ] = self::tick( $saved[ $key ], $out[ $key ] );
			}
		}
		return $out;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Its name.
	 * @return bool|null Null for a name Ferndock does not keep.
	 */
	public static function value( $key ) {
		$all = self::get();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Change the settings named in $changes, keep the rest, and store them in the one
	 * option, never loaded on every page.
	 *
	 * @param array<string, mixed> $changes Setting name => its new value.
	 * @return array{email_line: bool, remove_records: bool} The settings as stored.
	 */
	public static function update( array $changes ) {
		$out = self::get();
		foreach ( array_keys( $out ) as $key ) {
			if ( array_key_exists( $key, $changes ) ) {
				$out[ $key ] = self::tick( $changes[ $key ], $out[ $key ] );
			}
		}
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/**
	 * A tick read as a tick: true, or the 1, "1", "on" or "yes" a form sends, is on; false,
	 * 0, "0", "" or "off" is off; anything else (a list, a word) keeps what it was.
	 *
	 * @param mixed $value    The value given.
	 * @param bool  $fallback What it was.
	 * @return bool
	 */
	private static function tick( $value, $fallback ) {
		if ( in_array( $value, array( true, 1, '1', 'on', 'yes' ), true ) ) {
			return true;
		}
		if ( in_array( $value, array( false, 0, '0', '', 'off', 'no' ), true ) ) {
			return false;
		}
		return (bool) $fallback;
	}
}
