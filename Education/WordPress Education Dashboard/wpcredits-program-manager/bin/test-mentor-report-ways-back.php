<?php
/**
 * Report Card redirects open the view that holds the message and keep the selected person.
 *
 * Each row calls the real redirect boundary used by a save. The answered question and timezone
 * rows run their public handlers. WordPress redirects record their address and throw, ending the
 * request before exit. The real routers provide the expected view for each destination card.
 *
 * Run: php bin/test-mentor-report-ways-back.php
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['opts'] = array( 'wpcpm_mentor_page_id' => 42, 'wpcpm_student_page_id' => 43 );
$GLOBALS['umeta'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['manage'] = false;
$GLOBALS['uid'] = 30;
$GLOBALS['referer'] = false;
$GLOBALS['redirect'] = '';

class WP_User {
	public $ID, $display_name, $roles;
	public $first_name = 'Example';
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 123;
	public $post_type = 'wpcpm_question';
}
class ReportWaysBackLeft extends Exception {}

function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function get_post_status( $id ) { return in_array( (int) $id, $GLOBALS['unpublished'] ?? array(), true ) ? 'draft' : 'publish'; }
function get_permalink( $id ) { return home_url( 42 === $id ? '/mentor-report-card/' : '/student-report-card/' ); }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function get_current_user_id() { return $GLOBALS['uid']; }
function is_user_logged_in() { return get_current_user_id() > 0; }
function wp_get_current_user() { return $GLOBALS['users'][ get_current_user_id() ]; }
function get_user_by( $field, $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function current_user_can( $cap ) { return WPCPM_Roles::CAP_MANAGE === $cap && $GLOBALS['manage']; }
function user_can( $user, $cap ) { return current_user_can( $cap ); }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ $id ][ $key ] = $value; return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['umeta'][ $id ][ $key ] ); return true; }
function get_post( $id ) { return 123 === (int) $id ? new WP_Post() : null; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['pmeta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['pmeta'][ $id ][ $key ] = $value; return true; }
function check_admin_referer( $action = -1 ) { return true; }
function wp_die( $message, $code = 0 ) { throw new Exception( $message ); }
function wp_get_referer() { return $GLOBALS['referer']; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_parse_str( $query, &$result ) { parse_str( $query, $result ); }
function wp_safe_redirect( $url ) {
	$GLOBALS['redirect'] = (string) $url;
	throw new ReportWaysBackLeft( $GLOBALS['redirect'] );
}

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
		$url = substr( $url, 0, $h );
	}
	$query = array();
	if ( false !== ( $q = strpos( $url, '?' ) ) ) {
		parse_str( substr( $url, $q + 1 ), $query );
		$query = array_map( static function ( $v ) { return urlencode( (string) $v ); }, $query );
		$url = substr( $url, 0, $q );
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
	const META_RECORD_ID = 'wpcpm_student_record_id';
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ANCHOR = 'wpcpm-calls';
}
class WPCPM_Mail {
	public static function send( $user, $template, $build ) { return $build( $user ); }
	public static function reply_to( $user ) { return array(); }
}
class WPCPM_Mail_Templates {
	public static function mail( $template, $args, $options ) { $GLOBALS['mail_args'] = $args; return true; }
}

foreach ( array(
	'class-wpcpm-roles.php',
	'class-wpcpm-request.php',
	'class-wpcpm-flash.php',
	'modules/class-wpcpm-people-keys.php',
	'modules/class-wpcpm-mentors-dashboard.php',
	'modules/class-wpcpm-students-dashboard.php',
	'modules/class-wpcpm-mentor-availability.php',
	'modules/class-wpcpm-mentor-days-away.php',
	'modules/class-wpcpm-mentor-notes.php',
	'modules/class-wpcpm-student-questions.php',
	'modules/class-wpcpm-mentor-calls.php',
	'modules/class-wpcpm-group-sessions.php',
	'modules/class-wpcpm-sponsor-event-list.php',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}

$GLOBALS['users'] = array(
	10 => new WP_User( 10, 'Example Student', array( WPCPM_Roles::ROLE_STUDENT ) ),
	30 => new WP_User( 30, 'Example Mentor', array( WPCPM_Roles::ROLE_MENTOR ) ),
	50 => new WP_User( 50, 'Example Administrator' ),
);
$record = 'recEXA00000000001';
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => $record ) );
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
function call_boundary( $class, $method, array $args ) {
	$method = new ReflectionMethod( $class, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	return $method->invokeArgs( null, $args );
}
function redirected( $class, $method, array $args ) {
	$GLOBALS['redirect'] = '';
	try {
		call_boundary( $class, $method, $args );
	} catch ( ReportWaysBackLeft $left ) {
		return $GLOBALS['redirect'];
	}
	return 'did not redirect';
}
function destination( $url ) {
	$query = array();
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
	return array(
		preg_replace( '/[?#].*$/', '', $url ),
		$query['wpcpm_view'] ?? '',
		$query['wpcpm_mentor'] ?? '',
		$query['wpcpm_student_view'] ?? '',
		$query['wpcpm_student'] ?? '',
		(string) parse_url( $url, PHP_URL_FRAGMENT ),
	);
}

$rows = array(
	array( 'availability saved', 'WPCPM_Mentor_Availability', 'redirect_back', array( 30, 'saved' ), 'availability', 'wpcpm-availability', 'availability', 'saved' ),
	array( 'days away added', 'WPCPM_Mentor_Days_Away', 'redirect_back', array( 30, 'added' ), 'availability', 'wpcpm-days-away', 'days-away', 'added' ),
	array( 'note added', 'WPCPM_Mentor_Notes', 'redirect_back', array( $record, 'saved' ), 'student', 'wpcpm-student-' . $record, 'note', 'saved' ),
	array( 'note deleted', 'WPCPM_Mentor_Notes', 'redirect_back', array( $record, 'deleted' ), 'student', 'wpcpm-student-' . $record, 'note', 'deleted' ),
	array( 'question answered', 'WPCPM_Student_Questions', 'handle_answered', array(), 'student', 'wpcpm-student-' . $record, 'question', 'answered' ),
);
foreach ( array( false, true ) as $admin ) {
	$GLOBALS['manage'] = $admin;
	$GLOBALS['uid'] = $admin ? 50 : 30;
	foreach ( $rows as $row ) {
		list( $name, $class, $method, $args, $card, $anchor, $channel, $status ) = $row;
		$_POST = array( 'mentor' => 30, 'question' => 123 );
		$GLOBALS['pmeta'][123] = array( WPCPM_Student_Questions::META_STUDENT => $record );
		$url = redirected( $class, $method, $args );
		ck( $name . ( $admin ? ' as an Administrator' : ' as the owner' ), destination( $url ), array(
			WPCPM_Mentors_Dashboard::page_url(), WPCPM_Mentors_Dashboard::view_of( $card ),
			$admin ? '30' : '', '', 'student' === $card ? $record : '', $anchor,
		) );
		ck( $name . ' keeps its flash ' . (int) $admin, get_user_meta( get_current_user_id(), WPCPM_Flash::META, true )[ $channel ] ?? '', $status );
	}

	foreach ( array( 'mentor' => 30, 'student' => 10 ) as $side => $owner ) {
		$dashboard = 'mentor' === $side ? 'WPCPM_Mentors_Dashboard' : 'WPCPM_Students_Dashboard';
		$GLOBALS['uid'] = $admin ? 50 : $owner;
		$page = $dashboard::page_url();
		$kept = 'mentor' === $side ? 'wpcpm_mentor=30' : 'wpcpm_student_view=10';
		$GLOBALS['referer'] = $page . '?wpcpm_view=tools&' . $kept;
		foreach ( array(
			array( 'call booked', 'WPCPM_Mentor_Calls', 'bounce_to', array( 'booked' ), 'booked' ),
			array( 'call canceled', 'WPCPM_Mentor_Calls', 'bounce_to', array( 'cancelled' ), 'cancelled' ),
			array( 'session moved', 'WPCPM_Group_Sessions', 'bounce', array( 'session-updated' ), 'session-updated' ),
			array( 'session joined', 'WPCPM_Group_Sessions', 'bounce', array( 'session-joined' ), 'session-joined' ),
			array( 'session left', 'WPCPM_Group_Sessions', 'bounce', array( 'session-left' ), 'session-left' ),
			array( 'series joined', 'WPCPM_Group_Sessions', 'bounce', array( 'series-joined', array( 2 ) ), array( 'series-joined', 2 ) ),
			array( 'timezone saved', 'WPCPM_Mentor_Calls', 'handle_timezone', array(), 'zone' ),
		) as $row ) {
			list( $name, $class, $method, $args, $status ) = $row;
			$_POST = array( 'timezone' => 'UTC' );
			$url = redirected( $class, $method, $args );
			ck( "$side $name for reader " . (int) $admin, destination( $url ), array(
				$page, $dashboard::view_of( 'calls' ), $admin && 'mentor' === $side ? '30' : '',
				$admin && 'student' === $side ? '10' : '', '', 'wpcpm-calls',
			) );
			ck( "$side $name keeps its flash " . (int) $admin, get_user_meta( get_current_user_id(), WPCPM_Flash::META, true )['call'] ?? '', $status );
		}
		if ( 'mentor' === $side ) {
			$GLOBALS['referer'] = $dashboard::view_card_url( 'availability', $admin ? 30 : 0, WPCPM_Mentor_Days_Away::ANCHOR );
			ck( 'a call canceled from the list under the days away comes back to that list, reader ' . (int) $admin, destination( redirected( 'WPCPM_Mentor_Calls', 'bounce_to', array( 'cancelled-away' ) ) ), array(
				$page, $dashboard::view_of( 'availability' ), $admin ? '30' : '', '', '', 'wpcpm-days-away',
			) );
		}
		foreach ( array( 'joined', 'left' ) as $status ) {
			$_POST = array( WPCPM_Sponsor_Event_List::FIELD_BACK => $side );
			$url = redirected( 'WPCPM_Sponsor_Event_List', 'go_back', array( $status ) );
			ck( "$side event $status for reader " . (int) $admin, destination( $url ), array( $page, $dashboard::view_of( 'sevents' ), '', '', '', 'wpcpm-sevents' ) );
			ck( "$side event $status keeps its flash " . (int) $admin, get_user_meta( get_current_user_id(), WPCPM_Flash::META, true )[ WPCPM_Sponsor_Event_List::FLASH ] ?? '', $status );
		}
	}
}

call_boundary( 'WPCPM_Student_Questions', 'email_mentor', array( array(
	'student' => $GLOBALS['users'][10], 'mentor' => $GLOBALS['users'][30], 'student_record' => $record,
), 'Example question', '', array() ) );
ck( 'the question mail opens the student card on My students without a viewed-person selection',
	$GLOBALS['mail_args']['student_card_url'],
	WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, WPCPM_Mentor_Notes::anchor( $record ), array( 'wpcpm_student' => $record ) )
);

foreach ( array( 'mentor' => 30, 'student' => 10 ) as $side => $owner ) {
	$GLOBALS['uid'] = $owner;
	$GLOBALS['manage'] = false;
	$GLOBALS['referer'] = false;
	$dashboard = 'mentor' === $side ? 'WPCPM_Mentors_Dashboard' : 'WPCPM_Students_Dashboard';
	ck( "$side calls without a referer use the owner's view", destination( redirected( 'WPCPM_Mentor_Calls', 'bounce_to', array( 'booked' ) ) ), array( $dashboard::page_url(), $dashboard::view_of( 'calls' ), '', '', '', 'wpcpm-calls' ) );
}

// With no published page the views have no address: each save falls back to the site's home with the same arguments
// and the same anchor, as before the views, rather than to an empty address.
$GLOBALS['unpublished'] = array( (int) get_option( WPCPM_Mentors_Dashboard::OPT_PAGE ), (int) get_option( WPCPM_Students_Dashboard::OPT_PAGE ) );
ck( 'the test hides both pages', array( WPCPM_Mentors_Dashboard::page_url(), WPCPM_Students_Dashboard::page_url() ), array( '', '' ) );
foreach ( array( false, true ) as $admin ) {
	$GLOBALS['manage'] = $admin;
	$GLOBALS['uid']    = $admin ? 50 : 30;
	foreach ( $rows as $row ) {
		list( $name, $class, $method, $args, $card, $anchor ) = $row;
		$_POST = array( 'mentor' => 30, 'question' => 123 );
		$GLOBALS['pmeta'][123] = array( WPCPM_Student_Questions::META_STUDENT => $record );
		ck( $name . ( $admin ? ' as an Administrator' : ' as the owner' ) . ' with no published page lands on the home page, its arguments and anchor kept', destination( redirected( $class, $method, $args ) ), array(
			'https://example.test/', '', $admin ? '30' : '', '', 'student' === $card ? $record : '', $anchor,
		) );
	}
}
$GLOBALS['uid']     = 30;
$GLOBALS['manage']  = false;
$GLOBALS['referer'] = false;
ck( 'a call booked with no published page and no referer lands on the home page, at the calendar\'s anchor', destination( redirected( 'WPCPM_Mentor_Calls', 'bounce_to', array( 'booked' ) ) ), array( 'https://example.test/', '', '', '', '', 'wpcpm-calls' ) );
$GLOBALS['unpublished'] = array();

echo $failed ? "$failed of $checks checks failed\n" : "all passed ($checks checks)\n";
exit( $failed ? 1 : 0 );
