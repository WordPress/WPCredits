<?php
/**
 * Does the agreement gate open only when both sources say so, and does every route to it check?
 *
 * `is_settled()` is what stands between an institution account and every student on its
 * roster, so the first half of this file pins one way it must stay closed per assertion: no
 * option, a malformed one, one at another version, one whose flag contradicts its own sides, a
 * grid row that says `Accepted` with no accepted post, an accepted post under a grid row that
 * says `Revoked`. And the one way it opens without an upload: a manager types `On file` and a
 * Drive link into the grid, the rebuild materializes a legacy post, and the two sides agree.
 *
 * The second half is the transitions that reach it, and what each one is worth pinning for:
 *
 * - **`inspect_pdf()` against real PDFs.** A `/Launch` written `/L#61unch`, and one hidden in
 *   a `FlateDecode` stream, and both at once. A scan that searched the raw bytes would pass
 *   every one of them, so the escapes are undone and the streams inflated first. The budget
 *   that stops a zip bomb is asserted as a budget, because it is also a limit on what the
 *   scan finds and the design says so out loud.
 * - **Every upload refusal names its reason, and nothing reaches the store.** Half these
 *   assertions are about a call that must not have happened: the ceiling is claimed before
 *   ten megabytes are read, and `store()` is reached only after the extension, the declared
 *   type, the magic bytes, `finfo` and the scan have all passed.
 * - **The download is never inline and never named by the uploader.** The body is read from a
 *   child process, because a successful download ends in `exit`; the headers are asserted
 *   against the source, because PHP under CLI discards them.
 * - **Accept reads live, writes once, and opens the gate on that request.** One PATCH with
 *   the five agreement cells, `Current Stage` only when the stage read precedes `Confirmed`,
 *   a terminal stage refused by name, and `is_settled()` true on the next line.
 * - **The two crons do only what they say.** Discard forgets the files of withdrawn and
 *   returned documents past the setting and nothing else, keeping every post; the digest goes
 *   out only when something is overdue, and once a day.
 * - **A return note the cleaner would take words from is refused before the lock.** Nothing is
 *   written anywhere and nobody is mailed, the note is counted as typed so one that fits its box
 *   is never refused for the cleaner's entities, and the box gets back what was typed, for that
 *   document and that manager, once.
 *
 * The other classes are stood in for at their contracts: the fence, the membership store, the
 * roster's `resolve_institution()`, the private store, the ceiling, the mailer, the audit log,
 * the Airtable client and the sync's field map. The index, the roles, the request reader, the
 * typed-text rules and the flash are the real files, with core's cleaners as 7.1.2 writes them
 * (bin/stubs/cleaners.php). Nothing else is loaded.
 *
 * Run from the plugin root:  php bin/test-institution-agreement.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MB_IN_BYTES', 1048576 );

$GLOBALS['opts']       = array();
$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['umeta']      = array();
$GLOBALS['post_types'] = array();
$GLOBALS['clock']      = 1756700000;
$GLOBALS['next_id']    = 500;

// The handler world: who is asking, what the stubs were told to answer, and a journal of
// everything that left the process. Every assertion below reads one of these.
$GLOBALS['users']       = array();
$GLOBALS['uid']         = 0;
$GLOBALS['caps']        = false;
$GLOBALS['referer']     = '';
$GLOBALS['nonces']      = array();
$GLOBALS['journal']     = array();
$GLOBALS['audit']       = array();
$GLOBALS['patched']     = array();
$GLOBALS['airtable']    = null;
$GLOBALS['live']        = array();
$GLOBALS['mail']        = array();
$GLOBALS['managers']    = array();
$GLOBALS['members']     = array();
$GLOBALS['switcher']    = '';
$GLOBALS['files']       = array();
$GLOBALS['stored']      = array();
$GLOBALS['forgotten']   = array();
$GLOBALS['store_fails'] = false;
$GLOBALS['post_fails']  = false;
$GLOBALS['claims']      = array();
$GLOBALS['decisions']   = array();
$GLOBALS['index_rows']  = array();
$GLOBALS['filetype']    = null;
$GLOBALS['settings']    = array();
$GLOBALS['countries']   = array();
$GLOBALS['queries']     = array();
$GLOBALS['lock_claims'] = 0;
$GLOBALS['lock_steal']  = 0;

class WP_Error {
	public $code = '';
	public $message = '';
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class WP_Post {
	// post_modified_gmt is declared, not left dynamic: PHP deprecates an undeclared property
	// created by assignment, and the "newest edit first" fixtures below set this one directly
	// on the stored post object.
	public $ID = 0, $post_type = '', $post_status = '', $post_author = 0, $post_title = '', $post_date = '', $post_modified_gmt = '';
	public function __construct( $id = 0, $type = '' ) { $this->ID = (int) $id; $this->post_type = (string) $type; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '';
	public function __construct( $id = 0, $name = '', $email = '' ) { $this->ID = (int) $id; $this->display_name = $name; $this->user_email = $email; }
	public function exists() { return $this->ID > 0; }
}

/**
 * The slice of `$wpdb` the class touches: one LIKE over option names.
 */
class WPCPM_Test_Wpdb {
	public $options = 'wp_options';
	private $args = array();
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { $this->args = $args; return $sql; }
	public function get_col( $sql ) {
		$like   = str_replace( array( '\\_', '\\%', '\\\\' ), array( '_', '%', '\\' ), (string) ( $this->args[0] ?? '' ) );
		$prefix = rtrim( $like, '%' );
		$out    = array();
		foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
			if ( 0 === strpos( $name, $prefix ) ) { $out[] = $name; }
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new WPCPM_Test_Wpdb();

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url_raw( $u, $p = null ) { return (string) $u; }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( $u ) : parse_url( $u, $c ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function add_action( $h, $c, $p = 10, $a = 1 ) {}
// The PDF check sets the allowed types for its one question and takes the filter off after
// (`WPCPM_Pdf_Check::named_pdf()`); this suite's map asks no allowed types, so neither keeps one.
function add_filter( $h, $c, $p = 10, $n = 1 ) { return true; }
function remove_filter( $h, $c, $p = 10 ) { return true; }
function register_post_type( $t, $a = array() ) { $GLOBALS['post_types'][ $t ] = $a; return (object) $a; }

/**
 * The options table, and, while `$GLOBALS['option_cache']` is on, this request's cache of it as WordPress keeps one:
 * a value read once is read from the cache after that, and a name read while absent is in `notoptions` until the
 * cache is told otherwise. Another request's write is a write to `$GLOBALS['opts']` that this cache never sees.
 */
function get_option( $k, $d = false ) {
	if ( ! empty( $GLOBALS['option_cache'] ) ) {
		// The options loaded at the start are asked first, as WordPress asks them, then the names known absent.
		if ( isset( $GLOBALS['ocache']['alloptions'][ $k ] ) ) { return $GLOBALS['ocache']['alloptions'][ $k ]; }
		if ( isset( $GLOBALS['ocache']['notoptions'][ $k ] ) ) { return $d; }
		if ( array_key_exists( $k, $GLOBALS['ocache']['options'] ) ) { return $GLOBALS['ocache']['options'][ $k ]; }
		if ( ! array_key_exists( $k, $GLOBALS['opts'] ) ) { $GLOBALS['ocache']['notoptions'][ $k ] = true; return $d; }
		$GLOBALS['ocache']['options'][ $k ] = $GLOBALS['opts'][ $k ];
	}
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function option_cached( $k, $v ) {
	if ( ! empty( $GLOBALS['option_cache'] ) ) {
		$GLOBALS['ocache']['options'][ $k ] = $v;
		unset( $GLOBALS['ocache']['notoptions'][ $k ] );
	}
}
// A write the database refuses (the outside review, O6): while `$GLOBALS['write_fails']` names the option, the write answers
// false and changes nothing. A write it drops without saying (the second review, F): while `$GLOBALS['write_dropped']`
// names the option, the write answers true and this request's cached copy changes, the table not.
function update_option( $k, $v, $a = null ) {
	if ( in_array( $k, (array) ( $GLOBALS['write_fails'] ?? array() ), true ) ) { return false; }
	if ( in_array( $k, (array) ( $GLOBALS['write_dropped'] ?? array() ), true ) ) { option_cached( $k, $v ); return true; }
	option_cached( $k, $v );
	// What the table hands back, while a check asks for it: an array through its serialized text, as WordPress keeps
	// one (`option_from_table`), and the same value with its keys in the opposite order at every depth
	// (`option_keys_reversed`).
	if ( ! empty( $GLOBALS['option_from_table'] ) && is_array( $v ) ) { $v = unserialize( serialize( $v ) ); }
	if ( ! empty( $GLOBALS['option_keys_reversed'] ) ) { $v = keys_reversed( $v ); }
	$GLOBALS['opts'][ $k ] = $v;
	// Another request a check plants, played once in the moment after this option is written (`after_write`).
	if ( isset( $GLOBALS['after_write'][ $k ] ) ) {
		$then = $GLOBALS['after_write'][ $k ];
		unset( $GLOBALS['after_write'][ $k ] );
		$then();
	}
	return true;
}
/** A value with its keys in the opposite order, at every depth: the same value to anything that reads it by key. */
function keys_reversed( $v ) { return is_array( $v ) ? array_map( 'keys_reversed', array_reverse( $v, true ) ) : $v; }
function wp_cache_get( $key, $group = '' ) {
	$found = 'options' === $group && in_array( $key, array( 'notoptions', 'alloptions' ), true ) && ! empty( $GLOBALS['option_cache'] ) ? ( $GLOBALS['ocache'][ $key ] ?? false ) : false;
	// Another request a check plants, played once in the moment after this list is read (`after_list_read`).
	if ( isset( $GLOBALS['after_list_read'][ $key ] ) ) {
		$then = $GLOBALS['after_list_read'][ $key ];
		unset( $GLOBALS['after_list_read'][ $key ] );
		$then();
	}
	return $found;
}
// Every write is kept in `cache_sets`, for the checks that no list is ever written back.
function wp_cache_set( $key, $value, $group = '' ) {
	$GLOBALS['cache_sets'][] = $group . ':' . $key;
	if ( 'options' === $group && in_array( $key, array( 'notoptions', 'alloptions' ), true ) ) { $GLOBALS['ocache'][ $key ] = (array) $value; }
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	if ( 'options' === $group ) { unset( $GLOBALS['ocache']['options'][ $key ] ); }
	if ( 'options' === $group && in_array( $key, array( 'notoptions', 'alloptions' ), true ) ) { unset( $GLOBALS['ocache'][ $key ] ); }
	return true;
}
function add_option( $k, $v, $x = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	// A lock somebody else takes between two claims of this process's own. It is the only way
	// to stand in for a sync that starts rebuilding a record mid-transition, because a handler
	// lets go of its lock on the line before the rebuild takes it and no assertion can reach
	// in between. `lock_steal` says which claim from now on is the one that finds it held.
	if ( 0 === strpos( (string) $k, WPCPM_Institution_Agreement::LOCK_PREFIX ) ) {
		++$GLOBALS['lock_claims'];
		if ( $GLOBALS['lock_claims'] === $GLOBALS['lock_steal'] ) {
			$GLOBALS['opts'][ $k ] = time();
			return false;
		}
	}
	$GLOBALS['opts'][ $k ] = $v; option_cached( $k, $v ); return true;
}
function delete_option( $k ) {
	// A delete the database refuses (the second review, D): while `$GLOBALS['delete_fails']` names the option, the
	// delete answers false and the row stays.
	if ( in_array( $k, (array) ( $GLOBALS['delete_fails'] ?? array() ), true ) ) { return false; }
	unset( $GLOBALS['opts'][ $k ] );
	if ( ! empty( $GLOBALS['option_cache'] ) ) { unset( $GLOBALS['ocache']['options'][ $k ] ); $GLOBALS['ocache']['notoptions'][ $k ] = true; }
	return true;
}

/**
 * Post meta that behaves like WordPress's: repeated rows, and `true` returns the first.
 *
 * The event log is a repeating key and the route detection reads it, so the harness must
 * keep rows apart rather than one value per key.
 */
function get_post_meta( $id, $key = '', $single = false ) {
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	if ( $single ) { return $rows ? $rows[0] : ''; }
	return $rows;
}
// As core's: what is written is unslashed first, at any depth.
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['pmeta'][ (int) $id ][ $key ][] = stripslashes_deep( $value ); return true; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['pmeta'][ (int) $id ][ $key ] = array( stripslashes_deep( $value ) ); return true; }
function delete_post_meta_by_key( $key ) {
	foreach ( array_keys( $GLOBALS['pmeta'] ) as $id ) {
		unset( $GLOBALS['pmeta'][ $id ][ $key ] );
	}
	return true;
}
function delete_post_meta( $id, $key ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return true; }

function wp_insert_post( $a, $error = false ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = $a['post_type'] ?? 'post';
	$post->post_status = $a['post_status'] ?? 'publish';
	$post->post_author = (int) ( $a['post_author'] ?? 0 );
	$post->post_title  = $a['post_title'] ?? '';
	$post->post_date   = gmdate( 'Y-m-d H:i:s', $GLOBALS['clock'] );
	$GLOBALS['clock'] += 60;
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }

/**
 * `get_posts()` as the class uses it: type, status, meta clauses, a direction, ids or posts.
 *
 * `EXISTS` is answered the way WordPress answers it, on the key and never on the value, and
 * `offset` is applied before the limit. Both are the discard cron's: it asks for the documents
 * that still have a file and pages through them, and a stub that ignored either clause would
 * pass a query that reads the same rows every night.
 */
function get_posts( $a = array() ) {
	$GLOBALS['queries'][] = $a;
	$out                  = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && $post->post_type !== $a['post_type'] ) { continue; }
		if ( isset( $a['post_status'] ) && 'any' !== $a['post_status'] && $post->post_status !== $a['post_status'] ) { continue; }
		if ( ! empty( $a['meta_query'] ) ) {
			foreach ( $a['meta_query'] as $clause ) {
				if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
				$rows    = get_post_meta( $post->ID, $clause['key'] );
				$compare = isset( $clause['compare'] ) ? strtoupper( (string) $clause['compare'] ) : '=';
				if ( 'EXISTS' === $compare ) {
					if ( ! $rows ) { continue 2; }
					continue;
				}
				$have = $rows ? $rows[0] : '';
				if ( 'IN' === $compare ? ! in_array( $have, (array) $clause['value'], true ) : $have !== $clause['value'] ) { continue 2; }
			}
		}
		// A bare `meta_key`, which core reads as "this key is set". The retry, run every three
		// hours with the institutions sync, asks for its marked documents that way, and a stub
		// that ignored the argument would hand it every agreement post on the site.
		if ( isset( $a['meta_key'] ) && '' === (string) get_post_meta( $post->ID, $a['meta_key'], true ) ) { continue; }
		$out[] = $post;
	}
	// The queue asks for oldest first and everything else for newest first, so the direction
	// is read from the arguments rather than fixed: a stub that always answered newest first
	// would pass a queue that hands a manager the most recent upload as the one that has
	// waited longest. `modified` is a second axis a caller can sort by, alongside `date`: the
	// state readers want the latest edit on top, which the upload date does not answer.
	$by_modified = isset( $a['orderby']['modified'] );
	$up          = $by_modified
		? 'ASC' === strtoupper( (string) $a['orderby']['modified'] )
		: ( isset( $a['orderby']['date'] ) && 'ASC' === strtoupper( (string) $a['orderby']['date'] ) );
	usort( $out, function ( $x, $y ) use ( $up, $by_modified ) {
		$by_date = $by_modified
			? ( $up ? strcmp( $x->post_modified_gmt, $y->post_modified_gmt ) : strcmp( $y->post_modified_gmt, $x->post_modified_gmt ) )
			: ( $up ? strcmp( $x->post_date, $y->post_date ) : strcmp( $y->post_date, $x->post_date ) );
		if ( 0 !== $by_date ) { return $by_date; }
		return $up ? $x->ID - $y->ID : $y->ID - $x->ID;
	} );
	if ( isset( $a['offset'] ) && (int) $a['offset'] > 0 ) {
		$out = array_slice( $out, (int) $a['offset'] );
	}
	if ( isset( $a['numberposts'] ) && (int) $a['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $a['numberposts'] );
	}
	if ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) {
		return array_map( function ( $p ) { return $p->ID; }, $out );
	}
	return $out;
}

/* ---- the handler world -------------------------------------------------- */

function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function number_format_i18n( $n ) { return (string) (int) $n; }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_unslash( $v ) { return $v; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
// Core's two cleaners and its decoder as 7.1.2 writes them, which the typed-text rules read: a
// note the cleaner would take words from is refused, and a stand-in on `strip_tags()` alone writes
// no `&lt;` and would pass every check made with it.
require_once __DIR__ . '/stubs/specialchars.php';
require_once __DIR__ . '/stubs/cleaners.php';
if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
	/** The on-file route reads its Drive link verbatim (`WPCPM_Request::posted_verbatim()`). */
	function wp_check_invalid_utf8( $s, $strip = false ) { return (string) $s; }
}
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $s ); }
function sanitize_title( $s ) { return trim( preg_replace( '/-+/', '-', preg_replace( '/[^a-z0-9]/', '-', strtolower( (string) $s ) ) ), '-' ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_login_url( $to = '' ) { return 'https://example.test/wp-login.php?redirect_to=' . rawurlencode( $to ); }
function add_query_arg( $args, $url = '' ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function nocache_headers() { $GLOBALS['journal'][] = 'nocache'; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/temp-dir.php';
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_meta( $id, $k = '', $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ( $single ? '' : array() ); }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
// Core's own, beside meta stand-ins that unslash what they are handed as core's do: the flash and
// every write of words hand them a slashed copy, and it reads back as it was given.
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_get_referer() { return '' !== $GLOBALS['referer'] ? $GLOBALS['referer'] : false; }
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { $GLOBALS['nonces'][] = $a; return true; }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect: ' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die: ' . $m ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return 'nonce-' . $action === (string) $nonce ? 1 : false; }
function wp_nonce_ays( $action ) { throw new Exception( 'wp_die: ays ' . $action ); }
// What the question page prints with (Scan release 2), for the one press this suite makes with scripts off.
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
}

/**
 * `wp_check_filetype_and_ext()` as WordPress writes it: the name, cross-checked with fileinfo.
 *
 * Faithful rather than a switch, because the point of step 7 is that a name saying `pdf` over
 * bytes that are not one is refused there. `$GLOBALS['filetype']` overrides it for the one
 * assertion that needs the check to pass on bytes chosen to fail a later step.
 *
 * @param string $file     Temporary path.
 * @param string $filename The name the browser sent.
 * @param array  $mimes    Allowed types.
 * @return array
 */
function wp_check_filetype_and_ext( $file, $filename, $mimes = null ) {
	if ( null !== $GLOBALS['filetype'] ) { return $GLOBALS['filetype']; }
	$ext  = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
	$real = '';
	if ( function_exists( 'finfo_open' ) && is_readable( $file ) ) {
		$finfo = finfo_open( FILEINFO_MIME_TYPE );
		$real  = $finfo ? (string) finfo_file( $finfo, $file ) : '';
	}
	if ( 'pdf' !== $ext || ( '' !== $real && 'application/pdf' !== $real ) ) {
		return array( 'ext' => false, 'type' => false, 'proper_filename' => false );
	}
	return array( 'ext' => 'pdf', 'type' => 'application/pdf', 'proper_filename' => false );
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		public static function is_record_id( $value ) {
			return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
// The template registry, which every email's builder fills its words from since 1.122.22.
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';

if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/**
	 * The membership store, at the two methods this class reads.
	 *
	 * `$GLOBALS['members']` is record ID to account IDs, so "every member" and "which
	 * institution is this account's" are answered from one place and cannot disagree.
	 */
	class WPCPM_Institution_Members {
		const LEVEL_REPRESENTATIVE = 'representative';
		const LEVEL_TUTOR          = 'tutor';
		/** A tutor where the fixture says so (`$GLOBALS['levels']`), a representative otherwise, as the real class reads it. */
		public static function level_of( $user = null ) {
			$id = $user instanceof WP_User ? $user->ID : (int) $user;
			return isset( $GLOBALS['levels'][ $id ] ) && 'tutor' === $GLOBALS['levels'][ $id ] ? 'tutor' : 'representative';
		}
		public static function members_of( $record_id ) {
			$out = array();
			foreach ( (array) ( $GLOBALS['members'][ (string) $record_id ] ?? array() ) as $id ) {
				if ( isset( $GLOBALS['users'][ $id ] ) ) { $out[] = $GLOBALS['users'][ $id ]; }
			}
			return $out;
		}
		public static function institution_of( $user = null ) {
			$id = $user instanceof WP_User ? $user->ID : (int) $user;
			foreach ( $GLOBALS['members'] as $record => $ids ) {
				if ( in_array( $id, (array) $ids, true ) ) { return (string) $record; }
			}
			return '';
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Roster' ) ) {
	/** Section 5.5, at its contract: a member's own institution, else a manager's switcher. */
	class WPCPM_Institution_Roster {
		public static function resolve_institution( $viewer, $can_manage ) {
			$own = WPCPM_Institution_Members::institution_of( $viewer );
			if ( '' !== $own ) { return $own; }
			return $can_manage ? (string) $GLOBALS['switcher'] : '';
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Policy' ) ) {
	/**
	 * The fence, deciding the way the real class does rather than answering a flag.
	 *
	 * A stub that said yes to everyone would pass a handler that never asked, which is the
	 * bug this module has already had once. The manager ground comes first and is
	 * unconditional; the member ground is membership of an institution the subject names,
	 * and it is gated on the agreement for every action but `ACT_AGREEMENT` itself, because
	 * a member whose agreement is outstanding is exactly who these handlers exist for.
	 */
	class WPCPM_Institution_Policy {
		const ACT_AGREEMENT  = 'agreement';
		const GROUND_MANAGER = 'manager';
		const GROUND_MEMBER  = 'member';
		const REFUSAL_CODE   = 'wpcpm_inst_unknown';
		public static function ungated() {
			return array( self::ACT_AGREEMENT );
		}
		public static function subject_institution( $record_id ) {
			return array(
				'type'            => 'institution',
				'id'              => $record_id,
				'institution_ids' => array( $record_id ),
				'evidence'        => 'index',
			);
		}
		public static function subject_post( WP_Post $post, $meta_key ) {
			return array(
				'type'            => 'agreement',
				'id'              => (int) $post->ID,
				'institution_ids' => (array) get_post_meta( (int) $post->ID, (string) $meta_key, true ),
				'evidence'        => 'cache',
			);
		}
		public static function decide( $action, array $subject, $user = null ) {
			$GLOBALS['decisions'][] = array( $action, $subject['id'] );
			$ids = array_values( array_filter( (array) ( $subject['institution_ids'] ?? array() ), array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) );

			if ( $GLOBALS['caps'] ) {
				return self::answer( true, self::GROUND_MANAGER, (string) ( $ids[0] ?? '' ) );
			}

			// A tutor holds the four view actions and no other, the agreement not among them (the real rule is
			// `bin/test-institution-policy.php`'s; this suite only asks about the agreement).
			if ( WPCPM_Institution_Members::LEVEL_TUTOR === WPCPM_Institution_Members::level_of( wp_get_current_user() ) ) {
				return self::answer( false, '', '' );
			}

			$mine = WPCPM_Institution_Members::institution_of( wp_get_current_user() );

			if ( '' !== $mine && in_array( $mine, $ids, true )
				&& ( in_array( $action, self::ungated(), true ) || WPCPM_Institution_Agreement::is_settled( $mine ) ) ) {
				return self::answer( true, self::GROUND_MEMBER, $mine );
			}

			return self::answer( false, '', '' );
		}
		public static function refusal() {
			return new WP_Error( self::REFUSAL_CODE, 'That record is not on your roster.' );
		}
		private static function answer( $allowed, $ground, $institution ) {
			return array(
				'allowed'     => (bool) $allowed,
				'ground'      => $ground,
				'institution' => $institution,
				'fields'      => $allowed ? null : array(),
				'why'         => $allowed ? '' : 'no-ground',
			);
		}
	}
}

if ( ! class_exists( 'WPCPM_Institutions_Sync' ) ) {
	/** Only the field map the writes read. Checked against the fixture below. */
	class WPCPM_Institutions_Sync {
		public static function fields() {
			return array(
				'name'             => 'Name',
				'stage'            => 'Current Stage',
				'country'          => 'Country',
				'city'             => 'City',
				'website'          => 'Website',
				'contact_person'   => 'Contact Person',
				'contact_email'    => 'Contact Email',
				'confirmed_on'     => 'Confirmed on',
				'consent'          => 'Privacy Policy Compliance',
				'agr_status'       => 'Agreement Status',
				'agr_kind'         => 'Agreement Kind',
				'agr_accepted_on'  => 'Agreement Accepted On',
				'agr_signed_on'    => 'Agreement Signed On',
				'agr_accepted_by'  => 'Agreement Accepted By',
				'agr_document'     => 'Agreement Document',
				'agr_submitted_on' => 'Agreement Submitted On',
				'agr_template'     => 'Agreement Template Version',
			);
		}
		/** The real class's test, word for word: an empty stage is inside the pipeline (1.123.102, Part B). */
		public static function is_in_pipeline( $stage, array $active ) {
			return '' === trim( $stage ) || in_array( $stage, $active, true );
		}
		/** A patch of the index asks for one more run while a tick holds the run's lock; none is held here. */
		public static function read_again_soon() {
			return false;
		}
		/** Whether a run is in flight, and the time of the last complete read: `$GLOBALS['sync_running']`, `$GLOBALS['sync_read']`. */
		public static function is_running() {
			return ! empty( $GLOBALS['sync_running'] );
		}
		public static function last_read() {
			return (int) ( $GLOBALS['sync_read'] ?? 0 );
		}
	}
}

if ( ! class_exists( 'WPCPM_Lock' ) ) {
	/**
	 * The short lock a patch of the index reads and writes under, at its two calls (Institutions off Airtable, R2).
	 *
	 * `$GLOBALS['index_lock_held']` stands for another request holding it for as long as a patch waits, so a patch
	 * refused by its lock can be asserted; every ask is counted.
	 */
	class WPCPM_Lock {
		public static function take( $name, $ttl ) {
			$GLOBALS['index_lock_asks'] = ( $GLOBALS['index_lock_asks'] ?? 0 ) + 1;
			// Another request's write in the moment this lock is asked for, played once (`$GLOBALS['on_take'][ name ]`).
			if ( isset( $GLOBALS['on_take'][ $name ] ) ) {
				$then = $GLOBALS['on_take'][ $name ];
				unset( $GLOBALS['on_take'][ $name ] );
				$then();
			}
			$held = in_array( $name, (array) ( $GLOBALS['held_locks'] ?? array() ), true )
				|| ( ! empty( $GLOBALS['index_lock_held'] ) && WPCPM_Institutions_Index::OPT_LOCK === $name );
			return $held ? '' : 'token-' . $GLOBALS['index_lock_asks'];
		}
		public static function release( $name, $token ) {
			return true;
		}
	}
}

if ( ! class_exists( 'WPCPM_Agreement_Generate' ) ) {
	/**
	 * T2's vocabulary, at the two constants the retry reads.
	 *
	 * The generate route owns the words for a template that has been produced and not yet
	 * signed, and the retry finishes T2's write as well as T3's, so it asks that class rather
	 * than spelling `Template generated` a second time.
	 */
	class WPCPM_Agreement_Generate {
		const AIRTABLE_STATUS      = 'Template generated';
		const AIRTABLE_STATUS_OPEN = array( '', 'Not started' );
	}
}

if ( ! class_exists( 'WPCPM_Settings' ) ) {
	/** The settings, from one array the assertions move. */
	class WPCPM_Settings {
		public static function get() { return $GLOBALS['settings']; }
		public static function get_value( $key, $fallback = null ) {
			return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
		}
	}
}

if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/** Both routes, journaled, so their order among the other writes can be asserted. */
	class WPCPM_Airtable {
		public function __construct( $settings = null ) {}
		public static function is_record_id( $value ) { return WPCPM_Mentors_Sync::is_record_id( $value ); }
		public function get_record( $table, $record_id ) {
			$GLOBALS['journal'][] = 'airtable-read';
			if ( $GLOBALS['live'] instanceof WP_Error ) { return $GLOBALS['live']; }
			return array( 'id' => $record_id, 'fields' => (array) $GLOBALS['live'] );
		}
		public function update_records( $table, array $records ) {
			$GLOBALS['journal'][] = 'airtable';
			$GLOBALS['patched'][] = array( $table, $records );
			// Whether a school's agreement lock was held as the request left (fix wave, D2).
			$GLOBALS['locked_requests'][] = array() !== preg_grep( '/^wpcpm_agreement_lock_/', array_keys( $GLOBALS['opts'] ) );
			if ( $GLOBALS['airtable'] instanceof WP_Error ) { return $GLOBALS['airtable']; }
			if ( is_array( $GLOBALS['airtable'] ) ) { return $GLOBALS['airtable']; }
			return array( $records[0]['id'] => true );
		}
	}
}

if ( ! class_exists( 'WPCPM_Private_Files' ) ) {
	/**
	 * The store, in memory, at its three-method contract.
	 *
	 * Every call is journaled, because half the assertions in this file are about a call
	 * that must NOT have happened: nothing reaches the private directory that has not passed
	 * every check, and the only way to see that is to watch the door.
	 */
	class WPCPM_Private_Files {
		public static function store( $bytes, $extension = 'pdf' ) {
			$GLOBALS['journal'][] = 'store';
			$GLOBALS['stored'][]  = array( 'bytes' => $bytes, 'extension' => $extension );
			if ( $GLOBALS['store_fails'] ) { return new WP_Error( 'wpcpm_private_write', 'The file could not be written.' ); }
			$path = gmdate( 'Y' ) . '/' . str_pad( (string) ( count( $GLOBALS['files'] ) + 1 ), 32, 'a', STR_PAD_LEFT ) . '.' . $extension;
			$GLOBALS['files'][ $path ] = $bytes;
			return array( 'path' => $path, 'sha256' => hash( 'sha256', $bytes ), 'size' => strlen( $bytes ) );
		}
		public static function read( $relative ) {
			return array_key_exists( $relative, $GLOBALS['files'] ) ? $GLOBALS['files'][ $relative ] : new WP_Error( 'wpcpm_private_missing', 'That file is not in the store.' );
		}
		public static function forget( $relative ) {
			$GLOBALS['journal'][]   = 'forget';
			$GLOBALS['forgotten'][] = $relative;
			unset( $GLOBALS['files'][ $relative ] );
			return true;
		}
		const OPT_KEY = 'wpcpm_private_key';
		public static function base() { return '/srv/uploads/.wpcpm-private/'; }
		public static function probe_result() { return $GLOBALS['probe'] ?? null; }
		public static function verdict( array $result ) { return ! empty( $result['blocked'] ) ? 'blocked' : 'served'; }
		public static function write_note( $name, $text ) { $GLOBALS['notes'][ $name ] = $text; return $name; }
	}
}
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $body, $headers = array() ) { $GLOBALS['wp_mail'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body ); return true; }
}

if ( ! class_exists( 'WPCPM_Ceiling' ) ) {
	/** The ceiling at its contract: the first `$limit` claims in a window pass, the rest do not. */
	class WPCPM_Ceiling {
		public static function claim( $key, $limit, $window ) {
			$GLOBALS['journal'][] = 'ceiling';
			$GLOBALS['claims'][]  = array( (string) $key, (int) $limit, (int) $window );
			$seen = 0;
			foreach ( $GLOBALS['claims'] as $claim ) {
				if ( $claim[0] === (string) $key ) { ++$seen; }
			}
			return $seen <= (int) $limit;
		}
	}
}

if ( ! class_exists( 'WPCPM_Mail' ) ) {
	/** Every send, with the built message, so "once per member" is countable. */
	class WPCPM_Mail {
		public static function send( $recipient, $context, $build ) {
			if ( ! $recipient instanceof WP_User || ! $recipient->exists() || '' === $recipient->user_email ) { return false; }
			$mail = (array) call_user_func( $build, $recipient );
			$GLOBALS['mail'][] = array(
				'to'      => $recipient->user_email,
				'context' => $context,
				'subject' => (string) ( $mail['subject'] ?? '' ),
				'body'    => (string) ( $mail['body'] ?? '' ),
				'headers' => (array) ( $mail['headers'] ?? array() ),
			);
			return true;
		}
		public static function send_to( $email, $context, $build, $locale = '' ) {
			$mail = (array) call_user_func( $build, $email );
			$GLOBALS['mail'][] = array(
				'to'      => (string) $email,
				'context' => $context,
				'subject' => (string) ( $mail['subject'] ?? '' ),
				'body'    => (string) ( $mail['body'] ?? '' ),
				'headers' => (array) ( $mail['headers'] ?? array() ),
			);
			return true;
		}
		public static function reply_to( $person ) {
			return $person instanceof WP_User && '' !== $person->user_email ? array( 'Reply-To: "' . $person->display_name . '" <' . $person->user_email . '>' ) : array();
		}
		public static function site_name() { return 'WPCredits'; }
	}
}

if ( ! class_exists( 'WPCPM_Institutions' ) ) {
	/** The flash channel and the one notification mechanism. */
	class WPCPM_Institutions {
		const FLASH = 'institutions';
		public static function notify_managers( $context, $build ) {
			$sent = 0;
			foreach ( $GLOBALS['managers'] as $manager ) {
				$sent += WPCPM_Mail::send( $manager, $context, $build ) ? 1 : 0;
			}
			return $sent;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
	/**
	 * The log, at its contract, refusals included.
	 *
	 * It validates what the real class validates, so that a row this file asserts was written
	 * is a row the real class would have kept rather than silently dropped.
	 */
	class WPCPM_Institution_Audit {
		const EVIDENCE_INDEX = 'index';
		const EVIDENCE_CACHE = 'cache';
		const EVIDENCE_LIVE  = 'live';
		const GROUND_MANAGER = 'manager';
		const GROUND_MEMBER  = 'member';
		const GROUND_SYSTEM  = 'system';
		public static function grounds() {
			return array( self::GROUND_MANAGER, self::GROUND_MEMBER, self::GROUND_SYSTEM );
		}
		public static function evidence_levels() {
			return array( self::EVIDENCE_INDEX, self::EVIDENCE_CACHE, self::EVIDENCE_LIVE );
		}
		public static function record( array $entry ) {
			if ( '' === sanitize_key( (string) ( $entry['kind'] ?? '' ) )
				|| ! WPCPM_Mentors_Sync::is_record_id( (string) ( $entry['institution'] ?? '' ) )
				|| ! in_array( (string) ( $entry['ground'] ?? '' ), self::grounds(), true )
				|| ! in_array( (string) ( $entry['evidence'] ?? '' ), self::evidence_levels(), true ) ) {
				return new WP_Error( 'wpcpm_audit', 'refused' );
			}
			$GLOBALS['journal'][] = 'audit';
			$GLOBALS['audit'][]   = $entry;
			return 900 + count( $GLOBALS['audit'] );
		}
	}
}

if ( ! class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
	/** The page the accepted mail points at, for its URL alone. */
	class WPCPM_Institutions_Dashboard {
		public static function page_url() { return 'https://example.test/institution-dashboard/'; }
	}
}

if ( ! class_exists( 'WPCPM_Countries' ) ) {
	/**
	 * The routing table, at the two methods the revoked mail reads.
	 *
	 * `routing()` answers null for an unknown country and for a known one with nobody
	 * against it, which is the contract's one check for a caller that wants to route: the
	 * revoked mail has a sentence for each of those two and the assertions read both.
	 */
	class WPCPM_Countries {
		public static function routing( $record_id ) {
			$row = $GLOBALS['countries'][ (string) $record_id ] ?? null;
			return ( null === $row || '' === trim( (string) $row['email'] ) ) ? null : $row;
		}
		public static function name_of( $record_id ) {
			$row = $GLOBALS['countries'][ (string) $record_id ] ?? null;
			return null === $row ? '' : (string) $row['name'];
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Record' ) ) {
	/** The institution's own record, at the one read the assignment makes: the answers kept for it. */
	class WPCPM_Institution_Record {
		public static function get( $record_id ) {
			return isset( $GLOBALS['kept'][ $record_id ] ) ? $GLOBALS['kept'][ $record_id ] : array();
		}
		public static function forget_cached( $record_id ) {}
		/** Overwrites the answers it is given, a blank one clearing its key, and says whether the record changed. */
		public static function set( $record_id, array $answers ) {
			$held = self::get( $record_id );
			$kept = $held;
			foreach ( $answers as $key => $value ) {
				if ( '' === trim( (string) $value ) ) {
					unset( $kept[ $key ] );
					continue;
				}
				$kept[ $key ] = $value;
			}
			if ( $kept === $held ) {
				return false;
			}
			$GLOBALS['kept'][ $record_id ] = $kept;
			$GLOBALS['record_writes'][]    = array( $record_id, $answers );
			return true;
		}
	}
}

if ( ! class_exists( 'WPCPM_Manager_Booking' ) ) {
	class WPCPM_Manager_Booking {
		public static function url_for( $user_id ) { return ''; }
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-pdf-check.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-groups.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php';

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

/**
 * Forget every option, lock and post.
 */
function reset_world() {
	$GLOBALS['kept']        = array();
	$GLOBALS['opts']        = array();
	$GLOBALS['posts']       = array();
	$GLOBALS['pmeta']       = array();
	$GLOBALS['umeta']       = array();
	$GLOBALS['users']       = array();
	$GLOBALS['uid']         = 0;
	$GLOBALS['caps']        = false;
	$GLOBALS['referer']     = '';
	$GLOBALS['nonces']      = array();
	$GLOBALS['journal']     = array();
	$GLOBALS['audit']       = array();
	$GLOBALS['patched']     = array();
	$GLOBALS['airtable']    = null;
	$GLOBALS['live']        = array();
	$GLOBALS['mail']        = array();
	$GLOBALS['managers']    = array();
	$GLOBALS['members']     = array();
	$GLOBALS['switcher']    = '';
	$GLOBALS['files']       = array();
	$GLOBALS['stored']      = array();
	$GLOBALS['forgotten']   = array();
	$GLOBALS['store_fails'] = false;
	$GLOBALS['claims']      = array();
	$GLOBALS['decisions']   = array();
	$GLOBALS['index_rows']  = array();
	$GLOBALS['countries']   = array();
	$GLOBALS['filetype']    = null;
	$GLOBALS['queries']     = array();
	$GLOBALS['lock_claims'] = 0;
	$GLOBALS['lock_steal']  = 0;
	$GLOBALS['index_lock_held']  = false;
	$GLOBALS['held_locks']       = array();
	$GLOBALS['on_take']          = array();
	$GLOBALS['option_cache']     = false;
	$GLOBALS['ocache']           = array( 'options' => array(), 'notoptions' => array() );
	$GLOBALS['index_lock_asks']  = 0;
	$GLOBALS['record_writes']    = array();
	$GLOBALS['settings']    = array(
		'institutions_table'        => 'tbl4V0FEbzRP7I2w2',
		'agreement_max_mb'          => 10,
		'agreement_uploads_per_day' => 5,
		'agreement_review_days'     => 3,
		'agreement_discard_days'    => 30,
		// The plugin's own default list (`WPCPM_Settings`), which a reinstatement asks (1.123.102, Part B).
		'institution_active_stages' => array( 'First Contact Made', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Call Scheduled', 'Agreement Sent', 'Confirmed', 'Student' ),
	);
	$_POST                  = array();
	$_GET                   = array();
	$_FILES                 = array();
}

/**
 * Stand up an agreement post the way a later phase's handler would.
 *
 * @param string $record Institutions record ID.
 * @param string $state  A STATE_* value.
 * @param string $kind   A KIND_* value.
 * @param array  $meta   Extra meta rows.
 * @return int Post ID.
 */
function seed_post( $record, $state, $kind = 'template', array $meta = array() ) {
	$id = wp_insert_post( array(
		'post_type'   => WPCPM_Institution_Agreement::POST_TYPE,
		'post_status' => WPCPM_Institution_Agreement::POST_STATUS,
		'post_author' => 7,
		'post_title'  => 'seeded',
	) );
	update_post_meta( $id, WPCPM_Institution_Agreement::META_INSTITUTION, $record );
	update_post_meta( $id, WPCPM_Institution_Agreement::META_STATE, $state );
	update_post_meta( $id, WPCPM_Institution_Agreement::META_KIND, $kind );
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	return $id;
}

/**
 * The Airtable agreement block for a record, every field present.
 *
 * @param string $status   Agreement Status.
 * @param string $document Agreement Document.
 * @param array  $more     Other fields.
 * @return array
 */
function block( $status, $document = '', array $more = array() ) {
	return array_merge( array(
		'status'           => $status,
		'kind'             => '',
		'accepted_on'      => '',
		'signed_on'        => '',
		'accepted_by'      => '',
		'document'         => $document,
		'submitted_on'     => '',
		'template_version' => '',
	), $more );
}

/**
 * Every agreement post for a record, oldest first, as `state/kind` strings.
 *
 * @param string $record Institutions record ID.
 * @return string[]
 */
function shapes_of( $record ) {
	$out = array();
	foreach ( array_reverse( WPCPM_Institution_Agreement::posts_for( $record ) ) as $post ) {
		$out[] = get_post_meta( $post->ID, WPCPM_Institution_Agreement::META_STATE, true ) . '/' . get_post_meta( $post->ID, WPCPM_Institution_Agreement::META_KIND, true );
	}
	return $out;
}


/**
 * Put one row in the pipeline index, keeping the ones already there.
 *
 * @param string $record Institutions record ID.
 * @param string $name   The institution's name, as Airtable holds it.
 * @param string $stage  Its `Current Stage`.
 */
function seed_index( $record, $name, $stage = 'Under Review' ) {
	$GLOBALS['index_rows'][ $record ] = array_merge(
		WPCPM_Institutions_Index::empty_row(),
		array(
			'record_id' => $record,
			'name'      => $name,
			'stage'     => $stage,
		)
	);
	WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
}

/**
 * Give an institution a country, and that country somebody to write to.
 *
 * Two rows, because the address the revoked mail names is read through the index row and the
 * routing table together, and a fixture that set only one of them would pass a mail that
 * named a country nobody is against.
 *
 * @param string $record  Institutions record ID.
 * @param string $country Countries record ID.
 * @param string $name    The country's name.
 * @param string $email   The contact's address, or '' for a country with nobody against it.
 */
function seed_country( $record, $country, $name = 'Costa Rica', $email = 'costa.rica@example.org' ) {
	$GLOBALS['index_rows'][ $record ]['country'] = $country;
	WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );

	$GLOBALS['countries'][ $country ] = array(
		'name'     => $name,
		'manager'  => 'recTEAMAAAAAAAAA1',
		'email'    => $email,
		'calendly' => '',
	);
}

/**
 * Assign an institution to an Administrator, the way its record keeps it (Institutions off Airtable, R1).
 *
 * @param string $record  Institutions record ID.
 * @param int    $user_id The Administrator.
 * @param string $name    Their display name.
 * @param string $email   Their address.
 */
function seed_assignee( $record, $user_id, $name = 'Ana Admin', $email = 'ana.admin@example.org' ) {
	$GLOBALS['users'][ $user_id ]  = new WP_User( $user_id, $name, $email );
	$GLOBALS['grants'][ $user_id ] = array( 'wpcpm_manage_program' );
	$GLOBALS['kept'][ $record ]    = array( 'assigned' => $user_id );
}

/**
 * Sign somebody in.
 *
 * @param int    $id         Account ID.
 * @param string $name       Display name.
 * @param string $email      Address.
 * @param bool   $can_manage Whether they hold CAP_MANAGE.
 * @return WP_User
 */
function sign_in( $id, $name, $email, $can_manage = false ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $name, $email );
	$GLOBALS['uid']          = $id;
	$GLOBALS['caps']         = $can_manage;
	return $GLOBALS['users'][ $id ];
}

/**
 * Run a handler and say how it ended: the outcome slug it flashed, or the refusal it died on.
 *
 * Every handler here ends in `wp_safe_redirect()` or `wp_die()`, both of which throw in this
 * harness, so the message is the whole answer and no assertion has to guess whether a handler
 * fell off the end.
 *
 * @param string $method The handler to call.
 * @return string
 */
function run( $method ) {
	unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] );

	// A press with the script on: its question answered yes (Scan release 2). `$GLOBALS['scripts_off']` is a press
	// without it, which the server asks on a page of its own.
	if ( empty( $GLOBALS['scripts_off'] ) ) {
		$_POST[ WPCPM_Request::CONFIRMED ] = '1';
	} else {
		unset( $_POST[ WPCPM_Request::CONFIRMED ] );
	}

	try {
		call_user_func( array( 'WPCPM_Institution_Agreement', $method ) );
	} catch ( Exception $e ) {
		if ( 0 === strpos( $e->getMessage(), 'wp_die: ' ) ) {
			return 'died: ' . substr( $e->getMessage(), 8 );
		}

		$flash = flashed();

		return '' === $flash ? $e->getMessage() : $flash;
	}

	return 'no exit';
}

/**
 * The outcome slug pending for the signed-in account, read from the meta the flash writes.
 *
 * Read from the meta rather than through `take()`, which memoizes per request and would hand
 * the second assertion in a row the first one's answer.
 *
 * @return string
 */
function flashed() {
	$pending = get_user_meta( $GLOBALS['uid'], WPCPM_Flash::META, true );

	return is_array( $pending ) && isset( $pending[ WPCPM_Institutions::FLASH ] ) ? (string) $pending[ WPCPM_Institutions::FLASH ] : '';
}

/**
 * Write a file into this run's own temporary folder, which goes when the run ends.
 *
 * Real files, because `filesize()`, `is_readable()` and `finfo_file()` are what the handler
 * asks about them and none of those can be stubbed.
 *
 * @param string $bytes What to write.
 * @return string The path.
 */
function temp_file( $bytes ) {
	$path = wpcpm_test_tempnam( 'wpcpm' );
	file_put_contents( $path, $bytes );
	return $path;
}

/**
 * Present a file to the upload handler the way PHP would.
 *
 * @param string   $path  Temporary path.
 * @param string   $name  The name the browser sent.
 * @param int|null $size  What PHP reported; null for the real one.
 * @param int      $error The upload error code.
 */
function post_file( $path, $name = 'agreement.pdf', $size = null, $error = UPLOAD_ERR_OK ) {
	$_FILES = array(
		'wpcpm_agreement_file' => array(
			'name'     => $name,
			'type'     => 'application/pdf',
			'tmp_name' => $path,
			'error'    => $error,
			'size'     => null === $size ? (int) filesize( $path ) : (int) $size,
		),
	);
}

/**
 * A minimal PDF that every check in the handler passes.
 *
 * @param string $extra Anything to append before the trailer.
 * @return string
 */
function pdf_bytes( $extra = '' ) {
	return "%PDF-1.4\n"
		. "1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
		. "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
		. "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\n"
		. $extra
		. "trailer<</Root 1 0 R/Size 4>>\n%%EOF\n";
}

/**
 * A PDF object whose stream is deflated, so the scan has to inflate it to see inside.
 *
 * @param string $inside What the stream says once inflated.
 * @return string
 */
function pdf_flate_object( $inside ) {
	$body = gzcompress( $inside );

	return "4 0 obj<</Length " . strlen( $body ) . "/Filter/FlateDecode>>stream\n" . $body . "\nendstream endobj\n";
}

/**
 * The Airtable cells one PATCH carried, from the journal.
 *
 * @param int $which Which PATCH; 0 for the first.
 * @return array
 */
function patched_cells( $which = 0 ) {
	return $GLOBALS['patched'][ $which ][1][0]['fields'] ?? array();
}

/**
 * Every message sent in this block, as `context to address`.
 *
 * @return string[]
 */
function mail_log() {
	return array_map(
		function ( $row ) {
			return $row['context'] . ' to ' . $row['to'];
		},
		$GLOBALS['mail']
	);
}

/**
 * The state of every agreement post for a record, oldest first.
 *
 * @param string $record Institutions record ID.
 * @return string[]
 */
function states_of( $record ) {
	$out = array();
	foreach ( array_reverse( WPCPM_Institution_Agreement::posts_for( $record ) ) as $post ) {
		$out[] = (string) get_post_meta( $post->ID, WPCPM_Institution_Agreement::META_STATE, true );
	}
	return $out;
}

/**
 * One method's body, by brace depth, for the assertions that read source rather than behavior.
 *
 * The response headers of a download cannot be read back at all under CLI, and the order of
 * the checks in an upload is a property of the text rather than of any one run, so both are
 * asserted against the file itself.
 *
 * @param string $source The file.
 * @param string $name   The method.
 * @return string|null
 */
function method_body( $source, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)\s*(?::\s*[^{]+)?\{/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}

	$offset = $m[0][1] + strlen( $m[0][0] );
	$depth  = 1;
	$end    = $offset;
	$length = strlen( $source );

	while ( $end < $length && $depth > 0 ) {
		if ( '{' === $source[ $end ] ) {
			++$depth;
		} elseif ( '}' === $source[ $end ] ) {
			--$depth;
		}

		++$end;
	}

	return substr( $source, $offset, $end - $offset );
}

/**
 * The world a successful download runs in, for the child process below.
 *
 * @return int The post ID being downloaded.
 */
function download_world() {
	reset_world();
	seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example' );
	sign_in( 4, 'Ola Member', 'ola@example.edu' );
	$GLOBALS['members']['recAAAAAAAAAAAAA1'] = array( 4 );
	$GLOBALS['files']['2026/deadbeef.pdf']   = "%PDF-1.4 the signed copy\n";

	$id = seed_post(
		'recAAAAAAAAAAAAA1',
		'accepted',
		'own',
		array(
			WPCPM_Institution_Agreement::META_FILE          => array(
				'path'   => '2026/deadbeef.pdf',
				'size'   => 25,
				'sha256' => str_repeat( 'b', 64 ),
			),
			WPCPM_Institution_Agreement::META_ORIGINAL_NAME => 'Umowa podpisana.pdf',
		)
	);

	$_GET = array(
		'post'     => $id,
		'_wpnonce' => 'irrelevant-here',
	);

	return $id;
}

// A successful download ends in `exit`, which no harness can catch, so the two assertions
// about what it actually sends are made by running this same file as a child and reading its
// output. The headers cannot be read back at all: PHP under CLI discards them, so they are
// asserted against the source instead, at the foot of the download block.
if ( in_array( '--download-child', (array) ( $argv ?? array() ), true ) ) {
	download_world();

	// The same request from a program manager, who is on no institution's roster and reaches
	// the document through the fence's manager ground instead. In a child for the same reason:
	// the only proof that they reach it is the bytes it sends before exiting.
	if ( in_array( '--as-manager', (array) ( $argv ?? array() ), true ) ) {
		$GLOBALS['members'] = array();
		sign_in( 1, 'Kasia Manager', 'kasia@example.org', true );
	}

	WPCPM_Institution_Agreement::handle_download();
	exit( 0 );
}

$fixture = json_decode( file_get_contents( __DIR__ . '/fixtures/institutions-table-fields.json' ), true );
$seed    = json_decode( file_get_contents( __DIR__ . '/fixtures/institutions-index-seed.json' ), true );
$drive   = 'https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUvWxYz';
$rec_a   = 'recAAAAAAAAAAAAA1';
$rec_b   = 'recBBBBBBBBBBBBB2';
$rec_c   = 'recCCCCCCCCCCCCC3';

/* ---- the constants pin the base's spelling ------------------------------ */

echo "=== The constants pin the base's spelling ===\n";

// A wrong-length ID goes down the refusal path and passes half the file by accident.
ck( 'the IDs this file types are record-shaped', array( strlen( $rec_a ), strlen( $rec_b ), strlen( $rec_c ), WPCPM_Mentors_Sync::is_record_id( $rec_a ) ), array( 17, 17, 17, true ) );

$stages = array_merge( WPCPM_Institution_Agreement::STAGE_ORDER, WPCPM_Institution_Agreement::TERMINAL_STAGES );
sort( $stages, SORT_STRING );
$choices = $fixture['choices']['Current Stage'];
sort( $choices, SORT_STRING );

ck( 'STAGE_ORDER plus TERMINAL_STAGES is exactly the Current Stage choice list', $stages, $choices );
$order = WPCPM_Institution_Agreement::STAGE_ORDER;
ck( 'STAGE_ORDER ends in Student, which no write touches', end( $order ), 'Student' );
ck( 'every AIRTABLE_SETTLED value is an Agreement Status choice',
    array_values( array_diff( WPCPM_Institution_Agreement::AIRTABLE_SETTLED, $fixture['choices']['Agreement Status'] ) ), array() );
ck( 'AIRTABLE_ON_FILE is one of the settled values', in_array( WPCPM_Institution_Agreement::AIRTABLE_ON_FILE, WPCPM_Institution_Agreement::AIRTABLE_SETTLED, true ), true );
ck( 'Revoked and Awaiting review, which the assertions below type, are choices',
    array_values( array_diff( array( 'Revoked', 'Awaiting review' ), $fixture['choices']['Agreement Status'] ) ), array() );
ck( 'the option prefix and the lock prefix', array( WPCPM_Institution_Agreement::OPT_PREFIX, WPCPM_Institution_Agreement::LOCK_PREFIX ), array( 'wpcpm_agreement_', 'wpcpm_agreement_lock_' ) );
ck( 'option_name() builds from the prefix', WPCPM_Institution_Agreement::option_name( $rec_a ), 'wpcpm_agreement_' . $rec_a );
ck( 'the post type is the one section 9 names', WPCPM_Institution_Agreement::POST_TYPE, 'wpcpm_agreement' );

/* ---- the post type is invisible ----------------------------------------- */

echo "\n=== The post type is invisible ===\n";

WPCPM_Institution_Agreement::register_post_type();
$args = $GLOBALS['post_types']['wpcpm_agreement'] ?? array();

ck( 'registered', empty( $args ), false );
ck( 'not public, no UI, not in REST, not searchable',
    array( $args['public'] ?? null, $args['show_ui'] ?? null, $args['show_in_rest'] ?? null, $args['exclude_from_search'] ?? null ),
    array( false, false, false, true ) );
ck( 'a capability type nobody holds, with map_meta_cap', array( $args['capability_type'] ?? null, $args['map_meta_cap'] ?? null ), array( array( 'wpcpm_agreement', 'wpcpm_agreements' ), true ) );

/* ---- the predicate fails closed ----------------------------------------- */

echo "\n=== The predicate fails closed ===\n";

reset_world();

ck( 'no option: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );
ck( 'no option: option() is null', WPCPM_Institution_Agreement::option( $rec_a ), null );
ck( 'not a record ID: locked', WPCPM_Institution_Agreement::is_settled( 'Universidad Example' ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = 'yes';
ck( 'a string where the array should be: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array( 'settled' => true );
ck( 'an array missing the version and the sides: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$good = array(
	'v'               => 1,
	'settled'         => true,
	'site_state'      => 'accepted',
	'airtable_status' => 'Accepted',
	'kind'            => 'template',
	'agreement_id'    => 12,
	'pending_id'      => 0,
	'generated_id'    => 0,
	'accepted_at'     => '2026-08-30',
	'drive_url'       => '',
	'updated'         => 1756700000,
);

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'v' => 2 ) );
ck( 'the wrong version: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'settled' => false, 'site_state' => 'none' ) );
ck( 'settled false: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'settled' => 1 ) );
ck( 'settled as an int rather than a bool: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'airtable_status' => 'Revoked' ) );
ck( 'a flag that says settled over a Revoked grid status: locked, the row is corrupt', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'site_state' => 'submitted' ) );
ck( 'a flag that says settled over a submitted site state: locked', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = $good;
ck( 'both sides settled and the flag agreeing: open', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );
ck( 'option() hands the row back typed', WPCPM_Institution_Agreement::option( $rec_a ), $good );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'site_state' => 'on_file', 'airtable_status' => 'On file', 'kind' => 'legacy' ) );
ck( 'on file on both sides: open', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ] = array_merge( $good, array( 'site_state' => 'on_file', 'airtable_status' => 'Accepted', 'kind' => 'legacy' ) );
ck( 'on file here and Accepted there still agree on settled: open', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );

/* ---- rebuild: the two sources ------------------------------------------- */

echo "\n=== rebuild(): the two sources ===\n";

reset_world();
$post_a = seed_post( $rec_a, 'accepted', 'template', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-08-30' ) );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Accepted', '', array( 'kind' => 'Program template' ) ) );

ck( 'Accepted with an accepted template post: settled', $option['settled'], true );
ck( 'site_state accepted, kind template, the post named', array( $option['site_state'], $option['kind'], $option['agreement_id'] ), array( 'accepted', 'template', $post_a ) );
ck( 'accepted_at is the decision date', $option['accepted_at'], '2026-08-30' );
ck( 'the option is what was stored', $GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_a ], $option );
ck( 'the predicate now opens', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_' . $rec_a, $GLOBALS['opts'] ), false );
ck( 'the version is stamped', $option['v'], 1 );
ck( 'route is site', WPCPM_Institution_Agreement::summary( $rec_a )['route'], 'site' );
ck( 'nothing to reconcile', WPCPM_Institution_Agreement::discrepancies(), array() );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Accepted' ) );

ck( 'Accepted with no post: locked', $option['settled'], false );
ck( 'site_state none', $option['site_state'], 'none' );
ck( 'listed as a discrepancy naming both sides', WPCPM_Institution_Agreement::discrepancies(), array( $rec_a => array( 'site_state' => 'none', 'airtable_status' => 'Accepted' ) ) );
ck( 'no post was invented for a bare Accepted', shapes_of( $rec_a ), array() );

reset_world();
$post_b = seed_post( $rec_a, 'submitted', 'own' );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Awaiting review' ) );

ck( 'Awaiting review with a submitted post: not settled', $option['settled'], false );
ck( 'site_state submitted, pending_id the post', array( $option['site_state'], $option['pending_id'], $option['agreement_id'] ), array( 'submitted', $post_b, 0 ) );
ck( 'in review is a queue, not a discrepancy', WPCPM_Institution_Agreement::discrepancies(), array() );

reset_world();
$post_c = seed_post( $rec_a, 'accepted', 'template' );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Revoked' ) );

ck( 'Revoked in the grid over an accepted post: locked', $option['settled'], false );
ck( 'the post is untouched, the grid word is recorded', array( $option['site_state'], $option['airtable_status'] ), array( 'accepted', 'Revoked' ) );
ck( 'listed, both sides named', WPCPM_Institution_Agreement::discrepancies(), array( $rec_a => array( 'site_state' => 'accepted', 'airtable_status' => 'Revoked' ) ) );

reset_world();
seed_post( $rec_a, 'superseded', 'template' );
seed_post( $rec_a, 'revoked', 'template', array( WPCPM_Institution_Agreement::META_NOTE => 'ended' ) );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Accepted' ) );

ck( 'a site-side revoke is not undone by a stale Accepted in the grid', $option['settled'], false );
ck( 'site_state revoked', $option['site_state'], 'revoked' );

reset_world();
seed_post( $rec_a, 'returned', 'own' );
seed_post( $rec_a, 'withdrawn', 'own' );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Returned' ) );

ck( 'a withdrawn re-upload after a return leaves the return standing', $option['site_state'], 'returned' );

reset_world();
seed_post( $rec_a, 'generated', 'template' );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Template generated' ) );

ck( 'a generated post reads generated and names itself', array( $option['site_state'], $option['generated_id'] > 0 ), array( 'generated', true ) );

reset_world();
$older = seed_post( $rec_a, 'accepted', 'template', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-01-10' ) );
$newer = seed_post( $rec_a, 'submitted', 'template' );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Accepted' ) );

ck( 'a replacement in review sits beside the accepted one without unseating it',
    array( $option['settled'], $option['site_state'], $option['agreement_id'], $option['pending_id'] ), array( true, 'accepted', $older, $newer ) );

reset_world();
ck( 'a bad record ID writes nothing', WPCPM_Institution_Agreement::rebuild( 'nope', block( 'Accepted' ) ), array() );
ck( 'and stores nothing', $GLOBALS['opts'], array() );

/* ---- the grid route ----------------------------------------------------- */

echo "\n=== The grid route: On file and a Drive link ===\n";

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive, array( 'kind' => 'Legacy', 'signed_on' => '2024-03-15', 'accepted_on' => '2026-09-01' ) ) );

ck( 'settled', $option['settled'], true );
ck( 'site_state on_file, kind legacy', array( $option['site_state'], $option['kind'] ), array( 'on_file', 'legacy' ) );
ck( 'one legacy post materialised', shapes_of( $rec_a ), array( 'accepted/legacy' ) );

$legacy = get_post( $option['agreement_id'] );

ck( 'author 0', $legacy->post_author, 0 );
ck( 'private, of our type', array( $legacy->post_status, $legacy->post_type ), array( 'private', 'wpcpm_agreement' ) );
ck( 'the Drive link and the signed date from the block', array( get_post_meta( $legacy->ID, '_wpcpm_agr_drive_url', true ), get_post_meta( $legacy->ID, '_wpcpm_agr_signed_on', true ) ), array( $drive, '2024-03-15' ) );
ck( 'decided by nobody, on the date the base holds', array( get_post_meta( $legacy->ID, '_wpcpm_agr_decided_by', true ), get_post_meta( $legacy->ID, '_wpcpm_agr_decided_at', true ) ), array( 0, '2026-09-01' ) );
ck( 'one event, recorded in Airtable', array_map( function ( $e ) { return $e['event']; }, get_post_meta( $legacy->ID, '_wpcpm_agr_event' ) ), array( 'recorded in Airtable' ) );
ck( 'no file on a legacy row', get_post_meta( $legacy->ID, '_wpcpm_agr_file', true ), '' );
ck( 'the option carries the Drive link', $option['drive_url'], $drive );
ck( 'accepted_at is the base date', $option['accepted_at'], '2026-09-01' );

$summary = WPCPM_Institution_Agreement::summary( $rec_a );
ck( 'summary: on_file, legacy, route grid, the grid status', array( $summary['state'], $summary['kind'], $summary['route'], $summary['airtable_status'], $summary['agreement_id'] ), array( 'on_file', 'legacy', 'grid', 'On file', $legacy->ID ) );
ck( 'the predicate opens', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );

$again = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive, array( 'kind' => 'Legacy', 'signed_on' => '2024-03-15', 'accepted_on' => '2026-09-01' ) ) );
ck( 'a second rebuild with the same inputs creates no second post', shapes_of( $rec_a ), array( 'accepted/legacy' ) );
ck( 'and names the same post', $again['agreement_id'], $legacy->ID );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', '', array( 'kind' => 'Legacy' ) ) );
ck( 'On file with no link: locked', $option['settled'], false );
ck( 'no post created', shapes_of( $rec_a ), array() );
ck( 'listed: On file in the grid, nothing here', WPCPM_Institution_Agreement::discrepancies(), array( $rec_a => array( 'site_state' => 'none', 'airtable_status' => 'On file' ) ) );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', 'https://www.dropbox.com/s/abc/agreement.pdf' ) );
ck( 'On file with a link that is not Drive: locked, no post', array( $option['settled'], shapes_of( $rec_a ) ), array( false, array() ) );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', 'http://drive.google.com/file/d/abc' ) );
ck( 'On file with a plain http Drive link: locked, no post', array( $option['settled'], shapes_of( $rec_a ) ), array( false, array() ) );
ck( 'and the option does not carry it', $option['drive_url'], '' );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', 'https://docs.google.com/document/d/abc/edit' ) );
ck( 'docs.google.com is Drive too', array( $option['settled'], shapes_of( $rec_a ) ), array( true, array( 'accepted/legacy' ) ) );
ck( 'a legacy row with no dates is accepted today', get_post_meta( $option['agreement_id'], '_wpcpm_agr_decided_at', true ), gmdate( 'Y-m-d' ) );
ck( 'and carries an empty signed date rather than a wrong one', get_post_meta( $option['agreement_id'], '_wpcpm_agr_signed_on', true ), '' );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive, array( 'signed_on' => '15/03/2024', 'accepted_on' => '2026-02-30' ) ) );
ck( 'dates the base could not have written are dropped, not stored', array( get_post_meta( $option['agreement_id'], '_wpcpm_agr_signed_on', true ), get_post_meta( $option['agreement_id'], '_wpcpm_agr_decided_at', true ) ), array( '', gmdate( 'Y-m-d' ) ) );

reset_world();
$uploaded = seed_post( $rec_a, 'accepted', 'own' );
$option   = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive ) );
ck( 'On file over an accepted upload: settled on the upload, no legacy post beside it', array( $option['settled'], $option['agreement_id'], shapes_of( $rec_a ) ), array( true, $uploaded, array( 'accepted/own' ) ) );
ck( 'route is site: a person accepted it here', WPCPM_Institution_Agreement::summary( $rec_a )['route'], 'site' );

ck( 'is_drive_link() accepts the two hosts over https only',
    array(
    	WPCPM_Institution_Agreement::is_drive_link( $drive ),
    	WPCPM_Institution_Agreement::is_drive_link( 'https://docs.google.com/x' ),
    	WPCPM_Institution_Agreement::is_drive_link( 'https://www.drive.google.com/x' ),
    	WPCPM_Institution_Agreement::is_drive_link( 'http://drive.google.com/x' ),
    	WPCPM_Institution_Agreement::is_drive_link( 'drive.google.com/x' ),
    	WPCPM_Institution_Agreement::is_drive_link( '' ),
    	WPCPM_Institution_Agreement::is_drive_link( 'https://drive.google.com.evil.example/x' ),
    ),
    array( true, true, false, false, false, false, false ) );

/* ---- the TEST record, as Phase 1 demonstrates it ------------------------ */

echo "\n=== The TEST record's grid route ===\n";

// Found by its label rather than by its ID, so that a seed refreshed from a base where the
// TEST record has been replaced fails here rather than silently walking a record that is not
// in the fixture at all.
$test_id = '';
foreach ( $seed['institutions'] as $row ) {
	if ( isset( $row['name'] ) && 0 === strpos( (string) $row['name'], 'TEST' ) ) {
		$test_id = (string) $row['id'];
	}
}

ck( 'the seed holds exactly one record labelled TEST, and it is the one the module is built against', $test_id, 'recSEED0000000001' );
ck( 'and it is a Confirmed-stage-free record nobody will mistake for a partner', count( array_filter( $seed['institutions'], function ( $row ) { return 0 === strpos( (string) $row['name'], 'TEST' ); } ) ), 1 );

reset_world();
$first = WPCPM_Institution_Agreement::rebuild( $test_id, block( 'On file', $drive, array( 'kind' => 'Legacy', 'signed_on' => '2026-09-02' ) ) );
ck( 'typing On file and a Drive link and pressing Refresh settles it', WPCPM_Institution_Agreement::is_settled( $test_id ), true );
ck( 'by the grid route', WPCPM_Institution_Agreement::summary( $test_id )['route'], 'grid' );

$second = WPCPM_Institution_Agreement::rebuild( $test_id, block( 'Revoked', $drive, array( 'kind' => 'Legacy', 'signed_on' => '2026-09-02' ) ) );
ck( 'typing Revoked locks it on the next rebuild', WPCPM_Institution_Agreement::is_settled( $test_id ), false );
ck( 'the legacy post still stands, so the screen can say what disagrees', WPCPM_Institution_Agreement::discrepancies(), array( $test_id => array( 'site_state' => 'on_file', 'airtable_status' => 'Revoked' ) ) );
ck( 'no second post was made while locked', shapes_of( $test_id ), array( 'accepted/legacy' ) );
ck( 'the same post is named across both rebuilds', $first['agreement_id'] === $second['agreement_id'] && $second['agreement_id'] > 0, true );

$third = WPCPM_Institution_Agreement::rebuild( $test_id, block( 'On file', $drive, array( 'kind' => 'Legacy', 'signed_on' => '2026-09-02' ) ) );
ck( 'putting On file back reopens it without a new post', array( $third['settled'], shapes_of( $test_id ) ), array( true, array( 'accepted/legacy' ) ) );

/* ---- the lock ----------------------------------------------------------- */

echo "\n=== The lock ===\n";

reset_world();
$GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_a ] = time();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive ) );

ck( 'a held lock skips: nothing written', $option, array() );
ck( 'no option stored', array_key_exists( 'wpcpm_agreement_' . $rec_a, $GLOBALS['opts'] ), false );
ck( 'no post materialised', shapes_of( $rec_a ), array() );
ck( 'the lock is left to its holder', $GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_a ] > 0, true );
ck( 'the institution stays locked meanwhile', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );

delete_option( 'wpcpm_agreement_lock_' . $rec_a );
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive ) );
ck( 'once released, the same call writes', $option['settled'], true );

reset_world();
$GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_a ] = time() - WPCPM_Institution_Agreement::LOCK_TIMEOUT - 1;
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'Accepted' ) );
ck( 'a lock older than the timeout belonged to a dead request and is cleared', $option['site_state'], 'none' );
ck( 'and released again after', array_key_exists( 'wpcpm_agreement_lock_' . $rec_a, $GLOBALS['opts'] ), false );

reset_world();
$GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_a ] = time();
ck( 'a lock row is not listed as an institution', WPCPM_Institution_Agreement::discrepancies(), array() );

/* ---- several records, summary, delete_all ------------------------------- */

echo "\n=== Several records, summary() and delete_all() ===\n";

// The sync rebuilds one record at a time, so there is no method that rebuilds a list of them.
ck( 'rebuild_all() is gone: nothing called it', method_exists( 'WPCPM_Institution_Agreement', 'rebuild_all' ), false );

reset_world();
// The row a check against the Doc stored, which a site may still hold: it shares the prefix,
// and its suffix is no record ID.
$GLOBALS['opts']['wpcpm_agreement_drift'] = array( 'read' => 1 );
seed_post( $rec_b, 'accepted', 'template' );
WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive ) );
WPCPM_Institution_Agreement::rebuild( $rec_b, block( 'Accepted' ) );
WPCPM_Institution_Agreement::rebuild( $rec_c, block( 'Not started' ) );

ck( 'each row reads as its inputs say',
    array( WPCPM_Institution_Agreement::is_settled( $rec_a ), WPCPM_Institution_Agreement::is_settled( $rec_b ), WPCPM_Institution_Agreement::is_settled( $rec_c ) ),
    array( true, true, false ) );
ck( 'Not started with nothing here is a queue row, not a discrepancy', WPCPM_Institution_Agreement::discrepancies(), array() );
ck( 'a sibling option under the prefix is neither listed nor touched', $GLOBALS['opts']['wpcpm_agreement_drift'], array( 'read' => 1 ) );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_c ] = array( 'v' => 99, 'site_state' => 'accepted', 'airtable_status' => 'Accepted' );
ck( 'an unreadable row is listed with whatever it holds, because the predicate locks it', WPCPM_Institution_Agreement::discrepancies(), array( $rec_c => array( 'site_state' => 'accepted', 'airtable_status' => 'Accepted' ) ) );
ck( 'and it is locked', WPCPM_Institution_Agreement::is_settled( $rec_c ), false );

$GLOBALS['opts'][ 'wpcpm_agreement_' . $rec_c ] = 'garbage';
ck( 'a row that is not an array is listed with empty sides', WPCPM_Institution_Agreement::discrepancies(), array( $rec_c => array( 'site_state' => '', 'airtable_status' => '' ) ) );

reset_world();
$empty = WPCPM_Institution_Agreement::summary( $rec_a );
ck( 'summary with nothing at all', $empty, array(
	'state'           => 'none',
	'kind'            => '',
	'accepted_at'     => '',
	'agreement_id'    => 0,
	'pending_id'      => 0,
	'generated_id'    => 0,
	'airtable_status' => '',
	'route'           => '',
) );

$revoked = seed_post( $rec_a, 'revoked', 'template' );
ck( 'summary after a site-side revoke deleted the option still says revoked', array( WPCPM_Institution_Agreement::summary( $rec_a )['state'], WPCPM_Institution_Agreement::is_settled( $rec_a ) ), array( 'revoked', false ) );

ck( 'posts_for() is newest first', array_map( function ( $p ) { return $p->ID; }, WPCPM_Institution_Agreement::posts_for( $rec_a ) ), array( $revoked ) );
ck( 'posts_for() refuses a bad ID', WPCPM_Institution_Agreement::posts_for( 'x' ), array() );

// The words an Administrator reads for a summary state, in one place, so the Institutions screen's
// line and the Administrator Dashboard's Programs running cell cannot name one state two ways.
$summary_states = array(
	WPCPM_Institution_Agreement::SUMMARY_NONE,
	WPCPM_Institution_Agreement::SUMMARY_GENERATED,
	WPCPM_Institution_Agreement::SUMMARY_SUBMITTED,
	WPCPM_Institution_Agreement::SUMMARY_RETURNED,
	WPCPM_Institution_Agreement::SUMMARY_REVOKED,
	WPCPM_Institution_Agreement::SUMMARY_ACCEPTED,
	WPCPM_Institution_Agreement::SUMMARY_ON_FILE,
);
ck( 'summary_label() words each of the seven summary states', array_map( array( 'WPCPM_Institution_Agreement', 'summary_label' ), $summary_states ), array( 'Not started', 'Template generated', 'Awaiting review', 'Returned', 'Revoked', 'Accepted', 'On file' ) );
ck( 'and says a state it does not know as it is, never an empty word', array( WPCPM_Institution_Agreement::summary_label( 'mystery' ), WPCPM_Institution_Agreement::summary_label( '' ) ), array( 'mystery', '' ) );
ck( 'no label is the stored word, so a cell that prints the label never prints on_file or none', array_values( array_filter( $summary_states, static function ( $state ) { return WPCPM_Institution_Agreement::summary_label( $state ) === $state; } ) ), array() );

reset_world();
WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive ) );
WPCPM_Institution_Agreement::rebuild( $rec_b, block( 'Accepted' ) );
$GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_c ] = time();
$GLOBALS['opts']['wpcpm_settings'] = array( 'keep' => true );
WPCPM_Institution_Agreement::delete_all();

ck( 'delete_all() removes every option and lock under the prefix and every post', array( array_keys( $GLOBALS['opts'] ), $GLOBALS['posts'] ), array( array( 'wpcpm_settings' ), array() ) );

/* ---- the courtesy scan -------------------------------------------------- */

echo "\n=== inspect_pdf(): two refusals, five flags, and the two ways round a naive search ===\n";

$clean_pdf = pdf_bytes();

ck( 'a minimal PDF passes with nothing to report', WPCPM_Institution_Agreement::inspect_pdf( $clean_pdf ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );

// Scan release 2 (IDB-01): a file that needs a password is one of Apple's (bin/fixtures/pdf/make-protected-pdfs.swift);
// an /Encrypt with no dictionary behind it is protection the scan cannot read, refused as that; and one that opens
// without a password, as a signed or edit-restricted PDF does, is kept with a flag.
$encrypted_pdf = (string) file_get_contents( __DIR__ . '/fixtures/pdf/user-rc4-128.pdf' );
$scan          = WPCPM_Institution_Agreement::inspect_pdf( $encrypted_pdf );

ck( '/Encrypt that needs a password to open refuses', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-encrypted' ) );
ck( 'an /Encrypt with no dictionary to read refuses as protection the scan cannot read', WPCPM_Institution_Agreement::inspect_pdf( "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R/Encrypt 5 0 R>>\n%%EOF\n" )['reason'], 'agreement-protection-unread' );
ck( 'and a PDF protected against changes only is kept, with its flag', WPCPM_Institution_Agreement::inspect_pdf( (string) file_get_contents( __DIR__ . '/fixtures/pdf/owner-rc4-128.pdf' ) ), array( 'ok' => true, 'reason' => '', 'flags' => array( '/Encrypt' ) ) );

$launch_pdf = pdf_bytes( "5 0 obj<</Type/Action/S/Launch/F(calc.exe)>>endobj\n" );
$scan       = WPCPM_Institution_Agreement::inspect_pdf( $launch_pdf );

ck( '/Launch refuses, by name', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-launch' ) );

// The first of the two ways round a naive search: a PDF name may write any of its characters
// as `#` and two hex digits, so `/L#61unch` is `/Launch` to every reader in the world.
$escaped_pdf = pdf_bytes( "5 0 obj<</Type/Action/S/L#61unch/F(calc.exe)>>endobj\n" );
$scan        = WPCPM_Institution_Agreement::inspect_pdf( $escaped_pdf );

ck( '/L#61unch is /Launch and refuses too', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-launch' ) );
ck( 'and a raw search would have missed it', false === strpos( $escaped_pdf, '/Launch' ), true );

// The second: the whole object inside a compressed stream, where no text search reaches.
$hidden_pdf = pdf_bytes( pdf_flate_object( '<</Type/Action/S/Launch/F(calc.exe)>>' ) );
$scan       = WPCPM_Institution_Agreement::inspect_pdf( $hidden_pdf );

ck( 'a /Launch inside a FlateDecode stream refuses', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-launch' ) );
ck( 'and a raw search would have missed that too', false === strpos( $hidden_pdf, '/Launch' ), true );

$both_pdf = pdf_bytes( pdf_flate_object( '<</Type/Action/S/L#61unch/F(calc.exe)>>' ) );
$scan     = WPCPM_Institution_Agreement::inspect_pdf( $both_pdf );

ck( 'both tricks at once still refuses', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-launch' ) );

$raw_deflate = "4 0 obj<</Filter/FlateDecode>>stream\n" . gzdeflate( '<</S/Launch>>' ) . "\nendstream endobj\n";
$scan        = WPCPM_Institution_Agreement::inspect_pdf( pdf_bytes( $raw_deflate ) );

ck( 'a raw deflate stream with no zlib header is read as well', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-launch' ) );

$encrypted_stream = pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) );

ck( '/Encrypt hidden in a stream refuses as well, as protection the scan cannot read', WPCPM_Institution_Agreement::inspect_pdf( $encrypted_stream )['reason'], 'agreement-protection-unread' );

$flagged = WPCPM_Institution_Agreement::inspect_pdf( pdf_bytes( "5 0 obj<</OpenAction 6 0 R/AA 7 0 R>>endobj\n6 0 obj<</S/JavaScript/JS(app.alert\\(1\\))>>endobj\n8 0 obj<</Type/Filespec/EmbeddedFile 9 0 R>>endobj\n" ) );

ck( 'the other five are flags and never a refusal', $flagged['ok'], true );
ck( 'and every one of them is named, in the order the constant lists them', $flagged['flags'], array( '/JavaScript', '/JS', '/OpenAction', '/AA', '/EmbeddedFile' ) );
ck( 'the flag names are the ones a reviewer would search for', WPCPM_Institution_Agreement::SCAN_FLAGS, array( '/JavaScript', '/JS', '/OpenAction', '/AA', '/EmbeddedFile' ) );

$lookalikes = WPCPM_Institution_Agreement::inspect_pdf( pdf_bytes( "5 0 obj<</S/JScript/X/AArgh/Y/Launcher>>endobj\n" ) );

ck( 'a name that merely begins with a flag is not that flag', $lookalikes, array( 'ok' => true, 'reason' => '', 'flags' => array() ) );

$bomb = pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzcompress( str_repeat( 'A', 3 * 1024 * 1024 ) . '/Launch' ) . "\nendstream endobj\n" );
$scan = WPCPM_Institution_Agreement::inspect_pdf( $bomb );

// The bound, asserted as a bound. A stream that would inflate past SCAN_MAX_STREAM is not
// read at all, so what it holds is not found: that is the price of never letting a few
// hundred bytes of zlib decide how much memory this process uses, and it is exactly why the
// docblock, the panel and the reviewer's checklist all call the scan a courtesy.
ck( 'a stream that would inflate past the budget is skipped rather than read', $scan['ok'], true );
ck( 'and nothing was flagged from it', $scan['flags'], array() );
ck( 'the budget is the one the constants name', array( WPCPM_Institution_Agreement::SCAN_MAX_STREAM, WPCPM_Institution_Agreement::SCAN_MAX_TOTAL, WPCPM_Institution_Agreement::SCAN_MAX_STREAMS ), array( 2097152, 8388608, 200 ) );

ck( 'an empty file is nothing to report rather than a crash', WPCPM_Institution_Agreement::inspect_pdf( '' ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );

/* ---- the upload's refusals ---------------------------------------------- */

echo "\n=== handle_upload(): every refusal names its reason, and nothing is stored ===\n";

/**
 * A member of Universidad Example, signed in, with a good PDF on the form.
 *
 * @param string $record Institutions record ID.
 */
function upload_world( $record = 'recAAAAAAAAAAAAA1' ) {
	reset_world();
	seed_index( $record, 'Universidad Example' );
	sign_in( 4, 'Ola Member', 'ola@example.edu' );
	$GLOBALS['members'][ $record ] = array( 4, 5 );
	$GLOBALS['users'][5]           = new WP_User( 5, 'Bo Nowak', 'bo@example.edu' );
	$GLOBALS['managers']           = array( new WP_User( 1, 'Program Manager', 'pm@example.org' ) );
	$GLOBALS['referer']            = 'https://example.test/institution-dashboard/';
	$_POST                         = array(
		'wpcpm_agreement_signed' => '1',
		'wpcpm_agreement_kind'   => 'template',
	);
	post_file( temp_file( pdf_bytes() ) );
}

upload_world();
$GLOBALS['uid'] = 0;
ck( 'nobody signed in dies rather than redirecting', run( 'handle_upload' ), 'died: You need to be signed in to upload an agreement.' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
$GLOBALS['members'] = array();
ck( 'an account the fence refuses gets the one refusal', run( 'handle_upload' ), 'died: That record is not on your roster.' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

// Institutions release 1 (Review Focus 4): a tutor of the institution, with a good PDF, the declaration ticked and
// a valid form.
upload_world();
$GLOBALS['levels'] = array( 4 => 'tutor' );
$meta_before       = serialize( $GLOBALS['pmeta'] );
$posts_before      = serialize( $GLOBALS['posts'] );
ck( 'a tutor of the institution uploading an agreement gets the one refusal', run( 'handle_upload' ), 'died: That record is not on your roster.' );
ck( 'and nothing was stored: no file, no post, no meta, no mail, no audit row, nothing sent to the base', array( $GLOBALS['stored'], serialize( $GLOBALS['posts'] ) === $posts_before, serialize( $GLOBALS['pmeta'] ) === $meta_before, $GLOBALS['mail'], $GLOBALS['audit'], $GLOBALS['patched'] ), array( array(), true, true, array(), array(), array() ) );
$GLOBALS['levels'] = array();

upload_world();
$_POST['wpcpm_agreement_signed'] = '0';
ck( 'an unticked declaration refuses', run( 'handle_upload' ), 'agreement-declare' );
unset( $_POST['wpcpm_agreement_signed'] );
ck( 'and so does an absent one', run( 'handle_upload' ), 'agreement-declare' );
$_POST['wpcpm_agreement_signed'] = 'yes';
ck( 'and so does anything else', run( 'handle_upload' ), 'agreement-declare' );
ck( 'nothing reached the store on any of the three', $GLOBALS['stored'], array() );

upload_world();
$_POST['wpcpm_agreement_kind'] = 'legacy';
ck( 'the legacy kind is not one a form may declare', run( 'handle_upload' ), 'agreement-kind' );
$_POST['wpcpm_agreement_kind'] = 'whatever';
ck( 'nor is a kind nobody has heard of', run( 'handle_upload' ), 'agreement-kind' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'submitted', 'own' );
ck( 'one in review at a time', run( 'handle_upload' ), 'agreement-in-review' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
post_file( temp_file( pdf_bytes() ), 'agreement.pdf', 12 * 1024 * 1024 );
ck( 'twelve megabytes over a ten megabyte setting refuses', run( 'handle_upload' ), 'agreement-too-big' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );
ck( 'but the ceiling was claimed first, before ten megabytes would have been read', $GLOBALS['claims'], array( array( 'agreement-upload:recAAAAAAAAAAAAA1', 5, 86400 ) ) );

upload_world();
$GLOBALS['settings']['agreement_max_mb'] = 1;
post_file( temp_file( pdf_bytes( str_repeat( "% padding\n", 200000 ) ) ), 'agreement.pdf', 1000 );
ck( 'a small reported size over a large file on disk refuses on the file', run( 'handle_upload' ), 'agreement-too-big' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
post_file( temp_file( pdf_bytes() ), 'agreement.pdf', 0, UPLOAD_ERR_NO_FILE );
ck( 'no file chosen says so', run( 'handle_upload' ), 'agreement-no-file' );
$_FILES = array();
ck( 'and so does a form with no file field at all', run( 'handle_upload' ), 'agreement-no-file' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
post_file( temp_file( "MZ\x90\x00\x03\x00\x00\x00binary rubbish" ), 'agreement.pdf' );
ck( 'an executable renamed .pdf refuses', run( 'handle_upload' ), 'agreement-not-pdf' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
$GLOBALS['filetype'] = array( 'ext' => 'pdf', 'type' => 'application/pdf' );
post_file( temp_file( "MZ\x90\x00\x03\x00\x00\x00binary rubbish" ), 'agreement.pdf' );
ck( 'and if the name check were somehow passed, the first five bytes refuse it', run( 'handle_upload' ), 'agreement-not-pdf' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
post_file( temp_file( $encrypted_pdf ), 'agreement.pdf' );
ck( 'an encrypted PDF refuses', run( 'handle_upload' ), 'agreement-encrypted' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
post_file( temp_file( $both_pdf ), 'agreement.pdf' );
ck( 'a /Launch hidden in a compressed stream and spelled with an escape refuses', run( 'handle_upload' ), 'agreement-launch' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

upload_world();
$GLOBALS['store_fails'] = true;
ck( 'a store that cannot write says so rather than pretending', run( 'handle_upload' ), 'agreement-file' );
ck( 'no post was left pointing at a file that is not there', shapes_of( 'recAAAAAAAAAAAAA1' ), array() );

upload_world();
for ( $i = 0; $i < 5; $i++ ) {
	WPCPM_Ceiling::claim( 'agreement-upload:recAAAAAAAAAAAAA1', 5, DAY_IN_SECONDS );
}
ck( 'the sixth upload in a day refuses', run( 'handle_upload' ), 'agreement-busy' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );
ck( 'the ceiling was decided before the declaration, the kind or the file', $GLOBALS['journal'], array( 'ceiling', 'ceiling', 'ceiling', 'ceiling', 'ceiling', 'ceiling' ) );

upload_world();
$GLOBALS['settings']['agreement_uploads_per_day'] = 2;
WPCPM_Ceiling::claim( 'agreement-upload:recAAAAAAAAAAAAA1', 2, DAY_IN_SECONDS );
WPCPM_Ceiling::claim( 'agreement-upload:recAAAAAAAAAAAAA1', 2, DAY_IN_SECONDS );
ck( 'the setting is what the ceiling reads, not the default', run( 'handle_upload' ), 'agreement-busy' );

/* ---- a good upload ------------------------------------------------------ */

echo "\n=== handle_upload(): one document in review at a time, held by the lock ===\n";

// Two presses of Upload used to run the "in review" read and the insert through the same gap
// and file two documents. The handler now takes the institution's lock across both, so the
// second press is turned away with the same word the ceiling uses, and stores nothing.
upload_world();
$GLOBALS['opts'][ WPCPM_Institution_Agreement::lock_name( 'recAAAAAAAAAAAAA1' ) ] = time();
ck( 'an upload while the lock is held is refused as busy', run( 'handle_upload' ), 'agreement-busy' );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );
unset( $GLOBALS['opts'][ WPCPM_Institution_Agreement::lock_name( 'recAAAAAAAAAAAAA1' ) ] );

upload_world();
ck( 'with the lock free the upload goes through', run( 'handle_upload' ), 'agreement-uploaded' );
ck( 'and releases the lock behind it', isset( $GLOBALS['opts'][ WPCPM_Institution_Agreement::lock_name( 'recAAAAAAAAAAAAA1' ) ] ), false );

upload_world();
$_POST['wpcpm_agreement_signed'] = '0';
run( 'handle_upload' );
ck( 'a refusal on the way releases it too', isset( $GLOBALS['opts'][ WPCPM_Institution_Agreement::lock_name( 'recAAAAAAAAAAAAA1' ) ] ), false );

echo "\n=== handle_upload(): an institution that cannot be resolved is refused, before the nonce ===\n";

// A manager with no switcher value and no posted record resolves to '' - and the fence passes
// a manager for any subject, '' included, so the document would have been filed under an empty
// record ID where no roster and no card would ever show it. The generate route refused this
// from the start; the upload route now refuses it the same way, before anything else runs.
reset_world();
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example' );
sign_in( 1, 'Program Manager', 'pm@example.org', true );
$GLOBALS['managers'] = array( $GLOBALS['users'][1] );
$_POST               = array(
	'wpcpm_agreement_signed' => '1',
	'wpcpm_agreement_kind'   => 'own',
);
post_file( temp_file( pdf_bytes() ) );
ck( 'a manager resolving to no institution is refused', run( 'handle_upload' ), 'died: That record is not on your roster.' );
ck( 'before the nonce was even looked at', $GLOBALS['nonces'], array() );
ck( 'and nothing reached the store', $GLOBALS['stored'], array() );

echo "\n=== manifest_kept_files(): what an uninstall leaves behind is listed, not lost ===\n";

// Spec 7.11: the signed files and their key stay, the posts go, and the site owner is mailed
// one line per kept file while the posts still name them. The note beside the files is written
// only when the last probe found the directory blocked from the web.
reset_world();
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example' );
seed_index( 'recBBBBBBBBBBBBB2', 'Politechnika Example' );
$GLOBALS['opts']['admin_email'] = 'owner@example.org';
$GLOBALS['wp_mail'] = array();
$GLOBALS['notes']   = array();
$GLOBALS['probe']   = array( 'status' => 403, 'time' => 1, 'blocked' => true );
seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'own', array(
	WPCPM_Institution_Agreement::META_FILE       => array( 'path' => '2026/aaaa.pdf', 'sha256' => str_repeat( 'a', 64 ), 'size' => 10 ),
	WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-09-03',
) );
seed_post( 'recBBBBBBBBBBBBB2', 'submitted', 'template', array(
	WPCPM_Institution_Agreement::META_FILE => array( 'path' => '2026/bbbb.pdf', 'sha256' => str_repeat( 'b', 64 ), 'size' => 12 ),
) );
seed_post( 'recBBBBBBBBBBBBB2', 'generated', 'template', array() );

$done = WPCPM_Institution_Agreement::manifest_kept_files();
ck( 'two documents have files; the generated one does not count', $done['files'], 2 );
ck( 'the inventory is mailed to the site owner', array( count( $GLOBALS['wp_mail'] ), $GLOBALS['wp_mail'][0]['to'] ), array( 1, 'owner@example.org' ) );
$body = $GLOBALS['wp_mail'][0]['body'];
ck( 'one line per file, naming the institution, the record, the state, the date, the path and the hash',
	false !== strpos( $body, "Universidad Example\trecAAAAAAAAAAAAA1\taccepted\t2026-09-03\t2026/aaaa.pdf\t" . str_repeat( 'a', 64 ) )
	&& false !== strpos( $body, "Politechnika Example\trecBBBBBBBBBBBBB2\tsubmitted\t\t2026/bbbb.pdf\t" . str_repeat( 'b', 64 ) ), true );
ck( 'and it says where the files and the key are', false !== strpos( $body, '/srv/uploads/.wpcpm-private/' ) && false !== strpos( $body, 'wpcpm_private_key' ), true );
ck( 'the note is written beside the files when the directory is blocked from the web', array_keys( $GLOBALS['notes'] ), array( 'kept-agreements-' . gmdate( 'Y-m-d' ) . '.txt' ) );
ck( 'and the note is the same list', false !== strpos( reset( $GLOBALS['notes'] ), '2026/bbbb.pdf' ), true );

$GLOBALS['wp_mail'] = array();
$GLOBALS['notes']   = array();
$GLOBALS['probe']   = array( 'status' => 200, 'time' => 1, 'blocked' => false );
WPCPM_Institution_Agreement::manifest_kept_files();
ck( 'when the host serves the directory the list is mailed', count( $GLOBALS['wp_mail'] ), 1 );
ck( 'but not written where the web could read it', $GLOBALS['notes'], array() );

reset_world();
$GLOBALS['wp_mail'] = array();
ck( 'a site with no files sends nothing', array( WPCPM_Institution_Agreement::manifest_kept_files()['files'], count( $GLOBALS['wp_mail'] ) ), array( 0, 0 ) );

echo "\n=== handle_upload(): what a good one leaves behind ===\n";

upload_world();
$generated = seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04' ) );
post_file( temp_file( pdf_bytes( "5 0 obj<</OpenAction 6 0 R>>endobj\n" ) ), 'Umowa podpisana.pdf' );
$outcome = run( 'handle_upload' );

ck( 'the outcome is the one the panel prints', $outcome, 'agreement-uploaded' );
ck( 'the nonce was keyed to the institution', $GLOBALS['nonces'], array( 'wpcpm_agreement_upload_recAAAAAAAAAAAAA1' ) );
ck( 'the fence was asked about that institution', $GLOBALS['decisions'], array( array( 'agreement', 'recAAAAAAAAAAAAA1' ) ) );

$summary = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' );
$new_id  = $summary['pending_id'];

ck( 'the document is in review', array( $summary['state'], $new_id > 0 ), array( 'submitted', true ) );
ck( 'the generated template it answers is history now', states_of( 'recAAAAAAAAAAAAA1' ), array( 'superseded', 'submitted' ) );
ck( 'and its version came with it, so the reviewer can compare footers', get_post_meta( $new_id, '_wpcpm_agr_template_version', true ), '2025-11-04' );
ck( 'the generated post says why it was retired', array_map( function ( $e ) { return $e['event']; }, get_post_meta( $generated, '_wpcpm_agr_event' ) ), array( 'superseded by a newer document' ) );

$file = get_post_meta( $new_id, '_wpcpm_agr_file', true );

ck( 'the path, the checksum and the size are recorded', array( array_keys( $file ), 64 === strlen( $file['sha256'] ), $file['size'] === strlen( $GLOBALS['stored'][0]['bytes'] ) ), array( array( 'path', 'sha256', 'size' ), true, true ) );
ck( 'the store was given the plaintext and told it is a pdf', $GLOBALS['stored'][0]['extension'], 'pdf' );
ck( 'the original name is kept for display and is not the one on disk', array( get_post_meta( $new_id, '_wpcpm_agr_original_name', true ), false !== strpos( $file['path'], 'Umowa' ) ), array( 'Umowa-podpisana.pdf', false ) );
ck( 'what the scan noticed is on the record for the reviewer', get_post_meta( $new_id, '_wpcpm_agr_flags', true ), array( '/OpenAction' ) );
ck( 'the uploader is the author', get_post( $new_id )->post_author, 4 );
ck( 'private, of our type', array( get_post( $new_id )->post_status, get_post( $new_id )->post_type ), array( 'private', 'wpcpm_agreement' ) );
ck( 'one event row says what happened', array_map( function ( $e ) { return $e['event']; }, get_post_meta( $new_id, '_wpcpm_agr_event' ) ), array( 'signed copy uploaded' ) );

ck( 'one PATCH, and only one', count( $GLOBALS['patched'] ), 1 );
ck( 'it names the record', $GLOBALS['patched'][0][1][0]['id'], 'recAAAAAAAAAAAAA1' );
ck( 'and carries exactly T3\'s three cells', patched_cells(), array(
	'Agreement Submitted On' => gmdate( 'Y-m-d' ),
	'Agreement Status'       => 'Awaiting review',
	'Agreement Kind'         => 'Program template',
) );
ck( 'no pending flag, because it landed', get_post_meta( $new_id, '_wpcpm_agr_airtable_pending', true ), '' );

$option = WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' );

ck( 'the option knows both sides, and the gate stays shut', array( $option['site_state'], $option['airtable_status'], $option['settled'] ), array( 'submitted', 'Awaiting review', false ) );

// The scan noticed something, so the managers are sent the upload's email in the words that say what,
// under that email's own id since 1.122.22.
ck( 'every member was told once, and the managers once', mail_log(), array(
	'agreement-received to ola@example.edu',
	'agreement-received to bo@example.edu',
	'agreement-landed-flagged to pm@example.org',
) );
ck( 'the managers\' subject is the one the design writes out', $GLOBALS['mail'][2]['subject'], '[WPCredits] Signed agreement from Universidad Example is waiting for review' );
ck( 'and their message says the scan is a courtesy, in the same breath as what it found', array(
	false !== strpos( $GLOBALS['mail'][2]['body'], '/OpenAction' ),
	false !== strpos( $GLOBALS['mail'][2]['body'], 'a courtesy and not evidence' ),
), array( true, true ) );
ck( 'the members are told when to expect an answer and how to take it back', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'within 3 working days' ),
	// Task 25, fix round 1, B1: the sentence says what a school with no settled agreement shows its people now.
	false !== strpos( $GLOBALS['mail'][0]['body'], 'If it was the wrong file, open Agreement on your Institution Dashboard, withdraw it there and upload the right one.' ),
	false === stripos( $GLOBALS['mail'][0]['body'], 'agreement panel' ),
), array( true, true, true ) );

ck( 'one audit row, on the member ground, naming the document', array(
	count( $GLOBALS['audit'] ),
	$GLOBALS['audit'][0]['kind'],
	$GLOBALS['audit'][0]['ground'],
	$GLOBALS['audit'][0]['evidence'],
	$GLOBALS['audit'][0]['institution'],
	$GLOBALS['audit'][0]['subject'],
	$GLOBALS['audit'][0]['actor'],
), array( 1, 'agreement_upload', 'member', 'index', 'recAAAAAAAAAAAAA1', (string) $new_id, 4 ) );
ck( 'and the ceiling came before the store, which came before Airtable', array_slice( $GLOBALS['journal'], 0, 3 ), array( 'ceiling', 'store', 'airtable' ) );

// The account that uploaded it holds no name: the members are told it was "a member of your
// institution", and the Administrators that it was "a member of the institution", where they were
// given the institution's Airtable record, which they cannot read.
upload_world();
$GLOBALS['users'][4]->display_name = '';
post_file( temp_file( pdf_bytes() ) );
$outcome = run( 'handle_upload' );

ck( 'an upload by an account with no name lands', $outcome, 'agreement-uploaded' );
ck( 'the members are told it was uploaded by a member of their institution', array_map( function ( $m ) { return false !== strpos( $m['body'], 'uploaded by a member of your institution.' ); }, array_slice( $GLOBALS['mail'], 0, 2 ) ), array( true, true ) );
ck( 'and the Administrators by a member of the institution, with the institution\'s name and no record', array(
	$GLOBALS['mail'][2]['context'],
	1 === preg_match( '/^Universidad Example uploaded a signed Collaboration Agreement on \d{4}-\d{2}-\d{2} \(a member of the institution\)\./', $GLOBALS['mail'][2]['body'] ),
	false === strpos( $GLOBALS['mail'][2]['body'], 'recAAAAAAAAAAAAA1' ),
), array( 'agreement-landed', true, true ) );

/* ---- an institution's own paper, uploaded after a generate -------------- */

echo "\n=== handle_upload(): an own document inherits no template version ===\n";

// An institution that generated the program's template and then sent its lawyers' own paper
// instead. The generated row is answered either way, but the version on it belongs to a
// document nobody signed: carried onto the upload it would reach `handle_accept()`, which
// writes it into `Agreement Template Version` beside `Agreement Kind` = `Institution-specific`.

upload_world();
$answered                      = seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04' ) );
$_POST['wpcpm_agreement_kind'] = 'own';
$outcome                       = run( 'handle_upload' );
$own_id                        = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'the upload lands', array( $outcome, $own_id > 0 ), array( 'agreement-uploaded', true ) );
ck( 'the generated template it walked away from is history all the same', states_of( 'recAAAAAAAAAAAAA1' ), array( 'superseded', 'submitted' ) );
ck( 'the retired row still says why', array_map( function ( $e ) { return $e['event']; }, get_post_meta( $answered, '_wpcpm_agr_event' ) ), array( 'superseded by a newer document' ) );
ck( 'but no version came with it: an own document was cut from no template, and the retired row keeps its own', array( get_post_meta( $own_id, '_wpcpm_agr_template_version', true ), get_post_meta( $answered, '_wpcpm_agr_template_version', true ) ), array( '', '2025-11-04' ) );
ck( 'and the base is told whose paper it is', patched_cells()['Agreement Kind'], 'Institution-specific' );

/* ---- the name the school typed travels with the version ----------------- */

echo "\n=== handle_upload(): the name typed on the generated document travels with its version ===\n";

$name_key    = WPCPM_Institution_Agreement::META_NAME_ON_DOCUMENT;
$version_key = WPCPM_Institution_Agreement::META_TEMPLATE_VERSION;

upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( $version_key => '2025-11-04', $name_key => wp_slash( 'Example University Main Campus' ) ) );
run( 'handle_upload' );
$named_id = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'a template upload carries the version and the name the school typed', array( get_post_meta( $named_id, $version_key, true ), get_post_meta( $named_id, $name_key, true ) ), array( '2025-11-04', 'Example University Main Campus' ) );
ck( 'and the review facts of the uploaded post print that name', WPCPM_Institution_Agreement::review_facts( $named_id )['name_on_document'], 'Example University Main Campus' );

upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( $version_key => '2025-11-04', $name_key => wp_slash( 'Example University Main Campus' ) ) );
$_POST['wpcpm_agreement_kind'] = 'own';
run( 'handle_upload' );
$own_named_id = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'an own document carries neither the version nor the name', array( get_post_meta( $own_named_id, $version_key, true ), get_post_meta( $own_named_id, $name_key, true ) ), array( '', '' ) );

upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( $version_key => '2025-11-04', $name_key => '' ) );
run( 'handle_upload' );
$unnamed_id = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'an empty name carries the version and writes no name row', array( get_post_meta( $unnamed_id, $version_key, true ), array_key_exists( $name_key, $GLOBALS['pmeta'][ $unnamed_id ] ) ), array( '2025-11-04', false ) );

upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( $version_key => '2024-01-01', $name_key => wp_slash( 'Example University Old Name' ) ) );
seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( $version_key => '2025-11-04', $name_key => wp_slash( 'Example University Newest Name' ) ) );
run( 'handle_upload' );
$newest_id = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'with two generated posts the upload carries the newest one\'s name, the post its version comes from', array( get_post_meta( $newest_id, $version_key, true ), get_post_meta( $newest_id, $name_key, true ) ), array( '2025-11-04', 'Example University Newest Name' ) );

upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'generated', 'template', array( $version_key => '2025-11-04', $name_key => wp_slash( "Example University of O'Brien \\ Partners" ) ) );
run( 'handle_upload' );
$quoted_id = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'an apostrophe and a backslash in the name survive unchanged', get_post_meta( $quoted_id, $name_key, true ), "Example University of O'Brien \\ Partners" );

/* ---- Airtable is not allowed to fail the upload ------------------------- */

echo "\n=== handle_upload(): a base that is down does not fail an institution's upload ===\n";

upload_world();
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
$outcome             = run( 'handle_upload' );
$pending             = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'the upload still lands', array( $outcome, $pending > 0 ), array( 'agreement-uploaded', true ) );
ck( 'and is flagged for the sync to retry', get_post_meta( $pending, '_wpcpm_agr_airtable_pending', true ), 1 );
ck( 'the option does not claim the base was told', WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['airtable_status'], '' );
ck( 'the members and the managers were still told', count( $GLOBALS['mail'] ), 3 );

upload_world();
$GLOBALS['airtable'] = array();
run( 'handle_upload' );
$pending = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'];

ck( 'an empty answer is a failure too, not a success', get_post_meta( $pending, '_wpcpm_agr_airtable_pending', true ), 1 );

/* ---- T10: a replacement beside an accepted agreement -------------------- */

echo "\n=== handle_upload(): a replacement leaves the copy in force alone (T10) ===\n";

upload_world();
$standing = seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-01-10' ) );
WPCPM_Institution_Agreement::rebuild( 'recAAAAAAAAAAAAA1', array( 'status' => 'Accepted' ) );
$outcome = run( 'handle_upload' );

ck( 'the upload lands', $outcome, 'agreement-uploaded' );
ck( 'the accepted copy is untouched and still in force', array( WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['agreement_id'], WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ) ), array( $standing, true ) );
ck( 'and the base was told the date and nothing else', patched_cells(), array( 'Agreement Submitted On' => gmdate( 'Y-m-d' ) ) );

/* ---- a manager uploading on behalf -------------------------------------- */

echo "\n=== handle_upload(): a manager on behalf, and a member who cannot pretend to be one ===\n";

reset_world();
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example' );
seed_index( 'recBBBBBBBBBBBBB2', 'Politechnika Example' );
sign_in( 1, 'Program Manager', 'pm@example.org', true );
$GLOBALS['managers'] = array( $GLOBALS['users'][1] );
$_POST               = array(
	'wpcpm_agreement_signed' => '1',
	'wpcpm_agreement_kind'   => 'own',
	'wpcpm_agreement_record' => 'recBBBBBBBBBBBBB2',
);
post_file( temp_file( pdf_bytes() ) );

ck( 'a manager\'s posted record is honoured', run( 'handle_upload' ), 'agreement-uploaded' );
ck( 'and it is the one the nonce was keyed to', $GLOBALS['nonces'], array( 'wpcpm_agreement_upload_recBBBBBBBBBBBBB2' ) );
ck( 'the document sits under it', WPCPM_Institution_Agreement::summary( 'recBBBBBBBBBBBBB2' )['pending_id'] > 0, true );
ck( 'and nothing was written under the other institution', WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'], 0 );
ck( 'the row says a manager did it', $GLOBALS['audit'][0]['ground'], 'manager' );

upload_world();
$_POST['wpcpm_agreement_record'] = 'recBBBBBBBBBBBBB2';
seed_index( 'recBBBBBBBBBBBBB2', 'Politechnika Example' );
run( 'handle_upload' );

ck( 'a member posting another institution\'s record is still their own institution', $GLOBALS['nonces'], array( 'wpcpm_agreement_upload_recAAAAAAAAAAAAA1' ) );
ck( 'and the document landed under theirs', array( WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'] > 0, WPCPM_Institution_Agreement::summary( 'recBBBBBBBBBBBBB2' )['pending_id'] ), array( true, 0 ) );

/* ---- the download ------------------------------------------------------- */

echo "\n=== handle_download(): one route to the bytes, and it is never inline ===\n";

$child = array();
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --download-child', $child, $child_status );

// The body has to be read from a child process: a successful download ends in `exit`, which
// no harness can catch. What the child prints is the response body and nothing else.
ck( 'the child exited cleanly', $child_status, 0 );
ck( 'and what it sent is the decrypted file, byte for byte', implode( "\n", $child ), '%PDF-1.4 the signed copy' );

download_world();
$post_id = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['agreement_id'];

ck( 'the member of that institution reaches it', $post_id > 0, true );

// The one refusal: another institution's document. The subject is the post's own stamp, so
// there is nothing on the request for the caller to change.
download_world();
$other = WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['agreement_id'];
$GLOBALS['members'] = array( 'recBBBBBBBBBBBBB2' => array( 4 ) );

ck( 'a member of B asking for A\'s document gets the one refusal', run( 'handle_download' ), 'died: That record is not on your roster.' );

$manager_child = array();
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --download-child --as-manager', $manager_child, $manager_status );

ck( 'a program manager on no roster reaches any of them', array( $manager_status, implode( "\n", $manager_child ) ), array( 0, '%PDF-1.4 the signed copy' ) );

download_world();
$GLOBALS['members'] = array();

ck( 'and without the capability the same request is the one refusal', run( 'handle_download' ), 'died: That record is not on your roster.' );

download_world();
$_GET['post'] = 99999;

ck( 'a document this site does not hold is a 404, not a hint', run( 'handle_download' ), 'died: That document is not one this site holds.' );

download_world();
$legacy = seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'legacy', array( WPCPM_Institution_Agreement::META_DRIVE_URL => $drive ) );
$_GET['post'] = $legacy;

ck( 'a legacy row has no file, and says so the same way', run( 'handle_download' ), 'died: That document has no file on this site.' );

download_world();
unset( $GLOBALS['files']['2026/deadbeef.pdf'] );

ck( 'a row pointing at bytes that are gone does not hand over an empty file', run( 'handle_download' ), 'died: That file could not be read. Tell an Administrator.' );

$signed_out     = download_world();
$GLOBALS['uid'] = 0;

ck( 'a signed-out reader is sent to log in and back, not refused', run( 'handle_download' ), 'redirect: https://example.test/wp-login.php?redirect_to=' . rawurlencode( 'https://example.test/wp-admin/admin-post.php?action=wpcpm_agreement_download&post=' . $signed_out . '&_wpnonce=irrelevant-here' ) );

// PHP under CLI discards response headers, so the six the design lists are asserted against
// the source. They are the whole of the reviewer's protection and none of them is optional.
$body = method_body( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' ), 'handle_download' );

foreach ( array(
	"header( 'Content-Type: application/pdf' );",
	"header( 'X-Content-Type-Options: nosniff' );",
	"header( \"Content-Security-Policy: default-src 'none'; sandbox\" );",
	"header( 'Cache-Control: private, no-store' );",
	"header( 'Content-Length: ' . strlen( \$bytes ) );",
	'nocache_headers();',
) as $line ) {
	ck( 'the response carries ' . trim( $line ), false !== strpos( $body, $line ), true );
}

ck( 'the disposition is an attachment, never inline', false !== strpos( $body, "header( 'Content-Disposition: attachment; filename=\"' . self::download_name( \$post ) . '\"' );" ), true );
ck( 'and the name it offers is built from the institution and the date, never from the upload',
	array(
		false !== strpos( method_body( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' ), 'download_name' ), 'sanitize_file_name' ),
		false !== strpos( method_body( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' ), 'download_name' ), 'META_ORIGINAL_NAME' ),
	),
	array( true, false ) );

/* ---- accept ------------------------------------------------------------- */

echo "\n=== handle_accept(): one PATCH, read live, and the gate opens on this request ===\n";

/**
 * A submitted document from Universidad Example, with a manager signed in to read it.
 *
 * @param string $kind  Which kind the uploader declared.
 * @param string $stage What the base says `Current Stage` is right now.
 * @return int The submitted post's ID.
 */
function review_world( $kind = 'template', $stage = 'Under Review' ) {
	reset_world();
	seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example' );
	sign_in( 1, 'Kasia Manager', 'kasia@example.org', true );
	$GLOBALS['members']['recAAAAAAAAAAAAA1'] = array( 4, 5 );
	$GLOBALS['users'][4]                     = new WP_User( 4, 'Ola Member', 'ola@example.edu' );
	$GLOBALS['users'][5]                     = new WP_User( 5, 'Bo Nowak', 'bo@example.edu' );
	$GLOBALS['managers']                     = array( $GLOBALS['users'][1] );
	$GLOBALS['live']                         = array( 'Current Stage' => $stage );

	$id = seed_post(
		'recAAAAAAAAAAAAA1',
		'submitted',
		$kind,
		array(
			WPCPM_Institution_Agreement::META_FILE             => array(
				'path'   => '2026/deadbeef.pdf',
				'size'   => 240128,
				'sha256' => str_repeat( 'b', 64 ),
			),
			WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04',
			WPCPM_Institution_Agreement::META_NAME_ON_DOCUMENT => 'Universidad Example Sede Central',
		)
	);

	$GLOBALS['files']['2026/deadbeef.pdf'] = '%PDF-1.4 signed';
	$_POST                                 = array( 'wpcpm_agreement_post' => $id );

	WPCPM_Institution_Agreement::rebuild( 'recAAAAAAAAAAAAA1', array( 'status' => 'Awaiting review' ) );

	return $id;
}

$id = review_world();
$GLOBALS['caps'] = false;
ck( 'a member cannot accept their own agreement', run( 'handle_accept' ), 'died: You do not have permission to manage the program.' );
ck( 'and nothing was written', $GLOBALS['patched'], array() );

$id = review_world( 'template', 'Not Moving Forward' );
ck( 'a terminal stage refuses acceptance', run( 'handle_accept' ), 'agreement-stage' );
ck( 'and nothing was written', $GLOBALS['patched'], array() );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ), false );

foreach ( WPCPM_Institution_Agreement::TERMINAL_STAGES as $terminal ) {
	review_world( 'template', $terminal );
	ck( "the stage $terminal refuses by name", run( 'handle_accept' ), 'agreement-stage' );
}

$id            = review_world();
$GLOBALS['live'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
ck( 'a record that cannot be read is not written', run( 'handle_accept' ), 'agreement-airtable' );
ck( 'and nothing was patched', $GLOBALS['patched'], array() );

$id                  = review_world();
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
ck( 'a PATCH that fails refuses the whole acceptance', run( 'handle_accept' ), 'agreement-airtable' );
ck( 'the document is still in review', WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['state'], 'submitted' );
ck( 'the gate is still shut', WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), false );
ck( 'and nobody was told anything', $GLOBALS['mail'], array() );

$id      = review_world();
$outcome = run( 'handle_accept' );

ck( 'the outcome is the one the panel prints', $outcome, 'agreement-accepted' );
ck( 'the nonce was keyed to the document', $GLOBALS['nonces'], array( 'wpcpm_agreement_accept_' . $id ) );
ck( 'the record was read live before it was written', array_slice( $GLOBALS['journal'], 0, 2 ), array( 'airtable-read', 'airtable' ) );
ck( 'one PATCH, and only one', count( $GLOBALS['patched'] ), 1 );
ck( 'carrying the five agreement cells and the stage', patched_cells(), array(
	'Agreement Status'           => 'Accepted',
	'Agreement Kind'             => 'Program template',
	'Agreement Accepted On'      => gmdate( 'Y-m-d' ),
	'Agreement Accepted By'      => 'Kasia Manager',
	'Agreement Template Version' => '2025-11-04',
	'Current Stage'              => 'Confirmed',
) );
ck( 'the document is accepted and dated', array(
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	get_post_meta( $id, '_wpcpm_agr_decided_by', true ),
	get_post_meta( $id, '_wpcpm_agr_decided_at', true ),
), array( 'accepted', 1, gmdate( 'Y-m-d' ) ) );
ck( 'the gate is open on this request, with no sync in between', WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), true );
ck( 'and the option says why', array( WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['site_state'], WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['airtable_status'] ), array( 'accepted', 'Accepted' ) );
ck( 'every member was told, once each, and nobody else', mail_log(), array( 'agreement-accepted to ola@example.edu', 'agreement-accepted to bo@example.edu' ) );
ck( 'the message says the account is open and where to go', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Your account on the site is open.' ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'https://example.test/institution-dashboard/' ),
), array( true, true ) );
ck( 'the audit row was made against what was read live', array( $GLOBALS['audit'][0]['kind'], $GLOBALS['audit'][0]['ground'], $GLOBALS['audit'][0]['evidence'] ), array( 'agreement_accept', 'manager', 'live' ) );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ), false );
ck( 'a second press finds nothing to accept', run( 'handle_accept' ), 'agreement-gone' );
ck( 'and wrote nothing further', count( $GLOBALS['patched'] ), 1 );

// The fixture seeds a template version on both kinds on purpose: it stands for a row a site
// running an earlier build uploaded, when an own document could inherit the version of the
// template it replaced. The cell is written all the same, empty, because that is what clears
// a version the base is still holding beside `Institution-specific`.
$id = review_world( 'own', 'Confirmed' );
run( 'handle_accept' );
ck( 'a stage already at Confirmed is left alone', array_key_exists( 'Current Stage', patched_cells() ), false );
ck( 'and the institution\'s own paper is named as such', patched_cells()['Agreement Kind'], 'Institution-specific' );
ck( 'with no template version beside it, though the row carries one', array( array_key_exists( 'Agreement Template Version', patched_cells() ), patched_cells()['Agreement Template Version'] ), array( true, '' ) );

$id = review_world( 'template', 'Student' );
run( 'handle_accept' );
ck( 'a stage past Confirmed is never walked back', array_key_exists( 'Current Stage', patched_cells() ), false );

$id = review_world( 'template', '' );
run( 'handle_accept' );
ck( 'an empty stage counts as preceding, so it is set', patched_cells()['Current Stage'], 'Confirmed' );

$id = review_world( 'template', 'Something Nobody Configured' );
run( 'handle_accept' );
ck( 'a stage this list does not know is not guessed at', array_key_exists( 'Current Stage', patched_cells() ), false );
ck( 'but the acceptance still lands', WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), true );

$id  = review_world();
$old = seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'template', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2025-02-02' ) );
run( 'handle_accept' );

ck( 'the copy that was in force becomes history', get_post_meta( $old, '_wpcpm_agr_state', true ), 'superseded' );
ck( 'and the new one is the agreement', WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['agreement_id'], $id );

$id                                   = review_world();
$GLOBALS['opts']['wpcpm_agreement_lock_recAAAAAAAAAAAAA1'] = time();
ck( 'a held lock stops an acceptance rather than racing it', run( 'handle_accept' ), 'agreement-busy' );
ck( 'and nothing was read or written', $GLOBALS['journal'], array() );

// And the lock taken in the one gap the handler cannot hold: it lets go before the rebuild,
// which takes the same lock, so a sync working through this record gets in and the rebuild
// skips. Both writes have landed and the gate is still shut, and the manager has to be told
// that rather than "the account is open", because a manager who reads that does not press
// Refresh. The handler's own claim is the first from here; the rebuild's is the second.
$id                     = review_world();
$GLOBALS['lock_claims'] = 0;
$GLOBALS['lock_steal']  = 2;
$outcome                = run( 'handle_accept' );

ck( 'a rebuild that finds the lock held is not reported as an open account', $outcome, 'agreement-later' );
ck( 'the acceptance itself stands: one PATCH, and the document is accepted', array( count( $GLOBALS['patched'] ), get_post_meta( $id, '_wpcpm_agr_state', true ) ), array( 1, 'accepted' ) );
ck( 'the gate is shut until the next sync writes the option', WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), false );
ck( 'and every member was told all the same, because nothing sends that message later', mail_log(), array( 'agreement-accepted to ola@example.edu', 'agreement-accepted to bo@example.edu' ) );

/* ---- site mode: the stage from the index row, and no read (R2) ---------- */

echo "\n=== handle_accept() in site mode: the stage is the index row's, and nothing is read ===\n";

if ( ! function_exists( 'wp_cache_delete' ) ) {
	/** The options cache, as far as a read under a lock drops its copy of the index. */
	function wp_cache_delete( $key, $group = '' ) {
		return true;
	}
}

// The base would answer Not Moving Forward; the site's record says Under Review, and the site's word is the one.
$id                                          = review_world( 'template', 'Not Moving Forward' );
$GLOBALS['settings']['institutions_on_site'] = true;
$outcome                                     = run( 'handle_accept' );
ck( 'Review Focus 2: in site mode the acceptance reads the stage from the index row, and neither reads nor writes Airtable',
	array( $outcome, in_array( 'airtable-read', $GLOBALS['journal'], true ), count( $GLOBALS['patched'] ), index_row()['stage'], accept_rows()[0]['evidence'] ?? null, accept_rows()[0]['data']['stage'] ?? null ),
	array( 'agreement-accepted', false, 0, 'Confirmed', 'index', 'Under Review' ) );

$id = review_world( 'template', 'Under Review' );
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Revisit Later' );
$GLOBALS['settings']['institutions_on_site'] = true;
ck( 'a school the index holds at a terminal stage is refused by name, with nothing read or written',
	array( run( 'handle_accept' ), in_array( 'airtable-read', $GLOBALS['journal'], true ), $GLOBALS['patched'], array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ) ),
	array( 'agreement-stage', false, array(), false ) );

$id = review_world( 'template', 'Under Review' );
seed_index( 'recAAAAAAAAAAAAA1', 'TEST - Universidad Example', 'Agreement Sent' );
$GLOBALS['settings']['institutions_on_site'] = true;
run( 'handle_accept' );
ck( 'a test institution the index holds keeps its stage in site mode too', array( array_key_exists( 'Current Stage', patched_cells() ), in_array( 'airtable-read', $GLOBALS['journal'], true ) ), array( false, false ) );

$id = review_world( 'template', 'Under Review' );
WPCPM_Institutions_Index::write( array(), time() );
$GLOBALS['settings']['institutions_on_site'] = true;
ck( 'a school the index does not hold is not accepted, with an outcome of its own: nothing is read or written, and the lock is let go',
	array( run( 'handle_accept' ), in_array( 'airtable-read', $GLOBALS['journal'], true ), $GLOBALS['patched'], array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ) ),
	array( 'agreement-unlisted', false, array(), false ) );

/* ---- a test institution keeps its stage -------------------------------- */

echo "\n=== handle_accept(): a test institution keeps its stage ===\n";

$id = review_world();
seed_index( 'recAAAAAAAAAAAAA1', 'TEST - Universidad Example' );
$outcome = run( 'handle_accept' );

ck( 'a test institution\'s acceptance carries the five agreement cells and no stage', patched_cells(), array(
	'Agreement Status'           => 'Accepted',
	'Agreement Kind'             => 'Program template',
	'Agreement Accepted On'      => gmdate( 'Y-m-d' ),
	'Agreement Accepted By'      => $GLOBALS['users'][1]->display_name,
	'Agreement Template Version' => '2025-11-04',
) );
ck( 'in one PATCH, and the stage it read is the stage it leaves', array( count( $GLOBALS['patched'] ), $GLOBALS['audit'][0]['data']['stage'], $GLOBALS['audit'][0]['data']['confirms'] ), array( 1, 'Under Review', 0 ) );
ck( 'the outcome is the same as for a real one', $outcome, 'agreement-accepted' );
ck( 'the gate is open on this request', WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), true );
ck( 'every member was told, as for a real one', mail_log(), array( 'agreement-accepted to ola@example.edu', 'agreement-accepted to bo@example.edu' ) );

$id = review_world( 'template', '' );
seed_index( 'recAAAAAAAAAAAAA1', 'TEST - Universidad Example' );
run( 'handle_accept' );
ck( 'an empty stage precedes Confirmed, and the test rule still wins', array_key_exists( 'Current Stage', patched_cells() ), false );

$id = review_world();
run( 'handle_accept' );
ck( 'a real institution\'s acceptance still writes Confirmed', patched_cells()['Current Stage'] ?? null, 'Confirmed' );

foreach ( array( 'Confirmed', 'Student' ) as $past ) {
	review_world( 'template', $past );
	run( 'handle_accept' );
	ck( "a real institution already at $past gets no stage written", array_key_exists( 'Current Stage', patched_cells() ), false );
}

// No other code writes a stage: one assignment to the stage cell across includes/, the line before
// it asking the helper, and one `stage =>` in the approval's new row (left as it is, design 6).
$assigns = array();
$rows    = array();
$iter    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $iter as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}
	$lines = file( $file->getPathname() );
	foreach ( $lines as $n => $line ) {
		if ( false !== strpos( $line, '$cells[ $fields[\'stage\'] ] =' ) ) {
			$assigns[] = basename( $file->getPathname() ) . ' after ' . ( false !== strpos( $lines[ $n - 1 ], 'WPCPM_Test_Institutions::is_test( $record )' ) ? 'the helper' : 'something else' );
		}
		if ( false !== strpos( $line, '$fields[\'stage\']      =>' ) ) {
			$rows[] = basename( $file->getPathname() );
		}
	}
}
ck( 'one assignment to the stage cell, behind the helper', $assigns, array( 'class-wpcpm-institution-agreement.php after the helper' ) );
ck( 'and one stage in a new row, the approval\'s', $rows, array( 'class-wpcpm-institution-approval.php' ) );

/* ---- return ------------------------------------------------------------- */

echo "\n=== handle_return(): a note, verbatim, with somebody to reply to ===\n";

$id                            = review_world();
$_POST['wpcpm_agreement_note'] = 'too short';
ck( 'a note under twenty characters refuses', run( 'handle_return' ), 'agreement-note' );
ck( 'and nothing was written', array( $GLOBALS['patched'], get_post_meta( $id, '_wpcpm_agr_state', true ) ), array( array(), 'submitted' ) );

$_POST['wpcpm_agreement_note'] = str_repeat( 'a', 2001 );
ck( 'and so does one over two thousand', run( 'handle_return' ), 'agreement-note' );

$_POST['wpcpm_agreement_note'] = str_repeat( 'a', 2000 );
ck( 'two thousand exactly is allowed', run( 'handle_return' ), 'agreement-returned' );

$id                            = review_world();
$note                          = "Page 3 is not signed, and the rector's name is spelled Examplle.\n\nPlease send the corrected copy.";
$_POST['wpcpm_agreement_note'] = $note;
$outcome                       = run( 'handle_return' );

ck( 'the outcome is the one the panel prints', $outcome, 'agreement-returned' );
ck( 'the base is told', patched_cells(), array( 'Agreement Status' => 'Returned' ) );
ck( 'the document is returned, dated and signed', array(
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	get_post_meta( $id, '_wpcpm_agr_decided_by', true ),
	get_post_meta( $id, '_wpcpm_agr_note', true ),
), array( 'returned', 1, $note ) );
ck( 'the panel will read the same words back', WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['state'], 'returned' );
ck( 'every member got the note, once each', mail_log(), array( 'agreement-returned to ola@example.edu', 'agreement-returned to bo@example.edu' ) );
ck( 'word for word', false !== strpos( $GLOBALS['mail'][0]['body'], $note ), true );
ck( 'naming the manager who wrote it', false !== strpos( $GLOBALS['mail'][0]['body'], 'Kasia Manager' ), true );
ck( 'and replying reaches them', $GLOBALS['mail'][0]['headers'], array( 'Reply-To: "Kasia Manager" <kasia@example.org>' ) );
ck( 'saying where the corrected copy goes: the Agreement view on the Institution Dashboard, and no panel', array(
	// Task 25, fix round 1, B1: the sentence says what a school with no settled agreement shows its people now.
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Upload the corrected copy under Agreement on your Institution Dashboard. Replying to this message reaches the Administrator who wrote the note.' ),
	false === stripos( $GLOBALS['mail'][0]['body'], 'agreement panel' ),
), array( true, true ) );
ck( 'one audit row, on the manager ground', array( $GLOBALS['audit'][0]['kind'], $GLOBALS['audit'][0]['ground'] ), array( 'agreement_return', 'manager' ) );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ), false );

$id                            = review_world();
$standing                      = seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-01-10' ) );
$_POST['wpcpm_agreement_note'] = 'This replacement is missing the annexe, please send it again.';
run( 'handle_return' );

ck( 'returning a replacement does not tell the base the copy in force was returned', $GLOBALS['patched'], array() );
ck( 'and that copy is still in force', WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['agreement_id'], $standing );
ck( 'while the replacement is returned', get_post_meta( $id, '_wpcpm_agr_state', true ), 'returned' );

echo "\n=== handle_return(): a note the cleaner would take words from is refused, and kept as typed ===\n";

// "Kids <12 free, adults >18 pay": core's cleaner takes "<12 free, adults >" for a tag and drops
// it, words and all. The note is the whole of what the institution is told, so such a note is
// refused before the lock, the base, the document, its history, the audit log and the mail, and
// the box gets back what was typed: for that document, for the manager who typed it.
$id                            = review_world();
$lossy_note                    = "Clause 4 says kids <12 free, adults >18 pay, which is not the program's.\r\nPlease change it.";
$_POST['wpcpm_agreement_note'] = $lossy_note;
$claims                        = $GLOBALS['lock_claims'];
$outcome                       = run( 'handle_return' );
$left                          = get_user_meta( 1, WPCPM_Flash::META, true );

ck( 'a note the cleaner would take words from is refused, in the panel\'s words for it', $outcome, 'agreement-return-loss' );
ck( 'and nothing was done: no lock taken, no base written, the document as it was, no history line, no audit row, no mail', array(
	$GLOBALS['lock_claims'],
	$GLOBALS['patched'],
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	get_post_meta( $id, '_wpcpm_agr_note', true ),
	get_post_meta( $id, WPCPM_Institution_Agreement::META_EVENT, false ),
	$GLOBALS['audit'],
	$GLOBALS['mail'],
), array( $claims, array(), 'submitted', '', array(), array(), array() ) );
ck( 'what was typed waits for that document\'s return box, a line break read as the one LF the box counts', $left[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-return:' . $id ]['typed'] ?? null, array( 'note' => str_replace( "\r\n", "\n", $lossy_note ) ) );
// The next page is a new request, which reads the flash afresh. `WPCPM_Flash::take()` memoizes per
// person and per channel for the life of a request, and the press above took this channel once
// already, so a manager of their own holding what the press left stands in for that next page.
$GLOBALS['users'][9]                     = new WP_User( 9, 'Kasia Manager', 'kasia@example.org' );
$GLOBALS['umeta'][9][ WPCPM_Flash::META ] = $left;
$GLOBALS['uid']                          = 4;
$member_sees                             = WPCPM_Institution_Agreement::kept_return_note( $id );
$GLOBALS['uid']                          = 9;
$other_document                          = WPCPM_Institution_Agreement::kept_return_note( $id + 1000 );
$given_back                              = WPCPM_Institution_Agreement::kept_return_note( $id );
$still_waiting                           = isset( get_user_meta( 9, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-return:' . $id ] );
$GLOBALS['uid']                          = 1;
ck( 'and the class hands it back once, for that document and that person alone', array( $member_sees, $other_document, $given_back, $still_waiting ), array( null, null, str_replace( "\r\n", "\n", $lossy_note ), false ) );

// The length is counted as the manager typed it, as the box counts it: the entities the cleaner
// writes for a "<" and the quote marks and ampersands after it are one character each. A note that
// fits the box is returned whole, and one refused for its length comes back to its box too.
$fits                          = mb_substr( str_repeat( 'Clause 8 < 12 & "up": ', 100 ), 0, WPCPM_Institution_Agreement::MAX_NOTE );
$id                            = review_world();
$_POST['wpcpm_agreement_note'] = $fits;
ck( 'the note below fits its box as typed while the cleaner stores it longer', array( WPCPM_Typed_Text::typed_length( $fits ), mb_strlen( sanitize_textarea_field( $fits ) ) > WPCPM_Institution_Agreement::MAX_NOTE, WPCPM_Typed_Text::cleaner_loses( $fits, 'lines' ) ), array( WPCPM_Institution_Agreement::MAX_NOTE, true, false ) );
ck( 'so it is returned, never refused for what the cleaner made of it', array( run( 'handle_return' ), get_post_meta( $id, '_wpcpm_agr_note', true ) === trim( sanitize_textarea_field( $fits ) ) ), array( 'agreement-returned', true ) );

$id                            = review_world();
$_POST['wpcpm_agreement_note'] = 'too short';
ck( 'a note refused for its length comes back to its box as typed, and nothing was written', array(
	run( 'handle_return' ),
	get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-return:' . $id ]['typed'] ?? null,
	$GLOBALS['patched'],
	get_post_meta( $id, '_wpcpm_agr_state', true ),
), array( 'agreement-note', array( 'note' => 'too short' ), array(), 'submitted' ) );

// Both limits are counted on what was typed, as the box counts it: an entity typed out is as many
// characters as it was typed with, and a reference typed out after a "<", which the cleaner writes
// in core's longer form (`&#50;` as `&#050;`), is counted as it was typed too.
$length_return = static function ( $typed ) {
	$id                            = review_world();
	$_POST['wpcpm_agreement_note'] = $typed;
	$outcome                       = run( 'handle_return' );

	return array(
		$outcome,
		get_post_meta( $id, '_wpcpm_agr_state', true ),
		get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-return:' . $id ]['typed'] ?? array(),
	);
};
$at_most_typed = str_repeat( 'Clause 8 < 12 &#9; ok. ', 86 ) . 'Please resend it soon.';
ck( 'the note below is 2,000 characters as typed, and the count of what the cleaner keeps reads it as more', array( WPCPM_Typed_Text::box_length( $at_most_typed ), WPCPM_Typed_Text::typed_length( sanitize_textarea_field( $at_most_typed ) ) > WPCPM_Institution_Agreement::MAX_NOTE, WPCPM_Typed_Text::cleaner_loses( $at_most_typed, 'lines' ) ), array( WPCPM_Institution_Agreement::MAX_NOTE, true, false ) );
ck( '"Type &lt;b&gt; for bold", 23 characters typed out, is returned', $length_return( 'Type &lt;b&gt; for bold' ), array( 'agreement-returned', 'returned', array() ) );
ck( 'a note of exactly 20 characters as typed, "Type &lt;b&gt; bold.", is returned', $length_return( 'Type &lt;b&gt; bold.' ), array( 'agreement-returned', 'returned', array() ) );
ck( 'one of 19 characters as typed, "Clause 1 < &#50; ok", is refused as too short, though the cleaner writes it longer, and comes back to its box', $length_return( 'Clause 1 < &#50; ok' ), array( 'agreement-note', 'submitted', array( 'note' => 'Clause 1 < &#50; ok' ) ) );
ck( 'one of exactly 2,000 characters as typed is returned', $length_return( $at_most_typed ), array( 'agreement-returned', 'returned', array() ) );
ck( 'one of 2,001 characters as typed, each "&lt;" typed out, is refused as too long, the typing kept up to the box\'s room', $length_return( str_repeat( '&lt;', 500 ) . '.' ), array( 'agreement-note', 'submitted', array( 'note' => str_repeat( '&lt;', 500 ) ) ) );

// A clean note goes as it did, and its press drops what an earlier refusal of the form kept. Called
// straight rather than through `run()`, which empties the flash first.
$id                            = review_world();
$_POST['wpcpm_agreement_note'] = $note;
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Institution_Agreement::TYPED_RETURN, $id ), 'note', 'An earlier refused note', WPCPM_Institution_Agreement::MAX_NOTE );
$was_kept = isset( get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-return:' . $id ] );
try {
	WPCPM_Institution_Agreement::handle_return();
} catch ( Exception $e ) {
	unset( $e );
}
ck( 'a clean note is returned as before, and the press dropped what the refusal before it kept', array(
	$was_kept,
	flashed(),
	get_post_meta( $id, '_wpcpm_agr_note', true ),
	mail_log(),
	isset( get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-return:' . $id ] ),
), array( true, 'agreement-returned', $note, array( 'agreement-returned to ola@example.edu', 'agreement-returned to bo@example.edu' ), false ) );

/* ---- withdraw ----------------------------------------------------------- */

// Withdraw asks first in the panel's own words (Scan release 2, IDB-03), so the panel is loaded here, ahead of the
// outcomes it words further down.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-panel.php';

echo "\n=== handle_withdraw(): the file goes at once, and nobody is emailed ===\n";

$id                 = review_world();
$GLOBALS['caps']    = false;
$GLOBALS['members'] = array( 'recBBBBBBBBBBBBB2' => array( 4 ) );
$GLOBALS['uid']     = 4;
ck( 'a member of B withdrawing A\'s document gets the one refusal', run( 'handle_withdraw' ), 'died: That record is not on your roster.' );
ck( 'and the file is still there', array_keys( $GLOBALS['files'] ), array( '2026/deadbeef.pdf' ) );

// Institutions release 1 (Review Focus 4): a tutor of the document's own institution, with a valid form.
$id                 = review_world();
$GLOBALS['caps']    = false;
$GLOBALS['uid']     = 4;
$GLOBALS['levels']  = array( 4 => 'tutor' );
$meta_before        = serialize( $GLOBALS['pmeta'] );
ck( 'a tutor of the institution withdrawing its document gets the one refusal', run( 'handle_withdraw' ), 'died: That record is not on your roster.' );
ck( 'and nothing changed: the file is there, the post and its meta as they were, no mail, no audit row, nothing sent to the base', array( array_keys( $GLOBALS['files'] ), serialize( $GLOBALS['pmeta'] ) === $meta_before, $GLOBALS['mail'], $GLOBALS['audit'], $GLOBALS['patched'] ), array( array( '2026/deadbeef.pdf' ), true, array(), array(), array() ) );
$GLOBALS['levels']  = array();

// Scan release 2 (IDB-03): with scripts off the member is asked first, in the button's own words, on a page that posts
// the press again with the mark, and nothing goes.
$id                     = review_world();
$GLOBALS['caps']        = false;
$GLOBALS['uid']         = 4;
$GLOBALS['scripts_off'] = true;
$_POST['_wpnonce']      = 'nonce-' . WPCPM_Institution_Agreement::ACTION_WITHDRAW . '_' . $id;
$asked                  = run( 'handle_withdraw' );
$GLOBALS['scripts_off'] = false;
ck( 'with scripts off a member\'s Withdraw asks first, in the button\'s words, and the file stays', array(
	false !== strpos( $asked, '<p>Withdraw the signed agreement waiting for review? The file is deleted from this site straight away and nothing is kept from it. You can upload another whenever you are ready.</p>' ),
	false !== strpos( $asked, '>Withdraw it</button>' ),
	false !== strpos( $asked, 'name="wpcpm_agreement_post" value="' . $id . '"' ),
	array_keys( $GLOBALS['files'] ),
	$GLOBALS['audit'],
), array( true, true, true, array( '2026/deadbeef.pdf' ), array() ) );

$id                 = review_world();
$GLOBALS['caps']    = false;
$GLOBALS['uid']     = 4;
$outcome            = run( 'handle_withdraw' );

ck( 'a member withdraws their own', $outcome, 'agreement-withdrawn' );
ck( 'the file is gone, at once', array( $GLOBALS['files'], $GLOBALS['forgotten'] ), array( array(), array( '2026/deadbeef.pdf' ) ) );
ck( 'and nothing points at it any more', get_post_meta( $id, '_wpcpm_agr_file', true ), '' );
ck( 'the post is kept, withdrawn', array( get_post_meta( $id, '_wpcpm_agr_state', true ), get_post( $id ) instanceof WP_Post ), array( 'withdrawn', true ) );
ck( 'nobody was emailed', $GLOBALS['mail'], array() );
ck( 'the base was not written to either', $GLOBALS['patched'], array() );
ck( 'but the summary was recomputed', array( WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['state'], WPCPM_Institution_Agreement::summary( 'recAAAAAAAAAAAAA1' )['pending_id'] ), array( 'none', 0 ) );
ck( 'one audit row, on the member ground', array( $GLOBALS['audit'][0]['kind'], $GLOBALS['audit'][0]['ground'], $GLOBALS['audit'][0]['actor'] ), array( 'agreement_withdraw', 'member', 4 ) );
ck( 'a second press finds nothing to withdraw', run( 'handle_withdraw' ), 'agreement-gone' );

$id = review_world();
ck( 'a manager withdraws on their behalf too', run( 'handle_withdraw' ), 'agreement-withdrawn' );
ck( 'and released the lock behind them', array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ), false );

$id = review_world();
$GLOBALS['opts']['wpcpm_agreement_lock_recAAAAAAAAAAAAA1'] = time();
ck( 'a withdrawal during an acceptance waits rather than deleting the file under it', run( 'handle_withdraw' ), 'agreement-busy' );
ck( 'and the file is still there for the reviewer', array_keys( $GLOBALS['files'] ), array( '2026/deadbeef.pdf' ) );

// The three handlers read the state again once the lock is theirs, which is the only way a
// document cannot be accepted and withdrawn in the same second.
$source_now = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' );

foreach ( array( 'handle_accept', 'handle_return', 'handle_withdraw' ) as $handler ) {
	$body_now = method_body( $source_now, $handler );
	ck( $handler . '() reads the state again once the lock is its own', strpos( $body_now, 'self::lock(' ) < strrpos( $body_now, 'self::submitted_post( $post_id )' ), true );
}

/* ---- no option to read: the status the base holds, never an empty one ---- */

echo "\n=== A transition with no option to read carries the base's own status (FADMN-1) ===\n";

/**
 * Leave the world as the institutions sync leaves an out-of-stage institution: the index row
 * carries what the base last said, and the option is gone.
 *
 * Not a contrivance. `WPCPM_Institutions_Sync::phase_revoke()` deletes
 * `wpcpm_agreement_<record>` on every run for every record outside `institution_active_stages`,
 * and a manager's revoke deletes it too, so "no option" is the ordinary state for such an
 * institution rather than a rare one - and the agreement panel is still reachable there,
 * because `WPCPM_Institution_Policy::ungated()` exempts `ACT_AGREEMENT` alone.
 *
 * @param string $status What the base's `Agreement Status` said when the index was read.
 * @param string $record Institutions record ID.
 */
function forget_option( $status, $record = 'recAAAAAAAAAAAAA1' ) {
	$GLOBALS['index_rows'][ $record ]['agreement']['status'] = $status;
	WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
	delete_option( 'wpcpm_agreement_' . $record );
}

/**
 * The status the option holds for the fixture's institution.
 *
 * @param string $record Institutions record ID.
 * @return string
 */
function stored_status( $record = 'recAAAAAAAAAAAAA1' ) {
	$option = WPCPM_Institution_Agreement::option( $record );

	return is_array( $option ) ? (string) $option['airtable_status'] : 'no option';
}

// An upload whose PATCH failed. The mark is left for the retry, and the option must not say
// the base is at nothing: an empty status is in `AIRTABLE_STATUS_OPEN`, so the next Generate
// would send `Template generated` over the `Revoked` this base really holds.
upload_world();
forget_option( 'Revoked' );
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
ck( 'an upload whose PATCH failed writes the base\'s own status into the rebuilt option', array( run( 'handle_upload' ), stored_status() ), array( 'agreement-uploaded', 'Revoked' ) );

// A replacement sent back while something else stands: T6 writes no cell, so the block is
// built from nothing at all.
review_world();
seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-01-10' ) );
forget_option( 'Revoked' );
$_POST['wpcpm_agreement_note'] = 'This replacement is missing the annexe, please send it again.';
ck( 'returning a replacement does the same', array( run( 'handle_return' ), stored_status() ), array( 'agreement-returned', 'Revoked' ) );

// And the withdraw, which passes no cells on any path.
review_world();
$GLOBALS['caps'] = false;
$GLOBALS['uid']  = 4;
forget_option( 'Revoked' );
ck( 'and so does a withdrawal', array( run( 'handle_withdraw' ), stored_status() ), array( 'agreement-withdrawn', 'Revoked' ) );

// The second consequence: an empty status settles nothing, so the institution whose agreement
// is in force would be locked out of every gated action by the return of a replacement, until
// the sync's next rebuild put the status back.
review_world();
seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-01-10' ) );
forget_option( 'Accepted' );
$_POST['wpcpm_agreement_note'] = 'This replacement is missing the annexe, please send it again.';
run( 'handle_return' );

ck( 'and an agreement in force still settles after one is sent back under it', array( stored_status(), WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ) ), array( 'Accepted', true ) );

/* ---- revoke ------------------------------------------------------------- */

echo "\n=== handle_revoke(): Airtable first, the option deleted, and the gate shut on this request (T8) ===\n";

/**
 * An institution whose agreement is in force, with a manager signed in to take it away.
 *
 * Both sides of the option agree, two members are there to be told, and the note box holds
 * something long enough to pass, so every assertion below starts from an open account and can
 * say which of the things that closes it happened.
 *
 * @param string $kind Which kind the accepted document is.
 * @return int The accepted document's ID.
 */
function settled_world( $kind = 'template' ) {
	reset_world();
	seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Confirmed' );
	sign_in( 1, 'Kasia Manager', 'kasia@example.org', true );
	$GLOBALS['members']['recAAAAAAAAAAAAA1'] = array( 4, 5 );
	$GLOBALS['users'][4]                     = new WP_User( 4, 'Ola Member', 'ola@example.edu' );
	$GLOBALS['users'][5]                     = new WP_User( 5, 'Bo Nowak', 'bo@example.edu' );
	$GLOBALS['managers']                     = array( $GLOBALS['users'][1] );

	$id = seed_post(
		'recAAAAAAAAAAAAA1',
		'accepted',
		$kind,
		array(
			WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-02-02',
			WPCPM_Institution_Agreement::META_FILE       => array(
				'path'   => '2026/deadbeef.pdf',
				'size'   => 240128,
				'sha256' => str_repeat( 'b', 64 ),
			),
		)
	);

	$GLOBALS['files']['2026/deadbeef.pdf'] = '%PDF-1.4 signed';

	$_POST = array(
		'wpcpm_agreement_post' => $id,
		'wpcpm_agreement_note' => 'The rector has asked us to pause every agreement the university holds until the privacy review is finished.',
	);

	// A legacy row settles under `On file` and a link; anything this site accepted settles
	// under `Accepted`. Both are the state the base is in before the revocation.
	$legacy = 'legacy' === $kind;

	WPCPM_Institution_Agreement::rebuild(
		'recAAAAAAAAAAAAA1',
		block( $legacy ? 'On file' : 'Accepted', $legacy ? 'https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUvWxYz' : '' )
	);

	return $id;
}

$id = settled_world();
ck( 'the world starts with the gate open', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );

$GLOBALS['caps'] = false;
ck( 'a member cannot revoke their own institution\'s agreement', run( 'handle_revoke' ), 'died: You do not have permission to manage the program.' );
ck( 'and nothing was written', array( $GLOBALS['patched'], WPCPM_Institution_Agreement::is_settled( $rec_a ) ), array( array(), true ) );

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = str_repeat( 'a', 19 );
ck( 'a note under twenty characters refuses', run( 'handle_revoke' ), 'agreement-revoke-note' );
ck( 'nothing was written and the agreement is still in force', array(
	$GLOBALS['patched'],
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	WPCPM_Institution_Agreement::is_settled( $rec_a ),
), array( array(), 'accepted', true ) );
ck( 'and no lock was taken for a refusal the posted string alone decides', array_key_exists( 'wpcpm_agreement_lock_' . $rec_a, $GLOBALS['opts'] ), false );

$_POST['wpcpm_agreement_note'] = str_repeat( 'a', 2001 );
ck( 'and so does one over two thousand', run( 'handle_revoke' ), 'agreement-revoke-note' );

$_POST['wpcpm_agreement_note'] = str_repeat( 'a', 20 );
ck( 'twenty exactly is enough to revoke on', run( 'handle_revoke' ), 'agreement-revoked' );

$id                  = settled_world();
$before              = get_option( 'wpcpm_agreement_' . $rec_a );
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
ck( 'a PATCH that fails refuses the whole revocation', run( 'handle_revoke' ), 'agreement-airtable' );
ck( 'the document is still the one in force', get_post_meta( $id, '_wpcpm_agr_state', true ), 'accepted' );
ck( 'the option is exactly as it was', get_option( 'wpcpm_agreement_' . $rec_a ), $before );
ck( 'so the account is still open', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );
ck( 'and nobody was told anything', $GLOBALS['mail'], array() );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_' . $rec_a, $GLOBALS['opts'] ), false );

$id                  = settled_world();
$GLOBALS['airtable'] = array();
ck( 'and a PATCH that reports nothing updated is a failure too', run( 'handle_revoke' ), 'agreement-airtable' );
ck( 'with the gate still open', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );

$id   = settled_world();
$note = (string) $_POST['wpcpm_agreement_note'];
seed_country( $rec_a, 'recCOUNTRYAAAAAA1' );
// The Countries table names costa.rica@example.org for the country; the institution is assigned to Ana.
seed_assignee( $rec_a, 12 );
$outcome = run( 'handle_revoke' );

ck( 'the outcome is the one the panel prints', $outcome, 'agreement-revoked' );
ck( 'the nonce was keyed to the document, not to what the form said it was', $GLOBALS['nonces'], array( 'wpcpm_agreement_revoke_' . $id ) );
ck( 'Airtable was written before anything else left the process', $GLOBALS['journal'], array( 'airtable', 'audit' ) );
ck( 'one PATCH, carrying the status and nothing else', array( count( $GLOBALS['patched'] ), patched_cells() ), array( 1, array( 'Agreement Status' => 'Revoked' ) ) );
ck( 'the stage is not guessed at', array_key_exists( 'Current Stage', patched_cells() ), false );
ck( 'the document is revoked, dated, signed and carrying the note', array(
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	get_post_meta( $id, '_wpcpm_agr_decided_by', true ),
	get_post_meta( $id, '_wpcpm_agr_decided_at', true ),
	get_post_meta( $id, '_wpcpm_agr_note', true ),
), array( 'revoked', 1, gmdate( 'Y-m-d' ), $note ) );
ck( 'the option is deleted, not rewritten', array_key_exists( 'wpcpm_agreement_' . $rec_a, $GLOBALS['opts'] ), false );
ck( 'so the gate is shut on this request, with no sync in between', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );
ck( 'and the panel can still say why', WPCPM_Institution_Agreement::summary( $rec_a )['state'], 'revoked' );
ck( 'every member was told, once each, and nobody else', mail_log(), array( 'agreement-revoked to ola@example.edu', 'agreement-revoked to bo@example.edu' ) );
ck( 'with the note word for word, in both of them', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], $note ),
	false !== strpos( $GLOBALS['mail'][1]['body'], $note ),
), array( true, true ) );
ck( 'naming the manager who wrote it', false !== strpos( $GLOBALS['mail'][0]['body'], 'Kasia Manager' ), true );
ck( 'saying what the school\'s people see now rather than what is gone, by the views\' names and the dashboard\'s, with no panel', array(
	// Task 25, fix round 1, B1: the sentence says what a school with no settled agreement shows its people now.
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Until an agreement is in force again, your institution\'s representatives see only the Overview and the Agreement on the Institution Dashboard, and its tutors cannot open it. Nothing about your students has been deleted.' ),
	false === stripos( $GLOBALS['mail'][0]['body'], 'agreement panel' ),
), array( true, true ) );
ck( 'and naming the assigned Administrator to write to, not the country\'s contact', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Your program contact for Costa Rica is ana.admin@example.org.' ),
	false === strpos( $GLOBALS['mail'][0]['body'], 'costa.rica@example.org' ),
), array( true, true ) );
ck( 'who is named and never mailed', in_array( 'ana.admin@example.org', array_column( $GLOBALS['mail'], 'to' ), true ), false );
ck( 'one audit row, on the manager ground, from what the site was holding', array(
	$GLOBALS['audit'][0]['kind'],
	$GLOBALS['audit'][0]['ground'],
	$GLOBALS['audit'][0]['evidence'],
	$GLOBALS['audit'][0]['actor'],
), array( 'agreement_revoke', 'manager', 'cache', 1 ) );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_' . $rec_a, $GLOBALS['opts'] ), false );
ck( 'a second press finds nothing in force to revoke', run( 'handle_revoke' ), 'agreement-not-accepted' );
ck( 'and wrote nothing further', count( $GLOBALS['patched'] ), 1 );

$id = settled_world();
run( 'handle_revoke' );
ck( 'an institution the base routes nowhere gets the neutral sentence instead', false !== strpos( $GLOBALS['mail'][0]['body'], 'Write to the Administrator who has been in touch with your institution.' ), true );

$id = settled_world();
seed_country( $rec_a, 'recCOUNTRYAAAAAA1' );
run( 'handle_revoke' );
ck( 'and so does one the Countries table names somebody for but nobody is assigned to', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Write to the Administrator who has been in touch with your institution.' ),
	false === strpos( $GLOBALS['mail'][0]['body'], 'costa.rica@example.org' ),
), array( true, true ) );

$id = settled_world();
// An assigned school whose country the map does not hold: no sentence with a blank country in it.
$GLOBALS['index_rows'][ $rec_a ]['country'] = 'recCOUNTRYMISSING1';
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
seed_assignee( $rec_a, 12 );
run( 'handle_revoke' );
ck( 'an assigned institution whose country is not in the map gets the neutral sentence, not one with a blank country', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Write to the Administrator who has been in touch with your institution.' ),
	false === strpos( $GLOBALS['mail'][0]['body'], 'Your program contact for' ),
), array( true, true ) );

$id = settled_world();
seed_country( $rec_a, 'recCOUNTRYAAAAAA1', 'Nigeria', '' );
run( 'handle_revoke' );
ck( 'and so does one whose country has nobody against it', false !== strpos( $GLOBALS['mail'][0]['body'], 'Write to the Administrator who has been in touch with your institution.' ), true );

$id = settled_world( 'legacy' );
update_post_meta( $id, WPCPM_Institution_Agreement::META_NOTE, 'second folder, the 2025 copy' );
$outcome = run( 'handle_revoke' );

ck( 'a legacy row the program holds on file is revoked the same way', array( $outcome, patched_cells() ), array( 'agreement-revoked', array( 'Agreement Status' => 'Revoked' ) ) );
ck( 'and the manager\'s note about where the paper is does not become what the institution reads', get_post_meta( $id, '_wpcpm_agr_note', true ), (string) $_POST['wpcpm_agreement_note'] );

$id = settled_world();
$GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_a ] = time();
ck( 'a held lock stops a revocation rather than racing it', run( 'handle_revoke' ), 'agreement-busy' );
ck( 'and nothing was read, written or sent', array( $GLOBALS['journal'], WPCPM_Institution_Agreement::is_settled( $rec_a ) ), array( array(), true ) );

/* ---- revoke, 1.123.29: the note comes back in its box, and the audit row carries it ---------- */

echo "\n=== handle_revoke(): a refused note comes back in its box, and the audit row carries the note (1.123.29) ===\n";

// The Institutions screen's Agreements tab draws the form for every agreement in force. A refusal
// returns to it, and a manager who typed a long reason must not have to type it again: the note is
// kept for that document and that person, as the return's is, and handed back once.
$kept_revoke = static function ( $id ) {
	return get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-revoke:' . $id ]['typed'] ?? null;
};

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = 'too short';
ck( 'a note under twenty characters comes back to that document\'s box as typed, and nothing was written', array(
	run( 'handle_revoke' ),
	$kept_revoke( $id ),
	$GLOBALS['patched'],
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	WPCPM_Institution_Agreement::is_settled( $rec_a ),
	$GLOBALS['mail'],
	$GLOBALS['audit'],
), array( 'agreement-revoke-note', array( 'note' => 'too short' ), array(), 'accepted', true, array(), array() ) );

$id                            = settled_world();
$too_long                      = str_repeat( 'a', 2001 );
$_POST['wpcpm_agreement_note'] = $too_long;
ck( 'one over two thousand comes back too, up to the room the box has', array( run( 'handle_revoke' ), $kept_revoke( $id ) ), array( 'agreement-revoke-note', array( 'note' => str_repeat( 'a', WPCPM_Institution_Agreement::MAX_NOTE ) ) ) );

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = '';
ck( 'an empty box has nothing to give back', array( run( 'handle_revoke' ), $kept_revoke( $id ) ), array( 'agreement-revoke-note', null ) );

// "Kids <12 free, adults >18 pay": core's cleaner takes "<12 free, adults >" for a tag and drops it,
// words and all. The note is mailed to every member as the reason, so such a note is refused before
// the lock, the base, the document, the audit log and the mail, and the box gets back what was typed.
$id                            = settled_world();
$lossy_note                    = "Clause 4 says kids <12 free, adults >18 pay, which is not the program's.\r\nPlease change it.";
$_POST['wpcpm_agreement_note'] = $lossy_note;
$claims                        = $GLOBALS['lock_claims'];
$outcome                       = run( 'handle_revoke' );
ck( 'a note the cleaner would take words from is refused, in the panel\'s words for it', $outcome, 'agreement-revoke-loss' );
ck( 'and nothing was done: no lock taken, no base written, the document as it was, the gate open, no audit row, no mail', array(
	$GLOBALS['lock_claims'],
	$GLOBALS['patched'],
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	WPCPM_Institution_Agreement::is_settled( $rec_a ),
	$GLOBALS['audit'],
	$GLOBALS['mail'],
), array( $claims, array(), 'accepted', true, array(), array() ) );
ck( 'what was typed waits for that document\'s box, a line break read as the one LF the box counts', $kept_revoke( $id ), array( 'note' => str_replace( "\r\n", "\n", $lossy_note ) ) );

// The panel words the outcome the screen prints. An institution's button says "Revoke this
// agreement", so the sentence says to revoke it again and never to take it out of force, which is
// the Sponsors screen's button.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-panel.php';
$revoke_loss_words = WPCPM_Institution_Panel::messages()[ $outcome ] ?? array();
ck( 'and the sentence it prints says nothing was revoked and to revoke it again, never "out of force"', array(
	$revoke_loss_words,
	false === stripos( (string) ( $revoke_loss_words[1] ?? '' ), 'out of force' ),
), array(
	array( 'error', 'Nothing was revoked, because WordPress would remove part of what you typed in "Why it is revoked, in your own words". To keep every word, put a space after each "<" (or write "less than") and after each "%", then revoke it again.' ),
	true,
) );

// A refusal after the checks that need only the posted string comes back to the box too: the base
// that would not take the status, and a lock another request holds. The manager typed the same
// reason for either, and the press that was refused did nothing.
$id                  = settled_world();
$typed_note          = (string) $_POST['wpcpm_agreement_note'];
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
ck( 'a PATCH that fails refuses the revocation and the note comes back to its box', array( run( 'handle_revoke' ), $kept_revoke( $id ), get_post_meta( $id, '_wpcpm_agr_state', true ) ), array( 'agreement-airtable', array( 'note' => $typed_note ), 'accepted' ) );

$id                                                  = settled_world();
$GLOBALS['opts'][ 'wpcpm_agreement_lock_' . $rec_a ] = time();
ck( 'and so does a lock another request holds', array( run( 'handle_revoke' ), $kept_revoke( $id ) ), array( 'agreement-busy', array( 'note' => (string) $_POST['wpcpm_agreement_note'] ) ) );

// The next page is a new request, which reads the flash afresh. `WPCPM_Flash::take()` memoizes per
// person and per channel for the life of a request, and the press above took this channel once
// already, so a manager of their own holding what the press left stands in for that next page.
$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = $lossy_note;
run( 'handle_revoke' );
$left                                     = get_user_meta( 1, WPCPM_Flash::META, true );
$GLOBALS['users'][9]                      = new WP_User( 9, 'Second Manager', 'second@example.test' );
$GLOBALS['umeta'][9][ WPCPM_Flash::META ] = $left;
$GLOBALS['uid']                           = 4;
$member_sees                              = WPCPM_Institution_Agreement::kept_revoke_note( $id );
$GLOBALS['uid']                           = 9;
$other_document                           = WPCPM_Institution_Agreement::kept_revoke_note( $id + 1000 );
$the_return_box                           = WPCPM_Institution_Agreement::kept_return_note( $id );
$given_back                               = WPCPM_Institution_Agreement::kept_revoke_note( $id );
$still_waiting                            = isset( get_user_meta( 9, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-revoke:' . $id ] );
$GLOBALS['uid']                           = 1;
ck( 'the class hands it back once, for that document and that person alone, and the return\'s box on the same document gets none', array( $member_sees, $other_document, $the_return_box, $given_back, $still_waiting ), array( null, null, null, str_replace( "\r\n", "\n", $lossy_note ), false ) );

// A clean note goes as it did, and its press drops what an earlier refusal of the form kept. Called
// straight rather than through `run()`, which empties the flash first.
$id                            = settled_world();
$note                          = (string) $_POST['wpcpm_agreement_note'];
WPCPM_Typed_Text::keep_box( WPCPM_Typed_Text::box_form( WPCPM_Institution_Agreement::TYPED_REVOKE, $id ), 'note', 'An earlier refused note', WPCPM_Institution_Agreement::MAX_NOTE );
$was_kept = isset( get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-revoke:' . $id ] );
try {
	WPCPM_Institution_Agreement::handle_revoke();
} catch ( Exception $e ) {
	unset( $e );
}
ck( 'a clean note is revoked as before, and the press dropped what the refusal before it kept', array(
	$was_kept,
	flashed(),
	isset( get_user_meta( 1, WPCPM_Flash::META, true )[ WPCPM_Typed_Text::KEPT_CHANNEL . 'inst-agreement-revoke:' . $id ] ),
	get_post_meta( $id, '_wpcpm_agr_state', true ),
), array( true, 'agreement-revoked', false, 'revoked' ) );

// Both limits are counted on what was typed, as the box counts it: an entity typed out is as many
// characters as it was typed with, and a reference typed out after a "<", which the cleaner writes
// in core's longer form, is counted as it was typed too.
$length_revoke = static function ( $typed ) use ( $kept_revoke ) {
	$id                            = settled_world();
	$_POST['wpcpm_agreement_note'] = $typed;
	$outcome                       = run( 'handle_revoke' );

	return array( $outcome, get_post_meta( $id, '_wpcpm_agr_state', true ), $kept_revoke( $id ) ?? array() );
};
$at_most_typed = str_repeat( 'Clause 8 < 12 &#9; ok. ', 86 ) . 'Please resend it soon.';
ck( 'the note below is 2,000 characters as typed, and the count of what the cleaner keeps reads it as more', array( WPCPM_Typed_Text::box_length( $at_most_typed ), WPCPM_Typed_Text::typed_length( sanitize_textarea_field( $at_most_typed ) ) > WPCPM_Institution_Agreement::MAX_NOTE, WPCPM_Typed_Text::cleaner_loses( $at_most_typed, 'lines' ) ), array( WPCPM_Institution_Agreement::MAX_NOTE, true, false ) );
ck( 'a note of exactly 20 characters as typed, "Type &lt;b&gt; bold.", is revoked on', $length_revoke( 'Type &lt;b&gt; bold.' ), array( 'agreement-revoked', 'revoked', array() ) );
ck( 'one of 19 characters as typed, "Clause 1 < &#50; ok", is refused as too short, though the cleaner writes it longer, and comes back to its box', $length_revoke( 'Clause 1 < &#50; ok' ), array( 'agreement-revoke-note', 'accepted', array( 'note' => 'Clause 1 < &#50; ok' ) ) );
ck( 'one of exactly 2,000 characters as typed is revoked on', $length_revoke( $at_most_typed ), array( 'agreement-revoked', 'revoked', array() ) );
ck( 'one of 2,001 characters as typed, each "&lt;" typed out, is refused as too long, the typing kept up to the box\'s room', $length_revoke( str_repeat( '&lt;', 500 ) . '.' ), array( 'agreement-revoke-note', 'accepted', array( 'note' => str_repeat( '&lt;', 500 ) ) ) );

// The Institution Dashboard's history reads the note from the audit row's data (1.123.29), so the
// row carries the note as the document stores it, and the same words reach the members.
$id   = settled_world();
$note = (string) $_POST['wpcpm_agreement_note'];
run( 'handle_revoke' );
ck( 'the audit row carries the note, as the document stores it, beside the facts it carried before', array(
	$GLOBALS['audit'][0]['kind'],
	$GLOBALS['audit'][0]['data']['note'] ?? null,
	$GLOBALS['audit'][0]['data']['note'] === get_post_meta( $id, '_wpcpm_agr_note', true ),
	$GLOBALS['audit'][0]['data']['kind'] ?? null,
	$GLOBALS['audit'][0]['data']['members'] ?? null,
), array( 'agreement_revoke', $note, true, 'template', 2 ) );

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = "Reason one: the privacy review.\nReason two: the rector's request, in writing.";
run( 'handle_revoke' );
ck( 'a note of two lines is handed to the audit log as the document stores it, line break and all (the log itself folds a string to one line)', array(
	get_post_meta( $id, '_wpcpm_agr_note', true ),
	$GLOBALS['audit'][0]['data']['note'] ?? null,
), array( "Reason one: the privacy review.\nReason two: the rector's request, in writing.", "Reason one: the privacy review.\nReason two: the rector's request, in writing." ) );

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = 'Too short';
run( 'handle_revoke' );
ck( 'a refused revoke leaves no audit row, and so no note in a history', $GLOBALS['audit'], array() );

// Pressed twice from two open tabs. The first revokes. The second is the same form pressed against
// a page drawn before: the state check turns it away before the note is read, so nothing is
// written to the base, nobody is mailed a second time, no second row goes in the log, and the note
// the first press stored is the one on the document.
$id                  = settled_world();
$first_note          = (string) $_POST['wpcpm_agreement_note'];
$first_outcome       = run( 'handle_revoke' );
$after_first         = array( count( $GLOBALS['patched'] ), count( $GLOBALS['mail'] ), count( $GLOBALS['audit'] ), $GLOBALS['journal'] );
$claims              = $GLOBALS['lock_claims'];
$_POST['wpcpm_agreement_note'] = 'A second reason, long enough to pass on its own.';
$second_outcome      = run( 'handle_revoke' );
ck( 'the first press revokes and the second, from a stale tab, is turned away by the state check', array( $first_outcome, $second_outcome ), array( 'agreement-revoked', 'agreement-not-accepted' ) );
ck( 'the second press wrote nothing to the base, mailed nobody, added no audit row, and took no lock', array(
	array( count( $GLOBALS['patched'] ), count( $GLOBALS['mail'] ), count( $GLOBALS['audit'] ), $GLOBALS['journal'] ),
	$GLOBALS['lock_claims'],
), array( $after_first, $claims ) );
ck( 'and the document keeps the first press\'s note, revoked once', array( get_post_meta( $id, '_wpcpm_agr_note', true ), get_post_meta( $id, '_wpcpm_agr_state', true ) ), array( $first_note, 'revoked' ) );

$_POST['wpcpm_agreement_note'] = 'short';
ck( 'a stale tab with a short note is told the state, not the note, and keeps nothing of it', array( run( 'handle_revoke' ), $kept_revoke( $id ), count( $GLOBALS['patched'] ), count( $GLOBALS['mail'] ), count( $GLOBALS['audit'] ) ), array( 'agreement-not-accepted', null, 1, 2, 1 ) );

// Read from the source: the order of the handler's checks is a property of the text, and the new
// refusals must stay ahead of the lock, as the return's are.
$revoke_now = method_body( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' ), 'handle_revoke' );
ck( 'revoke checks the state, then the policy, then the note, then the lock, then Airtable', array(
	strpos( $revoke_now, 'self::document_in_state( $post_id, self::STATE_ACCEPTED )' ) < strpos( $revoke_now, 'WPCPM_Institution_Policy::decide' ),
	strpos( $revoke_now, 'WPCPM_Institution_Policy::decide' ) < strpos( $revoke_now, 'cleaner_loses' ),
	strpos( $revoke_now, 'cleaner_loses' ) < strpos( $revoke_now, 'box_length' ),
	strpos( $revoke_now, 'box_length' ) < strpos( $revoke_now, 'self::lock(' ),
	strpos( $revoke_now, 'self::lock(' ) < strpos( $revoke_now, 'self::write_base(' ),
), array( true, true, true, true, true ) );

/* ---- reinstate ---------------------------------------------------------- */

echo "\n=== handle_reinstate(): the abort that makes revoking a safe click (T9) ===\n";

/**
 * The same institution one revocation later: a revoked document and a shut gate.
 *
 * The journal is cleared afterwards rather than the world rebuilt, because what is being
 * asserted is what the reinstatement does on top of a real revocation: the option this
 * handler has to write back is the one the revocation deleted.
 *
 * @param string $kind Which kind the document is.
 * @return int The revoked document's ID.
 */
function revoked_world( $kind = 'template' ) {
	$id = settled_world( $kind );

	run( 'handle_revoke' );

	$GLOBALS['journal']  = array();
	$GLOBALS['patched']  = array();
	$GLOBALS['audit']    = array();
	$GLOBALS['mail']     = array();
	$GLOBALS['nonces']   = array();
	$GLOBALS['airtable'] = null;
	$_POST               = array( 'wpcpm_agreement_post' => $id );

	return $id;
}

$id = revoked_world();
ck( 'the world starts with the gate shut and no option at all', array(
	WPCPM_Institution_Agreement::is_settled( $rec_a ),
	array_key_exists( 'wpcpm_agreement_' . $rec_a, $GLOBALS['opts'] ),
), array( false, false ) );

$GLOBALS['caps'] = false;
ck( 'a member cannot reinstate their own institution\'s agreement', run( 'handle_reinstate' ), 'died: You do not have permission to manage the program.' );
ck( 'and nothing was written', $GLOBALS['patched'], array() );

$id                  = revoked_world();
$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
ck( 'a PATCH that fails refuses the whole reinstatement', run( 'handle_reinstate' ), 'agreement-airtable' );
ck( 'the document is still revoked and the gate still shut', array(
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	WPCPM_Institution_Agreement::is_settled( $rec_a ),
), array( 'revoked', false ) );
ck( 'and nobody was told anything', $GLOBALS['mail'], array() );

$id       = revoked_world();
$standing = seed_post( $rec_a, 'accepted', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-03-03' ) );
ck( 'reinstating under an agreement that already stands is refused', run( 'handle_reinstate' ), 'agreement-reinstate-standing' );
ck( 'nothing was written and both documents are where they were', array(
	$GLOBALS['patched'],
	get_post_meta( $standing, '_wpcpm_agr_state', true ),
	get_post_meta( $id, '_wpcpm_agr_state', true ),
), array( array(), 'accepted', 'revoked' ) );

$id                            = revoked_world();
$newer                         = seed_post( $rec_a, 'revoked', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-04-04' ) );
$_POST['wpcpm_agreement_post'] = $id;
ck( 'only the most recently revoked document may be put back', run( 'handle_reinstate' ), 'agreement-not-revoked' );
ck( 'and nothing was written', $GLOBALS['patched'], array() );

$_POST['wpcpm_agreement_post'] = $newer;
ck( 'while the newest one is', run( 'handle_reinstate' ), 'agreement-reinstated' );

$id      = revoked_world();
$outcome = run( 'handle_reinstate' );

ck( 'the outcome is the one the panel prints', $outcome, 'agreement-reinstated' );
ck( 'the nonce was keyed to the document', $GLOBALS['nonces'], array( 'wpcpm_agreement_reinstate_' . $id ) );
ck( 'Airtable was written first here too', array_slice( $GLOBALS['journal'], 0, 1 ), array( 'airtable' ) );
ck( 'one PATCH, putting the status back and touching nothing else', array( count( $GLOBALS['patched'] ), patched_cells() ), array( 1, array( 'Agreement Status' => 'Accepted' ) ) );
ck( 'the document is in force again, dated the day it came back', array(
	get_post_meta( $id, '_wpcpm_agr_state', true ),
	get_post_meta( $id, '_wpcpm_agr_decided_at', true ),
), array( 'accepted', gmdate( 'Y-m-d' ) ) );
ck( 'the option is written again, and says why', array(
	WPCPM_Institution_Agreement::option( $rec_a )['site_state'],
	WPCPM_Institution_Agreement::option( $rec_a )['airtable_status'],
), array( 'accepted', 'Accepted' ) );
ck( 'so the gate is open on this request, with no sync in between', WPCPM_Institution_Agreement::is_settled( $rec_a ), true );
ck( 'every member was told, once each, under the reinstatement\'s own id, the acceptance\'s until 1.122.22', mail_log(), array( 'agreement-reinstated to ola@example.edu', 'agreement-reinstated to bo@example.edu' ) );
ck( 'in the reinstated wording, saying nothing was lost meanwhile', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'put back in force' ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'open again' ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Nothing was removed while it was out of force' ),
), array( true, true, true ) );
ck( 'one audit row, on the manager ground', array(
	$GLOBALS['audit'][0]['kind'],
	$GLOBALS['audit'][0]['ground'],
	$GLOBALS['audit'][0]['evidence'],
), array( 'agreement_reinstate', 'manager', 'cache' ) );
ck( 'the lock was released', array_key_exists( 'wpcpm_agreement_lock_' . $rec_a, $GLOBALS['opts'] ), false );
ck( 'a second press finds nothing revoked to put back', run( 'handle_reinstate' ), 'agreement-not-revoked' );
ck( 'and wrote nothing further', count( $GLOBALS['patched'] ), 1 );

$id = revoked_world( 'legacy' );
run( 'handle_reinstate' );
ck( 'a legacy row goes back to On file rather than Accepted', patched_cells(), array( 'Agreement Status' => 'On file' ) );
ck( 'and settles on the route it settled on before', array(
	WPCPM_Institution_Agreement::is_settled( $rec_a ),
	WPCPM_Institution_Agreement::summary( $rec_a )['state'],
), array( true, 'on_file' ) );

// The one gap this handler cannot hold, exactly as `handle_accept()` has it: it lets go
// before the rebuild, which takes the same lock, so a sync working through this record gets
// in and the rebuild skips. The reinstatement itself has landed and the gate is still shut,
// which is what the manager has to be told rather than "the account is open".
$id                     = revoked_world();
$GLOBALS['lock_claims'] = 0;
$GLOBALS['lock_steal']  = 2;
$outcome                = run( 'handle_reinstate' );

ck( 'a rebuild that finds the lock held is not reported as an open account', $outcome, 'agreement-later' );
ck( 'the reinstatement itself stands', array( count( $GLOBALS['patched'] ), get_post_meta( $id, '_wpcpm_agr_state', true ) ), array( 1, 'accepted' ) );
ck( 'the gate is shut until the next sync writes the option', WPCPM_Institution_Agreement::is_settled( $rec_a ), false );
ck( 'and every member was told all the same', mail_log(), array( 'agreement-reinstated to ola@example.edu', 'agreement-reinstated to bo@example.edu' ) );

// 1.123.102, Part B: a school whose stage is outside the active stages is not reinstated, from any form, in either mode:
// reinstated, the next institutions sync would close it again. Refused under the lock, before anything is written or sent.
/**
 * The revoked world with the school at a stage, the setting on or off, then a press of Reinstate.
 *
 * @param string $stage   The school's stage in the index.
 * @param bool   $on_site Whether the site keeps the record.
 * @return array The outcome, the PATCHes, the journal, the audit rows, the mail, the document's state, the gate, the lock.
 */
function reinstate_at_stage( $stage, $on_site ) {
	$id = revoked_world();

	$GLOBALS['settings']['institutions_on_site']            = $on_site;
	$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['stage']    = $stage;
	WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
	$GLOBALS['journal'] = array();
	$GLOBALS['patched'] = array();

	$outcome = run( 'handle_reinstate' );
	$result  = array( $outcome, $GLOBALS['patched'], $GLOBALS['journal'], $GLOBALS['audit'], $GLOBALS['mail'], get_post_meta( $id, '_wpcpm_agr_state', true ), WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ) );

	unset( $GLOBALS['settings']['institutions_on_site'] );

	return $result;
}

$b_refused = array( 'agreement-reinstate-left', array(), array(), array(), array(), 'revoked', false, false );
ck( 'B1: Airtable mode, a school at Not Moving Forward is refused in its own outcome: no PATCH, nothing journaled, no audit row, no mail, the document still revoked, the gate shut, the lock let go', reinstate_at_stage( 'Not Moving Forward', false ), $b_refused );
ck( 'B1: and once the site keeps the record the same', reinstate_at_stage( 'Not Moving Forward', true ), $b_refused );
ck( 'B1: a stage the list does not name at all is outside it too, in both modes', array( reinstate_at_stage( 'Paused', false )[0], reinstate_at_stage( 'Paused', true )[0] ), array( 'agreement-reinstate-left', 'agreement-reinstate-left' ) );
ck( 'B1: a school at an active stage is still reinstated, in both modes', array( reinstate_at_stage( 'Agreement Sent', false )[0], reinstate_at_stage( 'Agreement Sent', true )[0] ), array( 'agreement-reinstated', 'agreement-reinstated' ) );
ck( 'B1: and so is a school with no stage, which has not left the pipeline', array( reinstate_at_stage( '', false )[0], reinstate_at_stage( '  ', true )[0] ), array( 'agreement-reinstated', 'agreement-reinstated' ) );
$b_standing = revoked_world();
seed_post( $rec_a, 'accepted', 'own', array( WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-03-03' ) );
$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['stage'] = 'SPAM';
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
ck( 'B1: an agreement that already stands is said first, as before: the stage is asked after it', run( 'handle_reinstate' ), 'agreement-reinstate-standing' );
// Round 3, V4: the one rule answers which of the two reasons stops a reinstatement: a stage outside the active ones, or a
// school the site's list does not hold (the revoke phase closes that one too); an empty stage on a listed school is inside.
$GLOBALS['index_rows']['recCCCCCCCCCCCCC3'] = array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => 'recCCCCCCCCCCCCC3', 'name' => 'Escola Exemplo', 'stage' => '' ) );
$GLOBALS['index_rows']['recDDDDDDDDDDDDD4'] = array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => 'recDDDDDDDDDDDDD4', 'name' => 'Colegio Exemplo', 'stage' => 'Confirmed' ) );
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
ck( 'V4: the one rule names the reason and the stage: outside, unlisted, and nothing for an empty stage or an active one', array(
	WPCPM_Institution_Agreement::reinstate_block( 'recAAAAAAAAAAAAA1' ),
	WPCPM_Institution_Agreement::reinstate_block( 'recZZZZZZZZZZZZZ9' ),
	WPCPM_Institution_Agreement::reinstate_block( 'recCCCCCCCCCCCCC3' ),
	WPCPM_Institution_Agreement::reinstate_block( 'recDDDDDDDDDDDDD4' ),
), array(
	array( 'reason' => 'left', 'stage' => 'SPAM' ),
	array( 'reason' => 'unlisted', 'stage' => '' ),
	array( 'reason' => '', 'stage' => '' ),
	array( 'reason' => '', 'stage' => 'Confirmed' ),
) );
/**
 * The revoked world with the school gone from the site's list, then a press of Reinstate.
 *
 * @param bool $on_site Whether the site keeps the record.
 * @return array As reinstate_at_stage().
 */
function reinstate_unlisted( $on_site ) {
	$id = revoked_world();

	$GLOBALS['settings']['institutions_on_site'] = $on_site;
	unset( $GLOBALS['index_rows']['recAAAAAAAAAAAAA1'] );
	WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
	$GLOBALS['journal'] = array();
	$GLOBALS['patched'] = array();

	$outcome = run( 'handle_reinstate' );
	$result  = array( $outcome, $GLOBALS['patched'], $GLOBALS['journal'], $GLOBALS['audit'], $GLOBALS['mail'], get_post_meta( $id, '_wpcpm_agr_state', true ), WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), array_key_exists( 'wpcpm_agreement_lock_recAAAAAAAAAAAAA1', $GLOBALS['opts'] ) );

	unset( $GLOBALS['settings']['institutions_on_site'] );

	return $result;
}
$v4_refused = array( 'agreement-reinstate-unlisted', array(), array(), array(), array(), 'revoked', false, false );
ck( 'V4: a school the site\'s list no longer holds is refused in its own outcome, with setting off and on: no PATCH, nothing journaled, no audit row, no mail, the document still revoked, the lock let go', array( reinstate_unlisted( false ), reinstate_unlisted( true ) ), array( $v4_refused, $v4_refused ) );

/* ---- what the two handlers are, read from the source --------------------- */

echo "\n=== Revoke and reinstate, read from the source ===\n";

$phase4_src = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' );
$revoke     = method_body( $phase4_src, 'handle_revoke' );
$reinstate  = method_body( $phase4_src, 'handle_reinstate' );

foreach ( array( 'ACTION_REVOKE', 'ACTION_REINSTATE' ) as $action ) {
	ck( $action . ' is wired to admin_post_', false !== strpos( method_body( $phase4_src, 'init' ), "'admin_post_' . self::" . $action ), true );
}

// The order in the one handler on this page that takes access away is a property of the
// text rather than of any one run, so it is asserted against the file.
ck( 'revoke decides before it touches Airtable', strpos( $revoke, 'WPCPM_Institution_Policy::decide' ) < strpos( $revoke, 'self::write_base(' ), true );
ck( 'and writes Airtable before it deletes the option', strpos( $revoke, 'self::write_base(' ) < strpos( $revoke, 'delete_option' ), true );
ck( 'the option is deleted once and never rewritten', array( substr_count( $revoke, 'delete_option' ), strpos( $revoke, 'self::rebuild(' ) ), array( 1, false ) );
ck( 'and the stage is not touched, because the plugin does not guess Not Moving Forward', array(
	strpos( $revoke, 'STAGE_CONFIRMED' ),
	strpos( $revoke, '$fields[\'stage\']' ),
), array( false, false ) );
ck( 'reinstate decides before it touches Airtable too', strpos( $reinstate, 'WPCPM_Institution_Policy::decide' ) < strpos( $reinstate, 'self::write_base(' ), true );
ck( 'and leaves the stage alone as well', strpos( $reinstate, '$fields[\'stage\']' ), false );

foreach ( array( 'handle_revoke', 'handle_reinstate' ) as $handler ) {
	$body_now = method_body( $phase4_src, $handler );
	ck( $handler . '() reads the state again once the lock is its own', strpos( $body_now, 'self::lock(' ) < strrpos( $body_now, 'self::document_in_state( $post_id' ), true );
}

/* ---- the queue ---------------------------------------------------------- */

echo "\n=== awaiting_review() and review_facts(): the queue, oldest first ===\n";

reset_world();
seed_index( $rec_a, 'Universidad Example' );
seed_index( $rec_b, 'Politechnika Example' );
$GLOBALS['members'][ $rec_a ] = array( 4, 5 );
$GLOBALS['users'][4]          = new WP_User( 4, 'Ola Member', 'ola@example.edu' );
$GLOBALS['users'][5]          = new WP_User( 5, 'Bo Nowak', 'bo@example.edu' );

// `seed_post()` stands a document up under author 7, the way an uploader's post carries the
// account that uploaded it; the checklist reads the name from there.
$GLOBALS['users'][7] = new WP_User( 7, 'Ola Member', 'ola@example.edu' );

$first  = seed_post( $rec_a, 'submitted', 'template', array(
	WPCPM_Institution_Agreement::META_FILE             => array( 'path' => '2026/one.pdf', 'size' => 240128, 'sha256' => str_repeat( 'c', 64 ) ),
	WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04',
	WPCPM_Institution_Agreement::META_NAME_ON_DOCUMENT => 'Universidad Example Sede Central',
	WPCPM_Institution_Agreement::META_ORIGINAL_NAME    => 'Umowa podpisana.pdf',
	WPCPM_Institution_Agreement::META_FLAGS            => array( '/JavaScript', '/OpenAction' ),
) );
$second = seed_post( $rec_b, 'submitted', 'own' );
seed_post( $rec_a, 'accepted', 'template' );
seed_post( $rec_b, 'withdrawn', 'own' );
seed_post( $rec_a, 'generated', 'template' );

ck( 'the queue is every document in review, across every institution, oldest first', WPCPM_Institution_Agreement::awaiting_review(), array( $first, $second ) );

$facts = WPCPM_Institution_Agreement::review_facts( $first );

ck( 'the checklist reads the institution from the index, not from the post', array( $facts['institution'], $facts['institution_name'] ), array( $rec_a, 'Universidad Example' ) );
ck( 'and the two names it has to compare', array( $facts['name_on_document'], $facts['template_version'], $facts['kind'] ), array( 'Universidad Example Sede Central', '2025-11-04', 'template' ) );
ck( 'who uploaded it, when, and how big it is', array( $facts['uploaded_by'], $facts['uploaded_at'], $facts['size'] ), array( 'Ola Member', substr( get_post( $first )->post_date, 0, 10 ), 240128 ) );
ck( 'what the scan noticed', $facts['flags'], array( '/JavaScript', '/OpenAction' ) );
ck( 'how many people an acceptance would email', $facts['members'], 2 );
ck( 'and no path to the file anywhere in it', false === strpos( wp_json_encode( $facts ), '2026/one.pdf' ), true );
ck( 'a post that is not ours answers with nothing to print', WPCPM_Institution_Agreement::review_facts( 999999 ), array() );

reset_world();
ck( 'an empty queue is an empty list', WPCPM_Institution_Agreement::awaiting_review(), array() );

/* ---- the discard cron --------------------------------------------------- */

echo "\n=== discard(): the files nobody is waiting on, and only those (T11) ===\n";

/**
 * An agreement post in a given state whose decision was made a given number of days ago.
 *
 * @param string $record Institutions record ID.
 * @param string $state  A STATE_* value.
 * @param int    $days   How long ago it was decided.
 * @param string $path   Where its file is, or '' for none.
 * @return int Post ID.
 */
function aged_post( $record, $state, $days, $path = '' ) {
	$meta = array( WPCPM_Institution_Agreement::META_DECIDED_AT => gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) ) );

	if ( '' !== $path ) {
		$meta[ WPCPM_Institution_Agreement::META_FILE ] = array( 'path' => $path, 'size' => 10, 'sha256' => str_repeat( 'd', 64 ) );
		$GLOBALS['files'][ $path ]                      = '%PDF-1.4 aged';
	}

	return seed_post( $record, $state, 'own', $meta );
}

reset_world();
$old_withdrawn = aged_post( $rec_a, 'withdrawn', 40, '2026/withdrawn-old.pdf' );
$old_returned  = aged_post( $rec_a, 'returned', 31, '2026/returned-old.pdf' );
$new_withdrawn = aged_post( $rec_a, 'withdrawn', 29, '2026/withdrawn-new.pdf' );
$old_accepted  = aged_post( $rec_a, 'accepted', 400, '2026/accepted-old.pdf' );
$old_super     = aged_post( $rec_a, 'superseded', 400, '2026/superseded-old.pdf' );
$no_file       = aged_post( $rec_a, 'withdrawn', 90 );

ck( 'two files were forgotten', WPCPM_Institution_Agreement::discard(), 2 );
ck( 'and they are the withdrawn and returned ones past the setting, oldest first', $GLOBALS['forgotten'], array( '2026/withdrawn-old.pdf', '2026/returned-old.pdf' ) );
ck( 'the ones still inside it are untouched, and so is every accepted or superseded copy', array_keys( $GLOBALS['files'] ), array( '2026/withdrawn-new.pdf', '2026/accepted-old.pdf', '2026/superseded-old.pdf' ) );
ck( 'nothing points at bytes that are gone', array( get_post_meta( $old_withdrawn, '_wpcpm_agr_file', true ), get_post_meta( $old_returned, '_wpcpm_agr_file', true ) ), array( '', '' ) );
ck( 'every post is kept, so the history still reads', count( WPCPM_Institution_Agreement::posts_for( $rec_a ) ), 6 );
ck( 'and each one that lost a file says so', array_map( function ( $e ) { return $e['event']; }, get_post_meta( $old_withdrawn, '_wpcpm_agr_event' ) ), array( 'file discarded' ) );
ck( 'the system did it, not a person', get_post_meta( $old_withdrawn, '_wpcpm_agr_event' )[0]['actor'], 0 );
ck( 'a second run finds nothing left to do', WPCPM_Institution_Agreement::discard(), 0 );

reset_world();
$GLOBALS['settings']['agreement_discard_days'] = 7;
aged_post( $rec_a, 'withdrawn', 10, '2026/ten-days.pdf' );
aged_post( $rec_a, 'withdrawn', 5, '2026/five-days.pdf' );

ck( 'the setting is what decides, not the default', array( WPCPM_Institution_Agreement::discard(), array_keys( $GLOBALS['files'] ) ), array( 1, array( '2026/five-days.pdf' ) ) );

reset_world();
$GLOBALS['clock'] = time() - ( 60 * DAY_IN_SECONDS );
$undated          = seed_post( $rec_a, 'withdrawn', 'own', array( WPCPM_Institution_Agreement::META_FILE => array( 'path' => '2026/undated.pdf', 'size' => 10, 'sha256' => '' ) ) );
$GLOBALS['files']['2026/undated.pdf'] = '%PDF-1.4';
$GLOBALS['clock']                     = 1756700000;

ck( 'a row with no decision date falls back to when it arrived', array( WPCPM_Institution_Agreement::discard(), $GLOBALS['files'] ), array( 1, array() ) );

/* ---- and a backlog longer than one batch -------------------------------- */

// The three assertions the old query could not have passed. It read the two hundred newest
// withdrawn and returned rows, whatever state their files were in, so past two hundred such
// documents the oldest file was never reached and the next night read the same two hundred
// again: a retention rule that has quietly stopped retaining. One case per clause of the
// query that replaced it, each seeding more documents than one batch reads.

reset_world();
$ancient = aged_post( $rec_a, 'withdrawn', 400, '2026/ancient.pdf' );

for ( $i = 0; $i < WPCPM_Institution_Agreement::DISCARD_BATCH; $i++ ) {
	aged_post( $rec_a, 'returned', 60, sprintf( '2026/backlog-%03d.pdf', $i ) );
}

ck( 'a backlog longer than one batch is cleared in one run', WPCPM_Institution_Agreement::discard(), WPCPM_Institution_Agreement::DISCARD_BATCH + 1 );
ck( 'the oldest file went first, and none was left behind', array( $GLOBALS['forgotten'][0], get_post_meta( $ancient, '_wpcpm_agr_file', true ), $GLOBALS['files'] ), array( '2026/ancient.pdf', '', array() ) );
ck( 'and the run after it has nothing to do', WPCPM_Institution_Agreement::discard(), 0 );

reset_world();

for ( $i = 0; $i < WPCPM_Institution_Agreement::DISCARD_BATCH; $i++ ) {
	aged_post( $rec_a, 'withdrawn', 2, sprintf( '2026/recent-%03d.pdf', $i ) );
}

aged_post( $rec_a, 'returned', 90, '2026/behind-a-full-page.pdf' );

ck( 'a whole page of files still inside the window does not hide the one past it', WPCPM_Institution_Agreement::discard(), 1 );
ck( 'and it is the only one forgotten', $GLOBALS['forgotten'], array( '2026/behind-a-full-page.pdf' ) );
ck( 'every file still inside the window is where it was', count( $GLOBALS['files'] ), WPCPM_Institution_Agreement::DISCARD_BATCH );

reset_world();

for ( $i = 0; $i < WPCPM_Institution_Agreement::DISCARD_BATCH; $i++ ) {
	aged_post( $rec_a, 'withdrawn', 200 );
}

aged_post( $rec_a, 'returned', 90, '2026/behind-the-history.pdf' );
$GLOBALS['queries'] = array();

ck( 'a page of documents whose files went months ago does not hide one still on disk', WPCPM_Institution_Agreement::discard(), 1 );
ck( 'and nothing is holding bytes afterwards', $GLOBALS['files'], array() );
ck( 'the cron read one page, not one for every two hundred rows of history', count( $GLOBALS['queries'] ), 1 );

/* ---- the reminder cron -------------------------------------------------- */

echo "\n=== remind(): only when something is overdue, and once a day ===\n";

/**
 * Put a document in review that arrived a given number of days ago.
 *
 * @param string $record Institutions record ID.
 * @param int    $days   How long it has been waiting.
 * @return int Post ID.
 */
function waiting_post( $record, $days ) {
	$was              = $GLOBALS['clock'];
	$GLOBALS['clock'] = time() - ( $days * DAY_IN_SECONDS );
	$id               = seed_post( $record, 'submitted', 'template' );
	$GLOBALS['clock'] = $was;
	return $id;
}

reset_world();
seed_index( $rec_a, 'Universidad Example' );
$GLOBALS['managers'] = array( new WP_User( 1, 'Program Manager', 'pm@example.org' ), new WP_User( 2, 'Second Manager', 'two@example.org' ) );

ck( 'an empty queue sends nothing', WPCPM_Institution_Agreement::remind(), 0 );
ck( 'and does not stamp the day, so it can still send later today', get_option( 'wpcpm_agreement_reminded', '' ), '' );

waiting_post( $rec_a, 1 );
ck( 'something that arrived yesterday is not overdue', WPCPM_Institution_Agreement::remind(), 0 );
ck( 'nothing was sent', $GLOBALS['mail'], array() );

$overdue = waiting_post( $rec_a, 5 );
ck( 'once one is past the review window, every manager is told', WPCPM_Institution_Agreement::remind(), 2 );
ck( 'once each, in the digest', mail_log(), array( 'agreement-reminder to pm@example.org', 'agreement-reminder to two@example.org' ) );
ck( 'the subject counts them, and counts one as one', $GLOBALS['mail'][0]['subject'], '[WPCredits] 1 signed agreement is waiting for review' );
ck( 'the body names the institution, the date and the queue', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Universidad Example, uploaded ' . gmdate( 'Y-m-d', time() - ( 5 * DAY_IN_SECONDS ) ) ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'longer than the 3-day review window' ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'https://example.test/wp-admin/admin.php?page=wpcpm-institutions' ),
), array( true, true, true ) );
ck( 'and the day is stamped', get_option( 'wpcpm_agreement_reminded', '' ), gmdate( 'Y-m-d' ) );

$GLOBALS['mail'] = array();
ck( 'a second run the same day sends nothing', WPCPM_Institution_Agreement::remind(), 0 );
ck( 'not one message', $GLOBALS['mail'], array() );

update_option( 'wpcpm_agreement_reminded', gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), false );
ck( 'tomorrow it goes again, because the queue is still there', WPCPM_Institution_Agreement::remind(), 2 );

update_option( 'wpcpm_agreement_reminded', '', false );
$GLOBALS['mail'] = array();
update_post_meta( $overdue, WPCPM_Institution_Agreement::META_STATE, 'accepted' );
ck( 'once the overdue one is dealt with, the digest stops', WPCPM_Institution_Agreement::remind(), 0 );

update_option( 'wpcpm_agreement_reminded', '', false );
$GLOBALS['settings']['agreement_review_days'] = 1;
ck( 'the window is the setting, not the default', WPCPM_Institution_Agreement::remind(), 2 );

// A test institution's agreement is listed in the digest, with "(Test)" after its name, and left out of
// the count; when it is the only one waiting, the digest is still sent, and says none.
$GLOBALS['settings']['agreement_review_days'] = 3;
$test_rec = 'recTESTINSTITUT01';
reset_world();
seed_index( $rec_a, 'Universidad Example' );
seed_index( $test_rec, 'TEST - Example Institution' );
$GLOBALS['managers'] = array( new WP_User( 1, 'Program Manager', 'pm@example.org' ), new WP_User( 2, 'Second Manager', 'two@example.org' ) );
waiting_post( $rec_a, 5 );
waiting_post( $test_rec, 5 );
ck( 'a real and a test agreement waiting five days: the digest goes to both Administrators', WPCPM_Institution_Agreement::remind(), 2 );
ck( 'its subject counts the real one only', $GLOBALS['mail'][0]['subject'], '[WPCredits] 1 signed agreement is waiting for review' );
ck( 'and its body lists both, the test one with "(Test)"', array(
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Universidad Example, uploaded ' ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'TEST - Example Institution (Test), uploaded ' ),
	false !== strpos( $GLOBALS['mail'][0]['body'], 'Universidad Example (Test)' ),
), array( true, true, false ) );

reset_world();
seed_index( $test_rec, 'TEST - Example Institution' );
$GLOBALS['managers'] = array( new WP_User( 1, 'Program Manager', 'pm@example.org' ), new WP_User( 2, 'Second Manager', 'two@example.org' ) );
waiting_post( $test_rec, 5 );
ck( 'only the test one waiting: the digest is still sent to both Administrators', WPCPM_Institution_Agreement::remind(), 2 );
ck( 'saying none are waiting, and listing it', array( $GLOBALS['mail'][0]['subject'], false !== strpos( $GLOBALS['mail'][0]['body'], 'TEST - Example Institution (Test), uploaded ' ) ), array( '[WPCredits] 0 signed agreements are waiting for review', true ) );

// Its row gone from the index and remembered by the sync: named by its record ID, still a test.
reset_world();
update_option( WPCPM_Test_Institutions::OPTION, array( $test_rec ), false );
$GLOBALS['managers'] = array( new WP_User( 1, 'Program Manager', 'pm@example.org' ), new WP_User( 2, 'Second Manager', 'two@example.org' ) );
waiting_post( $test_rec, 5 );
ck( 'a test agreement whose index row is gone is still sent, counted as none, and listed by its record with "(Test)"', array( WPCPM_Institution_Agreement::remind(), $GLOBALS['mail'][0]['subject'], false !== strpos( $GLOBALS['mail'][0]['body'], $test_rec . ' (Test), uploaded ' ) ), array( 2, '[WPCredits] 0 signed agreements are waiting for review', true ) );
delete_option( WPCPM_Test_Institutions::OPTION );

/* ---- the base's spelling, and the hooks --------------------------------- */

echo "\n=== The new writes spell the base's words, and the hooks are registered ===\n";

ck( 'every Agreement Status this phase writes is a choice the base has',
	array_values( array_diff(
		array(
			WPCPM_Institution_Agreement::AIRTABLE_AWAITING,
			WPCPM_Institution_Agreement::AIRTABLE_RETURNED,
			WPCPM_Institution_Agreement::AIRTABLE_ACCEPTED,
			WPCPM_Institution_Agreement::AIRTABLE_REVOKED,
		),
		$fixture['choices']['Agreement Status']
	) ),
	array() );
ck( 'and every Agreement Kind',
	array_values( array_diff(
		array(
			WPCPM_Institution_Agreement::AIRTABLE_KIND_TEMPLATE,
			WPCPM_Institution_Agreement::AIRTABLE_KIND_OWN,
			WPCPM_Institution_Agreement::AIRTABLE_KIND_LEGACY,
		),
		$fixture['choices']['Agreement Kind']
	) ),
	array() );
ck( 'Confirmed is a stage the order knows', in_array( WPCPM_Institution_Agreement::STAGE_CONFIRMED, WPCPM_Institution_Agreement::STAGE_ORDER, true ), true );
ck( 'and it is not the last one, so a stage past it can exist to be left alone', WPCPM_Institution_Agreement::STAGE_CONFIRMED !== end( $order ), true );

$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' );
$init   = method_body( $source, 'init' );

foreach ( array( 'ACTION_UPLOAD', 'ACTION_DOWNLOAD', 'ACTION_ACCEPT', 'ACTION_RETURN', 'ACTION_WITHDRAW' ) as $action ) {
	ck( $action . ' is wired to admin_post_', false !== strpos( $init, "'admin_post_' . self::" . $action ), true );
}

ck( 'download is the only action a signed-out request may reach', array(
	substr_count( $init, "'admin_post_nopriv_'" ),
	false !== strpos( $init, "'admin_post_nopriv_' . self::ACTION_DOWNLOAD" ),
), array( 1, true ) );
ck( 'both crons are hooked here, and neither is scheduled here', array(
	false !== strpos( $init, 'self::CRON_DISCARD' ),
	false !== strpos( $init, 'self::CRON_REMINDERS' ),
	false !== strpos( $source, 'wp_schedule_event' ),
), array( true, true, false ) );
ck( 'the upload checks that the file came from this request', false !== strpos( method_body( $source, 'arrived_by_post' ), 'is_uploaded_file( $path )' ), true );

$upload = method_body( $source, 'handle_upload' );

// The order of the six is the security design, and it is a property of the text.
ck( 'the ceiling is claimed before the file is looked at', strpos( $upload, 'WPCPM_Ceiling::claim' ) < strpos( $upload, 'self::uploaded_file()' ), true );
ck( 'and every check runs before anything is stored', array(
	strpos( $upload, 'WPCPM_Pdf_Check::named_pdf' ) < strpos( $upload, 'WPCPM_Private_Files::store' ),
	strpos( $upload, 'WPCPM_Pdf_Check::has_magic' ) < strpos( $upload, 'WPCPM_Private_Files::store' ),
	strpos( $upload, 'self::mime_of' ) < strpos( $upload, 'WPCPM_Private_Files::store' ),
	strpos( $upload, 'self::inspect_pdf' ) < strpos( $upload, 'WPCPM_Private_Files::store' ),
), array( true, true, true, true ) );
ck( 'and the fence before the ceiling', strpos( $upload, 'WPCPM_Institution_Policy::decide' ) < strpos( $upload, 'WPCPM_Ceiling::claim' ), true );


/* ---- nothing in the option is prose ------------------------------------- */

echo "\n=== The option holds no prose ===\n";

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive, array( 'accepted_by' => 'A Person', 'kind' => 'Legacy' ) ) );
ck( 'the option has exactly the contract keys', array_keys( $option ), array( 'v', 'settled', 'site_state', 'airtable_status', 'kind', 'agreement_id', 'pending_id', 'generated_id', 'accepted_at', 'drive_url', 'updated' ) );
ck( 'the name typed into Accepted By reaches neither the option nor the post',
    array( strpos( serialize( $option ), 'A Person' ), strpos( serialize( $GLOBALS['pmeta'] ), 'A Person' ) ), array( false, false ) );

$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' );
ck( 'every option write is non-autoloaded', preg_match_all( '/update_option\(/', $source ), preg_match_all( '/update_option\([^;]*?,\s*false\s*\);/s', $source ) );
ck( 'no institution ID is compared with === in the class', preg_match( '/===\s*\$record_id|\$record_id\s*===/', $source ), 0 );
ck( 'no em dash or en dash anywhere in the class', preg_match( '/[\x{2013}\x{2014}]/u', $source ), 0 );

echo "\n=== Documents by state, newest first ===\n";

// Seed two returned and one revoked document for two institutions, with modified times a
// minute apart, the way the suite's other seeds do (use its existing seeding helper if it
// has one; otherwise wp_insert_post() + update_post_meta() with META_INSTITUTION and
// META_STATE, and set post_modified_gmt on the stored post object).
$r_old = wp_insert_post( array( 'post_type' => WPCPM_Institution_Agreement::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Returned, older' ) );
update_post_meta( $r_old, WPCPM_Institution_Agreement::META_INSTITUTION, 'recINSTA000000001' );
update_post_meta( $r_old, WPCPM_Institution_Agreement::META_STATE, WPCPM_Institution_Agreement::STATE_RETURNED );
$GLOBALS['posts'][ $r_old ]->post_modified_gmt = '2026-09-01 10:00:00';
$r_new = wp_insert_post( array( 'post_type' => WPCPM_Institution_Agreement::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Returned, newer' ) );
update_post_meta( $r_new, WPCPM_Institution_Agreement::META_INSTITUTION, 'recINSTB000000002' );
update_post_meta( $r_new, WPCPM_Institution_Agreement::META_STATE, WPCPM_Institution_Agreement::STATE_RETURNED );
$GLOBALS['posts'][ $r_new ]->post_modified_gmt = '2026-09-02 10:00:00';
$v_one = wp_insert_post( array( 'post_type' => WPCPM_Institution_Agreement::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Revoked' ) );
update_post_meta( $v_one, WPCPM_Institution_Agreement::META_INSTITUTION, 'recINSTA000000001' );
update_post_meta( $v_one, WPCPM_Institution_Agreement::META_STATE, WPCPM_Institution_Agreement::STATE_REVOKED );

ck( 'returned documents, newest first', WPCPM_Institution_Agreement::in_state( WPCPM_Institution_Agreement::STATE_RETURNED ), array( $r_new, $r_old ) );
ck( 'revoked documents', WPCPM_Institution_Agreement::in_state( WPCPM_Institution_Agreement::STATE_REVOKED ), array( $v_one ) );
ck( 'the limit caps the list', WPCPM_Institution_Agreement::in_state( WPCPM_Institution_Agreement::STATE_RETURNED, 1 ), array( $r_new ) );
ck( 'a state the class does not know is nobody', WPCPM_Institution_Agreement::in_state( 'lost' ), array() );
ck( 'awaiting_review() is unchanged by the new reader: it lists submitted only', in_array( $r_new, WPCPM_Institution_Agreement::awaiting_review(), true ), false );

echo "\n=== The retry finishes an Airtable write the base refused, on the next sync run ===\n";

// `META_AIRTABLE_PENDING` was write-only from the day the module shipped: an upload or a
// generate that met an unreachable base marked the document rather than failing the
// institution's action, and nothing ever read the mark back. The base stayed wrong until a
// person noticed. Everything below is about the sync run after.
reset_world();
$GLOBALS['clock']    = 1756700000;
$GLOBALS['users'][9] = new WP_User( 9, 'A Manager', 'administrator@example.test' );
$cols                = WPCPM_Institutions_Sync::fields();
$retry_day           = gmdate( 'Y-m-d', 1756700000 );

$rec_r   = 'recRETRYAAAAAAAA1';
$waiting = seed_post( $rec_r, WPCPM_Institution_Agreement::STATE_SUBMITTED, WPCPM_Institution_Agreement::KIND_OWN, array( WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1 ) );

$GLOBALS['airtable'] = new WP_Error( 'wpcpm_airtable_http', 'The base could not be reached.' );
ck( 'a run with the base still down clears nothing and keeps the mark',
    array( WPCPM_Institution_Agreement::retry_airtable(), (int) get_post_meta( $waiting, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, true ) ), array( 0, 1 ) );
ck( 'and it asked once rather than giving up before it tried', count( $GLOBALS['patched'] ), 1 );

$GLOBALS['airtable'] = null;
$GLOBALS['patched']  = array();
ck( 'the next run clears the mark and answers with the count',
    array( WPCPM_Institution_Agreement::retry_airtable(), (string) get_post_meta( $waiting, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, true ) ), array( 1, '' ) );
ck( 'one PATCH, naming the record', array( count( $GLOBALS['patched'] ), $GLOBALS['patched'][0][1][0]['id'] ), array( 1, $rec_r ) );
ck( 'carrying the cells T3 writes while one waits, through the sync\'s field map', patched_cells(), array(
	$cols['agr_status']       => 'Awaiting review',
	$cols['agr_kind']         => 'Institution-specific',
	$cols['agr_submitted_on'] => $retry_day,
) );
ck( 'and a run with nothing owed writes nothing at all',
    array( WPCPM_Institution_Agreement::retry_airtable(), count( $GLOBALS['patched'] ) ), array( 0, 1 ) );

// The mark outlives the request that left it, and nothing deletes it on the way through
// acceptance: a document marked as an upload can be accepted before the retry ever runs. The
// base wants what is true now, which is T5's cells, not the upload's.
$rec_s    = 'recRETRYBBBBBBBB2';
$accepted = seed_post( $rec_s, WPCPM_Institution_Agreement::STATE_ACCEPTED, WPCPM_Institution_Agreement::KIND_TEMPLATE, array(
	WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1,
	WPCPM_Institution_Agreement::META_DECIDED_BY       => 9,
	WPCPM_Institution_Agreement::META_DECIDED_AT       => '2026-09-04',
	WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04',
) );
$GLOBALS['patched'] = array();
ck( 'an accepted document is written as accepted, from the post rather than from the acting user', array( WPCPM_Institution_Agreement::retry_airtable(), patched_cells() ), array( 1, array(
	$cols['agr_status']      => 'Accepted',
	$cols['agr_kind']        => 'Program template',
	$cols['agr_accepted_on'] => '2026-09-04',
	$cols['agr_accepted_by'] => 'A Manager',
	$cols['agr_template']    => '2025-11-04',
) ) );
ck( 'and the option is rebuilt from what was written, so the gate opens without a sync',
    WPCPM_Institution_Agreement::is_settled( $rec_s ), true );
ck( 'the mark is gone', (string) get_post_meta( $accepted, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, true ), '' );

// T7's row: the base's `Agreement Document` and `Agreement Signed On` are the site's to say,
// and `Agreement Template Version` is not, because T7 never writes it.
$rec_t  = 'recRETRYCCCCCCCC3';
$legacy = seed_post( $rec_t, WPCPM_Institution_Agreement::STATE_ACCEPTED, WPCPM_Institution_Agreement::KIND_LEGACY, array(
	WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1,
	WPCPM_Institution_Agreement::META_DECIDED_BY       => 9,
	WPCPM_Institution_Agreement::META_DECIDED_AT       => '2026-08-30',
	WPCPM_Institution_Agreement::META_SIGNED_ON        => '2026-08-28',
	WPCPM_Institution_Agreement::META_DRIVE_URL        => 'https://drive.google.com/drive/folders/abcdef',
	WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04',
) );
$GLOBALS['patched'] = array();
ck( 'a legacy row is written as T7 writes it, and its template version is left alone', array( WPCPM_Institution_Agreement::retry_airtable(), patched_cells() ), array( 1, array(
	$cols['agr_status']      => 'On file',
	$cols['agr_kind']        => 'Legacy',
	$cols['agr_accepted_on'] => '2026-08-30',
	$cols['agr_accepted_by'] => 'A Manager',
	$cols['agr_document']    => 'https://drive.google.com/drive/folders/abcdef',
	$cols['agr_signed_on']   => '2026-08-28',
) ) );

// T10: a replacement uploaded while an agreement stands owes the base one date and nothing
// else, so the accepted cells carry it rather than the awaiting status the upload never sent.
$replacement        = seed_post( $rec_t, WPCPM_Institution_Agreement::STATE_SUBMITTED, WPCPM_Institution_Agreement::KIND_OWN, array( WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1 ) );
$GLOBALS['patched'] = array();
ck( 'a replacement waiting beside an agreement in force adds its date and moves no status', array( WPCPM_Institution_Agreement::retry_airtable(), patched_cells()[ $cols['agr_status'] ], patched_cells()[ $cols['agr_submitted_on'] ] ),
    array( 1, 'On file', gmdate( 'Y-m-d', $GLOBALS['clock'] - 60 ) ) );

// T2: a generated template whose PATCH failed. The status is written only over a status the
// base has not moved past, which is the rule the generate route itself keeps.
$rec_u     = 'recRETRYDDDDDDDD4';
$generated = seed_post( $rec_u, WPCPM_Institution_Agreement::STATE_GENERATED, WPCPM_Institution_Agreement::KIND_TEMPLATE, array(
	WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1,
	WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04',
) );
$GLOBALS['patched'] = array();
ck( 'a generated template is written as T2 writes it', array( WPCPM_Institution_Agreement::retry_airtable(), patched_cells() ), array( 1, array(
	$cols['agr_kind']     => 'Program template',
	$cols['agr_template'] => '2025-11-04',
	$cols['agr_status']   => 'Template generated',
) ) );

update_post_meta( $generated, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, 1 );
WPCPM_Institution_Agreement::rebuild( $rec_u, block( 'Awaiting review' ) );
$GLOBALS['patched'] = array();
ck( 'and over a status further along, the kind and the version go without it', array( WPCPM_Institution_Agreement::retry_airtable(), patched_cells() ), array( 1, array(
	$cols['agr_kind']     => 'Program template',
	$cols['agr_template'] => '2025-11-04',
) ) );

// The same rule where the option is not there to be read at all: a revoke deletes it, and so
// does the sync's own gate lock-down. An absent status counts as open, so the option alone
// would send `Template generated` over the `Accepted` the base is holding, which is the one
// move T2 exists to refuse. The pipeline index outlives the option and carries what the last
// sync read, and that is what T2's own reader falls back to.
$rec_w                           = 'recRETRYFFFFFFFF6';
$GLOBALS['index_rows'][ $rec_w ] = array_merge( WPCPM_Institutions_Index::empty_row(), array(
	'record_id' => $rec_w,
	'name'      => 'Universidad Example',
	'stage'     => 'Confirmed',
	'agreement' => array( 'status' => 'Accepted' ),
) );
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );

$optionless         = seed_post( $rec_w, WPCPM_Institution_Agreement::STATE_GENERATED, WPCPM_Institution_Agreement::KIND_TEMPLATE, array(
	WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1,
	WPCPM_Institution_Agreement::META_TEMPLATE_VERSION => '2025-11-04',
) );
$GLOBALS['patched'] = array();
ck( 'with no option to read, the status the index carries still keeps the row from moving back', array(
	WPCPM_Institution_Agreement::option( $rec_w ),
	WPCPM_Institution_Agreement::retry_airtable(),
	patched_cells(),
	(string) get_post_meta( $optionless, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, true ),
), array( null, 1, array(
	$cols['agr_kind']     => 'Program template',
	$cols['agr_template'] => '2025-11-04',
), '' ) );

// And the option the retry left behind says what the base says. An empty `airtable_status`
// counts as open, so a row rebuilt from an absent option would hand the next generate the
// green light to send `Template generated` over this `Accepted`, one run after the retry
// refused to send it. The status is recorded, and it settles nothing: a generated document is
// not a settled site state.
$rebuilt_w = WPCPM_Institution_Agreement::option( $rec_w );
ck( 'and the option it wrote carries that status rather than an empty one, without settling', array(
	is_array( $rebuilt_w ) ? $rebuilt_w['airtable_status'] : $rebuilt_w,
	is_array( $rebuilt_w ) ? $rebuilt_w['settled'] : $rebuilt_w,
), array( 'Accepted', false ) );

// A mark on a document whose institution is not a record at all: there is nothing to write
// to, so the mark is not a write that is owed. It goes, or it is read again on every run.
$orphan             = seed_post( 'recSHORT', WPCPM_Institution_Agreement::STATE_SUBMITTED, WPCPM_Institution_Agreement::KIND_OWN, array( WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1 ) );
$GLOBALS['patched'] = array();
ck( 'a mark that names no record is dropped without a write', array( WPCPM_Institution_Agreement::retry_airtable(), $GLOBALS['patched'], (string) get_post_meta( $orphan, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, true ) ),
    array( 0, array(), '' ) );

// Every document this institution had was withdrawn, and no path in the class writes a cell
// for that: the mark is owed nothing, and clearing it is the honest end of it.
$rec_v              = 'recRETRYEEEEEEEE5';
$gone               = seed_post( $rec_v, WPCPM_Institution_Agreement::STATE_WITHDRAWN, WPCPM_Institution_Agreement::KIND_OWN, array( WPCPM_Institution_Agreement::META_AIRTABLE_PENDING => 1 ) );
$GLOBALS['patched'] = array();
ck( 'a mark left on a withdrawn document is dropped without a write', array( WPCPM_Institution_Agreement::retry_airtable(), $GLOBALS['patched'], (string) get_post_meta( $gone, WPCPM_Institution_Agreement::META_AIRTABLE_PENDING, true ) ),
    array( 0, array(), '' ) );

$retry_src = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' );
// Whitespace collapsed, because the alignment of an array is the formatter's business and
// these four arguments are the query's.
$retry = preg_replace( '/\s+/', ' ', method_body( $retry_src, 'retry_airtable' ) );
ck( 'it reads a bounded page of marked documents, by the mark alone', array(
	false !== strpos( $retry, "'post_status' => 'any'" ),
	false !== strpos( $retry, "'numberposts' => 50" ),
	false !== strpos( $retry, "'fields' => 'ids'" ),
	false !== strpos( $retry, "'meta_key' => self::META_AIRTABLE_PENDING" ),
), array( true, true, true, true ) );

$sync_src = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php' );
ck( 'the institutions sync, which runs every three hours, is what calls it, behind a guard', array(
	false !== strpos( $sync_src, "method_exists( 'WPCPM_Institution_Agreement', 'retry_airtable' )" ),
	false !== strpos( method_body( $sync_src, 'phase_revoke' ), 'self::retry_agreements( $state )' ),
), array( true, true ) );

echo "\n=== The return and revoke mails read the note as it was typed ===\n";

// A mail is plain text. The cleaner writes a "<" that opens no tag as `&lt;`, and each quote mark
// and ampersand after it as an entity, so a note stored that way would reach the institution
// saying `&lt;` and `&quot;`. Both mails read it back to what was typed (`mail_text()`); the
// document keeps the note as stored. Neither subject carries any typed text.
$mailed_note = "Clause 8 < 12 & \"up\" is not the program's, see 'page 4'.\r\nPlease change it.";

$id                            = review_world();
$_POST['wpcpm_agreement_note'] = $mailed_note;
ck( 'a return with such a note goes through, the note kept as the cleaner left it', array( run( 'handle_return' ), get_post_meta( $id, '_wpcpm_agr_note', true ) ), array( 'agreement-returned', sanitize_textarea_field( $mailed_note ) ) );
ck( 'and each member\'s mail reads it as typed, with no entity in the body or the subject', array(
	count( $GLOBALS['mail'] ),
	false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', "\r\n\r\n" . $mailed_note . "\r\n\r\n" ),
	preg_match( '/&(lt|gt|amp|quot|#0?39);/', ( $GLOBALS['mail'][0]['body'] ?? '' ) . ( $GLOBALS['mail'][1]['body'] ?? '' ) ),
	$GLOBALS['mail'][0]['subject'] ?? '',
), array( 2, true, 0, '[WPCredits] Your signed agreement needs a change' ) );

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = $mailed_note;
ck( 'a revocation with such a note goes through, the note kept as the cleaner left it', array( run( 'handle_revoke' ), get_post_meta( $id, '_wpcpm_agr_note', true ) ), array( 'agreement-revoked', sanitize_textarea_field( $mailed_note ) ) );
ck( 'and its mail reads it as typed, with no entity in the body or the subject', array(
	count( $GLOBALS['mail'] ),
	false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', "\r\n\r\n" . $mailed_note . "\r\n\r\n" ),
	preg_match( '/&(lt|gt|amp|quot|#0?39);/', ( $GLOBALS['mail'][0]['body'] ?? '' ) . ( $GLOBALS['mail'][1]['body'] ?? '' ) ),
	$GLOBALS['mail'][0]['subject'] ?? '',
), array( 2, true, 0, '[WPCredits] Your agreement has been revoked' ) );

echo "\n=== A note and a version keep their backslashes ===\n";

// Post meta unslashes what it is handed, as core's does, and what reaches these writes is
// unslashed already: a note read from the form, the version the base holds. Each keeps a
// backslash only when it is written as a slashed copy.
$typed_note    = 'Page 3 is in C:\drafts\scans, two \\\\ in a row, and the rector\'s "final" copy.';
$typed_version = 'v2 C:\drafts, two \\\\ in a row, "final"';

$id                            = review_world();
$_POST['wpcpm_agreement_note'] = $typed_note;
ck( 'a return with a note holding backslashes goes through', run( 'handle_return' ), 'agreement-returned' );
ck( 'and the note is kept exactly as typed', get_post_meta( $id, '_wpcpm_agr_note', true ), $typed_note );

$id                            = settled_world();
$_POST['wpcpm_agreement_note'] = $typed_note;
ck( 'a revocation with one goes through', run( 'handle_revoke' ), 'agreement-revoked' );
ck( 'and its note is kept exactly as typed', get_post_meta( $id, '_wpcpm_agr_note', true ), $typed_note );

reset_world();
$option = WPCPM_Institution_Agreement::rebuild( $rec_a, block( 'On file', $drive, array( 'kind' => 'Legacy', 'template_version' => $typed_version ) ) );
ck( 'a legacy row from the base keeps the template version it holds exactly', get_post_meta( $option['agreement_id'], '_wpcpm_agr_template_version', true ), $typed_version );

/* ---- a decision made on the Administrator Dashboard comes back to its card -- */

echo "\n=== A decision posted from the Administrator Dashboard comes back to its card ===\n";

// The real way back, loaded only here, so every check above ran as it always has; and that page at
// its contract, its address.
if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';

if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
	/** The Administrator Dashboard at its contract: the address a decision's way back names. */
	class WPCPM_Administrators_Dashboard {
		public static function card_url( $card, $item = '' ) { require_once __DIR__ . '/stubs/card-url.php'; return wpcpm_test_card_url( self::page_url(), $card, $item ); }
		/** @return string */
		public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
	}
}

/**
 * Run a handler and say where it sent the browser, with the outcome slug it flashed.
 *
 * @param string $method The handler to call.
 * @return string[]
 */
function landed( $method ) {
	unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] );

	try {
		call_user_func( array( 'WPCPM_Institution_Agreement', $method ) );
	} catch ( Exception $e ) {
		return array( 0 === strpos( $e->getMessage(), 'redirect: ' ) ? substr( $e->getMessage(), 10 ) : $e->getMessage(), flashed() );
	}

	return array( 'no exit', flashed() );
}

// The Administrator Dashboard's forms post its way back, and the page is where the press came from:
// a browser sends the page's address without the card's anchor, so the referer alone lands on the
// page with the card folded once its last document is decided.
$to_the_card = array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'agreements' );
$the_card    = 'https://example.test/administrator-dashboard/#wpcpm-agreements';
$the_page    = 'https://example.test/administrator-dashboard/';
// The queue on the Institutions screen, an address other than the handler's own fallback, so the
// press that came from it is seen to go back there.
$the_screen  = 'https://example.test/wp-admin/admin.php?page=wpcpm-institutions&tab=queue';
// The Agreements tab's Revoked agreements card posts no Return field: the press comes back to the tab.
$the_tab     = 'https://example.test/wp-admin/admin.php?page=wpcpm-institutions&tab=agreements';
$lands       = array();

review_world();
$GLOBALS['referer'] = $the_page;
$_POST              = array_merge( $_POST, $to_the_card );
$lands['accepted']  = landed( 'handle_accept' );

review_world();
$GLOBALS['referer'] = $the_page;
$_POST              = array_merge( $_POST, $to_the_card, array( 'wpcpm_agreement_note' => 'Page 3 is not signed; please send the corrected copy.' ) );
$lands['returned']  = landed( 'handle_return' );

revoked_world();
$GLOBALS['referer']  = $the_page;
$_POST               = array_merge( $_POST, $to_the_card );
$lands['reinstated'] = landed( 'handle_reinstate' );

revoked_world();
$GLOBALS['referer']       = $the_tab;
$lands['from the tab']    = landed( 'handle_reinstate' );

review_world( 'template', 'Not Moving Forward' );
$GLOBALS['referer'] = $the_page;
$_POST              = array_merge( $_POST, $to_the_card );
$lands['refused']   = landed( 'handle_accept' );

review_world();
$GLOBALS['referer']       = $the_screen;
$lands['from the screen'] = landed( 'handle_accept' );

ck( 'a decision posted from the Administrator Dashboard lands on its Collaboration Agreements card, a refusal too; one posted from the Institutions screen goes back where it came from', $lands, array(
	'accepted'        => array( $the_card, 'agreement-accepted' ),
	'returned'        => array( $the_card, 'agreement-returned' ),
	'reinstated'      => array( $the_card, 'agreement-reinstated' ),
	'from the tab'    => array( $the_tab, 'agreement-reinstated' ),
	'refused'         => array( $the_card, 'agreement-stage' ),
	'from the screen' => array( $the_screen, 'agreement-accepted' ),
) );
$_POST = array();

// The reader of a revoked document's date and note answers for a revoked agreement alone.
if ( ! function_exists( 'get_post_modified_time' ) ) {
	function get_post_modified_time( $format = 'U', $gmt = false, $post = null ) { return 1780000000; }
}
$facts_revoked  = seed_post( 'recAAAAAAAAAAAAA1', 'revoked', 'template', array( WPCPM_Institution_Agreement::META_NOTE => '  Paused for the term.  ' ) );
$facts_accepted = seed_post( 'recAAAAAAAAAAAAA1', 'accepted', 'template', array( WPCPM_Institution_Agreement::META_NOTE => 'stale note' ) );
$facts_other    = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'not an agreement' ) );
update_post_meta( $facts_other, WPCPM_Institution_Agreement::META_STATE, 'revoked' );
update_post_meta( $facts_other, WPCPM_Institution_Agreement::META_NOTE, 'not ours' );
$empty_facts = array( 'at' => 0, 'note' => '' );
// The day is the day the revocation recorded, not the document's last edit (the trial of 1.123.89:
// revoking writes meta alone, so the card showed the upload's day). Noon on the site's clock.
$facts_dated = seed_post( 'recAAAAAAAAAAAAA1', 'revoked', 'template', array( WPCPM_Institution_Agreement::META_NOTE => 'Dated.', WPCPM_Institution_Agreement::META_DECIDED_AT => '2026-03-04' ) );
$facts_zone  = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
$facts_noon  = ( new DateTimeImmutable( '2026-03-04 12:00:00', $facts_zone ) )->getTimestamp();
$facts_undated = seed_post( 'recAAAAAAAAAAAAA1', 'revoked', 'template', array( WPCPM_Institution_Agreement::META_NOTE => 'No day.', WPCPM_Institution_Agreement::META_DECIDED_AT => 'not a day' ) );
ck( 'revoked_facts() gives the day the agreement was revoked, and the last edit only when no day was recorded', array(
	WPCPM_Institution_Agreement::revoked_facts( $facts_dated ),
	WPCPM_Institution_Agreement::revoked_facts( $facts_undated ),
	gmdate( 'Y-m-d', $facts_noon ),
), array( array( 'at' => $facts_noon, 'note' => 'Dated.' ), array( 'at' => 1780000000, 'note' => 'No day.' ), '2026-03-04' ) );
update_post_meta( $facts_revoked, WPCPM_Institution_Agreement::META_DECIDED_AT, '' );
ck( 'revoked_facts() gives a revoked agreement\'s date and trimmed note, and the empty result for an accepted one, a post of another type and an unknown ID', array(
	WPCPM_Institution_Agreement::revoked_facts( $facts_revoked ),
	WPCPM_Institution_Agreement::revoked_facts( $facts_accepted ),
	WPCPM_Institution_Agreement::revoked_facts( $facts_other ),
	WPCPM_Institution_Agreement::revoked_facts( 999999 ),
), array( array( 'at' => 1780000000, 'note' => 'Paused for the term.' ), $empty_facts, $empty_facts, $empty_facts ) );

// Institution Dashboard, Task 21, fix round 1: a refused upload keeps the kind the person chose (one of the two a form
// may declare, else nothing, and the form shows today's default) for its one redraw, through `WPCPM_Flash::keep()`; the
// signer's tick is not kept, a declaration is made again with each send. The statuses, the redirects and what is stored
// do not move (every check above). An upload that goes through keeps nothing and drops what an earlier refusal kept.
echo "\n=== handle_upload(): a refused upload keeps the kind chosen (Task 21, fix round 1) ===\n";

/**
 * Run a handler with what an earlier refusal kept still in place, and say how it ended and what is kept now.
 *
 * @param string     $method The handler.
 * @param array|null $before What an earlier refusal kept, or null.
 * @return array
 */
function run_kept( $method, $before = null ) {
	unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] );
	// A new request each time: the flash's memo lasts a request (`take()`), and this process plays several.
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$taken->setAccessible( true );
	}
	$taken->setValue( null, array() );
	if ( null !== $before ) {
		WPCPM_Flash::keep( WPCPM_Institution_Agreement::KEPT_UPLOAD . 'recAAAAAAAAAAAAA1', $before );
	}
	try {
		call_user_func( array( 'WPCPM_Institution_Agreement', $method ) );
		$how = 'no exit';
	} catch ( Exception $e ) {
		$how = 0 === strpos( $e->getMessage(), 'wp_die: ' ) ? 'died' : flashed();
	}
	$pending = get_user_meta( $GLOBALS['uid'], WPCPM_Flash::META, true );
	$kept    = is_array( $pending ) && isset( $pending[ 'kept:' . WPCPM_Institution_Agreement::KEPT_UPLOAD . 'recAAAAAAAAAAAAA1' ] ) ? $pending[ 'kept:' . WPCPM_Institution_Agreement::KEPT_UPLOAD . 'recAAAAAAAAAAAAA1' ]['values'] : null;
	return array( $how, $kept );
}
$up_kept = array();
upload_world();
$_POST['wpcpm_agreement_kind']   = 'own';
$_POST['wpcpm_agreement_signed'] = '0';
$up_kept['declare, own'] = run_kept( 'handle_upload' );
upload_world();
$_POST['wpcpm_agreement_kind'] = 'own';
post_file( temp_file( pdf_bytes() ), 'agreement.pdf', 12 * 1024 * 1024 );
$up_kept['too big, own'] = run_kept( 'handle_upload' );
upload_world();
$_POST['wpcpm_agreement_kind'] = 'own';
post_file( temp_file( 'not a pdf at all' ), 'agreement.pdf' );
$up_kept['not a pdf, own'] = run_kept( 'handle_upload' );
upload_world();
$_POST['wpcpm_agreement_kind'] = 'legacy" onclick="x';
$up_kept['a kind nobody knows'] = run_kept( 'handle_upload' );
upload_world();
seed_post( 'recAAAAAAAAAAAAA1', 'submitted', 'own' );
$up_kept['in review, template'] = run_kept( 'handle_upload' );
upload_world();
$_POST['wpcpm_agreement_kind'] = 'own';
$up_kept['uploaded, an earlier refusal kept'] = run_kept( 'handle_upload', array( 'wpcpm_agreement_kind' => 'template' ) );
ck( 'a refused upload keeps the kind chosen and nothing else; a kind nobody knows is not kept; one that goes through keeps nothing', $up_kept, array(
	'declare, own'                      => array( 'agreement-declare', array( 'wpcpm_agreement_kind' => 'own' ) ),
	'too big, own'                      => array( 'agreement-too-big', array( 'wpcpm_agreement_kind' => 'own' ) ),
	'not a pdf, own'                    => array( 'agreement-not-pdf', array( 'wpcpm_agreement_kind' => 'own' ) ),
	'a kind nobody knows'               => array( 'agreement-kind', null ),
	'in review, template'               => array( 'agreement-in-review', array( 'wpcpm_agreement_kind' => 'template' ) ),
	'uploaded, an earlier refusal kept' => array( 'agreement-uploaded', null ),
) );
ck( 'the kept forms\' names', array( WPCPM_Institution_Agreement::KEPT_UPLOAD, WPCPM_Institution_Agreement::KEPT_ON_FILE ), array( 'agreement-upload:', 'agreement-on-file:' ) );

/* ---- Institutions off Airtable, release 2, Task 13: the agreement path on the site's record ---- */

echo "\n=== Site mode: every settling path keeps the index row in step, and a sync after it changes nothing (R2, Task 13) ===\n";

/**
 * The site-mode sync's records, rebuild and revoke phases, as `WPCPM_Institutions_Sync` runs them over the
 * real `rebuild()` and `rebuild_block()`: index changes owed are paid first, each row's option is rebuilt
 * from its agreement block and the link kept in the record (else the option's), a school still owed a change
 * is not rebuilt from a row that lacks it, and a school outside the active stages loses its gate and its
 * members.
 */
function site_sync() {
	WPCPM_Institution_Agreement::pay_index_debts();
	WPCPM_Institutions_Index::forget_cached();

	$active = array( 'First Contact Made', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Call Scheduled', 'Agreement Sent', 'Confirmed', 'Student' );

	foreach ( WPCPM_Institutions_Index::rows() as $id => $row ) {
		if ( WPCPM_Institution_Agreement::owes_index( $id ) ) {
			continue;
		}
		$doc = WPCPM_Institution_Agreement::record_document( $id );
		if ( '' === $doc ) {
			$option = WPCPM_Institution_Agreement::option( $id );
			$doc    = is_array( $option ) ? (string) $option['drive_url'] : '';
		}
		WPCPM_Institution_Agreement::rebuild( $id, WPCPM_Institutions_Index::rebuild_block( $row, $doc ) );
	}

	foreach ( WPCPM_Institutions_Index::rows() as $id => $row ) {
		if ( '' !== trim( (string) $row['stage'] ) && ! in_array( $row['stage'], $active, true ) ) {
			delete_option( WPCPM_Institution_Agreement::option_name( $id ) );
			unset( $GLOBALS['members'][ $id ] );
		}
	}
}

/** The index row as the table holds it now. */
function index_row( $record = 'recAAAAAAAAAAAAA1' ) {
	WPCPM_Institutions_Index::forget_cached();
	return WPCPM_Institutions_Index::row( $record );
}

/** The rows of an acceptance the audit was handed. In site mode the row of the stage's move is handed first. */
function accept_rows() {
	return array_values(
		array_filter(
			$GLOBALS['audit'],
			static function ( $row ) {
				return WPCPM_Institution_Agreement::LOG_ACCEPT === $row['kind'];
			}
		)
	);
}

/** The talks_stage rows the audit was handed. */
function stage_rows() {
	return array_values(
		array_filter(
			$GLOBALS['audit'],
			static function ( $row ) {
				return WPCPM_Institution_Talks::LOG_STAGE === $row['kind'];
			}
		)
	);
}

/** A submitted document, the school at `$stage` in the index, and the switch on. */
function site_review_world( $stage = 'Agreement Sent', $confirmed_on = '' ) {
	$id = review_world( 'template', $stage );
	seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', $stage );
	if ( '' !== $confirmed_on ) {
		$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['confirmed_on'] = $confirmed_on;
		WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
	}
	$GLOBALS['settings']['institutions_on_site'] = true;
	return $id;
}

$today = gmdate( 'Y-m-d' );

$id      = site_review_world();
$outcome = run( 'handle_accept' );
$row     = index_row();
ck( 'an acceptance at Agreement Sent in site mode sends nothing to Airtable', array( $outcome, $GLOBALS['patched'] ), array( 'agreement-accepted', array() ) );
ck( 'the index row is at Confirmed, confirmed on today, its agreement block Accepted with what the acceptance said',
	array( $row['stage'], $row['confirmed_on'], $row['agreement']['status'], $row['agreement']['kind'], $row['agreement']['accepted_on'], $row['agreement']['accepted_by'], $row['agreement']['template_version'] ),
	array( 'Confirmed', $today, 'Accepted', 'Program template', $today, 'Kasia Manager', '2025-11-04' ) );
ck( 'and one talks_stage row says the stage moved, from and to, on the manager\'s ground',
	array( count( stage_rows() ), stage_rows()[0]['data'] ?? null, stage_rows()[0]['ground'] ?? null, stage_rows()[0]['evidence'] ?? null, stage_rows()[0]['message'] ?? null ),
	array( 1, array( 'from' => 'Agreement Sent', 'to' => 'Confirmed' ), 'manager', 'index', 'The stage of the partnership moved from Agreement Sent to Confirmed.' ) );
site_sync();
ck( 'a site-mode sync after it neither unsettles the school nor detaches a member',
	array( WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), $GLOBALS['members']['recAAAAAAAAAAAAA1'] ?? array() ),
	array( true, array( 4, 5 ) ) );

$id = site_review_world( 'Under Review', '2024-05-01' );
run( 'handle_accept' );
ck( 'a school confirmed once before keeps its Confirmed on: the stage moves and the date is not replaced',
	array( $GLOBALS['patched'], index_row()['stage'], index_row()['confirmed_on'] ),
	array( array(), 'Confirmed', '2024-05-01' ) );

$id = site_review_world( 'Confirmed', '2024-05-01' );
run( 'handle_accept' );
ck( 'a replacement accepted at Confirmed moves nothing: no stage, no date, no talks_stage row, and the block says Accepted',
	array( $GLOBALS['patched'], index_row()['stage'], count( stage_rows() ), index_row()['confirmed_on'], index_row()['agreement']['status'] ),
	array( array(), 'Confirmed', 0, '2024-05-01', 'Accepted' ) );

$id = site_review_world( 'Revisit Later' );
ck( 'an acceptance at Revisit Later is refused as today, and the index row is left as it was',
	array( run( 'handle_accept' ), $GLOBALS['patched'], index_row()['stage'], index_row()['agreement']['status'], stage_rows() ),
	array( 'agreement-stage', array(), 'Revisit Later', '', array() ) );

$id = review_world( 'template', 'Agreement Sent' );
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Agreement Sent' );
run( 'handle_accept' );
ck( 'outside site mode an acceptance sends no Confirmed on, patches no index row and writes no talks_stage row',
	array( patched_cells()['Current Stage'] ?? null, array_key_exists( 'Confirmed on', patched_cells() ), index_row()['stage'], index_row()['agreement']['status'], stage_rows(), $GLOBALS['index_lock_asks'] ),
	array( 'Confirmed', false, 'Agreement Sent', '', array(), 0 ) );

/** An Administrator recording a Drive link for a school at `$stage`, the switch on or off. */
function site_on_file_world( $stage = 'Agreement Sent', $on_site = true ) {
	reset_world();
	seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', $stage );
	sign_in( 1, 'Kasia Manager', 'kasia@example.org', true );
	$GLOBALS['members']['recAAAAAAAAAAAAA1'] = array( 4, 5 );
	$GLOBALS['users'][4]                     = new WP_User( 4, 'Ola Member', 'ola@example.edu' );
	$GLOBALS['users'][5]                     = new WP_User( 5, 'Bo Nowak', 'bo@example.edu' );
	$GLOBALS['settings']['institutions_on_site'] = $on_site;
	$_POST = array(
		'wpcpm_agreement_record'    => 'recAAAAAAAAAAAAA1',
		'wpcpm_agreement_drive'     => 'https://drive.google.com/file/d/SITEDOC0003/view',
		'wpcpm_agreement_signed_on' => '2023-03-01',
		'wpcpm_agreement_where'     => '',
	);
}

site_on_file_world();
$outcome = run( 'handle_on_file' );
$row     = index_row();
ck( 'on file in site mode: nothing is sent to Airtable, and the record keeps the Drive link',
	array( $outcome, $GLOBALS['patched'], WPCPM_Institution_Agreement::record_document( 'recAAAAAAAAAAAAA1' ) ),
	array( 'agreement-on-file', array(), 'https://drive.google.com/file/d/SITEDOC0003/view' ) );
ck( 'the index row is at Confirmed, its block On file, Legacy, signed and holding a document',
	array( $row['stage'], $row['confirmed_on'], $row['agreement']['status'], $row['agreement']['kind'], $row['agreement']['signed_on'], $row['agreement']['accepted_on'], $row['agreement']['has_document'] ),
	array( 'Confirmed', $today, 'On file', 'Legacy', '2023-03-01', $today, true ) );
ck( 'and a talks_stage row says so', array( count( stage_rows() ), stage_rows()[0]['data'] ?? null ), array( 1, array( 'from' => 'Agreement Sent', 'to' => 'Confirmed' ) ) );
delete_option( WPCPM_Institution_Agreement::option_name( 'recAAAAAAAAAAAAA1' ) );
site_sync();
ck( 'a site-mode sync after it settles the school from the row and the record alone, members kept',
	array( WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['drive_url'] ?? null, $GLOBALS['members']['recAAAAAAAAAAAAA1'] ?? array() ),
	array( true, 'https://drive.google.com/file/d/SITEDOC0003/view', array( 4, 5 ) ) );

site_on_file_world( 'Agreement Sent', false );
run( 'handle_on_file' );
ck( 'outside site mode the on-file route moves no stage, sends no date, and keeps nothing in the record or the index',
	array( array_key_exists( 'Current Stage', patched_cells() ), array_key_exists( 'Confirmed on', patched_cells() ), $GLOBALS['record_writes'], index_row()['stage'], index_row()['agreement']['status'], stage_rows() ),
	array( false, false, array(), 'Agreement Sent', '', array() ) );

$id = settled_world();
$GLOBALS['settings']['institutions_on_site'] = true;
ck( 'a revoke in site mode puts Revoked in the index row\'s block', array( run( 'handle_revoke' ), index_row()['agreement']['status'] ), array( 'agreement-revoked', 'Revoked' ) );
site_sync();
ck( 'and a sync after it leaves the school revoked', array( WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['airtable_status'] ?? null ), array( false, 'Revoked' ) );

$_POST = array( 'wpcpm_agreement_post' => $id );
ck( 'a reinstatement in site mode puts Accepted back in the block', array( run( 'handle_reinstate' ), index_row()['agreement']['status'] ), array( 'agreement-reinstated', 'Accepted' ) );
site_sync();
ck( 'and a sync after it keeps the school open', WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), true );

$id = site_review_world( 'Under Review' );
$_POST['wpcpm_agreement_note'] = 'The signature page is missing; send the whole document again, signed on every page.';
ck( 'a return in site mode puts Returned in the block', array( run( 'handle_return' ), index_row()['agreement']['status'] ), array( 'agreement-returned', 'Returned' ) );

upload_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$outcome = run( 'handle_upload' );
$row     = index_row();
ck( 'an upload in site mode puts Awaiting review, the kind and the day in the block',
	array( $outcome, $row['agreement']['status'], $row['agreement']['kind'], $row['agreement']['submitted_on'] ),
	array( 'agreement-uploaded', 'Awaiting review', 'Program template', $today ) );

upload_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['airtable']                         = new WP_Error( 'http', 'down' );
run( 'handle_upload' );
ck( 'and does so when the base refused the copy too: the site is the record, and the copy is retried', index_row()['agreement']['status'], 'Awaiting review' );

echo "\n=== Site mode: a patch its lock refuses is a change owed, paid before the next sync reads the rows (R2, Task 13) ===\n";

$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
$outcome                    = run( 'handle_accept' );
ck( 'an acceptance whose index patch the lock refuses still stands: the gate is open, and the change is owed',
	array( $outcome, WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ), index_row()['stage'], index_row()['agreement']['status'] ),
	array( 'agreement-accepted', true, true, 'Agreement Sent', '' ) );
site_sync();
ck( 'a sync while the lock is still held does not rebuild the school from the row that lacks the change',
	array( WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ), $GLOBALS['members']['recAAAAAAAAAAAAA1'] ?? array() ),
	array( true, true, array( 4, 5 ) ) );
$GLOBALS['index_lock_held'] = false;
site_sync();
$row = index_row();
ck( 'the next sync pays the change first: the row is at Confirmed, confirmed on today, Accepted, the school open, nothing owed',
	array( $row['stage'], $row['confirmed_on'], $row['agreement']['status'], WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ),
	array( 'Confirmed', $today, 'Accepted', true, false ) );

$id                         = settled_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['index_lock_held'] = true;
run( 'handle_revoke' );
$GLOBALS['index_lock_held'] = false;
$_POST                      = array( 'wpcpm_agreement_post' => $id );
run( 'handle_reinstate' );
ck( 'a later agreement write for the school pays what is owed with its own change, in order', array( index_row()['agreement']['status'], WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ), array( 'Accepted', false ) );

$id = site_review_world();
WPCPM_Institutions_Index::write( array(), time() );
ck( 'a school the index does not hold owes nothing: there is no row to keep in step', array( run( 'handle_accept' ), WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ), array( 'agreement-unlisted', false ) );

echo "\n=== Site mode: the Drive link the option gets is kept in the record (R2, Task 13) ===\n";

reset_world();
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Confirmed' );
$GLOBALS['settings']['institutions_on_site'] = true;
WPCPM_Institution_Agreement::rebuild( 'recAAAAAAAAAAAAA1', block( 'On file', 'https://drive.google.com/file/d/SITEDOC0004/view' ) );
ck( 'a rebuild in site mode that gives the option a link keeps it in the record', WPCPM_Institution_Agreement::record_document( 'recAAAAAAAAAAAAA1' ), 'https://drive.google.com/file/d/SITEDOC0004/view' );
$writes = count( $GLOBALS['record_writes'] );
WPCPM_Institution_Agreement::rebuild( 'recAAAAAAAAAAAAA1', block( 'On file', 'https://drive.google.com/file/d/SITEDOC0004/view' ) );
ck( 'and writes nothing when the record holds it already', count( $GLOBALS['record_writes'] ), $writes );

reset_world();
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Confirmed' );
WPCPM_Institution_Agreement::rebuild( 'recAAAAAAAAAAAAA1', block( 'On file', 'https://drive.google.com/file/d/SITEDOC0004/view' ) );
ck( 'outside site mode a rebuild writes nothing to the record', $GLOBALS['record_writes'], array() );

/* ---- Task 13, fix round 1 ------------------------------------------------ */

echo "\n=== Fix round 1 (I1): the list of changes owed is changed under a lock of its own, and read fresh ===\n";

$owed_opt = 'wpcpm_agreement_index_owed';
$rec_b    = 'recBBBBBBBBBBBBB2';
$b_debt   = array( 'block' => array( 'status' => 'Awaiting review' ), 'confirm' => '', 'ground' => '', 'actor' => 0 );

// (a) Another request (an upload for B) keeps its change owed while this request had read the list as absent.
$id = site_review_world();
seed_index( $rec_b, 'Escola Example', 'Under Review' );
$GLOBALS['option_cache'] = true;
get_option( $owed_opt );
$GLOBALS['opts'][ $owed_opt ] = array( $rec_b => $b_debt );
$GLOBALS['index_lock_held']   = true;
run( 'handle_accept' );
$owed_now = array_keys( (array) ( $GLOBALS['opts'][ $owed_opt ] ?? array() ) );
sort( $owed_now );
ck( 'I1 (a): a change owed by another request while this one had read the list as absent is kept beside this one', $owed_now, array( 'recAAAAAAAAAAAAA1', $rec_b ) );

// (b) A change another request makes owed while this one pays A's is not dropped with A's.
$id = site_review_world();
seed_index( $rec_b, 'Escola Example', 'Under Review' );
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
$GLOBALS['option_cache']    = true;
get_option( $owed_opt );
$GLOBALS['on_take'][ WPCPM_Institutions_Index::OPT_LOCK ] = static function () use ( $owed_opt, $rec_b, $b_debt ) {
	$GLOBALS['opts'][ $owed_opt ][ $rec_b ] = $b_debt;
};
WPCPM_Institution_Agreement::pay_index_debts();
ck( 'I1 (b): paying A\'s change keeps the one another request made owed meanwhile',
	array( index_row()['stage'], array_keys( (array) ( $GLOBALS['opts'][ $owed_opt ] ?? array() ) ) ),
	array( 'Confirmed', array( $rec_b ) ) );

// (c) Within one sync run: the list read as absent, then an acceptance's request makes a change owed.
reset_world();
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Agreement Sent' );
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['option_cache']                     = true;
$before                                      = WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' );
$GLOBALS['opts'][ $owed_opt ]                = array( 'recAAAAAAAAAAAAA1' => $b_debt );
ck( 'I1 (c): whether a school is owed is read fresh, so a change owed meanwhile is seen', array( $before, WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ), array( false, true ) );
// 1.123.102, Part C1: the reader for many schools answers the record IDs owed, read fresh in the same way.
$GLOBALS['opts'][ $owed_opt ] = array( 'recAAAAAAAAAAAAA1' => $b_debt, 'recBBBBBBBBBBBBB2' => $b_debt );
$c1_both                      = WPCPM_Institution_Agreement::records_owing_index();
unset( $GLOBALS['opts'][ $owed_opt ] );
ck( 'C1: records_owing_index() answers every record ID owed, and nothing once none is', array( $c1_both, WPCPM_Institution_Agreement::records_owing_index() ), array( array( 'recAAAAAAAAAAAAA1', 'recBBBBBBBBBBBBB2' ), array() ) );
$GLOBALS['opts'][ $owed_opt ] = array( 'recAAAAAAAAAAAAA1' => $b_debt );

// The list's own lock held past the wait: the change cannot be kept, and the site's error log says so.
$log = sys_get_temp_dir() . '/wpcpm-agreement-' . getmypid() . '.log';
@unlink( $log );
$was_log = ini_set( 'error_log', $log );
$id      = site_review_world();
$GLOBALS['index_lock_held'] = true;
$GLOBALS['held_locks']      = array( 'wpcpm_agreement_index_owed_lock' );
$outcome                    = run( 'handle_accept' );
ini_set( 'error_log', (string) $was_log );
$logged = (string) @file_get_contents( $log );
@unlink( $log );
ck( 'a change the list\'s lock keeps from being owed is said in the site\'s error log, by record ID, and the acceptance stands',
	array( $outcome, false !== strpos( $logged, 'recAAAAAAAAAAAAA1' ), false !== strpos( $logged, 'WPCredits: the index change of' ) ),
	array( 'agreement-accepted', true, true ) );

echo "\n=== Fix round 1 (M3): an index that reads as empty pays and drops nothing ===\n";

$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
WPCPM_Institutions_Index::write( array(), time() );
ck( 'M3: with the index empty, pay_index_debts() pays nothing and the change stays owed',
	array( WPCPM_Institution_Agreement::pay_index_debts(), WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ),
	array( 0, true ) );

echo "\n=== Fix round 1 (M4): the talks_stage row is written when the row's stage moves ===\n";

$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$at_accept                  = count( stage_rows() );
$GLOBALS['index_lock_held'] = false;
$GLOBALS['uid']             = 0;
WPCPM_Institution_Agreement::pay_index_debts();
ck( 'M4: a move that became a change owed writes no row at the acceptance, and one when it is paid, naming who accepted',
	array( $at_accept, count( stage_rows() ), stage_rows()[0]['data'] ?? null, stage_rows()[0]['actor'] ?? null, stage_rows()[0]['ground'] ?? null ),
	array( 0, 1, array( 'from' => 'Agreement Sent', 'to' => 'Confirmed' ), 1, 'manager' ) );

$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
WPCPM_Institutions_Index::patch( 'recAAAAAAAAAAAAA1', array( 'stage' => 'Revisit Later' ) );
WPCPM_Institution_Agreement::pay_index_debts();
ck( 'M4: a change owed that finds the stage moved elsewhere writes no stage and no row, and its block still lands',
	array( count( stage_rows() ), index_row()['stage'], index_row()['agreement']['status'], WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ),
	array( 0, 'Revisit Later', 'Accepted', false ) );

echo "\n=== Fix wave (D2): no request leaves while the school's agreement lock is held ===\n";

$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
$GLOBALS['locked_requests'] = array();
WPCPM_Institution_Agreement::take_lock( 'recAAAAAAAAAAAAA1' );
WPCPM_Institution_Agreement::keep_index( 'recAAAAAAAAAAAAA1', array() );
$under_lock = $GLOBALS['locked_requests'];
WPCPM_Institution_Agreement::release_lock( 'recAAAAAAAAAAAAA1' );
ck( 'D2: a change owed that moves the stage, paid under the agreement lock, sends no request there',
	array( $under_lock, index_row()['stage'] ),
	array( array(), 'Confirmed' ) );

$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
$GLOBALS['locked_requests'] = array();
$_POST                      = array(
	'wpcpm_agreement_post' => $id,
	'wpcpm_agreement_note' => 'The rector has asked us to pause every agreement the university holds until the privacy review is finished.',
);
$revoked = run( 'handle_revoke' );
ck( 'D2: an agreement write that pays it sends nothing either',
	array( $revoked, count( array_filter( $GLOBALS['locked_requests'] ) ), WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ),
	array( 'agreement-revoked', 0, false ) );

echo "\n=== Fix wave (D1): a debt paid while it changed keeps only what differs from what was paid ===\n";

$id = site_review_world();
$GLOBALS['opts'][ $owed_opt ] = array( 'recAAAAAAAAAAAAA1' => array( 'block' => array( 'status' => 'Awaiting review' ), 'confirm' => '', 'ground' => '', 'actor' => 0 ) );
// While the payment's patch takes the index's lock, another request adds a change of its own to the debt.
$GLOBALS['on_take'][ WPCPM_Institutions_Index::OPT_LOCK ] = static function () use ( $owed_opt ) {
	$GLOBALS['opts'][ $owed_opt ]['recAAAAAAAAAAAAA1']['block']['submitted_on'] = '2026-11-17';
};
WPCPM_Institution_Agreement::keep_index( 'recAAAAAAAAAAAAA1', array( 'status' => 'Accepted' ) );
$left_owed = $GLOBALS['opts'][ $owed_opt ]['recAAAAAAAAAAAAA1'] ?? null;
WPCPM_Institution_Agreement::pay_index_debts();
ck( 'D1: the debt left holds only the other request\'s change, so a later payment writes no stale Awaiting review over Accepted',
	array( $left_owed['block'] ?? null, index_row()['agreement']['status'], index_row()['agreement']['submitted_on'] ?? null, WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ),
	array( array( 'submitted_on' => '2026-11-17' ), 'Accepted', '2026-11-17', false ) );

echo "\n=== Fix round 1 (I2): on file at a closed stage, and for a school the index does not hold, in site mode ===\n";

foreach ( array( 'Revisit Later' => 'agreement-on-file-revisit', 'Not Moving Forward' => 'agreement-on-file-not-moving', 'SPAM' => 'agreement-on-file-spam' ) as $closed => $slug ) {
	site_on_file_world( $closed );
	$before = serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) );
	ck( "I2: on file at $closed is refused before anything is written: no PATCH, no document, no option, no record, no index change",
		array( run( 'handle_on_file' ), $GLOBALS['patched'], shapes_of( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' ), $GLOBALS['record_writes'], serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) ) === $before, $GLOBALS['audit'] ),
		array( $slug, array(), array(), null, array(), true, array() ) );
}

site_on_file_world();
WPCPM_Institutions_Index::write( array(), time() );
ck( 'I2: on file for a school the index does not hold answers agreement-on-file-unlisted, its own outcome, and writes nothing',
	array( run( 'handle_on_file' ), $GLOBALS['patched'], shapes_of( 'recAAAAAAAAAAAAA1' ) ),
	array( 'agreement-on-file-unlisted', array(), array() ) );
// And the same answer from record_on_file() itself, for a row gone between the handler's check and the lock.
$unlisted_write = method_body( file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php' ), 'record_on_file' );
ck( 'I2: record_on_file() answers a row it does not find with agreement-on-file-unlisted, never acceptance\'s outcome',
	array( false !== strpos( $unlisted_write, "'agreement-on-file-unlisted'" ), false !== strpos( $unlisted_write, "'agreement-unlisted'" ) ),
	array( true, false ) );

site_on_file_world( 'Revisit Later', false );
ck( 'outside site mode on file at Revisit Later is recorded as today, with no stage written',
	array( run( 'handle_on_file' ), count( $GLOBALS['patched'] ), array_key_exists( 'Current Stage', patched_cells() ) ),
	array( 'agreement-on-file', 1, false ) );
site_on_file_world( 'Revisit Later', false );
WPCPM_Institutions_Index::write( array(), time() );
ck( 'and for a school the index does not hold answers as today', run( 'handle_on_file' ), 'agreement-unknown' );

// The whole-branch wave, W1, the reviewer's sequence end to end. The setting off; an agreement accepted, so the option
// reads settled while the row still holds the status of the last read; the switch is refused, naming the school; the
// row brought up to date as a sync's read would; the switch passes; and the first rebuild in site mode leaves the
// school settled.
$id = review_world( 'template', 'Agreement Sent' );
seed_index( 'recAAAAAAAAAAAAA1', 'Universidad Example', 'Agreement Sent' );
// The last read: the row holds the status Airtable held then, which is the one the option was rebuilt with.
$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['agreement']['status'] = (string) WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['airtable_status'];
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
$e2e_read_status         = index_row()['agreement']['status'];
$GLOBALS['sync_running'] = false;
$GLOBALS['sync_read']    = time() - 60;
$e2e_before              = WPCPM_Institutions_Index::may_turn_on();
run( 'handle_accept' );
$e2e_option = WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' );
$e2e_held   = array( ! empty( $e2e_option['settled'] ), $e2e_option['airtable_status'] ?? null, index_row()['agreement']['status'] === $e2e_read_status, '' !== $e2e_read_status && 'Accepted' !== $e2e_read_status );
$e2e_guard  = WPCPM_Institutions_Index::may_turn_on();

ck( 'switch_sequence_refused: off, an acceptance settles the option while the row still reads the last read, and the switch is refused naming the school',
	array( $e2e_before, $e2e_held, is_wp_error( $e2e_guard ) ? array( $e2e_guard->get_error_code(), $e2e_guard->get_error_message() ) : $e2e_guard ),
	array( true, array( true, 'Accepted', true, true ), array( 'wpcpm_move_behind', 'The institutions\' record was not moved: the site\'s list is behind on the agreement of Universidad Example. Run the sync on Institutions > Sync and storage, then save again.' ) ) );

// As a sync's read: the row's block from the cells Airtable was sent, and the option rebuilt from them.
$e2e_cells = patched_cells();
$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['stage']     = (string) $e2e_cells['Current Stage'];
$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['agreement'] = array_merge(
	$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['agreement'],
	array(
		'status'           => (string) $e2e_cells['Agreement Status'],
		'kind'             => (string) ( $e2e_cells['Agreement Kind'] ?? '' ),
		'accepted_on'      => (string) ( $e2e_cells['Agreement Accepted On'] ?? '' ),
		'accepted_by'      => (string) ( $e2e_cells['Agreement Accepted By'] ?? '' ),
		'template_version' => (string) ( $e2e_cells['Agreement Template Version'] ?? '' ),
	)
);
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
WPCPM_Institution_Agreement::rebuild( 'recAAAAAAAAAAAAA1', WPCPM_Institutions_Index::rebuild_block( index_row(), '' ) );
$GLOBALS['sync_read'] = time();
$e2e_after            = WPCPM_Institutions_Index::may_turn_on();

$GLOBALS['settings']['institutions_on_site'] = true;
site_sync();

ck( 'switch_sequence_passes: the row brought up to date as a sync would, the switch passes, and the first rebuild in site mode leaves the school settled, members kept',
	array( $e2e_after, WPCPM_Institution_Agreement::is_settled( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' )['airtable_status'] ?? null, $GLOBALS['members']['recAAAAAAAAAAAAA1'] ?? array() ),
	array( true, true, 'Accepted', array( 4, 5 ) ) );

$GLOBALS['settings']['institutions_on_site'] = false;
$GLOBALS['sync_read']                        = 0;

// The whole-branch wave, W2: a change owed from an earlier time in site mode is not paid after the setting went off
// and on again. The save that changes the setting empties the list first, under its own lock.
$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
$w2_owed                    = WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' );
$GLOBALS['held_locks']      = array();
$w2_forgot                  = WPCPM_Institution_Agreement::forget_index_debts();
$GLOBALS['settings']['institutions_on_site'] = false;
// Off: the sync writes the row from Airtable meanwhile.
$GLOBALS['index_rows']['recAAAAAAAAAAAAA1']['stage'] = 'Under Review';
WPCPM_Institutions_Index::write( $GLOBALS['index_rows'], time() );
$w2_row_before = serialize( index_row() );
WPCPM_Institution_Agreement::forget_index_debts();
$GLOBALS['settings']['institutions_on_site'] = true;

ck( 'owed_list_emptied_at_switch: a change owed, the setting saved off and on again, and the first payment writes nothing over the row the sync wrote since',
	array( $w2_owed, $w2_forgot, WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ), WPCPM_Institution_Agreement::pay_index_debts(), serialize( index_row() ) === $w2_row_before, array_key_exists( WPCPM_Institution_Agreement::OPT_INDEX_OWED, $GLOBALS['opts'] ) ),
	array( true, true, false, 0, true, false ) );

$GLOBALS['held_locks'] = array( WPCPM_Institution_Agreement::INDEX_OWED_LOCK );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ] = array( 'recAAAAAAAAAAAAA1' => array( 'block' => array( 'status' => 'Accepted' ), 'confirm' => '', 'ground' => '', 'actor' => 0 ) );
$w2_asked_before = $GLOBALS['index_lock_asks'] ?? 0;
$w2_unlocked     = WPCPM_Institution_Agreement::forget_index_debts();
$GLOBALS['held_locks'] = array();

ck( 'and it is emptied under the list\'s own lock: asked first, and a lock held past its wait still empties it, said as not taken',
	array( ( $GLOBALS['index_lock_asks'] ?? 0 ) - $w2_asked_before, $w2_unlocked, array_key_exists( WPCPM_Institution_Agreement::OPT_INDEX_OWED, $GLOBALS['opts'] ) ),
	array( WPCPM_Institution_Agreement::INDEX_OWED_TRIES, false, false ) );

// The second review of 28 Dec 2026 (D): after the delete without the lock the list is read again, and the log says
// what is true. Three ways to an answer of false: the lock held by another request, the delete refused with the lock
// free, and both.
$d_said = array();
foreach ( array( 'lock held' => array( true, false ), 'delete refused' => array( false, true ), 'both' => array( true, true ) ) as $d_case => $d_how ) {
	$GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ] = array( 'recAAAAAAAAAAAAA1' => array( 'block' => array( 'status' => 'Accepted' ), 'confirm' => '', 'ground' => '', 'actor' => 0 ) );
	$GLOBALS['held_locks']   = $d_how[0] ? array( WPCPM_Institution_Agreement::INDEX_OWED_LOCK ) : array();
	$GLOBALS['delete_fails'] = $d_how[1] ? array( WPCPM_Institution_Agreement::OPT_INDEX_OWED ) : array();
	$log_file                = tempnam( sys_get_temp_dir(), 'wpcpm' );
	$was_log                 = ini_set( 'error_log', $log_file );
	$d_answer                = WPCPM_Institution_Agreement::forget_index_debts();
	ini_set( 'error_log', (string) $was_log );
	$said                    = (string) file_get_contents( $log_file );
	unlink( $log_file );
	$GLOBALS['held_locks']   = array();
	$GLOBALS['delete_fails'] = array();
	$d_said[ $d_case ]       = array(
		$d_answer,
		count( $GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ] ?? array() ),
		substr_count( $said, 'WPCredits: ' ),
		false !== strpos( $said, 'was emptied without its lock' ),
		false !== strpos( $said, 'could not be emptied at a change of the institutions\' record, under its lock or without it. Changes still owed: 1.' ),
		false !== strpos( $said, 'another request held the lock' ),
	);
}
unset( $GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ] );

ck( 'D: the log says what is true of the list after the delete without the lock: emptied when it is gone, not emptied and how many are still owed when it is there, in one line, and never a cause it does not know',
	$d_said,
	array(
		'lock held'      => array( false, 0, 1, true, false, false ),
		'delete refused' => array( false, 1, 1, false, true, false ),
		'both'           => array( false, 1, 1, false, true, false ),
	) );

$GLOBALS['settings']['institutions_on_site'] = false;

echo "\n=== Outside review (O2): paying an owed index change holds the school's agreement lock ===\n";

// A change owed (an acceptance whose index patch the list's lock refused), then the school's agreement lock held by
// another request: the payment passes the school over and writes nothing.
$id                         = site_review_world();
$GLOBALS['index_lock_held'] = true;
run( 'handle_accept' );
$GLOBALS['index_lock_held'] = false;
$o2_lock                    = WPCPM_Institution_Agreement::lock_name( 'recAAAAAAAAAAAAA1' );
$o2_row_before              = serialize( index_row() );
$GLOBALS['opts'][ $o2_lock ] = time();
$o2_paid                    = WPCPM_Institution_Agreement::pay_index_debts();
$o2_still_held              = array_key_exists( $o2_lock, $GLOBALS['opts'] );
unset( $GLOBALS['opts'][ $o2_lock ] );
ck( 'o2_lock_held_passes_over: a payment while the school\'s agreement lock is held pays nothing, writes no row and leaves the change owed, the other request\'s lock kept',
	array( $o2_paid, serialize( index_row() ) === $o2_row_before, WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ), $o2_still_held ),
	array( 0, true, true, true ) );
ck( 'and with the lock free the next payment pays it and lets the lock go',
	array( WPCPM_Institution_Agreement::pay_index_debts(), index_row()['stage'], WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ), array_key_exists( $o2_lock, $GLOBALS['opts'] ) ),
	array( 1, 'Confirmed', false, false ) );

// The finding's interleaving: a payment that read an old "Awaiting review", and an acceptance in the moment its patch
// asks for the index's lock. Under the agreement lock the acceptance is told the school is busy; pressed again once the
// payment is done, it lands, and the row holds Accepted with nothing owed.
$id = site_review_world();
$GLOBALS['opts'][ $owed_opt ] = array( 'recAAAAAAAAAAAAA1' => array( 'block' => array( 'status' => 'Awaiting review' ), 'confirm' => '', 'ground' => '', 'actor' => 0 ) );
$o2_between                   = null;
$GLOBALS['on_take'][ WPCPM_Institutions_Index::OPT_LOCK ] = static function () use ( &$o2_between ) {
	$o2_between = run( 'handle_accept' );
};
WPCPM_Institution_Agreement::pay_index_debts();
$o2_again = run( 'handle_accept' );
ck( 'o2_interleaving_ends_accepted: the acceptance in between is told busy, the second press lands, and the row holds Accepted with nothing owed',
	array( $o2_between, $o2_again, index_row()['agreement']['status'], index_row()['stage'], WPCPM_Institution_Agreement::owes_index( 'recAAAAAAAAAAAAA1' ) ),
	array( 'agreement-busy', 'agreement-accepted', 'Accepted', 'Confirmed', false ) );

echo "\n=== Once the site keeps the record, no agreement step sends or needs Airtable ===\n";

// Each step in a world where the base answers with an error: it lands all the same, sends nothing and owes nothing.
$steps = array(
	'an upload'       => array( 'handle_upload', 'agreement-uploaded', static function () { upload_world(); } ),
	'an acceptance'   => array( 'handle_accept', 'agreement-accepted', static function () { site_review_world(); } ),
	'a return'        => array( 'handle_return', 'agreement-returned', static function () { site_review_world(); $_POST['wpcpm_agreement_note'] = 'The signature on page three is missing.'; } ),
	'on file'         => array( 'handle_on_file', 'agreement-on-file', static function () { site_on_file_world(); } ),
	'a revocation'    => array( 'handle_revoke', 'agreement-revoked', static function () { settled_world(); } ),
	'a reinstatement' => array( 'handle_reinstate', 'agreement-reinstated', static function () { revoked_world(); } ),
);

foreach ( $steps as $what => $step ) {
	call_user_func( $step[2] );
	$GLOBALS['settings']['institutions_on_site'] = true;
	$GLOBALS['airtable']                         = new WP_Error( 'wpcpm_airtable_http', 'Service Unavailable' );
	$GLOBALS['patched']                          = array();
	$GLOBALS['journal']                          = array();
	$outcome                                     = run( $step[0] );
	$owed                                        = array_filter( $GLOBALS['pmeta'], static function ( $meta ) { return ! empty( $meta['_wpcpm_agr_airtable_pending'] ); } );

	ck( "$what lands, sends nothing and leaves nothing owed", array( $outcome, $GLOBALS['patched'], array_intersect( $GLOBALS['journal'], array( 'airtable', 'airtable-read' ) ), count( $owed ) ), array( $step[1], array(), array(), 0 ) );
}

// A mark an earlier version left is taken off without a request.
$marked = seed_post( 'recAAAAAAAAAAAAA1', 'submitted', 'own', array( '_wpcpm_agr_airtable_pending' => 1 ) );
$GLOBALS['patched'] = array();
ck( 'a mark left from before is taken off by the sync, and nothing is sent', array( WPCPM_Institution_Agreement::retry_airtable(), get_post_meta( $marked, '_wpcpm_agr_airtable_pending', true ), $GLOBALS['patched'] ), array( 0, '', array() ) );

// The outside review of 28 Dec 2026 (F4, F5): the site keeps the record, so a write it did not keep is said, not
// assumed. A gate the table does not hold is never reported as an open account; a change the index row did not take
// is kept as owed, and one that could be kept nowhere is said false and logged.
$gate = WPCPM_Institution_Agreement::option_name( 'recAAAAAAAAAAAAA1' );

foreach ( array( 'an acceptance' => array( 'handle_accept', static function () { site_review_world(); } ), 'on file' => array( 'handle_on_file', static function () { site_on_file_world(); } ), 'a reinstatement' => array( 'handle_reinstate', static function () { revoked_world(); } ) ) as $what => $step ) {
	call_user_func( $step[1] );
	$GLOBALS['settings']['institutions_on_site'] = true;
	$GLOBALS['write_fails']                      = array( $gate );
	$log_file                                    = tempnam( sys_get_temp_dir(), 'wpcpm' );
	$was_log                                     = ini_set( 'error_log', $log_file );
	$outcome                                     = run( $step[0] );
	ini_set( 'error_log', (string) $was_log );
	$said                                        = (string) file_get_contents( $log_file );
	unlink( $log_file );
	$GLOBALS['write_fails']                      = array();
	$held                                        = WPCPM_Institution_Agreement::option( 'recAAAAAAAAAAAAA1' );

	ck( "F5: $what whose gate the site did not save is not reported as an open account, and the miss is logged by record ID",
		array( $outcome, is_array( $held ) && ! empty( $held['settled'] ), false !== strpos( $said, 'the agreement gate of recAAAAAAAAAAAAA1 was not saved' ) ),
		array( 'agreement-later', false, true ) );
}

site_review_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['write_fails']                      = array( WPCPM_Institutions_Index::OPT_NAME );
$outcome                                     = run( 'handle_accept' );
$GLOBALS['write_fails']                      = array();
$owed                                        = get_option( WPCPM_Institution_Agreement::OPT_INDEX_OWED, array() );
ck( 'F4: an acceptance whose index row the site did not save keeps the change as owed, instead of counting it written',
	array( $outcome, 'Accepted' === ( WPCPM_Institutions_Index::row( 'recAAAAAAAAAAAAA1' )['agreement']['status'] ?? null ), isset( $owed['recAAAAAAAAAAAAA1'] ) ),
	array( 'agreement-accepted', false, true ) );
ck( 'and the sync pays it: the row says Accepted and nothing is owed any more',
	array( WPCPM_Institution_Agreement::pay_index_debts(), WPCPM_Institutions_Index::row( 'recAAAAAAAAAAAAA1' )['agreement']['status'] ?? null, get_option( WPCPM_Institution_Agreement::OPT_INDEX_OWED, array() ) ),
	array( 1, 'Accepted', array() ) );

site_review_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['write_fails']                      = array( WPCPM_Institutions_Index::OPT_NAME, WPCPM_Institution_Agreement::OPT_INDEX_OWED );
$log_file                                    = tempnam( sys_get_temp_dir(), 'wpcpm' );
$was_log                                     = ini_set( 'error_log', $log_file );
$kept                                        = WPCPM_Institution_Agreement::keep_index( 'recAAAAAAAAAAAAA1', array( 'status' => 'Accepted' ) );
ini_set( 'error_log', (string) $was_log );
$said                                        = (string) file_get_contents( $log_file );
unlink( $log_file );
$GLOBALS['write_fails']                      = array();
ck( 'F4: a change neither the row nor the list of changes owed kept is answered false and logged, never counted as kept',
	array( $kept, false !== strpos( $said, 'could not be written to its index row nor kept as owed' ), get_option( WPCPM_Institution_Agreement::OPT_INDEX_OWED, array() ) ),
	array( false, true, array() ) );

// The second review of 28 Dec 2026 (F): the same two with the write dropped without saying and this request's cache of
// options on, as WordPress keeps one. Only a read back that drops the cached copy first is the table's.
foreach ( array( 'an acceptance' => array( 'handle_accept', static function () { site_review_world(); } ), 'on file' => array( 'handle_on_file', static function () { site_on_file_world(); } ), 'a reinstatement' => array( 'handle_reinstate', static function () { revoked_world(); } ) ) as $what => $step ) {
	call_user_func( $step[1] );
	$GLOBALS['settings']['institutions_on_site'] = true;
	$GLOBALS['option_cache']                     = true;
	$GLOBALS['write_dropped']                    = array( $gate );
	$log_file                                    = tempnam( sys_get_temp_dir(), 'wpcpm' );
	$was_log                                     = ini_set( 'error_log', $log_file );
	$outcome                                     = run( $step[0] );
	ini_set( 'error_log', (string) $was_log );
	$said                                        = (string) file_get_contents( $log_file );
	unlink( $log_file );
	$GLOBALS['write_dropped']                    = array();
	$held                                        = $GLOBALS['opts'][ $gate ] ?? null;

	ck( "F: $what whose gate the database dropped without saying is not reported as an open account, and the miss is logged by record ID",
		array( $outcome, is_array( $held ) && ! empty( $held['settled'] ), false !== strpos( $said, 'the agreement gate of recAAAAAAAAAAAAA1 was not saved' ) ),
		array( 'agreement-later', false, true ) );
}

site_review_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['option_cache']                     = true;
$GLOBALS['write_fails']                      = array( WPCPM_Institutions_Index::OPT_NAME );
$GLOBALS['write_dropped']                    = array( WPCPM_Institution_Agreement::OPT_INDEX_OWED );
$log_file                                    = tempnam( sys_get_temp_dir(), 'wpcpm' );
$was_log                                     = ini_set( 'error_log', $log_file );
$kept                                        = WPCPM_Institution_Agreement::keep_index( 'recAAAAAAAAAAAAA1', array( 'status' => 'Accepted' ) );
ini_set( 'error_log', (string) $was_log );
$said                                        = (string) file_get_contents( $log_file );
unlink( $log_file );
$GLOBALS['write_fails']                      = array();
$GLOBALS['write_dropped']                    = array();
ck( 'F: a change the row did not take, whose place in the list of changes owed the database dropped without saying, is answered false and logged, never counted as owed',
	array( $kept, false !== strpos( $said, 'could not be written to its index row nor kept as owed' ), $GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ] ?? array() ),
	array( false, true, array() ) );

site_review_world();
$GLOBALS['settings']['institutions_on_site'] = true;
$GLOBALS['option_cache']                     = true;
ck( 'F: and with the cache on a healthy acceptance opens the gate in the table and owes nothing',
	array( run( 'handle_accept' ), ! empty( $GLOBALS['opts'][ $gate ]['settled'] ), $GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ] ?? array() ),
	array( 'agreement-accepted', true, array() ) );

$GLOBALS['option_cache']                     = false;
$GLOBALS['ocache']                           = array( 'options' => array(), 'notoptions' => array() );

// The outside review of the first fixes (ruling 1): the read backs compare by value and by type. Two strings that read
// as one number are two values, so a refused change from one to the other is a change not kept.
$strict = 'recAAAAAAAAAAAAA1';

/** What a call writes to the site's error log. */
function said_by( callable $call ) {
	$log_file = tempnam( sys_get_temp_dir(), 'wpcpm' );
	$was_log  = ini_set( 'error_log', $log_file );
	$answer   = $call();
	ini_set( 'error_log', (string) $was_log );
	$said = (string) file_get_contents( $log_file );
	unlink( $log_file );
	return array( $answer, $said );
}

// The list of changes owed. A template version of 01 is owed; the list then refuses the change to 1.
site_review_world();
$GLOBALS['write_fails'] = array( WPCPM_Institutions_Index::OPT_NAME );
WPCPM_Institution_Agreement::keep_index( $strict, array( 'template_version' => '01' ) );
$GLOBALS['write_fails'] = array( WPCPM_Institutions_Index::OPT_NAME, WPCPM_Institution_Agreement::OPT_INDEX_OWED );
list( $kept, $said )    = said_by( static function () use ( $strict ) { return WPCPM_Institution_Agreement::keep_index( $strict, array( 'template_version' => '1' ) ); } );
$GLOBALS['write_fails'] = array();
ck( 'Ruling 1: a change owed that the list refused, one string for another that reads as the same number, is logged as kept nowhere; the list holds the older one',
	array( $kept, false !== strpos( $said, 'could not be written to its index row nor kept as owed' ), get_option( WPCPM_Institution_Agreement::OPT_INDEX_OWED, array() )[ $strict ]['block']['template_version'] ?? null ),
	array( false, true, '01' ) );

// The index row, through the agreement path: the row holds 01 and refuses the change to 1, which is then owed.
site_review_world();
WPCPM_Institutions_Index::patch( $strict, array( 'agreement' => array( 'status' => 'Template generated', 'template_version' => '01' ) ) );
$GLOBALS['write_fails'] = array( WPCPM_Institutions_Index::OPT_NAME );
$kept                   = WPCPM_Institution_Agreement::keep_index( $strict, array( 'template_version' => '1' ) );
$GLOBALS['write_fails'] = array();
ck( 'Ruling 1: a change the index row refused, one string for another that reads as the same number, is kept as owed and not counted as written',
	array( $kept, index_row()['agreement']['template_version'], WPCPM_Institution_Agreement::owes_index( $strict ) ),
	array( false, '01', true ) );

// The gate. The two rebuilds have to fall in one second, or the time each gate holds tells them apart by itself.
site_review_world();
$tries = 0;

do {
	$GLOBALS['write_fails'] = array();
	$first                  = WPCPM_Institution_Agreement::rebuild( $strict, array( 'status' => '01' ) );
	$GLOBALS['write_fails'] = array( $gate );
	list( $second, $said )  = said_by( static function () use ( $strict ) { return WPCPM_Institution_Agreement::rebuild( $strict, array( 'status' => '1' ) ); } );
	$GLOBALS['write_fails'] = array();
} while ( ++$tries < 5 && time() !== (int) ( $first['updated'] ?? 0 ) );

ck( 'Ruling 1: a gate the table refused, one status for another that reads as the same number, is a rebuild not made, and is logged by record ID',
	array( $second, false !== strpos( $said, 'the agreement gate of recAAAAAAAAAAAAA1 was not saved' ), $GLOBALS['opts'][ $gate ]['airtable_status'] ?? null ),
	array( array(), true, '01' ) );

// And none of the three refuses a healthy write: with the table handing each option back from its serialized text,
// which keeps every type, and then with its keys in another order, which is no other value.
foreach ( array( 'from its serialized text' => 'option_from_table', 'with its keys in another order' => 'option_keys_reversed' ) as $how => $flag ) {
	site_review_world();
	$GLOBALS['option_cache'] = true;
	$GLOBALS[ $flag ]        = true;
	list( $outcome, $said )  = said_by( static function () { return run( 'handle_accept' ); } );
	$held                    = $GLOBALS['opts'][ $gate ] ?? array();
	ck( "Ruling 1: a healthy acceptance is held with the table handing each option back $how: the gate is open, its whole numbers, its true and its strings as they were written, the row says Accepted, nothing is owed and nothing is logged",
		array( $outcome, $held['settled'] ?? null, is_int( $held['v'] ?? null ), is_int( $held['agreement_id'] ?? null ) && $held['agreement_id'] > 0, is_int( $held['updated'] ?? null ), $held['airtable_status'] ?? null, index_row()['agreement']['status'], get_option( WPCPM_Institution_Agreement::OPT_INDEX_OWED, array() ), $said ),
		array( 'agreement-accepted', true, true, true, true, 'Accepted', 'Accepted', array(), '' ) );

	site_review_world();
	$GLOBALS['option_cache'] = true;
	$GLOBALS[ $flag ]        = true;
	$GLOBALS['write_fails']  = array( WPCPM_Institutions_Index::OPT_NAME );
	list( $kept, $said )     = said_by( static function () use ( $strict ) { return WPCPM_Institution_Agreement::keep_index( $strict, array( 'status' => 'Accepted', 'template_version' => '01' ), '2026-12-28', 'manager' ); } );
	$GLOBALS['write_fails']  = array();
	$owed                    = $GLOBALS['opts'][ WPCPM_Institution_Agreement::OPT_INDEX_OWED ][ $strict ] ?? array();
	ck( "Ruling 1: a change owed is kept with the table handing the list back $how, and nothing is logged: its cells are strings, its actor a whole number",
		array( $kept, $said, $owed['block']['template_version'] ?? null, $owed['confirm'] ?? null, is_int( $owed['actor'] ?? null ) ),
		array( false, '', '01', '2026-12-28', true ) );
	list( $paid, $said ) = said_by( static function () { return WPCPM_Institution_Agreement::pay_index_debts(); } );
	ck( "Ruling 1: and it is paid and taken off the list, which is then deleted, with nothing logged ($how)",
		array( $paid, $said, index_row()['agreement']['template_version'], array_key_exists( WPCPM_Institution_Agreement::OPT_INDEX_OWED, $GLOBALS['opts'] ) ),
		array( 1, '', '01', false ) );

	$GLOBALS[ $flag ]        = false;
	$GLOBALS['option_cache'] = false;
	$GLOBALS['ocache']       = array( 'options' => array(), 'notoptions' => array() );
}

// The outside review of the first fixes (ruling 2): WordPress asks two lists before an option's own cached copy, the
// names it knows absent and the options loaded at the start. Another request that read the gate while there was none,
// or holds an older one, can publish its list a moment after this request's write. The gate's read back passes both.
foreach ( array( 'lists the gate as absent' => array( 'notoptions', true ), 'publishes an older gate among the options loaded at the start' => array( 'alloptions', array( 'v' => 1, 'settled' => false ) ) ) as $what => $stale ) {
	site_review_world();
	$GLOBALS['option_cache']         = true;
	$GLOBALS['after_write'][ $gate ] = static function () use ( $gate, $stale ) { $GLOBALS['ocache'][ $stale[0] ][ $gate ] = $stale[1]; };
	list( $outcome, $said )          = said_by( static function () { return run( 'handle_accept' ); } );
	ck( "Ruling 2: an acceptance opens the account though another request $what a moment after the write: the gate is in the table, off that list, and nothing is logged",
		array( $outcome, ! empty( $GLOBALS['opts'][ $gate ]['settled'] ), WPCPM_Institution_Agreement::is_settled( $strict ), isset( $GLOBALS['ocache'][ $stale[0] ][ $gate ] ), $said ),
		array( 'agreement-accepted', true, true, false, '' ) );
	$GLOBALS['option_cache'] = false;
	$GLOBALS['ocache']       = array( 'options' => array(), 'notoptions' => array() );
}

// A list that names the option is dropped whole, and one that does not is left alone. Neither is ever written back, so
// a list another request publishes in between is never replaced by the older one. For both options the drop is for.
$forget = array(
	'the gate option'          => array( $gate, Closure::bind( static function () use ( $gate ) { self::forget_option( $gate ); }, null, 'WPCPM_Institution_Agreement' ) ),
	'the list of changes owed' => array( WPCPM_Institution_Agreement::OPT_INDEX_OWED, Closure::bind( static function () { self::forget_debts(); }, null, 'WPCPM_Institution_Agreement' ) ),
);
$absent = array( 'another_option' => true );
$loaded = array( 'blogname' => 'Example' );

foreach ( $forget as $what => $drop ) {
	list( $name, $call )     = $drop;
	$GLOBALS['option_cache'] = true;
	$GLOBALS['cache_sets']   = array();
	$dropped                 = array();

	foreach ( array( 'both' => array( true, true ), 'absent only' => array( true, false ), 'loaded only' => array( false, true ), 'neither' => array( false, false ) ) as $case => $names ) {
		$GLOBALS['ocache'] = array(
			'options'    => array( $name => 'an older copy', 'another_name' => 'kept' ),
			'notoptions' => $names[0] ? array_merge( $absent, array( $name => true ) ) : $absent,
			'alloptions' => $names[1] ? array_merge( $loaded, array( $name => 'an older value' ) ) : $loaded,
		);
		$call();
		$dropped[ $case ] = $GLOBALS['ocache'];
	}

	$own = array( 'options' => array( 'another_name' => 'kept' ) );
	ck( "Ruling 2: the drop of $what deletes its own copy and each list that names it, and leaves a list that does not as it was",
		$dropped,
		array(
			'both'        => $own,
			'absent only' => $own + array( 'alloptions' => $loaded ),
			'loaded only' => $own + array( 'notoptions' => $absent ),
			'neither'     => $own + array( 'notoptions' => $absent, 'alloptions' => $loaded ),
		) );
	ck( "Ruling 2: and the drop of $what writes neither list back", $GLOBALS['cache_sets'], array() );

	$GLOBALS['opts']['blogname']       = 'Example, newer';
	$GLOBALS['opts']['another_option'] = 'just created';
	$GLOBALS['ocache']                 = array( 'options' => array(), 'notoptions' => array_merge( $absent, array( $name => true ) ), 'alloptions' => array_merge( $loaded, array( $name => 'an older value' ) ) );
	$GLOBALS['after_list_read']        = array(
		'notoptions' => static function () use ( $name ) { $GLOBALS['ocache']['notoptions'] = array( $name => true ); },
		'alloptions' => static function () use ( $name ) { $GLOBALS['ocache']['alloptions'] = array( $name => 'an older value', 'blogname' => 'Example, newer' ); },
	);
	$call();
	ck( "Ruling 2: lists another request publishes after the drop of $what has read them are not replaced by the older ones: the changed option reads its newer value and the option just created is there",
		array( $GLOBALS['after_list_read'], isset( $GLOBALS['ocache']['notoptions'] ), isset( $GLOBALS['ocache']['alloptions'] ), get_option( 'blogname' ), get_option( 'another_option' ) ),
		array( array(), false, false, 'Example, newer', 'just created' ) );

	unset( $GLOBALS['opts']['blogname'], $GLOBALS['opts']['another_option'] );
	$GLOBALS['option_cache'] = false;
	$GLOBALS['ocache']       = array( 'options' => array(), 'notoptions' => array() );
}

// The outside review of the first fixes (ruling 4): the history says the account opened only once the gate is kept. An
// acceptance whose gate is still shut at the end of the request says only that the agreement was accepted.
$accept_said = static function () {
	return array_column( accept_rows(), 'message' );
};

site_review_world();
$GLOBALS['write_fails'] = array( $gate );
list( $outcome )        = said_by( static function () { return run( 'handle_accept' ); } );
$GLOBALS['write_fails'] = array();
ck( 'Ruling 4: an acceptance whose gate the site did not save says in the history only that the agreement was accepted, in one row',
	array( $outcome, $accept_said() ),
	array( 'agreement-later', array( 'A signed Collaboration Agreement was accepted.' ) ) );

review_world();
$GLOBALS['lock_claims'] = 0;
$GLOBALS['lock_steal']  = 2;
$outcome                = run( 'handle_accept' );
$GLOBALS['lock_steal']  = 0;
ck( 'Ruling 4: nor does one whose rebuild found the lock held say the account opened',
	array( $outcome, $accept_said() ),
	array( 'agreement-later', array( 'A signed Collaboration Agreement was accepted.' ) ) );

site_review_world();
run( 'handle_accept' );
ck( 'Ruling 4: in site mode the history holds the move of the stage and then the acceptance, the two rows of one press',
	array_column( $GLOBALS['audit'], 'kind' ),
	array( WPCPM_Institution_Talks::LOG_STAGE, WPCPM_Institution_Agreement::LOG_ACCEPT ) );

foreach ( array( 'in site mode' => 'site_review_world', 'outside site mode' => 'review_world' ) as $where => $world ) {
	$world();
	ck( "Ruling 4: a healthy acceptance $where says the account opened, in one row, and the gate is open",
		array( run( 'handle_accept' ), $accept_said(), WPCPM_Institution_Agreement::is_settled( $strict ) ),
		array( 'agreement-accepted', array( 'A signed Collaboration Agreement was accepted, and the institution\'s account opened.' ), true ) );
}

// The next outside review: a callback on an option's update may throw once the agreement is accepted. The exception
// reaches the caller as it was, and the history holds the one row all the same, which does not say the account opened.
foreach ( array( 'the gate' => $gate, 'the index row' => WPCPM_Institutions_Index::OPT_NAME ) as $what => $option_name ) {
	$id                                     = site_review_world();
	$thrown                                 = new RuntimeException( 'example option hook threw' );
	$caught                                 = null;
	$GLOBALS['after_write'][ $option_name ] = static function () use ( $thrown ) { throw $thrown; };
	$_POST[ WPCPM_Request::CONFIRMED ]      = '1';

	try {
		WPCPM_Institution_Agreement::handle_accept();
	} catch ( Exception $e ) {
		$caught = $e;
	}

	$events = array_column( get_post_meta( $id, WPCPM_Institution_Agreement::META_EVENT ), 'event' );
	ck( "Ruling 4: an acceptance whose write of $what throws passes the exception on as it was, stays accepted with its event, and is in the history in one row that does not say the account opened",
		array( $caught === $thrown, $caught ? $caught->getMessage() : '', get_post_meta( $id, WPCPM_Institution_Agreement::META_STATE, true ), count( array_keys( $events, WPCPM_Institution_Agreement::EVENT_ACCEPTED, true ) ), $accept_said() ),
		array( true, 'example option hook threw', 'accepted', 1, array( 'A signed Collaboration Agreement was accepted.' ) ) );
	unset( $GLOBALS['after_write'][ $option_name ] );
}

$GLOBALS['settings']['institutions_on_site'] = false;

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
