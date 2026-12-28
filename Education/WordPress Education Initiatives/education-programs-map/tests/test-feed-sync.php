<?php
/**
 * The per-program sync reading the Education Directory feed.
 *
 * A program whose source is the feed needs no token: its institutions come from
 * a public address that lists the confirmed schools. The first sync from the
 * feed must not leave two markers for one school, so an institution the
 * Airtable sync made is taken over by its name. A feed that could not be read,
 * or that lists nothing, changes nothing and hides nothing.
 *
 * The database, the geocoder and the Airtable client are the stubs of
 * test-airtable-sync.php, which run-tests.php loads first. The feed client is
 * the real one, over a stubbed wp_safe_remote_get().
 *
 * Every school here is invented: the names hold "Example" and the addresses are
 * on example.org.
 *
 * @package Education_Programs_Map
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.ClassComment.Missing, Squiz.Commenting.VariableComment.Missing, WordPress.Files.FileName, Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed, WordPress.WP.AlternativeFunctions.parse_url_parse_url, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- stubs named for the functions they stand in for, in a test that runs without WordPress.
defined( 'EPM_VERSION' ) || define( 'EPM_VERSION', '0.0.0-test' );

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $message;

		public function __construct( $code = '', $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}
	}
}

/**
 * The one request the feed sync makes: recorded, and answered with what a test planted.
 *
 * @param string $url  The address asked for.
 * @param array  $args The request's arguments.
 * @return array|WP_Error
 */
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['epm_http'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	return $GLOBALS['epm_feed_response'];
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'] ?? '';
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'] ?? '';
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function home_url( $path = '' ) {
	return 'https://map.example.org' . $path;
}

if ( is_file( __DIR__ . '/../includes/class-epm-feed-client.php' ) ) {
	require __DIR__ . '/../includes/class-epm-feed-client.php';
}

/**
 * Start a test from an empty table, with the settings given.
 *
 * @param array $settings The stored connection settings, by program.
 */
function epm_feed_reset( array $settings = array() ) {
	$GLOBALS['epm_rows']           = array();
	$GLOBALS['epm_geocoded']       = array();
	$GLOBALS['epm_airtable_reads'] = array();
	$GLOBALS['epm_http']           = array();
	$GLOBALS['epm_kept']           = null;
	$GLOBALS['epm_options']        = array( 'epm_airtable_settings' => $settings );
}

/**
 * A row as it sits in the institutions table.
 *
 * @param array $columns Columns that differ from an Airtable-made WPCredits row.
 * @return object
 */
function epm_feed_row( array $columns ) {
	$id  = count( $GLOBALS['epm_rows'] ) + 1;
	$row = (object) array_merge(
		array(
			'id'               => $id,
			'name'             => '',
			'city'             => 'Old City',
			'country'          => 'Old Country',
			'latitude'         => 10.0,
			'longitude'        => 20.0,
			'programs'         => 'wpcredits',
			'event_count'      => 0,
			'website'          => '',
			'wpcc_url'         => '',
			'student_club_url' => '',
			'airtable_id'      => sprintf( 'recEXAMPLE%07d', $id ),
			'source'           => 'airtable',
			'hidden'           => 0,
		),
		$columns
	);

	$GLOBALS['epm_rows'][ $id ] = $row;

	return $row;
}

/**
 * A place as the feed lists it.
 *
 * @param string     $key  The school's key in the feed.
 * @param string     $name Its name.
 * @param string     $city Its city.
 * @param float|null $lat  Its latitude, or null when the feed has none.
 * @param float|null $lng  Its longitude, or null when the feed has none.
 * @return array
 */
function epm_feed_place( $key, $name, $city, $lat = null, $lng = null ) {
	return array(
		'key'     => $key,
		'name'    => $name,
		'city'    => $city,
		'country' => 'Spain',
		'website' => 'https://' . $key . '.example.org/',
		'lat'     => $lat,
		'lng'     => $lng,
	);
}

/**
 * What the feed's address answers next.
 *
 * @param mixed $body The body: an array is sent as JSON, a string as it is.
 * @param int   $code The HTTP status.
 */
function epm_feed_answers( $body, $code = 200 ) {
	$GLOBALS['epm_feed_response'] = array(
		'response' => array( 'code' => $code ),
		'body'     => is_string( $body ) ? $body : json_encode( $body ),
	);
}

/**
 * The table as text, to tell whether a sync changed anything in it.
 *
 * @return string
 */
function epm_feed_table() {
	return json_encode( array_values( $GLOBALS['epm_rows'] ) );
}

/**
 * The message of a sync that failed, or '' for one that did not.
 *
 * @param mixed $result What run_sync() returned.
 * @return string
 */
function epm_feed_error( $result ) {
	return is_wp_error( $result ) ? $result->get_error_message() : '';
}

/*
 * The settings. WPCredits reads the feed unless its settings say otherwise, and
 * that holds for a site that saved an Airtable connection before the feed
 * existed. Every other program stays on Airtable.
 */
epm_feed_reset(
	array(
		'wpcredits' => array(
			'token'   => 'saved-before',
			'base_id' => 'appSAVEDBEFORE',
		),
	)
);

$credits = EPM_Airtable::get_settings( 'wpcredits' );
$club    = EPM_Airtable::get_settings( 'student_club' );

t_eq( $credits['source'] ?? null, 'feed', 'WPCredits reads the feed by default, also where an Airtable connection was saved before' );
t_eq( $credits['feed_url'] ?? null, 'https://wordpresseducation.org/wp-json/wpcpm/v1/partner-places', 'the default feed address is the Education Directory\'s' );
t_eq( array( $club['source'] ?? null, $club['feed_url'] ?? null ), array( 'airtable', '' ), 'Student Club stays on Airtable and has no feed address' );

epm_feed_reset();

t_ok( EPM_Airtable::is_configured( 'wpcredits' ), 'with a feed address a program is configured, with no token and no base ID' );
t_ok( ! EPM_Airtable::is_configured( 'student_club' ), 'a program on Airtable still needs its token and base ID' );

epm_feed_reset( array( 'wpcredits' => array( 'feed_url' => '' ) ) );

t_ok( ! EPM_Airtable::is_configured( 'wpcredits' ), 'without a feed address a program on the feed is not configured' );

/*
 * The first sync from the feed, on a table the Airtable sync filled.
 */
epm_feed_reset();

$taken   = epm_feed_row(
	array(
		'name'     => 'Example University',
		'wpcc_url' => 'https://example.org/campus-connect/',
		'programs' => 'wpcredits,student_club',
	)
);
$reshown = epm_feed_row(
	array(
		'name'   => 'EXAMPLE COLLEGE',
		'hidden' => 1,
	)
);
$gone    = epm_feed_row( array( 'name' => 'Example Gone School' ) );

// Added by hand, under the name of a school the feed lists.
$by_hand   = epm_feed_row(
	array(
		'name'        => 'Example New School',
		'airtable_id' => '',
		'source'      => '',
	)
);
$events    = epm_feed_row(
	array(
		'name'        => 'Example Campus Events',
		'programs'    => 'wpcc,wpcredits',
		'airtable_id' => 'cc:0123456789abcdef',
		'source'      => 'campus_connect',
	)
);
$hand_was  = json_encode( $by_hand );
$event_was = json_encode( $events );

epm_feed_answers(
	array(
		'generated' => '2026-12-28T10:00:00+00:00',
		'places'    => array(
			epm_feed_place( 'aaaa000000000001', 'Example University', 'Madrid', 40.4168, -3.7038 ),
			epm_feed_place( 'aaaa000000000002', ' Example College ', 'Krakow' ),
			epm_feed_place( 'aaaa000000000003', 'Example New School', 'Porto', 41, -8 ),
		),
	)
);

$first = EPM_Airtable::run_sync( 'wpcredits' );

t_eq( epm_feed_error( $first ), '', 'a sync from the feed needs no token' );
t_eq(
	is_array( $first ) ? $first : null,
	array(
		'created' => 1,
		'updated' => 2,
		'hidden'  => 1,
		'skipped' => array(),
	),
	'the first feed sync updates the two schools Airtable made, adds the new one and hides the one the feed does not list'
);
t_eq( count( $GLOBALS['epm_rows'] ), 6, 'a school taken over by its name gets no second row' );
t_eq(
	array( $taken->airtable_id, $taken->source, $taken->city, $taken->country, $taken->website, $taken->hidden ),
	array( 'feed:aaaa000000000001', 'airtable', 'Madrid', 'Spain', 'https://aaaa000000000001.example.org/', 0 ),
	'the row Airtable made gets the feed\'s key, with a prefix no Airtable ID has, and the feed\'s city, country and website'
);
t_eq( array( $taken->latitude, $taken->longitude ), array( 40.4168, -3.7038 ), 'coordinates the feed gives are used as they are' );
t_eq( array( $taken->programs, $taken->wpcc_url ), array( 'wpcredits,student_club', 'https://example.org/campus-connect/' ), 'what was added to the row by hand, another program and a link, is kept' );
t_eq(
	array( $reshown->airtable_id, $reshown->name, $reshown->hidden ),
	array( 'feed:aaaa000000000002', 'Example College', 0 ),
	'names are compared trimmed and whatever the case, and a hidden school the feed lists is shown again'
);
t_eq( array( $reshown->latitude, $reshown->longitude, $GLOBALS['epm_geocoded'] ), array( 1.0, 2.0, array( 'Krakow' ) ), 'a school the feed gives no coordinates for is geocoded, and no other' );

$added = EPM_DB::get_by_airtable_id( 'feed:aaaa000000000003' );

t_eq(
	$added ? array( $added->name, $added->city, $added->programs, $added->source, $added->latitude, $added->longitude, $added->hidden ) : null,
	array( 'Example New School', 'Porto', 'wpcredits', 'airtable', 41.0, -8.0, 0 ),
	'a school new in the feed is added, as an institution of the program'
);
t_eq( array( $gone->hidden, $gone->airtable_id ), array( 1, 'recEXAMPLE0000003' ), 'an institution Airtable made that the feed does not list is hidden, not deleted' );
t_eq( json_encode( $by_hand ), $hand_was, 'an institution added by hand is untouched, even when the feed lists a school of its name' );
t_eq( json_encode( $events ), $event_was, 'a marker of the Campus Connect events sync is untouched' );
t_eq( $GLOBALS['epm_airtable_reads'], array(), 'nothing is read from Airtable' );

$request = $GLOBALS['epm_http'][0] ?? array(
	'url'  => null,
	'args' => array(),
);

t_eq(
	array( count( $GLOBALS['epm_http'] ), $request['url'], $request['args']['timeout'] ?? null, $request['args']['user-agent'] ?? null ),
	array( 1, 'https://wordpresseducation.org/wp-json/wpcpm/v1/partner-places', 10, 'Education Programs Map/' . EPM_VERSION . '; https://map.example.org/' ),
	'the feed is read once, with a ten second timeout, by a client that names itself'
);

/*
 * The next sync finds each school by its key, and a school that left the feed
 * is hidden.
 */
$table_was = epm_feed_table();
$second    = EPM_Airtable::run_sync( 'wpcredits' );

t_eq(
	is_array( $second ) ? array( $second['created'], $second['updated'], $second['hidden'], count( $GLOBALS['epm_rows'] ) ) : null,
	array( 0, 3, 0, 6 ),
	'a second sync of the same feed finds every school by its key: nothing is added and nothing is hidden'
);
t_eq( epm_feed_table(), $table_was, 'and the table is as it was' );

epm_feed_answers(
	array(
		'places' => array(
			epm_feed_place( 'aaaa000000000001', 'Example University Renamed', 'Madrid', 40.4168, -3.7038 ),
			epm_feed_place( 'aaaa000000000002', 'Example College', 'Krakow', 50.0647, 19.945 ),
		),
	)
);

$third = EPM_Airtable::run_sync( 'wpcredits' );

t_eq( is_array( $third ) ? array( $third['created'], $third['updated'], $third['hidden'] ) : null, array( 0, 2, 1 ), 'a school gone from the feed is hidden' );
t_eq( array( $added ? $added->hidden : null, count( $GLOBALS['epm_rows'] ) ), array( 1, 6 ), 'the row the feed made stays in the table, hidden' );
t_eq( array( $taken->name, $taken->airtable_id ), array( 'Example University Renamed', 'feed:aaaa000000000001' ), 'a school renamed in the feed keeps its row: the key finds it' );

/*
 * Schools that share a name each take over one row. When the feed's keys
 * change, the rows are found by name again.
 */
epm_feed_reset();

$twin_one = epm_feed_row( array( 'name' => 'Example Twin School' ) );
$twin_two = epm_feed_row( array( 'name' => 'Example Twin School' ) );

epm_feed_answers(
	array(
		'places' => array(
			epm_feed_place( 'ffff000000000001', 'Example Twin School', 'Madrid', 40.4168, -3.7038 ),
			epm_feed_place( 'ffff000000000002', 'Example Twin School', 'Porto', 41.1579, -8.6291 ),
			epm_feed_place( 'ffff000000000003', 'Example Twin School', 'Krakow', 50.0647, 19.945 ),
		),
	)
);

$twins = EPM_Airtable::run_sync( 'wpcredits' );

t_eq(
	is_array( $twins ) ? array( $twins['created'], $twins['updated'], $twins['hidden'], count( $GLOBALS['epm_rows'] ) ) : null,
	array( 1, 2, 0, 3 ),
	'schools that share a name each take over one row, and a third of that name is added'
);
t_eq( array( $twin_one->airtable_id, $twin_two->airtable_id ), array( 'feed:ffff000000000001', 'feed:ffff000000000002' ), 'each of the two rows gets a key of its own' );

epm_feed_answers(
	array(
		'places' => array(
			epm_feed_place( 'gggg000000000001', 'Example Twin School', 'Madrid', 40.4168, -3.7038 ),
			epm_feed_place( 'gggg000000000002', 'Example Twin School', 'Porto', 41.1579, -8.6291 ),
			epm_feed_place( 'gggg000000000003', 'Example Twin School', 'Krakow', 50.0647, 19.945 ),
		),
	)
);

$rekeyed = EPM_Airtable::run_sync( 'wpcredits' );

t_eq(
	is_array( $rekeyed ) ? array( $rekeyed['created'], $rekeyed['updated'], $rekeyed['hidden'], count( $GLOBALS['epm_rows'] ) ) : null,
	array( 0, 3, 0, 3 ),
	'when every key in the feed changes, each school keeps its row: none is hidden and none is added'
);
t_eq(
	array( method_exists( 'EPM_Airtable', 'is_feed_id' ) && EPM_Airtable::is_feed_id( $twin_one->airtable_id ), method_exists( 'EPM_Airtable', 'is_feed_id' ) && EPM_Airtable::is_feed_id( 'recEXAMPLE0000001' ), method_exists( 'EPM_Airtable', 'is_feed_id' ) && EPM_Airtable::is_feed_id( '' ) ),
	array( true, false, false ),
	'an institution of the feed is told from one of Airtable, and from one added by hand, by its ID'
);

/*
 * A school the sync cannot place keeps the marker it has.
 */
epm_feed_reset();

$unplaced = epm_feed_row( array( 'name' => 'Example Far School' ) );

epm_feed_answers(
	array(
		'places' => array(
			epm_feed_place( 'bbbb000000000001', 'Example Far School', 'Unreachable' ),
			epm_feed_place( 'bbbb000000000002', 'Example Cityless School', '' ),
			epm_feed_place( 'bbbb000000000003', 'Example Near School', 'Madrid', 40.4168, -3.7038 ),
		),
	)
);

$partial = EPM_Airtable::run_sync( 'wpcredits' );

t_eq(
	is_array( $partial ) ? array( $partial['created'], $partial['updated'], $partial['hidden'], count( $partial['skipped'] ) ) : null,
	array( 1, 0, 0, 2 ),
	'a school with no coordinates from the feed or the geocoder, or with no city to look up, is listed as skipped'
);
t_eq( array( $unplaced->hidden, $unplaced->airtable_id, $unplaced->latitude ), array( 0, 'recEXAMPLE0000001', 10.0 ), 'and the marker it already has stays as it was, for the next sync to take over' );
t_eq( $GLOBALS['epm_geocoded'], array( 'Unreachable' ), 'a school with no city is not sent to the geocoder' );

/*
 * A feed that cannot be read, or is not a list of places, changes nothing and
 * hides nothing.
 */
$bad_feeds = array(
	'a failed fetch'             => new WP_Error( 'http_request_failed', 'Connection timed out' ),
	'an answer that is not 200'  => array(
		'response' => array( 'code' => 503 ),
		'body'     => json_encode( array( 'places' => array( epm_feed_place( 'cccc000000000001', 'Example Other School', 'Madrid', 1.5, 2.5 ) ) ) ),
	),
	'a body that is not JSON'    => array(
		'response' => array( 'code' => 200 ),
		'body'     => '<html>Maintenance</html>',
	),
	'a body with no places'      => array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'code' => 'wpcpm_feed_busy' ) ),
	),
	'places that are not a list' => array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'places' => array( 'first' => epm_feed_place( 'cccc000000000001', 'Example Other School', 'Madrid', 1.5, 2.5 ) ) ) ),
	),
	'a place with no key'        => array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'places' => array( epm_feed_place( 'cccc000000000001', 'Example Other School', 'Madrid', 1.5, 2.5 ), array( 'name' => 'Example Keyless School' ) ) ) ),
	),
	'a place with no name'       => array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'places' => array( epm_feed_place( 'cccc000000000001', '', 'Madrid', 1.5, 2.5 ) ) ) ),
	),
	'a key that is no key'       => array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'places' => array( epm_feed_place( 'not a key!', 'Example Other School', 'Madrid', 1.5, 2.5 ) ) ) ),
	),
	'an empty list'              => array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'places' => array() ) ),
	),
);

foreach ( $bad_feeds as $what => $response ) {
	epm_feed_reset();
	epm_feed_row( array( 'name' => 'Example University' ) );
	epm_feed_row(
		array(
			'name'        => 'Example College',
			'airtable_id' => 'feed:aaaa000000000002',
		)
	);

	$table_was                    = epm_feed_table();
	$GLOBALS['epm_feed_response'] = $response;
	$failed                       = EPM_Airtable::run_sync( 'wpcredits' );

	t_ok( is_wp_error( $failed ) && false !== strpos( $failed->get_error_message(), 'Nothing was changed' ) && false === strpos( $failed->get_error_message(), 'Airtable' ), $what . ': the sync says in plain words that nothing was changed' );
	t_eq( array( count( $GLOBALS['epm_http'] ), epm_feed_table(), $GLOBALS['epm_kept'] ), array( 1, $table_was, null ), $what . ': nothing is changed and nothing is hidden' );
}

/*
 * Only an https address is read.
 */
foreach ( array( 'http://directory.example.org/wp-json/wpcpm/v1/partner-places', 'directory.example.org/feed', 'ftp://directory.example.org/feed' ) as $address ) {
	epm_feed_reset( array( 'wpcredits' => array( 'feed_url' => $address ) ) );
	epm_feed_row( array( 'name' => 'Example University' ) );
	epm_feed_answers( array( 'places' => array( epm_feed_place( 'dddd000000000001', 'Example Other School', 'Madrid', 1.5, 2.5 ) ) ) );

	$table_was = epm_feed_table();
	$refused   = EPM_Airtable::run_sync( 'wpcredits' );

	t_ok( is_wp_error( $refused ) && false !== strpos( $refused->get_error_message(), 'https://' ), $address . ': an address that is not https is refused, and the sync says why' );
	t_eq( array( $GLOBALS['epm_http'], epm_feed_table(), $GLOBALS['epm_kept'] ), array( array(), $table_was, null ), $address . ': no request is made, nothing is changed and nothing is hidden' );
}

/*
 * Student Club still syncs from Airtable, as it did.
 */
epm_feed_reset(
	array(
		'student_club' => array(
			'token'   => 't',
			'base_id' => 'b',
		),
	)
);

$club_row               = epm_feed_row(
	array(
		'name'        => 'Example Club College',
		'programs'    => 'student_club',
		'airtable_id' => 'recEXAMPLECLUB001',
	)
);
$club_gone              = epm_feed_row(
	array(
		'name'        => 'Example Club Gone',
		'programs'    => 'student_club',
		'airtable_id' => 'recEXAMPLECLUB002',
	)
);
$GLOBALS['epm_records'] = array(
	array(
		'id'     => 'recEXAMPLECLUB001',
		'fields' => array(
			'Name' => 'Example Club College',
			'City' => 'Madrid',
		),
	),
);

epm_feed_answers( array( 'places' => array( epm_feed_place( 'eeee000000000001', 'Example Club College', 'Madrid', 1.5, 2.5 ) ) ) );

$club_sync = EPM_Airtable::run_sync( 'student_club' );

t_eq( EPM_Airtable::get_settings( 'student_club' )['source'] ?? null, 'airtable', 'Student Club\'s source is Airtable' );
t_eq(
	is_array( $club_sync ) ? array( $club_sync['created'], $club_sync['updated'], $club_sync['hidden'] ) : null,
	array( 0, 1, 1 ),
	'Student Club still syncs from Airtable: its record is updated and the one that no longer matches is hidden'
);
t_eq(
	array( $GLOBALS['epm_airtable_reads'], $GLOBALS['epm_http'], $club_row->airtable_id, $club_gone->hidden ),
	array( array( 'Countries', 'Institutions' ), array(), 'recEXAMPLECLUB001', 1 ),
	'it reads its two Airtable tables and no feed, and its institution keeps its Airtable record'
);

/*
 * A save the database refuses, and a name longer than the column. The table is
 * latin1 on the site it runs on, so its 191 is a count of bytes, and a save
 * answers an error the sync must not count as a marker.
 */
epm_feed_reset();

$long_name                   = 'Example ' . str_repeat( "\u{2019}", 80 );
$GLOBALS['epm_save_refused'] = array( 'Example Refused College' );
$refused_row                 = epm_feed_row(
	array(
		'name'        => 'Example Refused Twice',
		'airtable_id' => 'feed:ffff000000000003',
		'source'      => 'airtable',
	)
);
$GLOBALS['epm_save_refused'][] = 'Example Refused Twice';

epm_feed_answers(
	array(
		'places' => array(
			epm_feed_place( 'ffff000000000001', 'Example Refused College', 'Madrid', 1.5, 2.5 ),
			epm_feed_place( 'ffff000000000002', $long_name, 'Madrid', 1.5, 2.5 ),
			epm_feed_place( 'ffff000000000003', 'Example Refused Twice', 'Madrid', 1.5, 2.5 ),
		),
	)
);

$refused_sync = EPM_Airtable::run_sync( 'wpcredits' );
$long_row     = EPM_DB::get_by_airtable_id( 'feed:ffff000000000002' );

t_eq(
	is_array( $refused_sync ) ? array( $refused_sync['created'], $refused_sync['updated'], $refused_sync['hidden'], count( $refused_sync['skipped'] ) ) : null,
	array( 1, 0, 0, 2 ),
	'a save the database refuses is not counted as a marker: it is listed as skipped, for a new school and for one already there'
);
t_ok(
	is_array( $refused_sync ) && 2 === count( preg_grep( '/could not be saved to the database/', $refused_sync['skipped'] ) ),
	'each refused save says that it could not be saved to the database'
);
t_eq( array( null === EPM_DB::get_by_airtable_id( 'feed:ffff000000000001' ), (int) $refused_row->hidden ), array( true, 0 ), 'the refused new school has no row, and the one already there stays on the map' );
t_ok( $long_row && strlen( $long_row->name ) <= 191 && 0 === strpos( $long_row->name, 'Example ' ) && 1 === preg_match( '//u', $long_row->name ), 'a name longer than the column is cut to 191 bytes, on a whole character' );

$GLOBALS['epm_save_refused'] = array();

