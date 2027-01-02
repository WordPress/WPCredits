<?php
/**
 * Graduate and withdraw, and the three guards on the one write nobody can take back.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **Graduating is off unless a filter offers it.** `graduation_offered()` answers no by
 *   default, so `states()` holds `Dropped out` alone: the card draws that one control, and a
 *   posted graduation is refused before the network and with no audit row, in a sentence saying
 *   the option is switched off. A graduate's card reads the same either way: already recorded
 *   as finished. The labels and the audit kinds keep their graduate entries, so the filter is
 *   the whole switch. Every block after the first runs with it on, which keeps the Graduate
 *   flow pinned for the day it is offered again.
 * - **One state or two, and they are the whole list.** With graduating offered, `states()` offers
 *   `Graduate` and `Dropped out`. `Paused` and `Pending graduation` are tracked statuses and are
 *   still not offered, because pausing and holding at pending graduation are the program's calls;
 *   a POST naming either changes nothing and, because guard 1 runs before `claim()`, costs no
 *   Airtable request at all. A guard that only refused after the fetch would be a way of making
 *   this site fetch on demand.
 * - The nonce is checked **before** `claim()`, because `claim()` makes an HTTP request on this
 *   site's Airtable credentials and a cross-site POST must not be able to cause one. The token is
 *   keyed to the record **and** the state, so a token for graduating somebody is not a token for
 *   dropping them out.
 * - **The row is read live and has to agree**, in `WPCPM_Mentor_Checker_Runner::promote()`'s
 *   shape: already the target leaves it unchanged, a status that is not tracked and active is
 *   refused naming what the row says, and a roster index that says `In Sensei` does not let a
 *   press through when the base now says something else. The index is a day-old cache; the
 *   decision is about what the base says at the moment of the press.
 * - **A `Paused` row refuses, by name.** The mirror automation is restricted to view
 *   `viwzSJspvACLnhXom` and `Paused` is not in it, so a Paused row marked `Graduate` would mail
 *   the student while the reports row, the account and the mentor's list all still said Paused.
 *   The refusal gives that reason in a school's words, before the press on the card and after it
 *   in the message, and names neither the view nor the automation (the class docblock keeps the
 *   view's ID for the Administrator who has to find it in the base); it fires even on a site
 *   whose settings have lost `Paused` from the tracked list.
 * - **The write reaches the Students table and nothing else**, one cell, on the record `claim()`
 *   proved rather than the one the form named. The Students Reports row carries a `Status` of its
 *   own and is not written: one authority per field, and the automation is what carries it across.
 * - **The confirm names the mail.** It names the student, says Airtable will email them, says the
 *   mail cannot be recalled, and says a program manager is the only way back - because there is
 *   no un-graduate on this screen and somebody who has just pressed it will look for one.
 * - One audit row, naming the actor, both values, the `member` ground and `live` evidence, filed
 *   under the institution the decision named. A change that could not be logged does not happen;
 *   a log that would not insert is said out loud rather than swallowed.
 * - The roster index and the Student Report Card's transient are dropped, so the school's own
 *   list stops calling a graduate a current student before any sync runs.
 *
 * Run from the plugin root:  php bin/test-institution-graduate.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']      = array( 'date_format' => 'Y-m-d' );
$GLOBALS['umeta']     = array();
$GLOBALS['users']     = array();
$GLOBALS['posts']     = array();
$GLOBALS['pmeta']     = array();
$GLOBALS['uid']       = 0;
$GLOBALS['manage']    = array();
$GLOBALS['members']   = array();
$GLOBALS['settled']   = array();
$GLOBALS['http']      = array();
$GLOBALS['writes']    = array();
$GLOBALS['refuse']    = array();
$GLOBALS['live_rows'] = array();
$GLOBALS['forgot']    = array();
$GLOBALS['referer']   = array();
$GLOBALS['no_insert'] = false;
$GLOBALS['filters']   = array();
// The tracked active statuses, as `WPCPM_Settings::defaults()` ships them. Held in a global so
// one block can take `Paused` back out and prove the paused refusal does not depend on it.
$GLOBALS['active'] = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' );

// Run again by its own check near the end as `site`: the site keeps the record, read through the real roster's claim and
// the real store under its real lock, and that run checks the card and the change alone.
$site_child = in_array( 'site', array_slice( $argv, 1 ), true );

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email; $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_content = '', $post_type = '', $post_status = 'publish', $post_author = 0, $post_date_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_text_field( $s ) { return trim( str_replace( array( "\r", "\n" ), '', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c = null, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $h; }
// Kept and run, as WordPress keeps and runs them: graduation is offered through a filter, and the
// suite turns it on so every Graduate check after the first block stays pinned.
function add_filter( $tag, $callback, $p = 10, $n = 1 ) { $GLOBALS['filters'][ $tag ][] = $callback; return true; }
function apply_filters( $tag, $value ) {
	foreach ( $GLOBALS['filters'][ $tag ] ?? array() as $callback ) { $value = call_user_func( $callback, $value ); }
	return $value;
}
function __return_true() { return true; }
function register_post_type() {}
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
require_once __DIR__ . '/stubs/caps.php';
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'id' === $field && $user->ID === (int) $value ) { return $user; }
		if ( 'email' === $field && 0 === strcasecmp( (string) $user->user_email, (string) $value ) ) { return $user; }
	}
	return false;
}
function get_users( $a = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $id => $user ) {
		$value = $GLOBALS['umeta'][ (int) $id ][ $a['meta_key'] ?? '' ] ?? null;
		if ( null !== $value && 0 === strcasecmp( (string) $value, (string) ( $a['meta_value'] ?? '' ) ) ) { $out[] = $user; }
	}
	return $out;
}
/**
 * Inserts, unless the suite has asked for a post that will not insert.
 *
 * The refusal is what proves the handler says so out loud: the change is already in Airtable and
 * the student has already been emailed, so "Saved." over a row nobody can be held to is the one
 * sentence the log exists to prevent.
 */
function wp_insert_post( $a, $error = false ) {
	static $next = 500;
	if ( $GLOBALS['no_insert'] ) { return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ); }
	// The next inserts refused, one by one, and then taken again.
	if ( ( $GLOBALS['fail_inserts'] ?? 0 ) > 0 ) { --$GLOBALS['fail_inserts']; return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ); }
	$post                          = new WP_Post();
	$post->ID                      = ++$next;
	$post->post_title              = $a['post_title'] ?? '';
	$post->post_content            = $a['post_content'] ?? '';
	$post->post_type               = $a['post_type'] ?? 'post';
	$post->post_status             = $a['post_status'] ?? 'publish';
	$post->post_author             = (int) ( $a['post_author'] ?? 0 );
	$post->post_date_gmt           = gmdate( 'Y-m-d H:i:s', 1700000000 + $post->ID );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}

// As core's update: the fields given set on the post already there, kept as the insert keeps them; its ID, or 0 for
// none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = $postarr[ $field ]; }
	}
	return $id;
}
function get_post_time( $f, $gmt = false, $post = null, $translate = false ) { return strtotime( $post->post_date_gmt . ' UTC' ); }
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	return $single ? ( $rows ? $rows[0] : '' ) : $rows;
}
/** Stores one value; with `refuse_state_back` set, an enrollment's state put back to Enrolled is refused. */
function update_post_meta( $id, $key, $value ) {
	if ( ! empty( $GLOBALS['refuse_state_back'] ) && class_exists( 'WPCPM_Enrollments' ) && WPCPM_Enrollments::META_STATE === $key && 'enrolled' === $value ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
function get_posts( $a = array() ) {
	// The record's store asks by status, author, one meta pair and for IDs, in post ID order; nothing else here does.
	if ( isset( $a['meta_key'] ) || isset( $a['author'] ) || isset( $a['author__in'] ) || isset( $a['fields'] ) ) {
		return record_posts( $a );
	}
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( ( $a['post_type'] ?? '' ) !== $post->post_type ) { continue; }
		if ( ! empty( $a['meta_query'] ) ) {
			$clause = $a['meta_query'][0];
			$value  = $GLOBALS['pmeta'][ $post->ID ][ $clause['key'] ][0] ?? null;
			if ( null === $value || 0 !== strcasecmp( (string) $value, (string) $clause['value'] ) ) { continue; }
		}
		$out[] = $post;
	}
	return array_reverse( $out );
}
/**
 * The query as the record's store asks it: by type, status, author or `author__in`, and one meta pair compared without
 * regard to letter case, as the database compares it; in post ID order, IDs when asked. Each is counted, so "nothing
 * was read" is one check.
 *
 * @param array $a The query's arguments.
 * @return array
 */
function record_posts( array $a ) {
	$GLOBALS['record_reads'] = ( $GLOBALS['record_reads'] ?? 0 ) + 1;
	$out                     = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && ! in_array( $post->post_type, (array) $a['post_type'], true ) ) { continue; }
		if ( isset( $a['post_status'] ) && 'any' !== $a['post_status'] && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) { continue; }
		if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) { continue; }
		if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) { continue; }
		if ( isset( $a['meta_key'] ) ) {
			$rows = $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] ?? array();
			$low  = array_map( static function ( $r ) { return is_scalar( $r ) ? strtolower( (string) $r ) : ''; }, $rows );
			if ( array() === $rows || ( isset( $a['meta_value'] ) && ! in_array( strtolower( (string) $a['meta_value'] ), $low, true ) ) ) { continue; }
		}
		$out[] = $post;
	}
	usort( $out, static function ( $x, $y ) { return $x->ID - $y->ID; } );
	return ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
}
function delete_post_meta( $id, $key, $value = '' ) { $had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return $had; }
function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
function wp_cache_delete( $key, $group = '' ) { return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
// Every announcement recorded, and nothing hooked to it: what the move's listeners would do is theirs to test.
function do_action( $hook, ...$args ) { $GLOBALS['actions'][] = array_merge( array( $hook ), $args ); }
// Nothing on this path sends: a mail here would be one sent by the press itself.
function wp_mail( $to, $subject, $body, $headers = '', $attachments = array() ) { $GLOBALS['mails'][] = array( $to, $subject ); return true; }
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { $GLOBALS['referer'][] = $a; return true; }
// Core's shape (Institution Dashboard, Task 16): the token under its id and name, then the page the form is drawn on, which
// the handler's way back reads; so the drawn forms are asserted with the referer field they post.
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/institution-dashboard/?wpcpm_view=students&amp;wpcpm_institution_student=10" />';
	if ( $display ) { echo $field; }
	return $field;
}
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) {
	$field = '<input type="hidden" id="' . esc_attr( $n ) . '" name="' . esc_attr( $n ) . '" value="nonce-' . esc_attr( $a ) . '" />' . ( $r ? wp_referer_field( false ) : '' );
	if ( $e ) { echo $field; }
	return $field;
}
function wp_create_nonce( $a = -1 ) { return 'nonce-' . $a; }
function number_format_i18n( $n, $d = 0 ) { return (string) round( $n, $d ); }
function is_admin() { return false; }
function _doing_it_wrong( $f, $m, $v ) { $GLOBALS['wrong'][] = $f; }
function wp_script_is( $h, $l = 'enqueued' ) { return false; }
function wp_style_is( $h, $l = 'enqueued' ) { return false; }
function wp_register_style() {}
function wp_register_script() {}
function wp_enqueue_script( $h ) {}
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_get_referer() { return 'https://example.test/institutions/?wpcpm_institution_student=10'; }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect:' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die:' . $m ); }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';

/* ---- the site's own record, for the run that keeps it -------------------- */

// The run as `site` loads the record's classes, real: the keys, the states, the store under the lock's real statements,
// the one reader, the mentor records, the schools' index, the roster whose claim is decided on the enrollment's school,
// and the graduation; so the stand-in roster below is not declared.
if ( $site_child ) {
	require_once __DIR__ . '/stubs/options-lock-wpdb.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-refusal-meter.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
}

/* ---- the other pieces, stubbed to their contracts ----------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
		public static function is_record_id( $v ) { return (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $v ) ); }
		/** Only the keys this class reaches for; the real map is much longer. */
		public static function fields() {
			return array(
				'report_status'       => 'Status',
				'student_record_name' => 'Full Name',
				'student_status'      => 'Status',
				'student_institution' => 'Educational Institutions',
			);
		}
		/** Contract: the tracked lists, built from the settings both syncs page from. */
		public static function tracked_statuses( $settings = null ) {
			$past = array( 'Graduate', 'Dropped out' );
			return array(
				'active' => $GLOBALS['active'],
				'past'   => array_values( array_diff( $past, $GLOBALS['active'] ) ),
				'all'    => array_merge( $GLOBALS['active'], array_diff( $past, $GLOBALS['active'] ) ),
			);
		}
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const META_RECORD_ID   = 'wpcpm_student_record_id';
		const META_PROGRAM     = 'wpcpm_student_program';
		const META_INSTITUTION = 'wpcpm_student_institution';
		public static function user_for_record( $record_id ) {
			$users = get_users( array( 'meta_key' => self::META_RECORD_ID, 'meta_value' => trim( (string) $record_id ) ) );
			return $users ? $users[0] : null;
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	class WPCPM_Institution_Members {
		const LEVEL_REPRESENTATIVE = 'representative';
		const LEVEL_TUTOR          = 'tutor';
		/** The level the account holds: a tutor where the fixture says so (`$GLOBALS['levels']`), a representative otherwise, as the real class reads it. */
		public static function level_of( $user = null ) {
			$id = is_object( $user ) ? (int) $user->ID : (int) $user;
			return isset( $GLOBALS['levels'][ $id ] ) && 'tutor' === $GLOBALS['levels'][ $id ] ? 'tutor' : 'representative';
		}
		const META_RECORD_ID = '_wpcpm_inst_record';
		public static function memberships_of( $user ) {
			$id = is_object( $user ) ? (int) $user->ID : (int) $user;
			return $GLOBALS['members'][ $id ] ?? array();
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	/** Contract: the gate the member ground applies, and nothing else is read from here. */
	class WPCPM_Institution_Agreement {
		public static function is_settled( $id ) { return in_array( $id, $GLOBALS['settled'], true ); }
	}
}
if ( ! class_exists( 'WPCPM_Settings' ) ) {
	class WPCPM_Settings {
		public static function get() { return array( 'reports_table' => 'tblREPORTS', 'students_table' => 'tblSTUDENTS' ); }
		/** One setting by name, as the reader of the mode asks it: on only where the run that keeps the record turns it on. */
		public static function get_value( $key, $default = '' ) { return 'people_on_site' === $key ? ! empty( $GLOBALS['people_on_site'] ) : $default; }
	}
}
require_once __DIR__ . '/stubs/institution-card-url.php';
if ( ! class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
	class WPCPM_Institutions_Dashboard {
		public static function page_url() { return 'https://example.test/institutions/'; }
		// The page's addresses, as the real class builds them (bin/stubs/institution-card-url.php, checked against it
		// in bin/test-institution-ways-back.php).
		public static function view_url( $view = 'overview', $record = '', array $args = array() ) { return wpcpm_test_institution_view_url( self::page_url(), $view, $record, $args ); }
		public static function view_of( $card ) { return wpcpm_test_institution_view_of( $card ); }
		public static function card_url( $card, $record = '', $item = '', array $args = array() ) { return wpcpm_test_institution_card_url( self::page_url(), $card, $record, $item, $args ); }
		public static function requested_record() { return wpcpm_test_institution_requested_record(); }
		public static function way_back( $card ) { return wpcpm_test_institution_way_back( self::page_url(), $card ); }
	}
}
if ( ! class_exists( 'WPCPM_Student_Report_Form' ) ) {
	/** Contract: the Student Report Card's cache, and the forget this write has to call. */
	class WPCPM_Student_Report_Form {
		public static function forget( $record ) { $GLOBALS['forgot'][] = trim( (string) $record ); }
	}
}
if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/**
	 * The client, recording every request it is asked to make.
	 *
	 * `flatten()` behaves as the real one does, because guard 2 reads the live `Status` through
	 * it and a single select can come back as a string or as a choice object.
	 */
	class WPCPM_Airtable {
		public function __construct( array $settings = array() ) {}
		public function update_records( $table, array $records ) {
			$GLOBALS['http'][] = array( 'update', $table );
			foreach ( $records as $record ) {
				$GLOBALS['writes'][] = array( 'table' => $table, 'id' => $record['id'], 'fields' => $record['fields'] );
			}
			return in_array( $table, $GLOBALS['refuse'], true ) ? new WP_Error( 'wpcpm_airtable_422', 'Refused.' ) : $records;
		}
		public static function flatten( $value, $glue = ', ' ) {
			if ( is_array( $value ) ) {
				if ( isset( $value['name'] ) && is_scalar( $value['name'] ) ) { return (string) $value['name']; }
				$parts = array();
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) ) { $parts[] = (string) $item; }
					elseif ( is_array( $item ) && isset( $item['name'] ) ) { $parts[] = (string) $item['name']; }
				}
				return implode( $glue, array_filter( $parts, 'strlen' ) );
			}
			return is_scalar( $value ) ? (string) $value : '';
		}
		public static function link_ids( $value ) {
			if ( ! is_array( $value ) ) { return array(); }
			$ids = array();
			foreach ( $value as $item ) {
				if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) { $ids[] = $item; }
				elseif ( is_array( $item ) && ! empty( $item['id'] ) ) { $ids[] = (string) $item['id']; }
			}
			return $ids;
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Roster' ) ) {
	/**
	 * The fence's front door, stubbed to the four steps the shipped one takes.
	 *
	 * Step 3 is where the HTTP request happens, and it is recorded: "guard 1 refuses before
	 * anything reaches the network" is an assertion below, and a stub that read the fixture before
	 * deciding would pass it for a handler that did not.
	 *
	 * `cached_subject()` walks the rosters the counts option names, exactly as the shipped one
	 * does, because the card is drawn from that answer and the handler's cheap step is the same
	 * call: a stub that answered more generously would draw controls the handler refuses.
	 */
	class WPCPM_Institution_Roster {
		const ARG_VIEW            = 'wpcpm_institution_view';
		const TYPE_STUDENT        = 'student';
		const TYPE_REPORT         = 'report';
		const FIELD_INSTITUTIONS  = 'Educational Institutions';
		const FIELD_STUDENTS_LINK = 'Students';
		const FIELD_EMAIL         = 'Email';

		public static function cached_subject( $record, $type ) {
			$record = trim( (string) $record );

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
				return WPCPM_Institution_Policy::subject_index_row( '', $record );
			}

			foreach ( array_keys( WPCPM_Roster_Index::counts()['institutions'] ) as $institution ) {
				$rows = WPCPM_Roster_Index::rows( $institution );

				if ( isset( $rows[ $record ] ) ) {
					return WPCPM_Institution_Policy::subject_index_row( $institution, $record );
				}
			}

			return WPCPM_Institution_Policy::subject_index_row( '', $record );
		}

		public static function claim( $record, $action, $type = self::TYPE_STUDENT, $user = null ) {
			$record = trim( (string) $record );

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) || ! in_array( $type, array( self::TYPE_STUDENT, self::TYPE_REPORT ), true ) ) {
				return WPCPM_Institution_Policy::refusal();
			}

			if ( empty( WPCPM_Institution_Policy::decide( $action, self::cached_subject( $record, $type ), $user )['allowed'] ) ) {
				return WPCPM_Institution_Policy::refusal();
			}

			$GLOBALS['http'][] = array( 'claim', $record );

			$row = $GLOBALS['live_rows'][ $record ] ?? null;

			if ( $row instanceof WP_Error ) { return $row; }
			if ( ! is_array( $row ) ) { return WPCPM_Institution_Policy::refusal(); }

			$decision = WPCPM_Institution_Policy::decide(
				$action,
				WPCPM_Institution_Policy::subject_live( $type, $record, WPCPM_Airtable::link_ids( $row['fields'][ self::FIELD_INSTITUTIONS ] ?? array() ) ),
				$user
			);

			if ( empty( $decision['allowed'] ) ) { return WPCPM_Institution_Policy::refusal(); }

			return array( 'record' => $row, 'decision' => $decision );
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php';
// Run again by its own check below with the freeze loaded and no freeze stored, so every case answers as it did before
// the freeze existed both with the class and without it.
if ( in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
// The parts the card is drawn with.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
if ( ! function_exists( 'sanitize_html_class' ) ) {
	/** Core's: a class name with anything but letters, digits, hyphens and underscores taken out. */
	function sanitize_html_class( $c, $f = '' ) { $c = preg_replace( '|%[a-fA-F0-9][a-fA-F0-9]|', '', (string) $c ); $c = preg_replace( '/[^A-Za-z0-9_-]/', '', $c ); return '' === $c ? (string) $f : $c; }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }
/** Whether one call comes before another, with both of them present: absence answers no. */
function before( $src, $first, $second ) {
	$a = strpos( (string) $src, $first );
	$b = strpos( (string) $src, $second );
	return false !== $a && false !== $b && $a < $b;
}
/** The body of one method, by brace depth: enough to read the order of two calls. */
function method_body( $source, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)\s*(?::\s*[^{]+)?\{/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$offset = $m[0][1] + strlen( $m[0][0] );
	$depth  = 1;
	$end    = $offset;
	$length = strlen( $source );
	while ( $end < $length && $depth > 0 ) {
		if ( '{' === $source[ $end ] ) { ++$depth; } elseif ( '}' === $source[ $end ] ) { --$depth; }
		++$end;
	}
	return substr( $source, $offset, $end - $offset - 1 );
}
/** A well-formed Airtable record ID from a short name. */
function rid( $name ) { return 'rec' . str_pad( $name, 14, '0' ); }
function flash() { return $GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_flash']['institution_student_status'] ?? null; }
function flash_outcome() { $f = flash(); return is_array( $f ) ? $f['outcome'] : ''; }
function flash_detail() { $f = flash(); return is_array( $f ) ? $f['detail'] : ''; }
function writes_to( $table ) {
	$out = array();
	foreach ( $GLOBALS['writes'] as $write ) { if ( $table === $write['table'] ) { $out[] = $write; } }
	return $out;
}
/** Which tables this press wrote to, in order, so "the Students table and nothing else" is one check. */
function tables_written() {
	$out = array();
	foreach ( $GLOBALS['writes'] as $write ) { $out[] = $write['table']; }
	return $out;
}

$inst_a  = rid( 'INSTA' );
$inst_b  = rid( 'INSTB' );
$student = rid( 'STUDENT' );
$report  = rid( 'REPORT' );
$other   = rid( 'OTHER' );

/**
 * One world: institution A with one student on `In Sensei`, a member each side, one manager.
 *
 * @param string $status What the live Students row says. The roster index says `In Sensei`
 *                       whatever this is, which is how the suite tells the cache from the base.
 */
function reset_world( $status = 'In Sensei' ) {
	global $inst_a, $inst_b, $student, $report;

	$GLOBALS['opts']      = array();
	$GLOBALS['umeta']     = array();
	$GLOBALS['posts']     = array();
	$GLOBALS['pmeta']     = array();
	$GLOBALS['http']      = array();
	$GLOBALS['writes']    = array();
	$GLOBALS['refuse']    = array();
	$GLOBALS['forgot']    = array();
	$GLOBALS['referer']   = array();
	$GLOBALS['no_insert'] = false;
	$GLOBALS['manage']    = array( 1 );
	$GLOBALS['settled']   = array( $inst_a, $inst_b );
	$GLOBALS['active']    = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' );

	$GLOBALS['users'] = array(
		1  => new WP_User( 1, 'A Manager', 'manager@example.test' ),
		2  => new WP_User( 2, 'A Member', 'a@example.test' ),
		3  => new WP_User( 3, 'B Member', 'b@example.test' ),
		4  => new WP_User( 4, 'A Colleague', 'c@example.test' ),
		10 => new WP_User( 10, 'Anna Nowak', 'anna@example.test' ),
	);

	$GLOBALS['members'] = array(
		2 => array( $inst_a ),
		3 => array( $inst_b ),
		4 => array( $inst_a ),
	);

	$GLOBALS['umeta'][10] = array(
		'wpcpm_student_record_id'   => $report,
		'wpcpm_student_institution' => $inst_a,
	);

	set_live( $status );

	WPCPM_Roster_Index::write_all(
		array(
			$inst_a => array(
				array(
					'record_id'   => $student,
					'name'        => 'Anna Nowak',
					'email'       => 'anna@example.test',
					'status'      => 'In Sensei',
					'institution' => $inst_a,
					'start'       => '2026-02-01',
					'end'         => '2026-06-30',
					'user_id'     => 10,
					'reports'     => array( $report ),
				),
			),
		),
		array(),
		array( $inst_a => array() ),
		array(),
		1756000000
	);
}

/**
 * What `claim()` hands back: the live Students row, cut to the disclosed columns.
 *
 * @param string $status      The row's `Status` right now.
 * @param string $institution The link it carries; '' for a row that has lost it.
 * @param string $id          The record ID the claim proves, when it is not the one asked for.
 */
function set_live( $status, $institution = null, $id = null ) {
	global $inst_a, $student;

	$link = null === $institution ? array( $inst_a ) : ( '' === $institution ? array() : array( $institution ) );

	$GLOBALS['live_rows'] = array(
		$student => array(
			'id'     => null === $id ? $student : $id,
			'fields' => array(
				'Educational Institutions' => $link,
				'Full Name'                => 'Anna Nowak',
				'Status'                   => $status,
			),
		),
	);
}

/** Press one button as one user and report how the handler ended; `$extra` is posted beside the button's own fields. */
function press( $viewer, $record, $state, array $extra = array() ) {
	$GLOBALS['uid']    = (int) $viewer;
	$GLOBALS['http']   = array();
	$GLOBALS['writes'] = array();
	unset( $GLOBALS['umeta'][ (int) $viewer ]['wpcpm_flash'] );
	$_POST             = array_merge(
		array(
			'action' => WPCPM_Institution_Students::ACTION_CHANGE,
			'record' => $record,
			'state'  => $state,
		),
		$extra
	);

	try {
		WPCPM_Institution_Students::handle_change();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}

	return '';
}

/** Draw the card as one reader. */
function draw( $viewer, $record, array $context = array() ) {
	$GLOBALS['uid'] = (int) $viewer;
	ob_start();
	WPCPM_Institution_Students::render_form( $record, $context );
	return (string) ob_get_clean();
}

/* ---- once the site keeps the record: the run as `site` ------------------ */

if ( $site_child ) {
	echo "=== Once the site keeps the record, a school's status change moves the enrollment ===\n";

	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
	if ( ! class_exists( 'WPCPM_Mentor_Availability' ) ) {
		/** No account here has a zone of its own. */
		class WPCPM_Mentor_Availability {
			public static function has_timezone( $user_id ) { return false; }
		}
	}

	$k61    = 'recREP0000000061A';
	$s61    = 'recSTU0000000061B';
	$p61    = 901;
	$k62    = 'enrSITE0000000062';
	$p62    = 902;
	$name61 = "P\u{0103}dure \u{00CE}nalt\u{0103}";
	$name62 = "Ferig\u{0103} M\u{0103}runt\u{0103}";

	$site_withdrawn = 'Saved. This student is recorded as dropped out, and the site emails them, the institution\'s contacts and their tutor. It cannot be recalled from here, and neither can the change. An Administrator changes it in the program records.';
	$site_withdrawn_alone = 'Saved. This student is recorded as dropped out, and the site emails them and the institution\'s contacts. It cannot be recalled from here, and neither can the change. An Administrator changes it in the program records.';
	$site_withdrawn_tutor = 'Saved. This student is recorded as dropped out, and the site emails them and their tutor. It cannot be recalled from here, and neither can the change. An Administrator changes it in the program records.';
	$site_withdrawn_them  = 'Saved. This student is recorded as dropped out, and the site emails them. It cannot be recalled from here, and neither can the change. An Administrator changes it in the program records.';
	$site_graduated_alone = 'Saved. This student is recorded as graduated, and the site emails them their certificate notice. It cannot be recalled from here, and neither can the change. An Administrator changes it in the program records.';
	$site_graduated = 'Saved. This student is recorded as graduated, and the site emails them their certificate notice, with their mentor in copy. It cannot be recalled from here, and neither can the change. An Administrator changes it in the program records.';
	$site_program   = 'This student\'s placement is paused or waiting to graduate, so how it ends is an Administrator\'s to record.';
	$site_changed   = 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.';
	$site_frozen    = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";
	$site_freeze    = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );

	/**
	 * One enrollment on the site's record, as the store keeps it: the post, its key as its title, a meta row per field
	 * and one per Airtable row it came from.
	 */
	function site_enrollment( $id, $key, $author, array $fields, array $airtable = array() ) {
		$post                    = new WP_Post();
		$post->ID                = $id;
		$post->post_type         = WPCPM_Enrollments::POST_TYPE;
		$post->post_status       = 'private';
		$post->post_title        = $key;
		$post->post_author       = (string) (int) $author;
		$post->post_date_gmt     = gmdate( 'Y-m-d H:i:s', 1700000000 + $id );
		$GLOBALS['posts'][ $id ] = $post;
		foreach ( array_merge( array( 'key' => $key ), $fields ) as $field => $value ) {
			$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
		}
		foreach ( $airtable as $table => $record ) {
			$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_AIRTABLE ][] = $table . ':' . $record;
		}
	}

	/**
	 * The schools' own records as the institutions sync keeps them, School A's and School B's, each with the contact
	 * address given: the address a leaving notice copies when it is an address.
	 *
	 * @param string $contact_a School A's contact address.
	 * @param string $contact_b School B's contact address.
	 */
	function site_schools( $contact_a = 'office.a@example.org', $contact_b = 'office.b@example.org' ) {
		global $inst_a, $inst_b;
		$rows = array();
		foreach ( array( $inst_a => array( 'School A', $contact_a ), $inst_b => array( 'School B', $contact_b ) ) as $id => $school ) {
			$rows[ $id ] = array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $id, 'name' => $school[0], 'contact_email' => $school[1] ) );
		}
		$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1756000000, 'rows' => $rows );
	}

	/**
	 * Account 61's mentor, `mntSITE0000000061`, as the mentor records hold them: a record with an address (`address`),
	 * one whose address is blank while its account's is one (`account`), one with neither (`neither`), one an
	 * Administrator removed (`removed`), or no record at all (`none`).
	 *
	 * @param string $how Which.
	 */
	function site_mentor( $how = 'address' ) {
		unset( $GLOBALS['posts'][950], $GLOBALS['pmeta'][950], $GLOBALS['users'][71] );
		if ( 'none' === $how ) {
			return;
		}
		$GLOBALS['users'][71]     = new WP_User( 71, "Brzoza Bia\u{0142}a", 'neither' === $how ? '' : 'brzoza.biala@example.org' );
		$post                     = new WP_Post();
		$post->ID                 = 950;
		$post->post_type          = WPCPM_Mentor_Records::POST_TYPE;
		$post->post_status        = 'removed' === $how ? WPCPM_People_Keys::STATUS_REMOVED : 'private';
		$post->post_title         = 'mntSITE0000000061';
		$post->post_author        = '71';
		$post->post_date_gmt      = gmdate( 'Y-m-d H:i:s', 1700000950 );
		$GLOBALS['posts'][950]    = $post;
		$fields                   = array(
			'key'   => 'mntSITE0000000061',
			'state' => 'active',
			'name'  => "Brzoza Bia\u{0142}a",
			'email' => in_array( $how, array( 'account', 'neither' ), true ) ? '' : 'brzoza.mentor@example.org',
		);
		foreach ( $fields as $field => $value ) {
			$GLOBALS['pmeta'][950][ WPCPM_Mentor_Records::FIELDS[ $field ] ] = array( $value );
		}
	}

	/** What a press may leave behind, emptied: the announcements, the mail, the record's reads and the forgetting. */
	function site_quiet() {
		$GLOBALS['actions']      = array();
		$GLOBALS['mails']        = array();
		$GLOBALS['record_reads'] = 0;
		$GLOBALS['forgot']       = array();
	}

	/**
	 * The world with the setting on: School A's member (2), School B's member (3), an Administrator (1), each school with a
	 * contact address on its record, account 61's imported enrollment at School A in the state given, with a tutor whose
	 * address is on the record and a mentor whose record holds an address, and account 62's made on the site at School A,
	 * enrolled, with neither. The roster holds a row for each, the second under the site's own key, so a roster write in
	 * this mode would show.
	 *
	 * @param string $state  Account 61's state.
	 * @param array  $fields Account 61's other fields, over the defaults.
	 */
	function site_world( $state = 'enrolled', array $fields = array() ) {
		global $inst_a, $k61, $s61, $p61, $k62, $p62, $name61, $name62;
		reset_world( 'In Sensei' );
		$GLOBALS['people_on_site']    = true;
		$GLOBALS['live_rows']         = array();
		$GLOBALS['fail_inserts']      = 0;
		$GLOBALS['refuse_state_back'] = false;
		$GLOBALS['users'][61]         = new WP_User( 61, $name61, 'padure.inalta@example.org' );
		$GLOBALS['users'][62]      = new WP_User( 62, $name62, 'feriga.marunta@example.org' );
		site_enrollment(
			$p61,
			$k61,
			61,
			array_merge(
				array(
					'name'        => $name61,
					'email'       => 'padure.inalta@example.org',
					'username'    => 'padureinalta',
					'track'       => 'track-a',
					'status'      => 'In Sensei',
					'state'       => $state,
					'current'     => WPCPM_Enrollment_States::is_current( $state ) ? '1' : '',
					'institution' => $inst_a,
					'start'       => '2026-10-01',
					'end'         => '2027-01-31',
					'hours'       => '12',
					'tutor'       => array( 'name' => "Wierzba P\u{0142}acz\u{0105}ca", 'email' => 'wierzba.placzaca@example.org' ),
					'mentor'      => 'mntSITE0000000061',
				),
				$fields
			),
			array( 'students' => $s61, 'reports' => $k61 )
		);
		site_enrollment(
			$p62,
			$k62,
			62,
			array(
				'name'        => $name62,
				'email'       => 'feriga.marunta@example.org',
				'username'    => 'ferigamarunta',
				'track'       => 'track-a',
				'status'      => 'In Sensei',
				'state'       => 'enrolled',
				'current'     => '1',
				'institution' => $inst_a,
				'start'       => '2026-11-02',
				'end'         => '2027-02-26',
				'hours'       => '3',
			)
		);
		WPCPM_Roster_Index::write_all(
			array(
				$inst_a => array(
					array( 'record_id' => $s61, 'name' => $name61, 'email' => 'padure.inalta@example.org', 'status' => 'In Sensei', 'institution' => $inst_a, 'start' => '2026-10-01', 'end' => '2027-01-31', 'user_id' => 61, 'reports' => array( $k61 ) ),
					array( 'record_id' => $k62, 'name' => $name62, 'email' => 'feriga.marunta@example.org', 'status' => 'In Sensei', 'institution' => $inst_a, 'start' => '2026-11-02', 'end' => '2027-02-26', 'user_id' => 62, 'reports' => array() ),
				),
			),
			array(),
			array( $inst_a => array() ),
			array(),
			1756000000
		);
		site_schools();
		site_mentor();
		site_quiet();
	}

	/**
	 * A Students ID two enrollments share: account 61's at School A, graduated, whose key is that Students ID, and its
	 * enrollment at School B, enrolled, made from the same Students row. Each school's roster holds the shared row.
	 */
	function site_shared_world() {
		global $inst_a, $inst_b;
		reset_world( 'In Sensei' );
		$GLOBALS['people_on_site'] = true;
		$GLOBALS['live_rows']      = array();
		$name                      = "\u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe";
		$GLOBALS['users'][61]      = new WP_User( 61, $name, 'zdzblo.lakowe@example.org' );
		$person                    = array( 'name' => $name, 'email' => 'zdzblo.lakowe@example.org', 'username' => 'zdzblolakowe', 'track' => 'track-a', 'end' => '2026-12-18', 'hours' => '12' );
		site_enrollment( 911, 'recSTU0000000076S', 61, array_merge( $person, array( 'status' => 'Graduate', 'state' => 'graduated', 'current' => '', 'closed_from' => 'enrolled', 'institution' => $inst_a, 'start' => '2026-07-06' ) ), array( 'students' => 'recSTU0000000076S' ) );
		site_enrollment( 912, 'recREP0000000076B', 61, array_merge( $person, array( 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'institution' => $inst_b, 'start' => '2026-08-03' ) ), array( 'students' => 'recSTU0000000076S', 'reports' => 'recREP0000000076B' ) );
		$row = array( 'record_id' => 'recSTU0000000076S', 'name' => $name, 'email' => 'zdzblo.lakowe@example.org', 'end' => '2026-12-18', 'user_id' => 61 );
		WPCPM_Roster_Index::write_all(
			array(
				$inst_a => array( array_merge( $row, array( 'status' => 'Graduate', 'institution' => $inst_a, 'start' => '2026-07-06', 'reports' => array() ) ) ),
				$inst_b => array( array_merge( $row, array( 'status' => 'In Sensei', 'institution' => $inst_b, 'start' => '2026-08-03', 'reports' => array( 'recREP0000000076B' ) ) ) ),
			),
			array(),
			array( $inst_a => array(), $inst_b => array() ),
			array(),
			1756000000
		);
		site_schools();
		site_quiet();
	}

	/** Draw the card as one reader, on the Institution Dashboard's parts. */
	function site_draw( $viewer, $record, array $context = array() ) {
		WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
		WPCPM_UI::enter( 'institution' );
		$html = draw( $viewer, $record, $context );
		WPCPM_UI::leave();
		WPCPM_UI::set_live( null );
		return $html;
	}

	/** Press as one reader, with what is left behind emptied first. */
	function site_press( $viewer, $record, $state, array $extra = array() ) {
		site_quiet();
		return press( $viewer, $record, $state, $extra );
	}

	/** A new request: what the flash read in the last one is forgotten, as it is between two pages. */
	function site_new_request() {
		$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
		if ( PHP_VERSION_ID < 80100 ) {
			$memo->setAccessible( true );
		}
		$memo->setValue( null, array() );
	}

	/** The value a drawn form posts under a name, or null when it posts none. */
	function site_posted( array $form, $name ) {
		foreach ( $form['fields'] ?? array() as $field ) {
			if ( 0 === strpos( $field, $name . '=' ) ) {
				return substr( $field, strlen( $name ) + 1 );
			}
		}
		return null;
	}

	/** One field of an enrollment as the store reads it now. */
	function site_field( $post_id, $field ) {
		$record = WPCPM_Enrollments::get( $post_id );
		return is_array( $record ) ? $record[ $field ] : null;
	}

	/** The enrollment's history rows: kind, actor, ground and message. */
	function site_history( $key ) {
		$rows = array();
		foreach ( WPCPM_Institution_Audit::entries_for_enrollment( $key ) as $entry ) {
			$rows[] = array( $entry['kind'], $entry['actor'], $entry['ground'], $entry['message'] );
		}
		return $rows;
	}

	/** An institution's rows, less their post ID and time. */
	function site_rows( $institution ) {
		$rows = array();
		foreach ( WPCPM_Institution_Audit::entries_for( $institution ) as $entry ) {
			unset( $entry['id'], $entry['time'] );
			$rows[] = $entry;
		}
		return $rows;
	}

	/** The moves announced: the key, the state left, the state reached and the actor. */
	function site_moves() {
		$out = array();
		foreach ( $GLOBALS['actions'] ?? array() as $action ) {
			if ( 'wpcpm_enrollment_moved' === $action[0] ) {
				$out[] = array_slice( $action, 1 );
			}
		}
		return $out;
	}

	/** Every roster option as stored, byte for byte. */
	function site_roster_bytes() {
		$out = array();
		foreach ( $GLOBALS['opts'] as $name => $value ) {
			if ( 0 === strpos( (string) $name, WPCPM_Roster_Index::OPT_PREFIX ) ) {
				$out[ $name ] = serialize( $value );
			}
		}
		ksort( $out );
		return serialize( $out );
	}

	/** What a refused press must leave: nothing announced, moved, filed or sent, and the Students table never asked. */
	function site_untouched( $post_id, $state ) {
		global $inst_a, $inst_b;
		return array( site_moves(), site_field( $post_id, 'state' ), site_rows( $inst_a ), site_rows( $inst_b ), $GLOBALS['mails'], $GLOBALS['http'], $GLOBALS['writes'] ) === array( array(), $state, array(), array(), array(), array(), array() );
	}

	$enrolled  = array( 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k61 );
	$withdrew  = array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k61 );
	$confirm61 = "Mark $name61 as dropped out? The site emails the student, the institution's contacts and the tutor now, and the email cannot be recalled. The change is logged under your name.";
	$lede_one  = 'This one is yours to record when a placement ends. The site emails the student straight away, and it cannot be undone from here.';
	$lede_two  = 'These two are yours to record when a placement ends. Both email the student straight away, and neither can be undone from here.';
	$stale_was = 'The page was out of date, so nothing was saved. Here it is as it is now.';

	// --- The card ---

	site_world();
	$card = site_draw( 2, $s61, array( 'name' => $name61 ) );
	ck( 'site: the card for School A\'s member opens a panel from Mark as dropped out, under the lede', array(
		has( $card, 'aria-controls="wpcpm-decide-student-' . $s61 . '-withdrawn-panel"' ),
		has( $card, '>Mark as dropped out</button></div><div class="wpcpm-ui-panel" id="wpcpm-decide-student-' . $s61 . '-withdrawn-panel" data-wpcpm-panel>' ),
		has( $card, '<p class="wpcpm-ui-intro">' . $lede_one . '</p>' ),
	), array( true, true, true ) );
	ck( 'site: the panel asks the reason, Required, with Choose a reason chosen and the two reasons in order', array(
		has( $card, '<label class="wpcpm-ui-field__label" for="wpcpm-reason-' . $s61 . '">Reason ' ),
		1 === preg_match( '#for="wpcpm-reason-' . $s61 . '">Reason [^<]*<[^>]*>Required<#', $card ),
		has( $card, '<select class="wpcpm-ui-field__control wpcpm-ui-field__control--select" id="wpcpm-reason-' . $s61 . '" name="reason" required><option value="" selected>Choose a reason</option><option value="Withdrew">Withdrew</option><option value="No participation">No participation</option></select>' ),
	), array( true, true, true ) );
	ck( 'site: the panel\'s button asks the site\'s question, letter for letter', has( $card, 'data-wpcpm-confirm="' . esc_attr( $confirm61 ) . '">Mark as dropped out</button>' ), true );
	ck( 'site: the panel\'s form posts the record, the state, and the enrollment and the state it was drawn from', posted_forms( $card ), array(
		'withdrawn' => array(
			'method'  => 'post',
			'action'  => 'https://example.test/wp-admin/admin-post.php',
			'fields'  => array(
				'_wp_http_referer=/institution-dashboard/?wpcpm_view=students&amp;wpcpm_institution_student=10',
				'_wpnonce=nonce-wpcpm_change_student_status_' . $s61 . '_withdrawn',
				'action=wpcpm_change_student_status',
				'drawn_enrollment=' . $k61,
				'drawn_state=enrolled',
				'record=' . $s61,
				'state=withdrawn',
			),
			'confirm' => esc_attr( $confirm61 ),
			'busy'    => true,
		),
	) );
	ck( 'site: no Graduate control while graduating is not offered, and drawing asks nothing of Airtable', array( has( $card, 'Mark as graduated' ), $GLOBALS['http'] ), array( false, array() ) );
	ck( 'site: School B\'s member and a stranger are drawn nothing; a padded key the same card; a value no enrollment holds nothing', array(
		site_draw( 3, $s61 ),
		site_draw( 10, $s61 ),
		posted_forms( site_draw( 2, ' ' . $s61 . ' ', array( 'name' => $name61 ) ) ) === posted_forms( $card ),
		site_draw( 2, 'recNOSUCH00000061' ),
		site_draw( 2, 'not a key' ),
	), array( '', '', true, '', '' ) );
	ck( 'site: an Administrator is drawn the same control', array_keys( posted_forms( site_draw( 1, $s61, array( 'name' => $name61 ) ) ) ), array( 'withdrawn' ) );

	// --- A withdrawal ---

	site_world();
	$roster_then = site_roster_bytes();
	$went        = site_press( 2, $s61, 'withdrawn', $withdrew );
	ck( 'site: a withdrawal with Withdrew lands back on the card with status-withdrawn', array( substr( $went, -strlen( '#wpcpm-student-status' ) ), flash_outcome(), flash_detail(), flash()['record'] ?? null ), array( '#wpcpm-student-status', 'status-withdrawn', '', $s61 ) );
	ck( 'site: the claimed enrollment is Dropped out, filed under Withdrew, closed from Enrolled', array( site_field( $p61, 'state' ), site_field( $p61, 'reason' ), site_field( $p61, 'closed_from' ), site_field( $p61, 'current' ) ), array( 'dropped_out', 'Withdrew', 'enrolled', '' ) );
	ck( 'site: one move announced, of that enrollment, by the member', site_moves(), array( array( $k61, 'enrolled', 'dropped_out', 2 ) ) );
	ck( 'site: one history row on the enrollment, on the member ground, with the reason', site_history( $k61 ), array( array( 'enrollment_moved', 2, 'member', 'Moved from Enrolled to Dropped out: Withdrew.' ) ) );
	ck( 'site: one row in School A\'s history, naming the key and the two states, and no reason, name or address', site_rows( $inst_a ), array(
		array(
			'kind'        => 'student_withdrawn',
			'institution' => $inst_a,
			'sponsor'     => '',
			'subject'     => $k61,
			'actor'       => 2,
			'ground'      => 'member',
			'evidence'    => 'live',
			'message'     => 'Status: Enrolled to Dropped out.',
			'data'        => array(
				'field'      => 'state',
				'from'       => 'enrolled',
				'to'         => 'dropped_out',
				'enrollment' => $k61,
			),
		),
	) );
	ck( 'site: no request and no Airtable write, nothing sent by the press, and the Student Report Card forgets the enrollment', array( $GLOBALS['http'], $GLOBALS['writes'], $GLOBALS['mails'], $GLOBALS['forgot'] ), array( array(), array(), array(), array( $k61 ) ) );
	ck( 'site: the roster\'s stored rows are byte for byte as before the press', site_roster_bytes() === $roster_then, true );
	ck( 'site: status-withdrawn says the site emails them, the contacts and the tutor', WPCPM_Institution_Students::messages()['status-withdrawn'] ?? null, array( 'success', $site_withdrawn ) );

	site_world();
	site_press( 2, $s61, 'withdrawn', array( 'reason' => ' Withdrew ', 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k61 ) );
	ck( 'site: a reason padded with spaces is taken as the reason', array( flash_outcome(), site_field( $p61, 'reason' ) ), array( 'status-withdrawn', 'Withdrew' ) );

	$reasons = array();
	foreach ( array( 'in another case' => 'withdrew', 'not on the list' => 'Moved away', 'empty' => '', 'not posted' => null ) as $label => $reason ) {
		site_world();
		site_press( 2, $s61, 'withdrawn', null === $reason ? $enrolled : array( 'reason' => $reason, 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k61 ) );
		$reasons[ $label ] = array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) );
	}
	ck( 'site: a reason in another case, not on the list, empty or not posted is status-reason, and nothing is read, moved, filed or sent', $reasons, array_fill_keys( array_keys( $reasons ), array( 'status-reason', 0, true ) ) );
	ck( 'site: status-reason asks for one', WPCPM_Institution_Students::messages()['status-reason'] ?? null, array( 'error', 'Nothing was changed: choose a reason.' ) );

	site_world();
	site_press( 1, $s61, 'withdrawn', $withdrew );
	ck( 'site: an Administrator\'s withdrawal moves on the manager ground, in the enrollment\'s own row and in the school\'s, and is filed as theirs', array( flash_outcome(), site_moves(), site_history( $k61 )[0][2] ?? null, site_rows( $inst_a )[0]['ground'] ?? null ), array( 'status-withdrawn', array( array( $k61, 'enrolled', 'dropped_out', 1 ) ), 'manager', 'manager' ) );

	// --- Paused, waiting to graduate, finished and not yet decided ---

	$program_cards = array();
	foreach ( array( 'paused', 'pending' ) as $state ) {
		site_world( $state );
		$card                    = site_draw( 2, $s61, array( 'name' => $name61 ) );
		$program_cards[ $state ] = array( has( $card, '<form' ), has( $card, 'wpcpm-ui-decide' ), has( $card, '<p class="wpcpm-ui-intro">' . esc_html( $site_program ) . '</p>' ), has( $card, 'went on saying paused' ) );
	}
	ck( 'site: a paused or a waiting enrollment draws no control, and says how it ends is an Administrator\'s, not the Airtable view\'s sentence', $program_cards, array_fill_keys( array( 'paused', 'pending' ), array( false, false, true, false ) ) );
	ck( 'site: status-program has its note and its message', array( WPCPM_Institution_Students::notes()['status-program'] ?? null, WPCPM_Institution_Students::messages()['status-program'] ?? null ), array( $site_program, array( 'error', 'Nothing was changed: this student\'s placement is paused or waiting to graduate, so how it ends is an Administrator\'s to record.' ) ) );

	site_world( 'paused' );
	site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'paused', 'drawn_enrollment' => $k61 ) );
	ck( 'site: a hand-made withdrawal of the paused enrollment is status-program, and nothing is moved', array( flash_outcome(), flash_detail(), site_untouched( $p61, 'paused' ) ), array( 'status-program', 'paused', true ) );

	site_world();
	site_press( 2, $s61, 'paused', $withdrew );
	ck( 'site: a post naming paused as the state is status-unknown, and nothing is read', array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) ), array( 'status-unknown', 0, true ) );

	site_world( 'dropped_out', array( 'reason' => 'No participation', 'closed_from' => 'enrolled' ) );
	$card = site_draw( 2, $s61, array( 'name' => $name61 ) );
	ck( 'site: a dropped-out enrollment draws no control and says it is finished, quoting Dropped out', array( has( $card, '<form' ), has( $card, '<p class="wpcpm-ui-intro">This placement is already recorded as finished, so there is nothing to record here. An Administrator changes it in the program records. They say: Dropped out.</p>' ) ), array( false, true ) );
	site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'dropped_out', 'drawn_enrollment' => $k61 ) );
	ck( 'site: a press on it is status-already, the reason it holds kept, nothing moved', array( flash_outcome(), flash_detail(), site_field( $p61, 'reason' ), site_untouched( $p61, 'dropped_out' ) ), array( 'status-already', 'dropped_out', 'No participation', true ) );
	site_new_request();
	ck( 'site: and the card drawn after it says so, quoting Dropped out', has( site_draw( 2, $s61, array( 'name' => $name61 ) ), 'Nothing was changed: the program records already say this. They say: Dropped out.</p>' ), true );

	site_world( 'registered' );
	ck( 'site: a registration not yet decided draws no control: not on the program', has( site_draw( 2, $s61, array( 'name' => $name61 ) ), '<p class="wpcpm-ui-intro">This student is not on the program right now, so how their placement ended is an Administrator&#039;s to record. They say: Waiting for a decision.</p>' ), true );

	// --- Graduated, while it is not offered and while it is ---

	site_world();
	site_press( 2, $s61, 'graduated', $enrolled );
	ck( 'site: graduating not offered: a posted graduation is status-graduation-off, and nothing is read', array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) ), array( 'status-graduation-off', 0, true ) );

	add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
	site_world();
	$card      = site_draw( 2, $s61, array( 'name' => $name61 ) );
	$confirm_g = "Mark $name61 as graduated? The site emails them their certificate notice now, with their mentor in copy, and the email cannot be recalled. The change is logged under your name.";
	ck( 'site: offered, Mark as graduated is a form in the row, primary, asking the site\'s question, before the dropped-out opener, under the lede for two', array(
		1 === preg_match( '#<div class="wpcpm-ui-actions"><form [^>]*>(?:(?!</form>).)*<button type="submit" class="wpcpm-btn" data-wpcpm-confirm="' . preg_quote( esc_attr( $confirm_g ), '#' ) . '">Mark as graduated</button></form><button type="button"#s', $card ),
		has( $card, '<p class="wpcpm-ui-intro">' . $lede_two . '</p>' ),
		posted_forms( $card )['graduated']['fields'] ?? null,
	), array( true, true, array(
		'_wp_http_referer=/institution-dashboard/?wpcpm_view=students&amp;wpcpm_institution_student=10',
		'_wpnonce=nonce-wpcpm_change_student_status_' . $s61 . '_graduated',
		'action=wpcpm_change_student_status',
		'drawn_enrollment=' . $k61,
		'drawn_state=enrolled',
		'record=' . $s61,
		'state=graduated',
	) ) );
	$roster_then = site_roster_bytes();
	site_press( 2, $s61, 'graduated', $enrolled );
	ck( 'site: a graduation lands with status-graduated, the enrollment graduated today on the member ground', array( flash_outcome(), site_field( $p61, 'state' ), site_field( $p61, 'graduation' )['date'] ?? null, site_moves() ), array( 'status-graduated', 'graduated', gmdate( 'Y-m-d' ), array( array( $k61, 'enrolled', 'graduated', 2 ) ) ) );
	ck( 'site: the enrollment\'s newest row is the move, on the member ground', site_history( $k61 )[0] ?? null, array( 'enrollment_moved', 2, 'member', 'Moved from Enrolled to Graduated.' ) );
	$graduated_row = site_rows( $inst_a );
	ck( 'site: one row in School A\'s history, a graduation from Enrolled to Graduated', array( count( $graduated_row ), $graduated_row[0]['kind'] ?? null, $graduated_row[0]['message'] ?? null, $graduated_row[0]['data'] ?? null ), array( 1, 'student_graduated', 'Status: Enrolled to Graduated.', array( 'field' => 'state', 'from' => 'enrolled', 'to' => 'graduated', 'enrollment' => $k61 ) ) );
	ck( 'site: no request, no write to Airtable, nothing sent by the press, the roster as it was, the Student Report Card forgets', array( $GLOBALS['http'], $GLOBALS['writes'], $GLOBALS['mails'], site_roster_bytes() === $roster_then, $GLOBALS['forgot'] ), array( array(), array(), array(), true, array( $k61 ) ) );
	ck( 'site: status-graduated says the site emails the certificate notice, the mentor in copy', WPCPM_Institution_Students::messages()['status-graduated'] ?? null, array( 'success', $site_graduated ) );

	site_world();
	$card = site_draw( 2, $k62 );
	ck( 'site: with no mentor on the record, the graduation\'s question names no mentor', has( $card, 'data-wpcpm-confirm="' . esc_attr( "Mark $name62 as graduated? The site emails them their certificate notice now, and the email cannot be recalled. The change is logged under your name." ) . '">Mark as graduated</button>' ), true );
	site_press( 2, $k62, 'graduated', array( 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k62 ) );
	ck( 'site: and its graduation lands with the sentence that names no mentor', array( flash_outcome(), site_field( $p62, 'state' ), WPCPM_Institution_Students::messages()['status-graduated-no-mentor'] ?? null ), array( 'status-graduated-no-mentor', 'graduated', array( 'success', $site_graduated_alone ) ) );
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );

	// --- Made on the site ---

	site_world();
	$card = site_draw( 2, $k62 );
	ck( 'site: the card of an enrollment made on the site is drawn by its key, its question naming the student from the record and no tutor, since none is on the record', array( posted_forms( $card )['withdrawn']['fields'][5] ?? null, posted_forms( $card )['withdrawn']['fields'][4] ?? null, posted_forms( $card )['withdrawn']['fields'][3] ?? null, has( $card, 'data-wpcpm-confirm="' . esc_attr( "Mark $name62 as dropped out? The site emails the student and the institution's contacts now, and the email cannot be recalled. The change is logged under your name." ) . '">Mark as dropped out</button>' ) ), array( 'record=' . $k62, 'drawn_state=enrolled', 'drawn_enrollment=' . $k62, true ) );
	$roster_then = site_roster_bytes();
	site_press( 2, $k62, 'withdrawn', array( 'reason' => 'No participation', 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k62 ) );
	ck( 'site: its withdrawal moves it by its key, and the roster row held under that key is byte for byte as before', array( flash_outcome(), site_field( $p62, 'state' ), site_field( $p62, 'reason' ), site_moves(), site_rows( $inst_a )[0]['subject'] ?? null, site_roster_bytes() === $roster_then, site_field( $p61, 'state' ) ), array( 'status-withdrawn-no-tutor', 'dropped_out', 'No participation', array( array( $k62, 'enrolled', 'dropped_out', 2 ) ), $k62, true, 'enrolled' ) );
	ck( 'site: status-withdrawn-no-tutor names the student and the institution\'s contacts alone', WPCPM_Institution_Students::messages()['status-withdrawn-no-tutor'] ?? null, array( 'success', $site_withdrawn_alone ) );

	site_world();
	site_press( 3, $k62, 'withdrawn', $withdrew );
	ck( 'site: School B\'s member posting it is refused, and nothing is moved, filed or sent', array( flash_outcome(), site_untouched( $p62, 'enrolled' ), site_draw( 3, $k62 ) ), array( 'status-refused', true, '' ) );

	// --- Somebody else at the same moment, and the freeze ---

	site_world();
	$GLOBALS['opts']['wpcpm_person_61'] = (string) ( time() + 600 );
	site_press( 2, $s61, 'withdrawn', $withdrew );
	ck( 'site: the person\'s lock held: status-busy, nothing moved, no history row', array( flash_outcome(), site_untouched( $p61, 'enrolled' ), site_history( $k61 ) ), array( 'status-busy', true, array() ) );
	add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
	site_press( 2, $s61, 'graduated', $enrolled );
	ck( 'site: and a graduation then is status-busy too', array( flash_outcome(), site_untouched( $p61, 'enrolled' ), site_history( $k61 ) ), array( 'status-busy', true, array() ) );
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
	ck( 'site: status-busy says somebody else was changing the record', WPCPM_Institution_Students::messages()['status-busy'] ?? null, array( 'error', 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.' ) );

	add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
	$frozen = array();
	foreach ( array( 'withdrawn', 'graduated' ) as $state ) {
		site_world();
		$GLOBALS['opts']['wpcpm_people_freeze'] = $site_freeze;
		site_press( 2, $s61, $state, $withdrew );
		$frozen[ $state ] = array( flash_outcome(), flash_detail(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) );
	}
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
	ck( 'site: frozen, either press is status-frozen, and nothing is read, moved, filed or sent', $frozen, array_fill_keys( array( 'withdrawn', 'graduated' ), array( 'status-frozen', '', 0, true ) ) );
	ck( 'site: status-frozen is the freeze\'s card line', WPCPM_Institution_Students::messages()['status-frozen'], array( 'error', $site_frozen ) );

	// --- Changed while the page was open ---

	site_world();
	$stale = site_draw( 2, $s61, array( 'name' => $name61 ) );
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_STATE ] = array( 'paused' );
	site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => explode( '=', posted_forms( $stale )['withdrawn']['fields'][4] )[1], 'drawn_enrollment' => explode( '=', posted_forms( $stale )['withdrawn']['fields'][3] )[1] ) );
	ck( 'site: paused by somebody else after the card was drawn: status-changed, and nothing is moved, filed or sent', array( flash_outcome(), flash_detail(), site_untouched( $p61, 'paused' ) ), array( 'status-changed', '', true ) );
	site_new_request();
	$again = site_draw( 2, $s61, array( 'name' => $name61 ) );
	ck( 'site: the card drawn after it says so, in the error tone, over the enrollment as it is now', array(
		has( $again, 'role="alert" tabindex="-1" data-wpcpm-card-message>' . esc_html( $site_changed ) . '</p>' ),
		has( $again, '<p class="wpcpm-ui-intro">' . esc_html( $site_program ) . '</p>' ),
	), array( true, true ) );
	ck( 'site: status-changed is the error tone and the sentence', WPCPM_Institution_Students::messages()['status-changed'] ?? null, array( 'error', $site_changed ) );

	site_world();
	site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'paused', 'drawn_enrollment' => $k61 ) );
	ck( 'site: a press saying the page drew another state than the enrollment holds is status-changed, nothing moved', array( flash_outcome(), site_untouched( $p61, 'enrolled' ) ), array( 'status-changed', true ) );

	site_world();
	site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k62 ) );
	ck( 'site: a press saying the page drew another enrollment than the claim decides on is status-changed, and neither is moved', array( flash_outcome(), site_untouched( $p61, 'enrolled' ), site_field( $p62, 'state' ) ), array( 'status-changed', true, 'enrolled' ) );

	add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_STATE ] = array( 'pending' );
	site_press( 2, $s61, 'graduated', $enrolled );
	ck( 'site: a graduation of an enrollment moved since the page was drawn is status-changed too', array( flash_outcome(), site_untouched( $p61, 'pending' ) ), array( 'status-changed', true ) );
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );

	$drawn_bad = array();
	foreach ( array( 'empty' => '', 'in words' => 'Enrolled', 'not a state' => 'archived', 'a list' => array( 'enrolled' ) ) as $label => $drawn ) {
		site_world();
		site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => $drawn, 'drawn_enrollment' => $k61 ) );
		$drawn_bad[ 'state ' . $label ] = array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) );
	}
	foreach ( array( 'empty' => '', 'not a key' => 'not a key', 'a list' => array( $k61 ) ) as $label => $drawn ) {
		site_world();
		site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled', 'drawn_enrollment' => $drawn ) );
		$drawn_bad[ 'enrollment ' . $label ] = array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) );
	}
	ck( 'site: a drawn state or a drawn enrollment posted empty, in words, not a state or a key, or as a list is status-unknown, and nothing is read', $drawn_bad, array_fill_keys( array_keys( $drawn_bad ), array( 'status-unknown', 0, true ) ) );

	// A page drawn before the setting was on posts neither field.
	add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
	$drawn_missing = array();
	foreach ( array( 'no drawn state' => array( 'drawn_enrollment' => $k61 ), 'no drawn enrollment' => array( 'drawn_state' => 'enrolled' ), 'neither' => array() ) as $label => $posted ) {
		site_world();
		site_press( 2, $s61, 'graduated', $posted );
		$drawn_missing[ 'graduated, ' . $label ] = array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) );
		site_world();
		site_press( 2, $s61, 'withdrawn', array( 'reason' => 'Withdrew' ) + $posted );
		$drawn_missing[ 'withdrawn, ' . $label ] = array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) );
	}
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
	ck( 'site: a press from a page drawn before the setting was on, missing the drawn state or the drawn enrollment, is status-stale, and nothing is read', $drawn_missing, array_fill_keys( array_keys( $drawn_missing ), array( 'status-stale', 0, true ) ) );
	ck( 'site: status-stale is the error tone and says the page was out of date', WPCPM_Institution_Students::messages()['status-stale'] ?? null, array( 'error', $stale_was ) );
	site_world();
	site_press( 2, $s61, 'withdrawn', array() );
	ck( 'site: a withdrawal from such a page with no reason meets the reason check first', array( flash_outcome(), $GLOBALS['record_reads'], site_untouched( $p61, 'enrolled' ) ), array( 'status-reason', 0, true ) );

	// --- Who the sentences name: only who the notice reaches ---

	$confirm_drop = static function ( $name, $who ) {
		return "Mark $name as dropped out? The site emails $who now, and the email cannot be recalled. The change is logged under your name.";
	};
	$drop_button  = static function ( $card, $question ) {
		return has( $card, 'data-wpcpm-confirm="' . esc_attr( $question ) . '">Mark as dropped out</button>' );
	};
	ck( 'site: the two new dropped-out sentences, for no contact address, and for neither a contact nor a tutor address, letter for letter', array(
		WPCPM_Institution_Students::messages()['status-withdrawn-no-contacts'] ?? null,
		WPCPM_Institution_Students::messages()['status-withdrawn-student-only'] ?? null,
	), array( array( 'success', $site_withdrawn_tutor ), array( 'success', $site_withdrawn_them ) ) );

	$contacts = array();
	foreach ( array( 'empty' => '', 'not an address' => 'office at school a' ) as $label => $contact ) {
		site_world();
		site_schools( $contact );
		$contacts[ $label . ', with a tutor' ] = array( $drop_button( site_draw( 2, $s61, array( 'name' => $name61 ) ), $confirm_drop( $name61, 'the student and the tutor' ) ) );
		site_press( 2, $s61, 'withdrawn', $withdrew );
		$contacts[ $label . ', with a tutor' ][] = flash_outcome();
		site_world();
		site_schools( $contact );
		$contacts[ $label . ', no tutor' ] = array( $drop_button( site_draw( 2, $k62 ), $confirm_drop( $name62, 'the student' ) ) );
		site_press( 2, $k62, 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled', 'drawn_enrollment' => $k62 ) );
		$contacts[ $label . ', no tutor' ][] = flash_outcome();
	}
	ck( 'site: a school whose contact address is empty or not an address is not named, with or without a tutor, in the question and in the flash', $contacts, array(
		'empty, with a tutor'           => array( true, 'status-withdrawn-no-contacts' ),
		'empty, no tutor'               => array( true, 'status-withdrawn-student-only' ),
		'not an address, with a tutor'  => array( true, 'status-withdrawn-no-contacts' ),
		'not an address, no tutor'      => array( true, 'status-withdrawn-student-only' ),
	) );

	site_world( 'enrolled', array( 'tutor' => array( 'name' => "Wierzba P\u{0142}acz\u{0105}ca", 'email' => 'tutor@school' ) ) );
	$tutor_card = site_draw( 2, $s61, array( 'name' => $name61 ) );
	site_press( 2, $s61, 'withdrawn', $withdrew );
	ck( 'site: a tutor whose address is not an address is not named: the question and the flash for no tutor', array( $drop_button( $tutor_card, $confirm_drop( $name61, "the student and the institution's contacts" ) ), flash_outcome() ), array( true, 'status-withdrawn-no-tutor' ) );

	add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
	$mentors = array();
	foreach ( array( 'no record', 'removed', 'account', 'neither', 'address' ) as $how ) {
		site_world();
		site_mentor( 'no record' === $how ? 'none' : $how );
		$card = site_draw( 2, $s61, array( 'name' => $name61 ) );
		site_press( 2, $s61, 'graduated', $enrolled );
		$mentors[ $how ] = array(
			has( $card, 'data-wpcpm-confirm="' . esc_attr( "Mark $name61 as graduated? The site emails them their certificate notice now, with their mentor in copy, and the email cannot be recalled. The change is logged under your name." ) . '">Mark as graduated</button>' ),
			has( $card, 'data-wpcpm-confirm="' . esc_attr( "Mark $name61 as graduated? The site emails them their certificate notice now, and the email cannot be recalled. The change is logged under your name." ) . '">Mark as graduated</button>' ),
			flash_outcome(),
		);
	}
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
	ck( 'site: the mentor is named only when the mentor\'s record answers an address, its own or its account\'s: not for a key with no record, a removed record, or a record and account with no address', $mentors, array(
		'no record' => array( false, true, 'status-graduated-no-mentor' ),
		'removed'   => array( false, true, 'status-graduated-no-mentor' ),
		'account'   => array( true, false, 'status-graduated' ),
		'neither'   => array( false, true, 'status-graduated-no-mentor' ),
		'address'   => array( true, false, 'status-graduated' ),
	) );

	// --- The same press twice, a move left made, and a page drawn for another enrollment ---

	site_world();
	site_press( 2, $s61, 'withdrawn', $withdrew );
	$first = flash_outcome();
	site_press( 2, $s61, 'withdrawn', $withdrew );
	ck( 'site: the same press twice: the second says the records already say this, quoting Dropped out, and writes nothing more', array( $first, flash_outcome(), flash_detail(), site_moves(), count( site_history( $k61 ) ), count( site_rows( $inst_a ) ) ), array( 'status-withdrawn', 'status-already', 'dropped_out', array(), 1, 1 ) );

	site_world();
	$GLOBALS['fail_inserts']      = 1;
	$GLOBALS['refuse_state_back'] = true;
	site_press( 2, $s61, 'withdrawn', $withdrew );
	$GLOBALS['fail_inserts']      = 0;
	$GLOBALS['refuse_state_back'] = false;
	ck( 'site: a move left made with its own row refused is saved: the success, one school row, the move announced, no enrollment row', array( flash_outcome(), site_field( $p61, 'state' ), count( site_rows( $inst_a ) ), site_rows( $inst_a )[0]['message'] ?? null, site_moves(), site_history( $k61 ) ), array( 'status-withdrawn', 'dropped_out', 1, 'Status: Enrolled to Dropped out.', array( array( $k61, 'enrolled', 'dropped_out', 2 ) ), array() ) );

	site_world();
	$GLOBALS['fail_inserts'] = 1;
	site_press( 2, $s61, 'withdrawn', $withdrew );
	$GLOBALS['fail_inserts'] = 0;
	ck( 'site: a move whose own row was refused and whose state was put back is not made, and the school is told nothing changed', array( flash_outcome(), site_untouched( $p61, 'enrolled' ) ), array( 'status-airtable', true ) );

	// Two imported enrollments of one Students row at School B: the page is drawn while the first is current, then an
	// Administrator graduates it and reopens the second, which the claim then decides on.
	reset_world( 'In Sensei' );
	$GLOBALS['people_on_site'] = true;
	$GLOBALS['live_rows']      = array();
	$GLOBALS['users'][61]      = new WP_User( 61, 'Mech Szary', 'mech.szary@example.org' );
	$same_row                  = array( 'name' => 'Mech Szary', 'email' => 'mech.szary@example.org', 'username' => 'mechszary', 'track' => 'track-a', 'end' => '2026-12-18', 'hours' => '12', 'institution' => $inst_b );
	site_enrollment( 913, 'recSTU0000000077S', 61, array_merge( $same_row, array( 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-07-06' ) ), array( 'students' => 'recSTU0000000077S' ) );
	site_enrollment( 914, 'recREP0000000077B', 61, array_merge( $same_row, array( 'status' => 'Dropped out', 'state' => 'dropped_out', 'current' => '', 'closed_from' => 'enrolled', 'reason' => 'No participation', 'start' => '2026-05-03' ) ), array( 'students' => 'recSTU0000000077S', 'reports' => 'recREP0000000077B' ) );
	site_quiet();
	$same_card = posted_forms( site_draw( 3, 'recSTU0000000077S' ) );
	$GLOBALS['pmeta'][913][ WPCPM_Enrollments::META_STATE ]          = array( 'graduated' );
	$GLOBALS['pmeta'][913][ WPCPM_Enrollments::FIELDS['current'] ]   = array( '' );
	$GLOBALS['pmeta'][914][ WPCPM_Enrollments::META_STATE ]          = array( 'enrolled' );
	$GLOBALS['pmeta'][914][ WPCPM_Enrollments::FIELDS['current'] ]   = array( '1' );
	$same_posted = array( 'reason' => 'Withdrew' );
	foreach ( array( 'drawn_state', 'drawn_enrollment' ) as $name ) {
		if ( null !== site_posted( $same_card['withdrawn'] ?? array(), $name ) ) {
			$same_posted[ $name ] = site_posted( $same_card['withdrawn'], $name );
		}
	}
	site_press( 3, 'recSTU0000000077S', 'withdrawn', $same_posted );
	$same_changed = array( $same_posted, flash_outcome(), site_untouched( 914, 'enrolled' ), site_field( 913, 'state' ) );

	// The same row, and the other enrollment, which the claim decides on once the first is graduated, already dropped out:
	// a withdrawal from the page drawn for the first is not the same press made twice.
	reset_world( 'In Sensei' );
	$GLOBALS['people_on_site'] = true;
	$GLOBALS['live_rows']      = array();
	$GLOBALS['users'][61]      = new WP_User( 61, 'Mech Szary', 'mech.szary@example.org' );
	site_schools();
	site_enrollment( 913, 'recSTU0000000077S', 61, array_merge( $same_row, array( 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-07-06' ) ), array( 'students' => 'recSTU0000000077S' ) );
	site_enrollment( 914, 'recREP0000000077B', 61, array_merge( $same_row, array( 'status' => 'Dropped out', 'state' => 'dropped_out', 'current' => '', 'closed_from' => 'enrolled', 'reason' => 'No participation', 'start' => '2026-09-07' ) ), array( 'students' => 'recSTU0000000077S', 'reports' => 'recREP0000000077B' ) );
	site_quiet();
	$other_card = posted_forms( site_draw( 3, 'recSTU0000000077S' ) );
	$GLOBALS['pmeta'][913][ WPCPM_Enrollments::META_STATE ]        = array( 'graduated' );
	$GLOBALS['pmeta'][913][ WPCPM_Enrollments::FIELDS['current'] ] = array( '' );
	site_press( 3, 'recSTU0000000077S', 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => (string) site_posted( $other_card['withdrawn'] ?? array(), 'drawn_state' ), 'drawn_enrollment' => (string) site_posted( $other_card['withdrawn'] ?? array(), 'drawn_enrollment' ) ) );
	ck( 'site: a page drawn for one enrollment of a Students row, pressed once the claim decides on the other, already dropped out, is status-changed, not the same press twice, and nothing is written', array( site_posted( $other_card['withdrawn'] ?? array(), 'drawn_enrollment' ), flash_outcome(), site_untouched( 914, 'dropped_out' ), site_field( 913, 'state' ), count( site_history( 'recREP0000000077B' ) ) ), array( 'recSTU0000000077S', 'status-changed', true, 'graduated', 0 ) );

	ck( 'site: a page drawn for one enrollment of a Students row, pressed once the claim decides on the other, is status-changed, and neither is moved, filed or sent', $same_changed, array( array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled', 'drawn_enrollment' => 'recSTU0000000077S' ), 'status-changed', true, 'graduated' ) );

	// --- A Students ID two enrollments share ---

	site_shared_world();
	$shared_card = site_draw( 3, 'recSTU0000000076S' );
	ck( 'site: by the shared Students ID, School B\'s member is drawn School B\'s enrollment, and School A\'s member nothing', array( posted_forms( $shared_card )['withdrawn']['fields'][3] ?? null, posted_forms( $shared_card )['withdrawn']['fields'][4] ?? null, site_draw( 2, 'recSTU0000000076S' ) ), array( 'drawn_enrollment=recREP0000000076B', 'drawn_state=enrolled', '' ) );
	$a_then      = serialize( $GLOBALS['pmeta'][911] );
	$roster_then = site_roster_bytes();
	site_press( 3, 'recSTU0000000076S', 'withdrawn', array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled', 'drawn_enrollment' => 'recREP0000000076B' ) );
	ck( 'site: School B\'s member\'s withdrawal moves School B\'s enrollment alone, saved in the sentence for an enrollment with no tutor on the record', array( flash_outcome(), site_field( 912, 'state' ), site_moves(), site_history( 'recREP0000000076B' )[0][0] ?? null ), array( 'status-withdrawn-no-tutor', 'dropped_out', array( array( 'recREP0000000076B', 'enrolled', 'dropped_out', 3 ) ), 'enrollment_moved' ) );
	ck( 'site: School A\'s enrollment, its history, School A\'s rows and both rosters are untouched', array( serialize( $GLOBALS['pmeta'][911] ) === $a_then, site_history( 'recSTU0000000076S' ), site_rows( $inst_a ), site_roster_bytes() === $roster_then ), array( true, array(), array(), true ) );
	ck( 'site: School B\'s row names School B\'s enrollment', array( count( site_rows( $inst_b ) ), site_rows( $inst_b )[0]['subject'] ?? null, site_rows( $inst_b )[0]['institution'] ?? null ), array( 1, 'recREP0000000076B', $inst_b ) );

	site_shared_world();
	site_press( 2, 'recSTU0000000076S', 'withdrawn', $withdrew );
	ck( 'site: School A\'s member posting the shared Students ID is refused, and neither enrollment moves', array( flash_outcome(), site_untouched( 912, 'enrolled' ), site_field( 911, 'state' ) ), array( 'status-refused', true, 'graduated' ) );

	// --- The order, and what the change does not touch ---

	$site_src     = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php' );
	$site_handler = (string) method_body( $site_src, 'handle_change' );
	$site_change  = (string) method_body( $site_src, 'change_on_site' );
	ck( 'site: the reason and the drawn state are read before the claim, compared with the claimed enrollment after it and before the change', array(
		before( $site_handler, 'posted_text( self::FIELD_REASON )', 'WPCPM_Institution_Roster::claim' ),
		before( $site_handler, 'posted_text( self::FIELD_DRAWN )', 'WPCPM_Institution_Roster::claim' ),
		before( $site_handler, 'WPCPM_Institution_Roster::claim', '$drawn !== $enrollment[\'state\']' ),
		before( $site_handler, '$drawn !== $enrollment[\'state\']', 'self::change_on_site(' ),
		before( $site_handler, 'posted_text( self::FIELD_DRAWN_KEY )', 'WPCPM_Institution_Roster::claim' ),
		before( $site_handler, 'self::OUT_ALREADY', '$drawn_key !== $enrollment[\'key\']' ),
		before( $site_handler, '$drawn_key !== $enrollment[\'key\']', 'self::change_on_site(' ),
	), array( true, true, true, true, true, true, true ) );
	// The store on this branch does not read it yet: the source is what shows the move is handed what the page drew.
	ck( 'site: the move is handed the drawn state as the state it moves from', 1 === preg_match( '/WPCPM_Enrollment_States::move\((?:(?!\);).)*\'from\'\s*=>\s*\$drawn\b/s', $site_change ), true );
	ck( 'site: the change asks no Airtable client, writes no roster row and no person', array( has( $site_change, 'WPCPM_Airtable' ), has( $site_change, 'update_records' ), has( $site_change, 'WPCPM_Roster_Index' ), has( $site_change, 'WPCPM_People::' ) ), array( false, false, false, false ) );

	printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
	exit( $fail ? 1 : 0 );
}

echo "=== Graduation is off unless a filter offers it ===\n";

reset_world();

$states = WPCPM_Institution_Students::states();

// The default is the switch turned off: a school records a student as dropped out, and
// Administrators record graduations in the program records.
ck( 'by default the list holds dropped out alone', $states, array( 'withdrawn' => 'Dropped out' ) );
ck( 'so Graduate is not a value a school can write', in_array( 'Graduate', $states, true ), false );
// Nothing else about graduating is taken away, so offering it again is the filter and no more.
ck( 'the graduate label is kept for the day it is offered again', array_keys( WPCPM_Institution_Students::labels() ), array( 'graduated', 'withdrawn' ) );
ck( 'and so is its audit kind', array_keys( WPCPM_Institution_Students::kinds() ), array( 'graduated', 'withdrawn' ) );

$html = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

ck( 'a member sees one control', substr_count( $html, '<form' ), 1 );
ck( 'the dropped out button', has( $html, 'Mark as dropped out' ), true );
ck( 'and not the graduate button', has( $html, 'Mark as graduated' ), false );
ck( 'no graduate nonce is minted', has( $html, 'nonce-wpcpm_change_student_status_' . $student . '_graduated' ), false );
// The card says what is on it: one control, not the two it holds when graduating is offered.
ck( 'the card speaks of one control', has( $html, 'This one is yours to record' ), true );
ck( 'and not of two', has( $html, 'These two' ), false );
ck( 'a program manager is not offered it either', has( draw( 1, $student, array() ), 'Mark as graduated' ), false );

$ended = press( 2, $student, 'graduated' );

// A page drawn before graduating was switched off still posts the state. Guard 1 meets it as it
// meets any change this screen does not make, and says why in a sentence of its own.
ck( 'a posted graduation is refused as switched off', flash_outcome(), 'status-graduation-off' );
ck( 'before anything reaches the network', $GLOBALS['http'], array() );
ck( 'and nothing is written', $GLOBALS['writes'], array() );
ck( 'and no audit row is filed', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );
ck( 'and it redirected rather than dying', has( $ended, 'redirect:' ), true );
ck( 'check() refuses it too', WPCPM_Institution_Students::check( 'graduated', 'In Sensei' )['write'], false );

// The sentence, printed on the card the press came from. The reader has drawn no card yet in
// this run: `WPCPM_Flash::take()` keeps its first answer for the rest of a request, so a reader
// who had drawn one earlier would read their empty channel again.
$GLOBALS['users'][5]   = new WP_User( 5, 'A Registrar', 'registrar@example.test' );
$GLOBALS['members'][5] = array( $inst_a );
press( 5, $student, 'graduated' );
ck( 'and the card says graduating is switched off, in so many words',
    has( draw( 5, $student, array() ), '<p class="wpcpm-institution__status-message wpcpm-institution__status-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Nothing was changed: marking a student as graduated is switched off on this screen for now. Administrators record graduations in the program records.</p>' ), true );
// A school reads "the program records" everywhere else on this screen, and the base's own name is
// for the people who work in it. The sentence and the three docblocks that explain the switch say so.
ck( 'and the sentence does not name the base', has( draw( 5, $student, array() ), 'record graduations in Airtable' ), false );

$switch_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php' );
ck( 'the sentence and the three docblocks that explain the switch say the program records',
    substr_count( $switch_source, 'Administrators record graduations in the program records' ), 4 );
ck( 'and none of the four names the base', substr_count( $switch_source, 'record graduations in Airtable' ), 0 );
ck( 'nor says program managers record them', substr_count( $switch_source, 'program managers record graduations' ), 0 );

press( 2, $student, 'paused' );
ck( 'any other state this screen does not make keeps the general refusal', flash_outcome(), 'status-unknown' );

reset_world( 'In Sensei' );
press( 2, $student, 'withdrawn' );

ck( 'dropping a student out still writes', flash_outcome(), 'status-withdrawn' );
ck( 'one cell, Dropped out', $GLOBALS['writes'][0]['fields'] ?? array(), array( 'Status' => 'Dropped out' ) );
ck( 'under its own audit kind', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['kind'] ?? '', WPCPM_Institution_Students::KIND_WITHDRAWN );

reset_world( 'In Sensei' );
WPCPM_Roster_Index::update( $inst_a, $student, array( 'status' => 'Graduate' ) );
$graduate_card = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

// A student the program has graduated reads as before graduating was switched off: no control,
// and the placement already recorded as finished, never "not on the program right now".
ck( 'a graduate\'s card draws no control', has( $graduate_card, '<form' ), false );
ck( 'and says the placement is already recorded as finished, quoting the records',
    has( $graduate_card, '<p class="wpcpm-ui-intro">This placement is already recorded as finished, so there is nothing to record here. An Administrator changes it in the program records. They say: Graduated.</p>' ), true );
ck( 'in the words the roster prints a graduate in, and not the raw status',
    has( $graduate_card, 'They say: Graduate.' ), false );
ck( 'and not that the student is off the program', has( $graduate_card, 'not on the program right now' ), false );

ck( 'graduation_offered() answers no by default', WPCPM_Institution_Students::graduation_offered(), false );

// Every block below runs with graduating offered, so each Graduate check pins the flow as it
// will be the day the filter, or a later default, turns it back on.
add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );

ck( 'the filter offers it', WPCPM_Institution_Students::graduation_offered(), true );

reset_world( 'In Sensei' );
ck( 'and the card speaks of both controls again', has( draw( 2, $student, array( 'name' => 'Anna Nowak' ) ), 'These two are yours to record' ), true );

// The reading does not depend on the switch: the same card, byte for byte, either way.
reset_world( 'In Sensei' );
WPCPM_Roster_Index::update( $inst_a, $student, array( 'status' => 'Graduate' ) );
ck( 'a graduate\'s card is the same card with graduating offered', draw( 2, $student, array( 'name' => 'Anna Nowak' ) ), $graduate_card );

// And the general refusal is still the one a state this screen does not make gets, printed for a
// reader who has drawn no card yet, for the reason given above.
reset_world( 'In Sensei' );
$GLOBALS['users'][6]   = new WP_User( 6, 'A Dean', 'dean@example.test' );
$GLOBALS['members'][6] = array( $inst_a );
press( 6, $student, 'paused' );
ck( 'with graduating offered, a posted unknown state gets the general refusal', flash_outcome(), 'status-unknown' );
ck( 'and the card prints the general sentence',
    has( draw( 6, $student, array() ), 'Nothing was changed: that is not a change this screen makes. Graduated and dropped out are the two it records;' ), true );

echo "\n=== Guard 1: two states, and the two are the whole list ===\n";

reset_world();

$states = WPCPM_Institution_Students::states();

// The map IS the list. A third entry here is a third button and a third branch, so it is worth a
// failing assertion rather than a code review somebody might not get to.
ck( 'exactly two states are offered', count( $states ), 2 );
ck( 'graduated writes the base\'s own Graduate', $states['graduated'], 'Graduate' );
ck( 'withdrawn writes the base\'s own Dropped out', $states['withdrawn'], 'Dropped out' );

// Both are tracked statuses since decision 21, so their absence is a decision about who gets to
// make the call and not a leftover from the first design's role-loss reasoning.
ck( 'Paused is not a state a school may set', in_array( 'Paused', $states, true ), false );
ck( 'Pending graduation is not one either', in_array( 'Pending graduation', $states, true ), false );

ck( 'every state has a label', array_keys( WPCPM_Institution_Students::labels() ), array_keys( $states ) );
ck( 'and an audit kind', array_keys( WPCPM_Institution_Students::kinds() ), array_keys( $states ) );

// The column is read through the map the syncs read, so renaming it in the base is one edit.
ck( 'the column written is the Students table\'s Status', WPCPM_Institution_Students::column(), 'Status' );

$ended = press( 2, $student, 'paused' );

ck( 'pressing a hand-made Paused writes nothing', $GLOBALS['writes'], array() );
// Guard 1 runs before `claim()`, so a forged state cannot be used to make this site fetch.
ck( 'and costs no Airtable request at all', $GLOBALS['http'], array() );
ck( 'and says so', flash_outcome(), 'status-unknown' );
ck( 'and it redirected rather than dying', has( $ended, 'redirect:' ), true );

press( 2, $student, 'pending_graduation' );
ck( 'a hand-made Pending graduation is refused the same way', flash_outcome(), 'status-unknown' );
ck( 'and reaches no network either', $GLOBALS['http'], array() );

press( 2, $student, '' );
ck( 'an empty state is refused', flash_outcome(), 'status-unknown' );

echo "\n=== Guard 2: the row is read live, and has to agree ===\n";

reset_world( 'In Sensei' );
press( 2, $student, 'graduated' );

ck( 'a current student graduates', flash_outcome(), 'status-graduated' );
ck( 'one write, and one only', count( $GLOBALS['writes'] ), 1 );
// One authority per field: the Students Reports row carries a Status of its own and automation
// wflUYImI8OEvVuc4R is what carries this value across to it.
ck( 'to the Students table and nothing else', tables_written(), array( 'tblSTUDENTS' ) );
ck( 'nothing reached the reports table', writes_to( 'tblREPORTS' ), array() );
ck( 'one cell, named by the base\'s own column', $GLOBALS['writes'][0]['fields'], array( 'Status' => 'Graduate' ) );
ck( 'on the record the claim proved', $GLOBALS['writes'][0]['id'], $student );

reset_world( 'In Sensei' );
press( 2, $student, 'withdrawn' );

ck( 'a current student can be dropped out', flash_outcome(), 'status-withdrawn' );
ck( 'and that write is Dropped out', $GLOBALS['writes'][0]['fields'], array( 'Status' => 'Dropped out' ) );

// The record written is the claim's, never the form's. The claim is the only step that read the
// row live and decided on the link it carries, so its ID is the only one this request holds an
// authorization for.
reset_world( 'In Sensei' );
set_live( 'In Sensei', null, $other );
press( 2, $student, 'graduated' );

ck( 'the write names the record the claim returned, not the one posted', $GLOBALS['writes'][0]['id'], $other );

reset_world( 'Graduate' );
press( 2, $student, 'graduated' );

// promote()'s order: the target is tested first, so a row that already says Graduate is left
// alone rather than falling through and being told it is not on the program.
ck( 'a row that already says Graduate is left unchanged', flash_outcome(), WPCPM_Institution_Students::OUT_ALREADY );
ck( 'and nothing is written', $GLOBALS['writes'], array() );
ck( 'the claim still happened, because only a live read can say so', count( $GLOBALS['http'] ), 1 );

reset_world( 'Graduate' );
press( 2, $student, 'withdrawn' );

// There is no un-graduate on a school's screen, and this is the same rule read from the other
// end: a finished status is not a tracked active one, so nothing moves off it here.
ck( 'a graduate cannot then be dropped out from this screen', flash_outcome(), WPCPM_Institution_Students::OUT_UNTRACKED );
ck( 'and the refusal carries what the row says', flash_detail(), 'Graduate' );
ck( 'and nothing is written', $GLOBALS['writes'], array() );
// The flash keeps the status as the records spell it, which is what the decision was made on;
// only the sentence a school reads after the press is in the roster's words. A reader of their
// own for each, because `WPCPM_Flash::take()` keeps its first answer for the rest of a request.
reset_world( 'Graduate' );
$GLOBALS['users'][7]   = new WP_User( 7, 'A Bursar', 'bursar@example.test' );
$GLOBALS['members'][7] = array( $inst_a );
press( 7, $student, 'withdrawn' );
ck( 'the sentence after that press quotes it as the roster prints it', has( draw( 7, $student, array( 'name' => 'Anna Nowak' ) ), 'They say: Graduated.' ), true );

reset_world( 'Not moving forward' );
press( 2, $student, 'graduated' );

ck( 'a row that is not on the program is refused', flash_outcome(), WPCPM_Institution_Students::OUT_UNTRACKED );
ck( 'naming what the row says', flash_detail(), 'Not moving forward' );
reset_world( 'Not moving forward' );
$GLOBALS['users'][8]   = new WP_User( 8, 'A Provost', 'provost@example.test' );
$GLOBALS['members'][8] = array( $inst_a );
press( 8, $student, 'graduated' );
ck( 'and the sentence after the press says Not continuing, the roster\'s word for it', has( draw( 8, $student, array( 'name' => 'Anna Nowak' ) ), 'They say: Not continuing.' ), true );

reset_world( '' );
press( 2, $student, 'graduated' );

ck( 'a row with no status at all is refused too', flash_outcome(), WPCPM_Institution_Students::OUT_UNTRACKED );
ck( 'and there is nothing to quote', flash_detail(), '' );

// **The re-read is the point.** The roster index still says In Sensei, because reset_world()
// always writes that; the base says otherwise, and the base is what decides.
reset_world( 'Not moving forward' );
ck( 'the index the button was drawn from still says In Sensei',
    WPCPM_Roster_Index::rows( $inst_a )[ $student ]['status'], 'In Sensei' );
press( 2, $student, 'graduated' );
ck( 'and the live row is what refuses, not the cache', flash_outcome(), WPCPM_Institution_Students::OUT_UNTRACKED );

// A single select can come back as a choice object rather than a string.
reset_world( 'In Sensei' );
$GLOBALS['live_rows'][ $student ]['fields']['Status'] = array( 'name' => 'Graduate' );
press( 2, $student, 'graduated' );
ck( 'a status read as a choice object is still read', flash_outcome(), WPCPM_Institution_Students::OUT_ALREADY );

echo "\n=== Guard 2: a Paused row refuses, by name ===\n";

reset_world( 'Paused' );
press( 2, $student, 'graduated' );

ck( 'a paused student cannot be graduated', flash_outcome(), WPCPM_Institution_Students::OUT_PAUSED );
ck( 'and nothing is written', $GLOBALS['writes'], array() );

$paused = WPCPM_Institution_Students::messages()[ WPCPM_Institution_Students::OUT_PAUSED ][1];
$reason = 'The program records say this student is paused, so this page cannot record a change for them: they would be emailed while the rest of their records went on saying paused. Ask your contact at the program to take them off pause first.';

// The reason is the school's to read and the view's name is not: the Administrator who has to
// find the view in the base reads it in the class docblock, which keeps its ID.
ck( 'the refusal is the sentence a school can act on', $paused, 'Nothing was changed. ' . $reason );
ck( 'it names no view, and no automation', array( has( $paused, 'viw' ), has( $paused, 'view' ), has( $paused, 'automation' ) ), array( false, false, false ) );
ck( 'nor the program contact the old sentence sent them to', has( $paused, 'program contact' ), false );
ck( 'and the view\'s constant goes with the last sentence that read it', defined( 'WPCPM_Institution_Students::MIRROR_VIEW' ), false );
$students_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php' );
ck( 'while the class docblock still holds the view\'s ID, once', substr_count( $students_source, 'viwzSJspvACLnhXom' ), 1 );
ck( 'and it says the student would be emailed anyway', has( $paused, 'emailed' ), true );
ck( 'and it says what to ask for', has( $paused, 'off pause' ), true );

reset_world( 'Paused' );
press( 2, $student, 'withdrawn' );
ck( 'a paused student cannot be dropped out either', flash_outcome(), WPCPM_Institution_Students::OUT_PAUSED );

// The paused test runs before the tracked-status test on purpose. A site whose saved
// student_statuses predates WPCPM_Settings::maybe_upgrade() has no Paused in it, and a paused row
// there must still be told it is paused rather than told to go and ask about something else.
$GLOBALS['active'] = array( 'In Sensei', 'In Sensei 50h', 'Developer Track' );
ck( 'Paused refuses by name even when the settings have lost it',
    WPCPM_Institution_Students::check( 'graduated', 'Paused' )['outcome'], WPCPM_Institution_Students::OUT_PAUSED );

// And the tracked list is genuinely read, rather than a second copy of the shipped default.
$GLOBALS['active'] = array( 'Research Track' );
ck( 'a status the settings call active can be graduated',
    WPCPM_Institution_Students::check( 'graduated', 'Research Track' )['write'], true );
ck( 'and one they no longer call active cannot',
    WPCPM_Institution_Students::check( 'graduated', 'In Sensei' )['write'], false );

$GLOBALS['active'] = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' );

// check() answers a state it does not know rather than throwing, because it is public and the
// renderer walks states() through it.
ck( 'check() refuses a state that is not on the list',
    WPCPM_Institution_Students::check( 'expelled', 'In Sensei' )['write'], false );

echo "\n=== Guard 3: the confirm names the mail ===\n";

$confirm = WPCPM_Institution_Students::confirm( 'graduated', 'Anna Nowak' );

ck( 'the confirm names the student', has( $confirm, 'Anna Nowak' ), true );
ck( 'and says an email is going out', has( $confirm, 'email' ), true );
ck( 'and names it as the certificate notice', has( $confirm, 'certificate notice' ), true );
ck( 'and says it cannot be recalled', has( $confirm, 'cannot be recalled' ), true );
ck( 'and says the change is logged under your name', has( $confirm, 'logged under your name' ), true );
// There is no un-graduate control, so the dialog says where the way back is rather than leaving
// somebody hunting the card for one.
ck( 'and says an Administrator is the way back', has( $confirm, 'an Administrator changes it back' ), true );

$dropped = WPCPM_Institution_Students::confirm( 'withdrawn', 'Anna Nowak' );

ck( 'the dropped-out confirm names the student too', has( $dropped, 'Anna Nowak' ), true );
ck( 'and names its own mail', has( $dropped, 'email' ), true );
ck( 'and says it cannot be recalled', has( $dropped, 'cannot be recalled' ), true );

// No pronoun is guessed: the program's records hold none, and a dialog that picked one would be
// wrong about somebody on every roster.
ck( 'no pronoun is invented', has( $confirm, ' her ' ) || has( $confirm, ' him ' ), false );

ck( 'a state that is not offered has no dialog', WPCPM_Institution_Students::confirm( 'paused', 'Anna Nowak' ), '' );
ck( 'and a nameless student is still named something',
    has( WPCPM_Institution_Students::confirm( 'graduated', '' ), 'this student' ), true );

echo "\n=== The card ===\n";

reset_world( 'In Sensei' );
$html = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

ck( 'a member sees both controls', substr_count( $html, '<form' ), 2 );
ck( 'the graduate button is there', has( $html, 'Mark as graduated' ), true );
ck( 'and the dropped out button', has( $html, 'Mark as dropped out' ), true );
ck( 'each carries its confirm', substr_count( $html, 'data-wpcpm-confirm="' ), 2 );
ck( 'and the confirm on the card names the student', has( $html, 'Anna Nowak' ), true );
// The nonce is keyed to the record and the state together, so a token for graduating somebody is
// not a token for dropping them out.
ck( 'the graduate nonce names the record and the state', has( $html, 'nonce-wpcpm_change_student_status_' . $student . '_graduated' ), true );
ck( 'and the withdraw nonce names its own', has( $html, 'nonce-wpcpm_change_student_status_' . $student . '_withdrawn' ), true );
ck( 'the card says nothing here undoes it', has( $html, 'Nothing on this screen puts it back' ), true );

// Open question 4 in as many words: an institution cannot graduate a paused student, and the
// roster says so on the row rather than failing silently after a press.
reset_world( 'In Sensei' );
WPCPM_Roster_Index::update( $inst_a, $student, array( 'status' => 'Paused' ) );
$html = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

ck( 'a paused row draws no control at all', has( $html, '<form' ), false );
ck( 'and says so before anybody presses anything', has( $html, 'paused' ), true );
ck( 'in the same words as the refusal after a press', has( $html, $reason ), true );
ck( 'without the view\'s name', has( $html, 'viw' ), false );

reset_world( 'In Sensei' );
WPCPM_Roster_Index::update( $inst_a, $student, array( 'status' => 'Graduate' ) );
$html = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

ck( 'a finished row draws no control', has( $html, '<form' ), false );
ck( 'and says the placement is already recorded as finished', has( $html, 'already recorded as finished' ), true );
ck( 'and quotes what the records say, in the roster\'s words', has( $html, 'They say: Graduated.' ), true );
ck( 'and says who changes it', has( $html, 'An Administrator changes it' ), true );

reset_world( 'In Sensei' );
WPCPM_Roster_Index::update( $inst_a, $student, array( 'status' => 'Not moving forward' ) );
$html = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

ck( 'a row that is not on the program draws no control', has( $html, '<form' ), false );
ck( 'and quotes what the records say, in the roster\'s words', has( $html, 'They say: Not continuing.' ), true );
ck( 'never the raw status', has( $html, 'Not moving forward' ), false );

reset_world( 'In Sensei' );

// The first call pattern: a refused reader is shown the card they came from, never a disabled
// control telling them what they may not do.
ck( 'a member of another institution sees nothing at all', draw( 3, $student, array() ), '' );
ck( 'and neither does a stranger', draw( 10, $student, array() ), '' );
ck( 'a record the site has never seen draws nothing', draw( 2, rid( 'GHOST' ), array() ), '' );
ck( 'and neither does a pasted string', draw( 2, 'not-a-record', array() ), '' );

// A manager acting through the switcher gets the same controls: the manager ground is first on
// every row of the policy's map, and this is a manager's screen too.
ck( 'a program manager sees the controls', substr_count( draw( 1, $student, array() ), '<form' ), 2 );

// The name falls back to the roster row rather than to a record ID, because a dialog that asked
// "Mark recSTUDENT0000000 as graduated?" is a dialog nobody can answer.
ck( 'with no name in the context the roster row supplies one',
    has( draw( 2, $student, array() ), 'Mark Anna Nowak as graduated?' ), true );

echo "\n=== The fence ===\n";

reset_world( 'In Sensei' );
press( 3, $student, 'graduated' );

ck( 'a member of another institution gets the one refusal', flash_outcome(), 'status-refused' );
ck( 'and nothing is written', $GLOBALS['writes'], array() );
// The cheap decision refuses first, so a stranger cannot make this site fetch from Airtable.
ck( 'and no HTTP happened at all', $GLOBALS['http'], array() );

$refusal = WPCPM_Institution_Students::messages()['status-refused'][1];
ck( 'the refusal is the module\'s one refusal, byte for byte',
    $refusal, WPCPM_Institution_Policy::refusal()->get_error_message() );

// Institutions release 1 (Review Focus 4): a tutor of the student's own, settled institution posts the
// change with a valid nonce (the stub grants it) and the other state a representative may press.
foreach ( array( 'graduated', 'withdrawn' ) as $state ) {
	reset_world( 'In Sensei' );
	$GLOBALS['users'][20]   = new WP_User( 20, 'A Tutor', 'tutor@example.test' );
	$GLOBALS['members'][20] = array( $inst_a );
	$GLOBALS['levels']      = array( 20 => 'tutor' );
	$snapshot               = serialize( array( $GLOBALS['opts'], $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['umeta'][10] ) );
	press( 20, $student, $state );
	ck( "a tutor of the student's own institution posting $state gets the one refusal", flash_outcome(), 'status-refused' );
	ck( 'and nothing was fetched, written, stored, logged or invalidated', array( $GLOBALS['http'], $GLOBALS['writes'], $GLOBALS['forgot'], serialize( array( $GLOBALS['opts'], $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['umeta'][10] ) ) === $snapshot, WPCPM_Institution_Audit::entries_for( $inst_a ) ), array( array(), array(), array(), true, array() ) );
}
unset( $GLOBALS['umeta'][20] );
ck( 'a tutor is drawn no graduation control on the student\'s page, and a representative of the same school is', array( draw( 20, $student, array() ), 0 < substr_count( draw( 2, $student, array() ), '<form' ) ), array( '', true ) );
$GLOBALS['levels'] = array();

reset_world( 'In Sensei' );
$GLOBALS['live_rows'][ $student ] = new WP_Error( 'wpcpm_airtable_http', 'The base could not be reached.' );
press( 2, $student, 'graduated' );

// "That record is not on your roster" because Airtable timed out sends somebody looking for a
// permissions fault that does not exist.
ck( 'a base that could not be read says so, and does not accuse the reader', flash_outcome(), 'status-unreadable' );
ck( 'and writes nothing', $GLOBALS['writes'], array() );

// A live row that has lost its institution link is a manager-ground pass with nowhere to file
// the audit row, and this change mails a student: it does not happen at all.
reset_world( 'In Sensei' );
set_live( 'In Sensei', '' );
press( 1, $student, 'graduated' );

ck( 'a row with no institution refuses even for a manager', flash_outcome(), 'status-unfiled' );
ck( 'and writes nothing', $GLOBALS['writes'], array() );
ck( 'and logs nothing', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );

echo "\n=== The order, read off the source ===\n";

$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php' );
$body   = method_body( $source, 'handle_change' );

ck( 'handle_change() was found', is_string( $body ), true );
// `claim()` makes an HTTP request on this site's Airtable credentials.
ck( 'the nonce is checked before claim()', before( $body, 'check_admin_referer', 'WPCPM_Institution_Roster::claim' ), true );

// **Which nonce, not only that there is one.** The header and `render_button()` both promise
// that a token for graduating somebody is not a token for dropping them out, nor a token for
// anybody else: the key carries the record and the state. Reading only `check_admin_referer`'s
// presence left that unpinned, and a reviewer proved it by shortening the key to the bare
// action and watching every check still pass.
$GLOBALS['referer'] = array();
press( 2, $student, 'graduated' );
ck( 'the nonce names the student and the state', $GLOBALS['referer'], array( WPCPM_Institution_Students::ACTION_CHANGE . '_' . $student . '_graduated' ) );

$GLOBALS['referer'] = array();
press( 2, $student, 'withdrawn' );
ck( 'and a different state is a different token', $GLOBALS['referer'], array( WPCPM_Institution_Students::ACTION_CHANGE . '_' . $student . '_withdrawn' ) );
ck( 'guard 1 runs before claim() too', before( $body, 'isset( $states[ $state ] )', 'WPCPM_Institution_Roster::claim' ), true );
ck( 'the claim comes before the write', before( $body, 'WPCPM_Institution_Roster::claim', 'update_records' ), true );
ck( 'and guard 2 comes before the write', before( $body, 'self::check(', 'update_records' ), true );
// The row records what landed rather than what was attempted, which is why it is written after
// the base has answered and not before the request.
ck( 'the audit row records what landed', before( $body, 'update_records', 'self::log(' ), true );
// The last word in the method is the outcome, so nothing can report a saved change on a path
// that never tried to write the row saying who saved it.
ck( 'and nothing reports an outcome before the log has been tried', strrpos( $body, 'self::bounce(' ) > strpos( $body, 'self::log(' ), true );

echo "\n=== The audit row ===\n";

reset_world( 'In Sensei' );
press( 2, $student, 'graduated' );

$entries = WPCPM_Institution_Audit::entries_for( $inst_a );

ck( 'one row, and one only', count( $entries ), 1 );
ck( 'filed under the institution the decision named', $entries[0]['institution'], $inst_a );
ck( 'about the Students record that was written', $entries[0]['subject'], $student );
ck( 'naming the person who pressed it', $entries[0]['actor'], 2 );
ck( 'on the member ground', $entries[0]['ground'], WPCPM_Institution_Audit::GROUND_MEMBER );
// The decision that allowed this was made against a row read live, and the log says so: "who was
// allowed to, and on what basis" is the question this log exists to answer.
ck( 'against live evidence', $entries[0]['evidence'], WPCPM_Institution_Audit::EVIDENCE_LIVE );
ck( 'under its own kind', $entries[0]['kind'], WPCPM_Institution_Students::KIND_GRADUATED );
ck( 'saying both values', $entries[0]['message'], 'Status: In Sensei to Graduate.' );
ck( 'and carrying them as facts', $entries[0]['data']['from'] . ' -> ' . $entries[0]['data']['to'], 'In Sensei -> Graduate' );
ck( 'and the column it wrote', $entries[0]['data']['field'], 'Status' );

reset_world( 'In Sensei' );
press( 2, $student, 'withdrawn' );
ck( 'dropping out is its own kind', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['kind'], WPCPM_Institution_Students::KIND_WITHDRAWN );

reset_world( 'In Sensei' );
press( 1, $student, 'graduated' );
// The manager ground is first on every row of the policy's map, so a manager who is also a member
// is logged as a manager: that is what the audit log needs to read.
ck( 'a manager\'s press is logged as a manager\'s', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['ground'], WPCPM_Institution_Audit::GROUND_MANAGER );

reset_world( 'In Sensei' );
$GLOBALS['no_insert'] = true;
press( 2, $student, 'graduated' );

// The change is in the base and the student has already been emailed. "Saved." over a change
// nobody can be held to is the sentence the log exists to prevent.
ck( 'a log that would not insert is said out loud', flash_outcome(), 'status-unlogged' );
ck( 'and the write still happened, because it did', count( $GLOBALS['writes'] ), 1 );

echo "\n=== Airtable refusing the write ===\n";

reset_world( 'In Sensei' );
$GLOBALS['refuse'] = array( 'tblSTUDENTS' );
press( 2, $student, 'graduated' );

ck( 'a refused write says so', flash_outcome(), 'status-airtable' );
// A row saying the site wrote a value it did not write is a false one.
ck( 'and nothing is logged', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );
ck( 'and the roster is not moved on', WPCPM_Roster_Index::rows( $inst_a )[ $student ]['status'], 'In Sensei' );

echo "\n=== The caches ===\n";

reset_world( 'In Sensei' );
press( 2, $student, 'graduated' );

// The roster index is the Students table as the last sync read it, and it is what every
// institution-side surface counts and prints: without this the row stays under "current
// students" until tomorrow's sync.
ck( 'the school\'s own roster shows the change now', WPCPM_Roster_Index::rows( $inst_a )[ $student ]['status'], 'Graduate' );
ck( 'the Student Report Card cache is dropped for the report row', $GLOBALS['forgot'], array( $report ) );
ck( 'and the read time is left where it was', WPCPM_Roster_Index::read( $inst_a )['read'], 1756000000 );

reset_world( 'In Sensei' );
$GLOBALS['live_rows'][ $student ]['fields']['Status'] = 'Paused';
press( 2, $student, 'graduated' );

ck( 'a refused press invalidates nothing', $GLOBALS['forgot'], array() );
ck( 'and leaves the roster where it was', WPCPM_Roster_Index::rows( $inst_a )[ $student ]['status'], 'In Sensei' );

echo "\n=== What the outcomes say ===\n";

$messages = WPCPM_Institution_Students::messages();
$notes    = WPCPM_Institution_Students::notes();

foreach ( array( WPCPM_Institution_Students::OUT_ALREADY, WPCPM_Institution_Students::OUT_PAUSED, WPCPM_Institution_Students::OUT_UNTRACKED, 'status-program' ) as $outcome ) {
	// Two vocabularies, one key set: an outcome with a message and no note is a card that draws
	// no button and gives no reason, which is the silent failure open question 4 rules out.
	ck( "the outcome $outcome has a message", isset( $messages[ $outcome ] ), true );
	ck( "and a sentence for the card", isset( $notes[ $outcome ] ), true );
}

foreach ( array_keys( $states ) as $state ) {
	ck( "a press that lands on $state has its own sentence", isset( $messages[ 'status-' . $state ] ), true );
}

ck( 'the graduate message says the certificate notice is on its way',
    has( $messages['status-graduated'][1], 'certificate notice' ), true );
ck( 'and that it cannot be recalled from here', has( $messages['status-graduated'][1], 'cannot be recalled from here' ), true );
ck( 'and who changes it back', has( $messages['status-graduated'][1], 'An Administrator changes it' ), true );
ck( 'the dropped out message says a notice went out', has( $messages['status-withdrawn'][1], 'their own notice' ), true );

// The outcome slugs go through sanitize_key() on the way back out of the flash, so one that did
// not survive it would print no sentence at all - a redirect in silence is the one failure a
// person at the screen cannot report.
$survives = true;
foreach ( array_keys( $messages ) as $outcome ) {
	if ( sanitize_key( $outcome ) !== $outcome ) { $survives = false; }
}
ck( 'every outcome slug survives sanitize_key()', $survives, true );

reset_world( 'In Sensei' );
press( 4, $student, 'graduated' );
$html = draw( 4, $student, array( 'name' => 'Anna Nowak' ) );

ck( 'the outcome prints on the card it happened to', has( $html, 'recorded as graduated' ), true );

$GLOBALS['uid'] = 4;
ck( 'and the flash is cleared by printing it', flash(), null );

echo "\n=== Finishing this placement on the parts (Institution Dashboard, Task 16) ===\n";


/**
 * What each drawn form posts: its method and address, then every hidden input and named control as `name=value`, sorted,
 * and the browser question its submit asks. Keyed by the state the form posts, so two branches compare form by form.
 *
 * @param string $html Drawn markup.
 * @return array
 */
function posted_forms( $html ) {
	$forms = array();
	preg_match_all( '#<form\b([^>]*)>(.*?)</form>#s', (string) $html, $found, PREG_SET_ORDER );
	foreach ( $found as $form ) {
		preg_match( '/\smethod="([^"]*)"/', $form[1], $method );
		preg_match( '/\saction="([^"]*)"/', $form[1], $action );
		preg_match_all( '#<(?:input|button)\b[^>]*\bname="([^"]*)"[^>]*\bvalue="([^"]*)"#', $form[2], $pairs, PREG_SET_ORDER );
		$fields = array();
		foreach ( $pairs as $pair ) {
			$fields[] = $pair[1] . '=' . $pair[2];
		}
		sort( $fields );
		preg_match( '/data-wpcpm-confirm="([^"]*)"/', $form[2], $confirm );
		preg_match( '/name="state" value="([^"]*)"/', $form[2], $state );
		$forms[ $state[1] ?? count( $forms ) ] = array(
			'method'  => $method[1] ?? '',
			'action'  => $action[1] ?? '',
			'fields'  => $fields,
			'confirm' => $confirm[1] ?? '',
			'busy'    => 1 === preg_match( '/\sdata-wpcpm-once\b/', $form[1] ) && false !== strpos( $form[1], 'data-wpcpm-busy="Saving..."' ),
		);
	}
	ksort( $forms );
	return $forms;
}

/**
 * The card as one reader, in each case the suite pins: both controls, graduating switched off, a paused row, a graduate, and
 * the outcome of a press. Each case starts from a reset world; the filter that offers graduating is put back as it was.
 *
 * @return string[] Drawn markup, by case.
 */
function status_cases() {
	global $student;
	$offer = $GLOBALS['filters']['wpcpm_institution_graduation_offered'] ?? null;
	$cases = array();

	reset_world( 'In Sensei' );
	$GLOBALS['filters']['wpcpm_institution_graduation_offered'] = array( '__return_true' );
	$cases['both'] = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

	reset_world( 'In Sensei' );
	unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
	$cases['graduation off'] = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

	reset_world( 'In Sensei' );
	WPCPM_Roster_Index::update( $GLOBALS['inst_a'], $student, array( 'status' => 'Paused' ) );
	$cases['paused'] = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

	reset_world( 'In Sensei' );
	WPCPM_Roster_Index::update( $GLOBALS['inst_a'], $student, array( 'status' => 'Graduate' ) );
	$cases['graduate'] = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );

	// The outcome of a press, for a reader who has drawn no card in this run (`WPCPM_Flash::take()` keeps its first answer):
	// the same reader every time, so each later run reads that first answer again.
	reset_world( 'In Sensei' );
	$GLOBALS['users'][7]   = new WP_User( 7, 'A Clerk', 'clerk@example.test' );
	$GLOBALS['members'][7] = array( $GLOBALS['inst_a'] );
	press( 7, $student, 'withdrawn' );
	$cases['after a press'] = draw( 7, $student, array( 'name' => 'Anna Nowak' ) );

	if ( null === $offer ) {
		unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
	} else {
		$GLOBALS['filters']['wpcpm_institution_graduation_offered'] = $offer;
	}

	return $cases;
}

// What the old card posted and said, read from the class at db850661 (the last commit that drew it) before it was
// deleted (Task 23): a digest of each case's posted forms, the outcome's sentence after a press, and for each reader a
// digest of the forms drawn (the empty drawing's for a reader drawn nothing). The parts are held to them.
$old_both     = '49f5fd70ef4e1b40c6f940ca5d1881b3';
$old_off      = 'c61c7f27ea63d7c61da172f0a5e9f4ba';
$old_none     = '40cd750bba9870f18aada2478b24840a';
$old_said     = 'Nothing was changed: this student is not on the program right now, so how their placement ended is an Administrator&#039;s to record. They say: Graduated.';
$old_readers  = array(
	1  => array( false, $old_both ),
	2  => array( false, $old_both ),
	3  => array( true, $old_none ),
	4  => array( false, $old_both ),
	10 => array( true, $old_none ),
);
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'institution' );
$new_cases = status_cases();
WPCPM_UI::leave();

$both = $new_cases['both'];
ck( 'on the parts, its own card: the fold card under the anchor, closed since what it holds cannot be taken back (owner, 30 December 2026), its title in the head, and what is in it', array(
	0 === strpos( $both, '<section class="wpcpm-ui-fold-card" id="wpcpm-student-status"><details class="wpcpm-ui-fold"><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title">Finishing this placement</h3>' ) && has( strstr( $both, '</summary>', true ), 'Mark as graduated, Mark as dropped out' ),
	substr( $both, -strlen( '</div></details></section>' ) ),
	substr_count( $both, 'Finishing this placement' ),
), array( true, '</div></details></section>', 1 ) );
ck( 'it is open where it holds a sentence to read: why nothing is offered, and what the last press came to', array(
	has( $new_cases['paused'], '<details class="wpcpm-ui-fold" open>' ),
	has( $new_cases['graduate'], '<details class="wpcpm-ui-fold" open>' ),
	has( $new_cases['after a press'], '<details class="wpcpm-ui-fold" open>' ),
), array( true, true, true ) );
ck( 'and none of the old card\'s classes', array( has( $both, 'wpcpm-institution__' ), has( $both, 'wpcpm-button' ) ), array( false, false ) );
ck( 'one Decide row: Mark as graduated primary, then Mark as dropped out danger, each a form that posts at once', array(
	1 === preg_match( '#<div class="wpcpm-ui-decide" id="wpcpm-decide-student-' . $student . '"><h4 class="wpcpm-ui-h">Decide</h4><div class="wpcpm-ui-actions"><form [^>]*>(?:(?!</form>).)*<button type="submit" class="wpcpm-btn" data-wpcpm-confirm="[^"]*">Mark as graduated</button></form><form [^>]*>(?:(?!</form>).)*<button type="submit" class="wpcpm-btn wpcpm-btn--danger" data-wpcpm-confirm="[^"]*">Mark as dropped out</button></form></div></div>#s', $both ),
	substr_count( $both, 'wpcpm-ui-decide' ),
	has( $both, 'wpcpm-ui-panel' ),
), array( true, 1, false ) );
ck( 'today\'s sentences around it: the lede first, the way back to the program contact after', array(
	has( $both, '<p class="wpcpm-ui-intro">These two are yours to record when a placement ends. Both send the student a letter from the program records straight away, and neither can be undone from here.</p><div class="wpcpm-ui-decide"' ),
	has( $both, '</div></div><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Recorded the wrong one? Nothing on this screen puts it back. Tell your program contact, who changes it in the program records.</p></div></details></section>' ),
), array( true, true ) );
ck( 'the two forms post what the old ones posted, form by form: method, address, every field, the nonce\'s action, the referer, the question', md5( serialize( posted_forms( $both ) ) ), $old_both );
ck( 'which is the action, the record, the state, the nonce keyed to both and the page the press comes back to', posted_forms( $both )['withdrawn']['fields'], array(
	'_wp_http_referer=/institution-dashboard/?wpcpm_view=students&amp;wpcpm_institution_student=10',
	'_wpnonce=nonce-wpcpm_change_student_status_' . $student . '_withdrawn',
	'action=wpcpm_change_student_status',
	'record=' . $student,
	'state=withdrawn',
) );
ck( 'the two forms carry the referer, in the markup they draw, as the old two did', substr_count( $both, 'name="_wp_http_referer"' ), 2 );
ck( 'the questions are today\'s, word for word', array( posted_forms( $both )['graduated']['confirm'], posted_forms( $both )['withdrawn']['confirm'] ), array( esc_attr( WPCPM_Institution_Students::confirm( 'graduated', 'Anna Nowak' ) ), esc_attr( WPCPM_Institution_Students::confirm( 'withdrawn', 'Anna Nowak' ) ) ) );
ck( 'each form locks at its press and says it is saving, as today', array( posted_forms( $both )['graduated']['busy'], posted_forms( $both )['withdrawn']['busy'] ), array( true, true ) );

$off = $new_cases['graduation off'];
ck( 'with graduating switched off: Mark as dropped out alone, and today\'s one-control sentence in its place', array(
	has( $off, 'Mark as graduated' ),
	has( $off, 'nonce-wpcpm_change_student_status_' . $student . '_graduated' ),
	has( $off, '<p class="wpcpm-ui-intro">This one is yours to record when a placement ends. It sends the student a letter from the program records straight away, and it cannot be undone from here.</p>' ),
	md5( serialize( posted_forms( $off ) ) ),
), array( false, false, true, $old_off ) );
ck( 'a paused row: no Decide row, today\'s sentence', array(
	has( $new_cases['paused'], 'wpcpm-ui-decide' ),
	has( $new_cases['paused'], '<form' ),
	has( $new_cases['paused'], '<p class="wpcpm-ui-intro">' . esc_html( $reason ) ),
), array( false, false, true ) );
ck( 'a graduate: no Decide row, today\'s sentence quoting the records', array(
	has( $new_cases['graduate'], 'wpcpm-ui-decide' ),
	has( $new_cases['graduate'], '<p class="wpcpm-ui-intro">This placement is already recorded as finished, so there is nothing to record here. An Administrator changes it in the program records. They say: Graduated.</p>' ),
), array( false, true ) );
ck( 'the outcome of a press opens the body, in today\'s markup, and the card below it is today\'s note', array(
	1 === preg_match( '#<div class="wpcpm-ui-fold__body"><p class="wpcpm-institution__status-message wpcpm-institution__status-message--[a-z]+ is-[a-z]+" role="(?:alert|status)" tabindex="-1" data-wpcpm-card-message>[^<]+</p><p class="wpcpm-ui-intro">#', $new_cases['after a press'] ),
	preg_match( '#<p class="wpcpm-institution__status-message[^>]*>([^<]+)</p>#', $new_cases['after a press'], $said_new ) && $said_new[1] === $old_said,
	has( $new_cases['after a press'], 'They say: Dropped out.</p>' ),
), array( true, true, true ) );

// Fix round 2: on the parts the outcome is the dashboards' shared message (`WPCPM_Dashboard_Card::message()`), in today's
// class: a success is heard politely, a refusal alerts, and either is the focus target assets/js/forms.js moves to on load.
WPCPM_UI::enter( 'institution' );
reset_world( 'In Sensei' );
$GLOBALS['users'][31]   = new WP_User( 31, 'A Secretary', 'secretary@example.test' );
$GLOBALS['members'][31] = array( $inst_a );
press( 31, $student, 'withdrawn' );
$said_ok = draw( 31, $student, array( 'name' => 'Anna Nowak' ) );
reset_world( 'In Sensei' );
$GLOBALS['users'][32]   = new WP_User( 32, 'A Registrar Two', 'registrar2@example.test' );
$GLOBALS['members'][32] = array( $inst_a );
set_live( 'Paused' );
press( 32, $student, 'withdrawn' );
$said_no = draw( 32, $student, array( 'name' => 'Anna Nowak' ) );
WPCPM_UI::leave();
ck( 'on the parts a saved press is the shared message, polite, the focus target, in today\'s class and words', has( $said_ok, '<p class="wpcpm-institution__status-message wpcpm-institution__status-message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Saved. This student is recorded as dropped out' ), true );
ck( 'and a refused press alerts and takes the focus', has( $said_no, '<p class="wpcpm-institution__status-message wpcpm-institution__status-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Nothing was changed. The program records say this student is paused' ), true );

// Ruling 3 of the dispatch: the same readers are offered the controls the old card offered.
$readers = array();
foreach ( array( 1, 2, 3, 4, 10 ) as $reader ) {
	reset_world( 'In Sensei' );
	$GLOBALS['filters']['wpcpm_institution_graduation_offered'] = array( '__return_true' );
	WPCPM_UI::enter( 'institution' );
	$new_reader = draw( $reader, $student, array( 'name' => 'Anna Nowak' ) );
	WPCPM_UI::leave();
	$readers[ $reader ] = array( '' === $new_reader, md5( serialize( posted_forms( $new_reader ) ) ) );
}
unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
WPCPM_UI::set_live( null );
ck( 'every reader is offered the controls the old card offered, and a refused reader is drawn nothing', $readers, $old_readers );
ck( 'the rule for which hidden fields a form carries is written once', array(
	substr_count( $switch_source, 'WPCPM_UI::nonce( self::nonce_action( $record, $state ) )' ),
	substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php' ), 'name="%1$s" value="%2$s"' ),
), array( 1, 1 ) );

echo "\n=== While the record is frozen for the move, a change of status waits (People R2) ===\n";

// Loaded here when the run did not load it first: every check above ran with no freeze class.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
if ( ! class_exists( 'WPCPM_Mentor_Availability' ) ) {
	/** No account here has a zone of its own. */
	class WPCPM_Mentor_Availability {
		public static function has_timezone( $user_id ) { return false; }
	}
}

/**
 * A new request: what the flash read in the last one is forgotten, as it is between two pages.
 */
function frozen_new_request() {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
}

$frozen_state    = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$frozen_sentence = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";

reset_world( 'In Sensei' );
press( 2, $student, 'withdrawn' );
ck( 'not frozen, with the freeze loaded: Dropped out claims, writes and lands as before', array( flash_outcome(), tables_written() ), array( 'status-withdrawn', array( 'tblSTUDENTS' ) ) );

add_filter( 'wpcpm_institution_graduation_offered', '__return_true' );
$frozen_presses = array();
foreach ( array( 'withdrawn', 'graduated' ) as $frozen_to ) {
	reset_world( 'In Sensei' );
	$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
	$went                                    = press( 2, $student, $frozen_to );
	$frozen_presses[ $frozen_to ]            = array( substr( $went, -strlen( '#wpcpm-student-status' ) ), $GLOBALS['http'], $GLOBALS['writes'], count( $GLOBALS['posts'] ), $GLOBALS['forgot'], flash_outcome(), flash_detail(), flash()['record'] ?? null );
}
ck( 'frozen, Dropped out and Graduated each ask nothing of the program records: no claim, no write, no history row, nothing forgotten, and land on status-frozen',
	$frozen_presses,
	array_fill_keys( array( 'withdrawn', 'graduated' ), array( '#wpcpm-student-status', array(), array(), 0, array(), 'status-frozen', '', $student ) ) );
reset_world( 'In Sensei' );
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
press( 2, $student, 'paused' );
ck( 'frozen, a state the screen does not offer is still refused by guard 1, first', array( flash_outcome(), $GLOBALS['http'] ), array( 'status-unknown', array() ) );
unset( $GLOBALS['filters']['wpcpm_institution_graduation_offered'] );
press( 2, $student, 'graduated' );
ck( 'and Graduated switched off is still status-graduation-off', flash_outcome(), 'status-graduation-off' );

ck( 'status-frozen is said in the error tone with the freeze\'s card line, since nothing was typed', WPCPM_Institution_Students::messages()['status-frozen'], array( 'error', $frozen_sentence ) );
reset_world( 'In Sensei' );
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
press( 2, $student, 'withdrawn' );
frozen_new_request();
$frozen_card = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );
ck( 'the card drawn after it says the freeze\'s card line where the outcome is said, and still offers Dropped out',
	array(
		has( $frozen_card, '<p class="wpcpm-institution__status-message wpcpm-institution__status-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>' . esc_html( $frozen_sentence ) . '</p>' ),
		has( $frozen_card, 'name="state" value="withdrawn"' ),
	),
	array( true, true ) );
press( 2, $student, 'withdrawn' );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
frozen_new_request();
$lifted_card = draw( 2, $student, array( 'name' => 'Anna Nowak' ) );
ck( 'lifted before the card is drawn: no outcome is printed, and the outcome is gone',
	array( has( $lifted_card, 'wpcpm-institution__status-message' ), WPCPM_Institution_Students::messages()['status-frozen'], flash() ),
	array( false, array( 'error', '' ), null ) );

if ( ! in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' loaded 2>&1', $loaded_out, $loaded_status );
	ck( 'the whole suite again with the freeze loaded first and no freeze stored: every case answers as before', array( $loaded_status, 0 === strpos( (string) end( $loaded_out ), 'ALL PASS (' ) ), array( 0, true ) );
}

echo "\n=== With the setting off, the card and a withdrawal are as they were ===\n";

/**
 * The card of a student at a track's own status, and what a withdrawal of them asks, writes, files, forgets and says, as
 * one string: drawn and pressed with the setting off by a member of the student's school, graduating not offered.
 *
 * @param array $extra Fields posted beside the button's own.
 * @return string
 */
function off_recording( array $extra ) {
	global $inst_a, $student;
	reset_world( 'In Track A' );
	$GLOBALS['active'] = array( 'In Track A', 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' );
	WPCPM_Roster_Index::update( $inst_a, $student, array( 'status' => 'In Track A' ) );
	WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
	WPCPM_UI::enter( 'institution' );
	// Recorded while the card stood open; since 1.123.145 its fold is closed and names its buttons, and nothing else moved.
	$card = str_replace( array( 'id="wpcpm-student-status"><details class="wpcpm-ui-fold">', '<span class="wpcpm-ui-fold__phrase">Mark as dropped out</span>' ), array( 'id="wpcpm-student-status"><details class="wpcpm-ui-fold" open>', '' ), draw( 2, $student, array( 'name' => 'Anna Nowak' ) ) );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( null );
	$went = press( 2, $student, 'withdrawn', $extra );
	$rows = array();
	foreach ( WPCPM_Institution_Audit::entries_for( $inst_a ) as $entry ) {
		unset( $entry['id'], $entry['time'] );
		$rows[] = $entry;
	}
	// The roster's rows less the moment each was written, which is the clock's and not the press's.
	$roster = array();
	foreach ( WPCPM_Roster_Index::rows( $inst_a ) as $id => $row ) {
		unset( $row['touched'] );
		$roster[ $id ] = $row;
	}
	return serialize( array( $card, $went, $GLOBALS['http'], $GLOBALS['writes'], $rows, flash(), $GLOBALS['forgot'], $roster ) );
}

// Recorded on the code before the site kept the record could reach this card, and held to it.
$off_plain  = off_recording( array() );
$off_reason = off_recording( array( 'reason' => 'Withdrew', 'drawn_state' => 'enrolled' ) );
ck( 'off: the card at "In Track A" and a withdrawal\'s requests, writes, audit row, flash, forgetting and roster are as recorded before', sha1( $off_plain ), 'fe95c2797b9408a37cb9fc472c725e136893ccb4' );
ck( 'off: a posted reason and a posted drawn state change nothing', $off_reason, $off_plain );
ck( 'off: the withdrawal still writes Dropped out to the Students table, and the card drew no Reason', array( flash_outcome(), tables_written(), has( $off_plain, 'name="reason"' ), has( $off_plain, 'drawn_state' ) ), array( 'status-withdrawn', array( 'tblSTUDENTS' ), false, false ) );

// The run that keeps the record: its checks are listed in its own output, and a failing one is printed here.
if ( ! $site_child && ! in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' site 2>&1', $site_out, $site_status );
	foreach ( preg_grep( '/^FAIL |^       (expected|actual)|Fatal|Warning|Notice|Deprecated/', $site_out ) as $site_line ) {
		echo '  site run: ' . $site_line . "\n";
	}
	ck( 'the run in which the site keeps the record passes whole', array( $site_status, 0 === strpos( (string) end( $site_out ), 'ALL PASS (' ) ), array( 0, true ) );
}

echo "\n=== House rules ===\n";

$dashes = array();

foreach ( array(
	'includes/modules/class-wpcpm-institution-students.php',
	'bin/test-institution-graduate.php',
) as $rel ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) ) {
		$dashes[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in either file', $dashes, array() );

$GLOBALS['hooks'] = array();
WPCPM_Institution_Students::init();
ck( 'the one handler is registered', $GLOBALS['hooks'], array( 'admin_post_wpcpm_change_student_status' ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
