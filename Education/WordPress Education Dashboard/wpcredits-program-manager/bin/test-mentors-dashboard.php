<?php
/**
 * The Mentor Report Card page: the script it loads for the forms it draws, and the hours on each
 * student's row.
 *
 * A mentor's note carries a Delete that asks a question first, and the question is
 * `assets/js/forms.js` reading `data-wpcpm-confirm`. The page draws a calendar whose script names
 * the forms script as a dependency, so the script reaches every page that draws a Delete, and
 * `render()` still enqueues it itself, above all of its early returns, and does not rely on the
 * calendar for it. This pins that house rule and not the question: if a later edit drops those
 * lines, the page stops loading the script on its own. The page is drawn here for the two visitors
 * who stop early, one logged out and one with no student list, because the enqueue sits above both
 * of those returns.
 *
 * **Each student's row shows the hours they logged**, in the words the Institution Dashboard's
 * roster prints for the same cell: "12 of 150" on a track with a target, "7.5 h" on one without,
 * "0 of 150" for a student who logged none, and the card's own gap for one nobody has logged for.
 * The account's copy of the count is read before the mentor list's, as the roster reads it, while
 * the target follows the status the card's Program row prints. A track whose form asks no Hours
 * question draws no Hours row at all. And only the mentor's own students: a mentor who names
 * another mentor's list in the URL is shown their own, with none of the other list's hours on it.
 *
 * **A student waiting to graduate keeps their course.** The Program row names and links the course
 * the account remembers, with the Pending graduation badge beside it, and the Hours row reads the
 * count against that course's target; with no course known the row says Pending graduation alone.
 * The Program row drawn here is the real shared one, `WPCPM_Program::program_field()`.
 *
 * **A mentor is found by one lookup** (1.123.48), the one `wp wpcredits mentor` and `wpcpm/mentor-students` share:
 * a login, then an email address, then a WordPress.org profile address or handle read as the login in it.
 *
 * Run from the plugin root:  php bin/test-mentors-dashboard.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['opts']       = array();
$GLOBALS['umeta']      = array();
$GLOBALS['users']      = array();
$GLOBALS['uid']        = 0;
$GLOBALS['manage']     = array();
$GLOBALS['scripts']    = array();
$GLOBALS['registered'] = array();

class WP_Error {
	public function __construct( $c = '', $m = '' ) {}
	public function get_error_message() { return ''; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function get_avatar_url( $id, $args = array() ) { return 'https://example.test/avatar.png'; }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $u, $p = null ) { return (string) $u; }
function wp_kses( $s, $allowed ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function shortcode_atts( $pairs, $atts, $shortcode = '' ) { return array_merge( $pairs, array_intersect_key( $atts, $pairs ) ); }
// What is hooked runs: the program map is made of the compiled tracks' filters (below).
function apply_filters( $t, $v, ...$args ) { return wpcpm_stub_apply_filters( $t, $v, ...$args ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function wp_kses_post( $s ) { return (string) $s; }
// Core's own, minus the locale: it pads to the places it is given, so "150 of 150" and
// "150.00 of 150" are two different things this suite can see.
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function date_i18n( $f, $t = false ) { return gmdate( (string) $f, false === $t ? time() : (int) $t ); }
function wp_date( $f, $t = null ) { return gmdate( (string) $f, null === $t ? time() : (int) $t ); }
function human_time_diff( $a, $b = 0 ) { return '2 hours'; }
function absint( $v ) { return abs( (int) $v ); }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
// Both of the mentor queries (by role, and by the Airtable link) answer with `$GLOBALS['listed']`:
// nobody, unless a check lists somebody.
function get_users( $a = array() ) { return $GLOBALS['listed'] ?? array(); }
// Core's, as `selected()` writes it, for the switcher a manager's page draws.
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? " selected='selected'" : ''; }
// Core's, as far as the fixtures' names reach it: Ágata. The switcher sorts by it.
function remove_accents( $s, $locale = '' ) { return strtr( (string) $s, array( 'Á' => 'A' ) ); }
function get_queried_object_id() { return 0; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
// By ID as always; by login or address too, over the same accounts, as core finds an account by either.
function get_user_by( $f, $v ) {
	if ( 'login' === $f || 'email' === $f ) {
		foreach ( $GLOBALS['users'] as $user ) {
			if ( 'login' === $f && '' !== $user->user_login && $user->user_login === (string) $v ) { return $user; }
			if ( 'email' === $f && '' !== $user->user_email && strtolower( $user->user_email ) === strtolower( (string) $v ) ) { return $user; }
		}
		return false;
	}
	return $GLOBALS['users'][ (int) $v ] ?? false;
}
function current_user_can( $c ) { return in_array( $GLOBALS['uid'], $GLOBALS['manage'], true ); }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function get_post_status( $id ) { return false; }
function get_permalink( $id = 0 ) { return ''; }
function get_page_by_path( $path ) { return null; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_login_url( $redirect = '' ) { return 'https://example.test/wp-login.php'; }
function rest_url( $p = '' ) { return 'https://example.test/wp-json/' . $p; }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_style() {} function wp_enqueue_style() {}
function wp_localize_script() {}
// What the frame the page opens reads.
function get_theme_support( $f ) { return false; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return ''; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function add_query_arg( $key, $value = '', $url = '' ) {
	$pairs = array();
	foreach ( is_array( $key ) ? $key : array( $key => $value ) as $name => $item ) {
		$pairs[] = $name . '=' . $item;
	}
	$url = is_array( $key ) ? $value : $url;
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $pairs );
}

// The script functions keep what they were asked, so the page can be read for what it loads.
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['registered'][ $handle ] = array( 'src' => $src, 'deps' => $deps, 'ver' => $ver, 'footer' => $in_footer );
}
function wp_script_is( $handle, $list = 'enqueued' ) {
	return 'registered' === $list ? isset( $GLOBALS['registered'][ $handle ] ) : in_array( $handle, $GLOBALS['scripts'], true );
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	if ( '' !== $src ) {
		wp_register_script( $handle, $src, $deps, $ver, $in_footer );
	}

	$GLOBALS['scripts'][] = $handle;
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );
define( 'WPCPM_VERSION', 'test' );

/* ---- the pieces a student's card draws through, stubbed to their contracts ---- */

// The language switcher has its own suite (bin/test-language.php); here it prints nothing.
class WPCPM_Language {
	public static function picker( $u ) {}
}
class WPCPM_Two_Factor {
	public static function prompt( $user ) {}
}
class WPCPM_Handbook_Assistant {
	const SLACK_PROGRAM = 'https://example.test/slack/program';
	public static function render_resources( $audience ) { return ''; }
	public static function guides() { return array(); }
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
	public static function render_mentor_calls( $mentor ) {}
	public static function render_mentor_availability( $mentor ) {}
}
/** The questions: how many wait per record (`$GLOBALS['waiting']`), and a marker for the list. */
class WPCPM_Student_Questions {
	public static function waiting_count( $record ) { return (int) ( $GLOBALS['waiting'][ $record ] ?? 0 ); }
	public static function render_for( $record, $mentor_id ) { return '<!-- questions ' . $record . ' -->'; }
}
class WPCPM_Mentor_Notes {
	const AUDIENCE_MENTOR = 'mentor';
	public static function focused_student() { return isset( $_GET['wpcpm_student'] ) ? (string) $_GET['wpcpm_student'] : ''; }
	public static function can_add_note( $record, $mentor_id = 0 ) { return '' !== $record && empty( $GLOBALS['deny_note'] ); }
	public static function anchor( $record ) { return 'student-' . $record; }
	public static function count_notes( $record, $audience = '' ) { return (int) ( $GLOBALS['notes'][ $record ] ?? 0 ); }
	// The notes themselves, as far as the triage rule reads them: as many as the count says, none with a date it can read.
	public static function get_notes( $record, $audience = '', $with_need_help = false ) { return array_fill( 0, self::count_notes( $record ), (object) array( 'post_date_gmt' => '' ) ); }
	public static function render( $record, $name, $mentor_id, $before = '' ) { echo '<section class="wpcpm-notes">' . $before . '<h4 class="wpcpm-notes__title">Notes</h4></section>'; }
}

/**
 * The quiet students' line (its words are bin/test-student-reminders.php's): a marker for each student
 * a check names in `$GLOBALS['quiet']`, the decision about the button it was handed, and whether a press
 * for a student was just made (`$GLOBALS['said']`).
 */
class WPCPM_Student_Flags {
	public static $asked = array(), $lines = array();
	public static function may_say_talked_as_mentor( $mentor_id ) { self::$asked[] = (int) $mentor_id; return (int) $GLOBALS['uid'] === (int) $mentor_id || current_user_can( 'wpcpm_manage_program' ); }
	public static function mentee_line( $student_id, $may_say = null, $now = 0 ) { self::$lines[] = array( (int) $student_id, $may_say ); return empty( $GLOBALS['quiet'][ $student_id ] ) ? '' : '<div class="wpcpm-quiet__notice"><!-- quiet ' . (int) $student_id . ' --></div>'; }
	public static function said_for( $student_id ) { return isset( $GLOBALS['said'] ) && (int) $GLOBALS['said'] === (int) $student_id; }
	// What the menu's counts read (the Overview's rows have their own suite): nobody is quiet here, nothing was just said.
	public static function said() { return null; }
	public static function may_say_talked( $student_id ) { return false; }
	public static function quiet_line( $days ) { return ''; }
	public static function notice_row( $student_id ) { return null; }
	public static function talked_form( $student_id ) { return ''; }
}
/** The mentor's diary, the sessions and the availability: empty, as the menu's counts read them. */
class WPCPM_Mentor_Calls {
	public static function for_record( $record, $upcoming = true ) { return $GLOBALS['record_calls'][ $record ] ?? array(); }
	public static function for_mentor( $id, $upcoming = true ) { return array(); }
	public static function details( $call ) { return (array) $call; }
	public static function format_range( $start, $end, DateTimeZone $zone ) { return ''; }
}
class WPCPM_Group_Sessions {
	public static function for_mentor( $id ) { return array(); }
}
class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function is_published( $id ) { return true; }
	public static function summary( $id ) { return ''; }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'UTC' ); }
}

/** The accounts behind the records: record ID => user ID, from `$GLOBALS['accounts']`. */
class WPCPM_Students_Sync {
	const META_PROGRAM = 'wpcpm_student_program';
	const META_COURSE  = 'wpcpm_student_course';
	public static function user_for_record( $record ) {
		$id = $GLOBALS['accounts'][ (string) $record ] ?? 0;
		return $id ? new WP_User( $id ) : null;
	}
}

// Declares add_filter() and add_action(), which keep what is hooked: the program map is the
// compiled tracks', reached through their filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
// The switch of the shared parts, which each screen and dashboard names itself to while it draws, as the plugin
// loads it before its modules.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
// The checks of the old markup draw the roster's old branch, which stays: every surface on but the Report Cards. The
// real switch, the Report Cards on, is drawn where a check names it.
$report_cards_off = array( 'administrator', 'institution' );
WPCPM_UI::set_live( $report_cards_off );
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-contribution-teams.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
// The forms the tracks compile to: the Hours row is drawn only where a student's form asks hours.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';

// The four original tracks as the site runs them: 150 hours for In Sensei, none for the
// Developer Track (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$GLOBALS['accounts'] = array();

$fail = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       exp: ' . var_export( $expected, true ) . '  got: ' . var_export( $actual, true ) . "\n";
	}
}

/**
 * Draw the page for one visitor, with nothing loaded or registered beforehand.
 *
 * @param int $uid     The signed-in user, or 0 for a visitor who is logged out.
 * @param array $known Script handles another module has already registered.
 * @return string The page.
 */
function page_for( $uid, array $known = array() ) {
	$GLOBALS['uid']        = $uid;
	// The students' cards are drawn on the My students view.
	$_GET['wpcpm_view']    = 'students';
	$GLOBALS['scripts']    = array();
	$GLOBALS['registered'] = array_fill_keys( $known, array( 'src' => 'registered-earlier', 'deps' => array(), 'ver' => false, 'footer' => true ) );

	return WPCPM_Mentors_Dashboard::render( array() );
}

$GLOBALS['users'][7] = new WP_User( 7, 'Visitor', array( 'subscriber' ) );

echo "\n=== The page loads the script that asks a note's Delete ===\n";

$out = page_for( 0 );
ck( 'a visitor who is logged out is sent to log in', false !== strpos( $out, 'Log in to see the students assigned to you.' ) );
ck( 'and the page enqueued wpcpm-forms before it stopped there', in_array( 'wpcpm-forms', $GLOBALS['scripts'], true ) );

$out = page_for( 7 );
ck( 'a signed-in visitor with no student list is told so', false !== strpos( $out, 'This page is for program mentors.' ) );
ck( 'and the page enqueued wpcpm-forms before it stopped there', in_array( 'wpcpm-forms', $GLOBALS['scripts'], true ) );
ck( 'and only once', count( array_keys( $GLOBALS['scripts'], 'wpcpm-forms', true ) ), 1 );

$GLOBALS['umeta'][7][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMEN00000000007';
$GLOBALS['umeta'][7][ WPCPM_Mentors_Sync::META_ACTIVE ]    = '0';
ck( 'a mentor whose mentoring has ended reads that the account is not active, and whom to write to',
	WPCPM_Mentors_Dashboard::not_active_line(),
	'Your mentor account is not active. If you think this is wrong, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.' );
unset( $GLOBALS['umeta'][7] );

page_for( 0 );
ck( 'the script is registered from assets/js/forms.js, at the plugin version, in the footer, when no module has registered it yet',
    $GLOBALS['registered']['wpcpm-forms'] ?? null,
    array( 'src' => 'https://example.test/plugin/assets/js/forms.js', 'deps' => array(), 'ver' => 'test', 'footer' => true ) );

page_for( 0, array( 'wpcpm-forms' ) );
ck( 'and left as the calendar registered it when one has, so the handle stays one script',
    array( $GLOBALS['registered']['wpcpm-forms']['src'] ?? null, in_array( 'wpcpm-forms', $GLOBALS['scripts'], true ) ),
    array( 'registered-earlier', true ) );

echo "\n=== A waiting question tags the row ===\n";

/**
 * One student's card as drawn, by the name its heading prints, or '' when the page has none.
 *
 * @param string $html The page.
 * @param string $name The student's name.
 * @return string
 */
function card_of( $html, $name ) {
	foreach ( explode( '<article class="wpcpm-mentee"', $html ) as $card ) {
		if ( false !== strpos( $card, '<h3 class="wpcpm-mentee__name">' . $name . '</h3>' ) ) {
			return $card;
		}
	}

	return '';
}

echo "\n=== A student's row shows the hours they logged ===\n";

/**
 * One row of a mentor's list, as the mentors sync writes it.
 *
 * @param string $record Students Reports record ID.
 * @param string $name   Student's name.
 * @param string $status Students Reports status.
 * @param string $hours  The Hours cell as the base sends it, or ''.
 * @return array
 */
function mentee( $record, $name, $status, $hours ) {
	return array(
		'record_id' => $record,
		'name'      => $name,
		'status'    => $status,
		'is_past'   => false,
		'hours'     => $hours,
	);
}

/**
 * The Hours row of one student's card, as text, or null when the card has none.
 *
 * @param string $html The page.
 * @param string $name The student's name, as the card's heading prints it.
 * @return string|null
 */
function hours_row( $html, $name ) {
	foreach ( explode( '<article class="wpcpm-mentee"', $html ) as $card ) {
		if ( false === strpos( $card, '<h3 class="wpcpm-mentee__name">' . $name . '</h3>' ) ) {
			continue;
		}

		if ( ! preg_match( '#<span class="wpcpm-mentee__label">(?:<svg.*?</svg>)?Hours</span></th><td class="wpcpm-mentee__value"[^>]*>(.*?)</td>#s', $card, $m ) ) {
			return null;
		}

		return trim( html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
	}

	return null;
}

// Two mentors, each recognized by the Airtable link the sync leaves on the account, and one
// program manager who mentors nobody.
$GLOBALS['users'][30] = new WP_User( 30, 'Mia Mentor' );
$GLOBALS['users'][31] = new WP_User( 31, 'Max Mentor' );
$GLOBALS['users'][50] = new WP_User( 50, 'Pat Administrator' );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMEN00000000001';
$GLOBALS['umeta'][31][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMEN00000000002';
$GLOBALS['manage'] = array( 50 );

// Mia's list. Ada has an account, which the students sync writes her program row on; the others
// have none yet, so their row on Mia's list is all this page has.
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = array(
	mentee( 'recREP00000000001', 'Ada Example', 'In Sensei', '12' ),
	mentee( 'recREP00000000002', 'Bo Example', 'Developer Track', '7.5' ),
	mentee( 'recREP00000000003', 'Cy Example', 'In Sensei', '0' ),
	mentee( 'recREP00000000004', 'Di Example', 'In Sensei', '' ),
);
$GLOBALS['accounts']['recREP00000000001']                    = 41;
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'hours' => '12' );

// Max's list: one student, with an account and a count nobody on Mia's list has.
$GLOBALS['umeta'][31][ WPCPM_Mentors_Sync::META_MENTEES ] = array(
	mentee( 'recREP00000000005', 'Eve Example', 'In Sensei', '99' ),
);
$GLOBALS['accounts']['recREP00000000005']                    = 45;
$GLOBALS['umeta'][45][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'hours' => '99' );

$page = page_for( 30 );

/** The closed row has its own labels; the column head is visual only. */
function summary_of( $html, $name ) {
	$card = card_of( $html, $name );
	preg_match( '#<summary class="wpcpm-mentee__summary">(.*?)</summary>#s', $card, $match );
	return $match[1] ?? '';
}
/** The same row's facts in either drawing: the shared fold's head holds the name first. */
function summary_in( $html, $name ) {
	$at = strpos( $html, $name );
	$at = false === $at ? false : strrpos( substr( $html, 0, $at ), '<summary' );
	return false === $at ? '' : substr( $html, $at, strpos( $html, '</summary>', $at ) - $at );
}
$summary = summary_of( $page, 'Ada Example' );
ck( 'the roster has six span column heads, hidden from screen readers', 1 === preg_match( '#<div class="wpcpm-roster__head" aria-hidden="true"><span>Student</span><span>Team</span><span>Hours</span><span>Calls</span><span>Ends</span><span></span></div>#', $page ) );
ck( 'the list explains its grouping before the filter', strpos( $page, 'Grouped by what they need from you, soonest internship end first.' ) < strpos( $page, 'wpcpm-ui-filter' ) && false !== strpos( $page, 'wpcpm-ui-filter' ) );
ck( 'the filter has All and only groups with students, then the search', array( substr_count( $page, 'data-wpcpm-filter=' ), false !== strpos( $page, 'data-wpcpm-filter="all"' ), strpos( $page, 'wpcpm-ui-filter' ) < strpos( $page, 'id="wpc-student-search"' ) ), array( 2, true, true ) );
ck( 'the server draws the group and its rule without a script', false !== strpos( $page, 'wpcpm-roster__group' ) && false !== strpos( $page, 'No note in the last 30 days, or no note yet.' ) );
// The rule reads notes alone, so a student with a call booked can be in the group: its name says what the rule is.
ck( 'the group and its filter are named after the rule, not after a call (1 January 2027)', array( false !== strpos( $page, '<span class="wpcpm-roster__group-name">No recent note <' ), false !== strpos( $page, 'data-wpcpm-filter="call"><span class="wpcpm-ui-filter__label">No recent note</span>' ), false !== stripos( $page, 'need a call' ) ), array( true, true, false ) );
ck( 'the closed row has a 40px face and its hours bar', array( false !== strpos( $summary, 'wpcpm-face--40' ), false !== strpos( $summary, 'wpcpm-bar__track' ), trim( strip_tags( $summary ) ) !== '' ), array( true, true, true ) );
ck( 'the row has labels for Team, Hours, Last call and Ends', substr_count( $summary, 'class="wpcpm-roster__label"' ), 4 );
ck( 'a row without calls says No call yet', false !== strpos( $summary, 'No call yet' ) );
ck( 'a row without hours or an end date has no invented value', array( false === strpos( summary_of( $page, 'Di Example' ), 'wpcpm-bar' ), false === strpos( $summary, 'wpcpm-ui-whole' ) ), array( true, true ) );
ck( 'empty row values are marked for omission in the phone layout', substr_count( $summary, 'data-wpcpm-empty' ), 2 );
ck( 'the no-target row keeps fractional hours and says no target', false !== strpos( strip_tags( summary_of( $page, 'Bo Example' ) ), '7.5 h, no target' ) );
ck( 'every eligible row offers a secondary note link to its existing field', array( substr_count( $page, 'data-wpcpm-note-link' ), false !== strpos( $summary, 'wpcpm-btn--secondary' ), false !== strpos( $summary, 'href="#wpcpm-note-recREP00000000001"' ) ), array( 4, true, true ) );
ck( 'the note action names its student for a screen reader', false !== strpos( $summary, 'aria-label="Add a note for Ada Example"' ) );
$GLOBALS['deny_note'] = true;
ck( 'a reader without note permission gets no row note action', false === strpos( page_for( 30 ), 'data-wpcpm-note-link' ) );
unset( $GLOBALS['deny_note'] );
$now = time();
$GLOBALS['record_calls']['recREP00000000001'] = array( array( 'start' => $now - 12 * DAY_IN_SECONDS ), array( 'start' => $now - 3 * DAY_IN_SECONDS ) );
ck( 'the newest past call supplies its age even when the store is unsorted', false !== strpos( summary_of( page_for( 30 ), 'Ada Example' ), '3 days ago' ) );
// By the calendar and not by the hour (1.123.160): a call a minute before midnight was yesterday's from midnight on.
$midnight = (int) strtotime( wp_date( 'Y-m-d', $now, WPCPM_Mentor_Availability::viewer_timezone( 30 ) ) . ' ' . WPCPM_Mentor_Availability::viewer_timezone( 30 )->getName() );
$GLOBALS['record_calls']['recREP00000000001'] = array( array( 'start' => $midnight - 60 ) );
ck( 'a call of the evening before reads 1 day ago', false !== strpos( summary_of( page_for( 30 ), 'Ada Example' ), '>1 day ago<' ) );
$GLOBALS['record_calls']['recREP00000000001'] = array( array( 'start' => $midnight ) );
ck( 'a call earlier today reads Today, never 0 days ago', array( false !== strpos( summary_of( page_for( 30 ), 'Ada Example' ), '>Today<' ), false !== strpos( summary_of( page_for( 30 ), 'Ada Example' ), '0 days ago' ) ), array( true, false ) );
$GLOBALS['record_calls']['recREP00000000001'] = array( array( 'start' => $now - 12 * DAY_IN_SECONDS ), array( 'start' => $now - 3 * DAY_IN_SECONDS ) );
$GLOBALS['record_calls']['recREP00000000001'][] = array( 'start' => $now + 5 * DAY_IN_SECONDS );
ck( 'an upcoming booking has its date whole', 1 === preg_match( '#Booked <span class="wpcpm-ui-whole">[^<]+</span>#', summary_of( page_for( 30 ), 'Ada Example' ) ) );
// The next call and the last one each stand under their own name (1.123.160): a booked call was printed as the last.
$call_cells = static function ( $html ) {
	preg_match_all( '#<span class="wpcpm-roster__label">((?:Next|Last) call)</span><span class="wpcpm-roster__value">(.*?)</span></span>#s', summary_in( $html, 'Ada Example' ), $cells );
	return array_combine( $cells[1], array_map( 'strip_tags', $cells[2] ) );
};
$both_live = static function () use ( $call_cells, $report_cards_off ) {
	$old = $call_cells( page_for( 30 ) );
	WPCPM_UI::set_live( array( 'report-cards' ) );
	$new = $call_cells( page_for( 30 ) );
	WPCPM_UI::set_live( $report_cards_off );
	return array( $old, $new );
};
$when_next = wp_date( 'D j M Y', $now + 5 * DAY_IN_SECONDS );
ck( 'a student with one past and one booked call shows both, each under its own name, in both drawings', $both_live(), array( array( 'Next call' => 'Booked ' . $when_next, 'Last call' => '3 days ago' ), array( 'Next call' => $when_next, 'Last call' => '3 days ago' ) ) );
ck( 'in the table the two share the Calls column, so the columns after it keep their places', substr_count( summary_of( page_for( 30 ), 'Ada Example' ), '<span class="wpcpm-roster__calls">' ), 1 );
$GLOBALS['record_calls']['recREP00000000001'] = array( array( 'start' => $now + 9 * DAY_IN_SECONDS ), array( 'start' => $now + 5 * DAY_IN_SECONDS ) );
ck( 'a booked call alone is the next call, the soonest of them, and no last call is claimed', $both_live(), array( array( 'Next call' => 'Booked ' . $when_next ), array( 'Next call' => $when_next ) ) );
$GLOBALS['record_calls']['recREP00000000001'] = array( array( 'start' => $now - 3 * DAY_IN_SECONDS ) );
ck( 'a past call alone is the last call', $both_live(), array( array( 'Last call' => '3 days ago' ), array( 'Last call' => '3 days ago' ) ) );
$GLOBALS['record_calls']['recREP00000000001'] = array();
ck( 'no call at all is still said once, under Last call', $both_live(), array( array( 'Last call' => 'No call yet' ), array( 'Last call' => 'No call yet' ) ) );
unset( $GLOBALS['record_calls'] );
$_GET['wpcpm_student'] = 'recREP00000000001';
ck( 'the student argument opens its row', false !== strpos( card_of( page_for( 30 ), 'Ada Example' ), '<details class="wpcpm-mentee__disclosure" open>' ) );
unset( $_GET['wpcpm_student'] );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['institution'] = 'Example University';
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['team'] = 'Example Core, Example Training';
$school_summary = summary_of( page_for( 30 ), 'Ada Example' );
ck( 'the school is muted below the name, and each team has a tag', array( false !== strpos( $school_summary, '<span class="wpcpm-roster__school">Example University</span>' ), substr_count( $school_summary, 'class="wpcpm-status"' ) ), array( true, 2 ) );
unset( $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['institution'], $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['team'] );

$original_rows = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ];
$original_notes = $GLOBALS['notes'] ?? array();
$group_rows = array();
foreach ( array( array( 'Example Far', 100, 1 ), array( 'Example Near', 10, 1 ), array( 'Example Call Later', 20, 0 ), array( 'Example Call First', 5, 0 ) ) as $i => $spec ) {
	$row = mentee( 'recEXAMPLEGROUP' . $i, $spec[0], 'In Sensei', '12' );
	$row['end'] = gmdate( 'Y-m-d', time() + $spec[1] * DAY_IN_SECONDS );
	$group_rows[] = $row;
	$GLOBALS['notes'][ $row['record_id'] ] = $spec[2];
}
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $group_rows;
$grouped = page_for( 30 );
ck( 'the server orders call, ending and on track, with the soonest end first inside each', strpos( $grouped, '>Example Call First</h3>' ) < strpos( $grouped, '>Example Call Later</h3>' ) && strpos( $grouped, '>Example Call Later</h3>' ) < strpos( $grouped, '>Example Near</h3>' ) && strpos( $grouped, '>Example Near</h3>' ) < strpos( $grouped, '>Example Far</h3>' ) );
ck( 'the ending and on-track bands state their rules', array( false !== strpos( $grouped, 'Internship ends within 60 days.' ), false !== strpos( $grouped, 'Notes are up to date.' ) ), array( true, true ) );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $original_rows;
$GLOBALS['notes'] = $original_notes;
$saved_rows = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ];
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = array();
$empty_roster = page_for( 30 );
ck( 'an empty roster keeps its heading, zero count and All filter', array( false !== strpos( $empty_roster, 'Currently mentoring <span class="wpcpm-group__count">0</span>' ), false !== strpos( $empty_roster, 'data-wpcpm-filter="all"' ), false === strpos( $empty_roster, '<article class="wpcpm-mentee"' ) ), array( true, true, true ) );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $saved_rows;
$_GET['wpcpm_mentor'] = 30;
$admin_roster = page_for( 50 );
ck( 'an Administrator gets neutral grouping words', array( false !== strpos( $admin_roster, 'Grouped by what they need, soonest internship end first.' ), false === strpos( $admin_roster, 'Grouped by what they need from you' ) ), array( true, true ) );
unset( $_GET['wpcpm_mentor'] );


$GLOBALS['waiting'] = array();
$none               = card_of( page_for( 30 ), 'Ada Example' );
ck( 'with no question waiting, the row carries no tag', false === strpos( $none, 'Question waiting' ) );
$GLOBALS['waiting'] = array( 'recREP00000000001' => 2 );
$tagged             = card_of( page_for( 30 ), 'Ada Example' );
ck( 'a student with a question waiting has one tag "Question waiting", its own wpcpm-question-tag and no wpcpm-badge (the theme hides the badges in the summary on wide screens)', 1 === substr_count( $tagged, '<span class="wpcpm-question-tag">Question waiting</span>' ) && false === strpos( $tagged, 'wpcpm-badge--question' ) );
$css_dash = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard.css' );
ck( 'the stylesheet draws the tag with its own rule, not grouped with .wpcpm-badge', 1 === preg_match( '/^\.wpcpm-question-tag \{[^}]*border-radius: var\( --wpc-radius-control \);[^}]*white-space: nowrap;[^}]*\}/m', $css_dash ) && 1 !== preg_match( '/\.wpcpm-badge[^{]*\.wpcpm-question-tag|\.wpcpm-question-tag[^{]*\.wpcpm-badge/', $css_dash ) );
// WCAG 1.4.3 (1 January 2027): the tag took the gray of the line it stands in, 4.31 to 1 on a row in the brand's tint. Its
// own ink is read here, and its tint is laid over each ground a row has: white, the band under the pointer, the tint.
preg_match( '/^\.wpcpm-question-tag \{([^}]*)\}/m', $css_dash, $tag_rule );
preg_match( '/(?<![\w-])color: var\( (--wpcpm-f-[\w-]+) \)/', $tag_rule[1] ?? '', $tag_ink );
preg_match( '/background: rgba\( (\d+), (\d+), (\d+), ([\d.]+) \)/', $tag_rule[1] ?? '', $tag_tint );
$token = static function ( $name ) {
	$found = preg_match( '/' . preg_quote( $name, '/' ) . ': (?:var\( --[\w-]+, )?#([0-9a-f]{6})/', (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/parts.css' ), $m );
	return $found ? array_map( 'hexdec', str_split( $m[1], 2 ) ) : array();
};
$light = static function ( array $color ) {
	$sum = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $part ) {
		$v    = $color[ $i ] / 255;
		$sum += $part * ( $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ) );
	}
	return $sum;
};
$pale = array();
foreach ( array( '--wpcpm-f-surface', '--wpcpm-f-band', '--wpcpm-f-brand-tint' ) as $ground ) {
	$under = $token( $ground );
	$ink   = $token( $tag_ink[1] ?? 'no ink of its own' );
	$ratio = 0;
	if ( array() !== $under && array() !== $ink && isset( $tag_tint[4] ) ) {
		$over = array();
		foreach ( $under as $i => $part ) {
			$over[] = (float) $tag_tint[ $i + 1 ] * (float) $tag_tint[4] + $part * ( 1 - (float) $tag_tint[4] );
		}
		$ratio = ( $light( $over ) + 0.05 ) / ( $light( $ink ) + 0.05 );
	}
	if ( $ratio < 4.5 ) {
		$pale[ $ground ] = round( $ratio, 2 );
	}
}
ck( 'the words of the tag stand out by 4.5 to 1 at least on every ground a row has', $pale, array() );
ck( 'the question tag stays beside the identity before the labeled values', strpos( $tagged, 'Question waiting' ) < strpos( $tagged, 'wpcpm-roster__label' ) && strpos( $tagged, 'Question waiting' ) < strpos( $tagged, '</summary>' ) );
ck( 'and another student\'s row carries none', false === strpos( card_of( page_for( 30 ), 'Bo Example' ), 'Question waiting' ) );
ck( 'the list is drawn once, inside the notes container (the theme\'s grid places that block), first, before the notes heading', 1 === substr_count( $tagged, '<!-- questions recREP00000000001 -->' ) && 1 === substr_count( $tagged, '<section class="wpcpm-notes"><!-- questions recREP00000000001 --><h4 class="wpcpm-notes__title">' ) && strpos( $tagged, '</summary>' ) < strpos( $tagged, '<!-- questions' ) );
$GLOBALS['notes'] = array( 'recREP00000000001' => 2 );
ck( 'a waiting question adds no note-count column to the closed row', substr_count( summary_of( page_for( 30 ), 'Ada Example' ), '2 notes' ), 0 );
$GLOBALS['notes'] = array();
$GLOBALS['waiting'] = array();

ck( 'a track with a target shows the hours against it', hours_row( $page, 'Ada Example' ), '12 of 150' );
ck( 'a track with no target shows the hours alone', hours_row( $page, 'Bo Example' ), '7.5 h' );
ck( 'and never a denominator of nothing', strpos( $page, ' of 0' ), false );
ck( 'zero hours is a count, not a gap', hours_row( $page, 'Cy Example' ), '0 of 150' );
ck( 'a student nobody has logged for reads as the card\'s own gap, never as zero', hours_row( $page, 'Di Example' ), 'Not set' );

// **The account first, the mentee row second**, the order the Institution Dashboard reads the
// same two copies of the same cell in: the account's row is the fresher of the two when a student
// saves their own hours between runs of the two syncs.
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['hours'] = '5';

ck( 'the account\'s copy is preferred over the mentee row\'s', hours_row( page_for( 30 ), 'Ada Example' ), '12 of 150' );

$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ]['hours'] = '0';

ck( 'and a count cleared to 0 there wins rather than falling through to the older one', hours_row( page_for( 30 ), 'Ada Example' ), '0 of 150' );

// Under the real switch the Report Cards are on: the roster is its on drawing, the switch's class on its root, and not
// the drawing with every surface off.
WPCPM_UI::set_live( array() );
$card_off = page_for( 30 );
WPCPM_UI::set_live( array( 'administrator', 'institution', 'report-cards' ) );
$card_hand = page_for( 30 );
WPCPM_UI::set_live( null );
$card_real = page_for( 30 );
ck( 'under the real switch the roster is its on drawing, with the switch\'s class on its root', array(
	WPCPM_UI::live(),
	$card_real === $card_hand,
	$card_real === $card_off,
	false !== strpos( $card_real, '<div class="wpcpm-dashboard wpcpm-mentor wpcpm-mentor--students wpcpm-ui-on">' ),
	preg_match( '/wpcpm-ui-/', $card_real ),
), array( array( 'administrator', 'institution', 'report-cards' ), true, false, true, 1 ) );
WPCPM_UI::set_live( $report_cards_off );

echo "\n--- The count the card shows, read on its own (the abilities read it too) ---\n";

// The reader is the card's own choice, moved out so that what the abilities give for a student's hours is
// the number the card prints, and nothing else of the account's program row, where a person's fields are.
$ada = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0];
ck( 'the account\'s count wins when the account holds one, even 0, over the list\'s 5', WPCPM_Mentors_Dashboard::logged_count( $ada ), '0' );
ck( 'and the card prints that same count', hours_row( page_for( 30 ), 'Ada Example' ), '0 of 150' );
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ]['hours'] = '';
ck( 'an account\'s count that is empty falls through to the list\'s', WPCPM_Mentors_Dashboard::logged_count( $ada ), '5' );
ck( 'and the card prints that one', hours_row( page_for( 30 ), 'Ada Example' ), '5 of 150' );
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ]['hours'] = '12';
ck( 'the account\'s fresher count', WPCPM_Mentors_Dashboard::logged_count( $ada ), '12' );
ck( 'a student with no account has the list\'s count, and one nobody has logged for has none', array(
	WPCPM_Mentors_Dashboard::logged_count( $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][1] ),
	WPCPM_Mentors_Dashboard::logged_count( $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][3] ),
	WPCPM_Mentors_Dashboard::logged_count( array() ),
), array( '7.5', '', '' ) );
ck( 'an account the caller has already resolved is not looked for again: none reads the list\'s count, the account given reads its own', array(
	WPCPM_Mentors_Dashboard::logged_count( $ada, null ),
	WPCPM_Mentors_Dashboard::logged_count( $ada, new WP_User( 41 ) ),
), array( '5', '12' ) );
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'hours' => '12', 'name' => 'Ada Example', 'email' => 'ada@example.test', 'accessibility' => 'Needs example', 'tutor' => 'Tutor Example' );
$count = WPCPM_Mentors_Dashboard::logged_count( $ada );
ck( 'what comes back is the count and nothing of the program row it was read beside: a string of the number alone', array( $count, is_string( $count ), 1 === preg_match( '/^[0-9.]*$/', $count ) ), array( '12', true, true ) );
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'hours' => array( 'Ada Example' ) );
ck( 'a count that is no scalar is none', WPCPM_Mentors_Dashboard::logged_count( $ada ), '5' );
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'hours' => '12' );
ck( 'and a list row whose count is no scalar has none', WPCPM_Mentors_Dashboard::logged_count( array( 'record_id' => 'recREP00000000099', 'hours' => array( '12' ) ) ), '' );
ck( 'the card, drawn after all of this, is the card as it was', array( hours_row( page_for( 30 ), 'Ada Example' ), hours_row( page_for( 30 ), 'Bo Example' ), hours_row( page_for( 30 ), 'Cy Example' ), hours_row( page_for( 30 ), 'Di Example' ) ), array( '12 of 150', '7.5 h', '0 of 150', 'Not set' ) );

// **The target follows the status the card prints**, the mentor list's, which is what the Program
// row above the Hours row names. In the hours between the two syncs the account's copy can name
// another track, and a target taken from it would put "of 150" beside a track the card says has
// none, or leave it off one the card says has 150. The count itself still reads the account first.
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'Developer Track', 'hours' => '12' );

ck( 'the target comes from the status the card prints, not from the account\'s track', hours_row( page_for( 30 ), 'Ada Example' ), '12 of 150' );

$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ]           = array( 'program' => 'In Sensei', 'hours' => '12' );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['status'] = 'Developer Track';

ck( 'so a card naming the Developer Track shows no target, whatever the account says', hours_row( page_for( 30 ), 'Ada Example' ), '12 h' );

$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['status'] = 'In Sensei';
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['hours']  = '12';

// **A track whose form asks no Hours question draws no Hours row.** Nobody can log hours for its
// students, so the card's "Not set" there would be a gap nobody could ever fill. The test is the
// one the student's own hours box asks: whether the form of the track the card prints has an Hours
// question. A track may have no hours at all, so the card draws less, and nothing asks for one.
$dev_form = $GLOBALS['opts'][ WPCPM_Tracks::OPT_FIELDS_PREFIX . 'dev' ];
unset( $GLOBALS['opts'][ WPCPM_Tracks::OPT_FIELDS_PREFIX . 'dev' ]['Hours'] );
WPCPM_Tracks::flush();

$no_hours = page_for( 30 );

ck( 'a track with no Hours question draws its student\'s card with no Hours row',
	array( false !== strpos( $no_hours, '<h3 class="wpcpm-mentee__name">Bo Example</h3>' ), hours_row( $no_hours, 'Bo Example' ) ),
	array( true, null ) );
// In the shared drawing a phone's row holds no hours, so a count such a student has is in the opened card, for a phone alone.
WPCPM_UI::set_live( array( 'report-cards' ) );
$hours_cards = page_for( 30 );
WPCPM_UI::set_live( $report_cards_off );
preg_match_all( '#<tr role="row"( class="wpcpm-mentee__fact")?><th[^>]*>Hours</th><td[^>]*>(.*?)</td>#s', $hours_cards, $hours_rows, PREG_SET_ORDER );
ck( 'on the parts that count is a phone\'s row of the card, and the other students\' hours are every screen\'s', array_map( static function ( $row ) { return array( '' !== $row[1], strip_tags( $row[2] ) ); }, $hours_rows ), array( array( false, '12 of 150' ), array( true, '7.5 h' ), array( false, '0 of 150' ), array( false, 'Not set' ) ) );
ck( 'and a track that asks it still draws the row', hours_row( $no_hours, 'Ada Example' ), '12 of 150' );

// Asked of the printed status's track again, not the account's.
$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'Developer Track', 'hours' => '12' );

ck( 'and the question is asked of the track the card prints, not of the account\'s', hours_row( page_for( 30 ), 'Ada Example' ), '12 of 150' );

$GLOBALS['umeta'][41][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'program' => 'In Sensei', 'hours' => '12' );
$GLOBALS['opts'][ WPCPM_Tracks::OPT_FIELDS_PREFIX . 'dev' ] = $dev_form;
WPCPM_Tracks::flush();

// The words are the Institution Dashboard's, from the one place both pages take them, so the two
// cannot come to print the same count two ways.
$sources = array(
	(string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php' ),
	(string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster-view.php' ),
);

ck( 'the row and the Institution Dashboard\'s cell both take their words from the program map',
	array( substr_count( $sources[0], 'WPCPM_Program::hours_text( $' ), substr_count( $sources[1], 'WPCPM_Program::hours_text( $' ) ),
	array( 1, 1 ) );

// Escaped like every other value on the card: a Number column cannot hold markup today, but a
// field type changed in the base can.
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][1]['hours'] = '<b>7</b>';
$escaped = page_for( 30 );

ck( 'a value carrying markup is escaped, not rendered', array( strpos( $escaped, '<b>7</b>' ), false !== strpos( $escaped, '&lt;b&gt;7&lt;/b&gt;' ) ), array( false, true ) );

$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][1]['hours'] = '7.5';

echo "\n=== A quiet student's line, at the top of their card (Release B, the trial's F2, parked items 11 and 16) ===\n";

$GLOBALS['quiet']          = array( 41 => true );
WPCPM_Student_Flags::$asked = array();
WPCPM_Student_Flags::$lines = array();
$quiet_page                = page_for( 30 );
$ada_card                  = '';
foreach ( explode( '<article class="wpcpm-mentee"', $quiet_page ) as $card ) {
	if ( false !== strpos( $card, '<h3 class="wpcpm-mentee__name">Ada Example</h3>' ) ) {
		$ada_card = $card;
	}
}
ck( 'quiet_line_above_details: the line is the card\'s first content, in a band of its own above the body, out of the two-column grid that put it under the details table', array(
	1 === preg_match( '#</summary><div class="wpcpm-mentee__body wpcpm-mentee__quiet"><div class="wpcpm-quiet__notice"><!-- quiet 41 --></div></div><div class="wpcpm-mentee__body">#', $ada_card ),
	substr_count( $quiet_page, 'wpcpm-mentee__quiet' ),
) , array( true, 1 ) );
ck( 'one_talked_decision_per_page: the button is decided once for the page, and every quiet line is handed that answer', array( WPCPM_Student_Flags::$asked, WPCPM_Student_Flags::$lines ), array( array( 30 ), array( array( 41, true ) ) ) );
ck( 'a closed card stays closed with a quiet line', 1 === preg_match( '#<details class="wpcpm-mentee__disclosure">#', $ada_card ), true );
$GLOBALS['said'] = 41;
$said_page = page_for( 30 );
foreach ( explode( '<article class="wpcpm-mentee"', $said_page ) as $card ) {
	if ( false !== strpos( $card, '<h3 class="wpcpm-mentee__name">Ada Example</h3>' ) ) {
		$ada_card = $card;
	}
}
ck( 'talked_opens_card: after a press for a student their card is drawn open, so the line saying it was noted is on screen where the press was made', 1 === preg_match( '#<details class="wpcpm-mentee__disclosure" open>#', $ada_card ), true );
unset( $GLOBALS['said'], $GLOBALS['quiet'] );

echo "\n=== Only the mentor's own students ===\n";

// A mentor who edits the URL to name another mentor's list is not a manager, so the argument is
// never read: the page is drawn from their own list, and no other student's hours reach it.
$_GET['wpcpm_mentor'] = '31';
$crafted              = page_for( 30 );

ck( 'a mentor who asks for another mentor\'s list is shown their own', array( false !== strpos( $crafted, 'Ada Example' ), strpos( $crafted, 'Eve Example' ) ), array( true, false ) );
ck( 'and none of the other mentor\'s student\'s hours', strpos( $crafted, '99 of 150' ), false );

// The same argument from a program manager is the inspection the switcher exists for.
$inspected = page_for( 50 );

ck( 'a program manager inspecting that mentor sees that mentor\'s student and hours', hours_row( $inspected, 'Eve Example' ), '99 of 150' );
ck( 'and nobody else\'s', strpos( $inspected, 'Ada Example' ), false );

unset( $_GET['wpcpm_mentor'] );

echo "\n=== A student waiting to graduate keeps their course ===\n";

/**
 * One row of one student's card, as markup, or null when the card has no such row.
 *
 * @param string $html  The page.
 * @param string $name  The student's name, as the card's heading prints it.
 * @param string $label The row's label.
 * @return string|null
 */
function card_row( $html, $name, $label ) {
	foreach ( explode( '<article class="wpcpm-mentee"', $html ) as $card ) {
		if ( false === strpos( $card, '<h3 class="wpcpm-mentee__name">' . $name . '</h3>' ) ) {
			continue;
		}

		if ( ! preg_match( '#<span class="wpcpm-mentee__label">(?:<svg.*?</svg>)?' . preg_quote( $label, '#' ) . '</span></th><td class="wpcpm-mentee__value"[^>]*>(.*?)</td>#s', $card, $m ) ) {
			return null;
		}

		return trim( $m[1] );
	}

	return null;
}

/**
 * The badge one student's card wears beside their name.
 *
 * @param string $html The page.
 * @param string $name The student's name.
 * @return string|null
 */
function summary_badge( $html, $name ) {
	return preg_match( '#(<span class="wpcpm-status">Pending graduation</span>)#', summary_of( $html, $name ), $m ) ? $m[1] : null;
}

// A third mentor, whose students are all waiting to graduate. Each account remembers the track the
// students sync last saw on it, or nothing, and the list says Pending graduation for all three.
$GLOBALS['users'][32] = new WP_User( 32, 'Nia Mentor' );
$GLOBALS['umeta'][32][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMEN00000000003';
$GLOBALS['umeta'][32][ WPCPM_Mentors_Sync::META_MENTEES ]   = array(
	mentee( 'recREP00000000006', 'Gus Example', 'Pending graduation', '12' ),
	mentee( 'recREP00000000007', 'Hana Example', 'Pending graduation', '20' ),
	mentee( 'recREP00000000008', 'Ian Example', 'Pending graduation', '5' ),
);
$GLOBALS['accounts']['recREP00000000006'] = 46;
$GLOBALS['accounts']['recREP00000000007'] = 47;
$GLOBALS['accounts']['recREP00000000008'] = 48;
$GLOBALS['umeta'][46] = array( WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'Pending graduation', 'hours' => '12' ), WPCPM_Students_Sync::META_COURSE => 'Developer Track' );
$GLOBALS['umeta'][47] = array( WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'Pending graduation', 'hours' => '20' ), WPCPM_Students_Sync::META_COURSE => 'In Sensei 50h' );
$GLOBALS['umeta'][48] = array( WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'Pending graduation', 'hours' => '5' ), WPCPM_Students_Sync::META_COURSE => '' );

$pending = page_for( 32 );
$badge   = '<span class="wpcpm-badge wpcpm-badge--pending">Pending graduation</span>';
$link    = static function ( $status ) {
	return '<a href="' . WPCPM_Program::course_url( $status ) . '" target="_blank" rel="noopener noreferrer">' . WPCPM_Program::label( $status ) . '</a>';
};

ck( 'the Developer Track has a course to link to, so the checks below can see it', '' !== WPCPM_Program::course_url( 'Developer Track' ), true );
ck( 'a pending Developer Track student\'s Program row names and links the course, as a current student\'s does, with the Pending graduation badge beside it',
	card_row( $pending, 'Gus Example', 'Program' ), $link( 'Developer Track' ) . ' ' . $badge );
ck( 'the Team cell carries the Pending graduation tag', summary_badge( $pending, 'Gus Example' ), '<span class="wpcpm-status">Pending graduation</span>' );
ck( 'and the hours are read against the Developer Track, which has no target', hours_row( $pending, 'Gus Example' ), '12 h' );
ck( 'a pending 50-hour student keeps their course and its target',
	array( card_row( $pending, 'Hana Example', 'Program' ), hours_row( $pending, 'Hana Example' ) ),
	array( $link( 'In Sensei 50h' ) . ' ' . $badge, '20 of 50' ) );
ck( 'a pending student with no known course shows Pending graduation alone, with no link',
	array( card_row( $pending, 'Ian Example', 'Program' ), hours_row( $pending, 'Ian Example' ), summary_badge( $pending, 'Ian Example' ) ),
	array( 'Pending graduation', '5 h', '<span class="wpcpm-status">Pending graduation</span>' ) );

// Paused is on no track and keeps no course, whatever the account remembers.
$GLOBALS['umeta'][32][ WPCPM_Mentors_Sync::META_MENTEES ][0]['status'] = 'Paused';

ck( 'a paused student\'s Program row still says Paused, with no course', card_row( page_for( 32 ), 'Gus Example', 'Program' ), 'Paused' );

$GLOBALS['umeta'][32][ WPCPM_Mentors_Sync::META_MENTEES ][0]['status'] = 'Pending graduation';

echo "\n=== A manager's switcher ===\n";

// Five mentors, as the queries hand them over, and as `all_mentors()` orders them byte by byte:
// Mentor 10 before Mentor 2, and Ágata after every unaccented name.
$GLOBALS['users'][33] = new WP_User( 33, 'Ágata Mentor' );
$GLOBALS['users'][34] = new WP_User( 34, 'Mentor 10' );
$GLOBALS['users'][35] = new WP_User( 35, 'Mentor 2' );
$GLOBALS['listed']    = array( $GLOBALS['users'][30], $GLOBALS['users'][31], $GLOBALS['users'][33], $GLOBALS['users'][34], $GLOBALS['users'][35] );
$_GET['wpcpm_mentor'] = '31';
$switched             = page_for( 50 );

unset( $_GET['wpcpm_mentor'] );
$GLOBALS['listed'] = array();

// The Report Card in the frame draws the compact control, as the Institution Dashboard does.
preg_match( '#<select class="wpcpm-ui-viewing__box" name="wpcpm_mentor" id="wpcpm-mentor-switcher" autocomplete="off"[^>]*>(.*?)</select>#s', $switched, $list );
preg_match_all( '#<option value="(\d+)"( selected=\'selected\')?>([^<]*)</option>#', $list[1] ?? '', $entries, PREG_SET_ORDER );

ck( 'a manager\'s Mentor Report Card draws the switcher, every mentor A to Z', array_column( $entries, 3 ), array( 'Ágata Mentor', 'Max Mentor', 'Mentor 2', 'Mentor 10', 'Mia Mentor' ) );
ck( 'with the mentor being viewed selected, and only that one', array_column( array_filter( $entries, function ( $entry ) { return '' !== $entry[2]; } ), 1 ), array( '31' ) );
ck(
	'with the one field that finds and picks a mentor, the note for screen readers, and the page loads the script that makes the field work',
	array(
		false !== strpos( $switched, 'role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="wpcpm-mentor-switcher-list" autocomplete="off" spellcheck="false" placeholder="Find a mentor"' ),
		false !== strpos( $switched, '<span class="screen-reader-text" id="wpcpm-mentor-switcher-note">Only Administrators see this control. Choosing a mentor opens their page.</span>' ),
		in_array( 'wpcpm-switcher', $GLOBALS['scripts'], true ),
	),
	array( true, true, true )
);

echo "\n=== Finding a mentor: a login, an address or a WordPress.org profile address ===\n";

// The one lookup `wp wpcredits mentor` and the abilities share. The accounts are invented, on example.test.
$GLOBALS['users'][81]             = new WP_User( 81, 'Display Eighty-One', array( 'wpcpm_mentor' ) );
$GLOBALS['users'][81]->user_login = 'mentor-find-example';
$GLOBALS['users'][81]->user_email = 'Mentor-Find@example.test';
$GLOBALS['users'][82]             = new WP_User( 82, 'Display Eighty-Two', array( 'wpcpm_mentor' ) );
$GLOBALS['users'][82]->user_login = 'mentor-other-example';
$GLOBALS['users'][82]->user_email = 'mentor-other@example.test';
$GLOBALS['users'][83]             = new WP_User( 83, 'Display Eighty-Three', array() );
$GLOBALS['users'][83]->user_login = 'mentor-find@example.test';
$GLOBALS['users'][83]->user_email = 'login-first@example.test';

$found = static function ( $needle ) {
	$user = WPCPM_Mentors_Dashboard::find_mentor( $needle );
	return null === $user ? null : $user->ID;
};

ck( 'a login finds its account', $found( 'mentor-find-example' ), 81 );
ck( 'an email address finds its account, in any case', array( $found( 'MENTOR-FIND@EXAMPLE.TEST' ), $found( 'MENTOR-OTHER@example.test' ) ), array( 81, 82 ) );
ck( 'but a login is tried first, so an address that is also a login finds the login\'s account', $found( 'mentor-find@example.test' ), 83 );
ck( 'a WordPress.org profile address finds the account whose login is the username in it', $found( 'https://profiles.wordpress.org/mentor-find-example/' ), 81 );
ck( 'and so does a bare @handle, in any case', array( $found( '@Mentor-Other-Example' ), $found( 'profiles.wordpress.org/mentor-other-example/profile' ) ), array( 82, 82 ) );
ck( 'a record ID is no login, address or username here: the lookup is the command\'s own', $found( 'recMENT0000000001' ), null );
ck( 'nobody is null, not false, so a caller can type it', array( $found( 'nobody-example' ), $found( 'nobody@example.test' ), $found( 'https://profiles.wordpress.org/nobody-example/' ) ), array( null, null, null ) );
ck( 'and so is nothing, or something that is no text', array( $found( '' ), $found( null ), $found( array( 'mentor-find-example' ) ) ), array( null, null, null ) );
ck( 'an account\'s students are the list the mentors sync keeps, or none', array( count( WPCPM_Mentors_Dashboard::get_mentees( 81 ) ), WPCPM_Mentors_Dashboard::get_mentees( 82 ) ), array( 0, array() ) );

// A name with a letter a WordPress.org username cannot hold is not a username with the letter dropped
// (1.123.48): "Éxample-example" is not tried as "xample-example", the login of someone else. A username, an @handle and a
// profile address whole are tried, as they always were.
$GLOBALS['users'][84]             = new WP_User( 84, 'Display Eighty-Four', array( 'wpcpm_mentor' ) );
$GLOBALS['users'][84]->user_login = 'xample-example';
$GLOBALS['users'][84]->user_email = 'xample-mentor@example.test';

ck( 'a name with an accented first letter does not find the account named without it', array( $found( "\u{00C9}xample-example" ), $found( "\u{00C9}XAMPLE-EXAMPLE" ), $found( ' ' . "\u{00C9}xample-example" . ' ' ) ), array( null, null, null ) );
ck( 'nor does a profile address whose username holds one', array( $found( "https://profiles.wordpress.org/\u{00C9}xample-example/" ), $found( "profiles.wordpress.org/\u{00C9}xample-example/profile" ) ), array( null, null ) );
ck( 'while the username itself, an @handle and a profile address with it whole find it, in any case', array( $found( 'xample-example' ), $found( '@Xample-Example' ), $found( 'https://profiles.wordpress.org/xample-example/' ), $found( 'profiles.wordpress.org/XAMPLE-EXAMPLE/profile' ) ), array( 84, 84, 84, 84 ) );
ck( 'the username a lookup tries: whole, or a profile address\'s, and none for a name', array(
	WPCPM_Mentors_Sync::typed_username( 'mentor-find-example' ),
	WPCPM_Mentors_Sync::typed_username( '  @Mentor-Find-Example ' ),
	WPCPM_Mentors_Sync::typed_username( 'https://profiles.wordpress.org/mentor-find-example/' ),
	WPCPM_Mentors_Sync::typed_username( 'profiles.wordpress.org/mentor-find-example/profile?x=1#y' ),
	WPCPM_Mentors_Sync::typed_username( 'mentor-find-example/profile' ),
	WPCPM_Mentors_Sync::typed_username( 'https://profiles.wordpress.org/mentor-find-example/profile/edit/group/1/' ),
	WPCPM_Mentors_Sync::typed_username( 'https://profiles.wordpress.org' . '/profile/edit/group/1/' ),
	WPCPM_Mentors_Sync::typed_username( "\u{00C9}xample-example/profile" ),
	WPCPM_Mentors_Sync::typed_username( "\u{00C9}xample-example" ),
	WPCPM_Mentors_Sync::typed_username( 'Ada Example' ),
	WPCPM_Mentors_Sync::typed_username( 'https://profiles.wordpress.org/%C3%89xample-example/' ),
	WPCPM_Mentors_Sync::typed_username( '' ),
	WPCPM_Mentors_Sync::typed_username( null ),
), array( 'mentor-find-example', 'mentor-find-example', 'mentor-find-example', 'mentor-find-example', 'mentor-find-example', 'mentor-find-example', '', '', '', '', '', '', '' ) );

unset( $GLOBALS['users'][81], $GLOBALS['users'][82], $GLOBALS['users'][83], $GLOBALS['users'][84] );

// The real reader fences the disclosure; the stores here return only the two records it asks for.
class WPCPM_Enrollments {
	public static function find_by_key( $key ) { $GLOBALS['access_reads'][] = $key; return 'recREP00000000001' === $key ? 1 : 0; }
	public static function get( $post ) { return $GLOBALS['access_record']; }
}
class WPCPM_Mentor_Records {
	public static function find_by_key( $key ) { return 'recMEN00000000001' === $key ? 2 : 0; }
	public static function get( $post ) { return $GLOBALS['access_mentor']; }
}
function user_can( $user, $cap ) { return in_array( (int) $user->ID, $GLOBALS['manage'], true ); }
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-members.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';

$GLOBALS['access_reads'] = array();
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['accessibility'] = '<p>Copy needs & details</p>';
$off_page = page_for( 30 );
ck( 'with the setting off the card draws the escaped copy disclosure', card_row( $off_page, 'Ada Example', 'Accessibility needs' ), '&lt;p&gt;Copy needs &amp; details&lt;/p&gt;' );
ck( 'with the setting off the empty disclosure still means None', card_row( $off_page, 'Bo Example', 'Accessibility needs' ), 'None' );
ck( 'with the setting off drawing the card reads no enrollment', $GLOBALS['access_reads'], array() );
// Pinned with the group's name of before 1 January 2027, the one word of this drawing that changed.
ck( 'the off card drawing stays pinned', md5( str_replace( 'No recent note', 'Need a call', $off_page ) ), '2fcc82151e36d1b65ab58e10d3073526' );
// The release surface owns the new roster drawing.
WPCPM_UI::set_live( array( 'report-cards' ) );
$parts_page = page_for( 30 );
ck( 'the live roster draws shared items', false !== strpos( $parts_page, 'wpcpm-mentee wpcpm-ui-item' ), true );
ck( 'student folds use the shared fold head', false !== strpos( $parts_page, 'wpcpm-mentee__summary wpcpm-ui-fold__head' ), true );
ck( 'program details use the shared key and value table', false !== strpos( $parts_page, 'wpcpm-ui-table--keyvalue' ), true );
ck( 'the bulk control is one toggle', array( substr_count( $parts_page, 'data-wpcpm-roster-toggle' ), substr_count( $parts_page, 'data-wpcpm-collapse' ) ), array( 1, 0 ) );
ck( 'the new roster differs from the pinned drawing', $parts_page === $off_page, false );
// Gate B, 18 Dec (owner: "Make it match the rest of the UI design to match its importance"): in a list row the action
// is the quiet button (design 2.1, the row action rule), so each row's Add a note is quiet on the parts, the 40px box of
// every button there; with the parts off the row keeps today's secondary button.
ck( 'on the parts each row\'s Add a note is the quiet row action; off the parts it stays the secondary button', array(
	substr_count( $parts_page, 'data-wpcpm-note-link' ),
	preg_match_all( '#<a class="wpcpm-btn wpcpm-btn--quiet" href="\#wpcpm-note-[^"]*"[^>]*data-wpcpm-note-link#', $parts_page ),
	preg_match_all( '#<a class="wpcpm-btn wpcpm-btn--secondary" href="\#wpcpm-note-[^"]*"[^>]*data-wpcpm-note-link#', $off_page ),
), array( 4, 4, 4 ) );
// 1 January 2027: the link stood in the row's summary, one control in another (WCAG 4.1.2). It stands after the fold, in the
// same row; the facts end in an empty box that holds its words, so the row keeps its room and the sheet lays it there.
$in_row = static function ( $html, $name ) {
	$at = strpos( $html, '<span class="wpcpm-ui-fold__title">' . $name . '</span>' );
	return false === $at ? '' : substr( $html, $at, strpos( $html, '</article>', $at ) - $at );
};
$note_row = $in_row( $parts_page, 'Ada Example' );
$note_cut = (int) strpos( $note_row, '</summary>' );
ck( 'on the parts Add a note stands after the row\'s fold, never in its summary, and the facts end in its room', array(
	1 === preg_match( '#</details><span class="wpcpm-roster__action"><a class="wpcpm-btn wpcpm-btn--quiet" href="\#wpcpm-note-recREP00000000001" aria-label="Add a note for Ada Example"[^>]*>Add a note</a></span>$#', $note_row ),
	preg_match_all( '#<(?:a|button|input|select|textarea)\b#', substr( $note_row, 0, $note_cut ) ),
	1 === preg_match( '#<span class="wpcpm-roster__room" data-words="Add a note"></span></span></span><span class="wpcpm-ui-fold__chev"#', substr( $note_row, 0, $note_cut ) ),
	substr_count( $parts_page, '<span class="wpcpm-roster__room" data-words="Add a note"></span>' ),
), array( true, 0, true, 4 ) );
$GLOBALS['deny_note'] = true;
$no_notes = page_for( 30 );
ck( 'on the parts a reader without note permission gets no link and no words for one', array( substr_count( $no_notes, 'data-wpcpm-note-link' ), substr_count( $no_notes, 'wpcpm-roster__action' ), substr_count( $no_notes, 'data-words' ) ), array( 0, 0, 0 ) );
unset( $GLOBALS['deny_note'] );
$question_record = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['record_id'];
$GLOBALS['waiting'][ $question_record ] = 1;
$identity_row = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0];
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['institution'] = 'Example University';
$identity_parts = page_for( 30 );
ck( 'the shared fold retains its portrait, school and waiting question', array( false !== strpos( $identity_parts, 'wpcpm-ui-fold__portrait' ), false !== strpos( $identity_parts, 'wpcpm-roster__school' ), false !== strpos( $identity_parts, 'wpcpm-question-tag' ) ), array( true, true, true ) );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['start'] = '2026-01-02';
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['end'] = '2026-12-17';
$GLOBALS['opts']['date_format'] = 'M j, Y';
$dated_parts = page_for( 30 );
ck( 'the shared program details keep each date whole', false !== strpos( $dated_parts, WPCPM_UI::whole( date_i18n( get_option( 'date_format' ), strtotime( '2026-01-02' ) ) ) . ' to ' . WPCPM_UI::whole( date_i18n( get_option( 'date_format' ), strtotime( '2026-12-17' ) ) ) ), true );
unset( $GLOBALS['opts']['date_format'] );
unset( $GLOBALS['waiting'][ $question_record ] );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0] = $identity_row;
$roster_draw = new ReflectionMethod( 'WPCPM_Mentors_Dashboard', 'render_students' );
if ( PHP_VERSION_ID < 80100 ) {
	$roster_draw->setAccessible( true );
}
$draw_roster = static function () use ( $roster_draw ) {
	ob_start();
	$roster_draw->invoke( null, $GLOBALS['users'][30], WPCPM_Mentors_Dashboard::get_mentees( 30 ) );
	return ob_get_clean();
};
WPCPM_UI::enter( 'administrator' );
WPCPM_UI::set_live( array( 'administrator', 'report-cards' ) );
ck( 'another live surface keeps the old roster', strpos( $draw_roster(), 'wpcpm-mentee wpcpm-ui-item' ), false );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'report-cards' ) );
$past_mentees = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ];
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['is_past'] = true;
$past_parts = page_for( 30 );
ck( 'past students use a closed shared fold', false !== strpos( $past_parts, '<details class="wpcpm-group__disclosure wpcpm-ui-fold wpcpm-ui-fold--inner">' ), true );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $past_mentees;
// The fold a note or "We've already talked" returns to stays open: a fragment never reaches the server.
$fold_open_for = static function ( $html, $record ) {
	$at = strpos( $html, $record );
	$d  = false === $at ? false : strpos( $html, '<details class="wpcpm-mentee__disclosure', $at );
	return false === $d ? null : false !== strpos( substr( $html, $d, strpos( $html, '>', $d ) - $d ), ' open' );
};
$focus_a = (string) $past_mentees[0]['record_id'];
$focus_b = (string) $past_mentees[1]['record_id'];
$_GET['wpcpm_student'] = $focus_b;
$focus_parts = page_for( 30 );
ck( 'the live roster opens the focused student\'s fold and leaves another closed', array( count( $past_mentees ) > 1, $fold_open_for( $focus_parts, $focus_b ), $fold_open_for( $focus_parts, $focus_a ) ), array( true, true, false ) );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['is_past'] = true;
$_GET['wpcpm_student'] = $focus_a;
$focus_past = page_for( 30 );
ck( 'the live roster opens Past students and the fold of a focused past student', array( false !== strpos( $focus_past, '<details class="wpcpm-group__disclosure wpcpm-ui-fold wpcpm-ui-fold--inner" open>' ), $fold_open_for( $focus_past, $focus_a ) ), array( true, true ) );
unset( $_GET['wpcpm_student'] );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $past_mentees;
// A detail with no value reads Not set, marked empty, in the key and value table.
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['institution'] = '';
ck( 'a student with no school reads Not set in an empty cell', 1 === preg_match( '/<td class="[^"]*wpcpm-ui-cell--empty[^"]*" role="cell"[^>]*>Not set<\/td>/', page_for( 30 ) ), true );
// A name is a name even when it reads as false in PHP.
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ][0]['name'] = '0';
ck( 'a student named 0 keeps the name', array( false !== strpos( page_for( 30 ), '<span class="wpcpm-ui-fold__title">0</span>' ) ), array( true ) );
$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $past_mentees;
WPCPM_UI::set_live( array() );
ck( 'switching the surface off restores every byte', md5( page_for( 30 ) ), md5( $off_page ) );
WPCPM_UI::set_live( $report_cards_off );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$kept_mentees = $GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ];
	$long_mentees = array();
	$kept_calls = $GLOBALS['record_calls'] ?? array();
	$kept_name = $GLOBALS['users'][30]->display_name;
	$GLOBALS['users'][30]->display_name = 'Examplementorwithaveryveryverylongnamexy';
	for ( $index = 0; $index < 19; ++$index ) {
		$long_row = $kept_mentees[0];
		$long_row['record_id'] = 'recEXAMPLE' . str_pad( (string) $index, 7, '0', STR_PAD_LEFT );
		$long_row['name'] = 'Examplestudentwithaveryveryverylongnamex';
		$long_row['email'] = 'averyveryveryverylongmailboxname1234@example.org';
		$long_row['is_past'] = $index >= 13;
		$long_mentees[] = $long_row;
		if ( $index < 4 ) {
			$GLOBALS['record_calls'][ $long_row['record_id'] ] = array( array( 'start' => time() + ( $index + 1 ) * DAY_IN_SECONDS, 'end' => time() + ( $index + 1 ) * DAY_IN_SECONDS + HOUR_IN_SECONDS ) );
		}
	}
	$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $long_mentees;
	WPCPM_UI::set_live( array( 'report-cards' ) );
	wpcpm_layout_keep( 'Mentor students, shared parts, long', page_for( 30 ), 'mentor' );
	WPCPM_UI::set_live( $report_cards_off );
	$GLOBALS['umeta'][30][ WPCPM_Mentors_Sync::META_MENTEES ] = $kept_mentees;
	$GLOBALS['record_calls'] = $kept_calls;
	$GLOBALS['users'][30]->display_name = $kept_name;
}
$GLOBALS['umeta'][30][ WPCPM_Institution_Members::META_RECORD_ID ] = 'recINS00000000001';
ck( 'with the setting off a school member reads that it is not shown to them, never None', card_row( page_for( 30 ), 'Ada Example', 'Accessibility needs' ), 'Not shown to school members' );
unset( $GLOBALS['umeta'][30][ WPCPM_Institution_Members::META_RECORD_ID ] );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] = true;
$GLOBALS['access_record'] = array( 'key' => 'recREP00000000001', 'user_id' => 41, 'access' => '<p>Current needs & details</p>', 'mentor' => 'recMEN00000000001', 'removed' => false );
$GLOBALS['access_mentor'] = array( 'user_id' => 30, 'state' => 'active', 'removed' => false );
$draw = new ReflectionMethod( 'WPCPM_Mentors_Dashboard', 'render_mentee' );
if ( PHP_VERSION_ID < 80100 ) {
	$draw->setAccessible( true );
}
$row = mentee( 'recREP00000000001', 'Ada Example', 'In Sensei', '12' );
$row['link'] = '';
$row['accessibility'] = 'STALE-DISCLOSURE';
$draw_for = static function ( $viewer ) use ( $draw, $row ) {
	$GLOBALS['uid'] = $viewer;
	ob_start();
	$draw->invoke( null, $row, 1, 30 );
	return ob_get_clean();
};
$on_card = $draw_for( 30 );
ck( 'in site mode the card draws the escaped disclosure through the reader', card_row( $on_card, 'Ada Example', 'Accessibility needs' ), '&lt;p&gt;Current needs &amp; details&lt;/p&gt;' );
ck( 'in site mode the stored copy disclosure is ignored', strpos( $on_card, 'STALE-DISCLOSURE' ), false );
ck( 'an empty personal form link draws no empty anchor', preg_match( '/href=[\'\"]\s*[\'\"]/', $on_card ), 0 );
$GLOBALS['access_record']['access'] = 'Changed needs';
ck( 'drawing the card again reads the current disclosure again', card_row( $draw_for( 30 ), 'Ada Example', 'Accessibility needs' ), 'Changed needs' );
$GLOBALS['access_record']['access'] = '';
ck( 'a cleared disclosure draws None', card_row( $draw_for( 30 ), 'Ada Example', 'Accessibility needs' ), 'None' );
$GLOBALS['access_record']['access'] = 'Current needs';
ck( 'another mentor reads no disclosure', card_row( $draw_for( 31 ), 'Ada Example', 'Accessibility needs' ), 'None' );
ck( 'an Administrator can read the disclosure', card_row( $draw_for( 50 ), 'Ada Example', 'Accessibility needs' ), 'Current needs' );
foreach ( array( 30, 50 ) as $viewer ) {
	$GLOBALS['umeta'][ $viewer ][ WPCPM_Institution_Members::META_RECORD_ID ] = 'recINS00000000001';
	ck( 'a school member reads no disclosure even with another role, and is told it is not shown: ' . $viewer, card_row( $draw_for( $viewer ), 'Ada Example', 'Accessibility needs' ), 'Not shown to school members' );
	unset( $GLOBALS['umeta'][ $viewer ][ WPCPM_Institution_Members::META_RECORD_ID ] );
}
$GLOBALS['access_record']['removed'] = true;
ck( 'a removed enrollment draws no disclosure', card_row( $draw_for( 30 ), 'Ada Example', 'Accessibility needs' ), 'None' );
$GLOBALS['access_record']['removed'] = false;
$GLOBALS['access_mentor']['state'] = 'inactive';
ck( 'an inactive mentor reads no disclosure', card_row( $draw_for( 30 ), 'Ada Example', 'Accessibility needs' ), 'None' );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
