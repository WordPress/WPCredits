<?php
/**
 * Student Report Card rows, their counts and links, and the unchanged source cards.
 *
 * Run: php bin/test-student-report-waiting.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', ABSPATH );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
const NOW = 1800000000;

$GLOBALS['opts'] = array( 'wpcpm_student_page_id' => 7 );
$GLOBALS['umeta'] = array();
$GLOBALS['uid'] = 20;
$GLOBALS['manage'] = false;
$GLOBALS['program'] = array();
$GLOBALS['mentor'] = new WP_User( 30 );
$GLOBALS['mentor_row'] = array( 'name' => 'Example Mentor' );
$GLOBALS['calls'] = array();
$GLOBALS['sessions'] = array();
$GLOBALS['joined'] = array();
$GLOBALS['slots'] = array( array( 'start' => NOW + 7200 ) );
$GLOBALS['site'] = false;
$GLOBALS['enrollments'] = array();
$GLOBALS['notice'] = '';
$GLOBALS['may_talk'] = false;
$GLOBALS['ticks_url'] = 'https://example.test/team/';
$GLOBALS['read_error'] = false;

class WP_User {
	public $ID, $display_name = 'Examplestudentwithaveryveryverylongnamex', $user_email = 'averyveryveryverylongmailboxname1234@example.org', $user_registered = '2027-01-15 09:00:00';
	public function __construct( $id = 0 ) { $this->ID = $id; }
}
class WP_Post {
	public $ID, $facts, $post_title, $post_date_gmt;
	public function __construct( $id, $start, $group = false ) { $this->ID = $id; $this->facts = array( 'start' => $start, 'end' => $start + 1800, 'is_group' => $group ); }
}
class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) { $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s, $domain = '' ) { return $s; }
function _n( $a, $b, $n, $domain = '' ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $domain = '' ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $domain = '' ) { return esc_html( $s ); }
function esc_textarea( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return sanitize_key( $s ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ $id ][ $k ] ?? ''; }
function get_current_user_id() { return $GLOBALS['uid']; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function current_user_can( $cap ) { return $GLOBALS['manage']; }
function user_can( $user, $cap ) { return 90 === $user->ID; }
function get_post_status( $id ) { return 'publish'; }
function get_permalink( $id ) { return 'https://example.test/student/'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function wp_nonce_field( $a, $name = '_wpnonce' ) { echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $a ) ) . '" />'; }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/student/" />'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function number_format_i18n( $n, $d = 0 ) { return (string) round( $n, $d ); }
function selected( $a, $b, $echo = true ) { $s = (string) $a === (string) $b ? ' selected="selected"' : ''; if ( $echo ) { echo $s; } return $s; }
function checked( $a, $b = true, $echo = true ) { $s = (string) $a === (string) $b ? ' checked="checked"' : ''; if ( $echo ) { echo $s; } return $s; }
function is_admin() { return false; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_unslash( $s ) { return $s; }

class WPCPM_Settings {
	public static function get_value( $k, $d = null ) { return 'student_checklist_enabled' === $k ? true : $d; }
	public static function get() { return array( 'feedback_table' => 'Example Feedback', 'reports_table' => 'Example Reports' ); }
}
class WPCPM_Roles { const CAP_MANAGE = 'wpcpm_manage_program'; }
class WPCPM_Students_Sync {
	const META_INSTITUTION = 'institution';
	const META_RECORD_ID = 'record_id';
	public static function get_program( $id ) { return $GLOBALS['program']; }
	public static function get_mentor( $id ) { return $GLOBALS['mentor_row']; }
}
class WPCPM_Mentors_Sync { public static function is_record_id( $id ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', $id ); } }
class WPCPM_Mentor_Calls {
	public static function mentor_for_student( $id ) { return $GLOBALS['mentor']; }
	public static function for_student( $id, $upcoming = true ) { return array_values( array_filter( $GLOBALS['calls'], static function ( $call ) use ( $upcoming ) { return ! $upcoming || $call->facts['start'] > NOW; } ) ); }
	public static function details( WP_Post $call ) { return $call->facts; }
	public static function format_range( $start, $end, DateTimeZone $zone ) { return ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $zone )->format( 'Y-m-d H:i' ) . ' to ' . ( new DateTimeImmutable( '@' . $end ) )->setTimezone( $zone )->format( 'H:i T' ); }
	public static function student_record( $id ) { return $GLOBALS['program']['record_id'] ?? ''; }
}
class WPCPM_Mentor_Availability {
	public static function slots( $id, $days = 0 ) { $GLOBALS['slots_id'] = $id; return $GLOBALS['slots']; }
	public static function viewer_timezone( $id ) { $GLOBALS['zone_id'] = $id; return new DateTimeZone( 'America/New_York' ); }
}
class WPCPM_Group_Sessions {
	const LIST_ID = 'wpcpm-sessions';
	public static function for_student( $id ) { return $GLOBALS['sessions']; }
	public static function has_joined( $call_id, $id ) { return in_array( $call_id, $GLOBALS['joined'], true ); }
	public static function to_join( array $sessions, int $id ): array { $GLOBALS['to_join_args'] = array( array_map( static function ( $session ) { return $session->ID; }, $sessions ), $id ); return $GLOBALS['to_join'] ?? array(); }
}
class WPCPM_Student_Flags {
	public static function student_notice( WP_User $student, $viewer, $now = 0 ) { $GLOBALS['notice_args'] = array( $student->ID, $viewer, $now ); return $GLOBALS['notice']; }
	public static function may_say_talked( $id ) { return $GLOBALS['may_talk']; }
	public static function said_for( $id ) { return (int) $id === (int) ( $GLOBALS['said_for'] ?? 0 ); }
}
class WPCPM_Sign_Ins { public static function has_signed_in( $id ) { return true; } }
class WPCPM_Start_Pages { public static function matcher_url() { return $GLOBALS['ticks_url']; } }
class WPCPM_People {
	const SOURCE_RECORD = 'record';
	public static function on_site() { return $GLOBALS['site']; }
	public static function enrollment( $key, $source ) { return $GLOBALS['enrollments'][ $key ] ?? null; }
	public static function enrollments_of( $id, $source = '' ) { return array_values( $GLOBALS['enrollments'] ); }
}
class WPCPM_Enrollments {
	public static function find_by_key( $key ) { return 0; }
	public static function get( $id ) { return null; }
}
class WPCPM_People_Keys { public static function is_enrollment_key( $key ) { return 0 === strpos( $key, 'enr' ); } }
class WPCPM_Flash {
	public static function take( $k ) { return ''; }
	public static function peek_kept( $k ) { return array( 'lasting' => false, 'values' => array(), 'problems' => array() ); }
}
class WPCPM_Airtable {
	public function __construct( $settings ) {}
	public function fetch_page( $table, $args = array() ) { return new WP_Error( 'unread', 'Example page could not be read.' ); }
	public function get_record( $table, $record ) { return new WP_Error( 'unread', 'Example record could not be read.' ); }
	public static function flatten( $v ) { return is_scalar( $v ) ? (string) $v : ''; }
}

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

require_once __DIR__ . '/stubs/compiled-seeds.php';
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );
foreach ( array( 'class-wpcpm-ui.php', 'class-wpcpm-report-card-frame.php', 'class-wpcpm-dashboard-card.php', 'modules/class-wpcpm-student-registration-form.php', 'modules/class-wpcpm-student-activity.php', 'modules/class-wpcpm-student-checklist.php', 'modules/class-wpcpm-student-feedback.php', 'modules/class-wpcpm-student-report-form.php', 'modules/class-wpcpm-students-dashboard.php' ) as $file ) { require_once ABSPATH . 'includes/' . $file; }

$fail = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) { ++$fail; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) { echo '       expected: ' . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n"; }
}
/** An absent new API is an assertion failure, so the whole table can run before implementation. */
function answer( $class, $method, ...$args ) { return method_exists( $class, $method ) ? $class::$method( ...$args ) : null; }
function rows( $student, $viewer, $manage = false ) { return answer( 'WPCPM_Students_Dashboard', 'waiting_items', $student, $viewer, $manage, NOW ) ?? array(); }
function titled( $rows, $title ) { return array_values( array_filter( $rows, static function ( $row ) use ( $title ) { return $title === $row['title']; } ) ); }
function draw( $class, $method, ...$args ) { ob_start(); $class::$method( ...$args ); return (string) ob_get_clean(); }
function waiting( $student ) { return answer( 'WPCPM_Student_Feedback', 'waiting_forms', $student, $GLOBALS['program'] ); }

$student = new WP_User( 20 );
$admin = new WP_User( 90 );
$GLOBALS['opts'][ WPCPM_Student_Checklist::OPT_ON_SINCE ] = strtotime( '2027-01-01 UTC' );
$GLOBALS['program'] = array( 'record_id' => 'recREPORTEXAMPLE1', 'program' => WPCPM_Program::STATUS_150H, 'profile' => 'https://example.org/Example', 'email' => $student->user_email );
$GLOBALS['umeta'][20][ WPCPM_Student_Feedback::META_RECORD ] = 'recFEEDBACKEXAM01';
$forms = WPCPM_Student_Feedback::forms();
$f1 = array();
foreach ( $forms['f1']['fields'] as $name => $spec ) { $f1[ $name ] = 'rating' === $spec['type'] ? '5' : ( 'select' === $spec['type'] ? $spec['choices'][0] : 'Example answer' ); }
$GLOBALS['opts'][ 'T_' . WPCPM_Student_Feedback::CACHE_PREFIX . md5( 'recFEEDBACKEXAM01' ) ] = $f1;
$GLOBALS['opts'][ 'T_' . WPCPM_Student_Report_Form::CACHE_PREFIX . md5( 'recREPORTEXAMPLE1' ) ] = array();
$checklist_html = WPCPM_Student_Checklist::render( $student, $student );
$feedback_html = draw( 'WPCPM_Student_Feedback', 'render', $student, $GLOBALS['program'] );
$hours_html = draw( 'WPCPM_Student_Report_Form', 'render_hours', $student, $GLOBALS['program'] );
/** The hours box without the line 1.123.160 adds under it, so the drawing pinned before it still pins the rest. */
function without_total_line( $html ) { return str_replace( ' Type your new total, not only this week&#039;s hours.</span>', '</span>', $html ); }
ck( 'unfinished checklist markup is unchanged', md5( $checklist_html ), 'afddea3a1c6ec9fae87ed0d57bbe009e' );
ck( 'Airtable feedback markup is unchanged', md5( $feedback_html ), 'caf09d34d20c83d59856e36b2d93f4ca' );
ck( 'Airtable hours markup is unchanged', md5( without_total_line( $hours_html ) ), 'c76ba8cd4788c6b7d771af124ce3484f' );
ck( 'the real checklist has six open items', substr_count( $checklist_html, 'is-todo' ), 6 );
ck( 'the actionable checklist count includes three ticks and the linked team', answer( 'WPCPM_Student_Checklist', 'open_count', $student ), 4 );
ck( 'the checklist summary is the existing sentence', answer( 'WPCPM_Student_Checklist', 'summary', $student ), '2 of 8 done. The site ticks what it can see; you tick the rest.' );
ck( 'the report has not started without either stamp', answer( 'WPCPM_Student_Checklist', 'report_started', 20 ), false );
ck( 'only the unlocked incomplete feedback form waits', waiting( $student ), array( array( 'key' => 'f2', 'title' => 'Half way' ) ) );
ck( 'feedback draws the unlocked form with a sendable control', array( false !== strpos( $feedback_html, 'id="wpcpm-feedback-f2"' ), false !== strpos( $feedback_html, 'value="f2"' ), strpos( $feedback_html, 'id="wpcpm-feedback-f3"' ) ), array( true, true, false ) );

$own_all = rows( $student, $student );
$own = array_slice( $own_all, 0, 4 );
ck( 'the four waiting rows are ordered', array_column( $own, 'title' ), array( 'Your first weeks', 'Half way', 'Start your report form', 'Book your first call' ) );
ck( 'the waiting counts', array_column( $own, 'count' ), array( 4, 1, 1, 1 ) );
ck( 'the waiting kinds and tags', array( array_column( $own, 'kind' ), array_column( $own, 'tag' ) ), array( array_fill( 0, 4, 'waits' ), array_fill( 0, 4, 'Pending' ) ) );
ck( 'the reasons reuse the checklist summary', array_column( $own, 'why' ), array( '2 of 8 done. The site ticks what it can see; you tick the rest.', 'Unlocked and not sent yet.', 'Nothing is saved in it yet.', 'Your mentor has open times on the calendar.' ) );
ck( 'the actions', array_column( $own, 'action' ), array( 'See the list', 'Open the form', 'Open the report form', 'Book a call' ) );
ck( 'each action opens its view and anchor', array_column( $own, 'href' ), array( 'https://example.test/student/#wpcpm-checklist', 'https://example.test/student/?wpcpm_view=report&wpcpm_page=feedback#wpcpm-feedback-f2', 'https://example.test/student/?wpcpm_view=report#wpcpm-report-form', 'https://example.test/student/?wpcpm_view=mentor#wpcpm-module-calls' ) );
ck( 'slots are read for the mentor ID', $GLOBALS['slots_id'] ?? null, 30 );
$counts = answer( 'WPCPM_Students_Dashboard', 'waiting_by_view', $student, $student, false ) ?? array();
ck( 'badges count the rows by their destination', array( $counts['overview'] ?? 0, $counts['report'] ?? 0, $counts['mentor'] ?? 0 ), array( 4, 2, 1 ) );
$GLOBALS['uid'] = 90;
$GLOBALS['manage'] = true;
$other = array_slice( rows( $student, $admin, true ), 0, 4 );
ck( 'an Administrator sees the same four rows', array_column( $other, 'title' ), array_column( $own, 'title' ) );
ck( 'another reader gets neutral tagged rows with no count', array( array_column( $other, 'kind' ), array_column( $other, 'tag' ), array_column( $other, 'count' ) ), array( array_fill( 0, 4, 'neutral' ), array_fill( 0, 4, 'With the student' ), array_fill( 0, 4, 0 ) ) );
ck( 'an Administrator link keeps the student', false !== strpos( $other[1]['href'] ?? '', 'wpcpm_student_view=20#wpcpm-feedback-f2' ), true );
$counts = answer( 'WPCPM_Students_Dashboard', 'waiting_by_view', $student, $admin, true );
ck( 'an Administrator gets no waiting count', null === $counts ? null : array_sum( $counts ), 0 );
$GLOBALS['uid'] = 20;
$GLOBALS['manage'] = false;

$GLOBALS['calls'] = array( new WP_Post( 3, NOW + 9000, true ), new WP_Post( 2, NOW + 10800 ), new WP_Post( 1, NOW + 7200 ) );
$booked = rows( $student, $student );
ck( 'a booked call removes the first-call row', titled( $booked, 'Book your first call' ), array() );
$next = titled( $booked, 'Next call' );
ck( 'only the first upcoming one-to-one call is listed', count( $next ), 1 );
ck( 'the next call uses the student calendar zone', $next[0]['why'] ?? null, WPCPM_Mentor_Calls::format_range( NOW + 7200, NOW + 9000, new DateTimeZone( 'America/New_York' ) ) );
ck( 'the calendar zone belongs to the student', $GLOBALS['zone_id'] ?? null, 20 );
ck( 'a next call is neutral with no tag or count', array( $next[0]['kind'] ?? null, $next[0]['tag'] ?? null, $next[0]['count'] ?? null, $next[0]['action'] ?? null ), array( 'neutral', '', 0, 'See the calls' ) );
$GLOBALS['sessions'] = array( new WP_Post( 3, NOW + 9000, true ), new WP_Post( 4, NOW + 14400, true ), new WP_Post( 5, NOW - 3600, true ) );
$GLOBALS['joined'] = array( 3, 5 );
$joined = titled( rows( $student, $student ), 'Group session' );
ck( 'only an upcoming joined session appears', count( $joined ), 1 );
ck( 'a session has the same date formatter and call link', array( $joined[0]['why'] ?? null, $joined[0]['href'] ?? null, $joined[0]['action'] ?? null ), array( WPCPM_Mentor_Calls::format_range( NOW + 9000, NOW + 10800, new DateTimeZone( 'America/New_York' ) ), 'https://example.test/student/?wpcpm_view=mentor#wpcpm-calls', 'See the calls' ) );
// A session of their mentor's they could still join (1.123.160): the module says which, the row says what and when.
$GLOBALS['to_join'] = array( array( 'id' => 4, 'name' => 'Example release cycle', 'start' => NOW + 14400, 'end' => NOW + 16200, 'series' => false ), array( 'id' => 7, 'name' => '', 'start' => NOW + 18000, 'end' => NOW + 19800, 'series' => true ) );
$unjoined = array_values( array_filter( rows( $student, $student ), static function ( $row ) { return 0 === strpos( $row['key'], 'join-' ); } ) );
ck( 'each session a student could join is a row, by its name', array_column( $unjoined, 'title' ), array( 'Group session to join: Example release cycle', 'Group session to join' ) );
ck( 'its day and time are in the student\'s zone, and a series says it is the next one they can join', array_column( $unjoined, 'why' ), array( WPCPM_Mentor_Calls::format_range( NOW + 14400, NOW + 16200, new DateTimeZone( 'America/New_York' ) ), 'A series. The next one you can join: ' . WPCPM_Mentor_Calls::format_range( NOW + 18000, NOW + 19800, new DateTimeZone( 'America/New_York' ) ) . '.' ) );
ck( 'it links to the list they join from', array( $unjoined[0]['href'] ?? null, $unjoined[0]['action'] ?? null ), array( 'https://example.test/student/?wpcpm_view=mentor#wpcpm-sessions', 'See the session' ) );
ck( 'it is good to know: neutral, with no tag and no count', array( $unjoined[0]['kind'] ?? null, $unjoined[0]['tag'] ?? null, $unjoined[0]['count'] ?? null ), array( 'neutral', '', 0 ) );
ck( 'the module is asked about the list the card read, for this student', $GLOBALS['to_join_args'] ?? null, array( array( 3, 4, 5 ), 20 ) );
$GLOBALS['to_join'] = array();
ck( 'a session the module does not offer makes no row', count( array_filter( rows( $student, $student ), static function ( $row ) { return 0 === strpos( $row['key'], 'join-' ); } ) ), 0 );
$GLOBALS['calls'] = array( new WP_Post( 6, NOW - 3600 ) );
ck( 'a past call does not become the next call or allow a first call', array( titled( rows( $student, $student ), 'Next call' ), titled( rows( $student, $student ), 'Book your first call' ) ), array( array(), array() ) );
$GLOBALS['calls'] = array();
$GLOBALS['sessions'] = array();
$GLOBALS['slots'] = array();
ck( 'no slots means no booking row', titled( rows( $student, $student ), 'Book your first call' ), array() );
$GLOBALS['mentor'] = null;
$GLOBALS['mentor_row'] = array();
$no_mentor = titled( rows( $student, $student ), 'No mentor yet' );
ck( 'no mentor: what comes next and whom to ask, with no promise of a mentor, and no action', array( $no_mentor[0]['why'] ?? null, $no_mentor[0]['action'] ?? null, $no_mentor[0]['href'] ?? null ), array( 'No mentor is assigned to you yet. If an Administrator assigns you one, you see who it is under My mentor. To ask about a mentor, write to education@wordpressfoundation.org.', '', '' ) );
$GLOBALS['mentor_row'] = array( 'name' => 'Example Mentor' );
ck( 'a cached mentor suppresses the no-mentor row', titled( rows( $student, $student ), 'No mentor yet' ), array() );

ck( 'an empty hours box on the first fixture counts as unlogged', answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ), true );
$GLOBALS['program']['program'] = WPCPM_Program::STATUS_50H;
$hours_empty = draw( 'WPCPM_Student_Report_Form', 'render_hours', $student, $GLOBALS['program'] );
ck( 'the hours box markup is unchanged', md5( without_total_line( $hours_empty ) ), 'c76ba8cd4788c6b7d771af124ce3484f' );
ck( 'empty hours on an hours track are unlogged', answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ), true );
$hours_row = titled( rows( $student, $student ), 'No hours logged yet' );
ck( 'the hours reminder is neutral and links to My program', array( $hours_row[0]['href'] ?? null, $hours_row[0]['action'] ?? null, $hours_row[0]['count'] ?? null, $hours_row[0]['tag'] ?? null ), array( 'https://example.test/student/?wpcpm_view=program#wpcpm-module-course', 'Log your hours', 0, '' ) );
foreach ( array( '0' => true, '12.5' => false ) as $hours => $unlogged ) {
	$GLOBALS['opts'][ 'T_' . WPCPM_Student_Report_Form::CACHE_PREFIX . md5( 'recREPORTEXAMPLE1' ) ] = array( 'Hours' => (string) $hours );
	ck( 'hours value ' . $hours, answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ), $unlogged );
}
unset( $GLOBALS['opts'][ 'T_' . WPCPM_Student_Report_Form::CACHE_PREFIX . md5( 'recREPORTEXAMPLE1' ) ] );
ck( 'unreadable hours do not claim nothing was logged', answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ), false );
ck( 'unreadable hours draw no box', draw( 'WPCPM_Student_Report_Form', 'render_hours', $student, $GLOBALS['program'] ), '' );
unset( $GLOBALS['opts'][ 'T_' . WPCPM_Student_Feedback::CACHE_PREFIX . md5( 'recFEEDBACKEXAM01' ) ] );
ck( 'unreadable feedback produces no waiting form', waiting( $student ), array() );
$GLOBALS['umeta'][20] = array();
ck( 'a missing feedback record produces no waiting form', waiting( $student ), array() );

$GLOBALS['site'] = true;
$GLOBALS['program'] = array( 'record_id' => 'enrEXAMPLE0000020', 'program' => WPCPM_Program::STATUS_150H );
$GLOBALS['enrollments']['enrEXAMPLE0000020'] = array( 'key' => 'enrEXAMPLE0000020', 'user_id' => 20, 'track' => '50h', 'state' => 'enrolled', 'feedback' => array( 'f1' => array( 'answers' => $f1 ) ), 'answers' => array(), 'hours' => '' );
$site_feedback = draw( 'WPCPM_Student_Feedback', 'render', $student, $GLOBALS['program'] );
ck( 'site feedback markup is unchanged', md5( $site_feedback ), 'caf09d34d20c83d59856e36b2d93f4ca' );
ck( 'site feedback follows the drawn enrollment', waiting( $student ), array( array( 'key' => 'f2', 'title' => 'Half way' ) ) );
ck( 'site feedback draws the unlocked form with a sendable control', array( false !== strpos( $site_feedback, 'id="wpcpm-feedback-f2"' ), false !== strpos( $site_feedback, 'value="f2"' ), strpos( $site_feedback, 'id="wpcpm-feedback-f3"' ) ), array( true, true, false ) );
ck( 'site hours read the enrollment track and values', answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ), true );
ck( 'site hours markup is unchanged', md5( without_total_line( draw( 'WPCPM_Student_Report_Form', 'render_hours', $student, $GLOBALS['program'] ) ) ), 'c76ba8cd4788c6b7d771af124ce3484f' );
$GLOBALS['enrollments']['enrEXAMPLE0000020']['hours'] = '9';
ck( 'site hours with a saved value do not show a reminder', answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ), false );
$GLOBALS['enrollments'] = array();
ck( 'a missing site enrollment has no waiting forms or hours', array( waiting( $student ), answer( 'WPCPM_Student_Report_Form', 'hours_unlogged', $student, $GLOBALS['program'] ) ), array( array(), false ) );

foreach ( array( WPCPM_Student_Activity::META_REPORT, WPCPM_Student_Activity::META_EDITED ) as $stamp ) {
	$GLOBALS['umeta'][20] = array( $stamp => NOW );
	ck( $stamp . ' starts the report', answer( 'WPCPM_Student_Checklist', 'report_started', 20 ), true );
	ck( $stamp . ' removes the report row', titled( rows( $student, $student ), 'Start your report form' ), array() );
}
// Nothing comes next for a student whose work is finished or whose enrollment ended, so neither row waits for them (1.123.184).
$GLOBALS['umeta'][20] = array();
$was_here = array( $GLOBALS['program'], $GLOBALS['slots'], $GLOBALS['calls'], $GLOBALS['mentor'] );
$GLOBALS['mentor'] = new WP_User( 30 );
$GLOBALS['slots'] = array( array( 'start' => NOW + 86400 ) );
$GLOBALS['calls'] = array();
$asks = static function ( $status ) use ( $student ) { $GLOBALS['program']['status'] = $status; $rows = rows( $student, $student ); return array_map( static function ( $title ) use ( $rows ) { return count( titled( $rows, $title ) ); }, array( 'Start your report form', 'Book your first call' ) ); };
ck( 'a student on a track is asked to start the report form and to book a first call', $asks( WPCPM_Program::STATUS_150H ), array( 1, 1 ) );
ck( 'one who graduated or left the program is asked for neither', array_map( $asks, array( 'Graduate', 'Dropped out', 'Not moving forward', 'Fail' ) ), array_fill( 0, 4, array( 0, 0 ) ) );
ck( 'one who waits for graduation with nothing saved is still asked for the report form, which the certificate code needs', $asks( WPCPM_Program::STATUS_PENDING ), array( 1, 0 ) );
list( $GLOBALS['program'], $GLOBALS['slots'], $GLOBALS['calls'], $GLOBALS['mentor'] ) = $was_here;
$GLOBALS['program'] = array();
$GLOBALS['umeta'][20] = array();
ck( 'no program has no report row', titled( rows( $student, $student ), 'Start your report form' ), array() );
$GLOBALS['umeta'][20][ WPCPM_Student_Checklist::META_TICKS ] = array( 'slack', 'channel', 'learn' );
ck( 'the linked team remains actionable', answer( 'WPCPM_Student_Checklist', 'open_count', $student ), 1 );
$GLOBALS['ticks_url'] = '';
ck( 'a team without a link does not count', answer( 'WPCPM_Student_Checklist', 'open_count', $student ), 0 );
ck( 'a checklist with no actionable items has no row', titled( rows( $student, $student ), 'Your first weeks' ), array() );
$GLOBALS['program'] = array( 'profile' => 'https://example.org/Example', 'team' => 'Example Team' );
$GLOBALS['umeta'][20][ WPCPM_Student_Activity::META_REPORT ] = NOW;
$GLOBALS['calls'] = array( new WP_Post( 6, NOW - 3600 ) );
ck( 'a completed checklist keeps its summary', answer( 'WPCPM_Student_Checklist', 'summary', $student ), 'All done. You have everything on the list.' );
ck( 'completed checklist markup is unchanged', md5( WPCPM_Student_Checklist::render( $student, $student ) ), '3ab37153a26e7f3946ce3115e0374b7b' );

$GLOBALS['notice'] = '<div class="wpcpm-quiet__notice"><p>Example notice.</p></div>';
ck( 'the notice waits for its student', answer( 'WPCPM_Students_Dashboard', 'notice_lead', $student, $student, NOW ), array( 'markup' => $GLOBALS['notice'], 'waits' => true ) );
ck( 'the notice receives the student, reader and clock', $GLOBALS['notice_args'] ?? null, array( 20, 20, NOW ) );
ck( 'the notice is neutral for a reader who cannot say talked', answer( 'WPCPM_Students_Dashboard', 'notice_lead', $student, $admin, NOW ), array( 'markup' => $GLOBALS['notice'], 'waits' => false ) );
$GLOBALS['may_talk'] = true;
ck( 'the notice waits for a reader who can say talked', answer( 'WPCPM_Students_Dashboard', 'notice_lead', $student, $admin, NOW ), array( 'markup' => $GLOBALS['notice'], 'waits' => true ) );
$counts = answer( 'WPCPM_Students_Dashboard', 'waiting_by_view', $student, $admin, true ) ?? array();
ck( 'an actionable notice adds one Overview count', $counts['overview'] ?? 0, 1 );
// Right after "We've already talked" the notice is its confirmation: it is shown, and nothing waits.
$GLOBALS['notice']   = '<div class="wpcpm-quiet__said"><p>Noted. Example Student is off the list until they go quiet again.</p></div>';
$GLOBALS['said_for'] = 20;
ck( 'the confirmation after "We\'ve already talked" is shown and waits for nobody', array( answer( 'WPCPM_Students_Dashboard', 'notice_lead', $student, $student, NOW ), answer( 'WPCPM_Students_Dashboard', 'notice_lead', $student, $admin, NOW ) ), array( array( 'markup' => $GLOBALS['notice'], 'waits' => false ), array( 'markup' => $GLOBALS['notice'], 'waits' => false ) ) );
$GLOBALS['said_for'] = 0;
$GLOBALS['notice'] = '';
ck( 'an absent notice never waits', answer( 'WPCPM_Students_Dashboard', 'notice_lead', $student, $student, NOW ), array( 'markup' => '', 'waits' => false ) );

// The certificate code (1.123.160): a row on Overview says that it is there and opens it, and never prints it. The code
// is an invented one, and the real class that gives it out is bin/test-certificate-codes.php's.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
class WPCPM_Certificate_Codes {
	public static function for_enrollment( array $enrollment, $viewer = null ) { return $GLOBALS['codes'][ $enrollment['key'] ] ?? ''; }
}
$GLOBALS['codes'] = array();
add_filter(
	'wpcpm_report_form_fields',
	static function ( $fields, $track ) {
		if ( in_array( $track, array( 'with-code', 'with-code-too' ), true ) ) {
			$fields = array(
				'Slack Name'                 => array( 'label' => 'Your Slack name', 'type' => 'text', 'group' => 'wrapup' ),
				'Certificate code (Example)' => array( 'label' => 'Certificate code', 'type' => 'text', 'group' => 'wrapup', 'read_only' => true ),
			);
		}
		return $fields;
	},
	99,
	2
);
$code_row  = 'wpcpm-report-' . WPCPM_Student_Report_Form::key( 'Certificate code (Example)' );
$code_kept = array( $GLOBALS['program'], $GLOBALS['enrollments'], $GLOBALS['site'] );
$code_was  = static function ( $key, $track, $state ) { return array( 'key' => $key, 'user_id' => 20, 'track' => $track, 'state' => $state, 'closed_from' => 'enrolled', 'feedback' => array(), 'answers' => array(), 'hours' => '150' ); };

$GLOBALS['site']        = true;
$GLOBALS['program']     = array( 'record_id' => 'enrEXAMPLE0000021' ) + $GLOBALS['program'];
$GLOBALS['enrollments'] = array( 'enrEXAMPLE0000021' => $code_was( 'enrEXAMPLE0000021', 'with-code', 'graduated' ) );
ck( 'a student without a code has no row for it', titled( rows( $student, $student ), 'Your certificate code is ready' ), array() );
$GLOBALS['codes'] = array( 'enrEXAMPLE0000021' => 'EXAMPLE-INVENTED-1' );
$code_is          = titled( rows( $student, $student ), 'Your certificate code is ready' );
ck( 'a student with a code has one, which opens the code in Report form: the view, and the row the code stands in', array( count( $code_is ), $code_is[0]['href'] ?? null, $code_is[0]['action'] ?? null ), array( 1, 'https://example.test/student/?wpcpm_view=report#' . $code_row, 'See the code' ) );
ck( 'it is good to know and waits for nobody', array( $code_is[0]['kind'] ?? null, $code_is[0]['tag'] ?? null, $code_is[0]['count'] ?? null ), array( 'neutral', '', 0 ) );
ck( 'and the code itself is nowhere in the rows', array( count( $code_is ), strpos( serialize( rows( $student, $student ) ) . WPCPM_Report_Card_Frame::groups( 'student', $code_is ), 'EXAMPLE-INVENTED-1' ) ), array( 1, false ) );
$GLOBALS['uid']    = 90;
$GLOBALS['manage'] = true;
ck( 'an Administrator\'s row opens that student\'s', titled( rows( $student, $admin, true ), 'Your certificate code is ready' )[0]['href'] ?? null, 'https://example.test/student/?wpcpm_view=report&wpcpm_student_view=20#' . $code_row );
$GLOBALS['uid']    = 20;
$GLOBALS['manage'] = false;

// A student who earned a code and is on another track now: the code stands on the earlier track's form.
$GLOBALS['program']     = array( 'record_id' => 'enrEXAMPLE0000022' ) + $GLOBALS['program'];
$GLOBALS['enrollments'] = array( 'enrEXAMPLE0000022' => $code_was( 'enrEXAMPLE0000022', 'with-code-too', 'enrolled' ) ) + $GLOBALS['enrollments'];
ck( 'a code of an earlier track opens that track\'s form', array_column( titled( rows( $student, $student ), 'Your certificate code is ready' ), 'href' ), array( 'https://example.test/student/?wpcpm_view=report&wpcpm_enrollment=enrEXAMPLE0000021#' . $code_row ) );
$GLOBALS['codes']['enrEXAMPLE0000022'] = 'EXAMPLE-INVENTED-2';
ck( 'with a code on both, one row, for the track the card draws', array_column( titled( rows( $student, $student ), 'Your certificate code is ready' ), 'href' ), array( 'https://example.test/student/?wpcpm_view=report#' . $code_row ) );

$GLOBALS['program']     = array( 'record_id' => 'enrEXAMPLE0000023' ) + $GLOBALS['program'];
$GLOBALS['enrollments'] = array( 'enrEXAMPLE0000023' => $code_was( 'enrEXAMPLE0000023', 'without-code', 'graduated' ) );
$GLOBALS['codes']       = array( 'enrEXAMPLE0000023' => 'EXAMPLE-INVENTED-3' );
ck( 'a code whose track\'s form has no place for it has no row: there would be nothing to open', titled( rows( $student, $student ), 'Your certificate code is ready' ), array() );
list( $GLOBALS['program'], $GLOBALS['enrollments'], $GLOBALS['site'] ) = $code_kept;
$GLOBALS['codes'] = array();

// News belongs to the reader's own card and never to its waiting counts.
$news_owner = $student;
$news_admin = $admin;
$news_now = time();
$GLOBALS['uid'] = 20;
$GLOBALS['manage'] = false;
$news_read = static function ( $viewer, $manage = false ) use ( $news_owner, $news_now ) { return news_only( WPCPM_Students_Dashboard::waiting_items( $news_owner, $viewer, $manage, $news_now ) ); };

$news_counts = WPCPM_Students_Dashboard::waiting_by_view( $news_owner, $news_owner, false );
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
	ck( $type . ' news opens its view and anchor', array( $recent[0]['card'] ?? null, $recent[0]['action'] ?? null, $recent[0]['href'] ?? null ), array( $card, $action, WPCPM_Students_Dashboard::view_card_url( $card ) ) );
	$why = 'event' === $type ? WPCPM_Mentor_Calls::format_range( $news_now + 7200, $news_now + 10800, WPCPM_Mentor_Availability::viewer_timezone( 20 ) ) : '';
	ck( $type . ' news uses the listed date or no reason', $recent[0]['why'] ?? null, $why );
	ck( $type . ' published forty days ago is absent', array( count( $news ), in_array( 'New ' . $type . ': Example ' . $type . ' 40', array_column( $news, 'title' ), true ) ), array( 4, false ) );
	ck( $type . ' published exactly thirty days ago is news', in_array( 'New ' . $type . ': Example ' . $type . ' 30', array_column( $news, 'title' ), true ), true );
}
$news_rows = WPCPM_Students_Dashboard::waiting_items( $news_owner, $news_owner, false, $news_now );
ck( 'news follows all tagged and neutral rows', array( count( $news ), array_column( array_slice( $news_rows, -4 ), 'kind' ) ), array( 4, array( 'news', 'news', 'news', 'news' ) ) );
ck( 'events are selected for the reader', $GLOBALS['events_reader'] ?? null, 20 );
ck( 'offers are selected for the card audience and reader', $GLOBALS['offers_reader'] ?? null, array( 'students', 20 ) );

ck( 'news rows leave every waiting badge unchanged', array( count( $news ), WPCPM_Students_Dashboard::waiting_by_view( $news_owner, $news_owner, false ) ), array( 4, $news_counts ) );
$GLOBALS['uid'] = 90;
$GLOBALS['manage'] = true;
ck( 'an Administrator viewing another card sees no news', array( count( $news ), $news_read( $news_admin, true ) ), array( 4, array() ) );
$GLOBALS['uid'] = 20;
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
	$news_html = WPCPM_Report_Card_Frame::groups( 'student', $news );
	wpcpm_layout_keep( 'Student news rows, long', '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--overview">' . $news_html . '</div>', 'student' );
}
$GLOBALS['news_events'] = array();
$GLOBALS['news_offers'] = array();

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Student waiting rows, long', '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--overview">' . WPCPM_Report_Card_Frame::groups( 'student', $own ) . '</div>', 'student' );
	wpcpm_layout_keep( 'Student neutral rows, Administrator', '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--overview">' . WPCPM_Report_Card_Frame::groups( 'student', array_merge( $other, $next, $joined, $no_mentor, $hours_row ) ) . '</div>', 'student' );
}
echo $fail ? "$fail of $total checks failed\n" : "all passed ($total checks)\n";
exit( $fail ? 1 : 0 );
