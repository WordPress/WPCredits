<?php
/**
 * The Student Report Card's movable modules (1.95.11, per student since 1.95.12): the order,
 * the mover, the handler.
 *
 * What is worth pinning:
 *
 * - **The saved order is repaired, never trusted.** A key this version does not know is dropped,
 *   a module the saved order does not know joins at the end in the default order, nothing
 *   appears twice, and a value that is not a list is the default - the updates first.
 * - **A move at the edge moves nothing**, and so does a key the order does not hold.
 * - **The order is the student's.** A student arranges their own page and nobody else's, whatever
 *   the form says; a program manager arranges the student the form names; anybody else is
 *   refused before anything is written. The arrows are printed for exactly those two readers.
 * - **The script gets the kept order back as JSON; the plain form lands back where it was**: the
 *   same student's page, at the module that moved.
 * - **A module with nothing to say is not printed**, so nothing empty is offered to move.
 * - **A track's partnership line rides in the section the course module draws** (1.114.0): after
 *   the course columns in My course, after the hours box in My hours, and with neither, in a
 *   section of its own whose heading the mover says. Nothing of it while the tiers' switch is off
 *   or on a track that names no partner, and no empty section either.
 *
 * Nothing real is loaded but the dashboard class and `WPCPM_Request`; every section renderer is a
 * stand-in that prints a marker, because this suite is about the wrapper around them. So is the
 * partnership line, whose building bin/test-track-partners.php holds.
 *
 * Run from the plugin root:  php bin/test-student-modules.php
 */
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
function add_query_arg( $k, $v, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . rawurlencode( (string) $v ); }
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce">'; }
function check_admin_referer( $a = '', $q = '' ) { $GLOBALS['nonce_checked'][] = $a; return true; }
function wp_safe_redirect( $u ) { throw new RedirectSignal( $u ); }
function wp_die( $m = '', $t = '', $a = array() ) { throw new DieSignal( is_array( $a ) && isset( $a['response'] ) ? (string) $a['response'] : 'died' ); }
function selected( $a, $b = true, $e = true ) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }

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
	public static function course_url( $s ) { return in_array( $s, array( '', 'Marketing Track', 'Paused', 'Pending graduation', 'Graduate' ), true ) ? '' : 'https://learn.example/course'; }
	public static function label( $s ) { return (string) $s; }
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
class WPCPM_Icons { public static function svg( $n, $a = array() ) { return ''; } }
class WPCPM_Settings { public static function get_value( $k, $d = '' ) { return $d; } }
class WPCPM_Student_Report_Form {
	public static function render( $s, $p ) { echo '<!-- report-form -->'; }
	// Nothing for a row the check marks `no_hours`, as the real box draws nothing for a form with no
	// Hours question or a record it cannot read.
	public static function render_hours( $s, $p ) { echo empty( $p['no_hours'] ) ? '<!-- hours -->' : ''; }
	// The enrollment the card draws and the one it shows, as the suite says them; '' with the record not in charge.
	public static function enrollment_key( $id ) { return $GLOBALS['drawn_key'][ (int) $id ] ?? ''; }
	public static function shown_key( $id ) { return $GLOBALS['shown_key'][ (int) $id ] ?? self::enrollment_key( $id ); }
	public static function tracks_of( $id ) { return $GLOBALS['enrollments'][ (int) $id ] ?? array(); }
}
class WPCPM_Student_Feedback { public static function render( $s, $p ) { echo '<!-- feedback -->'; } }
// The calls section as the real one draws its head: the heading, then what it is handed to say first.
class WPCPM_Call_Calendar { public static function render_student( $s, $m, $lead = '' ) { echo '<section class="wpcpm-student__section wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3>' . $lead . '<!-- calendar --></section>'; } }
// The quiet notice, for whoever reads the page (its own suite, bin/test-student-reminders.php, holds what it says).
class WPCPM_Student_Flags { public static function student_notice( $student, $viewer, $now = 0 ) { return '<div class="wpcpm-quiet__notice"><!-- quiet --></div>'; } }
class WPCPM_Handbook_Assistant { public static function render_resources( $a ) { return '<section class="wpcpm-student__section wpcpm-resources--split"><!-- resources --></section>'; } }
class WPCPM_Sponsor_Tools {
	const AUDIENCE_STUDENTS = 'students';
	public static function render( $a, $u ) { echo '<section class="wpcpm-student__section wpcpm-tools"><!-- tools --></section>'; }
	public static function render_count_line( $u ) { echo '<p class="wpcpm-tools__count"><!-- tools-count --></p>'; }
}
// The AI Mentor card (bin/test-tutor.php draws the real one): what `$GLOBALS['tutor_card']` holds, '' by default as for
// the many students the card is not for, and it keeps what it was asked about.
$GLOBALS['tutor_card']  = '';
$GLOBALS['tutor_asked'] = array();
class WPCPM_Tutor {
	public static function render_card( WP_User $student, WP_User $viewer, bool $can_manage ): string {
		$GLOBALS['tutor_asked'][] = array( $student->ID, $viewer->ID, $can_manage );
		return $GLOBALS['tutor_card'];
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
// The switch of the shared parts, which each screen and dashboard names itself to while it draws, as the plugin
// loads it before its modules.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-module-order.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-start-pages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';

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

echo "=== The order ===\n";
$default = array( 'updates', 'course', 'forms', 'calls', 'tools' );
// The first-weeks card leads the default order (Release B); a saved order that does not know it gets it at the end.
// The AI Mentor joins last (AI Mentor R3), as every new module does.
$fresh = array_merge( array( 'start' ), $default, array( 'tutor' ) );
ck( 'nothing saved: the default order, the first weeks, then the updates', WPCPM_Students_Dashboard::module_order( 30 ), $fresh );
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = array( 'calls', 'course' );
ck( 'a partial order: the rest joins at the end in default order', WPCPM_Students_Dashboard::module_order( 30 ), array( 'calls', 'course', 'start', 'updates', 'forms', 'tools', 'tutor' ) );
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = array( 'forms', 'bogus', 'forms', 7, 'updates', 'course', 'calls', 'tools' );
ck( 'unknown keys and duplicates are dropped', WPCPM_Students_Dashboard::module_order( 30 ), array( 'forms', 'updates', 'course', 'calls', 'tools', 'start', 'tutor' ) );
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = 'course,forms';
ck( 'a value that is not a list is the default', WPCPM_Students_Dashboard::module_order( 30 ), $fresh );
unset( $GLOBALS['umeta'][30]['wpcpm_student_modules'] );
ck( 'another student\'s order is not this one\'s', WPCPM_Students_Dashboard::module_order( 31 ), $fresh );

echo "\n=== One move ===\n";
ck( 'up at the top moves nothing', WPCPM_Students_Dashboard::moved( $default, 'updates', 'up' ), $default );
ck( 'down at the bottom moves nothing', WPCPM_Students_Dashboard::moved( $default, 'tools', 'down' ), $default );
ck( 'down swaps with the next', WPCPM_Students_Dashboard::moved( $default, 'course', 'down' ), array( 'updates', 'forms', 'course', 'calls', 'tools' ) );
ck( 'up swaps with the one before', WPCPM_Students_Dashboard::moved( $default, 'course', 'up' ), array( 'course', 'updates', 'forms', 'calls', 'tools' ) );
ck( 'a key the order does not hold moves nothing', WPCPM_Students_Dashboard::moved( $default, 'bogus', 'up' ), $default );

echo "\n=== One move among the sections the page draws ===\n";
// A page leaves out a module whose cards print nothing, and its arrows are the drawn page's. The saved
// order still holds the module, so a move through the whole order could swap with a section the page
// does not draw and change nothing the reader can see.
$sponsor_order = array( 'offer', 'sponsorship', 'mentors', 'company' );
$shown         = array( 'offer', 'mentors', 'company' );
ck( 'up goes past a section the page does not draw: Mentors swaps with What you offer, and the hidden section keeps its place', WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'up', $shown ), array( 'mentors', 'sponsorship', 'offer', 'company' ) );
ck( 'down goes past it the same way', WPCPM_Module_Order::moved_among( $sponsor_order, 'offer', 'down', $shown ), array( 'mentors', 'sponsorship', 'offer', 'company' ) );
ck( 'the first section drawn cannot go up', WPCPM_Module_Order::moved_among( $sponsor_order, 'offer', 'up', $shown ), $sponsor_order );
ck( 'the last section drawn cannot go down', WPCPM_Module_Order::moved_among( $sponsor_order, 'company', 'down', $shown ), $sponsor_order );
ck( 'a section the page does not draw is not moved', array( WPCPM_Module_Order::moved_among( $sponsor_order, 'sponsorship', 'up', $shown ), WPCPM_Module_Order::moved_among( $sponsor_order, 'sponsorship', 'down', $shown ) ), array( $sponsor_order, $sponsor_order ) );
ck( 'a key the order does not hold moves nothing', WPCPM_Module_Order::moved_among( $sponsor_order, 'bogus', 'up', $shown ), $sponsor_order );
ck( 'a neighbor that is drawn is the next place, as it always was', WPCPM_Module_Order::moved_among( $sponsor_order, 'company', 'up', $shown ), array( 'offer', 'sponsorship', 'company', 'mentors' ) );
ck( 'nothing drawn is said (a form from a page an older version drew): exactly the answer moved() gives, up and down', array(
	WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'up', array() ),
	WPCPM_Module_Order::moved_among( $sponsor_order, 'offer', 'down', array() ),
	WPCPM_Module_Order::moved_among( $sponsor_order, 'offer', 'up', array() ),
), array(
	WPCPM_Module_Order::moved( $sponsor_order, 'mentors', 'up' ),
	WPCPM_Module_Order::moved( $sponsor_order, 'offer', 'down' ),
	WPCPM_Module_Order::moved( $sponsor_order, 'offer', 'up' ),
) );
ck( 'drawn keys the order lacks are ignored, so a list of them alone says nothing either', array(
	WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'up', array( 'offer', 'bogus', 'mentors', 'company', 'other' ) ),
	WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'up', array( 'bogus', 'other' ) ),
), array( array( 'mentors', 'sponsorship', 'offer', 'company' ), WPCPM_Module_Order::moved( $sponsor_order, 'mentors', 'up' ) ) );
ck( 'the drawn list is a set: its own order and repeats change nothing', WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'up', array( 'company', 'mentors', 'offer', 'mentors' ) ), array( 'mentors', 'sponsorship', 'offer', 'company' ) );
$every_key_once = true;
foreach ( array( 'offer', 'sponsorship', 'mentors', 'company', 'bogus' ) as $moved_key ) {
	foreach ( array( 'up', 'down', 'sideways' ) as $moved_direction ) {
		foreach ( array( array(), $shown, array( 'sponsorship' ), array( 'bogus' ), $sponsor_order ) as $moved_drawn ) {
			$sorted = WPCPM_Module_Order::moved_among( $sponsor_order, $moved_key, $moved_direction, $moved_drawn );
			$every_key_once = $every_key_once && count( $sorted ) === count( $sponsor_order ) && array() === array_diff( $sponsor_order, $sorted );
		}
	}
}
ck( 'whatever is asked, the result holds every key of the order once', $every_key_once, true );
ck( 'a direction that is neither up nor down moves nothing, whether the page said what it drew or not', array(
	WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'sideways', $shown ),
	WPCPM_Module_Order::moved_among( $sponsor_order, 'mentors', 'sideways', array() ),
	WPCPM_Module_Order::moved_among( array( 'a', 'b', 'c' ), 'a', 'sideways', array() ),
), array( $sponsor_order, $sponsor_order, array( 'a', 'b', 'c' ) ) );
ck( 'the order given as an array with gaps in its keys is read by position', WPCPM_Module_Order::moved_among( array( 3 => 'offer', 7 => 'sponsorship', 9 => 'mentors' ), 'mentors', 'up', array( 'offer', 'mentors' ) ), array( 'mentors', 'sponsorship', 'offer' ) );

$_POST = array( WPCPM_Module_Order::FIELD_DRAWN => 'offer,mentors,company' );
ck( 'the posted list is the keys, in the order posted', WPCPM_Module_Order::posted_drawn( array( 'sponsorship', 'offer', 'mentors', 'company' ) ), array( 'offer', 'mentors', 'company' ) );
$_POST = array( WPCPM_Module_Order::FIELD_DRAWN => 'offer,bogus,mentors,,company, ' );
ck( 'a key this page does not know, an empty piece and white space are dropped', WPCPM_Module_Order::posted_drawn( array( 'sponsorship', 'offer', 'mentors', 'company' ) ), array( 'offer', 'mentors', 'company' ) );
$_POST = array( WPCPM_Module_Order::FIELD_DRAWN => 'mentors,offer,mentors,offer' );
ck( 'a repeated key counts once, where it was first posted', WPCPM_Module_Order::posted_drawn( array( 'offer', 'mentors' ) ), array( 'mentors', 'offer' ) );
$_POST = array( WPCPM_Module_Order::FIELD_DRAWN => '' );
ck( 'an empty field says nothing was drawn', WPCPM_Module_Order::posted_drawn( array( 'offer', 'mentors' ) ), array() );
$_POST = array();
ck( 'so does no field at all', WPCPM_Module_Order::posted_drawn( array( 'offer', 'mentors' ) ), array() );
$_POST = array( WPCPM_Module_Order::FIELD_DRAWN => array( 'offer', 'mentors' ) );
ck( 'and so does a field that is not a string', WPCPM_Module_Order::posted_drawn( array( 'offer', 'mentors' ) ), array() );
$_POST = array();
ck( 'the field is named wpcpm_drawn', WPCPM_Module_Order::FIELD_DRAWN, 'wpcpm_drawn' );

echo "\n=== The handler ===\n";
$GLOBALS['users'][31] = new WP_User( 31, 'Another Student', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][31] = array( 'wpcpm_student_record' => 'recSTU2' );
$GLOBALS['users'][40] = new WP_User( 40, 'A Mentor', array( 'wpcpm_mentor' ) );

$GLOBALS['uid']  = 40;
$GLOBALS['caps'] = false;
$_POST           = array( 'wpcpm_module' => 'course', 'wpcpm_direction' => 'up', 'wpcpm_student' => '30' );
ck( 'somebody who is neither a student nor a manager is refused with a 403, after the nonce', array( ran( 'handle_move' ), $GLOBALS['nonce_checked'] ), array( 'die|403', array( 'wpcpm_student_module_move' ) ) );
ck( 'and nothing was written', isset( $GLOBALS['umeta'][30]['wpcpm_student_modules'] ), false );

$GLOBALS['uid'] = 30;
$_POST          = array( 'wpcpm_module' => 'course', 'wpcpm_direction' => 'up', 'wpcpm_student' => '31' );
ck( 'a student arranges their own page whatever the form says, and lands back on it at the module', ran( 'handle_move' ), 'redirect|https://example.test/student-dashboard/#wpcpm-module-course' );
ck( 'their own order is saved, and the other student\'s is untouched', array( $GLOBALS['umeta'][30]['wpcpm_student_modules'], isset( $GLOBALS['umeta'][31]['wpcpm_student_modules'] ) ), array( array( 'start', 'course', 'updates', 'forms', 'calls', 'tools', 'tutor' ), false ) );
$_POST = array( 'wpcpm_module' => 'tools', 'wpcpm_direction' => 'up', 'wpcpm_student' => '30', 'wpcpm_async' => '1' );
ck( 'the script gets the kept order back as JSON instead of a redirect', ran( 'handle_move' ), 'json|{"order":["start","course","updates","forms","tools","calls","tutor"]}' );

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_POST           = array( 'wpcpm_module' => 'calls', 'wpcpm_direction' => 'up', 'wpcpm_student' => '31' );
ck( 'a manager arranges the student the form names, and lands on that student', ran( 'handle_move' ), 'redirect|https://example.test/student-dashboard/?wpcpm_student_view=31#wpcpm-module-calls' );
ck( 'saved on that student', $GLOBALS['umeta'][31]['wpcpm_student_modules'], array( 'start', 'updates', 'course', 'calls', 'forms', 'tools', 'tutor' ) );
$_POST = array( 'wpcpm_module' => 'calls', 'wpcpm_direction' => 'up', 'wpcpm_student' => '999' );
ck( 'a manager naming nobody who is a student, and being none themself, is refused', ran( 'handle_move' ), 'die|403' );
$saved = $GLOBALS['umeta'][31]['wpcpm_student_modules'];
$_POST = array( 'wpcpm_module' => 'bogus', 'wpcpm_direction' => 'up', 'wpcpm_student' => '31' );
ck( 'an unknown module: nothing saved, back to the page without an anchor', array( ran( 'handle_move' ), $GLOBALS['umeta'][31]['wpcpm_student_modules'] ), array( 'redirect|https://example.test/student-dashboard/?wpcpm_student_view=31', $saved ) );
$_POST = array( 'wpcpm_module' => 'forms', 'wpcpm_direction' => 'sideways', 'wpcpm_student' => '31' );
ran( 'handle_move' );
ck( 'an unknown direction saves nothing', $GLOBALS['umeta'][31]['wpcpm_student_modules'], $saved );

// A student whose program has not synced has neither the course nor the forms module on the page.
// The saved order still holds both, so a move through the whole order would swap with one of them
// and the page would look the same. The form says which modules the page drew.
$GLOBALS['umeta'][31]['wpcpm_student_modules'] = $default;
$_POST = array( 'wpcpm_module' => 'calls', 'wpcpm_direction' => 'up', 'wpcpm_student' => '31', 'wpcpm_drawn' => 'updates,calls,tools' );
ran( 'handle_move' );
ck( 'a move passes the modules the page does not draw: My mentor call goes above Program updates and resources, and the two hidden ones keep their places', $GLOBALS['umeta'][31]['wpcpm_student_modules'], array( 'calls', 'course', 'forms', 'updates', 'tools', 'start', 'tutor' ) );
$GLOBALS['umeta'][31]['wpcpm_student_modules'] = $default;
$_POST = array( 'wpcpm_module' => 'updates', 'wpcpm_direction' => 'down', 'wpcpm_student' => '31', 'wpcpm_drawn' => 'updates,calls,tools', 'wpcpm_async' => '1' );
ck( 'and the script gets that order back', ran( 'handle_move' ), 'json|{"order":["calls","course","forms","updates","tools","start","tutor"]}' );
$GLOBALS['umeta'][31]['wpcpm_student_modules'] = $default;
$_POST = array( 'wpcpm_module' => 'calls', 'wpcpm_direction' => 'up', 'wpcpm_student' => '31' );
ran( 'handle_move' );
ck( 'a form that says nothing of what was drawn (a page an older version drew, left open in a tab) is moved through the whole order, as before', $GLOBALS['umeta'][31]['wpcpm_student_modules'], array( 'updates', 'course', 'calls', 'forms', 'tools', 'start', 'tutor' ) );
$GLOBALS['umeta'][31]['wpcpm_student_modules'] = $saved;
$_POST = array();

echo "\n=== The page ===\n";
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = array( 'course', 'forms', 'updates', 'calls', 'tools' );
$GLOBALS['uid']      = 1;
$GLOBALS['caps']     = true;
$GLOBALS['enqueued'] = array();
$_GET                = array( 'wpcpm_student_view' => '30' );
$html                = WPCPM_Students_Dashboard::render();
ck( 'the modules, in the student\'s saved order', module_ids( $html ), array( 'course', 'forms', 'updates', 'calls', 'tools' ) );
// The shared parts' switch under the real constant (Task 18a): the Administrator Dashboard is on, the Report Cards are
// off for this whole build. With no set_live() at all the Student Report Card is its off drawing of this run, byte for
// byte, with no switch class and no part.
WPCPM_UI::set_live( array() );
$card_off = WPCPM_Students_Dashboard::render();
WPCPM_UI::set_live( null );
$card_real = WPCPM_Students_Dashboard::render();
ck( 'under the real switch the Student Report Card is its off drawing, byte for byte, with no switch class and no part', array(
	WPCPM_UI::live(),
	$card_real === $card_off,
	$card_real === $html,
	false !== strpos( $card_real, '<div class="wpcpm-dashboard wpcpm-student">' ),
	preg_match( '/wpcpm-ui-/', $card_real ),
), array( array( 'administrator', 'institution' ), true, true, true, 0 ) );
ck(
	'a manager\'s page hands the shared switcher every student, with the one being viewed as its choice',
	array( $GLOBALS['switcher']['id'] ?? null, $GLOBALS['switcher']['name'] ?? null, $GLOBALS['switcher']['options'] ?? null, $GLOBALS['switcher']['current'] ?? null, $GLOBALS['switcher']['find'] ?? null ),
	array( 'wpcpm-student-switcher', 'wpcpm_student_view', array( 30 => 'Lu Example', 31 => 'Another Student' ), 30, 'Find a student' )
);
ck( 'each module wears its own class', substr_count( $html, 'class="wpcpm-module wpcpm-module--' ), 5 );
ck( 'a manager gets one mover per module, and the script that moves them in place', array( substr_count( $html, 'class="wpcpm-module__mover"' ), in_array( 'wpcpm-modules', $GLOBALS['enqueued'], true ) ), array( 5, true ) );
ck( 'two arrows each, posting the action with a nonce', array( substr_count( $html, 'wpcpm-module__move--up' ), substr_count( $html, 'wpcpm-module__move--down' ), substr_count( $html, 'name="action" value="wpcpm_student_module_move"' ), substr_count( $html, 'name="_wpnonce"' ) ), array( 5, 5, 5, 5 ) );
ck( 'the arrows say which module they move, and what to announce once it has', array( substr_count( $html, 'aria-label="Move My course up"' ), substr_count( $html, 'aria-label="Move Program updates and resources down"' ), substr_count( $html, 'data-wpcpm-moved="My mentor call moved up."' ) ), array( 1, 1, 1 ) );
ck( 'the top module cannot go up and the bottom one cannot go down; nothing else is disabled', array(
	1 === preg_match( '/id="wpcpm-module-course">.*?wpcpm-module__move--up[^>]* disabled>/s', $html ),
	1 === preg_match( '/id="wpcpm-module-tools">.*?wpcpm-module__move--down[^>]* disabled>/s', $html ),
	substr_count( $html, ' disabled>' ),
), array( true, true, 2 ) );
ck( 'the student whose page it is travels with every mover', substr_count( $html, 'name="wpcpm_student" value="30"' ), 5 );
ck( 'and the modules the page draws, in the order it draws them, so a move can pass one it does not', substr_count( $html, '<input type="hidden" name="wpcpm_drawn" value="course,forms,updates,calls,tools">' ), 5 );
$updates = substr( $html, strpos( $html, 'id="wpcpm-module-updates">' ) );
$updates = substr( $updates, 0, strpos( $updates, '<div class="wpcpm-module ' ) );
ck( 'the updates module holds the resources and nothing else', array( substr_count( $updates, '<!-- resources -->' ), substr_count( $updates, '<!-- tools' ), substr_count( $html, '<!-- tools -->' ) ), array( 1, 0, 0 ) );
ck( 'on a manager\'s view the tools module is the count line', 1 === preg_match( '/id="wpcpm-module-tools">.*?<!-- tools-count -->/s', $html ), true );
// A manager's one line sits in the box and under the heading every other module has, so it keeps the card's
// inset and the arrows stand beside the heading, not under the line (13 December 2026).
ck( 'and the line is in a section headed Tools from our sponsors, like every other module',
	1 === preg_match( '#id="wpcpm-module-tools">.*?<section class="wpcpm-student__section"><h3 class="wpcpm-student__heading">Tools from our sponsors</h3><p class="wpcpm-tools__count"><!-- tools-count --></p></section></div>#s', $html ),
	true );
ck( 'the forms module holds the report and the feedback forms', 1 === preg_match( '/id="wpcpm-module-forms">.*?<!-- report-form -->.*?<!-- feedback -->/s', $html ), true );
ck( 'the "last updated" line stays after the modules', strpos( $html, 'wpcpm-dashboard__updated' ) > strrpos( $html, 'id="wpcpm-module-' ), true );
$calls = substr( $html, strpos( $html, 'id="wpcpm-module-calls">' ) );
$calls = substr( $calls, 0, strpos( $calls, '<!-- calendar -->' ) );
ck( 'quiet_notice_inside_calls_section: the quiet notice is inside the calls section, under its heading, so it takes the section\'s inset and sits below the arrows, not over them', array( substr_count( $calls, '<div class="wpcpm-quiet__notice">' ), 1 === preg_match( '#<section class="wpcpm-student__section wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3><div class="wpcpm-quiet__notice">#', $calls ) ), array( 1, true ) );

$GLOBALS['uid']      = 30;
$GLOBALS['caps']     = false;
$GLOBALS['enqueued'] = array();
$_GET                = array();
$html                = WPCPM_Students_Dashboard::render();
ck( 'the student sees their own order', module_ids( $html ), array( 'course', 'forms', 'updates', 'calls', 'tools' ) );
ck( 'with the arrows and the script, since the page is theirs to arrange', array( substr_count( $html, 'class="wpcpm-module__mover"' ), substr_count( $html, 'name="wpcpm_student" value="30"' ), in_array( 'wpcpm-modules', $GLOBALS['enqueued'], true ) ), array( 5, 5, true ) );
ck( 'on their own page the tools module is theirs', 1 === preg_match( '/id="wpcpm-module-tools">.*?<!-- tools -->/s', $html ), true );

$GLOBALS['program'] = array();
$html               = WPCPM_Students_Dashboard::render();
ck( 'before the first sync there is no course and no form to move', module_ids( $html ), array( 'updates', 'calls', 'tools' ) );
// The arrows belong to the page, not to the saved order. With two of the five modules printing
// nothing, the movers used to be given the index and the count of the whole order: the first
// module on the page still offered Move up, and the last one's Move down stayed enabled
// whenever anything under it had been dropped (deep check FADMN-5).
ck( 'the first module on the page cannot go up and the last cannot go down, whatever the saved order holds', array(
	1 === preg_match( '/id="wpcpm-module-updates">.*?wpcpm-module__move--up[^>]* disabled>/s', $html ),
	1 === preg_match( '/id="wpcpm-module-tools">.*?wpcpm-module__move--down[^>]* disabled>/s', $html ),
	substr_count( $html, ' disabled>' ),
	substr_count( $html, 'class="wpcpm-module__mover"' ),
), array( true, true, 2, 3 ) );
ck( 'and every mover names the three it draws, not the five the order holds', substr_count( $html, '<input type="hidden" name="wpcpm_drawn" value="updates,calls,tools">' ), 3 );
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
 * @return string The page.
 */
function page_for( $uid, $caps, array $known = array() ) {
	$GLOBALS['uid']        = $uid;
	$GLOBALS['caps']       = $caps;
	$GLOBALS['enqueued']   = array();
	$GLOBALS['registered'] = array_fill_keys( $known, array( 'src' => 'registered-earlier', 'deps' => array(), 'ver' => false, 'footer' => true ) );
	$_GET                  = array( 'wpcpm_student_view' => '30' );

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

ck( 'the module\'s key is tutor, and it is the last module, named AI Mentor',
	array( defined( 'WPCPM_Students_Dashboard::MODULE_TUTOR' ) ? WPCPM_Students_Dashboard::MODULE_TUTOR : null, array_slice( WPCPM_Students_Dashboard::modules(), -1, 1, true ) ),
	array( 'tutor', array( 'tutor' => 'AI Mentor' ) ) );
$GLOBALS['tutor_card']  = '';
$GLOBALS['tutor_asked'] = array();
$out                    = page_for( 30, false );
ck( 'a card that draws nothing, as for a student it is not for, leaves the module out; the card was asked about the student, by the student',
	array( in_array( 'tutor', module_ids( $out ), true ), $GLOBALS['tutor_asked'] ), array( false, array( array( 30, 30, false ) ) ) );
$GLOBALS['tutor_card']  = '<section class="wpcpm-student__section wpcpm-tutor"><!-- tutor --></section>';
$GLOBALS['tutor_asked'] = array();
$out                    = page_for( 30, false );
ck( 'a card with something to say is the last module on the page, in its own wrapper, with its arrows naming it',
	array(
		array_slice( module_ids( $out ), -1 ),
		1 === preg_match( '#<div class="wpcpm-module wpcpm-module--tutor" id="wpcpm-module-tutor">.*?<section class="wpcpm-student__section wpcpm-tutor"><!-- tutor --></section></div>#s', $out ),
		substr_count( $out, 'aria-label="Move AI Mentor up"' ),
		1 === preg_match( '/id="wpcpm-module-tutor">.*?wpcpm-module__move--down[^>]* disabled>/s', $out ),
		$GLOBALS['tutor_asked'],
	),
	array( array( 'tutor' ), true, 1, true, array( array( 30, 30, false ) ) ) );
$GLOBALS['tutor_asked'] = array();
page_for( 1, true );
ck( 'on a manager\'s view the card is asked about the student, by the manager, who manages the program',
	$GLOBALS['tutor_asked'], array( array( 30, 1, true ) ) );
$GLOBALS['tutor_card'] = '<p class="wpcpm-student__note wpcpm-tutor__count">No AI Mentor messages in the last 90 days.</p>';
$out                   = page_for( 1, true );
ck( 'on a manager\'s view the count line sits in a section headed AI Mentor, like every other module, not bare on the card',
	1 === preg_match( '#<div class="wpcpm-module wpcpm-module--tutor" id="wpcpm-module-tutor">.*?<section class="wpcpm-student__section"><h3 class="wpcpm-student__heading">AI Mentor</h3><p class="wpcpm-student__note wpcpm-tutor__count">No AI Mentor messages in the last 90 days.</p></section></div>#s', $out ),
	true );
$GLOBALS['tutor_card'] = '';
$out                   = page_for( 1, true );
ck( 'and with no line for the manager the module is still left out, with no empty section',
	array( in_array( 'tutor', module_ids( $out ), true ), substr_count( $out, '<h3 class="wpcpm-student__heading">AI Mentor</h3>' ) ),
	array( false, 0 ) );
$GLOBALS['tutor_card'] = '<section class="wpcpm-student__section wpcpm-tutor"><!-- tutor --></section>';
$GLOBALS['tutor_card']  = '';
$GLOBALS['tutor_asked'] = array();
$_GET                   = array();
$tutor_page_src         = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php' );
ck( 'the page asks WPCPM_Tutor behind class_exists(), so it draws without the module',
	1 === preg_match( "/case self::MODULE_TUTOR:.*?if \\( class_exists\\( 'WPCPM_Tutor' \\) \\) \\{\\s*\\\$tutor = WPCPM_Tutor::render_card\\( \\\$student, \\\$viewer, \\(bool\\) \\\$can_manage \\);/s", $tutor_page_src ),
	true );

echo "\n=== The hours box on a track with no course (TRACKS-3) ===\n";

// The hours box lived in My course alone, so a track with no Learn course, which a Track Builder
// track may be, gave its students nowhere to log hours: they get a section of their own.
$GLOBALS['uid']  = 30;
$GLOBALS['caps'] = false;
$_GET            = array();
$with_course     = WPCPM_Students_Dashboard::render();
ck( 'a track with a course keeps My course: the button that opens it, then the hours box',
	1 === preg_match( '#<h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols"><p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.example/course" target="_blank" rel="noopener noreferrer">Open your course</a></p><!-- hours --></div>#', $with_course ),
	true );

$GLOBALS['program'] = array( 'status' => 'Marketing Track' );
$no_course          = WPCPM_Students_Dashboard::render();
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
	in_array( 'course', module_ids( WPCPM_Students_Dashboard::render() ), true ), false );

// TRACKS-5, the fix round: a student on no track reads the 150-hour track's form, its Hours
// question included, and the box saves for them as for anybody (bin/test-report-images.php saves
// one and reads it back), so they get the section a course-less track's students get.
$no_track_pages = array();

foreach ( array( 'Paused', 'Pending graduation', 'Graduate' ) as $no_track ) {
	$GLOBALS['program']          = array( 'status' => $no_track );
	$no_track_page               = WPCPM_Students_Dashboard::render();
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
$kept_page                                   = WPCPM_Students_Dashboard::render();

ck( 'a pending student whose course is known keeps My course: the button that opens it, then the hours box',
	array(
		1 === preg_match( '#<h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols"><p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.example/course" target="_blank" rel="noopener noreferrer">Open your course</a></p><!-- hours --></div>#', $kept_page ),
		substr_count( $kept_page, '>My hours</h3>' ),
	),
	array( true, 0 ) );
ck( 'and the Program row is the cards\' shared one, asked about their status and their own account',
	false !== strpos( $kept_page, 'Program row for Pending graduation, account 30' ), true );

$GLOBALS['umeta'][30]['wpcpm_student_course'] = '';

ck( 'a pending student with no known course still gets My hours, and no course button',
	array(
		1 === preg_match( '#<h3 class="wpcpm-student__heading">My hours</h3><!-- hours --></section>#', WPCPM_Students_Dashboard::render() ),
		substr_count( WPCPM_Students_Dashboard::render(), 'Open your course' ),
	),
	array( true, 0 ) );

unset( $GLOBALS['umeta'][30]['wpcpm_student_course'] );

// TRACKS-3, the fix round: the mover names the section it moves. Its label is the arrows'
// aria-label and tooltip and what the script announces once the module has moved, and over a
// section headed My hours it said My course, a section the page does not have.
$GLOBALS['program'] = array( 'status' => 'Paused' );
$hours_page         = WPCPM_Students_Dashboard::render();

ck( 'over the My hours section the mover says My hours, in its labels, its tooltips and what it announces, and nothing says My course',
	array(
		substr_count( $hours_page, 'aria-label="Move My hours up" title="Move My hours up" data-wpcpm-moved="My hours moved up."' ),
		substr_count( $hours_page, 'aria-label="Move My hours down" title="Move My hours down" data-wpcpm-moved="My hours moved down."' ),
		substr_count( $hours_page, 'My course' ),
	),
	array( 1, 1, 0 ) );

$GLOBALS['program'] = array( 'status' => 'WordPress Credits Program 150h' );

ck( 'while over My course it still says My course',
	substr_count( WPCPM_Students_Dashboard::render(), 'aria-label="Move My course up" title="Move My course up" data-wpcpm-moved="My course moved up."' ), 1 );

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
$page               = WPCPM_Students_Dashboard::render();
ck( 'on a track with a course, the line follows the course columns inside My course, once, and the mover still says My course',
	array(
		1 === preg_match( '#<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--course"><h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols"><p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.example/course" target="_blank" rel="noopener noreferrer">Open your course</a></p><!-- hours --></div>' . preg_quote( $acme_line, '#' ) . '</section>#', $page ),
		substr_count( $page, 'wpcpm-student__partners-lead' ),
		substr_count( $page, 'aria-label="Move My course up"' ),
	),
	array( true, 1, 1 ) );

// The students sync writes the status under `program` and nothing under `status` (the 1.110.4
// hotfix): the card falls back to `program` when `status` is empty, and the track, so the line,
// is read from the same status.
$GLOBALS['program'] = array( 'program' => 'WordPress Credits Program 150h', 'is_past' => false );
$page               = WPCPM_Students_Dashboard::render();
ck( 'and so it is for the students sync\'s own shape, the status under `program` alone',
	array( substr_count( $page, '<!-- hours --></div>' . $acme_line . '</section>' ), substr_count( $page, 'wpcpm-student__partners-lead' ) ),
	array( 1, 1 ) );

$GLOBALS['program'] = array( 'status' => 'Marketing Track' );
$page               = WPCPM_Students_Dashboard::render();
ck( 'on a track with no course, the line follows the hours box inside My hours, once, and the mover still says My hours',
	array(
		1 === preg_match( '#id="wpcpm-module-course">.*?<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--hours"><h3 class="wpcpm-student__heading">My hours</h3><!-- hours -->' . preg_quote( $acme_line, '#' ) . '</section>#s', $page ),
		substr_count( $page, 'wpcpm-student__partners-lead' ),
		substr_count( $page, 'aria-label="Move My hours up"' ),
	),
	array( true, 1, 1 ) );

$GLOBALS['program'] = array( 'status' => 'Marketing Track', 'no_hours' => true );
$page               = WPCPM_Students_Dashboard::render();
ck( 'with neither, the line is a section of its own in the course module, under a heading of its own that the mover says',
	array(
		in_array( 'course', module_ids( $page ), true ),
		1 === preg_match( '#id="wpcpm-module-course">.*?<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--partners"><h3 class="wpcpm-student__heading">Partners of your track</h3>' . preg_quote( $acme_line, '#' ) . '</section>#s', $page ),
		substr_count( $page, 'aria-label="Move Partners of your track up" title="Move Partners of your track up" data-wpcpm-moved="Partners of your track moved up."' ),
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
	$page               = WPCPM_Students_Dashboard::render();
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
	$page               = WPCPM_Students_Dashboard::render();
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
	$page                                         = WPCPM_Students_Dashboard::render();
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
ck( 'the mover is printed behind the may-arrange check only', 1 === preg_match( '/if \( \$can_move \) \{\s*self::render_mover\(/', $source ), true );
ck( 'the partnership line is asked of WPCPM_Track_Partners behind class_exists(), never of the Track Builder\'s store, which the live site does not read',
	array( false !== strpos( $source, "class_exists( 'WPCPM_Track_Partners' ) ? WPCPM_Track_Partners::render_line( \$track )" ), strpos( $source, 'WPCPM_Track_Store' ) ),
	array( true, false ) );
$script = file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/modules.js' );
ck( 'the script posts to the action attribute, never to form.action, which the hidden action field shadows', array( substr_count( $script, "fetch( form.getAttribute( 'action' )" ), substr_count( $script, 'fetch( form.action' ) ), array( 1, 0 ) );
ck( 'the script posts the same field names the handler reads', array(
	false !== strpos( file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/modules.js' ), "'wpcpm_async'" ),
	WPCPM_Students_Dashboard::FIELD_ASYNC,
), array( true, 'wpcpm_async' ) );
ck( 'the handler verifies the nonce before it reads anything', strpos( $source, 'check_admin_referer( self::ACTION_MOVE )' ) < strpos( $source, "WPCPM_Request::posted_key( self::FIELD_MODULE )" ), true );

/*
 * The two ways the background save can leave the page wrong, both closed in 1.99.0.
 *
 * FFRNT-2: arrange() re-inserted every module whatever the answer said, which detaches the arrow
 * the script had just focused - removing the focused element's ancestor sends focus to the
 * document - so a keyboard user lost their place on every press, a fifth of a second after it.
 *
 * FFRNT-3: a non-ok answer, which is what a nonce that expired while the page sat open produces,
 * was dropped on the floor. The module stayed where the optimistic move had put it and the live
 * region kept the confirmation it had already spoken, for a move nothing had saved.
 */
ck( 'every mover on the page carries the sentence the script speaks when a save is refused', array( substr_count( $html, 'data-wpcpm-refused="The move was not kept."' ), substr_count( $html, 'class="wpcpm-module__mover"' ) ), array( 3, 3 ) );

echo "\n=== What the script does with the answer, run by node ===\n";
// The answer to a press carries the whole saved order, and a page leaves out a module whose cards
// print nothing. Compared as it stood, the page's keys never matched the answer's while a module was
// left out, so every press re-inserted every module and threw the keyboard to the top of the page
// (FFRNT-2 again). Run on a stand-in for the page, as bin/test-dashboard-switcher.php runs its
// harness: the harness prints each scenario, and the lines are this suite's own.
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$process = proc_open(
		escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/modules-arrange.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/modules.js' ) . ' 2>&1',
		array( 1 => array( 'pipe', 'w' ) ),
		$pipes
	);

	$out = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );

	fclose( $pipes[1] );

	$status = proc_close( $process );

	// As bin/test-dashboard-switcher.php reads its harness: each scenario line is counted here, the
	// summary is checked against the lines shown, and anything else is shown as it came.
	$ran     = 0;
	$differ  = 0;
	$summary = null;

	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) ) {
			++$ran;
			++$n;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			++$n;
			++$differ;
			++$fail;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, '       ' ) ) {
			echo $line . "\n";
		} elseif ( '' !== trim( $line ) ) {
			if ( preg_match( '/^(\d+) scenarios, (\d+) differ$/', trim( $line ), $counts ) ) {
				$summary = array( (int) $counts[1], (int) $counts[2] );
			}

			echo '     ' . $line . "\n";
		}
	}

	ck( 'the script ran scenarios', $ran > 0, true );
	ck( 'and its own summary counts the scenarios and the failures shown above', $summary, array( $ran, $differ ) );
	ck( 'and node ended with a status of 0, or of 1 when a scenario differed', $status, $differ ? 1 : 0 );
}

ck( 'a refused save puts the modules back and replaces what the live region said', array(
	1 === preg_match( '/var kept\s+= keys\( modules\(\) \);/', $script ),
	false !== strpos( $script, 'arrange( kept, button );' ),
	false !== strpos( $script, "live.textContent = form.getAttribute( 'data-wpcpm-refused' ) || '';" ),
), array( true, true, true ) );

/*
 * Two refusals in a row, and where focus lands after one.
 *
 * The stale-ticket guard used to stand in front of the whole answer, so a press answered while
 * a later one was still in flight returned before it restored anything: two quick presses both
 * refused left the first move on screen with nothing having saved it. The guard now stands in
 * front of the arranging alone. Every answer, newest or not, updates the order the server is
 * known to hold - which is the answer's own order when it kept the move, and the order already
 * held when it refused - and only the newest answer puts the page there. That is also why the
 * page no longer remembers the order from before each press: the server's order is one thing,
 * not one per press in flight.
 *
 * And the press disables the arrow that reached an edge, so focus moves to its neighbor; when
 * the save is then refused the arrow comes back to life and is the one the person is looking
 * at, so `arrange()` is told which button was pressed and prefers it.
 */
ck( 'a refusal answered while a later press is in flight still counts', array(
	false !== strpos( $script, 'if ( ticket <= answered ) {' ),
	false !== strpos( $script, 'answered = ticket;' ),
	false !== strpos( $script, 'before = keys( list );' ),
), array( true, true, false ) );
ck( 'and focus goes back to the arrow that was pressed, not to the one it fell to', array(
	false !== strpos( $script, 'function arrange( order, pressed ) {' ),
	false !== strpos( $script, 'focused = pressed;' ),
), array( true, true ) );

echo "\n=== The freeze's line (People release 2) ===\n";
// While the record is frozen for the move the card says so once, under the switcher and above the two columns. Not
// frozen, and with the freeze's class not loaded at all (as in the files that load the card alone), the card is its
// drawing before release 2, byte for byte: the md5 of each page was taken on the code before the line was added. The
// switcher prints a mark here, so where the line sits against it shows.
$GLOBALS['switcher_marker']                    = true;
$GLOBALS['program']                            = array( 'status' => 'WordPress Credits Program 150h', 'link' => 'https://airtable.example/form' );
$GLOBALS['umeta'][30]['wpcpm_student_modules'] = array( 'course', 'forms', 'updates', 'calls', 'tools' );
$GLOBALS['tutor_card']                         = '';
$GLOBALS['tiers_live']                         = false;
/** The page as an Administrator views student 30, and as student 30 views it. */
function freeze_pages() {
	$GLOBALS['uid']  = 1;
	$GLOBALS['caps'] = true;
	$_GET            = array( 'wpcpm_student_view' => '30' );
	$manager         = WPCPM_Students_Dashboard::render();
	$GLOBALS['uid']  = 30;
	$GLOBALS['caps'] = false;
	$_GET            = array();
	$student         = WPCPM_Students_Dashboard::render();
	return array( 'manager' => $manager, 'student' => $student );
}
// The manager's page moved once since: 1.123.116 put a manager's one-line module (here the tools count) in a
// section under its heading. That page with the section undone is 953558d399a24387a2f043dd149224f5, the drawing
// taken before the line (checked 13 Dec 2026).
$before_freeze = array(
	'manager' => '42165287d01664256b527ccc529207b1',
	'student' => '4c55989310baa9cb3b2949b9be6ec979',
);
$pages = freeze_pages();
ck( 'the freeze\'s class not loaded: both pages are their drawings before release 2, byte for byte', array( class_exists( 'WPCPM_People_Freeze', false ), array_map( 'md5', $pages ) ), array( false, $before_freeze ) );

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
ck( 'loaded and not frozen: both pages the same, byte for byte', array( class_exists( 'WPCPM_People_Freeze', false ), array_map( 'md5', freeze_pages() ) ), array( true, $before_freeze ) );

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416000, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
// The line is a block of the card's own, a section in its note voice, so it takes the card's inset at every width and the
// hairline the card draws between its blocks; the one rule of its own takes the note's top margin away.
$card_line                              = '<div class="wpcpm-student__section wpcpm-student__section--frozen"><p class="wpcpm-student__note">The program&#039;s records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00' . "\u{00A0}" . 'UTC.</p></div>';
$frozen                                 = freeze_pages();
ck( 'frozen, an Administrator\'s view holds the line once, right after the switcher and right before the two columns', array(
	substr_count( $frozen['manager'], 'saving comes back by' ),
	substr_count( $frozen['manager'], '<!-- switcher -->' . $card_line . '<div class="wpcpm-student__grid">' ),
), array( 1, 1 ) );
ck( 'and the student\'s own view holds it once, right before the two columns', array(
	substr_count( $frozen['student'], 'saving comes back by' ),
	substr_count( $frozen['student'], $card_line . '<div class="wpcpm-student__grid">' ),
), array( 1, 1 ) );
ck( 'the rest of each page is as it was: less the line, each page is its drawing not frozen', array_map( 'md5', str_replace( $card_line, '', $frozen ) ), $before_freeze );
$student_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/student.css' );
ck( 'the line\'s own class has its rule in the card\'s sheet: the note in it takes no top margin, and nothing else is set', 1 === preg_match( '/\.wpcpm-student__section--frozen > \.wpcpm-student__note \{\s*margin: 0;\s*\}/', $student_css ), true );
unset( $GLOBALS['opts']['wpcpm_people_freeze'], $GLOBALS['switcher_marker'] );

echo "\n=== Earlier tracks and the Administrators' link to the enrollment card (People R2) ===\n";
// The record's reader and the Administrator Dashboard's address as the card asks them, declared here so every check
// above ran without them, as before: the reader answers the suite's enrollments, and is in charge only when the suite
// says so. bin/test-report-form.php draws the fold itself from the real record.
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		const SOURCE_RECORD = 'record';
		public static function on_site() { return ! empty( $GLOBALS['people_on_site'] ); }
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
ck( 'off, the reader loaded and two enrollments on the record: both pages are their drawings before release 2, byte for byte (no fold, no link)', array_map( 'md5', freeze_pages() ), $before_freeze );

$GLOBALS['people_on_site']  = true;
$GLOBALS['drawn_key'][30]   = 'enrLUEXAMPLECUR30';
$GLOBALS['enrollments'][30] = array_slice( $GLOBALS['enrollments'][30], 0, 1 );
$GLOBALS['admin_page']      = 'https://example.test/administrator-dashboard/';
$pages                      = freeze_pages();
$link                       = '<p class="wpcpm-student__note"><a href="https://example.test/administrator-dashboard/?wpcpm_view=students&wpcpm_enrollment=enrLUEXAMPLECUR30">Open the enrollment card</a></p>';
ck( 'in site mode, one enrollment: no Earlier tracks on either page',
	array( strpos( $pages['manager'], 'Earlier tracks' ), strpos( $pages['student'], 'Earlier tracks' ) ), array( false, false ) );
ck( 'an Administrator sees Open the enrollment card, a link of the card\'s own right after the switcher, once the Administrator Dashboard knows the Students view and has an address, to the Students view with the enrollment\'s key; the student does not',
	array( substr_count( $pages['manager'], '<!-- switcher -->' . $link ), strpos( $pages['student'], 'Open the enrollment card' ), strpos( $pages['student'], 'wpcpm_enrollment' ) ),
	array( 1, false, false ) );
ck( 'less the link, the Administrator\'s page is its drawing before release 2, and the student\'s is that drawing too',
	array( md5( str_replace( $link, '', $pages['manager'] ) ), md5( $pages['student'] ) ), array( $before_freeze['manager'], $before_freeze['student'] ) );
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

printf( "\n%s (%d checks)\n", $fail ? "FAILED ($fail)" : 'ALL PASS', $n );
exit( $fail ? 1 : 0 );
