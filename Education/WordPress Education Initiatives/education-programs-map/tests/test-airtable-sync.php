<?php
/**
 * The per-program Airtable sync and what it hides.
 *
 * A marker is hidden when its record drops out of the sync's filter. A record
 * Airtable still returns, but that this run could not import, has not dropped
 * out, so its marker has to stay on the map.
 *
 * @package Education_Programs_Map
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, WordPress.Files.FileName -- stubs named for the methods they stand in for.
// The collaborators, stubbed: no HTTP and no database.
class EPM_Airtable_Client { // phpcs:ignore
	public static function fetch_all( $token, $base_id, $table ) {
		return 'Countries' === $table ? array() : $GLOBALS['epm_records'];
	}
}

class EPM_Geocoder { // phpcs:ignore
	public static function geocode( $city ) {
		return 'Unreachable' === $city ? null : array(
			'lat' => 1.0,
			'lng' => 2.0,
		);
	}
}

class EPM_DB { // phpcs:ignore
	public static function get_by_airtable_id() {
		return null;
	}
	public static function insert() {
		return 1;
	}
	public static function hide_airtable_records_except( $program, array $keep ) {
		$GLOBALS['epm_kept'] = $keep;
		return 0;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option() { // phpcs:ignore
		return array(
			'wpcc' => array(
				'token'   => 't',
				'base_id' => 'b',
			),
		);
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults ) { // phpcs:ignore
		return array_merge( $defaults, $args );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { // phpcs:ignore
		return $thing instanceof WP_Error;
	}
}

require __DIR__ . '/../includes/class-epm-airtable.php';

$GLOBALS['epm_records'] = array(
	array(
		'id'     => 'recImported',
		'fields' => array(
			'Name' => 'Imported University',
			'City' => 'Dhaka',
		),
	),
	array(
		'id'     => 'recNoCoords',
		'fields' => array(
			'Name' => 'Geocoder Down University',
			'City' => 'Unreachable',
		),
	),
	array(
		'id'     => 'recNoCity',
		'fields' => array( 'Name' => 'Cityless University' ),
	),
);

$result = EPM_Airtable::run_sync( 'wpcc' );

t_eq( $result['created'], 1, 'the complete record is imported' );
t_eq( count( $result['skipped'] ), 2, 'the other two are reported as skipped' );
t_eq(
	$GLOBALS['epm_kept'],
	array( 'recImported', 'recNoCoords', 'recNoCity' ),
	'a record Airtable still returns is never hidden, even when it was skipped'
);
