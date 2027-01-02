<?php
/**
 * The Mentor Report Card in the dashboards' frame: the menu, a view per item, the Administrator's viewing and
 * choice states, and where the language picker prints.
 *
 * - The page opens `WPCPM_Dashboard_Frame` and draws one root, `wpcpm-dashboard wpcpm-mentor wpcpm-mentor--<view>`;
 *   one `<h1` while the theme owns the page, none while it does not.
 * - The menu: Overview, My students, Calls, Availability, Events, Tools (the last two while the
 *   mentor has them), Program updates, then Help with the Mentor guide, the Slack link, how to join Slack and the Ask box. An
 *   Administrator viewing a mentor gets no Events and no Tools, and every view address keeps the mentor.
 * - Each view draws its own cards: My students the list and the triage, Calls the calls, Availability the editor,
 *   Events and Tools the sponsors' lists. A view the reader may not open draws the Overview. No Resources
 *   column prints.
 * - The language picker prints once: in the top bar while the theme owns the page, at the top of the root
 *   while it does not, and not at all for an Administrator.
 * - The choice state for an Administrator who names nobody, who is not a mentor, with several to choose from.
 * - `menu_args()` for the guide and the updates pages.
 *
 * Run from the plugin root:  php bin/test-mentor-report-frame.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );
define( 'WPCPM_VERSION', 'test' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['umeta']      = array();
$GLOBALS['opts']       = array();
$GLOBALS['users']      = array();
$GLOBALS['programs']   = array();
$GLOBALS['accounts']   = array();
$GLOBALS['mentors']    = array();
$GLOBALS['settings']   = array();
$GLOBALS['hooks']      = array();
$GLOBALS['filters']    = array();
$GLOBALS['notes']      = array();
$GLOBALS['flash']      = array();
$GLOBALS['uid']        = 0;
$GLOBALS['clock']      = 1800000000;
$GLOBALS['scripts']    = array();
$GLOBALS['styles']     = array();
$GLOBALS['registered'] = array();
$GLOBALS['support']    = array();
$GLOBALS['listed']     = array();
$GLOBALS['updates']    = array();
$GLOBALS['offers']     = array();
$GLOBALS['events']     = false;
$GLOBALS['localized']  = array();
$GLOBALS['silent']     = false;

class WP_User {
	public $ID = 0, $user_email = '', $user_registered = '', $display_name = '', $user_login = '', $roles = array(), $caps = array();
	public function __construct( $id = 0, $name = '', $roles = array(), $caps = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->user_login = 'login' . $id; $this->user_email = 'p' . $id . '@example.test'; $this->roles = $roles; $this->caps = $caps;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Error {
	public function __construct( $c = '', $m = '' ) {}
	public function get_error_message() { return ''; }
}
class WP_Post {
	public $ID = 0, $post_status = 'publish', $url = null;
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function apply_filters( $hook, $value, ...$args ) { return array_key_exists( $hook, $GLOBALS['filters'] ) ? $GLOBALS['filters'][ $hook ] : $value; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['opts'][ $key ] ); return true; }
function get_user_meta( $id, $key, $single = false ) { return isset( $GLOBALS['umeta'][ $id ][ $key ] ) ? $GLOBALS['umeta'][ $id ][ $key ] : ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ $id ][ $key ] = $value; return true; }
function get_userdata( $id ) { return isset( $GLOBALS['users'][ $id ] ) ? $GLOBALS['users'][ $id ] : false; }
function get_user_by( $field, $value ) { return $GLOBALS['users'][ (int) $value ] ?? false; }
function user_can( $user, $cap ) {
	$user = is_object( $user ) ? $user : get_userdata( (int) $user );
	return $user && in_array( $cap, $user->caps, true );
}
function get_users( $args = array() ) { return $GLOBALS['listed']; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
function current_user_can( $cap ) { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) && user_can( $GLOBALS['users'][ $GLOBALS['uid'] ], $cap ); }
function add_query_arg( $key, $value = '', $url = '' ) {
	if ( is_array( $key ) ) {
		$url   = $value;
		$pairs = array();
		foreach ( $key as $name => $item ) {
			$pairs[] = $name . '=' . $item;
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $pairs );
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value;
}
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_login_url( $redirect = '' ) { return 'https://example.test/wp-login.php'; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function rest_url( $p = '' ) { return 'https://example.test/wp-json/' . $p; }
function get_post_status( $id ) { return 'publish'; }
function get_permalink( $id = 0 ) { return is_object( $id ) && isset( $id->url ) ? $id->url : 'https://example.test/mentor/'; }
function get_page_by_path( $path ) { return $GLOBALS['site_pages'][ $path ] ?? null; }
function get_queried_object_id() { return 0; }
function get_theme_support( $f ) { return 'wpcpm-dashboard-frame' === $f && array() !== $GLOBALS['support'] ? array( $GLOBALS['support'] ) : false; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img class="wpcpm-frame__avatar" alt="" src="https://example.test/avatar.png">'; }
function get_avatar_url( $id, $args = null ) { return 'https://example.test/avatar.png'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_referer_field( $display = true ) { $field = '<input type="hidden" name="_wp_http_referer" value="/here/" />'; if ( $display ) { echo $field; } return $field; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function sanitize_email( $s ) { return (string) $s; }
function shortcode_atts( $pairs, $atts, $shortcode = '' ) { return array_merge( $pairs, array_intersect_key( $atts, $pairs ) ); }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_attr__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $p = null ) { return (string) $s; }
function wp_kses( $s, $allowed ) { return (string) $s; }
function wp_kses_post( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function date_i18n( $f, $t = false ) { return gmdate( (string) $f, false === $t ? $GLOBALS['clock'] : (int) $t ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( (string) $f, null === $t ? $GLOBALS['clock'] : (int) $t ); }
function human_time_diff( $from, $to = 0 ) { $days = (int) round( abs( $to - $from ) / DAY_IN_SECONDS ); return $days . ( 1 === $days ? ' day' : ' days' ); }
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? " selected='selected'" : ''; }
function remove_accents( $s, $locale = '' ) { return (string) $s; }
function wp_register_style( $h, $s = '', $d = array(), $v = false ) { $GLOBALS['registered'][ $h ] = true; }
function wp_enqueue_style( $h ) { $GLOBALS['styles'][] = $h; }
function wp_style_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['styles'], true ); }
function wp_register_script( $h, $s = '', $d = array(), $v = false, $f = false ) { $GLOBALS['registered'][ $h ] = true; }
function wp_script_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['scripts'], true ); }
function wp_enqueue_script( $h, $s = '', $d = array(), $v = false, $f = false ) { $GLOBALS['scripts'][] = $h; }
function wp_localize_script( $h, $name, $data ) { $GLOBALS['localized'][ $h ] = $name; }

// Stand-ins for the classes the page and the flags read.
class WPCPM_Flash {
	public static function set( $channel, $value, $user_id = 0 ) { $GLOBALS['flash'][ $channel ] = $value; }
	public static function take( $channel, $user_id = 0 ) { return isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : ''; }
}
class WPCPM_Lock {
	public static function take( $name, $ttl ) { return '123'; }
	public static function release( $name, $token ) { return true; }
}
class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
}
class WPCPM_Return {
	const FIELD     = 'wpcpm_return';
	const DASHBOARD = 'dashboard';
	public static function field( $where, $anchor = '' ) { echo '<input type="hidden" name="wpcpm_return" value="' . $where . '" />'; }
	public static function url( $default ) { return $default; }
}
class WPCPM_Students_Dashboard {
	public static function page_url() { return 'https://example.test/student/'; }
	public static function step_of( $student, $status ) { $GLOBALS['step_asks'][ $student->ID ] = $status; $GLOBALS['step_reads'][] = $student->ID; return $GLOBALS['steps'][ $student->ID ] ?? array(); }
	public static function is_student( $id ) { return isset( $GLOBALS['users'][ $id ] ) && in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][ $id ]->roles, true ); }
	public static function card_gate( $gate, $id = null ) { return self::is_student( $id ); }
}
// The site's record: off unless a check turns it on; the mentor's list is read from the copies either way.
/** The card where a mentor says how many students they can take. */
class WPCPM_Mentor_Places {
	public static function shown( $mentor ) { return ! empty( $GLOBALS['places_card'] ); }
}
class WPCPM_People {
	public static function on_site() { return ! empty( $GLOBALS['site'] ); }
	public static function mentees_of( $id ) { return WPCPM_Mentors_Dashboard::mentees_copy( $id ); }
	public static function access_of( $record ) { return ''; }
}
class WPCPM_Students_Sync {
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	const META_ACTIVE      = 'wpcpm_student_active';
	const META_INSTITUTION = 'wpcpm_student_institution';
	const META_PROGRAM     = 'wpcpm_student_program';
	const META_COURSE      = 'wpcpm_student_course';
	public static function get_program( $id ) { return isset( $GLOBALS['programs'][ $id ] ) ? $GLOBALS['programs'][ $id ] : array(); }
	public static function status_of( $program ) { return isset( $program['program'] ) ? trim( $program['program'] ) : ''; }
	public static function user_for_record( $record ) {
		$id = $GLOBALS['accounts'][ (string) $record ] ?? 0;
		return $id ? $GLOBALS['users'][ $id ] : null;
	}
}
class WPCPM_Student_Questions {
	public static function waiting_count( $record ) { return 0; }
	public static function render_for( $record, $mentor_id ) { return ''; }
}
class WPCPM_Mentor_Calls {
	public static function for_record( $record, $upcoming = true ) { return $GLOBALS['record_calls'][ $record ] ?? array(); }
	public static function for_student( $id, $upcoming = true ) { return isset( $GLOBALS['calls'][ $id ] ) ? $GLOBALS['calls'][ $id ] : array(); }
	public static function for_mentor( $id, $upcoming = true ) { return isset( $GLOBALS['mentor_calls'][ $id ] ) ? $GLOBALS['mentor_calls'][ $id ] : array(); }
	public static function details( $call ) { return (array) $call; }
	public static function mentor_for_student( $id ) { return isset( $GLOBALS['mentors'][ $id ] ) ? get_userdata( $GLOBALS['mentors'][ $id ] ) : null; }
	public static function format_range( $start, $end, DateTimeZone $zone ) {
		$from = ( new DateTime( '@' . (int) $start ) )->setTimezone( $zone );
		$to   = ( new DateTime( '@' . (int) $end ) )->setTimezone( $zone );
		return $from->format( 'M j, H:i' ) . ' to ' . $to->format( 'H:i' );
	}
}
class WPCPM_Group_Sessions {
	public static function for_mentor( $id ) { return isset( $GLOBALS['sessions'][ $id ] ) ? $GLOBALS['sessions'][ $id ] : array(); }
}
class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function is_published( $id ) { return ! empty( $GLOBALS['published'][ $id ] ); }
	public static function summary( $id ) { return 'No availability set.'; }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'Europe/Warsaw' ); }
}
/** The calendar's pieces, each a marker with the id the view is told by. */
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
	public static function render_mentor_calls( WP_User $mentor ): void { echo '<section class="wpcpm-calls" id="wpcpm-calls">Calls of ' . esc_html( $mentor->display_name ) . '</section>'; }
	public static function render_mentor_availability( WP_User $mentor ): void { echo '<section class="wpcpm-availability" id="wpcpm-availability">Availability editor</section>'; }
}
class WPCPM_Sign_Ins {
	const META_SIGN_IN = 'wpcpm_last_sign_in';
	const META_VISIT   = 'wpcpm_last_visit';
}
class WPCPM_Mentor_Notes {
	public static function can_add_note( $record, $mentor_id = 0 ) { return '' !== $record; }
	const AUDIENCE_MENTOR = 'mentor';
	public static function anchor( $record ) { return 'wpcpm-student-' . $record; }
	public static function focused_student() { return isset( $_GET['wpcpm_student'] ) ? (string) $_GET['wpcpm_student'] : ''; }
	public static function get_notes( $record, $audience, $with_need_help = false ) {
		$out = array();
		foreach ( $GLOBALS['notes'][ $record ] ?? array() as $date ) {
			$out[] = (object) array( 'post_date_gmt' => $date );
		}
		return $out;
	}
	public static function render( $record, $name, $mentor_id, $before = '' ) { echo '<section class="wpcpm-notes">' . $before . '<h4 class="wpcpm-notes__title">Notes</h4></section>'; }
}
class WPCPM_Institution_Record {
	public static function get( $record_id ) { return array(); }
}
class WPCPM_Manager_Booking {
	public static function url_for( $user_id ) { return ''; }
}
class WPCPM_Institutions_Index {
	public static function row( $id ) { return null; }
}
class WPCPM_Countries {
	public static function routing( $id ) { return null; }
}
class WPCPM_Test_Institutions {
	public static function is_test( $id ) { return false; }
}
class WPCPM_Two_Factor {
	public static function prompt( $user ) { echo '<!-- two-factor -->'; }
}
/** The picker's stand-in: it prints nothing for an Administrator, as the real one does. */
class WPCPM_Language {
	public static function picker( $user = null, $modifier = '' ) {
		$user = null === $user ? wp_get_current_user() : $user;
		if ( $user instanceof WP_User && ! in_array( WPCPM_Roles::CAP_MANAGE, $user->caps, true ) ) {
			echo "\n" . '<details class="wpcpm-language' . ( '' !== $modifier ? ' ' . $modifier : '' ) . '"><summary>English</summary></details>' . "\n";
		}
	}
}
/** The handbook: the guides' entries, and the Ask box on. */
class WPCPM_Handbook_Assistant {
	const SLACK_PROGRAM = 'https://example.test/slack/program';
	const ARG        = 'wpcpm_ask';
	const MAX_LENGTH = 300;
	public static function guides() {
		return array(
			'mentor' => array(
				'label' => 'Mentor guide',
				'url'   => 'https://example.test/mentor-guide/',
				'slack' => 'https://example.test/slack/mentors',
				'chat'  => 'Ask in the mentors Slack channel',
			),
		);
	}
	public static function is_available() { return true; }
	public static function user_can_ask() { return true; }
	public static function page_url() { return 'https://example.test/help/'; }
	public static function where_line() { return $GLOBALS['ask_where'] ?? ''; }
}
class WPCPM_Updates {
	public static function posts( $max = 5, $audience = '' ) { return $GLOBALS['updates']; }
}
class WPCPM_Sponsor_Event { public static function open_for( $viewer ) { return array(); } }
function get_post( $id ) { return null; }
class WPCPM_Sponsor_Event_List {
	const BACK_MENTOR = 'mentor';
	public static function shows( WP_User $viewer ): bool { return (bool) $GLOBALS['events']; }
	public static function render( $viewer, $back ) { if ( $GLOBALS['events'] && empty( $GLOBALS['silent'] ) ) { echo '<section id="wpcpm-sevents">Events</section>'; } }
}
class WPCPM_Sponsor_Tools {
	const AUDIENCE_MENTORS = 'mentors';
	public static function enabled( $audience ) { return 'mentors' === $audience; }
	public static function offers_for( $audience, $user ) { return $GLOBALS['offers']; }
	public static function render( $audience, $viewer ) { if ( $GLOBALS['offers'] && empty( $GLOBALS['silent'] ) ) { echo '<section id="wpcpm-tools">Offers</section>'; } }
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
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
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-contribution-teams.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-activity.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-flags.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';

WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $checks;
	++$checks;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
	}
}
function has( $html, $needle ) { return false !== strpos( (string) $html, $needle ); }
function keep( $name, $html, $surface = 'mentor' ) {
	if ( function_exists( 'wpcpm_layout_keep' ) ) {
		wpcpm_layout_keep( $name, $html, $surface );
	}
}

$T = 1800000000;
$D = DAY_IN_SECONDS;
$M = 'WPCPM_Mentors_Dashboard';

function person( $id, $name, $roles = array(), $caps = array() ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $name, $roles, $caps );
	return $GLOBALS['users'][ $id ];
}

function student( $id, $quiet, $record ) {
	global $T, $D;
	person( $id, 'Example Student ' . $id, array( WPCPM_Roles::ROLE_STUDENT ) );
	$GLOBALS['umeta'][ $id ] = array(
		WPCPM_Sign_Ins::META_SIGN_IN        => (string) ( $T - $quiet * $D ),
		WPCPM_Students_Sync::META_ACTIVE    => 1,
		WPCPM_Students_Sync::META_RECORD_ID => $record,
	);
	$GLOBALS['programs'][ $id ]     = array( 'program' => 'In Sensei', 'name' => 'Example Student ' . $id );
	$GLOBALS['accounts'][ $record ] = $id;
}

/**
 * The world the page is drawn in: mentor 100 with a student with no recent note and one who is quiet, a second mentor
 * 101, an Administrator 60 who mentors nobody, and a publication of availability that is not there.
 */
function world( $events = false, $offers = false ) {
	global $T, $D, $M;
	$GLOBALS['umeta']      = array();
	$GLOBALS['opts']       = array( 'wpcpm_mentor_page_id' => 5, 'date_format' => 'M j, Y' );
	$GLOBALS['users']      = array();
	$GLOBALS['programs']   = array();
	$GLOBALS['accounts']   = array();
	$GLOBALS['mentors']    = array();
	$GLOBALS['calls']      = array();
	$GLOBALS['notes']      = array();
	$GLOBALS['flash']      = array();
	$GLOBALS['filters']    = array();
	$GLOBALS['published']  = array();
	$GLOBALS['settings']   = array( 'student_flags_mode' => 'on', 'student_quiet_days' => 14 );
	$GLOBALS['uid']        = 100;
	$GLOBALS['support']    = array( 'mentor' );
	$GLOBALS['events']     = $events;
	$GLOBALS['offers']     = $offers ? array( array( 'id' => 1 ) ) : array();
	$GLOBALS['updates']    = array();
	$GLOBALS['mentor_calls'] = array();
	$GLOBALS['sessions']     = array();
	$_GET                    = array();
	$GLOBALS['opts']['permalink_structure'] = '/%postname%/';
	WPCPM_UI::leave();
	$M::forget();

	person( 100, 'Example Mentor One', array( WPCPM_Roles::ROLE_MENTOR ) );
	person( 101, 'Example Mentor Two', array( WPCPM_Roles::ROLE_MENTOR ) );
	person( 102, 'Example Mentor Three', array( WPCPM_Roles::ROLE_MENTOR ) );
	person( 60, 'Example Administrator', array( 'administrator' ), array( WPCPM_Roles::CAP_MANAGE ) );
	person( 7, 'Example Visitor', array( 'subscriber' ) );
	$GLOBALS['listed'] = array( $GLOBALS['users'][100], $GLOBALS['users'][101], $GLOBALS['users'][102] );

	student( 1, 1, 'recEXAMPLE001' );
	student( 2, 20, 'recEXAMPLE002' );
	$GLOBALS['mentors'] = array( 1 => 100, 2 => 100 );
	// By the real clock, which the Overview counts a student's last note on.
	$GLOBALS['notes']['recEXAMPLE002'] = array( gmdate( 'Y-m-d H:i:s', time() - 5 * $D ) );
	$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = array(
		array( 'record_id' => 'recEXAMPLE001', 'name' => 'Example Student One', 'end' => gmdate( 'Y-m-d', $T + 200 * $D ), 'is_past' => false ),
		array( 'record_id' => 'recEXAMPLE002', 'name' => 'Example Student Two', 'end' => '', 'is_past' => false ),
		array( 'record_id' => 'recEXAMPLE003', 'name' => 'Example Past Student', 'end' => gmdate( 'Y-m-d', $T - 90 * $D ), 'is_past' => true ),
	);
	WPCPM_Student_Flags::run_daily( $T );
}

/** The page for a reader, with the address's arguments and the pages the theme owns. */
function page( $uid, array $get = array(), array $support = array( 'mentor' ) ) {
	$GLOBALS['uid']     = $uid;
	$GLOBALS['support'] = $support;
	$GLOBALS['scripts'] = array();
	$GLOBALS['styles']  = array();
	$_GET               = $get;
	WPCPM_Mentors_Dashboard::forget();

	return WPCPM_Mentors_Dashboard::render( array() );
}

/** The menu's items, in order: label (without the badge's words) to address. */
function menu_items( $html ) {
	if ( ! preg_match( '#<nav class="wpcpm-frame__menu".*?</nav>#s', $html, $m ) ) {
		return array();
	}
	preg_match_all( '#<li><a class="wpcpm-frame__item[^"]*" href="([^"]*)"[^>]*>.*?<span class="wpcpm-frame__label">([^<]*)#s', $m[0], $all, PREG_SET_ORDER );
	$out = array();
	foreach ( $all as $one ) {
		$out[ html_entity_decode( $one[2] ) ] = html_entity_decode( $one[1] );
	}
	return $out;
}
function menu_labels( $html ) { return array_keys( menu_items( $html ) ); }
function menu_hrefs( $html ) { return menu_items( $html ); }

echo "=== The page opens the frame and draws the Overview ===\n";
world();
$out = page( 100 );
ck( 'the mentor\'s page starts with the frame', 0 === strpos( ltrim( $out ), '<div class="wpcpm-frame wpcpm-frame--mentor' ) );
ck( 'and holds the root of the Overview, the switch\'s class on it', has( $out, '<div class="wpcpm-dashboard wpcpm-mentor wpcpm-mentor--overview wpcpm-ui-on">' ) );
ck( 'one H1 while the theme owns the page', substr_count( $out, '<h1' ), 1 );
ck( 'the head names the mentor', has( $out, '<h2 class="wpcpm-head__title">Example Mentor One</h2>' ) );
ck( 'the head holds the mentor\'s photo beside the name', has( $out, '<header class="wpcpm-head wpcpm-head--photo"><span class="wpcpm-face wpcpm-face--96"' ) );
ck( 'the Overview opens on what waits', has( $out, 'Waiting for you' ) );
ck( 'no Resources column prints on the Overview', has( $out, 'wpcpm-resources' ), false );
ck( 'no triage on the Overview', array( in_array( 'wpcpm-triage', $GLOBALS['scripts'], true ), has( $out, 'wpcpm-group' ) ), array( false, false ) );
ck( 'nor the sheets of the calls and of the report form, which nothing on the Overview wears', array_values( array_intersect( array( WPCPM_Call_Calendar::STYLE, WPCPM_Student_Report_Form::STYLE ), $GLOBALS['styles'] ) ), array() );
ck( 'the page loads the forms script and its own', array( in_array( 'wpcpm-forms', $GLOBALS['scripts'], true ), in_array( 'wpcpm-mentor-dashboard', $GLOBALS['scripts'], true ) ), array( true, true ) );
keep( 'Mentor Report Card in the frame: the Overview', $out );

$out = page( 100, array(), array() );
ck( 'no H1 while the theme does not own the page', substr_count( $out, '<h1' ), 0 );
ck( 'and the frame still opens', has( $out, '<div class="wpcpm-frame wpcpm-frame--mentor' ) );

$logged_out = page( 0 );
ck( 'a visitor who is logged out is sent to log in', has( $logged_out, 'Log in to see the students assigned to you.' ) );
ck( 'under the top bar, with no menu and no account menu', array( has( $logged_out, 'wpcpm-frame__brand' ), has( $logged_out, 'wpcpm-frame__menu' ), has( $logged_out, 'wpcpm-frame__account' ) ), array( true, false, false ) );
$none = page( 7 );
ck( 'a reader who mentors nobody is told so, under the top bar with the page\'s name and Log out, and no menu', array( has( $none, 'This page is for program mentors.' ), substr_count( $none, '<h1' ), substr_count( $none, 'action=logout' ), has( $none, 'wpcpm-frame__menu' ) ), array( true, 1, 1, false ) );
require_once __DIR__ . '/stubs/frame-notice.php';
ck( 'both notices are the page\'s own box, unchanged, inside the frame of the mentor\'s page and no other', array(
	wpcpm_test_frame_notice( function ( array $pages ) { return page( 7, array(), $pages ); }, 'mentor', 'Mentor Report Card', 'This page is for program mentors.', true ),
	wpcpm_test_frame_notice( function ( array $pages ) { return page( 0, array(), $pages ); }, 'mentor', 'Mentor Report Card', 'Log in to see the students assigned to you.', false ),
), array( array(), array() ) );

echo "\n=== The menu ===\n";
world( true, true );
$GLOBALS['updates'] = array( (object) array( 'ID' => 9, 'url' => 'https://example.test/updates/newest/' ) );
$out                = page( 100 );
ck(
	'the labels in order, for a mentor with an event and an offer',
	menu_labels( $out ),
	array( 'Overview', 'My students', 'Calls', 'Availability', 'Events', 'Program updates', 'Tools and resources', 'Mentor guide', 'Ask in the mentors Slack channel', 'Join the WordPress Slack' )
);
ck( 'Availability is named exactly that, which the calendar\'s editor sentence points to', in_array( 'Availability', menu_labels( $out ), true ) );
ck( 'the Ask box is in the menu, under Help', has( $out, 'class="wpcpm-frame__ask"' ) && strpos( $out, 'wpcpm-frame__ask"' ) > strpos( $out, 'wpcpm-frame-menu-help' ) );
$GLOBALS['ask_where'] = 'Example line on where a question goes.';
$asked                = page( 100 );
unset( $GLOBALS['ask_where'] );
ck( 'where a question goes is said above the Ask box, tied to it, and hidden with it where the menu is a strip of icons', array(
	has( $asked, '<p class="wpcpm-frame__ask-note" id="wpcpm-frame-ask-note">Example line on where a question goes.</p><form class="wpcpm-frame__ask"' ),
	has( $asked, 'aria-describedby="wpcpm-frame-ask-note"' ),
	preg_match_all( '/\.wpcpm-frame__ask,\s+[^{}]*\.wpcpm-frame__ask-note \{ display: none; \}/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/dashboard-frame.css' ) ),
), array( true, true, 2 ) );
ck( 'the Ask box sends the mentor\'s guide along', has( $out, 'name="wpcpm_ask_for" value="mentor"' ) );
$hrefs = menu_hrefs( $out );
ck( 'the Overview goes to the bare page', $hrefs['Overview'], 'https://example.test/mentor/' );
ck( 'each view goes to its own address', array( $hrefs['My students'], $hrefs['Calls'], $hrefs['Availability'], $hrefs['Events'], $hrefs['Tools and resources'] ), array(
	'https://example.test/mentor/?wpcpm_view=students',
	'https://example.test/mentor/?wpcpm_view=calls',
	'https://example.test/mentor/?wpcpm_view=availability',
	'https://example.test/mentor/?wpcpm_view=events',
	'https://example.test/mentor/?wpcpm_view=tools',
) );
ck( 'Program updates opens the newest update', $hrefs['Program updates'], 'https://example.test/updates/newest/' );
ck( 'the Mentor guide goes to the guide', $hrefs['Mentor guide'], 'https://example.test/mentor-guide/' );
ck( 'the Slack link goes to the channel, as the guide has it', $hrefs['Ask in the mentors Slack channel'], 'https://example.test/slack/mentors' );
ck( 'and the line under it to the steps for joining Slack', $hrefs['Join the WordPress Slack'] ?? null, 'https://example.test/faq/#join-slack' );
ck( 'the Overview is the current item', has( $out, 'wpcpm-frame__item is-current' ) || has( $out, 'aria-current="page"' ) );
$sum = $M::waiting_by_view( $GLOBALS['users'][100], $GLOBALS['users'][100], false )['overview'];
ck( 'the Overview carries the sum of what waits, in words', array( $sum > 0, has( $out, '>' . WPCPM_Report_Card_Frame::badge( $sum ) . '<' ) ), array( true, true ) );

world();
$out = page( 100 );
ck( 'with no event, no offer and no update the labels shrink to match', menu_labels( $out ), array( 'Overview', 'My students', 'Calls', 'Availability', 'Tools and resources', 'Mentor guide', 'Ask in the mentors Slack channel', 'Join the WordPress Slack' ) );

echo "\n=== The badges ===\n";
$counts = $M::waiting_by_view( $GLOBALS['users'][100], $GLOBALS['users'][100], false );
$args   = $M::menu_args( 'overview', $GLOBALS['users'][100] );
$items  = $args['groups'][0]['items'];
$by     = array();
foreach ( $items as $item ) {
	$by[ $item['label'] ] = $item['badge'];
}
ck( 'the Overview\'s badge is the sum of the others', $by['Overview'], WPCPM_Report_Card_Frame::badge( (int) array_sum( array_diff_key( $counts, array( 'overview' => 1 ) ) ) ) );
ck( 'and each view carries its own count', array( $by['My students'], $by['Calls'], $by['Availability'] ), array(
	WPCPM_Report_Card_Frame::badge( (int) ( $counts['students'] ?? 0 ) ),
	WPCPM_Report_Card_Frame::badge( (int) ( $counts['calls'] ?? 0 ) ),
	WPCPM_Report_Card_Frame::badge( (int) ( $counts['availability'] ?? 0 ) ),
) );
$note = new ReflectionMethod( 'WPCPM_Dashboards', 'viewing_note' );
$note->setAccessible( true );
ck( 'the compact control\'s screen-reader sentence is chosen by the field: a mentor, a student, else the Institution\'s', array( $note->invoke( null, 'wpcpm_mentor' ), $note->invoke( null, 'wpcpm_student_view' ), $note->invoke( null, 'wpcpm_institution' ) ), array( 'Only Administrators see this control. Choosing a mentor opens their page.', 'Only Administrators see this control. Choosing a student opens their page.', 'Only Administrators see this control. Choosing an institution opens its page.' ) );
ck( 'every view\'s count is drawn in the red tone', array_values( array_unique( array_column( array_slice( $items, 0, 4 ), 'tone' ) ) ), array( 'red' ) );
ck( 'the page is the mentor\'s and the label the card\'s full name', array( $args['page'], $args['label'], $args['audience'] ), array( 'mentor', 'Mentor Report Card', 'mentor' ) );
ck( 'a view is current only when it is asked for', array_column( $items, 'current', 'label' ), array( 'Overview' => true, 'My students' => false, 'Calls' => false, 'Availability' => false, 'Tools and resources' => false ) );

echo "\n=== A view each ===\n";
world( true, true );
$students = page( 100, array( 'wpcpm_view' => 'students' ) );
ck( 'My students holds the groups and loads the triage', array( has( $students, 'wpcpm-group' ), in_array( 'wpcpm-triage', $GLOBALS['scripts'], true ), isset( $GLOBALS['localized']['wpcpm-triage'] ) ), array( true, true, true ) );
ck( 'and asks for the report form\'s own sheet, which dresses a student\'s report on it, and not for the calendar\'s', array_values( array_intersect( array( WPCPM_Call_Calendar::STYLE, WPCPM_Student_Report_Form::STYLE ), $GLOBALS['styles'] ) ), array( WPCPM_Student_Report_Form::STYLE ) );
ck( 'its root names the view', has( $students, 'wpcpm-mentor wpcpm-mentor--students' ) );
ck( 'its head says what it holds', has( $students, '<h2 class="wpcpm-head__title">My students</h2>' ) && has( $students, 'Current and past students, with the notes on each.' ) );
ck( 'Currently mentoring and Past students print, with Expand all and Collapse all', array( has( $students, 'Currently mentoring' ), has( $students, 'Past students' ), has( $students, 'Expand all' ), has( $students, 'Collapse all' ) ), array( true, true, true, true ) );
ck( 'the My students menu item is the current one', 1 === preg_match( '#wpcpm-frame__item is-current" href="[^"]*wpcpm_view=students" aria-current="page"#', $students ) );
ck( 'no calls, no availability and no Resources column here', array( has( $students, 'id="wpcpm-calls"' ), has( $students, 'id="wpcpm-availability"' ), has( $students, 'wpcpm-resources' ) ), array( false, false, false ) );
// Gate B, 17 Dec retake: an open row's Report form is the parts' inner fold (a 44px head, the old summary was 20px),
// the fetch hook on the fold and on its body as the Institution student view draws it (Task 16); the script reads only
// the hook (dashboard.js, reports()).
ck( 'an open row\'s Report form is the parts\' inner fold with the fetch hook on it', array(
	preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" data-wpcpm-report="rec[^"]+"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Report form</span></span><span class="wpcpm-ui-fold__chev"#', $students ),
	substr_count( $students, '<div class="wpcpm-report__body" data-wpcpm-report-body>' ),
	substr_count( $students, 'data-wpcpm-report=' ),
	has( $students, 'wpcpm-report__toggle' ),
	has( $students, 'This one needs JavaScript: the report is fetched when you open it' ),
), array( 2, 2, 2, false, true ) );
keep( 'Mentor Report Card in the frame: My students', $students );


// The concepts' Step column, the student's steps as dots, once the site keeps the record: each row reads its student's
// report, a local read then, and before the switch it would be one Airtable request a student, so the column waits.
$GLOBALS['site']       = true;
$GLOBALS['step_asks']  = array();
$GLOBALS['step_reads'] = array();
$GLOBALS['steps']      = array( 1 => array( 'names' => array( 'Onboarding', 'Project', 'Wrap-up', 'Graduate' ), 'current' => 1, 'next' => 'Example contribution' ) );
$with_steps            = page( 100, array( 'wpcpm_view' => 'students' ) );
ck( 'with the site keeping the record the head names Step between Team and Hours', 1 === preg_match( '#<div class="wpcpm-roster__head wpcpm-roster__head--steps" aria-hidden="true"><span>Student</span><span>Team</span><span>Step</span><span>Hours</span>#', $with_steps ) );
ck( 'each row is a shared fold with the dots after Team, and a student with no steps an empty cell',
	array( substr_count( $with_steps, '<summary class="wpcpm-mentee__summary wpcpm-ui-fold__head">' ) >= 2, 1 === preg_match( '#<span class="wpcpm-roster__label">Team</span>.*?</span></span><span class="wpcpm-roster__cell"><span class="wpcpm-roster__label">Step</span><span class="wpcpm-roster__value">' . preg_quote( WPCPM_Report_Card_Frame::steps( array( 'Onboarding', 'Project', 'Wrap-up', 'Graduate' ), 1 ), '#' ) . '#s', $with_steps ), has( $with_steps, '<span class="wpcpm-roster__cell" data-wpcpm-empty><span class="wpcpm-roster__label">Step</span>' ) ),
	array( true, true, true ) );
ck( 'the steps are asked of each student with an account', array_keys( $GLOBALS['step_asks'] ), array( 1, 2 ) );
// On a phone the row holds the name, the call and Add a note: the row's other facts are in the opened card, and the step,
// which the card's table did not hold, has a row there that only a phone draws.
preg_match_all( '#<tr role="row" class="wpcpm-mentee__fact">((?:(?!</tr>).)*>Step</th>.*?)</tr>#s', $with_steps, $card_steps );
ck( 'the opened card holds the step for a phone, after Program, for the student who has one',
	array( count( $card_steps[1] ), has( $card_steps[1][0] ?? '', WPCPM_Report_Card_Frame::steps( array( 'Onboarding', 'Project', 'Wrap-up', 'Graduate' ), 1 ) ), 1 === preg_match( '#data-label="Program">.*?</tr><tr role="row" class="wpcpm-mentee__fact"><th[^>]*>Step<#s', $with_steps ) ),
	array( 1, true, true ) );
ck( 'the step is read once a student for both places', $GLOBALS['step_reads'], array( 1, 2 ) );
ck( 'the call\'s cell says what it is, for the sheet, and no other cell does', array( substr_count( $with_steps, 'class="wpcpm-roster__cell wpcpm-roster__cell--call"><span class="wpcpm-roster__label">Last call<' ) >= 2, substr_count( $with_steps, 'wpcpm-roster__cell--call' ) === preg_match_all( '#wpcpm-roster__cell--call"><span class="wpcpm-roster__label">(?:Next|Last) call<#', $with_steps ) ), array( true, true ) );
keep( 'Mentor Report Card in the frame: My students with the Step column', $with_steps );
$GLOBALS['site']      = false;
$GLOBALS['step_asks'] = array();
$no_steps             = page( 100, array( 'wpcpm_view' => 'students' ) );
ck( 'before the switch: no Step column, no steps template, and no report read for it', array( has( $no_steps, '<span>Step</span>' ), has( $no_steps, 'wpcpm-mentee__summary--steps' ), $GLOBALS['step_asks'] ), array( false, false, array() ) );

$calls = page( 100, array( 'wpcpm_view' => 'calls' ) );
ck( 'Calls draws the calls and not the editor', array( has( $calls, 'id="wpcpm-calls"' ), has( $calls, 'id="wpcpm-availability"' ) ), array( true, false ) );
ck( 'its head says what it holds', has( $calls, 'Upcoming calls and group sessions, and the planner for new sessions.' ) );
ck( 'and no triage loads', array( in_array( 'wpcpm-triage', $GLOBALS['scripts'], true ), has( $calls, 'wpcpm-group' ) ), array( false, false ) );
keep( 'Mentor Report Card in the frame: Calls', $calls );

$availability = page( 100, array( 'wpcpm_view' => 'availability' ) );
ck( 'Availability draws the editor and not the calls', array( has( $availability, 'id="wpcpm-availability"' ), has( $availability, 'id="wpcpm-calls"' ) ), array( true, false ) );
ck( 'its head says what it holds', array( has( $availability, '>The hours students can pick for a call, and your days away.<' ), has( $availability, 'the mentor&#039;s days away' ) ), array( true, false ) );
$GLOBALS['places_card'] = true;
ck( 'with the card Students you can take on the page, its head names that too', has( page( 100, array( 'wpcpm_view' => 'availability' ) ), '>The hours students can pick for a call, your days away, and how many students you can take.<' ) );
$GLOBALS['places_card'] = false;
keep( 'Mentor Report Card in the frame: Availability', $availability );

$events_page = page( 100, array( 'wpcpm_view' => 'events' ) );
ck( 'Events draws the events and its head', array( has( $events_page, 'id="wpcpm-sevents"' ), has( $events_page, 'Events the program&#039;s sponsors host for mentors.' ) ), array( true, true ) );
keep( 'Mentor Report Card in the frame: Events', $events_page );

$tools = page( 100, array( 'wpcpm_view' => 'tools' ) );
ck( 'Tools and resources, at the address the Tools view had, draws its head, the free tools, the offers and the mentor\'s links', array( has( $tools, '<h2 class="wpcpm-head__title">Tools and resources</h2>' ), has( $tools, 'Pick a tool and start making something.' ), has( $tools, '>Slack</h3>' ), has( $tools, '>Guides and answers</h3>' ), has( $tools, '>Free tools from WordPress.org</h3>' ), 1 === preg_match( '#id="wpcpm-tools"[^>]*>From our sponsors</h3><#', $tools ) ), array( true, true, true, true, true, true ) );
keep( 'Mentor Report Card in the frame: Tools and resources', $tools );

$unknown = page( 100, array( 'wpcpm_view' => 'nonsense' ) );
ck( 'a view nobody knows draws the Overview', has( $unknown, 'wpcpm-mentor--overview' ) );

world();
$no_tools = page( 100, array( 'wpcpm_view' => 'tools' ) );
ck( 'with no offer and none claimed the page is the mentor\'s all the same, with no Tools group', array( has( $no_tools, 'wpcpm-mentor--tools' ), has( $no_tools, '>Guides and answers</h3>' ), has( $no_tools, '>Tools</h3>' ) ), array( true, true, false ) );
$no_events = page( 100, array( 'wpcpm_view' => 'events' ) );
ck( 'a view the mentor may not open draws the Overview', has( $no_events, 'wpcpm-mentor--overview' ) );

world( true, true );
$old_student = page( 100, array( 'wpcpm_student' => 'recEXAMPLE001' ) );
ck( 'an old student link opens My students', has( $old_student, 'wpcpm-mentor--students' ) );
$old_month = page( 100, array( 'wpcpm_month' => '2027-01' ) );
ck( 'an old calendar link opens Calls', has( $old_month, 'wpcpm-mentor--calls' ) );

world( true, false );
$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = array();
$empty_students = page( 100, array( 'wpcpm_view' => 'students' ) );
ck( 'a mentor with no students is told so on My students', has( $empty_students, 'No students are assigned to you right now.' ) );

echo "\n=== A view that prints nothing ===\n";
world( true, true );
$GLOBALS['silent'] = true;
$quiet_page        = page( 100, array( 'wpcpm_view' => 'events' ) );
$GLOBALS['silent'] = false;
ck( 'the sentence for an empty view is the existing one, in a quiet line under the head', has( $quiet_page, '<p class="wpcpm-overview__quiet">Nothing to show here yet.</p>' ) );
ck( 'and the head is still drawn', has( $quiet_page, '<h2 class="wpcpm-head__title">Events</h2>' ) );
$full = page( 100, array( 'wpcpm_view' => 'events' ) );
ck( 'a view that prints says no such thing', has( $full, 'Nothing to show here yet.' ), false );

echo "\n=== An Administrator viewing a mentor ===\n";
world( true, true );
$out    = page( 60, array( 'wpcpm_mentor' => '100' ) );
$labels = menu_labels( $out );
ck( 'no Events in the menu, and Tools and resources in it', array( in_array( 'Events', $labels, true ), in_array( 'Tools and resources', $labels, true ) ), array( false, true ) );
ck( 'the labels are the views of the card', array_slice( $labels, 0, 4 ), array( 'Overview', 'My students', 'Calls', 'Availability' ) );
$hrefs = menu_hrefs( $out );
ck( 'every view address holds wpcpm_mentor=100', array( has( $hrefs['Overview'], 'wpcpm_mentor=100' ), has( $hrefs['My students'], 'wpcpm_mentor=100' ), has( $hrefs['Calls'], 'wpcpm_mentor=100' ), has( $hrefs['Availability'], 'wpcpm_mentor=100' ) ), array( true, true, true, true ) );
ck( 'the switcher sits in the head\'s first row, after the title', false !== strpos( $out, 'wpcpm-mentor-switcher' ) && strpos( $out, '<header class="wpcpm-head' ) < strpos( $out, 'wpcpm-mentor-switcher' ) && strpos( $out, 'wpcpm-mentor-switcher' ) > (int) strpos( $out, '<h2 class="wpcpm-head__title"' ) );
ck( 'the switcher names the mentor chosen', has( $out, 'value="100" selected=\'selected\'' ) || has( $out, "value=\"100\" selected='selected'" ) );
$GLOBALS['updates'] = array( (object) array( 'ID' => 9, 'url' => 'https://example.test/updates/newest/' ) );
$out                = page( 60, array( 'wpcpm_mentor' => '100' ) );
ck( 'Program updates keeps the mentor an Administrator looks at', menu_hrefs( $out )['Program updates'], 'https://example.test/updates/newest/?wpcpm_mentor=100' );
$theirs = page( 60, array( 'wpcpm_mentor' => '100', 'wpcpm_view' => 'availability' ) );
ck( 'an Administrator\'s Availability speaks of the mentor\'s days away, and never of theirs', array( has( $theirs, '>The hours students can pick for a call, and the mentor&#039;s days away.<' ), has( $theirs, 'your days away' ) ), array( true, false ) );
$tools = page( 60, array( 'wpcpm_mentor' => '100', 'wpcpm_view' => 'tools' ) );
ck( 'an Administrator gets the mentor\'s rows of Tools and resources, the update keeping the mentor, with no offer and no code', array( has( $tools, 'wpcpm-mentor--tools' ), 2 === substr_count( $tools, 'https://example.test/mentor-guide/' ), 2 === substr_count( $tools, 'https://example.test/updates/newest/?wpcpm_mentor=100' ), has( $tools, 'id="wpcpm-tools"' ) ), array( true, true, true, false ) );
$tool_of = page( 60, array( 'wpcpm_mentor' => '100', 'wpcpm_view' => 'tools', 'wpcpm_tool' => 'playground' ) );
ck( 'the link to a tool\'s page and its way back keep the mentor too', array( 1 === preg_match( '#<h3[^>]*><a href="[^"]*wpcpm_mentor=100[^"]*wpcpm_tool=playground|<h3[^>]*><a href="[^"]*wpcpm_tool=playground[^"]*wpcpm_mentor=100#', $tools ), 1 === preg_match( '#<p class="wpcpm-ui-back"><a href="[^"]*wpcpm_mentor=100[^"]*"#', $tool_of ) ), array( true, true ) );
// This site publishes the Mentor guide, which draws in the card's frame: its link keeps whose card it is, as the updates' does.
$GLOBALS['site_pages']['mentor-guide']      = new WP_Post();
$GLOBALS['site_pages']['mentor-guide']->url = 'https://example.test/mentor-guide/';
$kept_guide = menu_hrefs( page( 60, array( 'wpcpm_mentor' => '100' ) ) );
ck( 'and Mentor guide under Help keeps the mentor too, the Slack link does not', array( $kept_guide['Mentor guide'], $kept_guide['Ask in the mentors Slack channel'] ), array( 'https://example.test/mentor-guide/?wpcpm_mentor=100', 'https://example.test/slack/mentors' ) );
ck( 'on the mentor\'s own card it is the bare guide', menu_hrefs( page( 100 ) )['Mentor guide'], 'https://example.test/mentor-guide/' );
unset( $GLOBALS['site_pages'] );
ck( 'an Administrator asking for My students keeps the mentor in the switcher\'s hidden field', has( page( 60, array( 'wpcpm_mentor' => '100', 'wpcpm_view' => 'students' ) ), 'name="wpcpm_view" value="students"' ) );
ck( 'the head names the mentor and never says "you"', has( $out, '<h2 class="wpcpm-head__title">Example Mentor One</h2>' ) && ! has( $out, ' you ' ) );

echo "\n=== Where the language picker prints ===\n";
world();
$owned = page( 100, array(), array( 'mentor' ) );
ck( 'owned: one picker', substr_count( $owned, '<details class="wpcpm-language' ), 1 );
ck( 'owned: it is in the top bar, between Homepage and the account, and the account menu holds Log out alone', 1 === preg_match( '#class="wpcpm-frame__home"[^>]*>Homepage</a>\s*<details class="wpcpm-language wpcpm-language--menu">.*?</details>\s*<details class="wpcpm-frame__account">.*?<div class="wpcpm-frame__account-menu"><a [^>]*>Log out</a></div>#s', $owned ) );
$bare = page( 100, array(), array() );
ck( 'not owned: one picker', substr_count( $bare, 'wpcpm-language' ), 1 );
ck( 'not owned: it is inside the root, before the head', strpos( $bare, 'wpcpm-mentor--overview' ) < strpos( $bare, 'wpcpm-language' ) && strpos( $bare, 'wpcpm-language' ) < strpos( $bare, '<header class="wpcpm-head' ) );
$admin_owned = page( 60, array( 'wpcpm_mentor' => '100' ), array( 'mentor' ) );
$admin_bare  = page( 60, array( 'wpcpm_mentor' => '100' ), array() );
ck( 'an Administrator gets none, owned or not', array( substr_count( $admin_owned, 'wpcpm-language' ), substr_count( $admin_bare, 'wpcpm-language' ) ), array( 0, 0 ) );
$students_owned = page( 100, array( 'wpcpm_view' => 'students' ), array( 'mentor' ) );
ck( 'one picker on every view', substr_count( $students_owned, '<details class="wpcpm-language' ), 1 );

echo "\n=== The choice state ===\n";
world();
$choice = page( 60 );
ck( 'an Administrator with nobody named is asked to choose', array( has( $choice, 'Choose a mentor' ), has( $choice, 'Pick the mentor whose page you want to see. Only Administrators see this.' ) ), array( true, true ) );
ck( 'no student list and no calls are drawn', array( has( $choice, 'wpcpm-group' ), has( $choice, 'id="wpcpm-calls"' ) ), array( false, false ) );
ck( 'the switcher is the choice, with no mentor chosen: only its blank option is selected', array( has( $choice, 'wpcpm-mentor-switcher' ), substr_count( $choice, "selected='selected'" ) ), array( true, 1 ) );
ck( 'the switcher is asked for a blank option, "Choose a mentor"', 1 === substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php' ), "'blank'   => __( 'Choose a mentor', 'wpcredits-program-manager' )," ) );
ck( 'the choice keeps the view the address asked for, so a pick opens that view', has( page( 60, array( 'wpcpm_view' => 'students' ) ), 'name="wpcpm_view" value="students"' ), true );
ck( 'the menu holds Overview, Program updates and Help only', menu_labels( $choice ), array( 'Overview', 'Mentor guide', 'Ask in the mentors Slack channel', 'Join the WordPress Slack' ) );
ck( 'one H1 while owned', substr_count( $choice, '<h1' ), 1 );
ck( 'the choice root is the Overview\'s', has( $choice, 'wpcpm-mentor wpcpm-mentor--overview' ) );
ck( 'no mentor is on the head', has( $choice, '<h2 class="wpcpm-head__title">Example Mentor' ), false );

// The choice and the viewing control are the Institution Dashboard's compact control: one small box, the blank
// option chosen while nobody is named, the note for screen readers, and no visible note beside the box.
ck( 'the choice is the compact control, its blank option chosen', array( has( $choice, '<form class="wpcpm-ui-viewing"' ), has( $choice, '<option value="" data-wpcpm-blank selected=\'selected\'>Choose a mentor</option>' ), has( $choice, 'wpcpm-dashboard__switcher-note' ) ), array( true, true, false ) );
ck( 'its note says what a pick does, for screen readers', has( $choice, '<span class="screen-reader-text" id="wpcpm-mentor-switcher-note">Only Administrators see this control. Choosing a mentor opens their page.</span>' ) );
ck( 'an Administrator viewing a mentor gets the same control, the mentor chosen and no blank option', array( has( $admin_owned, '<form class="wpcpm-ui-viewing"' ), has( $admin_owned, 'data-wpcpm-blank' ), has( $admin_owned, "<option value=\"100\" selected='selected'>" ) ), array( true, false, true ) );
keep( 'Mentor Report Card in the frame: the choice', $choice );
keep( 'Mentor Report Card in the frame: an Administrator viewing the Overview', $admin_owned );
keep( 'Mentor Report Card in the frame: an Administrator viewing My students', page( 60, array( 'wpcpm_mentor' => '100', 'wpcpm_view' => 'students' ), array( 'mentor' ) ) );

$choice_view = page( 60, array( 'wpcpm_view' => 'students' ) );
ck( 'asking for a view with nobody named is still the choice', has( $choice_view, 'Choose a mentor' ) );

world();
$GLOBALS['listed'] = array( $GLOBALS['users'][100] );
$one               = page( 60 );
ck( 'with one mentor to open, that mentor\'s Overview opens', array( has( $one, '<h2 class="wpcpm-head__title">Example Mentor One</h2>' ), has( $one, 'Choose a mentor' ) ), array( true, false ) );

world();
$GLOBALS['umeta'][60][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recEXAMPLEADMIN';
$GLOBALS['listed'] = array( $GLOBALS['users'][100], $GLOBALS['users'][101], $GLOBALS['users'][60] );
$own               = page( 60 );
ck( 'an Administrator who is a mentor gets their own page', array( has( $own, 'Choose a mentor' ), has( $own, '<h2 class="wpcpm-head__title">Example Administrator</h2>' ) ), array( false, true ) );

echo "\n=== The guide's and the updates' menus ===\n";
world();
$GLOBALS['updates'] = array( (object) array( 'ID' => 9, 'url' => 'https://example.test/updates/newest/' ) );
$GLOBALS['uid']     = 100;
$guide              = $M::menu_args( 'guide' );
ck( 'the guide\'s frame page is mentor-guide', $guide['page'], 'mentor-guide' );
$current = array();
foreach ( array_merge( $guide['groups'][0]['items'], $guide['help'] ) as $item ) {
	if ( $item['current'] ) {
		$current[] = $item['label'];
	}
}
ck( 'and the Mentor guide is the current item, the only one', $current, array( 'Mentor guide' ) );
$upd_args = $M::menu_args( 'updates' );
$current = array();
foreach ( array_merge( $upd_args['groups'][0]['items'], $upd_args['help'] ) as $item ) {
	if ( $item['current'] ) {
		$current[] = $item['label'];
	}
}
ck( 'the updates\' frame page is mentor-updates, with Program updates current', array( $upd_args['page'], $current ), array( 'mentor-updates', array( 'Program updates' ) ) );
ck( 'the menu of the reader\'s own page, with no mentor given, lists the same views', array_column( $guide['groups'][0]['items'], 'label' ), array( 'Overview', 'My students', 'Calls', 'Availability', 'Program updates', 'Tools and resources' ) );
$GLOBALS['uid'] = 60;
$_GET           = array();
$chosen         = $M::menu_args( 'guide' );
ck( 'an Administrator who would be asked to choose has the Overview, the updates and Help in the guide\'s menu', array_column( $chosen['groups'][0]['items'], 'label' ), array( 'Overview', 'Program updates' ) );

echo "\n=== The long fixture ===\n";
world( true, true );
$GLOBALS['users'][100]->display_name = 'Examplementorwithaveryveryverylongnamexy';
$GLOBALS['users'][100]->user_email   = 'averyveryveryverylongmailboxname1234@example.org';
$long = array();
for ( $i = 1; $i <= 19; $i++ ) {
	$long[] = array(
		'record_id' => 'recLONG' . $i,
		'name'      => 'Examplestudentwithaveryveryverylongnamex',
		'email'     => 'averyveryveryverylongmailboxname1234@example.org',
		'username'  => 'example-student',
		'institution' => 'Example University',
		'team'      => 'Example Core, Example Training',
		'status'    => 0 === $i % 3 ? 'Pending graduation' : ( 0 === $i % 2 ? 'Developer Track' : 'In Sensei' ),
		'hours'     => (string) ( $i * 7 ),
		'end'       => gmdate( 'Y-m-d', $T + ( 10 + $i ) * $D ),
		'is_past'   => $i > 13,
	);
}
for ( $i = 1; $i <= 4; $i++ ) {
	$GLOBALS['record_calls'][ 'recLONG' . $i ] = array( array( 'start' => time() + $i * $D ) );
}
$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = $long;
$long_overview = page( 100 );
$long_students = page( 100, array( 'wpcpm_view' => 'students' ) );
ck( 'the long name breaks in the head and the 19 students are listed', array( has( $long_overview, 'Examplementorwithaveryveryverylongnamexy' ), substr_count( $long_students, '<article class="wpcpm-mentee wpcpm-ui-item"' ) ), array( true, 19 ) );
keep( 'Mentor Report Card in the frame: the Overview, long fixture', $long_overview );
keep( 'Mentor Report Card in the frame: My students, long fixture', $long_students );

$focused_roster = page( 100, array( 'wpcpm_view' => 'students', 'wpcpm_student' => 'recLONG1' ) );
ck( 'the long focused row opens its original detail', 1 === preg_match( '#id="wpcpm-student-recLONG1"><details class="wpcpm-mentee__disclosure wpcpm-ui-fold[^"]*" open>#', $focused_roster ) );
keep( 'Mentor roster: long rows, focused detail', $focused_roster );

echo "\n=== The page's source ===\n";
$src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php' );
ck( 'the title is the card\'s full name', $M::title(), 'Mentor Report Card' );
ck( 'no em or en dash in the class', preg_match( '/\x{2013}|\x{2014}/u', $src ), 0 );
// My students' table in the frame: a date kept whole never runs past its column, and a name takes its column (the
// theme's roster holds a name at 160px, or a fixed 150px under 1180px).
$roster_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/triage.css' );
ck( 'on a phone the sheet leaves the call alone of the row\'s facts, and a row of the card that holds one of them is a phone\'s', array(
	1 === preg_match( '/@container wpcpm-main \( max-width: 479\.98px \) \{[^@]*:is\( \.wpcpm-roster__school, \.wpcpm-roster__cell:not\( \.wpcpm-roster__cell--call \) \) \{\s*display: none;/', $roster_css ),
	// As heavy as it is: parts.css lays a narrow table's rows out again up to 800px (`.wpcpm-ui-table tr`).
	1 === preg_match( '/@container wpcpm-main \( min-width: 480px \) \{\s*\.wpcpm-ui-table\.wpcpm-ui-table tr\.wpcpm-mentee__fact \{\s*display: none;\s*\}\s*\}/', $roster_css ),
), array( true, true ) );
ck( 'the table keeps Team at 96px, Last call at 120px, Ends at 84px and the action at 88px at least', false !== strpos( $roster_css, 'minmax( 96px, 1fr ) minmax( 0, 1.3fr ) minmax( 120px, 1.2fr ) minmax( 84px, 0.9fr ) minmax( 88px, 1fr )' ), true );
// triage.css is enqueued while the view renders, so WordPress prints it in the footer, after dashboard-frame.css: a
// tie on the group's margin goes to triage.css there, so the room under the head is set here with more weight.
$under_head = preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor > \.wpcpm-head \+ \.wpcpm-group \{\s*margin-block-start: 28px;\s*\}/', $roster_css )
	&& preg_match( '/@media \( max-width: 782px \) \{\s*\.wpcpm-frame--mentor \.wpcpm-mentor > \.wpcpm-head \+ \.wpcpm-group \{\s*margin-block-start: 24px;\s*\}\s*\}/', $roster_css );
ck( 'the first group stands 28px under the head (24px at 782px or less), whatever order the sheets print in', (bool) $under_head, true );
// The theme zeroes a fold title's padding at the same weight and later, so the Past students row takes its 24px
// indent on the summary, and the title in it is set to none with more weight on every page.
ck( 'the Past students row is indented 24px on its summary, its title adding none', array(
	(bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-group__summary \{[^}]*padding: 16px 24px;/', $roster_css ),
	(bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-group__summary \.wpcpm-group__title \{\s*padding: 0;\s*\}/', $roster_css ),
), array( true, true ) );
preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee__name \{([^}]*)\}/', $roster_css, $roster_name );
ck( 'a name in the table drops the theme\'s fixed width and minimum and wraps', array( has( $roster_name[1] ?? '', 'min-width: 0;' ), has( $roster_name[1] ?? '', 'width: auto;' ), has( $roster_name[1] ?? '', 'overflow-wrap: break-word;' ) ), array( true, true, true ) );
preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee \{([^}]*)\}/', $roster_css, $roster_row );
preg_match_all( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee__summary \{([^}]*)\}/', $roster_css, $roster_rules );
$roster_summary = array( '', implode( "\n", $roster_rules[1] ) );
ck( 'a row drops the theme\'s inset box (its padding, border, radius, margin and surface), so its cells line up with the head row', array( has( $roster_row[1] ?? '', 'padding: 0;' ), has( $roster_summary[1] ?? '', 'background: transparent;' ), has( $roster_summary[1] ?? '', 'border: 0;' ), has( $roster_summary[1] ?? '', 'border-radius: 0;' ), has( $roster_summary[1] ?? '', 'margin: 0;' ), has( $roster_summary[1] ?? '', 'border-top: 1px solid var( --wpcpm-f-line );' ) ), array( true, true, true, true, true, true ) );
// Gate B, 18 Dec: on the parts a row's Add a note is the quiet row action, so it drops the quiet button's side padding and
// its words line up with the row's text (the parts' design 2.1); the old 32px look and the phone's full-width button
// select only the secondary button the row keeps off the parts (Codex rvgb12: the padding had no check).
ck( 'on the parts the row\'s quiet Add a note has no side padding; the old small and full-width looks hold only for the secondary', array(
	(bool) preg_match( '/\.wpcpm-frame--mentor\.wpcpm-ui-on \.wpcpm-mentor \.wpcpm-roster__action \.wpcpm-btn--quiet \{\s*padding-left: 0;\s*padding-right: 0;\s*\}/', $roster_css ),
	preg_match_all( '/\.wpcpm-roster__action \.wpcpm-btn \{/', $roster_css ),
	preg_match_all( '/\.wpcpm-roster__action \.wpcpm-btn--secondary \{/', $roster_css ),
), array( true, 0, 3 ) );
// 1 January 2027: Add a note stands beside its row's fold, not in the summary (WCAG 4.1.2), and is drawn where the facts
// end: an empty box there holds its words unseen, so the row keeps its room, and the link is laid on that box. A browser
// that cannot lay one thing on another gives it a line of its own under the facts.
// Where it is drawn, both ways, is measured in test-ui-layout.
$note_act  = '\.wpcpm-frame--mentor\.wpcpm-ui-on \.wpcpm-mentor--students \.wpcpm-roster__action';
$note_room = '\.wpcpm-frame--mentor\.wpcpm-ui-on \.wpcpm-mentor--students \.wpcpm-roster__room';
ck( 'the row\'s Add a note is laid on the box that keeps its room in the facts, and on a line under them where that cannot be done', array(
	(bool) preg_match( '/' . $note_act . ' \{[^}]*inset: anchor\( --wpcpm-note top \) auto auto anchor\( --wpcpm-note left \);\s*margin: 0;[^}]*position: absolute;/', $roster_css ),
	(bool) preg_match( '/' . $note_room . ' \{\s*anchor-name: --wpcpm-note;\s*font: 600 14px\/20px[^}]*visibility: hidden;[^}]*white-space: nowrap;/', $roster_css ),
	(bool) preg_match( '/' . $note_room . '\[data-words\]::before \{\s*content: attr\( data-words \);\s*display: block;\s*padding-block: 10px;\s*\}/', $roster_css ),
	(bool) preg_match( '/\.wpcpm-mentee \{\s*anchor-scope: --wpcpm-note;\s*position: relative;\s*\}/', $roster_css ),
	(bool) preg_match( '/@supports not \( anchor-scope: --wpcpm-note \) \{\s*' . $note_room . ' \{\s*display: none;\s*\}\s*' . $note_act . ' \{\s*inset: auto;\s*margin-block-start: -10px;\s*margin-inline-start: 80px;\s*position: relative;/', $roster_css ),
), array( true, true, true, true, true ) );
ck( 'an opened row keeps it, as on a phone the note\'s form is far below; it goes only where it would stand under the whole card; a closed row keeps its band while the pointer is on it', array(
	preg_match_all( '/\.wpcpm-mentee__disclosure\[open\] ~/', $roster_css ),
	(bool) preg_match( '/@supports not \( anchor-scope: --wpcpm-note \) \{(?:(?!\n\}).)*\.wpcpm-mentee__disclosure\[open\] ~ \.wpcpm-roster__action \{\s*display: none;/s', $roster_css ),
	(bool) preg_match( '/\.wpcpm-mentee:hover > \.wpcpm-mentee__disclosure:not\( \[open\] \) > \.wpcpm-mentee__summary \{\s*background: var\( --wpcpm-f-band \);/', $roster_css ),
), array( 1, true, true ) );
ck( 'and the theme\'s hover surface gives way to the frame\'s band', (bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee__summary:hover \{\s*background: var\( --wpcpm-f-band \);/', $roster_css ), true );
preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpc-dash__count,\s*\.wpcpm-frame--mentor \.wpcpm-mentor \.wpc-dash__hint \{([^}]*)\}/', $roster_css, $roster_count );
ck( 'the match count and the hint have their own look on any page, muted and small, the empty count taking no room', array( has( $roster_count[1] ?? '', 'color: var( --wpcpm-f-muted );' ), has( $roster_count[1] ?? '', 'margin: 0;' ), (bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpc-dash__count:empty \{\s*display: none;/', $roster_css ) ), array( true, true, true ) );
ck( 'with the Step column the head and the rows share a seventh track, 80px at least, between Team and Hours',
	(bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-roster__head--steps,\s*\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee__summary--steps \{\s*grid-template-columns: minmax\( 0, 1\.8fr \) minmax\( 96px, 1fr \) minmax\( 80px, 1\.3fr \) minmax\( 0, 1\.3fr \) minmax\( 120px, 1\.2fr \) minmax\( 84px, 0\.9fr \) minmax\( 88px, 1fr \);/', $roster_css ) );
ck( 'a student\'s name wraps between words at every width: the theme holds it on one line above 1180px, where the seven columns leave it 134px',
	(bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee__name \{[^}]*white-space: normal;/', $roster_css ),
	true );
ck( 'below 880px of main area a table with the Step column stacks into labeled rows, before the narrow form',
	array( (bool) preg_match( '/@container wpcpm-main \( max-width: 879\.98px \) \{\s*\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-roster__head--steps,/', $roster_css ), (bool) preg_match( '/\.wpcpm-mentee__summary--steps \{\s*gap: 14px;\s*grid-template-columns: minmax\( 0, 1fr \);/', $roster_css ), strpos( $roster_css, '( max-width: 879.98px )' ) < strpos( $roster_css, '( max-width: 799.98px )' ) ),
	array( true, true, true ) );
ck( 'and the steps template comes before the narrow form, which stacks it like any row', strpos( $roster_css, '.wpcpm-mentee__summary--steps {' ) < strpos( $roster_css, '@container wpcpm-main ( max-width: 799.98px )' ) );
ck( 'a tag in a row never breaks inside a word', (bool) preg_match( '/\.wpcpm-frame--mentor \.wpcpm-mentor \.wpcpm-mentee__summary \.wpcpm-status \{[^}]*overflow-wrap: normal;/', $roster_css ), true );

require_once __DIR__ . '/stubs/report-card-viewing.php';
ck( 'the Viewing as mentor control asks the card\'s own parts predicate, roster_parts(), and no second predicate is left', array( method_exists( 'WPCPM_Mentors_Dashboard', 'viewing_parts' ), method_exists( 'WPCPM_Mentors_Dashboard', 'roster_parts' ) ), array( false, true ) );
world();
$GLOBALS['users'][100]->display_name = 'Examplementorwithaveryveryverylongnamexy';
wpcpm_check_report_card_viewing(
	array(
		'surface'           => 'mentor',
		'class'             => 'WPCPM_Mentors_Dashboard',
		'parts_method'      => 'roster_parts',
		'prepare_method'    => 'prepare_mentor_viewing',
		'page_title'        => 'Mentor Report Card',
		'switcher_id'       => 'wpcpm-mentor-switcher',
		'arg'               => 'wpcpm_mentor',
		'chosen_id'         => '100',
		'chosen_name'       => 'Examplementorwithaveryveryverylongnamexy',
		'choice_title'      => 'Choose a mentor',
		'note_words'        => 'Only Administrators see this control. Choosing a mentor opens their page.',
		'sample_view'       => 'calls',
		'views'             => array( 'overview', 'students', 'calls', 'availability' ),
		'pins'              => array(
			'overview_head' => '5feb6e684790ae17551576e0aa817166',
			'students_head' => 'eb853b6636bd80299911c158ed22354c',
			'calls'         => '2d4c3fefe52439d17fff2102f4358355',
			'availability'  => '310797dbc770f4f2066ccf69dfed2735',
			'bare_calls'    => '0bc7aa1e0a4b6b3365a6d8ad9f178bba',
			'choice'        => '92a6b50a323525a81abaec7f91f50ba7',
		),
		'draw_pins'         => static function (): array {
			$overview = without_resources( without_join_slack( page( 60, array( 'wpcpm_mentor' => '100' ) ) ) );
			$students = without_resources( without_join_slack( page( 60, array( 'wpcpm_view' => 'students', 'wpcpm_mentor' => '100' ) ) ) );
			return array(
				// The head's sentence names the rule since 1 January 2027; the rest is pinned as it was.
				'overview_head' => md5( str_replace( 'has no note in the last 30 days.', 'needs a call.', substr( $overview, 0, (int) strpos( $overview, '</header>' ) + 9 ) ) ),
				'students_head' => md5( substr( $students, 0, (int) strpos( $students, '</header>' ) + 9 ) ),
				'calls'         => md5( without_resources( without_join_slack( page( 60, array( 'wpcpm_view' => 'calls', 'wpcpm_mentor' => '100' ) ) ) ) ),
				// Its head names the days away too since 1 January 2027; the rest is pinned as it was.
				'availability'  => md5( str_replace( 'pick for a call, and the mentor&#039;s days away.', 'pick for a call.', without_resources( without_join_slack( page( 60, array( 'wpcpm_view' => 'availability', 'wpcpm_mentor' => '100' ) ) ) ) ) ),
				'bare_calls'    => md5( without_resources( without_join_slack( page( 60, array( 'wpcpm_view' => 'calls', 'wpcpm_mentor' => '100' ), array() ) ) ) ),
				'choice'        => md5( without_resources( without_join_slack( page( 60, array( 'wpcpm_view' => 'students' ) ) ) ) ),
			);
		},
		'subject'           => static function () {
			return $GLOBALS['users'][100];
		},
		'draw'              => static function ( string $view, bool $choice = false, bool $own = false, bool $owned_by_theme = true ): string {
			$get = $choice
				? ( 'overview' === $view ? array() : array( 'wpcpm_view' => $view ) )
				: ( 'overview' === $view ? array( 'wpcpm_mentor' => '100' ) : array( 'wpcpm_view' => $view, 'wpcpm_mentor' => '100' ) );
			if ( $own ) {
				$get = 'overview' === $view ? array() : array( 'wpcpm_view' => $view );
			}
			return page( $own ? 100 : 60, $get, $owned_by_theme ? array( 'mentor' ) : array() );
		},
		'draw_single'       => static function (): string {
			$kept_listed       = $GLOBALS['listed'];
			$GLOBALS['listed'] = array( $GLOBALS['users'][100] );
			$html              = page( 60 );
			$GLOBALS['listed'] = $kept_listed;
			return $html;
		},
		'draw_empty_choice' => static function ( string $view ): string {
			return page( 60, array( 'wpcpm_mentor' => '', 'wpcpm_view' => $view ) );
		},
		'scripts_enqueued'  => static function (): array {
			return $GLOBALS['scripts'];
		},
		'extra_parts_check' => static function (): array {
			// An Administrator who is also a mentor reading their own Events or Tools view still gets the switcher in wpcpm-ui-head-row.
			$kept_events       = $GLOBALS['events'];
			$kept_offers       = $GLOBALS['offers'];
			$kept_listed       = $GLOBALS['listed'];
			$GLOBALS['events'] = true;
			$GLOBALS['offers'] = array( array( 'id' => 1 ) );
			$GLOBALS['umeta'][60][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recEXAMPLEADMIN';
			$GLOBALS['listed'] = array( $GLOBALS['users'][100], $GLOBALS['users'][101], $GLOBALS['users'][60] );
			$events_own        = page( 60, array( 'wpcpm_view' => 'events' ) );
			$tools_own         = page( 60, array( 'wpcpm_view' => 'tools' ) );
			unset( $GLOBALS['umeta'][60][ WPCPM_Mentors_Sync::META_RECORD_ID ] );
			$GLOBALS['events'] = $kept_events;
			$GLOBALS['offers'] = $kept_offers;
			$GLOBALS['listed'] = $kept_listed;
			return array(
				array(
					1 === preg_match( '#<h1 class="wpcpm-head__eyebrow">Mentor Report Card</h1><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">[^<]+</h2><form class="wpcpm-ui-viewing"#', $events_own ),
					1 === preg_match( '#<h1 class="wpcpm-head__eyebrow">Mentor Report Card</h1><div class="wpcpm-ui-head-row"><h2 class="wpcpm-head__title">[^<]+</h2><form class="wpcpm-ui-viewing"#', $tools_own ),
				),
				array( true, true ),
			);
		},
		'pick_forms'        => static function (): array {
			$kept_listed                         = $GLOBALS['listed'];
			$kept_101                            = $GLOBALS['users'][101]->display_name;
			$GLOBALS['users'][101]->display_name = 'Examplementorwithaveryveryverylongnamexy Second';
			$GLOBALS['listed']                   = array( $GLOBALS['users'][100], $GLOBALS['users'][101] );
			$marked_html                         = page( 60, array( 'wpcpm_mentor' => '100', 'wpcpm_view' => 'students' ) );
			$choice_html                         = page( 60, array( 'wpcpm_view' => 'students' ) );
			ob_start();
			WPCPM_Dashboards::render_switcher(
				array(
					'id'      => 'wpcpm-mentor-switcher',
					'name'    => 'wpcpm_mentor',
					'options' => array(
						100 => 'Examplementorwithaveryveryverylongnamexy',
						101 => 'Examplementorwithaveryveryverylongnamexy Second',
					),
					'current' => 100,
					'label'   => 'Viewing as mentor',
					'find'    => 'Find a mentor',
					'none'    => 'No mentors match that search.',
				)
			);
			$unmarked                            = (string) ob_get_clean();
			$GLOBALS['users'][101]->display_name = $kept_101;
			$GLOBALS['listed']                   = $kept_listed;
			$cut_form                            = static function ( string $html ): string {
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

ck( 'no em or en dash in this suite', preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( __FILE__ ) ), 0 );

echo $fail ? "\n$fail of $checks checks failed\n" : "\nall passed ($checks checks)\n";
exit( $fail ? 1 : 0 );
