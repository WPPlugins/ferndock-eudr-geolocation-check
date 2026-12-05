<?php
/**
 * The Record CSV tab: every order line's copy of its product's record for the dates
 * chosen, and the suppliers, each as a CSV a spreadsheet opens.
 *
 * @package Ferndock
 */

namespace Ferndock\Admin;

use Ferndock\Annex\Code_Match;
use Ferndock\Csv;
use Ferndock\Input;
use Ferndock\Orders\Snapshot;
use Ferndock\Plots\Plot_File;
use Ferndock\Products\Fields;
use Ferndock\Products\Supplier;
use Ferndock\Products\Supplier_Box;

defined( 'ABSPATH' ) || exit;

/**
 * The tab says how many order lines keep a copy of their product's record (Snapshot) in
 * the dates chosen and offers them as files of at most FERNDOCK_CSV_MAX_ROWS lines each,
 * every file named with the lines it holds, so the count of the rest is on the screen
 * before anything is downloaded. Both come from one grouped count of WooCommerce's own
 * order-line tables, joined to where the shop keeps its orders (its own order tables, or
 * the posts table while those are off): the lines counted in ranges of order numbers, each
 * file made of whole ranges (parts()). A file's address carries where it starts and where
 * it ends (span()), so each file reads its own lines from its first, never the lines before
 * it: BATCH lines at a time, each read after the last line written, each batch's orders
 * through WooCommerce's own order API, written as they are read, nothing held. The
 * suppliers' files are cut the same way, by the suppliers' numbers. Each file is streamed
 * through admin-post.php, behind a nonce of its own and the right to run the shop. Every
 * cell is made inert for a spreadsheet (Csv::csv_cell()), and the file starts with the mark
 * that tells a spreadsheet it is UTF-8.
 */
final class Record_Csv {

	/**
	 * The order lines' file: admin-post.php's action and its nonce's.
	 */
	const ACTION = 'ferndock_record_csv';

	/**
	 * The suppliers' file: admin-post.php's action and its nonce's.
	 */
	const SUPPLIERS_ACTION = 'ferndock_suppliers_csv';

	/**
	 * Order lines read at a time, and suppliers written before what was read is let go.
	 */
	const BATCH = 200;

	/**
	 * A draft the Checkout block keeps while the shopper fills in the form is no order yet.
	 */
	const NOT_ORDERS = array( 'wc-checkout-draft' );

	/**
	 * How many ranges of numbers one grouped count cuts the numbers into, at most: a file is
	 * made of whole ranges, and a range holding more than a file is counted again in narrower
	 * ranges (cut()).
	 */
	const RANGES = 2000;

	/**
	 * The suppliers a suppliers' file lists: every status but the bin's.
	 */
	const SUPPLIER_STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/**
	 * Hook the two files in.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false === has_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) ) ) {
			add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
			add_action( 'admin_post_' . self::SUPPLIERS_ACTION, array( self::class, 'handle_suppliers' ) );
		}
	}

	/**
	 * The tab's title.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Record CSV', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * The most lines a file holds.
	 *
	 * @param int|null $cap A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return int
	 */
	public static function cap( $cap = null ) {
		return max( 1, null === $cap ? (int) FERNDOCK_CSV_MAX_ROWS : (int) $cap );
	}

	/**
	 * The tab.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @param int|null                  $cap  A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return void
	 */
	public static function render( $from = null, $cap = null ) {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		$dates = self::dates( $from );
		$cap   = self::cap( $cap );
		echo '<h2>' . esc_html( self::title() ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One line for each order line that keeps its product\'s record, as it was on the day of the sale: the order\'s date and number, the product, its SKU, its HS code, what Annex I said of it, the quantity, the supplier and its country, and the statement\'s reference and verification numbers.', 'ferndock-eudr-geolocation-check' ) . '</p>';

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ferndock-dates" data-ferndock="records-dates">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::PAGE ) . '">';
		echo '<input type="hidden" name="tab" value="records">';
		echo '<p class="ferndock-dates__row">';
		echo '<span class="ferndock-dates__day"><label for="ferndock-from">' . esc_html__( 'From', 'ferndock-eudr-geolocation-check' ) . '</label> ';
		echo '<input type="date" id="ferndock-from" name="from" value="' . esc_attr( $dates['from'] ) . '"></span> ';
		echo '<span class="ferndock-dates__day"><label for="ferndock-to">' . esc_html__( 'To', 'ferndock-eudr-geolocation-check' ) . '</label> ';
		echo '<input type="date" id="ferndock-to" name="to" value="' . esc_attr( $dates['to'] ) . '"></span> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Show', 'ferndock-eudr-geolocation-check' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Leave both days empty for every order.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		echo '</form>';

		$parts = self::parts( $dates, $cap );
		$total = (int) array_sum( array_column( $parts, 'lines' ) );
		echo '<p data-ferndock="records-count">' . esc_html( self::count_words( $total, $dates, $cap, array() === $parts ? 0 : $parts[0]['lines'] ) ) . '</p>';
		if ( $total > 0 ) {
			echo '<p class="ferndock-files" data-ferndock="records-files">';
			$first = 1;
			foreach ( $parts as $i => $one ) {
				$part  = $i + 1;
				$last  = $first + $one['lines'] - 1;
				$words = 1 === count( $parts )
					? __( 'Download the CSV', 'ferndock-eudr-geolocation-check' )
					/* translators: 1: the file's number, 2: its first line, 3: its last line. */
					: sprintf( __( 'File %1$s: lines %2$s to %3$s', 'ferndock-eudr-geolocation-check' ), number_format_i18n( $part ), number_format_i18n( $first ), number_format_i18n( $last ) );
				echo '<a class="button" href="' . esc_url( self::url( $dates, $part, $one['span'] ) ) . '" data-ferndock-part="' . esc_attr( (string) $part ) . '">' . esc_html( $words ) . '</a> ';
				$first = $last + 1;
			}
			echo '</p>';
		}

		echo '<h3>' . esc_html__( 'Suppliers', 'ferndock-eudr-geolocation-check' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'One line for each supplier: its name, its country of production, its contact, and the date and result of the plot file check.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		$suppliers = Supplier::count();
		if ( 0 === $suppliers ) {
			echo '<p data-ferndock="suppliers-count">' . esc_html__( 'No supplier yet.', 'ferndock-eudr-geolocation-check' ) . '</p>';
			return;
		}
		/* translators: %s: how many suppliers the shop keeps. */
		echo '<p data-ferndock="suppliers-count">' . esc_html( sprintf( _n( '%s supplier.', '%s suppliers.', $suppliers, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $suppliers ) ) ) . '</p>';
		echo '<p class="ferndock-files" data-ferndock="suppliers-files">';
		$parts = self::supplier_parts( $cap );
		$first = 1;
		foreach ( $parts as $i => $one ) {
			$part  = $i + 1;
			$last  = $first + $one['lines'] - 1;
			$words = 1 === count( $parts )
				? __( 'Download the suppliers CSV', 'ferndock-eudr-geolocation-check' )
				/* translators: 1: the file's number, 2: its first line, 3: its last line. */
				: sprintf( __( 'Suppliers file %1$s: lines %2$s to %3$s', 'ferndock-eudr-geolocation-check' ), number_format_i18n( $part ), number_format_i18n( $first ), number_format_i18n( $last ) );
			echo '<a class="button" href="' . esc_url( self::suppliers_url( $part, $one['span'] ) ) . '" data-ferndock-part="' . esc_attr( (string) $part ) . '">' . esc_html( $words ) . '</a> ';
			$first = $last + 1;
		}
		echo '</p>';
	}

	/**
	 * What the count line says: how many order lines, in which dates, and how they are split.
	 *
	 * @param int                             $total How many order lines keep a copy.
	 * @param array{from: string, to: string} $dates dates().
	 * @param int                             $cap   The most lines a file holds.
	 * @param int|null                        $first How many lines the first file holds (parts(); the most a file holds when not given).
	 * @return string
	 */
	public static function count_words( $total, array $dates, $cap, $first = null ) {
		$when = self::when_words( $dates );
		if ( 0 === $total ) {
			return '' === $when
				? __( 'No order line keeps a product\'s record yet.', 'ferndock-eudr-geolocation-check' )
				/* translators: %s: the dates chosen, in words. */
				: sprintf( __( 'No order line %s keeps a product\'s record.', 'ferndock-eudr-geolocation-check' ), $when );
		}
		$words = '' === $when
			/* translators: %s: how many order lines. */
			? sprintf( _n( '%s order line keeps its product\'s record.', '%s order lines keep their product\'s record.', $total, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $total ) )
			/* translators: 1: how many order lines, 2: the dates chosen, in words. */
			: sprintf( _n( '%1$s order line %2$s keeps its product\'s record.', '%1$s order lines %2$s keep their product\'s record.', $total, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $total ), $when );
		if ( $total <= $cap ) {
			return $words;
		}
		$first = null === $first ? $cap : max( 1, min( (int) $first, $cap ) );
		$rest  = $total - $first;
		/* translators: 1: the most order lines a file holds, 2: the first file's last line, 3: how many are left for the next files. */
		return $words . ' ' . sprintf( _n( 'Each file holds up to %1$s order lines: the first file has lines 1 to %2$s, and %3$s line is left for the next file.', 'Each file holds up to %1$s order lines: the first file has lines 1 to %2$s, and %3$s lines are left for the next files.', $rest, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $cap ), number_format_i18n( $first ), number_format_i18n( $rest ) );
	}

	/**
	 * The dates chosen, in words: '' for none.
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @return string
	 */
	private static function when_words( array $dates ) {
		$format = get_option( 'date_format' );
		$day    = static function ( $value ) use ( $format ) {
			return wp_date( $format, \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() )->getTimestamp() );
		};
		if ( '' !== $dates['from'] && '' !== $dates['to'] ) {
			/* translators: 1: the first day, 2: the last day. */
			return sprintf( __( 'from %1$s to %2$s', 'ferndock-eudr-geolocation-check' ), $day( $dates['from'] ), $day( $dates['to'] ) );
		}
		if ( '' !== $dates['from'] ) {
			/* translators: %s: the first day. */
			return sprintf( __( 'from %s on', 'ferndock-eudr-geolocation-check' ), $day( $dates['from'] ) );
		}
		if ( '' !== $dates['to'] ) {
			/* translators: %s: the last day. */
			return sprintf( __( 'up to %s', 'ferndock-eudr-geolocation-check' ), $day( $dates['to'] ) );
		}
		return '';
	}

	/**
	 * The days the address asks for, each '' when it is not a real day; the later one second
	 * when they were given the wrong way round.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return array{from: string, to: string}
	 */
	public static function dates( $from = null ) {
		$first = self::day( Input::address_value( 'from', $from ) );
		$last  = self::day( Input::address_value( 'to', $from ) );
		if ( '' !== $first && '' !== $last && $first > $last ) {
			list( $first, $last ) = array( $last, $first );
		}
		return array(
			'from' => $first,
			'to'   => $last,
		);
	}

	/**
	 * A day as the date field sends it (YYYY-MM-DD), '' when it is not a real day.
	 *
	 * @param string $value What was sent.
	 * @return string
	 */
	public static function day( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value ) ) {
			return '';
		}
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		return false !== $day && $day->format( 'Y-m-d' ) === $value && $value < '9999-12-31' ? $value : '';
	}

	/**
	 * Where the shop keeps its orders, as WooCommerce reads them: its own order tables, or the
	 * posts table while those are off. The table, its number, type, status and date columns
	 * (the date in UTC, the column WooCommerce's own date query reads).
	 *
	 * @return array{0: string, 1: string, 2: string, 3: string, 4: string}
	 */
	public static function order_table() {
		global $wpdb;
		$util = '\Automattic\WooCommerce\Utilities\OrderUtil';
		if ( class_exists( $util ) && method_exists( $util, 'custom_orders_table_usage_is_enabled' ) && $util::custom_orders_table_usage_is_enabled() ) {
			return array( $util::get_table_for_orders(), 'id', 'type', 'status', 'date_created_gmt' );
		}
		return array( $wpdb->posts, 'ID', 'post_type', 'post_status', 'post_date_gmt' );
	}

	/**
	 * What the order-line reads ask of an order: the kinds WooCommerce counts as orders (its
	 * query's own default lists refunds too), every status of WooCommerce's but its drafts
	 * (the bin is none), and the dates (each day from its start to its end in the shop's own
	 * time zone, in UTC: from, to, and whether each is set).
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @return array{types: string[], statuses: string[], from: string, to: string, has_from: int, has_to: int}
	 */
	public static function order_terms( array $dates ) {
		$zone  = wp_timezone();
		$start = '' === $dates['from'] ? 0 : \DateTimeImmutable::createFromFormat( '!Y-m-d', $dates['from'], $zone )->getTimestamp();
		$end   = '' === $dates['to'] ? 0 : \DateTimeImmutable::createFromFormat( '!Y-m-d', $dates['to'], $zone )->modify( '+1 day' )->getTimestamp() - 1;
		$types = array_values( array_filter( array_map( 'strval', (array) wc_get_order_types( 'order-count' ) ) ) );
		$stats = array_values( array_diff( array_map( 'strval', array_keys( wc_get_order_statuses() ) ), self::NOT_ORDERS ) );
		return array(
			'types'    => array() === $types ? array( '' ) : $types,
			'statuses' => array() === $stats ? array( '' ) : $stats,
			'from'     => gmdate( 'Y-m-d H:i:s', $start ),
			'to'       => gmdate( 'Y-m-d H:i:s', $end ),
			'has_from' => '' === $dates['from'] ? 0 : 1,
			'has_to'   => '' === $dates['to'] ? 0 : 1,
		);
	}

	/**
	 * How many order lines in the dates keep a copy: the lines of every file (parts()), one
	 * grouped count.
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @return int
	 */
	public static function count_lines( array $dates ) {
		return (int) array_sum( array_column( self::parts( $dates ), 'lines' ) );
	}

	/**
	 * The order lines' files for the dates, in order: each one's span (where it starts and
	 * ends: its first order and line, its last order and line, a line of 0 meaning the
	 * order's first or last) and how many lines it holds, at most $cap. The lines are
	 * counted, never read: one grouped count in ranges of order numbers (line_ranges()),
	 * from the lowest order number of WooCommerce's order lines to the highest (read from
	 * the table's index); a range holding more than a file is counted again in narrower
	 * ranges, and one order holding more by its lines (cut()); each file is as many whole
	 * ranges as it holds, in order (pack()). An order made after the count is in no file until
	 * the tab is read again.
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @param int|null                        $cap   A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return array<int, array{span: int[], lines: int}>
	 */
	public static function parts( array $dates, $cap = null ) {
		global $wpdb;
		$cap = self::cap( $cap );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lowest and highest order number of WooCommerce's order lines, read from the table's index.
		$ends = $wpdb->get_row( $wpdb->prepare( 'SELECT MIN( order_id ), MAX( order_id ) FROM %i', $wpdb->prefix . 'woocommerce_order_items' ), ARRAY_N );
		if ( ! is_array( $ends ) || null === $ends[0] ) {
			return array();
		}
		$by_orders = static function ( $lo, $hi, $width ) use ( $dates ) {
			return self::line_ranges( $dates, 0, $lo, $hi, $width );
		};

		$pieces = array();
		foreach ( self::cut( $by_orders, (int) $ends[0], (int) $ends[1], $cap ) as $range ) {
			if ( $range[2] <= $cap ) {
				$pieces[] = array( array( $range[0], 0 ), array( $range[1], 0 ), $range[2] );
				continue;
			}
			// One order with more lines than a file holds: its lines counted by their numbers.
			$order    = $range[0];
			$by_lines = static function ( $lo, $hi, $width ) use ( $dates, $order ) {
				return self::line_ranges( $dates, $order, $lo, $hi, $width );
			};
			foreach ( self::cut( $by_lines, 1, PHP_INT_MAX, $cap ) as $lines ) {
				$pieces[] = array( array( $order, $lines[0] ), array( $order, $lines[1] ), $lines[2] );
			}
		}
		return self::pack( $pieces, $cap );
	}

	/**
	 * The order lines in the dates that keep a copy, counted in ranges of $width order numbers
	 * from $lo to $hi (or, given an order, that order's lines in ranges of $width line
	 * numbers): each range's count, first number and last, in order (in_order()), a range
	 * with none left out. One grouped count of every line from $lo to $hi, so the copies are matched in one
	 * pass (the database's own choice for the range: every copy at once over a wide range,
	 * each line's own over a narrow one); a file's batch, which wants only its next lines,
	 * looks each line's copy up by the line (next_lines()).
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @param int                             $order 0 — the orders; an order — its lines.
	 * @param int                             $lo    The first number.
	 * @param int                             $hi    The last.
	 * @param int                             $width How many numbers a range spans.
	 * @return array<int, array{0: int, 1: int, 2: int}>
	 */
	private static function line_ranges( array $dates, $order, $lo, $hi, $width ) {
		global $wpdb;
		$terms = self::order_terms( $dates );

		list( $table, $id, $type, $status, $date ) = self::order_table();

		$where = array_merge( array( $wpdb->prefix . 'woocommerce_order_items', $table, $id, 'line_item', $wpdb->prefix . 'woocommerce_order_itemmeta', Snapshot::HS_CODE, $type ), $terms['types'], array( $status ), $terms['statuses'], array( $terms['has_from'], $date, $terms['from'], $terms['has_to'], $date, $terms['to'] ) );
		if ( 0 === (int) $order ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the Record CSV tab's grouped count of the order lines that keep a copy in the dates, in ranges of order numbers.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ( i.order_id - %d ) DIV %d AS r, COUNT( * ), MIN( i.order_id ), MAX( i.order_id ) FROM %i i INNER JOIN %i o ON o.%i = i.order_id WHERE i.order_item_type = %s AND EXISTS ( SELECT 1 FROM %i m WHERE m.order_item_id = i.order_item_id AND m.meta_key = %s ) AND o.%i IN (' . implode( ',', array_fill( 0, count( $terms['types'] ), '%s' ) ) . ') AND o.%i IN (' . implode( ',', array_fill( 0, count( $terms['statuses'] ), '%s' ) ) . ') AND ( 0 = %d OR o.%i >= %s ) AND ( 0 = %d OR o.%i <= %s ) AND i.order_id BETWEEN %d AND %d GROUP BY r ORDER BY NULL', array_merge( array( (int) $lo, max( 1, (int) $width ) ), $where, array( (int) $lo, (int) $hi ) ) ), ARRAY_N );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one order with more lines than a file holds: its lines that keep a copy, counted in ranges of their numbers.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ( i.order_item_id - %d ) DIV %d AS r, COUNT( * ), MIN( i.order_item_id ), MAX( i.order_item_id ) FROM %i i INNER JOIN %i o ON o.%i = i.order_id WHERE i.order_item_type = %s AND EXISTS ( SELECT 1 FROM %i m WHERE m.order_item_id = i.order_item_id AND m.meta_key = %s ) AND o.%i IN (' . implode( ',', array_fill( 0, count( $terms['types'] ), '%s' ) ) . ') AND o.%i IN (' . implode( ',', array_fill( 0, count( $terms['statuses'] ), '%s' ) ) . ') AND ( 0 = %d OR o.%i >= %s ) AND ( 0 = %d OR o.%i <= %s ) AND i.order_id = %d AND i.order_item_id BETWEEN %d AND %d GROUP BY r ORDER BY NULL', array_merge( array( (int) $lo, max( 1, (int) $width ) ), $where, array( (int) $order, (int) $lo, (int) $hi ) ) ), ARRAY_N );
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( (int) $row[1], (int) $row[2], (int) $row[3] );
		}
		return self::in_order( $out );
	}

	/**
	 * Ranges counted by a grouped count, put in order of their first number: the database
	 * groups them without sorting (ORDER BY NULL: a sort there cost the count about a fifth of
	 * its time at 100,000 lines), and the ranges never overlap.
	 *
	 * @param array<int, array{0: int, 1: int, 2: int}> $ranges Each range's count, first number and last.
	 * @return array<int, array{0: int, 1: int, 2: int}>
	 */
	private static function in_order( array $ranges ) {
		usort(
			$ranges,
			static function ( $a, $b ) {
				return $a[1] <=> $b[1];
			}
		);
		return $ranges;
	}

	/**
	 * The numbers from $lo to $hi in pieces of at most $cap rows, in order: each piece's first
	 * number, last number and rows. $count counts the rows in ranges of a width that makes at
	 * most RANGES of them; a range of more than $cap rows is counted again in narrower ranges,
	 * down to one number, which stays whole however many rows it holds.
	 *
	 * @param callable $count Given the first number, the last and a width: each range's rows, first number and last.
	 * @param int      $lo    The first number.
	 * @param int      $hi    The last.
	 * @param int      $cap   The most rows a piece holds.
	 * @return array<int, array{0: int, 1: int, 2: int}>
	 */
	private static function cut( callable $count, $lo, $hi, $cap ) {
		$out = array();
		foreach ( (array) call_user_func( $count, $lo, $hi, intdiv( $hi - $lo, self::RANGES ) + 1 ) as $range ) {
			if ( $range[0] > $cap && $range[1] < $range[2] ) {
				$out = array_merge( $out, self::cut( $count, $range[1], $range[2], $cap ) );
			} else {
				$out[] = array( $range[1], $range[2], $range[0] );
			}
		}
		return $out;
	}

	/**
	 * Pieces made into files, in order: each file as many whole pieces as fit in $cap rows,
	 * its span the first piece's start and the last piece's end.
	 *
	 * @param array<int, array{0: int[], 1: int[], 2: int}> $pieces Each piece's start, end and rows.
	 * @param int                                           $cap    The most rows a file holds.
	 * @return array<int, array{span: int[], lines: int}>
	 */
	private static function pack( array $pieces, $cap ) {
		$files = array();
		$open  = null;
		foreach ( $pieces as $piece ) {
			if ( null !== $open && $open['lines'] + $piece[2] <= $cap ) {
				$open['span']   = array_merge( array_slice( $open['span'], 0, count( $piece[0] ) ), $piece[1] );
				$open['lines'] += $piece[2];
				continue;
			}
			if ( null !== $open ) {
				$files[] = $open;
			}
			$open = array(
				'span'  => array_merge( $piece[0], $piece[1] ),
				'lines' => $piece[2],
			);
		}
		if ( null !== $open ) {
			$files[] = $open;
		}
		return $files;
	}

	/**
	 * The next order lines in the dates that keep a copy, in order number then line order,
	 * after the line given and up to the end given: one read of up to $limit lines, each
	 * line's copy looked up by the line, its order numbers a range from the last line read to
	 * the end, so a read finds its own lines and no more, the same at the start of a large
	 * shop as at its end.
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @param int                             $order The order of the last line read (0 — none).
	 * @param int                             $line  The last line read (0 — none).
	 * @param int                             $limit How many.
	 * @param int[]                           $end   The last order and line to read (a span's end: an order of 0 — no end; a line of 0 — the order's last).
	 * @return array<int, array{0: int, 1: int}> Each line's order and line number.
	 */
	public static function next_lines( array $dates, $order, $line, $limit, array $end = array( 0, 0 ) ) {
		global $wpdb;
		$terms = self::order_terms( $dates );
		$upto  = isset( $end[0] ) && (int) $end[0] > 0 ? (int) $end[0] : PHP_INT_MAX;
		$last  = isset( $end[1] ) ? max( 0, (int) $end[1] ) : 0;

		list( $table, $id, $type, $status, $date ) = self::order_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the next order lines of one Record CSV file, after the last one written, up to the file's end.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.order_id, i.order_item_id FROM %i i INNER JOIN %i o ON o.%i = i.order_id WHERE i.order_item_type = %s AND ( SELECT COUNT( * ) FROM %i m WHERE m.order_item_id = i.order_item_id AND m.meta_key = %s ) > 0 AND o.%i IN (' . implode( ',', array_fill( 0, count( $terms['types'] ), '%s' ) ) . ') AND o.%i IN (' . implode( ',', array_fill( 0, count( $terms['statuses'] ), '%s' ) ) . ') AND ( 0 = %d OR o.%i >= %s ) AND ( 0 = %d OR o.%i <= %s ) AND i.order_id >= %d AND i.order_id <= %d AND ( i.order_id > %d OR i.order_item_id > %d ) AND ( i.order_id < %d OR 0 = %d OR i.order_item_id <= %d ) ORDER BY i.order_id ASC, i.order_item_id ASC LIMIT %d', array_merge( array( $wpdb->prefix . 'woocommerce_order_items', $table, $id, 'line_item', $wpdb->prefix . 'woocommerce_order_itemmeta', Snapshot::HS_CODE, $type ), $terms['types'], array( $status ), $terms['statuses'], array( $terms['has_from'], $date, $terms['from'], $terms['has_to'], $date, $terms['to'], (int) $order, $upto, (int) $order, (int) $line, $upto, $last, $last, max( 1, (int) $limit ) ) ) ), ARRAY_N );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( (int) $row[0], (int) $row[1] );
		}
		return $out;
	}

	/**
	 * The order lines' file's first line.
	 *
	 * @return string[]
	 */
	public static function head() {
		return array(
			__( 'Order date', 'ferndock-eudr-geolocation-check' ),
			__( 'Order number', 'ferndock-eudr-geolocation-check' ),
			__( 'Product', 'ferndock-eudr-geolocation-check' ),
			__( 'SKU', 'ferndock-eudr-geolocation-check' ),
			__( 'HS code', 'ferndock-eudr-geolocation-check' ),
			__( 'Annex I', 'ferndock-eudr-geolocation-check' ),
			__( 'Quantity', 'ferndock-eudr-geolocation-check' ),
			__( 'Supplier', 'ferndock-eudr-geolocation-check' ),
			__( 'Country of production', 'ferndock-eudr-geolocation-check' ),
			__( 'Reference number', 'ferndock-eudr-geolocation-check' ),
			__( 'Verification number', 'ferndock-eudr-geolocation-check' ),
		);
	}

	/**
	 * One order line's cells.
	 *
	 * @param \WC_Order              $order The order.
	 * @param \WC_Order_Item_Product $item  The line.
	 * @param array<string, mixed>   $copy  Its copy (Snapshot::read()).
	 * @param string|null            $sku   Its product's SKU when already read (sku()).
	 * @return array<int, string>
	 */
	public static function cells( $order, $item, array $copy, $sku = null ) {
		$created = $order->get_date_created();
		return array(
			$created ? $created->date( 'Y-m-d H:i' ) : '',
			(string) $order->get_order_number(),
			(string) $item->get_name(),
			null === $sku ? self::sku( $item ) : (string) $sku,
			$copy['hs_code'],
			self::annex_words( $copy['annex'] ),
			(string) $item->get_quantity(),
			$copy['supplier'],
			$copy['country'],
			$copy['reference'],
			$copy['verification'],
		);
	}

	/**
	 * The SKU of a line's product as it is now ('' when the product is gone).
	 *
	 * @param \WC_Order_Item_Product $item The line.
	 * @return string
	 */
	public static function sku( $item ) {
		$product = $item->get_product();
		return is_object( $product ) && is_a( $product, 'WC_Product' ) ? (string) $product->get_sku() : '';
	}

	/**
	 * What Annex I said of the line's HS code on the day of the sale, with the table's date.
	 *
	 * @param array{state: string, read_on: string} $annex The copy's answer.
	 * @return string
	 */
	public static function annex_words( array $annex ) {
		if ( '' === $annex['state'] ) {
			return '';
		}
		$label = Code_Match::label( $annex['state'] );
		if ( '' === $annex['read_on'] || Code_Match::NO_CODE === $annex['state'] || Code_Match::NO_TABLE === $annex['state'] ) {
			return $label;
		}
		/* translators: 1: what Annex I says of the code (Listed, Partly listed, Not listed), 2: the day the table was read (YYYY-MM-DD). */
		return sprintf( __( '%1$s (table of %2$s)', 'ferndock-eudr-geolocation-check' ), $label, $annex['read_on'] );
	}

	/**
	 * One order lines' file: its first line, then the lines of its span (parts(); from the
	 * first line when none is given), in order number then line order, written as they are
	 * read: BATCH lines at a time, the first from the span's first line, each next after the
	 * last one written, none past the span's end; each batch's orders read together through
	 * WooCommerce's order API (one read of several orders by their numbers, which reads their
	 * lines with them) and let go before the next. Each product's SKU is read once a file:
	 * loading the product was a third of a line's time, again after each batch let it go. At
	 * most $cap lines, whatever the span says.
	 *
	 * @param resource                        $stream Where it goes.
	 * @param array{from: string, to: string} $dates  dates().
	 * @param int[]|null                      $span   Where the file starts and ends (parts(), span()); null — from the first line.
	 * @param int|null                        $cap    A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @param int|null                        $batch  A batch standing in for BATCH (the tests).
	 * @return int How many lines were written, the first aside.
	 */
	public static function write_lines( $stream, array $dates, $span = null, $cap = null, $batch = null ) {
		$cap   = self::cap( $cap );
		$batch = max( 1, null === $batch ? self::BATCH : (int) $batch );
		$span  = is_array( $span ) && 4 === count( $span ) ? array_map( 'intval', array_values( $span ) ) : array( 0, 0, 0, 0 );
		Csv::bom( $stream );
		Csv::row( $stream, self::head() );
		$written = 0;
		// The first read starts after the line before the span's first: its order's lines from that line on.
		$after = array( $span[0], max( 0, $span[1] - 1 ) );
		$end   = array( $span[2], $span[3] );
		$skus  = array();
		while ( $written < $cap ) {
			$want  = min( $batch, $cap - $written );
			$lines = self::next_lines( $dates, $after[0], $after[1], $want, $end );
			if ( array() === $lines ) {
				break;
			}
			$wanted = array();
			foreach ( $lines as $one ) {
				$wanted[ $one[0] ][ $one[1] ] = true;
			}
			$found = array();
			foreach (
				(array) wc_get_orders(
					array(
						'post__in' => array_keys( $wanted ),
						'type'     => wc_get_order_types( 'order-count' ),
						'status'   => array_keys( wc_get_order_statuses() ),
						'limit'    => count( $wanted ),
					)
				) as $one
			) {
				if ( is_object( $one ) && is_a( $one, 'WC_Order' ) ) {
					$found[ (int) $one->get_id() ] = $one;
				}
			}
			foreach ( $wanted as $id => $items ) {
				if ( ! isset( $found[ $id ] ) ) {
					continue;
				}
				$order = $found[ $id ];
				foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
					if ( ! isset( $items[ (int) $item_id ] ) ) {
						continue;
					}
					$copy = Snapshot::read( $item );
					if ( null !== $copy ) {
						$key = $item->get_product_id() . '/' . $item->get_variation_id();
						if ( ! isset( $skus[ $key ] ) ) {
							$skus[ $key ] = self::sku( $item );
						}
						Csv::row( $stream, self::cells( $order, $item, $copy, $skus[ $key ] ) );
						++$written;
					}
				}
			}
			$after = end( $lines );
			self::let_go();
			if ( count( $lines ) < $want ) {
				break;
			}
		}
		return $written;
	}

	/**
	 * The orders read so far go from memory (each one is read once).
	 *
	 * @return void
	 */
	private static function let_go() {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * The suppliers' files, in order: each one's span (the first and last supplier number it
	 * lists; 0 and 0 — every supplier) and how many suppliers it lists, at most $cap. Up to
	 * $cap suppliers make one file, counted by WordPress (Supplier::count()); more are counted
	 * in ranges of their numbers (supplier_ranges(), cut()), each file as many whole ranges as
	 * it holds (pack()).
	 *
	 * @param int|null $cap A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return array<int, array{span: int[], lines: int}>
	 */
	public static function supplier_parts( $cap = null ) {
		global $wpdb;
		$cap = self::cap( $cap );
		$all = Supplier::count();
		if ( $all <= $cap ) {
			return 0 === $all ? array() : array(
				array(
					'span'  => array( 0, 0 ),
					'lines' => $all,
				),
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lowest and highest supplier number, the bin left out (more suppliers than a file lists).
		$ends = $wpdb->get_row( $wpdb->prepare( 'SELECT MIN( ID ), MAX( ID ) FROM %i WHERE post_type = %s AND post_status IN (' . implode( ',', array_fill( 0, count( self::SUPPLIER_STATUSES ), '%s' ) ) . ')', array_merge( array( $wpdb->posts, Supplier::TYPE ), self::SUPPLIER_STATUSES ) ), ARRAY_N );
		if ( ! is_array( $ends ) || null === $ends[0] ) {
			return array();
		}
		$by_ids = static function ( $lo, $hi, $width ) {
			return self::supplier_ranges( $lo, $hi, $width );
		};

		$pieces = array();
		foreach ( self::cut( $by_ids, (int) $ends[0], (int) $ends[1], $cap ) as $range ) {
			$pieces[] = array( array( $range[0] ), array( $range[1] ), $range[2] );
		}
		return self::pack( $pieces, $cap );
	}

	/**
	 * The suppliers (the bin left out) counted in ranges of $width numbers from $lo to $hi:
	 * each range's count, first number and last, in order (in_order()), a range with none
	 * left out.
	 *
	 * @param int $lo    The first number.
	 * @param int $hi    The last.
	 * @param int $width How many numbers a range spans.
	 * @return array<int, array{0: int, 1: int, 2: int}>
	 */
	private static function supplier_ranges( $lo, $hi, $width ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the suppliers counted in ranges of their numbers, the bin left out (more suppliers than a file lists).
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ( ID - %d ) DIV %d AS r, COUNT( * ), MIN( ID ), MAX( ID ) FROM %i WHERE post_type = %s AND post_status IN (' . implode( ',', array_fill( 0, count( self::SUPPLIER_STATUSES ), '%s' ) ) . ') AND ID BETWEEN %d AND %d GROUP BY r ORDER BY NULL', array_merge( array( (int) $lo, max( 1, (int) $width ), $wpdb->posts, Supplier::TYPE ), self::SUPPLIER_STATUSES, array( (int) $lo, (int) $hi ) ) ), ARRAY_N );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( (int) $row[1], (int) $row[2], (int) $row[3] );
		}
		return self::in_order( $out );
	}

	/**
	 * One suppliers' file's suppliers, by name (the bin left out): those whose numbers its
	 * span holds (supplier_parts(); 0 and 0 — every supplier), at most $limit.
	 *
	 * @param int   $limit How many.
	 * @param int[] $span  The first and last supplier number (0 for the last — no end).
	 * @return int[]
	 */
	public static function supplier_ids( $limit, array $span = array( 0, 0 ) ) {
		global $wpdb;
		$first = isset( $span[0] ) ? max( 0, (int) $span[0] ) : 0;
		$last  = isset( $span[1] ) && (int) $span[1] > 0 ? (int) $span[1] : PHP_INT_MAX;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one suppliers' file: the suppliers its span holds, by name, no more than a file lists.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_status IN (' . implode( ',', array_fill( 0, count( self::SUPPLIER_STATUSES ), '%s' ) ) . ') AND ID BETWEEN %d AND %d ORDER BY post_title ASC, ID ASC LIMIT %d', array_merge( array( $wpdb->posts, Supplier::TYPE ), self::SUPPLIER_STATUSES, array( $first, $last, max( 1, (int) $limit ) ) ) ) );
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * The suppliers' file's first line.
	 *
	 * @return string[]
	 */
	public static function suppliers_head() {
		return array(
			__( 'Supplier', 'ferndock-eudr-geolocation-check' ),
			__( 'Country of production', 'ferndock-eudr-geolocation-check' ),
			__( 'Contact name', 'ferndock-eudr-geolocation-check' ),
			__( 'Contact e-mail', 'ferndock-eudr-geolocation-check' ),
			__( 'Plot file', 'ferndock-eudr-geolocation-check' ),
			__( 'Plot file checked on', 'ferndock-eudr-geolocation-check' ),
			__( 'EU rules of', 'ferndock-eudr-geolocation-check' ),
			__( 'Result', 'ferndock-eudr-geolocation-check' ),
		);
	}

	/**
	 * One supplier's cells.
	 *
	 * @param int $id The supplier.
	 * @return array<int, string>
	 */
	public static function supplier_cells( $id ) {
		$details = Supplier_Box::kept( $id );
		$kept    = Plot_File::about( $id );
		$cells   = array( Fields::supplier_name( $id ), $details['country'], $details['name'], $details['email'] );
		if ( null === $kept ) {
			return array_merge( $cells, array( '', '', '', __( 'No plot file', 'ferndock-eudr-geolocation-check' ) ) );
		}
		$result = $kept['result'];
		if ( ! $result['read'] ) {
			$said = __( 'Not read: check the kept file again', 'ferndock-eudr-geolocation-check' );
		} else {
			$count = Plot_File::problem_count( $result );
			/* translators: %s: how many problems were found in the plot file. */
			$said = 0 === $count ? __( 'No problem found', 'ferndock-eudr-geolocation-check' ) : sprintf( _n( '%s problem found', '%s problems found', $count, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $count ) );
		}
		return array_merge( $cells, array( $kept['name'], (string) $result['checked_on'], (string) $result['rules_updated'], $said ) );
	}

	/**
	 * One suppliers' file: its first line, then the suppliers of its span (supplier_parts();
	 * every supplier when none is given), at most $cap.
	 *
	 * @param resource   $stream Where it goes.
	 * @param int[]|null $span   The first and last supplier number (supplier_parts(), span()); null — every supplier.
	 * @param int|null   $cap    A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return int How many lines were written, the first aside.
	 */
	public static function write_suppliers( $stream, $span = null, $cap = null ) {
		$cap = self::cap( $cap );
		Csv::bom( $stream );
		Csv::row( $stream, self::suppliers_head() );
		$written = 0;
		foreach ( self::supplier_ids( $cap, is_array( $span ) ? $span : array( 0, 0 ) ) as $id ) {
			Csv::row( $stream, self::supplier_cells( $id ) );
			++$written;
			if ( 0 === $written % self::BATCH ) {
				self::let_go();
			}
		}
		return $written;
	}

	/**
	 * The address of one order lines' file: its days, its number and where it starts and ends.
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @param int                             $part  Which file.
	 * @param int[]|null                      $span  Where it starts and ends (parts()).
	 * @return string
	 */
	public static function url( array $dates, $part = 1, $span = null ) {
		$args = array(
			'action' => self::ACTION,
			'from'   => $dates['from'],
			'to'     => $dates['to'],
			'part'   => (int) $part,
		);
		if ( is_array( $span ) ) {
			$args['span'] = implode( '-', array_map( 'intval', $span ) );
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * The address of one suppliers' file: its number and the suppliers it lists.
	 *
	 * @param int        $part Which file.
	 * @param int[]|null $span The first and last supplier number (supplier_parts()).
	 * @return string
	 */
	public static function suppliers_url( $part = 1, $span = null ) {
		$args = array(
			'action' => self::SUPPLIERS_ACTION,
			'part'   => (int) $part,
		);
		if ( is_array( $span ) ) {
			$args['span'] = implode( '-', array_map( 'intval', $span ) );
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::SUPPLIERS_ACTION );
	}

	/**
	 * Where a file starts and ends, as its address carries it (url(), suppliers_url()): $size
	 * numbers, each from 0, joined by hyphens; null for none or anything else.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @param int                       $size How many numbers: 4 for the order lines' file, 2 for the suppliers'.
	 * @return int[]|null
	 */
	public static function span( $from = null, $size = 4 ) {
		$value  = Input::address_value( 'span', $from );
		$number = '(?:0|[1-9][0-9]{0,17})';
		if ( 1 !== preg_match( '/\A' . $number . '(?:-' . $number . '){' . ( max( 1, (int) $size ) - 1 ) . '}\z/', $value ) ) {
			return null;
		}
		return array_map( 'intval', explode( '-', $value ) );
	}

	/**
	 * Which lines an order lines' file holds: the span its address carries (span()); for an
	 * address the tab did not make, the span of the file of its number among its days' files
	 * (parts()); null past the last file.
	 *
	 * @param array{from: string, to: string} $dates dates().
	 * @param array<string, mixed>|null       $from  Values standing in for the address (the tests).
	 * @param int|null                        $cap   A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return int[]|null
	 */
	public static function file_span( array $dates, $from = null, $cap = null ) {
		$span = self::span( $from );
		if ( null !== $span ) {
			return $span;
		}
		$parts = self::parts( $dates, $cap );
		$part  = self::part( $from );
		return isset( $parts[ $part - 1 ] ) ? $parts[ $part - 1 ]['span'] : null;
	}

	/**
	 * Which suppliers a suppliers' file lists: the span its address carries (span()); for an
	 * address the tab did not make, the span of the suppliers' file of its number
	 * (supplier_parts()); null past the last file.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @param int|null                  $cap  A cap standing in for FERNDOCK_CSV_MAX_ROWS (the tests).
	 * @return int[]|null
	 */
	public static function supplier_span( $from = null, $cap = null ) {
		$span = self::span( $from, 2 );
		if ( null !== $span ) {
			return $span;
		}
		$parts = self::supplier_parts( $cap );
		$part  = self::part( $from );
		return isset( $parts[ $part - 1 ] ) ? $parts[ $part - 1 ]['span'] : null;
	}

	/**
	 * Whether this request may have a file: its nonce, and the right to run the shop.
	 *
	 * @param string                    $action The file's action.
	 * @param array<string, mixed>|null $from   Values standing in for the address (the tests).
	 * @return bool
	 */
	public static function allowed( $action, $from = null ) {
		$nonce = Input::address_value( '_wpnonce', $from );
		return '' !== $nonce && false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), $action ) && current_user_can( Menu::CAPABILITY );
	}

	/**
	 * Which file the address asks for: 1 for anything that is not a number from 1.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return int
	 */
	public static function part( $from = null ) {
		$part = Input::address_value( 'part', $from );
		return 1 === preg_match( '/\A[1-9][0-9]{0,6}\z/', $part ) ? (int) $part : 1;
	}

	/**
	 * The order lines' file, on admin-post.php: streamed straight to the response.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! self::allowed( self::ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 403 ) );
		}
		$part   = self::part();
		$dates  = self::dates();
		$span   = self::file_span( $dates );
		$stream = self::start( 1 === $part ? 'records' : 'records-part-' . $part );
		if ( null === $span ) {
			Csv::bom( $stream );
			Csv::row( $stream, self::head() );
		} else {
			self::write_lines( $stream, $dates, $span );
		}
		Csv::close( $stream );
		exit;
	}

	/**
	 * The suppliers' file, on admin-post.php: streamed straight to the response.
	 *
	 * @return void
	 */
	public static function handle_suppliers() {
		if ( ! self::allowed( self::SUPPLIERS_ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 403 ) );
		}
		$part   = self::part();
		$span   = self::supplier_span();
		$stream = self::start( 1 === $part ? 'suppliers' : 'suppliers-part-' . $part );
		if ( null === $span ) {
			Csv::bom( $stream );
			Csv::row( $stream, self::suppliers_head() );
		} else {
			self::write_suppliers( $stream, $span );
		}
		Csv::close( $stream );
		exit;
	}

	/**
	 * The response opened as a file to save.
	 *
	 * @param string $name What it holds.
	 * @return resource
	 */
	private static function start( $name ) {
		$stream = Csv::open();
		if ( false === $stream ) {
			wp_die( esc_html__( 'The file could not be made.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 500 ) );
		}
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		Csv::send_headers( $name );
		return $stream;
	}
}
