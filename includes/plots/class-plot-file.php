<?php
/**
 * A supplier's plot file: added on the supplier's own form, checked at once, kept in the
 * supplier's own record in the database (never as a file, never in the media library) and
 * downloadable unchanged.
 *
 * @package Ferndock
 */

namespace Ferndock\Plots;

use Ferndock\Admin\Menu;
use Ferndock\Csv;
use Ferndock\Input;
use Ferndock\Products\Fields;
use Ferndock\Products\Supplier;

defined( 'ABSPATH' ) || exit;

/**
 * The plot file box on the supplier's form: the file to add or replace (at most
 * FERNDOCK_PLOT_MAX_BYTES, its size known before a byte of it is read), what the plots grow
 * (a point may be larger than 4 hectares only for cattle), a press to check the kept file
 * again, and one to remove it. The file is read from PHP's own temporary copy, which PHP
 * deletes when the request ends; nothing is moved, and no type of file is added to what
 * WordPress takes. Saved with the supplier, with Ferndock's own nonce, by whoever runs the
 * shop (the type's rights).
 */
final class Plot_File {

	/**
	 * Where each part is kept, on the supplier.
	 */
	const TEXT      = '_ferndock_plot_file';
	const NAME      = '_ferndock_plot_name';
	const RESULT    = '_ferndock_plot_check';
	const COMMODITY = '_ferndock_plot_commodity';

	/**
	 * The form's fields.
	 */
	const FIELD           = 'ferndock_plot_file';
	const COMMODITY_FIELD = 'ferndock_plot_commodity';
	const RECHECK_FIELD   = 'ferndock_plot_recheck';
	const REMOVE_FIELD    = 'ferndock_plot_remove';

	/**
	 * The box's nonce action and its field.
	 */
	const NONCE       = 'ferndock_plot_file';
	const NONCE_FIELD = 'ferndock_plot_nonce';

	/**
	 * The address's name that carries what the last save did, to the form after it.
	 */
	const SAID = 'ferndock_plot';

	/**
	 * The download's action (admin-post.php) and its nonce action, the supplier's number after it.
	 */
	const DOWNLOAD = 'ferndock_plot_download';

	/**
	 * The seven commodities of the regulation.
	 */
	const COMMODITIES = array( 'cattle', 'cocoa', 'coffee', 'oil palm', 'rubber', 'soya', 'wood' );

	/**
	 * What a save may say on the form after it.
	 */
	const SAYS = array( 'kept', 'checked', 'removed', 'big', 'failed', 'file-format', 'syntax', Plot_Check::TOO_DEEP, Plot_Check::TOO_BIG );

	/**
	 * What the last save did, for the address after it.
	 *
	 * @var string
	 */
	private static $said = '';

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
		add_action( 'post_edit_form_tag', array( self::class, 'form_tag' ) );
		add_action( 'save_post_' . Supplier::TYPE, array( self::class, 'save_post' ), 10, 2 );
		add_filter( 'redirect_post_location', array( self::class, 'location' ), 10, 2 );
		add_action( 'admin_post_' . self::DOWNLOAD, array( self::class, 'download' ) );
		add_action( 'current_screen', array( self::class, 'on_screen' ) );
		add_action( 'load-edit.php', array( self::class, 'on_list' ) );
	}

	/**
	 * On a list of posts in wp-admin, the filter that keeps the Suppliers list's query from
	 * reading what the suppliers keep.
	 *
	 * @return void
	 */
	public static function on_list() {
		if ( false === has_filter( 'request', array( self::class, 'list_vars' ) ) ) {
			add_filter( 'request', array( self::class, 'list_vars' ) );
		}
	}

	/**
	 * The Suppliers list shows no kept field, so its query reads none: a plot file of up to
	 * FERNDOCK_PLOT_MAX_BYTES a supplier is never loaded into memory twenty at a time.
	 *
	 * @param mixed $vars The list's query, as WordPress built it.
	 * @return mixed
	 */
	public static function list_vars( $vars ) {
		if ( is_array( $vars ) && isset( $vars['post_type'] ) && Supplier::TYPE === $vars['post_type'] ) {
			$vars['update_post_meta_cache'] = false;
		}
		return $vars;
	}

	/**
	 * On a supplier's own screens, and only there, the line that says what the save did.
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
		add_meta_box( 'ferndock-plot-box', __( 'Plot file', 'ferndock-eudr-geolocation-check' ), array( self::class, 'box' ), Supplier::TYPE, 'normal', 'default' );
	}

	/**
	 * The supplier's form sends files: the form's own tag says so, on a supplier only.
	 *
	 * @param mixed $post The post being edited.
	 * @return void
	 */
	public static function form_tag( $post = null ) {
		if ( is_object( $post ) && isset( $post->post_type ) && Supplier::TYPE === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * The box: what is kept and what the check found, then the fields.
	 *
	 * @param mixed $post The supplier.
	 * @return void
	 */
	public static function box( $post ) {
		$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $id < 1 || Supplier::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$kept      = self::about( $id );
		$commodity = self::commodity( $id );
		echo '<div class="ferndock-plots" data-ferndock="plot-file">';
		wp_nonce_field( self::NONCE, self::NONCE_FIELD, false );
		echo '<p>' . esc_html__( 'The plot file (GeoJSON) you upload to the EU\'s form with your statement: Ferndock names each problem the EU\'s published rules point to, before you upload it.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		if ( null !== $kept ) {
			self::show( $id, $kept );
		}

		$most = size_format( FERNDOCK_PLOT_MAX_BYTES );
		echo '<p class="ferndock-plots__field" data-ferndock-field="plot-file"><label for="ferndock-plot-file">' . esc_html( null === $kept ? __( 'Add the plot file', 'ferndock-eudr-geolocation-check' ) : __( 'Replace the plot file', 'ferndock-eudr-geolocation-check' ) ) . '</label><br>';
		echo '<input type="file" id="ferndock-plot-file" name="' . esc_attr( self::FIELD ) . '" accept=".geojson,.json,application/geo+json,application/json" aria-describedby="ferndock-plot-file-help"><br>';
		/* translators: %s: the largest plot file Ferndock reads, such as "2 MB". */
		echo '<span class="description" id="ferndock-plot-file-help">' . esc_html( sprintf( __( 'A .geojson or .json file of at most %s. It is kept in this site\'s database, never in the media library, and sent nowhere.', 'ferndock-eudr-geolocation-check' ), $most ) ) . '</span></p>';

		echo '<p class="ferndock-plots__field" data-ferndock-field="plot-commodity"><label for="ferndock-plot-commodity">' . esc_html__( 'What these plots grow', 'ferndock-eudr-geolocation-check' ) . '</label><br>';
		echo '<select id="ferndock-plot-commodity" name="' . esc_attr( self::COMMODITY_FIELD ) . '" aria-describedby="ferndock-plot-commodity-help">';
		echo '<option value="">' . esc_html__( 'Not set', 'ferndock-eudr-geolocation-check' ) . '</option>';
		foreach ( self::commodity_words() as $value => $words ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $commodity, $value, false ) . '>' . esc_html( $words ) . '</option>';
		}
		echo '</select><br><span class="description" id="ferndock-plot-commodity-help">' . esc_html__( 'A point may be larger than 4 hectares only for cattle.', 'ferndock-eudr-geolocation-check' ) . '</span></p>';

		if ( null !== $kept ) {
			echo '<p class="ferndock-plots__field" data-ferndock-field="plot-recheck"><label><input type="checkbox" name="' . esc_attr( self::RECHECK_FIELD ) . '" value="1"> ' . esc_html__( 'Check the kept file again', 'ferndock-eudr-geolocation-check' ) . '</label></p>';
			echo '<p class="ferndock-plots__field" data-ferndock-field="plot-remove"><label><input type="checkbox" name="' . esc_attr( self::REMOVE_FIELD ) . '" value="1"> ' . esc_html__( 'Remove the plot file', 'ferndock-eudr-geolocation-check' ) . '</label></p>';
		}
		echo '</div>';
	}

	/**
	 * What the check found in the kept file, and the link to download it.
	 *
	 * @param int                  $id   The supplier.
	 * @param array<string, mixed> $kept What about() gave.
	 * @return void
	 */
	private static function show( $id, array $kept ) {
		$result = $kept['result'];
		$name   = '' === $kept['name'] ? __( 'plot file', 'ferndock-eudr-geolocation-check' ) : $kept['name'];
		echo '<div class="ferndock-plots__result" data-ferndock="plot-result" data-ferndock-problems="' . esc_attr( (string) self::problem_count( $result ) ) . '">';
		echo '<p><strong>' . esc_html( $name ) . '</strong> · ' . esc_html( size_format( $kept['bytes'] ) ) . ' · <a href="' . esc_url( self::download_link( $id ) ) . '" data-ferndock="plot-download">' . esc_html__( 'Download the file as it was added', 'ferndock-eudr-geolocation-check' ) . '</a></p>';
		if ( ! $result['read'] ) {
			// A check is kept only once the file was read: anything else in the database is
			// no result, and never shown as "no problem found".
			echo '<p data-ferndock="plot-unread">' . esc_html__( 'What the last check found could not be read back. Tick "Check the kept file again" and press Update.', 'ferndock-eudr-geolocation-check' ) . '</p></div>';
			return;
		}
		echo '<p data-ferndock="plot-checked">' . esc_html( self::checked_words( $result ) ) . '</p>';
		$counts = self::counts_words( $result );
		if ( '' !== $counts ) {
			echo '<p data-ferndock="plot-counts">' . esc_html( $counts ) . '</p>';
		}
		$findings = $result['findings'];
		if ( ! $findings ) {
			echo '<p class="ferndock-plots__clear" data-ferndock="plot-clear"><strong>' . esc_html__( 'No problem found.', 'ferndock-eudr-geolocation-check' ) . '</strong> ' . esc_html__( 'A file Ferndock passes can still be refused by the EU\'s system: Ferndock checks the file\'s form, not whether the land was cleared.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		} else {
			$count = self::problem_count( $result );
			/* translators: %s: how many problems were found in the plot file. */
			echo '<p class="ferndock-plots__problems-title"><strong>' . esc_html( sprintf( _n( '%s problem found:', '%s problems found:', $count, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $count ) ) ) . '</strong></p>';
			echo '<ol class="ferndock-plots__problems" data-ferndock="plot-problems">';
			foreach ( $findings as $finding ) {
				echo '<li data-ferndock-rule="' . esc_attr( $finding['rule'] ) . '" data-ferndock-plot="' . esc_attr( (string) $finding['feature'] ) . '">' . esc_html( self::finding_words( $finding ) ) . '</li>';
			}
			echo '</ol>';
			$more = (int) $result['more'];
			if ( $more > 0 ) {
				/* translators: %s: how many more problems were found than are listed. */
				echo '<p>' . esc_html( sprintf( _n( 'And %s more problem, not listed.', 'And %s more problems, not listed.', $more, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $more ) ) ) . '</p>';
			}
		}
		echo '</div>';
	}

	/**
	 * Save the box when WordPress saves the supplier (never an autosave or a revision).
	 *
	 * @param int   $post_id The supplier.
	 * @param mixed $post    The post (unused).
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
	 * Save what the box sent: the commodity, then the file (added, checked again or removed).
	 *
	 * @param int        $post_id The supplier.
	 * @param array|null $from    The form's fields (the request's when not given).
	 * @param mixed      $upload  The file's text or why there is none, as file_text() says (read from the request when not given).
	 * @return string What the save did: unchanged, refused, saved, or one of SAYS.
	 */
	public static function save( $post_id, $from = null, $upload = null ) {
		$post_id    = (int) $post_id;
		self::$said = '';
		$nonce      = Input::form_value( self::NONCE_FIELD, $from );
		// The box was not sent (a supplier made another way): nothing of ours changes.
		if ( '' === $nonce ) {
			return 'unchanged';
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::NONCE ) || Supplier::TYPE !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return 'refused';
		}
		$said      = 'unchanged';
		$commodity = self::commodity_value( Input::form_value( self::COMMODITY_FIELD, $from ) );
		$moved     = null !== $commodity && self::commodity( $post_id ) !== $commodity;
		if ( $moved ) {
			if ( '' === $commodity ) {
				delete_post_meta( $post_id, self::COMMODITY );
			} else {
				update_post_meta( $post_id, self::COMMODITY, wp_slash( $commodity ) );
			}
			$said = 'saved';
		}
		if ( '1' === Input::form_value( self::REMOVE_FIELD, $from ) && null !== self::about( $post_id ) ) {
			delete_post_meta( $post_id, self::TEXT );
			delete_post_meta( $post_id, self::NAME );
			delete_post_meta( $post_id, self::RESULT );
			return self::said( 'removed' );
		}
		if ( null === $upload ) {
			// One file, as PHP hands it (whole numbers); a list of files is no file read here.
			$err    = isset( $_FILES[ self::FIELD ]['error'] ) && is_int( $_FILES[ self::FIELD ]['error'] ) ? absint( $_FILES[ self::FIELD ]['error'] ) : ( isset( $_FILES[ self::FIELD ] ) ? UPLOAD_ERR_CANT_WRITE : UPLOAD_ERR_NO_FILE );
			$size   = isset( $_FILES[ self::FIELD ]['size'] ) && is_int( $_FILES[ self::FIELD ]['size'] ) ? absint( $_FILES[ self::FIELD ]['size'] ) : 0;
			$tmp    = isset( $_FILES[ self::FIELD ]['tmp_name'] ) && is_string( $_FILES[ self::FIELD ]['tmp_name'] ) ? sanitize_text_field( $_FILES[ self::FIELD ]['tmp_name'] ) : '';
			$name   = isset( $_FILES[ self::FIELD ]['name'] ) && is_string( $_FILES[ self::FIELD ]['name'] ) ? sanitize_file_name( wp_unslash( $_FILES[ self::FIELD ]['name'] ) ) : '';
			$upload = array(
				'text' => self::file_text( $err, $size, $tmp ),
				'name' => $name,
			);
		}
		$text = is_array( $upload ) && isset( $upload['text'] ) ? $upload['text'] : '';
		$name = is_array( $upload ) && isset( $upload['name'] ) && is_string( $upload['name'] ) ? sanitize_file_name( $upload['name'] ) : '';
		if ( is_wp_error( $text ) ) {
			$why = str_replace( 'ferndock_file_', '', $text->get_error_code() );
			if ( 'none' !== $why ) {
				return self::said( 'big' === $why ? 'big' : 'failed' );
			}
			$kept = self::kept( $post_id );
			if ( null !== $kept && ( $moved || '1' === Input::form_value( self::RECHECK_FIELD, $from ) ) ) {
				self::keep( $post_id, $kept['text'], $kept['name'] );
				return self::said( 'checked' );
			}
			return self::said( $said );
		}
		return self::said( self::keep( $post_id, is_string( $text ) ? $text : '', $name ) );
	}

	/**
	 * The file sent with the press, as text, or why not: read from the upload's temporary
	 * file, which PHP deletes when the request ends (nothing is moved or kept as a file).
	 * The size PHP gives is checked before a byte is read, then the file's own size.
	 *
	 * @param int    $err  The upload's error number.
	 * @param int    $size Its size in bytes.
	 * @param string $tmp  Its temporary file.
	 * @return string|\WP_Error
	 */
	public static function file_text( $err, $size, $tmp ) {
		if ( UPLOAD_ERR_NO_FILE === $err || ( UPLOAD_ERR_OK === $err && 0 === $size ) ) {
			return new \WP_Error( 'ferndock_file_none' );
		}
		if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err || $size > FERNDOCK_PLOT_MAX_BYTES ) {
			return new \WP_Error( 'ferndock_file_big' );
		}
		if ( UPLOAD_ERR_OK !== $err || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new \WP_Error( 'ferndock_file_failed' );
		}
		$real = filesize( $tmp );
		if ( false === $real || $real > FERNDOCK_PLOT_MAX_BYTES ) {
			return new \WP_Error( 'ferndock_file_big' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the upload's own temporary file, read once and left for PHP to delete.
		$text = file_get_contents( $tmp, false, null, 0, FERNDOCK_PLOT_MAX_BYTES + 1 );
		return false === $text ? new \WP_Error( 'ferndock_file_failed' ) : $text;
	}

	/**
	 * Check a file and keep it with what the check found; a file that cannot be read at all
	 * (too large, no plot file, broken, nested too deep) is not kept, and what was kept stays.
	 *
	 * @param int    $post_id The supplier.
	 * @param string $text    The file.
	 * @param string $name    Its name as it was sent.
	 * @return string kept, or why the file was not kept.
	 */
	public static function keep( $post_id, $text, $name ) {
		$result = Plot_Check::check( $text, self::commodity( $post_id ) );
		if ( ! $result['read'] ) {
			$first = isset( $result['findings'][0]['rule'] ) ? $result['findings'][0]['rule'] : 'syntax';
			return in_array( $first, self::SAYS, true ) ? $first : 'syntax';
		}
		$result['checked_on'] = gmdate( 'Y-m-d' );
		$result['commodity']  = self::commodity( $post_id );
		update_post_meta( $post_id, self::TEXT, wp_slash( $text ) );
		update_post_meta( $post_id, self::NAME, wp_slash( '' === $name ? 'plot-file.geojson' : $name ) );
		update_post_meta( $post_id, self::RESULT, wp_slash( $result ) );
		return 'kept';
	}

	/**
	 * What a supplier keeps: the file, its name and what the check found, or null. The file
	 * is read whole: only for its download and its check again (about() for the rest).
	 *
	 * @param int $post_id The supplier.
	 * @return array{text: string, name: string, result: array<string, mixed>}|null
	 */
	public static function kept( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || Supplier::TYPE !== get_post_type( $post_id ) ) {
			return null;
		}
		$text   = get_post_meta( $post_id, self::TEXT, true );
		$name   = get_post_meta( $post_id, self::NAME, true );
		$result = get_post_meta( $post_id, self::RESULT, true );
		if ( ! is_string( $text ) || '' === $text ) {
			return null;
		}
		return array(
			'text'   => $text,
			'name'   => is_string( $name ) ? sanitize_file_name( $name ) : '',
			'result' => self::result_of( $result ),
		);
	}

	/**
	 * What a supplier keeps of its plot file, the file itself left unread (it may be 2 MB):
	 * its size in bytes, its name and what the check found, or null when it keeps none. Every
	 * read but the file's download and its check again goes through here.
	 *
	 * @param int $post_id The supplier.
	 * @return array{bytes: int, name: string, result: array<string, mixed>}|null
	 */
	public static function about( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || Supplier::TYPE !== get_post_type( $post_id ) ) {
			return null;
		}
		$read = Supplier::fields( $post_id, array( self::NAME, self::RESULT ), array( self::TEXT ) );
		$text = isset( $read[ self::TEXT ] ) && is_array( $read[ self::TEXT ] ) ? $read[ self::TEXT ] : array(
			'bytes' => 0,
			'head'  => '',
			'tail'  => '',
		);
		// As kept() reads it: no file, an empty one, or a value that is not text (a list, a
		// thing WordPress stored serialized, as is_serialized() tells one) is none.
		if ( $text['bytes'] < 1 || ( 1 === preg_match( '/\A(?:[aOCbidsE]:|N;)/', (string) $text['head'] ) && in_array( (string) $text['tail'], array( ';', '}' ), true ) ) ) {
			return null;
		}
		$name = isset( $read[ self::NAME ] ) ? $read[ self::NAME ] : '';
		return array(
			'bytes'  => (int) $text['bytes'],
			'name'   => is_string( $name ) ? sanitize_file_name( $name ) : '',
			'result' => self::result_of( isset( $read[ self::RESULT ] ) ? $read[ self::RESULT ] : '' ),
		);
	}

	/**
	 * What the plots grow, as kept: one of the seven, or ''.
	 *
	 * @param int $post_id The supplier.
	 * @return string
	 */
	public static function commodity( $post_id ) {
		$kept = Supplier::fields( (int) $post_id, array( self::COMMODITY ) );
		$kept = isset( $kept[ self::COMMODITY ] ) ? $kept[ self::COMMODITY ] : '';
		$kept = is_string( $kept ) ? self::commodity_value( $kept ) : null;
		return null === $kept ? '' : $kept;
	}

	/**
	 * A commodity as sent: one of the seven, '' for none, null for anything else.
	 *
	 * @param mixed $typed What was sent.
	 * @return string|null
	 */
	public static function commodity_value( $typed ) {
		if ( ! is_string( $typed ) ) {
			return null;
		}
		$typed = trim( $typed );
		if ( '' === $typed ) {
			return '';
		}
		return in_array( $typed, self::COMMODITIES, true ) ? $typed : null;
	}

	/**
	 * The plots' summary on a product that names the supplier: one line, or '' when the
	 * supplier keeps no plot file.
	 *
	 * @param int $supplier The supplier.
	 * @return string
	 */
	public static function summary( $supplier ) {
		$kept = self::about( (int) $supplier );
		if ( null === $kept ) {
			return '';
		}
		$result = $kept['result'];
		$count  = self::problem_count( $result );
		$name   = Fields::supplier_name( (int) $supplier );
		if ( ! $result['read'] ) {
			/* translators: %s: the supplier's name. */
			return sprintf( __( 'Plot file of %s: check it again on the supplier.', 'ferndock-eudr-geolocation-check' ), $name );
		}
		if ( 0 === $count ) {
			/* translators: 1: the supplier's name, 2: how many plots its plot file has. */
			$words = sprintf( __( 'Plot file of %1$s: %2$s, no problem found.', 'ferndock-eudr-geolocation-check' ), $name, self::plots_words( $result ) );
		} else {
			/* translators: 1: the supplier's name, 2: how many problems were found in its plot file. */
			$words = sprintf( _n( 'Plot file of %1$s: %2$s problem found — see the supplier.', 'Plot file of %1$s: %2$s problems found — see the supplier.', $count, 'ferndock-eudr-geolocation-check' ), $name, number_format_i18n( $count ) );
		}
		return $words . ' ' . self::checked_words( $result );
	}

	/**
	 * The plots' summary in the product box, under the supplier.
	 *
	 * @param int    $supplier The supplier chosen.
	 * @param string $wrap     The paragraph's class (WooCommerce's own, so it lines up).
	 * @return void
	 */
	public static function show_summary( $supplier, $wrap = 'form-field' ) {
		$words = $supplier > 0 ? self::summary( $supplier ) : '';
		if ( '' === $words ) {
			return;
		}
		echo '<p class="' . esc_attr( $wrap . ' ferndock-record__plots' ) . '" data-ferndock="plot-summary">' . esc_html( $words ) . '</p>';
	}

	/**
	 * The producers named in a supplier's plot file (for WordPress's export tool).
	 *
	 * @param int $supplier The supplier.
	 * @return string[]
	 */
	public static function producers( $supplier ) {
		$kept = self::about( (int) $supplier );
		return null === $kept ? array() : $kept['result']['producers'];
	}

	/**
	 * Send the kept file back, byte for byte, to whoever may edit the supplier, from the
	 * download link with its nonce.
	 *
	 * @param mixed $from The address's fields (the request's when not a list).
	 * @return void
	 */
	public static function download( $from = null ) {
		$from = is_array( $from ) ? $from : null;
		$id   = absint( Input::address_value( 'supplier', $from ) );
		if ( $id < 1 || Supplier::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Only the people who run the shop may download a plot file.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 403 ) );
		}
		$nonce = Input::address_value( '_wpnonce', $from );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), self::DOWNLOAD . $id ) ) {
			wp_die( esc_html__( 'This download link has expired. Open the supplier again and use its link.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 403 ) );
		}
		$kept = self::kept( $id );
		if ( null === $kept ) {
			wp_die( esc_html__( 'This supplier keeps no plot file.', 'ferndock-eudr-geolocation-check' ), '', array( 'response' => 404 ) );
		}
		self::send( $kept );
		exit;
	}

	/**
	 * The kept file as the response: a file to save, never kept by a cache, its bytes as
	 * they were added.
	 *
	 * @param array<string, mixed> $kept What kept() gave.
	 * @return void
	 */
	public static function send( array $kept ) {
		nocache_headers();
		header( 'Content-Type: application/geo+json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::file_name( $kept['name'] ) . '"' );
		header( 'Content-Length: ' . strlen( $kept['text'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		$out = Csv::open();
		if ( false !== $out ) {
			Csv::write( $out, $kept['text'] );
			Csv::close( $out );
		}
	}

	/**
	 * The download's address, with its nonce.
	 *
	 * @param int $id The supplier.
	 * @return string
	 */
	public static function download_link( $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::DOWNLOAD,
					'supplier' => (int) $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::DOWNLOAD . (int) $id
		);
	}

	/**
	 * A download's file name: the name it came with, plain, ending in .geojson or .json.
	 *
	 * @param string $name The kept name.
	 * @return string
	 */
	public static function file_name( $name ) {
		$name = sanitize_file_name( (string) $name );
		$name = (string) preg_replace( '/[^A-Za-z0-9._-]/', '-', $name );
		if ( 1 !== preg_match( '/\.(geojson|json)\z/i', $name ) ) {
			$name = ( '' === $name ? 'plot-file' : $name ) . '.geojson';
		}
		return $name;
	}

	/**
	 * Take what the last save did onto the address WordPress goes to after it.
	 *
	 * @param mixed $location The address.
	 * @param int   $post_id  The post saved.
	 * @return mixed
	 */
	public static function location( $location, $post_id = 0 ) {
		if ( '' === self::$said || ! is_string( $location ) || Supplier::TYPE !== get_post_type( (int) $post_id ) ) {
			return $location;
		}
		$said       = self::$said;
		self::$said = '';
		return add_query_arg( self::SAID, $said, $location );
	}

	/**
	 * The line that says what the save did, on the supplier's form after it.
	 *
	 * @param array|null $from The address's fields (the request's when not given).
	 * @return void
	 */
	public static function notice( $from = null ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_array( $from ) && ( ! is_object( $screen ) || ! isset( $screen->post_type ) || Supplier::TYPE !== $screen->post_type || 'post' !== $screen->base ) ) {
			return;
		}
		$said  = Input::address_key( self::SAID, is_array( $from ) ? $from : null );
		$words = in_array( $said, self::SAYS, true ) ? self::said_words( $said ) : '';
		if ( '' === $words ) {
			return;
		}
		$kind = in_array( $said, array( 'kept', 'checked', 'removed' ), true ) ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $kind ) . '" data-ferndock="plot-said" data-ferndock-said="' . esc_attr( $said ) . '"><p>' . esc_html( $words ) . '</p></div>';
	}

	/**
	 * The words for what a save did.
	 *
	 * @param string $said One of SAYS.
	 * @return string
	 */
	public static function said_words( $said ) {
		if ( 'kept' === $said ) {
			return __( 'The plot file was added and checked: what was found is in the Plot file box.', 'ferndock-eudr-geolocation-check' );
		}
		if ( 'checked' === $said ) {
			return __( 'The kept plot file was checked again: what was found is in the Plot file box.', 'ferndock-eudr-geolocation-check' );
		}
		if ( 'removed' === $said ) {
			return __( 'The plot file was removed.', 'ferndock-eudr-geolocation-check' );
		}
		if ( 'big' === $said ) {
			return __( 'The file was not added:', 'ferndock-eudr-geolocation-check' ) . ' ' . Plot_Check::words( Plot_Check::TOO_BIG );
		}
		if ( 'failed' === $said ) {
			return __( 'The file was not added: it did not arrive whole. Please try again.', 'ferndock-eudr-geolocation-check' );
		}
		return __( 'The file was not added:', 'ferndock-eudr-geolocation-check' ) . ' ' . Plot_Check::words( $said );
	}

	/**
	 * One problem in words: the plot's number and its producer's name, then the rule's words.
	 *
	 * @param array<string, mixed> $finding A finding.
	 * @return string
	 */
	public static function finding_words( array $finding ) {
		$words    = Plot_Check::words( isset( $finding['rule'] ) ? (string) $finding['rule'] : '' );
		$plot     = isset( $finding['feature'] ) ? (int) $finding['feature'] : 0;
		$producer = isset( $finding['producer'] ) ? (string) $finding['producer'] : '';
		if ( $plot < 1 ) {
			/* translators: %s: what is wrong with the whole file. */
			return sprintf( __( 'The file: %s', 'ferndock-eudr-geolocation-check' ), $words );
		}
		if ( '' === $producer ) {
			/* translators: 1: the plot's number in the file, 2: what is wrong with it. */
			return sprintf( __( 'Plot %1$d: %2$s', 'ferndock-eudr-geolocation-check' ), $plot, $words );
		}
		/* translators: 1: the plot's number in the file, 2: its producer's name, 3: what is wrong with it. */
		return sprintf( __( 'Plot %1$d (%2$s): %3$s', 'ferndock-eudr-geolocation-check' ), $plot, $producer, $words );
	}

	/**
	 * The line that says when and against which rules the file was checked.
	 *
	 * @param array<string, mixed> $result What the check found.
	 * @return string
	 */
	public static function checked_words( array $result ) {
		$updated = (string) $result['rules_updated'];
		$day     = (string) $result['checked_on'];
		$now     = Plot_Check::updated();
		$shown   = '' === $day ? '' : wp_date( get_option( 'date_format' ), strtotime( $day . ' 12:00:00 UTC' ) );
		$rules   = '' === $updated ? '' : wp_date( get_option( 'date_format' ), strtotime( $updated . ' 12:00:00 UTC' ) );
		if ( '' !== $updated && '' !== $now && $updated !== $now ) {
			/* translators: 1: the day the EU's rules were updated when the file was checked, 2: the day it was checked. */
			return sprintf( __( 'Checked against the rules of %1$s on %2$s: the EU has updated them since. Tick "Check the kept file again" and press Update.', 'ferndock-eudr-geolocation-check' ), $rules, $shown );
		}
		/* translators: 1: the day the EU last updated its GeoJSON file rules, 2: the day the file was checked. */
		return sprintf( __( 'Checked against the EU\'s published GeoJSON file rules (Updated %1$s) on %2$s.', 'ferndock-eudr-geolocation-check' ), $rules, $shown );
	}

	/**
	 * The file's counts in words: plots, points, polygons, the land, one producer or several.
	 *
	 * @param array<string, mixed> $result What the check found.
	 * @return string
	 */
	public static function counts_words( array $result ) {
		$counts   = $result['counts'];
		$points   = (int) $counts['points'];
		$polygons = (int) $counts['polygons'];
		$area     = (float) $counts['area'];
		$parts    = array( self::plots_words( $result ) );
		/* translators: %s: how many points the plot file has. */
		$parts[] = sprintf( _n( '%s point', '%s points', $points, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $points ) );
		/* translators: %s: how many polygons the plot file has. */
		$parts[] = sprintf( _n( '%s polygon', '%s polygons', $polygons, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $polygons ) );
		/* translators: %s: the land the plots cover, in hectares. */
		$parts[] = sprintf( __( '%s ha in all', 'ferndock-eudr-geolocation-check' ), number_format_i18n( $area, 2 ) );
		if ( 'II' === $result['kind'] ) {
			$parts[] = __( 'several producers (Type II)', 'ferndock-eudr-geolocation-check' );
		} elseif ( 'I' === $result['kind'] ) {
			$parts[] = __( 'one producer (Type I)', 'ferndock-eudr-geolocation-check' );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * How many plots, in words.
	 *
	 * @param array<string, mixed> $result What the check found.
	 * @return string
	 */
	private static function plots_words( array $result ) {
		$plots = (int) $result['counts']['plots'];
		/* translators: %s: how many plots the plot file has. */
		return sprintf( _n( '%s plot', '%s plots', $plots, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $plots ) );
	}

	/**
	 * How many problems the check found, the unlisted ones too.
	 *
	 * @param array<string, mixed> $result What the check found.
	 * @return int
	 */
	public static function problem_count( array $result ) {
		return count( $result['findings'] ) + (int) $result['more'];
	}

	/**
	 * The seven commodities, in words.
	 *
	 * @return array<string, string>
	 */
	public static function commodity_words() {
		return array(
			'cattle'   => __( 'Cattle', 'ferndock-eudr-geolocation-check' ),
			'cocoa'    => __( 'Cocoa', 'ferndock-eudr-geolocation-check' ),
			'coffee'   => __( 'Coffee', 'ferndock-eudr-geolocation-check' ),
			'oil palm' => __( 'Oil palm', 'ferndock-eudr-geolocation-check' ),
			'rubber'   => __( 'Rubber', 'ferndock-eudr-geolocation-check' ),
			'soya'     => __( 'Soya', 'ferndock-eudr-geolocation-check' ),
			'wood'     => __( 'Wood', 'ferndock-eudr-geolocation-check' ),
		);
	}

	/**
	 * A kept result read back whole: every part there and of its type, whatever the
	 * database held.
	 *
	 * @param mixed $kept What the database held.
	 * @return array<string, mixed>
	 */
	private static function result_of( $kept ) {
		$kept     = is_array( $kept ) ? $kept : array();
		$counts   = isset( $kept['counts'] ) && is_array( $kept['counts'] ) ? $kept['counts'] : array();
		$findings = array();
		foreach ( isset( $kept['findings'] ) && is_array( $kept['findings'] ) ? $kept['findings'] : array() as $f ) {
			if ( is_array( $f ) && isset( $f['rule'] ) && is_string( $f['rule'] ) ) {
				$findings[] = array(
					'rule'     => $f['rule'],
					'feature'  => isset( $f['feature'] ) ? (int) $f['feature'] : 0,
					'producer' => isset( $f['producer'] ) && is_string( $f['producer'] ) ? $f['producer'] : '',
				);
			}
		}
		$producers = isset( $kept['producers'] ) && is_array( $kept['producers'] ) ? array_values( array_filter( $kept['producers'], 'is_string' ) ) : array();
		$day       = static function ( $v ) {
			return is_string( $v ) && 1 === preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $v ) ? $v : '';
		};
		return array(
			// A check's findings are always a list: a result without one was never read whole.
			'read'          => ! empty( $kept['read'] ) && isset( $kept['findings'] ) && is_array( $kept['findings'] ),
			'kind'          => isset( $kept['kind'] ) && in_array( $kept['kind'], array( 'I', 'II' ), true ) ? $kept['kind'] : '',
			'counts'        => array(
				'plots'    => isset( $counts['plots'] ) ? (int) $counts['plots'] : 0,
				'points'   => isset( $counts['points'] ) ? (int) $counts['points'] : 0,
				'polygons' => isset( $counts['polygons'] ) ? (int) $counts['polygons'] : 0,
				'area'     => isset( $counts['area'] ) ? (float) $counts['area'] : 0.0,
			),
			'findings'      => $findings,
			'more'          => isset( $kept['more'] ) ? max( 0, (int) $kept['more'] ) : 0,
			'producers'     => $producers,
			'rules_updated' => $day( isset( $kept['rules_updated'] ) ? $kept['rules_updated'] : '' ),
			'checked_on'    => $day( isset( $kept['checked_on'] ) ? $kept['checked_on'] : '' ),
			'commodity'     => isset( $kept['commodity'] ) && is_string( $kept['commodity'] ) && null !== self::commodity_value( $kept['commodity'] ) ? $kept['commodity'] : '',
		);
	}

	/**
	 * Remember what the save did, for the address after it.
	 *
	 * @param string $said What it did.
	 * @return string The same.
	 */
	private static function said( $said ) {
		self::$said = in_array( $said, self::SAYS, true ) ? $said : '';
		return $said;
	}
}
