<?php
/**
 * Plugin Name:          Ferndock – EUDR Geolocation Check
 * Description:          EUDR due diligence records on WooCommerce products: which HS codes Annex I lists, the plot check before you upload, and the statement numbers on each order.
 * Version:              1.0.0
 * Requires at least:    7.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 11.0
 * WC tested up to:      11.3
 * Author:               lalokupfer
 * Author URI:           https://profiles.wordpress.org/lalokupfer/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ferndock-eudr-geolocation-check
 *
 * Ferndock keeps what it needs in the site's own database: one settings option, the
 * version it last ran, its suppliers (a post type of its own) and, on each product and
 * order line, the numbers the shop typed. It writes no setting of WordPress, WooCommerce,
 * the theme or any other plugin, sends no mail and asks nothing of any other server.
 *
 * @package Ferndock
 */

namespace Ferndock;

// Every file starts here: a direct request to a plugin file must not run it.
defined( 'ABSPATH' ) || exit;

define( 'FERNDOCK_VERSION', '1.0.0' );
define( 'FERNDOCK_FILE', __FILE__ );
define( 'FERNDOCK_DIR', plugin_dir_path( __FILE__ ) );
define( 'FERNDOCK_URL', plugin_dir_url( __FILE__ ) );
// The most characters a statement's reference or verification number may have: kept as typed.
define( 'FERNDOCK_REF_MAX', 64 );
// The plot file check's own limits, each at or below what the EU states: the
// largest plot file read (the EU takes at most 25 MB of plot files for one statement), the
// most plots checked in one file (the EU takes at most 10,000 producers for one statement),
// the most points of one polygon checked for crossing lines (the EU states no limit), and
// how deeply a file may nest its brackets and braces (a plot file needs about 8).
define( 'FERNDOCK_PLOT_MAX_BYTES', 2097152 );
define( 'FERNDOCK_PLOT_MAX_FEATURES', 10000 );
define( 'FERNDOCK_PLOT_MAX_VERTICES', 2000 );
define( 'FERNDOCK_PLOT_MAX_DEPTH', 32 );
// The most order lines one record CSV holds: the screen offers the rest as the next files.
define( 'FERNDOCK_CSV_MAX_ROWS', 5000 );

/**
 * Load this plugin's classes, and only this plugin's.
 *
 * `Ferndock\Plugin` is `includes/class-plugin.php` (lower case, a class- prefix, an
 * underscore read as a hyphen), and one level of namespace below it is a folder of the
 * same name in lower case: `Ferndock\Products\Supplier` is
 * `includes/products/class-supplier.php`. A name outside the namespace is left at once, so
 * other plugins' classes cost nothing here, and a name that is not a plain class name
 * never becomes part of a path.
 *
 * @param string $class_name Fully qualified class name being loaded.
 * @return void
 */
function ferndock_autoload( $class_name ) {
	$prefix = __NAMESPACE__ . '\\';
	if ( ! is_string( $class_name ) || 0 !== strpos( $class_name, $prefix ) ) {
		return;
	}
	$short = substr( $class_name, strlen( $prefix ) );
	// Letters, digits and underscores, with at most one folder: a slash, a dot or a deeper
	// namespace is refused.
	if ( ! preg_match( '/^(?:([A-Za-z0-9]+)\\\\)?([A-Za-z0-9_]+)\z/', $short, $m ) ) {
		return;
	}
	$folder = '' === $m[1] ? '' : strtolower( $m[1] ) . '/';
	$file   = FERNDOCK_DIR . 'includes/' . $folder . 'class-' . str_replace( '_', '-', strtolower( $m[2] ) ) . '.php';
	if ( is_readable( $file ) ) {
		require_once $file;
	}
}
spl_autoload_register( __NAMESPACE__ . '\\ferndock_autoload' );

register_activation_hook( FERNDOCK_FILE, array( Plugin::class, 'activate' ) );
register_deactivation_hook( FERNDOCK_FILE, array( Plugin::class, 'deactivate' ) );

// WooCommerce asks every plugin, before it starts, which of its features the plugin works
// with: the order tables (HPOS) and the Checkout block.
add_action( 'before_woocommerce_init', array( Plugin::class, 'declare_compatibility' ) );

// Booted on `init`, never earlier: translations may not be loaded before `init`
// (WordPress warns about it), and every screen is translated.
add_action( 'init', array( Plugin::class, 'boot' ), 0 );
