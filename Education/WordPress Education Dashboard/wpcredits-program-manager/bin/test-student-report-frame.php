<?php
/**
 * The Student Report Card in the dashboards' frame: a view per menu item, the module arrows gone, the menu,
 * the Administrator's choice state and the reader's language picker.
 *
 * - The page opens the frame (`wpcpm-frame wpcpm-frame--student`), its root names the view, and each view draws
 *   its own cards: My programs the programs list, profile and course, Report form the forms, My mentor the mentor's card and
 *   the calls with no events list, AI Mentor the tutor, Events the sponsors' events, Tools the offers.
 * - Every `wpcpm-module-<key>` a view draws belongs to that view; no mover form, no `wpcpm-modules` script, no
 *   resources box, no tools count line.
 * - A view the reader may not open draws the Overview.
 * - The menu: the views, the updates, the guide, "Start here" while it is published, the Slack link and how to join
 *   Slack; counts in words.
 * - "Choose a student" for an Administrator with nobody chosen, who is not a student, with more than one to choose.
 * - The language picker: once in the frame's top bar when the theme owns the page, once at the top of the
 *   page when it does not, never for an Administrator.
 * - The drawings go to the layout harness on the surface `student`.
 *
 * Run: php bin/test-student-report-frame.php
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

$GLOBALS['opts']        = array( 'wpcpm_student_page_id' => 7 );
$GLOBALS['users']       = array();
$GLOBALS['uid']         = 0;
$GLOBALS['caps']        = false;
$GLOBALS['umeta']       = array();
$GLOBALS['program']     = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example/form' );
$GLOBALS['enqueued']    = array();
$GLOBALS['registered']  = array();
$GLOBALS['support']     = array();
$GLOBALS['events_on']   = true;
$GLOBALS['tools_on']    = true;
$GLOBALS['tools_empty'] = false;
$GLOBALS['tutor_on']    = false;
$GLOBALS['updates_on']  = true;
$GLOBALS['start_url']   = 'https://example.test/start-here/';
$GLOBALS['frozen']      = '';
$GLOBALS['open_items']  = 0;
$GLOBALS['report_done'] = true;
$GLOBALS['notice']      = '';
$GLOBALS['calendar']    = array();
$GLOBALS['switcher']    = array();
$GLOBALS['site']        = true;
$GLOBALS['shown']       = array( 30 => 'enrEXAMPLE0000030' );
$GLOBALS['guide_page']  = true;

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
function wp_enqueue_style( $h ) { $GLOBALS['styles_asked'][] = $h; }
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function wp_register_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_script( $h, $s, $d = array(), $v = false, $f = false ) { $GLOBALS['registered'][ $h ] = array( 'src' => $s ); }
function wp_script_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['enqueued'], true ); }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function wp_get_current_user() { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ $GLOBALS['uid'] ] : new WP_User( 0 ); }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function current_user_can( $cap ) { return (bool) $GLOBALS['caps']; }
function user_can( $user, $cap ) { return current_user_can( $cap ); }
function get_user_by( $f, $v ) { return isset( $GLOBALS['users'][ (int) $v ] ) ? $GLOBALS['users'][ (int) $v ] : false; }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ( 'first_name' === $k ? 'Example' : '' ); }
function get_users( $args = array() ) { $GLOBALS['get_users_calls'] = ( $GLOBALS['get_users_calls'] ?? 0 ) + 1; return array_values( array_filter( $GLOBALS['users'], function ( $u ) { return in_array( 'wpcpm_student', $u->roles, true ); } ) ); }
function human_time_diff( $from, $to = 0 ) { return '2 hours'; }
function wp_login_url( $r = '' ) { return 'https://example.test/wp-login.php'; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img class="wpcpm-frame__avatar" alt="" src="https://example.test/avatar.png">'; }
function get_theme_support( $f ) { return 'wpcpm-dashboard-frame' === $f && array() !== $GLOBALS['support'] ? array( $GLOBALS['support'] ) : false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function get_post_status( $id ) { return 7 === (int) $id ? 'publish' : false; }
function get_permalink( $post = 0 ) {
	$id = $post instanceof WP_Post ? $post->ID : (int) $post;
	$by = array( 500 => 'https://example.test/student-guide/', 600 => 'https://example.test/updates/student-welcome/' );
	return isset( $by[ $id ] ) ? $by[ $id ] : 'https://example.test/student-dashboard/';
}
function get_page_by_path( $path ) { return $GLOBALS['guide_page'] && 'student-guide' === $path ? new WP_Post( 500 ) : null; }
function get_queried_object_id() { return 7; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce">'; }
function selected( $a, $b = true, $e = true ) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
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
	public static function get_mentor( $id ) { return $GLOBALS['mentor'] ?? array(); }
}
class WPCPM_Dashboards {
	public static function nothing_to_show( $a, $m ) { return 'nothing'; }
	public static function render_switcher( array $args ) { $GLOBALS['switcher'] = $args; if ( ! empty( $GLOBALS['real_switcher'] ) ) { WPCPM_Test_Dashboards::render_switcher( $args ); } else { echo '<!-- switcher -->'; } }
}
class WPCPM_Two_Factor { public static function prompt( $u ) {} }
// The picker prints nothing for an Administrator, as the real one does.
class WPCPM_Language {
	public static function picker( $user = null, $modifier = '' ) {
		$user = null === $user ? wp_get_current_user() : $user;
		if ( $user instanceof WP_User && ! in_array( 'administrator', $user->roles, true ) ) {
			echo '<details class="wpcpm-language' . ( '' !== $modifier ? ' ' . $modifier : '' ) . '"><summary class="wpcpm-language__current"><span class="wpcpm-language__name">English</span></summary></details>';
		}
	}
}
class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';
	public static function is_track( $status ) { return '' !== self::track( $status ); }
	public static function hours_target( $status ) { return 0; }
	public static function course_url( $s ) { return in_array( $s, array( '', 'Marketing Track', 'Paused', 'Pending graduation', 'Graduate' ), true ) ? '' : 'https://learn.example/course'; }
	public static function label( $s ) { return (string) $s; }
	public static function track( $s ) { return 'WordPress Credits Program 150h' === $s ? '150h' : ''; }
	public static function program_field( $s, $u = 0 ) { return array( 'label' => 'Program', 'value' => 'Program row' ); }
	public static function course_status( $s, $u = 0 ) { return (string) $s; }
}
class WPCPM_Track_Partners { public static function render_line( $key, $today = '', $keys = null ) { return ''; } }
class WPCPM_Mentors_Dashboard {
	const STYLE = 'wpcpm-dashboard';
	// A one-pixel picture, so the drawing the layout harness reads has an image that loads.
	public static function avatar_url( $username, $email, $size = 64 ) { return 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'; }
	public static function __callStatic( $n, $a ) { return ''; }
}
class WPCPM_Mentors_Sync { public static function resolve_stored( $v, $k = '' ) { return ''; } }
class WPCPM_Contribution_Teams { public static function __callStatic( $n, $a ) { return ''; } }
class WPCPM_Content_Access { const META_KEY = 'wpcpm_access'; }
class WPCPM_Settings { public static function get_value( $k, $d = '' ) { return $d; } }
class WPCPM_Flash { public static function peek( $channel ) { return $GLOBALS['report_status'] ?? ''; } }
class WPCPM_Student_Report_Form {
	const STYLE = 'wpcpm-report-form';
	public static function enqueue_style(): void { wp_enqueue_style( self::STYLE ); }
	public static function status() { return ''; }
	public static function fields( $track ) { return array(); }
	public static function render( $s, $p ) { echo '<!-- report-form -->'; }
	public static function render_hours( $s, $p ) { echo '<!-- hours -->'; }
	public static function enrollment_key( $id ) { return $GLOBALS['shown'][ (int) $id ] ?? ''; }
	public static function shown_key( $id ) { return $GLOBALS['asked_key'] ?? $GLOBALS['shown'][ (int) $id ] ?? ''; }
	public static function tracks_of( $id ) { return array(); }
	public static function hours_unlogged( $s, $p ) { return false; }
	public static function code_row( $id ) { return null; }
}
class WPCPM_Student_Feedback {
	public static function forms() { return array( 'f1' => array(), 'f2' => array(), 'f3' => array(), 'f4' => array() ); }
	public static function render( $s, $p ) { echo '<!-- feedback -->'; }
	public static function waiting_forms( $s, $p ) { return array(); }
}
class WPCPM_Student_Checklist {
	public static function applies( $s ) { return $GLOBALS['open_items'] > 0; }
	public static function open_count( $s ) { return $GLOBALS['open_items']; }
	public static function summary( $s ) { return 'Example summary.'; }
	public static function report_started( $id ) { return $GLOBALS['report_done']; }
	public static function render( $s, $v ) { return $GLOBALS['open_items'] > 0 ? '<section id="wpcpm-checklist"><!-- checklist --></section>' : ''; }
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return ''; }
	public static function mentor_for_student( $id ) { return null; }
	public static function for_student( $id, $upcoming = true ) { return array(); }
}
class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function slots( $id, $days = 0 ) { return array(); }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'UTC' ); }
}
class WPCPM_Group_Sessions { public static function for_student( $id ) { return array(); } }
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
	public static function render_student( $s, $m, $lead = '', bool $events = true ) {
		$GLOBALS['calendar'][] = array( (int) $s->ID, $events );
		echo '<section class="wpcpm-student__section wpcpm-calls" id="wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3>' . $lead . '<!-- calendar -->' . ( $events ? '<section id="wpcpm-sevents"><!-- events --></section>' : '' ) . '</section>';
	}
}
class WPCPM_Student_Flags {
	public static function student_notice( $student, $viewer, $now = 0 ) { return $GLOBALS['notice']; }
	public static function may_say_talked( $id ) { return false; }
	public static function said_for( $id ) { return false; }
}
class WPCPM_Handbook_Assistant {
	const ARG                 = 'wpcpm_ask';
	const MAX_LENGTH          = 300;
	const STUDENT_GUIDE_PATH  = 'student-guide';
	public static function guides() {
		return array(
			'student' => array(
				'label' => 'Student guide',
				'url'   => 'https://example.test/student-guide/',
				'slack' => 'https://example.test/slack/students',
				'chat'  => 'Ask in the WordPress Credits Slack channel',
			),
		);
	}
	public static function is_available() { return true; }
	public static function user_can_ask() { return true; }
	public static function page_url() { return 'https://example.test/need-help/'; }
	public static function nonce_field() { return '<input type="hidden" name="ask_nonce" value="n">'; }
}
class WPCPM_Sponsor_Tools {
	public static function offers_for( $audience, $viewer ) { return array(); }
	const AUDIENCE_STUDENTS = 'students';
	public static function enabled( $audience ) { return $GLOBALS['tools_on']; }
	public static function render( $a, $u ) {
		if ( ! empty( $GLOBALS['tools_empty'] ) ) {
			return;
		}
		echo '<section class="wpcpm-student__section wpcpm-tools" id="wpcpm-tools"><!-- tools --></section>';
	}
}
class WPCPM_Sponsor_Event { public static function open_for( $viewer ) { return array(); } }
class WPCPM_Sponsor_Event_List {
	const BACK_STUDENT = 'student';
	public static function shows( $viewer ) { return $GLOBALS['events_on']; }
	public static function render( $viewer, $back ) { echo '<section id="wpcpm-sevents"><!-- events --></section>'; }
}
class WPCPM_Tutor {
	public static function shows_card( $student, $viewer, $can_manage ) { return $GLOBALS['tutor_on']; }
	public static function render_card( WP_User $student, WP_User $viewer, bool $can_manage ): string { return $GLOBALS['tutor_on'] ? '<section class="wpcpm-tutor" id="wpcpm-tutor"><!-- tutor --></section>' : ''; }
}
class WPCPM_Updates {
	public static function posts( $max = 5, $audience = '' ) { return $GLOBALS['updates_on'] ? array( new WP_Post( 600 ) ) : array(); }
}
class WPCPM_Start_Pages { public static function start_url() { return $GLOBALS['start_url']; } public static function matcher_url() { return 'https://example.test/team-matcher/'; } }
class WPCPM_People_Freeze { public static function card_line( $user = null ): string { return $GLOBALS['frozen']; } }
class WPCPM_People { const SOURCE_RECORD = 'record'; public static function enrollment( $key, $source = '' ) { return null; } public static function on_site() { return $GLOBALS['site']; } }
class WPCPM_Administrators_Dashboard {
	const VIEW_STUDENTS = 'students';
	public static function page_url() { return 'https://example.test/administrators/'; }
	public static function view_url( $view ) { return 'https://example.test/administrators/?wpcpm_view=' . $view; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
if ( ! class_exists( 'WPCPM_Resources_Store' ) ) {
	final class WPCPM_Resources_Store { public static function hidden() { return array(); } public static function rows_for( $audience ) { return array(); } }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require_once __DIR__ . '/stubs/join-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
/** Nobody here waits for a decision on a registration, which has a suite of its own. */
class WPCPM_Student_Registration {
	public static function waits_since( $user ) { return null; }
}

$GLOBALS['users'][1]  = new WP_User( 1, 'Program Manager', array( 'administrator' ) );
$GLOBALS['users'][30] = new WP_User( 30, 'Lu Example', array( 'wpcpm_student' ) );
$GLOBALS['users'][31] = new WP_User( 31, 'Another Example', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][30] = array( 'wpcpm_student_record' => 'recSTU1', 'wpcpm_student_updated' => time() - 60 );
$GLOBALS['umeta'][31] = array( 'wpcpm_student_record' => 'recSTU2' );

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
		// The card inside the frame's main column, as the frame's own suite draws the chrome around it.
		$from = strpos( $html, '<div class="wpcpm-dashboard wpcpm-student' );
		$card = false === $from ? $html : preg_replace( '#(</div>){3}\s*$#', '', substr( $html, $from ) );
		wpcpm_layout_keep( $name, $card, 'student' );
	}
}
/** An interface that is not there yet is a failed check, so the whole table runs on the old code. */
function answer( $method, ...$args ) { return is_callable( array( 'WPCPM_Students_Dashboard', $method ) ) ? WPCPM_Students_Dashboard::$method( ...$args ) : null; }
function module_ids( $html ) { preg_match_all( '/id="wpcpm-module-([a-z\-]+)"/', $html, $m ); return $m[1]; }
function page( $uid, $caps, array $get = array(), array $support = array() ) {
	$GLOBALS['uid']      = $uid;
	$GLOBALS['caps']     = $caps;
	$GLOBALS['support']  = $support;
	$GLOBALS['enqueued'] = array();
	$GLOBALS['calendar'] = array();
	$GLOBALS['switcher'] = array();
	$_GET                = $get;
	WPCPM_Students_Dashboard::forget();
	return WPCPM_Students_Dashboard::render();
}
function root( $html ) { return 1 === preg_match( '/<div class="wpcpm-dashboard wpcpm-student ([a-z0-9_\- ]+)">/', $html, $m ) ? $m[1] : ''; }
function col( $rows, $key ) { return array_column( is_array( $rows ) ? $rows : array(), $key ); }
function items_of( $args ) { return is_array( $args ) && isset( $args['groups'][0]['items'] ) ? $args['groups'][0]['items'] : array(); }
function help_of( $args ) { return is_array( $args ) && isset( $args['help'] ) ? $args['help'] : array(); }
function labels( $args ) { return col( items_of( $args ), 'label' ); }
function help_labels( $args ) { return col( help_of( $args ), 'label' ); }
function as_student( $current = 'overview', $student = null ) {
	$GLOBALS['uid']  = 30;
	$GLOBALS['caps'] = false;
	$_GET            = array();
	WPCPM_Students_Dashboard::forget();
	return answer( 'menu_args', $current, $student );
}

function as_choice() {
	$GLOBALS['uid']  = 1;
	$GLOBALS['caps'] = true;
	$_GET            = array();
	WPCPM_Students_Dashboard::forget();
	return answer( 'menu_args', 'overview', null );
}

$views = array( 'overview', 'program', 'report', 'mentor', 'ai-mentor', 'events', 'tools' );
$all   = array( 'overview', 'program', 'report', 'mentor', 'ai-mentor', 'events', 'tools' );

echo "=== The title ===\n";
ck( 'the card is named in full', answer( 'title' ), 'Student Report Card' );

echo "\n=== The frame and the Overview ===\n";
$GLOBALS['open_items']  = 2;
$GLOBALS['report_done'] = false;
$GLOBALS['frozen']      = '';
$html                   = page( 30, false );
ck( 'the page opens the frame of the student page, the switch\'s class on it', has( $html, '<div class="wpcpm-frame wpcpm-frame--student wpcpm-ui-on" data-wpcpm-frame>' ), true );
ck( 'the root names the card and the Overview, the switch\'s class on it', root( $html ), 'wpcpm-student--overview wpcpm-ui-on' );
ck( 'the head names the student, with the name breakable', has( $html, '<h2 class="wpcpm-head__title">Lu Example</h2>' ), true );
ck( 'the head leaves the old updated fact out', has( $html, 'Last updated 2 hours ago.' ), false );
ck( 'what waits and what is good to know are drawn from the rows', array( has( $html, 'Waiting for you' ), has( $html, 'Your first weeks' ), has( $html, 'Start your report form' ), has( $html, 'Good to know' ), has( $html, 'No mentor yet' ) ), array( true, true, true, true, true ) );
ck( 'the Overview draws no module but the first weeks\' checklist, and no card of a view', array( module_ids( $html ), has( $html, '<!-- report-form -->' ), has( $html, '<!-- calendar -->' ) ), array( array( 'start' ), false, false ) );
ck( 'the old grid of the profile and the mentor is not on the Overview', array( has( $html, 'wpcpm-student__grid' ), has( $html, 'My mentor</h3>' ) ), array( false, false ) );
ck( 'the old "last updated" line at the foot of the page is gone', has( $html, 'wpcpm-dashboard__updated' ), false );
ck( 'no frozen line while the record is not frozen', has( $html, 'wpcpm-student__section--frozen' ) || has( $html, 'Saving waits' ), false );
$GLOBALS['frozen'] = 'Saving waits until Monday. Everything can be read.';
$html              = page( 30, false );
ck( 'the frozen line is a fact of the Overview head, once', substr_count( $html, 'Saving waits until Monday. Everything can be read.' ), 1 );
$GLOBALS['frozen'] = '';
$GLOBALS['notice'] = '<div class="wpcpm-quiet__notice"><!-- quiet --></div>';
$html              = page( 30, false );
ck( 'the quiet notice is printed under the Waiting heading as its markup', 1 === preg_match( '#<h2 class="wpcpm-ui-h" id="wpcpm-student-overview-waiting">Waiting for you</h2><div class="wpcpm-quiet__notice"><!-- quiet --></div>#', $html ), true );
$GLOBALS['notice'] = '';
$GLOBALS['open_items']  = 0;
$GLOBALS['report_done'] = true;
$html                   = page( 30, false );
ck( 'with nothing waiting the group says so', has( $html, 'Nothing waits for you.' ), true );

echo "\n=== One view per menu item ===\n";
$GLOBALS['tutor_on'] = true;
$expect = array(
	'program'   => array( 'ids' => array( 'course' ), 'in' => array( 'My hours' => false, 'Program row' => true, 'My programs</h3>' => true, 'Internship duration' => false, 'Earlier tracks' => false, '<!-- hours -->' => true ), 'lede' => 'Your programs, past and current, then the course or the hours on record and your profile.', 'title' => 'My programs' ),
	'report'    => array( 'ids' => array( 'forms' ), 'in' => array( '<!-- report-form -->' => true, '<!-- feedback -->' => false ), 'lede' => 'The report form and the feedback forms.', 'title' => 'Report form' ),
	'mentor'    => array( 'ids' => array( 'calls' ), 'in' => array( '<!-- calendar -->' => true, 'My mentor</h3>' => true, 'wpcpm-sevents' => false ), 'lede' => '', 'title' => 'My mentor' ),
	'ai-mentor' => array( 'ids' => array( 'tutor' ), 'in' => array( '<!-- tutor -->' => true ), 'lede' => '', 'title' => 'AI Mentor' ),
	'events'    => array( 'ids' => array(), 'in' => array( 'id="wpcpm-sevents"' => true, '<!-- calendar -->' => false ), 'lede' => 'Events the program\'s sponsors host for students.', 'title' => 'Events' ),
	// Tools and resources (1.123.149), at the address the Tools view had: the student's rows, then the sponsors' offers.
	'tools'     => array( 'ids' => array( 'tools' ), 'in' => array( '>Slack</h3>' => true, '>Guides and answers</h3>' => true, '>WordPress Playground</a></h3>' => true, '>Free tools from WordPress.org</h3>' => true, '>From our sponsors</h3>' => true, 'https://example.test/team-matcher/' => true, '<!-- tools -->' => true ), 'lede' => 'Pick a tool and start making something.', 'title' => 'Tools and resources' ),
);
foreach ( $expect as $view => $want ) {
	$html = page( 30, false, array( 'wpcpm_view' => $view ) );
	ck( "$view: the root names the view, the switch's class on it", root( $html ), 'wpcpm-student--' . $view . ' wpcpm-ui-on' );
	ck( "$view: the head says its name", has( $html, '<h2 class="wpcpm-head__title">' . $want['title'] . '</h2>' ), true );
	ck( "$view: the lede", '' === $want['lede'] ? has( $html, 'wpcpm-head__lede' ) : has( $html, '<p class="wpcpm-head__lede">' . esc_html( $want['lede'] ) . '</p>' ), '' === $want['lede'] ? false : true );
	ck( "$view: the modules the view draws, each with its wrapper", module_ids( $html ), $want['ids'] );
	$in = array();
	foreach ( $want['in'] as $needle => $present ) {
		$in[ $needle ] = has( $html, $needle );
	}
	ck( "$view: what it holds", $in, $want['in'] );
	ck( "$view: no mover, no moving script, no resources box", array( has( $html, 'wpcpm_student_module_move' ), has( $html, 'wpcpm-module__mover' ), in_array( 'wpcpm-modules', $GLOBALS['enqueued'], true ), has( $html, 'wpcpm-resources' ) ), array( false, false, false, false ) );
	ck( "$view: the Overview's rows are not drawn", has( $html, 'Waiting for you' ), false );
}
$html = page( 30, false, array( 'wpcpm_view' => 'program' ) );
// What the student is in, what they do in it, then the reference rows (owner, 15 Dec 2026): the list, the course
// module, then the profile, so the hours box sits under the program it counts for.
ck( 'My programs draws the programs, then My course, then My profile',
	array( has( $html, 'wpcpm-module--course' ), has( $html, '<!-- hours -->' ), has( $html, 'My profile</h3>' ), strpos( $html, 'My programs</h3>' ) < strpos( $html, 'wpcpm-module--course' ), strpos( $html, '<!-- hours -->' ) < strpos( $html, 'My profile</h3>' ) ),
	array( true, true, true, true, true ) );
$html = page( 30, false, array( 'wpcpm_view' => 'mentor' ) );
$GLOBALS['mentor'] = array( 'name' => 'Example Mentor' );
ck( 'and says so under its title while the student has a mentor; with none it does not', has( page( 30, false, array( 'wpcpm_view' => 'mentor' ) ), '<p class="wpcpm-head__lede">The mentor, then the calendar to book a call.</p>' ), true );
unset( $GLOBALS['mentor'] );
$html = page( 30, false, array( 'wpcpm_view' => 'mentor' ) );
ck( 'My mentor draws the mentor card first and the calendar without the events list', array( strpos( $html, 'My mentor</h3>' ) < strpos( $html, '<!-- calendar -->' ), $GLOBALS['calendar'] ), array( true, array( array( 30, false ) ) ) );
echo "\n=== The report and the feedback, a tab each ===\n";
// "Find it faster", 1 January 2027: the feedback forms stood under the last row of the report.
$tabs_of = static function ( $html ) {
	$row = array();
	preg_match( '#<nav class="wpcpm-ui-pages" aria-label="Report form">(.*?)</nav>#', $html, $nav );
	preg_match_all( '#<a href="([^"]*)"( aria-current="page")? data-wpcpm-anchors="([^"]*)">([^<]*)</a>#', $nav[1] ?? '', $links, PREG_SET_ORDER );
	foreach ( $links as $link ) {
		$row[ $link[4] ] = array( html_entity_decode( $link[1] ), '' !== $link[2], $link[3] );
	}
	return $row;
};
$at      = 'https://example.test/student-dashboard/?wpcpm_view=report';
$parts   = array( 'wpcpm-report-form', 'wpcpm-feedback wpcpm-feedback-f1 wpcpm-feedback-f2 wpcpm-feedback-f3 wpcpm-feedback-f4' );
$asked_on = static function ( array $get ) { $GLOBALS['styles_asked'] = array(); page( 30, false, $get ); return array_values( array_intersect( array( WPCPM_Student_Report_Form::STYLE, WPCPM_Call_Calendar::STYLE ), $GLOBALS['styles_asked'] ) ); };
ck( 'the report, the feedback and the hours on My course ask for the report form\'s own sheet, which dresses them, and not for the calendar\'s', array( $asked_on( array( 'wpcpm_view' => 'report' ) ), $asked_on( array( 'wpcpm_view' => 'report', 'wpcpm_page' => 'feedback' ) ), $asked_on( array( 'wpcpm_view' => 'program' ) ) ), array_fill( 0, 3, array( WPCPM_Student_Report_Form::STYLE ) ) );
ck( 'the Overview, which wears nothing of either, asks for neither', $asked_on( array() ), array() );
$html    = page( 30, false, array( 'wpcpm_view' => 'report' ) );
$holds   = array( has( $html, 'id="wpcpm-report-form"' ), has( $html, 'id="wpcpm-feedback"' ), in_array( 'wpcpm-unsaved', $GLOBALS['enqueued'], true ) );
ck( 'the view\'s own address opens the report, with the other tab beside it', array( $tabs_of( $html ), $holds ), array( array( 'Report' => array( $at, true, $parts[0] ), 'Feedback' => array( $at . '&wpcpm_page=feedback', false, $parts[1] ) ), array( true, false, true ) ) );
$html    = page( 30, false, array( 'wpcpm_view' => 'report', 'wpcpm_page' => 'feedback' ) );
$holds   = array( has( $html, '<section class="wpcpm-ui-block" id="wpcpm-feedback"><!-- feedback --></section>' ), has( $html, '<!-- report-form -->' ), module_ids( $html ), in_array( 'wpcpm-unsaved', $GLOBALS['enqueued'], true ) );
ck( 'the other opens the feedback alone', array( $tabs_of( $html ), $holds ), array( array( 'Report' => array( $at, false, $parts[0] ), 'Feedback' => array( $at . '&wpcpm_page=feedback', true, $parts[1] ) ), array( true, false, array( 'forms' ), true ) ) );
$html    = page( 30, false, array( 'wpcpm_view' => 'report', 'wpcpm_page' => 'nonsense' ) );
ck( 'a page the view does not have opens the report', array( has( $html, '<!-- report-form -->' ), has( $html, '<!-- feedback -->' ) ), array( true, false ) );
$html    = page( 1, true, array( 'wpcpm_student_view' => '30', 'wpcpm_view' => 'report' ) );
ck( 'an Administrator keeps the student on both tabs', array_column( $tabs_of( $html ), 0 ), array( $at . '&wpcpm_student_view=30', $at . '&wpcpm_page=feedback&wpcpm_student_view=30' ) );
$GLOBALS['asked_key'] = 'enrEXAMPLEPAST030';
$html                 = page( 30, false, array( 'wpcpm_view' => 'report', 'wpcpm_enrollment' => 'enrEXAMPLEPAST030' ) );
unset( $GLOBALS['asked_key'] );
ck( 'and an earlier track opened on the card stays open on both', array_column( $tabs_of( $html ), 0 ), array( $at . '&wpcpm_enrollment=enrEXAMPLEPAST030', $at . '&wpcpm_page=feedback&wpcpm_enrollment=enrEXAMPLEPAST030' ) );
page( 30, false, array( 'wpcpm_view' => 'mentor' ) );
ck( 'no other view loads the script that asks about unsaved typing', in_array( 'wpcpm-unsaved', $GLOBALS['enqueued'], true ), false );

$html = page( 30, false, array( 'wpcpm_view' => 'events' ) );
ck( 'Events draws the sponsors\' events for the student', array( has( $html, 'id="wpcpm-sevents"' ), $GLOBALS['calendar'] ), array( true, array() ) );
$GLOBALS['tools_empty'] = true;
$html                   = page( 30, false, array( 'wpcpm_view' => 'tools' ) );
$GLOBALS['tools_empty'] = false;
ck( 'with no offer and no code the page keeps its rows and names no sponsor', array( root( $html ), has( $html, '<!-- tools -->' ), has( $html, 'Tools from our sponsors' ), has( $html, 'https://example.test/team-matcher/' ) ), array( 'wpcpm-student--tools wpcpm-ui-on', false, false, true ) );
$GLOBALS['tools_on'] = false;
$html                = page( 30, false, array( 'wpcpm_view' => 'tools' ) );
$GLOBALS['tools_on'] = true;
ck( 'the switch of the offers closes no page: the student\'s codes are still asked for', array( root( $html ), has( $html, '<!-- tools -->' ) ), array( 'wpcpm-student--tools wpcpm-ui-on', true ) );

echo "\n=== Every module anchor is on the view that holds it ===\n";
$on_view = true;
$cards   = WPCPM_Students_Dashboard::VIEW_CARDS;
foreach ( $views as $view ) {
	$html = page( 30, false, 'overview' === $view ? array() : array( 'wpcpm_view' => $view ) );
	foreach ( module_ids( $html ) as $key ) {
		$on_view = $on_view && in_array( 'module-' . $key, isset( $cards[ $view ] ) ? $cards[ $view ] : array(), true );
	}
}
ck( 'each wpcpm-module-<key> a view draws is listed for it in VIEW_CARDS', $on_view, true );

echo "\n=== A view the reader may not open draws the Overview ===\n";
$GLOBALS['tutor_on'] = false;
$html                = page( 30, false, array( 'wpcpm_view' => 'ai-mentor' ) );
ck( 'AI Mentor for a reader the card is not for', array( root( $html ), has( $html, '<!-- tutor -->' ) ), array( 'wpcpm-student--overview wpcpm-ui-on', false ) );
$GLOBALS['tutor_on'] = true;
$html                = page( 1, true, array( 'wpcpm_student_view' => '30', 'wpcpm_view' => 'tools' ) );
$tool_of             = page( 1, true, array( 'wpcpm_student_view' => '30', 'wpcpm_view' => 'tools', 'wpcpm_tool' => 'playground' ) );
ck( 'the link to a tool\'s page and its way back keep the student an Administrator looks at', array( 1 === preg_match( '#<h3[^>]*><a href="[^"]*wpcpm_student_view=30[^"]*wpcpm_tool=playground|<h3[^>]*><a href="[^"]*wpcpm_tool=playground[^"]*wpcpm_student_view=30#', $html ), 1 === preg_match( '#<p class="wpcpm-ui-back"><a href="[^"]*wpcpm_student_view=30[^"]*"#', $tool_of ) ), array( true, true ) );
ck( 'an Administrator gets the student\'s rows of Tools and resources, with no offer and no code, the guide keeping the student', array( root( $html ), has( $html, '<!-- tools -->' ), module_ids( $html ), has( $html, 'https://example.test/team-matcher/' ), substr_count( $html, 'https://example.test/student-guide/?wpcpm_student_view=30' ) ), array( 'wpcpm-student--tools wpcpm-ui-on', false, array(), true, 2 ) );
$html = page( 1, true, array( 'wpcpm_student_view' => '30', 'wpcpm_view' => 'events' ) );
ck( 'and Events', array( root( $html ), has( $html, 'wpcpm-sevents' ) ), array( 'wpcpm-student--overview wpcpm-ui-on', false ) );
$GLOBALS['program'] = array();
$html               = page( 30, false, array( 'wpcpm_view' => 'report' ) );
ck( 'the report form before the first sync', root( $html ), 'wpcpm-student--overview wpcpm-ui-on' );
$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example/form' );
$html               = page( 30, false, array( 'wpcpm_view' => 'nonsense' ) );
ck( 'an unknown view', root( $html ), 'wpcpm-student--overview wpcpm-ui-on' );
$html = page( 30, false, array( 'wpcpm_view' => 'guide' ) );
ck( 'the guide is a page of its own, never a view of this one', root( $html ), 'wpcpm-student--overview wpcpm-ui-on' );
$html = page( 30, false, array( 'wpcpm_month' => '2026-12' ) );
ck( 'an old calendar address opens My mentor', root( $html ), 'wpcpm-student--mentor wpcpm-ui-on' );

echo "\n=== The menu ===\n";
$GLOBALS['tutor_on']     = false;
$GLOBALS['open_items']  = 2;
$GLOBALS['report_done'] = false;
$args                   = as_student();
ck( 'the frame is the student page, named in full, for the student guide\'s Ask box', array( $args['page'] ?? null, $args['label'] ?? null, $args['audience'] ?? null ), array( 'student', 'Student Report Card', 'student' ) );
ck( 'the views in order, then the updates', labels( $args ), array( 'Overview', 'My programs', 'Report form', 'My mentor', 'Events', 'Program updates', 'Tools and resources' ) );
$items = isset( $args['groups'][0]['items'] ) ? $args['groups'][0]['items'] : array();
ck( 'each with its icon', col( $items, 'icon' ), array( 'home', 'profile', 'file', 'users', 'calendar', 'inbox', 'bookmark' ) );
ck( 'and its address, the Overview the bare page', col( $items, 'url' ), array(
	'https://example.test/student-dashboard/',
	'https://example.test/student-dashboard/?wpcpm_view=program',
	'https://example.test/student-dashboard/?wpcpm_view=report',
	'https://example.test/student-dashboard/?wpcpm_view=mentor',
	'https://example.test/student-dashboard/?wpcpm_view=events',
	'https://example.test/updates/student-welcome/',
	'https://example.test/student-dashboard/?wpcpm_view=tools',
) );
ck( 'the Overview is where the reader is', col( $items, 'current' ), array( true, false, false, false, false, false, false ) );
ck( 'counts in words: the Overview holds all that waits, a view what waits in it', col( $items, 'badge' ), array( '3 pending', '', '1 pending', '', '', '', '' ) );
ck( 'under Help: the guide, Start here, the Slack channel in the guide\'s words, and directly under it how to join Slack', help_labels( $args ), array( 'Student guide', 'Start here', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ) );
$help = isset( $args['help'] ) ? $args['help'] : array();
ck( 'with their icons and addresses', array( col( $help, 'icon' ), col( $help, 'url' ) ), array( array( 'book', 'route', 'slack', 'book' ), array( 'https://example.test/student-guide/', 'https://example.test/start-here/', 'https://example.test/slack/students', 'https://example.test/faq/#join-slack' ) ) );
$GLOBALS['start_url'] = '';
ck( 'Start here only while it is published', help_labels( as_student() ), array( 'Student guide', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ) );
$GLOBALS['start_url'] = 'https://example.test/start-here/';
$GLOBALS['updates_on'] = false;
ck( 'no Program updates while there is none', in_array( 'Program updates', labels( as_student() ), true ), false );
$GLOBALS['updates_on'] = true;
$GLOBALS['tutor_on']   = true;
ck( 'AI Mentor is listed while the card prints, after My mentor', labels( as_student() ), array( 'Overview', 'My programs', 'Report form', 'My mentor', 'AI Mentor', 'Events', 'Program updates', 'Tools and resources' ) );
ck( 'and its icon is the chat one', array_column( as_student()['groups'][0]['items'] ?? array(), 'icon', 'label' )['AI Mentor'] ?? null, 'chat' );
$GLOBALS['tutor_on']  = false;
$GLOBALS['events_on'] = false;
$GLOBALS['tools_on']  = false;
ck( 'Events only while it is on; Tools and resources whether the offers are on or not', labels( as_student() ), array( 'Overview', 'My programs', 'Report form', 'My mentor', 'Program updates', 'Tools and resources' ) );
$GLOBALS['events_on'] = true;
$GLOBALS['tools_on']  = true;
$guide = as_student( 'guide' );
ck( 'the guide\'s menu is the student guide\'s page, no view is current, the guide is', array( $guide['page'] ?? null, array_values( array_unique( col( items_of( $guide ), 'current' ) ) ), col( help_of( $guide ), 'current' ) ), array( 'student-guide', array( false ), array( true, false, false, false ) ) );
ck( 'and Tools and resources is the current one on its page', array_column( items_of( as_student( 'tools' ) ), 'current', 'label' )['Tools and resources'] ?? null, true );
$updates = as_student( 'updates' );
ck( 'the updates\' menu is the student updates page, with the updates item the current one', array( $updates['page'] ?? null, col( items_of( $updates ), 'current' ) ), array( 'student-updates', array( false, false, false, false, false, true, false ) ) );
$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_GET            = array( 'wpcpm_student_view' => '30' );
WPCPM_Students_Dashboard::forget();
$admin_args = answer( 'menu_args', 'overview', null );
$admin_items = items_of( $admin_args );
ck( 'an Administrator viewing a student: no Events, and every link keeps the student', array( col( $admin_items, 'label' ), col( $admin_items, 'url' ) ), array(
	array( 'Overview', 'My programs', 'Report form', 'My mentor', 'Program updates', 'Tools and resources' ),
	array(
		'https://example.test/student-dashboard/?wpcpm_student_view=30',
		'https://example.test/student-dashboard/?wpcpm_view=program&wpcpm_student_view=30',
		'https://example.test/student-dashboard/?wpcpm_view=report&wpcpm_student_view=30',
		'https://example.test/student-dashboard/?wpcpm_view=mentor&wpcpm_student_view=30',
		'https://example.test/updates/student-welcome/?wpcpm_student_view=30',
		'https://example.test/student-dashboard/?wpcpm_view=tools&wpcpm_student_view=30',
	),
) );
ck( 'and the guide too, while this site\'s own page is the guide', col( help_of( $admin_args ), 'url' ), array( 'https://example.test/student-guide/?wpcpm_student_view=30', 'https://example.test/start-here/', 'https://example.test/slack/students', 'https://example.test/faq/#join-slack' ) );
ck( 'nothing waits for an Administrator on a student\'s card, so no count', array_values( array_unique( col( $admin_items, 'badge' ) ) ), array( '' ) );
$_GET = array();

echo "\n=== The choice state ===\n";
$GLOBALS['open_items']  = 0;
$GLOBALS['report_done'] = true;
$GLOBALS['get_users_calls'] = 0;
$html                   = page( 1, true );
ck( 'the choice reads the list of students once in a request, though the choice, the student and the switcher each ask it', $GLOBALS['get_users_calls'], 1 );
ck( 'an Administrator with nobody chosen, and not a student, is asked to choose', array(
	has( $html, '<h2 class="wpcpm-head__title">Choose a student</h2>' ),
	has( $html, '<p class="wpcpm-head__lede">Pick the student whose page you want to see. Only Administrators see this.</p>' ),
	has( $html, '<div class="wpcpm-report-card__choice"><!-- switcher --></div>' ),
), array( true, true, true ) );
ck( 'the choice is the whole main area: no view, no module, no Overview group', array( has( $html, 'Waiting for you' ), module_ids( $html ), has( $html, 'Lu Example' ) ), array( false, array(), false ) );
ck( 'the switcher is the shared one: blank first, nothing chosen, the view kept', array( $GLOBALS['switcher']['current'] ?? null, $GLOBALS['switcher']['blank'] ?? null, $GLOBALS['switcher']['keep'] ?? null, $GLOBALS['switcher']['name'] ?? null ), array( '', 'Choose a student', array(), 'wpcpm_student_view' ) );
page( 1, true, array( 'wpcpm_view' => 'report' ) );
ck( 'asked on a view, the choice keeps it, so the student chosen opens on it', $GLOBALS['switcher']['keep'] ?? null, array( 'wpcpm_view' => 'report' ) );
ck( 'the choice is drawn with the compact control, as the Mentor Report Card\'s', $GLOBALS['switcher']['compact'] ?? null, true );
$choice_args = as_choice();
ck( 'the menu on the choice lists the Overview and the updates only, as the Mentor Report Card\'s, the Overview current, no count', array( labels( $choice_args ), array_values( array_unique( col( items_of( $choice_args ), 'badge' ) ) ), col( items_of( $choice_args ), 'current' ) ), array( array( 'Overview', 'Program updates' ), array( '' ), array( true, false ) ) );
$html = page( 1, true, array( 'wpcpm_student_view' => '31' ) );
ck( 'an Administrator whose address names a student is drawn that card', array( has( $html, 'Choose a student' ), has( $html, '<h2 class="wpcpm-head__title">Another Example</h2>' ) ), array( false, true ) );
$GLOBALS['umeta'][1] = array( 'wpcpm_student_record' => 'recADMIN' );
$html                = page( 1, true );
ck( 'an Administrator who is a student is drawn their own card', array( has( $html, 'Choose a student' ), has( $html, '<h2 class="wpcpm-head__title">Program Manager</h2>' ) ), array( false, true ) );
unset( $GLOBALS['umeta'][1] );
unset( $GLOBALS['users'][31] );
$html = page( 1, true );
ck( 'with one student to choose from, that one opens as before', array( has( $html, 'Choose a student' ), has( $html, '<h2 class="wpcpm-head__title">Lu Example</h2>' ) ), array( false, true ) );
$GLOBALS['users'][31] = new WP_User( 31, 'Another Example', array( 'wpcpm_student' ) );
$html                 = page( 40, false );
ck( 'somebody who is neither a student nor an Administrator is told there is nothing to show', has( $html, 'nothing' ), true );
require_once __DIR__ . '/stubs/frame-notice.php';
$GLOBALS['users'][40] = new WP_User( 40, 'No Card Example', array() );
ck( 'under the page\'s own top bar, with its name and Log out', wpcpm_test_frame_notice( function ( array $pages ) { return page( 40, false, array(), $pages ); }, 'student', 'Student Report Card', 'nothing', true ), array() );
ck( 'and a visitor is asked to log in under the same bar', wpcpm_test_frame_notice( function ( array $pages ) { return page( 0, false, array(), $pages ); }, 'student', 'Student Report Card', '>Log in</a>', false ), array() );
unset( $GLOBALS['users'][40] );

echo "\n=== An Administrator on a student's card ===\n";
$html = page( 1, true, array( 'wpcpm_student_view' => '30', 'wpcpm_view' => 'report' ) );
ck( 'on a student\'s card the switcher is the compact control too', $GLOBALS['switcher']['compact'] ?? null, true );
ck( 'the enrollment link and the switcher sit in the head\'s first row, and the switcher keeps the view', array(
	$GLOBALS['switcher']['current'] ?? null,
	$GLOBALS['switcher']['keep'] ?? null,
	strpos( $html, '<header class="wpcpm-head">' ) < strpos( $html, 'Open the enrollment card' ),
	strpos( $html, 'Open the enrollment card' ) < strpos( $html, '<!-- switcher -->' ),
	strpos( $html, '<h2 class="wpcpm-head__title">' ) < strpos( $html, 'Open the enrollment card' ),
), array( 30, array( 'wpcpm_view' => 'report' ), true, true, true ) );
ck( 'the report form is the one for the student, as today', has( $html, '<!-- report-form -->' ), true );
$html = page( 30, false );
ck( 'the student sees neither control', array( has( $html, '<!-- switcher -->' ), has( $html, 'Open the enrollment card' ) ), array( false, false ) );

echo "\n=== The frozen line on a view ===\n";
$GLOBALS['frozen'] = 'Saving waits until Monday. Everything can be read.';
$html              = page( 30, false, array( 'wpcpm_view' => 'report' ) );
ck( 'a view other than the Overview prints it once, as its own block, before the cards', array( substr_count( $html, 'Saving waits until Monday.' ), strpos( $html, 'wpcpm-student__section--frozen' ) < strpos( $html, '<!-- report-form -->' ) ), array( 1, true ) );
$GLOBALS['frozen'] = '';

echo "\n=== The language picker ===\n";
$counts = array(
	'owned'     => substr_count( page( 30, false, array(), array( 'student' ) ), '<details class="wpcpm-language' ),
	'not owned' => substr_count( page( 30, false, array(), array() ), '<details class="wpcpm-language' ),
	'admin'     => substr_count( page( 1, true, array( 'wpcpm_student_view' => '30' ), array( 'student' ) ), '<details class="wpcpm-language' ),
);
ck( 'once when the theme owns the page, once when it does not, never for an Administrator', array_values( $counts ), array( 1, 1, 0 ) );
$owned = page( 30, false, array(), array( 'student' ) );
ck( 'owned: it is in the top bar, between Homepage and the account, the account menu holds Log out alone, and it is not at the top of the page', array(
	1 === preg_match( '#class="wpcpm-frame__home"[^>]*>Homepage</a><details class="wpcpm-language wpcpm-language--menu">.*?</details><details class="wpcpm-frame__account">.*?<div class="wpcpm-frame__account-menu"><a href="[^"]*">Log out</a></div>#s', $owned ),
	has( $owned, '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--overview wpcpm-ui-on"><details' ),
), array( true, false ) );
$loose = page( 30, false, array(), array() );
ck( 'not owned: it is at the top of the page, as today, before the head', array(
	has( $loose, '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--overview wpcpm-ui-on"><details class="wpcpm-language">' ),
	has( $loose, 'wpcpm-frame__account-menu' ),
), array( true, false ) );
ck( 'owned, the page names itself with the one H1 of the head', array( substr_count( $owned, '<h1 class="wpcpm-head__eyebrow">Student Report Card</h1>' ), substr_count( $loose, '<h1' ) ), array( 1, 0 ) );

echo "\n=== The source ===\n";
$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php' );
$render = substr( $source, (int) strpos( $source, 'public static function render( $atts' ), 9000 );
ck( 'render() no longer enqueues the moving script or asks the arrows\' question', array( has( $render, 'SCRIPT_MODULES' ), has( $render, 'render_mover' ) ), array( false, false ) );
ck( 'the handler of the old form, the order and its keys are gone', array( is_callable( array( 'WPCPM_Students_Dashboard', 'handle_move' ) ), is_callable( array( 'WPCPM_Students_Dashboard', 'module_order' ) ), is_callable( array( 'WPCPM_Students_Dashboard', 'moved_among' ) ) ), array( false, false, false ) );

echo "\n=== The drawings, for the layout harness ===\n";
$GLOBALS['users'][40] = new WP_User( 40, 'Examplestudentwithaveryveryverylongnamex', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][40] = array( 'wpcpm_student_record' => 'recSTU40', 'wpcpm_student_updated' => time() - 60 );
$GLOBALS['open_items']  = 2;
$GLOBALS['report_done'] = false;
$GLOBALS['tutor_on']    = true;
$GLOBALS['frozen']      = 'Saving waits until Monday. Everything can be read.';
foreach ( $views as $view ) {
	// Every view, My program's profile block too, takes a name of one long word: it breaks rather than run past a phone.
	$GLOBALS['users'][40]->display_name = 'Examplestudentwithaveryveryverylongnamex';
	keep( 'Student Report Card, ' . $view . ' view, long name', page( 40, false, 'overview' === $view ? array() : array( 'wpcpm_view' => $view ), array( 'student' ) ) );
}
// The mentor's card on My mentor is built as the profile is: a long name, job line and place break too.
$GLOBALS['mentor'] = array( 'name' => 'Examplementorwithaveryveryverylongnamexyz', 'username' => 'examplementor', 'avatar' => 'https://example.test/avatar.png', 'jobline' => 'Examplejoblinewithaveryveryverylongwordxyz', 'location' => 'Exampleplacewithaveryveryveryverylongnamex' );
keep( 'Student Report Card, mentor view, a mentor with a long name', page( 40, false, array( 'wpcpm_view' => 'mentor' ), array( 'student' ) ) );
unset( $GLOBALS['mentor'] );
keep( 'Student Report Card, choice state', page( 1, true, array(), array( 'student' ) ) );
keep( 'Student Report Card, Administrator viewing a student, long name', page( 1, true, array( 'wpcpm_student_view' => '40' ), array( 'student' ) ) );
$GLOBALS['frozen'] = '';

echo "\n=== The report form's narrow form inside the frame ===\n";
// The body of the first block opened by $head, braces counted, comments dropped and white space folded.
function rf_block( $css, $head ) {
	$at = strpos( $css, $head );
	if ( false === $at ) {
		return null;
	}
	$i     = strpos( $css, '{', $at ) + 1;
	$depth = 1;
	for ( $j = $i; $j < strlen( $css ) && $depth > 0; $j++ ) {
		$depth += ( '{' === $css[ $j ] ) - ( '}' === $css[ $j ] );
	}
	$body = substr( $css, $i, $j - $i - 1 );
	return trim( preg_replace( '/\s+/', ' ', preg_replace( '#/\*.*?\*/#s', '', $body ) ) );
}
$rf_css    = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/student.css' );
$rf_window = rf_block( $rf_css, '@media ( max-width: 853.98px ) {' );
$rf_main   = rf_block( $rf_css, '@container wpcpm-main ( max-width: 879.98px ) {' );
ck( 'the form stacks its questions while the frame\'s main area is under 880px, whatever the window, as it does in a window of 853px or less', null !== $rf_main && '' !== $rf_window && $rf_main === $rf_window, true );
// Phones and looks, point 2: on a phone a scale is its five stars on a line and its two words on the line under them.
$rf_phone = (string) rf_block( $rf_css, '@media (max-width: 600px) {' );
ck( 'on a phone a scale draws five stars on one line, the word for one under the first and the word for five under the last',
	array(
		false !== strpos( $rf_phone, 'grid-template-columns: repeat( 5, minmax( 0, var( --wpcpm-scale-step, 3rem ) ) );' ),
		false !== strpos( $rf_phone, '.wpcpm-rating__end--low { grid-column: 1 / span 2; text-align: start; }' ),
		false !== strpos( $rf_phone, '.wpcpm-rating__end--high { grid-column: 3 / -1; text-align: end; }' ),
	),
	array( true, true, true ) );
ck( 'the words of a scale are not faded', false === strpos( (string) rf_block( $rf_css, '.wpcpm-rating__end {' ), 'opacity' ), true );
// Gate B, 18 Dec (fix round 3): the Report form's heading stands 8px over its body, as an in-card heading over its
// block (design 2.11): the calendar sheet's 0.75em above the body (11px, 14 at some widths) goes under that heading.
ck( 'under the Report form\'s heading its body keeps no margin of its own, so the heading stands 8px over it', rf_block( $rf_css, '.wpcpm-frame--student .wpcpm-ui-block > .wpcpm-ui-h + .wpcpm-report__body {' ), 'margin-top: 0;' );
// Gate B, 18 Dec (run 7): a save's outcome (Saved, or a refusal) is the body's first line; the browser's own 1em above a
// paragraph (14px) went under the heading too, so it takes none there and the heading stands 8px over it.
ck( 'under the Report form\'s heading a save\'s outcome, first in the body, keeps no margin above it, so the heading stands 8px over it', rf_block( $rf_css, '.wpcpm-frame--student .wpcpm-ui-block > .wpcpm-ui-h + .wpcpm-report__body > .wpcpm-calls__message:first-child {' ), 'margin-top: 0;' );
// The My mentor card is a grid with a 16px gap: its heading gives 8px of it back, so it stands 8px over the mentor.
ck( 'in the My mentor card the heading stands 8px over the mentor, the grid\'s 16px less 8', rf_block( $rf_css, '.wpcpm-frame--student .wpcpm-student-mentor > .wpcpm-ui-h {' ), 'margin-block-end: -8px;' );

// Use the shared renderer for the integration drawings, keeping this suite's recording stand-in above.
$shared = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php' );
eval( '?>' . str_replace( 'class WPCPM_Dashboards', 'class WPCPM_Test_Dashboards', $shared ) );
$GLOBALS['real_switcher'] = true;
$GLOBALS['shown'][40]     = 'enrEXAMPLE0000040';
$GLOBALS['tutor_on']      = false;
$GLOBALS['open_items']    = 0;
$GLOBALS['report_done']   = true;
$GLOBALS['frozen']        = '';
if ( ! function_exists( 'remove_accents' ) ) { function remove_accents( $s ) { return (string) $s; } }
require_once __DIR__ . '/stubs/report-card-viewing.php';
ck( 'the Viewing as student control asks the card\'s own parts predicate, program_parts(), and no second predicate is left', array( method_exists( 'WPCPM_Students_Dashboard', 'viewing_parts' ), method_exists( 'WPCPM_Students_Dashboard', 'program_parts' ) ), array( false, true ) );
wpcpm_check_report_card_viewing(
	array(
		'surface'           => 'student',
		'class'             => 'WPCPM_Students_Dashboard',
		'parts_method'      => 'program_parts',
		'prepare_method'    => 'prepare_viewing',
		'page_title'        => 'Student Report Card',
		'switcher_id'       => 'wpcpm-student-switcher',
		'arg'               => 'wpcpm_student_view',
		'chosen_id'         => '40',
		'chosen_name'       => 'Examplestudentwithaveryveryverylongnamex',
		'choice_title'      => 'Choose a student',
		'note_words'        => 'Only Administrators see this control. Choosing a student opens their page.',
		'sample_view'       => 'report',
		'views'             => array( 'overview', 'program', 'report', 'mentor' ),
		'pins'              => array(
			'overview' => '12f78bdea0e9c0451947aa4de164c4c5',
			'program'  => '603ee4380860800ee4ccdbabf0861c52',
			'report'   => 'a8752327b5485ea75aef2d5518b52186',
			'mentor'   => 'b179a65cfd1c15b3a569d0d155dedd5c',
			'bare'     => '39015156ad54ebceb9057325bb70d3ae',
			'choice'   => 'b042254642429a819093d2f2af698cba',
		),
		'draw_pins'         => static function (): array {
			return array(
				'overview' => md5( without_resources( without_join_slack( page( 1, true, array( 'wpcpm_student_view' => '40' ), array( 'student' ) ) ) ) ),
				'program'  => md5( without_resources( without_join_slack( page( 1, true, array( 'wpcpm_view' => 'program', 'wpcpm_student_view' => '40' ), array( 'student' ) ) ) ) ),
				'report'   => md5( without_resources( without_join_slack( page( 1, true, array( 'wpcpm_view' => 'report', 'wpcpm_student_view' => '40' ), array( 'student' ) ) ) ) ),
				'mentor'   => md5( without_resources( without_join_slack( page( 1, true, array( 'wpcpm_view' => 'mentor', 'wpcpm_student_view' => '40' ), array( 'student' ) ) ) ) ),
				'bare'     => md5( without_resources( without_join_slack( page( 1, true, array( 'wpcpm_view' => 'report', 'wpcpm_student_view' => '40' ), array() ) ) ) ),
				'choice'   => md5( without_resources( without_join_slack( page( 1, true, array( 'wpcpm_view' => 'report' ), array( 'student' ) ) ) ) ),
			);
		},
		'subject'           => static function () {
			return $GLOBALS['users'][40];
		},
		'draw'              => static function ( string $view, bool $choice = false, bool $own = false, bool $owned_by_theme = true ): string {
			$get = $choice
				? ( 'overview' === $view ? array() : array( 'wpcpm_view' => $view ) )
				: ( 'overview' === $view ? array( 'wpcpm_student_view' => '40' ) : array( 'wpcpm_view' => $view, 'wpcpm_student_view' => '40' ) );
			if ( $own ) {
				$get = 'overview' === $view ? array() : array( 'wpcpm_view' => $view );
			}
			return page( $own ? 40 : 1, ! $own, $get, $owned_by_theme ? array( 'student' ) : array() );
		},
		'draw_single'       => static function (): string {
			$kept_30 = $GLOBALS['users'][30];
			$kept_31 = $GLOBALS['users'][31];
			unset( $GLOBALS['users'][30], $GLOBALS['users'][31] );
			$html                  = page( 1, true, array(), array( 'student' ) );
			$GLOBALS['users'][30]  = $kept_30;
			$GLOBALS['users'][31]  = $kept_31;
			return $html;
		},
		'draw_empty_choice' => static function ( string $view ): string {
			return page( 1, true, array( 'wpcpm_student_view' => '', 'wpcpm_view' => $view ), array( 'student' ) );
		},
		'scripts_enqueued'  => static function (): array {
			return $GLOBALS['enqueued'];
		},
		'row_link'          => 'Open the enrollment card',
		'extra_parts_check' => static function (): array {
			// On Student Report Card, the link to the enrollment card and the switcher stand in wpcpm-ui-head-row, on every view.
			$GLOBALS['tutor_on'] = true;
			$overview_html       = page( 1, true, array( 'wpcpm_student_view' => '40' ), array( 'student' ) );
			$tutor_html          = page( 1, true, array( 'wpcpm_student_view' => '40', 'wpcpm_view' => 'ai-mentor' ), array( 'student' ) );
			$GLOBALS['tutor_on'] = false;
			$link_pos            = strpos( $overview_html, 'Open the enrollment card' );
			$head_pos            = strpos( $overview_html, '<header class="wpcpm-head' );
			$row_pos             = strpos( $overview_html, '<div class="wpcpm-ui-head-row">' );
			return array(
				array(
					false !== $link_pos && false !== $head_pos && false !== $row_pos && $head_pos < $row_pos && $row_pos < $link_pos,
					1 === preg_match( '#<h1 class="wpcpm-head__eyebrow">[^<]*</h1><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">(?:(?!</h2>).)*</h2><div class="wpcpm-ui-head-row__tools"><a class="wpcpm-ui-head-row__link" href="[^"]*">Open the enrollment card</a><form class="wpcpm-ui-viewing"#', $overview_html ),
					1 === preg_match( '#<div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Student Report Card</h1><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">[^<]+</h2><div class="wpcpm-ui-head-row__tools"><a class="wpcpm-ui-head-row__link" href="[^"]+">Open the enrollment card</a><form class="wpcpm-ui-viewing"#', $tutor_html ),
				),
				array( true, true, true ),
			);
		},
		'pick_forms'        => static function (): array {
			$kept_30               = $GLOBALS['users'][30];
			$kept_31               = $GLOBALS['users'][31];
			unset( $GLOBALS['users'][30], $GLOBALS['users'][31] );
			$GLOBALS['users'][41]  = new WP_User( 41, 'Examplestudentwithaveryveryverylongnamex Second', array( 'wpcpm_student' ) );
			$GLOBALS['umeta'][41]  = array( 'wpcpm_student_record' => 'recSTU41' );
			$marked_html           = page( 1, true, array( 'wpcpm_student_view' => '40', 'wpcpm_view' => 'report' ), array( 'student' ) );
			$choice_html           = page( 1, true, array( 'wpcpm_view' => 'report' ), array( 'student' ) );
			ob_start();
			WPCPM_Test_Dashboards::render_switcher(
				array(
					'id'      => 'wpcpm-student-switcher',
					'name'    => 'wpcpm_student_view',
					'options' => array(
						40 => 'Examplestudentwithaveryveryverylongnamex',
						41 => 'Examplestudentwithaveryveryverylongnamex Second',
					),
					'current' => 40,
					'label'   => 'Viewing as student',
					'find'    => 'Find a student',
					'none'    => 'No students match that search.',
				)
			);
			$unmarked              = (string) ob_get_clean();
			unset( $GLOBALS['users'][41], $GLOBALS['umeta'][41] );
			$GLOBALS['users'][30]  = $kept_30;
			$GLOBALS['users'][31]  = $kept_31;
			$cut_form              = static function ( string $html ): string {
				$a = strpos( $html, '<form class="wpcpm-ui-viewing"' );
				$b = false === $a ? false : strpos( $html, '</form>', $a );
				return false === $a || false === $b ? '' : substr( $html, $a, $b + 7 - $a );
			};
			return array(
				'marked'   => $cut_form( $marked_html ),
				'choice'   => $cut_form( $choice_html ),
				'unmarked' => $unmarked,
			);
		},
	)
);

echo $fail ? "\n$fail of $n checks failed\n" : "\nall passed ($n checks)\n";
exit( $fail ? 1 : 0 );
