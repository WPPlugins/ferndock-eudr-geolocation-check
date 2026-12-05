<?php
/**
 * Remove what this plugin created. Runs only when the plugin is DELETED from the Plugins
 * screen — deactivating keeps everything.
 *
 * Always, on every site of a network: the options of ours (ferndock_settings,
 * ferndock_version and ferndock_annex_read, how far the background read of the products
 * got), that read's waiting run (wp_unschedule_hook), the Annex I answer each product
 * keeps (_ferndock_annex_answer: a copy of what its HS code gives, made again on
 * activation) and our transients, with the network's own site transients of ours. The
 * records — each supplier with its contact and plot file, the numbers on each product
 * and variation, and each order line's copy of them — stay as they are, unless the owner
 * ticked "Also delete all of Ferndock's data" (off by default: a shop keeps its due
 * diligence records for five years); then every one of them goes too, on that site, and
 * nothing else.
 *
 * No product, order, page, theme setting or setting of WooCommerce or of any other plugin
 * is touched: only what is ours.
 *
 * @package Ferndock
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete what is ours on the current site. A closure, not a named function, so a second
 * run of this file in the same request never declares it twice.
 *
 * @return bool Whether the records were removed too, for the tests.
 */
$ferndock_uninstall_site = static function () {
	global $wpdb;

	// "Also delete all of Ferndock's data" read as the settings read it: true, or the 1,
	// "1", "on" or "yes" a form sends. Anything else (unset, damaged) keeps the records, as
	// the default says.
	$settings = get_option( 'ferndock_settings', array() );
	$remove   = is_array( $settings ) && array_key_exists( 'remove_records', $settings ) && in_array( $settings['remove_records'], array( true, 1, '1', 'on', 'yes' ), true );

	// The settings go last, below: a request a host's time limit ends part-way keeps the tick,
	// so Delete pressed again goes on where it stopped (each batch reads only what still
	// carries a key of ours).
	delete_option( 'ferndock_version' );
	delete_option( 'ferndock_annex_read' );
	wp_unschedule_hook( 'ferndock_annex_read' );

	// Our transients, by their exact prefix with its underscore escaped (ferndockx_ is never
	// ours), and the copy WordPress keeps of each in memory, so nothing of ours answers after.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding this plugin's own transients is the point of uninstall.
	$transients = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_ferndock_' ) . '%', $wpdb->esc_like( '_transient_timeout_ferndock_' ) . '%', $wpdb->esc_like( '_site_transient_ferndock_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_ferndock_' ) . '%' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing this plugin's own transients is the point of uninstall.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_ferndock_' ) . '%', $wpdb->esc_like( '_transient_timeout_ferndock_' ) . '%', $wpdb->esc_like( '_site_transient_ferndock_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_ferndock_' ) . '%' ) );
	foreach ( $transients as $transient ) {
		wp_cache_delete( $transient, 'options' );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	$batch    = 500;
	$ours     = $wpdb->esc_like( '_ferndock_' ) . '%';
	$table_is = static function ( $table ) use ( $wpdb ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- whether WooCommerce's table is there, on uninstall.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	};
	// Each table a batch at a time: up to 500 of the products, orders or lines that still
	// carry a key of ours (the keys $like matches), in no order (what is deleted is never
	// found again, so nothing is sorted and nothing read twice), those keys deleted, and what
	// WordPress and WooCommerce keep in memory of them let go, so nothing of ours answers
	// after. A page that is not full is the last; a delete that removed nothing ends it too.
	$each_batch = static function ( $table, $column, $like, callable $forget ) use ( $wpdb, $batch ) {
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding what carries this plugin's own records, on uninstall, a batch at a time.
			$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE meta_key LIKE %s LIMIT %d', $column, $table, $like, $batch ) ) );
			$found = count( $ids );
			if ( 0 === $found ) {
				break;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- this plugin's own keys: its records, when the owner ticked their removal, and the answers it keeps on products, always.
			$gone = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s AND %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $table, $like, $column ), $ids ) ) );
			foreach ( $ids as $id ) {
				$forget( $id );
			}
			// And what the forgetting made WordPress keep in this request's memory
			// (WooCommerce keeps a key of its own for each product or order it is asked
			// about), so a large shop's uninstall holds one batch, never every one.
			if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( $batch === $found && is_int( $gone ) && $gone > 0 );
	};

	$order_cache = null;
	if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'orders_cache_usage_is_enabled' ) && \Automattic\WooCommerce\Utilities\OrderUtil::orders_cache_usage_is_enabled() && function_exists( 'wc_get_container' ) && class_exists( '\Automattic\WooCommerce\Caches\OrderCache' ) ) {
		$order_cache = wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class );
	}
	$meta_key = class_exists( 'WC_Data' ) && method_exists( 'WC_Data', 'generate_meta_cache_key' );
	// An order, kept as a post or in the order tables: WooCommerce's copy of its keys.
	$forget_order = static function ( $id ) use ( $meta_key, $order_cache ) {
		if ( $meta_key ) {
			wp_cache_delete( WC_Data::generate_meta_cache_key( $id, 'orders' ), 'orders' );
		}
		if ( $order_cache ) {
			$order_cache->remove( $id );
		}
	};
	// A product, a variation or an order kept as a post: what WordPress and WooCommerce keep
	// of its keys. Only keys change, never the post itself, so the post is not read again to
	// clean it (one query per post); the posts' query caches are let go once, after the batch.
	$forget_post = static function ( $id ) use ( $meta_key, $forget_order ) {
		wp_cache_delete( $id, 'post_meta' );
		if ( $meta_key ) {
			// A product's and a variation's keys as WooCommerce keeps them between requests,
			// which a persistent object cache holds until they are deleted.
			wp_cache_delete( WC_Data::generate_meta_cache_key( $id, 'products' ), 'products' );
		}
		$forget_order( $id );
	};

	// Always: the Annex I answer each product keeps (the exact key, never a record).
	$each_batch( $wpdb->postmeta, 'post_id', $wpdb->esc_like( '_ferndock_annex_answer' ), $forget_post );
	wp_cache_set_posts_last_changed();

	if ( ! $remove ) {
		delete_option( 'ferndock_settings' );
		return false;
	}

	// The owner's tick, a batch of 500 at a time, each found by number after the last one
	// read, so a large shop's records never sit in memory at once. Each supplier first, by its
	// type, in every state (the bin too): WordPress deletes its contact and plot file with it.
	$after = 0;
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding this plugin's own suppliers, whatever their state, on uninstall, a batch at a time.
		$suppliers = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND ID > %d ORDER BY ID ASC LIMIT %d', $wpdb->posts, 'ferndock_supplier', $after, $batch ) ) );
		$full      = count( $suppliers ) === $batch;
		foreach ( $suppliers as $supplier ) {
			wp_delete_post( $supplier, true );
			$after = $supplier;
		}
	} while ( $full );

	// Then every key of ours on a product, a variation or an order: each key that opens on
	// _ferndock_, matched with the prefix's own underscores escaped, so a key that only looks
	// like ours (_ferndockx_…, -ferndock_…, ferndock_… with no underscore first) stays.
	// Under both ways WooCommerce keeps orders: the posts table, the order tables (HPOS) and
	// the order line table both share. WooCommerce may be switched off by now, so its tables
	// are named here, each asked for first: a shop that never had one is left alone.
	$each_batch( $wpdb->postmeta, 'post_id', $ours, $forget_post );
	wp_cache_set_posts_last_changed();
	if ( $table_is( $wpdb->prefix . 'wc_orders_meta' ) ) {
		$each_batch( $wpdb->prefix . 'wc_orders_meta', 'order_id', $ours, $forget_order );
	}
	if ( $table_is( $wpdb->prefix . 'woocommerce_order_itemmeta' ) ) {
		$each_batch(
			$wpdb->prefix . 'woocommerce_order_itemmeta',
			'order_item_id',
			$ours,
			static function ( $item ) use ( $meta_key ) {
				wp_cache_delete( $item, 'order_item_meta' );
				wp_cache_delete( 'item-' . $item, 'order-items' );
				if ( $meta_key ) {
					wp_cache_delete( WC_Data::generate_meta_cache_key( $item, 'order-items' ), 'order-items' );
				}
			}
		);
	}
	delete_option( 'ferndock_settings' );
	return true;
};

if ( is_multisite() ) {
	// Every site of the network, 100 at a time in the order they were made, until a page
	// that is not full: never every site in one read, and never only the first 100 either
	// (where get_sites() stops by default). Uninstall deletes no site, so each page starts
	// where the last one ended.
	$ferndock_page = 0;
	do {
		$ferndock_sites = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => 100,
				'offset'  => 100 * $ferndock_page,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);
		foreach ( $ferndock_sites as $ferndock_site_id ) {
			switch_to_blog( (int) $ferndock_site_id );
			$ferndock_uninstall_site();
			restore_current_blog();
		}
		++$ferndock_page;
		$ferndock_full = count( $ferndock_sites ) === 100;
	} while ( $ferndock_full );
	// On a network a site transient lives in the network's own table, once for every site;
	// its copy in memory goes with it.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding this plugin's own transients is the point of uninstall.
	$ferndock_network_transients = $wpdb->get_col( $wpdb->prepare( 'SELECT meta_key FROM %i WHERE site_id = %d AND ( meta_key LIKE %s OR meta_key LIKE %s )', $wpdb->sitemeta, get_current_network_id(), $wpdb->esc_like( '_site_transient_ferndock_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_ferndock_' ) . '%' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing this plugin's own transients is the point of uninstall.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE site_id = %d AND ( meta_key LIKE %s OR meta_key LIKE %s )', $wpdb->sitemeta, get_current_network_id(), $wpdb->esc_like( '_site_transient_ferndock_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_ferndock_' ) . '%' ) );
	foreach ( $ferndock_network_transients as $ferndock_network_transient ) {
		wp_cache_delete( get_current_network_id() . ':' . $ferndock_network_transient, 'site-options' );
	}
} else {
	$ferndock_uninstall_site();
}
