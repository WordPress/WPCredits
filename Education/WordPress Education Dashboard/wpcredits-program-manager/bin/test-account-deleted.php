<?php
/**
 * An account deleted while the site keeps the record of students and mentors: `WPCPM_People`'s listener of
 * `delete_user`, the two stores' `release_account()`, and what WordPress's own deletion does after them.
 *
 * What is pinned here and why:
 *
 * - **Before WordPress moves anything.** The listener is hooked to `delete_user` at priority 5, before any other,
 *   and WordPress fires `delete_user` while the account and its posts are untouched. Each enrollment and the mentor
 *   record the account holds gets the author 0 there, so "Attribute all content to" moves none of them and a
 *   deletion without it leaves none under an author that no longer exists. Nothing is deleted.
 * - **Held by its address again.** A released enrollment keeps its stored address exactly as it was, is found by
 *   `by_email()` and not by any account, and can be given an account again (`assign_account()`). One history row
 *   each, data `array( 'account' => false )`, the row before the author; a removed enrollment and a post half written
 *   get the author 0 and no row. The views follow: the list view and the school's roster name no account.
 * - **Who did it.** The actor is the account signed in, on the `manager` ground only when it holds the program's
 *   capability; a site administrator without it, and a command with no `--user`, act on the `system` ground.
 * - **Stopped whole.** A person's lock held by another request, an address changed under the lock, or a row the log
 *   refuses stops the deletion with `wp_die()`, its sentence and 409, before WordPress moves anything; in a bulk
 *   deletion the accounts before the stopped one are released and deleted, it and the ones after it stay as they were.
 * - **Off and frozen.** The release runs in either mode. A freeze stops deletion of an account holding an enrollment
 *   or mentor post at any status, including one half written; an account holding none can still be deleted.
 *
 * WordPress's `wp_delete_user()` is stood in, in core's own order (WordPress 7.1.4,
 * wp-admin/includes/user.php): `delete_user` fired with the account and its posts untouched; then, with a reassign,
 * every post the account authored moved to the other account, else the posts of the types that delete with their user
 * deleted; then the account's meta and the account; then `deleted_user`. `wp_die()` is a stand-in that throws, as
 * the real one ends the request. The stores, the states, the keys, the history, the person's lock (on the options
 * stand-in of `bin/stubs/options-lock-wpdb.php`), the freeze and the views are the real classes.
 *
 * Run from the plugin root:  php bin/test-account-deleted.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']           = array();
$GLOBALS['posts']          = array();
$GLOBALS['pmeta']          = array();
$GLOBALS['post_types']     = array();
$GLOBALS['post_statuses']  = array();
$GLOBALS['hooks']          = array();
$GLOBALS['fired']          = array();
$GLOBALS['users']          = array();
$GLOBALS['umeta']          = array();
$GLOBALS['caps']           = array();
$GLOBALS['current_user']   = 0;
$GLOBALS['people_on_site'] = true;
$GLOBALS['next_post']      = 1000;
$GLOBALS['last_changed']   = 1;
$GLOBALS['cron']           = array();
$GLOBALS['transients']     = array();
$GLOBALS['died']           = array();
$GLOBALS['moves']          = array();
$GLOBALS['post_deletes']   = array();
$GLOBALS['deleted_users']  = array();
$GLOBALS['delete_calls']   = array();
$GLOBALS['mails']          = array();

// What the listener reads while `delete_user` runs, kept only then: every posts query, every post meta read, every
// statement to the lock table, every option read and the setting's read.
$GLOBALS['recording'] = null;

// A request's own copies of each post's row and meta, as WordPress keeps them, for the check that turns them on:
// taken at the first read of a post or when the posts are primed, let go when this request writes that post or asks
// for it with wp_cache_delete(), and never told of another request's write, which goes straight into the tables.
$GLOBALS['request_copies'] = false;
$GLOBALS['pcopies']        = array();
$GLOBALS['mcopies']        = array();

// The live tracks, as the Track Builder compiles them: the one the enrollments below are on.
$GLOBALS['opts']['wpcpm_tracks'] = array(
	'Developer Track' => array(
		'key'   => 'developer',
		'label' => 'Developer Track',
	),
);

// The two status lists the mentors sync reads, as shipped.
$GLOBALS['settings'] = array(
	'student_statuses' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Paused', 'Pending graduation' ),
	'past_statuses'    => array( 'Graduate', 'Dropped out' ),
);

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data( $code = '' ) {
		return $this->data;
	}
}

class WP_Post {
	public $ID            = 0;
	public $post_type     = 'post';
	public $post_status   = 'draft';
	public $post_title    = '';
	public $post_name     = '';
	public $post_author   = '0';
	public $post_content  = '';
	public $post_date_gmt = '';
}

/** An account, as core fills one from the users table: its address and its roles. */
class WP_User {
	public $ID         = 0;
	public $user_email = '';
	public $roles      = array();

	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;

		if ( isset( $GLOBALS['users'][ $this->ID ] ) ) {
			$this->user_email = $GLOBALS['users'][ $this->ID ]['email'];
			$this->roles      = $GLOBALS['users'][ $this->ID ]['roles'];
		}
	}

	public function exists() {
		return isset( $GLOBALS['users'][ $this->ID ] );
	}
}

/** The way `wp_die()` ends a request, here: thrown, with what it was handed. */
class WPCPM_Test_Died extends Exception {
	public $args = array();
}

/** The settings, as far as these classes read them: the one setting of the record, and the status lists. */
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) {
		if ( 'people_on_site' === $key ) {
			wpcpm_test_read( 'setting', $key );

			return $GLOBALS['people_on_site'];
		}

		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}

	public static function get() {
		return $GLOBALS['settings'];
	}
}

/** Keep one read in the recording, while one is kept. */
function wpcpm_test_read( $kind, $what ) {
	if ( is_array( $GLOBALS['recording'] ) ) {
		$GLOBALS['recording'][] = array( $kind, $what );
	}
}

function posts_changed() {
	++$GLOBALS['last_changed'];
}

function wp_cache_get_last_changed( $group ) {
	return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1';
}

function wp_cache_supports( $feature ) {
	return false;
}

function wp_cache_flush_runtime() {
	return false;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function _n( $single, $plural, $number, $domain = null ) {
	return 1 === (int) $number ? $single : $plural;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}

function get_post_stati() {
	return array_merge( array( 'publish', 'draft', 'pending', 'private', 'trash' ), array_keys( $GLOBALS['post_statuses'] ) );
}

function wp_kses_post( $text ) {
	return strip_tags( (string) $text, '<p><br><strong><em>' );
}

function absint( $value ) {
	return abs( (int) $value );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function wp_date( $format, $timestamp = null, $zone = null ) {
	return gmdate( $format, null === $timestamp ? time() : (int) $timestamp );
}

function wp_json_encode( $value, $options = 0 ) {
	return json_encode( $value, $options );
}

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

function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}

function apply_filters( $hook, $value ) {
	return $value;
}

function add_filter() {
	return true;
}

// Every hook added is kept, so a check can read what `init()` hooked.
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback, $priority, $accepted_args );
	return true;
}

function has_action( $hook, $callback = false ) {
	foreach ( $GLOBALS['hooks'] as $added ) {
		if ( $added[0] === $hook && ( false === $callback || $added[1] === $callback ) ) {
			return $added[2];
		}
	}

	return false;
}

/**
 * An action as core runs it: each callback hooked to it, by priority and then in the order hooked, handed as many
 * arguments as it asked for. Every action fired is kept.
 */
function do_action( $hook, ...$args ) {
	$GLOBALS['fired'][] = array( $hook, $args );
	if ( in_array( $hook, array( 'wpcpm_enrollment_changed', 'wpcpm_mentor_rec_changed' ), true ) ) {
		$GLOBALS['action_locks'][] = array( $hook, held_locks() );
	}

	$hooked = array();

	foreach ( $GLOBALS['hooks'] as $i => $added ) {
		if ( $added[0] === $hook ) {
			$hooked[] = array( $added[2], $i, $added );
		}
	}

	usort(
		$hooked,
		static function ( $a, $b ) {
			return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
		}
	);

	foreach ( $hooked as $one ) {
		call_user_func_array( $one[2][1], array_slice( $args, 0, (int) $one[2][3] ) );
	}
}

function wp_die( $message = '', $title = '', $args = array() ) {
	$GLOBALS['died'][] = array( $message, $title, $args );
	$GLOBALS['stop_snapshot'] = array( held_locks(), get_option( WPCPM_People_Views::OPT_LIST ) );

	$died       = new WPCPM_Test_Died( (string) $message );
	$died->args = $args;

	throw $died;
}

function get_current_user_id() {
	return (int) $GLOBALS['current_user'];
}

function user_can( $user, $cap ) {
	$id = $user instanceof WP_User ? $user->ID : (int) $user;

	return isset( $GLOBALS['caps'][ $id ] ) && in_array( $cap, $GLOBALS['caps'][ $id ], true );
}

function current_user_can( $cap ) {
	return user_can( get_current_user_id(), $cap );
}

function register_post_type( $type, $args = array() ) {
	$GLOBALS['post_types'][ $type ] = $args;
}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

// ---- Options ---------------------------------------------------------------------------------------

function get_option( $name, $fallback = false ) {
	wpcpm_test_read( 'option', $name );

	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $name, $GLOBALS['opts'] ) ) {
		return false;
	}

	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['opts'][ $name ] );
	return true;
}

function get_transient( $name ) {
	return array_key_exists( $name, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $name ] : false;
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['transients'][ $name ] = $value;
	return true;
}

function wp_next_scheduled( $hook, $args = array() ) {
	foreach ( $GLOBALS['cron'] as $event ) {
		if ( $event['hook'] === $hook && $event['args'] === $args ) {
			return $event['time'];
		}
	}

	return false;
}

function wp_schedule_single_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['cron'][] = array(
		'time' => $timestamp,
		'hook' => $hook,
		'args' => $args,
	);

	return true;
}

function wp_remote_get( $url, $args = array() ) {
	return new WP_Error( 'wpcpm_test_no_network', 'No network in this suite.' );
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
}

// ---- Posts and post meta ---------------------------------------------------------------------------

/** This request's copy of a post's row, taken from the table when it holds none. */
function copy_post( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['pcopies'] ) ) {
		$GLOBALS['pcopies'][ (int) $id ] = isset( $GLOBALS['posts'][ (int) $id ] ) ? clone $GLOBALS['posts'][ (int) $id ] : null;
	}
}

/** This request's copy of a post's meta, taken from the table when it holds none. */
function copy_meta( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['mcopies'] ) ) {
		$GLOBALS['mcopies'][ (int) $id ] = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	}
}

/** Let go of this request's copies of a post, as core does when the request writes it. */
function forget_copies( $id ) {
	unset( $GLOBALS['pcopies'][ (int) $id ], $GLOBALS['mcopies'][ (int) $id ] );
	posts_changed();
}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		foreach ( (array) $ids as $id ) {
			copy_post( $id );

			if ( $update_meta_cache ) {
				copy_meta( $id );
			}
		}
	}
}

function update_meta_cache( $type, $ids ) {
	if ( 'post' === $type ) {
		_prime_post_caches( $ids, false, true );
	}

	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	if ( 'users' === $group ) {
		unset( $GLOBALS['guard_user_copies'][ (int) $key ] );
	}
	if ( 'posts' === $group ) {
		unset( $GLOBALS['pcopies'][ (int) $key ] );
	}

	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['mcopies'][ (int) $key ] );
	}

	return true;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		copy_post( $id );

		return null === $GLOBALS['pcopies'][ (int) $id ] ? null : clone $GLOBALS['pcopies'][ (int) $id ];
	}

	return isset( $GLOBALS['posts'][ (int) $id ] ) ? clone $GLOBALS['posts'][ (int) $id ] : null;
}

function get_post_status( $id ) {
	$post = get_post( $id );

	return $post ? $post->post_status : false;
}

/** A value as the database gives it back: every scalar a string, an array with its own types. */
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return null === $value ? '' : (string) $value;
}

function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	wpcpm_test_read( 'meta', array( (int) $id, $key ) );

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		copy_meta( $id );
		$all = $GLOBALS['mcopies'][ (int) $id ];
	} else {
		$all = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	}

	if ( '' === $key ) {
		return array_map(
			static function ( $rows ) {
				return array_map( 'wpcpm_test_as_meta', $rows );
			},
			$all
		);
	}

	$rows = isset( $all[ $key ] ) ? array_map( 'wpcpm_test_as_meta', $all[ $key ] ) : array();

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

// As core's: unslashed on the way in; false for a value already held, and for a write the database refuses.
function update_post_meta( $id, $key, $value, $prev = '' ) {
	$value = wp_unslash( $value );
	$had   = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( 1 === count( $had ) && wpcpm_test_as_meta( $had[0] ) === wpcpm_test_as_meta( $value ) && gettype( $had[0] ) === gettype( $value ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	forget_copies( $id );

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wp_unslash( $value );
	forget_copies( $id );

	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	if ( ! isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	if ( '' === $value ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	} else {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array_values(
			array_filter(
				$GLOBALS['pmeta'][ (int) $id ][ $key ],
				static function ( $row ) use ( $value ) {
					return wpcpm_test_as_meta( $row ) !== wpcpm_test_as_meta( $value );
				}
			)
		);
	}

	forget_copies( $id );

	return true;
}

/**
 * A post written: the next free ID, its type, status, title, content and author. A history row the log refuses is
 * answered as core answers a refused insert, with a WP_Error (`$GLOBALS['refuse_row']`: the how-many-th row from now
 * is refused).
 */
function wp_insert_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );

	if ( isset( $postarr['post_type'] ) && 'wpcpm_audit_entry' === $postarr['post_type'] && isset( $GLOBALS['refuse_row'] ) ) {
		--$GLOBALS['refuse_row'];

		if ( 0 === $GLOBALS['refuse_row'] ) {
			unset( $GLOBALS['refuse_row'] );

			return $wp_error ? new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ) : 0;
		}
	}

	$id   = $GLOBALS['next_post']++;
	$post = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_content', 'post_name' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}

	$post->ID                = $id;
	$post->post_author       = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';
	$post->post_date_gmt     = gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $id ] = $post;
	forget_copies( $id );

	return $id;
}

/**
 * A post's status or author written to the table, and this request's copies of it let go, as core's
 * clean_post_cache() does. A post named in `$GLOBALS['refuse_update']` is refused, as a database may.
 */
function wp_update_post( $postarr, $wp_error = false ) {
	// As core's: what it is handed is unslashed, as the insert's is.
	$postarr = wp_unslash( $postarr );
	$id      = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;

	if ( ! isset( $GLOBALS['posts'][ $id ] ) || ( isset( $GLOBALS['refuse_update'] ) && $GLOBALS['refuse_update'] === $id ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'Could not update post in the database.' ) : 0;
	}

	$GLOBALS['updated_posts'][] = $id;
	$post                       = clone $GLOBALS['posts'][ $id ];

	foreach ( array( 'post_status', 'post_author', 'post_title', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = 'post_author' === $field ? (string) (int) $postarr[ $field ] : $postarr[ $field ];
		}
	}

	$GLOBALS['posts'][ $id ] = $post;
	forget_copies( $id );

	return $id;
}

function wp_delete_post( $id, $force = false ) {
	$GLOBALS['post_deletes'][] = (int) $id;
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );
	forget_copies( $id );

	return true;
}

/**
 * The posts query, as WP_Query answers the ones these classes make: by type; by the statuses named (one nobody
 * registered dropped, as WP_Query drops it); by author, or a list of authors; by title; by one meta key holding a value
 * (compared without regard to case, as the database compares it); in post ID order. It reads the tables, past the
 * request's copies. Every call is kept in the recording.
 */
function get_posts( $args = array() ) {
	if ( ! empty( $GLOBALS['empty_cached_lookup'] ) ) {
		unset( $GLOBALS['empty_cached_lookup'] );
		if ( empty( $args['cache_results'] ) && array_key_exists( 'cache_results', $args ) ) {
			// The database is read below when cached query results are disabled.
		} else {
			return array();
		}
	}
	if ( isset( $GLOBALS['at_lookup'] ) ) {
		$door = $GLOBALS['at_lookup'];
		unset( $GLOBALS['at_lookup'] );
		$door();
	}
	wpcpm_test_read( 'get_posts', $args );

	$known    = array_merge( array( 'publish', 'draft', 'pending', 'private', 'trash' ), array_keys( $GLOBALS['post_statuses'] ) );
	$statuses = array_intersect( (array) ( isset( $args['post_status'] ) ? $args['post_status'] : 'publish' ), $known );
	$out      = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && ! in_array( $post->post_type, (array) $args['post_type'], true ) ) {
			continue;
		}

		if ( ! in_array( $post->post_status, $statuses, true ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( $post->post_title, (string) $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$have = isset( $GLOBALS['pmeta'][ $post->ID ][ $args['meta_key'] ] ) ? $GLOBALS['pmeta'][ $post->ID ][ $args['meta_key'] ] : array();

			if ( array_key_exists( 'meta_value', $args ) ) {
				$match = false;

				foreach ( $have as $value ) {
					if ( is_scalar( $value ) && 0 === strcasecmp( (string) $value, (string) $args['meta_value'] ) ) {
						$match = true;
					}
				}

				if ( ! $match ) {
					continue;
				}
			} elseif ( array() === $have ) {
				continue;
			}
		}

		$out[] = $post;
	}

	usort(
		$out,
		static function ( $a, $b ) {
			return $a->ID - $b->ID;
		}
	);

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}

	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		return array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}

	return array_map(
		static function ( $post ) {
			return clone $post;
		},
		$out
	);
}

// ---- Accounts and their meta -----------------------------------------------------------------------

function get_userdata( $id ) {
	if ( isset( $GLOBALS['guard_user_copies'][ (int) $id ] ) ) {
		return $GLOBALS['guard_user_copies'][ (int) $id ];
	}
	return isset( $GLOBALS['users'][ (int) $id ] ) ? new WP_User( (int) $id ) : false;
}

function get_user_by( $field, $value ) {
	if ( 'id' === $field || 'ID' === $field ) {
		return get_userdata( $value );
	}

	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( 'email' === $field && 0 === strcasecmp( $user['email'], trim( (string) $value ) ) ) {
			return new WP_User( $id );
		}
	}

	return false;
}

function get_users( $args = array() ) {
	$out    = array();
	$fields = isset( $args['fields'] ) ? $args['fields'] : '';
	$keys   = array();

	if ( isset( $args['meta_key'] ) ) {
		$keys[] = $args['meta_key'];
	}

	foreach ( isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array() as $clause ) {
		if ( is_array( $clause ) && isset( $clause['key'] ) ) {
			$keys[] = $clause['key'];
		}
	}

	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( ! isset( $GLOBALS['users'][ $id ] ) || ( array() !== $keys && array() === array_intersect( $keys, array_keys( $meta ) ) ) ) {
			continue;
		}

		$out[] = 'ID' === $fields ? (string) $id : new WP_User( $id );
	}

	return $out;
}

function get_user_meta( $id, $key = '', $single = false ) {
	$held = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : '';

	return $single ? $held : ( '' === $held ? array() : array( $held ) );
}

function update_user_meta( $id, $key, $value ) {
	$GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value );
	return true;
}

function add_user_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value );
	return true;
}

function delete_user_meta( $id, $key, $value = '' ) {
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return true;
}

/**
 * WordPress's own deletion of an account, in core's order (WordPress 7.1.4, wp-admin/includes/user.php,
 * `wp_delete_user()`): `delete_user` fired while the account and its posts are untouched; then, given a reassign,
 * every post the account authored moved to that account, else every post of a type that deletes with its user
 * deleted (`delete_with_user` true, or not set on a type that supports an author); then the account's meta and the
 * account; then `deleted_user`. What the listener reads while `delete_user` runs is recorded.
 *
 * @param mixed $id       The account.
 * @param mixed $reassign The account its posts go to, or null.
 * @return bool
 */
function wp_delete_user( $id, $reassign = null ) {
	if ( ! is_numeric( $id ) ) {
		return false;
	}

	$id   = (int) $id;
	$user = new WP_User( $id );

	if ( ! $user->exists() ) {
		return false;
	}

	if ( 'novalue' === $reassign ) {
		$reassign = null;
	} elseif ( null !== $reassign ) {
		$reassign = (int) $reassign;
	}

	$GLOBALS['delete_calls'][] = $id;
	$GLOBALS['recording']      = array();

	try {
		do_action( 'delete_user', $id, $reassign, $user );
	} finally {
		$GLOBALS['heard']     = $GLOBALS['recording'];
		$GLOBALS['recording'] = null;
	}

	foreach ( $GLOBALS['posts'] as $post_id => $post ) {
		if ( (int) $post->post_author !== $id ) {
			continue;
		}

		if ( null !== $reassign ) {
			$moved              = clone $post;
			$moved->post_author = (string) $reassign;

			$GLOBALS['posts'][ $post_id ] = $moved;
			$GLOBALS['moves'][]           = array( $post_id, $id, $reassign );
			forget_copies( $post_id );
			continue;
		}

		$type    = isset( $GLOBALS['post_types'][ $post->post_type ] ) ? $GLOBALS['post_types'][ $post->post_type ] : array();
		$with    = array_key_exists( 'delete_with_user', $type ) ? $type['delete_with_user'] : null;
		$authors = isset( $type['supports'] ) && in_array( 'author', (array) $type['supports'], true );

		if ( true === $with || ( null === $with && $authors ) ) {
			wp_delete_post( $post_id, true );
		}
	}

	unset( $GLOBALS['umeta'][ $id ], $GLOBALS['users'][ $id ] );
	$GLOBALS['deleted_users'][] = $id;

	do_action( 'deleted_user', $id, $reassign, $user );

	return true;
}

/** A bulk deletion, as wp-admin/users.php makes one: `wp_delete_user()` for each account in turn. */
function wpcpm_test_bulk_delete( array $ids, $reassign ) {
	foreach ( $ids as $id ) {
		wp_delete_user( $id, $reassign );
	}
}

// The options table as the person's lock reaches it, past every copy: `$GLOBALS['opts']`.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';

/**
 * The same table, every statement kept in the recording, and one door: `$GLOBALS['at_person_lock']`, called once in
 * the moment before the next person's lock is taken, where another request is played.
 */
class WPCPM_Test_Deleted_Wpdb extends WPCPM_Test_Options_Wpdb {
	public function query( $sql ) {
		wpcpm_test_read( 'lock', (string) $sql );
		if ( preg_match( "/VALUES \('([^']+)'/", (string) $sql, $lock_match ) ) {
			$GLOBALS['lock_attempts'][] = $lock_match[1];
			if ( 0 === strpos( $lock_match[1], 'wpcpm_mrec_' ) && isset( $GLOBALS['at_mentor_lock'] ) ) {
				$door = $GLOBALS['at_mentor_lock'];
				unset( $GLOBALS['at_mentor_lock'] );
				$door();
			}
		}

		if ( isset( $GLOBALS['at_person_lock'] ) && is_callable( $GLOBALS['at_person_lock'] ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) && false !== strpos( (string) $sql, "VALUES ('wpcpm_person_" ) ) {
			$door = $GLOBALS['at_person_lock'];
			unset( $GLOBALS['at_person_lock'] );
			$door();
		}

		return parent::query( $sql );
	}

	public function get_var( $sql ) {
		wpcpm_test_read( 'lock', (string) $sql );

		return parent::get_var( $sql );
	}
}
$GLOBALS['wpdb'] = new WPCPM_Test_Deleted_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';
WPCPM_Tracks::live();
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

WPCPM_Enrollments::register_post_type();
WPCPM_Enrollments::register_post_status();
WPCPM_Mentor_Records::register_post_type();
WPCPM_Institution_Audit::register_post_type();
WPCPM_People_Views::init();

$listening = is_callable( array( 'WPCPM_People', 'init' ) );

if ( $listening ) {
	$hooks_before = count( $GLOBALS['hooks'] );
	WPCPM_People::init();
	$people_hooks = array_slice( $GLOBALS['hooks'], $hooks_before );
} else {
	$people_hooks = array();
}

$fails = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fails, $total;
	++$total;
	$ok = $actual === $expected;

	if ( ! $ok ) {
		++$fails;
	}

	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";

	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/** A WP_Error as its code and sentence, anything else as itself. */
function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/** A store's method, or the word that it is not there yet. */
function call_store( $class, $method, ...$args ) {
	return is_callable( array( $class, $method ) ) ? call_user_func_array( array( $class, $method ), $args ) : new WP_Error( 'wpcpm_test_missing', $class . '::' . $method . '() is not there' );
}

const SCHOOL_A       = 'recSCHOOLA0000001';
const PADURE         = 'padure@example.org';
const SAID_STUDENT   = 'The student\'s account was deleted, so the enrollment is held by its address again.';
const SAID_NOBODY    = 'The student\'s account was deleted. The enrollment holds no address, so nobody holds it now.';
const SAID_MENTOR    = 'The mentor\'s account was deleted, so nobody holds this mentor record now.';
const SAID_REFUSED   = 'The account was not deleted: the site could not take it off the students\' and mentors\' record just now. Try again in a minute.';

/**
 * A site with nobody on it but the Administrator 7 (signed in, with the program's capability) and the account 82 the
 * posts are given to, the setting as asked, and nothing frozen.
 */
function reset_site( $on = true ) {
	$GLOBALS['opts']           = array( 'wpcpm_tracks' => $GLOBALS['opts']['wpcpm_tracks'] );
	$GLOBALS['posts']          = array();
	$GLOBALS['pmeta']          = array();
	$GLOBALS['umeta']          = array();
	$GLOBALS['fired']          = array();
	$GLOBALS['died']           = array();
	$GLOBALS['moves']          = array();
	$GLOBALS['post_deletes']   = array();
	$GLOBALS['deleted_users']  = array();
	$GLOBALS['delete_calls']   = array();
	$GLOBALS['cron']           = array();
	$GLOBALS['request_copies'] = false;
	$GLOBALS['pcopies']        = array();
	$GLOBALS['mcopies']        = array();
	$GLOBALS['heard']          = null;
	$GLOBALS['action_locks']   = array();
	$GLOBALS['lock_attempts']  = array();
	$GLOBALS['stop_snapshot']  = null;
	$GLOBALS['people_on_site'] = $on;
	$GLOBALS['current_user']   = 7;
	$GLOBALS['caps']           = array( 7 => array( WPCPM_Roles::CAP_MANAGE, 'delete_users' ) );
	$GLOBALS['users']          = array(
		7  => array(
			'email' => 'administrator.seven@example.org',
			'roles' => array( 'administrator' ),
		),
		82 => array(
			'email' => 'heir.eighty-two@example.org',
			'roles' => array( 'subscriber' ),
		),
	);
	unset( $GLOBALS['refuse_row'], $GLOBALS['refuse_update'], $GLOBALS['at_person_lock'], $GLOBALS['at_mentor_lock'] );
	posts_changed();
}

function put_account( $id, $email ) {
	$GLOBALS['users'][ $id ] = array(
		'email' => $email,
		'roles' => array( 'subscriber' ),
	);
}

/** An enrollment made by the store itself, as an import makes one. */
function enrol( $user_id, array $fields ) {
	$post_id = WPCPM_Enrollments::insert(
		array_merge(
			array(
				'name'   => 'Pădure Înaltă',
				'email'  => PADURE,
				'track'  => 'developer',
				'status' => 'Developer Track',
				'start'  => '2026-09-01',
			),
			$fields,
			array( 'user_id' => $user_id )
		),
		0,
		'system',
		'import'
	);

	if ( ! is_int( $post_id ) ) {
		echo 'SETUP enrollment refused: ' . var_export( said( $post_id ), true ) . "\n";
		exit( 1 );
	}

	return $post_id;
}

/** Account 81 and its two enrollments: one current at School A, one graduated before it. */
function padure_scene( $on = true ) {
	reset_site( $on );
	put_account( 81, PADURE );

	$current  = enrol(
		81,
		array(
			'key'         => 'enrSITE0000000081',
			'state'       => 'enrolled',
			'institution' => SCHOOL_A,
		)
	);
	$imported = enrol(
		81,
		array(
			'key'   => 'recREP0000000081A',
			'state' => 'graduated',
			'start' => '2025-02-01',
		)
	);

	if ( $on ) {
		WPCPM_People_Views::rebuild_all();
	}

	$GLOBALS['fired'] = array();

	return array( $current, $imported );
}

/** Lock rows still present at this instant, including another request's rows. */
function held_locks() {
	return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_account_delete_' ) || 0 === strpos( $name, 'wpcpm_person_' ) || 0 === strpos( $name, 'wpcpm_mrec_' ) || 'wpcpm_people_views' === $name; } ) );
}

function make_mentor( $account = 83, $key = 'mntSITE0000000083' ) {
	put_account( $account, 'quill.mentor@example.org' );
	return WPCPM_Mentor_Records::insert( array( 'key' => $key, 'state' => 'active', 'user_id' => $account, 'name' => 'Brindle Quillfeather', 'email' => 'quill.mentor@example.org', 'since' => '2026-03-01' ), 0, 'system' );
}

/** Delete an account as WordPress does; the stop of `wp_die()`, when it came, is answered. */
function delete_account( $id, $reassign = null ) {
	try {
		wp_delete_user( $id, $reassign );
	} catch ( WPCPM_Test_Died $died ) {
		return $died;
	}

	return null;
}

function author_of( $post_id ) {
	return isset( $GLOBALS['posts'][ $post_id ] ) ? (int) $GLOBALS['posts'][ $post_id ]->post_author : null;
}

/** Every history row about an enrollment or a mentor record, oldest first: kind, message, data, actor, ground. */
function rows_about( $meta_key, $key ) {
	$rows = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'wpcpm_audit_entry' !== $post->post_type || ! isset( $GLOBALS['pmeta'][ $id ][ $meta_key ] ) || $GLOBALS['pmeta'][ $id ][ $meta_key ][0] !== $key ) {
			continue;
		}

		$rows[] = array(
			'kind'    => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_kind'][0],
			'message' => $post->post_content,
			'data'    => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_data'][0],
			'actor'   => (int) $GLOBALS['pmeta'][ $id ]['_wpcpm_log_actor'][0],
			'ground'  => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_ground'][0],
		);
	}

	return $rows;
}

function enr_rows( $key ) {
	return rows_about( '_wpcpm_log_enrollment', $key );
}

/** The newest history row about an enrollment, or null. */
function last_row( $key ) {
	$rows = enr_rows( $key );

	return array() === $rows ? null : $rows[ count( $rows ) - 1 ];
}

function mrec_rows( $key ) {
	return rows_about( '_wpcpm_log_mentor_rec', $key );
}

/** How many history rows the site holds. */
function audit_count() {
	return count(
		array_filter(
			$GLOBALS['posts'],
			static function ( $post ) {
				return 'wpcpm_audit_entry' === $post->post_type;
			}
		)
	);
}

/** The actions fired of one name, each as its arguments. */
function fired_of( $hook ) {
	$out = array();

	foreach ( $GLOBALS['fired'] as $fired ) {
		if ( $hook === $fired[0] ) {
			$out[] = $fired[1];
		}
	}

	return $out;
}

/** The posts an account authors now. */
function authored_by( $id ) {
	return array_keys(
		array_filter(
			$GLOBALS['posts'],
			static function ( $post ) use ( $id ) {
				return (int) $post->post_author === $id;
			}
		)
	);
}

/** What a stop of `wp_die()` showed: the sentence as the page shows it, the raw message, and the response. */
function stop_of( $died ) {
	if ( ! $died instanceof WPCPM_Test_Died ) {
		return null;
	}

	return array( html_entity_decode( $died->getMessage(), ENT_QUOTES ), $died->getMessage() === SAID_REFUSED, isset( $died->args['response'] ) ? $died->args['response'] : null );
}

$released_row = array(
	'kind'    => 'enrollment_changed',
	'message' => SAID_STUDENT,
	'data'    => array( 'account' => false ),
	'actor'   => 7,
	'ground'  => 'manager',
);

echo "=== The listener is hooked before any other ===\n";

ck( 'WPCPM_People::init() hooks delete_user to on_account_deleted() at priority 5 with three arguments, and hooks cleanup after deletion', $people_hooks, array( array( 'delete_user', array( 'WPCPM_People', 'on_account_deleted' ), 5, 3 ), array( 'deleted_user', array( 'WPCPM_People', 'after_account_deleted' ), 5, 1 ), array( 'shutdown', array( 'WPCPM_People', 'release_deletion_guards' ), 5, 1 ) ) );

$listeners = array();
$it        = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	if ( preg_match_all( "/add_action\(\s*'(delete_user|deleted_user)'\s*,\s*array\(\s*__CLASS__\s*,\s*'([a-z_]+)'\s*\)\s*,\s*(\d+)/", (string) file_get_contents( (string) $file ), $found, PREG_SET_ORDER ) ) {
		foreach ( $found as $one ) {
			$listeners[] = substr( (string) $file, strlen( WPCPM_PLUGIN_DIR ) ) . ' ' . $one[1] . ' ' . $one[2] . ' ' . $one[3];
		}
	}
}
sort( $listeners );
ck( 'the plugin\'s listeners of an account\'s deletion: this one at 5, the tutor\'s memory and its transcript at 10, and no other', $listeners, array( 'includes/modules/class-wpcpm-people.php delete_user on_account_deleted 5', 'includes/modules/class-wpcpm-people.php deleted_user after_account_deleted 5', 'includes/modules/class-wpcpm-tutor-memory.php delete_user forget_account 10', 'includes/modules/class-wpcpm-tutor-store.php delete_user forget_account 10' ) );
ck( 'and the plugin boots it right after the views\' listeners', false !== strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ), "WPCPM_People_Views::init();\n	// " ) && 1 === preg_match( '/WPCPM_People_Views::init\(\);\n(?:	\/\/[^\n]*\n)+	WPCPM_People::init\(\);\n/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ) ), true );

echo "\n=== Deleted with \"Attribute all content to\" ===\n";

list( $p1, $p2 ) = padure_scene();
$list_before     = get_option( WPCPM_People_Views::OPT_LIST );
ck( 'before: the list view holds both enrollments under account 81', array( $list_before['enrollments']['enrSITE0000000081']['user_id'] ?? null, $list_before['enrollments']['recREP0000000081A']['user_id'] ?? null ), array( 81, 81 ) );
$rows_before = array( count( enr_rows( 'enrSITE0000000081' ) ), count( enr_rows( 'recREP0000000081A' ) ) );
$died        = delete_account( 81, 82 );
ck( 'the deletion went through', array( stop_of( $died ), $GLOBALS['deleted_users'] ), array( null, array( 81 ) ) );
ck( 'both enrollments are held by nobody\'s account: the author 0', array( author_of( $p1 ), author_of( $p2 ) ), array( 0, 0 ) );
ck( 'both keep the address they held, exactly', array( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_enr_email'], $GLOBALS['pmeta'][ $p2 ]['_wpcpm_enr_email'] ), array( array( PADURE ), array( PADURE ) ) );
ck( 'WordPress moved nothing to account 82: by_person( 82 ) is empty, and no post is its', array( WPCPM_Enrollments::by_person( 82 ), authored_by( 82 ), $GLOBALS['moves'] ), array( array(), array(), array() ) );
ck( 'by_email() finds both, by start date', WPCPM_Enrollments::by_email( PADURE ), array( $p2, $p1 ) );
ck( 'each holds one row more, the history\'s own count', array( count( enr_rows( 'enrSITE0000000081' ) ) - $rows_before[0], count( enr_rows( 'recREP0000000081A' ) ) - $rows_before[1] ), array( 1, 1 ) );
ck( 'each new row: enrollment_changed, the sentence letter for letter, data exactly the account taken off, actor 7 on the manager ground', array( last_row( 'enrSITE0000000081' ), last_row( 'recREP0000000081A' ) ), array( $released_row, $released_row ) );
ck( 'two wpcpm_enrollment_changed, in post order, user_id from 81 to 0, by the Administrator 7', fired_of( 'wpcpm_enrollment_changed' ), array( array( 'enrSITE0000000081', array( 'user_id' => array( 'from' => 81, 'to' => 0 ) ), 7 ), array( 'recREP0000000081A', array( 'user_id' => array( 'from' => 81, 'to' => 0 ) ), 7 ) ) );
$list_after = get_option( WPCPM_People_Views::OPT_LIST );
ck( 'the list view\'s two rows hold user_id 0', array( $list_after['enrollments']['enrSITE0000000081']['user_id'] ?? null, $list_after['enrollments']['recREP0000000081A']['user_id'] ?? null ), array( 0, 0 ) );
$roster = WPCPM_Roster_Index::rows( SCHOOL_A );
ck( 'School A\'s roster holds the enrollment, and names no account 81', array( count( $roster ), array_values( array_map( 'intval', array_column( $roster, 'user_id' ) ) ) ), array( 1, array( 0 ) ) );
ck( 'nothing is deleted: both posts are there, at their statuses and states', array( get_post_status( $p1 ), get_post_status( $p2 ), WPCPM_Enrollments::get( $p1 )['state'], WPCPM_Enrollments::get( $p2 )['state'], $GLOBALS['post_deletes'] ), array( 'private', 'private', 'enrolled', 'graduated', array() ) );
ck( 'no lock is left behind', array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_account_delete_' ) || 0 === strpos( $name, 'wpcpm_person_' ) || 0 === strpos( $name, 'wpcpm_mrec_' ); } ) ), array() );

echo "\n=== Given an account again ===\n";

put_account( 84, PADURE );
ck( 'an account made with the same address is given the enrollment: assign_account() answers true', array( WPCPM_Enrollments::assign_account( $p1, 84, 7, 'manager' ), author_of( $p1 ) ), array( true, 84 ) );

echo "\n=== Deleted with no reassign ===\n";

list( $p1, $p2 ) = padure_scene();
$died            = delete_account( 81 );
ck( 'the deletion went through, both enrollments at the author 0, the addresses kept', array( stop_of( $died ), author_of( $p1 ), author_of( $p2 ), WPCPM_Enrollments::get( $p1 )['email'], WPCPM_Enrollments::get( $p2 )['email'] ), array( null, 0, 0, PADURE, PADURE ) );
ck( 'both posts are still there, at their statuses: WordPress deleted none', array( get_post_status( $p1 ), get_post_status( $p2 ), $GLOBALS['post_deletes'] ), array( 'private', 'private', array() ) );
ck( 'by_email() finds both, and each has its row', array( WPCPM_Enrollments::by_email( PADURE ), last_row( 'enrSITE0000000081' ), last_row( 'recREP0000000081A' ) ), array( array( $p2, $p1 ), $released_row, $released_row ) );
ck( 'two wpcpm_enrollment_changed from 81 to 0', count( fired_of( 'wpcpm_enrollment_changed' ) ), 2 );

echo "\n=== A mentor's account ===\n";

reset_site();
put_account( 83, 'quill.mentor@example.org' );
put_account( 85, 'tamsin.vole@example.org' );
$mrec = WPCPM_Mentor_Records::insert(
	array(
		'key'     => 'mntSITE0000000083',
		'state'   => 'active',
		'user_id' => 83,
		'name'    => 'Brindle Quillfeather',
		'email'   => 'quill.mentor@example.org',
		'profile' => 'quill-example',
		'since'   => '2026-03-01',
	),
	0,
	'system'
);
enrol(
	85,
	array(
		'key'         => 'enrSITE0000000085',
		'name'        => 'Tamsin Vole',
		'email'       => 'tamsin.vole@example.org',
		'state'       => 'enrolled',
		'institution' => SCHOOL_A,
		'mentor'      => 'mntSITE0000000083',
	)
);
WPCPM_People_Views::rebuild_all();
$GLOBALS['fired'] = array();
ck( 'before: the mentor\'s list on account 83 holds its student', count( (array) get_user_meta( 83, 'wpcpm_mentees', true ) ), 1 );
$mrec_rows = count( mrec_rows( 'mntSITE0000000083' ) );
$died      = delete_account( 83, 82 );
$mentor_queries = array_values( array_filter( $GLOBALS['heard'], static function ( $entry ) {
	return 'get_posts' === $entry[0] && WPCPM_Mentor_Records::POST_TYPE === ( $entry[1]['post_type'] ?? '' ) && 83 === ( $entry[1]['author'] ?? null ) && -1 === ( $entry[1]['numberposts'] ?? null );
} ) );
ck( 'mentor discovery explicitly requests ascending post ID order', array( $mentor_queries[0][1]['orderby'] ?? null, $mentor_queries[0][1]['order'] ?? null ), array( 'ID', 'ASC' ) );
$record    = WPCPM_Mentor_Records::get( $mrec );
ck( 'the deletion went through; the record\'s author is 0, its state still active, since and the name kept', array( stop_of( $died ), $record['user_id'], $record['state'], $record['since'], $record['name'] ), array( null, 0, 'active', '2026-03-01', 'Brindle Quillfeather' ) );
ck( 'one row, the mentor\'s sentence, data exactly the account taken off, actor 7 on the manager ground', array( count( mrec_rows( 'mntSITE0000000083' ) ) - $mrec_rows, mrec_rows( 'mntSITE0000000083' )[ count( mrec_rows( 'mntSITE0000000083' ) ) - 1 ] ), array( 1, array( 'kind' => 'mentor_rec_changed', 'message' => SAID_MENTOR, 'data' => array( 'account' => false ), 'actor' => 7, 'ground' => 'manager' ) ) );
ck( 'the record did not follow the reassign: for_user( 82 ) is 0', array( WPCPM_Mentor_Records::for_user( 82 ), authored_by( 82 ) ), array( 0, array() ) );
ck( 'one wpcpm_mentor_rec_changed, user_id from 83 to 0', fired_of( 'wpcpm_mentor_rec_changed' ), array( array( 'mntSITE0000000083', array( 'user_id' => array( 'from' => 83, 'to' => 0 ) ), 7 ) ) );
$sponsorship = get_option( WPCPM_Mentors_Sync::OPT_SPONSORSHIP );
$list_after  = get_option( WPCPM_People_Views::OPT_LIST );
$directory   = get_option( WPCPM_Mentor_Directory::OPTION );
ck( 'no row of the directory, the sponsorship index or the list view names account 83', array( isset( $directory['rows']['mntSITE0000000083'] ), $sponsorship['rows']['mntSITE0000000083']['user_id'] ?? null, $list_after['mentors']['mntSITE0000000083']['user_id'] ?? null, false !== strpos( serialize( $directory ), 'i:83;' ) ), array( true, 0, 0, false ) );

echo "\n=== A removed enrollment and a post half written ===\n";

reset_site();
put_account( 81, PADURE );
$removed = enrol(
	81,
	array(
		'key'   => 'enrSITE00000081RM',
		'state' => 'dropped_out',
	)
);
WPCPM_Enrollments::remove( 'enrSITE00000081RM', 7 );
$half                                     = wp_insert_post(
	array(
		'post_type'   => WPCPM_Enrollments::POST_TYPE,
		'post_status' => 'private',
		'post_title'  => 'enrSITE00000081HW',
		'post_author' => 81,
	)
);
$GLOBALS['pmeta'][ $half ]['_wpcpm_enr_email'] = array( PADURE );
$GLOBALS['fired']                              = array();
$rows                                          = audit_count();
$died                                          = delete_account( 81, 82 );
ck( 'the deletion went through; both at the author 0, the removed one still removed', array( stop_of( $died ), author_of( $removed ), author_of( $half ), get_post_status( $removed ) ), array( null, 0, 0, 'wpcpm_removed' ) );
ck( 'no row and no action for either', array( audit_count() - $rows, fired_of( 'wpcpm_enrollment_changed' ) ), array( 0, array() ) );

echo "\n=== An enrollment with no address ===\n";

reset_site();
put_account( 81, PADURE );
$bare = enrol(
	81,
	array(
		'key'   => 'enrSITE00000081NA',
		'email' => '',
		'state' => 'enrolled',
	)
);
$died = delete_account( 81, 82 );
ck( 'the author 0, and the second sentence', array( stop_of( $died ), author_of( $bare ), last_row( 'enrSITE00000081NA' )['message'] ), array( null, 0, SAID_NOBODY ) );

echo "\n=== Who deleted it ===\n";

list( $p1 ) = padure_scene();
$GLOBALS['current_user'] = 0;
delete_account( 81, 82 );
$last = last_row( 'enrSITE0000000081' );
ck( 'a command with no --user: actor 0 on the system ground, in the row and the action', array( $last['actor'], $last['ground'], fired_of( 'wpcpm_enrollment_changed' )[0][2] ?? null ), array( 0, 'system', 0 ) );

list( $p1 ) = padure_scene();
$GLOBALS['users'][8]     = array(
	'email' => 'site.admin.eight@example.org',
	'roles' => array( 'administrator' ),
);
$GLOBALS['caps'][8]      = array( 'delete_users', 'manage_options', 'edit_users' );
$GLOBALS['current_user'] = 8;
delete_account( 81, 82 );
$last = last_row( 'enrSITE0000000081' );
ck( 'a site administrator without the program\'s capability: actor 8 on the system ground', array( $last['actor'], $last['ground'] ), array( 8, 'system' ) );

echo "\n=== A lock held by another request stops the deletion whole ===\n";

foreach ( array( 'the account\'s lock' => 'wpcpm_person_81', 'the address\'s lock' => WPCPM_Enrollments::lock_name( 0, PADURE ) ) as $which => $lock ) {
	list( $p1, $p2 ) = padure_scene();
	$GLOBALS['opts'][ $lock ] = (string) ( time() + 600 );
	$rows                     = audit_count();
	$died                     = delete_account( 81, 82 );
	ck( $which . ' held: wp_die() with the sentence letter for letter, escaped, and 409', stop_of( $died ), array( SAID_REFUSED, true, 409 ) );
	ck( 'at a refused lock stop only the other request holds its row, and the view stays whole', array( $GLOBALS['stop_snapshot'][0], $GLOBALS['stop_snapshot'][1]['enrollments']['enrSITE0000000081']['user_id'] ?? null ), array( array( $lock ), 81 ) );
	ck( $which . ' held: no author changed, no row, no action, nothing moved to 82, and the account is still there', array( author_of( $p1 ), author_of( $p2 ), audit_count() - $rows, fired_of( 'wpcpm_enrollment_changed' ), $GLOBALS['moves'], isset( $GLOBALS['users'][81] ) ), array( 81, 81, 0, array(), array(), true ) );
}

echo "\n=== The address read again once the locks are taken ===\n";

list( $p1, $p2 ) = padure_scene();
$GLOBALS['request_copies'] = true;
WPCPM_Enrollments::get( $p1 );
$GLOBALS['at_person_lock'] = static function () use ( $p1 ) {
	// Another request gives the enrollment another address between this request's read and its lock.
	$GLOBALS['pmeta'][ $p1 ]['_wpcpm_enr_email'] = array( 'moved.away@example.org' );
};
$rows                      = audit_count();
$died                      = delete_account( 81, 82 );
$GLOBALS['request_copies'] = false;
ck( 'an address changed under the lock: the deletion stopped with the sentence', stop_of( $died ), array( SAID_REFUSED, true, 409 ) );
ck( 'and nothing written: both still 81\'s, no row, nothing moved', array( author_of( $p1 ), author_of( $p2 ), audit_count() - $rows, $GLOBALS['moves'] ), array( 81, 81, 0, array() ) );

echo "\n=== A row the log refuses ===\n";

list( $p1, $p2 ) = padure_scene();
$GLOBALS['refuse_row'] = 2;
$died                  = delete_account( 81, 82 );
ck( 'the second row refused: the deletion stopped with the sentence', stop_of( $died ), array( SAID_REFUSED, true, 409 ) );
ck( 'the first enrollment released and announced, the second still 81\'s with no row, nothing moved to 82', array( author_of( $p1 ), author_of( $p2 ), last_row( 'enrSITE0000000081' )['message'], count( enr_rows( 'recREP0000000081A' ) ), count( fired_of( 'wpcpm_enrollment_changed' ) ), $GLOBALS['moves'], isset( $GLOBALS['users'][81] ) ), array( 0, 81, SAID_STUDENT, 1, 1, array(), true ) );
ck( 'at the stop every lock is released and the first list row rebuilt', array( $GLOBALS['stop_snapshot'][0], $GLOBALS['stop_snapshot'][1]['enrollments']['enrSITE0000000081']['user_id'] ?? null, $GLOBALS['stop_snapshot'][1]['enrollments']['recREP0000000081A']['user_id'] ?? null ), array( array(), 0, 81 ) );

list( $p1, $p2 ) = padure_scene();
$GLOBALS['refuse_update'] = $p1;
$rows_p1                  = count( enr_rows( 'enrSITE0000000081' ) );
$died                     = delete_account( 81, 82 );
unset( $GLOBALS['refuse_update'] );
ck( 'an author the database refuses: stopped, its row left, the author 81, the next post not touched', array( stop_of( $died ), author_of( $p1 ), count( enr_rows( 'enrSITE0000000081' ) ) - $rows_p1, author_of( $p2 ), count( enr_rows( 'recREP0000000081A' ) ), $GLOBALS['moves'] ), array( array( SAID_REFUSED, true, 409 ), 81, 1, 81, 1, array() ) );

echo "\n=== Two current enrollments at one address ===\n";

list( $p1, $p2 ) = padure_scene();
$held            = enrol(
	0,
	array(
		'key'   => 'enrSITE000000ADDR',
		'email' => 'held.elsewhere@example.org',
		'state' => 'enrolled',
	)
);
// The address-held enrollment gets the account's address the way no writer of the store would give it now.
$GLOBALS['pmeta'][ $held ]['_wpcpm_enr_email'] = array( PADURE );
$died                                          = delete_account( 81, 82 );
ck( 'the account\'s current enrollment is released all the same, and the address holds all three', array( stop_of( $died ), author_of( $p1 ), WPCPM_Enrollments::by_email( PADURE ) ), array( null, 0, array( $p2, $p1, $held ) ) );
ck( 'the address now holds two current enrollments', count( array_filter( WPCPM_Enrollments::by_email( PADURE ), static function ( $id ) { return WPCPM_Enrollment_States::is_current( WPCPM_Enrollments::get( $id )['state'] ); } ) ), 2 );
ck( 'and a later insert of a current enrollment for that address is refused by the store', said( WPCPM_Enrollments::insert( array( 'key' => 'enrSITE000000NEXT', 'email' => PADURE, 'state' => 'registered', 'user_id' => 0 ), 7, 'manager', 'administrator' ) )[0] ?? null, 'wpcpm_enr_current' );

echo "\n=== A bulk deletion stops at the account it cannot release ===\n";

reset_site();
$bulk = array();
foreach ( array( 91 => 'ninety.one', 92 => 'ninety.two', 93 => 'ninety.three' ) as $id => $local ) {
	put_account( $id, $local . '@example.org' );
	$bulk[ $id ] = enrol(
		$id,
		array(
			'key'   => 'enrSITE00000000' . $id,
			'name'  => 'Bulk Student ' . $id,
			'email' => $local . '@example.org',
			'state' => 'enrolled',
		)
	);
}
WPCPM_People_Views::rebuild_all();
$GLOBALS['fired']                    = array();
$GLOBALS['opts']['wpcpm_person_92'] = (string) ( time() + 600 );
$rows                                = array( 92 => count( enr_rows( 'enrSITE0000000092' ) ), 93 => count( enr_rows( 'enrSITE0000000093' ) ) );
$died                                = null;
try {
	wpcpm_test_bulk_delete( array( 91, 92, 93 ), 82 );
} catch ( WPCPM_Test_Died $stop ) {
	$died = $stop;
}
ck( 'wp_die() at 92 with the sentence; WordPress was asked to delete 91 and 92, and deleted 91 alone', array( stop_of( $died ), $GLOBALS['delete_calls'], $GLOBALS['deleted_users'] ), array( array( SAID_REFUSED, true, 409 ), array( 91, 92 ), array( 91 ) ) );
ck( '91 released; 92 and 93 untouched, with no row, and nothing moved to 82', array( author_of( $bulk[91] ), author_of( $bulk[92] ), author_of( $bulk[93] ), count( enr_rows( 'enrSITE0000000092' ) ) - $rows[92], count( enr_rows( 'enrSITE0000000093' ) ) - $rows[93], $GLOBALS['moves'], isset( $GLOBALS['users'][92], $GLOBALS['users'][93] ) ), array( 0, 92, 93, 0, 0, array(), true ) );

echo "\n=== The store's refusals ===\n";

list( $p1, $p2 ) = padure_scene();
$rows            = audit_count();
ck(
	'release_account() refuses an actor that is no whole number, a ground no row can carry, and an account of 0 or no account\'s ID, writing nothing',
	array(
		said( call_store( 'WPCPM_Enrollments', 'release_account', 81, 'x', 'manager' ) )[0] ?? null,
		said( call_store( 'WPCPM_Enrollments', 'release_account', 81, 7, 'nobody' ) )[0] ?? null,
		said( call_store( 'WPCPM_Enrollments', 'release_account', 0, 7, 'manager' ) )[0] ?? null,
		said( call_store( 'WPCPM_Enrollments', 'release_account', 'eighty-one', 7, 'manager' ) )[0] ?? null,
		author_of( $p1 ),
		audit_count() - $rows,
	),
	array( 'wpcpm_move_ground', 'wpcpm_audit_ground', 'wpcpm_enr_field', 'wpcpm_enr_field', 81, 0 )
);
ck( 'called itself, it answers the posts it released, in post order, and an account that holds none answers none', array( call_store( 'WPCPM_Enrollments', 'release_account', 81, 7, 'manager' ), call_store( 'WPCPM_Enrollments', 'release_account', 82, 7, 'manager' ) ), array( array( 'released' => array( $p1, $p2 ) ), array( 'released' => array() ) ) );
$everything = '';
foreach ( $GLOBALS['posts'] as $id => $post ) {
	if ( 'wpcpm_audit_entry' === $post->post_type ) {
		$everything .= serialize( $GLOBALS['pmeta'][ $id ]['_wpcpm_log_data'] ?? array() );
	}
}
ck( 'no row\'s data holds a name or an address', array( false !== stripos( $everything, 'padure' ), false !== strpos( $everything, 'Înaltă' ) ), array( false, false ) );

echo "\n=== Every mentor lock before any write ===\n";
foreach ( array( 'lock', 'row', 'both' ) as $refusal ) {
	reset_site();
	$mrec = make_mentor();
	$enr = 'both' === $refusal ? enrol( 83, array( 'key' => 'enrSITE0000000083', 'state' => 'graduated' ) ) : 0;
	WPCPM_People_Views::rebuild_all();
	$rows = audit_count();
	if ( 'row' === $refusal ) {
		$GLOBALS['refuse_row'] = 1;
	} else {
		$GLOBALS['opts']['wpcpm_mrec_mntSITE0000000083'] = (string) ( time() + 600 );
	}
	$died = delete_account( 83, 82 );
	ck( 'mentor refusal through deletion: ' . $refusal, array( stop_of( $died ), author_of( $mrec ), $enr ? author_of( $enr ) : null, audit_count() - $rows, $GLOBALS['moves'], isset( $GLOBALS['users'][83] ) ), array( array( SAID_REFUSED, true, 409 ), 83, $enr ? 83 : null, 0, array(), true ) );
	ck( 'a mentor refusal leaves no acquired lock at the stop', $GLOBALS['stop_snapshot'][0], 'row' === $refusal ? array() : array( 'wpcpm_mrec_mntSITE0000000083' ) );
}

reset_site();
$mrec = make_mentor( 87, 'mntSITE0000000087' );
WPCPM_Mentor_Records::remove( 'mntSITE0000000087' );
$before = WPCPM_Mentor_Records::get( $mrec );
$rows = audit_count();
$GLOBALS['fired'] = array();
$died = delete_account( 87, 82 );
ck( 'removed mentor record loses only its account, with no row or action', array( stop_of( $died ), author_of( $mrec ), get_post_status( $mrec ), WPCPM_Mentor_Records::get( $mrec )['state'], audit_count() - $rows, fired_of( 'wpcpm_mentor_rec_changed' ), get_posts( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => WPCPM_Mentor_Records::ALL_STATUSES, 'author' => 82, 'fields' => 'ids', 'numberposts' => -1 ) ) ), array( null, 0, 'wpcpm_removed', $before['state'], 0, array(), array() ) );

foreach ( array( 'released', 'removed' ) as $change ) {
	reset_site();
	$mrec = make_mentor();
	$GLOBALS['request_copies'] = true;
	WPCPM_Mentor_Records::get( $mrec );
	$rows = audit_count();
	$GLOBALS['at_mentor_lock'] = static function () use ( $mrec, $change ) {
		$post = clone $GLOBALS['posts'][ $mrec ];
		if ( 'released' === $change ) {
			$post->post_author = '0';
		} else {
			$post->post_status = 'wpcpm_removed';
		}
		$GLOBALS['posts'][ $mrec ] = $post;
	};
	$answer = WPCPM_Mentor_Records::release_account( $mrec, 7, 'manager' );
	$GLOBALS['request_copies'] = false;
	ck( 'fresh mentor read after another request ' . $change . ' it: no second row', array( $answer, author_of( $mrec ), audit_count() - $rows ), array( true, 0, 0 ) );
}

list( $p1, $p2 ) = padure_scene();
$mrec = make_mentor( 81, 'mntSITE000000008Z' );
$mrec2 = make_mentor( 89, 'mntSITE000000008A' );
$GLOBALS['posts'][ $mrec2 ]->post_author = '81';
$GLOBALS['pmeta'][ $p2 ]['_wpcpm_enr_email'] = array( 'another.address@example.org' );
$GLOBALS['lock_attempts'] = array();
$GLOBALS['action_locks'] = array();
$died = delete_account( 81, 82 );
$address_locks = array( WPCPM_Enrollments::lock_name( 0, PADURE ), WPCPM_Enrollments::lock_name( 0, 'another.address@example.org' ) );
sort( $address_locks );
ck( 'distinct addresses sorted, then account, then every mentor sorted by key', array_slice( $GLOBALS['lock_attempts'], 0, 6 ), array_merge( array( 'wpcpm_account_delete_81' ), $address_locks, array( 'wpcpm_person_81', 'wpcpm_mrec_mntSITE000000008A', 'wpcpm_mrec_mntSITE000000008Z' ) ) );
ck( 'enrollment and mentor changes announced only after every release lock is gone', array( stop_of( $died ), array_column( $GLOBALS['action_locks'], 1 ), author_of( $mrec ), author_of( $mrec2 ) ), array( null, array_fill( 0, 4, array( 'wpcpm_account_delete_81' ) ), 0, 0 ) );

echo "\n=== Off, and frozen ===\n";

foreach ( array( null, 82 ) as $reassign ) {
	list( $p1, $p2 ) = padure_scene( false );
	$died = delete_account( 81, $reassign );
	ck( 'setting off releases both enrollments with or without a reassign', array( stop_of( $died ), author_of( $p1 ), author_of( $p2 ), WPCPM_Enrollments::by_person( 82 ), last_row( 'enrSITE0000000081' ), last_row( 'recREP0000000081A' ), count( fired_of( 'wpcpm_enrollment_changed' ) ) ), array( null, 0, 0, array(), $released_row, $released_row, 2 ) );
}

const SAID_FROZEN = 'The account was not deleted: it holds an enrollment or a mentor record, and the students\' and mentors\' record is frozen for the move. Try again once the freeze is lifted.';
foreach ( array( false, true ) as $on ) {
	foreach ( array( 'enrollments', 'mentor', 'half enrollment', 'half mentor', 'trash', 'none' ) as $kind ) {
		list( $p1, $p2 ) = padure_scene( $on );
		if ( 'enrollments' !== $kind ) {
			reset_site( $on );
			put_account( 81, PADURE );
			if ( 'mentor' === $kind ) {
				make_mentor( 81, 'mntSITE0000000081' );
			} elseif ( 'none' !== $kind ) {
				wp_insert_post( array( 'post_type' => 'half mentor' === $kind ? WPCPM_Mentor_Records::POST_TYPE : WPCPM_Enrollments::POST_TYPE, 'post_status' => 'trash' === $kind ? 'trash' : 'private', 'post_author' => 81, 'post_title' => '' ) );
			}
		}
		$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7 );
		$before = array( $GLOBALS['posts'], $GLOBALS['pmeta'] );
		$rows = audit_count();
		$died = delete_account( 81, 82 );
		ck( 'frozen in either mode, ' . $kind . ': stop only an account holding a record', array( $died ? $died->getMessage() : null, $died ? $died->args['response'] : null, isset( $GLOBALS['users'][81] ), $GLOBALS['moves'], audit_count() - $rows ), 'none' === $kind ? array( null, null, false, array(), 0 ) : array( SAID_FROZEN, 409, true, array(), 0 ) );
		ck( 'freeze writes no record or history and holds no lock', array( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) === $before, held_locks(), $GLOBALS['stop_snapshot'][0] ?? array() ), array( true, array(), array() ) );
	}
}

foreach ( array( false, true ) as $on ) {
	foreach ( array( false, true ) as $copies ) {
		reset_site( $on );
		$mrec = make_mentor( 83, 'recMENTOR00000083' );
		put_account( 84, 'other.mentor@example.org' );
		$rows = count( mrec_rows( 'recMENTOR00000083' ) );
		$GLOBALS['request_copies'] = $copies;
		WPCPM_Mentor_Records::get( $mrec );
		$GLOBALS['at_mentor_lock'] = static function () use ( $mrec ) {
			$GLOBALS['other_fill'] = WPCPM_Mentor_Records::with_lock( 'recMENTOR00000083', static function () use ( $mrec ) {
				return WPCPM_Mentor_Records::fill( array( 'key' => 'recMENTOR00000083', 'user_id' => 84 ), 'other', $mrec );
			} );
		};
		$died = delete_account( 83, 82 );
		ck( 'another account keeps the record filled before its lock, in either mode and with either cache', array( stop_of( $died ), $GLOBALS['other_fill']['written'] ?? null, author_of( $mrec ), count( mrec_rows( 'recMENTOR00000083' ) ) - $rows, isset( $GLOBALS['users'][83] ), held_locks() ), array( null, true, 84, 0, false, array() ) );
	}
}

foreach ( array( 'at_mentor_lock', 'at_person_lock', 'at_lookup' ) as $door ) {
	reset_site();
	$old = make_mentor();
	WPCPM_Mentor_Records::remove( 'mntSITE0000000083' );
	$GLOBALS[ $door ] = static function () {
		$GLOBALS['late_mentor'] = make_mentor( 83, 'mntSITE000000LATE' );
	};
	$died = delete_account( 83, 82 );
	ck( 'new ownership refused during discovery and release: ' . $door, array( stop_of( $died ), is_wp_error( $GLOBALS['late_mentor'] ), author_of( $old ), held_locks() ), array( null, true, 0, array() ) );
}

foreach ( array( 'delete_user', 'wpcpm_enrollment_changed' ) as $hook ) {
	list( $p1, $p2 ) = padure_scene();
	$hooks = $GLOBALS['hooks'];
	$once = true;
	add_action( $hook, static function () use ( $p1, &$once ) {
		if ( $once ) {
			$once = false;
			$GLOBALS['late_give'] = WPCPM_Enrollments::assign_account( $p1, 81, 0, 'system' );
		}
	}, 'delete_user' === $hook ? 10 : 1, 0 );
	$died = delete_account( 81, 82 );
	$GLOBALS['hooks'] = $hooks;
	ck( 'an enrollment cannot be given back during ' . $hook, array( stop_of( $died ), is_wp_error( $GLOBALS['late_give'] ), author_of( $p1 ), author_of( $p2 ), held_locks(), get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['enrSITE0000000081']['user_id'] ?? null ), array( null, true, 0, 0, array(), 0 ) );
}

reset_site();
$hooks = $GLOBALS['hooks'];
$seen = array();
add_action( 'delete_user', static function ( $id ) use ( &$seen ) {
	$seen[] = array( $id, isset( $GLOBALS['opts']['wpcpm_account_delete_' . $id] ) );
}, 10, 1 );
add_action( 'deleted_user', static function ( $id ) use ( &$seen ) {
	$seen[] = array( $id, isset( $GLOBALS['opts']['wpcpm_account_delete_' . $id] ) );
}, 10, 1 );
foreach ( array( 91, 92, 93 ) as $id ) {
	put_account( $id, 'bulk.' . $id . '@example.org' );
	delete_account( $id, 82 );
}
$GLOBALS['hooks'] = $hooks;
ck( 'each bulk guard lasts until its own account is deleted', $seen, array( array( 91, true ), array( 91, false ), array( 92, true ), array( 92, false ), array( 93, true ), array( 93, false ) ) );

list( $p1, $p2 ) = padure_scene();
$token = WPCPM_Lock::take( 'wpcpm_account_delete_81', 30 );
$GLOBALS['recording'] = array();
$died = delete_account( 81, 82 );
ck( 'a held deletion guard refuses before discovery without releasing its holder', array( stop_of( $died ), author_of( $p1 ), held_locks(), array_values( array_filter( $GLOBALS['heard'], static function ( $entry ) { return 'get_posts' === $entry[0]; } ) ) ), array( array( SAID_REFUSED, true, 409 ), 81, array( 'wpcpm_account_delete_81' ), array() ) );
WPCPM_Lock::release( 'wpcpm_account_delete_81', $token );

list( $p1, $p2 ) = padure_scene();
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => time() - 60, 'until' => time() + 3600, 'by' => 7 );
$GLOBALS['empty_cached_lookup'] = true;
$died = delete_account( 81, 82 );
ck( 'a frozen deletion ignores an earlier empty query result', array( $died ? $died->getMessage() : null, author_of( $p1 ), author_of( $p2 ), held_locks() ), array( SAID_FROZEN, 81, 81, array() ) );

reset_site();
$mentor = make_mentor();
$GLOBALS['empty_cached_lookup'] = true;
$died = delete_account( 83, 82 );
ck( 'mentor discovery ignores an earlier empty query result', array( stop_of( $died ), author_of( $mentor ), held_locks() ), array( null, 0, array() ) );

foreach ( array( 'mntHALF0000000001', '' ) as $title ) {
	reset_site();
	put_account( 83, 'unfinished.mentor@example.org' );
	$half = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => $title ) );
	$died = delete_account( 83, 82 );
	ck( 'a half-written mentor post loses its author without a history row or action: ' . $title, array( stop_of( $died ), author_of( $half ), rows_about( '_wpcpm_log_mentor_rec', $title ), array_values( array_filter( $GLOBALS['fired'], static function ( $entry ) { return 'wpcpm_mentor_rec_changed' === $entry[0]; } ) ), held_locks() ), array( null, 0, array(), array(), array() ) );

}

foreach ( array( 'keyed then half-written', 'half-written then keyed', 'two half-written' ) as $shape ) {
	reset_site();
	if ( 'keyed then half-written' === $shape ) {
		$first = make_mentor( 83, 'mntDUP00000000001' );
	} elseif ( 'half-written then keyed' === $shape ) {
		put_account( 83, 'unfinished.mentor@example.org' );
		$first = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => '' ) );
	} else {
		put_account( 83, 'unfinished.mentor@example.org' );
		$first = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntDUP00000000001' ) );
	}
	$second = 'half-written then keyed' === $shape ? make_mentor( 83, 'mntDUP00000000002' ) : wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntDUP00000000001' ) );
	if ( 'half-written then keyed' === $shape ) {
		$GLOBALS['posts'][ $first ]->post_title = 'mntDUP00000000002';
	}
	$died   = delete_account( 83, 82 );
	ck( 'two mentor posts of one key or title are both released, none moved to the account the deletion hands posts to: ' . $shape, array( stop_of( $died ), author_of( $first ), author_of( $second ), $GLOBALS['moves'], held_locks() ), array( null, 0, 0, array(), array() ) );
}

reset_site();
put_account( 83, 'unfinished.mentor@example.org' );
$first  = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntDUP00000000001' ) );
$second = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntDUP00000000001' ) );
$third = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntDUP00000000002' ) );
$GLOBALS['refuse_update'] = $first;
$died = delete_account( 83, 82 );
ck( 'a refusal on the first of two posts of one key stops the release of the second and of every later key', array( stop_of( $died ), author_of( $first ), author_of( $second ), author_of( $third ), isset( $GLOBALS['users'][83] ), held_locks() ), array( array( SAID_REFUSED, true, 409 ), 83, 83, 83, true, array() ) );

reset_site();
put_account( 83, 'unfinished.mentor@example.org' );
$GLOBALS['next_post'] = 9;
$nine                 = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => '' ) );
$ten                  = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => '' ) );
$GLOBALS['updated_posts'] = array();
$died                 = delete_account( 83, 82 );
ck( 'half-written mentor posts are released in the order of their keys as strings', array( stop_of( $died ), array( $nine, $ten ), array_values( array_filter( $GLOBALS['updated_posts'], static function ( $id ) use ( $nine, $ten ) { return in_array( $id, array( $nine, $ten ), true ); } ) ), author_of( $nine ), author_of( $ten ) ), array( null, array( 9, 10 ), array( 10, 9 ), 0, 0 ) );

reset_site();
put_account( 83, 'unfinished.mentor@example.org' );
$half  = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntHALF0000000009' ) );
$token = WPCPM_Lock::take( 'wpcpm_mrec_mntHALF0000000009', 30 );
$died  = delete_account( 83, 82 );
ck( 'a half-written mentor post whose mentor lock is held stops the deletion and leaves no deletion guard', array( stop_of( $died ), author_of( $half ), $GLOBALS['moves'], isset( $GLOBALS['users'][83] ), held_locks() ), array( array( SAID_REFUSED, true, 409 ), 83, array(), true, array( 'wpcpm_mrec_mntHALF0000000009' ) ) );
WPCPM_Lock::release( 'wpcpm_mrec_mntHALF0000000009', $token );

reset_site();
put_account( 83, 'unfinished.mentor@example.org' );
put_account( 84, 'other.mentor@example.org' );
$half = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => 'mntHALF0000000009' ) );
$GLOBALS['at_mentor_lock'] = static function () use ( $half ) {
	$post              = clone $GLOBALS['posts'][ $half ];
	$post->post_author = '84';

	$GLOBALS['posts'][ $half ] = $post;
};
$died = delete_account( 83, 82 );
ck( 'a half-written mentor post that moved to another account before its lock stays on that account', array( stop_of( $died ), author_of( $half ), $GLOBALS['moves'], held_locks() ), array( null, 84, array(), array() ) );

reset_site();
put_account( 83, 'unfinished.mentor@example.org' );
$bad = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Records::POST_TYPE, 'post_status' => 'private', 'post_author' => 83, 'post_title' => '' ) );
$GLOBALS['pmeta'][ $bad ]['_wpcpm_mrec_key'] = array( 'not-a-key' );
$died = delete_account( 83, 82 );
ck( 'a mentor post holding a malformed key is released and does not stop the deletion', array( stop_of( $died ), author_of( $bad ), $GLOBALS['moves'], isset( $GLOBALS['users'][83] ), held_locks() ), array( null, 0, array(), false, array() ) );

foreach ( array( new RuntimeException( 'Listener stopped' ), new Error( 'Listener stopped' ) ) as $exception ) {
	list( $p1, $p2 ) = padure_scene();
	$saved_hooks = $GLOBALS['hooks'];
	add_action( 'wpcpm_enrollment_changed', static function () use ( $exception ) { throw $exception; }, 1, 0 );
	$caught = null;
	try {
		delete_account( 81, 82 );
	} catch ( Throwable $error ) {
		$caught = $error;
	}
	$GLOBALS['hooks'] = $saved_hooks;
	ck( 'a release listener exception leaves the live account unguarded: ' . get_class( $exception ), array( $caught === $exception, isset( $GLOBALS['users'][81] ), held_locks() ), array( true, true, array() ) );
	$given = WPCPM_Enrollments::assign_account( $p1, 81, 0, 'system' );
	$mentor = make_mentor( 81, 'mntRETRY000000001' );
	$deletion_stop = delete_account( 81, 82 );
	ck( 'writers and a deletion retry work after a release exception: ' . get_class( $exception ), array( $given, is_int( $mentor ), stop_of( $deletion_stop ), isset( $GLOBALS['users'][81] ), author_of( $p1 ), is_int( $mentor ) ? author_of( $mentor ) : null, held_locks() ), array( true, true, null, false, 0, 0, array() ) );
	do_action( 'shutdown' );
}

list( $p1, $p2 ) = padure_scene();
$saved_hooks = $GLOBALS['hooks'];
add_action( 'delete_user', static function () { wp_die( 'Deletion stopped', '', array( 'response' => 409 ) ); }, 10, 0 );
$deletion_stop = delete_account( 81, 82 );
$GLOBALS['hooks'] = $saved_hooks;
ck( 'a later listener stops before core deletes the account', array( $deletion_stop instanceof WPCPM_Test_Died, isset( $GLOBALS['users'][81] ), array() !== fired_of( 'deleted_user' ) ), array( true, true, false ) );
do_action( 'shutdown' );
ck( 'shutdown releases an aborted deletion guard', array( isset( $GLOBALS['users'][81] ), held_locks() ), array( true, array() ) );
$given = WPCPM_Enrollments::assign_account( $p1, 81, 0, 'system' );
$mentor = make_mentor( 81, 'mntRETRY000000001' );
$deletion_stop = delete_account( 81, 82 );
ck( 'writers and a deletion retry work after shutdown cleanup', array( $given, is_int( $mentor ), stop_of( $deletion_stop ), isset( $GLOBALS['users'][81] ), author_of( $p1 ), is_int( $mentor ) ? author_of( $mentor ) : null, held_locks() ), array( true, true, null, false, 0, 0, array() ) );

ck( 'nothing left the site: no email' , $GLOBALS['mails'], array() );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
