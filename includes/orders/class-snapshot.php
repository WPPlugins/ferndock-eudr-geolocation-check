<?php
/**
 * Each order line's copy of its product's record, taken the moment the line is made.
 *
 * @package Ferndock
 */

namespace Ferndock\Orders;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Ferndock\Annex\Code_Match;
use Ferndock\Products\Fields;
use Ferndock\Products\Supplier_Box;

defined( 'ABSPATH' ) || exit;

/**
 * A line of an order keeps, as WooCommerce line-item meta, what its product's record said
 * on the day of the sale: the HS code, what Annex I said of it (with the table's date), the
 * supplier's name and country, and the statement's reference and verification numbers.
 *
 * It is written once, as the line is first saved — the classic checkout and the Checkout
 * block both make their lines through WooCommerce's own create_order_line_items(), and an
 * order made in wp-admin through WC_Order::add_product(); each saves the new line through
 * WC_Data::save(), which fires `woocommerce_before_order_item_object_save` while the line
 * has no number yet, so the copy goes into the same save, with no write of its own. A line
 * that already has a number is never written again: a later edit or deletion of the
 * product, a status change or a refund leaves the copy as it was. Only a line whose
 * product (or, for a variation, its product) has an HS code or one of the two numbers gets
 * a copy. Ferndock writes none to a refund's lines (WooCommerce 11.4 copies the refunded
 * line's keys onto them itself), and no read of ours counts a refund. The line-item meta
 * table is the same with the order tables (HPOS) on and off.
 */
final class Snapshot {

	/**
	 * The line-item meta, each hidden from the shopper (a leading underscore).
	 */
	const HS_CODE      = '_ferndock_hs_code';
	const ANNEX        = '_ferndock_annex';
	const SUPPLIER     = '_ferndock_supplier_name';
	const COUNTRY      = '_ferndock_country';
	const REFERENCE    = '_ferndock_dds_reference';
	const VERIFICATION = '_ferndock_dds_verification';

	/**
	 * The six, in the order they are written.
	 */
	const KEYS = array( self::HS_CODE, self::ANNEX, self::SUPPLIER, self::COUNTRY, self::REFERENCE, self::VERIFICATION );

	/**
	 * Hook the copy in (once).
	 *
	 * @return void
	 */
	public static function init() {
		if ( false === has_action( 'woocommerce_before_order_item_object_save', array( self::class, 'take' ) ) ) {
			add_action( 'woocommerce_before_order_item_object_save', array( self::class, 'take' ), 10, 1 );
		}
	}

	/**
	 * A line about to be saved: a new product line of an order gets its product's record,
	 * written into the save that is about to happen.
	 *
	 * @param mixed $item The order item.
	 * @return bool Whether a copy was put on the line.
	 */
	public static function take( $item ) {
		if ( ! is_object( $item ) || ! is_a( $item, 'WC_Order_Item_Product' ) || $item->get_id() > 0 ) {
			return false;
		}
		// A line made with a copy already on it (an import of past orders) keeps that copy.
		foreach ( self::KEYS as $key ) {
			if ( $item->meta_exists( $key ) ) {
				return false;
			}
		}
		if ( ! self::is_sale( (int) $item->get_order_id() ) ) {
			return false;
		}
		$copy = self::of( $item->get_product() );
		if ( null === $copy ) {
			return false;
		}
		$item->add_meta_data( self::HS_CODE, $copy['hs_code'], true );
		$item->add_meta_data( self::ANNEX, $copy['annex'], true );
		$item->add_meta_data( self::SUPPLIER, $copy['supplier'], true );
		$item->add_meta_data( self::COUNTRY, $copy['country'], true );
		$item->add_meta_data( self::REFERENCE, $copy['reference'], true );
		$item->add_meta_data( self::VERIFICATION, $copy['verification'], true );
		return true;
	}

	/**
	 * Whether a line of this order is a sale's: a kind WooCommerce counts as an order, or one
	 * not saved yet. A refund (which WooCommerce does not count) is not.
	 *
	 * @param int $order_id The line's order.
	 * @return bool
	 */
	private static function is_sale( $order_id ) {
		if ( $order_id < 1 ) {
			return true;
		}
		$type = OrderUtil::get_order_type( $order_id );
		return null === $type || '' === $type || in_array( $type, wc_get_order_types( 'order-count' ), true );
	}

	/**
	 * What a line of this product keeps: null when the product has no HS code and neither
	 * number (nothing to keep).
	 *
	 * @param mixed $product The product or variation.
	 * @return array{hs_code: string, annex: array{state: string, read_on: string}, supplier: string, country: string, reference: string, verification: string}|null
	 */
	public static function of( $product ) {
		if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) ) {
			return null;
		}
		$record = Fields::record( $product );
		if ( '' === $record['hs_code'] && '' === $record['reference'] && '' === $record['verification'] ) {
			return null;
		}
		$answer   = Code_Match::answer( $record['hs_code'] );
		$supplier = (int) $record['supplier'];
		return array(
			'hs_code'      => (string) $record['hs_code'],
			'annex'        => array(
				'state'   => (string) $answer['state'],
				'read_on' => (string) $answer['read_on'],
			),
			'supplier'     => $supplier > 0 ? Fields::supplier_name( $supplier ) : '',
			'country'      => $supplier > 0 ? Supplier_Box::kept( $supplier )['country'] : '',
			'reference'    => (string) $record['reference'],
			'verification' => (string) $record['verification'],
		);
	}

	/**
	 * A line's copy, each value read back as it must be (anything else written there reads
	 * as empty): null when the line keeps none.
	 *
	 * @param mixed $item The order item.
	 * @return array{hs_code: string, annex: array{state: string, read_on: string}, supplier: string, country: string, reference: string, verification: string}|null
	 */
	public static function read( $item ) {
		if ( ! is_object( $item ) || ! is_a( $item, 'WC_Order_Item_Product' ) || ! $item->meta_exists( self::HS_CODE ) ) {
			return null;
		}
		$annex = $item->get_meta( self::ANNEX, true, 'edit' );
		$state = is_array( $annex ) && isset( $annex['state'] ) && in_array( $annex['state'], array_merge( Code_Match::STATES, array( Code_Match::NO_TABLE ) ), true ) ? (string) $annex['state'] : '';
		$day   = is_array( $annex ) && isset( $annex['read_on'] ) && is_string( $annex['read_on'] ) && 1 === preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $annex['read_on'] ) ? $annex['read_on'] : '';
		return array(
			'hs_code'      => Code_Match::digits( self::text( $item, self::HS_CODE ) ),
			'annex'        => array(
				'state'   => $state,
				'read_on' => $day,
			),
			'supplier'     => self::text( $item, self::SUPPLIER ),
			'country'      => 1 === preg_match( '/\A[A-Z]{2}\z/', self::text( $item, self::COUNTRY ) ) ? self::text( $item, self::COUNTRY ) : '',
			'reference'    => (string) Fields::number( self::text( $item, self::REFERENCE ) ),
			'verification' => (string) Fields::number( self::text( $item, self::VERIFICATION ) ),
		);
	}

	/**
	 * One kept value as text: '' for anything that is not text or a number.
	 *
	 * @param \WC_Order_Item_Product $item The line.
	 * @param string                 $key  Its meta.
	 * @return string
	 */
	private static function text( $item, $key ) {
		$value = $item->get_meta( $key, true, 'edit' );
		return is_scalar( $value ) && ! is_bool( $value ) ? trim( (string) $value ) : '';
	}
}
