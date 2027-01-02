<?php
/**
 * An old link to the Mentor Report Card or the Student Report Card that names only an anchor moves to the view that
 * holds the card (plan Task 14 of the Report Cards in the frame).
 *
 * Links sent before the cards had views (in mails, bookmarks, guides) name an anchor on the bare page:
 * `/mentor-dashboard/#wpcpm-availability`, `/student-dashboard/#wpcpm-report-form`, a guide's `#wpcpm-calls`, and the
 * Book a call link of the quiet-student reminders that went out before the frame, `/student-dashboard/#wpcpm-module-calls`
 * (`WPCPM_Student_Flags::booking_link()` on main). The bare page is now the Overview, which holds no such card. So each
 * Overview prints a map from each anchor to the address of the view that holds it, through the Institution Dashboard's
 * tag, and loads the dashboards' opener, which follows it, as on the Institution Dashboard.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **Each Overview prints its map**: the real `WPCPM_Mentors_Dashboard::render()` and `WPCPM_Students_Dashboard::render()`
 *   are run for the four readers (the mentor, an Administrator viewing that mentor, the student, an Administrator viewing
 *   that student). The `<script type="application/json" class="wpcpm-anchor-views">` tag is taken from the printed markup,
 *   decoded, and compared to what the reader may open: every card of `VIEW_CARDS` whose view is in `views_for()`, with
 *   the person an Administrator is looking at kept (`managed_mentor()`, `managed_student()`), plus each student
 *   `wpcpm-student-<record>` on the Mentor Report Card and each feedback form `wpcpm-feedback-<key>` on the Student
 *   Report Card. No entry for a view the reader cannot open.
 * - **The tag is data, encoded safely**: one script tag of type `application/json`, class `wpcpm-anchor-views`, encoded
 *   with `JSON_HEX_TAG | JSON_HEX_AMP`, and no tag when the map is empty.
 * - **Every view loads the opener, and only the Overview prints a map**: `WPCPM_Dashboard_Card::OPENER` is registered to
 *   `assets/js/dashboard-open.js` and enqueued on every view, since it also opens the closed row that holds an answer
 *   the browser refuses: without it Save does nothing there and says nothing. Every other view prints no map tag, and
 *   an Administrator's choice state, which holds no form with rows, neither prints one nor enqueues the opener.
 * - **The opener moves the old anchors using the printed maps**: `bin/js/report-card-anchors.js` runs
 *   `assets/js/dashboard-open.js` in node on a stand-in page with the tag texts taken directly from the rendered
 *   Overviews' printed markup.
 *
 * Run from the plugin root: php bin/test-report-card-anchors.php
 *
 * With `--maps` it prints only the four Overviews' extracted tag texts as one JSON object, for
 * `bin/js/report-card-anchors.js` run on its own.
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
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );

$MAPS_ONLY = in_array( '--maps', array_slice( $argv, 1 ), true );

$GLOBALS['opts']       = array(
	'wpcpm_mentor_page_id'  => 11,
	'wpcpm_student_page_id' => 12,
	'date_format'           => 'M j, Y',
	'time_format'           => 'H:i',
	'permalink_structure'   => '/%postname%/',
);
$GLOBALS['permalinks'] = array(
	11 => 'https://example.test/mentor-dashboard/',
	12 => 'https://example.test/student-dashboard/',
);
$GLOBALS['users']      = array();
$GLOBALS['uid']        = 0;
$GLOBALS['umeta']      = array();
$GLOBALS['clock']      = 1800000000;
$GLOBALS['scripts']    = array();
$GLOBALS['styles']     = array();
$GLOBALS['registered'] = array();
$GLOBALS['localized']  = array();
$GLOBALS['support']    = array();
$GLOBALS['filters']    = array();
$GLOBALS['settings']   = array();
$GLOBALS['flash']      = array();
$GLOBALS['events_show'] = true;
$GLOBALS['tools_on']    = true;
$GLOBALS['offers']      = array( array( 'id' => 1, 'title' => 'Example Offer' ) );
$GLOBALS['tutor']       = true;
$GLOBALS['programs']    = array();
$GLOBALS['accounts']    = array();
$GLOBALS['mentors_list'] = array();

class WP_User {
	public $ID              = 0;
	public $user_login      = '';
	public $display_name    = '';
	public $user_email      = '';
	public $user_registered = '';
	public $roles           = array();
	public $caps            = array();

	public function __construct( $id = 0, $name = '', $roles = array(), $caps = array() ) {
		$this->ID           = (int) $id;
		$this->display_name = (string) $name;
		$this->user_login   = 'user' . $this->ID;
		$this->user_email   = 'user' . $this->ID . '@example.org';
		$this->roles        = (array) $roles;
		$this->caps         = (array) $caps;
	}

	public function exists() {
		return $this->ID > 0;
	}
}

class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->message = (string) $message;
	}
	public function get_error_message() {
		return $this->message;
	}
}

class WP_Post {
	public $ID          = 0;
	public $post_status = 'publish';
	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;
	}
}

function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
// The notes box in an open My students row is the field part's textarea on the Report Card (Gate B, 18 Dec).
function esc_textarea( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $p = null ) { return (string) $s; }
function wp_kses( $s, $allowed = array() ) { return (string) $s; }
function wp_kses_post( $s ) { return (string) $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_email( $s ) { return (string) $s; }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function remove_accents( $s, $locale = '' ) { return (string) $s; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function shortcode_atts( $pairs, $atts, $shortcode = '' ) { return array_merge( $pairs, is_array( $atts ) ? array_intersect_key( $atts, $pairs ) : array() ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function date_i18n( $f, $t = false ) { return gmdate( (string) $f, false === $t ? $GLOBALS['clock'] : (int) $t ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( (string) $f, null === $t ? $GLOBALS['clock'] : (int) $t ); }
function current_datetime() { return new DateTimeImmutable( '@' . $GLOBALS['clock'] ); }
function human_time_diff( $from, $to = 0 ) { $days = (int) round( abs( $to - $from ) / DAY_IN_SECONDS ); return $days . ( 1 === $days ? ' day' : ' days' ); }
function selected( $a, $b = true, $echo = true ) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_post_status( $id ) { return isset( $GLOBALS['permalinks'][ (int) $id ] ) ? 'publish' : false; }
function get_permalink( $id = 0 ) {
	$key = $id instanceof WP_Post ? (int) $id->ID : (int) $id;
	return isset( $GLOBALS['permalinks'][ $key ] ) ? $GLOBALS['permalinks'][ $key ] : false;
}
function get_page_by_path( $path ) { return null; }
function get_queried_object_id() { return 0; }
function get_post( $id ) { return null; }
function get_posts( $args = array() ) { return array(); }
function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false; }
function get_user_by( $field, $value ) { return isset( $GLOBALS['users'][ (int) $value ] ) ? $GLOBALS['users'][ (int) $value ] : false; }
function cache_users( $ids ) { return true; }
function get_users( $args = array() ) {
	if ( isset( $args['meta_query'] ) ) {
		return array_values(
			array_filter(
				$GLOBALS['users'],
				function ( $u ) {
					return in_array( WPCPM_Roles::ROLE_STUDENT, $u->roles, true );
				}
			)
		);
	}

	return array_values( $GLOBALS['users'] );
}
function user_can( $user, $cap ) {
	$u = is_object( $user ) ? $user : get_userdata( (int) $user );
	return $u instanceof WP_User && in_array( $cap, $u->caps, true );
}
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function wp_get_current_user() { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ $GLOBALS['uid'] ] : new WP_User( 0 ); }
function current_user_can( $c ) { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) && user_can( $GLOBALS['users'][ $GLOBALS['uid'] ], $c ); }
function get_user_meta( $id, $key, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
function delete_user_meta( $id, $key ) { unset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); return true; }
function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_login_url( $redirect = '' ) { return 'https://example.test/wp-login.php'; }
function wp_logout_url( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . $path; }
function get_theme_support( $feature ) { return 'wpcpm-dashboard-frame' === $feature && array() !== $GLOBALS['support'] ? array( $GLOBALS['support'] ) : false; }
function get_avatar( $id, $size = 96, $d = '', $alt = '', $args = array() ) { return '<img class="wpcpm-frame__avatar" alt="" src="https://example.test/avatar.png">'; }
function get_avatar_url( $id, $args = null ) { return 'https://example.test/avatar.png'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce">'; }
function wp_referer_field( $display = true ) { $field = '<input type="hidden" name="_wp_http_referer" value="/here/" />'; if ( $display ) { echo $field; } return $field; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function add_action( $hook, $cb, $p = 10, $a = 1 ) {}
function add_filter( $hook, $cb, $p = 10, $a = 1 ) {}
function apply_filters( $hook, $value, ...$args ) { return array_key_exists( $hook, $GLOBALS['filters'] ) ? $GLOBALS['filters'][ $hook ] : $value; }
function wp_register_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_enqueue_style( $h ) { $GLOBALS['styles'][] = $h; }
function wp_style_is( $h, $l = 'enqueued' ) { return in_array( $h, $GLOBALS['styles'], true ); }
function wp_register_script( $h, $s = '', $d = array(), $v = false, $f = false ) { $GLOBALS['registered'][ $h ] = (string) $s; }
function wp_script_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['scripts'], true ); }
function wp_enqueue_script( $h, $s = '', $d = array(), $v = false, $f = false ) { $GLOBALS['scripts'][] = $h; }
function wp_localize_script( $h, $name, $data ) { $GLOBALS['localized'][ $h ] = $name; }

/**
 * `add_query_arg()` as WordPress builds it (bin/test-institution-anchors.php's): one key and value or an array of them,
 * set on the URL's query, the fragment kept at the end, the new keys and values put in exactly as given.
 */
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

/*
 * Stand-ins for the sibling modules both Report Cards ask while drawing their Overview and other views,
 * following bin/test-mentor-report-frame.php and bin/test-student-report-frame.php.
 */
class WPCPM_Flash {
	public static function set( $channel, $value, $user_id = 0 ) { $GLOBALS['flash'][ $channel ] = $value; }
	public static function take( $channel, $user_id = 0 ) { return isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : ''; }
	public static function peek( $channel ) { return isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : ''; }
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
	public static function field( $where, $anchor = '' ) { echo '<input type="hidden" name="wpcpm_return" value="' . esc_attr( $where ) . '" />'; }
	public static function url( $default ) { return $default; }
}

class WPCPM_Dashboards {
	public static function nothing_to_show( $audience, $can_manage ) { return 'Nothing to show.'; }
	public static function render_switcher( array $args ) { echo '<!-- switcher -->'; }
}

class WPCPM_Two_Factor {
	public static function prompt( $user ) {}
}

class WPCPM_Language {
	public static function picker( $user ) {}
}

class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';
	public static function is_track( $status ) { return 'WordPress Credits Program 150h' === (string) $status; }
	public static function hours_target( $status ) { return 0; }
	public static function hours_text( $hours, $status = '' ) { return (string) $hours; }
	public static function badge( $status ) { return ''; }
	public static function course_url( $status ) { return ''; }
	public static function label( $status ) { return (string) $status; }
	public static function labels() { return array(); }
	public static function track( $status ) { return self::is_track( $status ) ? '150h' : ''; }
	public static function program_field( $status, $u = 0 ) { return array( 'label' => 'Program', 'value' => (string) $status ); }
	public static function course_status( $status, $u = 0 ) { return (string) $status; }
}

class WPCPM_Track_Partners {
	public static function render_line( $key, $today = '', $keys = null ) { return ''; }
}

class WPCPM_Contribution_Teams {
	public static function __callStatic( $name, $args ) { return ''; }
}

class WPCPM_Content_Access {
	const META_KEY = 'wpcpm_access';
}

class WPCPM_Students_Sync {
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	const META_UPDATED     = 'wpcpm_student_updated';
	const META_ACTIVE      = 'wpcpm_student_active';
	const META_INSTITUTION = 'wpcpm_student_institution';
	const META_PROGRAM     = 'wpcpm_student_program';
	const META_COURSE      = 'wpcpm_student_course';
	public static function get_program( $id ) { return isset( $GLOBALS['programs'][ (int) $id ] ) ? $GLOBALS['programs'][ (int) $id ] : array(); }
	public static function get_mentor( $id ) { return array(); }
	public static function status_of( $program ) { return isset( $program['program'] ) ? trim( (string) $program['program'] ) : ''; }
	public static function user_for_record( $record ) {
		$id = $GLOBALS['accounts'][ (string) $record ] ?? 0;
		return $id && isset( $GLOBALS['users'][ $id ] ) ? $GLOBALS['users'][ $id ] : null;
	}
}

class WPCPM_People {
	const SOURCE_RECORD = 'record';
	public static function on_site() { return true; }
	public static function mentees_of( $id ) { return WPCPM_Mentors_Dashboard::mentees_copy( $id ); }
	public static function mentors() { return $GLOBALS['mentors_list']; }
	public static function access_of( $record ) { return ''; }
	public static function enrollment( $key, $source = '' ) { return null; }
}

class WPCPM_People_Freeze {
	public static function card_line( $user = null ): string { return ''; }
	public static function sentence( $user = null ): string { return ''; }
}

class WPCPM_Student_Questions {
	public static function waiting_count( $record ) { return 0; }
	public static function render_for( $record, $mentor_id ) { return ''; }
}

class WPCPM_Student_Report_Form {
	const STYLE = 'wpcpm-report-form';
	public static function enqueue_style(): void { wp_enqueue_style( self::STYLE ); }
	public static function status() { return ''; }
	public static function fields( $track ) { return array(); }
	public static function render( $student, $program ) { echo '<section id="wpcpm-report-form"><!-- report-form --></section>'; }
	public static function render_hours( $student, $program ) { echo '<!-- hours -->'; }
	public static function enrollment_key( $id ) { return ''; }
	public static function shown_key( $id ) { return ''; }
	public static function tracks_of( $id ) { return array(); }
	public static function hours_unlogged( $student, $program ) { return false; }
	public static function code_row( $id ) { return null; }
	public static function user_can_edit( $id ) { return false; }
	public static function message( $status ) { return array( 'info', '' ); }
}

class WPCPM_Student_Checklist {
	public static function applies( $student ) { return false; }
	public static function open_count( $student ) { return 0; }
	public static function summary( $student ) { return ''; }
	public static function report_started( $id ) { return true; }
	public static function render( $student, $viewer ) { return ''; }
}

class WPCPM_Student_Flags {
	public static function student_notice( $student, $viewer, $now = 0 ) { return ''; }
	public static function may_say_talked( $id ) { return false; }
	public static function may_say_talked_as_mentor( $id ) { return false; }
	public static function said() { return null; }
	public static function said_for( $id ) { return false; }
	public static function said_line( $for_student = true ) { return ''; }
	public static function notice_row( $student_id, $for_student = false, $now = 0 ) { return null; }
	public static function talked_form( $student_id ) { return ''; }
	public static function quiet_line( $days ) { return ''; }
	public static function mentee_line( $student_id, $viewer ) { return ''; }
}

class WPCPM_Student_Activity {
	public static function summary_for_mentor( $student_id, $record = '' ) { return array(); }
	public static function line_for( $student_id, $record = '' ) { return ''; }
}

class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return ''; }
	public static function for_record( $record, $upcoming = true ) { return array(); }
	public static function for_student( $id, $upcoming = true ) { return array(); }
	public static function for_mentor( $id, $upcoming = true ) { return array(); }
	public static function details( $call ) { return (array) $call; }
	public static function mentor_for_student( $id ) { return null; }
	public static function format_range( $start, $end, DateTimeZone $zone ) { return ''; }
}

class WPCPM_Group_Sessions {
	public static function for_mentor( $id ) { return array(); }
	public static function for_student( $id ) { return array(); }
}

class WPCPM_Mentor_Availability {
	public static function with_zone( $when, $zone ) { return $when . ' (' . str_replace( '/', ' / ', $zone->getName() ) . ')'; }
	public static function zone_sentence( $id, $whose = 'own' ) { return 'Times of ' . (int) $id . ', for ' . $whose . '.'; }
	public static function is_published( $id ) { return true; }
	public static function summary( $id ) { return ''; }
	public static function slots( $id, $days = 0 ) { return array(); }
	public static function viewer_timezone( $id ) { return new DateTimeZone( 'UTC' ); }
}

class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ARG_MONTH = 'wpcpm_month';
	const ARG_DAY   = 'wpcpm_day';
	public static function render_mentor_calls( WP_User $mentor ): void { echo '<section id="wpcpm-calls"><!-- mentor-calls --></section>'; }
	public static function render_mentor_availability( WP_User $mentor ): void { echo '<section id="wpcpm-availability"><!-- mentor-availability --></section>'; }
	public static function render_student( $student, $mentor, $lead = '', bool $events = true ): void { echo '<section id="wpcpm-calls"><!-- student-calls --></section>'; }
}

class WPCPM_Sign_Ins {
	const META_SIGN_IN = 'wpcpm_last_sign_in';
	const META_VISIT   = 'wpcpm_last_visit';
}

class WPCPM_Institution_Record {
	public static function get( $record_id ) { return array(); }
}

class WPCPM_Institutions_Index {
	public static function row( $id ) { return null; }
}

class WPCPM_Institution_Assignment {
	public static function for_student( $student_id ) { return array(); }
}

class WPCPM_Countries {
	public static function routing( $id ) { return null; }
}

class WPCPM_Test_Institutions {
	public static function is_test( $id ) { return false; }
}

class WPCPM_Manager_Booking {
	public static function url_for( $user_id ) { return ''; }
}

class WPCPM_Handbook_Assistant {
	const SLACK_PROGRAM = 'https://example.test/slack/program';
	const ARG                = 'wpcpm_ask';
	const MAX_LENGTH         = 300;
	const STUDENT_GUIDE_PATH = 'student-guide';
	public static function guides() {
		return array(
			'mentor'  => array( 'label' => 'Mentor guide', 'url' => 'https://example.test/mentor-guide/', 'slack' => 'https://example.test/slack/mentors', 'chat' => 'Ask in the mentors Slack channel' ),
			'student' => array( 'label' => 'Student guide', 'url' => 'https://example.test/student-guide/', 'slack' => 'https://example.test/slack/students', 'chat' => 'Ask in the WordPress Credits Slack channel' ),
		);
	}
	public static function is_available() { return false; }
	public static function user_can_ask() { return false; }
	public static function page_url() { return 'https://example.test/help/'; }
	public static function nonce_field() { return ''; }
}

class WPCPM_Updates {
	public static function posts( $max = 5, $audience = '' ) { return array(); }
}

class WPCPM_Start_Pages {
	public static function matcher_url() { return ''; }
	public static function start_url() { return ''; }
}

class WPCPM_Sponsor_Event {
	public static function open_for( $viewer ) { return array(); }
}

class WPCPM_Sponsor_Event_List {
	const BACK_MENTOR  = 'mentor';
	const BACK_STUDENT = 'student';
	public static function shows( WP_User $viewer ): bool { return (bool) $GLOBALS['events_show']; }
	public static function render( $viewer, $back ) { echo '<section id="wpcpm-sevents"><!-- events --></section>'; }
}

class WPCPM_Sponsor_Tools {
	const AUDIENCE_MENTORS  = 'mentors';
	const AUDIENCE_STUDENTS = 'students';
	public static function enabled( $audience ) { return (bool) $GLOBALS['tools_on']; }
	public static function offers_for( $audience, $viewer ) { return $GLOBALS['offers']; }
	public static function render( $audience, $viewer ) { echo '<section id="wpcpm-tools"><!-- tools --></section>'; }
}

class WPCPM_Tutor {
	public static function shows_card( WP_User $student, WP_User $viewer, bool $can_manage ): bool { return (bool) $GLOBALS['tutor']; }
	public static function render_card( WP_User $student, WP_User $viewer, bool $can_manage ): string { return $GLOBALS['tutor'] ? '<section id="wpcpm-tutor"><!-- tutor --></section>' : ''; }
}

class WPCPM_Administrators_Dashboard {
	const VIEW_STUDENTS = 'students';
	public static function page_url() { return 'https://example.test/administrators/'; }
	public static function view_url( $view ) { return 'https://example.test/administrators/?wpcpm_view=' . $view; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';

$GLOBALS['failed'] = 0;
$GLOBALS['checks'] = 0;

function ck( $label, $actual, $expected ) {
	++$GLOBALS['checks'];

	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}

	$GLOBALS['failed']++;
	echo "FAIL $label\n     expected: " . var_export( $expected, true ) . "\n     actual:   " . var_export( $actual, true ) . "\n";
}

$mentor_page  = 'https://example.test/mentor-dashboard/';
$student_page = 'https://example.test/student-dashboard/';

$admin        = new WP_User( 1, 'Administrator Example', array( 'administrator' ), array( WPCPM_Roles::CAP_MANAGE ) );
$admin_mentor = new WP_User( 2, 'Mentor Admin Example', array( 'administrator', WPCPM_Roles::ROLE_MENTOR ), array( WPCPM_Roles::CAP_MANAGE ) );
$mentor       = new WP_User( 7, 'Mentor Example', array( WPCPM_Roles::ROLE_MENTOR ) );
$mentor_two   = new WP_User( 8, 'Second Mentor Example', array( WPCPM_Roles::ROLE_MENTOR ) );
$student      = new WP_User( 21, 'Student Example', array( WPCPM_Roles::ROLE_STUDENT ) );
$newbie       = new WP_User( 22, 'Student Newcomer Example', array( WPCPM_Roles::ROLE_STUDENT ) );

$GLOBALS['users'] = array(
	1  => $admin,
	2  => $admin_mentor,
	7  => $mentor,
	8  => $mentor_two,
	21 => $student,
	22 => $newbie,
);

$GLOBALS['mentors_list'] = array(
	array( 'user_id' => 7 ),
	array( 'user_id' => 8 ),
);

$GLOBALS['umeta'][7][ WPCPM_Mentors_Sync::META_MENTEES ] = array(
	array( 'record_id' => 'recEXAMENTEE00001', 'name' => 'Ada Example', 'is_past' => false ),
	array( 'record_id' => 'recEXAMENTEE00002', 'name' => 'Ben Example', 'is_past' => true ),
	array( 'name' => 'Nobody Example' ),
);
$GLOBALS['umeta'][2][ WPCPM_Mentors_Sync::META_MENTEES ] = array(
	array( 'record_id' => 'recEXAMENTEE00003', 'name' => 'Cam Example', 'is_past' => false ),
);
$GLOBALS['umeta'][21][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXASTUDENT0001';
$GLOBALS['umeta'][22][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXASTUDENT0002';
$GLOBALS['programs'][21] = array( 'record_id' => 'recEXASTUDENT0001', 'program' => 'Example track', 'email' => 'student@example.org' );

/**
 * Every `<script type="application/json" class="wpcpm-anchor-views">` tag's text in rendered markup.
 *
 * @param string $html Rendered page markup.
 * @return string[] Tag texts in document order.
 */
function anchor_tags( string $html ): array {
	preg_match_all( '#<script type="application/json" class="wpcpm-anchor-views">(.*?)</script>#s', $html, $matches );

	return $matches[1];
}

/**
 * Render one view of the Mentor Report Card as a real reader sees it.
 *
 * @param WP_User $viewer Signed-in reader.
 * @param array   $get    Query arguments.
 * @return array{html:string,tags:string[],text:?string,map:?array,scripts:string[]}
 */
function render_mentor_page( WP_User $viewer, array $get = array() ): array {
	$GLOBALS['uid']     = (int) $viewer->ID;
	$GLOBALS['scripts'] = array();
	$GLOBALS['styles']  = array();
	$_GET               = $get;
	WPCPM_UI::leave();
	WPCPM_Mentors_Dashboard::forget();

	$html = WPCPM_Mentors_Dashboard::render( array() );
	$tags = anchor_tags( $html );
	$text = 1 === count( $tags ) ? $tags[0] : null;
	$map  = null === $text ? null : json_decode( $text, true );

	return array(
		'html'    => $html,
		'tags'    => $tags,
		'text'    => $text,
		'map'     => is_array( $map ) ? $map : null,
		'scripts' => $GLOBALS['scripts'],
	);
}

/**
 * Render one view of the Student Report Card as a real reader sees it.
 *
 * @param WP_User $viewer Signed-in reader.
 * @param array   $get    Query arguments.
 * @return array{html:string,tags:string[],text:?string,map:?array,scripts:string[]}
 */
function render_student_page( WP_User $viewer, array $get = array() ): array {
	$GLOBALS['uid']     = (int) $viewer->ID;
	$GLOBALS['scripts'] = array();
	$GLOBALS['styles']  = array();
	$_GET               = $get;
	WPCPM_UI::leave();
	WPCPM_Students_Dashboard::forget();

	$html = WPCPM_Students_Dashboard::render( array() );
	$tags = anchor_tags( $html );
	$text = 1 === count( $tags ) ? $tags[0] : null;
	$map  = null === $text ? null : json_decode( $text, true );

	return array(
		'html'    => $html,
		'tags'    => $tags,
		'text'    => $text,
		'map'     => is_array( $map ) ? $map : null,
		'scripts' => $GLOBALS['scripts'],
	);
}

/** A map, one entry to a line, as the report quotes it. */
function show_map( string $who, $map ): void {
	echo "     $who:\n";
	if ( ! is_array( $map ) ) {
		echo "       (no map tag printed)\n";
		return;
	}
	foreach ( $map as $anchor => $url ) {
		echo "       #$anchor => $url\n";
	}
}

$overviews = array(
	'mentor'        => render_mentor_page( $mentor ),
	'mentor_admin'  => render_mentor_page( $admin, array( 'wpcpm_mentor' => '7' ) ),
	'student'       => render_student_page( $student ),
	'student_admin' => render_student_page( $admin, array( 'wpcpm_student_view' => '21' ) ),
);

$texts = array();
$maps  = array();
foreach ( $overviews as $who => $rendered ) {
	$texts[ $who ] = $rendered['text'];
	$maps[ $who ]  = $rendered['map'];
}

if ( $MAPS_ONLY ) {
	echo json_encode( $texts ) . "\n";
	exit( 0 );
}

echo "=== The four maps printed by the Overviews ===\n";
show_map( 'the mentor, on their own Mentor Report Card', $maps['mentor'] );
show_map( 'an Administrator viewing that mentor', $maps['mentor_admin'] );
show_map( 'the student, on their own Student Report Card', $maps['student'] );
show_map( 'an Administrator viewing that student', $maps['student_admin'] );

echo "\n=== The Mentor Report Card Overview prints the map the reader may open ===\n";

ck( 'the mentor\'s rendered Overview prints its root and exactly one anchor-views script tag', array(
	false !== strpos( $overviews['mentor']['html'], 'wpcpm-mentor--overview' ),
	count( $overviews['mentor']['tags'] ),
), array( true, 1 ) );
ck( 'the mentor: every card of every view of theirs, each at its view, then each of their students at My students with the student named', $maps['mentor'], array(
	'wpcpm-student'                   => $mentor_page . '?wpcpm_view=students',
	'wpcpm-mentees'                   => $mentor_page . '?wpcpm_view=students',
	'wpcpm-student-recEXAMENTEE00001' => $mentor_page . '?wpcpm_view=students&wpcpm_student=recEXAMENTEE00001',
	'wpcpm-student-recEXAMENTEE00002' => $mentor_page . '?wpcpm_view=students&wpcpm_student=recEXAMENTEE00002',
	'wpcpm-calls'                     => $mentor_page . '?wpcpm_view=calls',
	'wpcpm-availability'              => $mentor_page . '?wpcpm_view=availability',
	'wpcpm-sevents'                   => $mentor_page . '?wpcpm_view=events',
	'wpcpm-tools'                     => $mentor_page . '?wpcpm_view=tools',
) );
ck( 'and each card\'s address is the one view_card_url() gives that card, before its anchor', array_map( function ( $card ) use ( $maps ) { return is_array( $maps['mentor'] ) ? ( $maps['mentor'][ 'wpcpm-' . $card ] ?? null ) : null; }, array( 'calls', 'availability', 'sevents', 'tools' ) ), array_map( function ( $card ) { return strstr( WPCPM_Mentors_Dashboard::view_card_url( $card ), '#', true ); }, array( 'calls', 'availability', 'sevents', 'tools' ) ) );
ck( 'and a student\'s address is the one the Overview\'s Add a note and the digest give them', is_array( $maps['mentor'] ) ? ( $maps['mentor']['wpcpm-student-recEXAMENTEE00001'] ?? null ) : null, strstr( WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, WPCPM_Mentor_Notes::anchor( 'recEXAMENTEE00001' ), array( 'wpcpm_student' => 'recEXAMENTEE00001' ) ), '#', true ) );

ck( 'an Administrator\'s rendered Mentor Overview prints its root and exactly one anchor-views script tag', array(
	false !== strpos( $overviews['mentor_admin']['html'], 'wpcpm-mentor--overview' ),
	count( $overviews['mentor_admin']['tags'] ),
), array( true, 1 ) );
ck( 'an Administrator viewing the mentor: My students, Calls, Availability and Tools and resources, each at the mentor, and no Events, which their views never hold', $maps['mentor_admin'], array(
	'wpcpm-student'                   => $mentor_page . '?wpcpm_view=students&wpcpm_mentor=7',
	'wpcpm-mentees'                   => $mentor_page . '?wpcpm_view=students&wpcpm_mentor=7',
	'wpcpm-student-recEXAMENTEE00001' => $mentor_page . '?wpcpm_view=students&wpcpm_student=recEXAMENTEE00001&wpcpm_mentor=7',
	'wpcpm-student-recEXAMENTEE00002' => $mentor_page . '?wpcpm_view=students&wpcpm_student=recEXAMENTEE00002&wpcpm_mentor=7',
	'wpcpm-calls'                     => $mentor_page . '?wpcpm_view=calls&wpcpm_mentor=7',
	'wpcpm-availability'              => $mentor_page . '?wpcpm_view=availability&wpcpm_mentor=7',
	'wpcpm-tools'                     => $mentor_page . '?wpcpm_view=tools&wpcpm_mentor=7',
) );

$GLOBALS['events_show'] = false;
$GLOBALS['offers']      = array();
$quiet                  = render_mentor_page( $mentor )['map'];
ck( 'a mentor with no event and no offer: no Events in the map their Overview prints, and #wpcpm-tools still at Tools and resources', is_array( $quiet ) ? array( isset( $quiet['wpcpm-sevents'] ), isset( $quiet['wpcpm-tools'] ), isset( $quiet['wpcpm-availability'] ) ) : null, array( false, true, true ) );
$GLOBALS['events_show'] = true;
$GLOBALS['offers']      = array( array( 'id' => 1, 'title' => 'Example Offer' ) );

$own_admin = render_mentor_page( $admin_mentor )['map'];
ck( 'an Administrator on their own Mentor Report Card prints a map with no mentor argument in any address', is_array( $own_admin ) ? array( count( $own_admin ) > 0, false !== strpos( implode( ' ', $own_admin ), 'wpcpm_mentor=' ) ) : null, array( true, false ) );

echo "\n=== The Student Report Card Overview prints the map the reader may open ===\n";

ck( 'the student\'s rendered Overview prints its root and exactly one anchor-views script tag', array(
	false !== strpos( $overviews['student']['html'], 'wpcpm-student--overview' ),
	count( $overviews['student']['tags'] ),
), array( true, 1 ) );
ck( 'the student: every card of every view of theirs, each at its view, each feedback form at Report form, and the reminders\' #wpcpm-module-calls at My mentor', $maps['student'], array(
	'wpcpm-module-course' => $student_page . '?wpcpm_view=program',
	'wpcpm-report-form'   => $student_page . '?wpcpm_view=report',
	'wpcpm-module-forms'  => $student_page . '?wpcpm_view=report',
	'wpcpm-feedback'      => $student_page . '?wpcpm_view=report&wpcpm_page=feedback',
	'wpcpm-feedback-f1'   => $student_page . '?wpcpm_view=report&wpcpm_page=feedback',
	'wpcpm-feedback-f2'   => $student_page . '?wpcpm_view=report&wpcpm_page=feedback',
	'wpcpm-feedback-f3'   => $student_page . '?wpcpm_view=report&wpcpm_page=feedback',
	'wpcpm-calls'         => $student_page . '?wpcpm_view=mentor',
	'wpcpm-module-calls'  => $student_page . '?wpcpm_view=mentor',
	'wpcpm-tutor'         => $student_page . '?wpcpm_view=ai-mentor',
	'wpcpm-module-tutor'  => $student_page . '?wpcpm_view=ai-mentor',
	'wpcpm-sevents'       => $student_page . '?wpcpm_view=events',
	'wpcpm-tools'         => $student_page . '?wpcpm_view=tools',
	'wpcpm-module-tools'  => $student_page . '?wpcpm_view=tools',
) );
ck( 'and #wpcpm-module-calls goes where booking_link() sends a student with a mentor now, before its anchor', is_array( $maps['student'] ) ? ( $maps['student']['wpcpm-module-calls'] ?? null ) : null, strstr( WPCPM_Students_Dashboard::view_card_url( 'module-calls', 0, 'wpcpm-module-calls' ), '#', true ) );

ck( 'an Administrator\'s rendered Student Overview prints its root and exactly one anchor-views script tag', array(
	false !== strpos( $overviews['student_admin']['html'], 'wpcpm-student--overview' ),
	count( $overviews['student_admin']['tags'] ),
), array( true, 1 ) );
ck( 'an Administrator viewing the student: each address at the student, and no Events, which their views never hold', $maps['student_admin'], array(
	'wpcpm-module-course' => $student_page . '?wpcpm_view=program&wpcpm_student_view=21',
	'wpcpm-report-form'   => $student_page . '?wpcpm_view=report&wpcpm_student_view=21',
	'wpcpm-module-forms'  => $student_page . '?wpcpm_view=report&wpcpm_student_view=21',
	'wpcpm-feedback'      => $student_page . '?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=21',
	'wpcpm-feedback-f1'   => $student_page . '?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=21',
	'wpcpm-feedback-f2'   => $student_page . '?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=21',
	'wpcpm-feedback-f3'   => $student_page . '?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=21',
	'wpcpm-calls'         => $student_page . '?wpcpm_view=mentor&wpcpm_student_view=21',
	'wpcpm-module-calls'  => $student_page . '?wpcpm_view=mentor&wpcpm_student_view=21',
	'wpcpm-tutor'         => $student_page . '?wpcpm_view=ai-mentor&wpcpm_student_view=21',
	'wpcpm-module-tutor'  => $student_page . '?wpcpm_view=ai-mentor&wpcpm_student_view=21',
	'wpcpm-tools'         => $student_page . '?wpcpm_view=tools&wpcpm_student_view=21',
	'wpcpm-module-tools'  => $student_page . '?wpcpm_view=tools&wpcpm_student_view=21',
) );

$GLOBALS['tutor'] = false;
$newcomer         = render_student_page( $newbie )['map'];
ck( 'a student with no program yet and no AI Mentor: no Report form, no feedback form and no AI Mentor in the map their Overview prints, My mentor kept', is_array( $newcomer ) ? array( isset( $newcomer['wpcpm-report-form'] ), isset( $newcomer['wpcpm-feedback-f1'] ), isset( $newcomer['wpcpm-tutor'] ), $newcomer['wpcpm-module-calls'] ?? null ) : null, array( false, false, false, $student_page . '?wpcpm_view=mentor' ) );
$GLOBALS['tutor']       = true;
$GLOBALS['tools_on']    = false;
$GLOBALS['events_show'] = false;
$plain                  = render_student_page( $student )['map'];
ck( 'the students\' offers switched off and no event: no Events in the map the student\'s Overview prints, and the old ways to the tools still at Tools and resources', is_array( $plain ) ? array( isset( $plain['wpcpm-tools'] ), isset( $plain['wpcpm-module-tools'] ), isset( $plain['wpcpm-sevents'] ) ) : null, array( true, true, false ) );
$GLOBALS['tools_on']    = true;
$GLOBALS['events_show'] = true;

echo "\n=== The printed tag is data, encoded safely ===\n";

ck( 'each Overview\'s printed tag encodes as wp_json_encode() with JSON_HEX_TAG and JSON_HEX_AMP', array(
	is_string( $texts['mentor_admin'] ) && is_array( $maps['mentor_admin'] ) && $texts['mentor_admin'] === wp_json_encode( $maps['mentor_admin'], JSON_HEX_TAG | JSON_HEX_AMP ),
	is_string( $texts['student_admin'] ) && is_array( $maps['student_admin'] ) && $texts['student_admin'] === wp_json_encode( $maps['student_admin'], JSON_HEX_TAG | JSON_HEX_AMP ),
), array( true, true ) );
ck( 'an address with an ampersand in it holds no raw & in the printed tag', array(
	is_array( $maps['mentor_admin'] ) && false !== strpos( implode( '', $maps['mentor_admin'] ), '&' ),
	is_string( $texts['mentor_admin'] ) ? strpos( $texts['mentor_admin'], '&' ) : null,
	is_array( $maps['student_admin'] ) && false !== strpos( implode( '', $maps['student_admin'] ), '&' ),
	is_string( $texts['student_admin'] ) ? strpos( $texts['student_admin'], '&' ) : null,
), array( true, false, true, false ) );

$saved_permalinks      = $GLOBALS['permalinks'];
$GLOBALS['permalinks'] = array();
$empty_mentor          = render_mentor_page( $mentor );
$empty_student         = render_student_page( $student );
$GLOBALS['permalinks'] = $saved_permalinks;
ck( 'when a card page has no published URL, neither Overview prints an anchor-views script tag', array(
	count( $empty_mentor['tags'] ),
	false !== strpos( $empty_mentor['html'], 'wpcpm-anchor-views' ),
	count( $empty_student['tags'] ),
	false !== strpos( $empty_student['html'], 'wpcpm-anchor-views' ),
), array( 0, false, 0, false ) );
ck( 'and the Institution Dashboard\'s own tag is as it was when it is handed no map', WPCPM_Institutions_Dashboard::anchor_views_script( array( 'overview' ), '' ), '' );

echo "\n=== Every view loads the opener, and only the Overview prints a map ===\n";

ck( 'each of the four rendered Overviews enqueues the dashboards\' opener', array(
	in_array( WPCPM_Dashboard_Card::OPENER, $overviews['mentor']['scripts'], true ),
	in_array( WPCPM_Dashboard_Card::OPENER, $overviews['mentor_admin']['scripts'], true ),
	in_array( WPCPM_Dashboard_Card::OPENER, $overviews['student']['scripts'], true ),
	in_array( WPCPM_Dashboard_Card::OPENER, $overviews['student_admin']['scripts'], true ),
), array( true, true, true, true ) );
ck( 'the opener handle is registered to assets/js/dashboard-open.js', array(
	WPCPM_Dashboard_Card::OPENER,
	$GLOBALS['registered'][ WPCPM_Dashboard_Card::OPENER ] ?? '',
), array( 'wpcpm-dashboard-open', WPCPM_PLUGIN_URL . 'assets/js/dashboard-open.js' ) );

$mentor_other_views = array( 'students', 'calls', 'availability', 'events', 'tools' );
$mentor_other       = array();
foreach ( $mentor_other_views as $view ) {
	$page                  = render_mentor_page( $mentor, array( 'wpcpm_view' => $view ) );
	$mentor_other[ $view ] = array(
		false !== strpos( $page['html'], 'wpcpm-mentor--' . $view ),
		count( $page['tags'] ),
		false !== strpos( $page['html'], 'wpcpm-anchor-views' ),
		in_array( WPCPM_Dashboard_Card::OPENER, $page['scripts'], true ),
	);
}
ck( 'every non-Overview view of the Mentor Report Card renders its view with the opener and no map tag', $mentor_other, array_fill_keys( $mentor_other_views, array( true, 0, false, true ) ) );

$mentor_admin_views = array( 'students', 'calls', 'availability' );
$mentor_admin_other = array();
foreach ( $mentor_admin_views as $view ) {
	$page                        = render_mentor_page( $admin, array( 'wpcpm_mentor' => '7', 'wpcpm_view' => $view ) );
	$mentor_admin_other[ $view ] = array(
		false !== strpos( $page['html'], 'wpcpm-mentor--' . $view ),
		count( $page['tags'] ),
		false !== strpos( $page['html'], 'wpcpm-anchor-views' ),
		in_array( WPCPM_Dashboard_Card::OPENER, $page['scripts'], true ),
	);
}
ck( 'and the same for an Administrator viewing each non-Overview Mentor view', $mentor_admin_other, array_fill_keys( $mentor_admin_views, array( true, 0, false, true ) ) );

$mentor_choice = render_mentor_page( $admin );
ck( 'the Mentor Report Card\'s Administrator choice state prints no map tag and no opener', array(
	false !== strpos( $mentor_choice['html'], 'Choose a mentor' ),
	count( $mentor_choice['tags'] ),
	false !== strpos( $mentor_choice['html'], 'wpcpm-anchor-views' ),
	in_array( WPCPM_Dashboard_Card::OPENER, $mentor_choice['scripts'], true ),
), array( true, 0, false, false ) );

$student_other_views = array( 'program', 'report', 'mentor', 'ai-mentor', 'events', 'tools' );
$student_other       = array();
foreach ( $student_other_views as $view ) {
	$page                   = render_student_page( $student, array( 'wpcpm_view' => $view ) );
	$student_other[ $view ] = array(
		false !== strpos( $page['html'], 'wpcpm-student--' . $view ),
		count( $page['tags'] ),
		false !== strpos( $page['html'], 'wpcpm-anchor-views' ),
		in_array( WPCPM_Dashboard_Card::OPENER, $page['scripts'], true ),
	);
}
ck( 'every non-Overview view of the Student Report Card renders its view with the opener and no map tag', $student_other, array_fill_keys( $student_other_views, array( true, 0, false, true ) ) );

$student_admin_views = array( 'program', 'report', 'mentor', 'ai-mentor' );
$student_admin_other = array();
foreach ( $student_admin_views as $view ) {
	$page                         = render_student_page( $admin, array( 'wpcpm_student_view' => '21', 'wpcpm_view' => $view ) );
	$student_admin_other[ $view ] = array(
		false !== strpos( $page['html'], 'wpcpm-student--' . $view ),
		count( $page['tags'] ),
		false !== strpos( $page['html'], 'wpcpm-anchor-views' ),
		in_array( WPCPM_Dashboard_Card::OPENER, $page['scripts'], true ),
	);
}
ck( 'and the same for an Administrator viewing each non-Overview Student view', $student_admin_other, array_fill_keys( $student_admin_views, array( true, 0, false, true ) ) );

$student_choice = render_student_page( $admin );
ck( 'the Student Report Card\'s Administrator choice state prints no map tag and no opener', array(
	false !== strpos( $student_choice['html'], 'Choose a student' ),
	count( $student_choice['tags'] ),
	false !== strpos( $student_choice['html'], 'wpcpm-anchor-views' ),
	in_array( WPCPM_Dashboard_Card::OPENER, $student_choice['scripts'], true ),
), array( true, 0, false, false ) );

echo "\n=== The opener's move, run by node on the printed maps ===\n";
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$process = proc_open(
		escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/report-card-anchors.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/dashboard-open.js' ) . ' ' . escapeshellarg( (string) json_encode( $texts ) ) . ' 2>&1',
		array( 1 => array( 'pipe', 'w' ) ),
		$pipes
	);

	$out = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );

	fclose( $pipes[1] );

	$status  = proc_close( $process );
	$ran     = 0;
	$differ  = 0;
	$summary = null;

	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) ) {
			++$ran;
			++$GLOBALS['checks'];
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			++$differ;
			++$GLOBALS['checks'];
			++$GLOBALS['failed'];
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

	ck( 'the script ran scenarios, the four printed Overview maps\' among them', array( $ran > 0, count( preg_grep( '/^(ok   |FAIL )the map printed by /', $out ) ) ), array( true, 4 ) );
	ck( 'and its own summary counts the scenarios and the failures shown above', $summary, array( $ran, $differ ) );
	ck( 'and node ended with a status of 0, or of 1 when a scenario differed', $status, $differ ? 1 : 0 );
}

echo "\n" . ( $GLOBALS['failed'] ? $GLOBALS['failed'] . ' of ' . $GLOBALS['checks'] . ' checks failed' : 'all passed (' . $GLOBALS['checks'] . ' checks)' ) . "\n";
exit( $GLOBALS['failed'] ? 1 : 0 );
