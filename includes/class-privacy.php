<?php
/**
 * Privacy (ground rule 14): the text Ferndock suggests for the site's privacy policy, and a
 * supplier contact's details in WordPress's own export and erase tools.
 *
 * @package Ferndock
 */

namespace Ferndock;

use Ferndock\Products\Supplier;

defined( 'ABSPATH' ) || exit;

/**
 * A supplier's contact (a name, an e-mail address) is a person's data. WordPress's export
 * tool finds it by that address; its erase tool finds it too, and Ferndock keeps it, saying
 * why: the regulation has a business keep its due diligence information for five years.
 * Nothing of it ever leaves the site.
 */
final class Privacy {

	/**
	 * Ours, among WordPress's exporters and erasers.
	 */
	const KEY = 'ferndock';

	/**
	 * Suppliers read per page of an export or an erase.
	 */
	const PER_PAGE = 50;

	/**
	 * Hook the policy text, the exporter and the eraser.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false === has_action( 'admin_init', array( self::class, 'policy' ) ) ) {
			add_action( 'admin_init', array( self::class, 'policy' ) );
		}
		if ( false === has_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) ) ) {
			add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		}
	}

	/**
	 * The text Ferndock suggests for the site's privacy policy.
	 *
	 * @return string
	 */
	public static function policy_text() {
		return __( 'Ferndock keeps, in this site\'s own database, the name and e-mail address of each supplier contact the shop types in, the producers named in each supplier\'s plot file, and on each product and each order line the numbers of the statement that covers it. It keeps nothing about a shopper, and nothing of it is sent anywhere.', 'ferndock-eudr-geolocation-check' )
			. "\n\n"
			. self::retained_words();
	}

	/**
	 * Why a supplier contact stays when someone asks for their data to be erased.
	 *
	 * @return string
	 */
	public static function retained_words() {
		return __( 'Regulation (EU) 2023/1115 has a business keep its due diligence information, the name and e-mail address of each supplier among it, for five years (Article 12). Ferndock keeps a supplier\'s contact until the shop deletes that supplier, or deletes Ferndock with "Also delete all of Ferndock\'s data" ticked.', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * The policy text, offered on WordPress's Privacy screen.
	 *
	 * @return bool Whether it was offered.
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return false;
		}
		wp_add_privacy_policy_content( __( 'Ferndock', 'ferndock-eudr-geolocation-check' ), wp_kses_post( wpautop( self::policy_text(), false ) ) );
		return true;
	}

	/**
	 * Ours, among WordPress's exporters.
	 *
	 * @param array<string, array<string, mixed>> $exporters The exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function exporters( $exporters ) {
		$exporters              = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'Ferndock suppliers', 'ferndock-eudr-geolocation-check' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Ours, among WordPress's erasers.
	 *
	 * @param array<string, array<string, mixed>> $erasers The erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function erasers( $erasers ) {
		$erasers              = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => __( 'Ferndock suppliers', 'ferndock-eudr-geolocation-check' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Each supplier whose contact has this address, with what Ferndock keeps of the contact.
	 *
	 * @param string $email The address.
	 * @param int    $page  The page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ) {
		$found = self::suppliers( $email, $page );
		$data  = array();
		foreach ( $found as $id ) {
			$fields = array(
				array(
					'name'  => __( 'Supplier', 'ferndock-eudr-geolocation-check' ),
					'value' => get_the_title( $id ),
				),
			);
			// The contact's values only: never the supplier's plot file (Supplier::fields()).
			$kept = Supplier::fields( $id, array_keys( self::contact_fields() ) );
			foreach ( self::contact_fields() as $key => $label ) {
				$value = isset( $kept[ $key ] ) ? $kept[ $key ] : '';
				if ( is_string( $value ) && '' !== $value ) {
					$fields[] = array(
						'name'  => $label,
						'value' => $value,
					);
				}
			}
			$producers = Plots\Plot_File::producers( $id );
			if ( $producers ) {
				$fields[] = array(
					'name'  => __( 'Producers named in the plot file', 'ferndock-eudr-geolocation-check' ),
					'value' => implode( ', ', $producers ),
				);
			}
			$data[] = array(
				'group_id'    => 'ferndock-suppliers',
				'group_label' => __( 'Ferndock suppliers', 'ferndock-eudr-geolocation-check' ),
				'item_id'     => 'ferndock-supplier-' . $id,
				'data'        => $fields,
			);
		}
		return array(
			'data' => $data,
			'done' => count( $found ) < self::PER_PAGE,
		);
	}

	/**
	 * Each supplier whose contact has this address is kept, and the reply says so: nothing
	 * is removed, and every such supplier is counted as retained, with the reason.
	 *
	 * @param string $email The address.
	 * @param int    $page  The page, from 1.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ) {
		$found    = self::suppliers( $email, $page );
		$messages = array();
		if ( $found ) {
			$messages[] = self::retained_words();
		}
		return array(
			'items_removed'  => false,
			'items_retained' => (bool) $found,
			'messages'       => $messages,
			'done'           => count( $found ) < self::PER_PAGE,
		);
	}

	/**
	 * What Ferndock keeps of a supplier's contact: its key => what the export calls it.
	 *
	 * @return array<string, string>
	 */
	private static function contact_fields() {
		return array(
			'_ferndock_contact_name'  => __( 'Contact name', 'ferndock-eudr-geolocation-check' ),
			'_ferndock_contact_email' => __( 'Contact e-mail address', 'ferndock-eudr-geolocation-check' ),
			'_ferndock_country'       => __( 'Country of production', 'ferndock-eudr-geolocation-check' ),
		);
	}

	/**
	 * The suppliers (in any state, the bin too) whose contact has this address, one page.
	 *
	 * @param string $email The address.
	 * @param int    $page  The page, from 1.
	 * @return int[]
	 */
	private static function suppliers( $email, $page ) {
		$email = sanitize_email( (string) $email );
		if ( '' === $email ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => Supplier::TYPE,
					'post_status' => array_keys( get_post_stati() ),
					'numberposts' => self::PER_PAGE,
					'paged'       => max( 1, (int) $page ),
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'fields'      => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- WordPress's privacy tools find a person by e-mail address; the supplier's contact address is where Ferndock keeps it.
					'meta_query'  => array(
						array(
							'key'   => '_ferndock_contact_email',
							'value' => $email,
						),
					),
				)
			)
		);
	}
}
