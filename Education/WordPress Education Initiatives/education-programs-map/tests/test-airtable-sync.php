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
// The collaborators, stubbed: no HTTP and no database. test-feed-sync.php uses them too.
class EPM_Airtable_Client { // phpcs:ignore
	public static function fetch_all( $token, $base_id, $table ) {
		$GLOBALS['epm_airtable_reads'][] = $table;

		return 'Countries' === $table ? array() : $GLOBALS['epm_records'];
	}
}

class EPM_Geocoder { // phpcs:ignore
	public static function geocode( $city ) {
		$GLOBALS['epm_geocoded'][] = $city;

		return 'Unreachable' === $city ? null : array(
			'lat' => 1.0,
			'lng' => 2.0,
		);
	}
}

/**
 * The institutions table, kept in $GLOBALS['epm_rows'] as the rows $wpdb would
 * return: objects, with the programs as the comma-separated text the column holds.
 */
class EPM_DB { // phpcs:ignore
	public static function parse_programs( $programs_csv ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $programs_csv ) ) ) );
	}

	public static function get_by_airtable_id( $airtable_id ) {
		foreach ( $GLOBALS['epm_rows'] as $row ) {
			if ( $row->airtable_id === $airtable_id ) {
				return $row;
			}
		}

		return null;
	}

	public static function get_all( $program = '' ) {
		return array_values(
			array_filter(
				$GLOBALS['epm_rows'],
				static function ( $row ) use ( $program ) {
					return '' === $program || in_array( $program, self::parse_programs( $row->programs ), true );
				}
			)
		);
	}

	public static function insert( $data ) {
		// A save the database refuses, by the institution's name, as the real class answers one.
		if ( in_array( $data['name'] ?? '', (array) ( $GLOBALS['epm_save_refused'] ?? array() ), true ) ) {
			return new WP_Error( 'epm_insert_failed', 'Could not save the institution.' );
		}

		$id = count( $GLOBALS['epm_rows'] ) + 1;

		$GLOBALS['epm_rows'][ $id ] = (object) array( 'id' => $id );
		self::update(
			$id,
			$data + array(
				'airtable_id' => '',
				'source'      => '',
			)
		);

		return $id;
	}

	public static function update( $id, $data ) {
		if ( in_array( $data['name'] ?? '', (array) ( $GLOBALS['epm_save_refused'] ?? array() ), true ) ) {
			return new WP_Error( 'epm_update_failed', 'Could not update the institution.' );
		}

		$data['programs'] = implode( ',', $data['programs'] );
		$data['hidden']   = empty( $data['hidden'] ) ? 0 : 1;

		foreach ( $data as $column => $value ) {
			$GLOBALS['epm_rows'][ $id ]->$column = $value;
		}

		return true;
	}

	public static function hide_airtable_records_except( $program, array $keep, $source = 'airtable' ) {
		$GLOBALS['epm_kept'] = $keep;
		$hidden              = 0;

		foreach ( self::get_all( $program ) as $row ) {
			if ( $source === $row->source && ! $row->hidden && ! in_array( $row->airtable_id, $keep, true ) ) {
				$row->hidden = 1;
				++$hidden;
			}
		}

		return $hidden;
	}
}

$GLOBALS['epm_rows']           = array();
$GLOBALS['epm_geocoded']       = array();
$GLOBALS['epm_airtable_reads'] = array();
$GLOBALS['epm_options']        = array(
	'epm_airtable_settings' => array(
		'wpcc' => array(
			'token'   => 't',
			'base_id' => 'b',
		),
	),
);

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name ) { // phpcs:ignore
		return $GLOBALS['epm_options'][ $name ] ?? false;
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
