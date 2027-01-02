<?php
/**
 * The Student Report Card's My mentor view: the mentor's card and the calendar under it.
 *
 * - No mentor assigned prints the existing empty sentence, with no face, callout, button or links.
 * - With a mentor: 56px face (initials under the photo), breakable name, job line and location on record,
 *   teams as status tags, next-call callout in the reader's time zone with an optional meeting link,
 *   secondary Book a call / Book another call button to the calendar anchor while bookable, and one line
 *   of links on record (Email, Slack, WordPress.org, Website, GitHub).
 * - An Administrator reads third person ("Next call:") in their own time zone.
 * - The calendar (My mentor call) follows the card unchanged, without the sponsor events list.
 * - The drawings go to the layout harness on the surface `student`.
 *
 * Run: php bin/test-student-report-mentor.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']          = array(
	'wpcpm_student_page_id' => 7,
	'date_format'           => 'F j, Y',
	'time_format'           => 'H:i',
);
$GLOBALS['users']         = array();
$GLOBALS['uid']           = 0;
$GLOBALS['caps']          = false;
$GLOBALS['umeta']         = array();
$GLOBALS['program']       = array( 'status' => 'WordPress Credits Program 150h' );
$GLOBALS['mentor']        = array();
$GLOBALS['mentor_user']   = null;
$GLOBALS['calls']         = array();
$GLOBALS['call_details']  = array();
$GLOBALS['not_bookable']  = '';
$GLOBALS['meeting_place'] = '';
$GLOBALS['zones']         = array();
$GLOBALS['support']       = array( 'student' );
$GLOBALS['calendar']      = array();
$GLOBALS['enqueued']      = array();
$GLOBALS['registered']    = array();

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $roles = array();
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID, $post_status = 'publish';
	public function __construct( $id = 0 ) { $this->ID = $id; }
}

function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function wp_kses_post( $s ) { return (string) $s; }
function wp_kses( $s, $a = array() ) { return (string) $s; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function shortcode_atts( $pairs, $atts, $sc = '' ) { return array_merge( $pairs, is_array( $atts ) ? array_intersect_key( $atts, $pairs ) : array() ); }
function number_format_i18n( $n ) { return number_format( (float) $n, 0, '.', ',' ); }
function wp_enqueue_style( $h ) {}
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function wp_register_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_script( $h, $s, $d = array(), $v = false, $f = false ) { $GLOBALS['registered'][ $h ] = array( 'src' => $s ); }
function wp_script_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['enqueued'], true ); }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function wp_get_current_user() { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ $GLOBALS['uid'] ] : new WP_User( 0 ); }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function current_user_can( $cap ) { return (bool) $GLOBALS['caps']; }
function get_user_by( $f, $v ) { return isset( $GLOBALS['users'][ (int) $v ] ) ? $GLOBALS['users'][ (int) $v ] : false; }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ( 'first_name' === $k ? 'Example' : '' ); }
function get_users( $args = array() ) { return array_values( array_filter( $GLOBALS['users'], function ( $u ) { return in_array( 'wpcpm_student', $u->roles, true ); } ) ); }
function human_time_diff( $from, $to = 0 ) { return '2 hours'; }
function wp_login_url( $r = '' ) { return 'https://example.test/wp-login.php'; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img class="wpcpm-frame__avatar" alt="" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">'; }
function get_theme_support( $f ) { return 'wpcpm-dashboard-frame' === $f && array() !== $GLOBALS['support'] ? array( $GLOBALS['support'] ) : false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function get_post_status( $id ) { return 7 === (int) $id ? 'publish' : false; }
function get_permalink( $post = 0 ) { return 'https://example.test/student-dashboard/'; }
function get_page_by_path( $path ) { return null; }
function get_queried_object_id() { return 7; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function wp_date( $format, $timestamp = null, $timezone = null ) {
	$dt = new DateTimeImmutable( '@' . (int) ( null === $timestamp ? time() : $timestamp ) );
	if ( $timezone instanceof DateTimeZone ) {
		$dt = $dt->setTimezone( $timezone );
	}
	return $dt->format( $format );
}
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function add_query_arg( ...$args ) {
	$set      = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url      = (string) ( is_array( $args[0] ) ? $args[1] : $args[2] );
	$fragment = '';
	if ( false !== ( $hash = strpos( $url, '#' ) ) ) {
		$fragment = substr( $url, $hash );
		$url      = substr( $url, 0, $hash );
	}
	$query = array();
	if ( false !== ( $mark = strpos( $url, '?' ) ) ) {
		parse_str( substr( $url, $mark + 1 ), $query );
		$query = array_map( function ( $value ) { return urlencode( (string) $value ); }, $query );
		$url   = substr( $url, 0, $mark );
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
	const CAP_MANAGE   = 'wpcpm_manage';
	const ROLE_STUDENT = 'wpcpm_student';
	public static function user_has_role( $user, $role ) { return $user instanceof WP_User && in_array( $role, $user->roles, true ); }
	public static function resolve_user( $user = null ) {
		if ( $user instanceof WP_User ) { return $user; }
		if ( is_numeric( $user ) ) { return get_user_by( 'id', $user ); }
		return wp_get_current_user();
	}
}
class WPCPM_Students_Sync {
	const META_RECORD_ID = 'wpcpm_student_record';
	const META_UPDATED   = 'wpcpm_student_updated';
	const META_ACTIVE    = 'wpcpm_student_active';
	public static function get_program( $id ) { return $GLOBALS['program']; }
	public static function get_mentor( $id ) { return $GLOBALS['mentor']; }
}
class WPCPM_Dashboards {
	public static function nothing_to_show( $a, $m ) { return 'nothing'; }
	public static function render_switcher( array $args ) { echo '<!-- switcher -->'; }
}
class WPCPM_Two_Factor { public static function prompt( $u ) {} }
class WPCPM_Language { public static function picker( $user ) {} }
class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';
	public static function course_url( $s ) { return ''; }
	public static function label( $s ) { return (string) $s; }
	public static function track( $s ) { return ''; }
	public static function program_field( $s, $u = 0 ) { return array( 'label' => 'Program', 'value' => '' ); }
	public static function course_status( $s, $u = 0 ) { return (string) $s; }
}
class WPCPM_Mentors_Dashboard {
	const STYLE = 'wpcpm-dashboard';
	public static function avatar_url( $username, $email, $size = 64 ) {
		if ( '' !== trim( (string) $username ) ) {
			return 'https://wordpress.org/grav-redirect.php?user=' . rawurlencode( (string) $username ) . '&s=' . (int) $size . '&d=mm';
		}
		return '' !== trim( (string) $email ) ? 'https://secure.gravatar.com/avatar/example?s=' . (int) $size . '&d=mm' : '';
	}
	public static function slack_url() { return 'https://make.wordpress.org/chat/'; }
	// As the real one: the address of the username's page, or the address kept when there is no username.
	public static function wporg_profile_url( $username, $raw ) {
		return '' !== trim( (string) $username ) ? 'https://profiles.wordpress.org/' . rawurlencode( (string) $username ) . '/' : trim( (string) $raw );
	}
	public static function __callStatic( $n, $a ) { return ''; }
}
class WPCPM_Mentors_Sync { public static function resolve_stored( $v, $k = '' ) { return ''; } }
class WPCPM_Contribution_Teams {
	public static function links( $team ) { return '<a href="https://make.wordpress.org/example/">' . esc_html( $team ) . '</a>'; }
	public static function __callStatic( $n, $a ) { return ''; }
}
class WPCPM_Content_Access { const META_KEY = 'wpcpm_access'; }
class WPCPM_Settings { public static function get_value( $k, $d = '' ) { return $d; } }
class WPCPM_Student_Report_Form {
	public static function render( $s, $p ) {}
	public static function render_hours( $s, $p ) {}
	public static function enrollment_key( $id ) { return ''; }
	public static function shown_key( $id ) { return ''; }
	public static function tracks_of( $id ) { return array(); }
	public static function hours_unlogged( $s, $p ) { return false; }
	public static function code_row( $id ) { return null; }
}
class WPCPM_Student_Feedback {
	public static function render( $s, $p ) {}
	public static function waiting_forms( $s, $p ) { return array(); }
}
class WPCPM_Student_Checklist {
	public static function applies( $s ) { return false; }
	public static function open_count( $s ) { return 0; }
	public static function summary( $s ) { return ''; }
	public static function report_started( $id ) { return true; }
	public static function render( $s, $v ) { return ''; }
}
class WPCPM_Mentor_Calls {
	public static function mentor_for_student( $id ) { return $GLOBALS['mentor_user']; }
	public static function for_student( $id, $upcoming = true ) { return $GLOBALS['calls']; }
	public static function details( WP_Post $call ) {
		return isset( $GLOBALS['call_details'][ $call->ID ] ) ? $GLOBALS['call_details'][ $call->ID ] : array();
	}
	public static function why_not_bookable( $student_id, $mentor = null, $limit = true ) {
		return (string) $GLOBALS['not_bookable'];
	}
	public static function format_range( $start, $end, DateTimeZone $zone ) {
		return wp_date( 'F j, Y H:i', $start, $zone ) . ' to ' . wp_date( 'H:i', $end, $zone );
	}
}
class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function slots( $id, $days = 0 ) { return array(); }
	public static function viewer_timezone( $id ) {
		$name = isset( $GLOBALS['zones'][ (int) $id ] ) ? $GLOBALS['zones'][ (int) $id ] : 'UTC';
		return new DateTimeZone( $name );
	}
	public static function meeting_place( $mentor_id ) {
		return (string) $GLOBALS['meeting_place'];
	}
	public static function get( $mentor_id ) {
		return array( 'duration' => 30 );
	}
}
class WPCPM_Group_Sessions { public static function for_student( $id ) { return array(); } }
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
	const ANCHOR    = 'wpcpm-calls';
	public static function render_student( $s, $m, $lead = '', bool $events = true ) {
		$GLOBALS['calendar'][] = array( (int) $s->ID, $events );
		echo '<section class="wpcpm-student__section wpcpm-calls" id="wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3>' . $lead . '<!-- calendar --></section>';
	}
}
class WPCPM_Student_Flags {
	public static function student_notice( $student, $viewer, $now = 0 ) { return ''; }
	public static function may_say_talked( $id ) { return false; }
	public static function said_for( $id ) { return false; }
}
class WPCPM_Handbook_Assistant {
	const ARG                = 'wpcpm_ask';
	const MAX_LENGTH         = 300;
	const STUDENT_GUIDE_PATH = 'student-guide';
	public static function guides() { return array(); }
	public static function is_available() { return false; }
	public static function user_can_ask() { return false; }
	public static function page_url() { return ''; }
	public static function nonce_field() { return ''; }
}
class WPCPM_Sponsor_Tools {
	const AUDIENCE_STUDENTS = 'students';
	public static function enabled( $audience ) { return false; }
}
class WPCPM_Sponsor_Event_List {
	const BACK_STUDENT = 'student';
	public static function shows( $viewer ) { return false; }
}
class WPCPM_Tutor {
	public static function shows_card( $student, $viewer, $can_manage ) { return false; }
}
class WPCPM_Updates { public static function posts( $max = 5, $audience = '' ) { return array(); } }
class WPCPM_Start_Pages { public static function start_url() { return ''; } }
class WPCPM_People_Freeze { public static function card_line( $user = null ): string { return ''; } }
class WPCPM_People { public static function on_site() { return false; } }

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';

$GLOBALS['users'][1]  = new WP_User( 1, 'Admin Example', array( 'administrator' ) );
$GLOBALS['users'][20] = new WP_User( 20, 'Mentor Example', array( 'wpcpm_mentor' ) );
$GLOBALS['users'][30] = new WP_User( 30, 'Examplestudentwithaveryveryverylongnamex', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][30] = array( 'wpcpm_student_record' => 'recSTU30', 'wpcpm_student_updated' => time() - 60 );

$fail = 0;
$n    = 0;
function ck( $label, $got, $want ) {
	global $fail, $n;
	++$n;
	if ( $got === $want ) {
		echo "ok   $label\n";
		return;
	}
	++$fail;
	echo "FAIL $label\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}
function has( $html, $needle ) { return false !== strpos( (string) $html, $needle ); }
function keep( $name, $html ) {
	if ( function_exists( 'wpcpm_layout_keep' ) ) {
		$from = strpos( $html, '<div class="wpcpm-dashboard wpcpm-student' );
		$card = false === $from ? $html : preg_replace( '#(</div>){3}\s*$#', '', substr( $html, $from ) );
		wpcpm_layout_keep( $name, $card, 'student' );
	}
}
function render_mentor_view( int $viewer_id, bool $can_manage, array $get = array() ): string {
	$GLOBALS['uid']      = $viewer_id;
	$GLOBALS['caps']     = $can_manage;
	$GLOBALS['calendar'] = array();
	$_GET                = array_merge( array( 'wpcpm_view' => 'mentor' ), $get );
	WPCPM_Students_Dashboard::forget();
	return WPCPM_Students_Dashboard::render();
}
function reset_world(): void {
	$GLOBALS['mentor']        = array();
	$GLOBALS['mentor_user']   = null;
	$GLOBALS['calls']         = array();
	$GLOBALS['call_details']  = array();
	$GLOBALS['not_bookable']  = '';
	$GLOBALS['meeting_place'] = '';
	$GLOBALS['zones']         = array();
}

echo "=== No mentor assigned ===\n";
reset_world();
// The view's old branch, which these checks pin, drawn with every surface on but the Report Cards.
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$html = render_mentor_view( 30, false );
ck( 'no mentor: prints the card section with its heading and no legacy grid wrapper', array( has( $html, '<section class="wpcpm-student-mentor">' ), has( $html, '<h3 class="wpcpm-student-mentor__heading">My mentor</h3>' ), has( $html, 'wpcpm-student__grid' ) ), array( true, true, false ) );
ck( 'no mentor: prints the sentence of this page, which does not send the student to the page they are on', array( has( $html, 'No mentor is assigned to you yet. If an Administrator assigns you one, you see who it is here. To ask about a mentor, write to education@wordpressfoundation.org.' ), has( $html, 'under My mentor' ) ), array( true, false ) );
ck( 'no mentor: prints no face, callout, book button, links line or legacy table', array( has( $html, 'wpcpm-face' ), has( $html, 'wpcpm-callout' ), has( $html, 'Book a call' ), has( $html, 'Book another call' ), has( $html, 'wpcpm-student-mentor__links' ), has( $html, 'wpcpm-student__table' ) ), array( false, false, false, false, false, false ) );
$mentor_pos = strpos( $html, '<section class="wpcpm-student-mentor">' );
$calls_pos  = strpos( $html, 'id="wpcpm-module-calls"' );
ck( 'no mentor: the calendar follows the mentor card without sponsor events', array( false !== $mentor_pos && false !== $calls_pos && $mentor_pos < $calls_pos, $GLOBALS['calendar'] ), array( true, array( array( 30, false ) ) ) );
// The layout harness measures the view as it draws under the real switch, on the shared parts.
WPCPM_UI::set_live( null );
$none = render_mentor_view( 30, false );
keep( 'My mentor: no mentor assigned', $none );
ck( 'no mentor: one sentence, with the address as a link, and no line under the title about a calendar to book in', array(
	has( $none, '<p class="wpcpm-ui-list__empty">No mentor is assigned to you yet. If an Administrator assigns you one, you see who it is here. To ask about a mentor, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p>' ),
	has( $none, 'the calendar to book a call' ),
), array( true, false ) );

echo "\n=== Minimal mentor on record ===\n";
reset_world();
$GLOBALS['mentor'] = array( 'name' => 'Example Mentor' );
$html              = render_mentor_view( 30, false );
ck( 'minimal mentor: prints a 56px face with the initial and no img when no avatar URL exists', has( $html, '<span class="wpcpm-face wpcpm-face--56" aria-hidden="true"><span class="wpcpm-face__initials">E</span></span>' ), true );
ck( 'minimal mentor: prints the name and omits absent jobline, location, teams, callout, button and links', array(
	has( $html, '<p class="wpcpm-student-mentor__name">Example Mentor</p>' ),
	has( $html, 'wpcpm-student-mentor__jobline' ),
	has( $html, 'wpcpm-student-mentor__location' ),
	has( $html, 'wpcpm-student-mentor__teams' ),
	has( $html, 'wpcpm-callout' ),
	has( $html, 'wpcpm-student-mentor__actions' ),
	has( $html, 'wpcpm-student-mentor__links' ),
), array( true, false, false, false, false, false, false ) );

echo "\n=== Username-only mentor ===\n";
reset_world();
$GLOBALS['mentor'] = array(
	'username' => 'mentor-example',
	'profile'  => 'https://profiles.wordpress.org/mentor-example/',
);
$html = render_mentor_view( 30, false );
ck( 'username only: initials come from the handle without @ and the photo asks for d=blank', has( $html, '<span class="wpcpm-face wpcpm-face--56" aria-hidden="true"><span class="wpcpm-face__initials">m</span><img src="https://wordpress.org/grav-redirect.php?user=mentor-example&amp;s=112&amp;d=blank" alt="" width="56" height="56" loading="lazy" decoding="async"></span>' ), true );
ck( 'username only: displays @handle as the name and links WordPress.org', array( has( $html, '<p class="wpcpm-student-mentor__name">@mentor-example</p>' ), has( $html, 'WordPress.org <a href="https://profiles.wordpress.org/mentor-example/" target="_blank" rel="noopener noreferrer">@mentor-example</a>' ) ), array( true, true ) );

echo "\n=== Full mentor profile, teams as tags, and links in order ===\n";
reset_world();
$long_name  = 'Examplementorwithaveryveryverylongnamexy';
$long_email = 'averyveryveryverylongmailboxname1234@example.org';
$GLOBALS['mentor'] = array(
	'name'          => $long_name,
	'username'      => 'mentor-example',
	'avatar'        => 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
	'jobline'       => 'Support engineer at Example Co',
	'location'      => 'Example City, Exampleland',
	'teams'         => array( 'Polyglots', 'Training', 'Core' ),
	'email'         => $long_email,
	'slack'         => '@mentor-example',
	'profile'       => 'https://profiles.wordpress.org/mentor-example/',
	'website'       => 'https://example.org/mentor/',
	'website_label' => 'example.org/mentor',
	'github'        => 'https://github.com/mentor-example/',
);
$GLOBALS['mentor_user'] = $GLOBALS['users'][20];
$GLOBALS['not_bookable'] = '';
$html = render_mentor_view( 30, false );
ck( 'full mentor: face uses stored avatar at 56px', has( $html, '<span class="wpcpm-face wpcpm-face--56" aria-hidden="true"><span class="wpcpm-face__initials">E</span><img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" width="56" height="56" loading="lazy" decoding="async"></span>' ), true );
ck( 'full mentor: long name prints through WPCPM_UI::breakable()', has( $html, '<p class="wpcpm-student-mentor__name">' . WPCPM_UI::breakable( $long_name ) . '</p>' ), true );
ck( 'full mentor: job line and location print as today', array( has( $html, '<p class="wpcpm-student-mentor__jobline">Support engineer at Example Co</p>' ), has( $html, '<p class="wpcpm-student-mentor__location">Example City, Exampleland</p>' ) ), array( true, true ) );
ck( 'full mentor: teams print as one WPCPM_UI::tag() each, with no legacy badge or Teams prefix', array(
	has( $html, WPCPM_UI::tag( 'Polyglots' ) ),
	has( $html, WPCPM_UI::tag( 'Training' ) ),
	has( $html, WPCPM_UI::tag( 'Core' ) ),
	has( $html, 'wpcpm-badge' ),
	has( $html, 'wpcpm-mentor-card__teams-label' ),
), array( true, true, true, false, false ) );
ck( 'full mentor: no legacy contact table or Not set', array( has( $html, 'wpcpm-student__table' ), has( $html, 'Not set' ) ), array( false, false ) );
ck( 'full mentor: one line of links holds Email, Slack, WordPress.org, Website and GitHub with their URLs', array(
	has( $html, 'wpcpm-student-mentor__links' ),
	has( $html, 'Email <a href="mailto:' . $long_email . '">' . WPCPM_UI::breakable( $long_email ) . '</a>' ),
	has( $html, 'Slack <a href="https://make.wordpress.org/chat/" target="_blank" rel="noopener noreferrer">@mentor-example</a>' ),
	has( $html, 'WordPress.org <a href="https://profiles.wordpress.org/mentor-example/" target="_blank" rel="noopener noreferrer">@mentor-example</a>' ),
	has( $html, 'Website <a href="https://example.org/mentor/" target="_blank" rel="noopener noreferrer">example.org/mentor</a>' ),
	has( $html, 'GitHub <a href="https://github.com/mentor-example/" target="_blank" rel="noopener noreferrer">' . WPCPM_UI::breakable( 'github.com/mentor-example' ) . '</a>' ),
), array( true, true, true, true, true, true ) );
$links_pos = array(
	strpos( $html, 'Email <a ' ),
	strpos( $html, 'Slack <a ' ),
	strpos( $html, 'WordPress.org <a ' ),
	strpos( $html, 'Website <a ' ),
	strpos( $html, 'GitHub <a ' ),
);
ck( 'full mentor: links appear in exact order Email, Slack, WordPress.org, Website, GitHub', $links_pos[0] < $links_pos[1] && $links_pos[1] < $links_pos[2] && $links_pos[2] < $links_pos[3] && $links_pos[3] < $links_pos[4], true );
ck( 'no call booked and bookable: Book a call secondary button points to the calendar anchor', has( $html, '<a class="wpcpm-btn wpcpm-btn--secondary" href="#wpcpm-calls">Book a call</a>' ), true );
ck( 'no call booked: no callout', has( $html, 'wpcpm-callout' ), false );

echo "\n=== Partial links omit absent records ===\n";
reset_world();
$GLOBALS['mentor'] = array(
	'name'     => 'Example Mentor',
	'username' => 'mentor-example',
	'slack'    => '@mentor-example',
	'profile'  => 'https://profiles.wordpress.org/mentor-example/',
);
$GLOBALS['mentor_user']  = $GLOBALS['users'][20];
$GLOBALS['not_bookable'] = '';
$html                    = render_mentor_view( 30, false );
ck( 'partial links: only Slack and WordPress.org print, none of the absent three', array(
	has( $html, 'Slack <a ' ),
	has( $html, 'WordPress.org <a ' ),
	has( $html, 'Email ' ),
	has( $html, 'Website ' ),
	has( $html, 'GitHub ' ),
), array( true, true, false, false, false ) );
keep( 'My mentor: no call, bookable, minimal links', $html );

echo "\n=== The WordPress.org name is a link whenever it is known ===\n";
$wporg_link = 'WordPress.org <a href="https://profiles.wordpress.org/mentor-example/" target="_blank" rel="noopener noreferrer">@mentor-example</a>';
foreach ( array( 'no address kept' => null, 'an empty one' => '', 'an address with a mistake in it' => 'https://profiles.wordpres.org/mentor-example' ) as $kept => $address ) {
	reset_world();
	$GLOBALS['mentor'] = array_filter( array( 'name' => 'Example Mentor', 'username' => 'mentor-example', 'profile' => $address ), 'is_string' );
	ck( 'a mentor with a WordPress.org name and ' . $kept . ': the name leads to their profile', has( render_mentor_view( 30, false ), $wporg_link ), true );
}
reset_world();
$GLOBALS['mentor'] = array( 'name' => 'Example Mentor', 'username' => '', 'profile' => 'https://profiles.wordpress.org/mentor-example/' );
ck( 'a mentor with no WordPress.org name has no such line, as today', has( render_mentor_view( 30, false ), 'WordPress.org' ), false );

echo "\n=== Booked call callout, reader timezone, meeting link and Book another call ===\n";
reset_world();
$GLOBALS['mentor'] = array(
	'name'          => $long_name,
	'username'      => 'mentor-example',
	'avatar'        => 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
	'jobline'       => 'Examplejoblinewithaveryveryverylongwordxyz',
	'location'      => 'Exampleplacewithaveryveryveryverylongnamex',
	'teams'         => array( 'Polyglots', 'Training', 'Core' ),
	'email'         => $long_email,
	'slack'         => '@mentor-example',
	'profile'       => 'https://profiles.wordpress.org/mentor-example/',
	'website'       => 'https://example.org/mentor/',
	'website_label' => 'example.org/mentor',
	'github'        => 'https://github.com/mentor-example/',
);
$GLOBALS['mentor_user']   = $GLOBALS['users'][20];
$GLOBALS['not_bookable']  = '';
$GLOBALS['meeting_place'] = 'https://meet.example.org/room-123';
$GLOBALS['zones'][30]     = 'America/New_York';
$GLOBALS['zones'][1]      = 'Europe/Warsaw';

// Future timestamps, far ahead so they stay future: 2037-01-15 19:00 UTC (14:00 in America/New_York, 20:00 in Europe/Warsaw).
$call_start = gmmktime( 19, 0, 0, 1, 15, 2037 );
$call_end   = $call_start + 1800;
$later      = $call_start + 86400;

// Seed four calls: a finished past call, a group session, another mentor's call, a later call, and the soonest 1-to-1 call.
$GLOBALS['calls'] = array( new WP_Post( 101 ), new WP_Post( 102 ), new WP_Post( 103 ), new WP_Post( 104 ), new WP_Post( 105 ) );
$GLOBALS['call_details'] = array(
	101 => array( 'id' => 101, 'start' => time() - 7200, 'end' => time() - 5400, 'mentor_id' => 20, 'is_group' => false ),
	102 => array( 'id' => 102, 'start' => $call_start - 3600, 'end' => $call_start, 'mentor_id' => 20, 'is_group' => true ),
	103 => array( 'id' => 103, 'start' => $call_start - 1800, 'end' => $call_start, 'mentor_id' => 99, 'is_group' => false ),
	104 => array( 'id' => 104, 'start' => $later, 'end' => $later + 2700, 'mentor_id' => 20, 'is_group' => false ),
	105 => array( 'id' => 105, 'start' => $call_start, 'end' => $call_end, 'mentor_id' => 20, 'is_group' => false ),
);

$html = render_mentor_view( 30, false );
ck( 'booked call: callout prints Your next call with the soonest 1-to-1 call with this mentor in the student timezone', array(
	has( $html, '<div class="wpcpm-callout">' ),
	has( $html, 'Your next call: <strong><span class="wpcpm-ui-whole">January 15, 2037</span> <span class="wpcpm-ui-whole">14:00</span></strong> (America / New_York), 30 minutes.' ),
	has( $html, 'Next call:' ),
), array( true, true, false ) );
ck( 'booked call with meeting place: prints Open the meeting link in a new tab with the plugin new-tab words', array(
	has( $html, 'href="https://meet.example.org/room-123"' ),
	has( $html, 'target="_blank" rel="noopener noreferrer"' ),
	has( $html, 'Open the meeting link' ),
	has( $html, '(opens in a new tab)' ),
), array( true, true, true, true ) );
ck( 'booked call and still bookable: button says Book another call to the calendar anchor', array(
	has( $html, '<a class="wpcpm-btn wpcpm-btn--secondary" href="#wpcpm-calls">Book another call</a>' ),
	has( $html, '>Book a call<' ),
), array( true, false ) );
keep( 'My mentor: full card, booked call, long fixture', $html );

$GLOBALS['meeting_place'] = '';
$no_link = render_mentor_view( 30, false );
ck( 'booked call without meeting place: callout prints the sentence without Open the meeting link or new-tab words', array(
	has( $no_link, 'Your next call: <strong><span class="wpcpm-ui-whole">January 15, 2037</span> <span class="wpcpm-ui-whole">14:00</span></strong> (America / New_York), 30 minutes.' ),
	has( $no_link, 'Open the meeting link' ),
	has( $no_link, '(opens in a new tab)' ),
), array( true, false, false ) );

echo "\n=== Administrator viewing (third person and reader timezone) ===\n";
$GLOBALS['meeting_place'] = 'https://meet.example.org/room-123';
$admin_html = render_mentor_view( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'Administrator reads Next call in the student\'s timezone, as the calendar under it prints the call, never Your next call', array(
	has( $admin_html, 'Next call: <strong><span class="wpcpm-ui-whole">January 15, 2037</span> <span class="wpcpm-ui-whole">14:00</span></strong> (America / New_York), 30 minutes.' ),
	has( $admin_html, 'Your next call:' ),
	has( $admin_html, 'Open the meeting link' ),
), array( true, false, true ) );
keep( 'My mentor: Administrator viewing, booked call', $admin_html );
$kept_details                 = $GLOBALS['call_details'];
$GLOBALS['call_details'][101] = array( 'id' => 101, 'start' => time() - 600, 'end' => time() + 1200, 'mentor_id' => 20, 'is_group' => false );
ck( 'a call under way is still the next call, so its meeting link stays one press away', has( render_mentor_view( 30, false ), 'Your next call: <strong><span class="wpcpm-ui-whole">' . wp_date( 'F j, Y', time() - 600, new DateTimeZone( 'America/New_York' ) ) ), true );
$GLOBALS['call_details']      = $kept_details;

echo "\n=== Booking not allowed hides the button ===\n";
$GLOBALS['not_bookable'] = 'You already have a call booked. Cancel it if you need a different time.';
$blocked = render_mentor_view( 30, false );
ck( 'when why_not_bookable gives a reason, neither Book button prints while the callout stays', array(
	has( $blocked, 'wpcpm-callout' ),
	has( $blocked, 'Book a call' ),
	has( $blocked, 'Book another call' ),
), array( true, false, false ) );

$GLOBALS['calls']        = array();
$GLOBALS['not_bookable'] = 'Your mentor has not set their availability yet.';
$unpub = render_mentor_view( 30, false );
ck( 'with no call and availability unpublished, neither callout nor Book button prints', array(
	has( $unpub, 'wpcpm-callout' ),
	has( $unpub, 'Book a call' ),
), array( false, false ) );

echo "\n=== Frame-scoped CSS ===\n";
$css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/student.css' );
ck( 'student.css styles the mentor card under .wpcpm-frame--student with frame tokens, 2px corners and the 56px face centered beside the name', array(
	has( $css, '.wpcpm-frame--student .wpcpm-student-mentor {' ),
	has( $css, 'var( --wpcpm-f-line )' ),
	has( $css, 'border-radius: 2px;' ),
	1 === preg_match( '/\.wpcpm-frame--student \.wpcpm-student-mentor__person \{[^}]*align-items: center;[^}]*grid-template-columns: 56px minmax\( 0, 1fr \);/', $css ),
	has( $css, 'wpcpm-face--96' ),
), array( true, true, true, true, false ) );

// Pin the private card without the frame's changing last-updated time.
reset_world();
$card_method = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_mentor' );
if ( PHP_VERSION_ID < 80100 ) { $card_method->setAccessible( true ); }
$draw_card = static function () use ( $card_method ) {
	ob_start();
	$card_method->invoke( null, array( 'name' => 'Examplementorwithaveryveryverylongnamexy', 'email' => 'averyveryveryverylongmailboxname1234@example.org' ), $GLOBALS['users'][30], $GLOBALS['users'][30] );
	return (string) ob_get_clean();
};
$old_card = $draw_card();
ck( 'mentor card legacy md5', md5( $old_card ), '0a4d1683c2368e39219001b956e57f0e' );
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'report-cards' );
ck( 'disabled mentor card keeps bytes', $draw_card(), $old_card );
WPCPM_UI::leave();
WPCPM_UI::enter( 'institution' );
ck( 'another live surface keeps mentor card bytes', $draw_card(), $old_card );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$new_card = $draw_card();
ck( 'mentor card uses shared block and heading', array( has( $new_card, 'wpcpm-ui-block' ), has( $new_card, '<h3 class="wpcpm-ui-h">My mentor</h3>' ) ), array( true, true ) );
keep( 'My mentor: parts mentor contact card', $new_card );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );

echo $fail ? "\n$fail of $n checks failed\n" : "\nall passed ($n checks)\n";
exit( $fail ? 1 : 0 );
