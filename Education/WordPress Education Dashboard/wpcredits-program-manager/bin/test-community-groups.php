<?php
/**
 * The reader of the WordPress groups (`WPCPM_Community_Groups`).
 *
 * What is pinned here and why:
 *
 * - **Switched off it does nothing**, as the events' reader, whose booked task it shares.
 * - **It asks once a day**, after the file is made anew at night, and again at the next turn when a try failed.
 * - **Of a group only eight things are kept.** The file also names the people who lead a group: nothing of them may reach
 *   the database.
 * - **What comes back is a stranger's**: one wrong group is left out, and a file with many wrong ones, with far fewer groups
 *   or with other places than before, or that nobody has made anew for a week, is no good answer.
 * - **No good answer changes nothing**, here and for the events, and a list older than seven days is not shown.
 * - **A group that moves from Meetup.com to WordPress.org is one group**, with the WordPress.org address.
 *
 * Nothing here asks the network: the request is a stub that hands back invented answers (bin/stubs/community-events.php).
 *
 * Run from the plugin root:  php bin/test-community-groups.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'WPCPM_VERSION', '0.0.0' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require_once __DIR__ . '/stubs/community-events.php';

class WP_Error {
	public $code;
	public function __construct( $code = '' ) { $this->code = $code; }
}

$GLOBALS['hooks'] = array();

function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function add_action( $hook, $call, $priority = 10 ) { $GLOBALS['hooks'][ $hook ][] = array( $call, $priority ); }
function get_option( $name, $default = false ) { return $GLOBALS['cached'][ $name ] ?? $GLOBALS['opts'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['opts'][ $name ] = $value; $GLOBALS['autoload'][ $name ] = $autoload; unset( $GLOBALS['cached'][ $name ] ); return true; }
function wp_cache_delete( $name, $group = '' ) { unset( $GLOBALS['cached'][ $name ] ); return true; }
function maybe_unserialize( $value ) { return is_string( $value ) && 0 === strpos( $value, 'a:' ) ? unserialize( $value ) : $value; }
$GLOBALS['wpdb'] = new class() {
	public $options = 'wp_options';
	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
	public function get_var( $asked ) {
		$name = $asked[1][0];
		if ( 'wpcpm_settings' === $name ) { return serialize( array( 'community_events_enabled' => WPCPM_Settings::$stored ) ); }
		return isset( $GLOBALS['opts'][ $name ] ) ? serialize( $GLOBALS['opts'][ $name ] ) : null;
	}
};
function delete_option( $name ) { unset( $GLOBALS['opts'][ $name ] ); return true; }
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ]['at'] ?? false; }
function wp_schedule_event( $at, $every, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => $at, 'every' => $every ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); return 1; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) ); }
function remove_accents( $text ) { return strtr( $text, array( 'ô' => 'o', 'ã' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ü' => 'u' ) ); }
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['asked'][] = array( $url, $args );
	if ( 0 === strpos( $url, 'https://central.wordcamp.org/' ) ) { return $GLOBALS['events'] ?? array( 200, '[]' ); }
	if ( 0 === strpos( $url, 'https://api.wordpress.org/' ) ) { return $GLOBALS['events'] ?? array( 200, ce_answer( array( ce_event( array( 'start' => NOW + 90000 ) ) ) ) ); }
	if ( $GLOBALS['during'] ) { $during = $GLOBALS['during']; $GLOBALS['during'] = null; $during(); }
	return $GLOBALS['dashboard'];
}
function wp_remote_retrieve_response_code( $response ) { return is_array( $response ) ? $response[0] : ''; }
function wp_remote_retrieve_body( $response ) { return is_array( $response ) ? $response[1] : ''; }

class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	/** What this request knows, and what the database holds. */
	public static $on     = true;
	public static $stored = true;
	public static function get_value( $name, $default = null ) { return 'community_events_enabled' === $name ? self::$on : $default; }
}
class WPCPM_Institutions_Index {
	public static function rows() { return array( 'recA' => array( 'country_name' => 'Poland', 'city' => 'Example City' ) ); }
}
class WPCPM_Roster_Index {
	public static function current_counts( array $ids ): array { return array( 'recA' => 3 ); }
}
/** The places of the public stats page; its key is the real one's. */
class WPCPM_Program_Stats {
	public static $coords = array();
	public static function coords(): array { return self::$coords; }
	public static function city_key( $city, $country ): string { return '' === trim( (string) $city ) || '' === trim( (string) $country ) ? '' : strtolower( remove_accents( trim( $city ) . '|' . trim( $country ) ) ); }
}

/** Another list of cities, as a new request would read it. */
function cities( array $coords ): void {
	WPCPM_Program_Stats::$coords = $coords;
	$read = new ReflectionProperty( 'WPCPM_Community_Events_List', 'cities' );
	if ( PHP_VERSION_ID < 80100 ) { $read->setAccessible( true ); }
	$read->setValue( null, null );
}

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

if ( ! is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-groups.php' ) ) {
	echo "FAIL the class WPCPM_Community_Groups is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-list.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-groups.php';

/** 15 January 2027, 08:00 UTC. */
const NOW    = 1800000000;
const SOURCE = 'https://wordpress.github.io/wp-events-dashboard/dashboard-report.json';

/** Start again: nothing kept, nothing booked, nothing asked, the clock at NOW. */
function fresh( $answer = null ) {
	$GLOBALS['opts']     = array();
	$GLOBALS['autoload'] = array();
	$GLOBALS['cached']   = array();
	$GLOBALS['cron']     = array();
	$GLOBALS['asked']    = array();
	$GLOBALS['during']   = null;
	$GLOBALS['events']   = null;
	$GLOBALS['dashboard']   = is_array( $answer ) || $answer instanceof WP_Error ? $answer : array( 200, $answer ?? cg_answer( array( cg_group() ) ) );
	WPCPM_Settings::$on           = true;
	WPCPM_Settings::$stored       = true;
	cities( array() );
	WPCPM_Community_Events::set_clock( NOW );
}
/** The groups kept of one answer, after one reading. */
function kept_of( array $groups, array $map = array() ) {
	$coords = WPCPM_Program_Stats::$coords;
	fresh( cg_answer( $groups, $map ) );
	cities( $coords );
	WPCPM_Community_Groups::run();
	return WPCPM_Community_Groups::groups();
}
/** The same, beside twenty good ones, so that one wrong group does not make the whole answer a wrong one. */
function beside( array $groups ) {
	$good = array();
	foreach ( range( 1, 20 ) as $n ) {
		$good[] = cg_group( 'Good group ' . $n, '2027-01-10', array( 'city' => 'Town ' . $n, 'at' => array( 40.0 + $n, 10.0 ) ) );
	}
	$kept = kept_of( array_merge( $good, $groups ) );
	return null === $kept ? null : array_values( array_filter( $kept, static function ( $group ) { return 0 !== strpos( (string) json_encode( $group['name'] ), '"Good group' ); } ) );
}
function names_of( $groups ) { return null === $groups ? null : array_column( $groups, 'name' ); }
/** What another reading in twelve hours makes of an answer. */
function read_again( $answer, int $after = 86400 ) {
	WPCPM_Community_Events::set_clock( NOW + $after );
	$GLOBALS['dashboard'] = $answer;
	WPCPM_Community_Groups::run();
}

echo "=== The switch and the task ===\n";

fresh();
WPCPM_Settings::$on = false;
WPCPM_Community_Groups::run();
ck( 'switched off: nobody is asked, nothing is kept', array( $GLOBALS['asked'], $GLOBALS['opts'] ), array( array(), array() ) );

fresh();
WPCPM_Community_Groups::init();
ck( 'the reading hangs on the events\' booked task, after the events have been read and written', $GLOBALS['hooks'], array( WPCPM_Community_Events::HOOK => array( array( array( 'WPCPM_Community_Groups', 'run' ), 20 ) ) ) );

fresh();
WPCPM_Community_Groups::run();
ck( 'one question, for the whole file, with nothing in its address', array_column( $GLOBALS['asked'], 0 ), array( SOURCE ) );
$args = $GLOBALS['asked'][0][1];
ck( 'with a limit on the time and on the size, no way to another address, and a plain name', $args, array( 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 1048576, 'user-agent' => 'WPCreditsProgramManager/0.0.0' ) );
ck( 'what is kept is one option that is not loaded with every page', $GLOBALS['autoload'], array( WPCPM_Community_Groups::OPTION => false ) );

fresh();
WPCPM_Community_Events::schedule();
WPCPM_Community_Events::run();
WPCPM_Community_Groups::run();
ck( 'the groups have an option of their own beside the events\'', array_keys( $GLOBALS['opts'] ), array( WPCPM_Community_Events::OPTION, WPCPM_Community_Groups::OPTION ) );
WPCPM_Settings::$on = false;
WPCPM_Community_Events::schedule();
ck( 'switched off again: both go', $GLOBALS['opts'], array() );

fresh();
$GLOBALS['during'] = static function () { WPCPM_Community_Events::set_clock( NOW + 5 ); };
WPCPM_Community_Groups::run();
ck( 'the time of a reading is the one when its answer was there', WPCPM_Community_Groups::record( NOW )['at'], NOW + 5 );

fresh();
$GLOBALS['during'] = static function () { WPCPM_Settings::$stored = false; }; // Another request saves the switch; this one still has it on.
WPCPM_Community_Groups::run();
ck( 'switched off while the answer comes in: nothing is written', $GLOBALS['opts'], array() );

echo "=== Once a day ===\n";

$asked_at = static function ( array $hours ): array {
	$asked = array();
	foreach ( $hours as $hour ) {
		$GLOBALS['asked'] = array();
		WPCPM_Community_Events::set_clock( NOW + (int) ( $hour * 3600 ) );
		WPCPM_Community_Groups::run();
		$asked[] = count( $GLOBALS['asked'] );
	}
	return $asked;
};
fresh();
ck( 'read at 08:00 UTC it is not read again at 20:00, nor just before 04:00, and it is at 04:00', $asked_at( array( 0, 12, 19.99, 20, 21 ) ), array( 1, 0, 0, 1, 0 ) );
fresh( array( 500, '' ) );
ck( 'a try that failed is made again at the next turn', $asked_at( array( 0, 12 ) ), array( 1, 1 ) );

echo "=== What is kept of a group ===\n";

$one = kept_of( array( cg_group( 'Example City WordPress Meetup', '2027-01-10', array( 'url' => 'https://www.meetup.com/example-city/', 'at' => array( 52.25, 21.125 ) ) ) ) );
ck( 'its name, city, country, address, last day and place, and nothing else', $one, array( array(
	'name'    => 'Example City WordPress Meetup',
	'url'     => 'https://www.meetup.com/example-city/',
	'service' => 'meetup',
	'city'    => 'Example City',
	'country' => 'PL',
	'last'    => '2027-01-10',
	'lat'     => 52.25,
	'lng'     => 21.125,
) ) );
kept_of( array( cg_group(), cg_moved( 'WordPress Other City', '2027-01-10', array( 'city' => 'Other City' ) ) ) );
$all = serialize( $GLOBALS['opts'] );
ck( 'of the people who lead it nothing is kept, nor how many members it has, nor its number', array_values( array_filter( array( 'Leader', 'leader', '98765', '4711', 'gp:', 'category', '2011-11-11' ), static function ( $word ) use ( $all ) { return false !== strpos( str_replace( 'example-4711', '', $all ), $word ); } ) ), array() );

$lands = kept_of( array_map( static function ( $land ) { return cg_group( "In $land", '2027-01-10', array( 'country' => $land, 'city' => "City of $land" ) ); }, array( 'Poland', 'USA', 'Hong Kong', 'DR Congo', 'Eswatini', 'NA', 'Indonesia · Online', 'Atlantis', '' ) ) );
ck( 'the countries the file writes in its own way are found; one the plugin does not know is none, and the group stays', array_column( $lands, 'country' ), array( 'PL', 'US', 'HK', 'CD', 'SZ', 'NA', 'ID', '', '' ) );

echo "=== Which groups ===\n";

ck( 'one that met 90 days ago is active, one that met a day earlier is not, nor one that never met', names_of( kept_of( array( cg_group( 'In October', '2026-10-17' ), cg_group( 'The day before', '2026-10-16' ), cg_group( 'Never', '' ) ) ) ), array( 'In October' ) );
ck( 'one that only met online in the last year is left out; one of both kinds, and one of no known kind, stay', names_of( kept_of( array(
	cg_group( 'Only online', '2027-01-10', array( 'inPerson365' => 0, 'online365' => 4 ) ),
	cg_group( 'Both', '2027-01-10', array( 'city' => 'Second City', 'inPerson365' => 1, 'online365' => 4 ) ),
	cg_group( 'Not known', '2027-01-10', array( 'city' => 'Third City', 'inPerson365' => 0, 'online365' => 0 ) ),
) ) ), array( 'Both', 'Not known' ) );
ck( 'one without a country and without a place has nobody it could be shown to, and is not kept; with one of the two it is', names_of( kept_of( array(
	cg_group( 'Somewhere', '2027-01-10', array( 'city' => 'Online', 'country' => 'Online', 'at' => null ) ),
	cg_group( 'On the map', '2027-01-10', array( 'country' => 'Atlantis' ) ),
	cg_group( 'In the country', '2027-01-10', array( 'city' => '', 'at' => null ) ),
) ) ), array( 'On the map', 'In the country' ) );
ck( 'one address is one group', count( kept_of( array( cg_group( 'Once', '2027-01-10', array( 'url' => 'https://www.meetup.com/one/' ) ), cg_group( 'Twice', '2027-01-10', array( 'url' => 'https://www.meetup.com/ONE' ) ) ) ) ), 1 );

$many = array();
foreach ( range( 1, 1003 ) as $n ) { $many[] = cg_group( "Group $n", in_array( $n, array( 2, 500, 900 ), true ) ? '2026-12-31' : '2027-01-10', array( 'city' => "City $n" ) ); }
$most = names_of( kept_of( $many ) );
ck( 'at most 1,000 are kept, those that met last', array( count( $most ), array_values( array_intersect( array( 'Group 1', 'Group 2', 'Group 500', 'Group 900', 'Group 1003' ), $most ) ) ), array( 1000, array( 'Group 1', 'Group 1003' ) ) );

echo "=== Where it is ===\n";

$places = static function ( $groups ) { return array_map( static function ( $group ) { return array( $group['lat'], $group['lng'] ); }, $groups ); };
ck( 'its point on the map of the file, whatever the map\'s size', array(
	$places( kept_of( array( cg_group( 'South', '2027-01-10', array( 'at' => array( -33.75, -70.5 ) ) ) ) ) ),
	$places( kept_of( array( cg_group( 'Small map', '2027-01-10', array( 'id' => 7 ) ) ), array( 'w' => 360, 'h' => 180, 'points' => array( array( 200.5, 40.25, 'x', 7 ) ) ) ) ),
), array( array( array( -33.75, -70.5 ) ), array( array( 49.75, 20.5 ) ) ) );
ck( 'no more digits than a city needs', $places( kept_of( array( cg_group( 'Long', '2027-01-10', array( 'id' => 7 ) ) ), array( 'points' => array( array( 558.333, 105.333, 'x', 7 ) ) ) ) ), array( array( 52.08, 21.0 ) ) );
cities( array( 'known city|poland' => array( 'lat' => 50.5, 'lng' => 19.5 ) ) );
$without = kept_of( array(
	cg_moved( 'WordPress Known', '2027-01-10', array( 'city' => 'Known City' ) ),
	cg_moved( 'WordPress Shared', '2027-01-10', array( 'city' => 'shared city' ) ),
	cg_group( 'Designers', '2026-12-01', array( 'city' => 'Shared City', 'at' => array( 54.0, 18.5 ) ) ),
	cg_moved( 'WordPress Nowhere', '2027-01-10', array( 'city' => 'Nowhere City' ) ),
	cg_group( 'The same city abroad', '2026-12-01', array( 'city' => 'Nowhere City', 'country' => 'Spain' ) ),
) );
ck( 'a group the map does not have: the site\'s own list of cities, then another group in that city and country, or no place', array_slice( array_column( $without, 'lat', 'name' ), 0, 4 ), array( 'WordPress Known' => 50.5, 'WordPress Shared' => 54.0, 'Designers' => 54.0, 'WordPress Nowhere' => null ) );
cities( array() );
$left = cg_group( 'Far', '2027-01-10', array( 'city' => 'Far City', 'at' => array( 10.0, 10.0 ) ) ); // A file without one point is no good answer.
kept_of( array( cg_moved( 'WordPress Shared', '2027-01-10', array( 'city' => 'Shared City' ) ), cg_group( 'Shared Meetup', '2027-01-09', array( 'city' => 'Shared City', 'at' => array( 54.0, 18.5 ) ) ), $left ) );
$alone = array( cg_moved( 'WordPress Shared', '2027-01-10', array( 'city' => 'shared city' ) ), cg_moved( 'The same city abroad', '2027-01-10', array( 'city' => 'Shared City', 'country' => 'Spain' ) ), $left );
foreach ( array( 1, 2 ) as $days ) {
	read_again( array( 200, cg_answer( $alone ) ), $days * 86400 );
	ck( "$days day(s) after the old group left the file, the one that moved has the place the last good list had for its city; the same city abroad has none", array_column( (array) WPCPM_Community_Groups::groups(), 'lat', 'name' ), array( 'WordPress Shared' => 54.0, 'The same city abroad' => null, 'Far' => 10.0 ) );
}
$others = array_map( static function ( $n ) { return cg_group( "Far $n", '2027-01-10', array( 'city' => "Far City $n", 'at' => array( 10.0, 10.0 ) ) ); }, array( 1, 2 ) );
kept_of( array_merge( array( cg_group( 'No city', '2027-01-10', array( 'city' => '' ) ), cg_group( 'No country', '2027-01-10', array( 'country' => 'Atlantis' ) ) ), $others ) );
read_again( array( 200, cg_answer( array_merge( array( cg_moved( 'Another without a city', '2027-01-10', array( 'city' => '' ) ), cg_moved( 'Another without a country', '2027-01-10', array( 'country' => 'Lemuria' ) ) ), $others ) ) ) );
ck( 'without a city or a country nobody can say that two are in one place', array_column( (array) WPCPM_Community_Groups::groups(), 'lat', 'name' ), array( 'Another without a city' => null, 'Far 1' => 10.0, 'Far 2' => 10.0 ) );
kept_of( array( cg_group( 'Shared Meetup', '2027-01-09', array( 'city' => 'Shared City', 'at' => array( 54.0, 18.5 ) ) ), $left ) );
read_again( array( 200, cg_answer( array_merge( $alone, array( cg_group( 'Designers', '2026-12-01', array( 'city' => 'Shared City', 'at' => array( 54.1, 18.5 ) ) ) ) ) ) ) );
ck( 'what the new file says of the city comes before that', array_column( (array) WPCPM_Community_Groups::groups(), 'lat', 'name' )['WordPress Shared'], 54.1 );
ck( 'a group that is not active still says where its city is', array_column( kept_of( array( cg_moved( 'WordPress Shared', '2027-01-10', array( 'city' => 'Shared City' ) ), cg_group( 'Long ago', '2019-05-05', array( 'city' => 'Shared City', 'at' => array( 54.0, 18.5 ) ) ) ) ), 'lat', 'name' ), array( 'WordPress Shared' => 54.0 ) );

echo "=== A group that moves from Meetup.com to WordPress.org ===\n";

/** What one pair becomes: each group's name, its service, the day it last met and its latitude. */
$pair = static function ( array $moved, array $old ) {
	return array_map( static function ( $group ) { return array( $group['service'], $group['last'], $group['lat'] ); }, kept_of( array(
		cg_group( $old[0], $old[1] ?? '2026-12-01', ( $old[2] ?? array() ) + array( 'at' => array( 54.0, 18.5 ) ) ),
		cg_moved( $moved[0], $moved[1] ?? '2027-01-10', $moved[2] ?? array() ),
	) ) );
};
$joined = array( array( 'wordpress', '2027-01-10', 54.0 ) );
ck( 'the same name but for the words every group has is one group, with the WordPress.org address and the old one\'s place', $pair( array( 'WordPress Example City' ), array( 'Example City WordPress Meetup Group' ) ), $joined );
ck( 'the later of its two last days counts', $pair( array( 'WordPress Example City', '2026-11-20' ), array( 'Example City WordPress Meetup', '2027-01-08' ) ), array( array( 'wordpress', '2027-01-08', 54.0 ) ) );
ck( 'it is active when it met on either of them, and met in person when it did on either', array(
	$pair( array( 'WordPress Example City', '' ), array( 'Example City WordPress Meetup', '2027-01-08' ) ),
	$pair( array( 'WordPress Example City', '2027-01-10', array( 'inPerson365' => 0, 'online365' => 2 ) ), array( 'Example City WordPress Meetup' ) ),
), array( array( array( 'wordpress', '2027-01-08', 54.0 ) ), $joined ) );
ck( 'the same name with the city in another spelling', $pair( array( 'WordPress Exámple', '2027-01-10', array( 'city' => 'Example Town' ) ), array( 'Exámple WP Meetup' ) ), $joined );
ck( 'in one city, a name that holds the other one', $pair( array( 'WordPress Example City' ), array( 'Example City Region WordPress Meetup' ) ), $joined );
ck( 'in one city, two names with nothing in common that last met on one day', $pair( array( '例の町' ), array( 'Example City WordPress Meetup', '2027-01-10' ) ), $joined );
ck( 'with nothing in common and two last days they are two', count( $pair( array( 'WordPress Designers' ), array( 'Example City Developers' ) ) ), 2 );
ck( 'in two countries they are two', count( $pair( array( 'WordPress Example City', '2027-01-10', array( 'country' => 'Spain' ) ), array( 'Example City WordPress Meetup' ) ) ), 2 );
ck( 'a name that only holds the other one, in another city, is another group', count( $pair( array( 'WordPress Example', '2027-01-10', array( 'city' => 'Example' ) ), array( 'Example City WordPress Meetup' ) ) ), 2 );
ck( 'two groups on Meetup.com are never one, nor two on WordPress.org', array(
	count( kept_of( array( cg_group( 'Example City WordPress Meetup' ), cg_group( 'WordPress Example City' ) ) ) ),
	count( kept_of( array( cg_moved( 'WordPress Example City' ), cg_moved( 'Example City WordPress' ), cg_group( 'Far', '2027-01-10', array( 'city' => 'Far City' ) ) ) ) ),
), array( 2, 3 ) );
ck( 'a moved group that has a place of its own keeps it when the old one has none', array_column( kept_of( array( cg_moved( 'WordPress Example City', '2027-01-10', array( 'at' => array( 54.0, 18.5 ) ) ), cg_group( 'Example City WordPress Meetup', '2027-01-10', array( 'at' => null ) ) ) ), 'lat', 'name' ), array( 'WordPress Example City' => 54.0 ) );
ck( 'nor does it take the old one\'s', $places( kept_of( array( cg_moved( 'WordPress Example City', '2027-01-10', array( 'at' => array( 53.0, 18.0 ) ) ), cg_group( 'Example City WordPress Meetup', '2027-01-10', array( 'at' => array( 54.0, 18.5 ) ) ) ) ) ), array( array( 53.0, 18.0 ) ) );
ck( 'when two old groups fit equally well nobody knows which one moved, and all stay', count( kept_of( array( cg_moved( 'WordPress Example City' ), cg_group( 'Example City WordPress Meetup' ), cg_group( 'Example City WP Group' ) ) ) ), 3 );
ck( 'of several the one that fits best is the one', names_of( kept_of( array( cg_moved( 'WordPress Example City' ), cg_group( 'Example City WordPress Meetup' ), cg_group( 'Example City Women WordPress Meetup' ) ) ) ), array( 'WordPress Example City', 'Example City Women WordPress Meetup' ) );
ck( 'an old group is the former address of one group only', count( kept_of( array( cg_moved( 'WordPress Example City' ), cg_moved( 'WordPress Example City Women' ), cg_group( 'Example City WordPress Meetup' ) ) ) ), 2 );
ck( 'and only that one has what it did', array_column( kept_of( array( cg_moved( 'WordPress Example City', '2027-01-05' ), cg_moved( 'WordPress Example City Women', '2027-01-04' ), cg_group( 'Example City WordPress Meetup', '2027-01-12' ) ) ), 'last', 'name' ), array( 'WordPress Example City' => '2027-01-12', 'WordPress Example City Women' => '2027-01-04' ) );
ck( 'of two with the same name the one in the same city is the one', names_of( kept_of( array( cg_moved( 'WordPress Riverside Blocks' ), cg_group( 'Riverside Blocks Meetup' ), cg_group( 'Riverside Blocks Group', '2027-01-10', array( 'city' => 'Example Town' ) ) ) ) ), array( 'WordPress Riverside Blocks', 'Riverside Blocks Group' ) );
ck( 'without a country nobody can say that two are one', count( kept_of( array( cg_moved( 'WordPress Example City', '2027-01-10', array( 'country' => '', 'at' => array( 54.0, 18.5 ) ) ), cg_group( 'Example City WordPress Meetup', '2027-01-10', array( 'country' => '' ) ) ) ) ), 2 );
ck( 'one that only met online at its old address is left out at its new one', kept_of( array( cg_moved( 'WordPress Example City', '2027-01-10', array( 'inPerson365' => 0, 'online365' => 0 ) ), cg_group( 'Example City WordPress Meetup', '2027-01-10', array( 'inPerson365' => 0, 'online365' => 9 ) ), cg_group( 'Far', '2027-01-10', array( 'city' => 'Far City' ) ) ) )[1] ?? null, null );

echo "=== One wrong group ===\n";

foreach ( array(
	'without a name'                       => array( 'group' => null ),
	'with a name that is a list'           => array( 'group' => array( 'x' ) ),
	'with a name nobody can see'           => array( 'group' => "\u{200B}" ),
	'without an address'                   => array( 'url' => null ),
	'with an address without https'        => array( 'url' => 'http://www.meetup.com/example/' ),
	'with a strange host'                  => array( 'url' => 'https://example.test/group/' ),
	'with a host that only ends like ours' => array( 'url' => 'https://evilwww.meetup.com.example.test/' ),
	'with a host the events may have, and groups do not' => array( 'url' => 'https://example.wordcamp.org/2027/' ),
	'with a name in front of the host'     => array( 'url' => 'https://www.meetup.com@example.test/' ),
	'with a port'                          => array( 'url' => 'https://www.meetup.com:8443/example/' ),
	'with a script as its address'         => array( 'url' => 'javascript:alert(1)//www.meetup.com/' ),
	'with a quote in its address'          => array( 'url' => 'https://www.meetup.com/" onclick="x' ),
	'with an address of 600 letters'       => array( 'url' => 'https://www.meetup.com/' . str_repeat( 'a', 600 ) ),
	'without a last day'                   => array( 'last' => null ),
	'with a last day that is a number'     => array( 'last' => 20270110 ),
	'with a last day that is a word'       => array( 'last' => 'yesterday' ),
	'with a last day no calendar has'      => array( 'last' => '2026-12-32' ),
	'with a last day and a tag'            => array( 'last' => '2027-01-10<b>' ),
	'with a last day next week'            => array( 'last' => '2027-01-22' ),
	'without a country'                    => array( 'country' => null ),
	'with a country that is a number'      => array( 'country' => 48 ),
	'without a city'                       => array( 'city' => null ),
	'with a city that is a list'           => array( 'city' => array( 'Example City' ) ),
	'that does not say how often it met in person' => array( 'inPerson365' => null ),
	'that says it in a text'               => array( 'inPerson365' => '6' ),
	'that does not say how often it met online'    => array( 'online365' => null ),
	'that says that in a text'             => array( 'online365' => '0' ),
	'with the page of a person as its address'     => array( 'url' => 'https://www.meetup.com/members/4711/' ),
	'with such a page in another language' => array( 'url' => 'https://www.meetup.com/de-DE/Members/4711/' ),
) as $what => $over ) {
	ck( "a group $what is left out, and the others stay", names_of( beside( array( cg_group( 'Wrong one', '2027-01-10', $over ), cg_group( 'Right one', '2027-01-10', array( 'city' => 'Right City' ) ) ) ) ), array( 'Right one' ) );
}
ck( 'a group may have the word in its own name', names_of( beside( array( cg_group( 'Members', '2027-01-10', array( 'url' => 'https://www.meetup.com/example-members/' ) ) ) ) ), array( 'Members' ) );
ck( 'so are a text and a number in place of a group', names_of( beside( array( 'x', cg_group( 'Right one' ) ) ) ), array( 'Right one' ) );
ck( 'where the day has already changed a group can have met tomorrow', names_of( beside( array( cg_group( 'Far east', '2027-01-16' ) ) ) ), array( 'Far east' ) );
$odd = beside( array( cg_group( 'Example <b>City</b><script>alert(1)</script> &amp; Friends' . "\u{202E}", '2027-01-10', array( 'city' => '<i>Example</i>' . "\n" . ' City' ) ), cg_group( str_repeat( 'a', 500 ), '2027-01-10', array( 'city' => '' ) ) ) );
ck( 'the texts are made plain as the events\', and no longer than fits', array( $odd[0]['name'], $odd[0]['city'], strlen( $odd[1]['name'] ), $odd[1]['city'] ), array( 'Example City & Friends', 'Example City', 120, '' ) );
fresh( str_replace( '987654321', '1e999', cg_answer( array_map( static function ( $n ) { return cg_group( "Group $n", '2027-01-10', array( 'id' => $n, 'city' => "City $n" ) ); }, range( 1, 7 ) ), array( 'points' => array( array( 560, 100, 'x', 1 ), array( 5600, 100, 'x', 2 ), array( '560', 100, 'x', 3 ), array( 560, null, 'x', 4 ), array( 500, 250, 'x', 5 ), array( 987654321, 100, 'x', 6 ), 'x', array( 560, 100, 'x', array( 7 ) ) ) ) ) ) );
WPCPM_Community_Groups::run();
ck( 'a point without sense is no place', array_column( (array) WPCPM_Community_Groups::groups(), 'lat' ), array( 54.0, null, null, null, null, null, null ) );

echo "=== An answer that is no list ===\n";

$good  = array_map( static function ( $n ) { return cg_group( "Group $n", '2027-01-10', array( 'id' => $n, 'city' => "City $n", 'url' => "https://www.meetup.com/group-$n/", 'at' => array( 40.0 + $n, 10.0 ) ) ); }, range( 1, 20 ) );
$wrong = static function ( int $how_many, array $over ) use ( $good ) {
	foreach ( range( 0, $how_many - 1 ) as $at ) { $good[ $at ] = $over + $good[ $at ]; }
	return array( 200, cg_answer( $good ) );
};
$plain = cg_answer( $good );
$file  = json_decode( $plain, true );
$with  = static function ( array $meetups ) use ( $file ) { $file['meetups'] = $meetups + $file['meetups']; return array( 200, json_encode( $file ) ); };
$named = static function ( string $field ) use ( $file ): array { // Every group has one field under another name.
	$file['meetups']['allGroups'] = array_map( static function ( array $group ) use ( $field ): array { $group[ $field . 'Name' ] = $group[ $field ]; unset( $group[ $field ] ); return $group; }, $file['meetups']['allGroups'] );
	return array( 200, json_encode( $file ) );
};
$dated = static function ( $dates ) use ( $file ): array { return array( 200, json_encode( array( 'dates' => $dates ) + $file ) ); };
foreach ( array(
	'broken JSON'                                 => array( 200, substr( $plain, 0, -20 ) ),
	'an empty body'                               => array( 200, '' ),
	'a page of HTML'                              => array( 200, '<html>Example</html>' ),
	'a text'                                      => array( 200, '"meetups"' ),
	'an empty list'                               => array( 200, '[]' ),
	'another shape'                               => array( 200, '{"groups":[]}' ),
	'meetups that are a text'                     => array( 200, '{"meetups":"none"}' ),
	'no groups'                                   => $with( array( 'allGroups' => array() ) ),
	'groups that are a text'                      => $with( array( 'allGroups' => 'none' ) ),
	'no map'                                      => $with( array( 'map' => null ) ),
	'a map without points'                        => $with( array( 'map' => array( 'points' => array() ) + $file['meetups']['map'] ) ),
	'a map without a width'                       => $with( array( 'map' => array( 'w' => 0 ) + $file['meetups']['map'] ) ),
	'a map with a height that is a text'          => $with( array( 'map' => array( 'h' => '500' ) + $file['meetups']['map'] ) ),
	'three wrong groups of twenty'                => $wrong( 3, array( 'url' => 'https://example.test/' ) ),
	'groups of which every one has a wrong day'   => $wrong( 20, array( 'last' => '10.01.2027' ) ),
	'groups that all met long ago'                => $wrong( 20, array( 'last' => '2020-01-10' ) ),
	'nine groups where there were twenty'         => array( 200, cg_answer( array_slice( $good, 0, 9 ) ) ),
	'twenty groups of which nine are active'      => $wrong( 11, array( 'last' => '2020-01-10' ) ),
	'places for nine groups of twenty'            => $wrong( 11, array( 'at' => null, 'city' => 'New City' ) ),
	'groups whose country has another name'       => $named( 'country' ),
	'groups whose city has another name'          => $named( 'city' ),
	'groups whose meetings in person have another name' => $named( 'inPerson365' ),
	'groups whose meetings online have another name'    => $named( 'online365' ),
	'a file that was made eight days before'      => $dated( array( 'meetups' => '2027-01-08' ) ),
	'a file that does not say when it was made'   => $dated( array( 'events' => '2027-01-15' ) ),
	'a file whose day is empty'                   => $dated( array( 'meetups' => '' ) ),
	'a file whose day is a number'                => $dated( array( 'meetups' => 20270115 ) ),
	'a file whose day is a word'                  => $dated( array( 'meetups' => 'today' ) ),
	'a file whose day is still to come'           => $dated( array( 'meetups' => '2027-01-18' ) ),
	'a file without any dates'                    => $dated( null ),
	'a 500'                                       => array( 500, $plain ),
	'a 404'                                       => array( 404, $plain ),
	'a redirect'                                  => array( 302, '' ),
	'a timeout'                                   => new WP_Error( 'http_request_failed' ),
) as $what => $answer ) {
	fresh( $plain );
	WPCPM_Community_Events::run();
	WPCPM_Community_Groups::run();
	$events = $GLOBALS['opts'][ WPCPM_Community_Events::OPTION ];
	read_again( $answer );
	$record = WPCPM_Community_Groups::record( NOW );
	ck( "$what keeps the last good list and its time, says that the last reading failed, and does not touch the events", array( count( (array) WPCPM_Community_Groups::groups() ), $record['at'], $record['failed'], $GLOBALS['opts'][ WPCPM_Community_Events::OPTION ] === $events ), array( 20, NOW, true, true ) );
}
fresh( $plain );
WPCPM_Community_Groups::run();
read_again( $dated( array( 'meetups' => '2027-01-09' ) ) );
ck( 'a file that was made seven days before is a good answer', array( WPCPM_Community_Groups::record( NOW )['at'], WPCPM_Community_Groups::record( NOW )['failed'] ), array( NOW + 86400, false ) );
fresh( $plain );
WPCPM_Community_Groups::run();
read_again( $wrong( 2, array( 'url' => 'https://example.test/' ) ) );
ck( 'two wrong groups of twenty are left out of a good answer', array( count( WPCPM_Community_Groups::groups() ), WPCPM_Community_Groups::record( NOW )['failed'] ), array( 18, false ) );
read_again( array( 200, cg_answer( array_slice( $good, 0, 10 ) ) ), 2 * 86400 );
ck( 'and half as many groups as before are still a good answer, nine of eighteen and more', count( WPCPM_Community_Groups::groups() ), 10 );

$known = array();
foreach ( range( 1, 20 ) as $n ) { $known[ "city $n|poland" ] = array( 'lat' => 40.0 + $n, 'lng' => 10.0 ); }
$moved_map = static function ( int $how_many ) use ( $good ) {
	foreach ( range( 0, $how_many - 1 ) as $at ) { $good[ $at ]['at'] = array( $good[ $at ]['at'][0] - 20, 10.0 ); }
	return array( 200, cg_answer( $good ) );
};
fresh( $moved_map( 11 ) );
cities( $known );
WPCPM_Community_Groups::run();
ck( 'a map that is drawn in another way puts most groups far from their cities, as the site knows them: no good answer', array( WPCPM_Community_Groups::groups(), WPCPM_Community_Groups::record( NOW )['failed'] ), array( null, true ) );
fresh( $moved_map( 2 ) );
cities( $known );
WPCPM_Community_Groups::run();
ck( 'two cities of the same name as another are no reason', count( WPCPM_Community_Groups::groups() ), 20 );

fresh( $plain );
$GLOBALS['events'] = new WP_Error( 'http_request_failed' );
WPCPM_Community_Events::run();
WPCPM_Community_Groups::run();
ck( 'a failure of the events does not touch the groups', array( WPCPM_Community_Events::lists(), count( WPCPM_Community_Groups::groups() ) ), array( array(), 20 ) );

echo "=== Another reading at the same time ===\n";

fresh( $plain );
$GLOBALS['during'] = static function () {
	$GLOBALS['cached'][ WPCPM_Community_Groups::OPTION ] = array(); // What the first reading has read of it.
	$GLOBALS['opts'][ WPCPM_Community_Groups::OPTION ]   = array( 'v' => WPCPM_Community_Groups::SHAPE, 'at' => NOW + 5, 'failed' => false, 'groups' => array( array( 'name' => 'Kept one', 'last' => '2027-01-10' ) ) );
};
WPCPM_Community_Groups::run();
ck( 'one that ended well meanwhile stays', names_of( WPCPM_Community_Groups::groups() ), array( 'Kept one' ) );

echo "=== Old lists ===\n";

fresh( cg_answer( array( cg_group( 'Silent', '2020-01-01' ) ) ) );
WPCPM_Community_Groups::run();
ck( 'a first file without one group that still meets is no good answer', array( WPCPM_Community_Groups::groups(), WPCPM_Community_Groups::record( NOW )['failed'] ), array( null, true ) );
fresh( $plain );
ck( 'before the first reading there is no list', WPCPM_Community_Groups::groups(), null );
WPCPM_Community_Groups::run();
WPCPM_Community_Events::set_clock( NOW + 7 * 86400 - 1 );
ck( 'a list is shown for seven days after its reading', count( (array) WPCPM_Community_Groups::groups() ), 20 );
WPCPM_Community_Events::set_clock( NOW + 7 * 86400 );
ck( 'and not after them', WPCPM_Community_Groups::groups(), null );
read_again( array( 200, cg_answer( array_slice( $good, 0, 9 ) ) ), 7 * 86400 );
ck( 'then far fewer groups are what there is, and a good answer', array( count( (array) WPCPM_Community_Groups::groups() ), WPCPM_Community_Groups::record( NOW )['failed'] ), array( 9, false ) );
foreach ( array( 'a text', 5, array( 'v' => 99 ), array( 'v' => 1, 'groups' => 'x' ), array( 'v' => 99, 'at' => NOW, 'failed' => false, 'groups' => array() ) ) as $value ) {
	fresh();
	update_option( WPCPM_Community_Groups::OPTION, $value, false );
	ck( 'what somebody else left in the option is no list', array( WPCPM_Community_Groups::groups(), WPCPM_Community_Groups::record( NOW )['at'] ), array( null, 0 ) );
}

echo "=== For Administrators ===\n";

fresh( cg_answer( array( cg_group(), cg_group( 'Nearly forgotten', '2026-10-18', array( 'city' => 'Other City' ) ) ) ) );
ck( 'before the first reading ended nothing is late for two days after the events were switched on', WPCPM_Community_Groups::record( NOW - 2 * 86400 ), array( 'name' => 'WordPress groups', 'at' => 0, 'failed' => false, 'late' => false, 'count' => 0 ) );
ck( 'and then it is, for a reading that never ends writes nothing', WPCPM_Community_Groups::record( NOW - 2 * 86400 - 1 ), array( 'name' => 'WordPress groups', 'at' => 0, 'failed' => false, 'late' => true, 'count' => 0 ) );
WPCPM_Community_Groups::run();
ck( 'after it: its time, and how many groups are active, in the shape the events\' lists have', WPCPM_Community_Groups::record( NOW ), array( 'name' => 'WordPress groups', 'at' => NOW, 'failed' => false, 'late' => false, 'count' => 2 ) );
WPCPM_Community_Events::set_clock( NOW + 2 * 86400 );
ck( 'a group whose ninety days are over by now is not counted', WPCPM_Community_Groups::record( NOW )['count'], 1 );
ck( 'two days without a good answer are not late yet, and a second more is', array( WPCPM_Community_Groups::record( NOW )['late'], ( static function () { WPCPM_Community_Events::set_clock( NOW + 2 * 86400 + 1 ); return WPCPM_Community_Groups::record( NOW )['late']; } )() ), array( false, true ) );
WPCPM_Community_Events::set_clock( NOW + 86400 );
ck( 'a list read yesterday is not late, however long the events have been on', WPCPM_Community_Groups::record( NOW - 30 * 86400 )['late'], false );
WPCPM_Community_Events::set_clock( NOW + 2 * 86400 + 1 );
ck( 'unless the events were switched on, or the plugin activated again, since', WPCPM_Community_Groups::record( NOW + 86400 )['late'], false );
fresh( array( 500, '' ) );
WPCPM_Community_Groups::run();
ck( 'a first reading that failed does not begin the count anew', array( WPCPM_Community_Groups::record( NOW - 2 * 86400 )['late'], WPCPM_Community_Groups::record( NOW - 2 * 86400 - 1 )['late'] ), array( false, true ) );

fresh();
WPCPM_Community_Events::run();
WPCPM_Community_Groups::run();
$record = WPCPM_Community_Events::record();
ck( 'the events\' record has this list beside the others', $record['groups'], WPCPM_Community_Groups::record( NOW ) );
WPCPM_Community_Events::set_clock( NOW + 47 * 3600 );
WPCPM_Community_Events::run();
WPCPM_Community_Events::set_clock( NOW + 49 * 3600 );
$record = WPCPM_Community_Events::record();
ck( 'and is late with it, though every list of events is fresh', array( $record['late'], $record['stopped'], $record['camps']['late'], $record['groups']['late'] ), array( true, false, false, true ) );

ck( 'the plugin\'s main file starts the reader', 1 === preg_match( '/^\tWPCPM_Community_Groups::init\(\);$/m', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ) ) );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
