<?php
/**
 * The supplier's details, in one box on WordPress's own supplier form.
 *
 * @package Ferndock
 */

namespace Ferndock\Products;

use Ferndock\Admin\Menu;
use Ferndock\Input;

defined( 'ABSPATH' ) || exit;

/**
 * Below the supplier's name (the form's title): the country of production (a country of
 * ISO 3166-1, as WooCommerce lists them), and the name and e-mail address of the person to
 * write to there. Saved with the supplier, with Ferndock's own nonce, by whoever runs the
 * shop (manage_woocommerce, as every right of the type). A field that cannot be kept as
 * typed keeps what it had, and the form says why.
 */
final class Supplier_Box {

	/**
	 * Where each detail is kept, on the supplier.
	 */
	const COUNTRY       = '_ferndock_country';
	const CONTACT_NAME  = '_ferndock_contact_name';
	const CONTACT_EMAIL = '_ferndock_contact_email';

	/**
	 * Each field's name in the form => where it is kept.
	 */
	const FORM = array(
		'ferndock_country'       => self::COUNTRY,
		'ferndock_contact_name'  => self::CONTACT_NAME,
		'ferndock_contact_email' => self::CONTACT_EMAIL,
	);

	/**
	 * The box's nonce action and its field.
	 */
	const NONCE       = 'ferndock_supplier_details';
	const NONCE_FIELD = 'ferndock_supplier_nonce';

	/**
	 * The address's name that carries the fields not kept to the form after the save.
	 */
	const REFUSED = 'ferndock_refused';

	/**
	 * The most characters of a contact's name.
	 */
	const NAME_MAX = 200;

	/**
	 * The most characters of an e-mail address (RFC 5321).
	 */
	const EMAIL_MAX = 254;

	/**
	 * The fields not kept by the last save, for the address after it.
	 *
	 * @var string[]
	 */
	private static $refused = array();

	/**
	 * Hook the box in, once.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false !== has_action( 'add_meta_boxes_' . Supplier::TYPE, array( self::class, 'add' ) ) ) {
			return;
		}
		add_action( 'add_meta_boxes_' . Supplier::TYPE, array( self::class, 'add' ) );
		add_action( 'save_post_' . Supplier::TYPE, array( self::class, 'save_post' ), 10, 2 );
		add_filter( 'redirect_post_location', array( self::class, 'location' ), 10, 2 );
		add_action( 'current_screen', array( self::class, 'on_screen' ) );
	}

	/**
	 * On a supplier's own screens, and only there, the line that says a field was not kept.
	 *
	 * @param mixed $screen The screen being shown.
	 * @return bool Whether the line was hooked.
	 */
	public static function on_screen( $screen = null ) {
		if ( ! Menu::is_our_screen( is_object( $screen ) ? $screen : null ) ) {
			return false;
		}
		if ( false === has_action( 'admin_notices', array( self::class, 'notice' ) ) ) {
			add_action( 'admin_notices', array( self::class, 'notice' ) );
		}
		return true;
	}

	/**
	 * The box, on the supplier's form.
	 *
	 * @return void
	 */
	public static function add() {
		add_meta_box( 'ferndock-supplier-details', __( 'Supplier details', 'ferndock-eudr-geolocation-check' ), array( self::class, 'box' ), Supplier::TYPE, 'normal', 'high' );
	}

	/**
	 * The box's fields.
	 *
	 * @param mixed $post The supplier.
	 * @return void
	 */
	public static function box( $post ) {
		$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $id < 1 || Supplier::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$kept = self::kept( $id );
		echo '<div class="ferndock-supplier" data-ferndock="supplier-box">';
		wp_nonce_field( self::NONCE, self::NONCE_FIELD, false );

		echo '<p class="ferndock-supplier__field" data-ferndock-field="country"><label for="ferndock-country">' . esc_html__( 'Country of production', 'ferndock-eudr-geolocation-check' ) . '</label><br>';
		echo '<select id="ferndock-country" name="ferndock_country" aria-describedby="ferndock-country-help">';
		echo '<option value="">' . esc_html__( 'Not set', 'ferndock-eudr-geolocation-check' ) . '</option>';
		foreach ( self::countries() as $code => $words ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $kept['country'], $code, false ) . '>' . esc_html( $words ) . '</option>';
		}
		echo '</select><br><span class="description" id="ferndock-country-help">' . esc_html__( 'Where this supplier\'s goods were grown or made.', 'ferndock-eudr-geolocation-check' ) . '</span></p>';

		echo '<p class="ferndock-supplier__field" data-ferndock-field="contact-name"><label for="ferndock-contact-name">' . esc_html__( 'Contact\'s name', 'ferndock-eudr-geolocation-check' ) . '</label><br>';
		echo '<input type="text" class="regular-text" id="ferndock-contact-name" name="ferndock_contact_name" value="' . esc_attr( $kept['name'] ) . '" maxlength="' . esc_attr( (string) self::NAME_MAX ) . '" autocomplete="off"></p>';

		echo '<p class="ferndock-supplier__field" data-ferndock-field="contact-email"><label for="ferndock-contact-email">' . esc_html__( 'Contact\'s e-mail address', 'ferndock-eudr-geolocation-check' ) . '</label><br>';
		echo '<input type="email" class="regular-text" id="ferndock-contact-email" name="ferndock_contact_email" value="' . esc_attr( $kept['email'] ) . '" maxlength="' . esc_attr( (string) self::EMAIL_MAX ) . '" autocomplete="off" aria-describedby="ferndock-contact-help"><br>';
		echo '<span class="description" id="ferndock-contact-help">' . esc_html__( 'The person to write to at this supplier. Ferndock keeps it on this site and sends it nowhere.', 'ferndock-eudr-geolocation-check' ) . '</span></p>';
		echo '</div>';
	}

	/**
	 * WordPress saved a supplier: keep the box's fields, unless this is an autosave or a
	 * revision.
	 *
	 * @param mixed $post_id The supplier.
	 * @param mixed $post    Its post.
	 * @return void
	 */
	public static function save_post( $post_id, $post = null ) {
		unset( $post );
		$post_id = (int) $post_id;
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::save( $post_id );
	}

	/**
	 * Keep the box's fields with the supplier, when its nonce is good and the person may
	 * edit suppliers. An empty field removes what was kept; a field that cannot be kept as
	 * typed is left as it was.
	 *
	 * @param int                       $post_id The supplier.
	 * @param array<string, mixed>|null $from    Values standing in for the form (the tests).
	 * @return array{said: string, refused: string[]} said: saved, unchanged or refused.
	 */
	public static function save( $post_id, $from = null ) {
		$post_id = (int) $post_id;
		$nonce   = Input::form_value( self::NONCE_FIELD, $from );
		// The box was not sent (a supplier made another way): nothing of ours changes.
		if ( '' === $nonce ) {
			return self::said( 'unchanged', array() );
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::NONCE ) || Supplier::TYPE !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return self::said( 'refused', array() );
		}
		$changed = false;
		$refused = array();
		// What the supplier keeps now, the three values only (never its plot file).
		$before = Supplier::fields( (int) $post_id, array_values( self::FORM ) );
		foreach ( self::FORM as $field => $key ) {
			$value = self::clean( $field, Input::form_value( $field, $from ) );
			if ( null === $value ) {
				$refused[] = $field;
				continue;
			}
			$exists = array_key_exists( $key, $before );
			if ( ( '' === $value && ! $exists ) || ( '' !== $value && $exists && is_scalar( $before[ $key ] ) && (string) $before[ $key ] === $value ) ) {
				continue;
			}
			self::write( $post_id, $field, '' === $value ? null : $value );
			$changed = true;
		}
		return self::said( $changed ? 'saved' : 'unchanged', $refused );
	}

	/**
	 * One field written onto the supplier, each under its own key (slashed, as WordPress's
	 * meta functions take it, so a backslash typed is kept): null removes it.
	 *
	 * @param int         $post_id The supplier.
	 * @param string      $field   The field's name in the form.
	 * @param string|null $value   What to keep.
	 * @return void
	 */
	private static function write( $post_id, $field, $value ) {
		if ( 'ferndock_country' === $field ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, self::COUNTRY );
			} else {
				update_post_meta( $post_id, self::COUNTRY, wp_slash( $value ) );
			}
		} elseif ( 'ferndock_contact_name' === $field ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, self::CONTACT_NAME );
			} else {
				update_post_meta( $post_id, self::CONTACT_NAME, wp_slash( $value ) );
			}
		} elseif ( 'ferndock_contact_email' === $field ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, self::CONTACT_EMAIL );
			} else {
				update_post_meta( $post_id, self::CONTACT_EMAIL, wp_slash( $value ) );
			}
		}
	}

	/**
	 * What a supplier keeps, each value read back as it must be (anything else written
	 * there reads as empty).
	 *
	 * @param int $post_id The supplier.
	 * @return array{country: string, name: string, email: string}
	 */
	public static function kept( $post_id ) {
		$out = array(
			'country' => '',
			'name'    => '',
			'email'   => '',
		);
		$map = array(
			'country' => 'ferndock_country',
			'name'    => 'ferndock_contact_name',
			'email'   => 'ferndock_contact_email',
		);
		// The three values only: never the supplier's plot file (Supplier::fields()).
		$read = Supplier::fields( (int) $post_id, array( self::COUNTRY, self::CONTACT_NAME, self::CONTACT_EMAIL ) );
		foreach ( $map as $part => $field ) {
			$value = isset( $read[ self::FORM[ $field ] ] ) ? $read[ self::FORM[ $field ] ] : '';
			$value = is_scalar( $value ) ? self::clean( $field, (string) $value ) : null;
			if ( null !== $value ) {
				$out[ $part ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The countries offered: ISO 3166-1 code => name, as WooCommerce lists them.
	 *
	 * @return array<string, string>
	 */
	public static function countries() {
		$all = function_exists( 'WC' ) && is_object( WC()->countries ) ? WC()->countries->get_countries() : array();
		$out = array();
		foreach ( (array) $all as $code => $words ) {
			if ( is_string( $code ) && 1 === preg_match( '/\A[A-Z]{2}\z/', $code ) ) {
				$out[ $code ] = html_entity_decode( (string) $words, ENT_QUOTES | ENT_HTML401, 'UTF-8' );
			}
		}
		return $out;
	}

	/**
	 * Carry the fields not kept to the form WordPress opens after the save.
	 *
	 * @param mixed $location Where WordPress goes next.
	 * @param mixed $post_id  The post saved.
	 * @return mixed
	 */
	public static function location( $location, $post_id = 0 ) {
		if ( ! self::$refused || ! is_string( $location ) || Supplier::TYPE !== get_post_type( (int) $post_id ) ) {
			return $location;
		}
		$fields        = array_map( array( self::class, 'short' ), self::$refused );
		self::$refused = array();
		return add_query_arg( self::REFUSED, implode( '-', $fields ), $location );
	}

	/**
	 * The line at the top of the supplier's form when a field was not kept.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return void
	 */
	public static function notice( $from = null ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_array( $from ) && ( ! is_object( $screen ) || ! isset( $screen->post_type ) || Supplier::TYPE !== $screen->post_type || 'post' !== $screen->base ) ) {
			return;
		}
		$said = explode( '-', Input::address_key( self::REFUSED, is_array( $from ) ? $from : null ) );
		foreach ( array( 'country', 'name', 'email' ) as $short ) {
			if ( in_array( $short, $said, true ) ) {
				echo '<div class="notice notice-error" data-ferndock="supplier-refused"><p>' . esc_html( self::refused_words( $short ) ) . '</p></div>';
			}
		}
	}

	/**
	 * Each field cleaned as its kind: '' when nothing was typed, null when it cannot be kept.
	 *
	 * @param string $field The field's name in the form.
	 * @param string $typed What was typed.
	 * @return string|null
	 */
	private static function clean( $field, $typed ) {
		$typed = trim( (string) $typed );
		if ( '' === $typed ) {
			return '';
		}
		if ( 'ferndock_country' === $field ) {
			$code = strtoupper( $typed );
			return isset( self::countries()[ $code ] ) ? $code : null;
		}
		if ( 'ferndock_contact_name' === $field ) {
			return mb_strlen( $typed, 'UTF-8' ) > self::NAME_MAX ? null : $typed;
		}
		if ( strlen( $typed ) > self::EMAIL_MAX ) {
			return null;
		}
		$email = sanitize_email( $typed );
		return '' !== $email && $email === $typed && is_email( $email ) ? $email : null;
	}

	/**
	 * A field's short name in the address.
	 *
	 * @param string $field The field's name in the form.
	 * @return string
	 */
	private static function short( $field ) {
		return str_replace( array( 'ferndock_contact_', 'ferndock_' ), '', $field );
	}

	/**
	 * Why a field was not changed.
	 *
	 * @param string $short Its short name.
	 * @return string
	 */
	private static function refused_words( $short ) {
		if ( 'country' === $short ) {
			return __( 'The country of production was not changed: choose one from the list.', 'ferndock-eudr-geolocation-check' );
		}
		if ( 'name' === $short ) {
			/* translators: %d: the most characters of a name. */
			return sprintf( __( 'The contact\'s name was not changed: it is longer than %d characters.', 'ferndock-eudr-geolocation-check' ), self::NAME_MAX );
		}
		return __( 'The contact\'s e-mail address was not changed: it is not an e-mail address.', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * A save's answer, its fields not kept held for the address after it.
	 *
	 * @param string   $said    saved, unchanged or refused.
	 * @param string[] $refused The fields not kept.
	 * @return array{said: string, refused: string[]}
	 */
	private static function said( $said, array $refused ) {
		self::$refused = $refused;
		return array(
			'said'    => $said,
			'refused' => $refused,
		);
	}
}
