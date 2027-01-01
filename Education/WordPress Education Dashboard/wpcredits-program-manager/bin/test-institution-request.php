<?php
/**
 * The request queue, and its one shipped kind: a mentor is wanted.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - Section 13 is the boundary: the queue records that a mentor is wanted and does not
 *   negotiate one, so nothing here accepts, matches, or writes to Airtable. The suite reads
 *   the class for an Airtable call and expects none.
 * - **The institution is never read from the form.** A member of B posting a member of A's
 *   student is decided against A, is not a member of A, and gets the one refusal, byte for
 *   byte the same one an unknown record gets. That is the whole fence for raising.
 * - The nonce is keyed to the student the request is about, so a token for asking after one
 *   student is not a token for asking after another.
 * - One open row per student per kind: a second press finds the open one and says so, and
 *   the store refuses a duplicate at `raise()` as well, because the import comes in that way.
 *   **Including behind a ceiling's worth of other open rows**, because the lookup that holds
 *   that invariant is the only thing bounding what a member can raise.
 * - `open_for()` answers about one kind, one student and one institution, and about the open
 *   ones: each of those four filters has a row it must not return.
 * - The manager's handler runs the capability, then the nonce, then `decide()` (spec 5.4),
 *   and the order assertions fail when one of the three is missing rather than passing on
 *   `false < 12`. Both handlers refuse on the decision's own answer, which is read out of the
 *   file because a refused decision carries no institution and the check under it would
 *   refuse the same request in the same words.
 * - A row is overdue after `OVERDUE_DAYS`, which is the design spec's fourteen and not the
 *   review queue's three, and a closed row is never overdue.
 * - Both closed states are terminal. Two managers pressing the same button seconds apart
 *   means the second is told the row is already closed rather than overwriting the first.
 * - Every state change writes one audit row carrying the decision's ground.
 * - `open_requests()` is oldest first, because that is the order a queue is worked in, and
 *   bounded whatever it is asked for, because it is read by a card on every screen load.
 * - The store holds three kinds from the day it exists, so `add` and `format` are a handler
 *   and a label later and never a migration.
 * - A closing note the cleaner would take words from is refused before the row or its audit
 *   entry is written, in the words of the button pressed, Mark as handled or Decline. The note
 *   is counted as typed, so one that fits its box is kept whole and one over the limit is
 *   refused, never cut, and the box gets back what was typed, for that request and that manager,
 *   once. Core's cleaners stand in as 7.1.2 writes them (bin/stubs/cleaners.php).
 *
 * - **A school's details request** (Institutions release 2) is a fourth kind, `details`, about no
 *   student, with a fourth state, `withdrawn`. One is open per institution at a time, and raising it
 *   audits, and emails "Who is emailed about institutions" with a link to the Administrator Dashboard's
 *   requests card. The Administrator's Approve writes the asked values once, through the details
 *   class (Airtable first, the site after), closes the request, audits and tells the asking account;
 *   an Airtable refusal leaves it open, with its sentence. Decline needs a note of 20 to 2000
 *   characters, writes nothing to Airtable, and tells the asking account the note. The school's
 *   Withdraw closes it as withdrawn, and a decision on a withdrawn request is refused.
 * - **A decision is made once.** Capability, then the nonce, then the policy, and only then the
 *   request's lock, with the request's state read again under it (this request's copy of its meta
 *   dropped first). Approve and Decline posted together leave one Airtable write, one email and one
 *   closing row, and a lock another request holds is a refusal that does nothing.
 * - **"On record now" is read at draw time.** The facts of an open details request hold the value the
 *   index has now beside the value asked for, so a detail the program team changed in Airtable since
 *   the school asked shows as it is, and Approve still writes what was asked.
 * - The real details class, the application's cleaners, the templates and the lock run here; stood in
 *   for at their contracts are the settings, the Airtable client (journaled), the mail layer (every
 *   send kept with its built subject and body), the index, the institution's record, and the two
 *   dashboards' addresses.
 *
 * Run from the plugin root:  php bin/test-institution-request.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']        = array( 'date_format' => 'Y-m-d' );
$GLOBALS['umeta']       = array();
$GLOBALS['users']       = array();
$GLOBALS['posts']       = array();
$GLOBALS['pmeta']       = array();
$GLOBALS['uid']         = 0;
$GLOBALS['manage']      = array();
$GLOBALS['index']       = array();
$GLOBALS['rosters']     = array();
$GLOBALS['memberships'] = array();
$GLOBALS['settled']     = array();
$GLOBALS['referer']     = array();
$GLOBALS['back']        = '';
$GLOBALS['queries']     = array();
$GLOBALS['settings']    = array();
$GLOBALS['records']     = array();
$GLOBALS['patched']     = array();
$GLOBALS['airtable']    = true;
$GLOBALS['mail']        = array();
$GLOBALS['events']      = array();

class WP_Error {
	private $code, $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = strtolower( str_replace( ' ', '', $name ) );
		$this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	// post_modified_gmt is declared, not left dynamic: PHP deprecates an undeclared property
	// created by assignment, and the closed-requests fixtures set this one directly on the
	// stored post object.
	public $ID = 0, $post_title = '', $post_content = '', $post_type = '', $post_status = 'publish', $post_author = 0, $post_date_gmt = '', $post_modified_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
// Core's two cleaners and its decoder as 7.1.2 writes them, which the typed-text rules read: a
// closing note the cleaner would take words from is refused, and a stand-in on `strip_tags()` alone
// writes no `&lt;` and would pass every check made with it.
require_once __DIR__ . '/stubs/specialchars.php';
require_once __DIR__ . '/stubs/parts-inventory.php';
require_once __DIR__ . '/stubs/cleaners.php';
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
// What the application's cleaners reach for, which the details class answers a typed answer and a stored
// one with.
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return (bool) preg_match( '/^[^@\s]+@[^@\s.]+\.[^@\s]+$/', (string) $s ); }
function esc_url_raw( $u, $protocols = null ) { return preg_match( '#^https?://[^\s<>"]+$#i', (string) $u ) ? (string) $u : ''; }
// The request's own copy of a post's meta, which a decision drops once it holds the lock; kept in the
// order of events so a check can read that it was dropped there.
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['events'][] = 'cache ' . $group . ' ' . $key; return true; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c = null, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $h; }
function add_filter() {}
function register_post_type( $type, $args = array() ) { $GLOBALS['registered'] = array( $type, $args ); }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function human_time_diff( $a, $b = 0 ) { return '4 days'; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
// Core's own, beside meta stand-ins that unslash what they are handed as core's do: the flash and
// every write of words hand them a slashed copy, and it reads back as it was given.
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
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
function wp_insert_post( $a, $error = false ) {
	static $next = 500;
	$post                          = new WP_Post();
	$post->ID                      = ++$next;
	// The words unslashed, as core's insert unslashes them: the audit row's message arrives slashed.
	$post->post_title              = stripslashes( (string) ( $a['post_title'] ?? '' ) );
	$post->post_content            = stripslashes( (string) ( $a['post_content'] ?? '' ) );
	$post->post_type               = $a['post_type'] ?? 'post';
	$post->post_status             = $a['post_status'] ?? 'publish';
	$post->post_author             = (int) ( $a['post_author'] ?? 0 );
	// One second apart, in the order they were written, so "oldest first" is a question the
	// stub can actually answer and a test can move a row's date to disturb.
	$post->post_date_gmt           = gmdate( 'Y-m-d H:i:s', 1756000000 + $post->ID );
	// A date the caller gives is the post's, as core keeps it.
	if ( ! empty( $a['post_date_gmt'] ) ) {
		$post->post_date_gmt = (string) $a['post_date_gmt'];
	}
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}

// As core's update: the fields given set on the post already there, unslashed as the insert unslashes them; its ID,
// or 0 for none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = stripslashes( (string) $postarr[ $field ] ); }
	}
	return $id;
}
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_post_time( $f, $gmt = false, $post = null, $translate = false ) { return strtotime( $post->post_date_gmt . ' UTC' ); }
function get_post_meta( $id, $key = '', $single = false ) {
	// What the policy alone is shown, where a check places a request elsewhere for the fence only (`$GLOBALS['policy_sees']`).
	if ( ! empty( $GLOBALS['policy_sees'][ (int) $id ] ) && isset( $GLOBALS['policy_sees'][ (int) $id ][ $key ] ) && policy_is_reading() ) {
		return $single ? $GLOBALS['policy_sees'][ (int) $id ][ $key ] : array( $GLOBALS['policy_sees'][ (int) $id ][ $key ] );
	}
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	return $single ? ( $rows ? $rows[0] : '' ) : $rows;
}
/** Whether the institution policy is the one reading, a few calls up. */
function policy_is_reading() {
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 5 ) as $frame ) {
		if ( 'WPCPM_Institution_Policy' === ( $frame['class'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}
// As core's: what is written is unslashed first, at any depth.
function update_post_meta( $id, $key, $value ) { $GLOBALS['pmeta'][ (int) $id ][ $key ] = array( stripslashes_deep( $value ) ); return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return true; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }
/**
 * One post against a meta query: `IN`, `EXISTS`, `NOT EXISTS` and `=`, ANDed.
 *
 * Every meta query this class builds is one flat AND, the closed-requests reader's two
 * included: it asks for the stamped rows and the unstamped ones apart rather than in one
 * `OR` group, because a group is what let an unstamped row be ordered by an alias nothing
 * had pinned (deep check FADMN-3, and `closed_sort_key()` below).
 *
 * @param int   $post_id The post.
 * @param array $query   A meta query.
 * @return bool
 */
function meta_matches( $post_id, array $query ) {
	foreach ( $query as $key => $clause ) {
		if ( 'relation' === $key || ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
		$value   = $GLOBALS['pmeta'][ (int) $post_id ][ $clause['key'] ][0] ?? null;
		$compare = isset( $clause['compare'] ) ? strtoupper( (string) $clause['compare'] ) : '=';
		if ( 'EXISTS' === $compare ) {
			$match = null !== $value;
		} elseif ( 'NOT EXISTS' === $compare ) {
			$match = null === $value;
		} elseif ( null === $value ) {
			$match = false;
		} elseif ( 'IN' === $compare ) {
			$match = false;
			foreach ( (array) $clause['value'] as $candidate ) {
				if ( 0 === strcasecmp( (string) $value, (string) $candidate ) ) { $match = true; break; }
			}
		} else {
			// The collation ignores letter case and trailing spaces alike (PAD SPACE).
			$match = 0 === strcasecmp( rtrim( (string) $value, ' ' ), rtrim( (string) $clause['value'], ' ' ) );
		}
		if ( ! $match ) { return false; }
	}

	return true;
}

/**
 * What MySQL compares when a query orders by the `closed` meta clause.
 *
 * The SQL is `CAST( alias.meta_value AS SIGNED )`, and the alias is pinned to the closing
 * stamp only while the clause is ANDed at the top level. Put it in an `OR` group beside a
 * `NOT EXISTS` branch and the join is left unconstrained, so a row with no stamp brings
 * every meta row it has into the group and MySQL casts whichever one it hands back - a
 * manager's note that opens with a long number is enough to sort a request closed last year
 * above this morning's work (deep check FADMN-3).
 *
 * So: the stamp when the row has one, and otherwise the largest number any of that post's
 * meta values casts to, which is one of the answers MySQL is free to give. A query that
 * orders unstamped rows by this clause is sorted here the way its worst load would sort it.
 *
 * @param int $post_id The post.
 * @return int
 */
function closed_sort_key( $post_id ) {
	$meta = $GLOBALS['pmeta'][ (int) $post_id ] ?? array();

	if ( isset( $meta['_wpcpm_req_closed_at'][0] ) ) {
		return (int) $meta['_wpcpm_req_closed_at'][0];
	}

	$worst = 0;

	foreach ( $meta as $values ) {
		$worst = max( $worst, (int) ( $values[0] ?? 0 ) );
	}

	return $worst;
}

/**
 * `get_posts()` for one post type, with a meta query of one or more clauses.
 *
 * Matched the way MySQL collates - case-insensitively - so that the class's own `strcmp()`
 * re-check has something to catch. Ordered by date and then ID, in the direction the caller
 * asked for, because "oldest first" is one of the things being asserted. Every call is kept
 * in `$GLOBALS['queries']`, so a check can say that a second query was not made.
 */
function get_posts( $a = array() ) {
	$GLOBALS['queries'][] = $a;
	$out                  = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( ( $a['post_type'] ?? '' ) !== $post->post_type ) { continue; }
		$status = $a['post_status'] ?? 'publish';
		if ( 'any' !== $status && $status !== $post->post_status ) { continue; }
		if ( ! meta_matches( $post->ID, (array) ( $a['meta_query'] ?? array() ) ) ) { continue; }
		$out[] = $post;
	}
	// `date` is the ordinary order; `closed` is the named meta clause the stamped half of the
	// closed-requests reader orders by, and `closed_sort_key()` is what the join really hands
	// MySQL to cast (deep check FADMN-3). The legacy half asks for `date` instead, because a
	// row with no stamp has no other date. The ID breaks a tie in both.
	$order = (array) ( $a['orderby'] ?? array( 'date' => 'DESC' ) );
	usort(
		$out,
		static function ( $one, $two ) use ( $order ) {
			foreach ( $order as $field => $direction ) {
				if ( 'closed' === $field ) {
					$cmp = closed_sort_key( $one->ID ) <=> closed_sort_key( $two->ID );
				} elseif ( 'ID' === $field ) {
					$cmp = $one->ID <=> $two->ID;
				} else {
					$cmp = strcmp( $one->post_date_gmt, $two->post_date_gmt );
				}
				if ( 0 !== $cmp ) { return 'ASC' === strtoupper( (string) $direction ) ? $cmp : -$cmp; }
			}
			return $one->ID - $two->ID;
		}
	);
	$n = (int) ( $a['numberposts'] ?? -1 );
	if ( $n > 0 ) { $out = array_slice( $out, 0, $n ); }
	if ( 'ids' === ( $a['fields'] ?? '' ) ) { return array_map( static function ( $p ) { return $p->ID; }, $out ); }
	return $out;
}
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { $GLOBALS['referer'][] = $a; return true; }
// The nonce as the suite has always read it: the nonce keyed to its action, alone. With `$GLOBALS['faithful_nonces']`
// set, as WordPress prints it: the field with the id core gives it and the referer beside it, so a form drawn
// through `WPCPM_UI::nonce()` (the same name and value, no id) can be compared with today's field by field.
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) {
	if ( empty( $GLOBALS['faithful_nonces'] ) ) {
		echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />';
		return;
	}
	echo '<input type="hidden" id="_wpnonce" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $a ) ) . '" />';
	if ( $r ) {
		wp_referer_field();
	}
}
function wp_create_nonce( $a = '' ) { return 'nonce-' . $a; }
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/" />';
	if ( $display ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A constant.
	}
	return $field;
}
// What the shared parts (`WPCPM_UI`) and the card shell ask of WordPress (UI shared parts, Task 12).
function is_admin() { return ! empty( $GLOBALS['is_admin'] ); }
function _doing_it_wrong( $function, $message, $version ) { $GLOBALS['doing_it_wrong'][] = $message; }
function wp_style_is( $h, $list = 'enqueued' ) { return isset( $GLOBALS['registered_styles'][ $h ] ); }
function wp_register_style( $h, $src, $deps = array(), $ver = false ) { $GLOBALS['registered_styles'][ $h ] = $src; }
function wp_script_is( $h, $list = 'enqueued' ) { return isset( $GLOBALS['registered_scripts'][ $h ] ); }
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) { $GLOBALS['registered_scripts'][ $h ] = $src; }
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function wp_kses_post( $s ) { return (string) $s; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_get_referer() { return $GLOBALS['back']; }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect:' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die:' . $m ); }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';

/* ---- the other pieces, stubbed to their contracts ----------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
		public static function is_record_id( $v ) { return (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $v ) ); }
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	/** Only what the roster's `cached_subject()` reaches for on the report branch. */
	class WPCPM_Students_Sync {
		const META_INSTITUTION = 'wpcpm_student_institution';
		public static function user_for_record( $record ) { return null; }
	}
}
if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	class WPCPM_Institutions_Index {
		public static function rows() { return $GLOBALS['index']; }
		public static function row( $r ) { return $GLOBALS['index'][ $r ] ?? null; }
		public static function has( $r ) { return isset( $GLOBALS['index'][ $r ] ); }
		public static function patch( $r, array $fields ) {
			if ( ! isset( $GLOBALS['index'][ $r ] ) ) { return false; }
			$GLOBALS['index'][ $r ] = array_merge( $GLOBALS['index'][ $r ], $fields );
			$GLOBALS['events'][]    = 'index';
			return true;
		}
		/** Contract: whether the site keeps the record (release 2); this suite's approvals write in Airtable mode. */
		public static function on_site() { return ! empty( $GLOBALS['index_on_site'] ); }
	}
}
if ( ! class_exists( 'WPCPM_Roster_Index' ) ) {
	/** Contract: the per-institution rows, and the counts the roster walks to find one. */
	class WPCPM_Roster_Index {
		public static function rows( $id ) { return $GLOBALS['rosters'][ trim( (string) $id ) ] ?? array(); }
		public static function read( $id ) { return array( 'v' => 1, 'read' => 1756000000, 'rows' => self::rows( $id ) ); }
		public static function counts() {
			$institutions = array();
			foreach ( $GLOBALS['rosters'] as $record => $rows ) { $institutions[ $record ] = array(); }
			return array( 'v' => 1, 'read' => 1756000000, 'institutions' => $institutions, 'reconciliation' => array() );
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/** Contract: the only thing the policy's member ground asks of the members module. */
	class WPCPM_Institution_Members {
		const LEVEL_REPRESENTATIVE = 'representative';
		const LEVEL_TUTOR          = 'tutor';
		/** The level the account holds: a tutor where the fixture says so (`$GLOBALS['levels']`), a representative otherwise, as the real class reads it. */
		public static function level_of( $user = null ) {
			$id = is_object( $user ) ? (int) $user->ID : (int) $user;
			return isset( $GLOBALS['levels'][ $id ] ) && 'tutor' === $GLOBALS['levels'][ $id ] ? 'tutor' : 'representative';
		}
		public static function memberships_of( $user = null ) {
			$id = is_object( $user ) ? (int) $user->ID : (int) $user;
			return $GLOBALS['memberships'][ $id ] ?? array();
		}
		public static function institution_of( $user = null ) {
			$mine = self::memberships_of( $user );
			return $mine ? $mine[0] : '';
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	/** Contract: the gate the member ground applies, and nothing else is read from here. */
	class WPCPM_Institution_Agreement {
		public static function is_settled( $id ) { return in_array( $id, $GLOBALS['settled'], true ); }
	}
}
if ( ! class_exists( 'WPCPM_Institutions' ) ) {
	/**
	 * Contract: the flash channel the manager screen reads its outcomes from, and the one way the
	 * program managers are told something: the addresses of "Who is emailed about institutions", an
	 * account's own send for one that belongs to an account and a bare address's for the rest.
	 */
	class WPCPM_Institutions {
		const FLASH = 'institutions';
		public static function notify_managers( $context, $build, $setting_key = 'agreement_notify' ) {
			$sent = 0;
			foreach ( array_filter( array_map( 'trim', explode( ',', (string) WPCPM_Settings::get_value( $setting_key, '' ) ) ) ) as $address ) {
				$user  = get_user_by( 'email', $address );
				$sent += ( $user instanceof WP_User ? WPCPM_Mail::send( $user, $context, $build ) : WPCPM_Mail::send_to( $address, $context, $build ) ) ? 1 : 0;
			}
			return $sent;
		}
	}
}
if ( ! class_exists( 'WPCPM_Settings' ) ) {
	/** Contract: the settings array and one value of it. */
	class WPCPM_Settings {
		public static function get() { return $GLOBALS['settings']; }
		public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
	}
}
if ( ! class_exists( 'WPCPM_Mail' ) ) {
	/** Every send, with the message its builder made for that recipient, so "one email" is countable. */
	class WPCPM_Mail {
		public static function send( $recipient, $context, $build ) {
			if ( ! $recipient instanceof WP_User || ! $recipient->exists() || '' === $recipient->user_email ) { return false; }
			return self::record( $recipient->user_email, $context, call_user_func( $build, $recipient ) );
		}
		public static function send_to( $email, $context, $build, $locale = '' ) {
			return self::record( (string) $email, $context, call_user_func( $build, $email ) );
		}
		public static function site_name() { return 'Example Site'; }
		private static function record( $to, $context, $mail ) {
			$mail                = (array) $mail;
			if ( ! empty( $GLOBALS['mail_fails'] ) ) { return false; }
			$GLOBALS['mail'][]   = array( 'to' => $to, 'context' => $context, 'subject' => (string) ( $mail['subject'] ?? '' ), 'body' => (string) ( $mail['body'] ?? '' ) );
			$GLOBALS['events'][] = 'mail ' . $context;
			return true;
		}
	}
}
if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/** The client, journaled: what it was asked to PATCH, and what it answers (the global `airtable`). */
	class WPCPM_Airtable {
		public function __construct( $settings = null ) {}
		public static function is_record_id( $value ) { return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
		public function update_records( $table, array $records ) {
			$GLOBALS['events'][]  = 'airtable';
			$GLOBALS['patched'][] = array( $table, $records );
			if ( true !== $GLOBALS['airtable'] ) { return $GLOBALS['airtable']; }
			return array( $records[0]['id'] => true );
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Record' ) ) {
	/** Contract: the site's own answers per institution, which the checked details never touch. */
	class WPCPM_Institution_Record {
		public static function get( $record ) { return $GLOBALS['records'][ trim( (string) $record ) ] ?? array(); }
		public static function set( $record, array $answers ) { $GLOBALS['records'][ trim( (string) $record ) ] = array_merge( self::get( $record ), $answers ); return true; }
	}
}
if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
	/** Contract: the Administrator Dashboard's page, which an email links to. */
	class WPCPM_Administrators_Dashboard {
		public static $url = 'https://example.test/administrator-dashboard/';
		public static function page_url() { return self::$url; }
		// The card a decision posted from the dashboard comes back to, on the Overview.
		public static function card_url( $card, $item = '' ) { return self::$url . '#' . ( '' !== (string) $item ? (string) $item : 'wpcpm-' . $card ); }
	}
}
require_once __DIR__ . '/stubs/institution-card-url.php';
if ( ! class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
	/** Contract: the Institution Dashboard's page, which a decline's email sends a school back to. */
	class WPCPM_Institutions_Dashboard {
		public static $url = 'https://example.test/institution-dashboard/';
		public static function page_url() { return self::$url; }
		// The page's addresses, as the real class builds them (bin/stubs/institution-card-url.php, checked against it
		// in bin/test-institution-ways-back.php).
		public static function view_url( $view = 'overview', $record = '', array $args = array() ) { return wpcpm_test_institution_view_url( self::page_url(), $view, $record, $args ); }
		public static function view_of( $card ) { return wpcpm_test_institution_view_of( $card ); }
		public static function card_url( $card, $record = '', $item = '', array $args = array() ) { return wpcpm_test_institution_card_url( self::page_url(), $card, $record, $item, $args ); }
		public static function requested_record() { return wpcpm_test_institution_requested_record(); }
		public static function way_back( $card ) { return wpcpm_test_institution_way_back( self::page_url(), $card ); }
	}
}

// The lock a decision is made under, over the options table the suites keep in `$GLOBALS['opts']`.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
// The details class and what it cleans with, and the registry the emails are filled from.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-details.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-request.php';
// The decisions are drawn on the shared parts alone since their old branch left (Task 18b), so the parts are
// loaded before the first drawing; the card shell and the way back are loaded with the parts' checks below, so
// the handlers above keep redirecting as they always have.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';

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
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, $needle ); }
/** Run a handler and report how it ended: a redirect, a wp_die, or nothing at all. */
function run( $method ) {
	try {
		call_user_func( array( 'WPCPM_Institution_Request', $method ) );
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
	return '';
}
/** Every request post now in the store, oldest first, as arrays of their meta. */
function stored() {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'wpcpm_inst_request' !== $post->post_type ) { continue; }
		$rows[ $id ] = array(
			'kind'        => get_post_meta( $id, '_wpcpm_req_kind', true ),
			'institution' => get_post_meta( $id, '_wpcpm_req_institution', true ),
			'student'     => get_post_meta( $id, '_wpcpm_req_student', true ),
			'state'       => get_post_meta( $id, '_wpcpm_req_state', true ),
			'note'        => get_post_meta( $id, '_wpcpm_req_note', true ),
			'actor'       => get_post_meta( $id, '_wpcpm_req_actor', true ),
		);
	}
	return $rows;
}
/** The audit rows about one institution, newest first, as the log stores them. */
function log_for( $record ) { return WPCPM_Institution_Audit::entries_for( $record ); }
/**
 * One open row written straight into the store, without `raise()`'s audit entry.
 *
 * The invariant block below needs more open rows than any window the lookup could carry, and
 * two hundred audit entries would drown the log the assertions above read. What is under test
 * there is the lookup rather than the writer, and the writer has its own block.
 *
 * @param string $kind        One of `kinds()`.
 * @param string $institution Institutions record ID.
 * @param string $student     Students record ID.
 * @return int The post ID.
 */
function seed_open( $kind, $institution, $student ) {
	$id = wp_insert_post(
		array(
			'post_type'   => WPCPM_Institution_Request::POST_TYPE,
			'post_status' => WPCPM_Institution_Request::POST_STATUS,
			'post_author' => 0,
		)
	);

	update_post_meta( $id, WPCPM_Institution_Request::META_KIND, $kind );
	update_post_meta( $id, WPCPM_Institution_Request::META_INSTITUTION, $institution );
	update_post_meta( $id, WPCPM_Institution_Request::META_STUDENT, $student );
	update_post_meta( $id, WPCPM_Institution_Request::META_STATE, WPCPM_Institution_Request::STATE_OPEN );
	update_post_meta( $id, WPCPM_Institution_Request::META_NOTE, '' );
	update_post_meta( $id, WPCPM_Institution_Request::META_ACTOR, 0 );

	return (int) $id;
}
/** How many rows the store holds for one institution, of any kind and any state. */
function stored_for( $institution ) {
	$rows = array_filter(
		stored(),
		static function ( $row ) use ( $institution ) {
			return $row['institution'] === $institution;
		}
	);

	return count( $rows );
}
function flash_for( $uid, $channel ) { return $GLOBALS['umeta'][ (int) $uid ]['wpcpm_flash'][ $channel ] ?? null; }
function clear_flash( $uid ) { unset( $GLOBALS['umeta'][ (int) $uid ]['wpcpm_flash'] ); }
/** One queue row's decisions, drawn for one reader as the Administrator Dashboard draws them, on its surface. */
function render_decisions( $viewer, $post_id ) {
	$GLOBALS['uid'] = (int) $viewer;
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	try {
		WPCPM_Institution_Request::render_decisions( $post_id, 'dashboard' );
	} finally {
		$html = (string) ob_get_clean();
		WPCPM_UI::leave();
		WPCPM_UI::set_live( null );
	}
	return $html;
}
/**
 * Whether one call comes before another in a method body, with both of them present.
 *
 * `strpos()` answers a missing needle with false, and `false < 12` is true in PHP, so an
 * order assertion written the obvious way goes on saying ok for a method that has lost the
 * very check it was meant to pin. Absence is the answer no, whichever of the two is missing.
 */
function before( $body, $first, $second ) {
	$one = strpos( (string) $body, $first );
	$two = strpos( (string) $body, $second );

	return false !== $one && false !== $two && $one < $two;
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

$A  = 'recSEED0000000001'; // the TEST institution in the seed fixture.
$B  = 'recSEED0000000002';
$S1 = 'recS0000000000001'; // A's student, no mentor.
$S2 = 'recS0000000000002'; // A's student, with a mentor.
$S3 = 'recS0000000000003'; // B's student, no mentor.
$S9 = 'recS0000000000009'; // well-formed, on nobody's roster.

$GLOBALS['index'] = array(
	$A => array( 'record_id' => $A, 'name' => 'TEST - Institution 20 ', 'stage' => 'Confirmed', 'country' => 'recPL000000000001', 'country_name' => 'Poland' ),
	$B => array( 'record_id' => $B, 'name' => 'Universidad Example', 'stage' => 'Confirmed', 'country' => 'recCR000000000001', 'country_name' => 'Costa Rica' ),
);

$GLOBALS['rosters'] = array(
	$A => array(
		$S1 => array( 'record_id' => $S1, 'name' => 'Anna Nowak', 'email' => 'anna@example.test', 'status' => 'Accepted', 'institution' => $A, 'has_mentor' => false, 'reports' => array(), 'user_id' => 21 ),
		$S2 => array( 'record_id' => $S2, 'name' => 'Bea Kowal', 'email' => 'bea@example.test', 'status' => 'Accepted', 'institution' => $A, 'has_mentor' => true, 'reports' => array( 'recR0000000000001' ), 'user_id' => 22 ),
	),
	$B => array(
		$S3 => array( 'record_id' => $S3, 'name' => 'Carla Vega', 'email' => 'carla@example.test', 'status' => 'Accepted', 'institution' => $B, 'has_mentor' => false, 'reports' => array(), 'user_id' => 23 ),
	),
);

$GLOBALS['users'] = array(
	1 => new WP_User( 1, 'Manager', 'manager@example.test', array( 'administrator' ) ),
	2 => new WP_User( 2, 'Second Manager', 'manager2@example.test', array( 'administrator' ) ),
	7 => new WP_User( 7, 'Anna Kowalska', 'anna.k@example.test', array( 'subscriber' ) ),
	9 => new WP_User( 9, 'Cleo Beta', 'cleo@example.test', array( 'subscriber' ) ),
);
$GLOBALS['manage']      = array( 1, 2 );
$GLOBALS['memberships'] = array( 7 => array( $A ), 9 => array( $B ) );
$GLOBALS['settled']     = array( $A, $B );
$GLOBALS['back']        = 'https://example.test/institution-dashboard/?wpcpm_institution_student=21';

/* ---- the store ----------------------------------------------------------- */

echo "=== The store holds three kinds and one open row per student ===\n";

ck( 'the three kinds exist from the day the store does, a school\'s details request is the fourth, and a request about the students a list held back the last', WPCPM_Institution_Request::kinds(), array( 'add', 'mentor', 'format', 'details', 'held' ) );
ck( 'and four states: a school may withdraw what it asked', WPCPM_Institution_Request::states(), array( 'open', 'done', 'declined', 'withdrawn' ) );
ck( 'all three closed states are terminal', WPCPM_Institution_Request::transitions(), array(
	'open'      => array( 'done', 'declined', 'withdrawn' ),
	'done'      => array(),
	'declined'  => array(),
	'withdrawn' => array(),
) );
ck( 'an open row may be handled, declined or withdrawn', array(
	WPCPM_Institution_Request::can_settle( 'open', 'done' ),
	WPCPM_Institution_Request::can_settle( 'open', 'declined' ),
	WPCPM_Institution_Request::can_settle( 'open', 'withdrawn' ),
), array( true, true, true ) );
ck( 'and nothing may follow a closed one, or precede an open one', array(
	WPCPM_Institution_Request::can_settle( 'done', 'open' ),
	WPCPM_Institution_Request::can_settle( 'declined', 'done' ),
	WPCPM_Institution_Request::can_settle( 'withdrawn', 'done' ),
	WPCPM_Institution_Request::can_settle( 'withdrawn', 'declined' ),
	WPCPM_Institution_Request::can_settle( 'done', 'withdrawn' ),
	WPCPM_Institution_Request::can_settle( 'open', 'open' ),
	WPCPM_Institution_Request::can_settle( '', 'done' ),
), array( false, false, false, false, false, false, false ) );
ck( 'the kinds are named for a person, and the new one for what it asks', array(
	WPCPM_Institution_Request::kind_label( 'details' ),
	WPCPM_Institution_Request::kind_label( 'mentor' ),
	WPCPM_Institution_Request::kind_label( 'reenrol' ),
), array( 'A change to its details', 'A mentor is wanted', 'An unrecorded kind of request' ) );

$bad = array(
	WPCPM_Institution_Request::raise( 'reenrol', $A, $S1, 7 ),
	WPCPM_Institution_Request::raise( 'mentor', 'not-a-record', $S1, 7 ),
	WPCPM_Institution_Request::raise( 'mentor', $A, '', 7 ),
);
ck( 'raise() refuses an unknown kind, an unknown institution and a missing student', array_map( static function ( $e ) {
	return is_wp_error( $e ) ? $e->get_error_code() : $e;
}, $bad ), array( 'wpcpm_request_kind', 'wpcpm_request_institution', 'wpcpm_request_student' ) );
ck( 'and none of them wrote a row', stored(), array() );

/* ---- the school's side is gone ------------------------------------------ */

echo "=== A school can no longer ask for a mentor ===\n";

// Institutions release 2 retires the school's side of "Ask for a mentor": the block on a student's
// card, its form and its handler. A mentor is optional in the program now, and a card offering one
// to every student without one was a question the program is not sure it can answer.
ck( 'the class has none of the four methods the school side was made of', array_map( static function ( $method ) {
	return method_exists( 'WPCPM_Institution_Request', $method );
}, array( 'render_student', 'render_form', 'render_waiting', 'handle_request' ) ), array( false, false, false, false ) );
ck( 'nor the action it posted to, nor the channel it flashed on', array(
	defined( 'WPCPM_Institution_Request::ACTION_REQUEST' ),
	defined( 'WPCPM_Institution_Request::FLASH' ),
), array( false, false ) );
ck( 'nor the two methods that only that flow used', array(
	method_exists( 'WPCPM_Institution_Request', 'message_for' ),
	method_exists( 'WPCPM_Institution_Request', 'bounce' ),
), array( false, false ) );

$src_all = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-request.php' );
ck( 'and the file never names the hook or the button', array(
	has( $src_all, 'wpcpm_request_mentor' ),
	has( $src_all, 'Ask for a mentor' ),
	has( $src_all, 'Asking for a mentor' ),
), array( false, false, false ) );

echo "\n=== An open mentor request already on record is still there to be closed ===\n";

// The Administrator's side stays for every kind, so a request a school made before this release is
// closed the way it always was. It is raised here through the store, which is how the import raises
// its own kind, since the school's form that used to raise it is gone.
$GLOBALS['uid']     = 7;
$GLOBALS['referer'] = array();

$raised = WPCPM_Institution_Request::raise( 'mentor', $A, $S1, 7, 'member' );
$rows   = stored();
$one    = array_values( $rows );

ck( 'the store still takes the kind', is_wp_error( $raised ) ? $raised->get_error_code() : (int) $raised > 0, true );
ck( 'one row was written', count( $rows ), 1 );
ck( 'with the kind, the institution, the student, the state and who raised it', $one[0], array(
	'kind'        => 'mentor',
	'institution' => $A,
	'student'     => $S1,
	'state'       => 'open',
	'note'        => '',
	'actor'       => 7,
) );

$entries = log_for( $A );
ck( 'and one audit row was written', count( $entries ), 1 );
ck( 'naming the kind, the student, the actor and the ground it was allowed on', array(
	$entries[0]['kind'],
	$entries[0]['subject'],
	$entries[0]['actor'],
	$entries[0]['ground'],
	$entries[0]['evidence'],
	$entries[0]['data'],
), array( 'request_raised', $S1, 7, 'member', 'cache', array( 'request' => (int) array_keys( $rows )[0], 'kind' => 'mentor' ) ) );

// One open row per student per kind is a property of the store, so a second raise is refused at the
// door whoever calls it.
$again = WPCPM_Institution_Request::raise( 'mentor', $A, $S1, 7 );
ck( 'raise() refuses a second open one for the same student', is_wp_error( $again ) ? $again->get_error_code() : $again, 'wpcpm_request_open' );
ck( 'and writes neither a row nor an audit entry', array( count( stored() ), count( log_for( $A ) ) ), array( 1, 1 ) );

// What the Administrator Dashboard's "Requests from institutions" card draws and posts for it.
$mentor_row = array_keys( stored() )[0];
$shown      = render_decisions( 1, $mentor_row );

ck( 'the Administrator\'s card still draws both decisions for it', array(
	has( $shown, 'value="done"' ),
	has( $shown, 'value="declined"' ),
	has( $shown, 'name="request" value="' . (int) $mentor_row . '"' ),
), array( true, true, true ) );
ck( 'and a member is drawn none of it', render_decisions( 7, $mentor_row ), '' );
ck( 'its facts say what it is and who asked', array(
	WPCPM_Institution_Request::facts( $mentor_row )['kind'],
	WPCPM_Institution_Request::facts( $mentor_row )['kind_label'],
	WPCPM_Institution_Request::facts( $mentor_row )['student_name'],
	WPCPM_Institution_Request::facts( $mentor_row )['state'],
), array( 'mentor', 'A mentor is wanted', 'Anna Nowak', 'open' ) );
ck( 'and it is in the open queue', WPCPM_Institution_Request::open_requests( 10 ), array( (int) $mentor_row ) );

/* ---- the queue ----------------------------------------------------------- */

echo "\n=== The queue is oldest first and bounded ===\n";

$second = WPCPM_Institution_Request::raise( 'mentor', $B, $S3, 9, 'member' );
$third  = WPCPM_Institution_Request::raise( 'add', $A, $S2, 0 );
$first  = array_keys( stored() )[0];

// The first row is made oldest by hand rather than by waiting a second, which is also the
// case the ID tiebreak cannot answer: newer ID, older date.
$GLOBALS['posts'][ $first ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', 1755000000 );

ck( 'every open row, oldest first', WPCPM_Institution_Request::open_requests( 10 ), array( (int) $first, (int) $second, (int) $third ) );
ck( 'bounded by what the caller asked for', WPCPM_Institution_Request::open_requests( 2 ), array( (int) $first, (int) $second ) );
ck( 'and by the ceiling when the caller asks for nothing sensible', count( WPCPM_Institution_Request::open_requests( 0 ) ), 3 );
ck( 'the ceiling is what a limit above it is clamped to', WPCPM_Institution_Request::open_requests( 5000 ), WPCPM_Institution_Request::open_requests( 200 ) );

$facts = WPCPM_Institution_Request::facts( $second );
ck( 'the facts a queue row needs', array_keys( $facts ), array(
	'id', 'kind', 'kind_label', 'state', 'institution', 'institution_name', 'country', 'country_name',
	'student', 'student_name', 'actor', 'actor_name', 'note', 'at', 'closed_at', 'overdue', 'changes',
) );
ck( 'and a request of another kind has no changes to decide on', $facts['changes'], array() );
ck( 'named from the two indexes, with the country for routing', array(
	$facts['institution_name'],
	$facts['country_name'],
	$facts['student_name'],
	$facts['actor_name'],
	$facts['state'],
), array( 'Universidad Example', 'Costa Rica', 'Carla Vega', 'Cleo Beta', 'open' ) );
ck( 'no address anywhere in a queue row', preg_match( '/@example\.test/', serialize( $facts ) ), 0 );

// The threshold, from open question 3 in the design spec, answered on 2 September 2026:
// fourteen days, and not the review queue's three, which measures a different wait. The ages
// are set by hand because the stub dates its rows in 2025 and what is under test is the
// threshold rather than how long ago the fixture was written.
ck( 'the threshold is on the class rather than in prose', WPCPM_Institution_Request::OVERDUE_DAYS, 14 );

$GLOBALS['posts'][ $second ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - ( 15 * DAY_IN_SECONDS ) );
ck( 'a row that has waited longer than that is overdue', WPCPM_Institution_Request::facts( $second )['overdue'], true );

$GLOBALS['posts'][ $second ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - ( 13 * DAY_IN_SECONDS ) );
ck( 'and one still inside it is not', WPCPM_Institution_Request::facts( $second )['overdue'], false );

ck( 'an unknown post has no facts at all', WPCPM_Institution_Request::facts( 999999 ), array() );
ck( 'and neither has a post of another type', WPCPM_Institution_Request::facts( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'private' ) ) ), array() );

$decisions = render_decisions( 1, $second );
ck( 'the queue row carries both decisions', array(
	has( $decisions, 'value="done"' ),
	has( $decisions, 'value="declined"' ),
	has( $decisions, 'name="request" value="' . (int) $second . '"' ),
), array( true, true, true ) );
ck( 'with the nonce keyed to the request', has( $decisions, 'value="nonce-wpcpm_resolve_request_' . (int) $second . '"' ), true );
ck( 'and a member is drawn none of it', render_decisions( 9, $second ), '' );

/* ---- resolving ----------------------------------------------------------- */

echo "\n=== A manager resolves one, and declines another ===\n";

$GLOBALS['uid']     = 1;
$GLOBALS['referer'] = array();
$_POST              = array( 'request' => (int) $first, 'state' => 'done', 'wpcpm_request_note' => "Assigned Dana Mentor in Airtable.\nThe sync will carry it." );

// The first of the two is the mentor request that was already on record, raised above: the Administrator's
// side of that kind is what is closed here, with the capability, the nonce and the policy as for any other.
ck( 'the request closed first is the mentor request already on record', stored()[ $first ]['kind'], 'mentor' );
ck( 'it ends on the queue', run( 'handle_resolve' ), 'redirect:https://example.test/wp-admin/admin.php?page=wpcpm-institutions#wpcpm-queue' );
ck( 'the nonce it checked was keyed to the request', $GLOBALS['referer'], array( 'wpcpm_resolve_request_' . (int) $first ) );
ck( 'the row is closed as handled, with the note on it', array(
	stored()[ $first ]['state'],
	stored()[ $first ]['note'],
), array( 'done', "Assigned Dana Mentor in Airtable.\nThe sync will carry it." ) );
ck( 'who raised it is not overwritten by who closed it', stored()[ $first ]['actor'], 7 );
// When it was closed, which is a different fact from when it was raised and the one the
// Administrator Dashboard's "Recently closed" card is about (deep check FADMN-3).
ck( 'and the row carries the moment it was closed', abs( WPCPM_Institution_Request::facts( $first )['closed_at'] - time() ) <= 2, true );
ck( 'while an open row has no such moment', WPCPM_Institution_Request::facts( $third )['closed_at'], 0 );
ck( 'the manager is told, on the screen\'s own channel', flash_for( 1, 'institutions' ), 'request-done' );

$entries = log_for( $A );
ck( 'a second audit row, under the manager ground', array(
	count( $entries ),
	$entries[0]['kind'],
	$entries[0]['ground'],
	$entries[0]['actor'],
	$entries[0]['data'],
), array( 3, 'request_resolved', 'manager', 1, array( 'request' => (int) $first, 'kind' => 'mentor', 'state' => 'done' ) ) );
ck( 'carrying the manager\'s words', has( $entries[0]['message'], 'Assigned Dana Mentor in Airtable.' ), true );

$GLOBALS['uid'] = 2;
$_POST          = array( 'request' => (int) $second, 'state' => 'declined' );
run( 'handle_resolve' );

ck( 'a declined row is closed too', stored()[ $second ]['state'], 'declined' );
ck( 'and says so', flash_for( 2, 'institutions' ), 'request-declined' );
ck( 'the declined row leaves the queue', WPCPM_Institution_Request::open_requests( 10 ), array( (int) $third ) );
ck( 'and its closed row draws no decisions', render_decisions( 1, $second ), '' );

$GLOBALS['posts'][ $second ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - ( 60 * DAY_IN_SECONDS ) );
ck( 'and however long it waited, a closed row is never marked overdue', WPCPM_Institution_Request::facts( $second )['overdue'], false );

echo "\n=== A closed row cannot be moved again ===\n";

$closed = WPCPM_Institution_Request::settle( $first, 'declined', '', 1, 'manager' );
ck( 'the store refuses the transition', is_wp_error( $closed ) ? $closed->get_error_code() : $closed, 'wpcpm_request_state' );
ck( 'and left the row as it was', stored()[ $first ]['state'], 'done' );

clear_flash( 2 );
$GLOBALS['uid'] = 2;
$_POST          = array( 'request' => (int) $first, 'state' => 'done' );
run( 'handle_resolve' );
ck( 'the second manager to press it is told it was already closed', flash_for( 2, 'institutions' ), 'request-closed' );

// The single press takes the request's lock, as Mark all takes each member's: a press at the moment another holds it
// (Mark all reaching this student, or a second single press) closes nothing and says so, rather than closing it a
// second time with two history rows and the later note over the earlier (close an import at once, review 2).
clear_flash( 2 );
$GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $third ) ] = (string) ( time() + 300 );
$busy_rows = count( log_for( $A ) );
$_POST     = array( 'request' => (int) $third, 'state' => 'done', 'wpcpm_request_note' => 'Pressed at the same moment.' );
run( 'handle_resolve' );
ck( 'a press while another holds the request\'s lock closes nothing, writes no row, and says someone else is deciding it', array( flash_for( 2, 'institutions' ), stored()[ $third ]['state'], count( log_for( $A ) ) - $busy_rows ), array( 'details-busy', 'open', 0 ) );
ck( 'and what was typed is given back to its box, to send again', $GLOBALS['umeta'][2]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $third ]['typed'] ?? null, array( 'note' => 'Pressed at the same moment.' ) );
unset( $GLOBALS['umeta'][2]['wpcpm_flash'] );
ck( 'and the lock it found held is left to the press that holds it', isset( $GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $third ) ] ), true );
unset( $GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $third ) ] );
ck( 'a press that closed its request let the lock go', isset( $GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $first ) ] ), false );

clear_flash( 2 );
$_POST = array( 'request' => (int) $third, 'state' => 'open' );
run( 'handle_resolve' );
ck( 'and nothing reopens a row', array( flash_for( 2, 'institutions' ), stored()[ $third ]['state'] ), array( 'request-state', 'open' ) );

clear_flash( 2 );
$_POST = array( 'request' => 999999, 'state' => 'done' );
run( 'handle_resolve' );
ck( 'a request that is not there says so', flash_for( 2, 'institutions' ), 'request-gone' );

echo "\n=== Only a program manager resolves ===\n";

$GLOBALS['uid'] = 7;
$_POST          = array( 'request' => (int) $third, 'state' => 'done' );
ck( 'a member of the institution cannot', run( 'handle_resolve' ), 'wp_die:You do not have permission to manage the program.' );
ck( 'and the row is untouched', stored()[ $third ]['state'], 'open' );

/* ---- the invariant, and what may bound the lookup that holds it ---------- */

echo "\n=== One open row per student per kind, whatever else is open ===\n";

// The invariant is only as good as the lookup: `open_for()` answering 0 is the whole of what
// lets a second row be written, so a busy institution must not be able to hide the first one
// behind other people's rows. Two hundred and one of them, with the row under test written
// last so that any oldest-first window would leave it out.
$C  = 'recWINDOW00000001'; // an institution with more open rows than any window.
$S4 = 'recS0000000000004'; // its student, asked after last of all.

for ( $i = 1; $i <= WPCPM_Institution_Request::QUEUE_MAX; $i++ ) {
	seed_open( 'mentor', $C, sprintf( 'recWFILL%09d', $i ) );
}

$late = seed_open( 'mentor', $C, $S4 );

ck( 'the newest open row is found behind a ceiling\'s worth of others', WPCPM_Institution_Request::open_for( 'mentor', $C, $S4 ), $late );

$duplicate = WPCPM_Institution_Request::raise( 'mentor', $C, $S4, 7 );

ck( 'so the store still refuses a second for that student', is_wp_error( $duplicate ) ? $duplicate->get_error_code() : $duplicate, 'wpcpm_request_open' );
ck( 'and wrote nothing', stored_for( $C ), WPCPM_Institution_Request::QUEUE_MAX + 1 );

echo "\n=== The lookup answers about one kind, one student and one institution ===\n";

$D    = 'recFILTER00000001';
$S5   = 'recS0000000000005';
$mine = seed_open( 'mentor', $D, $S5 );

ck( 'the open row is found', WPCPM_Institution_Request::open_for( 'mentor', $D, $S5 ), $mine );
ck( 'a different kind is not that row', WPCPM_Institution_Request::open_for( 'add', $D, $S5 ), 0 );
ck( 'and neither is a different student', WPCPM_Institution_Request::open_for( 'mentor', $D, $S4 ), 0 );
ck( 'nor the same student at a different institution', WPCPM_Institution_Request::open_for( 'mentor', $C, $S5 ), 0 );

// The database collates `recABC` and `recabc` as one string and Airtable does not, which is
// what the two `strcmp()` re-checks under the query are for. The stub above matches meta the
// way MySQL would, so a missing re-check shows up here.
ck( 'and neither ID is matched the way the database would match it', array(
	WPCPM_Institution_Request::open_for( 'mentor', strtolower( $D ), $S5 ),
	WPCPM_Institution_Request::open_for( 'mentor', $D, strtolower( $S5 ) ),
), array( 0, 0 ) );

update_post_meta( $mine, WPCPM_Institution_Request::META_STATE, WPCPM_Institution_Request::STATE_DONE );
ck( 'and a closed row is not an open one', WPCPM_Institution_Request::open_for( 'mentor', $D, $S5 ), 0 );

/* ---- the shape of the file ---------------------------------------------- */

echo "\n=== The order of the checks, and the boundary ===\n";

$src = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-request.php' );

ck( 'the file has no handler for a school to raise a mentor request with', method_body( $src, 'handle_request' ), null );

$resolve_body = method_body( $src, 'handle_resolve' );
ck( 'resolving checks the capability before the nonce', before( $resolve_body, 'current_user_can', 'check_admin_referer' ), true );
ck( 'and the nonce before the policy', before( $resolve_body, 'check_admin_referer', 'WPCPM_Institution_Policy::decide' ), true );
ck( 'with the subject read from the post and never from the form', has( $resolve_body, 'subject_post( $post, self::META_INSTITUTION )' ), true );
// The same, for the same reason: a manager passes `decide()` on every institution, so no
// account this suite can sign in as would behave differently with the refusal deleted.
ck( 'and refusing on the decision\'s own answer there too', (bool) preg_match( '/if \( empty\( \$decision\[\'allowed\'\] \) \) \{\s*wp_die\(/', (string) $resolve_body ), true );

// Section 13: this records that a mentor is wanted, it does not negotiate one. Nothing in the
// file may reach Airtable, and nothing may write a mentor anywhere. A school's details are written to
// the base by the details class and by nothing here.
ck( 'nothing here talks to Airtable', preg_match( '/WPCPM_Airtable|update_records|create_records/', $src ), 0 );
// Mail is the details kind's alone (a mentor request is told to nobody): the four emails about a
// school's details, sent from the two helpers that send, through the template registry, and from
// nowhere else in the file.
$mail_managers = (string) method_body( $src, 'mail_managers' );
$mail_account  = (string) method_body( $src, 'mail_account' );
$without_mail  = str_replace( array( $mail_managers, $mail_account ), '', $src );
ck( 'and nothing here sends mail but the two helpers that send the details emails', array(
	'' !== $mail_managers && '' !== $mail_account,
	preg_match( '/WPCPM_Mail::|notify_managers/', $without_mail ),
	preg_match_all( '/WPCPM_Mail_Templates::mail\(/', $src ),
), array( true, 0, 2 ) );

ck( 'no institution ID is compared with === anywhere in the file', preg_match( '/\$institution\s*===|===\s*\$institution/', $src ), 0 );
// The same lookup decides under the school's lock, so it must see an open row another request
// made a moment ago and not the answer this request's own query cache filled before the lock.
$matching_body = (string) method_body( $src, 'open_matching' );
$matching_call = strpos( $matching_body, 'get_posts(' );
$matching_args = '';
if ( false !== $matching_call ) {
	$depth = 1;
	$end   = $matching_call + strlen( 'get_posts(' );
	$begin = $end;
	while ( $end < strlen( $matching_body ) && $depth > 0 ) {
		if ( '(' === $matching_body[ $end ] ) { ++$depth; } elseif ( ')' === $matching_body[ $end ] ) { --$depth; }
		++$end;
	}
	$matching_args = substr( $matching_body, $begin, $end - $begin - 1 );
}
ck( 'the lookup behind an open row reads fresh: its get_posts() asks for no cached results', false !== $matching_call && 1 === preg_match( "/'cache_results'\s*=>\s*false\b/", $matching_args ), true );
ck( 'every state change goes through the two writers', preg_match_all( '/update_post_meta\(\s*\$post_id,\s*self::META_STATE/', $src ), 2 );

$GLOBALS['hooks'] = array();
WPCPM_Institution_Request::init();
ck( 'the post type and the four handlers are registered, one of them closing a list\'s requests at once, and nothing posts a school\'s mentor request', $GLOBALS['hooks'], array(
	'init',
	'admin_post_wpcpm_resolve_request',
	'admin_post_wpcpm_resolve_requests',
	'admin_post_wpcpm_decide_details',
	'admin_post_wpcpm_withdraw_details',
) );

WPCPM_Institution_Request::register_post_type();
ck( 'the post type is invisible everywhere', array(
	$GLOBALS['registered'][0],
	$GLOBALS['registered'][1]['public'],
	$GLOBALS['registered'][1]['show_ui'],
	$GLOBALS['registered'][1]['show_in_rest'],
	$GLOBALS['registered'][1]['publicly_queryable'],
	$GLOBALS['registered'][1]['map_meta_cap'],
), array( 'wpcpm_inst_request', false, false, false, false, true ) );

ck( 'and nothing is granted its capability type', $GLOBALS['registered'][1]['capability_type'], array( 'wpcpm_inst_request', 'wpcpm_inst_requests' ) );

WPCPM_Institution_Request::delete_all();
ck( 'uninstall removes every request', stored(), array() );
ck( 'and the audit rows are left for the audit log to remove', count( log_for( $A ) ) > 0, true );

$dashes = array();

foreach ( array(
	'includes/modules/class-wpcpm-institution-request.php',
	'bin/test-institution-request.php',
) as $rel ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) ) {
		$dashes[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in either file', $dashes, array() );

echo "\n=== Closed requests ===\n";

// One handled and one declined, on top of the open fixture rows; the closed reader lists
// only those two, newest edit first, and the open reader still ignores them.
$done = wp_insert_post( array( 'post_type' => WPCPM_Institution_Request::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Handled' ) );
update_post_meta( $done, WPCPM_Institution_Request::META_STATE, WPCPM_Institution_Request::STATE_DONE );
$GLOBALS['posts'][ $done ]->post_modified_gmt = '2026-09-01 10:00:00';
$declined = wp_insert_post( array( 'post_type' => WPCPM_Institution_Request::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Declined' ) );
update_post_meta( $declined, WPCPM_Institution_Request::META_STATE, WPCPM_Institution_Request::STATE_DECLINED );
$GLOBALS['posts'][ $declined ]->post_modified_gmt = '2026-09-02 10:00:00';

ck( 'closed requests, the one closed last on top', WPCPM_Institution_Request::closed_requests(), array( $declined, $done ) );
ck( 'capped', WPCPM_Institution_Request::closed_requests( 1 ), array( $declined ) );
ck( 'and the open reader does not list them', array_intersect( WPCPM_Institution_Request::open_requests( 200 ), array( $done, $declined ) ), array() );

// The order is the closing, not the raising: nothing ever moves post_modified off post_date
// here (settle() writes meta only), so the list used to be in the order the rows were opened
// and a request raised in January and handled today sank to the bottom of it, or off the cap
// (deep check FADMN-3). This row was raised last and closed first, so it comes last.
$late = wp_insert_post( array( 'post_type' => WPCPM_Institution_Request::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Raised last, closed first' ) );
update_post_meta( $late, WPCPM_Institution_Request::META_STATE, WPCPM_Institution_Request::STATE_DONE );
update_post_meta( $late, WPCPM_Institution_Request::META_CLOSED_AT, 1756000000 );
update_post_meta( $done, WPCPM_Institution_Request::META_CLOSED_AT, 1756100000 );
update_post_meta( $declined, WPCPM_Institution_Request::META_CLOSED_AT, 1756200000 );

ck( 'a row raised last and closed first sits under both of them', WPCPM_Institution_Request::closed_requests(), array( $declined, $done, $late ) );

// And a row closed before 1.99.0, which has no stamp at all, is still listed rather than
// dropped by the join that orders the others.
delete_post_meta( $done, WPCPM_Institution_Request::META_CLOSED_AT );
ck( 'a row with no stamp is still in the list, at the end of it', WPCPM_Institution_Request::closed_requests(), array( $declined, $late, $done ) );

// Two queries, because one cannot order both halves. Asked together in an `OR` group, the
// unstamped rows were ordered by an alias the WHERE had not pinned: whatever meta value
// MySQL handed back per group, then the ID (deep check FADMN-3, fix round). Asked apart, the
// legacy half is ordered by the only date it has, its post date - so a row raised long ago
// sits under a row raised last week however their IDs run.
$ancient = wp_insert_post( array( 'post_type' => WPCPM_Institution_Request::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Closed years ago' ) );
update_post_meta( $ancient, WPCPM_Institution_Request::META_STATE, WPCPM_Institution_Request::STATE_DECLINED );
$GLOBALS['posts'][ $ancient ]->post_date_gmt = '2024-03-01 09:00:00';

ck( 'the stamped rows first, and the legacy ones under them in the order they were raised, newest first', WPCPM_Institution_Request::closed_requests(), array( $declined, $late, $done, $ancient ) );

// The note is the manager's own words, and nothing stops one opening with a number. Under
// the OR group that number was a candidate sort key for the row it belongs to, so a request
// closed before 1.99.0 could be handed the top of a card headed "closed last".
update_post_meta( $done, WPCPM_Institution_Request::META_NOTE, '9000000000 is the ticket they quoted' );

ck( 'and a legacy row whose note opens with a long number is still under the stamped ones', WPCPM_Institution_Request::closed_requests(), array( $declined, $late, $done, $ancient ) );

// The cap is the card's, not each query's: the legacy half is asked for what is left of it.
ck( 'the cap counts both halves together', WPCPM_Institution_Request::closed_requests( 3 ), array( $declined, $late, $done ) );

$GLOBALS['queries'] = array();

ck( 'and when the stamped rows fill the cap the legacy half is not asked for at all', array( WPCPM_Institution_Request::closed_requests( 2 ), count( $GLOBALS['queries'] ) ), array( array( $declined, $late ), 1 ) );

echo "\n=== A closing note keeps its backslashes ===\n";

// Post meta unslashes what it is handed, as core's does, and the note is read from the form
// unslashed: it keeps a backslash only when it is written as a slashed copy.
$typed_note = 'Filed under C:\drafts\mentors, two \\\\ in a row, as "reassigned".';
$typed_req  = WPCPM_Institution_Request::raise( 'mentor', $A, $S1, 7 );
$GLOBALS['uid'] = 1;
$_POST          = array( 'request' => (int) $typed_req, 'state' => 'done', 'wpcpm_request_note' => $typed_note );
run( 'handle_resolve' );

ck( 'a request is raised for the check', is_int( $typed_req ) && $typed_req > 0, true );
ck( 'and its closing note is kept exactly as typed', get_post_meta( (int) $typed_req, WPCPM_Institution_Request::META_NOTE, true ), $typed_note );

echo "\n=== A closing note the cleaner would take words from is refused, and kept as typed ===\n";

// "Kids <12 free, adults >18 pay": core's cleaner takes "<12 free, adults >" for a tag and drops
// it, words and all. The note goes on the row and on its audit entry, the record somebody reads a
// year later, so such a note is refused before either is written, in the words of the button that
// was pressed, and the box gets back what was typed: for that request, for that manager, once.
$GLOBALS['users'][3] = new WP_User( 3, 'Third Manager', 'administrator+third@example.test', array( 'administrator' ) );
$GLOBALS['users'][4] = new WP_User( 4, 'Fourth Manager', 'administrator+fourth@example.test', array( 'administrator' ) );
$GLOBALS['manage'][] = 3;
$GLOBALS['manage'][] = 4;
$lossy_close         = "Assigned Dana: kids <12 free, adults >18 pay.\r\nThe sync will carry it.";
$lossy_kept          = str_replace( "\r\n", "\n", $lossy_close );
$open_for_loss       = seed_open( 'mentor', $A, 'recS0000000000101' );
$open_for_decline    = seed_open( 'mentor', $A, 'recS0000000000102' );
$logged              = count( log_for( $A ) );
$queue_back          = 'redirect:https://example.test/wp-admin/admin.php?page=wpcpm-institutions#wpcpm-queue';

$GLOBALS['uid'] = 1;
clear_flash( 1 );
$_POST          = array( 'request' => $open_for_loss, 'state' => 'done', 'wpcpm_request_note' => $lossy_close );
$went           = run( 'handle_resolve' );
$left           = $GLOBALS['umeta'][1]['wpcpm_flash'] ?? array();
ck( 'Mark as handled with such a note is refused, and the row is left open: no note, no closing moment, no audit entry', array(
	$went,
	$left['institutions'] ?? '',
	stored()[ $open_for_loss ]['state'],
	stored()[ $open_for_loss ]['note'],
	WPCPM_Institution_Request::facts( $open_for_loss )['closed_at'],
	count( log_for( $A ) ),
), array( $queue_back, 'request-done-loss', 'open', '', 0, $logged ) );
ck( 'what was typed waits for that request\'s box, a line break read as the one LF the box counts', $left[ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $open_for_loss ]['typed'] ?? null, array( 'note' => $lossy_kept ) );

clear_flash( 2 );
$GLOBALS['uid'] = 2;
$_POST          = array( 'request' => $open_for_decline, 'state' => 'declined', 'wpcpm_request_note' => $lossy_close );
$went           = run( 'handle_resolve' );
ck( 'and so is Decline, in its own words', array( $went, flash_for( 2, 'institutions' ), stored()[ $open_for_decline ]['state'], count( log_for( $A ) ) ), array( $queue_back, 'request-declined-loss', 'open', $logged ) );
clear_flash( 2 );
$GLOBALS['uid'] = 1;

ck( 'each sentence names the box by its label and says to press that button again', array(
	WPCPM_Institution_Request::messages()['request-done-loss'] ?? null,
	WPCPM_Institution_Request::messages()['request-declined-loss'] ?? null,
), array(
	array( 'error', 'Nothing was marked as handled, because WordPress would remove part of what you typed in "What you did about it". To keep every word, put a space after each "<" (or write "less than") and after each "%", then mark it as handled again.' ),
	array( 'error', 'Nothing was declined, because WordPress would remove part of what you typed in "What you did about it". To keep every word, put a space after each "<" (or write "less than") and after each "%", then decline it again.' ),
) );

// The next page is a new request, which reads the flash afresh. `WPCPM_Flash::take()` memoizes per
// person and per channel for the life of a request, and the press above took this channel once
// already, so a manager of their own holding what the press left stands in for that next page.
$other_manager = render_decisions( 2, $open_for_loss );
$GLOBALS['umeta'][3]['wpcpm_flash'] = $left;
clear_flash( 1 );
$elsewhere     = render_decisions( 3, $open_for_decline );
$given_back    = render_decisions( 3, $open_for_loss );
$taken         = isset( $GLOBALS['umeta'][3]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $open_for_loss ] );
// What one request's box holds as drawn on the parts (`WPCPM_UI::field()`), the line feed the parser drops after
// the opening tag included; null when the drawing has no box of that request (Task 18b: the old form is gone).
$box           = static function ( $html, $id ) {
	return preg_match( '#<textarea [^>]*id="wpcpm-request-note-' . (int) $id . '" name="wpcpm_request_note"[^>]*>(.*?)</textarea>#s', (string) $html, $m ) ? $m[1] : null;
};
ck( 'on the Administrator Dashboard the next page gives the typing back exactly, in that request\'s box, once', array(
	$box( $given_back, $open_for_loss ) === "\n" . esc_textarea( $lossy_kept ),
	substr_count( $given_back, '<textarea' ),
	$taken,
), array( true, 1, false ) );
ck( 'another request\'s box and another manager never see it', array(
	$box( $elsewhere, $open_for_decline ),
	$box( $other_manager, $open_for_loss ),
), array( "\n", "\n" ) );
unset( $GLOBALS['umeta'][3] );
$GLOBALS['uid'] = 1;

// Counted as typed and refused rather than cut: a note that fits its box is kept whole, though the
// cleaner writes a "<" that opens no tag, and each quote mark and ampersand after it, as an entity
// and so stores it longer than the box counted; one over the limit as typed is refused.
$fits = mb_substr( str_repeat( 'Asked Dana < 12 & "up": ', 100 ), 0, WPCPM_Institution_Request::MAX_NOTE );
ck( 'the note below fits its box as typed while the cleaner stores it longer', array( WPCPM_Typed_Text::typed_length( $fits ), mb_strlen( sanitize_textarea_field( $fits ) ) > WPCPM_Institution_Request::MAX_NOTE, WPCPM_Typed_Text::cleaner_loses( $fits, 'lines' ) ), array( WPCPM_Institution_Request::MAX_NOTE, true, false ) );
$_POST = array( 'request' => $open_for_loss, 'state' => 'done', 'wpcpm_request_note' => $fits );
run( 'handle_resolve' );
ck( 'so the row is closed with every word of it, none cut', array( flash_for( 1, 'institutions' ), stored()[ $open_for_loss ]['state'], stored()[ $open_for_loss ]['note'] === trim( sanitize_textarea_field( $fits ) ) ), array( 'request-done', 'done', true ) );
clear_flash( 1 );

$_POST = array( 'request' => $open_for_decline, 'state' => 'declined', 'wpcpm_request_note' => str_repeat( 'a', WPCPM_Institution_Request::MAX_NOTE + 1 ) );
run( 'handle_resolve' );
ck( 'a note over the limit as typed is refused, the row left open, the typing kept up to the box\'s room', array(
	flash_for( 1, 'institutions' ),
	stored()[ $open_for_decline ]['state'],
	mb_strlen( (string) ( $GLOBALS['umeta'][1]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $open_for_decline ]['typed']['note'] ?? '' ) ),
), array( 'request-declined-long', 'open', WPCPM_Institution_Request::MAX_NOTE ) );
clear_flash( 1 );
ck( 'and each length sentence names the box and the button', array(
	WPCPM_Institution_Request::messages()['request-done-long'] ?? null,
	WPCPM_Institution_Request::messages()['request-declined-long'] ?? null,
), array(
	array( 'error', 'Nothing was marked as handled. What you typed in "What you did about it" is longer than 2000 characters: shorten it and mark it as handled again.' ),
	array( 'error', 'Nothing was declined. What you typed in "What you did about it" is longer than 2000 characters: shorten it and decline it again.' ),
) );

// The limit is counted on what was typed, as the box counts it, in the handler and in `settle()`
// alike: a reference typed out after a "<", which the cleaner writes in core's longer form (`&#9;`
// as `&#009;`), is counted as it was typed, and so is an entity typed out.
$at_most_typed = str_repeat( 'Asked Dana < 12 &#9; ok. ', 79 ) . 'Our next sync carries it.';
ck( 'the note below is 2,000 characters as typed, and the count of what the cleaner keeps reads it as more', array( WPCPM_Typed_Text::box_length( $at_most_typed ), WPCPM_Typed_Text::typed_length( sanitize_textarea_field( $at_most_typed ) ) > WPCPM_Institution_Request::MAX_NOTE, WPCPM_Typed_Text::cleaner_loses( $at_most_typed, 'lines' ) ), array( WPCPM_Institution_Request::MAX_NOTE, true, false ) );
$open_at_most = seed_open( 'mentor', $A, 'recS0000000000103' );
$_POST        = array( 'request' => $open_at_most, 'state' => 'done', 'wpcpm_request_note' => $at_most_typed );
run( 'handle_resolve' );
ck( 'so the row is closed with every word of it, none cut on the way to the store', array( flash_for( 1, 'institutions' ), stored()[ $open_at_most ]['state'], stored()[ $open_at_most ]['note'] === trim( sanitize_textarea_field( $at_most_typed ) ) ), array( 'request-done', 'done', true ) );
clear_flash( 1 );

$open_over = seed_open( 'mentor', $A, 'recS0000000000104' );
$_POST     = array( 'request' => $open_over, 'state' => 'declined', 'wpcpm_request_note' => str_repeat( '&lt;', 500 ) . '.' );
run( 'handle_resolve' );
ck( 'a note of 2,001 characters as typed, each "&lt;" typed out, is refused, the row left open, the typing kept up to the box\'s room', array(
	flash_for( 1, 'institutions' ),
	stored()[ $open_over ]['state'],
	$GLOBALS['umeta'][1]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $open_over ]['typed']['note'] ?? null,
), array( 'request-declined-long', 'open', str_repeat( '&lt;', 500 ) ) );
clear_flash( 1 );

// For a caller that refused nothing, the cut still stands, counted the same way: on the typing it
// hands, or on the note when it hands none.
$open_cut = seed_open( 'mentor', $A, 'recS0000000000105' );
ck( 'settle() handed no typing cuts a note over the limit at the limit', array( WPCPM_Institution_Request::settle( $open_cut, 'done', str_repeat( 'a', WPCPM_Institution_Request::MAX_NOTE + 5 ), 1, 'manager' ), mb_strlen( stored()[ $open_cut ]['note'] ) ), array( true, WPCPM_Institution_Request::MAX_NOTE ) );
$open_kept = seed_open( 'mentor', $A, 'recS0000000000106' );
ck( 'and handed the typing, keeps whole a note that fits as typed', array( WPCPM_Institution_Request::settle( $open_kept, 'done', trim( sanitize_textarea_field( $at_most_typed ) ), 1, 'manager', $at_most_typed ), stored()[ $open_kept ]['note'] === trim( sanitize_textarea_field( $at_most_typed ) ) ), array( true, true ) );

// A clean note closes the row as before, and its press drops what an earlier refusal of the form
// kept, pressed by a manager whose flash this run has not read for that request yet.
$GLOBALS['uid'] = 4;
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Institution_Request::TYPED_NOTE, $open_for_decline ), 'note', 'An earlier refused note', WPCPM_Institution_Request::MAX_NOTE );
$was_kept = isset( $GLOBALS['umeta'][4]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $open_for_decline ] );
$_POST    = array( 'request' => $open_for_decline, 'state' => 'declined', 'wpcpm_request_note' => 'Declined: the student has left.' );
run( 'handle_resolve' );
ck( 'a clean note closes the row as before, and the press dropped what the refusal before it kept', array(
	$was_kept,
	flash_for( 4, 'institutions' ),
	stored()[ $open_for_decline ]['state'],
	stored()[ $open_for_decline ]['note'],
	isset( $GLOBALS['umeta'][4]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $open_for_decline ] ),
), array( true, 'request-declined', 'declined', 'Declined: the student has left.', false ) );
unset( $GLOBALS['umeta'][4] );
$GLOBALS['uid'] = 1;

/* ---- a school's details request (Institutions release 2) ---------------- */

const DET_COSTA  = 'recCR000000000001';
const DET_POLAND = 'recPL000000000001';

$GLOBALS['users'][30]   = new WP_User( 30, 'School Representative', 'rep@example.test', array( 'subscriber' ) );
$GLOBALS['users'][31]   = new WP_User( 31, 'Another Representative', 'colleague@example.test', array( 'subscriber' ) );
$GLOBALS['users'][32]   = new WP_User( 32, 'Nameless', 'nameless@example.test', array( 'subscriber' ) );
$GLOBALS['users'][32]->display_name = '';

/**
 * One school the details request is about: the pipeline index row an Administrator reads "On record
 * now" from, its agreement settled, and two accounts that act for it, 30 and 31. Every school is the
 * same school under another record ID, so each scenario starts from the same facts.
 *
 * @param int $n Which school.
 * @return string Its Institutions record ID.
 */
function det_school( $n ) {
	$id = sprintf( 'recDETAILS%07d', $n );

	$GLOBALS['index'][ $id ]    = array(
		'record_id'      => $id,
		'name'           => 'Example University ',
		'stage'          => 'Confirmed',
		'country'        => DET_COSTA,
		'country_name'   => 'Costa Rica',
		'city'           => 'San Jose',
		'website'        => 'https://example.edu',
		'contact_person' => 'School Contact',
		'contact_email'  => 'contact@example.test',
	);
	$GLOBALS['settled'][]       = $id;
	$GLOBALS['memberships'][30] = array( $id );
	$GLOBALS['memberships'][31] = array( $id );

	return $id;
}

/** What a school's form changes: the name and the website. */
function det_asked( $id, array $values = array() ) {
	return WPCPM_Institution_Details::changes(
		$id,
		array_merge(
			array(
				'name'    => 'Example University of Valencia',
				'website' => 'https://uev.example.edu',
			),
			$values
		)
	);
}

/** Start a scenario clean: no mail, no PATCH, no lock, no event, the settings and the pages in place. */
function det_fresh() {
	$GLOBALS['mail']     = array();
	$GLOBALS['patched']  = array();
	$GLOBALS['airtable'] = true;
	$GLOBALS['events']   = array();
	$GLOBALS['settings'] = array(
		'institutions_table'      => 'tblInstitutions1',
		'institutions_name_field' => '',
		'agreement_notify'        => 'admins@example.test, manager@example.test',
	);

	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( (string) $name, 'wpcpm_req_lock_' ) ) {
			unset( $GLOBALS['opts'][ $name ] );
		}
	}

	$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ] = array(
		'v'    => WPCPM_Countries::VERSION,
		'read' => 1756000000,
		'rows' => array(
			DET_COSTA  => array( 'name' => 'Costa Rica', 'manager' => '', 'email' => '', 'calendly' => '' ),
			DET_POLAND => array( 'name' => 'Poland', 'manager' => '', 'email' => '', 'calendly' => '' ),
		),
	);

	WPCPM_Administrators_Dashboard::$url = 'https://example.test/administrator-dashboard/';
	WPCPM_Institutions_Dashboard::$url   = 'https://example.test/institution-dashboard/';

	foreach ( array( 1, 2, 3, 4, 30, 31 ) as $uid ) {
		clear_flash( $uid );
	}
}

/** Raise a school's request as its account 30, the way the school's card will. */
function det_raise( $id, array $changes = array(), $actor = 30, $ground = 'member' ) {
	return WPCPM_Institution_Request::raise_details( $id, array() === $changes ? det_asked( $id ) : $changes, $actor, $ground );
}

/** Post the Administrator's decision on a details request, as one account. */
function det_decide( $uid, $request, $decision, $note = '' ) {
	$GLOBALS['uid']     = $uid;
	$GLOBALS['referer'] = array();
	$_POST              = array( 'request' => $request, 'decision' => $decision, 'wpcpm_request_note' => $note );

	return run( 'handle_details_decide' );
}

/** Post the school's withdrawal of a details request, as one account. */
function det_withdraw( $uid, $request, array $extra = array() ) {
	$GLOBALS['uid']     = $uid;
	$GLOBALS['referer'] = array();
	$_POST              = array_merge( array( 'request' => $request ), $extra );

	return run( 'handle_details_withdraw' );
}

/** The mails sent under one email id, as the mail layer was handed them. */
function det_mails( $context ) {
	return array_values(
		array_filter(
			$GLOBALS['mail'],
			static function ( $mail ) use ( $context ) {
				return $context === $mail['context'];
			}
		)
	);
}

/** The audit rows of one kind about one school, newest first. */
function det_rows( $id, $kind ) {
	return array_values(
		array_filter(
			log_for( $id ),
			static function ( $row ) use ( $kind ) {
				return $kind === $row['kind'];
			}
		)
	);
}

/** What a request holds in the store, whatever its state. */
function det_state( $request ) {
	return get_post_meta( (int) $request, '_wpcpm_req_state', true );
}

$DET   = det_school( 1 );
$queue = 'redirect:https://example.test/wp-admin/admin.php?page=wpcpm-institutions#wpcpm-queue';

echo "\n=== A school's details request: the changes it holds, and raising it ===\n";

det_fresh();
$asked = det_asked( $DET );

ck( 'the changes a form made are the two details, each with what the program has and what was asked', $asked, array(
	'name'    => array( 'from' => 'Example University', 'to' => 'Example University of Valencia' ),
	'website' => array( 'from' => 'https://example.edu', 'to' => 'https://uev.example.edu' ),
) );

$GLOBALS['uid'] = 30;
$raised         = WPCPM_Institution_Request::raise_details( $DET, $asked, 30, 'member' );

ck( 'raising it answers the new request\'s post', is_int( $raised ) && $raised > 0, true );
ck( 'the request holds its kind, the school, no student, the state, no note, who asked and the changes as given', array(
	get_post_meta( $raised, '_wpcpm_req_kind', true ),
	get_post_meta( $raised, '_wpcpm_req_institution', true ),
	get_post_meta( $raised, '_wpcpm_req_student', true ),
	get_post_meta( $raised, '_wpcpm_req_state', true ),
	get_post_meta( $raised, '_wpcpm_req_note', true ),
	(int) get_post_meta( $raised, '_wpcpm_req_actor', true ),
	get_post_meta( $raised, WPCPM_Institution_Request::META_CHANGES, true ),
), array( 'details', $DET, '', 'open', '', 30, $asked ) );
ck( 'the new names are the ones the plan gives them', array(
	WPCPM_Institution_Request::KIND_DETAILS,
	WPCPM_Institution_Request::STATE_WITHDRAWN,
	WPCPM_Institution_Request::META_CHANGES,
	WPCPM_Institution_Request::ACTION_DETAILS_DECIDE,
	WPCPM_Institution_Request::ACTION_DETAILS_WITHDRAW,
), array( 'details', 'withdrawn', '_wpcpm_req_changes', 'wpcpm_decide_details', 'wpcpm_withdraw_details' ) );
ck( 'it is private, like every request', $GLOBALS['posts'][ $raised ]->post_status, 'private' );

$entries = log_for( $DET );
ck( 'one request_raised row is written, naming the kind and the details by name and none of their values', array(
	count( $entries ),
	$entries[0]['kind'],
	$entries[0]['subject'],
	$entries[0]['actor'],
	$entries[0]['ground'],
	$entries[0]['evidence'],
	$entries[0]['data'],
	has( $entries[0]['message'] . serialize( $entries[0]['data'] ), 'Valencia' ),
), array( 1, 'request_raised', $DET, 30, 'member', 'cache', array( 'request' => $raised, 'kind' => 'details', 'fields' => array( 'name', 'website' ) ), false ) );
ck( 'and it says what was asked, in a sentence the school\'s history can show', $entries[0]['message'], 'A change to its details. Raised by the institution and waiting for an Administrator.' );

$sent = det_mails( 'institution-details-request' );
ck( 'the people the setting names are emailed once each, an account by its own send and an address by a bare one', array(
	count( $GLOBALS['mail'] ),
	array_column( $sent, 'to' ),
), array( 2, array( 'admins@example.test', 'manager@example.test' ) ) );
ck( 'the email says who asked, for which school, what, and where an Administrator decides', array(
	$sent[0]['subject'],
	$sent[0]['body'],
), array(
	'[Example Site] Example University asks to correct its details',
	"School Representative asks to correct Example University's details:\r\n\r\nName: Example University, asked to be Example University of Valencia\r\nWebsite: https://example.edu, asked to be https://uev.example.edu\r\n\r\nNothing is changed until an Administrator approves it. Approve or decline it on the Administrator Dashboard: https://example.test/administrator-dashboard/#wpcpm-requests",
) );

ck( 'nothing was written to Airtable, the index or the school\'s record: a request writes nothing but itself', array(
	$GLOBALS['patched'],
	$GLOBALS['index'][ $DET ]['name'],
	$GLOBALS['records'],
), array( array(), 'Example University ', array() ) );

echo "\n=== raise() is not the door for a details request ===\n";

// A details request is about no student, and has its own door, `raise_details()`, with the school's lock and
// its one-open check. `raise()` knew the kind (it is in `kinds()`) and a caller that gave it a student would
// have made a details request with none of those: a row with a student on it, no changes to approve, and
// a second open one beside the school's first.
det_fresh();
$door_school  = det_school( 70 );
$door_before  = array( stored_for( $door_school ), count( log_for( $door_school ) ), $GLOBALS['mail'] );
$through_raise = WPCPM_Institution_Request::raise( WPCPM_Institution_Request::KIND_DETAILS, $door_school, $S1, 30, 'member' );
ck( 'raise() refuses the details kind, with the code of a kind it does not take', array( is_wp_error( $through_raise ), is_wp_error( $through_raise ) ? $through_raise->get_error_code() : null ), array( true, 'wpcpm_request_kind' ) );
ck( 'and says so in a sentence of its own, not "not a kind this site keeps", which details is', is_wp_error( $through_raise ) ? $through_raise->get_error_message() : null, 'A request to correct a school\'s details is raised from its details card, and not here.' );
ck( 'and made no row, wrote no history and sent no email', array( stored_for( $door_school ), count( log_for( $door_school ) ), $GLOBALS['mail'] ), $door_before );
ck( 'whatever student it is given, and even for a school with nothing open', array(
	is_wp_error( WPCPM_Institution_Request::raise( 'details', $door_school, '', 1 ) ),
	is_wp_error( WPCPM_Institution_Request::raise( 'details', $door_school, $S9, 1, 'manager' ) ),
	stored_for( $door_school ),
), array( true, true, $door_before[0] ) );

echo "\n=== One request is open per school ===\n";

det_fresh();
$posts_before = count( stored() );
$again        = WPCPM_Institution_Request::raise_details( $DET, det_asked( $DET, array( 'city' => 'Heredia' ) ), 31, 'member' );

ck( 'a second raise for the same school is refused, in the sentence a school reads', array(
	is_wp_error( $again ) ? $again->get_error_code() : $again,
	is_wp_error( $again ) ? $again->get_error_message() : '',
), array( 'wpcpm_request_open', 'One change is already waiting for an Administrator.' ) );
ck( 'and no second request, row of history or email was made', array( count( stored() ), count( det_rows( $DET, 'request_raised' ) ), $GLOBALS['mail'] ), array( $posts_before, 1, array() ) );
ck( 'the sentence is the class\'s one, which the details card tells a post it can see will be refused in the same words', array( WPCPM_Institution_Request::open_message(), is_wp_error( $again ) ? $again->get_error_message() : '' ), array( 'One change is already waiting for an Administrator.', WPCPM_Institution_Request::open_message() ) );

$other_school = det_school( 2 );
$GLOBALS['memberships'][30] = array( $DET );
$other_raised = WPCPM_Institution_Request::raise_details( $other_school, det_asked( $other_school ), 30, 'member' );
ck( 'another school has its own', is_int( $other_raised ) && $other_raised !== $raised, true );

ck( 'the open request is found by its school alone', array(
	WPCPM_Institution_Request::open_details_for( $DET ),
	WPCPM_Institution_Request::open_details_for( $other_school ),
	WPCPM_Institution_Request::open_details_for( det_school( 3 ) ),
	WPCPM_Institution_Request::open_details_for( 'not-a-record' ),
), array( $raised, $other_raised, 0, 0 ) );
ck( 'whatever the database makes of the case of an ID, which Airtable does not', WPCPM_Institution_Request::open_details_for( strtolower( $DET ) ), 0 );
ck( 'a mentor\'s request for the same school is not a details request', array(
	WPCPM_Institution_Request::open_details_for( $A ),
	WPCPM_Institution_Request::open_for( 'details', $DET, $S1 ),
), array( 0, 0 ) );
ck( 'and the open ones are in the queue with the rest, oldest first', array_slice( WPCPM_Institution_Request::open_requests( 200 ), -2 ), array( $raised, $other_raised ) );

det_fresh();
$bad_school = det_school( 4 );
$refusals   = array(
	'a school that is not a record ID'  => array( 'not-a-record', det_asked( $bad_school ), 'wpcpm_request_institution' ),
	'no change'                         => array( $bad_school, array(), 'wpcpm_request_changes' ),
	'a detail that saves at once'       => array( $bad_school, array( 'contact_person' => array( 'from' => 'School Contact', 'to' => 'Someone Else' ) ), 'wpcpm_request_changes' ),
	'a detail the table does not have'  => array( $bad_school, array( 'stage' => array( 'from' => 'A', 'to' => 'B' ) ), 'wpcpm_request_changes' ),
	'a change with no value to become'  => array( $bad_school, array( 'name' => array( 'from' => 'A' ) ), 'wpcpm_request_changes' ),
	'a change that is not a pair'       => array( $bad_school, array( 'name' => 'Example University of Valencia' ), 'wpcpm_request_changes' ),
);
$posts_before = count( stored() );
foreach ( $refusals as $why => $refusal ) {
	$refused = WPCPM_Institution_Request::raise_details( $refusal[0], $refusal[1], 30, 'member' );
	ck( sprintf( 'raising for %s is refused', $why ), is_wp_error( $refused ) ? $refused->get_error_code() : $refused, $refusal[2] );
}
ck( 'and none of them made a request, a row of history or an email', array( count( stored() ), log_for( $bad_school ), $GLOBALS['mail'] ), array( $posts_before, array(), array() ) );

echo "\n=== The lock keeps two raises of one school apart ===\n";

det_fresh();
$lock_school = det_school( 5 );
// The clock is read once: the check below compares the lock with this same value, and a second read could land in
// the next second and fail a lock that was rightly left alone.
$lock_until = (string) ( time() + 300 );
$GLOBALS['opts'][ WPCPM_Institution_Request::LOCK_PREFIX . 'details_' . $lock_school ] = $lock_until;
$held = WPCPM_Institution_Request::raise_details( $lock_school, det_asked( $lock_school ), 30, 'member' );
// The lock is held by a request raising the school's one or by a save of its details at once, and neither has
// made a request that waits, so "One change is already waiting" would be untrue: the answer says someone is
// saving the details, and only a request truly open is told one waits (above).
ck( 'a raise made while the school\'s lock is held is told someone else is saving the details, and writes nothing', array(
	is_wp_error( $held ) ? $held->get_error_code() : $held,
	is_wp_error( $held ) ? $held->get_error_message() : '',
	WPCPM_Institution_Request::open_details_for( $lock_school ),
	count( det_rows( $lock_school, 'request_raised' ) ),
	$GLOBALS['mail'],
), array( 'wpcpm_request_busy', 'Someone else is saving your institution\'s details at this moment, so nothing was done. Try again in a moment.', 0, 0, array() ) );
ck( 'in the class\'s own sentence, which the details card says of a save that finds the lock held, the lock left to its holder', array(
	method_exists( 'WPCPM_Institution_Request', 'saving_message' ) ? WPCPM_Institution_Request::saving_message() : null,
	$GLOBALS['opts'][ WPCPM_Institution_Request::LOCK_PREFIX . 'details_' . $lock_school ] ?? null,
), array( 'Someone else is saving your institution\'s details at this moment, so nothing was done. Try again in a moment.', $lock_until ) );
ck( 'while deciding and withdrawing keep their own busy sentence', array( WPCPM_Institution_Request::messages()['details-busy'][1] ?? null, WPCPM_Institution_Request::school_messages()['busy'][1] ?? null ), array( 'Someone else is deciding this request at this moment, so nothing was done. Try again in a moment.', 'Someone else is deciding this request at this moment, so nothing was done. Try again in a moment.' ) );
unset( $GLOBALS['opts'][ WPCPM_Institution_Request::LOCK_PREFIX . 'details_' . $lock_school ] );
$taken = WPCPM_Institution_Request::raise_details( $lock_school, det_asked( $lock_school ), 30, 'member' );
ck( 'and once it is let go the school raises its own, and the lock is let go again', array(
	is_int( $taken ),
	array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, 'wpcpm_req_lock_' ); } ),
), array( true, array() ) );

echo "\n=== On record now is read when the request is drawn ===\n";

det_fresh();
$focus_school = det_school( 6 );
$focus        = det_raise( $focus_school );
$facts        = WPCPM_Institution_Request::facts( $focus );

ck( 'the facts of an open details request hold the changes as rows: the detail, what the program has now, and what was asked', array(
	$facts['kind'],
	$facts['kind_label'],
	$facts['student'],
	$facts['student_name'],
	$facts['actor_name'],
	$facts['changes'],
), array(
	'details',
	'A change to its details',
	'',
	'',
	'School Representative',
	array(
		array( 'key' => 'name', 'label' => 'Name', 'now' => 'Example University', 'asked' => 'Example University of Valencia' ),
		array( 'key' => 'website', 'label' => 'Website', 'now' => 'https://example.edu', 'asked' => 'https://uev.example.edu' ),
	),
) );

// The program team renames the school in Airtable while the request waits, and the sync brings it in.
$GLOBALS['index'][ $focus_school ]['name']    = 'Example University of Costa Rica';
$GLOBALS['index'][ $focus_school ]['website'] = '';
$facts                                        = WPCPM_Institution_Request::facts( $focus );
ck( 'a detail changed in the index since the school asked shows as it is now, and what was asked has not moved', array(
	array_column( $facts['changes'], 'now' ),
	array_column( $facts['changes'], 'asked' ),
	$facts['institution_name'],
), array( array( 'Example University of Costa Rica', 'not given' ), array( 'Example University of Valencia', 'https://uev.example.edu' ), 'Example University of Costa Rica' ) );
ck( 'while the stored request still holds what was on record when it was asked', get_post_meta( $focus, WPCPM_Institution_Request::META_CHANGES, true ), det_asked( $DET ) );

$country_school  = det_school( 7 );
$country_request = det_raise( $country_school, det_asked( $country_school, array( 'country' => DET_POLAND, 'city' => '' ) ) );
$country_facts   = WPCPM_Institution_Request::facts( $country_request );
ck( 'a country is read by its name on both sides, and an emptied city as not given', array(
	array_column( $country_facts['changes'], 'label' ),
	array_column( $country_facts['changes'], 'now' ),
	array_column( $country_facts['changes'], 'asked' ),
), array(
	array( 'Name', 'Website', 'City', 'Country' ),
	array( 'Example University', 'https://example.edu', 'San Jose', 'Costa Rica' ),
	array( 'Example University of Valencia', 'https://uev.example.edu', 'not given', 'Poland' ),
) );

ck( 'a request that is closed has no table to decide on', array(
	WPCPM_Institution_Request::settle( $country_request, 'declined', 'No.', 1, 'manager' ),
	WPCPM_Institution_Request::facts( $country_request )['changes'],
), array( true, array() ) );

ck( 'a details request is drawn no Mark as handled form: its decision is the requests card\'s own', render_decisions( 1, $focus ), '' );

echo "\n=== Approve: capability, nonce, policy, then the request alone, once ===\n";

det_fresh();
$approve_school = det_school( 8 );
$approve        = det_raise( $approve_school );
$GLOBALS['mail'] = array();

ck( 'an account that may not manage the program is refused before the nonce is read', array(
	det_decide( 30, $approve, 'approve' ),
	$GLOBALS['referer'],
	det_state( $approve ),
), array( 'wp_die:You do not have permission to manage the program.', array(), 'open' ) );

// The program team changed the name in Airtable while the request waited; Approve writes what was asked.
$GLOBALS['index'][ $approve_school ]['name'] = 'Example University of Costa Rica ';
det_fresh();
$went = det_decide( 1, $approve, 'approve' );

ck( 'an Administrator\'s Approve ends on the queue, having checked the nonce keyed to that request', array( $went, $GLOBALS['referer'] ), array( $queue, array( 'wpcpm_decide_details_' . $approve ) ) );
ck( 'one PATCH holds exactly the asked values, under the sync\'s column names, in the table the setting names', $GLOBALS['patched'], array(
	array(
		'tblInstitutions1',
		array(
			array(
				'id'     => $approve_school,
				'fields' => array( 'Name' => 'Example University of Valencia', 'Website' => 'https://uev.example.edu' ),
			),
		),
	),
) );
ck( 'the index follows the base, so the dashboard shows the asked values at once', array( $GLOBALS['index'][ $approve_school ]['name'], $GLOBALS['index'][ $approve_school ]['website'] ), array( 'Example University of Valencia', 'https://uev.example.edu' ) );
ck( 'the request is closed as done with its closing moment, and its note stays empty', array(
	det_state( $approve ),
	get_post_meta( $approve, '_wpcpm_req_note', true ),
	abs( WPCPM_Institution_Request::facts( $approve )['closed_at'] - time() ) <= 2,
	(int) get_post_meta( $approve, '_wpcpm_req_actor', true ),
), array( 'done', '', true, 30 ) );

$closing = det_rows( $approve_school, 'request_resolved' );
ck( 'one request_resolved row is written, under the Administrator\'s ground, holding the state', array(
	count( $closing ),
	$closing[0]['actor'],
	$closing[0]['ground'],
	$closing[0]['data'],
	$closing[0]['message'],
), array( 1, 1, 'manager', array( 'request' => $approve, 'kind' => 'details', 'state' => 'done' ), 'An Administrator approved this request, and the details on record were updated.' ) );
ck( 'beside the details class\'s own row of the correction', count( det_rows( $approve_school, 'details_saved' ) ), 1 );

$told = det_mails( 'institution-details-approved' );
ck( 'the asking account is told, once, and only it', array( count( $GLOBALS['mail'] ), array_column( $told, 'to' ) ), array( 1, array( 'rep@example.test' ) ) );
ck( 'in the words of the approval, with what the program had when the Administrator approved it and what it reads now', array( $told[0]['subject'], $told[0]['body'] ), array(
	'[Example Site] Your institution\'s details are updated',
	"An Administrator approved the change you asked for, and the program's records now read:\r\n\r\nName: Example University of Costa Rica, now Example University of Valencia\r\nWebsite: https://example.edu, now https://uev.example.edu",
) );
ck( 'the Administrator is told, on the screen\'s own channel', flash_for( 1, 'institutions' ), 'details-approved' );
ck( 'and the request\'s lock is let go', array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, 'wpcpm_req_lock_' ); } ), array() );
ck( 'the state was read under the lock, this request\'s copy of the meta dropped first: the lock, the cache, the base, the index, the closing, the mail, the lock let go', array_values( array_filter(
	$GLOBALS['events'],
	static function ( $event ) { return 0 !== strpos( (string) $event, 'lock select' ); }
) ), array( 'lock insert', 'cache post_meta ' . $approve, 'airtable', 'index', 'mail institution-details-approved', 'lock delete' ) );

echo "\n=== Approve: Airtable refuses, and the request stays open ===\n";

det_fresh();
$refused_school = det_school( 9 );
$refused_req    = det_raise( $refused_school );
$GLOBALS['mail'] = array();
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Airtable said no.' );
$logged = count( log_for( $refused_school ) );
$went   = det_decide( 1, $refused_req, 'approve' );

ck( 'the Administrator is told Airtable could not be updated and the request stays open', array( $went, flash_for( 1, 'institutions' ), det_state( $refused_req ) ), array( $queue, 'details-airtable', 'open' ) );
ck( 'nothing was written on the site: the index as it was, no closing, no row of history, no email', array(
	$GLOBALS['index'][ $refused_school ]['name'],
	WPCPM_Institution_Request::facts( $refused_req )['closed_at'],
	count( log_for( $refused_school ) ),
	$GLOBALS['mail'],
), array( 'Example University ', 0, $logged, array() ) );
ck( 'and the lock is let go, so the next press can decide it', array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, 'wpcpm_req_lock_' ); } ), array() );

$GLOBALS['airtable'] = array();
clear_flash( 1 );
det_decide( 1, $refused_req, 'approve' );
ck( 'a base that answers with nothing written is a refusal too', array( flash_for( 1, 'institutions' ), det_state( $refused_req ), $GLOBALS['index'][ $refused_school ]['name'] ), array( 'details-airtable', 'open', 'Example University ' ) );

$GLOBALS['airtable'] = true;
clear_flash( 1 );
det_decide( 1, $refused_req, 'approve' );
ck( 'and once Airtable takes it, the same request is approved', array( flash_for( 1, 'institutions' ), det_state( $refused_req ), $GLOBALS['index'][ $refused_school ]['name'] ), array( 'details-approved', 'done', 'Example University of Valencia' ) );

echo "\n=== Approve: what the details class refuses leaves the request open too ===\n";

det_fresh();
$orphan_school = 'recDETAILS0000010';
$GLOBALS['settled'][] = $orphan_school;
$orphan_req = det_raise( $orphan_school, array( 'name' => array( 'from' => 'Example University', 'to' => 'Example University of Valencia' ) ) );
clear_flash( 1 );
$GLOBALS['mail'] = array();
det_decide( 1, $orphan_req, 'approve' );
ck( 'a school the index does not hold is not written to Airtable, and the Administrator is told why', array( flash_for( 1, 'institutions' ), det_state( $orphan_req ), $GLOBALS['patched'], $GLOBALS['mail'] ), array( 'details-index', 'open', array(), array() ) );

$stale_school = det_school( 11 );
$stale_req    = det_raise( $stale_school );
update_post_meta( $stale_req, WPCPM_Institution_Request::META_CHANGES, array( 'website' => array( 'from' => 'https://example.edu', 'to' => 'ftp://uev.example.edu' ) ) );
clear_flash( 1 );
det_decide( 1, $stale_req, 'approve' );
ck( 'a stored value that no longer meets its detail\'s rules is refused before anything is written', array( flash_for( 1, 'institutions' ), det_state( $stale_req ), $GLOBALS['patched'] ), array( 'details-refused', 'open', array() ) );

update_post_meta( $stale_req, WPCPM_Institution_Request::META_CHANGES, 'garbage' );
clear_flash( 1 );
det_decide( 1, $stale_req, 'approve' );
ck( 'and so is a request whose changes are gone', array( flash_for( 1, 'institutions' ), det_state( $stale_req ), $GLOBALS['patched'] ), array( 'details-refused', 'open', array() ) );

echo "\n=== Decline: a note of 20 to 2000 characters, kept when it is refused ===\n";

det_fresh();
$decline_school = det_school( 12 );
$decline        = det_raise( $decline_school );
$GLOBALS['mail'] = array();
$kept            = static function ( $uid, $request ) {
	return $GLOBALS['umeta'][ $uid ]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $request ]['typed'] ?? null;
};
$logged          = count( log_for( $decline_school ) );

// A box left empty, or holding only white space, has nothing to give back: nothing is kept for it.
foreach ( array(
	'no note at all'      => array( '', null ),
	'nineteen characters' => array( str_repeat( 'a', 19 ), array( 'note' => str_repeat( 'a', 19 ) ) ),
	'a note of spaces'    => array( str_repeat( ' ', 30 ), null ),
) as $why => $case ) {
	clear_flash( 1 );
	$went = det_decide( 1, $decline, 'decline', $case[0] );
	ck( sprintf( 'Decline with %s is refused with the sentence that says why, and keeps what was typed', $why ), array( $went, flash_for( 1, 'institutions' ), det_state( $decline ), $kept( 1, $decline ) ), array( $queue, 'details-note', 'open', $case[1] ) );
	unset( $GLOBALS['umeta'][1]['wpcpm_flash'] );
}

$over = str_repeat( 'a', WPCPM_Institution_Request::MAX_NOTE + 1 );
clear_flash( 1 );
det_decide( 1, $decline, 'decline', $over );
ck( 'a note over 2000 characters is refused too, and the typing is kept up to the box\'s room', array(
	flash_for( 1, 'institutions' ),
	det_state( $decline ),
	mb_strlen( (string) ( $kept( 1, $decline )['note'] ?? '' ) ),
), array( 'details-note', 'open', WPCPM_Institution_Request::MAX_NOTE ) );
unset( $GLOBALS['umeta'][1]['wpcpm_flash'] );

$lossy = 'Kids <12 free, adults >18 pay, so please say which one you mean.';
det_decide( 1, $decline, 'decline', $lossy );
ck( 'a note WordPress\'s cleaner would take words from is refused in its own sentence, and kept as typed', array( flash_for( 1, 'institutions' ), det_state( $decline ), $kept( 1, $decline ) ), array( 'details-declined-loss', 'open', array( 'note' => $lossy ) ) );
unset( $GLOBALS['umeta'][1]['wpcpm_flash'] );

ck( 'none of the refusals wrote a row, sent an email or touched Airtable', array( count( log_for( $decline_school ) ), $GLOBALS['mail'], $GLOBALS['patched'], WPCPM_Institution_Request::facts( $decline )['closed_at'] ), array( $logged, array(), array(), 0 ) );
ck( 'and the sentences are the plan\'s', array(
	WPCPM_Institution_Request::messages()['details-note'] ?? null,
	WPCPM_Institution_Request::messages()['details-declined-loss'] ?? null,
), array(
	array( 'error', 'A note of 20 to 2000 characters is needed to decline: the school reads it.' ),
	array( 'error', 'Nothing was declined, because WordPress would remove part of what you typed in "A note for the school". To keep every word, put a space after each "<" (or write "less than") and after each "%", then decline it again.' ),
) );
ck( 'whose numbers are the constants\'', array( WPCPM_Institution_Request::MIN_NOTE, WPCPM_Institution_Request::MAX_NOTE ), array( 20, 2000 ) );

$note = 'The name must match the one on your website.';
unset( $GLOBALS['umeta'][1]['wpcpm_flash'] );
$went = det_decide( 1, $decline, 'decline', $note );

ck( 'a note of the right length declines it: closed as declined, with the note, ending on the queue', array( $went, det_state( $decline ), get_post_meta( $decline, '_wpcpm_req_note', true ), flash_for( 1, 'institutions' ) ), array( $queue, 'declined', $note, 'details-declined' ) );
ck( 'nothing was written to Airtable or the index, and the school\'s details are as they were', array( $GLOBALS['patched'], $GLOBALS['index'][ $decline_school ]['name'], $GLOBALS['index'][ $decline_school ]['website'] ), array( array(), 'Example University ', 'https://example.edu' ) );
$closing = det_rows( $decline_school, 'request_resolved' );
ck( 'one request_resolved row holds the state and the Administrator\'s words, and no details row was written', array(
	count( $closing ),
	$closing[0]['ground'],
	$closing[0]['data'],
	$closing[0]['message'],
	count( det_rows( $decline_school, 'details_saved' ) ),
), array( 1, 'manager', array( 'request' => $decline, 'kind' => 'details', 'state' => 'declined' ), "An Administrator declined this request.\n" . $note, 0 ) );
$told = det_mails( 'institution-details-declined' );
ck( 'the asking account is told, once, the note in its words and the way back to ask again', array( count( $GLOBALS['mail'] ), array_column( $told, 'to' ), $told[0]['subject'], $told[0]['body'] ), array(
	1,
	array( 'rep@example.test' ),
	'[Example Site] Your request to correct your institution\'s details',
	"An Administrator did not make the change you asked for, and wrote:\r\n\r\n" . $note . "\r\n\r\nThe details on record are unchanged. You can ask again from the Institution Dashboard: https://example.test/institution-dashboard/",
) );
$again = det_raise( $decline_school );
ck( 'the school may ask again once it is declined', is_int( $again ), true );
$GLOBALS['mail_fails'] = true;
unset( $GLOBALS['umeta'][1]['wpcpm_flash'] );
det_decide( 1, $again, 'decline', $note );
$declined_untold = flash_for( 1, 'institutions' );
$again           = det_raise( $decline_school );
unset( $GLOBALS['umeta'][1]['wpcpm_flash'] );
det_decide( 1, $again, 'approve' );
$approved_untold       = flash_for( 1, 'institutions' );
$GLOBALS['mail_fails'] = false;
ck( 'a decision whose email the mail host refused stands, and the Administrator reads that the school was not told', array( $declined_untold, $approved_untold, det_state( $again ) ), array( 'details-declined-untold', 'details-approved-untold', 'done' ) );

foreach ( array( 20, WPCPM_Institution_Request::MAX_NOTE ) as $length ) {
	$edge_school = det_school( 13 + $length );
	$edge        = det_raise( $edge_school );
	clear_flash( 2 );
	det_decide( 2, $edge, 'decline', str_repeat( 'b', $length ) );
	ck( sprintf( 'a note of %d characters is enough, and the whole of it is kept', $length ), array( flash_for( 2, 'institutions' ), strlen( (string) get_post_meta( $edge, '_wpcpm_req_note', true ) ) ), array( 'details-declined', $length ) );
}

det_fresh();
WPCPM_Institutions_Dashboard::$url = '';
$no_page_school = det_school( 40 );
$no_page        = det_raise( $no_page_school );
det_decide( 1, $no_page, 'decline', $note );
ck( 'while the Institution Dashboard\'s page is missing the decline names no place to ask again, and says only that the details are unchanged', array( det_mails( 'institution-details-declined' )[0]['body'] ), array( "An Administrator did not make the change you asked for, and wrote:\r\n\r\n" . $note . "\r\n\r\nThe details on record are unchanged." ) );

det_fresh();
WPCPM_Administrators_Dashboard::$url = '';
$no_admin_page = det_raise( det_school( 41 ) );
ck( 'and while the Administrator Dashboard\'s page is missing, the request email points to the queue instead', has( det_mails( 'institution-details-request' )[0]['body'], 'Approve or decline it on the Administrator Dashboard: https://example.test/wp-admin/admin.php?page=wpcpm-institutions' ), true );

echo "\n=== The school withdraws it ===\n";

det_fresh();
$withdraw_school = det_school( 20 );
$withdraw        = det_raise( $withdraw_school );
$GLOBALS['mail'] = array();

ck( 'an account that acts for another school is refused with the policy\'s one refusal, and the request stays open', array(
	det_withdraw( 9, $withdraw ),
	det_state( $withdraw ),
), array( 'wp_die:That record is not on your roster.', 'open' ) );
ck( 'so is an account that acts for none, a request that is not a details request, and one that is not there', array(
	det_withdraw( 8, $withdraw ),
	det_withdraw( 30, $typed_req ),
	det_withdraw( 30, 999999 ),
), array( 'wp_die:That record is not on your roster.', 'wp_die:That record is not on your roster.', 'wp_die:That record is not on your roster.' ) );
$GLOBALS['settled'] = array_values( array_diff( $GLOBALS['settled'], array( $withdraw_school ) ) );
ck( 'and so is a school whose agreement is not settled', det_withdraw( 30, $withdraw ), 'wp_die:That record is not on your roster.' );
$GLOBALS['settled'][] = $withdraw_school;

// Institutions release 1 (Review Focus 4): a tutor of the school, whose agreement is settled, posts the withdrawal with a valid nonce.
$GLOBALS['levels'] = array( 31 => 'tutor' );
$rows_before       = count( det_rows( $withdraw_school, 'request_resolved' ) );
ck( 'a tutor of the school is refused the withdrawal with the one refusal: the request stays open, nobody is mailed, no row is written, nothing goes to Airtable', array(
	det_withdraw( 31, $withdraw ),
	det_state( $withdraw ),
	$GLOBALS['mail'],
	count( det_rows( $withdraw_school, 'request_resolved' ) ) === $rows_before,
	$GLOBALS['patched'],
), array( 'wp_die:That record is not on your roster.', 'open', array(), true, array() ) );
$GLOBALS['levels'] = array();

ck( 'a member of the school withdraws it, having checked the nonce keyed to that request, and is sent back where the press was made', array(
	det_withdraw( 31, $withdraw ),
	$GLOBALS['referer'],
), array( 'redirect:' . $GLOBALS['back'], array( 'wpcpm_withdraw_details_' . $withdraw ) ) );
ck( 'the request is closed as withdrawn with its closing moment, and the school hears of it on the school\'s own channel', array(
	det_state( $withdraw ),
	abs( WPCPM_Institution_Request::facts( $withdraw )['closed_at'] - time() ) <= 2,
	flash_for( 31, 'institution_details' ),
	WPCPM_Institution_Request::school_messages()['withdrawn'] ?? null,
), array( 'withdrawn', true, array( 'status' => 'withdrawn' ), array( 'success', 'The request is withdrawn.' ) ) );
$closing = det_rows( $withdraw_school, 'request_resolved' );
ck( 'one request_resolved row is written under the member ground, by the member, holding the state', array(
	count( $closing ),
	$closing[0]['actor'],
	$closing[0]['ground'],
	$closing[0]['data'],
	$closing[0]['message'],
), array( 1, 31, 'member', array( 'request' => $withdraw, 'kind' => 'details', 'state' => 'withdrawn' ), 'The institution withdrew this request.' ) );
$told = det_mails( 'institution-details-withdrawn' );
ck( 'the people the setting names are emailed, once each, who withdrew it and for which school', array( count( $GLOBALS['mail'] ), array_column( $told, 'to' ), $told[0]['subject'], $told[0]['body'] ), array(
	2,
	array( 'admins@example.test', 'manager@example.test' ),
	'[Example Site] Example University withdrew its request',
	"Another Representative withdrew the request to correct Example University's details. Nothing waits for you.",
) );
ck( 'nothing was written to Airtable or the index', array( $GLOBALS['patched'], $GLOBALS['index'][ $withdraw_school ]['name'] ), array( array(), 'Example University ' ) );
ck( 'it is not open any more and is among the recently closed, and the school may ask again', array(
	WPCPM_Institution_Request::open_details_for( $withdraw_school ),
	in_array( $withdraw, WPCPM_Institution_Request::closed_requests(), true ),
	in_array( $withdraw, WPCPM_Institution_Request::open_requests( 200 ), true ),
	WPCPM_Institution_Request::facts( $withdraw )['state'],
), array( 0, true, false, 'withdrawn' ) );

// A withdrawal reads by who withdrew it. `settle()` is handed the actor's ground and stores it on the
// closing row, which is where the history reads it (`WPCPM_Institution_History`), so the row's own sentence
// says it too: an Administrator on the manager ground, the school on any other.
det_fresh();
$admin_school  = det_school( 21 );
$admin_request = det_raise( $admin_school );
$GLOBALS['mail'] = array();
det_withdraw( 1, $admin_request );
$closing = det_rows( $admin_school, 'request_resolved' );
ck( 'an Administrator\'s withdrawal is written under the manager ground, by the Administrator, in the Administrator\'s words', array(
	det_state( $admin_request ),
	count( $closing ),
	$closing[0]['actor'],
	$closing[0]['ground'],
	$closing[0]['data'],
	$closing[0]['message'],
), array( 'withdrawn', 1, 1, 'manager', array( 'request' => $admin_request, 'kind' => 'details', 'state' => 'withdrawn' ), 'An Administrator withdrew this request.' ) );

$ground_cases = array(
	'a member\'s ground'         => array( 31, 'member', 'The institution withdrew this request.' ),
	'the system\'s ground'       => array( 0, 'system', 'The institution withdrew this request.' ),
	'a ground that is not one'   => array( 31, 'not-a-ground', 'The institution withdrew this request.' ),
	'no ground, by a member'     => array( 31, '', 'The institution withdrew this request.' ),
	'no ground, by the system'   => array( 0, '', 'The institution withdrew this request.' ),
	'no ground, by a manager'    => array( 1, '', 'An Administrator withdrew this request.' ),
	'the manager ground'         => array( 31, 'manager', 'An Administrator withdrew this request.' ),
);
foreach ( $ground_cases as $label => $case ) {
	det_fresh();
	$ground_school  = det_school( 80 + count( $GLOBALS['index'] ) );
	$ground_request = det_raise( $ground_school );
	$closed         = WPCPM_Institution_Request::settle( $ground_request, WPCPM_Institution_Request::STATE_WITHDRAWN, '', $case[0], $case[1] );
	$closing        = det_rows( $ground_school, 'request_resolved' );
	ck( sprintf( 'settle() withdrawn on %s says "%s"', $label, $case[2] ), array( $closed, $closing[0]['message'] ), array( true, $case[2] ) );
}
ck( 'the ground changes the withdrawal\'s words and no other state\'s', array(
	( static function () {
		det_fresh();
		$school  = det_school( 99 );
		$request = det_raise( $school );
		WPCPM_Institution_Request::settle( $request, WPCPM_Institution_Request::STATE_DECLINED, str_repeat( 'n', 25 ), 1, 'manager' );
		return det_rows( $school, 'request_resolved' )[0]['message'];
	} )(),
	( static function () {
		det_fresh();
		$school  = det_school( 98 );
		$request = det_raise( $school );
		WPCPM_Institution_Request::settle( $request, WPCPM_Institution_Request::STATE_DONE, '', 31, 'member' );
		return det_rows( $school, 'request_resolved' )[0]['message'];
	} )(),
), array( "An Administrator declined this request.\n" . str_repeat( 'n', 25 ), 'An Administrator approved this request, and the details on record were updated.' ) );

// A decision on a request an Administrator withdrew is told so: "the school withdrew it" would be untrue. The
// ground it was closed on is kept on the request (`META_CLOSED_GROUND`, the ground `settle()` resolved and wrote
// to the row), so the early Decline check and the locked one read it with the state and cost no search of the
// history. A request withdrawn before the ground was kept reads as the school's.
ck( 'the sentences for a withdrawn request are the school\'s and the Administrator\'s', array(
	WPCPM_Institution_Request::messages()['details-withdrawn'] ?? null,
	WPCPM_Institution_Request::messages()['details-withdrawn-admin'] ?? null,
), array(
	array( 'info', 'Nothing was changed: the school withdrew this request.' ),
	array( 'info', 'Nothing was changed: an Administrator withdrew this request.' ),
) );
$by_whom = array(
	'an Administrator'       => array( 1, 'details-withdrawn-admin', 'manager' ),
	'a member of the school' => array( 31, 'details-withdrawn', 'member' ),
);
foreach ( $by_whom as $who => $case ) {
	foreach ( array( 'approve' => '', 'decline' => $note, 'decline with no note' => '' ) as $decision => $text ) {
		det_fresh();
		$by_school  = det_school( 400 + count( $GLOBALS['posts'] ) );
		$by_request = det_raise( $by_school );
		det_withdraw( $case[0], $by_request );
		$GLOBALS['mail'] = array();
		clear_flash( 2 );
		det_decide( 2, $by_request, 0 === strpos( $decision, 'approve' ) ? 'approve' : 'decline', $text );
		ck( sprintf( '%s after %s withdrew it is told so, and does nothing', $decision, $who ), array(
			flash_for( 2, 'institutions' ),
			get_post_meta( $by_request, '_wpcpm_req_closed_ground', true ),
			det_state( $by_request ),
			$GLOBALS['patched'],
			$GLOBALS['mail'],
		), array( $case[1], $case[2], 'withdrawn', array(), array() ) );
	}
}
det_fresh();
$old_school  = det_school( 480 );
$old_request = det_raise( $old_school );
det_withdraw( 1, $old_request );
delete_post_meta( $old_request, '_wpcpm_req_closed_ground' );
clear_flash( 2 );
det_decide( 2, $old_request, 'approve' );
ck( 'a request withdrawn before the ground was kept reads as the school\'s', flash_for( 2, 'institutions' ), 'details-withdrawn' );

det_fresh();
$GLOBALS['mail'] = array();
$withdraw_body_src = (string) method_body( $src, 'closing_message' );
ck( 'the words are chosen from the ground settle() derives, which is the one the row is written under', array(
	has( $withdraw_body_src, 'GROUND_MANAGER' ),
	has( (string) method_body( $src, 'settle' ), 'closing_message( $kind, $state, $ground )' ),
), array( true, true ) );

foreach ( array( 'approve' => array( 'details-withdrawn', '' ), 'decline' => array( 'details-withdrawn', $note ) ) as $decision => $case ) {
	det_fresh();
	$GLOBALS['mail'] = array();
	$logged          = count( log_for( $withdraw_school ) );
	det_decide( 2, $withdraw, $decision, $case[1] );
	ck( sprintf( '%s afterwards is refused in the sentence that says the school withdrew it, and does nothing', ucfirst( $decision ) ), array(
		flash_for( 2, 'institutions' ),
		det_state( $withdraw ),
		$GLOBALS['patched'],
		$GLOBALS['mail'],
		count( log_for( $withdraw_school ) ),
	), array( $case[0], 'withdrawn', array(), array(), $logged ) );
}
ck( 'that sentence is the plan\'s', WPCPM_Institution_Request::messages()['details-withdrawn'] ?? null, array( 'info', 'Nothing was changed: the school withdrew this request.' ) );

det_fresh();

// The card draws Withdraw it with the card it came from (`WPCPM_Institution_Request::RETURN_FIELD`), so a
// withdrawal lands back on the card and not at the top of the page. Only that one anchor is followed: a
// posted value is a claim, and the handler's own list of places decides.
ck( 'the names of the return are the request class\'s', array( WPCPM_Institution_Request::RETURN_FIELD, WPCPM_Institution_Request::DETAILS_ANCHOR ), array( 'wpcpm_details_return', 'wpcpm-details' ) );
$return_school  = det_school( 60 );
$return_request = det_raise( $return_school );
ck( 'a withdrawal posted with the card it came from lands back on that card, on the page it was pressed on', det_withdraw( 31, $return_request, array( 'wpcpm_details_return' => 'wpcpm-details' ) ), 'redirect:' . $GLOBALS['back'] . '#wpcpm-details' );
$return_second = det_raise( det_school( 61 ), array(), 30 );
$GLOBALS['back'] = '';
ck( 'with no page to return to it lands on the Institution Dashboard\'s card', det_withdraw( 31, $return_second, array( 'wpcpm_details_return' => 'wpcpm-details' ) ), 'redirect:https://example.test/institution-dashboard/?wpcpm_view=institution&wpcpm_page=details#wpcpm-details' );
$GLOBALS['back'] = 'https://example.test/institution-dashboard/?wpcpm_institution_student=21';
$return_third = det_raise( det_school( 62 ) );
ck( 'a press that finds the request already decided lands on the card too', array( det_withdraw( 30, $return_third, array( 'wpcpm_details_return' => 'wpcpm-details' ) ), WPCPM_Institution_Request::STATE_WITHDRAWN === det_state( $return_third ) ), array( 'redirect:' . $GLOBALS['back'] . '#wpcpm-details', true ) );
$return_fourth = det_raise( det_school( 63 ) );
ck( 'a place the handler does not list, or none, is not followed: the page it was pressed on, as before', array(
	det_withdraw( 30, $return_fourth, array( 'wpcpm_details_return' => 'wpcpm-people' ) ),
	det_withdraw( 30, $return_fourth ),
	det_withdraw( 30, $return_fourth, array( 'wpcpm_details_return' => 'https://elsewhere.example/#wpcpm-details' ) ),
), array( 'redirect:' . $GLOBALS['back'], 'redirect:' . $GLOBALS['back'], 'redirect:' . $GLOBALS['back'] ) );
$GLOBALS['back'] = 'https://example.test/institution-dashboard/?wpcpm_institution_student=21#old';
$return_fifth = det_raise( det_school( 64 ) );
ck( 'a page that already names a place has it replaced, never doubled', det_withdraw( 30, $return_fifth, array( 'wpcpm_details_return' => 'wpcpm-details' ) ), 'redirect:https://example.test/institution-dashboard/?wpcpm_institution_student=21#wpcpm-details' );
$GLOBALS['back'] = 'https://example.test/institution-dashboard/?wpcpm_institution_student=21';


det_fresh();
$closed_school = det_school( 21 );
$closed_req    = det_raise( $closed_school );
det_decide( 1, $closed_req, 'decline', $note );
clear_flash( 30 );
$GLOBALS['mail'] = array();
det_withdraw( 30, $closed_req );
ck( 'a withdrawal of a request an Administrator has decided is told so, and changes nothing', array(
	flash_for( 30, 'institution_details' ),
	det_state( $closed_req ),
	$GLOBALS['mail'],
	WPCPM_Institution_Request::school_messages()['closed'] ?? null,
), array( array( 'status' => 'closed' ), 'declined', array(), array( 'info', 'Nothing was changed: an Administrator had already decided that request.' ) ) );

// A second Withdraw it, from another account of the school or a second tab, finds the request already
// withdrawn. Nobody decided it, so the sentence says it had been withdrawn, and nothing is written twice.
det_fresh();
$twice_school = det_school( 24 );
$twice_req    = det_raise( $twice_school );
det_withdraw( 31, $twice_req );
clear_flash( 30 );
$GLOBALS['mail'] = array();
$closing_rows    = count( det_rows( $twice_school, 'request_resolved' ) );
det_withdraw( 30, $twice_req );
ck( 'a second withdrawal of a request already withdrawn says it had been withdrawn, not that an Administrator decided it, and changes nothing', array(
	flash_for( 30, 'institution_details' ),
	det_state( $twice_req ),
	$GLOBALS['mail'],
	count( det_rows( $twice_school, 'request_resolved' ) ) - $closing_rows,
	WPCPM_Institution_Request::school_messages()['withdrawn-already'] ?? null,
), array( array( 'status' => 'withdrawn-already' ), 'withdrawn', array(), 0, array( 'info', 'Nothing was changed: that request had already been withdrawn.' ) ) );
clear_flash( 30 );
det_withdraw( 1, $twice_req );
ck( 'and so is an Administrator\'s press on it', flash_for( 1, 'institution_details' ), array( 'status' => 'withdrawn-already' ) );

det_fresh();
$admin_withdraw_school = det_school( 22 );
$admin_withdraw        = det_raise( $admin_withdraw_school );
det_withdraw( 1, $admin_withdraw );
ck( 'an Administrator viewing the school may withdraw it too, under the manager ground', array( det_state( $admin_withdraw ), det_rows( $admin_withdraw_school, 'request_resolved' )[0]['ground'] ), array( 'withdrawn', 'manager' ) );

det_fresh();
$nameless_school = det_school( 23 );
$GLOBALS['memberships'][32] = array( $nameless_school );
$nameless_req               = det_raise( $nameless_school, array(), 32 );
ck( 'an account that holds no name is "a member of the institution" in the emails that name it', has( det_mails( 'institution-details-request' )[0]['body'], 'A member of the institution asks to correct Example University\'s details:' ), true );
$GLOBALS['mail'] = array();
det_withdraw( 32, $nameless_req );
ck( 'and when it withdraws', has( det_mails( 'institution-details-withdrawn' )[0]['body'], 'A member of the institution withdrew the request to correct' ), true );

echo "\n=== Two Administrators decide one request at once: only the first does ===\n";

det_fresh();
$race_school = det_school( 30 );
$race        = det_raise( $race_school );
$GLOBALS['mail'] = array();
det_decide( 1, $race, 'approve' );
clear_flash( 2 );
det_decide( 2, $race, 'decline', $note );

ck( 'Approve in one tab and Decline in the other leave one Airtable write, one email and one closing row', array(
	count( $GLOBALS['patched'] ),
	count( det_mails( 'institution-details-approved' ) ),
	count( det_mails( 'institution-details-declined' ) ),
	count( $GLOBALS['mail'] ),
	count( det_rows( $race_school, 'request_resolved' ) ),
	det_state( $race ),
), array( 1, 1, 0, 1, 1, 'done' ) );
ck( 'and the second is refused by the state it reads under the lock: nothing was changed, the request had already been closed', array( flash_for( 2, 'institutions' ), WPCPM_Institution_Request::messages()['request-closed'] ), array( 'request-closed', array( 'info', 'Nothing was changed: that request had already been closed.' ) ) );
ck( 'its note was not stored', get_post_meta( $race, '_wpcpm_req_note', true ), '' );

det_fresh();
$race_school = det_school( 31 );
$race        = det_raise( $race_school );
$GLOBALS['mail'] = array();
det_decide( 2, $race, 'decline', $note );
clear_flash( 1 );
det_decide( 1, $race, 'approve' );
ck( 'the other way round, Decline first, Approve is refused: no Airtable write, one email, one closing row', array(
	flash_for( 1, 'institutions' ),
	count( $GLOBALS['patched'] ),
	count( $GLOBALS['mail'] ),
	count( det_rows( $race_school, 'request_resolved' ) ),
	det_state( $race ),
	$GLOBALS['index'][ $race_school ]['name'],
), array( 'request-closed', 0, 1, 1, 'declined', 'Example University ' ) );

det_fresh();
$busy_school = det_school( 32 );
$busy        = det_raise( $busy_school );
$GLOBALS['mail'] = array();
$GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $busy ) ] = (string) ( time() + 300 );
$logged = count( log_for( $busy_school ) );

clear_flash( 1 );
det_decide( 1, $busy, 'approve' );
$approve_busy = flash_for( 1, 'institutions' );
clear_flash( 1 );
$went_busy = det_decide( 1, $busy, 'decline', $note );
ck( 'while another request holds the request\'s lock, Approve and Decline each do nothing and say so', array(
	$approve_busy,
	flash_for( 1, 'institutions' ),
	$went_busy,
	det_state( $busy ),
	$GLOBALS['patched'],
	$GLOBALS['mail'],
	count( log_for( $busy_school ) ),
), array( 'details-busy', 'details-busy', $queue, 'open', array(), array(), $logged ) );
ck( 'and a declined note is given back to its box, to try again', $kept( 1, $busy ), array( 'note' => $note ) );
ck( 'the lock another request holds is not let go by the one that was refused', isset( $GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $busy ) ] ), true );
ck( 'the lock is one per request, under the prefix the uninstaller sweeps, held five minutes at most', array(
	WPCPM_Institution_Request::lock_name( $busy ),
	WPCPM_Institution_Request::LOCK_PREFIX,
	WPCPM_Institution_Request::LOCK_TTL,
), array( 'wpcpm_req_lock_' . $busy, 'wpcpm_req_lock_', 300 ) );
ck( 'the sentence for it is the plan\'s kind: nothing was done, and what to do', WPCPM_Institution_Request::messages()['details-busy'] ?? null, array( 'error', 'Someone else is deciding this request at this moment, so nothing was done. Try again in a moment.' ) );
unset( $GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $busy ) ] );

echo "\n=== Decline reads the request's state before the note ===\n";

// A request already closed gets the sentence for its state, whatever the note posted with Decline: a tab left
// open on a request the school withdrew, or another Administrator closed, would otherwise be told its note
// was too short, and rewrite it for a request nothing can be done with.
$closed_by = array(
	'withdrawn by the school'      => array( 'details-withdrawn', static function ( $request ) { det_withdraw( 31, $request ); } ),
	'approved by an Administrator' => array( 'request-closed', static function ( $request ) { det_decide( 1, $request, 'approve' ); } ),
	'declined by an Administrator' => array( 'request-closed', static function ( $request ) use ( $note ) { det_decide( 1, $request, 'decline', $note ); } ),
);
$bad_notes = array(
	'no note at all'       => '',
	'nineteen characters'  => str_repeat( 'a', 19 ),
	'a note of spaces'     => str_repeat( ' ', 30 ),
	'a note over the limit' => str_repeat( 'a', WPCPM_Institution_Request::MAX_NOTE + 1 ),
	'a note the cleaner would take words from' => 'Kids <12 free, adults >18 pay, so please say which one you mean.',
);
foreach ( $closed_by as $how => $case ) {
	foreach ( $bad_notes as $why => $text ) {
		det_fresh();
		$state_school  = det_school( 200 + count( $GLOBALS['posts'] ) );
		$state_request = det_raise( $state_school );
		call_user_func( $case[1], $state_request );
		$GLOBALS['mail'] = array();
		$state_before    = array( det_state( $state_request ), count( log_for( $state_school ) ), $GLOBALS['patched'] );
		clear_flash( 2 );
		det_decide( 2, $state_request, 'decline', $text );
		ck(
			sprintf( 'Decline with %s on a request %s says what its state says, and does nothing', $why, $how ),
			array( flash_for( 2, 'institutions' ), array( det_state( $state_request ), count( log_for( $state_school ) ), $GLOBALS['patched'] ), $GLOBALS['mail'], $kept( 2, $state_request ) ),
			array( $case[0], $state_before, array(), null )
		);
	}
}
ck( 'the note\'s own refusals still come first on a request that is open', ( static function () use ( $note ) {
	det_fresh();
	$open_school  = det_school( 300 );
	$open_request = det_raise( $open_school );
	clear_flash( 2 );
	det_decide( 2, $open_request, 'decline', 'too short' );
	return array( flash_for( 2, 'institutions' ), det_state( $open_request ) );
} )(), array( 'details-note', 'open' ) );
ck( 'and the state is read after the policy and before the note, in the handler', array(
	before( $decide_body_early = (string) method_body( $src, 'handle_details_decide' ), 'WPCPM_Institution_Policy::decide', 'self::decided_status(' ),
	before( $decide_body_early, 'self::decided_status(', 'cleaner_loses' ),
	before( $decide_body_early, 'self::decided_status(', 'MIN_NOTE' ),
), array( true, true, true ) );

echo "\n=== The other kinds are decided by their own handler, and a details request by its own ===\n";

det_fresh();
$own_school = det_school( 33 );
$own        = det_raise( $own_school );
clear_flash( 1 );
$GLOBALS['uid'] = 1;
$_POST          = array( 'request' => $own, 'state' => 'done', 'wpcpm_request_note' => 'Handled by hand.' );
run( 'handle_resolve' );
ck( 'Mark as handled cannot close a details request: it would close it without writing a word to the base', array( flash_for( 1, 'institutions' ), det_state( $own ), $GLOBALS['patched'] ), array( 'request-state', 'open', array() ) );

clear_flash( 1 );
$mentor_req = seed_open( 'mentor', $A, 'recS0000000000201' );
det_decide( 1, $mentor_req, 'approve' );
ck( 'and the details decision cannot close a request of another kind', array( flash_for( 1, 'institutions' ), det_state( $mentor_req ) ), array( 'request-state', 'open' ) );
clear_flash( 1 );
det_withdraw( 1, $mentor_req );
ck( 'nor can the withdrawal', array( det_state( $mentor_req ), flash_for( 1, 'institutions' ) ), array( 'open', null ) );

clear_flash( 1 );
det_decide( 1, $own, 'reopen' );
ck( 'a decision that is neither Approve nor Decline is told so, and nothing reopens a row', array( flash_for( 1, 'institutions' ), det_state( $own ) ), array( 'request-state', 'open' ) );
clear_flash( 1 );
det_decide( 1, 999999, 'approve' );
ck( 'and a request that is not there says so', flash_for( 1, 'institutions' ), 'request-gone' );

echo "\n=== What a school was last told ===\n";

det_fresh();
$outcome_school = det_school( 50 );
ck( 'a school that has had no request has no outcome', WPCPM_Institution_Request::latest_details_outcome( $outcome_school ), array() );

$old = det_raise( $outcome_school );
ck( 'nor has one whose request still waits', WPCPM_Institution_Request::latest_details_outcome( $outcome_school ), array() );
det_decide( 1, $old, 'approve' );
// Read once, for the same reason as the lock above: the check compares the moment with this value, not a new reading.
$old_closed = time() - 100;
update_post_meta( $old, WPCPM_Institution_Request::META_CLOSED_AT, $old_closed );
$outcome = WPCPM_Institution_Request::latest_details_outcome( $outcome_school );
ck( 'an approval reads as done, with the moment it was closed and no note', array_keys( $outcome ) === array( 'state', 'closed_at', 'note' ) ? array( $outcome['state'], $outcome['closed_at'], $outcome['note'] ) : $outcome, array( 'done', $old_closed, '' ) );

$new = det_raise( $outcome_school, det_asked( $outcome_school, array( 'city' => 'Heredia' ) ) );
det_decide( 1, $new, 'decline', $note );
$outcome = WPCPM_Institution_Request::latest_details_outcome( $outcome_school );
ck( 'the latest of two is the one closed last, and a decline carries the Administrator\'s note', array( $outcome['state'], $outcome['note'] ), array( 'declined', $note ) );

update_post_meta( $new, WPCPM_Institution_Request::META_CLOSED_AT, time() - 200 );
ck( 'by the moment it was closed and not by the order it was raised', WPCPM_Institution_Request::latest_details_outcome( $outcome_school )['state'], 'done' );

$third = det_raise( $outcome_school, det_asked( $outcome_school, array( 'city' => 'Cartago' ) ) );
det_withdraw( 30, $third );
ck( 'a withdrawal is the latest outcome too, so the school is shown nothing after it', WPCPM_Institution_Request::latest_details_outcome( $outcome_school )['state'], 'withdrawn' );
ck( 'another school\'s outcome is its own, and an ID that is not a record has none', array(
	WPCPM_Institution_Request::latest_details_outcome( det_school( 51 ) ),
	WPCPM_Institution_Request::latest_details_outcome( 'not-a-record' ),
	WPCPM_Institution_Request::latest_details_outcome( strtolower( $outcome_school ) ),
), array( array(), array(), array() ) );

echo "\n=== The order of the checks in the details handlers ===\n";

$decide_body   = (string) method_body( $src, 'handle_details_decide' );
$withdraw_body = (string) method_body( $src, 'handle_details_withdraw' );
$locked_body   = (string) method_body( $src, 'locked' );

ck( 'Approve and Decline check the capability before the nonce, the nonce before the policy, and the policy before the lock', array(
	before( $decide_body, 'current_user_can', 'check_admin_referer' ),
	before( $decide_body, 'check_admin_referer', 'WPCPM_Institution_Policy::decide' ),
	before( $decide_body, 'WPCPM_Institution_Policy::decide', 'self::locked(' ),
	has( $decide_body, 'ACT_EDIT_DETAILS' ),
	has( $decide_body, 'subject_post( $post, self::META_INSTITUTION )' ),
), array( true, true, true, true, true ) );
ck( 'the withdrawal checks the nonce, then the policy, then the lock, and asks no capability: it is the school\'s', array(
	before( $withdraw_body, 'check_admin_referer', 'WPCPM_Institution_Policy::decide' ),
	before( $withdraw_body, 'WPCPM_Institution_Policy::decide', 'self::locked(' ),
	has( $withdraw_body, 'ACT_EDIT_DETAILS' ),
	has( $withdraw_body, 'current_user_can' ),
), array( true, true, true, false ) );
ck( 'both refuse on the decision\'s own answer, and read the institution from the request\'s meta, never from the form', array(
	(bool) preg_match( '/if \( empty\( \$decision\[\'allowed\'\] \) \) \{\s*wp_die\(/', $decide_body ),
	(bool) preg_match( '/if \( empty\( \$decision\[\'allowed\'\] \) \) \{\s*wp_die\(/', $withdraw_body ),
	preg_match( '/posted_text\(\s*.(record|institution)/', $decide_body . $withdraw_body ),
), array( true, true, 0 ) );
ck( 'the lock is taken, this request\'s copy of the meta dropped, and only then the work done and the lock let go in a finally', array(
	before( $locked_body, 'WPCPM_Lock::take', 'wp_cache_delete' ),
	before( $locked_body, 'wp_cache_delete', 'call_user_func' ),
	before( $locked_body, 'try {', 'finally {' ),
	before( $locked_body, 'finally {', 'WPCPM_Lock::release' ),
), array( true, true, true, true ) );
ck( 'and the outcome is left with after the lock is let go, never inside the try: the redirect ends the request and runs no finally', array(
	before( $decide_body, 'self::locked(', 'self::finish( $status )' ),
	before( $withdraw_body, 'self::locked(', 'self::bounce_details(' ),
	before( $resolve_body, 'self::locked(', 'self::finish( $status )' ),
	substr_count( $resolve_body, 'self::finish(' ) - substr_count( substr( $resolve_body, 0, (int) strpos( $resolve_body, 'self::locked(' ) ), 'self::finish(' ),
	has( $locked_body, 'finish(' ),
	has( $locked_body, 'bounce_details(' ),
), array( true, true, true, 1, false, false ) );
ck( 'the state is read inside the work and not before the lock', array(
	has( $decide_body, 'META_STATE' ),
	has( $withdraw_body, 'META_STATE' ),
	substr_count( $src, 'get_post_meta( $post_id, self::META_STATE, true )' ) >= 2,
), array( false, false, true ) );

echo "\n=== The words ===\n";

ck( 'the Administrator\'s sentences for a details request are the plan\'s', array(
	WPCPM_Institution_Request::messages()['details-approved'] ?? null,
	WPCPM_Institution_Request::messages()['details-declined'] ?? null,
	WPCPM_Institution_Request::messages()['details-approved-untold'] ?? null,
	WPCPM_Institution_Request::messages()['details-declined-untold'] ?? null,
	WPCPM_Institution_Request::messages()['details-airtable'] ?? null,
), array(
	array( 'success', 'The records are updated and the school is told.' ),
	array( 'success', 'The request is declined and the school is told.' ),
	array( 'warning', 'The records are updated. The school was not told: the account that asked is gone, or the mail host refused the message.' ),
	array( 'warning', 'The request is declined. The school was not told: the account that asked is gone, or the mail host refused the message.' ),
	array( 'error', 'Airtable could not be updated, so nothing was changed here either. The request stays open.' ),
) );
$GLOBALS['index_on_site'] = true;
$details_on_site          = WPCPM_Institution_Request::messages();
$GLOBALS['index_on_site'] = false;
ck( 'in site mode a details request the site could not save says so, and what to do', $details_on_site['details-airtable'] ?? null, array( 'error', 'The site could not save the change, so nothing was changed. The request stays open. Try again in a few minutes. If it keeps failing, tell the person who maintains the site.' ) );
ck( 'and the two the details class\'s refusals get are their own', array(
	WPCPM_Institution_Request::messages()['details-index'] ?? null,
	WPCPM_Institution_Request::messages()['details-refused'] ?? null,
), array(
	array( 'error', 'This institution is not in the program records yet, so nothing was changed. The request stays open.' ),
	array( 'error', 'A value in this request no longer meets the rules for its detail, so nothing was changed. The request stays open: decline it with a note.' ),
) );
ck( 'the school\'s busy sentence is the Administrator\'s', WPCPM_Institution_Request::school_messages()['busy'] ?? null, array( 'error', 'Someone else is deciding this request at this moment, so nothing was done. Try again in a moment.' ) );

echo "\n=== A details request is closed with a plain history row ===\n";

$history_words = array();
foreach ( array_merge( log_for( $race_school ), log_for( $withdraw_school ), log_for( $approve_school ), log_for( $decline_school ) ) as $row ) {
	if ( in_array( $row['kind'], array( 'request_raised', 'request_resolved' ), true ) ) {
		$history_words[] = $row['message'];
	}
}
ck( 'no row names a record ID, a slug or the plugin, so the school\'s history can show it as written', array_values( array_filter( $history_words, static function ( $words ) {
	return 1 === preg_match( '/rec[A-Za-z0-9]{14}|wpcpm|_/', $words );
} ) ), array() );

/* ---- the decisions on the shared parts, behind the switch ------------------ */

echo "\n=== A request's decisions on the Administrator Dashboard's parts: Mark as handled or Decline with one optional note (UI shared parts, Task 12) ===\n";

// The Administrator Dashboard suite draws these decisions through a stand-in, so the real ones are drawn here,
// under `WPCPM_UI::enter( 'administrator' )` with the dashboard's surface on, as the dashboard draws them: the
// student line and the Airtable sentence as today, then one Decide area whose two openers share one panel, its
// one form posting `state` from two submits. Off the surface, and on any wp-admin tab, the decisions are
// today's, byte for byte. The parts, the card shell and the way back are the real classes, loaded here so the
// blocks above keep drawing as they always have.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';

/**
 * A render read as a document.
 *
 * @param string $html Markup.
 * @return DOMXPath
 */
function req_doc( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . (string) $html . '</div>' );
	libxml_clear_errors();
	return new DOMXPath( $doc );
}

/**
 * Every form a render holds: how it posts, its guard, its hidden fields as `name=value` in the order a browser
 * posts them, its boxes with their name and bounds, its submits as `name=value` and the question it asks.
 *
 * @param string $html Markup.
 * @return array[]
 */
function req_posted( $html ) {
	$x   = req_doc( $html );
	$out = array();
	foreach ( $x->query( '//form' ) as $form ) {
		$hidden = array();
		foreach ( $x->query( './/input[@type="hidden"]', $form ) as $input ) {
			$hidden[] = $input->getAttribute( 'name' ) . '=' . $input->getAttribute( 'value' );
		}
		$boxes = array();
		foreach ( $x->query( './/textarea', $form ) as $box ) {
			$boxes[] = $box->getAttribute( 'name' ) . ' maxlength=' . $box->getAttribute( 'maxlength' ) . ( $box->hasAttribute( 'required' ) ? ' required' : '' );
		}
		$submits = array();
		$asks    = $form->getAttribute( 'data-wpcpm-confirm' );
		foreach ( $x->query( './/button[not(@type="button")]', $form ) as $button ) {
			$submits[] = $button->getAttribute( 'name' ) . '=' . $button->getAttribute( 'value' );
			$asks     .= $button->getAttribute( 'data-wpcpm-confirm' );
		}
		$out[] = array(
			'posts'   => $form->getAttribute( 'method' ) . ' ' . $form->getAttribute( 'action' ) . ' ' . $form->getAttribute( 'enctype' ),
			'guard'   => ( $form->hasAttribute( 'data-wpcpm-once' ) ? 'once ' : '' ) . $form->getAttribute( 'data-wpcpm-busy' ),
			'hidden'  => $hidden,
			'boxes'   => $boxes,
			'submits' => $submits,
			'asks'    => $asks,
		);
	}
	return $out;
}

/**
 * The kinds, words and `hidden` state of the buttons a path holds, in order: `kind: words`, with ` (hidden)`.
 *
 * @param DOMXPath $x    The document.
 * @param string   $path Where to look.
 * @return string[]
 */
function req_buttons( DOMXPath $x, $path ) {
	$out = array();
	foreach ( $x->query( $path ) as $button ) {
		$class = ' ' . $button->getAttribute( 'class' ) . ' ';
		$kind  = false !== strpos( $class, ' wpcpm-btn--danger ' ) ? 'danger' : ( false !== strpos( $class, ' wpcpm-btn--secondary ' ) ? 'secondary' : ( false !== strpos( $class, ' wpcpm-btn--quiet ' ) ? 'quiet' : ( false !== strpos( $class, ' wpcpm-btn ' ) ? 'primary' : 'old' ) ) );
		$out[] = $kind . ': ' . trim( $button->textContent ) . ( $button->hasAttribute( 'hidden' ) ? ' (hidden)' : '' );
	}
	return $out;
}

/**
 * Keeps a drawing for the layout harness (bin/ui/layout/, the census of 19 Nov 2026), numbered under its name, when it
 * draws a neighbor the drawings kept under that name did not: two elements in a row, each by its tag and classes. The
 * suites draw some cards dozens of times one offer or one word apart, and those add nothing to a count of the gaps
 * between kinds of blocks; WPCPM_LAYOUT_EVERY=1 keeps every drawing that differs at all. Only when the harness's
 * dump.php is loaded.
 *
 * @param string $name    The case's name.
 * @param string $html    What the suite drew.
 * @param string $surface The dashboard and view it is drawn on.
 */
function layout_keep_once( $name, $html, $surface ) {
	if ( ! function_exists( 'wpcpm_layout_keep' ) || '' === trim( (string) $html ) ) {
		return;
	}
	preg_match_all( '#<(/?)([a-z0-9]+)(?:[^>]*?\sclass="([^"]*)")?[^>]*>#', (string) $html, $tags, PREG_SET_ORDER );
	$pairs = array();
	$last  = '';
	foreach ( $tags as $tag ) {
		$one = $tag[1] . $tag[2] . '.' . ( $tag[3] ?? '' );
		$pairs[ $surface . ' ' . $last . ' ' . $one ] = true;
		$last = $one;
	}
	// WPCPM_LAYOUT_EVERY=1 keeps every drawing that differs in anything, for a census of all of them.
	if ( getenv( 'WPCPM_LAYOUT_EVERY' ) ) {
		$pairs = array( md5( $surface . "\n" . (string) $html ) => true );
	}
	$seen = $GLOBALS['layout_pairs'][ $name ] ?? array();
	if ( ! array_diff_key( $pairs, $seen ) ) {
		return;
	}
	$GLOBALS['layout_pairs'][ $name ] = $seen + $pairs;
	$GLOBALS['layout_n'][ $name ]     = ( $GLOBALS['layout_n'][ $name ] ?? 0 ) + 1;
	wpcpm_layout_keep( $name . ', drawing ' . $GLOBALS['layout_n'][ $name ], $html, $surface );
}
/**
 * One request's decisions for one reader, with a surface named (or none) and the dashboard's switch on.
 *
 * @param int    $viewer  Who reads.
 * @param int    $post_id The request.
 * @param string $surface 'administrator', a wp-admin tab, or '' for none.
 * @return string
 */
function req_drawn( $viewer, $post_id, $surface ) {
	$GLOBALS['uid'] = (int) $viewer;
	WPCPM_UI::set_live( array( 'administrator' ) );
	if ( '' !== $surface ) {
		WPCPM_UI::enter( $surface );
	}
	ob_start();
	try {
		WPCPM_Institution_Request::render_decisions( $post_id, WPCPM_Return::DASHBOARD );
	} finally {
		$html = (string) ob_get_clean();
		if ( 'administrator' === $surface ) {
			parts_inventory_add( $html );
			layout_keep_once( 'Administrator Dashboard, Overview: a request\'s decisions', $html, 'administrator/overview' );
		}
		if ( '' !== $surface ) {
			WPCPM_UI::leave();
		}
		WPCPM_UI::set_live( null );
	}
	return $html;
}

/**
 * Post a decision on one request with one note from the dashboard, as the Administrator `$from`, and hand what
 * the press left to `$to`, a fresh reader of the flash (`WPCPM_Flash::take()` memoizes per request).
 *
 * @param int    $post_id The request.
 * @param string $state   done or declined.
 * @param string $note    The note as typed.
 * @param int    $from    Who pressed.
 * @param int    $to      The same Administrator on the next page.
 * @return string Where the handler sent the press.
 */
function req_refused( $post_id, $state, $note, $from, $to ) {
	$GLOBALS['uid'] = (int) $from;
	clear_flash( $from );
	$_POST = array(
		'request'            => (int) $post_id,
		'state'              => $state,
		'wpcpm_request_note' => $note,
		'wpcpm_return'       => 'dashboard',
		'wpcpm_return_to'    => 'requests',
	);
	$went  = run( 'handle_resolve' );
	$_POST = array();
	$GLOBALS['umeta'][ $to ]['wpcpm_flash'] = $GLOBALS['umeta'][ $from ]['wpcpm_flash'] ?? array();
	unset( $GLOBALS['umeta'][ $from ] );
	$GLOBALS['uid'] = (int) $to;
	return $went;
}

foreach ( range( 61, 72 ) as $req_reader ) {
	$GLOBALS['users'][ $req_reader ] = new WP_User( $req_reader, 'Parts Manager ' . $req_reader, 'administrator+parts' . $req_reader . '@example.test', array( 'administrator' ) );
}
$GLOBALS['manage']    = array_merge( $GLOBALS['manage'], array( 61, 62, 63, 64, 65, 66, 67, 68, 69, 70, 71, 72 ) );
$GLOBALS['enqueued']  = array();
$req_one              = seed_open( 'add', $B, 'recS0000000000301' );
$req_two              = seed_open( 'mentor', $B, 'recS0000000000302' );
$req_area             = static function ( $id ) {
	return '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )][@id="wpcpm-decide-req-' . (int) $id . '"]';
};
$req_panel            = static function ( $id ) {
	return 'wpcpm-decide-req-' . (int) $id . '-done-panel';
};

// The decisions are drawn on the parts alone since their old branch left (Task 18b); its off checks and digests
// went with it. What the one form posts is pinned to what the old form posted (read at 76b5ecff, where this check
// compared the two), so the handler still reads every field it reads.
$GLOBALS['faithful_nonces'] = true;
$req_on    = req_drawn( 61, $req_one, 'administrator' );

// Check 1: posted fields.
$req_x = req_doc( $req_on );
ck( 'on, the one form posts exactly what the handler reads: admin-post.php, the once guard and its busy words, the hidden fields in order with the nonce keyed to the request and its referer, the way back to the card, the box under its name and bound, and the two submits, state=done and state=declined, asking nothing (posted fields)', req_posted( $req_on ), array(
	array(
		'posts'   => 'post https://example.test/wp-admin/admin-post.php ',
		'guard'   => 'once Saving',
		'hidden'  => array( '_wpnonce=nonce-wpcpm_resolve_request_' . $req_one, '_wp_http_referer=/administrator-dashboard/', 'action=wpcpm_resolve_request', 'request=' . $req_one, 'wpcpm_return=dashboard', 'wpcpm_return_to=requests', 'wpcpm_return_item=' . $req_one ),
		'boxes'   => array( 'wpcpm_request_note maxlength=2000' ),
		'submits' => array( 'state=done', 'state=declined' ),
		'asks'    => '',
	),
) );

// Check 5: the words, the kinds, the shape (design 2.6, 5; the approved pictures).
// Task 17b fix round, ruling 3: the two sentences are the parts' intro lines, the second muted, in today's words; their
// old classes are not printed on the parts.
ck( 'on, the student line (the intro line) and the Airtable sentence (the muted intro line) come first, in today\'s words, then one Decide area, id wpcpm-decide-req-{ID}, headed "Decide"', array(
	1 === preg_match( '#<p class="wpcpm-ui-intro">The student is [^<]*\. Raised by [^<]*\.</p><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Assigning a mentor happens in Airtable, and this site learns about it at the next students sync\. Closing the row here only says the queue has dealt with it\.</p><div class="wpcpm-ui-decide wpcpm-ui-decide--waits"#', $req_on ),
	false === strpos( $req_on, 'wpcpm-request__student' ) && false === strpos( $req_on, 'class="description"' ),
	strpos( $req_on, 'The student is' ) < strpos( $req_on, 'Assigning a mentor' ) && strpos( $req_on, 'Assigning a mentor' ) < strpos( $req_on, 'wpcpm-ui-decide' ),
	$req_x->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]' )->length,
	trim( (string) $req_x->evaluate( 'string(' . $req_area( $req_one ) . '/div[@class="wpcpm-ui-decide__head"]/h5[@class="wpcpm-ui-h"])' ) ),
), array( true, true, true, 1, 'Decide' ) );
ck( 'its row: two openers, Mark as handled (primary) and Decline (danger, the one red thing), each controlling the one panel, printed hidden for the script to reveal, neither pressed', array(
	req_buttons( $req_x, $req_area( $req_one ) . '/div[@class="wpcpm-ui-actions"]/button' ),
	array_map( static function ( $b ) { return $b->getAttribute( 'type' ) . ' ' . $b->getAttribute( 'aria-controls' ) . ' ' . $b->getAttribute( 'aria-expanded' ) . ' ' . $b->getAttribute( 'data-wpcpm-for' ); }, iterator_to_array( $req_x->query( $req_area( $req_one ) . '/div[@class="wpcpm-ui-actions"]/button' ) ) ),
	$req_x->query( $req_area( $req_one ) . '/div[@class="wpcpm-ui-actions"]/form' )->length,
), array(
	array( 'primary: Mark as handled (hidden)', 'danger: Decline (hidden)' ),
	array( 'button ' . $req_panel( $req_one ) . ' false done', 'button ' . $req_panel( $req_one ) . ' false declined' ),
	0,
) );
ck( 'one panel, printed open for a page with no script: label "What you did about it" with Optional, the hint saying nobody receives the note, both confirming buttons shown, each naming the act in full and its decision, and a Cancel printed hidden', array(
	$req_x->query( '//div[@data-wpcpm-panel]' )->length,
	$req_x->query( '//div[@data-wpcpm-panel][@id="' . $req_panel( $req_one ) . '"]/form' )->length,
	trim( (string) $req_x->evaluate( 'string(//div[@id="' . $req_panel( $req_one ) . '"]//label[@for="wpcpm-request-note-' . $req_one . '"])' ) ),
	trim( (string) $req_x->evaluate( 'string(//label[@for="wpcpm-request-note-' . $req_one . '"]/span[@class="wpcpm-ui-field__need"])' ) ),
	trim( (string) $req_x->evaluate( 'string(//p[@id="wpcpm-request-note-' . $req_one . '-hint"])' ) ),
	req_buttons( $req_x, '//div[@id="' . $req_panel( $req_one ) . '"]//button' ),
	array_map( static function ( $b ) { return $b->getAttribute( 'data-wpcpm-for' ); }, iterator_to_array( $req_x->query( '//div[@id="' . $req_panel( $req_one ) . '"]//button[not(@type="button")]' ) ) ),
	$req_x->query( '//*[@data-wpcpm-open]' )->length,
), array(
	1,
	1,
	'What you did about it Optional',
	'Optional',
	'For the log. It is not sent to the institution, and nobody is emailed.',
	array( 'primary: Mark the request as handled', 'danger: Decline the request', 'quiet: Cancel (hidden)' ),
	array( 'done', 'declined' ),
	0,
) );
ck( 'the box keeps its id, name, rows and bound, wpcpm-request-note-{ID} and wpcpm_request_note, has no placeholder, is not required, and is tied to its hint, empty', array(
	array_map( static function ( $box ) { return $box->getAttribute( 'id' ) . ' ' . $box->getAttribute( 'name' ) . ' ' . $box->getAttribute( 'rows' ) . ' ' . $box->getAttribute( 'maxlength' ) . ' ' . $box->getAttribute( 'aria-describedby' ) . ' ' . json_encode( $box->textContent ); }, iterator_to_array( $req_x->query( '//textarea' ) ) ),
	$req_x->query( '//textarea[@placeholder]|//textarea[@required]' )->length,
	strpos( $req_on, 'for the log. Optional' ),
), array( array( 'wpcpm-request-note-' . $req_one . ' wpcpm_request_note 2 2000 wpcpm-request-note-' . $req_one . '-hint "\n"' ), 0, false ) );
ck( 'no button of the old form, no screen-reader-only label, and the parts\' script is asked for, where the panel is drawn', array(
	strpos( $req_on, 'class="button' ),
	strpos( $req_on, 'screen-reader-text' ),
	in_array( WPCPM_UI::SCRIPT, $GLOBALS['enqueued'], true ),
), array( false, false, true ) );
ck( 'a details request draws no Mark as handled or Decline here, on the parts or off them: its own Decide area is render_details_decide()\'s (below)', array( req_drawn( 61, $focus, 'administrator' ), req_drawn( 61, $focus, '' ) ), array( '', '' ) );

// Check 2: two requests on one card.
$req_both = req_drawn( 61, $req_one, 'administrator' ) . req_drawn( 61, $req_two, 'administrator' );
$req_xb   = req_doc( $req_both );
$req_ids  = array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $req_xb->query( '//*[@id]' ) ) );
$req_lost = array();
foreach ( array( 'aria-controls', 'for' ) as $attr ) {
	foreach ( $req_xb->query( '//*[@' . $attr . ']' ) as $node ) {
		if ( ! in_array( $node->getAttribute( $attr ), $req_ids, true ) ) {
			$req_lost[] = $attr . '=' . $node->getAttribute( $attr );
		}
	}
}
foreach ( $req_xb->query( '//*[@aria-describedby]' ) as $node ) {
	foreach ( explode( ' ', $node->getAttribute( 'aria-describedby' ) ) as $described ) {
		if ( ! in_array( $described, $req_ids, true ) ) {
			$req_lost[] = 'aria-describedby=' . $described;
		}
	}
}
$req_posts_of = static function ( $id ) use ( $req_xb ) {
	$form   = $req_xb->query( '//div[@id="wpcpm-decide-req-' . (int) $id . '-done-panel"]/form' )->item( 0 );
	$fields = array();
	if ( $form ) {
		foreach ( $req_xb->query( './/input[@type="hidden"]', $form ) as $input ) {
			if ( in_array( $input->getAttribute( 'name' ), array( '_wpnonce', 'request' ), true ) ) {
				$fields[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
			}
		}
	}
	return $fields;
};
ck( 'two requests on one card: areas, panels and boxes have ids of their own, none repeats, and every aria-controls, for and aria-describedby names an element on the page', array(
	count( $req_ids ) === count( array_unique( $req_ids ) ),
	$req_xb->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]' )->length,
	$req_xb->query( '//div[@data-wpcpm-panel]' )->length,
	$req_lost,
	array_map( static function ( $node ) { return $node->getAttribute( 'aria-controls' ); }, iterator_to_array( $req_xb->query( '//button[@aria-controls]' ) ) ),
), array( true, 2, 2, array(), array( $req_panel( $req_one ), $req_panel( $req_one ), $req_panel( $req_two ), $req_panel( $req_two ) ) ) );
ck( 'and each panel\'s form posts its own request\'s ID, under a nonce keyed to it; with nothing refused or kept, no panel is open and no opener pressed', array(
	$req_posts_of( $req_one ),
	$req_posts_of( $req_two ),
	$req_xb->query( '//*[@data-wpcpm-open]' )->length,
	$req_xb->query( '//button[@aria-expanded="true"]' )->length,
), array(
	array( '_wpnonce' => 'nonce-wpcpm_resolve_request_' . $req_one, 'request' => (string) $req_one ),
	array( '_wpnonce' => 'nonce-wpcpm_resolve_request_' . $req_two, 'request' => (string) $req_two ),
	0,
	0,
) );

// Check 3: a refused note comes back. The press is the real handler's; the page after it is drawn for the same
// Administrator, a fresh reader of the flash. The handler says which button was pressed in its outcome
// (request-done-long or request-declined-long, and the two loss outcomes), and which request in the typing it
// keeps for that request's box alone.
$req_long      = str_repeat( 'a', WPCPM_Institution_Request::MAX_NOTE + 1 );
$req_long_went = req_refused( $req_two, 'declined', $req_long, 63, 64 );
$req_long_left = $GLOBALS['umeta'][64]['wpcpm_flash'] ?? array();
ck( 'a note too long for Decline is refused by the handler, back to the card, which keeps the typing for that request alone', array(
	$req_long_went,
	$req_long_left['institutions'] ?? '',
	isset( $req_long_left[ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $req_two ] ),
	stored()[ $req_two ]['state'],
), array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', 'request-declined-long', true, 'open' ) );
$req_back    = req_drawn( 64, $req_one, 'administrator' ) . req_drawn( 64, $req_two, 'administrator' );
$req_xr      = req_doc( $req_back );
$req_box     = $req_xr->query( '//textarea[@id="wpcpm-request-note-' . $req_two . '"]' )->item( 0 );
$req_problem = WPCPM_Form_Errors::problem_id( 'wpcpm-request-note-' . $req_two );
ck( 'back on the card, that request\'s panel is printed open with Decline the pressed opener, and the other request\'s panel is not open (Review Focus 1)', array(
	array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $req_xr->query( '//*[@data-wpcpm-open]' ) ) ),
	array_map( static function ( $node ) { return $node->getAttribute( 'aria-controls' ) . ' ' . $node->getAttribute( 'data-wpcpm-for' ); }, iterator_to_array( $req_xr->query( '//button[@aria-expanded="true"]' ) ) ),
), array( array( $req_panel( $req_two ) ), array( $req_panel( $req_two ) . ' declined' ) ) );
ck( 'its box holds the typing (kept up to the box\'s room), is marked invalid and is tied to the handler\'s refusal sentence before its hint', array(
	$req_box ? $req_box->textContent : null,
	$req_box ? $req_box->getAttribute( 'aria-invalid' ) : null,
	$req_box ? $req_box->getAttribute( 'aria-describedby' ) : null,
	trim( (string) $req_xr->evaluate( 'string(//*[@id="' . $req_problem . '"])' ) ),
	$req_xr->query( '//div[@id="' . $req_panel( $req_two ) . '"]//*[@id="' . $req_problem . '"]' )->length,
), array( "\n" . substr( $req_long, 0, WPCPM_Institution_Request::MAX_NOTE ), 'true', $req_problem . ' wpcpm-request-note-' . $req_two . '-hint', WPCPM_Institution_Request::messages()['request-declined-long'][1], 1 ) );
ck( 'and the other request\'s box is neither refused nor filled', array(
	$req_xr->query( $req_area( $req_one ) . '//*[@aria-invalid]' )->length,
	array_map( static function ( $b ) { return $b->textContent; }, iterator_to_array( $req_xr->query( $req_area( $req_one ) . '//textarea' ) ) ),
), array( 0, array( "\n" ) ) );

$req_lossy = "Assigned Dana: kids <12 free, adults >18 pay.\nThe sync will carry it.";
$req_lossy_went = req_refused( $req_one, 'done', $req_lossy, 65, 66 );
$req_xl         = req_doc( req_drawn( 66, $req_one, 'administrator' ) );
ck( 'a note the cleaner would take words from, pressed with Mark as handled, comes back the same way: open, Mark as handled the pressed opener, the typing kept as typed, tied to the sentence that names the box by its label', array(
	$req_lossy_went,
	$req_xl->query( '//div[@id="' . $req_panel( $req_one ) . '"][@data-wpcpm-open]' )->length,
	array_map( static function ( $node ) { return $node->getAttribute( 'data-wpcpm-for' ); }, iterator_to_array( $req_xl->query( '//button[@aria-expanded="true"]' ) ) ),
	$req_xl->evaluate( 'string(//textarea[@id="wpcpm-request-note-' . $req_one . '"])' ),
	trim( (string) $req_xl->evaluate( 'string(//*[@id="' . WPCPM_Form_Errors::problem_id( 'wpcpm-request-note-' . $req_one ) . '"])' ) ),
), array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', 1, array( 'done' ), "\n" . $req_lossy, WPCPM_Institution_Request::messages()['request-done-loss'][1] ) );

// A note kept with no refusal of this box on the channel (the outcome is another's) still comes back, in its
// open panel, with nothing said beside it. Nothing says which button kept it, so the panel opens as its first
// opener, Mark as handled, opens it: the script cannot draw a shared panel open with no opener pressed.
$GLOBALS['uid'] = 67;
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Institution_Request::TYPED_NOTE, $req_two ), 'note', 'Kept, and not refused.', WPCPM_Institution_Request::MAX_NOTE );
WPCPM_Flash::set( WPCPM_Institutions::FLASH, 'request-done' );
$req_xk = req_doc( req_drawn( 67, $req_two, 'administrator' ) );
ck( 'a kept note opens its panel with the typing, untied to any refusal, its first opener pressed', array(
	$req_xk->query( '//div[@id="' . $req_panel( $req_two ) . '"][@data-wpcpm-open]' )->length,
	$req_xk->evaluate( 'string(//textarea[@id="wpcpm-request-note-' . $req_two . '"])' ),
	$req_xk->query( '//*[@aria-invalid]' )->length,
	array_map( static function ( $node ) { return $node->getAttribute( 'data-wpcpm-for' ); }, iterator_to_array( $req_xk->query( '//button[@aria-expanded="true"]' ) ) ),
), array( 1, "\nKept, and not refused.", 0, array( 'done' ) ) );

// The card's message leads to the refused box. The card shell is the real one, holding the outcome for the
// requests card as the dashboard holds it, around the two requests' decisions.
/**
 * The requests card as the dashboard draws it, holding one outcome, around two requests' decisions.
 *
 * @param string $text   The outcome's sentence, an error.
 * @param bool   $on     Whether the dashboard's surface is on.
 * @param int    $viewer Who reads.
 * @return string
 */
function requests_card( $text, $on, $viewer ) {
	global $req_one, $req_two;
	$GLOBALS['uid'] = (int) $viewer;
	WPCPM_Dashboard_Card::forget();
	WPCPM_Dashboard_Card::hold( 'wpcpm-requests', 'error', $text );
	WPCPM_UI::set_live( array( 'administrator' ) );
	if ( $on ) {
		WPCPM_UI::enter( 'administrator' );
	}
	ob_start();
	WPCPM_Dashboard_Card::open(
		array(
			'key'           => 'requests',
			'title'         => 'Requests from institutions',
			'prefix'        => 'wpcpm-',
			'id_on'         => 'section',
			'section_class' => 'wpcpm-administrator__card',
		)
	);
	WPCPM_Institution_Request::render_decisions( $req_one, WPCPM_Return::DASHBOARD );
	WPCPM_Institution_Request::render_decisions( $req_two, WPCPM_Return::DASHBOARD );
	WPCPM_Dashboard_Card::close();
	$html = (string) ob_get_clean();
	if ( $on ) {
		WPCPM_UI::leave();
	}
	WPCPM_UI::set_live( null );
	WPCPM_Dashboard_Card::forget();
	return $html;
}

$req_said = (string) WPCPM_Institution_Request::messages()['request-declined-long'][1];
req_refused( $req_two, 'declined', $req_long, 70, 71 );
$req_led   = requests_card( $req_said, true, 71 );
$req_xc    = req_doc( $req_led );
$req_links = iterator_to_array( $req_xc->query( '//p[@data-wpcpm-card-message]//a' ) );
ck( 'on, the refused note\'s message is the refusal sentence as one link to the refused box, said once, before both requests, the box inside the panel printed open', array(
	count( $req_links ),
	isset( $req_links[0] ) ? $req_links[0]->getAttribute( 'href' ) : null,
	isset( $req_links[0] ) ? $req_links[0]->textContent : null,
	substr_count( $req_led, 'data-wpcpm-card-message' ),
	strpos( $req_led, 'data-wpcpm-card-message' ) < strpos( $req_led, 'id="wpcpm-decide-req-' . $req_one . '"' ),
	$req_xc->query( '//div[@data-wpcpm-open]//textarea[@id="wpcpm-request-note-' . $req_two . '"]' )->length,
), array( 1, '#wpcpm-request-note-' . $req_two, $req_said, 1, true, 1 ) );

unset( $GLOBALS['faithful_nonces'] );
$GLOBALS['uid'] = 1;

echo "\n=== A request to correct a school's details on the parts: Approve at once or Decline with a note (UI shared parts, Task 12 fix round 1) ===\n";

// The Administrator Dashboard's card draws the details request's header and table (pinned in
// bin/test-administrators-dashboard.php, which fakes this class); its Decide area is this class's own,
// `render_details_decide()`, drawn here for real, beside the handler it posts to. Approve is a form that
// posts at once; Decline is an opener with its own panel and form, holding the note the school reads.

/**
 * One details request's Decide area for one reader, as the dashboard's card draws it with its switch on.
 *
 * @param int $viewer  Who reads.
 * @param int $post_id The request.
 * @return string
 */
function det_drawn( $viewer, $post_id ) {
	$GLOBALS['uid'] = (int) $viewer;
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	try {
		WPCPM_Institution_Request::render_details_decide( $post_id, WPCPM_Return::DASHBOARD );
	} finally {
		$html = (string) ob_get_clean();
		parts_inventory_add( $html );
		layout_keep_once( 'Administrator Dashboard, Overview: a request\'s details and decisions', $html, 'administrator/overview' );
		WPCPM_UI::leave();
		WPCPM_UI::set_live( null );
	}
	return $html;
}

/**
 * Post a Decline of one details request from the dashboard with one note, as `$from`, and hand what the press
 * left to `$to`, a fresh reader of the flash.
 *
 * @param int    $post_id The request.
 * @param string $note    The note as typed.
 * @param int    $from    Who pressed.
 * @param int    $to      The same Administrator on the next page.
 * @return string Where the handler sent the press.
 */
function det_refused( $post_id, $note, $from, $to ) {
	$GLOBALS['uid'] = (int) $from;
	clear_flash( $from );
	$_POST = array(
		'request'            => (int) $post_id,
		'decision'           => 'decline',
		'wpcpm_request_note' => $note,
		'wpcpm_return'       => 'dashboard',
		'wpcpm_return_to'    => 'requests',
	);
	$went  = run( 'handle_details_decide' );
	$_POST = array();
	$GLOBALS['umeta'][ $to ]['wpcpm_flash'] = $GLOBALS['umeta'][ $from ]['wpcpm_flash'] ?? array();
	unset( $GLOBALS['umeta'][ $from ] );
	$GLOBALS['uid'] = (int) $to;
	return $went;
}

/**
 * What today's one details form posts (`WPCPM_Administrators_Cards::render_details_request()`, the old branch),
 * split per submit: Approve posts everything but the note, Decline everything with it. The old form's own posts
 * are pinned against these same values in bin/test-administrators-dashboard.php, which draws it.
 *
 * @param int    $id       The request.
 * @param bool   $note     Whether the note is posted.
 * @param string $decision approve or decline.
 * @return array
 */
function det_today( $id, $note, $decision ) {
	return array(
		'posts'   => 'post https://example.test/wp-admin/admin-post.php ',
		'guard'   => 'once Saving',
		'hidden'  => array( '_wpnonce=nonce-wpcpm_decide_details_' . $id, '_wp_http_referer=/administrator-dashboard/', 'action=wpcpm_decide_details', 'request=' . $id, 'wpcpm_return=dashboard', 'wpcpm_return_to=requests', 'wpcpm_return_item=' . $id ),
		'boxes'   => $note ? array( 'wpcpm_request_note maxlength=2000 required' ) : array(),
		'submits' => array( 'decision=' . $decision ),
		'asks'    => '',
	);
}

// Fresh readers of the flash for each press: `WPCPM_Flash::take()` memoizes per person for the whole run.
foreach ( range( 83, 89 ) as $det_reader ) {
	$GLOBALS['users'][ $det_reader ] = new WP_User( $det_reader, 'Details Manager ' . $det_reader, 'administrator+details' . $det_reader . '@example.test', array( 'administrator' ) );
}
$GLOBALS['manage'] = array_merge( $GLOBALS['manage'], range( 83, 89 ) );
det_fresh();
$GLOBALS['faithful_nonces'] = true;
$GLOBALS['enqueued']        = array();
$det_one                    = det_raise( det_school( 71 ) );
$det_two                    = det_raise( det_school( 72 ) );
$det_on                     = det_drawn( 61, $det_one );
$det_x                      = req_doc( $det_on );
$det_area                   = '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )][@id="wpcpm-decide-req-' . $det_one . '"]';
$det_panel                  = static function ( $id ) {
	return 'wpcpm-decide-req-' . (int) $id . '-decline-panel';
};

ck( 'two details requests are open for the checks, each its own school\'s', array( is_int( $det_one ), is_int( $det_two ), $det_one !== $det_two ), array( true, true, true ) );

// Posted fields, per submit.
ck( 'Approve and Decline post what today\'s one form posts, per submit: the same address, guard and busy words, the same hidden fields in order with the nonce keyed to the request and its referer; Approve posts no note, Decline the note under its name and bound, now Required (posted fields)', req_posted( $det_on ), array( det_today( $det_one, false, 'approve' ), det_today( $det_one, true, 'decline' ) ) );
ck( 'and Approve is what the handler reads without a note: its path settles the request with no note and never reads wpcpm_request_note', array(
	has( (string) method_body( $src_all, 'approve_details' ), 'wpcpm_request_note' ),
	has( (string) method_body( $src_all, 'approve_details' ), "self::STATE_DONE, '', \$actor_id" ),
	before( (string) method_body( $src_all, 'handle_details_decide' ), "if ( 'approve' === \$choice )", "posted_raw( 'wpcpm_request_note' )" ),
), array( false, true, true ) );

// The words, the kinds, the shape.
ck( 'one Decide area, id wpcpm-decide-req-{ID}, headed "Decide": its row holds Approve and update the records, the primary, a form that posts at once, then Decline, the danger opener of its own panel, printed hidden, not pressed', array(
	$det_x->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]' )->length,
	trim( (string) $det_x->evaluate( 'string(' . $det_area . '/div[@class="wpcpm-ui-decide__head"]/h5[@class="wpcpm-ui-h"])' ) ),
	req_buttons( $det_x, $det_area . '/div[@class="wpcpm-ui-actions"]//button' ),
	$det_x->query( $det_area . '/div[@class="wpcpm-ui-actions"]/form/button[@type="submit"][@name="decision"][@value="approve"]' )->length,
	array_map( static function ( $b ) { return $b->getAttribute( 'type' ) . ' ' . $b->getAttribute( 'aria-controls' ) . ' ' . $b->getAttribute( 'aria-expanded' ) . ' ' . $b->getAttribute( 'data-wpcpm-for' ); }, iterator_to_array( $det_x->query( $det_area . '/div[@class="wpcpm-ui-actions"]/button' ) ) ),
), array( 1, 'Decide', array( 'primary: Approve and update the records', 'danger: Decline (hidden)' ), 1, array( 'button ' . $det_panel( $det_one ) . ' false ' ) ) );
ck( 'Decline\'s panel, its own form, printed open for a page with no script: label "A note for the school" with Required, the hint that says the school reads it and who is emailed, the confirming "Decline the request" shown, and Cancel printed hidden', array(
	$det_x->query( '//div[@data-wpcpm-panel]' )->length,
	$det_x->query( '//div[@data-wpcpm-panel][@id="' . $det_panel( $det_one ) . '"][not(@hidden)]/form' )->length,
	trim( (string) $det_x->evaluate( 'string(//label[@for="wpcpm-request-note-' . $det_one . '"])' ) ),
	trim( (string) $det_x->evaluate( 'string(//p[@id="wpcpm-request-note-' . $det_one . '-hint"])' ) ),
	req_buttons( $det_x, '//div[@id="' . $det_panel( $det_one ) . '"]//button' ),
	$det_x->query( '//div[@id="' . $det_panel( $det_one ) . '"]//button[@data-wpcpm-for]' )->length,
	$det_x->query( '//*[@data-wpcpm-open]' )->length,
), array( 1, 1, 'A note for the school Required', 'The school reads it, and it is emailed to the person who asked.', array( 'danger: Decline the request', 'quiet: Cancel (hidden)' ), 0, 0 ) );
ck( 'over the row it says who Approve emails', trim( (string) $det_x->evaluate( 'string(' . $det_area . '/p[@class="wpcpm-ui-intro"])' ) ), 'Approve and update the records emails the person who asked.' );
$det_asker = get_post_meta( $det_one, WPCPM_Institution_Request::META_ACTOR, true );
update_post_meta( $det_one, WPCPM_Institution_Request::META_ACTOR, 987654 );
$det_gone = req_doc( det_drawn( 61, $det_one ) );
update_post_meta( $det_one, WPCPM_Institution_Request::META_ACTOR, $det_asker );
ck( 'when the account that asked is gone, both say that nobody is emailed', array( trim( (string) $det_gone->evaluate( 'string(' . $det_area . '/p[@class="wpcpm-ui-intro"])' ) ), trim( (string) $det_gone->evaluate( 'string(//p[@id="wpcpm-request-note-' . $det_one . '-hint"])' ) ) ), array( 'Nobody is emailed: the account that asked is gone.', 'The school reads it.' ) );
ck( 'the box keeps its id and name, wpcpm-request-note-{ID} and wpcpm_request_note, three rows, 20 to 2000 characters, Required, tied to its hint, empty, with no placeholder', array_map( static function ( $box ) {
	return $box->getAttribute( 'id' ) . ' ' . $box->getAttribute( 'name' ) . ' ' . $box->getAttribute( 'rows' ) . ' ' . $box->getAttribute( 'minlength' ) . ' ' . $box->getAttribute( 'maxlength' ) . ' ' . ( $box->hasAttribute( 'required' ) ? 'required' : '' ) . ' ' . $box->getAttribute( 'aria-describedby' ) . ' ' . ( $box->hasAttribute( 'placeholder' ) ? 'placeholder' : '' ) . ' ' . json_encode( $box->textContent );
}, iterator_to_array( $det_x->query( '//textarea' ) ) ), array( 'wpcpm-request-note-' . $det_one . ' wpcpm_request_note 3 20 2000 required wpcpm-request-note-' . $det_one . '-hint  "\n"' ) );
ck( 'nothing a person needs is hidden with no script: both forms and both confirming buttons are on the page; only the opener and Cancel wait for the script, which is asked for', array(
	$det_x->query( '//form' )->length,
	$det_x->query( '//button[not(@type="button")][@hidden]' )->length,
	$det_x->query( '//button[@hidden]' )->length,
	in_array( WPCPM_UI::SCRIPT, $GLOBALS['enqueued'], true ),
	strpos( $det_on, 'class="button' ),
), array( 2, 0, 2, true, false ) );
ck( 'drawn for an account that may not decide, there is no Decide area', det_drawn( 7, $det_one ), '' );

// Two details requests, and a details request beside an ordinary one.
$det_both = det_drawn( 61, $det_one ) . det_drawn( 61, $det_two ) . req_drawn( 61, $req_one, 'administrator' );
$det_xb   = req_doc( $det_both );
$det_ids  = array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $det_xb->query( '//*[@id]' ) ) );
$det_lost = array();
foreach ( array( 'aria-controls', 'for' ) as $attr ) {
	foreach ( $det_xb->query( '//*[@' . $attr . ']' ) as $node ) {
		if ( ! in_array( $node->getAttribute( $attr ), $det_ids, true ) ) {
			$det_lost[] = $attr . '=' . $node->getAttribute( $attr );
		}
	}
}
foreach ( $det_xb->query( '//*[@aria-describedby]' ) as $node ) {
	foreach ( explode( ' ', $node->getAttribute( 'aria-describedby' ) ) as $described ) {
		if ( ! in_array( $described, $det_ids, true ) ) {
			$det_lost[] = 'aria-describedby=' . $described;
		}
	}
}
$det_posts_of = static function ( $id ) use ( $det_xb ) {
	$out = array();
	foreach ( $det_xb->query( '//div[@id="wpcpm-decide-req-' . (int) $id . '"]//form' ) as $form ) {
		$fields = array();
		foreach ( $det_xb->query( './/input[@type="hidden"]', $form ) as $input ) {
			if ( in_array( $input->getAttribute( 'name' ), array( '_wpnonce', 'request' ), true ) ) {
				$fields[] = $input->getAttribute( 'name' ) . '=' . $input->getAttribute( 'value' );
			}
		}
		$out[] = $fields;
	}
	return $out;
};
ck( 'two details requests and an ordinary one on one card: their areas, panels and boxes have ids of their own (the post IDs differ), none repeats, and every aria-controls, for and aria-describedby names an element on the page', array(
	count( $det_ids ) === count( array_unique( $det_ids ) ),
	$det_xb->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )]' )->length,
	$det_xb->query( '//div[@data-wpcpm-panel]' )->length,
	$det_lost,
	$det_xb->query( '//textarea[@id="wpcpm-request-note-' . $req_one . '"]' )->length + $det_xb->query( '//textarea[@id="wpcpm-request-note-' . $det_one . '"]' )->length + $det_xb->query( '//textarea[@id="wpcpm-request-note-' . $det_two . '"]' )->length,
), array( true, 3, 3, array(), 3 ) );
ck( 'and each details form posts its own request\'s ID, under a nonce keyed to it', array( $det_posts_of( $det_one ), $det_posts_of( $det_two ) ), array(
	array( array( '_wpnonce=nonce-wpcpm_decide_details_' . $det_one, 'request=' . $det_one ), array( '_wpnonce=nonce-wpcpm_decide_details_' . $det_one, 'request=' . $det_one ) ),
	array( array( '_wpnonce=nonce-wpcpm_decide_details_' . $det_two, 'request=' . $det_two ), array( '_wpnonce=nonce-wpcpm_decide_details_' . $det_two, 'request=' . $det_two ) ),
) );

// Refusals through the real handler. A note too short is `details-note`; one the cleaner would take words from
// is `details-declined-loss`; both keep the typing for that request's box alone.
$det_short      = "\nToo short.";
$det_short_went = det_refused( $det_two, $det_short, 83, 84 );
$det_short_left = $GLOBALS['umeta'][84]['wpcpm_flash'] ?? array();
ck( 'a Decline with a note too short is refused, back to the card, and keeps the typing for that request alone; the request stays open', array(
	$det_short_went,
	$det_short_left['institutions'] ?? '',
	isset( $det_short_left[ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close:' . $det_two ] ),
	det_state( $det_two ),
), array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', 'details-note', true, 'open' ) );
$det_back    = det_drawn( 84, $det_one ) . det_drawn( 84, $det_two );
$det_xr      = req_doc( $det_back );
$det_box     = $det_xr->query( '//textarea[@id="wpcpm-request-note-' . $det_two . '"]' )->item( 0 );
$det_problem = WPCPM_Form_Errors::problem_id( 'wpcpm-request-note-' . $det_two );
ck( 'back on the card, that request\'s Decline panel is printed open and its opener pressed; the other request\'s is not', array(
	array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $det_xr->query( '//*[@data-wpcpm-open]' ) ) ),
	array_map( static function ( $node ) { return $node->getAttribute( 'aria-controls' ); }, iterator_to_array( $det_xr->query( '//button[@aria-expanded="true"]' ) ) ),
), array( array( $det_panel( $det_two ) ), array( $det_panel( $det_two ) ) ) );
ck( 'its box holds the typing, its leading line break kept, is marked invalid and is tied to the handler\'s sentence before its hint; the other box is neither', array(
	$det_box ? $det_box->textContent : null,
	1 === preg_match( '#<textarea [^>]*id="wpcpm-request-note-' . $det_two . '"[^>]*>' . "\n\nToo short\\.</textarea>#", $det_back ),
	$det_box ? $det_box->getAttribute( 'aria-invalid' ) : null,
	$det_box ? $det_box->getAttribute( 'aria-describedby' ) : null,
	trim( (string) $det_xr->evaluate( 'string(//*[@id="' . $det_problem . '"])' ) ),
	$det_xr->query( '//div[@id="wpcpm-decide-req-' . $det_one . '"]//*[@aria-invalid]' )->length,
), array( "\n" . $det_short, true, 'true', $det_problem . ' wpcpm-request-note-' . $det_two . '-hint', WPCPM_Institution_Request::messages()['details-note'][1], 0 ) );

$det_lossy      = "We cannot use <the new name> yet: the board meets in March, and it votes then.";
$det_lossy_went = det_refused( $det_one, $det_lossy, 85, 86 );
$det_xl         = req_doc( det_drawn( 86, $det_one ) );
ck( 'a note the cleaner would take words from comes back the same way, tied to the sentence that names the box by its label on the parts, "A note for the school"', array(
	$det_lossy_went,
	$det_xl->query( '//div[@id="' . $det_panel( $det_one ) . '"][@data-wpcpm-open]' )->length,
	$det_xl->evaluate( 'string(//textarea[@id="wpcpm-request-note-' . $det_one . '"])' ),
	trim( (string) $det_xl->evaluate( 'string(//*[@id="' . WPCPM_Form_Errors::problem_id( 'wpcpm-request-note-' . $det_one ) . '"])' ) ),
	has( WPCPM_Institution_Request::messages()['details-declined-loss'][1], 'what you typed in "A note for the school". To keep every word' ),
	trim( (string) $det_xl->evaluate( 'string(//label[@for="wpcpm-request-note-' . $det_one . '"]/text())' ) ),
), array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', 1, "\n" . $det_lossy, WPCPM_Institution_Request::messages()['details-declined-loss'][1], true, 'A note for the school' ) );

// Typing kept for another reason (the lock was held: `details-busy`) comes back in its open panel, untied.
$GLOBALS['uid'] = 87;
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Institution_Request::TYPED_NOTE, $det_two ), 'note', 'Kept while another decided.', WPCPM_Institution_Request::MAX_NOTE );
WPCPM_Flash::set( WPCPM_Institutions::FLASH, 'details-busy' );
$det_xk = req_doc( det_drawn( 87, $det_two ) );
ck( 'typing kept with no refusal of its box opens the Decline panel with it, untied to any refusal', array(
	$det_xk->query( '//div[@id="' . $det_panel( $det_two ) . '"][@data-wpcpm-open]' )->length,
	$det_xk->evaluate( 'string(//textarea[@id="wpcpm-request-note-' . $det_two . '"])' ),
	$det_xk->query( '//*[@aria-invalid]' )->length,
), array( 1, "\nKept while another decided.", 0 ) );

// The card's message leads to the refused box.
det_refused( $det_two, 'Too short.', 88, 89 );
$GLOBALS['uid'] = 89;
WPCPM_Dashboard_Card::forget();
WPCPM_Dashboard_Card::hold( 'wpcpm-requests', 'error', WPCPM_Institution_Request::messages()['details-note'][1] );
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );
ob_start();
WPCPM_Dashboard_Card::open(
	array(
		'key'           => 'requests',
		'title'         => 'Requests from institutions',
		'prefix'        => 'wpcpm-',
		'id_on'         => 'section',
		'section_class' => 'wpcpm-administrator__card',
	)
);
WPCPM_Institution_Request::render_details_decide( $det_one, WPCPM_Return::DASHBOARD );
WPCPM_Institution_Request::render_details_decide( $det_two, WPCPM_Return::DASHBOARD );
WPCPM_Dashboard_Card::close();
$det_card = (string) ob_get_clean();
WPCPM_UI::leave();
WPCPM_UI::set_live( null );
WPCPM_Dashboard_Card::forget();
$det_links = iterator_to_array( req_doc( $det_card )->query( '//p[@data-wpcpm-card-message]//a' ) );
ck( 'the refused note\'s message is the refusal sentence as one link to the refused box, said once, before both requests', array(
	count( $det_links ),
	isset( $det_links[0] ) ? $det_links[0]->getAttribute( 'href' ) : null,
	isset( $det_links[0] ) ? $det_links[0]->textContent : null,
	strpos( $det_card, 'data-wpcpm-card-message' ) < strpos( $det_card, 'id="wpcpm-decide-req-' . $det_one . '"' ),
), array( 1, '#wpcpm-request-note-' . $det_two, WPCPM_Institution_Request::messages()['details-note'][1], true ) );

// A details request and an ordinary request on one card, as the requests card draws them, both real: a refusal of
// one opens that item's panel alone, and the other item's box is tied to no refusal, whichever of the two was
// refused (Task 13b, first step).
foreach ( range( 91, 94 ) as $mix_reader ) {
	$GLOBALS['users'][ $mix_reader ] = new WP_User( $mix_reader, 'Mixed Manager ' . $mix_reader, 'administrator+mixed' . $mix_reader . '@example.test', array( 'administrator' ) );
}
$GLOBALS['manage'] = array_merge( $GLOBALS['manage'], range( 91, 94 ) );
$mix_read          = static function ( DOMXPath $x ) {
	$boxes = array();
	foreach ( $x->query( '//textarea' ) as $box ) {
		$boxes[ $box->getAttribute( 'id' ) ] = ( $box->hasAttribute( 'aria-invalid' ) ? 'invalid ' : '' ) . $box->getAttribute( 'aria-describedby' );
	}
	return array(
		array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $x->query( '//*[@data-wpcpm-open]' ) ) ),
		$boxes,
	);
};

det_refused( $det_one, 'Too short.', 91, 92 );
$mix_details = req_doc( det_drawn( 92, $det_one ) . req_drawn( 92, $req_one, 'administrator' ) );
ck( 'a refused details request beside an ordinary request on one card: only the details request\'s Decline panel opens, its box tied to the refusal; the ordinary request\'s panel stays folded and its box is tied to its hint alone', $mix_read( $mix_details ), array(
	array( $det_panel( $det_one ) ),
	array(
		'wpcpm-request-note-' . $det_one => 'invalid ' . WPCPM_Form_Errors::problem_id( 'wpcpm-request-note-' . $det_one ) . ' wpcpm-request-note-' . $det_one . '-hint',
		'wpcpm-request-note-' . $req_one => 'wpcpm-request-note-' . $req_one . '-hint',
	),
) );

req_refused( $req_one, 'declined', str_repeat( 'c', WPCPM_Institution_Request::MAX_NOTE + 1 ), 93, 94 );
$mix_request = req_doc( det_drawn( 94, $det_one ) . req_drawn( 94, $req_one, 'administrator' ) );
ck( 'and the reverse: a refused ordinary request beside a details request opens the ordinary request\'s panel alone, its box tied to the refusal; the details request\'s box is tied to its hint alone', $mix_read( $mix_request ), array(
	array( $req_panel( $req_one ) ),
	array(
		'wpcpm-request-note-' . $det_one => 'wpcpm-request-note-' . $det_one . '-hint',
		'wpcpm-request-note-' . $req_one => 'invalid ' . WPCPM_Form_Errors::problem_id( 'wpcpm-request-note-' . $req_one ) . ' wpcpm-request-note-' . $req_one . '-hint',
	),
) );

// A refusal is tied only to the box it was for (Task 13x). The outcome names no request, and the flash hands every
// box on the page the same one, so a request whose kept typing no page drew would read a later refusal of another
// as its own. The store remembers which form it kept last, and only that box is tied: a request holding older kept
// typing beside one refused just now, drawn first and then last, on both of this class's Decide areas.
foreach ( range( 141, 160 ) as $tie_reader ) {
	$GLOBALS['users'][ $tie_reader ] = new WP_User( $tie_reader, 'Tie Manager ' . $tie_reader, 'administrator+tie' . $tie_reader . '@example.test', array( 'administrator' ) );
}
$GLOBALS['manage'] = array_merge( $GLOBALS['manage'], range( 141, 160 ) );
$tie_reader        = 140;
/**
 * What a card says about each box on it: which panels are printed open, each box's state ('invalid ' when marked,
 * then what describes it, then the sentence beside it or '', then its typing, a long one by its length), and where
 * the card's message leads.
 *
 * @param string $html Markup.
 * @return array
 */
function req_ties( $html ) {
	$x     = req_doc( $html );
	$boxes = array();
	foreach ( $x->query( '//textarea' ) as $box ) {
		$id           = $box->getAttribute( 'id' );
		$said         = $x->query( '//*[@id="' . WPCPM_Form_Errors::problem_id( $id ) . '"]' )->item( 0 );
		$text         = $box->textContent;
		$boxes[ $id ] = ( $box->hasAttribute( 'aria-invalid' ) ? 'invalid ' : '' ) . $box->getAttribute( 'aria-describedby' ) . ' | ' . ( $said ? trim( $said->textContent ) : '' ) . ' | ' . ( mb_strlen( $text ) > 80 ? '[' . mb_strlen( $text ) . ' characters]' : $text );
	}
	return array(
		'open'  => array_map( static function ( $node ) { return $node->getAttribute( 'id' ); }, iterator_to_array( $x->query( '//*[@data-wpcpm-open]' ) ) ),
		'boxes' => $boxes,
		'leads' => array_map( static function ( $node ) { return $node->getAttribute( 'href' ) . ' ' . $node->textContent; }, iterator_to_array( $x->query( '//p[@data-wpcpm-card-message]//a' ) ) ),
	);
}
/**
 * A box as `req_ties()` reads it: refused, marked invalid and described by its sentence then its hint; otherwise
 * described by its hint alone.
 *
 * @param int         $post_id The request.
 * @param string|null $said    The refusal sentence, or null when it is not the refused box.
 * @param string      $typing  What it holds, as `req_ties()` prints it.
 * @return string
 */
function req_tie( $post_id, $said, $typing ) {
	$id = 'wpcpm-request-note-' . (int) $post_id;
	return null === $said ? $id . '-hint |  | ' . $typing : 'invalid ' . WPCPM_Form_Errors::problem_id( $id ) . ' ' . $id . '-hint | ' . $said . ' | ' . $typing;
}
/**
 * An earlier press that kept typing for one request and no page drew, then a refused press on another, through
 * the real handler, as `$from`; what both left is handed to `$to`, a fresh reader of the flash.
 *
 * @param int    $kept    The request holding older kept typing.
 * @param int    $refused The request pressed now.
 * @param string $handler The handler.
 * @param array  $posted  What the press posts.
 * @param int    $from    Who pressed.
 * @param int    $to      The same Administrator on the next page.
 * @return string Where the handler sent the press.
 */
function req_beside( $kept, $refused, $handler, array $posted, $from, $to ) {
	$GLOBALS['uid'] = (int) $from;
	clear_flash( $from );
	WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Institution_Request::TYPED_NOTE, $kept ), 'note', 'Kept, and not refused.', WPCPM_Institution_Request::MAX_NOTE );
	$_POST = array_merge( array( 'request' => (int) $refused, 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'requests' ), $posted );
	$went  = run( $handler );
	$_POST = array();
	$GLOBALS['umeta'][ $to ]['wpcpm_flash'] = $GLOBALS['umeta'][ $from ]['wpcpm_flash'] ?? array();
	unset( $GLOBALS['umeta'][ $from ] );
	$GLOBALS['uid'] = (int) $to;
	return $went;
}
/**
 * The requests card as the dashboard draws it on its parts, holding the outcome the last press left (one
 * `WPCPM_Flash::take()`, the sentence from the class's messages), around two details requests' Decide areas.
 *
 * @param int[] $ids    The details requests, in order.
 * @param int   $viewer Who reads.
 * @return string
 */
function det_card( array $ids, $viewer ) {
	$GLOBALS['uid'] = (int) $viewer;
	$status         = sanitize_key( (string) WPCPM_Flash::take( WPCPM_Institutions::FLASH ) );
	$messages       = WPCPM_Institution_Request::messages();
	WPCPM_Dashboard_Card::forget();
	if ( isset( $messages[ $status ] ) ) {
		WPCPM_Dashboard_Card::hold( 'wpcpm-requests', $messages[ $status ][0], $messages[ $status ][1] );
	}
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	WPCPM_Dashboard_Card::open(
		array(
			'key'           => 'requests',
			'title'         => 'Requests from institutions',
			'prefix'        => 'wpcpm-',
			'id_on'         => 'section',
			'section_class' => 'wpcpm-administrator__card',
		)
	);
	foreach ( $ids as $id ) {
		WPCPM_Institution_Request::render_details_decide( $id, WPCPM_Return::DASHBOARD );
	}
	WPCPM_Dashboard_Card::close();
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	WPCPM_UI::set_live( null );
	WPCPM_Dashboard_Card::forget();
	return $html;
}

// The ordinary requests' Decide area (`render_decide_area()`), a Decline refused for a note too long.
$tie_long = str_repeat( 'd', WPCPM_Institution_Request::MAX_NOTE + 1 );
foreach ( array( 'first' => array( $req_one, $req_two ), 'last' => array( $req_two, $req_one ) ) as $tie_where => $tie_pair ) {
	list( $tie_kept, $tie_refused ) = $tie_pair;
	$tie_went = req_beside( $tie_kept, $tie_refused, 'handle_resolve', array( 'state' => 'declined', 'wpcpm_request_note' => $tie_long ), ++$tie_reader, ++$tie_reader );
	ck( 'requests from institutions, the kept-only request drawn ' . $tie_where . ': the press was refused; only the refused request\'s box is invalid and tied to the sentence, the card\'s message is one link to it, and the kept-only request\'s panel is open with its typing, its box tied to its hint alone (Task 13x)', array( $tie_went, req_ties( requests_card( $req_said, true, $tie_reader ) ) ), array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', array(
		'open'  => array( $req_panel( $req_one ), $req_panel( $req_two ) ),
		'boxes' => array(
			'wpcpm-request-note-' . $req_one => req_tie( $req_one, $req_one === $tie_refused ? $req_said : null, $req_one === $tie_refused ? '[2001 characters]' : "\nKept, and not refused." ),
			'wpcpm-request-note-' . $req_two => req_tie( $req_two, $req_two === $tie_refused ? $req_said : null, $req_two === $tie_refused ? '[2001 characters]' : "\nKept, and not refused." ),
		),
		'leads' => array( '#wpcpm-request-note-' . $tie_refused . ' ' . $req_said ),
	) ) );
}

// The details requests' Decide area (`render_details_decide()`), a Decline refused for a note too short.
$tie_short = (string) WPCPM_Institution_Request::messages()['details-note'][1];
foreach ( array( 'first' => array( $det_one, $det_two ), 'last' => array( $det_two, $det_one ) ) as $tie_where => $tie_pair ) {
	list( $tie_kept, $tie_refused ) = $tie_pair;
	$tie_went = req_beside( $tie_kept, $tie_refused, 'handle_details_decide', array( 'decision' => 'decline', 'wpcpm_request_note' => 'Too short.' ), ++$tie_reader, ++$tie_reader );
	ck( 'details requests, the kept-only request drawn ' . $tie_where . ': the press was refused; only the refused request\'s box is invalid and tied to the sentence, the card\'s message is one link to it, and the kept-only request\'s panel is open with its typing, its box tied to its hint alone (Task 13x)', array( $tie_went, req_ties( det_card( array( $det_one, $det_two ), $tie_reader ) ) ), array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', array(
		'open'  => array( $det_panel( $det_one ), $det_panel( $det_two ) ),
		'boxes' => array(
			'wpcpm-request-note-' . $det_one => req_tie( $det_one, $det_one === $tie_refused ? $tie_short : null, $det_one === $tie_refused ? "\nToo short." : "\nKept, and not refused." ),
			'wpcpm-request-note-' . $det_two => req_tie( $det_two, $det_two === $tie_refused ? $tie_short : null, $det_two === $tie_refused ? "\nToo short." : "\nKept, and not refused." ),
		),
		'leads' => array( '#wpcpm-request-note-' . $tie_refused . ' ' . $tie_short ),
	) ) );
}

// A refusal that kept nothing, beside a request holding older kept typing: a details Decline with a blank note.
req_beside( $det_one, $det_two, 'handle_details_decide', array( 'decision' => 'decline', 'wpcpm_request_note' => " \n " ), ++$tie_reader, ++$tie_reader );
ck( 'details requests: a blank note, refused and keeping nothing, beside a request holding older kept typing: no box is marked invalid, the message leads nowhere, and the older typing comes back untied (Task 13x)', req_ties( det_card( array( $det_one, $det_two ), $tie_reader ) ), array(
	'open'  => array( $det_panel( $det_one ) ),
	'boxes' => array(
		'wpcpm-request-note-' . $det_one => req_tie( $det_one, null, "\nKept, and not refused." ),
		'wpcpm-request-note-' . $det_two => req_tie( $det_two, null, "\n" ),
	),
	'leads' => array(),
) );

unset( $GLOBALS['faithful_nonces'] );
$GLOBALS['uid'] = 1;



echo "\n=== A school's requests once the site keeps the record ===\n";

// The record's keys, the school's list and its rows' states are the real classes; the mode is stood in, read from
// `WPCPM_People::$site`, while the suite loads no class of the record.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-create.php';
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		public static $site = false;
		public static function on_site(): bool { return self::$site; }
	}
}

/**
 * A method of the request class asked by name, or 'no such method' while the class has none, so a check written before
 * its method fails as a check and not as the end of the suite.
 *
 * @param string $method The method.
 * @param mixed  ...$args What it is given.
 * @return mixed
 */
function req_ask( $method, ...$args ) {
	return is_callable( array( 'WPCPM_Institution_Request', $method ) ) ? call_user_func_array( array( 'WPCPM_Institution_Request', $method ), $args ) : 'no such method';
}
/** A refusal as its code and sentence, or what was answered when it was not one. */
function req_refusal( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

$SCH        = 'recSCH00000000001';
$SCH_OTHER  = 'recSCH00000000002';
$was_member = $GLOBALS['users'][7];
$GLOBALS['users'][7] = new WP_User( 7, 'Ana Member', 'ana.member@example.org', array( 'subscriber' ) );
$GLOBALS['memberships'][7] = array( $SCH );
$GLOBALS['settled'][]      = $SCH;

// The add request by an enrollment's key, padded as a stored value may be.
$add_id = WPCPM_Institution_Request::raise( 'add', $SCH, ' enrSITE0000000001 ', 7 );
ck( 'an add request takes an enrollment\'s key, trimmed, as its student', array( is_int( $add_id ), is_int( $add_id ) ? get_post_meta( $add_id, '_wpcpm_req_student', true ) : req_refusal( $add_id ) ), array( true, 'enrSITE0000000001' ) );
ck( 'a second for the same enrollment is refused as one already open, and the open one is found by its key', array( req_refusal( WPCPM_Institution_Request::raise( 'add', $SCH, 'enrSITE0000000001', 7 ) )[0] ?? null, WPCPM_Institution_Request::open_for( 'add', $SCH, 'enrSITE0000000001' ) === $add_id ), array( 'wpcpm_request_open', true ) );
ck( 'an institution\'s key that is an enrollment\'s is refused', req_refusal( WPCPM_Institution_Request::raise( 'add', 'enrSITE0000000001', 'enrSITE0000000002', 7 ) )[0] ?? null, 'wpcpm_request_institution' );
ck( 'a request about a list is not raised through the door of a student\'s', req_refusal( WPCPM_Institution_Request::raise( 'held', $SCH, 'enrSITE0000000002', 7 ) ), array( 'wpcpm_request_kind', 'A request about the students a list held back is raised by the import, and not here.' ) );
ck( 'the kind is called for what it asks', WPCPM_Institution_Request::kind_label( 'held' ), 'Students not enrolled from a list' );

// The school's list 41, as a slice on the site leaves it: one row enrolled, two held, one the store refused.
$list_post              = new WP_Post();
$list_post->ID          = 41;
$list_post->post_type   = WPCPM_Institution_Import::POST_TYPE;
$list_post->post_status = 'private';
$list_post->post_author = 7;
$GLOBALS['posts'][41]   = $list_post;
$list_rows              = array(
	array( 'line' => 2, 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'email_key' => 'zdzblo@example.org', 'verdict' => 'ok', 'manager_reason' => '', 'state' => 'created', 'record_id' => 'enrSITE0000000001', 'enrollment' => 'enrSITE0000000001' ),
	array( 'line' => 3, 'name' => 'Pădure Înaltă', 'email' => 'padure@example.org', 'email_key' => 'padure@example.org', 'verdict' => 'ok', 'held' => true, 'manager_reason' => 'mentor record', 'state' => 'held', 'record_id' => '' ),
	array( 'line' => 4, 'name' => 'الواحة الخضراء', 'email' => '', 'email_key' => 'wahat@example.org', 'verdict' => 'ok', 'held' => true, 'manager_reason' => 'registration', 'state' => 'held', 'record_id' => '' ),
	array( 'line' => 5, 'name' => '架空 花子', 'email' => 'hanako@example.org', 'email_key' => 'hanako@example.org', 'verdict' => 'ok', 'manager_reason' => '', 'state' => 'failed', 'record_id' => '', 'enrollment' => 'enrSITE0000000005', 'error' => 'The site could not enroll this student. An Administrator can see why.', 'refusal' => 'wpcpm_enr_write' ),
);
update_post_meta( 41, WPCPM_Institution_Import::META_INSTITUTION, $SCH );
update_post_meta( 41, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_DONE );
update_post_meta( 41, WPCPM_Institution_Import::META_ROWS, $list_rows );
$list_people = array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子', 'zdzblo@example.org', 'padure@example.org', 'wahat@example.org', 'hanako@example.org' );

/** Every request post and its meta, every history row, and every option and kept value, as one string. */
function req_written() {
	$requests = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( in_array( $post->post_type, array( 'wpcpm_inst_request', 'wpcpm_audit_entry' ), true ) ) {
			$requests[ $id ] = array( (array) $post, $GLOBALS['pmeta'][ $id ] ?? array() );
		}
	}
	return serialize( array( $requests, $GLOBALS['opts'], $GLOBALS['umeta'], $GLOBALS['flash'] ?? array() ) );
}
/** Which of the list's names and addresses a string holds. */
function req_people_in( $text ) {
	global $list_people;
	return array_values( array_filter( $list_people, static function ( $one ) use ( $text ) { return false !== strpos( (string) $text, $one ); } ) );
}

$written_before = req_written();
$req_count      = count( stored() );
$refusals       = array(
	'institution' => req_refusal( req_ask( 'raise_held', 'enrSITE0000000001', 41, 3, 7 ) ),
	'other list'  => req_refusal( req_ask( 'raise_held', $SCH_OTHER, 41, 3, 7 ) ),
	'no list'     => req_refusal( req_ask( 'raise_held', $SCH, 4100, 3, 7 ) ),
	'no one'      => req_refusal( req_ask( 'raise_held', $SCH, 41, 0, 7 ) ),
);
ck( 'a request about a list refuses an institution that is no record, a list of another school or none, and a count below one, each in its sentence, writing nothing', array( $refusals, count( stored() ) - $req_count, req_written() === $written_before ), array(
	array(
		'institution' => array( 'wpcpm_request_institution', 'A request needs the institution it is for.' ),
		'other list'  => array( 'wpcpm_request_batch', 'A request about a list needs the list it is about.' ),
		'no list'     => array( 'wpcpm_request_batch', 'A request about a list needs the list it is about.' ),
		'no one'      => array( 'wpcpm_request_count', 'A request about a list needs one or more students it held back.' ),
	),
	0,
	true,
) );

$held_id = req_ask( 'raise_held', $SCH, 41, 3, 7, 'member' );
ck( 'raised: one request of the kind, about the school and no student, open, by account 7, holding the list\'s number', is_int( $held_id ) ? array( stored()[ $held_id ], get_post_meta( $held_id, '_wpcpm_req_batch', true ) ) : $held_id, array( array( 'kind' => 'held', 'institution' => $SCH, 'student' => '', 'state' => 'open', 'note' => '', 'actor' => 7 ), 41 ) );
$held_log = is_int( $held_id ) ? log_for( $SCH )[0] : array();
ck( 'its title names the kind, the list and the school, and nobody on it', is_int( $held_id ) ? $GLOBALS['posts'][ $held_id ]->post_title : $held_id, 'Students not enrolled from a list: list 41 at recSCH00000000001' );
ck( 'its history row: raised about the school, the list and its count, in a sentence naming nobody', array( $held_log['kind'] ?? null, $held_log['subject'] ?? null, $held_log['data']['batch'] ?? null, $held_log['data']['count'] ?? null, $held_log['data']['kind'] ?? null, $held_log['message'] ?? null ), array( 'request_raised', $SCH, 41, 3, 'held', 'Students not enrolled from a list. Raised by the institution and waiting for an Administrator.' ) );
$req_count = count( stored() );
$again     = req_refusal( req_ask( 'raise_held', $SCH, 41, 2, 7 ) );
ck( 'a second request about the same list is refused, and nothing written', array( $again, count( stored() ) - $req_count ), array( array( 'wpcpm_request_open', 'There is already a request about this list.' ), 0 ) );
ck( 'the list\'s request is found by its number, open or at all; another list has none', array( req_ask( 'held_for_batch', 41 ), req_ask( 'held_for_batch', 41, true ), req_ask( 'held_for_batch', 42 ), req_ask( 'held_for_batch', 42, true ) ), array( $held_id, $held_id, 0, 0 ) );

$held_facts = is_int( $held_id ) ? WPCPM_Institution_Request::facts( $held_id ) : array();
ck( 'its facts: the list, its rows held and failed now, and no student', array( $held_facts['kind_label'] ?? null, $held_facts['batch'] ?? null, $held_facts['held'] ?? null, $held_facts['failed'] ?? null, $held_facts['student'] ?? null, $held_facts['student_name'] ?? null ), array( 'Students not enrolled from a list', 41, 2, 1, '', '' ) );
ck( 'and no name and no address of the list are in them', req_people_in( serialize( $held_facts ) ), array() );

// What an Administrator reads, and nobody else.
$held_html = is_int( $held_id ) ? req_drawn( 1, $held_id, 'administrator' ) : '';
$held_x    = req_doc( $held_html );
$held_cells = array();
foreach ( $held_x->query( '//table//tr' ) as $tr ) {
	$line = array();
	foreach ( $held_x->query( './th|./td', $tr ) as $cell ) {
		$line[] = $cell->textContent;
	}
	$held_cells[] = $line;
}
ck( 'an Administrator reads the counts and who raised it, then what to write to the school, as the parts\' intro lines', array_map( static function ( $p ) { return array( $p->getAttribute( 'class' ), $p->textContent ); }, iterator_to_array( $held_x->query( '//p[contains(@class,"wpcpm-ui-intro")]' ) ) ), array(
	array( 'wpcpm-ui-intro', 'Held: 2. Could not be enrolled: 1. Raised by Ana Member.' ),
	array( 'wpcpm-ui-intro wpcpm-ui-intro--muted', 'Write to the school about these students without saying why each was not enrolled. Closing the row here only says the queue has dealt with it.' ),
) );
ck( 'then the parts\' table, labelled by the card\'s title and the counts line: Line, Student, Email address and Why, each held row and then each failed row', array(
	has( $held_html, '<p class="wpcpm-ui-intro" id="wpcpm-request-' . $held_id . '-held">' ),
	has( $held_html, '<table class="wpcpm-ui-table wpcpm-ui-table--pairs-4" role="table" aria-labelledby="wpcpm-requests-title wpcpm-request-' . $held_id . '-held"><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader" class="wpcpm-ui-cell--num">Line</th><th scope="col" role="columnheader" class="wpcpm-ui-cell--text">Student</th><th scope="col" role="columnheader" class="wpcpm-ui-cell--token">Email address</th><th scope="col" role="columnheader" class="wpcpm-ui-cell--text">Why</th></tr></thead><tbody role="rowgroup">' ),
	$held_cells,
), array( true, true, array(
	array( 'Line', 'Student', 'Email address', 'Why' ),
	array( '3', 'Pădure Înaltă', 'padure@example.org', 'A mentor record holds this address' ),
	array( '4', 'الواحة الخضراء', 'wahat@example.org', 'A registration is waiting for this address' ),
	array( '5', '架空 花子', 'hanako@example.org', 'The site could not enroll this student. An Administrator can see why. (wpcpm_enr_write)' ),
) ) );
ck( 'the names and addresses byte for byte, as cells of the parts, and the Decide area after the table', array(
	has( $held_html, '<td class="wpcpm-ui-cell--text" role="cell" data-label="Student">الواحة الخضراء</td><td class="wpcpm-ui-cell--token" role="cell" data-label="Email address">wahat@example.org</td>' ),
	has( $held_html, '<td class="wpcpm-ui-cell--num" role="cell" data-label="Line">5</td><td class="wpcpm-ui-cell--text" role="cell" data-label="Student">架空 花子</td>' ),
	false !== strpos( $held_html, '</table>' ) && strpos( $held_html, '</table>' ) < (int) strpos( $held_html, 'id="wpcpm-decide-req-' . $held_id . '"' ),
	req_buttons( $held_x, '//div[@id="wpcpm-decide-req-' . $held_id . '"]//button[not(@type="button")]' ),
), array( true, true, true, array( 'primary: Mark the request as handled', 'danger: Decline the request' ) ) );

// Each reason in its words, and a reason the site does not know as not recorded.
$reasons = array( 'enrollment elsewhere', 'username on a record', 'registration', 'mentor record', 'account on this site', 'enrollment here, not on the roster', 'something new' );
$why_rows = array();
foreach ( $reasons as $n => $reason ) {
	$why_rows[] = array( 'line' => 10 + $n, 'name' => 'Invented Reason ' . $n, 'email' => 'reason' . $n . '@example.org', 'email_key' => 'reason' . $n . '@example.org', 'held' => true, 'manager_reason' => $reason, 'state' => 'held', 'record_id' => '' );
}
update_post_meta( 41, WPCPM_Institution_Import::META_ROWS, $why_rows );
$why_x = req_doc( is_int( $held_id ) ? req_drawn( 1, $held_id, 'administrator' ) : '' );
ck( 'the six reasons in their words, and any other as not recorded', array_map( static function ( $td ) { return $td->textContent; }, iterator_to_array( $why_x->query( '//td[@data-label="Why"]' ) ) ), array(
	'Enrolled elsewhere, or at no school',
	'Their WordPress.org username is on another student\'s record',
	'A registration is waiting for this address',
	'A mentor record holds this address',
	'An account on the Education Directory holds this address',
	'Enrolled at this school, but not on its roster',
	'Not recorded',
) );
update_post_meta( 41, WPCPM_Institution_Import::META_ROWS, $list_rows );

ck( 'a member of the school reads nothing of it, nor an account that may not manage the program', array( is_int( $held_id ) ? req_drawn( 7, $held_id, 'administrator' ) : $held_id, is_int( $held_id ) ? req_drawn( 9, $held_id, 'administrator' ) : $held_id, is_int( $held_id ) ? req_drawn( 7, $held_id, '' ) : $held_id ), array( '', '', '' ) );
ck( 'nothing the request wrote, the history rows, the options and the kept values, holds a name or an address of the list', req_people_in( req_written() ), array() );

// The list gone (purged, or deleted): the table's place says so, and the request can still be closed.
$kept_list = array( $GLOBALS['posts'][41], $GLOBALS['pmeta'][41] );
unset( $GLOBALS['posts'][41], $GLOBALS['pmeta'][41] );
$gone_html  = is_int( $held_id ) ? req_drawn( 1, $held_id, 'administrator' ) : '';
$gone_facts = is_int( $held_id ) ? WPCPM_Institution_Request::facts( $held_id ) : array();
ck( 'with the list no longer kept, the parts\' empty line in the table\'s place, the counts at none, and the Decide area still drawn', array( has( $gone_html, '<p class="wpcpm-ui-list__empty">The list is no longer kept on the site.</p>' ), has( $gone_html, '<table' ), has( $gone_html, 'Held: 0. Could not be enrolled: 0. Raised by Ana Member.' ), has( $gone_html, 'id="wpcpm-decide-req-' . $held_id . '"' ), $gone_facts['held'] ?? null, $gone_facts['failed'] ?? null ), array( true, false, true, true, 0, 0 ) );
list( $GLOBALS['posts'][41], $GLOBALS['pmeta'][41] ) = $kept_list;

// Closed, it is found by its number and not as open, and a request about the list is still refused.
if ( is_int( $held_id ) ) {
	WPCPM_Institution_Request::settle( $held_id, 'done', '', 1 );
}
ck( 'closed as handled: found by its number, not as open, and a request about the list is still refused', array( req_ask( 'held_for_batch', 41 ), req_ask( 'held_for_batch', 41, true ), req_refusal( req_ask( 'raise_held', $SCH, 41, 1, 7 ) )[0] ?? null ), array( $held_id, 0, 'wpcpm_request_open' ) );

echo "\n=== A list's request comes back when the list holds back more, and sorts before its students ===\n";

/**
 * One of the school's lists at a number, as a slice on the site leaves it.
 *
 * @param int   $id        Its post ID.
 * @param array $rows      Its rows.
 * @param int   $confirmed When it was confirmed, or 0 for no stamp.
 */
function req_list( $id, array $rows, $confirmed = 0 ) {
	global $SCH;
	$post              = new WP_Post();
	$post->ID          = (int) $id;
	$post->post_type   = WPCPM_Institution_Import::POST_TYPE;
	$post->post_status = 'private';
	$post->post_author = 7;
	$GLOBALS['posts'][ (int) $id ] = $post;
	update_post_meta( $id, WPCPM_Institution_Import::META_INSTITUTION, $SCH );
	update_post_meta( $id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
	update_post_meta( $id, WPCPM_Institution_Import::META_ROWS, $rows );
	if ( $confirmed > 0 ) {
		update_post_meta( $id, '_wpcpm_batch_confirmed_at', (int) $confirmed );
	}
}
/** One row of a list, in a state. */
function req_row( $line, $state, array $over = array() ) {
	$row = array( 'line' => $line, 'name' => 'Invented Row ' . $line, 'email' => 'row' . $line . '@example.org', 'email_key' => 'row' . $line . '@example.org', 'verdict' => 'ok', 'manager_reason' => 'held' === $state ? 'registration' : '', 'state' => $state, 'record_id' => '' );
	if ( 'failed' === $state ) {
		$row['error']   = 'The site could not enroll this student. An Administrator can see why.';
		$row['refusal'] = 'wpcpm_enr_write';
	}
	return array_merge( $row, $over );
}
/** The request posts about one list. */
function req_about( $batch ) {
	return array_values( array_filter( array_keys( stored() ), static function ( $id ) use ( $batch ) { return 'held' === get_post_meta( $id, '_wpcpm_req_kind', true ) && (int) $batch === (int) get_post_meta( $id, '_wpcpm_req_batch', true ); } ) );
}

// A list that holds back more after its request was closed: a first slice holds one row back and raises the request;
// an Administrator closes it; a later slice holds one more back and fails one. The school reads that an Administrator
// has been told of each.
req_list( 51, array( req_row( 2, 'created', array( 'record_id' => 'enrROWS0000000002' ) ), req_row( 3, 'held' ), req_row( 4, 'pending' ), req_row( 5, 'pending' ) ), 1755000000 );
$first_51 = req_ask( 'raise_held', $SCH, 51, 1, 7, 'member' );
if ( is_int( $first_51 ) ) {
	WPCPM_Institution_Request::settle( $first_51, 'done', '', 1 );
}
ck( 'closed, the request keeps how many of its list\'s rows were held or failed at that moment', is_int( $first_51 ) ? get_post_meta( $first_51, '_wpcpm_req_seen', true ) : $first_51, 1 );
$before_tick = req_written();
ck( 'a slice or a tick whose list holds back no more is refused, and nothing is written', array( req_refusal( req_ask( 'raise_held', $SCH, 51, 1, 7 ) )[0] ?? null, req_written() === $before_tick ), array( 'wpcpm_request_open', true ) );
update_post_meta( 51, WPCPM_Institution_Import::META_ROWS, array( req_row( 2, 'created', array( 'record_id' => 'enrROWS0000000002' ) ), req_row( 3, 'held' ), req_row( 4, 'held', array( 'manager_reason' => 'mentor record' ) ), req_row( 5, 'failed' ) ) );
$second_51 = req_ask( 'raise_held', $SCH, 51, 3, 7, 'member' );
$twin_51   = req_refusal( req_ask( 'raise_held', $SCH, 51, 3, 7, 'member' ) );
ck( 'the list then holds back more than was seen: a second request about it is raised, and asked again at once it is refused, so one is open', array( is_int( $second_51 ), $twin_51[0] ?? null, req_ask( 'held_for_batch', 51, true ) === $second_51, count( req_about( 51 ) ) ), array( true, 'wpcpm_request_open', true, 2 ) );
$second_x = req_doc( is_int( $second_51 ) ? req_drawn( 1, $second_51, 'administrator' ) : '' );
ck( 'its table draws all three rows, the one seen before among them', array_map( static function ( $td ) { return $td->textContent; }, iterator_to_array( $second_x->query( '//td[@data-label="Line"]' ) ) ), array( '3', '4', '5' ) );
ck( 'the first request is dated at the list\'s confirmation, the second at its own raising', array( is_int( $first_51 ) ? $GLOBALS['posts'][ $first_51 ]->post_date_gmt : null, is_int( $second_51 ) && $GLOBALS['posts'][ $second_51 ]->post_date_gmt !== gmdate( 'Y-m-d H:i:s', 1755000000 ) ), array( gmdate( 'Y-m-d H:i:s', 1755000000 ), true ) );
if ( is_int( $second_51 ) ) {
	WPCPM_Institution_Request::settle( $second_51, 'declined', '', 1 );
}
$before_tick = req_written();
ck( 'closed in its turn, it keeps three, and a tick of the finished list raises nothing', array( is_int( $second_51 ) ? get_post_meta( $second_51, '_wpcpm_req_seen', true ) : $second_51, req_refusal( req_ask( 'raise_held', $SCH, 51, 3, 7 ) )[0] ?? null, req_written() === $before_tick ), array( 3, 'wpcpm_request_open', true ) );

// The tally a later raise is compared with is the list's own count, not the count its caller hands in.
req_list( 59, array( req_row( 2, 'held' ) ) );
$own_59 = req_ask( 'raise_held', $SCH, 59, 1, 7 );
if ( is_int( $own_59 ) ) {
	WPCPM_Institution_Request::settle( $own_59, 'done', '', 1 );
}
ck( 'a later ask that hands in a larger count, the list unchanged, is refused', req_refusal( req_ask( 'raise_held', $SCH, 59, 5, 7 ) )[0] ?? null, 'wpcpm_request_open' );

// Raised again only against the highest tally any closed request of the list kept, whichever is last by date: the
// site's clock may date an earlier request after a later one.
req_list( 60, array( req_row( 2, 'held' ) ) );
$early_60 = req_ask( 'raise_held', $SCH, 60, 1, 7 );
if ( is_int( $early_60 ) ) {
	WPCPM_Institution_Request::settle( $early_60, 'done', '', 1 );
}
update_post_meta( 60, WPCPM_Institution_Import::META_ROWS, array( req_row( 2, 'held' ), req_row( 3, 'held' ), req_row( 4, 'failed' ) ) );
$later_60 = req_ask( 'raise_held', $SCH, 60, 3, 7 );
if ( is_int( $later_60 ) ) {
	WPCPM_Institution_Request::settle( $later_60, 'done', '', 1 );
}
if ( is_int( $early_60 ) ) {
	$GLOBALS['posts'][ $early_60 ]->post_date_gmt = '2030-01-01 00:00:00';
}
ck( 'the first request dated after the second, a slice with nothing new raises nothing', array( is_int( $later_60 ), req_refusal( req_ask( 'raise_held', $SCH, 60, 3, 7 ) )[0] ?? null ), array( true, 'wpcpm_request_open' ) );

/**
 * Press Mark as handled or Decline on a request from the dashboard, as Administrator 1, with the number of rows its
 * page drew (null: none posted).
 *
 * @param int         $post_id The request.
 * @param string      $state   done or declined.
 * @param string|null $drawn   What the form posts as drawn.
 * @return array How the press ended, and the outcome it left.
 */
function req_press( $post_id, $state, $drawn ) {
	$GLOBALS['uid'] = 1;
	clear_flash( 1 );
	$_POST = array(
		'request'            => (int) $post_id,
		'state'              => $state,
		'wpcpm_request_note' => '',
		'wpcpm_return'       => 'dashboard',
		'wpcpm_return_to'    => 'requests',
	);
	if ( null !== $drawn ) {
		$_POST['wpcpm_request_drawn'] = $drawn;
	}
	$went  = run( 'handle_resolve' );
	$_POST = array();
	return array( $went, $GLOBALS['umeta'][1]['wpcpm_flash']['institutions'] ?? null );
}
/** The number of rows a request's page posts as drawn, or null when its form holds no such field. */
function req_drawn_number( $html ) {
	return preg_match( '#<input type="hidden" name="wpcpm_request_drawn" value="([^"]*)" />#', (string) $html, $m ) ? $m[1] : null;
}
/** A request's meta and the history rows of the school, for "nothing was written". */
function req_state_of( $post_id ) {
	global $SCH;
	return serialize( array( $GLOBALS['pmeta'][ $post_id ] ?? array(), count( log_for( $SCH ) ) ) );
}

ck( 'the outcome of a press refused for rows drawn since, in its words', WPCPM_Institution_Request::messages()['request-held-more'] ?? null, array( 'error', 'More students of this list were held back or could not be enrolled since this page was drawn. The request lists them now. Read them, then decide.' ) );

// A list that held one row, whose page drew it; the list then finishes, holding one more back and failing one, while
// the request is open; the Administrator presses on the page they read.
req_list( 56, array( req_row( 2, 'created', array( 'record_id' => 'enrROWS0000000056' ) ), req_row( 3, 'held' ), req_row( 4, 'pending' ), req_row( 5, 'pending' ) ), 1755000000 );
$press_56 = req_ask( 'raise_held', $SCH, 56, 1, 7 );
$page_56  = is_int( $press_56 ) ? req_drawn( 1, $press_56, 'administrator' ) : '';
update_post_meta( 56, WPCPM_Institution_Import::META_ROWS, array( req_row( 2, 'created', array( 'record_id' => 'enrROWS0000000056' ) ), req_row( 3, 'held' ), req_row( 4, 'held' ), req_row( 5, 'failed' ) ) );
ck( 'the page posts the number of rows it drew; the finishing slice is refused by the open request', array( req_drawn_number( $page_56 ), req_refusal( req_ask( 'raise_held', $SCH, 56, 3, 7 ) )[0] ?? null ), array( '1', 'wpcpm_request_open' ) );
$kept_56 = is_int( $press_56 ) ? req_state_of( $press_56 ) : '';
$went_56 = is_int( $press_56 ) ? req_press( $press_56, 'done', req_drawn_number( $page_56 ) ) : array();
ck( 'Mark as handled from the page that drew one row is refused: the request stays open, nothing is written, and the outcome says why', array( $went_56, stored()[ $press_56 ]['state'] ?? null, is_int( $press_56 ) && req_state_of( $press_56 ) === $kept_56 ), array( array( 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests', 'request-held-more' ), 'open', true ) );
$again_56 = is_int( $press_56 ) ? req_drawn( 1, $press_56, 'administrator' ) : '';
ck( 'drawn again, the page draws all three rows and posts three', array( substr_count( $again_56, 'data-label="Line"' ), req_drawn_number( $again_56 ) ), array( 3, '3' ) );
$closed_56 = is_int( $press_56 ) ? req_press( $press_56, 'done', req_drawn_number( $again_56 ) ) : array();
ck( 'pressed from that page it closes, keeping three, and a tick after it raises nothing', array( $closed_56[1] ?? null, stored()[ $press_56 ]['state'] ?? null, is_int( $press_56 ) ? get_post_meta( $press_56, '_wpcpm_req_seen', true ) : null, req_refusal( req_ask( 'raise_held', $SCH, 56, 3, 7 ) )[0] ?? null ), array( 'request-done', 'done', 3, 'wpcpm_request_open' ) );

// Decline is held to the same, and a press that names no number, a word, or more rows than the list has, is read as
// one that drew none.
req_list( 57, array( req_row( 2, 'held' ), req_row( 3, 'failed' ) ) );
$press_57 = req_ask( 'raise_held', $SCH, 57, 2, 7 );
$refused_57 = array();
foreach ( array( 'declined one' => array( 'declined', '1' ), 'none posted' => array( 'done', null ), 'a word' => array( 'done', 'all' ), 'too many' => array( 'done', '9' ) ) as $how => $press ) {
	$refused_57[ $how ] = is_int( $press_57 ) ? req_press( $press_57, $press[0], $press[1] )[1] : null;
}
ck( 'Decline from a page that drew fewer rows, and a press with no number, a word, or more rows than the list has, are refused alike', array( $refused_57, stored()[ $press_57 ]['state'] ?? null ), array( array( 'declined one' => 'request-held-more', 'none posted' => 'request-held-more', 'a word' => 'request-held-more', 'too many' => 'request-held-more' ), 'open' ) );

// A list no longer kept: its request closes as today.
req_list( 58, array( req_row( 2, 'held' ) ) );
$press_58 = req_ask( 'raise_held', $SCH, 58, 1, 7 );
unset( $GLOBALS['posts'][58], $GLOBALS['pmeta'][58] );
ck( 'the request of a list no longer kept closes as today', is_int( $press_58 ) ? req_press( $press_58, 'done', null )[1] : null, 'request-done' );

// The other kinds post nothing new, and their close writes what it wrote before.
$kinds_close = array();
foreach ( array( 'add' => 'enrCLOS0000000001', 'mentor' => 'recCLOS0000000002', 'format' => 'recCLOS0000000003' ) as $close_kind => $close_student ) {
	$close_id    = seed_open( $close_kind, $SCH, $close_student );
	$close_page  = req_drawn( 1, $close_id, 'administrator' );
	$close_rows  = count( log_for( $SCH ) );
	$close_press = req_press( $close_id, 'done', null );
	$close_keys  = array_keys( $GLOBALS['pmeta'][ $close_id ] );
	sort( $close_keys );
	$kinds_close[ $close_kind ] = array( req_drawn_number( $close_page ), $close_press[1], $close_keys, count( log_for( $SCH ) ) - $close_rows );
}
$close_expected = array( null, 'request-done', array( '_wpcpm_req_actor', '_wpcpm_req_closed_at', '_wpcpm_req_closed_ground', '_wpcpm_req_institution', '_wpcpm_req_kind', '_wpcpm_req_note', '_wpcpm_req_state', '_wpcpm_req_student' ), 1 );
ck( 'an add, a mentor and a format request post no number and close as before: the same meta, one history row', $kinds_close, array( 'add' => $close_expected, 'mentor' => $close_expected, 'format' => $close_expected ) );

// A request cut short between its writes (the list and the kind written, the state not) does not block its list.
req_list( 52, array( req_row( 2, 'held' ) ) );
$half_52 = seed_open( 'held', $SCH, '' );
update_post_meta( $half_52, '_wpcpm_req_batch', 52 );
delete_post_meta( $half_52, '_wpcpm_req_state' );
ck( 'a request written halfway, with no state, is not the list\'s request: the list\'s is raised', array( req_ask( 'held_for_batch', 52 ), is_int( req_ask( 'raise_held', $SCH, 52, 1, 7 ) ) ), array( 0, true ) );

// The number and the kind are compared again in PHP: the database's collation matches a kind in another case and a
// number with a trailing space.
req_list( 53, array( req_row( 2, 'held' ) ) );
$case_53 = seed_open( 'held', $SCH, '' );
update_post_meta( $case_53, '_wpcpm_req_kind', 'HELD' );
update_post_meta( $case_53, '_wpcpm_req_batch', 53 );
$pad_53 = seed_open( 'held', $SCH, '' );
update_post_meta( $pad_53, '_wpcpm_req_batch', '53 ' );
ck( 'a kind in another case, or a number with a trailing space, is not the list\'s request', array( req_ask( 'held_for_batch', 53 ), req_ask( 'held_for_batch', 53, true ) ), array( 0, 0 ) );

// Twenty students enrolled and one held back in one slice: the mentor requests are asked for one by one, then the
// list's; the list's is dated at its confirmation and comes first on the card's list of open requests.
req_list( 54, array( req_row( 2, 'held' ) ), 1755000000 );
$sorted_adds = array();
for ( $n = 1; $n <= 20; $n++ ) {
	$sorted_adds[] = WPCPM_Institution_Request::raise( 'add', $SCH, sprintf( 'enrSORT%010d', $n ), 7 );
}
$sorted_held = req_ask( 'raise_held', $SCH, 54, 1, 7 );
$open_now    = WPCPM_Institution_Request::open_requests( WPCPM_Institution_Request::QUEUE_MAX );
$first_add   = min( array_map( static function ( $id ) use ( $open_now ) { return (int) array_search( $id, $open_now, true ); }, $sorted_adds ) );
ck( 'the list\'s request, asked for after its twenty students\', comes before them on the card\'s list', array( false !== array_search( $sorted_held, $open_now, true ) && array_search( $sorted_held, $open_now, true ) < $first_add, count( $sorted_adds ) ), array( true, 20 ) );

// Every kind that says where a mentor is set says it of the site once the site keeps the record.
$kinds_line = array();
foreach ( array( 'add' => 'enrLINE0000000001', 'mentor' => 'recLINE0000000002', 'format' => 'recLINE0000000003' ) as $line_kind => $line_student ) {
	$line_id = seed_open( $line_kind, $SCH, $line_student );
	$line_off = req_drawn( 1, $line_id, 'administrator' );
	WPCPM_People::$site = true;
	$line_on = req_drawn( 1, $line_id, 'administrator' );
	WPCPM_People::$site = false;
	$kinds_line[ $line_kind ] = array(
		has( $line_off, 'Assigning a mentor happens in Airtable, and this site learns about it at the next students sync. Closing the row here only says the queue has dealt with it.' ),
		has( $line_on, 'A mentor is set on the student&#039;s card, on the Students view. Closing the row here only says the queue has dealt with it.' ),
		has( $line_on, 'Airtable' ),
	);
}
ck( 'each kind says today\'s line with the setting off, and the site\'s, naming no Airtable, once the site keeps the record', $kinds_line, array( 'add' => array( true, true, false ), 'mentor' => array( true, true, false ), 'format' => array( true, true, false ) ) );

// The cells are escaped; the address is as typed, its key only when none was typed; a blocked row is neither drawn
// nor counted.
req_list(
	55,
	array(
		req_row( 2, 'held', array( 'name' => '<b>Invented</b> Bold', 'email' => "o'quote@example.org", 'email_key' => "o'quote@example.org" ) ),
		req_row( 3, 'held', array( 'name' => 'Invented Typed', 'email' => 'Typed.Case@Example.org', 'email_key' => 'typed.case@example.org' ) ),
		req_row( 4, 'held', array( 'name' => 'Invented Keyed', 'email' => '', 'email_key' => 'keyed@example.org' ) ),
		req_row( 5, 'failed', array( 'name' => 'Invented Failed', 'error' => 'Refused: 3 < 4.', 'refusal' => 'wpcpm_enr_write' ) ),
		req_row( 6, 'blocked', array( 'name' => 'Invented Blocked', 'email' => 'blocked@example.org', 'email_key' => 'blocked@example.org', 'verdict' => WPCPM_Institution_Import::EXISTS_HERE ) ),
	)
);
$cells_55 = req_ask( 'raise_held', $SCH, 55, 4, 7 );
$cells_html = is_int( $cells_55 ) ? req_drawn( 1, $cells_55, 'administrator' ) : '';
$cells_facts = is_int( $cells_55 ) ? WPCPM_Institution_Request::facts( $cells_55 ) : array();
ck( 'a name\'s markup, an address\'s quote and an error\'s "<" are drawn as text', array(
	has( $cells_html, '<td class="wpcpm-ui-cell--text" role="cell" data-label="Student">&lt;b&gt;Invented&lt;/b&gt; Bold</td>' ),
	has( $cells_html, '<td class="wpcpm-ui-cell--token" role="cell" data-label="Email address">o&#039;quote@example.org</td>' ),
	has( $cells_html, '<td class="wpcpm-ui-cell--text" role="cell" data-label="Why">Refused: 3 &lt; 4. (wpcpm_enr_write)</td>' ),
	has( $cells_html, '<b>' ),
), array( true, true, true, false ) );
ck( 'the address as typed, and its key only where none was typed', array( has( $cells_html, '>Typed.Case@Example.org</td>' ), has( $cells_html, '>typed.case@example.org<' ), has( $cells_html, '>keyed@example.org</td>' ) ), array( true, false, true ) );
ck( 'a blocked row is neither drawn nor counted', array( has( $cells_html, 'Invented Blocked' ), has( $cells_html, 'blocked@example.org' ), $cells_facts['held'] ?? null, $cells_facts['failed'] ?? null ), array( false, false, 3, 1 ) );

ck( 'a padded key finds its open request, and a mentor\'s key is no student', array( WPCPM_Institution_Request::open_for( 'add', $SCH, ' enrSITE0000000001 ' ) === $add_id, req_refusal( WPCPM_Institution_Request::raise( 'add', $SCH, 'mntSITE0000000001', 7 ) )[0] ?? null ), array( true, 'wpcpm_request_student' ) );

// The list's request as the card draws it, inside the request's item, for the layout harness.
if ( is_int( $cells_55 ) ) {
	$GLOBALS['uid'] = 1;
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	WPCPM_Dashboard_Card::open( array( 'key' => 'requests', 'title' => 'Requests from institutions', 'prefix' => 'wpcpm-', 'id_on' => 'section', 'section_class' => 'wpcpm-administrator__card', 'title_id' => true ) );
	echo WPCPM_UI::item_open( 'wpcpm-request' ) . WPCPM_UI::item_header( array( 'name' => 'Invented School', 'facts' => array( 'Students not enrolled from a list', 'Opened 4 days ago' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The parts escape.
	WPCPM_Institution_Request::render_decisions( $cells_55, WPCPM_Return::DASHBOARD );
	echo '</article>';
	WPCPM_Dashboard_Card::close();
	$in_card = (string) ob_get_clean();
	WPCPM_UI::leave();
	WPCPM_UI::set_live( null );
	WPCPM_Dashboard_Card::forget();
	if ( function_exists( 'wpcpm_layout_keep' ) ) {
		wpcpm_layout_keep( 'Administrator Dashboard, Overview: a request about a list, in its item on the card', $in_card, 'administrator/overview' );
	}
}

// The add request's second line, by the mode.
$add_off = req_drawn( 1, $add_id, 'administrator' );
WPCPM_People::$site = true;
$add_on  = req_drawn( 1, $add_id, 'administrator' );
WPCPM_People::$site = false;
ck( 'an add request with the setting off says today\'s sentence; once the site keeps the record, where the mentor is set, and no Airtable', array(
	has( $add_off, 'Assigning a mentor happens in Airtable, and this site learns about it at the next students sync. Closing the row here only says the queue has dealt with it.' ),
	has( $add_on, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">A mentor is set on the student&#039;s card, on the Students view. Closing the row here only says the queue has dealt with it.</p>' ),
	has( $add_on, 'Airtable' ),
), array( true, true, false ) );

$GLOBALS['users'][7] = $was_member;
$GLOBALS['uid']      = 1;

echo "\n=== A school's import closed at once: one row per list, one press for all of it ===\n";

// The approved design of 18 Dec 2026 (close an import at once): an add request keeps its list's number; the card groups
// a school's open add requests by list, or, with no number, by school, raiser and day; one press closes the group, each
// request through `settle()` under its own lock. Readers of their own for each press and each page after it:
// `WPCPM_Flash::take()` memoizes per person and channel for the whole run, as the blocks above say.
foreach ( range( 201, 260 ) as $grp_reader ) {
	$GLOBALS['users'][ $grp_reader ] = new WP_User( $grp_reader, 'Group Manager ' . $grp_reader, 'administrator+group' . $grp_reader . '@example.test', array( 'administrator' ) );
}
$GLOBALS['manage'] = array_merge( $GLOBALS['manage'], range( 201, 260 ) );

$GRP       = 'recGRP00000000001';
$GRP_OTHER = 'recGRP00000000002';
$GRP_KEEP  = 'recGRP00000000003';

$l61 = array();
foreach ( array( 1, 2, 3 ) as $grp_n ) {
	$l61[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLIST%010d', $grp_n ), 7, 'member', 61 );
}
ck( 'an add request raised with its list\'s number keeps the number', array_map( static function ( $id ) { return is_int( $id ) ? get_post_meta( $id, '_wpcpm_req_batch', true ) : $id; }, $l61 ), array( 61, 61, 61 ) );
$keep_none = array(
	'no number'    => WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000001', 7 ),
	'zero'         => WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000002', 7, '', 0 ),
	'below one'    => WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000003', 7, '', -4 ),
	'a word'       => WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000004', 7, '', 'sixty' ),
	'another kind' => WPCPM_Institution_Request::raise( 'mentor', $GRP_KEEP, 'recKEEP0000000005', 7, '', 61 ),
	// One past the largest whole number PHP holds: cast, it would be that largest number, another list's.
	'too large'    => WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000006', 7, '', '9223372036854775808' ),
);
ck( 'raised without one, with 0, below one, a word or digits past the largest whole number, and a request of another kind given one, keeps none', array_map( static function ( $id ) { return is_int( $id ) && ! array_key_exists( '_wpcpm_req_batch', $GLOBALS['pmeta'][ $id ] ); }, $keep_none ), array( 'no number' => true, 'zero' => true, 'below one' => true, 'a word' => true, 'another kind' => true, 'too large' => true ) );
$keep_digits = array(
	WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000007', 7, '', '61' ),
	WPCPM_Institution_Request::raise( 'add', $GRP_KEEP, 'enrKEEP0000000008', 7, '', (string) PHP_INT_MAX ),
);
ck( 'a number given as its digits keeps it, the largest whole number too', array_map( static function ( $id ) { return is_int( $id ) ? get_post_meta( $id, '_wpcpm_req_batch', true ) : $id; }, $keep_digits ), array( 61, PHP_INT_MAX ) );

// The groups: two lists of one school, and requests with no list, by raiser, day and school.
$l62        = WPCPM_Institution_Request::raise( 'add', $GRP, 'enrLIST0000000062', 7, 'member', 62 );
$day        = array(
	WPCPM_Institution_Request::raise( 'add', $GRP, 'enrDAYS0000000001', 7 ),
	WPCPM_Institution_Request::raise( 'add', $GRP, 'enrDAYS0000000002', 7 ),
);
$day_raiser = WPCPM_Institution_Request::raise( 'add', $GRP, 'enrDAYS0000000003', 2 );
$day_later  = WPCPM_Institution_Request::raise( 'add', $GRP, 'enrDAYS0000000004', 7 );
$GLOBALS['posts'][ $day_later ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', strtotime( $GLOBALS['posts'][ $day[0] ]->post_date_gmt . ' UTC' ) + DAY_IN_SECONDS );
$day_school = WPCPM_Institution_Request::raise( 'add', $GRP_OTHER, 'enrDAYS0000000005', 7 );
$day_mentor = WPCPM_Institution_Request::raise( 'mentor', $GRP, 'recDAYS0000000006', 7 );
ck( 'the requests of one list are one group, oldest first; another list is a group of its own', array( req_ask( 'group_members', $l61[2] ), req_ask( 'group_members', $l62 ) ), array( $l61, array( $l62 ) ) );
ck( 'with no list: one school, one raiser and one day are one group, never with a list\'s; another raiser, another day or another school is a group of its own', array( req_ask( 'group_members', $day[1] ), req_ask( 'group_members', $day_raiser ), req_ask( 'group_members', $day_later ), req_ask( 'group_members', $day_school ) ), array( $day, array( $day_raiser ), array( $day_later ), array( $day_school ) ) );
ck( 'a request of another kind has no group, nor a post that is no request', array( req_ask( 'group_key', $day_mentor ), req_ask( 'group_members', $day_mentor ), req_ask( 'group_members', 999999 ) ), array( '', array(), array() ) );

// Matched exactly, as the store's other lookups are: the database's collation would match these.
$grp_case = seed_open( 'ADD', $GRP, 'enrCASE0000000001' );
update_post_meta( $grp_case, '_wpcpm_req_batch', 61 );
$grp_lower = seed_open( 'add', strtolower( $GRP ), 'enrCASE0000000002' );
update_post_meta( $grp_lower, '_wpcpm_req_batch', 61 );
$grp_pad = seed_open( 'add', $GRP, 'enrCASE0000000003' );
update_post_meta( $grp_pad, '_wpcpm_req_batch', '61 ' );
ck( 'nothing joins a list the way the database would match it: a kind or a school in another case, a number with a space', req_ask( 'group_members', $l61[0] ), $l61 );

// The card reads 200 open requests; a list may hold 300 rows. Its group is the list, all of it.
$wide = array();
for ( $grp_n = 1; $grp_n <= 205; $grp_n++ ) {
	$wide[] = seed_open( 'add', $GRP_OTHER, sprintf( 'enrWIDE%010d', $grp_n ) );
	update_post_meta( end( $wide ), '_wpcpm_req_batch', 70 );
}
ck( 'a list longer than the card\'s window of 200 is one group, all of it, oldest first', array( req_ask( 'group_members', $wide[204] ) === $wide, count( (array) req_ask( 'group_members', $wide[0] ) ) ), array( true, 205 ) );

/**
 * The group's Decide area, drawn for one reader on the Administrator Dashboard's surface.
 *
 * @param int   $viewer Who reads.
 * @param int[] $ids    The group's requests as the card hands them, oldest first.
 * @return string
 */
function req_group_drawn( $viewer, array $ids ) {
	$GLOBALS['uid'] = (int) $viewer;
	WPCPM_UI::set_live( array( 'administrator' ) );
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	try {
		if ( is_callable( array( 'WPCPM_Institution_Request', 'render_group_decide' ) ) ) {
			WPCPM_Institution_Request::render_group_decide( $ids, WPCPM_Return::DASHBOARD );
		}
	} finally {
		$html = (string) ob_get_clean();
		parts_inventory_add( $html );
		layout_keep_once( 'Administrator Dashboard, Overview: a list\'s requests, closed at once', $html, 'administrator/overview' );
		WPCPM_UI::leave();
		WPCPM_UI::set_live( null );
	}
	return $html;
}
/**
 * Press Mark all as handled on a group from the dashboard, as `$from`.
 *
 * @param int        $from   Who presses.
 * @param int        $anchor The group's first request, which the nonce is keyed to.
 * @param mixed|null $ids    What the form posts as the requests it drew; null for nothing posted.
 * @param string     $note   The note.
 * @return array How the press ended, and the outcome it left.
 */
function req_press_all( $from, $anchor, $ids, $note = '' ) {
	$GLOBALS['uid'] = (int) $from;
	clear_flash( $from );
	$_POST = array(
		'request'            => (string) $anchor,
		'wpcpm_request_note' => $note,
		'wpcpm_return'       => 'dashboard',
		'wpcpm_return_to'    => 'requests',
	);
	if ( null !== $ids ) {
		$_POST['requests'] = $ids;
	}
	$went  = is_callable( array( 'WPCPM_Institution_Request', 'handle_resolve_all' ) ) ? run( 'handle_resolve_all' ) : 'no such handler';
	$_POST = array();
	return array( $went, flash_for( $from, 'institutions' ) );
}
/** Post IDs as a browser posts them. */
function req_ids( array $ids ) {
	return array_map( 'strval', $ids );
}
/** Some requests' meta and the count of a school's history rows, for "nothing was written". */
function req_group_state( array $ids, $school ) {
	$meta = array();
	foreach ( $ids as $id ) {
		$meta[ $id ] = $GLOBALS['pmeta'][ $id ] ?? array();
	}
	return serialize( array( $meta, count( WPCPM_Institution_Audit::entries_for( $school, 0 ) ) ) );
}
/** The states of some requests, in order. */
function req_states( array $ids ) {
	return array_map( static function ( $id ) { return (string) get_post_meta( $id, '_wpcpm_req_state', true ); }, $ids );
}
$grp_back = 'redirect:https://example.test/administrator-dashboard/#wpcpm-requests';

$grp_html = req_group_drawn( 201, $l61 );
$grp_x    = req_doc( $grp_html );
ck( 'an Administrator is drawn one Decide area for the group: Mark all 3 as handled, its panel holding the act in full, and no Decline', array(
	$grp_x->query( '//div[contains( concat( " ", @class, " " ), " wpcpm-ui-decide " )][@id="wpcpm-decide-reqs-' . $l61[0] . '"]' )->length,
	req_buttons( $grp_x, '//button' ),
	has( $grp_html, 'Decline' ),
), array( 1, array( 'primary: Mark all 3 as handled (hidden)', 'primary: Mark the 3 requests as handled', 'quiet: Cancel (hidden)' ), false ) );
ck( 'the group\'s press is in an orange notice, as each of its requests is', substr_count( $grp_html, 'wpcpm-ui-decide--waits' ), 1 );
ck( 'its one form posts what the handler reads: admin-post.php, the once guard, the nonce keyed to the group\'s first request, that request, every request the page drew, the way back to the card, and the one note box under its name and bound', req_posted( $grp_html ), array(
	array(
		'posts'   => 'post https://example.test/wp-admin/admin-post.php ',
		'guard'   => 'once Saving',
		'hidden'  => array_merge(
			array( '_wpnonce=nonce-wpcpm_resolve_requests_' . $l61[0], '_wp_http_referer=/administrator-dashboard/', 'action=wpcpm_resolve_requests', 'request=' . $l61[0] ),
			array_map( static function ( $id ) { return 'requests[]=' . $id; }, $l61 ),
			// The request whose line is open when the press comes back (1.123.145).
			array( 'wpcpm_return=dashboard', 'wpcpm_return_to=requests', 'wpcpm_return_item=' . $l61[0] )
		),
		'boxes'   => array( 'wpcpm_request_note maxlength=2000' ),
		'submits' => array( '=' ),
		'asks'    => '',
	),
) );
ck( 'the note box is Mark as handled\'s: its label and its hint, in a box of the group\'s own', array( has( $grp_html, 'What you did about it' ), has( $grp_html, 'For the log. It is not sent to the institution, and nobody is emailed.' ), has( $grp_html, 'id="wpcpm-request-note-all-' . $l61[0] . '"' ) ), array( true, true, true ) );

// The policy is asked of an account `current_user_can()` lets through: the capability's flag on, account 9, which acts
// for another school.
$GLOBALS['caps'] = true;
$grp_policy_html = req_group_drawn( 9, $l61 );
unset( $GLOBALS['caps'] );
ck( 'no Decide area for an account that may not manage the program, one the policy refuses, a group holding a request of another kind, requests of two groups, or one request', array(
	req_group_drawn( 7, $l61 ),
	$grp_policy_html,
	req_group_drawn( 202, array( $l61[0], $l61[1], $day_mentor ) ),
	req_group_drawn( 202, array( $l61[0], $l62 ) ),
	req_group_drawn( 202, array( $l62 ) ),
), array( '', '', '', '', '' ) );

// One press closes them all, each with its own history row.
$grp_rows   = count( WPCPM_Institution_Audit::entries_for( $GRP, 0 ) );
$grp_note   = "Added to the records.\nAll three of them.";
$grp_closed = req_press_all( 203, $l61[0], req_ids( $l61 ), $grp_note );
$grp_new    = array_slice( WPCPM_Institution_Audit::entries_for( $GRP, 0 ), 0, count( WPCPM_Institution_Audit::entries_for( $GRP, 0 ) ) - $grp_rows );
$grp_logged = array_map( static function ( $row ) { return array( $row['kind'] ?? null, (int) ( $row['data']['request'] ?? 0 ), $row['data']['state'] ?? null, $row['message'] ?? null ); }, $grp_new );
usort( $grp_logged, static function ( $a, $b ) { return $a[1] <=> $b[1]; } );
ck( 'one press as an Administrator closes every request of the list as handled, each with the one note, under the nonce keyed to the first, and comes back to the card', array(
	$grp_closed,
	array_map( static function ( $id ) { return stored()[ $id ]['state'] . ' | ' . stored()[ $id ]['note']; }, $l61 ),
	end( $GLOBALS['referer'] ),
), array( array( $grp_back, 'requests-done' ), array_fill( 0, 3, 'done | ' . $grp_note ), 'wpcpm_resolve_requests_' . $l61[0] ) );
ck( 'each request has one history row of its own: closed as handled, the note under the sentence', $grp_logged, array_map( static function ( $id ) use ( $grp_note ) { return array( 'request_resolved', $id, 'done', "An Administrator closed this request as handled.\n" . $grp_note ); }, $l61 ) );
ck( 'closed, the list\'s requests are no group, and no Decide area is drawn for them', array( req_ask( 'group_key', $l61[0] ), req_ask( 'group_members', $l61[0] ), req_group_drawn( 204, $l61 ) ), array( '', array(), '' ) );

// The stale page: a request closed since, or one added since, and nothing is closed.
$l63 = array();
foreach ( array( 1, 2, 3 ) as $grp_n ) {
	$l63[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTB%010d', $grp_n ), 7, 'member', 63 );
}
WPCPM_Institution_Request::settle( $l63[1], 'done', '', 2 );
$grp_before = req_group_state( $l63, $GRP );
$grp_stale  = req_press_all( 205, $l63[0], req_ids( $l63 ), 'Closing the rest.' );
ck( 'a request of the list closed since the page was drawn: nothing is closed, nothing written, and the card says the list changed', array( $grp_stale, req_group_state( $l63, $GRP ) === $grp_before, req_states( $l63 ) ), array( array( $grp_back, 'requests-changed' ), true, array( 'open', 'done', 'open' ) ) );
ck( 'and what was typed waits for the group\'s box', $GLOBALS['umeta'][205]['wpcpm_flash'][ WPCPM_Typed_Text::KEPT_CHANNEL . 'request-close-all:' . $l63[0] ]['typed'] ?? null, array( 'note' => 'Closing the rest.' ) );

$l64 = array();
foreach ( array( 1, 2 ) as $grp_n ) {
	$l64[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTC%010d', $grp_n ), 7, 'member', 64 );
}
$l64_drawn  = $l64;
$l64[]      = WPCPM_Institution_Request::raise( 'add', $GRP, 'enrLSTC0000000003', 7, 'member', 64 );
$grp_before = req_group_state( $l64, $GRP );
$grp_added  = req_press_all( 206, $l64[0], req_ids( $l64_drawn ) );
ck( 'a request added to the list since: nothing is closed, nothing written, and the card says the list changed', array( $grp_added, req_group_state( $l64, $GRP ) === $grp_before, req_states( $l64 ) ), array( array( $grp_back, 'requests-changed' ), true, array( 'open', 'open', 'open' ) ) );

// What the page never draws: a request of another kind, of another group, a first request that is none of them.
$l65 = array();
foreach ( array( 1, 2 ) as $grp_n ) {
	$l65[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTD%010d', $grp_n ), 7, 'member', 65 );
}
$grp_watch  = array_merge( $l65, array( $day_mentor, $l62, $day[0], $day[1] ) );
$grp_before = req_group_state( $grp_watch, $GRP );
ck( 'a request of another kind, of another list, or with no list among them, or another kind as the first: each refused as a changed list, and nothing written', array(
	req_press_all( 207, $l65[0], req_ids( array_merge( $l65, array( $day_mentor ) ) ) ),
	req_press_all( 208, $l65[0], req_ids( array_merge( $l65, array( $l62 ) ) ) ),
	req_press_all( 209, $l65[0], req_ids( array_merge( $l65, array( $day[0] ) ) ) ),
	req_press_all( 210, $day_mentor, req_ids( array( $day_mentor, $l65[0], $l65[1] ) ) ),
	req_group_state( $grp_watch, $GRP ) === $grp_before,
), array( array( $grp_back, 'requests-changed' ), array( $grp_back, 'requests-changed' ), array( $grp_back, 'requests-changed' ), array( $grp_back, 'requests-changed' ), true ) );

// Who may press: the capability, then the policy.
$GLOBALS['caps'] = true;
$grp_policy      = req_press_all( 9, $l65[0], req_ids( $l65 ) );
unset( $GLOBALS['caps'] );
ck( 'an account that may not manage the program is refused, and so is one the policy refuses; nothing written', array( req_press_all( 7, $l65[0], req_ids( $l65 ) )[0], $grp_policy[0], req_group_state( $grp_watch, $GRP ) === $grp_before ), array( 'wp_die:You do not have permission to manage the program.', 'wp_die:That record is not on your roster.', true ) );

// A posted list the page never sends.
$grp_hostile = array(
	'none posted'    => null,
	'a string'       => implode( ',', req_ids( $l65 ) ),
	'a word'         => array( (string) $l65[0], 'abc' ),
	'below one'      => array( (string) $l65[0], (string) $l65[1], '-3' ),
	'a zero'         => array( '0', (string) $l65[0], (string) $l65[1] ),
	'padded'         => array( ' ' . $l65[0], (string) $l65[1] ),
	'twice'          => array( (string) $l65[0], (string) $l65[1], (string) $l65[1] ),
	'a list inside'  => array( (string) $l65[0], array( (string) $l65[1] ) ),
	'empty'          => array(),
	'one of the two' => array( (string) $l65[0] ),
	'and another'    => array( (string) $l65[0], (string) $l65[1], (string) $l62 ),
);
$grp_answers = array();
$grp_from    = 211;
foreach ( $grp_hostile as $grp_how => $grp_posted ) {
	$grp_answers[ $grp_how ] = req_press_all( $grp_from++, $l65[0], $grp_posted )[1];
}
ck( 'a posted list that is missing, not a list, holds anything but whole numbers above zero, holds one twice, or is not the group: refused as a changed list, and nothing written', array( $grp_answers, req_group_state( $grp_watch, $GRP ) === $grp_before ), array( array_fill_keys( array_keys( $grp_hostile ), 'requests-changed' ), true ) );
ck( 'a list in another order is the same list: the page draws the group oldest first, and the store is asked again', req_press_all( 222, $l65[0], req_ids( array_reverse( $l65 ) ) )[1] ?? null, 'requests-done' );

// The note is refused as Mark as handled refuses it, and given back to the group's box.
$l67 = array();
foreach ( array( 1, 2 ) as $grp_n ) {
	$l67[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTE%010d', $grp_n ), 7, 'member', 67 );
}
$grp_long   = str_repeat( 'n', WPCPM_Institution_Request::MAX_NOTE + 1 );
$grp_before = req_group_state( $l67, $GRP );
ck( 'a note over 2000 characters, or one the cleaner would take words from, is refused in Mark as handled\'s words, and nothing written', array(
	req_press_all( 223, $l67[0], req_ids( $l67 ), $grp_long ),
	req_press_all( 224, $l67[0], req_ids( $l67 ), $lossy_close ),
	req_group_state( $l67, $GRP ) === $grp_before,
), array( array( $grp_back, 'request-done-long' ), array( $grp_back, 'request-done-loss' ), true ) );
$GLOBALS['umeta'][225]['wpcpm_flash'] = $GLOBALS['umeta'][223]['wpcpm_flash'] ?? array();
$grp_again                            = req_group_drawn( 225, $l67 );
$grp_box                              = preg_match( '#<textarea [^>]*id="wpcpm-request-note-all-' . $l67[0] . '"[^>]*>(.*?)</textarea>#s', $grp_again, $grp_m ) ? $grp_m[1] : null;
ck( 'drawn again, the group\'s box holds the typing, cut at the box\'s limit as every kept note is, in its open panel, tied to the refusal', array(
	$grp_box === "\n" . substr( $grp_long, 0, WPCPM_Institution_Request::MAX_NOTE ),
	has( $grp_again, 'data-wpcpm-open' ),
	has( $grp_again, 'aria-invalid="true"' ),
	has( $grp_again, esc_html( WPCPM_Institution_Request::messages()['request-done-long'][1] ) ),
), array( true, true, true, true ) );

// The row is drawn open where the reader has something in it: kept typing, or the list changed.
$GLOBALS['umeta'][226]['wpcpm_flash'] = $GLOBALS['umeta'][224]['wpcpm_flash'] ?? array();
$GLOBALS['umeta'][227]['wpcpm_flash'] = $GLOBALS['umeta'][206]['wpcpm_flash'] ?? array();
$grp_open                             = array();
foreach ( array( 'kept typing' => array( 226, $l67[0] ), 'the list changed' => array( 227, $l64[0] ), 'nothing' => array( 228, $l64[0] ) ) as $grp_how => $grp_read ) {
	$GLOBALS['uid']        = $grp_read[0];
	$grp_open[ $grp_how ] = req_ask( 'group_open', $grp_read[1] );
}
ck( 'the group\'s row is drawn open after a refusal that kept typing and after a changed list, and closed otherwise', $grp_open, array( 'kept typing' => true, 'the list changed' => true, 'nothing' => false ) );

// One request whose lock another press holds: the others close, that one stays open, and the card says how many.
$l66 = array();
foreach ( array( 1, 2, 3 ) as $grp_n ) {
	$l66[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTF%010d', $grp_n ), 7, 'member', 66 );
}
$grp_rows = count( WPCPM_Institution_Audit::entries_for( $GRP, 0 ) );
$GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $l66[1] ) ] = (string) ( time() + 300 );
$grp_part = req_press_all( 229, $l66[0], req_ids( $l66 ), 'Most of them.' );
unset( $GLOBALS['opts'][ WPCPM_Institution_Request::lock_name( $l66[1] ) ] );
ck( 'a request held by another press part way: the others are closed, each with its row, that one is left open, and the outcome says not every request was closed', array( $grp_part, req_states( $l66 ), count( WPCPM_Institution_Audit::entries_for( $GRP, 0 ) ) - $grp_rows ), array( array( $grp_back, 'requests-part' ), array( 'done', 'open', 'done' ), 2 ) );
$GLOBALS['umeta'][230]['wpcpm_flash'] = $GLOBALS['umeta'][229]['wpcpm_flash'] ?? array();
$GLOBALS['umeta'][231]['wpcpm_flash'] = $GLOBALS['umeta'][229]['wpcpm_flash'] ?? array();
$GLOBALS['uid']                       = 230;
$grp_said                             = req_ask( 'sentence_for', 'requests-part', WPCPM_Institution_Request::messages()['requests-part'][1] ?? '' );
$GLOBALS['uid']                       = 231;
$grp_other                            = req_ask( 'sentence_for', 'requests-done', 'As given.' );
ck( 'the card says how many of them were closed and that those still open are listed; another outcome keeps its sentence, and the count is taken with it', array( $grp_said, $grp_other, isset( $GLOBALS['umeta'][231]['wpcpm_flash']['institution_requests'] ) ), array( '2 of the 3 requests were closed as handled. The rest could not be: another Administrator closed them or was closing them at that moment. Those still open are listed: read them, then decide.', 'As given.', false ) );
ck( 'and the one left open is a row of its own again', req_ask( 'group_members', $l66[1] ), array( $l66[1] ) );
ck( 'the outcomes of one press, in their words', array_intersect_key( WPCPM_Institution_Request::messages(), array_flip( array( 'requests-done', 'requests-changed', 'requests-part' ) ) ), array(
	'requests-done'    => array( 'success', 'Those requests are closed as handled.' ),
	'requests-changed' => array( 'error', 'Nothing was closed: these requests changed since this page was drawn. The card lists them as they stand now. Read them, then decide.' ),
	'requests-part'    => array( 'error', 'Not every request was closed: another Administrator closed some of them or was closing them at that moment. Those still open are listed: read them, then decide.' ),
) );

// A press on a page gone stale is told so first, whatever its note, and the typing waits in the box the card draws next:
// the group's, under its first request now, while two or more stay open; the request's own when one does.
$l71 = array();
foreach ( array( 1, 2, 3 ) as $grp_n ) {
	$l71[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTG%010d', $grp_n ), 7, 'member', 71 );
}
WPCPM_Institution_Request::settle( $l71[0], 'done', '', 2 );
$grp_before = req_group_state( $l71, $GRP );
$grp_moved  = req_press_all( 232, $l71[0], req_ids( $l71 ), $lossy_close );
$GLOBALS['umeta'][233]['wpcpm_flash'] = $GLOBALS['umeta'][232]['wpcpm_flash'] ?? array();
$grp_moved_html                       = req_group_drawn( 233, array_slice( $l71, 1 ) );
$grp_moved_box                        = preg_match( '#<textarea [^>]*id="wpcpm-request-note-all-' . $l71[1] . '"[^>]*>(.*?)</textarea>#s', $grp_moved_html, $grp_m ) ? html_entity_decode( $grp_m[1], ENT_QUOTES ) : null;
ck( 'the first of three closed since, and a note the cleaner would take words from: the changed list is said before the note is judged, nothing is written, and the two left draw the typing in their box, open', array(
	$grp_moved,
	req_group_state( $l71, $GRP ) === $grp_before,
	req_states( $l71 ),
	$grp_moved_box === "\n" . str_replace( "\r\n", "\n", $lossy_close ),
	has( $grp_moved_html, 'data-wpcpm-open' ),
	has( $grp_moved_html, 'aria-invalid="true"' ),
), array( array( $grp_back, 'requests-changed' ), true, array( 'done', 'open', 'open' ), true, true, false ) );

$l72 = array();
foreach ( array( 1, 2 ) as $grp_n ) {
	$l72[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLSTH%010d', $grp_n ), 7, 'member', 72 );
}
WPCPM_Institution_Request::settle( $l72[0], 'done', '', 2 );
$grp_before = req_group_state( $l72, $GRP );
$grp_alone  = req_press_all( 234, $l72[0], req_ids( $l72 ), 'Please keep this note.' );
$GLOBALS['umeta'][235]['wpcpm_flash'] = $GLOBALS['umeta'][234]['wpcpm_flash'] ?? array();
$grp_alone_html                       = req_drawn( 235, $l72[1], 'administrator' );
$grp_alone_box                        = preg_match( '#<textarea [^>]*id="wpcpm-request-note-' . $l72[1] . '"[^>]*>(.*?)</textarea>#s', $grp_alone_html, $grp_m ) ? html_entity_decode( $grp_m[1], ENT_QUOTES ) : null;
ck( 'the first of two closed since, and an ordinary note: the changed list is said, nothing is written, no group is drawn, and the one left draws the typing in its own box, open', array(
	$grp_alone,
	req_group_state( $l72, $GRP ) === $grp_before,
	req_group_drawn( 236, array( $l72[1] ) ),
	$grp_alone_box === "\n" . 'Please keep this note.',
	has( $grp_alone_html, 'data-wpcpm-open' ),
), array( array( $grp_back, 'requests-changed' ), true, '', true, true ) );

// Each request's own answer from the policy is read, and one refusal stops the press before anything closes. The
// requests are one school's, so the fence is shown another school for some of them (`$GLOBALS['policy_sees']`): the
// member of that school is let through on them by the member ground, and refused on the one it is not shown.
$grp_fenced = array();
foreach ( array( 'every one let through' => 73, 'the last refused' => 74, 'the middle refused' => 75 ) as $grp_how => $grp_list ) {
	$grp_ids = array();
	foreach ( array( 1, 2, 3 ) as $grp_n ) {
		$grp_ids[] = WPCPM_Institution_Request::raise( 'add', $GRP, sprintf( 'enrLST%d%09d', $grp_list, $grp_n ), 7, 'member', $grp_list );
	}
	$grp_shown = array(
		'every one let through' => $grp_ids,
		'the last refused'      => array( $grp_ids[0], $grp_ids[1] ),
		'the middle refused'    => array( $grp_ids[0], $grp_ids[2] ),
	)[ $grp_how ];
	foreach ( $grp_shown as $grp_id ) {
		$GLOBALS['policy_sees'][ $grp_id ]['_wpcpm_req_institution'] = $B;
	}
	$grp_rows        = count( WPCPM_Institution_Audit::entries_for( $GRP, 0 ) );
	$GLOBALS['caps'] = true;
	$grp_press       = req_press_all( 9, $grp_ids[0], req_ids( $grp_ids ), 'Fenced.' );
	unset( $GLOBALS['caps'] );
	$GLOBALS['policy_sees'] = array();
	$grp_fenced[ $grp_how ] = array( $grp_press[0], req_states( $grp_ids ), count( WPCPM_Institution_Audit::entries_for( $GRP, 0 ) ) - $grp_rows );
}
ck( 'each request\'s policy answer is read: let through on all three, the member closes them; refused on the last or the middle one, the press is refused and none of the three is closed or logged', $grp_fenced, array(
	'every one let through' => array( $grp_back, array( 'done', 'done', 'done' ), 3 ),
	'the last refused'      => array( 'wp_die:That record is not on your roster.', array( 'open', 'open', 'open' ), 0 ),
	'the middle refused'    => array( 'wp_die:That record is not on your roster.', array( 'open', 'open', 'open' ), 0 ),
) );

$grp_body = method_body( $src, 'handle_resolve_all' );
ck( 'one press finds the group as it stands before it judges the note, so a stale page is said first', array(
	before( (string) $grp_body, 'self::same_requests(', 'WPCPM_Typed_Text::cleaner_loses(' ),
	before( (string) $grp_body, 'self::same_requests(', 'WPCPM_Typed_Text::box_length(' ),
), array( true, true ) );
ck( 'one press checks the capability before the nonce and the nonce before the policy, refuses on the policy\'s own answer, and closes each through settle() under the request\'s own lock', array(
	before( $grp_body, 'current_user_can', 'check_admin_referer' ),
	before( $grp_body, 'check_admin_referer', 'WPCPM_Institution_Policy::decide' ),
	(bool) preg_match( '/if \( empty\( \$decision\[\'allowed\'\] \) \) \{\s*wp_die\(/', (string) $grp_body ),
	before( $grp_body, 'self::locked(', 'self::settle(' ),
), array( true, true, true, true ) );
$GLOBALS['uid'] = 1;

// The inventory (UI shared parts, Task 17b; bin/stubs/parts-inventory.php): every old class this suite's drawings on
// the Administrator Dashboard's parts print inside the switch's root is one the inventory names, and no other.
ck( 'the inventory: the old classes printed inside the parts are exactly the ones named in bin/stubs/parts-inventory.php', parts_inventory_found(), parts_inventory_pinned( 'institution-request' ) );
echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
