<?php
/**
 * The suppliers: a type of post of Ferndock's own, kept on WordPress's own list and form,
 * under WooCommerce › Ferndock.
 *
 * @package Ferndock
 */

namespace Ferndock\Products;

use Ferndock\Admin\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Supplier. Not public: no page, no address, no search, no REST route; only whoever runs
 * the shop (manage_woocommerce) may see, add, change or delete one.
 */
final class Supplier {

	/**
	 * The type's name.
	 */
	const TYPE = 'ferndock_supplier';

	/**
	 * Register the type on init.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! post_type_exists( self::TYPE ) ) {
			self::register();
		}
	}

	/**
	 * The type: WordPress's own list and form, a title (the supplier's name) and nothing
	 * else of core's; every capability it asks for is WooCommerce's manage_woocommerce.
	 *
	 * @return \WP_Post_Type|\WP_Error
	 */
	public static function register() {
		return register_post_type(
			self::TYPE,
			array(
				'labels'              => self::labels(),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => true,
				'delete_with_user'    => false,
				'hierarchical'        => false,
				'supports'            => array( 'title' ),
				'map_meta_cap'        => false,
				'capabilities'        => self::capabilities(),
			)
		);
	}

	/**
	 * Every capability of the type, each one WooCommerce's manage_woocommerce: a shop
	 * manager and an administrator may do everything with a supplier, anyone else nothing.
	 *
	 * @return array<string, string>
	 */
	public static function capabilities() {
		$caps = array();
		foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'read', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ) as $cap ) {
			$caps[ $cap ] = Menu::CAPABILITY;
		}
		return $caps;
	}

	/**
	 * What the list and the form say.
	 *
	 * @return array<string, string>
	 */
	public static function labels() {
		return array(
			'name'                  => __( 'Suppliers', 'ferndock-eudr-geolocation-check' ),
			'singular_name'         => __( 'Supplier', 'ferndock-eudr-geolocation-check' ),
			'menu_name'             => __( 'Suppliers', 'ferndock-eudr-geolocation-check' ),
			'add_new'               => __( 'Add supplier', 'ferndock-eudr-geolocation-check' ),
			'add_new_item'          => __( 'Add a supplier', 'ferndock-eudr-geolocation-check' ),
			'edit_item'             => __( 'Edit supplier', 'ferndock-eudr-geolocation-check' ),
			'new_item'              => __( 'New supplier', 'ferndock-eudr-geolocation-check' ),
			'view_item'             => __( 'View supplier', 'ferndock-eudr-geolocation-check' ),
			'search_items'          => __( 'Search suppliers', 'ferndock-eudr-geolocation-check' ),
			'not_found'             => __( 'No suppliers yet.', 'ferndock-eudr-geolocation-check' ),
			'not_found_in_trash'    => __( 'No suppliers in the bin.', 'ferndock-eudr-geolocation-check' ),
			'all_items'             => __( 'All suppliers', 'ferndock-eudr-geolocation-check' ),
			'item_updated'          => __( 'Supplier saved.', 'ferndock-eudr-geolocation-check' ),
			'item_published'        => __( 'Supplier saved.', 'ferndock-eudr-geolocation-check' ),
			'items_list'            => __( 'Suppliers list', 'ferndock-eudr-geolocation-check' ),
			'items_list_navigation' => __( 'Suppliers list navigation', 'ferndock-eudr-geolocation-check' ),
			'filter_items_list'     => __( 'Filter the suppliers list', 'ferndock-eudr-geolocation-check' ),
			'enter_title_here'      => __( 'The supplier\'s name', 'ferndock-eudr-geolocation-check' ),
		);
	}

	/**
	 * How many suppliers Ferndock keeps, in any state but the bin.
	 *
	 * @return int
	 */
	public static function count() {
		$counts = wp_count_posts( self::TYPE );
		$n      = 0;
		foreach ( (array) $counts as $status => $count ) {
			if ( 'trash' !== $status && 'auto-draft' !== $status ) {
				$n += (int) $count;
			}
		}
		return $n;
	}

	/**
	 * Some of a supplier's kept values, read without the rest: one read of the keys given,
	 * each key's first value as WordPress reads it (unserialized), so a supplier's plot file
	 * (up to 2 MB) is never loaded to read its country, its contact or the file's check. A
	 * key in $sizes comes back as its value's length in bytes, its first two bytes and its
	 * last (to tell a value WordPress stored serialized), the value itself left unread. A
	 * post whose values WordPress already holds is read from there.
	 *
	 * @param int      $post_id The supplier.
	 * @param string[] $keys    The keys.
	 * @param string[] $sizes   The keys whose length is read instead of their value.
	 * @return array<string, mixed> Each key found => its value, or array{bytes: int, head: string, tail: string} for a key in $sizes.
	 */
	public static function fields( $post_id, array $keys, array $sizes = array() ) {
		global $wpdb;
		$post_id = (int) $post_id;
		$sizes   = array_values( array_unique( array_map( 'strval', $sizes ) ) );
		$keys    = array_values( array_unique( array_merge( array_map( 'strval', $keys ), $sizes ) ) );
		if ( $post_id < 1 || array() === $keys ) {
			return array();
		}
		$out    = array();
		$cached = wp_cache_get( $post_id, 'post_meta' );
		if ( is_array( $cached ) ) {
			foreach ( $keys as $key ) {
				if ( isset( $cached[ $key ][0] ) ) {
					$raw         = (string) $cached[ $key ][0];
					$out[ $key ] = in_array( $key, $sizes, true ) ? array(
						'bytes' => strlen( $raw ),
						'head'  => substr( $raw, 0, 2 ),
						'tail'  => substr( $raw, -1 ),
					) : maybe_unserialize( $raw );
				}
			}
			return $out;
		}
		$size = array() === $sizes ? array( '' ) : $sizes;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one supplier's few values, the plot file's length in place of the file; get_post_meta() would load every value, the file too.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key, IF( meta_key IN (' . implode( ',', array_fill( 0, count( $size ), '%s' ) ) . '), NULL, meta_value ), LENGTH( meta_value ), LEFT( meta_value, 2 ), RIGHT( meta_value, 1 ) FROM %i WHERE post_id = %d AND meta_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') ORDER BY meta_id ASC', array_merge( $size, array( $wpdb->postmeta, $post_id ), $keys ) ), ARRAY_N );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$key = (string) $row[0];
			if ( array_key_exists( $key, $out ) ) {
				continue;
			}
			$out[ $key ] = in_array( $key, $sizes, true ) ? array(
				'bytes' => (int) $row[2],
				'head'  => (string) $row[3],
				'tail'  => (string) $row[4],
			) : maybe_unserialize( (string) $row[1] );
		}
		return $out;
	}

	/**
	 * The address of WordPress's own list of suppliers.
	 *
	 * @return string
	 */
	public static function list_url() {
		return add_query_arg( 'post_type', self::TYPE, admin_url( 'edit.php' ) );
	}

	/**
	 * The address of WordPress's own form for a new supplier.
	 *
	 * @return string
	 */
	public static function new_url() {
		return add_query_arg( 'post_type', self::TYPE, admin_url( 'post-new.php' ) );
	}
}
