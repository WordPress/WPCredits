<?php
/**
 * The mentor card of the Administrator Dashboard: a mentor's record, their students and their history, opened from the
 * Mentors view, from the record in both modes and read only until the site keeps the record.
 *
 * What is pinned here and why:
 *
 * - **The public face:** `render()` alone, a final class, no hook and no `init()`; its three private names equal the
 *   dashboard's strings and its own where it defines them; the card's class is `wpcpm-mentor-record`, never the
 *   Student Report Card's `wpcpm-mentor-card`.
 * - **Which mentor:** the key is read trimmed and exactly; a removed record, a key no record holds and a string that is no
 *   key draw the head and the one line that says so, and no item.
 * - **The head and the item:** the head says "Mentors" and does not repeat the name; the item's header holds the name
 *   (linked to the profile the record names, never the account's login), the key, the state's tag and the facts (a
 *   country kept as a Countries record ID is never drawn); the key and value table holds eleven rows in their order, an
 *   empty value "Not recorded", muted, the last two when the mentor was last seen and when they were invited; then two closed folds, Students and History.
 * - **The Students fold:** the list view's enrollments whose mentor is the key, the current ones first, each group by start
 *   newest first, none last, then by key; a removed enrollment in none; the name linked to the enrollment's card; no
 *   address.
 * - **The History fold:** the latest 50 rows the audit holds about the mentor, newest first, each the stored sentence (with
 *   the note an Administrator gave), when and who; "Showing the latest 50." when there were more.
 * - **The setting off:** the same card and, once, after the head and the messages, the muted line; no form, no button, no
 *   Notes fold, nothing written, no request; a viewer who does not manage the program gets nothing.
 * - **Layout:** four cases the harness draws, on the `administrator/mentors` surface.
 *
 * The stand-ins and the record are those of bin/test-mentors-view.php; the audit and its history run as built, the
 * sponsor and the school stood in by the index classes' own storage.
 *
 * Run from the plugin root:  php bin/test-mentor-card.php
 */


if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['posts']          = array();
$GLOBALS['pmeta']          = array();
$GLOBALS['post_statuses']  = array();
$GLOBALS['queries']        = array();
$GLOBALS['meta_primed']    = array();
$GLOBALS['opts']           = array();
$GLOBALS['opt_writes']     = array();
$GLOBALS['mails']          = array();
$GLOBALS['user_reads']     = array();
$GLOBALS['writes']         = array();
$GLOBALS['people_on_site'] = false;
$GLOBALS['users']          = array();
$GLOBALS['umeta']          = array();
$GLOBALS['umeta_writes']   = array();
$GLOBALS['umeta_deletes']  = array();
$GLOBALS['user_emails']    = array();
function is_email( $e ) { return false !== filter_var( (string) $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
$GLOBALS['user_roles']     = array();
$GLOBALS['deleted_user_keys'] = array();
$GLOBALS['transients']     = array();
$GLOBALS['fetches']        = array();

define( 'HOUR_IN_SECONDS', 3600 );

// The live tracks, as the Track Builder compiles them (`WPCPM_Tracks::live()` reads them once per request): one track,
// whose key is the one the students' enrollments below carry.
$GLOBALS['opts']['wpcpm_tracks'] = array(
	'Track A Status' => array(
		'key'   => 'track-a',
		'label' => 'Track A Label',
	),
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

	public function get_error_data() {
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
	public $post_content = '';
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_author = '0';
	public $post_date_gmt = '';
}

// The two status lists the mentors sync reads, as shipped, with a blank, a padded and a doubled entry the sync's
// cleaning drops.
$GLOBALS['settings'] = array(
	'student_statuses' => array( 'In Sensei', 'In Sensei 50h', ' Developer Track ', 'Designer Track', 'Paused', 'Pending graduation', '', 'Paused' ),
	'past_statuses'    => array( 'Graduate', 'Dropped out', ' ' ),
);

/** The settings, as far as the views read them: the setting that says whether the site keeps the record, off as shipped, and the status lists. */
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) {
		if ( 'people_on_site' === $key ) {
			return $GLOBALS['people_on_site'];
		}

		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}

	// What `WPCPM_Mentors_Sync::tracked_statuses()` reads with no settings handed in.
	public static function get() {
		return $GLOBALS['settings'];
	}
}

// As WordPress keeps it: the posts group's last-changed value moves on every write to a post or to post meta, and
// stays still otherwise. The suite's own direct edits of the tables move it too (`posts_changed()`).
$GLOBALS['last_changed'] = 1;

function wp_cache_get_last_changed( $group ) {
	return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1';
}

function get_post_time( $format, $gmt, $post ) {
	return strtotime( $post->post_date_gmt . ' UTC' );
}

function posts_changed() {
	++$GLOBALS['last_changed'];
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

// Every hook added is kept, so a check can read what `init()` hooked and fire it as WordPress would.
function add_action( $hook = '', $callback = null, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback, $priority, $accepted_args );
	return true;
}
// As WordPress answers it: the priority of a callback hooked to a hook, or false.
function has_action( $hook, $callback = false ) {
	foreach ( $GLOBALS['hooks'] as $added ) {
		if ( $added[0] === $hook && ( false === $callback || $added[1] === $callback ) ) {
			return $added[2];
		}
	}

	return false;
}
function add_filter() {}

// The actions fired, each with its arguments, and the callbacks hooked to them called as WordPress calls them.
function do_action( $hook, ...$args ) {
	$GLOBALS['actions'][] = array( $hook, $args );

	foreach ( $GLOBALS['hooks'] as $added ) {
		if ( $added[0] === $hook ) {
			call_user_func_array( $added[1], array_slice( $args, 0, (int) $added[3] ) );
		}
	}
}

// The tracks the Track Builder compiles, as `WPCPM_Program::labels()` reads them: one track, for the participation
// bucket of an enrolled student.
function apply_filters( $hook, $value ) {
	if ( 'wpcpm_program_labels' === $hook ) {
		return array( 'Track A Status' => 'Track A Label' );
	}

	return $value;
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

function register_post_type( $type, $args ) {}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

/** The statuses a query knows: WordPress's own, and those registered so far in this request. */
function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

function update_meta_cache( $type, $ids ) {
	$GLOBALS['meta_primed'][] = array( $type, $ids );
}

// Core's priming of the post and meta caches for the IDs a lookup found (`WPCPM_Enrollments::prime()`). The posts
// are already in memory here, so it reads nothing more; asked for the meta, it primes it as core does, through
// `update_meta_cache()`. It is not a query in this suite's count: that count is of `get_posts()` calls, the reads
// that find rows, and a priming read only fills the caches with the rows a query already found, as the meta
// priming above is logged apart from the queries.
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	if ( $update_meta_cache ) {
		update_meta_cache( 'post', array_map( 'intval', (array) $ids ) );
	}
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

// A scalar comes back from post meta as a string, as core gives it; an array comes back with its own types.
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return null === $value ? '' : (string) $value;
}

function wp_cache_delete( $key, $group = '' ) {
	return true;
}

function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$GLOBALS['meta_reads'][] = $key;
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	// As core gives them back: every scalar a string, whatever was written.
	$rows = array_map( 'wpcpm_test_as_meta', $rows );

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

// Every writer of posts and post meta records its call, and holds what it is given as the database does: a drawing
// writes none (the recorder below says so), a save writes through `WPCPM_Mentor_Records` alone.
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['writes'][] = 'update_post_meta';
	posts_changed();

	// A database that stops answering after so many writes: every later write is refused and stores nothing.
	if ( isset( $GLOBALS['meta_fail_after'] ) && ++$GLOBALS['meta_calls'] > $GLOBALS['meta_fail_after'] ) {
		return false;
	}

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );

	if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key ][0] ) && serialize( $GLOBALS['pmeta'][ (int) $id ][ $key ][0] ) === serialize( $value ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['writes'][] = 'add_post_meta';
	posts_changed();
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	$GLOBALS['writes'][] = 'delete_post_meta';
	posts_changed();
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return true;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = 'wp_insert_post';

	// A database that refuses every new post: the history's row cannot be written.
	if ( ! empty( $GLOBALS['insert_fail'] ) ) {
		return $wp_error ? new WP_Error( 'wpcpm_test_insert', 'Refused.' ) : 0;
	}

	posts_changed();
	$postarr             = wp_unslash( $postarr );
	$GLOBALS['next_id']  = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 100;
	$post                = new WP_Post();
	$post->ID            = $GLOBALS['next_id'];
	$post->post_type     = (string) ( $postarr['post_type'] ?? 'post' );
	$post->post_status   = (string) ( $postarr['post_status'] ?? 'draft' );
	$post->post_title    = (string) ( $postarr['post_title'] ?? '' );
	$post->post_content  = (string) ( $postarr['post_content'] ?? '' );
	$post->post_author   = (string) (int) ( $postarr['post_author'] ?? 0 );
	$post->post_date_gmt = isset( $postarr['post_date_gmt'] ) ? (string) $postarr['post_date_gmt'] : gmdate( 'Y-m-d H:i:s' );

	$GLOBALS['posts'][ $post->ID ] = $post;

	return $post->ID;
}

// As core's update: the fields given set on the post already there, unslashed as the insert unslashes them; its ID,
// or 0 for none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = 'wp_update_post';
	posts_changed();
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = (string) $postarr[ $field ];
		}
	}
	return $id;
}

function wp_delete_post( $id, $force = false ) {
	$GLOBALS['writes'][] = 'wp_delete_post';
	posts_changed();
	return false;
}

function get_option( $name, $fallback = false ) {
	$GLOBALS['opt_reads'][ $name ] = ( $GLOBALS['opt_reads'][ $name ] ?? 0 ) + 1;
	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	wpcpm_test_wrote( 'option', $name, 0 );
	$GLOBALS['opt_writes'][] = array( $name, $autoload );
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	$GLOBALS['opt_writes'][] = array( $name, $autoload );
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	wpcpm_test_wrote( 'option deleted', $name, 0 );
	$GLOBALS['writes'][] = 'delete_option ' . $name;
	unset( $GLOBALS['opts'][ $name ] );
	return true;
}

/**
 * Every write of an option or of user meta, in order, kept in `$GLOBALS['write_log']` while it is an array; and a
 * check's way to stop a run before a write, as a timeout or a fatal stops it (`$GLOBALS['kill']`, a callable that
 * throws). Nothing else changes in the writers above.
 *
 * @param string $kind What is written: an option or user meta, written or deleted.
 * @param string $name The option's name or the meta key.
 * @param int    $id   The account, 0 for an option.
 */
function wpcpm_test_wrote( $kind, $name, $id ) {
	if ( isset( $GLOBALS['kill'] ) && is_callable( $GLOBALS['kill'] ) ) {
		call_user_func( $GLOBALS['kill'], $kind, $name, $id );
	}

	if ( isset( $GLOBALS['write_log'] ) && is_array( $GLOBALS['write_log'] ) ) {
		$GLOBALS['write_log'][] = array( $kind, $name, $id );
	}
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
}

class WP_User {
	public $ID         = 0;
	public $roles      = array();
	public $user_email = '';
	public $user_login = '';
	public $display_name = '';

	// As core fills an account: its address and roles, from the stand-in's users table.
	public function __construct( $id = 0 ) {
		$this->ID         = (int) $id;
		$this->user_email = isset( $GLOBALS['user_emails'][ $this->ID ] ) ? $GLOBALS['user_emails'][ $this->ID ] : '';
		$this->roles      = isset( $GLOBALS['user_roles'][ $this->ID ] ) ? $GLOBALS['user_roles'][ $this->ID ] : array();
		$this->user_login = isset( $GLOBALS['user_logins'][ $this->ID ] ) ? $GLOBALS['user_logins'][ $this->ID ] : '';
		$this->display_name = isset( $GLOBALS['user_names'][ $this->ID ] ) ? $GLOBALS['user_names'][ $this->ID ] : '';
	}

	// A role changed is recorded, and held by the account's row as the users table holds it.
	public function set_role( $role ) {
		$GLOBALS['writes'][]                = 'set_role';
		$this->roles                        = array( $role );
		$GLOBALS['user_roles'][ $this->ID ] = $this->roles;
	}

	public function add_role( $role ) {
		$GLOBALS['writes'][]                = 'add_role';
		$this->roles                        = array_values( array_unique( array_merge( $this->roles, array( $role ) ) ) );
		$GLOBALS['user_roles'][ $this->ID ] = $this->roles;
	}

	public function remove_role( $role ) {
		$GLOBALS['writes'][]                = 'remove_role';
		$this->roles                        = array_values( array_diff( $this->roles, array( $role ) ) );
		$GLOBALS['user_roles'][ $this->ID ] = $this->roles;
	}
}

// The account readers: the builders ask nothing of an account, so each records its call. Only the
// accounts in `$GLOBALS['users']` exist.
function get_userdata( $id ) {
	$GLOBALS['user_reads'][] = 'get_userdata';
	return in_array( (int) $id, $GLOBALS['users'], true ) ? new WP_User( (int) $id ) : false;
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

// As core does, the user meta writer unslashes what it is handed: a value written without wp_slash() loses its
// backslashes. Every write is recorded.
function update_user_meta( $id, $key, $value ) {
	wpcpm_test_wrote( 'user meta', $key, (int) $id );
	$GLOBALS['umeta_writes'][]               = array( (int) $id, $key );
	$GLOBALS['umeta'][ (int) $id ][ $key ] = wp_unslash( $value );
	return true;
}

function add_user_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['writes'][] = 'add_user_meta';
	return false;
}

// Every delete is recorded apart: the institution stamp is the one key a writer may delete.
function delete_user_meta( $id, $key, $value = '' ) {
	wpcpm_test_wrote( 'user meta deleted', $key, (int) $id );
	$GLOBALS['umeta_deletes'][]    = array( (int) $id, $key );
	$GLOBALS['deleted_user_keys'][] = $key;
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return true;
}

function wp_update_user( $data ) {
	$GLOBALS['writes'][] = 'wp_update_user';
	return 0;
}

function wp_insert_user( $data ) {
	$GLOBALS['writes'][] = 'wp_insert_user';
	return 0;
}

function add_role( $role, $name = '', $caps = array() ) {
	$GLOBALS['writes'][] = 'add_role';
}

function remove_role( $role ) {
	$GLOBALS['writes'][] = 'remove_role';
}

// The WordPress.org profiles read so far, as the profile reader caches them. Nothing here fetches one.
function get_transient( $name ) {
	$GLOBALS['transient_reads'][] = $name;
	return array_key_exists( $name, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $name ] : false;
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['writes'][] = 'set_transient';
	return false;
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['fetches'][] = $url;
	return new WP_Error( 'wpcpm_test_no_network', 'No network in this suite.' );
}

function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}

// An account by address, letter case aside, as the users table compares it: only the accounts given an address in
// `$GLOBALS['user_emails']` (none until the agreement case at the end) are found.
function get_user_by( $field, $value ) {
	$GLOBALS['user_reads'][] = 'get_user_by';

	foreach ( $GLOBALS['user_emails'] as $id => $email ) {
		if ( 'email' === $field && 0 === strcasecmp( $email, (string) $value ) ) {
			return new WP_User( $id );
		}
	}

	return false;
}

// The accounts by one meta key whose value is among a list (`compare` IN), as WP_User_Query answers the fill's
// lookup of its stamps; an address search answers the account of that address.
function get_users( $args = array() ) {
	$GLOBALS['user_reads'][] = 'get_users';

	$out = array();

	if ( isset( $args['search'] ) ) {
		$found = get_user_by( 'email', $args['search'] );

		return $found ? array( $found ) : array();
	}

	// The accounts that hold one meta key, whatever its value, as WP_User_Query answers `meta_key` alone; IDs only
	// when `fields` asks for them.
	if ( isset( $args['meta_key'] ) && ! isset( $args['meta_query'] ) ) {
		foreach ( $GLOBALS['umeta'] as $id => $meta ) {
			if ( array_key_exists( $args['meta_key'], $meta ) ) {
				$out[] = 'ID' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ? (string) $id : new WP_User( $id );
			}
		}

		$GLOBALS['user_queries'][] = $args;

		return $out;
	}

	// The accounts that hold any one of several meta keys (`relation` OR, each clause `compare` EXISTS), IDs only
	// when `fields` asks for them, as WP_User_Query answers it.
	if ( isset( $args['meta_query']['relation'] ) && 'OR' === $args['meta_query']['relation'] ) {
		$keys = array();

		foreach ( $args['meta_query'] as $clause ) {
			if ( is_array( $clause ) && isset( $clause['key'] ) && 'EXISTS' === ( isset( $clause['compare'] ) ? $clause['compare'] : '' ) ) {
				$keys[] = $clause['key'];
			}
		}

		foreach ( $GLOBALS['umeta'] as $id => $meta ) {
			if ( array() !== array_intersect( $keys, array_keys( $meta ) ) ) {
				$out[] = 'ID' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ? (string) $id : new WP_User( $id );
			}
		}

		$GLOBALS['user_queries'][] = $args;

		return $out;
	}

	$query = isset( $args['meta_query'][0] ) ? $args['meta_query'][0] : array();

	if ( ! isset( $query['key'], $query['value'] ) || 'IN' !== ( isset( $query['compare'] ) ? $query['compare'] : '' ) ) {
		return $out;
	}

	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( isset( $meta[ $query['key'] ] ) && in_array( $meta[ $query['key'] ], (array) $query['value'], true ) ) {
			$out[] = new WP_User( $id );
		}
	}

	return $out;
}

function get_user_meta( $id, $key = '', $single = false ) {
	$GLOBALS['user_reads'][] = 'get_user_meta ' . $key;
	$held                    = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : '';

	return $single ? $held : ( '' === $held ? array() : array( $held ) );
}

/**
 * The query, stood in: by type, by the statuses named (an unregistered one dropped, as WP_Query drops it), by author
 * and by one meta pair, in post ID order. Every call is recorded.
 */
function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

	// A check's way to play another request at the moment a query is made.
	if ( isset( $GLOBALS['on_query'] ) && is_callable( $GLOBALS['on_query'] ) ) {
		call_user_func( $GLOBALS['on_query'], $args );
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
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		// A date query of one column from a time on, inclusive, as WP_Query compares the stored date as text.
		if ( isset( $args['date_query'][0]['column'], $args['date_query'][0]['after'] ) ) {
			$column = $args['date_query'][0]['column'];

			if ( '' === (string) $post->$column || strcmp( (string) $post->$column, (string) $args['date_query'][0]['after'] ) < 0 ) {
				continue;
			}
		}

		if ( isset( $args['meta_query'][0]['key'] ) ) {
			$match = false;

			foreach ( get_post_meta( $post->ID, $args['meta_query'][0]['key'], false ) as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) $args['meta_query'][0]['value'] ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue;
			}
		}

		if ( isset( $args['meta_key'] ) ) {
			$want  = (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' );
			$match = false;

			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, $want ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue;
			}
		}

		$out[] = $post;
	}

	usort(
		$out,
		static function ( $a, $b ) use ( $args ) {
			if ( isset( $args['orderby'] ) && is_array( $args['orderby'] ) ) {
				$by = strcmp( (string) $b->post_date_gmt, (string) $a->post_date_gmt );

				return 0 !== $by ? $by : $b->ID - $a->ID;
			}

			return $a->ID - $b->ID;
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

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
// The students sync, for the fill's context: its stamps and its fence (`adoption_block()`).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';

// Read once here, as a request reads them: the suite empties its options table further down.
WPCPM_Tracks::live();
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
// The real class whose setting says whether the site keeps the record: the views ask it directly.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-cohort-timeline.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-places.php';

// ------------------------------------------------------------------ what the view reads of WordPress and the parts
define( 'DAY_IN_SECONDS', 86400 );

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function current_time( $type, $gmt = 0 ) { return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time(); }
function get_date_from_gmt( $date, $format = 'Y-m-d H:i:s' ) { return $date; }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function absint( $number ) { return abs( (int) $number ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function is_admin() { return false; }
function wp_date( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function date_i18n( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
require_once __DIR__ . '/stubs/add-query-arg.php';
// The letters of the suite's names, taken off as core's own takes them.
function remove_accents( $text, $locale = '' ) {
	return strtr( (string) $text, array( 'ă' => 'a', 'Ă' => 'A', 'â' => 'a', 'Â' => 'A', 'î' => 'i', 'Î' => 'I', 'ș' => 's', 'Ș' => 'S', 'ț' => 't', 'Ț' => 'T', 'ź' => 'z', 'Ź' => 'Z', 'ż' => 'z', 'Ż' => 'Z', 'ł' => 'l', 'Ł' => 'L', 'ą' => 'a', 'Ą' => 'A', 'ę' => 'e', 'Ę' => 'E', 'ó' => 'o', 'Ó' => 'O', 'ś' => 's', 'Ś' => 'S', 'ć' => 'c', 'Ć' => 'C', 'ń' => 'n', 'Ń' => 'N' ) );
}
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['fetches'][] = $url;
	return new WP_Error( 'wpcpm_test_no_network', 'No network in this suite.' );
}

// Account 7 manages the program, account 31 does not (the capability stand-in reads the capability asked).
$GLOBALS['manage'] = array( 7 );
$GLOBALS['uid']    = 7;
require_once __DIR__ . '/stubs/caps.php';

/** The dashboard's address of a view, as the page prints it. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG                 = 'wpcpm_view';
	const VIEW_MENTOR_APPLICATIONS = 'mentor-applications';

	/** Whether the page draws a view: the applications' as the site has it, unless a check turns it off. */
	public static function is_view( $view ) {
		return self::VIEW_MENTOR_APPLICATIONS === $view && empty( $GLOBALS['no_applications_view'] );
	}

	public static function view_url( $view = 'overview' ) {
		return 'https://example.org/administrator-dashboard/?wpcpm_view=' . $view;
	}
}

/** The Mentor Report Card, published, and whether it opens to the mentor asked about, as a check sets it. */
$GLOBALS['gate_open'] = true;
class WPCPM_Mentors_Dashboard {
	const MENTOR_ARG = 'wpcpm_mentor';
	public static function page_url() { return 'https://example.org/mentor-report-card/'; }
	public static function mentor_gate( $gate, $user = null ) { return 'M8' === $gate && $GLOBALS['gate_open']; }
}

/** The address of an application's own page, as its view makes it. */
class WPCPM_Mentor_Applications_View {
	public static function one_url( int $id ): string {
		return WPCPM_Administrators_Dashboard::view_url( 'mentor-applications' ) . '&wpcpm_mentor_applications_one=' . $id;
	}
}

// The handler's own: the page's frame, the nonce, the capability, the redirect and the answer a refused post gets. A
// redirect and an `wp_die()` stop the run by an exception, as `exit` stops it.
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_referer_field( $display = true ) { $field = '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/">'; if ( $display ) { echo $field; } return $field; }
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	$GLOBALS['nonces'][] = array( $action, $name );

	if ( ( $_POST[ $name ] ?? '' ) !== 'nonce-' . $action ) {
		throw new Exception( 'wp_die:nonce' );
	}

	return 1;
}
function wp_safe_redirect( $to ) { $GLOBALS['redirects'][] = $to; throw new Exception( 'redirect:' . $to ); }
function wp_die( $message = '', $status = 0 ) { $GLOBALS['dies'][] = array( $message, $status ); throw new Exception( 'wp_die:' . $status ); }
function selected( $a, $b, $echo = true ) {
	$out = ( (string) $a === (string) $b ) ? " selected='selected'" : '';

	if ( $echo ) {
		echo $out;
	}

	return $out;
}
function wp_script_is( $handle, $list = 'enqueued' ) { return false; }
function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {}
function wp_enqueue_style( $handle = '' ) {}
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $footer = false ) {}
function wp_enqueue_script( $handle = '' ) {}
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function sanitize_html_class( $class, $fallback = '' ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class ); }
function wp_check_invalid_utf8( $text ) { return mb_check_encoding( (string) $text, 'UTF-8' ) ? (string) $text : ''; }
function _doing_it_wrong( $function, $message, $version ) { $GLOBALS['wrong'][] = $function; }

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
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-details-card.php';
// The mentor's lock on the options table's stand-in, and the freeze of the record as the release's own class holds it.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-history.php';
// The notes as built, the account follower that takes and gives the Mentor role, and the class that tells a mentor of
// new students (its options are recorded: a decision on a mentor writes none of them).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-person-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-accounts.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-assigned.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
if ( false === getenv( 'WPCPM_CARD_WITHOUT_PRIVACY' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
}

/** The contribution teams the site offers, stood in: three, the teams of the suite's mentor and one more. */
class WPCPM_Contribution_Teams {
	public static function options() {
		return $GLOBALS['team_options'];
	}
}

// The countries the site offers, in the Countries class's own storage: two.
$GLOBALS['opts']['wpcpm_countries'] = array(
	'v'    => 1,
	'read' => 0,
	'rows' => array(
		'recCTY00000000001' => array( 'name' => 'Poland' ),
		'recCTY00000000003' => array( 'name' => 'Romania' ),
	),
);
$GLOBALS['team_options'] = array( 'recTEA00000000001' => 'Core', 'recTEA00000000002' => 'Polyglots', 'recTEA00000000003' => 'Docs' );

if ( ! class_exists( 'WPCPM_Sponsors_Index' ) ) {
	/** The sponsors' index, stood in: the one sponsor the suite's mentor names, by its key. */
	class WPCPM_Sponsors_Index {
		public static function is_key( $value ) {
			return is_string( $value ) && 1 === preg_match( '/^(rec|spo)[A-Za-z0-9]{14}\z/', $value );
		}

		public static function row( $record ) {
			$record = trim( (string) $record );

			return isset( self::approved()[ $record ] ) ? self::approved()[ $record ] : null;
		}

		// The sponsors the site approves, by key.
		public static function approved() {
			return array(
				'spoSITE0000000002' => array( 'name' => 'Druga Firma' ),
				'spoSITE0000000001' => array( 'name' => 'Firma Przykład' ),
			);
		}
	}
}

$card_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-card.php';
$card_here = file_exists( $card_file );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-sign-ins.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-engagement.php';

if ( ! function_exists( 'cache_users' ) ) {
	function cache_users( $ids ) {}
}

/** The invitations of the Mentors view, told what to answer; their own suite is bin/test-mentors-bulk.php. */
class WPCPM_Mentor_Invites {
	public static function messages( $choice ) { echo $GLOBALS['invite_said'] ?? ''; }
	public static function told( $id, $state ) { $GLOBALS['invite_asked'][] = array( $id, $state ); return $GLOBALS['invite_line']; }
	public static function decision( $id, $here, $state ) { $GLOBALS['invite_asked'][] = array( $id, $here, $state ); return $GLOBALS['invite_form']; }
}
$GLOBALS['invite_asked'] = array();
$GLOBALS['invite_line']  = '<b>Never</b>';
$GLOBALS['invite_form']  = array();

if ( $card_here ) {
	require_once $card_file;
}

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

/** Put a post and its meta straight into the stand-in's tables. */
function seed( $type, $status, $title, $author, array $meta, $content = '', $date_gmt = '' ) {
	$GLOBALS['next_id'] = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 100;

	$post                = new WP_Post();
	$post->ID            = $GLOBALS['next_id'];
	$post->post_type     = $type;
	$post->post_status   = $status;
	$post->post_title    = $title;
	$post->post_author   = (string) (int) $author;
	$post->post_content  = $content;
	$post->post_date_gmt = $date_gmt;

	$GLOBALS['posts'][ $post->ID ] = $post;
	posts_changed();

	foreach ( $meta as $key => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ $key ] = array( $value );
	}

	return $post->ID;
}

function mentor( $status, $author, array $fields ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] = $value;
	}

	return seed( WPCPM_Mentor_Records::POST_TYPE, $status, $fields['key'], $author, $meta );
}

function enrollment( $status, array $fields ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Enrollments::FIELDS[ $field ] ] = $value;
	}

	$meta[ WPCPM_Enrollments::META_AIRTABLE ] = array();

	return seed( WPCPM_Enrollments::POST_TYPE, $status, $fields['key'], 0, $meta );
}

/** A mentor's fields: the ones the card reads, the rest as the record keeps them. */
function mentor_fields( $key, $name, $state, $email, array $over = array() ) {
	return array_merge(
		array(
			'key'         => $key,
			'state'       => $state,
			'name'        => $name,
			'email'       => $email,
			'profile'     => '',
			'country'     => '',
			'languages'   => array(),
			'expertise'   => array(),
			'sponsorship' => array(),
			'hours'       => '',
			'application' => 0,
			'since'       => 0,
		),
		$over
	);
}

function enrollment_fields( $key, $state, $mentor, $n, array $over = array() ) {
	return array_merge(
		array(
			'key'         => $key,
			'name'        => 'Student ' . $n,
			'email'       => 'student.' . $n . '@example.org',
			'track'       => 'track-a',
			'status'      => 'Track A Status',
			'state'       => $state,
			'institution' => 'recSCH00000000001',
			'mentor'      => $mentor,
			'start'       => '2026-09-01',
		),
		$over
	);
}

/** One row of the audit about a mentor, as the audit's own writer stores it, `$at` seconds after the first of them. */
function audit_row( $key, $message, $actor, $at, $note = '', $made = '' ) {
	$time = 1798000000 + $at;
	$data = ( '' === $note ? array() : array( 'note' => $note ) ) + ( '' === $made ? array() : array( 'made' => $made ) );

	return seed(
		WPCPM_Institution_Audit::POST_TYPE,
		'private',
		'row ' . $at,
		$actor,
		array(
			WPCPM_Institution_Audit::META_KIND       => '' === $made ? 'mentor_state' : 'mentor_rec_changed',
			WPCPM_Institution_Audit::META_ACTOR      => $actor,
			WPCPM_Institution_Audit::META_DATA       => $data,
			WPCPM_Institution_Audit::META_MENTOR_REC => $key,
		),
		$message,
		gmdate( 'Y-m-d H:i:s', $time )
	);
}

WPCPM_Enrollments::register_post_status();

$removed = WPCPM_People_Keys::STATUS_REMOVED;

$m1 = 'mntSITE0000000001';
$m2 = 'mntSITE0000000002';
$m3 = 'mntSITE0000000003';
$m4 = 'mntSITE0000000004';
$m5 = 'mntSITE0000000005';
$m9 = 'mntSITE0000000009';
$country_id = 'recCTY00000000001';
$since_day  = 'December 28, 2026';

$GLOBALS['user_logins'] = array( 21 => 'padure_login', 22 => 'lonely-login' );
$GLOBALS['user_names']  = array( 7 => 'Alicja Przykładowa' );
$GLOBALS['users']       = array( 7, 21, 22 );

// The school's row, as the Institutions index keeps it, and the application the first mentor came through.
$GLOBALS['opts']['wpcpm_institutions_index'] = array(
	'v'    => 1,
	'read' => 0,
	'rows' => array( 'recSCH00000000001' => array( 'name' => 'Szkoła Źdźbło' ) ),
);
$GLOBALS['posts'][901]       = new WP_Post();
$GLOBALS['posts'][901]->ID   = 901;
$GLOBALS['posts'][901]->post_type   = WPCPM_Mentor_Application::POST_TYPE;
$GLOBALS['posts'][901]->post_status = 'private';
$GLOBALS['pmeta'][901][ WPCPM_Mentor_Application::META_REFERENCE ] = array( 'MAPP-2026-0001' );
$GLOBALS['posts'][902]       = new WP_Post();
$GLOBALS['posts'][902]->ID   = 902;
$GLOBALS['posts'][902]->post_type   = 'post';
$GLOBALS['posts'][902]->post_status = 'publish';
$GLOBALS['pmeta'][902][ WPCPM_Mentor_Application::META_REFERENCE ] = array( 'NOT-AN-APPLICATION' );

mentor(
	'private',
	21,
	mentor_fields(
		$m1,
		'Pădure Înaltă',
		'active',
		'padure@example.org',
		array(
			'profile'     => 'https://profiles.wordpress.org/padure-example/',
			'country'     => 'Romania',
			'languages'   => array( 'Română', 'English' ),
			'expertise'   => array( 'Core', 'Polyglots' ),
			'sponsorship' => array(
				'Sponsored'            => 'Yes',
				'Sponsor Company Name' => 'spoSITE0000000001',
			),
			'hours'       => '4',
			'application' => 901,
			'since'       => 1798423200,
		)
	)
);
mentor( 'private', 22, mentor_fields( $m2, 'Źdźbło Łąkowe', 'active', 'zdzblo@example.org', array( 'country' => $country_id ) ) );
mentor( 'private', 0, mentor_fields( $m3, 'الواحة الخضراء', 'inactive', 'alwaha@example.org', array( 'country' => 'Poland', 'since' => 1798423200 ) ) );
mentor( $removed, 0, mentor_fields( $m4, '架空 花子', 'active', 'hanako@example.org', array( 'country' => 'Japan' ) ) );
mentor( 'private', 0, mentor_fields( $m5, '<b>Z</b>', 'active', 'zed@example.org', array( 'country' => '<i>Nowhere</i>' ) ) );

enrollment( 'private', enrollment_fields( 'enrSITE0000000001', WPCPM_Enrollment_States::ENROLLED, $m1, 1, array( 'start' => '2026-10-01' ) ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000002', WPCPM_Enrollment_States::PAUSED, $m1, 2, array( 'start' => '2026-11-02' ) ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000006', WPCPM_Enrollment_States::GRADUATED, $m1, 6, array( 'start' => '2026-12-01' ) ) );
enrollment( $removed, enrollment_fields( 'enrSITE0000000005', WPCPM_Enrollment_States::ENROLLED, $m1, 5 ) );
// A mentor's key in another letter case is another key: it lists for nobody.
enrollment( 'private', enrollment_fields( 'enrSITE0000000007', WPCPM_Enrollment_States::ENROLLED, strtoupper( $m1 ), 7 ) );

// Stored in the words of before 1 January 2027, which named nothing.
audit_row( $m1, 'Made on the site.', 0, 0, '', 'activation' );
audit_row( $m1, '', 7, 60 );
audit_row( $m1, 'Moved from Active to Inactive.', 7, 120, 'Na urlop' );
for ( $n = 1; $n <= 51; $n++ ) {
	$last_history = audit_row( $m2, 'Entry ' . $n . '.', 0, $n * 60 );
}

// The first mentor's notes: two an Administrator wrote and one the import brought, signed as the import signs it.
WPCPM_Person_Notes::add( $m1, 'Prefers evening calls.', 7, array( 'date' => '2026-11-03 10:00:00' ) );
WPCPM_Person_Notes::add( $m1, 'Spoke with them about the group sessions.', 7, array( 'date' => '2026-11-10 12:30:00' ) );
WPCPM_Person_Notes::add( $m1, 'Asked about a sponsor.', 0, array( 'date' => '2026-10-20 08:00:00', 'author_name' => 'Imported from Airtable', 'source' => 'airtable-notes:recMNT00000000001' ) );

WPCPM_People_Views::write_list();

/** What a recorder holds now, to be compared after a drawing. */
function recorded() {
	return array(
		'writes'  => $GLOBALS['writes'],
		'options' => $GLOBALS['opt_writes'],
		'umeta'   => $GLOBALS['umeta_writes'],
		'fetches' => $GLOBALS['fetches'],
		'mails'   => $GLOBALS['mails'],
	);
}

$GLOBALS['writes']       = array();
$GLOBALS['opt_writes']   = array();
$GLOBALS['umeta_writes'] = array();
$GLOBALS['fetches']      = array();
$GLOBALS['mails']        = array();
$quiet = recorded();

/** The record frozen for the move, as the freeze's own option holds it: begun a minute ago, until in an hour. */
function freeze_on() {
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array(
		'since' => time() - 60,
		'until' => time() + 3600,
		'by'    => 0,
		'moved' => 0,
	);
}

function freeze_off() {
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
}

/**
 * Whether typing was kept as long as the freeze asks: the time the press stored lies between the freeze's ask read just
 * before the press and its ask read now, so a second that ticks in between changes nothing.
 */
function kept_for_freeze( $kept, $before ) {
	return isset( $kept['for'] ) && $kept['for'] <= $before && $kept['for'] >= WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR );
}

/**
 * The card as one request draws it: the viewer, the setting, the key asked for, and the frame the view hands it.
 */
function draw( $key, $viewer = 7, $on_site = true, array $asked = array() ) {
	if ( ! class_exists( 'WPCPM_Mentor_Card' ) ) {
		return '';
	}

	new_request();
	$GLOBALS['uid']            = $viewer;
	$GLOBALS['people_on_site'] = $on_site;
	$_GET                      = $asked;
	$frame                     = array(
		'page_name' => 'Administrator Dashboard',
		'messages'  => static function () {
			echo '<div class="frame-messages">MESSAGES</div>';
		},
	);

	ob_start();
	WPCPM_Mentor_Card::render( $key, $frame );

	return (string) ob_get_clean();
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
				return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<wbr>', '', $cell[2] ) ) ) ) );
			},
			$tds
		);
	}

	return $rows;
}

/** One inner fold of a drawing: its second piece and its body; null when there is none of that title. */
function fold_of( $html, $title ) {
	$found = preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">' . preg_quote( $title, '#' ) . '</span>(?:<span class="wpcpm-ui-fold__second">([^<]*)</span>)?</span>.*?</summary><div class="wpcpm-ui-fold__body">((?:[^<]++|<(?!/?details\b)|<details\b.*?</details>)*+)</details>#s', $html, $m );

	return $found ? array( 'open' => '' !== $m[1], 'second' => $m[2], 'body' => (string) preg_replace( '#</div>$#', '', $m[3] ) ) : null;
}

/** The rows of a list: the name, its link, the tag's words and class, and the facts as words. */
function list_rows( $html ) {
	$rows = array();

	preg_match_all( '#<li class="wpcpm-ui-list__row[^"]*">(.*?)</li>#s', $html, $lis );

	foreach ( $lis[1] as $li ) {
		preg_match( '#<span class="wpcpm-ui-list__name">(?:<a href="([^"]*)">)?(.*?)(?:</a>)?</span>#s', $li, $name );
		preg_match( '#<span class="wpcpm-status( wpcpm-status--[a-z]+)?">([^<]*)</span>#', $li, $tag );
		preg_match_all( '#<span class="wpcpm-ui-item__fact">(.*?)</span>(?=<span class="wpcpm-ui-item__fact">|</span></div>)#s', $li, $facts );
		$rows[] = array(
			'name'  => html_entity_decode( strip_tags( str_replace( '<wbr>', '', $name[2] ) ) ),
			'href'  => html_entity_decode( $name[1] ),
			'tag'   => isset( $tag[2] ) ? array( trim( $tag[1] ), html_entity_decode( $tag[2] ) ) : array(),
			'facts' => array_map(
				static function ( $fact ) {
					return html_entity_decode( strip_tags( $fact ) );
				},
				$facts[1]
			),
		);
	}

	return $rows;
}

$line  = 'Read only: the site does not keep the record now. Change students and mentors in Airtable.';
$line_p = '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . $line . '</p>';
$head  = '<header class="wpcpm-head"><div class="wpcpm-head__copy"><div class="wpcpm-ui-head-row">Administrator Dashboard</div><p class="wpcpm-ui-back"><a href="https://example.org/administrator-dashboard/?wpcpm_view=mentors" aria-label="Back to All mentors">' . WPCPM_Icons::svg( 'chevron-down', 16 ) . 'All mentors</a></p>';
$gone  = $head . '<h2 class="wpcpm-head__title">Mentors</h2>' . '<p class="wpcpm-head__lede">This mentor is not on the site&#039;s record.</p></div></header><div class="frame-messages">MESSAGES</div>';
$students_url = 'https://example.org/administrator-dashboard/?wpcpm_view=students&wpcpm_enrollment=';

function states_tag( $state ) {
	$tone = WPCPM_Enrollment_States::tone( $state );

	return array( '' === $tone ? '' : 'wpcpm-status--' . $tone, WPCPM_Enrollment_States::words( $state ) );
}

// ------------------------------------------------------------------ the public face
echo "--- the public face\n";
ck( 'the class is there', array( $card_here, class_exists( 'WPCPM_Mentor_Card' ) ), array( true, true ) );

if ( class_exists( 'WPCPM_Mentor_Card' ) ) {
	$class   = new ReflectionClass( 'WPCPM_Mentor_Card' );
	$methods = array();
	foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		$methods[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
	}
	sort( $methods );
	ck( 'the public methods are init, the three handlers, render, and what several mentors at once share', $methods, array( 'change_state', 'handle_details', 'handle_note', 'handle_state', 'init', 'lines', 'render', 'too_long', 'too_long_line' ) );
	ck( 'the three actions are public, named as the plan names them', array( $class->getConstant( 'ACTION_DETAILS' ), $class->hasConstant( 'ACTION_STATE' ) ? $class->getConstant( 'ACTION_STATE' ) : null, $class->hasConstant( 'ACTION_NOTE' ) ? $class->getConstant( 'ACTION_NOTE' ) : null ), array( 'wpcpm_mentor_details', 'wpcpm_mentor_state', 'wpcpm_mentor_note_add' ) );
	$shape = static function ( $name ) use ( $class ) {
		return $class->hasMethod( $name ) ? array( (string) $class->getMethod( $name )->getReturnType(), $class->getMethod( $name )->getNumberOfParameters() ) : array( 'none', -1 );
	};
	ck( 'the two new handlers take nothing and return nothing', array( $shape( 'handle_state' ), $shape( 'handle_note' ) ), array( array( 'void', 0 ), array( 'void', 0 ) ) );
	$params = array();
	foreach ( $class->getMethod( 'render' )->getParameters() as $param ) {
		$params[] = ( $param->getType() ? $param->getType() . ' ' : '' ) . '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
	}
	ck( 'render( $key, array $frame = array() ): void', array( $params, (string) $class->getMethod( 'render' )->getReturnType() ), array( array( '$key', "array \$frame = array (\n)" ), 'void' ) );
	$consts = array();
	foreach ( $class->getReflectionConstants() as $constant ) {
		$consts[ $constant->getName() ] = $constant->isPrivate() ? 'private' : 'public';
	}
	ksort( $consts );
	$want_consts = array(
			'ACTION_DETAILS' => 'public',
			'ACTION_STATE'   => 'public',
			'ACTION_NOTE'    => 'public',
			'VIEW_STUDENTS'  => 'private',
			'VIEW_MENTORS'   => 'private',
			'ARG_ENROLLMENT' => 'private',
			'ARG_MENTOR'     => 'private',
			'ANCHOR'         => 'private',
			'HISTORY_SHOWN'  => 'private',
			'FLASH'          => 'private',
			'KEPT_FORM'      => 'private',
			'OPEN_DETAILS'   => 'private',
			'HOURS_MAX'      => 'private',
			'KEY_MAX'        => 'private',
			'FIELDS'         => 'private',
			'LISTS'          => 'private',
			'LIST_PREFIX'    => 'private',
			'KEPT_STATE'     => 'private',
			'KEPT_NOTE'      => 'private',
			'OPEN_STATE'     => 'private',
			'OPEN_NOTES'     => 'private',
			'NOTE_AGAIN'     => 'private',
	);
	ksort( $want_consts );
	ck( 'every constant is private but the three actions\'', $consts, $want_consts );
	ck(
		'the dashboard\'s strings and the history\'s length are the card\'s',
		array( $class->getConstant( 'VIEW_STUDENTS' ), $class->getConstant( 'VIEW_MENTORS' ), $class->getConstant( 'ARG_ENROLLMENT' ), $class->getConstant( 'ARG_MENTOR' ), $class->getConstant( 'ANCHOR' ), $class->getConstant( 'HISTORY_SHOWN' ) ),
		array( 'students', 'mentors', 'wpcpm_enrollment', 'wpcpm_mentor', 'wpcpm-mentor-record', 50 )
	);
	ck( 'the class is final', $class->isFinal(), true );
	$source = (string) file_get_contents( $card_file );
	// The file's code without its comments, which name what the card does not do.
	$code = '';
	foreach ( token_get_all( $source ) as $tok ) {
		$code .= is_array( $tok ) ? ( in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : $tok[1] ) : $tok;
	}
	ck( 'three hooks, one for each handler and no other; no filter and no action fired', array( 1, 1, 1, 3, 0 ), array(
		preg_match_all( '/\badd_action\s*\(\s*\'admin_post_\' \. self::ACTION_DETAILS,\s*array\(\s*__CLASS__,\s*\'handle_details\'\s*\)\s*\)/', $code ),
		preg_match_all( '/\badd_action\s*\(\s*\'admin_post_\' \. self::ACTION_STATE,\s*array\(\s*__CLASS__,\s*\'handle_state\'\s*\)\s*\)/', $code ),
		preg_match_all( '/\badd_action\s*\(\s*\'admin_post_\' \. self::ACTION_NOTE,\s*array\(\s*__CLASS__,\s*\'handle_note\'\s*\)\s*\)/', $code ),
		preg_match_all( '/\badd_action\s*\(/', $code ),
		preg_match( '/\b(add_filter|do_action|apply_filters)\s*\(/', $code ),
	) );
	ck( 'the card writes through the record\'s two calls, the notes\' one and the flash, and sends and asks nothing: no mail, no request, no Airtable, no direct write, no student, no account and no told set touched', array( 1, 1, 1, 0, 0, 0, 0, 0 ), array(
		preg_match_all( '/WPCPM_Mentor_Records::patch\(/', $code ),
		preg_match_all( '/WPCPM_Mentor_Records::set_state\(/', $code ),
		preg_match_all( '/WPCPM_Person_Notes::add\(/', $code ),
		preg_match( '/\b(update_option|add_option|delete_option|update_post_meta|add_post_meta|delete_post_meta|wp_insert_post|wp_update_post|update_user_meta|delete_user_meta|wp_mail|wp_remote_[a-z]+|set_transient)\s*\(/', $code ),
		preg_match( '/new WPCPM_Airtable|WPCPM_Airtable::(?!is_record_id)/', $code ),
		preg_match( '/WPCPM_Mentor_Records::(insert|erase|remove|fill)\(/', $code ),
		preg_match( '/WPCPM_Enrollments::(patch|insert|fill|remove|assign_account)\(/', $code ),
		preg_match( '/WPCPM_Mentor_Assigned|WPCPM_People_Accounts|wpcpm_mentees_owed|wpcpm_mentees_told/', $code ),
	) );
	ck( 'two forms of its own, the details form and the note form, and no button of its own: the button is the part\'s', array( 2, 0 ), array( substr_count( $code, '<form' ), substr_count( strtolower( $code ), '<button' ) ) );
	ck( 'the posted names the card reads are the eight of the form and their drawn values, the key and the direction of a decision, and the record\'s other fields are never read from a post', array( array( 'country', 'expertise', 'hours', 'key', 'languages', 'places', 'sponsor', 'sponsor_list', 'sponsored', 'to', 'was_' ), 0 ), array(
		( static function () use ( $code ) {
			preg_match_all( '/WPCPM_Request::posted_(?:text|names|list)\(\s*\'([a-z_]+)\'|self::posted_names\(\s*\'([a-z_]+)\'/', $code, $m );
			$names = array_unique( array_filter( array_merge( $m[1], $m[2] ) ) );
			sort( $names );
			return array_values( $names );
		} )(),
		preg_match( '/\$_(POST|REQUEST|GET)\b/', $code ),
	) );
	ck( 'the card\'s class is wpcpm-mentor-record, never the Student Report Card\'s wpcpm-mentor-card', array( substr_count( $source, 'wpcpm-mentor-record' ) > 0, 0 === substr_count( $source, 'wpcpm-mentor-card' ) ), array( true, true ) );
}

ck(
	'the dashboard\'s view and argument names, where it defines them, are the card\'s',
	array(
		defined( 'WPCPM_Administrators_Dashboard::VIEW_STUDENTS' ) ? constant( 'WPCPM_Administrators_Dashboard::VIEW_STUDENTS' ) : 'students',
		defined( 'WPCPM_Administrators_Dashboard::ARG_ENROLLMENT' ) ? constant( 'WPCPM_Administrators_Dashboard::ARG_ENROLLMENT' ) : 'wpcpm_enrollment',
	),
	class_exists( 'WPCPM_Mentor_Card' )
		? array( ( new ReflectionClass( 'WPCPM_Mentor_Card' ) )->getConstant( 'VIEW_STUDENTS' ), ( new ReflectionClass( 'WPCPM_Mentor_Card' ) )->getConstant( 'ARG_ENROLLMENT' ) )
		: array( 'no class', 'no class' )
);

// ------------------------------------------------------------------ site mode, the first mentor
echo "--- site mode, the first mentor\n";
$site = draw( $m1 );

/** A drawing without what is there only while the site keeps the record: the row Invitation sent, the folds that post and the Decide area with the line under it. */
function without_change( $html ) {
	$html = (string) preg_replace( '#<tr role="row"><th[^>]*>Invitation sent</th>.*?</tr>#s', '', $html );
	$html = (string) preg_replace( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Change the details</span>(?:[^<]++|<(?!/?details\b)|<details\b.*?</details>)*+</details>#s', '', $html );
	$html = (string) preg_replace( '#<li class="wpcpm-ui-folds__item"><details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)?><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Notes</span>.*?</details></li>#s', '', $html );
	$html = (string) preg_replace( '#<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Make inactive asks .*?</p>#s', '', $html );
	$area = decide_of( $html );

	return null === $area ? $html : str_replace( $area, '', $html );
}

/** What the card's one Decide area holds, from its opening tag to the tag that closes it; null when none is drawn. */
function decide_of( $html ) {
	$at = strpos( $html, '<div class="wpcpm-ui-decide"' );

	if ( false === $at ) {
		return null;
	}

	$depth = 0;
	$from  = $at;

	while ( 1 === preg_match( '#<(/?)div\b[^>]*>#', $html, $tag, PREG_OFFSET_CAPTURE, $from ) ) {
		$depth += '' === $tag[1][0] ? 1 : -1;
		$from   = $tag[0][1] + strlen( $tag[0][0] );

		if ( 0 === $depth ) {
			return substr( $html, $at, $from - $at );
		}
	}

	return null;
}

$core = without_change( $site );
ck( 'the head: the page name, the way back to All mentors, the mentor\'s name as the heading and the facts, no lede; then the messages once, then the item', array( 1 === preg_match( '#^' . preg_quote( $head, '#' ) . '<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">[^<]+</h2><p class="wpcpm-ui-item__facts">.*?</p></div></header><div class="frame-messages">MESSAGES</div><article class="wpcpm-mentor-record wpcpm-ui-item" id="wpcpm-mentor-record">#', $site ), substr_count( $site, 'MESSAGES' ), substr_count( $site, '<article' ), substr_count( $site, '</article>' ) ), array( true, 1, 1, 1 ) );
ck( 'with the setting on, no read-only line and no word of Airtable: the imported note says it was brought over from the old records, and links to nothing', array( '' !== $site, false === strpos( $site, 'Read only until' ), false === strpos( $site, 'Airtable' ), 1 === substr_count( $site, 'Brought over from the old records<' ), 0 === preg_match( '#<a [^>]*airtable#i', $site ) ), array( true, true, true, true, true ) );
ck(
	'the heading is the name alone, an h2 whose id the table is labelled by; the profile the record names (not the account\'s login) and the key each have a row of the table, the key the last',
	1 === preg_match( '#<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">Pădure Înaltă</h2>#', $site )
		&& 1 === preg_match( '#WordPress.org profile</th><td [^>]*><a href="https://profiles.wordpress.org/padure-example/">padure-example</a></td>#', $site )
		&& 1 === preg_match( '#Mentor key</th><td [^>]*><code class="wpcpm-ui-item__ref">' . $m1 . '</code></td></tr></tbody></table>#', $site )
		&& false === strpos( $site, 'padure_login' ) && 1 === preg_match( '#<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table" aria-labelledby="wpcpm-mentor-record-title">#', $site ),
	true
);
ck(
	'line 2: the green "Active" tag, then the country, the languages joined by a comma and "Since" the day',
	1 === preg_match( '#<p class="wpcpm-ui-item__facts"><span class="wpcpm-status wpcpm-status--green">Active</span><span class="wpcpm-ui-item__run"><span class="wpcpm-ui-item__fact">Romania</span><span class="wpcpm-ui-item__fact">Română, English</span><span class="wpcpm-ui-item__fact">Since ' . $since_day . '</span></span></p>#', $site ),
	true
);
ck(
	'the table: fifteen rows in order, each label a row header',
	array( kv_rows( $site ), substr_count( $site, '<th scope="row" role="rowheader" class="wpcpm-ui-cell--text">' ), 1 === preg_match( '#<td class="wpcpm-ui-cell--token" role="cell"><a href="mailto:padure@example.org">padure@example.org</a></td>#', $site ) ),
	array(
		array(
			array( 'Email address', 'padure@example.org' ),
			array( 'WordPress.org profile', 'padure-example' ),
			array( 'Country', 'Romania' ),
			array( 'Languages', 'Română, English' ),
			array( 'Expertise', 'Core, Polyglots' ),
			array( 'Available hours per week', '4' ),
			array( 'Students they can take', 'Not said' ),
			array( 'Sponsored', 'Yes' ),
			array( 'Sponsor', 'Firma Przykład' ),
			array( 'Looking for a sponsor', 'Not recorded' ),
			array( 'Application', 'MAPP-2026-0001' ),
			array( 'Mentor Report Card', 'Open the Mentor Report Card' ),
			array( 'Last seen', 'Not on record' ),
			array( 'Invitation sent', 'Never' ),
			array( 'Mentor key', $m1 ),
		),
		15,
		true,
	)
);
ck( 'the value of a row the record leaves empty is "Not recorded", of a mentor never seen "Not on record", and of one who has not said how many students they can take "Not said", all three muted, and nothing else is muted', array( substr_count( $site, 'wpcpm-ui-cell--empty' ), 1 === preg_match( '#<td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty" role="cell">Not recorded</td>#', $site ), 1 === preg_match( '#<td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty" role="cell">Not on record</td>#', $site ), 1 === preg_match( '#<td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty" role="cell">Not said</td>#', $site ) ), array( 3, true, true, true ) );
ck( 'four links in the table: the address opens the reader\'s mail, the username the WordPress.org profile, the application\'s reference the application, and the Mentor Report Card opens as this mentor; the heading is no link', array( 1 === preg_match( '#<table.*?</table>#s', $site, $table ) ? array( substr_count( $table[0], '<a ' ), false !== strpos( html_entity_decode( $table[0] ), '<a href="https://example.org/administrator-dashboard/?wpcpm_view=mentor-applications&wpcpm_mentor_applications_one=901">MAPP-2026-0001</a>' ), false !== strpos( $table[0], '<a href="https://example.org/mentor-report-card/?wpcpm_mentor=' . (int) WPCPM_People::mentor( $m1, WPCPM_People::SOURCE_RECORD )['user_id'] . '">Open the Mentor Report Card</a>' ) ) : array(), 0 === preg_match( '#<h2[^>]*><a #', $site ) ), array( array( 4, true, true ), true ) );
$GLOBALS['gate_open'] = false;
$shut_card            = kv_rows( draw( $m1 ) );
$GLOBALS['gate_open'] = true;
ck( 'a mentor whose Mentor Report Card is closed to them has the reason in place of the link', array_column( $shut_card, 1, 0 )['Mentor Report Card'] ?? null, 'Closed while the mentor is inactive' );

$folds = array( fold_of( $site, 'Students' ), fold_of( $site, 'History' ) );
ck( 'besides the change fold, two folds, in this order, each in a list item, both closed, and no Notes fold', array( 1 === preg_match( '#</table><ul class="wpcpm-ui-folds" role="list"><li class="wpcpm-ui-folds__item"><details[^>]*>.*Students.*</details></li><li class="wpcpm-ui-folds__item"><details[^>]*>.*History.*</details></li></ul></article>$#s', $core ), substr_count( $core, '<details' ), null !== $folds[0] ? $folds[0]['open'] : 'none', null !== $folds[1] ? $folds[1]['open'] : 'none', false === strpos( $core, 'Notes' ) ), array( true, 2, false, false, true ) );
ck( 'the Students fold says "2 current students"', null !== $folds[0] ? $folds[0]['second'] : null, '2 current students' );

$students = null !== $folds[0] ? list_rows( $folds[0]['body'] ) : array();
$tag_2    = states_tag( WPCPM_Enrollment_States::PAUSED );
$tag_1    = states_tag( WPCPM_Enrollment_States::ENROLLED );
$tag_6    = states_tag( WPCPM_Enrollment_States::GRADUATED );
ck(
	'the students: the two current ones first, by start newest first, then the graduated one; the removed enrollment and the other letter case in none',
	$students,
	array(
		array( 'name' => 'Student 2', 'href' => $students_url . 'enrSITE0000000002', 'tag' => $tag_2, 'facts' => array( 'Track A Label', 'Szkoła Źdźbło', 'Started November 2, 2026' ) ),
		array( 'name' => 'Student 1', 'href' => $students_url . 'enrSITE0000000001', 'tag' => $tag_1, 'facts' => array( 'Track A Label', 'Szkoła Źdźbło', 'Started October 1, 2026' ) ),
		array( 'name' => 'Student 6', 'href' => $students_url . 'enrSITE0000000006', 'tag' => $tag_6, 'facts' => array( 'Track A Label', 'Szkoła Źdźbło', 'Started December 1, 2026' ) ),
	)
);
ck( 'the three states read differently, so each row\'s tag is its own state\'s', '' !== $site ? count( array_unique( array( implode( '|', $tag_2 ), implode( '|', $tag_1 ), implode( '|', $tag_6 ) ) ) ) : 0, 3 );
ck( 'the removed enrollment and the one whose mentor is another letter case are in none; no student\'s address is in the drawing', array( '' !== $site, false === strpos( $site, 'enrSITE0000000005' ), false === strpos( $site, 'enrSITE0000000007' ), 0 === preg_match( '/student\.\d+@example\.org/', $site ) ), array( true, true, true, true ) );
ck( 'the students are a list (not a table), each name its row\'s one link', array( null !== $folds[0] && 1 === substr_count( $folds[0]['body'], '<ul class="wpcpm-ui-list wpcpm-ui-list--names">' ), null !== $folds[0] && 3 === substr_count( $folds[0]['body'], '<a href="' ), null !== $folds[0] && false === strpos( $folds[0]['body'], '<table' ) ), array( true, true, true ) );

$history = null !== $folds[1] ? list_rows( $folds[1]['body'] ) : array();
$moment  = static function ( $at ) {
	return gmdate( 'F j, Y g:i a', 1798000000 + $at );
};
ck(
	'the history: newest first; the stored sentence with the note after it; an empty message reads as the plain line; "The site" for no account; the moment, then who',
	$history,
	array(
		array( 'name' => 'Moved from Active to Inactive. Note: Na urlop', 'href' => '', 'tag' => array(), 'facts' => array( $moment( 120 ), 'Alicja Przykładowa' ) ),
		array( 'name' => 'Something was recorded for this mentor.', 'href' => '', 'tag' => array(), 'facts' => array( $moment( 60 ), 'Alicja Przykładowa' ) ),
		array( 'name' => 'The mentor\'s record was made on the site.', 'href' => '', 'tag' => array(), 'facts' => array( $moment( 0 ), 'The site' ) ),
	)
);
ck(
	'the history is the institution history\'s shape: a list with the facts under, each moment a time element holding its datetime whole, and no line about the latest when there are three rows',
	array( null !== $folds[1] && 1 === strpos( $folds[1]['body'], 'ul class="wpcpm-ui-list wpcpm-ui-list--under"' ), null !== $folds[1] && 1 === preg_match( '#<time datetime="' . preg_quote( gmdate( 'c', 1798000120 ), '#' ) . '"><span class="wpcpm-ui-whole">' . preg_quote( $moment( 120 ), '#' ) . '</span></time>#', $folds[1]['body'] ), false === strpos( $site, 'Showing the latest' ) ),
	array( true, true, true )
);

// ------------------------------------------------------------------ the second mentor
echo "--- the second mentor\n";
$two = draw( $m2 );
$two_folds = array( fold_of( $two, 'Students' ), fold_of( $two, 'History' ) );
ck( 'the country, kept as a Countries record ID, is left out of the facts and "Not recorded" in the table, and the ID is nowhere in the drawing', array( 1 === preg_match( '#<p class="wpcpm-ui-item__facts"><span class="wpcpm-status wpcpm-status--green">Active</span></p>#', $two ), ( kv_rows( $two )[2] ?? null ), false === strpos( $two, $country_id ) ), array( true, array( 'Country', 'Not recorded' ), true ) );
/**
 * What the row Email address holds.
 *
 * @param string $key The mentor.
 * @return string Its markup.
 */
function mail_cell( $key ) {
	return 1 === preg_match( '#>Email address</th><td[^>]*>(.*?)</td>#s', draw( $key ), $m ) ? $m[1] : 'NO ROW';
}

$mail_before = $GLOBALS['user_emails'];
$mail_cells  = array( mail_cell( $m1 ) );
foreach ( array( 'PADURE@example.org', 'other@example.org', 'odd?name+tag@example.org' ) as $of_account ) {
	$GLOBALS['user_emails'][21] = $of_account;
	$mail_cells[]               = mail_cell( $m1 );
}
$GLOBALS['user_emails'] = $mail_before;
ck(
	'Email address is the one the mentor is written to, a link: the record\'s while the account holds none; the account\'s, and the record\'s named when it is another; an unusual one whole in the link',
	$mail_cells,
	array(
		'<a href="mailto:padure@example.org">padure@example.org</a>',
		'<a href="mailto:padure@example.org">padure@example.org</a>',
		'<a href="mailto:other@example.org">other@example.org</a>. The record has another one: padure@example.org',
		'<a href="mailto:odd%3Fname%2Btag@example.org">odd?name+tag@example.org</a>. The record has another one: padure@example.org',
	)
);
ck( 'with no start, no "Since" in the facts; the empty rows say "Not recorded", and what is not known of the account in its own words; an empty list of students says so', array( false === strpos( $two, 'Since' ), array_column( kv_rows( $two ), 1 ), null !== $two_folds[0] ? $two_folds[0]['second'] : null, null !== $two_folds[0] ? $two_folds[0]['body'] : null ), array( true, array_merge( array( 'zdzblo@example.org' ), array_fill( 0, 5, 'Not recorded' ), array( 'Not said' ), array_fill( 0, 4, 'Not recorded' ), array( 'Open the Mentor Report Card', 'Not on record', 'Never', $m2 ) ), '0 current students', '<p class="wpcpm-ui-list__empty">No student has this mentor.</p>' ) );
$two_rows = null !== $two_folds[1] ? list_rows( $two_folds[1]['body'] ) : array();
ck( 'fifty history rows, the latest first (Entry 51 to Entry 2), and the oldest not drawn', array( count( $two_rows ), $two_rows[0]['name'] ?? '', $two_rows[49]['name'] ?? '', false === strpos( $two, 'Entry 1.' ) ), array( 50, 'Entry 51.', 'Entry 2.', true ) );
ck( 'and the muted line "Showing the latest 50." right after the list, once', array( substr_count( $two, 'Showing the latest 50.' ), null !== $two_folds[1] && 1 === preg_match( '#</ul><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Showing the latest 50\.</p>$#', $two_folds[1]['body'] ) ), array( 1, true ) );
$last_history_post = $GLOBALS['posts'][ $last_history ];
unset( $GLOBALS['posts'][ $last_history ] );
$exactly_fifty = fold_of( draw( $m2 ), 'History' );
ck( 'exactly fifty history rows are all drawn without the latest line', array( null !== $exactly_fifty ? count( list_rows( $exactly_fifty['body'] ) ) : 0, null !== $exactly_fifty && false === strpos( $exactly_fifty['body'], 'Showing the latest 50.' ) ), array( 50, true ) );
$GLOBALS['posts'][ $last_history ] = $last_history_post;

// ------------------------------------------------------------------ which mentor
echo "--- which mentor\n";
ck( 'a padded key opens the same card', array( '' !== $site, draw( ' ' . $m1 . ' ' ) ), array( true, $site ) );
ck( 'who else has this mentor open is asked for, once, with the mentor\'s own key, and stands under the record\'s name and facts, above its details', wpcpm_test_presence( static function () use ( $m1 ) { return draw( ' ' . $m1 . ' ' ); }, 'wpcpm-ui-item__facts', '<table' ), array( array( 'mentor:' . $m1 ), 1, true ) );
ck( 'and not for a mentor who is not there, nor for an account that may not manage', array( wpcpm_test_presence( static function () { return draw( 'abc' ); } )[0], wpcpm_test_presence( static function () use ( $m1 ) { return draw( $m1, 31 ); } )[0] ), array( array(), array() ) );
ck( 'a key as a line break and a tab, trimmed, too', array( '' !== $site, draw( "\t" . $m1 . "\n" ) ), array( true, $site ) );
foreach ( array( $m4 => 'a removed mentor', $m9 => 'a key no record holds', 'abc' => 'a string that is no key', '' => 'no key', strtoupper( $m1 ) => 'the key in another letter case' ) as $ask => $why ) {
	$not = draw( $ask );
	ck( $why . ': the head and the line, the messages, and no item', array( $gone, substr_count( $not, '<article' ), substr_count( $not, '<form' ) ), array( $not, 0, 0 ) );
}
ck( 'the lede of that head is the one line, and nothing else follows the messages', draw( $m9 ), $gone );

// What the reader had chosen in All mentors comes back with them.
$way    = static function ( $html ) { return preg_match( '#<p class="wpcpm-ui-back"><a href="([^"]*)"#', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
$chosen = '&wpcpm_mentors_show=inactive&wpcpm_mentors_find=a%20%26%20b&wpcpm_mentors_page=2';
$asked  = array( 'wpcpm_mentor' => $m1, 'wpcpm_mentors_show' => 'inactive', 'wpcpm_mentors_find' => 'a & b', 'wpcpm_mentors_page' => '2', 'other' => 'x' );
$ways   = array( $way( draw( $m1, 7, true, $asked ) ), $way( draw( $m9, 7, true, $asked ) ) );
ck( 'the way back opens the list as the reader left it, also from a page that holds no record, and takes nothing else along', $ways, array_fill( 0, 2, 'https://example.org/administrator-dashboard/?wpcpm_view=mentors' . $chosen ) );
ck( 'a key that is not text draws the same', array( draw( array( $m1 ) ), draw( null ) ), array( $gone, $gone ) );
$off_gone = draw( $m9, 7, false );
ck( 'not found, with the setting off: the line follows the messages', $off_gone, $gone . $line_p );

// ------------------------------------------------------------------ escaping and the inactive mentor
echo "--- escaping, and the inactive mentor\n";
$z = draw( $m5 );
ck( 'a name with markup is printed escaped, in the title and nowhere raw, and so is a country', array( false !== strpos( $z, '<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">&lt;b&gt;Z&lt;/b&gt;</h2>' ), false === strpos( $z, '<b>Z</b>' ), false !== strpos( $z, '&lt;i&gt;Nowhere&lt;/i&gt;' ), false === strpos( $z, '<i>' ) ), array( true, true, true, true ) );
$inactive = draw( $m3 );
ck( 'an inactive mentor: a neutral "Inactive" tag, "Held by no account" first, the country and the start; no students, no history', array( 1 === preg_match( '#<p class="wpcpm-ui-item__facts"><span class="wpcpm-status">Inactive</span><span class="wpcpm-ui-item__run"><span class="wpcpm-ui-item__fact">Held by no account</span><span class="wpcpm-ui-item__fact">Poland</span><span class="wpcpm-ui-item__fact">Since ' . $since_day . '</span></span></p>#', $inactive ), false === strpos( $inactive, 'wpcpm-status--green' ), null !== fold_of( $inactive, 'Students' ) ? fold_of( $inactive, 'Students' )['second'] : null, substr_count( $inactive, '<p class="wpcpm-ui-list__empty">' ), false !== strpos( $inactive, '<p class="wpcpm-ui-list__empty">Nothing has been recorded for this mentor yet.</p>' ), 2 === substr_count( $inactive, '<a href="' ) && false !== strpos( $inactive, '<a href="mailto:alwaha@example.org">' ) ), array( true, true, '0 current students', 3, true, true ) );
ck( 'a mentor whose record names no profile: the row says so', array( false !== strpos( draw( $m3 ), '<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">الواحة الخضراء</h2>' ), 1 === preg_match( '#WordPress.org profile</th><td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty" role="cell">Not recorded</td>#', draw( $m3 ) ) ), array( true, true ) );

// ------------------------------------------------------------------ the rows the record leaves unusual
echo "--- unusual records\n";
$post_of = static function ( $key ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Mentor_Records::POST_TYPE === $post->post_type && $post->post_title === $key ) {
			return $post->ID;
		}
	}

	return 0;
};
$p1 = $post_of( $m1 );
$set = static function ( $field, $value ) use ( $p1 ) {
	$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS[ $field ] ] = array( $value );
};
$cell = static function ( $html, $label ) {
	foreach ( kv_rows( $html ) as $row ) {
		if ( $label === $row[0] ) {
			return $row[1];
		}
	}

	return null;
};
$sponsored = array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000001' );
$set( 'sponsorship', array_merge( $sponsored, array( 'Wants to be in the looking for sponsors list' => 'Yes' ) ) );
ck( 'the looking-for-a-sponsor cell "Yes" reads Yes', $cell( draw( $m1 ), 'Looking for a sponsor' ), 'Yes' );
$set( 'sponsorship', array_merge( $sponsored, array( 'Wants to be in the looking for sponsors list' => 'Maybe', 'Sponsored' => 'No' ) ) );
ck( 'any other text reads No, in both cells', array( $cell( draw( $m1 ), 'Looking for a sponsor' ), $cell( draw( $m1 ), 'Sponsored' ) ), array( 'No', 'No' ) );
$set( 'sponsorship', array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000099', 'Sponsor company' => 'Acme Example Ltd' ) );
ck( 'a sponsor\'s key the site does not know falls back to the company cell\'s text', $cell( draw( $m1 ), 'Sponsor' ), 'Acme Example Ltd' );
$set( 'sponsorship', array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'Some Text', 'Sponsor company' => 'Acme Example Ltd' ) );
ck( 'a sponsor cell that is no key falls back to the company cell\'s text', $cell( draw( $m1 ), 'Sponsor' ), 'Acme Example Ltd' );
$set( 'sponsorship', array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000001', 'Sponsor company' => 'Acme Example Ltd' ) );
ck( 'a sponsor\'s key the site knows reads the sponsor\'s name, ahead of the company cell', $cell( draw( $m1 ), 'Sponsor' ), 'Firma Przykład' );
$set( 'sponsorship', $sponsored );
$set( 'application', 902 );
ck( 'an application that names a post of another type reads "Not recorded"', $cell( draw( $m1 ), 'Application' ), 'Not recorded' );
$set( 'application', 903 );
ck( 'and one that names no post at all', $cell( draw( $m1 ), 'Application' ), 'Not recorded' );
$set( 'application', 901 );
$set( 'languages', 'Română' );
ck( 'a list the record keeps as one text is that text', array( $cell( draw( $m1 ), 'Languages' ), $cell( draw( $m1 ), 'Country' ) ), array( 'Română', 'Romania' ) );
$set( 'languages', array( 'Română', 'English' ) );
$set( 'since', 'not a time' );
ck( 'a start that is no time draws no "Since"', array( '' !== $site, false === strpos( draw( $m1 ), 'Since' ) ), array( true, true ) );
$set( 'since', '2026-10-01' );
$text_since = draw( $m1 );
ck( 'a date text is not a numeric start and draws no "Since"', array( false !== strpos( $text_since, 'wpcpm-mentor-record-title' ), false === strpos( $text_since, 'Since ' ) ), array( true, true ) );
$set( 'since', '1798423200' );
ck( 'a numeric start kept as text still draws its day', false !== strpos( draw( $m1 ), '<span class="wpcpm-ui-item__fact">Since ' . $since_day . '</span>' ), true );
$set( 'since', 1798423200 );
$set( 'name', '' );
ck( 'a mentor with no name is titled by the key', 1 === preg_match( '#<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">' . $m1 . '</h2>#', draw( $m1 ) ), true );
$set( 'name', '  Pădure Înaltă  ' );
ck( 'a padded mentor name is trimmed in the title', false !== strpos( draw( $m1 ), '<h2 class="wpcpm-head__title" id="wpcpm-mentor-record-title">Pădure Înaltă</h2>' ), true );
$set( 'name', 'Pădure Înaltă' );
$set( 'profile', 'padure-two' );
ck( 'a profile that is a bare username links to it, as the profile reader reads it', false !== strpos( draw( $m1 ), '<a href="https://profiles.wordpress.org/padure-two/">' ), true );
$set( 'profile', '' );
ck( 'with no profile, nothing links to one, whatever the account\'s login is', array( '' !== $site, false === strpos( draw( $m1 ), 'profiles.wordpress.org' ), false === strpos( draw( $m1 ), 'padure_login' ) ), array( true, true, true ) );
$set( 'profile', 'https://profiles.wordpress.org/padure-example/' );
ck( 'the record put back: the same drawing as at first', array( '' !== $site, draw( $m1 ) ), array( true, $site ) );

// ------------------------------------------------------------------ the setting off
echo "--- the setting off\n";
$off = draw( $m1, 7, false );
ck( 'the muted line is drawn once, right after the head and the messages, before the item', array( substr_count( $off, $line ), 1 === preg_match( '#</header><div class="frame-messages">MESSAGES</div>' . preg_quote( $line_p, '#' ) . '<article #', $off ) ), array( 1, true ) );
ck( 'with the setting off, the same card otherwise: the record is read in both modes', array( '' !== $off, str_replace( $line_p, '', $off ) ), array( true, $core ) );
ck( 'the setting off, with three notes stored on the mentor: no form, no button, no Decide area, no Notes fold, no note drawn, no post form, no change fold', array( '' !== $site . $off, false === strpos( $off, '<form' ), false === strpos( $off, '<button' ), false === strpos( $off, 'Change the details' ), false === strpos( $off, 'admin-post' ), false === strpos( $off, 'Decide' ), false === strpos( $off, 'Notes' ), false === strpos( $off, 'Prefers evening calls.' ), false === strpos( $off, 'Imported from' ), 3 === WPCPM_Person_Notes::count_for( $m1 ) ), array( true, true, true, true, true, true, true, true, true, true ) );
ck( 'the setting on, an active mentor: three forms (the details, the decision, the note), five buttons (Save the details; Make inactive, its confirming button and its Cancel; Add the note), no <button outside them', array( 3, 5 ), array( substr_count( $site, '<form' ), substr_count( $site, '<button' ) ) );
freeze_on();
$frozen_off = draw( $m1, 7, false );
$frozen_on  = draw( $m1 );
freeze_off();
ck( 'frozen, the drawing is byte for byte the unfrozen one, off and on', array( '' !== $off, $frozen_off, $frozen_on ), array( true, $off, $site ) );
ck( 'nothing was written by any drawing: no post, no option, no user meta, no request, no mail', array( '' !== $site, recorded() ), array( true, $quiet ) );
ck( 'account 31 gets \'\' in both modes, for every key', array( draw( $m1, 31 ), draw( $m1, 31, false ), draw( $m9, 31 ), draw( $m1, 0 ), '' !== $site ), array( '', '', '', '', true ) );

// ------------------------------------------------------------------ the order of the students
echo "--- the order of the students\n";
$layout = array(
	'an active mentor, both folds open' => str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $site ),
	'an inactive mentor with no current student' => str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $inactive ),
	'a mentor not found' => draw( $m9 ),
	'the setting off, with its line' => str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $off ),
);
enrollment( 'private', enrollment_fields( 'enrSITE0000000012', WPCPM_Enrollment_States::ENROLLED, $m3, 12, array( 'start' => '2026-08-01', 'track' => 'track-z', 'institution' => 'recNONE0000000001' ) ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000010', WPCPM_Enrollment_States::ENROLLED, ' ' . $m3 . ' ', 10, array( 'start' => '2026-08-01' ) ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000013', WPCPM_Enrollment_States::REGISTERED, $m3, 13, array( 'start' => '', 'name' => '' ) ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000011', WPCPM_Enrollment_States::GRADUATED, $m3, 11, array( 'start' => '2027-01-01' ) ) );
WPCPM_People_Views::write_list();
$order = draw( $m3 );
$order_fold = fold_of( $order, 'Students' );
$order_rows = null !== $order_fold ? list_rows( $order_fold['body'] ) : array();
ck( 'the current ones first, by start newest first, equal starts by key, none last; the graduated one after them whatever its start', array_map( static function ( $row ) { return substr( $row['href'], -17 ); }, $order_rows ), array( 'enrSITE0000000010', 'enrSITE0000000012', 'enrSITE0000000013', 'enrSITE0000000011' ) );
ck( 'a mentor kept with padding on an enrollment still lists it; "3 current students" counts the current ones only; a name left empty is the key; an unknown track reads its key and an unknown school is left out; no start leaves "Started" out', array( null !== $order_fold ? $order_fold['second'] : null, array_column( $order_rows, 'name' ), array_column( $order_rows, 'facts' ) ), array( '3 current students', array( 'Student 10', 'Student 12', 'enrSITE0000000013', 'Student 11' ), array( array( 'Track A Label', 'Szkoła Źdźbło', 'Started August 1, 2026' ), array( 'track-z', 'Started August 1, 2026' ), array( 'Track A Label', 'Szkoła Źdźbło' ), array( 'Track A Label', 'Szkoła Źdźbło', 'Started January 1, 2027' ) ) ) );
ck( 'a mentor with no student reads "0 current students"', null !== fold_of( draw( $m2 ), 'Students' ) ? fold_of( draw( $m2 ), 'Students' )['second'] : null, '0 current students' );
enrollment( 'private', enrollment_fields( 'enrSITE0000000020', WPCPM_Enrollment_States::ENROLLED, $m2, 20, array( 'name' => 'ABCDEFGHIJKLMNOPQRSTUVWXY' ) ) );
WPCPM_People_Views::write_list();
ck( 'and "1 current student" for one', null !== fold_of( draw( $m2 ), 'Students' ) ? fold_of( draw( $m2 ), 'Students' )['second'] : null, '1 current student' );
$long_student_fold = fold_of( draw( $m2 ), 'Students' );
ck( 'a student name of 25 unbroken characters has the parts helper\'s word breaks in its link', null !== $long_student_fold && false !== strpos( $long_student_fold['body'], '<a href="' . esc_url( $students_url . 'enrSITE0000000020' ) . '">ABCDEFGHIJ<wbr>KLMNOPQRST<wbr>UVWXY</a>' ), true );

// ------------------------------------------------------------------ the details form
echo "--- the details form\n";

/** A request ends by a redirect or a refusal, each an exception here; the flash is taken once per request, so each starts clean. */
function new_request() {
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );

	// Needed before PHP 8.1, which is the plugin's oldest; deprecated, and of no use, from 8.1 on.
	if ( PHP_VERSION_ID < 80100 ) {
		$taken->setAccessible( true );
	}

	$taken->setValue( null, array() );
}

/** The one form of a drawing that posts to `$action`, from its opening tag to its closing one; '' when there is none. */
function form_of( $html, $action ) {
	// Form by form: one pattern over the whole card runs out of room once a form holds as many boxes as the languages do.
	foreach ( array_slice( explode( '<form ', (string) $html ), 1 ) as $form ) {
		if ( false !== strpos( $form, '</form>' ) && false !== strpos( strstr( $form, '</form>', true ), 'name="action" value="' . $action . '" />' ) ) {
			return '<form ' . strstr( $form, '</form>', true ) . '</form>';
		}
	}

	return '';
}

/** What the form posts when nothing is touched: each box's value as the browser sends it, read from the drawing. */
function drawn_post( $html, $action = 'wpcpm_mentor_details' ) {
	$post = array();
	$doc  = new DOMDocument();
	@$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );

	foreach ( $doc->getElementsByTagName( 'form' ) as $form ) {
		// The card holds three forms: only the one that posts to `$action` is read.
		$posts_to = '';

		foreach ( $form->getElementsByTagName( 'input' ) as $input ) {
			if ( 'action' === $input->getAttribute( 'name' ) ) {
				$posts_to = $input->getAttribute( 'value' );
			}
		}

		if ( $action !== $posts_to ) {
			continue;
		}

		foreach ( $form->getElementsByTagName( 'textarea' ) as $area ) {
			$post[ $area->getAttribute( 'name' ) ] = trim( $area->textContent, "\n" );
		}

		foreach ( $form->getElementsByTagName( 'input' ) as $input ) {
			$name = $input->getAttribute( 'name' );
			$type = $input->getAttribute( 'type' );

			if ( '' === $name || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $input->hasAttribute( 'checked' ) ) ) {
				continue;
			}

			if ( '[]' === substr( $name, -2 ) ) {
				$post[ substr( $name, 0, -2 ) ][] = $input->getAttribute( 'value' );
			} else {
				$post[ $name ] = $input->getAttribute( 'value' );
			}
		}

		foreach ( $form->getElementsByTagName( 'select' ) as $select ) {
			$first = null;
			$value = null;

			foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
				$first = null === $first ? $option->getAttribute( 'value' ) : $first;
				$value = $option->hasAttribute( 'selected' ) ? $option->getAttribute( 'value' ) : $value;
			}

			$post[ $select->getAttribute( 'name' ) ] = null === $value ? (string) $first : $value;
		}
	}

	return $post;
}

/** What the form posts when the person changes `$over` and nothing else: the drawn values with those replaced; a null removes the box. */
function form_post( $key, array $over = array(), $viewer = 7 ) {
	$post = drawn_post( draw( $key, $viewer ) );

	foreach ( $over as $name => $value ) {
		if ( null === $value ) {
			unset( $post[ $name ] );
		} else {
			$post[ $name ] = $value;
		}
	}

	return $post;
}

/** The details form posted as account `$viewer` would: returns how the request ended and what it left. */
function submit( array $fields, $key = null, $viewer = 7, $on_site = true, $nonce_for = null ) {
	new_request();
	$key                       = null === $key ? $GLOBALS['m1'] : $key;
	$GLOBALS['uid']            = $viewer;
	$GLOBALS['people_on_site'] = $on_site;
	$GLOBALS['redirects']      = array();
	$GLOBALS['dies']           = array();
	$_GET                      = array();
	$_POST                     = array_merge(
		array(
			'action'   => 'wpcpm_mentor_details',
			'key'      => $key,
			'_wpnonce' => 'nonce-wpcpm_mentor_details_' . ( null === $nonce_for ? trim( $key ) : $nonce_for ),
		),
		$fields
	);

	if ( null !== $nonce_for ) {
		$_POST['_wpnonce'] = 'nonce-wpcpm_mentor_details_' . $nonce_for;
	}

	$_REQUEST = $_POST;

	try {
		WPCPM_Mentor_Card::handle_details();
		$end = 'returned';
	} catch ( Exception $e ) {
		$end = $e->getMessage();
	}

	$flash = $GLOBALS['umeta'][ (int) $viewer ][ WPCPM_Flash::META ] ?? array();
	new_request();

	return array( 'end' => $end, 'redirects' => $GLOBALS['redirects'], 'dies' => $GLOBALS['dies'], 'flash' => $flash );
}

/** The outcome line, tone and sentence, the card says on its next drawing for the viewer; null when none. */
function outcome_of( $html ) {
	return 1 === preg_match( '#MESSAGES</div>(<p class="wpcpm-mentor-record__message[^"]*"[^>]*>.*?</p>)<(?:p class="wpcpm-ui-intro|article )#s', $html, $m ) ? trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) ) ) : null;
}

function stored( $post_id, $field ) {
	return get_post_meta( $post_id, WPCPM_Mentor_Records::FIELDS[ $field ], true );
}

function post_of( $key ) {
	return WPCPM_Mentor_Records::find_by_key( $key );
}

function history_of( $key ) {
	$rows = array();

	foreach ( WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ) as $row ) {
		$rows[] = $row['message'];
	}

	return $rows;
}

/** The history rows added since `$before` was read, as a list of their sentences. */
function rows_since( array $before, $key ) {
	$now = history_of( $key );

	foreach ( $before as $sentence ) {
		$at = array_search( $sentence, $now, true );

		if ( false !== $at ) {
			unset( $now[ $at ] );
		}
	}

	return array_values( $now );
}

function changed_fired() {
	return count( array_filter( $GLOBALS['actions'] ?? array(), static function ( $a ) { return 'wpcpm_mentor_rec_changed' === $a[0]; } ) );
}

function checked_names( $html, $group ) {
	preg_match_all( '#<input type="checkbox"[^>]* name="' . preg_quote( $group, '#' ) . '\[\]" value="([^"]*)"( checked)?>#', $html, $m, PREG_SET_ORDER );

	return array_map( static function ( $x ) { return array( $x[1], ! empty( $x[2] ) ); }, $m );
}

function ticked( $html, $group ) {
	return array_values( array_map( static function ( $x ) { return $x[0]; }, array_filter( checked_names( $html, $group ), static function ( $x ) { return $x[1]; } ) ) );
}

function field_html( $html, $needle ) {
	return 1 === preg_match( '#<div class="wpcpm-ui-field[^"]*">(?:(?!</div>).)*?' . $needle . '.*?</div>\s*</div>#s', $html, $m ) ? $m[0] : '';
}

// the people reader hears of the change, as in the plugin
WPCPM_People_Views::init();
WPCPM_Mentor_Card::init();

$GLOBALS['actions'] = array();
$p1                 = post_of( $m1 );
$p2                 = post_of( $m2 );
$redirect_to        = static function ( $key ) { return 'redirect:https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $key; };

/** What the world holds that a save changes: post writes, mails, requests, history rows and the record-changed actions. */
function world() {
	return array( count( $GLOBALS['writes'] ), count( $GLOBALS['mails'] ), count( $GLOBALS['fetches'] ), count( history_of( $GLOBALS['m1'] ) ), changed_fired() );
}

function rec_reads() {
	return count( array_filter( $GLOBALS['meta_reads'], static function ( $k ) { return 0 === strpos( (string) $k, '_wpcpm_mrec_' ); } ) );
}

$GLOBALS['m1'] = $m1;
ck( 'the records are found by key', array( $p1 > 0, $p2 > 0 ), array( true, true ) );
$history_before = count( history_of( $m1 ) );

// --- the setting off: no form; a hand-made post gets the read-only line and nothing is read
$off_drawing = draw( $m1, 7, false );
ck( 'with the setting off: no "Change the details", no form, no button', array( false === strpos( $off_drawing, 'Change the details' ), false === strpos( $off_drawing, '<form' ), false === strpos( $off_drawing, '<button' ) ), array( true, true, true ) );
ck( 'with the setting off, the drawing is the one without the fold, byte for byte', str_replace( $line_p, '', $off_drawing ), $core );

$was                   = world();
$GLOBALS['meta_reads'] = array();
$r                     = submit( array( 'country' => 'Poland' ), $m1, 7, false );
ck(
	'a hand-made post with the setting off: the read-only flash, no meta write, no history row, no action, and no record field read',
	array( $r['end'], world(), rec_reads(), stored( $p1, 'country' ) ),
	array( $redirect_to( $m1 ), $was, 0, 'Romania' )
);
$off_card = draw( $m1, 7, false );
ck( 'the read-only line of the flash is told on the card', outcome_of( $off_card ), 'Read only: the site does not keep the record now. Change students and mentors in Airtable.' );

// --- site mode: the drawing
$site_now = draw( $m1 );
$fold     = fold_of( $site_now, 'Change the details' );
ck( 'site mode: the fold "Change the details" follows the table, closed, and is the first fold of the card', array( null !== $fold, null !== $fold ? $fold['open'] : null, 1 === preg_match( '#</table><details class="wpcpm-ui-fold wpcpm-ui-fold--inner"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Change the details</span>#', $site_now ) ), array( true, false, true ) );
ck( 'the form posts to admin-post with the once and busy marks, the nonce keyed to the mentor, the action and the key', array( 1 === preg_match( '#<form method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Saving">#', $site_now ), false !== strpos( $site_now, '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_mentor_details_' . $m1 . '">' ), false !== strpos( $site_now, '<input type="hidden" name="action" value="wpcpm_mentor_details" />' ), false !== strpos( $site_now, '<input type="hidden" name="key" value="' . $m1 . '" />' ) ), array( true, true, true, true ) );
$drawn = drawn_post( $site_now );
ck( 'drawn for the first mentor: Romania selected, English and Română checked, Core and Polyglots checked, hours 4, sponsored ticked, sponsor spoSITE0000000001 selected, the list not ticked', array( $drawn['country'], $drawn['languages'], $drawn['expertise'], $drawn['hours'], $drawn['sponsored'] ?? null, $drawn['sponsor'], $drawn['sponsor_list'] ?? null ), array( 'Romania', array( 'English', 'Română' ), array( 'Core', 'Polyglots' ), '4', '1', 'spoSITE0000000001', null ) );
$langs = checked_names( $site_now, 'languages' );
// The site's list holds 43 languages, so 44 with the record's own name.
ck( 'the languages: the list of the site, and the name the record holds that the list lacks, last and checked; Docs is offered and not checked', array( count( $langs ), end( $langs ), ticked( $site_now, 'expertise' ), in_array( array( 'Docs', false ), checked_names( $site_now, 'expertise' ), true ) ), array( 44, array( 'Română', true ), array( 'Core', 'Polyglots' ), true ) );
ck( 'the legends and the columns of the two groups, the hours field and the two lone boxes', array( substr_count( $site_now, 'wpcpm-ui-choices--columns' ), false !== strpos( $site_now, '<legend class="wpcpm-ui-choices__legend">Languages</legend>' ), false !== strpos( $site_now, '<legend class="wpcpm-ui-choices__legend">Expertise</legend>' ), 1 === preg_match( '#<input[^>]*type="number"[^>]*id="wpcpm-mrec-hours-' . $m1 . '"[^>]*min="1"[^>]*max="40"[^>]*step="1"|<input[^>]*id="wpcpm-mrec-hours-' . $m1 . '"[^>]*type="number"[^>]*min="1"[^>]*max="40"[^>]*step="1"|<input[^>]*type="number"[^>]*max="40"[^>]*min="1"[^>]*id="wpcpm-mrec-hours-' . $m1 . '"#', $site_now ), false !== strpos( $site_now, 'Available hours per week' ), false !== strpos( $site_now, '>Sponsored</span>' ), false !== strpos( $site_now, 'List this mentor as looking for a sponsor' ) ), array( 2, true, true, true, true, true, true ) );
// --- the two long lists stand in closed folds, as the languages do on the forms (1.123.168)
ck( 'the languages and the expertise each stand in a closed fold whose line names what is ticked', array(
	substr_count( $site_now, '<details class="wpcpm-ui-ticks" data-wpcpm-ticks="None ticked">' ),
	false !== strpos( $site_now, 'data-wpcpm-ticks-words>English, Română</span>' ),
	false !== strpos( $site_now, 'data-wpcpm-ticks-words>Core, Polyglots</span>' ),
), array( 2, true, true ) );
ck( 'the ids of the fields end in the mentor\'s key', array( 'country', 'languages', 'expertise', 'hours', 'places', 'sponsored', 'sponsor', 'sponsor-list' ) === array_values( array_filter( array( 'country', 'languages', 'expertise', 'hours', 'places', 'sponsored', 'sponsor', 'sponsor-list' ), static function ( $f ) use ( $site_now, $m1 ) { return false !== strpos( $site_now, 'id="wpcpm-mrec-' . $f . '-' . $m1 ); } ) ), true );
ck( 'the country is a combo with "Not recorded" first and the find and none words', array( 1 === preg_match( '#<select[^>]*name="country"[^>]*><option value="">Not recorded</option><option value="Poland">Poland</option><option value="Romania" selected=\'selected\'>Romania</option></select>#', $site_now ), false !== strpos( $site_now, 'placeholder="Type to find a country"' ), false !== strpos( $site_now, 'data-wpcpm-none="No country has that name."' ) ), array( true, true, true ) );
ck( 'the sponsor is a combo: "No sponsor" first, then the approved sponsors A to Z, the chosen one selected', array( 1 === preg_match( '#<select[^>]*name="sponsor"[^>]*><option value="">No sponsor</option><option value="spoSITE0000000002">Druga Firma</option><option value="spoSITE0000000001" selected=\'selected\'>Firma Przykład</option></select>#', $site_now ), false !== strpos( $site_now, 'placeholder="Type to find a sponsor"' ), false !== strpos( $site_now, 'data-wpcpm-none="No sponsor has that name."' ) ), array( true, true, true ) );
$btns = array();
preg_match_all( '#<button[^>]*>.*?</button>#s', form_of( $site_now, 'wpcpm_mentor_details' ), $btns );
ck( 'one button in the details form, "Save the details", the part\'s own output with the class exactly wpcpm-btn', array( count( $btns[0] ), 1 === preg_match( '#<button type="submit" class="wpcpm-btn"[^>]*>.*Save the details.*</button>#s', $btns[0][0] ?? '' ), false !== strpos( $site_now, 'class="wpcpm-ui-actions' ) ), array( 1, true, true ) );
$second = draw( $m2 );
$d2     = drawn_post( $second );
ck( 'a country kept as a record ID is drawn as "Not recorded" and its ID is never printed', array( $d2['country'], false === strpos( $second, $country_id ), false === strpos( $second, 'recCTY' ) ), array( '', true, true ) );
ck( 'the drawing writes nothing', array( world(), rec_reads() > 0 ), array( $was, true ) );

// --- a good save
$was = world();
$r   = submit( form_post( $m1, array( 'country' => 'Poland', 'languages' => array( 'English' ) ) ), $m1 );
$changed_hist = array_values( array_diff( history_of( $m1 ), array( 'Made on the site.', '', 'Moved from Active to Inactive.' ) ) );
ck( 'a save of Poland and English alone ends at the card, with one history row and one record-changed action', array( $r['end'], count( history_of( $m1 ) ) - $was[3], changed_fired() - $was[4], count( $GLOBALS['writes'] ) - $was[0] > 0 ), array( $redirect_to( $m1 ), 1, 1, true ) );
ck( 'the history row says which fields changed, in the writer\'s words', $changed_hist, array( 'Country changed. Languages changed.' ) );
ck( 'the record holds Poland and English; the others stay', array( stored( $p1, 'country' ), stored( $p1, 'languages' ), stored( $p1, 'expertise' ), stored( $p1, 'hours' ), $GLOBALS['mails'] === array() || count( $GLOBALS['mails'] ) === $was[1], count( $GLOBALS['fetches'] ) === $was[2] ), array( 'Poland', array( 'English' ), array( 'Core', 'Polyglots' ), '4', true, true ) );
ck( 'the directory follows: a listing of the mentors says Poland for the first mentor', ( static function () use ( $m1 ) { $dir = WPCPM_People_Views::directory(); return false !== strpos( json_encode( isset( $dir[ $m1 ] ) ? $dir[ $m1 ] : $dir, JSON_UNESCAPED_UNICODE ), 'Poland' ); } )(), true );
$after = draw( $m1 );
ck( 'the card says "The details are saved." once, under the head, and draws the stored values', array( outcome_of( $after ), outcome_of( draw( $m1 ) ) ), array( 'The details are saved.', null ) );
ck( 'its tone is success', 1 === preg_match( '#<p class="wpcpm-mentor-record__message wpcpm-mentor-record__message--success is-success" role="status"#', $after ), true );

echo "\n";


$row_of_save = null;
foreach ( WPCPM_Institution_Audit::entries_for_mentor_rec( $m1, 0 ) as $row ) {
	if ( 'Country changed. Languages changed.' === $row['message'] ) {
		$row_of_save = $row;
	}
}
ck( 'the history row is the signed-in account\'s, on the ground "manager"', array( null !== $row_of_save ? $row_of_save['actor'] : null, null !== $row_of_save ? $row_of_save['ground'] : null ), array( 7, 'manager' ) );

// --- the record put back, and the drawn values saved untouched
function put_back_m1() {
	$p = $GLOBALS['p1'];
	$GLOBALS['pmeta'][ $p ][ WPCPM_Mentor_Records::FIELDS['country'] ]     = array( 'Romania' );
	$GLOBALS['pmeta'][ $p ][ WPCPM_Mentor_Records::FIELDS['languages'] ]   = array( array( 'Română', 'English' ) );
	$GLOBALS['pmeta'][ $p ][ WPCPM_Mentor_Records::FIELDS['expertise'] ]   = array( array( 'Core', 'Polyglots' ) );
	$GLOBALS['pmeta'][ $p ][ WPCPM_Mentor_Records::FIELDS['hours'] ]       = array( '4' );
	$GLOBALS['pmeta'][ $p ][ WPCPM_Mentor_Records::FIELDS['sponsorship'] ] = array( array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000001' ) );
	$GLOBALS['umeta'] = array();
	WPCPM_People_Views::write_list();
}

$GLOBALS['p1'] = $p1;
put_back_m1();

$was = world();
$r   = submit( form_post( $m1 ), $m1 );
ck( 'a save of the drawn values, untouched: the card says "already as given" and nothing is written', array( $r['end'], world(), outcome_of( draw( $m1 ) ) ), array( $redirect_to( $m1 ), $was, 'Nothing was changed: the details were already as given.' ) );
$r   = submit( form_post( $m1 ), $m1 );
$d   = draw( $m1 );
ck( 'its tone is info, and the fold stays closed', array( 1 === preg_match( '#<p class="wpcpm-mentor-record__message wpcpm-mentor-record__message--info is-info"#', $d ), fold_of( $d, 'Change the details' )['open'] ), array( true, false ) );

$was = world();
$r   = submit( form_post( $m1, array( 'languages' => array( 'Română', 'English' ) ) ), $m1 );
ck( 'the languages posted in another order, the same set: no write', array( world(), count( history_of( $m1 ) ) ), array( $was, $was[3] ) );
$was = world();
$r   = submit( form_post( $m2 ), $m2 );
ck( 'the second mentor, untouched: nothing written, and the record keeps its Countries ID', array( world(), stored( $p2, 'country' ) ), array( $was, $country_id ) );
$r   = submit( form_post( $m2, array( 'country' => 'Poland' ) ), $m2 );
ck( 'and a country picked for the second mentor replaces the ID with the name', array( stored( $p2, 'country' ), array_slice( history_of( $m2 ), 0, 0 ) ), array( 'Poland', array() ) );
$GLOBALS['pmeta'][ $p2 ][ WPCPM_Mentor_Records::FIELDS['country'] ] = array( $country_id );

// --- refusals: each with its sentence at its field, the typing kept, the fold open, nothing written
$refusals = array(
	'a country that is a record ID'     => array( array( 'country' => 'recCTY00000000002' ), 'Choose a country from the list.', 'country' ),
	'a country the list lacks'          => array( array( 'country' => 'Atlantis' ), 'Choose a country from the list.', 'country' ),
	'a language the list lacks'         => array( array( 'languages' => array( 'English', 'Klingon' ) ), 'Choose languages from the list.', 'languages' ),
	'an area the list lacks'            => array( array( 'expertise' => array( 'Core', 'Cooking' ) ), 'Choose areas from the list.', 'expertise' ),
	'hours of 0'                        => array( array( 'hours' => '0' ), 'Write a whole number of hours from 1 to 40.', 'hours' ),
	'hours of 41'                       => array( array( 'hours' => '41' ), 'Write a whole number of hours from 1 to 40.', 'hours' ),
	'hours of "abc"'                    => array( array( 'hours' => 'abc' ), 'Write a whole number of hours from 1 to 40.', 'hours' ),
	'hours of 2.5'                      => array( array( 'hours' => '2.5' ), 'Write a whole number of hours from 1 to 40.', 'hours' ),
	'-1 students'                       => array( array( 'places' => '-1' ), 'Write a whole number from 0 to 20, or leave it empty.', 'places' ),
	'21 students'                       => array( array( 'places' => '21' ), 'Write a whole number from 0 to 20, or leave it empty.', 'places' ),
	'2.5 students'                      => array( array( 'places' => '2.5' ), 'Write a whole number from 0 to 20, or leave it empty.', 'places' ),
	'"many" students'                   => array( array( 'places' => 'many' ), 'Write a whole number from 0 to 20, or leave it empty.', 'places' ),
	'a sponsor the site does not offer' => array( array( 'sponsor' => 'spoSITE0000000009' ), 'Choose a sponsor from the list.', 'sponsor' ),
	'a sponsor that is no key'          => array( array( 'sponsor' => 'Firma' ), 'Choose a sponsor from the list.', 'sponsor' ),
);
foreach ( $refusals as $what => $case ) {
	$was = world();
	$r   = submit( form_post( $m1, $case[0] ), $m1 );
	$d   = draw( $m1 );
	$f   = fold_of( $d, 'Change the details' );
	ck(
		'refused, ' . $what . ': the flash, the sentence at its field once, the fold open, nothing written',
		array( $r['end'], world(), outcome_of( $d ), substr_count( $d, $case[1] ), null !== $f ? $f['open'] : null, false !== strpos( $d, 'id="wpcpm-mrec-' . $case[2] . '-' . $m1 ) ),
		array( $redirect_to( $m1 ), $was, 'Nothing was saved. Correct what is marked below and save again.', 1, true, true )
	);
	ck( 'refused, ' . $what . ': the next drawing after that shows the stored values again, closed', array( drawn_post( draw( $m1 ) ) === drawn_post( $site_now ), fold_of( draw( $m1 ), 'Change the details' )['open'], substr_count( draw( $m1 ), $case[1] ) ), array( true, false, 0 ) );
}

$r = submit( form_post( $m1, array( 'hours' => 'abc', 'languages' => array( 'Finnish' ), 'sponsored' => null ) ), $m1 );
$d = draw( $m1 );
ck( 'a refused save keeps what was typed: hours "abc", Finnish ticked, Sponsored unticked, English not', array( false !== strpos( $d, 'value="abc"' ), ticked( $d, 'languages' ), false === strpos( $d, 'id="wpcpm-mrec-sponsored-' . $m1 . '" name="sponsored" value="1" checked' ) && ! isset( drawn_post( $d )['sponsored'] ) ), array( true, array( 'Finnish' ), true ) );
draw( $m1 );

// --- the sponsorship
function cells_of( $p ) { return get_post_meta( $p, WPCPM_Mentor_Records::FIELDS['sponsorship'], true ); }
function sponsored_in_index( $key ) { foreach ( WPCPM_People_Views::sponsorship() as $row ) { if ( ( $row['key'] ?? '' ) === $key ) { return $row; } } return null; }

put_back_m1();
$r = submit( form_post( $m1, array( 'sponsored' => null ) ), $m1 );
ck( 'Sponsored unticked stores "No"', cells_of( $p1 )['Sponsored'] ?? null, 'No' );
ck( 'the sponsorship index follows: the mentor is no longer a sponsored one', array_filter( array_map( static function ( $row ) use ( $m1 ) { return is_array( $row ) && ( $row['key'] ?? '' ) === $m1 && ! empty( $row['sponsored'] ); }, WPCPM_People_Views::sponsorship() ) ), array() );
put_back_m1();
$r = submit( form_post( $m1, array( 'sponsor' => '' ) ), $m1 );
ck( 'Sponsor "No sponsor" removes both sponsor cells', array( isset( cells_of( $p1 )['Sponsor Company Name'] ), isset( cells_of( $p1 )['Sponsor company'] ), cells_of( $p1 )['Sponsored'] ?? null ), array( false, false, 'Yes' ) );
put_back_m1();
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['sponsorship'] ] = array( array( 'Sponsored' => 'Yes', 'Sponsor company' => 'Firma Własna' ) );
$d = draw( $m1 );
ck( 'a record holding only a typed company draws it as the selected "typed" option', array( drawn_post( $d )['sponsor'], 1 === preg_match( '#<option value="typed" selected=\'selected\'>Firma Własna</option>#', $d ) ), array( 'typed', true ) );
$was = world();
$r = submit( form_post( $m1 ), $m1 );
ck( 'saving "typed" writes nothing, and says so: the details were already as given', array( world(), cells_of( $p1 ), outcome_of( draw( $m1 ) ) ), array( $was, array( 'Sponsored' => 'Yes', 'Sponsor company' => 'Firma Własna' ), 'Nothing was changed: the details were already as given.' ) );
$r = submit( form_post( $m1, array( 'sponsor' => 'spoSITE0000000002' ) ), $m1 );
ck( 'a sponsor picked writes the sponsor\'s key and removes the typed company', cells_of( $p1 ), array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000002' ) );
put_back_m1();
$r = submit( form_post( $m1, array( 'sponsor_list' => '1' ) ), $m1 );
ck( 'the box "List this mentor as looking for a sponsor" ticked writes "Yes", and unticked writes "No" only where the cell held "Yes"', array( cells_of( $p1 )['Wants to be in the looking for sponsors list'] ?? null ), array( 'Yes' ) );
$r = submit( form_post( $m1, array( 'sponsor_list' => null ) ), $m1 );
ck( 'unticked again: "No"', cells_of( $p1 )['Wants to be in the looking for sponsors list'] ?? null, 'No' );
put_back_m1();
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['sponsorship'] ] = array( array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000007' ) );
$d = draw( $m1 );
ck( 'a stored sponsor key that is not approved is kept as an option, selected', array( 1 === preg_match( '#<option value="spoSITE0000000007" selected=\'selected\'>spoSITE0000000007</option>#', $d ), drawn_post( $d )['sponsor'] ), array( true, 'spoSITE0000000007' ) );
$was = world();
$r = submit( form_post( $m1 ), $m1 );
ck( 'and saved untouched it writes nothing', world(), $was );
put_back_m1();

// what a refused save kept is let go by the next post of the form, and an outcome is for the card it names
put_back_m1();
$refused_post = form_post( $m1, array( 'hours' => 'abc' ) );
$good_post    = form_post( $m1, array( 'hours' => '6' ) );
submit( $refused_post, $m1 );
$r = submit( $good_post, $m1 );
$d = draw( $m1 );
ck( 'a save after a refusal lets go of what the refusal kept: the card says it is saved, and shows the stored values with the fold closed', array( outcome_of( $d ), stored( $p1, 'hours' ), drawn_post( $d )['hours'], fold_of( $d, 'Change the details' )['open'] ), array( 'The details are saved.', '6', '6', false ) );
put_back_m1();
submit( form_post( $m1, array( 'hours' => '7' ) ), $m1 );
ck( 'an outcome kept for one mentor is not drawn on another\'s card', array( outcome_of( draw( $m2 ) ), outcome_of( draw( $m1 ) ) ), array( null, null ) );
put_back_m1();

// --- how many students the mentor can take (1.123.183): the number the mentor says on the Mentor Report Card
$pl_say = static function ( $typed ) use ( $m1, $p1 ) {
	$rows = history_of( $m1 );
	submit( form_post( $m1, array( 'places' => $typed ) ), $m1 );
	$page = draw( $m1 );
	return array( get_post_meta( $p1, WPCPM_Mentor_Records::META_PLACES, true ), array_values( rows_since( $rows, $m1 ) ), array_column( kv_rows( $page ), 1, 0 )['Students they can take'] ?? null, drawn_post( $page )['places'], outcome_of( $page ) );
};
ck( 'an Administrator writes the number, 0 included, and empties it, and the history has the value before and after', array( $pl_say( '5' ), $pl_say( '0' ), $pl_say( '0' ), $pl_say( '' ) ), array(
	array( '5', array( 'Number of students the mentor can take changed from not said to 5.' ), '5', '5', 'The details are saved.' ),
	array( '0', array( 'Number of students the mentor can take changed from 5 to 0.' ), '0', '0', 'The details are saved.' ),
	array( '0', array(), '0', '0', 'Nothing was changed: the details were already as given.' ),
	array( '', array( 'Number of students the mentor can take changed from 0 to not said.' ), 'Not said', '', 'The details are saved.' ),
) );
$pl_say( '5' );
$old_form = form_post( $m1, array( 'hours' => '9' ) );
unset( $old_form['places'], $old_form['was_places'] );
submit( $old_form, $m1 );
ck( 'a form drawn before the site had this field leaves the mentor\'s number alone', array( get_post_meta( $p1, WPCPM_Mentor_Records::META_PLACES, true ), stored( $p1, 'hours' ) ), array( '5', '9' ) );
$pl_say( '' );
ck( 'the field takes 0 to 20 and says what 0 and an empty one mean', array( 1 === preg_match( '#<input type="number"[^>]* id="wpcpm-mrec-places-' . $m1 . '" name="places"[^>]* min="0" max="20" step="1" inputmode="numeric"#', draw( $m1 ) ), substr_count( draw( $m1 ), 'From 0 to 20; 0 means none for now. Empty counts as 3.' ) ), array( true, 1 ) );

// --- a page drawn before another Administrator's save never writes its old values back
put_back_m1();
$page = form_post( $m1 );
ck( 'the form carries each field as drawn, hidden, for the eight fields', array( 'was_country', 'was_languages', 'was_expertise', 'was_hours', 'was_places', 'was_sponsored', 'was_sponsor', 'was_sponsor_list' ) === array_values( array_filter( array( 'was_country', 'was_languages', 'was_expertise', 'was_hours', 'was_places', 'was_sponsored', 'was_sponsor', 'was_sponsor_list' ), static function ( $n ) use ( $page ) { return isset( $page[ $n ] ); } ) ), true );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['country'] ]     = array( 'Poland' );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['hours'] ]       = array( '8' );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['languages'] ]   = array( array( 'English' ) );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['sponsorship'] ] = array( array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000002' ) );
WPCPM_People_Views::write_list();
$h0     = history_of( $m1 );
$stale  = $page;
$stale['expertise'] = array( 'Core' );
$r      = submit( $stale, $m1 );
ck(
	'a stale page that changes only the expertise saves the expertise and leaves what the other Administrator set',
	array( stored( $p1, 'expertise' ), stored( $p1, 'country' ), stored( $p1, 'hours' ), stored( $p1, 'languages' ), cells_of( $p1 ), rows_since( $h0, $m1 ), outcome_of( draw( $m1 ) ) ),
	array( array( 'Core' ), 'Poland', '8', array( 'English' ), array( 'Sponsored' => 'Yes', 'Sponsor Company Name' => 'spoSITE0000000002' ), array( 'Expertise changed.' ), 'The details are saved.' )
);
put_back_m1();

// the ticks are written only when the person changed them
$page = form_post( $m1 );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['sponsorship'] ] = array( array( 'Sponsored' => 'No', 'Sponsor Company Name' => 'spoSITE0000000001' ) );
WPCPM_People_Views::write_list();
$h0    = history_of( $m1 );
$stale = $page;
$stale['expertise'] = array( 'Core' );
$r     = submit( $stale, $m1 );
ck(
	'a stale page that ticks Sponsored as drawn, saving only the expertise, leaves the Sponsored the other Administrator unticked',
	array( stored( $p1, 'expertise' ), cells_of( $p1 ), rows_since( $h0, $m1 ), outcome_of( draw( $m1 ) ) ),
	array( array( 'Core' ), array( 'Sponsored' => 'No', 'Sponsor Company Name' => 'spoSITE0000000001' ), array( 'Expertise changed.' ), 'The details are saved.' )
);
put_back_m1();

// a stored country the sanitizer would alter, left alone by somebody else
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['country'] ] = array( 'Foo  Bar' );
WPCPM_People_Views::write_list();
$page = form_post( $m1 );
$h0   = history_of( $m1 );
$r    = submit( array_merge( $page, array( 'country' => 'Poland' ) ), $m1 );
ck(
	'a stored country with two spaces that nobody else touched is saved when the person picks a country of the list',
	array( stored( $p1, 'country' ), rows_since( $h0, $m1 ), outcome_of( draw( $m1 ) ) ),
	array( 'Poland', array( 'Country changed.' ), 'The details are saved.' )
);
put_back_m1();

$page = form_post( $m1 );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['country'] ] = array( 'Poland' );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['hours'] ]   = array( '8' );
WPCPM_People_Views::write_list();
$stale              = $page;
$stale['hours']     = '6';
$stale['languages'] = array( 'English' );
$was                = world();
$r                  = submit( $stale, $m1 );
$d                  = draw( $m1 );
$kept_form          = drawn_post( $d );
ck(
	'a changed field that moved since the page was drawn is refused with its sentence, as an error, nothing written, the fold open',
	array( $r['end'], world(), outcome_of( $d ), 1 === preg_match( '#<p class="wpcpm-mentor-record__message wpcpm-mentor-record__message--error is-error"#', $d ), fold_of( $d, 'Change the details' )['open'], stored( $p1, 'hours' ), stored( $p1, 'country' ) ),
	array( $redirect_to( $m1 ), $was, 'This mentor\'s record was changed while the page was open, so nothing was saved. Here it is as it is now.', true, true, '8', 'Poland' )
);
ck(
	'after that refusal the typing holds the changed fields only: hours 6 and English alone; the country is drawn from the record',
	array( $kept_form['hours'], $kept_form['languages'], $kept_form['country'], $kept_form['was_country'], $kept_form['was_hours'] ),
	array( '6', array( 'English' ), 'Poland', 'Poland', '8' )
);
draw( $m1 );
put_back_m1();

$page = form_post( $m1 );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['country'] ] = array( 'Poland' );
WPCPM_People_Views::write_list();
$unmoved          = $page;
$unmoved['hours'] = '9';
$r                = submit( $unmoved, $m1 );
ck( 'a field that did not move is saved while an unchanged field that did is left alone', array( stored( $p1, 'hours' ), stored( $p1, 'country' ) ), array( '9', 'Poland' ) );
put_back_m1();

$no_was = form_post( $m1, array( 'hours' => '5' ) );

foreach ( array_keys( $no_was ) as $name ) {
	if ( 0 === strpos( $name, 'was_' ) ) {
		unset( $no_was[ $name ] );
	}
}

$r = submit( $no_was, $m1 );
ck( 'a post without the drawn values reads them as the stored values: a change of the hours alone saves', array( stored( $p1, 'hours' ), stored( $p1, 'country' ) ), array( '5', 'Romania' ) );
put_back_m1();

// --- stored hours that are not a whole number
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['hours'] ] = array( '10-12' );
WPCPM_People_Views::write_list();
$d    = draw( $m1 );
$page = drawn_post( $d );
ck( 'stored hours of "10-12": the table shows the text, the field and its drawn value are empty', array( false !== strpos( strip_tags( $d ), '10-12' ), $page['hours'], $page['was_hours'] ), array( true, '', '' ) );
$h0 = history_of( $m1 );
$r  = submit( array_merge( $page, array( 'expertise' => array( 'Core' ) ) ), $m1 );
ck( 'a save of another field keeps the stored "10-12"', array( stored( $p1, 'hours' ), stored( $p1, 'expertise' ), rows_since( $h0, $m1 ) ), array( '10-12', array( 'Core' ), array( 'Expertise changed.' ) ) );
put_back_m1();

// stored hours with spaces around them
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['hours'] ] = array( ' 8 ' );
WPCPM_People_Views::write_list();
$page = drawn_post( draw( $m1 ) );
ck( 'stored hours of " 8 " are drawn as "8", the field and its drawn value', array( $page['hours'], $page['was_hours'] ), array( '8', '8' ) );
$h0 = history_of( $m1 );
$r  = submit( array_merge( $page, array( 'expertise' => array( 'Core' ) ) ), $m1 );
ck( 'a save of another field keeps the stored text " 8 "', array( stored( $p1, 'hours' ), rows_since( $h0, $m1 ) ), array( ' 8 ', array( 'Expertise changed.' ) ) );
put_back_m1();

// --- a country that is not a string
$was = world();
$r   = submit( form_post( $m1, array( 'country' => array( 'Poland' ) ) ), $m1 );
$d   = draw( $m1 );
ck( 'a country posted as a list is refused with the sentence of the list, nothing written', array( $r['end'], world(), stored( $p1, 'country' ), outcome_of( $d ), substr_count( $d, 'Choose a country from the list.' ) ), array( $redirect_to( $m1 ), $was, 'Romania', 'Nothing was saved. Correct what is marked below and save again.', 1 ) );
draw( $m1 );
put_back_m1();

// --- what a refused save keeps is bounded
$names = array();

for ( $n = 1; $n <= 80; $n++ ) {
	$names[] = 'Invented language ' . $n;
}

$channel = WPCPM_Flash::KEPT_CHANNEL . 'mentor-details:' . $m1;
$r       = submit( form_post( $m1, array( 'languages' => $names ) ), $m1 );
$is_kept = isset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ][ $channel ] );
ck( 'a list longer than the list offered is refused and nothing of it is kept', array( outcome_of( draw( $m1 ) ), $is_kept ), array( 'Nothing was saved. Correct what is marked below and save again.', false ) );
$GLOBALS['umeta'] = array();
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['languages'] ] = array( array( 'English', 'Klingon', 'Quenya' ) );
WPCPM_People_Views::write_list();
$r = submit( form_post( $m1, array( 'languages' => array_merge( WPCPM_Mentor_Application_Form::languages(), array( 'Klingon', 'Quenya' ) ), 'hours' => 'abc' ) ), $m1 );
ck( 'every language of the site and the record\'s own two extras, refused for another field, are kept', isset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ][ $channel ] ), true );
put_back_m1();
$GLOBALS['umeta'] = array();
$r = submit( form_post( $m1, array( 'languages' => array( 'English', 'Klingon' ) ) ), $m1 );
ck( 'a short list that is refused is still kept', isset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ][ $channel ] ), true );
draw( $m1 );
freeze_on();
$r = submit( form_post( $m1, array( 'languages' => $names ) ), $m1 );
ck( 'frozen: a list longer than the list offered is not kept either', isset( $GLOBALS['umeta'][7][ WPCPM_Flash::META ][ $channel ] ), false );
$long_key = 'mntSITE0000000001' . str_repeat( 'x', 60 );
$r        = submit( form_post( $m1, array( 'hours' => '7', 'key' => $long_key ) ), $long_key, 7, true, $long_key );
$meta     = $GLOBALS['umeta'][7][ WPCPM_Flash::META ] ?? array();
ck( 'a key of more than 64 characters keeps nothing under its name', array_values( array_filter( array_keys( $meta ), static function ( $c ) { return false !== strpos( (string) $c, 'xxxxxxxx' ) && 0 === strpos( (string) $c, WPCPM_Flash::KEPT_CHANNEL ); } ) ), array() );
freeze_off();
draw( $m1 );
put_back_m1();

// --- a language the record has in another spelling than the list
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['languages'] ] = array( array( 'English', 'FAROESE', 'ICELANDIC' ) );
$old = form_post( $m1, array( 'hours' => '6' ) );
WPCPM_Spoken_Languages::add( 'ICELANDIC' );
$d  = draw( $m1 );
$h0 = history_of( $m1 );
ck( 'added to the list, the record keeps its own spelling, and its form ticks the one on the list, once', array( stored( $p1, 'languages' ), ticked( $d, 'languages' ), in_array( 'ICELANDIC', array_column( checked_names( $d, 'languages' ), 0 ), true ) ), array( array( 'English', 'FAROESE', 'ICELANDIC' ), array( 'English', 'Icelandic', 'FAROESE' ), false ) );
$r = submit( form_post( $m1, array( 'hours' => '5' ) ), $m1 );
ck( 'a save of the details writes it as the list has it, the one that is not on the list as it was typed, and says so in the history', array( stored( $p1, 'languages' ), stored( $p1, 'hours' ), rows_since( $h0, $m1 ), outcome_of( draw( $m1 ) ) ), array( array( 'English', 'Icelandic', 'FAROESE' ), '5', array( 'Languages changed. Available hours per week changed.' ), 'The details are saved.' ) );
$was = world();
submit( form_post( $m1 ), $m1 );
ck( 'and the next save of the same writes nothing', world(), $was );
put_back_m1();
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['languages'] ] = array( array( 'English', 'FAROESE', 'ICELANDIC' ) );
submit( $old, $m1 );
ck( 'a form that was open before the language was on the list saves it the same way', array( stored( $p1, 'languages' ), stored( $p1, 'hours' ) ), array( array( 'English', 'Icelandic', 'FAROESE' ), '6' ) );
WPCPM_Spoken_Languages::remove( 'Icelandic' );
draw( $m1 );
put_back_m1();

// --- what a post cannot change
$h0 = history_of( $m1 );
$r = submit( form_post( $m1, array( 'country' => 'Poland', 'state' => 'inactive', 'name' => 'Źdźbło Łąkowe', 'email' => 'x@example.org', 'profile' => 'https://x.example/' ) ), $m1 );
ck( 'a posted state, name, email and profile beside a country change are never read: only the country changed', array( stored( $p1, 'country' ), stored( $p1, 'state' ), stored( $p1, 'name' ), stored( $p1, 'email' ), stored( $p1, 'profile' ), rows_since( $h0, $m1 ) ), array( 'Poland', 'active', 'Pădure Înaltă', 'padure@example.org', 'https://profiles.wordpress.org/padure-example/', array( 'Country changed.' ) ) );
put_back_m1();

// --- who may post, with which nonce and key
$r   = submit( form_post( $m1, array( 'country' => 'Poland' ) ), ' ' . $m1 . ' ' );
ck( 'a key posted with spaces is trimmed, and the nonce of the trimmed key is taken', array( $r['end'], stored( $p1, 'country' ) ), array( $redirect_to( $m1 ), 'Poland' ) );
put_back_m1();
$post_for_nonce = form_post( $m1, array( 'country' => 'Poland' ) );
$was = world();
$GLOBALS['meta_reads'] = array();
$r   = submit( $post_for_nonce, $m1, 7, true, 'mntSITE0000000009' );
ck( 'a bad nonce is a wp_die with nothing read and nothing written', array( $r['end'], world(), rec_reads() ), array( 'wp_die:nonce', $was, 0 ) );
$was = world();
$r = submit( $post_for_nonce, $m1, 31 );
ck( 'an account that does not manage the program gets a 403 with the queue\'s sentence, and nothing is written', array( $r['end'], $r['dies'], world() ), array( 'wp_die:403', array( array( 'You do not have permission to manage the program.', 403 ) ), $was ) );

// --- the lock, and the record's own refusals
$token = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 60 );
$was   = world();
$r     = submit( form_post( $m1, array( 'country' => 'Poland' ) ), $m1 );
$d     = draw( $m1 );
ck( 'the lock held: its sentence, the typing kept, the fold open, no write', array( $r['end'], world(), outcome_of( $d ), fold_of( $d, 'Change the details' )['open'] ), array( $redirect_to( $m1 ), $was, 'Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.', true ) );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $token );
ck( 'what was typed is the typed country: after the lock let go the save goes through', array( submit( form_post( $m1, array( 'country' => 'Poland' ) ), $m1 )['end'], stored( $p1, 'country' ) ), array( $redirect_to( $m1 ), 'Poland' ) );
put_back_m1();
draw( $m1 );

// a write the database lets half through: the first write holds, the second and the put-back are refused
$GLOBALS['meta_fail_after'] = 1;
$GLOBALS['meta_calls']      = 0;
$r = submit( form_post( $m1, array( 'country' => 'Poland', 'hours' => '9' ) ), $m1 );
unset( $GLOBALS['meta_fail_after'] );
ck( 'some fields written and the rest not: the partial sentence, the typing kept', outcome_of( draw( $m1 ) ), 'Some details were saved and the rest were not; read the card again before you change more.' );
put_back_m1();
$GLOBALS['meta_fail_after'] = 0;
$GLOBALS['meta_calls']      = 0;
$r = submit( form_post( $m1, array( 'hours' => '9' ) ), $m1 );
unset( $GLOBALS['meta_fail_after'] );
ck( 'a write refused and put back: the record\'s refusal, not its words', outcome_of( draw( $m1 ) ), 'Nothing was changed: the record refused the change.' );
put_back_m1();
draw( $m1 );

// --- the freeze
freeze_on();
$was    = world();
$before = WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR );
$r      = submit( form_post( $m1, array( 'country' => 'Poland', 'hours' => '12' ) ), $m1 );
$d1     = draw( $m1 );
$d2     = draw( $m1 );
$kept   = $GLOBALS['umeta'][7][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'mentor-details:' . $m1 ] ?? array();
ck( 'frozen with the setting on: the freeze\'s sentence, no write, the typing kept for the freeze', array( $r['end'], world(), outcome_of( $d1 ), kept_for_freeze( $kept, $before ) ), array( $redirect_to( $m1 ), $was, WPCPM_People_Freeze::sentence(), true ) );
ck( 'drawn twice while frozen, the typing shows each time', array( 'Poland' === drawn_post( $d1 )['country'] ?? null || false !== strpos( $d1, 'value="12"' ), false !== strpos( $d1, 'value="12"' ), false !== strpos( $d2, 'value="12"' ), null !== outcome_of( $d1 ), null === outcome_of( $d2 ) ), array( true, true, true, true, true ) );
freeze_off();
$d3 = draw( $m1 );
$d4 = draw( $m1 );
ck( 'after the freeze is lifted the typing shows once, and the next drawing shows the stored values', array( false !== strpos( $d3, 'value="12"' ), false === strpos( $d4, 'value="12"' ), drawn_post( $d4 ) === drawn_post( $site_now ) ), array( true, true, true ) );
put_back_m1();

// --- a record held by no account, an erased one, and one that is not there
$m6 = 'mntSITE0000000006';
$m7 = 'mntSITE0000000007';
mentor( 'private', 99, mentor_fields( $m6, 'Sierota', 'active', 'sierota@example.org', array( 'country' => 'Poland' ) ) );
mentor( 'private', 0, mentor_fields( $m7, 'Erased', 'inactive', '', array() ) );
WPCPM_People_Views::write_list();
$d6 = draw( $m6 );
ck( 'a record whose account was deleted: "Held by no account" first among the facts, the card and the fold drawn', array( 1 === preg_match( '#<p class="wpcpm-ui-item__facts"><span class="wpcpm-status wpcpm-status--green">Active</span><span class="wpcpm-ui-item__run"><span class="wpcpm-ui-item__fact">Held by no account</span><span class="wpcpm-ui-item__fact">Poland</span>#', $d6 ), null !== fold_of( $d6, 'Change the details' ), false === strpos( draw( $m1 ), 'Held by no account' ) ), array( true, true, true ) );
$d7 = draw( $m7 );
ck( 'an erased record: the muted line, and no fold, no form', array( 1 === substr_count( html_entity_decode( $d7, ENT_QUOTES, 'UTF-8' ), '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">This mentor\'s record was erased at their request, so it is not changed here.</p>' ), false === strpos( $d7, 'Change the details' ), false === strpos( $d7, '<form' ) ), array( true, true, true ) );
$was = world();
$r   = submit( array( 'country' => 'Poland' ), $m7 );
ck( 'an erased record\'s post is refused with its sentence, nothing written', array( $r['end'], world(), outcome_of( draw( $m7 ) ) ), array( $redirect_to( $m7 ), $was, 'Nothing was changed: this mentor\'s record was erased at their request.' ) );
$r = submit( array( 'country' => 'Poland' ), 'mntSITE0000000009' );
ck( 'a key no record holds: the not-found sentence on the flash, nothing written', array( $r['end'], world(), $GLOBALS['umeta'][7][ WPCPM_Flash::META ]['mentor-card']['text'] ?? ( $r['flash']['mentor-card']['text'] ?? null ) ), array( $redirect_to( 'mntSITE0000000009' ), $was, 'Nothing was changed: this mentor is not on the site\'s record any more.' ) );
$r = submit( array( 'country' => 'Poland' ), $m4 );
ck( 'a removed record is not found either', array( $r['end'], world() ), array( $redirect_to( $m4 ), $was ) );
$r = submit( array( 'country' => 'Poland' ), 'nonsense' );
ck( 'a string that is no key goes back to the view, nothing written', array( $r['end'], world() ), array( 'redirect:https://example.org/administrator-dashboard/?wpcpm_view=mentors', $was ) );

// ------------------------------------------------------------------ the decisions and the notes
echo "--- the decisions and the notes\n";

/** A post to the state or the note handler as account `$viewer` would make it: how the request ended and what it left. */
function post_as( $handler, $action, array $fields, $key, $viewer = 7, $on_site = true, $nonce_for = null ) {
	new_request();
	$GLOBALS['uid']            = $viewer;
	$GLOBALS['people_on_site'] = $on_site;
	$GLOBALS['redirects']      = array();
	$GLOBALS['dies']           = array();
	$_GET                      = array();
	$_POST                     = array_merge(
		array(
			'action'   => $action,
			'key'      => $key,
			'_wpnonce' => 'nonce-' . $action . '_' . ( null === $nonce_for ? trim( $key ) : $nonce_for ),
		),
		$fields
	);
	$_REQUEST                  = $_POST;

	try {
		$end = method_exists( 'WPCPM_Mentor_Card', $handler ) ? 'returned' : 'no handler ' . $handler;

		if ( 'returned' === $end ) {
			call_user_func( array( 'WPCPM_Mentor_Card', $handler ) );
		}
	} catch ( Exception $e ) {
		$end = $e->getMessage();
	}

	$flash = $GLOBALS['umeta'][ (int) $viewer ][ WPCPM_Flash::META ] ?? array();
	new_request();

	return array( 'end' => $end, 'redirects' => $GLOBALS['redirects'], 'dies' => $GLOBALS['dies'], 'flash' => $flash );
}

/** Make a mentor inactive or active as the form posts it; a null note posts none. */
function submit_state( $key, $to, $note = null, $viewer = 7, $on_site = true, $nonce_for = null ) {
	return post_as( 'handle_state', 'wpcpm_mentor_state', null === $note ? array( 'to' => $to ) : array( 'to' => $to, 'note' => $note ), $key, $viewer, $on_site, $nonce_for );
}

/** Add a note as the form posts it. */
function submit_note( $key, $note, $viewer = 7, $on_site = true, $nonce_for = null ) {
	return post_as( 'handle_note', 'wpcpm_mentor_note_add', array( 'note' => $note ), $key, $viewer, $on_site, $nonce_for );
}

/** The buttons of a drawing: each its class and its words. */
function buttons_of( $html ) {
	preg_match_all( '#<button type="(?:submit|button)" class="([^"]*)"[^>]*>(.*?)</button>#s', $html, $found, PREG_SET_ORDER );

	return array_map( static function ( $b ) { return array( $b[1], trim( html_entity_decode( strip_tags( $b[2] ), ENT_QUOTES, 'UTF-8' ) ) ); }, $found );
}

/** The rows of the Notes fold: who, the moment's attribute and words, and the note. */
function note_rows( $html ) {
	$fold = fold_of( $html, 'Notes' );
	$rows = array();

	if ( null === $fold ) {
		return $rows;
	}

	preg_match_all( '#<li class="wpcpm-ui-list__row[^"]*">(.*?)</li>#s', $fold['body'], $lis );

	foreach ( $lis[1] as $li ) {
		preg_match( '#<span class="wpcpm-ui-list__name">(.*?)</span>#s', $li, $name );
		preg_match( '#<time datetime="([^"]*)">(.*?)</time>#s', $li, $time );
		preg_match( '#<p class="wpcpm-ui-note">(.*?)</p>#s', $li, $text );
		$rows[] = array(
			'name' => html_entity_decode( strip_tags( $name[1] ?? '' ), ENT_QUOTES, 'UTF-8' ),
			'at'   => $time[1] ?? '',
			'when' => html_entity_decode( strip_tags( $time[2] ?? '' ), ENT_QUOTES, 'UTF-8' ),
			'text' => html_entity_decode( $text[1] ?? '', ENT_QUOTES, 'UTF-8' ),
		);
	}

	return $rows;
}

/** What a refused press kept for a form, as the flash holds it, for account 7; null when nothing. */
function kept_entry( $form ) {
	return $GLOBALS['umeta'][7][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . $form ] ?? null;
}

/** The history rows of a mentor written since `$ids` were read. */
function rows_after( $key, array $ids ) {
	return array_values( array_filter( WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ), static function ( $row ) use ( $ids ) { return ! in_array( $row['id'], $ids, true ); } ) );
}

function history_ids( $key ) {
	return array_column( WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ), 'id' );
}

function notes_stored() {
	return count( array_filter( $GLOBALS['posts'], static function ( $post ) { return WPCPM_Person_Notes::POST_TYPE === $post->post_type; } ) );
}

function told_written() {
	return array_values( array_filter( array_map( static function ( $w ) { return $w[0]; }, $GLOBALS['opt_writes'] ), static function ( $name ) { return in_array( $name, array( 'wpcpm_mentees_owed', WPCPM_Mentor_Assigned::OPT_TOLD ), true ) || 0 === strpos( (string) $name, WPCPM_Mentor_Assigned::OWED_PREFIX ); } ) );
}

$moment_of = static function ( $date ) {
	return gmdate( 'F j, Y g:i a', strtotime( $date . ' UTC' ) );
};
$max_note  = str_repeat( 'a', 5001 );
$sentence_long = 'A note is at most 5,000 characters.';
$read_only = 'Read only: the site does not keep the record now. Change students and mentors in Airtable.';
$erased_line = 'Nothing was changed: this mentor\'s record was erased at their request.';
$not_found   = 'Nothing was changed: this mentor is not on the site\'s record any more.';
$lock_line   = 'Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.';
$refused_line = 'Nothing was changed: the record refused the change.';
$p3          = post_of( $m3 );
$enr_posts   = array( WPCPM_Enrollments::find_by_key( 'enrSITE0000000001' ), WPCPM_Enrollments::find_by_key( 'enrSITE0000000002' ) );
$enr_mentors = static function () use ( $enr_posts ) {
	return array_map( static function ( $post ) { return get_post_meta( $post, WPCPM_Enrollments::FIELDS['mentor'], true ); }, $enr_posts );
};
$state_of    = static function ( $key ) {
	return stored( post_of( $key ), 'state' );
};
$wide_world  = static function () {
	return array( world(), notes_stored(), told_written(), count( $GLOBALS['opt_writes'] ) );
};

put_back_m1();
freeze_off();
WPCPM_People_Accounts::init();
WPCPM_Mentor_Assigned::init();
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['mails']          = array();
$GLOBALS['opt_writes']     = array();

// --- what is drawn, with the setting off
$off_all = draw( $m1, 7, false );
ck( 'with the setting off and three notes stored: no "Decide", no "Notes", no note, no form (the drawing is the same as before)', array( 3 === WPCPM_Person_Notes::count_for( $m1 ), false === strpos( $off_all, 'Decide' ), false === strpos( $off_all, 'Notes' ), false === strpos( $off_all, 'Imported from' ), false === strpos( $off_all, '<form' ), str_replace( $line_p, '', $off_all ) === without_change( draw( $m1 ) ) ), array( true, true, true, true, true, true ) );
$off_inactive = draw( $m3, 7, false );
ck( 'and for the inactive mentor too: no Make active', array( false === strpos( $off_inactive, 'Make active' ), false === strpos( $off_inactive, '<form' ) ), array( true, true ) );

// --- what is drawn, site mode, the active mentor
$a  = draw( $m1 );
$ad = (string) decide_of( $a );
ck( 'the active mentor: one Decide area, its id by the key, an h3, after the details fold and before the folds', array( 1 === substr_count( $a, '<div class="wpcpm-ui-decide"' ), 1 === substr_count( $a, 'id="wpcpm-decide-mrec-' . $m1 . '"' ), 1 === preg_match( '#<h3[^>]*>Decide</h3>#', $ad ), strpos( $a, 'Change the details' ) < strpos( $a, 'wpcpm-decide-mrec-' ), strpos( $a, 'wpcpm-decide-mrec-' ) < strpos( $a, '<ul class="wpcpm-ui-folds"' ) ), array( true, true, true, true, true ) );
ck( 'one danger opener "Make inactive", its confirming button "Make the mentor inactive", the Cancel, and no primary button', array( buttons_of( $ad ), substr_count( $ad, 'class="wpcpm-btn"' ) ), array( array( array( 'wpcpm-btn wpcpm-btn--danger', 'Make inactive' ), array( 'wpcpm-btn wpcpm-btn--danger', 'Make the mentor inactive' ), array( 'wpcpm-btn wpcpm-btn--quiet', 'Cancel' ) ), 0 ) );
ck( 'over them, before anything is pressed: that Make inactive asks first, and what becomes of the students', array( false !== strpos( $ad, 'Decide</h3><p class="wpcpm-ui-intro">Make inactive asks you to confirm first. The mentor&#039;s current students keep them as their mentor until you change it on each enrollment.</p><div class="wpcpm-ui-actions">' ), substr_count( $a, 'Make inactive asks you to confirm first.' ) ), array( true, 1 ) );
$box = 1 === preg_match( '#<textarea[^>]*>#', $ad, $tag ) ? $tag[0] : '';
ck(
	'its panel: the box "Note", Optional, id and name, at most 5,000 characters, and the hint letter for letter',
	array( 1 === substr_count( $ad, '<textarea' ), false !== strpos( $box, 'id="wpcpm-mrec-state-note-' . $m1 . '"' ), false !== strpos( $box, 'name="note"' ), false !== strpos( $box, 'maxlength="5000"' ), 1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-mrec-state-note-' . $m1 . '">Note <span class="wpcpm-ui-field__need">Optional</span></label>#', $ad ), 1 === preg_match( '#<p class="wpcpm-ui-field__hint" id="wpcpm-mrec-state-note-' . $m1 . '-hint">Their current students keep them as their mentor until you change it on each enrollment\. The mentor keeps their account\. Nobody is emailed\.</p>#', $ad ), false === strpos( $ad, 'data-wpcpm-open' ) ),
	array( true, true, true, true, true, true, true )
);
$state_form = form_of( $ad, 'wpcpm_mentor_state' );
ck(
	'its form posts to admin-post, once, with the nonce keyed to the mentor and the hidden action, key and direction',
	array( 1 === preg_match( '#^<form method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once>#', $state_form ), false !== strpos( $state_form, '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_mentor_state_' . $m1 . '">' ), false !== strpos( $state_form, '<input type="hidden" name="action" value="wpcpm_mentor_state" />' ), false !== strpos( $state_form, '<input type="hidden" name="key" value="' . $m1 . '" />' ), false !== strpos( $state_form, '<input type="hidden" name="to" value="inactive" />' ) ),
	array( true, true, true, true, true )
);
ck( 'no question on the active mentor\'s button: the panel is the confirmation', 0, substr_count( $ad, 'data-wpcpm-confirm' ) );

// --- the invitation and when they were last seen (1.123.141)
$holder                  = (int) WPCPM_People::mentor( $m1, WPCPM_People::SOURCE_RECORD )['user_id'];
$cell_of                 = static function ( $html, $label ) { return array_column( kv_rows( $html ), 1, 0 )[ $label ] ?? null; };
$GLOBALS['invite_asked'] = array();
$GLOBALS['invite_form']  = array( 'key' => 'invite', 'label' => 'Send invite', 'kind' => 'secondary', 'confirm' => 'Send it?', 'form_attrs' => array( 'method' => 'post' ), 'hidden' => static function () { echo '<i>posts</i>'; } );
$GLOBALS['invite_said']  = '<!--invited-->';
$with                    = draw( $m1 );
$GLOBALS['invite_said']  = '';
ck( 'the row Invitation sent and the button are asked for the mentor\'s account and state, and the press comes back to this page', $GLOBALS['invite_asked'], array( array( $holder, 'active' ), array( $holder, 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $m1, 'active' ) ) );
ck( 'its words are the invitation\'s own markup, and what the last press did is said once', array( false !== strpos( $with, '<b>Never</b>' ), substr_count( $with, '<!--invited-->' ) ), array( true, 1 ) );
ck( 'its button stands in Decide with the other one, before the red one', array_column( buttons_of( (string) decide_of( $with ) ), 1 ), array( 'Send invite', 'Make inactive', 'Make the mentor inactive', 'Cancel' ) );
$GLOBALS['invite_form'] = array();
$GLOBALS['invite_line'] = 'An Administrator, who needs no invitation';
ck( 'a mentor who is not invited: the row says why, and there is no button', array( $cell_of( draw( $m1 ), 'Invitation sent' ), array_column( buttons_of( (string) decide_of( draw( $m1 ) ) ), 1 ) ), array( 'An Administrator, who needs no invitation', array( 'Make inactive', 'Make the mentor inactive', 'Cancel' ) ) );
$GLOBALS['umeta'][ $holder ][ WPCPM_Sign_Ins::META_VISIT ] = 1798423200;
ck( 'Last seen: the day of the last visit or sign-in, whichever is later', $cell_of( draw( $m1 ), 'Last seen' ), WPCPM_Dates::day( 1798423200 ) );
unset( $GLOBALS['umeta'][ $holder ][ WPCPM_Sign_Ins::META_VISIT ] );
ck( 'while the site does not keep the record, the page has neither the row Invitation sent nor its button', array( $cell_of( draw( $m1, 7, false ), 'Invitation sent' ), null === decide_of( draw( $m1, 7, false ) ) ), array( null, true ) );
$GLOBALS['invite_line'] = '<b>Never</b>';

// --- the inactive mentor
$i  = draw( $m3 );
$id = (string) decide_of( $i );
ck( 'the inactive mentor: one primary "Make active" and nothing else, no panel, no box, no other decision', array( 1 === substr_count( $i, '<div class="wpcpm-ui-decide"' ), buttons_of( $id ), false === strpos( $id, 'wpcpm-ui-panel' ), false === strpos( $id, '<textarea' ), false === strpos( $id, 'Make inactive' ) ), array( true, array( array( 'wpcpm-btn', 'Make active' ) ), true, true, true ) );
ck( 'it carries the question letter for letter, and posts to admin-post, once, with the nonce keyed to the mentor and the direction active', array( 1 === preg_match( '#<button type="submit" class="wpcpm-btn" data-wpcpm-confirm="Make this mentor active again\? Nobody is emailed\.">Make active</button>#', $id ), 1 === preg_match( '#^<div class="wpcpm-ui-decide" id="wpcpm-decide-mrec-' . $m3 . '">#', $id ), false !== strpos( form_of( $id, 'wpcpm_mentor_state' ), 'data-wpcpm-once' ), false !== strpos( $id, 'value="nonce-wpcpm_mentor_state_' . $m3 . '"' ), false !== strpos( $id, '<input type="hidden" name="to" value="active" />' ), false !== strpos( $id, '<input type="hidden" name="key" value="' . $m3 . '" />' ) ), array( true, true, true, true, true, true ) );

ck( 'the inactive mentor: that Make active emails nobody stands over it', false !== strpos( $id, 'Decide</h3><p class="wpcpm-ui-intro">Make active emails nobody.</p><div class="wpcpm-ui-actions">' ), true );

// --- the Notes fold
$nf = fold_of( $a, 'Notes' );
ck( 'the Notes fold sits between Students and History, closed, "3 notes"', array( strpos( $a, '>Students</span>' ) < strpos( $a, '>Notes</span>' ), strpos( $a, '>Notes</span>' ) < strpos( $a, '>History</span>' ), null !== $nf ? $nf['open'] : null, null !== $nf ? $nf['second'] : null ), array( true, true, false, '3 notes' ) );
ck(
	'the three notes newest first: who, when and the words; the imported one says it was brought over from the old records',
	note_rows( $a ),
	array(
		array( 'name' => 'Alicja Przykładowa', 'at' => gmdate( 'c', strtotime( '2026-11-10 12:30:00 UTC' ) ), 'when' => $moment_of( '2026-11-10 12:30:00' ), 'text' => 'Spoke with them about the group sessions.' ),
		array( 'name' => 'Alicja Przykładowa', 'at' => gmdate( 'c', strtotime( '2026-11-03 10:00:00 UTC' ) ), 'when' => $moment_of( '2026-11-03 10:00:00' ), 'text' => 'Prefers evening calls.' ),
		array( 'name' => 'Brought over from the old records', 'at' => gmdate( 'c', strtotime( '2026-10-20 08:00:00 UTC' ) ), 'when' => $moment_of( '2026-10-20 08:00:00' ), 'text' => 'Asked about a sponsor.' ),
	)
);
ck( 'the notes are a list with the facts under, the moment whole', array( null !== $nf && 0 === strpos( $nf['body'], '<ul class="wpcpm-ui-list wpcpm-ui-list--under">' ), null !== $nf && 3 === substr_count( $nf['body'], '<span class="wpcpm-ui-whole">' ) ), array( true, true ) );
$note_form = form_of( $a, 'wpcpm_mentor_note_add' );
$note_box  = 1 === preg_match( '#<textarea[^>]*>#', $note_form, $tag ) ? $tag[0] : '';
ck(
	'the note form: once, busy "Adding", the nonce keyed to the mentor, the hidden action and key; the box "Add a note", four rows, at most 5,000 characters; the hint; one secondary button "Add the note"',
	array(
		1 === preg_match( '#^<form method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Adding">#', $note_form ),
		false !== strpos( $note_form, '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_mentor_note_add_' . $m1 . '">' ),
		false !== strpos( $note_form, '<input type="hidden" name="action" value="wpcpm_mentor_note_add" />' ),
		false !== strpos( $note_form, '<input type="hidden" name="key" value="' . $m1 . '" />' ),
		false !== strpos( $note_box, 'id="wpcpm-mrec-note-' . $m1 . '"' ) && false !== strpos( $note_box, 'name="note"' ) && false !== strpos( $note_box, 'rows="4"' ) && false !== strpos( $note_box, 'maxlength="5000"' ),
		1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-mrec-note-' . $m1 . '">Add a note</label>#', $note_form ),
		1 === preg_match( '#<p class="wpcpm-ui-field__hint" id="wpcpm-mrec-note-' . $m1 . '-hint">Seen by Administrators only\.</p>#', $note_form ),
		buttons_of( $note_form ),
	),
	array( true, true, true, true, true, true, true, array( array( 'wpcpm-btn wpcpm-btn--secondary', 'Add the note' ) ) )
);
$none = fold_of( draw( $m2 ), 'Notes' );
ck( 'a mentor with none: "0 notes", "No notes yet.", and the form still there', array( null !== $none ? $none['second'] : null, null !== $none && 0 === strpos( $none['body'], '<p class="wpcpm-ui-list__empty">No notes yet.</p>' ), null !== $none && false !== strpos( $none['body'], 'value="wpcpm_mentor_note_add"' ) ), array( '0 notes', true, true ) );
WPCPM_Person_Notes::add( $m2, 'A single invented note.', 7, array( 'date' => '2026-11-02 09:00:00' ) );
$one = fold_of( draw( $m2 ), 'Notes' );
ck( 'and one note reads "1 note"', null !== $one ? $one['second'] : null, '1 note' );
$GLOBALS['posts'] = array_filter( $GLOBALS['posts'], static function ( $post ) use ( $m2 ) { return WPCPM_Person_Notes::POST_TYPE !== $post->post_type || $m2 !== ( $GLOBALS['pmeta'][ $post->ID ][ WPCPM_Person_Notes::META_FOR ][0] ?? '' ); } );

// --- an erased record: no decision, its notes, no form
WPCPM_Person_Notes::add( $m7, 'Written before the erasure.', 7, array( 'date' => '2026-11-04 09:00:00' ) );
$e  = draw( $m7 );
$en = fold_of( $e, 'Notes' );
ck( 'an erased record: no Decide area, no form, the Notes fold with its note and no box', array( null === decide_of( $e ), false === strpos( $e, '<form' ), false === strpos( $e, 'Make active' ), null !== $en ? $en['second'] : null, array_column( note_rows( $e ), 'text' ), null !== $en && false === strpos( $en['body'], '<textarea' ) ), array( true, true, true, '1 note', array( 'Written before the erasure.' ), true ) );
$was = $wide_world();
$r1  = submit_state( $m7, 'active' );
$o1  = outcome_of( draw( $m7 ) );
$r2  = submit_note( $m7, 'A note for nobody' );
$o2  = outcome_of( draw( $m7 ) );
ck( 'posts to both handlers for the erased record are refused with the erased sentence, nothing written', array( $r1['end'], $o1, $r2['end'], $o2, $wide_world() ), array( $redirect_to( $m7 ), $erased_line, $redirect_to( $m7 ), $erased_line, $was ) );

// --- the setting off: hand-made posts
$was   = $wide_world();
$roles = $GLOBALS['user_roles'];
$GLOBALS['meta_reads'] = array();
$r1    = submit_state( $m1, 'inactive', 'Na urlop', 7, false );
$reads = rec_reads();
$o1    = outcome_of( draw( $m1, 7, false ) );
$GLOBALS['meta_reads'] = array();
$r2    = submit_note( $m1, 'A hand-made note', 7, false );
$reads += rec_reads();
$o2    = outcome_of( draw( $m1, 7, false ) );
ck( 'the setting off: a hand-made post to each handler gets the read-only line, and nothing is written, no row, no note, no role touched, no record field read', array( $r1['end'], $o1, $r2['end'], $o2, $wide_world(), $state_of( $m1 ), $GLOBALS['user_roles'], $reads ), array( $redirect_to( $m1 ), $read_only, $redirect_to( $m1 ), $read_only, $was, 'active', $roles, 0 ) );
freeze_on();
$r1 = submit_state( $m1, 'inactive', 'Na urlop', 7, false );
$o1 = outcome_of( draw( $m1, 7, false ) );
$r2 = submit_note( $m1, 'A hand-made note', 7, false );
$o2 = outcome_of( draw( $m1, 7, false ) );
freeze_off();
ck( 'the setting off and the record frozen: the read-only line still, the mode is asked before the freeze', array( $o1, $o2, $wide_world(), null === kept_entry( 'mentor-state:' . $m1 ), null === kept_entry( 'mentor-note:' . $m1 ) ), array( $read_only, $read_only, $was, true, true ) );

// --- the nonce and the capability
$was = $wide_world();
$r1  = submit_state( $m1, 'inactive', 'x', 7, true, $m2 );
$r2  = submit_note( $m1, 'x', 7, true, $m2 );
$r3  = submit_state( $m1, 'inactive', 'x', 31 );
$r4  = submit_note( $m1, 'x', 31 );
ck( 'a bad nonce is a wp_die for each handler; an account that does not manage the program gets 403 from each; nothing is written', array( $r1['end'], $r2['end'], $r3['end'], $r3['dies'], $r4['end'], $r4['dies'], $wide_world() ), array( 'wp_die:nonce', 'wp_die:nonce', 'wp_die:403', array( array( 'You do not have permission to manage the program.', 403 ) ), 'wp_die:403', array( array( 'You do not have permission to manage the program.', 403 ) ), $was ) );

// --- Make inactive, with a note
$GLOBALS['umeta'] = array();
WPCPM_People_Views::write_account_keys( 21 );
WPCPM_People_Views::write_mentees( 21 );
$list_before = isset( $GLOBALS['umeta'][21]['wpcpm_mentees'] );
$dir_before  = isset( WPCPM_People_Views::directory()['rows'][ $m1 ] );
$ids         = history_ids( $m1 );
$was         = $wide_world();
$mails0      = count( $GLOBALS['mails'] );
$opts0       = count( $GLOBALS['opt_writes'] );
$kept_before = $enr_mentors();
$r           = submit_state( $m1, 'inactive', ' Na urlop do marca ' );
$new         = rows_after( $m1, $ids );
ck(
	'Make inactive with the note " Na urlop do marca ": the card, one history row "Moved from Active to Inactive." by 7 on the manager ground holding the trimmed note, the record inactive',
	array( $r['end'], count( $new ), $new[0]['message'] ?? null, $new[0]['actor'] ?? null, $new[0]['ground'] ?? null, $new[0]['data']['note'] ?? null, $new[0]['data']['state'] ?? null, $state_of( $m1 ), changed_fired() - $was[0][4] ),
	array( $redirect_to( $m1 ), 1, 'Moved from Active to Inactive.', 7, 'manager', 'Na urlop do marca', array( 'from' => 'active', 'to' => 'inactive' ), 'inactive', 1 )
);
ck( 'the students keep the mentor: both enrollments still name the first mentor', array( $kept_before, $enr_mentors() ), array( array( $m1, $m1 ), array( $m1, $m1 ) ) );
ck(
	'the listeners follow: the mentor\'s list is deleted, the directory lacks the key, the Mentor role is taken (the account left Subscriber)',
	array( $list_before, isset( $GLOBALS['umeta'][21]['wpcpm_mentees'] ), $dir_before, isset( WPCPM_People_Views::directory()['rows'][ $m1 ] ), $GLOBALS['user_roles'][21] ),
	array( true, false, true, false, array( 'subscriber' ) )
);
ck( 'nobody is emailed and nothing is owed or told: no mail, no request, no option of the mentees\' told set or of an owed pair', array( count( $GLOBALS['mails'] ) - $mails0, told_written(), count( $GLOBALS['fetches'] ) ), array( 0, array(), 0 ) );
$d = draw( $m1 );
ck( 'the card says "The mentor is inactive." once, a success; the decision now is Make active', array( outcome_of( $d ), 1 === preg_match( '#message--success is-success#', $d ), buttons_of( (string) decide_of( $d ) ), 'inactive' === ( preg_match( '#<span class="wpcpm-status">(Inactive)</span>#', $d, $t ) ? strtolower( $t[1] ) : '' ) ), array( 'The mentor is inactive.', true, array( array( 'wpcpm-btn', 'Make active' ) ), true ) );

// --- Make active again
$ids    = history_ids( $m1 );
$was    = $wide_world();
$r      = submit_state( $m1, 'active', 'A note that is never read' );
$new    = rows_after( $m1, $ids );
$d      = draw( $m1 );
ck(
	'Make active: one history row "Moved from Inactive to Active." with no note, the role given back, the directory with the key, "The mentor is active again."',
	array( $r['end'], count( $new ), $new[0]['message'] ?? null, array_key_exists( 'note', $new[0]['data'] ?? array() ), $state_of( $m1 ), $GLOBALS['user_roles'][21], isset( WPCPM_People_Views::directory()['rows'][ $m1 ] ), outcome_of( $d ) ),
	array( $redirect_to( $m1 ), 1, 'Moved from Inactive to Active.', false, 'active', array( 'subscriber', WPCPM_Roles::ROLE_MENTOR ), true, 'The mentor is active again.' )
);
ck( 'no mail, no owed pair and no told set written by either decision', array( count( $GLOBALS['mails'] ) - $mails0, told_written(), $enr_mentors() ), array( 0, array(), array( $m1, $m1 ) ) );
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );

// --- Make inactive with no note
$ids = history_ids( $m1 );
$r   = submit_state( $m1, 'inactive' );
$new = rows_after( $m1, $ids );
ck( 'Make inactive with no note: one row, its data with no note, "The mentor is inactive."', array( $r['end'], count( $new ), array_key_exists( 'note', $new[0]['data'] ?? array() ), $new[0]['data']['state'] ?? null, outcome_of( draw( $m1 ) ) ), array( $redirect_to( $m1 ), 1, false, array( 'from' => 'active', 'to' => 'inactive' ), 'The mentor is inactive.' ) );
$r = submit_state( $m1, 'active' );
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
draw( $m1 );

// --- the state held, a direction that is neither, a note too long
$was = $wide_world();
$r1  = submit_state( $m1, 'active' );
$d1  = draw( $m1 );
$r2  = submit_state( $m3, 'inactive', 'Note' );
$d2  = draw( $m3 );
ck( 'a direction the record already holds: nothing changed, in the info tone, for each state, and no row', array( $r1['end'], outcome_of( $d1 ), 1 === preg_match( '#message--info is-info#', $d1 ), $r2['end'], outcome_of( $d2 ), $wide_world() ), array( $redirect_to( $m1 ), 'Nothing was changed: the mentor is already active.', true, $redirect_to( $m3 ), 'Nothing was changed: the mentor is already inactive.', $was ) );
$r1 = submit_state( $m1, 'paused', 'Note' );
$o1 = outcome_of( draw( $m1 ) );
$r2 = submit_state( $m1, '', 'Note' );
$o2 = outcome_of( draw( $m1 ) );
$r3 = submit_state( $m1, 'Inactive', 'Note' );
$o3 = outcome_of( draw( $m1 ) );
ck( 'a direction that is neither state, empty, or in another case: the record refused the change, nothing written', array( $o1, $o2, $o3, $wide_world() ), array( $refused_line, $refused_line, $refused_line, $was ) );

$r  = submit_state( $m1, 'inactive', $max_note );
$d  = draw( $m1 );
$fd = fold_of( $d, 'Change the details' );
$ad = (string) decide_of( $d );
ck( 'a note of 5,001 characters: refused at the field with the notes\' own sentence, once, and no line over the card; the panel open and the details fold not; the typing kept; nothing written; the state held', array( $r['end'], $wide_world(), substr_count( $d, $sentence_long ), outcome_of( $d ), false !== strpos( $ad, 'data-wpcpm-open' ), $fd['open'], 1 === substr_count( $ad, $max_note ), $state_of( $m1 ) ), array( $redirect_to( $m1 ), $was, 1, null, true, false, true, 'active' ) );
$d = draw( $m1 );
ck( 'the next drawing after that shows nothing of it', array( substr_count( $d, $sentence_long ), false === strpos( (string) decide_of( $d ), 'data-wpcpm-open' ), 0 === substr_count( $d, $max_note ) ), array( 0, true, true ) );
$exactly = str_repeat( 'ą', 5000 );
$ids     = history_ids( $m1 );
$r       = submit_state( $m1, 'inactive', $exactly );
$new     = rows_after( $m1, $ids );
ck( 'a note of exactly 5,000 characters (two bytes each) is taken', array( $state_of( $m1 ), count( $new ), mb_strlen( (string) ( $new[0]['data']['note'] ?? '' ), 'UTF-8' ) ), array( 'inactive', 1, 5000 ) );
submit_state( $m1, 'active' );
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );

// --- the stale page
$page_active   = draw( $m1 );
$post_active   = drawn_post( $page_active, 'wpcpm_mentor_state' );
WPCPM_Mentor_Records::set_state( $m1, 'inactive', array( 'actor' => 7, 'ground' => 'manager' ) );
$ids = history_ids( $m1 );
$was = $wide_world();
$r   = submit_state( $m1, $post_active['to'], 'From the old page' );
ck( 'a page drawn while the mentor was active, pressed after another Administrator made them inactive: told it already is, nothing undone or repeated, no row', array( $post_active['to'], $r['end'], outcome_of( draw( $m1 ) ), count( rows_after( $m1, $ids ) ), $wide_world(), $state_of( $m1 ) ), array( 'inactive', $redirect_to( $m1 ), 'Nothing was changed: the mentor is already inactive.', 0, $was, 'inactive' ) );
WPCPM_Mentor_Records::set_state( $m1, 'active', array( 'actor' => 7, 'ground' => 'manager' ) );
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
$page_inactive = drawn_post( draw( $m3 ), 'wpcpm_mentor_state' );
WPCPM_Mentor_Records::set_state( $m3, 'active', array( 'actor' => 7, 'ground' => 'manager' ) );
$ids = history_ids( $m3 );
$was = $wide_world();
$r   = submit_state( $m3, $page_inactive['to'] );
ck( 'and a page drawn while the mentor was inactive, pressed after another Administrator made them active: told it already is, no row', array( $page_inactive['to'], $r['end'], outcome_of( draw( $m3 ) ), count( rows_after( $m3, $ids ) ), $wide_world(), $state_of( $m3 ) ), array( 'active', $redirect_to( $m3 ), 'Nothing was changed: the mentor is already active.', 0, $was, 'active' ) );
WPCPM_Mentor_Records::set_state( $m3, 'inactive', array( 'actor' => 7, 'ground' => 'manager' ) );

// --- the lock, and the record's refusals
$lock  = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 60 );
$was   = $wide_world();
$r     = submit_state( $m1, 'inactive', 'Kept for the lock' );
$d     = draw( $m1 );
$ad    = (string) decide_of( $d );
ck( 'the record\'s lock held: its sentence, the note kept in the box, the panel open, nothing written', array( $r['end'], outcome_of( $d ), 1 === substr_count( $ad, 'Kept for the lock</textarea>' ), false !== strpos( $ad, 'data-wpcpm-open' ), $wide_world(), $state_of( $m1 ) ), array( $redirect_to( $m1 ), $lock_line, true, true, $was, 'active' ) );
$r = submit_state( $m3, 'active' );
$o = outcome_of( draw( $m3 ) );
ck( 'the lock of another mentor does not stop this one: Make active on the inactive mentor goes through', array( $r['end'], $o, $state_of( $m3 ) ), array( $redirect_to( $m3 ), 'The mentor is active again.', 'active' ) );
WPCPM_Mentor_Records::set_state( $m3, 'inactive', array( 'actor' => 7, 'ground' => 'manager' ) );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $lock );
draw( $m1 );

// A state written whose history row the database then refuses, and that cannot be put back: the change stays, and the card says so.
$GLOBALS['insert_fail']     = true;
$GLOBALS['meta_fail_after'] = 1;
$GLOBALS['meta_calls']      = 0;
$before_fired               = changed_fired();
$r                          = submit_state( $m1, 'inactive', 'Typed before the failure' );
unset( $GLOBALS['insert_fail'], $GLOBALS['meta_fail_after'] );
$kept = kept_entry( 'mentor-state:' . $m1 );
$d  = draw( $m1 );
$ad = (string) decide_of( $d );
ck( 'a state written whose history row could not be: the made-but-not-written sentence; the state did change, so the card draws Make active and keeps no note; the listeners told', array( $r['end'], outcome_of( $d ), 0 === substr_count( $d, 'Typed before the failure' ), null === $kept, buttons_of( $ad ), $state_of( $m1 ), changed_fired() - $before_fired ), array( $redirect_to( $m1 ), 'The change was made, but its history row could not be written. Read the card again before you change more.', true, true, array( array( 'wpcpm-btn', 'Make active' ) ), 'inactive', 1 ) );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['state'] ] = array( 'active' );
put_back_m1();
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );

$GLOBALS['meta_fail_after'] = 0;
$GLOBALS['meta_calls']      = 0;
$was                        = $wide_world();
$r                          = submit_state( $m1, 'inactive', 'Typed before the refusal' );
unset( $GLOBALS['meta_fail_after'] );
$d  = draw( $m1 );
$ad = (string) decide_of( $d );
ck( 'a write refused and put back: the record\'s refusal, not its words; the note kept; the state held', array( outcome_of( $d ), 1 === substr_count( $ad, 'Typed before the refusal</textarea>' ), $state_of( $m1 ) ), array( $refused_line, true, 'active' ) );
draw( $m1 );

// --- the freeze
freeze_on();
$was    = $wide_world();
$before = WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR );
$r1     = submit_state( $m1, 'inactive', 'Typed under the freeze' );
$d1  = draw( $m1 );
$kept = kept_entry( 'mentor-state:' . $m1 );
$r2  = submit_state( $m3, 'active' );
$o2  = outcome_of( draw( $m3 ) );
$r3  = submit_note( $m1, 'A note typed under the freeze' );
$o3  = outcome_of( draw( $m1 ) );
$kept_note = kept_entry( 'mentor-note:' . $m1 );
$d2        = draw( $m1 );
ck(
	'frozen with the setting on: Make inactive says the freeze\'s sentence and keeps the note for the freeze; Make active says the card\'s line and keeps nothing; the note form says the sentence and keeps the note; no write',
	array( $r1['end'], outcome_of( $d1 ), kept_for_freeze( $kept, $before ), $o2, null === kept_entry( 'mentor-state:' . $m3 ), $o3, kept_for_freeze( $kept_note, $before ), $wide_world(), $state_of( $m1 ), $state_of( $m3 ) ),
	array( $redirect_to( $m1 ), WPCPM_People_Freeze::sentence(), true, WPCPM_People_Freeze::card_line(), true, WPCPM_People_Freeze::sentence(), true, $was, 'active', 'inactive' )
);
ck( 'drawn twice while frozen, the note shows each time, in the panel of the decision and in the box of the notes', array( 1 === substr_count( (string) decide_of( $d1 ), 'Typed under the freeze</textarea>' ), 1 === substr_count( (string) decide_of( $d2 ), 'Typed under the freeze</textarea>' ), 1 === substr_count( $d2, 'A note typed under the freeze</textarea>' ), false !== strpos( (string) decide_of( $d2 ), 'data-wpcpm-open' ), true === fold_of( $d2, 'Notes' )['open'] ), array( true, true, true, true, true ) );
freeze_off();
$d3 = draw( $m1 );
$d4 = draw( $m1 );
ck( 'after the freeze is lifted the typing shows once more and is let go', array( 1 === substr_count( $d3, 'Typed under the freeze</textarea>' ), 0 === substr_count( $d4, 'Typed under the freeze</textarea>' ), 0 === substr_count( $d4, 'A note typed under the freeze' ), false === fold_of( $d4, 'Notes' )['open'] ), array( true, true, true, true ) );

// --- Add a note
$GLOBALS['umeta'] = array();
$was   = $wide_world();
$ids   = history_ids( $m1 );
$n0    = WPCPM_Person_Notes::count_for( $m1 );
$r     = submit_note( $m1, 'Rozmowa telefoniczna' );
$notes = WPCPM_Person_Notes::for_key( $m1 );
$d     = draw( $m1 );
ck(
	'Add the note "Rozmowa telefoniczna": one note, by 7, as the newest; "The note is added."; the Notes fold counts four',
	array( $r['end'], WPCPM_Person_Notes::count_for( $m1 ) - $n0, $notes[0]['text'] ?? null, $notes[0]['author_id'] ?? null, outcome_of( $d ), fold_of( $d, 'Notes' )['second'], array_column( note_rows( $d ), 'text' )[0] ?? null ),
	array( $redirect_to( $m1 ), 1, 'Rozmowa telefoniczna', 7, 'The note is added.', '4 notes', 'Rozmowa telefoniczna' )
);
ck( 'no history row, no mail, no request, no change of the record: the note goes to the notes alone', array( count( rows_after( $m1, $ids ) ), count( $GLOBALS['mails'] ), count( $GLOBALS['fetches'] ), $state_of( $m1 ), told_written() ), array( 0, 0, 0, 'active', array() ) );
$r = submit_note( $m1, '  Rozmowa telefoniczna  ' );
$d = draw( $m1 );
ck( 'the same words again within a minute, by the same Administrator: "That note is already added.", in the info tone, no second note', array( $r['end'], outcome_of( $d ), 1 === preg_match( '#message--info is-info#', $d ), WPCPM_Person_Notes::count_for( $m1 ) - $n0 ), array( $redirect_to( $m1 ), 'That note is already added.', true, 1 ) );
$r = submit_note( $m1, 'Rozmowa telefoniczna!' );
ck( 'other words, at once, are a note of their own', array( WPCPM_Person_Notes::count_for( $m1 ) - $n0, outcome_of( draw( $m1 ) ) ), array( 2, 'The note is added.' ) );
// The window of a minute, on a mentor with no note of the Administrator's yet: the newest note is the one compared.
$GLOBALS['posts'] = array_filter( $GLOBALS['posts'], static function ( $post ) use ( $m2 ) { return WPCPM_Person_Notes::POST_TYPE !== $post->post_type || $m2 !== ( $GLOBALS['pmeta'][ $post->ID ][ WPCPM_Person_Notes::META_FOR ][0] ?? '' ); } );
WPCPM_Person_Notes::add( $m2, 'Words from a minute ago', 7, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 65 ) ) );
$n1 = WPCPM_Person_Notes::count_for( $m2 );
submit_note( $m2, 'Words from a minute ago' );
ck( 'the same words from the same Administrator 65 seconds later are a new note', WPCPM_Person_Notes::count_for( $m2 ) - $n1, 1 );
$GLOBALS['posts'] = array_filter( $GLOBALS['posts'], static function ( $post ) use ( $m2 ) { return WPCPM_Person_Notes::POST_TYPE !== $post->post_type || $m2 !== ( $GLOBALS['pmeta'][ $post->ID ][ WPCPM_Person_Notes::META_FOR ][0] ?? '' ); } );
WPCPM_Person_Notes::add( $m2, 'Words from a moment ago', 7, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 55 ) ) );
$n1 = WPCPM_Person_Notes::count_for( $m2 );
submit_note( $m2, 'Words from a moment ago' );
ck( 'and 55 seconds later is the same press', array( WPCPM_Person_Notes::count_for( $m2 ) - $n1, outcome_of( draw( $m2 ) ) ), array( 0, 'That note is already added.' ) );
WPCPM_Person_Notes::add( $m2, 'Words of another hand', 21, array( 'date' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ) );
$n1 = WPCPM_Person_Notes::count_for( $m2 );
submit_note( $m2, 'Words of another hand' );
ck( 'the same words a few seconds ago from another Administrator are a new note', WPCPM_Person_Notes::count_for( $m2 ) - $n1, 1 );
$odd = "First line\nSecond line with <b>markup</b> & \"quotes\"";
submit_note( $m1, $odd );
$newest = WPCPM_Person_Notes::for_key( $m1 )[0];
$d      = draw( $m1 );
ck( 'the text is stored as typed, lines and marks and all, and drawn escaped', array( $newest['text'], false !== strpos( $d, 'markup&lt;/b&gt; &amp;' ), false === strpos( $d, '<b>markup</b>' ) ), array( $odd, true, true ) );
ck( 'no note text is in any history row, after all of the notes', 0, count( array_filter( WPCPM_Institution_Audit::entries_for_mentor_rec( $m1, 0 ), static function ( $row ) { return false !== strpos( $row['message'] . wp_json_encode( $row['data'] ), 'telefoniczna' ) || false !== strpos( $row['message'] . wp_json_encode( $row['data'] ), 'markup' ); } ) ) );

// refused notes: at the field, the typing kept
$GLOBALS['umeta'] = array();
$was = $wide_world();
$r   = submit_note( $m1, '   ' );
$d   = draw( $m1 );
$nf  = fold_of( $d, 'Notes' );
ck( 'an empty note: the Partnership card\'s line over the card and "Write the note first." at the field, once; the Notes fold open; nothing written', array( $r['end'], outcome_of( $d ), substr_count( $d, 'Write the note first.' ), null !== $nf ? $nf['open'] : null, $wide_world() ), array( $redirect_to( $m1 ), 'The note was not added. Correct what is marked below and add it again.', 1, true, $was ) );
$r  = submit_note( $m1, $max_note );
$d  = draw( $m1 );
$nf = fold_of( $d, 'Notes' );
ck( 'a note of 5,001 characters: the same line, the notes\' own sentence at the field, the typing kept whole, the fold open', array( outcome_of( $d ), substr_count( $d, $sentence_long ), null !== $nf && 1 === substr_count( $nf['body'], $max_note ), null !== $nf ? $nf['open'] : null, $wide_world() ), array( 'The note was not added. Correct what is marked below and add it again.', 1, true, true, $was ) );
$d = draw( $m1 );
ck( 'the next drawing after a refusal is the stored one: fold closed, no typing', array( 0 === substr_count( $d, $max_note ), false === fold_of( $d, 'Notes' )['open'] ), array( true, true ) );
submit_note( $m1, $max_note );
$r = submit_note( $m1, 'A good one after a refusal' );
$d = draw( $m1 );
ck( 'a good note after a refusal lets go of what the refusal kept', array( outcome_of( $d ), 0 === substr_count( $d, $max_note ), false === fold_of( $d, 'Notes' )['open'] ), array( 'The note is added.', true, true ) );

// the note lock
$lock = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 60 );
$was  = $wide_world();
$r    = submit_note( $m1, 'Typed while another was being added' );
$d    = draw( $m1 );
$nf   = fold_of( $d, 'Notes' );
ck( 'the record\'s lock held: its sentence, the typing kept in the box, the fold open, nothing written', array( $r['end'], outcome_of( $d ), null !== $nf && 1 === substr_count( $nf['body'], 'Typed while another was being added</textarea>' ), null !== $nf ? $nf['open'] : null, $wide_world() ), array( $redirect_to( $m1 ), 'Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.', true, true, $was ) );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $lock );
$n1 = WPCPM_Person_Notes::count_for( $m1 );
submit_note( $m1, 'Typed while another was being added' );
$again = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 5 );
ck( 'the lock let go, the same press adds the note; and the lock is let go after it', array( WPCPM_Person_Notes::count_for( $m1 ) - $n1, '' !== $again ), array( 1, true ) );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $again );
$GLOBALS['umeta'] = array();

// a key no record holds, a removed record, a string that is no key
$was = $wide_world();
$r1  = submit_note( 'mntSITE0000000009', 'A note for nobody' );
$o1  = $r1['flash']['mentor-card']['text'] ?? null;
$r2  = submit_state( 'mntSITE0000000009', 'inactive' );
$o2  = $r2['flash']['mentor-card']['text'] ?? null;
$r3  = submit_note( $m4, 'A note for a removed mentor' );
$r4  = submit_state( $m4, 'inactive' );
$r5  = submit_note( 'nonsense', 'A note' );
$r6  = submit_state( 'nonsense', 'inactive' );
ck( 'a key no record holds, a removed mentor and a string that is no key: the not-found sentence, nothing written', array( $r1['end'], $o1, $r2['end'], $o2, $r3['end'], $r4['end'], $r5['end'], $r6['end'], $wide_world() ), array( $redirect_to( 'mntSITE0000000009' ), $not_found, $redirect_to( 'mntSITE0000000009' ), $not_found, $redirect_to( $m4 ), $redirect_to( $m4 ), 'redirect:https://example.org/administrator-dashboard/?wpcpm_view=mentors', 'redirect:https://example.org/administrator-dashboard/?wpcpm_view=mentors', $was ) );
$r = submit_note( ' ' . $m1 . ' ', 'A note with a padded key' );
ck( 'a key posted padded is trimmed and the nonce of the trimmed key is taken', array( $r['end'], 'A note with a padded key' === WPCPM_Person_Notes::for_key( $m1 )[0]['text'] ), array( $redirect_to( $m1 ), true ) );

// the rest of the world is as it was: states and roles put back
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['state'] ] = array( 'active' );
$GLOBALS['pmeta'][ $p3 ][ WPCPM_Mentor_Records::FIELDS['state'] ] = array( 'inactive' );
WPCPM_People_Views::write_list();
$GLOBALS['umeta'] = array();



// a note is added with the privacy class not loaded at all
if ( false !== getenv( 'WPCPM_CARD_WITHOUT_PRIVACY' ) ) {
	$n0 = WPCPM_Person_Notes::count_for( $m1 );
	submit_note( $m1, 'Written with no privacy class' );
	$o1 = outcome_of( draw( $m1 ) );
	submit_state( $m1, 'inactive', 'Made inactive with no privacy class' );
	$o2 = outcome_of( draw( $m1 ) );
	$d7 = draw( $m7 );
	ck( 'no privacy class: the card draws, a note is added and the state changes', array( class_exists( 'WPCPM_People_Privacy', false ), WPCPM_Person_Notes::count_for( $m1 ) - $n0, $o1, $o2, $state_of( $m1 ), 1 === substr_count( html_entity_decode( $d7, ENT_QUOTES, 'UTF-8' ), 'This mentor\'s record was erased at their request' ) ), array( false, 1, 'The note is added.', 'The mentor is inactive.', 'inactive', true ) );
	echo "\n" . ( $fail ? "$fail of $total checks FAILED" : "all $total checks passed" ) . "\n";
	exit( $fail ? 1 : 0 );
}

$child = array();
exec( 'WPCPM_CARD_WITHOUT_PRIVACY=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $child, $child_code );
ck( 'the card run with the privacy class not loaded: its own checks pass and the process ends well', array( $child_code, 0 < count( preg_grep( '/^ok   no privacy class: the card draws/', $child ) ), 0 === count( preg_grep( '/^FAIL/', $child ) ) ), array( 0, true, true ) );

// a record whose erasure has begun takes nothing from the card
$GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] = array( 'a-hash-of-the-address' );
$d    = draw( $m1 );
$n0   = WPCPM_Person_Notes::count_for( $m1 );
$ids  = history_ids( $m1 );
$was  = $wide_world();
submit_note( $m1, 'Written after the erasure began' );
$o1   = outcome_of( draw( $m1 ) );
submit_state( $m1, 'inactive', 'A note in the history after the erasure began' );
$o2   = outcome_of( draw( $m1 ) );
ck( 'a marked record is drawn as an erased one: no decision, no note box', array( null === decide_of( $d ), '' === form_of( $d, 'wpcpm_mentor_note_add' ), '' === form_of( $d, 'wpcpm_mentor_state' ) ), array( true, true, true ) );
// Since eraser fix 7 (A7) a note refused on a marked record says the record is being erased, in the sentence the
// enrollment card says it in; since eraser fix 7b a state change refused on one says the same.
ck( 'a marked record: Add the note and Make inactive with a note are both refused with "This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.", nothing written', array( $o1, $o2, WPCPM_Person_Notes::count_for( $m1 ) - $n0, array() === rows_after( $m1, $ids ), $state_of( $m1 ), $wide_world() ), array( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 0, true, 'active', $was ) );
unset( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] );

// the mark comes between the check and the lock: the add asks again under the lock and writes nothing
class Mark_Under_Lock_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $hook = null;
	public function query( $sql ) {
		if ( null !== $this->hook && false !== strpos( $sql, 'INSERT IGNORE' ) && false !== strpos( $sql, "'wpcpm_mrec_mntSITE0000000001'" ) ) {
			$h          = $this->hook;
			$this->hook = null;
			$h();
		}
		return parent::query( $sql );
	}
}
$real_wpdb       = $GLOBALS['wpdb'];
$marker          = new Mark_Under_Lock_Wpdb();
$GLOBALS['wpdb'] = $marker;
$marker->hook    = static function () use ( $p1 ) {
	$GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] = array( 'a-hash-of-the-address' );
};
$n0              = WPCPM_Person_Notes::count_for( $m1 );
submit_note( $m1, 'Written while the erasure began' );
$GLOBALS['wpdb'] = $real_wpdb;
$o               = outcome_of( draw( $m1 ) );
ck( 'the erasure began after the first check: the note is refused under the record\'s lock with "This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it." and nothing is added', array( $o, WPCPM_Person_Notes::count_for( $m1 ) - $n0 ), array( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 0 ) );
unset( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] );
draw( $m1 );

// a record's own lock is taken: what runs at that moment changes the world the handler is about to read again
$in_the_lock = static function ( callable $hook, callable $act ) use ( $marker ) {
	$real            = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = $marker;
	$marker->hook    = $hook;
	$act();
	$marker->hook    = null;
	$GLOBALS['wpdb'] = $real;
};
$name_key  = WPCPM_Mentor_Records::FIELDS['name'];
$email_key = WPCPM_Mentor_Records::FIELDS['email'];
$was_name  = $GLOBALS['pmeta'][ $p1 ][ $name_key ];
$was_email = $GLOBALS['pmeta'][ $p1 ][ $email_key ];
$was_state = $GLOBALS['posts'][ $p1 ]->post_status;

// the whole erasure ran between the first check and the lock: the mark is gone and the record is erased
$n0 = WPCPM_Person_Notes::count_for( $m1 );
$in_the_lock(
	static function () use ( $p1, $name_key, $email_key ) {
		$GLOBALS['pmeta'][ $p1 ][ $name_key ]  = array( 'Erased' );
		$GLOBALS['pmeta'][ $p1 ][ $email_key ] = array( '' );
	},
	static function () use ( $m1 ) {
		submit_note( $m1, 'Written while the whole erasure ran' );
	}
);
$o = outcome_of( draw( $m1 ) );
ck( 'the whole erasure ran between the first check and the lock: the note is refused with the erased sentence and nothing is added', array( $o, WPCPM_Person_Notes::count_for( $m1 ) - $n0, null === kept_entry( 'mentor-note:' . $m1 ) ), array( $erased_line, 0, true ) );
$GLOBALS['pmeta'][ $p1 ][ $name_key ]  = $was_name;
$GLOBALS['pmeta'][ $p1 ][ $email_key ] = $was_email;
draw( $m1 );

// the record was removed between the first check and the lock
$n0 = WPCPM_Person_Notes::count_for( $m1 );
$in_the_lock(
	static function () use ( $p1 ) {
		$GLOBALS['posts'][ $p1 ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
	},
	static function () use ( $m1 ) {
		submit_note( $m1, 'Written while the record was removed' );
	}
);
$GLOBALS['posts'][ $p1 ]->post_status = $was_state;
$o = outcome_of( draw( $m1 ) );
ck( 'the record was removed between the first check and the lock: no note is added and the sentence is the erased one', array( WPCPM_Person_Notes::count_for( $m1 ) - $n0, $o ), array( 0, $erased_line ) );
$GLOBALS['posts'][ $p1 ]->post_status = $was_state;

// the same words are added by the other press in that window: one note, and the sentence for the second
$n0 = WPCPM_Person_Notes::count_for( $m1 );
$in_the_lock(
	static function () use ( $m1 ) {
		WPCPM_Person_Notes::add( $m1, 'Added by the other press', 7 );
	},
	static function () use ( $m1 ) {
		submit_note( $m1, 'Added by the other press' );
	}
);
$o = outcome_of( draw( $m1 ) );
ck( 'the same words added in the window before the lock: the second press adds none and says so', array( WPCPM_Person_Notes::count_for( $m1 ) - $n0, $o ), array( 1, 'That note is already added.' ) );

// Make inactive with a note: the mark comes between the check and the state's lock
$ids = history_ids( $m1 );
$was = $wide_world();
$in_the_lock(
	static function () use ( $p1 ) {
		$GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] = array( 'a-hash-of-the-address' );
	},
	static function () use ( $m1 ) {
		submit_state( $m1, 'inactive', 'A note in the history while the record was marked' );
	}
);
unset( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] );
$o = outcome_of( draw( $m1 ) );
ck( 'Make inactive with a note while the record is marked at the state\'s lock: the being-erased sentence (eraser fix 7b), no history row, the state held', array( $o, array() === rows_after( $m1, $ids ), $state_of( $m1 ), $wide_world() ), array( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', true, 'active', $was ) );

// typing a refusal kept does not outlive the erasure: a record being erased lets go of it when it is drawn
$lock = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 60 );
submit_note( $m1, 'Kept note typing' );
submit_state( $m1, 'inactive', 'Kept state typing' );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $lock );
$kept_before = array( null !== kept_entry( 'mentor-note:' . $m1 ), null !== kept_entry( 'mentor-state:' . $m1 ) );
$GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] = array( 'a-hash-of-the-address' );
draw( $m1 );
$kept_marked = array( kept_entry( 'mentor-note:' . $m1 ), kept_entry( 'mentor-state:' . $m1 ) );
unset( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] );
$d = draw( $m1 );
ck( 'drawing a record being erased lets go of the typing kept for its note and its state', array( $kept_before, $kept_marked, false === strpos( $d, 'Kept note typing' ), false === strpos( $d, 'Kept state typing' ) ), array( array( true, true ), array( null, null ), true, true ) );

// the details form of a marked record is refused, as an erased one is
$post = form_post( $m1, array( 'hours' => '9' ) );
$GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] = array( 'a-hash-of-the-address' );
$was  = $wide_world();
$ids  = history_ids( $m1 );
$d    = draw( $m1 );
$r    = submit( $post, $m1 );
$o    = outcome_of( draw( $m1 ) );
ck( 'a marked record: the details fold is not drawn, the muted line is, and the details form is refused with the being-erased sentence (eraser fix 7b)', array( false === strpos( $d, 'Change the details' ), 1 === substr_count( html_entity_decode( $d, ENT_QUOTES, 'UTF-8' ), 'This mentor\'s record was erased at their request, so it is not changed here.' ), $o, array() === rows_after( $m1, $ids ), $wide_world() ), array( true, true, 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', true, $was ) );
unset( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] );
draw( $m1 );

// Eraser fix 7b: a details save refused under the record's lock tells a record being erased from an erased one, as a
// note does. The hours posted are a change, so the save reaches the lock.
$fix7_hours = static function () use ( $m1 ) {
	$post = form_post( $m1 );

	return form_post( $m1, array( 'hours' => '9' === (string) ( $post['hours'] ?? '' ) ? '8' : '9' ) );
};
$post = $fix7_hours();
$ids  = history_ids( $m1 );
$was  = $wide_world();
$in_the_lock(
	static function () use ( $p1 ) {
		$GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] = array( 'a-hash-of-the-address' );
	},
	static function () use ( $post, $m1 ) {
		submit( $post, $m1 );
	}
);
unset( $GLOBALS['pmeta'][ $p1 ]['_wpcpm_erasing'] );
$o = outcome_of( draw( $m1 ) );
ck( 'Change the details while the record is marked at the record\'s lock: the being-erased sentence, no history row, nothing written', array( $o, array() === rows_after( $m1, $ids ), $wide_world() ), array( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', true, $was ) );

// The whole erasure: every field the store's erase writes reads as its blank, and the mark is gone.
$post     = $fix7_hours();
$ids      = history_ids( $m1 );
$was_meta = $GLOBALS['pmeta'][ $p1 ];
$in_the_lock(
	static function () use ( $p1 ) {
		foreach ( array( 'name' => 'Erased', 'email' => '', 'profile' => '', 'sponsorship' => array(), 'answers' => array(), 'help_desk' => '' ) as $field => $blank ) {
			if ( isset( WPCPM_Mentor_Records::FIELDS[ $field ] ) ) {
				$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS[ $field ] ] = array( $blank );
			}
		}
	},
	static function () use ( $post, $m1 ) {
		submit( $post, $m1 );
	}
);
$o = outcome_of( draw( $m1 ) );
ck( 'Change the details while the whole erasure ran before the record\'s lock: the erased sentence, no history row', array( $o, array() === rows_after( $m1, $ids ) ), array( $erased_line, true ) );
$GLOBALS['pmeta'][ $p1 ] = $was_meta;
draw( $m1 );

// the words of a note are kept as they were typed: runs of spaces and the spaces inside a line stay
$spaced = "First  line with   gaps  \n   second line  \nthird";
$n0     = WPCPM_Person_Notes::count_for( $m1 );
submit_note( $m1, $spaced );
$notes  = WPCPM_Person_Notes::for_key( $m1 );
ck( 'a note keeps its runs of spaces and the spaces inside its lines', array( WPCPM_Person_Notes::count_for( $m1 ) - $n0, $notes[0]['text'] ), array( 1, $spaced ) );

// a note the box counts as 5,000 characters, line breaks included, is taken whole
$box_full = str_repeat( "aaaaaaaaa\r\n", 499 ) . str_repeat( 'a', 10 );
$whole    = str_replace( "\r\n", "\n", $box_full );
$n0       = WPCPM_Person_Notes::count_for( $m1 );
submit_note( $m1, $box_full );
$notes    = WPCPM_Person_Notes::for_key( $m1 );
ck( 'Add the note: a note the box counts as 5,000 characters is added whole, line breaks as one', array( WPCPM_Person_Notes::count_for( $m1 ) - $n0, $notes[0]['text'] ), array( 1, $whole ) );
$ids = history_ids( $m1 );
submit_state( $m1, 'inactive', $box_full );
$rows = rows_after( $m1, $ids );
ck( 'Make inactive: a note the box counts as 5,000 characters goes into the history row whole', array( $state_of( $m1 ), mb_strlen( (string) ( $rows[0]['data']['note'] ?? '' ) ) ), array( 'inactive', 5000 ) );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['state'] ] = array( 'active' );
put_back_m1();
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
draw( $m1 );

// a refused Make inactive's note does not come back after the mentor was made inactive and active elsewhere
$lock = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 60 );
submit_state( $m1, 'inactive', 'Kept while the lock was held' );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $lock );
WPCPM_Mentor_Records::set_state( $m1, 'inactive', array( 'actor' => 21, 'ground' => 'manager' ) );
draw( $m1 );
WPCPM_Mentor_Records::set_state( $m1, 'active', array( 'actor' => 21, 'ground' => 'manager' ) );
$d = draw( $m1 );
ck( 'drawing Make active lets go of an earlier refusal\'s note: the panel is closed and empty', array( false === strpos( (string) decide_of( $d ), 'Kept while the lock was held' ), null === kept_entry( 'mentor-state:' . $m1 ) ), array( true, true ) );
put_back_m1();
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
draw( $m1 );

// a stored state that is neither of the two draws no decision and is refused
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['state'] ] = array( '' );
$d   = draw( $m1 );
$ids = history_ids( $m1 );
submit_state( $m1, 'inactive' );
$o   = outcome_of( draw( $m1 ) );
ck( 'a stored state that is neither active nor inactive: no decision drawn, the press is refused, nothing written', array( null === decide_of( $d ), $o, array() === rows_after( $m1, $ids ) ), array( true, 'Nothing was changed: the record refused the change.', true ) );
$GLOBALS['pmeta'][ $p1 ][ WPCPM_Mentor_Records::FIELDS['state'] ] = array( 'active' );
put_back_m1();
$GLOBALS['user_roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
draw( $m1 );

// --- no mail, no request, no other post, in any of the above
$GLOBALS['referer'] = 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $m1 . $chosen;
ck( 'a press on the page comes back to its top, to the same mentor, with the choices of the list still in the address', submit( array(), $m1, 7, false )['end'], $redirect_to( $m1 ) . $chosen );
$GLOBALS['referer'] = false;
ck( 'in all of the above no mail was sent and no request was made', array( $GLOBALS['mails'], $GLOBALS['fetches'] ), array( array(), array() ) );

// ------------------------------------------------------------------ layout cases
echo "--- layout cases\n";
// The fold "Change the details" open, as drawn; open after a refused save with two sentences; open with the lists long.
put_back_m1();
$open_change = static function ( $html ) {
	return str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Change the details</span>', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Change the details</span>', $html );
};
$layout['the change fold open, as drawn']  = $open_change( draw( $m1 ) );
submit( form_post( $m1, array( 'country' => 'Atlantis', 'hours' => 'abc' ) ), $m1 );
$layout['the change fold open after a refused save with two sentences'] = draw( $m1 );
$GLOBALS['team_options'] = array();
for ( $n = 1; $n <= 36; $n++ ) {
	$GLOBALS['team_options'][ sprintf( 'recTEA%09d', $n ) ] = sprintf( 'Zespół %02d', $n );
}
$layout['the change fold open with the languages and the expertise at their longest'] = $open_change( draw( $m1 ) );
// 44 languages: the site's 43 and the record's own name.
ck( 'the long lists: 36 invented teams and the languages\' own list, each in a column group', array( count( checked_names( $layout['the change fold open with the languages and the expertise at their longest'], 'expertise' ) ), count( checked_names( $layout['the change fold open with the languages and the expertise at their longest'], 'languages' ) ) ), array( 38, 44 ) );
// The decisions and the notes: the Make inactive panel open after a refused note, the inactive mentor with Make active, and
// the Notes fold open with three notes (an imported one and two an Administrator wrote).
$GLOBALS['umeta'] = array();
submit_state( $m1, 'inactive', str_repeat( 'Invented words for a note that is far too long. ', 120 ) );
$layout['the active mentor with the Make inactive panel open after a refused note'] = draw( $m1 );
$layout['the inactive mentor with Make active']                                    = draw( $m3 );
$layout['the Notes fold open with an imported note and two an Administrator wrote'] = preg_replace( '#(<details class="wpcpm-ui-fold wpcpm-ui-fold--inner")(><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Notes</span>)#', '$1 open$2', draw( $m1 ) );
ck( 'the layout cases of the decisions: the panel is open with its sentence, Make active is the one decision, the Notes fold is open with notes', array( false !== strpos( (string) decide_of( $layout['the active mentor with the Make inactive panel open after a refused note'] ), 'data-wpcpm-open' ), 1 === substr_count( $layout['the active mentor with the Make inactive panel open after a refused note'], 'A note is at most 5,000 characters.' ), buttons_of( (string) decide_of( $layout['the inactive mentor with Make active'] ) ), 0 < count( note_rows( $layout['the Notes fold open with an imported note and two an Administrator wrote'] ) ), 1 === preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Notes</span>#', $layout['the Notes fold open with an imported note and two an Administrator wrote'] ) ), array( true, true, array( array( 'wpcpm-btn', 'Make active' ) ), true, true ) );
ck( 'ten cases, each drawn from the real card', array( count( $layout ), array_map( static function ( $html ) { return '' !== $html; }, array_values( $layout ) ) ), array( 10, array_fill( 0, 10, true ) ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $layout as $name => $html ) {
		wpcpm_layout_keep( 'Mentor card: ' . $name, $html, 'administrator/mentors' );
	}
}

echo "\n" . ( $fail ? "$fail of $total checks FAILED" : "all $total checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
