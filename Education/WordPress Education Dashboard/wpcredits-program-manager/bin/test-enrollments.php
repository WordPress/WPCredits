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
// found, never once per post (section 11, item 46).
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	wpcpm_test_call( '_prime_post_caches', array( array_map( 'intval', (array) $ids ), $update_term_cache, $update_meta_cache ) );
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

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', $postarr );

	// A post update the database refuses.
	if ( ! empty( $GLOBALS['update_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	foreach ( array( 'post_title', 'post_status', 'post_name' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = $postarr[ $field ];
		}
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	return $id;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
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
function get_post_meta( $id, $key = '', $single = false ) {
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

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

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( array() === $rows ) {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
		return true;
	}

	$set = array_fill( 0, count( $rows ), $value );

	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;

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
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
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

	return true;
}

function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );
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
 * records every call, so a check can read the statuses each one named.
 */
function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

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

			foreach ( get_post_meta( $post->ID, $clause['key'], false ) as $have ) {
				if ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) {
					$found = true;
				} elseif ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) ( $clause['value'] ?? '' ) ) ) {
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

			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && 0 === strcasecmp( (string) $have, $want ) ) {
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

	return $out;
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
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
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

$student_a = 'recSTUA000000000A'; // A Students Reports record ID kept as the key.
$student_b = 'enrSITE00000000B1'; // A key made on the site.
$students_a = 'recSTUDENTS0000A1'; // Student A's Students row.
$feedback_a = 'recFEEDBACK0000A1'; // Student A's Feedback row.

/** Every field of an enrollment, as a writer would give it. */
function enrollment_fields( $key, $user_id, $state = 'enrolled', array $over = array() ) {
	return array_merge(
		array(
			'user_id'      => $user_id,
			'key'          => $key,
			'name'         => 'Student A',
			'email'        => '  Student.A@Example.TEST ',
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
	'the public methods and their parameters are 4.4\'s, every one static, fill() and remove() among them (A15a)',
	$public_methods,
	array(
		'by_email'             => 'static ($email)',
		'by_person'            => 'static ($user_id)',
		'current_of'           => 'static ($user_id, $email = \'\')',
		'delete_all'           => 'static ()',
		'fill'                 => 'static ($fields, $hash, $post_id = 0)',
		'find_by_key'          => 'static ($key, $with_removed = false)',
		'get'                  => 'static ($post_id)',
		'init'                 => 'static ()',
		'insert'               => 'static ($fields, $actor = 0)',
		'lock_name'            => 'static ($user_id, $email = \'\')',
		'patch'                => 'static ($post_id, $changes, $actor, $ground)',
		'register_post_status' => 'static ()',
		'register_post_type'   => 'static ()',
		'remove'               => 'static ($key, $actor)',
		'with_lock'            => 'static ($user_id, $email, $work)',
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
ck( 'one post is made, no other written', array( wpcpm_test_calls( 'wp_insert_post' ), wpcpm_test_calls( 'wp_update_post' ), count( enrollment_posts() ) ), array( 1, 0, 1 ) );

$expected_meta = array();
foreach ( WPCPM_Enrollments::FIELDS as $field => $meta_key ) {
	if ( in_array( $field, array( 'airtable', 'source', 'access', 'current' ), true ) ) {
		continue;
	}
	$expected_meta[ $meta_key ] = array( 'email' === $field ? 'student.a@example.test' : wpcpm_test_as_meta( $given[ $field ] ) );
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
$removed_id  = WPCPM_Enrollments::insert( enrollment_fields( $removed_key, 0, 'enrolled', array( 'airtable' => array() ) ) );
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
ck( 'half written: the next insert takes the same post up again, never a second one, and stores the key', array( $half_again, count( $half_ids() ), wpcpm_test_calls( 'wp_insert_post' ), get_post_meta( $half_id, '_wpcpm_enr_key', true ), WPCPM_Enrollments::find_by_key( $half_key ) ), array( $half_id, 1, 0, $half_key, $half_id ) );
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
	'account' => WPCPM_Enrollments::insert( enrollment_fields( 'enrADDRESS00000P3', 22, 'enrolled', array( 'email' => $p_mail, 'airtable' => array() ) ) ),
);
$p_decoy = wp_insert_post( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => 'private', 'post_title' => 'enrADDRESS00000P4', 'post_author' => 0 ) );
$GLOBALS['pmeta'][ $p_decoy ] = array(
	'_wpcpm_enr_email' => array( 'Student.P@example.test' ),
	'_wpcpm_enr_state' => array( 'enrolled' ),
	'_wpcpm_enr_key'   => array( 'enrADDRESS00000P4' ),
);
ck( 'an address with no account takes a current enrollment of its own while an account holding the same address has one: they are two persons here', array_map( 'is_int', $p_ids ), array( 'closed' => true, 'current' => true, 'account' => true ) );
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

/** The history rows of an enrollment, as the audit's reader gives them, oldest first. */
function enrollment_history( $key ) {
	return method_exists( 'WPCPM_Institution_Audit', 'entries_for_enrollment' ) ? array_reverse( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) ) : array();
}

/** The audit rows the suite holds. */
function audit_rows() {
	return count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type; } ) );
}

/** Which record keys a row of the log is filed under. */
function audit_keys_on( $row_id ) {
	return array_values( array_filter( array( '_wpcpm_log_institution', '_wpcpm_log_sponsor', '_wpcpm_log_program', '_wpcpm_log_mcp', '_wpcpm_log_lead', '_wpcpm_log_tutor', '_wpcpm_log_enrollment', '_wpcpm_log_mentor_rec' ), static function ( $key ) use ( $row_id ) { return isset( $GLOBALS['pmeta'][ $row_id ][ $key ] ); } ) );
}

/** A row reduced to what the checks read: kind, subject, actor, ground, evidence, message and data. */
function history_row( array $row ) {
	return array( $row['kind'], $row['subject'], $row['actor'], $row['ground'], $row['evidence'], $row['message'], $row['data'] );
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
ck( 'only the two fields of the enrollment are written', array( $on_enrollment( 'update_post_meta' ), $on_enrollment( 'add_post_meta' ), $on_enrollment( 'delete_post_meta' ), wpcpm_test_calls( 'wp_update_post' ) ), array( 2, 0, 0, 0 ) );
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
ck( 'a patch that changes nothing answers array(), fires nothing and writes nothing, no history row among it', array( WPCPM_Enrollments::patch( $m_id, array( 'mentor' => 'mntSITE00000000B1', 'start' => '2026-10-15', 'hours' => 12.5, 'email' => ' Student.A@example.TEST' ), 3, 'manager' ), WPCPM_Enrollments::patch( $m_id, array(), 3, 'manager' ), $GLOBALS['actions'], wpcpm_test_writes() ), array( array(), array(), array(), $nothing ) );

$GLOBALS['actions'] = array();
$new_answers        = array( 'Main Contribution Team' => 'Training' );
$changed            = WPCPM_Enrollments::patch( $m_id, array( 'answers' => $new_answers, 'tutor' => array(), 'email' => ' Student.Z@Example.TEST ', 'hours' => 14 ), '4', 'manager' );
ck(
	'an array field and a scalar change alike, the address kept trimmed and lowercased, each to as it reads back, in the order of FIELDS',
	$changed,
	array(
		'email'   => array(
			'from' => 'student.a@example.test',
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
ck( 'and neither row holds an old or a new value of a personal field, in its message or its data', array_values( array_filter( array( 'student.a@example.test', 'student.z@example.test', 'Student A', 'Student M', 'Tutor A', 'tutor.a@example.test', 'Polyglots', 'Training', 'https://example.test/student-a' ), static function ( $value ) use ( $personal_text ) { return false !== stripos( $personal_text, str_replace( '/', '\\/', $value ) ); } ) ), array() );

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
ck( 'its history row holds what was written, and only that', isset( $part_history[ count( $part_history ) - 1 ] ) ? array( $part_history[ count( $part_history ) - 1 ]['message'], $part_history[ count( $part_history ) - 1 ]['data'], $part_history[ count( $part_history ) - 1 ]['actor'] ) : 'no row', array( 'Mentor changed from Mentor B to Mentor C.', array( 'mentor' => array( 'from' => 'mntSITE00000000B1', 'to' => 'mntSITE00000000C1' ) ), 5 ) );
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
ck( 'a mentor set where there was none reads "Mentor C was assigned."; each other field by its words', array_column( $c_history, 'message' ), array( 'Mentor C was assigned.', 'Email address changed.', 'Email address changed.' ) );
$GLOBALS['actions'] = array();
ck( 'and a mentor key no record holds is named by the key itself, as plain text', WPCPM_Enrollments::patch( $c_id, array( 'mentor' => 'mntNORECORD00000X' ), 0, 'system' ) ? ( array_column( enrollment_history( $c_key ), 'message' )[3] ?? 'no row' ) : 'no change', 'Mentor changed from Mentor C to mntNORECORD00000X.' );
++$patch_fires;
$GLOBALS['actions'] = array();
ck( 'and a mentor taken away reads "%s was unassigned.", by the name or the key', WPCPM_Enrollments::patch( $c_id, array( 'mentor' => '' ), 0, 'system' ) ? ( array_column( enrollment_history( $c_key ), 'message' )[4] ?? 'no row' ) : 'no change', 'mntNORECORD00000X was unassigned.' );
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
	return isset( $rows[0] ) ? $rows[0]['message'] : 'no row';
} )(), 'Name changed. Email address changed. WordPress.org username changed. Track changed. Track status changed. Reason changed. Institution changed. mntSITE00000000W1 was assigned. Tutor changed. Start date changed. End date changed. Hours changed. Report answers changed. Screenshots and files changed. Report last edited changed. Registration answers changed. Graduation changed. Graduation day changed. After the program changed. Feedback changed. Help desk link changed. Emails sent changed.' );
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
ck( 'every field handed over is stored, the address trimmed and lowercased, current 1', is_array( $fill_record ) ? array( $fill_record['key'], $fill_record['email'], $fill_record['state'], $fill_record['current'], $fill_record['closed_from'], $fill_record['hours'], $fill_record['answers'], $fill_record['airtable'] ) : 'no record', array( $fill_key, 'student.a@example.test', 'enrolled', '1', '', '12.5', array( 'Main Contribution Team' => 'Polyglots', 'Personal Website URL' => 'https://example.test/student-a' ), array( 'students' => 'recSTUDENTS0000A1', 'reports' => $fill_key, 'feedback' => 'recFEEDBACK0000A1' ) ) );
ck( 'the stamp holds the hash and the time it was written', is_array( $fill_record ) ? array( $fill_record['source']['hash'] ?? null, is_int( $fill_record['source']['at'] ?? null ) ) : 'no record', array( 'hash-one', true ) );
ck( 'the Airtable IDs are one row each', $fill_id ? get_post_meta( $fill_id, '_wpcpm_enr_airtable', false ) : 'no post', array( 'students:recSTUDENTS0000A1', 'reports:' . $fill_key, 'feedback:recFEEDBACK0000A1' ) );
ck( 'the key is written last of the record, the stamp after it', $fill_id ? array_slice( array_values( array_map( static function ( $c ) { return $c[1][1]; }, array_filter( $GLOBALS['calls'], static function ( $c ) use ( $fill_id ) { return 'update_post_meta' === $c[0] && $fill_id === (int) $c[1][0]; } ) ) ), -2 ) : 'no post', array( '_wpcpm_enr_key', '_wpcpm_enr_source' ) );
ck( 'fill() takes no lock: no statement of the lock was sent', count( $GLOBALS['wpdb']->statements ) - $statements_before, 0 );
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
ck( 'the same hash with another account: the author is written (item 16), and only the author', array( said( $author_answer ), get_post( $fill_id )->post_author, wpcpm_test_calls( 'wp_update_post' ) ), array( array( 'post_id' => $fill_id, 'written' => true, 'dropped' => 0 ), '42', 1 ) );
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
ck( 'the accessibility needs are never written in release 1', array( said( fill_of( filled_fields( 'recFILLI00000000I', 44, 'graduated', array( 'access' => 'needs', 'airtable' => array() ) ), 'hash-i' ) ), wpcpm_test_writes() ), array( array( 'wpcpm_enr_field', 'The enrollment\'s field access cannot hold that value.' ), $nothing ) );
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
ck( 'the post is given wpcpm_removed, and nothing else of it changes', array( get_post_status( $by_students ), get_post_meta( $by_students, '_wpcpm_enr_key', true ), wpcpm_test_calls( 'update_post_meta' ) - 7, wpcpm_test_calls( 'wp_update_post' ) ), array( 'wpcpm_removed', 'recFILLSTU000000J', 0, 1 ) );
$remove_history = enrollment_history( 'recFILLSTU000000J' );
ck( 'one history row: enrollment_changed, data removed true, on the system ground for actor 0', array( audit_rows() - $rows_before, isset( $remove_history[1] ) ? array( $remove_history[1]['kind'], $remove_history[1]['actor'], $remove_history[1]['ground'], $remove_history[1]['data'] ) : 'no row' ), array( 1, array( 'enrollment_changed', 0, 'system', array( 'removed' => true ) ) ) );
ck( 'nothing deleted, nothing trashed, nothing fired', array( wpcpm_test_calls( 'wp_delete_post' ), wpcpm_test_calls( 'wp_trash_post' ), $GLOBALS['actions'] ), array( 0, 0, array() ) );
ck( 'and the person\'s lock is let go', $lock_row(), array() );
ck( 'a reader no longer finds it; asked for removed ones, it does', array( WPCPM_Enrollments::find_by_key( 'recFILLSTU000000J' ), WPCPM_Enrollments::find_by_key( 'recFILLSTU000000J', true ) ), array( 0, $by_students ) );
$rows_before = audit_rows();
ck( 'a second remove() answers true and writes no second row', array( remove_of( 'recFILLSTU000000J', 0 ), audit_rows() - $rows_before ), array( true, 0 ) );
ck( 'an Administrator\'s remove is on the manager ground', array( remove_of( 'recFILLB00000000B', 7 ), ( enrollment_history( 'recFILLB00000000B' )[2]['ground'] ?? 'no row' ), ( enrollment_history( 'recFILLB00000000B' )[2]['actor'] ?? 'no row' ) ), array( true, 'manager', 7 ) );
ck( 'a key nothing holds answers wpcpm_enr_unknown', array( said( remove_of( 'recNOTHING000000Z', 0 ) ), said( remove_of( 'not a key', 0 ) ) ), array( array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ), array( 'wpcpm_enr_unknown', 'The enrollment was not found.' ) ) );
ck( 'an actor that is no whole number is refused', said( remove_of( $fill_key, -1 ) ), array( 'wpcpm_move_ground', 'That change is not yours to make.' ) );
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$refused_remove               = remove_of( $fill_key, 0 );
$GLOBALS['insert_fails_type'] = '';
ck( 'a removal whose row the log refuses is put back: wpcpm_enr_write, and the post stays private', array( said( $refused_remove ), get_post_status( $fill_id ) ), array( $write_refused, 'private' ) );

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

echo "\n=== Nothing leaves the site ===\n";

ck( 'no email was sent', $GLOBALS['mails'], array() );
ck( 'the Airtable client that fails every request was never asked', WPCPM_Airtable::$asked, array() );
ck( 'no HTTP request was made', $GLOBALS['remote'], array() );
ck( 'no option was written by any insert', array( wpcpm_test_calls( 'update_option' ), wpcpm_test_calls( 'add_option' ) ), array( 0, 0 ) );
ck( 'the one action fired is wpcpm_enrollment_changed, once by each patch that changed a field, and never by insert()', array( count( $GLOBALS['fired'] ), array_values( array_unique( $GLOBALS['fired'] ) ) ), array( $patch_fires, array( 'wpcpm_enrollment_changed' ) ) );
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
ck( 'do_action() is called in one place only, for 4.1\'s wpcpm_enrollment_changed', array( substr_count( $code, 'do_action(' ), preg_match_all( "/do_action\(\s*'wpcpm_enrollment_changed',/", $code ) ), array( 1, 1 ) );
ck( 'the lock is taken in one place only, with_lock(), and let go there', array( substr_count( $code, 'WPCPM_Lock::take(' ), substr_count( $code, 'WPCPM_Lock::release(' ) ), array( 1, 1 ) );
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

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
