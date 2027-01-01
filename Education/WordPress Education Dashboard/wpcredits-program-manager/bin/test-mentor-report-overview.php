<?php
/**
 * The Mentor Report Card's Overview: the head with the mentor's 96px face photo, the lede sentence naming
 * students with no recent note and the next booked call, the frozen line while frozen, the one primary action,
 * the four figures with their sub lines and source line, then what waits.
 *
 * - The head holds the 96px face (`wpcpm-head--photo`, `wpcpm-face--96`), the name, and the lede sentence
 *   (own card, Administrator in third person never saying "you", none needing a call, no students, and the
 *   earliest upcoming one-to-one call or group session in the reader's time zone).
 * - The facts line prints only the frozen line while frozen (`WPCPM_People_Freeze::card_line()`).
 * - "Add a note" is the head's one action while there are current students: the student's card when there is
 *   exactly one, My students otherwise; with an Administrator it keeps the mentor.
 * - Four figures always render in order: students assigned, no recent note, calls this month, and internships
 *   ending within 30 days, each with its sub line and the "As of" source line under the band.
 * - After a press of "We've already talked" the said line is the first thing under "Waiting for you".
 *
 * Run from the plugin root:  php bin/test-mentor-report-overview.php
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
	public $ID = 0, $post_status = 'publish', $id = 0, $start = 0, $end = 0, $name = '', $is_group = false, $topic = '';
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
function get_post_status( $id ) { return $GLOBALS['page_status'] ?? 'publish'; }
function get_permalink( $id = 0 ) { return is_object( $id ) && isset( $id->url ) ? $id->url : 'https://example.test/mentor/'; }
function get_page_by_path( $path ) { return null; }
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
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $p = null ) { return (string) $s; }
function wp_kses( $s, $allowed ) { return (string) $s; }
function wp_kses_post( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function date_i18n( $f, $t = false ) { return gmdate( (string) $f, false === $t ? $GLOBALS['clock'] : (int) $t ); }
function wp_date( $f, $t = null, $z = null ) {
	$d = new DateTime( '@' . ( null === $t ? $GLOBALS['clock'] : (int) $t ) );
	if ( $z instanceof DateTimeZone ) {
		$d->setTimezone( $z );
	}
	return $d->format( (string) $f );
}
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
	public static function is_student( $id ) { return isset( $GLOBALS['users'][ $id ] ) && in_array( WPCPM_Roles::ROLE_STUDENT, $GLOBALS['users'][ $id ]->roles, true ); }
	public static function card_gate( $gate, $id = null ) { return self::is_student( $id ); }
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
	public static function for_student( $id, $upcoming = true ) { return isset( $GLOBALS['calls'][ $id ] ) ? $GLOBALS['calls'][ $id ] : array(); }
	public static function for_mentor( $id, $upcoming = true ) {
		if ( ! $upcoming && isset( $GLOBALS['mentor_calls_all'][ $id ] ) ) {
			return $GLOBALS['mentor_calls_all'][ $id ];
		}
		return isset( $GLOBALS['mentor_calls'][ $id ] ) ? $GLOBALS['mentor_calls'][ $id ] : array();
	}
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
	public static function viewer_timezone( $id ) {
		$name = isset( $GLOBALS['zones'][ (int) $id ] ) ? $GLOBALS['zones'][ (int) $id ] : 'Europe/Warsaw';
		return new DateTimeZone( $name );
	}
}
class WPCPM_People_Freeze {
	public static function card_line( $user = null ): string {
		return isset( $GLOBALS['frozen_line'] ) ? (string) $GLOBALS['frozen_line'] : '';
	}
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
	const AUDIENCE_MENTOR = 'mentor';
	public static function anchor( $record ) { return 'wpcpm-student-' . $record; }
	public static function focused_student() { return ''; }
	public static function get_notes( $record, $audience, $with_need_help = false ) {
		$out = array();
		foreach ( $GLOBALS['notes'][ $record ] ?? array() as $date ) {
			$out[] = (object) array( 'post_date_gmt' => $date );
		}
		return $out;
	}
	public static function count_notes( $record, $audience = '' ) { return count( self::get_notes( $record, $audience ) ); }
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
	public static function picker( $user ) {
		if ( $user instanceof WP_User && ! in_array( WPCPM_Roles::CAP_MANAGE, $user->caps, true ) ) {
			echo "\n" . '<details class="wpcpm-language"><summary>English</summary></details>' . "\n";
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
	public static function render_resources( $audience ) { return '<div class="wpcpm-resources">RESOURCES</div>'; }
}
class WPCPM_Updates {
	public static function posts( $max = 5, $audience = '' ) { return $GLOBALS['updates']; }
}
class WPCPM_Sponsor_Event_List {
	const BACK_MENTOR = 'mentor';
	public static function shows( WP_User $viewer ): bool { return (bool) $GLOBALS['events']; }
	public static function render( $viewer, $back ) { if ( $GLOBALS['events'] ) { echo '<section id="wpcpm-sevents">Events</section>'; } }
}
class WPCPM_Sponsor_Tools {
	const AUDIENCE_MENTORS = 'mentors';
	public static function enabled( $audience ) { return 'mentors' === $audience; }
	public static function offers_for( $audience, $user ) { return $GLOBALS['offers']; }
	public static function render( $audience, $viewer ) { if ( $GLOBALS['offers'] && empty( $GLOBALS['silent'] ) ) { echo '<section id="wpcpm-tools">Offers</section>'; } }
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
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

/** A current or past student of mentor 100's list, as the sync writes one. */
function mentee( $n, $notes_days_ago = null, $end_days = 200, $past = false, $status = 'In Sensei' ) {
	$record = 'recEXAMPLE' . str_pad( (string) $n, 3, '0', STR_PAD_LEFT );
	if ( null !== $notes_days_ago ) {
		$GLOBALS['notes'][ $record ] = array( gmdate( 'Y-m-d H:i:s', time() - $notes_days_ago * DAY_IN_SECONDS ) );
	} else {
		unset( $GLOBALS['notes'][ $record ] );
	}
	return array(
		'record_id' => $record,
		'name'      => 'Example Student ' . $n,
		'status'    => $status,
		'end'       => null === $end_days ? '' : gmdate( 'Y-m-d', time() + $end_days * DAY_IN_SECONDS ),
		'is_past'   => $past,
	);
}

/**
 * The world the page is drawn in: mentor 100 with the students the case names, a second mentor 101, an
 * Administrator 60 who mentors nobody.
 *
 * @param array $mentees The mentor's list.
 */
function world( array $mentees ) {
	$GLOBALS['umeta']            = array();
	$GLOBALS['opts']             = array( 'wpcpm_mentor_page_id' => 5, 'date_format' => 'M j, Y', 'time_format' => 'H:i', 'permalink_structure' => '/%postname%/' );
	$GLOBALS['users']            = array();
	$GLOBALS['programs']         = array();
	$GLOBALS['accounts']         = array();
	$GLOBALS['mentors']          = array();
	$GLOBALS['calls']            = array();
	$GLOBALS['flash']            = array();
	$GLOBALS['filters']          = array();
	$GLOBALS['published']        = array();
	$GLOBALS['settings']         = array( 'student_flags_mode' => 'on', 'student_quiet_days' => 14 );
	$GLOBALS['uid']              = 100;
	$GLOBALS['support']          = array( 'mentor' );
	$GLOBALS['events']           = false;
	$GLOBALS['offers']           = array();
	$GLOBALS['updates']          = array();
	$GLOBALS['mentor_calls']     = array();
	$GLOBALS['mentor_calls_all'] = array();
	$GLOBALS['sessions']         = array();
	$GLOBALS['zones']            = array();
	$GLOBALS['frozen_line']      = '';
	$_GET                        = array();
	WPCPM_UI::leave();
	WPCPM_Mentors_Dashboard::forget();

	person( 100, 'Example Mentor One', array( WPCPM_Roles::ROLE_MENTOR ) );
	person( 101, 'Example Mentor Two', array( WPCPM_Roles::ROLE_MENTOR ) );
	person( 60, 'Example Administrator', array( 'administrator' ), array( WPCPM_Roles::CAP_MANAGE ) );
	$GLOBALS['listed'] = array( $GLOBALS['users'][100], $GLOBALS['users'][101] );

	foreach ( $mentees as $n => $one ) {
		student( $n + 1, 1, $one['record_id'] );
	}

	$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_MENTEES ] = $mentees;
}

/** The page for a reader. */
function page( $uid, array $get = array() ) {
	$GLOBALS['uid']     = $uid;
	$GLOBALS['scripts'] = array();
	$GLOBALS['styles']  = array();
	$_GET               = $get;
	WPCPM_Mentors_Dashboard::forget();

	return WPCPM_Mentors_Dashboard::render( array() );
}

function head_of( $html ) {
	return preg_match( '#<header class="wpcpm-head.*?</header>#s', (string) $html, $m ) ? $m[0] : '';
}
function figures_of( $html ) {
	return preg_match( '#<section class="wpcpm-figures.*?</section>#s', (string) $html, $m ) ? $m[0] : '';
}
function waiting_of( $html ) {
	return preg_match( '#<section class="wpcpm-report-card__waiting".*?</section>#s', (string) $html, $m ) ? $m[0] : '';
}

function parse_figures( $html ) {
	$out = array();
	if ( preg_match_all( '#<div class="wpcpm-figure"><p class="wpcpm-figure__value">([^<]*)</p><p class="wpcpm-figure__label">([^<]*)</p>(?:<p class="wpcpm-figure__base">([^<]*)</p>)?</div>#', (string) $html, $found, PREG_SET_ORDER ) ) {
		foreach ( $found as $f ) {
			$out[] = array(
				'value' => html_entity_decode( $f[1], ENT_QUOTES ),
				'label' => html_entity_decode( $f[2], ENT_QUOTES ),
				'sub'   => isset( $f[3] ) ? html_entity_decode( $f[3], ENT_QUOTES ) : '',
			);
		}
	}
	return $out;
}

// Two students with no recent note (no note at all), one on track (a note three days ago, ending in 200 days), and a
// past student who is counted nowhere. Built fresh per scene so earlier scenes' notes never linger.
function three_mentees() {
	return array( mentee( 1 ), mentee( 2 ), mentee( 3, 3 ), mentee( 4, null, -90, true ) );
}

echo "=== The head, for the mentor ===\n";
world( three_mentees() );
$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_UPDATED ] = time() - 2 * DAY_IN_SECONDS;
$out  = page( 100 );
$head = head_of( $out );
ck( 'the head holds the 96px face photo beside the name', has( $head, 'wpcpm-head wpcpm-head--photo' ) && has( $head, '<span class="wpcpm-face wpcpm-face--96"' ) );
ck( 'the name is the title', has( $head, '<h2 class="wpcpm-head__title">Example Mentor One</h2>' ) );
ck( 'the face requests the 192px image with a blank default and draws at 96px', has( $head, 'width="96" height="96"' ) && has( $head, 's=192' ) && has( $head, 'd=blank' ) );
ck( 'the lede says how many of the mentor\'s current students have no recent note, in the rule\'s words', has( $head, '<p class="wpcpm-head__lede">2 of your 3 students have no note in the last 30 days.</p>' ) );
ck( 'a past student is not counted in the lede', has( $head, '4 students' ), false );
ck( 'the facts line and "Last updated" are gone when not frozen', array( has( $head, 'wpcpm-head__facts' ), has( $head, 'Last updated' ) ), array( false, false ) );
keep( 'Mentor Report Card Overview: the head', $out );

$GLOBALS['frozen_line'] = 'The program\'s records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00 UTC.';
$frozen_head            = head_of( page( 100 ) );
ck( 'while frozen the frozen line prints in the facts line', has( $frozen_head, 'wpcpm-head__facts' ) && has( $frozen_head, 'saving comes back by Monday 28 December, 02:00 UTC.' ) );
$GLOBALS['frozen_line'] = '';

world( array( mentee( 1 ), mentee( 2, 3 ), mentee( 3, 3 ) ) );
ck( 'one of three with no recent note reads singular verb', has( head_of( page( 100 ) ), '<p class="wpcpm-head__lede">1 of your 3 students has no note in the last 30 days.</p>' ) );

world( array( mentee( 1, 3 ), mentee( 2, 3 ), mentee( 3, 3 ) ) );
ck( 'with a recent note on each of three, it says that of each', has( head_of( page( 100 ) ), '<p class="wpcpm-head__lede">Each of your 3 students has a note from the last 30 days.</p>' ) );

world( array( mentee( 1 ) ) );
ck( 'one student with no recent note reads singular', has( head_of( page( 100 ) ), '<p class="wpcpm-head__lede">Your 1 student has no note in the last 30 days.</p>' ) );

world( array( mentee( 1, 3 ) ) );
ck( 'one student with a recent note reads singular', has( head_of( page( 100 ) ), '<p class="wpcpm-head__lede">Your 1 student has a note from the last 30 days.</p>' ) );

world( array( mentee( 4, null, -90, true ) ) );
ck( 'no current students reuses the card\'s no-students words', has( head_of( page( 100 ) ), '<p class="wpcpm-head__lede">No students are assigned to you right now.</p>' ) );

world( array() );
$GLOBALS['users'][100]->user_login = '';
$GLOBALS['users'][100]->user_email = '';
$no_avatar_head                    = head_of( page( 100 ) );
ck( 'with no photo address the face still draws the initials tile', has( $no_avatar_head, 'wpcpm-face--96' ) && has( $no_avatar_head, '<span class="wpcpm-face__initials">E</span>' ) && ! has( $no_avatar_head, '<img' ) );

world( three_mentees() );
$GLOBALS['page_status'] = 'draft';
ck( 'while the page is not published the head prints no action (no button that goes nowhere)', array( has( head_of( page( 100 ) ), 'wpcpm-head__actions' ), has( head_of( page( 100 ) ), '<button' ) ), array( false, false ) );
unset( $GLOBALS['page_status'] );

echo "\n=== The head, next call in the lede ===\n";
world( three_mentees() );
$GLOBALS['zones'][100] = 'America/New_York';
$GLOBALS['zones'][60]  = 'Asia/Tokyo';
$past_call             = time() - 2 * DAY_IN_SECONDS;
$later_call            = time() + 5 * DAY_IN_SECONDS;
$soon_call             = time() + 2 * DAY_IN_SECONDS;
$GLOBALS['mentor_calls'][100] = array(
	array( 'id' => 11, 'start' => $past_call, 'end' => $past_call + 1800, 'name' => 'Example Past Call', 'is_group' => false, 'topic' => '' ),
	array( 'id' => 12, 'start' => $later_call, 'end' => $later_call + 1800, 'name' => 'Example Student Later', 'is_group' => false, 'topic' => '' ),
	array( 'id' => 13, 'start' => $soon_call, 'end' => $soon_call + 1800, 'name' => 'Example Student Soon', 'is_group' => false, 'topic' => '' ),
);
$mentor_when = wp_date( 'M j, Y H:i', $soon_call, new DateTimeZone( 'America/New_York' ) ) . ' (America / New_York)';
$admin_when  = $mentor_when;
$call_head   = head_of( page( 100 ) );
ck( 'earliest upcoming one-to-one call prints in the mentor\'s time zone with the student\'s name', has( $call_head, '<p class="wpcpm-head__lede">2 of your 3 students have no note in the last 30 days. Your next call is on ' . $mentor_when . ', with Example Student Soon.</p>' ) );
$admin_call_head = head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) );
ck( 'for an Administrator the next call prints in third person and in the mentor\'s time zone, as the Calls view prints it', has( $admin_call_head, '<p class="wpcpm-head__lede">2 of 3 students have no note in the last 30 days. The next call is on ' . $admin_when . ', with Example Student Soon.</p>' ) );

$group_start                  = time() + DAY_IN_SECONDS;
$GLOBALS['mentor_calls'][100] = array(
	array( 'id' => 14, 'start' => $soon_call, 'end' => $soon_call + 1800, 'name' => 'Example Student Soon', 'is_group' => false, 'topic' => '' ),
	array( 'id' => 15, 'start' => $group_start, 'end' => $group_start + 3600, 'name' => '', 'is_group' => true, 'topic' => 'Office hours on strings' ),
);
$group_when_mentor = wp_date( 'M j, Y H:i', $group_start, new DateTimeZone( 'America/New_York' ) ) . ' (America / New_York)';
$group_when_admin  = $group_when_mentor;
ck( 'when a group session is earliest its topic prints in the lede', has( head_of( page( 100 ) ), 'Your next call is on ' . $group_when_mentor . ': Office hours on strings.' ) );
ck( 'and for an Administrator in third person', has( head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) ), 'The next call is on ' . $group_when_admin . ': Office hours on strings.' ) );

$GLOBALS['mentor_calls'][100] = array(
	array( 'id' => 16, 'start' => $group_start, 'end' => $group_start + 3600, 'name' => '', 'is_group' => true, 'topic' => '' ),
);
ck( 'a group session with no topic falls back to "Group session"', has( head_of( page( 100 ) ), 'Your next call is on ' . $group_when_mentor . ': Group session.' ) );

$GLOBALS['mentor_calls'][100] = array(
	array( 'id' => 17, 'start' => $soon_call, 'end' => $soon_call + 1800, 'name' => '', 'is_group' => false, 'topic' => '' ),
);
ck( 'a one-to-one call with no student name falls back to "Unnamed student"', has( head_of( page( 100 ) ), 'Your next call is on ' . $mentor_when . ', with Unnamed student.' ) );

$trashed              = new WP_Post();
$trashed->ID          = 18;
$trashed->id          = 18;
$trashed->post_status = 'trash';
$trashed->start       = $group_start;
$trashed->end         = $group_start + 1800;
$trashed->name        = 'Example Canceled Student';
$trashed->is_group    = false;
$GLOBALS['mentor_calls'][100] = array( $trashed );
ck( 'a canceled (trashed) call is left out of the next-call lede', has( head_of( page( 100 ) ), 'Example Canceled Student' ), false );
// Inside this month whatever the day the suite runs on: the month's first day, as the rich figures below count.
$trashed->start = (int) strtotime( wp_date( 'Y-m-01 09:00:00', time() ) . ' UTC' );
$trashed->end   = $trashed->start + 1800;
$GLOBALS['mentor_calls_all'][100] = array( $trashed );
ck( 'and out of calls this month', parse_figures( figures_of( page( 100 ) ) )[2]['value'], '0' );
unset( $GLOBALS['mentor_calls_all'][100] );

echo "\n=== The head, for anybody else ===\n";
world( three_mentees() );
$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_UPDATED ] = time() - 2 * DAY_IN_SECONDS;
$admin_out  = page( 60, array( 'wpcpm_mentor' => '100' ) );
$admin_head = head_of( $admin_out );
ck( 'an Administrator reads the third person', has( $admin_head, '<p class="wpcpm-head__lede">2 of 3 students have no note in the last 30 days.</p>' ) );
ck( 'and the head never says "you"', stripos( $admin_head, 'you' ), false );
ck( 'it names the mentor and holds the 96px face photo', has( $admin_head, '<h2 class="wpcpm-head__title">Example Mentor One</h2>' ) && has( $admin_head, 'wpcpm-head--photo' ) && has( $admin_head, 'wpcpm-face--96' ) );
ck( 'the facts line is absent when not frozen', has( $admin_head, 'wpcpm-head__facts' ), false );
world( array( mentee( 1 ) ) );
ck( 'one student with no recent note reads singular in the third person', has( head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) ), '<p class="wpcpm-head__lede">1 student has no note in the last 30 days.</p>' ) );
world( array( mentee( 1, 3 ), mentee( 2, 3 ), mentee( 3, 3 ) ) );
ck( 'a recent note on each reads third person for an Administrator', has( head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) ), '<p class="wpcpm-head__lede">Each of the 3 students has a note from the last 30 days.</p>' ) );
world( array() );
$empty_admin_head = head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) );
ck( 'no students reads third person for an Administrator and never says "you"', has( $empty_admin_head, '<p class="wpcpm-head__lede">No students are assigned right now.</p>' ) && false === stripos( $empty_admin_head, 'you' ) );
keep( 'Mentor Report Card Overview: an Administrator viewing', $admin_out );

echo "\n=== Add a note ===\n";
world( three_mentees() );
$head = head_of( page( 100 ) );
ck( 'the head has one action', substr_count( $head, 'wpcpm-head__actions' ), 1 );
ck( 'with three students "Add a note" goes to My students', has( $head, '<a class="wpcpm-btn" href="https://example.test/mentor/?wpcpm_view=students">Add a note</a>' ) );
ck( 'and it is the primary button, not a secondary one', has( $head, 'wpcpm-btn--secondary' ), false );
ck( 'an Administrator\'s keeps the mentor', has( head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) ), 'href="https://example.test/mentor/?wpcpm_view=students&amp;wpcpm_mentor=100">Add a note</a>' ) || has( head_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) ), 'href="https://example.test/mentor/?wpcpm_view=students&wpcpm_mentor=100">Add a note</a>' ) );

world( array( mentee( 1 ), mentee( 4, null, -90, true ) ) );
$head = head_of( page( 100 ) );
ck(
	'with exactly one current student it goes to that student\'s card',
	has( $head, 'href="https://example.test/mentor/?wpcpm_view=students&amp;wpcpm_student=recEXAMPLE001#wpcpm-student-recEXAMPLE001">Add a note</a>' ) || has( $head, 'href="https://example.test/mentor/?wpcpm_view=students&wpcpm_student=recEXAMPLE001#wpcpm-student-recEXAMPLE001">Add a note</a>' )
);

world( array( mentee( 4, null, -90, true ) ) );
$head = head_of( page( 100 ) );
ck( 'with no current student there is no action', array( has( $head, 'Add a note' ), has( $head, 'wpcpm-head__actions' ) ), array( false, false ) );
world( array() );
$head = head_of( page( 100 ) );
ck( 'with no student at all there is none either', array( has( $head, 'Add a note' ), has( $head, 'wpcpm-head__actions' ) ), array( false, false ) );

echo "\n=== The figures ===\n";
world( three_mentees() );
$out     = page( 100 );
$figures = figures_of( $out );
$as_of   = wp_date( 'M j, Y', time() );
ck( 'the band is named for a screen reader', has( $figures, 'aria-label="Students by what they need"' ) );
ck( 'always four figures in order, even when some are zero', has( $figures, 'wpcpm-figures--4' ) );
ck(
	'the four figures hold their values, labels and sub lines',
	parse_figures( $figures ),
	array(
		array( 'value' => '3', 'label' => 'students assigned to you', 'sub' => '1 on track, 0 pending graduation' ),
		array( 'value' => '2', 'label' => 'have no recent note', 'sub' => 'no note in the last 30 days' ),
		array( 'value' => '0', 'label' => 'calls this month', 'sub' => '0 one-to-one, 0 group sessions' ),
		array( 'value' => '0', 'label' => 'internships end within 30 days', 'sub' => '' ),
	)
);
ck( 'the source line sits under the band', has( $figures, '<p class="wpcpm-figures__source">As of ' . $as_of . ', from the calls booked on this site and the program records.</p></section>' ) );
ck( 'the figures sit between the head and what waits', strpos( $out, '</header>' ) < strpos( $out, 'wpcpm-figures' ) && strpos( $out, 'wpcpm-figures' ) < strpos( $out, 'wpcpm-report-card__waiting' ) );
keep( 'Mentor Report Card Overview: the figures and what waits', $out );

$admin_figures = figures_of( page( 60, array( 'wpcpm_mentor' => '100' ) ) );
ck( 'for an Administrator the first figure says "students assigned" and never says "you"', parse_figures( $admin_figures )[0]['label'] === 'students assigned' && false === stripos( $admin_figures, 'you' ) );

// Rich data: pending graduation (not double-counted in on track), one student ending in 10 days, one in 25 days,
// one already ended (-3 days, excluded), one ending in 35 days (excluded from 30-day window even though inside triage 60d),
// one past student (excluded everywhere); calls this month: 2 one-to-one (one past earlier this month, one upcoming),
// 1 group session (duplicated once to check deduplication), plus one call last month and one next month (excluded).
$month_start = (int) strtotime( wp_date( 'Y-m-01 09:00:00', time() ) . ' UTC' );
$month_mid   = $month_start + 12 * DAY_IN_SECONDS;
$month_later = $month_start + 20 * DAY_IN_SECONDS;
$prev_month  = $month_start - 5 * DAY_IN_SECONDS;
$next_month  = $month_start + 40 * DAY_IN_SECONDS;
$rich        = array(
	mentee( 1, null, 25 ),
	mentee( 2, 3, 10 ),
	mentee( 3, 3, 200 ),
	mentee( 4, 3, 200, false, WPCPM_Program::STATUS_PENDING ),
	mentee( 5, 3, -3 ),
	mentee( 6, 3, 35 ),
	mentee( 7, null, 5, true ),
);
world( $rich );
$GLOBALS['mentor_calls_all'][100] = array(
	array( 'id' => 101, 'start' => $month_start, 'end' => $month_start + 1800, 'name' => 'Example Student 1', 'is_group' => false ),
	array( 'id' => 102, 'start' => $month_mid, 'end' => $month_mid + 1800, 'name' => 'Example Student 2', 'is_group' => false ),
	array( 'id' => 103, 'start' => $month_later, 'end' => $month_later + 3600, 'name' => '', 'is_group' => true ),
	array( 'id' => 103, 'start' => $month_later, 'end' => $month_later + 3600, 'name' => '', 'is_group' => true ),
	array( 'id' => 104, 'start' => $prev_month, 'end' => $prev_month + 1800, 'name' => 'Example Student 3', 'is_group' => false ),
	array( 'id' => 105, 'start' => $next_month, 'end' => $next_month + 1800, 'name' => 'Example Student 3', 'is_group' => false ),
);
$soon_date = date_i18n( 'M j, Y', strtotime( $rich[1]['end'] ) );
ck(
	'rich figures: pending graduation separate from on track, calls this month split and deduplicated, 30-day window excludes past/negative/35d and names soonest first with "and 1 more"',
	parse_figures( figures_of( page( 100 ) ) ),
	array(
		array( 'value' => '6', 'label' => 'students assigned to you', 'sub' => '1 on track, 1 pending graduation' ),
		array( 'value' => '1', 'label' => 'has no recent note', 'sub' => 'no note in the last 30 days' ),
		array( 'value' => '3', 'label' => 'calls this month', 'sub' => '2 one-to-one, 1 group session' ),
		array( 'value' => '2', 'label' => 'internships end within 30 days', 'sub' => 'Example Student 2, ' . $soon_date . ', and 1 more' ),
	)
);

// Exactly one student ending within 30 days, and a custom ending_soon_days filter (90) does not widen the 30-day figure.
$one_ending = array( mentee( 1, 3, 15 ), mentee( 2, 3, 45 ) );
world( $one_ending );
$GLOBALS['filters']['wpcpm_ending_soon_days'] = 90;
$GLOBALS['filters']['wpcpm_stale_note_days']  = 14;
$one_end_date = date_i18n( 'M j, Y', strtotime( $one_ending[0]['end'] ) );
$filtered_figs = parse_figures( figures_of( page( 100 ) ) );
ck(
	'one student ending within 30 days prints name and date without "and N more", independent of triage ending window',
	$filtered_figs[3],
	array( 'value' => '1', 'label' => 'internship ends within 30 days', 'sub' => 'Example Student 1, ' . $one_end_date )
);
ck( 'the line under the students with no recent note follows the stale-note window filter', $filtered_figs[1]['sub'], 'no note in the last 14 days' );
unset( $GLOBALS['filters']['wpcpm_ending_soon_days'], $GLOBALS['filters']['wpcpm_stale_note_days'] );
world( array( mentee( 1, 3, 0 ), mentee( 2, 3, 30 ), mentee( 3, 3, 31 ) ) );
ck( 'the 30-day window holds an internship ending today and one ending in exactly 30 days, not one in 31', parse_figures( figures_of( page( 100 ) ) )[3]['value'], '2' );

world( array( mentee( 4, null, -90, true ) ) );
ck(
	'with no current students all four figures still show as zero',
	parse_figures( figures_of( page( 100 ) ) ),
	array(
		array( 'value' => '0', 'label' => 'students assigned to you', 'sub' => '0 on track, 0 pending graduation' ),
		array( 'value' => '0', 'label' => 'have no recent note', 'sub' => 'no note in the last 30 days' ),
		array( 'value' => '0', 'label' => 'calls this month', 'sub' => '0 one-to-one, 0 group sessions' ),
		array( 'value' => '0', 'label' => 'internships end within 30 days', 'sub' => '' ),
	)
);

echo "\n=== What waits, after a press of We've already talked ===\n";
world( three_mentees() );
ck( 'with no press no line of it prints', has( waiting_of( page( 100 ) ), 'wpcpm-quiet__notice' ), false );
$GLOBALS['flash'][ WPCPM_Student_Flags::FLASH_TALKED ] = array( 'student' => 2, 'name' => 'Example Student Two', 'at' => time() );
$waiting = waiting_of( page( 100 ) );
$said    = WPCPM_Student_Flags::said_line( false );
ck( 'the stand-in press is read', '' !== $said );
$under_heading = preg_replace( '#^<section[^>]*>\s*<h2[^>]*>.*?</h2>#s', '', $waiting );
ck( 'the said line is the first thing under "Waiting for you"', 0 === strpos( $under_heading, $said ), true );
ck( 'and it names the student', has( $waiting, 'Example Student Two' ) );
ck( 'the rows follow it', strpos( $waiting, $said ) < strpos( $waiting, 'wpcpm-ui-list__row' ) );
$GLOBALS['flash'] = array();

echo "\n=== The long fixture ===\n";
$long = array();
for ( $i = 1; $i <= 19; $i++ ) {
	$long[] = array(
		'record_id' => 'recLONG' . $i,
		'name'      => 'Examplestudentwithaveryveryverylongnamex',
		'end'       => gmdate( 'Y-m-d', time() + ( 10 + $i ) * DAY_IN_SECONDS ),
		'is_past'   => $i > 13,
	);
}
world( $long );
$GLOBALS['users'][100]->display_name = 'Examplementorwithaveryveryverylongnamexy';
$GLOBALS['users'][100]->user_email   = 'averyveryveryverylongmailboxname1234@example.org';
$GLOBALS['umeta'][100][ WPCPM_Mentors_Sync::META_UPDATED ] = time() - 3 * DAY_IN_SECONDS;
$calls = array();
for ( $i = 1; $i <= 4; $i++ ) {
	$calls[] = array( 'id' => 20 + $i, 'start' => time() + $i * DAY_IN_SECONDS, 'end' => time() + $i * DAY_IN_SECONDS + 1800, 'name' => 'Examplestudentwithaveryveryverylongnamex', 'is_group' => false, 'booked' => time() );
}
$GLOBALS['mentor_calls'][100] = $calls;
$long_out = page( 100 );
ck( 'the long name (broken through breakable()) and the 13 current students with no recent note are in the head', array( has( head_of( $long_out ), WPCPM_UI::breakable( 'Examplementorwithaveryveryverylongnamexy' ) ), has( head_of( $long_out ), '13 of your 13 students have no note in the last 30 days.' ) ), array( true, true ) );
ck( 'the four calls are rows', substr_count( $long_out, 'See the calls' ), 4 );
// "Find it faster", 1 January 2027: the rows gave a time and no clock.
ck( 'over them the page names, once, the clock their times are on', array( substr_count( $long_out, 'Times of ' ), 1 === preg_match( '#id="wpcpm-mentor-overview-known">Good to know</h2><p class="wpcpm-ui-intro">Times of 100, for own\.</p>#', $long_out ) ), array( 1, true ) );
keep( 'Mentor Report Card Overview: long fixture', $long_out );
$long_admin = page( 60, array( 'wpcpm_mentor' => '100' ) );
keep( 'Mentor Report Card Overview: long fixture, an Administrator viewing', $long_admin );
ck( 'an Administrator reads that it is the mentor\'s', array( substr_count( $long_admin, 'Times of ' ), has( $long_admin, 'Times of 100, for mentor.' ) ), array( 1, true ) );

echo "\n=== The hours the mentor gave ===\n";
world( array( mentee( 1 ) ) );
ck( 'with no call, session or event there is no clock to name', has( page( 100 ), 'Times of ' ), false );
ck( 'without the class of the hours the page is drawn as before', has( page( 100 ), 'data-hours' ), false );
if ( ! class_exists( 'WPCPM_Mentor_Hours_Card' ) ) {
	/** The card, its suite bin/test-mentor-hours.php: here where the page draws it, and for whom. */
	class WPCPM_Mentor_Hours_Card {
		public static function render( WP_User $mentor, WP_User $viewer ): string { return '<section data-hours="' . $mentor->ID . ' read by ' . $viewer->ID . '"></section>'; }
	}
}
$own = page( 100 );
ck( 'the card is drawn once, after what waits, for the mentor who reads it', array( substr_count( $own, 'data-hours="100 read by 100"' ), strrpos( $own, 'wpcpm-ui-list' ) < strpos( $own, 'data-hours' ) ), array( 1, true ) );
ck( 'and for an Administrator who reads the mentor\'s card', has( page( 60, array( 'wpcpm_mentor' => '100' ) ), 'data-hours="100 read by 60"' ) );

echo "\n=== The page's source ===\n";
$src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php' );
$css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/dashboard-frame.css' );
ck( 'long names in the lede and figure sub wrap instead of overflowing', has( $css, '.wpcpm-frame--mentor .wpcpm-head__lede' ) && has( $css, '.wpcpm-frame--mentor .wpcpm-figure__base' ) );
ck( 'no em or en dash in the class', preg_match( '/\x{2013}|\x{2014}/u', $src ), 0 );
ck( 'no em or en dash in this suite', preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( __FILE__ ) ), 0 );

echo $fail ? "\n$fail of $checks checks failed\n" : "\nall passed ($checks checks)\n";
exit( $fail ? 1 : 0 );
