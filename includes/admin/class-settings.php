<?php
/**
 * The Settings tab: the statement numbers in the order e-mail, and what happens to the
 * records when Ferndock is deleted.
 *
 * @package Ferndock
 */

namespace Ferndock\Admin;

use Ferndock\Input;
use Ferndock\Settings as Stored;

defined( 'ABSPATH' ) || exit;

/**
 * The Settings tab: one plain form, sent to admin-post.php, saved by whoever runs the
 * shop, behind a nonce of its own.
 */
final class Settings {

	/**
	 * The form's action (admin-post.php?action=…) and its nonce's action.
	 */
	const ACTION = 'ferndock_settings';

	/**
	 * The form's nonce field.
	 */
	const NONCE_FIELD = 'ferndock_settings_nonce';

	/**
	 * Each tick of the form: the setting => its field.
	 */
	const TICKS = array(
		'email_line'     => 'ferndock_email_line',
		'remove_records' => 'ferndock_remove_records',
	);

	/**
	 * Hook the save in.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false === has_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) ) ) {
			add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		}
	}

	/**
	 * The tab's title.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Settings', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * The tab.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return void
	 */
	public static function render( $from = null ) {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		$s = Stored::get();
		echo '<h2>' . esc_html( self::title() ) . '</h2>';

		$said = Input::address_key( 'ferndock_saved', $from );
		if ( 'saved' === $said ) {
			echo '<div class="notice notice-success inline" data-ferndock="saved"><p>' . esc_html__( 'Your settings are saved.', 'ferndock-eudr-geolocation-check' ) . '</p></div>';
		} elseif ( 'refused' === $said ) {
			echo '<div class="notice notice-error inline" data-ferndock="refused"><p>' . esc_html__( 'Nothing was changed: the form had expired, or you may not change these settings. Open the screen again and save once more.', 'ferndock-eudr-geolocation-check' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ferndock-settings" data-ferndock="settings-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION, self::NONCE_FIELD, false );

		echo '<fieldset class="ferndock-settings__group" data-ferndock-setting="email_line"><legend><h3>' . esc_html__( 'The order e-mail', 'ferndock-eudr-geolocation-check' ) . '</h3></legend>';
		self::tick( 'ferndock-email-line', self::TICKS['email_line'], $s['email_line'], __( 'Show the statement\'s numbers under each product in WooCommerce\'s order e-mails', 'ferndock-eudr-geolocation-check' ) );
		echo '</fieldset>';

		echo '<fieldset class="ferndock-settings__group" data-ferndock-setting="remove_records"><legend><h3>' . esc_html__( 'When Ferndock is deleted', 'ferndock-eudr-geolocation-check' ) . '</h3></legend>';
		self::tick( 'ferndock-remove-records', self::TICKS['remove_records'], $s['remove_records'], __( 'Also delete all of Ferndock\'s data: the suppliers, the numbers on each product and the copy on each order line', 'ferndock-eudr-geolocation-check' ) );
		echo '<p class="description">' . esc_html__( 'Off: everything Ferndock kept stays when Ferndock is deleted, and only its settings go. A shop keeps these records for five years. Turning Ferndock off never removes anything.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		echo '</fieldset>';

		submit_button( __( 'Save settings', 'ferndock-eudr-geolocation-check' ) );
		echo '</form>';
	}

	/**
	 * A tick and its label.
	 *
	 * @param string $id    Its id.
	 * @param string $name  Its field.
	 * @param bool   $on    Whether it is ticked.
	 * @param string $words Its label.
	 * @return void
	 */
	private static function tick( $id, $name, $on, $words ) {
		echo '<p class="ferndock-tick"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . '> ';
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $words ) . '</label></p>';
	}

	/**
	 * Save the form, when its nonce is good and the person runs the shop. A tick sent is
	 * on; a tick left out is off, as a browser sends an unticked box.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the form (the tests).
	 * @return string saved, or refused.
	 */
	public static function save( $from = null ) {
		$nonce = Input::form_value( self::NONCE_FIELD, $from );
		if ( '' === $nonce || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::ACTION ) || ! current_user_can( Menu::CAPABILITY ) ) {
			return 'refused';
		}
		$changes = array();
		foreach ( self::TICKS as $key => $field ) {
			$changes[ $key ] = '1' === Input::form_value( $field, $from );
		}
		Stored::update( $changes );
		return 'saved';
	}

	/**
	 * The form's address: save, then back to the tab, saying what happened.
	 *
	 * @return void
	 */
	public static function handle() {
		$said = self::save();
		wp_safe_redirect( add_query_arg( 'ferndock_saved', $said, Menu::url( 'settings' ) ) );
		exit;
	}
}
