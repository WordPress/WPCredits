<?php
/**
 * The allowlisted student edit form, its two writes and its audit row.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The allowlist is the security boundary.** A POST carrying every column the design spec
 *   deliberately leaves out - `Status` on both tables, `Hours`, `Total hours`, both
 *   institution links, `Mentor`, `Privacy Policy Compliance`, a grade, a `Post Reflection:`
 *   URL, `Notes` and `Email` on both tables - changes nothing and sends no write. The keys
 *   are built the same way the handler builds them, which is exactly what somebody forging
 *   the request would do.
 * - The nonce is checked **before** `claim()`, because `claim()` makes an HTTP request on
 *   this site's Airtable credentials and a cross-site POST must not be able to cause one.
 * - A member of another institution gets the one refusal and **no HTTP happens at all**: the
 *   cheap decision refuses before anything reaches the network.
 * - Each allowed cell lands in the table that owns it: `Name` on Students Reports, the four
 *   others on Students. A form that wrote a Students column to the reports row would fail
 *   silently, because Airtable answers an unknown column with a 422 for the whole record.
 * - An end date before the start date and an end date in 2036 are both refused, and the
 *   refusal names the field rather than losing the rest of the save.
 * - An empty date **clears** rather than being refused: `null` is what Airtable empties a
 *   date column with, and an empty string there is a 422 for every other cell in the save.
 * - **The Students record written is the one `claim()` proved.** A second resolution that
 *   answers with a different row proves nothing and blocks that half; an address on two rows
 *   refuses it by name - with the sentence saying a program manager needs to merge them
 *   first - while the Students Reports half still saves.
 * - **The form and the handler read the same values.** A form posted back untouched writes
 *   nothing however far the live row has drifted, and only the control the reader actually
 *   changed is written. The audit row still names the value the write replaced.
 * - A stored value the program no longer offers is shown **carrying itself**, so re-saving it
 *   is refused rather than clearing the column.
 * - One audit row names the actor, the field, both values and the `member` ground, and an
 *   end date moving on its own is logged as `extend`. A save the log would refuse - a
 *   decision naming no institution - does not happen at all.
 * - The four caches are invalidated, so the report card, the student's own card and the
 *   school's roster all show the change before any sync runs.
 * - **A refused post keeps what was typed**, for the account that typed it and once: a refused
 *   end date comes back as typed beside a saved name that comes back as stored, and the next
 *   post that saves forgets it.
 * - **The form speaks a school's words**, in every state a save leaves it in: no table, row or
 *   record kind of the base, and the name it corrects is the Student Report Card's.
 *
 * Run from the plugin root:  php bin/test-institution-student-form.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// Named apart from the local variables below on purpose: at global scope `$GLOBALS['report']`
// and `$report` are the same variable, so a fixture and a record ID sharing a name is one
// silent overwrite and a suite that tests nothing.
$GLOBALS['opts']           = array( 'date_format' => 'Y-m-d' );
$GLOBALS['umeta']          = array();
$GLOBALS['users']          = array();
$GLOBALS['posts']          = array();
$GLOBALS['pmeta']          = array();
$GLOBALS['uid']            = 0;
$GLOBALS['manage']         = array();
$GLOBALS['members']        = array();
$GLOBALS['settled']        = array();
$GLOBALS['http']           = array();
$GLOBALS['writes']         = array();
$GLOBALS['refuse']         = array();
$GLOBALS['live_rows']      = array();
$GLOBALS['report_row']     = array();
$GLOBALS['students_rows']  = array();
$GLOBALS['forgot']         = array();
$GLOBALS['applied']        = array();
$GLOBALS['applied_student'] = array();
$GLOBALS['apply_order']    = array();
$GLOBALS['referer']        = array();
$GLOBALS['fetch_wp_error'] = false;
$GLOBALS['press_log']      = array();

// Run again by its own check near the end as `site`: the site keeps the record, read through the real roster's claim and
// the real store under its real lock, and that run checks the record's form and save alone.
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
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
// As WordPress's: an entity the text already holds is left as it is, never encoded twice.
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $p = null ) { return (string) $s; }
// As WordPress's: a "<" that opens no tag is kept, as an entity, and only tags are stripped.
function sanitize_text_field( $s ) {
	$s = preg_replace_callback( '%<[^>]*?((?=<)|>|$)%', static function ( $m ) { return false === strpos( $m[0], '>' ) ? htmlspecialchars( $m[0], ENT_QUOTES, 'UTF-8', false ) : $m[0]; }, (string) $s );
	return trim( str_replace( array( "\r", "\n" ), '', strip_tags( $s ) ) );
}
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c = null, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $h; }
function add_filter() {}
function apply_filters( $tag, $value ) { return $value; }
function register_post_type() {}
// A zone given is honored, as core's is: the freeze's time is written on a reader's own clock too.
function wp_date( $f, $t = null, $z = null ) {
	if ( ! $z instanceof DateTimeZone ) { return gmdate( $f, null === $t ? time() : $t ); }
	return ( new DateTimeImmutable( '@' . ( null === $t ? time() : $t ) ) )->setTimezone( $z )->format( $f );
}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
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
function wp_insert_post( $a, $error = false ) {
	if ( ! empty( $GLOBALS['insert_fails'] ) ) { return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ); }
	static $next = 500;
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
// A meta key named in `$GLOBALS['meta_fails']` is refused, as a database that refuses one write refuses it.
function update_post_meta( $id, $key, $value ) {
	if ( isset( $GLOBALS['meta_fails'][ $key ] ) ) { return false; }
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) { $had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return $had; }
function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
// The store's copies let go: recorded, and once a check has set `$GLOBALS['between']`, another request played in that
// moment, once: the moment between what a press was allowed on and what it reads again before it writes.
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deleted'][] = array( (int) $key, (string) $group );
	if ( isset( $GLOBALS['between'] ) && is_callable( $GLOBALS['between'] ) ) {
		$between            = $GLOBALS['between'];
		$GLOBALS['between'] = null;
		$between();
	}
	return true;
}
function do_action( $hook, ...$args ) { $GLOBALS['actions'][] = array_merge( array( $hook ), $args ); }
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
 * regard to letter case, as the database compares it; in post ID order, IDs when asked.
 *
 * @param array $a The query's arguments.
 * @return array
 */
function record_posts( array $a ) {
	$out = array();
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
function check_admin_referer( $a = -1, $q = '_wpnonce' ) {
	$GLOBALS['referer'][] = $a;
	if ( ! empty( $GLOBALS['nonce_fails'] ) ) { throw new Exception( 'nonce:' . $a ); }
	return true;
}
// Core's shape (Institution Dashboard, Task 16): the token under its id and name, then the page the form is drawn on, which
// the handler's way back reads; so the drawn form is asserted with the referer field it posts.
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
function is_admin() { return false; }
function selected( $a, $b, $echo = true ) { $out = ( (string) $a === (string) $b ) ? ' selected="selected"' : ''; if ( $echo ) { echo $out; } return $out; }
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
require_once __DIR__ . '/stubs/specialchars.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
// The words a school is not meant to read, one list with the Institution Dashboard's and the details card's suites.
require_once __DIR__ . '/stubs/internal-words.php';

/**
 * The flash as the real one reads and writes it, without its memory of what a request took.
 *
 * This suite plays a refused post, the drawing that follows it and the next post in one process, and the
 * real flash answers a second take of a channel in one request from its memory: the typing a refused post
 * kept would never reach the form drawn after it, and a later post could not forget it. `bin/test-flash.php`
 * holds the real one to its memory.
 */
class WPCPM_Flash {
	const META = 'wpcpm_flash';
	private static function pending( $user_id ) { $p = get_user_meta( (int) $user_id, self::META, true ); return is_array( $p ) ? $p : array(); }
	public static function set( $channel, $value, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) { return; }
		$pending                      = self::pending( $user_id );
		$pending[ (string) $channel ] = $value;
		update_user_meta( $user_id, self::META, wp_slash( $pending ) );
	}
	public static function take( $channel, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) { return ''; }
		$pending = self::pending( $user_id );
		if ( ! array_key_exists( (string) $channel, $pending ) ) { return ''; }
		$value = $pending[ (string) $channel ];
		unset( $pending[ (string) $channel ] );
		if ( empty( $pending ) ) { delete_user_meta( $user_id, self::META ); } else { update_user_meta( $user_id, self::META, wp_slash( $pending ) ); }
		return $value;
	}
	/** Read and leave, as the real one does. */
	public static function peek( $channel, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) { return ''; }
		$pending = self::pending( $user_id );
		return array_key_exists( (string) $channel, $pending ) ? $pending[ (string) $channel ] : '';
	}
	public static function sweep( callable $stale, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) { return; }
		$pending = self::pending( $user_id );
		$left    = array();
		foreach ( $pending as $channel => $value ) {
			if ( ! call_user_func( $stale, (string) $channel, $value ) ) { $left[ $channel ] = $value; }
		}
		if ( count( $left ) === count( $pending ) ) { return; }
		if ( empty( $left ) ) { delete_user_meta( $user_id, self::META ); } else { update_user_meta( $user_id, self::META, wp_slash( $left ) ); }
	}
	/** A refused form's sentences, kept under the real store's channel and handed back once. */
	public static function keep( $form, array $values, array $problems = array() ) { self::set( 'kept:' . $form, array( 'at' => time(), 'values' => $values, 'problems' => $problems ) ); }
	public static function kept( $form ) {
		$entry = self::take( 'kept:' . $form );
		return array(
			'values'   => is_array( $entry ) && isset( $entry['values'] ) ? $entry['values'] : array(),
			'problems' => is_array( $entry ) && isset( $entry['problems'] ) ? $entry['problems'] : array(),
		);
	}
	public static function forget( $form ) { self::take( 'kept:' . $form ); }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';

/* ---- the site's own record, for the run that keeps it -------------------- */

// The run as `site` loads the record's classes, real: the keys, the states, the store under the lock's real statements,
// the one reader, and the roster whose claim is decided on the enrollment's school, so the stand-in roster below is not
// declared. The rerun with the freeze loaded loads the record's classes too, with the setting off: every case answers
// as before with the reader there and saying the copies are in charge.
if ( $site_child || in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	require_once __DIR__ . '/stubs/options-lock-wpdb.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
}
if ( $site_child ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-refusal-meter.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php';
}

/* ---- the other pieces, stubbed to their contracts ----------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
		public static function is_record_id( $v ) { return (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $v ) ); }
		/** Only the keys this form mirrors through; the real map is much longer. */
		public static function fields() {
			return array(
				'report_name'         => 'Name',
				'report_start'        => 'Internship Start Date',
				'report_end'          => 'Internship End Date',
				'student_record_name' => 'Full Name',
				'student_start'       => 'Start Date',
				'student_end'         => 'End Date',
				'student_study'       => 'Your field of study',
			);
		}
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const META_RECORD_ID   = 'wpcpm_student_record_id';
		const META_PROGRAM     = 'wpcpm_student_program';
		const META_MENTOR      = 'wpcpm_student_mentor';
		const META_INSTITUTION = 'wpcpm_student_institution';
		public static function user_for_record( $record_id ) {
			$users = get_users( array( 'meta_key' => self::META_RECORD_ID, 'meta_value' => trim( (string) $record_id ) ) );
			return $users ? $users[0] : null;
		}
		/** Contract: carries cells named by their reports-table column into the cached rows. */
		public static function apply_report( $user_id, array $cells ) {
			$GLOBALS['applied'][]     = array( 'user' => (int) $user_id, 'cells' => $cells );
			$GLOBALS['apply_order'][] = 'report';
			return true;
		}
		/**
		 * Contract: the same for the other table, keyed by the Students table's own columns.
		 *
		 * Declared here because the guard in `forget()` is a `method_exists()` one: a stub
		 * without it would pass the suite for a handler that never calls it.
		 */
		public static function apply_student_row( $user_id, array $cells ) {
			$GLOBALS['applied_student'][] = array( 'user' => (int) $user_id, 'cells' => $cells );
			$GLOBALS['apply_order'][]     = 'student';
			return true;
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
		/** One setting by name, as the reader of the mode asks it: on only where a check turns it on. */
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
	/** Contract: the cached reports-row reader, and the forget the save has to call. */
	class WPCPM_Student_Report_Form {
		public static function values( $record ) { return $GLOBALS['report_row']; }
		public static function forget( $record ) { $GLOBALS['forgot'][] = trim( (string) $record ); }
	}
}
if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/**
	 * The client, recording every request it is asked to make.
	 *
	 * `flatten()` and `link_ids()` behave as the real ones do, because the handler's
	 * before-and-after comparison and its link resolution are built on them.
	 */
	class WPCPM_Airtable {
		public function __construct( array $settings = array() ) {}
		public function formula_in( $field, array $values, $lower = false ) {
			$values = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
			if ( empty( $values ) ) { return ''; }
			return $lower ? sprintf( "LOWER({%s}) = '%s'", $field, strtolower( $values[0] ) ) : sprintf( "{%s} = '%s'", $field, $values[0] );
		}
		public function fetch_page( $table, array $args = array() ) {
			$GLOBALS['http'][] = array( 'fetch', $table, $args );
			if ( $GLOBALS['fetch_wp_error'] ) { return new WP_Error( 'wpcpm_airtable_http', 'The base could not be reached.' ); }
			return array( 'records' => $GLOBALS['students_rows'] );
		}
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
	 * Step 3 is where the HTTP request happens, and it is recorded: "a refusal costs nothing
	 * and a stranger cannot make this site fetch on demand" is an assertion below, and a stub
	 * that read the fixture before deciding would pass it for a handler that did not.
	 */
	class WPCPM_Institution_Roster {
		const ARG_VIEW            = 'wpcpm_institution_view';
		const TYPE_STUDENT        = 'student';
		const TYPE_REPORT         = 'report';
		const FIELD_INSTITUTIONS  = 'Educational Institutions';
		const FIELD_STUDENTS_LINK = 'Students';
		const FIELD_EMAIL         = 'Email';

		public static function claim( $record, $action, $type = self::TYPE_STUDENT, $user = null ) {
			// Every claim asked, refused or not: the freeze is asked before any.
			$GLOBALS['claims'][] = (string) $record;
			$record              = trim( (string) $record );

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) || ! in_array( $type, array( self::TYPE_STUDENT, self::TYPE_REPORT ), true ) ) {
				return WPCPM_Institution_Policy::refusal();
			}

			$student = WPCPM_Students_Sync::user_for_record( $record );
			$subject = $student instanceof WP_User
				? WPCPM_Institution_Policy::subject_student_account( $student->ID )
				: WPCPM_Institution_Policy::subject_index_row( '', $record );

			if ( empty( WPCPM_Institution_Policy::decide( $action, $subject, $user )['allowed'] ) ) {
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

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php';
// Run again by its own check below with the freeze loaded and no freeze stored, so every case answers as it did before
// the freeze existed both with the class and without it.
if ( in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
// The parts the form is drawn with.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
if ( ! function_exists( 'sanitize_html_class' ) ) {
	/** Core's: a class name with anything but letters, digits, hyphens and underscores taken out. */
	function sanitize_html_class( $c, $f = '' ) { $c = preg_replace( '|%[a-fA-F0-9][a-fA-F0-9]|', '', (string) $c ); $c = preg_replace( '/[^A-Za-z0-9_-]/', '', $c ); return '' === $c ? (string) $f : $c; }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}
function has( $haystack, $needle ) { return false !== strpos( $haystack, $needle ); }
/** Whether one call comes before another, with both of them present: absence answers no. */
function before( $src, $first, $second ) {
	$a = strpos( $src, $first );
	$b = strpos( $src, $second );
	return false !== $a && false !== $b && $a < $b;
}
/** A well-formed Airtable record ID from a short name. */
function rid( $name ) { return 'rec' . str_pad( $name, 14, '0' ); }
function k( $table, $name ) { return WPCPM_Institution_Student_Form::key( $table, $name ); }
function flash() { return $GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_flash']['institution_student'] ?? null; }
function flash_status() { $f = flash(); return is_array( $f ) ? $f['status'] : ''; }
function flash_detail() { $f = flash(); return is_array( $f ) ? $f['detail'] : ''; }
function writes_to( $table ) {
	$out = array();
	foreach ( $GLOBALS['writes'] as $write ) { if ( $table === $write['table'] ) { $out[] = $write; } }
	return $out;
}

$inst_a  = rid( 'INSTA' );
$inst_b  = rid( 'INSTB' );
$report  = rid( 'REPORT' );
$student = rid( 'STUDENT' );
$dupe    = rid( 'DUPE' );

/**
 * One world: institution A with one student, one member each side, one manager.
 */
function reset_world() {
	global $inst_a, $inst_b, $report, $student;

	$GLOBALS['opts']           = array();
	$GLOBALS['umeta']          = array();
	$GLOBALS['posts']          = array();
	$GLOBALS['pmeta']          = array();
	$GLOBALS['http']           = array();
	$GLOBALS['writes']         = array();
	$GLOBALS['refuse']         = array();
	$GLOBALS['forgot']          = array();
	$GLOBALS['applied']         = array();
	$GLOBALS['applied_student'] = array();
	$GLOBALS['apply_order']     = array();
	$GLOBALS['referer']         = array();
	$GLOBALS['fetch_wp_error'] = false;
	$GLOBALS['manage']         = array( 1 );
	$GLOBALS['settled']        = array( $inst_a, $inst_b );

	$GLOBALS['users'] = array(
		1  => new WP_User( 1, 'A Manager', 'manager@example.test' ),
		2  => new WP_User( 2, 'A Member', 'a@example.test' ),
		3  => new WP_User( 3, 'B Member', 'b@example.test' ),
		10 => new WP_User( 10, 'Ada Example', 'ada@example.test' ),
	);

	$GLOBALS['members'] = array(
		2 => array( $inst_a ),
		3 => array( $inst_b ),
	);

	$GLOBALS['umeta'][10] = array(
		'wpcpm_student_record_id'   => $report,
		'wpcpm_student_institution' => $inst_a,
		'wpcpm_student_program'     => array(
			'name'           => 'Ada E',
			'start'          => '2026-02-01',
			'end'            => '2026-06-30',
			'field_of_study' => 'Technology & Engineering',
			'accessibility'  => 'A disclosure the school never sees',
		),
	);

	// What `claim()` hands back: the live Students row, cut to the disclosed columns.
	$GLOBALS['live_rows'] = array(
		$report => array(
			'id'     => $student,
			'fields' => array(
				'Educational Institutions' => array( $inst_a ),
				'Full Name'                => 'Ada Example',
				'Start Date'               => '2026-02-01',
				'End Date'                 => '2026-06-30',
				'Your field of study'      => 'Technology & Engineering',
				'Email'                    => 'ada@example.test',
			),
		),
	);

	// The reports row, read through the report form's cached reader.
	$GLOBALS['report_row'] = array(
		'Name'     => 'Ada E',
		'Email'    => 'ada@example.test',
		'Students' => array(),
		'Status'   => 'In Sensei',
	);

	// The Students table's answer to the address, one row.
	$GLOBALS['students_rows'] = array( array( 'id' => $student, 'fields' => array( 'Email' => 'ada@example.test' ) ) );

	WPCPM_Roster_Index::write_all(
		array(
			$inst_a => array(
				array(
					'record_id'      => $student,
					'name'           => 'Ada Example',
					'email'          => 'ada@example.test',
					'status'         => 'In Sensei',
					'institution'    => $inst_a,
					'start'          => '2026-02-01',
					'end'            => '2026-06-30',
					'field_of_study' => 'Technology & Engineering',
					'user_id'        => 10,
					'reports'        => array( $report ),
				),
			),
		),
		array(),
		array( $inst_a => array() ),
		array(),
		1756000000
	);
}

/** Post the form as one user and report how the handler ended; `$extra` is what else the form posts, beside the boxes. */
function save( $viewer, $record, array $values, array $extra = array() ) {
	$GLOBALS['uid']    = (int) $viewer;
	$GLOBALS['http']   = array();
	$GLOBALS['writes'] = array();
	$GLOBALS['claims'] = array();
	$_POST             = array_merge(
		array(
			'action'  => WPCPM_Institution_Student_Form::ACTION_SAVE,
			'record'  => $record,
			'student' => $values,
		),
		$extra
	);

	$went = '';

	try {
		WPCPM_Institution_Student_Form::handle_save();
	} catch ( Exception $e ) {
		$went = $e->getMessage();
	}

	// Every press of the run, kept and never cleared: its record, how it ended, its requests, its writes and its outcome.
	// With the setting off the whole run's presses are pinned to what the code before the site's record answered.
	$GLOBALS['press_log'][] = array( (string) $record, $went, $GLOBALS['http'], $GLOBALS['writes'], flash() );

	return $went;
}

/** Draw the form as one reader. */
function draw( $viewer, $record, $institution, $user_id ) {
	$GLOBALS['uid'] = (int) $viewer;
	ob_start();
	WPCPM_Institution_Student_Form::render_form( $record, array( 'institution' => $institution, 'user_id' => $user_id ) );
	return (string) ob_get_clean();
}

/**
 * What the drawn form actually put in each control, keyed the way the form keys it.
 *
 * This is the browser's half of the round trip: feeding it straight back to `save()` is a
 * reader pressing the button without touching anything, which is the press that used to
 * overwrite every cell where the caches and the live row disagreed.
 *
 * @param string $html The rendered form.
 * @return array<string, string> Form key to the value the control holds.
 */
function drawn_values( $html ) {
	$out = array();

	if ( preg_match_all( '/<input\b[^>]* name="student\[([^"]+)\]"[^>]* value="([^"]*)"/', $html, $inputs, PREG_SET_ORDER ) ) {
		foreach ( $inputs as $input ) {
			$out[ $input[1] ] = html_entity_decode( $input[2], ENT_QUOTES );
		}
	}

	// Anchored on `<select` rather than on the name alone: `[^>]*` cannot cross a `>`, but a
	// pattern starting at an input's own name would still run on to the first `</select>`.
	if ( preg_match( '/<select[^>]*name="student\[([^"]+)\]"[^>]*>(.*?)<\/select>/s', $html, $select ) ) {
		$chosen = '';

		if ( preg_match( '/<option value="([^"]*)"(?: selected="selected"| selected)>/', $select[2], $option ) ) {
			$chosen = html_entity_decode( $option[1], ENT_QUOTES );
		}

		$out[ $select[1] ] = $chosen;
	}

	return $out;
}


/* ---- once the site keeps the record: the run as `site` ------------------ */

if ( $site_child ) {
	echo "=== Once the site keeps the record, a school's corrections write the enrollment ===\n";

	$k61 = 'recREP0000000061A';
	$s61 = 'recSTU0000000061B';
	$p61 = 901;

	$site_lede    = 'These four details are yours to correct. Everything else on this card is written by the program or by the student: the program, the status, the hours, the mentor and the grades. A change to any of them goes through your program contact.';
	$site_changed = 'This student\'s details were changed while the page was open, so nothing was saved. Here they are as they are now.';
	$four         = array( k( 'reports', 'Name' ), k( 'students', 'Start Date' ), k( 'students', 'End Date' ), k( 'students', 'Your field of study' ) );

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
	 * The world with the setting on: School A's member (2) and another of School A's (5), School B's member (3), and
	 * account 61's one enrollment at School A. The copies' reports row answers an error, so a read of it in this mode
	 * would be said.
	 */
	function site_world() {
		global $inst_a, $k61, $s61, $p61;
		reset_world();
		$GLOBALS['people_on_site'] = true;
		$GLOBALS['actions']        = array();
		$GLOBALS['cache_deleted']  = array();
		$GLOBALS['between']        = null;
		$GLOBALS['meta_fails']     = array();
		$GLOBALS['report_row']     = new WP_Error( 'wpcpm_copies_read', 'The copies were read.' );
		$GLOBALS['live_rows']      = array();
		$GLOBALS['users'][5]       = new WP_User( 5, 'D Member', 'd@example.test' );
		$GLOBALS['users'][61]      = new WP_User( 61, "P\u{0103}dure \u{00CE}nalt\u{0103}", 'padure.inalta@example.org' );
		$GLOBALS['members'][5]     = array( $inst_a );
		site_enrollment(
			$p61,
			$k61,
			61,
			array(
				'name'         => "P\u{0103}dure \u{00CE}nalt\u{0103}",
				'email'        => 'padure.inalta@example.org',
				'username'     => 'padureinalta',
				'track'        => 'track-a',
				'status'       => 'In Sensei',
				'state'        => 'enrolled',
				'current'      => '1',
				'institution'  => $inst_a,
				'mentor'       => 'recMENTOR00000061',
				'start'        => '2026-10-01',
				'end'          => '2027-01-31',
				'hours'        => '12',
				'registration' => array(
					'Your field of study'     => 'Design & Creative Media',
					'Why do you want to join' => 'An answer of the registration',
				),
			),
			array( 'students' => $s61, 'reports' => $k61 )
		);
	}

	/** What the drawn form carries back as what it drew, keyed the way the form keys it. */
	function drawn_hidden( $html ) {
		$out = array();
		if ( preg_match_all( '/<input type="hidden" name="student_drawn\[([^"]+)\]" value="([^"]*)" \/>/', $html, $inputs, PREG_SET_ORDER ) ) {
			foreach ( $inputs as $input ) {
				$out[ $input[1] ] = html_entity_decode( $input[2], ENT_QUOTES );
			}
		}
		return $out;
	}

	/** Draw as one reader, then press with what the form drew, changed by `$changes`; the hidden values as drawn. */
	function site_press( $viewer, $record, array $changes, $drawn_html = null, $user_id = 61 ) {
		global $inst_a;
		$html   = null === $drawn_html ? draw( $viewer, $record, $inst_a, $user_id ) : $drawn_html;
		$posted = array_merge( drawn_values( $html ), $changes );
		return save( $viewer, $record, $posted, array( 'student_drawn' => drawn_hidden( $html ) ) );
	}

	/** One field of an enrollment as the store reads it now. */
	function site_field( $post_id, $field ) {
		$record = WPCPM_Enrollments::get( $post_id );
		return is_array( $record ) ? $record[ $field ] : null;
	}

	/** The enrollment's history rows: kind, actor, ground and the fields each names. */
	function site_history( $key ) {
		$rows = array();
		foreach ( WPCPM_Institution_Audit::entries_for_enrollment( $key ) as $entry ) {
			$rows[] = array( $entry['kind'], $entry['actor'], $entry['ground'], array_keys( $entry['data'] ) );
		}
		return $rows;
	}

	/** The institution's rows: kind, ground, the fields each names, the report record and the Students record. */
	function site_rows( $institution ) {
		$rows = array();
		foreach ( WPCPM_Institution_Audit::entries_for( $institution ) as $entry ) {
			$rows[] = array(
				$entry['kind'],
				$entry['ground'],
				array_column( isset( $entry['data']['changes'] ) ? $entry['data']['changes'] : array(), 'field' ),
				isset( $entry['data']['report_record'] ) ? $entry['data']['report_record'] : null,
				isset( $entry['data']['students_record'] ) ? $entry['data']['students_record'] : null,
			);
		}
		return $rows;
	}

	/** The store's announcements of a change: the key, the fields changed and who changed them. */
	function site_changes() {
		$out = array();
		foreach ( $GLOBALS['actions'] as $action ) {
			if ( 'wpcpm_enrollment_changed' === $action[0] ) {
				$out[] = array( $action[1], array_keys( $action[2] ), $action[3] );
			}
		}
		return $out;
	}

	/** The typing this account's form keeps for a record, or null. */
	function site_kept( $viewer, $record ) {
		return $GLOBALS['umeta'][ $viewer ]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'student:' . $record ]['typed'] ?? null;
	}

	// --- The form, drawn from the record ---

	$site_four = array(
		k( 'reports', 'Name' )                => "P\u{0103}dure \u{00CE}nalt\u{0103}",
		k( 'students', 'Start Date' )         => '2026-10-01',
		k( 'students', 'End Date' )           => '2027-01-31',
		k( 'students', 'Your field of study' ) => 'Design & Creative Media',
	);

	site_world();
	$html   = draw( 2, $k61, $inst_a, 61 );
	$values = drawn_values( $html );
	ck( 'site: the form for School A\'s member has the four boxes, filled from the enrollment', $values, $site_four );
	ck( 'site: the Name box is the Student Report Card\'s; no Full name box, and no box is disabled', array( has( $html, 'Name on the Student Report Card' ), has( $html, 'Full name' ), has( $html, k( 'students', 'Full Name' ) ), has( $html, ' disabled' ) ), array( true, false, false, false ) );
	ck( 'site: the lede says four details, letter for letter', array( has( $html, esc_html( $site_lede ) ), has( $html, 'five details' ) ), array( true, false ) );
	ck( 'site: the form carries the four values it drew, beside the boxes', drawn_hidden( $html ), $site_four );
	ck( 'site: drawing asks nothing of Airtable and reads no copy', array( '' !== $html, $GLOBALS['http'], $GLOBALS['claims'] ?? array() ), array( true, array(), array() ) );
	ck( 'site: School B\'s member is drawn nothing, and so is a reader whose card is another account\'s', array( '' !== $html, draw( 3, $k61, $inst_a, 61 ), draw( 2, $k61, $inst_a, 10 ) ), array( true, '', '' ) );
	ck( 'site: a key padded with spaces is drawn the same form', drawn_values( draw( 2, ' ' . $k61 . ' ', $inst_a, 61 ) ), $site_four );
	ck( 'site: a key that is no enrollment\'s draws nothing', array( draw( 2, 'recNOSUCH00000061', $inst_a, 61 ), draw( 2, 'not a key', $inst_a, 61 ) ), array( '', '' ) );

	// --- A save of the end date ---

	site_world();
	$went = site_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ) );
	ck( 'site: a save of the end date lands back on the form with student-saved', array( substr( $went, -strlen( '#wpcpm-student-form' ) ), flash_status(), flash_detail() ), array( '#wpcpm-student-form', 'student-saved', '' ) );
	ck( 'site: the enrollment holds the new end date, and the rest as it was', array( site_field( $p61, 'end' ), site_field( $p61, 'start' ), site_field( $p61, 'name' ), site_field( $p61, 'mentor' ), site_field( $p61, 'institution' ) ), array( '2027-03-31', '2026-10-01', "P\u{0103}dure \u{00CE}nalt\u{0103}", 'recMENTOR00000061', $inst_a ) );
	ck( 'site: one change through the store, the end date alone, by the member', site_changes(), array( array( $k61, array( 'end' ), 2 ) ) );
	ck( 'site: one history row on the enrollment, on the member ground', site_history( $k61 ), array( array( 'enrollment_changed', 2, 'member', array( 'end' ) ) ) );
	ck( 'site: one row in School A\'s history, an extend, naming the key and no Students record', site_rows( $inst_a ), array( array( 'extend', 'member', array( 'students|End Date' ), $k61, '' ) ) );
	ck( 'site: no request, no Airtable write, and the Student Report Card forgets the record', array( $GLOBALS['http'], $GLOBALS['writes'], $GLOBALS['forgot'], $GLOBALS['applied'], $GLOBALS['applied_student'] ), array( array(), array(), array( $k61 ), array(), array() ) );
	ck( 'site: the store\'s copies of the enrollment were let go before the write', array_slice( $GLOBALS['cache_deleted'], 0, 2 ), array( array( $p61, 'posts' ), array( $p61, 'post_meta' ) ) );
	ck( 'site: the form drawn after it shows the new end date', drawn_values( draw( 2, $k61, $inst_a, 61 ) )[ k( 'students', 'End Date' ) ], '2027-03-31' );

	// --- The name changed and the field of study cleared ---

	site_world();
	site_press( 2, $k61, array( k( 'reports', 'Name' ) => "\u{67B6}\u{7A7A} \u{82B1}\u{5B50}", k( 'students', 'Your field of study' ) => '' ) );
	ck( 'site: the name and the field of study cleared: student-saved, the name and the registration through the store', array( flash_status(), site_changes() ), array( 'student-saved', array( array( $k61, array( 'name', 'registration' ), 2 ) ) ) );
	ck( 'site: the name is stored byte for byte, and the registration keeps every other answer without the field of study', array( site_field( $p61, 'name' ), site_field( $p61, 'registration' ) ), array( "\u{67B6}\u{7A7A} \u{82B1}\u{5B50}", array( 'Why do you want to join' => 'An answer of the registration' ) ) );
	ck( 'site: School A\'s row names the two boxes, a correction', site_rows( $inst_a ), array( array( 'student_edited', 'member', array( 'reports|Name', 'students|Your field of study' ), $k61, '' ) ) );

	site_world();
	site_press( 2, $k61, array( k( 'students', 'Your field of study' ) => 'Health & Medicine' ) );
	ck( 'site: a field of study chosen is written into the registration, every other answer kept', array( flash_status(), site_field( $p61, 'registration' ) ), array( 'student-saved', array( 'Your field of study' => 'Health & Medicine', 'Why do you want to join' => 'An answer of the registration' ) ) );

	// --- What a hand-made post cannot reach ---

	site_world();
	site_press( 2, $k61, array( k( 'students', 'Full Name' ) => 'Hand Made Name', 'mentor' => 'recMENTOR00000099', k( 'students', 'Mentor' ) => 'recMENTOR00000099', k( 'students', 'Educational Institutions' ) => 'recINSTB000000000' ) );
	ck( 'site: a post with the Full Name key and a mentor key: neither is read, nothing is written, nothing is kept', array( flash_status(), site_changes(), site_field( $p61, 'name' ), site_field( $p61, 'mentor' ), site_field( $p61, 'institution' ), site_kept( 2, $k61 ), site_rows( $inst_a ) ), array( 'student-nothing', array(), "P\u{0103}dure \u{00CE}nalt\u{0103}", 'recMENTOR00000061', $inst_a, null, array() ) );

	site_world();
	$went = save( 3, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ), array( 'student_drawn' => drawn_hidden( draw( 2, $k61, $inst_a, 61 ) ) ) );
	ck( 'site: School B\'s member posting School A\'s key: student-refused, nothing written, nothing asked', array( flash_status(), site_changes(), site_field( $p61, 'end' ), site_history( $k61 ), $GLOBALS['http'] ), array( 'student-refused', array(), '2027-01-31', array(), array() ) );

	site_world();
	$GLOBALS['between'] = static function () use ( $p61, $inst_b ) {
		$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_INSTITUTION ] = array( $inst_b );
	};
	site_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ) );
	ck( 'site: a student moved to School B between the claim and the save\'s own read: the one refusal, nothing written', array( flash_status(), site_changes(), site_field( $p61, 'end' ), site_history( $k61 ), site_rows( $inst_a ) ), array( 'student-refused', array(), '2027-01-31', array(), array() ) );

	// --- Two enrollments from one Students row ---

	site_world();
	site_enrollment(
		900,
		'enrOLDTRACK000061',
		61,
		array( 'name' => 'Old Track Example', 'track' => 'track-b', 'state' => 'graduated', 'current' => '', 'institution' => $inst_a, 'start' => '2025-10-01', 'end' => '2026-06-30', 'registration' => array( 'Your field of study' => 'Education & Learning' ) ),
		array( 'students' => $s61 )
	);
	ck( 'site: by the Students ID, the form is drawn from the current enrollment', drawn_values( draw( 2, $s61, $inst_a, 61 ) )[ k( 'students', 'End Date' ) ] ?? null, '2027-01-31' );
	site_press( 2, $s61, array( k( 'students', 'End Date' ) => '2027-03-31' ) );
	ck( 'site: two enrollments from one Students row: the save writes the current one only', array( flash_status(), site_field( $p61, 'end' ), site_field( 900, 'end' ), site_changes() ), array( 'student-saved', '2027-03-31', '2026-06-30', array( array( $k61, array( 'end' ), 2 ) ) ) );

	// --- The person's lock held ---

	site_world();
	$GLOBALS['opts']['wpcpm_person_61'] = (string) ( time() + 600 );
	site_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ) );
	ck( 'site: the person\'s lock held: nothing written, no history row, the typing kept, student-airtable', array( flash_status(), site_field( $p61, 'end' ), site_changes(), site_history( $k61 ), site_rows( $inst_a ), site_kept( 2, $k61 ) ), array( 'student-airtable', '2027-01-31', array(), array(), array(), array( 'students|End Date' => '2027-03-31' ) ) );

	// --- A write refused part way ---

	site_world();
	$GLOBALS['meta_fails'][ WPCPM_Enrollments::META_END ] = true;
	site_press( 2, $k61, array( k( 'reports', 'Name' ) => 'Padure Inalta', k( 'students', 'End Date' ) => '2027-03-31' ) );
	unset( $GLOBALS['meta_fails'][ WPCPM_Enrollments::META_END ] );
	ck( 'site: the end date refused after the name was written: the name stands, student-part-airtable', array( flash_status(), site_field( $p61, 'name' ), site_field( $p61, 'end' ) ), array( 'student-part-airtable', 'Padure Inalta', '2027-01-31' ) );
	ck( 'site: School A\'s row names the name alone, and the end date typed is kept', array( site_rows( $inst_a ), site_kept( 2, $k61 ) ), array( array( array( 'student_edited', 'member', array( 'reports|Name' ), $k61, '' ) ), array( 'students|End Date' => '2027-03-31' ) ) );

	// --- Changed while the page was open ---

	site_world();
	$stale = draw( 2, $k61, $inst_a, 61 );
	site_press( 5, $k61, array( k( 'students', 'End Date' ) => '2027-02-28' ) );
	$rows_then    = site_history( $k61 );
	$school_then  = site_rows( $inst_a );
	$GLOBALS['actions'] = array();
	$went = site_press( 2, $k61, array( k( 'reports', 'Name' ) => 'Padure Inalta' ), $stale );
	ck( 'site: another save between the drawing and the press: refused with student-changed, back on the form', array( flash_status(), flash_detail(), substr( $went, -strlen( '#wpcpm-student-form' ) ) ), array( 'student-changed', '', '#wpcpm-student-form' ) );
	ck( 'site: nothing written, no history row, no school row, nothing kept', array( site_changes(), site_field( $p61, 'name' ), site_field( $p61, 'end' ), site_history( $k61 ), site_rows( $inst_a ), site_kept( 2, $k61 ) ), array( array(), "P\u{0103}dure \u{00CE}nalt\u{0103}", '2027-02-28', $rows_then, $school_then, null ) );
	$again = draw( 2, $k61, $inst_a, 61 );
	ck( 'site: the form drawn again holds the values as they are now, the colleague\'s end date in its box', array( drawn_values( $again )[ k( 'students', 'End Date' ) ], drawn_values( $again )[ k( 'reports', 'Name' ) ], drawn_hidden( $again )[ k( 'students', 'End Date' ) ] ), array( '2027-02-28', "P\u{0103}dure \u{00CE}nalt\u{0103}", '2027-02-28' ) );
	ck( 'site: and says so, letter for letter, in the error tone', has( $again, '<p class="wpcpm-institution__edit-message wpcpm-institution__edit-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>' . esc_html( $site_changed ) . '</p>' ), true );
	ck( 'site: student-changed is the error tone and the sentence', WPCPM_Institution_Student_Form::messages()['student-changed'], array( 'error', $site_changed ) );

	site_world();
	$fresh = draw( 2, $k61, $inst_a, 61 );
	site_press( 2, $k61, array( k( 'reports', 'Name' ) => 'Padure Inalta' ), $fresh );
	ck( 'site: the same with nothing changed meanwhile: saved', array( flash_status(), site_field( $p61, 'name' ), site_changes() ), array( 'student-saved', 'Padure Inalta', array( array( $k61, array( 'name' ), 2 ) ) ) );

	site_world();
	$GLOBALS['between'] = static function () use ( $p61 ) {
		$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_START ] = array( '2026-11-01' );
	};
	site_press( 2, $k61, array( k( 'reports', 'Name' ) => 'Padure Inalta' ) );
	ck( 'site: a change between the claim and the save\'s own read is seen there too: student-changed, nothing written', array( flash_status(), site_changes(), site_field( $p61, 'name' ) ), array( 'student-changed', array(), "P\u{0103}dure \u{00CE}nalt\u{0103}" ) );

	// Each drawn from the world as a fresh page finds it, so only what is malformed differs from a good post.
	site_world();
	$malformed = array(
		'as drawn'     => drawn_hidden( draw( 2, $k61, $inst_a, 61 ) ),
		'missing'      => null,
		'a string'     => 'not a map',
		'one missing'  => array_slice( drawn_hidden( draw( 2, $k61, $inst_a, 61 ) ), 0, 3, true ),
		'an array'     => array_merge( drawn_hidden( draw( 2, $k61, $inst_a, 61 ) ), array( k( 'students', 'End Date' ) => array( '2027-01-31' ) ) ),
		'another date' => array_merge( drawn_hidden( draw( 2, $k61, $inst_a, 61 ) ), array( k( 'students', 'End Date' ) => '2027-01-30' ) ),
		'one more'     => drawn_hidden( draw( 2, $k61, $inst_a, 61 ) ) + array( 'fEXTRA000000' => 'x' ),
	);
	$malformed_seen = array();
	foreach ( $malformed as $label => $hidden ) {
		site_world();
		$posted = drawn_values( draw( 2, $k61, $inst_a, 61 ) );
		$posted[ k( 'reports', 'Name' ) ] = 'Padure Inalta';
		save( 2, $k61, $posted, null === $hidden ? array() : array( 'student_drawn' => $hidden ) );
		$malformed_seen[ $label ] = array( flash_status(), site_changes(), site_field( $p61, 'name' ), site_kept( 2, $k61 ) );
	}
	ck( 'site: a post with the drawn values missing or malformed is refused the same way, nothing written or kept, and the same post as drawn is saved', $malformed_seen, array( 'as drawn' => array( 'student-saved', array( array( $k61, array( 'name' ), 2 ) ), 'Padure Inalta', null ) ) + array_fill_keys( array_diff( array_keys( $malformed ), array( 'as drawn' ) ), array( 'student-changed', array(), "P\u{0103}dure \u{00CE}nalt\u{0103}", null ) ) );

	site_world();
	$GLOBALS['between'] = static function () use ( $p61 ) {
		$GLOBALS['posts'][ $p61 ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
	};
	site_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ) );
	ck( 'site: the enrollment removed between the claim and the save\'s own read: the one refusal, nothing written, nothing kept', array( flash_status(), site_changes(), site_field( $p61, 'end' ), site_history( $k61 ), site_kept( 2, $k61 ) ), array( 'student-refused', array(), '2027-01-31', array(), null ) );

	// --- A stored value holding an entity, carried back as a browser sends it ---

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ] = array( 'Ana &lt;3' );
	$entity_html = draw( 2, $k61, $inst_a, 61 );
	site_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ), $entity_html );
	ck( 'site: a name stored holding an entity comes back decoded, and a save of the end date beside it is saved, the end date alone', array( drawn_hidden( $entity_html )[ k( 'reports', 'Name' ) ] ?? null, flash_status(), site_field( $p61, 'end' ), site_field( $p61, 'name' ), site_changes() ), array( 'Ana <3', 'student-saved', '2027-03-31', 'Ana &lt;3', array( array( $k61, array( 'end' ), 2 ) ) ) );

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ] = array( 'Ana &lt;3' );
	$GLOBALS['between'] = static function () use ( $p61 ) {
		$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ] = array( 'Ana &lt;4' );
	};
	site_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ) );
	ck( 'site: that name changed meanwhile is still refused: student-changed, nothing written', array( flash_status(), site_changes(), site_field( $p61, 'end' ), site_field( $p61, 'name' ) ), array( 'student-changed', array(), '2027-01-31', 'Ana &lt;4' ) );

	// --- What a browser carries back: every line break as CRLF, and a one-line box without its line breaks ---

	/**
	 * One press as a browser makes it from a drawn page: the hidden values and a select's value with every line break
	 * sent as CRLF, a one-line box with its line breaks dropped, as the HTML standard has a text box do. Then `$changes`.
	 */
	function browser_press( $viewer, $record, array $changes, $html ) {
		$crlf   = static function ( $value ) {
			return preg_replace( "/\r\n|\r|\n/", "\r\n", $value );
		};
		$posted = drawn_values( $html );
		foreach ( $posted as $box => $value ) {
			$posted[ $box ] = k( 'students', 'Your field of study' ) === $box ? $crlf( $value ) : str_replace( array( "\r", "\n" ), '', $value );
		}
		return save( $viewer, $record, array_merge( $posted, $changes ), array( 'student_drawn' => array_map( $crlf, drawn_hidden( $html ) ) ) );
	}

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ] = array( "Ana\nMaria" );
	browser_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ), draw( 2, $k61, $inst_a, 61 ) );
	ck( 'site: a name stored holding a line break, carried back as a browser sends it, and a save of the end date beside it: saved, the end date alone', array( flash_status(), site_field( $p61, 'end' ), site_field( $p61, 'name' ), site_changes() ), array( 'student-saved', '2027-03-31', "Ana\nMaria", array( array( $k61, array( 'end' ), 2 ) ) ) );

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ]         = array( "Ana\nMaria" );
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_REGISTRATION ] = array( array( 'Your field of study' => "Computer\nScience", 'Why do you want to join' => 'An answer of the registration' ) );
	browser_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ), draw( 2, $k61, $inst_a, 61 ) );
	// The field of study is no choice of the program's, so it answers as any such value does: kept, and refused if posted.
	ck( 'site: a name and a field of study stored holding a line break, and a save of the end date beside them: the end date alone written, both kept', array( flash_status(), site_field( $p61, 'end' ), site_field( $p61, 'name' ), site_field( $p61, 'registration' )['Your field of study'] ?? null, site_changes() ), array( 'student-partly', '2027-03-31', "Ana\nMaria", "Computer\nScience", array( array( $k61, array( 'end' ), 2 ) ) ) );

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_REGISTRATION ] = array( array( 'Your field of study' => "Design & \nCreative Media", 'Why do you want to join' => 'An answer of the registration' ) );
	browser_press( 2, $k61, array( k( 'students', 'Your field of study' ) => 'Design & Creative Media' ), draw( 2, $k61, $inst_a, 61 ) );
	ck( 'site: a select keeps its line breaks: a field of study stored with one, and the choice it reads as without it picked, is written', array( flash_status(), site_field( $p61, 'registration' )['Your field of study'] ?? null, site_changes() ), array( 'student-saved', 'Design & Creative Media', array( array( $k61, array( 'registration' ), 2 ) ) ) );

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ] = array( 'it&apos;s' );
	browser_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ), draw( 2, $k61, $inst_a, 61 ) );
	ck( 'site: a name stored holding an entity the page prints encoded, it&apos;s, and a save of the end date beside it: saved, the end date alone', array( flash_status(), site_field( $p61, 'end' ), site_field( $p61, 'name' ), site_changes() ), array( 'student-saved', '2027-03-31', 'it&apos;s', array( array( $k61, array( 'end' ), 2 ) ) ) );

	site_world();
	$GLOBALS['pmeta'][ $p61 ][ WPCPM_Enrollments::META_NAME ] = array( 'Tom &amp; Jerry' );
	browser_press( 2, $k61, array( k( 'students', 'End Date' ) => '2027-03-31' ), draw( 2, $k61, $inst_a, 61 ) );
	ck( 'site: a box posted as drawn is no change: the name stored as Tom &amp; Jerry is kept as stored, the end date alone written, one history row naming it', array( flash_status(), site_field( $p61, 'end' ), site_field( $p61, 'name' ), site_changes(), site_history( $k61 ) ), array( 'student-saved', '2027-03-31', 'Tom &amp; Jerry', array( array( $k61, array( 'end' ), 2 ) ), array( array( 'enrollment_changed', 2, 'member', array( 'end' ) ) ) ) );

	// --- Typing kept under the freeze, found after the switch ---

	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
	if ( ! class_exists( 'WPCPM_Mentor_Availability' ) ) {
		/** A reader's own zone, as the real class keeps and names it. */
		class WPCPM_Mentor_Availability {
			const META_TIMEZONE = 'wpcpm_timezone';
			public static function has_timezone( $user_id ) { $z = get_user_meta( (int) $user_id, self::META_TIMEZONE, true ); return is_string( $z ) && '' !== trim( $z ); }
			public static function viewer_timezone( $user_id ) { return new DateTimeZone( (string) get_user_meta( (int) $user_id, self::META_TIMEZONE, true ) ); }
			public static function zone_label( $name ) { return str_replace( array( '_', '/' ), array( ' ', ' / ' ), (string) $name ); }
		}
	}

	site_world();
	$GLOBALS['people_on_site'] = false;
	$GLOBALS['umeta'][61]      = array(
		'wpcpm_student_record_id'   => $k61,
		'wpcpm_student_institution' => $inst_a,
		'wpcpm_student_program'     => array( 'name' => "P\u{0103}dure \u{00CE}nalt\u{0103}", 'field_of_study' => 'Design & Creative Media' ),
	);
	WPCPM_Roster_Index::write_all(
		array(
			$inst_a => array(
				array(
					'record_id'      => $s61,
					'name'           => "P\u{0103}dure \u{00CE}nalt\u{0103}",
					'email'          => 'padure.inalta@example.org',
					'status'         => 'In Sensei',
					'institution'    => $inst_a,
					'start'          => '2026-10-01',
					'end'            => '2027-01-31',
					'field_of_study' => 'Design & Creative Media',
					'user_id'        => 61,
					'reports'        => array( $k61 ),
				),
			),
		),
		array(),
		array( $inst_a => array() ),
		array(),
		1756000000
	);
	$off_posted = drawn_values( draw( 2, $k61, $inst_a, 61 ) );
	$off_posted[ k( 'students', 'End Date' ) ]  = '2027-02-28';
	$off_posted[ k( 'students', 'Full Name' ) ] = "P\u{0103}dure \u{00CE}nalt\u{0103}-Nowak";
	$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
	save( 2, $k61, $off_posted );
	ck( 'off and frozen: the post keeps the changed end date and Full Name under the Students Reports ID', array( flash_status(), site_kept( 2, $k61 ) ), array( 'student-frozen', array( 'students|Full Name' => "P\u{0103}dure \u{00CE}nalt\u{0103}-Nowak", 'students|End Date' => '2027-02-28' ) ) );
	unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
	$GLOBALS['people_on_site'] = true;
	$switched = draw( 2, $k61, $inst_a, 61 );
	ck( 'setting on, freeze lifted: the end date kept in its box and the kept Full Name in the Name box', array( drawn_values( $switched ), has( $switched, ' ' . WPCPM_Institution_Student_Form::HELD_ATTR . '>' ) ), array(
		array(
			k( 'reports', 'Name' )                => "P\u{0103}dure \u{00CE}nalt\u{0103}-Nowak",
			k( 'students', 'Start Date' )         => '2026-10-01',
			k( 'students', 'End Date' )           => '2027-02-28',
			k( 'students', 'Your field of study' ) => 'Design & Creative Media',
		),
		true,
	) );
	ck( 'and the values it drew are the record\'s', drawn_hidden( $switched )[ k( 'students', 'End Date' ) ] ?? null, '2027-01-31' );
	site_press( 2, $k61, array(), $switched );
	ck( 'and its Save writes the name and the end date to the enrollment', array( flash_status(), site_field( $p61, 'name' ), site_field( $p61, 'end' ), site_changes() ), array( 'student-saved', "P\u{0103}dure \u{00CE}nalt\u{0103}-Nowak", '2027-02-28', array( array( $k61, array( 'name', 'end' ), 2 ) ) ) );

	site_world();
	$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
	$frozen_site = drawn_values( draw( 2, $k61, $inst_a, 61 ) );
	$frozen_site[ k( 'students', 'Start Date' ) ] = '2026-10-15';
	$frozen_site[ k( 'students', 'Full Name' ) ]  = 'Hand Made Name';
	save( 2, $k61, $frozen_site, array( 'student_drawn' => array() ) );
	ck( 'site and frozen: only the box changed among the four is kept, nothing is asked or written', array( flash_status(), site_kept( 2, $k61 ), site_changes(), $GLOBALS['http'] ), array( 'student-frozen', array( 'students|Start Date' => '2026-10-15' ), array(), array() ) );
	unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

	// --- The order ---

	$site_src     = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php' );
	$site_handler = substr( $site_src, (int) strpos( $site_src, 'public static function handle_save' ) );
	ck( 'site: the scope narrows the accepted cells before the store is written, and the store\'s copies are let go before it', array( before( $site_handler, 'WPCPM_Institution_Policy::scope', 'WPCPM_Enrollments::patch' ), before( $site_handler, 'wp_cache_delete', 'WPCPM_Enrollments::patch' ) ), array( true, true ) );

	echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
	exit( $fail ? 1 : 0 );
}


/* ---- the allowlist itself ------------------------------------------------ */

echo "=== The allowlist is exactly what the design spec prints ===\n";

ck(
	'five columns across two tables, and no others',
	WPCPM_Institution_Student_Form::fields(),
	array(
		'reports'  => array(
			'Name' => array(
				'type'      => 'text',
				'maxlength' => 200,
			),
		),
		'students' => array(
			'Full Name'           => array(
				'type'      => 'text',
				'maxlength' => 200,
			),
			'Start Date'          => array( 'type' => 'date' ),
			'End Date'            => array(
				'type'     => 'date',
				'after'    => 'Start Date',
				'max_days' => 365,
			),
			'Your field of study' => array(
				'type'    => 'select',
				'choices' => 'field_of_study',
			),
		),
	)
);

ck( 'the key is table-scoped, because both tables carry Email', k( 'reports', 'Email' ) === k( 'students', 'Email' ), false );
ck( 'and it is the hash the spec names', k( 'students', 'End Date' ), 'f' . substr( md5( 'students|End Date' ), 0, 12 ) );
ck( 'the field of study choices are a server-held list', count( WPCPM_Institution_Student_Form::choices( 'field_of_study' ) ), 9 );
ck( 'a list nobody holds is empty, so a select with a typo in it accepts nothing', WPCPM_Institution_Student_Form::choices( 'made_up' ), array() );

// The import's sample list (Institutions release 2) names a field of study, and the import drops one that is
// not among these nine; the import's own suite holds a copy of the list, so this is where the sample meets the
// real one.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';

$sample_row = str_getcsv( explode( "\r\n", substr( WPCPM_Institution_Export::sample_csv(), 3 ) )[1], ',', '"', '' );
ck( 'the sample list\'s field of study is one of the nine the program offers', in_array( $sample_row[2], WPCPM_Institution_Student_Form::choices( 'field_of_study' ), true ), true );

$fixture = json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'bin/fixtures/students-table-fields.json' ), true );
ck(
	'and the nine are the base\'s own, as the fixture recorded them',
	WPCPM_Institution_Student_Form::choices( 'field_of_study' ),
	$fixture['choices']['Your field of study']
);

foreach ( array( 'Full Name', 'Start Date', 'End Date', 'Your field of study' ) as $column ) {
	ck( "'$column' is a real Students column", in_array( $column, $fixture['fields'], true ), true );
}


/* ---- the date type ------------------------------------------------------- */

echo "\n=== WPCPM_Field_Value gains 'date' ===\n";

$date = static function ( $raw ) { return WPCPM_Field_Value::clean( $raw, array( 'type' => 'date' ) ); };

ck( 'an empty date clears the column, which Airtable does with null', $date( '' ), array( 'ok' => true, 'value' => null, 'problem' => '' ) );
ck( 'a real date is taken as typed', $date( '2026-06-30' ), array( 'ok' => true, 'value' => '2026-06-30', 'problem' => '' ) );
ck( 'a day that is not on the calendar is refused', $date( '2026-06-31' )['problem'], 'bad_date' );
ck( 'and so is 29 February in a common year', $date( '2025-02-29' )['problem'], 'bad_date' );
ck( 'an unpadded date is refused rather than repaired', $date( '2026-6-3' )['problem'], 'bad_date' );
ck( 'a word is refused', $date( 'next Tuesday' )['problem'], 'bad_date' );
ck( 'a date with time on the end is refused', $date( '2026-06-30T00:00:00Z' )['problem'], 'bad_date' );
ck( 'a refused date writes nothing', $date( '2026-06-31' )['value'], null );

ck( 'and the types that were there are untouched', array(
	WPCPM_Field_Value::clean( '12', array( 'type' => 'number' ) )['value'],
	WPCPM_Field_Value::clean( 'x', array( 'type' => 'select', 'choices' => array( 'x' ) ) )['value'],
	WPCPM_Field_Value::clean( '1', array( 'type' => 'checkbox' ) )['value'],
), array( 12.0, 'x', true ) );


/* ---- one save, both tables ----------------------------------------------- */

echo "\n=== Each allowed cell lands in the table that owns it ===\n";

reset_world();
$end = save(
	2,
	$report,
	array(
		k( 'reports', 'Name' )                 => 'Ada Example-Nowak',
		k( 'students', 'Full Name' )           => 'Ada Example-Nowak',
		k( 'students', 'Start Date' )          => '2026-02-01',
		k( 'students', 'End Date' )            => '2026-07-31',
		k( 'students', 'Your field of study' ) => 'Design & Creative Media',
	)
);

ck( 'the save ends in a redirect back to the card', 0 === strpos( $end, 'redirect:' ), true );
ck( 'and says so', flash_status(), 'student-saved' );
ck( 'the reports row is written its own column and no other', writes_to( 'tblREPORTS' ), array(
	array( 'table' => 'tblREPORTS', 'id' => $report, 'fields' => array( 'Name' => 'Ada Example-Nowak' ) ),
) );
// In the allowlist's own order, which is the order the walk runs in: a cell set is built
// from the map and never from what the form happened to post.
ck( 'the Students row is written the three that changed, on the record that was proven', writes_to( 'tblSTUDENTS' ), array(
	array(
		'table'  => 'tblSTUDENTS',
		'id'     => $student,
		'fields' => array(
			'Full Name'           => 'Ada Example-Nowak',
			'End Date'            => '2026-07-31',
			'Your field of study' => 'Design & Creative Media',
		),
	),
) );
ck( 'the start date that did not change is not written', array_key_exists( 'Start Date', writes_to( 'tblSTUDENTS' )[0]['fields'] ), false );

reset_world();
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada E' ) );
ck( 'a save that changes nothing writes nothing at all', $GLOBALS['writes'], array() );
ck( 'and says so', flash_status(), 'student-nothing' );


/* ---- the allowlist as a boundary ----------------------------------------- */

echo "\n=== A field outside the allowlist changes nothing ===\n";

reset_world();

// Every column section 7.8 names as deliberately absent, keyed exactly as this form keys
// its own: this is the request somebody who had read the source would send.
$forbidden = array(
	k( 'students', 'Status' )                     => 'Graduate',
	k( 'reports', 'Status' )                      => '150h',
	k( 'students', 'Total hours' )                => '150',
	k( 'reports', 'Hours' )                       => '150',
	k( 'students', 'Educational Institutions' )   => rid( 'INSTB' ),
	k( 'reports', 'Educational institution' )     => rid( 'INSTB' ),
	k( 'students', 'Mentor' )                     => rid( 'MENTOR' ),
	k( 'reports', 'Mentor' )                      => rid( 'MENTOR' ),
	k( 'students', 'Privacy Policy Compliance' )  => '1',
	k( 'reports', 'Grade' )                       => '100',
	k( 'reports', 'Post Reflection: 1' )          => 'https://example.test/post',
	k( 'students', 'Notes' )                      => 'A note the program wrote',
	k( 'students', 'Accessibility needs' )        => 'A disclosure the school never sees',
	k( 'students', 'Email' )                      => 'somebody-else@example.test',
	k( 'reports', 'Email' )                       => 'somebody-else@example.test',
);

save( 2, $report, $forbidden );

ck( 'not one write is made', $GLOBALS['writes'], array() );
ck( 'no request carries any of them', has( wp_json_encode_compat( $GLOBALS['http'] ), 'Graduate' ), false );
ck( 'the save reports that nothing changed rather than that something was refused', flash_status(), 'student-nothing' );
ck( 'and nothing was logged', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );

reset_world();
save( 2, $report, array_merge( $forbidden, array( k( 'students', 'End Date' ) => '2026-07-31' ) ) );
ck( 'a forbidden field alongside an allowed one is still dropped', writes_to( 'tblSTUDENTS' ), array(
	array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'End Date' => '2026-07-31' ) ),
) );
ck( 'and the allowed one still saves', flash_status(), 'student-saved' );

// The one branch no suite had ever executed: the change reached the base and the audit row
// would not insert. "Saved." over a change nobody can be held to is the sentence the log
// exists to prevent, so the reader is told the row is missing.
reset_world();
$GLOBALS['insert_fails'] = true;
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-08-31' ) );
$GLOBALS['insert_fails'] = false;
ck( 'a save whose audit row will not insert says so', flash_status(), 'student-unlogged' );
ck( 'after the change reached the base', writes_to( 'tblSTUDENTS' ), array(
	array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'End Date' => '2026-08-31' ) ),
) );
ck( 'and no row was logged', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );


/* ---- the fence ----------------------------------------------------------- */

echo "\n=== A member of another institution gets the one refusal, and no HTTP ===\n";

reset_world();
save( 3, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );

ck( 'nothing is written', $GLOBALS['writes'], array() );
ck( 'nothing is fetched either: the cheap decision refuses first', $GLOBALS['http'], array() );
ck( 'and the message is the policy\'s one refusal', flash_status(), 'student-refused' );
ck( 'byte for byte', WPCPM_Institution_Student_Form::messages()['student-refused'][1], WPCPM_Institution_Policy::refusal()->get_error_message() );

reset_world();
save( 3, rid( 'NOSUCH' ), array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'an unknown record reads exactly the same way', flash_status(), 'student-refused' );
ck( 'and costs nothing', $GLOBALS['http'], array() );

reset_world();
$GLOBALS['settled'] = array( $inst_b );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a member whose agreement is not settled is refused by the gate in the policy', flash_status(), 'student-refused' );
ck( 'without a request', $GLOBALS['http'], array() );

reset_world();
save( 1, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a program manager passes', flash_status(), 'student-saved' );

// Institutions release 1 (Review Focus 4): a tutor of the student's own, settled institution is refused
// the edit, with every field of the form posted and a valid nonce (this suite's stub grants it): the
// handler's one refusal, no request, no write, nothing stored.
reset_world();
$GLOBALS['users'][20]   = new WP_User( 20, 'A Tutor', 'tutor@example.test' );
$GLOBALS['members'][20] = array( $inst_a );
$GLOBALS['levels']      = array( 20 => 'tutor' );
$snapshot               = serialize( array( $GLOBALS['opts'], $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['umeta'][10] ) );
save( 20, $report, array( k( 'students', 'End Date' ) => '2026-07-31', k( 'students', 'Start Date' ) => '2026-01-31' ) );
ck( 'a tutor of the student\'s own institution is refused the edit with the one refusal', array( flash_status(), WPCPM_Institution_Student_Form::messages()['student-refused'][1] ), array( 'student-refused', WPCPM_Institution_Policy::refusal()->get_error_message() ) );
ck( 'and nothing was fetched, written to Airtable, stored or logged', array( $GLOBALS['http'], $GLOBALS['writes'], serialize( array( $GLOBALS['opts'], $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['umeta'][10] ) ) === $snapshot, WPCPM_Institution_Audit::entries_for( $inst_a ) ), array( array(), array(), true, array() ) );
$GLOBALS['levels'] = array();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'while a representative of the same school passes', flash_status(), 'student-saved' );


/* ---- the cross-field rules ----------------------------------------------- */

echo "\n=== The rules that need two cells ===\n";

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-01-01' ) );
ck( 'an end date before the stored start date is refused', $GLOBALS['writes'], array() );
// The pair is one period (1.123.58, IDB-12): both of its dates are refused, and named.
ck( 'and the message names both dates of the pair', array( flash_status(), flash_detail() ), array( 'student-rejected', 'Start date, End date.' ) );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2036-06-30' ) );
ck( 'an end date in 2036 is refused by max_days', $GLOBALS['writes'], array() );
ck( 'by name', flash_detail(), 'Start date, End date.' );

reset_world();
save( 2, $report, array( k( 'students', 'Full Name' ) => 'Ada Nowak', k( 'students', 'Start Date' ) => '2026-03-01', k( 'students', 'End Date' ) => '2026-02-01' ) );
// 1.123.58, IDB-12: the pair is one period, so a pair that breaks the rule writes neither date.
ck( 'the rule runs against what was just typed, and refuses the pair it makes', $GLOBALS['writes'], array(
	array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'Full Name' => 'Ada Nowak' ) ),
) );
ck( 'and the rest of the save still lands, naming both dates', array( flash_status(), flash_detail() ), array( 'student-partly', 'Start date, End date.' ) );

// A start date moved past the stored end date: the stored record keeps both, the form both typed, both marked.
reset_world();
$GLOBALS['umeta'][2] = array();
$id_start = 'wpcpm-student-' . k( 'students', 'Start Date' );
$id_end   = 'wpcpm-student-' . k( 'students', 'End Date' );
save( 2, $report, array( k( 'students', 'Start Date' ) => '2026-07-15', k( 'students', 'End Date' ) => '2026-06-30' ) );
$pair_status = flash_status();
$pair_form   = draw( 2, $report, $inst_a, 10 );
$pair_values = drawn_values( $pair_form );
/** One input's tag, by its id. */
function input_tag( $html, $id ) { return preg_match( '#<input\b[^>]*\bid="' . preg_quote( $id, '#' ) . '"[^>]*>#', (string) $html, $m ) ? $m[0] : ''; }
ck(
	'a start date moved past the stored end date writes neither date, keeps both typed and marks both',
	array(
		$pair_status,
		$GLOBALS['writes'],
		$GLOBALS['live_rows'][ $report ]['fields']['Start Date'],
		$GLOBALS['live_rows'][ $report ]['fields']['End Date'],
		$pair_values[ k( 'students', 'Start Date' ) ],
		$pair_values[ k( 'students', 'End Date' ) ],
		false !== strpos( input_tag( $pair_form, $id_start ), 'aria-invalid="true"' ),
		false !== strpos( input_tag( $pair_form, $id_end ), 'aria-invalid="true"' ),
		has( $pair_form, '<p class="wpcpm-field__problem" id="' . $id_start . '-problem">The start date has to come before the end date, and a placement cannot run longer than a year. Neither date was saved.</p>' ),
		has( $pair_form, '<p class="wpcpm-field__problem" id="' . $id_end . '-problem">Check this date against the start date. Neither date was saved.</p>' ),
	),
	array( 'student-rejected', array(), '2026-02-01', '2026-06-30', '2026-07-15', '2026-06-30', true, true, true, true )
);
ck(
	'each refused slot says its own reason at its field, and the summary counts them',
	array(
		substr_count( $pair_form, 'aria-invalid="true"' ),
		// An h3: the summary stands under the view's h2 with no heading between (Task 23, fix round 1).
		has( $pair_form, '<div class="wpcpm-errors" role="alert" tabindex="-1"><h3 class="wpcpm-errors__title">Two answers need a change</h3>' ),
		has( $pair_form, 'A date is written as YYYY-MM-DD, an end date has to be after the start date' ),
		has( $pair_form, 'Nothing was saved. What was refused: Start date, End date.' ),
	),
	array( 2, true, false, true )
);
ck( 'and the sentences are said once: the next drawing marks nothing', substr_count( draw( 2, $report, $inst_a, 10 ), 'aria-invalid' ), 0 );

reset_world();
save( 2, $report, array( k( 'students', 'Start Date' ) => '2025-01-01' ) );
ck( 'a start date moved more than a year before the stored end date refuses the pair too', array( flash_status(), $GLOBALS['writes'], flash_detail() ), array( 'student-rejected', array(), 'Start date, End date.' ) );

reset_world();
$GLOBALS['umeta'][2] = array();
save( 2, $report, array( k( 'students', 'Your field of study' ) => 'Underwater Basket Weaving', k( 'students', 'End Date' ) => '2026-06-31' ) );
$own_form = draw( 2, $report, $inst_a, 10 );
ck( 'a box refused for its own value says that, at its field', array(
	has( $own_form, 'id="' . $id_end . '-problem">A date is written as YYYY-MM-DD.</p>' ),
	has( $own_form, '-problem">The field of study has to be one of the program&#039;s own choices.</p>' ),
	has( $own_form, 'Two answers need a change' ),
), array( true, true, true ) );

reset_world();
save( 2, $report, array( k( 'students', 'Start Date' ) => '2026-01-01', k( 'students', 'End Date' ) => '2026-12-31' ) );
ck( 'a placement of just under a year is fine', flash_status(), 'student-saved' );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '' ) );
ck( 'an empty end date clears the column rather than being refused', writes_to( 'tblSTUDENTS' ), array(
	array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'End Date' => null ) ),
) );
ck( 'and it is a save, not a refusal', flash_status(), 'student-saved' );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-06-31' ) );
ck( 'a date that is not a day is refused', array( $GLOBALS['writes'], flash_status() ), array( array(), 'student-rejected' ) );

reset_world();
save( 2, $report, array( k( 'students', 'Your field of study' ) => 'Underwater Basket Weaving' ) );
ck( 'a choice the column does not offer is refused rather than invented', array( $GLOBALS['writes'], flash_detail() ), array( array(), 'Field of study.' ) );


/* ---- proving the Students row -------------------------------------------- */

echo "\n=== The Students row is proven, not assumed ===\n";

reset_world();
$GLOBALS['report_row']['Students'] = array( $student );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'the report\'s Students link is honoured first', writes_to( 'tblSTUDENTS' )[0]['id'], $student );
$fetches = 0;
foreach ( $GLOBALS['http'] as $call ) { if ( 'fetch' === $call[0] ) { $fetches++; } }
ck( 'and no address lookup is made when there is a link', $fetches, 0 );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
$formula = '';
foreach ( $GLOBALS['http'] as $call ) { if ( 'fetch' === $call[0] ) { $formula = $call[2]['formula']; } }
ck( 'with no link the address is used, folded on both sides', $formula, "LOWER({Email}) = 'ada@example.test'" );

reset_world();
$GLOBALS['students_rows'][] = array( 'id' => $dupe, 'fields' => array( 'Email' => 'ada@example.test' ) );
save(
	2,
	$report,
	array(
		k( 'reports', 'Name' )      => 'Ada Example-Nowak',
		k( 'students', 'End Date' ) => '2026-07-31',
	)
);
ck( 'an address on two rows writes nothing to the Students table', writes_to( 'tblSTUDENTS' ), array() );
ck( 'and the Students Reports half still saves', writes_to( 'tblREPORTS' ), array(
	array( 'table' => 'tblREPORTS', 'id' => $report, 'fields' => array( 'Name' => 'Ada Example-Nowak' ) ),
) );
ck( 'the message names the merge', flash_status(), 'student-merge' );
ck(
	'in as many words',
	has( WPCPM_Institution_Student_Form::messages()['student-merge'][1], 'an Administrator needs to merge them first' ),
	true
);
ck( 'and the audit row records only what landed', array_column( WPCPM_Institution_Audit::entries_for( $inst_a )[0]['data']['changes'], 'field' ), array( 'reports|Name' ) );

reset_world();
$GLOBALS['students_rows'][] = array( 'id' => $dupe, 'fields' => array( 'Email' => 'ada@example.test' ) );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'with nothing else to save the whole press says so', flash_status(), 'student-merge-only' );
ck( 'and writes nothing', $GLOBALS['writes'], array() );
ck( 'and logs nothing', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );

reset_world();
$GLOBALS['students_rows'] = array();
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada Example-Nowak', k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a student with no Students row at all is a different sentence', flash_status(), 'student-no-row' );
ck( 'and the reports half still saves', count( writes_to( 'tblREPORTS' ) ), 1 );

reset_world();
$GLOBALS['fetch_wp_error'] = true;
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a base that could not be read is not a half-save', array( $GLOBALS['writes'], flash_status() ), array( array(), 'student-unreadable' ) );


echo "\n=== And the row that is written is the one the claim proved ===\n";

reset_world();

// `claim()` read the live Students row and allowed the write on the link that row carries,
// so `$student` is the only Students record this request is authorized against. The report
// row, read from a cache that can be five minutes old, names another one. The second answer
// is a proof that failed, not a second address to write to.
$GLOBALS['report_row']['Students'] = array( $dupe );

save(
	2,
	$report,
	array(
		k( 'reports', 'Name' )      => 'Ada Example-Nowak',
		k( 'students', 'End Date' ) => '2026-07-31',
	)
);

ck( 'a Students row the claim did not prove is not written to', writes_to( 'tblSTUDENTS' ), array() );
ck( 'and is named in no request at all', has( wp_json_encode_compat( $GLOBALS['http'] ), $dupe ), false );
ck( 'the school is told the sentence it can act on', flash_status(), 'student-merge' );
ck( 'the Students Reports half still saves', count( writes_to( 'tblREPORTS' ) ), 1 );
ck( 'and the audit row names no Students record, because none was written', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['data']['students_record'], '' );

reset_world();
// The same disagreement down the address route, which is the one every claim takes today.
$GLOBALS['students_rows'] = array( array( 'id' => $dupe, 'fields' => array( 'Email' => 'ada@example.test' ) ) );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'an address answering with a different row is refused the same way', array( $GLOBALS['writes'], flash_status() ), array( array(), 'student-merge-only' ) );
ck( 'and logs nothing', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );

reset_world();
// The proof agreeing is the ordinary case, and it changes nothing about where the write goes.
$GLOBALS['live_rows'][ $report ]['id'] = $student;
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a proof that agrees writes to the record they both name', writes_to( 'tblSTUDENTS' )[0]['id'], $student );

reset_world();
$GLOBALS['refuse'] = array( 'tblSTUDENTS' );
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada Example-Nowak', k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a refused Students write after a good reports write says part landed', flash_status(), 'student-part-airtable' );
ck( 'and the audit row names only the half that did', array_column( WPCPM_Institution_Audit::entries_for( $inst_a )[0]['data']['changes'], 'field' ), array( 'reports|Name' ) );

reset_world();
$GLOBALS['refuse'] = array( 'tblSTUDENTS' );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a refused Students write with nothing else in the save says nothing was saved', flash_status(), 'student-airtable' );
ck( 'and logs nothing', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );

reset_world();
$GLOBALS['refuse'] = array( 'tblREPORTS' );
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada Example-Nowak', k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a refused reports write stops before the second one', writes_to( 'tblSTUDENTS' ), array() );
ck( 'and says nothing was saved', flash_status(), 'student-airtable' );


/* ---- the audit row ------------------------------------------------------- */

echo "\n=== One audit row, naming actor, field, both values and the ground ===\n";

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31', k( 'reports', 'Name' ) => 'Ada Example-Nowak' ) );

$entries = WPCPM_Institution_Audit::entries_for( $inst_a );
ck( 'exactly one row', count( $entries ), 1 );
$entry = $entries[0];
ck( 'filed under the institution the decision named', $entry['institution'], $inst_a );
ck( 'naming the actor', $entry['actor'], 2 );
ck( 'on the member ground', $entry['ground'], WPCPM_Institution_Audit::GROUND_MEMBER );
ck( 'against live evidence, because that is what claim() decided on', $entry['evidence'], WPCPM_Institution_Audit::EVIDENCE_LIVE );
ck( 'about the record that was edited', $entry['subject'], $report );
ck( 'with both values for each field', $entry['data']['changes'], array(
	array( 'field' => 'reports|Name', 'from' => 'Ada E', 'to' => 'Ada Example-Nowak' ),
	array( 'field' => 'students|End Date', 'from' => '2026-06-30', 'to' => '2026-07-31' ),
) );
ck( 'and the Students record it wrote to', $entry['data']['students_record'], $student );
ck( 'the message reads as a sentence', has( $entry['message'], 'End date: 2026-06-30 to 2026-07-31.' ), true );
ck( 'two fields at once is an edit', $entry['kind'], WPCPM_Institution_Student_Form::KIND_EDIT );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'the end date on its own is an extension', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['kind'], WPCPM_Institution_Student_Form::KIND_EXTEND );

reset_world();
save( 1, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a manager\'s save is logged as a manager\'s', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['ground'], WPCPM_Institution_Audit::GROUND_MANAGER );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-06-30' ) );
ck( 'a value saved as itself logs nothing', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );


echo "\n=== A save the log would refuse is a save that does not happen ===\n";

reset_world();

// The live Students row has lost its institution link. A member is refused outright by the
// policy, which has no ground for an institution-less subject; a manager passes, on the
// manager ground, with no institution named - and an audit row cannot be filed under one
// that does not exist.
$GLOBALS['live_rows'][ $report ]['fields']['Educational Institutions'] = array();

save( 1, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );

ck( 'a manager\'s write that could not be recorded is not made', $GLOBALS['writes'], array() );
ck( 'nothing is logged either, under this institution or any other', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );
ck( 'and the message says why', flash_status(), 'student-unfiled' );
ck( 'in words about the link, not about permission', has( WPCPM_Institution_Student_Form::messages()['student-unfiled'][1], 'not linked to any institution' ), true );

reset_world();
$GLOBALS['live_rows'][ $report ]['fields']['Educational Institutions'] = array();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a member never reaches it: the fence refuses them first', array( $GLOBALS['writes'], flash_status() ), array( array(), 'student-refused' ) );


/* ---- the three caches ---------------------------------------------------- */

echo "\n=== The four caches that would otherwise show yesterday ===\n";

reset_world();
save(
	2,
	$report,
	array(
		k( 'reports', 'Name' )                 => 'Ada Example-Nowak',
		k( 'students', 'End Date' )            => '2026-07-31',
		k( 'students', 'Your field of study' ) => 'Health & Medicine',
	)
);

ck( 'the report card\'s transient is forgotten', $GLOBALS['forgot'], array( $report ) );
ck( 'the cached program row is handed the mirrored columns', $GLOBALS['applied'], array(
	array(
		'user'  => 10,
		'cells' => array(
			'Name'                  => 'Ada Example-Nowak',
			'Internship End Date'   => '2026-07-31',
		),
	),
) );
// Spec 7.8's fourth invalidation. `Your field of study` has no reports-side column at all,
// so without this call the student's own card keeps last week's answer until a sync runs.
ck( 'and the Students-side columns, which no reports column carries', $GLOBALS['applied_student'], array(
	array(
		'user'  => 10,
		'cells' => array(
			'End Date'            => '2026-07-31',
			'Your field of study' => 'Health & Medicine',
		),
	),
) );
ck( 'the Students half is handed over first, so the reports Name wins a save that corrects both', $GLOBALS['apply_order'], array( 'student', 'report' ) );
$row = WPCPM_Roster_Index::rows( $inst_a )[ $student ];
ck( 'and the roster shows the change without a sync', array( $row['end'], $row['field_of_study'] ), array( '2026-07-31', 'Health & Medicine' ) );
ck( 'the roster\'s read time is left where it was, because the other rows are as old as they were', WPCPM_Roster_Index::read( $inst_a )['read'], 1756000000 );

reset_world();
save( 2, $report, array( k( 'students', 'Full Name' ) => 'Ada Nowak' ) );
ck( 'a corrected full name reaches the cached program row on its own', $GLOBALS['applied_student'], array(
	array( 'user' => 10, 'cells' => array( 'Full Name' => 'Ada Nowak' ) ),
) );
ck( 'and the reports-side map is handed nothing, having no column for it', $GLOBALS['applied'], array() );


/* ---- WPCPM_Roster_Index::update() on its own ----------------------------- */

echo "\n=== The roster index merge ===\n";

reset_world();
ck( 'an unknown institution writes nothing', WPCPM_Roster_Index::update( rid( 'NOPE' ), $student, array( 'end' => '2027-01-01' ) ), false );
ck( 'a record ID that is not one writes nothing', WPCPM_Roster_Index::update( $inst_a, 'not-a-record', array( 'end' => '2027-01-01' ) ), false );
ck( 'an unknown row writes nothing', WPCPM_Roster_Index::update( $inst_a, rid( 'GHOST' ), array( 'end' => '2027-01-01' ) ), false );
ck( 'a row with nothing to change writes nothing', WPCPM_Roster_Index::update( $inst_a, $student, array() ), false );
ck( 'a key the index does not hold writes nothing', WPCPM_Roster_Index::update( $inst_a, $student, array( 'accessibility' => 'no' ) ), false );
ck( 'and the row is untouched by any of them', WPCPM_Roster_Index::rows( $inst_a )[ $student ]['end'], '2026-06-30' );

ck( 'a named key merges', WPCPM_Roster_Index::update( $inst_a, $student, array( 'end' => '2027-01-01' ) ), true );
$row = WPCPM_Roster_Index::rows( $inst_a )[ $student ];
ck( 'and only that key moves', array( $row['end'], $row['name'], $row['status'] ), array( '2027-01-01', 'Ada Example', 'In Sensei' ) );

WPCPM_Roster_Index::update( $inst_a, $student, array( 'institution' => $inst_b, 'record_id' => $dupe, 'name' => 'Renamed' ) );
$row = WPCPM_Roster_Index::rows( $inst_a )[ $student ];
ck( 'the fence\'s anchor cannot be moved through here', array( $row['institution'], $row['record_id'], $row['name'] ), array( $inst_a, $student, 'Renamed' ) );
ck( 'and the row keeps its key', array_keys( WPCPM_Roster_Index::rows( $inst_a ) ), array( $student ) );


/* ---- the form ------------------------------------------------------------ */

echo "\n=== The form ===\n";

reset_world();
$html = draw( 2, $report, $inst_a, 10 );
ck( 'a member is drawn a form', has( $html, 'name="action" value="wpcpm_save_student"' ), true );
ck( 'keyed to the record it edits', has( $html, 'value="nonce-wpcpm_save_student_' . $report . '"' ), true );
ck( 'carrying the record', has( $html, 'name="record" value="' . $report . '"' ), true );

foreach ( array( 'reports|Name', 'students|Full Name', 'students|Start Date', 'students|End Date', 'students|Your field of study' ) as $slot ) {
	list( $table, $name ) = explode( '|', $slot );
	ck( "the control for $slot is drawn", has( $html, 'name="student[' . k( $table, $name ) . ']"' ), true );
}

ck( 'the dates are date controls', 2, substr_count( $html, 'type="date"' ) );

// **The form is drawn from the institution the FENCE names, not the one the card came from.**
// The handler builds its diff baseline the same way, and the two have to be the same question:
// a form filled from one roster and compared against another counts every cell where the two
// have drifted as a change the reader made, and writes it over the live row on a save nobody
// meant to make. Two rosters that disagree about the same student are seeded here to say so.
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_b ) ] = array(
	'v'    => 1,
	'read' => 1756000000,
	'rows' => array(
		$student => array(
			'record_id'      => $student,
			'name'           => 'Ada Example',
			'email'          => 'ada@example.test',
			'status'         => 'In Sensei',
			'institution'    => $inst_b,
			'start'          => '2026-02-01',
			'end'            => '2030-01-01',
			'field_of_study' => 'Technology & Engineering',
			'user_id'        => 10,
			'reports'        => array( $report ),
		),
	),
);

$other = draw( 2, $report, $inst_b, 10 );

ck( 'drawn from the roster the fence names, whatever roster the card says it came from', array(
	has( $other, 'value="2026-06-30"' ),
	has( $other, 'value="2030-01-01"' ),
), array( true, false ) );

unset( $GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_b ) ] );
ck( 'the values come from the caches', has( $html, 'value="2026-06-30"' ), true );
ck( 'the field of study is a list of the program\'s own choices', has( $html, '<option value="Health &amp; Medicine">' ), true );
ck( 'nothing the student told the program in confidence is on the form', has( $html, 'A disclosure the school never sees' ), false );

$refused = draw( 3, $report, $inst_a, 10 );
ck( 'a member of another institution is drawn nothing at all', $refused, '' );

// The outcome of the last save is printed inside the form, in a paragraph of the class the student card
// looks for to open its folded section (a sentence inside a closed one would be read by nobody). Renaming
// the class here without the card would hide it again, so the real form is pinned to the constant the card
// reads. A reader of its own, so the sentence drawn is the one set for it and no other reader's.
$GLOBALS['users'][4]   = new WP_User( 4, 'C Member', 'c@example.test' );
$GLOBALS['members'][4] = array( $inst_a );
WPCPM_Flash::set( 'institution_student', array( 'status' => 'student-saved', 'detail' => '', 'record' => $report ), 4 );
$said = draw( 4, $report, $inst_a, 10 );

ck( 'the class the card opens its folded section for is a constant of the form', WPCPM_Institution_Student_Form::CLASS_MESSAGE, 'wpcpm-institution__edit-message' );
ck( 'and the real form prints a save\'s outcome in a paragraph of exactly that class',
	has( $said, '<p class="' . WPCPM_Institution_Student_Form::CLASS_MESSAGE . ' ' . WPCPM_Institution_Student_Form::CLASS_MESSAGE . '--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Saved. The change is in the program records and on your roster.</p>' ), true );
ck( 'while a form with nothing to say prints none', has( draw( 2, $report, $inst_a, 10 ), WPCPM_Institution_Student_Form::CLASS_MESSAGE ), false );
ck( 'and the student card reads the constant, not the string', array(
	false !== strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-view.php' ), 'WPCPM_Institution_Student_Form::CLASS_MESSAGE' ),
	false !== strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-view.php' ), "'wpcpm-institution__edit-message'" ),
), array( true, false ) );

// The form is drawn with the shared parts (Task 16): the one class of its own it still prints is the outcome's, the
// class the student card opens its folded section for (above); every other class is a part's.
$form_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php' );
preg_match_all( '/class="([^"]+)"/', $form_source, $class_lists );

$printed = array( WPCPM_Institution_Student_Form::CLASS_MESSAGE => true );

foreach ( $class_lists[1] as $list ) {
	foreach ( preg_split( '/\s+/', $list ) as $class ) {
		if ( 0 === strpos( $class, 'wpcpm-' ) ) {
			$printed[ $class ] = true;
		}
	}
}

$printed = array_keys( $printed );
sort( $printed );

ck( 'the form prints no class of its own but its outcome\'s', $printed, array( 'wpcpm-institution__edit-message' ) );
ck( 'and so is a reader whose student has no report record', draw( 2, '', $inst_a, 10 ), '' );

$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $dupe ] = array(
	'record_id'   => $dupe,
	'name'        => 'Ada Example',
	'email'       => 'ada@example.test',
	'email_key'   => 'ada@example.test',
	'institution' => $inst_a,
	'user_id'     => 0,
);

$twice = draw( 2, $report, $inst_a, 10 );
ck( 'a student on two roster rows has the Students half switched off', 4, preg_match_all( '/<(?:input|select)\b[^>]*\sdisabled\b/', $twice ) );
ck( 'and is told why', has( $twice, 'An Administrator needs to merge them first.' ), true );
ck( 'while the name on the report record is still editable', has( $twice, 'name="student[' . k( 'reports', 'Name' ) . ']" maxlength="200" value="Ada E"' ), true );


echo "\n=== The form and the handler compare against the same values ===\n";

reset_world();

// The two caches the form draws from say one thing and the live Students row says another,
// which is the ordinary state of a base people and automations write between two syncs.
$GLOBALS['live_rows'][ $report ]['fields']['Full Name']           = 'Ada Nowak';
$GLOBALS['live_rows'][ $report ]['fields']['End Date']            = '2026-08-15';
$GLOBALS['live_rows'][ $report ]['fields']['Your field of study'] = 'Health & Medicine';
$GLOBALS['report_row']['Name']                                    = 'Ada Nowak';

$posted = drawn_values( draw( 2, $report, $inst_a, 10 ) );

ck( 'the form is drawn from the caches, live row or no live row', $posted, array(
	k( 'reports', 'Name' )                 => 'Ada E',
	k( 'students', 'Full Name' )           => 'Ada Example',
	k( 'students', 'Start Date' )          => '2026-02-01',
	k( 'students', 'End Date' )            => '2026-06-30',
	k( 'students', 'Your field of study' ) => 'Technology & Engineering',
) );

save( 2, $report, $posted );

ck( 'a form posted back untouched writes nothing, however far the live row has moved', $GLOBALS['writes'], array() );
ck( 'and says nothing changed rather than claiming a save', flash_status(), 'student-nothing' );
ck( 'and logs nothing', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );
ck( 'and touches none of the cached copies', array( $GLOBALS['applied'], $GLOBALS['applied_student'] ), array( array(), array() ) );

$posted[ k( 'students', 'End Date' ) ] = '2026-09-30';
save( 2, $report, $posted );

ck( 'the one control the reader did change is the only cell written', writes_to( 'tblSTUDENTS' ), array(
	array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'End Date' => '2026-09-30' ) ),
) );
ck( 'and nothing goes to the reports row, whose cached Name was posted back as drawn', writes_to( 'tblREPORTS' ), array() );
// The two questions are answered from two places on purpose: what the person changed comes
// from the form, what the write replaced comes from the base.
ck( 'the audit row names the value the write replaced, not the one the form showed', WPCPM_Institution_Audit::entries_for( $inst_a )[0]['data']['changes'], array(
	array( 'field' => 'students|End Date', 'from' => '2026-08-15', 'to' => '2026-09-30' ),
) );

reset_world();
$GLOBALS['live_rows'][ $report ]['fields']['End Date'] = '2026-09-30';
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-09-30' ) );
ck( 'a value corrected to exactly what the base already holds writes nothing', $GLOBALS['writes'], array() );
ck( 'and logs no row saying a value became itself', WPCPM_Institution_Audit::entries_for( $inst_a ), array() );

reset_world();

// The far end of the same rule. Neither cache holds anything for this student yet - a roster
// row the sync has not written and an account whose program row is empty - so every control
// is drawn blank while the live Students row is full. Reading those blanks as answers would
// clear the record on a press that changed nothing.
$GLOBALS['umeta'][10]['wpcpm_student_program'] = array();
// Read time in the future of every edit this suite made, because write_all() now keeps a row
// touched after the run began (a school's edit must survive a sync that started before it);
// a run that read after those edits replaces the roster wholesale, which is the case here.
// Five arguments: the call used to pass six, and the stray one landed in $read as 0, which
// nothing noticed until write_all() started keeping rows touched after the read.
WPCPM_Roster_Index::write_all( array( $inst_a => array() ), array(), array( $inst_a => array() ), array(), time() + 60 );

$posted = drawn_values( draw( 2, $report, $inst_a, 10 ) );

ck( 'every control is drawn blank', array_values( array_unique( $posted ) ), array( '' ) );

save( 2, $report, $posted );

ck( 'and pressing Save on them clears nothing', $GLOBALS['writes'], array() );
ck( 'and says nothing changed', flash_status(), 'student-nothing' );


echo "\n=== A stored value the program no longer offers ===\n";

reset_world();
WPCPM_Roster_Index::update( $inst_a, $student, array( 'field_of_study' => 'Underwater Basket Weaving' ) );
$GLOBALS['live_rows'][ $report ]['fields']['Your field of study'] = 'Underwater Basket Weaving';

$html = draw( 2, $report, $inst_a, 10 );

ck( 'it is shown selected and carrying itself, not an empty value', has( $html, '<option value="Underwater Basket Weaving" selected>' ), true );
ck( 'and named for what it is', has( $html, 'not one of the program' ), true );

$posted = drawn_values( $html );
ck( 'so the control posts the stored value back', $posted[ k( 'students', 'Your field of study' ) ], 'Underwater Basket Weaving' );

save( 2, $report, $posted );

ck( 're-saving the card refuses it rather than clearing the column', $GLOBALS['writes'], array() );
ck( 'by name', array( flash_status(), flash_detail() ), array( 'student-rejected', 'Field of study.' ) );
ck( 'and the roster still says what it said', WPCPM_Roster_Index::rows( $inst_a )[ $student ]['field_of_study'], 'Underwater Basket Weaving' );


/* ---- what a refused post keeps -------------------------------------------- */

echo "\n=== A refused post keeps what was typed ===\n";

// The approved design's section 3.3: a refused post keeps what was typed, as the plugin's other forms do. What
// the post asked to change and did not save comes back in its box as it was typed, for the account that typed
// it and for the one drawing of the form that follows; what was saved comes back as the program records hold it.
reset_world();
$GLOBALS['users'][5]   = new WP_User( 5, 'D Member', 'd@example.test' );
$GLOBALS['members'][5] = array( $inst_a );
$typed_channel         = WPCPM_Typed_Text::KEPT_CHANNEL . 'student:' . $report;

save( 2, $report, array( k( 'students', 'Full Name' ) => '  Ada Nowak  ', k( 'students', 'End Date' ) => '2036-06-30' ) );
ck( 'an end date more than a year after the start is refused by name, with the start date of its pair, and the full name beside it saved', array( flash_status(), flash_detail(), writes_to( 'tblSTUDENTS' ) ), array(
	'student-partly',
	'Start date, End date.',
	array( array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'Full Name' => 'Ada Nowak' ) ) ),
) );
ck( 'what was typed waits for this account\'s next drawing of the form, and for no other account', array( isset( $GLOBALS['umeta'][2]['wpcpm_flash'][ $typed_channel ] ), isset( $GLOBALS['umeta'][5]['wpcpm_flash'][ $typed_channel ] ) ), array( true, false ) );

$colleague = drawn_values( draw( 5, $report, $inst_a, 10 ) );
$kept_form = draw( 2, $report, $inst_a, 10 );
$kept      = drawn_values( $kept_form );
ck( 'a colleague drawing the same student reads the program records', $colleague[ k( 'students', 'End Date' ) ], '2026-06-30' );
ck( 'the refused end date comes back as it was typed, and the saved full name as it is stored', array( $kept[ k( 'students', 'End Date' ) ], $kept[ k( 'students', 'Full Name' ) ] ), array( '2036-06-30', 'Ada Nowak' ) );
ck( 'under the sentence that names what was refused', 1 === preg_match( '#<p class="wpcpm-institution__edit-message wpcpm-institution__edit-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Saved, except for the following\. [^<]*End date\.</p>#', $kept_form ), true );
ck( 'once: the next drawing is the program records again', array( drawn_values( draw( 2, $report, $inst_a, 10 ) )[ k( 'students', 'End Date' ) ], isset( $GLOBALS['umeta'][2]['wpcpm_flash'][ $typed_channel ] ) ), array( '2026-06-30', false ) );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-01-01' ) );
ck( 'a refused post that saved nothing keeps its typing too', isset( $GLOBALS['umeta'][2]['wpcpm_flash'][ $typed_channel ] ), true );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'and the next post that saves forgets it before anything is drawn', array( flash_status(), isset( $GLOBALS['umeta'][2]['wpcpm_flash'][ $typed_channel ] ) ), array( 'student-saved', false ) );
ck( 'so the form shows what was saved and not what an earlier refusal kept', drawn_values( draw( 2, $report, $inst_a, 10 ) )[ k( 'students', 'End Date' ) ], '2026-07-31' );

reset_world();
$GLOBALS['refuse'] = array( 'tblSTUDENTS' );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
$refused_status = flash_status();
ck( 'a change the program records refused comes back as typed', array( $refused_status, drawn_values( draw( 2, $report, $inst_a, 10 ) )[ k( 'students', 'End Date' ) ] ), array( 'student-airtable', '2026-07-31' ) );

reset_world();
$GLOBALS['students_rows'][] = array( 'id' => $dupe, 'fields' => array( 'Email' => 'ada@example.test' ) );
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada Example-Nowak', k( 'students', 'End Date' ) => '2026-07-31' ) );
$merge_status = flash_status();
$merged       = drawn_values( draw( 2, $report, $inst_a, 10 ) );
ck( 'a date the site could not file comes back as typed', array( $merge_status, $merged[ k( 'students', 'End Date' ) ] ), array( 'student-merge', '2026-07-31' ) );

reset_world();
save( 3, $report, array( k( 'students', 'End Date' ) => '2036-06-30' ) );
ck( 'a post the fence refuses keeps nothing', array( flash_status(), isset( $GLOBALS['umeta'][3]['wpcpm_flash'][ $typed_channel ] ) ), array( 'student-refused', false ) );

/* ---- the words a school reads -------------------------------------------- */

echo "\n=== The form says nothing in the base's words ===\n";

// The form is drawn on a school's student card, and a school's pages name no table, row or record kind of the
// base (`bin/stubs/internal-words.php`): the label is the Student Report Card's, and the sentences speak of
// the program's records. Drawn for real in each state a save can leave it in.
/** A page's words: tags gone, entities read, space folded. */
function form_words( $html ) { return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', (string) $html ) ), ENT_QUOTES ) ) ); }

$drawn_states = array();

reset_world();
$drawn_states['untouched'] = draw( 2, $report, $inst_a, 10 );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
$drawn_states['saved'] = draw( 2, $report, $inst_a, 10 );

reset_world();
save( 2, $report, array( k( 'students', 'Start Date' ) => '2026-03-01', k( 'students', 'End Date' ) => '2026-02-01' ) );
$drawn_states['half-saved'] = draw( 2, $report, $inst_a, 10 );

reset_world();
$GLOBALS['students_rows'][] = array( 'id' => $dupe, 'fields' => array( 'Email' => 'ada@example.test' ) );
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada Example-Nowak', k( 'students', 'End Date' ) => '2026-07-31' ) );
$drawn_states['half-saved, the dates unfiled'] = draw( 2, $report, $inst_a, 10 );

reset_world();
$GLOBALS['students_rows'] = array();
save( 2, $report, array( k( 'reports', 'Name' ) => 'Ada Example-Nowak', k( 'students', 'End Date' ) => '2026-07-31' ) );
$drawn_states['half-saved, no entry for the dates'] = draw( 2, $report, $inst_a, 10 );

reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2036-06-30' ) );
$drawn_states['refused'] = draw( 2, $report, $inst_a, 10 );

reset_world();
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $dupe ] = array(
	'record_id'   => $dupe,
	'name'        => 'Ada Example',
	'email'       => 'ada@example.test',
	'email_key'   => 'ada@example.test',
	'institution' => $inst_a,
	'user_id'     => 0,
);
$drawn_states['duplicate'] = draw( 2, $report, $inst_a, 10 );

$expected_states = array( 'untouched', 'saved', 'half-saved', 'half-saved, the dates unfiled', 'half-saved, no entry for the dates', 'refused', 'duplicate' );
ck( 'every state is drawn, each with its outcome where a save left one', array( array_keys( array_filter( $drawn_states, 'strlen' ) ), substr_count( implode( '', $drawn_states ), 'class="' . WPCPM_Institution_Student_Form::CLASS_MESSAGE . ' ' ) ), array( $expected_states, 5 ) );
ck( 'the duplicate state draws its note', has( $drawn_states['duplicate'], 'An Administrator needs to merge them first.' ), true );

$base_words = array();
$data_words = array();
foreach ( $drawn_states as $state => $html ) {
	if ( array() !== internal_words( $html ) ) {
		$base_words[ $state ] = internal_words( $html );
	}
	if ( preg_match_all( '/\b(rows?|tables?)\b/i', form_words( $html ), $found ) ) {
		$data_words[ $state ] = $found[0];
	}
}
ck( 'no state of the form holds a word a school is not meant to read', $base_words, array() );
ck( 'nor names a row or a table', $data_words, array() );

$sentences = array_merge( array_column( WPCPM_Institution_Student_Form::messages(), 1 ), array_values( WPCPM_Institution_Student_Form::labels() ) );
$said      = array();
foreach ( $sentences as $sentence ) {
	if ( array() !== internal_words( $sentence ) || preg_match( '/\b(rows?|tables?)\b/i', $sentence ) ) {
		$said[] = $sentence;
	}
}
ck( 'and neither does any sentence or label it can say', $said, array() );
ck( 'the name it corrects is the Student Report Card\'s, in the product\'s full name', WPCPM_Institution_Student_Form::labels()['reports|Name'], 'Name on the Student Report Card' );

/* ---- the order, and the file --------------------------------------------- */

echo "\n=== The order is the security ===\n";

$src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php' );
$handler = substr( $src, (int) strpos( $src, 'public static function handle_save' ) );

ck( 'the nonce is checked before claim() makes a request', before( $handler, 'check_admin_referer', 'WPCPM_Institution_Roster::claim' ), true );
ck( 'the record is read to key the token and nothing happens to it first', before( $handler, "WPCPM_Request::posted_text( 'record' )", 'check_admin_referer' ), true );
ck( 'and the reason is written down', has( $src, 'cross-site POST must not be able to cause one' ), true );
ck( 'claim() comes before anything is read out of the request', before( $handler, 'WPCPM_Institution_Roster::claim', 'self::posted()' ), true );
ck( 'the scope narrows the accepted cells before they are written', before( $handler, 'WPCPM_Institution_Policy::scope', '$airtable->update_records' ), true );
ck( 'the action asked for is the edit action', has( $handler, 'WPCPM_Institution_Policy::ACT_EDIT_STUDENT' ), true );
ck( 'and the claim is on the report record', has( $handler, 'WPCPM_Institution_Roster::TYPE_REPORT' ), true );

ck( 'the walk is over the allowlist and never over what was posted', has( $src, 'foreach ( self::fields() as $table => $columns )' ), true );
ck( 'no institution ID is compared with === in the class', preg_match( '/===\s*\$institution|\$institution\s*===/', $src ), 0 );
ck( 'the withheld column is named nowhere in the class', has( $src, 'Accessibility needs' ), false );

// The Students record is taken from the claim, once, and the second resolution is only ever
// compared with it. An assignment from `students_row_for()` is the bug this pins shut.
ck( 'the record written is read off the claim', has( $handler, '$claim[\'record\'][\'id\']' ), true );
ck( 'and no second resolution is ever assigned to it', preg_match( '/\$students_id\s*=\s*\(string\)\s*\$/', $handler ), 0 );
// Three readers of one method: the form, the handler, and the freeze's keeping, which keeps only what was changed.
ck( 'the form, the handler and the freeze\'s keeping read their values from one method', 3, substr_count( $src, 'self::current(' ) );

/*
 * Every outcome the handler can redirect with has words on the other side.
 *
 * The slugs travel as strings and two of them are built at the call site out of `$blocked`,
 * so a new one costs nothing to add and prints nothing at all when `messages()` has no entry
 * for it - a save that redirects in silence is the one failure a person cannot report.
 */
$slugs = array();

preg_match_all( "/'(student-[a-z-]+)'/", $src, $found );

foreach ( $found[1] as $slug ) {
	$slugs[ $slug ] = true;
}

foreach ( array( 'merge', 'no-row' ) as $blocked ) {
	$slugs[ 'student-' . $blocked ]            = true;
	$slugs[ 'student-' . $blocked . '-only' ] = true;
}

ck( 'every outcome slug the class names has words', array_values( array_diff( array_keys( $slugs ), array_keys( WPCPM_Institution_Student_Form::messages() ) ) ), array() );
ck( 'and there are no words for an outcome nothing can reach', array_values( array_diff( array_keys( WPCPM_Institution_Student_Form::messages() ), array_keys( $slugs ) ) ), array() );

$GLOBALS['hooks'] = array();
WPCPM_Institution_Student_Form::init();
ck( 'the one handler is registered', $GLOBALS['hooks'], array( 'admin_post_wpcpm_save_student' ) );

$dashes = array();

foreach ( array(
	'includes/modules/class-wpcpm-institution-student-form.php',
	'includes/class-wpcpm-field-value.php',
	'includes/class-wpcpm-roster-index.php',
	'bin/test-institution-student-form.php',
) as $rel ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) ) {
		$dashes[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in any of the four files', $dashes, array() );

/* ---- the form on the parts (Institution Dashboard, Task 16) --------------- */

echo "\n=== The form on the parts (Institution Dashboard, Task 16) ===\n";


/**
 * What each drawn form posts, as a browser posts it: its method and address, then every input, select and named button
 * that is not disabled, as `name=value` (a select by its selected option, or its first), sorted; and whether it locks at
 * its press saying it is saving.
 *
 * @param string $html Drawn markup.
 * @return array[]
 */
function posted_forms( $html ) {
	$attr  = static function ( $tag, $name ) {
		return preg_match( '/\s' . $name . '="([^"]*)"/', $tag, $m ) ? $m[1] : null;
	};
	$forms = array();
	preg_match_all( '#<form\b([^>]*)>(.*?)</form>#s', (string) $html, $found, PREG_SET_ORDER );
	foreach ( $found as $form ) {
		$fields = array();
		preg_match_all( '#<(input|button)\b([^>]*)>#', $form[2], $controls, PREG_SET_ORDER );
		foreach ( $controls as $control ) {
			if ( null === $attr( $control[2], 'name' ) || 1 === preg_match( '/\sdisabled\b/', $control[2] ) ) {
				continue;
			}
			$fields[] = $attr( $control[2], 'name' ) . '=' . (string) $attr( $control[2], 'value' );
		}
		preg_match_all( '#<select\b([^>]*)>(.*?)</select>#s', $form[2], $selects, PREG_SET_ORDER );
		foreach ( $selects as $select ) {
			if ( 1 === preg_match( '/\sdisabled\b/', $select[1] ) ) {
				continue;
			}
			preg_match_all( '#<option\b([^>]*)>#', $select[2], $options, PREG_SET_ORDER );
			$chosen = isset( $options[0] ) ? (string) $attr( $options[0][1], 'value' ) : '';
			foreach ( $options as $option ) {
				if ( 1 === preg_match( '/\sselected\b/', $option[1] ) ) {
					$chosen = (string) $attr( $option[1], 'value' );
					break;
				}
			}
			$fields[] = $attr( $select[1], 'name' ) . '=' . $chosen;
		}
		sort( $fields );
		$forms[] = array(
			'method' => (string) $attr( $form[1], 'method' ),
			'action' => (string) $attr( $form[1], 'action' ),
			'fields' => $fields,
			'busy'   => 1 === preg_match( '/\sdata-wpcpm-once\b/', $form[1] ) && 'Saving...' === $attr( $form[1], 'data-wpcpm-busy' ),
		);
	}
	return $forms;
}

/**
 * Each refused box: its id, whether it says so (`aria-invalid`), the sentence under it and the summary's link to it.
 *
 * @param string $html Drawn markup.
 * @return array
 */
function refusals( $html ) {
	$out = array();
	preg_match_all( '#<p class="wpcpm-field__problem" id="([^"]+)-problem">([^<]*)</p>#', (string) $html, $found, PREG_SET_ORDER );
	foreach ( $found as $problem ) {
		$out[ $problem[1] ] = array(
			1 === preg_match( '#<(?:input|select)\b[^>]*\sid="' . preg_quote( $problem[1], '#' ) . '"[^>]*\saria-invalid="true"[^>]*\saria-describedby="' . preg_quote( $problem[1], '#' ) . '-problem"#', (string) $html ),
			$problem[2],
			false !== strpos( (string) $html, 'href="#' . $problem[1] . '"' ),
		);
	}
	ksort( $out );
	return $out;
}

/**
 * The form in each case the suite pins: a member's, a refused post with its typing kept, a student on two roster rows, a
 * stored value the program no longer offers, and the sentence of a save.
 *
 * @return string[] Drawn markup, by case.
 */
function form_cases() {
	global $report, $inst_a, $student, $dupe;
	$cases = array();

	reset_world();
	$cases['member'] = draw( 2, $report, $inst_a, 10 );

	reset_world();
	save( 2, $report, array( k( 'students', 'Full Name' ) => '  Ada Nowak  ', k( 'students', 'End Date' ) => '2036-06-30', k( 'reports', 'Name' ) => 'Ada & <b>Q&amp;A</b>' ) );
	$cases['refused, typing kept'] = draw( 2, $report, $inst_a, 10 );

	reset_world();
	$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $dupe ] = array(
		'record_id'   => $dupe,
		'name'        => 'Ada Example',
		'email'       => 'ada@example.test',
		'email_key'   => 'ada@example.test',
		'institution' => $inst_a,
		'user_id'     => 0,
	);
	$cases['two roster rows'] = draw( 2, $report, $inst_a, 10 );

	reset_world();
	WPCPM_Roster_Index::update( $inst_a, $student, array( 'field_of_study' => 'Underwater Basket Weaving' ) );
	$cases['a stored value no longer offered'] = draw( 2, $report, $inst_a, 10 );

	reset_world();
	save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
	$cases['saved'] = draw( 2, $report, $inst_a, 10 );

	return $cases;
}

$form_digest = static function ( array $cases ) {
	return array_map(
		static function ( $html ) {
			return md5( $html );
		},
		$cases
	);
};

// What the old form posted, read from the class at db850661 (the last commit that drew it) before it was deleted
// (Task 23): a digest of every case's posted forms, the refused case's refusals and its posted fields, and for each
// reader whether a form was drawn and a digest of what it posted. The parts are held to them.
$old_posted        = '7b5b19a4abc57c7bede54b89c875118a';
$old_refusals      = '99aa7cb648f50a83ca271ec25a75b487';
$old_refused_posts = '1d6c75a6dd12edf8a42e6f34774eddce';
$old_none          = '40cd750bba9870f18aada2478b24840a';
$old_who           = array(
	1  => array( false, '123e370d7aa511f116ea11dca40fab96' ),
	2  => array( false, '123e370d7aa511f116ea11dca40fab96' ),
	3  => array( true, $old_none ),
	4  => array( true, $old_none ),
	10 => array( true, $old_none ),
	20 => array( true, $old_none ),
);
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'institution' );
$new_form = form_cases();
WPCPM_UI::leave();

$nf = $new_form['member'];
ck( 'on the parts: today\'s lede as the intro, then the one form, with no card, heading or class of the old form', array(
	0 === strpos( $nf, '<p class="wpcpm-ui-intro">These five details are yours to correct.' ),
	has( $nf, '<form method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Saving...">' ),
	substr( $nf, -strlen( '</form>' ) ),
	has( $nf, 'wpcpm-institution__' ),
	has( $nf, '<h3' ),
	has( $nf, '<section' ),
	has( $nf, 'wpcpm-button' ),
), array( true, true, '</form>', false, false, false, false ) );
// Gate B, B8: the page's content runs through wptexturize, which prints " - " as an en dash and "--" as one too; the
// owner's rule is no em or en dash in anything the product prints, so the intro holds neither.
ck( 'the intro holds no spaced hyphen or double hyphen, which the site would print as a dash', preg_match( '/(^|\s)-(\s|$)|--/', wp_strip_all_tags_compat( $nf ) ), 0 );
ck( 'five fields, label above: the two names text boxes with today\'s length, the two dates 200px date boxes, Field of study a select, today\'s ids and names', array(
	substr_count( $nf, '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-student-' ),
	has( $nf, '<input type="text" class="wpcpm-ui-field__control" id="wpcpm-student-' . k( 'reports', 'Name' ) . '" name="student[' . k( 'reports', 'Name' ) . ']" maxlength="200" value="Ada E">' ),
	substr_count( $nf, '<input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="wpcpm-student-' ),
	has( $nf, '<select class="wpcpm-ui-field__control wpcpm-ui-field__control--select" id="wpcpm-student-' . k( 'students', 'Your field of study' ) . '" name="student[' . k( 'students', 'Your field of study' ) . ']">' ),
	has( $nf, '<option value="">Not set</option>' ),
), array( 5, true, 2, true, true ) );
ck( 'Save changes, primary, in an action row', has( $nf, '<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn">Save changes</button></div></form>' ), true );
ck( 'every case posts what the old form posted, field by field: method, address, every enabled box\'s name and value, the nonce\'s action, the referer', md5( serialize( array_map( 'posted_forms', $new_form ) ) ), $old_posted );
$sorted = static function ( array $list ) {
	sort( $list );
	return $list;
};
ck( 'which is the action, the record, the nonce keyed to it, the referer and the five boxes', posted_forms( $nf )[0]['fields'] ?? array(), $sorted( array(
	'_wp_http_referer=/institution-dashboard/?wpcpm_view=students&amp;wpcpm_institution_student=10',
	'_wpnonce=nonce-wpcpm_save_student_' . $report,
	'action=wpcpm_save_student',
	'record=' . $report,
	'student[' . k( 'reports', 'Name' ) . ']=Ada E',
	'student[' . k( 'students', 'End Date' ) . ']=2026-06-30',
	'student[' . k( 'students', 'Full Name' ) . ']=Ada Example',
	'student[' . k( 'students', 'Start Date' ) . ']=2026-02-01',
	'student[' . k( 'students', 'Your field of study' ) . ']=Technology &amp; Engineering',
) ) );
ck( 'the referer is in the markup it draws', substr_count( $nf, 'name="_wp_http_referer"' ), 1 );

$nr = $new_form['refused, typing kept'];
ck( 'a refused post: today\'s sentence as the shared message, alerting and the focus target, the summary over the fields, each refusal tied to its box, as the old form ties it', array(
	1 === preg_match( '#<p class="wpcpm-institution__edit-message wpcpm-institution__edit-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Saved, except for the following\. [^<]*End date\.</p>#', $nr ),
	has( $nr, 'class="wpcpm-form-errors' ) || has( $nr, 'wpcpm-errors' ) || has( $nr, '<h4' ),
	md5( serialize( refusals( $nr ) ) ),
	count( refusals( $nr ) ) > 0,
), array( true, true, $old_refusals, true ) );
ck( 'and the refused box keeps what was typed, an entity typed out kept as typed', array(
	has( $nr, 'value="2036-06-30"' ),
	md5( serialize( posted_forms( $nr ) ) ),
), array( true, $old_refused_posts ) );
ck( 'the sentence carries the class the card opens its fold on', has( $nr, WPCPM_Institution_Student_Form::CLASS_MESSAGE ), true );

$nt = $new_form['two roster rows'];
ck( 'a student on two roster rows: the four Students boxes drawn disabled, the name on the Student Report Card editable, today\'s note', array(
	substr_count( $nt, ' disabled' ),
	has( $nt, 'name="student[' . k( 'reports', 'Name' ) . ']" maxlength="200" value="Ada E">' ),
	has( $nt, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">This student has more than one entry in the program&#039;s records, so the site cannot tell which of them a change belongs to. An Administrator needs to merge them first. The name on the Student Report Card can still be corrected.</p>' ),
), array( 4, true, true ) );
ck( 'a stored value no longer offered: shown, selected, carrying itself, named for what it is', has( $new_form['a stored value no longer offered'], '<option value="Underwater Basket Weaving" selected>Underwater Basket Weaving (not one of the program&#039;s choices)</option>' ), true );
ck( 'a save\'s sentence is the dashboards\' shared message in today\'s class: polite, and the focus target', has( $new_form['saved'], '<p class="wpcpm-institution__edit-message wpcpm-institution__edit-message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Saved.' ), true );

// Ruling 3 of the dispatch: the same readers are drawn the same form, or nothing, as the old form drew.
$who = array();
foreach ( array( 1, 2, 3, 4, 10, 20 ) as $viewer ) {
	reset_world();
	$GLOBALS['users'][20]   = new WP_User( 20, 'A Tutor', 'tutor@example.test' );
	$GLOBALS['members'][20] = array( $inst_a );
	$GLOBALS['levels']      = array( 20 => 'tutor' );
	WPCPM_UI::enter( 'institution' );
	$new_one = draw( $viewer, $report, $inst_a, 10 );
	WPCPM_UI::leave();
	$GLOBALS['levels'] = array();
	$who[ $viewer ]    = array( '' === $new_one, md5( serialize( posted_forms( $new_one ) ) ) );
}
WPCPM_UI::set_live( null );
ck( 'every reader is drawn the form the old form drew, or nothing where it drew nothing', $who, $old_who );
$form_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php' );
ck( 'the rules for which boxes are drawn and enabled, and which hidden fields the form carries, are written once', array(
	substr_count( $form_src, "'reports' === \$table || \$settled" ),
	substr_count( $form_src, 'name="record" value="%s"' ),
	substr_count( $form_src, 'WPCPM_UI::nonce( self::nonce_action( $record ) )' ),
), array( 1, 1, 1 ) );

echo "\n=== With no freeze, a refused post keeps its typing as before (People R2) ===\n";

/**
 * The account's flash as stored, each moment read as `T`, as a fingerprint.
 *
 * @param int $uid The account.
 * @return string
 */
function flash_print( $uid ) {
	$pending = $GLOBALS['umeta'][ (int) $uid ]['wpcpm_flash'] ?? array();
	foreach ( (array) $pending as $channel => $entry ) {
		if ( is_array( $entry ) && isset( $entry['at'] ) ) {
			$pending[ $channel ]['at'] = 'T';
		}
	}
	return sha1( serialize( $pending ) ) . ' ' . count( (array) $pending );
}

// Pinned on the code as it stood before the freeze kept typing longer: a post refused by its own rules and a post the
// program records refused store the typing, the record of the last form kept and the sentences the same way.
reset_world();
save( 2, $report, array( k( 'students', 'Full Name' ) => "  \u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe  ", k( 'students', 'End Date' ) => '2036-06-30' ) );
$off_refused = flash_print( 2 );
reset_world();
$GLOBALS['refuse'] = array( 'tblSTUDENTS' );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31', k( 'students', 'Your field of study' ) => 'Health & Medicine' ) );
$off_airtable = flash_print( 2 );
ck( 'with no freeze, a refused post stores its typing as before, entry for entry', array( $off_refused, $off_airtable ), array( 'fe390cb01fdb4056356ae07cbb2d3081d0d9a1d5 4', '56d032265a22d5852cae3d9f4be132325b31a0e8 3' ) );
reset_world();
$GLOBALS['uid'] = 2;
WPCPM_Typed_Text::keep( 'pin:1', array( 'a' => 'typed' ), array( 'a' => 10 ) );
$pin_entry = $GLOBALS['umeta'][2]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'pin:1' ] ?? null;
ck( 'and a keeping with no lifetime holds its moment and its typing, nothing else', is_array( $pin_entry ) ? array_keys( $pin_entry ) : $pin_entry, array( 'at', 'typed' ) );
$GLOBALS['umeta'][2]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'pin:1' ]['at'] -= WPCPM_Typed_Text::KEPT_FOR + 1;
ck( 'and it is handed back for ten minutes and no longer', WPCPM_Typed_Text::kept( 'pin:1' ), array() );

echo "\n=== While the record is frozen for the move, a school's correction waits with what was typed (People R2) ===\n";

// Loaded here when the run did not load it first: every check above ran with no freeze class, as the code ran before
// the freeze existed.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
if ( ! class_exists( 'WPCPM_Mentor_Availability' ) ) {
	/** A reader's own zone, as the real class keeps and names it. */
	class WPCPM_Mentor_Availability {
		const META_TIMEZONE = 'wpcpm_timezone';
		public static function has_timezone( $user_id ) { $z = get_user_meta( (int) $user_id, self::META_TIMEZONE, true ); return is_string( $z ) && '' !== trim( $z ); }
		public static function viewer_timezone( $user_id ) { return new DateTimeZone( (string) get_user_meta( (int) $user_id, self::META_TIMEZONE, true ) ); }
		public static function zone_label( $name ) { return str_replace( array( '_', '/' ), array( ' ', ' / ' ), (string) $name ); }
	}
}

reset_world();
$went = save( 2, $report, array( k( 'students', 'Full Name' ) => 'Ada Nowak' ) );
ck( 'not frozen, with the freeze loaded: a save claims, writes and lands on student-saved, as before', array( flash_status(), count( $GLOBALS['claims'] ), count( writes_to( 'tblSTUDENTS' ) ) ), array( 'student-saved', 1, 1 ) );

// Frozen since Monday 28 December 2026, 00:05 UTC, until Monday 28 December 2037, 02:00 UTC.
// The year is far ahead on purpose: what a freeze keeps is let go a day after its end by the real clock,
// and 28 December 2037 is a Monday too, as the sentences below say.
$frozen_state    = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$frozen_sentence = "The program's records are being moved to this site. Saving is paused until Monday 28 December, 02:00\u{00A0}UTC. What you typed is kept, so you can save it then.";
$frozen_name     = "\u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe";

/** The form as a member's browser posts it: every box drawn, the start date and the full name changed. */
function frozen_post() {
	global $report, $inst_a, $frozen_name;
	$posted = drawn_values( draw( 2, $report, $inst_a, 10 ) );
	$posted[ k( 'students', 'Start Date' ) ] = '2026-03-15';
	$posted[ k( 'students', 'Full Name' ) ]  = $frozen_name;
	return $posted;
}

/** What one drawing shows: the two boxes typed, the freeze's sentence as the form's outcome, the stored start date. */
function frozen_shows( $html ) {
	global $frozen_sentence, $frozen_name;
	$values = drawn_values( $html );
	return array(
		$values[ k( 'students', 'Full Name' ) ] ?? null,
		$values[ k( 'students', 'Start Date' ) ] ?? null,
		1 === preg_match( '#<p class="wpcpm-institution__edit-message wpcpm-institution__edit-message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>' . preg_quote( esc_html( $frozen_sentence ), '#' ) . '</p>#', $html ),
		has( $html, WPCPM_Institution_Student_Form::CLASS_MESSAGE ),
	);
}

/** The member's kept typing of this student's form, as stored, or null. */
function frozen_entry() {
	global $report;
	return $GLOBALS['umeta'][2]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'student:' . $report ] ?? null;
}

reset_world();
$posted                                  = frozen_post();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
$went                                    = save( 2, $report, $posted );
$frozen_kept                             = frozen_entry();
ck( 'frozen, a member\'s correction asks nothing of the program records: no claim, no request, no write, no history row', array( $GLOBALS['claims'], $GLOBALS['http'], $GLOBALS['writes'], count( $GLOBALS['posts'] ), $GLOBALS['forgot'] ), array( array(), array(), array(), 0, array() ) );
ck( 'and lands back on the student\'s form with student-frozen', array( substr( $went, -strlen( '#wpcpm-student-form' ) ), flash_status(), flash_detail(), flash()['record'] ?? null ), array( '#wpcpm-student-form', 'student-frozen', '', $report ) );
ck( 'only the two boxes the member changed are kept, as they were typed, the name byte for byte', is_array( $frozen_kept ) ? $frozen_kept['typed'] : $frozen_kept, array(
	'students|Full Name'  => $frozen_name,
	'students|Start Date' => '2026-03-15',
) );
ck( 'kept until the freeze\'s until time and a day more, by the clock it was kept at',
	is_array( $frozen_kept ) && isset( $frozen_kept['at'], $frozen_kept['for'] ) ? abs( ( (int) $frozen_kept['at'] + (int) $frozen_kept['for'] ) - ( 2145578400 + DAY_IN_SECONDS ) ) <= 1 : $frozen_kept,
	true );
ck( 'student-frozen is said in the error tone with the freeze\'s sentence, its time in UTC', WPCPM_Institution_Student_Form::messages()['student-frozen'], array( 'error', $frozen_sentence ) );
$GLOBALS['umeta'][2]['wpcpm_timezone'] = 'Europe/Warsaw';
ck( 'for a member whose own zone is Warsaw, the time on their clock first, then in UTC',
	WPCPM_Institution_Student_Form::messages()['student-frozen'][1],
	"The program's records are being moved to this site. Saving is paused until Monday 28 December, 03:00 (Europe / Warsaw), which is Monday 28 December, 02:00\u{00A0}UTC. What you typed is kept, so you can save it then." );
unset( $GLOBALS['umeta'][2]['wpcpm_timezone'] );

reset_world();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
$GLOBALS['nonce_fails']                  = true;
$went                                    = save( 2, $report, array( k( 'students', 'Full Name' ) => $frozen_name ) );
unset( $GLOBALS['nonce_fails'] );
ck( 'frozen, a post with a bad nonce is still refused by the nonce, and nothing is kept', array( $went, flash(), frozen_entry() ), array( 'nonce:' . WPCPM_Institution_Student_Form::ACTION_SAVE . '_' . $report, null, null ) );

reset_world();
$posted                                  = frozen_post();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
$first = frozen_shows( draw( 2, $report, $inst_a, 10 ) );
$again = frozen_shows( draw( 2, $report, $inst_a, 10 ) );
// Kept eleven minutes ago: past what a refusal is kept for, well inside the freeze's.
$GLOBALS['umeta'][2]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'student:' . $report ]['at'] -= 660;
$later = frozen_shows( draw( 2, $report, $inst_a, 10 ) );
ck( 'frozen, the form drawn three times, the third eleven minutes after the post: each shows the typing under the freeze\'s sentence', array( $first, $again, $later ), array_fill( 0, 3, array( $frozen_name, '2026-03-15', true, true ) ) );
$GLOBALS['users'][5]   = new WP_User( 5, 'D Member', 'd@example.test' );
$GLOBALS['members'][5] = array( $inst_a );
ck( 'and a colleague drawing the same student reads the program records and no sentence', frozen_shows( draw( 5, $report, $inst_a, 10 ) ), array( 'Ada Example', '2026-02-01', false, false ) );
ck( 'the drawn form says it is drawn from what the freeze kept, so the card opens its fold on it', array( has( draw( 2, $report, $inst_a, 10 ), ' ' . WPCPM_Institution_Student_Form::HELD_ATTR . '>' ), has( draw( 5, $report, $inst_a, 10 ), WPCPM_Institution_Student_Form::HELD_ATTR ) ), array( true, false ) );

unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$lifted      = draw( 2, $report, $inst_a, 10 );
$after_that  = draw( 2, $report, $inst_a, 10 );
ck( 'lifted: the first drawing shows the typing, drawn from what the freeze kept, with no sentence; the second shows the program records',
	array( frozen_shows( $lifted ), has( $lifted, WPCPM_Institution_Student_Form::HELD_ATTR ), frozen_shows( $after_that ), has( $after_that, WPCPM_Institution_Student_Form::HELD_ATTR ), frozen_entry() ),
	array( array( $frozen_name, '2026-03-15', false, false ), true, array( 'Ada Example', '2026-02-01', false, false ), false, null ) );
ck( 'and student-frozen has no words once the freeze is lifted', WPCPM_Institution_Student_Form::messages()['student-frozen'], array( 'error', '' ) );

// A refusal under the freeze whose page is drawn only after the freeze is lifted: no sentence of a freeze that is over,
// and the typing in its boxes.
reset_world();
$posted                                  = frozen_post();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$late = draw( 2, $report, $inst_a, 10 );
ck( 'lifted before the page is drawn: no outcome is printed, the typing is in its boxes, and the outcome is gone', array( frozen_shows( $late ), flash() ), array( array( $frozen_name, '2026-03-15', false, false ), null ) );
$saved = save( 2, $report, drawn_values( $late ) );
ck( 'a save after the lift stores what was typed, and nothing is left kept', array( flash_status(), writes_to( 'tblSTUDENTS' ), frozen_entry() ), array(
	'student-saved',
	array( array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'Full Name' => $frozen_name, 'Start Date' => '2026-03-15' ) ) ),
	null,
) );

// A save after the lift that is posted before any drawing lets the kept typing go too.
reset_world();
$posted                                  = frozen_post();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
save( 2, $report, array( k( 'students', 'End Date' ) => '2026-07-31' ) );
ck( 'a save posted after the lift, before any drawing, lets what the freeze kept go', array( flash_status(), frozen_entry(), drawn_values( draw( 2, $report, $inst_a, 10 ) )[ k( 'students', 'Full Name' ) ] ), array( 'student-saved', null, 'Ada Example' ) );

// After the lift a colleague corrects the end date; the member's Save of the kept typing must not write it back.
reset_world();
$posted                                  = frozen_post();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $student ]['end'] = '2026-08-31';
$GLOBALS['live_rows'][ $report ]['fields']['End Date']                                     = '2026-08-31';
$drawn_after = drawn_values( draw( 2, $report, $inst_a, 10 ) );
ck( 'lifted, after a colleague corrected the end date: the member is drawn the colleague\'s end date beside the two boxes kept',
	array( $drawn_after[ k( 'students', 'End Date' ) ], $drawn_after[ k( 'students', 'Full Name' ) ], $drawn_after[ k( 'students', 'Start Date' ) ] ),
	array( '2026-08-31', $frozen_name, '2026-03-15' ) );
save( 2, $report, $drawn_after );
ck( 'and the member\'s Save writes the two boxes changed and leaves the colleague\'s end date standing',
	array( flash_status(), writes_to( 'tblSTUDENTS' ) ),
	array( 'student-saved', array( array( 'table' => 'tblSTUDENTS', 'id' => $student, 'fields' => array( 'Full Name' => $frozen_name, 'Start Date' => '2026-03-15' ) ) ) ) );

// A post that changes nothing keeps nothing, and is still told the freeze's sentence.
reset_world();
$posted                                  = drawn_values( draw( 2, $report, $inst_a, 10 ) );
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
$unchanged_status = flash_status();
$unchanged        = draw( 2, $report, $inst_a, 10 );
ck( 'frozen, a post that changes nothing keeps nothing, lands on student-frozen and is told the sentence once',
	array( frozen_entry(), $unchanged_status, substr_count( $unchanged, esc_html( $frozen_sentence ) ) ),
	array( null, 'student-frozen', 1 ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// Where the site's caches cannot name the student, every box posted is kept, as nothing can be compared.
reset_world();
$posted = frozen_post();
unset( $GLOBALS['umeta'][10]['wpcpm_student_record_id'] );
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
ck( 'frozen, with no account the caches tie to the record: every box posted is kept, and still no claim', array( is_array( frozen_entry() ) ? array_keys( frozen_entry()['typed'] ) : frozen_entry(), $GLOBALS['claims'], $GLOBALS['http'] ), array(
	array( 'reports|Name', 'students|Full Name', 'students|Start Date', 'students|End Date', 'students|Your field of study' ),
	array(),
	array(),
) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// A stored name longer than its box is drawn and posted whole: changed by one letter, it is kept and drawn whole.
reset_world();
$long_name = str_repeat( 'Ada ', 59 ) . 'Exam';
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $inst_a ) ]['rows'][ $student ]['name'] = $long_name;
$posted                               = drawn_values( draw( 2, $report, $inst_a, 10 ) );
$posted[ k( 'students', 'Full Name' ) ] = $long_name . 'p';
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
save( 2, $report, $posted );
ck( 'frozen, a 240-character name changed by one letter is kept whole and drawn whole', array(
	mb_strlen( $long_name ),
	is_array( frozen_entry() ) ? frozen_entry()['typed'] : frozen_entry(),
	drawn_values( draw( 2, $report, $inst_a, 10 ) )[ k( 'students', 'Full Name' ) ],
), array( 240, array( 'students|Full Name' => $long_name . 'p' ), $long_name . 'p' ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// The words a school reads, with the freeze's sentence among them.
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
ck( 'the freeze\'s sentence names no table, row or record kind of the base', array( internal_words( WPCPM_Institution_Student_Form::messages()['student-frozen'][1] ), preg_match( '/\b(rows?|tables?)\b/i', WPCPM_Institution_Student_Form::messages()['student-frozen'][1] ) ), array( array(), 0 ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// A post refused by the form's own rules while nothing is frozen keeps its typing the plain way, for one drawing. The
// freeze starts before the member opens the form again: the first drawing shows the typing with the refusal's outcome,
// on which the card opens the form's fold, and takes it, as after any refusal; the second shows the program records, the
// fold left shut. Read and left under the freeze, it would come back at every drawing until the freeze ends.
reset_world();
save( 2, $report, array( k( 'students', 'End Date' ) => '2036-06-30' ) );
$plain_status                            = flash_status();
$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
$plain_first                             = draw( 2, $report, $inst_a, 10 );
$plain_left                              = frozen_entry();
$plain_second                            = draw( 2, $report, $inst_a, 10 );
$plain_shows                             = static function ( $html ) {
	$values = drawn_values( $html );
	return array(
		$values[ k( 'students', 'Full Name' ) ] ?? null,
		$values[ k( 'students', 'End Date' ) ] ?? null,
		has( $html, WPCPM_Institution_Student_Form::CLASS_MESSAGE ),
		has( $html, WPCPM_Institution_Student_Form::HELD_ATTR ),
	);
};
ck( 'a plain refusal, then the freeze: the first drawing shows the end date typed with the refusal\'s outcome, the fold opening on it, and lets it go; the second shows the program records, the fold shut',
	array( $plain_status, $plain_shows( $plain_first ), $plain_left, $plain_shows( $plain_second ) ),
	array( 'student-rejected', array( 'Ada Example', '2036-06-30', true, false ), null, array( 'Ada Example', '2026-06-30', false, false ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// The frozen form is kept for the layout harness by bin/test-institution-student-view.php, in the whole card.

// With the setting off, every press of this run asks, writes and ends as the code did before the site kept the record:
// the presses recorded above, pinned to that code's answer.
ck( 'off: every press of the run, its requests, its writes and its outcome, as the code before the site kept the record', array( count( $GLOBALS['press_log'] ), sha1( serialize( $GLOBALS['press_log'] ) ) ), array( 75, 'e0fee3597e9be7938c5baec9762385860fda8d37' ) );

if ( ! in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' loaded 2>&1', $loaded_out, $loaded_status );
	ck( 'the whole suite again with the freeze loaded first and no freeze stored: every case answers as before', array( $loaded_status, end( $loaded_out ) ), array( 0, 'ALL PASS' ) );
}

// The run that keeps the record: its checks are listed in its own output, and a failing one is printed here.
if ( ! in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' site 2>&1', $site_out, $site_status );
	foreach ( preg_grep( '/^FAIL |^       (expected|actual)/', $site_out ) as $site_line ) {
		echo '  site run: ' . $site_line . "\n";
	}
	ck( 'the run in which the site keeps the record passes whole', array( $site_status, end( $site_out ) ), array( 0, 'ALL PASS' ) );
}

// The layout cases are kept by bin/test-institution-student-view.php, in the whole card.

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );

/**
 * `wp_json_encode()` under another name, so the stub list above stays a list of WordPress.
 */
function wp_json_encode_compat( $value ) {
	return (string) json_encode( $value );
}

/**
 * The drawn text with its tags taken out, for the dash check (Gate B, B8).
 */
function wp_strip_all_tags_compat( $html ) {
	return (string) preg_replace( '/<[^>]+>/', ' ', (string) $html );
}
