<?php
/**
 * The Mentor Report Card's views, addresses and reader permissions.
 *
 * Old links infer their view, explicit views take precedence, and only an Administrator
 * can select another mentor. Events and offers belong to the mentor's own page.
 *
 * Run: php bin/test-mentor-report-views.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['opts']   = array( 'wpcpm_mentor_page_id' => 42 );
$GLOBALS['manage'] = false;
$GLOBALS['me']     = 7;
$GLOBALS['status'] = 'publish';
$GLOBALS['users']  = array();
$GLOBALS['umeta']  = array();
$GLOBALS['site']   = false;
$GLOBALS['gates']  = array( 7 => true, 8 => false, 9 => true );

function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function get_post_status( $id ) { return $GLOBALS['status']; }
function get_permalink( $id ) { return 'https://example.test/mentor-dashboard/'; }
function current_user_can( $c ) { return WPCPM_Roles::CAP_MANAGE === $c && (bool) $GLOBALS['manage']; }
function get_current_user_id() { return $GLOBALS['me']; }
function is_user_logged_in() { return get_current_user_id() > 0; }
function wp_get_current_user() { return $GLOBALS['users'][ get_current_user_id() ] ?? new WP_User(); }
function get_user_by( $field, $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_meta( $id, $key, $single = false ) { return $GLOBALS['umeta'][ $id ][ $key ] ?? ''; }
function get_users( $args ) { return array( $GLOBALS['users'][7], $GLOBALS['users'][8] ); }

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
		$query = array_map( function ( $v ) { return urlencode( (string) $v ); }, $query );
		$url   = substr( $url, 0, $q );
	}
	foreach ( $set as $k => $v ) {
		$query[ $k ] = $v;
	}
	$pairs = array();
	foreach ( $query as $k => $v ) {
		$pairs[] = $k . '=' . $v;
	}
	return $url . ( array() === $pairs ? '' : '?' . implode( '&', $pairs ) ) . $frag;
}

class WP_User {
	public $ID, $display_name, $roles;
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
}
class WPCPM_Mentors_Sync {
	const META_RECORD_ID = 'wpcpm_mentor_record_id';
}
class WPCPM_People_Gates {
	public static function decides( $gate ) { return $GLOBALS['site']; }
	public static function mentor( $gate, $user ) { return ! empty( $GLOBALS['gates'][ $user->ID ] ); }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-assistant.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';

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

$mentor = new WP_User( 7, 'Example Mentor', array( WPCPM_Roles::ROLE_MENTOR ) );
$admin  = new WP_User( 1, 'Example Administrator' );
$other  = new WP_User( 8, 'Example Other Mentor', array( WPCPM_Roles::ROLE_MENTOR ) );
$record = new WP_User( 9, 'Example Record Mentor' );
$GLOBALS['users'] = array( 1 => $admin, 7 => $mentor, 8 => $other, 9 => $record );
$page = 'https://example.test/mentor-dashboard/';

ck( 'the Overview is the bare page', WPCPM_Mentors_Dashboard::view_url(), $page );
ck( 'a view names itself', WPCPM_Mentors_Dashboard::view_url( 'students' ), $page . '?wpcpm_view=students' );
ck( 'an Administrator keeps the mentor', WPCPM_Mentors_Dashboard::view_url( 'calls', 7 ), $page . '?wpcpm_view=calls&wpcpm_mentor=7' );
ck( 'an unknown view is the Overview', WPCPM_Mentors_Dashboard::view_url( 'nope' ), $page );
ck( 'the Overview keeps an Administrator selection', WPCPM_Mentors_Dashboard::view_url( 'overview', 7 ), $page . '?wpcpm_mentor=7' );
ck( 'query arguments are encoded and only nonempty scalars survive', WPCPM_Mentors_Dashboard::view_url( 'calls', 7, array( 'Example search' => 'Example & Co', 'zero' => 0, 'yes' => true, 'empty' => '', 'no' => false, 'null' => null, 'list' => array( 1 ), 'object' => new stdClass() ) ), $page . '?wpcpm_view=calls&Example%20search=Example%20%26%20Co&zero=0&yes=1&wpcpm_mentor=7' );
ck( 'the explicit mentor is added last', WPCPM_Mentors_Dashboard::view_url( 'calls', 7, array( 'wpcpm_mentor' => 8 ) ), $page . '?wpcpm_view=calls&wpcpm_mentor=7' );
ck( 'a negative mentor is omitted', WPCPM_Mentors_Dashboard::view_url( 'calls', -7 ), $page . '?wpcpm_view=calls' );
ck( 'an argument named like the view does not replace it', WPCPM_Mentors_Dashboard::view_url( 'calls', 0, array( 'wpcpm_view' => 'tools', 'wpcpm_day' => '2026-12-14' ) ), $page . '?wpcpm_view=calls&wpcpm_day=2026-12-14' );
ck( 'nor on the Overview', WPCPM_Mentors_Dashboard::view_url( 'overview', 0, array( 'wpcpm_view' => 'tools' ) ), $page );
ck( 'a card address keeps only an anchor\'s letters, digits, hyphens and underscores', WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, 'wpcpm-student-rec"><x' ), $page . '?wpcpm_view=students#wpcpm-student-recx' );
foreach ( array( 'student' => 'students', 'mentees' => 'students', 'calls' => 'calls', 'availability' => 'availability', 'sevents' => 'events', 'tools' => 'tools', 'checklist' => 'overview' ) as $card => $view ) {
	ck( "card $card is on view $view", WPCPM_Mentors_Dashboard::view_of( $card ), $view );
}
ck( 'a student card link', WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, 'wpcpm-student-recEXA00000000001', array( 'wpcpm_student' => 'recEXA00000000001' ) ), $page . '?wpcpm_view=students&wpcpm_student=recEXA00000000001#wpcpm-student-recEXA00000000001' );
ck( 'the card anchor by default', WPCPM_Mentors_Dashboard::view_card_url( 'availability' ), $page . '?wpcpm_view=availability#wpcpm-availability' );
ck( 'a card keeps the Administrator selection', WPCPM_Mentors_Dashboard::view_card_url( 'calls', 7 ), $page . '?wpcpm_view=calls&wpcpm_mentor=7#wpcpm-calls' );
ck( 'an unknown card uses the Overview and a sanitized anchor', WPCPM_Mentors_Dashboard::view_card_url( 'Example CARD!' ), $page . '#wpcpm-examplecard' );
$GLOBALS['opts']['wpcpm_mentor_page_id'] = 0;
ck( 'no page means no view address', WPCPM_Mentors_Dashboard::view_url( 'calls', 7 ), '' );
ck( 'no page means no card address', WPCPM_Mentors_Dashboard::view_card_url( 'calls', 7 ), '' );
$GLOBALS['opts']['wpcpm_mentor_page_id'] = 42;
$GLOBALS['status'] = 'trash';
ck( 'an unpublished page has no view address', WPCPM_Mentors_Dashboard::view_url(), '' );
$GLOBALS['status'] = 'publish';

$old = array(
	array( array( 'wpcpm_student' => 'recEXA00000000001' ), 'students' ),
	array( array( 'wpcpm_month' => '2026-12' ), 'calls' ),
	array( array( 'wpcpm_day' => '2026-12-14' ), 'calls' ),
	array( array( 'wpcpm_mentor' => '7' ), 'overview' ),
	array( array(), 'overview' ),
	array( array( 'wpcpm_view' => 'availability', 'wpcpm_student' => 'recEXA00000000001' ), 'availability' ),
	array( array( 'wpcpm_view' => 'bogus', 'wpcpm_month' => '2026-12' ), 'overview' ),
	array( array( 'wpcpm_view' => '', 'wpcpm_student' => 'recEXA00000000001' ), 'overview' ),
	array( array( 'wpcpm_view' => array( 'calls' ), 'wpcpm_month' => '2026-12' ), 'overview' ),
	array( array( 'wpcpm_view' => 'CALLS!' ), 'calls' ),
	array( array( 'wpcpm_student' => '' ), 'overview' ),
	array( array( 'wpcpm_month' => '' ), 'calls' ),
	array( array( 'wpcpm_day' => '' ), 'calls' ),
	array( array( 'wpcpm_student' => 'recEXA00000000001', 'wpcpm_month' => '2026-12' ), 'students' ),
);
foreach ( $old as $case ) {
	$_GET = $case[0];
	ck( 'asked view for ' . http_build_query( $case[0] ), WPCPM_Mentors_Dashboard::asked_view(), $case[1] );
}
foreach ( array( 'overview', 'students', 'calls', 'availability', 'events', 'tools' ) as $view ) {
	$_GET = array( 'wpcpm_view' => $view );
	ck( "the explicit $view view", WPCPM_Mentors_Dashboard::asked_view(), $view );
}

$base = array( 'overview', 'students', 'calls', 'availability' );
ck( 'optional classes can be absent', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), array_merge( $base, array( 'tools' ) ) );

// Conditional declarations let the earlier case run without the optional classes.
if ( true ) {
	class WPCPM_Sponsor_Event_List {
		public static $show = true;
		public static $asked = array();
		public static function shows( WP_User $viewer ) { self::$asked[] = $viewer->ID; return self::$show; }
	}
	class WPCPM_Sponsor_Tools {
		const AUDIENCE_MENTORS = 'mentors';
		public static $offers = array( 'Example offer' );
		public static $asked = array();
		public static $on = true;
		public static function enabled( $audience ) { return 'mentors' === $audience && self::$on; }
		public static function offers_for( $audience, WP_User $viewer ) { self::$asked[] = array( $audience, $viewer->ID ); return self::$offers; }
	}
}
WPCPM_Mentors_Dashboard::forget();
$all    = array_merge( $base, array( 'events', 'tools' ) );
$shared = array_merge( $base, array( 'tools' ) );
ck( 'the mentor\'s own views', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), $all );
ck( 'the mentor\'s own views are memoized', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), $all );
ck( 'events are asked once for the viewer', WPCPM_Sponsor_Event_List::$asked, array( 7 ) );
ck( 'no offer is asked for: Tools and resources is there with or without one', WPCPM_Sponsor_Tools::$asked, array() );
ck( 'an Administrator gets no Events, and Tools and resources', WPCPM_Mentors_Dashboard::views_for( $mentor, $admin, true ), $shared );
ck( 'another mentor gets only the shared views', WPCPM_Mentors_Dashboard::views_for( $mentor, $other, false ), $shared );
ck( 'the memo separates mentors for the same viewer', WPCPM_Mentors_Dashboard::views_for( $other, $mentor, false ), $shared );
ck( 'an Administrator who mentors has their own optional views', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, true ), $all );
WPCPM_Sponsor_Event_List::$show = false;
WPCPM_Mentors_Dashboard::forget();
ck( 'no event listed, no Events', in_array( 'events', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), false );
ck( 'an event change keeps Tools and resources', in_array( 'tools', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), true );
WPCPM_Sponsor_Event_List::$show = true;
// Tools and resources holds the mentor's guide, FAQ and channel, so it never opens on "Nothing to show here yet.", with
// the offers switched off or with none listed (1.123.149).
WPCPM_Sponsor_Tools::$on = false;
WPCPM_Mentors_Dashboard::forget();
ck( 'the mentors\' offers switched off leave it in', in_array( 'tools', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), true );
WPCPM_Sponsor_Tools::$on = true;
WPCPM_Sponsor_Tools::$offers = array();
WPCPM_Mentors_Dashboard::forget();
ck( 'and so does no offer listed', in_array( 'tools', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), true );
ck( 'an offer change keeps the events view', in_array( 'events', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), true );
$_GET = array( 'wpcpm_view' => 'tools' );
ck( 'an Administrator opens Tools and resources as the mentor has it', WPCPM_Mentors_Dashboard::view( $mentor, $admin, true ), 'tools' );
$_GET = array( 'wpcpm_view' => 'events' );
ck( 'a view the reader may not open is the Overview', WPCPM_Mentors_Dashboard::view( $mentor, $admin, true ), 'overview' );
WPCPM_Sponsor_Event_List::$show = false;
WPCPM_Mentors_Dashboard::forget();
ck( 'an unavailable own view is the Overview', WPCPM_Mentors_Dashboard::view( $mentor, $mentor, false ), 'overview' );
WPCPM_Sponsor_Event_List::$show = true;
WPCPM_Mentors_Dashboard::forget();
$_GET = array( 'wpcpm_student' => 'recEXA00000000001' );
ck( 'an inferred allowed view opens', WPCPM_Mentors_Dashboard::view( $mentor, $mentor, false ), 'students' );
$_GET = array( 'wpcpm_view' => 'calls' );
ck( 'an explicit allowed view opens', WPCPM_Mentors_Dashboard::view( $mentor, $admin, true ), 'calls' );

ck( 'managed_mentor for the mentor', WPCPM_Mentors_Dashboard::managed_mentor( 7 ), 0 );
$GLOBALS['me'] = 1;
$GLOBALS['manage'] = true;
ck( 'managed_mentor for an Administrator', WPCPM_Mentors_Dashboard::managed_mentor( 7 ), 7 );
ck( 'managed_mentor for an Administrator on their own card', WPCPM_Mentors_Dashboard::managed_mentor( 1 ), 0 );

foreach ( array( false, true ) as $site ) {
	$GLOBALS['site'] = $site;
	foreach ( array( 7 => 7, 8 => ( $site ? 0 : 8 ), 9 => ( $site ? 9 : 0 ), 999 => 0, 0 => 0 ) as $asked => $expected ) {
		$_GET = array( 'wpcpm_mentor' => (string) $asked );
		ck( 'requested mentor ' . $asked . ' with site gates ' . (int) $site, WPCPM_Mentors_Dashboard::requested_mentor(), $expected );
	}
}
$_GET = array( 'wpcpm_mentor' => array( 7 ) );
ck( 'an array does not name a mentor', WPCPM_Mentors_Dashboard::requested_mentor(), 0 );
$_GET = array();
ck( 'no selection requests no mentor', WPCPM_Mentors_Dashboard::requested_mentor(), 0 );
$_GET = array( 'wpcpm_mentor' => '7' );
$GLOBALS['manage'] = false;
$GLOBALS['me'] = 8;
ck( 'a non-manager cannot request another mentor', WPCPM_Mentors_Dashboard::requested_mentor(), 0 );
$GLOBALS['site'] = false;
// The mentor the page shows, as its drawing asks.
$resolve = new ReflectionMethod( 'WPCPM_Mentors_Dashboard', 'resolve_mentor' );
if ( PHP_VERSION_ID < 80100 ) { $resolve->setAccessible( true ); }
$shown_mentor = static function () use ( $resolve ) { return $resolve->invoke( null, wp_get_current_user(), current_user_can( WPCPM_Roles::CAP_MANAGE ) ); };
ck( 'a mentor still resolves to their own card', $shown_mentor(), $other );
$GLOBALS['manage'] = true;
$GLOBALS['me'] = 1;
ck( 'an Administrator resolves the selected mentor', $shown_mentor(), $mentor );
$_GET = array( 'wpcpm_mentor' => '999' );
ck( 'an invalid selection keeps the existing fallback', $shown_mentor(), $mentor );

echo $failed ? "$failed of $checks checks failed\n" : "all passed ($checks checks)\n";
exit( $failed ? 1 : 0 );
