<?php
/**
 * The Student Report Card's view addresses, access and AI Mentor visibility.
 *
 * Old calendar addresses open My mentor, an explicit view wins, and a view the
 * reader cannot open falls back to the Overview. Links keep their arguments and
 * anchors without drawing a card. Student selection uses the card's own gate.
 * The AI Mentor's visibility question follows the renderer without building it.
 *
 * Run: php bin/test-student-report-views.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['opts']       = array( 'wpcpm_student_page_id' => 7 );
$GLOBALS['manage']     = false;
$GLOBALS['uid']        = 12;
$GLOBALS['users']      = array();
$GLOBALS['umeta']      = array();
$GLOBALS['programs']   = array();
$GLOBALS['events']     = true;
$GLOBALS['community']  = false;
$GLOBALS['tools']      = true;
$GLOBALS['settings']   = array( 'tutor_open' => 'listed', 'tutor_accounts' => 'example-student' );
$GLOBALS['provider']   = 'ready';
$GLOBALS['kept']       = 0;
$GLOBALS['records']    = array( 12 => 'recExample0000001' );
$GLOBALS['probes']     = array();
$GLOBALS['built']      = array();
$GLOBALS['lookups']    = array();
$GLOBALS['gate_on']    = false;
$GLOBALS['gate_cards'] = array();
$GLOBALS['gates']      = array();

class WP_User {
	public $ID, $display_name, $user_login, $roles;
	public function __construct( $id = 0, $login = '', $roles = array() ) {
		$this->ID = $id;
		$this->user_login = $login;
		$this->display_name = 'Example Student';
		$this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Error {
	public function __construct( $code = '', $message = '' ) {}
}
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function __( $s, $d = null ) { return $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function get_post_status( $id ) { return 7 === (int) $id ? 'publish' : 'draft'; }
function get_permalink( $id ) { return 'https://example.test/student-dashboard/'; }
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function current_user_can( $cap ) { return WPCPM_Roles::CAP_MANAGE === $cap && $GLOBALS['manage']; }
// The accounts that manage the program, by ID: none until a check names one.
$GLOBALS['managers'] = array();
function user_can( $user, $cap ) { return WPCPM_Roles::CAP_MANAGE === $cap && $user instanceof WP_User && in_array( $user->ID, $GLOBALS['managers'], true ); }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return get_userdata( $GLOBALS['uid'] ) ?: new WP_User(); }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_by( $field, $id ) { $GLOBALS['lookups'][] = $id; return get_userdata( $id ); }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ $id ][ $key ] ?? ''; }
function get_users( $args = array() ) {
	return array_values( array_filter( $GLOBALS['users'], function ( $user ) {
		return in_array( WPCPM_Roles::ROLE_STUDENT, $user->roles, true );
	} ) );
}

// WordPress puts new query values in as given, and re-encodes values already in the URL.
function add_query_arg( ...$args ) {
	$set = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url = (string) ( is_array( $args[0] ) ? $args[1] : $args[2] );
	$fragment = '';
	if ( false !== ( $hash = strpos( $url, '#' ) ) ) {
		$fragment = substr( $url, $hash );
		$url = substr( $url, 0, $hash );
	}
	$query = array();
	if ( false !== ( $mark = strpos( $url, '?' ) ) ) {
		parse_str( substr( $url, $mark + 1 ), $query );
		$query = array_map( function ( $value ) { return urlencode( (string) $value ); }, $query );
		$url = substr( $url, 0, $mark );
	}
	foreach ( $set as $key => $value ) {
		$query[ $key ] = $value;
	}
	$pairs = array();
	foreach ( $query as $key => $value ) {
		$pairs[] = $key . '=' . $value;
	}
	return $url . ( $pairs ? '?' . implode( '&', $pairs ) : '' ) . $fragment;
}

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage';
	const ROLE_STUDENT = 'wpcpm_student';
	public static function resolve_user( $user = null ) {
		return $user instanceof WP_User ? $user : ( null === $user ? wp_get_current_user() : get_userdata( $user ) );
	}
	public static function user_has_role( $user, $role ) { return in_array( $role, $user->roles, true ); }
}
class WPCPM_Students_Sync {
	const META_RECORD_ID = 'wpcpm_student_record';
	public static function get_program( $id ) { $GLOBALS['probes'][] = 'program'; return $GLOBALS['programs'][ $id ] ?? array(); }
}
class WPCPM_People_Gates {
	public static function decides( $gate ) { return $GLOBALS['gate_on']; }
	public static function student( $gate, $user = null ) {
		$GLOBALS['gates'][] = array( $gate, $user->ID );
		return in_array( $user->ID, $GLOBALS['gate_cards'], true );
	}
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY = 'wpcpm_day';
}
class WPCPM_Sponsor_Event_List {
	const BACK_STUDENT = 'student';
	public static function shows( WP_User $viewer ): bool { $GLOBALS['probes'][] = 'events:' . $viewer->ID; return $GLOBALS['events']; }
	public static function render( $viewer, $back ) { echo '<section id="wpcpm-sevents">offered to ' . (int) $viewer->ID . ', back to ' . $back . '</section>'; }
}
// The community events, off as they are on a new site; what the class itself answers is in test-community-events-view.php.
class WPCPM_Community_Events_View {
	public static function shows( WP_User $student, WP_User $viewer, bool $can_manage ): bool { return $GLOBALS['community'] && ( $can_manage || $student->ID === $viewer->ID ); }
	public static function lede(): string { return 'COMMUNITY LEDE'; }
	public static function page( WP_User $student, WP_User $viewer, bool $can_manage ): string { return '<div>community for ' . $viewer->ID . ' on the card of ' . $student->ID . '</div>'; }
}
class WPCPM_Report_Card_Frame {
	public static function head( array $args ): string { return '<header>' . $args['title_html'] . '|' . $args['lede'] . '</header>'; }
}
class WPCPM_Sponsor_Tools {
	const AUDIENCE_STUDENTS = 'students';
	public static function enabled( $audience ) { $GLOBALS['probes'][] = 'tools:' . $audience; return $GLOBALS['tools']; }
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { $GLOBALS['probes'][] = 'record'; return $GLOBALS['records'][ $id ] ?? ''; }
}
class WPCPM_Settings {
	public static function get() { $GLOBALS['probes'][] = 'listed'; return $GLOBALS['settings']; }
}
class WPCPM_Handbook_Answer {
	public static function provider_state() { $GLOBALS['probes'][] = 'provider'; return $GLOBALS['provider']; }
}
class WPCPM_Tutor_Store {
	const KEEP_DAYS = 90;
	public static function count_since( $id, $days ) { $GLOBALS['probes'][] = array( 'count', $id, $days ); return $GLOBALS['kept']; }
}
class WPCPM_Tutor_Card {
	public static function panel( WP_User $student, bool $administrator = false ): string { $GLOBALS['built'][] = 'panel'; return $administrator ? 'Example panel of ' . $student->ID . ' as an Administrator' : 'Example panel'; }
	public static function count_line( WP_User $student, int $kept ): string { $GLOBALS['built'][] = 'count'; return 'Example count ' . $kept; }
}

require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-answer-links.php';
require WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor.php';

$failed = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	++$GLOBALS['total'];
	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}
	++$GLOBALS['failed'];
	echo "FAIL $label\n     expected: " . var_export( $expected, true ) . "\n     actual:   " . var_export( $actual, true ) . "\n";
}
// A missing interface is an ordinary failed check, so the whole table runs on the old code.
function dashboard( $method, ...$args ) {
	return is_callable( array( 'WPCPM_Students_Dashboard', $method ) ) ? WPCPM_Students_Dashboard::$method( ...$args ) : null;
}
function parsed( $url ) {
	$query = array();
	parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );
	return array( $query, (string) parse_url( (string) $url, PHP_URL_FRAGMENT ) );
}
function booted( $value ) {
	$property = new ReflectionProperty( 'WPCPM_Tutor', 'booted' );
	if ( PHP_VERSION_ID < 80100 ) {
		$property->setAccessible( true );
	}
	$property->setValue( null, $value );
}

$student = new WP_User( 12, 'example-student', array( WPCPM_Roles::ROLE_STUDENT ) );
$admin = new WP_User( 99, 'example-administrator' );
$other = new WP_User( 13, 'example-other-student', array( WPCPM_Roles::ROLE_STUDENT ) );
$GLOBALS['users'] = array( 12 => $student, 13 => $other, 99 => $admin );
$GLOBALS['programs'][12] = array( 'status' => 'Example program' );
$page = 'https://example.test/student-dashboard/';

$constants = array(
	'VIEW_ARG' => 'wpcpm_view', 'VIEW_OVERVIEW' => 'overview', 'VIEW_PROGRAM' => 'program',
	'VIEW_REPORT' => 'report', 'VIEW_MENTOR' => 'mentor', 'VIEW_AI_MENTOR' => 'ai-mentor',
	'VIEW_EVENTS' => 'events', 'VIEW_TOOLS' => 'tools', 'VIEW_GUIDE' => 'guide',
	'VIEW_UPDATES' => 'updates', 'FRAME_PAGE' => 'student', 'STUDENT_ARG' => 'wpcpm_student_view',
);
foreach ( $constants as $name => $value ) {
	$key = 'WPCPM_Students_Dashboard::' . $name;
	ck( "constant $name", defined( $key ) ? constant( $key ) : null, $value );
}
$cards = array(
	'program' => array( 'module-course' ),
	'report' => array( 'report-form', 'module-forms', 'feedback' ),
	'mentor' => array( 'calls', 'module-calls' ),
	'ai-mentor' => array( 'tutor', 'module-tutor' ),
	'events' => array( 'sevents' ),
	'tools' => array( 'tools', 'module-tools' ),
);
ck( 'the card map keeps its order', defined( 'WPCPM_Students_Dashboard::VIEW_CARDS' ) ? WPCPM_Students_Dashboard::VIEW_CARDS : null, $cards );
ck( 'the Overview is the bare page', dashboard( 'view_url' ), $page );
foreach ( $cards as $view => $anchors ) {
	ck( "view $view names itself", dashboard( 'view_url', $view ), $page . '?wpcpm_view=' . $view );
	foreach ( $anchors as $anchor ) {
		ck( "card $anchor belongs to $view", dashboard( 'view_of', $anchor ), $view );
		ck( "card $anchor keeps its anchor, the feedback on its page", dashboard( 'view_card_url', $anchor ), $page . '?wpcpm_view=' . $view . ( 'feedback' === $anchor ? '&wpcpm_page=feedback' : '' ) . '#wpcpm-' . $anchor );
	}
}
foreach ( array( 'checklist', 'module-start', 'unknown' ) as $anchor ) {
	ck( "card $anchor is on the Overview", dashboard( 'view_of', $anchor ), 'overview' );
}
ck( 'an unknown view has the Overview address', dashboard( 'view_url', 'unknown' ), $page );
ck( 'an Administrator keeps the student on the Overview', dashboard( 'view_url', 'overview', 12 ), $page . '?wpcpm_student_view=12' );
ck( 'a positive student is carried', dashboard( 'view_url', 'report', 12 ), $page . '?wpcpm_view=report&wpcpm_student_view=12' );
ck( 'a negative student is not carried', dashboard( 'view_url', 'mentor', -12 ), $page . '?wpcpm_view=mentor' );
ck( 'an argument named like the view does not replace it', dashboard( 'view_url', 'mentor', 0, array( 'wpcpm_view' => 'tools', 'wpcpm_month' => '2026-12' ) ), $page . '?wpcpm_view=mentor&wpcpm_month=2026-12' );
ck( 'nor on the Overview', dashboard( 'view_url', 'overview', 0, array( 'wpcpm_view' => 'tools' ) ), $page );
ck( 'an item replaces the card anchor', dashboard( 'view_card_url', 'feedback', 12, 'wpcpm-feedback-midterm' ), $page . '?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=12#wpcpm-feedback-midterm' );
ck( 'arguments precede the student and anchor', dashboard( 'view_card_url', 'calls', 12, '', array( 'wpcpm_month' => '2026-12' ) ), $page . '?wpcpm_view=mentor&wpcpm_month=2026-12&wpcpm_student_view=12#wpcpm-calls' );
ck( 'empty and nonscalar arguments are left out', dashboard( 'view_url', 'mentor', 0, array( 'empty' => '', 'list' => array( 12 ), 'object' => new stdClass(), 'null' => null, 'zero' => 0 ) ), $page . '?wpcpm_view=mentor&zero=0' );
foreach ( array( 'Example & Example', 'Example #2', 'Example C++', 'Żółć Example', 'Example&wpcpm_student_view=13' ) as $value ) {
	ck( 'an argument comes back intact: ' . $value, parsed( dashboard( 'view_card_url', 'feedback', 12, '', array( 'example' => $value ) ) ), array( array( 'wpcpm_view' => 'report', 'wpcpm_page' => 'feedback', 'example' => $value, 'wpcpm_student_view' => '12' ), 'wpcpm-feedback' ) );
}
ck( 'an argument name is encoded', parsed( dashboard( 'view_url', 'mentor', 0, array( 'a&b=c#d' => 'Example' ) ) ), array( array( 'wpcpm_view' => 'mentor', 'a&b=c#d' => 'Example' ), '' ) );
ck( 'an item keeps only anchor characters and case', dashboard( 'view_card_url', 'feedback', 0, 'wpcpm-feedback-Example?<>' ), $page . '?wpcpm_view=report&wpcpm_page=feedback#wpcpm-feedback-Example' );
ck( 'an empty cleaned item uses the card anchor', dashboard( 'view_card_url', 'feedback', 0, '?<>' ), $page . '?wpcpm_view=report&wpcpm_page=feedback#wpcpm-feedback' );
$GLOBALS['opts']['wpcpm_student_page_id'] = 0;
ck( 'no page means no view address', dashboard( 'view_url', 'mentor', 12 ), '' );
ck( 'no page means no card address', dashboard( 'view_card_url', 'feedback', 12 ), '' );
$GLOBALS['opts']['wpcpm_student_page_id'] = 8;
ck( 'an unpublished page has no view address', dashboard( 'view_url' ), '' );
$GLOBALS['opts']['wpcpm_student_page_id'] = 7;

$addresses = array(
	array( array(), 'overview' ),
	array( array( 'wpcpm_student_view' => '12' ), 'overview' ),
	array( array( 'wpcpm_month' => '2026-12' ), 'mentor' ),
	array( array( 'wpcpm_day' => '2026-12-15' ), 'mentor' ),
	array( array( 'wpcpm_view' => 'report', 'wpcpm_month' => '2026-12' ), 'report' ),
	array( array( 'wpcpm_view' => 'overview', 'wpcpm_day' => '2026-12-15' ), 'overview' ),
	array( array( 'wpcpm_view' => 'unknown', 'wpcpm_month' => '2026-12' ), 'overview' ),
	array( array( 'wpcpm_view' => '', 'wpcpm_month' => '2026-12' ), 'overview' ),
	array( array( 'wpcpm_view' => array( 'mentor' ), 'wpcpm_month' => '2026-12' ), 'overview' ),
);
foreach ( array_keys( $cards ) as $view ) {
	$addresses[] = array( array( 'wpcpm_view' => $view ), $view );
}
foreach ( $addresses as $case ) {
	$_GET = $case[0];
	ck( 'asked view for ' . http_build_query( $_GET ), dashboard( 'asked_view' ), $case[1] );
}

$program_lede = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'view_lede' );
if ( PHP_VERSION_ID < 80100 ) {
	$program_lede->setAccessible( true );
}
ck( 'My programs lede names past and current programs, then the course and hours, then the profile, in one sentence',
	$program_lede->invoke( null, 'program' ), 'Your programs, past and current, then the course or the hours on record and your profile.' );
$_GET = array( 'wpcpm_view' => 'report', 'wpcpm_enrollment' => 'enrEXAMPLEPAST013', 'wpcpm_student_view' => '13' );
ck( 'an Open address with enrollment and managed student selects the Report form view', dashboard( 'asked_view' ), 'report' );

$_GET = array( 'wpcpm_student_view' => '13' );
$GLOBALS['lookups'] = array();
ck( 'a student never selects another student', array( dashboard( 'requested_student' ), $GLOBALS['lookups'] ), array( 0, array() ) );
$GLOBALS['manage'] = true;
ck( 'an Administrator may select a student', dashboard( 'requested_student' ), 13 );
foreach ( array( 99, 404, '', array( 12 ) ) as $value ) {
	$_GET = array( 'wpcpm_student_view' => $value );
	ck( 'an invalid selection is none: ' . json_encode( $value ), dashboard( 'requested_student' ), 0 );
}
$GLOBALS['umeta'][99][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recExample0000099';
$_GET = array( 'wpcpm_student_view' => 99 );
ck( 'a record-linked account may be selected without the role', dashboard( 'requested_student' ), 99 );
unset( $GLOBALS['umeta'][99] );
$GLOBALS['gate_on'] = true;
$GLOBALS['gate_cards'] = array( 99 );
$GLOBALS['gates'] = array();
ck( 'site mode asks the Student Report Card gate', array( dashboard( 'requested_student' ), $GLOBALS['gates'] ), array( 99, array( array( 'S4', 99 ) ) ) );
$_GET = array( 'wpcpm_student_view' => 12 );
ck( 'site mode refuses a role without a card', dashboard( 'requested_student' ), 0 );
$GLOBALS['gate_on'] = false;
$_GET = array();
$_POST = array( 'wpcpm_student_view' => 13 );
ck( 'student selection still reads the query alone', dashboard( 'requested_student' ), 0 );
$_POST = array();

$GLOBALS['manage'] = false;
ck( 'an own-card link needs no managed student', dashboard( 'managed_student', 12 ), 0 );
ck( 'a student cannot carry another managed student', dashboard( 'managed_student', 13 ), 0 );
$GLOBALS['manage'] = true;
ck( 'an Administrator on their own card carries nobody', dashboard( 'managed_student', 12 ), 0 );
ck( 'an Administrator carries the other student', dashboard( 'managed_student', 13 ), 13 );
ck( 'no managed student stays zero', dashboard( 'managed_student', 0 ), 0 );
ck( 'a negative managed student is none', dashboard( 'managed_student', -13 ), 0 );

// The legacy return helper keeps the same answers alongside the new interfaces.
ck( 'the legacy own-card return stays bare', array( dashboard( 'view_url' ), WPCPM_Students_Dashboard::card_url( 12 ) ), array( $page, $page ) );
ck( 'the legacy Administrator return still names the other student', array( dashboard( 'view_url', 'overview', 13 ), WPCPM_Students_Dashboard::card_url( 13 ) ), array( $page . '?wpcpm_student_view=13', $page . '?wpcpm_student_view=13' ) );
$resolve = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'resolve_student' );
if ( PHP_VERSION_ID < 80100 ) {
	$resolve->setAccessible( true );
}
$_GET = array( 'wpcpm_student_view' => 13 );
ck( 'the renderer resolves the selected student', array( dashboard( 'requested_student' ), $resolve->invoke( null, $admin, true )->ID ), array( 13, 13 ) );
$GLOBALS['manage'] = false;
ck( 'the renderer keeps a student on their own card', array( dashboard( 'requested_student' ), $resolve->invoke( null, $student, false )->ID ), array( 0, 12 ) );

function visibility_case( $label, $student, $viewer, $manage, $expected, $markup, $probes ) {
	$GLOBALS['probes'] = array();
	$GLOBALS['built'] = array();
	$shows = is_callable( array( 'WPCPM_Tutor', 'shows_card' ) ) ? WPCPM_Tutor::shows_card( $student, $viewer, $manage ) : null;
	ck( $label . ': visibility without building', array( $shows, $GLOBALS['built'], $GLOBALS['probes'] ), array( $expected, array(), $probes ) );
	ck( $label . ': visibility agrees with the renderer', array( $shows, WPCPM_Tutor::render_card( $student, $viewer, $manage ) ), array( $expected, $markup ) );
}
booted( false );
visibility_case( 'not booted for the owner', $student, $student, false, false, '', array() );
visibility_case( 'not booted for an Administrator', $student, $admin, true, false, '', array() );
booted( true );
visibility_case( 'the student may chat', $student, $student, false, true, 'Example panel', array( 'listed', 'record', 'provider' ) );
$GLOBALS['provider'] = 'missing';
visibility_case( 'the student may not chat', $student, $student, false, false, '', array( 'listed', 'record', 'provider' ) );
visibility_case( 'a managing owner still needs chat access', $student, $student, true, false, '', array( 'listed', 'record', 'provider' ) );
visibility_case( 'somebody else cannot see the card', $student, $other, false, false, '', array() );
visibility_case( 'an Administrator sees a listed student', $student, $admin, true, true, 'Example count 0', array( array( 'count', 12, 90 ), 'listed' ) );
$GLOBALS['settings']['tutor_accounts'] = '';
visibility_case( 'an Administrator sees no unlisted empty card', $student, $admin, true, false, '', array( array( 'count', 12, 90 ), 'listed' ) );
$GLOBALS['kept'] = 2;
visibility_case( 'an Administrator sees kept messages without a listing', $student, $admin, true, true, 'Example count 2', array( array( 'count', 12, 90 ) ) );
visibility_case( 'an unlisted owner cannot use kept messages as access', $student, $student, false, false, '', array( 'listed', 'record' ) );
$GLOBALS['records'][12] = '';
visibility_case( 'an owner needs a student record', $student, $student, false, false, '', array( 'listed', 'record' ) );
$student->roles = array();
visibility_case( 'an owner needs the student role', $student, $student, false, false, '', array( 'listed' ) );
$student->roles = array( WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['records'][12] = 'recExample0000001';
$GLOBALS['settings']['tutor_accounts'] = 'example-student';
$GLOBALS['provider'] = 'ready';
$GLOBALS['kept'] = 0;

// A manager who may chat uses the AI Mentor as themselves, whichever student's card it is; one who may not
// gets the count line as before.
$GLOBALS['managers'] = array( 99 );
visibility_case( 'a manager who may chat sees the panel as themselves, then the student\'s line, on a listed student', $student, $admin, true, true, 'Example panel of 99 as an AdministratorExample count 0', array( 'listed', 'provider' ) );
$GLOBALS['settings']['tutor_accounts'] = '';
$GLOBALS['records'][13] = '';
visibility_case( 'and on a student who is neither listed nor has a message kept, the panel alone', $other, $admin, true, true, 'Example panel of 99 as an Administrator', array( 'listed', 'provider' ) );
$GLOBALS['kept'] = 2;
visibility_case( 'and with messages kept for an unlisted student, the panel and the line', $student, $admin, true, true, 'Example panel of 99 as an AdministratorExample count 2', array( 'listed', 'provider' ) );
$GLOBALS['kept'] = 0;
$GLOBALS['settings']['tutor_accounts'] = 'example-student';
visibility_case( 'an account the caller marks as managing without the capability is not let in', $student, $admin, false, false, '', array() );
$GLOBALS['managers'] = array();
visibility_case( 'an account without the capability is the viewer it was: the line only', $student, $admin, true, true, 'Example count 0', array( array( 'count', 12, 90 ), 'listed' ) );
$GLOBALS['managers'] = array( 99 );
$GLOBALS['provider'] = 'missing';
visibility_case( 'a manager while the provider is not set up gets today\'s answer: the line for a listed student', $student, $admin, true, true, 'Example count 0', array( 'listed', 'provider', array( 'count', 12, 90 ), 'listed' ) );
$GLOBALS['settings']['tutor_accounts'] = '';
visibility_case( 'and nothing for an unlisted student with none kept', $student, $admin, true, false, '', array( 'listed', 'provider', array( 'count', 12, 90 ), 'listed' ) );
$GLOBALS['managers']                   = array();
$GLOBALS['settings']['tutor_accounts'] = 'example-student';
$GLOBALS['provider']                   = 'ready';

$all = array( 'overview', 'program', 'report', 'mentor', 'ai-mentor', 'events', 'tools' );
dashboard( 'forget' );
$GLOBALS['built'] = array();
$GLOBALS['probes'] = array();
ck( 'the student has all seven views in order without drawing a card', array( dashboard( 'views_for', $student, $student, false ), $GLOBALS['built'], $GLOBALS['probes'] ), array( $all, array(), array( 'program', 'listed', 'record', 'provider', 'events:12' ) ) );
$GLOBALS['probes'] = array();
ck( 'a repeated views question uses its memo', array( dashboard( 'views_for', $student, $student, false ), $GLOBALS['probes'] ), array( $all, array() ) );
ck( 'an Administrator has only the shared views, Tools and resources one of them, and the AI Mentor', dashboard( 'views_for', $student, $admin, true ), array( 'overview', 'program', 'report', 'mentor', 'ai-mentor', 'tools' ) );
ck( 'another student sees only the shared views', dashboard( 'views_for', $student, $other, false ), array( 'overview', 'program', 'report', 'mentor', 'tools' ) );
ck( 'the memo separates the managed flag', dashboard( 'views_for', $student, $other, true ), array( 'overview', 'program', 'report', 'mentor', 'ai-mentor', 'tools' ) );
ck( 'the memo separates students', dashboard( 'views_for', $other, $admin, true ), array( 'overview', 'program', 'mentor', 'tools' ) );
$GLOBALS['programs'][12] = array();
dashboard( 'forget' );
ck( 'without a program there is no report view', dashboard( 'views_for', $student, $student, false ), array( 'overview', 'program', 'mentor', 'ai-mentor', 'events', 'tools' ) );
$GLOBALS['programs'][12] = array( 'status' => 'Example program' );
$GLOBALS['events'] = false;
dashboard( 'forget' );
ck( 'no event leaves out Events', dashboard( 'views_for', $student, $student, false ), array( 'overview', 'program', 'report', 'mentor', 'ai-mentor', 'tools' ) );
$GLOBALS['events'] = true;
$GLOBALS['tools'] = false;
dashboard( 'forget' );
ck( 'the offers switched off leave Tools and resources in', dashboard( 'views_for', $student, $student, false ), $all );
$GLOBALS['tools'] = true;
booted( false );
dashboard( 'forget' );
ck( 'no AI Mentor card leaves out its view', dashboard( 'views_for', $student, $student, false ), array( 'overview', 'program', 'report', 'mentor', 'events', 'tools' ) );
ck( 'an Administrator gets the five shared views without an AI Mentor card', dashboard( 'views_for', $student, $admin, true ), array( 'overview', 'program', 'report', 'mentor', 'tools' ) );
$_GET = array( 'wpcpm_month' => '2026-12' );
ck( 'an old calendar link opens My mentor', dashboard( 'view', $student, $student, false ), 'mentor' );
$_GET = array( 'wpcpm_view' => 'events' );
ck( 'the owner may open Events', dashboard( 'view', $student, $student, false ), 'events' );
ck( 'an Administrator cannot open the students own Events', dashboard( 'view', $student, $admin, true ), 'overview' );
$_GET = array( 'wpcpm_view' => 'tools' );
ck( 'an Administrator opens Tools and resources as the student has it', dashboard( 'view', $student, $admin, true ), 'tools' );
$_GET = array( 'wpcpm_view' => 'ai-mentor' );
ck( 'an unavailable AI Mentor view opens the Overview', dashboard( 'view', $student, $student, false ), 'overview' );
$_GET = array( 'wpcpm_view' => 'report' );
$GLOBALS['programs'][12] = array();
dashboard( 'forget' );
ck( 'an unavailable report view opens the Overview', dashboard( 'view', $student, $student, false ), 'overview' );

$GLOBALS['programs'][12] = array( 'status' => 'Example program' );
$events_view = static function ( WP_User $of, WP_User $by, bool $manages ): string {
	$draw = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_view' );
	if ( PHP_VERSION_ID < 80100 ) {
		$draw->setAccessible( true );
	}
	ob_start();
	$draw->invoke( null, 'events', $of, $by, $manages );
	return (string) ob_get_clean();
};
ck( 'the community events switched off: the Events view is its head and the program\'s own list, to the letter', $events_view( $student, $student, false ),
	'<header>Events|Events the program\'s sponsors host for students.</header><section id="wpcpm-sevents">offered to 12, back to student</section>' );
$GLOBALS['community'] = true;
ck( 'switched on, the community page draws the whole view, the program\'s own list with it', $events_view( $student, $student, false ), '<header>Events|COMMUNITY LEDE</header><div>community for 12 on the card of 12</div>' );
ck( 'for an Administrator it is told who reads and whose card it is', $events_view( $student, $admin, true ), '<header>Events|COMMUNITY LEDE</header><div>community for ' . $admin->ID . ' on the card of 12</div>' );
$GLOBALS['events'] = false;
dashboard( 'forget' );
ck( 'the menu holds Events while the community page shows, with no event of the program\'s own', in_array( 'events', dashboard( 'views_for', $student, $student, false ), true ), true );
ck( 'an Administrator has it on a student\'s card too, in its place', dashboard( 'views_for', $student, $admin, true ), array( 'overview', 'program', 'report', 'mentor', 'events', 'tools' ) );
ck( 'another student has not', in_array( 'events', dashboard( 'views_for', $student, $other, false ), true ), false );
$GLOBALS['community'] = false;
dashboard( 'forget' );
ck( 'switched off, neither has it', array( in_array( 'events', dashboard( 'views_for', $student, $student, false ), true ), in_array( 'events', dashboard( 'views_for', $student, $admin, true ), true ) ), array( false, false ) );

echo $failed ? "$failed of $total checks failed\n" : "all passed ($total checks)\n";
exit( $failed ? 1 : 0 );
