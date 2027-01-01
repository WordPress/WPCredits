<?php
/**
 * The Student Report Card's saves and links come back to the view that holds their card.
 *
 * Each row calls the real boundary a save or a link goes through: the feedback form's and the
 * report form's redirects, the earlier-track line's link, the booking link and the mentor's digest.
 * Each is read once as the student and once as an Administrator viewing student 12. WordPress
 * redirects record their address and throw, ending the request before exit.
 *
 * Run: php bin/test-student-report-ways-back.php
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['opts']     = array( 'wpcpm_mentor_page_id' => 42, 'wpcpm_student_page_id' => 43, 'wpcpm_student_flags_on_since' => 100 );
$GLOBALS['umeta']    = array();
$GLOBALS['manage']   = false;
$GLOBALS['uid']      = 12;
$GLOBALS['redirect'] = '';
$GLOBALS['mail']     = array();

class WP_User {
	public $ID, $display_name, $roles;
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WaysBackLeft extends Exception {}

function __( $s, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function get_post_status( $id ) { return 'publish'; }
function get_permalink( $id ) { return home_url( 42 === $id ? '/mentor-report-card/' : '/student-report-card/' ); }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function get_current_user_id() { return $GLOBALS['uid']; }
function get_user_by( $field, $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function current_user_can( $cap ) { return WPCPM_Roles::CAP_MANAGE === $cap && $GLOBALS['manage']; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ $id ][ $key ] = $value; return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['umeta'][ $id ][ $key ] ); return true; }
function wp_safe_redirect( $url ) {
	$GLOBALS['redirect'] = (string) $url;
	throw new WaysBackLeft( $GLOBALS['redirect'] );
}

function wp_cache_delete( $key, $group = '' ) { return true; }
function wp_cache_set_posts_last_changed() {}

/** WordPress encodes existing arguments, but adds new names and values as given. */
function add_query_arg( ...$a ) {
	if ( is_array( $a[0] ) ) {
		$set = $a[0];
		$url = isset( $a[1] ) ? (string) $a[1] : '';
	} else {
		$set = array( $a[0] => $a[1] );
		$url = isset( $a[2] ) ? (string) $a[2] : '';
	}
	$frag = '';
	if ( false !== ( $h = strpos( $url, '#' ) ) ) {
		$frag = substr( $url, $h );
		$url  = substr( $url, 0, $h );
	}
	$query = array();
	if ( false !== ( $q = strpos( $url, '?' ) ) ) {
		parse_str( substr( $url, $q + 1 ), $query );
		$query = array_map( static function ( $v ) { return urlencode( (string) $v ); }, $query );
		$url   = substr( $url, 0, $q );
	}
	foreach ( $set as $key => $value ) {
		$query[ $key ] = $value;
	}
	$pairs = array();
	foreach ( $query as $key => $value ) {
		$pairs[] = $key . '=' . $value;
	}
	return $url . ( array() === $pairs ? '' : '?' . implode( '&', $pairs ) ) . $frag;
}

class WPCPM_Mentors_Sync {
	const META_MENTEES = 'wpcpm_mentees';
}
class WPCPM_Students_Sync {
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	const META_ACTIVE      = 'wpcpm_student_active';
	const META_INSTITUTION = 'wpcpm_student_institution';
	public static function get_program( $id ) { return isset( $GLOBALS['program_of'][ $id ] ) ? array( 'program' => $GLOBALS['program_of'][ $id ] ) : array(); }
	public static function status_of( $program ) { return isset( $program['program'] ) ? $program['program'] : ''; }
	public static function get_mentor( $id ) { return array(); }
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ANCHOR    = 'wpcpm-calls';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
}
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get_value( $key, $default = '' ) { return 'student_flags_mode' === $key ? 'on' : $default; }
}
class WPCPM_Mail {
	public static function send( $user, $template, $build ) { return $build( $user ); }
	public static function site_name() { return 'Example Site'; }
}
class WPCPM_Mail_Templates {
	public static function mail( $template, $args, $options = array() ) { $GLOBALS['mail'] = $args; return true; }
}
class WPCPM_Mentor_Calls {
	public static function mentor_for_student( $id ) { return isset( $GLOBALS['mentor_of'][ $id ] ) ? $GLOBALS['users'][ $GLOBALS['mentor_of'][ $id ] ] : null; }
}
class WPCPM_Institution_Assignment {
	public static function contact_of( $name ) { return null; }
}
class WPCPM_People {
	const SOURCE_RECORD = 'record';
	public static function enrollment( $key, $source ) { return array( 'status' => 'Example track', 'state' => '' ); }
}
class WPCPM_Program {
	public static function labels() { return array(); }
	public static function track( $status ) { return '' === $status ? '' : 'track-a'; }
}

foreach ( array(
	'class-wpcpm-roles.php',
	'class-wpcpm-request.php',
	'class-wpcpm-flash.php',
	'modules/class-wpcpm-people-keys.php',
	'modules/class-wpcpm-mentors-dashboard.php',
	'modules/class-wpcpm-students-dashboard.php',
	'modules/class-wpcpm-mentor-notes.php',
	'modules/class-wpcpm-student-feedback.php',
	'modules/class-wpcpm-student-report-form.php',
	'modules/class-wpcpm-student-flags.php',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}

$GLOBALS['users'] = array(
	12 => new WP_User( 12, 'Example Student', array( WPCPM_Roles::ROLE_STUDENT ) ),
	30 => new WP_User( 30, 'Example Mentor', array( WPCPM_Roles::ROLE_MENTOR ) ),
	50 => new WP_User( 50, 'Example Administrator' ),
);
$GLOBALS['umeta'][12][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXS00000000012';
$record = 'recEXS00000000012';

$checks = 0;
$failed = 0;
function ck( $label, $actual, $expected ) {
	global $checks, $failed;
	++$checks;
	if ( $actual === $expected ) {
		echo "ok   $label\n";
	} else {
		++$failed;
		echo "FAIL $label\n  got: " . var_export( $actual, true ) . "\n  expected: " . var_export( $expected, true ) . "\n";
	}
}
function boundary( $class, $method, array $args ) {
	$method = new ReflectionMethod( $class, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	return $method->invokeArgs( null, $args );
}
function redirected( $class, $method, array $args ) {
	$GLOBALS['redirect'] = '';
	try {
		boundary( $class, $method, $args );
	} catch ( WaysBackLeft $left ) {
		return $GLOBALS['redirect'];
	}
	return 'did not redirect';
}
/** An address as [page, view, student viewed, fragment]. */
function destination( $url ) {
	$query = array();
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
	return array(
		preg_replace( '/[?#].*$/', '', $url ),
		$query['wpcpm_view'] ?? '',
		$query['wpcpm_student_view'] ?? '',
		(string) parse_url( $url, PHP_URL_FRAGMENT ),
	);
}

$page = WPCPM_Students_Dashboard::page_url();

foreach ( array( 'as the student' => false, 'as an Administrator viewing student 12' => true ) as $who => $admin ) {
	$GLOBALS['manage'] = $admin;
	$GLOBALS['uid']    = $admin ? 50 : 12;
	$viewed            = $admin ? '12' : '';

	foreach ( array(
		array( 'feedback sent', 'feedback-saved', 'f1' ),
		array( 'feedback sent in part', 'feedback-partly', 'f2' ),
		array( 'feedback refused', 'feedback-refused', 'f1' ),
		array( 'feedback frozen', 'feedback-frozen', 'f3' ),
	) as $row ) {
		list( $name, $status, $key ) = $row;
		ck( "$name $who", destination( redirected( 'WPCPM_Student_Feedback', 'bounce', array( $status, $key, 12 ) ) ),
			array( $page, WPCPM_Students_Dashboard::view_of( 'feedback' ), $viewed, 'wpcpm-feedback-' . $key ) );
	}
	ck( "feedback with no form named $who", destination( redirected( 'WPCPM_Student_Feedback', 'bounce', array( 'feedback-nothing', '', 12 ) ) ),
		array( $page, WPCPM_Students_Dashboard::view_of( 'feedback' ), $viewed, 'wpcpm-feedback' ) );
	ck( "feedback keeps its flash $who", get_user_meta( get_current_user_id(), WPCPM_Flash::META, true )['feedback'] ?? '', 'feedback-nothing' );

	foreach ( array( 'report-saved', 'report-refused', 'report-partly', 'report-frozen' ) as $status ) {
		ck( "$status from the form $who", destination( redirected( 'WPCPM_Student_Report_Form', 'bounce', array( $status, WPCPM_Student_Report_Form::FROM_FORM, 12 ) ) ),
			array( $page, WPCPM_Students_Dashboard::view_of( 'report-form' ), $viewed, 'wpcpm-report-form' ) );
	}
	ck( "report-saved from the hours $who", destination( redirected( 'WPCPM_Student_Report_Form', 'bounce', array( 'report-saved', WPCPM_Student_Report_Form::FROM_HOURS, 12 ) ) ),
		array( $page, WPCPM_Students_Dashboard::view_of( 'module-course' ), $viewed, 'wpcpm-module-course' ) );
	ck( "hours saved keeps its flash $who", get_user_meta( get_current_user_id(), WPCPM_Flash::META, true )['report-from'] ?? '', WPCPM_Student_Report_Form::FROM_HOURS );

	$line = boundary( 'WPCPM_Student_Report_Form', 'shown_line', array( $GLOBALS['users'][12], 'enrEXAMPLE00001' ) );
	preg_match( '/href="([^"]*)"/', $line, $found );
	ck( "the earlier-track line closes to the report form $who", destination( $found[1] ?? '' ),
		array( $page, WPCPM_Students_Dashboard::view_of( 'report-form' ), $viewed, 'wpcpm-report-form' ) );
}

echo "\n--- Links in mail, read by the student's mentor and the student ---\n";

$GLOBALS['manage'] = false;
$GLOBALS['uid']    = 12;
$GLOBALS['mentor_of'][12] = 30;
ck( 'the booking link of a student with a mentor opens My mentor at the calls', destination( WPCPM_Student_Flags::booking_link( 12 ) ),
	array( $page, WPCPM_Students_Dashboard::view_of( 'module-calls' ), '', 'wpcpm-module-calls' ) );
ck( 'the booking link names the view', WPCPM_Student_Flags::booking_link( 12 ), $page . '?wpcpm_view=mentor#wpcpm-module-calls' );
unset( $GLOBALS['mentor_of'][12] );
ck( 'the booking link of a student with no mentor and no booking page is the card', WPCPM_Student_Flags::booking_link( 12 ), $page );

$GLOBALS['program_of'][12] = 'Example track'; // Read again before the digest goes.
$GLOBALS['umeta'][12][ WPCPM_Students_Sync::META_ACTIVE ] = 1;
boundary( 'WPCPM_Student_Flags', 'digest', array( array( array( 'user_id' => 12, 'mailed' => true, 'mentor_id' => 30, 'record' => $record, 'name' => 'Example Student', 'days' => 20 ) ), 100 ) );
$mentors = WPCPM_Mentors_Dashboard::page_url();
ck( 'the digest links the student on My students, with the card focused',
	$GLOBALS['mail']['students_list'] ?? '',
	'Example Student, 20 days: ' . WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, 'wpcpm-student-' . $record, array( 'wpcpm_student' => $record ) ) );
ck( 'the digest link holds the view, the record and the anchor',
	$mentors . '?wpcpm_view=students&wpcpm_student=' . $record . '#wpcpm-student-' . $record,
	WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, 'wpcpm-student-' . $record, array( 'wpcpm_student' => $record ) ) );

echo $failed ? "$failed of $checks checks failed\n" : "all passed ($checks checks)\n";
exit( $failed ? 1 : 0 );
