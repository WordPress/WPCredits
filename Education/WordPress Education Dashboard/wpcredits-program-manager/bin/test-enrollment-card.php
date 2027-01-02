<?php
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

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
	public $post_date = '0000-00-00 00:00:00';
	public $post_date_gmt = '0000-00-00 00:00:00';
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

	// A listener that throws at a move, for the checks of what a move leaves set when its work is cut short.
	if ( ! empty( $GLOBALS['throw_at_moved'] ) && 'wpcpm_enrollment_moved' === $hook ) {
		$GLOBALS['throw_at_moved'] = false;

		throw new RuntimeException( 'A listener failed.' );
	}

	$GLOBALS['actions'][] = array_merge( array( $hook ), $args );
	$GLOBALS['fired'][]   = $hook; // Every action of the run, never cleared.
	$GLOBALS['events'][]  = 'action ' . $hook;

	// The product's own listener of a changed enrollment writes the pair's row, as it does in a request.
	if ( 'wpcpm_enrollment_changed' === $hook && empty( $GLOBALS['assigned_off'] ) && class_exists( 'WPCPM_Mentor_Assigned' ) ) {
		// What the enrollment's state was when the pair's listener met the change.
		if ( isset( $args[0] ) && class_exists( 'WPCPM_Enrollments' ) ) {
			$met = WPCPM_Enrollments::find_by_key( (string) $args[0] );
			$now = $met > 0 ? WPCPM_Enrollments::get( $met ) : null;

			$GLOBALS['assigned_calls'][] = array( (string) $args[0], null === $now ? '' : (string) $now['state'] );
		}

		WPCPM_Mentor_Assigned::on_changed( ...$args );

		// A teller that comes at once, for the checks of what a mentor is told in the same request.
		if ( ! empty( $GLOBALS['tell_at_once'] ) ) {
			WPCPM_Mentor_Assigned::tell_owed();
		}
	}

	// With the emails' listeners turned on, as the plugin hooks them: the pair's, then the emails' (priority 20).
	if ( ! empty( $GLOBALS['emails_on'] ) && class_exists( 'WPCPM_Enrollment_Emails' ) ) {
		if ( 'wpcpm_enrollment_moved' === $hook ) {
			if ( class_exists( 'WPCPM_Mentor_Assigned' ) ) {
				WPCPM_Mentor_Assigned::on_moved( ...$args );
			}

			WPCPM_Enrollment_Emails::on_moved( ...$args );
		}

		if ( 'wpcpm_enrollment_changed' === $hook ) {
			WPCPM_Enrollment_Emails::on_changed( ...$args );
		}
	}
}

function wp_next_scheduled( $hook, $args = array() ) {
	return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false;
}

function wp_schedule_single_event( $at, $hook, $args = array() ) {
	$GLOBALS['cron'][ $hook ] = (int) $at;

	return true;
}

function maybe_serialize( $value ) {
	return is_array( $value ) || is_object( $value ) ? serialize( $value ) : $value;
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

function current_time( $type, $gmt = 0 ) {
	return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time();
}

function get_date_from_gmt( $date, $format = 'Y-m-d H:i:s' ) {
	return $date;
}

function absint( $number ) {
	return abs( (int) $number );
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

	// One row of this type refused, the next accepted: the move's history row, and not the change's after it.
	if ( ! empty( $GLOBALS['insert_fails_once'] ) && $GLOBALS['insert_fails_once'] === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['insert_fails_once'] = '';

		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	if ( ! empty( $GLOBALS['insert_fails'] ) || ( isset( $GLOBALS['insert_fails_type'] ) && $GLOBALS['insert_fails_type'] === ( $postarr['post_type'] ?? '' ) ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content', 'post_date', 'post_date_gmt' ) as $field ) {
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

	// A post update the database refuses.
	if ( ! empty( $GLOBALS['update_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	// The words too: since eraser fix 7 a history row's are written by an update, after the key that lists it.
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

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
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

	// The set of pairs the mentors were told is kept, so the teller reads what it wrote.
	if ( 'wpcpm_mentees_told' === $name ) {
		$GLOBALS['opts'][ $name ] = $value;
	}

	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name ) );
	return true;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array(
		$to,
		$subject,
		'context' => class_exists( 'WPCPM_Mail' ) ? WPCPM_Mail::take_context() : '',
		'body'    => $message,
		'headers' => $headers,
	);

	return empty( $GLOBALS['refuse_mail'] );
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
				} elseif ( is_scalar( $have ) && in_array( wpcpm_test_loose( $have ), array_map( 'wpcpm_test_loose', (array) ( $clause['value'] ?? '' ) ), true ) ) {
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

function cache_users( $ids ) {}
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

require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/stubs/erasure-mark.php';

/**
 * The options table of the lock, with one more door: a check can play another request once, just before the next
 * lock is taken, so the stored record changes between the writer's first read and its lock (`$take_hook`).
 */
class WPCPM_Test_Take_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;

	/** @var string[] The names of the pair rows written, one for each write. */
	public $pair_writes = array();

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	/** The pairs' rows as the teller lists them: by name prefix, in the order they were written. */
	public function get_results( $sql, $output = 'ARRAY_A' ) {
		$q = "'((?:[^'\\\\]|\\\\.)*)'";

		if ( ! preg_match( '/^SELECT option_id, option_name, option_value FROM wp_options WHERE option_name LIKE ' . $q . ' AND option_id > (\d+) ORDER BY option_id ASC LIMIT (\d+)$/', (string) $sql, $m ) ) {
			return array();
		}

		$prefix = str_replace( array( '\\_', '\\%' ), array( '_', '%' ), stripslashes( $m[1] ) );
		$prefix = substr( $prefix, 0, -1 );
		$rows   = array();

		foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
			if ( 0 === strpos( (string) $name, $prefix ) ) {
				$id = $this->row_id( (string) $name );

				if ( $id > (int) $m[2] ) {
					$rows[] = array(
						'option_id'    => $id,
						'option_name'  => (string) $name,
						'option_value' => is_array( $GLOBALS['opts'][ $name ] ) ? serialize( $GLOBALS['opts'][ $name ] ) : (string) $GLOBALS['opts'][ $name ],
					);
				}
			}
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['option_id'] <=> $b['option_id'];
			}
		);

		return array_slice( $rows, 0, (int) $m[3] );
	}

	/** @var array<string, int> Each row's ID, given when it is first written. */
	private $row_ids = array();

	private function row_id( $name ) {
		if ( ! isset( $this->row_ids[ $name ] ) ) {
			$this->row_ids[ $name ] = count( $this->row_ids ) + 1;
		}

		return $this->row_ids[ $name ];
	}

	public function query( $sql ) {
		// The pair's row of a new mentor, as `WPCPM_Mentor_Assigned` writes it: a value kept as WordPress stores it.
		$q = "'((?:[^'\\\\]|\\\\.)*)'";

		if ( preg_match( '/^INSERT INTO wp_options \(option_name, option_value, autoload\) VALUES \(' . $q . ', ' . $q . ", 'off'\\) ON DUPLICATE KEY UPDATE/", (string) $sql, $m ) ) {
			$GLOBALS['opts'][ stripslashes( $m[1] ) ] = unserialize( stripslashes( $m[2] ) );
			$this->pair_writes[]                      = stripslashes( $m[1] );
			$this->row_id( stripslashes( $m[1] ) );

			return 1;
		}

		// A pair's row goes only while it holds the value read.
		if ( preg_match( '/^DELETE FROM wp_options WHERE option_name = ' . $q . ' AND option_value = ' . $q . '$/', (string) $sql, $m ) && false !== strpos( $m[1], 'mentee_owed_' ) ) {
			$name = stripslashes( $m[1] );

			if ( ! array_key_exists( $name, $GLOBALS['opts'] ) || serialize( $GLOBALS['opts'][ $name ] ) !== stripslashes( $m[2] ) ) {
				return 0;
			}

			unset( $GLOBALS['opts'][ $name ] );

			return 1;
		}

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

define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// The live tracks, as the Track Builder compiles them (`WPCPM_Tracks::live()` reads them once per request): two tracks,
// the first with a name the Program's labels give it, the second with the label its row carries.
$GLOBALS['opts']['wpcpm_tracks'] = array(
	'Track A Status' => array(
		'key'   => 'track-a',
		'label' => 'Track A Row',
	),
	'Track B Status' => array(
		'key'   => 'track-b',
		'label' => 'Track B Row',
	),
);

$GLOBALS['settings']       = array();
$GLOBALS['people_on_site'] = false;
$GLOBALS['uid']            = 7;
$GLOBALS['manage']         = array( 7 );
$GLOBALS['umeta']          = array();
$GLOBALS['umeta_writes']   = array();
$GLOBALS['redirects']      = array();
$GLOBALS['nonces_made']    = 0;
$GLOBALS['scripts']        = array();

/** What the card reads of the settings: the one that says whether the site keeps the record. */
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) {
		if ( 'people_on_site' === $key ) {
			return $GLOBALS['people_on_site'];
		}

		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}

	public static function get() {
		return $GLOBALS['settings'];
	}
}

/** What stops a handler that does not return: a redirect, or a refusal that dies. */
class Wpcpm_Test_Redirected extends Exception {}
class Wpcpm_Test_Died extends Exception {}

function get_option( $name, $fallback = false ) {
	$GLOBALS['opt_reads'][ $name ] = ( $GLOBALS['opt_reads'][ $name ] ?? 0 ) + 1;

	// A change played at a read of an option: a freeze that begins after a handler has looked, for one.
	if ( isset( $GLOBALS['on_option_read'] ) && is_callable( $GLOBALS['on_option_read'] ) ) {
		( $GLOBALS['on_option_read'] )( $name );
	}

	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_textarea( $s ) { return esc_html( $s ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function is_admin() { return false; }
function is_email( $value ) { return false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : false; }
function wp_date( $format, $timestamp = null, $zone = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function date_i18n( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function home_url( $path = '' ) { return 'https://example.org' . $path; }
function admin_url( $path = '' ) { return home_url( '/wp-admin/' . $path ); }
function add_filter( ...$args ) {}
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
function get_locale() { return 'en_US'; }
function remove_accents( $text, $locale = '' ) { return (string) $text; }
function selected( $selected, $current = true, $display = true ) {
	$out = (string) $selected === (string) $current ? ' selected="selected"' : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function wp_script_is( $handle, $list = 'enqueued' ) { return in_array( $handle, $GLOBALS['scripts'], true ); }
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) { $GLOBALS['scripts'][] = $handle; return true; }
function wp_enqueue_script( $handle ) {}
function wp_style_is( $handle, $list = 'enqueued' ) { return 'registered' === $list && isset( $GLOBALS['style_src'][ $handle ] ); }
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['style_src'][ $handle ] = $src; }
require_once __DIR__ . '/stubs/add-query-arg.php';

// What a form posts and a handler checks: a nonce the suite reads by its action, a referer, and the two ways a request ends.
function wp_create_nonce( $action ) { return 'nonce:' . $action; }
function wp_referer_field( $display = true ) { return '<input type="hidden" name="_wp_http_referer" value="/wp-admin/">'; }
function check_admin_referer( $action = -1, $arg = '_wpnonce' ) {
	if ( ! isset( $_POST[ $arg ] ) || 'nonce:' . $action !== $_POST[ $arg ] ) {
		throw new Wpcpm_Test_Died( 'nonce' );
	}

	return 1;
}
function wp_die( $message = '', $title = '', $args = array() ) {
	throw new Wpcpm_Test_Died( 'die:' . ( is_int( $title ) ? $title : ( is_array( $args ) && isset( $args['response'] ) ? $args['response'] : $args ) ) . ':' . $message );
}
function wp_safe_redirect( $url, $status = 302 ) {
	$GLOBALS['redirects'][] = $url;
	throw new Wpcpm_Test_Redirected( $url );
}

// Core's user meta, as the Flash keeps its queue in it: a write unslashes what it is given, as core does; each is recorded.
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function get_user_meta( $id, $key = '', $single = false ) {
	$held = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : '';

	return $single ? $held : ( '' === $held ? array() : array( $held ) );
}
function update_user_meta( $id, $key, $value ) {
	$GLOBALS['umeta_writes'][]               = array( (int) $id, $key );
	$GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value );
	return true;
}
function delete_user_meta( $id, $key, $value = '' ) {
	$GLOBALS['umeta_writes'][] = array( (int) $id, $key );
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return true;
}

require_once __DIR__ . '/stubs/caps.php';

/** The dashboard's address of a view, as the page prints it. */
class WPCPM_Administrators_Dashboard {
	public static function view_url( $view = 'overview' ) {
		return 'https://example.org/administrator-dashboard/?wpcpm_view=' . $view;
	}
}

/** The Student Report Card's address, as the card links to it. */
class WPCPM_Students_Dashboard {
	public static $calls = array();

	public static function page_url() {
		return home_url( '/student-report-card/' );
	}

	public static function card_url( $student_id ) {
		self::$calls[] = (int) $student_id;
		return 'https://example.org/student-card/?student=' . (int) $student_id;
	}
}

// The tracks' names, as `WPCPM_Program::labels()` reads them: the first track has one, the second has none and is read by its row's label.
function apply_filters( $hook, $value, ...$args ) {
	if ( 'wpcpm_program_labels' === $hook ) {
		return array( 'Track A Status' => 'Track A Label' );
	}

	if ( 'wpcpm_program_hours_targets' === $hook ) {
		return array( 'Track B Status' => 150 );
	}

	return $value;
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';

// Read once here, as a request reads them: the suite empties its options table further down.
WPCPM_Tracks::live();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-assigned.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-emails.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-history.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-record.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tutors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-track.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $part = -1 ) { return parse_url( (string) $url, $part ); }
}
function wp_parse_str( $query, &$out ) { parse_str( (string) $query, $out ); }
function wp_get_referer() { return $GLOBALS['referer'] ?? false; }
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once __DIR__ . '/stubs/presence.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';

// What a decision sends, real: the mail stack the emails send through, with wp_mail() recording, and the graduation.
function get_user_locale( $id ) { return 'en_US'; }
function determine_locale() { return 'en_US'; }
function switch_to_locale( $locale ) { return true; }
function restore_previous_locale() { return true; }
function get_bloginfo( $key = '' ) { return 'School A'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function get_users( $args = array() ) { return array(); }
function wp_login_url() { return home_url( '/wp-login.php' ); }
function wp_lostpassword_url() { return wp_login_url(); }
require_once __DIR__ . '/stubs/specialchars.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
// A school's name is judged by the sponsors' rule for test names (`WPCPM_Test_Institutions::is_test()`).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-person-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-airtable-row.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
if ( ! class_exists( 'WPCPM_Form_Guard' ) ) { class WPCPM_Form_Guard { public static function policy_url() { return 'https://example.org/privacy/'; } } }

$card_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-card.php';
$card_here = file_exists( $card_file );

if ( $card_here ) {
	require_once $card_file;
}

WPCPM_Enrollments::register_post_status();

$fail  = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

// ------------------------------------------------------------------ the world: posts, accounts and what a request holds

/** Put a post and its meta straight into the stand-in's tables. */
function seed( $type, $status, $title, $author, array $meta ) {
	$GLOBALS['next_id'] = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 500;

	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id'];
	$post->post_type   = $type;
	$post->post_status = $status;
	$post->post_title  = $title;
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;

	foreach ( $meta as $key => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ $key ] = array( $value );
	}

	return $post->ID;
}

function mentor( $key, $name, $state, $author = 0 ) {
	$fields = array(
		'key'         => $key,
		'state'       => $state,
		'name'        => $name,
		'email'       => strtolower( $key ) . '@example.org',
		'profile'     => '',
		'country'     => '',
		'languages'   => array(),
		'expertise'   => array(),
		'sponsorship' => array(),
		'hours'       => '',
		'application' => 0,
		'since'       => 0,
	);
	$meta   = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] = $value;
	}

	return seed( WPCPM_Mentor_Records::POST_TYPE, 'private', $key, $author, $meta );
}

/** An enrollment's fields as the record keeps them, the card's subject by default. */
function enrollment_fields( $key, array $over = array() ) {
	return array_merge(
		array(
			'key'          => $key,
			'name'         => 'Pădure Înaltă',
			'email'        => 'padure@example.org',
			'username'     => '',
			'track'        => 'track-a',
			'status'       => 'Track A Status',
			'state'        => WPCPM_Enrollment_States::ENROLLED,
			'current'      => '1',
			'closed_from'  => '',
			'reason'       => '',
			'institution'  => 'recSCH00000000001',
			'mentor'       => 'mntSITE0000000001',
			'tutor'        => array(
				'name'     => 'Tutor A',
				'email'    => 'tutor@example.edu',
				'official' => array( 'recOFF00000000001' ),
			),
			'start'        => '2026-09-01',
			'end'          => '',
			'hours'        => '12',
			'answers'      => array(),
			'files'        => array(),
			'edited'       => '',
			'registration' => array(),
			'access'       => '',
			'graduation'   => array(),
			'graduates_on' => '',
			'alumni'       => array(),
			'feedback'     => array(),
			'help_desk'    => '',
			'mailed'       => array(),
			'source'       => array(),
		),
		$over
	);
}

/** Seed one enrollment under an account (0 for none) at a status of the post. */
function enroll( $key, $author, array $over = array(), $status = 'private' ) {
	$fields = enrollment_fields( $key, $over );
	$meta   = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Enrollments::FIELDS[ $field ] ] = $value;
	}

	$meta[ WPCPM_Enrollments::META_AIRTABLE ] = array();

	return seed( WPCPM_Enrollments::POST_TYPE, $status, $key, $author, $meta );
}

/** The meta of an enrollment's post as it is now. */
function stored_of( $post_id ) {
	return WPCPM_Enrollments::get( $post_id );
}

$removed = WPCPM_People_Keys::STATUS_REMOVED;
$school  = 'recSCH00000000001';
$school2 = 'recSCH00000000002';
$m1      = 'mntSITE0000000001';
$m2      = 'mntSITE0000000002';
$m3      = 'mntSITE0000000003';
$m4      = 'mntSITE0000000004';
$m5      = 'mntSITE0000000005';
$e1      = 'enrSITE0000000101';
$e2      = 'enrSITE0000000102';
$e3      = 'enrSITE0000000103';
$e4      = 'enrSITE0000000104';
$e5      = 'enrSITE0000000105';
$e6      = 'enrSITE0000000106';
$e7      = 'enrSITE0000000107';
$e8      = 'enrSITE0000000108';
$e9      = 'enrSITE0000000109';
$e10     = 'enrSITE0000000110';
$e11     = 'enrSITE0000000111';

wpcpm_test_user( 101, 'padure@example.org' );
wpcpm_test_user( 103, 'dropped@example.org' );
wpcpm_test_user( 104, 'paused@example.org' );
wpcpm_test_user( 105, 'graduate@example.org' );
wpcpm_test_user( 106, 'waiting@example.org' );
wpcpm_test_user( 107, 'second@example.org' );
wpcpm_test_user( 108, 'third@example.org' );

// The schools, as the index keeps them, and the tutors School A lists, as its record keeps them.
$GLOBALS['opts']['wpcpm_institutions_index'] = array(
	'v'    => 1,
	'read' => 0,
	'rows' => array(
		$school  => array( 'name' => 'School A' ),
		$school2 => array( 'name' => 'School B' ),
	),
);
seed(
	WPCPM_Institution_Record::POST_TYPE,
	'private',
	$school,
	0,
	array(
		WPCPM_Institution_Record::META_RECORD  => $school,
		WPCPM_Institution_Record::META_ANSWERS => array(
			'tutors' => array(
				array(
					'name'  => 'Tutor A',
					'email' => 'tutor@example.edu',
				),
				array(
					'name'  => 'Tutor B',
					'email' => 'second.tutor@example.edu',
				),
			),
		),
	)
);

mentor( $m1, 'Źdźbło Łąkowe', 'active', 21 );
mentor( $m2, 'Mentor Two', 'active', 22 );
mentor( $m3, 'Mentor Three', 'inactive', 0 );
mentor( $m5, 'Mentor Five', 'active', 25 );
mentor( $m4, 'Removed Mentor', 'active', 0 );
$GLOBALS['posts'][ $GLOBALS['next_id'] ]->post_status = $removed;

// The Welcome email stamps the card reads: the day a stamp was written, at noon UTC.
$day_stamp = gmmktime( 12, 0, 0, 12, 20, 2026 );

$id1 = enroll( $e1, 101 );
$id2 = enroll( $e2, 102, array( 'name' => 'Account Gone' ) ); // Account 102 was deleted: no such user is seeded.
$id3 = enroll(
	$e3,
	103,
	array(
		'name'    => 'Dropped Student',
		'state'   => WPCPM_Enrollment_States::DROPPED_OUT,
		'current' => '',
		'reason'  => 'Withdrew',
		'mentor'  => '',
		'tutor'   => array(),
		'end'     => '2026-11-01',
	)
);
$id4 = enroll( $e4, 104, array( 'name' => 'Paused Student', 'state' => WPCPM_Enrollment_States::PAUSED ) );
$id5 = enroll(
	$e5,
	105,
	array(
		'name'       => 'Graduate Student',
		'state'      => WPCPM_Enrollment_States::GRADUATED,
		'current'    => '',
		'graduation' => array(
			'date'      => '2026-12-20',
			'code'      => 'CODE-MARKER-A',
			'code_date' => '2026-12-20',
			'codes'     => array( 'track-a' => 'CODE-MARKER-B' ),
		),
	)
);
$id6 = enroll( $e6, 106, array( 'name' => 'Waiting Student', 'state' => WPCPM_Enrollment_States::REGISTERED, 'mentor' => '', 'graduates_on' => '2026-12-28' ) );
$id7 = enroll( $e7, 107, array( 'name' => 'Removed Student' ), $removed );
$id9  = enroll(
	$e9,
	109,
	array(
		'name'   => 'Markup Student',
		'state'  => WPCPM_Enrollment_States::DROPPED_OUT,
		'current' => '',
		'reason' => '<b>Moved</b> & "away"',
		'tutor'  => array(
			'name'  => '<i>Tutor</i>',
			'email' => 'markup.tutor@example.edu',
		),
	)
);
$id10 = enroll( $e10, 110, array( 'name' => 'Status Student', 'status' => 'Track B Status' ) ); // The record's status is not the live track's.
$id11 = enroll( $e11, 111, array( 'name' => 'Old Track Student', 'track' => 'track-retired', 'status' => 'Track B Status' ) );
$id8 = enroll(
	$e8,
	108,
	array(
		'name'   => 'Reason Student',
		'reason' => 'Left a note behind',
	)
);

/** What a recorder holds now, to be compared after a drawing. */
function recorded() {
	return array(
		'writes'  => wpcpm_test_writes(),
		'umeta'   => $GLOBALS['umeta_writes'],
		'remote'  => $GLOBALS['remote'],
		'mails'   => $GLOBALS['mails'],
		'actions' => $GLOBALS['actions'],
		'options' => wpcpm_test_calls( 'update_option' ) + wpcpm_test_calls( 'add_option' ),
	);
}

/**
 * Start a request as an Administrator the Flash has taken nothing for yet: a request remembers what it took, and an
 * account that has taken a channel in this run would be told the same again. A viewer who may not manage stays as given.
 */
function as_admin( $viewer, $follow ) {
	if ( 7 === (int) $viewer && ! $follow ) {
		$GLOBALS['admins'] = isset( $GLOBALS['admins'] ) ? $GLOBALS['admins'] + 1 : 7000;
		$GLOBALS['manage'][] = $GLOBALS['admins'];
		$viewer = $GLOBALS['admins'];
	} elseif ( 7 === (int) $viewer ) {
		$viewer = $GLOBALS['uid'];
	}

	$GLOBALS['uid']                  = $viewer;
	WPCPM_Students_Dashboard::$calls = array();
}

/** The card as one request draws it: the viewer, the setting, the key asked for, and the frame the view hands it. */
function draw( $key, $viewer = 7, $on_site = true, $frame = true, $follow = false, array $get = array() ) {
	if ( ! class_exists( 'WPCPM_Enrollment_Card' ) ) {
		return '';
	}

	as_admin( $viewer, $follow );
	$GLOBALS['people_on_site'] = $on_site;
	$_GET                      = $get;
	$frame                     = $frame
		? array(
			'page_name' => 'Administrator Dashboard',
			'messages'  => static function () {
				echo '<div class="frame-messages">MESSAGES</div>';
			},
		)
		: array();

	ob_start();
	WPCPM_Enrollment_Card::render( $key, $frame );

	return (string) ob_get_clean();
}

/** Send the details form as one request does; what the handler ended with, and what it left. */
function save( $key, array $fields, $viewer = 7, $on_site = true, $nonce = true ) {
	as_admin( $viewer, false );
	$GLOBALS['people_on_site'] = $on_site;
	$GLOBALS['redirects']      = array();
	$_POST                     = array_merge(
		array(
			'action'   => 'wpcpm_enrollment_details',
			'key'      => $key,
			'_wpnonce' => $nonce ? 'nonce:wpcpm_enrollment_details_' . $key : 'nonce:stale',
		),
		$fields
	);
	$ended                     = 'returned';

	if ( ! class_exists( 'WPCPM_Enrollment_Card' ) ) {
		$_POST = array();

		return array( 'uid' => 0, 'ended' => 'no class', 'url' => '', 'flash' => '', 'text' => '' );
	}

	try {
		WPCPM_Enrollment_Card::handle_details();
	} catch ( Wpcpm_Test_Redirected $redirected ) {
		$ended = 'redirected';
	} catch ( Wpcpm_Test_Died $died ) {
		$ended = $died->getMessage();
	}

	$_POST = array();
	$flash = WPCPM_Flash::peek( 'enrollment-card' );

	return array(
		'uid'   => $GLOBALS['uid'],
		'ended' => $ended,
		'url'   => $GLOBALS['redirects'] ? $GLOBALS['redirects'][0] : '',
		'flash' => is_array( $flash ) ? $flash : array(),
		'text'  => is_array( $flash ) && isset( $flash['text'] ) ? $flash['text'] : '',
	);
}

/** The history rows the audit holds about an enrollment, as the store wrote them. */
function history_of( $key ) {
	return WPCPM_Institution_Audit::entries_for_enrollment( $key, 50 );
}

/** The label and value of each row of the item's key and value table, as the words a reader reads. */
function kv_rows( $html ) {
	$rows = array();

	if ( ! preg_match( '#<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue"[^>]*><tbody[^>]*>(.*?)</tbody></table>#s', $html, $body ) ) {
		return $rows;
	}

	preg_match_all( '#<tr role="row">(.*?)</tr>#s', $body[1], $trs );

	foreach ( $trs[1] as $tr ) {
		preg_match_all( '#<t[dh] ([^>]*)>(.*?)</t[dh]>#s', $tr, $tds, PREG_SET_ORDER );
		$rows[] = array_map(
			static function ( $cell ) {
				return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<wbr>', '', $cell[2] ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) ) );
			},
			$tds
		);
	}

	return $rows;
}

/** The value a row of the table holds, by its label; null when there is no such row. */
function kv( $html, $label ) {
	foreach ( kv_rows( $html ) as $row ) {
		if ( $label === $row[0] ) {
			return $row[1];
		}
	}

	return null;
}

/** The labels of the table's rows. */
function kv_labels( $html ) {
	return array_map(
		static function ( $row ) {
			return $row[0];
		},
		kv_rows( $html )
	);
}

/** Everything a drawing holds, as one text a reader could read, tags off. */
function words_of( $html ) {
	return html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' );
}

/** One row of the key and value table as the card draws it. */
function tr( $label, $value, $empty = false ) {
	return '<tr role="row"><th scope="row" role="rowheader" class="wpcpm-ui-cell--text">' . esc_html( $label ) . '</th><td class="wpcpm-ui-cell--text' . ( $empty ? ' wpcpm-ui-cell--empty' : '' ) . '" role="cell">' . esc_html( $value ) . '</td></tr>';
}

$students_url = 'https://example.org/administrator-dashboard/?wpcpm_view=students&wpcpm_enrollment=';
$line   = 'Read only: the site does not keep the record now. Change students and mentors in Airtable.';
$line_p = '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . $line . '</p>';
$back   = '<p class="wpcpm-ui-back"><a href="https://example.org/administrator-dashboard/?wpcpm_view=students" aria-label="Back to All students">' . WPCPM_Icons::svg( 'chevron-down', 16 ) . 'All students</a></p>';
$top    = static function ( $page ) use ( $back ) { return '<header class="wpcpm-head"><div class="wpcpm-head__copy"><div class="wpcpm-ui-head-row">' . $page . '</div>' . $back; };
$gone   = $top( 'Administrator Dashboard' ) . '<h2 class="wpcpm-head__title">Students</h2><p class="wpcpm-head__lede">This enrollment is not on the site&#039;s record.</p></div></header><div class="frame-messages">MESSAGES</div>';
$marker = '<div class="frame-messages">MESSAGES</div>';
$table  = static function ( array $rows ) {
	return '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table" aria-labelledby="wpcpm-enrollment-record-title"><tbody role="rowgroup">' . implode( '', $rows ) . '</tbody></table>';
};
$header = '<h2 class="wpcpm-head__title" id="wpcpm-enrollment-record-title">Pădure Înaltă</h2>'
	. '<p class="wpcpm-ui-item__facts"><span class="wpcpm-status wpcpm-status--green">Enrolled</span><span class="wpcpm-ui-item__run"><span class="wpcpm-ui-item__fact">Track A Label</span><span class="wpcpm-ui-item__fact">School A</span><span class="wpcpm-ui-item__fact">Started September 1, 2026</span><span class="wpcpm-ui-item__fact">Mentor: Źdźbło Łąkowe</span></span></p>';
$head   = $top( 'Administrator Dashboard' ) . $header . '</div></header>';
$bare   = $top( '' ) . $header . '</div></header>';
$rows_e1 = array(
	str_replace( 'ADDRESS', '<a href="mailto:padure@example.org">padure@example.org</a>', tr( 'Email address', 'ADDRESS' ) ),
	tr( 'Track', 'Track A Label' ),
	tr( 'Institution', 'School A' ),
	tr( 'Mentor', 'Źdźbło Łąkowe' ),
	str_replace( 'ADDRESS', 'Tutor A <span class="wpcpm-ui-cell__sub"><a href="mailto:tutor@example.edu">tutor@example.edu</a></span>', tr( 'Tutor', 'ADDRESS' ) ),
	tr( 'Start date', 'September 1, 2026' ),
	tr( 'End date', 'Not recorded', true ),
	tr( 'Hours', '12 h' ),
	tr( 'Welcome email', 'Not sent yet' ),
	tr( 'Graduation date', 'Not recorded', true ),
	str_replace( 'WAY', '<a href="https://example.org/student-card/?student=101">Open the Student Report Card</a>', tr( 'Student Report Card', 'WAY' ) ),
	str_replace( 'KEY', '<code class="wpcpm-ui-item__ref">' . $e1 . '</code>', tr( 'Enrollment key', 'KEY' ) ),
);
$article = '<article class="wpcpm-enrollment-record wpcpm-ui-item" id="wpcpm-enrollment-record">';

/** One inner fold of a drawing: whether it is open, its title and its body; null when there is none of that title. */
function fold_of( $html, $title ) {
	$found = preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?[^>]*><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">' . preg_quote( $title, '#' ) . '</span>.*?</summary><div class="wpcpm-ui-fold__body">(.*?)</div></details>#s', $html, $m );

	return $found ? array( 'open' => '' !== $m[1], 'body' => $m[2] ) : null;
}

/** The fields of a form as the card draws them: name => value, over the inputs and the selected option of each select. */
function form_values( $html ) {
	$values = array();

	preg_match_all( '#<input[^>]*name="([a-z_]+)"[^>]*value="([^"]*)"#', $html, $inputs, PREG_SET_ORDER );
	foreach ( $inputs as $input ) {
		$values[ $input[1] ] = html_entity_decode( $input[2], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' );
	}

	preg_match_all( '#<select[^>]*name="([a-z_]+)"[^>]*>(.*?)</select>#s', $html, $selects, PREG_SET_ORDER );
	foreach ( $selects as $select ) {
		$values[ $select[1] ] = preg_match( '#<option value="([^"]*)" selected(?:="selected")?#', $select[2], $chosen ) ? html_entity_decode( $chosen[1], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) : '';
	}

	return $values;
}

function history_count( $key ) {
	return count( history_of( $key ) );
}

function fired( $hook ) {
	return count( array_filter( $GLOBALS['actions'], static function ( $call ) use ( $hook ) { return $hook === $call[0]; } ) );
}

$no_writes = array(
	'wp_insert_post'   => 0,
	'wp_update_post'   => 0,
	'update_post_meta' => 0,
	'add_post_meta'    => 0,
	'delete_post_meta' => 0,
);

// ------------------------------------------------------------------ the public face
echo "--- the public face\n";
ck( 'the class is there', array( $card_here, class_exists( 'WPCPM_Enrollment_Card' ) ), array( true, true ) );

if ( class_exists( 'WPCPM_Enrollment_Card' ) ) {
	$class   = new ReflectionClass( 'WPCPM_Enrollment_Card' );
	$methods = array();
	foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		$methods[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
	}
	sort( $methods );
	ck( 'the public methods are the four handlers, init and render, what several students at once ask of the card (1.123.140), and the track\'s name for a graduate\'s mentor application (1.123.184)', $methods, array( 'after', 'decision_words', 'email_words', 'for_state', 'handle_details', 'handle_move', 'handle_note', 'handle_welcome', 'init', 'mentors', 'offers', 'perform', 'reason_words', 'reasons', 'refusal_words', 'render', 'takes_mentor', 'track_gone', 'track_name', 'track_ready' ) );
	$params = array();
	foreach ( $class->getMethod( 'render' )->getParameters() as $param ) {
		$params[] = '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
	}
	ck( 'render( $key, array $frame = array() ): void', array( $params, (string) $class->getMethod( 'render' )->getReturnType() ), array( array( '$key', "\$frame = array (\n)" ), 'void' ) );
	ck( 'the class is final', $class->isFinal(), true );
	ck( 'the action name is the public constant the form posts', $class->getConstant( 'ACTION_DETAILS' ), 'wpcpm_enrollment_details' );
	WPCPM_Enrollment_Card::init();
	ck( 'init() hooks the handler on admin-post, for signed-in requests only', array_values( array_filter( $GLOBALS['hooks'], static function ( $hook ) { return false !== strpos( (string) $hook[0], 'wpcpm_enrollment_details' ); } ) ), array( array( 'admin_post_wpcpm_enrollment_details', array( 'WPCPM_Enrollment_Card', 'handle_details' ) ) ) );
	$source = (string) file_get_contents( $card_file );
	ck( 'the card writes nothing itself: no post, meta, option or user-meta call, no mail, no request and no Airtable', array( 0, 0, 0 ), array(
		preg_match( '/\b(update_option|add_option|delete_option|update_post_meta|add_post_meta|delete_post_meta|wp_insert_post|wp_update_post|update_user_meta|wp_mail|wp_remote_[a-z]+|set_transient)\s*\(/', $source ),
		preg_match( '/new WPCPM_Airtable|WPCPM_Airtable::(?!is_record_id)/', $source ),
		preg_match( '/WPCPM_Certificate_Codes::|(?<![a-z_])for_enrollment\s*\(/', $source ),
	) );
	ck( 'the card is class wpcpm-enrollment-record, never a dashboard card', array( substr_count( $source, 'wpcpm-enrollment-record' ) > 0, 0 === substr_count( $source, 'wpcpm-dashboard-card' ) ), array( true, true ) );
}

// ------------------------------------------------------------------ the setting off
echo "--- the setting off\n";
$off = draw( $e1, 7, false );
ck( 'in this order: the head, which is the way back to All students, the student\'s name as the heading and the facts, the marker, the muted line, then one article holding the table, which leads to the Student Report Card and ends with the key, and nothing after the folds', without_folds( $off ), $head . $marker . $line_p . $article . $table( $rows_e1 ) . '</article>' );
ck( 'the line is there once, and there is no form, no field, no fold, no Certificate code row and no dashboard card', array( substr_count( $off, $line ), substr_count( $off, '<form' ), substr_count( $off, '<input' ) + substr_count( $off, '<select' ), substr_count( without_folds( $off ), 'wpcpm-ui-fold' ), false === strpos( $off, 'Certificate code' ), false === strpos( $off, 'wpcpm-dashboard-card' ) ), array( 1, 0, 0, 0, true, true ) );
ck( 'the article is one, and the table is labelled by the header\'s id', array( substr_count( $off, '<article' ), substr_count( $off, '</article>' ), substr_count( $off, 'id="wpcpm-enrollment-record-title"' ), substr_count( $off, 'aria-labelledby="wpcpm-enrollment-record-title"' ) ), array( 1, 1, 1, 1 ) );
ck( 'account 31, who may not manage the program, is shown nothing', draw( $e1, 31, false ), '' );
ck( 'account 31 is shown nothing in site mode either', draw( $e1, 31, true ), '' );
$bare_off = draw( $e1, 7, false, false );
ck( 'called with no frame: the same drawing with an empty head row and no messages', without_folds( $bare_off ), $bare . $line_p . $article . $table( $rows_e1 ) . '</article>' );

// ------------------------------------------------------------------ the twin of the mentor card
echo "--- the twin of the mentor card\n";
$as_mentor = str_replace( 'enrollment-record', 'mentor-record', $off );
ck(
	'the heading, the facts, the article and the table open as the mentor card draws them, once the class names are the card\'s',
	array(
		1 === preg_match( '#<article class="wpcpm-mentor-record wpcpm-ui-item" id="wpcpm-mentor-record"><table#', $as_mentor ),
		1 === preg_match( '#<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">[^<]+</h2><p class="wpcpm-ui-item__facts"><span class="wpcpm-status wpcpm-status--green">[^<]+</span><span class="wpcpm-ui-item__run">#', $as_mentor ),
		1 === preg_match( '#<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table" aria-labelledby="wpcpm-mentor-record-title">#', $as_mentor ),
		1 === preg_match( '#<th scope="row" role="rowheader" class="wpcpm-ui-cell--text">#', $as_mentor ),
	),
	array( true, true, true, true )
);
ck( 'the line stands between the messages and the article, as on the mentor card', strpos( $off, $line_p ) > strpos( $off, $marker ) && strpos( $off, $line_p ) < strpos( $off, '<article' ), true );
$mentor_suite = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-card.php';
if ( file_exists( $mentor_suite ) ) {
	require_once $mentor_suite;
}
$posted = save( $e1, array( 'mentor' => $m2 ), 7, false );
ck( 'a hand-made post with a good nonce, the setting off: the read-only line, no write, no row, no action', array( $posted['ended'], $posted['text'], wpcpm_test_writes(), history_count( $e1 ), fired( 'wpcpm_enrollment_changed' ) ), array( 'redirected', $line, $no_writes, 0, 0 ) );
ck( 'and that line is drawn as an information message after the redirect', array( $posted['flash']['tone'] ?? '', stored_of( $id1 )['mentor'] ), array( 'info', $m1 ) );

// ------------------------------------------------------------------ site mode
echo "--- site mode\n";
$site = draw( $e1, 7, true );
$fold = fold_of( $site, 'Change the details' );
ck( 'with the setting on: no read-only line, the same header and table, and the fold after the table, closed', array( false === strpos( $site, $line ), 0 === strpos( $site, $head . $marker . $article . $table( $rows_e1 ) ), null !== $fold && false === $fold['open'] ), array( true, true, true ) );
$site_card = substr( $site, 0, (int) strpos( $site, '<div class="wpcpm-ui-decide"' ) ); // What the card draws before its Decide area: the header, the table and the fold.
ck( 'the fold holds one form that posts to admin-post, with the action, the key and a nonce for this key', array( substr_count( $site_card, '<form' ), 1 === preg_match( '#<form method="post" action="https://example.org/wp-admin/admin-post.php"#', $site_card ), ( static function ( array $values ) { ksort( $values ); return $values; } )( null !== $fold ? form_values( $fold['body'] ) : array() ) ), array( 1, true, array( '_wp_http_referer' => '/wp-admin/', '_wpnonce' => 'nonce:wpcpm_enrollment_details_' . $e1, 'action' => 'wpcpm_enrollment_details', 'end' => '', 'institution' => $school, 'key' => $e1, 'mentor' => $m1, 'start' => '2026-09-01', 'track' => 'track-a', 'tutor' => 'tutor@example.edu', 'was_end' => '', 'was_institution' => $school, 'was_mentor' => $m1, 'was_start' => '2026-09-01', 'was_track' => 'track-a', 'was_tutor' => 'tutor@example.edu' ) ) );
ck( 'six fields in order, and nothing else is typed', null === $fold ? array() : array_values( array_unique( array_merge( array_map( static function ( $m ) { return $m; }, ( preg_match_all( '#(?:name)="(track|institution|mentor|tutor|start|end|state|status|reason|hours)"#', $fold['body'], $names ) ? $names[1] : array() ) ) ) ) ), array( 'track', 'institution', 'mentor', 'tutor', 'start', 'end' ) );
ck( 'the two hints, letter for letter, once each', array( substr_count( $site, 'Answers the student saved for questions the new track does not ask stay on the record and are not shown.' ), substr_count( $site, 'A new mentor is emailed about this student.' ) ), array( 1, 1 ) );
$GLOBALS['settings']['mentor_assigned_email'] = false;
$site_unmailed = draw( $e1, 7, true );
unset( $GLOBALS['settings']['mentor_assigned_email'] );
ck( 'with the mentors\' email switched off in Settings: the form says that no mentor is emailed, and why', array( substr_count( $site_unmailed, 'A new mentor is not emailed: that email is switched off in Settings.' ), substr_count( $site_unmailed, 'A new mentor is emailed' ) ), array( 1, 0 ) );
ck( 'one primary button, "Save the details", and the busy word', array( substr_count( $site_card, 'Save the details' ), substr_count( $site_card, '<button type="submit" class="wpcpm-btn">' ) + 10 * substr_count( $site_card, 'wpcpm-btn--' ), substr_count( $site_card, 'data-wpcpm-busy="Saving"' ) ), array( 1, 1, 1 ) );
ck( 'the track menu lists the live tracks by their names, the stored one chosen', 1 === preg_match( '#<option value="">Not recorded</option><option value="track-a" selected>Track A Label</option><option value="track-b">Track B Row</option>#', $site ), true );
ck( 'the labels of the fields are the table\'s', array_map( static function ( $label ) use ( $site ) { return substr_count( $site, '>' . $label . '</label>' ) ; }, array( 'Track', 'Institution', 'Mentor', 'Tutor', 'Start date', 'End date' ) ), array( 1, 1, 1, 1, 1, 1 ) );
ck( 'the form holds no state, no reason, no hours, no email address and no code field', array( preg_match( '/name="(state|reason|hours|email|code|access|answers)"/', $site_card ) ), array( 0 ) );
ck( 'the site card carries no Certificate code row for an enrolled student', kv( $site, 'Certificate code' ), null );

// ------------------------------------------------------------------ what each row says
echo "--- the rows\n";
$stamp = static function ( $id, array $stamp ) {
	$fields = stored_of( $id );
	$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::FIELDS['mailed'] ] = array( array( WPCPM_Enrollment_Emails::WELCOME => $stamp ) );
};
$stamp( $id1, array( 'by' => 'site', 'at' => $day_stamp ) );
ck( 'Welcome email for a stamp the site wrote: "Sent on December 20, 2026"', kv( draw( $e1, 7, true ), 'Welcome email' ), 'Sent on December 20, 2026' );
$stamp( $id1, array( 'by' => 'before' ) );
ck( 'Welcome email for a stamp of before the move: "Before the move"', kv( draw( $e1, 7, true ), 'Welcome email' ), 'Before the move' );
$GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['mailed'] ] = array( array() );
ck( 'Welcome email with no stamp: "Not sent yet"', kv( draw( $e1, 7, true ), 'Welcome email' ), 'Not sent yet' );
ck( 'Graduated with a graduation date: "December 20, 2026"', kv( draw( $e5, 7, true ), 'Graduation date' ), 'December 20, 2026' );
ck( 'Enrolled with a day the student graduates on: "Graduates on December 28, 2026"', kv( draw( $e6, 7, true ), 'Graduation date' ), 'Graduates on December 28, 2026' );
ck( 'the Reason row only at Dropped out: "Withdrew"', array( kv( draw( $e3, 7, true ), 'Reason' ), kv( draw( $e3, 7, false ), 'Reason' ) ), array( 'Withdrew', 'Withdrew' ) );
ck( 'an enrolled card holding a stored reason draws no Reason row and not the reason', array( kv( draw( $e8, 7, true ), 'Reason' ), false === strpos( draw( $e8, 7, true ), 'Left a note behind' ), false === strpos( draw( $e8, 7, false ), 'Left a note behind' ) ), array( null, true, true ) );
ck( 'a card with no mentor, no tutor and no institution says so in the table', array( kv( draw( $e3, 7, false ), 'Mentor' ), kv( draw( $e3, 7, false ), 'Tutor' ) ), array( 'No mentor', 'No tutor' ) );

$markup = draw( $e9, 7, true );
ck( 'a stored value with markup in it is drawn escaped, in the table and in the header', array( false === strpos( $markup, '<b>Moved</b>' ), false !== strpos( $markup, '&lt;b&gt;Moved&lt;/b&gt; &amp; &quot;away&quot;' ), false === strpos( $markup, '<i>Tutor</i>' ), false !== strpos( $markup, '&lt;i&gt;Tutor&lt;/i&gt;' ) ), array( true, true, true, true ) );
ck( 'the hours are read against the live track\'s status, and the record\'s own only when the track is not live', array( kv( draw( $e10, 7, true ), 'Hours' ), kv( draw( $e11, 7, true ), 'Hours' ) ), array( '12 h', '12 of 150' ) );

// ------------------------------------------------------------------ the certificate code
echo "--- the certificate code\n";
$code_calls = static function () {
	return wpcpm_test_calls( 'for_enrollment' );
};
$graduate_on  = draw( $e5, 7, true );
$graduate_off = draw( $e5, 7, false );
ck( 'a graduate with a code date, the setting on: "Certificate code" reads "Given on December 20, 2026"', kv( $graduate_on, 'Certificate code' ), 'Given on December 20, 2026' );
ck( 'and the drawing holds no code: not the sealed code, not the track\'s kept code', array( false === strpos( $graduate_on, 'CODE-MARKER-A' ), false === strpos( $graduate_on, 'CODE-MARKER-B' ), false === strpos( $graduate_off, 'CODE-MARKER' ) ), array( true, true, true ) );
ck( 'with the setting off there is no such row', kv( $graduate_off, 'Certificate code' ), null );
$GLOBALS['pmeta'][ $id5 ][ WPCPM_Enrollments::FIELDS['graduation'] ] = array( array( 'date' => '2026-12-20', 'code' => 'CODE-MARKER-A', 'codes' => array( 'track-a' => 'CODE-MARKER-B' ) ) );
ck( 'with no code date there is no such row, in either mode', array( kv( draw( $e5, 7, true ), 'Certificate code' ), kv( draw( $e5, 7, false ), 'Certificate code' ) ), array( null, null ) );
$GLOBALS['pmeta'][ $id5 ][ WPCPM_Enrollments::FIELDS['graduation'] ] = array( array( 'date' => '2026-12-20', 'code' => 'CODE-MARKER-A', 'code_date' => '2026-12-20', 'codes' => array( 'track-a' => 'CODE-MARKER-B' ) ) );

// ------------------------------------------------------------------ a save
echo "--- a save\n";
$GLOBALS['actions'] = array();
$before_rows        = history_count( $e1 );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
$ok = save( $e1, array( 'mentor' => $m2 ) );
$rows = history_of( $e1 );
ck( 'a save changing the mentor: redirected back to the card, with the key, and the success sentence', array( $ok['ended'], $ok['url'], $ok['flash']['tone'] ?? '', $ok['text'] ), array( 'redirected', $students_url . $e1, 'success', 'The details are saved, and the mentor is emailed within a day.' ) );
ck( 'the pair\'s row is the one the product wrote for the new mentor', ( get_option( WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 )['mentor'] ?? '' ), $m2 );
ck( 'one patch on manager: the mentor alone changed, one history row more and one wpcpm_enrollment_changed', array( stored_of( $id1 )['mentor'], stored_of( $id1 )['start'], count( $rows ) - $before_rows, fired( 'wpcpm_enrollment_changed' ), isset( $rows[0]['actor'] ) ? $rows[0]['actor'] : null, isset( $rows[0]['ground'] ) ? $rows[0]['ground'] : null ), array( $m2, '2026-09-01', 1, 1, $ok['uid'], 'manager' ) );
ck( 'the changed action names the mentor field alone', array_values( array_filter( $GLOBALS['actions'], static function ( $call ) { return 'wpcpm_enrollment_changed' === $call[0]; } ) ), array( array( 'wpcpm_enrollment_changed', $e1, array( 'mentor' => array( 'from' => $m1, 'to' => $m2 ) ), $ok['uid'] ) ) );
$GLOBALS['assigned_off'] = true;
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
$no_row = save( $e1, array( 'mentor' => $m1 ) );
$GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] = array( 'mentor' => $m1, 'token' => 'token-a' );
$other_row = save( $e1, array( 'mentor' => $m2 ) );
$GLOBALS['assigned_off'] = false;
ck( 'a new mentor and no row for the pair, or a row that names another mentor: only "The details are saved."', array( $no_row['text'], $other_row['text'] ), array( 'The details are saved.', 'The details are saved.' ) );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
$owed = save( $e1, array( 'mentor' => $m1 ) );
ck( 'the pair left owed after the save: "The details are saved, and the mentor is emailed within a day."', $owed['text'], 'The details are saved, and the mentor is emailed within a day.' );
$GLOBALS['settings']['mentor_assigned_email'] = false;
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
$unmailed = array( save( $e1, array( 'mentor' => $m2 ) )['text'] );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
$unmailed[] = save( $e1, array( 'mentor' => $m1, 'start' => '2026-09-02' ) )['text'];
$unmailed[] = save( $e1, array( 'start' => '2026-09-01' ) )['text'];
unset( $GLOBALS['settings']['mentor_assigned_email'], $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
ck( 'with the mentors\' email switched off: a save with a new mentor says that they are not emailed, and one without says nothing of it', $unmailed, array( 'The details are saved. The mentor is not emailed.', 'The details are saved. The mentor is not emailed.', 'The details are saved.' ) );
// A mentor hears about a student once the student is enrolled, so a mentor set while the registration still waits is not
// said to be emailed within a day.
$wait_was = get_post_meta( $id1, WPCPM_Enrollments::META_STATE, true );
update_post_meta( $id1, WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::REGISTERED );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
$waiting = save( $e1, array( 'mentor' => $m2 ) );
ck( 'a mentor set on a registration that waits for a decision: emailed once the student is enrolled', array( $waiting['text'], stored_of( $id1 )['mentor'] ), array( 'The details are saved. The mentor is emailed once the student is enrolled.', $m2 ) );
save( $e1, array( 'mentor' => $m1 ) );
update_post_meta( $id1, WPCPM_Enrollments::META_STATE, $wait_was );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 ] );
stored_of( $id1 );
$GLOBALS['actions'] = array();
$writes_before      = wpcpm_test_writes();
$rows_before        = history_count( $e1 );
$same = save( $e1, array( 'track' => 'track-a', 'institution' => $school, 'mentor' => $m1, 'tutor' => 'tutor@example.edu', 'start' => '2026-09-01', 'end' => '' ) );
ck( 'a save changing nothing: "Nothing was changed: the details were already as given.", no patch, no row, no action', array( $same['text'], $same['flash']['tone'] ?? '', wpcpm_test_writes() === $writes_before, history_count( $e1 ) === $rows_before, fired( 'wpcpm_enrollment_changed' ) ), array( 'Nothing was changed: the details were already as given.', 'info', true, true, 0 ) );
$changed = save( $e1, array( 'institution' => $school2, 'tutor' => '', 'start' => '2026-09-08', 'end' => '2027-03-01' ) );
ck( 'a save of the school, the tutor and the dates: all of it, and the plain sentence for no new mentor', array( $changed['text'], stored_of( $id1 )['institution'], stored_of( $id1 )['start'], stored_of( $id1 )['end'], stored_of( $id1 )['tutor']['email'] ?? '' ), array( 'The details are saved.', $school2, '2026-09-08', '2027-03-01', '' ) );
save( $e1, array( 'institution' => $school, 'start' => '2026-09-01', 'end' => '' ) );
save( $e1, array( 'tutor' => 'tutor@example.edu' ) );
$posted_state = save( $e1, array( 'state' => WPCPM_Enrollment_States::GRADUATED, 'status' => 'Track B Status', 'hours' => '99', 'reason' => 'x', 'name' => 'Someone Else' ) );
ck( 'a posted state, status, hours, reason or name is ignored: nothing was changed and the record is as it was', array( $posted_state['text'], stored_of( $id1 )['state'], stored_of( $id1 )['status'], stored_of( $id1 )['hours'], stored_of( $id1 )['name'] ), array( 'Nothing was changed: the details were already as given.', WPCPM_Enrollment_States::ENROLLED, 'Track A Status', '12', 'Pădure Înaltă' ) );
save( $e1, array( 'mentor' => $m1 ) );
$spaced = save( $e1, array( 'mentor' => ' ' . $m2 . ' ' ) );
ck( 'a mentor key with a space about it is taken', array( $spaced['text'], stored_of( $id1 )['mentor'] ), array( 'The details are saved, and the mentor is emailed within a day.', $m2 ) );
save( $e1, array( 'mentor' => $m1 ) );
$inactive = save( $e1, array( 'mentor' => $m3 ) );
ck( 'the key of an inactive mentor that is not the stored one is refused, and nothing is written', array( $inactive['text'], $inactive['flash']['tone'] ?? '', stored_of( $id1 )['mentor'] ), array( 'Choose a mentor from the list.', 'error', $m1 ) );
$removed_mentor = save( $e1, array( 'mentor' => $m4 ) );
$unknown_mentor = save( $e1, array( 'mentor' => 'mntSITE0000000999' ) );
ck( 'a removed mentor and an unknown key are refused alike', array( $removed_mentor['text'], $unknown_mentor['text'] ), array( 'Choose a mentor from the list.', 'Choose a mentor from the list.' ) );
// A mentor erased at their own request: the record stays active, with the name "Erased" and no address.
$m6    = 'mntSITE0000000006';
$m6_id = mentor( $m6, 'Erased', 'active', 26 );
$GLOBALS['pmeta'][ $m6_id ][ WPCPM_Mentor_Records::META_EMAIL ] = array( '' );
$m7_id = mentor( 'mntSITE0000000007', 'Erased', 'active', 27 );
$offer = draw( $e1, 7, true );
ck( 'an erased mentor is not offered in the mentor list; one only named so, with an address, is', array( substr_count( $offer, 'value="' . $m6 . '"' ), substr_count( $offer, 'value="mntSITE0000000007"' ) > 0 ), array( 0, true ) );
$erased_mentor = save( $e1, array( 'mentor' => $m6 ) );
ck( 'an erased mentor chosen on a page opened before the erasure is refused, and nothing is written', array( $erased_mentor['text'], stored_of( $id1 )['mentor'] ), array( 'Choose a mentor from the list.', $m1 ) );
$GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::META_MENTOR ] = array( $m6 );
ck( 'an enrollment that already has the erased mentor still shows it chosen, so saving the rest changes nothing about the mentor', 1 === preg_match( '#<option value="' . $m6 . '" selected="selected">Erased</option>#', draw( $e1, 7, true ) ), true );
$GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::META_MENTOR ] = array( $m1 );
unset( $GLOBALS['posts'][ $m6_id ], $GLOBALS['posts'][ $m7_id ], $GLOBALS['pmeta'][ $m6_id ], $GLOBALS['pmeta'][ $m7_id ] );
$stranger = save( $e1, array( 'tutor' => 'nobody@example.edu' ) );
$school_x = save( $e1, array( 'institution' => 'recSCH00000009999' ) );
$track_x  = save( $e1, array( 'track' => 'No Such Track' ) );
$date_x   = save( $e1, array( 'start' => '2026-02-30' ) );
$order_x  = save( $e1, array( 'start' => '2026-10-01', 'end' => '2026-09-01' ) );
ck(
	'a tutor the school does not list, a school off the index, a track off the list, a date off the calendar and an end before the start: each its own sentence',
	array( $stranger['text'], $school_x['text'], $track_x['text'], $date_x['text'], $order_x['text'] ),
	array( 'Choose a tutor from the list.', 'Choose an institution from the list.', 'Choose a track from the list.', 'Write the date as a day of the calendar.', 'The end date is before the start date.' )
);
ck( 'a refused save wrote nothing and made no row', array( stored_of( $id1 )['mentor'], stored_of( $id1 )['start'], stored_of( $id1 )['track'] ), array( $m1, '2026-09-01', 'track-a' ) );
$typed = save( $e1, array( 'mentor' => $m2, 'start' => '2026-09-05', 'end' => '2026-09-01' ) );
$again = draw( $e1, 7, true, true, true );
$fold  = fold_of( $again, 'Change the details' );
ck( 'a refused form is drawn again with the typing kept and the fold open', array( null !== $fold && $fold['open'], null !== $fold ? form_values( $fold['body'] )['start'] : '', null !== $fold ? form_values( $fold['body'] )['mentor'] : '' ), array( true, '2026-09-05', $m2 ) );
ck( 'and the reason is drawn in the field, and the outcome stands after the messages and before the article', array( false !== strpos( $again, 'The end date is before the start date.' ), strpos( $again, 'The end date is before the start date.' ) > strpos( $again, $marker ), strpos( $again, 'The end date is before the start date.' ) < strpos( $again, '<article' ) ), array( true, true, true ) );
ck( 'the typing and the outcome are used up by that one drawing: nothing is left waiting for the account', get_user_meta( $typed['uid'], 'wpcpm_flash', true ), '' );

// ------------------------------------------------------------------ a page drawn before the record changed
echo "--- a stale page\n";
$page_a = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
ck( 'the page is drawn on mentor 1 and no end date', array( $page_a['mentor'], $page_a['was_mentor'], $page_a['end'], $page_a['was_end'] ), array( $m1, $m1, '', '' ) );
WPCPM_Enrollments::patch( $id1, array( 'mentor' => $m2 ), 8, 'manager' );
$rows_stale = history_count( $e1 );
$GLOBALS['actions'] = array();
$stale = save( $e1, array_merge( $page_a, array( 'end' => '2027-01-15' ) ) );
$new_rows = array_slice( history_of( $e1 ), 0, history_count( $e1 ) - $rows_stale );
ck( 'the whole form posted with only the end date changed: the end date is saved and the mentor stays as it moved to', array( $stale['text'], stored_of( $id1 )['end'], stored_of( $id1 )['mentor'], history_count( $e1 ) - $rows_stale ), array( 'The details are saved.', '2027-01-15', $m2, 1 ) );
ck( 'no history row names the old mentor, and no email is owed to that mentor', array( false === strpos( wp_json_encode( $new_rows ), $m1 ), get_option( WPCPM_Mentor_Assigned::OWED_PREFIX . $e1 )['mentor'] ?? '' ), array( true, $m2 ) );
$page_b = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
WPCPM_Enrollments::patch( $id1, array( 'mentor' => $m1 ), 8, 'manager' );
$rows_stale = history_count( $e1 );
$GLOBALS['actions'] = array();
$writes_stale = wpcpm_test_writes();
$refused_stale = save( $e1, array_merge( $page_b, array( 'mentor' => $m5 ) ) );
$fold_stale = fold_of( draw( $e1, 7, true, true, true ), 'Change the details' );
ck( 'the mentor changed on a page drawn before the record moved on: the store\'s own sentence, nothing written, no row, no action', array( $refused_stale['text'], $refused_stale['flash']['tone'] ?? '', stored_of( $id1 )['mentor'], history_count( $e1 ) - $rows_stale, wpcpm_test_writes() === $writes_stale, fired( 'wpcpm_enrollment_changed' ) ), array( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', 'error', $m1, 0, true, 0 ) );
ck( 'and the typing is kept for the next look', array( null !== $fold_stale && $fold_stale['open'], null !== $fold_stale ? form_values( $fold_stale['body'] )['mentor'] : '' ), array( true, $m5 ) );
$page_c = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
WPCPM_Enrollments::patch( $id1, array( 'tutor' => array( 'name' => 'Tutor B', 'email' => 'second.tutor@example.edu', 'official' => array() ) ), 8, 'manager' );
$stale_tutor = save( $e1, array_merge( $page_c, array( 'tutor' => '' ) ) );
ck( 'the tutor taken off on a page drawn before another tutor was set: refused the same way, the tutor stays', array( $stale_tutor['text'], stored_of( $id1 )['tutor']['email'] ?? '' ), array( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', 'second.tutor@example.edu' ) );
WPCPM_Enrollments::patch( $id1, array( 'tutor' => array( 'name' => 'Tutor A', 'email' => 'tutor@example.edu', 'official' => array( 'recOFF00000000001' ) ), 'end' => '' ), 8, 'manager' );

echo "--- a refused save keeps only what was changed\n";
$page_d = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
WPCPM_Enrollments::patch( $id1, array( 'mentor' => $m2, 'end' => '2027-05-05' ), 8, 'manager' );
$refused_d = save( $e1, array_merge( $page_d, array( 'mentor' => $m5 ) ) );
$redrawn_d = form_values( fold_of( draw( $e1, 7, true, true, true ), 'Change the details' )['body'] );
ck( 'the mentor changed on a stale page is refused, and the form is drawn again with the typed mentor and the record\'s end date', array( $refused_d['text'], $redrawn_d['mentor'], $redrawn_d['end'], $redrawn_d['was_end'], $redrawn_d['was_mentor'] ), array( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', $m5, '2027-05-05', '2027-05-05', $m2 ) );
$resent_d = save( $e1, $redrawn_d );
ck( 'the drawn form saved untouched keeps the end date another Administrator set', array( $resent_d['text'], stored_of( $id1 )['mentor'], stored_of( $id1 )['end'] ), array( 'The details are saved, and the mentor is emailed within a day.', $m5, '2027-05-05' ) );
WPCPM_Enrollments::patch( $id1, array( 'mentor' => $m1, 'end' => '' ), 8, 'manager' );

echo "--- a stored mentor that is no key, a tutor in other letters, an end left as drawn\n";
update_post_meta( $id1, '_wpcpm_enr_mentor', 'Jane Legacy' );
$page_e = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
$legacy = save( $e1, array_merge( $page_e, array( 'mentor' => $m2 ) ) );
ck( 'a stored mentor that is no mentor key, saved to another mentor, is taken', array( $page_e['was_mentor'], $legacy['text'], stored_of( $id1 )['mentor'] ), array( 'Jane Legacy', 'The details are saved, and the mentor is emailed within a day.', $m2 ) );
WPCPM_Enrollments::patch( $id1, array( 'mentor' => $m1 ), 8, 'manager' );
$page_f   = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
$rows_f   = history_count( $e1 );
$upper_was = save( $e1, array_merge( $page_f, array( 'was_tutor' => strtoupper( $page_f['was_tutor'] ), 'end' => '2027-02-02' ) ) );
ck( 'a drawn tutor address in other letters counts as unchanged: the end date is saved, the tutor stays, one row', array( $upper_was['text'], stored_of( $id1 )['end'], stored_of( $id1 )['tutor']['email'] ?? '', history_count( $e1 ) - $rows_f ), array( 'The details are saved.', '2027-02-02', 'tutor@example.edu', 1 ) );
WPCPM_Enrollments::patch( $id1, array( 'end' => '' ), 8, 'manager' );
$page_g = form_values( fold_of( draw( $e1, 7, true ), 'Change the details' )['body'] );
WPCPM_Enrollments::patch( $id1, array( 'end' => '2026-12-01' ), 8, 'manager' );
$order_g = save( $e1, array_merge( $page_g, array( 'start' => '2027-01-01' ) ) );
ck( 'an end left as drawn while the record gained one, and a start moved past it: refused, the start stays', array( $order_g['text'], stored_of( $id1 )['start'], stored_of( $id1 )['end'] ), array( 'The end date is before the start date.', '2026-09-01', '2026-12-01' ) );
WPCPM_Enrollments::patch( $id1, array( 'end' => '' ), 8, 'manager' );

// ------------------------------------------------------------------ what a save writes
echo "--- what a save writes\n";
$rows_t = history_count( $e1 );
$retrack = save( $e1, array( 'track' => 'track-b' ) );
ck( 'a new track is saved with the status the track gives it, and one history row', array( $retrack['text'], stored_of( $id1 )['track'], stored_of( $id1 )['status'], history_count( $e1 ) - $rows_t ), array( 'The details are saved.', 'track-b', 'Track B Status', 1 ) );
save( $e1, array( 'track' => 'track-a' ) );
ck( 'and back: the first track and its status', array( stored_of( $id1 )['track'], stored_of( $id1 )['status'] ), array( 'track-a', 'Track A Status' ) );
$same_day = save( $e1, array( 'start' => '2026-10-01', 'end' => '2026-10-01' ) );
ck( 'an end on the day of the start is taken', array( $same_day['text'], stored_of( $id1 )['start'], stored_of( $id1 )['end'] ), array( 'The details are saved.', '2026-10-01', '2026-10-01' ) );
save( $e1, array( 'start' => '2026-09-01', 'end' => '' ) );
$cased = save( $e1, array( 'tutor' => ' Second.Tutor@Example.EDU ' ) );
ck( 'a tutor address typed in other letters and with spaces is the listed one', array( $cased['text'], stored_of( $id1 )['tutor']['email'] ?? '', stored_of( $id1 )['tutor']['name'] ?? '' ), array( 'The details are saved.', 'second.tutor@example.edu', 'Tutor B' ) );
save( $e1, array( 'tutor' => 'tutor@example.edu' ) );
save( $e1, array( 'end' => '2026-12-01' ) );
$after_off  = draw( $e1, 7, false, true, true );
ck( 'with the setting off, the outcome of a save stands before the read-only line', array( false !== strpos( $after_off, 'The details are saved.' ), strpos( $after_off, 'The details are saved.' ) < strpos( $after_off, $line ) ), array( true, true ) );
save( $e1, array( 'end' => '' ) );

// ------------------------------------------------------------------ the track, the lock, the write and the freeze
echo "--- the store's refusals\n";
$track = save( $e4, array( 'track' => 'track-b' ) );
$fold4 = fold_of( draw( $e4, 7, true, true, true ), 'Change the details' );
ck( 'the track changed on a paused enrollment: the store\'s sentence, the typing kept, the fold open', array( $track['text'], $track['flash']['tone'] ?? '', null !== $fold4 && $fold4['open'], null !== $fold4 ? form_values( $fold4['body'] )['track'] : '' ), array( 'The track can be changed only while the enrollment is waiting for a decision or enrolled.', 'error', true, 'track-b' ) );
$token  = WPCPM_Lock::take( 'wpcpm_person_101', 30 );
$rows_b = history_count( $e1 );
$locked = save( $e1, array( 'mentor' => $m2 ) );
WPCPM_Lock::release( 'wpcpm_person_101', $token );
ck( 'the person\'s lock held: its sentence, no row, no change', array( $locked['text'], $locked['flash']['tone'] ?? '', history_count( $e1 ) - $rows_b, stored_of( $id1 )['mentor'] ), array( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'error', 0, $m1 ) );
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::FIELDS['start'];
$GLOBALS['actions']        = array();
$partial                   = save( $e1, array( 'mentor' => $m2, 'start' => '2026-10-01' ) );
$GLOBALS['meta_fails_key'] = '';
ck( 'a refused write carrying changes: the partial sentence, never the store\'s own', array( $partial['text'], $partial['flash']['tone'] ?? '', stored_of( $id1 )['mentor'] ), array( 'Some details were saved and the rest were not; read the card again before you change more.', 'warning', $m2 ) );
save( $e1, array( 'mentor' => $m1 ) );
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::FIELDS['mentor'];
$refused                   = save( $e1, array( 'mentor' => $m2 ) );
$GLOBALS['meta_fails_key'] = '';
ck( 'a refused write that wrote nothing: the plain refusal', array( $refused['text'], $refused['flash']['tone'] ?? '', stored_of( $id1 )['mentor'] ), array( 'Nothing was changed: the record refused the change.', 'error', $m1 ) );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7, 'moved' => 0 );
$rows_f   = history_count( $e1 );
$writes_f = wpcpm_test_writes();
$frozen   = save( $e1, array( 'mentor' => $m2, 'start' => '2026-09-09' ) );
$fold_f   = fold_of( draw( $e1, 7, true, true, true ), 'Change the details' );
ck( 'frozen with the setting on: the freeze\'s sentence, no patch, no row', array( $frozen['text'] === WPCPM_People_Freeze::sentence(), $frozen['text'] !== '', history_count( $e1 ) === $rows_f, wpcpm_test_writes() === $writes_f, stored_of( $id1 )['mentor'] ), array( true, true, true, true, $m1 ) );
ck( 'the typing is kept while the freeze lasts, and the fold is open', array( null !== $fold_f && $fold_f['open'], null !== $fold_f ? form_values( $fold_f['body'] )['start'] : '' ), array( true, '2026-09-09' ) );
ck( 'and it is kept as long as the freeze', ( WPCPM_Flash::peek_kept( 'enrollment-details:' . $e1 )['lasting'] ), true );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
WPCPM_Flash::take( WPCPM_Flash::KEPT_CHANNEL . 'enrollment-details:' . $e1 );

// ------------------------------------------------------------------ the checks of a handler, in order
echo "--- the order of the handler's checks\n";
$GLOBALS['actions'] = array();
$bad_nonce = save( $e1, array( 'mentor' => $m2 ), 7, true, false );
ck( 'a nonce of another action: refused before anything', array( $bad_nonce['ended'], stored_of( $id1 )['mentor'] ), array( 'nonce', $m1 ) );
$no_cap = save( $e1, array( 'mentor' => $m2 ), 31, true );
ck( 'an account that may not manage the program: 403, nothing changed', array( 0 === strpos( $no_cap['ended'], 'die:403' ), stored_of( $id1 )['mentor'] ), array( true, $m1 ) );
$gone_save = save( 'enrSITE0000009999', array( 'mentor' => $m2 ) );
ck( 'a key nobody holds: the plain refusal, nothing written', array( $gone_save['text'], $gone_save['flash']['tone'] ?? '' ), array( 'Nothing was changed: the record refused the change.', 'error' ) );

// ------------------------------------------------------------------ an account that was deleted, and a card that is not there
echo "--- the person and the record\n";
$orphan = draw( $e2, 7, false );
ck( 'an enrollment of an account that was deleted: no link and "Held by no account"', array( kv( $orphan, 'Student Report Card' ), false !== strpos( $orphan, 'Held by no account' ), 1 === preg_match( '#<h2 class="wpcpm-head__title" id="wpcpm-enrollment-record-title">Account Gone</h2>#', $orphan ), kv( $orphan, 'Enrollment key' ) ), array( 'No account', true, true, $e2 ) );

// What the reader had chosen in All students comes back with them.
$chose  = array( 'wpcpm_students_show' => 'graduated', 'wpcpm_students_find' => 'a & b', 'wpcpm_students_page' => '2' );
$chosen = '&wpcpm_students_show=graduated&wpcpm_students_find=a%20%26%20b&wpcpm_students_page=2';
$way    = static function ( $html ) { return preg_match( '#<p class="wpcpm-ui-back"><a href="([^"]*)"#', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
ck( 'the way back opens the list as the reader left it, also from a page that holds no record', array( $way( draw( $e1, 7, true, true, false, $chose ) ), $way( draw( 'abc', 7, true, true, false, $chose ) ) ), array_fill( 0, 2, 'https://example.org/administrator-dashboard/?wpcpm_view=students' . $chosen ) );
ck( 'and what the address holds besides is not taken along', $way( draw( $e1, 7, true, true, false, array( 'wpcpm_enrollment' => $e1, 'wpcpm_decide' => 'pause', 'other' => 'x' ) ) ), 'https://example.org/administrator-dashboard/?wpcpm_view=students' );
$GLOBALS['referer'] = $students_url . $e1 . $chosen;
ck( 'a press on the page comes back to it with the same choices, so the way back still has them', save( $e1, array(), 7, true )['url'], $students_url . $e1 . $chosen );
$GLOBALS['referer'] = false;
$_GET               = array();
foreach ( array( 'a key nobody holds' => 'enrSITE0000009999', 'a removed one' => $e7, 'abc' => 'abc', 'an empty key' => '' ) as $why => $missing_key ) {
	ck( 'not found, ' . $why . ': the head with the sentence, the messages, the line, and no article', array( draw( $missing_key, 7, true ), draw( $missing_key, 7, false ) ), array( $gone, $gone . $line_p ) );
}
ck( 'a not-found card for an account that may not manage: nothing', draw( 'abc', 31, true ), '' );
ck( 'who else has this student open is asked for, once, with the enrollment\'s own key, and stands under the record\'s name and facts, above its details', wpcpm_test_presence( static function () { return draw( ' ' . $GLOBALS['e1'] . ' ' ); }, 'wpcpm-ui-item__facts', '<table' ), array( array( 'student:' . $e1 ), 1, true ) );
ck( 'read only as well: two may be reading it', wpcpm_test_presence( static function () { return draw( $GLOBALS['e1'], 7, false ); } )[0], array( 'student:' . $e1 ) );
ck( 'and not for a student who is not there, nor for an account that may not manage', array( wpcpm_test_presence( static function () { return draw( 'abc' ); } )[0], wpcpm_test_presence( static function () { return draw( $GLOBALS['e1'], 31 ); } )[0] ), array( array(), array() ) );
$GLOBALS['uid'] = 7;

// ------------------------------------------------------------------ what a drawing must never hold
echo "--- what a drawing never holds\n";
$GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['access'] ]       = array( 'Sample need' );
$GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['answers'] ]      = array( array( 'Question' => 'Sample answer' ) );
$GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['registration'] ] = array( array( 'address' => 'Sample address 1', 'phone' => '555-0100' ) );
$all = draw( $e1, 7, true ) . draw( $e1, 7, false ) . draw( $e5, 7, true ) . draw( $e3, 7, true );
ck( 'no drawing for a reader the site has no account of holds the accessibility needs, and none an answer, a postal address, a phone number or a code', array( false === strpos( $all, 'Sample need' ), false === strpos( $all, 'Sample answer' ), false === strpos( $all, 'Sample address' ), false === strpos( $all, '555-0100' ), false === strpos( $all, 'CODE-MARKER' ) ), array( true, true, true, true, true ) );
unset( $GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['access'] ], $GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['answers'] ], $GLOBALS['pmeta'][ $id1 ][ WPCPM_Enrollments::FIELDS['registration'] ] );

// ------------------------------------------------------------------ a drawing writes and sends nothing
echo "--- a drawing writes nothing\n";
$GLOBALS['actions'] = array();
$writes_d           = wpcpm_test_writes();
$mails_d            = $GLOBALS['mails'];
$remote_d           = $GLOBALS['remote'];
draw( $e1, 7, true );
draw( $e5, 7, false );
draw( 'abc', 7, true );
ck( 'drawing the card writes no post and no meta, sends no mail, makes no request and fires no action', array( wpcpm_test_writes() === $writes_d, $GLOBALS['mails'] === $mails_d, $GLOBALS['remote'] === $remote_d, $GLOBALS['actions'] ), array( true, true, true, array() ) );

// ------------------------------------------------------------------ the Decide area
echo "--- the Decide area\n";

/** One enrollment of the Decide area's cases: its own address, so no case holds another's person. */
function decide_case( $key, $author, array $over = array() ) {
	return enroll( $key, $author, array_merge( array( 'email' => strtolower( $key ) . '@example.org' ), $over ) );
}

/** The Decide area of a drawing: from its opening tag to the article's end; '' for none. */
function decide_of( $html ) {
	$at = strpos( $html, '<div class="wpcpm-ui-decide"' );

	$end = strpos( $html, '<ul class="wpcpm-ui-folds"', $at );

	return false === $at ? '' : (string) substr( $html, $at, (int) ( false === $end ? strpos( $html, '</article>', $at ) : $end ) - $at );
}

/** A drawing without its run of folds, as the card was drawn before they were added. */
function without_folds( $html ) {
	$at = strpos( $html, '<ul class="wpcpm-ui-folds"' );

	return false === $at ? $html : substr( $html, 0, $at ) . '</article>' . (string) substr( $html, (int) strpos( $html, '</article>', $at ) + strlen( '</article>' ) );
}

/** The row of the area, before its first panel. */
function decide_row( $area ) {
	$panel = strpos( $area, '<div class="wpcpm-ui-panel"' );

	return false === $panel ? $area : substr( $area, 0, $panel );
}

/** What the row holds, in order: the words, the kind, the type of the control and the browser question it asks. */
function decide_buttons( $area ) {
	$out = array();

	preg_match_all( '#<button type="(submit|button)" class="([^"]*)"([^>]*)>(.*?)</button>#s', decide_row( $area ), $found, PREG_SET_ORDER );

	foreach ( $found as $button ) {
		$kind  = false !== strpos( $button[2], '--danger' ) ? 'danger' : ( false !== strpos( $button[2], '--secondary' ) ? 'secondary' : ( false !== strpos( $button[2], '--quiet' ) ? 'quiet' : 'primary' ) );
		$words = trim( strip_tags( preg_replace( '#<span class="screen-reader-text">.*?</span>#', '', $button[4] ) ) );
		$ask   = preg_match( '#data-wpcpm-confirm="([^"]*)"#', $button[3], $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
		$out[] = array( $words, $kind, $button[1], $ask );
	}

	return $out;
}

/** The panels, by the decision that owns each: whether it is drawn open and its markup. */
function decide_panels( $area ) {
	$out = array();

	preg_match_all( '#<div class="wpcpm-ui-panel" id="wpcpm-decide-enr-[A-Za-z0-9]+-([a-z_]+)-panel" data-wpcpm-panel( data-wpcpm-open)?>(.*?)</form></div>#s', $area, $found, PREG_SET_ORDER );

	foreach ( $found as $panel ) {
		$out[ $panel[1] ] = array( 'open' => '' !== $panel[2], 'body' => $panel[3] );
	}

	return $out;
}

/** The words of a panel, by label: the label, whether it is Required or Optional and the hint under the box. */
function panel_words( $body ) {
	$out = array();

	preg_match_all( '#<label class="wpcpm-ui-field__label"[^>]*for="([^"]+)">([^<]*?) <span class="wpcpm-ui-field__need">(Required|Optional)</span>#', $body, $found, PREG_SET_ORDER );

	foreach ( $found as $label ) {
		$hint  = preg_match( '#<p class="wpcpm-ui-field__hint" id="' . preg_quote( $label[1], '#' ) . '-hint">(.*?)</p>#', $body, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
		$out[] = array( html_entity_decode( $label[2], ENT_QUOTES ), $label[3], $hint );
	}

	return $out;
}

/** The button of a panel that confirms its decision. */
function panel_confirm( $body ) {
	return preg_match( '#<div class="wpcpm-ui-actions"><button type="submit" class="[^"]*"[^>]*>([^<]*)</button>#', $body, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
}

/** The labels of the row, in order. */
function decide_labels( $html ) {
	return array_map(
		static function ( $button ) {
			return $button[0];
		},
		decide_buttons( decide_of( $html ) )
	);
}

wpcpm_test_user( 112, 'zdzblo@example.org' );
wpcpm_test_user( 114, 'admin.sample@example.org' );
$GLOBALS['manage'][] = 114;

// A day still to come, whenever the suite runs: the Graduate panel offers a stored day only until it passes.
$graduates_on = gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS );

$state_of = array(
	'waiting'  => array( 'enrSITE0000000301', WPCPM_Enrollment_States::REGISTERED, array( 'mentor' => '', 'start' => '', 'graduates_on' => '', 'registration' => array( 'Requested track' => 'Track A Label' ) ) ),
	'enrolled' => array( 'enrSITE0000000302', WPCPM_Enrollment_States::ENROLLED, array( 'graduates_on' => $graduates_on ) ),
	'paused'   => array( 'enrSITE0000000303', WPCPM_Enrollment_States::PAUSED, array() ),
	'pending'  => array( 'enrSITE0000000304', WPCPM_Enrollment_States::PENDING, array() ),
	'dropped'  => array( 'enrSITE0000000305', WPCPM_Enrollment_States::DROPPED_OUT, array( 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED, 'reason' => 'Withdrew' ) ),
	'spam'     => array( 'enrSITE0000000306', WPCPM_Enrollment_States::SPAM, array( 'current' => '', 'closed_from' => '' ) ),
	'spam2'    => array( 'enrSITE0000000307', WPCPM_Enrollment_States::SPAM, array( 'current' => '', 'closed_from' => WPCPM_Enrollment_States::REGISTERED ) ),
	'failed'   => array( 'enrSITE0000000308', WPCPM_Enrollment_States::FAILED, array( 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED ) ),
);
$case_key = array();
$case_id  = array();

foreach ( $state_of as $name => $case ) {
	$case_key[ $name ] = $case[0];
	$case_id[ $name ]  = decide_case( $case[0], 300 + count( $case_id ) + 1, array_merge( array( 'state' => $case[1] ), $case[2] ) );
}

$decide = array();

foreach ( $case_key as $name => $case ) {
	$decide[ $name ] = draw( $case, 7, true );
}

$row_waiting  = array(
	array( 'Enroll', 'primary', 'button', '' ),
	array( 'Not continuing', 'danger', 'button', '' ),
	array( 'Mark as spam', 'danger', 'submit', 'Mark this registration as spam? Nobody is emailed.' ),
);
$row_enrolled = array(
	array( 'Graduate', 'primary', 'button', '' ),
	array( 'Pause', 'secondary', 'submit', 'Pause this enrollment? Nobody is emailed.' ),
	array( 'Mark as pending graduation', 'secondary', 'submit', 'Mark this student as pending graduation? Nobody is emailed.' ),
	array( 'Send the welcome email', 'secondary', 'submit', 'Send the track\'s welcome email to this student now?' ),
	array( 'Drop out', 'danger', 'button', '' ),
	array( 'Not continuing', 'danger', 'button', '' ),
	array( 'Did not complete', 'danger', 'submit', 'Record that the student did not complete? Nobody is emailed.' ),
);
ck( 'Waiting for a decision: Enroll (primary, a panel), Not continuing (danger, a panel), Mark as spam (danger, at once with its question), in that order', decide_buttons( decide_of( $decide['waiting'] ) ), $row_waiting );
ck( 'Enrolled with no welcome stamp: Graduate, Pause, Mark as pending graduation, Send the welcome email, Drop out, Not continuing, Did not complete, each with its kind and its question', decide_buttons( decide_of( $decide['enrolled'] ) ), $row_enrolled );
ck(
	'Paused: Resume (primary, at once), Drop out, Not continuing; Pending graduation: Graduate and Back to the track',
	array( decide_buttons( decide_of( $decide['paused'] ) ), decide_buttons( decide_of( $decide['pending'] ) ) ),
	array(
		array(
			array( 'Resume', 'primary', 'submit', 'Resume this enrollment? The track\'s welcome email is sent.' ),
			array( 'Drop out', 'danger', 'button', '' ),
			array( 'Not continuing', 'danger', 'button', '' ),
		),
		array(
			array( 'Graduate', 'primary', 'button', '' ),
			array( 'Back to the track', 'secondary', 'submit', 'Send this student back to their track? The track\'s welcome email is sent.' ),
		),
	)
);
ck(
	'a closed state offers Reopen alone, as an opener, and only when the state it was closed from is a current state',
	array( decide_labels( $decide['dropped'] ), decide_labels( $decide['spam2'] ), decide_labels( $decide['failed'] ), decide_of( $decide['spam'] ), decide_of( draw( $e5, 7, true ) ) ),
	array( array( 'Reopen' ), array( 'Reopen' ), array( 'Reopen' ), '', '' )
);
ck( 'Reopen is a secondary opener, hidden until the script shows it', array( decide_buttons( decide_of( $decide['dropped'] ) ), 1 === preg_match( '#<button type="button" class="wpcpm-btn wpcpm-btn--secondary" aria-controls="wpcpm-decide-enr-enrSITE0000000305-reopen-panel" aria-expanded="false" hidden>Reopen#', $decide['dropped'] ) ), array( array( array( 'Reopen', 'secondary', 'button', '' ) ), true ) );

// What the buttons that act at once do, and the ways out of a track apart, over the row (1 January 2027).
$over_row = static function ( $html ) {
	return preg_match_all( '#<p class="wpcpm-ui-intro">([^<]*)</p>#', decide_row( decide_of( $html ) ), $m ) ? array_map( static function ( $words ) { return html_entity_decode( $words, ENT_QUOTES ); }, $m[1] ) : array();
};
ck(
	'over the row: what Drop out, Not continuing and Did not complete each are for, where they stand side by side, and who the buttons that act at once email',
	array( $over_row( $decide['enrolled'] ), $over_row( $decide['paused'] ), $over_row( $decide['pending'] ), $over_row( $decide['waiting'] ), $over_row( $decide['dropped'] ) ),
	array(
		array( 'Drop out is for a student who left or stopped taking part. Not continuing is for one who will not go on for another reason. Did not complete is for one whose time ended with the work not finished.', 'Pause, Mark as pending graduation and Did not complete email nobody.' ),
		array( 'Drop out is for a student who left or stopped taking part. Not continuing is for one who will not go on for another reason.', 'Resume sends the student the track\'s welcome email.' ),
		array( 'Back to the track sends the student the track\'s welcome email.' ),
		array( 'Mark as spam emails nobody.' ),
		array(),
	)
);
$no_welcome = array( 'resume' => array( '15', WPCPM_Enrollment_States::PAUSED ), 'back' => array( '16', WPCPM_Enrollment_States::PENDING ) );
foreach ( $no_welcome as $which => $case ) {
	decide_case( 'enrSITE00000093' . $case[0], 0, array( 'state' => $case[1], 'mentor' => '' ) );
	$no_welcome[ $which ] = $over_row( draw( 'enrSITE00000093' . $case[0], 7, true ) );
}
ck( 'with no welcome due, Resume and Back to the track email nobody', array( $no_welcome['resume'][1] ?? '', $no_welcome['back'] ), array( 'Resume emails nobody.', array( 'Back to the track emails nobody.' ) ) );

// The welcome email is offered while it was not sent: a stamp of the site hides it, a stamp of before the move that is owed does not.
$stamp( $case_id['enrolled'], array( 'by' => 'site', 'at' => $day_stamp ) );
$sent = decide_labels( draw( $case_key['enrolled'], 7, true ) );
$stamp( $case_id['enrolled'], array( 'by' => 'before' ) );
$before = decide_labels( draw( $case_key['enrolled'], 7, true ) );
$stamp( $case_id['enrolled'], array( 'by' => 'before', 'owed' => true ) );
$owed = decide_labels( draw( $case_key['enrolled'], 7, true ) );
$GLOBALS['pmeta'][ $case_id['enrolled'] ][ WPCPM_Enrollments::FIELDS['mailed'] ] = array( array() );
ck(
	'Send the welcome email: not offered once the site sent it, nor for a stamp of before the move; offered while it is owed',
	array( in_array( 'Send the welcome email', $sent, true ), in_array( 'Send the welcome email', $before, true ), in_array( 'Send the welcome email', $owed, true ), count( $sent ), count( $owed ) ),
	array( false, false, true, 6, 7 )
);

// One primary button at most, in every state.
$primaries = array();

foreach ( $decide as $name => $html ) {
	$primaries[ $name ] = count(
		array_filter(
			decide_buttons( decide_of( $html ) ),
			static function ( $button ) {
				return 'primary' === $button[1];
			}
		)
	);
}

ck( 'in every state the area holds at most one primary button, and Reopen, Pause and the others are never primary', $primaries, array( 'waiting' => 1, 'enrolled' => 1, 'paused' => 1, 'pending' => 1, 'dropped' => 0, 'spam' => 0, 'spam2' => 0, 'failed' => 0 ) );

// The panels' words, letter for letter.
$panels_w = decide_panels( decide_of( $decide['waiting'] ) );
$panels_e = decide_panels( decide_of( $decide['enrolled'] ) );
$panels_d = decide_panels( decide_of( $decide['dropped'] ) );
ck( 'the panels are Enroll and Not continuing; Graduate, Drop out and Not continuing; Reopen', array( array_keys( $panels_w ), array_keys( $panels_e ), array_keys( $panels_d ) ), array( array( 'enroll', 'not_continuing' ), array( 'graduate', 'drop_out', 'not_continuing' ), array( 'reopen' ) ) );
ck(
	'the Enroll panel: Track and Start date required, Mentor optional, under Track whose choice it is and no other hint, the checkbox with its words and its hint, and "Enroll the student"',
	array(
		panel_words( $panels_w['enroll']['body'] ),
		1 === preg_match( '#<label class="wpcpm-ui-choice" for="wpcpm-enr-welcome-enrSITE0000000301"><input type="checkbox" class="wpcpm-ui-choice__input" id="wpcpm-enr-welcome-enrSITE0000000301" name="welcome" value="1" [^>]*><span class="wpcpm-ui-choice__text"><span class="wpcpm-ui-choice__words" id="wpcpm-enr-welcome-enrSITE0000000301-words">Send the welcome email now, with no mentor</span><span class="wpcpm-ui-choice__hint" id="wpcpm-enr-welcome-enrSITE0000000301-hint">With a mentor, the student gets the track&\#039;s welcome email now\. With none, it goes when a mentor is set, unless you tick the box\.</span>#', $panels_w['enroll']['body'] ),
		panel_confirm( $panels_w['enroll']['body'] ),
		preg_match_all( '#name="(track|mentor|start|welcome|decision|key|action)"#', $panels_w['enroll']['body'], $names ) ? $names[1] : array(),
	),
	array(
		array( array( 'Track', 'Required', 'The student asked for: Track A Label.' ), array( 'Mentor', 'Optional', 'A new mentor is emailed about this student.' ), array( 'Start date', 'Required', '' ) ),
		true,
		'Enroll the student',
		array( 'action', 'key', 'decision', 'track', 'mentor', 'start', 'welcome' ),
	)
);
ck(
	'the Enroll panel holds the stored track chosen, "No mentor" first in the mentor list, the stored start or else today in UTC',
	array(
		1 === preg_match( '#<select class="wpcpm-ui-field__control wpcpm-ui-field__control--select" id="wpcpm-enr-track-enroll-enrSITE0000000301" name="track" required aria-describedby="wpcpm-enr-track-enroll-enrSITE0000000301-hint"><option value="">Not recorded</option><option value="track-a" selected>Track A Label</option><option value="track-b">Track B Row</option></select>#', $panels_w['enroll']['body'] ),
		1 === preg_match( '#<option value="" selected="selected">No mentor</option><option value="mntSITE0000000001">Źdźbło Łąkowe</option>#', $panels_w['enroll']['body'] ),
		1 === preg_match( '#name="start" required value="' . gmdate( 'Y-m-d' ) . '"#', $panels_w['enroll']['body'] ),
		1 === preg_match( '#<select [^>]*name="mentor"#', $panels_w['enroll']['body'] ),
	),
	array( true, true, true, true )
);
$with_start = decide_case( 'enrSITE0000000309', 309, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'start' => '2026-10-05', 'mentor' => $m2 ) );
ck( 'the stored start and the stored mentor fill the Enroll panel', array( 1 === preg_match( '#name="start" required aria-describedby="wpcpm-enr-start-enroll-enrSITE0000000309-hint" value="2026-10-05"#', draw( 'enrSITE0000000309', 7, true ) ), 1 === preg_match( '#<option value="' . $m2 . '" selected="selected">Mentor Two</option>#', draw( 'enrSITE0000000309', 7, true ) ) ), array( true, true ) );
ck(
	'the Graduate panel: the date required with "Today or a later day." and who is emailed that day, the Note optional with its hint, "Graduate the student", the stored day or else today',
	array(
		panel_words( $panels_e['graduate']['body'] ),
		panel_confirm( $panels_e['graduate']['body'] ),
		1 === preg_match( '#id="wpcpm-enr-graduates_on-graduate-enrSITE0000000302" name="graduates_on" required[^>]*value="' . $graduates_on . '"#', $panels_e['graduate']['body'] ),
		1 === preg_match( '#id="wpcpm-enr-graduates_on-graduate-enrSITE0000000304" name="graduates_on" required[^>]*value="' . gmdate( 'Y-m-d' ) . '"#', decide_panels( decide_of( $decide['pending'] ) )['graduate']['body'] ),
	),
	array(
		array(
			array( 'Graduation date', 'Required', 'Today or a later day. On that day the student gets the certificate email, with their mentor in copy.' ),
			array( 'Note', 'Optional', 'The note stays here and is sent to nobody.' ),
		),
		'Graduate the student',
		true,
		true,
	)
);
$reasons = defined( 'WPCPM_Enrollment_States::DROPPED_OUT_REASONS' ) ? array_map( 'strval', constant( 'WPCPM_Enrollment_States::DROPPED_OUT_REASONS' ) ) : array();
ck(
	'the Drop out panel: the Reason required, "Choose a reason" first and then each reason as stored, the Note optional with its hint, "Record that the student dropped out"',
	array(
		panel_words( $panels_e['drop_out']['body'] ),
		panel_confirm( $panels_e['drop_out']['body'] ),
		preg_match( '#<select [^>]*name="reason"[^>]*>(.*?)</select>#', $panels_e['drop_out']['body'], $m ) ? html_entity_decode( strip_tags( str_replace( '</option>', '|', $m[1] ) ), ENT_QUOTES ) : '',
	),
	array(
		array(
			array( 'Reason', 'Required', 'With Withdrew the email confirms the withdrawal. With any other reason it says that the student left, and not why.' ),
			array( 'Note', 'Optional', 'The student and their tutor are emailed. The note stays here and is sent to nobody.' ),
		),
		'Record that the student dropped out',
		'Choose a reason|' . implode( '', array_map( static function ( $reason ) { return $reason . '|'; }, $reasons ) ),
	)
);
ck(
	'the Not continuing panel: the Note alone, optional, with its hint, and "Record that the student is not continuing"; no other panel asks a note',
	array( panel_words( $panels_e['not_continuing']['body'] ), panel_confirm( $panels_e['not_continuing']['body'] ), panel_words( $panels_w['not_continuing']['body'] ) === panel_words( $panels_e['not_continuing']['body'] ), array_keys( decide_panels( decide_of( $decide['paused'] ) ) ), array_keys( decide_panels( decide_of( $decide['pending'] ) ) ) ),
	array(
		array( array( 'Note', 'Optional', 'The student and their tutor are emailed. The note is sent to nobody.' ) ),
		'Record that the student is not continuing',
		true,
		array( 'drop_out', 'not_continuing' ),
		array( 'graduate' ),
	)
);
ck(
	'the Reopen panel: Why, required, with its hint, and "Reopen the enrollment"',
	array( panel_words( $panels_d['reopen']['body'] ), panel_confirm( $panels_d['reopen']['body'] ) ),
	array( array( array( 'Why', 'Required', 'The track\'s welcome email is sent. The student\'s access comes back at once. The reason is kept in the history.' ) ), 'Reopen the enrollment' )
);
$twice = array();
foreach ( $decide as $state => $drawn ) {
	if ( is_string( $drawn ) && preg_match_all( '#\sid="([^"]+)"#', $drawn, $ids ) ) { foreach ( array_count_values( $ids[1] ) as $one => $times ) { if ( $times > 1 ) { $twice[] = $state . ' ' . $one; } } }
}
ck( 'and so it is for a student in any state, the one who waits for a decision among them: a field of a panel is named by its decision', $twice, array() );
ck(
	'every field id is unique on the page, and each is the card\'s: wpcpm-enr-<field>-<key>, one of a panel named by its decision too',
	array( array_values( array_filter( array_count_values( preg_match_all( '#\bid="([^"]+)"#', $decide['enrolled'], $ids ) ? $ids[1] : array() ), static function ( $n ) { return $n > 1; } ) ), 1 === preg_match( '#id="wpcpm-enr-note-drop_out-enrSITE0000000302"#', $decide['enrolled'] ), 1 === preg_match( '#id="wpcpm-enr-reason-drop_out-enrSITE0000000302"#', $decide['enrolled'] ) ),
	array( array(), true, true )
);

// Each form: the post, the busy word, the nonce of its action and the key, the action, the key and the decision.
$spam_form = preg_match( '#<form method="post" action="https://example.org/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Saving">(<input type="hidden" name="_wpnonce"[^>]*><input type="hidden" name="_wp_http_referer"[^>]*>[^<]*(?:<input[^>]*>)*)<button type="submit" class="wpcpm-btn wpcpm-btn--danger" data-wpcpm-confirm="Mark this registration as spam#', $decide['waiting'], $m ) ? form_values( $m[1] ) : array();
ck( 'the at-once form of a move carries its nonce, the action, the key and the decision', $spam_form, array( '_wpnonce' => 'nonce:wpcpm_enrollment_move_enrSITE0000000301', '_wp_http_referer' => '/wp-admin/', 'action' => 'wpcpm_enrollment_move', 'key' => 'enrSITE0000000301', 'decision' => 'spam', 'from' => 'registered' ) );
$welcome_form = preg_match( '#<form [^>]*>((?:<input[^>]*>)*)<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" data-wpcpm-confirm="Send the track&\#039;s welcome email#', $decide['enrolled'], $m ) ? form_values( $m[1] ) : array();
ck( 'the welcome email form carries its own nonce and action and no decision', $welcome_form, array( '_wpnonce' => 'nonce:wpcpm_enrollment_welcome_enrSITE0000000302', '_wp_http_referer' => '/wp-admin/', 'action' => 'wpcpm_enrollment_welcome', 'key' => 'enrSITE0000000302' ) );
$from_found = array();
$from_want  = array();

foreach ( array( 'waiting' => 'registered', 'enrolled' => 'enrolled', 'paused' => 'paused', 'pending' => 'pending', 'dropped' => 'dropped_out' ) as $name => $drawn_state ) {
	$area = decide_of( $decide[ $name ] );

	$from_found[ $name ] = array( substr_count( $area, 'name="decision"' ), substr_count( $area, '<input type="hidden" name="from" value="' . $drawn_state . '">' ), substr_count( $area, 'name="from"' ) );
	$from_want[ $name ]  = array( substr_count( $area, 'name="decision"' ), substr_count( $area, 'name="decision"' ), substr_count( $area, 'name="decision"' ) );
}

ck( 'every form of a move posts the state the card was drawn at, and only the forms of a move do', $from_found, $from_want );
ck( 'and the forms are there to count: Waiting for a decision draws three, Enrolled six, Paused three, Pending two, Dropped out one', array( $from_found['waiting'][0], $from_found['enrolled'][0], $from_found['paused'][0], $from_found['pending'][0], $from_found['dropped'][0] ), array( 3, 6, 3, 2, 1 ) );
ck(
	'a panel\'s form names its decision and its key; every form is locked at the first press and busy with "Saving"',
	array(
		1 === preg_match( '#id="wpcpm-decide-enr-enrSITE0000000302-graduate-panel"[^>]*><form[^>]*>(?:<input[^>]*>)*?<input type="hidden" name="decision" value="graduate">#', $decide['enrolled'] ),
		substr_count( decide_of( $decide['enrolled'] ), '<form method="post" action="https://example.org/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Saving">' ),
		substr_count( decide_of( $decide['enrolled'] ), '<form' ),
	),
	array( true, 7, 7 )
);

// The area sits in the one article, after "Change the details" and before the article closes, and is no dashboard card.
$whole = $decide['enrolled'];
ck(
	'the Decide area sits inside the one article, after the fold "Change the details", headed Decide at h3, and holds nothing of a dashboard card',
	array(
		substr_count( $whole, '<article' ),
		strpos( $whole, 'Change the details' ) < strpos( $whole, '<div class="wpcpm-ui-decide"' ),
		1 === preg_match( '#</details><div class="wpcpm-ui-decide" id="wpcpm-decide-enr-enrSITE0000000302"><h3 class="wpcpm-ui-h">Decide</h3>(?:<p class="wpcpm-ui-intro">[^<]*</p>){2}<div class="wpcpm-ui-actions">#', $whole ),
		'</article>' === substr( $whole, -10 ),
		false === strpos( $whole, 'wpcpm-dashboard-card' ),
		substr_count( $whole, 'wpcpm-screen-reader' ) + substr_count( $whole, '<span class="screen-reader-text"> Pădure Înaltă</span>' ) > 0,
	),
	array( 1, true, true, true, true, true )
);

// With the setting off nothing of this is drawn and nothing of it is read.
$queries_before = count( $GLOBALS['queries'] );
$flash_before   = $GLOBALS['umeta_writes'];
$off_draws      = array();

foreach ( $case_key as $name => $case ) {
	$off_draws[ $name ] = draw( $case, 7, false );
}

$no_account_off = decide_case( 'enrSITE0000000310', 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED ) );
$off_draws[]    = draw( 'enrSITE0000000310', 7, false );
$audit_reads    = count(
	array_filter(
		array_slice( $GLOBALS['queries'], $queries_before ),
		static function ( $args ) {
			return isset( $args['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $args['post_type'];
		}
	)
);
ck(
	'with the setting off: no Decide area, no form, no input, no student account row, no history read beyond the one a drawing the History fold makes, and the card is the first card\'s, byte for byte',
	array(
		substr_count( implode( '', $off_draws ), 'wpcpm-decide-' ),
		substr_count( implode( '', $off_draws ), '<form' ),
		substr_count( implode( '', $off_draws ), 'Student account' ),
		$audit_reads - count( $off_draws ),
		$GLOBALS['umeta_writes'] === $flash_before,
		without_folds( draw( $e1, 7, false ) ),
	),
	array( 0, 0, 0, 0, true, $head . $marker . $line_p . $article . $table( $rows_e1 ) . '</article>' )
);

// Reopen asks the person seen both ways.
$other  = decide_case( 'enrSITE0000000113', 112, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'other.address@example.org' ) );
$reopen = decide_case( 'enrSITE0000000112', 0, array( 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'zdzblo@example.org' ) );
$held   = decide_labels( draw( 'enrSITE0000000112', 7, true ) );
$GLOBALS['pmeta'][ $other ][ WPCPM_Enrollments::FIELDS['state'] ]   = array( WPCPM_Enrollment_States::DROPPED_OUT );
$GLOBALS['pmeta'][ $other ][ WPCPM_Enrollments::FIELDS['current'] ] = array( '' );
$freed = decide_labels( draw( 'enrSITE0000000112', 7, true ) );
ck( 'Reopen is not offered while the account that holds the address has another current enrollment, and is offered once that one is closed', array( $held, $freed ), array( array(), array( 'Reopen' ) ) );

// Opening a panel: the typing a refused press kept, or the argument of the address.
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['enrolled'], array( 'decision' => 'graduate', 'graduates_on' => '2026-01-01', 'note' => 'Sample note' ), array( 'graduates_on' => 'Choose today or a later day.' ) );
$kept_html  = draw( $case_key['enrolled'], 7, true, true, true );
$kept_panel = decide_panels( decide_of( $kept_html ) );
ck( 'a refusal outside the freeze is taken when the form is drawn: nothing is left kept', isset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'enrollment-move:' . $case_key['enrolled'] ] ), false );
ck(
	'a kept typing that names Graduate opens its panel, with the typed day in its box and the sentence at its field; no other panel is open',
	array(
		array_keys( array_filter( $kept_panel, static function ( $panel ) { return $panel['open']; } ) ),
		1 === preg_match( '#name="graduates_on" required[^>]*value="2026-01-01"#', $kept_panel['graduate']['body'] ),
		1 === preg_match( '#<textarea[^>]*name="note"[^>]*>\nSample note</textarea>#', $kept_panel['graduate']['body'] ),
		false !== strpos( $kept_panel['graduate']['body'], 'Choose today or a later day.' ),
		1 === preg_match( '#id="wpcpm-enr-graduates_on-graduate-enrSITE0000000302"[^>]*aria-invalid="true"#', $kept_panel['graduate']['body'] ),
		1 === preg_match( '#<button type="button" class="wpcpm-btn" aria-controls="wpcpm-decide-enr-enrSITE0000000302-graduate-panel" aria-expanded="true" hidden>#', $kept_html ),
	),
	array( array( 'graduate' ), true, true, true, true, true )
);

$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7, 'moved' => 0 );
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['enrolled'], array( 'decision' => 'drop_out', 'reason' => 'Withdrew', 'note' => 'Sample note' ), array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
$frozen_a = decide_panels( decide_of( draw( $case_key['enrolled'], 7, true, true, true ) ) );
$frozen_b = decide_panels( decide_of( draw( $case_key['enrolled'], 7, true, true, true ) ) );
ck( 'while the freeze lasts the typing is peeked, not taken: Drop out stays open with its note, drawing after drawing', array( $frozen_a['drop_out']['open'], $frozen_b['drop_out']['open'], 1 === preg_match( '#<textarea[^>]*name="note"[^>]*>\nSample note</textarea>#', $frozen_b['drop_out']['body'] ), isset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'enrollment-move:' . $case_key['enrolled'] ] ) ), array( true, true, true, true ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
WPCPM_Flash::take( WPCPM_Flash::KEPT_CHANNEL . 'enrollment-move:' . $case_key['enrolled'] );

$asked_graduate = decide_panels( decide_of( draw( $case_key['enrolled'], 7, true, true, false, array( 'wpcpm_decide' => '  graduate ' ) ) ) );
$asked_pause    = draw( $case_key['enrolled'], 7, true, true, false, array( 'wpcpm_decide' => 'pause' ) );
$asked_nothing  = draw( $case_key['enrolled'], 7, true, true, false, array( 'wpcpm_decide' => 'nothing' ) );
$asked_array    = draw( $case_key['enrolled'], 7, true, true, false, array( 'wpcpm_decide' => array( 'graduate' ) ) );
$asked_other    = draw( $case_key['waiting'], 7, true, true, false, array( 'wpcpm_decide' => 'graduate' ) );
ck(
	'?wpcpm_decide=graduate opens its panel with no kept typing; pause (no panel), nothing, an array, and a decision this state does not offer open none',
	array( $asked_graduate['graduate']['open'], substr_count( $asked_pause, 'data-wpcpm-open' ), substr_count( $asked_nothing, 'data-wpcpm-open' ), substr_count( $asked_array, 'data-wpcpm-open' ), substr_count( $asked_other, 'data-wpcpm-open' ) ),
	array( true, 0, 0, 0, 0 )
);
// The panels the plain run opens: Reopen by the address and by kept typing, the typing before the address, a padded name, the tick kept.
$asked_reopen = decide_panels( decide_of( draw( $case_key['dropped'], 7, true, true, false, array( 'wpcpm_decide' => 'reopen' ) ) ) );
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['dropped'], array( 'decision' => 'reopen', 'note' => 'Sample note' ), array() );
$kept_reopen = decide_panels( decide_of( draw( $case_key['dropped'], 7, true, true, true ) ) );
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['enrolled'], array( 'decision' => 'graduate', 'note' => 'Sample note' ), array() );
$typed_first = decide_panels( decide_of( draw( $case_key['enrolled'], 7, true, true, true, array( 'wpcpm_decide' => 'drop_out' ) ) ) );
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['enrolled'], array( 'decision' => '  drop_out ', 'reason' => 'Withdrew' ), array() );
$typed_padded = decide_panels( decide_of( draw( $case_key['enrolled'], 7, true, true, true ) ) );
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['waiting'], array( 'decision' => 'enroll', 'welcome' => '1' ), array() );
$ticked = decide_panels( decide_of( draw( $case_key['waiting'], 7, true, true, true ) ) );
as_admin( 7, false );
WPCPM_Flash::keep( 'enrollment-move:' . $case_key['waiting'], array( 'decision' => 'enroll' ), array() );
$unticked = decide_panels( decide_of( draw( $case_key['waiting'], 7, true, true, true ) ) );
$open_of  = static function ( array $panels ) {
	return array_keys( array_filter( $panels, static function ( $panel ) { return $panel['open']; } ) );
};
ck(
	'Reopen opens by the address and by kept typing; kept typing wins over the address; a padded name still opens its panel; the Enroll tick comes back only when it was typed',
	array(
		$open_of( $asked_reopen ),
		$open_of( $kept_reopen ),
		$open_of( $typed_first ),
		$open_of( $typed_padded ),
		$open_of( $ticked ),
		1 === preg_match( '#name="welcome" value="1" [^>]*checked#', $ticked['enroll']['body'] ),
		1 === preg_match( '#name="welcome" value="1" [^>]*checked#', $unticked['enroll']['body'] ),
	),
	array( array( 'reopen' ), array( 'reopen' ), array( 'graduate' ), array( 'drop_out' ), array( 'enroll' ), true, false )
);

// The Graduate panel's day: a stored day before today gives today; today and a later day come as stored.
$day_cases = array(
	'past'  => array( 'enrSITE0000000321', '2020-01-01', gmdate( 'Y-m-d' ) ),
	'today' => array( 'enrSITE0000000322', gmdate( 'Y-m-d' ), gmdate( 'Y-m-d' ) ),
	'later' => array( 'enrSITE0000000323', '2099-03-01', '2099-03-01' ),
);
$day_found = array();
$day_want  = array();

foreach ( $day_cases as $name => $case ) {
	decide_case( $case[0], 330 + count( $day_found ), array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'graduates_on' => $case[1] ) );
	$day_found[ $name ] = 1 === preg_match( '#id="wpcpm-enr-graduates_on-graduate-' . $case[0] . '" name="graduates_on" required[^>]*value="([^"]*)"#', decide_panels( decide_of( draw( $case[0], 7, true ) ) )['graduate']['body'], $m ) ? $m[1] : null;
	$day_want[ $name ]  = $case[2];
}

ck( 'the Graduate day: a stored day before today shows today; today and a later day show as stored', $day_found, $day_want );
ck( 'the constants the handlers answer to', array_map( static function ( $name ) { return defined( 'WPCPM_Enrollment_Card::' . $name ) ? constant( 'WPCPM_Enrollment_Card::' . $name ) : null; }, array( 'ACTION_MOVE', 'ACTION_WELCOME', 'ARG_DECIDE' ) ), array( 'wpcpm_enrollment_move', 'wpcpm_enrollment_welcome', 'wpcpm_decide' ) );

// The Student account row: why an enrolled student holds no account yet.
$no_account = decide_case( 'enrSITE0000000311', 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'zdzblo.sample@example.org' ) );
$not_yet    = 'Not given yet: the site gives it within a minute.';
$drawn      = draw( 'enrSITE0000000311', 7, true );
ck( 'an enrolled student with no account and no refusal on record: "Student account" after "Mentor", saying the site gives it within a minute', array( kv( $drawn, 'Student account' ), array_slice( kv_labels( $drawn ), 3, 3 ) ), array( $not_yet, array( 'Mentor', 'Student account', 'Tutor' ) ) );
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'account_refused', 'enrollment' => 'enrSITE0000000311', 'ground' => 'system', 'message' => 'The enrollment\'s address is not one an account can be made for, so no account was given.', 'data' => array( 'address' => false ) ) );
$address_row = kv( draw( 'enrSITE0000000311', 7, true ), 'Student account' );
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'account_refused', 'enrollment' => 'enrSITE0000000311', 'ground' => 'system', 'message' => 'The address belongs to an account that cannot be a student\'s, so no account was given.', 'data' => array( 'fenced' => true ) ) );
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => 'enrSITE0000000311', 'ground' => 'manager', 'message' => 'Moved from Waiting for a decision to Enrolled.', 'data' => array( 'from' => 'registered' ) ) );
$fenced_row = kv( draw( 'enrSITE0000000311', 7, true ), 'Student account' );
ck(
	'the newest of the last rows that says fenced or no address gives the sentence, a later move notwithstanding; an address row gives its own',
	array( $address_row, $fenced_row ),
	array( 'The enrollment\'s address is not one an account can be made for, so no account was given.', 'The address belongs to an account that cannot be a student\'s, so no account was given.' )
);
$admin_acct = decide_case( 'enrSITE0000000312', 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'Admin.Sample@example.org' ) );
$admin_row  = draw( 'enrSITE0000000312', 7, true );
ck( 'no row on record and the address is an Administrator\'s own: the Administrator sentence', kv( $admin_row, 'Student account' ), 'This address belongs to an Administrator\'s account, so no student account was given.' );
$waiting_no_account = decide_case( 'enrSITE0000000314', 0, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'email' => 'zdzblo.waiting@example.org' ) );
$refusal_a = 'A sentence far back in the history.';
$refusal_b = 'Another sentence far back in the history.';
decide_case( 'enrSITE0000000313', 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'zdzblo.old@example.org' ) );
decide_case( 'enrSITE0000000315', 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'zdzblo.older@example.org' ) );
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'account_refused', 'enrollment' => 'enrSITE0000000313', 'ground' => 'system', 'message' => $refusal_a, 'data' => array( 'fenced' => true ) ) );
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'account_refused', 'enrollment' => 'enrSITE0000000315', 'ground' => 'system', 'message' => $refusal_b, 'data' => array( 'address' => false ) ) );

foreach ( array( 'enrSITE0000000313', 'enrSITE0000000315' ) as $old_key ) {
	foreach ( array( 'Paused.', 'Resumed.', 'Note added.', 'Welcome email sent.', 'Moved.', 'Moved again.' ) as $later ) {
		WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => $old_key, 'ground' => 'manager', 'message' => $later, 'data' => array() ) );
	}
}

decide_case( 'enrSITE0000000319', 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => 'zdzblo.oldest@example.org' ) );
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'account_refused', 'enrollment' => 'enrSITE0000000319', 'ground' => 'system', 'message' => $refusal_a, 'data' => array( 'fenced' => true ) ) );

for ( $n = 0; $n < 60; $n++ ) {
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => 'enrSITE0000000319', 'ground' => 'manager', 'message' => 'Moved.', 'data' => array() ) );
}

ck( 'a refusal under sixty later rows still gives its sentence', kv( draw( 'enrSITE0000000319', 7, true ), 'Student account' ), $refusal_a );
ck(
	'a refusal followed by six later rows still gives its sentence; a refused row, a registered student and a student with an account get no row',
	array(
		kv( draw( 'enrSITE0000000313', 7, true ), 'Student account' ),
		kv( draw( 'enrSITE0000000315', 7, true ), 'Student account' ),
		kv( draw( 'enrSITE0000000314', 7, true ), 'Student account' ),
		kv( $decide['enrolled'], 'Student account' ),
	),
	array( $refusal_a, $refusal_b, null, null )
);

// The Email address row (the owner, 30 December 2026): where the site writes to the student.
wpcpm_test_user( 191, 'New.Sample@example.org' );
wpcpm_test_user( 192, 'not an address' );
decide_case( 'enrSITE0000000391', 191, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'email' => 'old.sample@example.org' ) );
decide_case( 'enrSITE0000000392', 192, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'email' => 'Kept.Sample@example.org' ) );
decide_case( 'enrSITE0000000393', 0, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'email' => '' ) );
decide_case( 'enrSITE0000000394', 0, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'email' => 'odd?name+tag@example.org' ) );
$mail_of = static function ( $key ) { return kv( draw( $key, 7, true ), 'Email address' ); };
ck(
	'the first row is the address the site writes to: the account\'s, with the enrollment\'s own beside it when that is another one; the enrollment\'s while no account has a usable one; none',
	array( kv_labels( draw( 'enrSITE0000000391', 7, true ) )[0], $mail_of( 'enrSITE0000000391' ), $mail_of( 'enrSITE0000000392' ), $mail_of( 'enrSITE0000000311' ), $mail_of( 'enrSITE0000000393' ), substr_count( draw( 'enrSITE0000000391', 7, true ), 'mailto:new.sample@example.org' ) ),
	array( 'Email address', 'new.sample@example.org. The enrollment has another one: old.sample@example.org', 'kept.sample@example.org', 'zdzblo.sample@example.org', 'Not recorded', 1 )
);

ck( 'an address with a question mark in it: the link keeps it whole, and the page shows it as it is', array( substr_count( draw( 'enrSITE0000000394', 7, true ), 'href="mailto:odd%3Fname%2Btag@example.org"' ), $mail_of( 'enrSITE0000000394' ) ), array( 1, 'odd?name+tag@example.org' ) );

// The Administrator's test is the accounts class's own: the capability or the role, read before the history, the freeze on or off.
$admin_sentence = 'This address belongs to an Administrator\'s account, so no student account was given.';
wpcpm_test_user( 115, 'role.only@example.org' );
$GLOBALS['users'][115]->roles = array( 'administrator' );
wpcpm_test_user( 116, 'cap.only@example.org' );
$GLOBALS['users'][116]->roles = array( 'editor' );
$GLOBALS['manage'][]          = 116;
wpcpm_test_user( 117, 'plain.member@example.org' );
$GLOBALS['users'][117]->roles = array( 'subscriber' );
$admin_cases = array(
	'enrSITE0000000316' => 'role.only@example.org',
	'enrSITE0000000317' => 'cap.only@example.org',
	'enrSITE0000000318' => 'plain.member@example.org',
);

foreach ( $admin_cases as $admin_key => $admin_address ) {
	decide_case( $admin_key, 0, array( 'state' => WPCPM_Enrollment_States::ENROLLED, 'email' => $admin_address ) );
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'account_refused', 'enrollment' => $admin_key, 'ground' => 'system', 'message' => $refusal_a, 'data' => array( 'fenced' => true ) ) );
}

$admin_drawn = array();

foreach ( array_keys( $admin_cases ) as $admin_key ) {
	$admin_drawn[] = kv( draw( $admin_key, 7, true ), 'Student account' );
}

$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7, 'moved' => 0 );

foreach ( array_keys( $admin_cases ) as $admin_key ) {
	$admin_drawn[] = kv( draw( $admin_key, 7, true ), 'Student account' );
}

unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
ck(
	'an address held by the role alone, or by the capability alone, reads the Administrator sentence over an older refusal, frozen or not; another account keeps the refusal\'s',
	$admin_drawn,
	array( $admin_sentence, $admin_sentence, $refusal_a, $admin_sentence, $admin_sentence, $refusal_a )
);

// A drawing of the Decide area writes and sends nothing.
$writes_decide = wpcpm_test_writes();
$mails_decide  = $GLOBALS['mails'];
$GLOBALS['actions'] = array();
foreach ( $case_key as $case ) {
	draw( $case, 7, true );
}
ck( 'drawing the Decide area of every state writes no post and no meta, sends no mail and fires no action', array( wpcpm_test_writes() === $writes_decide, $GLOBALS['mails'] === $mails_decide, $GLOBALS['actions'] ), array( true, true, array() ) );

// ------------------------------------------------------------------ the decisions' handlers
echo "--- the decisions' handlers\n";

/**
 * Press a button of the Decide area as one request does: the action's handler, with the nonce the form carries and the
 * fields the panel posts. What the handler ended with, what it flashed and what it kept for the next drawing.
 *
 * @param string $handler `handle_move` or `handle_welcome`.
 * @param string $key     The key as posted (a padded one is posted as given).
 * @param array  $fields  The posted fields: `decision` and the panel's own.
 * @param array  $over    `viewer`, `on_site`, `nonce` (false for a stale one), `nonce_for` (the key the nonce was made for),
 *                        `no_from` (post no state, as a hand-made post does), `no_was` (post no track, as a page opened
 *                        before the update does).
 */
function press( $handler, $key, array $fields, array $over = array() ) {
	$action = 'handle_welcome' === $handler ? 'wpcpm_enrollment_welcome' : 'wpcpm_enrollment_move';

	// The form posts the state the card drew, which is the state the record holds when the press is made.
	if ( 'handle_move' === $handler && ! isset( $fields['from'] ) && empty( $over['no_from'] ) ) {
		$post_id = WPCPM_Enrollments::find_by_key( trim( $key ) );

		if ( $post_id > 0 ) {
			$fields['from'] = stored_of( $post_id )['state'];
		}
	}

	// And Enroll the track it drew.
	if ( 'handle_move' === $handler && 'enroll' === ( $fields['decision'] ?? '' ) && ! isset( $fields['was'] ) && empty( $over['no_was'] ) && empty( $over['no_from'] ) ) {
		$post_id = WPCPM_Enrollments::find_by_key( trim( $key ) );

		if ( $post_id > 0 ) {
			$fields['was'] = stored_of( $post_id )['track'];
		}
	}

	as_admin( $over['viewer'] ?? 7, false );
	$GLOBALS['people_on_site'] = $over['on_site'] ?? true;
	$GLOBALS['redirects']      = array();
	$_POST                     = array_merge(
		array(
			'action'   => $action,
			'key'      => $key,
			'_wpnonce' => ( $over['nonce'] ?? true ) ? 'nonce:' . $action . '_' . ( $over['nonce_for'] ?? trim( $key ) ) : 'nonce:stale',
		),
		$fields
	);
	$ended = 'returned';

	if ( ! method_exists( 'WPCPM_Enrollment_Card', $handler ) ) {
		$_POST = array();

		return array( 'uid' => 0, 'ended' => 'no handler', 'url' => '', 'flash' => array(), 'text' => '', 'kept' => array( 'values' => array(), 'problems' => array(), 'lasting' => false ) );
	}

	try {
		WPCPM_Enrollment_Card::$handler();
	} catch ( Wpcpm_Test_Redirected $redirected ) {
		$ended = 'redirected';
	} catch ( Wpcpm_Test_Died $died ) {
		$ended = $died->getMessage();
	}

	$_POST = array();

	// The page the redirect goes to is another request: it remembers nothing this one took.
	$memory = new ReflectionProperty( 'WPCPM_Flash', 'taken' );

	if ( PHP_VERSION_ID < 80100 ) {
		$memory->setAccessible( true );
	}

	$memory->setValue( null, array() );

	$flash = WPCPM_Flash::peek( 'enrollment-card' );

	return array(
		'uid'   => $GLOBALS['uid'],
		'ended' => $ended,
		'url'   => $GLOBALS['redirects'] ? $GLOBALS['redirects'][0] : '',
		'flash' => is_array( $flash ) ? $flash : array(),
		'text'  => is_array( $flash ) && isset( $flash['text'] ) ? $flash['text'] : '',
		'kept'  => WPCPM_Flash::peek_kept( 'enrollment-move:' . trim( $key ) ),
	);
}

/** A move press: the decision and its fields. */
function press_move( $key, $decision, array $fields = array(), array $over = array() ) {
	return press( 'handle_move', $key, array_merge( array( 'decision' => $decision ), $fields ), $over );
}

/** The rows of kind `enrollment_moved` an enrollment's history holds, oldest first. */
function move_rows( $key ) {
	return array_values(
		array_filter(
			array_reverse( history_of( $key ) ),
			static function ( $row ) {
				return isset( $row['kind'] ) && WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $row['kind'];
			}
		)
	);
}

/** The mails sent so far, by the email's id (or all). */
function mails_of( $context = '' ) {
	return array_values(
		array_filter(
			$GLOBALS['mails'],
			static function ( $mail ) use ( $context ) {
				return '' === $context || ( $mail['context'] ?? '' ) === $context;
			}
		)
	);
}

/** Where every recorder stands, for a comparison after a press that must change nothing. */
function standing() {
	return array(
		'writes'  => wpcpm_test_writes(),
		'mails'   => $GLOBALS['mails'],
		'actions' => $GLOBALS['actions'],
		'remote'  => $GLOBALS['remote'],
		'pairs'   => $GLOBALS['wpdb']->pair_writes,
		'rows'    => count( $GLOBALS['posts'] ),
	);
}

/** One enrollment of the handlers' cases, held by an address of its own and no account unless given. */
function handler_case( $n, array $over = array(), $author = 0 ) {
	global $school;

	$key = 'enrSITE0000000' . $n;

	return array(
		$key,
		enroll(
			$key,
			$author,
			array_merge(
				array(
					'email'       => 'student' . $n . '@example.org',
					'state'       => WPCPM_Enrollment_States::ENROLLED,
					'mentor'      => '',
					'institution' => $school,
					'tutor'       => array(),
					'mailed'      => array(),
				),
				$over
			)
		),
	);
}

/** An enrollment's state as the record holds it. */
function state_of_card( $post_id ) {
	return stored_of( $post_id )['state'];
}

$GLOBALS['emails_on'] = true;
$day_ahead            = gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS );
$day_before           = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
$today                = gmdate( 'Y-m-d' );
$move_url             = $students_url;
$not_now              = 'Nothing was changed: this enrollment cannot make that move now. Read the card again.';
$locked_said          = 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.';
$read_only            = 'Read only: the site does not keep the record now. Change students and mentors in Airtable.';

wpcpm_test_user( 122, 'person.both@example.org' );

/** An account the mail class can address: a user object that says it exists, as WordPress's does. */
class WP_User {
	public $ID         = 0;
	public $user_email = '';
	public $user_login = '';
	public $display_name = '';
	public $roles        = array();

	public function __construct( $id, $email ) {
		$this->ID         = $id;
		$this->user_email = $email;
		$this->user_login = 'account' . $id;
	}

	public function exists() {
		return $this->ID > 0;
	}
}

$GLOBALS['users'][21] = new WP_User( 21, 'zdzblo.mentor@example.org' );
$GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ] = array(
	'v'      => WPCPM_Mentor_Assigned::SCHEMA_VERSION,
	'seeded' => 1764000000,
	'told'   => array( 'mntSITE0000000900' => array( 'enrSITE0000000900' ) ),
);

ck( 'the mail stack is real: the track\'s welcome email exists, and the pair\'s teller is the product\'s', array( null !== WPCPM_Mail_Templates::get( 'enrollment-welcome-track-a' ), method_exists( 'WPCPM_Mentor_Assigned', 'tell_owed' ) ), array( true, true ) );

// The actions and the nonce keys, and the public face the handlers add.
if ( class_exists( 'WPCPM_Enrollment_Card' ) ) {
	$GLOBALS['hooks'] = array();
	WPCPM_Enrollment_Card::init();
	ck(
		'init() hooks the four handlers on admin-post, each to its own method',
		$GLOBALS['hooks'],
		array(
			array( 'admin_post_wpcpm_enrollment_details', array( 'WPCPM_Enrollment_Card', 'handle_details' ) ),
			array( 'admin_post_wpcpm_enrollment_move', array( 'WPCPM_Enrollment_Card', 'handle_move' ) ),
			array( 'admin_post_wpcpm_enrollment_welcome', array( 'WPCPM_Enrollment_Card', 'handle_welcome' ) ),
			array( 'admin_post_wpcpm_enrollment_note', array( 'WPCPM_Enrollment_Card', 'handle_note' ) ),
		)
	);
}

// ---- the setting off: nothing is read, written or sent
list( $off_key, $off_id ) = handler_case( 130 );
$queries_before           = count( $GLOBALS['queries'] );
$before                   = standing();
$off_move                 = press_move( $off_key, 'pause', array(), array( 'on_site' => false, 'no_from' => true ) );
$off_enroll               = press_move( $off_key, 'enroll', array( 'track' => 'track-a', 'start' => $day_ahead, 'welcome' => '1' ), array( 'on_site' => false, 'no_from' => true ) );
$off_welcome              = press( 'handle_welcome', $off_key, array(), array( 'on_site' => false ) );
ck(
	'the setting off: a hand-made post to each action, with a good nonce, says the read-only line and reads, moves, patches, sends and writes nothing',
	array( $off_move['text'], $off_enroll['text'], $off_welcome['text'], $off_move['ended'], standing() === $before, count( $GLOBALS['queries'] ) === $queries_before, state_of_card( $off_id ), $off_move['kept']['values'] ),
	array( $read_only, $read_only, $read_only, 'redirected', true, true, WPCPM_Enrollment_States::ENROLLED, array() )
);

// ---- Enroll, with a mentor: the move, then the change, the welcome once, the mentor told once
$GLOBALS['users'][22] = new WP_User( 22, 'mentor.two@example.org' );

// The mentors' lists count the statuses the program tracks; the pairs the earlier checks left owed are let go.
$GLOBALS['settings']['student_statuses'] = array( 'Track A Status', 'Track B Status' );

foreach ( array_keys( $GLOBALS['opts'] ) as $owed_name ) {
	if ( 0 === strpos( (string) $owed_name, WPCPM_Mentor_Assigned::OWED_PREFIX ) ) {
		unset( $GLOBALS['opts'][ $owed_name ] );
	}
}

list( $en_key, $en_id ) = handler_case(
	121,
	array(
		'name'   => 'Pădure Înaltă',
		'email'  => 'padure.new@example.org',
		'state'  => WPCPM_Enrollment_States::REGISTERED,
		'track'  => 'track-b',
		'status' => 'Track B Status',
		'start'  => '',
	)
);
$GLOBALS['actions']                = array();
$GLOBALS['assigned_calls']         = array();
$GLOBALS['mails']                  = array();
$GLOBALS['wpdb']->pair_writes      = array();
$enrolled_post                     = array( 'track' => 'track-a', 'mentor' => $m1, 'start' => '2026-12-29' );
$en                                = press_move( ' ' . $en_key . ' ', 'enroll', $enrolled_post );
$en_hooks                          = array_values(
	array_filter(
		$GLOBALS['actions'],
		static function ( $call ) {
			return in_array( $call[0], array( 'wpcpm_enrollment_moved', 'wpcpm_enrollment_changed' ), true );
		}
	)
);
$en_changed                        = isset( $en_hooks[1][2] ) ? array_keys( $en_hooks[1][2] ) : array();
sort( $en_changed );
$en_rows                           = move_rows( $en_key );
ck(
	'Enroll with a track, a mentor and a start: redirected to the card, one move to enrolled and then one change holding the track, its status, the start and the mentor',
	array( $en['ended'], $en['url'], array_column( $en_hooks, 0 ), $en_hooks[0] ?? null, $en_changed, stored_of( $en_id )['state'], stored_of( $en_id )['track'], stored_of( $en_id )['status'], stored_of( $en_id )['start'], stored_of( $en_id )['mentor'] ),
	array( 'redirected', $students_url . $en_key, array( 'wpcpm_enrollment_moved', 'wpcpm_enrollment_changed' ), array( 'wpcpm_enrollment_moved', $en_key, 'registered', 'enrolled', $en['uid'] ), array( 'mentor', 'start', 'status', 'track' ), 'enrolled', 'track-a', 'Track A Status', '2026-12-29', $m1 )
);
ck(
	'the move is one history row on the manager ground by the Administrator who pressed',
	array( count( $en_rows ), $en_rows[0]['ground'] ?? '', $en_rows[0]['actor'] ?? '' ),
	array( 1, 'manager', $en['uid'] )
);
ck(
	'exactly one welcome email, to the student\'s address, and none to anybody else; the mentor\'s email waits for the teller',
	array( count( mails_of( 'enrollment-welcome-track-a' ) ), mails_of( 'enrollment-welcome-track-a' )[0][0] ?? '', count( $GLOBALS['mails'] ), count( mails_of( WPCPM_Mentor_Assigned::CONTEXT ) ) ),
	array( 1, 'padure.new@example.org', 1, 0 )
);
ck(
	'the pair\'s listener met the change once, with the enrollment already enrolled, and wrote the pair\'s row once, for the mentor given',
	array( $GLOBALS['assigned_calls'], $GLOBALS['wpdb']->pair_writes, get_option( WPCPM_Mentor_Assigned::OWED_PREFIX . $en_key )['mentor'] ?? '' ),
	array( array( array( $en_key, 'enrolled' ) ), array( WPCPM_Mentor_Assigned::OWED_PREFIX . $en_key ), $m1 )
);
ck( 'the sentence: enrolled, the welcome sent, the mentor emailed within a day while the pair is still owed', array( $en['text'], $en['flash']['tone'] ?? '' ), array( 'The student is enrolled. The track\'s welcome email is sent. The mentor is emailed within a day.', 'success' ) );
WPCPM_Mentor_Assigned::tell_owed();
$told = mails_of( WPCPM_Mentor_Assigned::CONTEXT );
ck( 'the teller then sends the mentor exactly one "Student assigned, to the mentor" email, to the mentor\'s account, and drops the pair', array( count( $told ), $told[0][0] ?? '', isset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $en_key ] ) ), array( 1, 'zdzblo.mentor@example.org', false ) );

$before_again = standing();
$GLOBALS['actions'] = array();
$again = press_move( $en_key, 'enroll', $enrolled_post );
WPCPM_Mentor_Assigned::tell_owed();
$before_again['actions'] = array();
$after_again             = standing();
ck(
	'the same Enroll run again: the state is enrolled now, so the not-now sentence, nothing written, nothing sent, the mentor told nothing more',
	array( $again['text'], $again['flash']['tone'] ?? '', $after_again === $before_again, $GLOBALS['actions'], count( mails_of( WPCPM_Mentor_Assigned::CONTEXT ) ), count( mails_of( 'enrollment-welcome-track-a' ) ) ),
	array( $not_now, 'error', true, array(), 1, 1 )
);

// ---- Enroll, with the teller at hand: the same sentence the mentor's own email gives
$GLOBALS['tell_at_once'] = true;
list( $at_key, $at_id )  = handler_case( 122, array( 'name' => 'Źdźbło Łąkowe', 'email' => 'student122@example.org', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['mails']        = array();
$at                      = press_move( $at_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
$GLOBALS['tell_at_once'] = false;
ck(
	'with the mentor told before the sentence is made: "The mentor has been emailed.", and exactly one email to that mentor',
	array( $at['text'], count( mails_of( WPCPM_Mentor_Assigned::CONTEXT ) ), mails_of( WPCPM_Mentor_Assigned::CONTEXT )[0][0] ?? '', count( mails_of( 'enrollment-welcome-track-a' ) ) ),
	array( 'The student is enrolled. The track\'s welcome email is sent. The mentor has been emailed.', 1, 'mentor.two@example.org', 1 )
);

// ---- Enroll, while Settings send mentors no such email
$GLOBALS['settings']['mentor_assigned_email'] = false;
list( $ao_key ) = handler_case( 498, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$ao_hint        = panel_words( decide_panels( decide_of( draw( $ao_key, 7, true ) ) )['enroll']['body'] )[1][2];
$GLOBALS['mails'] = array();
$ao             = press_move( $ao_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
WPCPM_Mentor_Assigned::tell_owed();
ck(
	'the mentors\' email switched off: the Enroll panel says so before the press, the sentence after it says it again, and no email goes to the mentor',
	array( $ao_hint, $ao['text'], count( mails_of( WPCPM_Mentor_Assigned::CONTEXT ) ) ),
	array( 'A new mentor is not emailed: that email is switched off in Settings.', 'The student is enrolled. The track\'s welcome email is sent. The mentor is not emailed.', 0 )
);
unset( $GLOBALS['settings']['mentor_assigned_email'], $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $ao_key ] );

// ---- Enroll, with no mentor: the box decides
list( $nb_key, $nb_id ) = handler_case( 123, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
list( $nn_key, $nn_id ) = handler_case( 124, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['mails']       = array();
$GLOBALS['wpdb']->pair_writes = array();
$ticked_enroll          = press_move( $nb_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1' ) );
$sent_one               = mails_of( 'enrollment-welcome-track-a' );
$unticked_enroll        = press_move( $nn_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead ) );
ck(
	'no mentor and the box ticked: exactly one welcome, to the student; "The student is enrolled. The track\'s welcome email is sent." and no mention of a mentor',
	array( $ticked_enroll['text'], count( $sent_one ), $sent_one[0][0] ?? '', $GLOBALS['wpdb']->pair_writes, stored_of( $nb_id )['state'] ),
	array( 'The student is enrolled. The track\'s welcome email is sent.', 1, 'student123@example.org', array(), 'enrolled' )
);
ck(
	'no mentor and no box: no email at all, and "The student is enrolled. The welcome email goes when a mentor is set."',
	array( $unticked_enroll['text'], count( $GLOBALS['mails'] ), stored_of( $nn_id )['state'], stored_of( $nn_id )['mailed'] ),
	array( 'The student is enrolled. The welcome email goes when a mentor is set.', 1, 'enrolled', array() )
);
list( $nr_key, $nr_id )    = handler_case( 125, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['refuse_mail']    = true;
$refused_welcome           = press_move( $nr_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1' ) );
$GLOBALS['refuse_mail']    = false;
ck(
	'no mentor, the box ticked and the mail refused: still enrolled, the sentence says the welcome could not be sent and to send it from the card, and nothing is marked as sent',
	array( $refused_welcome['text'], stored_of( $nr_id )['state'], stored_of( $nr_id )['mailed'] ),
	array( 'The student is enrolled. The welcome email could not be sent just now; send it from this card.', 'enrolled', array() )
);

// ---- Enroll refused before anything
list( $bad_key, $bad_id ) = handler_case( 126, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$before_bad               = standing();
$bad_cases                = array(
	'track'  => array( array( 'track' => 'track-zz', 'mentor' => '', 'start' => $day_ahead ), 'track', 'Choose a track from the list.' ),
	'mentor' => array( array( 'track' => 'track-a', 'mentor' => $m3, 'start' => $day_ahead ), 'mentor', 'Choose a mentor from the list.' ),
	'key'    => array( array( 'track' => 'track-a', 'mentor' => 'Jane Legacy', 'start' => $day_ahead ), 'mentor', 'Choose a mentor from the list.' ),
	'date'   => array( array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-02-30' ), 'start', 'Write the date as a day of the calendar.' ),
	'none'   => array( array( 'track' => 'track-a', 'mentor' => '', 'start' => '' ), 'start', 'Write the date as a day of the calendar.' ),
	'blank'  => array( array( 'track' => '', 'mentor' => '', 'start' => $day_ahead ), 'track', 'Choose a track from the list.' ),
);
$bad_found                = array();
$bad_want                 = array();

foreach ( $bad_cases as $name => $case ) {
	$answer              = press_move( $bad_key, 'enroll', $case[0] );
	$bad_found[ $name ]  = array( $answer['text'], array_keys( $answer['kept']['problems'] ), $answer['kept']['problems'][ $case[1] ] ?? '', $answer['kept']['values']['decision'] ?? '', $answer['kept']['values']['start'] ?? 'none' );
	$bad_want[ $name ]   = array( $case[2], array( $case[1] ), $case[2], 'enroll', $case[0]['start'] );
}

ck( 'Enroll with a track off the list, an inactive or a made-up mentor, a day off the calendar or no day: each its own sentence at its own field, the typing kept with the decision', $bad_found, $bad_want );
$bad_before = $before_bad;
ck( 'and no move, no change, no email and no row: the enrollment is still waiting for a decision', array( standing() === $bad_before, stored_of( $bad_id )['state'], stored_of( $bad_id )['track'], move_rows( $bad_key ) ), array( true, 'registered', 'track-b', array() ) );
$padded_mentor = press_move( $bad_key, 'enroll', array( 'track' => ' track-a ', 'mentor' => ' ' . $m1 . ' ', 'start' => ' ' . $day_ahead . ' ' ) );
ck( 'a padded track, mentor and day are taken as trimmed', array( $padded_mentor['text'], stored_of( $bad_id )['track'], stored_of( $bad_id )['mentor'], stored_of( $bad_id )['start'] ), array( 'The student is enrolled. The track\'s welcome email is sent. The mentor is emailed within a day.', 'track-a', $m1, $day_ahead ) );

// ---- Enroll: a change refused after the move
list( $pr_key, $pr_id )  = handler_case( 127, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_TRACK;
$partial                   = press_move( $pr_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead ) );
$GLOBALS['meta_fails_key'] = '';
ck(
	'a change the record refuses after the move: still enrolled, and the sentence says what was not saved and why',
	array( $partial['text'], stored_of( $pr_id )['state'], stored_of( $pr_id )['track'], count( move_rows( $pr_key ) ) ),
	array( 'The student is enrolled, but the track, the start date and the mentor were not saved. The record could not be written. Try again in a while.', 'enrolled', 'track-b', 1 )
);

// ---- the at-once moves: one move each, on the manager ground, and its sentence
$once      = array(
	'pause'   => array( WPCPM_Enrollment_States::PAUSED, 'The enrollment is paused. Nobody was emailed.' ),
	'resume'  => array( WPCPM_Enrollment_States::ENROLLED, 'The enrollment is resumed. Nobody was emailed.' ),
	'pending' => array( WPCPM_Enrollment_States::PENDING, 'The student is marked as pending graduation. Nobody was emailed.' ),
	'back'    => array( WPCPM_Enrollment_States::ENROLLED, 'The student is back on their track. Nobody was emailed.' ),
	'failed'  => array( WPCPM_Enrollment_States::FAILED, 'The student is recorded as not having completed. Nobody was emailed.' ),
);
list( $oc_key, $oc_id ) = handler_case( 141 );
$GLOBALS['mails']       = array();
$once_found             = array();
$once_want              = array();

foreach ( $once as $decision => $expected ) {
	$rows_before = count( move_rows( $oc_key ) );
	$answer      = press_move( $oc_key, $decision );
	$rows        = move_rows( $oc_key );
	$last        = $rows ? $rows[ count( $rows ) - 1 ] : array();

	$once_found[ $decision ] = array( $answer['text'], $answer['flash']['tone'] ?? '', state_of_card( $oc_id ), count( $rows ) - $rows_before, $last['ground'] ?? '', $last['actor'] ?? '' );
	$once_want[ $decision ]  = array( $expected[1], 'success', $expected[0], 1, 'manager', $answer['uid'] );
}

ck( 'Pause, Resume, Mark as pending graduation, Back to the track and Did not complete: each one move on the manager ground by the Administrator, its sentence letter for letter', $once_found, $once_want );
ck( 'and none of them sent an email', $GLOBALS['mails'], array() );
list( $sp_key, $sp_id ) = handler_case( 142, array( 'state' => WPCPM_Enrollment_States::REGISTERED ) );
$spam                   = press_move( $sp_key, 'spam' );
ck( 'Mark as spam on a waiting registration: one move to spam, "The registration is marked as spam. Nobody was emailed.", no email', array( $spam['text'], state_of_card( $sp_id ), count( move_rows( $sp_key ) ), $GLOBALS['mails'] ), array( 'The registration is marked as spam. Nobody was emailed.', WPCPM_Enrollment_States::SPAM, 1, array() ) );

// ---- Not continuing and Drop out: what is sent, and what the sentence says of it
list( $nc_key, $nc_id ) = handler_case( 132 );
$GLOBALS['mails']       = array();
$nc                     = press_move( ' ' . $nc_key, 'not_continuing', array( 'note' => ' Moved to another city ' ) );
$nc_rows                = move_rows( $nc_key );
ck(
	'Not continuing with a note: one move to not continuing, the note in the row, the leaving email sent once to the student, and the sentence says who is emailed',
	array( state_of_card( $nc_id ), count( $nc_rows ), $nc_rows[0]['data']['note'] ?? '', count( mails_of( 'enrollment-not-moving-forward' ) ), isset( stored_of( $nc_id )['mailed']['enrollment-not-moving-forward'] ), $nc['text'] ),
	array( WPCPM_Enrollment_States::NOT_MOVING_FORWARD, 1, 'Moved to another city', 1, true, 'The student is recorded as not continuing. The student is emailed.' )
);
list( $nx_key, $nx_id ) = handler_case( 133 );
$GLOBALS['refuse_mail'] = true;
$nx                     = press_move( $nx_key, 'not_continuing' );
$GLOBALS['refuse_mail'] = false;
ck(
	'Not continuing with the mail refused: the move stands, nothing is marked as sent, and the sentence says the email has not gone yet and where it is listed if it does not go',
	array( state_of_card( $nx_id ), isset( stored_of( $nx_id )['mailed']['enrollment-not-moving-forward'] ), $nx['text'] ),
	array( WPCPM_Enrollment_States::NOT_MOVING_FORWARD, false, 'The student is recorded as not continuing. The email has not gone yet. If it does not go, it is listed in Settings, on Site checks.' )
);

list( $do_key, $do_id ) = handler_case( 134 );
$reasons_held           = defined( 'WPCPM_Enrollment_States::DROPPED_OUT_REASONS' ) ? constant( 'WPCPM_Enrollment_States::DROPPED_OUT_REASONS' ) : null;
$GLOBALS['mails']       = array();

if ( is_array( $reasons_held ) && in_array( 'Withdrew', $reasons_held, true ) ) {
	$wrong_reason = press_move( $do_key, 'drop_out', array( 'reason' => 'Moved away', 'note' => 'Moved to another city' ) );
	$dropped      = press_move( $do_key, 'drop_out', array( 'reason' => ' Withdrew ', 'note' => ' Moved to another city ' ) );
	$do_rows      = move_rows( $do_key );
	ck( 'Drop out with a reason that is not one of the list: "Choose a reason." at its field, the typing kept with the decision, no move', array( $wrong_reason['text'], $wrong_reason['kept']['problems'], $wrong_reason['kept']['values']['decision'] ?? '', $wrong_reason['kept']['values']['note'] ?? '' ), array( 'Choose a reason.', array( 'reason' => 'Choose a reason.' ), 'drop_out', 'Moved to another city' ) );
	ck(
		'Drop out with " Withdrew " and a note: one move to dropped out holding the reason Withdrew and the note, the leaving email sent once, and the sentence says so',
		array( state_of_card( $do_id ), count( $do_rows ), $do_rows[0]['data']['reason'] ?? '', $do_rows[0]['data']['note'] ?? '', count( mails_of( 'enrollment-withdrawn' ) ), $dropped['text'] ),
		array( WPCPM_Enrollment_States::DROPPED_OUT, 1, 'Withdrew', 'Moved to another city', 1, 'The student is recorded as dropped out. The student is emailed.' )
	);
} else {
	$dropped = press_move( $do_key, 'drop_out', array( 'reason' => ' Withdrew ', 'note' => 'Moved to another city' ) );
	ck( 'the states class holds no list of reasons to drop out yet (DROPPED_OUT_REASONS is not there)', $reasons_held, null );
	ck(
		'so a Drop out is refused for want of a reason, at the reason field, the typing kept with the decision, and nothing moves, whatever reason was posted',
		array( $dropped['text'], $dropped['kept']['problems'], $dropped['kept']['values']['decision'] ?? '', $dropped['kept']['values']['note'] ?? '', state_of_card( $do_id ), move_rows( $do_key ), $GLOBALS['mails'] ),
		array( 'Choose a reason.', array( 'reason' => 'Choose a reason.' ), 'drop_out', 'Moved to another city', WPCPM_Enrollment_States::ENROLLED, array(), array() )
	);
}

// ---- Graduate: today, a later day, a day before today
list( $gt_key, $gt_id ) = handler_case( 135, array( 'mentor' => $m1 ) );
$GLOBALS['mails']       = array();
$gt                     = press_move( $gt_key, 'graduate', array( 'graduates_on' => ' ' . $today . ' ', 'note' => ' Finished every unit ' ) );
$gt_rows                = move_rows( $gt_key );
ck(
	'Graduate today: one move to graduated holding the note, the certificate email sent once, and the sentence says so, with no certificate code in it',
	array( state_of_card( $gt_id ), count( $gt_rows ), $gt_rows[0]['data']['note'] ?? '', count( mails_of( 'enrollment-certificate' ) ), $gt['text'], $gt['flash']['tone'] ?? '' ),
	array( WPCPM_Enrollment_States::GRADUATED, 1, 'Finished every unit', 1, 'The student is graduated. The certificate email is sent, with their mentor in copy.', 'success' )
);
list( $gx_key, $gx_id ) = handler_case( 136, array( 'mentor' => $m1 ) );
$GLOBALS['refuse_mail'] = true;
$gx                     = press_move( $gx_key, 'graduate', array( 'graduates_on' => $today ) );
$GLOBALS['refuse_mail'] = false;
ck( 'Graduate today with the mail refused: graduated all the same, and the sentence says the email has not gone yet', array( state_of_card( $gx_id ), $gx['text'] ), array( WPCPM_Enrollment_States::GRADUATED, 'The student is graduated. The email has not gone yet. If it does not go, it is listed in Settings, on Site checks.' ) );
list( $gl_key, $gl_id ) = handler_case( 137, array( 'mentor' => $m1 ) );
$GLOBALS['mails']       = array();
$gl                     = press_move( $gl_key, 'graduate', array( 'graduates_on' => $day_ahead, 'note' => 'After the exam' ) );
ck(
	'Graduate on a later day: the day is kept, the state stays enrolled, no email goes now, and the sentence names the day',
	array( stored_of( $gl_id )['graduates_on'], state_of_card( $gl_id ), count( move_rows( $gl_key ) ), $GLOBALS['mails'], $gl['text'] ),
	array( $day_ahead, WPCPM_Enrollment_States::ENROLLED, 0, array(), 'The student graduates on ' . WPCPM_Dates::day( $day_ahead ) . '. On that day they get the certificate email, with their mentor in copy.' )
);
list( $gp_key, $gp_id ) = handler_case( 138 );
$before_gp              = standing();
$gp                     = press_move( $gp_key, 'graduate', array( 'graduates_on' => $day_before, 'note' => 'Typed note' ) );
$gn                     = press_move( $gp_key, 'graduate', array( 'graduates_on' => 'next week', 'note' => 'Typed note' ) );
ck(
	'Graduate on a day before today: "Choose today or a later day." at the date, the typing kept, no move; a day that is no day: "Choose a day."',
	array( $gp['text'], $gp['kept']['problems'], $gp['kept']['values'], $gn['text'], $gn['kept']['problems'], state_of_card( $gp_id ), move_rows( $gp_key ), standing() === $before_gp ),
	array( 'Choose today or a later day.', array( 'graduates_on' => 'Choose today or a later day.' ), array( 'decision' => 'graduate', 'graduates_on' => $day_before, 'note' => 'Typed note' ), 'Choose a day.', array( 'graduates_on' => 'Choose a day.' ), WPCPM_Enrollment_States::ENROLLED, array(), true )
);

// ---- Reopen: the Why, the move back, and the rule seen both ways
list( $ro_key, $ro_id ) = handler_case( 139, array( 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED, 'reason' => 'Withdrew' ) );
$before_ro              = standing();
$no_why                 = press_move( $ro_key, 'reopen', array( 'why' => '  ' ) );
ck( 'Reopen with no Why: "Write why." at its field, the typing kept with the decision, no move', array( $no_why['text'], $no_why['kept']['problems'], $no_why['kept']['values']['decision'] ?? '', state_of_card( $ro_id ), standing() === $before_ro ), array( 'Write why.', array( 'why' => 'Write why.' ), 'reopen', WPCPM_Enrollment_States::DROPPED_OUT, true ) );
$reopened = press_move( $ro_key, 'reopen', array( 'why' => ' Exam re-sit ' ) );
$ro_rows  = move_rows( $ro_key );
ck( 'Reopen with "Exam re-sit": one move back to the state it was closed from, the why in the row\'s note, nobody emailed', array( state_of_card( $ro_id ), count( $ro_rows ), $ro_rows[ count( $ro_rows ) - 1 ]['data']['note'] ?? '', $reopened['text'] ), array( WPCPM_Enrollment_States::ENROLLED, 1, 'Exam re-sit', 'The enrollment is reopened. Nobody was emailed.' ) );
list( $rb_key, $rb_id ) = handler_case( 140, array( 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED, 'reason' => 'Withdrew', 'email' => 'person.both@example.org' ), 122 );
$GLOBALS['wpdb']->take_hook = static function () {
	handler_case( 143, array( 'email' => 'person.both@example.org' ) );
};
$both = press_move( $rb_key, 'reopen', array( 'why' => 'Exam re-sit' ) );
ck(
	'Reopen while the student\'s address holds another current enrollment with no account, the record changing as the move starts: the rule seen both ways, said so; the typing kept; nothing moved',
	array( $both['text'], $both['kept']['values']['why'] ?? '', $both['kept']['values']['decision'] ?? '', state_of_card( $rb_id ), move_rows( $rb_key ) ),
	array( 'Nothing was changed: this student already has another current enrollment, under their account or their email address. Close that one first, or change its track.', 'Exam re-sit', 'reopen', WPCPM_Enrollment_States::DROPPED_OUT, array() )
);
$again_both = press_move( $rb_key, 'reopen', array( 'why' => 'Exam re-sit' ) );
ck( 'and pressed again while that enrollment is current, Reopen is not offered: the not-now sentence', array( $again_both['text'], state_of_card( $rb_id ) ), array( $not_now, WPCPM_Enrollment_States::DROPPED_OUT ) );

// ---- a hand-made move the state does not allow
list( $hp_key, $hp_id ) = handler_case( 144, array( 'state' => WPCPM_Enrollment_States::PAUSED ) );
list( $he_key, $he_id ) = handler_case( 145 );
$before_hand            = standing();
$hand                   = array(
	'graduate on a paused enrollment'  => press_move( $hp_key, 'graduate', array( 'graduates_on' => $today ) ),
	'resume on an enrolled one'        => press_move( $he_key, 'resume' ),
	'reopen on an enrolled one'        => press_move( $he_key, 'reopen', array( 'why' => 'Why' ) ),
	'the welcome through the move'     => press_move( $he_key, 'welcome' ),
	'a decision of nobody\'s'          => press_move( $he_key, 'bogus' ),
	'no decision'                      => press_move( $he_key, '' ),
);
ck(
	'a hand-made decision the state does not allow: the not-now sentence each time, and nothing moved, written, sent or announced',
	array( array_map( static function ( $answer ) { return $answer['text']; }, $hand ), standing() === $before_hand, state_of_card( $hp_id ), state_of_card( $he_id ) ),
	array( array_fill_keys( array_keys( $hand ), $not_now ), true, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::ENROLLED )
);

// ---- a move the history could not record
list( $mv_key, $mv_id )       = handler_case( 146 );
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']   = static function () {
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_STATE;
};
$made                         = press_move( $mv_key, 'pause' );
$GLOBALS['insert_fails_type'] = '';
$GLOBALS['meta_fails_key']    = '';
$GLOBALS['on_audit_insert']   = null;
ck(
	'a move left made with no history row: told as made, never as a refusal, and nothing else is needed',
	array( $made['text'], $made['flash']['tone'] ?? '', state_of_card( $mv_id ) ),
	array( 'The move was made, but the history could not record it. Nothing else is needed.', 'warning', WPCPM_Enrollment_States::PAUSED )
);
list( $wr_key, $wr_id )       = handler_case( 147 );
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$unwritten                    = press_move( $wr_key, 'pause' );
$GLOBALS['insert_fails_type'] = '';
ck( 'a move the history refused and the record put back: "Nothing was changed: the record could not be written. Try again in a while."', array( $unwritten['text'], $unwritten['flash']['tone'] ?? '', state_of_card( $wr_id ) ), array( 'Nothing was changed: the record could not be written. Try again in a while.', 'error', WPCPM_Enrollment_States::ENROLLED ) );

// ---- a record that is gone, the person's lock, a padded key and a nonce of another key
list( $gone_key, $gone_id ) = handler_case( 148 );
$GLOBALS['posts'][ $gone_id ]->post_status = $removed;
$gone                                      = press_move( $gone_key, 'pause' );
$none                                      = press_move( 'enrSITE0000000999', 'pause' );
$sentence_gone                             = 'Nothing was changed: this enrollment is no longer on the site\'s record.';
ck( 'an enrollment removed, and a key no enrollment holds: "no longer on the site\'s record" for both, nothing written', array( $gone['text'], $none['text'] ), array( $sentence_gone, $sentence_gone ) );
list( $lk_key, $lk_id ) = handler_case( 149, array(), 149 );
$lock_token             = WPCPM_Lock::take( 'wpcpm_person_149', 30 );
$locked                 = press_move( $lk_key, 'pause' );
WPCPM_Lock::release( 'wpcpm_person_149', $lock_token );
ck( 'the person\'s lock held: the same sentence the details form says, the enrollment as it was, no row', array( $locked['text'], state_of_card( $lk_id ), move_rows( $lk_key ) ), array( $locked_said, WPCPM_Enrollment_States::ENROLLED, array() ) );
list( $pd_key, $pd_id ) = handler_case( 150 );
list( $nn2_key, $nn2_id ) = handler_case( 151 );
$padded                 = press_move( '  ' . $pd_key . '  ', 'pause' );
$stale                  = press_move( $nn2_key, 'pause', array(), array( 'nonce' => false ) );
$other_nonce            = press_move( $nn2_key, 'pause', array(), array( 'nonce_for' => $pd_key ) );
$no_right               = press_move( $nn2_key, 'pause', array(), array( 'viewer' => 31 ) );
ck(
	'a padded key is taken; a stale nonce and a nonce made for another key are refused, and an account that may not manage is refused with its own sentence, before anything is read',
	array( $padded['text'], state_of_card( $pd_id ), $stale['ended'], $other_nonce['ended'], $no_right['ended'], state_of_card( $nn2_id ) ),
	array( 'The enrollment is paused. Nobody was emailed.', WPCPM_Enrollment_States::PAUSED, 'nonce', 'nonce', 'die:403:You do not have permission to manage the program.', WPCPM_Enrollment_States::ENROLLED )
);

// ---- the welcome press
list( $w_key, $w_id ) = handler_case( 152, array( 'mailed' => array() ) );
$GLOBALS['mails']     = array();
$w1                   = press( 'handle_welcome', $w_key, array() );
$w2                   = press( 'handle_welcome', $w_key, array() );
ck(
	'the welcome press: sent once to the student, marked as sent; pressed again, "Nothing was sent: the welcome email was sent already." and no second email',
	array( $w1['text'], $w1['flash']['tone'] ?? '', $w2['text'], count( mails_of( 'enrollment-welcome-track-a' ) ), mails_of( 'enrollment-welcome-track-a' )[0][0] ?? '', stored_of( $w_id )['mailed']['enrollment-welcome']['by'] ?? '' ),
	array( 'The welcome email is sent.', 'success', 'Nothing was sent: the welcome email was sent already.', 1, 'student152@example.org', 'site' )
);
list( $wp_key, $wp_id )   = handler_case( 153, array( 'state' => WPCPM_Enrollment_States::PAUSED ) );
list( $wt_key, $wt_id )   = handler_case( 154, array( 'track' => 'track-zz', 'status' => '' ) );
list( $wa_key, $wa_id )   = handler_case( 155, array( 'email' => '' ) );
list( $wm_key, $wm_id )   = handler_case( 156 );
$before_w                 = standing();
$w_paused                 = press( 'handle_welcome', $wp_key, array() );
$w_track                  = press( 'handle_welcome', $wt_key, array() );
$w_address                = press( 'handle_welcome', $wa_key, array() );
$GLOBALS['refuse_mail']   = true;
$w_refused                = press( 'handle_welcome', $wm_key, array() );
$GLOBALS['refuse_mail']   = false;
ck(
	'the welcome press on a paused enrollment, a track with no welcome email, a student with no address and a mail the site refuses: each its own sentence, nothing marked as sent',
	array( $w_paused['text'], $w_track['text'], $w_address['text'], $w_refused['text'], stored_of( $wm_id )['mailed'], stored_of( $wt_id )['mailed'] ),
	array( $not_now, 'This enrollment\'s track has no welcome email, so nothing was sent.', 'This student has no email address, so nothing was sent.', 'The email could not be sent just now. Nothing was marked as sent.', array(), array() )
);
$w_stale  = press( 'handle_welcome', $wm_key, array(), array( 'nonce' => false ) );
$w_nobody = press( 'handle_welcome', $wm_key, array(), array( 'viewer' => 31 ) );
ck( 'the welcome press with a stale nonce is refused, and from an account that may not manage with its own sentence, before anything is read or sent', array( $w_stale['ended'], $w_nobody['ended'], stored_of( $wm_id )['mailed'] ), array( 'nonce', 'die:403:You do not have permission to manage the program.', array() ) );
$w_gone = press( 'handle_welcome', 'enrSITE0000000999', array() );
ck( 'the welcome press for a key no enrollment holds: "no longer on the site\'s record"', $w_gone['text'], $sentence_gone );

// ---- what an Enroll leaves, sends and says
/** Whether a mentor's list holds an enrollment, as the mentors' views read it. */
function on_list( $mentor, $key ) {
	foreach ( WPCPM_People_Views::mentees_for( $mentor ) as $row ) {
		if ( ( $row['record_id'] ?? '' ) === $key ) {
			return true;
		}
	}

	return false;
}

/** The mails of one id, as the pair of what each was sent to and what it said. */
function welcome_mails( $id ) {
	return array_map(
		static function ( $mail ) {
			return array( $mail[0], false !== strpos( (string) $mail['body'], 'Track A' ), false !== strpos( (string) $mail['body'], 'Track B' ) );
		},
		mails_of( $id )
	);
}

// A student who chose the track and holds no status yet: the Enroll writes it, so the mentor's list holds the student and the mentor is told, once.
foreach ( array_keys( $GLOBALS['opts'] ) as $owed_name ) {
	if ( 0 === strpos( (string) $owed_name, WPCPM_Mentor_Assigned::OWED_PREFIX ) ) {
		unset( $GLOBALS['opts'][ $owed_name ] );
	}
}

list( $ts_key, $ts_id ) = handler_case( 170, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'status' => '', 'start' => '2026-12-29' ) );
$GLOBALS['mails']       = array();
$ts                     = press_move( $ts_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
WPCPM_Mentor_Assigned::tell_owed();
WPCPM_Mentor_Assigned::tell_owed();
ck(
	'Enroll on the track the student already holds, with no status stored: the status is written, the student is on the mentor\'s list, and the mentor is emailed once',
	array( stored_of( $ts_id )['status'], stored_of( $ts_id )['track'], on_list( $m2, $ts_key ), count( mails_of( WPCPM_Mentor_Assigned::CONTEXT ) ), mails_of( WPCPM_Mentor_Assigned::CONTEXT )[0][0] ?? '', isset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OWED_PREFIX . $ts_key ] ) ),
	array( 'Track A Status', 'track-a', true, 1, 'mentor.two@example.org', false )
);

// A registration that already holds a mentor: the move sends nothing, and the welcome that goes is the saved track's, once.
list( $hm_key, $hm_id ) = handler_case( 171, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'mentor' => $m1, 'start' => '' ) );
$GLOBALS['mails']       = array();
$hm                     = press_move( $hm_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
ck(
	'Enroll of a registration that already holds a mentor, on another track: only the new track\'s welcome goes, once, to the student, and the old track\'s never does',
	array( array_column( $GLOBALS['mails'], 'context' ), welcome_mails( 'enrollment-welcome-track-a' ), welcome_mails( 'enrollment-welcome-track-b' ), stored_of( $hm_id )['track'], stored_of( $hm_id )['mentor'], $hm['text'] ),
	array( array( 'enrollment-welcome-track-a' ), array( array( 'student171@example.org', true, false ) ), array(), 'track-a', $m2, 'The student is enrolled. The track\'s welcome email is sent. The mentor is emailed within a day.' )
);
list( $hn_key, $hn_id ) = handler_case( 172, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'status' => 'Track A Status', 'mentor' => $m1, 'start' => '' ) );
$GLOBALS['mails']       = array();
$hn                     = press_move( $hn_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-12-29' ) );
ck(
	'Enroll of a registration that holds a mentor, the mentor cleared and the box left unticked: no welcome at all, and the sentence says it goes when a mentor is set',
	array( $GLOBALS['mails'], stored_of( $hn_id )['mentor'], stored_of( $hn_id )['state'], $hn['text'] ),
	array( array(), '', WPCPM_Enrollment_States::ENROLLED, 'The student is enrolled. The welcome email goes when a mentor is set.' )
);
list( $hk_key, $hk_id ) = handler_case( 173, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'mentor' => $m1, 'start' => '' ) );
$GLOBALS['mails']       = array();
$hk                     = press_move( $hk_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m1, 'start' => '2026-12-29' ) );
ck(
	'Enroll with the mentor the record already holds: the welcome is the saved track\'s and goes once, and the sentence does not say the mentor was emailed',
	array( welcome_mails( 'enrollment-welcome-track-a' ), count( mails_of( 'enrollment-welcome-track-b' ) ), $hk['text'] ),
	array( array( array( 'student173@example.org', true, false ) ), 0, 'The student is enrolled. The track\'s welcome email is sent.' )
);

// A listener that throws at the move: the welcome is not held for the next move.
list( $th_key, $th_id ) = handler_case( 174, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'status' => 'Track A Status', 'mentor' => $m1, 'start' => '' ) );
$GLOBALS['throw_at_moved'] = true;
$thrown                    = false;

try {
	press_move( $th_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m1, 'start' => '2026-12-29' ) );
} catch ( RuntimeException $failure ) {
	$thrown = true;
}

list( $tr_key, $tr_id ) = handler_case( 175, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'mentor' => $m1, 'mailed' => array() ) );
$GLOBALS['mails']       = array();
press_move( $tr_key, 'resume' );
ck( 'a move that throws while the welcome is held lets it go: the next move to Enrolled sends its welcome', array( $thrown, count( mails_of( 'enrollment-welcome-track-a' ) ) ), array( true, 1 ) );

// The press made twice after a refusal that kept typing: the second drops what the first kept.
list( $kp_key, $kp_id ) = handler_case( 176, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$refused_first          = press_move( $kp_key, 'enroll', array( 'track' => 'track-zz', 'mentor' => '', 'start' => $day_ahead ) );
$then_pause             = press_move( $kp_key, 'not_continuing', array( 'note' => 'Changed my mind' ), array( 'viewer' => $refused_first['uid'] ) );
ck( 'a refused press keeps its typing for the Administrator; the next press of the card by the same Administrator drops it, whatever it does', array( $refused_first['kept']['values']['track'] ?? '', $then_pause['uid'] === $refused_first['uid'], $then_pause['kept']['values'] ), array( 'track-zz', true, array() ) );

// ---- who a leaving email and a certificate email went to, said as they went
$GLOBALS['opts']['wpcpm_institutions_index']['rows']['recSCH00000000003'] = array( 'name' => 'School C', 'contact_email' => 'contact@school-c.example' );
$tutor_a = array( 'name' => 'Tutor A', 'email' => 'tutor@example.edu', 'official' => array() );
$leaving = array(
	'nobody else'  => array( 177, $school, array(), 'The student is emailed.' ),
	'the school'   => array( 178, 'recSCH00000000003', array(), 'The student and their institution\'s contacts are emailed.' ),
	'the tutor'    => array( 179, $school, $tutor_a, 'The student and their tutor are emailed.' ),
	'both'         => array( 180, 'recSCH00000000003', $tutor_a, 'The student, their institution\'s contacts and their tutor are emailed.' ),
);
$leaving_found = array();
$leaving_want  = array();

foreach ( $leaving as $name => $case ) {
	list( $lv_key, $lv_id ) = handler_case( $case[0], array( 'institution' => $case[1], 'tutor' => $case[2] ) );
	$GLOBALS['mails']       = array();
	$left                   = press_move( $lv_key, 'not_continuing', array( 'note' => '' ) );
	$headers                = json_encode( $GLOBALS['mails'][0]['headers'] ?? '' );

	$leaving_found[ $name ] = array( $left['text'], count( $GLOBALS['mails'] ), false !== strpos( $headers, 'contact@school-c.example' ), false !== strpos( $headers, 'tutor@example.edu' ) );
	$leaving_want[ $name ]  = array( 'The student is recorded as not continuing. ' . $case[3], 1, 'recSCH00000000003' === $case[1], array() !== $case[2] );
}

ck( 'Not continuing: the sentence names the school\'s contacts and the tutor only when the email was copied to them, and the one email says the same', $leaving_found, $leaving_want );
list( $gm_key, $gm_id ) = handler_case( 181, array( 'mentor' => '' ) );
$GLOBALS['mails']       = array();
$gm                     = press_move( $gm_key, 'graduate', array( 'graduates_on' => $today ) );
$gm_headers             = json_encode( $GLOBALS['mails'][0]['headers'] ?? '' );
list( $gn_key, $gn_id ) = handler_case( 182, array( 'mentor' => '' ) );
$gn_later               = press_move( $gn_key, 'graduate', array( 'graduates_on' => $day_ahead ) );
list( $gy_key, $gy_id ) = handler_case( 183, array( 'mentor' => $m1 ) );
$GLOBALS['mails']       = array();
$gy                     = press_move( $gy_key, 'graduate', array( 'graduates_on' => $today ) );
ck(
	'Graduate with no mentor: the sentence does not put a mentor in copy, today or on a later day, and the email has no copy; with a mentor it does, and the email is copied to the mentor',
	array( $gm['text'], false !== strpos( $gm_headers, 'Cc' ), $gn_later['text'], $gy['text'], false !== strpos( json_encode( $GLOBALS['mails'][0]['headers'] ?? '' ), 'mntsite0000000001@example.org' ) ),
	array( 'The student is graduated. The certificate email is sent.', false, 'The student graduates on ' . WPCPM_Dates::day( $day_ahead ) . '. On that day they get the certificate email.', 'The student is graduated. The certificate email is sent, with their mentor in copy.', true )
);

// ---- a certificate email already sent before a Reopen is not sent again, and is not said to be
$GLOBALS['mails'] = array();
$gr_back          = press_move( $gy_key, 'reopen', array( 'why' => 'Graduated on the wrong day' ) );
$gr_plan          = press_move( $gy_key, 'graduate', array( 'graduates_on' => $day_ahead ) );
$gr_ahead         = kv( draw( $gy_key, 7, true ), 'Graduation date' );
$gr_again         = press_move( $gy_key, 'graduate', array( 'graduates_on' => $today ) );
ck(
	'graduated, reopened, graduated again: no second certificate email, and the sentence says it went before',
	array( $gr_back['flash']['tone'] ?? '', $gr_again['text'], count( mails_of( 'enrollment-certificate' ) ) ),
	array( 'success', 'The student is graduated. On record, this student already got the certificate email, so it is not sent again.', 0 )
);
ck( 'reopened with a later day chosen: the card shows the new day, not the old graduation', array( $gr_plan['flash']['tone'] ?? '', $gr_ahead ), array( 'success', 'Graduates on ' . WPCPM_Dates::day( $day_ahead ) ) );
list( $gp_key, $gp_id ) = handler_case( 299, array( 'mentor' => $m1, 'graduates_on' => $day_ahead ) );
press_move( $gp_key, 'drop_out', array( 'reason' => 'Withdrew' ) );
ck( 'a planned day is not shown once the student has left', array( state_of_card( $gp_id ), kv( draw( $gp_key, 7, true ), 'Graduation date' ) ), array( WPCPM_Enrollment_States::DROPPED_OUT, kv( draw( $e3, 7, true ), 'Graduation date' ) ) );

// The warning tone of an email that has not gone.
ck( 'an email that has not gone is told in the warning tone, for a leaving notice and for a certificate', array( $nx['flash']['tone'] ?? '', $gx['flash']['tone'] ?? '' ), array( 'warning', 'warning' ) );

// ---- a move whose history row was refused, with the move made
list( $mw_key, $mw_id )        = handler_case( 184, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['mails']              = array();
$GLOBALS['insert_fails_once']  = 'wpcpm_audit_entry';
$GLOBALS['on_audit_insert']    = static function () {
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_STATE;
};
$mw                            = press_move( $mw_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29', 'welcome' => '1' ) );
$GLOBALS['insert_fails_once']  = '';
$GLOBALS['meta_fails_key']     = '';
$GLOBALS['on_audit_insert']    = null;
ck(
	'Enroll whose move was made and whose history row was refused: counted as made, so the track, the start and the mentor are saved, the welcome goes, and the sentence says the history could not record the move',
	array( stored_of( $mw_id )['state'], stored_of( $mw_id )['track'], stored_of( $mw_id )['mentor'], stored_of( $mw_id )['start'], count( mails_of( 'enrollment-welcome-track-a' ) ), $mw['text'], $mw['flash']['tone'] ?? '' ),
	array( WPCPM_Enrollment_States::ENROLLED, 'track-a', $m2, '2026-12-29', 1, 'The student is enrolled. The track\'s welcome email is sent. The mentor is emailed within a day. The history could not record the move.', 'warning' )
);

// ---- a change refused after the move: what was saved, and what was not
list( $pa_key, $pa_id )  = handler_case( 185, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_START;
$pa                        = press_move( $pa_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead ) );
$GLOBALS['meta_fails_key'] = '';
ck(
	'a change that saved some details and refused the rest: the sentence says which were saved and which were not, and does not say that nothing was changed',
	array( $pa['text'], stored_of( $pa_id )['state'], stored_of( $pa_id )['track'], stored_of( $pa_id )['start'] ),
	array( 'The student is enrolled, but only some details were saved. Saved: the track. Not saved: the start date. Read the card again before you change more.', WPCPM_Enrollment_States::ENROLLED, 'track-a', '' )
);

// ---- a day more than a year ahead
list( $fa_key, $fa_id ) = handler_case( 186 );
$before_fa              = standing();
$far                    = press_move( $fa_key, 'graduate', array( 'graduates_on' => gmdate( 'Y-m-d', time() + 400 * DAY_IN_SECONDS ), 'note' => 'Typed note' ) );
ck(
	'Graduate on a day more than a year ahead: "Choose a day within a year from today." at the date, the typing kept, nothing written',
	array( $far['text'], $far['kept']['problems'], $far['kept']['values']['note'] ?? '', standing() === $before_fa, state_of_card( $fa_id ) ),
	array( 'Choose a day within a year from today.', array( 'graduates_on' => 'Choose a day within a year from today.' ), 'Typed note', true, WPCPM_Enrollment_States::ENROLLED )
);

// ---- a card drawn before the enrollment changed
list( $sg_key, $sg_id ) = handler_case( 187, array( 'state' => WPCPM_Enrollment_States::PENDING, 'mentor' => $m1 ) );
$GLOBALS['mails']       = array();
$changed_said           = 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.';
press_move( $sg_key, 'back', array( 'from' => 'pending' ) );
$before_sg              = standing();
$stale_graduate         = press_move( $sg_key, 'graduate', array( 'graduates_on' => $today, 'note' => 'Typed note', 'from' => 'pending' ) );
ck(
	'a stale press of Graduate (the card was drawn at Pending graduation, the student is back on the track): the store\'s sentence, nothing graduated or sent, nothing kept',
	array( $stale_graduate['text'], $stale_graduate['flash']['tone'] ?? '', state_of_card( $sg_id ), count( mails_of( 'enrollment-certificate' ) ), $stale_graduate['kept']['values'], standing() === $before_sg ),
	array( $changed_said, 'error', WPCPM_Enrollment_States::ENROLLED, 0, array(), true )
);
list( $sb_key, $sb_id ) = handler_case( 188, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['mails']       = array();
press_move( $sb_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1', 'from' => 'registered' ) );
$stale_leaving          = press_move( $sb_key, 'not_continuing', array( 'note' => 'Typed note', 'from' => 'registered' ) );
ck(
	'a stale press of Not continuing (the card was drawn at Waiting for a decision, the student was enrolled since): the store\'s sentence, nobody emailed, the enrollment still enrolled, nothing kept',
	array( $stale_leaving['text'], $stale_leaving['flash']['tone'] ?? '', state_of_card( $sb_id ), count( mails_of( 'enrollment-not-moving-forward' ) ), $stale_leaving['kept']['values'] ),
	array( $changed_said, 'error', WPCPM_Enrollment_States::ENROLLED, 0, array() )
);
list( $sp2_key, $sp2_id ) = handler_case( 189 );
$fresh_pause              = press_move( $sp2_key, 'pause', array( 'from' => 'enrolled' ) );
list( $sg2_key, $sg2_id ) = handler_case( 190, array( 'mentor' => $m1 ) );
$fresh_graduate           = press_move( $sg2_key, 'graduate', array( 'graduates_on' => $today, 'from' => 'enrolled' ) );
ck( 'a press made on the state the card was drawn at is taken: Pause and Graduate', array( $fresh_pause['text'], state_of_card( $sp2_id ), state_of_card( $sg2_id ) ), array( 'The enrollment is paused. Nobody was emailed.', WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::GRADUATED ) );

// The enrollment changing between the card being read and the move taking its lock: Enroll, too, says the card changed.
list( $rc_key, $rc_id )     = handler_case( 202, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['mails']           = array();
$GLOBALS['wpdb']->take_hook = static function () use ( $rc_id ) {
	update_post_meta( $rc_id, WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::SPAM );
};
$race_enroll                = press_move( $rc_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1', 'from' => 'registered' ) );
$GLOBALS['wpdb']->take_hook = null;
ck(
	'an Enroll whose enrollment changed as the move took its lock: the store\'s sentence, nothing saved or sent, the typing not kept',
	array( $race_enroll['text'], $race_enroll['flash']['tone'] ?? '', stored_of( $rc_id )['track'], $GLOBALS['mails'], $race_enroll['kept']['values'] ),
	array( $changed_said, 'error', 'track-b', array(), array() )
);

/** Let go the mentor emails the earlier checks left owed, so a check counts only its own. */
function clear_owed_pairs() {
	foreach ( array_keys( $GLOBALS['opts'] ) as $owed_name ) {
		if ( 0 === strpos( (string) $owed_name, WPCPM_Mentor_Assigned::OWED_PREFIX ) ) {
			unset( $GLOBALS['opts'][ $owed_name ] );
		}
	}
}

// ---- what a press will send, said before it is made
$sent_stamp   = array( WPCPM_Enrollment_Emails::WELCOME => array( 'at' => time(), 'by' => 'site', 'id' => 'enrollment-welcome-track-a', 'owed' => false ) );
$ask_cases    = array(
	'resume'  => array( 'Resume', array( 'state' => WPCPM_Enrollment_States::PAUSED ), 'Resume this enrollment? The track\'s welcome email is sent.', 'Resume this enrollment? Nobody is emailed.' ),
	'back'    => array( 'Back to the track', array( 'state' => WPCPM_Enrollment_States::PENDING ), 'Send this student back to their track? The track\'s welcome email is sent.', 'Send this student back to their track? Nobody is emailed.' ),
);
$ask_found    = array();
$ask_want     = array();
$say_found    = array();
$say_want     = array();
$ask_n        = 700;

foreach ( $ask_cases as $name => $case ) {
	foreach ( array( 'due' => array( 'mentor' => $m1, 'mailed' => array() ), 'no mentor' => array( 'mentor' => '', 'mailed' => array() ), 'welcome held' => array( 'mentor' => $m1, 'mailed' => $sent_stamp ), 'track off the site' => array( 'mentor' => $m1, 'mailed' => array(), 'track' => 'track-taken-off' ), 'no track' => array( 'mentor' => $m1, 'mailed' => array(), 'track' => '' ), 'no address' => array( 'mentor' => $m1, 'mailed' => array(), 'email' => '' ) ) as $when => $record ) {
		list( $aq_key )              = handler_case( $ask_n++, array_merge( $case[1], $record ) );
		$ask_row                     = array_values( array_filter( decide_buttons( decide_of( draw( $aq_key, 7, true ) ) ), static function ( $button ) use ( $case ) { return $button[0] === $case[0]; } ) );
		$ask_found[ $name . ', ' . $when ] = $ask_row[0][3] ?? '';
		$ask_want[ $name . ', ' . $when ]  = 'due' === $when ? $case[2] : $case[3];
		// The line over the row and the page for several students say the same as the question.
		$say_found[ $name . ', ' . $when ] = array( false !== strpos( implode( ' ', $over_row( draw( $aq_key, 7, true ) ) ), 'welcome email' ), WPCPM_Enrollment_Card::email_words( $name, WPCPM_People::enrollment( $aq_key ) ) );
		$say_want[ $name . ', ' . $when ]  = 'due' === $when ? array( true, 'The student gets the track\'s welcome email.' ) : array( false, 'Nobody is emailed.' );
	}
}

ck( 'Resume and Back to the track ask what the press will send: the track\'s welcome email when a mentor is held, no welcome is stamped, the track is on the site and the student has an address, else that nobody is emailed', $ask_found, $ask_want );
ck( 'and the line over the row, and the page for several students, say the same', $say_found, $say_want );

$reopen_found = array();
$reopen_want  = array();
$welcomed_hint = 'The track\'s welcome email is sent. The student\'s access comes back at once. The reason is kept in the history.';
$silent_hint   = 'Nobody is emailed. The student\'s access comes back at once. The reason is kept in the history.';

foreach ( array(
	'due'                 => array( array( 'mentor' => $m1, 'mailed' => array() ), $welcomed_hint ),
	'no mentor'           => array( array( 'mentor' => '', 'mailed' => array() ), $silent_hint ),
	'welcome held'        => array( array( 'mentor' => $m1, 'mailed' => $sent_stamp ), $silent_hint ),
	'closed while paused' => array( array( 'mentor' => $m1, 'mailed' => array(), 'closed_from' => WPCPM_Enrollment_States::PAUSED ), $silent_hint ),
	'track off the site'  => array( array( 'mentor' => $m1, 'mailed' => array(), 'track' => 'track-taken-off' ), $silent_hint ),
	'no address'          => array( array( 'mentor' => $m1, 'mailed' => array(), 'email' => '' ), $silent_hint ),
) as $when => $case ) {
	list( $rq_key )          = handler_case( $ask_n++, array_merge( array( 'state' => WPCPM_Enrollment_States::NOT_MOVING_FORWARD, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED ), $case[0] ) );
	$rq_panels               = decide_panels( decide_of( draw( $rq_key, 7, true ) ) );
	$reopen_found[ $when ]   = isset( $rq_panels['reopen'] ) ? panel_words( $rq_panels['reopen']['body'] )[0][2] : '';
	$reopen_want[ $when ]    = $case[1];
}

ck( 'the Reopen hint says the track\'s welcome email is sent only when the enrollment lands on Enrolled with a mentor held and no welcome stamped, its track is on the site and the student has an address', $reopen_found, $reopen_want );

list( $wg_key )  = handler_case( $ask_n++, array( 'mentor' => $m1 ) );
list( $wt_key )  = handler_case( $ask_n++, array( 'mentor' => $m1, 'track' => 'track-taken-off' ) );
list( $wa_key )  = handler_case( $ask_n++, array( 'mentor' => $m1, 'email' => '' ) );
ck( 'on the page for several students, Send the welcome email names nobody whose track is off the site or who has no address', array_map( static function ( $key ) { return WPCPM_Enrollment_Card::email_words( 'welcome', WPCPM_People::enrollment( $key ) ); }, array( $wg_key, $wt_key, $wa_key ) ), array( 'The student gets the track\'s welcome email.', 'Nobody is emailed.', 'Nobody is emailed.' ) );

$hint_found = array();
$hint_want  = array();

foreach ( array(
	'nobody else' => array( $school, array(), 'The student is emailed.' ),
	'the school'  => array( 'recSCH00000000003', array(), 'The student and their institution\'s contacts are emailed.' ),
	'the tutor'   => array( $school, $tutor_a, 'The student and their tutor are emailed.' ),
	'both'        => array( 'recSCH00000000003', $tutor_a, 'The student, their institution\'s contacts and their tutor are emailed.' ),
) as $who => $case ) {
	list( $hn_key )           = handler_case( $ask_n++, array( 'institution' => $case[0], 'tutor' => $case[1] ) );
	$hn_panels                = decide_panels( decide_of( draw( $hn_key, 7, true ) ) );
	$hint_found[ $who ]       = array( panel_words( $hn_panels['drop_out']['body'] )[1][2], panel_words( $hn_panels['not_continuing']['body'] )[0][2] );
	$hint_want[ $who ]        = array( $case[2] . ' The note stays here and is sent to nobody.', $case[2] . ' The note is sent to nobody.' );
}

ck( 'the hints of Drop out and Not continuing name the school\'s contacts and the tutor only when the email copies them', $hint_found, $hint_want );

$grad_found = array();

foreach ( array( 'with a mentor' => $m1, 'with none' => '' ) as $who => $mentor ) {
	list( $gh_key )      = handler_case( $ask_n++, array( 'mentor' => $mentor ) );
	$gh_panels           = decide_panels( decide_of( draw( $gh_key, 7, true ) ) );
	$grad_found[ $who ]  = panel_words( $gh_panels['graduate']['body'] )[0][2];
}

ck(
	'the Graduate hint puts the mentor in copy only when the certificate email copies one',
	$grad_found,
	array(
		'with a mentor' => 'Today or a later day. On that day the student gets the certificate email, with their mentor in copy.',
		'with none'     => 'Today or a later day. On that day the student gets the certificate email.',
	)
);
list( $gs_key, $gs_id ) = handler_case( $ask_n++, array( 'mentor' => $m1 ) );
$GLOBALS['pmeta'][ $gs_id ][ WPCPM_Enrollments::FIELDS['mailed'] ] = array( array( WPCPM_Enrollment_Emails::CERTIFICATE => array( 'by' => 'site', 'at' => time() - DAY_IN_SECONDS ) ) );
list( $gb_key, $gb_id ) = handler_case( $ask_n++, array( 'mentor' => $m1 ) );
$GLOBALS['pmeta'][ $gb_id ][ WPCPM_Enrollments::FIELDS['mailed'] ] = array( array( WPCPM_Enrollment_Emails::CERTIFICATE => array( 'by' => 'before', 'at' => time() - DAY_IN_SECONDS ) ) );
ck( 'nor one the record was marked for at the move, whom the site itself never sent it: it says what is on record', array( panel_words( decide_panels( decide_of( draw( $gb_key, 7, true ) ) )['graduate']['body'] )[0][2], WPCPM_Enrollment_Card::email_words( 'graduate', WPCPM_People::enrollment( $gb_key ) ) ), array( 'Today or a later day. On record, this student already got the certificate email, so it is not sent again.', 'On record, this student already got the certificate email, so it is not sent again.' ) );
ck( 'a student who got the certificate email before is not said to get it again', panel_words( decide_panels( decide_of( draw( $gs_key, 7, true ) ) )['graduate']['body'] )[0][2], 'Today or a later day. On record, this student already got the certificate email, so it is not sent again.' );

// Enroll says that a student with no account gets a link to set a password too, while the site sends invitations.
$link_said = array();
foreach ( array( 'no account' => array( 0, true ), 'an account' => array( 361, true ), 'invitations off' => array( 0, false ) ) as $who => $case ) {
	$GLOBALS['settings']['send_welcome_email'] = $case[1];
	list( $link_key )   = handler_case( $ask_n++, array( 'state' => WPCPM_Enrollment_States::REGISTERED ), $case[0] );
	$link_said[ $who ] = false !== strpos( decide_panels( decide_of( draw( $link_key, 7, true ) ) )['enroll']['body'], 'unless you tick the box. Either way they get a link to set a password.</span>' );
}
unset( $GLOBALS['settings']['send_welcome_email'] );
ck( 'the Enroll panel says when the student also gets a link to set a password', $link_said, array( 'no account' => true, 'an account' => false, 'invitations off' => false ) );

// ---- Enroll: the sentences of a change that was refused in whole or in part
$enroll_wait = array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' );

// Only the mentor changes, its write stays and its history row is refused with nothing put back: every detail was saved.
clear_owed_pairs();
list( $ph_key, $ph_id )     = handler_case( 740, array_merge( $enroll_wait, array( 'track' => 'track-a', 'status' => 'Track A Status', 'start' => '2026-12-29' ) ) );
$GLOBALS['mails']           = array();
$GLOBALS['on_audit_insert'] = static function () {
	$GLOBALS['on_audit_insert'] = static function () {
		$GLOBALS['insert_fails_once'] = 'wpcpm_audit_entry';
		$GLOBALS['meta_fails_key']    = WPCPM_Enrollments::META_MENTOR;
	};
};
$ph                           = press_move( $ph_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
$GLOBALS['insert_fails_once'] = '';
$GLOBALS['meta_fails_key']    = '';
$GLOBALS['on_audit_insert']   = null;
ck(
	'a change whose every detail was written and whose history row was refused: the sentence says every detail was saved, with no empty "Not saved" list',
	array( $ph['text'], $ph['flash']['tone'] ?? '', stored_of( $ph_id )['mentor'], count( mails_of( 'enrollment-welcome-track-a' ) ) ),
	array( 'The student is enrolled and every detail was saved, but the history could not record the change.', 'error', $m2, 1 )
);

// The track written and its status refused: the track is not said to be saved.
clear_owed_pairs();
list( $ts_key, $ts_id )    = handler_case( 741, $enroll_wait );
$GLOBALS['mails']          = array();
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_STATUS;
$ts_said                   = press_move( $ts_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
$GLOBALS['meta_fails_key'] = '';
ck(
	'a track written with its status refused: the track is not said to be saved',
	array( stored_of( $ts_id )['track'], stored_of( $ts_id )['status'], false === strpos( $ts_said['text'], 'Saved: the track' ), 0 === strpos( $ts_said['text'], 'The student is enrolled, but the track, the start date and the mentor were not saved.' ) ),
	array( 'track-a', 'Track B Status', true, true )
);

// A refused change with a welcome due says it was not sent; with none due, or one that went, it does not.
$not_sent = 'The welcome email was not sent; send it from this card.';
clear_owed_pairs();
list( $nf_key, $nf_id )    = handler_case( 742, array_merge( $enroll_wait, array( 'mentor' => $m1 ) ) );
$GLOBALS['mails']          = array();
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_TRACK;
$nf                        = press_move( $nf_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
$GLOBALS['meta_fails_key'] = '';
list( $nb_key, $nb_id )    = handler_case( 743, $enroll_wait );
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_TRACK;
$nb                        = press_move( $nb_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-12-29', 'welcome' => '1' ) );
list( $nn_key, $nn_id )    = handler_case( 744, $enroll_wait );
$nn                        = press_move( $nn_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-12-29' ) );
$GLOBALS['meta_fails_key'] = '';
list( $nw_key, $nw_id )    = handler_case( 745, $enroll_wait );
$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_START;
$nw                        = press_move( $nw_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29' ) );
$GLOBALS['meta_fails_key'] = '';
ck(
	'a refused change says the welcome email was not sent when one was due (a mentor held and given, or the box ticked), and not when none was due or it went through the mentor\'s own change',
	array(
		substr( $nf['text'], - strlen( $not_sent ) ),
		substr( $nb['text'], - strlen( $not_sent ) ),
		false === strpos( $nn['text'], $not_sent ),
		false === strpos( $nw['text'], $not_sent ),
		count( mails_of( 'enrollment-welcome-track-a' ) ),
		stored_of( $nf_id )['state'],
		stored_of( $nf_id )['track'],
	),
	array( $not_sent, $not_sent, true, true, 1, WPCPM_Enrollment_States::ENROLLED, 'track-b' )
);

// An Enroll whose move is put back: still registered, nothing patched or sent, the typing kept.
clear_owed_pairs();
list( $pb_key, $pb_id )       = handler_case( 746, array_merge( $enroll_wait, array( 'mentor' => $m1 ) ) );
$GLOBALS['mails']             = array();
$before_pb                    = standing();
$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
$pb                           = press_move( $pb_key, 'enroll', array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29', 'welcome' => '1' ) );
$GLOBALS['insert_fails_type'] = '';
ck(
	'an Enroll whose move was put back: the enrollment stays registered, nothing is patched or sent, the typing is kept and the sentence says nothing was changed',
	array( stored_of( $pb_id )['state'], stored_of( $pb_id )['track'], stored_of( $pb_id )['mentor'], stored_of( $pb_id )['start'], $GLOBALS['mails'], $pb['kept']['values']['track'] ?? '', $pb['kept']['values']['mentor'] ?? '', $pb['text'], $pb['flash']['tone'] ?? '' ),
	array( WPCPM_Enrollment_States::REGISTERED, 'track-b', $m1, '', array(), 'track-a', $m2, 'Nothing was changed: the record could not be written. Try again in a while.', 'error' )
);

// An Enroll for a student with no address.
clear_owed_pairs();
list( $na_key, $na_id ) = handler_case( 747, array_merge( $enroll_wait, array( 'email' => '' ) ) );
$GLOBALS['mails']       = array();
$na                     = press_move( $na_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-12-29', 'welcome' => '1' ) );
ck(
	'an Enroll with the box ticked for a student with no address: enrolled, nothing sent, and the sentence says the student has no address',
	array( $na['text'], $na['flash']['tone'] ?? '', stored_of( $na_id )['state'], $GLOBALS['mails'] ),
	array( 'The student is enrolled. This student has no email address, so nothing was sent.', 'warning', WPCPM_Enrollment_States::ENROLLED, array() )
);

// ---- a press that names no state is refused, as a stale one is
$nofrom_cases = array(
	'enroll'         => array( 748, $enroll_wait, array( 'track' => 'track-a', 'mentor' => $m2, 'start' => '2026-12-29', 'welcome' => '1' ) ),
	'graduate'       => array( 749, array( 'mentor' => $m1 ), array( 'graduates_on' => $today, 'note' => 'Typed note' ) ),
	'not_continuing' => array( 750, array( 'mentor' => $m1 ), array( 'note' => 'Typed note' ) ),
	'drop_out'       => array( 751, array(), array( 'reason' => 'Withdrew', 'note' => 'Typed note' ) ),
	'pause'          => array( 752, array(), array() ),
	'resume'         => array( 753, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'mentor' => $m1 ), array() ),
);
$nofrom_found = array();
$nofrom_want  = array();

foreach ( $nofrom_cases as $decision => $case ) {
	clear_owed_pairs();
	list( $nf2_key, $nf2_id ) = handler_case( $case[0], $case[1] );
	$GLOBALS['mails']         = array();
	$before_nf                = standing();
	$state_nf                 = state_of_card( $nf2_id );
	$posted_nf                = press_move( $nf2_key, $decision, $case[2], array( 'no_from' => true ) );

	$nofrom_found[ $decision ] = array( $posted_nf['text'], $posted_nf['flash']['tone'] ?? '', state_of_card( $nf2_id ) === $state_nf, standing() === $before_nf, $posted_nf['kept']['values'] );
	$nofrom_want[ $decision ]  = array( $changed_said, 'error', true, true, array() );
}

ck( 'a move or Graduate posted with no state is refused with the store\'s sentence: nothing is sent, written or kept', $nofrom_found, $nofrom_want );

// ---- a move back to Enrolled that sends the welcome
$back_cases = array(
	'resume' => array( 191, array( 'state' => WPCPM_Enrollment_States::PAUSED ), array(), 'The enrollment is resumed. The track\'s welcome email is sent.' ),
	'back'   => array( 192, array( 'state' => WPCPM_Enrollment_States::PENDING ), array(), 'The student is back on their track. The track\'s welcome email is sent.' ),
	'reopen' => array( 193, array( 'state' => WPCPM_Enrollment_States::NOT_MOVING_FORWARD, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED ), array( 'why' => 'Exam re-sit' ), 'The enrollment is reopened. The track\'s welcome email is sent.' ),
);
$back_found = array();
$back_want  = array();

foreach ( $back_cases as $decision => $case ) {
	list( $bk_key, $bk_id ) = handler_case( $case[0], array_merge( $case[1], array( 'mentor' => $m1, 'mailed' => array() ) ) );
	$GLOBALS['mails']       = array();
	$said                   = press_move( $bk_key, $decision, $case[2] );

	$back_found[ $decision ] = array( $said['text'], count( mails_of( 'enrollment-welcome-track-a' ) ) );
	$back_want[ $decision ]  = array( $case[3], 1 );
}

ck( 'Resume, Back to the track and Reopen of an enrollment whose mentor is set and whose welcome has not gone: the move sends it, and the sentence says so instead of "Nobody was emailed."', $back_found, $back_want );
$sent_stamp = array( WPCPM_Enrollment_Emails::WELCOME => array( 'at' => time(), 'by' => 'site', 'id' => 'enrollment-welcome-track-a', 'owed' => false ) );
list( $rs_key, $rs_id ) = handler_case( 194, array( 'state' => WPCPM_Enrollment_States::PAUSED, 'mentor' => $m1, 'mailed' => $sent_stamp ) );
$GLOBALS['mails']       = array();
$resumed                = press_move( $rs_key, 'resume' );
ck( 'Resume of an enrollment whose welcome went already: "Nobody was emailed." and nobody was', array( $resumed['text'], $GLOBALS['mails'] ), array( 'The enrollment is resumed. Nobody was emailed.', array() ) );

// ---- back on the program with no track: the sentence says where to choose one
$bare_found = array();

foreach ( array( 'resume' => array( 696, array( 'state' => WPCPM_Enrollment_States::PAUSED ), array() ), 'reopen' => array( 697, array( 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED ), array( 'why' => 'Back after a break' ) ) ) as $decision => $case ) {
	list( $br_key, $br_id )  = handler_case( $case[0], array_merge( $case[1], array( 'track' => '', 'status' => 'Paused', 'mentor' => $m1, 'mailed' => $sent_stamp ) ) );
	$said                    = press_move( $br_key, $decision, $case[2] );
	$bare_found[ $decision ] = array( $said['flash']['tone'] ?? '', $said['text'], state_of_card( $br_id ) );
}

ck( 'Resume and Reopen of an enrollment that names no track: it is made, and the sentence says the student has no track and where to choose one', $bare_found, array(
	'resume' => array( 'warning', 'The enrollment is resumed. Nobody was emailed. The student has no track. Choose one under Change the details, so that they get the right report form.', WPCPM_Enrollment_States::ENROLLED ),
	'reopen' => array( 'warning', 'The enrollment is reopened. Nobody was emailed. The student has no track. Choose one under Change the details, so that they get the right report form.', WPCPM_Enrollment_States::ENROLLED ),
) );

// ---- Reopen puts nobody back on a track that was taken off the live site: its form is not there
$off_track  = array( 'state' => WPCPM_Enrollment_States::NOT_MOVING_FORWARD, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'taken-off' );
list( $ot_key, $ot_id ) = handler_case( 698, $off_track );
$before_ot              = standing();
$off_said               = press_move( $ot_key, 'reopen', array( 'why' => 'Applied again' ) );
ck( 'Reopen of an enrollment whose track is not on the live site: refused with the one sentence, the typing kept, nothing moved',
	array( $off_said['text'], $off_said['flash']['tone'] ?? '', $off_said['kept']['values']['why'] ?? '', state_of_card( $ot_id ), move_rows( $ot_key ), standing() === $before_ot ),
	array( 'Nothing was changed: this student\'s track has to be on the live site first. Publish it in the Track Builder, then reopen the enrollment.', 'error', 'Applied again', WPCPM_Enrollment_States::NOT_MOVING_FORWARD, array(), true ) );

// ---- the welcome refused, said as it is
list( $wl_key, $wl_id ) = handler_case( 195, array( 'mailed' => array() ), 195 );
$lock_held              = WPCPM_Lock::take( 'wpcpm_person_195', 30 );
$wl                     = press( 'handle_welcome', $wl_key, array() );
WPCPM_Lock::release( 'wpcpm_person_195', $lock_held );
ck( 'the welcome press while somebody else holds the person\'s lock: "Nothing was sent", not "Nothing was changed"', array( $wl['text'], $wl['flash']['tone'] ?? '', stored_of( $wl_id )['mailed'] ), array( 'Nothing was sent: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'error', array() ) );

// A track with no welcome email (one that went live after the templates were built): Enroll says so, and not that the card can send it.
$tracks_read = new ReflectionProperty( 'WPCPM_Tracks', 'rows' );

if ( PHP_VERSION_ID < 80100 ) {
	$tracks_read->setAccessible( true );
}

$GLOBALS['opts']['wpcpm_tracks']['Track C Status'] = array( 'key' => 'track-c', 'label' => 'Track C Row' );
$tracks_read->setValue( null, null );
list( $nt_key, $nt_id ) = handler_case( 196, array( 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-b', 'status' => 'Track B Status', 'start' => '' ) );
$GLOBALS['mails']       = array();
$nt                     = press_move( $nt_key, 'enroll', array( 'track' => 'track-c', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1' ) );
unset( $GLOBALS['opts']['wpcpm_tracks']['Track C Status'] );
$tracks_read->setValue( null, null );
ck(
	'Enroll on a track that has no welcome email, the box ticked: enrolled, nothing sent, and the sentence says the track has no welcome email',
	array( $nt['text'], $nt['flash']['tone'] ?? '', state_of_card( $nt_id ), $GLOBALS['mails'] ),
	array( 'The student is enrolled. This enrollment\'s track has no welcome email, so nothing was sent.', 'warning', WPCPM_Enrollment_States::ENROLLED, array() )
);

// ---- while the record is frozen
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7, 'moved' => 0 );
list( $fz_key, $fz_id )                      = handler_case( 160 );
$before_fz                                   = standing();
$fz_graduate                                 = press_move( $fz_key, 'graduate', array( 'graduates_on' => $day_ahead, 'note' => 'Typed note' ) );
$fz_enroll                                   = press_move( $fz_key, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1' ) );
$fz_drop                                     = press_move( $fz_key, 'drop_out', array( 'reason' => 'Withdrew', 'note' => 'Typed note' ) );
$fz_not                                      = press_move( $fz_key, 'not_continuing', array( 'note' => 'Typed note' ) );
$fz_pause                                    = press_move( $fz_key, 'pause' );
$fz_welcome                                  = press( 'handle_welcome', $fz_key, array() );
$fz_details                                  = save( $fz_key, array( 'start' => $day_ahead ) );
$fz_sentence                                 = WPCPM_People_Freeze::sentence();
$fz_line                                     = WPCPM_People_Freeze::card_line();
ck(
	'frozen with the setting on: each panel\'s post says the freeze\'s sentence, keeps its typing with the decision for the whole freeze, and moves nothing',
	array(
		array( $fz_graduate['text'], $fz_enroll['text'], $fz_drop['text'], $fz_not['text'] ),
		$fz_graduate['kept']['values'],
		$fz_enroll['kept']['values'],
		array( $fz_graduate['kept']['lasting'], $fz_not['kept']['lasting'] ),
		array( $fz_graduate['flash']['frozen'] ?? null, $fz_graduate['flash']['tone'] ?? '' ),
	),
	array(
		array( $fz_sentence, $fz_sentence, $fz_sentence, $fz_sentence ),
		array( 'decision' => 'graduate', 'graduates_on' => $day_ahead, 'note' => 'Typed note' ),
		array( 'decision' => 'enroll', 'track' => 'track-a', 'mentor' => '', 'start' => $day_ahead, 'welcome' => '1' ),
		array( true, true ),
		array( true, 'warning' ),
	)
);
ck(
	'frozen: Pause and the welcome press, which keep nothing, say the card\'s line; the record, the mail and the history are as they were',
	array( $fz_pause['text'], $fz_welcome['text'], $fz_pause['kept']['values'], $fz_welcome['kept']['values'], array( $fz_pause['flash']['frozen'] ?? null, $fz_welcome['flash']['frozen'] ?? null ), standing() === $before_fz, state_of_card( $fz_id ) ),
	array( $fz_line, $fz_line, array(), array(), array( true, true ), true, WPCPM_Enrollment_States::ENROLLED )
);
$drawn_frozen = draw( $fz_key, $fz_welcome['uid'], true, true, true );
ck( 'the details form\'s own refusal while frozen carries the same mark: the freeze\'s sentence, drawn only while the freeze lasts', array( $fz_details['text'], $fz_details['flash']['frozen'] ?? null ), array( $fz_sentence, true ) );
ck( 'while the freeze lasts the flash the press left is drawn at the top of the card', 1 === substr_count( $drawn_frozen, htmlspecialchars( $fz_line, ENT_QUOTES ) ), true );
$fz_again = press_move( $fz_key, 'pause' );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$drawn_lifted = draw( $fz_key, $fz_again['uid'], true, true, true );
ck( 'the freeze lifted before the next drawing: the flash that carries its words is not drawn', array( false === strpos( $drawn_lifted, 'Saving comes back' ), false === strpos( $drawn_lifted, 'records are being moved' ), 0 === substr_count( $drawn_lifted, 'wpcpm-dashboard__message' ) ), array( true, true, true ) );
WPCPM_Flash::take( WPCPM_Flash::KEPT_CHANNEL . 'enrollment-move:' . $fz_key );

// ---- a freeze that begins after the handler has looked: told as the handler tells it, the typing kept
$freeze_value = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7, 'moved' => 0 );
$freeze_reads = 0;
$freeze_late  = static function ( $name ) use ( &$freeze_reads, $freeze_value ) {
	if ( WPCPM_People_Freeze::OPT === $name && 2 === ++$freeze_reads ) {
		$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = $freeze_value;
	}
};
list( $fr_key, $fr_id )    = handler_case( 200, array( 'mentor' => $m1 ) );
$GLOBALS['mails']          = array();
$GLOBALS['on_option_read'] = $freeze_late;
$late_graduate             = press_move( $fr_key, 'graduate', array( 'graduates_on' => $day_ahead, 'note' => 'Typed note' ) );
$GLOBALS['on_option_read'] = null;
$late_sentence             = WPCPM_People_Freeze::sentence();
$late_line                 = WPCPM_People_Freeze::card_line();
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$drawn_late = draw( $fr_key, $late_graduate['uid'], true, true, true );
ck(
	'a freeze that began after the handler looked, met by Graduate: the freeze\'s sentence with the freeze\'s mark, the typing kept for the freeze, nothing saved; drawn only while the freeze lasts',
	array( $late_graduate['text'], $late_graduate['flash']['frozen'] ?? null, $late_graduate['flash']['tone'] ?? '', $late_graduate['kept']['values'], $late_graduate['kept']['lasting'], state_of_card( $fr_id ), stored_of( $fr_id )['graduates_on'] ?? '', 0 === substr_count( $drawn_late, 'wpcpm-dashboard__message' ) ),
	array( $late_sentence, true, 'warning', array( 'decision' => 'graduate', 'graduates_on' => $day_ahead, 'note' => 'Typed note' ), true, WPCPM_Enrollment_States::ENROLLED, '', true )
);
WPCPM_Flash::take( WPCPM_Flash::KEPT_CHANNEL . 'enrollment-move:' . $fr_key );
list( $fw_key, $fw_id )    = handler_case( 201, array( 'mailed' => array() ) );
$freeze_reads              = 0;
$GLOBALS['on_option_read'] = $freeze_late;
$late_welcome              = press( 'handle_welcome', $fw_key, array() );
$GLOBALS['on_option_read'] = null;
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$drawn_late = draw( $fw_key, $late_welcome['uid'], true, true, true );
ck(
	'a freeze that began after the handler looked, met by the welcome press: the card\'s line with the freeze\'s mark, nothing sent, and not drawn once the freeze is lifted',
	array( $late_welcome['text'], $late_welcome['flash']['frozen'] ?? null, $late_welcome['flash']['tone'] ?? '', mails_of( 'enrollment-welcome-track-a' ), stored_of( $fw_id )['mailed'], 0 === substr_count( $drawn_late, 'wpcpm-dashboard__message' ) ),
	array( $late_line, true, 'warning', array(), array(), true )
);
$GLOBALS['emails_on'] = false;
unset( $GLOBALS['settings']['student_statuses'] );

// ------------------------------------------------------------------ the folds: notes, feedback, history, earlier enrollments
echo "--- the folds\n";

/** The run of inner folds of a drawing: from its list's opening to the article's end; '' for none. */
function folds_of( $html ) {
	$at = strpos( $html, '<ul class="wpcpm-ui-folds" role="list">' );

	return false === $at ? '' : (string) substr( $html, $at, (int) strpos( $html, '</article>', $at ) - $at );
}

/** The titles of the folds in the run, in order. */
function fold_titles( $html ) {
	preg_match_all( '#<span class="wpcpm-ui-fold__title">([^<]*)</span>#', folds_of( $html ), $found );

	return array_map( 'html_entity_decode', $found[1] );
}

/** The second piece of a fold's head; null when it has none. */
function fold_second( $html, $title ) {
	return 1 === preg_match( '#<span class="wpcpm-ui-fold__title">' . preg_quote( $title, '#' ) . '</span><span class="wpcpm-ui-fold__second">([^<]*)</span>#', $html, $found ) ? html_entity_decode( $found[1], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) : null;
}

/** The rows of the first list in a fold's body: name, link, tag, facts and note. */
function list_rows( $body ) {
	$rows = array();

	preg_match_all( '#<li class="wpcpm-ui-list__row[^"]*"[^>]*>(.*?)</li>#s', $body, $items );

	foreach ( $items[1] as $item ) {
		preg_match( '#<span class="wpcpm-ui-list__name">(.*?)</span>#s', $item, $name );
		preg_match( '#<a href="([^"]*)"#', $name[1] ?? '', $link );
		preg_match( '#<span class="wpcpm-status[^"]*">([^<]*)</span>#', $item, $tag );
		preg_match( '#<span class="wpcpm-ui-list__facts">(.*?)</span></div>#s', $item, $facts );
		preg_match( '#<p class="wpcpm-ui-list__note">(.*?)</p>#s', $item, $note );

		$rows[] = array(
			'name'  => html_entity_decode( strip_tags( $name[1] ?? '' ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
			'href'  => html_entity_decode( $link[1] ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
			'tag'   => html_entity_decode( $tag[1] ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
			'facts' => array_values( array_filter( array_map( static function ( $chunk ) { return trim( html_entity_decode( strip_tags( $chunk ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ) ); }, explode( '<span class="wpcpm-ui-item__fact">', $facts[1] ?? '' ) ), 'strlen' ) ),
			'note'  => html_entity_decode( $note[1] ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
		);
	}

	return $rows;
}

/** The notes the site holds for a key: text, author's name, account, date, source; newest first. */
function notes_of( $key ) {
	return array_map(
		static function ( $note ) {
			return array( $note['text'], $note['author_name'], $note['author_id'], $note['date'], $note['source'] );
		},
		WPCPM_Person_Notes::for_key( $key )
	);
}

/** Post a note as account 7 would; what the handler ended with, and what it left. */
function note_press( $key, $note, array $over = array() ) {
	$GLOBALS['uid']            = $over['viewer'] ?? 7;
	$GLOBALS['people_on_site'] = $over['on_site'] ?? true;
	$GLOBALS['redirects']      = array();
	$_POST                     = array(
		'action'   => 'wpcpm_enrollment_note',
		'key'      => $key,
		'_wpnonce' => ( $over['nonce'] ?? true ) ? 'nonce:wpcpm_enrollment_note_' . ( $over['nonce_for'] ?? trim( $key ) ) : 'nonce:stale',
	);

	if ( null !== $note ) {
		$_POST['note'] = $note;
	}

	$ended = 'returned';

	if ( ! method_exists( 'WPCPM_Enrollment_Card', 'handle_note' ) ) {
		$_POST = array();

		return array( 'ended' => 'no handler', 'url' => '', 'flash' => array(), 'text' => '', 'kept' => array( 'values' => array(), 'problems' => array(), 'lasting' => false ) );
	}

	try {
		WPCPM_Enrollment_Card::handle_note();
	} catch ( Wpcpm_Test_Redirected $redirected ) {
		$ended = 'redirected';
	} catch ( Wpcpm_Test_Died $died ) {
		$ended = $died->getMessage();
	}

	$_POST  = array();
	$memory = new ReflectionProperty( 'WPCPM_Flash', 'taken' );

	if ( PHP_VERSION_ID < 80100 ) {
		$memory->setAccessible( true );
	}

	$memory->setValue( null, array() );

	$flash = WPCPM_Flash::peek( 'enrollment-card' );

	return array(
		'ended' => $ended,
		'url'   => $GLOBALS['redirects'] ? $GLOBALS['redirects'][0] : '',
		'flash' => is_array( $flash ) ? $flash : array(),
		'text'  => is_array( $flash ) && isset( $flash['text'] ) ? $flash['text'] : '',
		'kept'  => WPCPM_Flash::peek_kept( 'enrollment-note:' . trim( $key ) ),
	);
}

/** The next request: what one request took is no longer remembered. */
function next_request() {
	$memory = new ReflectionProperty( 'WPCPM_Flash', 'taken' );

	if ( PHP_VERSION_ID < 80100 ) {
		$memory->setAccessible( true );
	}

	$memory->setValue( null, array() );
}

/** The queries a drawing made for the notes' post type. */
function note_queries() {
	return count(
		array_filter(
			$GLOBALS['queries'],
			static function ( $query ) {
				return WPCPM_Person_Notes::POST_TYPE === ( $query['post_type'] ?? '' );
			}
		)
	);
}

/** A drawing with its folds opened, for the layout harness. */
function open_folds( $html ) {
	$at = strpos( $html, '<ul class="wpcpm-ui-folds" role="list">' );

	return false === $at ? $html : substr( $html, 0, $at ) . str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', substr( $html, $at ) );
}

$GLOBALS['users'][7]                 = new WP_User( 7, 'ana.admin@example.org' );
$GLOBALS['users'][7]->display_name   = 'Ana Admin';
$GLOBALS['users'][131]               = new WP_User( 131, 'hanako@example.org' );
$GLOBALS['users'][131]->display_name = '架空 花子';
$n_key      = 'enrSITE0000000131';
$n_id       = enroll( $n_key, 131, array( 'name' => '架空 花子', 'email' => 'hanako@example.org', 'mentor' => $m1 ) );
$only_folds = array( 'Feedback', 'History', 'Earlier enrollments' );
$all_folds  = array( 'Notes', 'Feedback', 'History', 'Earlier enrollments' );

// Seeded before anything is drawn: an imported note, a Graduated enrollment of the account, a Dropped out one held by its address, one with no start, a removed one.
WPCPM_Person_Notes::add( $n_key, "Imported note\nsecond line", 0, array( 'author_name' => 'Imported from Airtable', 'date' => '2026-11-01 10:00:00', 'source' => 'airtable-notes:recSTU0000000131B:1' ) );
$ea_id = enroll( 'enrSITE0000000401', 131, array( 'name' => '架空 花子', 'email' => 'hanako@example.org', 'track' => 'track-b', 'status' => 'Track B Status', 'state' => WPCPM_Enrollment_States::GRADUATED, 'current' => '', 'start' => '2025-09-01', 'institution' => $school2, 'mentor' => '' ) );
$eb_id = enroll( 'enrSITE0000000402', 0, array( 'name' => '架空 花子', 'email' => 'hanako@example.org', 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'start' => '2026-01-15', 'institution' => $school, 'mentor' => '' ) );
$ec_id = enroll( 'enrSITE0000000403', 131, array( 'name' => '架空 花子', 'email' => 'hanako@example.org', 'state' => WPCPM_Enrollment_States::PAUSED, 'current' => '', 'start' => '', 'institution' => '', 'mentor' => '' ) );
enroll( 'enrSITE0000000404', 131, array( 'name' => '架空 花子', 'email' => 'hanako@example.org', 'start' => '2026-06-01' ), $removed );
enroll( 'enrSITE0000000405', 0, array( 'name' => 'Someone Else', 'email' => 'someone.else@example.org', 'start' => '2026-06-01' ) );

// ---- the setting off: three folds, no Notes fold, no note's words anywhere, and a hand-made post is refused
$GLOBALS['queries'] = array();
$off131             = draw( $n_key, 7, false );
ck( 'the setting off: the folds are Feedback, History and Earlier enrollments, in that order, closed, and no Notes fold', array( fold_titles( $off131 ), substr_count( $off131, '<details' ), substr_count( folds_of( $off131 ), ' open' ) ), array( $only_folds, 3, 0 ) );
ck( 'the setting off: no imported note, no author of one, no note form, and the notes are not even asked for', array( false === strpos( $off131, 'Imported note' ), false === strpos( $off131, 'second line' ), false === strpos( $off131, 'Imported from Airtable' ), 0 === substr_count( $off131, '<form' ), false === strpos( $off131, 'Add a note' ), note_queries() ), array( true, true, true, true, true, 0 ) );
$GLOBALS['calls'] = array();
$off_post         = note_press( $n_key, 'Called the student.', array( 'on_site' => false ) );
ck( 'the setting off: a hand-made post to the note action says the read-only line, writes nothing and adds no note', array( $off_post['ended'], $off_post['text'], wpcpm_test_writes(), count( notes_of( $n_key ) ) ), array( 'redirected', $line, $no_writes, 1 ) );

// ---- site mode: the Notes fold
WPCPM_Person_Notes::add( $n_key, "Spoke to the school.\nWill call back.", 7, array( 'date' => '2026-11-10 09:30:00' ) );
$GLOBALS['queries'] = array();
$site131            = draw( $n_key, 7, true );
$notes_fold         = fold_of( $site131, 'Notes' );
ck( 'site mode: four folds, Notes first, all closed', array( fold_titles( $site131 ), substr_count( folds_of( $site131 ), ' open' ) ), array( $all_folds, 0 ) );
ck( 'the Notes fold says "2 notes", and one drawing asks for the notes once', array( fold_second( $site131, 'Notes' ), note_queries() ), array( '2 notes', 1 ) );
$note_rows = null === $notes_fold ? array() : list_rows( $notes_fold['body'] );
ck(
	'two notes, newest first: the author, the moment and the text with its line break; the imported one, stored as "Imported from Airtable", says it was brought over from the old records',
	array_map( static function ( $row ) { return array( $row['name'], $row['facts'], $row['note'] ); }, $note_rows ),
	array(
		array( 'Ana Admin', array( WPCPM_Dates::moment( strtotime( '2026-11-10 09:30:00 UTC' ) ) ), "Spoke to the school.\nWill call back." ),
		array( 'Brought over from the old records', array( WPCPM_Dates::moment( strtotime( '2026-11-01 10:00:00 UTC' ) ) ), "Imported note\nsecond line" ),
	)
);
ck( 'the moment is whole, in a time element with its UTC stamp', 1 === substr_count( null === $notes_fold ? '' : $notes_fold['body'], '<time datetime="' . gmdate( 'c', strtotime( '2026-11-10 09:30:00 UTC' ) ) . '"><span class="wpcpm-ui-whole">' ), true );
$note_form = null === $notes_fold ? '' : substr( $notes_fold['body'], (int) strpos( $notes_fold['body'], '<form' ) );
ck(
	'the form: one POST form locked at the first press with "Saving", the action, the key and a nonce for this key',
	array( substr_count( $note_form, '<form' ), 1 === preg_match( '#<form method="post" action="https://example.org/wp-admin/admin-post.php" novalidate data-wpcpm-once data-wpcpm-busy="Saving">#', $note_form ), ( static function ( array $values ) { ksort( $values ); return $values; } )( form_values( $note_form ) ) ),
	array( 1, true, array( '_wp_http_referer' => '/wp-admin/', '_wpnonce' => 'nonce:wpcpm_enrollment_note_' . $n_key, 'action' => 'wpcpm_enrollment_note', 'key' => $n_key ) )
);
ck(
	'the box: a text area named note with the label "Add a note", the hint "Seen by Administrators only." and the limit of 5000 characters',
	array( 1 === preg_match( '#<label class="wpcpm-ui-field__label"[^>]*for="wpcpm-enr-note-' . $n_key . '">Add a note#', $note_form ), 1 === preg_match( '#<textarea[^>]*id="wpcpm-enr-note-' . $n_key . '" name="note"[^>]*maxlength="5000"#', $note_form ), substr_count( $note_form, 'Seen by Administrators only.' ), substr_count( $note_form, 'Add a note' ) ),
	array( true, true, 1, 1 )
);
ck(
	'the button: one secondary "Add the note", under the box and never beside it, and nothing else in the actions',
	array( substr_count( $note_form, '<button' ), 1 === preg_match( '#</textarea>.*</div><div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Add the note</button></div></form>#s', $note_form ) ),
	array( 1, true )
);

// ---- posting a note
$GLOBALS['calls'] = array();
$posted_note      = note_press( $n_key, 'Called the student.' );
$after_post       = notes_of( $n_key );
ck(
	'a post of "Called the student." adds one note by account 7, says "The note is added." and sends the Administrator back to the card',
	array( $posted_note['ended'], $posted_note['text'], $posted_note['flash']['tone'] ?? '', substr( $posted_note['url'], 0, strlen( $students_url ) + strlen( $n_key ) ) === $students_url . $n_key, count( $after_post ), $after_post[0][0] ?? '', $after_post[0][1] ?? '', $after_post[0][2] ?? '', wpcpm_test_calls( 'wp_insert_post' ) ),
	array( 'redirected', 'The note is added.', 'success', true, 3, 'Called the student.', 'Ana Admin', 7, 1 )
);
$again_post  = note_press( $n_key, 'Called the student.' );
ck( 'a second post of the same words by the same account within a minute keeps one note: "That note is already added." and nothing written', array( $again_post['text'], $again_post['flash']['tone'] ?? '', count( notes_of( $n_key ) ), wpcpm_test_calls( 'wp_insert_post' ) ), array( 'That note is already added.', 'info', 3, 1 ) );
$drawn_after = draw( $n_key, 7, true, true, true );
ck( 'the next drawing says "3 notes" with the new note first', array( fold_second( $drawn_after, 'Notes' ), list_rows( fold_of( $drawn_after, 'Notes' )['body'] ?? '' )[0]['note'] ?? '' ), array( '3 notes', 'Called the student.' ) );

$empty_post = note_press( $n_key, "  \r\n  " );
ck( 'an empty post: "Write the note first." at the field, the typing kept, no note added', array( $empty_post['text'], $empty_post['flash']['tone'] ?? '', $empty_post['kept']['values'], $empty_post['kept']['problems'], count( notes_of( $n_key ) ) ), array( 'Write the note first.', 'error', array( 'note' => "  \n  " ), array( 'note' => 'Write the note first.' ), 3 ) );
$drawn_empty = draw( $n_key, 7, true, true, true );
$empty_fold  = fold_of( $drawn_empty, 'Notes' );
ck( 'the fold is drawn open with the typing back in the box and the refusal at the field', array( null !== $empty_fold && $empty_fold['open'], null !== $empty_fold && 1 === preg_match( '#<textarea[^>]*name="note"[^>]*>\n  \n  </textarea>#', $empty_fold['body'] ), null !== $empty_fold && false !== strpos( $empty_fold['body'], 'Write the note first.' ) ), array( true, true, true ) );
$no_note_post = note_press( $n_key, null );
ck( 'a post with no note field is empty too', array( $no_note_post['text'], count( notes_of( $n_key ) ) ), array( 'Write the note first.', 3 ) );

$long_typed = str_repeat( 'ą', 5001 );
$long_post  = note_press( $n_key, $long_typed );
ck( '5,001 characters: "A note is at most 5,000 characters.", the whole typing kept, no note added', array( $long_post['text'], $long_post['kept']['values']['note'] ?? '', $long_post['kept']['problems'], count( notes_of( $n_key ) ) ), array( 'A note is at most 5,000 characters.', $long_typed, array( 'note' => 'A note is at most 5,000 characters.' ), 3 ) );
$crlf_typed = str_repeat( "abc\r\n", 1200 ) . 'end';
$crlf_post  = note_press( $n_key, $crlf_typed );
$crlf_notes = notes_of( $n_key );
ck( 'a note whose line breaks are CR LF is measured as its box counts it (4,803 characters are taken) and kept with a plain line break', array( $crlf_post['text'], count( $crlf_notes ), false === strpos( $crlf_notes[0][0] ?? 'x', "\r" ), $crlf_notes[0][0] ?? '' ), array( 'The note is added.', 4, true, str_repeat( "abc\n", 1200 ) . 'end' ) );
$exact_post = note_press( $n_key, str_repeat( 'ż', 5000 ) );
ck( '5,000 characters are taken', array( $exact_post['text'], count( notes_of( $n_key ) ) ), array( 'The note is added.', 5 ) );
$padded_post = note_press( '  ' . $n_key . '  ', ' Padded note ' );
ck( 'a padded key is taken, and the note is kept trimmed', array( $padded_post['text'], notes_of( $n_key )[0][0] ?? '', count( notes_of( $n_key ) ) ), array( 'The note is added.', 'Padded note', 6 ) );

$GLOBALS['insert_fails_type'] = WPCPM_Person_Notes::POST_TYPE;
$write_post                   = note_press( $n_key, 'Typed note' );
$GLOBALS['insert_fails_type'] = '';
ck( 'a write the database refuses: "The note could not be saved. Try again in a while." and the typing kept', array( $write_post['text'], $write_post['flash']['tone'] ?? '', $write_post['kept']['values'], count( notes_of( $n_key ) ) ), array( 'The note could not be saved. Try again in a while.', 'error', array( 'note' => 'Typed note' ), 6 ) );
$gone_post                               = note_press( 'enrSITE0000000999', 'Typed note' );
$gone_text                               = 'Nothing was saved: this enrollment is no longer on the site\'s record.';
$GLOBALS['posts'][ $ec_id ]->post_status = $removed;
$removed_post                            = note_press( 'enrSITE0000000403', 'Typed note' );
$GLOBALS['posts'][ $ec_id ]->post_status = 'private';
ck( 'a key no enrollment holds, and a removed one: "Nothing was saved: this enrollment is no longer on the site\'s record.", no note, nothing typed kept', array( $gone_post['text'], $removed_post['text'], $gone_post['kept']['values'], $removed_post['kept']['values'], $gone_post['flash']['tone'] ?? '' ), array( $gone_text, $gone_text, array(), array(), 'error' ) );

// A record being erased takes no note. The privacy class answers true for the post it is told is being erased and for
// a post that carries a mark, as the eraser reads one, and keeps what it was asked.
class WPCPM_People_Privacy {
	public static $erasing_post = null;
	public static $asked        = array();

	public static function erasing( $post_id = 0 ) {
		self::$asked[] = $post_id;

		return ( null !== self::$erasing_post && $post_id === self::$erasing_post ) || '' !== (string) get_post_meta( (int) $post_id, '_wpcpm_erasing', true );
	}

	/** The stores' erase asks whether the record carries the mark it is handed. */
	public static function carries( $post_id, $mark ) {
		return is_string( $mark ) && '' !== $mark && get_post_meta( (int) $post_id, '_wpcpm_erasing', true ) === $mark;
	}

	/** The mail layer asks before each email; nobody here is erased whole. */
	public static function account_erased( $user_id, $as = '' ) {
		return false;
	}

	/** The mentors' teller asks whether a mentor record was erased: none in this suite is. */
	public static function is_erased( array $record, $mentor = false ): bool {
		return false;
	}
}
$erased_text                      = 'Nothing was saved: this student\'s personal data has been erased.';
// Since eraser fix 7 (A7) a note refused on a marked record says it in the sentence the card's other refusals say it in.
$erasing_text                     = 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.';
WPCPM_People_Privacy::$erasing_post = $n_id;
WPCPM_People_Privacy::$asked        = array();
$GLOBALS['calls']                 = array();
$erased_post                      = note_press( $n_key, 'Typed note' );
$erasing_asked                    = WPCPM_People_Privacy::$asked;
$erasing_html                     = draw( $n_key, 7, true );
$erasing_fold                     = fold_of( $erasing_html, 'Notes' );
WPCPM_People_Privacy::$erasing_post = null;
ck( 'a record being erased takes no note: "This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.", nothing written, nothing typed kept, and the privacy class was asked about the card\'s post', array( $erased_post['text'], $erased_post['flash']['tone'] ?? '', wpcpm_test_calls( 'wp_insert_post' ), count( notes_of( $n_key ) ), $erased_post['kept']['values'], $erasing_asked[0] ?? null ), array( $erasing_text, 'error', 0, 6, array(), $n_id ) );
ck( 'a record being erased draws its notes and no note box', array( null !== $erasing_fold, null !== $erasing_fold && 0 === substr_count( $erasing_fold['body'], '<textarea' ), null !== $erasing_fold && 0 === substr_count( $erasing_fold['body'], '<form' ), 0 === substr_count( $erasing_html, 'Add a note' ) ), array( true, true, true, true ) );
$not_erasing = note_press( $e1, 'Typed note' );
ck( 'a record the privacy class says nothing about takes the note', array( $not_erasing['text'], count( notes_of( $e1 ) ) ), array( 'The note is added.', 1 ) );

// An erased record, through the store's own erasure, takes no note either.
$gone_key = 'enrSITE0000000421';
$gone_id  = enroll( $gone_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.erased@example.org' ) );
$erasure  = wpcpm_test_erase_marked( 'WPCPM_Enrollments', $gone_id, 7 );
$GLOBALS['calls'] = array();
$after_erase      = note_press( $gone_key, 'Typed note' );
$erased_html      = fold_of( draw( $gone_key, 7, true ), 'Notes' )['body'] ?? '';
ck( 'an erased record (through the store\'s erase()) takes no note and draws no note box', array( is_wp_error( $erasure ), WPCPM_Enrollments::is_erased( WPCPM_Enrollments::get( $gone_id ) ?? array() ), $after_erase['text'], wpcpm_test_calls( 'wp_insert_post' ), count( notes_of( $gone_key ) ), 0 === substr_count( $erased_html, '<textarea' ), 0 === substr_count( $erased_html, 'Add a note' ) ), array( false, true, $erased_text, 0, 0, true, true ) );

// The same words are one note: another account's, or an older one of the same account's, is a new one; a held lock keeps the typing.
$dup_key = 'enrSITE0000000422';
$GLOBALS['users'][9]               = new WP_User( 9, 'other.admin@example.org' );
$GLOBALS['users'][9]->display_name = 'Bo Admin';
$dup_id  = enroll( $dup_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.dup@example.org' ) );
WPCPM_Person_Notes::add( $dup_key, 'Same words.', 9, array( 'date' => gmdate( 'Y-m-d H:i:s' ) ) );
$other_author = note_press( $dup_key, 'Same words.' );
ck( 'the same words by another account are added: the guard reads the author', array( $other_author['text'], count( notes_of( $dup_key ) ) ), array( 'The note is added.', 2 ) );
WPCPM_Person_Notes::add( $dup_key, 'Older words.', 7, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 120 ) ) );
WPCPM_Person_Notes::add( $dup_key, 'Different words.', 7, array( 'date' => gmdate( 'Y-m-d H:i:s' ) ) );
$older_words = note_press( $dup_key, 'Older words.' );
ck( 'words that are not the newest note\'s are added', array( $older_words['text'], count( notes_of( $dup_key ) ) ), array( 'The note is added.', 5 ) );
$late_key = 'enrSITE0000000423';
enroll( $late_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.late@example.org' ) );
WPCPM_Person_Notes::add( $late_key, 'Late words.', 7, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 120 ) ) );
$late_words = note_press( $late_key, 'Late words.' );
ck( 'the same words after more than a minute are added', array( $late_words['text'], count( notes_of( $late_key ) ) ), array( 'The note is added.', 2 ) );
$GLOBALS['calls'] = array();
$person_lock      = WPCPM_Enrollments::lock_name( 0, 'padure.dup@example.org' );
$held_note        = WPCPM_Lock::take( $person_lock, 30 );
$statements_then  = count( $GLOBALS['wpdb']->statements );
$held_from        = microtime( true );
$locked_post      = note_press( $dup_key, "Words typed while\r\nit is held." );
$held_for         = microtime( true ) - $held_from;
$held_takes       = count( array_filter( array_slice( $GLOBALS['wpdb']->statements, $statements_then ), static function ( $sql ) { return 0 === strpos( $sql, 'INSERT IGNORE' ); } ) );
WPCPM_Lock::release( $person_lock, $held_note );
ck( 'a note pressed while the person\'s lock is held says somebody else was changing the record, keeps the typing with its line breaks folded and adds nothing', array( '' !== $held_note, $locked_post['text'], $locked_post['flash']['tone'] ?? '', $locked_post['kept']['values'], wpcpm_test_calls( 'wp_insert_post' ), count( notes_of( $dup_key ) ) ), array( true, 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'error', array( 'note' => "Words typed while\nit is held." ), 0, 5 ) );
ck( 'a lock that stays held is asked for four times in all, the first and three more about 200 milliseconds apart, before the refusal', array( $held_takes, $held_for >= 0.55, $held_for < 3 ), array( 4, true, true ) );
$released_post = note_press( $dup_key, "Words typed while\nit is held." );
ck( 'the lock is let go after a note: the next press is taken', array( $released_post['text'], count( notes_of( $dup_key ) ) ), array( 'The note is added.', 6 ) );

// The note is added under the person's own lock, the one the store's erasure takes: the record is read again under it.
$mark_key = 'enrSITE0000000501';
$mark_id  = enroll( $mark_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.mark@example.org' ) );
WPCPM_People_Privacy::$erasing_post = null;
$GLOBALS['wpdb']->take_hook         = static function () use ( $mark_id ) {
	WPCPM_People_Privacy::$erasing_post = $mark_id;
};
$GLOBALS['calls'] = array();
$late_mark        = note_press( $mark_key, 'Words typed as the erasure starts.' );
$GLOBALS['wpdb']->take_hook         = null;
WPCPM_People_Privacy::$erasing_post = null;
ck( 'the erasure marked after the first look and before the lock is taken: "is being erased", nothing written, nothing typed kept, the lock let go', array( $late_mark['text'], $late_mark['flash']['tone'] ?? '', wpcpm_test_calls( 'wp_insert_post' ), count( notes_of( $mark_key ) ), $late_mark['kept']['values'], array_key_exists( WPCPM_Enrollments::lock_name( 0, 'padure.mark@example.org' ), $GLOBALS['opts'] ) ), array( $erasing_text, 'error', 0, 0, array(), false ) );

$erase_key = 'enrSITE0000000502';
$erase_id  = enroll( $erase_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.erase@example.org' ) );
$GLOBALS['late_erase']      = null;
$GLOBALS['wpdb']->take_hook = static function () use ( $erase_id ) {
	$GLOBALS['late_erase'] = wpcpm_test_erase_marked( 'WPCPM_Enrollments', $erase_id, 7 );
};
$late_erase                 = note_press( $erase_key, 'Words typed as the store erases.' );
$GLOBALS['wpdb']->take_hook = null;
$erased_now                 = WPCPM_Enrollments::get( $erase_id );
ck( 'the store\'s own erasure run after the first look and before the lock is taken: "has been erased", no note lands, the lock let go', array( is_wp_error( $GLOBALS['late_erase'] ), null !== $erased_now && WPCPM_Enrollments::is_erased( $erased_now ), $late_erase['text'], count( notes_of( $erase_key ) ), array_key_exists( WPCPM_Enrollments::lock_name( 0, 'padure.erase@example.org' ), $GLOBALS['opts'] ) ), array( false, true, $erased_text, 0, false ) );

$wait_key  = 'enrSITE0000000503';
$wait_id   = enroll( $wait_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.wait@example.org' ) );
$wait_lock = WPCPM_Enrollments::lock_name( 0, 'padure.wait@example.org' );
$wait_held = WPCPM_Lock::take( $wait_lock, 30 );
// The second press finds the lock held; while it waits, the first press finishes: its note is in and its lock is let go.
$GLOBALS['wpdb']->take_hook = static function () use ( $wait_key, $wait_lock ) {
	$GLOBALS['wpdb']->take_hook = static function () use ( $wait_key, $wait_lock ) {
		WPCPM_Person_Notes::add( $wait_key, 'Called the parents.', 7, array( 'date' => gmdate( 'Y-m-d H:i:s' ) ) );
		unset( $GLOBALS['opts'][ $wait_lock ] );
	};
};
$waited                     = note_press( $wait_key, 'Called the parents.' );
$GLOBALS['wpdb']->take_hook = null;
ck( 'a double press: the second waits for the first and meets the same-words guard, "That note is already added.", one note, nothing typed kept', array( '' !== $wait_held, $waited['text'], $waited['flash']['tone'] ?? '', count( notes_of( $wait_key ) ), $waited['kept']['values'] ), array( true, 'That note is already added.', 'info', 1, array() ) );

$life_key  = 'enrSITE0000000504';
$life_id   = enroll( $life_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.life@example.org' ) );
$life_from = count( $GLOBALS['wpdb']->statements );
note_press( $life_key, 'A note under its lock.' );
$life_name = WPCPM_Enrollments::lock_name( 0, 'padure.life@example.org' );
$life_lock = array_values( array_filter( array_slice( $GLOBALS['wpdb']->statements, $life_from ), static function ( $sql ) use ( $life_name ) { return 0 === strpos( $sql, 'INSERT IGNORE' ) && false !== strpos( $sql, "'" . $life_name . "'" ); } ) );
$life_ends = 1 === preg_match( "/', '(\d+)', 'off'\)$/", $life_lock[0] ?? '', $life_found ) ? (int) $life_found[1] - time() : 0;
ck( 'the lock a note is added under is the person\'s, taken once, and holds for some seconds at the most: at least five, at most thirty', array( count( $life_lock ), $life_ends >= 5, $life_ends <= 30, array_key_exists( $life_name, $GLOBALS['opts'] ) ), array( 1, true, true, false ) );

$pad_key = 'enrSITE0000000505';
enroll( $pad_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.pad@example.org' ) );
$pad_one = note_press( $pad_key, 'Called the school.' );
$pad_two = note_press( $pad_key, "  Called the school.\r\n" );
ck( 'the same words typed again with spaces and a CR LF around them meet the same-words guard: one note', array( $pad_one['text'], $pad_two['text'], $pad_two['flash']['tone'] ?? '', count( notes_of( $pad_key ) ) ), array( 'The note is added.', 'That note is already added.', 'info', 1 ) );

$kept_key = 'enrSITE0000000506';
$kept_id  = enroll( $kept_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.kept@example.org' ) );
WPCPM_Person_Notes::add( $kept_key, 'First words.', 7, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 300 ) ) );
WPCPM_Person_Notes::add( $kept_key, 'Second words.', 9, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 200 ) ) );
wpcpm_test_erase_marked( 'WPCPM_Enrollments', $kept_id, 7 );
$kept_fold = fold_of( draw( $kept_key, 7, true ), 'Notes' );
ck( 'an erased record\'s Notes fold still lists its notes, newest first, and draws no box', array( fold_second( draw( $kept_key, 7, true ), 'Notes' ), array_column( list_rows( $kept_fold['body'] ?? '' ), 'note' ), substr_count( $kept_fold['body'] ?? '', '<textarea' ) ), array( '2 notes', array( 'Second words.', 'First words.' ), 0 ) );

$move_key = 'enrSITE0000000507';
$move_id  = enroll( $move_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.move@example.org' ) );
$GLOBALS['wpdb']->take_hook = static function () use ( $move_id ) {
	update_post_meta( $move_id, WPCPM_Enrollments::FIELDS['email'], 'padure.moved@example.org' );
};
$moved_press                = note_press( $move_key, 'Words typed as the address changes.' );
$GLOBALS['wpdb']->take_hook = null;
ck( 'a record whose address changed between the first look and the lock is another person\'s: nothing is added, the lock sentence is said, the typing is kept, and the lock is let go', array( $moved_press['text'], $moved_press['kept']['values'], count( notes_of( $move_key ) ), array_key_exists( WPCPM_Enrollments::lock_name( 0, 'padure.move@example.org' ), $GLOBALS['opts'] ) ), array( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', array( 'note' => 'Words typed as the address changes.' ), 0, false ) );

$hold_key  = 'enrSITE0000000508';
$hold_id   = enroll( $hold_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.hold@example.org' ) );
$hold_lock = WPCPM_Enrollments::lock_name( 0, 'padure.hold@example.org' );
$hold_took = WPCPM_Lock::take( $hold_lock, 30 );
WPCPM_People_Privacy::$erasing_post = $hold_id;
$hold_from                          = microtime( true );
$hold_press                         = note_press( $hold_key, 'Typed while it is being erased.' );
$hold_for                           = microtime( true ) - $hold_from;
WPCPM_People_Privacy::$erasing_post = null;
WPCPM_Lock::release( $hold_lock, $hold_took );
ck( 'a record being erased is refused at once with the erasure\'s sentence, though the person\'s lock is held: the lock is not waited for', array( $hold_press['text'], $hold_for < 0.3 ), array( $erasing_text, true ) );

// An earlier refusal's typing is let go by a later note; an author's name and a note's words are drawn escaped.
$refused_first = note_press( $dup_key, '   ' );
$later_note    = note_press( $dup_key, 'A later note.' );
$later_html    = draw( $dup_key, 7, true, true, true );
$later_fold    = fold_of( $later_html, 'Notes' );
ck( 'a note after a refusal lets the refusal\'s typing go: nothing kept, the fold closed and the box empty', array( $refused_first['kept']['values'], $later_note['text'], $later_note['kept']['values'], null !== $later_fold && $later_fold['open'], null !== $later_fold && 1 === preg_match( '#<textarea[^>]*name="note"[^>]*>\n?</textarea>#', $later_fold['body'] ) ), array( array( 'note' => '   ' ), 'The note is added.', array(), false, true ) );
WPCPM_Person_Notes::add( $dup_key, '<i>Bold</i> words', 0, array( 'author_name' => '<b>Bo Signer</b>', 'date' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ) );
$escaped_notes = fold_of( draw( $dup_key, 7, true ), 'Notes' )['body'] ?? '';
ck( 'a note\'s author and words are drawn escaped', array( false === strpos( $escaped_notes, '<b>Bo Signer</b>' ), false !== strpos( $escaped_notes, '&lt;b&gt;Bo Signer&lt;/b&gt;' ), false === strpos( $escaped_notes, '<i>Bold</i>' ), false !== strpos( $escaped_notes, '&lt;i&gt;Bold&lt;/i&gt; words' ) ), array( true, true, true, true ) );

// The nonce, the right to manage and the freeze come before the record is read.
$GLOBALS['calls'] = array();
$q_before         = count( $GLOBALS['queries'] );
$stale_note       = note_press( $n_key, 'Typed note', array( 'nonce' => false ) );
$other_note       = note_press( $n_key, 'Typed note', array( 'nonce_for' => $e1 ) );
$nobody_note      = note_press( $n_key, 'Typed note', array( 'viewer' => 31 ) );
ck( 'a stale nonce and a nonce made for another key are refused, and an account that may not manage is refused with its own sentence; nothing is read or written', array( $stale_note['ended'], $other_note['ended'], $nobody_note['ended'], count( $GLOBALS['queries'] ) === $q_before, wpcpm_test_writes() ), array( 'nonce', 'nonce', 'die:403:You do not have permission to manage the program.', true, $no_writes ) );

$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7, 'moved' => 0 );
$GLOBALS['calls']                            = array();
$q_before                                    = count( $GLOBALS['queries'] );
$frozen_note                                 = note_press( $n_key, "Typed\r\nnote" );
ck(
	'frozen: the freeze\'s sentence, the typing kept for the whole freeze, marked as the freeze\'s own, the record not read and no note added',
	array( $frozen_note['text'], $frozen_note['kept']['values'], $frozen_note['kept']['lasting'], $frozen_note['flash']['frozen'] ?? null, $frozen_note['flash']['tone'] ?? '', count( $GLOBALS['queries'] ) === $q_before, wpcpm_test_calls( 'wp_insert_post' ), count( notes_of( $n_key ) ) ),
	array( WPCPM_People_Freeze::sentence(), array( 'note' => "Typed\nnote" ), true, true, 'warning', true, 0, 6 )
);
$drawn_frozen_note = draw( $n_key, 7, true, true, true );
$frozen_fold       = fold_of( $drawn_frozen_note, 'Notes' );
ck( 'while the freeze lasts the fold is drawn open with the typing in the box', array( null !== $frozen_fold && $frozen_fold['open'], null !== $frozen_fold && 1 === preg_match( '#<textarea[^>]*name="note"[^>]*>\nTyped\nnote</textarea>#', $frozen_fold['body'] ) ), array( true, true ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
next_request();
$after_freeze = draw( $n_key, 7, true, true, true );
next_request();
$after_again  = draw( $n_key, 7, true, true, true );
ck( 'once the freeze is lifted the typing is shown once more and let go: the next drawing has the fold closed and the box empty', array( fold_of( $after_freeze, 'Notes' )['open'] ?? null, fold_of( $after_again, 'Notes' )['open'] ?? null, false === strpos( $after_again, 'Typed' ) ), array( true, false, true ) );

$card_source = (string) file_get_contents( $card_file );
ck(
	'the class adds a note through WPCPM_Person_Notes::add() once and calls no other writer of the notes: none edits, removes or imports one',
	array( substr_count( $card_source, 'WPCPM_Person_Notes::add(' ), preg_match( '/WPCPM_Person_Notes::(?!add\(|for_key\(|MAX_LENGTH|POST_TYPE)/', $card_source ) ),
	array( 1, 0 )
);
ck( 'the notes are read through for_key() by the fold, once, and by the guard of the same words; count_for() is never called', array( substr_count( $card_source, 'WPCPM_Person_Notes::for_key(' ), substr_count( $card_source, 'count_for(' ) ), array( 2, 0 ) );
$freeze_reads = array();
foreach ( array( 'notes_fold', 'handle_note' ) as $method ) {
	$reflected = new ReflectionMethod( 'WPCPM_Enrollment_Card', $method );
	$lines     = array_slice( file( $card_file ), $reflected->getStartLine() - 1, $reflected->getEndLine() - $reflected->getStartLine() + 1 );
	$source    = implode( '', $lines );
	$freeze_reads[] = array( substr_count( $source, 'WPCPM_People_Freeze::holds()' ), substr_count( $source, "class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds()" ) );
}
ck( 'the freeze is read only where the class is there: each read in the Notes fold and in the note handler is guarded by class_exists()', $freeze_reads, array( array( 1, 1 ), array( 1, 1 ) ) );

// ---- History
$audit = static function ( $kind, $message, array $data, $actor, $ground = 'manager' ) use ( $n_key ) {
	return WPCPM_Institution_Audit::record_enrollment( array( 'kind' => $kind, 'enrollment' => $n_key, 'ground' => $ground, 'message' => $message, 'data' => $data, 'actor' => $actor ) );
};
$audit( WPCPM_Institution_Audit::KIND_ENROLLMENT_IMPORTED, 'Made on the site.', array(), 7 );
$audit( WPCPM_Institution_Audit::KIND_ENROLLMENT_IMPORTED, 'Made on the site.', array(), 0, 'system' );
$audit( 'account_given', 'Given the student\'s account.', array(), 0, 'system' );
$audit( 'account_given', 'Given the student\'s account.', array(), 0, 'system' );
$audit( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'Moved from Enrolled to Dropped out.', array( 'from' => 'enrolled', 'note' => 'Asked by the school' ), 7 );
$audit( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'Moved from Enrolled to Graduated.', array( 'from' => 'enrolled', 'note' => 'Exam re-sit' ), 7 );
$audit( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'Moved from Enrolled to Pending graduation.', array( 'from' => 'enrolled', 'note' => 'Feedback form 3 was sent earlier; the daily run made the move.' ), 0, 'system' );
$audit( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, 'Mentor changed from ' . $m1 . ' to ' . $m2 . '.', array( 'mentor' => array( 'from' => $m1, 'to' => $m2 ) ), 999 );
$expected_history = array(
	array( 'Mentor changed from Źdźbło Łąkowe to Mentor Two.', 'A removed account' ),
	array( 'Moved from Enrolled to Pending graduation. Note: Feedback form 3 was sent earlier; the daily run made the move.', 'The site' ),
	array( 'Moved from Enrolled to Graduated. Note: Exam re-sit', 'Ana Admin' ),
	array( 'Moved from Enrolled to Dropped out. Note: Asked by the school', 'Ana Admin' ),
	array( 'Given the student\'s account.', 'The site' ),
	array( 'Given the student\'s account.', 'The site' ),
	array( 'Made on the site.', 'The site' ),
	array( 'Made on the site.', 'Ana Admin' ),
);
$entries131   = history_of( $n_key );
$history_html = draw( $n_key, 7, true );
$history_fold = fold_of( $history_html, 'History' );
$history_rows = null === $history_fold ? array() : list_rows( $history_fold['body'] );
ck(
	'History, in plain sentences, newest first: each move\'s note after " Note: ", both "Given the student\'s account." rows and both "Made on the site." rows, the mentor change by names, and who did it',
	array_map( static function ( $row ) { return array( $row['name'], $row['facts'][1] ?? '' ); }, $history_rows ),
	$expected_history
);
ck(
	'each row\'s moment is whole in a time element, the first fact',
	array( array_map( static function ( $row ) { return $row['facts'][0] ?? ''; }, $history_rows ), substr_count( null === $history_fold ? '' : $history_fold['body'], '<time datetime="' ) ),
	array( array_map( static function ( $entry ) { return WPCPM_Dates::moment( $entry['time'] ); }, $entries131 ), 8 )
);
ck( 'the fold has no second piece and is closed, with no cut line', array( fold_second( $history_html, 'History' ), null !== $history_fold && $history_fold['open'], false === strpos( $history_html, 'Showing the latest' ) ), array( null, false, true ) );
$mentor_two_id = WPCPM_Mentor_Records::find_by_key( $m2 );
$before_rename = recorded();
$GLOBALS['pmeta'][ $mentor_two_id ][ WPCPM_Mentor_Records::FIELDS['name'] ] = array( 'Zażółć Gęślą' );
$renamed_html = draw( $n_key, 7, true );
$renamed_rows = list_rows( fold_of( $renamed_html, 'History' )['body'] ?? '' );
ck( 'renaming the second mentor record changes the sentence, and the drawing writes nothing, anywhere', array( $renamed_rows[0]['name'] ?? '', recorded() === $before_rename, 1 === preg_match( '/Mentor Two/', $renamed_html ) ), array( 'Mentor changed from Źdźbło Łąkowe to Zażółć Gęślą.', true, false ) );
$GLOBALS['pmeta'][ $mentor_two_id ][ WPCPM_Mentor_Records::FIELDS['name'] ] = array( 'Mentor Two' );

// More than 50 rows, exactly 50, none, and a row that says nothing.
$cut_key = 'enrSITE0000000411';
$ex_key  = 'enrSITE0000000412';
$no_key  = 'enrSITE0000000413';
$mt_key  = 'enrSITE0000000414';
foreach ( array( $cut_key, $ex_key, $no_key, $mt_key ) as $extra_key ) {
	enroll( $extra_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => strtolower( $extra_key ) . '@example.org', 'mentor' => '' ) );
}
for ( $i = 1; $i <= 51; $i++ ) {
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => $cut_key, 'ground' => 'manager', 'message' => 'Move number ' . $i . '.', 'data' => array(), 'actor' => 7 ) );

	if ( $i <= 50 ) {
		WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => $ex_key, 'ground' => 'manager', 'message' => 'Move number ' . $i . '.', 'data' => array(), 'actor' => 7 ) );
	}
}
WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'something_odd', 'enrollment' => $mt_key, 'ground' => 'system', 'message' => '', 'data' => array( 'note' => 'Checked' ), 'actor' => 0 ) );
$cut_html = draw( $cut_key, 7, true );
$cut_rows = list_rows( fold_of( $cut_html, 'History' )['body'] ?? '' );
$ex_html  = draw( $ex_key, 7, false );
$no_html  = draw( $no_key, 7, true );
$mt_html  = draw( $mt_key, 7, true );
ck( '51 rows: the latest 50, newest first, and the muted line "Showing the latest 50."', array( count( $cut_rows ), $cut_rows[0]['name'] ?? '', $cut_rows[49]['name'] ?? '', substr_count( $cut_html, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Showing the latest 50.</p>' ) ), array( 50, 'Move number 51.', 'Move number 2.', 1 ) );
ck( '50 rows are all drawn with no cut line', array( count( list_rows( fold_of( $ex_html, 'History' )['body'] ?? '' ) ), false === strpos( $ex_html, 'Showing the latest' ) ), array( 50, true ) );
ck( 'no row: "Nothing has been recorded for this student yet." and no list', array( substr_count( $no_html, '<p class="wpcpm-ui-list__empty">Nothing has been recorded for this student yet.</p>' ), 0 === substr_count( fold_of( $no_html, 'History' )['body'] ?? '', '<ul class="wpcpm-ui-list' ) ), array( 1, true ) );
ck( 'a row with no sentence of its own reads "Something was recorded for this student." with its note after it', array_map( static function ( $row ) { return $row['name']; }, list_rows( fold_of( $mt_html, 'History' )['body'] ?? '' ) ), array( 'Something was recorded for this student. Note: Checked' ) );

// ---- Feedback
$rated   = array(
	'F1 - What helped you most in getting started?' => "The course.\nThe mentor.",
	'F1 - Zz a column the form does not know'      => '<b>raw</b>',
	'F1 - How clear was choosing your contribution and project?' => 'Clear enough',
	'F1 - How easy was it to get started?'          => '5',
);
$sent_at = 1765000000;
$GLOBALS['pmeta'][ $n_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array( 'f1' => array( 'answers' => $rated, 'mentor' => $m1, 'time' => $sent_at ) ) );
$GLOBALS['pmeta'][ $n_id ][ WPCPM_Enrollments::FIELDS['access'] ]   = array( 'Sample need' );
$forms_f  = WPCPM_Student_Feedback::forms();
$not_sent = 'Not sent yet: ' . implode( ', ', array( $forms_f['f2']['title'], $forms_f['f3']['title'] ) ) . '.';
$fb_html  = draw( $n_key, 7, true );
$fb_off   = draw( $n_key, 7, false );
$fb_fold  = fold_of( $fb_html, 'Feedback' );
$fb_body  = null === $fb_fold ? '' : $fb_fold['body'];
ck( 'Feedback: the form\'s title as a heading, the second piece "1 form sent", the fold closed', array( fold_second( $fb_html, 'Feedback' ), 1 === substr_count( $fb_body, '<h4 class="wpcpm-ui-h">Getting started</h4>' ), null !== $fb_fold && $fb_fold['open'] ), array( '1 form sent', true, false ) );
$fb_table = preg_match( '#<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table"><caption class="screen-reader-text">([^<]*)</caption><tbody role="rowgroup">(.*?)</tbody></table>#s', $fb_body, $fb_found ) ? $fb_found : array( '', '', '' );
ck( 'the table\'s caption is the title alone, and the day it was sent is a row in view', array( html_entity_decode( $fb_table[1], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ), substr_count( $fb_body, 'Sent on' ), substr_count( $fb_table[2], 'Sent on ' . WPCPM_Dates::day( $sent_at ) ) ), array( 'Getting started', 1, 1 ) );
ck(
	'the answers in the form\'s question order under the question\'s own words, a column the form does not know under its column name, then the mentor by name',
	kv_rows( '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table"><tbody role="rowgroup">' . $fb_table[2] . '</tbody></table>' ),
	array(
		array( 'Getting started', 'Sent on ' . WPCPM_Dates::day( $sent_at ) ),
		array( 'How easy was it to get started?', '5' ),
		array( 'How clear was choosing your contribution and project?', 'Clear enough' ),
		array( 'What helped you most in getting started?', 'The course. The mentor.' ),
		array( 'F1 - Zz a column the form does not know', '<b>raw</b>' ),
		array( 'Mentor', 'Źdźbło Łąkowe' ),
	)
);
ck( 'an answer\'s line break is drawn: a break in the cell', array( false !== strpos( $fb_body, "The course.<br />\nThe mentor." ), 1 === substr_count( $fb_body, '<br />' ) ), array( true, true ) );
ck( 'an answer with markup is drawn escaped', array( false === strpos( $fb_body, '<b>raw</b>' ), false !== strpos( $fb_body, '&lt;b&gt;raw&lt;/b&gt;' ) ), array( true, true ) );
ck( 'an Enrolled student with the first form sent: one muted line names the forms the state asks and no other, "Not sent yet: Half way, Finishing up."', array( 1 === substr_count( $fb_body, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . htmlspecialchars( $not_sent, ENT_QUOTES ) . '</p>' ), 0 === strpos( $not_sent, 'Not sent yet: Half way, ' ), false === strpos( $fb_body, $forms_f['f4']['title'] ) ), array( true, true, true ) );
$asked_titles = static function ( $key ) use ( $forms_f ) {
	return array_map( static function ( $form ) use ( $forms_f ) { return $forms_f[ $form ]['title']; }, WPCPM_Student_Feedback::forms_for( array(), $key ) );
};
$GLOBALS['people_on_site'] = true;
ck( 'the line follows the survey\'s own rule: the forms asked of an Enrolled student and of a Dropped out one, as the survey class answers them', array( $asked_titles( $n_key ), $asked_titles( 'enrSITE0000000402' ) ), array( array( 'Getting started', 'Half way', 'Finishing up' ), array( $forms_f['f4']['title'] ) ) );
$drift_n = 570;
$drift   = array();
foreach ( array_keys( WPCPM_Enrollment_States::states() ) as $drift_state ) {
	$drift_key  = 'enrSITE0000000' . $drift_n++;
	$drift_open = WPCPM_Enrollment_States::is_current( $drift_state ) ? '1' : '';
	enroll( $drift_key, 0, array( 'name' => 'Pădure Înaltă', 'email' => 'padure.' . $drift_state . '@example.org', 'state' => $drift_state, 'current' => $drift_open, 'mentor' => '' ) );
	$drift_body = fold_of( draw( $drift_key, 7, true ), 'Feedback' )['body'] ?? null;
	$GLOBALS['people_on_site'] = true;
	$drift_want = 'Not sent yet: ' . implode( ', ', $asked_titles( $drift_key ) ) . '.';
	$drift[ $drift_state ] = null === $drift_body ? 'no fold' : ( false !== strpos( $drift_body, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . htmlspecialchars( $drift_want, ENT_QUOTES ) . '</p>' ) ? 'agree' : 'differ: ' . $drift_want );
}
ck( 'for every state the card draws, the "Not sent yet" line names the forms the survey class asks of that state, and no other', array_values( array_unique( $drift ) ), array( 'agree' ) );
ck( 'the states looked at are all the states there are', array_keys( $drift ), array_keys( WPCPM_Enrollment_States::states() ) );
$dropped_fb   = draw( 'enrSITE0000000402', 7, true );
$dropped_body = fold_of( $dropped_fb, 'Feedback' )['body'] ?? '';
ck( 'a Dropped out student is told only the leaving form is not sent yet: "Not sent yet: ' . $forms_f['f4']['title'] . '."', array( 1 === substr_count( $dropped_body, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Not sent yet: ' . htmlspecialchars( $forms_f['f4']['title'], ENT_QUOTES ) . '.</p>' ), false === strpos( $dropped_body, $forms_f['f1']['title'] ), false === strpos( $dropped_body, $forms_f['f2']['title'] ) ), array( true, true, true ) );
$GLOBALS['pmeta'][ $eb_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array( 'f4' => array( 'answers' => array( 'F4 - Why did you leave?' => 'Moved away' ), 'mentor' => '', 'time' => 0 ) ) );
$dropped_sent = fold_of( draw( 'enrSITE0000000402', 7, true ), 'Feedback' )['body'] ?? '';
ck( 'a Dropped out student who sent the leaving form has no "Not sent yet" line, though the stage forms were never sent', array( false === strpos( $dropped_sent, 'Not sent yet' ), false !== strpos( $dropped_sent, 'Moved away' ) ), array( true, true ) );
$GLOBALS['pmeta'][ $eb_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array() );
ck( 'the same in both modes', fold_of( $fb_off, 'Feedback' ), $fb_fold );
ck( 'the accessibility needs the post holds are in no drawing for a reader the site has no account of, in either mode', array( false === strpos( $fb_html, 'Sample need' ), false === strpos( $fb_off, 'Sample need' ), false === strpos( $card_source, "['access']" ) ), array( true, true, true ) );
$GLOBALS['pmeta'][ $n_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array(
	'f1'    => array( 'answers' => array( 'F1 - How easy was it to get started?' => '3' ), 'mentor' => 'mntSITE0000000777', 'time' => 0 ),
	'f50h'  => array( 'answers' => array( 'Fifty - Hours were enough' => 'Yes' ), 'mentor' => '', 'time' => 0 ),
	'older' => array( 'answers' => array( 'Old column' => 'Fine' ), 'mentor' => '', 'time' => 0 ),
	'f3'    => array(),
) );
$fb2_html = draw( $n_key, 7, true );
$fb2_body = fold_of( $fb2_html, 'Feedback' )['body'] ?? '';
preg_match_all( '#<h4 class="wpcpm-ui-h">([^<]*)</h4>#', $fb2_body, $fb2_heads );
ck( 'three forms sent: the form\'s own first, then f50h and older; a form with no title of its own is named in words, never by its key; a mentor no record holds is drawn as the key; no time, no "Sent on"; an empty entry is not sent', array( fold_second( $fb2_html, 'Feedback' ), $fb2_heads[1], false !== strpos( $fb2_body, 'mntSITE0000000777' ), false === strpos( $fb2_body, 'Sent on' ), false !== strpos( $fb2_body, 'Not sent yet: ' . $forms_f['f2']['title'] . ', ' . $forms_f['f3']['title'] . '.' ) ), array( '3 forms sent', array( 'Getting started', 'The 50-hour track&#039;s form', 'The forms from before the website' ), true, true, true ) );
$GLOBALS['pmeta'][ $n_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array() );
$fb3_html = draw( $n_key, 7, true );
ck( 'no form sent: "0 forms sent" and the three stage forms named as not sent yet, never the leaving form', array( fold_second( $fb3_html, 'Feedback' ), false !== strpos( fold_of( $fb3_html, 'Feedback' )['body'] ?? '', 'Not sent yet: ' . $forms_f['f1']['title'] . ', ' . $forms_f['f2']['title'] . ', ' . $forms_f['f3']['title'] . '.' ) ), array( '0 forms sent', true ) );
$GLOBALS['pmeta'][ $n_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array( 'f1' => array( 'answers' => array( 'F1 - How easy was it to get started?' => '4', 'F1 - Zz a column the form does not know' => "  \n ", 'F1 - Zy another one' => array( '', ' ' ) ), 'mentor' => '', 'time' => 0 ) ) );
$fb_blank = draw( $n_key, 7, true );
preg_match( '#<tbody[^>]*>.*?</tbody>#s', fold_of( $fb_blank, 'Feedback' )['body'] ?? '', $blank_body );
ck( 'an empty answer, a blank one and a list of blanks are drawn as no row', kv_rows( '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table">' . ( $blank_body[0] ?? '' ) . '</table>' ), array( array( 'How easy was it to get started?', '4' ) ) );
$GLOBALS['pmeta'][ $n_id ][ WPCPM_Enrollments::FIELDS['feedback'] ] = array( array( 'f1' => array( 'answers' => $rated, 'mentor' => $m1, 'time' => $sent_at ) ) );

// ---- Earlier enrollments
$earlier_html = draw( $n_key, 7, true );
$earlier_off  = draw( $n_key, 7, false );
$earlier_fold = fold_of( $earlier_html, 'Earlier enrollments' );
$earlier_rows = null === $earlier_fold ? array() : list_rows( $earlier_fold['body'] );
ck(
	'Earlier enrollments: the account\'s other live enrollments and the one held by its address, newest start first and the one with none last; this one never; each named by its track, linked to its own card, with its state, its school and its start',
	$earlier_rows,
	array(
		array( 'name' => 'Track A Label', 'href' => $students_url . 'enrSITE0000000402', 'tag' => 'Dropped out', 'facts' => array( 'School A', 'Started January 15, 2026' ), 'note' => '' ),
		array( 'name' => 'Track B Row', 'href' => $students_url . 'enrSITE0000000401', 'tag' => 'Graduated', 'facts' => array( 'School B', 'Started September 1, 2025' ), 'note' => '' ),
		array( 'name' => 'Track A Label', 'href' => $students_url . 'enrSITE0000000403', 'tag' => 'Paused', 'facts' => array(), 'note' => '' ),
	)
);
ck( 'the second piece says "3 enrollments", in both modes, and the fold is closed', array( fold_second( $earlier_html, 'Earlier enrollments' ), fold_second( $earlier_off, 'Earlier enrollments' ), null !== $earlier_fold && $earlier_fold['open'], fold_of( $earlier_off, 'Earlier enrollments' ) === $earlier_fold ), array( '3 enrollments', '3 enrollments', false, true ) );
ck( 'a removed enrollment and another person\'s are not listed, and this card is not linked from itself', array( false === strpos( $earlier_html, 'enrSITE0000000404' ), false === strpos( $earlier_html, 'enrSITE0000000405' ), false === strpos( $earlier_fold['body'] ?? '', '"' . $students_url . $n_key . '"' ) ), array( true, true, true ) );
$lonely_html = draw( $cut_key, 7, true );
$lonely_fold = fold_of( $lonely_html, 'Earlier enrollments' );
ck( 'a person with no other enrollment: "No other enrollment." and "0 enrollments"', array( fold_second( $lonely_html, 'Earlier enrollments' ), substr_count( null === $lonely_fold ? '' : $lonely_fold['body'], '<p class="wpcpm-ui-list__empty">No other enrollment.</p>' ) ), array( '0 enrollments', 1 ) );
$one_html = draw( 'enrSITE0000000402', 7, true );
ck( 'a card held by an address leads to the person\'s account-held enrollments, the account being the one that holds that address: all three of the account\'s, newest start first, none of them this card', array( fold_second( $one_html, 'Earlier enrollments' ), array_map( static function ( $row ) { return $row['href']; }, list_rows( fold_of( $one_html, 'Earlier enrollments' )['body'] ?? '' ) ) ), array( '3 enrollments', array( $students_url . $n_key, $students_url . 'enrSITE0000000401', $students_url . 'enrSITE0000000403' ) ) );

// An address-held card whose person has an account with one enrollment that records no track: it is named "Not recorded".
$GLOBALS['users'][135] = new WP_User( 135, 'lead.person@example.org' );
$lead_a                = enroll( 'enrSITE0000000431', 135, array( 'name' => 'Pădure Înaltă', 'email' => 'lead.person@example.org', 'track' => '', 'status' => '', 'start' => '2026-08-01', 'institution' => '', 'mentor' => '' ) );
$lead_b                = enroll( 'enrSITE0000000432', 0, array( 'name' => 'Pădure Înaltă', 'email' => 'lead.person@example.org', 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'start' => '2025-08-01', 'institution' => '', 'mentor' => '' ) );
$lead_html             = draw( 'enrSITE0000000432', 7, true );
ck( 'an earlier enrollment that records no track is named "Not recorded", never by its key', array_map( static function ( $row ) { return array( $row['name'], $row['href'] ); }, list_rows( fold_of( $lead_html, 'Earlier enrollments' )['body'] ?? '' ) ), array( array( 'Not recorded', $students_url . 'enrSITE0000000431' ) ) );

// A card held by an address takes the account the database finds only when that account's address is the card's address exactly, in lowercase, and it is no Administrator's.
$GLOBALS['users'][151] = new WP_User( 151, 'jose.other@example.org' );
enroll( 'enrSITE0000000551', 151, array( 'name' => 'Jose Other', 'email' => 'jose.other@example.org', 'track' => 'track-b', 'status' => 'Track B Status', 'state' => WPCPM_Enrollment_States::GRADUATED, 'current' => '', 'start' => '2025-03-01', 'mentor' => '' ) );
enroll( 'enrSITE0000000552', 0, array( 'name' => 'José Other', 'email' => 'josé.other@example.org', 'mentor' => '' ) );
$accent_html = draw( 'enrSITE0000000552', 7, true );
ck( 'an address that only an accent tells from another person\'s account finds none of that account\'s enrollments', array( fold_second( $accent_html, 'Earlier enrollments' ), list_rows( fold_of( $accent_html, 'Earlier enrollments' )['body'] ?? '' ) ), array( '0 enrollments', array() ) );
$GLOBALS['users'][152] = new WP_User( 152, 'Case.Person@Example.org' );
enroll( 'enrSITE0000000553', 152, array( 'name' => 'Case Person', 'email' => 'case.person@example.org', 'start' => '2026-07-01', 'mentor' => '' ) );
enroll( 'enrSITE0000000554', 0, array( 'name' => 'Case Person', 'email' => 'case.person@example.org', 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'current' => '', 'start' => '2025-07-01', 'mentor' => '' ) );
ck( 'an account whose address is the card\'s address in another letter case is the person\'s: its enrollment is listed', array_map( static function ( $row ) { return $row['href']; }, list_rows( fold_of( draw( 'enrSITE0000000554', 7, true ), 'Earlier enrollments' )['body'] ?? '' ) ), array( $students_url . 'enrSITE0000000553' ) );
$GLOBALS['users'][153] = new WP_User( 153, 'carl.admin@example.org' );
$GLOBALS['manage']     = array( 7, 153 );
enroll( 'enrSITE0000000555', 153, array( 'name' => 'Carl Admin', 'email' => 'other.address@example.org', 'start' => '2024-01-01', 'state' => WPCPM_Enrollment_States::GRADUATED, 'current' => '', 'mentor' => '' ) );
enroll( 'enrSITE0000000556', 0, array( 'name' => 'Carl Admin', 'email' => 'carl.admin@example.org', 'mentor' => '' ) );
$admin_html = draw( 'enrSITE0000000556', 7, true );
unset( $GLOBALS['manage'] );
ck( 'an address that is an Administrator\'s account\'s leads to none of that account\'s enrollments', array( fold_second( $admin_html, 'Earlier enrollments' ), list_rows( fold_of( $admin_html, 'Earlier enrollments' )['body'] ?? '' ) ), array( '0 enrollments', array() ) );

// ---- Where the folds stand in the card
$folds_site = folds_of( $site131 );
ck(
	'site mode: the run of folds is one list inside the item article, after the Decide area and before the article closes; four items, each holding one fold',
	array( 1 === substr_count( $site131, '<ul class="wpcpm-ui-folds"' ), substr_count( $folds_site, '<li class="wpcpm-ui-folds__item">' ), substr_count( $folds_site, '<details' ), strpos( $site131, '<ul class="wpcpm-ui-folds"' ) > strpos( $site131, '<div class="wpcpm-ui-decide"' ), '</ul></article>' === substr( $site131, -strlen( '</ul></article>' ) ), strpos( $site131, '</article>' ) > strpos( $site131, '<ul class="wpcpm-ui-folds"' ) ),
	array( true, 4, 4, true, true, true )
);
ck( 'with the setting off the run follows the table, in the article, three items', array( 1 === substr_count( $off131, '</table><ul class="wpcpm-ui-folds" role="list"><li class="wpcpm-ui-folds__item">' ), '</ul></article>' === substr( $off131, -strlen( '</ul></article>' ) ), substr_count( folds_of( $off131 ), '<li class="wpcpm-ui-folds__item">' ) ), array( true, true, 3 ) );
ck( 'nothing of the card stands outside the article but the head, the messages, the outcome and the read-only line', array( 1 === preg_match( '#^' . preg_quote( $top( 'Administrator Dashboard' ), '#' ) . '<h2 class="wpcpm-head__title" id="wpcpm-enrollment-record-title">[^<]+</h2><p class="wpcpm-ui-item__facts">.*?</p></div></header>' . preg_quote( $marker . $article, '#' ) . '#', $site131 ), 1 === substr_count( $site131, '</article>' ), '</article>' === substr( $site131, -strlen( '</article>' ) ) ), array( true, true, true ) );
ck( 'an enrollment the record does not hold, and a removed one, draw no fold', array( substr_count( draw( 'abc', 7, true ), 'wpcpm-ui-fold' ), substr_count( draw( $e7, 7, true ), 'wpcpm-ui-fold' ) ), array( 0, 0 ) );

// ------------------------------------------------------------------ layout
echo "--- layout\n";
if ( function_exists( 'wpcpm_layout_keep' ) && class_exists( 'WPCPM_Enrollment_Card' ) ) {
	save( $e1, array( 'start' => '2026-02-30' ) );
	$open_form = draw( $e1, 7, true, true, true );
	$open_fold = fold_of( $open_form, 'Change the details' );
	ck( 'the kept layout case holds the form, with the fold open', array( substr_count( $open_form, '<form' ), null !== $open_fold && $open_fold['open'] ), array( 2 + substr_count( decide_of( $open_form ), '<form' ), true ) );
	ck( 'the three kept Decide cases each hold their one open panel', array( substr_count( draw( $case_key['waiting'], 7, true, true, false, array( 'wpcpm_decide' => 'enroll' ) ), 'data-wpcpm-open' ), substr_count( draw( $case_key['enrolled'], 7, true, true, false, array( 'wpcpm_decide' => 'drop_out' ) ), 'data-wpcpm-open' ), substr_count( draw( $case_key['dropped'], 7, true, true, false, array( 'wpcpm_decide' => 'reopen' ) ), 'data-wpcpm-open' ) ), array( 1, 1, 1 ) );
	foreach ( array(
		'enrolled, in site mode, Change the details open' => $open_form,
		'waiting for a decision, Enroll open'             => draw( $case_key['waiting'], 7, true, true, false, array( 'wpcpm_decide' => 'enroll' ) ),
		'enrolled, Drop out open'                         => draw( $case_key['enrolled'], 7, true, true, false, array( 'wpcpm_decide' => 'drop_out' ) ),
		'dropped out, Reopen open'                        => draw( $case_key['dropped'], 7, true, true, false, array( 'wpcpm_decide' => 'reopen' ) ),
		'site mode, all four folds open'                  => open_folds( draw( $n_key, 7, true ) ),
		'the setting off, three folds open'               => open_folds( draw( $n_key, 7, false ) ),
		'enrolled, the setting off'                       => draw( $e1, 7, false ),
		'dropped out'                                     => draw( $e3, 7, false ),
		'not found'                                       => draw( 'abc', 7, false ),
	) as $name => $html ) {
		wpcpm_layout_keep( 'Enrollment card: ' . $name, $html, 'administrator/students' );
	}
}

// ==================================================================== The look under the person's lock reads past the request's copies
$GLOBALS['manage'] = array( 7 );
WPCPM_People_Privacy::$erasing_post = null;

// The copies on: the erasure is another request's, played between the note's first read and its lock.
wpcpm_test_new_request( true );
$copies_e_key = 'enrSITE0000008901';
$copies_e_id  = enroll( $copies_e_key, 0, array( 'email' => 'copies.erase@example.org', 'mentor' => '' ) );
$GLOBALS['copies_erase'] = null;
$GLOBALS['wpdb']->take_hook = static function () use ( $copies_e_id ) {
	$GLOBALS['copies_erase'] = wpcpm_test_other_request(
		static function () use ( $copies_e_id ) {
			return wpcpm_test_erase_marked( 'WPCPM_Enrollments', $copies_e_id, 7 );
		}
	);
};
$copies_e = note_press( $copies_e_key, 'Words about the call.' );
$GLOBALS['wpdb']->take_hook = null;
wpcpm_test_new_request( false );
ck( 'another request erases between the first read and the lock (copies on): "has been erased", no note', array( is_array( $GLOBALS['copies_erase'] ), $copies_e['text'], count( notes_of( $copies_e_key ) ) ), array( true, 'Nothing was saved: this student\'s personal data has been erased.', 0 ) );

// The same with an account-held record whose account is changed by another request between the first read and the lock.
wpcpm_test_new_request( true );
$GLOBALS['users'][181] = new WP_User( 181, 'copies.first@example.org' );
$GLOBALS['users'][182] = new WP_User( 182, 'copies.second@example.org' );
$copies_m_key = 'enrSITE0000008902';
$copies_m_id  = enroll( $copies_m_key, 181, array( 'email' => 'copies.first@example.org', 'mentor' => '' ) );
$GLOBALS['wpdb']->take_hook = static function () use ( $copies_m_id ) {
	wpcpm_test_other_request(
		static function () use ( $copies_m_id ) {
			$GLOBALS['posts'][ $copies_m_id ]->post_author = '182';
		}
	);
};
$copies_m = note_press( $copies_m_key, 'Words about the visit.' );
$GLOBALS['wpdb']->take_hook = null;
wpcpm_test_new_request( false );
ck( 'another request moves the record to another account between the first read and the lock (copies on): the lock sentence, no note', array( $copies_m['text'], count( notes_of( $copies_m_key ) ) ), array( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 0 ) );

// ==================================================================== The account an address leads to: a trailing space, an Administrator by the role alone
$GLOBALS['manage'] = array( 7 );
$GLOBALS['users'][183] = new WP_User( 183, 'trail.q@example.org ' );
enroll( 'enrSITE0000008911', 183, array( 'email' => 'trail.q@example.org', 'state' => WPCPM_Enrollment_States::GRADUATED, 'current' => '', 'mentor' => '' ) );
enroll( 'enrSITE0000008912', 0, array( 'email' => 'trail.q@example.org', 'mentor' => '' ) );
$lead_pad = draw( 'enrSITE0000008912', 7, true );
ck( 'an account whose address only a trailing space tells from the card\'s is not taken', fold_second( $lead_pad, 'Earlier enrollments' ), '0 enrollments' );
$GLOBALS['users'][184] = new WP_User( 184, 'role.alone@example.org' );
$GLOBALS['users'][184]->roles = array( 'administrator' );
enroll( 'enrSITE0000008913', 184, array( 'email' => 'role.alone@example.org', 'state' => WPCPM_Enrollment_States::GRADUATED, 'current' => '', 'mentor' => '' ) );
enroll( 'enrSITE0000008914', 0, array( 'email' => 'role.alone@example.org', 'mentor' => '' ) );
$lead_role = draw( 'enrSITE0000008914', 7, true );
ck( 'an account that is an Administrator\'s by the role alone is not taken', fold_second( $lead_role, 'Earlier enrollments' ), '0 enrollments' );

// ==================================================================== An erased student: nothing is sent, and the card says so
$erased_card = static function ( $n, array $over = array() ) use ( $m1 ) {
	$key = 'enrSITE00000092' . $n;
	enroll( $key, 0, array_merge( array( 'name' => 'Erased', 'email' => '', 'username' => '', 'mentor' => $m1, 'institution' => 'recSCH00000000003' ), $over ) );
	return $key;
};
$gone_a = $erased_card( '01' );
$area_a = decide_of( draw( $gone_a, 7, true ) );
$pane_a = decide_panels( $area_a );
ck( 'an erased student: no button sends the welcome', in_array( 'welcome', array_column( decide_buttons( $area_a ), 3 ), true ) || false !== strpos( $area_a, 'handle_welcome' ) || false !== strpos( $area_a, 'wpcpm_enrollment_welcome' ), false );
ck(
	'an erased student: the panels of Graduate, Drop out and Not continuing say nobody is emailed',
	array( substr_count( $pane_a['graduate']['body'], 'Nobody is emailed.' ), substr_count( $pane_a['drop_out']['body'], 'Nobody is emailed. The note stays here and is sent to nobody.' ), substr_count( $pane_a['not_continuing']['body'], 'Nobody is emailed. The note is sent to nobody.' ) ),
	array( 1, 1, 1 )
);
$GLOBALS['mails'] = array();
$sent_a = press( 'handle_welcome', $gone_a, array() );
$left_a = press_move( $gone_a, 'drop_out', array( 'reason' => 'Withdrew' ) );
$gone_b = $erased_card( '02' );
$grad_b = press_move( $gone_b, 'graduate', array( 'graduates_on' => gmdate( 'Y-m-d' ) ) );
$gone_c = $erased_card( '03' );
$ahead  = gmdate( 'Y-m-d', time() + 3 * DAY_IN_SECONDS );
$plan_c = press_move( $gone_c, 'graduate', array( 'graduates_on' => $ahead ) );
ck(
	'an erased student: a stale page\'s welcome, a leaving and a graduation each say what happened, a later graduation day is refused, and no email goes',
	array( $sent_a['text'], $left_a['text'], $grad_b['text'], $plan_c['text'], mails_of() ),
	array(
		'Nothing was sent: this student\'s personal data has been erased.',
		'The student is recorded as dropped out. Nobody is emailed.',
		'The student is graduated. Nobody is emailed.',
		'Nothing was changed: the record refused the change.',
		array(),
	)
);
$back_a = decide_of( draw( $gone_a, 7, true ) );
ck( 'an erased student: Reopen promises no welcome email', array( false !== strpos( $back_a, 'Nobody is emailed. The student' ), false !== strpos( $back_a, 'welcome email is sent' ) ), array( true, false ) );

// ------------------------------------------------------------------ the invitation (1.123.140)
echo "--- the invitation\n";
$bare_card = draw( $e1, 7, true );
// The invitations of the Students view, told what to answer; its own suite is bin/test-student-invites.php. Declared only
// here, so that everything above draws the card without it.
if ( ! class_exists( 'WPCPM_Student_Invites' ) ) {
	class WPCPM_Student_Invites {
		public static function messages( $choice ) { echo '<!--invited-->'; }
		public static function words( $id ) { $GLOBALS['invite_asked'][] = $id; return $GLOBALS['invite_line']; }
		public static function decision( $id, $here ) { $GLOBALS['invite_asked'][] = array( $id, $here ); return $GLOBALS['invite_form']; }
	}
}
$GLOBALS['invite_asked'] = array();
$GLOBALS['invite_line']  = '<b>Never</b>';
$GLOBALS['invite_form']  = array( 'key' => 'invite', 'label' => 'Send invite', 'kind' => 'secondary', 'confirm' => 'Send it?', 'form_attrs' => array( 'method' => 'post' ), 'hidden' => static function () { echo '<i>posts</i>'; } );
$with                    = draw( $e1, 7, true );
ck( 'the row Invitation sent, for the student\'s account, comes right after the welcome email', array( $GLOBALS['invite_asked'][0], false === strpos( $bare_card, 'Invitation sent' ), 1 === preg_match( '#Welcome email.*?</tr><tr[^>]*><th[^>]*>Invitation sent</th><td[^>]*><b>Never</b></td></tr>#s', $with ), substr_count( $with, '<!--invited-->' ) ), array( 101, true, true, 1 ) );
ck( 'its button stands in Decide with the others, after them and before the red ones, and comes back to this card', array( $GLOBALS['invite_asked'][1], decide_labels( $with ) ), array( array( 101, 'https://example.org/administrator-dashboard/?wpcpm_view=students&wpcpm_enrollment=' . $e1 ), array_merge( array_diff( decide_labels( $bare_card ), $red = array( 'Drop out', 'Not continuing', 'Did not complete' ) ), array( 'Send invite' ), array_values( array_intersect( decide_labels( $bare_card ), $red ) ) ) ) );
$GLOBALS['invite_form'] = array();
$GLOBALS['invite_line'] = '';
ck( 'no row for a student with no account, and none while the site does not keep the record', array( false === strpos( draw( $e1, 7, true ), 'Invitation sent' ), ( static function () use ( $e1 ) { $GLOBALS['invite_line'] = 'x'; return false === strpos( draw( $e1, 7, false ), 'Invitation sent' ); } )() ), array( true, true ) );

// ------------------------------------------------------------------ several students at once (1.123.140)
echo "--- several students at once\n";
$bulk_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk.php';
ck( 'the engine is built', file_exists( $bulk_file ), true );

if ( file_exists( $bulk_file ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk.php';
	require_once $bulk_file;
	if ( ! function_exists( 'wp_generate_password' ) ) {
		function wp_generate_password( $length = 12, $special = true ) { return substr( str_repeat( bin2hex( random_bytes( 16 ) ), 4 ), 0, $length ); }
	}

	/** The page after a press is another request: it remembers nothing this one took. */
	function another_page() {
		$memory = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
		if ( PHP_VERSION_ID < 80100 ) {
			$memory->setAccessible( true );
		}
		$memory->setValue( null, array() );
	}
	/** A press for several: the draft made and read on the next page, then carried out. */
	function several( $action, array $keys, array $typed = array(), $seconds = 60, $between = null, $listed = null ) {
		as_admin( 7, false );
		$GLOBALS['people_on_site'] = true;
		$id = WPCPM_Students_Bulk::draft( $action, $keys );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		another_page();
		if ( $between ) {
			$between();
		}
		$done = WPCPM_Students_Bulk::press( $id, $listed ?? $keys, $typed, get_current_user_id(), $seconds );
		another_page();
		$done['again'] = WPCPM_Students_Bulk::drafted( $done['id'] );
		return $done;
	}
	/** Of what was done: each name with the state it has now and whether an email went. */
	function done_of( array $out ) {
		return array_map( static function ( $one ) { return $one['name'] . ' ' . $one['state'] . ( $one['mailed'] ? ' mailed' : '' ) . ( '' !== $one['on'] ? ' on ' . $one['on'] : '' ); }, $out['done'] );
	}

	$GLOBALS['emails_on'] = true;
	$states_offered = array();
	foreach ( array_keys( WPCPM_Enrollment_States::states() ) as $one_state ) {
		$states_offered[ $one_state ] = implode( ' ', WPCPM_Enrollment_Card::for_state( $one_state ) );
	}
	ck( 'what each state offers, by the state alone; a closed one can only be reopened', array_values( array_unique( $states_offered ) ), array( 'enroll not_continuing spam', 'graduate pause pending welcome drop_out not_continuing failed', 'resume drop_out not_continuing', 'graduate back', 'reopen' ) );
	ck( 'every one of them is an action of the bar, and so are the two invitations', array_diff( array_merge( array( 'invite', 'resend' ), explode( ' ', implode( ' ', array_filter( $states_offered ) ) ) ), array_keys( WPCPM_Students_Bulk::actions() ) ), array() );
	ck( 'none of the bar is filled: outlined, or red for the ones that end an enrollment', array_values( array_unique( array_column( WPCPM_Students_Bulk::actions(), 'kind' ) ) ), array( 'secondary', 'danger' ) );

	list( $ba, $ia ) = handler_case( '901', array( 'name' => 'Bulk Ada' ) );
	list( $bb, $ib ) = handler_case( '902', array( 'name' => 'Bulk Bob' ) );
	list( $bc, $ic ) = handler_case( '903', array( 'name' => 'Bulk Cid', 'state' => WPCPM_Enrollment_States::PAUSED ) );
	list( $bd, $idd ) = handler_case( '904', array( 'name' => 'Bulk Dan', 'state' => WPCPM_Enrollment_States::GRADUATED, 'current' => '', 'closed_from' => WPCPM_Enrollment_States::ENROLLED ) );
	$GLOBALS['mails'] = array();
	$out = several( 'pause', array( $ba, $bb, $bc, 'enrNOBODY00000001', $ba ) );
	ck( 'Pause: the two enrolled are paused, nobody is emailed, and the one paused already is left alone', array( done_of( $out ), array_column( $out['left_out'], 'names' ), array( state_of_card( $ia ), state_of_card( $ib ), state_of_card( $ic ) ), $GLOBALS['mails'], $out['refused'], $out['left'] ), array( array( 'Bulk Ada paused', 'Bulk Bob paused' ), array( array( 'Bulk Cid' ) ), array( 'paused', 'paused', 'paused' ), array(), array(), 0 ) );
	ck( 'each has a row of its own in the history, by the Administrator who pressed', array_map( static function ( $key ) { $rows = move_rows( $key ); $row = end( $rows ); return array( count( $rows ), (int) $row['actor'] === (int) $GLOBALS['uid'] ); }, array( $ba, $bb ) ), array( array( 1, true ), array( 1, true ) ) );
	ck( 'the draft is used up', $out['again'], null );

	$out = several( 'resume', array( $ba, $bb, $bc ) );
	ck( 'Resume brings the three back', done_of( $out ), array( 'Bulk Ada enrolled', 'Bulk Bob enrolled', 'Bulk Cid enrolled' ) );

	$out = several( 'graduate', array( $ba, $bb ), array( 'graduates_on' => '', 'note' => 'kept' ) );
	ck( 'a field that needs something: nothing is done, the page is drawn again with what was typed and why', array( $out['done'], $out['problems'], $out['again']['typed'], array_keys( $out['again']['rows'] ), state_of_card( $ia ) ), array( array(), array( 'graduates_on' => 'Choose a day.' ), array( 'graduates_on' => '', 'note' => 'kept' ), array( $ba, $bb ), 'enrolled' ) );
	$GLOBALS['mails'] = array();
	$out = several( 'graduate', array( $ba, $bb ), array( 'graduates_on' => $today, 'note' => 'Together' ) );
	ck( 'Graduate, today: both graduated and both emailed, each once', array( done_of( $out ), count( $GLOBALS['mails'] ) ), array( array( 'Bulk Ada graduated mailed', 'Bulk Bob graduated mailed' ), 2 ) );
	$out = several( 'graduate', array( $bc ), array( 'graduates_on' => $day_ahead ) );
	ck( 'on a later day: nobody moves and nobody is emailed yet, and the day is said', array( done_of( $out ), count( $GLOBALS['mails'] ) ), array( array( 'Bulk Cid enrolled on ' . $day_ahead ), 2 ) );

	list( $be, $ie ) = handler_case( '905', array( 'name' => 'Bulk Eve' ) );
	list( $bf, $iff ) = handler_case( '906', array( 'name' => 'Bulk Fay' ) );
	$GLOBALS['mails'] = array();
	$out = several( 'drop_out', array( $be, $bf ), array( 'reason' => '' ) );
	ck( 'Drop out asks for a reason first', array( $out['problems'], state_of_card( $ie ) ), array( array( 'reason' => 'Choose a reason.' ), 'enrolled' ) );
	$out = several( 'drop_out', array( $be, $bf ), array( 'reason' => WPCPM_Enrollment_Card::reasons()[0], 'note' => '' ), 0 );
	ck( 'out of time after the first: the rest stay to press again, with what was typed', array( done_of( $out ), $out['left'], array_keys( $out['again']['rows'] ), $out['again']['typed']['reason'], state_of_card( $iff ) ), array( array( 'Bulk Eve dropped_out mailed' ), 1, array( $bf ), WPCPM_Enrollment_Card::reasons()[0], 'enrolled' ) );
	$out = several( 'drop_out', array( $bf ), array( 'reason' => WPCPM_Enrollment_Card::reasons()[0] ), 60, static function () use ( $iff ) { $GLOBALS['pmeta'][ $iff ][ WPCPM_Enrollments::FIELDS['state'] ] = array( WPCPM_Enrollment_States::PAUSED ); } );
	ck( 'somebody else changed one while the page was open: it is left as it is, and named', array( $out['done'], array_values( $out['refused'] ), state_of_card( $iff ) ), array( array(), array( array( 'Bulk Fay' ) ), 'paused' ) );

	list( $bg, $ig ) = handler_case( '907', array( 'name' => 'Bulk Gus', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'registration' => array( 'Requested track' => 'Track A Label' ), 'status' => '', 'start' => '' ) );
	list( $bh, $ih ) = handler_case( '908', array( 'name' => 'Bulk Hal', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'registration' => array( 'Requested track' => 'Track A Label' ), 'start' => '2026-10-05', 'mentor' => $m2 ) );
	list( $bi, $ii ) = handler_case( '909', array( 'name' => 'Bulk Ida', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => '', 'status' => '' ) );
	$GLOBALS['mails'] = array();
	$out = several( 'enroll', array( $bg, $bh, $bi ), array( 'mentor' => '', 'start' => '', 'welcome' => '' ) );
	ck( 'Enroll keeps each student\'s own track, mentor and start date; one with no start date starts today; one with no track is left out', array( done_of( $out ), array_column( $out['left_out'], 'names' ), array( stored_of( $ig )['track'], stored_of( $ig )['start'], stored_of( $ig )['mentor'] ), array( stored_of( $ih )['start'], stored_of( $ih )['mentor'] ), state_of_card( $ii ) ), array( array( 'Bulk Gus enrolled', 'Bulk Hal enrolled mailed' ), array( array( 'Bulk Ida' ) ), array( 'track-a', $today, '' ), array( '2026-10-05', $m2 ), 'registered' ) );
	$out = several( 'welcome', array( $bg, $bh ) );
	ck( 'the welcome email goes to the one who has not had it', array( done_of( $out ), array_column( $out['left_out'], 'names' ) ), array( array( 'Bulk Gus enrolled mailed' ), array( array( 'Bulk Hal' ) ) ) );
	list( $bj, $ij ) = handler_case( '910', array( 'name' => 'Bulk Joy', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'registration' => array( 'Requested track' => 'Track A Label' ) ) );
	$out = several( 'enroll', array( $bj ), array( 'mentor' => $m5, 'start' => '2026-13-45', 'welcome' => '' ) );
	ck( 'a start date that is no day is refused for all', array( $out['problems'], state_of_card( $ij ) ), array( array( 'start' => 'Write the date as a day of the calendar.' ), 'registered' ) );
	$out = several( 'enroll', array( $bj ), array( 'mentor' => $m5, 'start' => '2026-11-02', 'welcome' => '' ) );
	list( $bk, $ik ) = handler_case( '911', array( 'name' => 'Bulk Kit', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a' ) );
	$unsaid = several( 'enroll', array( $bk ), array( 'mentor' => '', 'start' => '', 'welcome' => '' ) );
	ck( 'one whose track nobody is on record for is left out as well: a person chooses it on the student\'s own page', array( done_of( $unsaid ), array_column( $unsaid['left_out'], 'names' ), state_of_card( $ik ) ), array( array(), array( array( 'Bulk Kit' ) ), 'registered' ) );
	ck( 'a mentor and a day given to all are theirs', array( done_of( $out ), stored_of( $ij )['mentor'], stored_of( $ij )['start'] ), array( array( 'Bulk Joy enrolled mailed' ), $m5, '2026-11-02' ) );

	$out = several( 'reopen', array( $bd ), array( 'why' => 'Closed by mistake' ) );
	ck( 'Reopen brings a graduate back to the state before', done_of( $out ), array( 'Bulk Dan enrolled' ) );
	ck( 'nobody selected, and an action that is none', array( several( 'pause', array( 'x' ) )->get_error_message(), several( 'erase', array( $ba ) )->get_error_code() ), array( 'Select at least one student first.', 'wpcpm_bulk_action' ) );
	ck( 'a draft is its Administrator\'s alone', ( static function () use ( $bd ) { as_admin( 7, false ); $id = WPCPM_Students_Bulk::draft( 'pause', array( $bd ) ); another_page(); $mine = WPCPM_Students_Bulk::drafted( $id ); as_admin( 7, false ); another_page(); return array( is_array( $mine ), WPCPM_Students_Bulk::drafted( $id ), WPCPM_Students_Bulk::drafted( '' ) ); } )(), array( true, null, null ) );
}

echo "\n=== Registration answers (WPCredits#353) ===\n";
/** The rows of the registration's answers as the card draws them: question => answer, tags taken out, a line break as " / ". */
function registration_rows( $html ) {
	$fold = fold_of( $html, 'Registration answers' );
	$rows = array();
	preg_match_all( '#<tr[^>]*>\s*<th[^>]*>(.*?)</th>\s*<td[^>]*>(.*?)</td>#s', null === $fold ? '' : $fold['body'], $found, PREG_SET_ORDER );
	foreach ( $found as $row ) { $rows[ html_entity_decode( strip_tags( $row[1] ), ENT_QUOTES ) ] = html_entity_decode( strip_tags( str_replace( "<br />\n", ' / ', $row[2] ) ), ENT_QUOTES ); }
	return $rows;
}
$q_access = 'Do you have any accessibility needs we should be aware of?';
$asked    = array( 'Department / Area of Study', 'Total Expected Hours (Approximate)', 'Languages You Speak', 'Preferred Language', $q_access );
$imported = array( 'Your field of study' => 'Design & <b>Arts</b>', 'Total hours' => '150', 'Languages' => 'Polish, English', 'Prefered language' => 'Polish', 'English and proactivity acceptance' => '1', 'Privacy Policy Compliance' => '1', 'Site import key' => 'KEY-NOT-FOR-SHOW' );
enroll( 'enrSITE0000000951', 0, array( 'name' => 'Rae Example', 'email' => 'rae@example.org', 'state' => WPCPM_Enrollment_States::REGISTERED, 'registration' => $imported, 'access' => "Large print\n<i>please</i>" ) );
// Drawn by an account that is one: the needs' reader looks the account up.
$GLOBALS['uid']      = 7;
$GLOBALS['manage'][] = 7;
$waiting             = draw( 'enrSITE0000000951', 7, true, true, true );
ck( 'a student who waits for a decision: the answers of the form, in its order, by its questions, with the accessibility needs', registration_rows( $waiting ), array( $asked[0] => 'Design & <b>Arts</b>', 'Which track would you like to join?' => 'Not recorded', 'Preferred Start Date' => 'Not recorded', 'Estimated End Date' => 'Not recorded', $asked[1] => '150', $asked[2] => 'Polish, English', $asked[3] => 'Polish', $q_access => 'Large print / <i>please</i>', 'Compliance declaration' => 'Agreed', 'Privacy Policy Compliance' => 'Agreed' ) );
ck( 'they are open before the decision, say how many they are, and stand between the record and the decisions', array( fold_of( $waiting, 'Registration answers' )['open'] ?? null, fold_second( $waiting, 'Registration answers' ), 0 < strpos( $waiting, 'Welcome email' ) && strpos( $waiting, 'Welcome email' ) < strpos( $waiting, 'Registration answers' ), strpos( $waiting, 'Registration answers' ) < strpos( $waiting, 'Change the details' ) ), array( true, '7 answers', true, true ) );
// The members' class is not loaded here: its one name the page and the needs' reader ask for.
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	class WPCPM_Institution_Members {
		const META_RECORD_ID = 'wpcpm_institution_record_id';
	}
}
$GLOBALS['umeta'][7][ WPCPM_Institution_Members::META_RECORD_ID ] = 'recSCH00000000001';
$member = draw( 'enrSITE0000000951', 7, true, true, true );
unset( $GLOBALS['umeta'][7][ WPCPM_Institution_Members::META_RECORD_ID ] );
ck( 'an Administrator who is also a school member is not shown the needs, and is told so: "Not recorded" would say there are none', array( strpos( $member, 'Large print' ), registration_rows( $member )[ $q_access ] ), array( false, 'Not shown to school members' ) );
ck( 'no typed tag is markup, and what the site keeps for itself is not shown', array( strpos( $waiting, '<b>Arts' ), strpos( $waiting, '<i>please' ), strpos( $waiting, 'KEY-NOT-FOR-SHOW' ) ), array( false, false, false ) );
$own_form = array( 'Full Name' => 'Ros Example', 'Email' => 'ros@example.org', 'Educational Institutions' => 'Example College', 'Start Date' => '2026-10-05', 'End Date' => '2027-01-29', 'Requested track' => 'Track A' );
enroll( 'enrSITE0000000952', 0, array( 'name' => 'Ros Now', 'email' => 'ros.now@example.org', 'state' => WPCPM_Enrollment_States::REGISTERED, 'institution' => '', 'start' => '2026-10-12', 'end' => '', 'registration' => $own_form ) );
$site_form = registration_rows( draw( 'enrSITE0000000952', 7, true ) );
ck( 'the site\'s own form keeps every answer: one that is not what the record says now is shown, the days as days; a question with no answer kept says so', $site_form, array( 'Full Name' => 'Ros Example', 'Email' => 'ros@example.org', 'Educational Institution' => 'Example College', $asked[0] => 'Not recorded', 'Which track would you like to join?' => 'Track A', 'Preferred Start Date' => WPCPM_Dates::day( '2026-10-05' ), 'Estimated End Date' => WPCPM_Dates::day( '2027-01-29' ), $asked[1] => 'Not recorded', $asked[2] => 'Not recorded', $asked[3] => 'Not recorded', $q_access => 'Not recorded', 'Compliance declaration' => 'Not recorded' ) );
enroll( 'enrSITE0000000955', 0, array( 'name' => 'Ros Example', 'email' => 'Ros@example.org', 'state' => WPCPM_Enrollment_States::REGISTERED, 'start' => '2026-10-05', 'end' => '2027-01-29', 'registration' => array( 'Educational Institutions' => 'School A', 'Tutor ' => 'Tutor A', 'Tutor email' => 'Tutor@example.edu' ) + $own_form ) );
ck( 'an answer that stands in the table above is not said twice', array_keys( registration_rows( draw( 'enrSITE0000000955', 7, true ) ) ), array( $asked[0], 'Which track would you like to join?', $asked[1], $asked[2], $asked[3], $q_access, 'Compliance declaration' ) );
enroll( 'enrSITE0000000953', 0, array( 'name' => 'Rue Example', 'email' => 'rue@example.org', 'registration' => $imported ) );
$enrolled = draw( 'enrSITE0000000953', 7, true );
ck( 'once decided, the answers are closed', array( fold_of( $enrolled, 'Registration answers' )['open'] ?? null, count( registration_rows( $enrolled ) ) ), array( false, 10 ) );
enroll( 'enrSITE0000000954', 0, array( 'name' => 'Rem Example', 'email' => 'rem@example.org', 'registration' => array() ) );
$bare = draw( 'enrSITE0000000954', 7, true );
ck( 'a record with no answers says so', array( fold_second( $bare, 'Registration answers' ), array_values( array_unique( registration_rows( $bare ) ) ) ), array( '0 answers', array( 'Not recorded' ) ) );
ck( 'left out in silence are only the questions the table above answers, and the consent, which the registration itself keeps', array_keys( registration_rows( $bare ) ), array( $asked[0], 'Which track would you like to join?', 'Preferred Start Date', 'Estimated End Date', $asked[1], $asked[2], $asked[3], $q_access, 'Compliance declaration' ) );
ck( 'while the site does not keep the record, there is no such fold', fold_of( draw( 'enrSITE0000000951', 7, false ), 'Registration answers' ), null );

echo "\n=== Whose choice the track is, while the student waits (1.123.162) ===\n";
/** A student who waits, with the answer of their form and the rows of their history, oldest first: data, ground, actor. */
function waits_case( $n, array $over, array $rows = array() ) {
	$key = 'enrSITE0000000' . $n;
	enroll( $key, 0, array_merge( array( 'name' => 'Wai Example', 'email' => 'wai' . $n . '@example.org', 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => '', 'status' => '', 'mentor' => '', 'registration' => array() ), $over ) );
	foreach ( $rows as $row ) {
		WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_changed', 'enrollment' => $key, 'subject' => $key, 'actor' => $row[2], 'ground' => $row[1], 'evidence' => 'live', 'message' => 'A row.', 'data' => $row[0] ) );
	}
	return draw( $key, 7, true );
}
/** What the Enroll panel says of the track: the choice in the box, the tracks it offers, and the words under it. */
function enroll_track( $html ) {
	$body = decide_panels( decide_of( $html ) )['enroll']['body'] ?? '';
	preg_match( '#<select [^>]*name="track" required[^>]*>(.*?)</select>#s', $body, $box );
	preg_match_all( '#<option value="([^"]*)"( selected)?>#', $box[1] ?? '', $options, PREG_SET_ORDER );
	$chosen = '';
	foreach ( $options as $option ) { $chosen = isset( $option[2] ) ? $option[1] : $chosen; }
	return array( $chosen, array_column( $options, 1 ), array_column( panel_words( $body ), 2, 0 )['Track'] ?? null );
}
$live_tracks = array( '', 'track-a', 'track-b' );
$answered    = static function ( $track ) { return array( 'Requested track' => $track ); };
$chose       = static function ( $from, $to, $ground = 'member', $actor = 20 ) { return array( array( 'track' => array( 'from' => $from, 'to' => $to ) ), $ground, $actor ); };
$registered  = array( array( 'made' => 'registration' ), 'system', 0 );

ck( 'nobody chose and nobody asked: "Not recorded", and nothing under it', enroll_track( waits_case( '960', array() ) ), array( '', $live_tracks, '' ) );
ck( 'the student asked for a track: it stands in the box, and the line says whose it is', enroll_track( waits_case( '961', array( 'track' => 'track-a', 'registration' => $answered( 'Track A Label' ) ), array( $registered ) ) ), array( 'track-a', $live_tracks, 'The student asked for: Track A Label.' ) );
ck( 'the student is not sure', enroll_track( waits_case( '962', array( 'registration' => $answered( 'Not sure yet' ) ), array( $registered ) ) ), array( '', $live_tracks, 'The student is not sure yet.' ) );
$school_chose = waits_case( '963', array( 'track' => 'track-b', 'registration' => $answered( 'Not sure yet' ) ), array( $registered, $chose( '', 'track-b' ) ) );
ck( 'the school chose', enroll_track( $school_chose ), array( 'track-b', $live_tracks, 'The school chose: Track B Row. The student is not sure yet.' ) );
$both = waits_case( '964', array( 'track' => 'track-b', 'registration' => $answered( 'Track A Label' ) ), array( $registered, $chose( 'track-a', 'track-b' ) ) );
ck( 'the school chose another than the student asked for: the school\'s in the box, both lines, no warning', enroll_track( $both ), array( 'track-b', $live_tracks, 'The school chose: Track B Row. The student asked for: Track A Label.' ) );
ck( 'an Administrator changed the school\'s choice: it is theirs from then on', enroll_track( waits_case( '965', array( 'track' => 'track-a' ), array( $registered, $chose( '', 'track-b' ), $chose( 'track-b', 'track-a', 'manager', 7 ) ) ) ), array( 'track-a', $live_tracks, 'An Administrator chose: Track A Label.' ) );
ck( 'the student asked for a track that has no such name now: named, not in the box and not offered', enroll_track( waits_case( '966', array( 'track' => 'track-old', 'registration' => $answered( 'Old Track' ) ), array( $registered ) ) ), array( '', $live_tracks, 'The student asked for: Old Track. No track has that name now.' ) );
ck( 'and one the school chose', enroll_track( waits_case( '967', array( 'track' => 'track-old' ), array( $registered, $chose( '', 'track-old' ) ) ) ), array( '', $live_tracks, 'The school chose: track-old. That track is no longer on the site.' ) );
ck( 'a track nobody is on record for is not in the box, and the line says so', enroll_track( waits_case( '968', array( 'track' => 'track-b' ) ) ), array( '', $live_tracks, 'The record names Track B Row, but not who chose it.' ) );

// Before Enroll is opened: the details say who chose, and what the student asked for stands in their answers alone.
ck( 'the details above say that the school chose', array( kv( $school_chose, 'Track' ), kv( $both, 'Track' ) ), array( 'The school chose: Track B Row.', 'The school chose: Track B Row.' ) );
ck( 'the student\'s wish is in the registration answers, and outside the panel nowhere else', array( registration_rows( $both )['Which track would you like to join?'] ?? null, substr_count( words_of( str_replace( decide_of( $both ), '', $both ) ), 'The student asked for' ) ), array( 'Track A Label', 0 ) );
enroll( 'enrSITE0000000969', 0, array( 'name' => 'Wai Example', 'email' => 'wai969@example.org', 'track' => 'track-b', 'registration' => $answered( 'Track A Label' ) ) );
ck( 'once decided, the details name the track alone', kv( draw( 'enrSITE0000000969', 7, true ), 'Track' ), 'Track B Row' );

echo "\n=== A start date that has passed (1.123.162) ===\n";
/** What the Enroll panel says of the start date: the day in the box, and the words under it. */
function enroll_start( $html ) {
	$body = decide_panels( decide_of( $html ) )['enroll']['body'] ?? '';
	return array( preg_match( '#<input [^>]*name="start"[^>]*value="([^"]*)"#', $body, $m ) ? $m[1] : null, array_column( panel_words( $body ), 2, 0 )['Start date'] ?? null );
}
$passed = ' That day has passed.';
ck( 'yesterday: the box keeps the day, and the line says whose it is and that it has passed', enroll_start( waits_case( '970', array( 'start' => $day_before ), array( $registered ) ) ), array( $day_before, 'The student asked for ' . WPCPM_Dates::day( $day_before ) . '.' . $passed ) );
/** The facts in a card's header, as words. */
function header_facts( $html ) {
	return preg_match( '#<p class="wpcpm-ui-item__facts">(.*?)</p>#s', $html, $line ) && preg_match_all( '#<span class="wpcpm-ui-item__fact">(.*?)</span>#s', $line[1], $facts ) ? array_map( 'strip_tags', $facts[1] ) : array();
}
$ahead_words = WPCPM_Dates::day( $day_ahead );
$asked_start = header_facts( waits_case( '976', array( 'start' => $day_ahead ), array( $registered ) ) );
ck( 'the header of a student who waits says the day they asked to start, and not that they started', array( in_array( 'Asked to start ' . $ahead_words, $asked_start, true ), in_array( 'Started ' . $ahead_words, $asked_start, true ) ), array( true, false ) );
/** What the header and the details say of the track of one who waits. */
$track_said = static function ( $html ) { return array( header_facts( $html )[1] ?? null, kv( $html, 'Track' ) ); };
ck( 'the head of the card never shows a wish as a plain track: what was asked for, what was chosen and none each say so, and the row Track with it', array(
	$track_said( waits_case( '978', array( 'track' => 'track-a', 'registration' => $answered( 'Track A Label' ) ), array( $registered ) ) ),
	$track_said( $school_chose ),
	$track_said( waits_case( '979', array( 'registration' => $answered( 'Not sure yet' ) ), array( $registered ) ) ),
	$track_said( waits_case( '980', array( 'track' => 'track-b' ) ) ),
), array(
	array( 'Asked for: Track A Label', 'Asked for: Track A Label' ),
	array( 'Track: Track B Row', 'The school chose: Track B Row.' ),
	array( 'No track yet', 'No track yet' ),
	array( 'No track yet', 'The record names Track B Row, but not who chose it.' ),
) );
ck( 'and the head of one who was enrolled names the track alone', $track_said( draw( 'enrSITE0000000969', 7, true ) ), array( 'Track B Row', 'Track B Row' ) );
enroll( 'enrSITE0000000977', 0, array( 'name' => 'Wai Example', 'email' => 'wai977@example.org', 'start' => $day_ahead ) );
ck( 'and of an enrolled one, as before, when they started', in_array( 'Started ' . $ahead_words, header_facts( draw( 'enrSITE0000000977', 7, true ) ), true ), true );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	waits_case( '975', array( 'track' => 'track-b', 'start' => $day_before, 'registration' => $answered( 'Track A Label' ) ), array( $registered, $chose( 'track-a', 'track-b' ) ) );
	wpcpm_layout_keep( 'Enrollment card: waiting, the school and the student each chose, and the day has passed', draw( 'enrSITE0000000975', 7, true, true, false, array( 'wpcpm_decide' => 'enroll' ) ), 'administrator/students' );
}
ck( 'today and a day to come: no line', array( enroll_start( waits_case( '971', array( 'start' => $today ), array( $registered ) ) ), enroll_start( waits_case( '972', array( 'start' => $day_ahead ), array( $registered ) ) ) ), array( array( $today, '' ), array( $day_ahead, '' ) ) );
ck( 'the school enrolled the student itself: the school\'s day', enroll_start( waits_case( '973', array( 'start' => $day_before ), array( array( array( 'made' => 'import' ), 'member', 20 ) ) ) ), array( $day_before, 'The school asked for ' . WPCPM_Dates::day( $day_before ) . '.' . $passed ) );
waits_case( '974', array( 'start' => $day_before ), array( $registered ) );
$on_passed = press_move( 'enrSITE0000000974', 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => $day_before ) );
ck( 'and the save with that day is not stopped', array( $on_passed['kept']['problems'] ?? array(), WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( 'enrSITE0000000974' ) )['state'], WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( 'enrSITE0000000974' ) )['start'] ), array( array(), WPCPM_Enrollment_States::ENROLLED, $day_before ) );

echo "\n=== The track changed while the page was open (1.123.162) ===\n";
/** Another person's save of the track while a page is open: a school's, on the record as its own page showed it. */
function school_sets( $post_id, $track ) {
	$now = WPCPM_Enrollments::get( $post_id );
	return WPCPM_Enrollments::patch( $post_id, array( 'track' => $track ), 20, 'member', array( 'state' => 'registered', 'institution' => $now['institution'], 'track' => $now['track'] ) );
}
/** A student who asked for Track A in the form, as the site's own registration makes the record. */
function asked_case( $n, $name, array $over = array() ) {
	$case = handler_case( $n, array_merge( array( 'name' => $name, 'state' => WPCPM_Enrollment_States::REGISTERED, 'track' => 'track-a', 'status' => '', 'start' => '2026-10-05', 'registration' => array( 'Requested track' => 'Track A Label' ) ), $over ) );
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_changed', 'enrollment' => $case[0], 'subject' => $case[0], 'actor' => 0, 'ground' => 'system', 'evidence' => 'live', 'message' => 'A row.', 'data' => array( 'made' => 'registration' ) ) );
	return $case;
}
list( $wa, $wia ) = asked_case( '986', 'Ann Example' );
list( $wb, $wib ) = asked_case( '987', 'Ben Example' );
$GLOBALS['mails'] = array();
$out              = several( 'enroll', array( $wa, $wb ), array( 'mentor' => '', 'start' => '', 'welcome' => '1' ), 60, static function () use ( $wia ) { school_sets( $wia, 'track-b' ); } );
ck( 'Enroll for several: whoever got another track while the page was open is left as they are and named with those who changed, and the other is enrolled', array( done_of( $out ), $out['refused'], state_of_card( $wia ), stored_of( $wia )['track'], state_of_card( $wib ), count( $GLOBALS['mails'] ) ), array( array( 'Ben Example enrolled mailed' ), array( WPCPM_Students_Bulk::changed() => array( 'Ann Example' ) ), 'registered', 'track-b', 'enrolled', 1 ) );
$out = several( 'enroll', array( $wa ), array( 'mentor' => '', 'start' => '', 'welcome' => '' ) );
ck( 'on a page opened since, the track of now is enrolled', array( done_of( $out ), stored_of( $wia )['track'] ), array( array( 'Ann Example enrolled' ), 'track-b' ) );
list( $wc, $wic )           = asked_case( '988', 'Cat Example' );
$GLOBALS['mails']           = array();
$out                        = several( 'enroll', array( $wc ), array( 'mentor' => '', 'start' => '', 'welcome' => '1' ), 60, static function () use ( $wic ) {
	// The first lock is the press's own; the next one is the student's.
	$GLOBALS['wpdb']->take_hook = static function () use ( $wic ) {
		$GLOBALS['wpdb']->take_hook = static function () use ( $wic ) { update_post_meta( $wic, WPCPM_Enrollments::META_TRACK, 'track-b' ); };
	};
} );
$GLOBALS['wpdb']->take_hook = null;
ck( 'and one whose track changes as their enrollment is written is left out the same way', array( done_of( $out ), array_values( $out['refused'] ), state_of_card( $wic ), $GLOBALS['mails'] ), array( array(), array( array( 'Cat Example' ) ), 'registered', array() ) );
list( $wd, $wid ) = asked_case( '989', 'Dee Example' );
$out              = several( 'spam', array( $wd ), array(), 60, static function () use ( $wid ) { school_sets( $wid, 'track-b' ); } );
ck( 'a decision that does not use the track is not stopped by another one', done_of( $out ), array( 'Dee Example spam' ) );

$crowd = array();
foreach ( range( 1, 8 ) as $n ) { $crowd[] = asked_case( 'A' . sprintf( '%02d', $n ), 'Crowd Example ' . $n )[0]; }
$crowd_id           = WPCPM_Students_Bulk::draft( 'enroll', $crowd );
$GLOBALS['queries'] = array();
$crowd_fits         = WPCPM_Students_Bulk::sorted( WPCPM_Students_Bulk::drafted( $crowd_id ) )['fits'];
ck( 'the page to check for several to enroll reads the history once, however many they are', array( count( $crowd_fits ), count( array_filter( $GLOBALS['queries'], static function ( $asked ) { return is_array( $asked ) && WPCPM_Institution_Audit::POST_TYPE === ( $asked['post_type'] ?? '' ); } ) ) ), array( 8, 1 ) );

list( $we, $wie ) = asked_case( '990', 'Eve Example' );
$was_of           = static function ( $html ) { return preg_match_all( '#<input type="hidden" name="decision" value="([a-z_]+)">(?:<input[^>]*>)*?<input type="hidden" name="was" value="([^"]*)">#', $html, $found, PREG_SET_ORDER ) ? array_map( static function ( $one ) { return array( $one[1], $one[2] ); }, $found ) : array(); };
$drawn            = decide_of( draw( $we, 7, true ) );
ck( 'the form of Enroll posts the track the card was drawn with, and no other form does', array( $was_of( $drawn ), substr_count( $drawn, 'name="was"' ) ), array( array( array( 'enroll', 'track-a' ) ), 1 ) );
school_sets( $wie, 'track-b' );
$GLOBALS['mails'] = array();
$before_we        = standing();
$late             = press_move( $we, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-10-05', 'was' => 'track-a', 'welcome' => '1' ) );
ck( 'Enroll for one, the school chose another track while the page was open: nothing is changed or sent, the line says that it changed, and nothing typed is kept', array( $late['text'], $late['flash']['tone'] ?? '', standing() === $before_we, state_of_card( $wie ), stored_of( $wie )['track'], $GLOBALS['mails'], $late['kept']['values'] ), array( $changed_said, 'error', true, 'registered', 'track-b', array(), array() ) );
$again = enroll_track( draw( $we, 7, true ) );
ck( 'and the card is drawn with the choice of now', array( $again[0], $again[2] ), array( 'track-b', 'The school chose: Track B Row. The student asked for: Track A Label.' ) );
$knowing = press_move( $we, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-10-05', 'was' => 'track-b' ) );
ck( 'the Administrator may still pick the other one, having seen the school\'s', array( state_of_card( $wie ), stored_of( $wie )['track'] ), array( 'enrolled', 'track-a' ) );
list( $wf, $wif )           = asked_case( '994', 'Fay Example' );
$GLOBALS['mails']           = array();
$GLOBALS['wpdb']->take_hook = static function () use ( $wif ) { update_post_meta( $wif, WPCPM_Enrollments::META_TRACK, 'track-b' ); };
$raced                      = press_move( $wf, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-10-05', 'was' => 'track-a', 'welcome' => '1' ) );
$GLOBALS['wpdb']->take_hook = null;
ck( 'the track changing between the card being read and the lock: the same line, and nothing is changed', array( $raced['text'], state_of_card( $wif ), stored_of( $wif )['track'], $GLOBALS['mails'], $raced['kept']['values'] ), array( $changed_said, 'registered', 'track-b', array(), array() ) );
list( $wg, $wig ) = asked_case( '995', 'Gil Example' );
$old_page         = press_move( $wg, 'enroll', array( 'track' => 'track-a', 'mentor' => '', 'start' => '2026-10-05' ), array( 'no_was' => true ) );
ck( 'a page opened before the update says no track: it is drawn again, and nothing is changed', array( $old_page['text'], state_of_card( $wig ) ), array( $changed_said, 'registered' ) );

echo "\n" . ( 0 === $fail ? 'ALL OK' : $fail . ' FAILED' ) . ' (' . $total . " checks)\n";
exit( 0 === $fail ? 0 : 1 );
