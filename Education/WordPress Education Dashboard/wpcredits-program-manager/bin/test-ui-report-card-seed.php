<?php
/**
 * Execute the Report Card seed without a site, keeping the watch state and checklist audience.
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- WordPress stand-ins follow the other standalone suites.
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'OBJECT', 'OBJECT' );
class WP_User {
	public $ID;
	public $user_email;
	public $user_registered;
	public function __construct( $id, $email, $registered ) {
		$this->ID = $id;
		$this->user_email = $email;
		$this->user_registered = gmdate( 'Y-m-d H:i:s', $registered );
	}
}
class WPCPM_Roles { const ROLE_STUDENT = 'student'; }
class WPCPM_Settings {
	public static function get_value( $key, $default = false ) { return get_option( 'wpcpm_settings', array() )[ $key ] ?? $default; }
}
class WPCPM_Students_Sync {
	const META_RECORD_ID = 'record';
	const META_INSTITUTION = 'school';
	const META_PROGRAM = 'program';
	const META_ACTIVE = 'active';
	const META_MENTOR = 'mentor';
	public static function get_program( $id ) { return get_user_meta( $id, self::META_PROGRAM, true ); }
}
class WPCPM_Mentors_Sync { const META_MENTEES = 'mentees'; const META_RECORD_ID = 'record'; }
class WPCPM_Mentor_Availability {
	const META = 'availability';
	public static function get( $id ) { return (array) get_user_meta( $id, self::META, true ); }
	public static function is_published( $id ) { return ! empty( self::get( $id )['weekly'] ); }
	public static function slots( $id ) { return self::get( $id )['weekly'] ?? array(); }
}
class WPCPM_Roster_Index { public static function insert( $school, $row ) {} }
class WPCPM_Sign_Ins { const META_SIGN_IN = 'sign-in'; const META_VISIT = 'visit'; }
class WPCPM_Student_Activity { const META_REPORT = 'report'; const META_EDITED = 'edited'; const META_TALKED = 'talked'; }
class WPCPM_Student_Flags {
	const MODE_ON = 'on';
	const OPT_SNAPSHOT = 'snapshot';
	public static function rows() { return array( array( 'user_id' => 3 ) ); }
}
class WPCPM_Updates { public static function term() { return (object) array( 'term_id' => 1 ); } }
class WPCPM_Content_Access { const META_KEY = 'access'; const LEVEL_STUDENTS_MENTORS = 'both'; }
function remove_all_actions( $key ) {}
function remove_all_filters( $key ) {}
function get_option( $key, $default = false ) { return $GLOBALS['opts'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) { if ( $user->user_email === $value ) { return $user; } }
	return false;
}
function get_userdata( $id ) { return $GLOBALS['users'][ $id ]; }
function get_users( $args = array() ) {
	$users = array_values( $GLOBALS['users'] );
	if ( isset( $args['exclude'] ) ) { $users = array_values( array_filter( $users, static function ( $u ) use ( $args ) { return ! in_array( $u->ID, (array) $args['exclude'], true ); } ) ); }
	return $users;
}
function wp_insert_user( $data ) {
	$GLOBALS['users'][10] = new WP_User( 10, $data['user_email'], time() );
	return 10;
}
function wp_update_user( $data ) { foreach ( $data as $key => $value ) { $GLOBALS['users'][ $data['ID'] ]->$key = $value; } return $data['ID']; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); }
function wp_generate_password( $length ) { return 'example-password'; }
function is_wp_error( $value ) { return false; }
function wp_cache_flush() {}
function get_page_by_path( $path, $output, $type ) { return false; }
function wp_insert_post( $data, $error ) { return 1; }
function wp_slash( $value ) { return $value; }
function update_post_meta( $id, $key, $value ) {}
require __DIR__ . '/../includes/modules/class-wpcpm-student-checklist.php';
$fail = 0;
function ck( $label, $ok ) {
	global $fail;
	if ( ! $ok ) { ++$fail; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
}
$GLOBALS['users'] = array();
foreach ( array( 'planner-link', 'planner-none', 'nia', 'drew', 'other' ) as $i => $name ) {
	$id = $i + 1;
	$GLOBALS['users'][ $id ] = new WP_User( $id, $name . '.example@example.org', time() );
	$GLOBALS['meta'][ $id ]['program'] = array( 'start' => '2026-02-02' );
}
$snapshot = array( 'at' => 123, 'rows' => array( array( 'user_id' => 3, 'manager_id' => 17, 'reminded_at' => 0, 'test' => false, 'would_remind' => false ) ) );
$GLOBALS['opts'] = array( 'wpcpm_settings' => array( 'student_flags_mode' => 'preview', 'other' => 'kept', 'tutor_accounts' => "listed.example\n" ), 'snapshot' => $snapshot );
$source = file_get_contents( __DIR__ . '/ui/seed.mjs' );
preg_match( '/export function reportCardFrameSeed\(\) \{\s*const out = php\(`([\s\S]*?)`\);/', $source, $match );
ck( 'the executable fixture body was found', isset( $match[1] ) );
foreach ( array( 'first run', 'repeat run' ) as $run ) {
	ob_start();
	eval( $match[1] );
	ob_end_clean();
	ck( $run . ': the watch mode stays in Preview', 'preview' === get_option( 'wpcpm_settings' )['student_flags_mode'] );
	ck( $run . ': the whole watch snapshot stays byte for byte', serialize( $snapshot ) === serialize( get_option( 'snapshot' ) ) );
	ck( $run . ': other settings stay as they were', 'kept' === get_option( 'wpcpm_settings' )['other'] );
	ck( $run . ': the Tools view is switched on for students and for mentors', true === get_option( 'wpcpm_settings' )['tools_students'] && true === get_option( 'wpcpm_settings' )['tools_mentors'] );
	ck( $run . ': Beginner Example is listed for the AI Mentor once, beside the accounts already listed', array( 'listed.example', 'beginner.example' ) === array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_option( 'wpcpm_settings' )['tutor_accounts'] ) ) ) ) );
	$eligible = array();
	foreach ( get_users() as $user ) { if ( WPCPM_Student_Checklist::applies( $user ) ) { $eligible[] = $user->ID; } }
	ck( $run . ': only Beginner Example qualifies for the checklist', array( 10 ) === $eligible );
	$program = get_user_meta( 10, 'program' );
	$half    = static function ( $date ) { return substr( (string) $date, 0, 4 ) . ( (int) substr( (string) $date, 5, 2 ) <= 6 ? '-H1' : '-H2' ); };
	ck( $run . ': Beginner Example\'s program ends after it starts, and after today', strcmp( (string) $program['start'], (string) $program['end'] ) < 0 && strcmp( gmdate( 'Y-m-d' ), (string) $program['end'] ) < 0 );
	ck( $run . ': Beginner Example joins Drew Example\'s cohort, so the school\'s roster opens on the same cohort as before', $half( $program['start'] ) === $half( get_user_meta( 4, 'program' )['start'] ) );
	$since = (int) get_option( WPCPM_Student_Checklist::OPT_ON_SINCE );
	ck( $run . ': the cutoff follows every other seeded registration', ! array_filter( get_users( array( 'exclude' => array( 10 ) ) ), static function ( $u ) use ( $since ) { return strtotime( $u->user_registered . ' UTC' ) > $since; } ) );
}
// The copy's own students are scrubbed people on example.test; one who started this week is new by the
// checklist's start-date rule, and no scene draws them, so the fixture goes on.
$GLOBALS['users'][20] = new WP_User( 20, 'student0001@example.test', time() - 400 * DAY_IN_SECONDS );
$GLOBALS['meta'][20]['program'] = array( 'start' => gmdate( 'Y-m-d' ) );
$seed = static function () use ( $match ) {
	$threw = '';
	ob_start();
	try { eval( $match[1] ); } catch ( RuntimeException $e ) { $threw = $e->getMessage(); }
	return array( $threw, ob_get_clean() );
};
list( $threw, $out ) = $seed();
ck( 'a copy student who is new by start date does not stop the fixture', '' === $threw && 'Example Report Card fixture ready.' === $out );
$eligible = array();
foreach ( get_users() as $user ) { if ( '@example.org' === substr( $user->user_email, -12 ) && WPCPM_Student_Checklist::applies( $user ) ) { $eligible[] = $user->ID; } }
ck( 'among the invented accounts only Beginner Example qualifies', array( 10 ) === $eligible );
// An invented student new by start date would show the checklist in pictures that should not have it.
$GLOBALS['meta'][4]['program'] = array( 'start' => gmdate( 'Y-m-d' ) );
list( $threw ) = $seed();
ck( 'an invented student who is new by start date still stops the fixture', 'The Example Report Card fixture states are incomplete.' === $threw );
echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
