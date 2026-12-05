<?php
/**
 * The one line Ferndock shows outside its own screens: under its own row on the Plugins
 * screen, when WooCommerce is not running.
 *
 * @package Ferndock
 */

namespace Ferndock\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Notices.
 */
final class Notices {

	/**
	 * Without WooCommerce, one line under Ferndock's own row of the Plugins screen says it
	 * needs it. WordPress itself refuses to switch Ferndock on without WooCommerce
	 * (Requires Plugins); this is for a shop whose WooCommerce went missing afterwards.
	 *
	 * @return string The hook the line is drawn on, for the tests.
	 */
	public static function needs_woocommerce() {
		$hook = 'after_plugin_row_' . plugin_basename( FERNDOCK_FILE );
		if ( false === has_action( $hook, array( self::class, 'needs_woocommerce_row' ) ) ) {
			add_action( $hook, array( self::class, 'needs_woocommerce_row' ), 10, 0 );
		}
		return $hook;
	}

	/**
	 * The line's words.
	 *
	 * @return string
	 */
	public static function needs_woocommerce_words() {
		return __( 'Ferndock needs WooCommerce. Install and activate WooCommerce to use it.', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * The line, drawn as the Plugins screen draws its own line under a plugin's row.
	 *
	 * @return void
	 */
	public static function needs_woocommerce_row() {
		$columns = 4;
		if ( isset( $GLOBALS['wp_list_table'] ) && is_object( $GLOBALS['wp_list_table'] ) && method_exists( $GLOBALS['wp_list_table'], 'get_column_count' ) ) {
			$columns = (int) $GLOBALS['wp_list_table']->get_column_count();
		}
		echo '<tr class="plugin-update-tr active ferndock-needs-woocommerce"><td colspan="' . esc_attr( (string) max( 1, $columns ) ) . '" class="plugin-update colspanchange">';
		echo '<div class="update-message notice inline notice-warning notice-alt" data-ferndock="needs-woocommerce"><p>' . esc_html( self::needs_woocommerce_words() ) . '</p></div>';
		echo '</td></tr>';
	}
}
