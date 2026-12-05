<?php
/**
 * WooCommerce › Ferndock: the one submenu item, its tabs, and the suppliers' own screens
 * shown as part of it.
 *
 * @package Ferndock
 */

namespace Ferndock\Admin;

use Ferndock\Input;
use Ferndock\Products\Supplier;

defined( 'ABSPATH' ) || exit;

/**
 * One submenu item under WooCommerce, and one screen with its tabs: Overview (what
 * Ferndock keeps), Record CSV and Settings, with Suppliers beside them — WordPress's own
 * list and form of Ferndock's supplier type, kept under the same menu item.
 *
 * Ferndock speaks only where the owner works on it: no count, no widget and no message
 * anywhere else in wp-admin.
 */
final class Menu {

	/**
	 * The screen's slug: admin.php?page=ferndock.
	 */
	const PAGE = 'ferndock';

	/**
	 * Who may open the screen: whoever runs the shop (WooCommerce's shop managers and the
	 * site's administrators).
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * The screen's hook suffix, once the menu is made.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hook the menu, the suppliers' place in it, and the screen's own style.
	 *
	 * @return void
	 */
	public static function init() {
		// After WooCommerce's own items (its menu is made at 9, its last items at 70).
		if ( false === has_action( 'admin_menu', array( self::class, 'menu' ) ) ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 80 );
		}
		if ( false === has_filter( 'parent_file', array( self::class, 'parent_file' ) ) ) {
			add_filter( 'parent_file', array( self::class, 'parent_file' ) );
			add_filter( 'submenu_file', array( self::class, 'submenu_file' ), 10, 2 );
		}
		if ( false === has_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) ) ) {
			add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		}
	}

	/**
	 * The one submenu item, under WooCommerce.
	 *
	 * @return string The hook suffix WordPress gave the screen ('' when not allowed).
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Ferndock', 'ferndock-eudr-geolocation-check' ),
			__( 'Ferndock', 'ferndock-eudr-geolocation-check' ),
			self::CAPABILITY,
			self::PAGE,
			array( self::class, 'render' )
		);
		return self::$hook;
	}

	/**
	 * The tabs drawn on Ferndock's own screen, in the order they are shown: each one's name
	 * in the address and its class. Suppliers sits between them as a link to WordPress's
	 * own list (tab_links()).
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		return array(
			'overview' => Screen::class,
			'records'  => Record_Csv::class,
			'settings' => Settings::class,
		);
	}

	/**
	 * Every link of the tab bar, in order: key => array( title, address ).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function tab_links() {
		return array(
			'overview'  => array( Screen::title(), self::url( 'overview' ) ),
			'suppliers' => array( __( 'Suppliers', 'ferndock-eudr-geolocation-check' ), Supplier::list_url() ),
			'records'   => array( Record_Csv::title(), self::url( 'records' ) ),
			'settings'  => array( Settings::title(), self::url( 'settings' ) ),
		);
	}

	/**
	 * The tab the address asks for; Overview for anything else.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return string A key of tabs().
	 */
	public static function current_tab( $from = null ) {
		$tab = Input::address_key( 'tab', $from );
		// Only a tab named as it is (in any case): "../settings" is not the Settings tab.
		$asked = strtolower( Input::address_value( 'tab', $from ) );
		return $tab === $asked && array_key_exists( $tab, self::tabs() ) ? $tab : 'overview';
	}

	/**
	 * The address of a tab.
	 *
	 * @param string $tab A key of tabs().
	 * @return string
	 */
	public static function url( $tab = 'overview' ) {
		$args = array( 'page' => self::PAGE );
		if ( 'overview' !== $tab && array_key_exists( $tab, self::tabs() ) ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Whether the screen being drawn is one of Ferndock's: its own screen, or WordPress's
	 * list and form of its suppliers. Every message and every file Ferndock adds to a
	 * screen asks this first.
	 *
	 * @param \WP_Screen|null $screen The screen (the current one when not given).
	 * @return bool
	 */
	public static function is_our_screen( $screen = null ) {
		if ( null === $screen && function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
		}
		if ( ! is_object( $screen ) || ! isset( $screen->id ) ) {
			return false;
		}
		if ( '' !== self::$hook && self::$hook === $screen->id ) {
			return true;
		}
		return isset( $screen->post_type ) && Supplier::TYPE === $screen->post_type && in_array( $screen->base, array( 'edit', 'post' ), true );
	}

	/**
	 * On the suppliers' list and form, WooCommerce's menu stays open.
	 *
	 * @param string $parent_file The menu WordPress would open.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		return self::on_suppliers() ? 'woocommerce' : $parent_file;
	}

	/**
	 * On the suppliers' list and form, WooCommerce › Ferndock is the item shown as open.
	 *
	 * @param string|null $submenu_file The item WordPress would show as open.
	 * @param string      $parent_file  The menu.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file, $parent_file = '' ) {
		unset( $parent_file );
		return self::on_suppliers() ? self::PAGE : $submenu_file;
	}

	/**
	 * Whether the screen is WordPress's list or form of Ferndock's suppliers.
	 *
	 * @return bool
	 */
	private static function on_suppliers() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return is_object( $screen ) && isset( $screen->post_type ) && Supplier::TYPE === $screen->post_type;
	}

	/**
	 * The screen's own style, on Ferndock's screens only.
	 *
	 * @param string $hook_suffix The screen's hook suffix.
	 * @return bool Whether it was added, for the tests.
	 */
	public static function assets( $hook_suffix = '' ) {
		unset( $hook_suffix );
		if ( ! self::is_our_screen() ) {
			return false;
		}
		wp_enqueue_style( 'ferndock-screen', FERNDOCK_URL . 'assets/css/screen.css', array(), FERNDOCK_VERSION );
		return true;
	}

	/**
	 * The screen: its title, the tab bar, and the chosen tab.
	 *
	 * @param string                    $unused WordPress hands its screens an empty argument.
	 * @param array<string, mixed>|null $from   Values standing in for the address (the tests).
	 * @return void
	 */
	public static function render( $unused = '', $from = null ) {
		unset( $unused );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$tab  = self::current_tab( $from );
		$tabs = self::tabs();
		echo '<div class="wrap ferndock-wrap" data-ferndock-tab="' . esc_attr( $tab ) . '">';
		echo '<h1>' . esc_html__( 'Ferndock', 'ferndock-eudr-geolocation-check' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper woo-nav-tab-wrapper" aria-label="' . esc_attr__( 'Ferndock screens', 'ferndock-eudr-geolocation-check' ) . '">';
		foreach ( self::tab_links() as $key => $link ) {
			$active = $key === $tab;
			echo '<a href="' . esc_url( $link[1] ) . '" class="nav-tab' . ( $active ? ' nav-tab-active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' data-ferndock-tab-link="' . esc_attr( $key ) . '">' . esc_html( $link[0] ) . '</a>';
		}
		echo '</nav>';
		echo '<div class="ferndock-tab" data-ferndock-screen="' . esc_attr( $tab ) . '">';
		call_user_func( array( $tabs[ $tab ], 'render' ), $from );
		echo '</div>';
		echo '</div>';
	}
}
