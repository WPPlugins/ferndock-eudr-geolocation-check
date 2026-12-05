<?php
/**
 * The record CSV, and the plot file's download: written straight to the response.
 *
 * @package Ferndock
 */

namespace Ferndock;

defined( 'ABSPATH' ) || exit;

/**
 * The headers, the mark that tells a spreadsheet the file is UTF-8, and one line at a
 * time written straight to the response, each cell made inert first. A product's name and
 * a supplier's name were typed by someone, so a cell a spreadsheet would run as a formula
 * gets a leading apostrophe.
 */
final class Csv {

	/**
	 * The response's headers: a file to save, never kept by a cache.
	 *
	 * @param string $name The file's name, without the date (e.g. "records").
	 * @return void
	 */
	public static function send_headers( $name ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::file_name( $name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * The file's name: ferndock-records-2026-11-27.csv (the day in the shop's own zone).
	 *
	 * @param string $name What it holds.
	 * @return string
	 */
	public static function file_name( $name ) {
		return 'ferndock-' . sanitize_key( $name ) . '-' . wp_date( 'Y-m-d' ) . '.csv';
	}

	/**
	 * The response as a stream (php://output), or false.
	 *
	 * @return resource|false
	 */
	public static function open() {
		return fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the response itself, never a file.
	}

	/**
	 * Close the response's stream.
	 *
	 * @param resource $stream The stream.
	 * @return void
	 */
	public static function close( $stream ) {
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the response itself, never a file.
	}

	/**
	 * The mark that tells a spreadsheet the file is UTF-8 (Excel opens it right).
	 *
	 * @param resource $stream Where it goes.
	 * @return void
	 */
	public static function bom( $stream ) {
		fwrite( $stream, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- the response or a stream in memory, never a file.
	}

	/**
	 * Text written to the stream as it is (a plot file sent back unchanged).
	 *
	 * @param resource $stream Where it goes.
	 * @param string   $text   The bytes.
	 * @return void
	 */
	public static function write( $stream, $text ) {
		fwrite( $stream, (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- the response itself, never a file.
	}

	/**
	 * One line of the file, each cell made inert first.
	 *
	 * @param resource               $stream Where it goes.
	 * @param array<int, int|string> $cells  The cells.
	 * @return void
	 */
	public static function row( $stream, array $cells ) {
		fputcsv( $stream, array_map( array( self::class, 'csv_cell' ), array_values( $cells ) ), ',', '"', '' );
	}

	/**
	 * A cell a spreadsheet opens as plain text: one that starts with = + - @ a tab or a
	 * carriage return, or with those after spaces, gets a leading apostrophe.
	 *
	 * @param mixed $value The value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' === $value ) {
			return '';
		}
		$first = ltrim( $value, "\t\r\n " );
		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) || ( '' !== $first && in_array( $first[0], array( '=', '+', '-', '@' ), true ) ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
