<?php
/**
 * The community events on a student's Events page (`WPCPM_Community_Events_View`).
 *
 * What is pinned here and why:
 *
 * - **The views are tabs, each an address of its own**: they work with no script, and one that holds nothing is not there.
 * - **Nothing is said that is not known**: no empty tab for a country whose list was not read, no "nothing near" for a
 *   school without a place.
 * - **Every view has one event on top and the others as tickets**, twenty at most, each event once in a view. Coming up has
 *   none on top and opens with six.
 * - **Drawing asks nobody anything.** Every way to ask is a stub that is counted, and the files that draw hold none.
 * - **A link that leaves says where it goes**, and a Meetup.com event says that it needs an account there.
 * - **An Administrator sees the events on the student's clock, and nothing that signs somebody up.**
 * - **The WordPress groups stand under the events near the school**, or under those of its country when the school has no
 *   place on the map; with no group and with no list of them the page is the one it is without them, to the letter. They
 *   stand there too while the list of events is not there, under a line that says so.
 *
 * Run from the plugin root:  php bin/test-community-events-view.php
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
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );

class WP_User {
	public $ID;
	public $roles = array();
	public function __construct( $id ) { $this->ID = $id; }
	public function exists() { return $this->ID > 0; }
}

$GLOBALS['opts'] = array( 'date_format' => 'F j, Y', 'time_format' => 'g:i a' );
$GLOBALS['sent'] = array();

function __( $text, $domain = '' ) { return $text; }
function _n( $one, $many, $n, $domain = '' ) { return 1 === (int) $n ? $one : $many; }
function _x( $text, $context, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_html_x( $text, $context, $domain = '' ) { return esc_html( $text ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return str_replace( '&', '&#038;', (string) $url ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function is_admin() { return false; }
function remove_accents( $text ) { return $text; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_date( $format, $at, $zone = null ) { return ( new DateTime( '@' . $at ) )->setTimezone( $zone ?? new DateTimeZone( 'UTC' ) )->format( $format ); }
function get_option( $name, $default = false ) { $GLOBALS['read'][] = $name; return $GLOBALS['opts'][ $name ] ?? $default; }
function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['styles'][ $handle ] = $src; }
function wp_enqueue_style( $handle ) { $GLOBALS['enqueued'][] = $handle; }
// Every way out of the site, counted.
function wp_remote_get( ...$args ) { $GLOBALS['sent'][] = $args; }
function wp_safe_remote_get( ...$args ) { $GLOBALS['sent'][] = $args; }
function wp_remote_request( ...$args ) { $GLOBALS['sent'][] = $args; }

class WPCPM_Request {
	public static function key( $name, $fallback = '' ) { return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( $_GET[ $name ] ) ) : $fallback; }
	public static function id( $name ) { return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? abs( (int) $_GET[ $name ] ) : 0; }
}
class WPCPM_Settings {
	public static $on = true;
	public static function get_value( $name, $default = null ) { return 'community_events_enabled' === $name ? self::$on : $default; }
}
class WPCPM_Sponsor_Tools {
	public static $current = array( 7, 8, 10, 11 );
	public static function is_current_student( $user ) { return in_array( $user->ID, self::$current, true ); }
}
class WPCPM_Student_Flags {
	public static $school = 'recA';
	public static function school_of( int $user_id ): string { return self::$school; }
}
class WPCPM_Institutions_Index {
	public static $rows = array(
		'recA' => array( 'city' => 'Example City', 'country_name' => 'Poland' ),
		'recB' => array( 'city' => 'Smalltown', 'country_name' => 'Poland' ),
		'recC' => array( 'city' => 'Example City', 'country_name' => 'Atlantis' ),
		'recD' => array( 'city' => 'Smalltown', 'country_name' => 'United States' ),
	);
	public static function row( $record_id ) { return self::$rows[ $record_id ] ?? null; }
}
class WPCPM_Program_Stats {
	public static function coords(): array { return array( 'Example City|Poland' => array( 'lat' => 52.0, 'lng' => 21.0 ) ); }
	public static function city_key( $city, $country ): string { return $city . '|' . $country; }
}
class WPCPM_Mentor_Availability {
	// 7 saved Warsaw's, 8 saved Kolkata's, 10 saved none and is shown the site's.
	public static function viewer_timezone( $user_id ) { return new DateTimeZone( array( 8 => 'Asia/Kolkata', 11 => 'America/Los_Angeles' )[ (int) $user_id ] ?? 'Europe/Warsaw' ); }
	public static function has_timezone( $user_id ) { return 10 !== (int) $user_id; }
	public static function zone_label( $name ) { return str_replace( '/', ' / ', $name ); }
	public static function zone_sentence( int $user_id, string $whose = 'own' ): string { return 'Times are in ' . ( 'own' === $whose ? 'your' : 'the ' . $whose . '\'s' ) . ' time zone, ' . self::zone_label( self::viewer_timezone( $user_id )->getName() ) . '.'; }
}
class WPCPM_Sponsor_Event_List {
	const BACK_STUDENT = 'student';
	const ANCHOR       = 'wpcpm-sevents';
	public static $asked = array();
	public static $hand  = array( 'message' => '', 'events' => array() );
	public static function handed( WP_User $viewer, string $back, bool $large ): array { self::$asked[] = array( $viewer->ID, $back, $large ); return self::$hand; }
}
class WPCPM_Student_Report_Form {
	public static $asks = true;
	public static function asks_for_event( int $student_id ): bool { return self::$asks; }
}
class WPCPM_Students_Dashboard {
	const VIEW_EVENTS = 'events';
	public static function view_url( string $view = '', int $student_id = 0, array $args = array() ): string { return 'https://example.test/card/?' . http_build_query( array( 'wpcpm_view' => $view ) + $args + ( $student_id > 0 ? array( 'wpcpm_student_view' => $student_id ) : array() ) ); }
	public static function view_card_url( string $card, int $student_id = 0, string $item = '', array $args = array() ): string { return 'https://example.test/card/?wpcpm_view=report#wpcpm-' . $card; }
	public static function managed_student( int $student_id ): int { return 99 === $GLOBALS['me'] ? $student_id : 0; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-list.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-groups.php';
require_once __DIR__ . '/stubs/view-faults.php';

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

if ( ! is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-view.php' ) ) {
	echo "FAIL the class WPCPM_Community_Events_View is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
foreach ( array( 'when', 'art', 'view' ) as $part ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-' . $part . '.php';
}

/** Monday, September 21, 2026, 9:30 in the morning in Warsaw. */
define( 'NOW', strtotime( '2026-09-21 07:30 UTC' ) );
/** A moment on the clock of Warsaw. */
function at( string $when ): int { return ( new DateTimeImmutable( $when, new DateTimeZone( 'Europe/Warsaw' ) ) )->getTimestamp(); }

/** An event as the reader keeps it: an evening of two hours, or whole days. */
function kept( string $title, string $when, array $over = array() ): array {
	static $n = 0;
	++$n;
	$days  = $over['days'] ?? array();
	$start = $days ? strtotime( $days[0] . ' 00:00 UTC' ) : at( $when );
	return $over + array( 'title' => $title, 'url' => 'https://events.wordpress.org/group/example/event/' . $n . '/', 'service' => 'wordpress', 'group' => 'WordPress Example City', 'start' => $start, 'end' => $days ? strtotime( $days[1] . ' 00:00 UTC' ) + 86400 : $start + 7200, 'day' => $days ? $days[0] : substr( $when, 0, 10 ), 'days' => $days, 'place' => 'Example City, Poland', 'online' => false, 'country' => 'PL', 'lat' => 52.0, 'lng' => 21.0 );
}
/** A WordCamp, far away unless it is said. */
function camp( string $title, string $from, string $to, string $url, array $over = array() ): array {
	return kept( $title, '', $over + array( 'days' => array( $from, $to ), 'url' => $url, 'service' => 'page', 'group' => '', 'place' => 'Mumbai, India', 'country' => 'IN', 'lat' => null, 'lng' => null ) );
}
/** An event of the program, as `WPCPM_Sponsor_Event_List::handed()` gives it. */
function offered( string $title, string $when, array $over = array() ): array {
	return $over + array( 'title' => $title, 'host' => '', 'start' => at( $when ), 'end' => at( $when ) + 3600, 'places' => '40 places left', 'joined' => false, 'description' => '', 'join' => '<form><button>Join</button></form>', 'call' => '', 'leave' => '' );
}
/** Put lists in the option, read at a time; null for WordCamps that were never read. */
function store( array $by_country, int $at = NOW, ?array $camps = array() ) {
	$countries = array();
	foreach ( $by_country as $code => $events ) {
		$countries[ $code ] = array( 'name' => WPCPM_Community_Events::name_of( $code ), 'since' => $at, 'tried' => $at, 'at' => $at, 'failed' => false, 'events' => $events );
	}
	$GLOBALS['opts'][ WPCPM_Community_Events::OPTION ] = array( 'v' => WPCPM_Community_Events::SHAPE, 'since' => $at, 'tried' => $at, 'countries' => $countries, 'camps' => array( 'since' => $at, 'tried' => $at, 'at' => null === $camps ? 0 : $at, 'failed' => null === $camps, 'events' => $camps ?? array() ) );
}
/** The page's markup for somebody, in one of its views. */
function page( string $view = '', int $viewer = 7, int $student = 7 ): string {
	$GLOBALS['me'] = $viewer;
	unset( $_GET['wpcpm_where'] );
	if ( '' !== $view ) {
		$_GET['wpcpm_where'] = $view;
	}
	WPCPM_UI::enter( 'report-cards' );
	$html = WPCPM_Community_Events_View::page( new WP_User( $student ), new WP_User( $viewer ), 99 === $viewer );
	WPCPM_UI::leave();
	return $html;
}
/** Markup as it is read: its words, with a bar between two parts; no picture, and nothing only a screen reader has. */
function words( string $html ): string {
	$html = preg_replace( array( '~<svg.*</svg>~sU', '~<span class="screen-reader-text">.*?</span>~s' ), '', preg_replace( '~<svg class="wpcpm-scene".*</g></svg>|<svg class="wpcpm-scene".*?</svg>(?=</div>)~s', '', $html ) );
	$text = preg_replace( '~<br>|</(h3|h4|p|li|a|section|time|button|div)>~', '|', $html );
	$text = html_entity_decode( strip_tags( $text ), ENT_QUOTES );
	return trim( preg_replace( '/\s*\|[\s|]*/', ' | ', preg_replace( '/\s+/', ' ', $text ) ), ' |' );
}
function has( string $html, string $words ): bool { return false !== strpos( words( $html ), $words ); }
/** The tabs: each one's words, its address's view, and whether it is the one shown. */
function tabs( string $html ): array {
	preg_match_all( '~<li><a href="([^"]*)"( aria-current="page")?>(.*?)</a></li>~', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $t ) { return trim( strip_tags( $t[3] ) ) . ( 1 === preg_match( '/wpcpm_where=([a-z]+)/', $t[1], $v ) ? ' -> ' . $v[1] : '' ) . ( '' === $t[2] ? '' : ' (here)' ); }, $m );
}
/** What is on top, and the tickets under it, one line each. */
function top( string $html ): string { return 1 === preg_match( '~<section class="wpcpm-next.*?</section>~s', $html, $m ) ? words( $m[0] ) : ''; }
function tickets( string $html ): array { preg_match_all( '~<li class="wpcpm-ticket.*?</li>~s', without( $html ), $m ); return array_map( 'words', $m[0] ); }
function note( string $html ): string { return 1 === preg_match( '~<p class="wpcpm-community__note">.*?</p>~s', $html, $m ) ? words( $m[0] ) : ''; }
/** The words on the labels of the picture, without the pattern. */
function on_picture( string $html ): array {
	$html = 1 === preg_match( '~<svg class="wpcpm-scene".*</svg>(?=</div></section>)~s', $html, $m ) ? preg_replace( '~<g id="wpcpm-scene-(words|tiny)".*?</g>~s', '', $m[0] ) : '';
	preg_match_all( '~<text[^>]*>(.*?)</text>~s', $html, $t );
	return array_map( static function ( $w ) { return html_entity_decode( $w, ENT_QUOTES ); }, $t[1] );
}

WPCPM_Community_Events::set_clock( NOW );

$meetup = array( 'service' => 'meetup', 'url' => 'https://www.meetup.com/example/events/1/' );
$online = array( 'online' => true, 'country' => 'IN', 'place' => '', 'lat' => 20.0, 'lng' => 78.0 );
$lists  = array(
	'PL' => array(
		kept( 'Build your first <block> theme', '2026-09-24 20:00' ),
		kept( 'Translate WordPress together', '2026-09-30 20:00', $meetup ),
		kept( 'Questions about plugins?', '2026-09-26 20:00', array( 'place' => 'Meadowton, Poland', 'lat' => 54.0 ) ),
		kept( 'Your first patch', '2026-10-08 20:00', array( 'place' => 'Riverside, Poland', 'lat' => 50.0 ) ),
	),
	'IN' => array(
		kept( 'Accessibility for beginners', '2026-09-22 21:00', array( 'url' => 'https://www.meetup.com/example/events/2/', 'service' => 'meetup' ) + $online ),
		kept( 'How a release is made', '2026-09-26 21:00', $online ),
	),
);
$camps  = array(
	camp( 'WordCamp Mumbai 2027', '2027-02-13', '2027-02-13', 'https://mumbai.wordcamp.org/2027/' ),
	camp( 'WordCamp Example City 2026', '2026-10-16', '2026-10-17', 'https://examplecity.wordcamp.org/2026/', array( 'place' => 'Example City, Poland', 'country' => 'PL', 'lat' => 52.0, 'lng' => 21.0 ) ),
	camp( 'WordCamp Asia 2027', '2027-04-09', '2027-04-11', 'https://asia.wordcamp.org/2027/', array( 'place' => 'Penang, Malaysia', 'country' => 'MY' ) ),
	camp( 'WordCamp Europe 2027', '2027-05-27', '2027-05-29', 'https://europe.wordcamp.org/2027/', array( 'place' => 'Málaga, Spain', 'country' => 'ES' ) ),
);
$hour   = offered( 'An open hour with the program team', '2026-09-30 16:00' );
$hand   = static function ( array $events, string $message = '' ) { WPCPM_Sponsor_Event_List::$hand = array( 'message' => $message, 'events' => $events ); };
store( $lists, NOW, $camps );
$hand( array( $hour ) );

echo "=== Who sees it ===\n";

$shows = static function ( int $student, int $viewer, bool $manages ) { return WPCPM_Community_Events_View::shows( new WP_User( $student ), new WP_User( $viewer ), $manages ); };
ck( 'a current student on their own card, and an Administrator on it', array( $shows( 7, 7, false ), $shows( 7, 99, true ) ), array( true, true ) );
ck( 'nobody else on that card, and nobody on the card of a student who is not current', array( $shows( 7, 8, false ), $shows( 9, 9, false ), $shows( 9, 99, true ) ), array( false, false, false ) );
ck( 'whoever may not see it gets nothing of it', array( page( '', 8 ), page( '', 9, 9 ) ), array( '', '' ) );
ck( 'while it is on, a press on an event of the program\'s own comes back to their view', WPCPM_Community_Events_View::program_args(), array( 'wpcpm_where' => 'program' ) );
$GLOBALS['enqueued'] = array();
WPCPM_Settings::$on  = false;
ck( 'switched off nobody sees it, no style of it is loaded, and a press comes back where it did', array( $shows( 7, 7, false ), $shows( 7, 99, true ), page(), $GLOBALS['enqueued'], WPCPM_Community_Events_View::program_args() ), array( false, false, '', array(), array() ) );
WPCPM_Settings::$on = true;

echo "=== The tabs ===\n";

$html = page();
ck( 'in their order, each with its number but the first, the first open; each is a link, so they work with no script', tabs( $html ), array( 'Coming up (here)', 'Near Example City 3 -> near', 'In Poland 2 -> country', 'WordCamps 4 -> wordcamps', 'Online 2 -> online', 'Program 1 -> program' ) );
ck( 'the one that is open is marked for a screen reader, and it alone', array_map( static function ( $view ) { return array_values( array_filter( tabs( page( $view ) ), static function ( $t ) { return false !== strpos( $t, '(here)' ); } ) ); }, array( 'near', 'country', 'wordcamps', 'online', 'program' ) ), array( array( 'Near Example City 3 -> near (here)' ), array( 'In Poland 2 -> country (here)' ), array( 'WordCamps 4 -> wordcamps (here)' ), array( 'Online 2 -> online (here)' ), array( 'Program 1 -> program (here)' ) ) );
ck( 'an address that names no view, or one that is not there, opens the first', array( tabs( page( 'nope' ) )[0], tabs( page( 'soon' ) )[0] ), array( 'Coming up (here)', 'Coming up (here)' ) );
ck( 'the page brings its own style sheet', $GLOBALS['enqueued'][0] ?? '', 'wpcpm-community-events' );
store( array( 'PL' => array( $lists['PL'][0] ) ) );
$hand( array() );
ck( 'a view that holds nothing is not there', tabs( page() ), array( 'Coming up (here)', 'Near Example City 1 -> near' ) );
store( $lists, NOW, null );
ck( 'nor is WordCamps when their list could not be read', tabs( page() ), array( 'Coming up (here)', 'Near Example City 2 -> near', 'In Poland 2 -> country', 'Online 2 -> online' ) );
store( array( 'IN' => $lists['IN'] ), NOW, $camps );
ck( 'a country whose list was not read yet is not said to have nothing: what the others say of it is there', tabs( page() ), array( 'Coming up (here)', 'Near Example City 1 -> near', 'WordCamps 4 -> wordcamps', 'Online 2 -> online' ) );
store( array( 'IN' => $lists['IN'] ) );
ck( 'and with nothing of it there is no tab for it', tabs( page() ), array( 'Coming up (here)', 'Online 2 -> online' ) );
store( $lists, NOW, $camps );
WPCPM_Student_Flags::$school = 'recB';
ck( 'a city that has no place on the map has no tab: its events are in the country\'s', tabs( page() ), array( 'Coming up (here)', 'In Poland 5 -> country', 'WordCamps 4 -> wordcamps', 'Online 2 -> online' ) );
WPCPM_Student_Flags::$school = 'recC';
ck( 'a country the plugin does not know has none either', tabs( page() ), array( 'Coming up (here)', 'WordCamps 4 -> wordcamps', 'Online 2 -> online' ) );
WPCPM_Student_Flags::$school = '';
ck( 'nor has a student without a school', tabs( page() ), array( 'Coming up (here)', 'WordCamps 4 -> wordcamps', 'Online 2 -> online' ) );
WPCPM_Student_Flags::$school = 'recD';
store( array( 'US' => array( kept( 'Far off', '2026-09-28 20:00', array( 'place' => 'Hillside, OR, USA', 'country' => 'US', 'lat' => 40.0, 'lng' => -100.0 ) ) ) ) );
ck( 'a country whose name takes an article has it', tabs( page() ), array( 'Coming up (here)', 'In the United States 1 -> country' ) );
WPCPM_Student_Flags::$school = 'recA';
store( $lists, NOW, $camps );
$hand( array( $hour ) );

echo "=== Coming up ===\n";

$_GET['wpcpm_events'] = '20'; // All of them: the first view opens with six.
$html = page();
unset( $_GET['wpcpm_events'] );
ck( 'on top no single event but what they are for, and no button', top( $html ), 'Meet the people who make WordPress. | Say hi. | Near your school, at a WordCamp, or from your sofa | First time? Everybody there was new once.' );
ck( 'the picture is the high five', on_picture( $html ), array( 'Education', 'Community' ) );
ck( 'under it the next events of every kind, the soonest first, each once, with what the student should see at once', tickets( $html ), array(
	'Tue 22 Sep | Accessibility for beginners | 9:00 pm, online Tomorrow | Sign up on Meetup.com | Account needed',
	'Thu 24 Sep | Build your first <block> theme | 8:00 pm, Example City Near you | Sign up on WordPress.org',
	'Sat 26 Sep | Questions about plugins? | 8:00 pm, Meadowton | Sign up on WordPress.org',
	'Sat 26 Sep | How a release is made | 9:00 pm, online | Sign up on WordPress.org',
	'Wed 30 Sep | An open hour with the program team | 4:00 pm, online Program | Join',
	'Wed 30 Sep | Translate WordPress together | 8:00 pm, Example City Near you | Sign up on Meetup.com | Account needed',
	'Thu 8 Oct | Your first patch | 8:00 pm, Riverside | Sign up on WordPress.org',
	'Fri 16 Oct | WordCamp Example City 2026 | Two days, Example City Near you | See the event page',
	'Sat 13 Feb | WordCamp Mumbai 2027 | One day, Mumbai, India | See the event page',
	'Fri 9 Apr | WordCamp Asia 2027 | Three days, Penang, Malaysia | See the event page',
	'Thu 27 May | WordCamp Europe 2027 | Three days, Málaga, Spain | See the event page',
) );
ck( 'the tickets are a list to a screen reader that hears none without its marks', substr_count( $html, '<ul class="wpcpm-tickets" role="list">' ), 1 );
ck( 'a tag is the shared one', substr_count( $html, '<span class="wpcpm-status wpcpm-status--blue">Tomorrow</span>' ), 1 );
$hand( array( offered( 'Joined already', '2026-09-21 16:00', array( 'joined' => true, 'join' => '', 'call' => '<a href="#">Join the call</a>', 'leave' => '<form><button>Leave</button></form>' ) ), offered( 'A full one', '2026-09-23 16:00', array( 'join' => '', 'places' => 'Full' ) ) ) );
ck( 'an event of the program\'s own the student is on leads to the call, one that is full says so, and nothing here leaves it', array_slice( tickets( page() ), 0, 3 ), array( 'Mon 21 Sep | Joined already | 4:00 pm, online Today Program | Join the call', 'Tue 22 Sep | Accessibility for beginners | 9:00 pm, online Tomorrow | Sign up on Meetup.com | Account needed', 'Wed 23 Sep | A full one | 4:00 pm, online Program | Full' ) );
$hand( array( offered( 'No link yet', '2026-09-21 16:00', array( 'joined' => true, 'join' => '' ) ) ) );
ck( 'and one without a call\'s link says that they are on it', tickets( page() )[0], 'Mon 21 Sep | No link yet | 4:00 pm, online Today Program | You are on it.' );
$hand( array( $hour ), '<p>You joined the event.</p>' );
foreach ( array( '', 'online', 'program' ) as $view ) {
	$html = page( $view );
	ck( 'the answer to a press stands first, whichever view opens, where its address lands: ' . ( $view ? $view : 'the first' ), 0 === strpos( $html, '<div class="wpcpm-community" id="wpcpm-sevents"><p>You joined the event.</p><nav ' ) );
}
$hand( array( $hour ) );
WPCPM_Sponsor_Event_List::$asked = array();
page();
page( 'program' );
ck( 'the program\'s own are asked for once a page, for the student, the first of them large in their own view', WPCPM_Sponsor_Event_List::$asked, array( array( 7, 'student', false ), array( 7, 'student', true ) ) );

echo "=== What is on now ===\n";

$hand( array() );
$running = camp( 'WordCamp On Now', '2026-09-21', '2026-09-23', 'https://onnow.wordcamp.org/2026/' );
foreach ( array( '2026-09-21' => 'Mon 21 Sep | WordCamp On Now | Until September 23, Mumbai, India Today', '2026-09-22' => 'Tue 22 Sep | WordCamp On Now | Until September 23, Mumbai, India Today', '2026-09-23' => 'Wed 23 Sep | WordCamp On Now | Last day, Mumbai, India Today' ) as $day => $ticket ) {
	WPCPM_Community_Events::set_clock( at( $day . ' 12:00' ) );
	store( array( 'PL' => array( kept( 'Later today', $day . ' 20:00' ) ) ), at( $day . ' 12:00' ), array( $running ) );
	ck( "a WordCamp on $day: first on Coming up, under today and with Today; on top the same", array( tickets( page() )[0], 2 === count( tickets( page() ) ), top( page( 'wordcamps' ) ) ), array( $ticket . ' | See the event page', true, 'WordCamp On Now. | Today. | ' . ( '2026-09-23' === $day ? 'Last day' : 'Until Wednesday, September 23' ) . ', Mumbai, India | A WordCamp: a conference the community runs itself | See the event page' ) );
}
// Half past midnight in Los Angeles, an hour and a half after it began there.
WPCPM_Community_Events::set_clock( strtotime( '2026-09-22 07:30 UTC' ) );
store( array( 'PL' => array( kept( 'Past midnight', '2026-09-22 08:00' ) ) ), strtotime( '2026-09-22 07:30 UTC' ) );
ck( 'an evening that began before midnight on the student\'s clock has Today too, on top as on a ticket', array( tickets( page( '', 11, 11 ) ), top( page( 'near', 11, 11 ) ) ), array( array( 'Tue 22 Sep | Past midnight | Until 1:00 am, Example City Today Near you | Sign up on WordPress.org' ), 'Past midnight. | Today. | Monday, September 21, 11:00 pm to Tuesday, September 22, 1:00 am | With the WordPress group of Example City | Sign up on WordPress.org' ) );
WPCPM_Community_Events::set_clock( NOW );
store( $lists, NOW, $camps );
$hand( array( $hour ) );

echo "=== Near the school ===\n";

$html = page( 'near' );
ck( 'the next one on top', top( $html ), 'Build your first <block> theme. | In 3 days. | Thursday, September 24, 8:00 pm to 10:00 pm | With the WordPress group of Example City | Sign up on WordPress.org' );
ck( 'the others as tickets, without the one on top and without a tag', tickets( $html ), array( 'Wed 30 Sep | Translate WordPress together | 8:00 pm, Example City | Sign up on Meetup.com | Account needed', 'Fri 16 Oct | WordCamp Example City 2026 | Two days, Example City | See the event page' ) );
ck( 'its city on the picture', on_picture( $html ), array( 'Example City' ) );
store( array( 'PL' => array( kept( 'By the border', '2026-09-24 20:00', array( 'place' => 'Nachbarstadt an der Oder, Germany', 'country' => 'DE' ) ), kept( 'No place given!', '2026-09-25 20:00', array( 'place' => '' ) ) ) ) );
$html = page( 'near' );
ck( 'a city abroad has its country, and one of more than 18 characters is not on the picture', array( has( $html, 'With the WordPress group of Nachbarstadt an der Oder, Germany' ), on_picture( $html ), tickets( $html ) ), array( true, array(), array( 'Fri 25 Sep | No place given! | 8:00 pm | Sign up on WordPress.org' ) ) );
store( array( 'PL' => array( kept( 'No place given!', '2026-09-25 20:00', array( 'place' => '' ) ) ) ) );
ck( 'an event without a place names its group, and a title that ends by itself gets no full stop', top( page( 'near' ) ), 'No place given! | In 4 days. | Friday, September 25, 8:00 pm to 10:00 pm | With WordPress Example City | Sign up on WordPress.org' );

echo "=== Nothing near the school ===\n";

store( array( 'PL' => array( $lists['PL'][2] ), 'IN' => $lists['IN'] ) );
$html = page( 'near' );
ck( 'the tab is there with a zero, and the view says what there is instead', array( tabs( $html )[1], top( $html ), on_picture( $html ), tickets( $html ) ), array( 'Near Example City 0 -> near (here)', 'Nothing near Example City. | Yet. | The Owl looks twice a day. | Meanwhile, 2 events are online. | See what is online | Find a WordPress group', array( 'Not here', 'Nor here' ), array() ) );
ck( 'its buttons: the online view, and every WordPress group in a tab of its own', array( 1 === preg_match( '~<a class="wpcpm-btn" href="[^"]*wpcpm_where=online"~', $html ), 1 === preg_match( '~<a class="wpcpm-btn wpcpm-btn--secondary" href="https://events\.wordpress\.org/group/" rel="noopener noreferrer" target="_blank"~', $html ) ), array( true, true ) );
store( array( 'PL' => array(), 'IN' => array( $lists['IN'][0] ) ) );
ck( 'one online is one', has( page( 'near' ), 'Meanwhile, 1 event is online.' ) );
store( array( 'PL' => array() ) );
ck( 'with none online it leads to the groups alone', top( page( 'near' ) ), 'Nothing near Example City. | Yet. | The Owl looks twice a day. | Find a WordPress group' );

echo "=== In the country ===\n";

store( $lists, NOW, $camps );
$html = page( 'country' );
ck( 'the place and the group there', top( $html ), 'Questions about plugins? | In 5 days. | Saturday, September 26, 8:00 pm to 10:00 pm | Meadowton, with the WordPress group there | Sign up on WordPress.org' );
ck( 'the picture goes from the next one\'s city to it', on_picture( $html ), array( 'Riverside', 'Meadowton' ) );
store( array( 'PL' => array( $lists['PL'][2], kept( 'Again', '2026-10-02 20:00', array( 'place' => 'Meadowton, Poland', 'lat' => 54.0 ) ) ) ) );
ck( 'not from a city to itself', on_picture( page( 'country' ) ), array( 'Meadowton' ) );
store( $lists, NOW, $camps );

echo "=== WordCamps ===\n";

$html = page( 'wordcamps' );
ck( 'the next flagship on top, though others come before it', top( $html ), 'WordCamp Asia 2027. | April 9 to 11. | Friday to Sunday, Penang, Malaysia | A flagship event: the biggest kind of WordCamp | See the event page' );
ck( 'the others by date, a flagship with its tag', tickets( $html ), array( 'Fri 16 Oct | WordCamp Example City 2026 | Two days, Example City | See the event page', 'Sat 13 Feb | WordCamp Mumbai 2027 | One day, Mumbai, India | See the event page', 'Thu 27 May | WordCamp Europe 2027 | Three days, Málaga, Spain Flagship | See the event page' ) );
ck( 'a WordCamp has its stub, a flagship the blue one', array( substr_count( $html, '<li class="wpcpm-ticket wpcpm-ticket--camp"' ), substr_count( $html, '<li class="wpcpm-ticket wpcpm-ticket--flagship"' ) ), array( 2, 1 ) );
ck( 'the picture goes from the student to it', on_picture( $html ), array( 'You', 'Penang' ) );
ck( 'no times here, so no time zone', false === strpos( note( $html ), 'Times are' ) );
store( $lists, NOW, array( $camps[0] ) );
ck( 'with no flagship the next one is on top', top( page( 'wordcamps' ) ), 'WordCamp Mumbai 2027. | February 13. | Saturday, February 13, Mumbai, India | A WordCamp: a conference the community runs itself | See the event page' );
store( $lists, NOW, $camps );

echo "=== Online ===\n";

$html = page( 'online' );
ck( 'with the country of its group', array( top( $html ), tickets( $html ), on_picture( $html ) ), array( 'Accessibility for beginners. | Tomorrow. | Tuesday, September 22, 9:00 pm to 11:00 pm | Online, with a group in India | Sign up on Meetup.com', array( 'Sat 26 Sep | How a release is made | 9:00 pm, a group in India | Sign up on WordPress.org' ), array( 'The Owl', 'You', 'No shoes needed' ) ) );

echo "=== The program's own ===\n";

$large = array( 'description' => '<p>Bring a question.</p>' );
$hand( array( offered( 'An open hour with the program team', '2026-09-30 16:00', $large ), offered( 'A talk', '2026-10-01 17:00', $large + array( 'host' => 'Example Company', 'joined' => true, 'join' => '', 'call' => '<a href="#">Join the call</a>', 'leave' => '<form><button>Leave</button></form>' ) ) ) );
$html = page( 'program' );
ck( 'on top with its places, its description and its button', top( $html ), 'An open hour with the program team. | In 9 days. | Wednesday, September 30, 4:00 pm to 5:00 pm | Online. 40 places left. | Bring a question. | Join' );
ck( 'the others as tickets: whose it is, that the student is on it, the call and the way out', tickets( $html ), array( 'Thu 1 Oct | A talk | 5:00 pm, online with Example Company. 40 places left. | Bring a question. | You are on it. Join the call | Leave' ) );
ck( 'and under them the time zone alone: there is no event page to check', note( $html ), 'Times are in your time zone, Europe / Warsaw.' );
$hand( array( offered( 'A talk', '2026-10-01 17:00', array( 'host' => 'Example Company', 'joined' => true, 'join' => '', 'call' => '<a href="#">Join the call</a>', 'leave' => '<form><button>Leave</button></form>' ) ) ) );
ck( 'one the student is on, on top', top( page( 'program' ) ), 'A talk. | In 10 days. | Thursday, October 1, 5:00 pm to 6:00 pm | Online with Example Company. 40 places left. | You are on it. Join the call | Leave' );
$hand( array( $hour ) );

echo "=== The WordPress groups ===\n";

/** A group as its reader keeps it. */
function group( string $name, array $over = array() ): array {
	static $n = 0;
	++$n;
	return $over + array( 'name' => $name, 'url' => 'https://www.meetup.com/example-' . $n . '/', 'service' => 'meetup', 'city' => 'Example City', 'country' => 'PL', 'last' => '2026-09-10', 'lat' => 52.0, 'lng' => 21.0 );
}
/** Put groups in their option, read at a time; null for none. */
function store_groups( ?array $groups, int $at = NOW ) {
	unset( $GLOBALS['opts'][ WPCPM_Community_Groups::OPTION ] );
	if ( null !== $groups ) {
		$GLOBALS['opts'][ WPCPM_Community_Groups::OPTION ] = array( 'v' => WPCPM_Community_Groups::SHAPE, 'at' => $at, 'failed' => false, 'groups' => $groups );
	}
}
/** The section of the groups, and the page without it. */
function section( string $html ): string { return 1 === preg_match( '~<section class="wpcpm-groups".*?</section>~s', $html, $m ) ? $m[0] : ''; }
function without( string $html ): string { return str_replace( section( $html ), '', $html ); }
const GROUP_IS = 'A WordPress group is people from one area who meet to talk about WordPress, and anyone can join.';

$blocks   = group( 'Example City <b> Meetup' );
$move     = group( 'WordPress Example City', array( 'url' => 'https://events.wordpress.org/group/example-city/', 'service' => 'wordpress', 'last' => '2026-08-29' ) );
$abroad   = group( 'Over the border', array( 'city' => 'Bordertown', 'country' => 'SK', 'lat' => 51.5, 'last' => '2026-09-19' ) );
$no_city  = group( 'No city', array( 'city' => '', 'lat' => 52.6 ) );
$far      = group( 'Far off', array( 'city' => 'Meadowton', 'lat' => 54.0 ) );
$farther  = group( 'Farther off', array( 'city' => 'Riverside', 'lat' => 50.0, 'last' => '2026-09-20' ) );
$standing = array();
foreach ( array( '', 'near', 'country', 'wordcamps', 'online', 'program' ) as $view ) { $standing[ $view ] = page( $view ); }
store_groups( array( $farther, $no_city, $abroad, $move, $blocks, $far ) );
$html = page( 'near' );
ck( 'under the events near the school: what a group is, then each with its city and the day it last met, the nearest first', words( section( $html ) ), 'Groups near Example City | ' . GROUP_IS . ' | Example City <b> Meetup | Example City. Last met September 10. | See the group on Meetup.com | WordPress Example City | Example City. Last met August 29. | See the group on WordPress.org | Over the border | Bordertown, Slovakia. Last met September 19. | See the group on Meetup.com | No city | Last met September 10. | See the group on Meetup.com' );
ck( 'it stands last, after the line under the tickets, and the rest of the page is as it was', array( without( $html ) === $standing['near'], 1 === preg_match( '~</p><section class="wpcpm-groups" id="wpcpm-groups" aria-labelledby="wpcpm-groups-title"><h3 class="wpcpm-groups__title" id="wpcpm-groups-title">.*</section></div>$~s', $html ) ), array( true, true ) );
ck( 'the number on a tab counts events, never groups', tabs( $html ), tabs( $standing['near'] ) );
ck( 'on the other views there are none, and their list is not even read', array_map( static function ( $view ) use ( $standing ) { $GLOBALS['read'] = array(); return array( page( $view ) === $standing[ $view ], in_array( WPCPM_Community_Groups::OPTION, $GLOBALS['read'], true ) ); }, array( '', 'country', 'wordcamps', 'online', 'program' ) ), array_fill( 0, 5, array( true, false ) ) );
ck( 'a ticket without its stub, with the drawing of an evening, whatever its name says', array( substr_count( section( $html ), '<li class="wpcpm-ticket wpcpm-ticket--group"><div class="wpcpm-ticket__words"><h4 class="wpcpm-ticket__title">' ), substr_count( section( $html ), '<time' ), substr_count( section( $html ), WPCPM_Community_Events_Art::icon( 'meet', '' ) . '</li>' ) ), array( 4, 0, 4 ) );
ck( 'a name is printed as text, in its own direction', false !== strpos( $html, '<bdi>Example City &lt;b&gt; Meetup</bdi>' ) );
ck( 'its link opens the group\'s page in a tab of its own, hands on nothing, and names the group to a screen reader', false !== strpos( $html, '<a class="wpcpm-ticket__link" href="https://events.wordpress.org/group/example-city/" rel="noopener noreferrer" target="_blank">See the group on WordPress.org<span class="screen-reader-text"> (WordPress Example City, opens in a new tab)</span></a>' ) );
ck( 'an Administrator reads the same', section( page( 'near', 99 ) ), section( $html ) );

store( array( 'PL' => array( $lists['PL'][2] ), 'IN' => $lists['IN'] ) );
$html = page( 'near' );
ck( 'with no event near it stands under "Nothing near", and the button for a group leads to it, on this page', array( 0 === strpos( words( section( $html ) ), 'Groups near Example City | ' ), 1 === preg_match( '~<a class="wpcpm-btn wpcpm-btn--secondary" href="#wpcpm-groups">Find a WordPress group</a>~', $html ) ), array( true, true ) );
$GLOBALS['read'] = array();
page();
ck( 'and the other views do not read their list for that tab either', in_array( WPCPM_Community_Groups::OPTION, $GLOBALS['read'], true ), false );
store_groups( array( $far, $farther ) );
$html = page( 'near' );
ck( 'with no group near: those of the country, the one that met last first, and the button leads there as well', array( words( section( $html ) ), false !== strpos( $html, 'href="#wpcpm-groups"' ) ), array( 'Groups in Poland | ' . GROUP_IS . ' | Farther off | Riverside. Last met September 20. | See the group on Meetup.com | Far off | Meadowton. Last met September 10. | See the group on Meetup.com', true ) );
store_groups( null );
$before = page( 'near' );
foreach ( array( 'none in the country either' => array( array( group( 'Abroad', array( 'country' => 'SK', 'lat' => 48.0 ) ) ), NOW ), 'an empty list' => array( array(), NOW ), 'a list read seven days ago' => array( array( $blocks ), NOW - 7 * DAY_IN_SECONDS ), 'groups that no longer meet' => array( array( group( 'Silent', array( 'last' => '2026-06-22' ) ) ), NOW ) ) as $what => $kept ) {
	store_groups( ...$kept );
	ck( "$what: no section, and the button leads to all groups as it did", page( 'near' ) === $before );
}

$no_list = 'The events near Example City are not here right now. The Owl looks again twice a day.';
$hand( array() );
foreach ( array( 'was never read' => array( array( 'IN' => $lists['IN'] ) ), 'is seven days old' => array( $lists, NOW - 7 * DAY_IN_SECONDS ) ) as $what => $kept ) {
	$online = 'was never read' === $what ? array( 'Online 2 -> online' ) : array();
	store( ...$kept );
	store_groups( array( $far, $blocks ) );
	$html = page( 'near' );
	ck( "the list of the country $what and a group is near: the tab is there without a number", tabs( $html ), array_merge( array( 'Coming up', 'Near Example City -> near (here)' ), $online ) );
	ck( "the list of the country $what: one line says so, then the groups, and nothing else; nobody knows that nothing is near", array( words( substr( $html, (int) strpos( $html, '<p class="wpcpm-ui-list__empty">' ) ) ), top( $html ), note( $html ) ), array( $no_list . ' | ' . words( section( $html ) ), '', '' ) );
	ck( "the list of the country $what: these are the groups near the school", 0 === strpos( words( section( $html ) ), 'Groups near Example City | ' . GROUP_IS . ' | Example City <b> Meetup | ' ) );
	ck( "the list of the country $what: the first view has no groups, and its line under the events of other countries", array( section( page() ), 0 === strpos( note( page() ), 'Times are in your time zone' ) ), array( '', array() !== $online ) );
	ck( "the list of the country $what: an Administrator reads the same", array( section( page( 'near', 99 ) ), has( page( 'near', 99 ), $no_list ) ), array( section( $html ), true ) );
	store_groups( array( $far ) );
	ck( "the list of the country $what and no group is near: the tab and the line are there with the groups of the country", array( tabs( page( 'near' ) )[1] ?? '', words( substr( page( 'near' ), (int) strpos( page( 'near' ), '<p class="wpcpm-ui-list__empty">' ) ) ) ), array( 'Near Example City -> near (here)', $no_list . ' | Groups in Poland | ' . GROUP_IS . ' | Far off | Meadowton. Last met September 10. | See the group on Meetup.com' ) );
	foreach ( array( 'there is none' => array( array(), NOW ), 'their list is too old' => array( array( $blocks ), NOW - 7 * DAY_IN_SECONDS ) ) as $why => $groups ) {
		store_groups( ...$groups );
		ck( "the list of the country $what and of groups $why: no tab near the school", tabs( page( 'near' ) ), array() === $online ? array() : array_merge( array( 'Coming up (here)' ), $online ) );
	}
	WPCPM_Student_Flags::$school = 'recB';
	store_groups( array( $blocks ) );
	ck( "the list of the country $what and the city is not on the map: no tab near it", tabs( page( 'near' ) ), array() === $online ? array() : array_merge( array( 'Coming up (here)' ), $online ) );
	WPCPM_Student_Flags::$school = 'recA';
}
store( array( 'IN' => $lists['IN'] ), NOW, $camps );
store_groups( array( $blocks ) );
$html = page( 'near' );
ck( 'an event near that another list has is on top as ever, with its number on the tab', array( tabs( $html )[1], has( $html, $no_list ), 0 === strpos( top( $html ), 'WordCamp Example City 2026. | ' ), 0 === strpos( words( section( $html ) ), 'Groups near Example City | ' ) ), array( 'Near Example City 1 -> near (here)', false, true, true ) );
$hand( array( $hour ) );
store_groups( null );

WPCPM_Student_Flags::$school = 'recB';
store( $lists, NOW, $camps );
$before = page( 'country' );
$first  = page();
store_groups( array( $blocks, $far ) );
$html = page( 'country' );
ck( 'a school without a place on the map: on the country\'s view, where the events near it are', array( words( section( $html ) ), without( $html ) === $before ), array( 'Groups in Poland | ' . GROUP_IS . ' | Example City <b> Meetup | Example City. Last met September 10. | See the group on Meetup.com | Far off | Meadowton. Last met September 10. | See the group on Meetup.com', true ) );
ck( 'and not on the first view', page() === $first );
WPCPM_Student_Flags::$school = 'recD';
store( array( 'US' => array( kept( 'Far off', '2026-09-28 20:00', array( 'place' => 'Hillside, OR, USA', 'country' => 'US', 'lat' => 40.0, 'lng' => -100.0 ) ) ) ) );
store_groups( array( group( 'Hillside Meetup', array( 'city' => 'Hillside', 'country' => 'US' ) ) ) );
ck( 'a country whose name takes an article has it here too', 0 === strpos( words( section( page( 'country' ) ) ), 'Groups in the United States | ' ) );
WPCPM_Student_Flags::$school = 'recA';
store( $lists, NOW, $camps );
store_groups( array( $blocks, $move ) );

echo "=== The links ===\n";

$_GET['wpcpm_events'] = '20';
$all = page() . page( 'near' ) . page( 'wordcamps' );
unset( $_GET['wpcpm_events'] );
preg_match_all( '~<a [^>]*href="https://(?!example\.test)[^>]*>~', $all, $out );
ck( 'each that leaves goes to the event\'s own page, in a tab of its own, and hands on nothing of this site', array( count( $out[0] ) > 15, array_values( array_filter( $out[0], static function ( $a ) { return 1 !== preg_match( '~href="https://(events\.wordpress\.org|[a-z]+\.wordcamp\.org|www\.meetup\.com)/~', $a ) || false === strpos( $a, 'rel="noopener noreferrer"' ) || false === strpos( $a, 'target="_blank"' ); } ) ) ), array( true, array() ) );
ck( 'and names its event to a screen reader', substr_count( page(), '<span class="screen-reader-text"> for How a release is made (opens in a new tab)</span>' ), 1 );
ck( 'a title is printed as text, in its own direction, on a ticket and on top', array( false !== strpos( page(), '<bdi>Build your first &lt;block&gt; theme</bdi>' ), false !== strpos( page( 'near' ), '<bdi>Build your first &lt;block&gt; theme.</bdi>' ) ), array( true, true ) );

echo "=== The line under the tickets ===\n";

ck( 'the time zone, what to do before going, and where a link goes', note( page() ), 'Times are in your time zone, Europe / Warsaw. Check the event page before you go. Been to one? Paste its link in your report | .' );
ck( 'it leads to the report form', false !== strpos( page(), '<a href="https://example.test/card/?wpcpm_view=report#wpcpm-report-form">Paste its link in your report</a>' ) );
WPCPM_Student_Report_Form::$asks = false;
ck( 'the link is asked for only where the track\'s form asks for it', note( page() ), 'Times are in your time zone, Europe / Warsaw. Check the event page before you go.' );
WPCPM_Student_Report_Form::$asks = true;
ck( 'whoever saved no time zone is not told that it is theirs', 0 === strpos( note( page( '', 10, 10 ) ), 'Times are in Europe / Warsaw time. Check' ) );
ck( 'in the student\'s own: an evening here is another day there, a WordCamp keeps its days', array( tickets( page( '', 8, 8 ) )[0], top( page( 'wordcamps', 8, 8 ) ) === top( page( 'wordcamps' ) ), has( page( 'near', 8, 8 ), 'Thursday, September 24, 11:30 pm to Friday, September 25, 1:30 am' ) ), array( 'Wed 23 Sep | Accessibility for beginners | 12:30 am, online | Sign up on Meetup.com | Account needed', true, true ) );
store( array( 'PL' => array() ) );
ck( 'with only an event of the program\'s own there is no event page to check, and only the clock is named', note( page() ), 'Times are in your time zone, Europe / Warsaw.' );
$hand( array() );
store( array( 'PL' => array( $lists['PL'][2] ) ) );
ck( 'with nothing near the school there are no times and no event page to check, and for an Administrator no button to speak of', array( note( page( 'near' ) ), note( page( 'near', 99 ) ) ), array( 'Been to one? Paste its link in your report | .', '' ) );
WPCPM_Student_Report_Form::$asks = false;
ck( 'and on a track that asks for no event there is no line at all', note( page( 'near' ) ), '' );
WPCPM_Student_Report_Form::$asks = true;
$hand( array( $hour ) );
store( $lists, NOW, $camps );
ck( 'Meetup.com\'s age limit is not said here', array_filter( array_map( static function ( $view ) { return 1 === preg_match( '/\b18\b/', words( page( $view ) ) ); }, array( '', 'near', 'online' ) ) ), array() );

echo "=== No list, and an empty one ===\n";

$hand( array() );
store_groups( null );
unset( $GLOBALS['opts'][ WPCPM_Community_Events::OPTION ] );
$none = 'The list of events is not here right now. The Owl looks again twice a day. Find a WordPress group';
$html = page();
ck( 'no list yet: no tabs, and the way to the groups', array( tabs( $html ), has( $html, $none ), tickets( $html ), note( $html ) ), array( array(), true, array(), '' ) );
store( $lists, NOW - 7 * DAY_IN_SECONDS, $camps );
ck( 'a list older than seven days: the same', array( tabs( page() ), has( page(), $none ) ), array( array(), true ) );
$hand( array( $hour ) );
ck( 'the program\'s own are there all the same', array( tabs( page() ), tickets( page() ), has( page(), $none ) ), array( array( 'Coming up (here)', 'Program 1 -> program' ), array( 'Wed 30 Sep | An open hour with the program team | 4:00 pm, online Program | Join' ), true ) );
$hand( array() );
store( array( 'PL' => array() ) );
ck( 'lists that hold nothing say that', has( page(), 'No event is on the list yet. Find a WordPress group' ) );

echo "=== More than twenty ===\n";

$many = array();
foreach ( range( 1, 46 ) as $n ) {
	$many[] = kept( 'Event ' . $n, gmdate( 'Y-m-d', NOW + $n * 86400 ) . ' 20:00' );
}
store( array( 'PL' => $many ) );
$html = page( 'near' );
ck( 'one on top, twenty tickets, then Show more, a link that stays in its view and lands on the first new ticket', array( count( tickets( $html ) ), has( $html, '21 of 46 events shown.' ), 1 === preg_match( '~<a class="[^"]*" href="https://example\.test/card/\?wpcpm_view=events&\#038;wpcpm_where=near&\#038;wpcpm_events=40#wpcpm-community-21"[^>]*>Show more~', $html ) ), array( 20, true, true ) );
$_GET['wpcpm_events'] = '40';
$html = page( 'near' );
ck( 'then twenty more', array( count( tickets( $html ) ), has( $html, '41 of 46 events shown.' ), false !== strpos( $html, 'id="wpcpm-community-21"' ) ), array( 40, true, true ) );
$_GET['wpcpm_events'] = '60';
$html = page( 'near' );
ck( 'then the rest, with no link left', array( count( tickets( $html ) ), has( $html, 'Show more' ), has( $html, 'events shown' ) ), array( 45, false, false ) );
foreach ( array( '-5' => 20, '0' => 20, 'x' => 20, '6' => 20, '21' => 40, '999999999' => 45 ) as $value => $count ) {
	$_GET['wpcpm_events'] = (string) $value;
	ck( "an address that asks for $value shows $count tickets near the school", count( tickets( page( 'near' ) ) ), $count );
}
unset( $_GET['wpcpm_events'] );
$html = page();
ck( 'the first view opens with the next six, and Show more leads to the seventh', array( count( tickets( $html ) ), false !== strpos( tickets( $html )[5], '| Event 6 |' ), has( $html, '6 of 46 events shown.' ), 1 === preg_match( '~\?wpcpm_view=events&\#038;wpcpm_events=20#wpcpm-community-7"~', $html ) ), array( 6, true, true, true ) );
foreach ( array( '-5' => 6, '0' => 6, 'x' => 6, '6' => 6, '7' => 20, '20' => 20, '21' => 40, '40' => 40, '999999999' => 46 ) as $value => $count ) {
	$_GET['wpcpm_events'] = (string) $value;
	ck( "an address that asks for $value shows $count on the first view", count( tickets( page() ) ), $count );
}
$_GET['wpcpm_events'] = '20';
$html = page();
ck( 'then twenty in all, and the next press brings twenty more', array( has( $html, '20 of 46 events shown.' ), 1 === preg_match( '~\?wpcpm_view=events&\#038;wpcpm_events=40#wpcpm-community-21"~', $html ), false !== strpos( $html, 'id="wpcpm-community-7"' ) ), array( true, true, true ) );
unset( $_GET['wpcpm_events'] );
foreach ( array( 6 => array( 6, false ), 7 => array( 6, true ) ) as $there => $expected ) {
	store( array( 'PL' => array_slice( $many, 0, $there ) ) );
	ck( "$there events on the first view: " . ( $expected[1] ? 'six and Show more' : 'all of them and no Show more' ), array( count( tickets( page() ) ), has( page(), 'Show more' ) ), $expected );
}
store( array( 'PL' => $many ) );
ck( 'on a student\'s card an Administrator\'s links keep the student', array( false !== strpos( page( 'near', 99 ), 'wpcpm_events=40&#038;wpcpm_student_view=7#' ), substr_count( page( 'near', 99 ), 'wpcpm_where=near&#038;wpcpm_student_view=7"' ) ), array( true, 1 ) );

echo "=== An Administrator ===\n";

store( $lists, NOW, $camps );
$hand( array( $hour ) );
WPCPM_Sponsor_Event_List::$asked = array();
$html = page( '', 99 );
ck( 'sees the same views without the program\'s own, which are for the person signed in', array( tabs( $html ), WPCPM_Sponsor_Event_List::$asked ), array( array( 'Coming up (here)', 'Near Example City 3 -> near', 'In Poland 2 -> country', 'WordCamps 4 -> wordcamps', 'Online 2 -> online' ), array() ) );
ck( 'nothing speaks to them as to the student', array( top( $html ), tickets( $html )[1], on_picture( page( 'wordcamps', 99 ) ), on_picture( page( 'online', 99 ) ) ), array( 'Meet the people who make WordPress. | Say hi. | Near the school, at a WordCamp, or from a sofa | First time? Everybody there was new once.', 'Thu 24 Sep | Build your first <block> theme | 8:00 pm, Example City Near the school | See the event page', array( 'Student', 'Penang' ), array( 'The Owl', 'Student', 'No shoes needed' ) ) );
ck( 'and no button that signs somebody up', array_map( static function ( $view ) { $html = page( $view, 99 ); return array( has( $html, 'Sign up on' ), has( $html, 'Account needed' ), has( $html, 'Been to one?' ) ); }, array( '', 'near', 'online' ) ), array_fill( 0, 3, array( false, false, false ) ) );
ck( 'the line under the tickets says whose clock it is and what the student\'s button does', note( $html ), 'Times are in the student\'s time zone, Europe / Warsaw. The student has a button to sign up. Yours opens the event\'s page.' );
ck( 'the times are on the student\'s clock, whatever the Administrator\'s', array( tickets( page( '', 99, 8 ) )[0], note( page( '', 99, 8 ) ), 0 === strpos( note( page( '', 99, 10 ) ), 'Times are in Europe / Warsaw time.' ) ), array( 'Wed 23 Sep | Accessibility for beginners | 12:30 am, online | See the event page', 'Times are in the student\'s time zone, Asia / Kolkata. The student has a button to sign up. Yours opens the event\'s page.', true ) );

echo "=== The page as a whole ===\n";

$head   = '<header class="wpcpm-head"><div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Student Report Card</h1><h2 class="wpcpm-head__title">Events</h2></div></header>';
$faults = array();
foreach ( array( '', 'near', 'country', 'wordcamps', 'online', 'program' ) as $view ) {
	$html   = $head . page( $view );
	$faults = array_merge( $faults, wpcpm_view_faults( $html ) );
	$dom    = new DOMDocument();
	libxml_use_internal_errors( true );
	if ( ! $dom->loadXML( '<r>' . str_replace( array( '<br>', '<svg ', ' hidden>', ' data-wpcpm-once' ), array( '<br/>', '<svg xmlns="http://www.w3.org/2000/svg" ', '>', '' ), $html ) . '</r>' ) ) {
		$faults[] = $view . ': ' . ( libxml_get_last_error()->message ?? '?' );
	}
	libxml_clear_errors();
}
ck( 'in every view the headings follow one another, no id is there twice, and what is opened is closed', $faults, array() );

echo "=== The style sheet ===\n";

$css = (string) preg_replace( '~/\*.*?\*/~s', '', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/events.css' ) );
/** What the rule of a selector says, in the whole sheet or in one of its @media blocks. */
$rule = static function ( string $selector, string $media = '' ) use ( $css ): string {
	$from = '' === $media ? $css : ( 1 === preg_match( '~@media ' . preg_quote( $media, '~' ) . ' \{(.*?)^\}~ms', $css, $m ) ? $m[1] : '' );
	preg_match_all( '~(?:^|,)\s*' . preg_quote( $selector, '~' ) . '\s*(?:,[^{}]*)?\{([^}]*)\}~m', $from, $all );
	return (string) preg_replace( '/\s+/', ' ', implode( ' ', $all[1] ) );
};
ck( 'the top stands in the two columns of the tickets, so the picture begins where the second ticket does, and fills its column up to 640px', array( false !== strpos( $rule( '.wpcpm-next' ), 'gap: 16px; grid-template-columns: repeat( 2, minmax( 0, 1fr ) );' ), false !== strpos( $rule( '.wpcpm-community .wpcpm-tickets' ), 'gap: 16px; grid-template-columns: repeat( 2, minmax( 0, 1fr ) );' ), false !== strpos( $rule( '.wpcpm-next__picture' ), 'max-width: 640px;' ) ), array( true, true, true ) );
ck( 'nothing pushes the picture to the far edge', preg_match( '/margin|justify-self|float/', $rule( '.wpcpm-next__picture' ) ), 0 );
$narrow = 1 === preg_match( '~^@container wpcpm-main \( max-width: 559\.98px \) \{(.*?)^\}~ms', $css, $m ) ? (string) preg_replace( '/\s+/', ' ', $m[1] ) : '';
ck( 'how long it is until then stands beside the title, and on a phone under it', array( false !== strpos( $rule( '.wpcpm-next__title br' ), 'display: none;' ), false !== strpos( $narrow, '.wpcpm-next__title br { display: inline; }' ), false !== strpos( page(), 'WordPress. <br><span class="wpcpm-next__stroke"><span>Say hi.</span></span>' ) ), array( true, true, true ) );
ck( 'a date of two lines has a stroke behind each line, so no letter stands white on white at a round corner', array( strpos( $rule( '.wpcpm-next__stroke' ), 'background' ), false !== strpos( $rule( '.wpcpm-next__stroke span' ), 'background: url(' ), false !== strpos( $rule( '.wpcpm-next__stroke span' ), ' -webkit-box-decoration-break: clone;' ), false !== strpos( $rule( '.wpcpm-next__stroke span' ), ' box-decoration-break: clone;' ) ), array( false, true, true, true ) );
ck( 'a picture is never turned round: its words read from left to right on every page', false !== strpos( $rule( '.wpcpm-scene' ), 'direction: ltr;' ) );
$still = (string) preg_replace( '~@media \( prefers-reduced-motion: no-preference \) \{.*?^\}~ms', '', $css );
ck( 'nothing moves for whoever asked for less movement', array( substr_count( $css, 'animation:' ), preg_match( '/\b(animation|transition)\b/', $still ) ), array( 12, 0 ) );
// The online picture: one round of time for all of it, each movement shorter than five seconds and one after the other.
$moves = static function ( string $name ) use ( $css ): array {
	$flat   = (string) preg_replace( '/\s+/', ' ', $css );
	$frames = 1 === preg_match( '/@keyframes wpcpm-scene-' . $name . ' \{((?: [^{}]+\{[^{}]*\})+) \}/', $flat, $m ) ? $m[1] : '';
	preg_match_all( '/([\d.%, ]+)\{ ([^{}]*) \}/', $frames, $steps );
	$rest = (string) end( $steps[2] );
	$at   = array();
	foreach ( $steps[1] as $i => $when ) {
		foreach ( array_map( 'floatval', explode( ',', $when ) ) as $percent ) { $at[ (string) $percent ] = $steps[2][ $i ] === $rest; }
	}
	ksort( $at, SORT_NUMERIC );
	$moving = array_keys( array_filter( $at, static function ( $still ) { return ! $still; } ) );
	$before = array_filter( array_keys( $at ), static function ( $p ) use ( $moving ) { return $moving && (float) $p < (float) $moving[0]; } );
	$after  = array_filter( array_keys( $at ), static function ( $p ) use ( $moving ) { return $moving && (float) $p > (float) end( $moving ); } );
	$round  = 1 === preg_match( '/animation: wpcpm-scene-' . $name . ' (\d+)s [a-z-]+ infinite;/', $flat, $m ) ? (int) $m[1] : 0;
	// From when to when it moves, in seconds, the round, and when it is away from rest.
	return array( $before ? (float) max( $before ) * $round / 100 : 0.0, $after ? (float) min( $after ) * $round / 100 : 0.0, $round, array_map( static function ( $p ) use ( $round ) { return (float) $p * $round / 100; }, $moving ) );
};
$parts = array_combine( array( 'lift', 'tap', 'behind', 'before', 'knock', 'shake', 'head' ), array_map( $moves, array( 'lift', 'tap', 'behind', 'before', 'knock', 'shake', 'head' ) ) );
ck( 'the knocking, the shaking and the turn of the head have one round of sixteen seconds', array_values( array_unique( array_column( $parts, 2 ) ) ), array( 16 ) );
ck( '  each moves for less than five seconds of it', array_filter( $parts, static function ( $m ) { return $m[1] <= $m[0] || $m[1] - $m[0] >= 5; } ), array() );
$turn = $parts['head'];
ck( '  first the knocking, then the turn, and four seconds of rest at least after each', array( $turn[0] - max( $parts['lift'][1], $parts['shake'][1] ) >= 4, 16 - $turn[1] + $parts['lift'][0] >= 4 ), array( true, true ) );
// What moves all the time moves by transform and opacity alone: the graphics chip does that, and the page stays idle.
preg_match_all( '/animation: (wpcpm-scene-[a-z]+) \d+s [a-z-]+ infinite;/', $css, $loops );
$costly = array();
foreach ( array_unique( $loops[1] ) as $loop ) {
	$body = 1 === preg_match( '/@keyframes ' . $loop . ' \{(.*?)^\}/ms', $css, $m ) ? $m[1] : 'missing: 1';
	preg_match_all( '/([a-z-]+): /', $body, $props );
	if ( array_diff( $props[1], array( 'transform', 'opacity' ) ) ) { $costly[] = $loop; }
}
ck( 'a loop moves by transform and opacity alone', array( count( $loops[1] ), $costly ), array( 8, array() ) );
$steam = 1 === preg_match( '/@keyframes wpcpm-scene-steam \{(.*?)^\}/ms', $css, $m ) ? $m[1] : '';
ck( 'the steam rises all the time and slowly: a wisp takes seven seconds, and the three do not go in step', array( substr_count( $css, 'animation: wpcpm-scene-steam 7s linear infinite;' ), false !== strpos( $css, ".wpcpm-scene__steam:nth-child( 2 ) {\n\t\tanimation-delay: -4.67s;" ), false !== strpos( $css, ".wpcpm-scene__steam:nth-child( 3 ) {\n\t\tanimation-delay: -2.33s;" ), false === strpos( $steam, 'scale' ) ), array( 1, true, true, true ) );
ck( '  her window shakes three times, each just after the wing hit the glass', array( count( $parts['tap'][3] ), array_map( static function ( $hit ) use ( $parts ) { $after = array_filter( $parts['shake'][3], static function ( $at ) use ( $hit ) { return $at > $hit && $at < $hit + 0.3; } ); return count( $after ) >= 3 && min( $after ) - $hit < 0.1; }, $parts['tap'][3] ) ), array( 3, array( true, true, true ) ) );
// Her head goes over until it is upside down, stays so for a moment, and goes on round.
$head = 1 === preg_match( '/@keyframes wpcpm-scene-head \{(.*?)^\}/ms', $css, $m ) ? (string) preg_replace( '/\s+/', ' ', $m[1] ) : '';
preg_match( '/([\d.]+)%, ([\d.]+)% \{ transform: rotate\( 180deg \); \}/', $head, $over );
ck( '  her head goes over, stands upside down for half a second at least, and goes on all the way round', array( isset( $over[2] ) && ( $over[2] - $over[1] ) * 16 / 100 >= 0.5, substr_count( $head, 'rotate( 360deg )' ), substr_count( $head, 'scale' ) ), array( true, 1, 0 ) );
ck( '  around the middle of the head', false !== strpos( $rule( '.wpcpm-scene__head' ), 'transform-origin: 32px 23px;' ) );
ck( '  at rest the lifted wing and the marks of the knock are not there', array( false !== strpos( $rule( '.wpcpm-scene__behind' ), 'opacity: 0;' ), false !== strpos( $rule( '.wpcpm-scene__knock' ), 'opacity: 0;' ) ), array( true, true ) );
ck( 'a group\'s ticket has no stub: neither the paper nor the cut of one', array( $rule( '.wpcpm-ticket--group::before' ), $rule( '.wpcpm-ticket--group::after' ) ), array( ' content: none; ', ' content: none; ' ) );
ck( 'the title, the line with the time and the one with the place break a long word', array_map( static function ( $part ) use ( $rule ) { return false !== strpos( $rule( '.wpcpm-community .wpcpm-next__' . $part ), 'overflow-wrap: break-word;' ); }, array( 'title', 'when', 'where' ) ), array( true, true, true ) );
ck( 'a button on a phone is 44px high, and a ticket in focus has its ring', array( false !== strpos( $rule( '.wpcpm-community .wpcpm-btn', '( max-width: 782px )' ), 'min-height: 44px;' ), false !== strpos( $rule( '.wpcpm-ticket__link:focus-visible::after' ), 'outline: 2px solid' ) ), array( true, true ) );
// The room comes after the words and after a tag, never before one: "Until September 23, Example City" leaves room for one.
$drawn = page();
ck( 'a tag that goes to the next line begins where the words do, and does not touch the one above it', array( false !== strpos( $rule( '.wpcpm-ticket__line > span' ), 'margin-inline-end: 4px;' ), false !== strpos( $rule( '.wpcpm-ticket__line .wpcpm-status' ), 'margin-block: 2px;' ), strpos( $rule( '.wpcpm-ticket__line .wpcpm-status' ), 'margin-inline' ), substr_count( $drawn, '<p class="wpcpm-ticket__line"><span>' ) > 0, substr_count( $drawn, '<p class="wpcpm-ticket__line"><span>' ) === substr_count( $drawn, '<p class="wpcpm-ticket__line">' ) ), array( true, true, false, true, true ) );

echo "=== Nothing leaves the site ===\n";

ck( 'no page drawn here asked for anything outside', $GLOBALS['sent'], array() );
$asks = array();
foreach ( array( 'list', 'view', 'when', 'art' ) as $part ) {
	if ( 1 === preg_match( '/remote_(get|post|request|head)|curl_|fsockopen|file_get_contents|WPCPM_Community_(Events|Groups)::run/', (string) file_get_contents( WPCPM_PLUGIN_DIR . "includes/modules/class-wpcpm-community-events-$part.php" ) ) ) {
		$asks[] = $part;
	}
}
ck( 'and the files that draw hold no way to ask, nor the reading', $asks, array() );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
