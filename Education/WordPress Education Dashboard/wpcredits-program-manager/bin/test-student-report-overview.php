<?php
/**
 * The Student Report Card's Overview: the photo head, recorded figures, what waits and the first weeks.
 *
 * - "Open your course" is the head's one primary action, opening the course in a new tab, only while a course is set.
 * - "See the list" points at the checklist, and the checklist is on the same page, after Waiting for you.
 * - The quiet notice prints once: right after "We've already talked" as the confirmation leading Waiting for you; while
 *   the notice waits for the reader, leading Waiting for you; for a reader who may not say it, leading Good to know.
 * - An Administrator's head uses third person and Open the course, with the switcher and the link to the enrollment card above it.
 * - The drawings go to the layout harness on the surface `student`.
 *
 * Run: php bin/test-student-report-overview.php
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
$GLOBALS['tutor_on']    = false;
$GLOBALS['updates_on']  = true;
$GLOBALS['start_url']   = 'https://example.test/start-here/';
$GLOBALS['frozen']      = '';
$GLOBALS['open_items']  = 0;
$GLOBALS['report_done'] = true;
$GLOBALS['notice']      = '';
$GLOBALS['said']        = false;
$GLOBALS['may_say']     = false;
$GLOBALS['calendar']    = array();
$GLOBALS['switcher']    = array();
$GLOBALS['site']        = true;
$GLOBALS['shown']       = array( 30 => 'enrEXAMPLE0000030' );
$GLOBALS['guide_page']  = true;
$GLOBALS['today']       = '2026-12-13 23:30:00';
$GLOBALS['zone']        = 'America/New_York';
$GLOBALS['fields']      = array();
$GLOBALS['answers']     = array();
$GLOBALS['report_status'] = '';
$GLOBALS['hours_box']   = false;
$GLOBALS['call_facts']  = array();
$GLOBALS['call_reads']  = array();
$GLOBALS['opts']['date_format'] = 'F j, Y';

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = 'Example-student', $roles = array();
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID, $post_status = 'publish';
	public function __construct( $id = 0 ) { $this->ID = $id; }
}

class WP_Error {}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['zone'] ); }
function current_datetime() { return new DateTimeImmutable( $GLOBALS['today'], wp_timezone() ); }
function wp_date( $format, $time = null, $zone = null ) { return ( new DateTimeImmutable( '@' . ( $time ?? current_datetime()->getTimestamp() ) ) )->setTimezone( $zone ?? wp_timezone() )->format( $format ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^a-zA-Z0-9_-]/', '', $s ); }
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
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function wp_register_script_module( $id, $src = '', $deps = array(), $ver = false ) { $GLOBALS['registered_modules'][ $id ] = $src; }
function wp_enqueue_script_module( $id ) { $GLOBALS['modules'][] = $id; }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ( 'first_name' === $k ? 'Example' : '' ); }
function get_users( $args = array() ) { return array_values( array_filter( $GLOBALS['users'], function ( $u ) { return in_array( 'wpcpm_student', $u->roles, true ); } ) ); }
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
	public static function get_mentor( $id ) { return $GLOBALS['mentor'] ?? array(); }
}
class WPCPM_Dashboards {
	public static function nothing_to_show( $a, $m ) { return 'nothing'; }
	public static function render_switcher( array $args ) { $GLOBALS['switcher'] = $args; echo '<!-- switcher -->'; }
}
class WPCPM_Two_Factor { public static function prompt( $u ) {} }
// The picker prints nothing for an Administrator, as the real one does.
class WPCPM_Language {
	public static function picker( $user ) {
		if ( $user instanceof WP_User && ! in_array( 'administrator', $user->roles, true ) ) {
			echo '<details class="wpcpm-language"><summary class="wpcpm-language__current"><span class="wpcpm-language__name">English</span></summary></details>';
		}
	}
}
class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';
	public static function is_track( $status ) { return '' !== self::track( $status ); }
	public static function course_url( $s ) { return in_array( $s, array( '', 'Marketing Track', 'Paused', 'Pending graduation', 'Graduate' ), true ) ? '' : 'https://learn.example/course'; }
	public static function label( $s ) { return (string) $s; }
	public static function track( $s ) { return array( 'WordPress Credits Program 150h' => '150h', 'Developer Track' => 'dev', 'Marketing Track' => 'marketing' )[ $s ] ?? ''; }
	public static function hours_target( $s ) { return 'WordPress Credits Program 150h' === $s ? 150 : 0; }
	public static function program_field( $s, $u = 0 ) { return array( 'label' => 'Program', 'value' => 'Program row' ); }
	// As the real one: a track is its own course; a student waiting to graduate keeps the course of the track they
	// took (user meta, here $GLOBALS['kept_course']); anything else has none.
	public static function course_status( $s, $u = 0 ) {
		if ( self::is_track( $s ) ) {
			return (string) $s;
		}
		return 'Pending graduation' === (string) $s && (int) $u > 0 ? (string) ( $GLOBALS['kept_course'] ?? '' ) : '';
	}
}
class WPCPM_Track_Partners { public static function render_line( $key, $today = '', $keys = null ) { return ''; } }
class WPCPM_Mentors_Dashboard {
	const STYLE = 'wpcpm-dashboard';
	// A one-pixel picture, so the drawing the layout harness reads has an image that loads.
	public static function logged_count( $program, $student = false ) { $GLOBALS['hours_reader'] = $student->ID; return $GLOBALS['umeta'][ $student->ID ]['hours'] ?? ( $program['hours'] ?? '' ); }
	public static function avatar_url( $username, $email, $size = 64 ) { $GLOBALS['photo_args'] = array( $username, $email, $size ); return 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'; }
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
	public static function render( $s, $p ) { echo '<!-- report-form -->'; }
	public static function render_hours( $s, $p ) { $GLOBALS['hours_renders'] = ( $GLOBALS['hours_renders'] ?? 0 ) + 1; if ( $GLOBALS['hours_box'] ) { echo '<!-- hours -->'; } }
	// Every question of a track stands in a group, or the form does not draw it; one named here without a group is Project's.
	public static function fields( $track ) {
		$GLOBALS['fields_track'] = $track;
		$fields                  = $GLOBALS['fields'];
		foreach ( $fields as $name => $spec ) { $fields[ $name ] = $spec + array( 'group' => 'Hours' === $name ? 'hours' : 'project' ); }
		return $fields;
	}
	public static function groups() { return array( 'hours' => 'Total hours', 'onboarding' => 'Onboarding', 'project' => 'Project', 'wrapup' => 'Wrap-up' ); }
	public static function values( $record ) { $GLOBALS['values_record'] = $record; $GLOBALS['value_reads'][] = $record; return $GLOBALS['answers_by_record'][ $record ] ?? $GLOBALS['answers']; }
	public static function status() { return $GLOBALS['report_status']; }
	public static function message( $status ) { return 'report-no-record' === $status ? array( 'error', 'Your record could not be found in the program data, so there is nothing to save to.' ) : array(); }
	public static function enrollment_key( $id ) { return $GLOBALS['drawn'][ (int) $id ] ?? ( $GLOBALS['shown'][ (int) $id ] ?? '' ); }
	public static function shown_key( $id ) { return $GLOBALS['shown'][ (int) $id ] ?? ''; }
	public static function tracks_of( $id ) { return array(); }
	public static function hours_unlogged( $s, $p ) { return false; }
	public static function code_row( $id ) { return null; }
	// The rows are the real form's own reading of them, so what the Overview counts here is what the form draws.
	public static function rows( ...$read ): array { return WPCPM_Real_Report_Form::rows( ...$read ); }
	public static function next_row( array $rows ): ?array { return WPCPM_Real_Report_Form::next_row( $rows ); }
	public static function images( $id, $key = '' ) { return $GLOBALS['site'] ? array() : ( $GLOBALS['images'] ?? array() ); }
	public static function file_counts( $id, $key ) { $GLOBALS['counted_files_of'] = $key; return $GLOBALS['earlier_files'] ?? array(); }
}
eval( '?>' . str_replace( 'class WPCPM_Student_Report_Form', 'class WPCPM_Real_Report_Form', (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' ) ) );
class WPCPM_Student_Feedback {
	public static function forms() { return array( 'f1' => array(), 'f2' => array(), 'f3' => array(), 'f4' => array() ); }
	public static function render( $s, $p ) { echo '<!-- feedback -->'; }
	public static function waiting_forms( $s, $p ) { return $GLOBALS['feedback_forms'] ?? array(); }
}
class WPCPM_Student_Checklist {
	public static function applies( $s ) { return $GLOBALS['open_items'] > 0; }
	public static function open_count( $s ) { return $GLOBALS['open_items']; }
	public static function summary( $s ) { return 'Example summary.'; }
	public static function report_started( $id ) { return $GLOBALS['report_done']; }
	public static function render( $s, $v ) { return $GLOBALS['open_items'] > 0 ? '<section id="wpcpm-checklist"><!-- checklist --></section>' : ''; }
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return $GLOBALS['form_record'] ?? ( $GLOBALS['program']['record_id'] ?? '' ); }
	public static function mentor_for_student( $id ) { return $GLOBALS['assigned_mentor'] ?? null; }
	public static function for_student( $id, $upcoming = true ) {
		$GLOBALS['call_reads'][] = array( $id, $upcoming );
		return $upcoming ? ( $GLOBALS['next_calls'] ?? array() ) : array_values( array_filter( $GLOBALS['call_facts'], function ( $call ) { return 'private' === $call->post_status; } ) );
	}
	public static function details( $call ) { return array( 'start' => $call->start, 'end' => $call->start + 1800, 'is_group' => false ); }
	public static function format_range( $start, $end, $zone ) { return wp_date( 'F j, Y H:i', $start, $zone ); }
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
	public static function said_line( bool $own = false ): string {
		return '<div class="wpcpm-quiet__notice"><p>' . ( $own ? 'Noted, thank you for letting us know.' : 'Noted. Example Student is off the list until they go quiet again.' ) . '</p></div>';
	}
	public static function student_notice( $student, $viewer, $now = 0 ) { return $GLOBALS['said'] ? self::said_line( (int) $viewer === (int) $student->ID ) : $GLOBALS['notice']; }
	public static function may_say_talked( $id ) { return $GLOBALS['may_say']; }
	public static function said_for( $id ) { return $GLOBALS['said']; }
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
	public static function render( $a, $u ) { echo '<section class="wpcpm-student__section wpcpm-tools" id="wpcpm-tools"><!-- tools --></section>'; }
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
class WPCPM_Start_Pages { public static function start_url() { return $GLOBALS['start_url']; } }
class WPCPM_People_Freeze { public static function card_line( $user = null ): string { return $GLOBALS['frozen']; } }
class WPCPM_People {
	const SOURCE_RECORD = 'record';
	public static function on_site() { return $GLOBALS['site']; }
	public static function enrollment( $key, $source = '' ) { return $GLOBALS['enrollment'] ?? null; }
}
class WPCPM_Administrators_Dashboard {
	const VIEW_STUDENTS = 'students';
	public static function page_url() { return 'https://example.test/administrators/'; }
	public static function view_url( $view ) { return 'https://example.test/administrators/?wpcpm_view=' . $view; }
}

/** The mentor application form, as far as a graduate's own page asks: bin/test-graduate-to-mentor.php has the card. */
class WPCPM_Mentor_Application_Form {
	public static function graduate_card( WP_User $student, WP_User $viewer ): string {
		$GLOBALS['mentor_card_for'] = array( $student->ID, $viewer->ID );
		return $GLOBALS['mentor_card'] ?? '';
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';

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
/** The markup of one group of the Overview: from its opening tag to the next group, the checklist or the end. */
function group_of( $html, $key ) {
	$from = strpos( $html, '<section class="wpcpm-report-card__' . $key . '"' );
	if ( false === $from ) {
		return '';
	}
	$rest = substr( $html, $from + 10 );
	$end  = strlen( $rest );
	foreach ( array( '<section class="wpcpm-report-card__', '<div class="wpcpm-module ' ) as $next ) {
		$at = strpos( $rest, $next );
		if ( false !== $at && $at < $end ) {
			$end = $at;
		}
	}
	return substr( $rest, 0, $end );
}

$course   = '<a class="wpcpm-btn" href="https://learn.example/course" rel="noopener noreferrer" target="_blank">Open your course</a>';
$noted    = 'Noted, thank you for letting us know.';
$quiet    = 'It has been 40 days since we last saw you here.';
$quiet_md = '<div class="wpcpm-quiet__notice"><p>' . $quiet . '</p></div>';

echo "=== Open your course ===\n";
$html = page( 30, false );
ck( 'the head holds the one primary action, a link to the course in a new tab', has( $html, '<div class="wpcpm-head__actions">' . $course . '</div>' ), true );
ck( 'and it is the only one on the Overview', substr_count( $html, 'Open your course' ), 1 );
ck( 'it sits in the head, under the name', array( strpos( $html, 'wpcpm-head__title' ) < strpos( $html, 'Open your course' ), strpos( $html, 'Open your course' ) < strpos( $html, 'wpcpm-report-card__waiting' ) ), array( true, true ) );
$GLOBALS['program'] = array( 'status' => 'Marketing Track', 'link' => 'https://airtable.example/form' );
$html               = page( 30, false );
ck( 'no course for the student, no button and no actions block', array( has( $html, 'Open your course' ), has( $html, 'wpcpm-head__actions' ), has( $html, '_blank' ) ), array( false, false, false ) );
$GLOBALS['program'] = array();
$html               = page( 30, false );
ck( 'no program row yet, no button', has( $html, 'Open your course' ), false );
$GLOBALS['program']     = array( 'status' => 'Pending graduation', 'program' => 'WordPress Credits Program 150h' );
$GLOBALS['kept_course'] = 'WordPress Credits Program 150h';
$html                   = page( 30, false );
ck( 'a student waiting to graduate is asked by the course they took, as My course asks', array( has( $html, 'Open your course' ), has( $html, 'https://learn.example/course' ) ), array( true, true ) );
$GLOBALS['kept_course'] = '';
ck( 'and with no course kept from their track, no button', has( page( 30, false ), 'Open your course' ), false );
unset( $GLOBALS['kept_course'] );
$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example/form' );
$html               = page( 30, false, array( 'wpcpm_view' => 'program' ) );
ck( 'another view has the head of its own: the course button is My course\'s, once, and not in a head', array( substr_count( $html, 'Open your course' ), has( $html, 'wpcpm-head__actions' ) ), array( 1, false ) );

echo "\n=== The first weeks ===\n";
$GLOBALS['open_items']  = 2;
$GLOBALS['report_done'] = true;
$html                   = page( 30, false );
ck( 'the row\'s "See the list" goes to the checklist', 1 === preg_match( '#<a class="wpcpm-btn wpcpm-btn--secondary" href="https://example.test/student-dashboard/\#wpcpm-checklist">See the list</a>#', $html ), true );
ck( 'and the checklist is on the same page, in its own module wrapper', array( substr_count( $html, 'id="wpcpm-checklist"' ), substr_count( $html, 'id="wpcpm-module-start"' ) ), array( 1, 1 ) );
ck( 'after the Waiting section, with no mover and no arrows', array(
	strpos( $html, 'wpcpm-report-card__waiting' ) < strpos( $html, 'id="wpcpm-module-start"' ),
	strpos( $html, 'wpcpm-report-card__known' ) < strpos( $html, 'id="wpcpm-module-start"' ),
	has( $html, 'wpcpm-module__mover' ),
), array( true, true, false ) );
$GLOBALS['open_items'] = 0;
$html                  = page( 30, false );
ck( 'with no checklist for the student, there is no row, no card and no wrapper', array( has( $html, 'id="wpcpm-checklist"' ), has( $html, 'wpcpm-module-start' ), has( $html, 'See the list' ) ), array( false, false, false ) );
$GLOBALS['open_items'] = 2;
$html                  = page( 30, false, array( 'wpcpm_view' => 'report' ) );
ck( 'another view does not draw the checklist', has( $html, 'wpcpm-checklist' ), false );
$html = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'an Administrator reading the card sees the checklist as a neutral row, and the card', array( has( $html, 'With the student' ), has( $html, 'id="wpcpm-checklist"' ), has( $html, 'href="https://example.test/student-dashboard/?wpcpm_student_view=30#wpcpm-checklist"' ) ), array( true, true, true ) );
$GLOBALS['open_items'] = 0;

echo "\n=== The quiet notice prints once ===\n";
$GLOBALS['notice'] = $quiet_md;
$GLOBALS['may_say'] = false;
$html              = page( 30, false );
ck( 'for the student it waits: once, leading Waiting for you', array( substr_count( $html, $quiet ), has( group_of( $html, 'waiting' ), $quiet ), has( group_of( $html, 'known' ), $quiet ) ), array( 1, true, false ) );
ck( 'under the heading, before any row', 1 === preg_match( '#id="wpcpm-student-overview-waiting">Waiting for you</h2><div class="wpcpm-quiet__notice">#', $html ), true );
$html = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'for a reader who may not say they talked it is Good to know, once, and the group opens for it', array( substr_count( $html, $quiet ), has( group_of( $html, 'waiting' ), $quiet ), has( group_of( $html, 'known' ), $quiet ), has( $html, 'id="wpcpm-student-overview-known">Good to know</h2><div class="wpcpm-quiet__notice">' ) ), array( 1, false, true, true ) );
$GLOBALS['may_say'] = true;
$html               = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'for a reader who may, it is Waiting for you', array( substr_count( $html, $quiet ), has( group_of( $html, 'waiting' ), $quiet ), has( group_of( $html, 'known' ), $quiet ) ), array( 1, true, false ) );
$GLOBALS['may_say'] = false;
$GLOBALS['notice']  = '';
$html               = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'with no notice neither group has one', array( has( group_of( $html, 'waiting' ), 'wpcpm-quiet__notice' ), has( group_of( $html, 'known' ), 'wpcpm-quiet__notice' ) ), array( false, false ) );

echo "\n=== Right after we have already talked ===\n";
$GLOBALS['said'] = true;
$html            = page( 30, false );
ck( 'the student reads the confirmation once, leading Waiting for you', array( substr_count( $html, $noted ), has( group_of( $html, 'waiting' ), $noted ), has( group_of( $html, 'known' ), $noted ), has( group_of( $html, 'known' ), 'wpcpm-quiet__notice' ) ), array( 1, true, false, false ) );
$GLOBALS['may_say'] = true;
$html               = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'an Administrator reads, once, that the student is off the list, in Waiting for you and not in Good to know', array( substr_count( $html, 'is off the list until they go quiet again.' ), has( group_of( $html, 'waiting' ), 'is off the list' ), has( group_of( $html, 'known' ), 'is off the list' ) ), array( 1, true, false ) );
$GLOBALS['may_say'] = false;
$html               = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'even for a reader who may not say it, once', array( substr_count( $html, 'is off the list until they go quiet again.' ), has( group_of( $html, 'known' ), 'is off the list' ) ), array( 1, false ) );
$GLOBALS['said'] = false;

echo "\n=== An Administrator's head ===\n";
$GLOBALS['open_items'] = 0;
$html                  = page( 1, true, array( 'wpcpm_student_view' => '30' ), array( 'student' ) );
$head                  = (int) strpos( $html, '<header class="wpcpm-head wpcpm-head--photo">' );
ck( 'the link to the enrollment card and the switcher sit in the head\'s first row, after the title', array(
	$head < strpos( $html, 'Open the enrollment card' ),
	strpos( $html, 'Open the enrollment card' ) < strpos( $html, '<!-- switcher -->' ),
	strpos( $html, '<h2 class="wpcpm-head__title">' ) < strpos( $html, 'Open the enrollment card' ),
), array( true, true, true ) );
ck( 'the head holds the student\'s name, the course button, and the switcher was given the student', array(
	has( substr( $html, $head ), '<h2 class="wpcpm-head__title">Lu Example</h2>' ),
	has( substr( $html, $head ), str_replace( 'Open your course', 'Open the course', $course ) ),
	$GLOBALS['switcher']['current'] ?? null,
), array( true, true, 30 ) );
ck( 'and the Overview says nothing waits', has( $html, 'Nothing waits for you.' ), true );

echo "\n=== The photo head and the recorded figures ===\n";
function head_of( $html ) { preg_match( '#<header class="wpcpm-head.*?</header>#s', $html, $match ); return $match[0] ?? ''; }
function figures_of( $html ) { preg_match( '#<section class="wpcpm-figures.*?</section>#s', $html, $match ); return $match[0] ?? ''; }
function plain( $html ) { return str_replace( "\u{00a0}", ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES ) ); }
$full_program = array(
	'record_id' => 'recExample0000030', 'status' => 'WordPress Credits Program 150h', 'program' => 'WordPress Credits Program 150h',
	'hours' => '96', 'start' => '2026-09-01', 'end' => '2026-12-15',
	'username' => 'example-student', 'email' => 'averyveryveryverylongmailboxname1234@example.org',
);
$GLOBALS['program'] = $full_program;
$GLOBALS['site'] = false;
$GLOBALS['hours_box'] = true;
$GLOBALS['fields'] = array(
	'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ),
	'Example grade' => array( 'type' => 'number', 'label' => 'Example grade' ),
	'Example project' => array( 'type' => 'url', 'label' => 'Example project' ),
	'Example certificate' => array( 'type' => 'text', 'label' => 'Example certificate', 'read_only' => true ),
);
$GLOBALS['answers'] = array( 'Hours' => 96, 'Example grade' => '0', 'Example certificate' => 'Example code' );
$GLOBALS['assigned_mentor'] = new WP_User( 50, 'Example Mentor' );
foreach ( array( 901 => '2026-10-28', 902 => '2026-10-20', 903 => '2030-01-01', 904 => '2026-10-27' ) as $id => $date ) {
	$call = new WP_Post( $id ); $call->post_status = 904 === $id ? 'trash' : 'private';
	$call->start = ( new DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp();
	$GLOBALS['call_facts'][ $id ] = $call;
}
$html = page( 30, false, array(), array( 'student' ) );
$head = head_of( $html ); $figures = figures_of( $html );
ck( 'the student has the shared photo head and a 96px face', array( has( $head, 'wpcpm-head--photo' ), has( $head, 'wpcpm-face--96' ), $GLOBALS['photo_args'] ), array( true, true, array( 'example-student', $full_program['email'], 96 ) ) );
ck( 'the large name stays an H2 and the card name stays its own H1', array( has( $head, '<h2 class="wpcpm-head__title">Lu Example</h2>' ), has( $head, '<h1' ) ), array( true, true ) );
ck( 'the complete own lede uses the track, hours and whole site days', has( plain( $head ), 'You are on the WordPress Credits Program 150h: 96 of 150 hours, and 2 days before your internship ends on December 15, 2026.' ), true );
ck( 'the date stays whole in the lede', has( $head, "December\u{00a0}15,\u{00a0}2026" ), true );
ck( 'the old updated fact goes', has( $head, 'Last updated' ), false );
ck( 'the course is primary and Log hours is secondary on My program at its anchor', array( has( $head, $course ), has( $head, '<a class="wpcpm-btn wpcpm-btn--secondary" href="https://example.test/student-dashboard/?wpcpm_view=program#wpcpm-module-course">Log hours</a>' ) ), array( true, true ) );
ck( 'four recorded figures sit between the head and Waiting for you', array( substr_count( $figures, 'class="wpcpm-figure"' ), strpos( $html, '</header>' ) < strpos( $html, 'wpcpm-figures' ), strpos( $html, 'wpcpm-figures' ) < strpos( $html, 'wpcpm-report-card__waiting' ) ), array( 4, true, true ) );
ck( 'hours have their target, bar and remaining count, read with the student account', array( has( $figures, '96<small> / 150</small>' ), has( $figures, 'width: 64%' ), has( $figures, '54 to go on this 150-hour track' ), $GLOBALS['hours_reader'] ), array( true, true, true, 30 ) );
ck( 'days have both whole dates from the record', array( has( plain( $figures ), 'September 1, 2026 to December 15, 2026' ), has( $figures, "September\u{00a0}1,\u{00a0}2026" ) ), array( true, true ) );
ck( 'the rows of the report form count a saved zero, and leave out the one the program fills in and the hours (their own figure); the next one is named', array( has( $figures, '1<small> / 2</small>' ), has( $figures, 'wpcpm-figure__label">row done in the report form</p>' ), has( plain( $figures ), 'Next: Example project' ), $GLOBALS['values_record'], $GLOBALS['fields_track'] ), array( true, true, true, 'recExample0000030', '150h' ) );
$row_link = static function ( $name, $args = '' ) { return 'https://example.test/student-dashboard/?wpcpm_view=report' . $args . '#wpcpm-report-row-' . WPCPM_Real_Report_Form::key( $name ); };
ck( 'and the next row leads to that row of the form, in the figure and beside the head; an Administrator keeps the student',
	array( has( $figures, '<p class="wpcpm-figure__base"><a href="' . $row_link( 'Example project' ) . '">Next: Example project</a></p>' ), has( $head, '<span class="wpcpm-climb__line"><a href="' . $row_link( 'Example project' ) . '">Next: Example project</a></span>' ), has( figures_of( page( 1, true, array( 'wpcpm_student_view' => '30' ) ) ), '<a href="' . $row_link( 'Example project', '&wpcpm_student_view=30' ) . '">Next: Example project</a>' ) ),
	array( true, true, true ) );
ck( 'calls count only past live bookings and give the latest date', array( has( plain( $figures ), '2calls with the mentorthe last on October 28, 2026' ), in_array( array( 30, false ), $GLOBALS['call_reads'], true ) ), array( true, true ) );
ck( 'the source gives the site date below the band', has( plain( $figures ), 'As of December 13, 2026.' ), true );
$GLOBALS['program']['hours'] = '1';
$GLOBALS['program']['end']   = '2026-12-14';
$kept_calls                  = $GLOBALS['call_facts'];
$GLOBALS['call_facts']       = array( 902 => $kept_calls[902] );
$html                        = page( 30, false, array(), array( 'student' ) );
ck( 'one hour, one day and one call read in the singular', array( has( plain( head_of( $html ) ), '1 day before your internship ends' ), has( figures_of( $html ), 'wpcpm-figure__label">hour contributed' ), has( figures_of( $html ), 'wpcpm-figure__label">day left on the internship' ), has( figures_of( $html ), 'wpcpm-figure__label">call with the mentor' ) ), array( true, true, true, true ) );
$GLOBALS['call_facts'] = $kept_calls;
$GLOBALS['program']    = $full_program;
keep( 'Student Report Card, Overview with four recorded figures', $html );
$html = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
$head = head_of( $html );
ck( 'an Administrator reads the first name and third person throughout the head', array( has( plain( $head ), 'Example is on the WordPress Credits Program 150h: 96 of 150 hours, and 2 days before the internship ends on December 15, 2026.' ), preg_match( '/\b(you|your)\b/i', plain( $head ) ), has( $head, '>Open the course</a>' ), has( $head, 'wpcpm_student_view=30#wpcpm-module-course">Log hours' ) ), array( true, 0, true, true ) );
$GLOBALS['umeta'][30]['first_name'] = '';
ck( 'the third person falls back to the display name', has( plain( head_of( page( 1, true, array( 'wpcpm_student_view' => '30' ) ) ) ), 'Lu Example is on the' ), true );
$GLOBALS['users'][30]->display_name = '';
ck( 'an empty display name uses the login as the large name', has( head_of( page( 30, false ) ), '>Example-student</h2>' ), true );
$GLOBALS['users'][30]->display_name = 'Lu Example';
unset( $GLOBALS['umeta'][30]['first_name'] );
$GLOBALS['program']['status'] = 'Developer Track';
$html = page( 30, false );
ck( 'a track without a target has contributed hours and no denominator or hours bar', array( has( plain( head_of( $html ) ), '96 hours contributed' ), has( figures_of( $html ), 'no hours target on this track' ), has( figures_of( $html ), '96<small>' ) ), array( true, true, false ) );
$GLOBALS['program'] = $full_program;
$GLOBALS['program']['hours'] = '0';
ck( 'a saved zero is recorded hours, with the full target left', array( has( figures_of( page( 30, false ) ), '>0<small> / 150</small>' ), has( figures_of( page( 30, false ) ), '150 to go on this 150-hour track' ) ), array( true, true ) );
$GLOBALS['program']['hours'] = '200';
ck( 'hours above the target show their total and zero left', array( has( figures_of( page( 30, false ) ), '>200<small> / 150</small>' ), has( figures_of( page( 30, false ) ), '0 to go on this 150-hour track' ) ), array( true, true ) );
$GLOBALS['program'] = $full_program;
unset( $GLOBALS['program']['hours'] );
$html = page( 30, false );
ck( 'missing hours remove their figure and clause', array( has( head_of( $html ), 'of 150 hours' ), has( figures_of( $html ), 'hours contributed' ), substr_count( figures_of( $html ), 'class="wpcpm-figure"' ) ), array( false, false, 3 ) );
$GLOBALS['program'] = $full_program;
unset( $GLOBALS['program']['start'] );
ck( 'an absent start leaves the range line out', has( figures_of( page( 30, false ) ), ' to December' ), false );
$GLOBALS['program']['end'] = '2026-12-12';
$html = page( 30, false );
ck( 'past the end, there is no days clause and the days figure is zero', array( has( head_of( $html ), 'days before' ), has( figures_of( $html ), '>0</p><p class="wpcpm-figure__label">days left on the internship' ) ), array( false, true ) );
$GLOBALS['program']['end'] = '2026-12-13';
ck( 'the end today has zero days in the lede', has( head_of( page( 30, false ) ), '0 days before' ), true );
unset( $GLOBALS['program']['end'] );
$html = page( 30, false );
ck( 'an absent end removes both the days figure and clause', array( has( head_of( $html ), 'days before' ), has( figures_of( $html ), 'days left on the internship' ) ), array( false, false ) );
// A program that is over before its end date has no days left to count, for its student or for an Administrator.
$GLOBALS['program'] = array_merge( $full_program, array( 'end' => '2026-12-30', 'status' => 'Graduate' ) );
$html = page( 30, false );
ck( 'a graduate whose end date is ahead reads no days left, in the sentence or in the figures', array( has( head_of( $html ), 'before your internship ends' ), has( figures_of( $html ), 'left on the internship' ) ), array( false, false ) );
$GLOBALS['program'] = $full_program;
$GLOBALS['program']['end'] = 'not-a-date';
ck( 'an unreadable end is not a recorded day count', has( figures_of( page( 30, false ) ), 'days left on the internship' ), false );
$GLOBALS['program'] = $full_program;
$GLOBALS['today'] = '2026-03-07 23:30:00';
$GLOBALS['program']['end'] = '2026-03-09';
ck( 'whole days cross the site daylight saving change without losing a day', has( head_of( page( 30, false ) ), '2 days before' ), true );
$GLOBALS['today'] = '2026-12-13 23:30:00';
$GLOBALS['program'] = $full_program;
$GLOBALS['fields'] = array();
ck( 'a form with no questions has no figure of its rows', has( figures_of( page( 30, false ) ), 'in the report form' ), false );
$GLOBALS['assigned_mentor'] = null;
ck( 'no assigned mentor leaves the calls figure out', has( figures_of( page( 30, false ) ), 'calls with the mentor' ), false );
$GLOBALS['assigned_mentor'] = new WP_User( 50, 'Example Mentor' );
$GLOBALS['call_facts'] = array();
$html = page( 30, false );
ck( 'an assigned mentor with no past calls has a zero count and no last date', array( has( figures_of( $html ), '>0</p><p class="wpcpm-figure__label">calls with the mentor' ), has( figures_of( $html ), 'the last on' ) ), array( true, false ) );
$GLOBALS['hours_box'] = false;
ck( 'when the hours renderer draws no box the secondary link is absent', has( head_of( page( 30, false ) ), '>Log hours</a>' ), false );
$GLOBALS['program'] = array( 'hours' => '64' );
$html = page( 30, false );
ck( 'no track leaves the track clause out and keeps recorded hours', array( has( head_of( $html ), 'on the' ), has( head_of( $html ), '64' ), substr_count( figures_of( $html ), 'class="wpcpm-figure"' ) ), array( false, true, 2 ) );
$GLOBALS['assigned_mentor'] = null;
$GLOBALS['program'] = array();
$html = page( 30, false );
ck( 'no program data produces neither an invented lede nor a figures band', array( has( head_of( $html ), 'wpcpm-head__lede' ), has( $html, 'wpcpm-figures' ) ), array( false, false ) );
$GLOBALS['report_status'] = 'report-no-record';
// Drawn as the frame draws it, the theme owning the page (the language picker in the top bar), as the other kept cases are.
$html = page( 30, false, array( 'wpcpm_view' => 'report' ), array( 'student' ) );
ck( 'a refused save with no program row falls back to the Overview and keeps its focused error at the top', array( has( $html, 'wpcpm-student--overview' ), has( $html, 'role="alert" tabindex="-1" data-wpcpm-card-message' ), has( $html, 'Your record could not be found in the program data, so there is nothing to save to.' ), strpos( $html, 'data-wpcpm-card-message' ) < strpos( $html, '<header' ) ), array( true, true, true, true ) );
keep( 'Student Report Card, Overview with no program row and a refused save', $html );
$GLOBALS['report_status'] = '';
$GLOBALS['site'] = true;
$GLOBALS['program'] = $full_program;
$GLOBALS['fields'] = array( 'Example project' => array( 'type' => 'url', 'label' => 'Example project' ) );
$GLOBALS['answers'] = new WP_Error();
$GLOBALS['enrollment'] = array( 'track' => 'dev' );
ck( 'a report that cannot be read has no figure of its rows', has( figures_of( page( 30, false ) ), 'in the report form' ), false );
$GLOBALS['answers'] = array();
$html = page( 30, false );
ck( 'the site report uses the shown enrollment and its own track, with no row done', array( $GLOBALS['values_record'], $GLOBALS['fields_track'], has( figures_of( $html ), '0<small> / 1</small>' ) ), array( 'enrEXAMPLE0000030', 'dev', true ) );
$GLOBALS['answers'] = array( 'Example project' => 'https://example.test/project/' );
ck( 'with every row done no row is next', has( figures_of( page( 30, false ) ), 'Next:' ), false );
$GLOBALS['fields']  = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ), 'Example project' => array( 'type' => 'url', 'label' => 'Example project' ) );
$GLOBALS['answers'] = array( 'Hours' => 13 );
$html               = page( 30, false );
ck( 'saved hours alone are no row done: the form reads nothing saved, as Waiting for you says', array( has( figures_of( $html ), '0<small> / 1</small>' ), has( figures_of( $html ), 'Next: Example project' ) ), array( true, true ) );
$GLOBALS['fields'] = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ) );
ck( 'a form asking only the hours has no figure of its rows', has( figures_of( page( 30, false ) ), 'in the report form' ), false );
// A row counts here as it does over the form's rows (find it faster, 1 January 2027): a picture is an answer like any other.
$GLOBALS['fields']  = array( 'Example screenshot' => array( 'type' => 'image', 'label' => 'Example screenshot' ), 'Example project' => array( 'type' => 'url', 'label' => 'Example project' ) );
$GLOBALS['answers'] = array( 'Example project' => 'https://example.test/project/' );
$no_picture         = figures_of( page( 30, false ) );
$GLOBALS['program']['report_files'] = array( 'Example screenshot' => 1 );
$with_picture                       = figures_of( page( 30, false ) );
$GLOBALS['program'] = $full_program;
ck( 'a row that asks for a picture counts: it is to do, and next, until the record holds one',
	array( has( $no_picture, '1<small> / 2</small>' ), has( plain( $no_picture ), 'Next: Example screenshot' ), has( $with_picture, '2<small> / 2</small>' ), has( $with_picture, 'Next:' ) ), array( true, true, true, false ) );
unset( $GLOBALS['fields']['Example screenshot'] );
// A tick box that may stay unticked holds nothing back, beside another question or in a row of its own: that row is out of
// the count until the box is ticked (review of 1 January 2027).
$GLOBALS['fields']['Example project']['lead'] = 'Example project row';
$GLOBALS['fields']['Example mentoring']       = array( 'type' => 'checkbox', 'label' => 'Example mentoring' );
$beside                                       = figures_of( page( 30, false ) );
$GLOBALS['fields']['Example mentoring']['lead'] = 'Example tick row';
$alone                                        = figures_of( page( 30, false ) );
$GLOBALS['answers']['Example mentoring']      = '1';
$ticked                                       = figures_of( page( 30, false ) );
ck( 'a tick box beside another question holds no row back, and a row of tick boxes alone is in the count only once ticked, and never next',
	array( has( $beside, '1<small> / 1</small>' ), has( $beside, 'Next:' ), has( $alone, '1<small> / 1</small>' ), has( plain( $alone ), 'Next:' ), has( $ticked, '2<small> / 2</small>' ) ), array( true, false, true, false, true ) );
unset( $GLOBALS['fields']['Example mentoring'], $GLOBALS['answers']['Example mentoring'], $GLOBALS['fields']['Example project']['lead'] );
// The outside review of the departments build: a tick box the form marks required is a question the student owes. It counts in
// both figures, names itself as the next one while empty, and a stored "0" is an empty box.
$GLOBALS['fields']['Example agreement'] = array( 'type' => 'checkbox', 'label' => 'Example agreement', 'required' => true );
$owed_empty                              = figures_of( page( 30, false ) );
$GLOBALS['answers']['Example agreement'] = '0';
$owed_zero                               = figures_of( page( 30, false ) );
$GLOBALS['answers']['Example agreement'] = '1';
$owed_ticked                             = figures_of( page( 30, false ) );
ck( 'a required tick box counts: owed while empty or stored as 0, answered once ticked',
	array( has( $owed_empty, '1<small> / 2</small>' ), has( $owed_empty, 'Next: Example agreement' ), has( $owed_zero, '1<small> / 2</small>' ), has( $owed_ticked, '2<small> / 2</small>' ), has( $owed_ticked, 'Next:' ) ),
	array( true, true, true, true, false ) );
unset( $GLOBALS['fields']['Example agreement'], $GLOBALS['answers']['Example agreement'] );
// The owner, 29 December 2026: the alumni program's personal email is optional on every track. A row the student may leave
// out counts only once it is answered, as in the form.
$GLOBALS['fields']['Alumni program: personal email'] = array( 'type' => 'email', 'label' => 'Example alumni email' );
$mail_empty = figures_of( page( 30, false ) );
$GLOBALS['answers']['Alumni program: personal email'] = 'alum@example.org';
$mail_given = figures_of( page( 30, false ) );
ck( 'the alumni email is never owed: out of the count while empty, in it once given',
	array( has( $mail_empty, '1<small> / 1</small>' ), has( $mail_empty, 'Next:' ), has( $mail_given, '2<small> / 2</small>' ) ), array( true, false, true ) );
unset( $GLOBALS['fields']['Alumni program: personal email'], $GLOBALS['answers']['Alumni program: personal email'] );
// The site review of 31 December 2026: the certificate's row counted as to do, and a graduate was told what was next.
$GLOBALS['fields']['Example other']    = array( 'type' => 'text', 'label' => 'Example other' );
$GLOBALS['fields']['Example code row'] = array( 'type' => 'text', 'label' => 'Example code row', 'read_only' => true );
ck( 'the row the program fills in, the certificate\'s, is in no count: with nothing else to do the count is full once the rest is done',
	array( has( figures_of( page( 30, false ) ), '1<small> / 2</small>' ), has( figures_of( page( 30, false ) ), 'Next: Example other' ) ), array( true, true ) );
foreach ( array( 'Pending graduation', 'Graduate', 'Dropped out', 'Fail', 'Not moving forward' ) as $over ) {
	$GLOBALS['program'] = array_merge( $full_program, array( 'status' => $over, 'program' => $over ) );
	$html               = page( 30, false );
	ck( "nothing comes next for a student whose program is over ($over): the count stays, no row is named", array( has( figures_of( $html ), '1<small> / 2</small>' ), has( $html, 'Next:' ) ), array( true, false ) );
}
$GLOBALS['program'] = $full_program;
// An earlier enrollment opened on the card is there to read: its rows are counted with its own files and its hours, which
// stand in its form, and nothing of it comes next.
$GLOBALS['drawn'][30]      = 'enrEXAMPLEOTHER30';
$GLOBALS['fields']        += array( 'Example screenshot' => array( 'type' => 'image', 'label' => 'Example screenshot' ), 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ) );
$GLOBALS['answers']       += array( 'Hours' => 12 );
$GLOBALS['earlier_files']  = array( 'Example screenshot' => 1 );
$html                      = page( 30, false );
ck( 'an earlier enrollment on the card: counted as its form counts it, with no row next and no step',
	array( has( figures_of( $html ), '3<small> / 4</small>' ), $GLOBALS['counted_files_of'] ?? '', has( $html, 'Next:' ), has( $html, 'wpcpm-climb' ) ), array( true, 'enrEXAMPLE0000030', false, false ) );
unset( $GLOBALS['drawn'][30], $GLOBALS['earlier_files'], $GLOBALS['answers']['Hours'] );
echo "\n=== The climb: the step the report form's answers put the student on ===\n";
// Each group with a row the student has to do is a step, in the form's order, and Graduate comes last. The current step is
// the one of the next row; the rows are the ones the figure counts.
$GLOBALS['fields']  = array(
	'Hours'                => array( 'type' => 'number', 'label' => 'Hours contributed', 'group' => 'hours' ),
	'Example site'         => array( 'type' => 'url', 'label' => 'Example site', 'group' => 'onboarding' ),
	'Example grade'        => array( 'type' => 'number', 'label' => 'Example grade', 'group' => 'onboarding' ),
	'Example contribution' => array( 'type' => 'url', 'label' => 'Example contribution', 'group' => 'project' ),
	'Example screenshot'   => array( 'type' => 'image', 'label' => 'Example screenshot', 'group' => 'project' ),
	'Example certificate'  => array( 'type' => 'text', 'label' => 'Example certificate', 'read_only' => true, 'group' => 'wrapup' ),
	'Example closing post' => array( 'type' => 'url', 'label' => 'Example closing post', 'group' => 'wrapup' ),
);
$GLOBALS['answers'] = array( 'Hours' => 96, 'Example site' => 'https://example.test/site/', 'Example grade' => '0' );
$head               = head_of( page( 30, false ) );
ck( 'the climb sits in the head after the copy: step 2 of 4, Project, and the next row, which opens in the form',
	array( has( $head, 'wpcpm-head--climb' ), strpos( $head, 'wpcpm-head__copy' ) < strpos( $head, 'class="wpcpm-climb"' ), has( $head, '<span class="wpcpm-climb__small">Step 2 of 4</span>' ), has( $head, '<span class="wpcpm-climb__name">Project</span>' ), has( $head, '<span class="wpcpm-climb__line"><a href="' . $row_link( 'Example contribution' ) . '">Next: Example contribution</a></span>' ) ),
	array( true, true, true, true, true ) );
ck( 'the path is for the eye only and draws Onboarding done, Project current, Wrap-up and Graduate ahead',
	array( 1 === preg_match( '#<svg class="wpcpm-climb__path"[^>]*aria-hidden="true"#', $head ), substr_count( $head, 'wpcpm-climb__node--done' ), substr_count( $head, 'wpcpm-climb__node--current' ), substr_count( $head, 'class="wpcpm-climb__node"' ) + substr_count( $head, 'class="wpcpm-climb__node wpcpm-climb__goal"' ), has( $head, '>Onboarding</text>' ), has( $head, '>Wrap-up</text>' ), has( $head, '>Graduate</text>' ) ),
	array( true, 1, 1, 2, true, true, true ) );
keep( 'Student Report Card, Overview with the climb on step 2 of 4', page( 30, false, array(), array( 'student' ) ) );
$GLOBALS['answers']['Example contribution'] = 'https://example.test/contribution/';
ck( 'a screenshot holds its step as any answer does', has( head_of( page( 30, false ) ), 'Next: Example screenshot' ), true );
$GLOBALS['program']['report_files'] = array( 'Example screenshot' => 1 );
ck( 'with Project answered, Wrap-up is current: the row the program fills in never holds a step back',
	array( has( head_of( page( 30, false ) ), '<span class="wpcpm-climb__small">Step 3 of 4</span>' ), has( head_of( page( 30, false ) ), 'Next: Example closing post' ) ), array( true, true ) );
$GLOBALS['answers']['Example closing post'] = 'https://example.test/closing/';
$head = head_of( page( 30, false ) );
ck( 'with no row left to do the student is on Graduate, and the line says so',
	array( has( $head, 'Step 4 of 4' ), has( $head, '<span class="wpcpm-climb__name">Graduate</span>' ), has( $head, '<span class="wpcpm-climb__line">Nothing is left to do in the report form.</span>' ), has( $head, 'Next:' ) ),
	array( true, true, true, false ) );
$GLOBALS['fields']['Example screenshot']['lead'] = 'Example practical';
$GLOBALS['fields']['Example mentoring']          = array( 'type' => 'checkbox', 'label' => 'Example mentoring', 'group' => 'project' );
$head                                            = head_of( page( 30, false ) );
ck( 'a tick box left empty beside another question never holds a step back, on the student\'s card and in the mentor\'s table',
	array( has( $head, 'Step 4 of 4' ), has( $head, 'Next:' ), WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' )['current'] ?? null ), array( true, false, 3 ) );
// Nor does one in a row of its own, here or as all that Wrap-up asks: a group the student may leave out is no step.
$GLOBALS['fields']['Example mentoring']['lead'] = 'Example tick row';
$own_row                                       = array( head_of( page( 30, false ) ), WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' ) );
$wrapup_field                                  = $GLOBALS['fields']['Example closing post'];
unset( $GLOBALS['fields']['Example closing post'] );
$GLOBALS['fields']['Example mentoring']['group'] = 'wrapup';
$own_group                                       = WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' );
ck( 'a row of tick boxes alone, left empty, holds no step back either, on the student\'s card and in the mentor\'s table, nor is its group a step',
	array( has( $own_row[0], 'Step 4 of 4' ), has( $own_row[0], 'Next:' ), $own_row[1]['current'] ?? null, $own_row[1]['next'] ?? null, $own_group['names'] ?? null, $own_group['current'] ?? null ),
	array( true, false, 3, '', array( 'Onboarding', 'Project', 'Graduate' ), 2 ) );
$GLOBALS['fields']['Example mentoring']['required'] = true;
$must_row                                           = WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' );
ck( 'marked required, the same row is owed, and its group is a step', array( $must_row['names'] ?? null, $must_row['current'] ?? null, $must_row['next'] ?? null ), array( array( 'Onboarding', 'Project', 'Wrap-up', 'Graduate' ), 2, 'Example tick row' ) );
$GLOBALS['fields']['Example mentoring']    = array( 'type' => 'checkbox', 'label' => 'Example mentoring', 'group' => 'project' );
$GLOBALS['fields']['Example closing post'] = $wrapup_field;
// And a required tick box left empty holds its step, on the student's card and in the mentor's table, until it is ticked.
$GLOBALS['fields']['Example agreement'] = array( 'type' => 'checkbox', 'label' => 'Example agreement', 'required' => true, 'group' => 'project' );
$held_head                               = head_of( page( 30, false ) );
$held_step                               = WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' );
$GLOBALS['answers']['Example agreement'] = true;
$free_step                               = WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' );
ck( 'a required tick box left empty holds its step, and its row is named; ticked, the step moves on',
	array( has( $held_head, 'Step 4 of 4' ), has( $held_head, 'Next: Example practical' ), ( $held_step['current'] ?? null ) < ( $free_step['current'] ?? null ), $free_step['current'] ?? null ),
	array( false, true, true, 3 ) );
unset( $GLOBALS['fields']['Example agreement'], $GLOBALS['answers']['Example agreement'] );
$GLOBALS['fields']['Alumni program: personal email'] = array( 'type' => 'email', 'label' => 'Example alumni email', 'group' => 'project' );
$head = head_of( page( 30, false ) );
ck( 'the alumni email left empty never holds a step back, on the student\'s card and in the mentor\'s table',
	array( has( $head, 'Step 4 of 4' ), has( $head, 'Next:' ), WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' )['current'] ?? null ), array( true, false, 3 ) );
unset( $GLOBALS['fields']['Alumni program: personal email'] );
unset( $GLOBALS['fields']['Example mentoring'] );
// The owner, 30 December 2026: courses the form calls optional, or one of several, hold no step back.
$GLOBALS['fields']['Example site']['lead'] = 'Example first steps';
$kept_fields       = $GLOBALS['fields'];
$kept_answers      = $GLOBALS['answers'];
$GLOBALS['fields'] = array(
	'Example course A' => array( 'type' => 'number', 'label' => 'Example course A', 'group' => 'onboarding', 'lead' => 'Complete one of the following courses', 'one_answer' => true ),
	'Example course B' => array( 'type' => 'number', 'label' => 'Example course B', 'group' => 'onboarding' ),
	'Example extra A'  => array( 'type' => 'number', 'label' => 'Example extra A', 'group' => 'onboarding', 'lead' => 'Optional courses', 'optional' => true ),
	'Example extra B'  => array( 'type' => 'number', 'label' => 'Example extra B', 'group' => 'onboarding', 'optional' => true ),
) + $kept_fields;
$before_step  = WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' );
$before_count = figures_of( page( 30, false ) );
$GLOBALS['answers']['Example course B'] = '88';
$after_step   = WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' );
$after_count  = figures_of( page( 30, false ) );
ck( 'with none of the courses done the step waits, and what comes next is named by the heading, not by one course',
	array( $before_step['current'] ?? null, $before_step['next'] ?? null, has( $before_count, '4<small> / 5</small>' ), has( $before_count, 'Next: Complete one of the following courses' ) ),
	array( 0, 'Complete one of the following courses', true, true ) );
ck( 'with one of them done the step moves on, the optional ones empty; the figure counts the row once and the optional ones not at all',
	array( $after_step['current'] ?? null, $after_step['next'] ?? null, has( $after_count, '5<small> / 5</small>' ), has( $after_count, 'Next:' ) ),
	array( 3, '', true, false ) );
// The outside review of 31 December 2026: two rows under the same words are two, an answer in a question that may stay
// empty is the row's one answer, as its row says, and one marked required is still owed.
$row_of = static function ( array $more ) use ( $kept_fields, $kept_answers ) {
	$GLOBALS['fields']  = array(
		'Example first A'  => array( 'type' => 'number', 'label' => 'Example first A', 'group' => 'onboarding', 'lead' => 'Choose one course', 'one_answer' => true ) + ( $more['first'] ?? array() ),
		'Example first B'  => array( 'type' => 'number', 'label' => 'Example first B', 'group' => 'onboarding' ),
		'Example talk'     => array( 'type' => 'text', 'label' => 'Example talk', 'group' => 'onboarding', 'lead' => 'Orientation' ),
		'Example again A'  => array( 'type' => 'number', 'label' => 'Example again A', 'group' => 'onboarding', 'lead' => 'Choose one course', 'one_answer' => true ),
		'Example again B'  => array( 'type' => 'number', 'label' => 'Example again B', 'group' => 'onboarding' ),
	) + $kept_fields;
	$GLOBALS['fields']['Example first B'] = ( $more['second'] ?? array() ) + $GLOBALS['fields']['Example first B'];
	$GLOBALS['answers'] = $more['answers'] + array( 'Example talk' => 'Yes' ) + $kept_answers;
	$figure = figures_of( page( 30, false ) );
	return array( preg_match( '#(\d+)<small> / (\d+)</small>\D*questions#', $figure, $m ) || preg_match( '#(\d+)<small> / (\d+)</small>(?!.*<small> / )#s', $figure, $m ) ? $m[1] . ' of ' . $m[2] : '', WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), 'In Sensei' )['current'] ?? null );
};
ck( 'two rows under one heading each need an answer; an optional question\'s answer is one; a required one is owed beside it',
	array(
		$row_of( array( 'answers' => array( 'Example first A' => '80' ) ) ),
		$row_of( array( 'answers' => array( 'Example first A' => '80', 'Example again B' => '75' ) ) ),
		$row_of( array( 'second' => array( 'optional' => true ), 'answers' => array( 'Example first B' => '80', 'Example again B' => '75' ) ) ),
		$row_of( array( 'first' => array( 'required' => true ), 'answers' => array( 'Example first B' => '80', 'Example again B' => '75' ) ) ),
	),
	array( array( '6 of 7', 0 ), array( '7 of 7', 3 ), array( '7 of 7', 3 ), array( '6 of 7', 0 ) ) );
// A picture in such a row is an answer like any other, and one the program fills in is not the student's, as in the form.
$again   = array( 'Example again B' => '75' );
$picture = array( 'type' => 'image' );
ck( 'a row whose other answer could be a picture waits for either; one the program fills in holds nothing back',
	array(
		$row_of( array( 'second' => $picture, 'answers' => array( 'Example first A' => '80' ) + $again ) ),
		$row_of( array( 'second' => $picture, 'answers' => $again ) ),
		$row_of( array( 'first' => array( 'required' => true ), 'second' => $picture, 'answers' => $again ) ),
		$row_of( array( 'second' => array( 'read_only' => true, 'required' => true ), 'answers' => array( 'Example first A' => '80', 'Example first B' => '60' ) + $again ) ),
	),
	array( array( '7 of 7', 3 ), array( '6 of 7', 0 ), array( '6 of 7', 0 ), array( '7 of 7', 3 ) ) );
$GLOBALS['fields']  = $kept_fields;
$GLOBALS['answers'] = $kept_answers;
$GLOBALS['answers']            = array();
$GLOBALS['program']['status']  = 'Pending graduation';
$GLOBALS['program']['program'] = 'Pending graduation';
$head                          = head_of( page( 30, false ) );
ck( 'Pending graduation puts the student on Graduate whatever is left, with the status in words',
	array( has( $head, 'Step 4 of 4' ), has( $head, '<span class="wpcpm-climb__line">Pending graduation</span>' ) ), array( true, true ) );
foreach ( array( 'Dropped out', 'Fail', 'Not moving forward' ) as $ended ) {
	$GLOBALS['program']['status']  = $ended;
	$GLOBALS['program']['program'] = $ended;
	$head                          = head_of( page( 30, false ) );
	ck( "an enrollment that ended ($ended) has no climb: the card reads as a record, and the head keeps its two columns",
		array( has( $head, 'wpcpm-climb' ), has( $head, 'wpcpm-head--photo' ), WPCPM_Students_Dashboard::step_of( new WP_User( 30 ), $ended ) ), array( false, true, array() ) );
}
$GLOBALS['program'] = $full_program;
unset( $GLOBALS['fields']['Example closing post'], $GLOBALS['fields']['Example certificate'] );
ck( 'a track whose form asks nothing in Wrap-up has three steps', has( head_of( page( 30, false ) ), 'Step 1 of 3' ), true );
$GLOBALS['fields'] = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed', 'group' => 'hours' ) );
ck( 'a form asking only the hours has no climb, and the head keeps its two columns', array( has( head_of( page( 30, false ) ), 'wpcpm-climb' ), has( head_of( page( 30, false ) ), 'wpcpm-head--photo' ) ), array( false, true ) );
$GLOBALS['fields'] = array();
$GLOBALS['program'] = $full_program;

echo "\n=== The graduation confetti: once, on the graduate's own card ===\n";
$cheer_mark          = '<div class="wpcpm-cheer" data-wp-interactive="wpcpm/cheer" data-wp-init="callbacks.graduated" hidden></div>';
$GLOBALS['program']  = array_merge( $full_program, array( 'status' => 'Graduate', 'program' => 'Graduate' ) );
unset( $GLOBALS['umeta'][30]['wpcpm_graduation_cheered'] );
$html = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
ck( 'an Administrator opening a graduate\'s card sets nothing off and uses nothing up',
	array( has( $html, 'callbacks.graduated' ), isset( $GLOBALS['umeta'][30]['wpcpm_graduation_cheered'] ) ), array( false, false ) );
$GLOBALS['modules'] = array();
$html               = page( 30, false );
ck( 'the graduate\'s first look at their own card: the full-screen confetti, its store loaded, used up for that enrollment',
	array( substr_count( $html, $cheer_mark ), in_array( 'wpcpm/cheer', $GLOBALS['modules'], true ), $GLOBALS['umeta'][30]['wpcpm_graduation_cheered'] ?? '' ),
	array( 1, true, 'recExample0000030' ) );
ck( 'the next look has none', has( page( 30, false ), 'callbacks.graduated' ), false );
$GLOBALS['program']['record_id'] = 'recExample0000031';
ck( 'another enrollment graduating has its own', has( page( 30, false ), 'callbacks.graduated' ), true );
$GLOBALS['program'] = array_merge( $full_program, array( 'status' => 'Pending graduation', 'program' => 'Pending graduation' ) );
unset( $GLOBALS['umeta'][30]['wpcpm_graduation_cheered'] );
ck( 'Pending graduation is not graduated yet: no confetti, nothing used up',
	array( has( page( 30, false ), 'callbacks.graduated' ), isset( $GLOBALS['umeta'][30]['wpcpm_graduation_cheered'] ) ), array( false, false ) );
$GLOBALS['program'] = $full_program;
$GLOBALS['modules'] = array();

echo "\n=== The hours action follows the hours box's record checks ===\n";
$GLOBALS['fields'] = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ) );
$GLOBALS['hours_box'] = true;
$GLOBALS['hours_renders'] = 0;
$GLOBALS['answers'] = array( 'Hours' => 96 );
$html = page( 30, false );
ck( 'the Overview never renders a hidden hours form that could consume a pending message', $GLOBALS['hours_renders'], 0 );
ck( 'the current enrollment with a readable Hours question has the action', has( head_of( $html ), '>Log hours</a>' ), true );
$GLOBALS['opts']['wpcpm_student_page_id'] = 0;
$html = page( 30, false );
ck( 'with the card page not published there is no Log hours action, never a dead button', array( has( head_of( $html ), 'Log hours' ), has( head_of( $html ), 'type="submit"' ) ), array( false, false ) );
$GLOBALS['opts']['wpcpm_student_page_id'] = 7;
$GLOBALS['drawn'][30] = 'enrEXAMPLEOTHER30';
ck( 'an earlier enrollment has no hours action', has( head_of( page( 30, false ) ), '>Log hours</a>' ), false );
unset( $GLOBALS['drawn'][30] );
$GLOBALS['answers'] = new WP_Error();
ck( 'unreadable saved values have no hours action', has( head_of( page( 30, false ) ), '>Log hours</a>' ), false );
$GLOBALS['answers'] = array( 'Hours' => 96 );
$GLOBALS['fields'] = array( 'Example project' => array( 'type' => 'url', 'label' => 'Example project' ) );
ck( 'a track with no Hours question has no hours action', has( head_of( page( 30, false ) ), '>Log hours</a>' ), false );
$GLOBALS['site'] = false;
$GLOBALS['fields'] = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ) );
unset( $GLOBALS['program']['record_id'] );
ck( 'a legacy row with no report record has no hours action', has( head_of( page( 30, false ) ), '>Log hours</a>' ), false );
$GLOBALS['program'] = $full_program;
$GLOBALS['site'] = true;
$GLOBALS['fields'] = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ), 'Example project' => array( 'type' => 'url', 'label' => 'Example project' ) );
$GLOBALS['assigned_mentor'] = new WP_User( 50, 'Examplementorwithaveryveryverylongnamexy' );
$GLOBALS['shown'][40] = 'enrEXAMPLE0000040';
$GLOBALS['hours_box'] = false;

echo "\n=== The report and hours record can differ ===\n";
$GLOBALS['site'] = false;
$GLOBALS['program'] = $full_program;
$GLOBALS['fields'] = array(
	'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ),
	'Example grade' => array( 'type' => 'number', 'label' => 'Example grade' ),
	'Example project' => array( 'type' => 'url', 'label' => 'Example project' ),
);
$GLOBALS['form_record'] = 'recExample0000031';
$GLOBALS['answers_by_record'] = array(
	'recExample0000031' => array( 'Example project' => 'https://example.test/project/' ),
	$full_program['record_id'] => array( 'Hours' => 96, 'Example grade' => 10, 'Example project' => 'https://example.test/older-project/' ),
);
$GLOBALS['value_reads'] = array();
$html = page( 30, false );
ck( 'the questions count uses the form record while the hours action uses the program row record', array( has( figures_of( $html ), '1<small> / 2</small>' ), has( head_of( $html ), '>Log hours</a>' ), in_array( 'recExample0000031', $GLOBALS['value_reads'], true ) ), array( true, true, true ) );
$GLOBALS['answers_by_record']['recExample0000031'] = new WP_Error();
$html = page( 30, false );
ck( 'an unreadable report suppresses its figure while a readable hours box keeps its link', array( has( figures_of( $html ), 'in the report form' ), has( head_of( $html ), '>Log hours</a>' ) ), array( false, true ) );
$GLOBALS['answers_by_record']['recExample0000031'] = array( 'Example project' => 'https://example.test/project/' );
unset( $GLOBALS['program']['record_id'] );
$html = page( 30, false );
ck( 'a missing hours record does not hide a readable report and gives no hours action', array( has( figures_of( $html ), '1<small> / 2</small>' ), has( head_of( $html ), '>Log hours</a>' ) ), array( true, false ) );
unset( $GLOBALS['form_record'], $GLOBALS['answers_by_record'] );
$GLOBALS['site'] = true;
$GLOBALS['program'] = $full_program;
$GLOBALS['fields'] = array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours contributed' ), 'Example project' => array( 'type' => 'url', 'label' => 'Example project' ) );

echo "\n=== A long name in the third-person lede ===\n";
$GLOBALS['users'][30]->display_name = 'Examplestudentwithaveryveryverylongnamex';
$GLOBALS['umeta'][30]['first_name'] = '';
$html = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
preg_match( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $html, $lede_match );
ck( 'the plain-text lede keeps break opportunities in a long name without exposing markup', array( has( $lede_match[1] ?? '', "\u{200b}" ), has( $lede_match[1] ?? '', '&lt;wbr&gt;' ) ), array( true, false ) );
$GLOBALS['umeta'][30]['first_name'] = 'Example <tag> & "';
$html = page( 1, true, array( 'wpcpm_student_view' => '30' ) );
preg_match( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $html, $lede_match );
ck( 'the name in the plain-text lede is escaped once, including quotes and literal tags', array( has( $lede_match[1] ?? '', 'Example &lt;tag&gt; &amp; &quot; is on the' ), has( $lede_match[1] ?? '', '<tag>' ), has( $lede_match[1] ?? '', '&amp;lt;' ) ), array( true, false, false ) );
$GLOBALS['users'][30]->display_name = 'Lu Example';
unset( $GLOBALS['umeta'][30]['first_name'] );

// Four calls in the next seven days and three feedback forms surround the long head and figures.
$GLOBALS['next_calls'] = array();
$GLOBALS['call_facts'] = array();
for ( $i = 1; $i <= 4; ++$i ) {
	$call = new WP_Post( 950 + $i );
	$call->post_status = 'private';
	$call->start = time() + $i * 86400;
	$GLOBALS['next_calls'][] = $call;
	$GLOBALS['call_facts'][ $call->ID ] = $call;
}

echo "\n=== The next call names its clock (Find it faster, 1 January 2027) ===\n";
$said_for = static function ( $html ) { preg_match_all( '#<p class="wpcpm-ui-intro">(Times of [^<]*)</p>#', group_of( $html, 'known' ), $m ); return $m[1]; };
ck( 'the clock is said once, over the rows of Good to know, for the student\'s own account', array( $said_for( page( 30, false ) ), strpos( group_of( page( 30, false ), 'known' ), 'Times of' ) < strpos( group_of( page( 30, false ), 'known' ), 'Next call' ) ), array( array( 'Times of 30, for own.' ), true ) );
ck( 'an Administrator reads that it is the student\'s', $said_for( page( 1, true, array( 'wpcpm_student_view' => '30' ) ) ), array( 'Times of 30, for student.' ) );
$kept_next             = $GLOBALS['next_calls'];
$GLOBALS['next_calls'] = array();
ck( 'without a call there is no clock to name', has( page( 30, false ), 'Times of' ), false );
$GLOBALS['next_calls'] = $kept_next;

$GLOBALS['feedback_forms'] = array(
	array( 'key' => 'example-first', 'title' => 'Example first feedback' ),
	array( 'key' => 'example-second', 'title' => 'Example second feedback' ),
	array( 'key' => 'example-final', 'title' => 'Example final feedback' ),
);

echo "\n=== A graduate is offered to mentor (1.123.184) ===\n";
$GLOBALS['mentor_card'] = '<section class="wpcpm-ui-block" id="wpcpm-become-mentor">Mentoring</section>';
$html                   = page( 30, false );
ck( 'the offer is the last thing of the Overview, under what the graduate came for, once', array( substr_count( $html, 'wpcpm-become-mentor' ), strpos( $html, 'wpcpm-become-mentor' ) > strpos( $html, 'wpcpm-report-card__known' ), has( substr( $html, strpos( $html, 'wpcpm-become-mentor' ) ), '<section' ) ), array( 1, true, false ) );
ck( 'the form is told whose page it is and who reads it', array( $GLOBALS['mentor_card_for'], page( 1, true, array( 'wpcpm_student_view' => '30' ) ) !== '' ? $GLOBALS['mentor_card_for'] : null ), array( array( 30, 30 ), array( 30, 1 ) ) );
ck( 'and no other view has it', array( has( page( 30, false, array( 'wpcpm_view' => 'program' ) ), 'wpcpm-become-mentor' ), has( page( 30, false, array( 'wpcpm_view' => 'report' ) ), 'wpcpm-become-mentor' ) ), array( false, false ) );
unset( $GLOBALS['mentor_card'] );

echo "\n=== The drawings, for the layout harness ===\n";
$GLOBALS['users'][40] = new WP_User( 40, 'Examplestudentwithaveryveryverylongnamex', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][40] = array( 'wpcpm_student_record' => 'recSTU40', 'wpcpm_student_updated' => time() - 60, 'first_name' => '' );
$GLOBALS['open_items']  = 2;
$GLOBALS['report_done'] = false;
$GLOBALS['frozen']      = 'Saving waits until Monday. Everything can be read.';
$GLOBALS['notice']      = $quiet_md;
keep( 'Student Report Card, Overview with the course, the first weeks and the quiet notice, long name', page( 40, false, array(), array( 'student' ) ) );
$GLOBALS['notice'] = '';
$GLOBALS['said']   = true;
keep( 'Student Report Card, Overview right after we have already talked, long name', page( 40, false, array(), array( 'student' ) ) );
$GLOBALS['said']   = false;
$GLOBALS['notice'] = $quiet_md;
keep( 'Student Report Card, Overview of an Administrator, the notice under Good to know, long name', page( 1, true, array( 'wpcpm_student_view' => '40' ), array( 'student' ) ) );
$GLOBALS['program'] = array( 'status' => 'Marketing Track', 'hours' => '64', 'email' => 'averyveryveryverylongmailboxname1234@example.org' );
$GLOBALS['notice']  = '';
keep( 'Student Report Card, Overview with no course, long name', page( 40, false, array(), array( 'student' ) ) );
$GLOBALS['frozen'] = '';
$GLOBALS['program'] = array();
$GLOBALS['fields'] = array();
$GLOBALS['assigned_mentor'] = null;
$GLOBALS['next_calls'] = array();
$GLOBALS['feedback_forms'] = array();
keep( 'Student Report Card, Overview with no recorded figures, long name', page( 40, false, array(), array( 'student' ) ) );

echo $fail ? "\n$fail of $n checks failed\n" : "\nall passed ($n checks)\n";
exit( $fail ? 1 : 0 );
