<?php
/**
 * What waits on the Mentor Report Card, and what is good to know: the rows, the counts the menu carries and the
 * "no recent note" rule on the server.
 *
 * - `triage_group()` answers `call`, `ending` or `ok` by the rule the script holds: past is ok, no notes is call,
 *   notes with unknown dates are not stale, more than the stale window is call, a known end within the ending window
 *   (a negative count too) is ending, else ok. The same table runs through `assets/js/triage.js` (bin/js/triage-group.js),
 *   with the server's group and without it, and through the one rule the server and the script share at each boundary.
 * - `triage_facts()` and `triage_data()` hand the script the notes, the age of the newest note and the days left.
 * - `waiting_items()`: Waiting for you (the questions students sent, the students with no recent note, the quiet
 *   students, availability not published), Good to know (the calls and sessions of the next 7 days, the students ending soon); the mentor's own
 *   card waits on every row, anybody else's only on the quiet student's button; `waiting_by_view()` counts them.
 * - `WPCPM_Student_Flags::quiet_line()` and `said_line()` are what `mentee_line()` prints, drawn alone.
 *
 * Run from the plugin root:  php bin/test-mentor-report-waiting.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );
define( 'WPCPM_VERSION', 'test' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['umeta']    = array();
$GLOBALS['opts']     = array();
$GLOBALS['users']    = array();
$GLOBALS['programs'] = array();
$GLOBALS['mentors']  = array();
$GLOBALS['settings'] = array();
$GLOBALS['hooks']    = array();
$GLOBALS['filters']  = array();
$GLOBALS['notes']    = array();
$GLOBALS['uid']      = 0;
$GLOBALS['clock']    = 1800000000;

function apply_filters( $hook, $value, ...$args ) { return array_key_exists( $hook, $GLOBALS['filters'] ) ? $GLOBALS['filters'][ $hook ] : $value; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['opts'][ $key ] ); return true; }
function get_user_meta( $id, $key, $single = false ) { return isset( $GLOBALS['umeta'][ $id ][ $key ] ) ? $GLOBALS['umeta'][ $id ][ $key ] : ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ $id ][ $key ] = $value; return true; }
function get_userdata( $id ) { return isset( $GLOBALS['users'][ $id ] ) ? $GLOBALS['users'][ $id ] : false; }
function user_can( $user, $cap ) {
	$user = is_object( $user ) ? $user : get_userdata( (int) $user );
	return $user && in_array( $cap, $user->caps, true );
}
function get_users( $args ) {
	$ids = array();
	foreach ( $GLOBALS['users'] as $user ) {
		if ( isset( $args['role'] ) && in_array( $args['role'], $user->roles, true ) ) {
			$ids[] = $user->ID;
		}
	}
	return $ids;
}
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function current_user_can( $cap ) { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) && user_can( $GLOBALS['users'][ $GLOBALS['uid'] ], $cap ); }
function add_query_arg( $key, $value = '', $url = '' ) {
	if ( is_array( $key ) ) {
		$url   = $value;
		$pairs = array();
		foreach ( $key as $name => $item ) {
			$pairs[] = $name . '=' . $item;
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $pairs );
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value;
}
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function get_post_status( $id ) { return 'publish'; }
function get_permalink( $id = 0 ) { return 'https://example.test/mentor/'; }
function wp_create_nonce( $action ) { return 'nonce-' . $action; }
function wp_referer_field( $display = true ) { $field = '<input type="hidden" name="_wp_http_referer" value="/here/" />'; if ( $display ) { echo $field; } return $field; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function wp_cache_set_posts_last_changed() {}
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_attr__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function date_i18n( $f, $t = false ) { return gmdate( (string) $f, false === $t ? $GLOBALS['clock'] : (int) $t ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( (string) $f, null === $t ? $GLOBALS['clock'] : (int) $t ); }
function human_time_diff( $from, $to = 0 ) { $days = (int) round( abs( $to - $from ) / DAY_IN_SECONDS ); return $days . ( 1 === $days ? ' day' : ' days' ); }

// Stand-ins for the classes the flags and the page read.
class WPCPM_Flash {
	public static function set( $channel, $value, $user_id = 0 ) { $GLOBALS['flash'][ $channel ] = $value; }
	public static function take( $channel, $user_id = 0 ) { return isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : ''; }
}
class WPCPM_Lock {
	public static function take( $name, $ttl ) { return '123'; }
	public static function release( $name, $token ) { return true; }
}
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
}
class WPCPM_Roles {
	const ROLE_STUDENT = 'wpcpm_student';
	const CAP_MANAGE   = 'wpcpm_manage_program';
	public static function id_of( $entry ) { return is_object( $entry ) ? (int) $entry->ID : (int) $entry; }
}
class WPCPM_Request {
	public static function posted_id( $name ) { return isset( $_POST[ $name ] ) ? (int) $_POST[ $name ] : 0; }
	public static function posted_key( $name, $fallback = '' ) { return isset( $_POST[ $name ] ) ? (string) $_POST[ $name ] : $fallback; }
	public static function back( ...$fallbacks ) { return (string) reset( $fallbacks ); }
	public static function id( $name ) { return 0; }
}
class WPCPM_Return {
	const FIELD     = 'wpcpm_return';
	const DASHBOARD = 'dashboard';
	public static function field( $where, $anchor = '' ) { echo '<input type="hidden" name="wpcpm_return" value="' . $where . '" />'; }
	public static function url( $default ) { return $default; }
}
class WPCPM_Students_Dashboard {
	public static function page_url() { return 'https://example.test/student/'; }
	public static function is_student( $id ) { return isset( $GLOBALS['users'][ $id ] ) && in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][ $id ]->roles, true ); }
	public static function card_gate( $gate, $id = null ) { return self::is_student( $id ) && ! ( 'S9' === $gate && in_array( (int) $id, $GLOBALS['gate_refused'] ?? array(), true ) ); }
}
// The Monday list reads the Administrators' page. No student here has an Administrator, so no mail is built.
class WPCPM_Administrators_Dashboard {
	public static function page_url() { return 'https://example.test/administrators/'; }
}
class WPCPM_Students_Sync {
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	const META_ACTIVE      = 'wpcpm_student_active';
	const META_INSTITUTION = 'wpcpm_student_institution';
	public static function get_program( $id ) { return isset( $GLOBALS['programs'][ $id ] ) ? $GLOBALS['programs'][ $id ] : array(); }
	public static function get_mentor( $id ) { return array(); }
	public static function status_of( $program ) { return isset( $program['program'] ) ? trim( $program['program'] ) : ''; }
	public static function user_for_record( $record ) {
		$id = $GLOBALS['accounts'][ (string) $record ] ?? 0;
		return $id ? new WP_User( $id, $GLOBALS['users'][ $id ]->user_email, $GLOBALS['users'][ $id ]->display_name, array() ) : null;
	}
}
class WPCPM_Program {
	public static function track( $status ) { return in_array( $status, array( 'In Sensei', 'In Sensei 50h', 'Developer Track' ), true ) ? 'track' : ''; }
}
class WPCPM_Mentor_Calls {
	// The student's own calls, for the quiet rule; and the mentor's upcoming ones, which the diary reads.
	public static function for_student( $id, $upcoming = true ) { return isset( $GLOBALS['calls'][ $id ] ) ? $GLOBALS['calls'][ $id ] : array(); }
	public static function for_mentor( $id, $upcoming = true ) { return isset( $GLOBALS['mentor_calls'][ $id ] ) ? $GLOBALS['mentor_calls'][ $id ] : array(); }
	public static function details( $call ) { return (array) $call; }
	public static function mentor_for_student( $id ) { return isset( $GLOBALS['mentors'][ $id ] ) ? get_userdata( $GLOBALS['mentors'][ $id ] ) : null; }
	public static function format_range( $start, $end, DateTimeZone $zone ) {
		$from = ( new DateTime( '@' . (int) $start ) )->setTimezone( $zone );
		$to   = ( new DateTime( '@' . (int) $end ) )->setTimezone( $zone );
		return $from->format( 'M j, H:i' ) . ' to ' . $to->format( 'H:i' );
	}
}
class WPCPM_Group_Sessions {
	public static function for_mentor( $id ) { return isset( $GLOBALS['sessions'][ $id ] ) ? $GLOBALS['sessions'][ $id ] : array(); }
}
class WPCPM_Mentor_Availability {
	public static function is_published( $id ) { return ! empty( $GLOBALS['published'][ $id ] ); }
	public static function summary( $id ) { return 'No availability set, so students can&#039;t book &amp; call yet.'; }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'Europe/Warsaw' ); }
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
}
class WPCPM_Sign_Ins {
	const META_SIGN_IN = 'wpcpm_last_sign_in';
	const META_VISIT   = 'wpcpm_last_visit';
}
class WPCPM_Mentors_Sync {
	const META_MENTEES = 'wpcpm_mentees';
	public static function resolve_stored( $value, $table ) { return (string) $value; }
}
/** The notes: dates (`post_date_gmt`) by record, from `$GLOBALS['notes']`. */
class WPCPM_Mentor_Notes {
	const AUDIENCE_MENTOR = 'mentor';
	public static function anchor( $record ) { return 'wpcpm-student-' . $record; }
	public static function get_notes( $record, $audience, $with_need_help = false ) {
		$out = array();
		foreach ( $GLOBALS['notes'][ $record ] ?? array() as $date ) {
			$out[] = (object) array( 'post_date_gmt' => $date );
		}
		return $out;
	}
	public static function count_notes( $record, $audience ) { return count( self::get_notes( $record, $audience ) ); }
}
/** The questions sent from Need help?: how many wait, by record. */
class WPCPM_Student_Questions {
	public static function waiting_count( $record ) { return (int) ( $GLOBALS['waiting'][ $record ] ?? 0 ); }
}
class WP_User {
	public $ID = 0, $user_email = '', $user_registered = '', $display_name = '', $user_login = '', $roles = array(), $caps = array();
	public function __construct( $id, $email, $name, $caps ) { $this->ID = $id; $this->user_email = $email; $this->display_name = $name; $this->user_login = $name; $this->caps = $caps; }
}
class WPCPM_Institution_Record {
	public static function get( $record_id ) { return array(); }
}
class WPCPM_Manager_Booking {
	public static function url_for( $user_id ) { return ''; }
}
class WPCPM_Institutions_Index {
	public static function row( $id ) { return null; }
}
class WPCPM_Countries {
	public static function routing( $id ) { return null; }
}
class WPCPM_Test_Institutions {
	public static function is_test( $id ) { return false; }
}

class WP_Post { public $ID, $post_title, $post_date_gmt, $facts; }
$GLOBALS['news_events'] = array();
$GLOBALS['news_offers'] = array();
$GLOBALS['news_posts'] = array();
$GLOBALS['news_live'] = true;
class WPCPM_Sponsor_Event_List {
	public static function shows( $viewer ) { return $GLOBALS['news_live'] && ! empty( $GLOBALS['news_events'] ); }
}
class WPCPM_Sponsor_Event {
	public static function open_for( $viewer ) { $GLOBALS['events_reader'] = $viewer->ID; return $GLOBALS['news_events']; }
	public static function facts( $event ) { return $event->facts; }
}
class WPCPM_Sponsor_Tools {
	const AUDIENCE_MENTORS = 'mentors';
	const AUDIENCE_STUDENTS = 'students';
	public static function enabled( $audience ) { return $GLOBALS['news_live']; }
	public static function offers_for( $audience, $viewer ) { $GLOBALS['offers_reader'] = array( $audience, $viewer->ID ); return $GLOBALS['news_offers']; }
}
function get_post( $id ) { return $GLOBALS['news_posts'][ $id ] ?? null; }
function news_only( $rows ) { return array_values( array_filter( $rows, static function ( $row ) { return 'news' === $row['kind']; } ) ); }

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-activity.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-flags.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-assistant.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $checks;
	++$checks;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
	}
}

$T   = 1800000000; // 2027-01-15 08:00:00 UTC.
$D   = DAY_IN_SECONDS;
$NOW = $T + 60;
$M   = 'WPCPM_Mentors_Dashboard';

/** A followed student whose last sign-in was $quiet days before $T, with a record and an account. */
function student( $id, $quiet, $record, $active = 1 ) {
	global $T, $D;
	$GLOBALS['users'][ $id ] = (object) array(
		'ID'              => $id,
		'user_registered' => gmdate( 'Y-m-d H:i:s', $T - 400 * $D ),
		'user_email'      => 'student' . $id . '@example.test',
		'display_name'    => 'Example Student ' . $id,
		'roles'           => array( WPCPM_Roles::ROLE_STUDENT ),
		'caps'            => array(),
	);
	$GLOBALS['umeta'][ $id ] = array(
		WPCPM_Sign_Ins::META_SIGN_IN        => (string) ( $T - $quiet * $D ),
		WPCPM_Students_Sync::META_ACTIVE    => $active,
		WPCPM_Students_Sync::META_RECORD_ID => $record,
	);
	$GLOBALS['programs'][ $id ]    = array( 'program' => 'In Sensei', 'name' => 'Example Student ' . $id );
	$GLOBALS['accounts'][ $record ] = $id;
}

function person( $id, $caps = array() ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, 'p' . $id . '@example.test', 'Example Person ' . $id, $caps );
	return $GLOBALS['users'][ $id ];
}

/** A call or a group session of the mentor's diary, as `details()` answers for it. */
function call( $id, $start, $name, $group = false ) {
	return array( 'id' => $id, 'start' => $start, 'end' => $start + 1800, 'name' => $name, 'is_group' => $group, 'booked' => $start - 86400 );
}

/**
 * The mentor's page as the demo set holds it: one student with no recent note, one who is quiet, one ending in 40 days,
 * one past student who is quiet too, availability unpublished, two calls and a session in the next 7 days, one call in 9.
 */
function the_page() {
	global $T, $D, $M;
	$GLOBALS['umeta']    = array();
	$GLOBALS['opts']     = array( 'wpcpm_mentor_page_id' => 5, 'date_format' => 'M j, Y' );
	$GLOBALS['users']    = array();
	$GLOBALS['programs'] = array();
	$GLOBALS['accounts'] = array();
	$GLOBALS['mentors']  = array();
	$GLOBALS['calls']    = array();
	$GLOBALS['notes']    = array();
	$GLOBALS['flash']    = array();
	$GLOBALS['filters']  = array();
	$GLOBALS['settings'] = array( 'student_flags_mode' => 'on', 'student_quiet_days' => 14 );
	$GLOBALS['published'] = array();
	$GLOBALS['waiting']  = array();
	$GLOBALS['uid']      = 100;
	WPCPM_Mentors_Dashboard::forget();

	person( 100 );
	person( 60, array( WPCPM_Roles::CAP_MANAGE ) );
	person( 77 );

	student( 1, 1, 'recEXAMPLE001' );
	student( 2, 20, 'recEXAMPLE002' );
	student( 3, 1, 'recEXAMPLE003' );
	student( 4, 30, 'recEXAMPLE004' );
	$GLOBALS['mentors'] = array( 1 => 100, 2 => 100, 3 => 100, 4 => 100 );

	$GLOBALS['notes']['recEXAMPLE002'] = array( gmdate( 'Y-m-d H:i:s', $T - 5 * $D ) );
	$GLOBALS['notes']['recEXAMPLE003'] = array( gmdate( 'Y-m-d H:i:s', $T - 3 * $D ) );

	$mentees = array(
		array( 'record_id' => 'recEXAMPLE001', 'name' => 'Example Student One', 'end' => gmdate( 'Y-m-d', $T + 200 * $D ), 'is_past' => false ),
		array( 'record_id' => 'recEXAMPLE002', 'name' => 'Example Student Two', 'end' => '', 'is_past' => false ),
		array( 'record_id' => 'recEXAMPLE003', 'name' => 'Example Student Three', 'end' => gmdate( 'Y-m-d', $T + 40 * $D ), 'is_past' => false ),
		array( 'record_id' => 'recEXAMPLE004', 'name' => 'Example Past Student', 'end' => gmdate( 'Y-m-d', $T - 90 * $D ), 'is_past' => true ),
	);
	$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = $mentees;

	$call_b  = call( 12, $T + 5 * $D, 'Example Student Three' );
	$call_a  = call( 11, $T + 2 * $D, 'Example Student Two' );
	$session = call( 13, $T + 3 * $D, '', true );
	$later   = call( 14, $T + 9 * $D, 'Example Student One' );
	$GLOBALS['mentor_calls'][100] = array( $call_a, $session, $call_b, $later );
	$GLOBALS['sessions'][100]     = array( $session );

	WPCPM_Student_Flags::run_daily( $T );
}

function rows_for( $viewer_id, $now = null ) {
	global $NOW, $M;
	return WPCPM_Mentors_Dashboard::waiting_items( $GLOBALS['users'][100], $GLOBALS['users'][ $viewer_id ], 60 === $viewer_id, null === $now ? $NOW : $now );
}
function col( array $rows, $key ) { return array_map( static function ( $row ) use ( $key ) { return $row[ $key ]; }, $rows ); }

/** Run node over triage.js with a scenario; the groups it filed, by record. Null when node is absent. */
function node_groups( array $scenario ) {
	static $node = null;
	if ( null === $node ) {
		$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
	}
	if ( '' === $node ) {
		return null;
	}
	$out    = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/triage-group.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/triage.js' ) . ' ' . escapeshellarg( (string) json_encode( $scenario ) ) . ' 2>&1', $out, $status );
	$groups = array();
	foreach ( $out as $line ) {
		if ( preg_match( '/^(\S+) (call|ending|ok|none)$/', $line, $m ) ) {
			$groups[ $m[1] ] = $m[2];
		} elseif ( 'interaction passed' === $line ) {
			$groups['_interaction'] = true;
		} elseif ( 0 === strpos( $line, 'order ' ) ) {
			$groups['_order'] = substr( $line, 6 );
		}
	}
	$groups['_status'] = $status;
	$groups['_last']   = end( $out );
	return $groups;
}

echo "=== The rule, as a table ===\n";
$table = array(
	array( array( false, 0, null, 10 ), 'call', 'no notes at all is a call, though the end is near' ),
	array( array( false, 2, 30, null ), 'ok', '30 days since the last note is not more than the window' ),
	array( array( false, 2, 31, null ), 'call', '31 days is more than the window' ),
	array( array( false, 2, null, 5 ), 'ending', 'notes with no readable date are not stale, and 5 days left is ending' ),
	array( array( false, 1, 0, -3 ), 'ending', 'an end already passed, a student not yet past, is ending' ),
	array( array( false, 1, 1, 60 ), 'ending', '60 days left is inside the window' ),
	array( array( false, 1, 1, 61 ), 'ok', '61 days left is outside it' ),
	array( array( true, 0, null, 5 ), 'ok', 'a past student is on track whatever else is true' ),
);
foreach ( $table as $row ) {
	ck( 'triage_group: ' . $row[2], $M::triage_group( ...$row[0] ), $row[1] );
}
ck( 'a note-less student with no end is a call', $M::triage_group( false, 0, null, null ), 'call' );
ck( 'no notes and an unreadable date: still a call', $M::triage_group( false, 0, 3, 90 ), 'call' );

$GLOBALS['filters']['wpcpm_stale_note_days'] = 10;
$GLOBALS['filters']['wpcpm_ending_soon_days'] = 5;
ck( 'the stale window comes from its filter: 11 days is a call, 10 is not', array( $M::triage_group( false, 1, 11, null ), $M::triage_group( false, 1, 10, null ) ), array( 'call', 'ok' ) );
ck( 'the ending window comes from its filter: 5 days is ending, 6 is not', array( $M::triage_group( false, 1, 1, 5 ), $M::triage_group( false, 1, 1, 6 ) ), array( 'ending', 'ok' ) );
$GLOBALS['filters']['wpcpm_stale_note_days'] = 0;
$GLOBALS['filters']['wpcpm_ending_soon_days'] = -4;
ck( 'both windows are at least 1 day', array( $M::triage_group( false, 1, 1, null ), $M::triage_group( false, 1, 2, null ), $M::triage_group( false, 1, 1, 1 ), $M::triage_group( false, 1, 1, 2 ) ), array( 'ok', 'call', 'ending', 'ok' ) );
$GLOBALS['filters'] = array();

echo "\n=== The same table through the script ===\n";
$today = '2026-12-14';
function day( $today, $offset ) { return gmdate( 'Y-m-d', strtotime( $today . ' 00:00:00 UTC' ) + $offset * DAY_IN_SECONDS ); }
$students_with = array();
$students_wo   = array();
$wanted        = array();
foreach ( $table as $i => $row ) {
	list( $was_past, $kept, $last, $left ) = $row[0];
	$info = array( 'notes' => $kept, 'end' => null === $left ? '' : day( $today, $left ), 'isPast' => $was_past );
	$base = array( 'info' => $info, 'dates' => ( $kept > 0 && null !== $last ) ? array( day( $today, -$last ) . 'T00:00:00+00:00' ) : array() );
	$students_wo[ 'r' . $i ]   = $base;
	$students_with[ 'r' . $i ] = $base;
	$students_with[ 'r' . $i ]['info']['group'] = $row[1];
	$wanted[ 'r' . $i ] = $row[1];
}
$with = node_groups( array( 'today' => $today, 'students' => $students_with ) );
$wo   = node_groups( array( 'today' => $today, 'students' => $students_wo ) );
if ( null === $with ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$status = array( $with['_status'], $with['_last'], $wo['_status'], $wo['_last'] );
	unset( $with['_status'], $with['_last'], $with['_order'], $wo['_status'], $wo['_last'], $wo['_order'] );
	ck( 'node ran the script both times and printed its last line', $status, array( 0, 'done', 0, 'done' ) );
	ck( 'with the server\'s group, the script files every row as the server does', $with, $wanted );
	ck( 'without it, the script\'s own rule files every row the same way', $wo, $wanted );

	$ask = node_groups( array( 'today' => $today, 'students' => array(
		'won'  => array( 'info' => array( 'group' => 'ok', 'end' => '' ), 'dates' => array(), 'cards' => 0 ),
		'own'  => array( 'info' => array( 'end' => '' ), 'dates' => array(), 'cards' => 0 ),
	) ) );
	ck( 'a student the server files ok, whose page shows no notes, is ok: the server wins', array( $ask['won'], $ask['own'] ), array( 'ok', 'call' ) );
	$ask = node_groups( array( 'today' => $today, 'students' => array(
		'call'   => array( 'info' => array( 'group' => 'call', 'notes' => 1, 'end' => '' ), 'dates' => array( $today . 'T09:00:00+00:00' ), 'cards' => 0 ),
		'ending' => array( 'info' => array( 'group' => 'ending', 'notes' => 1, 'end' => '' ), 'dates' => array( $today . 'T09:00:00+00:00' ), 'cards' => 0 ),
	) ) );
	ck( 'and so it does when it files a student with a fresh note as a call, or with no end date as ending', array( $ask['call'], $ask['ending'] ), array( 'call', 'ending' ) );

	$band = node_groups( array( 'today' => $today, 'head' => true, 'students' => array(
		'a' => array( 'info' => array( 'notes' => 1, 'end' => '' ), 'dates' => array( $today . 'T09:00:00+00:00' ) ),
	) ) );
	ck( 'the script keeps the server filter and search below the head without an extra counts band', $band['_order'] ?? '', 'wpcpm-head,wpcpm-ui-bar,div' );

	$interactive = node_groups( array( 'today' => $today, 'exercise' => true, 'parts' => true, 'students' => array(
		'exampleCall' => array( 'info' => array( 'name' => 'Example Call', 'group' => 'call', 'notes' => 0, 'search' => 'examplecall' ) ),
		'exampleOk'   => array( 'info' => array( 'name' => 'Example On Track', 'group' => 'ok', 'notes' => 1, 'search' => 'exampleok' ) ),
	) ) );
	ck( 'the table filters, searches, clears, opens the note field and keeps open rows', array( $interactive['_status'], $interactive['_interaction'] ?? false ), array( 0, true ) );

	$near = node_groups( array( 'today' => $today, 'students' => array(
		'a' => array( 'info' => array( 'notes' => 1, 'end' => '' ), 'dates' => array( '2026-11-13T23:30:00+00:00' ) ),
		'b' => array( 'info' => array( 'notes' => 1, 'end' => '' ), 'dates' => array( '2026-11-13T11:00:00+00:00' ) ),
	) ) );
	ck( 'the script rounds a note\'s age: 30 days and half an hour is 30 (on track), 30 days and 13 hours is 31 (a call)', array( $near['a'], $near['b'] ), array( 'ok', 'call' ) );
	$GLOBALS['notes']['recNEAR'] = array( '2026-11-13 23:30:00' );
	$a = $M::triage_facts( array( 'record_id' => 'recNEAR', 'end' => '' ), $today );
	$GLOBALS['notes']['recNEAR'] = array( '2026-11-13 11:00:00' );
	$b = $M::triage_facts( array( 'record_id' => 'recNEAR', 'end' => '' ), $today );
	ck( 'and the server rounds it the same way', array( $a['lastNoteDays'], $a['group'], $b['lastNoteDays'], $b['group'] ), array( 30, 'ok', 31, 'call' ) );
}

echo "\n=== The facts the script is handed ===\n";
the_page();
$GLOBALS['notes']['recX'] = array( '2026-12-12 23:30:00' );
$f = $M::triage_facts( array( 'record_id' => 'recX', 'end' => '', 'is_past' => false ), '2026-12-14' );
ck( 'a note written at 23:30 UTC two days before today, counted from midnight of today, is 1 day old (rounded, as the script rounds)', $f['lastNoteDays'], 1 );
$GLOBALS['notes']['recX'] = array( '2026-12-13 23:30:00' );
$f = $M::triage_facts( array( 'record_id' => 'recX', 'end' => '', 'is_past' => false ), '2026-12-14' );
ck( 'a note written at 23:30 UTC yesterday is 30 minutes before midnight: 0 days, by the same sum', array( $f['notes'], $f['lastNoteDays'] ), array( 1, 0 ) );
$GLOBALS['notes']['recX'] = array( '2026-12-14 07:00:00' );
ck( 'a note from later today is 0, never negative', $M::triage_facts( array( 'record_id' => 'recX', 'end' => '' ), '2026-12-14' )['lastNoteDays'], 0 );
$GLOBALS['notes']['recX'] = array( '2026-11-01 10:00:00', '2026-12-01 10:00:00', '2026-10-01 10:00:00' );
ck( 'the newest of several notes is the one that counts', $M::triage_facts( array( 'record_id' => 'recX', 'end' => '' ), '2026-12-14' )['lastNoteDays'], 13 );
$GLOBALS['notes']['recX'] = array( '0000-00-00 00:00:00' );
ck( 'notes whose dates cannot be read count, and have no age', $M::triage_facts( array( 'record_id' => 'recX', 'end' => '' ), '2026-12-14' ), array( 'notes' => 1, 'lastNoteDays' => null, 'daysLeft' => null, 'group' => 'ok' ) );
ck( 'days left, from the end date as the page formats it', array(
	$M::triage_facts( array( 'record_id' => 'recY', 'end' => '2027-02-12' ), '2026-12-14' )['daysLeft'],
	$M::triage_facts( array( 'record_id' => 'recY', 'end' => '2026-12-11 18:00:00' ), '2026-12-14' )['daysLeft'],
	$M::triage_facts( array( 'record_id' => 'recY', 'end' => '' ), '2026-12-14' )['daysLeft'],
), array( 60, -3, null ) );
ck( 'a student with no notes and the end in 10 days is a call, not ending', $M::triage_facts( array( 'record_id' => 'recY', 'end' => '2026-12-24', 'is_past' => false ), '2026-12-14' ), array( 'notes' => 0, 'lastNoteDays' => null, 'daysLeft' => 10, 'group' => 'call' ) );
ck( 'a past student is ok whatever the notes say', $M::triage_facts( array( 'record_id' => 'recY', 'end' => '2026-12-24', 'is_past' => true ), '2026-12-14' )['group'], 'ok' );

the_page();
$data = $M::triage_data( 100 );
$cards = array();
foreach ( $data['students'] as $record => $info ) {
	$cards[ $record ] = array( $info['notes'], $info['lastNoteDays'], $info['group'] );
}
ck( 'triage_data hands each student the notes, the age of the newest and the group', $cards, array(
	'recEXAMPLE001' => array( 0, null, 'call' ),
	'recEXAMPLE002' => array( 1, 5, 'ok' ),
	'recEXAMPLE003' => array( 1, 3, 'ending' ),
	'recEXAMPLE004' => array( 0, null, 'ok' ),
) );
ck( 'and the windows still come from the same two filters', $data['windows'], array( 'endingSoon' => 60, 'staleNote' => 30 ) );
$GLOBALS['filters']['wpcpm_stale_note_days'] = 2;
ck( 'the rule sentences use the filtered windows', array_column( $M::triage_data( 100 )['groups'], 'why' ), array( 'No note in the last 2 days, or no note yet.', 'Internship ends within 60 days.', 'Notes are up to date.' ) );
ck( 'a changed filter changes the window and the group together', array( $M::triage_data( 100 )['windows']['staleNote'], $M::triage_data( 100 )['students']['recEXAMPLE002']['group'] ), array( 2, 'call' ) );
$GLOBALS['filters'] = array();

echo "\n=== The mentor's own card: Waiting for you ===\n";
the_page();
$rows = rows_for( 100 );
$wait = array_values( array_filter( $rows, static function ( $r ) { return 'waits' === $r['kind']; } ) );
ck( 'three rows wait, in order: a call, the quiet student, availability', col( $wait, 'title' ), array( 'Example Student One', 'Example Student Two', 'Your availability is not published' ) );
ck( 'each is tagged Pending and counts once', array( col( $wait, 'tag' ), col( $wait, 'count' ) ), array( array( 'Pending', 'Pending', 'Pending' ), array( 1, 1, 1 ) ) );
ck( 'the call row says No notes, and offers Add a note at the student\'s card', array( $wait[0]['why'], $wait[0]['action'], $wait[0]['card'], $wait[0]['item'], $wait[0]['args'], $wait[0]['href'] ), array( 'No notes', 'Add a note', 'student', 'wpcpm-student-recEXAMPLE001', array( 'wpcpm_student' => 'recEXAMPLE001' ), 'https://example.test/mentor/?wpcpm_view=students&wpcpm_student=recEXAMPLE001#wpcpm-student-recEXAMPLE001' ) );
ck( 'the quiet row says how long, and holds the button', array( $wait[1]['why'], false !== strpos( $wait[1]['markup'], 'name="action" value="wpcpm_student_talked"' ), false !== strpos( $wait[1]['markup'], 'name="student" value="2"' ), $wait[1]['card'], $wait[1]['item'] ), array( 'Not seen on the site for 20 days.', true, true, 'student', 'wpcpm-student-recEXAMPLE002' ) );
ck( 'the availability row says what the page says, unescaped once', array( $wait[2]['why'], $wait[2]['action'], $wait[2]['card'], $wait[2]['href'] ), array( 'No availability set, so students can\'t book & call yet.', 'Set your availability', 'availability', 'https://example.test/mentor/?wpcpm_view=availability#wpcpm-availability' ) );
ck( 'a mentor with notes, quiet for 40 days, is told how long ago the last one was', ( function () use ( $T ) {
	the_page();
	$GLOBALS['notes']['recEXAMPLE002'] = array( gmdate( 'Y-m-d H:i:s', $T - 40 * DAY_IN_SECONDS ) );
	$rows = rows_for( 100 );
	return $rows[1]['title'] . ' / ' . $rows[1]['why'];
} )(), 'Example Student Two / Last note 40 days ago.' );
ck( 'the past student, quiet as they are, has no row', in_array( 'Example Past Student', col( $rows, 'title' ), true ), false );

echo "\n=== A question a student sent ===\n";
/** The rows of the question a student sent, as the page draws them for a reader. */
function question_rows( $viewer_id ) {
	return array_values( array_filter( rows_for( $viewer_id ), static function ( $row ) { return 0 === strpos( $row['key'], 'question-' ); } ) );
}
the_page();
$GLOBALS['waiting'] = array( 'recEXAMPLE003' => 1, 'recEXAMPLE002' => 2, 'recEXAMPLE004' => 1 );
$asked = question_rows( 100 );
ck( 'each current student whose question waits has a row, first of all; the past student has none', array( col( $asked, 'title' ), array_slice( col( rows_for( 100 ), 'title' ), 0, 2 ) ), array( array( 'Example Student Two', 'Example Student Three' ), array( 'Example Student Two', 'Example Student Three' ) ) );
ck( 'it says how many wait, and waits for the mentor', array( col( $asked, 'why' ), col( $asked, 'kind' ), col( $asked, 'tag' ), col( $asked, 'count' ) ), array( array( '2 questions wait for an answer.', '1 question waits for an answer.' ), array( 'waits', 'waits' ), array( 'Pending', 'Pending' ), array( 1, 1 ) ) );
ck( 'and opens the student\'s card, where the question and its button are', array( $asked[1]['action'], $asked[1]['card'], $asked[1]['item'], $asked[1]['args'] ), array( 'Open the card', 'student', 'wpcpm-student-recEXAMPLE003', array( 'wpcpm_student' => 'recEXAMPLE003' ) ) );
$GLOBALS['uid'] = 60;
ck( 'an Administrator on the mentor\'s card reads it With the mentor, counted nowhere', array( col( question_rows( 60 ), 'kind' ), col( question_rows( 60 ), 'tag' ), col( question_rows( 60 ), 'count' ) ), array( array( 'neutral', 'neutral' ), array( 'With the mentor', 'With the mentor' ), array( 0, 0 ) ) );
$GLOBALS['uid'] = 100;
the_page();
ck( 'with no question waiting there is no row', question_rows( 100 ), array() );

echo "\n=== A new mentor ===\n";
the_page();
$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = array();
$GLOBALS['mentor_calls'][100] = array();
$GLOBALS['sessions'][100]     = array();
$new = rows_for( 100 );
ck( 'whose hours are not set reads that no student can book them yet, with the way to set the hours', array( col( $new, 'title' ), col( $new, 'why' ), col( $new, 'action' ), col( $new, 'card' ), col( $new, 'kind' ) ), array( array( 'Your availability is not published' ), array( 'No availability set, so students can\'t book & call yet.' ), array( 'Set your availability' ), array( 'availability' ), array( 'waits' ) ) );
ck( 'so the Overview does not say that nothing waits', strpos( WPCPM_Report_Card_Frame::groups( 'mentor', $new ), 'Nothing waits for you.' ), false );
$GLOBALS['published'][100] = true;
ck( 'and once the hours are set nothing waits', rows_for( 100 ), array() );
the_page();
$rows = rows_for( 100 );

echo "\n=== Good to know ===\n";
$known = array_values( array_filter( $rows, static function ( $r ) { return 'neutral' === $r['kind']; } ) );
ck( 'the two calls, the session and the student ending, in that order; not the call in 9 days', col( $known, 'title' ), array( 'Example Student Two', 'Example Student Three', 'Group session', 'Example Student Three' ) );
ck( 'every one is neutral, with no tag, and counts nowhere', array( col( $known, 'tag' ), col( $known, 'count' ) ), array( array( '', '', '', '' ), array( 0, 0, 0, 0 ) ) );
ck( 'the call row gives the time as the diary does, in the diary\'s zone, and sends to the calls', array( $known[0]['why'], $known[0]['action'], $known[0]['card'], $known[0]['href'] ), array( 'Jan 17, 09:00 to 09:30', 'See the calls', 'calls', 'https://example.test/mentor/?wpcpm_view=calls#wpcpm-calls' ) );
ck( 'the session row reads the same way', array( $known[2]['why'], $known[2]['action'] ), array( 'Jan 18, 09:00 to 09:30', 'See the calls' ) );
ck( 'the student ending says when, in the site\'s date format, and opens the card', array( $known[3]['why'], $known[3]['action'], $known[3]['card'], $known[3]['item'], $known[3]['args'] ), array( 'Ends on Feb 24, 2027.', 'Open the card', 'student', 'wpcpm-student-recEXAMPLE003', array( 'wpcpm_student' => 'recEXAMPLE003' ) ) );
ck( 'the rows that wait come first, then Good to know', col( $rows, 'kind' ), array( 'waits', 'waits', 'waits', 'neutral', 'neutral', 'neutral', 'neutral' ) );
ck( 'a mentor whose students have all finished is told nothing about availability', ( function () {
	the_page();
	$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => 'recEXAMPLE004', 'name' => 'Example Past Student', 'end' => '', 'is_past' => true ) );
	return col( rows_for( 100 ), 'card' );
} )(), array( 'calls', 'calls', 'calls' ) );
ck( 'with the availability published there is no row for it', ( function () {
	the_page();
	$GLOBALS['published'][100] = true;
	return in_array( 'availability', col( rows_for( 100 ), 'card' ), true );
} )(), false );

echo "\n=== The same card, read by an Administrator ===\n";
the_page();
$GLOBALS['uid'] = 60;
$rows  = rows_for( 60 );
$byTitle = array();
foreach ( $rows as $row ) { $byTitle[ $row['title'] . '|' . $row['card'] ] = $row; }
$call = $byTitle['Example Student One|student'];
ck( 'the student with no recent note is With the mentor, counted nowhere', array( $call['kind'], $call['tag'], $call['count'] ), array( 'neutral', 'With the mentor', 0 ) );
$avail = $byTitle['Your availability is not published|availability'];
ck( 'and so is availability', array( $avail['kind'], $avail['tag'], $avail['count'] ), array( 'neutral', 'With the mentor', 0 ) );
$quiet = $byTitle['Example Student Two|student'];
ck( 'the quiet student waits for an Administrator, who may press the button', array( $quiet['kind'], $quiet['tag'], $quiet['count'], false !== strpos( $quiet['markup'], '<form' ) ), array( 'waits', 'Pending', 1, true ) );
ck( 'an Administrator the student\'s card refuses sees the quiet row With the mentor, with no button the handler would refuse', ( function () {
	$GLOBALS['gate_refused'] = array( 2 );
	WPCPM_Mentors_Dashboard::forget();
	$found = 'missing';
	foreach ( rows_for( 60 ) as $row ) {
		if ( 'Example Student Two' === $row['title'] && 'student' === $row['card'] ) {
			$found = array( $row['kind'], $row['tag'], $row['count'], false !== strpos( $row['markup'], '<form' ) );
		}
	}
	$GLOBALS['gate_refused'] = array();
	WPCPM_Mentors_Dashboard::forget();
	return $found;
} )(), array( 'neutral', 'With the mentor', 0, false ) );
ck( 'the links keep the mentor the Administrator is reading', array( $call['href'], $avail['href'] ), array( 'https://example.test/mentor/?wpcpm_view=students&wpcpm_student=recEXAMPLE001&wpcpm_mentor=100#wpcpm-student-recEXAMPLE001', 'https://example.test/mentor/?wpcpm_view=availability&wpcpm_mentor=100#wpcpm-availability' ) );
ck( 'Good to know reads the same for them', array_values( array_map( static function ( $r ) { return $r['title']; }, array_filter( $rows, static function ( $r ) { return 'neutral' === $r['kind'] && '' === $r['tag']; } ) ) ), array( 'Example Student Two', 'Example Student Three', 'Group session', 'Example Student Three' ) );
ck( 'another mentor, who may not press for this student, sees the quiet row With the mentor, with no button, and a way to the student\'s card', ( function () {
	$GLOBALS['uid'] = 77;
	$rows = rows_for( 77 );
	foreach ( $rows as $row ) {
		if ( 'Example Student Two' === $row['title'] && 'student' === $row['card'] ) {
			return array( $row['kind'], $row['tag'], $row['count'], $row['markup'], $row['action'], false !== strpos( $row['href'], 'wpcpm_view=students' ) && false !== strpos( $row['href'], '#wpcpm-student-recEXAMPLE002' ) );
		}
	}
	return 'missing';
} )(), array( 'neutral', 'With the mentor', 0, '', 'Open the card', true ) );
ck( 'a quiet row with the button has no second action', $quiet['action'], '' );

echo "\n=== The daily run on a Monday ===\n";
// The menu counts below run the daily run on today's clock, and on a Monday that run also makes the Monday list.
// Running it once on a pinned Monday makes every day's run need what a real Monday's needs.
$kept_T = $T;
$T      = 1800000000 + 3 * DAY_IN_SECONDS; // Monday 18 January 2027, 08:00 UTC.
the_page();
ck( 'the run on a Monday notes the Monday list for its week', get_option( WPCPM_Student_Flags::OPT_WEEKLY ), '2027-03' );
$T = $kept_T;

echo "\n=== What the menu counts ===\n";
// The counts are read at the time of the request, as the menu is: the page is built around now, not around $T.
$kept_T = $T;
$T      = time() - 3600;
the_page();
ck( 'the mentor: two waiting at My students, one at Availability, three in all', $M::waiting_by_view( $GLOBALS['users'][100], $GLOBALS['users'][100], false ), array( 'students' => 2, 'availability' => 1, 'overview' => 3 ) );
$GLOBALS['uid'] = 60;
ck( 'an Administrator: the one button', $M::waiting_by_view( $GLOBALS['users'][100], $GLOBALS['users'][60], true ), array( 'students' => 1, 'overview' => 1 ) );
$GLOBALS['uid'] = 100;
$GLOBALS['published'][100] = true;
ck( 'the answer is kept for the request: an availability published since is not read', $M::waiting_by_view( $GLOBALS['users'][100], $GLOBALS['users'][100], false )['overview'], 3 );
$M::forget();
ck( 'and forget() empties it', $M::waiting_by_view( $GLOBALS['users'][100], $GLOBALS['users'][100], false ), array( 'students' => 2, 'overview' => 2 ) );

$T = $kept_T;

echo "\n=== A press just made ===\n";
the_page();
$GLOBALS['flash']['student-talked'] = array( 'student' => 2, 'name' => 'Example Student Two', 'at' => time() );
ck( 'the student the press was for has no row', col( rows_for( 100 ), 'title' ), array( 'Example Student One', 'Your availability is not published', 'Example Student Two', 'Example Student Three', 'Group session', 'Example Student Three' ) );

echo "\n=== The lines the card and the rows share ===\n";
the_page();
ck( 'quiet_line says it for one day', WPCPM_Student_Flags::quiet_line( 1 ), 'Not seen on the site for 1 day.' );
ck( 'and for twenty', WPCPM_Student_Flags::quiet_line( 20 ), 'Not seen on the site for 20 days.' );
ck( 'said_line is empty with no press', WPCPM_Student_Flags::said_line(), '' );
$GLOBALS['flash']['student-talked'] = array( 'student' => 2, 'name' => 'Example Student Two', 'at' => time() );
$said = WPCPM_Student_Flags::said_line();
ck( 'after a press it is the line the card prints for that student', $said, WPCPM_Student_Flags::mentee_line( 2, true, $NOW ) );
ck( 'with the sentence for a student who is not the reader', false !== strpos( $said, 'Noted. Example Student Two is off the list until they go quiet again.' ), true );
ck( 'and for the reader\'s own card, the sentence to them', false !== strpos( WPCPM_Student_Flags::said_line( true ), 'Noted, thank you for letting us know.' ), true );
unset( $GLOBALS['flash']['student-talked'] );
$line_yes = WPCPM_Student_Flags::mentee_line( 2, true, $NOW );
$line_no  = WPCPM_Student_Flags::mentee_line( 2, false, $NOW );
ck( 'mentee_line, byte for byte as before: the line and the button', $line_yes, '<div class="wpcpm-quiet__notice"><p>Not seen on the site for 20 days.</p><form class="wpcpm-quiet__talked" method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Saving"><input type="hidden" name="_wpnonce" value="nonce-wpcpm_student_talked_2" /><input type="hidden" name="_wp_http_referer" value="/here/" /><input type="hidden" name="action" value="wpcpm_student_talked" /><input type="hidden" name="student" value="2" /><button type="submit" class="wpcpm-button wpcpm-button--secondary">We&#039;ve already talked <span class="screen-reader-text">for Example Student 2</span></button></form></div>' );
ck( 'and with no button', $line_no, '<div class="wpcpm-quiet__notice"><p>Not seen on the site for 20 days.</p></div>' );
ck( 'and nothing for a student who is not quiet', WPCPM_Student_Flags::mentee_line( 1, true, $NOW ), '' );

// News belongs to the reader's own card and never to its waiting counts.
the_page();
$news_owner = $GLOBALS['users'][100];
$news_admin = $GLOBALS['users'][60];
$news_now = time();
$GLOBALS['uid'] = 100;
$GLOBALS['manage'] = false;
$news_read = static function ( $viewer, $manage = false ) use ( $news_owner, $news_now ) { return news_only( WPCPM_Mentors_Dashboard::waiting_items( $news_owner, $viewer, $manage, $news_now ) ); };
$M::forget();
$news_counts = WPCPM_Mentors_Dashboard::waiting_by_view( $news_owner, $news_owner, false );
foreach ( array( 10, 40, 30 ) as $age ) {
	$id = 700 + $age;
	$post = new WP_Post( $id, $news_now + 7200 );
	$post->ID = $id;
	$post->post_title = 'Example event ' . $age;
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', $news_now - $age * DAY_IN_SECONDS );
	$post->facts = array( 'start' => $news_now + 7200, 'end' => $news_now + 10800 );
	$GLOBALS['news_events'][] = $post;
	$GLOBALS['news_posts'][ $id + 100 ] = clone $post;
	$GLOBALS['news_offers'][] = array( 'id' => $id + 100, 'title' => 'Example offer ' . $age );
}
$news = $news_read( $news_owner );
foreach ( array( 'event', 'offer' ) as $type ) {
	$recent = array_values( array_filter( $news, static function ( $row ) use ( $type ) { return 'New ' . $type . ': Example ' . $type . ' 10' === $row['title']; } ) );
	ck( $type . ' published ten days ago is New news with no count', array( count( $recent ), $recent[0]['tag'] ?? null, $recent[0]['count'] ?? null ), array( 1, 'New', 0 ) );
	$card = 'event' === $type ? 'sevents' : 'tools';
	$action = 'event' === $type ? 'See the events' : 'See the offers';
	ck( $type . ' news opens its view and anchor', array( $recent[0]['card'] ?? null, $recent[0]['action'] ?? null, $recent[0]['href'] ?? null ), array( $card, $action, WPCPM_Mentors_Dashboard::view_card_url( $card ) ) );
	$why = 'event' === $type ? WPCPM_Mentor_Calls::format_range( $news_now + 7200, $news_now + 10800, WPCPM_Mentor_Availability::viewer_timezone( 100 ) ) : '';
	ck( $type . ' news uses the listed date or no reason', $recent[0]['why'] ?? null, $why );
	ck( $type . ' published forty days ago is absent', array( count( $news ), in_array( 'New ' . $type . ': Example ' . $type . ' 40', array_column( $news, 'title' ), true ) ), array( 4, false ) );
	ck( $type . ' published exactly thirty days ago is news', in_array( 'New ' . $type . ': Example ' . $type . ' 30', array_column( $news, 'title' ), true ), true );
}
$news_rows = WPCPM_Mentors_Dashboard::waiting_items( $news_owner, $news_owner, false, $news_now );
ck( 'news follows all tagged and neutral rows', array( count( $news ), array_column( array_slice( $news_rows, -4 ), 'kind' ) ), array( 4, array( 'news', 'news', 'news', 'news' ) ) );
ck( 'events are selected for the reader', $GLOBALS['events_reader'] ?? null, 100 );
ck( 'offers are selected for the card audience and reader', $GLOBALS['offers_reader'] ?? null, array( 'mentors', 100 ) );
$M::forget();
ck( 'news rows leave every waiting badge unchanged', array( count( $news ), WPCPM_Mentors_Dashboard::waiting_by_view( $news_owner, $news_owner, false ) ), array( 4, $news_counts ) );
$GLOBALS['uid'] = 60;
$GLOBALS['manage'] = true;
ck( 'an Administrator viewing another card sees no news', array( count( $news ), $news_read( $news_admin, true ) ), array( 4, array() ) );
$GLOBALS['uid'] = 100;
$GLOBALS['manage'] = false;
$GLOBALS['news_live'] = false;
ck( 'hidden events and disabled tools produce no news', array( count( $news ), $news_read( $news_owner ) ), array( 4, array() ) );
$GLOBALS['news_live'] = true;
foreach ( array( 'too old' => $news_now - 30 * DAY_IN_SECONDS - 1, 'future' => $news_now + 1, 'unreadable' => false, 'empty' => null ) as $label => $stamp ) {
	$date = false === $stamp ? 'unreadable' : ( null === $stamp ? '' : gmdate( 'Y-m-d H:i:s', $stamp ) );
	foreach ( $GLOBALS['news_events'] as $post ) { $post->post_date_gmt = $date; }
	foreach ( $GLOBALS['news_posts'] as $post ) { $post->post_date_gmt = $date; }
	ck( $label . ' publication dates produce no news', array( count( $news ), $news_read( $news_owner ) ), array( 4, array() ) );
}
// An event reaches the reader's list when it is approved, so it is new from its approval time; its post date counts
// only when it carries none.
$news_drafted = new WP_Post( 791, $news_now + 7200 );
$news_drafted->ID = 791;
$news_drafted->post_title = 'Example event drafted';
$news_drafted->post_date_gmt = gmdate( 'Y-m-d H:i:s', $news_now - 40 * DAY_IN_SECONDS );
$news_drafted->facts = array( 'start' => $news_now + 7200, 'end' => $news_now + 10800, 'decision' => array( 'at' => $news_now - 5 * DAY_IN_SECONDS ) );
$news_old = new WP_Post( 792, $news_now + 7200 );
$news_old->ID = 792;
$news_old->post_title = 'Example event approved long ago';
$news_old->post_date_gmt = gmdate( 'Y-m-d H:i:s', $news_now - 5 * DAY_IN_SECONDS );
$news_old->facts = array( 'start' => $news_now + 7200, 'end' => $news_now + 10800, 'decision' => array( 'at' => $news_now - 40 * DAY_IN_SECONDS ) );
$news_kept_events = $GLOBALS['news_events'];
$GLOBALS['news_events'] = array( $news_drafted, $news_old );
$news_titles = array_column( $news_read( $news_owner ), 'title' );
ck( 'an event drafted forty days ago and approved five days ago is news; one approved forty days ago is not', array(
	in_array( 'New event: Example event drafted', $news_titles, true ),
	in_array( 'New event: Example event approved long ago', $news_titles, true ),
), array( true, false ) );
$GLOBALS['news_events'] = $news_kept_events;
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$news[0]['title'] = 'New event: Examplementorwithaveryveryverylongnamexy';
	$news[2]['title'] = 'New offer: Examplestudentwithaveryveryverylongnamex';
	$news_html = WPCPM_Report_Card_Frame::groups( 'mentor', $news );
	wpcpm_layout_keep( 'Mentor news rows, long', '<div class="wpcpm-dashboard wpcpm-mentor wpcpm-mentor--overview">' . $news_html . '</div>', 'mentor' );
}
$GLOBALS['news_events'] = array();
$GLOBALS['news_offers'] = array();

echo "\n=== triage_data() i18n keys are all read by assets/js/triage.js (M3) ===\n";
the_page();
$triage_js = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/triage.js' );
$i18n_keys = array_keys( (array) ( $M::triage_data( 100 )['i18n'] ?? array() ) );
$unread    = array_values(
	array_filter(
		$i18n_keys,
		static function ( $key ) use ( $triage_js ) {
			return 1 !== preg_match( '/\bTEXT\.' . preg_quote( (string) $key, '/' ) . '\b/', $triage_js );
		}
	)
);
ck( 'every i18n key triage_data() returns is read on TEXT in assets/js/triage.js', array( count( $i18n_keys ) > 0, $unread ), array( true, array() ) );

echo "\n" . ( $fail ? "$fail of $checks checks failed\n" : "all passed ($checks checks)\n" );
exit( $fail ? 1 : 0 );
