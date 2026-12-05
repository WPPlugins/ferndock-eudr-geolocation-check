<?php
/**
 * The Products list: a column with each product's Annex I answer, and a filter by it.
 *
 * @package Ferndock
 */

namespace Ferndock\Admin;

use Ferndock\Annex\Annex;
use Ferndock\Annex\Code_Match;
use Ferndock\Input;
use Ferndock\Products\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's own Products list (edit.php?post_type=product) gets one column, "Annex I",
 * after the tags, and one more filter above the list: listed, partly listed, not listed,
 * no HS code. A product's answer is its HS code's, read as the product box reads it (its
 * own, else WooCommerce's commodity code); a variable product's are its variations', each
 * read as its panel reads it (its own, else the product's, else WooCommerce's), so one
 * product may show, and be found under, more than one answer. A page of the list is one
 * read of its products' codes through $wpdb->prepare(). Each product keeps its answers
 * (ANSWER, one row for each), written as the product, a variation or a code changes,
 * wherever it changes, so the Overview's counts are one grouped count and the filter one
 * condition on the list's own query, however large the catalogue. Products the shop had
 * before Ferndock, or before this version (whose Annex I table may differ), are read in
 * the background (one WP-Cron event, READ_HOOK, BATCH products at a time, READ_SECONDS a
 * run, again until every product is read); the Overview says how many are left and has a
 * press that reads on at once, for a site whose WP-Cron does not run.
 */
final class Products_List {

	/**
	 * The column's key, and the filter's name in the address.
	 */
	const COLUMN = 'ferndock_annex';
	const FILTER = 'ferndock_annex';

	/**
	 * Who may see the column and use the filter: whoever may edit products (the list's own
	 * gate).
	 */
	const CAPABILITY = 'edit_products';

	/**
	 * WooCommerce's own commodity code (its Shipping tab, from WooCommerce 11.3).
	 */
	const WC_CODE = '_customs_commodity_code';

	/**
	 * Products read at a time, each with its variations, when every product is read.
	 */
	const BATCH = 200;

	/**
	 * Where each product keeps its answers for the Overview's counts and the filter: one row
	 * for each answer it gives (a variable product one for each answer its variations give).
	 */
	const ANSWER = '_ferndock_annex_answer';

	/**
	 * The read of every product's answers: its WP-Cron event (no arguments), the Overview's
	 * press (admin-post.php's action and its nonce's) and how far it got (the option: the
	 * last product read and the last one to read).
	 */
	const READ_HOOK   = 'ferndock_annex_read';
	const READ_ACTION = 'ferndock_annex_read';
	const READ_OPTION = 'ferndock_annex_read';

	/**
	 * How long one run of that read goes on before it hands on to the next, in seconds: well
	 * under PHP's and a web server's own limits.
	 */
	const READ_SECONDS = 10;

	/**
	 * The products whose answers changed in this request, written once (keep_changed()).
	 *
	 * @var array<int, true>
	 */
	private static $changed = array();

	/**
	 * The answers of the products the list shows, read once a request.
	 *
	 * @var array<int, array{states: array<string, int>, variations: int, code: string}>
	 */
	private static $page = array();

	/**
	 * The Overview's counts, read once a request (null until read).
	 *
	 * @var array{states: array<string, int>, products: int, unread: int}|null
	 */
	private static $counts = null;

	/**
	 * Hook the column and the filter in, once.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false !== has_filter( 'manage_edit-product_columns', array( self::class, 'columns' ) ) ) {
			return;
		}
		// WordPress 7.1's own code, read on the box: the list's columns are
		// manage_{screen id}_columns (edit-product), each cell fires
		// manage_{post type}_posts_custom_column, the filters above the list fire
		// restrict_manage_posts, and the list's query passes through `request`.
		add_filter( 'manage_edit-product_columns', array( self::class, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filter' ), 20, 2 );
		// After WooCommerce's own (its search sets the list's products): the two narrow together.
		add_filter( 'request', array( self::class, 'request' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_' . self::READ_ACTION, array( self::class, 'handle_read' ) );
	}

	/**
	 * Keep each product's answers as they change, wherever they change (wp-admin, the REST
	 * API, an import, WP-CLI): a code of the product's own or of a variation, WooCommerce's
	 * commodity code, a product or a variation made, moved to the bin, brought back or
	 * deleted. Hooked on every request, once, with the background read's event; what changed
	 * is written before the request ends.
	 *
	 * @return void
	 */
	public static function watch() {
		if ( false !== has_action( 'added_post_meta', array( self::class, 'meta_changed' ) ) ) {
			return;
		}
		add_action( 'added_post_meta', array( self::class, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( self::class, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( self::class, 'meta_changed' ), 10, 3 );
		add_action( 'transition_post_status', array( self::class, 'status_changed' ), 10, 3 );
		add_action( 'deleted_post', array( self::class, 'post_deleted' ), 10, 2 );
		add_action( 'shutdown', array( self::class, 'keep_changed' ) );
		add_action( self::READ_HOOK, array( self::class, 'run_read' ) );
	}

	/**
	 * A code was added, changed or removed: its product's answers are written again.
	 *
	 * @param mixed $meta_ids  The rows (unused).
	 * @param mixed $object_id The post.
	 * @param mixed $meta_key  The key.
	 * @return void
	 */
	public static function meta_changed( $meta_ids, $object_id = 0, $meta_key = '' ) {
		if ( Fields::HS_CODE === $meta_key || self::WC_CODE === $meta_key ) {
			self::changed( is_numeric( $object_id ) ? (int) $object_id : 0 );
		}
	}

	/**
	 * A product or a variation was saved, moved to the bin or brought back.
	 *
	 * @param mixed $new_status The new state (unused).
	 * @param mixed $old_status The old one (unused).
	 * @param mixed $post       The post.
	 * @return void
	 */
	public static function status_changed( $new_status, $old_status = '', $post = null ) {
		if ( $post instanceof \WP_Post ) {
			self::changed( $post );
		}
	}

	/**
	 * A variation was deleted: its product's answers are written again.
	 *
	 * @param mixed $post_id The post (unused).
	 * @param mixed $post    The post as it was.
	 * @return void
	 */
	public static function post_deleted( $post_id, $post = null ) {
		if ( $post instanceof \WP_Post && 'product_variation' === $post->post_type && (int) $post->post_parent > 0 ) {
			self::$changed[ (int) $post->post_parent ] = true;
		}
	}

	/**
	 * A product, or a variation's product, whose answers are written before the request ends.
	 *
	 * @param int|\WP_Post $post The post.
	 * @return void
	 */
	private static function changed( $post ) {
		$post = $post instanceof \WP_Post ? $post : ( $post > 0 ? get_post( $post ) : null );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		if ( 'product' === $post->post_type ) {
			self::$changed[ (int) $post->ID ] = true;
		} elseif ( 'product_variation' === $post->post_type && (int) $post->post_parent > 0 ) {
			self::$changed[ (int) $post->post_parent ] = true;
		}
	}

	/**
	 * Write the answers of the products that changed in this request (on shutdown, and
	 * before the counts or the filter are read).
	 *
	 * @return int How many products were read.
	 */
	public static function keep_changed() {
		if ( array() === self::$changed ) {
			return 0;
		}
		$ids           = array_keys( self::$changed );
		self::$changed = array();
		return self::keep( $ids );
	}

	/**
	 * Write the answers of the products given in place of what they kept, through
	 * WordPress's own meta functions, only where they changed: BATCH products at a time, each
	 * batch's codes in one read (answers()) and its kept answers in another. A product in the
	 * bin keeps the answers the bin's list shows; a product gone, or being made, keeps none.
	 * While Ferndock's Annex I table cannot be read (a damaged install), nothing is written:
	 * each product keeps the answers it had, and activating Ferndock again reads them all.
	 *
	 * @param mixed $ids The products.
	 * @return int How many products were read.
	 */
	public static function keep( $ids ) {
		global $wpdb;
		if ( null === Annex::table() ) {
			return 0;
		}
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
		$woo  = class_exists( 'WC_Data' ) && method_exists( 'WC_Data', 'generate_meta_cache_key' );
		$read = 0;
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- which of the given are products, and which are in the bin, to read their answers.
			$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT ID, post_status FROM %i WHERE post_type = %s AND post_status <> %s AND ID IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', array_merge( array( $wpdb->posts, 'product', 'auto-draft' ), $chunk ) ), ARRAY_N );
			$live   = array();
			$binned = array();
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				if ( 'trash' === $row[1] ) {
					$binned[] = (int) $row[0];
				} else {
					$live[] = (int) $row[0];
				}
			}
			$answers = self::answers( $live, false ) + self::answers( $binned, true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the answers the given products keep now, to write only those that changed.
			$kept  = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND post_id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', array_merge( array( $wpdb->postmeta, self::ANSWER ), $chunk ) ), ARRAY_N );
			$had   = array();
			$times = array();
			foreach ( is_array( $kept ) ? $kept : array() as $row ) {
				$had[ (int) $row[0] ][ (string) $row[1] ] = true;
				$times[ (int) $row[0] ]                   = isset( $times[ (int) $row[0] ] ) ? $times[ (int) $row[0] ] + 1 : 1;
			}
			foreach ( $chunk as $id ) {
				$now = isset( $answers[ $id ] ) ? array_keys( $answers[ $id ]['states'] ) : array();
				$was = isset( $had[ $id ] ) ? array_keys( $had[ $id ] ) : array();
				sort( $now );
				sort( $was );
				// Written again when the answers differ, or a row was kept twice.
				if ( $now !== $was || ( isset( $times[ $id ] ) && count( $was ) !== $times[ $id ] ) ) {
					delete_post_meta( $id, self::ANSWER );
					foreach ( $now as $state ) {
						add_post_meta( $id, self::ANSWER, (string) $state );
					}
					if ( $woo ) {
						// WooCommerce's own copy of the product's keys, which a persistent object cache keeps.
						wp_cache_delete( \WC_Data::generate_meta_cache_key( $id, 'products' ), 'products' );
					}
				}
			}
			$read += count( $answers );
		}
		return $read;
	}

	/**
	 * Where the read of every product stands: the last product read and the last one to read
	 * (0 and 0 when none was started; a damaged value reads as done).
	 *
	 * @return array{after: int, until: int}
	 */
	public static function read_state() {
		$kept  = get_option( self::READ_OPTION, array() );
		$until = is_array( $kept ) && isset( $kept['until'] ) && is_numeric( $kept['until'] ) ? max( 0, (int) $kept['until'] ) : 0;
		$after = is_array( $kept ) && isset( $kept['after'] ) && is_numeric( $kept['after'] ) ? max( 0, (int) $kept['after'] ) : $until;
		return array(
			'after' => min( $after, $until ),
			'until' => $until,
		);
	}

	/**
	 * Whether a read of every product is under way.
	 *
	 * @return bool
	 */
	public static function reading() {
		$state = self::read_state();
		return $state['after'] < $state['until'];
	}

	/**
	 * Start reading every product's answers again, from the first to the newest there is now,
	 * in the background (activation, and an update whose Annex I table may differ).
	 *
	 * @return bool Whether there is a product to read.
	 */
	public static function start_read() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the newest product's number: where the read ends.
		$until = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( ID ) FROM %i WHERE post_type = %s', $wpdb->posts, 'product' ) );
		$state = array(
			'after' => 0,
			'until' => $until,
		);
		update_option( self::READ_OPTION, $state, false );
		self::schedule_read();
		return $until > 0;
	}

	/**
	 * The background read's next run, once, while there is more to read.
	 *
	 * @return bool Whether a run is waiting.
	 */
	public static function schedule_read() {
		if ( ! self::reading() ) {
			wp_unschedule_hook( self::READ_HOOK );
			return false;
		}
		if ( false === wp_next_scheduled( self::READ_HOOK ) ) {
			wp_schedule_single_event( time(), self::READ_HOOK );
		}
		return false !== wp_next_scheduled( self::READ_HOOK );
	}

	/**
	 * One run of the background read (WP-Cron): READ_SECONDS of it, then the next run while
	 * there is more.
	 *
	 * @return int How many products were read.
	 */
	public static function run_read() {
		$read = self::read_next();
		self::schedule_read();
		return $read;
	}

	/**
	 * Stop the background read: its waiting run taken away (deactivation, uninstall). What
	 * was read stays; activation starts the read again.
	 *
	 * @return void
	 */
	public static function stop_read() {
		wp_unschedule_hook( self::READ_HOOK );
	}

	/**
	 * Read on: the products after the last one read, BATCH at a time, each batch's answers
	 * written (keep()) and where it got kept before the next, for up to READ_SECONDS (one
	 * batch at least).
	 *
	 * @param float|null $seconds A time standing in for READ_SECONDS (the tests).
	 * @param int|null   $batch   A batch standing in for BATCH (the tests).
	 * @return int How many products were read.
	 */
	public static function read_next( $seconds = null, $batch = null ) {
		global $wpdb;
		$stop  = microtime( true ) + ( null === $seconds ? self::READ_SECONDS : max( 0, (float) $seconds ) );
		$batch = max( 1, null === $batch ? self::BATCH : (int) $batch );
		$state = self::read_state();
		$read  = 0;
		while ( $state['after'] < $state['until'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the next batch of product numbers to read, after the last one read.
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT %d', $wpdb->posts, 'product', $state['after'], $state['until'], $batch ) ) );
			if ( array() !== $ids ) {
				$read += self::keep( $ids );
			}
			$state['after'] = count( $ids ) < $batch ? $state['until'] : (int) end( $ids );
			update_option( self::READ_OPTION, $state, false );
			if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
				// The batch read goes from memory before the next.
				wp_cache_flush_runtime();
			}
			if ( microtime( true ) >= $stop ) {
				break;
			}
		}
		return $read;
	}

	/**
	 * The address of the Overview's press.
	 *
	 * @return string
	 */
	public static function read_url() {
		return wp_nonce_url( add_query_arg( 'action', self::READ_ACTION, admin_url( 'admin-post.php' ) ), self::READ_ACTION );
	}

	/**
	 * The Overview's press, on admin-post.php: one request's share of the read (READ_SECONDS),
	 * then back to the Overview, which says how many are left. A press when every product was
	 * read starts the read again (products written straight to the database). Only with its
	 * nonce, by whoever may run the shop.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return string Where the request goes next ('' when it may not).
	 */
	public static function read_step( $from = null ) {
		$nonce = Input::address_value( '_wpnonce', $from );
		if ( '' === $nonce || false === wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::READ_ACTION ) || ! current_user_can( Menu::CAPABILITY ) ) {
			return '';
		}
		if ( ! self::reading() ) {
			self::start_read();
		}
		self::read_next();
		self::schedule_read();
		return Menu::url( 'overview' );
	}

	/**
	 * The press's request.
	 *
	 * @return void
	 */
	public static function handle_read() {
		$next = self::read_step();
		if ( '' === $next ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( $next );
		exit;
	}

	/**
	 * The column's width, on the Products list only (WooCommerce's own columns would leave it
	 * a few pixels wide).
	 *
	 * @param mixed $hook_suffix The screen's hook suffix.
	 * @return bool Whether it was added, for the tests.
	 */
	public static function assets( $hook_suffix = '' ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'edit.php' !== $hook_suffix || ! is_object( $screen ) || ! isset( $screen->id ) || 'edit-product' !== $screen->id || ! current_user_can( self::CAPABILITY ) ) {
			return false;
		}
		wp_enqueue_style( 'ferndock-products-list', FERNDOCK_URL . 'assets/css/products-list.css', array(), FERNDOCK_VERSION );
		return true;
	}

	/**
	 * The column, after the tags (or before the date, or last).
	 *
	 * @param mixed $columns The list's columns.
	 * @return mixed
	 */
	public static function columns( $columns ) {
		if ( ! is_array( $columns ) || ! current_user_can( self::CAPABILITY ) ) {
			return $columns;
		}
		// WordPress prints a column's title as it is given: it is given escaped.
		$ours  = array( self::COLUMN => esc_html__( 'Annex I', 'ferndock-eudr-geolocation-check' ) );
		$after = array_key_exists( 'product_tag', $columns ) ? 'product_tag' : '';
		$out   = array();
		foreach ( $columns as $key => $title ) {
			if ( '' === $after && 'date' === $key ) {
				$out += $ours;
			}
			$out[ $key ] = $title;
			if ( $after === $key ) {
				$out += $ours;
			}
		}
		return $out + $ours;
	}

	/**
	 * One product's cell: each answer, with how many of its variations give it, and a
	 * product's own code under its answer.
	 *
	 * @param mixed $column  The column.
	 * @param mixed $post_id The product.
	 * @return void
	 */
	public static function cell( $column, $post_id ) {
		$id = is_numeric( $post_id ) ? (int) $post_id : 0;
		if ( self::COLUMN !== $column || $id < 1 || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		if ( ! isset( self::$page[ $id ] ) ) {
			// The first cell reads the whole page's products at once.
			global $wp_query;
			$ids = array( $id );
			if ( is_object( $wp_query ) && isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
				foreach ( $wp_query->posts as $post ) {
					if ( is_object( $post ) && isset( $post->ID ) ) {
						$ids[] = (int) $post->ID;
					}
				}
			}
			self::$page = self::answers( $ids, true ) + self::$page;
		}
		$one = isset( self::$page[ $id ] ) ? self::$page[ $id ] : null;
		echo '<div class="ferndock-annex-cell" data-ferndock-annex-cell="' . esc_attr( (string) $id ) . '">';
		if ( null === $one ) {
			echo '<span data-ferndock-annex="' . esc_attr( Code_Match::NO_TABLE ) . '">' . esc_html( Code_Match::label( Code_Match::NO_TABLE ) ) . '</span>';
		}
		foreach ( null === $one ? array() : $one['states'] as $state => $count ) {
			echo '<span data-ferndock-annex="' . esc_attr( $state ) . '">' . esc_html( Code_Match::label( $state ) );
			$total = $one['variations'];
			if ( $total > 0 ) {
				echo ' ' . esc_html(
					sprintf(
						/* translators: 1: how many of the product's variations give this answer, 2: how many variations it has. */
						_n( '(%1$s of %2$s variation)', '(%1$s of %2$s variations)', $total, 'ferndock-eudr-geolocation-check' ),
						number_format_i18n( $count ),
						number_format_i18n( $total )
					)
				);
			}
			echo '</span><br>';
		}
		if ( null !== $one && '' !== $one['code'] ) {
			echo '<span class="description">' . esc_html( $one['code'] ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * The filter above the Products list.
	 *
	 * @param mixed                     $post_type The list's type of post.
	 * @param mixed                     $which     top or bottom.
	 * @param array<string, mixed>|null $from      Values standing in for the address (the tests).
	 * @return void
	 */
	public static function filter( $post_type = '', $which = 'top', $from = null ) {
		if ( 'product' !== $post_type || 'bottom' === $which || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$chosen = Input::address_key( self::FILTER, $from );
		echo '<label class="screen-reader-text" for="ferndock-annex-filter">' . esc_html__( 'Filter by what Annex I says', 'ferndock-eudr-geolocation-check' ) . '</label>';
		echo '<select name="' . esc_attr( self::FILTER ) . '" id="ferndock-annex-filter" data-ferndock="annex-filter">';
		echo '<option value="">' . esc_html__( 'Every Annex I answer', 'ferndock-eudr-geolocation-check' ) . '</option>';
		foreach ( Code_Match::STATES as $state ) {
			echo '<option value="' . esc_attr( $state ) . '"' . selected( $chosen, $state, false ) . '>' . esc_html( self::filter_words( $state ) ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * The Products list's query, narrowed to the products with the answer chosen: one more
	 * condition on the list's own query (the answers each product keeps), so the list's
	 * search, other filters and pages work as before. A choice that is none of the four
	 * leaves the list as it was; an answer no product gives shows an empty list.
	 *
	 * @param mixed                     $vars The query.
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return mixed
	 */
	public static function request( $vars, $from = null ) {
		global $pagenow;
		if ( ! is_array( $vars ) || ! is_admin() || 'edit.php' !== $pagenow || ! isset( $vars['post_type'] ) || 'product' !== $vars['post_type'] ) {
			return $vars;
		}
		$state = Input::address_key( self::FILTER, $from );
		if ( ! in_array( $state, Code_Match::STATES, true ) || ! current_user_can( self::CAPABILITY ) ) {
			return $vars;
		}
		self::keep_changed();
		$answer = array(
			'key'   => self::ANSWER,
			'value' => $state,
		);
		$before = isset( $vars['meta_query'] ) && is_array( $vars['meta_query'] ) && array() !== $vars['meta_query'] ? $vars['meta_query'] : null;
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the answer each product keeps: one condition on the list's own query, never a read of the catalogue.
		$vars['meta_query'] = null === $before ? array( $answer ) : array(
			'relation' => 'AND',
			$answer,
			$before,
		);
		return $vars;
	}

	/**
	 * How many products give each answer (a variable product counted once under each answer
	 * its variations give), how many products there are, the bin left out, and how many of
	 * them are still to be read (their answers not kept yet): one grouped count of the
	 * answers kept and one count of the products.
	 *
	 * @return array{states: array<string, int>, products: int, unread: int}
	 */
	public static function counts() {
		global $wpdb;
		if ( null === self::$counts ) {
			self::keep_changed();
			$out = array_fill_keys( Code_Match::STATES, 0 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the Overview's counts: one grouped count of the answers the products keep, the bin left out.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT m.meta_value, COUNT( * ) FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status NOT IN ( %s, %s ) GROUP BY m.meta_value', $wpdb->postmeta, $wpdb->posts, self::ANSWER, 'product', 'trash', 'auto-draft' ), ARRAY_N );
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				if ( isset( $out[ (string) $row[0] ] ) ) {
					$out[ (string) $row[0] ] = (int) $row[1];
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the Overview's counts: the products, the bin left out, and those with no answer kept yet.
			$all          = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT( * ), COALESCE( SUM( NOT EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s ) ), 0 ) FROM %i p WHERE p.post_type = %s AND p.post_status NOT IN ( %s, %s )', $wpdb->postmeta, self::ANSWER, $wpdb->posts, 'product', 'trash', 'auto-draft' ), ARRAY_N );
			self::$counts = array(
				'states'   => $out,
				'products' => is_array( $all ) ? (int) $all[0] : 0,
				'unread'   => is_array( $all ) ? (int) $all[1] : 0,
			);
		}
		return self::$counts;
	}

	/**
	 * The Products list, filtered to one answer.
	 *
	 * @param string $state The answer.
	 * @return string
	 */
	public static function list_url( $state ) {
		return add_query_arg(
			array(
				'post_type'  => 'product',
				self::FILTER => $state,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Forget what was read (the tests: the next call reads the products again).
	 *
	 * @return void
	 */
	public static function forget() {
		self::$page   = array();
		self::$counts = null;
	}

	/**
	 * Each product's answers. A product with variations has its variations' answers, each
	 * counted; any other product its own, with its code.
	 *
	 * @param int[] $only The products to read, with their variations.
	 * @param bool  $bin  Whether products in the bin are read too.
	 * @return array<int, array{states: array<string, int>, variations: int, code: string}>
	 */
	public static function answers( $only = array(), $bin = false ) {
		$posts = self::codes( $only, $bin );
		// WooCommerce's commodity code counts only where WooCommerce has one (11.3 on), as in the box.
		$woo   = method_exists( 'WC_Product', 'get_customs_commodity_code' );
		$memo  = array();
		$state = static function ( $code ) use ( &$memo ) {
			if ( ! isset( $memo[ $code ] ) ) {
				$answer        = Code_Match::answer( $code );
				$memo[ $code ] = $answer['state'];
			}
			return $memo[ $code ];
		};

		$out = array();
		foreach ( $posts as $id => $post ) {
			if ( 'product' === $post['type'] ) {
				$out[ $id ] = array(
					'states'     => array(),
					'variations' => 0,
					'code'       => '',
				);
			}
		}
		foreach ( $posts as $post ) {
			$parent = $post['parent'];
			if ( 'product_variation' !== $post['type'] || ! isset( $out[ $parent ] ) ) {
				continue;
			}
			// As the variation's panel reads it: its own, else the product's, else WooCommerce's
			// (the variation's own, else the product's).
			$code = '' !== $post['own'] ? $post['own'] : $posts[ $parent ]['own'];
			if ( '' === $code && $woo ) {
				$code = self::digits( null !== $post['woo'] ? $post['woo'] : $posts[ $parent ]['woo_raw'] );
			}
			$got = $state( $code );
			if ( ! isset( $out[ $parent ]['states'][ $got ] ) ) {
				$out[ $parent ]['states'][ $got ] = 0;
			}
			++$out[ $parent ]['states'][ $got ];
			++$out[ $parent ]['variations'];
		}
		foreach ( $out as $id => $one ) {
			if ( 0 === $one['variations'] ) {
				$code       = '' !== $posts[ $id ]['own'] || ! $woo ? $posts[ $id ]['own'] : self::digits( $posts[ $id ]['woo_raw'] );
				$out[ $id ] = array(
					'states'     => array( $state( $code ) => 1 ),
					'variations' => 0,
					'code'       => $code,
				);
			} else {
				$out[ $id ]['states'] = self::in_order( $one['states'] );
			}
		}
		return $out;
	}

	/**
	 * The codes of the products given and their variations, in one read: for each, its
	 * parent, its type, its own HS code (as the product box keeps it: '' when there is none
	 * or it is not one) and WooCommerce's commodity code (null on a variation that has none
	 * of its own, as WooCommerce reads it; woo_raw: the value itself). Each key's first value
	 * counts, as WordPress and WooCommerce read it.
	 *
	 * @param mixed $only The products to read, with their variations.
	 * @param bool  $bin  Whether products in the bin are read too.
	 * @return array<int, array{parent: int, type: string, own: string, woo: string|null, woo_raw: mixed}>
	 */
	private static function codes( $only, $bin ) {
		global $wpdb;
		// The bin left out: the second status is 'trash'; read too: it repeats the first.
		$skip = $bin ? 'auto-draft' : 'trash';
		$only = array_values( array_unique( array_filter( array_map( 'intval', (array) $only ) ) ) );
		if ( array() === $only ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of the given products' two codes, with their variations', kept for the request.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT p.ID, p.post_parent, p.post_type, m.meta_key, m.meta_value FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ( %s, %s ) WHERE p.post_type IN ( %s, %s ) AND p.post_status NOT IN ( %s, %s ) AND ( p.ID IN (' . implode( ',', array_fill( 0, count( $only ), '%d' ) ) . ') OR p.post_parent IN (' . implode( ',', array_fill( 0, count( $only ), '%d' ) ) . ') ) ORDER BY p.ID ASC, m.meta_id ASC', array_merge( array( $wpdb->posts, $wpdb->postmeta, Fields::HS_CODE, self::WC_CODE, 'product', 'product_variation', 'auto-draft', $skip ), $only, $only ) ), ARRAY_N );
		$posts = array();
		$seen  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id = (int) $row[0];
			if ( ! isset( $posts[ $id ] ) ) {
				$posts[ $id ] = array(
					'parent'  => (int) $row[1],
					'type'    => (string) $row[2],
					'own'     => '',
					'woo'     => null,
					'woo_raw' => '',
				);
			}
			$key = null === $row[3] ? '' : (string) $row[3];
			if ( '' === $key || isset( $seen[ $id ][ $key ] ) ) {
				continue;
			}
			$seen[ $id ][ $key ] = true;
			$value               = maybe_unserialize( (string) $row[4] );
			if ( Fields::HS_CODE === $key ) {
				$own                 = is_scalar( $value ) ? Fields::hs_code( (string) $value ) : null;
				$posts[ $id ]['own'] = null === $own ? '' : $own;
			} elseif ( self::WC_CODE === $key ) {
				// WooCommerce keeps a variation's empty or non-text value as none of its own.
				$posts[ $id ]['woo']     = is_string( $value ) && '' !== trim( $value ) ? $value : null;
				$posts[ $id ]['woo_raw'] = $value;
			}
		}
		return $posts;
	}

	/**
	 * WooCommerce's commodity code as the product box reads it: digits only, 4 to 14 of
	 * them, else ''.
	 *
	 * @param mixed $value The value kept.
	 * @return string
	 */
	private static function digits( $value ) {
		$code = is_string( $value ) ? preg_replace( '/[^0-9]+/', '', $value ) : '';
		return is_string( $code ) && 1 === preg_match( '/\A[0-9]{4,14}\z/', $code ) ? $code : '';
	}

	/**
	 * Answers in the order the list shows them.
	 *
	 * @param array<string, int> $states Answer => count.
	 * @return array<string, int>
	 */
	private static function in_order( array $states ) {
		$out = array();
		foreach ( array_merge( Code_Match::STATES, array( Code_Match::NO_TABLE ) ) as $state ) {
			if ( isset( $states[ $state ] ) ) {
				$out[ $state ] = $states[ $state ];
			}
		}
		return $out;
	}

	/**
	 * One choice of the filter.
	 *
	 * @param string $state The answer.
	 * @return string
	 */
	private static function filter_words( $state ) {
		if ( Code_Match::LISTED === $state ) {
			return __( 'Listed in Annex I', 'ferndock-eudr-geolocation-check' );
		}
		if ( Code_Match::PARTLY === $state ) {
			return __( 'Partly listed in Annex I', 'ferndock-eudr-geolocation-check' );
		}
		if ( Code_Match::NOT_LISTED === $state ) {
			return __( 'Not listed in Annex I', 'ferndock-eudr-geolocation-check' );
		}
		return __( 'No HS code', 'ferndock-eudr-geolocation-check' );
	}
}
