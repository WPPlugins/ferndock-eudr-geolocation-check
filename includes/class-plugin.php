<?php
/**
 * Lifecycle: the WooCommerce declarations, activation, upgrades, and wiring every part to
 * its hooks.
 *
 * @package Ferndock
 */

namespace Ferndock;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's entry points.
 */
final class Plugin {

	/**
	 * Option holding the plugin version last run on this site. It is read on every request
	 * (maybe_upgrade()), so it is kept with the options WordPress loads at once: a few
	 * bytes, and no query of its own on any page. The settings option is not.
	 */
	const VERSION_OPTION = 'ferndock_version';

	/**
	 * The two WooCommerce features Ferndock works with: the order tables (it will read and
	 * write orders only through WooCommerce's own functions, so both order stores work) and
	 * the Checkout block. Called on before_woocommerce_init.
	 *
	 * @return bool Whether WooCommerce was there to be told.
	 */
	public static function declare_compatibility() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return false;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FERNDOCK_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FERNDOCK_FILE, true );
		return true;
	}

	/**
	 * Whether WooCommerce is running. Ferndock keeps its records on WooCommerce's products
	 * and orders, so without it Ferndock does nothing at all.
	 *
	 * @return bool
	 */
	public static function woocommerce_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Activation: the upgrade steps of a fresh install, and the background read of every
	 * product's Annex I answer (Admin\Products_List::start_read()), since products may have
	 * changed while Ferndock was off. No setting is written (the defaults apply on read), no
	 * page is made. On a network activation each site runs the steps, and starts its read,
	 * on its own first request (maybe_upgrade()).
	 *
	 * @return void
	 */
	public static function activate() {
		if ( ! self::maybe_upgrade() ) {
			Admin\Products_List::start_read();
		}
	}

	/**
	 * Deactivation: the background read's waiting run taken away (wp_unschedule_hook), and
	 * nothing else: every setting, supplier, answer and number stays as it was. Switched off
	 * for a whole network, WordPress runs this once, so every site's run is taken away here:
	 * the network's sites 100 at a time, in the order they were made, until a page that is
	 * not full.
	 *
	 * @param bool $network_wide Whether it was switched off for the whole network.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		if ( true !== $network_wide || ! is_multisite() ) {
			Admin\Products_List::stop_read();
			return;
		}
		$page = 0;
		do {
			$sites = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => 100 * $page,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				Admin\Products_List::stop_read();
				restore_current_blog();
			}
			$found = count( $sites );
			++$page;
		} while ( 100 === $found );
	}

	/**
	 * Run the upgrade steps when the code is newer than what the site last ran.
	 *
	 * An update through the WordPress updater never runs the activation hook, and on a
	 * network a site created after activation never ran it either, so the version stored on
	 * each site, compared with FERNDOCK_VERSION (which the build keeps equal to the header
	 * and the readme), decides. Each new version reads every product's Annex I answer again
	 * in the background: its Annex I table may differ.
	 *
	 * @return bool Whether an upgrade ran.
	 */
	public static function maybe_upgrade() {
		$stored = get_option( self::VERSION_OPTION, '' );
		// A damaged value (a list, a number) reads as no version: every step runs again.
		$stored = is_string( $stored ) ? $stored : '';
		if ( FERNDOCK_VERSION === $stored ) {
			return false;
		}
		self::upgrade( $stored );
		update_option( self::VERSION_OPTION, FERNDOCK_VERSION, true );
		Admin\Products_List::start_read();
		return true;
	}

	/**
	 * The upgrade steps, each keyed by the version that introduced it.
	 *
	 * A step runs when the site comes from an older version ('' = a fresh install). Steps
	 * must be safe to run twice: an interrupted upgrade runs again on the next request. A
	 * site that comes back from a NEWER version (a downgrade) runs none.
	 *
	 * @param string $from Version stored on the site before this upgrade, '' if none.
	 * @return string[] The steps that ran, for the tests.
	 */
	public static function upgrade( $from ) {
		$ran  = array();
		$from = is_string( $from ) ? $from : '';
		foreach ( self::steps() as $version => $step ) {
			if ( '' !== $from && version_compare( $from, $version, '>=' ) ) {
				continue;
			}
			call_user_func( $step );
			$ran[] = $version;
		}
		return $ran;
	}

	/**
	 * Every upgrade step. The settings merge their defaults on read (Settings::get()), so a
	 * new setting needs no step; a step is for data that must change shape. 0.1.0 has none.
	 *
	 * @return array<string, callable>
	 */
	public static function steps() {
		return array();
	}

	/**
	 * Wire everything up: each part of Ferndock hooks itself in here. Without WooCommerce
	 * nothing is wired at all, but one line on the Plugins screen that says Ferndock needs
	 * it.
	 *
	 * @return bool Whether Ferndock started.
	 */
	public static function boot() {
		if ( ! self::woocommerce_active() ) {
			if ( is_admin() ) {
				Admin\Notices::needs_woocommerce();
			}
			return false;
		}
		self::maybe_upgrade();
		if ( false === has_filter( 'is_protected_meta', array( self::class, 'hidden_meta' ) ) ) {
			add_filter( 'is_protected_meta', array( self::class, 'hidden_meta' ), 10, 2 );
		}
		// The suppliers: a type of post of Ferndock's own, on WordPress's own list and form.
		Products\Supplier::init();
		// Each product's Annex I answer, kept as its codes change wherever they change, and
		// the background read of the products that were there before.
		Admin\Products_List::watch();
		// A supplier contact's name and e-mail in WordPress's own export and erase tools.
		Privacy::init();
		// Each order line's copy of its product's record, taken as the line is made (the
		// checkout, the Checkout block, wp-admin), and its numbers in WooCommerce's order e-mails.
		Orders\Snapshot::init();
		Orders\Email_Line::init();
		if ( is_admin() ) {
			Admin\Menu::init();
			Admin\Settings::init();
			// The Record CSV tab's two files, on admin-post.php.
			Admin\Record_Csv::init();
			// The record on each product and each variation, in WooCommerce's own editor.
			Products\Fields::init();
			// A supplier's country of production and contact, on its own form.
			Products\Supplier_Box::init();
			// A supplier's plot file, on its own form: checked at once, kept in the database, downloadable unchanged.
			Plots\Plot_File::init();
			// What Annex I says of each product's HS code, in a column of the Products list and its filter.
			Admin\Products_List::init();
		}
		return true;
	}

	/**
	 * Our own keys (_ferndock_…) stay out of the Custom Fields box: each is set on
	 * Ferndock's own fields, and an order line's copy is never changed by hand.
	 *
	 * @param bool   $is_protected Whether the key is hidden already.
	 * @param string $meta_key     The key.
	 * @return bool
	 */
	public static function hidden_meta( $is_protected, $meta_key ) {
		return 0 === strpos( (string) $meta_key, '_ferndock_' ) ? true : (bool) $is_protected;
	}
}
