<?php
/**
 * WPCPM_Partner_Places_Feed: the public feed of the confirmed partner schools and where they are, which the
 * Education Programs Map plugin reads for its markers now that the Institutions table is no source any more.
 *
 * What is pinned here and why:
 *
 * - The route (`GET /wp-json/wpcpm/v1/partner-places`) is public and answers no argument.
 * - While the site does not keep the record (`WPCPM_People::on_site()` false) the answer holds no place.
 * - The answer lists the schools the stats page map draws and no other: a school at any stage but Confirmed is
 *   left out, and so are a test school and a school with no name. The rule is `WPCPM_Program_Stats`'s own, the real
 *   class, so the feed and the map cannot come to disagree.
 * - Each place holds exactly seven keys: `key`, `name`, `city`, `country`, `website`, `lat`, `lng`.
 * - Nothing else leaves: one confirmed row holds a sentinel in every key of `empty_row()` the feed does not
 *   publish, derived from the row's own shape so a key added later is walked too, and none may reach the answer.
 *   No record ID is anywhere in the encoded answer, nor the stage's own word.
 * - The key is the first 16 hex characters of an HMAC of the record ID under the site's `auth` salt: the same for
 *   the same school on every build, another for another school, and another under another salt.
 * - The website is given only as an http or https address, as `esc_url_raw()` leaves it; anything else is "".
 * - The coordinates are the site's own for the school's city, as floats; a school in a city the site has no
 *   coordinates for is still listed, with `null` for both.
 * - The places are sorted by name, whatever the case, then by key, so two builds of the same schools, in any order
 *   the index holds them, are byte for byte the same.
 * - The built answer is kept for fifteen minutes, and a kept answer is given back without a build.
 * - While the site does not keep the record, a kept answer is deleted and never given: the answer is built fresh with
 *   no place, nothing is kept, and the header is `Cache-Control: no-store`. The ceiling is claimed first either way.
 * - One address is metered to sixty requests an hour; the sixty-first is refused with 429, and another address is
 *   not.
 * - A successful answer carries `Cache-Control: public, max-age=900`.
 *
 * The feed, `WPCPM_Program_Stats`, the institutions index, the test institutions' rule, the settings and
 * `WPCPM_People` are the real classes. WordPress is the stand-ins of `bin/test-sponsors-feed.php`: the options, the
 * transients, the route table, `WPCPM_Ceiling`, which counts claims per key rather than running the real class's
 * bucket arithmetic, and `WPCPM_Form_Guard::actor_key()`, which answers a fixed string for the address. Both have
 * suites of their own. `esc_url_raw()` is core's, from `bin/stubs/link-cleaners.php`.
 *
 * Every school here is invented: the names hold "Example", the addresses are on example.org and the record IDs are
 * of the shape `bin/test-fixtures.php` takes for invented.
 *
 * Run from the plugin root:  php bin/test-partner-places-feed.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['opts']          = array();
$GLOBALS['transients']    = array();
$GLOBALS['transient_ttl'] = array();
$GLOBALS['buckets']       = array(); // WPCPM_Ceiling stand-in: key => claims made.
$GLOBALS['actions']       = array(); // add_action() stand-in: hook => callbacks.
$GLOBALS['routes']        = array(); // register_rest_route() stand-in: namespace => route => args.
$GLOBALS['order']         = array(); // What a request asked, in order: the ceiling, an option, a transient.
$GLOBALS['ip_hash']       = 'test-address';
$GLOBALS['salt']          = 'the stand-in site\'s auth salt';
$GLOBALS['coords']        = array(); // What the site knows of its cities: city key => `city`, `lat`, `lng`.

function __( $text, $domain = null ) {
	return $text;
}

function get_option( $key, $default = false ) {
	$GLOBALS['order'][] = 'option';
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default;
}

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['opts'][ $key ] = $value;
	return true;
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $hook ][] = $callback;
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	return true;
}

// The one filter the feed's path runs is the list of the site's coordinates, which a check plants in
// $GLOBALS['coords'] in place of the list the plugin ships.
function apply_filters( $hook, $value ) {
	return 'wpcpm_program_stats_city_coords' === $hook ? $GLOBALS['coords'] : $value;
}

function register_rest_route( $namespace, $route, $args = array() ) {
	$GLOBALS['routes'][ $namespace ][ $route ] = $args;
}

function get_transient( $key ) {
	$GLOBALS['order'][] = 'transient read';
	return array_key_exists( $key, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $key ] : false;
}

function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['order'][] = 'transient saved';
	$GLOBALS['transients'][ $key ]    = $value;
	$GLOBALS['transient_ttl'][ $key ] = $expiration;
	return true;
}

function delete_transient( $key ) {
	$GLOBALS['order'][] = 'transient deleted';
	unset( $GLOBALS['transients'][ $key ], $GLOBALS['transient_ttl'][ $key ] );
	return true;
}

// Core's answers the secret keys of wp-config.php; the feed asks for the `auth` one only.
function wp_salt( $scheme = 'auth' ) {
	return $scheme . ':' . $GLOBALS['salt'];
}

class WP_REST_Request {
	private $params;

	public function __construct( $params = array() ) {
		$this->params = $params;
	}

	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}
}

class WP_REST_Response {
	private $data;
	private $status;
	private $headers = array();

	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	public function get_data() {
		return $this->data;
	}

	public function get_status() {
		return $this->status;
	}

	public function get_headers() {
		return $this->headers;
	}

	public function header( $key, $value, $replace = true ) {
		$this->headers[ $key ] = $value;
		return true;
	}
}

/** Refuses a key's (limit + 1)th claim; the real class's own bucket-and-window arithmetic has its own suite. */
class WPCPM_Ceiling {
	public static function claim( $key, $limit, $window, $amount = 1 ) {
		$GLOBALS['order'][] = 'ceiling';
		$claimed = isset( $GLOBALS['buckets'][ $key ] ) ? $GLOBALS['buckets'][ $key ] : 0;

		if ( $claimed + $amount > $limit ) {
			return false;
		}

		$GLOBALS['buckets'][ $key ] = $claimed + $amount;

		return true;
	}
}

/** The real class hashes and honors the trusted-proxy setting; the feed only needs the prefixed key back. */
class WPCPM_Form_Guard {
	public static function actor_key( $prefix ) {
		return (string) $prefix . ':' . ( isset( $GLOBALS['ip_hash'] ) ? $GLOBALS['ip_hash'] : '' );
	}
}

require_once __DIR__ . '/stubs/link-cleaners.php';
require_once __DIR__ . '/stubs/compiled-seeds.php';

foreach ( array( 'class-wpcpm-settings', 'class-wpcpm-airtable', 'modules/class-wpcpm-mentors-sync', 'modules/class-wpcpm-people', 'modules/class-wpcpm-sponsors-index', 'modules/class-wpcpm-institutions-index', 'modules/class-wpcpm-test-institutions', 'modules/class-wpcpm-institution-agreement', 'modules/class-wpcpm-institution-groups', 'modules/class-wpcpm-program-stats' ) as $class_file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $class_file . '.php';
}

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

// The suite fails by its checks, not by a fatal, while the class is not there: every call goes through these two.
$feed_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-partner-places-feed.php';

if ( is_file( $feed_file ) ) {
	require_once $feed_file;
}

/** The feed's answer built fresh, or an empty one while the class is not there. */
function built() {
	return class_exists( 'WPCPM_Partner_Places_Feed' ) ? WPCPM_Partner_Places_Feed::build() : array();
}

/** The route's answer, or a response that says nothing while the class is not there. */
function asked() {
	return class_exists( 'WPCPM_Partner_Places_Feed' ) ? WPCPM_Partner_Places_Feed::rest_places( new WP_REST_Request() ) : new WP_REST_Response( null, 0 );
}

/** A constant of the feed's, or null while the class is not there. */
function feed_const( $name ) {
	return defined( 'WPCPM_Partner_Places_Feed::' . $name ) ? constant( 'WPCPM_Partner_Places_Feed::' . $name ) : null;
}

/** The places of an answer, or an empty list. */
function places( $answer ) {
	return isset( $answer['places'] ) && is_array( $answer['places'] ) ? $answer['places'] : array();
}

/** An invented record ID: of Airtable's shape, and of the shape the fixtures check takes for invented. */
function rec( $n ) {
	return sprintf( 'recEXAMPLE%07d', $n );
}

/** The key the feed is to give a school: the first 16 hex characters of the HMAC of its record ID. */
function key_of( $record_id ) {
	return substr( hash_hmac( 'sha256', $record_id, wp_salt( 'auth' ) ), 0, 16 );
}

/** Whether the site keeps the record of students and mentors. */
function set_on_site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on );
}

/**
 * The institutions index as the site holds it, with these rows.
 *
 * @param array $rows Record ID => what the row holds beside an empty row.
 */
function set_schools( array $rows ) {
	$held = array();

	foreach ( $rows as $record_id => $row ) {
		$held[ $record_id ] = is_array( $row ) ? array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $record_id ), $row ) : $row;
	}

	$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array(
		'v'    => WPCPM_Institutions_Index::VERSION,
		'read' => 1,
		'rows' => $held,
	);
}

/** A confirmed school. */
function school( $name, $city = '', $country = '', $website = '' ) {
	return array(
		'name'         => $name,
		'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
		'city'         => $city,
		'country_name' => $country,
		'website'      => $website,
	);
}

echo "=== The route ===\n";

if ( class_exists( 'WPCPM_Partner_Places_Feed' ) ) {
	WPCPM_Partner_Places_Feed::init();
	WPCPM_Partner_Places_Feed::register_route();
}

ck(
	'init() hooks register_route to rest_api_init',
	isset( $GLOBALS['actions']['rest_api_init'] ) && in_array( array( 'WPCPM_Partner_Places_Feed', 'register_route' ), $GLOBALS['actions']['rest_api_init'], true ),
	true
);

$route = isset( $GLOBALS['routes']['wpcpm/v1']['/partner-places'] ) ? $GLOBALS['routes']['wpcpm/v1']['/partner-places'] : array( 'methods' => null, 'permission_callback' => null, 'callback' => null );

ck(
	'the route is /partner-places, public, GET only, and takes no argument',
	array( feed_const( 'ROUTE' ), $route['methods'], $route['permission_callback'], $route['callback'], isset( $route['args'] ) ),
	array( '/partner-places', 'GET', '__return_true', array( 'WPCPM_Partner_Places_Feed', 'rest_places' ), false )
);

echo "\n=== build(): the schools the map draws ===\n";

$GLOBALS['coords'] = array(
	'madrid|spain'  => array( 'city' => 'Madrid', 'lat' => 40.4168, 'lng' => -3.7038 ),
	// As a list a filter hands over can hold them: the answer gives numbers all the same.
	'krakow|poland' => array( 'city' => 'Krakow', 'lat' => '50.0647', 'lng' => '19.945' ),
	// Half a place is no place.
	'porto|portugal' => array( 'city' => 'Porto', 'lat' => 41.1579 ),
);

set_schools(
	array(
		rec( 1 )  => school( 'Example University', 'Madrid', 'Spain', 'https://university.example.org/' ),
		rec( 2 )  => school( 'Example College ', 'KRAKOW, Lesser Poland', 'Poland', 'http://college.example.org/about?lang=en' ),
		rec( 3 )  => school( 'Example Institute', 'Nowhereville', 'Spain' ),
		rec( 4 )  => array_merge( school( 'Example Lead School', 'Madrid', 'Spain' ), array( 'stage' => 'Lead' ) ),
		rec( 5 )  => array_merge( school( 'Example Waiting School', 'Madrid', 'Spain' ), array( 'stage' => 'Agreement Sent' ) ),
		rec( 6 )  => array_merge( school( 'Example Stageless School', 'Madrid', 'Spain' ), array( 'stage' => '' ) ),
		rec( 7 )  => school( 'TEST - Example School', 'Madrid', 'Spain', 'https://test.example.org/' ),
		rec( 8 )  => school( '', 'Madrid', 'Spain' ),
		rec( 9 )  => 'not a row',
		rec( 10 ) => school( 'Example Academy', 'Porto', 'Portugal' ),
	)
);

set_on_site( false );
$off = built();

ck( 'while the site does not keep the record: the two keys, and no place', array( array_keys( $off ), places( $off ) ), array( array( 'generated', 'places' ), array() ) );

set_on_site( true );
$answer = built();
$json   = (string) json_encode( $answer );

ck( 'the answer holds when it was built, in UTC, and the places', array( array_keys( $answer ), 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', isset( $answer['generated'] ) ? (string) $answer['generated'] : '' ) ), array( array( 'generated', 'places' ), true ) );

ck(
	'only the confirmed schools are listed: one at another stage or at none is left out',
	array_values( array_intersect( array( 'Example Lead School', 'Example Waiting School', 'Example Stageless School' ), array_column( places( $answer ), 'name' ) ) ),
	array()
);
ck( 'a test school is left out, confirmed or not', in_array( 'TEST - Example School', array_column( places( $answer ), 'name' ), true ), false );
ck(
	'the places are the four confirmed schools that have a name, each with its seven keys, a school without coordinates listed with null for both',
	places( $answer ),
	array(
		array(
			'key'     => key_of( rec( 10 ) ),
			'name'    => 'Example Academy',
			'city'    => 'Porto',
			'country' => 'Portugal',
			'website' => '',
			'lat'     => null,
			'lng'     => null,
		),
		array(
			'key'     => key_of( rec( 2 ) ),
			'name'    => 'Example College',
			'city'    => 'KRAKOW, Lesser Poland',
			'country' => 'Poland',
			'website' => 'http://college.example.org/about?lang=en',
			'lat'     => 50.0647,
			'lng'     => 19.945,
		),
		array(
			'key'     => key_of( rec( 3 ) ),
			'name'    => 'Example Institute',
			'city'    => 'Nowhereville',
			'country' => 'Spain',
			'website' => '',
			'lat'     => null,
			'lng'     => null,
		),
		array(
			'key'     => key_of( rec( 1 ) ),
			'name'    => 'Example University',
			'city'    => 'Madrid',
			'country' => 'Spain',
			'website' => 'https://university.example.org/',
			'lat'     => 40.4168,
			'lng'     => -3.7038,
		),
	)
);
ck( 'no record ID is anywhere in the encoded answer', preg_match_all( '/rec[A-Za-z0-9]{14}/', $json ), 0 );
ck( 'nor the stage, nor the word of a school that is left out', preg_match( '/Confirmed|Lead|Agreement Sent|TEST|test\.example/', $json ), 0 );

echo "\n=== build(): the key ===\n";

$keys = array_column( places( $answer ), 'key' );

ck( 'a key is 16 hex characters', array_values( array_filter( $keys, static function ( $key ) { return 1 !== preg_match( '/^[0-9a-f]{16}$/', (string) $key ); } ) ), array() );
ck( 'each school has a key of its own', array( count( $keys ), count( array_unique( $keys ) ) ), array( 4, 4 ) );
ck( 'a school keeps its key from one build to the next', array_column( places( built() ), 'key' ), $keys );

$GLOBALS['salt'] = 'another site\'s auth salt';
$other_site      = array_column( places( built() ), 'key' );
$GLOBALS['salt'] = 'the stand-in site\'s auth salt';

ck( 'the key is made with the site\'s salt: under another salt every key is another', array( count( $other_site ), array_values( array_intersect( $keys, $other_site ) ) ), array( 4, array() ) );

echo "\n=== build(): every private field stays out ===\n";

$walk_id     = rec( 20 );
$walk_tail   = ' "&<b>\'';
$walk_public = array( 'record_id', 'name', 'stage', 'country_name', 'city', 'website' );
$walk_fields = array();

// A sentinel in every key the feed does not publish, built from the key's own default: the agreement one per inner
// key, and a flag, which holds no words, is turned on instead.
foreach ( WPCPM_Institutions_Index::empty_row() as $key => $default ) {
	if ( in_array( $key, $walk_public, true ) ) {
		continue;
	}

	$mark = 'PlaceWalk-' . $key;

	if ( is_bool( $default ) ) {
		$walk_fields[ $key ] = true;
	} elseif ( is_array( $default ) ) {
		$walk_fields[ $key ] = array();

		foreach ( $default as $inner => $inner_default ) {
			$walk_fields[ $key ][ $inner ] = is_bool( $inner_default ) ? true : $mark . '-' . $inner . $walk_tail;
		}
	} else {
		$walk_fields[ $key ] = $mark . $walk_tail;
	}
}

// Keys an index row does not hold today, which a later one might: a note, and how many students the school has.
$walk_fields['notes']    = 'PlaceWalk-notes' . $walk_tail;
$walk_fields['students'] = 4711;

set_schools( array( $walk_id => array_merge( school( 'Example "Walk" & <b>School</b>', 'Madrid', 'Spain', 'https://walk.example.org/?a=b&c=d' ), $walk_fields ) ) );

/**
 * Every sentinel's head a value holds, however deep: the words before the special characters, which an escape or
 * an encoding of the tail cannot hide.
 *
 * @param mixed $value A field's value.
 * @return string[]
 */
function walk_marks( $value ) {
	if ( is_array( $value ) ) {
		return array_merge( array(), ...array_map( 'walk_marks', array_values( $value ) ) );
	}

	return is_string( $value ) && 0 === strpos( $value, 'PlaceWalk-' ) ? array( substr( $value, 0, strpos( $value, ' ' ) ) ) : array();
}

// The count is looked for as the number the encoding writes, which no key of hex characters can hold.
$walk_marks   = array_merge( walk_marks( $walk_fields ), array( $walk_id, ':4711' ) );
$walk_planted = (string) json_encode( WPCPM_Institutions_Index::row( $walk_id ) );

ck(
	'the walk plants a sentinel in every private field of the row, the contact and the address among them, and the index keeps each one',
	array( count( $walk_marks ) > 10, in_array( 'PlaceWalk-contact_person', $walk_marks, true ), in_array( 'PlaceWalk-contact_email', $walk_marks, true ), array_values( array_filter( $walk_marks, static function ( $mark ) use ( $walk_planted ) { return false === strpos( $walk_planted, $mark ); } ) ) ),
	array( true, true, true, array() )
);

$walk_answer = built();
$walk_json   = (string) json_encode( $walk_answer );

ck(
	'no private field reaches the answer, the row\'s record ID included',
	array_values( array_filter( $walk_marks, static function ( $mark ) use ( $walk_json ) { return false !== strpos( $walk_json, $mark ); } ) ),
	array()
);
ck(
	'the public fields reach it as the index holds them, special characters and all: the feed is data, escaped by its reader',
	places( $walk_answer ),
	array(
		array(
			'key'     => key_of( $walk_id ),
			'name'    => 'Example "Walk" & <b>School</b>',
			'city'    => 'Madrid',
			'country' => 'Spain',
			'website' => 'https://walk.example.org/?a=b&c=d',
			'lat'     => 40.4168,
			'lng'     => -3.7038,
		),
	)
);

echo "\n=== build(): the website ===\n";

$sites = array(
	'https://school.example.org/'       => 'https://school.example.org/',
	'http://school.example.org/a b'     => 'http://school.example.org/a%20b',
	'  https://school.example.org/x  '  => 'https://school.example.org/x',
	'HTTPS://school.example.org/'       => 'https://school.example.org/',
	'school.example.org'                => 'http://school.example.org', // What core makes of an address with no scheme.
	'ftp://school.example.org/file'     => '',
	'mailto:office@example.org'         => '',
	'javascript:alert(1)'               => '',
	'/about'                            => '',
	'#top'                              => '',
	''                                  => '',
);
$site_rows = array();
$n         = 30;

foreach ( array_keys( $sites ) as $typed ) {
	$site_rows[ rec( $n ) ] = school( sprintf( 'Example Site School %02d', $n ), 'Madrid', 'Spain', $typed );
	++$n;
}

// And a website that is no text at all.
$site_rows[ rec( $n ) ] = array_merge( school( sprintf( 'Example Site School %02d', $n ), 'Madrid', 'Spain' ), array( 'website' => array( 'https://school.example.org/' ) ) );

set_schools( $site_rows );

ck(
	'a website is given only as an http or https address, as esc_url_raw() leaves it; anything else is ""',
	array_column( places( built() ), 'website' ),
	array_merge( array_values( $sites ), array( '' ) )
);

echo "\n=== build(): the order ===\n";

// Plain byte order lists 'Z' before 'a'; two schools of one name are told apart by their keys.
$ordered = array(
	rec( 50 ) => school( 'example Zebra School', 'Madrid', 'Spain' ),
	rec( 51 ) => school( 'Example Twin School', 'Madrid', 'Spain' ),
	rec( 52 ) => school( 'Example Twin School', 'Krakow', 'Poland' ),
	rec( 53 ) => school( 'example apple School', 'Madrid', 'Spain' ),
	rec( 54 ) => school( 'Example Mango School', 'Madrid', 'Spain' ),
);
$twins   = array( key_of( rec( 51 ) ), key_of( rec( 52 ) ) );
sort( $twins, SORT_STRING );

set_schools( $ordered );
$forward = places( built() );

set_schools( array_reverse( $ordered, true ) );
$backward = places( built() );

ck(
	'by name, whatever the case, then by key',
	array( array_column( $forward, 'name' ), array( isset( $forward[2]['key'] ) ? $forward[2]['key'] : null, isset( $forward[3]['key'] ) ? $forward[3]['key'] : null ) ),
	array( array( 'example apple School', 'Example Mango School', 'Example Twin School', 'Example Twin School', 'example Zebra School' ), $twins )
);
ck( 'two builds of the same schools are byte for byte the same, in whatever order the index holds them', array( count( $forward ), json_encode( $backward ) ), array( 5, json_encode( $forward ) ) );

echo "\n=== build(): departments, one place for each institution and city ===\n";

/** The key of a place of an institution with parts: its key, a line feed and the city's key. */
function part_key( $institution, $city_key ) {
	return substr( hash_hmac( 'sha256', $institution . "\n" . $city_key, wp_salt( 'auth' ) ), 0, 16 );
}
/** A confirmed school that is part of an institution. */
function department( $name, $city, $website, $part_of, $confirmed_on = '' ) {
	return array_merge( school( $name, $city, 'Exampleland', $website ), array( 'part_of' => $part_of, 'confirmed_on' => $confirmed_on ) );
}

$kept_coords       = $GLOBALS['coords'];
$GLOBALS['coords'] = array();
foreach ( array( 'Zero', 'One', 'Two', 'Three', 'Four', 'Five' ) as $n => $city ) {
	$GLOBALS['coords'][ strtolower( $city ) . '|exampleland' ] = array( 'city' => $city, 'lat' => (float) $n, 'lng' => (float) $n );
}

$departments = array(
	rec( 70 ) => school( 'Example College', 'Zero', 'Exampleland', 'https://college.example.org/' ),
	rec( 71 ) => department( 'Example City College, Arts', 'One', 'https://arts.example.org/', 'name:Example City College', '2026-05-01' ),
	rec( 72 ) => department( 'Example City College, Science', 'ONE, Example Region', 'https://science.example.org/', 'name:example city  COLLEGE', '2026-03-01' ),
	rec( 73 ) => school( 'Example North University', 'Two', 'Exampleland', 'https://north.example.org/' ),
	rec( 74 ) => department( 'Example North University, Law', 'Three', 'https://law.example.org/', rec( 73 ), '2026-01-01' ),
	rec( 75 ) => department( 'TEST Example Department', 'Four', 'https://test.example.org/', rec( 73 ) ),
	rec( 76 ) => department( 'TEST Example West Institute, Trial', 'Five', 'https://west.example.org/', 'name:Example West Institute' ),
	rec( 77 ) => array_merge( department( 'Example West Institute, Talks', 'Five', 'https://talks.example.org/', 'name:Example West Institute' ), array( 'stage' => 'Info Sent' ) ),
);
$standing    = $departments;
foreach ( $standing as $id => $row ) {
	$standing[ $id ]['part_of'] = '';
}

set_schools( $standing );
WPCPM_Institution_Groups::forget();
$before = array_column( places( built() ), null, 'name' );

set_schools( $departments );
WPCPM_Institution_Groups::forget();
$grouped = places( built() );
$north   = array( part_key( rec( 73 ), 'two|exampleland' ) => 'Two', part_key( rec( 73 ), 'three|exampleland' ) => 'Three' );
ksort( $north, SORT_STRING );

ck(
	'four places for eight records: an institution once a city, under its name; a test department and a record before Confirmed add none',
	array_map( static function ( $place ) { return array( $place['name'], $place['city'] ); }, $grouped ),
	array( array( 'Example City College', 'ONE, Example Region' ), array( 'Example College', 'Zero' ), array( 'Example North University', array_values( $north )[0] ), array( 'Example North University', array_values( $north )[1] ) )
);
ck( 'a school that stands alone is the place it was, byte for byte, its key the same', json_encode( $grouped[1] ), json_encode( $before['Example College'] ) );
ck( 'and its key is still made of its record ID alone', $grouped[1]['key'], key_of( rec( 70 ) ) );
ck( 'an institution with parts has a key for each city: its key, a line feed and the city\'s key, never a record ID', array( $grouped[0]['key'], array( $grouped[2]['key'], $grouped[3]['key'] ) ), array( part_key( 'name:example city college', 'one|exampleland' ), array_keys( $north ) ) );
ck( 'an institution that is a kept name takes the website of its record confirmed first', $grouped[0]['website'], 'https://science.example.org/' );
ck( 'an institution with a record takes that record\'s website, in each of its cities', array( $grouped[2]['website'], $grouped[3]['website'] ), array( 'https://north.example.org/', 'https://north.example.org/' ) );
ck( 'each place has its own coordinates', array( array( $grouped[0]['lat'], $grouped[0]['lng'] ), array( $grouped[2]['lat'] + $grouped[3]['lat'] ) ), array( array( 1.0, 1.0 ), array( 5.0 ) ) );
ck( 'no place in the test department\'s city or the unconfirmed record\'s, and no name of theirs anywhere', array( array_values( array_intersect( array_column( $grouped, 'city' ), array( 'Four', 'Five' ) ) ), false === strpos( json_encode( $grouped ), 'West' ), false === strpos( json_encode( $grouped ), 'TEST' ) ), array( array(), true, true ) );
ck( 'a place holds the seven keys it held, and nothing says what is part of what', array( array_values( array_unique( array_map( static function ( $place ) { return implode( ',', array_keys( $place ) ); }, $grouped ) ) ), false === strpos( json_encode( $grouped ), 'part_of' ), false === strpos( json_encode( $grouped ), 'recEXAMPLE' ) ), array( array( 'key,name,city,country,website,lat,lng' ), true, true ) );

set_schools( array_reverse( $departments, true ) );
WPCPM_Institution_Groups::forget();
ck( 'the same places in whatever order the index holds the records', json_encode( places( built() ) ), json_encode( $grouped ) );

// An institution whose only other record is a test stands as it stood.
$only_test = $standing;
$only_test[ rec( 75 ) ]['part_of'] = rec( 73 );
set_schools( $only_test );
WPCPM_Institution_Groups::forget();
ck( 'an institution whose only department is a test is the place it was, its key the same', json_encode( array_column( places( built() ), null, 'name' )['Example North University'] ), json_encode( $before['Example North University'] ) );

// One confirmed department of a kept name: the place is the institution's.
$one_kept = $standing;
$one_kept[ rec( 71 ) ]['part_of'] = 'name:Example City College';
set_schools( $one_kept );
WPCPM_Institution_Groups::forget();
$one_kept = array_column( places( built() ), null, 'name' );
ck( 'one confirmed department of a kept name is a place under the institution\'s name, with the department\'s website', array( isset( $one_kept['Example City College, Arts'] ), $one_kept['Example City College']['key'] ?? null, $one_kept['Example City College']['website'] ?? null, isset( $one_kept['Example City College, Science'] ) ), array( false, part_key( 'name:example city college', 'one|exampleland' ), 'https://arts.example.org/', true ) );

// The institution's own record is still in talks: its confirmed department shows under its name.
$in_talks = $departments;
$in_talks[ rec( 73 ) ]['stage']   = 'Info Sent';
$in_talks[ rec( 73 ) ]['website'] = '';
set_schools( $in_talks );
WPCPM_Institution_Groups::forget();
$in_talks = array_values( array_filter( places( built() ), static function ( $place ) { return 'Example North University' === $place['name']; } ) );
ck( 'an institution still in talks shows where its confirmed department is, under its own name; with no website of its own, the department\'s', array( count( $in_talks ), $in_talks[0]['city'] ?? null, $in_talks[0]['key'] ?? null, $in_talks[0]['website'] ?? null ), array( 1, 'Three', part_key( rec( 73 ), 'three|exampleland' ), 'https://law.example.org/' ) );

// A stored value that makes no sense: the record stands alone.
$senseless = $standing;
$senseless[ rec( 74 ) ]['part_of'] = 'recZZZZZZZZZZZZZZ';
$senseless[ rec( 71 ) ]['part_of'] = rec( 71 );
$senseless[ rec( 72 ) ]['part_of'] = array( 'name:Example City College' );
set_schools( $senseless );
WPCPM_Institution_Groups::forget();
ck( 'a stored value that makes no sense leaves every place as it was', json_encode( places( built() ) ), json_encode( array_values( $before ) ) );

// Two departments with no city on record are one place with no coordinates.
$no_city = $standing;
$no_city[ rec( 71 ) ] = department( 'Example City College, Arts', '', '', 'name:Example City College' );
$no_city[ rec( 72 ) ] = department( 'Example City College, Science', '', '', 'name:Example City College' );
set_schools( $no_city );
WPCPM_Institution_Groups::forget();
$no_city = array_values( array_filter( places( built() ), static function ( $place ) { return 'Example City College' === $place['name']; } ) );
ck( 'two departments with no city on record are one place, with no coordinates and no website', array( count( $no_city ), $no_city[0]['city'] ?? null, array_key_exists( 'lat', $no_city[0] ?? array() ) ? $no_city[0]['lat'] : 'missing', $no_city[0]['website'] ?? null ), array( 1, '', null, '' ) );

$GLOBALS['coords'] = $kept_coords;
WPCPM_Institution_Groups::forget();

echo "\n=== caching ===\n";

$GLOBALS['transients']    = array();
$GLOBALS['transient_ttl'] = array();
$GLOBALS['buckets']       = array();
$GLOBALS['ip_hash']       = 'cache-address';

set_schools( array( rec( 60 ) => school( 'Example Cache School', 'Madrid', 'Spain' ) ) );

$first     = asked();
$transient = (string) feed_const( 'TRANSIENT' );
$ttl       = isset( $GLOBALS['transient_ttl'][ $transient ] ) ? $GLOBALS['transient_ttl'][ $transient ] : null;
$kept      = get_transient( $transient );

ck(
	'the first answer is built, and kept for fifteen minutes under the feed\'s transient',
	array( $first->get_status(), array_column( places( $first->get_data() ), 'name' ), $transient, $ttl, $kept === $first->get_data() ),
	array( 200, array( 'Example Cache School' ), 'wpcpm_partner_places_feed', 15 * MINUTE_IN_SECONDS, true )
);

// A sentinel written straight into the transient: if the next call answers it back, that call read the kept answer
// rather than building one again.
set_transient(
	$transient,
	array(
		'generated' => 'SENTINEL',
		'places'    => array(),
	),
	900
);

ck( 'a kept answer is given back without a build', asked()->get_data(), array( 'generated' => 'SENTINEL', 'places' => array() ) );

echo "\n=== the ceiling ===\n";

$GLOBALS['transients']    = array();
$GLOBALS['transient_ttl'] = array();
$GLOBALS['buckets']       = array();
$GLOBALS['ip_hash']       = 'ceiling-address';

$statuses = array();

for ( $i = 0; $i < 60; $i++ ) {
	$statuses[] = asked()->get_status();
}

// Nothing kept: a refused request that built an answer all the same would keep one here.
$GLOBALS['transients'] = array();
$refused               = asked();

ck(
	'the sixty-first request from one address in an hour is refused with 429, before anything is read',
	array(
		array_unique( $statuses ),
		$refused->get_status(),
		$refused->get_data(),
		$refused->get_headers(),
		$GLOBALS['transients'],
		$GLOBALS['buckets'],
	),
	array(
		array( 200 ),
		429,
		array(
			'code'    => 'wpcpm_feed_busy',
			'message' => 'Too many requests. Try again in an hour.',
		),
		array(),
		array(),
		array( 'partner-places-feed:ceiling-address' => 60 ),
	)
);

$GLOBALS['ip_hash'] = 'a-different-address';

ck( "a different address is unaffected by the first address's ceiling", asked()->get_status(), 200 );

echo "\n=== the header ===\n";

$GLOBALS['transients']    = array();
$GLOBALS['transient_ttl'] = array();
$GLOBALS['buckets']       = array();
$GLOBALS['ip_hash']       = 'header-address';

ck( 'the header says public, max-age=900', asked()->get_headers(), array( 'Cache-Control' => 'public, max-age=900' ) );

echo "\n=== the way back: the setting turned off while an answer is kept ===\n";

$GLOBALS['transients']    = array();
$GLOBALS['transient_ttl'] = array();
$GLOBALS['buckets']       = array();
$GLOBALS['ip_hash']       = 'way-back-address';

set_on_site( true );
asked();
$kept_on = get_transient( $transient );

set_on_site( false );
$GLOBALS['order'] = array();
$way_back         = asked();
$way_back_order   = $GLOBALS['order'];

ck(
	'with the setting off the next call gives no place, though an answer with one was kept',
	array( array_column( places( $kept_on ), 'name' ), $way_back->get_status(), array_keys( (array) $way_back->get_data() ), places( $way_back->get_data() ) ),
	array( array( 'Example Cache School' ), 200, array( 'generated', 'places' ), array() )
);
ck(
	'the kept answer is gone, and nothing is kept in its place',
	array( array_key_exists( $transient, $GLOBALS['transients'] ), in_array( 'transient saved', $way_back_order, true ) ),
	array( false, false )
);
ck( 'and the header says no-store', $way_back->get_headers(), array( 'Cache-Control' => 'no-store' ) );

set_schools( array( rec( 61 ) => school( 'Example Return School', 'Madrid', 'Spain' ) ) );
set_on_site( true );
$returned = asked();

ck(
	'on site again the next call builds fresh, keeps the answer for fifteen minutes, and says public, max-age=900',
	array( array_column( places( $returned->get_data() ), 'name' ), get_transient( $transient ) === $returned->get_data(), $GLOBALS['transient_ttl'][ $transient ], $returned->get_headers() ),
	array( array( 'Example Return School' ), true, 900, array( 'Cache-Control' => 'public, max-age=900' ) )
);

$first_asked = array();
$at_ceiling  = array();

foreach ( array( 'on' => true, 'off' => false ) as $mode => $on ) {
	set_on_site( $on );

	$GLOBALS['ip_hash']    = 'order-address-' . $mode;
	$GLOBALS['order']      = array();
	asked();
	$first_asked[ $mode ] = isset( $GLOBALS['order'][0] ) ? $GLOBALS['order'][0] : null;

	// At the ceiling, with an answer kept: the refusal asks nothing else and leaves the kept answer where it is.
	$GLOBALS['buckets'][ 'partner-places-feed:order-address-' . $mode ] = 60;
	set_transient( $transient, array( 'generated' => 'SENTINEL', 'places' => array() ), 900 );
	$GLOBALS['order']    = array();
	$over                = asked();
	$at_ceiling[ $mode ] = array( $over->get_status(), $GLOBALS['order'], array_key_exists( $transient, $GLOBALS['transients'] ) );
}

ck( 'the ceiling is claimed before anything else is asked, whether or not the site keeps the record', $first_asked, array( 'on' => 'ceiling', 'off' => 'ceiling' ) );
ck(
	'and a request over it is refused having asked nothing else, the kept answer left where it is, in both modes',
	$at_ceiling,
	array( 'on' => array( 429, array( 'ceiling' ), true ), 'off' => array( 429, array( 'ceiling' ), true ) )
);

printf( "\n%s (%d checks)\n", $fails ? "$fails FAILED" : 'ALL PASS', (int) $total );
exit( $fails ? 1 : 0 );
