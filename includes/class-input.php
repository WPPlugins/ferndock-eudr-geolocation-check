<?php
/**
 * The one reader of what a request carries.
 *
 * @package Ferndock
 */

namespace Ferndock;

defined( 'ABSPATH' ) || exit;

/**
 * Every value Ferndock reads from a request comes through here, cleaned by the filter at
 * the read itself (FILTER_SANITIZE_ or FILTER_VALIDATE_, never a raw read), then sanitized
 * again as its type. Values that only choose what a screen shows need no nonce; a form's
 * values are read only by a handler that checks the form's nonce and the person's
 * capability.
 */
final class Input {

	/**
	 * A value of the screen's address. These values only choose what a screen shows;
	 * nothing is changed by them.
	 *
	 * @param string                    $name Its name in the address.
	 * @param array<string, mixed>|null $from Values standing in for the address, each run
	 *                                        through the same filter (the tests: a command
	 *                                        line request has no address).
	 * @return string '' when it is missing, a list, or empty once cleaned.
	 */
	public static function address_value( $name, $from = null ) {
		if ( is_array( $from ) ) {
			$given = array_key_exists( $name, $from ) ? $from[ $name ] : null;
			$value = null === $given ? null : filter_var( $given, FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_SCALAR );
		} else {
			$value = filter_input( INPUT_GET, $name, FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_SCALAR );
		}
		if ( ! is_string( $value ) ) {
			return '';
		}
		return sanitize_text_field( html_entity_decode( $value, ENT_QUOTES | ENT_HTML401, 'UTF-8' ) );
	}

	/**
	 * A short key of the address: lower-case letters, digits, hyphens and underscores, as
	 * sanitize_key() keeps them.
	 *
	 * @param string                    $name Its name in the address.
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return string
	 */
	public static function address_key( $name, $from = null ) {
		return sanitize_key( self::address_value( $name, $from ) );
	}

	/**
	 * A value a form sent by POST. Read only by a handler that has checked the form's nonce
	 * and the person's capability, or that reads the nonce itself through here.
	 *
	 * @param string                    $name Its name in the form.
	 * @param array<string, mixed>|null $from Values standing in for the form (the tests).
	 * @return string '' when it is missing, a list, or empty once cleaned.
	 */
	public static function form_value( $name, $from = null ) {
		if ( is_array( $from ) ) {
			$given = array_key_exists( $name, $from ) ? $from[ $name ] : null;
			$value = null === $given ? null : filter_var( $given, FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_SCALAR );
		} else {
			$value = filter_input( INPUT_POST, $name, FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_SCALAR );
		}
		if ( ! is_string( $value ) ) {
			return '';
		}
		return sanitize_text_field( html_entity_decode( $value, ENT_QUOTES | ENT_HTML401, 'UTF-8' ) );
	}

	/**
	 * The rows a form sent under one name, by POST: name[<row>][<field>] (WooCommerce
	 * numbers each variation's panel by its row). Each row is read as a list, cleaned by the
	 * filter at the read, its texts turned back into what was typed; a row whose number is
	 * not a whole number and a field that is not a text are left out. Each field is then
	 * cleaned as its type by the handler, which has checked the form's nonce and the
	 * person's capability.
	 *
	 * @param string                    $name Its name in the form (without the brackets).
	 * @param array<string, mixed>|null $from Values standing in for the form (the tests).
	 * @return array<int, array<string, string>>
	 */
	public static function form_rows( $name, $from = null ) {
		if ( is_array( $from ) ) {
			$given = array_key_exists( $name, $from ) && is_array( $from[ $name ] ) ? $from[ $name ] : array();
			$value = filter_var( $given, FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY );
		} else {
			$value = filter_input( INPUT_POST, $name, FILTER_SANITIZE_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY );
		}
		$rows = array();
		foreach ( is_array( $value ) ? $value : array() as $row => $fields ) {
			if ( ! is_array( $fields ) || 1 !== preg_match( '/^[0-9]{1,9}\z/', (string) $row ) ) {
				continue;
			}
			$rows[ (int) $row ] = array();
			foreach ( $fields as $field => $one ) {
				if ( is_string( $field ) && is_string( $one ) ) {
					$rows[ (int) $row ][ $field ] = html_entity_decode( $one, ENT_QUOTES | ENT_HTML401, 'UTF-8' );
				}
			}
		}
		return $rows;
	}
}
