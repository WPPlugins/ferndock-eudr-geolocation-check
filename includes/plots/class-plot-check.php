<?php
/**
 * The plot file check: a supplier's plot file held to the rules the EU publishes for its
 * Information System, in plain PHP (no library), each problem named in the rule's own
 * words (data/geojson-rules.json), with the plot's number and its producer's name.
 *
 * @package Ferndock
 */

namespace Ferndock\Plots;

defined( 'ABSPATH' ) || exit;

/**
 * What the file is (one producer or several, how many plots, points and polygons, how much
 * land) and every problem found in it, read the way the EU's documents say its system
 * reads a plot file: the FeatureCollection, the five shapes it takes, longitude then
 * latitude within WGS 84's ranges, each number cut to 6 decimal places before the shape is
 * judged, closed polygons with no hole and no crossing sides, a point's area, the producer
 * properties spelled as the EU spells them. It checks the file's form only: a pair of
 * numbers written in the wrong order still passes when both fall inside the ranges, and
 * nothing here can tell whether land was cleared.
 */
final class Plot_Check {

	/**
	 * The EU's rules, in Ferndock's own words, as they ship in the zip.
	 */
	const RULES_FILE = 'data/geojson-rules.json';

	/**
	 * Ferndock's own limits, each named as a problem rather than passed unchecked.
	 */
	const TOO_BIG         = 'too-big';
	const TOO_DEEP        = 'too-deep';
	const TOO_MANY_PLOTS  = 'too-many-plots';
	const TOO_MANY_POINTS = 'too-many-points';

	/**
	 * The most problems one result keeps; the rest are counted.
	 */
	const FINDINGS_MAX = 200;

	/**
	 * The most comparisons of two sides the crossing check makes in one file: past it, each
	 * polygon left is named as too many points to check (a file can hold many polygons).
	 */
	const PAIRS_MAX = 4000000;

	/**
	 * The EU's own figures (API and UI Validation Rules): a point with no area counts as 4
	 * hectares, a point's area above 4 hectares is refused unless the commodity is cattle,
	 * an area given is at least 0.0001 hectares, and one commodity takes at most 1,000
	 * producers.
	 */
	const POINT_AREA_DEFAULT = 4.0;
	const POINT_AREA_MAX     = 4.0;
	const AREA_MIN           = 0.0001;
	const PRODUCERS_MAX      = 1000;

	/**
	 * The shapes the EU's document takes, spelled as it spells them.
	 */
	const TYPES = array( 'Point', 'MultiPoint', 'Polygon', 'MultiPolygon', 'GeometryCollection' );

	/**
	 * The properties the EU's system reads, spelled as it spells them.
	 */
	const PROPERTIES = array( 'ProducerName', 'ProducerCountry', 'ProductionPlace', 'Area' );

	/**
	 * The longest producer's name a result keeps.
	 */
	const NAME_MAX = 200;

	/**
	 * The rules, read once a request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $rules = null;

	/**
	 * Whether the plots grow cattle (a point may then be larger than 4 hectares).
	 *
	 * @var bool
	 */
	private $cattle = false;

	/**
	 * The problems found: rule, plot number (0 for the whole file), producer.
	 *
	 * @var array<int, array{rule: string, feature: int, producer: string}>
	 */
	private $findings = array();

	/**
	 * Each (rule, plot) already said, so a plot names a rule once.
	 *
	 * @var array<string, bool>
	 */
	private $said = array();

	/**
	 * The problems past FINDINGS_MAX, counted.
	 *
	 * @var int
	 */
	private $more = 0;

	/**
	 * The comparisons of two sides made so far.
	 *
	 * @var int
	 */
	private $pairs = 0;

	/**
	 * The counts: plots, points, polygons and the land, in hectares.
	 *
	 * @var array{plots: int, points: int, polygons: int, area: float}
	 */
	private $counts = array(
		'plots'    => 0,
		'points'   => 0,
		'polygons' => 0,
		'area'     => 0.0,
	);

	/**
	 * The producers named in the file, each once.
	 *
	 * @var array<string, bool>
	 */
	private $producers = array();

	/**
	 * One producer (Type I) or several (Type II).
	 *
	 * @var string
	 */
	private $kind = '';

	/**
	 * Whether the file could be read at all.
	 *
	 * @var bool
	 */
	private $read = false;

	/**
	 * A run, for one file.
	 *
	 * @param bool $cattle Whether the plots grow cattle.
	 */
	private function __construct( $cattle ) {
		$this->cattle = (bool) $cattle;
	}

	/**
	 * Check a plot file's text.
	 *
	 * @param mixed  $text      The file, as it was sent.
	 * @param string $commodity The commodity the plots grow (one of the seven, or '').
	 * @return array{read: bool, kind: string, counts: array{plots: int, points: int, polygons: int, area: float}, findings: array<int, array{rule: string, feature: int, producer: string}>, more: int, producers: string[], rules_updated: string}
	 */
	public static function check( $text, $commodity = '' ) {
		$run = new self( 'cattle' === $commodity );
		$run->file( is_string( $text ) ? $text : '' );
		return array(
			'read'          => $run->read,
			'kind'          => $run->kind,
			'counts'        => $run->counts,
			'findings'      => $run->findings,
			'more'          => $run->more,
			'producers'     => array_map( 'strval', array_keys( $run->producers ) ),
			'rules_updated' => self::updated(),
		);
	}

	/**
	 * The rules as they ship: id => row.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function rules() {
		$table = self::table();
		return $table['rows'];
	}

	/**
	 * The day the EU last updated its GeoJSON File Description, as the rules were read.
	 *
	 * @return string A day (YYYY-MM-DD), or '' when the rules are missing.
	 */
	public static function updated() {
		$table = self::table();
		return $table['doc_updated'];
	}

	/**
	 * The words a problem is named in: the rule's own, or Ferndock's for its own limits.
	 *
	 * @param string $rule The rule's id.
	 * @return string
	 */
	public static function words( $rule ) {
		$rule = (string) $rule;
		if ( self::TOO_BIG === $rule ) {
			$most  = size_format( FERNDOCK_PLOT_MAX_BYTES );
			$rules = self::rules();
			$eu    = isset( $rules['file-size']['says'] ) ? ' ' . $rules['file-size']['says'] : '';
			/* translators: %s: the largest plot file Ferndock reads, such as "2 MB". */
			return sprintf( __( 'The file is larger than %s, the most Ferndock reads.', 'ferndock-eudr-geolocation-check' ), $most ) . $eu;
		}
		if ( self::TOO_DEEP === $rule ) {
			$levels = FERNDOCK_PLOT_MAX_DEPTH;
			/* translators: %d: the most levels of brackets and braces Ferndock reads. */
			return sprintf( _n( 'The file nests brackets and braces deeper than %d level, the most Ferndock reads (a plot file needs about 8).', 'The file nests brackets and braces deeper than %d levels, the most Ferndock reads (a plot file needs about 8).', $levels, 'ferndock-eudr-geolocation-check' ), $levels );
		}
		if ( self::TOO_MANY_PLOTS === $rule ) {
			$plots = FERNDOCK_PLOT_MAX_FEATURES;
			/* translators: %s: the most plots Ferndock checks in one file. */
			return sprintf( _n( 'The file has more than %s plot, the most Ferndock checks in one file.', 'The file has more than %s plots, the most Ferndock checks in one file.', $plots, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $plots ) );
		}
		if ( self::TOO_MANY_POINTS === $rule ) {
			$points = FERNDOCK_PLOT_MAX_VERTICES;
			/* translators: %s: the most points of one polygon Ferndock checks for crossing lines. */
			return sprintf( _n( 'This polygon has too many points to check for crossing lines (more than %s point): Ferndock names it rather than pass it unchecked.', 'This polygon has too many points to check for crossing lines (more than %s points): Ferndock names it rather than pass it unchecked.', $points, 'ferndock-eudr-geolocation-check' ), number_format_i18n( $points ) );
		}
		$rules = self::rules();
		return isset( $rules[ $rule ]['says'] ) ? $rules[ $rule ]['says'] : '';
	}

	/**
	 * The rules file, read once: its rows by id and the GeoJSON document's date.
	 *
	 * @return array{rows: array<string, array<string, string>>, doc_updated: string}
	 */
	private static function table() {
		if ( null !== self::$rules ) {
			return self::$rules;
		}
		$out  = array(
			'rows'        => array(),
			'doc_updated' => '',
		);
		$path = FERNDOCK_DIR . self::RULES_FILE;
		$doc  = is_readable( $path ) ? wp_json_file_decode( $path, array( 'associative' => true ) ) : null;
		if ( is_array( $doc ) && isset( $doc['rows'] ) && is_array( $doc['rows'] ) ) {
			foreach ( $doc['rows'] as $row ) {
				if ( is_array( $row ) && isset( $row['id'], $row['says'] ) && is_string( $row['id'] ) && is_string( $row['says'] ) ) {
					$out['rows'][ $row['id'] ] = array_map( 'strval', array_filter( $row, 'is_string' ) );
				}
			}
			$day = isset( $doc['doc_updated'] ) && is_string( $doc['doc_updated'] ) ? $doc['doc_updated'] : '';
			if ( 1 === preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $day ) ) {
				$out['doc_updated'] = $day;
			}
		}
		self::$rules = $out;
		return $out;
	}

	/**
	 * Read the whole file: its form first, then each plot.
	 *
	 * @param string $text The file.
	 * @return void
	 */
	private function file( $text ) {
		if ( strlen( $text ) > FERNDOCK_PLOT_MAX_BYTES ) {
			$this->find( self::TOO_BIG, 0, '' );
			return;
		}
		// A byte order mark is read past, as JSON readers may (RFC 8259, section 8.1).
		if ( 0 === strncmp( $text, "\xEF\xBB\xBF", 3 ) ) {
			$text = substr( $text, 3 );
		}
		$start = ltrim( $text, " \t\r\n" );
		// A PDF, a zip (a Word or Excel file, or a locked one) or an old Office file, which a
		// password-protected document is, or bytes that are not UTF-8 text.
		if ( '' === $start || 0 === strncmp( $start, '%PDF', 4 ) || 0 === strncmp( $start, "PK\x03\x04", 4 ) || 0 === strncmp( $start, "\xD0\xCF\x11\xE0", 4 ) || 1 !== preg_match( '//u', $start ) || ! in_array( $start[0], array( '{', '[' ), true ) ) {
			$this->find( 'file-format', 0, '' );
			return;
		}
		// PHP counts the values inside the deepest bracket as a level of their own: its depth is
		// one more than the brackets and braces a file may nest.
		$doc = json_decode( $text, false, FERNDOCK_PLOT_MAX_DEPTH + 1 );
		if ( JSON_ERROR_DEPTH === json_last_error() ) {
			$this->find( self::TOO_DEEP, 0, '' );
			return;
		}
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$this->find( 'syntax', 0, '' );
			return;
		}
		$this->read = true;
		if ( ! is_object( $doc ) || ! isset( $doc->type ) || 'FeatureCollection' !== $doc->type || ! isset( $doc->features ) || ! is_array( $doc->features ) || ! $doc->features ) {
			$this->find( 'feature-collection', 0, '' );
			return;
		}
		$features = $doc->features;
		$total    = count( $features );
		if ( $total > FERNDOCK_PLOT_MAX_FEATURES ) {
			$this->find( self::TOO_MANY_PLOTS, 0, '' );
			return;
		}
		$this->kind = $this->several( $features ) ? 'II' : 'I';
		foreach ( $features as $i => $feature ) {
			$this->feature( $feature, (int) $i + 1 );
		}
		if ( count( $this->producers ) > self::PRODUCERS_MAX ) {
			$this->find( 'producers-max', 0, '' );
		}
		$this->counts['area'] = round( $this->counts['area'], 4 );
	}

	/**
	 * Whether the file names several producers (Type II): two or more pairs of ProducerName
	 * and ProducerCountry among the plots that carry either.
	 *
	 * @param array<int, mixed> $features The plots.
	 * @return bool
	 */
	private function several( array $features ) {
		$seen = array();
		foreach ( $features as $feature ) {
			$props = self::props( $feature );
			$name  = isset( $props['ProducerName'] ) && is_string( $props['ProducerName'] ) ? trim( $props['ProducerName'] ) : '';
			$where = isset( $props['ProducerCountry'] ) && is_string( $props['ProducerCountry'] ) ? strtoupper( trim( $props['ProducerCountry'] ) ) : '';
			if ( '' === $name && '' === $where ) {
				continue;
			}
			$seen[ $name . "\n" . $where ] = true;
			if ( count( $seen ) > 1 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One plot: its shape, its properties, its area.
	 *
	 * @param mixed $feature The plot.
	 * @param int   $n       Its number in the file, from 1.
	 * @return void
	 */
	private function feature( $feature, $n ) {
		++$this->counts['plots'];
		if ( ! is_object( $feature ) || ! isset( $feature->type ) || 'Feature' !== $feature->type ) {
			$this->find( 'feature', $n, '' );
			return;
		}
		$props    = self::props( $feature );
		$producer = isset( $props['ProducerName'] ) && is_string( $props['ProducerName'] ) ? trim( wp_strip_all_tags( $props['ProducerName'] ) ) : '';
		$producer = mb_substr( $producer, 0, self::NAME_MAX, 'UTF-8' );
		if ( '' !== $producer && count( $this->producers ) <= self::PRODUCERS_MAX ) {
			$this->producers[ $producer ] = true;
		}
		foreach ( array_keys( $props ) as $key ) {
			$key   = (string) $key;
			$lower = strtolower( $key );
			if ( 'geometry' === $lower || ( in_array( $lower, array_map( 'strtolower', self::PROPERTIES ), true ) && ! in_array( $key, self::PROPERTIES, true ) ) ) {
				$this->find( 'property-name', $n, $producer );
			}
		}
		$geometry = isset( $feature->geometry ) ? $feature->geometry : null;
		$shape    = is_object( $geometry ) ? $this->geometry( $geometry, $n, $producer ) : null;
		if ( ! is_object( $geometry ) ) {
			$this->find( 'feature', $n, $producer );
		}
		$this->area( $props, $shape, $n, $producer );
		if ( array_key_exists( 'ProducerCountry', $props ) ) {
			$where = $props['ProducerCountry'];
			if ( ! is_string( $where ) || 1 !== preg_match( '/\A[A-Za-z]{2}\z/', $where ) || ! self::is_country( strtoupper( $where ) ) ) {
				$this->find( 'producer-country', $n, $producer );
			}
		} elseif ( 'II' === $this->kind ) {
			$this->find( 'producer-country-each', $n, $producer );
		}
	}

	/**
	 * A point's area (the EU's property, in hectares), and the land each plot adds.
	 *
	 * @param array<string, mixed> $props    The plot's properties.
	 * @param array|null           $shape    What geometry() found: points, polygons' land.
	 * @param int                  $n        The plot's number.
	 * @param string               $producer Its producer's name.
	 * @return void
	 */
	private function area( array $props, $shape, $n, $producer ) {
		$points = is_array( $shape ) ? $shape['points'] : 0;
		$land   = is_array( $shape ) ? $shape['land'] : 0.0;
		$given  = array_key_exists( 'Area', $props );
		$value  = $given ? $props['Area'] : null;
		$number = ( is_int( $value ) || is_float( $value ) ) && ! is_bool( $value );
		if ( $given && ! $number ) {
			$this->find( 'area-number', $n, $producer );
		}
		if ( $points > 0 ) {
			if ( $number && (float) $value > self::POINT_AREA_MAX && ! $this->cattle ) {
				$this->find( 'area-point-max', $n, $producer );
			}
			if ( $number && (float) $value < self::AREA_MIN ) {
				$this->find( 'area-min', $n, $producer );
			}
			// What the EU counts: the area given, 4 hectares when none is, 0 for words.
			$each  = $number ? max( 0.0, (float) $value ) : ( $given ? 0.0 : self::POINT_AREA_DEFAULT );
			$land += $each * $points;
		}
		$this->counts['area'] += $land;
	}

	/**
	 * One shape, and inside a GeometryCollection each of its shapes.
	 *
	 * @param object $g        The shape.
	 * @param int    $n        The plot's number.
	 * @param string $producer Its producer's name.
	 * @param int    $depth    How many collections it sits in.
	 * @return array{points: int, land: float}|null What it holds, or null when it is no shape the EU takes.
	 */
	private function geometry( $g, $n, $producer, $depth = 0 ) {
		$type = isset( $g->type ) && is_string( $g->type ) ? $g->type : '';
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$this->find( 'geometry-type', $n, $producer );
			return null;
		}
		$out = array(
			'points' => 0,
			'land'   => 0.0,
		);
		if ( 'GeometryCollection' === $type ) {
			$parts = isset( $g->geometries ) && is_array( $g->geometries ) ? $g->geometries : null;
			if ( null === $parts || count( $parts ) < 2 ) {
				$this->find( 'multi-count', $n, $producer );
			}
			foreach ( (array) $parts as $part ) {
				$got = is_object( $part ) ? $this->geometry( $part, $n, $producer, $depth + 1 ) : null;
				if ( ! is_object( $part ) ) {
					$this->find( 'geometry-type', $n, $producer );
				}
				if ( is_array( $got ) ) {
					$out['points'] += $got['points'];
					$out['land']   += $got['land'];
				}
			}
			return $out;
		}
		$c = isset( $g->coordinates ) ? $g->coordinates : null;
		if ( ! is_array( $c ) ) {
			$this->find( 'position', $n, $producer );
			return null;
		}
		if ( 'Point' === $type ) {
			if ( null !== $this->position( $c, $n, $producer ) ) {
				++$this->counts['points'];
				$out['points'] = 1;
			}
			return $out;
		}
		if ( 'MultiPoint' === $type ) {
			if ( count( $c ) < 2 ) {
				$this->find( 'multi-count', $n, $producer );
			}
			$cut = array();
			foreach ( $c as $p ) {
				$q = $this->position( $p, $n, $producer );
				if ( null === $q ) {
					continue;
				}
				$key = $q[0] . ',' . $q[1];
				if ( isset( $cut[ $key ] ) ) {
					$this->find( 'duplicate-point', $n, $producer );
				}
				$cut[ $key ] = true;
				++$this->counts['points'];
				++$out['points'];
			}
			return $out;
		}
		$polygons = 'Polygon' === $type ? array( $c ) : $c;
		if ( 'MultiPolygon' === $type && count( $c ) < 2 ) {
			$this->find( 'multi-count', $n, $producer );
		}
		foreach ( $polygons as $rings ) {
			++$this->counts['polygons'];
			$out['land'] += $this->polygon( $rings, $n, $producer );
		}
		return $out;
	}

	/**
	 * One polygon: four points or more, closed, no hole, no repeated point once each number
	 * is cut to 6 decimal places, not one straight line, no crossing sides.
	 *
	 * @param mixed  $rings    The polygon's rings (the first the outline).
	 * @param int    $n        The plot's number.
	 * @param string $producer Its producer's name.
	 * @return float The land it encloses, in hectares (0 when it cannot be judged).
	 */
	private function polygon( $rings, $n, $producer ) {
		if ( ! is_array( $rings ) || ! $rings || ! is_array( $rings[0] ) ) {
			$this->find( 'polygon-points', $n, $producer );
			return 0.0;
		}
		$ring = array();
		foreach ( $rings[0] as $p ) {
			$q = $this->position( $p, $n, $producer );
			if ( null === $q ) {
				return 0.0;
			}
			$ring[] = $q;
		}
		// Read after the outline's points: a MultiPolygon one pair of brackets short is a list
		// of rings whose "points" are numbers, never a polygon with holes.
		if ( count( $rings ) > 1 ) {
			$this->find( 'polygon-hole', $n, $producer );
		}
		$count = count( $ring );
		if ( $count < 4 ) {
			$this->find( 'polygon-points', $n, $producer );
			return 0.0;
		}
		$raw = $rings[0];
		// Read as numbers: 1 and 1.0 are the same longitude.
		if ( (float) $raw[0][0] !== (float) $raw[ $count - 1 ][0] || (float) $raw[0][1] !== (float) $raw[ $count - 1 ][1] ) {
			$this->find( 'polygon-closed', $n, $producer );
			return 0.0;
		}
		array_pop( $ring );
		$seen = array();
		foreach ( $ring as $q ) {
			$key = $q[0] . ',' . $q[1];
			if ( isset( $seen[ $key ] ) ) {
				$this->find( 'duplicate-point', $n, $producer );
				return 0.0;
			}
			$seen[ $key ] = true;
		}
		if ( count( $ring ) < 3 ) {
			$this->find( 'polygon-points', $n, $producer );
			return 0.0;
		}
		if ( self::straight( $ring ) ) {
			$this->find( 'straight-line', $n, $producer );
			return 0.0;
		}
		if ( count( $ring ) > FERNDOCK_PLOT_MAX_VERTICES ) {
			$this->find( self::TOO_MANY_POINTS, $n, $producer );
			return 0.0;
		}
		$crossing = $this->crossing( $ring );
		if ( null === $crossing ) {
			$this->find( self::TOO_MANY_POINTS, $n, $producer );
			return 0.0;
		}
		if ( $crossing ) {
			$this->find( 'polygon-crossing', $n, $producer );
			return 0.0;
		}
		return self::hectares( $ring );
	}

	/**
	 * One point: a list of two numbers or more, longitude then latitude, in range; given
	 * back cut to 6 decimal places, in millionths of a degree.
	 *
	 * @param mixed  $p        The point.
	 * @param int    $n        The plot's number.
	 * @param string $producer Its producer's name.
	 * @return array{0: int, 1: int}|null
	 */
	private function position( $p, $n, $producer ) {
		if ( ! is_array( $p ) || count( $p ) < 2 || ! isset( $p[0], $p[1] ) ) {
			$this->find( 'position', $n, $producer );
			return null;
		}
		foreach ( $p as $v ) {
			if ( ! is_int( $v ) && ! is_float( $v ) ) {
				$this->find( 'position', $n, $producer );
				return null;
			}
		}
		if ( $p[0] < -180 || $p[0] > 180 || $p[1] < -90 || $p[1] > 90 ) {
			$this->find( 'range', $n, $producer );
			return null;
		}
		return array( self::cut( $p[0] ), self::cut( $p[1] ) );
	}

	/**
	 * A number cut (not rounded) to 6 decimal places, as the EU's system stores it, in
	 * millionths: read from its decimal writing, so -49.004616 stays -49004616.
	 *
	 * @param int|float $v The number.
	 * @return int
	 */
	private static function cut( $v ) {
		$s     = sprintf( '%.9F', (float) $v );
		$neg   = '-' === $s[0];
		$s     = ltrim( $s, '-' );
		$dot   = (int) strpos( $s, '.' );
		$whole = (int) substr( $s, 0, $dot );
		$part  = (int) substr( $s, $dot + 1, 6 );
		$m     = $whole * 1000000 + $part;
		return $neg ? -$m : $m;
	}

	/**
	 * Whether every point lies on one straight line (exact, in millionths).
	 *
	 * @param array<int, array{0: int, 1: int}> $ring The points, the closing one taken off.
	 * @return bool
	 */
	private static function straight( array $ring ) {
		$a = $ring[0];
		$b = $ring[1];
		$m = count( $ring );
		for ( $i = 2; $i < $m; $i++ ) {
			if ( 0 !== self::turn( $a, $b, $ring[ $i ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Which way c lies from the line a→b: 1 left, -1 right, 0 on it.
	 *
	 * @param array{0: int, 1: int} $a A point.
	 * @param array{0: int, 1: int} $b A point.
	 * @param array{0: int, 1: int} $c A point.
	 * @return int
	 */
	private static function turn( array $a, array $b, array $c ) {
		$left  = ( $b[0] - $a[0] ) * ( $c[1] - $a[1] );
		$right = ( $b[1] - $a[1] ) * ( $c[0] - $a[0] );
		return $left <=> $right;
	}

	/**
	 * Whether c, on the line a→b, lies between a and b.
	 *
	 * @param array{0: int, 1: int} $a A point.
	 * @param array{0: int, 1: int} $b A point.
	 * @param array{0: int, 1: int} $c A point.
	 * @return bool
	 */
	private static function between( array $a, array $b, array $c ) {
		return min( $a[0], $b[0] ) <= $c[0] && $c[0] <= max( $a[0], $b[0] ) && min( $a[1], $b[1] ) <= $c[1] && $c[1] <= max( $a[1], $b[1] );
	}

	/**
	 * Whether two sides meet (cross, touch or run over each other).
	 *
	 * @param array{0: int, 1: int} $a One side's start.
	 * @param array{0: int, 1: int} $b Its end.
	 * @param array{0: int, 1: int} $c The other side's start.
	 * @param array{0: int, 1: int} $d Its end.
	 * @return bool
	 */
	private static function meet( array $a, array $b, array $c, array $d ) {
		$o1 = self::turn( $a, $b, $c );
		$o2 = self::turn( $a, $b, $d );
		$o3 = self::turn( $c, $d, $a );
		$o4 = self::turn( $c, $d, $b );
		if ( $o1 * $o2 < 0 && $o3 * $o4 < 0 ) {
			return true;
		}
		return ( 0 === $o1 && self::between( $a, $b, $c ) ) || ( 0 === $o2 && self::between( $a, $b, $d ) ) || ( 0 === $o3 && self::between( $c, $d, $a ) ) || ( 0 === $o4 && self::between( $c, $d, $b ) );
	}

	/**
	 * Whether any two sides of the outline cross, touch or fold back over each other: the
	 * sides sorted by their leftmost point, each compared only with the sides its width
	 * overlaps. Null when the file's budget of comparisons runs out first.
	 *
	 * @param array<int, array{0: int, 1: int}> $ring The points, the closing one taken off.
	 * @return bool|null
	 */
	private function crossing( array $ring ) {
		$m     = count( $ring );
		$sides = array();
		for ( $k = 0; $k < $m; $k++ ) {
			$a = $ring[ $k ];
			$b = $ring[ ( $k + 1 ) % $m ];
			$c = $ring[ ( $k + 2 ) % $m ];
			// Two sides one after the other on one line, the second turning back over the first.
			if ( 0 === self::turn( $a, $b, $c ) && ( $a[0] - $b[0] ) * ( $c[0] - $b[0] ) + ( $a[1] - $b[1] ) * ( $c[1] - $b[1] ) > 0 ) {
				return true;
			}
			$sides[] = array( $k, $a, $b, min( $a[0], $b[0] ), max( $a[0], $b[0] ), min( $a[1], $b[1] ), max( $a[1], $b[1] ) );
		}
		usort(
			$sides,
			static function ( $x, $y ) {
				return $x[3] <=> $y[3];
			}
		);
		for ( $i = 0; $i < $m; $i++ ) {
			$s = $sides[ $i ];
			for ( $j = $i + 1; $j < $m && $sides[ $j ][3] <= $s[4]; $j++ ) {
				$t   = $sides[ $j ];
				$gap = abs( $s[0] - $t[0] );
				if ( 1 === $gap || $m - 1 === $gap || $t[6] < $s[5] || $t[5] > $s[6] ) {
					continue;
				}
				if ( ++$this->pairs > self::PAIRS_MAX ) {
					return null;
				}
				if ( self::meet( $s[1], $s[2], $t[1], $t[2] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The land a polygon encloses, in hectares, on the sphere WGS 84's major radius draws
	 * (Chamberlain and Duquette's formula, as map libraries use it).
	 *
	 * @param array<int, array{0: int, 1: int}> $ring The points, in millionths.
	 * @return float
	 */
	private static function hectares( array $ring ) {
		$r   = 6378137.0;
		$m   = count( $ring );
		$sum = 0.0;
		for ( $i = 0; $i < $m; $i++ ) {
			$p    = $ring[ $i ];
			$q    = $ring[ ( $i + 1 ) % $m ];
			$sum += deg2rad( ( $q[0] - $p[0] ) / 1000000 ) * ( 2 + sin( deg2rad( $p[1] / 1000000 ) ) + sin( deg2rad( $q[1] / 1000000 ) ) );
		}
		return abs( $sum * $r * $r / 2 ) / 10000;
	}

	/**
	 * A plot's properties, as a list by name (none when it has none).
	 *
	 * @param mixed $feature The plot.
	 * @return array<string, mixed>
	 */
	private static function props( $feature ) {
		return is_object( $feature ) && isset( $feature->properties ) && is_object( $feature->properties ) ? get_object_vars( $feature->properties ) : array();
	}

	/**
	 * Whether a code is a country of ISO 3166-1, as WooCommerce lists them.
	 *
	 * @param string $code Two capital letters.
	 * @return bool
	 */
	private static function is_country( $code ) {
		$all = function_exists( 'WC' ) && is_object( WC()->countries ) ? WC()->countries->get_countries() : array();
		return isset( $all[ $code ] );
	}

	/**
	 * Say a problem, once for its plot.
	 *
	 * @param string $rule     The rule's id.
	 * @param int    $n        The plot's number (0 for the whole file).
	 * @param string $producer Its producer's name.
	 * @return void
	 */
	private function find( $rule, $n, $producer ) {
		$key = $rule . '#' . $n;
		if ( isset( $this->said[ $key ] ) ) {
			return;
		}
		$this->said[ $key ] = true;
		if ( count( $this->findings ) >= self::FINDINGS_MAX ) {
			++$this->more;
			return;
		}
		$this->findings[] = array(
			'rule'     => (string) $rule,
			'feature'  => (int) $n,
			'producer' => (string) $producer,
		);
	}
}
