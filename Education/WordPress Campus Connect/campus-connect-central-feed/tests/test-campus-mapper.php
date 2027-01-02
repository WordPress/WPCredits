<?php
/**
 * Bare-PHP checks over WCAC_Mapper::campus_event(), the one mapper whose
 * payload must never clobber a hand-curated Airtable cell.
 *
 * No PHPUnit and no WordPress: the five WP functions the mapper touches are
 * stubbed below, which keeps this runnable as `php tests/test-campus-mapper.php`
 * from a clean checkout.
 *
 * @package Campus_Connect_Central_Feed
 */
define( 'ABSPATH', '/tmp/fake/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'YEAR_IN_SECONDS', 31536000 );

function wp_strip_all_tags( $s, $break = false ) { return strip_tags( (string) $s ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $s ) ) ); }
function wp_check_invalid_utf8( $s, $strip = false ) { return (string) $s; }
function esc_url_raw( $u ) { return (string) $u; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function wp_http_validate_url( $u ) { return filter_var( $u, FILTER_VALIDATE_URL ) ? $u : false; }

/* Options and transients, in memory. Without them nothing in WCAC_Sync can be
   exercised at all: its state, its logger and its run lock all go through the
   options table, which is why this suite could only ever grep its source. */
$GLOBALS['wcac_options']    = array();
$GLOBALS['wcac_transients'] = array();

/**
 * Merge defaults, as WordPress does. WCAC_Sync::state() leans on it.
 *
 * @param array $args     Supplied values.
 * @param array $defaults Defaults.
 * @return array
 */
/**
 * Thin wrappers over t(), so an assertion can be written without threading the
 * two counters through every call. They are top-level, so `global` reaches the
 * same variables t() takes by reference.
 *
 * @param bool   $cond  What must hold.
 * @param string $label What it says when it does not.
 * @return void
 */
function t_ok( $cond, $label ) {
	global $pass, $fail;

	t( (bool) $cond, $label, $pass, $fail );
}

/**
 * @param mixed  $actual   Value under test.
 * @param mixed  $expected What it should be.
 * @param string $label    What it says when it is not.
 * @return void
 */
function t_eq( $actual, $expected, $label ) {
	global $pass, $fail;

	t( $actual === $expected, $label . ' (got ' . var_export( $actual, true ) . ')', $pass, $fail );
}

function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( (array) $defaults, (array) $args );
}

function get_option( $k, $default = false ) {
	return array_key_exists( $k, $GLOBALS['wcac_options'] ) ? $GLOBALS['wcac_options'][ $k ] : $default;
}
function update_option( $k, $v, $autoload = null ) {
	$GLOBALS['wcac_options'][ $k ] = $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['wcac_options'][ $k ] );
	return true;
}
function get_transient( $k ) {
	return array_key_exists( $k, $GLOBALS['wcac_transients'] ) ? $GLOBALS['wcac_transients'][ $k ] : false;
}
function set_transient( $k, $v, $ttl = 0 ) {
	$GLOBALS['wcac_transients'][ $k ] = $v;
	return true;
}
function delete_transient( $k ) {
	unset( $GLOBALS['wcac_transients'][ $k ] );
	return true;
}

/**
 * Minimal stand-in for WordPress's error object.
 */
class WP_Error { // phpcs:ignore
	/** @var string */ private $code;
	/** @var string */ private $message;
	/** @var mixed */  private $data;

	/**
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param mixed  $data    Data.
	 */
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code() {
		return $this->code;
	}

	/** @return string */
	public function get_error_message() {
		return $this->message;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * @param mixed $thing Value.
	 * @return bool
	 */
	function is_wp_error( $thing ) { // phpcs:ignore
		return $thing instanceof WP_Error;
	}
}

require __DIR__ . '/../includes/class-wcac-mapper.php';

// The 11 writable Status labels, as they exist on the Airtable singleSelect.
$allowed = array(
    'Closed', 'Scheduled', 'In Pre-Planning', 'Needs Vetting',
    'Needs Orientation/Interview', 'Interview/Orientation Scheduled',
    'Approved for Pre-Planning Pending Agreement', 'Needs to Fill Out Listing',
    'On Hold', 'Cancelled', 'Declined',
);

// A representative report row, shaped like Central's Campus Connect Details output.
$row = array(
    'ID'                              => '15821491',
    'Name'                            => 'WordCamp Campus Connect Example',
    'Status'                          => 'Closed',
    'Start Date (YYYY-mm-dd)'         => '2026-05-14',
    'End Date (YYYY-mm-dd)'           => '2026-05-14',
    'Venue Name'                      => 'Institute of Engineering &amp; Management',
    '_venue_city'                     => 'Kolkata',
    '_venue_country_name'             => 'India',
    'Number of Anticipated Attendees' => '80-100',
    'Actual Attendees'                => '93',
    'Created'                         => '2026-01-02',
    'URL'                             => 'https://example.wordcamp.org/2026/',
);

$before = time();
$out    = WCAC_Mapper::campus_event( $row, $allowed );
$after  = time();

$f = $out['fields'];

$pass = 0; $fail = 0;
function t( $cond, $label, &$pass, &$fail ) {
    if ( $cond ) { ++$pass; printf( "  ok   %s\n", $label ); }
    else         { ++$fail; printf( "  FAIL %s\n", $label ); }
}

echo "campus_event() field keys:\n  " . implode( ', ', array_keys( $f ) ) . "\n\n";

t( array_key_exists( 'Synced At', $f ), 'Synced At is present in the payload', $pass, $fail );
t( is_string( $f['Synced At'] ), 'Synced At is a string', $pass, $fail );
t( (bool) preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $f['Synced At'] ), 'Synced At is ISO-8601 UTC with a Z suffix', $pass, $fail );

$ts = strtotime( $f['Synced At'] );
t( $ts >= $before && $ts <= $after + 1, 'Synced At is the current time, not a stored value', $pass, $fail );

// The guarantee that matters: the stamp must not disturb anything else.
$expected = array( 'WordCamp ID', 'Synced At', 'Name', 'Status', 'Start Date', 'End Date',
                   'Institution Name', 'City', 'Country', 'Anticipated Attendees',
                   'Actual Attendees', 'Created', 'URL' );
t( array_keys( $f ) === $expected, 'the other 12 keys are unchanged and in order', $pass, $fail );
t( 15821491 === $f['WordCamp ID'], 'WordCamp ID still the merge value', $pass, $fail );
t( '80-100' === $f['Anticipated Attendees'], 'Anticipated Attendees still free text', $pass, $fail );
t( 93 === $f['Actual Attendees'], 'Actual Attendees still an int', $pass, $fail );

// A row with no usable ID must stay empty: no stamp on a row we will not write.
$dropped = WCAC_Mapper::campus_event( array( 'ID' => 'n/a', 'Status' => 'Closed' ), $allowed );
t( array() === $dropped['fields'], 'a dropped row carries no Synced At (and no fields at all)', $pass, $fail );
t( 0 === $dropped['id'], 'a dropped row reports id 0', $pass, $fail );


// ---------------------------------------------------------------- status alias
echo "\nstatus spelling bridge:\n";

$r = WCAC_Mapper::campus_status( 'Canceled', $allowed );
t( 'Cancelled' === $r['label'], "the report's 'Canceled' resolves to Airtable's 'Cancelled'", $pass, $fail );
t( '' === $r['why'], 'and reports no problem', $pass, $fail );

// The bridge renames; it must not be a way past default-deny.
$without = array_values( array_diff( $allowed, array( 'Cancelled' ) ) );
$r = WCAC_Mapper::campus_status( 'Canceled', $without );
t( null === $r['label'], 'an alias whose target is not an Airtable choice still resolves to null', $pass, $fail );
t( 'absent' === $r['why'], 'and is reported as absent, not silently dropped', $pass, $fail );

$r = WCAC_Mapper::campus_status( 'Cancelled', $allowed );
t( 'Cancelled' === $r['label'], 'the original spelling still resolves', $pass, $fail );

$r = WCAC_Mapper::campus_status( 'Compleately Made Up', $allowed );
t( null === $r['label'] && 'unmapped' === $r['why'], 'an unknown label is still unmapped', $pass, $fail );

$r = WCAC_Mapper::campus_status( 'wcpt-cancelled', $allowed );
t( 'Cancelled' === $r['label'], 'the slug form is unaffected by the alias', $pass, $fail );

// ----------------------------------------------------------------- file source
echo "\nexported report file:\n";

require __DIR__ . '/../includes/class-wcac-source.php';

$tmp = sys_get_temp_dir() . '/wcac-test-' . getmypid() . '.tsv';

$write = function ( $text ) use ( $tmp ) {
    file_put_contents( $tmp, $text );
    return $tmp;
};

$head = "Start Date (YYYY-mm-dd)\tStatus\tName\tInstitution Name\tCity\tCountry\tActual Attendees\tURL\tID";
$body = "2026-05-14\tClosed\tWordCamp Example\tExample Institute\tKolkata\tIndia\t93\thttps://e.wordcamp.org/\t15821491";

$rows = WCAC_Source::campus_connect_from_file( $write( $head . "\n" . $body . "\n" ) );
t( is_array( $rows ) && 1 === count( $rows ), 'a well-formed export parses to one row', $pass, $fail );

if ( is_array( $rows ) && $rows ) {
    $r = $rows[0];
    // The three renamed columns are the whole point: the export calls them
    // one thing and the mapper reads another.
    t( isset( $r['Venue Name'] ) && 'Example Institute' === $r['Venue Name'], "'Institution Name' is read back as 'Venue Name'", $pass, $fail );
    t( isset( $r['_venue_city'] ) && 'Kolkata' === $r['_venue_city'], "'City' is read back as '_venue_city'", $pass, $fail );
    t( isset( $r['_venue_country_name'] ) && 'India' === $r['_venue_country_name'], "'Country' is read back as '_venue_country_name'", $pass, $fail );
    t( isset( $r['ID'] ) && '15821491' === $r['ID'], 'ID survives as the merge value', $pass, $fail );

    // And the parsed row must survive the mapper unchanged.
    $out = WCAC_Mapper::campus_event( $r, $allowed );
    t( 15821491 === $out['id'], 'a file-sourced row maps to the right merge id', $pass, $fail );
    t( isset( $out['fields']['Institution Name'] ) && 'Example Institute' === $out['fields']['Institution Name'], 'and writes the institution through', $pass, $fail );
    t( isset( $out['fields']['Synced At'] ), 'and is stamped like any other row', $pass, $fail );
}

// A comma-separated export with quoted cells containing commas.
$csv = "Status,Name,City,ID\nClosed,\"Example, with comma\",Kolkata,99\n";
$rows = WCAC_Source::campus_connect_from_file( $write( $csv ) );
t( is_array( $rows ) && 'Example, with comma' === $rows[0]['Name'], 'a quoted comma inside a CSV cell is not a column break', $pass, $fail );

// Refusals: each would otherwise corrupt the destination quietly.
$e = WCAC_Source::campus_connect_from_file( $write( "Status\tName\nClosed\tNo id column here\n" ) );
t( is_wp_error( $e ) && 'wcac_file_no_id' === $e->get_error_code(), 'an export with no ID column is refused', $pass, $fail );

$e = WCAC_Source::campus_connect_from_file( $write( $head . "\n" . "too\tfew\tcells\n" ) );
t( is_wp_error( $e ) && 'wcac_file_ragged' === $e->get_error_code(), 'a ragged row is refused rather than padded', $pass, $fail );

$e = WCAC_Source::campus_connect_from_file( $write( $head . "\n" ) );
t( is_wp_error( $e ) && 'wcac_file_empty' === $e->get_error_code(), 'a header with no rows is refused', $pass, $fail );

$e = WCAC_Source::campus_connect_from_file( '/no/such/file.tsv' );
t( is_wp_error( $e ) && 'wcac_file_unreadable' === $e->get_error_code(), 'an unreadable path is refused', $pass, $fail );

// A BOM must not ride along on the first header name.
$rows = WCAC_Source::campus_connect_from_file( $write( "\xEF\xBB\xBF" . "Status\tID\nClosed\t7\n" ) );
t( is_array( $rows ) && isset( $rows[0]['Status'] ), 'a UTF-8 BOM does not break the first column name', $pass, $fail );

// The override is process-local and starts empty, so cron can never inherit it.
t( '' === WCAC_Source::report_file(), 'no file override is set by default', $pass, $fail );
WCAC_Source::set_report_file( $tmp );
t( $tmp === WCAC_Source::report_file(), 'an override can be set', $pass, $fail );
WCAC_Source::set_report_file( '' );
t( '' === WCAC_Source::report_file(), 'and cleared', $pass, $fail );

@unlink( $tmp );


// --------------------------------------------------------- HTML entity decoding
//
// Invented institution names only. This file is mirrored to a public
// repository, and most Campus Connect rows are applications Central does not
// list, so a real name borrowed from the report publishes somebody's pending
// or declined application. bin/check-mirror-safe.php in wpcc-tracker refuses
// the push when one appears; it caught a real name here on 9 Oct 2026.
echo "\nentity decoding:\n";

// The report encodes what it returns. Stored raw, these sat in Airtable looking
// like markup to anyone reading the table.
t( "St. Nobody's College" === WCAC_Mapper::campus_text( 'St. Nobody&#039;s College' ), "&#039; becomes an apostrophe", $pass, $fail );
t( 'Wonderland Library & Institute' === WCAC_Mapper::campus_text( 'Wonderland Library &amp; Institute' ), '&amp; becomes an ampersand', $pass, $fail );
t( 'A "quoted" name' === WCAC_Mapper::campus_text( 'A &quot;quoted&quot; name' ), '&quot; becomes a quote mark', $pass, $fail );

// Idempotent, which is the point: an encoded value never matched the decoded
// cell beside it, so every run reported the same cell as changed.
$once = WCAC_Mapper::campus_text( 'St. Nobody&#039;s College' );
t( $once === WCAC_Mapper::campus_text( $once ), 'decoding an already-decoded value changes nothing', $pass, $fail );

// Decode must precede the limit, or a truncation lands mid-entity.
t(
    'AAAA&' === WCAC_Mapper::campus_text( 'AAAA&amp;BBBB', 5 ),
    'a length limit cannot cut an entity in half',
    $pass,
    $fail
);

// And precede the control-character strip, so an entity decoding to one is caught.
t( false === strpos( WCAC_Mapper::campus_text( 'before&#09;after' ), "\t" ), 'an entity decoding to a control character is still stripped', $pass, $fail );

// A cell holding only an encoded space is empty, and the omit rule should keep
// whatever is already in Airtable.
t( '' === WCAC_Mapper::campus_text( '&nbsp;' ), 'a non-breaking space alone decodes to nothing', $pass, $fail );

// URLs carry entities in query strings, where they break the link.
t(
    'https://events.wordpress.org/x/?a=1&b=2' === WCAC_Mapper::campus_url( 'https://events.wordpress.org/x/?a=1&amp;b=2' ),
    'an &amp; in a query string is decoded, not stored',
    $pass,
    $fail
);
t( '' === WCAC_Mapper::campus_url( 'not a url &amp; not one after decoding' ), 'decoding does not turn rubbish into a URL', $pass, $fail );

// End to end, through the mapper the sync actually calls.
$row = array( 'ID' => '99', 'Status' => 'Closed', 'Venue Name' => 'St. Nobody&#039;s College, Atlantis' );
$out = WCAC_Mapper::campus_event( $row, $allowed );
t(
    isset( $out['fields']['Institution Name'] ) && "St. Nobody's College, Atlantis" === $out['fields']['Institution Name'],
    'campus_event writes the decoded institution name',
    $pass,
    $fail
);


/*
 * campus_coords(): the public-route half of the Campus Connect snapshot.
 *
 * central.wordcamp.org/wp-json/wp/v2/wordcamps is unauthenticated and returns
 * every public WordCamp, Campus Connect events among them, each carrying
 * _venue_coordinates. The Airtable base reached the same subset through a
 * formula field, IF(FIND("campus connect", LOWER({Name})), ...), so the name
 * match here is a deliberate copy of that rule and not a new invention.
 */
$posts = array(
    array(
        'id'                 => 11067837,
        'title'              => 'WordPress Campus Connect Jinja',
        'URL'                => 'https://events.wordpress.org/campusconnect/2025/jinja/',
        'link'               => 'https://central.wordcamp.org/wordcamps/jinja/',
        '_venue_coordinates' => array( 'latitude' => 0.4478, 'longitude' => 33.2026 ),
        'Organizer Name'     => 'Nobody At All',
    ),
);
$coords = WCAC_Mapper::campus_coords( $posts );

/* PHP canonicalises an integer-like string key to int, so the assertion that
   matters is not the key's type but that a lookup by the ID exactly as the
   Campus Connect report spells it -- a string -- resolves. That is the join
   the tracker performs. */
t( 1 === count( $coords ) && isset( $coords['11067837'] ), 'a Campus Connect post is found by its WordCamp ID as the report spells it', $pass, $fail );
t( 0.4478 === $coords['11067837']['lat'], 'latitude is carried as a float', $pass, $fail );
t( 33.2026 === $coords['11067837']['lng'], 'longitude is carried as a float', $pass, $fail );
t( 'https://events.wordpress.org/campusconnect/2025/jinja/' === $coords['11067837']['site'], 'site comes from the URL field', $pass, $fail );
t( array( 'lat', 'lng', 'site' ) === array_keys( $coords['11067837'] ), 'nothing but lat, lng and site is carried', $pass, $fail );
t( false === strpos( wp_json_encode( $coords ), 'Nobody' ), 'organiser data never reaches the coordinate map', $pass, $fail );

// Default-deny on the name: the WordCamps route is 94% regular WordCamps.
$mixed = WCAC_Mapper::campus_coords(
    array(
        array( 'id' => 1, 'title' => 'WordCamp Europe 2026', '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ) ),
        array( 'id' => 2, 'title' => 'WordPress Campus Connect Puttur', '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ) ),
    )
);
t( 1 === count( $mixed ) && isset( $mixed['2'] ), 'a regular WordCamp is excluded; only Campus Connect is kept', $pass, $fail );

t(
    isset(
        WCAC_Mapper::campus_coords(
            array( array( 'id' => 3, 'title' => 'wordpress CAMPUS connect Somewhere', '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ) ) )
        )['3']
    ),
    'the name match ignores case, as LOWER() did in the formula',
    $pass,
    $fail
);

t(
    isset(
        WCAC_Mapper::campus_coords(
            array( array( 'id' => 4, 'title' => array( 'rendered' => 'Campus Connect St. Nobody&#039;s' ), '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ) ) )
        )['4']
    ),
    'a rendered title object with an entity still matches',
    $pass,
    $fail
);

// Coordinates are the whole point of this fetch, so a post without usable
// ones is dropped rather than carried as a marker at (0,0) off Ghana.
t( array() === WCAC_Mapper::campus_coords( array( array( 'id' => 5, 'title' => 'Campus Connect Nowhere' ) ) ), 'a post with no coordinates at all is dropped', $pass, $fail );
t(
    array() === WCAC_Mapper::campus_coords(
        array( array( 'id' => 6, 'title' => 'Campus Connect Nowhere', '_venue_coordinates' => array( 'latitude' => '', 'longitude' => '' ) ) )
    ),
    'blank coordinates are dropped',
    $pass,
    $fail
);
t(
    array() === WCAC_Mapper::campus_coords(
        array( array( 'id' => 7, 'title' => 'Campus Connect Nowhere', '_venue_coordinates' => array( 'latitude' => 'n/a', 'longitude' => 'n/a' ) ) )
    ),
    'non-numeric coordinates are dropped, never cast to 0.0',
    $pass,
    $fail
);

// 0 is a real latitude. Kampala sits at 0.3, Quito at -0.2, and a falsy check
// would quietly drop the equator.
$equator = WCAC_Mapper::campus_coords(
    array( array( 'id' => 8, 'title' => 'Campus Connect Equator', '_venue_coordinates' => array( 'latitude' => 0, 'longitude' => 32.58 ) ) )
);
t( isset( $equator['8'] ) && 0.0 === $equator['8']['lat'], 'a latitude of exactly 0 is kept, not treated as missing', $pass, $fail );

$fallback = WCAC_Mapper::campus_coords(
    array(
        array(
            'id'                 => 9,
            'title'              => 'Campus Connect No Site Yet',
            'URL'                => '',
            'link'               => 'https://central.wordcamp.org/wordcamps/nosite/',
            '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ),
        ),
    )
);
t( 'https://central.wordcamp.org/wordcamps/nosite/' === $fallback['9']['site'], 'site falls back to the Central link when the event has no site of its own', $pass, $fail );

t( array() === WCAC_Mapper::campus_coords( array() ), 'no posts yields no coordinates', $pass, $fail );
t( array() === WCAC_Mapper::campus_coords( array( 'not an array' ) ), 'a malformed entry is skipped, not fatal', $pass, $fail );
t(
    array() === WCAC_Mapper::campus_coords(
        array( array( 'id' => 0, 'title' => 'Campus Connect No ID', '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ) ) )
    ),
    'a post with no usable ID is dropped',
    $pass,
    $fail
);


// ------------------------------------------------- public coordinates fetch
echo "\npublic WordCamps route:\n";

if ( ! defined( 'WCAC_VERSION' ) ) {
    define( 'WCAC_VERSION', 'test' );
}
if ( ! function_exists( 'untrailingslashit' ) ) {
    function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); } // phpcs:ignore
}
if ( ! function_exists( 'home_url' ) ) {
    function home_url( $path = '' ) { return 'https://example.test' . $path; } // phpcs:ignore
}
if ( ! function_exists( 'add_query_arg' ) ) {
    function add_query_arg( $args, $url ) { // phpcs:ignore
        return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
    }
}
if ( ! class_exists( 'WCAC_Settings' ) ) {
    class WCAC_Settings { // phpcs:ignore
        public static function source_root() { return 'https://central.wordcamp.org'; }
    }
}

$GLOBALS['wcac_http'] = array( 'queue' => array(), 'calls' => array() );

if ( ! function_exists( 'wp_remote_get' ) ) {
    function wp_remote_get( $url, $args = array() ) { // phpcs:ignore
        $GLOBALS['wcac_http']['calls'][] = array( 'url' => $url, 'args' => $args );
        if ( empty( $GLOBALS['wcac_http']['queue'] ) ) {
            return new WP_Error( 'wcac_test_no_stub', 'no queued response for ' . $url );
        }
        return array_shift( $GLOBALS['wcac_http']['queue'] );
    }
    function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) && isset( $r['code'] ) ? (int) $r['code'] : 0; } // phpcs:ignore
    function wp_remote_retrieve_body( $r ) { return is_array( $r ) && isset( $r['body'] ) ? (string) $r['body'] : ''; } // phpcs:ignore
    function wp_remote_retrieve_header( $r, $h ) { // phpcs:ignore
        $h = strtolower( $h );
        return is_array( $r ) && isset( $r['headers'][ $h ] ) ? $r['headers'][ $h ] : '';
    }
}

/**
 * Queue one stub HTTP response.
 *
 * @param array $posts Post payloads for the body.
 * @param int   $pages Value for the X-WP-TotalPages header.
 * @param int   $code  HTTP status.
 */
function wcac_queue_page( array $posts, $pages = 1, $code = 200 ) {
    $GLOBALS['wcac_http']['queue'][] = array(
        'code'    => $code,
        'body'    => wp_json_encode( $posts ),
        'headers' => array( 'x-wp-totalpages' => (string) $pages ),
    );
}

/** Reset the stub transport between cases. */
function wcac_reset_http() {
    $GLOBALS['wcac_http'] = array( 'queue' => array(), 'calls' => array() );
}

/**
 * One Campus Connect post payload.
 *
 * @param int    $id   WordCamp ID.
 * @param string $name Event title.
 * @return array
 */
function wcac_cc_post( $id, $name = 'WordPress Campus Connect Somewhere' ) {
    return array(
        'id'                 => $id,
        'title'              => array( 'rendered' => $name ),
        'URL'                => 'https://events.wordpress.org/campusconnect/' . $id . '/',
        'link'               => 'https://central.wordcamp.org/wordcamps/' . $id . '/',
        '_venue_coordinates' => array( 'latitude' => 12.5, 'longitude' => 77.5 ),
        'Organizer Name'     => 'Nobody At All',
    );
}

$source = new WCAC_Source();

wcac_reset_http();
wcac_queue_page( array( wcac_cc_post( 101 ), wcac_cc_post( 102 ) ), 1 );
$got = $source->campus_coords();
t( is_array( $got ) && 2 === count( $got ), 'a single page of results is mapped', $pass, $fail );
t( isset( $got['101'], $got['102'] ), 'and keyed by WordCamp ID', $pass, $fail );
t( 1 === count( $GLOBALS['wcac_http']['calls'] ), 'one page means one request', $pass, $fail );

/* The whole reason the map can leave Airtable: this route is public, so the
   request must not depend on a credential. If an Authorization header ever
   appears here, a 401 on the report would start taking the map down with it. */
$sent = $GLOBALS['wcac_http']['calls'][0]['args'];
$hdrs = isset( $sent['headers'] ) && is_array( $sent['headers'] ) ? array_change_key_case( $sent['headers'], CASE_LOWER ) : array();
t( ! isset( $hdrs['authorization'] ), 'the coordinate request sends no Authorization header', $pass, $fail );
t( false !== strpos( $GLOBALS['wcac_http']['calls'][0]['url'], '/wp-json/wp/v2/wordcamps' ), 'it asks the public wordcamps route', $pass, $fail );

/* Today the search returns 99 of a 100-row page, one short of spilling over.
   Following X-WP-TotalPages is therefore not a hypothetical: the next handful
   of events will make this two pages. */
wcac_reset_http();
wcac_queue_page( array( wcac_cc_post( 201 ) ), 2 );
wcac_queue_page( array( wcac_cc_post( 202 ) ), 2 );
$got = $source->campus_coords();
t( is_array( $got ) && 2 === count( $got ), 'a second page is followed and merged', $pass, $fail );
t( 2 === count( $GLOBALS['wcac_http']['calls'] ), 'exactly two requests were made', $pass, $fail );
t( isset( $got['202'] ), 'the second page contributes its events', $pass, $fail );

wcac_reset_http();
wcac_queue_page( array( wcac_cc_post( 301 ), array( 'id' => 302, 'title' => array( 'rendered' => 'WordCamp Europe 2027' ), '_venue_coordinates' => array( 'latitude' => 1.0, 'longitude' => 2.0 ) ) ), 1 );
$got = $source->campus_coords();
t( is_array( $got ) && 1 === count( $got ) && isset( $got['301'] ), 'a regular WordCamp in the search results is filtered out', $pass, $fail );

wcac_reset_http();
$e = $source->campus_coords();
t( is_wp_error( $e ), 'a transport error is returned, not swallowed into an empty map', $pass, $fail );

wcac_reset_http();
$GLOBALS['wcac_http']['queue'][] = array( 'code' => 200, 'body' => wp_json_encode( array( 'code' => 'rest_no_route' ) ), 'headers' => array() );
$e = $source->campus_coords();
t( is_wp_error( $e ) && 'wcac_coords_shape' === $e->get_error_code(), 'a body that is not a list of posts is refused', $pass, $fail );

wcac_reset_http();
$GLOBALS['wcac_http']['queue'][] = array( 'code' => 500, 'body' => '', 'headers' => array() );
$e = $source->campus_coords();
t( is_wp_error( $e ), 'an HTTP failure is returned', $pass, $fail );

/* A route that reports an absurd page count must not be followed forever. */
wcac_reset_http();
for ( $i = 0; $i < 40; $i++ ) {
    wcac_queue_page( array( wcac_cc_post( 400 + $i ) ), 999 );
}
$got = $source->campus_coords();
t( is_array( $got ) && count( $GLOBALS['wcac_http']['calls'] ) <= 20, 'runaway pagination is capped', $pass, $fail );


// ------------------------------------------------------------------ snapshot
echo "\nin-process snapshot:\n";

/*
 * The snapshot is what the tracker reads instead of Airtable. Its rows must
 * arrive in the shape WPCCT_Normalize already consumes -- the Campus Connect
 * report's own column names -- because that is the shape its fixtures are in
 * and the shape the Airtable path hand-translated to. Building it from
 * campus_event()'s mapped fields rather than from the raw report is
 * deliberate: that is where status slugs become labels, entities are decoded
 * and Anticipated Attendees is kept as free text.
 */
$report_row = array(
    'ID'                              => '15821491',
    'Status'                          => 'wcpt-closed',
    'Name'                            => 'WordPress Campus Connect Example',
    'Venue Name'                      => 'Example Institute &amp; College',
    '_venue_city'                     => 'Kolkata',
    '_venue_country_name'             => 'India',
    'Start Date (YYYY-mm-dd)'         => '1747180800',
    'Number of Anticipated Attendees' => '80-100',
    'Actual Attendees'                => '93',
    'URL'                             => 'https://events.wordpress.org/campusconnect/2026/example/',
    'Organizer Name'                  => 'Nobody At All',
);

$mapped   = WCAC_Mapper::campus_event( $report_row, $allowed );
$snapshot = WCAC_Mapper::campus_snapshot(
    array( $mapped['fields'] ),
    array( '15821491' => array( 'lat' => 22.57, 'lng' => 88.36, 'site' => 'https://events.wordpress.org/campusconnect/2026/example/' ) ),
    '2026-10-30T09:00:00+00:00'
);

t( isset( $snapshot['rows'], $snapshot['coords'], $snapshot['read_at'] ), 'a snapshot carries rows, coords and read_at', $pass, $fail );
t( '2026-10-30T09:00:00+00:00' === $snapshot['read_at'], 'read_at is carried verbatim', $pass, $fail );
t( 1 === count( $snapshot['rows'] ), 'one mapped event makes one row', $pass, $fail );

$row = $snapshot['rows'][0];

/* Exactly the report's own column order, so the tracker's normaliser and its
   frozen fixtures see the same shape from either source. */
t(
    array(
        'Start Date (YYYY-mm-dd)',
        'End Date (YYYY-mm-dd)',
        'Status',
        'Name',
        'Institution Name',
        'City',
        'Country',
        'Number of Anticipated Attendees',
        'Actual Attendees',
        'URL',
        'ID',
    ) === array_keys( $row ),
    'a snapshot row carries the report column names, in the report order',
    $pass,
    $fail
);

t( 'Closed' === $row['Status'], 'the status slug has become the label the tracker buckets on', $pass, $fail );
t( '15821491' === $row['ID'], 'ID is a string, as the report gives it', $pass, $fail );
t( 'Example Institute & College' === $row['Institution Name'], 'the institution name is decoded, not entity-encoded', $pass, $fail );
t( '80-100' === $row['Number of Anticipated Attendees'], 'anticipated attendees stays free text', $pass, $fail );
t( '93' === $row['Actual Attendees'] || 93 === $row['Actual Attendees'], 'actual attendees is carried', $pass, $fail );
t( '' === $row['End Date (YYYY-mm-dd)'], 'a key the report omitted is present and empty, never missing', $pass, $fail );

/* Synced At is the connector's own stamp on the Airtable row. The snapshot
   reports its age through read_at instead, so the column must not ride along
   and be mistaken for report data. */
t( ! array_key_exists( 'Synced At', $row ), "the connector's own Synced At stamp does not leak into a snapshot row", $pass, $fail );

t( false === strpos( wp_json_encode( $snapshot ), 'Nobody' ), 'no organiser data reaches the snapshot', $pass, $fail );
t( 0 === preg_match( '/organi/i', wp_json_encode( $snapshot ) ), 'no organiser key reaches the snapshot', $pass, $fail );
t( isset( $snapshot['coords']['15821491']['lat'] ), 'coordinates are carried under the WordCamp ID', $pass, $fail );

// A row that never got an ID cannot be joined or counted, so it is dropped.
$dropped = WCAC_Mapper::campus_snapshot( array( array( 'Status' => 'Closed', 'Name' => 'No id' ) ), array(), '2026-10-30T09:00:00+00:00' );
t( array() === $dropped['rows'], 'a mapped row with no WordCamp ID is dropped from the snapshot', $pass, $fail );

t( array() === WCAC_Mapper::campus_snapshot( array(), array(), '' )['rows'], 'no events makes an empty row list, not a fatal', $pass, $fail );


// --------------------------------------------------------- snapshot refusals
echo "\nsnapshot refusals:\n";

require __DIR__ . '/../includes/class-wcac-campus-snapshot.php';

/**
 * Build a snapshot of a given size for the guard tests.
 *
 * @param int $rows   Row count.
 * @param int $coords Coordinate count.
 * @return array
 */
function wcac_snap( $rows, $coords ) {
    $r = array();
    for ( $i = 0; $i < $rows; $i++ ) {
        $r[] = array( 'ID' => (string) ( 1000 + $i ), 'Status' => 'Closed' );
    }
    $c = array();
    for ( $i = 0; $i < $coords; $i++ ) {
        $c[ (string) ( 1000 + $i ) ] = array( 'lat' => 1.0, 'lng' => 2.0, 'site' => '' );
    }
    return array( 'read_at' => '2026-10-30T09:00:00+00:00', 'rows' => $r, 'coords' => $c );
}

t( '' === WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 177, 92 ), array() ), 'a healthy first snapshot is accepted', $pass, $fail );
t( '' === WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 177, 92 ), wcac_snap( 171, 90 ) ), 'normal growth is accepted', $pass, $fail );

/* The report carries 177 rows. A handful means a broken query or a
   maintenance page, and storing it would blank the dashboard. */
t( '' !== WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 3, 92 ), array() ), 'a snapshot with almost no rows is refused', $pass, $fail );
t( '' !== WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 0, 92 ), array() ), 'a snapshot with no rows is refused', $pass, $fail );

/* Coordinates are the map. Empty means the name match or the search stopped
   working, not that the programme lost its venues. */
t( '' !== WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 177, 0 ), array() ), 'a snapshot with no coordinates is refused', $pass, $fail );

/* A halving cannot be legitimate: public events do not get unpublished in
   bulk. A smaller wobble can be, so it must not be refused -- refusing means
   serving staler data, which is the worse failure. */
t( '' !== WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 177, 40 ), wcac_snap( 177, 92 ) ), 'coordinates collapsing to under half the stored map is refused', $pass, $fail );
t( '' === WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 177, 85 ), wcac_snap( 177, 92 ) ), 'a small coordinate dip is accepted rather than serving stale data', $pass, $fail );

/* The same rule for rows, in case the connector's own volume latch is ever
   waived with --accept-growth in the downward direction. */
t( '' !== WCAC_Campus_Snapshot::refuse_reason( wcac_snap( 80, 92 ), wcac_snap( 177, 92 ) ), 'rows collapsing to under half the stored count is refused', $pass, $fail );

t( '' !== WCAC_Campus_Snapshot::refuse_reason( array(), array() ), 'a malformed snapshot is refused', $pass, $fail );
t( '' !== WCAC_Campus_Snapshot::refuse_reason( array( 'rows' => 'nope', 'coords' => array() ), array() ), 'a snapshot whose rows are not a list is refused', $pass, $fail );

// ------------------------------------------- the Airtable write switch (1.1.14)

/* These run against the real WCAC_Settings, not the stub above, because the
   whole point of the switch is what defaults() and all() do with it. The stub
   is already defined by now, so the real class goes in its own namespace-free
   include guarded on a constant the stub does not set. */

$GLOBALS['wcac_options'] = array();

if ( ! function_exists( 'get_option' ) ) {
    function get_option( $name, $default = false ) { // phpcs:ignore
        return array_key_exists( $name, $GLOBALS['wcac_options'] ) ? $GLOBALS['wcac_options'][ $name ] : $default;
    }
    function update_option( $name, $value, $autoload = null ) { // phpcs:ignore
        $GLOBALS['wcac_options'][ $name ] = $value;
        return true;
    }
    function wp_parse_args( $args, $defaults = array() ) { // phpcs:ignore
        return array_merge( $defaults, is_array( $args ) ? $args : array() );
    }
    function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } // phpcs:ignore
    function wp_salt( $scheme = 'auth' ) { return 'test-salt'; } // phpcs:ignore
    function sanitize_user( $u, $strict = false ) { return preg_replace( '/[^A-Za-z0-9 _.\-@]/', '', (string) $u ); } // phpcs:ignore
}

/* The stub WCAC_Settings above only answers source_root(), so the real class
   cannot be loaded under the same name. Read the defaults out of the file
   instead and assert on the contract they encode. */
$settings_src = file_get_contents( __DIR__ . '/../includes/class-wcac-settings.php' );



/* The regression this release exists to prevent. campus_connect_ready() gates
   the whole job -- the Central read AND the snapshot the dashboards now read --
   so it must NOT learn about the write switch. Turning the write off has to
   leave the job running, or the snapshot silently freezes and every reader goes
   stale with nothing reporting a fault. */
$ready_src = '';
if ( preg_match( '/function campus_connect_ready\(\).*?\n\t\}/s', $settings_src, $m ) ) {
    $ready_src = $m[0];
}

t( '' !== $ready_src, 'campus_connect_ready() is still there to inspect', $pass, $fail );
t(
    '' !== $ready_src && false === strpos( $ready_src, 'write_campus_connect' ),
    'campus_connect_ready() does NOT consult the write switch, so switching the write off cannot stop the Central read or the snapshot',
    $pass,
    $fail
);

/* And the job itself: it reads Central, maps, and writes the snapshot. There is
   no second destination any more, so the guarantee is no longer an ordering one
   ("snapshot before the write switch") but an absence: nothing in this run
   writes anywhere but the snapshot. */
$sync_src = file_get_contents( __DIR__ . '/../includes/class-wcac-sync.php' );

/* Scoped to campus_connect_run(), which is now the last method in the class, so
   the scope ends at the class brace as well as at any later method. */
$run_src = '';
if ( preg_match( '/protected function campus_connect_run\(\).*?(?=\n\tprotected function |\n\tpublic function |\n\}\s*$)/s', $sync_src, $m ) ) {
    $run_src = $m[0];
}

t( '' !== $run_src, 'campus_connect_run() is there to inspect', $pass, $fail );
t(
    '' !== $run_src && false !== strpos( $run_src, '$this->write_campus_snapshot( $records );' ),
    'the run writes the snapshot',
    $pass,
    $fail
);
t(
    '' !== $run_src && false === strpos( $run_src, 'upsert(' ),
    'and writes to no second destination',
    $pass,
    $fail
);
t(
    '' !== $run_src && false === strpos( $run_src, '$writing' ),
    'so there is no write switch left to strand a snapshot behind',
    $pass,
    $fail
);

/* The preflight gate checked that a destination row would accept a merge value.
   With no destination it has nothing to protect, and left in the way it would
   hold back the snapshot for a reason that no longer applies. */
t(
    false === strpos( $sync_src, 'cc_preflight' ),
    'the preflight gate is gone, along with the state it kept',
    $pass,
    $fail
);



require __DIR__ . '/../includes/class-wcac-sync.php';



// ------------------------------------------------- the snapshot-updated signal
echo "\nsnapshot-updated signal:\n";

/*
 * The dashboard rebuilds when this fires. Its name is a contract between two
 * plugins that cannot see each other's code, so a rename on either side stops
 * the dashboard updating and reports nothing at all. The literal is asserted
 * here, and the other side asserts the same literal, so a drift fails a suite
 * instead of going quiet.
 */
t(
    'wcac_campus_snapshot_updated' === WCAC_Campus_Snapshot::UPDATED_ACTION,
    'the snapshot-updated action is named wcac_campus_snapshot_updated',
    $pass,
    $fail
);
t(
    'wcac_campus_connect_export' === WCAC_Campus_Snapshot::FILTER,
    'and the export filter is still named wcac_campus_connect_export',
    $pass,
    $fail
);

// It must actually be fired where the snapshot is stored, not merely defined.
$sync_src = file_get_contents( __DIR__ . '/../includes/class-wcac-sync.php' );
t(
    1 === preg_match( '/do_action\(\s*WCAC_Campus_Snapshot::UPDATED_ACTION/', $sync_src ),
    'write_campus_snapshot() fires it through the constant, not a loose string',
    $pass,
    $fail
);
t(
    0 === preg_match( "/do_action\(\s*'wcac_campus_snapshot_updated'/", $sync_src ),
    'and nowhere fires it as a hardcoded string, which would dodge the constant',
    $pass,
    $fail
);

/**
 * Count how often a string appears in the plugin's own PHP, excluding tests.
 *
 * Several of this feed's guarantees are about what the code no longer contains,
 * which no behavioural test can show. Globs rather than naming the main file, so
 * it survives the rename.
 */
function wcac_grep_count( $needle, $file = null ) {
    $root  = dirname( __DIR__ );
    $files = null === $file
        ? array_merge( glob( $root . '/*.php' ), glob( $root . '/includes/*.php' ) )
        : array( $root . '/' . $file );
    $n = 0;

    foreach ( $files as $path ) {
        if ( is_readable( $path ) ) {
            $n += substr_count( (string) file_get_contents( $path ), $needle );
        }
    }

    return $n;
}


function wcac_method_body( $src, $name ) {
	if ( ! preg_match( '/function ' . preg_quote( $name, '/' ) . '\s*\([^)]*\)\s*\{/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}

	$i     = $m[0][1] + strlen( $m[0][0] );
	$start = $i;
	$depth = 1;

	for ( $n = strlen( $src ); $i < $n && $depth > 0; $i++ ) {
		if ( '{' === $src[ $i ] ) {
			++$depth;
		} elseif ( '}' === $src[ $i ] ) {
			--$depth;
		}
	}

	return substr( $src, $start, $i - $start - 1 );
}

/* ---------------------------------------------------------------------------
   The feed reads Campus Connect and nothing else.
   --------------------------------------------------------------------------- */

echo "\nCampus-only surface:\n";

/* The allow-list is default-deny. Seven mapped labels sit outside the allowed
   set, so they resolve to no label and the reader drops the row. That is
   deliberate, and it outlives the Airtable field it was built to protect, so it
   is pinned here: nothing in the strip may move a published figure. */
/* Built from the constants, not campus_allowed_status(), which reaches
   WCAC_Settings and so needs WordPress. */
$allowed_now = array_merge(
    WCAC_Mapper::CAMPUS_STATUS_PRESENT,
    WCAC_Mapper::CAMPUS_STATUS_PREAPPROVED
);
$denied      = WCAC_Mapper::campus_status( 'wcpt-needs-site', $allowed_now );
t( null === $denied['label'], 'a mapped but unallowed status resolves to no label', $pass, $fail );
t( 'absent' === $denied['why'], 'and says why, so the run can report the gap', $pass, $fail );

$kept = WCAC_Mapper::campus_status( 'wcpt-closed', $allowed_now );
t( 'Closed' === $kept['label'], 'an allowed status still resolves', $pass, $fail );

/* The name. Option names are deliberately NOT renamed: the stored snapshot has
   to survive the swap or the dashboard loses its figures for a day. */

echo "\nthe plugin's name:\n";

$wcac_main = dirname( __DIR__ ) . '/campus-connect-central-feed.php';

t( file_exists( $wcac_main ), 'the main file is campus-connect-central-feed.php', $pass, $fail );

$wcac_header = file_exists( $wcac_main ) ? (string) file_get_contents( $wcac_main ) : '';

t(
    (bool) preg_match( '/Plugin Name:\s+Campus Connect Central Feed/', $wcac_header ),
    'and it names the plugin Campus Connect Central Feed',
    $pass,
    $fail
);
t(
    (bool) preg_match( '/Text Domain:\s+campus-connect-central-feed/', $wcac_header ),
    'and declares the new text domain',
    $pass,
    $fail
);

/* Assembled rather than written out: a search-and-replace over the rename would
   otherwise rewrite the needle here too and the check would pass vacuously --
   which is exactly what happened the first time this ran. */
$wcac_old_slug    = 'wordcamp' . '-airtable-' . 'connector';
$wcac_old_package = 'WordCamp' . '_Airtable_' . 'Connector';

t(
    0 === wcac_grep_count( $wcac_old_slug ),
    'no file still carries the old text domain or slug',
    $pass,
    $fail
);
t(
    0 === wcac_grep_count( $wcac_old_package ),
    'nor the old package name',
    $pass,
    $fail
);

/* Uninstall takes the snapshot with it. It is the one piece of stored data with
   an option row of its own, and it was never in the uninstall list: uninstalling
   left the whole report behind in wp_options. */
$wcac_uninstall = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );

t(
    false !== strpos( $wcac_uninstall, WCAC_Campus_Snapshot::OPTION ),
    'uninstall deletes the stored snapshot',
    $pass,
    $fail
);

/* The option names the stored data lives under, unchanged on purpose. */
foreach ( array( 'wcac_settings', 'wcac_state', 'wcac_log' ) as $kept_option ) {
    t(
        wcac_grep_count( "'" . $kept_option . "'" ) > 0,
        sprintf( 'the %s option name is unchanged, so stored data survives the swap', $kept_option ),
        $pass,
        $fail
    );
}

/* The settings keep only what a Central read needs. Everything that addressed
   an Airtable base, or paced a crawl, goes: a stored key nobody reads is a
   credential nobody rotates and a number nobody can act on. */
/* Read from source, not by calling defaults(): this suite declares its own
   WCAC_Settings stand-in above, so the real class cannot be loaded beside it. */
echo "\nsettings:\n";

$wcac_keys = array();
if ( preg_match(
    '/public static function defaults\(\) \{\s*return array\((.*?)\n\t\t\);/s',
    (string) file_get_contents( __DIR__ . '/../includes/class-wcac-settings.php' ),
    $m
) ) {
    preg_match_all( "/'(\\w+)'\s*=>/", $m[1], $k );
    $wcac_keys = $k[1];
}

t( ! empty( $wcac_keys ), 'the settings defaults are there to inspect', $pass, $fail );

foreach ( array(
    'api_key', 'base_id',
    'tbl_wordcamps', 'tbl_meetups', 'tbl_sessions', 'tbl_speakers', 'tbl_sponsors', 'tbl_campus_connect',
    'sync_wordcamps', 'sync_meetups', 'sync_children',
    'write_campus_connect', 'lookback_hours', 'time_budget',
) as $gone_key ) {
    t(
        ! in_array( $gone_key, $wcac_keys, true ),
        sprintf( 'the %s setting is gone', $gone_key ),
        $pass,
        $fail
    );
}

foreach ( array( 'sync_campus_connect', 'campus_extra_status', 'source_root', 'central_user', 'central_app_password' ) as $kept_key ) {
    t(
        in_array( $kept_key, $wcac_keys, true ),
        sprintf( 'the %s setting stays', $kept_key ),
        $pass,
        $fail
    );
}

/* Every call resolves to a method that exists.
   A strip of this size removes methods that other files still call, and PHP says
   nothing until the line runs: `php -l` passes, the unit tests pass, and the
   admin screen or a CLI command fatals in front of whoever opened it. This
   caught two such calls ($this->airtable->upsert() and $this->id_list()) that
   every other check in this suite missed. */

echo "\nevery call resolves:\n";

$wcac_root  = dirname( __DIR__ );
$wcac_files = array_merge( glob( $wcac_root . '/*.php' ), glob( $wcac_root . '/includes/*.php' ) );
$wcac_defs  = array();

foreach ( $wcac_files as $path ) {
    $src = (string) file_get_contents( $path );

    if ( preg_match( '/\nclass (\w+)/', $src, $m ) ) {
        preg_match_all( '/function (\w+)\(/', $src, $fns );
        preg_match_all( '/const (\w+)/', $src, $consts );
        $wcac_defs[ $m[1] ] = array_merge( $fns[1], $consts[1] );
    }
}

$wcac_unresolved = array();

foreach ( $wcac_files as $path ) {
    $src = (string) file_get_contents( $path );
    $own = preg_match( '/\nclass (\w+)/', $src, $m ) ? $m[1] : '';

    if ( '' !== $own && preg_match_all( '/\$this->(\w+)\(/', $src, $calls ) ) {
        foreach ( $calls[1] as $call ) {
            if ( ! in_array( $call, $wcac_defs[ $own ], true ) ) {
                $wcac_unresolved[] = sprintf( '%s::%s()', $own, $call );
            }
        }
    }

    if ( preg_match_all( '/\$sync->(\w+)\(/', $src, $calls ) ) {
        foreach ( $calls[1] as $call ) {
            if ( ! in_array( $call, $wcac_defs['WCAC_Sync'], true ) ) {
                $wcac_unresolved[] = sprintf( 'WCAC_Sync::%s()', $call );
            }
        }
    }

    if ( preg_match_all( '/(WCAC_\w+)::(\w+)\(/', $src, $calls, PREG_SET_ORDER ) ) {
        foreach ( $calls as $call ) {
            if ( isset( $wcac_defs[ $call[1] ] ) && ! in_array( $call[2], $wcac_defs[ $call[1] ], true ) ) {
                $wcac_unresolved[] = sprintf( '%s::%s()', $call[1], $call[2] );
            }
        }
    }
}

$wcac_unresolved = array_unique( $wcac_unresolved );

t(
    empty( $wcac_unresolved ),
    empty( $wcac_unresolved )
        ? 'every call in the plugin resolves to a method that exists'
        : 'unresolved calls: ' . implode( ', ', $wcac_unresolved ),
    $pass,
    $fail
);

/* One daily run, and it will not start on top of another. The lock was read by
   cc_running() but set by run_slice(), so removing the queue left the guard
   reading a transient nothing writes: a tick that overlapped a slow run would
   have read Central twice and written the snapshot twice. */
require_once __DIR__ . '/../includes/class-wcac-logger.php';

echo "\nthe daily run:\n";

$GLOBALS['wcac_transients'] = array( WCAC_Sync::CC_LOCK => 1 );

$locked_out = ( new WCAC_Sync() )->run_daily();
t( false === $locked_out, 'a run refuses to start while another holds the lock', $pass, $fail );
t(
    1 === $GLOBALS['wcac_transients'][ WCAC_Sync::CC_LOCK ],
    'and leaves the running lock alone rather than clearing it',
    $pass,
    $fail
);

/* The queue and the per-site crawl go with the collections they fed. One read of
   one report does not need a job queue, a time budget or a refusal back-off. */
$gone_queue = array(
    'queue', 'set_queue', 'push', 'pending', 'clear_queue', 'without_queued_duplicates',
    'job_key', 'new_jobs_only', 'campus_job_pending', 'queue_campus_now',
    'enqueue_full', 'enqueue_incremental', 'run_slice', 'run_job',
    'job_wordcamps', 'job_meetups', 'job_campus_connect', 'job_event_data',
    'record_event_data_outcome', 'sync_collection',
    'refusing', 'set_refusing', 'site_is_refusing', 'note_refusal',
    'camps', 'remember_camps',
);

foreach ( $gone_queue as $gone_method ) {
    t(
        ! method_exists( 'WCAC_Sync', $gone_method ),
        sprintf( 'WCAC_Sync::%s() is removed', $gone_method ),
        $pass,
        $fail
    );
}

/* What the one daily run still needs. */
foreach ( array( 'state', 'campus_connect_run', 'write_campus_snapshot', 'clear_campus_block' ) as $kept_method ) {
    t(
        method_exists( 'WCAC_Sync', $kept_method ),
        sprintf( 'WCAC_Sync::%s() stays', $kept_method ),
        $pass,
        $fail
    );
}

/* No Airtable code remains anywhere in the plugin. */
t( 0 === wcac_grep_count( 'WCAC_Airtable' ), 'the Airtable client is gone', $pass, $fail );
t( 0 === wcac_grep_count( 'api.airtable.com' ), 'no Airtable endpoint remains', $pass, $fail );
t( ! file_exists( dirname( __DIR__ ) . '/includes/class-wcac-airtable.php' ), 'and its file is deleted', $pass, $fail );

/* The source no longer reaches each camp's own site, nor lists every camp:
   Central holds no sessions, speakers or sponsors, so that crawl existed only
   to fill Airtable. */
foreach ( array( 'wordcamps', 'meetups', 'event_posts', 'term_map' ) as $gone_fetch ) {
    t(
        ! method_exists( 'WCAC_Source', $gone_fetch ),
        sprintf( 'WCAC_Source::%s() is removed', $gone_fetch ),
        $pass,
        $fail
    );
}

t( method_exists( 'WCAC_Source', 'campus_connect' ), 'the Campus Connect report fetch stays', $pass, $fail );
t( method_exists( 'WCAC_Source', 'campus_coords' ), 'and the public coordinates read stays', $pass, $fail );

/* The general collections go: they existed only to fill an Airtable base. */
foreach ( array( 'wordcamp', 'meetup', 'session', 'speaker', 'sponsor' ) as $gone_method ) {
    t(
        ! method_exists( 'WCAC_Mapper', $gone_method ),
        sprintf( 'WCAC_Mapper::%s() is removed', $gone_method ),
        $pass,
        $fail
    );
}


/* ---------------------------------------------------------------------
 * The acknowledged block override, the fresh-install status read, and the
 * zero-write profile. All three came from the whole-branch review.
 * ------------------------------------------------------------------ */

/* A data-shaped block is the ordinary kind: the volume guard, an HTTP 403, five
   empty reports in a row. Before the strip, both acknowledged surfaces went
   through a path that cleared any kind. They were re-pointed at
   clear_campus_block(), whose whole job is the opposite -- it is the credential
   hook and refuses anything data-shaped -- so every data block became permanent
   and the admin printed success anyway. */
$GLOBALS['wcac_options']['wcac_state'] = array(
	'cc_block'      => 1,
	'cc_block_why'  => 'The report grew past the ceiling.',
	'cc_block_kind' => 'data',
	'cc_fails'      => 3,
);

$wcac_block_sync = new WCAC_Sync();

t(
	false === $wcac_block_sync->clear_campus_block(),
	'the credential hook still refuses to clear a data-shaped block',
	$pass,
	$fail
);

t(
	WCAC_Sync::cc_block_active( $wcac_block_sync->state() ),
	'and leaves it standing',
	$pass,
	$fail
);

t(
	method_exists( 'WCAC_Sync', 'discard_campus_block' ),
	'the acknowledged surfaces have a path that clears any kind of block',
	$pass,
	$fail
);

if ( method_exists( 'WCAC_Sync', 'discard_campus_block' ) ) {
	t_ok(
		true === $wcac_block_sync->discard_campus_block(),
		'and it reports that it cleared one'
	);

	t_ok(
		! WCAC_Sync::cc_block_active( $wcac_block_sync->state() ),
		'and the data-shaped block is gone'
	);
}

/* Both acknowledged surfaces must use it, and the admin must not print success
   when the clear failed. */
t_ok(
	false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/class-wcac-admin.php' ), 'discard_campus_block' ),
	'the admin button discards rather than asking the credential hook',
	$pass,
	$fail
);

t(
	false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/class-wcac-cli.php' ), 'discard_campus_block' ),
	'and so does --clear-block',
	$pass,
	$fail
);

/* Reading ['rows'] straight off get() is count( null ) on a site with no
   snapshot stored, which is a fatal on PHP 8 -- on exactly the fresh-install
   path the deploy steps walk. */
t(
	wcac_grep_count( "WCAC_Campus_Snapshot::get()['rows']" ) === 0,
	'no caller subscripts the snapshot without checking it is there',
	$pass,
	$fail
);

/* The zero-write profile. The design keeps it: it is the only check that
   catches a report regression sending 0 for every row, which passes the volume
   guard, the row floor, the collapse ratio and the key-set check, and would
   blank the dashboard with nothing logged. */
t(
	method_exists( 'WCAC_Sync', 'zero_profile_trips' ),
	'the zero-write profile guard exists',
	$pass,
	$fail
);

if ( method_exists( 'WCAC_Sync', 'zero_profile_trips' ) ) {
	t_ok(
		false === WCAC_Sync::zero_profile_trips( array( 'Actual Attendees' => 2 ), array( 'Actual Attendees' => 2 ), true ),
		'a profile that has not moved is not the alarm'
	);

	t_ok(
		true === WCAC_Sync::zero_profile_trips( array( 'Actual Attendees' => 198 ), array( 'Actual Attendees' => 2 ), true ),
		'a field whose zero count has risen is'
	);

	t_ok(
		true === WCAC_Sync::zero_profile_trips( array( 'Organizers' => 5 ), array( 'Actual Attendees' => 2 ), true ),
		'and so is a field that was not in the baseline at all'
	);

	t_ok(
		false === WCAC_Sync::zero_profile_trips( array( 'Actual Attendees' => 198 ), array(), false ),
		'but the first run of an install has no baseline, so it cannot be the alarm'
	);

	t_ok(
		false === WCAC_Sync::zero_profile_trips( array( 'Actual Attendees' => 2 ), array( 'Actual Attendees' => 198 ), true ),
		'and a count that has fallen is not the alarm either'
	);
}

/* The three retired cron events. Deactivation clears them, but an upgrade does
   not run deactivation, and the vendored copy is upgraded rather than swapped. */
/* Anchored to the function body, braces counted. With /s and .*? the obvious
   needle matches from the function name to the first WCAC_RETIRED_HOOKS
   anywhere later in the file, which the deactivation block supplies, so it
   passed while the upgrade path did nothing. The other review caught this exact
   shape of toothless assertion in the companion plugin. */
$wcac_main = (string) file_get_contents( __DIR__ . '/../campus-connect-central-feed.php' );
$wcac_body = '';

if ( preg_match( '/function wcac_maybe_upgrade\s*\([^)]*\)\s*\{/', $wcac_main, $wcac_m, PREG_OFFSET_CAPTURE ) ) {
	$wcac_i     = $wcac_m[0][1] + strlen( $wcac_m[0][0] );
	$wcac_start = $wcac_i;
	$wcac_depth = 1;

	for ( $wcac_n = strlen( $wcac_main ); $wcac_i < $wcac_n && $wcac_depth > 0; $wcac_i++ ) {
		if ( '{' === $wcac_main[ $wcac_i ] ) {
			++$wcac_depth;
		} elseif ( '}' === $wcac_main[ $wcac_i ] ) {
			--$wcac_depth;
		}
	}

	$wcac_body = substr( $wcac_main, $wcac_start, $wcac_i - $wcac_start - 1 );
}

t_ok(
	false !== strpos( $wcac_body, 'WCAC_RETIRED_HOOKS' ),
	'an upgrade clears the three retired cron events, not only a deactivation'
);

t_ok(
	false !== strpos( $wcac_body, 'wcac_cron_version' ),
	'and it does that once, gated on a stored version, not on every request'
);


/* ---------------------------------------------------------------------
 * The cleanup sweep: dead identifiers, and copy that describes a plugin
 * this no longer is. All from the whole-branch review.
 * ------------------------------------------------------------------ */

/* Dead since the strip. Each was the last trace of a machine that is gone, and
   each reads as live to someone auditing the guards or the options. */
foreach (
	array(
		'cc_creates_ok'    => 'the creates guard',
		'CC_MAX_CREATES'   => 'its ceiling',
		'OPT_QUEUE'        => 'the queue option',
		'OPT_CAMPS'        => 'the camp cache option',
		'OPT_REFUSING'     => 'the refusal option',
		'REFUSAL_COOLDOWN' => 'the refusal cooldown',
		'MEETUP_FIELDS'    => 'the meetup field list',
		'term_cache'       => 'the term cache',
		'int_or_null'      => 'the integer cast nothing calls',
	) as $wcac_dead => $wcac_what
) {
	t_eq(
		wcac_grep_count( $wcac_dead ),
		0,
		sprintf( '%s is gone, not left reading as live', $wcac_what )
	);
}

/* State keys no surviving path writes. The screen rendered two of them, so they
   could only ever show empty. */
$wcac_state_src = (string) file_get_contents( __DIR__ . '/../includes/class-wcac-sync.php' );
$wcac_defaults  = '';

if ( preg_match( '/function state\s*\([^)]*\)\s*\{/', $wcac_state_src, $wcac_sm, PREG_OFFSET_CAPTURE ) ) {
	$wcac_si = $wcac_sm[0][1] + strlen( $wcac_sm[0][0] );
	$wcac_sd = 1;
	$wcac_s0 = $wcac_si;

	for ( $wcac_sn = strlen( $wcac_state_src ); $wcac_si < $wcac_sn && $wcac_sd > 0; $wcac_si++ ) {
		if ( '{' === $wcac_state_src[ $wcac_si ] ) {
			++$wcac_sd;
		} elseif ( '}' === $wcac_state_src[ $wcac_si ] ) {
			--$wcac_sd;
		}
	}

	$wcac_defaults = substr( $wcac_state_src, $wcac_s0, $wcac_si - $wcac_s0 - 1 );
}

foreach ( array( 'mode', 'started', 'last_run', 'finished', 'last_sync', 'cc_last_created', 'cc_last_written' ) as $wcac_key ) {
	t_ok(
		false === strpos( $wcac_defaults, "'" . $wcac_key . "'" ),
		sprintf( 'the state no longer defines %s, which nothing writes', $wcac_key )
	);
}

/* Copy an administrator or operator reads. Not comments: strings on a screen,
   in CLI help, and in an error they are shown. */
foreach ( array( 'class-wcac-admin.php', 'class-wcac-cli.php', 'class-wcac-source.php' ) as $wcac_file ) {
	$wcac_text = (string) file_get_contents( __DIR__ . '/../includes/' . $wcac_file );
	$wcac_said = array();

	if ( preg_match_all( "/(?:esc_html_e|esc_html__|__|_e|WP_CLI::(?:log|error|warning|success))\(\s*'([^']{8,})'/", $wcac_text, $wcac_mm ) ) {
		foreach ( $wcac_mm[1] as $wcac_str ) {
			if ( false !== stripos( $wcac_str, 'airtable' ) ) {
				$wcac_said[] = substr( $wcac_str, 0, 60 );
			}
		}
	}

	t_ok(
		empty( $wcac_said ),
		sprintf( '%s shows no string naming Airtable%s', $wcac_file, empty( $wcac_said ) ? '' : ' (' . implode( ' | ', $wcac_said ) . ')' )
	);
}

/* The CLI's own help text, which is the contract the operator reads before
   typing the command. */
$wcac_cli_src = (string) file_get_contents( __DIR__ . '/../includes/class-wcac-cli.php' );

t_ok(
	false === stripos( $wcac_cli_src, 'Queue and drain' ),
	'--run no longer offers to queue and drain a job'
);

t_ok(
	false === stripos( $wcac_cli_src, 'the creates guard' ),
	'--accept-growth no longer claims to waive a guard that does not exist'
);

/* The readme. Task 7 named this assertion and it was never added -- but it
   named it as zero occurrences in the whole file, which fights the rule that
   the changelog holds the history. Scoped to the descriptive half instead:
   everything a reader meets before the changelog describes what the plugin is
   now, and the entries below it describe what it was. */
$wcac_readme = (string) file_get_contents( __DIR__ . '/../readme.txt' );
$wcac_describes = false === strpos( $wcac_readme, '== Changelog ==' )
	? $wcac_readme
	: substr( $wcac_readme, 0, strpos( $wcac_readme, '== Changelog ==' ) );

t_ok(
	false === stripos( $wcac_describes, 'airtable' ),
	'nothing above the changelog describes an Airtable plugin'
);

t_ok(
	false === strpos( (string) file_get_contents( __DIR__ . '/../readme.txt' ), 'Settings > WordCamp Sync' ),
	'and it does not send the operator to a Settings submenu that was never there'
);

/* The menu label. The project's rule is full product names. */
$wcac_admin_src = (string) file_get_contents( __DIR__ . '/../includes/class-wcac-admin.php' );

t_ok(
	false === strpos( $wcac_admin_src, "'WordCamp Sync'" ),
	'the menu is labelled with the product name, not the old one'
);

/* Review Focus item 4 was only half covered: a second run backing off was
   pinned, a first run taking the lock was not, so deleting set_transient()
   would have kept the suite green. */
$wcac_daily = '';

if ( preg_match( '/function run_daily\s*\([^)]*\)\s*\{/', $wcac_state_src, $wcac_rm, PREG_OFFSET_CAPTURE ) ) {
	$wcac_ri = $wcac_rm[0][1] + strlen( $wcac_rm[0][0] );
	$wcac_rd = 1;
	$wcac_r0 = $wcac_ri;

	for ( $wcac_rn = strlen( $wcac_state_src ); $wcac_ri < $wcac_rn && $wcac_rd > 0; $wcac_ri++ ) {
		if ( '{' === $wcac_state_src[ $wcac_ri ] ) {
			++$wcac_rd;
		} elseif ( '}' === $wcac_state_src[ $wcac_ri ] ) {
			--$wcac_rd;
		}
	}

	$wcac_daily = substr( $wcac_state_src, $wcac_r0, $wcac_ri - $wcac_r0 - 1 );
}

t_ok(
	false !== strpos( $wcac_daily, 'set_transient( self::CC_LOCK' ),
	'a first run takes the lock, not only backs off when one is held'
);

t_ok(
	false !== strpos( $wcac_daily, 'delete_transient( self::CC_LOCK' ),
	'and releases it'
);

/* The snapshot's own stamp had two producers: the scheduled read used
   gmdate('c') and --snapshot used now(), whose Z form is pinned by the
   Synced At tests above. Both parse, but the stored stamp differed by the path
   that wrote it, which is a needless difference in data the tracker reads. */
t_ok(
	method_exists( 'WCAC_Mapper', 'read_stamp' ),
	'there is one producer for the snapshot stamp'
);

if ( method_exists( 'WCAC_Mapper', 'read_stamp' ) ) {
	t_ok(
		(bool) preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', WCAC_Mapper::read_stamp() ),
		'and it keeps the offset form already stored on the live site'
	);
}

foreach ( array( 'class-wcac-sync.php', 'class-wcac-cli.php' ) as $wcac_caller ) {
	$wcac_text = (string) file_get_contents( __DIR__ . '/../includes/' . $wcac_caller );

	preg_match_all( '/WCAC_Mapper::campus_snapshot\(([^;]*);/', $wcac_text, $wcac_calls );

	foreach ( $wcac_calls[1] as $wcac_call ) {
		t_ok(
			false !== strpos( $wcac_call, 'read_stamp()' ),
			sprintf( '%s stamps the snapshot through that one producer', $wcac_caller )
		);
	}
}

/* The notice map's first element is interpolated into class="notice notice-%s",
   so it has to be a bare WordPress severity. One entry was written as
   'notice-warning', which rendered class="notice notice-notice-warning": no
   such class, so that notice printed with no colour and no border at all. */
$wcac_notice_src = (string) file_get_contents( __DIR__ . '/../includes/class-wcac-admin.php' );

preg_match_all( "/'(\w+)'\s*=> array\(\s*'([a-z-]+)'/", $wcac_notice_src, $wcac_nm, PREG_SET_ORDER );

t_ok(
	count( $wcac_nm ) > 8,
	'the notice map was found to check'
);

foreach ( $wcac_nm as $wcac_entry ) {
	t_ok(
		in_array( $wcac_entry[2], array( 'success', 'error', 'warning', 'info' ), true ),
		sprintf( 'the %s notice carries a severity WordPress styles (%s)', $wcac_entry[1], $wcac_entry[2] )
	);
}

/* Dropping a key from state()'s defaults stops the code reading or writing it,
   but does not remove it from the stored option: state() runs the stored array
   through wp_parse_args, where stored keys win and unknown stored keys are
   carried straight through, and set_state() writes that result back. So on a
   site that has run an older version, all eight retired keys sit in the option
   for ever. Nothing reads them, but the changelog says they are gone, and a
   later reader auditing the stored state would find them and wonder. */
$wcac_upgrade_src = (string) file_get_contents( __DIR__ . '/../campus-connect-central-feed.php' );

t_ok(
	false !== strpos( $wcac_upgrade_src, 'WCAC_RETIRED_STATE' ),
	'the retired state keys are named somewhere the upgrade can reach them'
);

if ( preg_match( "/define\( 'WCAC_RETIRED_STATE', '([^']*)' \)/", $wcac_upgrade_src, $wcac_rs ) ) {
	$wcac_listed = array_map( 'trim', explode( ',', $wcac_rs[1] ) );

	foreach ( array( 'mode', 'started', 'last_run', 'finished', 'last_sync', 'cc_last_created', 'cc_last_written', 'cc_partial' ) as $wcac_key ) {
		t_ok(
			in_array( $wcac_key, $wcac_listed, true ),
			sprintf( '%s is listed for removal from the stored state', $wcac_key )
		);
	}

	foreach ( $wcac_listed as $wcac_key ) {
		t_ok(
			false === strpos( $wcac_defaults, "'" . $wcac_key . "'" ),
			sprintf( 'and %s really is retired, not still a live default', $wcac_key )
		);
	}
}

/* Behavioural, because the grep above is satisfied by code that computes the
   pruned array and never stores it -- proved by deleting the update_option()
   call and watching this file still pass. Runs the real function against the
   stubbed options, so only a write makes it green. */
if ( ! defined( 'WCAC_RETIRED_STATE' ) ) {
	preg_match( "/define\( 'WCAC_RETIRED_STATE', '([^']*)' \)/", $wcac_upgrade_src, $wcac_def );
	define( 'WCAC_RETIRED_STATE', isset( $wcac_def[1] ) ? $wcac_def[1] : '' );
}

if ( ! defined( 'WCAC_RETIRED_HOOKS' ) ) {
	preg_match( "/define\( 'WCAC_RETIRED_HOOKS', '([^']*)' \)/", $wcac_upgrade_src, $wcac_defh );
	define( 'WCAC_RETIRED_HOOKS', isset( $wcac_defh[1] ) ? $wcac_defh[1] : '' );
}

if ( ! defined( 'WCAC_VERSION' ) ) {
	preg_match( "/define\( 'WCAC_VERSION', '([^']*)' \)/", $wcac_upgrade_src, $wcac_defv );
	define( 'WCAC_VERSION', isset( $wcac_defv[1] ) ? $wcac_defv[1] : '0' );
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook ) { // phpcs:ignore
		$GLOBALS['wcac_cleared'][] = $hook;
	}
}

/* The settings migration on its first line is a different concern with its own
   tests and is not loaded here, so it is dropped from the copy under test. */
$wcac_body = str_replace( 'WCAC_Settings::maybe_upgrade();', '', wcac_method_body( $wcac_upgrade_src, 'wcac_maybe_upgrade' ) );

eval( 'function wcac_upgrade_under_test() {' . $wcac_body . '}' );

$GLOBALS['wcac_cleared'] = array();
$GLOBALS['wcac_options']['wcac_state'] = array(
	'errors'          => 3,
	'cc_fails'        => 1,
	'mode'            => 'incremental',
	'started'         => 1760000000,
	'last_run'        => 1760000001,
	'finished'        => 1760000002,
	'last_sync'       => 1760000003,
	'cc_last_created' => 7,
	'cc_last_written' => 198,
	'cc_partial'      => 2,
);
unset( $GLOBALS['wcac_options']['wcac_cron_version'] );

wcac_upgrade_under_test();

$wcac_after = (array) $GLOBALS['wcac_options']['wcac_state'];

t_ok(
	array( 'errors', 'cc_fails' ) === array_keys( $wcac_after ),
	'running the upgrade strips every retired key from the stored state and keeps the rest'
);

t_eq( $wcac_after['errors'], 3, 'the live values it keeps are untouched' );

t_ok(
	count( $GLOBALS['wcac_cleared'] ) > 0,
	'and it still clears the retired cron events'
);

/* Once per version, not on every request: state() and set_state() would
   otherwise re-add nothing, but the option write itself would repeat for ever. */
$GLOBALS['wcac_options']['wcac_state']['mode'] = 'put back by hand';

wcac_upgrade_under_test();

t_ok(
	isset( $GLOBALS['wcac_options']['wcac_state']['mode'] ),
	'a second run on the same version does not write again'
);

/* ---------------------------------------------------------------------
 * A coordinate failure must not cost the day's figures.
 *
 * Before this, a failure of the public WordCamps route returned early and
 * kept the previous snapshot whole, discarding rows that had already been
 * fetched, mapped and passed through every guard. That was a fair trade while
 * the same run also wrote those rows to a second system; with nothing else
 * written, a transient failure of a route that carries no figures at all cost
 * a whole day of figures.
 *
 * Reusing the previous coordinate map is safe because of how it is consumed:
 * it is WordCamp ID => array( lat, lng, site ), joined per row, so a camp that
 * had a point keeps it, a camp added today has none and simply is not placed
 * (already the behaviour for any camp the route does not carry), and an entry
 * for a row that has gone is never looked up.
 * ------------------------------------------------------------------ */

$wcac_prev = array(
	'1' => array( 'lat' => 50.06, 'lng' => 19.94, 'site' => 'https://example.org/one' ),
	'2' => array( 'lat' => 52.23, 'lng' => 21.01, 'site' => 'https://example.org/two' ),
);

t_ok(
	method_exists( 'WCAC_Sync', 'coords_to_store' ),
	'there is one place that decides which coordinates get stored'
);

if ( method_exists( 'WCAC_Sync', 'coords_to_store' ) ) {
	$wcac_fresh = array( '3' => array( 'lat' => 1.0, 'lng' => 2.0, 'site' => 'https://example.org/three' ) );

	$wcac_ok = WCAC_Sync::coords_to_store( $wcac_fresh, $wcac_prev );
	t_ok( $wcac_fresh === $wcac_ok['coords'], 'a successful read stores what it just fetched' );
	t_ok( false === $wcac_ok['reused'], 'and does not report a reuse' );

	$wcac_failed = WCAC_Sync::coords_to_store( new WP_Error( 'http', 'gateway timeout' ), $wcac_prev );
	t_ok( $wcac_prev === $wcac_failed['coords'], 'a failed read falls back to the previous map' );
	t_ok( true === $wcac_failed['reused'], 'and says so, so the screen and the log can report it' );

	$wcac_first = WCAC_Sync::coords_to_store( new WP_Error( 'http', 'gateway timeout' ), array() );
	t_ok( array() === $wcac_first['coords'], 'with no previous map there is nothing to reuse' );
	t_ok( true === $wcac_first['reused'], 'which is still a degraded read, not a clean one' );

	$wcac_empty = WCAC_Sync::coords_to_store( array(), $wcac_prev );
	t_ok(
		$wcac_prev === $wcac_empty['coords'],
		'a read that answers with no coordinates at all is treated as a failure, not as "every camp lost its point"'
	);
}

/* Behavioural, because the two anchored checks below both stayed green when the
   early return was put back and when the decision was ignored -- proved by
   mutation. The real method is driven through a subclass whose source fails, so
   only storing the rows makes this pass. */
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) { // phpcs:ignore
		$GLOBALS['wcac_actions'][] = $hook;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) { // phpcs:ignore
		return $value;
	}
}

class WCAC_Sync_Coords_Probe extends WCAC_Sync {
	public $answer;

	public function __construct( $answer ) {
		$this->answer = $answer;
		$this->source = new class( $answer ) {
			private $answer;

			public function __construct( $answer ) {
				$this->answer = $answer;
			}

			public function campus_coords() {
				return $this->answer;
			}
		};
	}

	public function write_for_test( array $records ) {
		return $this->write_campus_snapshot( $records );
	}
}

/* Enough rows to clear the snapshot store's own floor. */
$wcac_records = array();

for ( $wcac_n = 1; $wcac_n <= 60; $wcac_n++ ) {
	$wcac_records[ $wcac_n ] = array(
		'WordCamp ID' => (string) $wcac_n,
		'Name'        => 'WordCamp Example ' . $wcac_n,
		'Status'      => 'Scheduled',
	);
}

$GLOBALS['wcac_options']['wcac_campus_snapshot'] = array(
	'read_at' => '2026-12-31T00:00:00+00:00',
	'rows'    => array_fill( 0, 60, array( 'ID' => '1', 'Name' => 'yesterday' ) ),
	'coords'  => $wcac_prev,
);
$GLOBALS['wcac_options']['wcac_state'] = array();

$wcac_probe = new WCAC_Sync_Coords_Probe( new WP_Error( 'http', 'gateway timeout' ) );
$wcac_probe->write_for_test( $wcac_records );

$wcac_written = $GLOBALS['wcac_options']['wcac_campus_snapshot'];

t_eq(
	count( $wcac_written['rows'] ),
	60,
	"a coordinate failure still stores the day's rows"
);

t_ok(
	'yesterday' !== ( $wcac_written['rows'][0]['Name'] ?? '' ),
	'and they are this run\'s rows, not the ones already stored'
);

t_ok(
	$wcac_prev === $wcac_written['coords'],
	'with the previous coordinate map carried over'
);

$wcac_state_now = (array) $GLOBALS['wcac_options']['wcac_state'];

t_ok(
	false !== stripos( (string) ( $wcac_state_now['cc_snapshot_error'] ?? '' ), 'coordinates could not be read' ),
	'and the screen is told the map is the old one'
);

/* And the clean path still replaces the map rather than keeping the old one. */
$GLOBALS['wcac_options']['wcac_state'] = array();
$wcac_fresh_map = array( '9' => array( 'lat' => 3.0, 'lng' => 4.0, 'site' => 'https://example.org/nine' ) );

$wcac_probe_ok = new WCAC_Sync_Coords_Probe( $wcac_fresh_map );
$wcac_probe_ok->write_for_test( $wcac_records );

t_ok(
	$wcac_fresh_map === $GLOBALS['wcac_options']['wcac_campus_snapshot']['coords'],
	'a clean read replaces the coordinate map'
);

t_eq(
	(string) ( $GLOBALS['wcac_options']['wcac_state']['cc_snapshot_error'] ?? 'unset' ),
	'',
	'and clears the warning'
);

/* The call site, kept as well: these two are cheap and they name the intent. */
$wcac_write_body = wcac_method_body(
	(string) file_get_contents( __DIR__ . '/../includes/class-wcac-sync.php' ),
	'write_campus_snapshot'
);

t_ok(
	'' !== $wcac_write_body,
	'write_campus_snapshot() was found to check'
);

t_ok(
	false !== strpos( $wcac_write_body, 'coords_to_store' ),
	'and it routes the decision through that one place'
);

t_ok(
	false === strpos( $wcac_write_body, 'The previous snapshot is kept.' ),
	'and no longer tells the operator it threw the rows away'
);

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );