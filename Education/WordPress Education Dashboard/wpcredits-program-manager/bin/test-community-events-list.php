<?php
/**
 * Which community events one student sees, and where (`WPCPM_Community_Events_List`).
 *
 * What is pinned here and why:
 *
 * - **Near is 100 km from the school's city**, across a border too, by the places the public stats page has for the cities.
 * - **An event stands in one section**, the nearest that fits it.
 * - **The same event on two services or on two lists is shown once**: one name on one day, with the link that needs no
 *   Meetup.com account. Two events that only share a name and a day, in two cities, are two.
 * - **A WordCamp is among the WordCamps and, when it is near or in the country, there too.**
 * - **An event that is on now stands before those still to begin**, but for one of weeks: that gives way until its last day.
 * - **A school without a place on the list has no "near"**, and a school whose country is not known has the online events.
 * - **Six WordPress groups at most: those near the school, the nearest first, or, when none is, those of its country**, the
 *   one that met last first. A group is there while it met in the last ninety days, counted on the day somebody looks.
 *
 * Run from the plugin root:  php bin/test-community-events-list.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'WPCPM_VERSION', '0.0.0' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function __( $text, $domain = '' ) { return $text; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function remove_accents( $text ) { return strtr( $text, array( 'ó' => 'o', 'Ż' => 'Z', 'ż' => 'z' ) ); }

class WPCPM_Student_Flags {
	public static $school = array();
	public static function school_of( int $user_id ): string { return self::$school[ $user_id ] ?? ''; }
}
class WPCPM_Institutions_Index {
	public static $rows = array();
	public static function row( $record_id ) { return self::$rows[ $record_id ] ?? null; }
}
/** The places of the public stats page, with how often they were read; its key is the real one's. */
class WPCPM_Program_Stats {
	public static $read = 0;
	public static function coords(): array { ++self::$read; return array( 'neighbor town|poland' => array( 'lat' => 52.3, 'lng' => 21.0 ), self::city_key( 'Łódź', 'Poland' ) => array( 'city' => 'Lodz', 'lat' => 51.77, 'lng' => 19.46 ) ); }
	public static function city_key( $city, $country ): string { return '' === trim( (string) $city ) || '' === trim( (string) $country ) ? '' : strtolower( remove_accents( trim( $city ) . '|' . trim( $country ) ) ); }
}

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

if ( ! is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-list.php' ) ) {
	echo "FAIL the class WPCPM_Community_Events_List is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-when.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-list.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-groups.php';

/** 15 January 2027, 08:00 UTC. */
const NOW = 1800000000;

/** An event as the reader keeps it. One degree of latitude is 111 km. */
function kept( string $title, array $over = array() ): array {
	static $n = 0;
	++$n;
	$start = (int) ( $over['start'] ?? NOW + DAY_IN_SECONDS + $n );
	return $over + array( 'title' => $title, 'url' => 'https://events.wordpress.org/group/example/event/' . $n . '/', 'service' => 'wordpress', 'group' => 'WordPress Example', 'start' => $start, 'end' => $start + 7200, 'day' => gmdate( 'Y-m-d', $start ), 'days' => array(), 'place' => 'Example City', 'online' => false, 'country' => 'PL', 'lat' => 52.0, 'lng' => 21.0 );
}
/** A WordCamp as the list of WordCamps has it: whole days, and no place on the map. */
function camp( string $title, string $first, string $last, array $over = array() ): array {
	return kept( $title, $over + array( 'url' => 'https://' . strtolower( preg_replace( '/[^a-z0-9]/i', '', $title ) ) . '.wordcamp.org/2027/', 'service' => 'page', 'group' => '', 'start' => strtotime( $first . ' 00:00:00 UTC' ), 'end' => strtotime( $last . ' 00:00:00 UTC' ), 'day' => $first, 'days' => array( $first, $last ), 'place' => 'Far City, Poland', 'lat' => null, 'lng' => null ) );
}
function lists( array $by_country ): array {
	$lists = array();
	foreach ( $by_country as $code => $events ) {
		$lists[ $code ] = array( 'name' => 'Example ' . $code, 'events' => $events );
	}
	return $lists;
}
/** Each section's titles. */
function titles( array $sections ): array { return array_map( static function ( $events ) { return array_column( $events, 'title' ); }, $sections ); }
function seen( array $by_country, array $where = array(), ?array $camps = array() ): array {
	return array_filter( titles( sections( $by_country, $where, $camps ) ) ) + array( 'near' => array() );
}
function sections( array $by_country, array $where = array(), ?array $camps = array() ): array {
	return WPCPM_Community_Events_List::sections( lists( $by_country ), $camps, $where + array( 'code' => 'PL', 'country' => 'Poland', 'city' => 'Example City', 'lat' => 52.0, 'lng' => 21.0 ), NOW );
}

echo "=== The sections ===\n";

ck( 'near within 100 km, then the country, then online from every country; a far event abroad is in none',
	seen( array(
		'PL' => array( kept( 'In town' ), kept( '99 km away', array( 'lat' => 52.89 ) ), kept( '101 km away', array( 'lat' => 52.91 ) ), kept( 'Online here', array( 'online' => true ) ) ),
		'IN' => array( kept( 'Far away', array( 'country' => 'IN', 'lat' => 19.0, 'lng' => 73.0 ) ), kept( 'Online there', array( 'online' => true, 'country' => 'IN', 'lat' => 19.0, 'lng' => 73.0 ) ) ),
	) ),
	array( 'near' => array( 'In town', '99 km away' ), 'country' => array( '101 km away' ), 'online' => array( 'Online here', 'Online there' ) ) );
ck( 'an event across the border is near too', seen( array( 'PL' => array(), 'SK' => array( kept( 'Over the border', array( 'country' => 'SK', 'lat' => 51.5 ) ) ) ) )['near'], array( 'Over the border' ) );
ck( 'an event whose place nobody gave is the country\'s', seen( array( 'PL' => array( kept( 'Somewhere', array( 'lat' => null, 'lng' => null ) ) ) ) ), array( 'country' => array( 'Somewhere' ), 'near' => array() ) );
ck( 'the way round the globe is the short one', seen( array( 'FJ' => array( kept( 'Across the date line', array( 'country' => 'FJ', 'lat' => -17.0, 'lng' => -179.8 ) ) ) ), array( 'code' => 'FJ', 'lat' => -17.0, 'lng' => 179.8 ) )['near'], array( 'Across the date line' ) );
ck( 'soonest first in each', seen( array( 'PL' => array( kept( 'Later', array( 'start' => NOW + 500 ) ), kept( 'Sooner', array( 'start' => NOW + 400 ) ), kept( 'Another later', array( 'start' => NOW + 500 ) ) ) ) )['near'], array( 'Sooner', 'Another later', 'Later' ) );
ck( 'an event that is over since the reading is left out, and a whole-day one only after its day', seen( array( 'PL' => array( kept( 'Over', array( 'start' => NOW - 7200 ) ), kept( 'Today', array( 'start' => NOW - 30000, 'end' => NOW - 30000, 'days' => array( '2027-01-15', '2027-01-15' ) ) ) ) ) )['near'], array( 'Today' ) );

ck( 'a WordCamp comes before what begins later today, on each of its days', array_map( static function ( $days ) { return seen( array( 'PL' => array( kept( 'Tonight', array( 'start' => NOW + 9000 ) ), camp( 'WordCamp On Now', $days[0], $days[1], array( 'lat' => 52.0, 'lng' => 21.0 ) ) ) ) )['near']; }, array( array( '2027-01-15', '2027-01-17' ), array( '2027-01-14', '2027-01-16' ), array( '2027-01-13', '2027-01-15' ) ) ), array_fill( 0, 3, array( 'WordCamp On Now', 'Tonight' ) ) );
ck( 'an event of weeks that has begun comes after those still to begin, until its last day', array(
	seen( array( 'PL' => array( camp( 'A whole semester', '2027-01-10', '2027-05-31', array( 'lat' => 52.0, 'lng' => 21.0 ) ), kept( 'Next week', array( 'start' => NOW + 7 * 86400 ) ) ) ) )['near'],
	seen( array( 'PL' => array( camp( 'Its last day', '2027-01-10', '2027-01-15', array( 'lat' => 52.0, 'lng' => 21.0 ) ), kept( 'Tonight', array( 'start' => NOW + 9000 ) ) ) ) )['near'],
	seen( array( 'PL' => array( kept( 'On now', array( 'start' => NOW - 1800 ) ), kept( 'Tonight', array( 'start' => NOW + 9000 ) ) ) ) )['near'],
), array( array( 'Next week', 'A whole semester' ), array( 'Its last day', 'Tonight' ), array( 'On now', 'Tonight' ) ) );

echo "=== WordCamps ===\n";

$asia = camp( 'WordCamp Asia', '2027-04-09', '2027-04-11', array( 'url' => 'https://asia.wordcamp.org/2027/', 'place' => 'Example Island, Malaysia', 'country' => 'MY' ) );
ck( 'one in the school\'s country is there and among the WordCamps, one far away only among the WordCamps', seen( array( 'PL' => array() ), array(), array( camp( 'WordCamp Far City', '2027-02-13', '2027-02-14' ), $asia ) ), array( 'country' => array( 'WordCamp Far City' ), 'camps' => array( 'WordCamp Far City', 'WordCamp Asia' ), 'near' => array() ) );
ck( 'one on the other list is a WordCamp too, and near', seen( array( 'PL' => array( camp( 'WordCamp In Town', '2027-02-13', '2027-02-14', array( 'lat' => 52.0, 'lng' => 21.0 ) ) ) ), array(), null ), array( 'near' => array( 'WordCamp In Town' ), 'camps' => array( 'WordCamp In Town' ) ) );
ck( 'its city may be on the list of cities: then it can be near', seen( array(), array(), array( camp( 'WordCamp Neighbor Town', '2027-02-13', '2027-02-14', array( 'place' => 'Neighbor Town, Poland' ) ) ) ), array( 'near' => array( 'WordCamp Neighbor Town' ), 'camps' => array( 'WordCamp Neighbor Town' ) ) );
ck( 'an online one is online too', seen( array(), array(), array( camp( 'WordCamp Online', '2027-02-13', '2027-02-14', array( 'online' => true, 'place' => '' ) ) ) ), array( 'camps' => array( 'WordCamp Online' ), 'online' => array( 'WordCamp Online' ), 'near' => array() ) );
ck( 'a Campus Connect is none', seen( array( 'PL' => array( camp( 'WordPress Campus Connect Example', '2027-02-13', '2027-02-14', array( 'url' => 'https://events.wordpress.org/campusconnect/2027/example/' ) ) ) ) ), array( 'country' => array( 'WordPress Campus Connect Example' ), 'near' => array() ) );

echo "=== The same event on both services ===\n";

$both = array( 'start' => NOW + 9000 );
$meet = array( 'service' => 'meetup', 'url' => 'https://www.meetup.com/example/events/1/' );
ck( 'the same name at the same time, here and on Meetup.com, is one event, with the WordPress.org link', array_column( sections( array( 'PL' => array( kept( 'Example  Evening', $both + $meet ), kept( 'example evening', $both ) ) ) )['near'], 'service' ), array( 'wordpress' ) );
ck( 'at another hour of the day it is the same one, and on another day another', array( count( seen( array( 'PL' => array( kept( 'Weekly', $meet + array( 'start' => NOW + 1800 ) ), kept( 'Weekly', $both ) ) ) )['near'] ), count( seen( array( 'PL' => array( kept( 'Weekly', $meet + array( 'start' => NOW + 7 * 86400 ) ), kept( 'Weekly', $both ) ) ) )['near'] ) ), array( 1, 2 ) );
ck( 'one place online and the other with an address is still one', seen( array( 'PL' => array( kept( 'Mixed', $both + $meet + array( 'online' => true ) ), kept( 'Mixed', $both ) ) ) ), array( 'near' => array( 'Mixed' ) ) );
ck( 'the same name and hour in two far cities is two events', seen( array( 'PL' => array( kept( 'WordPress evening', $both + $meet + array( 'lat' => 50.0 ) ), kept( 'WordPress evening', $both ) ) ) ), array( 'near' => array( 'WordPress evening' ), 'country' => array( 'WordPress evening' ) ) );
$nowhere = array( 'lat' => null, 'lng' => null );
ck( 'when one of them has no place on the map, only the country can speak against it: in two countries they are two events, in one they are one', array(
	array_map( static function ( $event ) { return array( $event['country'], $event['lat'] ); }, sections( array( 'PL' => array( kept( 'WordPress evening', $both + $nowhere + array( 'online' => true ) ) ), 'IN' => array( kept( 'WordPress evening', $both + $meet + array( 'country' => 'IN', 'lat' => 19.0, 'lng' => 73.0, 'online' => true ) ) ) ) )['online'] ),
	array_map( static function ( $event ) { return array( $event['country'], $event['lat'] ); }, sections( array( 'PL' => array( kept( 'WordPress evening', $both + $nowhere ), kept( 'WordPress evening', $both + $meet ) ) ) )['near'] ),
), array( array( array( 'PL', null ), array( 'IN', 19.0 ) ), array( array( 'PL', 52.0 ) ) ) );
ck( 'and on one service it is two as well', count( seen( array( 'PL' => array( kept( 'Same', $both ), kept( 'Same', $both ) ) ) )['near'] ), 2 );
$same = kept( 'Listed twice', $both );
$own = camp( 'WordCamp Example', '2027-02-13', '2027-02-14' );
ck( 'a WordCamp with whole days on its own site and an hour on Meetup.com is one, with its own site\'s link and the other one\'s place', array_map( static function ( $event ) { return array( $event['service'], $event['lat'] ); }, sections( array( 'PL' => array( kept( 'WordCamp Example', $meet + array( 'start' => $own['start'] + 9 * 3600 ) ), $own ) ) )['near'] ), array( array( 'page', 52.0 ) ) );
ck( 'a WordCamp on both lists is one, whatever the slash at the end of its address, with the place the first list has', array_map( static function ( $event ) { return array( $event['url'], $event['lat'] ); }, sections( array( 'PL' => array( array( 'lat' => 52.0, 'lng' => 21.0 ) + $own ) ), array(), array( array( 'title' => 'WordCamp Example City', 'url' => rtrim( $own['url'], '/' ) ) + $own ) )['camps'] ), array( array( $own['url'], 52.0 ) ) );
ck( 'and when only its name and its day are the same', count( sections( array( 'PL' => array( array( 'lat' => 52.0, 'lng' => 21.0, 'url' => 'https://another.wordcamp.org/2027/' ) + $own ) ), array(), array( $own ) )['camps'] ), 1 );
ck( 'one event in two countries\' lists is shown once', seen( array( 'PL' => array( $same ), 'SK' => array( $same ) ) )['near'], array( 'Listed twice' ) );

echo "=== A school without a place, or without a country ===\n";

$all = array( 'PL' => array( kept( 'In town' ), kept( 'Online', array( 'online' => true ) ) ) );
ck( 'without a place nothing is near, and the country has it', seen( $all, array( 'lat' => null, 'lng' => null ) ), array( 'country' => array( 'In town' ), 'online' => array( 'Online' ), 'near' => array() ) );
ck( 'without a country only the online events are there', seen( $all, array( 'code' => '', 'country' => '', 'lat' => null, 'lng' => null ) ), array( 'online' => array( 'Online' ), 'near' => array() ) );
ck( 'an event whose country the plugin does not know is not in a country that is not known either', seen( array(), array( 'code' => '', 'country' => '', 'lat' => null, 'lng' => null ), array( camp( 'WordCamp Atlantis', '2027-02-13', '2027-02-14', array( 'country' => '' ) ) ) ), array( 'camps' => array( 'WordCamp Atlantis' ), 'near' => array() ) );

echo "=== Where a student's school is ===\n";

WPCPM_Student_Flags::$school     = array( 7 => 'recA', 8 => 'recB', 9 => 'recGone' );
WPCPM_Institutions_Index::$rows  = array(
	'recA' => array( 'city' => 'Łódź', 'country_name' => 'Poland' ),
	'recB' => array( 'city' => 'Smalltown', 'country_name' => 'Spain' ),
);
ck( 'its country and its city, with the city\'s place', WPCPM_Community_Events_List::where_of( 7 ), array( 'code' => 'PL', 'country' => 'Poland', 'city' => 'Łódź', 'lat' => 51.77, 'lng' => 19.46 ) );
ck( 'a city that is not on the list has no place', WPCPM_Community_Events_List::where_of( 8 ), array( 'code' => 'ES', 'country' => 'Spain', 'city' => 'Smalltown', 'lat' => null, 'lng' => null ) );
ck( 'a school that is gone, and no school, are nowhere', array( WPCPM_Community_Events_List::where_of( 9 ), WPCPM_Community_Events_List::where_of( 10 ) ), array_fill( 0, 2, array( 'code' => '', 'country' => '', 'city' => '', 'lat' => null, 'lng' => null ) ) );

echo "=== The WordPress groups ===\n";

/** A group as its reader keeps it. */
function group( string $name, array $over = array() ): array {
	return $over + array( 'name' => $name, 'url' => 'https://www.meetup.com/example/', 'service' => 'meetup', 'city' => 'Example City', 'country' => 'PL', 'last' => '2027-01-10', 'lat' => 52.0, 'lng' => 21.0 );
}
/** Which groups a school has, and whether they are near it. */
function groups( ?array $groups, array $where = array(), int $now = NOW ): array {
	$found = WPCPM_Community_Events_List::groups( $groups, $where + array( 'code' => 'PL', 'country' => 'Poland', 'city' => 'Example City', 'lat' => 52.0, 'lng' => 21.0 ), $now );
	return array( $found['near'], array_column( $found['groups'], 'name' ) );
}

$far = group( 'Far off', array( 'city' => 'Far City', 'lat' => 50.0 ) );
ck( 'those within 100 km, the nearest first, across a border too, and then none of the country\'s others', groups( array( $far, group( '99 km', array( 'lat' => 52.89 ) ), group( 'Over the border', array( 'country' => 'SK', 'lat' => 51.5 ) ), group( 'In town' ), group( '101 km', array( 'lat' => 52.91 ) ) ) ), array( true, array( 'In town', 'Over the border', '99 km' ) ) );
ck( 'six at most, of two as near the one that met last', groups( array_map( static function ( $n ) { return group( "Group $n", array( 'last' => '2027-01-0' . $n ) ); }, range( 1, 8 ) ) ), array( true, array( 'Group 8', 'Group 7', 'Group 6', 'Group 5', 'Group 4', 'Group 3' ) ) );
$nowhere = array( 'lat' => null, 'lng' => null );
ck( 'a group whose place nobody knows is near only when it is in the school\'s own city, whatever its letters', groups( array( group( 'Same city', $nowhere + array( 'city' => 'EXAMPLE CITY' ) ), group( 'Same name abroad', $nowhere + array( 'country' => 'SK' ) ), group( 'Another city', $nowhere + array( 'city' => 'Other City' ) ), group( '50 km', array( 'lat' => 52.45 ) ) ) ), array( true, array( 'Same city', '50 km' ) ) );
ck( 'none near: those of the country, the one that met last first, six at most', array(
	groups( array( $far, group( 'Later', array( 'lat' => 50.0, 'last' => '2027-01-12' ) ), group( 'Nobody knows where', $nowhere + array( 'city' => 'Other City', 'last' => '2027-01-11' ) ), group( 'Abroad', array( 'country' => 'SK', 'lat' => 48.0 ) ) ) ),
	count( groups( array_fill( 0, 9, $far ) )[1] ),
), array( array( false, array( 'Later', 'Nobody knows where', 'Far off' ) ), 6 ) );
ck( 'a school without a place has those of its country', groups( array( group( 'In town' ), group( 'Abroad', array( 'country' => 'SK' ) ) ), $nowhere ), array( false, array( 'In town' ) ) );
ck( 'and one of its own city whose place nobody knows is among them, not near', groups( array( group( 'In town', $nowhere ) ), $nowhere ), array( false, array( 'In town' ) ) );
ck( 'less than a kilometer makes none nearer', groups( array( group( 'Around the corner', array( 'last' => '2027-01-02' ) ), group( '300 meters', array( 'lat' => 52.0027, 'last' => '2027-01-11' ) ) ) )[1], array( '300 meters', 'Around the corner' ) );
ck( 'nor is a city without a name the same as another one', groups( array( group( 'No city', $nowhere + array( 'city' => '' ) ) ), array( 'city' => '' ) ), array( false, array( 'No city' ) ) );
ck( 'none in the country either, no country, and no list: none', array( groups( array( group( 'Abroad', array( 'country' => 'SK', 'lat' => 48.0 ) ) ) ), groups( array( group( 'Of no country', array( 'country' => '', 'lat' => 10.0 ) ) ), $nowhere + array( 'code' => '', 'country' => '' ) ), groups( null ), groups( array() ) ), array_fill( 0, 4, array( false, array() ) ) );
ck( 'ninety days count from the day somebody looks: a near group that is silent by then gives way to the country\'s', array( groups( array( group( 'Near', array( 'last' => '2026-10-17' ) ), $far ) ), groups( array( group( 'Near', array( 'last' => '2026-10-17' ) ), $far ), array(), NOW + 86400 ) ), array( array( true, array( 'Near' ) ), array( false, array( 'Far off' ) ) ) );
ck( 'however many events have no place, and however often it is asked, the list of cities is read once', WPCPM_Program_Stats::$read, 1 );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
