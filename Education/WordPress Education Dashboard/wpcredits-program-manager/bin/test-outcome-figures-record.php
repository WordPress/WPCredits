<?php
/**
 * The outcome figures counted from the site's record: with the setting `people_on_site` on, the three weekly figures
 * (the graduation share, the would-recommend share and the keep-contributing share) are counted from the enrollments,
 * by the definitions the public dashboard's parity pins, and nothing asks Airtable; with it off they are read from
 * Airtable as before.
 *
 * What is pinned here and why:
 *
 * - **Site mode, no token:** `refresh()` stores the set the record gives, asks neither Airtable nor the dashboard's
 *   page, and a run holds no lock past its end.
 * - **One query:** every live enrollment is read by one `get_posts()` and one priming of the caches, never one query
 *   an enrollment; a removed enrollment is passed over.
 * - **The definitions stay in one place:** the record is read into Airtable's shape and `compute()` counts it, so a
 *   graduate with no name, a padded answer, a form kept by an enrollment that is not a graduate and an erased name
 *   count as the dashboard counts them.
 * - **A scheduled run** reads the record at once in site mode, whenever the dashboard was last built and whether or not
 *   its page answers, and asks it nothing; with the setting off it still waits for the dashboard's Monday build.
 * - **`field_names()` and `sync_row()`:** in site mode no field is asked of Airtable, the label says the site's
 *   record is counted, and "Not connected." is never said.
 * - **Off, and frozen:** with the setting off the two Airtable reads are made as they were, no enrollment is queried,
 *   and a freeze changes nothing: the run is no writer of the record.
 *
 * The post, meta, user and option stand-ins are those of `bin/test-enrollments.php`; `WPCPM_People`,
 * `WPCPM_Enrollments`, `WPCPM_Enrollment_States`, `WPCPM_Settings` and the figures class are the real ones. Airtable's
 * client is the real one over a recorder of requests, and the dashboard's page is a recorder of its own.
 *
 * Run from the plugin root:  php bin/test-outcome-figures-record.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_types']    = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['hooks']         = array();
$GLOBALS['calls']         = array();
$GLOBALS['queries']       = array(); // Every get_posts() call: its arguments.
$GLOBALS['mails']         = array();
$GLOBALS['remote']        = array();
$GLOBALS['actions']       = array();
$GLOBALS['fired']         = array();
$GLOBALS['events']        = array();
$GLOBALS['opts']          = array(); // The options table.
$GLOBALS['autoload']      = array(); // Option => whether it was written autoloaded.
$GLOBALS['filters']       = array(); // Hook => callback.
$GLOBALS['now']           = 1797235200; // Monday 14 December 2026, 08:00 UTC.
$GLOBALS['tables']        = array(); // Table ID => its records, as Airtable holds them.
$GLOBALS['sent']          = array(); // Every request the client sent: its address.
$GLOBALS['methods']       = array(); // Every request the client sent: its HTTP method.
$GLOBALS['refuse']        = null;
$GLOBALS['endless']       = false;
$GLOBALS['cron']          = array(); // Hook => the event.
$GLOBALS['page']          = null;    // What the public dashboard's page answers.
$GLOBALS['visits']        = array(); // Every read of that page.
$GLOBALS['meta']          = null;    // What the base's table metadata answers.
$GLOBALS['refused']       = array();
$GLOBALS['stop']          = null;
$GLOBALS['asked']         = array();
$GLOBALS['transients']    = array();
$GLOBALS['users']         = array();

/* ---- WordPress, as far as the record reaches: the stand-ins of bin/test-enrollments.php -------------------- */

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
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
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

			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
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

/* ---- WordPress, as far as the figures reach: the stand-ins of bin/test-outcome-figures.php -------------------- */

function _n( $single, $plural, $number, $domain = null ) { return 1 === (int) $number ? $single : $plural; }
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, $decimals ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function trailingslashit( $text ) { return rtrim( (string) $text, '/' ) . '/'; }
function wp_doing_cron() { return false; }
function apply_filters( $hook, $value ) { return isset( $GLOBALS['filters'][ $hook ] ) ? call_user_func( $GLOBALS['filters'][ $hook ], $value ) : $value; }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) {
	// As WordPress does: false for a write the database refused, and for a value already there.
	if ( in_array( $key, $GLOBALS['refused'], true ) || ( array_key_exists( $key, $GLOBALS['opts'] ) && $GLOBALS['opts'][ $key ] === $value ) ) {
		return false;
	}

	$GLOBALS['opts'][ $key ] = $value;

	if ( null !== $autoload ) {
		$GLOBALS['autoload'][ $key ] = (bool) $autoload;
	}

	return true;
}
function add_option( $key, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['opts'] ) ) {
		return false;
	}

	return update_option( $key, $value, $autoload );
}
function delete_option( $key ) { unset( $GLOBALS['opts'][ $key ], $GLOBALS['autoload'][ $key ] ); return true; }
function get_transient( $key ) { return array_key_exists( $key, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $key ] : false; }
function set_transient( $key, $value, $ttl = 0 ) { $GLOBALS['transients'][ $key ] = $value; return true; }
function wp_next_scheduled( $hook ) { $GLOBALS['asked'][] = $hook; return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['at'] : false; }
function wp_schedule_event( $at, $recurrence, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'recurrence' => $recurrence ); return true; }
function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => (int) $at, 'recurrence' => false ); return true; }
function wp_clear_scheduled_hook( $hook ) { $GLOBALS['cleared'][] = $hook; unset( $GLOBALS['cron'][ $hook ] ); return 0; }
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['visits'][] = array( $url, $args );
	$page                = $GLOBALS['page'];

	// As WordPress's Requests does: a body past the limit is cut there, and no error is said.
	if ( is_array( $page ) && isset( $args['limit_response_size'] ) ) {
		$page['body'] = substr( $page['body'], 0, (int) $args['limit_response_size'] );
	}

	return $page;
}
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $key, $value, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value; }

/**
 * Airtable, answering from `$GLOBALS['tables']`, a hundred records a page, as it pages: an offset
 * while records remain. `$GLOBALS['refuse']` answers one request in its place, named by table and
 * page; `$GLOBALS['endless']` makes every page of every table end with an offset. Each request's
 * address and HTTP method are recorded, so a check can say a read never wrote.
 *
 * @param string $url  The request's address.
 * @param array  $args Its arguments.
 * @return array|WP_Error
 */
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['sent'][]    = $url;
	$GLOBALS['methods'][] = isset( $args['method'] ) ? (string) $args['method'] : 'GET';

	if ( false !== strpos( $url, '/meta/bases/' ) ) {
		return $GLOBALS['meta'];
	}

	$path  =(string) parse_url( $url, PHP_URL_PATH );
	$table = substr( $path, strrpos( $path, '/' ) + 1 );
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
	$page  = isset( $query['offset'] ) ? (int) substr( $query['offset'], 3 ) : 0;

	if ( is_array( $GLOBALS['refuse'] ) && $GLOBALS['refuse']['table'] === $table && $GLOBALS['refuse']['page'] === $page ) {
		return $GLOBALS['refuse']['answer'];
	}

	// A fatal, a memory or time limit, or the host's runner stopping the process: nothing after it runs.
	if ( is_array( $GLOBALS['stop'] ) && $GLOBALS['stop']['table'] === $table && $GLOBALS['stop']['page'] === $page ) {
		throw new RuntimeException( 'stopped inside the read' );
	}

	$records = isset( $GLOBALS['tables'][ $table ] ) ? $GLOBALS['tables'][ $table ] : array();
	$body    = array( 'records' => array_slice( $records, 100 * $page, 100 ) );

	if ( $GLOBALS['endless'] || count( $records ) > 100 * ( $page + 1 ) ) {
		$body['offset'] = 'itr' . ( $page + 1 );
	}

	return array(
		'response' => array( 'code' => 200 ),
		'headers'  => array(),
		'body'     => json_encode( $body ),
	);
}
function wp_remote_retrieve_response_code( $response ) { return is_array( $response ) ? $response['response']['code'] : 0; }
function wp_remote_retrieve_body( $response ) { return is_array( $response ) ? $response['body'] : ''; }
function wp_remote_retrieve_header( $response, $header ) { return ''; }

/** The mentors sync's column names, the status column the figures' formula filters on among them. */
class WPCPM_Mentors_Sync {
	public static $status = 'Status';
	public static function fields() { return array( 'report_status' => self::$status ); }
}

/* ---- The classes ---------------------------------------------------------------------------------------------- */

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-outcome-figures.php';

// No request really waits: Airtable's pacing runs on the suite's clock.
WPCPM_Airtable::for_tests(
	static function () { return (float) $GLOBALS['now']; },
	static function ( $seconds ) { $GLOBALS['now'] += (int) ceil( $seconds ); },
	static function () { return true; }
);
WPCPM_Outcome_Figures::for_tests( static function () { return $GLOBALS['now']; } );
WPCPM_Enrollments::register_post_status();

$total = 0;
$fails = 0;

/**
 * One check.
 *
 * @param string $label    What is asked.
 * @param mixed  $actual   What happened.
 * @param mixed  $expected What should have happened.
 */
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

/** The public dashboard's page as GitHub Pages serves it, its data in `const D`, built on a date. */
function dashboard( $built, $code = 200 ) {
	$data = '' === $built ? '{"global":{"graduates":361,"dropouts":52}}' : '{"builtAt":"' . $built . '","global":{"graduates":361,"dropouts":52}}';

	return array(
		'response' => array( 'code' => $code ),
		'headers'  => array(),
		'body'     => "<script>\nconst D = " . $data . ";\n</script>",
	);
}

/** A stored set, as a run writes it. */
function stored_set( $read, array $counts ) {
	return array(
		'read'       => $read,
		'graduation' => array( 'share' => $counts[0], 'count' => $counts[1], 'n' => $counts[2] ),
		'recommend'  => array( 'share' => $counts[3], 'count' => $counts[4], 'n' => $counts[5] ),
		'keep'       => array( 'share' => $counts[6], 'count' => $counts[7], 'n' => $counts[8] ),
	);
}

const REC_COL = 'F3 - How likely are you to recommend WP Credits to another student?';
const KEEP_COL = 'F3 - How likely are you to keep contributing to WordPress?';

/**
 * A Feedback form 3 entry as the record keeps it.
 *
 * @param string|null $recommend The recommend answer, null for none.
 * @param string|null $keep      The keep-contributing answer, null for none.
 * @return array
 */
function form_three( $recommend, $keep = null ) {
	$answers = array( 'F3 - Do you feel part of the WordPress community?' => '4' );

	if ( null !== $recommend ) {
		$answers[ REC_COL ] = $recommend;
	}

	if ( null !== $keep ) {
		$answers[ KEEP_COL ] = $keep;
	}

	return array(
		'f3' => array(
			'answers' => $answers,
			'mentor'  => '',
			'time'    => 1797000000,
		),
	);
}

/**
 * One enrollment, made by the real writer.
 *
 * @param int    $n        Its number, 1 to 9.
 * @param string $state    A state key.
 * @param string $name     Its name.
 * @param array  $feedback Its feedback.
 * @return int The post ID.
 */
function seed( $n, $state, $name, array $feedback = array() ) {
	$id = WPCPM_Enrollments::insert(
		array(
			'user_id'  => 0,
			'key'      => sprintf( 'enrSITE%010d', $n ),
			'name'     => $name,
			'email'    => 'student.' . $n . '@example.org',
			'state'    => $state,
			'feedback' => $feedback,
		),
		0,
		'system',
		'import'
	);

	return is_int( $id ) ? $id : 0;
}

echo "=== The fixture ===\n";

$ids      = array();
$ids[1]   = seed( 1, 'graduated', 'Źdźbło Łąkowe', form_three( 'Likely', 'Likely' ) );
$ids[2]   = seed( 2, 'graduated', 'Pădure Înaltă', form_three( ' Likely ', 'Neither likely nor unlikely' ) );
$ids[3]   = seed( 3, 'graduated', '架空 花子', form_three( 'Unlikely' ) );
$ids[4]   = seed( 4, 'dropped_out', 'الواحة الخضراء' );
$ids[5]   = seed( 5, 'dropped_out', 'Student Five' );
$ids[6]   = seed( 6, 'not_moving_forward', 'Student Six', form_three( 'Likely' ) );
$ids[7]   = seed( 7, 'failed', 'Student Seven' );
$ids[8]   = seed( 8, 'graduated', 'Student Eight', form_three( 'Likely' ) );
$ids[9]   = seed( 9, 'graduated', '' );
// The store erases a record only under an erasure's mark, which the privacy tools read: the record is marked, erased
// and its mark taken off again, as the eraser does.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
require_once __DIR__ . '/stubs/erasure-mark.php';
if ( ! function_exists( 'wp_cache_delete' ) ) {
	/** The suite keeps no object cache: the mark is read from its post meta as it stands. */
	function wp_cache_delete( $key, $group = '' ) {
		return true;
	}
}
$erased   = wpcpm_test_erase_marked( 'WPCPM_Enrollments', $ids[5], 0 );
$removed  = WPCPM_Enrollments::remove( 'enrSITE0000000008', 0 );
$live_ids = array();

foreach ( $GLOBALS['posts'] as $post ) {
	if ( 'wpcpm_enrollment' === $post->post_type && 'private' === $post->post_status ) {
		$live_ids[] = (int) $post->ID;
	}
}

sort( $live_ids );

ck( 'nine enrollments are made', count( array_filter( $ids ) ), 9 );
ck( 'the fifth is erased: its name reads Erased', WPCPM_Enrollments::get( $ids[5] )['name'], 'Erased' );
ck( 'the erasing answered with the fields it blanked, not an error', is_wp_error( $erased ), false );
ck( 'the eighth is removed, and no longer private', array( is_wp_error( $removed ), get_post_status( $ids[8] ) ), array( false, 'wpcpm_removed' ) );
ck( 'eight enrollments are live', count( $live_ids ), 8 );
ck( 'the sixth is at Not continuing and the seventh at Did not complete', array( WPCPM_Enrollments::get( $ids[6] )['state'], WPCPM_Enrollments::get( $ids[7] )['state'] ), array( 'not_moving_forward', 'failed' ) );

$record_snapshot = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );

/**
 * A clean start: the figures' options gone, the recorders empty, the clock at Monday 14 December 2026, 08:00 UTC, the
 * settings with or without a token and with the record's setting on or off, Airtable holding three graduates' and
 * dropouts' rows and three Feedback rows of its own, none of them the record's.
 *
 * @param bool $on    Whether `people_on_site` is on.
 * @param bool $token Whether the site holds an Airtable token and base.
 */
function begin( $on, $token ) {
	foreach ( array( WPCPM_Outcome_Figures::OPTION, WPCPM_Outcome_Figures::RUN_OPTION, WPCPM_Outcome_Figures::LOCK_OPTION ) as $name ) {
		unset( $GLOBALS['opts'][ $name ] );
	}

	$GLOBALS['now']     = 1797235200;
	$GLOBALS['sent']    = array();
	$GLOBALS['methods'] = array();
	$GLOBALS['visits']  = array();
	$GLOBALS['queries'] = array();
	$GLOBALS['calls']   = array();
	$GLOBALS['cron']    = array();
	$GLOBALS['asked']   = array();
	$GLOBALS['page']    = dashboard( '2026-12-14' );

	$GLOBALS['tables'] = array(
		'tbljYkkVGbeoaWEtY' => array(
			array( 'id' => 'recREPORT00000001', 'fields' => array( WPCPM_Outcome_Figures::FIELD_NAME => 'Student A', WPCPM_Outcome_Figures::FIELD_STATUS => 'Graduate' ) ),
			array( 'id' => 'recREPORT00000002', 'fields' => array( WPCPM_Outcome_Figures::FIELD_NAME => 'Student B', WPCPM_Outcome_Figures::FIELD_STATUS => 'Graduate' ) ),
			array( 'id' => 'recREPORT00000003', 'fields' => array( WPCPM_Outcome_Figures::FIELD_NAME => 'Student C', WPCPM_Outcome_Figures::FIELD_STATUS => 'Dropped out' ) ),
		),
		'tblx3TH6fp4edQJDm' => array(
			array( 'id' => 'recFEEDBK00000001', 'fields' => array( WPCPM_Outcome_Figures::FIELD_RECOMMEND => 'Likely', WPCPM_Outcome_Figures::FIELD_KEEP => 'Likely' ) ),
			array( 'id' => 'recFEEDBK00000002', 'fields' => array( WPCPM_Outcome_Figures::FIELD_RECOMMEND => 'Likely', WPCPM_Outcome_Figures::FIELD_KEEP => 'Unlikely' ) ),
			array( 'id' => 'recFEEDBK00000003', 'fields' => array( WPCPM_Outcome_Figures::FIELD_RECOMMEND => 'Unlikely' ) ),
		),
	);

	$settings = array( 'people_on_site' => (bool) $on );

	if ( $token ) {
		$settings['api_token'] = 'patSTANDIN';
		$settings['base_id']   = 'appSTANDIN';
	}

	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $settings;

	WPCPM_Outcome_Figures::for_tests( static function () { return $GLOBALS['now']; } );
}

/** The tables the Airtable recorder was asked for, in order. */
function tables_asked() {
	return array_map(
		static function ( $url ) {
			$path = (string) parse_url( $url, PHP_URL_PATH );

			return substr( $path, strrpos( $path, '/' ) + 1 );
		},
		$GLOBALS['sent']
	);
}

/** The post types the query recorder saw. */
function types_queried() {
	return array_values( array_unique( array_map( static function ( $args ) { return isset( $args['post_type'] ) ? $args['post_type'] : ''; }, $GLOBALS['queries'] ) ) );
}

$record_figures = array(
	'graduation' => array( 'share' => 60, 'count' => 3, 'n' => 5 ),
	'recommend'  => array( 'share' => 75, 'count' => 3, 'n' => 4 ),
	'keep'       => array( 'share' => 50, 'count' => 1, 'n' => 2 ),
);

echo "\n=== Site mode, no token: counted from the record ===\n";

begin( true, false );

$run = WPCPM_Outcome_Figures::refresh();

ck( 'the run stores, with no token and no base', $run['result'], 'stored' );
ck( 'no reason and no sentence', array( $run['reason'], $run['message'] ), array( '', '' ) );
ck( 'the figures: graduation 3 of 5, recommend 3 of 4, keep 1 of 2', $run['figures'], $record_figures );
ck( 'the rows read: the graduated and dropped-out enrollments, and those holding a Feedback form 3 entry', $run['rows'], array( 'reports' => 6, 'feedback' => 4 ) );
ck(
	'the option holds that set, read now',
	$GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ],
	array(
		'read'       => 1797235200,
		'graduation' => array( 'share' => 60, 'count' => 3, 'n' => 5 ),
		'recommend'  => array( 'share' => 75, 'count' => 3, 'n' => 4 ),
		'keep'       => array( 'share' => 50, 'count' => 1, 'n' => 2 ),
	)
);
ck( 'Airtable was asked nothing', array( $GLOBALS['sent'], $GLOBALS['methods'] ), array( array(), array() ) );
ck( 'the dashboard\'s page was not read: a run by hand does not wait for it', $GLOBALS['visits'], array() );
ck( 'one query of the enrollments, and no other', count( $GLOBALS['queries'] ), 1 );
ck(
	'that query names the type, the live statuses, ids only, no limit, ID order, no filters',
	$GLOBALS['queries'][0],
	array(
		'post_type'        => 'wpcpm_enrollment',
		'post_status'      => array( 'private' ),
		'fields'           => 'ids',
		'numberposts'      => -1,
		'orderby'          => 'ID',
		'order'            => 'ASC',
		'suppress_filters' => true,
	)
);
ck( 'the posts and their meta were primed once for the whole list: no terms, the meta', wpcpm_test_primed(), array( array( $live_ids, false, true ) ) );
ck( 'the run writes nothing to the record: no post, no meta', wpcpm_test_writes(), array( 'wp_insert_post' => 0, 'wp_update_post' => 0, 'update_post_meta' => 0, 'add_post_meta' => 0, 'delete_post_meta' => 0 ) );
ck( 'the record is as it was', serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ), $record_snapshot );
ck( 'the lock is let go', array_key_exists( WPCPM_Outcome_Figures::LOCK_OPTION, $GLOBALS['opts'] ), false );
ck( 'the attempt is recorded as stored', WPCPM_Outcome_Figures::status()['result'], 'stored' );

echo "\n=== Site mode with a token: the record all the same ===\n";

begin( true, true );
$run = WPCPM_Outcome_Figures::refresh();

ck( 'the figures are the record\'s, not Airtable\'s', $run['figures'], $record_figures );
ck( 'Airtable was asked nothing', $GLOBALS['sent'], array() );

echo "\n=== Site mode, a dry run ===\n";

begin( true, false );
$run = WPCPM_Outcome_Figures::refresh( array( 'dry_run' => true ) );

ck( 'a dry run counts from the record and stores nothing', array( $run['result'], $run['figures'], array_key_exists( WPCPM_Outcome_Figures::OPTION, $GLOBALS['opts'] ) ), array( 'dry_run', $record_figures, false ) );
ck( 'and asks Airtable nothing', $GLOBALS['sent'], array() );

echo "\n=== Site mode, the weekly run: no wait for the dashboard's build ===\n";

begin( true, false );
$GLOBALS['now']                                    = 1797231600; // 07:00.
$GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ] = stored_set( 1797231600 - 7 * 86400, array( 60, 3, 5, 75, 3, 4, 50, 1, 2 ) );

$run = WPCPM_Outcome_Figures::refresh( array( 'wait' => true ) );

ck( 'the weekly run stores', $run['result'], 'stored' );
ck( 'the dashboard\'s page was not read', $GLOBALS['visits'], array() );
ck( 'Airtable was asked nothing', $GLOBALS['sent'], array() );
ck( 'the set is stored, read at 07:00', $GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ]['read'], 1797231600 );

begin( true, false );
$GLOBALS['now']                                    = 1797231600;
$GLOBALS['page']                                   = dashboard( '2026-12-07' );
$GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ] = stored_set( 1797231600 - 7 * 86400, array( 60, 3, 5, 75, 3, 4, 50, 1, 2 ) );
$run                                               = WPCPM_Outcome_Figures::refresh( array( 'wait' => true ) );

ck( 'a dashboard last built the Monday before makes the weekly run wait for nothing: it stores, with one query of the record', array( $run['result'], $run['reason'], count( $GLOBALS['queries'] ), $GLOBALS['visits'] ), array( 'stored', '', 1, array() ) );

begin( false, true );
$GLOBALS['now']                                    = 1797231600;
$GLOBALS['page']                                   = dashboard( '2026-12-07' );
$GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ] = stored_set( 1797231600 - 7 * 86400, array( 60, 3, 5, 75, 3, 4, 50, 1, 2 ) );
$run                                               = WPCPM_Outcome_Figures::refresh( array( 'wait' => true ) );

ck( 'with the setting off the same Monday makes it wait, the dashboard\'s page read once and Airtable asked nothing', array( $run['result'], $run['reason'], array_column( $GLOBALS['visits'], 0 ), $GLOBALS['sent'] ), array( 'waiting', 'dashboard', array( WPCPM_Outcome_Figures::DASHBOARD_URL ), array() ) );

echo "\n=== Site mode: field_names() and sync_row() ===\n";

begin( true, true );

$names = WPCPM_Outcome_Figures::field_names();

ck( 'field_names() answers an error with its code', is_wp_error( $names ) ? $names->get_error_code() : $names, 'wpcpm_outcome_site_mode' );
ck( 'and its sentence', is_wp_error( $names ) ? $names->get_error_message() : '', 'The site keeps the students\' and mentors\' record, so the figures are counted from it and no Airtable field is read.' );
ck( 'and asks Airtable nothing', $GLOBALS['sent'], array() );

begin( true, false );
$GLOBALS['opts'][ WPCPM_Outcome_Figures::LOCK_OPTION ] = $GLOBALS['now'];
$row = WPCPM_Outcome_Figures::sync_row();

ck( 'with the lock held the row says a run is under way', $row['progress']['running'], true );
ck( 'and its label says the site\'s record is counted', $row['progress']['label'], 'Counting the site\'s record' );
ck( 'with no token the note is empty: nothing is unconnected', array( $row['note'], $row['progress']['error'] ), array( '', '' ) );
ck( 'the row keeps its name, and names no screen: the Connection tab holds nothing for a count of the site\'s own record', array( $row['label'], $row['screen'] ), array( 'Outcome figures', '' ) );

begin( true, false );
$GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ] = stored_set( 1797235200 - 3600, array( 60, 3, 5, 75, 3, 4, 50, 1, 2 ) );
$row                                               = WPCPM_Outcome_Figures::sync_row();

ck( 'a set stored with a figure under the minimum sample is still told, as built', strpos( $row['note'], 'Not shown on the homepage, with fewer than 30 answers or outcomes' ) === 0, true );
ck( 'and says nothing of a connection', strpos( $row['note'], 'Not connected' ), false );

// An attempt recorded before the switch keeps Airtable's sentence in the store; the row tells its result alone.
$told = array();

foreach ( array( 'on' => true, 'off' => false ) as $told_when => $told_on ) {
	begin( $told_on, true );
	$GLOBALS['opts'][ WPCPM_Outcome_Figures::RUN_OPTION ] = array( 'time' => $GLOBALS['now'] - 60, 'result' => 'failed', 'reason' => 'refused', 'counts' => array(), 'message' => 'Failed: Airtable refused the token.' );
	$told[ $told_when ]                                   = WPCPM_Outcome_Figures::sync_row()['note'];
}

ck( 'a failed attempt whose sentence names Airtable is told by its result once the record is counted, and as recorded while Airtable is read', array( strpos( $told['on'], 'Airtable' ), false !== strpos( $told['on'], 'Failed: the last read stored nothing.' ), false !== strpos( $told['off'], 'Failed: Airtable refused the token.' ) ), array( false, true, true ) );

echo "\n=== Off: Airtable, as before ===\n";

/**
 * Everything the setting off answers, taken twice: as the site is, and with the freeze's option stood in.
 *
 * @return array What was answered, for a check that the two are alike.
 */
function off_answers() {
	$taken = array();

	begin( false, true );
	$run   = WPCPM_Outcome_Figures::refresh();
	$taken = array(
		'run'     => $run,
		'tables'  => tables_asked(),
		'methods' => $GLOBALS['methods'],
		'types'   => types_queried(),
		'option'  => $GLOBALS['opts'][ WPCPM_Outcome_Figures::OPTION ],
	);

	begin( false, false );
	$taken['no_token']       = WPCPM_Outcome_Figures::refresh();
	$taken['no_token_sent']  = $GLOBALS['sent'];
	$taken['no_token_types'] = types_queried();
	$taken['no_token_row']   = WPCPM_Outcome_Figures::sync_row();

	begin( false, true );
	$taken['field_names_error'] = is_wp_error( WPCPM_Outcome_Figures::field_names() );
	$taken['meta_asked']        = count( $GLOBALS['sent'] );

	begin( false, true );
	$GLOBALS['opts'][ WPCPM_Outcome_Figures::LOCK_OPTION ] = $GLOBALS['now'];
	$taken['row_label']                                    = WPCPM_Outcome_Figures::sync_row()['progress']['label'];
	$taken['row_screen']                                   = WPCPM_Outcome_Figures::sync_row()['screen'];

	return $taken;
}

$off = off_answers();

ck( 'with a token the run stores the figures of Airtable\'s rows', $off['run']['result'], 'stored' );
ck( 'its figures are Airtable\'s, not the record\'s', $off['run']['figures'], array(
	'graduation' => array( 'share' => 67, 'count' => 2, 'n' => 3 ),
	'recommend'  => array( 'share' => 67, 'count' => 2, 'n' => 3 ),
	'keep'       => array( 'share' => 50, 'count' => 1, 'n' => 2 ),
) );
ck( 'two reads, the Students Reports table then Feedback', $off['tables'], array( 'tbljYkkVGbeoaWEtY', 'tblx3TH6fp4edQJDm' ) );
ck( 'both are reads', $off['methods'], array( 'GET', 'GET' ) );
ck( 'no enrollment is queried', in_array( 'wpcpm_enrollment', $off['types'], true ), false );
ck( 'no query of any kind is made', $off['types'], array() );
ck( 'with no token the run answers not_connected', array( $off['no_token']['result'], $off['no_token']['reason'], $off['no_token']['message'] ), array( 'not_connected', 'not_connected', 'Not connected.' ) );
ck( 'and asks nothing and queries nothing', array( $off['no_token_sent'], $off['no_token_types'] ), array( array(), array() ) );
ck( 'its row says "Reading Airtable" and "Not connected."', array( $off['no_token_row']['progress']['label'], $off['no_token_row']['note'] ), array( 'Reading Airtable', 'Not connected.' ) );
ck( 'with the lock held its label is still "Reading Airtable"', $off['row_label'], 'Reading Airtable' );
ck( 'and its name still opens the Connection tab of Settings, where a failure of that read is fixed', $off['row_screen'], WPCPM_Settings_Screen::settings_url( 'connection' ) );
ck( 'field_names() asks the base\'s schema as it did', array( $off['field_names_error'], $off['meta_asked'] ), array( true, 1 ) );

echo "\n=== Frozen: the setting off, the freeze's option stood in ===\n";

$GLOBALS['opts']['wpcpm_people_freeze'] = array(
	'since' => 1797231600,
	'until' => 1798423200,
	'why'   => 'command',
);

$frozen = off_answers();

ck( 'every answer for the setting off is unchanged by the freeze', $frozen, $off );
ck( 'the freeze\'s option is as it was: the run is no writer of it', $GLOBALS['opts']['wpcpm_people_freeze'], array( 'since' => 1797231600, 'until' => 1798423200, 'why' => 'command' ) );
ck( 'and the record is as it was', serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ), $record_snapshot );

echo "\n=== An entry that is not a final survey with answers is no Feedback row ===\n";

// Another enrollment, at Enrolled, holding a form 1 entry that carries the same question and a form 3 entry with no
// answers at all: neither is a Feedback form 3 row.
$extra = WPCPM_Enrollments::insert(
	array(
		'user_id'  => 0,
		'key'      => 'enrSITE0000000010',
		'name'     => 'Student Ten',
		'email'    => 'student.10@example.org',
		'state'    => 'enrolled',
		'feedback' => array(
			'f1' => array( 'answers' => array( REC_COL => 'Likely' ), 'mentor' => '', 'time' => 1797000000 ),
			'f3' => array( 'mentor' => '', 'time' => 1797000000 ),
		),
	),
	0,
	'system',
	'import'
);

begin( true, false );
$run = WPCPM_Outcome_Figures::refresh( array( 'dry_run' => true ) );

ck( 'a form 1 entry and a form 3 entry with no answers add no row and no answer', array( $run['figures'], $run['rows'] ), array( $record_figures, array( 'reports' => 6, 'feedback' => 4 ) ) );
ck( 'the enrollment at Enrolled is no report', is_int( $extra ), true );

echo "\n=== The record's two columns ===\n";

$forms  = WPCPM_Student_Feedback::forms();
$fields = $forms['f3']['fields'];
$rc     = new ReflectionClass( 'WPCPM_Outcome_Figures' );

foreach ( array( 'COLUMN_RECOMMEND' => REC_COL, 'COLUMN_KEEP' => KEEP_COL ) as $constant => $column ) {
	$held = $rc->hasConstant( $constant ) ? $rc->getReflectionConstant( $constant ) : null;

	ck( $constant . ' is a private constant', null !== $held && $held->isPrivate(), true );
	ck( $constant . ' names a select field of Feedback form 3, read from the class', isset( $fields[ $column ]['type'] ) ? $fields[ $column ]['type'] : null, 'select' );
	ck( $constant . ' is that column', null !== $held ? $held->getValue() : null, $column );
}

$form = $rc->hasConstant( 'FORM' ) ? $rc->getReflectionConstant( 'FORM' ) : null;

ck( 'FORM is the private constant f3, the form the class keeps its final survey under', null !== $form && $form->isPrivate() ? $form->getValue() : null, 'f3' );
ck( 'and Feedback form 3 is the class\'s final form', WPCPM_Student_Feedback::FINAL_FORM, 'f3' );

echo "\n=== The rows carry the enrollment's key ===\n";

// The two lists are private; read them through the reader itself, on the fixture's record.
begin( true, false );
$reader = new ReflectionMethod( 'WPCPM_Outcome_Figures', 'read_record' );
if ( PHP_VERSION_ID < 80100 ) {
	$reader->setAccessible( true );
}
$lists = $reader->invoke( null );
$key   = static function ( $n ) { return sprintf( 'enrSITE%010d', $n ); };

ck( 'every report row\'s id is its enrollment\'s key, in ID order', array_column( $lists['reports'], 'id' ), array( $key( 1 ), $key( 2 ), $key( 3 ), $key( 4 ), $key( 5 ), $key( 9 ) ) );
ck( 'every feedback row\'s id is its enrollment\'s key, in ID order', array_column( $lists['feedback'], 'id' ), array( $key( 1 ), $key( 2 ), $key( 3 ), $key( 6 ) ) );

echo "\n=== Site mode, no enrollment at all ===\n";

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
begin( true, false );

$run = WPCPM_Outcome_Figures::refresh();

ck( 'the run holds the figures with the reason zero', array( $run['result'], $run['reason'] ), array( 'held', 'zero' ) );
ck( 'the rows read are none', $run['rows'], array( 'reports' => 0, 'feedback' => 0 ) );
ck( 'nothing is stored', array_key_exists( WPCPM_Outcome_Figures::OPTION, $GLOBALS['opts'] ), false );
ck( 'no request went to Airtable', array( $GLOBALS['sent'], $GLOBALS['methods'] ), array( array(), array() ) );
ck( 'the record is still empty and nothing was written', array( $GLOBALS['posts'], $GLOBALS['pmeta'], wpcpm_test_writes() ), array( array(), array(), array( 'wp_insert_post' => 0, 'wp_update_post' => 0, 'update_post_meta' => 0, 'add_post_meta' => 0, 'delete_post_meta' => 0 ) ) );
ck( 'the lock is let go', array_key_exists( WPCPM_Outcome_Figures::LOCK_OPTION, $GLOBALS['opts'] ), false );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASSED' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
