<?php
/**
 * The call calendar's separate views and the addresses that keep them open.
 *
 * Run from the plugin root: php bin/test-calendar-pieces.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- CLI stand-ins declare WordPress names and inspect requests directly, as the other standalone suites do.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', '1.0.0' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// WordPress stand-ins follow the calendar drawings in test-handlers.php.
class WP_User {
	public $ID, $display_name, $user_email;
	public function __construct( $id, $name, $email = '' ) {
		$this->ID = $id;
		$this->display_name = $name;
		$this->user_email = $email;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID;
	public function __construct( $id ) { $this->ID = $id; }
}
class WP_Locale {
	public function get_weekday( $i ) {
		return array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' )[ $i ];
	}
	public function get_weekday_initial( $name ) { return substr( $name, 0, 1 ); }
}
$GLOBALS['wp_locale'] = new WP_Locale();
$GLOBALS['wp']        = (object) array( 'request' => 'mentor-report-card' );
$GLOBALS['uid']       = 7;
$GLOBALS['manage']    = array( 1 );
$GLOBALS['umeta']     = array();
$GLOBALS['styles']    = array();
$GLOBALS['scripts']   = array();

function __( $s, $domain = null ) { return $s; }
function _n( $a, $b, $n, $domain = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $domain = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $domain = null ) { return esc_attr( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $protocols = array() ) { return (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? ' selected' : ''; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function wp_kses_post( $s ) { return $s; }
function apply_filters( $tag, $value ) { return $value; }
function home_url( $path = '/' ) { return 'https://example.test/' . ltrim( $path, '/' ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function user_trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function number_format_i18n( $n ) { return (string) $n; }
function get_current_user_id() { return $GLOBALS['uid']; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ $id ][ $key ] ?? ''; }
function get_user_by( $field, $id ) { return $GLOBALS['users'][ $id ] ?? false; }
function wp_timezone_string() { return 'UTC'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_date( $format, $time = null, $zone = null ) {
	$date = new DateTimeImmutable( '@' . ( null === $time ? time() : $time ) );
	return $date->setTimezone( $zone ? $zone : wp_timezone() )->format( $format );
}
function date_i18n( $format, $time = null ) { return gmdate( $format, null === $time ? time() : $time ); }
function get_option( $key, $default = false ) {
	$options = array( 'date_format' => 'F j, Y', 'time_format' => 'H:i', 'start_of_week' => 1 );
	return $options[ $key ] ?? $default;
}
function wp_nonce_field( $action = '', $name = '', $referer = true, $echo = true ) {
	echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $action ) . '" />';
}
function wp_create_nonce( $action = -1 ) { return 'nonce_' . (string) $action; }
function wp_referer_field( $echo = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/mentor-report-card/" />';
	if ( $echo ) { echo $field; }
	return $field;
}
function is_admin() { return false; }
function sanitize_html_class( $class ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class ); }
function _doing_it_wrong( $fn, $message, $version ) {}
function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
function wp_script_is( $handle, $list = 'enqueued' ) { return false; }
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {}
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {}
function wp_enqueue_style( $handle ) { $GLOBALS['styles'][] = $handle; }
function wp_enqueue_script( $handle ) { $GLOBALS['scripts'][] = $handle; }
function add_query_arg( ...$args ) {
	if ( is_array( $args[0] ) ) {
		$query = $args[0];
		$url = $args[1];
	} else {
		$query = array( $args[0] => $args[1] );
		$url = $args[2];
	}
	$parts = explode( '?', $url, 2 );
	parse_str( $parts[1] ?? '', $old );
	return $parts[0] . '?' . http_build_query( array_merge( $old, $query ) );
}
function remove_query_arg( $keys, $url ) {
	$parts = explode( '?', $url, 2 );
	parse_str( $parts[1] ?? '', $query );
	foreach ( (array) $keys as $key ) { unset( $query[ $key ] ); }
	return $parts[0] . ( $query ? '?' . http_build_query( $query ) : '' );
}
require_once __DIR__ . '/stubs/caps.php';

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage_program';
	public static function resolve_user( $user ) { return $user instanceof WP_User ? $user : get_user_by( 'id', get_current_user_id() ); }
}
class WPCPM_Mentors_Dashboard {
	public static function mentor_gate( $gate, $user ) { return 7 === (int) $user->ID; }
	public static function get_mentees( $id ) { return array(); }
}
class WPCPM_Flash {
	public static $status = array();
	public static function take( $key ) {
		$value = isset( self::$status[ $key ] ) ? self::$status[ $key ] : '';
		unset( self::$status[ $key ] );
		return $value;
	}
	public static $kept = array();
	public static function kept( $key ) { $entry = self::$kept[ $key ] ?? array( 'values' => array(), 'problems' => array() ); unset( self::$kept[ $key ] ); return $entry; }
}
class WPCPM_Sponsor_Event_List {
	const BACK_STUDENT = 'student';
	const BACK_MENTOR  = 'mentor';
	public static function render( $user, $back ) { echo '<section class="wpcpm-sevents" id="wpcpm-sevents">Example event</section>'; }
}

class WPCPM_Mentor_Notes {
	const MAX_LENGTH = 2000;
	public static function readers_line(): string { return 'Example line on who reads notes.'; }
}

/** The mentor on the student's record, named or not, whatever account stands behind the name. */
class WPCPM_Students_Sync {
	public static function get_mentor( $id ) { return $GLOBALS['mentor_row'] ?? array( 'name' => 'Example Mentor' ); }
}

// Only the call data is canned; the calendar, editor and session planner draw their real markup.
class WPCPM_Mentor_Calls {
	const ACTION_CANCEL = 'wpcpm_cancel_call';
	const ACTION_BOOK   = 'wpcpm_book_call';
	const META_START    = '_start';
	const META_MENTOR   = '_mentor';
	const ACTION_ZONE   = 'wpcpm_set_timezone';
	const MAX_TOPIC     = 1000;
	public static $calls = array();
	public static $mentor;
	public static $reason = '';
	public static $taken = true;
	public static $facts = array();
	public static function for_mentor( $id, $upcoming = true ) { return self::$calls; }
	public static $student_calls = array();
	public static function for_student( $id, $upcoming = true ) { return self::$student_calls; }
	public static function capacity( $id ) { return isset( self::$facts[ $id ]['capacity'] ) ? self::$facts[ $id ]['capacity'] : 1; }
	public static function attendees( $id ) { return isset( self::$facts[ $id ]['attendees'] ) ? self::$facts[ $id ]['attendees'] : array(); }
	public static function mentor_for_student( $id ) { return self::$mentor; }
	/** Why nothing at all can be joined, which for a student with a mentor is that they have finished. */
	public static $finished = '';
	public static function why_not_bookable( $id, $mentor, $private = true ) { return $private && '' !== self::$reason ? self::$reason : self::$finished; }
	public static function taken_spans( $id, $from, $to ) { return array(); }
	public static function overlaps( $start, $end, $spans ) { return self::$taken; }
	public static $status = '';
	public static $message = array();
	public static function status() { return self::$status; }
	public static function args() { return array(); }
	public static function message( $status, $args ) { return '' !== $status ? self::$message : array(); }
	public static function kept_topic( $id ) { return ''; }
	public static function details( $call ) {
		$start = strtotime( '2026-12-14 09:00:00 UTC' ) + ( $call->ID - 1 ) * DAY_IN_SECONDS;
		$facts = array(
			'start' => $start, 'end' => $start + 30 * MINUTE_IN_SECONDS, 'mentor_id' => 7,
			'is_group' => false, 'name' => 'Examplestudentwithaveryveryverylongnamex',
			'zone' => 'UTC', 'topic' => 'Example topic', 'attendees' => array(), 'capacity' => 1,
		);
		return array_merge( $facts, isset( self::$facts[ $call->ID ] ) ? self::$facts[ $call->ID ] : array() );
	}
	public static function format_range( $start, $end, $zone ) { return wp_date( 'F j, Y H:i', $start, $zone ) . '-' . wp_date( 'H:i', $end, $zone ); }
	public static $can_cancel = true;
	public static function relative( $start ) { return 'In 2 days'; }
	public static function user_can_cancel( $call ) { return self::$can_cancel; }
	public static function cancel_line( $call, $facts ) { return 'Who gets an email for ' . $call->ID . '.'; }
}

function human_time_diff( $from, $to = 0 ) { return '2 days'; }
/** What a session's list asks the post itself for: when it starts and whose it is. */
function get_post_meta( $id, $key = '', $single = false ) {
	$facts = WPCPM_Mentor_Calls::details( new WP_Post( $id ) );
	return array( '_start' => $facts['start'], '_mentor' => $facts['mentor_id'] )[ $key ] ?? '';
}
/** The card about how many students a mentor can take has its own suite (test-mentor-places.php); here, where it stands. */
class WPCPM_Mentor_Places {
	public static $card = '';
	public static function render( WP_User $mentor ): string { return '' === self::$card ? '' : self::$card . $mentor->ID; }
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-icons.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-form-errors.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-ui.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-dashboard-card.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-request.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-dates.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-availability.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-days-away.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-group-sessions.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-report-card-frame.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-call-calendar.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-student-registration-form.php';

$fail = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		if ( is_string( $actual ) && strlen( $actual ) > 500 ) { $actual = 'md5: ' . md5( $actual ); }
		if ( is_string( $expected ) && strlen( $expected ) > 500 ) { $expected = 'md5: ' . md5( $expected ); }
		echo '     expected: ' . var_export( $expected, true ) . ' got: ' . var_export( $actual, true ) . "\n";
	}
}
function drawing( $method, ...$args ) {
	if ( ! method_exists( 'WPCPM_Call_Calendar', $method ) ) { return ''; }
	ob_start();
	call_user_func_array( array( 'WPCPM_Call_Calendar', $method ), $args );
	return (string) ob_get_clean();
}
function form_contracts( $html ) {
	preg_match_all( '/<form\b[^>]*>.*?<\/form>/s', $html, $forms );
	$out = array();
	foreach ( $forms[0] as $form ) {
		$hidden = array();
		if ( preg_match_all( '/<input\b[^>]*>/i', $form, $inputs ) ) {
			foreach ( $inputs[0] as $input ) {
				if ( preg_match( '/\bname="([^"]+)"/', $input, $nm ) && preg_match( '/\bvalue="([^"]*)"/', $input, $vm ) ) {
					$hidden[ $nm[1] ] = $vm[1];
				}
			}
		}
		$row = array(
			'action'   => $hidden['action'] ?? '',
			'_wpnonce' => $hidden['_wpnonce'] ?? '',
		);
		foreach ( array( 'call', 'session', 'mentor' ) as $id_key ) {
			if ( isset( $hidden[ $id_key ] ) ) {
				$row[ $id_key ] = $hidden[ $id_key ];
			}
		}
		$out[] = $row;
	}
	return $out;
}
function form_field_names( $html ) {
	if ( ! preg_match( '/<form\b[^>]*>.*?<\/form>/s', $html, $form ) ) {
		return array();
	}
	preg_match_all( '/<(?:input|select|textarea)\b[^>]*\bname="([^"]+)"/', $form[0], $m );
	return array_values( array_diff( $m[1], array( '_wp_http_referer' ) ) );
}

$mentor  = new WP_User( 7, 'Examplementorwithaveryveryverylongnamexy', 'averyveryveryverylongmailboxname1234@example.org' );
$student = new WP_User( 12, 'Examplestudentwithaveryveryverylongnamex', 'student.example@example.test' );
$GLOBALS['users'] = array( 7 => $mentor, 12 => $student, 1 => new WP_User( 1, 'Example Administrator' ) );
$schedule = array( 'timezone' => 'UTC', 'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ) );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
WPCPM_Mentor_Calls::$mentor = $mentor;
WPCPM_Mentor_Calls::$calls  = array( new WP_Post( 1 ), new WP_Post( 2 ) );
$_GET = array();

// The whole mentor calendar the old page drew is gone: the Calls and Availability views draw its pieces.
ck( 'the whole mentor calendar is gone', method_exists( 'WPCPM_Call_Calendar', 'render_mentor' ), false );

WPCPM_Mentor_Calls::$calls = array( new WP_Post( 1 ), new WP_Post( 2 ) );
$calls = drawing( 'render_mentor_calls', $mentor );
/**
 * The markup without the zones nobody chose. The list is PHP's own and changes with its releases (Coyhaique came in
 * 2025), so a pin on every byte would fail on another PHP with nothing changed in the plugin.
 */
function without_zone_list( $html ) {
	return (string) preg_replace( '#<option value="[A-Za-z_]+/[^"]*">[^<]*</option>\s*#', '', (string) $html );
}
/** And without the days away card, which names today; its own checks are at the end. */
function without_days_away( $html ) {
	return (string) preg_replace( '#<section class="wpcpm-days-away".*?</section>#s', '', without_zone_list( $html ) );
}

ck( 'the calls piece on the old branch stays byte for byte', md5( $calls ), '7ae4491f76a2408d22132ae76c201fea' );
ck( 'the calls piece has its section and frame class', strpos( $calls, '<section class="wpcpm-calls wpcpm-calls--mentor wpcpm-calls--frame" id="wpcpm-calls">' ), 0 );
ck( 'the calls piece is one list headed This week and later, with its count', array( false !== strpos( $calls, 'This week and later' ), false !== strpos( $calls, '<span class="wpcpm-calls__count">2</span>' ), strpos( $calls, 'Upcoming calls' ), strpos( $calls, '>Group sessions<' ) ), array( true, true, false, false ) );
ck( 'each call is a row with a date tile', array( substr_count( $calls, '<li class="wpcpm-agenda__row">' ), substr_count( $calls, 'class="wpcpm-date-tile"' ), false !== strpos( $calls, '<span class="wpcpm-date-tile__day">Mon</span><span class="wpcpm-date-tile__num">14</span>' ) ), array( 2, 2, true ) );
ck( 'a call reads Call with the student, its times beside the date tile and its length', array( false !== strpos( $calls, 'Call with Examplestudentwithaveryveryverylongnamex' ), (bool) preg_match( '#<p class="wpcpm-agenda__when"><time datetime="[^"]+">09:00 to 09:30</time>#', $calls ), false !== strpos( $calls, 'December 14, 2026' ), false !== strpos( $calls, '30 minutes' ) ), array( true, true, false, true ) );
$agenda_time = new ReflectionMethod( 'WPCPM_Call_Calendar', 'agenda_time' );
if ( PHP_VERSION_ID < 80100 ) {
	$agenda_time->setAccessible( true );
}
ck( 'a call that crosses midnight keeps both dates, as the calendar prints it', $agenda_time->invoke( null, 1797634800, 1797638400, new DateTimeZone( 'UTC' ) ), WPCPM_Mentor_Calls::format_range( 1797634800, 1797638400, new DateTimeZone( 'UTC' ) ) );
ck( 'each call keeps its cancel form and its confirm question', array( substr_count( $calls, 'name="action" value="' . WPCPM_Mentor_Calls::ACTION_CANCEL . '"' ), substr_count( $calls, 'Cancel this call? The slot goes back on the calendar.' ) ), array( 2, 2 ) );
ck( 'a call keeps its topic and the student\'s own clock', array( substr_count( $calls, 'Example topic' ), strpos( $calls, 'For them:' ) ), array( 2, false ) );
ck( 'the planner sits behind the one Plan a group session disclosure after the list', array( substr_count( $calls, '<summary class="wpcpm-sessions__new-toggle">Plan a group session</summary>' ), strpos( $calls, 'wpcpm-sessions__new' ) > strpos( $calls, 'wpcpm-agenda__row' ), false !== strpos( $calls, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_CREATE . '"' ) ), array( 1, true, true ) );
ck( 'the calls piece leaves out the editor and sponsor events', array( strpos( $calls, 'id="wpcpm-availability"' ), strpos( $calls, 'wpcpm-sevents' ) ), array( false, false ) );

// Calls and sessions stand in one list, in date order, whichever order the store gives them.
WPCPM_Mentor_Calls::$facts = array(
	2 => array( 'is_group' => true, 'capacity' => 6, 'attendees' => array( 12, 13 ), 'topic' => 'Example first strings' ),
	3 => array( 'is_group' => true, 'capacity' => 4, 'attendees' => array(), 'topic' => '' ),
);
WPCPM_Mentor_Calls::$calls = array( new WP_Post( 3 ), new WP_Post( 1 ), new WP_Post( 2 ) );
$mixed = drawing( 'render_mentor_calls', $mentor );
ck( 'the mixed calls and sessions piece on the old branch stays byte for byte', md5( $mixed ), '714b59c16b9696d4096819ce1991f27b' );
preg_match_all( '/<p class="wpcpm-agenda__title">([^<]*)</', $mixed, $titles );
ck( 'one list holds calls and group sessions in date order', $titles[1], array( 'Call with Examplestudentwithaveryveryverylongnamex', 'Example first strings', 'Group session' ) );
ck( 'a group session says its places and carries no student name', array( false !== strpos( $mixed, '2 of 6 places taken' ), false !== strpos( $mixed, '0 of 4 places taken' ), substr_count( $mixed, 'Call with ' ) ), array( true, true, 1 ) );
ck( 'a group session keeps the session\'s own controls, one cancel each', array( substr_count( $mixed, 'Cancel the session' ), substr_count( $mixed, 'name="action" value="' . WPCPM_Mentor_Calls::ACTION_CANCEL . '"' ) ), array( 2, 3 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor calls: calls and group sessions in one list', $mixed, 'mentor' ); }
ck( 'a group session row keeps who joined and, once somebody has, its note form', array( substr_count( $mixed, '<p class="wpcpm-sessions__attendees">' ), substr_count( $mixed, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_NOTE . '"' ), substr_count( $mixed, 'Nobody has joined yet.' ) ), array( 1, 1, 1 ) );

// Two that start together keep the order the store gives them.
$nine = strtotime( '2026-12-14 09:00:00 UTC' );
WPCPM_Mentor_Calls::$facts = array(
	4 => array( 'is_group' => true, 'capacity' => 4, 'start' => $nine, 'end' => $nine + 1800, 'topic' => 'Example session A' ),
	5 => array( 'is_group' => true, 'capacity' => 4, 'start' => $nine, 'end' => $nine + 1800, 'topic' => 'Example session B' ),
);
foreach ( array( array( 4, 5 ), array( 5, 4 ) ) as $order ) {
	WPCPM_Mentor_Calls::$calls = array( new WP_Post( $order[0] ), new WP_Post( $order[1] ) );
	preg_match_all( '/<p class="wpcpm-agenda__title">([^<]*)</', drawing( 'render_mentor_calls', $mentor ), $tied );
	ck( 'two that start together keep the store\'s order, ' . implode( ' then ', $order ), $tied[1], 4 === $order[0] ? array( 'Example session A', 'Example session B' ) : array( 'Example session B', 'Example session A' ) );
}
WPCPM_Mentor_Calls::$facts = array();
WPCPM_Mentor_Calls::$calls = array( new WP_Post( 1 ), new WP_Post( 2 ) );
$_GET = array();
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	WPCPM_Mentor_Calls::$calls = array( new WP_Post( 1 ), new WP_Post( 2 ), new WP_Post( 3 ), new WP_Post( 4 ) );
	wpcpm_layout_keep( 'Mentor calls: long names and planner', drawing( 'render_mentor_calls', $mentor ), 'mentor' );
}

WPCPM_Mentor_Calls::$calls = array();
$published = drawing( 'render_mentor_calls', $mentor );
ck( 'the empty published diary on the old branch stays byte for byte', md5( $published ), '85fa808ad532aacf148428489dfcc15a' );
ck( 'the empty diary with published hours names Availability', false !== strpos( $published, 'Nothing booked yet. Students pick from the hours you set under Availability.' ), true );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array();
$unpublished = drawing( 'render_mentor_calls', $mentor );
ck( 'the empty unpublished diary on the old branch stays byte for byte', md5( $unpublished ), 'c2daef3267c2429ac6443e06da8d65c5' );
ck( 'the empty diary without hours offers setting availability', false !== strpos( $unpublished, 'Nothing booked yet. Set your availability and your students can start picking times.' ), true );
ck( 'and neither sentence that named the editor beside the diary is left', substr_count( (string) file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-call-calendar.php' ), 'beside this' ), 0 );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
$GLOBALS['styles'] = array();
$GLOBALS['scripts'] = array();
$availability = drawing( 'render_mentor_availability', $mentor );
ck( 'the availability view on the old branch stays byte for byte', md5( without_days_away( $availability ) ), '0cdd368c31a5889d25e8db91ca61d36d' );
ck( 'off the parts the copy row keeps its legacy labels, name-less selects and secondary button', array(
	false !== strpos( $availability, '<div class="wpcpm-availability__copy" data-wpcpm-copy data-wpcpm-windows="2"' ),
	false !== strpos( $availability, '<label class="wpcpm-availability__copy-label" for="wpcpm-av-copy-from">Copy hours from</label><select id="wpcpm-av-copy-from" data-wpcpm-copy-from>' ),
	false !== strpos( $availability, '<label class="wpcpm-availability__copy-label" for="wpcpm-av-copy-to">to</label><select id="wpcpm-av-copy-to" data-wpcpm-copy-to>' ),
	false !== strpos( $availability, '<button type="button" class="wpcpm-button wpcpm-button--secondary" data-wpcpm-copy-go>Copy</button>' ),
), array( true, true, true, true ) );
$enqueued     = array( $GLOBALS['styles'], $GLOBALS['scripts'] );
ck( 'availability is the hours card and the editor, and nothing of the calls', array( false !== strpos( $availability, 'id="wpcpm-availability"' ), strpos( $availability, 'id="wpcpm-calls"' ), strpos( $availability, 'wpcpm-sessions' ), strpos( $availability, 'wpcpm-sevents' ) ), array( true, false, false, false ) );
ck( 'the hours card comes first and says the saved hours in one sentence', array( 0 === strpos( $availability, '<div class="wpcpm-hourscard">' ), strpos( $availability, 'class="wpcpm-hourscard"' ) < strpos( $availability, 'id="wpcpm-availability"' ), false !== strpos( $availability, '<h3 class="wpcpm-hourscard__title">Your hours for calls</h3>' ), false !== strpos( $availability, '<p class="wpcpm-hourscard__line">Students book from these; a group session blocks its time.</p>' ), false !== strpos( $availability, '<p class="wpcpm-hourscard__sentence">30-minute calls on Monday from 09:00 to 12:00, UTC.</p>' ) ), array( true, true, true, true, true ) );
$card_of = static function ( $html ) {
	$from = strpos( $html, 'class="wpcpm-hourscard"' );
	$to   = strpos( $html, 'id="wpcpm-availability"' );
	return substr( $html, $from, $to - $from );
};
ck( 'the hours card is drawn once, whole', substr_count( $availability, 'class="wpcpm-hourscard"' ), 1 );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array();
$none_own = drawing( 'render_mentor_availability', $mentor );
ck( 'unpublished availability on the old branch stays byte for byte', md5( without_days_away( $none_own ) ), '54668f76a0eb02f09cc63732d7e5210b' );
ck( 'with no hours published the card says so, to the mentor', array( false !== strpos( $none_own, '<p class="wpcpm-hourscard__sentence">Your hours are not published yet, so students cannot book a call.</p>' ), false !== strpos( $none_own, 'Your hours for calls' ) ), array( true, true ) );
$GLOBALS['uid'] = 1;
$none_admin = drawing( 'render_mentor_availability', $mentor );
ck( 'with no hours published the card says so in the third person to an Administrator', array( false !== strpos( $none_admin, '<p class="wpcpm-hourscard__sentence">The mentor&#039;s hours are not published yet, so students cannot book a call.</p>' ), false !== strpos( $none_admin, '<h3 class="wpcpm-hourscard__title">Their hours for calls</h3>' ), preg_match( '/\\b(you|your)\\b/i', $card_of( $none_admin ) ) ), array( true, true, 0 ) );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
$admin_set = drawing( 'render_mentor_availability', $mentor );
ck( 'Administrator availability on the old branch stays byte for byte', md5( without_days_away( $admin_set ) ), '91f022260c51da6baf83d328d35a3ed4' );
ck( 'an Administrator reads the saved hours in the third person', array( false !== strpos( $admin_set, '<h3 class="wpcpm-hourscard__title">Their hours for calls</h3>' ), false !== strpos( $admin_set, '30-minute calls on Monday from 09:00 to 12:00, UTC.' ), preg_match( '/\\b(you|your)\\b/i', $card_of( $admin_set ) ) ), array( true, true, 0 ) );
$GLOBALS['uid'] = 7;

// The sentence is built from the saved hours: the length, the days, the times, the zone.
$say = static function ( array $weekly, array $more = array() ) use ( $schedule ) {
	$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array_merge( $schedule, array( 'weekly' => $weekly ), $more );
	return WPCPM_Mentor_Availability::sentence( 7 );
};
$nine = array( array( 'start' => '09:00', 'end' => '12:00' ) );
$two  = array( array( 'start' => '14:00', 'end' => '16:00' ) );
ck( 'the sentence names one day', $say( array( 1 => $nine ) ), '30-minute calls on Monday from 09:00 to 12:00, UTC.' );
ck( 'two days with the same times share one phrase', $say( array( 1 => $nine, 3 => $nine ) ), '30-minute calls on Monday and Wednesday from 09:00 to 12:00, UTC.' );
ck( 'three days are listed with a comma and an and', $say( array( 1 => $nine, 2 => $nine, 5 => $nine ) ), '30-minute calls on Monday, Tuesday and Friday from 09:00 to 12:00, UTC.' );
ck( 'every day of the week is every day', $say( array_fill( 1, 7, $nine ) ), '30-minute calls every day from 09:00 to 12:00, UTC.' );
ck( 'two windows on a day are one phrase', $say( array( 1 => array_merge( $nine, $two ) ) ), '30-minute calls on Monday from 09:00 to 12:00 and 14:00 to 16:00, UTC.' );
ck( 'days with different times are phrases of their own', $say( array( 1 => $nine, 5 => $two ) ), '30-minute calls on Monday from 09:00 to 12:00; on Friday from 14:00 to 16:00, UTC.' );
ck( 'the length and the zone are the saved ones', $say( array( 1 => $nine ), array( 'duration' => 45, 'timezone' => 'Asia/Kolkata' ) ), '45-minute calls on Monday from 09:00 to 12:00, Asia / Kolkata.' );
ck( 'no hours is an empty sentence', $say( array() ), '' );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;

ck( 'availability loads its style and copy hours script', $enqueued, array( array( WPCPM_Call_Calendar::STYLE ), array( WPCPM_Call_Calendar::SCRIPT ) ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor availability: editor', $availability, 'mentor' ); }

// Every exit of the student's calendar goes through the events choice.
$GLOBALS['uid'] = 12;
foreach ( array( 'no mentor', 'booking refused', 'no slots', 'open slots' ) as $path ) {
	WPCPM_Mentor_Calls::$mentor = 'no mentor' === $path ? null : $mentor;
	WPCPM_Mentor_Calls::$reason = 'booking refused' === $path ? 'Example booking reason.' : '';
	WPCPM_Mentor_Calls::$taken  = 'open slots' !== $path;
	$default = drawing( 'render_student', $student, false );
	$yes = drawing( 'render_student', $student, false, '', true );
	$no = drawing( 'render_student', $student, false, '', false );
	ck( $path . ': events still print by default', false !== strpos( $default, 'wpcpm-sevents' ), true );
	ck( $path . ': explicit events keep the default bytes', $yes, $default );
	ck( $path . ': only the events list disappears when disabled', $no, str_replace( '<section class="wpcpm-sevents" id="wpcpm-sevents">Example event</section>', '', $default ) );
}

// An Administrator reading the student's page sees no events list, even with events asked for: the list is the student's own.
$GLOBALS['uid'] = 1;
WPCPM_Mentor_Calls::$mentor = $mentor;
WPCPM_Mentor_Calls::$reason = '';
WPCPM_Mentor_Calls::$taken  = false;
ck( 'an Administrator on the student\'s page gets no events list with events on', strpos( drawing( 'render_student', $student, true, '', true ), 'wpcpm-sevents' ), false );
$GLOBALS['uid'] = 12;

// The months side by side (owner, 29 Dec 2026: "one month is two wide to display full width. Try displaying two or three
// months next to each other to pick from"): the months from the one shown, two at the least and three at the most, a third
// only while the open times reach it. Fixed months, independent of today's slots.
function cal( $name, ...$args ) {
	if ( ! method_exists( 'WPCPM_Call_Calendar', $name ) ) { return null; }
	$method = new ReflectionMethod( 'WPCPM_Call_Calendar', $name );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	ob_start();
	$back = $method->invoke( null, ...$args );
	$out  = (string) ob_get_clean();
	return '' !== $out ? $out : $back;
}
$utc   = new DateTimeZone( 'UTC' );
$days  = static function ( ...$dates ) { return array_fill_keys( $dates, array( array(), array() ) ); };
$two   = $days( '2026-12-14', '2027-01-11' );
$one   = $days( '2026-12-14' );
$three = $days( '2026-11-30', '2026-12-14', '2027-01-11' );
$five  = $days( '2026-08-03', '2026-09-07', '2026-10-05', '2026-11-02', '2026-12-07' );
$gap   = $days( '2026-09-28', '2026-11-02' );
$shown = static function ( $by_day, $asked = '' ) { $_GET = '' === $asked ? array() : array( 'wpcpm_month' => $asked ); $m = cal( 'shown_months', $by_day, new DateTimeZone( 'UTC' ) ); $_GET = array(); return $m; };
ck( 'open times in two months: those two; in one: that one and the next; in three: all three', array( $shown( $two ), $shown( $one ), $shown( $three ) ), array( array( '2026-12', '2027-01' ), array( '2026-12', '2027-01' ), array( '2026-11', '2026-12', '2027-01' ) ) );
ck( 'in five: the first three; asked for a later one, three from there, and never past the last with open times', array( $shown( $five ), $shown( $five, '2026-09' ), $shown( $five, '2026-11' ), $shown( $five, '2026-12' ) ), array( array( '2026-08', '2026-09', '2026-10' ), array( '2026-09', '2026-10', '2026-11' ), array( '2026-10', '2026-11', '2026-12' ), array( '2026-10', '2026-11', '2026-12' ) ) );
ck( 'a month with nothing open between two is shown, so the months follow each other', $shown( $gap ), array( '2026-09', '2026-10', '2026-11' ) );
ck( 'a month outside the open times, or no month at all, falls back to the first', array( $shown( $two, '2031-05' ), $shown( $two, 'soon' ), $shown( $two, '2026-13' ) ), array_fill( 0, 3, array( '2026-12', '2027-01' ) ) );
$picked = static function ( $by_day, $months, $asked = '' ) { $_GET = '' === $asked ? array() : array( 'wpcpm_day' => $asked ); $d = cal( 'resolve_day', $by_day, $months ); $_GET = array(); return $d; };
ck( 'the day picked: the one asked while it is open and in view, else the first open day in view', array( $picked( $two, array( '2026-12', '2027-01' ) ), $picked( $two, array( '2026-12', '2027-01' ), '2027-01-11' ), $picked( $five, array( '2026-10', '2026-11', '2026-12' ), '2026-08-03' ), $picked( $two, array( '2026-12', '2027-01' ), '2026-12-15' ) ), array( '2026-12-14', '2027-01-11', '2026-10-05', '2026-12-14' ) );

/** The months drawn: caption's month => the open days' addresses, and what each link says. */
function months_drawn( $html ) {
	$out = array();
	foreach ( preg_split( '#(?=<div class="wpcpm-calendar__block")#', (string) $html ) as $block ) {
		if ( preg_match( '#<h4 class="wpcpm-calendar__month"[^>]*>([^<]*)</h4>#', $block, $m ) ) {
			preg_match_all( '#<a class="wpcpm-calendar__day" href="([^"]*)" aria-label="([^"]*)"( aria-current="true")?>#', $block, $a, PREG_SET_ORDER );
			$out[ $m[1] ] = array_map( static function ( $l ) { return array( html_entity_decode( $l[1] ), $l[2], isset( $l[3] ) ); }, $a );
		}
	}
	return $out;
}
foreach ( array( array( 'calls', 'wpcpm_mentor', 7 ), array( 'mentor', 'wpcpm_student_view', 12 ) ) as $view ) {
	$_GET = array( 'wpcpm_view' => $view[0], $view[1] => $view[2], 'wpcpm_month' => '2026-12', 'wpcpm_day' => '2026-12-14' );
	$html = (string) cal( 'render_months', $two, array( '2026-12', '2027-01' ), '2027-01-11', $utc );
	$drawn = months_drawn( $html );
	ck( $view[0] . ': the two months side by side in one part, each under its own name', array( substr_count( $html, '<div class="wpcpm-calendar"' ), array_keys( $drawn ), substr_count( $html, '<table class="wpcpm-calendar__grid"' ) ), array( 1, array( 'December 2026', 'January 2027' ), 2 ) );
	$links = array_merge( ...array_values( $drawn ) );
	$asks  = array();
	foreach ( $links as $link ) {
		parse_str( (string) parse_url( $link[0], PHP_URL_QUERY ), $query );
		$asks[] = array( $query['wpcpm_view'] ?? '', $query[ $view[1] ] ?? '', $query['wpcpm_month'] ?? '', $query['wpcpm_day'] ?? '', (string) parse_url( $link[0], PHP_URL_FRAGMENT ) );
	}
	ck( $view[0] . ': a day keeps the view, the person and the months in view, whichever month it is in, and lands on the times', $asks, array( array( $view[0], (string) $view[2], '2026-12', '2026-12-14', 'wpcpm-slots' ), array( $view[0], (string) $view[2], '2026-12', '2027-01-11', 'wpcpm-slots' ) ) );
	ck( $view[0] . ': the picked day alone is marked as the current one', array_column( $links, 2 ), array( false, true ) );
	ck( $view[0] . ': all the open months in view: no Earlier and no Later', substr_count( $html, 'wpcpm-calendar__nav' ), 0 );
}
$_GET = array( 'wpcpm_view' => 'mentor' );
$cal_css = (string) preg_replace( array( '#/\*.*?\*/#s', '/\s+/' ), array( '', ' ' ), (string) file_get_contents( __DIR__ . '/../assets/css/calendar.css' ) );
ck( 'the sheet: the months side by side, as many as fit from 270px, one under another on a phone; a day at least 44px high; the picked day filled in Blueberry over the theme\'s open day; a day lands with the months still in view', array(
	false !== strpos( $cal_css, '.wpcpm-calendar__months { display: grid; gap: 20px 24px; grid-template-columns: repeat( auto-fit, minmax( min( 100%, 270px ), 1fr ) ); }' ),
	1 === preg_match( '#\.wpcpm-calendar__day \{[^}]*min-height: 44px;#', $cal_css ),
	1 === preg_match( '#\.wpcpm-calendar \.wpcpm-calendar__cell\.is-open\.is-picked \.wpcpm-calendar__day,[^{]*\{ background: var\( --wpcpm-f-brand, \#3858e9 \); border-color: var\( --wpcpm-f-brand, \#3858e9 \); color: \#ffffff; \}#', $cal_css ),
	1 === preg_match( '#\.wpcpm-slots \{ scroll-margin-top: 16px; \} @media \( min-width: 782px \) \{ \.wpcpm-slots \{ scroll-margin-top: min\( 420px, 50vh \); \} \}#', $cal_css ),
	substr_count( $cal_css, 'wpcpm-calendar__head' ),
), array( true, true, true, true, 0 ) );
$navs = static function ( $months ) use ( $five, $utc ) {
	preg_match_all( '#<a class="wpcpm-calendar__nav[^"]*" href="([^"]*)" rel="(prev|next)">([^<]*)</a>#', (string) cal( 'render_months', $five, $months, '', $utc ), $m, PREG_SET_ORDER );
	return array_map( static function ( $l ) { parse_str( (string) parse_url( html_entity_decode( $l[1] ), PHP_URL_QUERY ), $q ); return array( $l[2], $l[3], $q['wpcpm_month'] ?? '', isset( $q['wpcpm_day'] ), (string) parse_url( html_entity_decode( $l[1] ), PHP_URL_FRAGMENT ) ); }, $m );
};
ck( 'five open months: Later from the first three, Earlier from the last, both from between, with no day', array( $navs( array( '2026-08', '2026-09', '2026-10' ) ), $navs( array( '2026-09', '2026-10', '2026-11' ) ), $navs( array( '2026-10', '2026-11', '2026-12' ) ) ), array( array( array( 'next', 'Later', '2026-10', false, 'wpcpm-calendar' ) ), array( array( 'prev', 'Earlier', '2026-08', false, 'wpcpm-calendar' ), array( 'next', 'Later', '2026-10', false, 'wpcpm-calendar' ) ), array( array( 'prev', 'Earlier', '2026-08', false, 'wpcpm-calendar' ) ) ) );
$html = (string) cal( 'render_months', $one, array( '2026-12', '2027-01' ), '2026-12-14', $utc );
ck( 'a month with nothing open says so in words, and what the marks mean stands once under the months', array( substr_count( $html, '<p class="wpcpm-calendar__none">Nothing open this month.</p>' ), substr_count( $html, '<p class="wpcpm-calendar__legend">Days in blue have open times. The small number says how many.</p>' ), 1 === preg_match( '#</div><p class="wpcpm-calendar__legend">[^<]*</p></div>$#', $html ) ), array( 1, 1, true ) );
ck( 'given the last day a call can be booked for, the same line says it', 1 === substr_count( (string) cal( 'render_months', $one, array( '2026-12', '2027-01' ), '2026-12-14', $utc, 'January 26, 2027' ), 'The small number says how many. You can book up to January 26, 2027.</p>' ), true );
$warsaw   = new DateTimeZone( 'Europe/Warsaw' );
$auckland = new DateTimeZone( 'Pacific/Auckland' );
$two_days = array( 'timezone' => 'Europe/Warsaw', 'horizon' => 2 );
$at_night = ( new DateTimeImmutable( '2026-10-24 00:30:00', $warsaw ) )->getTimestamp();
$last     = static function ( $zone, array $by_day ) use ( $two_days, $at_night ) {
	return cal( 'last_day', $two_days, $zone, $by_day, $at_night );
};
ck( 'that day is the last one of the mentor\'s own calendar, as the open times end with it, over the night the clocks change too; a time open on a later day of the viewer\'s is not past it', array( $last( $warsaw, array() ), $last( $warsaw, array( '2026-10-25' => array() ) ), $last( $auckland, array( '2026-10-27' => array() ) ) ), array( 'October 26, 2026', 'October 26, 2026', 'October 27, 2026' ) );
$_GET = array();
$_GET = array( 'wpcpm_view' => 'CALLS<script>!' );
$current = new ReflectionMethod( 'WPCPM_Call_Calendar', 'current_url' );
if ( PHP_VERSION_ID < 80100 ) { $current->setAccessible( true ); }
parse_str( (string) parse_url( $current->invoke( null ), PHP_URL_QUERY ), $query );
ck( 'the kept view is sanitized as a key', $query['wpcpm_view'] ?? '', 'callsscript' );
$_GET = array();
ck( 'without a view the current address stays bare', $current->invoke( null ), 'https://example.test/mentor-report-card/' );

// Surface gating and shared parts branches for Mentor Calls and Availability.
$GLOBALS['uid'] = 7;
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
WPCPM_Mentor_Calls::$taken = true;
WPCPM_Mentor_Calls::$facts = array();
WPCPM_Mentor_Calls::$calls = array( new WP_Post( 1 ), new WP_Post( 2 ) );

// With report-cards off (the default LIVE constant), entering report-cards still draws the old branch byte for byte.
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'report-cards' );
ck( 'entering report-cards while it is off keeps Calls byte for byte', md5( drawing( 'render_mentor_calls', $mentor ) ), '7ae4491f76a2408d22132ae76c201fea' );
ck( 'entering report-cards while it is off keeps Availability byte for byte', md5( without_days_away( drawing( 'render_mentor_availability', $mentor ) ) ), '0cdd368c31a5889d25e8db91ca61d36d' );
WPCPM_UI::leave();

// Another live surface (institution) never triggers the report-cards parts branch.
WPCPM_UI::enter( 'institution' );
ck( 'another live surface still draws Calls on the old branch', md5( drawing( 'render_mentor_calls', $mentor ) ), '7ae4491f76a2408d22132ae76c201fea' );
ck( 'another live surface still draws Availability on the old branch', md5( without_days_away( drawing( 'render_mentor_availability', $mentor ) ) ), '0cdd368c31a5889d25e8db91ca61d36d' );
WPCPM_UI::leave();

// With report-cards live and active, both views draw on the shared parts.
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );

// Calls view: mixed one-to-one call (different student timezone) and two group sessions (one with attendees, one empty).
$student_two = new WP_User( 13, 'Exampleotherstudentwithalongname', 'other.example@example.test' );
$GLOBALS['users'][13] = $student_two;
WPCPM_Mentor_Calls::$facts = array(
	1 => array( 'zone' => 'Asia/Kolkata', 'topic' => 'Example preparation topic' ),
	2 => array( 'is_group' => true, 'capacity' => 6, 'attendees' => array( 12, 13 ), 'topic' => 'Example group walkthrough' ),
	3 => array( 'is_group' => true, 'capacity' => 4, 'attendees' => array(), 'topic' => '' ),
);
WPCPM_Mentor_Calls::$calls = array( new WP_Post( 3 ), new WP_Post( 1 ), new WP_Post( 2 ) );
WPCPM_Mentor_Calls::$status = 'cancelled';
WPCPM_Mentor_Calls::$message = array( 'success', 'Call canceled. The slot is open again.' );
$parts_mixed = drawing( 'render_mentor_calls', $mentor );
WPCPM_Mentor_Calls::$status = '';
WPCPM_Mentor_Calls::$message = array();

ck( 'parts Calls keeps the section anchor and adds the parts agenda class', array( false !== strpos( $parts_mixed, 'id="wpcpm-calls"' ), false !== strpos( $parts_mixed, 'wpcpm-agenda--parts' ) ), array( true, true ) );
ck( 'parts Calls draws the outcome through the shared message markup', array( false !== strpos( $parts_mixed, 'wpcpm-dashboard__message--success' ), false !== strpos( $parts_mixed, 'data-wpcpm-card-message' ), false !== strpos( $parts_mixed, 'Call canceled. The slot is open again.' ) ), array( true, true, true ) );
ck( 'parts Calls breaks long names in titles and keeps dates whole in facts lines', array( false !== strpos( $parts_mixed, '<wbr>' ), false !== strpos( $parts_mixed, 'wpcpm-ui-item__facts' ), false !== strpos( $parts_mixed, 'wpcpm-ui-whole' ), false !== strpos( $parts_mixed, 'For them:' ) ), array( true, true, true, true ) );
ck( 'parts Calls uses the shared note and quiet-danger button for one-to-one cancel', array( false !== strpos( $parts_mixed, '<p class="wpcpm-ui-note">Example preparation topic</p>' ), false !== strpos( $parts_mixed, 'wpcpm-btn wpcpm-btn--quiet wpcpm-btn--danger' ), false !== strpos( $parts_mixed, 'Cancel this call? The slot goes back on the calendar.' ) ), array( true, true, true ) );
ck( 'parts Calls says who gets an email once in each cancel form, above its button', array(
	preg_match_all( '/<form class="wpcpm-call__cancel".*?<p class="wpcpm-ui-intro">Who gets an email for (\d)\.<\/p>\s*<button/s', $parts_mixed, $said_above ),
	$said_above[1],
	substr_count( $parts_mixed, 'Who gets an email for' ),
), array( 3, array( '1', '2', '3' ), 3 ) );
ck( 'parts Calls draws session note and edit forms as inner folds with shared fields and actions', array( substr_count( $parts_mixed, 'wpcpm-ui-fold wpcpm-ui-fold--inner' ), false !== strpos( $parts_mixed, 'Add a note for everybody on this session' ), false !== strpos( $parts_mixed, 'Change this session' ), false !== strpos( $parts_mixed, 'wpcpm-ui-consequence' ), false !== strpos( $parts_mixed, 'Save the changes' ), false !== strpos( $parts_mixed, 'Cancel the session' ) ), array( 3, true, true, true, true, true ) );
ck( 'parts Calls uses WPCPM_UI::nonce without duplicate _wpnonce id across forms', array( substr_count( $parts_mixed, 'id="_wpnonce"' ), false !== strpos( $parts_mixed, 'value="nonce_' ), false !== strpos( $parts_mixed, 'name="_wp_http_referer"' ) ), array( 0, true, true ) );
ck( 'parts Calls draws the planner as a shared card fold with shared fields and primary submit', array( false !== strpos( $parts_mixed, '<details class="wpcpm-ui-fold wpcpm-sessions__new">' ), false !== strpos( $parts_mixed, '<h3 class="wpcpm-ui-fold__title">Plan a group session</h3>' ), false !== strpos( $parts_mixed, 'wpcpm-ui-field__control' ), false !== strpos( $parts_mixed, 'data-wpcpm-needs="repeat"' ), false !== strpos( $parts_mixed, '>Create the sessions</button>' ) ), array( true, true, true, true, true ) );
ck( 'parts Calls forms keep the hidden action, id and nonce action on cancel, note, edit and planner', form_contracts( $parts_mixed ), array(
	array( 'action' => WPCPM_Mentor_Calls::ACTION_CANCEL, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Calls::ACTION_CANCEL . '_1', 'call' => '1' ),
	array( 'action' => WPCPM_Group_Sessions::ACTION_NOTE, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_NOTE . '_2', 'session' => '2' ),
	array( 'action' => WPCPM_Group_Sessions::ACTION_EDIT, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_EDIT . '_2', 'session' => '2' ),
	array( 'action' => WPCPM_Mentor_Calls::ACTION_CANCEL, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Calls::ACTION_CANCEL . '_2', 'call' => '2' ),
	array( 'action' => WPCPM_Group_Sessions::ACTION_EDIT, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_EDIT . '_3', 'session' => '3' ),
	array( 'action' => WPCPM_Mentor_Calls::ACTION_CANCEL, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Calls::ACTION_CANCEL . '_3', 'call' => '3' ),
	array( 'action' => WPCPM_Group_Sessions::ACTION_CREATE, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_CREATE, 'mentor' => '7' ),
) );
// "Find it faster", 1 January 2027: a row gave a weekday and a day, and no page named the clock its times are on.
$clock_said = static function ( $html ) {
	preg_match_all( '#<p class="wpcpm-ui-intro">(Times are in [^<]*)</p>#', $html, $m );
	return $m[1];
};
ck( 'parts Calls: each row\'s date names its month', array( substr_count( $parts_mixed, '<span class="wpcpm-date-tile__num">14</span><span class="wpcpm-date-tile__day">Dec</span></time>' ), substr_count( $parts_mixed, '<span class="wpcpm-date-tile__day">Dec</span>' ) ), array( 1, 3 ) );
ck( 'parts Calls: a mentor who has saved no time zone reads that the times are on the site\'s clock', $clock_said( $parts_mixed ), array( 'Times are in the site&#039;s time zone, UTC.' ) );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META_TIMEZONE ] = 'America/New_York';
$parts_clock = drawing( 'render_mentor_calls', $mentor );
ck( 'with one saved the sentence is the events\' own, once, above the list', array( $clock_said( $parts_clock ), strpos( $parts_clock, 'Times are in' ) < strpos( $parts_clock, 'wpcpm-agenda__list' ) ), array( array( 'Times are in your time zone, America / New York.' ), true ) );
$GLOBALS['uid'] = 1;
ck( 'an Administrator reads whose time zone it is', $clock_said( drawing( 'render_mentor_calls', $mentor ) ), array( 'Times are in the mentor&#039;s time zone, America / New York.' ) );
$GLOBALS['uid'] = 7;
ck( 'with no meeting link saved a row has none', substr_count( $parts_clock, 'Open the meeting link' ), 0 );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array( 'meeting_url' => 'https://meet.example.com/room' ) + $schedule;
$parts_linked = drawing( 'render_mentor_calls', $mentor );
ck( 'with one, each call and session has it among its facts, in a new tab', array( substr_count( $parts_linked, '<a class="wpcpm-agenda__meeting" href="https://meet.example.com/room" target="_blank" rel="noopener noreferrer">Open the meeting link</a> (opens in a new tab)' ), preg_match_all( '#<p class="wpcpm-ui-item__facts wpcpm-agenda__facts">(?:(?!</p>).)*wpcpm-agenda__meeting#s', $parts_linked ) ), array( 3, 3 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor calls: parts, each row with the meeting link', $parts_linked, 'mentor/calls' );
}
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
unset( $GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META_TIMEZONE ] );
WPCPM_Mentor_Calls::$can_cancel = false;
WPCPM_Mentor_Calls::$facts      = array();
WPCPM_Mentor_Calls::$calls      = array( new WP_Post( 1 ) );
$parts_no_cancel                = drawing( 'render_mentor_calls', $mentor );
WPCPM_Mentor_Calls::$can_cancel = true;
ck( 'parts Calls hides one-to-one cancel when user_can_cancel refuses', false === strpos( $parts_no_cancel, WPCPM_Mentor_Calls::ACTION_CANCEL ), true );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor calls: parts, mixed calls and group sessions', $parts_mixed, 'mentor/calls' );
}

// Long fixture with 4 calls for layout harness.
WPCPM_Mentor_Calls::$facts = array();
WPCPM_Mentor_Calls::$calls = array( new WP_Post( 1 ), new WP_Post( 2 ), new WP_Post( 3 ), new WP_Post( 4 ) );
$parts_four = drawing( 'render_mentor_calls', $mentor );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor calls: parts, four calls and planner', $parts_four, 'mentor/calls' );
}

// Empty diary states on parts use WPCPM_UI::list_empty().
WPCPM_Mentor_Calls::$calls = array();
$parts_empty_pub = drawing( 'render_mentor_calls', $mentor );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array();
$parts_empty_unpub = drawing( 'render_mentor_calls', $mentor );
ck( 'parts Calls empty states use the shared empty line with the existing sentences', array( false !== strpos( $parts_empty_pub, '<p class="wpcpm-ui-list__empty">Nothing booked yet. Students pick from the hours you set under Availability.</p>' ), false !== strpos( $parts_empty_unpub, '<p class="wpcpm-ui-list__empty">Nothing booked yet. Set your availability and your students can start picking times.</p>' ) ), array( true, true ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor calls: parts, empty with published hours', $parts_empty_pub, 'mentor/calls' );
}

$parts_styles = file_get_contents( dirname( __DIR__ ) . '/assets/css/calendar.css' );

// Gate B, 17 Dec retake (Codex, rvgb1 finding 2): on the parts a slot is the shared button, which never wraps its words,
// so each track takes the longest English slot, "10:00 am to 10:30 am" (13em at the list's 14px), and the button
// fills its cell with no white-space of its own (the slots were 60px on two lines in tracks of 10em).
$slot_rule = function ( $selector ) use ( $parts_styles ) {
	$at = strpos( (string) $parts_styles, $selector . ' {' );
	return false === $at ? '' : substr( (string) $parts_styles, $at, strpos( (string) $parts_styles, '}', $at ) - $at );
};
ck( 'on the parts a slot track takes the longest English slot and the slot button keeps its words on one line', array(
	false !== strpos( $slot_rule( '.wpcpm-slots__list:has( > .wpcpm-slots__item > .wpcpm-btn )' ), 'grid-template-columns: repeat( auto-fill, minmax( min( 100%, 13em ), 1fr ) );' ),
	false !== strpos( $slot_rule( '.wpcpm-slots__list > .wpcpm-slots__item > .wpcpm-btn' ), 'width: 100%;' ),
	false !== strpos( $slot_rule( '.wpcpm-slots__list > .wpcpm-slots__item > .wpcpm-btn' ), 'white-space' ),
), array( true, true, false ) );

// Gate B, 18 Dec (fix round 3): on the student's My mentor the slots are the booking form's action row, 16px under its
// topic box (parts design 2.5); the group sessions under them start with their heading 24px under the slots (design
// 2.11); a session row's Join or Leave stands 8px under its line or note and 8px over the row's hairline (the phone
// row's room, Task 18d); a series' summary stands 16px under the list before it, and its own list 16px under Join all.
ck( 'on My mentor the slots stand 16px under the topic box, the group sessions\' heading 24px under the slots, a row\'s Join 8px over its hairline, a series 16px apart', array(
	$slot_rule( '.wpcpm-slots__form > .wpcpm-ui-field + .wpcpm-slots__list' ),
	$slot_rule( '.wpcpm-frame .wpcpm-calls--parts > .wpcpm-sessions--student' ),
	$slot_rule( '.wpcpm-sessions--student .wpcpm-ui-list__more > .wpcpm-ui-actions' ),
	$slot_rule( '.wpcpm-sessions--student > .wpcpm-ui-list + .wpcpm-ui-intro,' . "\n" . '.wpcpm-sessions--student > .wpcpm-ui-actions + .wpcpm-ui-list' ),
), array(
	".wpcpm-slots__form > .wpcpm-ui-field + .wpcpm-slots__list {\n\tmargin-top: 16px;\n",
	".wpcpm-frame .wpcpm-calls--parts > .wpcpm-sessions--student {\n\tmargin-top: 24px;\n",
	".wpcpm-sessions--student .wpcpm-ui-list__more > .wpcpm-ui-actions {\n\tmargin: 0;\n\tpadding-bottom: 8px;\n",
	".wpcpm-sessions--student > .wpcpm-ui-list + .wpcpm-ui-intro,\n.wpcpm-sessions--student > .wpcpm-ui-actions + .wpcpm-ui-list {\n\tmargin-top: 16px;\n",
) );

// Gate B, 18 Dec (fix round 3): in the agenda a call's own lines (its title, its facts, its note) are the text's own
// paragraphs and keep no margin; the paragraphs inside a session's folds are the parts' (a field's hint 6px under its
// box, a button's consequence, an intro) and keep theirs: the frame's rule reaches the text's own paragraphs only.
// The planner's action row stands 16px under its last field, the parts' action row (design 2.5), not the 14 between fields.
ck( 'the planner\'s Create the sessions stands 16px under its last field', $slot_rule( '.wpcpm-sessions--parts .wpcpm-sessions__form > .wpcpm-ui-actions' ), ".wpcpm-sessions--parts .wpcpm-sessions__form > .wpcpm-ui-actions {\n\tmargin-top: 16px;\n" );
$frame_styles = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard-frame.css' );
ck( 'in the agenda only the text\'s own paragraphs lose their margin, so a field\'s hint in a session\'s fold stands 6px under its box', array(
	false !== strpos( $frame_styles, ".wpcpm-frame .wpcpm-agenda__text > p {\n\tmargin: 0;\n}" ),
	false !== strpos( $frame_styles, ".wpcpm-frame .wpcpm-agenda__text p {" ),
), array( true, false ) );

// Gate B, 17 Dec (fix round 2): a session's two folds in the agenda ("Add a note for everybody on this session",
// "Change this session") are a run of inner folds, which shares its hairlines with no gap (parts design 2.3): the
// agenda's 16px stands above the run's first fold only (the agenda's own rule outweighed the run's 0, 16px apart).
ck( 'in the agenda a run of inner folds keeps the parts\' 0 between them and the agenda\'s 16px only above the first', array(
	false !== strpos( $slot_rule( '.wpcpm-frame .wpcpm-agenda--parts .wpcpm-agenda__text .wpcpm-ui-fold' ), 'margin-top: 16px;' ),
	false !== strpos( $slot_rule( '.wpcpm-frame .wpcpm-agenda--parts .wpcpm-agenda__text .wpcpm-ui-fold--inner + .wpcpm-ui-fold--inner' ), 'margin-top: 0;' ),
), array( true, true ) );
ck( 'a time of the week looks as the form\'s other fields do: 40px high, the same edge and corners', 1 === preg_match( '/\n\.wpcpm-availability--parts \.wpcpm-availability__time \{\s*background-color: var\( --wpcpm-f-surface \);\s*border: 1px solid var\( --wpcpm-f-control \);\s*border-radius: 2px;[^}]*min-height: 40px;/', $parts_styles ), true );
ck( 'parts calendar styles scope the editor windows and planner fields', array( false !== strpos( $parts_styles, '.wpcpm-availability--parts .wpcpm-availability__windows-parts' ), false !== strpos( $parts_styles, '.wpcpm-sessions--parts .wpcpm-ui-field' ) ), array( true, true ) );

// A refused save comes back open, as it was typed, in both drawings (1.123.160). The stored hours are Monday's.
$refused_editor = static function () use ( $mentor ) {
	WPCPM_Flash::$kept['availability:7'] = array(
		'values'   => array(
			'wpcpm-av-1-0-start' => '',
			'wpcpm-av-1-0-end'   => '',
			'wpcpm-av-2-0-start' => '10:00',
			'wpcpm-av-2-0-end'   => '11:00',
			'wpcpm-av-3-1-start' => '17:00',
			'wpcpm-av-3-1-end'   => '09:00',
			'timezone'           => 'Asia/Kathmandu',
			'duration'           => '45',
			'lead_hours'         => '',
			'horizon'            => '30',
			'per_student'        => '3',
			'meeting_url'        => 'skype:example',
			'note'               => 'Typed <note>',
		),
		'problems' => array(
			'wpcpm-av-3-1-end' => 'The end time has to be after the start time.',
			'wpcpm-av-meeting' => 'This link cannot be used. Paste one that starts with https://.',
		),
	);
	WPCPM_Flash::$status['availability'] = 'refused';
	return drawing( 'render_mentor_availability', $mentor );
};
$box_holds = static function ( $html, $id ) {
	if ( 1 !== preg_match( '/<(input|textarea|select)\b[^>]*\bid="' . $id . '"[^>]*>/', $html, $tag ) ) { return null; }
	if ( 'input' === $tag[1] ) { return 1 === preg_match( '/\bvalue="([^"]*)"/', $tag[0], $value ) ? $value[1] : null; }
	$inside = substr( $html, strpos( $html, $tag[0] ) + strlen( $tag[0] ) );
	$inside = substr( $inside, 0, strpos( $inside, '</' . $tag[1] . '>' ) );
	if ( 'textarea' === $tag[1] ) { return preg_replace( '/^\n/', '', $inside ); } // HTML drops the newline a textarea opens with.
	return 1 === preg_match( '/<option value="([^"]*)" selected/', $inside, $value ) ? $value[1] : null;
};
foreach ( array( 'old' => false, 'parts' => true ) as $which => $on ) {
	if ( ! $on ) { WPCPM_UI::leave(); }
	$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
	$back = $refused_editor();
	$held = array();
	foreach ( array( '1-0-start', '1-0-end', '2-0-start', '2-0-end', '3-1-start', '3-1-end', 'timezone', 'duration', 'lead', 'horizon', 'per-student', 'meeting', 'note' ) as $box ) { $held[ $box ] = $box_holds( $back, 'wpcpm-av-' . $box ); }
	ck( $which . ': a refused save shows every box as it was typed, an emptied day empty', $held, array( '1-0-start' => '', '1-0-end' => '', '2-0-start' => '10:00', '2-0-end' => '11:00', '3-1-start' => '17:00', '3-1-end' => '09:00', 'timezone' => 'Asia/Kathmandu', 'duration' => '45', 'lead' => '', 'horizon' => '30', 'per-student' => '3', 'meeting' => 'skype:example', 'note' => 'Typed &lt;note&gt;' ) );
	ck( $which . ': the top says that nothing was saved and leads to each box, before the open form', array(
		false !== strpos( $back, '<h3 class="wpcpm-errors__title">Nothing was saved. Two answers need a change.</h3>' ),
		false !== strpos( $back, '<li><a href="#wpcpm-av-3-1-end">Wednesday</a>: The end time has to be after the start time.</li><li><a href="#wpcpm-av-meeting">' ),
		1 === preg_match( '/<details class="[^"]*wpcpm-availability__disclosure" open>/', $back ),
		strpos( $back, 'wpcpm-errors' ) < strpos( $back, 'wpcpm-availability__disclosure' ),
		false === strpos( $back, 'Availability saved.' ),
	), array( true, true, true, true, true ) );
	ck( $which . ': beside the day it says what is wrong, and the box names the sentence', array(
		1 === preg_match( '/id="wpcpm-av-3-1-end"[^>]* aria-invalid="true" aria-describedby="wpcpm-av-3-1-end-problem"/', $back ),
		1 === preg_match( '#id="wpcpm-av-3-1-end"[^>]*></span><p class="wpcpm-field__problem" id="wpcpm-av-3-1-end-problem">The end time has to be after the start time.</p>#', $back ),
		substr_count( $back, 'aria-invalid' ),
		1 === preg_match( '/id="wpcpm-av-meeting"[^>]* aria-invalid="true"/', $back ),
		substr_count( $back, 'id="wpcpm-av-meeting-problem"' ),
		substr_count( $back, '<a href="#wpcpm-av-meeting">Where we meet</a>: This link cannot be used.' ),
	), array( true, true, 2, true, 1, 1 ) );
	if ( function_exists( 'wpcpm_layout_keep' ) && $on ) { wpcpm_layout_keep( 'Mentor availability: refused, shared parts', $back, 'mentor' ); }
	if ( ! $on ) { WPCPM_UI::enter( 'report-cards' ); }
}

// Availability view on the shared parts.
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;
WPCPM_Flash::$status['availability'] = 'saved';
$parts_avail = drawing( 'render_mentor_availability', $mentor );
ck( 'parts Availability draws the hours card with shared heading and muted intro', array( false !== strpos( $parts_avail, 'wpcpm-hourscard--parts' ), false !== strpos( $parts_avail, '<h3 class="wpcpm-ui-h">Your hours for calls</h3>' ), false !== strpos( $parts_avail, '30-minute calls on Monday from 09:00 to 12:00, UTC.' ) ), array( true, true, true ) );
ck( 'parts Availability draws the saved notice outside the fold through shared message markup', array( false !== strpos( $parts_avail, 'wpcpm-dashboard__message--success' ), false !== strpos( $parts_avail, 'data-wpcpm-card-message' ), strpos( $parts_avail, 'Availability saved.' ) < strpos( $parts_avail, '<details class="wpcpm-ui-fold' ) ), array( true, true, true ) );
ck( 'parts Availability draws the editor as a shared card fold with keyvalue week table, copy control and shared fields', array( false !== strpos( $parts_avail, 'id="wpcpm-availability"' ), false !== strpos( $parts_avail, '<details class="wpcpm-ui-fold wpcpm-availability__disclosure">' ), false !== strpos( $parts_avail, '<h3 class="wpcpm-ui-fold__title">Your availability for calls</h3>' ), false !== strpos( $parts_avail, 'wpcpm-ui-table wpcpm-ui-table--keyvalue' ), false !== strpos( $parts_avail, 'id="wpcpm-av-1-0-start"' ), false !== strpos( $parts_avail, 'data-wpcpm-copy-go' ), false !== strpos( $parts_avail, 'id="wpcpm-av-timezone"' ), false !== strpos( $parts_avail, 'id="wpcpm-av-meeting"' ), false !== strpos( $parts_avail, 'wpcpm-btn">Save availability</button>' ), substr_count( $parts_avail, 'id="_wpnonce"' ) ), array( true, true, true, true, true, true, true, true, true, 0 ) );
// Gate B: on the parts the copy row draws each select as a shared field ("Copy hours from" and "To" above its box),
// keeps empty names so neither posts, pairs the second field with the secondary Copy button and keeps the status line under.
ck( 'parts Availability copy row draws both selects as shared fields with Copy hours from and To above them, paired with Copy and status under', array(
	false !== strpos( $parts_avail, '<div class="wpcpm-availability__copy wpcpm-availability__copy--parts" data-wpcpm-copy data-wpcpm-windows="2"' ),
	false !== strpos( $parts_avail, '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-av-copy-from">Copy hours from</label><select class="wpcpm-ui-field__control wpcpm-ui-field__control--select" id="wpcpm-av-copy-from" name="" data-wpcpm-copy-from><option value="1">Monday</option>' ),
	false !== strpos( $parts_avail, '<div class="wpcpm-availability__copy-end"><div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-av-copy-to">To</label><select class="wpcpm-ui-field__control wpcpm-ui-field__control--select" id="wpcpm-av-copy-to" name="" data-wpcpm-copy-to><option value="all">every day</option><option value="weekdays">weekdays</option><option value="weekend">the weekend</option></select></div><button type="button" class="wpcpm-btn wpcpm-btn--secondary" data-wpcpm-copy-go>Copy</button></div>' ),
	false !== strpos( $parts_avail, '<p class="wpcpm-availability__copy-status" role="status" data-wpcpm-copy-status></p></div>' ),
	false === strpos( $parts_avail, 'wpcpm-availability__copy-label' ),
	false === strpos( $parts_avail, 'wpcpm-availability__copy-select' ),
), array( true, true, true, true, true, true ) );
ck( 'parts copy row CSS aligns bottoms, separates the two fields by 14px and puts Copy 12px beside the second box', array(
	$slot_rule( '.wpcpm-availability--parts .wpcpm-availability__copy--parts' ),
	$slot_rule( '.wpcpm-availability--parts .wpcpm-availability__copy--parts[hidden]' ),
	$slot_rule( '.wpcpm-availability--parts .wpcpm-availability__copy--parts .wpcpm-ui-field' ),
	$slot_rule( '.wpcpm-availability--parts .wpcpm-availability__copy--parts .wpcpm-ui-field__control--select' ),
	$slot_rule( '.wpcpm-availability--parts .wpcpm-availability__copy-end' ),
), array(
	".wpcpm-availability--parts .wpcpm-availability__copy--parts {\n\talign-items: flex-end;\n\tdisplay: flex;\n\tflex-wrap: wrap;\n\tgap: 14px;\n\tmargin-top: 16px;\n",
	".wpcpm-availability--parts .wpcpm-availability__copy--parts[hidden] {\n\tdisplay: none;\n",
	".wpcpm-availability--parts .wpcpm-availability__copy--parts .wpcpm-ui-field {\n\tmargin-top: 0;\n\tmax-width: 100%;\n\tmin-width: 0;\n",
	".wpcpm-availability--parts .wpcpm-availability__copy--parts .wpcpm-ui-field__control--select {\n\tmax-width: min( 100%, 320px );\n\tmin-width: min( 200px, 100% );\n",
	".wpcpm-availability--parts .wpcpm-availability__copy-end {\n\talign-items: flex-end;\n\tdisplay: flex;\n\tflex-wrap: wrap;\n\tgap: 12px;\n\tmax-width: 100%;\n\tmin-width: 0;\n",
) );
ck( 'parts Availability form keeps the hidden action, mentor id and nonce action', form_contracts( $parts_avail ), array(
	array( 'action' => WPCPM_Mentor_Availability::ACTION_SAVE, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Availability::ACTION_SAVE . '_7', 'mentor' => '7' ),
	array( 'action' => WPCPM_Mentor_Days_Away::ACTION_ADD, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Days_Away::ACTION_ADD . '_7', 'mentor' => '7' ),
) );
ck( 'parts Availability form posts the exact field names of the old branch', form_field_names( $parts_avail ), form_field_names( $availability ) );
ck( 'parts Availability reads Weekly hours once in its legend with no screen-reader caption', array( substr_count( $parts_avail, 'Weekly hours' ), false !== strpos( $parts_avail, '<legend class="wpcpm-ui-h">Weekly hours</legend>' ), false === strpos( $parts_avail, '<caption' ) ), array( 1, true, true ) );
ck( 'parts Availability keeps the old meeting-link placeholder', array( false !== strpos( $parts_avail, 'placeholder="https://meet.example.com/your-room"' ), false === strpos( $parts_avail, 'meet.example.org/example-room' ) ), array( true, true ) );
ck( 'parts Availability keeps the mentor\'s own words when viewing their own schedule', array( false !== strpos( $parts_avail, '<h3 class="wpcpm-ui-fold__title">Your availability for calls</h3>' ), false !== strpos( $parts_avail, 'for="wpcpm-av-timezone">Your timezone</label>' ), false !== strpos( $parts_avail, 'Two ranges per day let you split a morning from an afternoon.' ), false !== strpos( $parts_avail, 'Your video room. It goes in the booking confirmation and the calendar invitation, so neither of you has to arrange it afterward.' ) ), array( true, true, true, true ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor availability: parts, hours card and editor', $parts_avail, 'mentor/availability' );
}

// Administrator reading Availability on the parts: third person throughout the hours card and editor.
$GLOBALS['uid'] = 1;
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array();
$parts_admin_avail = drawing( 'render_mentor_availability', $mentor );
$parts_card_only   = substr( $parts_admin_avail, 0, strpos( $parts_admin_avail, 'id="wpcpm-availability"' ) );
$admin_no_ph       = preg_replace( '/\bplaceholder="[^"]*"/', '', $parts_admin_avail );
ck( 'parts Availability for an Administrator uses third person in the hours card', array( false !== strpos( $parts_admin_avail, '<h3 class="wpcpm-ui-h">Their hours for calls</h3>' ), false !== strpos( $parts_admin_avail, 'The mentor&#039;s hours are not published yet, so students cannot book a call.' ), preg_match( '/\b(you|your)\b/i', $parts_card_only ) ), array( true, true, 0 ) );
ck( 'parts Availability for an Administrator uses third person in the editor fold, timezone label and hints', array( false !== strpos( $parts_admin_avail, '<h3 class="wpcpm-ui-fold__title">Their availability for calls</h3>' ), false !== strpos( $parts_admin_avail, 'for="wpcpm-av-timezone">Their timezone</label>' ), false !== strpos( $parts_admin_avail, 'Leave a day blank to take no calls that day. Two ranges per day split a morning from an afternoon.' ), false !== strpos( $parts_admin_avail, 'Their video room. It goes in the booking confirmation and the calendar invitation, so neither person has to arrange it afterward.' ), preg_match( '/\b(you|your)\b/i', $admin_no_ph ) ), array( true, true, true, true, 0 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Mentor availability: parts, Administrator view unset', $parts_admin_avail, 'mentor/availability' );
}

WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$GLOBALS['uid'] = 7;

// The student's calendar keeps its old bytes on every early exit.
$GLOBALS['uid'] = 12;
WPCPM_Mentor_Calls::$facts = array();
WPCPM_Mentor_Calls::$calls = array();
foreach ( array( 'no mentor', 'booking refused', 'no slots', 'open slots' ) as $path ) {
	WPCPM_Mentor_Calls::$mentor = 'no mentor' === $path ? null : $mentor;
	WPCPM_Mentor_Calls::$reason = 'booking refused' === $path ? 'Example booking reason.' : '';
	WPCPM_Mentor_Calls::$taken = 'open slots' !== $path;
	if ( in_array( $path, array( 'no slots', 'open slots' ), true ) ) { $GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule; }
	// No slots makes a deterministic byte pin, independent of the current date.
	$old = drawing( 'render_student', $student, false, '', false );
	if ( 'open slots' !== $path ) { ck( $path . ': student legacy md5', md5( without_zone_list( $old ) ), array( 'no mentor' => '059253af2181f75e21dd4417fbbeadba', 'booking refused' => 'f4b617b6b72ea5d4a3ef308856555460', 'no slots' => 'a7bf1d0757ad3367d0b9ea5152b8c1c9' )[ $path ] ); }
	WPCPM_UI::enter( 'report-cards' );
	ck( $path . ': disabled student surface keeps the bytes', drawing( 'render_student', $student, false, '', false ), $old );
	WPCPM_UI::leave();
	WPCPM_UI::enter( 'institution' );
	ck( $path . ': another live surface keeps student bytes', drawing( 'render_student', $student, false, '', false ), $old );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( array( 'report-cards' ) );
	WPCPM_UI::enter( 'report-cards' );
	$new = drawing( 'render_student', $student, false, '', false );
	ck( $path . ': student call card uses the shared heading', strpos( $new, '<h3 class="wpcpm-ui-h">My mentor call</h3>' ) !== false, true );
	ck( $path . ': student empty diary uses shared empty line', strpos( $new, '<p class="wpcpm-ui-list__empty">Nothing booked yet.</p>' ) !== false, true );
	ck( $path . ': student forms keep their contracts', form_contracts( $new ), array_map( static function ( $row ) { $row['_wpnonce'] = 'nonce_' . $row['_wpnonce']; return $row; }, form_contracts( $old ) ) );
	ck( $path . ': student forms keep posted field names', form_field_names( $new ), form_field_names( $old ) );
	ck( $path . ': student nonce ids are unique', substr_count( $new, 'id="_wpnonce"' ), 0 );
	if ( 'open slots' === $path ) {
		ck( 'student booking uses shared field and slot buttons', array( strpos( $new, 'wpcpm-ui-field__control--textarea' ) !== false, strpos( $new, 'wpcpm-btn' ) !== false ), array( true, true ) );
		ck( 'student timezone form on the parts uses a long shared select, quiet action and secondary device button', array(
			false !== strpos( $new, '<form class="wpcpm-calls__zone wpcpm-calls__zone--parts"' ),
			false !== strpos( $new, '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-call-zone">Show times in</label><select class="wpcpm-ui-field__control wpcpm-ui-field__control--select wpcpm-ui-field__control--long" id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="UTC" data-wpcpm-zone-label="UTC">' ),
			false !== strpos( $new, '<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Use this timezone</button></div>' ),
			false !== strpos( $new, '<div class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden><p class="wpcpm-ui-intro wpcpm-ui-intro--muted"><span data-wpcpm-zone-text' ),
			false !== strpos( $new, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="timezone" data-wpcpm-zone-save' ),
		), array( true, true, true, true, true ) );
	}
	if ( 'open slots' === $path ) {
		$first_slot = WPCPM_Mentor_Availability::slots( $mentor->ID )[0];
		$slot_label = '';
		if ( preg_match( '/<button\b[^>]*name="start"[^>]*value="' . (int) $first_slot['start'] . '"[^>]*>(.*?)<\/button>/s', $new, $slot_match ) ) {
			$slot_label = html_entity_decode( strip_tags( $slot_match[1] ) );
		}
		ck( 'student slot button reads the start, a space and "to" with the end', array( $first_slot['end'] !== $first_slot['start'], $slot_label ), array( true, wp_date( 'H:i', $first_slot['start'], wp_timezone() ) . ' to ' . wp_date( 'H:i', $first_slot['end'], wp_timezone() ) ) );
	}
	if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: parts calendar ' . $path, $new, 'student/mentor' ); }
	WPCPM_UI::leave();
	WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
}

// A booked diary and an Administrator's booking keep the same form contract.
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );

// A student without a mentor reads it once, on the mentor card above: the calendar adds nothing to it.
WPCPM_Mentor_Calls::$mentor = null;
$nameless = drawing( 'render_student', $student, false, '', false );
ck( 'a mentor on record with no account to book: the student reads that the call cannot be booked here yet, and whom to ask', array(
	false !== strpos( $nameless, '<p class="wpcpm-ui-list__empty">You cannot book a call with your mentor here yet. If you have a question, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p>' ),
	false !== strpos( $nameless, 'program data' ),
), array( true, false ) );
$GLOBALS['mentor_row'] = array();
ck( 'no mentor on record, no call and no session: the call card is not drawn', drawing( 'render_student', $student, false, '', false ), '' );
$led = drawing( 'render_student', $student, false, '<p>Example notice.</p>', false );
ck( 'with a notice for the student it is, and does not say again that there is no mentor', array( false !== strpos( $led, 'My mentor call</h3><p>Example notice.</p></section>' ), substr_count( $led, 'wpcpm-ui-list__empty' ) ), array( true, 0 ) );
WPCPM_Mentor_Calls::$student_calls = array( new WP_Post( 1 ) );
$still = drawing( 'render_student', $student, false, '', false );
ck( 'a call still booked with a mentor who has left the record is listed, to cancel', array( substr_count( $still, 'class="wpcpm-ui-list__row' ), substr_count( $still, 'wpcpm-ui-list__empty' ) ), array( 1, 0 ) );
unset( $GLOBALS['mentor_row'] );

WPCPM_Mentor_Calls::$student_calls = array( new WP_Post( 1 ), new WP_Post( 2 ), new WP_Post( 3 ), new WP_Post( 4 ) );
WPCPM_Mentor_Calls::$mentor = $mentor;
WPCPM_Mentor_Calls::$reason = '';
WPCPM_Mentor_Calls::$taken = false;
$booked_parts = drawing( 'render_student', $student, false, '', false );
ck( 'student booked diary uses four shared rows and whole dates', array( substr_count( $booked_parts, 'class="wpcpm-ui-list__row' ), strpos( $booked_parts, 'wpcpm-ui-whole' ) !== false, strpos( $booked_parts, '<wbr>' ) !== false ), array( 4, true, true ) );
ck( 'student booked diary uses quiet cancellation buttons', substr_count( $booked_parts, 'wpcpm-btn--quiet wpcpm-btn--danger' ), 4 );
ck( 'student booked diary says who gets an email once in each cancel form, above its button', array(
	preg_match_all( '/<form class="wpcpm-call__cancel".*?<p class="wpcpm-ui-intro">Who gets an email for (\d)\.<\/p>\s*<button/s', $booked_parts, $said_above ),
	$said_above[1],
	substr_count( $booked_parts, 'Who gets an email for' ),
), array( 4, array( '1', '2', '3', '4' ), 4 ) );
// The clock is said once: over the calls, or over the sessions when no call is booked ("Find it faster", 1 January 2027).
ck( 'the student\'s card says once, over the calls, that the times are on the site\'s clock', array( $clock_said( $booked_parts ), strpos( $booked_parts, 'Times are in' ) < strpos( $booked_parts, 'wpcpm-ui-list' ) ), array( array( 'Times are in the site&#039;s time zone, UTC.' ), true ) );
$GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] = 'Europe/Warsaw';
WPCPM_Mentor_Calls::$facts = array( 2 => array( 'is_group' => true, 'capacity' => 6, 'topic' => 'Example walkthrough' ) );
$with_both                  = drawing( 'render_student', $student, false, '', false );
ck( 'with a call and a session too', array( $clock_said( $with_both ), false !== strpos( $with_both, 'wpcpm-sessions--student' ) ), array( array( 'Times are in your time zone, Europe / Warsaw.' ), true ) );
WPCPM_Mentor_Calls::$student_calls = array( new WP_Post( 2 ) );
$session_only                       = drawing( 'render_student', $student, false, '', false );
ck( 'with a session alone it stands under that list\'s heading', array( $clock_said( $session_only ), 1 === preg_match( '#Group sessions[^<]*</h4><p class="wpcpm-ui-intro">Times are in your time zone#', $session_only ) ), array( array( 'Times are in your time zone, Europe / Warsaw.' ), true ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'My mentor: parts, a session and no call', $session_only, 'student/mentor' );
}
$GLOBALS['uid'] = 1;
ck( 'an Administrator reads that they are the student\'s', $clock_said( drawing( 'render_student', $student, true, '', false ) ), array( 'Times are in the student&#039;s time zone, Europe / Warsaw.' ) );
$GLOBALS['uid'] = 12;
WPCPM_Mentor_Calls::$student_calls = array();
WPCPM_Mentor_Calls::$facts          = array();
ck( 'with neither there is no time to name it for', $clock_said( drawing( 'render_student', $student, false, '', false ) ), array() );
WPCPM_Mentor_Calls::$student_calls = array( new WP_Post( 1 ), new WP_Post( 2 ), new WP_Post( 3 ), new WP_Post( 4 ) );
unset( $GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] );
WPCPM_Mentor_Calls::$can_cancel = false;
ck( 'student diary honors cancel permission', strpos( drawing( 'render_student', $student, false, '', false ), 'name="action" value="' . WPCPM_Mentor_Calls::ACTION_CANCEL . '"' ), false );
WPCPM_Mentor_Calls::$can_cancel = true;
$GLOBALS['uid'] = 1;
$admin_booking = drawing( 'render_student', $student, true, '', false );
ck( 'Administrator booking retains student field and omits own timezone form', array( strpos( $admin_booking, 'name="student" value="12"' ) !== false, strpos( $admin_booking, 'Booking on behalf of' ) !== false, strpos( $admin_booking, 'name="action" value="' . WPCPM_Mentor_Calls::ACTION_ZONE . '"' ) === false ), array( true, true, true ) );
// The booked rows keep a machine-readable time, with the old branch's value, inside the whole-date span.
$GLOBALS['uid'] = 12;
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$booked_old = drawing( 'render_student', $student, false, '', false );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$booked_new = drawing( 'render_student', $student, false, '', false );
preg_match_all( '/<time\b[^>]*datetime="([^"]*)"/', $booked_old, $times_old );
preg_match_all( '/<span class="wpcpm-ui-whole"><time datetime="([^"]*)">/', $booked_new, $times_new );
ck( 'student booked rows keep the old time values inside the whole-date span', array( count( $times_new[1] ), $times_new[1] === $times_old[1] ), array( 4, true ) );

// Sponsor events follow the reader on both branches: the student's own page lists them, a manager's page does not.
$events_draw = static function ( $viewer, $manage ) use ( $student ) {
	$GLOBALS['uid'] = $viewer;
	return drawing( 'render_student', $student, $manage, '', true );
};
$events_parts_own     = $events_draw( 12, false );
$events_parts_manager = $events_draw( 1, true );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$events_old_own     = $events_draw( 12, false );
$events_old_manager = $events_draw( 1, true );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
ck( 'sponsor events print on the student\'s own page on both branches', array( false !== strpos( $events_parts_own, 'id="wpcpm-sevents"' ), false !== strpos( $events_old_own, 'id="wpcpm-sevents"' ) ), array( true, true ) );
ck( 'sponsor events stay off a manager\'s page on both branches', array( false === strpos( $events_parts_manager, 'id="wpcpm-sevents"' ), false === strpos( $events_old_manager, 'id="wpcpm-sevents"' ) ), array( true, true ) );
$GLOBALS['uid'] = 1;

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'My mentor: parts four booked calls and booking', $booked_parts, 'student/mentor' );
	wpcpm_layout_keep( 'My mentor: parts Administrator booking', $admin_booking, 'student/mentor' );
}
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );

/*
 * A mentor's days away (design 3 of "New things"): the card on Availability, the calls booked on those days, and what a
 * student reads.
 */
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$away_zone  = new DateTimeZone( 'Europe/Riga' );
$away_today = new DateTimeImmutable( 'today', $away_zone );
$away_on    = static function ( $days ) use ( $away_today ) { return $away_today->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' ); };
$away_from  = static function ( $first, $last ) use ( $away_on ) { return array_map( $away_on, range( $first, $last ) ); };
$away_says  = static function ( $days ) use ( $away_today ) { return $away_today->modify( sprintf( '%+d days', $days ) )->format( 'F j, Y' ); };
$away_at    = static function ( $days, $time ) use ( $away_today ) { return $away_today->modify( sprintf( '%+d days', $days ) )->modify( $time )->getTimestamp(); };
$away_every = array_fill( 1, 7, array( array( 'start' => '09:00', 'end' => '12:00' ) ) );
/** The mentor's schedule as stored, with these days away; `$more` over it. */
$away_set = static function ( array $dates, array $more = array() ) use ( $away_every ) {
	$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $more + array( 'timezone' => 'Europe/Riga', 'weekly' => $away_every, 'blocked' => $dates );
};
/** The days away card alone, as the reader is shown it. */
$away_card = static function () use ( $mentor ) {
	return 1 === preg_match( '#<section class="wpcpm-days-away".*?</section>#s', drawing( 'render_mentor_availability', $mentor ), $card ) ? $card[0] : '';
};
/** The rows of the card's own list: each entry's days, and what is said under them. */
$away_rows = static function ( $html ) {
	preg_match_all( '#<h4 class="wpcpm-ui-list__name">([^<]*)</h4><span class="wpcpm-ui-list__facts">(.*?)</span></span>#s', $html, $rows, PREG_SET_ORDER );
	return array_map( static function ( $row ) { return array( html_entity_decode( $row[1], ENT_QUOTES ), html_entity_decode( strip_tags( $row[2] ), ENT_QUOTES ) ); }, $rows );
};
$GLOBALS['uid']             = 7;
WPCPM_Mentor_Calls::$calls  = array();
WPCPM_Mentor_Calls::$facts  = array();
WPCPM_Mentor_Calls::$reason = '';

$away_set( array() );
$card = $away_card();
ck( 'days away: a first and a last day with Add days away, in place of the lines of dates', array(
	false !== strpos( $card, '<h3 class="wpcpm-ui-h">Days away</h3>' ),
	1 === preg_match( '#<label[^>]*for="wpcpm-da-first">First day.*?<input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="wpcpm-da-first" name="first_day" required min="' . $away_on( 0 ) . '"#s', $card ),
	1 === preg_match( '#<label[^>]*for="wpcpm-da-last">Last day.*?<input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="wpcpm-da-last" name="last_day" min="' . $away_on( 0 ) . '"#s', $card ),
	false !== strpos( $card, 'Leave it empty for one day alone.' ),
	false !== strpos( $card, '>Add days away</button>' ),
	strpos( drawing( 'render_mentor_availability', $mentor ), 'Days off' ),
	strpos( drawing( 'render_mentor_availability', $mentor ), 'availability[blocked]' ),
), array( true, true, true, true, true, false, false ) );
WPCPM_Mentor_Places::$card = '<!-- places -->';
$places_after = array();
foreach ( array( true, false ) as $on_parts ) {
	if ( ! $on_parts ) { WPCPM_UI::leave(); }
	$places_after[] = substr( drawing( 'render_mentor_availability', $mentor ), -26 );
	if ( ! $on_parts ) { WPCPM_UI::enter( 'report-cards' ); }
}
WPCPM_Mentor_Places::$card = '';
ck( 'the card about the students a mentor can take stands after the days away, the last of the page, on the parts and off them', $places_after, array_fill( 0, 2, '</section><!-- places -->7' ) );
ck( 'days away: with none it says so, and posts its own action, nonce and mentor', array( false !== strpos( $card, '<p class="wpcpm-ui-list__empty">No days away are planned.</p>' ), form_contracts( $card ) ), array( true, array( array( 'action' => 'wpcpm_add_days_away', '_wpnonce' => 'nonce_wpcpm_add_days_away_7', 'mentor' => '7' ) ) ) );
ck( 'days away: the days are the mentor\'s own, and the card names their zone', substr_count( $card, 'Students cannot book a call on these days. The days are in your time zone, Europe / Riga.' ), 1 );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = array();
ck( 'days away: a mentor who never saved their hours has the site\'s zone, and it says so', substr_count( $away_card(), 'The days are in the site&#039;s time zone, UTC.' ), 1 );

// What was typed before there was a first and a last day, out of order and with past days among it.
$away_set( array_merge( $away_from( 6, 8 ), array( $away_on( -30 ), $away_on( 20 ) ), $away_from( -1, 2 ) ) );
$card = $away_card();
ck( 'days away: dates that follow each other are one entry, past ones are gone, one that runs keeps its first day', $away_rows( $card ), array(
	array( $away_says( -1 ) . ' to ' . $away_says( 2 ), 'On these days students read: Your mentor is away until ' . $away_says( 2 ) . '.' ),
	array( $away_says( 6 ) . ' to ' . $away_says( 8 ), 'On these days students read: Your mentor is away until ' . $away_says( 8 ) . '.' ),
	array( $away_says( 20 ), 'On this day students read: Your mentor is away until ' . $away_says( 20 ) . '.' ),
) );
preg_match_all( '#name="action" value="wpcpm_remove_days_away" /><input type="hidden" name="mentor" value="7" /><input type="hidden" name="first_day" value="([^"]+)" /><input type="hidden" name="last_day" value="([^"]+)" /><button[^>]*>Remove<span class="screen-reader-text">([^<]*)</span>#', $card, $removes, PREG_SET_ORDER );
ck( 'days away: each entry has its Remove, which posts that entry and names it to a screen reader', array_map( static function ( $one ) { return array( $one[1], $one[2], trim( $one[3], ' :' ) ); }, $removes ), array(
	array( $away_on( -1 ), $away_on( 2 ), $away_says( -1 ) . ' to ' . $away_says( 2 ) ),
	array( $away_on( 6 ), $away_on( 8 ), $away_says( 6 ) . ' to ' . $away_says( 8 ) ),
	array( $away_on( 20 ), $away_on( 20 ), $away_says( 20 ) ),
) );
ck( 'days away: with no call on them the card names none', strpos( $card, 'booked on' ), false );

// What each press says.
foreach ( array( 'added' => array( 'success', 'Days away added.' ), 'there' => array( 'info', 'These days are already in the list.' ), 'removed' => array( 'success', 'Days away removed.' ), 'gone' => array( 'info', 'Those days are not in the list any more.' ) ) as $code => $want ) {
	WPCPM_Flash::$status['days-away'] = $code;
	ck( 'days away: after the press, ' . $code, 1 === preg_match( '#<p class="wpcpm-dashboard__message wpcpm-dashboard__message--' . $want[0] . '[^>]*>' . preg_quote( $want[1], '#' ) . '</p>#', $away_card() ), true );
}

// Refused: at the box, with what was typed.
$refused = array( 'values' => array( 'first' => $away_on( 5 ), 'last' => $away_on( 4 ) ), 'problems' => array( 'wpcpm-da-last' => 'The last day cannot be before the first day.' ) );
WPCPM_Flash::$kept['days-away:7'] = $refused;
$card = $away_card();
ck( 'days away: a refused day is named at the top and at its box, and both boxes keep what was typed', array(
	false !== strpos( $card, '<h4 class="wpcpm-errors__title">Nothing was saved. One answer needs a change.</h4>' ),
	false !== strpos( $card, '<li><a href="#wpcpm-da-last">Last day</a>: The last day cannot be before the first day.</li>' ),
	1 === preg_match( '/id="wpcpm-da-last"[^>]* aria-invalid="true"/', $card ),
	false !== strpos( $card, '<p class="wpcpm-field__problem" id="wpcpm-da-last-problem">The last day cannot be before the first day.</p>' ),
	$box_holds( $card, 'wpcpm-da-first' ),
	$box_holds( $card, 'wpcpm-da-last' ),
), array( true, true, true, true, $away_on( 5 ), $away_on( 4 ) ) );
WPCPM_Flash::$kept['days-away:7'] = $refused;
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor availability: days away refused', drawing( 'render_mentor_availability', $mentor ), 'mentor/availability' ); }
WPCPM_Flash::$kept = array();

// The calls and sessions on those days. The second is on the day before by the site's clock and on the first day away by the mentor's.
$away_call = static function ( $days, $time, array $more = array() ) use ( $away_at ) {
	return $more + array( 'start' => $away_at( $days, $time ), 'end' => $away_at( $days, $time ) + 30 * MINUTE_IN_SECONDS, 'name' => 'Sam Example', 'topic' => '' );
};
$away_booked = static function ( array $facts ) {
	WPCPM_Mentor_Calls::$facts = $facts;
	WPCPM_Mentor_Calls::$calls = array_map( static function ( $id ) { return new WP_Post( $id ); }, array_keys( $facts ) );
};
$away_list = static function ( $html ) {
	$text = html_entity_decode( strip_tags( str_replace( array( '</p>', '</h4>', '</time>', '</span>', '</button>' ), '|', $html ) ), ENT_QUOTES );
	return array_values( array_filter( array_map( 'trim', explode( '|', $text ) ) ) );
};
$away_set( $away_from( 6, 8 ) );
$away_booked( array( 1 => $away_call( 5, '23:30' ), 2 => $away_call( 6, '00:15' ), 3 => $away_call( 9, '00:00' ) ) );
$card = $away_card();
$when = $away_today->modify( '+6 days' )->format( 'D, F j, Y' ) . ', 00:15';
ck( 'days away: a call booked on them is listed at once with its day, its time and who, on the mentor\'s calendar; the day before and after are not', array(
	substr_count( $card, '<p class="wpcpm-ui-intro"><strong>1 call is booked on these days.</strong> It stays until you cancel it.</p>' ),
	preg_match_all( '#<time datetime="' . preg_quote( gmdate( 'c', $away_at( 6, '00:15' ) ), '#' ) . '">' . preg_quote( $when, '#' ) . '</time>#', $card ),
	substr_count( $card, '<time ' ),
	1 === preg_match( '#</time></span><span class="wpcpm-ui-list__facts">.*?Sam Example#s', $card ),
), array( 1, 1, 1, true ) );
ck( 'days away: the call has its own way to cancel, which asks first, says who gets an email and promises no slot', array(
	array_values( array_filter( form_contracts( $card ), static function ( $form ) { return 'wpcpm_cancel_call' === $form['action']; } ) ),
	1 === preg_match( '#data-wpcpm-confirm="Cancel this call\?"[^>]*>Cancel the call<span class="screen-reader-text">[^<]*Sam Example, ' . preg_quote( $when, '#' ) . '</span></button>#', $card ),
	substr_count( $card, 'Who gets an email for 2.' ),
	substr_count( $card, 'The slot goes back' ),
), array( array( array( 'action' => 'wpcpm_cancel_call', '_wpnonce' => 'nonce_wpcpm_cancel_call_2', 'call' => '2' ) ), true, 1, 0 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor availability: days away with a call on them', drawing( 'render_mentor_availability', $mentor ), 'mentor/availability' ); }
ck( 'days away: on the Calls view too that call\'s Cancel promises no slot, and the others\' does', array( substr_count( drawing( 'render_mentor_calls', $mentor ), 'data-wpcpm-confirm="Cancel this call?"' ), substr_count( drawing( 'render_mentor_calls', $mentor ), 'data-wpcpm-confirm="Cancel this call? The slot goes back on the calendar."' ) ), array( 1, 2 ) );
$away_group = array( 'is_group' => true, 'capacity' => 6, 'attendees' => array( 12, 13 ), 'topic' => 'Example walkthrough' );
foreach ( array(
	'two calls'                 => array( $away_from( 6, 8 ), array( 1 => $away_call( 6, '10:00' ), 2 => $away_call( 7, '10:00' ) ), '2 calls are booked on these days. They stay until you cancel them.' ),
	'one session'               => array( $away_from( 6, 8 ), array( 1 => $away_call( 6, '10:00', $away_group ) ), '1 group session is booked on these days. It stays until you cancel it.' ),
	'a call and two sessions'   => array( $away_from( 6, 8 ), array( 1 => $away_call( 6, '10:00', $away_group ), 2 => $away_call( 7, '10:00' ), 3 => $away_call( 8, '10:00', $away_group ) ), '1 call and 2 group sessions are booked on these days. They stay until you cancel them.' ),
	'one call on one day'       => array( $away_from( 6, 6 ), array( 1 => $away_call( 6, '10:00' ) ), '1 call is booked on this day. It stays until you cancel it.' ),
	'two sessions on one day'   => array( $away_from( 6, 6 ), array( 1 => $away_call( 6, '10:00', $away_group ), 2 => $away_call( 6, '12:00', $away_group ) ), '2 group sessions are booked on this day. They stay until you cancel them.' ),
	'one of each on one day'    => array( $away_from( 6, 6 ), array( 1 => $away_call( 6, '10:00', $away_group ), 2 => $away_call( 6, '12:00' ) ), '1 call and 1 group session are booked on this day. They stay until you cancel them.' ),
) as $case => $one ) {
	$away_set( $one[0] );
	$away_booked( $one[1] );
	$card = $away_card();
	ck( 'days away: how many, with ' . $case, array( 1 === preg_match( '#<p class="wpcpm-ui-intro">(<strong>.*?)</p>#', $card, $said ) ? strip_tags( $said[1] ) : '', substr_count( $card, '<time ' ) ), array( $one[2], count( $one[1] ) ) );
}
$away_booked( array( 1 => $away_call( 6, '10:00', $away_group ) ) );
$card = $away_card();
ck( 'days away: a session is named by its topic with its places, and its Cancel is for everybody on it', array( false !== strpos( $card, 'Example walkthrough' ), false !== strpos( $card, '2 of 6 places taken' ), 1 === preg_match( '#data-wpcpm-confirm="Cancel this session for everybody on it\?"[^>]*>Cancel the session<#', $card ) ), array( true, true, true ) );
$away_set( array_merge( $away_from( 6, 8 ), array( $away_on( 20 ) ) ) );
$away_booked( array( 1 => $away_call( 6, '10:00' ), 2 => $away_call( 7, '10:00', $away_group ) ) );
WPCPM_Flash::$status['days-away'] = 'added';
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor availability: days away with a call and a session on them', drawing( 'render_mentor_availability', $mentor ), 'mentor/availability' ); }
$away_set( $away_from( 0, 2 ) );
$away_booked( array( 1 => array( 'start' => time() - 50 * MINUTE_IN_SECONDS, 'end' => time() - 20 * MINUTE_IN_SECONDS, 'name' => 'Sam Example', 'topic' => '' ) ) );
ck( 'days away: a call that is over is not among them', strpos( $away_card(), 'Sam Example' ), false );
WPCPM_Mentor_Calls::$can_cancel = false;
$away_booked( array( 1 => $away_call( 1, '10:00' ) ) );
ck( 'days away: no way to cancel for somebody who may not', array( false !== strpos( $away_card(), 'Sam Example' ), strpos( $away_card(), 'wpcpm_cancel_call' ) ), array( true, false ) );
WPCPM_Mentor_Calls::$can_cancel = true;
WPCPM_Mentor_Calls::$status     = 'cancelled-away';
WPCPM_Mentor_Calls::$message    = array( 'success', 'Example outcome of a cancel.' );
ck( 'days away: a call canceled from the list is answered on this card', substr_count( $away_card(), 'Example outcome of a cancel.' ), 1 );
WPCPM_Mentor_Calls::$status = '';

// An Administrator reads the same card about the mentor.
$GLOBALS['uid'] = 1;
$away_booked( array( 1 => $away_call( 1, '10:00' ), 2 => $away_call( 1, '11:00' ) ) );
$card = $away_card();
ck( 'days away: an Administrator reads them about the mentor', array(
	false !== strpos( $card, 'The days are in the mentor&#039;s time zone, Europe / Riga.' ),
	false !== strpos( $card, '<strong>2 calls are booked on these days.</strong> They stay until somebody cancels them.' ),
	preg_match( '/\b(you|your)\b/i', str_replace( 'students read: Your mentor is away until', '', strip_tags( $card ) ) ),
), array( true, true, 0 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'Mentor availability: days away, an Administrator', drawing( 'render_mentor_availability', $mentor ), 'mentor/availability' ); }
$away_booked( array( 1 => $away_call( 1, '10:00' ) ) );
ck( 'days away: and of one call', substr_count( $away_card(), '<strong>1 call is booked on these days.</strong> It stays until somebody cancels it.' ), 1 );
$GLOBALS['uid'] = 30;
$GLOBALS['users'][30] = new WP_User( 30, 'Robin Example' );
ck( 'days away: nobody else is shown the card', $away_card(), '' );
unset( $GLOBALS['users'][30] );
$GLOBALS['uid'] = 7;
$away_parts = $away_card();
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
ck( 'days away: off the parts the card is the same one', $away_card(), $away_parts );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );

/** What the student is told of the mentor's being away, a slash between its lines, and every quiet line the card says instead of times. */
$away_read = static function ( $manage = false ) use ( $student ) {
	$html = drawing( 'render_student', $student, $manage, '', false );
	preg_match_all( '#<p class="wpcpm-ui-list__empty">(.*?)</p>#', $html, $lines );
	return array(
		1 === preg_match( '#<div class="wpcpm-callout"><p class="wpcpm-calls__away">(.*?)</p></div>#', $html, $said ) ? html_entity_decode( str_replace( '</p><p class="wpcpm-calls__away">', ' / ', $said[1] ), ENT_QUOTES ) : '',
		array_values( array_diff( $lines[1], array( 'Nothing booked yet.' ) ) ),
		false !== strpos( $html, 'name="start"' ),
	);
};
$GLOBALS['uid'] = 12;
$away_booked( array() );
WPCPM_Mentor_Calls::$student_calls = array();
WPCPM_Mentor_Calls::$taken         = false;
$GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] = 'Asia/Kathmandu';
$away_set( $away_from( -1, 3 ) );
$next = ( new DateTimeImmutable( '@' . $away_at( 4, '09:00' ) ) )->setTimezone( new DateTimeZone( 'Asia/Kathmandu' ) )->format( 'D, F j, Y, H:i' );
ck( 'away now: the student reads until when, and the next free time on their own clock, above the calendar', $away_read(), array( 'Your mentor is away until ' . $away_says( 3 ) . '. The next free time is ' . $next . '.', array(), true ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: the mentor is away now', drawing( 'render_student', $student, false, '', false ), 'student/mentor' ); }
$GLOBALS['uid'] = 1;
ck( 'away now: an Administrator reads it about the mentor', $away_read( true )[0], 'The mentor is away until ' . $away_says( 3 ) . '. The next free time is ' . $next . '.' );
$GLOBALS['uid'] = 12;
WPCPM_Mentor_Calls::$reason = 'Example booking reason.';
ck( 'away now: a student who cannot book another call is not promised a time', $away_read(), array( 'Your mentor is away until ' . $away_says( 3 ) . '.', array( 'Example booking reason.' ), false ) );
WPCPM_Mentor_Calls::$finished = 'Example booking reason.';
ck( 'away now: a student who has finished is told nothing of it', $away_read(), array( '', array( 'Example booking reason.' ), false ) );
WPCPM_Mentor_Calls::$reason   = '';
WPCPM_Mentor_Calls::$finished = '';
$every_taken = 'Your mentor has availability set but nothing is open at the moment: every slot in the current window is taken. Check back in a few days.';
WPCPM_Mentor_Calls::$taken = true;
ck( 'away now, and the times after it are taken: until when, and that no other time is open, never that every one is taken', $away_read(), array( 'Your mentor is away until ' . $away_says( 3 ) . '.', array( 'No other time is open yet.' ), false ) );
$away_set( $away_from( -1, 27 ) );
ck( 'the same with one day left after it', $away_read(), array( 'Your mentor is away until ' . $away_says( 27 ) . '.', array( 'No other time is open yet.' ), false ) );
$away_set( $away_from( 3, 60 ) );
ck( 'away from the third day on, and the times before it are taken: from when until when, never that every one is taken', $away_read(), array( '', array( 'Your mentor is away from ' . $away_says( 3 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet.' ), false ) );
$GLOBALS['uid'] = 1;
ck( 'and an Administrator reads that about the mentor', $away_read( true ), array( '', array( 'The mentor is away from ' . $away_says( 3 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet.' ), false ) );
$GLOBALS['uid'] = 12;
$away_set( $away_from( 29, 60 ) );
ck( 'the times are taken, and the mentor is away only after the days that can be booked: that they are taken', $away_read(), array( '', array( $every_taken ), false ) );
$away_set( array() );
ck( 'the times are taken and nobody is away: as it says today', $away_read(), array( '', array( $every_taken ), false ) );
WPCPM_Mentor_Calls::$taken = false;
$away_set( $away_from( -1, 60 ) );
ck( 'away now over every day that could be booked: until when, and never that the times are taken', $away_read(), array( 'Your mentor is away until ' . $away_says( 60 ) . '.', array(), false ) );
$away_set( $away_from( 1, 60 ) );
ck( 'away from tomorrow over every day that could be booked: from when until when', $away_read(), array( '', array( 'Your mentor is away from ' . $away_says( 1 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet.' ), false ) );
$GLOBALS['uid'] = 1;
ck( 'and an Administrator reads it about the mentor', $away_read( true )[1], array( 'The mentor is away from ' . $away_says( 1 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet.' ) );
$GLOBALS['uid'] = 12;
$weekday   = (int) $away_today->format( 'N' );
$away_once = array( 'weekly' => array( $weekday => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ) );
$away_set( array( $away_on( 7 ) ), $away_once + array( 'horizon' => 7 ) );
ck( 'away on the one day that could be booked', $away_read(), array( '', array( 'Your mentor is away on ' . $away_says( 7 ) . '. No other time is open yet.' ), false ) );
$away_set( array_map( $away_on, array( 7, 14, 21, 28 ) ), $away_once );
ck( 'away on several days apart, and no other could be booked: each of them', $away_read(), array( '', array( 'Your mentor is away on these days: ' . implode( '; ', array_map( $away_says, array( 7, 14, 21, 28 ) ) ) . '. No other time is open yet.' ), false ) );
$away_set( array_merge( $away_from( 6, 8 ), $away_from( 20, 22 ), array( $away_on( 28 ) ) ), $away_once );
WPCPM_Mentor_Calls::$taken = true;
ck( 'the same with the times between them taken, and days that follow each other as one', $away_read(), array( '', array( 'Your mentor is away on these days: ' . $away_says( 6 ) . ' to ' . $away_says( 8 ) . '; ' . $away_says( 20 ) . ' to ' . $away_says( 22 ) . '; ' . $away_says( 28 ) . '. No other time is open yet.' ), false ) );
$GLOBALS['uid'] = 1;
ck( 'and an Administrator reads those about the mentor', 0 === strpos( $away_read( true )[1][0], 'The mentor is away on these days: ' . $away_says( 6 ) . ' to ' ), true );
$GLOBALS['uid']            = 12;
WPCPM_Mentor_Calls::$taken = false;
$away_set( array_map( $away_on, array( 0, 7, 14, 21, 28 ) ), $away_once );
// The student's zone is Kathmandu's: from 18:15 UTC their next day has begun, and a day already past is never named.
$away_ends = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Kathmandu' ) ) )->format( 'Y-m-d' ) > $away_on( 0 ) ? 1 : 0;
ck( 'away today and on the later days that could be booked: until when, and then the later days', $away_read(), array( 'Your mentor is away until ' . $away_says( $away_ends ) . '.', array( 'Your mentor is away on these days: ' . implode( '; ', array_map( $away_says, array( 7, 14, 21, 28 ) ) ) . '. No other time is open yet.' ), false ) );
$away_set( array_merge( $away_from( -1, 2 ), $away_from( 9, 60 ) ) );
WPCPM_Mentor_Calls::$taken = true;
ck( 'away now and again later, and the times between are taken: both', $away_read(), array( 'Your mentor is away until ' . $away_says( 2 ) . '.', array( 'Your mentor is away from ' . $away_says( 9 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet.' ), false ) );
WPCPM_Mentor_Calls::$taken = false;
$away_set( array(), array( 'weekly' => array( $weekday % 7 + 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ), 'horizon' => 1, 'lead_hours' => 48 ) );
ck( 'no time in the days that can be booked, none taken and nobody away: it does not say they are taken', $away_read(), array( '', array( 'Your mentor has availability set but nothing is open at the moment. Check back in a few days.' ), false ) );
$away_set( array( wp_date( 'Y-m-d', time(), new DateTimeZone( 'Pacific/Pago_Pago' ) ) ), array( 'timezone' => 'Pacific/Pago_Pago', 'horizon' => 1 ) );
$GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] = 'Pacific/Kiritimati';
WPCPM_Mentor_Calls::$taken = true;
ck( 'a student whose next day has begun is not told of a day already past', $away_read()[0], 'Your mentor is away until ' . wp_date( 'F j, Y', time(), new DateTimeZone( 'Pacific/Kiritimati' ) ) . '.' );
WPCPM_Mentor_Calls::$taken = false;

// The next free time by the student's clock on the last day the mentor is away, or before it: the one sentence would speak against the other.
$GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] = 'America/Los_Angeles';
$away_tokyo = new DateTimeImmutable( 'today', new DateTimeZone( 'Asia/Tokyo' ) );
$away_set( array_map( static function ( $days ) use ( $away_tokyo ) { return $away_tokyo->modify( '+' . $days . ' days' )->format( 'Y-m-d' ); }, range( 0, 2 ) ), array( 'timezone' => 'Asia/Tokyo' ) );
$next = $away_tokyo->modify( '+3 days 09:00' )->setTimezone( new DateTimeZone( 'America/Los_Angeles' ) );
ck( 'a student west of the mentor, whose next free time is on the last day away by their own clock: that time and no other day', array( $next->format( 'Y-m-d' ), $away_read() ), array( $away_tokyo->modify( '+2 days' )->format( 'Y-m-d' ), array( 'The next free time is ' . $next->format( 'D, F j, Y, H:i' ) . '.', array(), true ) ) );
$away_booked( array( 5 => $away_call( 1, '10:00' ) ) );
WPCPM_Mentor_Calls::$student_calls = array( new WP_Post( 5 ) );
ck( 'and with no word of the absence there is none of a call on it', $away_read()[0], 'The next free time is ' . $next->format( 'D, F j, Y, H:i' ) . '.' );
WPCPM_Mentor_Calls::$student_calls = array();
WPCPM_Mentor_Calls::$taken = true;
ck( 'with no free time there is nothing it speaks against, and they read until when', $away_read(), array( 'Your mentor is away until ' . $away_tokyo->modify( '+2 days' )->format( 'F j, Y' ) . '.', array( 'No other time is open yet.' ), false ) );
WPCPM_Mentor_Calls::$taken = false;
unset( $GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] );

// A call the student has booked on a day away: nothing is canceled by itself, so it is still booked, and they read so. Their clock is behind the mentor's.
$GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] = 'America/New_York';
$away_mine  = static function ( array $facts ) {
	WPCPM_Mentor_Calls::$facts         = $facts;
	WPCPM_Mentor_Calls::$student_calls = array_map( static function ( $id ) { return new WP_Post( $id ); }, array_keys( $facts ) );
};
$away_moment = static function ( $days, $time ) use ( $away_at ) { return wp_date( 'D, F j, Y, H:i', $away_at( $days, $time ), new DateTimeZone( 'America/New_York' ) ); };
$away_until  = 'Your mentor is away until ' . $away_says( 3 ) . '.';
$away_next   = $away_until . ' The next free time is ' . $away_moment( 4, '09:00' ) . '.';
$away_set( $away_from( -1, 3 ) );
$away_mine( array( 5 => $away_call( 2, '10:00' ) ) );
ck( 'away now with a call on one of the days: under the sentence, that it is still booked, with its day on the student\'s clock', $away_read(), array( $away_next . ' / Your call on ' . $away_moment( 2, '10:00' ) . ' is still booked.', array(), true ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: the mentor is away now, with a call booked', drawing( 'render_student', $student, false, '', false ), 'student/mentor' ); }
$GLOBALS['uid'] = 1;
ck( 'an Administrator reads it about the student', $away_read( true )[0], 'The mentor is away until ' . $away_says( 3 ) . '. The next free time is ' . $away_moment( 4, '09:00' ) . '. / The student\'s call on ' . $away_moment( 2, '10:00' ) . ' is still booked.' );
$GLOBALS['uid'] = 12;
WPCPM_Mentor_Calls::$reason = 'Example booking reason.';
ck( 'the same when they hold as many calls as they may', $away_read(), array( $away_until . ' / Your call on ' . $away_moment( 2, '10:00' ) . ' is still booked.', array( 'Example booking reason.' ), false ) );
WPCPM_Mentor_Calls::$reason = '';
$away_mine( array( 5 => $away_call( 1, '10:00' ), 6 => $away_call( 3, '23:00' ) ) );
ck( 'two calls on them: each', $away_read()[0], $away_next . ' / Your call on ' . $away_moment( 1, '10:00' ) . ' is still booked. Your call on ' . $away_moment( 3, '23:00' ) . ' is still booked.' );
$away_mine( array( 5 => $away_call( 4, '00:00' ), 6 => $away_call( 2, '10:00', array( 'mentor_id' => 8 ) ), 7 => array( 'start' => time() - 50 * MINUTE_IN_SECONDS, 'end' => time() - 20 * MINUTE_IN_SECONDS ) ) );
ck( 'nothing of a call on the day after by the mentor\'s clock, of one with another mentor, nor of one that is over', $away_read()[0], $away_next );
$away_set( $away_from( 3, 60 ) );
WPCPM_Mentor_Calls::$taken = true;
$away_mine( array( 5 => $away_call( 1, '10:00' ), 6 => $away_call( 5, '10:00' ) ) );
ck( 'away later: after the sentence that names the days, and only the call on them', $away_read(), array( '', array( 'Your mentor is away from ' . $away_says( 3 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet. Your call on ' . $away_moment( 5, '10:00' ) . ' is still booked.' ), false ) );
$away_set( array_merge( $away_from( -1, 2 ), $away_from( 9, 60 ) ) );
$away_mine( array( 5 => $away_call( 1, '10:00' ), 6 => $away_call( 9, '10:00' ) ) );
ck( 'away now and again later: each call with the days it is on, and once', $away_read(), array( 'Your mentor is away until ' . $away_says( 2 ) . '. / Your call on ' . $away_moment( 1, '10:00' ) . ' is still booked.', array( 'Your mentor is away from ' . $away_says( 9 ) . ' to ' . $away_says( 60 ) . '. No other time is open yet. Your call on ' . $away_moment( 9, '10:00' ) . ' is still booked.' ), false ) );
WPCPM_Mentor_Calls::$taken = false;
$away_mine( array() );
unset( $GLOBALS['umeta'][12][ WPCPM_Mentor_Availability::META_TIMEZONE ] );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$away_set( $away_from( -1, 60 ) );
$old = drawing( 'render_student', $student, false, '', false );
ck( 'off the parts the student reads the same', array( substr_count( $old, 'Your mentor is away until ' . $away_says( 60 ) . '.' ), substr_count( $old, 'is taken' ) ), array( 1, 0 ) );
$away_mine( array( 5 => $away_call( 2, '10:00' ) ) );
ck( 'and that their call is still booked', substr_count( drawing( 'render_student', $student, false, '', false ), '</p><p class="wpcpm-calls__away">Your call on ' ), 1 );
$away_set( $away_from( 1, 60 ) );
ck( 'there too when the mentor is away later', substr_count( drawing( 'render_student', $student, false, '', false ), ' No other time is open yet. Your call on ' ), 1 );
$away_mine( array() );
$GLOBALS['umeta'][7][ WPCPM_Mentor_Availability::META ] = $schedule;

echo $fail ? "$fail of $total checks failed\n" : "all passed ($total checks)\n";
exit( $fail ? 1 : 0 );
