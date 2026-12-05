<?php
/**
 * The record on each product and each variation: its HS code, its supplier and the numbers
 * of the statement that covers it.
 *
 * @package Ferndock
 */

namespace Ferndock\Products;

use Ferndock\Annex\Code_Match;
use Ferndock\Input;
use Ferndock\Plots\Plot_File;

defined( 'ABSPATH' ) || exit;

/**
 * One small box in WooCommerce's General tab of the product editor, and the same fields in
 * each variation's panel: the HS code (4 to 10 digits, spaces and dots left out), the
 * supplier (one of Ferndock's, or none), and the statement's reference and verification
 * numbers, kept as typed. Under them, what Annex I says of the code (Code_Match), as of the
 * last save. Saved with the product by a person who may edit that product, with Ferndock's
 * own nonce. A variation's field left empty is its product's; an HS code
 * left empty everywhere is WooCommerce's own commodity code, where the shop typed one.
 */
final class Fields {

	/**
	 * Where each field is kept, on the product or the variation.
	 */
	const HS_CODE      = '_ferndock_hs_code';
	const SUPPLIER     = '_ferndock_supplier';
	const REFERENCE    = '_ferndock_dds_reference';
	const VERIFICATION = '_ferndock_dds_verification';

	/**
	 * Each field's name in the form => where it is kept.
	 */
	const FORM = array(
		'hs_code'      => self::HS_CODE,
		'supplier'     => self::SUPPLIER,
		'reference'    => self::REFERENCE,
		'verification' => self::VERIFICATION,
	);

	/**
	 * The product box's nonce action and its field.
	 */
	const NONCE       = 'ferndock_product_record';
	const NONCE_FIELD = 'ferndock_record_nonce';

	/**
	 * A variation panel's nonce action and its field (one in each panel, the same value).
	 */
	const VARIATION_NONCE       = 'ferndock_variation_record';
	const VARIATION_NONCE_FIELD = 'ferndock_variation_nonce';

	/**
	 * The variations' rows in the form (ferndock_v[3][hs_code]), and the field that says a
	 * row's panel was sent.
	 */
	const ROWS = 'ferndock_v';
	const SENT = 'sent';

	/**
	 * The fewest and the most digits of an HS code: a heading has 4, a TARIC code 10.
	 */
	const HS_MIN = 4;
	const HS_MAX = 10;

	/**
	 * The most suppliers the select offers.
	 */
	const SUPPLIERS_MAX = 500;

	/**
	 * Hook the box and the variations' fields in, once.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false !== has_action( 'woocommerce_product_options_general_product_data', array( self::class, 'panel' ) ) ) {
			return;
		}
		// WooCommerce 11.3's own code, read on the box: the General tab ends with this hook,
		// and its save sets every field on the product object, fires
		// woocommerce_admin_process_product_object, then saves the product once.
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
		// Each variation's panel ends with this hook; its save fires
		// woocommerce_admin_process_variation_object with the variation and its row.
		add_action( 'woocommerce_product_after_variable_attributes', array( self::class, 'variation_panel' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( self::class, 'save_variation' ), 10, 2 );
	}

	/**
	 * The box, in the General tab of the product being edited.
	 *
	 * @param mixed $product_id The product (the product being edited when not given).
	 * @return void
	 */
	public static function panel( $product_id = null ) {
		// WooCommerce fires the hook with nothing, and WordPress then hands it one empty
		// string: anything but a product's number means the product being edited.
		$product_id = is_numeric( $product_id ) ? (int) $product_id : 0;
		if ( $product_id < 1 ) {
			$product_id = (int) get_the_ID();
		}
		$product = $product_id > 0 ? wc_get_product( $product_id ) : null;
		if ( ! is_object( $product ) || ! current_user_can( 'edit_product', $product_id ) ) {
			return;
		}
		$own    = self::kept( $product );
		$record = self::record( $product );
		echo '<div class="options_group ferndock-record" data-ferndock="product-record">';
		wp_nonce_field( self::NONCE, self::NONCE_FIELD, false );
		echo '<p class="form-field ferndock-record__title"><strong>' . esc_html__( 'Ferndock: EUDR record', 'ferndock-eudr-geolocation-check' ) . '</strong></p>';

		$hs_help = self::hs_words();
		if ( '' === $own['hs_code'] && 'woocommerce' === $record['hs_from'] ) {
			/* translators: %s: the commodity code typed in WooCommerce's own Shipping tab. */
			$hs_help .= ' ' . sprintf( __( 'Left empty, Ferndock uses the commodity code in WooCommerce\'s Shipping tab: %s.', 'ferndock-eudr-geolocation-check' ), $record['hs_code'] );
		}
		self::text_field( 'ferndock-hs-code', 'ferndock_hs_code', __( 'HS code', 'ferndock-eudr-geolocation-check' ), $own['hs_code'], '' === $own['hs_code'] ? $record['hs_code'] : '', $hs_help, 20, 'numeric' );
		self::supplier_field( 'ferndock-supplier', 'ferndock_supplier', self::chosen( $product ), __( 'None', 'ferndock-eudr-geolocation-check' ) );
		Plot_File::show_summary( $record['supplier'] );
		self::text_field( 'ferndock-reference', 'ferndock_reference', __( 'Statement reference number', 'ferndock-eudr-geolocation-check' ), $own['reference'], '', '', FERNDOCK_REF_MAX, 'text' );
		self::text_field( 'ferndock-verification', 'ferndock_verification', __( 'Statement verification number', 'ferndock-eudr-geolocation-check' ), $own['verification'], '', self::numbers_words(), FERNDOCK_REF_MAX, 'text' );
		Code_Match::show( Code_Match::answer( $record['hs_code'] ) );
		echo '</div>';
	}

	/**
	 * The same fields in one variation's panel, each left empty showing its product's.
	 *
	 * @param mixed $loop      The variation's row in WooCommerce's list.
	 * @param mixed $data      WooCommerce's data of the variation (unused).
	 * @param mixed $variation The variation's post.
	 * @return void
	 */
	public static function variation_panel( $loop, $data = null, $variation = null ) {
		unset( $data );
		$row    = is_numeric( $loop ) ? (int) $loop : -1;
		$id     = is_object( $variation ) && isset( $variation->ID ) ? (int) $variation->ID : 0;
		$parent = $id > 0 ? (int) wp_get_post_parent_id( $id ) : 0;
		$object = $id > 0 ? wc_get_product( $id ) : null;
		if ( $row < 0 || ! is_object( $object ) || ! current_user_can( 'edit_product', $parent ) ) {
			return;
		}
		$own     = self::kept( $object );
		$product = self::record( $parent );
		$name    = static function ( $field ) use ( $row ) {
			return self::ROWS . '[' . $row . '][' . $field . ']';
		};
		echo '<div class="ferndock-record ferndock-record--variation" data-ferndock="variation-record" data-ferndock-row="' . esc_attr( (string) $row ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::VARIATION_NONCE_FIELD ) . '" value="' . esc_attr( wp_create_nonce( self::VARIATION_NONCE ) ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $name( self::SENT ) ) . '" value="1">';
		echo '<p class="form-row form-row-full ferndock-record__title"><strong>' . esc_html__( 'Ferndock: EUDR record', 'ferndock-eudr-geolocation-check' ) . '</strong> <span class="description">' . esc_html__( 'A field left empty is the product\'s.', 'ferndock-eudr-geolocation-check' ) . '</span></p>';
		$supplier_name = $product['supplier'] > 0 ? self::supplier_name( $product['supplier'] ) : '';
		/* translators: %s: the supplier's name. */
		$same = '' === $supplier_name ? __( 'As the product: none', 'ferndock-eudr-geolocation-check' ) : sprintf( __( 'As the product: %s', 'ferndock-eudr-geolocation-check' ), $supplier_name );
		self::text_field( 'ferndock-v' . $row . '-hs-code', $name( 'hs_code' ), __( 'HS code', 'ferndock-eudr-geolocation-check' ), $own['hs_code'], $product['hs_code'], self::hs_words(), 20, 'numeric', 'form-row form-row-first' );
		self::supplier_field( 'ferndock-v' . $row . '-supplier', $name( 'supplier' ), self::chosen( $object ), $same, 'form-row form-row-last' );
		$record = self::record( $object );
		Plot_File::show_summary( $record['supplier'], 'form-row form-row-full' );
		self::text_field( 'ferndock-v' . $row . '-reference', $name( 'reference' ), __( 'Statement reference number', 'ferndock-eudr-geolocation-check' ), $own['reference'], $product['reference'], '', FERNDOCK_REF_MAX, 'text', 'form-row form-row-first' );
		self::text_field( 'ferndock-v' . $row . '-verification', $name( 'verification' ), __( 'Statement verification number', 'ferndock-eudr-geolocation-check' ), $own['verification'], $product['verification'], '', FERNDOCK_REF_MAX, 'text', 'form-row form-row-last' );
		echo '<p class="form-row form-row-full description">' . esc_html( self::numbers_words() ) . '</p>';
		Code_Match::show( Code_Match::answer( $record['hs_code'] ), 'form-row form-row-full' );
		echo '</div>';
	}

	/**
	 * Keep the box's fields with the product, when its nonce is good and the person may
	 * edit the product. A field that cannot be kept as typed keeps what it had, and the
	 * editor says why at the top after the save.
	 *
	 * @param mixed                     $product The product being saved.
	 * @param array<string, mixed>|null $from    Values standing in for the form (the tests).
	 * @return array{said: string, refused: string[]} said: saved, unchanged or refused.
	 */
	public static function save( $product, $from = null ) {
		if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) || $product->is_type( 'variation' ) ) {
			return self::said( 'unchanged' );
		}
		$nonce = Input::form_value( self::NONCE_FIELD, $from );
		// The box was not sent (another tool saving the product): nothing of ours changes.
		if ( '' === $nonce ) {
			return self::said( 'unchanged' );
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::NONCE ) || ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return self::said( 'refused' );
		}
		$typed = array();
		foreach ( array_keys( self::FORM ) as $field ) {
			$typed[ $field ] = Input::form_value( 'ferndock_' . $field, $from );
		}
		$said = self::keep( $product, $typed );
		foreach ( $said['refused'] as $field ) {
			self::say( self::refused_words( $field ) );
		}
		return $said;
	}

	/**
	 * Keep one variation's fields, as its panel says, when the panel's nonce is good and the
	 * person may edit the product. A panel that was not sent (another tool saving the
	 * variation) leaves its fields as they were.
	 *
	 * @param mixed                     $variation The variation being saved.
	 * @param mixed                     $row       Its row in the form.
	 * @param array<string, mixed>|null $from      Values standing in for the form (the tests).
	 * @return array{said: string, refused: string[]} said: saved, unchanged or refused.
	 */
	public static function save_variation( $variation, $row = null, $from = null ) {
		if ( ! is_object( $variation ) || ! is_a( $variation, 'WC_Product_Variation' ) || ! is_numeric( $row ) ) {
			return self::said( 'unchanged' );
		}
		$rows = Input::form_rows( self::ROWS, $from );
		$mine = isset( $rows[ (int) $row ] ) ? $rows[ (int) $row ] : array();
		if ( '1' !== Input::form_value( self::SENT, $mine ) ) {
			return self::said( 'unchanged' );
		}
		$nonce = Input::form_value( self::VARIATION_NONCE_FIELD, $from );
		if ( '' === $nonce || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::VARIATION_NONCE ) || ! current_user_can( 'edit_product', $variation->get_parent_id() ) ) {
			return self::said( 'refused' );
		}
		$typed = array();
		foreach ( array_keys( self::FORM ) as $field ) {
			$typed[ $field ] = Input::form_value( $field, $mine );
		}
		$said = self::keep( $variation, $typed );
		$at   = $variation->get_id();
		foreach ( $said['refused'] as $field ) {
			/* translators: 1: the variation's number in the shop, 2: what was not changed and why. */
			self::say( sprintf( __( 'Variation #%1$d: %2$s', 'ferndock-eudr-geolocation-check' ), $at, self::refused_words( $field ) ) );
		}
		return $said;
	}

	/**
	 * A product's or a variation's record as the shop sees it: each field its own, or, left
	 * empty on a variation, its product's; an HS code left empty everywhere is WooCommerce's
	 * own commodity code (a variation's own, else its product's), where the shop typed one.
	 *
	 * @param mixed $product A product, a variation, or the number of one.
	 * @return array{hs_code: string, hs_from: string, supplier: int, reference: string, verification: string}
	 *         hs_from: own, product, woocommerce or none.
	 */
	public static function record( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( (int) $product ) : $product;
		if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) ) {
			return array_merge( self::blank(), array( 'hs_from' => 'none' ) );
		}
		$record = array_merge( self::kept( $product ), array( 'hs_from' => 'own' ) );
		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : null;
		if ( is_object( $parent ) && is_a( $parent, 'WC_Product' ) ) {
			$theirs = self::kept( $parent );
			foreach ( $theirs as $field => $value ) {
				if ( '' === $record[ $field ] || 0 === $record[ $field ] ) {
					$record[ $field ] = $value;
					if ( 'hs_code' === $field && '' !== $value ) {
						$record['hs_from'] = 'product';
					}
				}
			}
		}
		if ( '' === $record['hs_code'] ) {
			$record['hs_code'] = self::woocommerce_code( $product );
			$record['hs_from'] = '' === $record['hs_code'] ? 'none' : 'woocommerce';
		}
		return $record;
	}

	/**
	 * What a product or a variation keeps of its own, each value read back as it must be
	 * (anything else written there reads as empty).
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return array{hs_code: string, supplier: int, reference: string, verification: string}
	 */
	public static function kept( $product ) {
		$out = self::blank();
		foreach ( self::FORM as $field => $key ) {
			$value = $product->get_meta( $key, true, 'edit' );
			$value = is_scalar( $value ) ? self::clean( $field, (string) $value ) : null;
			if ( null !== $value ) {
				$out[ $field ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The supplier a product or variation keeps, as its select shows it: one in the bin
	 * too (it stays chosen until the shop picks another), never anything but a supplier.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return int 0 — none.
	 */
	private static function chosen( $product ) {
		$kept = $product->get_meta( self::SUPPLIER, true, 'edit' );
		if ( ! is_scalar( $kept ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', (string) $kept ) ) {
			return 0;
		}
		return Supplier::TYPE === get_post_type( (int) $kept ) ? (int) $kept : 0;
	}

	/**
	 * An HS code as typed, folded: '' when nothing was typed, null when it is not 4 to 10
	 * digits once its spaces and dots are left out.
	 *
	 * @param string $typed What was typed.
	 * @return string|null
	 */
	public static function hs_code( $typed ) {
		// Spaces around it only: PHP's own trim() would also drop a null byte, which no code holds.
		$typed = trim( (string) $typed, " \t\n\r\x0B" );
		if ( '' === $typed ) {
			return '';
		}
		// A space of any width (a no-break one, from a pasted table) and an invisible joiner are
		// left out with the spaces and dots.
		$folded = preg_replace( '/[\s.\x{00A0}\x{2007}\x{202F}\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]+/u', '', $typed );
		if ( ! is_string( $folded ) || 1 !== preg_match( '/\A[0-9]{' . self::HS_MIN . ',' . self::HS_MAX . '}\z/', $folded ) ) {
			return null;
		}
		return $folded;
	}

	/**
	 * A statement's number as typed, trimmed: '' when nothing was typed, null when it is
	 * longer than FERNDOCK_REF_MAX characters. Nothing else is asked of it.
	 *
	 * @param string $typed What was typed.
	 * @return string|null
	 */
	public static function number( $typed ) {
		$typed = trim( (string) $typed );
		if ( '' === $typed ) {
			return '';
		}
		return mb_strlen( $typed, 'UTF-8' ) > FERNDOCK_REF_MAX ? null : $typed;
	}

	/**
	 * A supplier as chosen: 0 for none, null when it is not one of Ferndock's suppliers (or
	 * one in the bin).
	 *
	 * @param string $typed The option chosen.
	 * @return int|null
	 */
	public static function supplier( $typed ) {
		$typed = trim( (string) $typed );
		if ( '' === $typed || '0' === $typed ) {
			return 0;
		}
		if ( 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $typed ) ) {
			return null;
		}
		$post = get_post( (int) $typed );
		if ( ! $post || Supplier::TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		return (int) $post->ID;
	}

	/**
	 * The suppliers the select offers: number => name, by name. One read of the suppliers'
	 * posts (WordPress asks for their numbers, then their rows: at most two queries, however
	 * many suppliers), never their custom fields (the plot files) or terms; each name is then
	 * read from WordPress's cache of those posts.
	 *
	 * @return array<int, string>
	 */
	public static function suppliers() {
		$posts = get_posts(
			array(
				'post_type'              => Supplier::TYPE,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts'            => self::SUPPLIERS_MAX,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			$out[ (int) $post->ID ] = self::supplier_name( (int) $post->ID );
		}
		return $out;
	}

	/**
	 * A supplier's name as the shop typed it, or a plain stand-in when it has none.
	 *
	 * @param int $id The supplier.
	 * @return string
	 */
	public static function supplier_name( $id ) {
		$name = trim( (string) get_post_field( 'post_title', (int) $id, 'raw' ) );
		/* translators: %d: the supplier's number in the shop. */
		return '' === $name ? sprintf( __( 'Supplier #%d (no name)', 'ferndock-eudr-geolocation-check' ), (int) $id ) : $name;
	}

	/**
	 * Each field cleaned as its kind.
	 *
	 * @param string $field The field's name in the form.
	 * @param string $typed What was typed.
	 * @return string|int|null null when it cannot be kept.
	 */
	private static function clean( $field, $typed ) {
		if ( 'hs_code' === $field ) {
			return self::hs_code( $typed );
		}
		if ( 'supplier' === $field ) {
			return self::supplier( $typed );
		}
		return self::number( $typed );
	}

	/**
	 * Write what was typed onto the product or variation (the caller's save keeps it): an
	 * empty field removes what was kept, a field that cannot be kept is left as it was.
	 *
	 * @param \WC_Product           $product The product or variation.
	 * @param array<string, string> $typed   Each field's name => what was typed.
	 * @return array{said: string, refused: string[]}
	 */
	private static function keep( $product, array $typed ) {
		$changed = false;
		$refused = array();
		foreach ( self::FORM as $field => $key ) {
			$sent   = isset( $typed[ $field ] ) ? trim( (string) $typed[ $field ] ) : '';
			$value  = self::clean( $field, $sent );
			$exists = $product->meta_exists( $key );
			if ( null === $value ) {
				// Sent back as it is kept (a supplier since put in the bin): left alone, nothing said.
				if ( ! $exists || (string) $product->get_meta( $key, true, 'edit' ) !== $sent ) {
					$refused[] = $field;
				}
				continue;
			}
			$empty = '' === $value || 0 === $value;
			if ( ( $empty && ! $exists ) || ( ! $empty && $exists && (string) $product->get_meta( $key, true, 'edit' ) === (string) $value ) ) {
				continue;
			}
			self::write( $product, $field, $empty ? null : $value );
			$changed = true;
		}
		return array(
			'said'    => $changed ? 'saved' : 'unchanged',
			'refused' => $refused,
		);
	}

	/**
	 * One field written onto the product or variation, each under its own key: null removes it.
	 *
	 * @param \WC_Product     $product The product or variation.
	 * @param string          $field   The field's name in the form.
	 * @param string|int|null $value   What to keep.
	 * @return void
	 */
	private static function write( $product, $field, $value ) {
		if ( 'hs_code' === $field ) {
			if ( null === $value ) {
				$product->delete_meta_data( self::HS_CODE );
			} else {
				$product->update_meta_data( self::HS_CODE, $value );
			}
		} elseif ( 'supplier' === $field ) {
			if ( null === $value ) {
				$product->delete_meta_data( self::SUPPLIER );
			} else {
				$product->update_meta_data( self::SUPPLIER, $value );
			}
		} elseif ( 'reference' === $field ) {
			if ( null === $value ) {
				$product->delete_meta_data( self::REFERENCE );
			} else {
				$product->update_meta_data( self::REFERENCE, $value );
			}
		} elseif ( 'verification' === $field ) {
			if ( null === $value ) {
				$product->delete_meta_data( self::VERIFICATION );
			} else {
				$product->update_meta_data( self::VERIFICATION, $value );
			}
		}
	}

	/**
	 * WooCommerce's own commodity code (its Shipping tab, from WooCommerce 11.3), digits
	 * only: a variation's left empty is its product's, as WooCommerce reads it. '' when
	 * there is none or it is not 4 to 14 digits.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return string
	 */
	private static function woocommerce_code( $product ) {
		if ( ! method_exists( $product, 'get_customs_commodity_code' ) ) {
			return '';
		}
		$code = $product->get_customs_commodity_code( 'view' );
		$code = is_string( $code ) ? preg_replace( '/[^0-9]+/', '', $code ) : '';
		return is_string( $code ) && 1 === preg_match( '/\A[0-9]{4,14}\z/', $code ) ? $code : '';
	}

	/**
	 * Every field empty.
	 *
	 * @return array{hs_code: string, supplier: int, reference: string, verification: string}
	 */
	private static function blank() {
		return array(
			'hs_code'      => '',
			'supplier'     => 0,
			'reference'    => '',
			'verification' => '',
		);
	}

	/**
	 * A save's answer.
	 *
	 * @param string $said saved, unchanged or refused.
	 * @return array{said: string, refused: string[]}
	 */
	private static function said( $said ) {
		return array(
			'said'    => $said,
			'refused' => array(),
		);
	}

	/**
	 * The HS code's help.
	 *
	 * @return string
	 */
	private static function hs_words() {
		/* translators: 1: the fewest digits, 2: the most digits. */
		return sprintf( __( 'The customs code of this product as your shop declares it (CN or TARIC), %1$d to %2$d digits. Spaces and dots are left out.', 'ferndock-eudr-geolocation-check' ), self::HS_MIN, self::HS_MAX );
	}

	/**
	 * The statement numbers' help.
	 *
	 * @return string
	 */
	private static function numbers_words() {
		/* translators: %d: the most characters a number may have. */
		return sprintf( __( 'The numbers the EU\'s Information System gave for the statement that covers this product — yours, or the one your supplier gave you. Kept as you type them, up to %d characters each.', 'ferndock-eudr-geolocation-check' ), FERNDOCK_REF_MAX );
	}

	/**
	 * Why a field was not changed.
	 *
	 * @param string $field The field's name in the form.
	 * @return string
	 */
	private static function refused_words( $field ) {
		if ( 'hs_code' === $field ) {
			/* translators: 1: the fewest digits, 2: the most digits. */
			return sprintf( __( 'The HS code was not changed: it must be %1$d to %2$d digits.', 'ferndock-eudr-geolocation-check' ), self::HS_MIN, self::HS_MAX );
		}
		if ( 'supplier' === $field ) {
			return __( 'The supplier was not changed: the one chosen is not among Ferndock\'s suppliers.', 'ferndock-eudr-geolocation-check' );
		}
		if ( 'reference' === $field ) {
			/* translators: %d: the most characters a number may have. */
			return sprintf( __( 'The statement reference number was not changed: it is longer than %d characters.', 'ferndock-eudr-geolocation-check' ), FERNDOCK_REF_MAX );
		}
		/* translators: %d: the most characters a number may have. */
		return sprintf( __( 'The statement verification number was not changed: it is longer than %d characters.', 'ferndock-eudr-geolocation-check' ), FERNDOCK_REF_MAX );
	}

	/**
	 * A line at the top of the product editor after it is saved.
	 *
	 * @param string $words What to say.
	 * @return void
	 */
	private static function say( $words ) {
		if ( class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( $words );
		}
	}

	/**
	 * A text field, in WooCommerce's own markup.
	 *
	 * @param string $id          Its id.
	 * @param string $name        Its name in the form.
	 * @param string $label       Its label.
	 * @param string $value       What it keeps.
	 * @param string $placeholder What shows while it is empty.
	 * @param string $help        Its help ('' — none).
	 * @param int    $max         The most characters.
	 * @param string $mode        The keyboard a phone opens: numeric or text.
	 * @param string $wrap        Its paragraph's class.
	 * @return void
	 */
	private static function text_field( $id, $name, $label, $value, $placeholder, $help, $max, $mode, $wrap = 'form-field' ) {
		$help_id = $id . '-help';
		echo '<p class="' . esc_attr( $wrap . ' ' . $id . '-field' ) . '" data-ferndock-field="' . esc_attr( $id ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="text" class="short" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="' . esc_attr( (string) (int) $max ) . '" inputmode="' . esc_attr( 'numeric' === $mode ? 'numeric' : 'text' ) . '" autocomplete="off"';
		if ( '' !== $placeholder ) {
			echo ' placeholder="' . esc_attr( $placeholder ) . '"';
		}
		if ( '' !== $help ) {
			echo ' aria-describedby="' . esc_attr( $help_id ) . '">';
			echo '<span class="description" id="' . esc_attr( $help_id ) . '">' . esc_html( $help ) . '</span>';
		} else {
			echo '>';
		}
		echo '</p>';
	}

	/**
	 * The supplier's select: the first choice $none, then each supplier by name; a supplier
	 * kept that is no longer offered (in the bin, or past the select's length) stays chosen.
	 *
	 * @param string $id       Its id.
	 * @param string $name     Its name in the form.
	 * @param int    $supplier The supplier kept (0 — none).
	 * @param string $none     The first choice's words.
	 * @param string $wrap     Its paragraph's class.
	 * @return void
	 */
	private static function supplier_field( $id, $name, $supplier, $none, $wrap = 'form-field' ) {
		$suppliers = self::suppliers();
		if ( $supplier > 0 && ! isset( $suppliers[ $supplier ] ) ) {
			$suppliers[ $supplier ] = self::supplier_name( $supplier );
		}
		echo '<p class="' . esc_attr( $wrap . ' ' . $id . '-field' ) . '" data-ferndock-field="' . esc_attr( $id ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Supplier', 'ferndock-eudr-geolocation-check' ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		echo '<option value="">' . esc_html( $none ) . '</option>';
		foreach ( $suppliers as $value => $words ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $supplier, $value, false ) . '>' . esc_html( $words ) . '</option>';
		}
		echo '</select></p>';
	}
}
