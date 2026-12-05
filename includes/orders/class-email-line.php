<?php
/**
 * The statement's numbers in WooCommerce's own order e-mails, read from each line's copy.
 *
 * @package Ferndock
 */

namespace Ferndock\Orders;

use Ferndock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Under the items of WooCommerce's own order e-mails (the shop's new-order e-mail and the
 * customer's on-hold, processing, completed and order-details e-mails; plain text and HTML,
 * the classic templates and the block e-mails alike, which draw the same order details),
 * one line for each order line whose copy (Snapshot) keeps a reference or a verification
 * number: the product's name as the order keeps it, then the numbers as typed. Nothing
 * else: no name of ours, no link. The "email_line" setting turns it off.
 */
final class Email_Line {

	/**
	 * The e-mails that carry the lines.
	 */
	const EMAILS = array( 'new_order', 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );

	/**
	 * Hook the e-mails in (once).
	 *
	 * @return void
	 */
	public static function init() {
		if ( false === has_action( 'woocommerce_email_after_order_table', array( self::class, 'show' ) ) ) {
			add_action( 'woocommerce_email_after_order_table', array( self::class, 'show' ), 10, 4 );
		}
	}

	/**
	 * Whether an e-mail carries the lines: one of WooCommerce's own order e-mails above, and
	 * the setting on.
	 *
	 * @param mixed $email The WC_Email.
	 * @return bool
	 */
	public static function carries( $email ) {
		return is_object( $email ) && is_a( $email, 'WC_Email' ) && is_string( $email->id ) && in_array( $email->id, self::EMAILS, true ) && true === Settings::value( 'email_line' );
	}

	/**
	 * The lines an order's e-mail carries, in the order's own order: one for each line whose
	 * copy keeps a number.
	 *
	 * @param mixed $order The order.
	 * @return string[]
	 */
	public static function lines( $order ) {
		if ( ! is_object( $order ) || ! is_a( $order, 'WC_Order' ) ) {
			return array();
		}
		$out = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$copy = Snapshot::read( $item );
			if ( null === $copy || ( '' === $copy['reference'] && '' === $copy['verification'] ) ) {
				continue;
			}
			$out[] = self::words( (string) $item->get_name(), $copy['reference'], $copy['verification'] );
		}
		return $out;
	}

	/**
	 * One line: the product, then the numbers it has.
	 *
	 * @param string $product      The product's name, as the order keeps it.
	 * @param string $reference    The reference number ('' — none).
	 * @param string $verification The verification number ('' — none).
	 * @return string
	 */
	public static function words( $product, $reference, $verification ) {
		if ( '' !== $reference && '' !== $verification ) {
			/* translators: 1: the product's name, 2: the statement's reference number, 3: its verification number. */
			return sprintf( __( '%1$s — EU deforestation regulation statement: reference %2$s, verification %3$s', 'ferndock-eudr-geolocation-check' ), $product, $reference, $verification );
		}
		if ( '' !== $reference ) {
			/* translators: 1: the product's name, 2: the statement's reference number. */
			return sprintf( __( '%1$s — EU deforestation regulation statement: reference %2$s', 'ferndock-eudr-geolocation-check' ), $product, $reference );
		}
		/* translators: 1: the product's name, 2: the statement's verification number. */
		return sprintf( __( '%1$s — EU deforestation regulation statement: verification %2$s', 'ferndock-eudr-geolocation-check' ), $product, $verification );
	}

	/**
	 * Under the items of an e-mail that carries them, the lines.
	 *
	 * @param mixed $order         The order.
	 * @param mixed $sent_to_admin Whether it goes to the shop.
	 * @param mixed $plain_text    Whether it is plain text.
	 * @param mixed $email         The WC_Email.
	 * @return void
	 */
	public static function show( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		unset( $sent_to_admin );
		if ( ! self::carries( $email ) ) {
			return;
		}
		$lines = self::lines( $order );
		if ( array() === $lines ) {
			return;
		}
		if ( $plain_text ) {
			// Plain text: the words as kept. "&", "<" and ">" go as the entities WooCommerce
			// turns back into their characters after it strips the e-mail's tags (a bare "<"
			// would read as the start of a tag, and esc_html()'s &#039; would be dropped).
			echo wp_kses( str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), implode( "\n", $lines ) ) . "\n\n", array() );
			return;
		}
		echo '<div style="margin:0 0 24px">';
		foreach ( $lines as $line ) {
			echo '<p style="margin:0 0 6px">' . esc_html( $line ) . '</p>';
		}
		echo '</div>';
	}
}
