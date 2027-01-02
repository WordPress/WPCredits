<?php
/**
 * The reader of WordPress.org's list of community events (`WPCPM_Community_Events`).
 *
 * What is pinned here and why:
 *
 * - **Switched off it does nothing**: it asks nobody, books no task and keeps nothing.
 * - **It asks once per country that has current students, and says nothing about anybody**: the address holds a country's
 *   code and a number, the client's name holds no address of this site, and no cookie goes along.
 * - **What comes back is a stranger's**: every field is checked for its type, its length and its sense, a title is plain
 *   text, and a link is taken only when it is `https` and on a host of the one list.
 * - **A reading that fails keeps the last good list**, country by country, and a list older than seven days is not shown.
 * - **One answer that is no list is a failure, not an empty list.**
 * - **WordCamps come from a second list**, in the same reading. A failure of one list never touches the other, and of that
 *   list's people nothing is asked and nothing kept.
 * - **An event that has begun stays until its last day is over**, though WordPress.org's list drops it a day after its start.
 * - **The switch is asked again before anything is written**, and two readings at once keep the newer list.
 *
 * Nothing here asks the network: the request is a stub that hands back invented answers (bin/stubs/community-events.php).
 *
 * Run from the plugin root:  php bin/test-community-events.php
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

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$GLOBALS['cron']     = array();
$GLOBALS['hooks']    = array();
$GLOBALS['asked']    = array();
$GLOBALS['answers']  = array();
$GLOBALS['tick']     = 0;
$GLOBALS['during']   = null; // Something that happens elsewhere while the reading waits for an answer.
$GLOBALS['books']    = true; // Whether WordPress can book a task.
$GLOBALS['saves']    = 0;
$GLOBALS['cached']   = array(); // What this request read of an option before another one changed it.

function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function add_action( $hook, $call ) { $GLOBALS['hooks'][ $hook ][] = $call; }
function get_option( $name, $default = false ) { return $GLOBALS['cached'][ $name ] ?? $GLOBALS['opts'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { ++$GLOBALS['saves']; $GLOBALS['opts'][ $name ] = $value; $GLOBALS['autoload'][ $name ] = $autoload; unset( $GLOBALS['cached'][ $name ] ); return true; }
function wp_cache_delete( $name, $group = '' ) { unset( $GLOBALS['cached'][ $name ] ); return true; }
function maybe_unserialize( $value ) { return is_string( $value ) && 0 === strpos( $value, 'a:' ) ? unserialize( $value ) : $value; }
/** The database: the options as they are now, whatever this request has read of them. */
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
function wp_schedule_event( $at, $every, $hook ) { if ( ! $GLOBALS['books'] ) { return false; } $GLOBALS['cron'][ $hook ] = array( 'at' => $at, 'every' => $every ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); return 1; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_parse_url( $url ) { return parse_url( $url ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) ); }
function remove_accents( $text ) { return strtr( $text, array( 'ô' => 'o', 'ã' => 'a', 'é' => 'e', 'í' => 'i' ) ); }
function wp_safe_remote_get( $url, $args = array() ) {
	$camps = 0 === strpos( $url, 'https://central.wordcamp.org/' );
	$GLOBALS[ $camps ? 'asked_camps' : 'asked' ][] = array( $url, $args );
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
	$answer = $camps ? ( $GLOBALS['answers']['camps'] ?? array( 200, '[]' ) ) : ( $GLOBALS['answers'][ $query['country'] ] ?? array( 200, ce_answer( array() ) ) );
	if ( $GLOBALS['during'] ) { $during = $GLOBALS['during']; $GLOBALS['during'] = null; $during(); }
	WPCPM_Community_Events::set_clock( WPCPM_Community_Events::now() + $GLOBALS['tick'] );
	return $answer;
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
	public static $rows = array();
	public static function rows() { return self::$rows; }
}
class WPCPM_Roster_Index {
	public static $counts = array();
	public static function current_counts( array $ids ): array { return array_intersect_key( self::$counts, array_flip( $ids ) ); }
}

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

if ( ! is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events.php' ) ) {
	echo "FAIL the class WPCPM_Community_Events is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-groups.php';

/** 15 January 2027, 08:00 UTC. */
const NOW = 1800000000;

/** Start again: nothing kept, nothing booked, nothing asked, the clock at NOW, two countries with students. */
function fresh( array $answers = array() ) {
	$GLOBALS['opts']                = array();
	$GLOBALS['cron']                = array();
	$GLOBALS['asked']               = array();
	$GLOBALS['asked_camps']         = array();
	$GLOBALS['tick']                = 0;
	$GLOBALS['during']              = null;
	$GLOBALS['cached']              = array();
	$GLOBALS['books']               = true;
	$GLOBALS['saves']               = 0;
	$GLOBALS['answers']             = $answers;
	WPCPM_Settings::$on             = true;
	WPCPM_Settings::$stored         = true;
	WPCPM_Institutions_Index::$rows = array(
		'recA' => array( 'country_name' => 'Poland', 'city' => 'Example City' ),
		'recB' => array( 'country_name' => 'India', 'city' => 'Other City' ),
		'recC' => array( 'country_name' => 'Spain', 'city' => 'Third City' ),
	);
	WPCPM_Roster_Index::$counts     = array( 'recA' => 3, 'recB' => 1, 'recC' => 0 );
	WPCPM_Community_Events::set_clock( NOW );
}
/** What is kept of one answer: the events, by the reader's own way through. */
function kept_of( $body, int $status = 200 ) {
	fresh( array( 'PL' => array( $status, $body ) ) );
	WPCPM_Community_Events::run();
	$lists = WPCPM_Community_Events::lists();
	return isset( $lists['PL'] ) ? $lists['PL']['events'] : null;
}
/** An event as the reader keeps it. */
function kept_one(): array { return array( 'title' => 'Kept one', 'url' => 'https://events.wordpress.org/group/example/event/kept/', 'service' => 'wordpress', 'group' => '', 'start' => NOW + 90000, 'end' => NOW + 97200, 'days' => array(), 'place' => 'Example City', 'online' => false, 'country' => 'PL', 'lat' => 52.0, 'lng' => 21.0 ); }
function titles_of( $events ) { return null === $events ? null : array_column( $events, 'title' ); }

echo "=== The switch ===\n";

fresh();
WPCPM_Settings::$on = false;
WPCPM_Community_Events::schedule();
WPCPM_Community_Events::run();
ck( 'switched off: nothing is booked, nobody is asked, nothing is kept', array( $GLOBALS['cron'], $GLOBALS['asked'], $GLOBALS['asked_camps'], $GLOBALS['opts'] ), array( array(), array(), array(), array() ) );

fresh();
WPCPM_Community_Events::schedule();
ck( 'switched on: the reading is booked at once, twice a day, and no page asks for it', array( $GLOBALS['cron'], $GLOBALS['asked'] ), array( array( WPCPM_Community_Events::HOOK => array( 'at' => NOW, 'every' => 'twicedaily' ) ), array() ) );
WPCPM_Community_Events::set_clock( NOW + 50 );
WPCPM_Community_Events::schedule();
ck( 'and stays where it was booked', $GLOBALS['cron'][ WPCPM_Community_Events::HOOK ]['at'], NOW );
WPCPM_Community_Events::run();
ck( 'what is kept is one option that is not loaded with every page', array( array_keys( $GLOBALS['opts'] ), $GLOBALS['autoload'][ WPCPM_Community_Events::OPTION ] ), array( array( WPCPM_Community_Events::OPTION ), false ) );
WPCPM_Settings::$on = false;
WPCPM_Community_Events::schedule();
ck( 'switched off again: the booked reading and the list go', array( $GLOBALS['cron'], $GLOBALS['opts'] ), array( array(), array() ) );

fresh();
WPCPM_Community_Events::init();
ck( 'the reading hangs on its own hook, and its booking on init', array_map( 'array_values', array( $GLOBALS['hooks'][ WPCPM_Community_Events::HOOK ] ?? array(), $GLOBALS['hooks']['init'] ?? array() ) ), array( array( array( 'WPCPM_Community_Events', 'run' ) ), array( array( 'WPCPM_Community_Events', 'schedule' ) ) ) );

echo "=== What is asked ===\n";

fresh();
WPCPM_Community_Events::run();
ck( 'once for each country with current students, and for no other', array_column( $GLOBALS['asked'], 0 ), array( 'https://api.wordpress.org/events/1.0/?country=IN&number=100', 'https://api.wordpress.org/events/1.0/?country=PL&number=100' ) );
$args = $GLOBALS['asked'][0][1];
ck( 'with a limit on the time and on the size, and no way to another address', array( $args['timeout'] > 0 && $args['timeout'] <= 10, $args['limit_response_size'] <= 1048576, $args['redirection'] ), array( true, true, 0 ) );
ck( 'under a plain name, with no address and nothing about anybody', array( $args['user-agent'], array_diff( array_keys( $args ), array( 'timeout', 'redirection', 'limit_response_size', 'user-agent' ) ) ), array( 'WPCreditsProgramManager/0.0.0', array() ) );

fresh();
WPCPM_Institutions_Index::$rows['recC']['country_name'] = 'Atlantis';
WPCPM_Institutions_Index::$rows['recD']                 = array( 'country_name' => ' poland ', 'city' => 'Fourth City' );
WPCPM_Institutions_Index::$rows['recE']                 = array( 'country_name' => 'Ivory Coast (Cote d’Ivoire)' );
WPCPM_Roster_Index::$counts                             = array( 'recA' => 3, 'recC' => 2, 'recD' => 1, 'recE' => 1 );
ck( 'two schools of one country are one question; a name is found without its case and accents; one with no code is not asked about', WPCPM_Community_Events::countries(), array( 'CI' => 'Ivory Coast (Côte d’Ivoire)', 'PL' => 'Poland' ) );
$names = array_keys( require WPCPM_PLUGIN_DIR . 'includes/data/country-regions.php' );
$codes = require WPCPM_PLUGIN_DIR . 'includes/data/country-codes.php';
ck( 'every country the plugin ships has a code of its own, two capital letters', array( array_values( array_diff( $names, array_keys( $codes ) ) ), count( $codes ) === count( array_unique( $codes ) ), array_values( preg_grep( '/^[A-Z]{2}$/', $codes, PREG_GREP_INVERT ) ) ), array( array(), true, array() ) );

echo "=== A good answer ===\n";

$one = kept_of( ce_answer( array( ce_event( array( 'start' => NOW + 7200 ) ) ) ) );
ck( 'an event is kept with what the page needs, and nothing else', $one, array( array(
	'title'   => 'Example evening',
	'url'     => 'https://events.wordpress.org/group/example-city/event/example-evening/',
	'service' => 'wordpress',
	'group'   => 'WordPress Example City',
	'start'   => NOW + 7200,
	'end'     => NOW + 14400,
	'day'     => '2027-01-15',
	'days'    => array(),
	'place'   => 'Example City, Example Country',
	'online'  => false,
	'country' => 'PL',
	'lat'     => 52.0,
	'lng'     => 21.0,
) ) );
ck( 'an answer with no events is a good one', kept_of( ce_answer( array() ) ), array() );

$online = kept_of( ce_answer( array( ce_event( array( 'start' => NOW + 7200, 'location' => array( 'location' => 'Online' ) ) ) ) ) );
ck( 'an online event is told by its place, and has none', array( $online[0]['online'], $online[0]['place'] ), array( true, '' ) );

$services = kept_of( ce_answer( array(
	ce_event( array( 'start' => NOW + 10, 'url' => 'https://www.meetup.com/example-group/events/1/' ) ),
	ce_camp( '2027-02-13', '2027-02-14' ),
	ce_camp( '2027-02-15', '2027-02-15', array( 'title' => 'Campus Connect Example', 'url' => 'https://events.wordpress.org/campusconnect/2027/example/' ) ),
) ) );
ck( 'each has the service its button names: Meetup.com by its host, and a WordCamp or a Campus Connect has its own page', array_column( $services, 'service' ), array( 'meetup', 'page', 'page' ) );
ck( 'a whole-day event keeps its own days, wherever it is read', array_column( $services, 'days' ), array( array(), array( '2027-02-13', '2027-02-14' ), array( '2027-02-15', '2027-02-15' ) ) );

echo "=== A day that changes over midnight in another zone ===\n";

// 23:30 in Warsaw on 20 January is 04:00 on 21 January in Kolkata; the moment is one.
$late = ( new DateTime( '2027-01-20 23:30:00', new DateTimeZone( 'Europe/Warsaw' ) ) )->getTimestamp();
$read = kept_of( ce_answer( array( ce_event( array( 'start' => $late, 'hours' => 1 ) ) ) ) );
$days = array();
foreach ( array( 'Europe/Warsaw', 'Asia/Kolkata' ) as $zone ) {
	$days[] = ( new DateTime( '@' . $read[0]['start'] ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'Y-m-d H:i' );
}
ck( 'an evening event is the moment it is, so its day is the reader\'s', array( $days, $read[0]['days'] ), array( array( '2027-01-20 23:30', '2027-01-21 04:00' ), array() ) );
// The last day of a WordCamp in Honolulu ends 10 hours after that day ends in UTC.
$camp = kept_of( ce_answer( array( ce_camp( '2027-01-14', '2027-01-14', array(), 'Pacific/Honolulu' ) ) ) );
ck( 'a whole-day event is not over before its last day ends where it is', titles_of( $camp ), array( 'WordCamp Example' ) );
ck( 'and is over after it', WPCPM_Community_Events::is_over( $camp[0], ( new DateTime( '2027-01-15 00:00:00', new DateTimeZone( 'Pacific/Honolulu' ) ) )->getTimestamp() ) );

echo "=== What is past ===\n";

ck( 'an event that is over is dropped, one that runs now is kept', titles_of( kept_of( ce_answer( array(
	ce_event( array( 'title' => 'Over', 'start' => NOW - 7200 ) ),
	ce_event( array( 'title' => 'Running', 'start' => NOW - 3600 ) ),
) ) ) ), array( 'Running' ) );

echo "=== A stranger's fields ===\n";

$title = static function ( $title ) { return titles_of( kept_of( ce_answer( array( ce_event( array( 'title' => $title, 'start' => NOW + 60 ) ), ce_event( array( 'title' => 'Beside it', 'start' => NOW + 60 ) ) ) ) ) ); };
ck( 'a script in a title goes, with what is in it', $title( 'Example<script>alert(1)</script> evening' ), array( 'Example evening', 'Beside it' ) );
ck( 'a tag goes and its words stay; an entity is the letter it stands for; runs of spaces are one', $title( "<b>Tea</b> &amp;\n  talk" ), array( 'Tea & talk', 'Beside it' ) );
ck( 'a title of 300 letters is cut to 200', mb_strlen( $title( str_repeat( 'ż', 300 ) )[0] ), 200 );
foreach ( array( 'nothing' => '', 'only a tag' => '<br>', 'a number' => 12, 'a list' => array( 'x' ), 'null' => null ) as $what => $value ) {
	ck( "a title that is $what leaves the event out", $title( $value ), array( 'Beside it' ) );
}

$url = static function ( $url ) { return titles_of( kept_of( ce_answer( array( ce_event( array( 'url' => $url, 'start' => NOW + 60 ) ), ce_event( array( 'title' => 'Beside it', 'start' => NOW + 60 ) ) ) ) ) ); };
foreach ( array(
	'on a strange host'                         => 'https://example.test/event/',
	'on a host that only ends like ours'        => 'https://evilwordcamp.org/2027/',
	'on a host that only begins like ours'      => 'https://events.wordpress.org.example.test/',
	'on the bare wordcamp.org'                  => 'https://wordcamp.org/',
	'on another part of WordPress.org'          => 'https://profiles.wordpress.org/example/',
	'without https'                             => 'http://events.wordpress.org/group/example/',
	'that is a script'                          => 'javascript:alert(1)//events.wordpress.org/',
	'with somebody\'s name in front of the host' => 'https://events.wordpress.org@example.test/',
	// In two parts, for the whole would read as an email address to the release's scan. Nobody has it.
	'with a sign-in on our host'                => 'https://user:pass' . '@events.wordpress.org/',
	'with a port'                               => 'https://events.wordpress.org:8443/',
	'with no scheme'                            => '//events.wordpress.org/group/example/',
	'with a space and a quote'                  => 'https://events.wordpress.org/" onclick="x',
	'of 600 letters'                            => 'https://events.wordpress.org/' . str_repeat( 'a', 600 ),
	'that is a list'                            => array( 'https://events.wordpress.org/' ),
) as $what => $value ) {
	ck( "a link $what leaves the event out", $url( $value ), array( 'Beside it' ) );
}
ck( 'a host in capitals is the same host', $url( 'https://Events.WordPress.org/group/example/' ), array( 'Example evening', 'Beside it' ) );

$when = static function ( array $over ) { return titles_of( kept_of( ce_answer( array( $over + ce_event( array( 'start' => NOW + 60 ) ), ce_event( array( 'title' => 'Beside it', 'start' => NOW + 60 ) ) ) ) ) ); };
foreach ( array(
	'a start that is a text'                  => array( 'start_unix_timestamp' => '1800000060' ),
	'no start'                                => array( 'start_unix_timestamp' => null ),
	'a start ten years from now'              => array( 'start_unix_timestamp' => NOW + 10 * 31536000, 'end_unix_timestamp' => NOW + 10 * 31536000 ),
	'an end before its start'                 => array( 'end_unix_timestamp' => NOW - 7200 ),
	'an end 201 days after its start'         => array( 'end_unix_timestamp' => NOW + 201 * 86400 ),
	'a day that is no day'                    => array( 'date' => '2027-02-31 00:00:00', 'end_date' => '2027-02-31 00:00:00' ),
	'a day that is a script'                  => array( 'date' => '<script>', 'end_date' => '<script>' ),
	'no place at all'                         => array( 'location' => null ),
) as $what => $over ) {
	ck( "$what leaves the event out", $when( $over ), array( 'Beside it' ) );
}
ck( 'an event with no end ends when it starts', kept_of( ce_answer( array( array( 'end_unix_timestamp' => null ) + ce_event( array( 'start' => NOW + 60 ) ) ) ) )[0]['end'], NOW + 60 );

$where = static function ( array $place ) { $events = kept_of( ce_answer( array( ce_event( array( 'start' => NOW + 60, 'location' => $place ) ) ) ) ); return array( $events[0]['place'], $events[0]['lat'], $events[0]['lng'] ); };
ck( 'a place is plain text of 120 letters at most', $where( array( 'location' => '<i>' . str_repeat( 'x', 200 ) . '</i>' ) )[0], str_repeat( 'x', 120 ) );
foreach ( array( 'a text' => array( 'latitude' => '52' ), 'off the globe' => array( 'latitude' => 152.0 ), 'zero and zero' => array( 'latitude' => 0, 'longitude' => 0 ), 'missing' => array( 'longitude' => null ) ) as $what => $place ) {
	ck( "coordinates that are $what are none, and the event stays", $where( $place ), array( 'Example City, Example Country', null, null ) );
}
ck( 'a group\'s name that is no text is none', kept_of( ce_answer( array( ce_event( array( 'meetup' => array( 1 ), 'start' => NOW + 60 ) ) ) ) )[0]['group'], '' );

ck( 'a title of letters nobody can see is no title', array( $title( "\u{200B}\u{200B}" ), $title( "\u{FEFF}\u{2060}\u{00AD}" ), $title( "\u{3164}\u{115F} \u{2800}" ), $title( '&#8203;&zwnj;' ) ), array_fill( 0, 4, array( 'Beside it' ) ) );
ck( 'a title with such a letter between others keeps it: Persian is written with one', $title( "\u{0645}\u{06CC}\u{200C}\u{0634}\u{0648}\u{062F}" )[0], "\u{0645}\u{06CC}\u{200C}\u{0634}\u{0648}\u{062F}" );
ck( 'a < that opens no tag is a letter of the title', array( $title( '1 <3 WordPress' )[0], $title( '1 &lt;3 WordPress' )[0], $title( 'a < b <b>c</b>' )[0] ), array( '1 <3 WordPress', '1 <3 WordPress', 'a < b c' ) );
ck( 'markup written as entities goes too', array( $title( 'Tea &lt;img src=x onerror=alert(1)&gt; talk' )[0], $title( 'Tea &lt;script&gt;alert(1)&lt;/script&gt; talk' )[0] ), array( 'Tea talk', 'Tea talk' ) );
ck( 'a sign that turns the reading direction goes', $title( "Tea \u{202E}klat\u{202C} \u{2066}time\u{2069}" )[0], 'Tea klat time' );

echo "=== Another country, and days that do not fit ===\n";

$from = static function ( array $place, array $over = array() ) { return titles_of( kept_of( ce_answer( array( ce_event( $over + array( 'start' => NOW + 60, 'location' => $place ) ), ce_event( array( 'title' => 'Beside it', 'start' => NOW + 60 ) ) ) ) ) ); };
ck( 'an event in another country is not one of the country asked about', $from( array( 'location' => 'Other City, Nigeria', 'country' => 'NG' ) ), array( 'Beside it' ) );
ck( 'its own code counts whatever its case, and an event without one belongs to the answer', array( $from( array( 'country' => 'Pl' ) ), $from( array( 'country' => null ) ), $from( array( 'country' => '<b>' ) ) ), array_fill( 0, 3, array( 'Example evening', 'Beside it' ) ) );
ck( 'an online event from another country stays, under its own country', array_column( kept_of( ce_answer( array( ce_event( array( 'start' => NOW + 60, 'location' => array( 'location' => 'online', 'country' => 'KE' ) ) ) ) ) ), 'country' ), array( 'KE' ) );
ck( 'an answer whose events are all in another country is a good one with none', kept_of( ce_answer( array( ce_event( array( 'start' => NOW + 60, 'location' => array( 'country' => 'NG' ) ) ) ) ) ), array() );

$camp_days = static function ( array $over ) { return titles_of( kept_of( ce_answer( array( $over + ce_camp( '2027-01-16', '2027-01-17' ), ce_event( array( 'title' => 'Beside it', 'start' => NOW + 60 ) ) ) ) ) ); };
ck( 'whole days that are not the days of the event\'s own time leave it out', array( $camp_days( array( 'end_date' => '9999-12-31 00:00:00' ) ), $camp_days( array( 'date' => '1999-01-16 00:00:00', 'end_date' => '1999-01-17 00:00:00' ) ), $camp_days( array( 'date' => '2027-01-15 00:00:00' ) ) ), array_fill( 0, 3, array( 'Beside it' ) ) );
ck( 'and fit in every zone', array( count( kept_of( ce_answer( array( ce_camp( '2027-01-16', '2027-01-17', array(), 'Pacific/Kiritimati' ) ) ) ) ), count( kept_of( ce_answer( array( ce_camp( '2027-01-16', '2027-01-17', array(), 'Pacific/Pago_Pago' ) ) ) ) ) ), array( 1, 1 ) );
$night = ( new DateTime( '2027-01-20 00:00:00', new DateTimeZone( 'Asia/Tokyo' ) ) )->getTimestamp();
ck( 'a meetup from midnight to midnight is a meetup, with its time', kept_of( ce_answer( array( ce_event( array( 'start' => $night, 'hours' => 24 ), 'Asia/Tokyo' ) ) ) )[0]['days'], array() );

echo "=== An event that has begun ===\n";

// From 10 January to 31 May: the first reading sees it, a later one does not, for WordPress.org names only what began yesterday or later.
$long = ce_camp( '2027-01-15', '2027-05-31', array( 'title' => 'Campus Connect Example', 'url' => 'https://events.wordpress.org/campusconnect/2027/example/' ) );
ck( 'an event of five months is an event, also as the only one of its country', titles_of( kept_of( ce_answer( array( $long ) ) ) ), array( 'Campus Connect Example' ) );
$next = static function ( int $now, array $events, int $status = 200 ) { WPCPM_Community_Events::set_clock( $now ); $GLOBALS['answers']['PL'] = array( $status, ce_answer( $events ) ); WPCPM_Community_Events::run(); return titles_of( WPCPM_Community_Events::lists()['PL']['events'] ); };
$soon = ce_event( array( 'title' => 'Another', 'start' => NOW + 200 * 86400 ) );
ck( 'a later reading that no longer names it keeps it until its last day is over', array( $next( NOW + 5 * 86400, array( $soon ) ), $next( NOW + 9 * 86400, array() ), $next( ( new DateTime( '2027-05-31 23:00:00', new DateTimeZone( 'Europe/Warsaw' ) ) )->getTimestamp(), array() ), $next( ( new DateTime( '2027-06-01 00:00:00', new DateTimeZone( 'Europe/Warsaw' ) ) )->getTimestamp(), array() ) ), array( array( 'Another', 'Campus Connect Example' ), array( 'Campus Connect Example' ), array( 'Campus Connect Example' ), array() ) );
kept_of( ce_answer( array( ce_event( array( 'title' => 'Called off', 'start' => NOW + 90000 ) ), $long ) ) );
ck( 'an event that had not begun goes with the reading that no longer names it', $next( NOW + 3600, array( $long ) ), array( 'Campus Connect Example' ) );
ck( 'and one that is named again stands once, as it is named now', $next( NOW + 7200, array( array( 'title' => 'New name' ) + $long ) ), array( 'New name' ) );
ck( 'an event of 201 days is left out, and its answer is still a good one', kept_of( ce_answer( array( ce_event( array( 'start' => NOW + 60, 'hours' => 201 * 24 ) ) ) ) ), array() );

echo "=== An answer that is no list ===\n";

$good = ce_answer( array( ce_event( array( 'start' => NOW + 90000 ) ) ) );
$bad  = array(
	'broken JSON'                       => array( 200, substr( $good, 0, -20 ) ),
	'an empty body'                     => array( 200, '' ),
	'a page of HTML'                    => array( 200, '<html>Example</html>' ),
	'a text'                            => array( 200, '"events"' ),
	'no events in it'                   => array( 200, '{"error":null}' ),
	'events that are a text'            => array( 200, '{"events":"none"}' ),
	'an error beside the events'        => array( 200, '{"error":"invalid_request","events":[]}' ),
	'events of which none has the shape' => array( 200, '{"error":null,"events":[{"name":"Example"},"x",3]}' ),
	'a 500'                             => array( 500, $good ),
	'a redirect'                        => array( 302, '' ),
	'a timeout'                         => new WP_Error( 'http_request_failed' ),
);
foreach ( $bad as $what => $answer ) {
	fresh( array( 'PL' => array( 200, $good ) ) );
	WPCPM_Community_Events::run();
	WPCPM_Community_Events::set_clock( NOW + 43200 );
	$GLOBALS['answers']['PL'] = $answer;
	WPCPM_Community_Events::run();
	$record = WPCPM_Community_Events::record();
	ck( "$what keeps the last good list of that country, and its time, and says that the last reading failed", array( titles_of( WPCPM_Community_Events::lists()['PL']['events'] ), $record['countries']['PL']['at'], $record['countries']['PL']['failed'], $record['countries']['IN']['at'], $record['countries']['IN']['failed'] ), array( array( 'Example evening' ), NOW, true, NOW + 43200, false ) );
}
ck( 'a country whose events all have a strange link has a good answer with none', kept_of( ce_answer( array( ce_event( array( 'url' => 'https://example.test/', 'start' => NOW + 60 ) ) ) ) ), array() );

echo "=== While a reading is under way ===\n";

fresh( array( 'PL' => array( 200, $good ) ) );
$GLOBALS['during'] = static function () { WPCPM_Settings::$stored = false; }; // Another request saves the switch; this one still has it on.
WPCPM_Community_Events::run();
ck( 'switched off while the answers come in: nothing is written, and nothing more is asked', array( $GLOBALS['opts'], $GLOBALS['asked'] ), array( array(), array() ) );

fresh( array( 'PL' => array( 200, $good ), 'IN' => array( 200, $good ), 'camps' => array( 200, json_encode( array( ce_wordcamp() ) ) ) ) );
// The WordCamps answer, then India; in the middle of the question about Poland the host ends the request.
$GLOBALS['during'] = static function () { $GLOBALS['during'] = static function () { $GLOBALS['during'] = static function () { throw new RuntimeException( 'cut off' ); }; }; };
try {
	WPCPM_Community_Events::run();
	$ended = true;
} catch ( RuntimeException $e ) {
	$ended = false;
}
$kept             = array( $ended, array_keys( WPCPM_Community_Events::lists() ), titles_of( WPCPM_Community_Events::camps() ) );
$GLOBALS['asked'] = array();
WPCPM_Community_Events::set_clock( NOW + 43200 );
WPCPM_Community_Events::run();
ck( 'cut off in the middle: what was answered by then is kept, and the next reading begins with the country that was not reached', array( $kept, substr( $GLOBALS['asked'][0][0], -13, 2 ) ), array( array( false, array( 'IN' ), array( 'WordCamp Example 2027' ) ), 'PL' ) );

fresh( array( 'PL' => array( 500, '' ), 'IN' => array( 500, '' ) ) );
$GLOBALS['during'] = static function () use ( $good ) {
	$GLOBALS['cached'][ WPCPM_Community_Events::OPTION ] = array(); // What the first reading has read of it.
	$GLOBALS['opts'][ WPCPM_Community_Events::OPTION ]   = array(
		'v'         => WPCPM_Community_Events::SHAPE,
		'since'     => NOW - 500,
		'tried'     => NOW + 5,
		'countries' => array( 'PL' => array( 'name' => 'Poland', 'since' => NOW - 500, 'tried' => NOW + 5, 'at' => NOW + 5, 'failed' => false, 'events' => array( kept_one() ) ) ),
		'camps'     => array( 'since' => NOW - 500, 'tried' => NOW + 5, 'at' => NOW + 5, 'failed' => false, 'events' => array( kept_one() ) ),
	);
};
$GLOBALS['answers']['camps'] = array( 500, '' );
WPCPM_Community_Events::run();
ck( 'a second reading ended well meanwhile: its lists stay, and so does when the events were switched on', array( titles_of( WPCPM_Community_Events::lists()['PL']['events'] ), titles_of( WPCPM_Community_Events::camps() ), WPCPM_Community_Events::record()['countries']['PL']['failed'], WPCPM_Community_Events::record()['since'], WPCPM_Community_Events::record()['countries']['IN']['failed'] ), array( array( 'Kept one' ), array( 'Kept one' ), false, NOW - 500, true ) );

echo "=== The second list: WordCamps ===\n";

/** What is kept of one answer of the list of WordCamps. */
$camps = static function ( $body, int $status = 200 ) { fresh( array( 'camps' => array( $status, is_string( $body ) ? $body : json_encode( $body ) ) ) ); WPCPM_Community_Events::run(); return WPCPM_Community_Events::camps(); };
$read  = $camps( array( ce_wordcamp() ) );
ck( 'it is asked once in the same reading, for its scheduled WordCamps', array( count( $GLOBALS['asked_camps'] ), count( $GLOBALS['asked'] ), strtok( $GLOBALS['asked_camps'][0][0], '?' ) ), array( 1, 2, 'https://central.wordcamp.org/wp-json/wp/v2/wordcamps' ) );
parse_str( (string) parse_url( $GLOBALS['asked_camps'][0][0], PHP_URL_QUERY ), $query );
ck( 'and only for the fields that are read, so nothing about its people is sent', $query, array( 'per_page' => '100', 'status' => 'wcpt-scheduled', '_fields' => array( 'title', 'Start Date (YYYY-mm-dd)', 'End Date (YYYY-mm-dd)', 'Location', 'URL', 'Event Timezone', 'Virtual event only', 'Hide from Event Feeds' ) ) );
ck( 'with the same limits and the same plain name', $GLOBALS['asked_camps'][0][1], $GLOBALS['asked'][0][1] );
$first = ( new DateTime( '2027-02-13 00:00:00', new DateTimeZone( 'Europe/Warsaw' ) ) )->getTimestamp();
ck( 'a WordCamp is kept with its title, its days, its place and its address, in the shape of the other events', $read, array( array(
	'title'   => 'WordCamp Example 2027',
	'url'     => 'https://example.wordcamp.org/2027/',
	'service' => 'page',
	'group'   => '',
	'start'   => $first,
	'end'     => $first + 86400,
	'day'     => '2027-02-13',
	'days'    => array( '2027-02-13', '2027-02-14' ),
	'place'   => 'Example City, Poland',
	'online'  => false,
	'country' => 'PL',
	'lat'     => null,
	'lng'     => null,
) ) );
$all = serialize( $GLOBALS['opts'] );
ck( 'of its people nothing is kept: no name, no account, no address, no number', array_filter( array( 'Organizer', 'organizer', 'Wrangler', 'Street', '@', '+00', '4711', 'example-slug', '150' ), static function ( $word ) use ( $all ) { return false !== strpos( $all, $word ); } ), array() );
ck( 'one day is its first and its last', $camps( array( ce_wordcamp( 'WordCamp Example', '2027-02-13', '' ) ) )[0]['days'], array( '2027-02-13', '2027-02-13' ) );
ck( 'one that is only online has no place', array_intersect_key( $camps( array( ce_wordcamp( 'WordCamp Example', '2027-02-13', '', array( 'Virtual event only' => '1' ) ) ) )[0], array( 'place' => 1, 'online' => 1 ) ), array( 'place' => '', 'online' => true ) );
ck( 'a country the plugin has no code for is none, and the place stays', array_intersect_key( $camps( array( ce_wordcamp( 'WordCamp Example', '2027-02-13', '', array( 'Location' => 'Example City, Atlantis' ) ) ) )[0], array( 'place' => 1, 'country' => 1 ) ), array( 'place' => 'Example City, Atlantis', 'country' => '' ) );
ck( 'only WordCamps and the three flagship events are taken, each on a wordcamp.org site of its own', titles_of( $camps( array(
	ce_wordcamp( 'WordPress Campus Connect Example', '2027-02-13', '', array( 'URL' => 'https://events.wordpress.org/campusconnect/2027/example/' ) ),
	ce_wordcamp( 'Campus Connect Example', '2027-02-13', '' ),
	ce_wordcamp( 'WordCamp on Meetup.com', '2027-02-13', '', array( 'URL' => 'https://www.meetup.com/example/events/1/' ) ),
	ce_wordcamp( 'Example flagship', '2027-02-13', '', array( 'URL' => 'https://europe.wordcamp.org/2027/' ) ),
	ce_wordcamp( 'wordcamp example' ),
) ) ), array( 'Example flagship', 'wordcamp example' ) );
ck( 'which of them are flagship events', array_map( array( 'WPCPM_Community_Events', 'camp_of' ), array_map( static function ( $url, $title ) { return array( 'url' => $url, 'title' => $title ); }, array( 'https://europe.wordcamp.org/2027/', 'https://US.wordcamp.org/2027/', 'https://asia.wordcamp.org/2027/', 'https://notasia.wordcamp.org/2027/', 'https://events.wordpress.org/group/example/', 'https://example.wordcamp.org/2027/' ), array( 'Any', 'Any', 'Any', 'WordCamp Example', 'WordCamp Example', 'Volunteers evening' ) ) ), array( 'flagship', 'flagship', 'flagship', 'camp', '', '' ) );

$camp = static function ( array $over, string $title = 'WordCamp Example' ) use ( $camps ) { return titles_of( $camps( array( ce_wordcamp( $title, '2027-02-13', '2027-02-14', $over ), ce_wordcamp( 'WordCamp Beside It', '2027-02-13', '' ) ) ) ); };
foreach ( array(
	'on a strange host'                          => array( 'URL' => 'https://example.test/wordcamp/' ),
	'on a host that only ends like ours'         => array( 'URL' => 'https://evilwordcamp.org/2027/' ),
	'on the bare wordcamp.org'                   => array( 'URL' => 'https://wordcamp.org/' ),
	'without https'                              => array( 'URL' => 'http://example.wordcamp.org/2027/' ),
	'that is a script'                           => array( 'URL' => 'javascript:alert(1)//example.wordcamp.org/' ),
	'with a name in front of the host'           => array( 'URL' => 'https://example.wordcamp.org@example.test/' ),
	'with a port'                                => array( 'URL' => 'https://example.wordcamp.org:8443/' ),
	'with a quote'                               => array( 'URL' => 'https://example.wordcamp.org/" onclick="x' ),
	'of 600 letters'                             => array( 'URL' => 'https://example.wordcamp.org/' . str_repeat( 'a', 600 ) ),
	'that is a list'                             => array( 'URL' => array( 'https://example.wordcamp.org/' ) ),
	'that is not there'                          => array( 'URL' => null ),
) as $what => $over ) {
	ck( "a WordCamp with a link $what is left out", $camp( $over ), array( 'WordCamp Beside It' ) );
}
foreach ( array(
	'a title that is a text'            => array( 'title' => 'WordCamp Example' ),
	'a title that is a list'            => array( 'title' => array( 'rendered' => array( 'x' ) ) ),
	'an invisible title'                => array( 'title' => array( 'rendered' => "\u{200B}" ) ),
	'a first day that is a word'        => array( 'Start Date (YYYY-mm-dd)' => 'tomorrow' ),
	'a first day with a minus'          => array( 'Start Date (YYYY-mm-dd)' => '-1800000000' ),
	'a first day of thirty digits'      => array( 'Start Date (YYYY-mm-dd)' => str_repeat( '9', 30 ) ),
	'no first day'                      => array( 'Start Date (YYYY-mm-dd)' => '' ),
	'a first day ten years from now'    => array( 'Start Date (YYYY-mm-dd)' => (string) ( NOW + 10 * 31536000 ), 'End Date (YYYY-mm-dd)' => '' ),
	'a last day before the first'       => array( 'End Date (YYYY-mm-dd)' => (string) NOW ),
	'a last day a year after the first' => array( 'End Date (YYYY-mm-dd)' => (string) ( NOW + 400 * 86400 ) ),
	'a wish to stay off the lists'      => array( 'Hide from Event Feeds' => '1' ),
) as $what => $over ) {
	ck( "a WordCamp with $what is left out", $camp( $over ), array( 'WordCamp Beside It' ) );
}
$odd = $camps( array( ce_wordcamp( 'WordCamp <b>Example</b><script>alert(1)</script> &amp; Friends', '2027-02-13', '', array( 'Location' => '<i>Example City</i>, Poland', 'Event Timezone' => '<script>' ) ) ) );
ck( 'its texts are made plain as the others, and a zone that is none is read as UTC', array( $odd[0]['title'], $odd[0]['place'], $odd[0]['start'] ), array( 'WordCamp Example & Friends', 'Example City, Poland', gmmktime( 0, 0, 0, 2, 13, 2027 ) ) );
ck( 'a number in place of a text, as the list may have for a day, is read', $camps( array( ce_wordcamp( 'WordCamp Example', '', '', array( 'Start Date (YYYY-mm-dd)' => gmmktime( 0, 0, 0, 2, 13, 2027 ) ) ) ) )[0]['days'], array( '2027-02-13', '2027-02-13' ) );
$running = $camps( array( ce_wordcamp( 'WordCamp Running', '2027-01-14', '2027-01-16' ), ce_wordcamp( 'WordCamp Over', '2027-01-13', '2027-01-14' ) ) );
ck( 'one that runs is there, one that is over is not', titles_of( $running ), array( 'WordCamp Running' ) );
$GLOBALS['answers']['camps'] = array( 200, '[]' );
WPCPM_Community_Events::set_clock( NOW + 3600 );
WPCPM_Community_Events::run();
ck( 'and it stays until its last day is over, though the list no longer has it', titles_of( WPCPM_Community_Events::camps() ), array( 'WordCamp Running' ) );

foreach ( array(
	'broken JSON'                => array( 200, '[{"title":' ),
	'an empty body'              => array( 200, '' ),
	'a page of HTML'             => array( 200, '<html>Example</html>' ),
	'an error in place of a list' => array( 200, '{"code":"rest_no_route","message":"Example","data":{"status":404}}' ),
	'an empty object'            => array( 200, '{}' ),
	'nothing in the shape of one' => array( 200, '[{"name":"Example"},"x",3]' ),
	'a 403'                      => array( 403, '[]' ),
	'a redirect'                 => array( 302, '' ),
	'a timeout'                  => new WP_Error( 'http_request_failed' ),
) as $what => $answer ) {
	fresh( array( 'PL' => array( 200, $good ), 'camps' => array( 200, json_encode( array( ce_wordcamp() ) ) ) ) );
	WPCPM_Community_Events::run();
	WPCPM_Community_Events::set_clock( NOW + 43200 );
	$GLOBALS['answers']['camps'] = $answer;
	WPCPM_Community_Events::run();
	$record = WPCPM_Community_Events::record();
	ck( "$what keeps its last good list, and does not touch the other one", array( titles_of( WPCPM_Community_Events::camps() ), $record['camps']['at'], $record['camps']['failed'], $record['countries']['PL']['at'], $record['countries']['PL']['failed'] ), array( array( 'WordCamp Example 2027' ), NOW, true, NOW + 43200, false ) );
}
fresh( array( 'camps' => array( 200, json_encode( array( ce_wordcamp() ) ) ), 'PL' => new WP_Error( 'x' ), 'IN' => new WP_Error( 'x' ) ) );
WPCPM_Community_Events::run();
ck( 'nor does a failure of the other one touch it', array( titles_of( WPCPM_Community_Events::camps() ), WPCPM_Community_Events::lists() ), array( array( 'WordCamp Example 2027' ), array() ) );
WPCPM_Community_Events::set_clock( NOW + 7 * 86400 );
ck( 'it is shown for seven days after its reading, and then not', WPCPM_Community_Events::camps(), null );

echo "=== Old lists ===\n";

fresh( array( 'PL' => array( 200, ce_answer( array( ce_event( array( 'start' => NOW + 20 * 86400 ) ) ) ) ) ) );
WPCPM_Community_Events::run();
WPCPM_Community_Events::set_clock( NOW + 7 * 86400 - 1 );
ck( 'a list is shown for seven days after its reading', array_keys( WPCPM_Community_Events::lists() ), array( 'IN', 'PL' ) );
WPCPM_Community_Events::set_clock( NOW + 7 * 86400 );
ck( 'and not after them', WPCPM_Community_Events::lists(), array() );
fresh();
ck( 'before the first reading there is no list', WPCPM_Community_Events::lists(), array() );
foreach ( array( 'a text', 5, array( 'v' => 99 ), array( 'v' => 1, 'countries' => 'x' ) ) as $value ) {
	update_option( WPCPM_Community_Events::OPTION, $value, false );
	ck( 'what somebody else left in the option is no list', WPCPM_Community_Events::lists(), array() );
}

echo "=== Many countries, and a service that is down ===\n";

fresh();
WPCPM_Roster_Index::$counts['recC'] = 1;
WPCPM_Institutions_Index::$rows += array( 'recF' => array( 'country_name' => 'Kenya' ), 'recG' => array( 'country_name' => 'Peru' ) );
WPCPM_Roster_Index::$counts += array( 'recF' => 1, 'recG' => 1 );
$GLOBALS['answers'] = array_fill_keys( array( 'ES', 'IN', 'KE', 'PE', 'PL' ), new WP_Error( 'http_request_failed' ) );
WPCPM_Community_Events::run();
ck( 'three failures in a row end the reading', count( $GLOBALS['asked'] ), 3 );
$GLOBALS['answers'] = array();
$GLOBALS['asked']   = array();
$GLOBALS['tick']    = 25;
WPCPM_Community_Events::run();
$first              = array_map( static function ( $one ) { return substr( $one[0], -13, 2 ); }, $GLOBALS['asked'] );
$GLOBALS['asked']   = array();
WPCPM_Community_Events::run();
$second = array_map( static function ( $one ) { return substr( $one[0], -13, 2 ); }, $GLOBALS['asked'] );
ck( 'a reading begins with the countries the last one did not reach, and stops after a minute; the next one goes on from there', array( $first, $second ), array( array( 'PE', 'PL' ), array( 'ES', 'IN' ) ) ); // The question for the WordCamps is in the minute too.

fresh();
WPCPM_Community_Events::run();
WPCPM_Roster_Index::$counts = array( 'recA' => 1 );
WPCPM_Community_Events::run();
ck( 'a country whose last current student left is forgotten', array_keys( WPCPM_Community_Events::record()['countries'] ), array( 'PL' ) );

echo "=== For Administrators ===\n";

fresh( array( 'PL' => array( 200, ce_answer( array( ce_event( array( 'start' => NOW + 3600 ) ), ce_event( array( 'title' => 'Another', 'start' => NOW + 90000 ) ) ) ) ) ) );
WPCPM_Community_Events::schedule();
$record = WPCPM_Community_Events::record();
ck( 'before the first reading the record says so, and nothing is late', array( $record['since'], $record['tried'], $record['countries'], $record['late'], $record['stopped'] ), array( NOW, 0, array(), false, false ) );
WPCPM_Community_Events::set_clock( NOW + 2 * 86400 + 1 );
ck( 'two days without any reading are late, and it is the reading that stopped', array( WPCPM_Community_Events::record()['late'], WPCPM_Community_Events::record()['stopped'] ), array( true, true ) );
WPCPM_Community_Events::set_clock( NOW );
WPCPM_Community_Events::run();
$record = WPCPM_Community_Events::record();
ck( 'after it: when it ran, and each country with its name, its time and how many events are ahead', array( $record['tried'], $record['late'], $record['countries'] ), array( NOW, false, array(
	'IN' => array( 'name' => 'India', 'at' => NOW, 'failed' => false, 'late' => false, 'count' => 0 ),
	'PL' => array( 'name' => 'Poland', 'at' => NOW, 'failed' => false, 'late' => false, 'count' => 2 ),
) ) );
ck( 'and the list of WordCamps beside them, in the same shape', $record['camps'], array( 'name' => 'WordCamps', 'at' => NOW, 'failed' => false, 'late' => false, 'count' => 0 ) );
WPCPM_Community_Events::set_clock( NOW + 86400 );
ck( 'an event that is over by now is not counted', WPCPM_Community_Events::record()['countries']['PL']['count'], 1 );
$GLOBALS['answers']['PL'] = array( 500, '' );
WPCPM_Community_Events::run();
ck( 'one country that gives no answer is not late for two days', WPCPM_Community_Events::record()['late'], false );
WPCPM_Community_Events::set_clock( NOW + 2 * 86400 + 1 );
WPCPM_Community_Events::run();
$record = WPCPM_Community_Events::record();
ck( 'and is after them, though the other one answers and the reading goes on', array( $record['late'], $record['stopped'], array_column( $record['countries'], 'late', 'name' ) ), array( true, false, array( 'India' => false, 'Poland' => true ) ) );

fresh();
WPCPM_Community_Events::schedule();
WPCPM_Community_Events::deactivate();
ck( 'a deactivated plugin leaves no booked reading', $GLOBALS['cron'], array() );
fresh( array( 'PL' => array( 200, ce_answer( array( ce_event( array( 'start' => NOW + 90000 ) ) ) ) ) ) );
WPCPM_Community_Events::schedule();
WPCPM_Community_Events::run();
WPCPM_Community_Events::deactivate();
WPCPM_Community_Events::set_clock( NOW + 3 * 86400 );
WPCPM_Community_Events::schedule();
$record = WPCPM_Community_Events::record();
ck( 'activated again after three days: a reading is booked at once, and until it ends nothing is late', array( $GLOBALS['cron'][ WPCPM_Community_Events::HOOK ]['at'], $record['late'], $record['stopped'], $record['countries']['PL']['at'] ), array( NOW + 3 * 86400, false, false, NOW ) );
WPCPM_Community_Events::set_clock( NOW + 5 * 86400 + 1 );
ck( 'two days later, still without one, it is', WPCPM_Community_Events::record()['late'], true );

fresh( array( 'PL' => array( 200, $good ) ) );
WPCPM_Community_Events::schedule();
WPCPM_Community_Events::run();
$GLOBALS['cron']  = array(); // The booking is gone, and WordPress cannot write another.
$GLOBALS['books'] = false;
$GLOBALS['saves'] = 0;
$late             = array();
foreach ( range( 1, 3 ) as $day ) {
	WPCPM_Community_Events::set_clock( NOW + $day * 86400 + 1 );
	WPCPM_Community_Events::schedule();
	$late[] = WPCPM_Community_Events::record()['late'];
}
ck( 'a booking that fails does not begin the count anew, and a page that tries it writes nothing', array( $late, WPCPM_Community_Events::record()['stopped'], WPCPM_Community_Events::record()['since'], $GLOBALS['saves'] ), array( array( false, true, true ), true, NOW, 0 ) );
fresh();
$GLOBALS['books'] = false;
WPCPM_Community_Events::schedule();
$first = WPCPM_Community_Events::record();
WPCPM_Community_Events::set_clock( NOW + 2 * 86400 + 1 );
WPCPM_Community_Events::schedule();
ck( 'one that fails from the first day is not late on that day, and is after two', array( $first['since'], $first['late'], WPCPM_Community_Events::record()['late'], $GLOBALS['saves'] ), array( NOW, false, true, 1 ) );

fresh( array( 'PL' => array( 200, $good ) ) );
WPCPM_Community_Events::schedule();
WPCPM_Community_Events::run();
$GLOBALS['answers']['camps'] = array( 500, '' );
WPCPM_Community_Events::set_clock( NOW + 2 * 86400 + 1 );
WPCPM_Community_Events::run();
$record = WPCPM_Community_Events::record();
ck( 'the list of WordCamps alone without a good answer for two days is late too', array( $record['late'], $record['stopped'], $record['camps']['late'], array_column( $record['countries'], 'late' ) ), array( true, false, true, array( false, false ) ) );

fresh();
WPCPM_Community_Events::run();
ck( 'an answer of a whole megabyte is not cut, and the plugin\'s main file starts the reader and stops it', array(
	$GLOBALS['asked'][0][1]['limit_response_size'],
	1 === preg_match( '/^\tWPCPM_Community_Events::init\(\);$/m', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ) ),
	1 === preg_match( '/^function wpcpm_deactivate\(\).*?^\tWPCPM_Community_Events::deactivate\(\);$.*?^}$/ms', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ) ),
), array( 1048576, true, true ) );
fresh();
WPCPM_Community_Events::schedule();
ck( 'the booking keeps its time in an option that is not loaded with every page', $GLOBALS['autoload'][ WPCPM_Community_Events::OPTION ], false );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
