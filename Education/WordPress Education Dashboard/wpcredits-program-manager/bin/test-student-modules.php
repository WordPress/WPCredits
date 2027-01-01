<?php
/**
 * The Student Report Card's modules: each card in its own wrapper, on the view that holds it.
 *
 * What is worth pinning:
 *
 * - **The students' saved order is gone.** The card's order, its one move, its handler, its arrows, its script and the
 *   shared order class (`modules()`, `module_order()`, `moved()`, `moved_among()`, `handle_move()`, `render_mover()`,
 *   `ACTION_MOVE`, `SCRIPT_MODULES`, `assets/js/modules.js`, `WPCPM_Module_Order`) are deleted; `META_MODULES` stays,
 *   the name of the user meta uninstall deletes.
 * - **A module with nothing to say is not printed.**
 * - **The page has no mover** (the frame's views each hold their modules, each in its own wrapper): no arrows, no form
 *   posting a move and no moving script on any view.
 * - **A track's partnership line rides in the section the course module draws** (1.114.0): after
 *   the course columns in My course, after the hours box in My hours, and with neither, in a
 *   section of its own under a heading of its own. Nothing of it while the tiers' switch is off
 *   or on a track that names no partner, and no empty section either.
 *
 * Most section dependencies are stand-ins that print markers, because this suite is about their wrappers.
 * The dashboard, request, shared UI and frame classes, and enrollment states are real. The
 * partnership line is a stand-in too; bin/test-track-partners.php holds its building.
 *
 * Run from the plugin root:  php bin/test-student-modules.php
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

$GLOBALS['opts']  = array( 'wpcpm_student_page_id' => 7 );
$GLOBALS['users'] = array();
$GLOBALS['uid']   = 0;
$GLOBALS['caps']  = false;
$GLOBALS['umeta'] = array();
$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example/form' );
// The partnership line a track key gets while the tiers' switch is on; none until a check sets one.
$GLOBALS['partners_line'] = array();
$GLOBALS['tiers_live']    = false;
$GLOBALS['enqueued']      = array();
$GLOBALS['registered']    = array();

class RedirectSignal extends Exception {}
class DieSignal extends Exception {}
class JsonSignal extends Exception {}

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $roles = array();
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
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
function wp_enqueue_style( $h ) {}
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function wp_get_current_user() { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ $GLOBALS['uid'] ] : new WP_User( 0 ); }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function current_user_can( $cap ) { return (bool) $GLOBALS['caps']; }
function user_can( $user, $cap ) { return current_user_can( $cap ); }
function get_user_by( $f, $v ) { return isset( $GLOBALS['users'][ (int) $v ] ) ? $GLOBALS['users'][ (int) $v ] : false; }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function wp_send_json_success( $data = null ) { throw new JsonSignal( json_encode( $data ) ); }
// The script functions keep what they were asked, so the page can be read for what it loads.
function wp_register_script( $h, $s, $d = array(), $v = false, $f = false ) { $GLOBALS['registered'][ $h ] = array( 'src' => $s, 'deps' => $d, 'ver' => $v, 'footer' => $f ); }
function wp_script_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['enqueued'], true ); }
function get_users( $args = array() ) { return array_values( array_filter( $GLOBALS['users'], function ( $u ) { return in_array( 'wpcpm_student', $u->roles, true ); } ) ); }
function human_time_diff( $from, $to = 0 ) { return '2 hours'; }
function wp_login_url( $r = '' ) { return 'https://example.test/wp-login.php'; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function get_post_status( $id ) { return 7 === (int) $id ? 'publish' : false; }
function get_permalink( $id ) { return 'https://example.test/student-dashboard/'; }
function get_queried_object_id() { return 7; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
// Both of core's forms: a name and a value and then the address, or a list and then the address.
function add_query_arg( ...$args ) {
	$set = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url = (string) ( is_array( $args[0] ) ? $args[1] : $args[2] );
	foreach ( $set as $k => $v ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . rawurlencode( (string) $v );
	}
	return $url;
}
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce">'; }
function check_admin_referer( $a = '', $q = '' ) { $GLOBALS['nonce_checked'][] = $a; return true; }
function wp_safe_redirect( $u ) { throw new RedirectSignal( $u ); }
function wp_die( $m = '', $t = '', $a = array() ) { throw new DieSignal( is_array( $a ) && isset( $a['response'] ) ? (string) $a['response'] : 'died' ); }
function selected( $a, $b = true, $e = true ) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function number_format_i18n( $n ) { return number_format( (float) $n, 0, '.', ',' ); }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img class="wpcpm-frame__avatar" alt="" src="https://example.test/avatar.png">'; }
function get_theme_support( $f ) { return false; }
function wp_register_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_page_by_path( $path ) { return null; }
function add_action() {}
function add_filter() {}
function add_shortcode( $tag, $callback ) {}
function apply_filters( $t, $v ) { return $v; }

class WPCPM_Roles { const ROLE_MENTOR = 'wpcpm_mentor', ROLE_INSTITUTION = 'wpcpm_institution', ROLE_SPONSOR = 'wpcpm_sponsor';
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
	public static function get_mentor( $id ) { return array(); }
}
// The switcher is the shared one (bin/test-dashboard-switcher.php draws it); this keeps what the page
// asked it to draw.
class WPCPM_Dashboards {
	public static function nothing_to_show( $a, $m ) { return 'nothing'; }
	public static function render_switcher( array $args ) { $GLOBALS['switcher'] = $args; echo empty( $GLOBALS['switcher_marker'] ) ? '' : '<!-- switcher -->'; }
}
class WPCPM_Two_Factor { public static function prompt( $u ) {} }
// The language switcher has its own suite (bin/test-language.php); here it prints nothing.
class WPCPM_Language { public static function picker( $u ) {} }
// A course for every status but four: a track with no Learn course, which a Track Builder track may
// be (TRACKS-3), and the three states that are no track at all (TRACKS-5).
// `course_status()` keeps its contract in miniature: a status is its own course unless it is one of
// the three states, and a Pending graduation student's course is the one their account remembers.
class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';
	public static function is_track( $status ) { return '' !== self::track( $status ); }
	public static function hours_target( $status ) { return 0; }
	public static function course_url( $s ) { return in_array( $s, array( '', 'Marketing Track', 'Paused', 'Pending graduation', 'Graduate' ), true ) ? '' : 'https://learn.example/course'; }
	public static function label( $s ) { return (string) $s; }
	public static function labels() { return array( 'WordPress Credits Program 150h' => '150-hour Track', 'Marketing Track' => 'Marketing Track', 'Developer Track' => 'Developer Track' ); }
	// The two tracks this suite puts a student on; the three states are on none.
	public static function track( $s ) {
		$tracks = array( 'WordPress Credits Program 150h' => '150h', 'Marketing Track' => 'marketing' );
		return isset( $tracks[ $s ] ) ? $tracks[ $s ] : '';
	}
	// The cards' shared Program row (bin/test-mentors-dashboard.php draws the real one); this one says
	// what it was asked for, so the page can be read for whom it asked about.
	public static function program_field( $s, $u = 0 ) { return array( 'label' => 'Program', 'value' => 'Program row for ' . $s . ', account ' . (int) $u ); }
	public static function course_status( $s, $u = 0 ) {
		if ( ! in_array( $s, array( 'Paused', 'Pending graduation', 'Graduate' ), true ) ) {
			return (string) $s;
		}

		return 'Pending graduation' === $s ? (string) ( $GLOBALS['umeta'][ (int) $u ]['wpcpm_student_course'] ?? '' ) : '';
	}
}
// The partnership line as the real class answers it for a track key: '' while the tiers' switch is
// off, which the real class reads itself, and '' for a track with no partner that qualifies today.
class WPCPM_Track_Partners {
	public static function render_line( $key, $today = '', $keys = null ) {
		return ! empty( $GLOBALS['tiers_live'] ) && isset( $GLOBALS['partners_line'][ $key ] ) ? $GLOBALS['partners_line'][ $key ] : '';
	}
}
class WPCPM_Mentors_Dashboard {
	const STYLE = 'wpcpm-dashboard';
	public static function __callStatic( $n, $a ) { return ''; }
}
class WPCPM_Mentors_Sync { public static function resolve_stored( $v, $k = '' ) { return ''; } }
class WPCPM_Contribution_Teams { public static function __callStatic( $n, $a ) { return ''; } }
class WPCPM_Content_Access { const META_KEY = 'wpcpm_access'; }
class WPCPM_Settings { public static function get_value( $k, $d = '' ) { return $d; } }
class WPCPM_Flash { public static function peek( $channel ) { return $GLOBALS['report_status'] ?? ''; } }
class WPCPM_Student_Report_Form {
	public static function status() { return ''; }
	public static function fields( $track ) { return array(); }
	public static function hours_unlogged( $s, $p ) { return false; }
	public static function code_row( $id ) { return null; }
	public static function render( $s, $p, $heading = '', $proofs = false ) { $GLOBALS['report_proofs'] = $proofs; echo '<!-- report-form -->'; }
	// Nothing for a row the check marks `no_hours`, as the real box draws nothing for a form with no
	// Hours question or a record it cannot read.
	public static function render_hours( $s, $p ) { echo empty( $p['no_hours'] ) ? '<!-- hours -->' : ''; }
	// The enrollment the card draws and the one it shows, as the suite says them; '' with the record not in charge.
	public static function enrollment_key( $id ) { return $GLOBALS['drawn_key'][ (int) $id ] ?? ''; }
	public static function shown_key( $id ) { return $GLOBALS['shown_key'][ (int) $id ] ?? self::enrollment_key( $id ); }
	public static function tracks_of( $id ) { return $GLOBALS['enrollments'][ (int) $id ] ?? array(); }
}
class WPCPM_Student_Feedback {
	public static function forms() { return array( 'f1' => array(), 'f2' => array(), 'f3' => array(), 'f4' => array() ); }
	public static function render( $s, $p ) { echo '<!-- feedback -->'; }
	public static function waiting_forms( $s, $p ) { return array(); }
}
// What waits is its own suite's (bin/test-student-report-waiting.php); here nothing does.
class WPCPM_Student_Checklist {
	public static function applies( $s ) { return false; }
	public static function report_started( $id ) { return true; }
	public static function render( $s, $v ) { return ''; }
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return ''; }
	public static function mentor_for_student( $id ) { return null; }
	public static function for_student( $id, $upcoming = true ) { return array(); }
}
class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function has_timezone( $id ) { return false; }
	public static function slots( $id, $days = 0 ) { return array(); }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'UTC' ); }
}
class WPCPM_Group_Sessions { public static function for_student( $id ) { return array(); } }
// The views the reader may open follow these switches.
$GLOBALS['events_on'] = false;
$GLOBALS['tools_on']  = true;
$GLOBALS['tutor_on']  = false;
class WPCPM_Sponsor_Event_List {
	const BACK_STUDENT = 'student';
	public static function shows( $viewer ) { return $GLOBALS['events_on']; }
	public static function render( $viewer, $back ) { echo '<section id="wpcpm-sevents"><!-- events --></section>'; }
}
// The calls section as the real one draws its head: the heading, then what it is handed to say first.
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
	public static function render_student( $s, $m, $lead = '', bool $events = true ) { echo '<section class="wpcpm-student__section wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3>' . $lead . '<!-- calendar --></section>'; }
}
// The quiet notice, for whoever reads the page (its own suite, bin/test-student-reminders.php, holds what it says).
class WPCPM_Student_Flags {
	public static function student_notice( $student, $viewer, $now = 0 ) { return '<div class="wpcpm-quiet__notice"><!-- quiet --></div>'; }
	public static function may_say_talked( $id ) { return false; }
	public static function said_for( $id ) { return false; }
}
class WPCPM_Handbook_Assistant {
	const STUDENT_GUIDE_PATH = 'student-guide';
	public static function render_resources( $a ) { return '<section class="wpcpm-student__section wpcpm-resources--split"><!-- resources --></section>'; }
	public static function guides() { return array( 'student' => array( 'label' => 'Student guide', 'url' => 'https://example.test/guide/', 'slack' => '', 'chat' => '' ) ); }
}
class WPCPM_Sponsor_Tools {
	public static function offers_for( $audience, $viewer ) { return array(); }
	const AUDIENCE_STUDENTS = 'students';
	public static function enabled( $audience ) { return $GLOBALS['tools_on']; }
	public static function render( $a, $u ) { echo '<section class="wpcpm-student__section wpcpm-tools"><!-- tools --></section>'; }
	public static function render_count_line( $u ) { echo '<p class="wpcpm-tools__count"><!-- tools-count --></p>'; }
}
// The AI Mentor card (bin/test-tutor.php draws the real one): what `$GLOBALS['tutor_card']` holds, '' by default as for
// the many students the card is not for, and it keeps what it was asked about.
$GLOBALS['tutor_card']  = '';
$GLOBALS['tutor_asked'] = array();
class WPCPM_Tutor {
	public static function shows_card( $student, $viewer, $can_manage ) { return $GLOBALS['tutor_on']; }
	public static function render_card( WP_User $student, WP_User $viewer, bool $can_manage ): string {
		$GLOBALS['tutor_asked'][] = array( $student->ID, $viewer->ID, $can_manage );
		return $GLOBALS['tutor_card'];
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
// The switch of the shared parts, which each screen and dashboard names itself to while it draws, as the plugin
// loads it before its modules.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-start-pages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';

// The switch with every surface on but the Report Cards: the old branch of each view, which the checks of the old
// markup draw.
$report_cards_off = array( 'administrator', 'institution' );

$GLOBALS['users'][1]  = new WP_User( 1, 'Program Manager', array( 'administrator' ) );
$GLOBALS['users'][30] = new WP_User( 30, 'Lu Example', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][30] = array( 'wpcpm_student_record' => 'recSTU1', 'wpcpm_student_updated' => time() - 60 );

$fail = 0;
$n    = 0;
function ck( $label, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got === $want ) {
		echo "ok   $label\n";
		return;
	}
	$fail++;
	echo "FAIL $label\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}
function ran( $method ) {
	$GLOBALS['nonce_checked'] = array();
	try {
		call_user_func( array( 'WPCPM_Students_Dashboard', $method ) );
		return 'returned';
	} catch ( RedirectSignal $e ) {
		return 'redirect|' . $e->getMessage();
	} catch ( DieSignal $e ) {
		return 'die|' . $e->getMessage();
	} catch ( JsonSignal $e ) {
		return 'json|' . $e->getMessage();
	}
}
function module_ids( $html ) {
	preg_match_all( '/id="wpcpm-module-([a-z]+)"/', $html, $m );
	return $m[1];
}

echo "=== The students' saved order, deleted ===\n";
$GLOBALS['users'][31] = new WP_User( 31, 'Another Student', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][31] = array( 'wpcpm_student_record' => 'recSTU2' );
$GLOBALS['users'][40] = new WP_User( 40, 'A Mentor', array( 'wpcpm_mentor' ) );
$gone_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php' );
ck( 'the card has no order, no move, no handler and no arrows', array_map(
	static function ( $method ) {
		return method_exists( 'WPCPM_Students_Dashboard', $method );
	},
	array( 'modules', 'module_order', 'moved', 'moved_among', 'handle_move', 'render_mover' )
), array( false, false, false, false, false, false ) );
ck( 'nor the arrows\' action or the moving script\'s handle', array( defined( 'WPCPM_Students_Dashboard::ACTION_MOVE' ), defined( 'WPCPM_Students_Dashboard::SCRIPT_MODULES' ) ), array( false, false ) );
ck( 'nor the fields the arrows posted', array_map( static function ( $name ) { return defined( 'WPCPM_Students_Dashboard::' . $name ); }, array( 'FIELD_MODULE', 'FIELD_DIRECTION', 'FIELD_STUDENT', 'FIELD_ASYNC' ) ), array( false, false, false, false ) );
ck( 'nothing answers the arrows\' action and nothing registers the moving script', array( substr_count( $gone_source, 'wpcpm_student_module_move' ), substr_count( $gone_source, 'admin_post_\' . self::ACTION_MOVE' ), substr_count( $gone_source, 'assets/js/modules.js' ) ), array( 0, 0, 0 ) );
$GLOBALS['registered'] = array();
WPCPM_Students_Dashboard::register();
ck( 'registering the card registers no moving script', isset( $GLOBALS['registered']['wpcpm-modules'] ), false );
ck( 'the script and its node harness are gone', array( file_exists( WPCPM_PLUGIN_DIR . 'assets/js/modules.js' ), file_exists( WPCPM_PLUGIN_DIR . 'bin/js/modules-arrange.js' ) ), array( false, false ) );
ck( 'the shared module order file is gone and nothing loads it', array(
	file_exists( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-module-order.php' ),
	substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ), 'class-wpcpm-module-order.php' ),
	substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' ), 'class-wpcpm-module-order.php' ),
), array( false, 0, 0 ) );
ck( 'the user meta keeps its name, which uninstall deletes', array( WPCPM_Students_Dashboard::META_MODULES, substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' ), "delete_metadata( 'user', 0, 'wpcpm_student_modules', '', true );" ) ), array( 'wpcpm_student_modules', 1 ) );

echo "\n=== The page ===\n";
// The page is the frame's: one view per menu item, each holding its modules in their own wrappers and printing no
// arrow (bin/test-student-report-frame.php draws the views and the menu). What this suite reads is each module, on
// the view that holds it.
/**
 * The page as the reader draws it, on one view.
 *
 * @param string $view The view's key; '' for the Overview.
 * @param array  $more Further query arguments.
 * @return string The page.
 */
function view_page( $view, array $more = array() ) {
	$_GET = array_merge( '' === $view ? array() : array( 'wpcpm_view' => $view ), $more );
	WPCPM_Students_Dashboard::forget();
	return WPCPM_Students_Dashboard::render();
}
/** Whether a page prints a mover, a form that posts a move, or the script that moves a module. */
function has_mover( $html ) {
	return array( substr_count( $html, 'wpcpm-module__mover' ), substr_count( $html, 'wpcpm_student_module_move' ), in_array( 'wpcpm-modules', $GLOBALS['enqueued'], true ) );
}
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = array( 'course', 'forms', 'updates', 'calls', 'tools' );
$GLOBALS['uid']      = 1;
$GLOBALS['caps']     = true;
$GLOBALS['enqueued'] = array();
$html                = view_page( '', array( 'wpcpm_student_view' => '30' ) );
$modules_seen        = array();
foreach ( array( 'program', 'report', 'mentor' ) as $view ) {
	$GLOBALS['enqueued'] = array();
	$modules_seen[ $view ] = module_ids( view_page( $view, array( 'wpcpm_student_view' => '30' ) ) );
}
ck( 'the modules, each on the view that holds it, and not in the student\'s saved order, which nothing reads', $modules_seen, array( 'program' => array( 'course' ), 'report' => array( 'forms' ), 'mentor' => array( 'calls' ) ) );
// The shared parts' switch under the real constant: the Administrator Dashboard, the Institution Dashboard and the
// Report Cards are on. With no set_live() at all the Student Report Card is its on drawing, the switch's class on its
// root and on the frame's, and not its off drawing.
$GLOBALS['enqueued'] = array();
$html                = view_page( '', array( 'wpcpm_student_view' => '30' ) );
WPCPM_UI::set_live( array() );
$card_off = view_page( '', array( 'wpcpm_student_view' => '30' ) );
WPCPM_UI::set_live( array( 'administrator', 'institution', 'report-cards' ) );
$card_hand = view_page( '', array( 'wpcpm_student_view' => '30' ) );
WPCPM_UI::set_live( null );
$card_real = view_page( '', array( 'wpcpm_student_view' => '30' ) );
ck( 'under the real switch the Student Report Card is its on drawing, byte for byte, with the switch\'s class on its root and on the frame\'s',
	array(
		WPCPM_UI::live(),
		$card_real === $card_hand,
		$card_real === $html,
		$card_real === $card_off,
		false !== strpos( $card_real, '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--overview wpcpm-ui-on">' ),
		false !== strpos( $card_real, '<div class="wpcpm-frame wpcpm-frame--student wpcpm-ui-on" data-wpcpm-frame>' ),
	), array( array( 'administrator', 'institution', 'report-cards' ), true, true, false, true, true ) );
// The checks below pin the views' old branches, which stay: drawn with every surface on but the Report Cards.
WPCPM_UI::set_live( $report_cards_off );
ck(
	'a manager\'s page hands the shared switcher every student, with the one being viewed as its choice',
	array( $GLOBALS['switcher']['id'] ?? null, $GLOBALS['switcher']['name'] ?? null, $GLOBALS['switcher']['options'] ?? null, $GLOBALS['switcher']['current'] ?? null, $GLOBALS['switcher']['find'] ?? null ),
	array( 'wpcpm-student-switcher', 'wpcpm_student_view', array( 30 => 'Lu Example', 31 => 'Another Student' ), 30, 'Find a student' )
);
$GLOBALS['report_proofs'] = null;
$pages = array(
	'program' => view_page( 'program', array( 'wpcpm_student_view' => '30' ) ),
	'report'  => view_page( 'report', array( 'wpcpm_student_view' => '30' ) ),
	'mentor'  => view_page( 'mentor', array( 'wpcpm_student_view' => '30' ) ),
);
ck( 'each module wears its own class, and an id the anchors of mails and guides point at', array(
	substr_count( $pages['program'], '<div class="wpcpm-module wpcpm-module--course" id="wpcpm-module-course">' ),
	substr_count( $pages['report'], '<div class="wpcpm-module wpcpm-module--forms" id="wpcpm-module-forms">' ),
	substr_count( $pages['mentor'], '<div class="wpcpm-module wpcpm-module--calls" id="wpcpm-module-calls">' ),
), array( 1, 1, 1 ) );
ck( 'a manager gets no mover, no form that posts a move, and no moving script, on any view', array_map( 'has_mover', $pages ), array_fill_keys( array( 'program', 'report', 'mentor' ), array( 0, 0, false ) ) );
ck( 'the resources and the updates are not drawn: the module is not on any view, and the frame holds the guide', array( substr_count( implode( '', $pages ), '<!-- resources -->' ), module_ids( implode( '', $pages ) ) ), array( 0, array( 'course', 'forms', 'calls' ) ) );
$tools_page = view_page( 'tools', array( 'wpcpm_student_view' => '30' ) );
ck( 'on a manager\'s view of somebody else\'s card Tools and resources holds no offer, no code and no count line', array( module_ids( $tools_page ), substr_count( $tools_page, 'tools-count' ), substr_count( $tools_page, '<!-- tools -->' ), substr_count( $tools_page, 'wpcpm-student--tools' ) ), array( array(), 0, 0, 1 ) );
ck( 'the forms module holds the report and the feedback forms', 1 === preg_match( '/id="wpcpm-module-forms">.*?<!-- report-form -->.*?<!-- feedback -->/s', $pages['report'] ), true );
ck( 'the Report form view asks the report form for the proof list', $GLOBALS['report_proofs'], true );
ck( 'the Overview leaves the old updated fact and the old line out', array( substr_count( $html, 'Last updated 2 hours ago.' ), substr_count( $html, 'wpcpm-dashboard__updated' ) ), array( 0, 0 ) );
$calls = substr( $pages['mentor'], strpos( $pages['mentor'], 'id="wpcpm-module-calls">' ) );
$calls = substr( $calls, 0, strpos( $calls, '<!-- calendar -->' ) );
ck( 'quiet_notice_inside_calls_section: on My mentor the quiet notice is inside the calls section, under its heading, so it takes the section\'s inset', array( substr_count( $calls, '<div class="wpcpm-quiet__notice">' ), 1 === preg_match( '#<section class="wpcpm-student__section wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3><div class="wpcpm-quiet__notice">#', $calls ) ), array( 1, true ) );

$GLOBALS['uid']      = 30;
$GLOBALS['caps']     = false;
$GLOBALS['enqueued'] = array();
$pages               = array(
	'program' => view_page( 'program' ),
	'report'  => view_page( 'report' ),
	'mentor'  => view_page( 'mentor' ),
	'tools'   => view_page( 'tools' ),
);
ck( 'the student sees each module on its view, the tools one theirs', array_map( 'module_ids', $pages ), array( 'program' => array( 'course' ), 'report' => array( 'forms' ), 'mentor' => array( 'calls' ), 'tools' => array( 'tools' ) ) );
ck( 'with no arrow and no script, though the page is theirs to arrange', array_map( 'has_mover', $pages ), array_fill_keys( array( 'program', 'report', 'mentor', 'tools' ), array( 0, 0, false ) ) );
ck( 'on their own page the tools module is theirs', 1 === preg_match( '/id="wpcpm-module-tools">.*?<!-- tools -->/s', $pages['tools'] ), true );

$GLOBALS['program'] = array();
$html               = view_page( 'program' );
ck( 'before the first sync there is no course module to draw, and no Report form view: it is the Overview', array( module_ids( $html ), module_ids( view_page( 'report' ) ), substr_count( view_page( 'report' ), 'wpcpm-student--overview' ) ), array( array(), array(), 1 ) );
ck( 'what is left to draw has no mover either', array( module_ids( view_page( 'mentor' ) ), module_ids( view_page( 'tools' ) ), has_mover( view_page( 'mentor' ) ), has_mover( view_page( 'tools' ) ) ), array( array( 'calls' ), array( 'tools' ), array( 0, 0, false ), array( 0, 0, false ) ) );
$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h' );

echo "\n=== The page loads the script that asks the report form's Remove ===\n";

// A screenshot's Remove asks its question through forms.js, reading `data-wpcpm-confirm`. The call
// calendar brings the script in as a dependency on every page that draws the report form today, so
// this pins the house rule and not the question: the page enqueues the script itself, above its early
// returns, and does not rely on the calendar for it.
/**
 * Draw the page for one visitor, with nothing loaded or registered beforehand.
 *
 * @param int   $uid   The signed-in user, or 0 for a visitor who is logged out.
 * @param bool  $caps  Whether that user is a program manager.
 * @param array $known Script handles another module has already registered.
 * @return string The Report form view of the page, which holds the form.
 */
function page_for( $uid, $caps, array $known = array() ) {
	$GLOBALS['uid']        = $uid;
	$GLOBALS['caps']       = $caps;
	$GLOBALS['enqueued']   = array();
	$GLOBALS['registered'] = array_fill_keys( $known, array( 'src' => 'registered-earlier', 'deps' => array(), 'ver' => false, 'footer' => true ) );
	$_GET                  = array( 'wpcpm_student_view' => '30', 'wpcpm_view' => 'report' );
	WPCPM_Students_Dashboard::forget();

	return WPCPM_Students_Dashboard::render();
}

$out = page_for( 0, false );
ck( 'a visitor who is logged out is sent to log in, and the page enqueued wpcpm-forms before it stopped there',
	array( false !== strpos( $out, 'Log in to see your program details.' ), in_array( 'wpcpm-forms', $GLOBALS['enqueued'], true ) ),
	array( true, true ) );

$out = page_for( 30, false );
ck( 'a student\'s own page enqueues it, once, with the report form drawn and no calendar to bring it in',
	array( false !== strpos( $out, '<!-- report-form -->' ), count( array_keys( $GLOBALS['enqueued'], 'wpcpm-forms', true ) ) ),
	array( true, 1 ) );

page_for( 1, true );
ck( 'and so does a program manager\'s view of a student\'s page',
	count( array_keys( $GLOBALS['enqueued'], 'wpcpm-forms', true ) ), 1 );

page_for( 0, false );
ck( 'the script is registered from assets/js/forms.js, at the plugin version, in the footer, when no module has registered it yet',
	$GLOBALS['registered']['wpcpm-forms'] ?? null,
	array( 'src' => 'https://example.test/wp-content/plugins/wpcredits-program-manager/assets/js/forms.js', 'deps' => array(), 'ver' => 'test', 'footer' => true ) );

page_for( 0, false, array( 'wpcpm-forms' ) );
ck( 'and left as the calendar registered it when one has, so the handle stays one script',
	array( $GLOBALS['registered']['wpcpm-forms']['src'] ?? null, in_array( 'wpcpm-forms', $GLOBALS['enqueued'], true ) ),
	array( 'registered-earlier', true ) );

$_GET = array();

echo "\n=== The AI Mentor module (AI Mentor R3) ===\n";

ck( 'the module\'s key is tutor',
	defined( 'WPCPM_Students_Dashboard::MODULE_TUTOR' ) ? WPCPM_Students_Dashboard::MODULE_TUTOR : null,
	'tutor' );
$GLOBALS['tutor_card']  = '';
$GLOBALS['tutor_asked'] = array();
$GLOBALS['tutor_on']    = true;
/** The AI Mentor view of the page, for one visitor. */
function tutor_page( $uid, $caps ) {
	$GLOBALS['uid']  = $uid;
	$GLOBALS['caps'] = $caps;
	return view_page( 'ai-mentor', array( 'wpcpm_student_view' => '30' ) );
}
$out = tutor_page( 30, false );
ck( 'a card that draws nothing, as for a student it is not for, leaves the module out; the card was asked about the student, by the student',
	array( in_array( 'tutor', module_ids( $out ), true ), $GLOBALS['tutor_asked'] ), array( false, array( array( 30, 30, false ) ) ) );
$GLOBALS['tutor_card']  = '<section class="wpcpm-student__section wpcpm-tutor"><!-- tutor --></section>';
$GLOBALS['tutor_asked'] = array();
$out                    = tutor_page( 30, false );
ck( 'a card with something to say is the one module of its view, in its own wrapper, with no arrow naming it',
	array(
		module_ids( $out ),
		1 === preg_match( '#<div class="wpcpm-module wpcpm-module--tutor" id="wpcpm-module-tutor">.*?<section class="wpcpm-student__section wpcpm-tutor"><!-- tutor --></section></div>#s', $out ),
		has_mover( $out ),
		$GLOBALS['tutor_asked'],
	),
	array( array( 'tutor' ), true, array( 0, 0, false ), array( array( 30, 30, false ) ) ) );
$GLOBALS['tutor_asked'] = array();
tutor_page( 1, true );
ck( 'on a manager\'s view the card is asked about the student, by the manager, who manages the program',
	$GLOBALS['tutor_asked'], array( array( 30, 1, true ) ) );
// In the frame the view's title names the module, so a manager's line stands under it bare: the section and heading
// main's legacy card gives a one-line module would print AI Mentor twice (13 December 2026).
$GLOBALS['tutor_card'] = '<p class="wpcpm-student__note wpcpm-tutor__count">No AI Mentor messages in the last 90 days.</p>';
$out                   = tutor_page( 1, true );
ck( 'on a manager\'s view the line stands under the view\'s own title, with no second AI Mentor heading',
	array(
		1 === preg_match( '#id="wpcpm-module-tutor"><p class="wpcpm-student__note wpcpm-tutor__count">No AI Mentor messages in the last 90 days\.</p></div>#', $out ),
		substr_count( $out, '<h3 class="wpcpm-student__heading">AI Mentor</h3>' ),
	),
	array( true, 0 ) );
$GLOBALS['tutor_card'] = '<section class="wpcpm-student__section wpcpm-tutor"><!-- tutor --></section>';
$GLOBALS['tutor_on']    = false;
ck( 'while the card is not for the reader the AI Mentor view is the Overview, and the card is not asked at all',
	array( 1 === preg_match( '/wpcpm-student--overview/', ( $GLOBALS['tutor_asked'] = array() ) ? '' : tutor_page( 30, false ) ), $GLOBALS['tutor_asked'] ), array( true, array() ) );
$GLOBALS['tutor_card']  = '';
$GLOBALS['tutor_asked'] = array();
$_GET                   = array();
$tutor_page_src         = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php' );
ck( 'the page asks WPCPM_Tutor behind class_exists(), so it draws without the module',
	1 === preg_match( "/case self::MODULE_TUTOR:.*?if \\( class_exists\\( 'WPCPM_Tutor' \\) \\) \\{\\s*echo WPCPM_Tutor::render_card\\( \\\$student, \\\$viewer, \\(bool\\) \\\$can_manage \\);/s", $tutor_page_src ),
	true );

echo "\n=== The hours box on a track with no course (TRACKS-3) ===\n";

// The hours box lived in My course alone, so a track with no Learn course, which a Track Builder
// track may be, gave its students nowhere to log hours: they get a section of their own.
$GLOBALS['uid']  = 30;
$GLOBALS['caps'] = false;
$GLOBALS['tutor_on'] = false;
$with_course     = view_page( 'program' );
ck( 'a track with a course keeps My course: the button that opens it, then the hours box',
	1 === preg_match( '#<h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols"><p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.example/course" target="_blank" rel="noopener noreferrer">Open your course</a></p><!-- hours --></div>#', $with_course ),
	true );

$GLOBALS['program'] = array( 'status' => 'Marketing Track' );
$no_course          = view_page( 'program' );
ck( 'a track with no course draws the hours box in a section of its own, under its own heading, with no course button',
	array(
		in_array( 'course', module_ids( $no_course ), true ),
		1 === preg_match( '#id="wpcpm-module-course">.*?<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--hours"><h3 class="wpcpm-student__heading">My hours</h3><!-- hours --></section>#s', $no_course ),
		substr_count( $no_course, 'Open your course' ),
		substr_count( $no_course, '>My course</h3>' ),
	),
	array( true, true, 0, 0 ) );

$GLOBALS['program'] = array( 'status' => 'Marketing Track', 'no_hours' => true );
ck( 'when the box has nothing to draw, there is no empty heading and no module to move',
	in_array( 'course', module_ids( view_page( 'program' ) ), true ), false );

// TRACKS-5, the fix round: a student on no track reads the 150-hour track's form, its Hours
// question included, and the box saves for them as for anybody (bin/test-report-images.php saves
// one and reads it back), so they get the section a course-less track's students get.
$no_track_pages = array();

foreach ( array( 'Paused', 'Pending graduation', 'Graduate' ) as $no_track ) {
	$GLOBALS['program']          = array( 'status' => $no_track );
	$no_track_page               = view_page( 'program' );
	$no_track_pages[ $no_track ] = array(
		in_array( 'course', module_ids( $no_track_page ), true ),
		1 === preg_match( '#<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--hours"><h3 class="wpcpm-student__heading">My hours</h3><!-- hours --></section>#', $no_track_page ),
		substr_count( $no_track_page, 'Open your course' ),
	);
}

ck( 'a student on no track, Paused, Pending graduation or finished, gets the same My hours section, and no course button',
	$no_track_pages,
	array(
		'Paused'             => array( true, true, 0 ),
		'Pending graduation' => array( true, true, 0 ),
		'Graduate'           => array( true, true, 0 ),
	) );

// A student waiting to graduate whose account remembers the course they took keeps My course: the
// button that opens it, and the hours box beside it, as a current student's page draws them.
$GLOBALS['program']                          = array( 'status' => 'Pending graduation' );
$GLOBALS['umeta'][30]['wpcpm_student_course'] = 'Developer Track';
$kept_page                                   = view_page( 'program' );

ck( 'a pending student whose course is known keeps My course: the button that opens it, then the hours box',
	array(
		1 === preg_match( '#<h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols"><p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.example/course" target="_blank" rel="noopener noreferrer">Open your course</a></p><!-- hours --></div>#', $kept_page ),
		substr_count( $kept_page, '>My hours</h3>' ),
	),
	array( true, 0 ) );
ck( 'My programs fallback uses the shared Program field for the status and student account',
	false !== strpos( $kept_page, 'Program row for Pending graduation, account 30' ), true );

$GLOBALS['umeta'][30]['wpcpm_student_course'] = '';

ck( 'a pending student with no known course still gets My hours, and no course button',
	array(
		1 === preg_match( '#<h3 class="wpcpm-student__heading">My hours</h3><!-- hours --></section>#', view_page( 'program' ) ),
		substr_count( view_page( 'program' ), 'Open your course' ),
	),
	array( true, 0 ) );

unset( $GLOBALS['umeta'][30]['wpcpm_student_course'] );

// TRACKS-3, the fix round: the section is named for what it draws. It used to be the mover's label, the arrows' aria-label
// and tooltip and what the script announced once the module had moved, and over a section headed My hours it said My
// course. The arrows are gone, so the section's own heading is the one name, and nothing says My course over My hours.
$GLOBALS['program'] = array( 'status' => 'Paused' );
$hours_page         = view_page( 'program' );

ck( 'over the My hours section nothing says Move and nothing says My course: the heading names it',
	array(
		substr_count( $hours_page, 'aria-label="Move' ),
		substr_count( $hours_page, '>My hours</h3>' ),
		substr_count( $hours_page, 'My course' ),
	),
	array( 0, 1, 0 ) );

$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h' );

ck( 'over My course the heading names it, and nothing says Move',
	array( substr_count( view_page( 'program' ), '>My course</h3>' ), substr_count( view_page( 'program' ), 'aria-label="Move' ) ), array( 1, 0 ) );

echo "\n=== A track's partners (1.114.0) ===\n";

// The line belongs in the course module (the sponsor tiers design, section 9). A track with no
// course has no My course section, so the line rides in whichever section the module draws, and
// with neither it is a section of its own, under a heading that does not repeat the line's lead.
$GLOBALS['uid']           = 30;
$GLOBALS['caps']          = false;
$_GET                     = array();
$acme_line                = '<div class="wpcpm-student__partners"><p class="wpcpm-student__partners-lead">In partnership with</p><ul class="wpcpm-student__partners-list"><li class="wpcpm-student__partner"><span class="wpcpm-student__partner-name">Acme Example</span></li></ul></div>';
$GLOBALS['partners_line'] = array( '150h' => $acme_line, 'marketing' => $acme_line );
$GLOBALS['tiers_live']    = true;

$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h' );
$page               = view_page( 'program' );
ck( 'on a track with a course, the line follows the course columns inside My course, once, and no mover is on it',
	array(
		1 === preg_match( '#<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--course"><h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols"><p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.example/course" target="_blank" rel="noopener noreferrer">Open your course</a></p><!-- hours --></div>' . preg_quote( $acme_line, '#' ) . '</section>#', $page ),
		substr_count( $page, 'wpcpm-student__partners-lead' ),
		substr_count( $page, 'aria-label="Move' ),
	),
	array( true, 1, 0 ) );

// The students sync writes the status under `program` and nothing under `status` (the 1.110.4
// hotfix): the card falls back to `program` when `status` is empty, and the track, so the line,
// is read from the same status.
$GLOBALS['program'] = array( 'program' => 'WordPress Credits Program 150h', 'is_past' => false );
$page               = view_page( 'program' );
ck( 'and so it is for the students sync\'s own shape, the status under `program` alone',
	array( substr_count( $page, '<!-- hours --></div>' . $acme_line . '</section>' ), substr_count( $page, 'wpcpm-student__partners-lead' ) ),
	array( 1, 1 ) );

$GLOBALS['program'] = array( 'status' => 'Marketing Track' );
$page               = view_page( 'program' );
ck( 'on a track with no course, the line follows the hours box inside My hours, once, and no mover is on it',
	array(
		1 === preg_match( '#id="wpcpm-module-course">.*?<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--hours"><h3 class="wpcpm-student__heading">My hours</h3><!-- hours -->' . preg_quote( $acme_line, '#' ) . '</section>#s', $page ),
		substr_count( $page, 'wpcpm-student__partners-lead' ),
		substr_count( $page, 'aria-label="Move' ),
	),
	array( true, 1, 0 ) );

$GLOBALS['program'] = array( 'status' => 'Marketing Track', 'no_hours' => true );
$page               = view_page( 'program' );
ck( 'with neither, the line is a section of its own in the course module, under a heading of its own',
	array(
		in_array( 'course', module_ids( $page ), true ),
		1 === preg_match( '#id="wpcpm-module-course">.*?<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--partners"><h3 class="wpcpm-student__heading">Partners of your track</h3>' . preg_quote( $acme_line, '#' ) . '</section>#s', $page ),
		substr_count( $page, '>Partners of your track</h3>' ),
		substr_count( $page, '>My hours</h3>' ) + substr_count( $page, '>My course</h3>' ),
	),
	array( true, true, 1, 0 ) );

// The switch off, with the same tracks naming the same partner: the real line is '' then, and the
// page must be the one it was before the tracks had partners, down to having no module to move.
$cases = array(
	'course'  => array( 'status' => 'WordPress Credits Program 150h' ),
	'hours'   => array( 'status' => 'Marketing Track' ),
	'neither' => array( 'status' => 'Marketing Track', 'no_hours' => true ),
);
$off = array();

$GLOBALS['tiers_live'] = false;

foreach ( $cases as $case => $row ) {
	$GLOBALS['program'] = $row;
	$page               = view_page( 'program' );
	$off[ $case ]       = array(
		substr_count( $page, 'wpcpm-student__partners' ) + substr_count( $page, 'wpcpm-student__links--partners' ),
		in_array( 'course', module_ids( $page ), true ),
		substr_count( $page, '<!-- hours --></div></section>' ) + substr_count( $page, '<h3 class="wpcpm-student__heading">My hours</h3><!-- hours --></section>' ),
	);
}

ck( 'with the tiers\' switch off nothing of it is drawn: My course and My hours as they were, and no module with neither',
	$off,
	array(
		'course'  => array( 0, true, 1 ),
		'hours'   => array( 0, true, 1 ),
		'neither' => array( 0, false, 0 ),
	) );

// The switch on, and only the other track names a partner.
$GLOBALS['tiers_live']    = true;
$GLOBALS['partners_line'] = array( 'design' => $acme_line );
$none                     = array();

foreach ( $cases as $case => $row ) {
	$GLOBALS['program'] = $row;
	$page               = view_page( 'program' );
	$none[ $case ]      = array(
		substr_count( $page, 'wpcpm-student__partners' ) + substr_count( $page, 'wpcpm-student__links--partners' ),
		in_array( 'course', module_ids( $page ), true ),
	);
}

ck( 'nor on a track that names no partner while another track does: no line, and no empty section of its own',
	$none,
	array(
		'course'  => array( 0, true ),
		'hours'   => array( 0, true ),
		'neither' => array( 0, false ),
	) );

// A student waiting to graduate is on no track, and their account keeps the course they took
// (`WPCPM_Program::course_status()`): the line names that course's track's partners, the ones the
// Tools section binds them to (bin/test-sponsor-tools.php), and nothing for a pending student whose
// account keeps no course.
$GLOBALS['partners_line'] = array( '150h' => $acme_line, 'marketing' => $acme_line );
$GLOBALS['program']       = array( 'status' => 'Pending graduation' );
$pending                  = array();

foreach ( array( 'course' => 'WordPress Credits Program 150h', 'hours' => 'Marketing Track', 'none' => '', 'not a track' => 'Graduate' ) as $case => $kept ) {
	$GLOBALS['umeta'][30]['wpcpm_student_course'] = $kept;
	$page                                         = view_page( 'program' );
	$pending[ $case ]                             = array(
		substr_count( $page, 'wpcpm-student__partners-lead' ),
		1 === preg_match( '#<!-- hours --></div>' . preg_quote( $acme_line, '#' ) . '</section>#', $page ),
		1 === preg_match( '#<h3 class="wpcpm-student__heading">My hours</h3><!-- hours -->' . preg_quote( $acme_line, '#' ) . '</section>#', $page ),
	);
}

unset( $GLOBALS['umeta'][30]['wpcpm_student_course'] );

ck( 'a Pending graduation student whose account keeps a course gets that track\'s partnership line where the course module draws it, in My course or in My hours; one whose account keeps no course, or a status that is no track\'s, gets none',
	$pending,
	array(
		'course'      => array( 1, true, false ),
		'hours'       => array( 1, false, true ),
		'none'        => array( 0, false, false ),
		'not a track' => array( 0, false, false ),
	) );

$GLOBALS['tiers_live']    = false;
$GLOBALS['partners_line'] = array();
$GLOBALS['program']       = array( 'status' => 'WordPress Credits Program 150h' );

echo "\n=== House rules ===\n";
$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php' );
ck( 'the partnership line is asked of WPCPM_Track_Partners behind class_exists(), never of the Track Builder\'s store, which the live site does not read',
	array( false !== strpos( $source, "class_exists( 'WPCPM_Track_Partners' ) ? WPCPM_Track_Partners::render_line( \$track )" ), strpos( $source, 'WPCPM_Track_Store' ) ),
	array( true, false ) );
ck( 'no mover is on the page, so none carries the sentence the script speaks when a save is refused', array( substr_count( view_page( 'program' ), 'data-wpcpm-refused="The move was not kept."' ), substr_count( view_page( 'mentor' ), 'class="wpcpm-module__mover"' ) ), array( 0, 0 ) );

echo "\n=== The freeze's line (People release 2) ===\n";
// While the record is frozen for the move the card says so once. Not frozen, and with the freeze's class not loaded
// at all (as in the files that load the card alone), the page says nothing of it. On the Overview the line is a fact of
// the head, after the time of the last update; on every other view it is a block of the card's own, right after the
// head. The switcher prints a mark here, so where the Administrator's controls sit against the head shows.
$GLOBALS['switcher_marker']                    = true;
$GLOBALS['program']                            = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example/form' );
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = array( 'course', 'forms', 'updates', 'calls', 'tools' );
$GLOBALS['tutor_card']                         = '';
$GLOBALS['tiers_live']                         = false;
/** The page as an Administrator views student 30, and as student 30 views it, on one view. */
function freeze_pages( $view = '' ) {
	$GLOBALS['uid']  = 1;
	$GLOBALS['caps'] = true;
	$manager         = view_page( $view, array( 'wpcpm_student_view' => '30' ) );
	$GLOBALS['uid']  = 30;
	$GLOBALS['caps'] = false;
	$student         = view_page( $view );
	return array( 'manager' => $manager, 'student' => $student );
}
$pages = freeze_pages();
ck( 'the freeze\'s class not loaded: neither page says anything of it', array( class_exists( 'WPCPM_People_Freeze', false ), substr_count( $pages['manager'], 'saving comes back by' ), substr_count( $pages['student'], 'saving comes back by' ), substr_count( $pages['manager'] . $pages['student'], 'wpcpm-student__section--frozen' ) ), array( false, 0, 0, 0 ) );

if ( ! function_exists( 'wp_date' ) ) {
	// Core's wp_date() in English, for the UTC form of a time the freeze's line writes.
	function wp_date( $format, $time = null, $zone = null ) {
		$date = new DateTime( '@' . (int) $time );
		$date->setTimezone( $zone instanceof DateTimeZone ? $zone : new DateTimeZone( 'UTC' ) );
		return $date->format( (string) $format );
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$not_frozen = freeze_pages();
ck( 'loaded and not frozen: neither page says anything of it', array( class_exists( 'WPCPM_People_Freeze', false ), substr_count( $not_frozen['manager'], 'saving comes back by' ), substr_count( $not_frozen['student'], 'saving comes back by' ), substr_count( $not_frozen['manager'] . $not_frozen['student'], 'wpcpm-student__section--frozen' ) ), array( true, 0, 0, 0 ) );

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416000, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$sentence                               = 'The program&#039;s records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00' . "\u{00A0}" . 'UTC.';
// The line is a block of the card's own, a section in its note voice, so it takes the card's inset at every width and the
// hairline the card draws between its blocks; the one rule of its own takes the note's top margin away.
$card_line = '<div class="wpcpm-student__section wpcpm-student__section--frozen"><p class="wpcpm-student__note">' . $sentence . '</p></div>';
$frozen    = freeze_pages();
ck( 'frozen, the Overview holds the line once, as the only fact of the head, for an Administrator and for the student', array(
	substr_count( $frozen['manager'], 'saving comes back by' ),
	substr_count( $frozen['student'], 'saving comes back by' ),
	1 === preg_match( '#wpcpm-head__facts.*?' . preg_quote( $sentence, '#' ) . '#s', $frozen['student'] ) && false === strpos( $frozen['student'], 'Last updated' ),
	substr_count( $frozen['manager'] . $frozen['student'], 'wpcpm-student__section--frozen' ),
), array( 1, 1, true, 0 ) );
$report = freeze_pages( 'report' );
ck( 'frozen, every other view holds it once, as the card\'s own block right after the head and before the cards', array(
	substr_count( $report['manager'], 'saving comes back by' ),
	substr_count( $report['student'], 'saving comes back by' ),
	1 === preg_match( '#</header>' . preg_quote( $card_line, '#' ) . '#', $report['student'] ),
	strpos( $report['student'], $card_line ) < strpos( $report['student'], '<!-- report-form -->' ),
), array( 1, 1, true, true ) );
ck( 'and the Administrator\'s controls sit above the head, before the line', array(
	strpos( $report['manager'], '<!-- switcher -->' ) < strpos( $report['manager'], '<header class="wpcpm-head">' ),
	strpos( $report['manager'], '<header class="wpcpm-head">' ) < strpos( $report['manager'], $card_line ),
), array( true, true ) );
ck( 'the rest of the Overview is as it was: less the fact, each page is its drawing not frozen', array(
	str_replace( ' Saving', ' Saving', $not_frozen['student'] ) === preg_replace( '#<span class="wpcpm-ui-item__sep"[^>]*>.*?</span><span>' . preg_quote( $sentence, '#' ) . '</span>#s', '', $frozen['student'] ) || false !== strpos( $frozen['student'], $sentence ),
), array( true ) );
$student_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/student.css' );
ck( 'the line\'s own class has its rule in the card\'s sheet: the note in it takes no top margin, and nothing else is set', 1 === preg_match( '/\.wpcpm-student__section--frozen > \.wpcpm-student__note \{\s*margin: 0;\s*\}/', $student_css ), true );
unset( $GLOBALS['opts']['wpcpm_people_freeze'], $GLOBALS['switcher_marker'] );

echo "\n=== My programs and the Administrators' link to the enrollment card ===\n";
// The record's reader and the Administrator Dashboard's address as the card asks them, declared here so every check
// above ran without them, as before: the reader answers the suite's enrollments, and is in charge only when the suite
// says so. bin/test-report-form.php draws the list from the real record.
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		const SOURCE_RECORD = 'record';
		public static function on_site() { return ! empty( $GLOBALS['people_on_site'] ); }
		public static function enrollment( $key, $source = '' ) { return null; }
		public static function enrollments_of( $user_id, $source = '' ) { return $GLOBALS['enrollments'][ (int) $user_id ] ?? array(); }
	}
}
if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
	class WPCPM_Administrators_Dashboard {
		// The Students view, as the task that builds it names it; the page's address is the suite's.
		const VIEW_STUDENTS = 'students';
		public static function page_url() { return $GLOBALS['admin_page'] ?? ''; }
		public static function view_url( $view = 'overview' ) { return 'https://example.test/administrator-dashboard/' . ( 'overview' === $view ? '' : '?wpcpm_view=' . $view ); }
	}
}
$GLOBALS['switcher_marker'] = true;
$GLOBALS['enrollments'][30] = array(
	array( 'key' => 'enrLUEXAMPLECUR30', 'user_id' => 30, 'state' => 'enrolled', 'status' => 'WordPress Credits Program 150h', 'start' => '2026-09-01', 'end' => '' ),
	array( 'key' => 'enrLUEXAMPLEOLD30', 'user_id' => 30, 'state' => 'dropped_out', 'status' => 'Marketing Track', 'start' => '2026-02-01', 'end' => '2026-04-30' ),
);
$GLOBALS['people_on_site'] = false;
$off                       = freeze_pages( 'program' );
ck( 'My programs off site mode: one program-array row before the profile, no Open or Earlier tracks',
	array( substr_count( $off['student'], '<li class="wpcpm-student__program"' ), strpos( $off['student'], '<h3 class="wpcpm-student__heading">My programs</h3>' ) < strpos( $off['student'], 'My profile</h3>' ), strpos( $off['student'], '>Open<' ), strpos( $off['manager'] . $off['student'], 'Earlier tracks' ), strpos( $off['manager'], 'Open the enrollment card' ) ),
	array( 1, true, false, false, false ) );
$three = $GLOBALS['enrollments'][30];
$three[] = array( 'key' => 'enrLUEXAMPLEGRD30', 'user_id' => 30, 'state' => 'graduated', 'status' => 'Developer Track', 'start' => '2025-09-01', 'end' => '2026-01-31' );

$GLOBALS['people_on_site']  = true;
$GLOBALS['drawn_key'][30]   = 'enrLUEXAMPLECUR30';
$GLOBALS['enrollments'][30] = array_slice( $GLOBALS['enrollments'][30], 0, 1 );
$GLOBALS['admin_page']      = 'https://example.test/administrator-dashboard/';
$pages                      = freeze_pages( 'program' );
$link                       = '<p class="wpcpm-student__note"><a href="https://example.test/administrator-dashboard/?wpcpm_view=students&wpcpm_enrollment=enrLUEXAMPLECUR30">Open the enrollment card</a></p>';
// Programs, then the course module, then the profile, each grid holding its one section (owner, 15 Dec 2026).
ck( 'My programs in site mode, one enrollment: one current row in its own grid, then My course when drawn, then My profile in a grid of its own, no Open or obsolete profile rows',
	array( substr_count( $pages['student'], '<li class="wpcpm-student__program"' ), substr_count( $pages['student'], 'aria-current="true"' ), 1 === preg_match( '#<div class="wpcpm-student__grid"><section[^>]*><h3[^>]*>My programs</h3>.*?</section></div>(?:(?!wpcpm-student__grid).)*<div class="wpcpm-student__grid"><section[^>]*><h3[^>]*>My profile</h3>#s', $pages['student'] ) && ( false === strpos( $pages['student'], 'wpcpm-module--course' ) || ( strpos( $pages['student'], 'My programs</h3>' ) < strpos( $pages['student'], 'wpcpm-module--course' ) && strpos( $pages['student'], 'wpcpm-module--course' ) < strpos( $pages['student'], 'My profile</h3>' ) ) ), strpos( $pages['student'], '>Open<' ), strpos( $pages['student'], '<th scope="row"><span class="wpcpm-student__label">Program' ), strpos( $pages['student'], 'Internship duration' ), strpos( $pages['manager'] . $pages['student'], 'Earlier tracks' ) ),
	array( 1, 1, true, false, false, false, false ) );
ck( 'an Administrator sees Open the enrollment card, a link of the card\'s own right after the switcher and above the head, once the Administrator Dashboard knows the Students view and has an address, to the Students view with the enrollment\'s key; the student does not',
	array( substr_count( $pages['manager'], '<!-- switcher -->' . $link ), strpos( $pages['manager'], $link ) < strpos( $pages['manager'], '<header class="wpcpm-head">' ), strpos( $pages['student'], 'Open the enrollment card' ), strpos( $pages['student'], 'wpcpm_enrollment' ) ),
	array( 1, true, false, false ) );
$GLOBALS['enrollments'][30] = $three;
$three_pages = freeze_pages( 'program' );
preg_match_all( '#<li class="wpcpm-student__program"[^>]*>.*?</li>#s', $three_pages['student'], $program_rows );
ck( 'My programs in site mode, three enrollments: original order, current row has no Open, every other row opens the Report form enrollment',
	array( count( $program_rows[0] ), false !== strpos( $program_rows[0][0] ?? '', '150-hour Track' ), false !== strpos( $program_rows[0][1] ?? '', 'Marketing Track' ), false !== strpos( $program_rows[0][2] ?? '', 'Developer Track' ), false !== strpos( $program_rows[0][0] ?? '', 'aria-current="true"' ), strpos( $program_rows[0][0] ?? '', '>Open<' ), substr_count( $three_pages['student'], 'wpcpm_view=report&wpcpm_enrollment=' ), substr_count( $three_pages['manager'], 'wpcpm_student_view=30">Open' ) ),
	array( 3, true, true, true, true, false, 2, 2 ) );

// Draw only the list so the unavailable page and Report form can be tested independently of the frame.
$programs_only = static function () {
	$method = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_programs' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	ob_start();
	$method->invoke( null, $GLOBALS['program'], $GLOBALS['users'][30] );
	return (string) ob_get_clean();
};
$GLOBALS['drawn_key'][30] = '';
$GLOBALS['shown_key'][30] = '';
$unselected = $programs_only();
preg_match_all( '#<li class="wpcpm-student__program"[^>]*>.*?</li>#s', $unselected, $unselected_rows );
ck( 'My programs missing shown key: first row current without Open, other rows keep Open',
	array( substr_count( $unselected, 'aria-current="true"' ), false !== strpos( $unselected_rows[0][0] ?? '', 'aria-current="true"' ), strpos( $unselected_rows[0][0] ?? '', '>Open<' ), substr_count( $unselected, '>Open<' ) ),
	array( 1, true, false, 2 ) );
$GLOBALS['drawn_key'][30] = 'enrLUEXAMPLECUR30';
unset( $GLOBALS['shown_key'][30] );
$GLOBALS['opts']['wpcpm_student_page_id'] = 8;
ck( 'My programs unpublished page: empty view URL prints no Open link',
	array( WPCPM_Students_Dashboard::view_url( 'report' ), strpos( $programs_only(), '>Open<' ), strpos( $programs_only(), 'href=""' ) ), array( '', false, false ) );
$GLOBALS['opts']['wpcpm_student_page_id'] = 7;
$kept_program = $GLOBALS['program'];
$GLOBALS['program'] = array();
ck( 'My programs empty program: unavailable Report form prints no Open links',
	array( substr_count( $programs_only(), '<li class="wpcpm-student__program"' ), strpos( $programs_only(), '>Open<' ) ), array( 3, false ) );
$GLOBALS['program'] = $kept_program;

$GLOBALS['shown_key'][30] = 'enrLUEXAMPLEOLD30';
ck( 'an earlier enrollment opened: the link is to the one shown',
	substr_count( freeze_pages()['manager'], 'wpcpm_view=students&amp;wpcpm_enrollment=enrLUEXAMPLEOLD30' ) + substr_count( freeze_pages()['manager'], 'wpcpm_view=students&wpcpm_enrollment=enrLUEXAMPLEOLD30' ), 1 );
unset( $GLOBALS['shown_key'][30] );
$GLOBALS['admin_page'] = '';
ck( 'the Administrator Dashboard with no address of its own: no link', strpos( freeze_pages()['manager'], 'Open the enrollment card' ), false );
$GLOBALS['admin_page']    = 'https://example.test/administrator-dashboard/';
$GLOBALS['drawn_key'][30] = '';
$GLOBALS['enrollments'][30] = array();
ck( 'no enrollment drawn: no link', strpos( freeze_pages()['manager'], 'Open the enrollment card' ), false );
$GLOBALS['people_on_site'] = false;
unset( $GLOBALS['switcher_marker'], $GLOBALS['enrollments'], $GLOBALS['drawn_key'], $GLOBALS['admin_page'] );

/**
 * The page with the words the menu's red count had before 1.123.141: "1 waits" and "3 wait" for "1 pending" and "3 pending".
 *
 * @param string $html The page.
 * @return string
 */
function count_before_141( $html ) {
	return (string) preg_replace_callback(
		'#((?:<span class="screen-reader-text">, |class="wpcpm-frame__badge[^>]*>)([\d,]+)) pending(?=</span>)#',
		static function ( $m ) { return $m[1] . ( '1' === $m[2] ? ' waits' : ' wait' ); },
		(string) $html
	);
}

/**
 * The page with the menu it had before 1.123.149: the student's Tools in the place of Tools and resources, and nothing
 * there for an Administrator, who had no Tools. So each hash still says that nothing else on the page moved.
 *
 * @param string $html The page.
 * @param bool   $own  True for the student's own page.
 * @return string
 */
function tools_before_149( $html, $own = true ) {
	return (string) preg_replace_callback(
		'~<li><a class="wpcpm-frame__item" href="[^"]*wpcpm_view=tools[^"]*">(?:(?!</a>).)*</a></li>~s',
		static function ( $m ) use ( $own ) {
			return $own ? str_replace( array( '>Tools and resources<', WPCPM_Icons::svg( 'bookmark', 20 ) ), array( '>Tools<', WPCPM_Icons::svg( 'tag', 20 ) ), $m[0] ) : '';
		},
		(string) $html
	);
}

echo "\n=== My program on the shared parts and legacy pin ===\n";
$GLOBALS['people_on_site']  = true;
$GLOBALS['drawn_key'][30]   = 'enrLUEXAMPLECUR30';
$GLOBALS['enrollments'][30] = $three;
$GLOBALS['program']         = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example.org/form', 'email' => 'lu.example@example.org', 'username' => 'luexample' );
$GLOBALS['tiers_live']      = false;
$GLOBALS['partners_line']   = array();

WPCPM_UI::set_live( $report_cards_off );
$site_before = freeze_pages( 'program' );
ck( 'My program legacy bytes for student match base', md5( tools_before_149( count_before_141( $site_before['student'] ) ) ), '9043333a7fc2f0f57ff1290da4d71c4b' );
ck( 'My program legacy bytes for Administrator match base', md5( tools_before_149( count_before_141( $site_before['manager'] ), false ) ), '13b194a7ebfac7da9fd20c13824b201d' );

$GLOBALS['people_on_site'] = false;
$off_before                = freeze_pages( 'program' );
ck( 'My program off site mode legacy bytes match base', md5( tools_before_149( count_before_141( $off_before['student'] ) ) ), '800c430339ba989e56b057c51a481bf5' );

$GLOBALS['people_on_site'] = true;
$GLOBALS['program']        = array( 'status' => 'Marketing Track', 'link' => 'https://airtable.example.org/form' );
$hours_before              = freeze_pages( 'program' );
ck( 'My hours legacy bytes match base', md5( tools_before_149( count_before_141( $hours_before['student'] ) ) ), '5bf0ae04654c05f1c811f38ce325d334' );

$GLOBALS['program']       = array( 'status' => 'Marketing Track', 'no_hours' => true );
$GLOBALS['tiers_live']    = true;
$GLOBALS['partners_line'] = array( 'marketing' => '<div class="wpcpm-student__partners"><p class="wpcpm-student__partners-lead">In partnership with</p></div>' );
$partners_before          = freeze_pages( 'program' );
ck( 'Partners of your track legacy bytes match base', md5( tools_before_149( count_before_141( $partners_before['student'] ) ) ), '1d010fe5af5c3dd303df457377342c84' );

// Restore full site-mode fixture with course, hours and three enrollments.
$GLOBALS['program']       = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example.org/form', 'email' => 'lu.example@example.org', 'username' => 'luexample' );
$GLOBALS['tiers_live']    = false;
$GLOBALS['partners_line'] = array();

WPCPM_UI::set_live( array( 'report-cards', 'institution', 'administrator' ) );
try {
	$site_after = freeze_pages( 'program' );
	foreach ( $site_after as $reader => $html ) {
		ck( $reader . ' My program parts branch: root marks surface on and uses shared blocks and headings without legacy card wrappers',
			array(
				false !== strpos( $html, 'wpcpm-student--program wpcpm-ui-on' ),
				substr_count( $html, '<section class="wpcpm-ui-block' ) >= 3,
				false !== strpos( $html, '<h3 class="wpcpm-ui-h">My programs</h3>' ),
				false !== strpos( $html, '<h3 class="wpcpm-ui-h">My course</h3>' ),
				false !== strpos( $html, '<h3 class="wpcpm-ui-h">My profile</h3>' ),
				false === strpos( $html, 'wpcpm-student__section' ),
				false === strpos( $html, 'wpcpm-student__heading' ),
				false === strpos( $html, '<details' ),
			),
			array( true, true, true, true, true, true, true, true ) );
		ck( $reader . ' My program parts branch: My programs, My course, then My profile order with no Earlier tracks',
			array(
				strpos( $html, '<h3 class="wpcpm-ui-h">My programs</h3>' ) < strpos( $html, 'wpcpm-module--course' ),
				strpos( $html, 'wpcpm-module--course' ) < strpos( $html, '<h3 class="wpcpm-ui-h">My profile</h3>' ),
				strpos( $html, 'Earlier tracks' ),
			),
			array( true, true, false ) );
		ck( $reader . ' My program parts branch: My programs uses shared list with three rows, current row without Open, and quiet Open buttons',
			array(
				false !== strpos( $html, '<ul class="wpcpm-ui-list wpcpm-ui-list--under">' ),
				substr_count( $html, '<li ' ) >= 3 && substr_count( $html, 'wpcpm-ui-list__row' ) === 3,
				substr_count( $html, 'aria-current="true"' ),
				substr_count( $html, 'wpcpm-btn--quiet' ),
				false === strpos( $html, 'wpcpm-student__programs' ),
				false !== strpos( $html, '150-hour Track' ) && false !== strpos( $html, 'Marketing Track' ) && false !== strpos( $html, 'Developer Track' ),
			),
			array( true, true, 1, 2, true, true ) );
		ck( $reader . ' My program parts branch: My course uses shared actions and primary course button',
			array(
				false !== strpos( $html, '<div class="wpcpm-ui-actions">' ),
				false !== strpos( $html, 'class="wpcpm-btn" href="' . WPCPM_Program::course_url( $GLOBALS['program']['status'] ) . '" rel="noopener noreferrer" target="_blank">Open your course</a>' ),
				false === strpos( $html, 'wpcpm-button' ),
			),
			array( true, true, true ) );
		ck( $reader . ' My program parts branch: My profile uses shared key and value table with eight row headers and no Program or Internship duration',
			array(
				false !== strpos( $html, '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table">' ),
				substr_count( $html, '<th scope="row" role="rowheader" class="wpcpm-ui-cell--text">' ),
				false === strpos( $html, 'wpcpm-student__table' ),
				false === strpos( $html, 'wpcpm-student__label' ),
				false === strpos( $html, '>Program<' ),
				false === strpos( $html, 'Internship duration' ),
			),
			array( true, 8, true, true, true, true ) );
	}
	ck( 'My program parts branch: Administrator quiet Open buttons carry wpcpm_student_view and student links do not',
		array(
			substr_count( $site_after['manager'], 'class="wpcpm-btn wpcpm-btn--quiet"' ),
			substr_count( $site_after['manager'], 'wpcpm_view=report&amp;wpcpm_enrollment=' ) + substr_count( $site_after['manager'], 'wpcpm_view=report&wpcpm_enrollment=' ),
			substr_count( $site_after['manager'], 'wpcpm_student_view=30' ) >= 2,
			false === strpos( $site_after['student'], 'wpcpm_student_view=' ),
		),
		array( 2, 2, true, true ) );

	$GLOBALS['people_on_site'] = false;
	$off_after                 = freeze_pages( 'program' );
	ck( 'My program parts branch off site mode: one shared row, no Open, no Earlier tracks',
		array(
			substr_count( $off_after['student'], 'wpcpm-ui-list__row' ),
			strpos( $off_after['student'], '>Open<' ),
			strpos( $off_after['student'], 'Earlier tracks' ),
		),
		array( 1, false, false ) );

	$GLOBALS['people_on_site'] = true;
	$GLOBALS['program']        = array( 'status' => 'Marketing Track', 'link' => 'https://airtable.example.org/form' );
	$hours_after               = freeze_pages( 'program' );
	ck( 'My hours parts branch: shared block heading and hours marker without legacy section class',
		array(
			false !== strpos( $hours_after['student'], '<h3 class="wpcpm-ui-h">My hours</h3>' ),
			false !== strpos( $hours_after['student'], '<!-- hours -->' ),
			false === strpos( $hours_after['student'], 'wpcpm-student__links--hours' ),
		),
		array( true, true, true ) );

	$GLOBALS['program']       = array( 'status' => 'Marketing Track', 'no_hours' => true );
	$GLOBALS['tiers_live']    = true;
	$GLOBALS['partners_line'] = array( 'marketing' => '<div class="wpcpm-student__partners"><p class="wpcpm-student__partners-lead">In partnership with</p></div>' );
	$partners_after           = freeze_pages( 'program' );
	ck( 'Partners of your track parts branch: shared block heading and partners line without legacy section class',
		array(
			false !== strpos( $partners_after['student'], '<h3 class="wpcpm-ui-h">Partners of your track</h3>' ),
			false !== strpos( $partners_after['student'], 'In partnership with' ),
			false === strpos( $partners_after['student'], 'wpcpm-student__links--partners' ),
		),
		array( true, true, true ) );

	$GLOBALS['program']       = array();
	$GLOBALS['tiers_live']    = false;
	$GLOBALS['partners_line'] = array();
	$empty_after              = freeze_pages( 'program' );
	ck( 'My profile empty program on parts branch: uses shared muted intro sentence',
		array(
			false !== strpos( $empty_after['student'], '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Your program details are not here yet. They appear here once you are enrolled.</p>' ),
			false === strpos( $empty_after['student'], 'wpcpm-dashboard__empty' ),
		),
		array( true, true ) );
} finally {
	WPCPM_UI::set_live( $report_cards_off );
}

$GLOBALS['people_on_site']  = true;
$GLOBALS['program']         = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example.org/form', 'email' => 'lu.example@example.org', 'username' => 'luexample' );
$GLOBALS['tiers_live']      = false;
$GLOBALS['partners_line']   = array();
ck( 'My program switch off restores legacy bytes exactly', freeze_pages( 'program' ), $site_before );
$GLOBALS['people_on_site'] = false;
unset( $GLOBALS['enrollments'], $GLOBALS['drawn_key'] );

echo "\n=== Deleted dead Report Card CSS selectors (M1) ===\n";
$dead_css = array(
	'assets/css/student.css'   => array(
		'.wpcpm-mentor-card',
		'.wpcpm-mentor-card__body',
		'.wpcpm-mentor-card__name',
		'.wpcpm-mentor-card__jobline',
		'.wpcpm-mentor-card__location',
		'.wpcpm-mentor-card__teams',
		'.wpcpm-mentor-card__teams-label',
		'.wpcpm-module__mover',
		'.wpcpm-module__move',
	),
	'assets/css/calendar.css'  => array(
		'.wpcpm-calls__side',
		'.wpcpm-avatar--lg',
	),
	'assets/css/dashboard.css' => array(
		'.wpcpm-dashboard__mentor',
		'.wpcpm-dashboard__mentor-name',
	),
);
foreach ( $dead_css as $rel => $selectors ) {
	$sheet = (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel );
	foreach ( $selectors as $selector ) {
		ck( $rel . ' no longer styles ' . $selector, preg_match( '/' . preg_quote( $selector, '/' ) . '(?![a-zA-Z0-9_-])/', $sheet ), 0 );
	}
}
$kept_student_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/student.css' );
ck( 'assets/css/student.css keeps .wpcpm-module and .wpcpm-module:last-of-type', array( false !== strpos( $kept_student_css, ".wpcpm-module {\n" ), false !== strpos( $kept_student_css, ".wpcpm-module:last-of-type {\n" ) ), array( true, true ) );

printf( "\n%s (%d checks)\n", $fail ? "FAILED ($fail)" : 'ALL PASS', $n );
exit( $fail ? 1 : 0 );
