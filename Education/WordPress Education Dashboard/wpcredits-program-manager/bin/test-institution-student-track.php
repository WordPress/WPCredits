<?php
/**
 * A school's representative chooses the track of a student who waits for a decision.
 *
 * What each block pins, and why:
 *
 * - **Who may choose.** The school's own representative and an Administrator; never another school's, a tutor, the
 *   student, a mentor or somebody signed out, and nothing at all on a wrong nonce. The policy answers, through the
 *   roster's claim, so a stranger's press is counted there as every other one is.
 * - **When.** Only while the student waits. After the decision the field is gone, and a press sent after it changes
 *   nothing and says so: the state is compared under the person's lock, in the moment another request can still win.
 * - **What it writes.** The track alone, through the record's own way of writing: one history row that says who chose
 *   what, one row in the school's own history, no change of the state, no email and no other field.
 * - **Whose choice it is.** The page says who chose the track that stands in the box: the school or an Administrator, by
 *   the record's history, else the student, whose answer in the form the record holds in the same field. A track that is
 *   off the site, or that nobody is on record for, is named and never put in the box.
 * - **The words.** No page of a school promises a mentor, and none names the old system.
 *
 * The store, its lock, the states, the roster's claim, the policy and the log are the real ones.
 *
 * Run from the plugin root:  php bin/test-institution-student-track.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']           = array( 'date_format' => 'j F Y' );
$GLOBALS['umeta']          = array();
$GLOBALS['users']          = array();
$GLOBALS['posts']          = array();
$GLOBALS['pmeta']          = array();
$GLOBALS['uid']            = 0;
$GLOBALS['manage']         = array();
$GLOBALS['members']        = array();
$GLOBALS['levels']         = array();
$GLOBALS['settled']        = array();
$GLOBALS['actions']        = array();
$GLOBALS['mails']          = array();
$GLOBALS['nonces']         = array();
$GLOBALS['nonce_fails']    = false;
$GLOBALS['people_on_site'] = true;
$GLOBALS['frozen']         = false;
$GLOBALS['between']        = null;
$GLOBALS['today']          = '2026-12-31';

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '' ) { $this->ID = $id; $this->display_name = $name; $this->user_email = $email; }
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_name = '', $post_content = '', $post_type = '', $post_status = 'publish', $post_author = 0, $post_date_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) {
	if ( isset( $GLOBALS['watched'][ $s ] ) ) { $GLOBALS['watched'][ $s ][] = determine_locale(); }
	return $s;
}
function get_locale() { return 'en_US'; }
function determine_locale() { return $GLOBALS['switched'] ?? $GLOBALS['reads_in'] ?? 'en_US'; }
function switch_to_locale( $locale ) { $GLOBALS['switched'] = $locale; return true; }
function restore_previous_locale() { unset( $GLOBALS['switched'] ); return true; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return sanitize_text_field( $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $c, $f = '' ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c = null, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $h; }
function add_filter() {}
function apply_filters( $tag, $value ) { return $value; }
function register_post_type() {}
function wp_mail( $to, $subject = '', $message = '' ) { $GLOBALS['mails'][] = $to; return true; }
function date_i18n( $f, $t = null ) { return gmdate( $f, (int) $t ); }
function wp_date( $f, $t = null, $z = null ) { return null === $t ? gmdate( $f, strtotime( $GLOBALS['today'] . ' 12:00:00 UTC' ) ) : gmdate( $f, $t ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
function get_users( $a = array() ) { return array(); }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && 0 === strcasecmp( $user->user_email, (string) $value ) ) ) { return $user; }
	}
	return false;
}
require_once __DIR__ . '/stubs/caps.php';

function wp_insert_post( $a, $error = false ) {
	static $next = 5000;
	$post = new WP_Post();
	foreach ( $a as $field => $value ) { if ( property_exists( $post, $field ) ) { $post->$field = $value; } }
	$post->ID                      = ++$next;
	$post->post_date_gmt           = gmdate( 'Y-m-d H:i:s', 1700000000 + $post->ID );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return 0; }
	foreach ( $postarr as $field => $value ) { if ( 'ID' !== $field ) { $GLOBALS['posts'][ $id ]->$field = $value; } }
	return $id;
}
function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
function get_post_time( $f, $gmt = false, $post = null, $translate = false ) { return strtotime( $post->post_date_gmt . ' UTC' ); }
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	return $single ? ( $rows ? $rows[0] : '' ) : $rows;
}
function update_post_meta( $id, $key, $value ) { $GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value ); return true; }
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['pmeta'][ (int) $id ][ $key ][] = $value; return 1; }
function delete_post_meta( $id, $key, $value = '' ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return true; }
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
/** The store lets go of its copy under the lock: the moment a check can play another request in, once. */
function wp_cache_delete( $key, $group = '' ) {
	if ( is_callable( $GLOBALS['between'] ) ) {
		$between            = $GLOBALS['between'];
		$GLOBALS['between'] = null;
		$between();
	}
	return true;
}
function do_action( $hook, ...$args ) { $GLOBALS['actions'][] = array_merge( array( $hook ), $args ); }
/** The two shapes of query the store and the log ask: by one meta pair or author for the first, by a meta query for the second. */
function get_posts( $a = array() ) {
	$GLOBALS['post_reads'] = ( $GLOBALS['post_reads'] ?? 0 ) + 1;
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		$clause = $a['meta_query'][0] ?? ( isset( $a['meta_key'] ) ? array( 'key' => $a['meta_key'], 'value' => $a['meta_value'] ?? null ) : null );
		$rows   = null === $clause ? array() : ( $GLOBALS['pmeta'][ $post->ID ][ $clause['key'] ] ?? array() );
		if ( isset( $a['post_type'] ) && ! in_array( $post->post_type, (array) $a['post_type'], true ) ) { continue; }
		if ( isset( $a['post_status'] ) && 'any' !== $a['post_status'] && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) { continue; }
		if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) { continue; }
		if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) { continue; }
		if ( null !== $clause && ( array() === $rows || ( null !== $clause['value'] && ! in_array( strtolower( (string) $rows[0] ), array_map( 'strtolower', array_map( 'strval', (array) $clause['value'] ) ), true ) ) ) ) { continue; }
		$out[] = $post;
	}
	$newest_first = isset( $a['meta_query'] );
	usort( $out, static function ( $x, $y ) use ( $newest_first ) { return $newest_first ? $y->ID - $x->ID : $x->ID - $y->ID; } );
	return isset( $a['fields'] ) && 'ids' === $a['fields'] ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
}

function check_admin_referer( $a = -1, $q = '_wpnonce' ) {
	$GLOBALS['nonces'][] = $a;
	if ( $GLOBALS['nonce_fails'] ) { throw new Exception( 'nonce' ); }
	return true;
}
function wp_referer_field( $display = true ) { return '<input type="hidden" name="_wp_http_referer" value="/institution-dashboard/?wpcpm_view=students" />'; }
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) {
	$field = '<input type="hidden" id="' . $n . '" name="' . $n . '" value="nonce-' . esc_attr( $a ) . '" />' . ( $r ? wp_referer_field( false ) : '' );
	if ( $e ) { echo $field; }
	return $field;
}
function wp_create_nonce( $a = -1 ) { return 'nonce-' . $a; }
function is_admin() { return false; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_get_referer() { return 'https://example.test/institution-dashboard/?wpcpm_view=students'; }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect:' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die' ); }

/** The flash without its memory of what a request took: a press and the drawing after it run in one process here. */
class WPCPM_Flash {
	public static function set( $channel, $value, $user_id = 0 ) { $GLOBALS['flash'][ $GLOBALS['uid'] ][ $channel ] = $value; }
	public static function take( $channel, $user_id = 0 ) {
		$value = $GLOBALS['flash'][ $GLOBALS['uid'] ][ $channel ] ?? '';
		unset( $GLOBALS['flash'][ $GLOBALS['uid'] ][ $channel ] );
		return $value;
	}
}
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return is_scalar( $v ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $v ) ); }
	public static function fields() { return array( 'student_requested_track' => 'Requested track', 'student_import_key' => 'Site import key' ); }
}
class WPCPM_Students_Sync {
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	const META_PROGRAM     = 'wpcpm_student_program';
	const META_INSTITUTION = 'wpcpm_student_institution';
}
class WPCPM_Institution_Members {
	const LEVEL_REPRESENTATIVE = 'representative';
	const LEVEL_TUTOR          = 'tutor';
	const META_RECORD_ID       = '_wpcpm_inst_record';
	public static function level_of( $user = null ) { return $GLOBALS['levels'][ is_object( $user ) ? (int) $user->ID : (int) $user ] ?? 'representative'; }
	public static function memberships_of( $user ) { return $GLOBALS['members'][ is_object( $user ) ? (int) $user->ID : (int) $user ] ?? array(); }
}
class WPCPM_Institution_Agreement {
	public static function is_settled( $id ) { return in_array( $id, $GLOBALS['settled'], true ); }
}
class WPCPM_Settings {
	public static function get() { return array(); }
	public static function get_value( $key, $default = '' ) { return 'people_on_site' === $key ? $GLOBALS['people_on_site'] : $default; }
}
class WPCPM_Institutions_Dashboard {
	public static function way_back( $card ) { return 'https://example.test/institution-dashboard/?card=' . $card; }
}
/** The tracks the site runs, by status, and the list "Enroll students" offers a school. */
class WPCPM_Tracks {
	public static function live() {
		return array(
			'Status A' => array( 'key' => 'track-a', 'label' => 'Track A' ),
			'Status B' => array( 'key' => 'track-b', 'label' => 'Track B' ),
			'Status C' => array( 'key' => 'track-c', 'label' => 'Track C' ),
		);
	}
}
/** The tracks the site keeps, live or not, by post ID: only the ones a check plants. */
class WPCPM_Track_Store {
	public static function all_ids() { return array_keys( $GLOBALS['kept_tracks'] ?? array() ); }
	public static function get( $id ) { return $GLOBALS['kept_tracks'][ $id ] ?? null; }
}
class WPCPM_Program {
	public static function labels() { return array( 'Status A' => 'Track A', 'Status B' => 'Track B', 'Status C' => 'Track C' ); }
}
class WPCPM_Institutions {
	public static function offered_programs() { return array( 'Status A' => 'Track A', 'Status B' => 'Track B' ); }
}
class WPCPM_People_Freeze {
	public static function holds() { return $GLOBALS['frozen']; }
	public static function sentence( $user = null ) { return 'The records are being moved. Try again after 18:00 UTC.'; }
}

require_once __DIR__ . '/stubs/specialchars.php';
require_once __DIR__ . '/stubs/internal-words.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
foreach (
	array(
		'class-wpcpm-roles.php',
		'class-wpcpm-request.php',
		'class-wpcpm-typed-text.php',
		'class-wpcpm-form-errors.php',
		'class-wpcpm-lock.php',
		'class-wpcpm-language.php',
		'class-wpcpm-ceiling.php',
		'class-wpcpm-refusal-meter.php',
		'class-wpcpm-icons.php',
		'class-wpcpm-ui.php',
		'class-wpcpm-dashboard-card.php',
		'class-wpcpm-dates.php',
		'modules/class-wpcpm-people-keys.php',
		'modules/class-wpcpm-enrollment-states.php',
		'modules/class-wpcpm-enrollments.php',
		'modules/class-wpcpm-people.php',
		'modules/class-wpcpm-institution-roster.php',
		'modules/class-wpcpm-institution-audit.php',
		'modules/class-wpcpm-institution-policy.php',
		'modules/class-wpcpm-institution-tracks.php',
	) as $file
) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}

$fails = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fails, $total;
	++$total;
	if ( $actual === $expected ) { echo "  ok   {$label}\n"; return; }
	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function finish() {
	global $fails, $total;
	printf( "\n%s (%d checks)\n", $fails ? "{$fails} FAILED" : 'ALL PASS', $total );
	exit( $fails ? 1 : 0 );
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, $needle ); }

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-track.php';
ck( 'the class file exists', file_exists( $class_file ), true );
if ( ! file_exists( $class_file ) ) { finish(); }
require_once $class_file;

const SCHOOL_A = 'recINSTAEXAMPLE01';
const SCHOOL_B = 'recINSTBEXAMPLE01';
const WAITS    = 'enrWAITSEXAMPLE01';

/** One enrollment as the store keeps it: a private post, its key as its title, one meta row a field. */
function enrollment( $id, $key, array $fields, $author = 0 ) {
	$post                    = new WP_Post();
	$post->ID                = $id;
	$post->post_type         = WPCPM_Enrollments::POST_TYPE;
	$post->post_status       = 'private';
	$post->post_title        = $key;
	$post->post_author       = (string) $author;
	$post->post_date_gmt     = '2026-12-01 10:00:00';
	$GLOBALS['posts'][ $id ] = $post;
	foreach ( array_merge( array( 'key' => $key, 'current' => '1' ), $fields ) as $field => $value ) {
		$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}
}

/** School A with one student who waits (post 900) and one enrolled (post 901), and everybody who might press. */
function world( array $over = array() ) {
	foreach ( array( 'umeta', 'posts', 'pmeta', 'actions', 'mails', 'nonces', 'flash', 'levels', 'kept_tracks' ) as $empty ) { $GLOBALS[ $empty ] = array(); }
	$GLOBALS['opts']           = array( 'date_format' => 'j F Y' );
	$GLOBALS['nonce_fails']    = false;
	$GLOBALS['frozen']         = false;
	$GLOBALS['between']        = null;
	$GLOBALS['people_on_site'] = true;
	$GLOBALS['manage']         = array( 1 );
	$GLOBALS['settled']        = array( SCHOOL_A, SCHOOL_B );
	$GLOBALS['members']        = array( 2 => array( SCHOOL_A ), 3 => array( SCHOOL_B ), 4 => array( SCHOOL_A ) );
	$GLOBALS['levels']         = array( 4 => 'tutor' );
	$GLOBALS['users']          = array();
	foreach ( array( 1 => 'Admin Example', 2 => 'Representative Example', 3 => 'Other School Example', 4 => 'Tutor Example', 5 => 'Mentor Example', 10 => 'Student Example' ) as $id => $name ) {
		$GLOBALS['users'][ $id ] = new WP_User( $id, $name, 'account.' . $id . '@example.org' );
	}
	enrollment(
		900,
		WAITS,
		array_merge(
			array( 'name' => 'Waiting Example', 'email' => 'waiting@example.org', 'state' => 'registered', 'institution' => SCHOOL_A, 'track' => '', 'status' => '', 'start' => '2026-12-01', 'registration' => array() ),
			$over
		)
	);
	enrollment( 901, 'enrTAKENEXAMPLE01', array( 'name' => 'Enrolled Example', 'email' => 'enrolled@example.org', 'state' => 'enrolled', 'institution' => SCHOOL_A, 'track' => 'track-a', 'status' => 'Status A' ) );
}

/** The form as one reader is drawn it. */
function form_for( $viewer, $key = WAITS ) {
	$GLOBALS['uid'] = $viewer;
	return WPCPM_Institution_Student_Track::form( $key );
}

/** Press the button as one reader; how the request ended, `redirect:` with the address when it went back. */
function press( $viewer, $track, $key = WAITS, $was = null ) {
	$GLOBALS['uid'] = $viewer;
	$_POST          = array(
		'action' => WPCPM_Institution_Student_Track::ACTION,
		'record' => $key,
		'track'  => $track,
		'was'    => null === $was ? field( 'track' ) : $was,
	);
	try {
		WPCPM_Institution_Student_Track::handle_save();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
	return 'the handler returned';
}

/** What the page says after a press: the outcome's tone and its words. */
function outcome( $viewer = null ) {
	if ( null !== $viewer ) { $GLOBALS['uid'] = $viewer; }
	$html = WPCPM_Institution_Student_Track::outcome();
	return 1 === preg_match( '/<p class="[^"]*is-([a-z]+)"[^>]*>(.*)<\/p>/s', $html, $m ) ? array( $m[1], html_entity_decode( $m[2], ENT_QUOTES ) ) : $html;
}

function field( $name, $post_id = 900 ) { return get_post_meta( $post_id, WPCPM_Enrollments::FIELDS[ $name ], true ); }

/** The record's history: who, on what ground, and the sentence as it is drawn. */
function history( $key = WAITS ) {
	return array_map(
		static function ( $row ) { return array( $row['actor'], $row['ground'], WPCPM_Enrollments::history_sentence( $row ) ); },
		WPCPM_Institution_Audit::entries_for_enrollment( $key )
	);
}

/** The school's own history: the kind, who, and the sentence. */
function school_rows( $institution = SCHOOL_A ) {
	return array_map( static function ( $row ) { return array( $row['kind'], $row['actor'], $row['message'] ); }, WPCPM_Institution_Audit::entries_for( $institution ) );
}

/** The one box: its chosen value, its choices in order, and the words under it. */
function box( $html ) {
	if ( 1 !== preg_match( '#<select[^>]* name="track"[^>]*>(.*?)</select>#s', $html, $select ) ) { return 'no box'; }
	preg_match_all( '#<option value="([^"]*)"( selected)?>([^<]*)</option>#', $select[1], $options, PREG_SET_ORDER );
	$chosen = '';
	$list   = array();
	foreach ( $options as $option ) {
		$list[ $option[1] ] = $option[3];
		$chosen             = '' !== $option[2] ? $option[1] : $chosen;
	}
	preg_match( '#<p class="wpcpm-ui-field__hint"[^>]*>(.*?)</p>#s', $html, $hint );
	return array( $chosen, $list, isset( $hint[1] ) ? html_entity_decode( $hint[1], ENT_QUOTES ) : '' );
}

$back    = 'redirect:https://example.test/institution-dashboard/?wpcpm_view=students#wpcpm-track-outcome';
$choices = array( '' => 'Choose a track', 'track-a' => 'Track A', 'track-b' => 'Track B' );

echo "=== The field, and who is drawn it ===\n";

world();
$html = form_for( 2 );
ck( 'the school\'s representative is drawn one box with the tracks "Enroll students" offers, none chosen, and nothing under it while nobody chose', box( $html ), array( '', $choices, '' ) );
ck( 'it says who decides and until when the choice can be changed', has( $html, 'An Administrator decides about this student. Until then you can choose the track here, and change it.' ), true );
ck( 'the box is labeled Track and required, and the button says what it does', array( has( $html, '>Track' ), 1 === preg_match( '#<select[^>]* required#', $html ), has( $html, 'Save the track' ) ), array( true, true, true ) );
ck( 'the form posts to admin-post.php once, with the action, the nonce of this student and the track it was drawn with',
	array( has( $html, 'action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once' ), has( $html, 'name="action" value="' . WPCPM_Institution_Student_Track::ACTION . '"' ), has( $html, 'nonce-' . WPCPM_Institution_Student_Track::ACTION . '_' . WAITS ), has( $html, 'name="was" value=""' ) ),
	array( true, true, true, true ) );
ck( 'an Administrator who views as the school is drawn it too', '' !== form_for( 1 ), true );
ck( 'another school\'s representative, the school\'s tutor, a mentor, a student and nobody signed in are drawn nothing',
	array( form_for( 3 ), form_for( 4 ), form_for( 5 ), form_for( 10 ), form_for( 0 ) ), array( '', '', '', '', '' ) );
ck( 'a student who is enrolled has no such field, and neither has a key no student holds', array( form_for( 2, 'enrTAKENEXAMPLE01' ), form_for( 2, 'enrNOBODYEXAMPLE1' ), form_for( 2, '' ) ), array( '', '', '' ) );
$GLOBALS['settled'] = array( SCHOOL_B );
ck( 'nor is a school without its Collaboration Agreement, as for the other details', form_for( 2 ), '' );
world();
$GLOBALS['people_on_site'] = false;
ck( 'and nothing is drawn while the site does not keep the record', form_for( 2 ), '' );

echo "\n=== Whether a reader may choose at all, asked by the pages that say so ===\n";

/** The answer for one reader, for School A unless another is named, beside whether that reader is drawn the field. */
function may( $viewer, $school = SCHOOL_A ) {
	$GLOBALS['uid'] = $viewer;
	return WPCPM_Institution_Student_Track::may_choose( $school );
}

world();
$drawn = array();
$said  = array();
foreach ( array( 1, 2, 3, 4, 5, 10, 0 ) as $viewer ) {
	$said[]  = may( $viewer );
	$drawn[] = '' !== form_for( $viewer );
}
ck( 'an Administrator and the school\'s representative may, and nobody else: another school\'s, a tutor, a mentor, a student, nobody signed in', $said, array( true, true, false, false, false, false, false ) );
ck( 'the answer is the field\'s own: whoever is told so is drawn it', $said, $drawn );
$GLOBALS['uid'] = 0;
ck( 'a reader who is not the one signed in can be asked about', array( WPCPM_Institution_Student_Track::may_choose( SCHOOL_A, $GLOBALS['users'][2] ), WPCPM_Institution_Student_Track::may_choose( SCHOOL_A, $GLOBALS['users'][4] ) ), array( true, false ) );
$GLOBALS['settled'] = array( SCHOOL_B );
ck( 'not at a school without its Collaboration Agreement', may( 2 ), false );
world();
$GLOBALS['people_on_site'] = false;
ck( 'and not while the site does not keep the record', may( 2 ), false );

echo "\n=== The save ===\n";

world();
ck( 'the press goes back to the page, to the line that says what happened', press( 2, 'track-b' ), $back );
ck( 'the nonce asked is this student\'s', $GLOBALS['nonces'], array( WPCPM_Institution_Student_Track::ACTION . '_' . WAITS ) );
ck( 'the record holds the track; the state, the status, the start date and the mentor stay', array( field( 'track' ), field( 'state' ), field( 'status' ), field( 'start' ), field( 'mentor' ) ), array( 'track-b', 'registered', '', '2026-12-01', '' ) );
ck( 'its history says who chose what, on the school\'s ground, once', history(), array( array( 2, 'member', 'Track set to Track B.' ) ) );
ck( 'the school\'s own history has one row', school_rows(), array( array( 'student_edited', 2, 'Track: empty to Track B.' ) ) );
ck( 'one change is announced, of the track alone, which no email listens to, and nobody is emailed',
	array( array_map( static function ( $a ) { return array( $a[0], $a[1], array_keys( (array) $a[2] ) ); }, $GLOBALS['actions'] ), $GLOBALS['mails'] ),
	array( array( array( 'wpcpm_enrollment_changed', WAITS, array( 'track' ) ) ), array() ) );
ck( 'the page says what was saved and that an Administrator decides', outcome(), array( 'success', 'The track for Waiting Example is saved: Track B. An Administrator decides, and you can change the track until then.' ) );
ck( 'and says it once', outcome(), '' );
ck( 'the field comes back with the choice in the box, and says whose it is', box( form_for( 2 ) ), array( 'track-b', $choices, 'The school chose: Track B.' ) );

press( 2, 'track-a' );
ck( 'the choice can be changed until the decision', array( field( 'track' ), history()[0] ), array( 'track-a', array( 2, 'member', 'Track changed from Track B to Track A.' ) ) );
outcome();
press( 2, 'track-a' );
ck( 'the same choice again writes nothing and says so', array( count( history() ), count( school_rows() ), outcome() ), array( 2, 2, array( 'info', 'Nothing changed, so nothing was saved.' ) ) );

press( 1, 'track-b' );
ck( 'an Administrator who views as the school saves on their own ground, and the page says that an Administrator chose', array( history()[0], box( form_for( 2 ) )[2] ), array( array( 1, 'manager', 'Track changed from Track A to Track B.' ), 'An Administrator chose: Track B.' ) );

foreach ( array( 'no track' => '', 'a track the school is not offered' => 'track-c', 'a status in place of a track' => 'Status A', 'a made-up one' => 'track-z' ) as $why => $posted ) {
	world();
	$went = press( 2, $posted );
	ck( $why . ': nothing is saved, and the page asks for one of the list', array( $went, field( 'track' ), history(), outcome() ), array( $back, '', array(), array( 'error', 'Nothing was saved. Choose a track from the list for Waiting Example.' ) ) );
}

echo "\n=== Who may not ===\n";

$refusal = WPCPM_Institution_Policy::refusal()->get_error_message();
foreach ( array( 'another school\'s representative' => 3, 'the school\'s tutor' => 4, 'a mentor' => 5, 'a student' => 10 ) as $who => $viewer ) {
	world();
	$went = press( $viewer, 'track-a' );
	ck( $who . ': refused in the one sentence every refusal has, and nothing written', array( $went, field( 'track' ), history(), school_rows(), $GLOBALS['actions'], outcome() ), array( $back, '', array(), array(), array(), array( 'error', $refusal ) ) );
}
world();
$went = press( 0, 'track-a' );
ck( 'nobody signed in: nothing written', array( $went, field( 'track' ), history() ), array( $back, '', array() ) );
ck( 'and admin-post.php has no action for them', in_array( 'admin_post_nopriv_' . WPCPM_Institution_Student_Track::ACTION, $GLOBALS['hooks'] ?? array(), true ), false );
world();
$GLOBALS['nonce_fails'] = true;
ck( 'a wrong nonce stops the press before anything is read or written', array( press( 2, 'track-a' ), field( 'track' ), history(), $GLOBALS['flash'] ), array( 'nonce', '', array(), array() ) );
world();
$GLOBALS['people_on_site'] = false;
ck( 'while the site does not keep the record nothing is written', array( press( 2, 'track-a' ), field( 'track' ) ), array( $back, '' ) );
world();
$GLOBALS['frozen'] = true;
ck( 'while the record is frozen nothing is written, and the page says until when', array( press( 2, 'track-a' ), field( 'track' ), outcome() ), array( $back, '', array( 'error', 'The records are being moved. Try again after 18:00 UTC.' ) ) );
world();
$GLOBALS['uid'] = 3;
WPCPM_Flash::set( WPCPM_Institution_Student_Track::FLASH, array( 'status' => 'decided', 'record' => WAITS ) );
ck( 'an outcome never names a student the reader may not see', outcome(), array( 'error', 'An Administrator has already decided about this student, so the track was not changed.' ) );

echo "\n=== After the decision ===\n";

$decided = array( 'error', 'An Administrator has already decided about Waiting Example, so the track was not changed.' );
foreach ( array( 'enrolled', 'not_moving_forward', 'spam' ) as $state ) {
	world( array( 'state' => $state, 'track' => 'track-a', 'current' => 'enrolled' === $state ? '1' : '' ) );
	ck( 'a student at ' . $state . ': no field, and a press sent by hand changes nothing and says so', array( form_for( 2 ), press( 2, 'track-b' ), field( 'track' ), history(), outcome() ), array( '', $back, 'track-a', array(), $decided ) );
}

// Two people at once: the page still shows the field, an Administrator enrolls, then the press arrives. The state is read
// again under the lock, so the press that was allowed a moment before writes nothing.
world();
$GLOBALS['between'] = static function () {
	update_post_meta( 900, WPCPM_Enrollments::META_STATE, 'enrolled' );
	update_post_meta( 900, WPCPM_Enrollments::META_TRACK, 'track-a' );
	update_post_meta( 900, WPCPM_Enrollments::META_STATUS, 'Status A' );
};
ck( 'an Administrator enrolls the student in the moment the school\'s press takes the lock: the press changes nothing and says so',
	array( press( 2, 'track-b', WAITS, '' ), field( 'track' ), field( 'status' ), history(), school_rows(), $GLOBALS['actions'], outcome() ),
	array( $back, 'track-a', 'Status A', array(), array(), array(), $decided ) );

world();
$GLOBALS['between'] = static function () { update_post_meta( 900, WPCPM_Enrollments::META_TRACK, 'track-a' ); };
ck( 'a colleague chooses in that moment: the first choice stands, and the second is told',
	array( press( 2, 'track-b', WAITS, '' ), field( 'track' ), history(), outcome() ),
	array( $back, 'track-a', array(), array( 'error', 'The details of Waiting Example were changed while the page was open, so nothing was saved. Check them, then choose the track again.' ) ) );
world();
ck( 'a page drawn before a colleague chose carries an old track: nothing is saved', array( press( 2, 'track-b', WAITS, 'track-a' ), field( 'track' ), outcome()[0] ), array( $back, '', 'error' ) );
world();
$GLOBALS['between'] = static function () { update_post_meta( 900, WPCPM_Enrollments::META_INSTITUTION, SCHOOL_B ); };
ck( 'the student is moved to another school in that moment: nothing is saved, and the page no longer names them',
	array( press( 2, 'track-b' ), field( 'track' ), outcome() ),
	array( $back, '', array( 'error', 'The details of this student were changed while the page was open, so nothing was saved. Check them, then choose the track again.' ) ) );

echo "\n=== What the student asked for, and whose choice stands in the box ===\n";

$asked = static function ( $answer, $track = '' ) { return array( 'track' => $track, 'registration' => array( 'Requested track' => $answer ) ); };

/** A row of the record's history, as one of its writers leaves it, newer than every row before it. */
function past( array $data, $ground, $actor ) {
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_changed', 'enrollment' => WAITS, 'subject' => WAITS, 'actor' => $actor, 'ground' => $ground, 'evidence' => 'live', 'message' => 'A row.', 'data' => $data ) );
}

// What a registration makes today: the record's track is what the student asked for, and its one row says how it was made.
world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration', 'confirmed' => true ), 'system', 0 );
ck( 'a registration that asked for a track: the box starts at the student\'s wish, and the line says that it is theirs, not the school\'s', box( form_for( 2 ) ), array( 'track-a', $choices, 'The student asked for: Track A.' ) );
ck( 'drawing it saves nothing', array( count( history() ), school_rows(), $GLOBALS['actions'] ), array( 1, array(), array() ) );
press( 2, 'track-a' );
ck( 'the school presses the button on that wish: from then on it is the school\'s choice, and both histories say so',
	array( field( 'track' ), history()[0], school_rows(), outcome()[0], box( form_for( 2 ) ) ),
	array( 'track-a', array( 2, 'member', 'Track set to Track A.' ), array( array( 'student_edited', 2, 'Track: empty to Track A.' ) ), 'success', array( 'track-a', $choices, 'The school chose: Track A. The student asked for: Track A.' ) ) );
press( 2, 'track-a' );
ck( 'pressed again there is nothing to say', array( count( history() ), count( school_rows() ), outcome()[0] ), array( 2, 1, 'info' ) );

world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
press( 2, 'track-b' );
ck( 'the school chooses another: both lines stand there, and no warning', array( box( form_for( 2 ) ), school_rows()[0][2] ), array( array( 'track-b', $choices, 'The school chose: Track B. The student asked for: Track A.' ), 'Track: empty to Track B.' ) );
past( array( 'track' => array( 'from' => 'track-b', 'to' => 'track-a' ) ), 'manager', 1 );
update_post_meta( 900, WPCPM_Enrollments::META_TRACK, 'track-a' );
ck( 'an Administrator changes it: the school\'s choice stops counting', box( form_for( 2 ) ), array( 'track-a', $choices, 'An Administrator chose: Track A. The student asked for: Track A.' ) );
past( array( 'track' => array( 'from' => 'track-a', 'to' => '' ) ), 'manager', 1 );
update_post_meta( 900, WPCPM_Enrollments::META_TRACK, '' );
ck( 'and takes it away: the student\'s wish is what is left', box( form_for( 2 ) ), array( 'track-a', $choices, 'The student asked for: Track A.' ) );

world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
$GLOBALS['between'] = static function () { update_post_meta( 900, WPCPM_Enrollments::META_STATE, 'enrolled' ); };
press( 2, 'track-a' );
ck( 'the wish confirmed in the moment an Administrator enrolls: no row says that the school chose', array( count( history() ), school_rows(), outcome() ), array( 1, array(), $decided ) );

world( $asked( 'Not sure yet' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
ck( 'a student who is not sure: no track in the box, and the line says so', box( form_for( 2 ) ), array( '', $choices, 'The student is not sure yet.' ) );

world( $asked( 'Track B', 'track-b' ) );
past( array( 'made' => 'import' ), 'member', 2 );
ck( 'a record the school made itself: its track is the school\'s choice', box( form_for( 2 ) )[2], 'The school chose: Track B. The student asked for: Track B.' );
world( array( 'track' => 'track-b' ) );
past( array( 'made' => 'administrator' ), 'manager', 1 );
ck( 'and one an Administrator made, an Administrator\'s', box( form_for( 2 ) ), array( 'track-b', $choices, 'An Administrator chose: Track B.' ) );

// Brought over from the old records: that row says who moved it, an Administrator, and not who chose the track.
world( $asked( 'Track A', 'track-b' ) );
past( array( 'made' => 'switch' ), 'system', 0 );
ck( 'a record brought over from the old ones, its track another than the student asked for: nobody is on record for it', box( form_for( 2 ) ), array( 'track-a', $choices, 'The record names Track B, but not who chose it. The student asked for: Track A.' ) );

world( array( 'track' => 'track-b', 'registration' => array( 'Site import key' => 'wpcpm-import-7-1' ) ) );
past( array( 'made' => 'switch' ), 'system', 0 );
ck( 'one brought over that the school had enrolled from its own list: the school\'s choice', box( form_for( 2 ) ), array( 'track-b', $choices, 'The school chose: Track B.' ) );

// Moved to this school after the one before chose: that choice is not this school's.
world( array( 'track' => 'track-b' ) );
past( array( 'track' => array( 'from' => '', 'to' => 'track-b' ) ), 'member', 3 );
past( array( 'institution' => array( 'from' => SCHOOL_B, 'to' => SCHOOL_A ) ), 'manager', 1 );
ck( 'the choice of the school the student was at before is not said to be this school\'s', box( form_for( 2 ) ), array( '', $choices, 'The record names Track B, but not who chose it.' ) );

// Older records have no row that says how their track came to be: the student's answer does.
world( $asked( 'Track A', 'track-a' ) );
ck( 'an older record whose track is the one the student asked for: the student\'s', box( form_for( 2 ) ), array( 'track-a', $choices, 'The student asked for: Track A.' ) );
world( $asked( 'Status A', 'track-a' ) );
ck( 'the same where the answer is the track\'s status', box( form_for( 2 ) ), array( 'track-a', $choices, 'The student asked for: Track A.' ) );
world( $asked( 'Track A' ) );
ck( 'an older record with the answer alone: the box starts at it too', box( form_for( 2 ) ), array( 'track-a', $choices, 'The student asked for: Track A.' ) );
world( array( 'track' => 'track-b' ) );
ck( 'a track nobody is on record for does not stand in the box, and the page says why', box( form_for( 2 ) ), array( '', $choices, 'The record names Track B, but not who chose it.' ) );
world( $asked( 'Track A', 'track-b' ) );
ck( 'and beside a wish the box starts at the wish', box( form_for( 2 ) ), array( 'track-a', $choices, 'The record names Track B, but not who chose it. The student asked for: Track A.' ) );

// A track taken off the site since: named, and never in the box.
world( $asked( 'Old Track', 'track-old' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
ck( 'the student asked for a track that has no such name now: the line names it, the box holds none', box( form_for( 2 ) ), array( '', $choices, 'The student asked for: Old Track. No track has that name now.' ) );
world( $asked( 'Old Track', 'track-old' ) );
ck( 'on an older record with a track nobody can compare it with, nobody is on record for that track', box( form_for( 2 ) ), array( '', $choices, 'The record names track-old, but not who chose it. That track is no longer on the site. The student asked for: Old Track. No track has that name now.' ) );
$GLOBALS['kept_tracks'] = array( 31 => array( 'key' => 'track-old', 'label' => 'Old Track', 'status' => 'Status Old' ) );
ck( 'the site keeps that track, off the live site, under the name the student gave: it is theirs', box( form_for( 2 ) ), array( '', $choices, 'The student asked for: Old Track. No track has that name now.' ) );
world( $asked( 'Status Old', 'track-old' ) );
$GLOBALS['kept_tracks'] = array( 31 => array( 'key' => 'track-old', 'label' => 'Old Track', 'status' => 'Status Old' ) );
ck( 'or under its status, as older answers have it', box( form_for( 2 ) )[2], 'The student asked for: Status Old. No track has that name now.' );
world( $asked( 'Track A', 'track-old' ) );
$GLOBALS['kept_tracks'] = array( 31 => array( 'key' => 'track-old', 'label' => 'Old Track', 'status' => 'Status Old' ) );
ck( 'the student asked for another one: the track is not said to be the student\'s, and the box starts at their wish', box( form_for( 2 ) ), array( 'track-a', $choices, 'The record names track-old, but not who chose it. That track is no longer on the site. The student asked for: Track A.' ) );
world( $asked( 'Track A Before', 'track-b' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
past( array( 'track' => array( 'from' => 'track-a', 'to' => 'track-b' ) ), 'member', 2 );
ck( 'the student gave a name the track has no more, and the school chose another track: the track itself may still be on the site, so the line speaks of the name', box( form_for( 2 ) )[2], 'The school chose: Track B. The student asked for: Track A Before. No track has that name now.' );
world( $asked( 'Track B', 'track-old' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
ck( 'the student\'s track is off the site and another one has its name today: the line speaks of the track', box( form_for( 2 ) )[2], 'The student asked for: Track B. That track is no longer on the site.' );
world( $asked( 'Track A', 'track-old' ) );
past( array( 'track' => array( 'from' => 'track-a', 'to' => 'track-old' ) ), 'member', 2 );
ck( 'the school chose one that is off the site now: named, and the box holds none, the student\'s wish neither', box( form_for( 2 ) ), array( '', $choices, 'The school chose: track-old. That track is no longer on the site. The student asked for: Track A.' ) );
world( $asked( 'Track A', 'track-a' ) );
$GLOBALS['uid'] = 2;
ck( 'of a student who no longer waits the answer is the record\'s track and no line', WPCPM_Institution_Student_Track::said( array_merge( (array) WPCPM_Enrollments::get( 900 ), array( 'state' => 'enrolled' ) ) ), array( 'box' => 'track-a', 'chose' => '', 'asked' => '' ) );

echo "\n=== A row of the list says the track without being opened ===\n";

/** What a row of the Students page is given for a student, as one reader: the short line, and whether there is a form. */
function row_for( $viewer, $key = WAITS ) {
	$GLOBALS['uid'] = $viewer;
	$row            = WPCPM_Institution_Student_Track::row( $key );
	return array( $row['line'], $row['form'] === form_for( $viewer, $key ) && '' !== $row['form'] );
}
world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
ck( 'what the student asked for is a wish, and the line says so', row_for( 2 ), array( 'Asked for: Track A', true ) );
past( array( 'track' => array( 'from' => 'track-a', 'to' => 'track-b' ) ), 'member', 2 );
update_post_meta( 900, WPCPM_Enrollments::META_TRACK, 'track-b' );
ck( 'the school\'s choice is the track', row_for( 2 ), array( 'Track: Track B', true ) );
world( array( 'track' => 'track-b' ) );
past( array( 'made' => 'administrator' ), 'manager', 1 );
ck( 'and so is an Administrator\'s', row_for( 2 ), array( 'Track: Track B', true ) );
world( $asked( 'Not sure yet' ) );
ck( 'a student who is not sure has no track yet', row_for( 2 ), array( 'No track yet', true ) );
world();
ck( 'nor has one who was never asked', row_for( 2 ), array( 'No track yet', true ) );
world( array( 'track' => 'track-b' ) );
ck( 'nor one whose track nobody is on record for, as the box holds none', row_for( 2 ), array( 'No track yet', true ) );
world( $asked( 'Track A', 'track-b' ) );
ck( 'beside a wish, that student has the wish', row_for( 2 ), array( 'Asked for: Track A', true ) );
world( $asked( 'Old Track', 'track-old' ) );
ck( 'a wish for a track that is off the site now is no track', row_for( 2 ), array( 'No track yet', true ) );
ck( 'who may not choose the track is told nothing in the row, as they are drawn no form', array( WPCPM_Institution_Student_Track::row( '' ), row_for( 4 ), row_for( 0 ) ), array( array( 'line' => '', 'form' => '' ), array( '', false ), array( '', false ) ) );
ck( 'and nothing of a student who no longer waits', row_for( 2, 'enrTAKENEXAMPLE01' ), array( '', false ) );

echo "\n=== The same words on the Administrators' lists, the history read once for all ===\n";
/** What a list says of a record, and the same under a heading that says Track. */
function lines_of( array $record ) { return array( WPCPM_Institution_Student_Track::line( $record ), WPCPM_Institution_Student_Track::line( $record, true ) ); }
world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
ck( 'a wish says so under any heading', lines_of( WPCPM_Enrollments::get( 900 ) ), array( 'Asked for: Track A', 'Asked for: Track A' ) );
past( array( 'track' => array( 'from' => 'track-a', 'to' => 'track-b' ) ), 'member', 2 );
update_post_meta( 900, WPCPM_Enrollments::META_TRACK, 'track-b' );
ck( 'a choice is the track: its plain name where the heading says Track', lines_of( WPCPM_Enrollments::get( 900 ) ), array( 'Track: Track B', 'Track B' ) );
world();
ck( 'none', lines_of( WPCPM_Enrollments::get( 900 ) ), array( 'No track yet', 'No track yet' ) );
ck( 'a student who is enrolled has no such line', lines_of( WPCPM_Enrollments::get( 901 ) ), array( '', '' ) );

world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
$waiting = array();
foreach ( range( 1, 30 ) as $n ) {
	$one = sprintf( 'enrMANYEXAMPLE%03d', $n );
	enrollment( 1000 + $n, $one, array( 'name' => 'Many Example', 'state' => 'registered', 'institution' => SCHOOL_A, 'track' => 'track-b', 'registration' => array() ) );
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_changed', 'enrollment' => $one, 'subject' => $one, 'actor' => 2, 'ground' => 'member', 'evidence' => 'live', 'message' => 'A row.', 'data' => array( 'track' => array( 'from' => '', 'to' => 'track-b' ) ) ) );
	$waiting[] = WPCPM_Enrollments::get( 1000 + $n );
}
$waiting[]             = WPCPM_Enrollments::get( 900 );
$waiting[]             = WPCPM_Enrollments::get( 901 );
$GLOBALS['post_reads'] = 0;
$ready                 = WPCPM_Institution_Student_Track::with_history( $waiting );
$said                  = array_map( static function ( $record ) { return WPCPM_Institution_Student_Track::line( $record ); }, $ready );
ck( 'the lines of a page of students cost one read of the history, not one for each', array( array_count_values( $said ), $GLOBALS['post_reads'] ), array( array( 'Track: Track B' => 30, 'Asked for: Track A' => 1, '' => 1 ), 1 ) );
ck( 'the records are as they were but for the history, which only one who waits carries', array( array_map( static function ( $record ) { unset( $record['history'] ); return $record; }, $ready ) === $waiting, isset( $ready[0]['history'] ), isset( $ready[31]['history'] ) ), array( true, true, false ) );
$GLOBALS['post_reads'] = 0;
$found                 = WPCPM_Institution_Student_Track::of_list( array( 900, 1001, 0, 77 ) );
ck( 'a list that has the post IDs alone gets the records by key, and a post that is no enrollment gives none', array_map( static function ( $record ) { return WPCPM_Institution_Student_Track::line( $record ); }, $found ), array( WAITS => 'Asked for: Track A', 'enrMANYEXAMPLE001' => 'Track: Track B' ) );
ck( 'no student who waits, no read', array( WPCPM_Institution_Student_Track::with_history( array() ), WPCPM_Institution_Student_Track::of_list( array() ), count( WPCPM_Institution_Student_Track::with_history( array( $waiting[31] ) ) ) ), array( array(), array(), 1 ) );

echo "\n=== The history is kept in the site's language ===\n";
world( $asked( 'Track A', 'track-a' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
$GLOBALS['locale']   = 'en_US';
$GLOBALS['reads_in'] = 'pl_PL';
$GLOBALS['watched']  = array( 'Track changed.' => array(), '%1$s: %2$s to %3$s.' => array(), 'empty' => array() );
press( 2, 'track-a' );
ck( 'the sentences of a choice are made in it, whoever pressed', $GLOBALS['watched'], array( 'Track changed.' => array( 'en_US' ), '%1$s: %2$s to %3$s.' => array( 'en_US' ), 'empty' => array( 'en_US' ) ) );
unset( $GLOBALS['locale'], $GLOBALS['reads_in'], $GLOBALS['watched'] );

echo "\n=== A start date that has passed ===\n";

/** The line under Start date for the record as it stands, on a site whose date format is the day in full. */
function start_line() {
	$GLOBALS['opts']['date_format'] = 'j F Y';

	return WPCPM_Institution_Student_Track::start_line( (array) WPCPM_Enrollments::get( 900 ) );
}

$starts = static function ( $day, array $over = array() ) { return array_merge( array( 'start' => $day, 'registration' => array( 'Start Date' => $day ) ), $over ); };
$lines  = array();

foreach ( array( '2026-12-30', '2026-12-31', '2027-01-01', '', 'soon' ) as $day ) {
	world( $starts( $day ) );
	past( array( 'made' => 'registration' ), 'system', 0 );
	$lines[ $day ] = start_line();
}

ck( 'yesterday, today, tomorrow, no day and no day of the calendar: only yesterday gets the line, with the site\'s date format', $lines, array( '2026-12-30' => 'The student asked for 30 December 2026. That day has passed.', '2026-12-31' => '', '2027-01-01' => '', '' => '', 'soon' => '' ) );
$GLOBALS['today'] = '2026-12-30';
world( $starts( '2026-12-30' ) );
$on_the_day       = start_line();
$GLOBALS['today'] = '2026-12-31';
ck( 'today is the site\'s, not UTC\'s: on a site where it is still 30 December that day has not passed', array( $on_the_day, start_line() ), array( '', 'The student asked for 30 December 2026. That day has passed.' ) );
world( $starts( '2026-12-01' ) );
past( array( 'made' => 'import' ), 'member', 2 );
ck( 'the school enrolled the student itself: the day is the school\'s', start_line(), 'The school asked for 1 December 2026. That day has passed.' );
world( array( 'start' => '2026-12-01', 'registration' => array( 'Site import key' => 'wpcpm-import-7-1' ) ) );
past( array( 'made' => 'switch' ), 'system', 0 );
ck( 'the same on a record brought over from the old ones', start_line(), 'The school asked for 1 December 2026. That day has passed.' );
world( $starts( '2026-12-01' ) );
past( array( 'made' => 'switch' ), 'system', 0 );
ck( 'one brought over from a registration: the student\'s', start_line(), 'The student asked for 1 December 2026. That day has passed.' );
world( $starts( '2026-12-15' ) );
past( array( 'made' => 'registration' ), 'system', 0 );
past( array( 'start' => array( 'from' => '2026-12-01', 'to' => '2026-12-15' ) ), 'manager', 1 );
ck( 'an Administrator changed the day since: it is theirs', start_line(), 'An Administrator set 15 December 2026. That day has passed.' );
$GLOBALS['uid'] = 2;
ck( 'once decided there is no line', WPCPM_Institution_Student_Track::start_line( array_merge( (array) WPCPM_Enrollments::get( 900 ), array( 'state' => 'enrolled' ) ) ), '' );

echo "\n=== The words ===\n";

world( $asked( 'Track A' ) );
$words = form_for( 2 );
foreach ( array( 'saved', 'nothing', 'choose', 'decided', 'changed', 'refused', 'failed' ) as $status ) {
	$GLOBALS['uid'] = 2;
	WPCPM_Flash::set( WPCPM_Institution_Student_Track::FLASH, array( 'status' => $status, 'record' => WAITS, 'track' => 'track-a' ) );
	$said = outcome();
	ck( 'the outcome "' . $status . '" has its words', is_array( $said ) && '' !== $said[1], true );
	$words .= ' ' . ( is_array( $said ) ? $said[1] : '' );
}
ck( 'nothing promises a mentor, tells the school to ask for one or names the old system', preg_match( '/mentor|airtable|program manager/i', wp_strip_words( $words ) ), 0 );
ck( 'and no dash but the plain hyphen', preg_match( '/\x{2013}|\x{2014}/u', $words ), 0 );

// The drawing the layout checks measure: one student's row of the list, open, with the form in it, and an outcome above.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	world( $asked( 'Track B', 'track-b' ) );
	press( 2, 'track-a' );
	$GLOBALS['uid'] = 2;
	$saved          = WPCPM_Institution_Student_Track::outcome();
	wpcpm_layout_keep(
		'Students view: the track a school chose for a student who waits, and the saved message',
		$saved . '<section class="wpcpm-roster__view" id="wpcpm-roster">' . WPCPM_UI::inner_open( array( 'title' => 'Waiting Example', 'title_html' => 'Waiting Example', 'second_html' => '', 'initials' => 'WE', 'tag' => '', 'open' => true ) ) . form_for( 2 ) . WPCPM_UI::inner_close() . '</section>'
	);
}

/** The words of a markup, without its tags. */
function wp_strip_words( $html ) { return strip_tags( $html ); }

WPCPM_Institution_Student_Track::init();
ck( 'the press is hooked for signed-in accounts', in_array( 'admin_post_' . WPCPM_Institution_Student_Track::ACTION, $GLOBALS['hooks'], true ), true );

finish();
