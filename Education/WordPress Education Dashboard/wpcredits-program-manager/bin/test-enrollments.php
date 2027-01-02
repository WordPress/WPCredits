<?php
/**
 * The site's record of an enrollment (Students and mentors off Airtable, release 1, tasks A3 and A4): one private
 * post of the type `wpcpm_enrollment` per enrollment, every field in post meta, found by its key or an old Airtable
 * ID, by its person, and changed under the person's lock.
 *
 * What is pinned here and why:
 *
 * - **The public face is 4.4's**, and nothing more (by reflection), `fill()` and `remove()` of task A15a among it.
 * - **`fill()` (A15a)** writes by hash and takes no lock, fires no action, keeps the key of its first write, takes up
 *   a half-written post, never writes a removed one, writes one `enrollment_filled` row and puts everything back when
 *   the log refuses it, one copy of each Airtable row, a post already doubled healed at its next fill (item 165); **`remove()`** gives the status `wpcpm_removed` with one history row, and deletes nothing.
 * - **The type is invisible everywhere,** and the status `wpcpm_removed` is registered here, by the real call,
 *   with 4.1's arguments. The mentor records and the notes only write it.
 * - **`insert()`** writes a private post, the account as its author and the key alone as its title, every field
 *   under its meta key, the address trimmed and lowercased, and the Airtable IDs as one row each.
 * - **`insert()` refuses** a malformed key, a key already held, an unknown field and an unknown state, and writes
 *   nothing then; a write the database refuses is said (`wpcpm_enr_write`, section 11, item 13).
 * - **A post half written** (inserted, its key never written) is taken up again by its title, compared exactly,
 *   and no reader answers it (section 11, item 17).
 * - **`find_by_key()`** answers by the key, then the Students Reports ID, then the Students ID; a removed
 *   enrollment only when asked (item 14). Every query names its statuses, never `any`.
 * - **Text in every script comes back byte for byte,** a report answer and a file name among it.
 * - **`delete_all()`** removes every post of the type at both statuses, with its meta. Uninstall only.
 * - **By person (A4):** `by_person()` and `by_email()` list a person's enrollments by start date, then post ID;
 *   `current_of()` finds the one at a current state. A removed enrollment counts as gone (item 14); a post whose
 *   author is no account any more is found under that author ID (item 38).
 * - **One current enrollment per person (A4):** `insert()` refuses a second, for an account or an address in any
 *   letter case, and takes the person's lock itself, so a second insert made while the first holds the lock is
 *   refused and writes nothing.
 * - **The person's lock (A4):** `lock_name()`'s two forms; `with_lock()` refuses while the lock is held and lets it
 *   go after the work, a thrown exception included. The lock is `WPCPM_Lock` itself, on the options stand-in of
 *   `bin/stubs/options-lock-wpdb.php`.
 * - **`patch()` (A4)** writes only what changes, under the lock, refuses the state's three fields and the fields no
 *   patch writes, and fires `wpcpm_enrollment_changed` once, after the lock is let go.
 * - **Item 46:** `by_person()` and `by_email()` prime the post and meta caches once per lookup (the stand-in of
 *   `_prime_post_caches()` counts it); a partial `patch()` answers a `WP_Error` that carries what it wrote; an
 *   `email` that is not a string is refused, and so is emptying the address of a person with no account.
 * - **Nothing leaves the site:** no email, no Airtable request, no option; the one action is `patch()`'s.
 *
 * The post meta stand-in gives scalars back as strings, as `get_post_meta()` does (section 11, item 18), and keeps
 * one row per value, so the Airtable IDs are read the way core reads them; `update_post_meta()` with no previous
 * value sets every row of a key, as core's does (item 165). The database compares a title and a
 * meta value without regard to letter case, so the query stand-in does too; and, as WP_Query, it drops from a list
 * of statuses every one not registered when it runs, so the suite proves that the registration of `init` matters.
 *
 * Run from the plugin root:  php bin/test-enrollments.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_types']    = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['hooks']         = array();
$GLOBALS['calls']         = array();
$GLOBALS['queries']       = array();
$GLOBALS['mails']         = array();
$GLOBALS['remote']        = array();
$GLOBALS['actions']       = array();
$GLOBALS['fired']         = array();
$GLOBALS['opts']          = array(); // The options table, as far as the person's lock (WPCPM_Lock) reaches it.
$GLOBALS['events']        = array(); // The order of the lock's statements and the actions fired.

// A request's own copy of each post's row and of its meta, as WordPress keeps them, for the checks that turn the
// copies on (`wpcpm_test_new_request( true )`): taken when the posts are primed or at the first read of a post, let go
// when this request writes that post's meta or its row (as core does) or asks for it with wp_cache_delete(), and never
// told of another request's write, which goes straight into `$GLOBALS['posts']` and `$GLOBALS['pmeta']`. A query reads
// the tables. Each time a post's row or meta is taken from the table its ID is kept (`post_loads`, `meta_loads`), and
// every wp_cache_delete() is kept (`cache_deletes`). With the copies off, as in every check before they are turned on,
// every read is the table's.
$GLOBALS['request_copies'] = false;
$GLOBALS['pcopies']        = array();
$GLOBALS['mcopies']        = array();
// With the copies on, a query for IDs is answered again from this request's copy of its answer, as WP_Query answers
// a repeated query from its 'post-queries' copy, salted with the posts' last change: let go of whenever this request
// writes any post's row or meta, never by another request's write, and never kept for a query that asks with
// `cache_results` false.
$GLOBALS['qcopies']        = array();
$GLOBALS['post_loads']     = array();
$GLOBALS['meta_loads']     = array();
$GLOBALS['cache_deletes']  = array();

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_data( $code = '' ) {
		return $this->data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_name   = '';
	public $post_author = '0';
	public $post_content = '';
}

/** Every call the class makes to a writer, by name, so a check can say none was made. */
function wpcpm_test_call( $name, $args ) {
	$GLOBALS['calls'][] = array( $name, $args );
}

function wpcpm_test_calls( $name ) {
	return count(
		array_filter(
			$GLOBALS['calls'],
			static function ( $call ) use ( $name ) {
				return $call[0] === $name;
			}
		)
	);
}

/**
 * How many posts that are no history row were updated since the calls were last cleared: since eraser fix 7 a history
 * row's words are written by an update of their own, after the key that lists the row.
 */
function wpcpm_test_record_updates() {
	return count(
		array_filter(
			$GLOBALS['calls'],
			static function ( $call ) {
				$id = (int) ( $call[1]['ID'] ?? 0 );

				return 'wp_update_post' === $call[0] && ! ( isset( $GLOBALS['posts'][ $id ] ) && 'wpcpm_audit_entry' === $GLOBALS['posts'][ $id ]->post_type );
			}
		)
	);
}

/** How many writes of any kind were made since the calls were last cleared. */
function wpcpm_test_writes() {
	return array(
		'wp_insert_post'   => wpcpm_test_calls( 'wp_insert_post' ),
		'wp_update_post'   => wpcpm_test_calls( 'wp_update_post' ),
		'update_post_meta' => wpcpm_test_calls( 'update_post_meta' ),
		'add_post_meta'    => wpcpm_test_calls( 'add_post_meta' ),
		'delete_post_meta' => wpcpm_test_calls( 'delete_post_meta' ),
	);
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback );
}

function do_action( $hook, ...$args ) {
	wpcpm_test_call( 'do_action', array( $hook ) );
	$GLOBALS['actions'][] = array_merge( array( $hook ), $args );
	$GLOBALS['fired'][]   = $hook; // Every action of the run, never cleared.
	$GLOBALS['events'][]  = 'action ' . $hook;
}

function register_post_type( $type, $args ) {
	$GLOBALS['post_types'][ $type ] = $args;
}

function register_post_status( $status, $args = array() ) {
	wpcpm_test_call( 'register_post_status', array( $status ) );
	$GLOBALS['post_statuses'][ $status ] = $args;
}

/** The statuses a query knows: WordPress's own, and those registered so far in this request. */
function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

function update_meta_cache( $type, $ids ) {}

// What the audit log's writer and readers call (task A6), as core's do for the values the suite gives them.
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function absint( $number ) {
	return abs( (int) $number );
}

function wp_date( $format, $timestamp = null ) {
	return '2026-11-27 10:00';
}

// A row's time: a second per ID after a fixed start, so the rows written one after another are in order.
function get_post_time( $format, $gmt = false, $post = null, $translate = false ) {
	return 1764000000 + (int) ( is_object( $post ) ? $post->ID : $post );
}

// Core's priming of the post and meta caches for a list of IDs, counted: a lookup primes once for every post it
// found, never once per post (section 11, item 46). With the copies on, the posts' rows, and their meta when asked,
// become this request's copies; a post already copied is skipped, as core skips one already cached.
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	wpcpm_test_call( '_prime_post_caches', array( array_map( 'intval', (array) $ids ), $update_term_cache, $update_meta_cache ) );

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		foreach ( (array) $ids as $id ) {
			wpcpm_test_copy_post( $id );

			if ( $update_meta_cache ) {
				wpcpm_test_copy_meta( $id );
			}
		}
	}
}

/** This request's copy of a post's row, taken from the table when it holds none: a clone, so the table's later writes stay out of it. */
function wpcpm_test_copy_post( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['pcopies'] ) ) {
		$GLOBALS['post_loads'][]         = (int) $id;
		$GLOBALS['pcopies'][ (int) $id ] = isset( $GLOBALS['posts'][ (int) $id ] ) ? clone $GLOBALS['posts'][ (int) $id ] : null;
	}
}

/** This request's copy of a post's meta, taken whole from the table when it holds none. */
function wpcpm_test_copy_meta( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['mcopies'] ) ) {
		$GLOBALS['meta_loads'][]         = (int) $id;
		$GLOBALS['mcopies'][ (int) $id ] = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	}
}

/** A post's meta rows as the table holds them, past this request's copy: what a query reads. */
function wpcpm_test_table_meta( $id, $key ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
}

// Core's wp_cache_delete(), as far as the copies kept here: a post's row or its meta. Every call is kept.
function wp_cache_delete( $key, $group = '' ) {
	if ( 'users' === $group ) {
		unset( $GLOBALS['guard_user_copies'][ (int) $key ] );
	}
	$GLOBALS['cache_deletes'][] = array( $key, $group );

	if ( 'posts' === $group ) {
		unset( $GLOBALS['pcopies'][ (int) $key ] );
	}

	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['mcopies'][ (int) $key ] );
	}

	return true;
}

/** A new request: no copy kept, nothing loaded or let go yet; the copies kept from here on when `$copies`. */
function wpcpm_test_new_request( $copies ) {
	$GLOBALS['request_copies'] = (bool) $copies;
	$GLOBALS['pcopies']        = array();
	$GLOBALS['mcopies']        = array();
	$GLOBALS['qcopies']        = array();
	$GLOBALS['post_loads']     = array();
	$GLOBALS['meta_loads']     = array();
	$GLOBALS['cache_deletes']  = array();
	$GLOBALS['actions']        = array();
}

/**
 * Another request, played in the middle of this one: it keeps copies of its own, and what it loads, lets go of and
 * fires is not counted among this request's. What it wrote is in the tables; this request's copies know nothing of it.
 *
 * @param callable $work The other request.
 * @return mixed What it answered.
 */
function wpcpm_test_other_request( callable $work ) {
	$mine = array();

	foreach ( array( 'pcopies', 'mcopies', 'qcopies', 'post_loads', 'meta_loads', 'cache_deletes', 'actions' ) as $kept ) {
		$mine[ $kept ]     = $GLOBALS[ $kept ];
		$GLOBALS[ $kept ] = array();
	}

	try {
		return $work();
	} finally {
		foreach ( $mine as $kept => $value ) {
			$GLOBALS[ $kept ] = $value;
		}
	}
}

/** The ID lists the lookups primed, in order, since the calls were last cleared. */
function wpcpm_test_primed() {
	$primed = array();

	foreach ( $GLOBALS['calls'] as $call ) {
		if ( '_prime_post_caches' === $call[0] ) {
			$primed[] = $call[1];
		}
	}

	return $primed;
}

// A real slash and unslash pair, as core's: core unslashes post meta and a post's fields on the way in, so a
// writer that forgets to slash loses a backslash, and the byte-for-byte checks below would see it.
function wp_slash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_slash', $value );
	}

	return is_string( $value ) ? addslashes( $value ) : $value;
}

function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_insert_post', $postarr );

	// A history row is marked among the events, so a check can say it was written under the lock, before the action.
	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['events'][] = 'history row';

		// Another failure played at the moment the log is asked, once: the put-back after a refused row, for one.
		if ( isset( $GLOBALS['on_audit_insert'] ) && is_callable( $GLOBALS['on_audit_insert'] ) ) {
			$hook                       = $GLOBALS['on_audit_insert'];
			$GLOBALS['on_audit_insert'] = null;
			$hook();
		}
	}

	if ( ! empty( $GLOBALS['insert_fails'] ) || ( isset( $GLOBALS['insert_fails_type'] ) && $GLOBALS['insert_fails_type'] === ( $postarr['post_type'] ?? '' ) ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}

	$post->ID          = $id;
	$post->post_author = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';

	$GLOBALS['posts'][ $id ] = $post;
	$GLOBALS['qcopies']      = array();

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', $postarr );

	// A post update the database refuses: a record's, not a history row's words.
	if ( ! empty( $GLOBALS['update_fails'] ) && ! ( isset( $GLOBALS['posts'][ (int) ( $postarr['ID'] ?? 0 ) ] ) && 'wpcpm_audit_entry' === $GLOBALS['posts'][ (int) $postarr['ID'] ]->post_type ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	foreach ( array( 'post_title', 'post_status', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = $postarr[ $field ];
		}
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	// As core's clean_post_cache(): this request's copies of the post's row and meta are let go, and its queries'.
	unset( $GLOBALS['pcopies'][ $id ], $GLOBALS['mcopies'][ $id ] );
	$GLOBALS['qcopies'] = array();

	return $id;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		wpcpm_test_copy_post( $id );

		return null === $GLOBALS['pcopies'][ (int) $id ] ? null : clone $GLOBALS['pcopies'][ (int) $id ];
	}

	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}

function get_post_status( $id ) {
	$post = get_post( $id );

	return $post ? $post->post_status : false;
}

// A scalar comes back from post meta as a string, as core gives it (false and null as ''); an array is
// serialized and comes back with its own types (section 11, item 18).
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return null === $value ? '' : (string) $value;
}

// One row per value, as the meta table keeps them: single answers the first row, or '' for none; otherwise every row.
// With the copies on, from this request's copy of the post's meta.
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		wpcpm_test_copy_meta( $id );
		$rows = isset( $GLOBALS['mcopies'][ (int) $id ][ $key ] ) ? $GLOBALS['mcopies'][ (int) $id ][ $key ] : array();
	} else {
		$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	}

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

// As core's update_metadata() with no previous value: false for a write the database refuses, and false too for a
// value already held (one row holding it, or every row holding it, as MySQL counts no changed row then); a key with
// no row gets one; and a key of several rows has EVERY row set to the value (section 11, item 165).
function update_post_meta( $id, $key, $value ) {
	wpcpm_test_call( 'update_post_meta', array( $id, $key ) );

	// A request cut short at this write: nothing after it runs, no put-back among it.
	if ( ( $GLOBALS['dies_at_key'] ?? '' ) === $key ) {
		$GLOBALS['dies_at_key'] = '';
		throw new RuntimeException( 'The request was cut short.' );
	}

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'update_post_meta', $key ) ) {
		return false;
	}

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	// A write of this request lets go of its copy of the post's meta, as core's does.
	if ( array() === $rows ) {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
		unset( $GLOBALS['mcopies'][ (int) $id ] );
		$GLOBALS['qcopies'] = array();
		return true;
	}

	$set = array_fill( 0, count( $rows ), $value );

	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

/**
 * One chosen call refused: `$GLOBALS['refuse_call']` = array( function, meta key, n ) refuses the n-th call of that
 * function on that key from the moment it is set, once (the wave's review: a put-back's delete or add refused).
 */
function wpcpm_test_refused( $function, $key ) {
	if ( ! isset( $GLOBALS['refuse_call'] ) || ! is_array( $GLOBALS['refuse_call'] ) || $function !== $GLOBALS['refuse_call'][0] || $key !== $GLOBALS['refuse_call'][1] ) {
		return false;
	}

	if ( --$GLOBALS['refuse_call'][2] > 0 ) {
		return false;
	}

	$GLOBALS['refuse_call'] = null;

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key, $unique ) );

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'add_post_meta', $key ) ) {
		return false;
	}

	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

// As core's: with a value, only the rows holding it go; without one, every row of the key. False when none was there.
function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'delete_post_meta', $key ) ) {
		return false;
	}

	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( '' === $value || null === $value ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['mcopies'][ (int) $id ] );
		$GLOBALS['qcopies'] = array();
		return array() !== $rows;
	}

	$kept = array_values( array_filter( $rows, static function ( $row ) use ( $value ) { return serialize( $row ) !== serialize( wpcpm_test_as_meta( wp_unslash( $value ) ) ); } ) );

	if ( count( $kept ) === count( $rows ) ) {
		return false;
	}

	if ( array() === $kept ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	} else {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = $kept;
	}

	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ], $GLOBALS['pcopies'][ (int) $id ], $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();
	return true;
}

function wp_trash_post( $id ) {
	wpcpm_test_call( 'wp_trash_post', array( $id ) );
	return false;
}

function update_option( $name, $value, $autoload = null ) {
	wpcpm_test_call( 'update_option', array( $name ) );
	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name ) );
	return true;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['remote'][] = $url;
	return new WP_Error( 'http_request_failed', 'no network in a suite' );
}

function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

/**
 * The query, stood in: by type, by the statuses named, by title, by author and by one meta pair, in post ID
 * order. A title and a meta value are compared without regard to letter case, as the database compares them. It
 * records every call, so a check can read the statuses each one named. It reads the tables, past any request's copy
 * of a post; with the copies on, a query for IDs asked again in the request is answered from its copy (`qcopies`).
 */
function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

	$copy_key = serialize( $args );
	$copied   = ! empty( $GLOBALS['request_copies'] ) && 'ids' === ( $args['fields'] ?? '' ) && ( ! array_key_exists( 'cache_results', $args ) || false !== $args['cache_results'] );

	if ( $copied && array_key_exists( $copy_key, $GLOBALS['qcopies'] ) ) {
		return $GLOBALS['qcopies'][ $copy_key ];
	}

	$out = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		$statuses = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';

		if ( 'any' === $statuses ) {
			if ( in_array( $post->post_status, array( 'trash', 'auto-draft', 'wpcpm_removed' ), true ) ) {
				continue;
			}
		} elseif ( ! in_array( $post->post_status, array_intersect( (array) $statuses, wpcpm_test_registered_statuses() ), true ) ) {
			// As WP_Query reads a list of statuses: it keeps only the ones registered when it runs and drops the rest
			// without a word, so a post at a status nobody registered yet is found by no list.
			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( (string) $post->post_title, (string) $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		// As WP_Query: `author` of 0 filters nothing, so a query for the posts of no account names author__in.
		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		// A meta_query of key and value clauses, all of them to match, compared as the database compares them.
		$clauses_hold = true;

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}

			$found = false;

			foreach ( wpcpm_test_table_meta( $post->ID, $clause['key'] ) as $have ) {
				if ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) {
					$found = true;
				} elseif ( is_scalar( $have ) && wpcpm_test_loose( $have ) === wpcpm_test_loose( $clause['value'] ?? '' ) ) {
					$found = true;
				}
			}

			$clauses_hold = $clauses_hold && $found;
		}

		if ( ! $clauses_hold ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$want  = (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' );
			$match = false;

			foreach ( wpcpm_test_table_meta( $post->ID, $args['meta_key'] ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && wpcpm_test_loose( $have ) === wpcpm_test_loose( $want ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue;
			}
		}

		$out[] = $post;
	}

	// Newest first when the date is asked for descending (the audit's readers), else by post ID.
	$newest_first = isset( $args['orderby'] ) && is_array( $args['orderby'] ) && 'DESC' === ( $args['orderby']['date'] ?? '' );

	usort(
		$out,
		static function ( $a, $b ) use ( $newest_first ) {
			return $newest_first ? $b->ID - $a->ID : $a->ID - $b->ID;
		}
	);

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}

	if ( 'ids' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ) {
		$out = array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}

	if ( $copied ) {
		$GLOBALS['qcopies'][ $copy_key ] = $out;
	}

	return $out;
}

/**
 * A value as the database compares it: without regard to letter case or accents, and with trailing spaces
 * ignored, as a collation that pads with spaces matches. Enough letters for the addresses of this suite.
 */
function wpcpm_test_loose( $value ) {
	$folded = strtr( (string) $value, array( 'á' => 'a', 'Á' => 'A', 'é' => 'e', 'É' => 'E', 'ó' => 'o', 'Ó' => 'O', 'ą' => 'a', 'ę' => 'e', 'ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z' ) );

	return rtrim( strtolower( $folded ), ' ' );
}

/**
 * The accounts, stood in: an ID and an address each. `get_user_by( 'email' )` finds an address as the database
 * finds it (`wpcpm_test_loose()`), so a check can show that only the address held exactly counts.
 */
$GLOBALS['users'] = array();

function wpcpm_test_user( $id, $email ) {
	$GLOBALS['users'][ $id ] = (object) array(
		'ID'         => $id,
		'user_email' => $email,
		'user_login' => 'account' . $id,
	);
}

function get_userdata( $id ) {
	if ( isset( $GLOBALS['guard_user_copies'][ (int) $id ] ) ) {
		return $GLOBALS['guard_user_copies'][ (int) $id ];
	}
	return is_numeric( $id ) && isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && wpcpm_test_loose( $user->user_email ) === wpcpm_test_loose( $value ) ) {
			return $user;
		}

		if ( 'id' === $field && $user->ID === (int) $value ) {
			return $user;
		}
	}

	return false;
}

/**
 * The Airtable client, stood in whole (the class is not loaded here): every request fails and is recorded,
 * so the last checks can say the record asked Airtable nothing.
 */
class WPCPM_Airtable {
	public static $asked = array();

	public function __construct( ...$args ) {
		self::$asked[] = '__construct';
	}

	public function __call( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}

	public static function __callStatic( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}
}

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

/**
 * The options table of the lock, with one more door: a check can play another request once, just before the next
 * lock is taken, so the stored record changes between the writer's first read and its lock (`$take_hook`).
 */
class WPCPM_Test_Take_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;

	public function query( $sql ) {
		if ( is_callable( $this->take_hook ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
			$hook            = $this->take_hook;
			$this->take_hook = null;
			$hook();
		}

		return parent::query( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Take_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';

$total = 0;
$fails = 0;

function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;

	if ( $actual === $expected ) {
		echo "  ok   {$label}\n";
		return;
	}

	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';

// The mark an erasure writes on a record first (`WPCPM_People_Privacy::mark()`), as `wp_hash()` of an address.
const WPCPM_TEST_MARK = 'mark-of-erased.person-at-example.org';

/**
 * The store's erase as the eraser calls it: the record marked first, unless it carries a mark already, erased under
 * that mark, and the mark the call put on it taken off again, as the eraser's read-back takes it off.
 *
 * @param int $post_id The enrollment's post ID.
 * @param int $actor   Who erases.
 * @return array|WP_Error What the store answers.
 */
function wpcpm_test_erase( $post_id, $actor ) {
	$marked = ! empty( $GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_erasing'] );

	if ( ! $marked ) {
		$GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_erasing'] = array( WPCPM_TEST_MARK );
	}

	$answer = WPCPM_Enrollments::erase( $post_id, $actor, WPCPM_TEST_MARK );

	if ( ! $marked ) {
		unset( $GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_erasing'] );
	}

	return $answer;
}

// The accounts used by the store fixtures exist independently of the records they hold.
foreach ( range( 1, 1500 ) as $fixture_account ) {
	$GLOBALS['users'][ $fixture_account ] = (object) array( 'ID' => $fixture_account, 'user_email' => '' );
}


$student_a = 'recSTUA000000000A'; // A Students Reports record ID kept as the key.
$student_b = 'enrSITE00000000B1'; // A key made on the site.
$students_a = 'recSTUDENTS0000A1'; // Student A's Students row.
$feedback_a = 'recFEEDBACK0000A1'; // Student A's Feedback row.

/**
 * The address a fixture gives, padded and capitalized as a form might send it: Student A's for a person with no
 * account, and one of its own for each enrollment an account holds, since a person held by an account is also
 * known by the address their enrollment is stored at, and two accounts at one address would be one person.
 */
function fixture_address( $user_id, $key ) {
	return ( is_int( $user_id ) && $user_id > 0 ) || ( is_string( $user_id ) && '' !== $user_id && '0' !== $user_id ) ? '  Student.A+' . $key . '@Example.TEST ' : '  Student.A@Example.TEST ';
}

/** Every field of an enrollment, as a writer would give it. */
function enrollment_fields( $key, $user_id, $state = 'enrolled', array $over = array() ) {
	if ( is_int( $user_id ) && $user_id > 0 && ! isset( $GLOBALS['users'][ $user_id ] ) ) {
		$GLOBALS['users'][ $user_id ] = (object) array( 'ID' => $user_id, 'user_email' => 'account.' . $user_id . '@example.org' );
	}
	return array_merge(
		array(
			'user_id'      => $user_id,
			'key'          => $key,
			'name'         => 'Student A',
			'email'        => fixture_address( $user_id, $key ),
			'username'     => 'student-a',
			'track'        => 'designer',
			'status'       => 'In Sensei',
			'state'        => $state,
			'closed_from'  => '',
			'reason'       => '',
			'institution'  => 'recINST000000084A',
			'mentor'       => 'recMNTA000000000A',
			'tutor'        => array(
				'name'  => 'Tutor A',
				'email' => 'tutor.a@example.test',
			),
			'start'        => '2026-10-01',
			'end'          => '2027-01-31',
			'hours'        => '12.5',
			'answers'      => array(
				'Main Contribution Team' => 'Polyglots',
				'Personal Website URL'   => 'https://example.test/student-a',
			),
			'files'        => array(
				'Screenshot 1' => array( 41 ),
			),
			'edited'       => '2026-11-20 08:00:00',
			'registration' => array(
				'Languages' => array( 'English' ),
			),
			'graduation'   => array(),
			'graduates_on' => '',
			'alumni'       => array(),
			'feedback'     => array(),
			'help_desk'    => 'https://example.test/help/1',
			'mailed'       => array(),
			'airtable'     => array(
				'students' => 'recSTUDENTS0000A1',
				'reports'  => $key,
				'feedback' => 'recFEEDBACK0000A1',
			),
		),
		$over
	);
}

/** The posts of the type the suite holds. */
function enrollment_posts() {
	return array_values(
		array_filter(
			$GLOBALS['posts'],
			static function ( $p ) {
				return 'wpcpm_enrollment' === $p->post_type;
			}
		)
	);
}

echo "=== The public face is 4.4's, for the parts this task builds ===\n";

$reflection = new ReflectionClass( 'WPCPM_Enrollments' );
ck( 'the class is final', $reflection->isFinal(), true );

$public_methods = array();
foreach ( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$params = array();
	foreach ( $method->getParameters() as $param ) {
		$params[] = '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
	}
	$public_methods[ $method->getName() ] = ( $method->isStatic() ? 'static ' : '' ) . '(' . implode( ', ', $params ) . ')';
}
ksort( $public_methods );
ck(
	'the public methods and their parameters, every one static, fill(), remove(), the writers of the site, patch_entries() and release_account() among them, history_sentence(), erase() under the mark it is handed, erasing_refusal() for the state move, with_key() for the writers outside the store (fix 6), and look_up() and read_all(), which answer find_by_key() for many keys at once (1.123.186)',
	$public_methods,
	array(
		'account_guard_name'   => 'static ($user_id)',
		'assign_account'       => 'static ($post_id, $user_id, $actor, $ground)',
		'by_email'             => 'static ($email)',
		'by_person'            => 'static ($user_id, $fresh = false)',
		'clear_access'         => 'static ($post_id, $actor = 0)',
		'current_of'           => 'static ($user_id, $email = \'\')',
		'current_of_person'    => 'static ($user_id, $email = \'\', $except = 0)',
		'delete_all'           => 'static ()',
		'erase'                => 'static ($post_id, $actor, $mark)',
		'erasing_refusal'      => 'static ($post_id)',
		'fill'                 => 'static ($fields, $hash, $post_id = 0, $locks = array (' . "\n" . '))',
		'find_by_key'          => 'static ($key, $with_removed = false)',
		'get'                  => 'static ($post_id)',
		'history_sentence'     => 'static ($entry)',
		'init'                 => 'static ()',
		'insert'               => 'static ($fields, $actor = 0, $ground = \'system\', $source = \'\', $confirmed = false)',
		'is_erased'            => 'static ($record)',
		'lock_name'            => 'static ($user_id, $email = \'\')',
		'look_up'              => 'static ($keys)',
		'old_records_words'    => 'static ($text)',
		'on_track'             => 'static ($track)',
		'patch'                => 'static ($post_id, $changes, $actor, $ground, $expect = array (' . "\n" . '))',
		'patch_entries'        => 'static ($post_id, $field, $set, $unset, $actor, $ground)',
		'read_all'             => 'static ($records, $changed)',
		'register_post_status' => 'static ()',
		'register_post_type'   => 'static ()',
		'release_account'      => 'static ($user_id, $actor, $ground, $mentors = array (' . "\n" . '))',
		'remove'               => 'static ($key, $actor)',
		'stamp_mailed'         => 'static ($post_id, $key, $stamp, $locks = array (' . "\n" . '))',
		'unstamp_mailed'       => 'static ($post_id, $keys, $locks = array (' . "\n" . '))',
		'with_key'             => 'static ($key, $work)',
		'with_lock'            => 'static ($user_id, $email, $work, $ttl = 30)',
	)
);

$public_constants = array();
foreach ( $reflection->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$public_constants[] = $constant->getName();
	}
}
$expected_meta_constants = array();
foreach ( array( 'key', 'name', 'email', 'username', 'track', 'status', 'state', 'current', 'closed_from', 'reason', 'institution', 'mentor', 'tutor', 'start', 'end', 'hours', 'answers', 'files', 'edited', 'registration', 'access', 'graduation', 'graduates_on', 'alumni', 'feedback', 'help_desk', 'mailed', 'airtable', 'source' ) as $field ) {
	$expected_meta_constants[] = 'META_' . strtoupper( $field );
}
$expected_constants = array_merge( array( 'POST_TYPE' ), $expected_meta_constants, array( 'FIELDS', 'LOCK_PREFIX', 'LOCK_TTL', 'READ_STATUSES', 'ALL_STATUSES' ) );
sort( $expected_constants );
sort( $public_constants );
ck( 'the public constants are 4.4\'s: the type, one META_ per meta key, FIELDS, the lock\'s two and the statuses; every other constant is private', $public_constants, $expected_constants );

echo "\n=== The type and the status ===\n";

WPCPM_Enrollments::init();
ck(
	'init() hooks the type\'s and the status\'s registrations on init, and nothing else',
	$GLOBALS['hooks'],
	array(
		array( 'init', array( 'WPCPM_Enrollments', 'register_post_type' ) ),
		array( 'init', array( 'WPCPM_Enrollments', 'register_post_status' ) ),
	)
);

WPCPM_Enrollments::register_post_type();
$args = isset( $GLOBALS['post_types']['wpcpm_enrollment'] ) ? $GLOBALS['post_types']['wpcpm_enrollment'] : array();
ck( 'the type is wpcpm_enrollment, within WordPress\'s twenty characters', array( WPCPM_Enrollments::POST_TYPE, strlen( WPCPM_Enrollments::POST_TYPE ) <= 20, isset( $GLOBALS['post_types']['wpcpm_enrollment'] ) ), array( 'wpcpm_enrollment', true, true ) );
ck(
	'not public, not queryable, not searchable, no UI, no menu, no REST, no menus screen, no archive, no rewrite, no query variable, not exported, not deleted with a user',
	array(
		$args['public'] ?? null,
		$args['publicly_queryable'] ?? null,
		$args['exclude_from_search'] ?? null,
		$args['show_ui'] ?? null,
		$args['show_in_menu'] ?? null,
		$args['show_in_rest'] ?? null,
		$args['show_in_nav_menus'] ?? null,
		$args['has_archive'] ?? null,
		$args['rewrite'] ?? null,
		$args['query_var'] ?? null,
		$args['can_export'] ?? null,
		$args['delete_with_user'] ?? null,
	),
	array( false, false, true, false, false, false, false, false, false, false, false, false )
);
ck( 'a capability pair of its own, mapped', array( $args['capability_type'] ?? null, $args['map_meta_cap'] ?? null ), array( array( 'wpcpm_enrollment', 'wpcpm_enrollments' ), true ) );

ck( 'no status is registered before register_post_status() runs', $GLOBALS['post_statuses'], array() );
$early_key = 'enrEARLY000000001';
$early_id  = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'wpcpm_removed', 'post_title' => $early_key ) );
$GLOBALS['pmeta'][ $early_id ]['_wpcpm_enr_key'] = array( $early_key );
ck( 'before init registers the status, a lookup with $with_removed misses a removed post: no query may run earlier', WPCPM_Enrollments::find_by_key( $early_key, true ), 0 );
WPCPM_Enrollments::register_post_status();
$status_calls = wpcpm_test_calls( 'register_post_status' );
ck(
	'the status wpcpm_removed is registered by the real call, with 4.1\'s arguments exactly',
	$GLOBALS['post_statuses'],
	array(
		'wpcpm_removed' => array(
			'public'                    => false,
			'internal'                  => true,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => false,
			'show_in_admin_status_list' => false,
		),
	)
);
ck( 'under the one name of WPCPM_People_Keys::STATUS_REMOVED', array_keys( $GLOBALS['post_statuses'] ), array( WPCPM_People_Keys::STATUS_REMOVED ) );
ck( 'and once it is registered, the same lookup finds it', WPCPM_Enrollments::find_by_key( $early_key, true ), $early_id );
unset( $GLOBALS['posts'][ $early_id ], $GLOBALS['pmeta'][ $early_id ] );

ck( 'the statuses: readers at private, the removed lookups and delete_all() at private and wpcpm_removed', array( WPCPM_Enrollments::READ_STATUSES, WPCPM_Enrollments::ALL_STATUSES, WPCPM_Enrollments::ALL_STATUSES[1] === WPCPM_People_Keys::STATUS_REMOVED ), array( array( 'private' ), array( 'private', 'wpcpm_removed' ), true ) );
ck( 'the person\'s lock: its prefix and how long it is held (4.1)', array( WPCPM_Enrollments::LOCK_PREFIX, WPCPM_Enrollments::LOCK_TTL ), array( 'wpcpm_person_', 30 ) );
ck(
	'the fields by name, each under its meta key, in design 3.2\'s order',
	WPCPM_Enrollments::FIELDS,
	array(
		'key'          => '_wpcpm_enr_key',
		'name'         => '_wpcpm_enr_name',
		'email'        => '_wpcpm_enr_email',
		'username'     => '_wpcpm_enr_username',
		'track'        => '_wpcpm_enr_track',
		'status'       => '_wpcpm_enr_status',
		'state'        => '_wpcpm_enr_state',
		'current'      => '_wpcpm_enr_current',
		'closed_from'  => '_wpcpm_enr_closed_from',
		'reason'       => '_wpcpm_enr_reason',
		'institution'  => '_wpcpm_enr_institution',
		'mentor'       => '_wpcpm_enr_mentor',
		'tutor'        => '_wpcpm_enr_tutor',
		'start'        => '_wpcpm_enr_start',
		'end'          => '_wpcpm_enr_end',
		'hours'        => '_wpcpm_enr_hours',
		'answers'      => '_wpcpm_enr_answers',
		'files'        => '_wpcpm_enr_files',
		'edited'       => '_wpcpm_enr_edited',
		'registration' => '_wpcpm_enr_registration',
		'access'       => '_wpcpm_enr_access',
		'graduation'   => '_wpcpm_enr_graduation',
		'graduates_on' => '_wpcpm_enr_graduates_on',
		'alumni'       => '_wpcpm_enr_alumni',
		'feedback'     => '_wpcpm_enr_feedback',
		'help_desk'    => '_wpcpm_enr_help_desk',
		'mailed'       => '_wpcpm_enr_mailed',
		'airtable'     => '_wpcpm_enr_airtable',
		'source'       => '_wpcpm_enr_source',
	)
);
$constants = array();
foreach ( array_keys( WPCPM_Enrollments::FIELDS ) as $field ) {
	$constants[ $field ] = constant( 'WPCPM_Enrollments::META_' . strtoupper( $field ) );
}
ck( 'one META_ constant per meta key, each the field\'s', $constants, WPCPM_Enrollments::FIELDS );

echo "\n=== insert() of a key kept from Airtable ===\n";

$GLOBALS['calls'] = array();
$given            = enrollment_fields( $student_a, 7 );
$a_id             = WPCPM_Enrollments::insert( $given, 3 );
ck( 'answers the new post ID', is_int( $a_id ) && $a_id > 0 ? true : said( $a_id ), true );
$a_id = is_int( $a_id ) ? $a_id : 0;
$post = get_post( $a_id );
ck( 'a private post of the type, the account its author, the key alone its title', $post ? array( $post->post_type, $post->post_status, $post->post_author, $post->post_title ) : null, array( 'wpcpm_enrollment', 'private', '7', $student_a ) );
ck( 'one post is made, and one history row beside it, no other written', array( count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_insert_post' === $c[0] && 'wpcpm_enrollment' === ( $c[1]['post_type'] ?? '' ); } ) ), count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_insert_post' === $c[0] && 'wpcpm_audit_entry' === ( $c[1]['post_type'] ?? '' ); } ) ), wpcpm_test_record_updates(), count( enrollment_posts() ) ), array( 1, 1, 0, 1 ) );

$expected_meta = array();
foreach ( WPCPM_Enrollments::FIELDS as $field => $meta_key ) {
	if ( in_array( $field, array( 'airtable', 'source', 'access', 'current' ), true ) ) {
		continue;
	}
	$expected_meta[ $meta_key ] = array( 'email' === $field ? strtolower( trim( $given['email'] ) ) : wpcpm_test_as_meta( $given[ $field ] ) );
}
$expected_meta['_wpcpm_enr_current'] = array( '1' );
$written_meta                        = array();
foreach ( $expected_meta as $meta_key => $unused ) {
	$written_meta[ $meta_key ] = get_post_meta( $a_id, $meta_key, false );
}
ck( 'every field given is written under its meta key, one row each, the address trimmed and lowercased', $written_meta, $expected_meta );
ck( 'current is derived from the state: 1 at a current state', get_post_meta( $a_id, '_wpcpm_enr_current', true ), '1' );
ck( 'the Airtable IDs are one row each, students:, reports: and feedback:', get_post_meta( $a_id, '_wpcpm_enr_airtable', false ), array( 'students:' . $students_a, 'reports:' . $student_a, 'feedback:' . $feedback_a ) );
ck( 'each added as a row of its own (add_post_meta(), not unique)', count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'add_post_meta' === $c[0] && '_wpcpm_enr_airtable' === $c[1][1] && false === $c[1][2]; } ) ), 3 );
ck( 'no user_id meta, no source, no access: the account is the post\'s author, the stamp is the fill\'s, and the access needs are release 2\'s', array( isset( $GLOBALS['pmeta'][ $a_id ]['_wpcpm_enr_user_id'] ), isset( $GLOBALS['pmeta'][ $a_id ]['_wpcpm_enr_source'] ), isset( $GLOBALS['pmeta'][ $a_id ]['_wpcpm_enr_access'] ) ), array( false, false, false ) );
$meta_order = array_keys( $GLOBALS['pmeta'][ $a_id ] );
ck( 'the key is written last, so a post cut short has no key and is taken up again', end( $meta_order ), '_wpcpm_enr_key' );

$got          = WPCPM_Enrollments::get( $a_id );
$expected_get = array();
foreach ( array_keys( WPCPM_Enrollments::FIELDS ) as $field ) {
	$expected_get[ $field ] = isset( $expected_meta[ WPCPM_Enrollments::FIELDS[ $field ] ] ) ? $expected_meta[ WPCPM_Enrollments::FIELDS[ $field ] ][0] : '';
}
$expected_get['source'] = array(); // Never written by insert(), and an array field: answered as array().
$expected_get['airtable'] = array(
	'students' => $students_a,
	'reports'  => $student_a,
	'feedback' => $feedback_a,
);
$expected_get['post_id']  = $a_id;
$expected_get['user_id']  = 7;
$expected_get['removed']  = false;
ck( 'get() answers every field by its name, airtable in its array shape, with post_id, user_id and removed false', $got, $expected_get );
ck( 'get() of a post that is not an enrollment, of none, and of no ID is null', array( WPCPM_Enrollments::get( wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $student_a ) ) ), WPCPM_Enrollments::get( 99999 ), WPCPM_Enrollments::get( 'x' ), WPCPM_Enrollments::get( null ) ), array( null, null, null, null ) );

echo "\n=== insert() of a key made on the site, for a person with no account ===\n";

$GLOBALS['calls'] = array();
$b_given          = enrollment_fields(
	$student_b,
	0,
	'graduated',
	array(
		'name'        => 'Student B',
		'email'       => 'student.b@example.test',
		'closed_from' => 'pending',
		'current'     => '1',
		'airtable'    => array(
			'students' => '',
			'reports'  => '',
			'feedback' => '',
		),
	)
);
$b_id = WPCPM_Enrollments::insert( $b_given );
$b_id = is_int( $b_id ) ? $b_id : 0;
$b    = get_post( $b_id );
ck( 'a private post, author 0, the key its title', $b ? array( $b->post_status, $b->post_author, $b->post_title ) : null, array( 'private', '0', $student_b ) );
ck( 'current is derived from the state: no row at a closed state, whatever was given', array( isset( $GLOBALS['pmeta'][ $b_id ]['_wpcpm_enr_current'] ), get_post_meta( $b_id, '_wpcpm_enr_current', true ) ), array( false, '' ) );
ck( 'closed_from is written as given', get_post_meta( $b_id, '_wpcpm_enr_closed_from', true ), 'pending' );
ck( 'no Airtable row for an empty ID', array( get_post_meta( $b_id, '_wpcpm_enr_airtable', false ), wpcpm_test_calls( 'add_post_meta' ) ), array( array(), 0 ) );
ck( 'and get() answers the three tables empty', WPCPM_Enrollments::get( $b_id )['airtable'] ?? null, array( 'students' => '', 'reports' => '', 'feedback' => '' ) );
ck( 'get() of a person with no account: user_id 0', WPCPM_Enrollments::get( $b_id )['user_id'] ?? null, 0 );

$c_key = 'enrSITE00000000C1';
$c_id  = WPCPM_Enrollments::insert(
	array(
		'user_id'  => '9',
		'key'      => $c_key,
		'state'    => 'registered',
		'name'     => 'Student C',
		'airtable' => array(
			'students' => 'recSTUDENTS0000C1',
			'other'    => 'recOTHER000000C1X',
			'reports'  => 'not an ID',
			'feedback' => array( 'recFEEDBACK0000C1' ),
		),
		'source'   => 'forged',
	)
);
ck( 'a few fields are enough: the key and the state', is_int( $c_id ), true );
$c_id = is_int( $c_id ) ? $c_id : 0;
ck( 'only a known table with a record ID is kept from airtable', get_post_meta( $c_id, '_wpcpm_enr_airtable', false ), array( 'students:recSTUDENTS0000C1' ) );
ck( 'a source given is not written: the stamp is the fill\'s', isset( $GLOBALS['pmeta'][ $c_id ]['_wpcpm_enr_source'] ), false );
ck( 'a field not given is not written, and get() answers it empty', array( isset( $GLOBALS['pmeta'][ $c_id ]['_wpcpm_enr_hours'] ), WPCPM_Enrollments::get( $c_id )['hours'] ?? null, WPCPM_Enrollments::get( $c_id )['user_id'] ?? null ), array( false, '', 9 ) );

$array_fields = array( 'tutor', 'answers', 'files', 'registration', 'graduation', 'alumni', 'feedback', 'mailed', 'source' );
$declared     = $reflection->hasConstant( 'ARRAY_FIELDS' ) ? $reflection->getConstant( 'ARRAY_FIELDS' ) : null;
ck( 'the array fields are declared once, private, each a field of FIELDS', array( $declared, null !== $declared && ! ( new ReflectionClassConstant( 'WPCPM_Enrollments', 'ARRAY_FIELDS' ) )->isPublic(), array_values( array_diff( (array) $declared, array_keys( WPCPM_Enrollments::FIELDS ) ) ) ), array( $array_fields, true, array() ) );
$c_back = WPCPM_Enrollments::get( $c_id );
$shapes = array();
foreach ( array_keys( WPCPM_Enrollments::FIELDS ) as $field ) {
	if ( 'airtable' !== $field ) {
		$shapes[ $field ] = isset( $c_back[ $field ] ) ? gettype( $c_back[ $field ] ) : 'missing';
	}
}
$expected_shapes = array();
foreach ( array_keys( WPCPM_Enrollments::FIELDS ) as $field ) {
	if ( 'airtable' !== $field ) {
		$expected_shapes[ $field ] = in_array( $field, $array_fields, true ) ? 'array' : 'string';
	}
}
ck( 'get() answers an array field never written as array(), and any other field never written as \'\'', $shapes, $expected_shapes );
ck( 'so a reader can index an array field never written', array( $c_back['answers']['Main Contribution Team'] ?? 'none', $c_back['tutor'], $c_back['source'] ), array( 'none', array(), array() ) );

echo "\n=== insert() refuses, and writes nothing then ===\n";

$before_posts     = count( $GLOBALS['posts'] );
$nothing          = array(
	'wp_insert_post'   => 0,
	'wp_update_post'   => 0,
	'update_post_meta' => 0,
	'add_post_meta'    => 0,
	'delete_post_meta' => 0,
);
$GLOBALS['calls'] = array();
$bad_keys         = array(
	'a key too short'               => WPCPM_Enrollments::insert( enrollment_fields( 'recSHORT', 8 ) ),
	'a key with a trailing newline' => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000D1' . "\n", 8 ) ),
	'a key with space around it'    => WPCPM_Enrollments::insert( enrollment_fields( ' enrSITE00000000D1', 8 ) ),
	'a mentor key'                  => WPCPM_Enrollments::insert( enrollment_fields( 'mntSITE00000000D1', 8 ) ),
	'a key that is not a string'    => WPCPM_Enrollments::insert( enrollment_fields( 12345678901234567, 8 ) ),
	'no key at all'                 => WPCPM_Enrollments::insert( array( 'user_id' => 8, 'state' => 'enrolled' ) ),
);
foreach ( $bad_keys as $why => $answer ) {
	ck( 'wpcpm_enr_key: ' . $why, said( $answer ), array( 'wpcpm_enr_key', 'That is not an enrollment key.' ) );
}
ck( 'and the key refusals wrote nothing: no post, no meta', array( count( $GLOBALS['posts'] ), wpcpm_test_writes() ), array( $before_posts, $nothing ) );

$GLOBALS['calls'] = array();
foreach (
	array(
		'digits and letters'           => '9abc',
		'negative'                     => -3,
		'negative, as digits'          => '-3',
		'a fraction'                   => 1.5,
		'true'                         => true,
		'null'                         => null,
		'an array'                     => array( 9 ),
		'digits too long for an ID'    => '99999999999999999999',
		'digits with a leading zero'   => '07',
	) as $why => $user_id
) {
	ck( 'wpcpm_enr_field: a user_id ' . $why . ' is no account, said as a value the field cannot hold (item 37)', said( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000U1', $user_id ) ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field user_id cannot hold that value.' ) );
}
$an_object = new stdClass();
foreach (
	array(
		'name'    => enrollment_fields( 'enrSITE00000000U1', 8, 'enrolled', array( 'name' => $an_object ) ),
		'answers' => enrollment_fields( 'enrSITE00000000U1', 8, 'enrolled', array( 'answers' => array( 'Main Contribution Team' => array( $an_object ) ) ) ),
	) as $field => $with_object
) {
	ck( 'wpcpm_enr_field: an object in ' . $field . ', at any depth, is no value the field can hold (item 37)', said( WPCPM_Enrollments::insert( $with_object ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field ' . $field . ' cannot hold that value.' ) );
}
ck( 'and those refusals wrote nothing either', array( count( $GLOBALS['posts'] ), wpcpm_test_writes() ), array( $before_posts, $nothing ) );

$removed_key = 'enrSITE00000000R1';
// An address of its own: the address every fixture shares is held already by an account's current enrollment above.
$removed_id  = WPCPM_Enrollments::insert( enrollment_fields( $removed_key, 0, 'enrolled', array( 'email' => 'student.r1@example.org', 'airtable' => array() ) ) );
$GLOBALS['posts'][ $removed_id ]->post_status = 'wpcpm_removed';
$before_posts     = count( $GLOBALS['posts'] );
$GLOBALS['calls'] = array();
foreach (
	array(
		'the same key again'                        => WPCPM_Enrollments::insert( enrollment_fields( $student_a, 8 ) ),
		'a key that is another\'s Students ID'      => WPCPM_Enrollments::insert( enrollment_fields( $students_a, 8, 'enrolled', array( 'airtable' => array() ) ) ),
		'the key of a removed enrollment'           => WPCPM_Enrollments::insert( enrollment_fields( $removed_key, 8 ) ),
	) as $why => $answer
) {
	ck( 'wpcpm_enr_exists: ' . $why, said( $answer ), array( 'wpcpm_enr_exists', 'An enrollment with that key already exists.' ) );
}
foreach (
	array(
		'a field not in FIELDS'                        => array( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000E1', 8, 'enrolled', array( 'nickname' => 'x' ) ) ), 'nickname' ),
		'a meta key in place of a field name'          => array( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000E1', 8, 'enrolled', array( '_wpcpm_enr_name' => 'x' ) ) ), '_wpcpm_enr_name' ),
		'post_id, which get() answers but no writer takes' => array( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000E1', 8, 'enrolled', array( 'post_id' => 5 ) ) ), 'post_id' ),
	) as $why => $answer
) {
	ck( 'wpcpm_enr_field: ' . $why, said( $answer[0] ), array( 'wpcpm_enr_field', 'The enrollment has no field ' . $answer[1] . '.' ) );
}
foreach (
	array(
		'unknown'                        => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'withdrawn' ) ),
		'archived, which is no state'    => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'archived' ) ),
		'Enrolled, capitalized'          => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'Enrolled' ) ),
		'an Airtable status'             => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'Dropped out' ) ),
		'empty'                          => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, '' ) ),
		'not a string'                   => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, array( 'enrolled' ) ) ),
		'missing'                        => WPCPM_Enrollments::insert( array( 'user_id' => 8, 'key' => 'enrSITE00000000S1', 'name' => 'Student S' ) ),
	) as $why => $answer
) {
	ck( 'wpcpm_enr_state: a state ' . $why, said( $answer ), array( 'wpcpm_enr_state', 'That is not a state of an enrollment.' ) );
}
foreach (
	array(
		'a current state that left one'          => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'enrolled', array( 'closed_from' => 'pending' ) ) ),
		'a current state that left a closed one' => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'paused', array( 'closed_from' => 'graduated' ) ) ),
		'a closed state that left a closed one'  => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'dropped_out', array( 'closed_from' => 'graduated' ) ) ),
		'a closed state that left no state'      => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'failed', array( 'closed_from' => 'banana' ) ) ),
		'a closed state, left from archived'     => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'spam', array( 'closed_from' => 'archived' ) ) ),
		'a closed-from that is not a string'     => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'graduated', array( 'closed_from' => array( 'pending' ) ) ) ),
		'a closed-from of null'                  => WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000S1', 8, 'graduated', array( 'closed_from' => null ) ) ),
	) as $why => $answer
) {
	ck( 'wpcpm_enr_state: closed_from, ' . $why . ', could never be reopened', said( $answer ), array( 'wpcpm_enr_state', 'That is not a state of an enrollment.' ) );
}
// Item 46: an address is a string, or the enrollment would be filed under no address, or under one it reads back as
// another.
foreach (
	array(
		'a number'  => 5,
		'an array'  => array( 'student.a@example.test' ),
		'null'      => null,
		'true'      => true,
	) as $why => $email
) {
	ck( 'wpcpm_enr_field: an email that is not a string, ' . $why, said( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000M1', 8, 'enrolled', array( 'email' => $email ) ) ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field email cannot hold that value.' ) );
}
// A mentor is a mentor's key or nobody: anything else would be printed as given by the history's sentence.
foreach (
	array(
		'a name'                => 'Mentor A',
		'a key padded'          => ' mntSITE00000000B1',
		'an enrollment key'     => 'enrSITE00000000B1',
		'a number'              => 5,
		'an array'              => array( 'mntSITE00000000B1' ),
		'null'                  => null,
	) as $why => $mentor
) {
	ck( 'wpcpm_enr_field: a mentor that is not a mentor\'s key, ' . $why, said( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000M2', 8, 'enrolled', array( 'mentor' => $mentor ) ) ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field mentor cannot hold that value.' ) );
}
ck( 'and nothing refused was written: no post, no meta', array( count( $GLOBALS['posts'] ), wpcpm_test_writes() ), array( $before_posts, $nothing ) );
ck( 'the refused keys are found nowhere', array( WPCPM_Enrollments::find_by_key( 'enrSITE00000000E1', true ), WPCPM_Enrollments::find_by_key( 'enrSITE00000000S1', true ) ), array( 0, 0 ) );

echo "\n=== A write the database refuses (wpcpm_enr_write) ===\n";

$write_refused = array( 'wpcpm_enr_write', 'The enrollment could not be written. Try again in a while.' );

$GLOBALS['insert_fails'] = true;
$before_posts            = count( $GLOBALS['posts'] );
ck( 'a new post the database refuses is said, and nothing is written', array( said( WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000W1', 8 ) ) ), count( $GLOBALS['posts'] ), wpcpm_test_calls( 'update_post_meta' ) ), array( $write_refused, $before_posts, 0 ) );
$GLOBALS['insert_fails'] = false;

// A field's meta refused: the post is left with no key, so no reader answers it, and the next insert takes it up.
$half_key                  = 'enrHALF0000000001';
$GLOBALS['meta_fails_key'] = '_wpcpm_enr_hours';
$half_first                = WPCPM_Enrollments::insert( enrollment_fields( $half_key, 11, 'enrolled', array( 'name' => 'Student H', 'hours' => '1' ) ) );
$GLOBALS['meta_fails_key'] = '';
$half_ids                  = static function () use ( $half_key ) {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) use ( $half_key ) { return 'wpcpm_enrollment' === $p->post_type && $p->post_title === $half_key; } ) );
};
$half_id                   = (int) ( $half_ids()[0] ?? 0 );
ck( 'half written: a refused meta write is said, and its post is left with no key', array( said( $half_first ), count( $half_ids() ), get_post_meta( $half_id, '_wpcpm_enr_key', true ) ), array( $write_refused, 1, '' ) );
ck( 'half written: no reader answers a row with no key', array( WPCPM_Enrollments::get( $half_id ), WPCPM_Enrollments::find_by_key( $half_key ), WPCPM_Enrollments::find_by_key( $half_key, true ) ), array( null, 0, 0 ) );

$GLOBALS['calls'] = array();
$half_again       = WPCPM_Enrollments::insert( enrollment_fields( $half_key, 12, 'enrolled', array( 'name' => 'Student H', 'hours' => '2' ) ) );
ck( 'half written: the next insert takes the same post up again, never a second one, and stores the key', array( $half_again, count( $half_ids() ), count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_insert_post' === $c[0] && 'wpcpm_enrollment' === ( $c[1]['post_type'] ?? '' ); } ) ), get_post_meta( $half_id, '_wpcpm_enr_key', true ), WPCPM_Enrollments::find_by_key( $half_key ) ), array( $half_id, 1, 0, $half_key, $half_id ) );
// The fields give the site key as the reports ID, which is no record ID, so that row is left out.
ck( 'half written: the account given is written as the author, and the fields are this insert\'s', array( get_post( $half_id )->post_author, get_post_meta( $half_id, '_wpcpm_enr_hours', true ), get_post_meta( $half_id, '_wpcpm_enr_airtable', false ) ), array( '12', '2', array( 'students:' . $students_a, 'feedback:' . $feedback_a ) ) );
ck( 'half written: and an insert of it after that is refused, the key held', said( WPCPM_Enrollments::insert( enrollment_fields( $half_key, 12 ) ) )[0] ?? null, 'wpcpm_enr_exists' );

// The key's own meta refused: the same, the post taken up by its title.
$orphan_key                = 'enrORPHAN00000001';
$GLOBALS['meta_fails_key'] = '_wpcpm_enr_key';
$orphan_first              = WPCPM_Enrollments::insert( enrollment_fields( $orphan_key, 0, 'enrolled', array( 'name' => 'Student O', 'email' => 'student.o@example.test', 'airtable' => array( 'students' => 'recSTUDENTS0000O1' ) ) ) );
$GLOBALS['meta_fails_key'] = '';
$orphan_ids                = static function () use ( $orphan_key ) {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) use ( $orphan_key ) { return 'wpcpm_enrollment' === $p->post_type && $p->post_title === $orphan_key; } ) );
};
$orphan_id                 = (int) ( $orphan_ids()[0] ?? 0 );
ck( 'orphan: a refused key write is said, and its post is left with no key', array( said( $orphan_first ), count( $orphan_ids() ), get_post_meta( $orphan_id, '_wpcpm_enr_key', true ) ), array( $write_refused, 1, '' ) );
ck( 'orphan: not found by its old Students ID either, though that row was written', array( get_post_meta( $orphan_id, '_wpcpm_enr_airtable', false ), WPCPM_Enrollments::find_by_key( 'recSTUDENTS0000O1', true ), WPCPM_Enrollments::get( $orphan_id ) ), array( array( 'students:recSTUDENTS0000O1' ), 0, null ) );
ck( 'orphan: the next insert takes it up, with the Airtable rows written once, not twice', array( WPCPM_Enrollments::insert( enrollment_fields( $orphan_key, 0, 'enrolled', array( 'name' => 'Student O', 'email' => 'student.o@example.test', 'airtable' => array( 'students' => 'recSTUDENTS0000O1' ) ) ) ), count( $orphan_ids() ), get_post_meta( $orphan_id, '_wpcpm_enr_airtable', false ), WPCPM_Enrollments::find_by_key( 'recSTUDENTS0000O1' ) ), array( $orphan_id, 1, array( 'students:recSTUDENTS0000O1' ), $orphan_id ) );

// The database finds a title without regard to letter case, and keys are case-sensitive: a half-written post whose
// title differs from the key only in letter case is another key's, never taken up.
$case_key   = 'enrCaseKey0000001';
$case_decoy = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => strtolower( $case_key ), 'post_author' => 0 ) );
$case_id    = WPCPM_Enrollments::insert( enrollment_fields( $case_key, 0, 'enrolled', array( 'email' => 'student.k@example.test', 'airtable' => array() ) ) );
ck( 'half written: a post whose title differs from the key only in letter case is not taken up', array( is_int( $case_id ) && $case_id !== $case_decoy, get_post( $case_decoy )->post_title, get_post_meta( $case_decoy, '_wpcpm_enr_key', true ), WPCPM_Enrollments::find_by_key( $case_key ) === $case_id ), array( true, strtolower( $case_key ), '', true ) );
ck( 'and the key differing only in letter case is another key: found apart, never as the other', array( WPCPM_Enrollments::find_by_key( strtolower( $case_key ) ), WPCPM_Enrollments::find_by_key( 'ENRCASEKEY0000001' ) ), array( 0, 0 ) );
ck( 'an old ID differing only in letter case finds nothing either', WPCPM_Enrollments::find_by_key( strtolower( $students_a ) ), 0 );

// A half-written post at wpcpm_removed is never brought back: its key counts as held.
$gone_key = 'enrGONE0000000001';
$gone_id  = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'wpcpm_removed', 'post_title' => $gone_key, 'post_author' => 0 ) );
ck( 'half written at wpcpm_removed: refused as held, and the post stays removed', array( said( WPCPM_Enrollments::insert( enrollment_fields( $gone_key, 0 ) ) )[0] ?? null, get_post( $gone_id )->post_status, isset( $GLOBALS['pmeta'][ $gone_id ] ) ), array( 'wpcpm_enr_exists', 'wpcpm_removed', false ) );

foreach ( array( $case_decoy, $case_id, $gone_id ) as $out_id ) {
	unset( $GLOBALS['posts'][ $out_id ], $GLOBALS['pmeta'][ $out_id ] );
}

echo "\n=== find_by_key() ===\n";

$GLOBALS['queries'] = array();
ck( 'by the key', array( WPCPM_Enrollments::find_by_key( $student_a ), WPCPM_Enrollments::find_by_key( $student_b ), WPCPM_Enrollments::find_by_key( $c_key ) ), array( $a_id, $b_id, $c_id ) );
$d_key = 'enrSITE00000000D2';
$d_id  = WPCPM_Enrollments::insert( enrollment_fields( $d_key, 10, 'paused', array( 'airtable' => array( 'students' => 'recSTUDENTS0000D2', 'reports' => 'recREPORTS00000D2', 'feedback' => 'recFEEDBACK0000D2' ) ) ) );
ck( 'by the Students Reports ID', WPCPM_Enrollments::find_by_key( 'recREPORTS00000D2' ), $d_id );
ck( 'by the Students ID', array( WPCPM_Enrollments::find_by_key( 'recSTUDENTS0000D2' ), WPCPM_Enrollments::find_by_key( $students_a ) ), array( $d_id, $a_id ) );
ck( 'not by the Feedback ID: 4.4 names the two', WPCPM_Enrollments::find_by_key( 'recFEEDBACK0000D2' ), 0 );
ck( '0 for a key nothing holds, and for anything that is no key', array( WPCPM_Enrollments::find_by_key( 'recNONE0000000000' ), WPCPM_Enrollments::find_by_key( 'nope' ), WPCPM_Enrollments::find_by_key( null ), WPCPM_Enrollments::find_by_key( array( $student_a ) ), WPCPM_Enrollments::find_by_key( ' ' . $student_a ), WPCPM_Enrollments::find_by_key( $student_a . "\n" ), WPCPM_Enrollments::find_by_key( 'mntSITE00000000C1' ) ), array( 0, 0, 0, 0, 0, 0, 0 ) );

// The key wins over an old ID: an enrollment whose key is another's Students Reports ID is the one answered.
$e_key = 'recREPORTS00000E1';
$e_id  = WPCPM_Enrollments::insert( enrollment_fields( $e_key, 0, 'registered', array( 'email' => 'student.e@example.test', 'airtable' => array( 'reports' => $e_key ) ) ) );
$f_id  = WPCPM_Enrollments::insert( enrollment_fields( 'enrSITE00000000F1', 0, 'registered', array( 'email' => 'student.f@example.test', 'airtable' => array( 'students' => 'recSTUDENTS0000F1' ) ) ) );
ck( 'the key is read first, then the Students Reports ID, then the Students ID', array( WPCPM_Enrollments::find_by_key( $e_key ), WPCPM_Enrollments::find_by_key( 'recSTUDENTS0000F1' ) ), array( $e_id, $f_id ) );

ck( 'a removed enrollment is not found', array( WPCPM_Enrollments::find_by_key( $removed_key ), WPCPM_Enrollments::find_by_key( $removed_key, false ) ), array( 0, 0 ) );
ck( 'unless asked with $with_removed', WPCPM_Enrollments::find_by_key( $removed_key, true ), $removed_id );
$GLOBALS['posts'][ $d_id ]->post_status = 'wpcpm_removed';
ck( 'nor by its old IDs, unless asked', array( WPCPM_Enrollments::find_by_key( 'recREPORTS00000D2' ), WPCPM_Enrollments::find_by_key( 'recSTUDENTS0000D2' ), WPCPM_Enrollments::find_by_key( 'recREPORTS00000D2', true ), WPCPM_Enrollments::find_by_key( 'recSTUDENTS0000D2', true ) ), array( 0, 0, $d_id, $d_id ) );
ck( 'get() still reads a removed enrollment, removed true', array( WPCPM_Enrollments::get( $d_id )['removed'] ?? null, WPCPM_Enrollments::get( $d_id )['key'] ?? null, WPCPM_Enrollments::get( $d_id )['state'] ?? null ), array( true, $d_key, 'paused' ) );

$statuses_named = array_map(
	static function ( $query ) {
		return isset( $query['post_status'] ) ? $query['post_status'] : '(none)';
	},
	$GLOBALS['queries']
);
ck( 'every query names its statuses, never any: private, or private and wpcpm_removed', array_values( array_unique( array_map( 'json_encode', $statuses_named ) ) ), array( '["private"]', '["private","wpcpm_removed"]' ) );
ck( 'and each query is of this type only', array_values( array_unique( array_column( $GLOBALS['queries'], 'post_type' ) ) ), array( 'wpcpm_enrollment' ) );

echo "\n=== Text in every script comes back byte for byte ===\n";

$texts = array(
	'Zażółć gęślą jaźń',
	'Pădure Înaltă',
	'الواحة الخضراء',
	'架空 花子',
	'A "quoted" C:\\path\\ and it\'s',
);
foreach ( $texts as $i => $text ) {
	$key  = sprintf( 'enrTEXT0000000%03d', $i );
	$file = 'zrzut-ekranu-łąka.png';
	$id   = WPCPM_Enrollments::insert(
		enrollment_fields(
			$key,
			0,
			'enrolled',
			array(
				'name'     => $text,
				'email'    => sprintf( 'student.t%d@example.test', $i ),
				'answers'  => array( 'What did you contribute?' => $text ),
				'files'    => array(
					'Screenshot 1' => array(
						array(
							'path'   => 'enrollments/' . $file,
							'name'   => $file,
							'sha256' => str_repeat( 'b', 64 ),
							'size'   => 1024,
						),
					),
				),
				'airtable' => array(),
			)
		)
	);
	$back = WPCPM_Enrollments::get( is_int( $id ) ? $id : 0 );
	ck(
		'byte for byte: ' . bin2hex( substr( $text, 0, 6 ) ),
		array( bin2hex( (string) ( $back['name'] ?? '' ) ), bin2hex( (string) ( $back['answers']['What did you contribute?'] ?? '' ) ), bin2hex( (string) ( $back['files']['Screenshot 1'][0]['name'] ?? '' ) ), $back['files']['Screenshot 1'][0]['size'] ?? null ),
		array( bin2hex( $text ), bin2hex( $text ), bin2hex( $file ), 1024 )
	);
}
// Written out as bytes, so the check holds whatever encoding this file is read in: "ż" is C5BC and "ł" C582, never doubled.
$first_back = WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( 'enrTEXT0000000000' ) );
ck(
	'the report answer "Zażółć gęślą jaźń" and the file name "zrzut-ekranu-łąka.png" are single UTF-8, as written',
	array( bin2hex( (string) ( $first_back['answers']['What did you contribute?'] ?? '' ) ), bin2hex( (string) ( $first_back['files']['Screenshot 1'][0]['name'] ?? '' ) ) ),
	array( '5a61c5bcc3b3c582c4872067c499c59b6cc485206a61c5bac584', '7a727a75742d656b72616e752dc582c4856b612e706e67' )
);

echo "\n=== The person's lock (task A4) ===\n";

$locked   = array( 'wpcpm_person_locked', 'Somebody else is changing this student\'s record. Try again in a minute.' );
$a_hash   = substr( hash( 'sha256', 'student.a@example.org' ), 0, 32 );
$lock_row = static function () {
	return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_person_' ); } ) );
};

ck( 'lock_name( 12 ) is wpcpm_person_12, and the same for the digits \'12\'; an address given beside an account changes nothing', array( WPCPM_Enrollments::lock_name( 12 ), WPCPM_Enrollments::lock_name( '12' ), WPCPM_Enrollments::lock_name( 12, 'student.a@example.org' ) ), array( 'wpcpm_person_12', 'wpcpm_person_12', 'wpcpm_person_12' ) );
ck(
	'lock_name( 0, \' Student.A@Example.org \' ) is wpcpm_person_ and the first 32 hex characters of the sha256 of the trimmed, lowercased address, the same for student.a@example.org',
	array( WPCPM_Enrollments::lock_name( 0, ' Student.A@Example.org ' ), WPCPM_Enrollments::lock_name( 0, 'student.a@example.org' ), 1 === preg_match( '/^wpcpm_person_[0-9a-f]{32}\z/', WPCPM_Enrollments::lock_name( 0, 'student.a@example.org' ) ) ),
	array( 'wpcpm_person_' . $a_hash, 'wpcpm_person_' . $a_hash, true )
);
ck( 'another address is another lock', WPCPM_Enrollments::lock_name( 0, 'student.b@example.org' ) !== WPCPM_Enrollments::lock_name( 0, 'student.a@example.org' ), true );

$ran   = 0;
$token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 31 ), 30 );
ck(
	'with_lock() refuses while the lock is held, with wpcpm_person_locked and its sentence, and never runs the work',
	array(
		said(
			WPCPM_Enrollments::with_lock(
				31,
				'',
				static function () use ( &$ran ) {
					++$ran;
					return 'done';
				}
			)
		),
		$ran,
	),
	array( $locked, 0 )
);
ck( 'and the holder\'s lock is left as it was', array( WPCPM_Lock::until( 'wpcpm_person_31' ), $lock_row() ), array( (int) $token, array( 'wpcpm_person_31' ) ) );
WPCPM_Lock::release( 'wpcpm_person_31', $token );

$seen = array();
ck(
	'with_lock() runs the work under the lock and answers what the work answers',
	WPCPM_Enrollments::with_lock(
		31,
		'',
		static function () use ( &$seen ) {
			$seen = array_keys( $GLOBALS['opts'] );
			return array( 'answer' => 7 );
		}
	),
	array( 'answer' => 7 )
);
ck( 'the lock was held while the work ran, for LOCK_TTL, and is gone after it', array( $seen, $lock_row() ), array( array( 'wpcpm_person_31' ), array() ) );
$lock_started = time();
$default_lifetime = WPCPM_Enrollments::with_lock(
	31,
	'',
	static function () use ( $lock_started ) {
		$until = WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 31, '' ) );
		return $until >= $lock_started + 30 && $until <= time() + 30;
	}
);
ck( 'with_lock() without a lifetime holds the person lock for thirty seconds', $default_lifetime, true );
ck( 'taken under the name lock_name() gives, never autoloaded', 1 === preg_match( "/VALUES \('wpcpm_person_31', '\d+', 'off'\)/", implode( "\n", $GLOBALS['wpdb']->statements ) ), true );

$thrown = '';
try {
	WPCPM_Enrollments::with_lock(
		31,
		'',
		static function () {
			throw new RuntimeException( 'The work failed.' );
		}
	);
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}
ck( 'with_lock() lets an exception of the work go on, and releases the lock first', array( $thrown, $lock_row() ), array( 'The work failed.', array() ) );

$token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, ' Student.A@Example.org ' ), 30 );
ck( 'a person with no account: the lock of the padded, capitalized address holds the lowercased one too', said( WPCPM_Enrollments::with_lock( 0, 'student.a@example.org', static function () { return 'ran'; } ) ), $locked );
ck( 'and another address\'s lock is free', WPCPM_Enrollments::with_lock( 0, 'student.b@example.org', static function () { return 'ran'; } ), 'ran' );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, 'student.a@example.org' ), $token );

echo "\n=== by_person(), by_email() and current_of() (task A4) ===\n";

$person = 21;
$k      = array();
foreach (
	array(
		'current'  => array( 'enrPERSON0000000C', 'enrolled', '2026-10-01' ),
		'grad'     => array( 'enrPERSON0000000G', 'graduated', '2026-03-01' ),
		'dropped'  => array( 'enrPERSON0000000D', 'dropped_out', '2025-09-01' ),
		'failed'   => array( 'enrPERSON0000000F', 'failed', '2026-03-01' ),
		'undated'  => array( 'enrPERSON0000000U', 'not_moving_forward', '' ),
		'removed'  => array( 'enrPERSON0000000R', 'spam', '2024-01-01' ),
	) as $name => $one
) {
	$closed_from = 'enrolled' === $one[1] ? '' : 'enrolled';
	$k[ $name ]  = WPCPM_Enrollments::insert( enrollment_fields( $one[0], $person, $one[1], array( 'closed_from' => $closed_from, 'start' => $one[2], 'airtable' => array() ) ) );
}
ck( 'one current enrollment is taken, and any number of closed ones beside it', array_map( 'is_int', $k ), array_fill_keys( array_keys( $k ), true ) );
$GLOBALS['posts'][ $k['removed'] ]->post_status = 'wpcpm_removed';
$keyless = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => 'enrPERSON0000000K', 'post_author' => $person ) );
$GLOBALS['pmeta'][ $keyless ]['_wpcpm_enr_state'] = array( 'enrolled' );

$GLOBALS['queries'] = array();
ck( 'by_person() lists a person\'s enrollments by start date, then post ID, an undated one last; never a removed one or one with no key', WPCPM_Enrollments::by_person( $person ), array( $k['dropped'], $k['grad'], $k['failed'], $k['current'], $k['undated'] ) );
ck( 'by_person() takes the account\'s digits too', WPCPM_Enrollments::by_person( '21' ), WPCPM_Enrollments::by_person( $person ) );
ck( 'by_person() of no account, of anything that is no account\'s ID, and of an account with none answers array()', array( WPCPM_Enrollments::by_person( 0 ), WPCPM_Enrollments::by_person( -21 ), WPCPM_Enrollments::by_person( '21x' ), WPCPM_Enrollments::by_person( null ), WPCPM_Enrollments::by_person( array( 21 ) ), WPCPM_Enrollments::by_person( 4040 ) ), array( array(), array(), array(), array(), array(), array() ) );
ck( 'current_of() finds the one at a current state', WPCPM_Enrollments::current_of( $person ), $k['current'] );
ck( 'and an account\'s current is found by the account alone, whatever address is given beside it', WPCPM_Enrollments::current_of( $person, 'student.p@example.test' ), $k['current'] );
ck( 'current_of() answers 0 for a person with only closed enrollments, and for none', array( WPCPM_Enrollments::current_of( 4040 ), WPCPM_Enrollments::current_of( 0 ), WPCPM_Enrollments::current_of( 0, '' ), WPCPM_Enrollments::current_of( 'x' ) ), array( 0, 0, 0, 0 ) );

// Item 46: a lookup reads every post it found and its meta, so it primes the post and meta caches once for all of
// them, never one query per post.
$GLOBALS['calls'] = array();
WPCPM_Enrollments::by_person( $person );
$primed_many = wpcpm_test_primed();
$GLOBALS['calls'] = array();
WPCPM_Enrollments::by_person( 55 );
$primed_none = wpcpm_test_primed();
ck( 'by_person() primes the post and meta caches once for the posts its query found, however many: one call, every ID in it', array( count( $primed_many ), isset( $primed_many[0] ) ? array_values( array_intersect( array( $k['current'], $k['grad'], $k['dropped'], $k['failed'], $k['undated'] ), $primed_many[0][0] ) ) : array(), isset( $primed_many[0] ) ? array( $primed_many[0][1], $primed_many[0][2] ) : array() ), array( 1, array( $k['current'], $k['grad'], $k['dropped'], $k['failed'], $k['undated'] ), array( false, true ) ) );
ck( 'and a lookup that finds nothing primes nothing', $primed_none, array() );
$GLOBALS['calls'] = array();
WPCPM_Enrollments::current_of( $person );
ck( 'current_of() of an account primes once too, through by_person()', count( wpcpm_test_primed() ), 1 );

$p_mail  = 'student.p@example.test';
$p_ids   = array(
	'closed'  => WPCPM_Enrollments::insert( enrollment_fields( 'enrADDRESS00000P1', 0, 'dropped_out', array( 'email' => $p_mail, 'closed_from' => 'enrolled', 'start' => '2025-02-01', 'airtable' => array() ) ) ),
	'current' => WPCPM_Enrollments::insert( enrollment_fields( 'enrADDRESS00000P2', 0, 'registered', array( 'email' => ' Student.P@Example.TEST ', 'start' => '', 'airtable' => array() ) ) ),
	'account' => WPCPM_Enrollments::insert( enrollment_fields( 'enrADDRESS00000P3', 22, 'graduated', array( 'email' => $p_mail, 'closed_from' => 'pending', 'airtable' => array() ) ) ),
);
$p_decoy = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => 'enrADDRESS00000P4', 'post_author' => 0 ) );
$GLOBALS['pmeta'][ $p_decoy ] = array(
	'_wpcpm_enr_email' => array( 'Student.P@example.test' ),
	'_wpcpm_enr_state' => array( 'enrolled' ),
	'_wpcpm_enr_key'   => array( 'enrADDRESS00000P4' ),
);
ck( 'an address with no account takes a current enrollment of its own, and an account a closed one stored at the same address', array_map( 'is_int', $p_ids ), array( 'closed' => true, 'current' => true, 'account' => true ) );
ck( 'but not a current one there: a person held by an account is also known by the address its enrollment is stored at (wpcpm_enr_current)', said( WPCPM_Enrollments::insert( enrollment_fields( 'enrADDRESS00000P5', 22, 'enrolled', array( 'email' => $p_mail, 'airtable' => array() ) ) ) ), array( 'wpcpm_enr_current', 'This student already has a current enrollment. Close it first, or change its track.' ) );
ck( 'by_email() lists the ones held by an address with no account, by start date then post ID, the address trimmed and lowercased', array( WPCPM_Enrollments::by_email( $p_mail ), WPCPM_Enrollments::by_email( '  STUDENT.P@example.TEST' ) ), array( array( $p_ids['closed'], $p_ids['current'] ), array( $p_ids['closed'], $p_ids['current'] ) ) );
ck( 'by_email() never lists an account\'s enrollment, nor a stored address that differs in letter case (the database ignores case, the class does not)', array( in_array( $p_ids['account'], WPCPM_Enrollments::by_email( $p_mail ), true ), in_array( $p_decoy, WPCPM_Enrollments::by_email( $p_mail ), true ) ), array( false, false ) );
ck( 'by_email() of no address answers array()', array( WPCPM_Enrollments::by_email( '' ), WPCPM_Enrollments::by_email( '   ' ), WPCPM_Enrollments::by_email( null ), WPCPM_Enrollments::by_email( array( $p_mail ) ), WPCPM_Enrollments::by_email( 'nobody@example.test' ) ), array( array(), array(), array(), array(), array() ) );
ck( 'current_of( 0, $email ) finds the address\'s current one, its address padded or capitalized', array( WPCPM_Enrollments::current_of( 0, $p_mail ), WPCPM_Enrollments::current_of( 0, ' Student.P@Example.Test' ) ), array( $p_ids['current'], $p_ids['current'] ) );
$GLOBALS['calls'] = array();
WPCPM_Enrollments::by_email( $p_mail );
$primed_mail = wpcpm_test_primed();
ck( 'by_email() primes the post and meta caches once for the posts its query found, the decoy among them: one call (item 46)', array( count( $primed_mail ), isset( $primed_mail[0] ) ? $primed_mail[0] : array() ), array( 1, array( array( $p_ids['closed'], $p_ids['current'], $p_decoy ), false, true ) ) );
$GLOBALS['calls'] = array();
WPCPM_Enrollments::by_email( 'nobody@example.test' );
ck( 'and by_email() of an address that holds nothing primes nothing', wpcpm_test_primed(), array() );
unset( $GLOBALS['posts'][ $p_decoy ], $GLOBALS['pmeta'][ $p_decoy ] );

$reader_statuses = array_values( array_unique( array_map( static function ( $q ) { return json_encode( $q['post_status'] ?? '(none)' ); }, $GLOBALS['queries'] ) ) );
ck( 'the readers name their statuses, private, never any (item 32)', $reader_statuses, array( '["private"]', '["private","wpcpm_removed"]' ) );
ck( 'by_email() asks for the posts of no account by author__in, since author 0 filters nothing', count( array_filter( $GLOBALS['queries'], static function ( $q ) { return array( 0 ) === ( $q['author__in'] ?? null ); } ) ) > 0, true );

// Item 38: an account deleted through WordPress's own screen leaves its enrollment with an author that is gone, or
// moves it to another account. Either way the post is found under its author ID like any other.
$gone_author = WPCPM_Enrollments::insert( enrollment_fields( 'enrGONEAUTHOR0001', 55, 'paused', array( 'airtable' => array() ) ) );
$GLOBALS['posts'][ $k['grad'] ]->post_author = '56';
ck( 'a post whose author is no account any more is found under that author ID, by by_person() and current_of() (item 38)', array( WPCPM_Enrollments::by_person( 55 ), WPCPM_Enrollments::current_of( 55 ) ), array( array( $gone_author ), $gone_author ) );
ck( 'and a post moved to another account is that account\'s', array( WPCPM_Enrollments::by_person( 56 ), WPCPM_Enrollments::current_of( 56 ), in_array( $k['grad'], WPCPM_Enrollments::by_person( $person ), true ) ), array( array( $k['grad'] ), 0, false ) );
$GLOBALS['posts'][ $k['grad'] ]->post_author = (string) $person;

echo "\n=== One current enrollment per person (task A4) ===\n";

$current_refused = array( 'wpcpm_enr_current', 'This student already has a current enrollment. Close it first, or change its track.' );
$before_posts    = count( $GLOBALS['posts'] );
$GLOBALS['calls'] = array();
foreach (
	array(
		'for an account'                                  => enrollment_fields( 'enrPERSON000000C2', $person, 'registered', array( 'airtable' => array() ) ),
		'for an account, its ID as digits'                => enrollment_fields( 'enrPERSON000000C3', '21', 'paused', array( 'airtable' => array() ) ),
		'for an address with no account'                  => enrollment_fields( 'enrADDRESS00000P5', 0, 'enrolled', array( 'email' => $p_mail, 'airtable' => array() ) ),
		'for that address, padded and capitalized'        => enrollment_fields( 'enrADDRESS00000P6', 0, 'pending', array( 'email' => '  Student.P@EXAMPLE.test ', 'airtable' => array() ) ),
	) as $why => $second
) {
	ck( 'wpcpm_enr_current: a second current enrollment ' . $why . ', with the design\'s sentence', said( WPCPM_Enrollments::insert( $second ) ), $current_refused );
}
ck( 'and nothing refused was written, and no lock is left', array( count( $GLOBALS['posts'] ), wpcpm_test_writes(), $lock_row() ), array( $before_posts, $nothing, array() ) );
ck( 'a closed one is still taken beside the current one', is_int( WPCPM_Enrollments::insert( enrollment_fields( 'enrPERSON000000C4', $person, 'graduated', array( 'closed_from' => 'pending', 'airtable' => array() ) ) ) ), true );

// Item 14: a removed enrollment counts as gone, so it is never the current one.
$r_person = 24;
$r_first  = WPCPM_Enrollments::insert( enrollment_fields( 'enrREMOVED000000A', $r_person, 'enrolled', array( 'airtable' => array() ) ) );
$GLOBALS['posts'][ $r_first ]->post_status = 'wpcpm_removed';
ck( 'a removed current enrollment is never the current one (item 14)', array( WPCPM_Enrollments::current_of( $r_person ), WPCPM_Enrollments::by_person( $r_person ) ), array( 0, array() ) );
$r_second = WPCPM_Enrollments::insert( enrollment_fields( 'enrREMOVED000000B', $r_person, 'enrolled', array( 'airtable' => array() ) ) );
ck( 'and the person may take a new current one', array( is_int( $r_second ), WPCPM_Enrollments::current_of( $r_person ) ), array( true, $r_second ) );

// The race the lock is for: two inserts for one person at once. The second, made while the first holds the
// person's lock, is refused and writes nothing.
$race_inner = null;
$race_count = count( $GLOBALS['posts'] );
$race_outer = WPCPM_Enrollments::with_lock(
	30,
	'',
	static function () use ( &$race_inner, &$race_count ) {
		$GLOBALS['calls'] = array();
		$race_inner       = WPCPM_Enrollments::insert( enrollment_fields( 'enrRACE0000000002', 30, 'enrolled', array( 'airtable' => array() ) ) );
		$race_count       = array( count( $GLOBALS['posts'] ) - $race_count, wpcpm_test_writes() );
		return WPCPM_Enrollments::insert( enrollment_fields( 'enrRACE0000000001', 30, 'enrolled', array( 'airtable' => array() ) ) );
	}
);
ck( 'a second insert for one account, made while the first holds the person\'s lock, answers wpcpm_person_locked and writes nothing', array( said( $race_inner ), $race_count ), array( $locked, array( 0, $nothing ) ) );
ck( 'so the first holder\'s own insert answers the same: insert() takes the lock itself, and the lock is not re-entrant', said( $race_outer ), $locked );
ck( 'once the lock is let go, the insert is taken, and only one is current', array( is_int( WPCPM_Enrollments::insert( enrollment_fields( 'enrRACE0000000001', 30, 'enrolled', array( 'airtable' => array() ) ) ) ), said( WPCPM_Enrollments::insert( enrollment_fields( 'enrRACE0000000002', 30, 'enrolled', array( 'airtable' => array() ) ) ) ) ), array( true, $current_refused ) );

$q_inner = null;
WPCPM_Enrollments::with_lock(
	0,
	' STUDENT.Q@example.test',
	static function () use ( &$q_inner ) {
		$q_inner = WPCPM_Enrollments::insert( enrollment_fields( 'enrRACE00000000Q1', 0, 'registered', array( 'email' => 'student.q@example.test', 'airtable' => array() ) ) );
	}
);
ck( 'the same for a person with no account: the lock of the address, whatever its letter case', said( $q_inner ), $locked );
ck( 'a closed insert takes the lock too', said( WPCPM_Enrollments::with_lock( 30, '', static function () { return WPCPM_Enrollments::insert( enrollment_fields( 'enrRACE0000000003', 30, 'failed', array( 'closed_from' => 'enrolled', 'airtable' => array() ) ) ); } ) ), $locked );
ck( 'an insert releases the lock, taken or refused, and its refusals before the lock take none', $lock_row(), array() );

echo "\n=== patch() and its action (task A4), its history row (task A6) ===\n";

$m_id  = WPCPM_Enrollments::insert( enrollment_fields( 'enrPATCH000000001', 25, 'enrolled', array( 'airtable' => array() ) ) );
$m_key = 'enrPATCH000000001';

// The mentors the history names, as mentor records hold them: the history row reads a mentor's name, never a key.
$mentor_post = static function ( $key, $name ) {
	$id = wp_insert_post( array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => 'private', 'post_title' => $key ) );
	$GLOBALS['pmeta'][ $id ]['_wpcpm_mrec_key']  = array( $key );
	$GLOBALS['pmeta'][ $id ]['_wpcpm_mrec_name'] = array( $name );
	return $id;
};
$mentor_post( 'recMNTA000000000A', 'Mentor A' );
$mentor_post( 'mntSITE00000000B1', 'Mentor B' );
$mentor_post( 'mntSITE00000000C1', 'Mentor C' );

/**
 * The history rows of an enrollment, as the audit's reader gives them, oldest first, less the row insert() writes when
 * the enrollment is made (its data `made`): the checks that read this list are about the changes made after that, and
 * the made rows are checked on their own (`made_rows()`).
 */
function enrollment_history( $key ) {
	$rows = method_exists( 'WPCPM_Institution_Audit', 'entries_for_enrollment' ) ? array_reverse( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) ) : array();

	return array_values( array_filter( $rows, static function ( $row ) { return ! array_key_exists( 'made', $row['data'] ); } ) );
}

/** The rows insert() wrote for an enrollment when it was made, oldest first. */
function made_rows( $key ) {
	$rows = method_exists( 'WPCPM_Institution_Audit', 'entries_for_enrollment' ) ? array_reverse( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) ) : array();

	return array_values( array_filter( $rows, static function ( $row ) { return array_key_exists( 'made', $row['data'] ); } ) );
}

/** A row's sentence as it is drawn: history_sentence() names the mentors the stored message holds by key. */
function sentence_of( array $row ) {
	return method_exists( 'WPCPM_Enrollments', 'history_sentence' ) ? WPCPM_Enrollments::history_sentence( $row ) : 'no history_sentence()';
}

/** The audit rows the suite holds. */
function audit_rows() {
	return count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type; } ) );
}

/** Which record keys a row of the log is filed under. */
function audit_keys_on( $row_id ) {
	return array_values( array_filter( array( '_wpcpm_log_institution', '_wpcpm_log_sponsor', '_wpcpm_log_program', '_wpcpm_log_mcp', '_wpcpm_log_lead', '_wpcpm_log_tutor', '_wpcpm_log_enrollment', '_wpcpm_log_mentor_rec' ), static function ( $key ) use ( $row_id ) { return isset( $GLOBALS['pmeta'][ $row_id ][ $key ] ); } ) );
}

/** A row reduced to what the checks read: kind, subject, actor, ground, evidence, the sentence as drawn, and data. */
function history_row( array $row ) {
	return array( $row['kind'], $row['subject'], $row['actor'], $row['ground'], $row['evidence'], sentence_of( $row ), $row['data'] );
}

$rows_before = audit_rows();

$GLOBALS['actions'] = array();
$GLOBALS['events']  = array();
$GLOBALS['calls']   = array();
$changed            = WPCPM_Enrollments::patch( $m_id, array( 'mentor' => 'mntSITE00000000B1', 'start' => '2026-10-15' ), 3, 'manager' );
$expected_changes   = array(
	'mentor' => array(
		'from' => 'recMNTA000000000A',
		'to'   => 'mntSITE00000000B1',
	),
	'start'  => array(
		'from' => '2026-10-01',
		'to'   => '2026-10-15',
	),
);
ck( 'patch() changes mentor and start, and answers both with from and to', $changed, $expected_changes );
ck( 'both are stored', array( get_post_meta( $m_id, '_wpcpm_enr_mentor', true ), get_post_meta( $m_id, '_wpcpm_enr_start', true ) ), array( 'mntSITE00000000B1', '2026-10-15' ) );
ck( 'wpcpm_enrollment_changed fires once, with the key, those changes and the actor', $GLOBALS['actions'], array( array( 'wpcpm_enrollment_changed', $m_key, $expected_changes, 3 ) ) );
ck( 'made under the person\'s lock, its history row written while the lock is held, and announced after it is let go', $GLOBALS['events'], array( 'lock insert', 'history row', 'lock delete', 'action wpcpm_enrollment_changed' ) );
ck( 'the lock taken is the account\'s', 1 === preg_match( "/VALUES \('wpcpm_person_25'/", implode( "\n", $GLOBALS['wpdb']->statements ) ), true );
$on_enrollment = static function ( $name ) use ( &$m_id ) {
	return count( array_filter( $GLOBALS['calls'], static function ( $call ) use ( $name, $m_id ) { return $name === $call[0] && (int) ( $call[1][0] ?? 0 ) === $m_id; } ) );
};
ck( 'only the two fields of the enrollment are written', array( $on_enrollment( 'update_post_meta' ), $on_enrollment( 'add_post_meta' ), $on_enrollment( 'delete_post_meta' ), wpcpm_test_record_updates() ), array( 2, 0, 0, 0 ) );
$history = enrollment_history( $m_key );
ck( 'and one history row is written, one post of the log', array( audit_rows() - $rows_before, count( $history ), wpcpm_test_calls( 'wp_insert_post' ) ), array( 1, 1, 1 ) );
ck(
	'the row: kind enrollment_changed, about the key, the actor, the ground, evidence live, the mentors by name and the other field by its words, and the changes as data',
	isset( $history[0] ) ? history_row( $history[0] ) : 'no row',
	array( 'enrollment_changed', $m_key, 3, 'manager', 'live', 'Mentor changed from Mentor A to Mentor B. Start date changed.', $expected_changes )
);
ck( 'filed under _wpcpm_log_enrollment alone: no institution, sponsor, lead or tutor key', isset( $history[0] ) ? audit_keys_on( $history[0]['id'] ) : 'no row', array( '_wpcpm_log_enrollment' ) );
$patch_fires = 1;

$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'a patch that changes nothing answers array(), fires nothing and writes nothing, no history row among it', array( WPCPM_Enrollments::patch( $m_id, array( 'mentor' => 'mntSITE00000000B1', 'start' => '2026-10-15', 'hours' => 12.5, 'email' => ' ' . strtoupper( get_post_meta( $m_id, '_wpcpm_enr_email', true ) ) ), 3, 'manager' ), WPCPM_Enrollments::patch( $m_id, array(), 3, 'manager' ), $GLOBALS['actions'], wpcpm_test_writes() ), array( array(), array(), array(), $nothing ) );

$GLOBALS['actions'] = array();
$m_mail             = get_post_meta( $m_id, '_wpcpm_enr_email', true );
$new_answers        = array( 'Main Contribution Team' => 'Training' );
$changed            = WPCPM_Enrollments::patch( $m_id, array( 'answers' => $new_answers, 'tutor' => array(), 'email' => ' Student.Z@Example.TEST ', 'hours' => 14 ), '4', 'manager' );
ck(
	'an array field and a scalar change alike, the address kept trimmed and lowercased, each to as it reads back, in the order of FIELDS',
	$changed,
	array(
		'email'   => array(
			'from' => $m_mail,
			'to'   => 'student.z@example.test',
		),
		'tutor'   => array(
			'from' => array(
				'name'  => 'Tutor A',
				'email' => 'tutor.a@example.test',
			),
			'to'   => array(),
		),
		'hours'   => array(
			'from' => '12.5',
			'to'   => '14',
		),
		'answers' => array(
			'from' => array(
				'Main Contribution Team' => 'Polyglots',
				'Personal Website URL'   => 'https://example.test/student-a',
			),
			'to'   => $new_answers,
		),
	)
);
ck( 'and get() reads each back as patch() said', array( WPCPM_Enrollments::get( $m_id )['email'], WPCPM_Enrollments::get( $m_id )['tutor'], WPCPM_Enrollments::get( $m_id )['hours'], WPCPM_Enrollments::get( $m_id )['answers'] ), array( 'student.z@example.test', array(), '14', $new_answers ) );
ck( 'the actor is passed as an integer', $GLOBALS['actions'][0][3] ?? null, 4 );
++$patch_fires;

// The controller's ruling: a personal field's values never reach the audit log, which no export or erase tool
// reaches. Its row says the field changed, and the words say which.
$GLOBALS['actions'] = array();
WPCPM_Enrollments::patch( $m_id, array( 'name' => 'Student M' ), 4, 'manager' );
++$patch_fires;
$personal_rows = array_slice( enrollment_history( $m_key ), -2 );
$personal_text = json_encode( array_map( static function ( $row ) { return array( $row['message'], $row['data'] ); }, $personal_rows ) );
ck(
	'a patch of the address, the tutor, an answer and the hours: the personal fields\' data says only that they changed, the hours keep from and to',
	isset( $personal_rows[0] ) ? array( $personal_rows[0]['message'], $personal_rows[0]['data'] ) : 'no row',
	array(
		'Email address changed. Tutor changed. Hours changed. Report answers changed.',
		array(
			'email'   => array( 'changed' => true ),
			'tutor'   => array( 'changed' => true ),
			'hours'   => array(
				'from' => '12.5',
				'to'   => '14',
			),
			'answers' => array( 'changed' => true ),
		),
	)
);
ck( 'a patch of the name: the same', isset( $personal_rows[1] ) ? array( $personal_rows[1]['message'], $personal_rows[1]['data'] ) : 'no row', array( 'Name changed.', array( 'name' => array( 'changed' => true ) ) ) );
ck( 'and neither row holds an old or a new value of a personal field, in its message or its data', array_values( array_filter( array( $m_mail, 'student.a@example.test', 'student.z@example.test', 'Student A', 'Student M', 'Tutor A', 'tutor.a@example.test', 'Polyglots', 'Training', 'https://example.test/student-a' ), static function ( $value ) use ( $personal_text ) { return false !== stripos( $personal_text, str_replace( '/', '\\/', $value ) ); } ) ), array() );

// Every field patch() may write is in exactly one of the two lists, so a field added later cannot bring its values
// into the log unnoticed.
$fields_reflected = new ReflectionClass( 'WPCPM_Enrollments' );
$personal_list    = $fields_reflected->hasConstant( 'HISTORY_CHANGED_ONLY' ) ? $fields_reflected->getConstant( 'HISTORY_CHANGED_ONLY' ) : null;
$valued_list      = $fields_reflected->hasConstant( 'HISTORY_FROM_TO' ) ? $fields_reflected->getConstant( 'HISTORY_FROM_TO' ) : null;
$patchable        = array_values( array_diff( array_keys( WPCPM_Enrollments::FIELDS ), array( 'key', 'state', 'current', 'closed_from', 'airtable', 'source', 'access' ) ) );
ck( 'the two lists are private constants', array( $fields_reflected->hasConstant( 'HISTORY_CHANGED_ONLY' ) && $fields_reflected->getReflectionConstant( 'HISTORY_CHANGED_ONLY' )->isPrivate(), $fields_reflected->hasConstant( 'HISTORY_FROM_TO' ) && $fields_reflected->getReflectionConstant( 'HISTORY_FROM_TO' )->isPrivate() ), array( true, true ) );
// The help desk link identifies one person's support thread: its row says only that it changed.
ck( 'the personal fields, whose values the history never holds, are the ruling\'s twelve and the help desk link', $personal_list, array( 'name', 'email', 'username', 'tutor', 'answers', 'files', 'registration', 'alumni', 'feedback', 'graduation', 'mailed', 'reason', 'help_desk' ) );
ck( 'the fields whose from and to the history keeps are the ruling\'s ten but the help desk link', $valued_list, array( 'mentor', 'track', 'status', 'institution', 'start', 'end', 'hours', 'edited', 'graduates_on' ) );
ck( 'every field patch() may write is in exactly one of them, and nothing else is', is_array( $personal_list ) && is_array( $valued_list ) ? array( array_values( array_intersect( $personal_list, $valued_list ) ), array_values( array_diff( $patchable, $personal_list, $valued_list ) ), array_values( array_diff( array_merge( $personal_list, $valued_list ), $patchable ) ) ) : 'no lists', array( array(), array(), array() ) );

$keep_other         = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $m_key ) );
$before_meta        = $GLOBALS['pmeta'][ $m_id ];
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
foreach (
	array(
		'state'       => array( 'state' => 'paused' ),
		'current'     => array( 'current' => '' ),
		'closed_from' => array( 'closed_from' => 'enrolled' ),
		'state, beside a field patch() may change' => array( 'mentor' => 'mntSITE00000000C1', 'state' => 'graduated' ),
	) as $why => $refused
) {
	ck( 'wpcpm_enr_use_move: ' . $why, said( WPCPM_Enrollments::patch( $m_id, $refused, 3, 'manager' ) ), array( 'wpcpm_enr_use_move', 'Change the state with a move.' ) );
}
foreach ( array( 'nickname', 'user_id', 'post_id', '_wpcpm_enr_mentor' ) as $unknown ) {
	ck( 'wpcpm_enr_field: an unknown field, ' . $unknown, said( WPCPM_Enrollments::patch( $m_id, array( 'mentor' => 'mntSITE00000000C1', $unknown => 'x' ), 3, 'manager' ) ), array( 'wpcpm_enr_field', 'The enrollment has no field ' . $unknown . '.' ) );
}
foreach (
	array(
		'the key, fixed at its first write'  => array( 'key', 'enrPATCH000000009' ),
		'airtable, read-only'                => array( 'airtable', array( 'students' => 'recSTUDENTS0000Z1' ) ),
		'source, the fill\'s stamp'          => array( 'source', array( 'hash' => 'x' ) ),
		'access, never written in release 1' => array( 'access', 'x' ),
		'an object'                          => array( 'name', new stdClass() ),
		'an object deep in an array'         => array( 'answers', array( 'Main Contribution Team' => array( new stdClass() ) ) ),
		'an email that is a number'          => array( 'email', 5 ),
		'an email that is an array'          => array( 'email', array( 'student.z@example.test' ) ),
		'an email of null'                   => array( 'email', null ),
		'a mentor by name'                   => array( 'mentor', 'Mentor B' ),
		'a mentor key padded'                => array( 'mentor', 'mntSITE00000000C1 ' ),
		'a mentor that is a number'          => array( 'mentor', 7 ),
		'a mentor of null'                   => array( 'mentor', null ),
	) as $why => $pair
) {
	ck( 'wpcpm_enr_field: a value the field cannot hold, ' . $why, said( WPCPM_Enrollments::patch( $m_id, array( $pair[0] => $pair[1] ), 3, 'manager' ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field ' . $pair[0] . ' cannot hold that value.' ) );
}
// Item 46: a person with no account is found by the address alone, so the address cannot be emptied.
foreach ( array( 'empty' => '', 'blank' => '   ' ) as $why => $email ) {
	ck( 'wpcpm_enr_field: an email left ' . $why . ' on an enrollment with no account', said( WPCPM_Enrollments::patch( $p_ids['current'], array( 'name' => 'Student P', 'email' => $email ), 3, 'manager' ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field email cannot hold that value.' ) );
}
foreach (
	array(
		'a post that is none'          => 99999,
		'no ID'                        => 'x',
		'a post of another type'       => $keep_other,
		'a post whose key was never written' => $keyless,
	) as $why => $unknown_id
) {
	ck( 'wpcpm_enr_unknown: ' . $why, said( WPCPM_Enrollments::patch( $unknown_id, array( 'mentor' => 'mntSITE00000000C1' ), 3, 'manager' ) ), array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ) );
}
unset( $GLOBALS['posts'][ $keep_other ] );
ck( 'wpcpm_enr_removed: a removed enrollment', said( WPCPM_Enrollments::patch( $r_first, array( 'mentor' => 'mntSITE00000000C1' ), 3, 'manager' ) ), array( 'wpcpm_enr_removed', 'This enrollment was removed.' ) );
$token = WPCPM_Lock::take( 'wpcpm_person_25', 30 );
ck( 'wpcpm_person_locked: while somebody holds the person\'s lock', said( WPCPM_Enrollments::patch( $m_id, array( 'mentor' => 'mntSITE00000000C1' ), 3, 'manager' ) ), $locked );
WPCPM_Lock::release( 'wpcpm_person_25', $token );
ck( 'and none of those refusals wrote anything or fired anything', array( $GLOBALS['pmeta'][ $m_id ] === $before_meta, wpcpm_test_writes(), $GLOBALS['actions'], $lock_row(), get_post_meta( $p_ids['current'], '_wpcpm_enr_email', true ) ), array( true, $nothing, array(), array(), $p_mail ) );

// A person with no account: the lock is the stored address's, and a new address is another person's lock too.
$token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, $p_mail ), 30 );
ck( 'an enrollment held by address is patched under the lock of its stored address', said( WPCPM_Enrollments::patch( $p_ids['current'], array( 'name' => 'Student P' ), 3, 'manager' ) ), $locked );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, $p_mail ), $token );
$token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, 'student.q@example.test' ), 30 );
ck( 'and a change of its address waits for the lock of the new address too', said( WPCPM_Enrollments::patch( $p_ids['current'], array( 'email' => 'Student.Q@example.test' ), 3, 'manager' ) ), $locked );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, 'student.q@example.test' ), $token );
$q_current = WPCPM_Enrollments::insert( enrollment_fields( 'enrADDRESS00000Q2', 0, 'enrolled', array( 'email' => 'student.q@example.test', 'airtable' => array() ) ) );
ck( 'a current enrollment held by address cannot move to an address that holds a current one (wpcpm_enr_current)', array( is_int( $q_current ), said( WPCPM_Enrollments::patch( $p_ids['current'], array( 'email' => 'student.q@example.test' ), 3, 'manager' ) ), get_post_meta( $p_ids['current'], '_wpcpm_enr_email', true ) ), array( true, $current_refused, $p_mail ) );
$GLOBALS['actions'] = array();
ck( 'a closed one may', array_keys( (array) WPCPM_Enrollments::patch( $p_ids['closed'], array( 'email' => 'student.q@example.test' ), 3, 'manager' ) ), array( 'email' ) );
ck( 'and both persons\' locks are let go', $lock_row(), array() );
++$patch_fires;

// A write the database refuses part way: what was written is said, so no change goes unannounced.
$GLOBALS['actions']        = array();
$GLOBALS['meta_fails_key'] = '_wpcpm_enr_start';
$part                      = WPCPM_Enrollments::patch( $m_id, array( 'start' => '2026-11-01', 'mentor' => 'mntSITE00000000C1' ), 5, 'manager' );
$GLOBALS['meta_fails_key'] = '';
ck( 'a refused write answers wpcpm_enr_write', said( $part ), $write_refused );
ck( 'and the refusal carries what was written, as patch() answers changes (item 46)', $part instanceof WP_Error ? $part->get_error_data() : null, array( 'changes' => array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'mntSITE00000000C1' ) ) ) );
ck( 'the field written before it stays written and is announced, alone', array( get_post_meta( $m_id, '_wpcpm_enr_mentor', true ), get_post_meta( $m_id, '_wpcpm_enr_start', true ), $GLOBALS['actions'] ), array( 'mntSITE00000000C1', '2026-10-15', array( array( 'wpcpm_enrollment_changed', $m_key, array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'mntSITE00000000C1' ) ), 5 ) ) ) );
ck( 'and the lock is let go', $lock_row(), array() );
$part_history = enrollment_history( $m_key );
ck( 'its history row holds what was written, and only that', isset( $part_history[ count( $part_history ) - 1 ] ) ? array( sentence_of( $part_history[ count( $part_history ) - 1 ] ), $part_history[ count( $part_history ) - 1 ]['data'], $part_history[ count( $part_history ) - 1 ]['actor'] ) : 'no row', array( 'Mentor changed from Mentor B to Mentor C.', array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'mntSITE00000000C1' ) ), 5 ) );
++$patch_fires;

// The history row is part of the change (design 3.7): a change the log cannot record did not happen. What the
// patch wrote is put back, nothing is announced, and the same patch made again is taken.
$h_id                         = WPCPM_Enrollments::insert( enrollment_fields( 'enrPATCH000000002', 26, 'enrolled', array( 'airtable' => array() ) ) );
$h_before                     = $GLOBALS['pmeta'][ $h_id ];
$GLOBALS['actions']           = array();
$GLOBALS['events']            = array();
$h_rows                       = audit_rows();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$h_answer                     = WPCPM_Enrollments::patch( $h_id, array( 'mentor' => 'mntSITE00000000B1', 'start' => '2026-12-01', 'help_desk' => '' ), 6, 'manager' );
$GLOBALS['insert_fails_type'] = '';
$h_change                     = array( 'mentor' => array( 'from' => 'recMNTA000000000A', 'to' => 'mntSITE00000000B1' ) );
ck( 'a history row the log refuses: the patch answers wpcpm_enr_write with changes empty', array( said( $h_answer ), $h_answer instanceof WP_Error ? $h_answer->get_error_data() : null ), array( $write_refused, array( 'changes' => array() ) ) );
ck( 'and every field it wrote is put back as stored before, nothing is announced, no row, and the lock let go', array( $GLOBALS['pmeta'][ $h_id ] === $h_before, $GLOBALS['actions'], audit_rows() - $h_rows, $lock_row() ), array( true, array(), 0, array() ) );
$GLOBALS['actions'] = array();
ck( 'and the same patch made again is taken, with its row and its action', array( array_keys( (array) WPCPM_Enrollments::patch( $h_id, array( 'mentor' => 'mntSITE00000000B1' ), 6, 'manager' ) ), count( enrollment_history( 'enrPATCH000000002' ) ), $GLOBALS['actions'] ), array( array( 'mentor' ), 1, array( array( 'wpcpm_enrollment_changed', 'enrPATCH000000002', $h_change, 6 ) ) ) );
++$patch_fires;

// Only when the put-back itself is refused does the answer carry what stayed written, announced as a partial write.
$h2_id                        = WPCPM_Enrollments::insert( enrollment_fields( 'enrPATCH000000003', 28, 'enrolled', array( 'airtable' => array() ) ) );
$GLOBALS['actions']           = array();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']   = static function () {
	$GLOBALS['meta_fails_key'] = '_wpcpm_enr_mentor';
};
$h2_answer                    = WPCPM_Enrollments::patch( $h2_id, array( 'mentor' => 'mntSITE00000000B1', 'start' => '2026-12-01' ), 6, 'manager' );
$GLOBALS['insert_fails_type'] = '';
$GLOBALS['meta_fails_key']    = '';
$h2_stayed                    = array( 'mentor' => array( 'from' => 'recMNTA000000000A', 'to' => 'mntSITE00000000B1' ) );
ck( 'a put-back the database refuses: wpcpm_enr_write carrying the field that stayed written, the other put back, and the one that stayed announced', array( said( $h2_answer ), $h2_answer instanceof WP_Error ? $h2_answer->get_error_data() : null, get_post_meta( $h2_id, '_wpcpm_enr_mentor', true ), get_post_meta( $h2_id, '_wpcpm_enr_start', true ), $GLOBALS['actions'], $lock_row() ), array( $write_refused, array( 'changes' => $h2_stayed ), 'mntSITE00000000B1', '2026-10-01', array( array( 'wpcpm_enrollment_changed', 'enrPATCH000000003', $h2_stayed, 6 ) ), array() ) );
++$patch_fires;

$GLOBALS['actions'] = array();
$h_answer           = WPCPM_Enrollments::patch( $h_id, array( 'mentor' => 'recMNTA000000000A' ), 6, 'manager' );
$h_history          = enrollment_history( 'enrPATCH000000002' );
ck( 'patch() of the mentor alone writes one enrollment_changed row with "Mentor changed from Mentor B to Mentor A."', array( $h_answer, count( $h_history ), isset( $h_history[1] ) ? history_row( $h_history[1] ) : 'no row' ), array( array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'recMNTA000000000A' ) ), 2, array( 'enrollment_changed', 'enrPATCH000000002', 6, 'manager', 'live', 'Mentor changed from Mentor B to Mentor A.', array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'recMNTA000000000A' ) ) ) ) );
$h_answer  = WPCPM_Enrollments::patch( $h_id, array( 'help_desk' => 'https://example.test/help/26' ), 6, 'manager' );
$h_history = enrollment_history( 'enrPATCH000000002' );
ck( 'a patch of the help desk link: its row says only that it changed, and holds neither link', array( is_array( $h_answer ) ? array_keys( $h_answer ) : said( $h_answer ), isset( $h_history[2] ) ? array( $h_history[2]['message'], $h_history[2]['data'] ) : 'no row', isset( $h_history[2] ) ? false !== strpos( json_encode( $h_history[2], JSON_UNESCAPED_SLASHES ), 'example.test/help' ) : 'no row' ), array( array( 'help_desk' ), array( 'Help desk link changed.', array( 'help_desk' => array( 'changed' => true ) ) ), false ) );
++$patch_fires;
++$patch_fires;

// An actor that is not a whole number of zero or more would be read as 0, the system's: refused before the lock.
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
foreach ( array( 'a negative number' => -6, 'a word' => 'Administrator', 'a fraction' => 2.5, 'digits with a sign' => '+6', 'an array' => array( 6 ), 'null' => null ) as $why => $actor ) {
	ck( 'wpcpm_move_ground: an actor that is ' . $why, said( WPCPM_Enrollments::patch( $h_id, array( 'mentor' => 'mntSITE00000000C1' ), $actor, 'manager' ) ), array( 'wpcpm_move_ground', 'That change is not yours to make.' ) );
}
ck( 'and nothing was written or fired, and no lock taken', array( wpcpm_test_writes(), $GLOBALS['actions'], $lock_row(), get_post_meta( $h_id, '_wpcpm_enr_mentor', true ) ), array( $nothing, array(), array(), 'recMNTA000000000A' ) );

// A ground no history row can carry would leave a change nobody could account for: refused before anything.
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
foreach ( array( 'an unknown ground' => 'nobody', 'no ground' => '', 'not a string' => array( 'manager' ) ) as $why => $ground ) {
	ck( 'wpcpm_audit_ground: ' . $why . ', refused with the log\'s own sentence', said( WPCPM_Enrollments::patch( $h_id, array( 'mentor' => 'mntSITE00000000C1' ), 6, $ground ) ), array( 'wpcpm_audit_ground', 'An audit row needs the ground the action was allowed on.' ) );
}
ck( 'and nothing was written or fired, and no lock taken', array( wpcpm_test_writes(), $GLOBALS['actions'], get_post_meta( $h_id, '_wpcpm_enr_mentor', true ) ), array( $nothing, array(), 'recMNTA000000000A' ) );

$GLOBALS['actions'] = array();
ck( 'a field never written is patched from \'\'', WPCPM_Enrollments::patch( $c_id, array( 'mentor' => 'mntSITE00000000C1' ), 0, 'system' ), array( 'mentor' => array( 'from' => '', 'to' => 'mntSITE00000000C1' ) ) );
++$patch_fires;
ck( 'an account\'s enrollment may have its address emptied: the account is the person (item 46)', WPCPM_Enrollments::patch( $c_id, array( 'email' => 'Student.C@example.test' ), 0, 'system' ) === array( 'email' => array( 'from' => '', 'to' => 'student.c@example.test' ) ) ? WPCPM_Enrollments::patch( $c_id, array( 'email' => ' ' ), 0, 'system' ) : 'the address was not written', array( 'email' => array( 'from' => 'student.c@example.test', 'to' => '' ) ) );
$patch_fires += 2;
$c_history = enrollment_history( $c_key );
ck( 'a mentor set where there was none reads "Mentor C was assigned."; each other field by its words', array_map( 'sentence_of', $c_history ), array( 'Mentor C was assigned.', 'Email address changed.', 'Email address changed.' ) );
$GLOBALS['actions'] = array();
ck( 'and a mentor key no record holds is named by the key itself, as plain text', WPCPM_Enrollments::patch( $c_id, array( 'mentor' => 'mntNORECORD00000X' ), 0, 'system' ) ? ( array_map( 'sentence_of', enrollment_history( $c_key ) )[3] ?? 'no row' ) : 'no change', 'Mentor changed from Mentor C to mntNORECORD00000X.' );
++$patch_fires;
$GLOBALS['actions'] = array();
ck( 'and a mentor taken away reads "%s was unassigned.", by the name or the key', WPCPM_Enrollments::patch( $c_id, array( 'mentor' => '' ), 0, 'system' ) ? ( array_map( 'sentence_of', enrollment_history( $c_key ) )[4] ?? 'no row' ) : 'no change', 'mntNORECORD00000X was unassigned.' );
++$patch_fires;
ck( 'each field patch() may write has its words in the history, in the order of FIELDS', ( static function () {
	$fields = array_diff( array_keys( WPCPM_Enrollments::FIELDS ), array( 'key', 'state', 'current', 'closed_from', 'airtable', 'source', 'access' ) );
	$id     = WPCPM_Enrollments::insert( array( 'user_id' => 27, 'key' => 'enrWORDS000000001', 'state' => 'enrolled' ) );
	$values = array();
	foreach ( $fields as $field ) {
		$values[ $field ] = in_array( $field, array( 'tutor', 'answers', 'files', 'registration', 'graduation', 'alumni', 'feedback', 'mailed' ), true ) ? array( 'x' => 'y' ) : 'student.w@example.test';
	}
	// A mentor is a mentor's key: one no record holds is named by the key itself.
	$values['mentor'] = 'mntSITE00000000W1';
	WPCPM_Enrollments::patch( $id, $values, 0, 'system' );
	$rows = enrollment_history( 'enrWORDS000000001' );
	return isset( $rows[0] ) ? sentence_of( $rows[0] ) : 'no row';
} )(), 'Name changed. Email address changed. WordPress.org username changed. Track set to student.w@example.test. Track status changed. Reason changed. Institution changed. mntSITE00000000W1 was assigned. Tutor changed. Start date changed. End date changed. Hours changed. Report answers changed. Screenshots and files changed. Report last edited changed. Registration answers changed. Graduation changed. Graduation day changed. After the program changed. Feedback changed. Help desk link changed. Emails sent changed.' );
++$patch_fires;

echo "\n=== fill(): the fill's writer, by hash (task A15a) ===\n";

/** fill(), or a refusal that names its absence, so a suite without it fails line by line. */
function fill_of( array $fields, $hash, $post_id = 0 ) {
	return method_exists( 'WPCPM_Enrollments', 'fill' ) ? WPCPM_Enrollments::fill( $fields, $hash, $post_id ) : new WP_Error( 'no_fill', 'fill() is not there' );
}

/** remove(), likewise. */
function remove_of( $key, $actor ) {
	return method_exists( 'WPCPM_Enrollments', 'remove' ) ? WPCPM_Enrollments::remove( $key, $actor ) : new WP_Error( 'no_remove', 'remove() is not there' );
}

/** The fields the fill hands over, as A14a plans them: every field but files, graduates_on, mailed and access. */
function filled_fields( $key, $user_id, $state = 'enrolled', array $over = array() ) {
	$fields = enrollment_fields( $key, $user_id, $state, $over );
	unset( $fields['graduates_on'], $fields['mailed'] );
	$fields['current'] = in_array( $state, array( 'registered', 'enrolled', 'paused', 'pending' ), true ) ? '1' : '';
	return $fields;
}

$fill_key            = 'recFILLA00000000A';
$GLOBALS['actions']  = array();
$GLOBALS['events']   = array();
$GLOBALS['calls']    = array();
$statements_before   = count( $GLOBALS['wpdb']->statements );
$rows_before         = audit_rows();
$first               = fill_of( filled_fields( $fill_key, 41 ), 'hash-one' );
$fill_id             = is_array( $first ) ? $first['post_id'] : 0;
ck( 'a first fill makes the post and answers its ID, written, and no Airtable ID dropped', is_array( $first ) ? array( $first['written'], $first['dropped'] ?? null, $fill_id > 0 ) : said( $first ), array( true, 0, true ) );
ck( 'a private post, its title the key alone, the account its author', $fill_id ? array( get_post( $fill_id )->post_type, get_post( $fill_id )->post_status, get_post( $fill_id )->post_title, get_post( $fill_id )->post_author ) : 'no post', array( 'wpcpm_enrollment', 'private', $fill_key, '41' ) );
$fill_record = $fill_id ? WPCPM_Enrollments::get( $fill_id ) : null;
ck( 'every field handed over is stored, the address trimmed and lowercased, current 1', is_array( $fill_record ) ? array( $fill_record['key'], $fill_record['email'], $fill_record['state'], $fill_record['current'], $fill_record['closed_from'], $fill_record['hours'], $fill_record['answers'], $fill_record['airtable'] ) : 'no record', array( $fill_key, strtolower( trim( filled_fields( $fill_key, 41 )['email'] ) ), 'enrolled', '1', '', '12.5', array( 'Main Contribution Team' => 'Polyglots', 'Personal Website URL' => 'https://example.test/student-a' ), array( 'students' => 'recSTUDENTS0000A1', 'reports' => $fill_key, 'feedback' => 'recFEEDBACK0000A1' ) ) );
ck( 'the stamp holds the hash and the time it was written', is_array( $fill_record ) ? array( $fill_record['source']['hash'] ?? null, is_int( $fill_record['source']['at'] ?? null ) ) : 'no record', array( 'hash-one', true ) );
ck( 'the Airtable IDs are one row each', $fill_id ? get_post_meta( $fill_id, '_wpcpm_enr_airtable', false ) : 'no post', array( 'students:recSTUDENTS0000A1', 'reports:' . $fill_key, 'feedback:recFEEDBACK0000A1' ) );
ck( 'the key is written last of the record, the stamp after it', $fill_id ? array_slice( array_values( array_map( static function ( $c ) { return $c[1][1]; }, array_filter( $GLOBALS['calls'], static function ( $c ) use ( $fill_id ) { return 'update_post_meta' === $c[0] && $fill_id === (int) $c[1][0]; } ) ) ), -2 ) : 'no post', array( '_wpcpm_enr_key', '_wpcpm_enr_source' ) );
ck( 'fill() takes and releases its account guard', count( $GLOBALS['wpdb']->statements ) - $statements_before, 2 );
ck( 'and fires no action', $GLOBALS['actions'], array() );
$fill_history = enrollment_history( $fill_key );
ck( 'one history row: enrollment_filled, about the key, actor 0, on the system ground, evidence live', array( audit_rows() - $rows_before, isset( $fill_history[0] ) ? array_slice( history_row( $fill_history[0] ), 0, 5 ) : 'no row' ), array( 1, array( 'enrollment_filled', $fill_key, 0, 'system', 'live' ) ) );
ck( 'its data names the fields written and holds no value of any', isset( $fill_history[0] ) ? $fill_history[0]['data'] : 'no row', array( 'fields' => array( 'key', 'name', 'email', 'username', 'track', 'status', 'state', 'current', 'institution', 'mentor', 'tutor', 'start', 'end', 'hours', 'answers', 'files', 'edited', 'registration', 'help_desk', 'airtable' ) ) );
ck( 'and its sentence says the record was filled from Airtable, with no value in it', isset( $fill_history[0] ) ? $fill_history[0]['message'] : 'no row', 'Filled from Airtable.' );

$GLOBALS['calls']   = array();
$GLOBALS['actions'] = array();
$rows_before        = audit_rows();
ck( 'the same hash again writes nothing and answers written false', array( said( fill_of( filled_fields( $fill_key, 41 ), 'hash-one' ) ), wpcpm_test_writes(), audit_rows() - $rows_before, $GLOBALS['actions'] ), array( array( 'post_id' => $fill_id, 'written' => false, 'dropped' => 0 ), $nothing, 0, array() ) );
ck( 'and so does the same hash given the post', array( said( fill_of( filled_fields( $fill_key, 41 ), 'hash-one', $fill_id ) ), wpcpm_test_writes() ), array( array( 'post_id' => $fill_id, 'written' => false, 'dropped' => 0 ), $nothing ) );

$GLOBALS['calls'] = array();
$author_answer    = fill_of( filled_fields( $fill_key, 42 ), 'hash-one' );
$author_history   = enrollment_history( $fill_key );
ck( 'the same hash with another account: the author is written (item 16), and only the author', array( said( $author_answer ), get_post( $fill_id )->post_author, wpcpm_test_record_updates() ), array( array( 'post_id' => $fill_id, 'written' => true, 'dropped' => 0 ), '42', 1 ) );
ck( 'its history row names the account as written', isset( $author_history[1] ) ? $author_history[1]['data'] : 'no row', array( 'fields' => array( 'user_id' ) ) );

$GLOBALS['calls'] = array();
$hours_answer     = fill_of( filled_fields( $fill_key, 42, 'enrolled', array( 'hours' => '14' ) ), 'hash-two' );
$on_fill          = static function ( $name ) use ( $fill_id ) {
	return array_values( array_map( static function ( $c ) { return $c[1][1]; }, array_filter( $GLOBALS['calls'], static function ( $c ) use ( $name, $fill_id ) { return $name === $c[0] && $fill_id === (int) $c[1][0]; } ) ) );
};
ck( 'a new hash with one field changed writes that field and the stamp alone, the old stamp cleared before the field (fix round 2)', array( said( $hours_answer ), $on_fill( 'update_post_meta' ), $on_fill( 'add_post_meta' ), $on_fill( 'delete_post_meta' ), get_post_meta( $fill_id, '_wpcpm_enr_hours', true ) ), array( array( 'post_id' => $fill_id, 'written' => true, 'dropped' => 0 ), array( '_wpcpm_enr_hours', '_wpcpm_enr_source' ), array(), array( '_wpcpm_enr_source' ), '14' ) );
ck( 'its history row names that field', ( enrollment_history( $fill_key )[2]['data'] ?? 'no row' ), array( 'fields' => array( 'hours' ) ) );
ck( 'the Airtable rows are never doubled', get_post_meta( $fill_id, '_wpcpm_enr_airtable', false ), array( 'students:recSTUDENTS0000A1', 'reports:' . $fill_key, 'feedback:recFEEDBACK0000A1' ) );

$omitted = filled_fields( $fill_key, 42, 'enrolled', array( 'name' => 'Student A2' ) );
unset( $omitted['hours'], $omitted['answers'] );
fill_of( $omitted, 'hash-three' );
ck( 'a field omitted is never cleared (item 15)', array( get_post_meta( $fill_id, '_wpcpm_enr_hours', true ), WPCPM_Enrollments::get( $fill_id )['answers'], get_post_meta( $fill_id, '_wpcpm_enr_name', true ) ), array( '14', array( 'Main Contribution Team' => 'Polyglots', 'Personal Website URL' => 'https://example.test/student-a' ), 'Student A2' ) );

$GLOBALS['calls'] = array();
$moved_rows       = fill_of( filled_fields( $fill_key, 42, 'enrolled', array( 'airtable' => array( 'students' => 'recSTUDENTS0000A2', 'reports' => $fill_key, 'feedback' => '' ) ) ), 'hash-four' );
ck( 'Airtable rows that change: the one gone is let go, the new one added, the one kept stays', array( said( $moved_rows ), get_post_meta( $fill_id, '_wpcpm_enr_airtable', false ) ), array( array( 'post_id' => $fill_id, 'written' => true, 'dropped' => 0 ), array( 'reports:' . $fill_key, 'students:recSTUDENTS0000A2' ) ) );
$bad_rows = fill_of( filled_fields( $fill_key, 42, 'enrolled', array( 'airtable' => array( 'students' => 'recSTUDENTS0000A2', 'reports' => $fill_key, 'feedback' => 'not a record' ) ) ), 'hash-five' );
ck( 'a malformed Airtable ID is dropped and counted (item 34), and nothing of it is stored', array( is_array( $bad_rows ) ? $bad_rows['dropped'] : said( $bad_rows ), get_post_meta( $fill_id, '_wpcpm_enr_airtable', false ) ), array( 1, array( 'reports:' . $fill_key, 'students:recSTUDENTS0000A2' ) ) );

echo "\n=== fill(): the state, the one current, the person with neither ===\n";

$closed_id = 0;
$closed    = fill_of( filled_fields( 'recFILLB00000000B', 43, 'graduated', array( 'closed_from' => '', 'airtable' => array() ) ), 'hash-closed' );
$closed_id = is_array( $closed ) ? $closed['post_id'] : 0;
ck( 'a closed enrollment with no closed-from is closed from Enrolled (item 35), with no current row', $closed_id ? array( get_post_meta( $closed_id, '_wpcpm_enr_closed_from', true ), get_post_meta( $closed_id, '_wpcpm_enr_current', false ) ) : said( $closed ), array( 'enrolled', array() ) );
$spam    = fill_of( filled_fields( 'recFILLC00000000C', 43, 'spam', array( 'closed_from' => '', 'airtable' => array() ) ), 'hash-spam' );
ck( 'Spam is closed from Waiting for a decision', is_array( $spam ) ? get_post_meta( $spam['post_id'], '_wpcpm_enr_closed_from', true ) : said( $spam ), 'registered' );
fill_of( filled_fields( 'recFILLB00000000B', 43, 'enrolled', array( 'closed_from' => '', 'airtable' => array() ) ), 'hash-reopened' );
ck( 'the state written as Airtable says, current again: the current row back and closed-from let go', $closed_id ? array( get_post_meta( $closed_id, '_wpcpm_enr_state', true ), get_post_meta( $closed_id, '_wpcpm_enr_current', true ), get_post_meta( $closed_id, '_wpcpm_enr_closed_from', false ) ) : 'no post', array( 'enrolled', '1', array() ) );
ck( 'a closed-from that is no current state is refused', said( fill_of( filled_fields( 'recFILLB00000000B', 43, 'graduated', array( 'closed_from' => 'graduated', 'airtable' => array() ) ), 'hash-bad-closed' ) ), array( 'wpcpm_enr_state', 'That is not a state of an enrollment.' ) );

$GLOBALS['calls'] = array();
ck( 'a second current enrollment of the account is refused (wpcpm_enr_current), and nothing is written', array( said( fill_of( filled_fields( 'recFILLD00000000D', 43, 'paused', array( 'airtable' => array() ) ), 'hash-second' ) ), wpcpm_test_writes() ), array( $current_refused, $nothing ) );
ck( 'and so is one for an address that holds a current enrollment', array( is_array( fill_of( filled_fields( 'recFILLE00000000E', 0, 'enrolled', array( 'email' => 'held.e@example.test', 'airtable' => array() ) ), 'hash-e1' ) ), said( fill_of( filled_fields( 'recFILLF00000000F', 0, 'pending', array( 'email' => 'Held.E@example.test ', 'airtable' => array() ) ), 'hash-f1' ) ) ), array( true, $current_refused ) );
$GLOBALS['calls'] = array();
ck( 'a current enrollment with neither an account nor an address is never made (item 43)', array( said( fill_of( filled_fields( 'recFILLG00000000G', 0, 'enrolled', array( 'email' => '', 'airtable' => array() ) ), 'hash-g' ) ), wpcpm_test_writes() ), array( array( 'wpcpm_enr_field', 'The enrollment\'s field email cannot hold that value.' ), $nothing ) );
ck( 'a closed one is: held for no one', is_array( fill_of( filled_fields( 'recFILLH00000000H', 0, 'dropped_out', array( 'email' => '', 'airtable' => array() ) ), 'hash-h' ) ), true );
$GLOBALS['calls'] = array();
$access_fill = fill_of( filled_fields( 'recFILLI00000000I', 44, 'graduated', array( 'access' => 'needs', 'airtable' => array() ) ), 'hash-i' );
ck( 'fill writes the accessibility needs when given', is_array( $access_fill ) ? get_post_meta( $access_fill['post_id'], '_wpcpm_enr_access', true ) : said( $access_fill ), 'needs' );
ck( 'an unknown field, a malformed key and an unknown state are refused as insert() refuses them', array( said( fill_of( filled_fields( 'recFILLI00000000I', 44, 'graduated', array( 'colour' => 'red' ) ), 'h' ) )[0], said( fill_of( filled_fields( 'rec-short', 44 ), 'h' ) )[0], said( fill_of( filled_fields( 'recFILLI00000000I', 44, 'gone' ), 'h' ) )[0] ), array( 'wpcpm_enr_field', 'wpcpm_enr_key', 'wpcpm_enr_state' ) );

echo "\n=== fill(): the key fixed at its first write, a half-written post, a removed one ===\n";

$by_students = WPCPM_Enrollments::insert( enrollment_fields( 'recFILLSTU000000J', 45, 'registered', array( 'airtable' => array( 'students' => 'recFILLSTU000000J' ) ) ) );
$joined      = fill_of( filled_fields( 'recFILLREP000000J', 45, 'enrolled', array( 'airtable' => array( 'students' => 'recFILLSTU000000J', 'reports' => 'recFILLREP000000J', 'feedback' => '' ) ) ), 'hash-j', $by_students );
ck( 'given the post the Students ID found, it is filled and keeps its key (item 33)', array( said( $joined ), get_post_meta( $by_students, '_wpcpm_enr_key', true ), get_post_meta( $by_students, '_wpcpm_enr_airtable', false ), WPCPM_Enrollments::find_by_key( 'recFILLREP000000J' ) ), array( array( 'post_id' => $by_students, 'written' => true, 'dropped' => 0 ), 'recFILLSTU000000J', array( 'students:recFILLSTU000000J', 'reports:recFILLREP000000J' ), $by_students ) );
ck( 'and its history row is about its own key', array_column( enrollment_history( 'recFILLSTU000000J' ), 'kind' ), array( 'enrollment_filled' ) );
ck( 'a post given that is no enrollment is refused', said( fill_of( filled_fields( 'recFILLREP000000J', 45 ), 'hash-j', $keep_other ) )[0], 'wpcpm_enr_unknown' );

$half_fill = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => 'recFILLHALF00000K', 'post_author' => 0 ) );
add_post_meta( $half_fill, '_wpcpm_enr_name', 'Left over' );
add_post_meta( $half_fill, '_wpcpm_enr_source', array( 'hash' => 'hash-k', 'at' => 1 ) );
$half_answer = fill_of( filled_fields( 'recFILLHALF00000K', 46, 'graduated', array( 'airtable' => array() ) ), 'hash-k' );
ck( 'a post half written (its title the key, no key) is taken up and written whole, whatever its stamp says', array( said( $half_answer ), get_post_meta( $half_fill, '_wpcpm_enr_key', true ), get_post_meta( $half_fill, '_wpcpm_enr_name', false ), get_post( $half_fill )->post_author ), array( array( 'post_id' => $half_fill, 'written' => true, 'dropped' => 0 ), 'recFILLHALF00000K', array( 'Student A' ), '46' ) );

$removed_fill = fill_of( filled_fields( 'recFILLREM00000L1', 47, 'graduated', array( 'airtable' => array() ) ), 'hash-l' );
$removed_id   = is_array( $removed_fill ) ? $removed_fill['post_id'] : 0;
wp_update_post( array( 'ID' => $removed_id, 'post_status' => 'wpcpm_removed' ) );
$GLOBALS['calls'] = array();
ck( 'a removed enrollment counts as gone: a fill of its key writes nothing and answers written false (item 14)', array( said( fill_of( filled_fields( 'recFILLREM00000L1', 47, 'graduated', array( 'name' => 'Student L', 'airtable' => array() ) ), 'hash-l2' ) ), wpcpm_test_writes(), get_post_status( $removed_id ) ), array( array( 'post_id' => $removed_id, 'written' => false, 'dropped' => 0 ), $nothing, 'wpcpm_removed' ) );

echo "\n=== fill(): a change with no history row is put back (item 47) ===\n";

$put_rows                     = audit_rows();
$put_posts                    = count( $GLOBALS['posts'] );
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$put_new                      = fill_of( filled_fields( 'recFILLPUT00000M1', 48, 'enrolled', array( 'airtable' => array() ) ), 'hash-m' );
$GLOBALS['insert_fails_type'] = '';
$put_post                     = WPCPM_Enrollments::find_by_key( 'recFILLPUT00000M1', true );
$put_left                     = array_values( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'recFILLPUT00000M1' === $p->post_title; } ) );
ck( 'a new enrollment whose row the log refuses: wpcpm_enr_write, no row, and no reader finds it', array( said( $put_new ), audit_rows() - $put_rows, $put_post ), array( $write_refused, 0, 0 ) );
ck( 'its post is left with no meta at all, to be taken up by its title, never deleted', array( count( $put_left ), isset( $put_left[0] ) ? ( $GLOBALS['pmeta'][ $put_left[0]->ID ] ?? array() ) : 'no post', wpcpm_test_calls( 'wp_delete_post' ) ), array( 1, array(), 0 ) );
$put_again = fill_of( filled_fields( 'recFILLPUT00000M1', 48, 'enrolled', array( 'airtable' => array() ) ), 'hash-m' );
ck( 'and the same fill made again is taken, on the same post, with its row', array( is_array( $put_again ) ? $put_again['post_id'] : said( $put_again ), count( enrollment_history( 'recFILLPUT00000M1' ) ) ), array( isset( $put_left[0] ) ? $put_left[0]->ID : -1, 1 ) );

// The meta table keeps no order between keys: the rows of each key are compared, in their own order.
$meta_of                      = static function ( $id ) {
	$meta = $GLOBALS['pmeta'][ $id ] ?? array();
	ksort( $meta );
	return $meta;
};
$put_before                   = $meta_of( $fill_id );
$put_author                   = get_post( $fill_id )->post_author;
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$put_old                      = fill_of( filled_fields( $fill_key, 49, 'paused', array( 'hours' => '20', 'airtable' => array( 'students' => 'recSTUDENTS0000A3', 'reports' => $fill_key, 'feedback' => '' ) ) ), 'hash-six' );
$GLOBALS['insert_fails_type'] = '';
ck( 'a change of an enrollment whose row the log refuses: wpcpm_enr_write, every meta row and the author as before', array( said( $put_old ), $meta_of( $fill_id ) === $put_before, get_post( $fill_id )->post_author ), array( $write_refused, true, $put_author ) );

// A put-back that is itself refused part way (item 121): the stamp goes first and the old one comes back last, so a
// failure anywhere in it leaves no stamp, and the next fill writes again, with a row.
$pb_id                        = is_array( $pb_first = fill_of( filled_fields( 'recFILLPB000000N1', 50, 'enrolled', array( 'airtable' => array() ) ), 'hash-n1' ) ) ? $pb_first['post_id'] : 0;
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']   = static function () {
	$GLOBALS['meta_fails_key'] = '_wpcpm_enr_hours';
};
$pb_answer                    = fill_of( filled_fields( 'recFILLPB000000N1', 50, 'enrolled', array( 'hours' => '30', 'name' => 'Student N2', 'airtable' => array() ) ), 'hash-n2' );
$GLOBALS['insert_fails_type'] = '';
$GLOBALS['meta_fails_key']    = '';
ck( 'a put-back refused part way: wpcpm_enr_write, the field it could put back back, and no stamp left at all', array( said( $pb_answer ), get_post_meta( $pb_id, '_wpcpm_enr_name', true ), get_post_meta( $pb_id, '_wpcpm_enr_hours', true ), get_post_meta( $pb_id, '_wpcpm_enr_source', false ) ), array( $write_refused, 'Student A', '30', array() ) );
$pb_rows  = count( enrollment_history( 'recFILLPB000000N1' ) );
$pb_again = fill_of( filled_fields( 'recFILLPB000000N1', 50, 'enrolled', array( 'hours' => '30', 'name' => 'Student N2', 'airtable' => array() ) ), 'hash-n2' );
ck( 'so the next fill writes again, with a row', array( is_array( $pb_again ) ? $pb_again['written'] : said( $pb_again ), count( enrollment_history( 'recFILLPB000000N1' ) ) - $pb_rows, ( get_post_meta( $pb_id, '_wpcpm_enr_source', true )['hash'] ?? null ) ), array( true, 1, 'hash-n2' ) );

// The one field changed is the one whose put-back is refused: nothing differs at the next fill, and with no stamp
// it still writes a row, naming what the record holds, so the change it carries is in the history.
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']   = static function () {
	$GLOBALS['meta_fails_key'] = '_wpcpm_enr_hours';
};
fill_of( filled_fields( 'recFILLPB000000N1', 50, 'enrolled', array( 'hours' => '31', 'name' => 'Student N2', 'airtable' => array() ) ), 'hash-n3' );
$GLOBALS['insert_fails_type'] = '';
$GLOBALS['meta_fails_key']    = '';
$pb_rows   = count( enrollment_history( 'recFILLPB000000N1' ) );
$pb_third  = fill_of( filled_fields( 'recFILLPB000000N1', 50, 'enrolled', array( 'hours' => '31', 'name' => 'Student N2', 'airtable' => array() ) ), 'hash-n3' );
$pb_latest = enrollment_history( 'recFILLPB000000N1' );
ck( 'a post with no stamp is written with a row though no field differs, the row naming the fields it holds', array( get_post_meta( $pb_id, '_wpcpm_enr_hours', true ), is_array( $pb_third ) ? $pb_third['written'] : said( $pb_third ), count( $pb_latest ) - $pb_rows, in_array( 'hours', $pb_latest[ count( $pb_latest ) - 1 ]['data']['fields'] ?? array(), true ) ), array( '31', true, 1, true ) );

// A request cut short part way through an existing post's writes (fix round 2): the stamp is cleared before the first
// field is written, so the post is left with no stamp, and the next fill writes it with a row naming what it holds.
$cut_id                 = is_array( $cut_first = fill_of( filled_fields( 'recFILLCUT00000Q1', 52, 'enrolled', array( 'airtable' => array() ) ), 'hash-q1' ) ) ? $cut_first['post_id'] : 0;
$cut_rows               = count( enrollment_history( 'recFILLCUT00000Q1' ) );
$GLOBALS['dies_at_key'] = '_wpcpm_enr_hours';
try {
	fill_of( filled_fields( 'recFILLCUT00000Q1', 52, 'enrolled', array( 'name' => 'Student Q2', 'hours' => '40', 'airtable' => array() ) ), 'hash-q2' );
	$cut_died = false;
} catch ( RuntimeException $e ) {
	$cut_died = true;
}
$GLOBALS['dies_at_key'] = '';
ck( 'cut short after the first field: that field written, no row, and no stamp at all', array( $cut_died, get_post_meta( $cut_id, '_wpcpm_enr_name', true ), count( enrollment_history( 'recFILLCUT00000Q1' ) ) - $cut_rows, get_post_meta( $cut_id, '_wpcpm_enr_source', false ) ), array( true, 'Student Q2', 0, array() ) );
$cut_again = fill_of( filled_fields( 'recFILLCUT00000Q1', 52, 'enrolled', array( 'name' => 'Student Q2', 'hours' => '40', 'airtable' => array() ) ), 'hash-q2' );
$cut_last  = enrollment_history( 'recFILLCUT00000Q1' );
ck( 'the next fill writes it with a row, which names the field the cut-short request wrote', array( is_array( $cut_again ) ? $cut_again['written'] : said( $cut_again ), count( $cut_last ) - $cut_rows, in_array( 'name', $cut_last[ count( $cut_last ) - 1 ]['data']['fields'] ?? array(), true ), get_post_meta( $cut_id, '_wpcpm_enr_source', true )['hash'] ?? null ), array( true, 1, true, 'hash-q2' ) );
ck( 'and the stamp is written after the history row', ( static function () use ( $cut_id ) {
	$order = array();
	foreach ( $GLOBALS['calls'] as $call ) {
		if ( 'update_post_meta' === $call[0] && $cut_id === (int) $call[1][0] && '_wpcpm_enr_source' === $call[1][1] ) {
			$order[] = 'stamp';
		} elseif ( 'wp_insert_post' === $call[0] && 'wpcpm_audit_entry' === ( $call[1]['post_type'] ?? '' ) ) {
			$order[] = 'row';
		}
	}
	return array_slice( $order, -2 );
} )(), array( 'row', 'stamp' ) );

echo "\n=== fill(): a put-back keeps one copy of each Airtable row (section 11, item 165) ===\n";

// update_post_meta() with no previous value sets every row of a key (the stand-in above does as WordPress does): a
// put-back of a key that held one row must not go through it once the fill has added rows to that key.
$dup_key      = 'recFILLDUP00000R1';
$dup_students = 'students:recSTUDENTS0000R1';
$dup_all      = array( $dup_students, 'reports:' . $dup_key, 'feedback:recFEEDBACK0000R1' );
$dup_first    = fill_of( filled_fields( $dup_key, 53, 'enrolled', array( 'hours' => '1', 'airtable' => array( 'students' => 'recSTUDENTS0000R1', 'reports' => '', 'feedback' => '' ) ) ), 'hash-r1' );
$dup_id       = is_array( $dup_first ) ? $dup_first['post_id'] : 0;
ck( 'a first fill of a Students row alone holds that one row', $dup_id ? get_post_meta( $dup_id, '_wpcpm_enr_airtable', false ) : said( $dup_first ), array( $dup_students ) );
$dup_before                   = $meta_of( $dup_id );
$dup_grown                    = filled_fields( $dup_key, 53, 'enrolled', array( 'hours' => '2', 'airtable' => array( 'students' => 'recSTUDENTS0000R1', 'reports' => $dup_key, 'feedback' => 'recFEEDBACK0000R1' ) ) );
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$dup_refused                  = fill_of( $dup_grown, 'hash-r2' );
$GLOBALS['insert_fails_type'] = '';
ck( 'a fill that gains the report and feedback rows, its history row refused: wpcpm_enr_write, the rows as before the fill, one copy', array( said( $dup_refused ), get_post_meta( $dup_id, '_wpcpm_enr_airtable', false ), $meta_of( $dup_id ) === $dup_before ), array( $write_refused, array( $dup_students ), true ) );
$dup_taken = fill_of( $dup_grown, 'hash-r2' );
ck( 'the same fill made again holds each row once', array( is_array( $dup_taken ) ? $dup_taken['written'] : said( $dup_taken ), get_post_meta( $dup_id, '_wpcpm_enr_airtable', false ) ), array( true, $dup_all ) );

add_post_meta( $dup_id, '_wpcpm_enr_airtable', $dup_students );
add_post_meta( $dup_id, '_wpcpm_enr_airtable', 'reports:' . $dup_key );
$dup_rows   = count( enrollment_history( $dup_key ) );
$dup_healed = fill_of( $dup_grown, 'hash-r3' );
$dup_last   = enrollment_history( $dup_key );
ck( 'a post doubled by hand heals at its next fill: every row once, and its row names the Airtable rows', array( is_array( $dup_healed ) ? $dup_healed['written'] : said( $dup_healed ), get_post_meta( $dup_id, '_wpcpm_enr_airtable', false ), count( $dup_last ) - $dup_rows, $dup_last[ count( $dup_last ) - 1 ]['data'] ?? 'no row' ), array( true, $dup_all, 1, array( 'fields' => array( 'airtable' ) ) ) );

$dup_hours = $dup_grown;
$dup_hours['hours'] = '3';
$dup_hours_answer   = fill_of( $dup_hours, 'hash-r4' );
$dup_last           = enrollment_history( $dup_key );
ck( 'a later fill that changes one field names that field alone, the Airtable rows untouched', array( is_array( $dup_hours_answer ) ? $dup_hours_answer['written'] : said( $dup_hours_answer ), $dup_last[ count( $dup_last ) - 1 ]['data'] ?? 'no row', get_post_meta( $dup_id, '_wpcpm_enr_airtable', false ) ), array( true, array( 'fields' => array( 'hours' ) ), $dup_all ) );

// A key that holds more than one row when it is put back, whatever it held before: deleted and added again.
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$dup_moved                    = fill_of( filled_fields( $dup_key, 53, 'enrolled', array( 'hours' => '3', 'airtable' => array( 'students' => 'recSTUDENTS0000R2', 'reports' => $dup_key, 'feedback' => '' ) ) ), 'hash-r5' );
$GLOBALS['insert_fails_type'] = '';
ck( 'a refused fill that changed the rows puts back the three it held, once each', array( said( $dup_moved ), get_post_meta( $dup_id, '_wpcpm_enr_airtable', false ) ), array( $write_refused, $dup_all ) );

// The put-back itself refused part way (the wave's review): a post that held two rows, a fill that adds the third, its
// history row refused, and one call of the put-back refused. What it leaves has no stamp; the next fill heals it.
foreach ( array(
	'its delete refused'     => array( 'delete_post_meta', 1 ),
	'its second add refused' => array( 'add_post_meta', 2 ),
) as $pb_how => $pb_refused ) {
	$pb_key      = 'delete_post_meta' === $pb_refused[0] ? 'recFILLPUTBACKD1' . 'A' : 'recFILLPUTBACKA1' . 'A';
	$pb_two      = array( 'students:recSTUDENTS0000P1', 'reports:' . $pb_key );
	$pb_three    = array_merge( $pb_two, array( 'feedback:recFEEDBACK0000P1' ) );
	$pb_mail     = 'delete_post_meta' === $pb_refused[0] ? 'put.back.delete@example.org' : 'put.back.add@example.org';
	$pb_first    = fill_of( filled_fields( $pb_key, 0, 'enrolled', array( 'email' => $pb_mail, 'hours' => '1', 'airtable' => array( 'students' => 'recSTUDENTS0000P1', 'reports' => $pb_key, 'feedback' => '' ) ) ), 'hash-p1' );
	$pb_id       = is_array( $pb_first ) ? $pb_first['post_id'] : 0;
	$pb_grown    = filled_fields( $pb_key, 0, 'enrolled', array( 'email' => $pb_mail, 'hours' => '2', 'airtable' => array( 'students' => 'recSTUDENTS0000P1', 'reports' => $pb_key, 'feedback' => 'recFEEDBACK0000P1' ) ) );
	$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
	$GLOBALS['on_audit_insert']   = static function () use ( $pb_refused ) {
		$GLOBALS['refuse_call'] = array( $pb_refused[0], '_wpcpm_enr_airtable', $pb_refused[1] );
	};
	$pb_answer                    = fill_of( $pb_grown, 'hash-p2' );
	$GLOBALS['insert_fails_type'] = '';
	$GLOBALS['on_audit_insert']   = null;
	$GLOBALS['refuse_call']       = null;
	$pb_left                      = get_post_meta( $pb_id, '_wpcpm_enr_airtable', false );
	if ( 'delete_post_meta' === $pb_refused[0] ) {
		ck( "the put-back with {$pb_how}: wpcpm_enr_write, the rows it could not clear and the two it added again, no stamp", array( said( $pb_answer ), $pb_left, get_post_meta( $pb_id, '_wpcpm_enr_source', false ) ), array( $write_refused, array_merge( $pb_three, $pb_two ), array() ) );
	} else {
		ck( "the put-back with {$pb_how}: wpcpm_enr_write, the post short of a row, no stamp, still found by its key", array( said( $pb_answer ), $pb_left, get_post_meta( $pb_id, '_wpcpm_enr_source', false ), WPCPM_Enrollments::find_by_key( $pb_key ) ), array( $write_refused, array( 'students:recSTUDENTS0000P1' ), array(), $pb_id ) );
	}
	$pb_healed = fill_of( $pb_grown, 'hash-p2' );
	$pb_stamp  = get_post_meta( $pb_id, '_wpcpm_enr_source', false );
	ck( "and the next fill heals it: each row once, stamped ({$pb_how})", array( is_array( $pb_healed ) ? $pb_healed['written'] : said( $pb_healed ), get_post_meta( $pb_id, '_wpcpm_enr_airtable', false ), count( $pb_stamp ), WPCPM_Enrollments::find_by_key( $pb_key ) ), array( true, $pb_three, 1, $pb_id ) );
}

echo "\n=== remove() (task A15a) ===\n";

$GLOBALS['calls']   = array();
$GLOBALS['actions'] = array();
$rows_before        = audit_rows();
ck( 'remove() of a key found by an old ID answers true', remove_of( 'recFILLREP000000J', 0 ), true );
ck( 'the post is given wpcpm_removed, and nothing else of it changes', array( get_post_status( $by_students ), get_post_meta( $by_students, '_wpcpm_enr_key', true ), wpcpm_test_calls( 'update_post_meta' ) - 7, wpcpm_test_record_updates() ), array( 'wpcpm_removed', 'recFILLSTU000000J', 0, 1 ) );
$remove_history = enrollment_history( 'recFILLSTU000000J' );
ck( 'one history row: enrollment_changed, data removed true, on the system ground for actor 0', array( audit_rows() - $rows_before, isset( $remove_history[1] ) ? array( $remove_history[1]['kind'], $remove_history[1]['actor'], $remove_history[1]['ground'], $remove_history[1]['data'] ) : 'no row' ), array( 1, array( 'enrollment_changed', 0, 'system', array( 'removed' => true ) ) ) );
ck( 'nothing deleted, nothing trashed, and one action fired, wpcpm_enrollment_removed with the enrollment\'s own key, for what counts the enrollments', array( wpcpm_test_calls( 'wp_delete_post' ), wpcpm_test_calls( 'wp_trash_post' ), $GLOBALS['actions'] ), array( 0, 0, array( array( 'wpcpm_enrollment_removed', 'recFILLSTU000000J' ) ) ) );
ck( 'and the person\'s lock is let go', $lock_row(), array() );
ck( 'a reader no longer finds it; asked for removed ones, it does', array( WPCPM_Enrollments::find_by_key( 'recFILLSTU000000J' ), WPCPM_Enrollments::find_by_key( 'recFILLSTU000000J', true ) ), array( 0, $by_students ) );
$rows_before        = audit_rows();
$GLOBALS['actions'] = array();
ck( 'a second remove() answers true, writes no second row and fires nothing', array( remove_of( 'recFILLSTU000000J', 0 ), audit_rows() - $rows_before, $GLOBALS['actions'] ), array( true, 0, array() ) );
ck( 'an Administrator\'s remove is on the manager ground', array( remove_of( 'recFILLB00000000B', 7 ), ( enrollment_history( 'recFILLB00000000B' )[2]['ground'] ?? 'no row' ), ( enrollment_history( 'recFILLB00000000B' )[2]['actor'] ?? 'no row' ) ), array( true, 'manager', 7 ) );
ck( 'a key nothing holds answers wpcpm_enr_unknown', array( said( remove_of( 'recNOTHING000000Z', 0 ) ), said( remove_of( 'not a key', 0 ) ) ), array( array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ), array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ) ) );
ck( 'an actor that is no whole number is refused', said( remove_of( $fill_key, -1 ) ), array( 'wpcpm_move_ground', 'That change is not yours to make.' ) );
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['actions']           = array();
$refused_remove               = remove_of( $fill_key, 0 );
$GLOBALS['insert_fails_type'] = '';
ck( 'a removal whose row the log refuses is put back: wpcpm_enr_write, the post stays private, and nothing is fired', array( said( $refused_remove ), get_post_status( $fill_id ), $GLOBALS['actions'] ), array( $write_refused, 'private', array() ) );

echo "\n=== Fix round 1: the files' digest beside the plan's hash, and a removal that cannot be put back ===\n";

$dg_first = fill_of( filled_fields( 'recFILLDG000000P1', 51, 'graduated', array( 'files' => array( 'Col A' => array( array( 'airtable' => 'attA', 'attachment' => 5, 'name' => 'a.png' ) ) ), 'airtable' => array() ) ), 'hash-p' );
$dg_id    = is_array( $dg_first ) ? $dg_first['post_id'] : 0;
$dg_stamp = get_post_meta( $dg_id, '_wpcpm_enr_source', true );
ck( 'the stamp keeps the hash given and, apart, a digest of the files written (item 117)', array( $dg_stamp['hash'] ?? null, 1 === preg_match( '/^[0-9a-f]{64}$/', (string) ( $dg_stamp['files'] ?? '' ) ) ), array( 'hash-p', true ) );
$GLOBALS['calls'] = array();
ck( 'the same hash and the same files: nothing written', array( said( fill_of( filled_fields( 'recFILLDG000000P1', 51, 'graduated', array( 'files' => array( 'Col A' => array( array( 'airtable' => 'attA', 'attachment' => 5, 'name' => 'a.png' ) ) ), 'airtable' => array() ) ), 'hash-p' ) )['written'] ?? null, wpcpm_test_writes() ), array( false, $nothing ) );
$dg_more = fill_of( filled_fields( 'recFILLDG000000P1', 51, 'graduated', array( 'files' => array( 'Col A' => array( array( 'airtable' => 'attA', 'attachment' => 5, 'name' => 'a.png' ) ), 'Col B' => array( array( 'airtable' => 'attB', 'attachment' => 6, 'name' => 'b.png' ) ) ), 'airtable' => array() ) ), 'hash-p' );
ck( 'the same hash and other files: the files are written, the hash kept', array( is_array( $dg_more ) ? $dg_more['written'] : said( $dg_more ), array_keys( WPCPM_Enrollments::get( $dg_id )['files'] ), get_post_meta( $dg_id, '_wpcpm_enr_source', true )['hash'] ?? null, ( get_post_meta( $dg_id, '_wpcpm_enr_source', true )['files'] ?? '' ) !== ( $dg_stamp['files'] ?? '' ) ), array( true, array( 'Col A', 'Col B' ), 'hash-p', true ) );

$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']   = static function () {
	$GLOBALS['update_fails'] = true;
};
$stuck                        = remove_of( 'recFILLDG000000P1', 0 );
$GLOBALS['insert_fails_type'] = '';
$GLOBALS['update_fails']      = false;
ck( 'a removal whose row is refused and whose status cannot be put back says so: wpcpm_enr_write, data removed true', array( said( $stuck ), $stuck instanceof WP_Error ? $stuck->get_error_data() : null, get_post_status( $dg_id ) ), array( $write_refused, array( 'removed' => true ), 'wpcpm_removed' ) );

echo "\n=== insert(): its history row and wpcpm_enrollment_made (release 2) ===\n";

/** The enrollment posts written by wp_insert_post() since the calls were last cleared. */
function enrollment_inserts() {
	return count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_insert_post' === $c[0] && 'wpcpm_enrollment' === ( $c[1]['post_type'] ?? '' ); } ) );
}

/** A made row reduced to what the checks read. */
function made_row( array $row ) {
	return array( $row['kind'], $row['subject'], $row['actor'], $row['ground'], $row['evidence'], $row['message'], $row['data'] );
}

$GLOBALS['actions'] = array();
$GLOBALS['events']  = array();
$GLOBALS['calls']   = array();
$ins_key            = 'enrMADE0000000001';
$ins_given          = enrollment_fields( $ins_key, 60, 'enrolled', array( 'airtable' => array() ) );
$ins_id             = WPCPM_Enrollments::insert( $ins_given, 3 );
$ins_id             = is_int( $ins_id ) ? $ins_id : 0;
$ins_rows           = made_rows( $ins_key );
ck( 'insert() with two arguments answers the post ID and writes every field as before', array( $ins_id > 0, get_post_meta( $ins_id, '_wpcpm_enr_name', true ), get_post_meta( $ins_id, '_wpcpm_enr_email', true ), get_post_meta( $ins_id, '_wpcpm_enr_key', true ), WPCPM_Enrollments::get( $ins_id )['answers'] ?? null ), array( true, 'Student A', strtolower( trim( $ins_given['email'] ) ), $ins_key, $ins_given['answers'] ) );
ck( 'plus one history row: enrollment_changed, about the key, actor 3, on the system ground, evidence live, "The enrollment was made on the site.", data made \'\'', array_map( 'made_row', $ins_rows ), array( array( 'enrollment_changed', $ins_key, 3, 'system', 'live', 'The enrollment was made on the site.', array( 'made' => '' ) ) ) );
ck( 'wpcpm_enrollment_made fires once, with the key, the state, the actor and the source', $GLOBALS['actions'], array( array( 'wpcpm_enrollment_made', $ins_key, 'enrolled', 3, '' ) ) );
ck( 'the row is written under the person\'s two locks, the address\'s and the account\'s, and the action fired once both are let go', $GLOBALS['events'], array( 'lock insert', 'lock insert', 'lock insert', 'history row', 'lock delete', 'lock delete', 'lock delete', 'action wpcpm_enrollment_made' ) );
ck(
	'the key is written after the history row, so a post whose row was refused holds no key',
	( static function () use ( $ins_id ) {
		$order = array();
		foreach ( $GLOBALS['calls'] as $call ) {
			if ( 'wp_insert_post' === $call[0] && 'wpcpm_audit_entry' === ( $call[1]['post_type'] ?? '' ) ) {
				$order[] = 'row';
			} elseif ( 'update_post_meta' === $call[0] && $ins_id === (int) $call[1][0] && '_wpcpm_enr_key' === $call[1][1] ) {
				$order[] = 'key';
			}
		}
		return $order;
	} )(),
	array( 'row', 'key' )
);

$GLOBALS['actions'] = array();
$adm_key            = 'enrMADE0000000002';
$adm_id             = WPCPM_Enrollments::insert( enrollment_fields( $adm_key, 61, 'registered', array( 'airtable' => array() ) ), 4, 'manager', 'administrator' );
ck( 'with ( $fields, 4, \'manager\', \'administrator\' ): the row on the manager ground, data made administrator, "The enrollment was made by an Administrator."; the action\'s fourth argument administrator', array( is_int( $adm_id ), array_map( 'made_row', made_rows( $adm_key ) ), $GLOBALS['actions'] ), array( true, array( array( 'enrollment_changed', $adm_key, 4, 'manager', 'live', 'The enrollment was made by an Administrator.', array( 'made' => 'administrator' ) ) ), array( array( 'wpcpm_enrollment_made', $adm_key, 'registered', 4, 'administrator' ) ) ) );
$by_source = array();
foreach ( array( 'registration' => 'enrMADE00000000R1', 'import' => 'enrMADE00000000I1', 'switch' => 'enrMADE00000000S1' ) as $source => $source_key ) {
	WPCPM_Enrollments::insert( enrollment_fields( $source_key, 0, 'registered', array( 'email' => $source . '.made@example.org', 'airtable' => array() ) ), 0, 'system', $source );
	$by_source[ $source ] = array_column( made_rows( $source_key ), 'message' );
}
ck( 'each source has its sentence', $by_source, array( 'registration' => array( 'The enrollment was made from a registration.' ), 'import' => array( 'The enrollment was made by a school\'s import.' ), 'switch' => array( 'The enrollment was made at the move, from a registration.' ) ) );
ck( 'a row stored in the older, shorter words says what was made too, from the source it holds; another row keeps its own words', array(
	sentence_of( array( 'kind' => 'enrollment_changed', 'message' => 'Made by an Administrator.', 'data' => array( 'made' => 'administrator' ) ) ),
	sentence_of( array( 'kind' => 'enrollment_changed', 'message' => 'Made on the site.', 'data' => array( 'made' => '' ) ) ),
	sentence_of( array( 'kind' => 'enrollment_changed', 'message' => 'Given the student\'s account.', 'data' => array( 'account' => 5 ) ) ),
), array( 'The enrollment was made by an Administrator.', 'The enrollment was made on the site.', 'Given the student\'s account.' ) );

WPCPM_Enrollments::insert( enrollment_fields( 'enrMADE00000000C1', 0, 'registered', array( 'email' => 'confirmed.made@example.org', 'airtable' => array() ) ), 0, 'system', 'registration', true );
ck( 'an address the person confirmed is kept in the row beside where the enrollment came from; one nobody confirmed leaves no word of it', array( array_column( made_rows( 'enrMADE00000000C1' ), 'data' ), array_column( made_rows( 'enrMADE00000000R1' ), 'data' ) ), array( array( array( 'made' => 'registration', 'confirmed' => true ) ), array( array( 'made' => 'registration' ) ) ) );

// The log refusing the row: the post is left with no key, to be taken up by its title, and nothing is announced.
$GLOBALS['actions']           = array();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$ref_key                      = 'enrMADE00000000F1';
$ref_answer                   = WPCPM_Enrollments::insert( enrollment_fields( $ref_key, 62, 'enrolled', array( 'airtable' => array() ) ), 3 );
$GLOBALS['insert_fails_type'] = '';
$ref_post                     = (int) ( array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) use ( $ref_key ) { return 'wpcpm_enrollment' === $p->post_type && $p->post_title === $ref_key; } ) )[0] ?? 0 );
ck( 'a row the log refuses: wpcpm_enr_write, the post has no key, no reader finds it, no action fired, the lock let go', array( said( $ref_answer ), $ref_post > 0, get_post_meta( $ref_post, '_wpcpm_enr_key', true ), WPCPM_Enrollments::find_by_key( $ref_key, true ), $GLOBALS['actions'], $lock_row() ), array( $write_refused, true, '', 0, array(), array() ) );
$GLOBALS['calls'] = array();
ck( 'and a second insert() of the key takes the post up by its title and answers its post ID, with its row and its action', array( WPCPM_Enrollments::insert( enrollment_fields( $ref_key, 62, 'enrolled', array( 'airtable' => array() ) ), 3 ), enrollment_inserts(), count( made_rows( $ref_key ) ), $GLOBALS['actions'] ), array( $ref_post, 0, 1, array( array( 'wpcpm_enrollment_made', $ref_key, 'enrolled', 3, '' ) ) ) );

// Refused before the lock: nothing written, no lock taken.
$GLOBALS['calls']   = array();
$GLOBALS['events']  = array();
$GLOBALS['actions'] = array();
$early              = array(
	said( WPCPM_Enrollments::insert( enrollment_fields( 'enrMADE00000000E1', 63, 'enrolled', array( 'airtable' => array() ) ), 3, 'sometimes' ) ),
	said( WPCPM_Enrollments::insert( enrollment_fields( 'enrMADE00000000E1', 63, 'enrolled', array( 'airtable' => array() ) ), -1 ) ),
	said( WPCPM_Enrollments::insert( enrollment_fields( 'enrMADE00000000E1', 63, 'enrolled', array( 'airtable' => array() ) ), 3, 'system', 'elsewhere' ) ),
);
ck(
	'a ground no row can carry, an actor that is no whole number and a source that is none are refused before the lock',
	$early,
	array(
		array( 'wpcpm_audit_ground', 'An audit row needs the ground the action was allowed on.' ),
		array( 'wpcpm_move_ground', 'That change is not yours to make.' ),
		array( 'wpcpm_enr_field', 'The enrollment\'s field source cannot hold that value.' ),
	)
);
ck( 'and they wrote nothing, took no lock and fired nothing', array( wpcpm_test_writes(), $GLOBALS['events'], $GLOBALS['actions'] ), array( $nothing, array(), array() ) );

// The accessibility needs: written by insert(), read back byte for byte, and still never patched.
$acc_text = 'Rampă de acces și 架空 花子';
$acc_id   = WPCPM_Enrollments::insert( enrollment_fields( 'enrMADE00000000A1', 64, 'registered', array( 'access' => $acc_text, 'airtable' => array() ) ) );
ck( 'access is written by insert() and read back by get() byte for byte', bin2hex( (string) ( WPCPM_Enrollments::get( is_int( $acc_id ) ? $acc_id : 0 )['access'] ?? '' ) ), bin2hex( $acc_text ) );
ck( 'and patch() of access is still refused', said( WPCPM_Enrollments::patch( is_int( $acc_id ) ? $acc_id : 0, array( 'access' => 'x' ), 3, 'manager' ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field access cannot hold that value.' ) );

echo "\n=== patch(): the track and its status only while waiting for a decision or enrolled (release 2) ===\n";

$track_refused = array( 'wpcpm_enr_track_state', 'The track can be changed only while the enrollment is waiting for a decision or enrolled.' );
$track_answers = array();
$track_kept    = array();
$track_person  = 70;
foreach ( array( 'registered', 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed', 'spam' ) as $track_state ) {
	foreach ( array( 'track' => 'developer', 'status' => 'Developer Track' ) as $track_field => $track_value ) {
		++$track_person;
		$t_id      = WPCPM_Enrollments::insert( enrollment_fields( sprintf( 'enrTRACK%09d', $track_person ), $track_person, $track_state, array( 'airtable' => array() ) ) );
		$t_id      = is_int( $t_id ) ? $t_id : 0;
		$t_before  = $GLOBALS['pmeta'][ $t_id ] ?? array();
		$t_answer  = WPCPM_Enrollments::patch( $t_id, array( $track_field => $track_value ), 3, 'manager' );
		$track_answers[ $track_state . ' ' . $track_field ] = is_array( $t_answer ) ? array_keys( $t_answer ) : said( $t_answer );
		if ( ! is_array( $t_answer ) ) {
			$track_kept[] = $GLOBALS['pmeta'][ $t_id ] === $t_before;
		} else {
			$patch_fires++;
		}
	}
}
$track_want = array();
foreach ( array( 'registered', 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed', 'spam' ) as $track_state ) {
	foreach ( array( 'track', 'status' ) as $track_field ) {
		$track_want[ $track_state . ' ' . $track_field ] = in_array( $track_state, array( 'registered', 'enrolled' ), true ) ? array( $track_field ) : $track_refused;
	}
}
ck( 'a patch of the track or its status is taken at Waiting for a decision and Enrolled, and refused at every other state with the sentence', $track_answers, $track_want );
ck( 'and each refused one wrote nothing', array_values( array_unique( $track_kept ) ), array( true ) );
$paused_id = WPCPM_Enrollments::insert( enrollment_fields( 'enrTRACKOWN000001', 99, 'paused', array( 'airtable' => array() ) ) );
ck( 'a patch of the track to its own value at Paused changes nothing and answers array()', WPCPM_Enrollments::patch( is_int( $paused_id ) ? $paused_id : 0, array( 'track' => 'designer', 'status' => 'In Sensei' ), 3, 'manager' ), array() );

echo "\n=== assign_account() (release 2) ===\n";

$aa_mail = 'student.a@example.org';
$aa_id   = WPCPM_Enrollments::insert( enrollment_fields( 'enrACCOUNT0000001', 0, 'enrolled', array( 'email' => $aa_mail, 'airtable' => array() ) ) );
$aa_id   = is_int( $aa_id ) ? $aa_id : 0;
$aa_key  = 'enrACCOUNT0000001';
$aa_call = static function ( $user_id, $post = null ) use ( &$aa_id ) {
	return method_exists( 'WPCPM_Enrollments', 'assign_account' ) ? WPCPM_Enrollments::assign_account( null === $post ? $aa_id : $post, $user_id, 5, 'manager' ) : new WP_Error( 'no_assign', 'assign_account() is not there' );
};

$token              = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, $aa_mail ), 30 );
$GLOBALS['actions'] = array();
ck( 'the address\'s lock held: wpcpm_person_locked, nothing written', array( said( $aa_call( 12 ) ), get_post( $aa_id )->post_author, $GLOBALS['actions'] ), array( $locked, '0', array() ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, $aa_mail ), $token );
$token = WPCPM_Lock::take( 'wpcpm_person_12', 30 );
ck( 'the account\'s lock held: the same, and the address\'s lock let go', array( said( $aa_call( 12 ) ), get_post( $aa_id )->post_author, $lock_row() ), array( $locked, '0', array( 'wpcpm_person_12' ) ) );
WPCPM_Lock::release( 'wpcpm_person_12', $token );

// Account 12 already holds a current enrollment here (the half-written post taken up above); else one is made.
$aa_blocker = WPCPM_Enrollments::current_of( 12 );
$aa_blocker = 0 !== $aa_blocker ? $aa_blocker : WPCPM_Enrollments::insert( enrollment_fields( 'enrACCOUNT0000002', 12, 'enrolled', array( 'airtable' => array() ) ) );
ck( 'the account holding a current enrollment and this one current: wpcpm_enr_current, nothing written', array( said( $aa_call( 12 ) ), get_post( $aa_id )->post_author ), array( $current_refused, '0' ) );
$GLOBALS['posts'][ $aa_blocker ]->post_status = 'wpcpm_removed';

$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
$aa_statements      = count( $GLOBALS['wpdb']->statements );
$aa_answer          = $aa_call( 12 );
$aa_takes           = array();
foreach ( array_slice( $GLOBALS['wpdb']->statements, $aa_statements ) as $statement ) {
	if ( preg_match( "/VALUES \('(wpcpm_person_[0-9a-f]+)'/", $statement, $m ) ) {
		$aa_takes[] = $m[1];
	}
}
$aa_rows  = enrollment_history( $aa_key );
$aa_order = array();
foreach ( $GLOBALS['calls'] as $call ) {
	if ( 'wp_insert_post' === $call[0] && 'wpcpm_audit_entry' === ( $call[1]['post_type'] ?? '' ) ) {
		$aa_order[] = 'row';
	} elseif ( 'wp_update_post' === $call[0] && $aa_id === (int) ( $call[1]['ID'] ?? 0 ) ) {
		$aa_order[] = 'author';
	}
}
ck( 'the row is written before the author, so a request cut short between them leaves no account given without its row', $aa_order, array( 'row', 'author' ) );
ck( 'assign_account() of account 12 to a post held by its address: true, author 12', array( $aa_answer, get_post( $aa_id )->post_author ), array( true, '12' ) );
ck( 'the address\'s lock taken first, then the account\'s', $aa_takes, array( WPCPM_Enrollments::lock_name( 0, $aa_mail ), 'wpcpm_person_12' ) );
ck( 'one history row: enrollment_changed, actor 5, manager, data account true, "Given the student\'s account."', array_map( 'made_row', $aa_rows ), array( array( 'enrollment_changed', $aa_key, 5, 'manager', 'live', 'Given the student\'s account.', array( 'account' => true ) ) ) );
ck( 'wpcpm_enrollment_changed fires once with user_id from 0 to 12, after both locks are let go', array( $GLOBALS['actions'], $lock_row() ), array( array( array( 'wpcpm_enrollment_changed', $aa_key, array( 'user_id' => array( 'from' => 0, 'to' => 12 ) ), 5 ) ), array() ) );
++$patch_fires;

$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'the author already 12: true, no write, no row, no action', array( $aa_call( 12 ), wpcpm_test_writes(), count( enrollment_history( $aa_key ) ), $GLOBALS['actions'] ), array( true, $nothing, 1, array() ) );
$aa_other = WPCPM_Enrollments::insert( enrollment_fields( 'enrACCOUNT0000003', 14, 'graduated', array( 'airtable' => array() ) ) );
ck( 'an author that is another account: wpcpm_enr_field on user_id', said( $aa_call( 12, $aa_other ) ), array( 'wpcpm_enr_field', 'The enrollment\'s field user_id cannot hold that value.' ) );
ck( 'user 0 and user "12a": wpcpm_enr_field on user_id', array( said( $aa_call( 0 ) ), said( $aa_call( '12a' ) ) ), array( array( 'wpcpm_enr_field', 'The enrollment\'s field user_id cannot hold that value.' ), array( 'wpcpm_enr_field', 'The enrollment\'s field user_id cannot hold that value.' ) ) );

$aa_put = WPCPM_Enrollments::insert( enrollment_fields( 'enrACCOUNT0000004', 0, 'graduated', array( 'email' => 'student.put@example.org', 'airtable' => array() ) ) );
$GLOBALS['actions']           = array();
$GLOBALS['calls']             = array();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$aa_refused                   = $aa_call( 16, $aa_put );
$GLOBALS['insert_fails_type'] = '';
$aa_author_writes             = static function ( $post ) {
	return count( array_filter( $GLOBALS['calls'], static function ( $c ) use ( $post ) { return 'wp_update_post' === $c[0] && $post === (int) ( $c[1]['ID'] ?? 0 ); } ) );
};
ck( 'the log refusing the row: the author was never written, wpcpm_enr_write, no action, no lock left', array( said( $aa_refused ), get_post( $aa_put )->post_author, $aa_author_writes( $aa_put ), $GLOBALS['actions'], $lock_row() ), array( $write_refused, '0', 0, array(), array() ) );
$GLOBALS['actions']      = array();
$GLOBALS['update_fails'] = true;
$aa_author_refused       = $aa_call( 16, $aa_put );
$GLOBALS['update_fails'] = false;
ck( 'the author\'s write refused: wpcpm_enr_write, the author stays 0, no action, the row stays for the next call', array( said( $aa_author_refused ), get_post( $aa_put )->post_author, $GLOBALS['actions'], count( enrollment_history( 'enrACCOUNT0000004' ) ), $lock_row() ), array( $write_refused, '0', array(), 1, array() ) );
$GLOBALS['actions'] = array();
ck( 'and the next call writes the author and a second row', array( $aa_call( 16, $aa_put ), get_post( $aa_put )->post_author, count( enrollment_history( 'enrACCOUNT0000004' ) ), count( $GLOBALS['actions'] ) ), array( true, '16', 2, 1 ) );
++$patch_fires;

// Another request at the moment the lock is taken: the address changed, or the enrollment removed, since the first read.
$aa_race_mail = 'student.race@example.org';
$aa_race      = WPCPM_Enrollments::insert( enrollment_fields( 'enrACCOUNT0000005', 0, 'graduated', array( 'email' => $aa_race_mail, 'airtable' => array() ) ) );
$GLOBALS['wpdb']->take_hook = static function () use ( $aa_race ) {
	$GLOBALS['pmeta'][ $aa_race ]['_wpcpm_enr_email'] = array( 'student.other@example.org' );
};
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'the address changed between the first read and the lock: wpcpm_person_locked, nothing written, both locks let go', array( said( $aa_call( 17, $aa_race ) ), get_post( $aa_race )->post_author, wpcpm_test_writes(), $GLOBALS['actions'], $lock_row() ), array( $locked, '0', $nothing, array(), array() ) );
$GLOBALS['pmeta'][ $aa_race ]['_wpcpm_enr_email'] = array( $aa_race_mail );
$GLOBALS['wpdb']->take_hook = static function () use ( $aa_race ) {
	$GLOBALS['posts'][ $aa_race ]->post_status = 'wpcpm_removed';
};
$GLOBALS['calls'] = array();
ck( 'the enrollment removed between the first read and the lock: wpcpm_enr_removed, nothing written', array( said( $aa_call( 17, $aa_race ) ), get_post( $aa_race )->post_author, wpcpm_test_writes(), $lock_row() ), array( array( 'wpcpm_enr_removed', 'This enrollment was removed.' ), '0', $nothing, array() ) );

echo "\n=== stamp_mailed() and unstamp_mailed() (release 2) ===\n";

$sm_id    = WPCPM_Enrollments::insert( enrollment_fields( 'enrMAILED00000001', 80, 'enrolled', array( 'airtable' => array() ) ) );
$sm_id    = is_int( $sm_id ) ? $sm_id : 0;
$sm_stamp = static function ( $key, array $stamp ) use ( &$sm_id ) {
	return method_exists( 'WPCPM_Enrollments', 'stamp_mailed' ) ? WPCPM_Enrollments::stamp_mailed( $sm_id, $key, $stamp ) : new WP_Error( 'no_stamp', 'stamp_mailed() is not there' );
};
$site_one  = array( 'at' => 1798416000, 'by' => 'site', 'id' => 'enrollment-welcome-designer', 'owed' => false );
$site_two  = array( 'at' => 1798419600, 'by' => 'site', 'id' => 'enrollment-welcome-developer', 'owed' => false );
$before_ow = array( 'at' => 1790000000, 'by' => 'before', 'id' => '', 'owed' => true );
$before_no = array( 'at' => 1790000000, 'by' => 'before', 'id' => '', 'owed' => false );
$rows_sm   = audit_rows();
$GLOBALS['actions'] = array();
ck( 'a first stamp of enrollment-welcome writes it and answers true', array( $sm_stamp( 'enrollment-welcome', $site_one ), WPCPM_Enrollments::get( $sm_id )['mailed'] ?? null ), array( true, array( 'enrollment-welcome' => $site_one ) ) );
ck( 'the same key again, by site: false, the first kept', array( $sm_stamp( 'enrollment-welcome', $site_two ), WPCPM_Enrollments::get( $sm_id )['mailed']['enrollment-welcome'] ?? null ), array( false, $site_one ) );
ck( 'a before stamp owed is replaced by a site one: true', array( $sm_stamp( 'enrollment-dropped-out', $before_ow ), $sm_stamp( 'enrollment-dropped-out', $site_two ), WPCPM_Enrollments::get( $sm_id )['mailed']['enrollment-dropped-out'] ?? null ), array( true, true, $site_two ) );
ck( 'a before stamp does not replace a before stamp that still owes the email: false, the first kept', array( $sm_stamp( 'enrollment-registered', $before_ow ), $sm_stamp( 'enrollment-registered', $before_no ), WPCPM_Enrollments::get( $sm_id )['mailed']['enrollment-registered'] ?? null ), array( true, false, $before_ow ) );
ck( 'a before stamp not owed is not replaced: false', array( $sm_stamp( 'enrollment-withdrawn', $before_no ), $sm_stamp( 'enrollment-withdrawn', $site_two ), WPCPM_Enrollments::get( $sm_id )['mailed']['enrollment-withdrawn'] ?? null ), array( true, false, $before_no ) );
ck( 'a stamp missing owed, and one by somebody else, are wpcpm_enr_field on mailed', array( said( $sm_stamp( 'enrollment-certificate', array( 'at' => 1, 'by' => 'site', 'id' => 'x' ) ) ), said( $sm_stamp( 'enrollment-certificate', array( 'at' => 1, 'by' => 'airtable', 'id' => 'x', 'owed' => false ) ) ) ), array( array( 'wpcpm_enr_field', 'The enrollment\'s field mailed cannot hold that value.' ), array( 'wpcpm_enr_field', 'The enrollment\'s field mailed cannot hold that value.' ) ) );
$unstamped = method_exists( 'WPCPM_Enrollments', 'unstamp_mailed' ) ? WPCPM_Enrollments::unstamp_mailed( $sm_id, array( 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-not-moving-forward' ) ) : 'none';
ck( 'unstamp_mailed() of three keys on a post holding two of them answers 2 and leaves the welcome', array( $unstamped, array_keys( WPCPM_Enrollments::get( $sm_id )['mailed'] ?? array() ) ), array( 2, array( 'enrollment-welcome', 'enrollment-registered' ) ) );
$sm_said = static function () { return array_map( static function ( $a ) { return array( $a[0], $a[1], implode( ' ', $a[2] ?? array() ) ); }, $GLOBALS['actions'] ); };
$sm_told = static function ( array $emails ) { return array_map( static function ( $email ) { return array( 'wpcpm_enrollment_mailed', 'enrMAILED00000001', $email ); }, $emails ); };
ck( 'no history row for any of them, and no lock left; wpcpm_enrollment_mailed, with the key and the emails, once for each that wrote, a stamp refused or kept firing nothing', array( audit_rows() - $rows_sm, $sm_said(), $lock_row() ), array( 0, $sm_told( array( 'enrollment-welcome', 'enrollment-dropped-out', 'enrollment-dropped-out', 'enrollment-registered', 'enrollment-withdrawn', 'enrollment-dropped-out enrollment-withdrawn' ) ), array() ) );
$GLOBALS['actions']        = array();
$GLOBALS['events']         = array();
$GLOBALS['meta_fails_key'] = '_wpcpm_enr_mailed';
$sm_fails                  = array( said( $sm_stamp( 'enrollment-certificate', $site_one ) ), said( WPCPM_Enrollments::unstamp_mailed( $sm_id, array( 'enrollment-welcome' ) ) ), WPCPM_Enrollments::unstamp_mailed( $sm_id, array( 'enrollment-withdrawn' ) ) );
$GLOBALS['meta_fails_key'] = '';
ck( 'a stamp the database refuses, one it will not take off, and one that is not there: nothing fired', array( $sm_fails, $GLOBALS['actions'] ), array( array( $write_refused, $write_refused, 0 ), array() ) );
$GLOBALS['events'] = array();
$sm_stamp( 'enrollment-certificate', $site_one );
WPCPM_Enrollments::unstamp_mailed( $sm_id, array( 'enrollment-certificate' ) );
ck( 'each is fired once the lock is let go', $GLOBALS['events'], array( 'lock insert', 'lock delete', 'action wpcpm_enrollment_mailed', 'lock insert', 'lock delete', 'action wpcpm_enrollment_mailed' ) );
$token = WPCPM_Lock::take( 'wpcpm_person_80', 30 );
ck( 'both take the person\'s lock', array( said( $sm_stamp( 'enrollment-certificate', $site_one ) ), method_exists( 'WPCPM_Enrollments', 'unstamp_mailed' ) ? said( WPCPM_Enrollments::unstamp_mailed( $sm_id, array( 'enrollment-welcome' ) ) ) : 'none' ), array( $locked, $locked ) );
WPCPM_Lock::release( 'wpcpm_person_80', $token );
$GLOBALS['posts'][ $sm_id ]->post_status = 'wpcpm_removed';
ck( 'and both refuse a removed enrollment', array( said( $sm_stamp( 'enrollment-certificate', $site_one ) ), method_exists( 'WPCPM_Enrollments', 'unstamp_mailed' ) ? said( WPCPM_Enrollments::unstamp_mailed( $sm_id, array( 'enrollment-welcome' ) ) ) : 'none' ), array( array( 'wpcpm_enr_removed', 'This enrollment was removed.' ), array( 'wpcpm_enr_removed', 'This enrollment was removed.' ) ) );

// A sender that already holds the person's lock names it, and the method takes none (the lock is not re-entrant).
$held_id    = WPCPM_Enrollments::insert( enrollment_fields( 'enrMAILED00000002', 85, 'enrolled', array( 'airtable' => array() ) ) );
$held_id    = is_int( $held_id ) ? $held_id : 0;
$held_token = WPCPM_Lock::take( 'wpcpm_person_85', 30 );
$held_from  = count( $GLOBALS['wpdb']->statements );
$held_stamp = WPCPM_Enrollments::stamp_mailed( $held_id, 'enrollment-welcome', $site_one, array( 'wpcpm_person_85' ) );
$held_count = WPCPM_Enrollments::unstamp_mailed( $held_id, array( 'enrollment-welcome', 'enrollment-withdrawn' ), array( 'wpcpm_person_85' ) );
$held_sent  = count( $GLOBALS['wpdb']->statements ) - $held_from;
ck( 'with the person\'s lock held by the caller and its name given, stamp_mailed() answers true, unstamp_mailed() its count, and neither sends a statement of the lock', array( said( $held_stamp ), said( $held_count ), $held_sent ), array( true, 1, 0 ) );
WPCPM_Enrollments::stamp_mailed( $held_id, 'enrollment-welcome', $site_one, array( 'wpcpm_person_85' ) );
ck( 'and the stamp is stored', WPCPM_Enrollments::get( $held_id )['mailed'] ?? null, array( 'enrollment-welcome' => $site_one ) );
$GLOBALS['calls'] = array();
ck( 'a name given that is not the person\'s: wpcpm_person_locked from both, nothing written', array( said( WPCPM_Enrollments::stamp_mailed( $held_id, 'enrollment-withdrawn', $site_one, array( 'wpcpm_person_86' ) ) ), said( WPCPM_Enrollments::unstamp_mailed( $held_id, array( 'enrollment-welcome' ), array( 'wpcpm_person_86' ) ) ), wpcpm_test_writes() ), array( $locked, $locked, $nothing ) );
ck( 'the lock held and no name given: wpcpm_person_locked, as before', array( said( WPCPM_Enrollments::stamp_mailed( $held_id, 'enrollment-withdrawn', $site_one ) ), said( WPCPM_Enrollments::unstamp_mailed( $held_id, array( 'enrollment-welcome' ) ) ) ), array( $locked, $locked ) );
WPCPM_Lock::release( 'wpcpm_person_85', $held_token );

// Another request at the moment the lock is taken: the account, the address, or the removal changed since the first
// read. Shown through the two stamp writers and the eraser.
$race_post = static function ( $key, $user_id, $email ) {
	$id = WPCPM_Enrollments::insert( enrollment_fields( $key, $user_id, 'graduated', array( 'email' => $email, 'name' => 'Student R', 'airtable' => array() ) ) );
	return is_int( $id ) ? $id : 0;
};
$race_calls = array(
	'stamp_mailed()'   => static function ( $id ) use ( $site_one ) { return WPCPM_Enrollments::stamp_mailed( $id, 'enrollment-certificate', $site_one ); },
	'unstamp_mailed()' => static function ( $id ) { return WPCPM_Enrollments::unstamp_mailed( $id, array( 'enrollment-welcome' ) ); },
	'erase()'          => static function ( $id ) { return wpcpm_test_erase( $id, 0 ); },
);
$race_n      = 0;
$race_wanted = array();
$race_got    = array();
foreach ( $race_calls as $race_name => $race_call ) {
	foreach ( array( 'the account' => 'account', 'the address' => 'address', 'the removal' => 'removed' ) as $race_what => $race_kind ) {
		++$race_n;
		$race_user = 'address' === $race_kind ? 0 : 90 + $race_n;
		$race_id   = $race_post( sprintf( 'enrLOCKRACE%06d', $race_n ), $race_user, sprintf( 'student.race%d@example.org', $race_n ) );
		$GLOBALS['pmeta'][ $race_id ]['_wpcpm_enr_mailed'] = array( array( 'enrollment-welcome' => $site_one ) );
		$GLOBALS['wpdb']->take_hook = static function () use ( $race_id, $race_kind ) {
			if ( 'account' === $race_kind ) {
				$GLOBALS['posts'][ $race_id ]->post_author = '99';
			} elseif ( 'address' === $race_kind ) {
				$GLOBALS['pmeta'][ $race_id ]['_wpcpm_enr_email'] = array( 'student.elsewhere@example.org' );
			} else {
				$GLOBALS['posts'][ $race_id ]->post_status = 'wpcpm_removed';
			}
		};
		$race_before        = $GLOBALS['pmeta'][ $race_id ];
		$GLOBALS['actions'] = array();
		$race_answer        = $race_call( $race_id );
		// The other request's own write is the one change the record may show.
		if ( 'address' === $race_kind ) {
			$race_before['_wpcpm_enr_email'] = array( 'student.elsewhere@example.org' );
		}
		$race_erased        = 'erase()' === $race_name && 'removed' === $race_kind;
		$race_label         = $race_name . ', ' . $race_what . ' changed at the lock';
		$race_got[ $race_label ]    = array( is_array( $race_answer ) ? 'erased' : said( $race_answer ), $race_erased ? 'erased' : $GLOBALS['pmeta'][ $race_id ] == $race_before, $lock_row() );
		$race_wanted[ $race_label ] = $race_erased ? array( 'erased', 'erased', array() ) : array( 'removed' === $race_kind ? array( 'wpcpm_enr_removed', 'This enrollment was removed.' ) : $locked, true, array() );
		if ( $race_erased ) {
			++$patch_fires;
		}
	}
}
ck( 'the account or the address changed between the first read and the lock: wpcpm_person_locked and nothing written; removed: wpcpm_enr_removed from the stamp writers, and erase() still erases it', $race_got, $race_wanted );

echo "\n=== erase() (release 2) ===\n";

$er_fields = static function ( $key, $user_id ) {
	return enrollment_fields(
		$key,
		$user_id,
		'graduated',
		array(
			'name'         => 'Źdźbło Łąkowe',
			'email'        => 'zdzblo@example.org',
			'reason'       => 'Źdźbło moved away.',
			'access'       => 'Źdźbło needs captions.',
			'alumni'       => array( 'Next step' => 'Źdźbło studies on.' ),
			'feedback'     => array( 'f1' => array( 'answers' => array( 'Q' => 'Źdźbło liked it.' ), 'mentor' => '', 'time' => 1 ) ),
			'tutor'        => array( 'name' => 'Źdźbło Tutor', 'email' => 'tutor.zdzblo@example.org', 'official' => array( 'office.zdzblo@example.org' ) ),
			'graduation'   => array( 'date' => '2026-06-30', 'code_date' => '2026-06-29', 'code' => 'sealed-v1:abc' ),
			'graduates_on' => '2027-01-15',
			'mailed'       => array( 'enrollment-welcome' => array( 'at' => 1, 'by' => 'before', 'id' => '', 'owed' => false ) ),
			'airtable'     => array(),
		)
	);
};
$er_kept_fields = array( 'key', 'track', 'status', 'state', 'institution', 'mentor', 'start', 'end', 'hours', 'mailed' );
$er_check       = static function ( $er_id, $er_key, $actor ) use ( $er_kept_fields ) {
	$before             = WPCPM_Enrollments::get( $er_id );
	$GLOBALS['actions'] = array();
	$answer             = method_exists( 'WPCPM_Enrollments', 'erase' ) ? wpcpm_test_erase( $er_id, $actor ) : new WP_Error( 'no_erase', 'erase() is not there' );
	$after              = WPCPM_Enrollments::get( $er_id );
	$GLOBALS['erase_actions'] = array_merge( $GLOBALS['erase_actions'] ?? array(), $GLOBALS['actions'] );
	$kept               = array();
	foreach ( $er_kept_fields as $field ) {
		$kept[ $field ] = $before[ $field ] === $after[ $field ];
	}
	$rows = enrollment_history( $er_key );
	return array(
		'answer'  => is_array( $answer ) ? $answer : said( $answer ),
		'blanked' => array( $after['name'], $after['email'], $after['username'], $after['reason'], $after['access'], $after['help_desk'], $after['answers'], $after['files'], $after['registration'], $after['alumni'], $after['feedback'], $after['graduation'], $after['tutor'], $after['graduates_on'] ),
		'tutor'   => array( false !== strpos( serialize( $GLOBALS['pmeta'][ $er_id ] ), 'tutor.zdzblo@example.org' ), false !== strpos( serialize( $GLOBALS['pmeta'][ $er_id ] ), 'office.zdzblo@example.org' ) ),
		'kept'    => $kept,
		'row'     => array_map( static function ( $row ) { return array( $row['kind'], $row['actor'], $row['ground'], $row['message'], $row['data'] ); }, $rows ),
		'action'  => array_map( static function ( $a ) { return array( $a[0], $a[1], array_keys( $a[2] ), $a[3] ); }, $GLOBALS['actions'] ),
		'held'    => false !== strpos( json_encode( $rows, JSON_UNESCAPED_UNICODE ), 'Źdźbło' ),
	);
};
$er_names = array( 'name', 'email', 'username', 'reason', 'tutor', 'answers', 'files', 'registration', 'access', 'graduates_on', 'alumni', 'feedback', 'help_desk' );
$er_want  = static function ( $key, $actor, $ground ) use ( $er_names, $er_kept_fields ) {
	return array(
		'answer'  => array_merge( $er_names, array( 'graduation' ) ),
		'blanked' => array( 'Erased', '', '', '', '', '', array(), array(), array(), array(), array(), array( 'date' => '2026-06-30', 'code_date' => '2026-06-29' ), array( 'name' => 'Źdźbło Tutor', 'email' => '', 'official' => array() ), '' ),
		'tutor'   => array( false, false ),
		'kept'    => array_fill_keys( $er_kept_fields, true ),
		'row'     => array( array( 'enrollment_changed', $actor, $ground, 'Erased at the person\'s request.', array( 'erased' => true ) ) ),
		'action'  => array( array( 'wpcpm_enrollment_changed', $key, $er_names, $actor ) ),
		'held'    => false,
	);
};
$er_id = WPCPM_Enrollments::insert( $er_fields( 'enrERASE000000001', 81 ) );
ck( 'erase() blanks every personal field, the tutor\'s address and contacts with them (the tutor\'s name kept), clears the graduation day chosen ahead, and the sealed code leaves the graduation, its date and its day kept; the rest stays; one row and one action, no personal value in the history, and the tutor\'s addresses in no meta row of the enrollment', $er_check( is_int( $er_id ) ? $er_id : 0, 'enrERASE000000001', 5 ), $er_want( 'enrERASE000000001', 5, 'manager' ) );
++$patch_fires;
$er_removed = WPCPM_Enrollments::insert( $er_fields( 'enrERASE000000002', 82 ) );
$er_removed = is_int( $er_removed ) ? $er_removed : 0;
$GLOBALS['posts'][ $er_removed ]->post_status = 'wpcpm_removed';
ck( 'the same on a removed enrollment, on the system ground for actor 0', $er_check( $er_removed, 'enrERASE000000002', 0 ), $er_want( 'enrERASE000000002', 0, 'system' ) );
++$patch_fires;
ck( 'and no lock is left', $lock_row(), array() );
$er_put = WPCPM_Enrollments::insert( $er_fields( 'enrERASE000000003', 83 ) );
$er_put = is_int( $er_put ) ? $er_put : 0;
$er_put_before                = $GLOBALS['pmeta'][ $er_put ];
$GLOBALS['actions']           = array();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$er_put_answer                = method_exists( 'WPCPM_Enrollments', 'erase' ) ? wpcpm_test_erase( $er_put, 0 ) : new WP_Error( 'no_erase', 'erase() is not there' );
$GLOBALS['insert_fails_type'] = '';
ck( 'the log refusing the row: every field put back, wpcpm_enr_write, nothing announced', array( said( $er_put_answer ), $GLOBALS['pmeta'][ $er_put ] == $er_put_before, $GLOBALS['actions'] ), array( $write_refused, true, array() ) );
ck( 'and the refusal names the fields its put-back left, none here: its data is changes empty, as a patch\'s refusal says what stayed written', $er_put_answer instanceof WP_Error ? $er_put_answer->get_error_data() : null, array( 'changes' => array() ) );

// The log refusing the row, and then the database the put-back of the reason, the first field the erase writes: the
// refusal names the reason as the erase left it, with the same sentence, and every other field goes back.
$er_reason = WPCPM_Enrollments::FIELDS['reason'];
$er_left   = WPCPM_Enrollments::insert( $er_fields( 'enrERASE000000005', 87 ) );
$er_left   = is_int( $er_left ) ? $er_left : 0;
$er_left_before               = $GLOBALS['pmeta'][ $er_left ];
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']   = static function () use ( $er_reason ) {
	$GLOBALS['meta_fails_key'] = $er_reason;
};
$er_left_answer               = wpcpm_test_erase( $er_left, 0 );
$GLOBALS['insert_fails_type'] = '';
$GLOBALS['meta_fails_key']    = '';
$er_left_after                = $GLOBALS['pmeta'][ $er_left ];
unset( $er_left_before[ $er_reason ], $er_left_after[ $er_reason ] );
ck( 'the log refusing the row and the database the put-back of the reason: the refusal names the fields its put-back left, the reason as the erase wrote it, with the same sentence, and every other field is back', array( said( $er_left_answer ), $er_left_answer instanceof WP_Error ? $er_left_answer->get_error_data() : null, get_post_meta( $er_left, $er_reason, true ), $er_left_after == $er_left_before, $lock_row() ), array( $write_refused, array( 'changes' => array( 'reason' => array( 'from' => 'Źdźbło moved away.', 'to' => '' ) ) ), '', true, array() ) );

// A write the database refuses part way, the address, the last the erase writes, and then the put-back of the reason:
// the refusal names the reason the same way, and every other field written goes back.
$er_part = WPCPM_Enrollments::insert( $er_fields( 'enrERASE000000006', 88 ) );
$er_part = is_int( $er_part ) ? $er_part : 0;
$er_part_before            = $GLOBALS['pmeta'][ $er_part ];
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::FIELDS['email'];
$GLOBALS['refuse_call']    = array( 'update_post_meta', $er_reason, 2 );
$er_part_answer            = wpcpm_test_erase( $er_part, 0 );
$er_part_met               = null === $GLOBALS['refuse_call'];
$GLOBALS['meta_fails_key'] = '';
$GLOBALS['refuse_call']    = null;
$er_part_after             = $GLOBALS['pmeta'][ $er_part ];
unset( $er_part_before[ $er_reason ], $er_part_after[ $er_reason ] );
ck( 'the address\'s write refused and then the put-back of the reason: the refusal names the fields its put-back left, the reason as the erase wrote it, with the same sentence, and every other field is back', array( $er_part_met, said( $er_part_answer ), $er_part_answer instanceof WP_Error ? $er_part_answer->get_error_data() : null, get_post_meta( $er_part, $er_reason, true ), get_post_meta( $er_part, WPCPM_Enrollments::FIELDS['email'], true ), $er_part_after == $er_part_before, $lock_row() ), array( true, $write_refused, array( 'changes' => array( 'reason' => array( 'from' => 'Źdźbło moved away.', 'to' => '' ) ) ), '', 'zdzblo@example.org', true, array() ) );

// An enrollment whose only personal value left is the sealed code: the code goes, the row is written, the answer
// names the graduation, and no action fires, since no blanked field is announced and the code never is.
$er_code = WPCPM_Enrollments::insert(
	array(
		'user_id'    => 86,
		'key'        => 'enrERASE000000004',
		'state'      => 'graduated',
		'name'       => 'Erased',
		'graduation' => array( 'date' => '2026-06-30', 'code_date' => '2026-06-29', 'code' => 'sealed-v1:code-only' ),
	)
);
$er_code            = is_int( $er_code ) ? $er_code : 0;
$GLOBALS['actions'] = array();
$er_code_answer     = wpcpm_test_erase( $er_code, 5 );
ck( 'the sealed code alone: answers array( \'graduation\' ), the code gone, one row, no action', array( $er_code_answer, WPCPM_Enrollments::get( $er_code )['graduation'] ?? null, count( enrollment_history( 'enrERASE000000004' ) ), $GLOBALS['actions'] ), array( array( 'graduation' ), array( 'date' => '2026-06-30', 'code_date' => '2026-06-29' ), 1, array() ) );
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'nothing personal left: answers array(), no write, no row, no action', array( wpcpm_test_erase( $er_code, 5 ), wpcpm_test_writes(), count( enrollment_history( 'enrERASE000000004' ) ), $GLOBALS['actions'] ), array( array(), $nothing, 1, array() ) );
ck( 'no action fired by any erase holds a sealed code in its arguments', false !== strpos( json_encode( $GLOBALS['erase_actions'] ?? array() ), 'sealed-v1' ), false );

echo "\n=== The mentor's sentence: keys stored, names drawn (release 2) ===\n";

$ms_id  = WPCPM_Enrollments::insert( enrollment_fields( 'enrMENTOR00000001', 84, 'enrolled', array( 'mentor' => 'mntSITE00000000B1', 'airtable' => array() ) ) );
WPCPM_Enrollments::patch( is_int( $ms_id ) ? $ms_id : 0, array( 'mentor' => 'recMNTA000000000A' ), 3, 'manager' );
++$patch_fires;
$ms_row = enrollment_history( 'enrMENTOR00000001' )[0] ?? array( 'message' => 'no row', 'data' => array() );
ck( 'a patch of the mentor stores the keys in its message and its data', array( $ms_row['message'], $ms_row['data'] ), array( 'Mentor changed from mntSITE00000000B1 to recMNTA000000000A.', array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'recMNTA000000000A' ) ) ) );
ck( 'history_sentence() of that row, both records present, names them', sentence_of( $ms_row ), 'Mentor changed from Mentor B to Mentor A.' );
$ms_a = WPCPM_Mentor_Records::find_by_key( 'recMNTA000000000A', true );
$GLOBALS['pmeta'][ $ms_a ]['_wpcpm_mrec_key'] = array( 'recMNTZ000000000Z' );
ck( 'with record A absent, its key is printed as the key', sentence_of( $ms_row ), 'Mentor changed from Mentor B to recMNTA000000000A.' );
$GLOBALS['pmeta'][ $ms_a ]['_wpcpm_mrec_key'] = array( 'recMNTA000000000A' );
ck( 'any other row answers its stored message', array( sentence_of( array( 'kind' => 'enrollment_changed', 'message' => 'Start date changed.', 'data' => array( 'start' => array( 'from' => '', 'to' => '2026-10-01' ) ) ) ), sentence_of( array( 'kind' => 'enrollment_filled', 'message' => 'Filled from Airtable.', 'data' => array( 'fields' => array( 'mentor' ) ) ) ) ), array( 'Start date changed.', 'Filled from Airtable.' ) );
ck(
	'no stored row\'s message holds a mentor\'s name',
	array_values(
		array_filter(
			array_map( static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type ? $p->post_content : ''; }, $GLOBALS['posts'] ),
			static function ( $message ) { return 1 === preg_match( '/Mentor [ABC]\b/', $message ); }
		)
	),
	array()
);

echo "\n=== One current enrollment a person, held by an account, by an address or both (release 2) ===\n";

/** The store's test of a person seen both ways, or -1 while it is not there, so a suite without it fails line by line. */
function current_either( $user_id, $email = '', $except = 0 ) {
	return method_exists( 'WPCPM_Enrollments', 'current_of_person' ) ? WPCPM_Enrollments::current_of_person( $user_id, $email, $except ) : -1;
}

$bw_n    = 0;
$bw_make = static function ( $user_id, $email, $state = 'enrolled' ) use ( &$bw_n ) {
	++$bw_n;
	$id = WPCPM_Enrollments::insert( enrollment_fields( sprintf( 'enrBOTHWAYS%06d', $bw_n ), $user_id, $state, array( 'email' => $email, 'closed_from' => WPCPM_Enrollment_States::is_current( $state ) ? '' : 'enrolled', 'airtable' => array() ) ) );
	return is_int( $id ) ? $id : said( $id );
};
// An insert tried: 'taken', or its refusal with how many posts and writes it left.
$bw_try = static function ( $user_id, $email, $state = 'enrolled' ) use ( $bw_make ) {
	$posts            = count( $GLOBALS['posts'] );
	$GLOBALS['calls'] = array();
	$answer           = $bw_make( $user_id, $email, $state );
	return is_int( $answer ) ? 'taken' : array( $answer, count( $GLOBALS['posts'] ) - $posts, wpcpm_test_writes() );
};
$bw_refused = array( $current_refused, 0, $nothing );
// A blocker closed by hand, as a move would leave it, so a case can be asked again with the other enrollment closed.
$bw_close = static function ( $post_id ) {
	$GLOBALS['pmeta'][ $post_id ]['_wpcpm_enr_state']       = array( 'dropped_out' );
	$GLOBALS['pmeta'][ $post_id ]['_wpcpm_enr_closed_from'] = array( 'enrolled' );
	unset( $GLOBALS['pmeta'][ $post_id ]['_wpcpm_enr_current'] );
};
$bw_open = static function ( $post_id ) {
	$GLOBALS['pmeta'][ $post_id ]['_wpcpm_enr_state']   = array( 'enrolled' );
	$GLOBALS['pmeta'][ $post_id ]['_wpcpm_enr_current'] = array( '1' );
	unset( $GLOBALS['pmeta'][ $post_id ]['_wpcpm_enr_closed_from'] );
};
$bw_give = static function ( $post_id, $user_id ) {
	return said( WPCPM_Enrollments::assign_account( $post_id, $user_id, 5, 'manager' ) );
};
$bw_reopen = static function ( $post_id ) {
	return said( WPCPM_Enrollment_States::move( get_post_meta( $post_id, '_wpcpm_enr_key', true ), 'enrolled', array( 'actor' => 5, 'ground' => 'manager' ) ) );
};
$moved_fires = 0;
$bw_off      = array();

// An enrollment held by an address, given to the account at that address: a second insert for the address is
// refused, though the address alone no longer finds the first.
wpcpm_test_user( 301, 'ola.brzoza@example.org' );
$bw_given = $bw_make( 0, 'ola.brzoza@example.org' );
ck( 'an enrollment at Enrolled held by an address is given to the account at that address', $bw_give( $bw_given, 301 ), true );
++$patch_fires;
$bw_off['the address given to its account'] = array( WPCPM_Enrollments::current_of( 0, 'ola.brzoza@example.org' ), WPCPM_Enrollments::by_email( 'ola.brzoza@example.org' ), WPCPM_Enrollments::by_person( 301 ), WPCPM_Enrollments::current_of( 301 ) );
ck( 'a second insert() at Enrolled for the address: wpcpm_enr_current, nothing written', $bw_try( 0, 'ola.brzoza@example.org' ), $bw_refused );
ck( 'and one for the account itself, as before', $bw_try( 301, 'ola.brzoza@example.org' ), $bw_refused );
$bw_close( $bw_given );
ck( 'with the given one closed: taken', $bw_try( 0, 'ola.brzoza@example.org' ), 'taken' );

// The account's own address changed since: the stored address still finds the enrollment.
wpcpm_test_user( 302, 'ewa.jodla@example.org' );
$bw_moved_away = $bw_make( 0, 'ewa.jodla@example.org' );
$bw_give( $bw_moved_away, 302 );
++$patch_fires;
$GLOBALS['users'][302]->user_email = 'ewa.inna@example.org';
$bw_off['the account\'s address changed'] = array( WPCPM_Enrollments::current_of( 0, 'ewa.jodla@example.org' ), WPCPM_Enrollments::by_email( 'ewa.jodla@example.org' ), WPCPM_Enrollments::by_person( 302 ) );
ck( 'the account\'s own address changed since: the address the enrollment is stored at still refuses a second (wpcpm_enr_current)', $bw_try( 0, 'ewa.jodla@example.org' ), $bw_refused );
$bw_close( $bw_moved_away );
ck( 'with that one closed: taken', $bw_try( 0, 'ewa.jodla@example.org' ), 'taken' );

// The stored address changed since: the account whose own address is asked finds it.
wpcpm_test_user( 303, 'iga.sosna@example.org' );
$bw_restored = $bw_make( 0, 'iga.sosna@example.org' );
$bw_give( $bw_restored, 303 );
++$patch_fires;
WPCPM_Enrollments::patch( $bw_restored, array( 'email' => 'iga.inna@example.org' ), 5, 'manager' );
++$patch_fires;
$bw_off['the stored address changed'] = array( WPCPM_Enrollments::current_of( 0, 'iga.sosna@example.org' ), WPCPM_Enrollments::by_email( 'iga.sosna@example.org' ), WPCPM_Enrollments::by_person( 303 ) );
ck( 'the stored address changed since: the account whose own address is asked refuses a second (wpcpm_enr_current)', $bw_try( 0, 'iga.sosna@example.org' ), $bw_refused );
$bw_close( $bw_restored );
ck( 'with that one closed: taken', $bw_try( 0, 'iga.sosna@example.org' ), 'taken' );

// An account asked for: its own address's enrollment held with no account counts too.
wpcpm_test_user( 304, 'ula.wierzba@example.org' );
$bw_own   = $bw_make( 0, 'ula.wierzba@example.org' );
$bw_other = $bw_make( 0, 'ula.inna@example.org' );
$bw_off['an account whose address holds one'] = array( WPCPM_Enrollments::current_of( 304 ), WPCPM_Enrollments::by_person( 304 ), WPCPM_Enrollments::current_of( 0, 'ula.wierzba@example.org' ), WPCPM_Enrollments::by_email( 'ula.wierzba@example.org' ) );
ck( 'an insert for an account whose own address holds a current enrollment with no account: wpcpm_enr_current, nothing written', $bw_try( 304, 'ula.zupelnie.inna@example.org' ), $bw_refused );
$GLOBALS['calls'] = array();
ck( 'assign_account() to that account of another current enrollment: wpcpm_enr_current, nothing written', array( $bw_give( $bw_other, 304 ), get_post( $bw_other )->post_author, wpcpm_test_writes() ), array( $current_refused, '0', $nothing ) );
$bw_close( $bw_own );
ck( 'with the address\'s one closed: the other is given', array( $bw_give( $bw_other, 304 ), get_post( $bw_other )->post_author ), array( true, '304' ) );
++$patch_fires;
wpcpm_test_user( 305, 'ula.sad@example.org' );
$bw_self = $bw_make( 0, 'ula.sad@example.org' );
ck( 'assign_account() of that same enrollment to the account at its address: taken, the enrollment never counted against itself', array( $bw_give( $bw_self, 305 ), get_post( $bw_self )->post_author ), array( true, '305' ) );
++$patch_fires;

// A Reopen of a closed enrollment.
wpcpm_test_user( 306, 'ala.grab@example.org' );
$bw_held   = $bw_make( 306, 'ala.grab@example.org' );
$bw_closed = $bw_make( 0, 'ala.grab@example.org', 'dropped_out' );
$bw_off['a Reopen by the address'] = array( WPCPM_Enrollments::current_of( 0, 'ala.grab@example.org' ), WPCPM_Enrollments::by_email( 'ala.grab@example.org' ), WPCPM_Enrollments::current_of( 306 ) );
ck( 'a Reopen of a closed enrollment held by an address while the account at that address holds a current one: wpcpm_move_reopen, still closed', array( $bw_reopen( $bw_closed ), get_post_meta( $bw_closed, '_wpcpm_enr_state', true ) ), array( array( 'wpcpm_move_reopen', 'This student already has a current enrollment. Close it first, or change its track.' ), 'dropped_out' ) );
$bw_close( $bw_held );
ck( 'with the account\'s one closed: reopened', array( $bw_reopen( $bw_closed ), get_post_meta( $bw_closed, '_wpcpm_enr_state', true ) ), array( true, 'enrolled' ) );
++$moved_fires;
wpcpm_test_user( 307, 'ela.klon@example.org' );
$bw_by_address = $bw_make( 0, 'ela.klon@example.org' );
$bw_account_closed = $bw_make( 307, 'ela.klon@example.org', 'dropped_out' );
ck( 'a Reopen of a closed enrollment of an account whose own address holds a current one with no account: wpcpm_move_reopen', $bw_reopen( $bw_account_closed ), array( 'wpcpm_move_reopen', 'This student already has a current enrollment. Close it first, or change its track.' ) );
$bw_close( $bw_by_address );
ck( 'with the address\'s one closed: reopened', $bw_reopen( $bw_account_closed ), true );
++$moved_fires;

// A change of the stored address.
wpcpm_test_user( 308, 'ida.lipa@example.org' );
$bw_lipa  = $bw_make( 308, 'ida.konto308@example.org' );
$bw_stara = $bw_make( 0, 'ida.stara@example.org' );
$bw_off['a changed address'] = array( WPCPM_Enrollments::current_of( 0, 'ida.lipa@example.org' ), WPCPM_Enrollments::by_email( 'ida.lipa@example.org' ), WPCPM_Enrollments::current_of( 308 ) );
$GLOBALS['calls'] = array();
ck( 'a change of the stored address to one whose account holds a current enrollment: wpcpm_enr_current, nothing written', array( said( WPCPM_Enrollments::patch( $bw_stara, array( 'email' => 'ida.lipa@example.org' ), 5, 'manager' ) ), get_post_meta( $bw_stara, '_wpcpm_enr_email', true ), wpcpm_test_writes() ), array( $current_refused, 'ida.stara@example.org', $nothing ) );
$bw_close( $bw_lipa );
ck( 'with the account\'s one closed: changed', array( said( WPCPM_Enrollments::patch( $bw_stara, array( 'email' => 'ida.lipa@example.org' ), 5, 'manager' ) ), get_post_meta( $bw_stara, '_wpcpm_enr_email', true ) ), array( array( 'email' => array( 'from' => 'ida.stara@example.org', 'to' => 'ida.lipa@example.org' ) ), 'ida.lipa@example.org' ) );
++$patch_fires;
$bw_kept  = $bw_make( 309, 'ida.buk@example.org' );
$bw_moves = $bw_make( 0, 'ida.dab@example.org' );
ck( 'and to one an account\'s current enrollment is stored at: wpcpm_enr_current', said( WPCPM_Enrollments::patch( $bw_moves, array( 'email' => 'ida.buk@example.org' ), 5, 'manager' ) ), $current_refused );

// Only the address held exactly counts: the database finds an address in another letter case, with an accent or
// with a trailing space, and the store does not take it.
$bw_stored = array(
	'another letter case' => array( 'Nela.Case@example.org', 'nela.case@example.org' ),
	'an accent'           => array( 'nelá.accent@example.org', 'nela.accent@example.org' ),
	'a trailing space'    => array( 'nela.space@example.org ', 'nela.space@example.org' ),
);
$bw_loose = array();
foreach ( $bw_stored as $bw_why => $bw_pair ) {
	$bw_id = $bw_make( 310, 'konto.310@example.org', 'graduated' );
	$GLOBALS['pmeta'][ $bw_id ]['_wpcpm_enr_email'] = array( $bw_pair[0] );
	$bw_open( $bw_id );
	$bw_off[ 'stored at ' . $bw_why ]   = array( WPCPM_Enrollments::current_of( 0, $bw_pair[1] ), WPCPM_Enrollments::by_email( $bw_pair[1] ) );
	$bw_loose[ 'stored at ' . $bw_why ] = array( current_either( 0, $bw_pair[1] ), $bw_try( 0, $bw_pair[1] ) );
	$bw_close( $bw_id );
}
wpcpm_test_user( 311, 'pola.accent@exámple.test' );
wpcpm_test_user( 312, 'pola.space@example.org ' );
$bw_make( 311, 'konto.311@example.org' );
$bw_make( 312, 'konto.312@example.org' );
$bw_loose['an account\'s address with an accent']   = array( current_either( 0, 'pola.accent@example.org' ), $bw_try( 0, 'pola.accent@example.org' ) );
$bw_loose['an account\'s address with a trailing space'] = array( current_either( 0, 'pola.space@example.org' ), $bw_try( 0, 'pola.space@example.org' ) );
ck( 'a stored address or an account\'s address that the database would match loosely is not the address asked: each insert is taken', $bw_loose, array_fill_keys( array_keys( $bw_loose ), array( 0, 'taken' ) ) );
wpcpm_test_user( 313, 'Pola.Wielka@Example.org' );
$bw_upper = $bw_make( 313, 'konto.313@example.org' );
ck( 'an account\'s own address is compared in lower case: the account at Pola.Wielka@Example.org is the person of pola.wielka@example.org', array( current_either( 0, 'pola.wielka@example.org' ) === $bw_upper, $bw_try( 0, 'pola.wielka@example.org' ) ), array( true, $bw_refused ) );

// The fill copies Airtable while the setting is off, and is not judged by the wider test: what it refuses decides
// what the switch compares.
wpcpm_test_user( 314, 'fil.dab@example.org' );
$bw_fill_account = $bw_make( 314, 'fil.dab@example.org' );
ck( 'fill() of a current enrollment held by an address whose account holds a current one is taken, as before', is_array( fill_of( filled_fields( 'recFILLBW00000001', 0, 'enrolled', array( 'email' => 'fil.dab@example.org', 'airtable' => array() ) ), 'hash-bw-1' ) ), true );
$bw_fill_stored = $bw_make( 315, 'fil.buk@example.org' );
ck( 'and of one at an address an account\'s current enrollment is stored at, as before', is_array( fill_of( filled_fields( 'recFILLBW00000002', 0, 'enrolled', array( 'email' => 'fil.buk@example.org', 'airtable' => array() ) ), 'hash-bw-2' ) ), true );
wpcpm_test_user( 316, 'fil.jesion@example.org' );
fill_of( filled_fields( 'recFILLBW00000003', 0, 'enrolled', array( 'email' => 'fil.jesion@example.org', 'airtable' => array() ) ), 'hash-bw-3' );
ck( 'and of a current one for an account whose own address holds a current one with no account, as before', is_array( fill_of( filled_fields( 'recFILLBW00000004', 316, 'enrolled', array( 'email' => 'fil.jesion@example.org', 'airtable' => array() ) ), 'hash-bw-4' ) ), true );
$bw_off['the fill\'s three'] = array( WPCPM_Enrollments::current_of( 0, 'fil.dab@example.org' ) > 0, WPCPM_Enrollments::current_of( 314 ) === $bw_fill_account, WPCPM_Enrollments::current_of( 0, 'fil.buk@example.org' ) > 0, WPCPM_Enrollments::current_of( 315 ) === $bw_fill_stored, WPCPM_Enrollments::current_of( 316 ) > 0 );

// Off: the three readers every other class asks are unchanged, case by case.
ck(
	'current_of(), by_email() and by_person() answer as before in every case above',
	$bw_off,
	array(
		'the address given to its account'   => array( 0, array(), array( $bw_given ), $bw_given ),
		'the account\'s address changed'     => array( 0, array(), array( $bw_moved_away ) ),
		'the stored address changed'         => array( 0, array(), array( $bw_restored ) ),
		'an account whose address holds one' => array( 0, array(), $bw_own, array( $bw_own ) ),
		'a Reopen by the address'            => array( 0, array( $bw_closed ), $bw_held ),
		'a changed address'                  => array( 0, array(), $bw_lipa ),
		'stored at another letter case'      => array( 0, array() ),
		'stored at an accent'                => array( 0, array() ),
		'stored at a trailing space'         => array( 0, array() ),
		'the fill\'s three'                  => array( true, true, true, true, true ),
	)
);
ck( 'the test seen both ways answers 0 for a person with neither an account nor an address, and for no account\'s ID', array( current_either( 0, '' ), current_either( 0 ), current_either( -1, 'ola.brzoza@example.org' ), current_either( '30x' ) ), array( 0, 0, 0, 0 ) );
ck( 'and passes over the enrollment it is told to', array( current_either( 304 ) === $bw_other, current_either( 304, '', $bw_other ) ), array( true, 0 ) );
ck( 'no lock is left', $lock_row(), array() );

// An enrollment held by an account is also known by its own stored address.
$reopen_refused = array( 'wpcpm_move_reopen', 'This student already has a current enrollment. Close it first, or change its track.' );
wpcpm_test_user( 320, 'kto.teraz@example.org' );
$sa_left  = $bw_make( 320, 'kto.dawniej@example.org' );
$bw_close( $sa_left );
$sa_other = $bw_make( 0, 'kto.dawniej@example.org' );
ck( 'an account\'s closed enrollment stored at an address the account has since left: another person\'s enrollment is made for that address', is_int( $sa_other ), true );
ck( 'the Reopen of the first, the address holding a current enrollment with no account: wpcpm_move_reopen, still closed', array( $bw_reopen( $sa_left ), get_post_meta( $sa_left, '_wpcpm_enr_state', true ) ), array( $reopen_refused, 'dropped_out' ) );
$bw_close( $sa_other );
ck( 'with the other one closed: reopened', $bw_reopen( $sa_left ), true );
++$moved_fires;

$sa_beside = $bw_make( 0, 'kto.obok@example.org' );
ck( 'insert() for an account with an address beside it that holds a current enrollment with no account: wpcpm_enr_current, nothing written', $bw_try( 321, 'kto.obok@example.org' ), $bw_refused );
$bw_close( $sa_beside );
ck( 'with that one closed: taken', $bw_try( 321, 'kto.obok@example.org' ), 'taken' );

$sa_held = $bw_make( 322, 'kto.stary@example.org' );
$sa_busy = $bw_make( 0, 'kto.zajety@example.org' );
$GLOBALS['calls'] = array();
ck( 'a change of an account-held enrollment\'s stored address to one that holds a current enrollment: wpcpm_enr_current, nothing written', array( said( WPCPM_Enrollments::patch( $sa_held, array( 'email' => 'kto.zajety@example.org' ), 5, 'manager' ) ), get_post_meta( $sa_held, '_wpcpm_enr_email', true ), wpcpm_test_writes() ), array( $current_refused, 'kto.stary@example.org', $nothing ) );
$sa_token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, 'kto.wolny@example.org' ), 30 );
$GLOBALS['calls'] = array();
ck( 'the new address\'s lock held: wpcpm_person_locked, nothing written', array( said( WPCPM_Enrollments::patch( $sa_held, array( 'email' => 'kto.wolny@example.org' ), 5, 'manager' ) ), get_post_meta( $sa_held, '_wpcpm_enr_email', true ), wpcpm_test_writes() ), array( $locked, 'kto.stary@example.org', $nothing ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, 'kto.wolny@example.org' ), $sa_token );
$bw_close( $sa_busy );
ck( 'with the other one closed: changed', said( WPCPM_Enrollments::patch( $sa_held, array( 'email' => 'kto.zajety@example.org' ), 5, 'manager' ) ), array( 'email' => array( 'from' => 'kto.stary@example.org', 'to' => 'kto.zajety@example.org' ) ) );
++$patch_fires;
ck( 'an account-held enrollment\'s address may still be emptied', said( WPCPM_Enrollments::patch( $sa_held, array( 'email' => '' ), 5, 'manager' ) ), array( 'email' => array( 'from' => 'kto.zajety@example.org', 'to' => '' ) ) );
++$patch_fires;

wpcpm_test_user( 323, 'kto.sam@example.org' );
$sa_self = $bw_make( 323, 'kto.sam@example.org' );
$bw_close( $sa_self );
$GLOBALS['queries'] = array();
ck( 'an enrollment stored at its account\'s own address: its Reopen is taken, never counted against itself', $bw_reopen( $sa_self ), true );
++$moved_fires;
ck( 'and that address is asked once', count( array_filter( $GLOBALS['queries'], static function ( $q ) { return 'kto.sam@example.org' === ( $q['meta_value'] ?? '' ) && array( 0 ) === ( $q['author__in'] ?? null ); } ) ), 1 );

// Two requests at once: the give of an enrollment to an account, played inside an insert for the account's own address.
wpcpm_test_user( 324, 'kto.wyscig@example.org' );
$sa_race_give            = $bw_make( 0, 'kto.inny324@example.org' );
$sa_race_answer          = null;
$GLOBALS['on_audit_insert'] = static function () use ( $sa_race_give, &$sa_race_answer ) {
	$sa_race_answer = said( WPCPM_Enrollments::assign_account( $sa_race_give, 324, 5, 'manager' ) );
};
$sa_race_insert             = $bw_make( 0, 'kto.wyscig@example.org' );
$GLOBALS['on_audit_insert'] = null;
ck( 'an insert for the account\'s own address and a give to that account at the same moment: the insert taken, the give refused wpcpm_person_locked, one current enrollment', array( is_int( $sa_race_insert ), $sa_race_answer, get_post( $sa_race_give )->post_author ), array( true, $locked, '0' ) );
ck( 'and both locks are let go', $lock_row(), array() );

// An insert for an account with an address beside it, and an insert for that address alone at the same moment.
$sa_race_alone              = null;
$GLOBALS['on_audit_insert'] = static function () use ( &$sa_race_alone ) {
	$sa_race_alone = said( WPCPM_Enrollments::insert( enrollment_fields( 'enrRACEALONE00001', 0, 'enrolled', array( 'email' => 'kto.obok325@example.org', 'airtable' => array() ) ) ) );
};
$sa_race_beside             = $bw_make( 325, 'kto.obok325@example.org' );
$GLOBALS['on_audit_insert'] = null;
ck( 'an insert for an account with an address beside it and an insert for that address alone at the same moment: the first taken, the second refused wpcpm_person_locked, no lock left', array( is_int( $sa_race_beside ), $sa_race_alone, WPCPM_Enrollments::find_by_key( 'enrRACEALONE00001', true ), $lock_row() ), array( true, $locked, 0, array() ) );

// A change of a current enrollment's address to an account's own address, and a give to that account at the same moment.
wpcpm_test_user( 326, 'kto.cel326@example.org' );
$sa_moving                  = $bw_make( 327, 'kto.skad327@example.org' );
$sa_to_give                 = $bw_make( 0, 'kto.inny326@example.org' );
$sa_race_give2              = null;
$GLOBALS['on_audit_insert'] = static function () use ( $sa_to_give, &$sa_race_give2 ) {
	$sa_race_give2 = said( WPCPM_Enrollments::assign_account( $sa_to_give, 326, 5, 'manager' ) );
};
$sa_race_patch              = said( WPCPM_Enrollments::patch( $sa_moving, array( 'email' => 'kto.cel326@example.org' ), 5, 'manager' ) );
$GLOBALS['on_audit_insert'] = null;
ck( 'a change of a current enrollment\'s address to an account\'s own address and a give to that account at the same moment: the change made, the give refused wpcpm_person_locked, no lock left', array( $sa_race_patch, $sa_race_give2, get_post( $sa_to_give )->post_author, $lock_row() ), array( array( 'email' => array( 'from' => 'kto.skad327@example.org', 'to' => 'kto.cel326@example.org' ) ), $locked, '0', array() ) );
++$patch_fires;

// Data the fill wrote before the switch: an address holds another account's current enrollment beside its own. Built
// by hand as the fill leaves it: the address's own written closed, then set current, as the fill writes a state.
wpcpm_test_user( 341, 'kto.adres341@example.org' );
$sa_other_account = $bw_make( 340, 'kto.adres341@example.org' );
$sa_address_own   = $bw_make( 0, 'kto.adres341@example.org', 'dropped_out' );
$bw_open( $sa_address_own );
$GLOBALS['calls'] = array();
ck( 'the give of the address\'s own enrollment to the account at that address, while another account\'s current enrollment is stored at it: wpcpm_enr_current, nothing written', array( $bw_give( $sa_address_own, 341 ), get_post( $sa_address_own )->post_author, wpcpm_test_writes() ), array( $current_refused, '0', $nothing ) );
ck( 'no lock is left', $lock_row(), array() );

// Three edges of the address stored under an account.
$sa_half = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => 'enrHALFADDRESS001', 'post_author' => 330 ) );
$GLOBALS['pmeta'][ $sa_half ] = array( '_wpcpm_enr_email' => array( 'kraj.pol@example.org' ), '_wpcpm_enr_state' => array( 'enrolled' ), '_wpcpm_enr_current' => array( '1' ) );
ck( 'a half-written post stored at the address does not count', current_either( 0, 'kraj.pol@example.org' ), 0 );
$sa_removed = $bw_make( 331, 'kraj.usun@example.org' );
$GLOBALS['posts'][ $sa_removed ]->post_status = 'wpcpm_removed';
ck( 'a removed enrollment stored under an account does not count', current_either( 0, 'kraj.usun@example.org' ), 0 );
wpcpm_test_user( 332, 'Kraj.Duzy@Example.org' );
$sa_mixed = $bw_make( 0, 'kraj.duzy@example.org' );
ck( 'an account whose own address is written in mixed case finds the enrollment its address holds with no account', current_either( 332 ) === $sa_mixed, true );

echo "\n=== clear_access(): the accessibility needs deleted, for the retention (release 2) ===\n";

/** clear_access(), or a refusal that names its absence. */
function clear_of( $post_id, $actor = 0 ) {
	return method_exists( 'WPCPM_Enrollments', 'clear_access' ) ? WPCPM_Enrollments::clear_access( $post_id, $actor ) : new WP_Error( 'no_clear', 'clear_access() is not there' );
}

$ca_make = static function ( $key, $email ) {
	$id = WPCPM_Enrollments::insert( enrollment_fields( $key, 0, 'dropped_out', array( 'email' => $email, 'closed_from' => 'enrolled', 'reason' => 'Moved away', 'access' => 'Rampă de acces', 'airtable' => array() ) ) );
	return is_int( $id ) ? $id : 0;
};
$ca_row = static function ( $key ) {
	return array_map( 'made_row', enrollment_history( $key ) );
};
$ca_id              = $ca_make( 'enrSITE0000000001', 'rampa.jeden@example.org' );
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'an enrollment holding "Rampă de acces", actor 0: true, the meta row gone, no action, no lock left', array( said( clear_of( $ca_id, 0 ) ), isset( $GLOBALS['pmeta'][ $ca_id ]['_wpcpm_enr_access'] ), $GLOBALS['actions'], $lock_row() ), array( true, false, array(), array() ) );
ck( 'one history row: enrollment_changed, actor 0, system, data access changed with no value, "The accessibility needs were deleted."', $ca_row( 'enrSITE0000000001' ), array( array( 'enrollment_changed', 'enrSITE0000000001', 0, 'system', 'live', 'The accessibility needs were deleted.', array( 'access' => array( 'changed' => true ) ) ) ) );
ck( 'and the row holds nothing of the needs', false !== strpos( json_encode( enrollment_history( 'enrSITE0000000001' ), JSON_UNESCAPED_UNICODE ), 'Rampă' ), false );
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'a second call: false, no write, no row, no action', array( said( clear_of( $ca_id, 0 ) ), wpcpm_test_writes(), count( enrollment_history( 'enrSITE0000000001' ) ), $GLOBALS['actions'] ), array( false, $nothing, 1, array() ) );

$ca_removed = $ca_make( 'enrSITE0000000002', 'rampa.dwa@example.org' );
$GLOBALS['posts'][ $ca_removed ]->post_status = 'wpcpm_removed';
ck( 'a removed enrollment is cleared the same way, an Administrator\'s on the manager ground', array( said( clear_of( $ca_removed, 7 ) ), isset( $GLOBALS['pmeta'][ $ca_removed ]['_wpcpm_enr_access'] ), $ca_row( 'enrSITE0000000002' ) ), array( true, false, array( array( 'enrollment_changed', 'enrSITE0000000002', 7, 'manager', 'live', 'The accessibility needs were deleted.', array( 'access' => array( 'changed' => true ) ) ) ) ) );

$ca_locked = $ca_make( 'enrSITE0000000003', 'rampa.trzy@example.org' );
$ca_token  = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, 'rampa.trzy@example.org' ), 30 );
ck( 'the person\'s lock held: wpcpm_person_locked, the needs kept, no row', array( said( clear_of( $ca_locked, 0 ) ), get_post_meta( $ca_locked, '_wpcpm_enr_access', false ), count( enrollment_history( 'enrSITE0000000003' ) ) ), array( $locked, array( 'Rampă de acces' ), 0 ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, 'rampa.trzy@example.org' ), $ca_token );

$GLOBALS['actions']           = array();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$ca_refused                   = clear_of( $ca_locked, 0 );
$GLOBALS['insert_fails_type'] = '';
ck( 'the history refusing its row: wpcpm_enr_write, the needs back byte for byte, no row, no action, no lock left', array( said( $ca_refused ), get_post_meta( $ca_locked, '_wpcpm_enr_access', false ), count( enrollment_history( 'enrSITE0000000003' ) ), $GLOBALS['actions'], $lock_row() ), array( $write_refused, array( 'Rampă de acces' ), 0, array(), array() ) );

$GLOBALS['meta_fails_key'] = '_wpcpm_enr_access';
$ca_delete_refused         = clear_of( $ca_locked, 0 );
$GLOBALS['meta_fails_key'] = '';
ck( 'the database refusing the delete: wpcpm_enr_write, the needs kept, no row', array( said( $ca_delete_refused ), get_post_meta( $ca_locked, '_wpcpm_enr_access', false ), count( enrollment_history( 'enrSITE0000000003' ) ) ), array( $write_refused, array( 'Rampă de acces' ), 0 ) );
ck( 'and neither refusal of clear_access() carries data: only a writer that wrote a field before its refusal names what stayed', array( $ca_refused instanceof WP_Error ? $ca_refused->get_error_data() : 'no refusal', $ca_delete_refused instanceof WP_Error ? $ca_delete_refused->get_error_data() : 'no refusal' ), array( '', '' ) );

$ca_statements = count( $GLOBALS['wpdb']->statements );
$GLOBALS['calls'] = array();
ck( 'actor -1: wpcpm_move_ground, before anything, no lock taken', array( said( clear_of( $ca_locked, -1 ) ), count( $GLOBALS['wpdb']->statements ) - $ca_statements, wpcpm_test_writes() ), array( array( 'wpcpm_move_ground', 'That change is not yours to make.' ), 0, $nothing ) );
ck( 'a post that is no enrollment: wpcpm_enr_unknown', array( said( clear_of( 0, 0 ) ), said( clear_of( $keep_post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not an enrollment' ) ), 0 ) ) ), array( array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ), array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ) ) );
unset( $GLOBALS['posts'][ $keep_post ] );
ck( 'and with nothing refused, the next call clears it', array( said( clear_of( $ca_locked, 0 ) ), count( enrollment_history( 'enrSITE0000000003' ) ) ), array( true, 1 ) );

echo "\n=== A write under the person's lock reads the enrollment afresh, and patch_entries() changes one entry of a map (release 2) ===\n";

$fr_fired_from = count( $GLOBALS['fired'] );
$fr_seal       = 'sealed-v1:SEAL-MARKER-ONE';
$fr_older      = array( 'answers' => array( 'How confident do you feel contributing' => '2' ), 'mentor' => '', 'time' => 1 );
$fr_f1         = array( 'answers' => array( 'F1 - Overall experience so far' => '5' ), 'mentor' => 'mntSITE00000000B1', 'time' => 2 );
$fr_f2         = array( 'answers' => array( 'F2 - Overall experience so far' => '4' ), 'mentor' => '', 'time' => 3 );
$fr_f3         = array( 'answers' => array( 'F3 - Overall experience so far' => '3' ), 'mentor' => '', 'time' => 4 );
$fr_erased     = array( 'wpcpm_enr_erased', 'This enrollment was erased at the person\'s request: what was erased is not written again.' );

/** patch_entries(), or a refusal that names its absence, so a suite without it fails line by line. */
function entries_of( $post_id, $field, array $set, array $unset, $actor = 7, $ground = 'manager' ) {
	return method_exists( 'WPCPM_Enrollments', 'patch_entries' ) ? WPCPM_Enrollments::patch_entries( $post_id, $field, $set, $unset, $actor, $ground ) : new WP_Error( 'no_patch_entries', 'patch_entries() is not there' );
}

/** The persons' locks taken since a count of the statements, by name, in order. */
function fr_locks_taken( $from ) {
	$taken = array();
	foreach ( array_slice( $GLOBALS['wpdb']->statements, $from ) as $statement ) {
		if ( 0 === strpos( (string) $statement, 'INSERT IGNORE' ) && preg_match( "/VALUES \('(wpcpm_person_[0-9a-f]+)'/", (string) $statement, $m ) ) {
			$taken[] = $m[1];
		}
	}
	return $taken;
}

/** A field as the table holds it, past every request's copy. */
function fr_stored( $post_id, $field ) {
	$rows = wpcpm_test_table_meta( $post_id, WPCPM_Enrollments::FIELDS[ $field ] );
	return array() === $rows ? null : $rows[0];
}

/** An enrollment for the checks below, at Enrolled: an account's, or an address's for account 0; the fields over it. */
$fr_make = static function ( $key, $user_id, array $over = array() ) use ( $fr_older ) {
	$id = WPCPM_Enrollments::insert(
		enrollment_fields(
			$key,
			$user_id,
			'enrolled',
			array_merge(
				array(
					'name'      => 'Student F',
					'email'     => strtolower( $key ) . '@example.org',
					'tutor'     => array( 'name' => 'Tutor F', 'email' => 'tutor.f@example.org' ),
					'answers'   => array( 'Main Contribution Team' => 'Polyglots' ),
					'help_desk' => 'https://example.org/help/f',
					'feedback'  => array( 'older' => $fr_older ),
					'airtable'  => array(),
				),
				$over
			)
		)
	);
	return is_int( $id ) ? $id : 0;
};

// The new writer: one entry of a map, the rest of the map as stored.
wpcpm_test_new_request( false );
$fr_id  = $fr_make( 'enrENTRIES0000001', 601, array( 'feedback' => array( 'older' => $fr_older, 'f2' => $fr_f2 ) ) );
$fr_key = 'enrENTRIES0000001';
$GLOBALS['actions'] = array();
$GLOBALS['events']  = array();
$GLOBALS['calls']   = array();
$fr_from            = count( $GLOBALS['wpdb']->statements );
$fr_answer          = entries_of( $fr_id, 'feedback', array( 'f1' => $fr_f1 ), array( 'older' ) );
$fr_want            = array( 'feedback' => array( 'from' => array( 'older' => $fr_older, 'f2' => $fr_f2 ), 'to' => array( 'f2' => $fr_f2, 'f1' => $fr_f1 ) ) );
ck( 'patch_entries() writes each entry of $set over the stored map, or adds it, whole, and takes out each key of $unset; every other key stays as stored; it answers as patch() answers',
	array( said( $fr_answer ), fr_stored( $fr_id, 'feedback' ) ),
	array( $fr_want, array( 'f2' => $fr_f2, 'f1' => $fr_f1 ) ) );
$fr_rows = enrollment_history( $fr_key );
ck( 'and writes as patch() writes the field: the one meta row, one history row saying only that the feedback changed, under the person\'s lock, and the change announced once the lock is let go',
	array( count( array_filter( $GLOBALS['calls'], static function ( $call ) use ( $fr_id ) { return in_array( $call[0], array( 'update_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) && (int) $call[1][0] === $fr_id; } ) ), array_map( 'history_row', $fr_rows ), $GLOBALS['events'], $GLOBALS['actions'], fr_locks_taken( $fr_from ) ),
	array( 1, array( array( 'enrollment_changed', $fr_key, 7, 'manager', 'live', 'Feedback changed.', array( 'feedback' => array( 'changed' => true ) ) ) ), array( 'lock insert', 'history row', 'lock delete', 'action wpcpm_enrollment_changed' ), array( array( 'wpcpm_enrollment_changed', $fr_key, $fr_want, 7 ) ), array( 'wpcpm_person_601' ) ) );
$fr_whole = array( 'answers' => array( 'F2 - Overall experience so far' => '1' ) );
ck( 'an entry is written whole: what it holds replaces the stored entry, nothing of the stored one merged in',
	array( array_keys( (array) entries_of( $fr_id, 'feedback', array( 'f2' => $fr_whole ), array() ) ), fr_stored( $fr_id, 'feedback' ) ),
	array( array( 'feedback' ), array( 'f2' => $fr_whole, 'f1' => $fr_f1 ) ) );
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
ck( 'an entry given as stored and a key not held change nothing: array(), no write, no row, no action',
	array( said( entries_of( $fr_id, 'feedback', array( 'f1' => $fr_f1 ), array( 'f4' ) ) ), wpcpm_test_writes(), count( enrollment_history( $fr_key ) ), $GLOBALS['actions'] ),
	array( array(), $nothing, 2, array() ) );
ck( 'the other maps alike: an answer set and one taken out, the rest of the answers kept',
	array( said( entries_of( $fr_id, 'answers', array( 'Personal Website URL' => 'https://example.org/f' ), array( 'Main Contribution Team' ) ) ), fr_stored( $fr_id, 'answers' ) ),
	array( array( 'answers' => array( 'from' => array( 'Main Contribution Team' => 'Polyglots' ), 'to' => array( 'Personal Website URL' => 'https://example.org/f' ) ) ), array( 'Personal Website URL' => 'https://example.org/f' ) ) );

// Refused before anything, as patch() refuses.
$fr_before          = $GLOBALS['pmeta'][ $fr_id ];
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
$fr_refusals        = array();
foreach ( array( 'nickname', 'name', 'hours', 'state', 'key', 'access', 'source', 'airtable' ) as $fr_field ) {
	$fr_refusals[ 'the field ' . $fr_field ] = said( entries_of( $fr_id, $fr_field, array( 'x' => 'y' ), array() ) );
}
$fr_refusals['a field given as a list']          = said( entries_of( $fr_id, array( 'feedback' ), array( 'x' => 'y' ), array() ) )[0];
$fr_refusals['an object in an entry']            = said( entries_of( $fr_id, 'feedback', array( 'f1' => new stdClass() ), array() ) );
$fr_refusals['an object deep in an entry']       = said( entries_of( $fr_id, 'feedback', array( 'f1' => array( 'answers' => array( new stdClass() ) ) ), array() ) );
$fr_refusals['a key both written and taken out'] = said( entries_of( $fr_id, 'feedback', array( 'f1' => $fr_f1 ), array( 'f1' ) ) );
$fr_refusals['a key to take out that is a list'] = said( entries_of( $fr_id, 'feedback', array(), array( array( 'f1' ) ) ) );
$fr_refusals['a key to take out that is null']   = said( entries_of( $fr_id, 'feedback', array(), array( null ) ) );
$fr_refusals['an actor of -1']                   = said( entries_of( $fr_id, 'feedback', array( 'f1' => $fr_f2 ), array(), -1 ) );
$fr_refusals['a ground no row can carry']        = said( entries_of( $fr_id, 'feedback', array( 'f1' => $fr_f2 ), array(), 7, 'nobody' ) );
$fr_refusals['a post that is no enrollment']     = said( entries_of( 99999, 'feedback', array( 'f1' => $fr_f2 ), array() ) );
$fr_refusals['a removed enrollment']             = said( entries_of( $r_first, 'feedback', array( 'f1' => $fr_f2 ), array() ) );
$fr_token                                        = WPCPM_Lock::take( 'wpcpm_person_601', 30 );
$fr_refusals['the person\'s lock held']          = said( entries_of( $fr_id, 'feedback', array( 'f1' => $fr_f2 ), array() ) );
WPCPM_Lock::release( 'wpcpm_person_601', $fr_token );
$fr_no_field = static function ( $field ) {
	return array( 'wpcpm_enr_field', 'The enrollment has no field ' . $field . '.' );
};
$fr_cannot   = array( 'wpcpm_enr_field', 'The enrollment\'s field feedback cannot hold that value.' );
ck( 'refused as patch() refuses: a field that is no map patch() may write, or none, as patch() refuses an unknown field; a value or a key the map cannot hold; the actor, the ground, the post, a removal and a lock held, each with its own code; nothing written',
	array( $fr_refusals, $GLOBALS['pmeta'][ $fr_id ] === $fr_before, wpcpm_test_writes(), $GLOBALS['actions'] ),
	array(
		array(
			'the field nickname'               => $fr_no_field( 'nickname' ),
			'the field name'                   => $fr_no_field( 'name' ),
			'the field hours'                  => $fr_no_field( 'hours' ),
			'the field state'                  => $fr_no_field( 'state' ),
			'the field key'                    => $fr_no_field( 'key' ),
			'the field access'                 => $fr_no_field( 'access' ),
			'the field source'                 => $fr_no_field( 'source' ),
			'the field airtable'               => $fr_no_field( 'airtable' ),
			'a field given as a list'          => 'wpcpm_enr_field',
			'an object in an entry'            => $fr_cannot,
			'an object deep in an entry'       => $fr_cannot,
			'a key both written and taken out' => $fr_cannot,
			'a key to take out that is a list' => $fr_cannot,
			'a key to take out that is null'   => $fr_cannot,
			'an actor of -1'                   => array( 'wpcpm_move_ground', 'That change is not yours to make.' ),
			'a ground no row can carry'        => array( 'wpcpm_audit_ground', 'An audit row needs the ground the action was allowed on.' ),
			'a post that is no enrollment'     => array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ),
			'a removed enrollment'             => array( 'wpcpm_enr_removed', 'This enrollment was removed.' ),
			'the person\'s lock held'          => $locked,
		),
		true,
		$nothing,
		array(),
	) );

// An erased enrollment stays erased: no write but another erasure gives a blanked field a value again.
$fe_id  = $fr_make(
	'enrERASED00000001',
	602,
	array(
		'feedback'     => array( 'f1' => $fr_f1 ),
		'tutor'        => array( 'name' => 'Tutor Q', 'email' => 'tutor.q@example.org', 'official' => array( 'office.q@example.org' ) ),
		'graduation'   => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ),
		'graduates_on' => '2027-01-15',
	)
);
$fe_key = 'enrERASED00000001';
wpcpm_test_erase( $fe_id, 5 );
$fe_before          = $GLOBALS['pmeta'][ $fe_id ];
$fe_rows            = count( enrollment_history( $fe_key ) );
$GLOBALS['actions'] = array();
$GLOBALS['calls']   = array();
$fe_refused         = array(
	'patch_entries() of a feedback form'           => said( entries_of( $fe_id, 'feedback', array( 'f1' => $fr_f1 ), array() ) ),
	'patch_entries() of a code'                    => said( entries_of( $fe_id, 'graduation', array( 'code' => $fr_seal ), array() ) ),
	'patch_entries() of the tutor\'s address'      => said( entries_of( $fe_id, 'tutor', array( 'email' => 'tutor.q@example.org' ), array() ) ),
	'patch() of the answers'                       => said( WPCPM_Enrollments::patch( $fe_id, array( 'answers' => array( 'Main Contribution Team' => 'Polyglots' ) ), 7, 'manager' ) ),
	'patch() of the name'                          => said( WPCPM_Enrollments::patch( $fe_id, array( 'name' => 'Student Q' ), 7, 'manager' ) ),
	'patch() of the address'                       => said( WPCPM_Enrollments::patch( $fe_id, array( 'email' => 'student.q@example.org' ), 7, 'manager' ) ),
	'patch() of the username'                      => said( WPCPM_Enrollments::patch( $fe_id, array( 'username' => 'student-q' ), 7, 'manager' ) ),
	'patch() of the reason'                        => said( WPCPM_Enrollments::patch( $fe_id, array( 'reason' => 'Moved away.' ), 7, 'manager' ) ),
	'patch() of the feedback'                      => said( WPCPM_Enrollments::patch( $fe_id, array( 'feedback' => array( 'f1' => $fr_f1 ) ), 7, 'manager' ) ),
	'patch() of the files'                         => said( WPCPM_Enrollments::patch( $fe_id, array( 'files' => array( 'Screenshot 1' => array( 41 ) ) ), 7, 'manager' ) ),
	'patch() of the registration'                  => said( WPCPM_Enrollments::patch( $fe_id, array( 'registration' => array( 'Languages' => array( 'English' ) ) ), 7, 'manager' ) ),
	'patch() of what the student left for'         => said( WPCPM_Enrollments::patch( $fe_id, array( 'alumni' => array( 'Next step' => 'Studies.' ) ), 7, 'manager' ) ),
	'patch() of the help desk link'                => said( WPCPM_Enrollments::patch( $fe_id, array( 'help_desk' => 'https://example.org/help/q' ), 7, 'manager' ) ),
	'patch() of a graduation holding a code'       => said( WPCPM_Enrollments::patch( $fe_id, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ) ), 7, 'manager' ) ),
	'patch() of the tutor with an address'         => said( WPCPM_Enrollments::patch( $fe_id, array( 'tutor' => array( 'name' => 'Tutor Q', 'email' => '', 'official' => array( 'office.q@example.org' ) ) ), 7, 'manager' ) ),
	'patch() of a graduation day chosen ahead'     => said( WPCPM_Enrollments::patch( $fe_id, array( 'graduates_on' => '2027-02-01' ), 7, 'manager' ) ),
	'patch() of the hours and the name together'   => said( WPCPM_Enrollments::patch( $fe_id, array( 'hours' => '30', 'name' => 'Student Q' ), 7, 'manager' ) ),
);
ck( 'after an erasure, a write that would give a blanked field a value again is refused with wpcpm_enr_erased, by patch() and patch_entries() alike, a kept field beside it not written either; nothing written, no row, no action',
	array( $fe_refused, $GLOBALS['pmeta'][ $fe_id ] === $fe_before, wpcpm_test_writes(), count( enrollment_history( $fe_key ) ) - $fe_rows, $GLOBALS['actions'] ),
	array( array_fill_keys( array_keys( $fe_refused ), $fr_erased ), true, $nothing, 0, array() ) );
ck( 'a field the erasure keeps is written as before: the hours, the mentor, the start date, the tutor\'s name, and the graduation\'s date beside its day; a blanked field given its blank changes nothing',
	array(
		array_keys( (array) WPCPM_Enrollments::patch( $fe_id, array( 'hours' => '31', 'mentor' => 'mntSITE00000000C1', 'start' => '2026-10-02' ), 7, 'manager' ) ),
		array_keys( (array) WPCPM_Enrollments::patch( $fe_id, array( 'tutor' => array( 'name' => 'Tutor R', 'email' => '', 'official' => array() ) ), 7, 'manager' ) ),
		said( entries_of( $fe_id, 'graduation', array( 'date' => '2026-12-07' ), array( 'code' ) ) ),
		said( WPCPM_Enrollments::patch( $fe_id, array( 'name' => 'Erased', 'email' => '', 'feedback' => array() ), 7, 'manager' ) ),
		fr_stored( $fe_id, 'graduation' ),
		said( wpcpm_test_erase( $fe_id, 5 ) ),
	),
	array( array( 'mentor', 'start', 'hours' ), array( 'tutor' ), array( 'graduation' => array( 'from' => array( 'date' => '', 'code_date' => '2026-06-29' ), 'to' => array( 'date' => '2026-12-07', 'code_date' => '2026-06-29' ) ) ), array(), array( 'date' => '2026-12-07', 'code_date' => '2026-06-29' ), array() ) );

// Two forms of one student saved by two requests whose reads both come before either write.
$ft_id = $fr_make( 'enrTWOFORMS000001', 603 );
wpcpm_test_new_request( true );
$ft_read = WPCPM_Enrollments::get( $ft_id );
$ft_b    = wpcpm_test_other_request(
	static function () use ( $ft_id, $fr_f2 ) {
		WPCPM_Enrollments::get( $ft_id );
		return entries_of( $ft_id, 'feedback', array( 'f2' => $fr_f2 ), array(), 603, 'student' );
	}
);
$ft_a = entries_of( $ft_id, 'feedback', array( 'f1' => $fr_f1 ), array(), 603, 'student' );
ck( 'two forms saved at once, both read before either is written: both entries stay, beside the form before them, and each save says the change from what it found under the lock',
	array( array_keys( $ft_read['feedback'] ), said( $ft_b ), said( $ft_a ), fr_stored( $ft_id, 'feedback' ) ),
	array( array( 'older' ), array( 'feedback' => array( 'from' => array( 'older' => $fr_older ), 'to' => array( 'older' => $fr_older, 'f2' => $fr_f2 ) ) ), array( 'feedback' => array( 'from' => array( 'older' => $fr_older, 'f2' => $fr_f2 ), 'to' => array( 'older' => $fr_older, 'f2' => $fr_f2, 'f1' => $fr_f1 ) ) ), array( 'older' => $fr_older, 'f2' => $fr_f2, 'f1' => $fr_f1 ) ) );

$ft2_id = $fr_make( 'enrTWOFORMS000002', 604 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $ft2_id );
wpcpm_test_other_request(
	static function () use ( $ft2_id, $fr_f2 ) {
		WPCPM_Enrollments::get( $ft2_id );
		return entries_of( $ft2_id, 'feedback', array( 'f2' => $fr_f2 ), array(), 604, 'student' );
	}
);
$ft2_fill = wpcpm_test_other_request(
	static function () use ( $ft2_id, $fr_older, $fr_f2, $fr_f3 ) {
		return WPCPM_Enrollments::fill( array( 'key' => 'enrTWOFORMS000002', 'feedback' => array( 'older' => $fr_older, 'f2' => $fr_f2, 'f3' => $fr_f3 ) ), 'hash-two-forms-2', $ft2_id );
	}
);
entries_of( $ft2_id, 'feedback', array( 'f1' => $fr_f1 ), array(), 604, 'student' );
ck( 'the same with the fill writing a third form\'s entry in between: all three entries stay, and the form before them',
	array( $ft2_fill, fr_stored( $ft2_id, 'feedback' ) ),
	array( array( 'post_id' => $ft2_id, 'written' => true, 'dropped' => 0 ), array( 'older' => $fr_older, 'f2' => $fr_f2, 'f3' => $fr_f3, 'f1' => $fr_f1 ) ) );

// An erasure between a save's read and its write.
$fx_id  = $fr_make( 'enrERASEDLATE0001', 605, array( 'feedback' => array( 'f1' => $fr_f1 ) ) );
$fx_key = 'enrERASEDLATE0001';
wpcpm_test_new_request( true );
$fx_read = WPCPM_Enrollments::get( $fx_id );
wpcpm_test_other_request(
	static function () use ( $fx_id ) {
		return wpcpm_test_erase( $fx_id, 5 );
	}
);
$fx_map  = $fx_read['feedback'];
$fx_map['f2'] = $fr_f2;
$fx_got  = array( said( entries_of( $fx_id, 'feedback', array( 'f2' => $fr_f2 ), array(), 605, 'student' ) ), said( WPCPM_Enrollments::patch( $fx_id, array( 'feedback' => $fx_map ), 605, 'student' ) ) );
ck( 'an erasure made between a save\'s read and its write: the save is refused with wpcpm_enr_erased, by patch_entries() and by patch() of the map read before, and the erased answers are not written back',
	array( $fx_got, fr_stored( $fx_id, 'feedback' ), fr_stored( $fx_id, 'name' ), $GLOBALS['actions'], array_column( enrollment_history( $fx_key ), 'message' ) ),
	array( array( $fr_erased, $fr_erased ), array(), 'Erased', array(), array( 'Erased at the person\'s request.' ) ) );

// Each path that writes under the person's lock reads the enrollment afresh there: another request writes in the
// moment before the lock is taken, after the writer's first read.
$fl_door = static function ( callable $other ) {
	$GLOBALS['wpdb']->take_hook = static function () use ( $other ) {
		wpcpm_test_other_request( $other );
	};
};
$fl_got  = array();

$fl_patch = $fr_make( 'enrFRESHREAD00001', 611 );
wpcpm_test_new_request( true );
$fl_door( static function () use ( $fl_patch ) { return WPCPM_Enrollments::patch( $fl_patch, array( 'hours' => '20' ), 611, 'student' ); } );
$fl_got['patch(): the hours another request wrote are read, so this patch is written and says the change from them'] = array( said( WPCPM_Enrollments::patch( $fl_patch, array( 'hours' => '12.5' ), 7, 'manager' ) ), fr_stored( $fl_patch, 'hours' ) );

$fl_entries = $fr_make( 'enrFRESHREAD00002', 612 );
wpcpm_test_new_request( true );
$fl_door( static function () use ( $fl_entries, $fr_f2 ) { return entries_of( $fl_entries, 'feedback', array( 'f2' => $fr_f2 ), array(), 612, 'student' ); } );
$fl_got['patch_entries(): the form another request wrote stays'] = array( array_keys( (array) entries_of( $fl_entries, 'feedback', array( 'f1' => $fr_f1 ), array(), 612, 'student' ) ), array_keys( fr_stored( $fl_entries, 'feedback' ) ) );

$fl_stamp = $fr_make( 'enrFRESHREAD00003', 613 );
wpcpm_test_new_request( true );
$fl_door( static function () use ( $fl_stamp, $site_one ) { return WPCPM_Enrollments::stamp_mailed( $fl_stamp, 'enrollment-welcome', $site_one ); } );
$fl_got['stamp_mailed(): the stamp another request wrote stays'] = array( WPCPM_Enrollments::stamp_mailed( $fl_stamp, 'enrollment-certificate', $site_one ), array_keys( fr_stored( $fl_stamp, 'mailed' ) ) );

$fl_unstamp = $fr_make( 'enrFRESHREAD00004', 614, array( 'mailed' => array( 'enrollment-dropped-out' => $site_one ) ) );
wpcpm_test_new_request( true );
$fl_door( static function () use ( $fl_unstamp, $site_one ) { return WPCPM_Enrollments::stamp_mailed( $fl_unstamp, 'enrollment-welcome', $site_one ); } );
$fl_got['unstamp_mailed(): the stamp another request wrote stays'] = array( WPCPM_Enrollments::unstamp_mailed( $fl_unstamp, array( 'enrollment-dropped-out' ) ), array_keys( fr_stored( $fl_unstamp, 'mailed' ) ) );

// The record is marked before the erase, so no writer of the store writes it in that moment: the reason comes in by
// a write past the store, as the access needs below do.
$fl_erase = $fr_make( 'enrFRESHREAD00005', 615 );
wpcpm_test_new_request( true );
$fl_door( static function () use ( $fl_erase ) { $GLOBALS['pmeta'][ $fl_erase ]['_wpcpm_enr_reason'] = array( 'Moved away.' ); } );
$fl_got['erase(): the reason another request wrote is erased too'] = array( in_array( 'reason', (array) wpcpm_test_erase( $fl_erase, 5 ), true ), fr_stored( $fl_erase, 'reason' ) );

$fl_access = $fr_make( 'enrFRESHREAD00006', 616 );
wpcpm_test_new_request( true );
$fl_door( static function () use ( $fl_access ) { $GLOBALS['pmeta'][ $fl_access ]['_wpcpm_enr_access'] = array( 'Captions, as the fill wrote them.' ); } );
$fl_got['clear_access(): the needs another request wrote are deleted'] = array( WPCPM_Enrollments::clear_access( $fl_access, 0 ), fr_stored( $fl_access, 'access' ) );

$fl_held = $fr_make( 'enrFRESHREAD00007', 617 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fl_held );
wpcpm_test_other_request( static function () use ( $fl_held, $site_one ) { return WPCPM_Enrollments::stamp_mailed( $fl_held, 'enrollment-welcome', $site_one ); } );
$fl_token = WPCPM_Lock::take( 'wpcpm_person_617', 30 );
$fl_got['stamp_mailed() under the lock its caller holds and names: the stamp another request wrote before the lock stays'] = array( WPCPM_Enrollments::stamp_mailed( $fl_held, 'enrollment-certificate', $site_one, array( 'wpcpm_person_617' ) ), array_keys( fr_stored( $fl_held, 'mailed' ) ) );
WPCPM_Lock::release( 'wpcpm_person_617', $fl_token );

$fl_give = $fr_make( 'enrFRESHREAD00008', 0 );
wpcpm_test_new_request( true );
$fl_door( static function () { return WPCPM_Enrollments::remove( 'enrFRESHREAD00008', 7 ); } );
$fl_got['assign_account(): an enrollment another request removed is given no account'] = array( said( WPCPM_Enrollments::assign_account( $fl_give, 618, 5, 'manager' ) ), $GLOBALS['posts'][ $fl_give ]->post_author );

$fl_remove = $fr_make( 'enrFRESHREAD00009', 619 );
wpcpm_test_new_request( true );
$fl_door( static function () { return WPCPM_Enrollments::remove( 'enrFRESHREAD00009', 7 ); } );
$fl_got['remove(): an enrollment another request removed is not removed twice'] = array( WPCPM_Enrollments::remove( 'enrFRESHREAD00009', 7 ), array_column( enrollment_history( 'enrFRESHREAD00009' ), 'message' ) );

// A post an insert left with no key, which this request read; another request takes it up and writes it whole.
$fl_half = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => 'enrFRESHREAD00010', 'post_author' => 620 ) );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fl_half );
wpcpm_test_other_request( static function () { return WPCPM_Enrollments::insert( enrollment_fields( 'enrFRESHREAD00010', 620, 'enrolled', array( 'name' => 'Student H', 'email' => 'student.h@example.org', 'airtable' => array() ) ) ); } );
$fl_got['insert(): a post another request wrote whole since this request read it with no key is not taken up again'] = array( said( WPCPM_Enrollments::insert( enrollment_fields( 'enrFRESHREAD00010', 620, 'enrolled', array( 'name' => 'Student Other', 'email' => 'student.h@example.org', 'airtable' => array() ) ) ) ), fr_stored( $fl_half, 'name' ), count( made_rows( 'enrFRESHREAD00010' ) ) );

$fl_fill = $fr_make( 'enrFRESHREAD00011', 621 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fl_fill );
wpcpm_test_other_request( static function () { return WPCPM_Enrollments::remove( 'enrFRESHREAD00011', 7 ); } );
$fl_got['fill(): an enrollment another request removed is not written'] = array( WPCPM_Enrollments::fill( array( 'key' => 'enrFRESHREAD00011', 'hours' => '40' ), 'hash-fresh-read-11', $fl_fill ), fr_stored( $fl_fill, 'hours' ) );

$fl_found = $fr_make( 'enrFRESHREAD00012', 622 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fl_found );
wpcpm_test_other_request( static function () { return WPCPM_Enrollments::remove( 'enrFRESHREAD00012', 7 ); } );
$fl_got['fill() of a post it finds by the key: an enrollment another request removed is not written'] = array( WPCPM_Enrollments::fill( array( 'key' => 'enrFRESHREAD00012', 'hours' => '40' ), 'hash-fresh-read-12' ), fr_stored( $fl_found, 'hours' ) );
$GLOBALS['wpdb']->take_hook = null;

ck( 'every path that writes under the person\'s lock reads the enrollment afresh there, so what another request wrote just before the lock is not undone',
	$fl_got,
	array(
		'patch(): the hours another request wrote are read, so this patch is written and says the change from them' => array( array( 'hours' => array( 'from' => '20', 'to' => '12.5' ) ), '12.5' ),
		'patch_entries(): the form another request wrote stays'                                                  => array( array( 'feedback' ), array( 'older', 'f2', 'f1' ) ),
		'stamp_mailed(): the stamp another request wrote stays'                                                  => array( true, array( 'enrollment-welcome', 'enrollment-certificate' ) ),
		'unstamp_mailed(): the stamp another request wrote stays'                                                => array( 1, array( 'enrollment-welcome' ) ),
		'erase(): the reason another request wrote is erased too'                                                => array( true, '' ),
		'clear_access(): the needs another request wrote are deleted'                                            => array( true, null ),
		'stamp_mailed() under the lock its caller holds and names: the stamp another request wrote before the lock stays' => array( true, array( 'enrollment-welcome', 'enrollment-certificate' ) ),
		'assign_account(): an enrollment another request removed is given no account'                           => array( array( 'wpcpm_enr_removed', 'This enrollment was removed.' ), '0' ),
		'remove(): an enrollment another request removed is not removed twice'                                  => array( true, array( 'Removed from the site\'s record.' ) ),
		'insert(): a post another request wrote whole since this request read it with no key is not taken up again' => array( array( 'wpcpm_enr_exists', 'An enrollment with that key already exists.' ), 'Student H', 1 ),
		'fill(): an enrollment another request removed is not written'                                          => array( array( 'post_id' => $fl_fill, 'written' => false, 'dropped' => 0 ), '12.5' ),
		'fill() of a post it finds by the key: an enrollment another request removed is not written'           => array( array( 'post_id' => $fl_found, 'written' => false, 'dropped' => 0 ), '12.5' ),
	) );

// The writer's first read is afresh too: another request removes the enrollment, or gives an enrollment held by an
// address its student's account, during the work of a writer that read it before.
$fw_writers = array(
	'patch()'          => static function ( $id ) { return WPCPM_Enrollments::patch( $id, array( 'hours' => '33' ), 7, 'manager' ); },
	'patch_entries()'  => static function ( $id ) use ( $fr_f1 ) { return entries_of( $id, 'feedback', array( 'f1' => $fr_f1 ), array() ); },
	'stamp_mailed()'   => static function ( $id ) use ( $site_one ) { return WPCPM_Enrollments::stamp_mailed( $id, 'enrollment-certificate', $site_one ); },
	'unstamp_mailed()' => static function ( $id ) { return WPCPM_Enrollments::unstamp_mailed( $id, array( 'enrollment-welcome' ) ); },
	'erase()'          => static function ( $id ) { return wpcpm_test_erase( $id, 5 ); },
	'clear_access()'   => static function ( $id ) { return WPCPM_Enrollments::clear_access( $id, 5 ); },
);
$fw_got  = array();
$fw_want = array();
$fw_n    = 0;
foreach ( $fw_writers as $fw_name => $fw_writer ) {
	++$fw_n;
	$fw_key     = sprintf( 'enrWRITERWORK%04d', $fw_n );
	$fw_account = 640 + $fw_n;
	$fw_id      = $fr_make( $fw_key, 0, array( 'access' => 'Captions.', 'mailed' => array( 'enrollment-welcome' => $site_one ) ) );
	wpcpm_test_new_request( true );
	WPCPM_Enrollments::get( $fw_id );
	wpcpm_test_other_request( static function () use ( $fw_id, $fw_account ) { return WPCPM_Enrollments::assign_account( $fw_id, $fw_account, 5, 'manager' ); } );
	$fw_from   = count( $GLOBALS['wpdb']->statements );
	$fw_answer = $fw_writer( $fw_id );
	$fw_got[ $fw_name . ', given an account' ]  = array( is_wp_error( $fw_answer ) ? said( $fw_answer ) : 'written', fr_locks_taken( $fw_from ) );
	$fw_want[ $fw_name . ', given an account' ] = array( 'written', array( 'wpcpm_person_' . $fw_account ) );

	$fw_key = sprintf( 'enrWRITERGONE%04d', $fw_n );
	$fw_id  = $fr_make( $fw_key, 0, array( 'access' => 'Captions.', 'mailed' => array( 'enrollment-welcome' => $site_one ) ) );
	wpcpm_test_new_request( true );
	WPCPM_Enrollments::get( $fw_id );
	wpcpm_test_other_request( static function () use ( $fw_key ) { return WPCPM_Enrollments::remove( $fw_key, 7 ); } );
	$fw_was    = $GLOBALS['pmeta'][ $fw_id ];
	$fw_answer = $fw_writer( $fw_id );
	$fw_takes  = in_array( $fw_name, array( 'erase()', 'clear_access()' ), true );
	$fw_got[ $fw_name . ', removed' ]  = array( is_wp_error( $fw_answer ) ? said( $fw_answer ) : 'written', $GLOBALS['posts'][ $fw_id ]->post_status, $fw_takes ? 'takes a removed one' : $GLOBALS['pmeta'][ $fw_id ] === $fw_was );
	$fw_want[ $fw_name . ', removed' ] = array( $fw_takes ? 'written' : array( 'wpcpm_enr_removed', 'This enrollment was removed.' ), 'wpcpm_removed', $fw_takes ? 'takes a removed one' : true );
}
ck( 'a writer that read an enrollment before another request gave it an account takes the account\'s lock and writes; one that read it before another request removed it writes nothing to it, and the removal stays (erase() and clear_access() take a removed enrollment, and leave it removed)',
	$fw_got, $fw_want );

// assign_account() and remove() name the lock they take from a fresh first read too.
$fa_id = $fr_make( 'enrFIRSTREAD00001', 0 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fa_id );
wpcpm_test_other_request( static function () use ( $fa_id ) { return WPCPM_Enrollments::patch( $fa_id, array( 'email' => 'student.moved@example.org' ), 7, 'manager' ); } );
$fa_from   = count( $GLOBALS['wpdb']->statements );
$fa_answer = said( WPCPM_Enrollments::assign_account( $fa_id, 661, 5, 'manager' ) );
$fa_taken  = fr_locks_taken( $fa_from );
$fm_id     = $fr_make( 'enrFIRSTREAD00002', 0 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fm_id );
wpcpm_test_other_request( static function () use ( $fm_id ) { return WPCPM_Enrollments::assign_account( $fm_id, 662, 5, 'manager' ); } );
$fm_from = count( $GLOBALS['wpdb']->statements );
ck( 'assign_account() after another request changed the enrollment\'s address takes the new address\'s lock and gives the account; remove() after another request gave the enrollment its account takes the account\'s lock',
	array( $fa_answer, $GLOBALS['posts'][ $fa_id ]->post_author, $fa_taken, WPCPM_Enrollments::remove( 'enrFIRSTREAD00002', 7 ), fr_locks_taken( $fm_from ), $GLOBALS['posts'][ $fm_id ]->post_status ),
	array( true, '661', array( WPCPM_Enrollments::lock_name( 0, 'student.moved@example.org' ), 'wpcpm_person_661' ), true, array( 'wpcpm_person_662' ), 'wpcpm_removed' ) );

// No sealed code in the action: the change a listener is handed holds the word sealed where the code is.
$fs_id = $fr_make( 'enrSEALED00000001', 631, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-06-29' ) ) );
wpcpm_test_new_request( false );
$fs_answer = WPCPM_Enrollments::patch( $fs_id, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ) ), 7, 'manager' );
ck( 'patch() of a graduation with a code: the code is stored and answered to the writer as it is, and the action hands over the word sealed in its place',
	array( fr_stored( $fs_id, 'graduation' )['code'] ?? null, $fs_answer['graduation']['to']['code'] ?? null, $GLOBALS['actions'][0][2]['graduation'] ?? null ),
	array( $fr_seal, $fr_seal, array( 'from' => array( 'date' => '', 'code_date' => '2026-06-29' ), 'to' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => 'sealed' ) ) ) );
$GLOBALS['actions'] = array();
entries_of( $fs_id, 'graduation', array( 'date' => '2026-12-07' ), array() );
entries_of( $fs_id, 'graduation', array(), array( 'code' ) );
ck( 'patch_entries() alike: a date written beside the code hands over the word sealed before and after; the code taken out, sealed before and none after',
	array_map( static function ( $action ) { return $action[2]['graduation']; }, $GLOBALS['actions'] ),
	array(
		array( 'from' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => 'sealed' ), 'to' => array( 'date' => '2026-12-07', 'code_date' => '2026-06-29', 'code' => 'sealed' ) ),
		array( 'from' => array( 'date' => '2026-12-07', 'code_date' => '2026-06-29', 'code' => 'sealed' ), 'to' => array( 'date' => '2026-12-07', 'code_date' => '2026-06-29' ) ),
	) );
$fs_given = $fr_make( 'enrSEALED00000002', 0, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ) ) );
$fs_erase = $fr_make( 'enrSEALED00000003', 633, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ) ) );
$GLOBALS['actions'] = array();
WPCPM_Enrollments::patch( $fs_erase, array( 'graduation' => array( 'date' => '2026-12-07', 'code_date' => '2026-06-29', 'code' => $fr_seal ) ), 7, 'manager' );
WPCPM_Enrollments::assign_account( $fs_given, 632, 5, 'manager' );
wpcpm_test_erase( $fs_erase, 5 );
ck( 'no action a patch, an account given or an erasure fires holds the code: three actions, the code nowhere in them',
	array( count( $GLOBALS['actions'] ), false !== strpos( serialize( $GLOBALS['actions'] ), 'SEAL-MARKER' ) ),
	array( 3, false ) );

// What a write costs now: the post's row and meta let go before the writer's first read and again under the lock.
$fc_id = $fr_make( 'enrCOSTS000000001', 651 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fc_id );
entries_of( $fc_id, 'feedback', array( 'f1' => $fr_f1 ), array() );
$fc_patch = array( $GLOBALS['cache_deletes'], array_count_values( $GLOBALS['post_loads'] )[ $fc_id ] ?? 0, array_count_values( $GLOBALS['meta_loads'] )[ $fc_id ] ?? 0 );
wpcpm_test_new_request( true );
WPCPM_Enrollments::get( $fc_id );
$fc_token = WPCPM_Lock::take( 'wpcpm_person_651', 30 );
WPCPM_Enrollments::stamp_mailed( $fc_id, 'enrollment-welcome', $site_one, array( 'wpcpm_person_651' ) );
WPCPM_Lock::release( 'wpcpm_person_651', $fc_token );
$fc_held = array( $GLOBALS['cache_deletes'], array_count_values( $GLOBALS['post_loads'] )[ $fc_id ] ?? 0, array_count_values( $GLOBALS['meta_loads'] )[ $fc_id ] ?? 0 );
$fc_twice = array( array( $fc_id, 'posts' ), array( $fc_id, 'post_meta' ), array( $fc_id, 'posts' ), array( $fc_id, 'post_meta' ) );
// A writer of an erased field reads the erasure's mark once more under the lock, past the request's copy of the meta.
ck( 'one write lets go of the post\'s row and meta before its first read and again under the lock, and reads each from the table twice more than the request\'s own read, the meta once more for the mark; under a lock its caller holds, once',
	array( $fc_patch, $fc_held ),
	array( array( array_merge( $fc_twice, array( array( $fc_id, 'post_meta' ) ) ), 3, 4 ), array( array_slice( $fc_twice, 0, 2 ), 2, 2 ) ) );

wpcpm_test_new_request( false );
$patch_fires += count( array_keys( array_slice( $GLOBALS['fired'], $fr_fired_from ), 'wpcpm_enrollment_changed', true ) );

echo "\n=== The one-current rule reads the person's other enrollments afresh, an erased enrollment is known by its name and its blank address, and remove() checks the person under its lock (release 2) ===\n";

$oc_fired_from = count( $GLOBALS['fired'] );
$oc_current    = array( 'wpcpm_enr_current', 'This student already has a current enrollment. Close it first, or change its track.' );
$oc_reopen     = array( 'wpcpm_move_reopen', 'This student already has a current enrollment. Close it first, or change its track.' );
$oc_dropped    = array(
	'state'       => 'dropped_out',
	'closed_from' => 'enrolled',
	'reason'      => 'Left for work.',
);

/** is_erased(), or a word that names its absence, so a suite without it fails line by line. */
$oc_is_erased = static function ( array $record ) {
	return method_exists( 'WPCPM_Enrollments', 'is_erased' ) ? WPCPM_Enrollments::is_erased( $record ) : 'no is_erased()';
};

/** Those of a list of posts that the table holds at a current state, past every request's copy. */
$oc_currents = static function ( array $ids ) {
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				return is_int( $id ) && 0 !== $id && WPCPM_Enrollment_States::is_current( fr_stored( $id, 'state' ) );
			}
		)
	);
};

/** A Reopen made by another request, played in the middle of this one. */
$oc_reopen_elsewhere = static function ( $key ) {
	return wpcpm_test_other_request(
		static function () use ( $key ) {
			return WPCPM_Enrollment_States::move( $key, 'enrolled', array( 'actor' => 7, 'ground' => 'manager' ) );
		}
	);
};

/** An insert made the way a registration makes one. */
$oc_insert = static function ( $key, $user_id ) {
	return WPCPM_Enrollments::insert( enrollment_fields( $key, $user_id, 'enrolled', array( 'airtable' => array(), 'email' => strtolower( $key ) . '@example.org' ) ), 0, 'system', 'registration' );
};

// This request read the person's other enrollment at Dropped out (a page lists the person's enrollments), then
// another request reopened it: the writer's one-current test asks the database, not this request's copy.
$oc_x = $fr_make( 'enrONECURRENT0001', 1101, $oc_dropped );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1101 );
$oc_other = $oc_reopen_elsewhere( 'enrONECURRENT0001' );
$oc_y     = $oc_insert( 'enrONECURRENT0002', 1101 );
ck( 'an insert after another request reopened the person\'s enrollment this request had read at Dropped out: wpcpm_enr_current, and one current enrollment',
	array( said( $oc_other ), said( $oc_y ), $oc_currents( array( $oc_x, $oc_y ) ) ),
	array( true, $oc_current, array( $oc_x ) ) );
wpcpm_test_new_request( false );

$oc_x = $fr_make( 'enrONECURRENT0003', 1102, $oc_dropped );
$oc_y = $fr_make( 'enrONECURRENT0004', 1102, array_merge( $oc_dropped, array( 'closed_from' => 'paused' ) ) );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1102 );
$oc_other = $oc_reopen_elsewhere( 'enrONECURRENT0003' );
$oc_again = WPCPM_Enrollment_States::move( 'enrONECURRENT0004', 'paused', array( 'actor' => 8, 'ground' => 'manager' ) );
ck( 'a Reopen after another request reopened the person\'s other enrollment: wpcpm_move_reopen, and one current enrollment',
	array( said( $oc_other ), said( $oc_again ), $oc_currents( array( $oc_x, $oc_y ) ) ),
	array( true, $oc_reopen, array( $oc_x ) ) );
wpcpm_test_new_request( false );

$oc_x = $fr_make( 'enrONECURRENT0005', 1103, $oc_dropped );
$oc_y = $fr_make( 'enrONECURRENT0006', 0, array( 'email' => 'held.by.address.1103@example.org' ) );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1103 );
$oc_other = $oc_reopen_elsewhere( 'enrONECURRENT0005' );
$oc_given = WPCPM_Enrollments::assign_account( $oc_y, 1103, 5, 'manager' );
ck( 'an account given to a current enrollment after another request reopened the account\'s other enrollment: wpcpm_enr_current, and the enrollment stays the address\'s',
	array( said( $oc_other ), said( $oc_given ), $GLOBALS['posts'][ $oc_y ]->post_author, $oc_currents( array( $oc_x ) ) ),
	array( true, $oc_current, '0', array( $oc_x ) ) );
wpcpm_test_new_request( false );

// The list itself: WordPress answers a query this request asked before from its own copy of the answer, and another
// request's insert does not change that copy.
$oc_x = $fr_make( 'enrONECURRENT0007', 1104, $oc_dropped );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1104 );
$oc_z = wpcpm_test_other_request(
	static function () use ( $fr_make ) {
		return $fr_make( 'enrONECURRENT0008', 1104 );
	}
);
$oc_y = $oc_insert( 'enrONECURRENT0009', 1104 );
ck( 'an insert after another request made the person a current enrollment that the list this request read does not name: wpcpm_enr_current, and one current enrollment',
	array( $oc_z > 0, said( $oc_y ), $oc_currents( array( $oc_x, $oc_z, $oc_y ) ) ),
	array( true, $oc_current, array( $oc_z ) ) );
wpcpm_test_new_request( false );

// The other way: this request read an address's enrollment at Enrolled, then another request dropped it out. The
// one-current test sees it closed, and the insert at that address is taken.
$oc_x = $fr_make( 'enrONECURRENT0010', 0, array( 'email' => 'held.by.address.1106@example.org' ) );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_email( 'held.by.address.1106@example.org' );
$oc_other = wpcpm_test_other_request(
	static function () {
		return WPCPM_Enrollment_States::move( 'enrONECURRENT0010', 'dropped_out', array( 'actor' => 7, 'ground' => 'manager', 'reason' => 'Left for work.' ) );
	}
);
$oc_y     = WPCPM_Enrollments::insert( enrollment_fields( 'enrONECURRENT0011', 0, 'enrolled', array( 'airtable' => array(), 'email' => 'held.by.address.1106@example.org' ) ), 0, 'system', 'registration' );
ck( 'an insert at an address after another request dropped out the enrollment this request had read there at Enrolled: made, and one current enrollment',
	array( said( $oc_other ), is_int( $oc_y ) && $oc_y > 0, $oc_currents( array( $oc_x, $oc_y ) ) ),
	array( true, true, is_int( $oc_y ) ? array( $oc_y ) : array() ) );
wpcpm_test_new_request( false );

// The cost, for a person with five enrollments, none current, all stored at the account's own address: the one-current
// test an insert asks reads the account's list and the address's, each from the database, and lets go of each listed
// post once per list that names it.
wpcpm_test_user( 1105, 'five.enrollments@example.org' );
foreach ( range( 1, 5 ) as $oc_n ) {
	$fr_make( sprintf( 'enrONECOST%07d', $oc_n ), 1105, array_merge( $oc_dropped, array( 'email' => 'five.enrollments@example.org' ) ) );
}
wpcpm_test_new_request( true );
$oc_queries = count( $GLOBALS['queries'] );
$oc_found   = WPCPM_Enrollments::current_of_person( 1105, 'five.enrollments@example.org' );
ck( 'the cost for a person with five enrollments: three queries, each asked past WordPress\'s copy of a query, ten posts let go (row and meta), and ten rows and ten meta loaded in two primings',
	array( $oc_found, count( $GLOBALS['queries'] ) - $oc_queries, array_values( array_unique( array_map( static function ( $q ) { return $q['cache_results'] ?? 'kept'; }, array_slice( $GLOBALS['queries'], $oc_queries ) ) ) ), count( $GLOBALS['cache_deletes'] ), count( $GLOBALS['post_loads'] ), count( $GLOBALS['meta_loads'] ) ),
	array( 0, 3, array( false ), 20, 10, 10 ) );
wpcpm_test_new_request( false );
$oc_queries = count( $GLOBALS['queries'] );
WPCPM_Enrollments::by_person( 1105 );
WPCPM_Enrollments::by_email( 'five.enrollments@example.org' );
ck( 'and by_person() and by_email() keep WordPress\'s copies, for every other reader', array_values( array_unique( array_map( static function ( $q ) { return array_key_exists( 'cache_results', $q ) ? 'asked' : 'kept'; }, array_slice( $GLOBALS['queries'], $oc_queries ) ) ) ), array( 'kept' ) );

// The erased mark is the name "Erased" with the address and the username blank, as erase() leaves them: a person
// named "Erased" by a registration, an Administrator or the fill keeps every later save.
$oc_saves = static function ( $id ) use ( $fr_f1 ) {
	$keys = static function ( $answer ) {
		return is_array( $answer ) ? array_keys( $answer ) : said( $answer );
	};
	return array(
		'a feedback form'        => $keys( entries_of( $id, 'feedback', array( 'f1' => $fr_f1 ), array(), 7, 'student' ) ),
		'the answers'            => $keys( WPCPM_Enrollments::patch( $id, array( 'answers' => array( 'Main Contribution Team' => 'Core' ) ), 7, 'manager' ) ),
		'the same address again' => $keys( WPCPM_Enrollments::patch( $id, array( 'email' => fr_stored( $id, 'email' ) ), 7, 'manager' ) ),
		'a day chosen ahead'     => $keys( WPCPM_Enrollments::patch( $id, array( 'graduates_on' => '2027-02-01' ), 7, 'manager' ) ),
		'a new address'          => $keys( WPCPM_Enrollments::patch( $id, array( 'email' => 'named.erased.' . $id . '@example.org' ), 7, 'manager' ) ),
		'the name put right'     => $keys( WPCPM_Enrollments::patch( $id, array( 'name' => 'Student Erasmus' ), 7, 'manager' ) ),
	);
};
$oc_taken = array(
	'a feedback form'        => array( 'feedback' ),
	'the answers'            => array( 'answers' ),
	'the same address again' => array(),
	'a day chosen ahead'     => array( 'graduates_on' ),
	'a new address'          => array( 'email' ),
	'the name put right'     => array( 'name' ),
);

$oc_named = WPCPM_Enrollments::insert( enrollment_fields( 'enrERASEDNAME0002', 1112, 'enrolled', array( 'name' => 'Erased', 'email' => 'erased.person@example.org', 'airtable' => array() ) ), 0, 'system', 'registration' );
ck( 'insert() of a person named "Erased", with an address: is_erased() is false, and every later save is taken',
	array( $oc_is_erased( (array) WPCPM_Enrollments::get( $oc_named ) ), $oc_saves( $oc_named ) ),
	array( false, $oc_taken ) );

$oc_named = $fr_make( 'enrERASEDNAME0003', 1113 );
ck( 'an Administrator\'s patch() of the name to "Erased": taken, is_erased() is false, and every later save is taken',
	array( array_keys( (array) WPCPM_Enrollments::patch( $oc_named, array( 'name' => 'Erased' ), 7, 'manager' ) ), $oc_is_erased( (array) WPCPM_Enrollments::get( $oc_named ) ), $oc_saves( $oc_named ) ),
	array( array( 'name' ), false, $oc_taken ) );

$oc_named = $fr_make( 'enrERASEDNAME0004', 1114 );
$oc_fill  = WPCPM_Enrollments::with_lock(
	1114,
	'',
	static function () use ( $oc_named ) {
		return WPCPM_Enrollments::fill( array( 'key' => 'enrERASEDNAME0004', 'name' => 'Erased' ), 'hash-erased-name-1114', $oc_named, array( WPCPM_Enrollments::lock_name( 1114, '' ) ) );
	}
);
ck( 'the fill writing the name "Erased": written, is_erased() is false, and every later save is taken',
	array( $oc_fill['written'] ?? said( $oc_fill ), $oc_is_erased( (array) WPCPM_Enrollments::get( $oc_named ) ), $oc_saves( $oc_named ) ),
	array( true, false, $oc_taken ) );

$oc_gone = $fr_make( 'enrERASEDNAME0005', 1115, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-06-29' ) ) );
wpcpm_test_erase( $oc_gone, 0 );
ck( 'an enrollment erase() erased is_erased(), and refuses what it blanked as before: the name, the address, a feedback form',
	array( $oc_is_erased( (array) WPCPM_Enrollments::get( $oc_gone ) ), said( WPCPM_Enrollments::patch( $oc_gone, array( 'name' => 'Student Erasmus' ), 7, 'manager' ) ), said( WPCPM_Enrollments::patch( $oc_gone, array( 'email' => 'back.again@example.org' ), 7, 'manager' ) ), said( entries_of( $oc_gone, 'feedback', array( 'f1' => $fr_f1 ), array(), 7, 'student' ) ) ),
	array( true, $fr_erased, $fr_erased, $fr_erased ) );
ck( 'is_erased() reads all three: the name "Erased" with a username, or with an address, is no erased enrollment',
	array(
		$oc_is_erased( array( 'name' => 'Erased', 'email' => '', 'username' => '' ) ),
		$oc_is_erased( array( 'name' => 'Erased', 'email' => '', 'username' => 'student-a' ) ),
		$oc_is_erased( array( 'name' => 'Erased', 'email' => 'student.a@example.org', 'username' => '' ) ),
		$oc_is_erased( array( 'name' => 'Student A', 'email' => '', 'username' => '' ) ),
	),
	array( true, false, false, false ) );
ck( 'a code given back to an erased enrollment is refused whatever it holds, a number or a plain text as well as a sealed value',
	array( said( entries_of( $oc_gone, 'graduation', array( 'code' => 42 ), array(), 0, 'system' ) ), said( entries_of( $oc_gone, 'graduation', array( 'code' => 'given back' ), array(), 0, 'system' ) ), said( WPCPM_Enrollments::patch( $oc_gone, array( 'graduation' => array( 'code' => 'given back' ) ), 0, 'system' ) ), fr_stored( $oc_gone, 'graduation' ) ),
	array( $fr_erased, $fr_erased, $fr_erased, array( 'date' => '', 'code_date' => '2026-06-29' ) ) );

// The fill passes over an erased enrollment: a base row that still holds the person writes nothing back.
$oc_filled = $fr_make( 'enrERASEDFILL0001', 1116 );
wpcpm_test_erase( $oc_filled, 0 );
$oc_before = $GLOBALS['pmeta'][ $oc_filled ];
$oc_rows   = count( enrollment_history( 'enrERASEDFILL0001' ) );
$oc_back   = array(
	'key'      => 'enrERASEDFILL0001',
	'name'     => 'Student Back',
	'email'    => 'student.back@example.org',
	'username' => 'student-back',
	'answers'  => array( 'Main Contribution Team' => 'Polyglots' ),
	'feedback' => array( 'f1' => $fr_f1 ),
	'tutor'    => array( 'name' => 'Tutor F', 'email' => 'tutor.f@example.org' ),
);
$oc_fill   = WPCPM_Enrollments::with_lock(
	1116,
	'',
	static function () use ( $oc_filled, $oc_back ) {
		return WPCPM_Enrollments::fill( $oc_back, 'hash-back-1116', $oc_filled, array( WPCPM_Enrollments::lock_name( 1116, '' ) ) );
	}
);
$oc_by_key = fill_of( $oc_back, 'hash-back-again-1116' );
ck( 'the fill of an erased enrollment from a row that still holds the person, by its post or by its key: written false, the record as the erasure left it, no history row',
	array( $oc_fill, $oc_by_key, $GLOBALS['pmeta'][ $oc_filled ] === $oc_before, count( enrollment_history( 'enrERASEDFILL0001' ) ) - $oc_rows ),
	array( array( 'post_id' => $oc_filled, 'written' => false, 'dropped' => 0 ), array( 'post_id' => $oc_filled, 'written' => false, 'dropped' => 0 ), true, 0 ) );

// remove() checks the person under its lock: an account given at the moment it takes the address's lock.
$oc_removed = $fr_make( 'enrREMOVEPERSON01', 0, array( 'email' => 'remove.me@example.org' ) );
wpcpm_test_new_request( true );
$fl_door(
	static function () use ( $oc_removed ) {
		return WPCPM_Enrollments::assign_account( $oc_removed, 1121, 5, 'manager' );
	}
);
$oc_from   = count( $GLOBALS['wpdb']->statements );
$oc_answer = WPCPM_Enrollments::remove( 'enrREMOVEPERSON01', 7 );
ck( 'remove() with an account given at the moment it takes the address\'s lock: wpcpm_person_locked under the address\'s lock (after the other request\'s two), the enrollment kept, no row of a removal',
	array( said( $oc_answer ), fr_locks_taken( $oc_from ), $GLOBALS['posts'][ $oc_removed ]->post_author, $GLOBALS['posts'][ $oc_removed ]->post_status, array_filter( array_column( enrollment_history( 'enrREMOVEPERSON01' ), 'data' ), static function ( $data ) { return isset( $data['removed'] ); } ) ),
	array( $locked, array( WPCPM_Enrollments::lock_name( 0, 'remove.me@example.org' ), 'wpcpm_person_1121', WPCPM_Enrollments::lock_name( 0, 'remove.me@example.org' ) ), '1121', 'private', array() ) );
wpcpm_test_new_request( false );
ck( 'and asked again, under the account\'s lock, it is removed', array( said( WPCPM_Enrollments::remove( 'enrREMOVEPERSON01', 7 ) ), $GLOBALS['posts'][ $oc_removed ]->post_status ), array( true, 'wpcpm_removed' ) );

// patch() and patch_entries() with another request changing the person, or removing the enrollment, at the moment the
// lock is taken: the lock held is no longer the person's, and nothing is written.
$oc_writers = array(
	'patch()'         => static function ( $id ) {
		return WPCPM_Enrollments::patch( $id, array( 'hours' => '30' ), 7, 'manager' );
	},
	'patch_entries()' => static function ( $id ) use ( $fr_f1 ) {
		return entries_of( $id, 'feedback', array( 'f1' => $fr_f1 ), array(), 7, 'manager' );
	},
);
$oc_race_got    = array();
$oc_race_wanted = array();
$oc_n           = 0;
foreach ( $oc_writers as $oc_name => $oc_write ) {
	foreach ( array( 'the account given' => 'given', 'the account' => 'account', 'the address' => 'address', 'the removal' => 'removed' ) as $oc_what => $oc_kind ) {
		++$oc_n;
		$oc_id = $fr_make( sprintf( 'enrPATCHRACE%05d', $oc_n ), in_array( $oc_kind, array( 'given', 'address' ), true ) ? 0 : 1130 + $oc_n );
		$GLOBALS['wpdb']->take_hook = static function () use ( $oc_id, $oc_kind ) {
			if ( 'given' === $oc_kind ) {
				$GLOBALS['posts'][ $oc_id ]->post_author = '1198';
			} elseif ( 'account' === $oc_kind ) {
				$GLOBALS['posts'][ $oc_id ]->post_author = '1199';
			} elseif ( 'address' === $oc_kind ) {
				$GLOBALS['pmeta'][ $oc_id ]['_wpcpm_enr_email'] = array( 'student.elsewhere.1130@example.org' );
			} else {
				$GLOBALS['posts'][ $oc_id ]->post_status = 'wpcpm_removed';
			}
		};
		$oc_before = $GLOBALS['pmeta'][ $oc_id ];
		if ( 'address' === $oc_kind ) {
			$oc_before['_wpcpm_enr_email'] = array( 'student.elsewhere.1130@example.org' );
		}
		$oc_label                    = $oc_name . ', ' . $oc_what . ' changed at the lock';
		$oc_race_got[ $oc_label ]    = array( said( $oc_write( $oc_id ) ), $GLOBALS['pmeta'][ $oc_id ] === $oc_before, $lock_row() );
		$oc_race_wanted[ $oc_label ] = array( 'removed' === $oc_kind ? array( 'wpcpm_enr_removed', 'This enrollment was removed.' ) : $locked, true, array() );
	}
}
ck( 'patch() and patch_entries(): an account given, the account or the address changed between the first read and the lock, wpcpm_person_locked and nothing written; removed, wpcpm_enr_removed', $oc_race_got, $oc_race_wanted );

$patch_fires += count( array_keys( array_slice( $GLOBALS['fired'], $oc_fired_from ), 'wpcpm_enrollment_changed', true ) );
$moved_fires += count( array_keys( array_slice( $GLOBALS['fired'], $oc_fired_from ), 'wpcpm_enrollment_moved', true ) );

echo "\n=== The fill decides from the database under the lock, and a save can name the values it was made on (release 2) ===\n";

$fx_fired_from = count( $GLOBALS['fired'] );
$fx_cut_short  = 0;

/** The posts of this type whose title is a key, written whole or not. */
$fx_titled = static function ( $key ) {
	$found = 0;

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Enrollments::POST_TYPE === $post->post_type && $key === $post->post_title ) {
			++$found;
		}
	}

	return $found;
};

/** A fill under the person's lock, the lock named. */
$fx_fill_locked = static function ( $user_id, array $fields, $hash, $post_id = 0 ) {
	return WPCPM_Enrollments::with_lock(
		$user_id,
		'',
		static function () use ( $user_id, $fields, $hash, $post_id ) {
			return WPCPM_Enrollments::fill( $fields, $hash, $post_id, array( WPCPM_Enrollments::lock_name( $user_id, '' ) ) );
		}
	);
};

// An insert cut short before its key, its post read by this request with no key; then another request takes the
// insert up again and erases the enrollment. The fill of that key reads the post as the database holds it: erased.
$fx_fields              = enrollment_fields( 'enrFRESHFILL00001', 1151, 'enrolled', array( 'airtable' => array(), 'name' => 'Student Halfway', 'email' => 'student.halfway@example.org' ) );
$GLOBALS['dies_at_key'] = WPCPM_Enrollments::META_KEY;
try {
	WPCPM_Enrollments::insert( $fx_fields );
} catch ( RuntimeException $fx_cut ) {
	++$fx_cut_short;
}
$GLOBALS['dies_at_key'] = '';
$fx_half                = 0;
foreach ( $GLOBALS['posts'] as $fx_post ) {
	if ( WPCPM_Enrollments::POST_TYPE === $fx_post->post_type && 'enrFRESHFILL00001' === $fx_post->post_title ) {
		$fx_half = (int) $fx_post->ID;
	}
}
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1151 );
$fx_other = wpcpm_test_other_request(
	static function () use ( $fx_fields ) {
		$made = WPCPM_Enrollments::insert( $fx_fields );

		return array( $made, is_int( $made ) && ! is_wp_error( wpcpm_test_erase( $made, 7 ) ) );
	}
);
$fx_rows  = count( enrollment_history( 'enrFRESHFILL00001' ) );
$fx_fill  = $fx_fill_locked( 1151, $fx_fields, 'hash-halfway-1151' );
ck( 'the fill of a key whose insert was cut short, then taken up and erased by another request after this request read the post with no key: written false, the record as the erasure left it, no history row',
	array( $fx_half > 0 && array( $fx_half, true ) === $fx_other, said( $fx_fill ), fr_stored( $fx_half, 'name' ), fr_stored( $fx_half, 'email' ), $oc_is_erased( (array) WPCPM_Enrollments::get( $fx_half ) ), count( enrollment_history( 'enrFRESHFILL00001' ) ) - $fx_rows, $fx_titled( 'enrFRESHFILL00001' ) ),
	array( true, array( 'post_id' => $fx_half, 'written' => false, 'dropped' => 0 ), 'Erased', '', true, 0, 1 ) );
wpcpm_test_new_request( false );

// The fill finds an enrollment by an old Airtable record ID (its reports: or students: row), read by this request
// before another request erased it: the fill reads the erasure from the database and writes nothing back.
$fx_pair_got    = array();
$fx_pair_wanted = array();
foreach ( array( 'reports', 'students' ) as $fx_n => $fx_table ) {
	$fx_rec  = sprintf( 'recPAIRFRESH%05d', $fx_n + 1 );
	$fx_key  = sprintf( 'enrPAIRFRESH%05d', $fx_n + 1 );
	$fx_user = 1171 + $fx_n;
	wpcpm_test_new_request( false );
	$fx_id = $fr_make( $fx_key, $fx_user, array( 'name' => 'Student Paired', 'airtable' => array( $fx_table => $fx_rec ) ) );
	wpcpm_test_new_request( true );
	WPCPM_Enrollments::get( $fx_id );
	$fx_other  = wpcpm_test_other_request(
		static function () use ( $fx_id ) {
			return wpcpm_test_erase( $fx_id, 7 );
		}
	);
	$fx_rows   = count( enrollment_history( $fx_key ) );
	$fx_fields = enrollment_fields( $fx_rec, $fx_user, 'enrolled', array( 'airtable' => array( $fx_table => $fx_rec ), 'name' => 'Student Paired', 'email' => 'paired.' . $fx_n . '@example.org' ) );
	$fx_fill   = $fx_fill_locked( $fx_user, $fx_fields, 'hash-pair-' . $fx_user );
	$fx_pair_got[ $fx_table ]    = array( is_array( $fx_other ), said( $fx_fill ), fr_stored( $fx_id, 'name' ), fr_stored( $fx_id, 'email' ), $oc_is_erased( (array) WPCPM_Enrollments::get( $fx_id ) ), count( enrollment_history( $fx_key ) ) - $fx_rows );
	$fx_pair_wanted[ $fx_table ] = array( true, array( 'post_id' => $fx_id, 'written' => false, 'dropped' => 0 ), 'Erased', '', true, 0 );
}
wpcpm_test_new_request( false );
ck( 'the fill of an enrollment found by an old Airtable record ID (reports or students) after this request read it and another erased it: written false, still Erased with no address, is_erased() true, no history row',
	$fx_pair_got, $fx_pair_wanted );

// This request asked for a key's half-written post and found none; another request's insert of that key was then cut
// short before its key. The fill of the key takes that post up, read afresh, and makes no second post of the key.
$fx_held  = $fr_make( 'enrFRESHFILL00007', 1157 );
$fx_cut   = enrollment_fields( 'enrFRESHFILL00006', 1157, 'dropped_out', array( 'airtable' => array(), 'email' => 'fresh.half.1157@example.org', 'closed_from' => 'enrolled', 'reason' => 'Left for work.' ) );
wpcpm_test_new_request( true );
$fx_first = WPCPM_Enrollments::insert( enrollment_fields( 'enrFRESHFILL00006', 1157, 'enrolled', array( 'airtable' => array(), 'email' => 'fresh.half.1157@example.org' ) ) );
$fx_other = wpcpm_test_other_request(
	static function () use ( $fx_cut ) {
		$GLOBALS['dies_at_key'] = WPCPM_Enrollments::META_KEY;

		try {
			WPCPM_Enrollments::insert( $fx_cut );
		} catch ( RuntimeException $cut ) {
			++$GLOBALS['fx_cut_short'];

			return $cut->getMessage();
		} finally {
			$GLOBALS['dies_at_key'] = '';
		}

		return 'not cut short';
	}
);
$fx_fill  = $fx_fill_locked( 1157, $fx_cut, 'hash-half-1157' );
ck( 'a fill of a key whose insert another request cut short after this request had looked for the key\'s half-written post: that post taken up and written whole, one post of the key',
	array( said( $fx_first ), $fx_other, is_array( $fx_fill ) ? $fx_fill['written'] : said( $fx_fill ), $fx_titled( 'enrFRESHFILL00006' ), is_array( $fx_fill ) && WPCPM_Enrollments::find_by_key( 'enrFRESHFILL00006' ) === $fx_fill['post_id'] ),
	array( $oc_current, 'The request was cut short.', true, 1, true ) );
wpcpm_test_new_request( false );

// The fill's one-current test reads the person's enrollments from the database: another request reopened the
// person's enrollment after this request read them.
$fx_x     = $fr_make( 'enrFRESHFILL00002', 1152, $oc_dropped );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1152 );
$fx_other = $oc_reopen_elsewhere( 'enrFRESHFILL00002' );
$fx_fill  = $fx_fill_locked( 1152, enrollment_fields( 'enrFRESHFILL00003', 1152, 'enrolled', array( 'airtable' => array(), 'email' => 'fresh.fill.1152@example.org' ) ), 'hash-fresh-1152' );
ck( 'a fill of a current enrollment after another request reopened the person\'s enrollment this request had read at Dropped out: wpcpm_enr_current, nothing written, and one current enrollment',
	array( said( $fx_other ), said( $fx_fill ), $fx_titled( 'enrFRESHFILL00003' ), $oc_currents( array( $fx_x ) ) ),
	array( true, $oc_current, 0, array( $fx_x ) ) );
wpcpm_test_new_request( false );

// The list itself: WordPress answers a query this request asked before from its own copy of the answer.
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_person( 1153 );
$fx_z    = wpcpm_test_other_request(
	static function () use ( $fr_make ) {
		return $fr_make( 'enrFRESHFILL00004', 1153 );
	}
);
$fx_fill = $fx_fill_locked( 1153, enrollment_fields( 'enrFRESHFILL00005', 1153, 'enrolled', array( 'airtable' => array(), 'email' => 'fresh.list.1153@example.org' ) ), 'hash-list-1153' );
ck( 'a fill of a current enrollment after another request made the person a current enrollment that the list this request read does not name: wpcpm_enr_current, nothing written, and one current enrollment',
	array( $fx_z > 0, said( $fx_fill ), $fx_titled( 'enrFRESHFILL00005' ), $oc_currents( array( $fx_z ) ) ),
	array( true, $oc_current, 0, array( $fx_z ) ) );
wpcpm_test_new_request( false );

// A person held by an address, read the same way: another request reopened the address's enrollment after this request
// read the address's list.
$fx_x     = $fr_make( 'enrFRESHFILL00008', 0, array_merge( $oc_dropped, array( 'email' => 'fresh.address.1158@example.org' ) ) );
wpcpm_test_new_request( true );
WPCPM_Enrollments::by_email( 'fresh.address.1158@example.org' );
$fx_other = $oc_reopen_elsewhere( 'enrFRESHFILL00008' );
$fx_fill  = WPCPM_Enrollments::with_lock(
	0,
	'fresh.address.1158@example.org',
	static function () {
		return WPCPM_Enrollments::fill( enrollment_fields( 'enrFRESHFILL00009', 0, 'enrolled', array( 'airtable' => array(), 'email' => 'fresh.address.1158@example.org' ) ), 'hash-address-1158', 0, array( WPCPM_Enrollments::lock_name( 0, 'fresh.address.1158@example.org' ) ) );
	}
);
ck( 'a fill of a current enrollment held by an address after another request reopened the address\'s enrollment this request had read at Dropped out: wpcpm_enr_current, nothing written, and one current enrollment',
	array( said( $fx_other ), said( $fx_fill ), $fx_titled( 'enrFRESHFILL00009' ), $oc_currents( array( $fx_x ) ) ),
	array( true, $oc_current, 0, array( $fx_x ) ) );
wpcpm_test_new_request( false );

// The cost, for a person with five enrollments, none current: the fill of a current unit asks the account's list
// once, past WordPress's copy of a query, and lets go of each post on it before reading it again.
$fx_five = array();
foreach ( range( 1, 5 ) as $fx_n ) {
	$fx_five[] = $fr_make( sprintf( 'enrFILLCOST%06d', $fx_n ), 1154, $oc_dropped );
}
/** How many of a list of post IDs are the five's. */
$fx_of_five = static function ( array $ids ) use ( $fx_five ) {
	return count( array_intersect( array_map( 'intval', $ids ), $fx_five ) );
};
/** The queries of the account's enrollments asked since a count of queries. */
$fx_account_queries = static function ( $from ) {
	return array_values(
		array_filter(
			array_slice( $GLOBALS['queries'], $from ),
			static function ( $query ) {
				return isset( $query['author'] ) && 1154 === (int) $query['author'];
			}
		)
	);
};
$fx_fields  = enrollment_fields( 'enrFILLCOST000006', 1154, 'enrolled', array( 'airtable' => array(), 'email' => 'fill.cost.1154@example.org' ) );
wpcpm_test_new_request( true );
$fx_queries = count( $GLOBALS['queries'] );
$fx_fill    = $fx_fill_locked( 1154, $fx_fields, 'hash-cost-1154' );
$fx_asked   = $fx_account_queries( $fx_queries );
ck( 'the cost of the fill\'s one-current test for a person with five enrollments: one query, asked past WordPress\'s copy of a query, ten let-gos (row and meta of each post), and five rows and five meta loaded in one priming',
	array( is_array( $fx_fill ) && $fx_fill['written'], count( $fx_asked ), array_column( $fx_asked, 'cache_results' ), $fx_of_five( array_column( $GLOBALS['cache_deletes'], 0 ) ), $fx_of_five( $GLOBALS['post_loads'] ), $fx_of_five( $GLOBALS['meta_loads'] ) ),
	array( true, 1, array( false ), 10, 5, 5 ) );
$fx_queries = count( $GLOBALS['queries'] );
$fx_again   = $fx_fill_locked( 1154, $fx_fields, 'hash-cost-1154' );
ck( 'and the same unit filled again with its hash unchanged writes nothing and asks no one-current test', array( is_array( $fx_again ) ? $fx_again['written'] : said( $fx_again ), count( $fx_account_queries( $fx_queries ) ) ), array( false, 0 ) );
wpcpm_test_new_request( false );

// A save names the values it was made on: compared under the lock with the record as the database holds it there.
$fx_changed = array( 'wpcpm_enr_changed', 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.' );
$fx_id      = $fr_make( 'enrEXPECTSAVE0001', 1156 );
$fx_record  = (array) WPCPM_Enrollments::get( $fx_id );
$fx_rows    = count( enrollment_history( 'enrEXPECTSAVE0001' ) );
$fx_fired   = count( $GLOBALS['fired'] );
$GLOBALS['wpdb']->take_hook = static function () use ( $fx_id ) {
	$GLOBALS['pmeta'][ $fx_id ][ WPCPM_Enrollments::META_NAME ] = array( 'Student Renamed' );
};
$fx_before                                  = $GLOBALS['pmeta'][ $fx_id ];
$fx_before[ WPCPM_Enrollments::META_NAME ] = array( 'Student Renamed' );
$fx_answer                                  = WPCPM_Enrollments::patch( $fx_id, array( 'hours' => '30' ), 7, 'manager', array( 'name' => $fx_record['name'], 'hours' => $fx_record['hours'] ) );
ck( 'a save made on a name another request changed at the moment the lock is taken: wpcpm_enr_changed, nothing written, no history row, no action, no lock left',
	array( said( $fx_answer ), $GLOBALS['pmeta'][ $fx_id ] === $fx_before, count( enrollment_history( 'enrEXPECTSAVE0001' ) ) - $fx_rows, count( $GLOBALS['fired'] ) - $fx_fired, $lock_row() ),
	array( $fx_changed, true, 0, 0, array() ) );
ck( 'a save made on the values as they are now, an address in other letters and with spaces and a whole map among them: taken',
	array( said( WPCPM_Enrollments::patch( $fx_id, array( 'hours' => '31' ), 7, 'manager', array( 'name' => 'Student Renamed', 'email' => ' ' . strtoupper( (string) $fx_record['email'] ) . ' ', 'registration' => $fx_record['registration'] ) ) ), fr_stored( $fx_id, 'hours' ) ),
	array( array( 'hours' => array( 'from' => $fx_record['hours'], 'to' => '31' ) ), '31' ) );
ck( 'a save that names no values is taken as before',
	array( said( WPCPM_Enrollments::patch( $fx_id, array( 'hours' => '32' ), 7, 'manager' ) ), fr_stored( $fx_id, 'hours' ) ),
	array( array( 'hours' => array( 'from' => '31', 'to' => '32' ) ), '32' ) );
ck( 'a save that names a value of a field the store does not know: refused, wpcpm_enr_field, nothing written',
	array( said( WPCPM_Enrollments::patch( $fx_id, array( 'hours' => '33' ), 7, 'manager', array( 'colour' => 'blue' ) ) ), fr_stored( $fx_id, 'hours' ) ),
	array( array( 'wpcpm_enr_field', 'The enrollment has no field colour.' ), '32' ) );

// The address alone taken off, naming the address it takes off, as the personal-data eraser asks it: under the lock,
// an enrollment corrected to another address in the moment the lock is taken keeps the corrected one, and nothing is
// written, announced or kept in its history; one that still holds the address, in any letters, loses it.
$fx_address  = $fr_make( 'enrEXPECTADDR0001', 1162, array( 'email' => 'address.only@example.org' ) );
$fx_rows     = count( enrollment_history( 'enrEXPECTADDR0001' ) );
$fx_fired    = count( $GLOBALS['fired'] );
$GLOBALS['wpdb']->take_hook = static function () use ( $fx_address ) {
	$GLOBALS['pmeta'][ $fx_address ][ WPCPM_Enrollments::META_EMAIL ] = array( 'address.corrected@example.org' );
};
$fx_before   = $GLOBALS['pmeta'][ $fx_address ];
$fx_before[ WPCPM_Enrollments::META_EMAIL ] = array( 'address.corrected@example.org' );
$fx_answer   = WPCPM_Enrollments::patch( $fx_address, array( 'email' => '' ), 0, 'system', array( 'email' => 'address.only@example.org' ) );
ck( 'the address alone taken off, naming the address it takes off, from an enrollment corrected to another address as the lock is taken: wpcpm_enr_changed, the corrected address kept, nothing written, no history row, no action, no lock left',
	array( said( $fx_answer ), $GLOBALS['pmeta'][ $fx_address ] === $fx_before, count( enrollment_history( 'enrEXPECTADDR0001' ) ) - $fx_rows, count( $GLOBALS['fired'] ) - $fx_fired, $lock_row() ),
	array( $fx_changed, true, 0, 0, array() ) );
$GLOBALS['pmeta'][ $fx_address ][ WPCPM_Enrollments::META_EMAIL ] = array( 'address.only@example.org' );
ck( 'and from one that still holds it, named in other letters and with spaces: taken off, with its history row',
	array( said( WPCPM_Enrollments::patch( $fx_address, array( 'email' => '' ), 0, 'system', array( 'email' => ' Address.Only@Example.org ' ) ) ), fr_stored( $fx_address, 'email' ), count( enrollment_history( 'enrEXPECTADDR0001' ) ) - $fx_rows ),
	array( array( 'email' => array( 'from' => 'address.only@example.org', 'to' => '' ) ), '', 1 ) );
$fx_plain = $fr_make( 'enrEXPECTADDR0002', 1163, array( 'email' => 'address.plain@example.org' ) );
$GLOBALS['wpdb']->take_hook = static function () use ( $fx_plain ) {
	$GLOBALS['pmeta'][ $fx_plain ][ WPCPM_Enrollments::META_EMAIL ] = array( 'address.corrected@example.org' );
};
ck( 'the same save naming no address, as every other caller makes it, takes off whatever address the enrollment holds under the lock, as before',
	array( said( WPCPM_Enrollments::patch( $fx_plain, array( 'email' => '' ), 0, 'system' ) ), fr_stored( $fx_plain, 'email' ) ),
	array( array( 'email' => array( 'from' => 'address.corrected@example.org', 'to' => '' ) ), '' ) );

// A save may be made on the state too: compared under the lock as any other value, and still never written by a patch.
// A school's choice of a track is such a save: sent after an Administrator enrolled the student, it changes nothing.
$fx_waits = $fr_make( 'enrEXPECTSTATE001', 1164, array( 'state' => 'registered', 'track' => '', 'status' => '' ) );
$fx_rows  = count( enrollment_history( 'enrEXPECTSTATE001' ) );
ck( 'a save made on the state the enrollment is at: taken, and the state stays',
	array( said( WPCPM_Enrollments::patch( $fx_waits, array( 'track' => 'track-a' ), 7, 'member', array( 'state' => 'registered', 'track' => '' ) ) ), fr_stored( $fx_waits, 'state' ), fr_stored( $fx_waits, 'track' ) ),
	array( array( 'track' => array( 'from' => '', 'to' => 'track-a' ) ), 'registered', 'track-a' ) );
$GLOBALS['wpdb']->take_hook = static function () use ( $fx_waits ) {
	$GLOBALS['pmeta'][ $fx_waits ][ WPCPM_Enrollments::META_STATE ] = array( 'enrolled' );
};
$fx_fired  = count( $GLOBALS['fired'] );
$fx_answer = WPCPM_Enrollments::patch( $fx_waits, array( 'track' => 'track-b' ), 7, 'member', array( 'state' => 'registered', 'track' => 'track-a' ) );
ck( 'and one whose student another request enrolled at the moment the lock is taken: wpcpm_enr_changed, the track kept, no history row, no action, no lock left',
	array( said( $fx_answer ), fr_stored( $fx_waits, 'track' ), count( enrollment_history( 'enrEXPECTSTATE001' ) ) - $fx_rows, count( $GLOBALS['fired'] ) - $fx_fired, $lock_row() ),
	array( $fx_changed, 'track-a', 1, 0, array() ) );
ck( 'the two fields that follow the state are named by no save: wpcpm_enr_use_move',
	array( said( WPCPM_Enrollments::patch( $fx_waits, array( 'hours' => '3' ), 7, 'manager', array( 'current' => '1' ) ) )[0] ?? '', said( WPCPM_Enrollments::patch( $fx_waits, array( 'hours' => '3' ), 7, 'manager', array( 'closed_from' => '' ) ) )[0] ?? '' ),
	array( 'wpcpm_enr_use_move', 'wpcpm_enr_use_move' ) );

// The history says which track: named when the row is drawn, as a mentor is, while the row keeps the short sentence.
if ( ! class_exists( 'WPCPM_Tracks' ) ) {
	class WPCPM_Tracks {
		public static function live() {
			return array(
				'Status A' => array( 'key' => 'track-a', 'label' => 'Track A' ),
				'Status B' => array( 'key' => 'track-b', 'label' => 'Old name' ),
			);
		}
	}
	class WPCPM_Program {
		public static function labels() { return array( 'Status B' => 'Track B' ); }
	}
}
$fx_names = $fr_make( 'enrEXPECTSTATE002', 1165, array( 'state' => 'registered', 'track' => '', 'status' => '' ) );
$fx_rows  = count( enrollment_history( 'enrEXPECTSTATE002' ) );
foreach ( array( 'track-a', 'track-b', 'track-gone', '' ) as $fx_track ) {
	WPCPM_Enrollments::patch( $fx_names, array( 'track' => $fx_track ), 7, 'member' );
}
$fx_named = array_slice( enrollment_history( 'enrEXPECTSTATE002' ), $fx_rows );
ck( 'a change of the track is drawn with the tracks by name, and one no live track has by its key',
	array_map( 'sentence_of', $fx_named ),
	array( 'Track set to Track A.', 'Track changed from Track A to Track B.', 'Track changed from Track B to track-gone.', 'The track track-gone was removed.' ) );
ck( 'the stored sentence names none', array_values( array_unique( array_column( $fx_named, 'message' ) ) ), array( 'Track changed.' ) );
ck( 'a row that keeps the same track on both sides, as a choice of the track already there writes it, says what was set',
	sentence_of( array( 'kind' => 'enrollment_changed', 'message' => 'Track changed.', 'data' => array( 'track' => array( 'from' => 'track-a', 'to' => 'track-a' ) ) ) ),
	'Track set to Track A.' );
ck( 'a row whose track carries no two values is drawn as it is stored',
	sentence_of( array( 'kind' => 'enrollment_changed', 'message' => 'Track changed.', 'data' => array( 'track' => array( 'changed' => true ) ) ) ),
	'Track changed.' );

$patch_fires += count( array_keys( array_slice( $GLOBALS['fired'], $fx_fired_from ), 'wpcpm_enrollment_changed', true ) );
$moved_fires += count( array_keys( array_slice( $GLOBALS['fired'], $fx_fired_from ), 'wpcpm_enrollment_moved', true ) );

echo "\n=== The store erases the address last, and an expected map is compared by its contents (release 2) ===\n";

$ea_fired_from = count( $GLOBALS['fired'] );

/** An enrollment held by its address alone, each field erase() blanks holding a value, a sealed code among them. */
$ea_make = static function ( $n ) use ( $fr_make, $fr_seal ) {
	return $fr_make(
		sprintf( 'enrERASELAST%05d', $n ),
		0,
		array(
			'email'      => sprintf( 'erase.last.%d@example.org', $n ),
			'username'   => sprintf( 'erase-last-%d', $n ),
			'graduation' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ),
		)
	);
};

/** The fields an erasure changes, as a record holds them. */
$ea_erased_part = static function ( array $record ) {
	return array_intersect_key( $record, array_flip( array( 'name', 'email', 'username', 'tutor', 'answers', 'files', 'registration', 'graduation', 'feedback', 'help_desk' ) ) );
};

// The order of erase()'s writes, from a clean erasure.
$ea_twin = $ea_make( 1 );
$ea_from = count( $GLOBALS['calls'] );
wpcpm_test_erase( $ea_twin, 7 );
$ea_keys = array();
foreach ( array_slice( $GLOBALS['calls'], $ea_from ) as $ea_call ) {
	if ( 'update_post_meta' === $ea_call[0] && (int) $ea_call[1][0] === $ea_twin ) {
		$ea_keys[] = $ea_call[1][1];
	}
}
$ea_done = $ea_erased_part( (array) WPCPM_Enrollments::get( $ea_twin ) );
ck( 'erase() writes the enrollment\'s address last of its fields, each field once',
	array( count( $ea_keys ) > 5, end( $ea_keys ), count( array_unique( $ea_keys ) ) === count( $ea_keys ) ),
	array( true, WPCPM_Enrollments::META_EMAIL, true ) );

// A request cut short at each write in turn, the address's own among them.
$ea_got    = array();
$ea_wanted = array();
foreach ( $ea_keys as $ea_i => $ea_key ) {
	$ea_id                  = $ea_make( 2 + $ea_i );
	$GLOBALS['dies_at_key'] = $ea_key;
	$ea_cut                 = false;
	try {
		wpcpm_test_erase( $ea_id, 7 );
	} catch ( RuntimeException $ea_stop ) {
		$ea_cut = true;
	}
	$GLOBALS['dies_at_key'] = '';
	$ea_record              = (array) WPCPM_Enrollments::get( $ea_id );
	$ea_got[ $ea_key ]      = array( $ea_cut, $ea_record['email'], $oc_is_erased( $ea_record ) );
	$ea_wanted[ $ea_key ]   = array( true, sprintf( 'erase.last.%d@example.org', 2 + $ea_i ), false );
}
ck( 'a request cut short at each of erase()\'s writes, up to the address\'s own: the address kept, so the record is found again by it, and is_erased() false', $ea_got, $ea_wanted );

// Cut short at its history row, after the address: every field is as a whole erasure leaves it.
$ea_id                  = $ea_make( 2 + count( $ea_keys ) );
$GLOBALS['dies_at_key'] = WPCPM_Institution_Audit::META_KIND;
$ea_cut                 = false;
try {
	wpcpm_test_erase( $ea_id, 7 );
} catch ( RuntimeException $ea_stop ) {
	$ea_cut = true;
}
$GLOBALS['dies_at_key'] = '';
$ea_record              = (array) WPCPM_Enrollments::get( $ea_id );
ck( 'a request cut short at erase()\'s history row, after the address: every field blank as a whole erasure leaves it, and is_erased() true',
	array( $ea_cut, $ea_erased_part( $ea_record ) === $ea_done, $oc_is_erased( $ea_record ) ),
	array( true, true, true ) );

// Every other field first, then the name, the username and the address last: an account-held enrollment stored with no
// address reads as erased only once every other field is blank.
ck( 'erase() writes the name, the username and the address as its last three fields, in that order',
	array_slice( $ea_keys, -3 ),
	array( WPCPM_Enrollments::META_NAME, WPCPM_Enrollments::META_USERNAME, WPCPM_Enrollments::META_EMAIL ) );

$na_make = static function ( $n ) use ( $fr_make, $fr_seal ) {
	return $fr_make(
		sprintf( 'enrNOADDR%08d', $n ),
		1180 + $n,
		array(
			'email'      => '',
			'username'   => sprintf( 'noaddr-user-%d', $n ),
			'graduation' => array( 'date' => '', 'code_date' => '2026-06-29', 'code' => $fr_seal ),
		)
	);
};
$na_twin = $na_make( 1 );
$na_from = count( $GLOBALS['calls'] );
wpcpm_test_erase( $na_twin, 7 );
$na_keys = array();
foreach ( array_slice( $GLOBALS['calls'], $na_from ) as $na_call ) {
	if ( 'update_post_meta' === $na_call[0] && (int) $na_call[1][0] === $na_twin ) {
		$na_keys[] = $na_call[1][1];
	}
}
$na_done = $ea_erased_part( (array) WPCPM_Enrollments::get( $na_twin ) );
ck( 'erase() of an account-held enrollment with no stored address writes the name and the username last, with no address write',
	array( in_array( WPCPM_Enrollments::META_EMAIL, $na_keys, true ), array_slice( $na_keys, -2 ) ),
	array( false, array( WPCPM_Enrollments::META_NAME, WPCPM_Enrollments::META_USERNAME ) ) );

$na_got    = array();
$na_wanted = array();
foreach ( $na_keys as $na_i => $na_key ) {
	$na_id                  = $na_make( 2 + $na_i );
	$GLOBALS['dies_at_key'] = $na_key;
	$na_cut                 = false;
	try {
		wpcpm_test_erase( $na_id, 7 );
	} catch ( RuntimeException $na_stop ) {
		$na_cut = true;
	}
	$GLOBALS['dies_at_key'] = '';
	$na_record              = (array) WPCPM_Enrollments::get( $na_id );
	$na_got[ $na_key ]      = array( $na_cut, $oc_is_erased( $na_record ) );
	$na_wanted[ $na_key ]   = array( true, false );
}
ck( 'an account-held enrollment stored with no address, cut short at each of erase()\'s writes: is_erased() false at every cut before the last write finishes',
	$na_got, $na_wanted );

$na_id                  = $na_make( 2 + count( $na_keys ) );
$GLOBALS['dies_at_key'] = WPCPM_Institution_Audit::META_KIND;
$na_cut                 = false;
try {
	wpcpm_test_erase( $na_id, 7 );
} catch ( RuntimeException $na_stop ) {
	$na_cut = true;
}
$GLOBALS['dies_at_key'] = '';
$na_record              = (array) WPCPM_Enrollments::get( $na_id );
ck( 'the same enrollment cut short at erase()\'s history row, after the last write: every field blank as a whole erasure leaves it, and is_erased() true',
	array( $na_cut, $ea_erased_part( $na_record ) === $na_done, $oc_is_erased( $na_record ) ),
	array( true, true, true ) );

// An expected map is compared by its contents: a map's keys in any order, at every depth; a list in its own order.
$ea_registration = array(
	'form'    => 'Student registration',
	'answers' => array(
		'Country'                => 'Poland',
		'Main Contribution Team' => 'Core',
	),
	'steps'   => array( 'account', 'profile' ),
);
$ea_map          = $fr_make( 'enrEXPECTMAP00001', 1161, array( 'registration' => $ea_registration ) );
$ea_hours        = WPCPM_Enrollments::get( $ea_map )['hours'];
$ea_turned       = array(
	'steps'   => array( 'account', 'profile' ),
	'answers' => array(
		'Main Contribution Team' => 'Core',
		'Country'                => 'Poland',
	),
	'form'    => 'Student registration',
);
ck( 'a save made on a registration map whose keys come back in another order, at every depth: taken',
	array( said( WPCPM_Enrollments::patch( $ea_map, array( 'hours' => '40' ), 7, 'manager', array( 'registration' => $ea_turned ) ) ), fr_stored( $ea_map, 'hours' ) ),
	array( array( 'hours' => array( 'from' => $ea_hours, 'to' => '40' ) ), '40' ) );
$ea_changed                       = $ea_turned;
$ea_changed['answers']['Country'] = 'Romania';
$ea_listed                        = $ea_turned;
$ea_listed['steps']               = array( 'profile', 'account' );
$ea_before                        = $GLOBALS['pmeta'][ $ea_map ];
$ea_rows                          = count( enrollment_history( 'enrEXPECTMAP00001' ) );
ck( 'the same map with one value changed, or with a list inside it in another order: wpcpm_enr_changed, nothing written, no history row',
	array( said( WPCPM_Enrollments::patch( $ea_map, array( 'hours' => '41' ), 7, 'manager', array( 'registration' => $ea_changed ) ) ), said( WPCPM_Enrollments::patch( $ea_map, array( 'hours' => '41' ), 7, 'manager', array( 'registration' => $ea_listed ) ) ), $GLOBALS['pmeta'][ $ea_map ] === $ea_before, count( enrollment_history( 'enrEXPECTMAP00001' ) ) - $ea_rows ),
	array( $fx_changed, $fx_changed, true, 0 ) );

$patch_fires += count( array_keys( array_slice( $GLOBALS['fired'], $ea_fired_from ), 'wpcpm_enrollment_changed', true ) );
$moved_fires += count( array_keys( array_slice( $GLOBALS['fired'], $ea_fired_from ), 'wpcpm_enrollment_moved', true ) );

echo "\n=== Nothing leaves the site ===\n";

ck( 'no email was sent', $GLOBALS['mails'], array() );
ck( 'the Airtable client that fails every request was never asked', WPCPM_Airtable::$asked, array() );
ck( 'no HTTP request was made', $GLOBALS['remote'], array() );
ck( 'no option was written by any insert', array( wpcpm_test_calls( 'update_option' ), wpcpm_test_calls( 'add_option' ) ), array( 0, 0 ) );
// One made row per insert() that answered a post ID, but the orphan's first insert above and each insert cut short
// before its key: each row was written, and the one answered wpcpm_enr_write and the others nothing, so none fired.
$made_written = count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type && array_key_exists( 'made', (array) ( $GLOBALS['pmeta'][ $p->ID ]['_wpcpm_log_data'][0] ?? array() ) ); } ) ) - 1 - $fx_cut_short;
$fired_names = array_values( array_unique( $GLOBALS['fired'] ) );
sort( $fired_names );
ck( 'the actions fired are wpcpm_enrollment_made, once by each insert() that answered a post ID, wpcpm_enrollment_changed, once by each patch, account given or erase that changed a field, wpcpm_enrollment_moved, once by each Reopen a check made through the states\' move(), and the two for what counts, wpcpm_enrollment_mailed and wpcpm_enrollment_removed', array( count( array_keys( $GLOBALS['fired'], 'wpcpm_enrollment_made', true ) ), count( array_keys( $GLOBALS['fired'], 'wpcpm_enrollment_changed', true ) ), count( array_keys( $GLOBALS['fired'], 'wpcpm_enrollment_moved', true ) ), $fired_names ), array( $made_written, $patch_fires, $moved_fires, array( 'wpcpm_enrollment_changed', 'wpcpm_enrollment_made', 'wpcpm_enrollment_mailed', 'wpcpm_enrollment_moved', 'wpcpm_enrollment_removed' ) ) );
ck( 'nothing was trashed', wpcpm_test_calls( 'wp_trash_post' ), 0 );

$src  = (string) file_get_contents( $class_file );
$code = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $src );
ck(
	'the class names no mail, no Airtable, no HTTP, no option, no trash, and never any; it writes its history through record_enrollment() (A6)',
	array(
		'wp_mail'                 => false !== strpos( $code, 'wp_mail' ),
		'WPCPM_Airtable'          => false !== strpos( $code, 'WPCPM_Airtable' ),
		'wp_remote_'              => false !== strpos( $code, 'wp_remote_' ),
		'WPCPM_Institution_Audit' => false !== strpos( $code, 'WPCPM_Institution_Audit::record_enrollment(' ),
		'option'                  => 1 === preg_match( '/\b(update|add|delete|get)_option\s*\(/', $code ),
		'wp_trash_post'           => false !== strpos( $code, 'wp_trash_post' ),
		'any'                     => false !== strpos( $code, "'any'" ),
	),
	array(
		'wp_mail'                 => false,
		'WPCPM_Airtable'          => false,
		'wp_remote_'              => false,
		'WPCPM_Institution_Audit' => true,
		'option'                  => false,
		'wp_trash_post'           => false,
		'any'                     => false,
	)
);
ck( 'wp_delete_post() is called in one place only, delete_all()', substr_count( $code, 'wp_delete_post(' ), 1 );
foreach ( array( $reflection->getDocComment(), $reflection->getMethod( 'by_person' )->getDocComment() ) as $doc ) {
    ck( 'the class and account reader documentation fit 120 columns', max( array_map( 'strlen', explode( "\n", $doc ) ) ) <= 120, true );
}
ck( 'do_action() is called in eight places: wpcpm_enrollment_made once, by insert(), wpcpm_enrollment_changed four times, by patch(), assign_account(), release_account() and erase(), wpcpm_enrollment_mailed twice, by stamp_mailed() and unstamp_mailed(), and wpcpm_enrollment_removed once, by remove()', array( substr_count( $code, 'do_action(' ), preg_match_all( "/do_action\(\s*'wpcpm_enrollment_made',/", $code ), preg_match_all( "/do_action\(\s*'wpcpm_enrollment_changed',/", $code ), preg_match_all( "/do_action\(\s*'wpcpm_enrollment_mailed',/", $code ), preg_match_all( "/do_action\(\s*'wpcpm_enrollment_removed',/", $code ) ), array( 8, 1, 4, 2, 1 ) );
ck( 'every wpcpm_enrollment_changed hands its listeners the change through announced(), so a sealed code is never in it', preg_match_all( "/do_action\(\s*'wpcpm_enrollment_changed',[^;]*self::announced\(/", $code ), 4 );
ck( 'the person lock and account guard each take and release in one helper', array( substr_count( $code, 'WPCPM_Lock::take(' ), substr_count( $code, 'WPCPM_Lock::release(' ) ), array( 2, 2 ) );
ck( 'register_post_status() is called in one place, and once by register_post_status()', array( preg_match_all( '/(?<!function )\bregister_post_status\s*\(/', $code ), $status_calls ), array( 1, 1 ) );

echo "\n=== delete_all() ===\n";

$keep = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not an enrollment' ) );
update_post_meta( $keep, '_other', 'kept' );
$ours = array_map(
	static function ( $p ) {
		return $p->ID;
	},
	enrollment_posts()
);
ck( 'the suite holds enrollments at both statuses before', array_values( array_unique( array_map( static function ( $id ) { return $GLOBALS['posts'][ $id ]->post_status; }, $ours ) ) ), array( 'private', 'wpcpm_removed' ) );
$GLOBALS['queries'] = array();
$GLOBALS['calls']   = array();
ck( 'every enrollment goes, the removed ones and the half-written ones too, and the count is said', WPCPM_Enrollments::delete_all(), count( $ours ) );
ck( 'none is left, and none of their meta', array( count( enrollment_posts() ), count( array_intersect( $ours, array_keys( $GLOBALS['pmeta'] ) ) ) ), array( 0, 0 ) );
ck( 'deleted for good, by wp_delete_post( $id, true ), not trashed', array( wpcpm_test_calls( 'wp_delete_post' ), count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_delete_post' === $c[0] && true === $c[1][1]; } ) ), wpcpm_test_calls( 'wp_trash_post' ) ), array( count( $ours ), count( $ours ), 0 ) );
ck( 'found at both statuses by name', array_column( $GLOBALS['queries'], 'post_status' ), array( array( 'private', 'wpcpm_removed' ) ) );
ck( 'a post of another type stays, with its meta', array( null !== get_post( $keep ), get_post_meta( $keep, '_other', true ) ), array( true, 'kept' ) );
ck( 'a second delete_all() finds nothing', WPCPM_Enrollments::delete_all(), 0 );


$guard_fields = enrollment_fields( 'enrGUARD000000000', 9901, 'enrolled', array( 'email' => 'guard.enrguard000000000@example.org', 'tutor' => array(), 'answers' => array() ) );
foreach ( array( true, false ) as $held ) {
	$GLOBALS['users'][9901] = (object) array( 'ID' => 9901, 'user_email' => 'guard@example.org' );
	if ( $held ) {
		$guard_token = WPCPM_Lock::take( 'wpcpm_account_delete_9901', 30 );
	} else {
		unset( $GLOBALS['users'][9901] );
		$GLOBALS['guard_user_copies'][9901] = (object) array( 'ID' => 9901 );
	}
	$guard_saved = array( $GLOBALS['posts'], $GLOBALS['pmeta'] );
	$guard_before = serialize( $guard_saved );
	$guard_result = WPCPM_Enrollments::insert( $guard_fields );
	ck( 'insert refuses a held guard or a missing account before any write', array( is_wp_error( $guard_result ) ? $guard_result->get_error_code() : null, serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $guard_before ), array( $held ? 'wpcpm_person_locked' : 'wpcpm_enr_field', true ) );
	if ( $held ) {
		WPCPM_Lock::release( 'wpcpm_account_delete_9901', $guard_token );
	}
	unset( $GLOBALS['guard_user_copies'][9901] );
	list( $GLOBALS['posts'], $GLOBALS['pmeta'] ) = unserialize( $guard_before );
	$GLOBALS['pcopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['qcopies'] = array();
}
$guard_fields = enrollment_fields( 'enrGUARD000000001', 9901, 'enrolled', array( 'email' => 'guard.enrguard000000001@example.org', 'tutor' => array(), 'answers' => array() ) );
foreach ( array( true, false ) as $held ) {
	$GLOBALS['users'][9901] = (object) array( 'ID' => 9901, 'user_email' => 'guard@example.org' );
	if ( $held ) {
		$guard_token = WPCPM_Lock::take( 'wpcpm_account_delete_9901', 30 );
	} else {
		unset( $GLOBALS['users'][9901] );
		$GLOBALS['guard_user_copies'][9901] = (object) array( 'ID' => 9901 );
	}
	$guard_saved = array( $GLOBALS['posts'], $GLOBALS['pmeta'] );
	$guard_before = serialize( $guard_saved );
	$guard_result = WPCPM_Enrollments::fill( $guard_fields, 'guard' );
	ck( 'fill refuses a held guard or a missing account before any write', array( is_wp_error( $guard_result ) ? $guard_result->get_error_code() : null, serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $guard_before ), array( $held ? 'wpcpm_person_locked' : 'wpcpm_enr_field', true ) );
	if ( $held ) {
		WPCPM_Lock::release( 'wpcpm_account_delete_9901', $guard_token );
	}
	unset( $GLOBALS['guard_user_copies'][9901] );
	list( $GLOBALS['posts'], $GLOBALS['pmeta'] ) = unserialize( $guard_before );
	$GLOBALS['pcopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['qcopies'] = array();
}
$guard_post = WPCPM_Enrollments::insert( enrollment_fields( 'enrGUARD000000002', 0, 'enrolled', array( 'email' => 'guard.enrguard000000002@example.org', 'tutor' => array(), 'answers' => array() ) ) );
foreach ( array( true, false ) as $held ) {
	$GLOBALS['users'][9901] = (object) array( 'ID' => 9901, 'user_email' => 'guard@example.org' );
	if ( $held ) {
		$guard_token = WPCPM_Lock::take( 'wpcpm_account_delete_9901', 30 );
	} else {
		unset( $GLOBALS['users'][9901] );
		$GLOBALS['guard_user_copies'][9901] = (object) array( 'ID' => 9901 );
	}
	$guard_saved = array( $GLOBALS['posts'], $GLOBALS['pmeta'] );
	$guard_before = serialize( $guard_saved );
	$guard_result = WPCPM_Enrollments::assign_account( $guard_post, 9901, 0, 'system' );
	ck( 'assign_account refuses a held guard or a missing account before any write', array( is_wp_error( $guard_result ) ? $guard_result->get_error_code() : null, serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $guard_before ), array( $held ? 'wpcpm_person_locked' : 'wpcpm_enr_field', true ) );
	if ( $held ) {
		WPCPM_Lock::release( 'wpcpm_account_delete_9901', $guard_token );
	}
	unset( $GLOBALS['guard_user_copies'][9901] );
	list( $GLOBALS['posts'], $GLOBALS['pmeta'] ) = unserialize( $guard_before );
	$GLOBALS['pcopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['qcopies'] = array();
}

foreach ( array( 'old held', 'new held', 'new missing', 'row refused' ) as $case ) {
	wpcpm_test_user( 9903, 'original.guard@example.org' );
	wpcpm_test_user( 9904, 'target.guard@example.org' );
	$key = 'enrROLLBACK000001';
	$post = WPCPM_Enrollments::insert( enrollment_fields( $key, 9903, 'graduated', array( 'email' => 'original.guard@example.org', 'tutor' => array(), 'answers' => array() ) ) );
	$before = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );
	$held = '';
	if ( false !== strpos( $case, 'held' ) ) {
		$name = 'wpcpm_account_delete_' . ( 'old held' === $case ? 9903 : 9904 );
		$held = WPCPM_Lock::take( $name, 30 );
	} elseif ( false !== strpos( $case, 'missing' ) ) {
		unset( $GLOBALS['users'][ 'old missing' === $case ? 9903 : 9904 ] );
	}
	if ( 'row refused' === $case ) {
		$GLOBALS['insert_fails_type'] = WPCPM_Institution_Audit::POST_TYPE;
	}
	$result = WPCPM_Enrollments::fill( array( 'key' => $key, 'user_id' => 9904, 'state' => 'graduated', 'name' => 'Changed Student' ), 'changed', $post );
	$GLOBALS['insert_fails_type'] = '';
	if ( '' !== $held ) {
		WPCPM_Lock::release( $name, $held );
	}
	ck( 'an enrollment fill protects both authors and its rollback: ' . $case, array( is_wp_error( $result ) ? $result->get_error_code() : null, array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) == unserialize( $before ), array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_account_delete_' ); } ) ) ), array( false !== strpos( $case, 'held' ) ? 'wpcpm_person_locked' : ( 'row refused' === $case ? 'wpcpm_enr_write' : 'wpcpm_enr_field' ), true, array() ) );
	unset( $GLOBALS['posts'][$post], $GLOBALS['pmeta'][$post] );
	$GLOBALS['pcopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['qcopies'] = array();
}

foreach ( array( 0, 9904 ) as $target ) {
	foreach ( array( false, true ) as $refuse_row ) {
		wpcpm_test_user( 9903, 'departed.guard@example.org' );
		wpcpm_test_user( 9904, 'target.guard@example.org' );
		$key = 'enrORPHAN00000001';
		$post = WPCPM_Enrollments::insert( enrollment_fields( $key, 9903, 'graduated', array( 'email' => 'departed.guard@example.org', 'name' => 'Original Student', 'tutor' => array(), 'answers' => array() ) ) );
		$GLOBALS['guard_user_copies'][9903] = $GLOBALS['users'][9903];
		unset( $GLOBALS['users'][9903] );
		$guard = WPCPM_Lock::take( 'wpcpm_account_delete_9903', 30 );
		$saved = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );
		$busy = WPCPM_Enrollments::fill( array( 'key' => $key, 'user_id' => $target, 'state' => 'graduated', 'name' => 'Changed Student' ), 'orphan', $post );
		ck( 'a dead enrollment author still requires its guard: ' . $target . ' ' . (int) $refuse_row, array( is_wp_error( $busy ) ? $busy->get_error_code() : null, serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $saved ), array( 'wpcpm_person_locked', true ) );
		WPCPM_Lock::release( 'wpcpm_account_delete_9903', $guard );
		$GLOBALS['insert_fails_type'] = $refuse_row ? WPCPM_Institution_Audit::POST_TYPE : '';
		$GLOBALS['calls'] = array();
		$result = WPCPM_Enrollments::fill( array( 'key' => $key, 'user_id' => $target, 'state' => 'graduated', 'name' => 'Changed Student' ), 'orphan', $post );
		$GLOBALS['insert_fails_type'] = '';
		$dead_writes = array_filter( $GLOBALS['calls'], static function ( $call ) { return 'wp_update_post' === $call[0] && 9903 === ( $call[1]['post_author'] ?? null ); } );
		ck( 'an enrollment moves off a dead author with a safe rollback: ' . $target . ' ' . (int) $refuse_row, array( is_wp_error( $result ), (int) get_post( $post )->post_author, WPCPM_Enrollments::get( $post )['name'], count( $dead_writes ), isset( $GLOBALS['guard_user_copies'][9903] ) ), array( $refuse_row, $refuse_row ? 0 : $target, $refuse_row ? 'Original Student' : 'Changed Student', 0, false ) );
		unset( $GLOBALS['posts'][$post], $GLOBALS['pmeta'][$post] );
		$GLOBALS['pcopies'] = $GLOBALS['mcopies'] = $GLOBALS['qcopies'] = array();
	}
}

echo "\n=== Who is on a track, asked of the record itself before the track is taken off ===\n";

wpcpm_test_new_request( true );
$ot_ids = array();
foreach ( array( 'A' => 'ot-track', 'B' => 'ot-track', 'C' => 'OT-Track', 'D' => 'ot-track', 'E' => '' ) as $ot_at => $ot_track ) {
	$ot_ids[ $ot_at ] = WPCPM_Enrollments::insert( enrollment_fields( 'enrONTRACK000000' . $ot_at, 0, 'A' === $ot_at ? 'enrolled' : 'graduated', array( 'track' => $ot_track, 'email' => 'on.track.' . strtolower( $ot_at ) . '@example.org', 'airtable' => array() ) ) );
}
WPCPM_Enrollments::remove( 'enrONTRACK000000D', 7 );
$ot_first = WPCPM_Enrollments::on_track( 'ot-track' );
$ot_more  = wpcpm_test_other_request( static function () { return WPCPM_Enrollments::insert( enrollment_fields( 'enrONTRACK000000F', 0, 'registered', array( 'track' => 'ot-track', 'email' => 'on.track.f@example.org', 'airtable' => array() ) ) ); } );
wpcpm_test_other_request( static function () use ( $ot_ids ) { return WPCPM_Enrollments::patch( $ot_ids['A'], array( 'track' => 'designer' ), 7, 'manager' ); } );
ck( 'on_track(): every enrollment that names the track, in the order they were made; not a removed one, nor one whose track is written another way, and nobody for no track',
	array( $ot_first, WPCPM_Enrollments::on_track( '' ), WPCPM_Enrollments::on_track( 'no-such-track' ) ),
	array( array( $ot_ids['A'], $ot_ids['B'] ), array(), array() ) );
ck( 'and asked again in the same request it knows what another request changed since: one put on the track, one moved off it', WPCPM_Enrollments::on_track( 'ot-track' ), array( $ot_ids['B'], $ot_more ) );
wpcpm_test_new_request( false );

echo "\n=== The import's fixed sentences, in the words of each mode ===\n";

// Last, since the class is the suite's only from here on: every check above ran without the switch's class.
if ( ! class_exists( 'WPCPM_People' ) ) {
	/** The one test of the mode, as these last checks set it. */
	final class WPCPM_People {
		public static $on = false;

		public static function on_site(): bool {
			return self::$on;
		}
	}
}

$old_words = array( 'Filled from Airtable.', 'Imported from Airtable', 'Changed in Airtable', 'Imported from Airtable (a record comment)', '2 notes and 1 record comment brought over from Airtable.', 'Start date changed.', 'A note that says Airtable in somebody\'s own words.' );
$old_row   = array( 'kind' => 'enrollment_filled', 'message' => 'Filled from Airtable.', 'data' => array( 'fields' => array( 'mentor' ) ) );
$old_said  = array();

foreach ( array( 'off' => false, 'on' => true ) as $old_when => $old_on ) {
	WPCPM_People::$on      = $old_on;
	$old_said[ $old_when ] = array( array_map( array( 'WPCPM_Enrollments', 'old_records_words' ), $old_words ), sentence_of( $old_row ) );
}

WPCPM_People::$on = false;
ck( 'before the switch every sentence is its own', $old_said['off'], array( $old_words, 'Filled from Airtable.' ) );
ck( 'once the site keeps the record the import\'s fixed sentences say the old records, and every other text is as stored', $old_said['on'], array( array( 'Brought over from the old records.', 'Brought over from the old records', 'Brought over from the old records', 'Brought over from the old records', '2 notes and 1 record comment brought over from the old records.', 'Start date changed.', 'A note that says Airtable in somebody\'s own words.' ), 'Brought over from the old records.' ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
