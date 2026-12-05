<?php
/**
 * Ferndock's Overview: how Ferndock is different, what it keeps and where, what Annex I says
 * of the shop's products, the EU's dates, and the two plain lines.
 *
 * @package Ferndock
 */

namespace Ferndock\Admin;

use Ferndock\Annex\Annex;
use Ferndock\Annex\Code_Match;
use Ferndock\Products\Supplier;

defined( 'ABSPATH' ) || exit;

/**
 * The Overview tab: a calm page that says what Ferndock keeps, with the suppliers'
 * count and a way to each part; the Annex I table it carries (its entries, the day it was
 * read and from where) with the shop's products counted by answer; and the EU's dates as
 * of the day they were read, in the Commission's own words.
 */
final class Screen {

	/**
	 * The tab's title.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Overview', 'ferndock-eudr-geolocation-check' );
	}

	/**
	 * The tab.
	 *
	 * @param array<string, mixed>|null $from Values standing in for the address (the tests).
	 * @return void
	 */
	public static function render( $from = null ) {
		unset( $from );
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		$suppliers = Supplier::count();
		echo '<div class="ferndock-note" data-ferndock="difference">';
		echo '<h2>' . esc_html__( 'How Ferndock is different', 'ferndock-eudr-geolocation-check' ) . '</h2>';
		echo '<p>' . esc_html__( 'Ferndock checks each supplier\'s plot file against the rules the EU publishes for its Information System (coordinate ranges, closed polygons with no holes or crossing lines, a point\'s area, the producer properties) and names each problem it finds in plain words before you upload it, and tells which of your products\' HS codes Annex I lists, as amended.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		echo '</div>';

		echo '<h2>' . esc_html__( 'What Ferndock keeps', 'ferndock-eudr-geolocation-check' ) . '</h2>';
		echo '<ul class="ferndock-keeps" data-ferndock="keeps">';
		echo '<li>' . esc_html__( 'Your suppliers: each one\'s name, the country where its goods were produced, a contact, and its plot file.', 'ferndock-eudr-geolocation-check' ) . '</li>';
		echo '<li>' . esc_html__( 'On each product: its HS code, its supplier, and the reference number and verification number of the statement that covers it, as you type them.', 'ferndock-eudr-geolocation-check' ) . '</li>';
		echo '<li>' . esc_html__( 'On each order line: a copy of those numbers as they were when the order was placed.', 'ferndock-eudr-geolocation-check' ) . '</li>';
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Everything stays in this site\'s own database. Ferndock sends nothing anywhere.', 'ferndock-eudr-geolocation-check' ) . '</p>';

		echo '<p class="ferndock-suppliers" data-ferndock="suppliers">';
		echo esc_html(
			sprintf(
				/* translators: %s: how many suppliers Ferndock keeps. */
				_n( '%s supplier so far.', '%s suppliers so far.', $suppliers, 'ferndock-eudr-geolocation-check' ),
				number_format_i18n( $suppliers )
			)
		);
		echo ' <a href="' . esc_url( Supplier::list_url() ) . '">' . esc_html__( 'Open the suppliers', 'ferndock-eudr-geolocation-check' ) . '</a>';
		echo ' · <a href="' . esc_url( Supplier::new_url() ) . '">' . esc_html__( 'Add a supplier', 'ferndock-eudr-geolocation-check' ) . '</a>';
		echo '</p>';

		self::annex();
		self::dates();

		echo '<p class="ferndock-not-advice" data-ferndock="not-advice"><strong>' . esc_html__( 'This is not legal advice.', 'ferndock-eudr-geolocation-check' ) . '</strong> ';
		echo esc_html__( 'Ferndock is not affiliated with or endorsed by the European Commission.', 'ferndock-eudr-geolocation-check' ) . '</p>';
	}

	/**
	 * The Annex I table Ferndock carries, and the shop's products by answer.
	 *
	 * @return void
	 */
	private static function annex() {
		$table = Annex::table();
		echo '<h2>' . esc_html__( 'Annex I', 'ferndock-eudr-geolocation-check' ) . '</h2>';
		echo '<div class="ferndock-annex-table" data-ferndock="annex-table">';
		if ( null === $table ) {
			/* translators: %s: why the table could not be read. */
			echo '<p class="ferndock-error" data-ferndock="annex-error">' . esc_html( sprintf( __( 'Ferndock\'s Annex I table could not be read, so no product gets an answer: %s', 'ferndock-eudr-geolocation-check' ), Annex::error() ) ) . '</p>';
			echo '</div>';
			return;
		}
		$total = count( $table['rows'] );
		$ex    = 0;
		$days  = array();
		foreach ( $table['rows'] as $row ) {
			$ex  += $row['ex'] ? 1 : 0;
			$from = $row['applies_from'];
			if ( ! isset( $days[ $from ] ) ) {
				$days[ $from ] = 0;
			}
			++$days[ $from ];
		}
		ksort( $days, SORT_STRING );
		echo '<p>';
		echo esc_html(
			sprintf(
				/* translators: %s: how many entries the table holds. */
				_n( 'Ferndock\'s table holds the %s entry of Annex I of Regulation (EU) 2023/1115, as amended.', 'Ferndock\'s table holds the %s entries of Annex I of Regulation (EU) 2023/1115, as amended.', $total, 'ferndock-eudr-geolocation-check' ),
				number_format_i18n( $total )
			)
		);
		echo ' ';
		echo esc_html(
			sprintf(
				/* translators: %s: how many entries the Annex marks "ex". */
				_n( '%s of them is marked "ex": the Annex lists only part of what its code covers, and its description says which part.', '%s of them are marked "ex": the Annex lists only part of what each code covers, and its description says which part.', $ex, 'ferndock-eudr-geolocation-check' ),
				number_format_i18n( $ex )
			)
		);
		echo '</p>';
		echo '<ul class="ferndock-keeps" data-ferndock="annex-days">';
		foreach ( $days as $from => $count ) {
			echo '<li data-ferndock-day="' . esc_attr( (string) $from ) . '">';
			echo esc_html(
				sprintf(
					/* translators: 1: the day the entries apply from, 2: how many entries. */
					_n( 'From %1$s: %2$s entry', 'From %1$s: %2$s entries', $count, 'ferndock-eudr-geolocation-check' ),
					Annex::day( (string) $from ),
					number_format_i18n( $count )
				)
			);
			echo '</li>';
		}
		echo '</ul>';
		/* translators: 1: the day the table was read, 2: the day of the consolidated text it was read from. */
		echo '<p class="description" data-ferndock="annex-source">' . esc_html( sprintf( __( 'Read on %1$s from EUR-Lex: the regulation\'s consolidated text of %2$s, which takes in the acts that amended the Annex. Each entry is in the Annex\'s own words. The plugin\'s data folder names every page it was read from, with EUR-Lex\'s notice on reusing its documents.', 'ferndock-eudr-geolocation-check' ), Annex::day( $table['read_on'] ), Annex::day( $table['consolidated_on'] ) ) ) . '</p>';

		$counts   = Products_List::counts();
		$products = $counts['products'];
		if ( 0 === $products ) {
			echo '<p data-ferndock="annex-counts">' . esc_html__( 'No products yet: each one you add gets its answer here and in the Products list.', 'ferndock-eudr-geolocation-check' ) . '</p>';
			echo '</div>';
			return;
		}
		echo '<p data-ferndock="annex-counts">';
		echo esc_html(
			sprintf(
				/* translators: %s: how many products the shop has. */
				_n( 'Your %s product, by what Annex I says of its HS code:', 'Your %s products, by what Annex I says of their HS codes:', $products, 'ferndock-eudr-geolocation-check' ),
				number_format_i18n( $products )
			)
		);
		echo '</p>';
		echo '<ul class="ferndock-keeps" data-ferndock="annex-counts-list">';
		foreach ( Code_Match::STATES as $state ) {
			$count = $counts['states'][ $state ];
			echo '<li data-ferndock-annex="' . esc_attr( $state ) . '"><a href="' . esc_url( Products_List::list_url( $state ) ) . '">' . esc_html( Code_Match::label( $state ) ) . '</a>: ';
			echo esc_html(
				sprintf(
					/* translators: %s: how many products. */
					_n( '%s product', '%s products', $count, 'ferndock-eudr-geolocation-check' ),
					number_format_i18n( $count )
				)
			);
			echo '</li>';
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'A product with variations is counted once under each answer its variations give.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		$unread = $counts['unread'];
		if ( $unread > 0 ) {
			// A read under way gets its next run if WP-Cron lost it; products added straight
			// to the database after a read ended start a new one.
			if ( Products_List::reading() ) {
				Products_List::schedule_read();
			} else {
				Products_List::start_read();
			}
			echo '<p data-ferndock="annex-unread">';
			echo esc_html(
				sprintf(
					/* translators: %s: how many products are still to be read. */
					_n( 'Still to be read: %s product. Ferndock reads it in the background and counts it here once it is read.', 'Still to be read: %s products. Ferndock reads them in the background and counts each one here once it is read.', $unread, 'ferndock-eudr-geolocation-check' ),
					number_format_i18n( $unread )
				)
			);
			echo ' <a class="button" data-ferndock="annex-read-now" href="' . esc_url( Products_List::read_url() ) . '">' . esc_html__( 'Read on now', 'ferndock-eudr-geolocation-check' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * The EU's dates, as the Commission's page gave them on the day the table was read.
	 *
	 * @return void
	 */
	private static function dates() {
		$table = Annex::table();
		if ( null === $table || array() === $table['dates'] ) {
			return;
		}
		echo '<h2>' . esc_html__( 'The EU\'s dates', 'ferndock-eudr-geolocation-check' ) . '</h2>';
		echo '<div class="ferndock-dates" data-ferndock="eu-dates">';
		/* translators: %s: the day the page was read. */
		echo '<p>' . esc_html( sprintf( __( 'As of %s, the European Commission\'s page on the regulation gives these dates, in its own words:', 'ferndock-eudr-geolocation-check' ), Annex::day( $table['read_on'] ) ) ) . '</p>';
		echo '<ul class="ferndock-keeps">';
		foreach ( $table['dates'] as $date ) {
			echo '<li data-ferndock-day="' . esc_attr( $date['day'] ) . '"><strong>' . esc_html( Annex::day( $date['day'] ) ) . '</strong>: “' . esc_html( $date['says'] ) . '”</li>';
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Which date applies to your business is for the regulation and the Commission\'s guidance to say; Ferndock does not decide it. These dates have changed before: each version of Ferndock carries them as the Commission\'s page gave them on the day it was read.', 'ferndock-eudr-geolocation-check' ) . '</p>';
		echo '</div>';
	}
}
