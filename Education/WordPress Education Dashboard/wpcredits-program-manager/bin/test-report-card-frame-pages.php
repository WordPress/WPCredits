<?php
/**
 * The Report Cards' guides and updates: readers, menus, surfaces and selected accounts.
 *
 * Run: php bin/test-report-card-frame-pages.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']    = array();
$GLOBALS['manage']  = false;
$GLOBALS['current'] = null;
$GLOBALS['support'] = false;
$GLOBALS['req']     = array();

function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_email( $s ) { return (string) $s; }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function add_action() {}
function add_filter() {}
function apply_filters( $tag, $value ) { return $value; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function get_post_status( $id ) { return 'publish'; }
// A published local guide for the menu.
function get_page_by_path( $path, $output = null, $type = 'page' ) {
	if ( ! in_array( $path, array( 'mentor-guide', 'student-guide', 'institution-guide' ), true ) ) {
		return null;
	}
	$own              = new WP_Post();
	$own->ID          = 700;
	$own->post_name   = $path;
	$own->post_type   = 'page';
	$own->post_status = 'publish';
	return $own;
}
function get_users( $args = array() ) { return array(); }
function get_user_by( $field, $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function absint( $v ) { return abs( (int) $v ); }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img alt="">'; }
function wp_list_pluck( $list, $field ) { return array_map( static function ( $item ) use ( $field ) { return $item->$field; }, $list ); }

// An update keeps its own address.
function get_permalink( $post = 0 ) { return $post instanceof WP_Post ? 'https://example.test/' . $post->post_name . '/' : 'https://example.test/example-card/'; }
function get_the_date( $format, $post ) { return 'November 1, 2026'; }
function get_post_time( $format, $gmt, $post ) { return '2026-11-01T09:00:00+00:00'; }

// The reader and the request.
function wp_get_current_user() { return $GLOBALS['current'] instanceof WP_User ? $GLOBALS['current'] : new WP_User( 0 ); }
function get_current_user_id() { return wp_get_current_user()->ID; }
function is_user_logged_in() { return wp_get_current_user()->exists(); }
function current_user_can( $c ) { return WPCPM_Roles::CAP_MANAGE === $c && (bool) $GLOBALS['manage']; }
function user_can( $user, $cap ) { return WPCPM_Roles::CAP_MANAGE === $cap && (bool) $GLOBALS['manage']; }
function get_theme_support( $feature ) { return 'wpcpm-dashboard-frame' === $feature ? $GLOBALS['support'] : false; }
function is_admin() { return false; }
function is_feed() { return false; }
function doing_filter( $hook ) { return false; }
function is_singular( $type = '' ) { return isset( $GLOBALS['req']['post'] ) && $GLOBALS['req']['post'] instanceof WP_Post && $type === $GLOBALS['req']['post']->post_type; }
function in_the_loop() { return true; }
function is_main_query() { return true; }
function get_post() { return $GLOBALS['req']['post'] ?? null; }
function get_queried_object_id() { return get_post() instanceof WP_Post ? get_post()->ID : 0; }

$GLOBALS['umeta'] = array();
function get_user_meta( $id, $key, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); return true; }

$GLOBALS['styles']  = array();
$GLOBALS['scripts'] = array();
function wp_style_is( $h, $list = 'enqueued' ) { return isset( $GLOBALS['styles'][ $h ] ); }
function wp_register_style( $h, $src, $deps = array(), $ver = false ) { $GLOBALS['styles'][ $h ] = true; $GLOBALS['style_deps'][ $h ] = $deps; }
function wp_enqueue_style( $h ) {}
function wp_script_is( $h, $list = 'enqueued' ) { return isset( $GLOBALS['scripts'][ $h ] ); }
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) { $GLOBALS['scripts'][ $h ] = true; }
function wp_enqueue_script( $h ) {}
function wp_localize_script( $h, $name, $data ) { return true; }

function add_query_arg( ...$a ) {
	$set = is_array( $a[0] ) ? $a[0] : array( $a[0] => $a[1] );
	$url = is_array( $a[0] ) ? (string) ( $a[1] ?? '' ) : (string) ( $a[2] ?? '' );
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
	public $ID;
	public $user_login;
	public $roles = array();
	public $display_name = 'Example Reader';
	public $user_email = 'averyveryveryverylongmailboxname1234@example.org';
	public function __construct( $id = 0, $login = '' ) {
		$this->ID         = (int) $id;
		$this->user_login = (string) $login;
	}
	public function exists() { return $this->ID > 0; }
}

class WP_Post {
	public $ID = 0, $post_title = '', $post_name = '', $post_type = 'post', $post_parent = 0, $post_status = 'publish', $level = 'public', $category = true, $blocked = false;
}


class WPCPM_Settings_Screen { const GUIDE_PAGE_PATH = 'administrator-guide'; }
class WPCPM_Handbook_Assistant {
	const SLACK_PROGRAM = 'https://example.test/slack/program';
	const MENTOR_GUIDE_PATH = 'mentor-guide';
	const STUDENT_GUIDE_PATH = 'student-guide';
	const INSTITUTION_GUIDE_PATH = 'institution-guide';
	public static function guides() {
		return array(
			'mentor' => array( 'label' => 'Mentor guide', 'url' => 'https://example.test/mentor-guide/' ),
			'student' => array( 'label' => 'Student guide', 'url' => 'https://example.test/student-guide/' ),
		);
	}
	public static function is_available() { return false; }
}
class WPCPM_People {
	public static function on_site() { return $GLOBALS['site'] ?? false; }
	public static function has_card( $user = null ) { return in_array( WPCPM_Roles::id_of( WPCPM_Roles::resolve_user( $user ) ), $GLOBALS['site_students'] ?? array(), true ); }
	public static function is_mentor( $user = null ) { return in_array( WPCPM_Roles::id_of( WPCPM_Roles::resolve_user( $user ) ), $GLOBALS['site_mentors'] ?? array(), true ); }
	public static function mentees_of( $id ) { return WPCPM_Mentors_Dashboard::mentees_copy( $id ); }
}
class WPCPM_Mentors_Sync { const META_RECORD_ID = 'mentor_record'; const META_MENTEES = 'mentees'; }
class WPCPM_Students_Sync {
	const META_RECORD_ID = 'student_record';
	public static function get_program( $id ) { return array(); }
	public static function get_mentor( $id ) { return array(); }
}
class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'UTC' ); }
	public static function is_published( $id ) { return true; }
}
class WPCPM_Mentor_Notes {
	const AUDIENCE_MENTOR = 'mentor';
	public static function get_notes( $record, $audience ) { return array(); }
	public static function anchor( $record ) { return 'wpcpm-student-' . $record; }
}
class WPCPM_Mentor_Calls {
	public static function for_mentor( $id, $future ) { return $GLOBALS['mentor_calls'][ $id ] ?? array(); }
	public static function for_student( $id, $future ) { return $GLOBALS['student_calls'][ $id ] ?? array(); }
	public static function details( $call ) { return $call; }
	public static function format_range( $start, $end, $zone ) { return gmdate( 'F j, Y H:i', $start ) . ' to ' . gmdate( 'H:i', $end ); }
	public static function mentor_for_student( $id ) { return null; }
}
class WPCPM_Group_Sessions {
	public static function for_mentor( $id ) { return array(); }
	public static function for_student( $id ) { return array(); }
}
class WPCPM_Student_Checklist { public static function applies( $user ) { return false; } }
class WPCPM_Student_Feedback { public static function waiting_forms( $user, $program ) { return $GLOBALS['feedback_forms'][ $user->ID ] ?? array(); } }
class WPCPM_Student_Report_Form { public static function hours_unlogged( $user, $program ) { return false; } public static function code_row( $id ) { return null; } }
class WPCPM_Tutor { public static function shows_card( $student, $viewer, $manage ) { return false; } }
class WPCPM_Sponsor_Event_List { public static function shows( $user ) { return false; } }
class WPCPM_Sponsor_Tools {
	const AUDIENCE_MENTORS = 'mentors'; const AUDIENCE_STUDENTS = 'students';
	public static function offers_for( $audience, $user ) { return array(); }
	public static function enabled( $audience ) { return false; }
}
class WPCPM_Administrators_Dashboard {
	const VIEW_UPDATES = 'updates';
	public static function menu_args( $view ) { return array( 'page' => 'administrator-' . $view ); }
}
class WPCPM_Sponsors_Dashboard {
	const FRAME_PAGE = 'sponsor'; const VIEW_UPDATES = 'updates';
	public static function requested_record() { return ''; }
}
class WPCPM_Institutions_Dashboard {
	const FRAME_PAGE = 'institution'; const VIEW_UPDATES = 'updates';
	public static function requested_record() { return ''; }
	public static function is_member() { return 'Example Institution' === wp_get_current_user()->user_login; }
}
class WPCPM_Sponsor_Members {
	public static function is_member() { return 'Example Sponsor' === wp_get_current_user()->user_login; }
}
$GLOBALS['surfaces'] = array();
class WPCPM_Icons {
	public static function svg( $name, $size ) { $GLOBALS['surfaces'][] = WPCPM_UI::surface(); return '<svg></svg>'; }
}
class WP_Term { public $term_id = 1; }
function get_term_by( $field, $value, $taxonomy ) { return new WP_Term(); }
function get_term_children( $id, $taxonomy ) { return array( 2 ); }
function has_term( $terms, $taxonomy, $post ) { return $post->category; }
function get_posts( $args ) { return array_slice( $GLOBALS['posts'] ?? array(), $args['offset'], $args['numberposts'] ); }
class WPCPM_Content_Access {
	const LEVEL_STUDENTS_MENTORS = 'students_mentors';
	public static function get_level( $post ) { return $post->level; }
	public static function can_view( $post ) {
		return ! $post->blocked && ( 'public' === $post->level || current_user_can( WPCPM_Roles::CAP_MANAGE ) || in_array( $post->level, wp_get_current_user()->roles, true ) || ( self::LEVEL_STUDENTS_MENTORS === $post->level && ( WPCPM_Mentors_Dashboard::is_mentor() || WPCPM_Students_Dashboard::is_student() ) ) );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-updates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrator-guide-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrator-updates-view.php';
WPCPM_UI::set_live( array() );

$checks = 0;
$failed = 0;
function ck( $label, $actual, $expected ) {
	global $checks, $failed;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$failed;
	echo "FAIL $label\n     expected: " . var_export( $expected, true ) . "\n     actual: " . var_export( $actual, true ) . "\n";
}
function has( $html, $needle ) { return false !== strpos( $html, $needle ); }
function reader( $id, $get = array(), $support = null ) {
	$GLOBALS['current'] = $GLOBALS['users'][ $id ] ?? new WP_User( 0 );
	$GLOBALS['manage'] = 3 === $id;
	$GLOBALS['support'] = null === $support ? array( array( 'mentor-guide', 'student-guide', 'mentor-updates', 'student-updates', 'administrator-updates' ) ) : $support;
	$GLOBALS['surfaces'] = array();
	$_GET = $get;
	WPCPM_Mentors_Dashboard::forget();
	WPCPM_Students_Dashboard::forget();
	foreach ( array( 'WPCPM_Administrator_Guide_View', 'WPCPM_Administrator_Updates_View' ) as $class ) {
		$drawn = new ReflectionProperty( $class, 'drawn' );
		if ( PHP_VERSION_ID < 80100 ) { $drawn->setAccessible( true ); }
		$drawn->setValue( null, false );
	}
}
function post_fixture( $id, $slug, $level = 'public', $status = 'publish', $category = true, $blocked = false ) {
	$post = new WP_Post();
	$post->ID = $id; $post->post_name = $slug; $post->post_title = 'Example ' . str_repeat( 'update', 12 ) . ' ' . $id;
	$post->level = $level; $post->post_status = $status; $post->category = $category; $post->blocked = $blocked;
	return $post;
}
// The layout harness draws its own frame around a kept case, so only what the page puts in the frame's main area is kept.
function keep_case( $name, $html, $surface ) {
	if ( ! function_exists( 'wpcpm_layout_keep' ) ) { return; }
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	$main = ( new DOMXPath( $doc ) )->query( '//*[contains(concat(" ", normalize-space(@class), " "), " wpcpm-frame__main ")]' )->item( 0 );
	$inner = '';
	foreach ( $main ? $main->childNodes : array() as $node ) { $inner .= $doc->saveHTML( $node ); }
	ck( "kept case $name has the frame's main area", '' !== trim( $inner ), true );
	wpcpm_layout_keep( $name, $inner, $surface );
}
function current_menu_label( $html ) {
	preg_match( '#<a[^>]*class="wpcpm-frame__item[^>]*aria-current="page"[^>]*>.*?<span class="wpcpm-frame__label">([^<]*)</span>#s', $html, $found );
	return $found[1] ?? '';
}
$GLOBALS['users'] = array();
foreach ( array( 1 => 'Examplementorwithaveryveryverylongnamexy', 2 => 'Examplestudentwithaveryveryverylongnamex', 3 => 'Example Administrator', 4 => 'Example Both', 5 => 'Example Other', 6 => 'Example Sponsor', 7 => 'Example Institution' ) as $id => $name ) {
	$user = new WP_User( $id, $name ); $user->display_name = $name;
	$user->roles = 1 === $id ? array( WPCPM_Roles::ROLE_MENTOR ) : ( 2 === $id ? array( WPCPM_Roles::ROLE_STUDENT ) : ( 4 === $id ? array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_STUDENT ) : array() ) );
	$GLOBALS['users'][ $id ] = $user;
}
$GLOBALS['opts'][ WPCPM_Mentors_Dashboard::OPT_PAGE ] = 100;
$GLOBALS['opts'][ WPCPM_Students_Dashboard::OPT_PAGE ] = 101;
// Long menu fixtures are shared by every kept guide and update drawing.
$mentees = array();
for ( $i = 1; $i <= 19; ++$i ) {
	$mentees[] = array(
		'record_id' => 'recEXAMPLE' . $i,
		'name' => 'Examplestudentwithaveryveryverylongnamex',
		'email' => 'averyveryveryverylongmailboxname1234@example.org',
		'is_past' => $i > 13,
	);
}
foreach ( array( 1, 4 ) as $id ) { $GLOBALS['umeta'][ $id ][ WPCPM_Mentors_Sync::META_MENTEES ] = $mentees; }
$calls = array();
$now = time();
for ( $i = 1; $i <= 4; ++$i ) {
	$calls[] = array( 'id' => $i, 'start' => $now + $i * DAY_IN_SECONDS, 'end' => $now + $i * DAY_IN_SECONDS + 1800, 'name' => 'Examplestudentwithaveryveryverylongnamex', 'is_group' => false );
}
foreach ( array( 1, 4 ) as $id ) { $GLOBALS['mentor_calls'][ $id ] = $calls; }
$forms = array();
for ( $i = 1; $i <= 3; ++$i ) { $forms[] = array( 'key' => 'example-' . $i, 'title' => 'Example feedback form ' . $i ); }
foreach ( array( 2, 4 ) as $id ) {
	$GLOBALS['student_calls'][ $id ] = $calls;
	$GLOBALS['feedback_forms'][ $id ] = $forms;
}
$may_read = new ReflectionMethod( 'WPCPM_Administrator_Guide_View', 'may_read' );
if ( PHP_VERSION_ID < 80100 ) { $may_read->setAccessible( true ); }
foreach ( array( 'mentor' => 1, 'student' => 2 ) as $audience => $owner ) {
	$guide = post_fixture( 200 + $owner, $audience . '-guide' ); $guide->post_type = 'page';
	foreach ( array( 0, 1, 2, 3, 4, 5, 6, 7 ) as $id ) {
		reader( $id );
		$allowed = in_array( $id, array( $owner, 3, 4 ), true );
		ck( "$audience guide permission reader $id", $may_read->invoke( null, $audience ), $allowed );
		ck( "$audience guide frame reader $id", WPCPM_Administrator_Guide_View::frame_for( $guide ), $allowed ? $audience . '-guide' : '' );
		$GLOBALS['req']['post'] = $guide;
		$html = WPCPM_Administrator_Guide_View::filter_content( '<p>Example guide content.</p>' );
		ck( "$audience guide filter reader $id", has( $html, 'wpcpm-frame--' . $audience . '-guide' ), $allowed );
	}
	reader( $owner, array(), false );
	ck( "$audience guide without theme name", WPCPM_Administrator_Guide_View::frame_for( $guide ), '' );
	foreach ( array( $owner, 3 ) as $id ) {
		reader( $id, array( 'mentor' === $audience ? 'wpcpm_mentor' : 'wpcpm_student_view' => $owner ) );
		$html = WPCPM_Administrator_Guide_View::render( '<h2>Example start</h2><p>Example guide content.</p><h2>Example reference</h2>', '', $audience . '-guide' );
		ck( "$audience guide rendered frame reader $id", has( $html, 'wpcpm-frame--' . $audience . '-guide' ), true );
		ck( "$audience guide current menu reader $id", current_menu_label( $html ), ucfirst( $audience ) . ' guide' );
		ck( "$audience guide surface reader $id", array_values( array_unique( $GLOBALS['surfaces'] ) ), array( 'report-cards' ) );
		ck( "$audience guide restores surface reader $id", WPCPM_UI::surface(), '' );
		ck( "$audience guide menu waiting count reader $id", has( $html, 'mentor' === $audience ? '>13 pending<' : '>3 pending<' ), $id === $owner );
		keep_case( "$audience-guide-reader-$id", $html, $audience );
	}
}

$mentor = post_fixture( 301, 'example-mentor-update', WPCPM_Roles::ROLE_MENTOR );
$student = post_fixture( 302, 'example-student-update', WPCPM_Roles::ROLE_STUDENT );
$shared = post_fixture( 303, 'example-shared-update', WPCPM_Content_Access::LEVEL_STUDENTS_MENTORS );
$public = post_fixture( 304, 'example-public-update' );
$GLOBALS['posts'] = array( $mentor, $student, $shared, $public );
foreach ( array( 0, 1, 2, 3, 4, 5, 6, 7 ) as $id ) {
	reader( $id );
	foreach ( array( $mentor, $student, $shared, $public ) as $post ) {
		$expected = '';
		if ( 1 === $id || 4 === $id ) { $expected = $post === $student ? ( 4 === $id ? 'student' : '' ) : 'mentor'; }
		if ( 2 === $id ) { $expected = $post === $mentor ? '' : 'student'; }
		// An Administrator reads it in the card's frame too: the mentors' before the students', and one their own
		// dashboard lists stays there.
		if ( 3 === $id ) { $expected = $post === $public ? 'administrator' : ( $post === $student ? 'student' : 'mentor' ); }
		ck( "update audience reader $id post $post->ID", WPCPM_Administrator_Updates_View::audience_of( $post ), $expected );
	}
}
foreach ( array( 'mentor' => array( 1, 'wpcpm_mentor', $mentor ), 'student' => array( 2, 'wpcpm_student_view', $student ) ) as $audience => $fixture ) {
	list( $owner, $arg, $post ) = $fixture;
	foreach ( array( $owner, 3 ) as $id ) {
		$get = array( $arg => $owner ); reader( $id, $get );
		ck( "$audience update audience selected reader $id", WPCPM_Administrator_Updates_View::audience_of( $post ), $audience );
		ck( "$audience public update audience selected reader $id", WPCPM_Administrator_Updates_View::audience_of( $public ), $audience );
		$GLOBALS['req']['post'] = $post;
		$html = WPCPM_Administrator_Updates_View::filter_content( '<p>Example update content.</p>' );
		ck( "$audience update filter frame reader $id", has( $html, 'wpcpm-frame--' . $audience . '-updates' ), true );
		ck( "$audience update current menu reader $id", current_menu_label( $html ), 'Program updates' );
		ck( "$audience update surface reader $id", array_values( array_unique( $GLOBALS['surfaces'] ) ), array( 'report-cards' ) );
		ck( "$audience update restores surface reader $id", WPCPM_UI::surface(), '' );
		ck( "$audience update post before list reader $id", strpos( $html, 'Example update content.' ) < strpos( $html, 'data-wpcpm-guide-contents' ), true );
		ck( "$audience update list excludes other audience reader $id", has( $html, ( $post === $mentor ? $student : $mentor )->post_name . '/' ), false );
		preg_match_all( '#class="wpcpm-guide__link wpcpm-guide__link--post" href="([^"]+)"#', $html, $links );
		ck( "$audience update list length reader $id", count( $links[1] ), 3 );
		foreach ( array( 0, 1, 2 ) as $n ) {
			$url = $links[1][ $n ] ?? '';
			ck( "$audience update selected account link $n reader $id", has( $url, $arg . '=' . $owner ), 3 === $id );
		}
		ck( "$audience update keeps one heading reader $id", substr_count( $html, '<h1' ), 1 );
		ck( "$audience update menu waiting count reader $id", has( $html, 'mentor' === $audience ? '>13 pending<' : '>3 pending<' ), $id === $owner );
		keep_case( "$audience-updates-reader-$id", $html, $audience );
	}
	reader( $owner, array(), false );
	ck( "$audience update without theme name", WPCPM_Administrator_Updates_View::audience_of( $post ), '' );
	// With no account chosen, or one that is nobody's card, an Administrator still has the menu, and no link names an account.
	foreach ( array( 'no selection' => array(), 'invalid selection' => array( $arg => 5 ) ) as $case => $get ) {
		reader( 3, $get );
		ck( "$audience update $case", WPCPM_Administrator_Updates_View::audience_of( $post ), $audience );
		$GLOBALS['req']['post'] = $post;
		$html = WPCPM_Administrator_Updates_View::filter_content( '<p>Example update content.</p>' );
		ck( "$audience update $case frame", has( $html, 'wpcpm-frame--' . $audience . '-updates' ), true );
		ck( "$audience update $case menu", current_menu_label( $html ), 'Program updates' );
		ck( "$audience update $case names no account", has( $html, $arg . '=' ), false );
		ck( "$audience update $case keeps the post", has( $html, 'Example update content.' ), true );
	}
	reader( $owner );
	foreach ( array( post_fixture( 400, 'example-private', $post->level, 'private' ), post_fixture( 401, 'example-draft', $post->level, 'draft' ), post_fixture( 402, 'example-other-category', $post->level, 'publish', false ), post_fixture( 403, 'example-blocked', $post->level, 'publish', true, true ) ) as $hidden ) {
		ck( "$audience unlisted post $hidden->ID", WPCPM_Administrator_Updates_View::audience_of( $hidden ), '' );
		$GLOBALS['req']['post'] = $hidden;
		ck( "$audience unlisted content stays filtered $hidden->ID", WPCPM_Administrator_Updates_View::filter_content( '<p>Example access result.</p>' ), '<p>Example access result.</p>' );
	}
}
// The site's record replaces stale roles for the frame's readers.
$GLOBALS['site'] = true;
foreach ( array( 'mentor' => 1, 'student' => 2 ) as $audience => $owner ) {
	$GLOBALS['site_mentors'] = 'mentor' === $audience ? array( 5 ) : array();
	$GLOBALS['site_students'] = 'student' === $audience ? array( 5 ) : array();
	$guide = post_fixture( 200 + $owner, $audience . '-guide' ); $guide->post_type = 'page';
	foreach ( array( 5 => true, $owner => false ) as $id => $allowed ) {
		reader( $id );
		ck( "$audience site guide permission reader $id", $may_read->invoke( null, $audience ), $allowed );
		ck( "$audience site guide frame reader $id", WPCPM_Administrator_Guide_View::frame_for( $guide ), $allowed ? $audience . '-guide' : '' );
		ck( "$audience site update audience reader $id", WPCPM_Administrator_Updates_View::audience_of( $public ), $allowed ? $audience : '' );
	}
}
$GLOBALS['site'] = false;
unset( $GLOBALS['styles'][ WPCPM_Administrator_Guide_View::STYLE ] );
WPCPM_Administrator_Guide_View::register_assets();
ck( 'a guide and an update bring the sheet with the icons\' and the buttons\' own rules, which the theme no longer brings along (1.123.180)', $GLOBALS['style_deps'][ WPCPM_Administrator_Guide_View::STYLE ] ?? null, array( WPCPM_Mentors_Dashboard::STYLE, WPCPM_Dashboard_Frame::STYLE ) );
$css = file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/administrator-guide.css' );
ck( 'phone update order is scoped to the two Report Cards', (bool) preg_match( '/@container wpcpm-main \( max-width: 959px \).*?\.wpcpm-frame--mentor-updates.*?\.wpcpm-frame--student-updates.*?grid-template-areas:\s*"head"\s*"body"\s*"contents"/s', $css ), true );
echo $failed ? "$failed of $checks checks failed\n" : "all passed ($checks checks)\n";
exit( $failed ? 1 : 0 );
