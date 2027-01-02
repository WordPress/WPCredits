<?php
/**
 * The views of the site's record (Students and mentors off Airtable, release 1, task A11): the list view every count
 * and list reads, built from the record and kept narrow, and each school's roster rows computed from it.
 *
 * What is pinned here and why:
 *
 * - **The public face is 4.8's**, and nothing more (by reflection): A11's six methods and A12a's eight (the
 *   mentees' lists, the mentor cards, the account keys, the directory and the sponsorship, and their writers).
 * - **A12a: every copy a reader reads, computed from the record, field for field.** The shapes are read from the
 *   code that writes them today (the mentors sync's mentee row, the students sync's program row and mentor card),
 *   and the directory and sponsorship rows are compared with the rows the sync's own functions make of the same
 *   Mentors cells. The lists make one query each and do not grow with the rows; the keys of one person look up
 *   that person only. With the setting off each writer answers `wpcpm_people_views_off` and writes no user meta
 *   and no option; with `FOR_SWITCH` or the setting on it writes exactly the computed values, slashed, and only the
 *   syncs' own keys. A writer handed an account that does not exist (item 38) writes nothing.
 * - **A12a fix round 1, today's rules** (items 70 to 74): a mentor's list holds only the statuses on the mentors
 *   sync's two lists and `is_past` is the past list; the account keys follow the enrollment the students sync would
 *   choose, `wpcpm_student_active` is the current list, the institution stamp is deleted, never written empty;
 *   `wpcpm_mentor_profile` is the record's profile; a card with nothing cached keeps the facts of the stored card
 *   for the same mentor.
 * - **Fix round 2:** a mentor's list is written for an active record only and deleted otherwise, the two counts
 *   still written; the stamp keeps an account on its enrollment as `choose_report()` does; one scan per request,
 *   dropped by any write to a post or its meta (the stand-in's last-changed value moves on those writes and on the
 *   suite's own edits); the lists read through `tracked_statuses()`; the course as `remember_course()`; a cached
 *   "no profile" lends nothing; `wpcpm_student_updated` after a student's keys. The only keys ever deleted are the
 *   institution stamp and `wpcpm_mentees`.
 * - **`build_list()`** lists every live enrollment with exactly 4.8's twelve fields and every live mentor record
 *   with exactly its eight; no answer, note, feedback, file, reason, tutor or accessibility disclosure reaches a
 *   row, and a file's name never enters the view. A removed enrollment and a removed mentor record are left out.
 * - **One query per post type** (section 11, item 44): the lists are built from one query of every enrollment and
 *   one of every mentor record, each asking for the meta cache, never from a lookup per person, and the number of
 *   queries does not grow with the rows. Every query names its statuses, never `any` (item 32).
 * - **`write_list()`** writes `wpcpm_people_list` with autoload off; `list_view()` reads the stored one, and with
 *   none stored builds one and writes nothing.
 * - **A school's roster rows** hold exactly `WPCPM_Roster_Index::KEYS`, one per enrollment, keyed by the enrollment's key;
 *   the status is the stored one while it says the state, else the state's words, and for an enrolled one the track the
 *   record holds (item 10); an enrollment made from a
 *   report row alone has no row (item 2), and a Spam one is kept out as `NEVER_SHOWN` keeps it out.
 * - **`rosters()`** groups the rows by school, the rows with no school apart, and counts each school's cohorts
 *   with `WPCPM_Cohort::participation()`, as the students sync's `write_roster()` does.
 * - **The rule that keeps release 1 invisible:** with the setting off, `write_rosters()` answers
 *   `wpcpm_people_views_off` with its sentence and writes no option; given `FOR_SWITCH`, or with the setting on, it
 *   hands `write_all()` the computed rows, the stored reconciliation unchanged and now as the read time.
 * - **An author whose account is gone** (item 38): the enrollment is listed under the author ID it carries, and
 *   nothing here asks whether the account exists.
 * - **Nothing leaves the site:** no email, no account read or changed, no post or post meta written.
 * - **The views read what the fill plans** (items 62, 84, 109): Airtable-shaped rows go through the real
 *   `WPCPM_People_Fill::context()` and `plan()`, the planned fields are stored as a fill stores them, and the roster
 *   row, the mentee row, the program row, the mentor card, the directory entry and the sponsorship entry are asserted
 *   field by field. The tutor's text is the stored name, else the official record IDs joined by ", "; a country the
 *   fill named is answered as stored. The setting is asked of the real `WPCPM_People::on_site()`, directly.
 *
 * The post meta stand-in gives scalars back as strings, as `get_post_meta()` does (item 18). The query stand-in, as
 * WP_Query, drops from a list of statuses every one not registered when it runs (item 32), and records every call,
 * so a check can count them and read what each named.
 *
 * Run from the plugin root:  php bin/test-people-views.php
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
$GLOBALS['user_roles']     = array();
$GLOBALS['deleted_user_keys'] = array();
$GLOBALS['transients']     = array();
$GLOBALS['fetches']        = array();

define( 'HOUR_IN_SECONDS', 3600 );

// The live tracks, as the Track Builder compiles them (`WPCPM_Tracks::live()` reads them once per request): every
// track Status of the Students fixture, so only the cohort's name maps to no state. The two tracks the enrollments
// below are on carry the track keys those enrollments store.
$GLOBALS['opts']['wpcpm_tracks'] = array();
foreach ( array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Translator Track', 'Foundations Track', 'Intro to Contribution', 'Institution track', 'Social Impact' ) as $track_status ) {
	$GLOBALS['opts']['wpcpm_tracks'][ $track_status ] = array(
		'key'   => strtolower( str_replace( array( ' Track', ' ' ), array( '', '_' ), $track_status ) ),
		'label' => $track_status,
	);
}

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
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
	public $post_author = '0';
	public $post_date_gmt = '';
}

// The two status lists the mentors sync reads, as shipped, with a blank, a padded and a doubled entry the sync's
// cleaning drops.
$GLOBALS['settings'] = array(
	'student_statuses' => array( 'In Sensei', 'In Sensei 50h', ' Developer Track ', 'Designer Track', 'Paused', 'Pending graduation', '', 'Paused' ),
	'past_statuses'    => array( 'Graduate', 'Dropped out', ' ' ),
);

/** The settings, as far as the views read them: the one release 2 setting, off as shipped, and the status lists. */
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

// The tracks the Track Builder compiles, as `WPCPM_Program::labels()` reads them: one track, for the participation
// bucket of an enrolled student.
function apply_filters( $hook, $value ) {
	if ( 'wpcpm_program_labels' === $hook ) {
		return array(
			'Developer Track' => 'Developer Track',
			'Designer Track'  => 'Designer Track',
		);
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

// A scalar comes back from post meta as a string, as core gives it; an array comes back with its own types (item 18).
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
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	// As core gives them back: every scalar a string, whatever was written (item 18).
	$rows = array_map( 'wpcpm_test_as_meta', $rows );

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

// Every writer of posts and post meta records its call: nothing here may write one.
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['writes'][] = 'update_post_meta';
	posts_changed();
	return false;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['writes'][] = 'add_post_meta';
	posts_changed();
	return false;
}

function delete_post_meta( $id, $key, $value = '' ) {
	$GLOBALS['writes'][] = 'delete_post_meta';
	posts_changed();
	return false;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = 'wp_insert_post';
	posts_changed();
	return 0;
}

function wp_update_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = 'wp_update_post';
	posts_changed();
	return 0;
}

function wp_delete_post( $id, $force = false ) {
	$GLOBALS['writes'][] = 'wp_delete_post';
	posts_changed();
	return false;
}

function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	// A save the host refuses, as a check plants it: the old value stays and the answer is false.
	if ( isset( $GLOBALS['opt_refused'] ) && in_array( $name, $GLOBALS['opt_refused'], true ) ) {
		return false;
	}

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

	// As core fills an account: its address and roles, from the stand-in's users table.
	public function __construct( $id = 0 ) {
		$this->ID         = (int) $id;
		$this->user_email = isset( $GLOBALS['user_emails'][ $this->ID ] ) ? $GLOBALS['user_emails'][ $this->ID ] : '';
		$this->roles      = isset( $GLOBALS['user_roles'][ $this->ID ] ) ? $GLOBALS['user_roles'][ $this->ID ] : array();
	}

	public function exists() {
		return $this->ID > 0;
	}

	// Nothing here may change a role.
	public function set_role( $role ) {
		$GLOBALS['writes'][] = 'set_role';
	}

	public function add_role( $role ) {
		$GLOBALS['writes'][] = 'add_role';
	}

	public function remove_role( $role ) {
		$GLOBALS['writes'][] = 'remove_role';
	}
}

// The account readers: the builders ask nothing of an account (item 38), so each records its call. Only the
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

// Every delete is recorded apart: the institution stamp is the one key a writer may delete (item 72).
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
		static function ( $a, $b ) {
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

$views_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

if ( ! file_exists( $views_file ) ) {
	echo "FAIL includes/modules/class-wpcpm-people-views.php does not exist yet\n";
	echo "\n0/1 checks passed\n";
	exit( 1 );
}

require_once $views_file;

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

/**
 * Put a post and its meta straight into the stand-in's tables, every scalar stored as a string.
 *
 * @param string $type   Post type.
 * @param string $status Post status.
 * @param string $title  Title: the key.
 * @param int    $author The author.
 * @param array  $meta   Meta key => value, or => a list of rows when `$rows` names the key.
 * @param array  $rows   Meta keys whose value is a list of rows.
 * @return int
 */
function seed( $type, $status, $title, $author, array $meta, array $rows = array() ) {
	$GLOBALS['next_id'] = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 100;

	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id'];
	$post->post_type   = $type;
	$post->post_status = $status;
	$post->post_title  = $title;
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;
	posts_changed();

	foreach ( $meta as $key => $value ) {
		// Kept as given: the meta stand-in gives every scalar back as a string, as core does.
		$GLOBALS['pmeta'][ $post->ID ][ $key ] = in_array( $key, $rows, true ) ? array_values( $value ) : array( $value );
	}

	return $post->ID;
}

/**
 * An enrollment as the fill leaves it: fields by name, the Airtable rows one meta row each.
 *
 * @param string $status   Post status.
 * @param int    $author   The account, 0 for none.
 * @param array  $fields   Field names of `WPCPM_Enrollments::FIELDS`.
 * @param array  $airtable `students` and `reports` record IDs.
 * @return int
 */
function enrollment( $status, $author, array $fields, array $airtable ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Enrollments::FIELDS[ $field ] ] = $value;
	}

	$meta[ WPCPM_Enrollments::META_AIRTABLE ] = array();

	foreach ( $airtable as $table => $record ) {
		if ( '' !== $record ) {
			$meta[ WPCPM_Enrollments::META_AIRTABLE ][] = $table . ':' . $record;
		}
	}

	return seed( WPCPM_Enrollments::POST_TYPE, $status, $fields['key'], $author, $meta, array( WPCPM_Enrollments::META_AIRTABLE ) );
}

/**
 * A mentor record as the fill leaves it.
 *
 * @param string $status Post status.
 * @param int    $author The account.
 * @param array  $fields Field names of `WPCPM_Mentor_Records::FIELDS`.
 * @return int
 */
function mentor( $status, $author, array $fields ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] = $value;
	}

	return seed( WPCPM_Mentor_Records::POST_TYPE, $status, $fields['key'], $author, $meta );
}

/** The queries made since the last call, and the stand-in's log emptied. */
function queries_since() {
	$made                 = $GLOBALS['queries'];
	$GLOBALS['queries']   = array();
	$GLOBALS['meta_primed'] = array();

	return $made;
}

// The status is registered by its real call, as `init` does, so a removed post is left out by the views' own
// statuses and not because nobody registered it.
WPCPM_Enrollments::register_post_status();

$school_a = 'recSCHOOLA0000001';
$school_b = 'recSCHOOLB0000001';
$mentor_a = 'recMENTORA0000001';
$mentor_b = 'recMENTORB0000001';
$removed  = WPCPM_People_Keys::STATUS_REMOVED;

$free_text   = 'Free text answer 1, written by the student alone';
$access_text = 'Accessibility disclosure of Student A';
$file_name   = 'student-a-screenshot-of-a-private-page.png';
$reason_text = 'A reason only the record keeps';
$note_text   = 'Feedback answer of Student A';

// Student A: enrolled on a track at School A, a mentor, every wide field filled to prove none leaks.
$id_a = enrollment(
	'private',
	11,
	array(
		'key'          => 'recREPORTSROWA001',
		'name'         => 'Student A',
		'email'        => 'student.a@example.test',
		'username'     => 'studenta',
		'track'        => 'developer',
		'status'       => 'Developer Track',
		'state'        => WPCPM_Enrollment_States::ENROLLED,
		'current'      => '1',
		'institution'  => $school_a,
		'mentor'       => $mentor_a,
		'tutor'        => array(
			'name'     => 'Tutor A',
			'email'    => 'tutor.a@example.test',
			'official' => array( 'recTUTORA00000001' ),
		),
		'start'        => '2026-09-01',
		'end'          => '2027-01-31',
		'hours'        => '12.5',
		'answers'      => array(
			'Personal Website URL'   => 'https://student-a.example.test',
			'Main Contribution Team' => 'Polyglots',
			'Slack Name'             => 'studenta-chat',
			'Free text answer 1'     => $free_text,
		),
		'files'        => array(
			'Screenshot' => array(
				array(
					'path'   => 'private/' . $file_name,
					'sha256' => str_repeat( 'a', 64 ),
					'size'   => 1200,
				),
			),
		),
		'registration' => array(
			'Your field of study' => 'Computer science',
			'Site import key'     => 'import-a',
		),
		'access'       => $access_text,
		'feedback'     => array(
			'f1' => array(
				'answers' => array( WPCPM_People_Fill::COLUMNS['feedback']['f1_getting_started'] => $note_text ),
				'mentor'  => $mentor_a,
				'time'    => 0,
			),
		),
		'reason'       => $reason_text,
		'help_desk'    => 'https://help.example.test/a',
	),
	array(
		'students' => 'recSTUDENTSROWA01',
		'reports'  => 'recREPORTSROWA001',
	)
);

// Student B: graduated from the same track at School A, the stored track status kept.
$id_b = enrollment(
	'private',
	12,
	array(
		'key'         => 'recREPORTSROWB001',
		'name'        => 'Student B',
		'email'       => 'student.b@example.test',
		'username'    => 'studentb',
		'track'       => 'developer',
		'status'      => 'Developer Track',
		'state'       => WPCPM_Enrollment_States::GRADUATED,
		'closed_from' => WPCPM_Enrollment_States::ENROLLED,
		'institution' => $school_a,
		'mentor'      => $mentor_b,
		'start'       => '2026-02-10',
		'end'         => '2026-06-30',
		'hours'       => '150',
	),
	array(
		'students' => 'recSTUDENTSROWB01',
		'reports'  => 'recREPORTSROWB001',
	)
);

// Student C: a Spam registration at School A, a Students row alone, held by address.
$id_c = enrollment(
	'private',
	0,
	array(
		'key'         => 'recSTUDENTSROWC01',
		'name'        => 'Student C',
		'email'       => 'student.c@example.test',
		'state'       => WPCPM_Enrollment_States::SPAM,
		'closed_from' => WPCPM_Enrollment_States::REGISTERED,
		'institution' => $school_a,
		'start'       => '2026-09-15',
	),
	array( 'students' => 'recSTUDENTSROWC01' )
);

// Student D: made from a report row alone at School A: no Students row, so no roster row.
$id_d = enrollment(
	'private',
	14,
	array(
		'key'         => 'recREPORTSROWD001',
		'name'        => 'Student D',
		'email'       => 'student.d@example.test',
		'track'       => 'designer',
		'status'      => 'Designer Track',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'current'     => '1',
		'institution' => $school_a,
		'start'       => '2026-09-01',
	),
	array( 'reports' => 'recREPORTSROWD001' )
);

// Student E: paused at School B, no mentor, no tutor, no answers, no registration answers ever written.
$id_e = enrollment(
	'private',
	15,
	array(
		'key'         => 'recREPORTSROWE001',
		'name'        => 'Student E',
		'email'       => 'student.e@example.test',
		'track'       => 'developer',
		'status'      => 'Developer Track',
		'state'       => WPCPM_Enrollment_States::PAUSED,
		'current'     => '1',
		'institution' => $school_b,
		'start'       => '2025-09-01',
	),
	array(
		'students' => 'recSTUDENTSROWE01',
		'reports'  => 'recREPORTSROWE001',
	)
);

// Student F: removed, at School A.
$id_f = enrollment(
	$removed,
	16,
	array(
		'key'         => 'recREPORTSROWF001',
		'name'        => 'Student F',
		'email'       => 'student.f@example.test',
		'track'       => 'developer',
		'status'      => 'Developer Track',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'current'     => '1',
		'institution' => $school_a,
		'start'       => '2026-09-01',
	),
	array(
		'students' => 'recSTUDENTSROWF01',
		'reports'  => 'recREPORTSROWF001',
	)
);

$mid_a = mentor(
	'private',
	21,
	array(
		'key'         => $mentor_a,
		'state'       => WPCPM_Mentor_Records::ACTIVE,
		'name'        => 'Mentor A',
		'email'       => 'mentor.a@example.test',
		'profile'     => 'mentor-one',
		'country'     => 'recCOUNTRYA000001',
		'languages'   => array( 'English' ),
		'expertise'   => array( 'Polyglots' ),
		'sponsorship' => array(
			'Sponsored'                                    => 'Yes',
			'Wants to be in the looking for sponsors list' => 'No',
		),
		'hours'       => '4',
		'answers'     => array( WPCPM_People_Fill::COLUMNS['mentors']['anything_else'] => $free_text ),
		'application' => 0,
		'help_desk'   => 'https://help.example.test/m',
		'since'       => 1736899200,
	)
);

$mid_b = mentor(
	'private',
	22,
	array(
		'key'     => $mentor_b,
		'state'   => WPCPM_Mentor_Records::INACTIVE,
		'name'    => 'Mentor B',
		'email'   => 'mentor.b@example.test',
		'country' => 'recCOUNTRYB000001',
		'since'   => 1725148800,
	)
);

// Mentor B's older record, removed: an account whose record was removed may hold a new one (item 14).
mentor(
	$removed,
	0,
	array(
		'key'   => 'recMENTORB0000OLD',
		'state' => WPCPM_Mentor_Records::ACTIVE,
		'name'  => 'Mentor B',
		'email' => 'mentor.b@example.test',
	)
);

echo "-- the public face\n";

$class = new ReflectionClass( 'WPCPM_People_Views' );

$methods = array();
foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$methods[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
}
sort( $methods );
ck( 'the public methods are 4.8\'s fourteen, 4.9\'s six, the mentors\' half of the list alone, the clearing of an account that holds no record, the batch of many changes, the whole rebuild with its pass, the count of the accounts a whole rebuild would clear, and the five listeners and the shutdown try that WordPress calls', $methods, array( 'account_keys_for', 'batch', 'build_list', 'catch_up', 'clear_account_keys', 'command', 'directory', 'init', 'list_view', 'mentees_for', 'mentor_card_for', 'mentor_rows', 'on_enrollment_changed', 'on_enrollment_made', 'on_enrollment_moved', 'on_mentor_rec_changed', 'rebuild_all', 'rebuild_person', 'rebuild_whole', 'retry_at_shutdown', 'roster_rows_for', 'rosters', 'sponsorship', 'to_clear', 'update_list_row', 'write_account_keys', 'write_directory', 'write_list', 'write_mentees', 'write_rosters', 'write_stamps' ) );
/**
 * A reflected type as PHP 8 writes it, '' for none. Its own string form is deprecated on PHP 7.4,
 * where it also leaves out the "?" of a type that takes null.
 */
function type_text( $type ) {
	if ( null === $type ) {
		return '';
	}
	$name = $type->getName();
	return ( $type->allowsNull() && 'null' !== $name && 'mixed' !== $name ? '?' : '' ) . $name;
}

$person_signatures = array();
foreach ( array( 'init', 'rebuild_person', 'update_list_row' ) as $name ) {
	$params = array();
	foreach ( $class->hasMethod( $name ) ? $class->getMethod( $name )->getParameters() : array() as $param ) {
		$params[] = ( $param->getType() ? type_text( $param->getType() ) . ' ' : '' ) . '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
	}
	$person_signatures[ $name ] = array( $params, $class->hasMethod( $name ) ? type_text( $class->getMethod( $name )->getReturnType() ) : 'no such method' );
}
ck( '4.9\'s init(), rebuild_person() and update_list_row() take 4.9\'s parameters', $person_signatures, array( 'init' => array( array(), 'void' ), 'rebuild_person' => array( array( '$key', "array \$before = array (\n)" ), '' ), 'update_list_row' => array( array( '$key' ), 'bool' ) ) );
foreach ( array( 'rebuild_all', 'write_stamps' ) as $name ) {
	$params = $class->hasMethod( $name ) ? $class->getMethod( $name )->getParameters() : array();
	ck( $name . '() takes one token that defaults to empty', count( $params ) === 1 && 'token' === $params[0]->getName() && $params[0]->isDefaultValueAvailable() ? $params[0]->getDefaultValue() : 'not so', '' );
}
$command_params = array();
foreach ( $class->hasMethod( 'command' ) ? $class->getMethod( 'command' )->getParameters() : array() as $param ) {
	$command_params[] = type_text( $param->getType() ) . ' $' . $param->getName();
}
$clear_params = array();
foreach ( $class->hasMethod( 'clear_account_keys' ) ? $class->getMethod( 'clear_account_keys' )->getParameters() : array() as $param ) {
	$clear_params[] = $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
}
ck( 'clear_account_keys() takes an account and a token that defaults to empty', $clear_params, array( 'user_id', 'token = \'\'' ) );
ck( 'command() takes the arguments and the flags, and answers nothing', array( $command_params, $class->hasMethod( 'command' ) ? type_text( $class->getMethod( 'command' )->getReturnType() ) : '' ), array( array( 'array $args', 'array $assoc_args' ), 'void' ) );

$constants = array();
foreach ( $class->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$constants[ $constant->getName() ] = $constant->getValue();
	}
}
ck( 'the public constants are 4.8\'s two', $constants, array( 'OPT_LIST' => 'wpcpm_people_list', 'FOR_SWITCH' => 'switch' ) );
ck( 'the class is final', $class->isFinal(), true );
ck( 'write_rosters() takes a token that defaults to empty', $class->getMethod( 'write_rosters' )->getParameters()[0]->getDefaultValue(), '' );
ck( 'roster_rows_for() takes one institution', $class->getMethod( 'roster_rows_for' )->getNumberOfParameters(), 1 );

foreach ( array( 'build_list', 'list_view', 'mentor_rows', 'rosters', 'roster_rows_for', 'mentees_for', 'mentor_card_for', 'account_keys_for', 'directory', 'sponsorship' ) as $name ) {
	ck( $name . '() answers an array', $class->hasMethod( $name ) ? type_text( $class->getMethod( $name )->getReturnType() ) : 'no such method', 'array' );
}

// 4.8's signatures of A12a: one argument each for the three builders of one subject, none for the two lists, and
// a token that defaults to empty for each writer. account_keys_for() gains `$profiles` (default true), the controller's
// ruling of A19's first fix round, point 9b, so the report of differences reads no profile cache.
foreach ( array( 'mentees_for' => array( 'mentor_key' ), 'mentor_card_for' => array( 'enrollment_key' ), 'account_keys_for' => array( 'user_id', 'profiles' ), 'directory' => array(), 'sponsorship' => array(), 'write_mentees' => array( 'mentor_user_id', 'token' ), 'write_account_keys' => array( 'user_id', 'token' ), 'write_directory' => array( 'token' ) ) as $name => $params ) {
	$names = array();
	foreach ( $class->hasMethod( $name ) ? $class->getMethod( $name )->getParameters() : array() as $param ) {
		$names[] = $param->getName();
	}
	ck( $name . '() takes 4.8\'s parameters', $names, $params );
}
foreach ( array( 'write_mentees', 'write_account_keys', 'write_directory' ) as $name ) {
	$params = $class->hasMethod( $name ) ? $class->getMethod( $name )->getParameters() : array();
	ck( $name . '()\'s token defaults to empty', $params && end( $params )->isDefaultValueAvailable() ? end( $params )->getDefaultValue() : 'none', '' );
}
ck( 'write_list() answers a bool', type_text( $class->getMethod( 'write_list' )->getReturnType() ), 'bool' );

// The columns the roster row reads off the record are the fill's own column names (WPCPM_People_Fill::COLUMNS).
$columns = WPCPM_People_Fill::COLUMNS;
foreach (
	array(
		'COLUMN_FIELD_OF_STUDY' => $columns['students']['field_of_study'],
		'COLUMN_IMPORT_KEY'     => $columns['students']['import_key'],
		'COLUMN_WEBSITE'        => $columns['reports']['website'],
		'COLUMN_TEAM'           => $columns['reports']['team'],
		'COLUMN_CHAT'           => $columns['reports']['chat'],
		'COLUMN_SPONSORED'      => $columns['mentors']['sponsored'],
		'COLUMN_SPONSOR_LIST'   => $columns['mentors']['sponsor_list'],
	) as $name => $column
) {
	$constant = $class->getReflectionConstant( $name );
	ck( $name . ' is private and the fill\'s column name', $constant && $constant->isPrivate() ? $constant->getValue() : null, $column );
}

echo "\n-- build_list(): narrow, live posts only, one query per post type\n";

queries_since();
$t0   = time();
$list = WPCPM_People_Views::build_list();
$t1   = time();
$made = queries_since();

ck( 'the list has built, enrollments and mentors, nothing else', array_keys( $list ), array( 'built', 'enrollments', 'mentors' ) );
ck( 'built is the time it was built', is_int( $list['built'] ) && $list['built'] >= $t0 && $list['built'] <= $t1, true );
ck( 'five enrollments, the removed one left out, keyed by key, in post order', array_keys( $list['enrollments'] ), array( 'recREPORTSROWA001', 'recREPORTSROWB001', 'recSTUDENTSROWC01', 'recREPORTSROWD001', 'recREPORTSROWE001' ) );
ck( 'two mentors, the removed record left out', array_keys( $list['mentors'] ), array( $mentor_a, $mentor_b ) );

$enrollment_fields = array( 'key', 'post_id', 'user_id', 'name', 'email', 'username', 'track', 'state', 'institution', 'mentor', 'start', 'hours' );
$mentor_fields     = array( 'key', 'post_id', 'user_id', 'name', 'email', 'state', 'country', 'since' );

foreach ( $list['enrollments'] as $key => $row ) {
	ck( 'enrollment ' . $key . ' holds exactly the twelve fields of 4.8', array_keys( $row ), $enrollment_fields );
}

foreach ( $list['mentors'] as $key => $row ) {
	ck( 'mentor ' . $key . ' holds exactly the eight fields of 4.8', array_keys( $row ), $mentor_fields );
}

$forbidden = array( 'answers', 'note', 'notes', 'feedback', 'files', 'file', 'reason', 'tutor', 'access', 'accessibility', 'registration', 'help_desk', 'graduation', 'alumni', 'source', 'airtable', 'status' );
$leaked    = array();
foreach ( array_merge( array_values( $list['enrollments'] ), array_values( $list['mentors'] ) ) as $row ) {
	$leaked = array_merge( $leaked, array_values( array_intersect( array_keys( $row ), $forbidden ) ) );
}
ck( 'no answer, note, feedback, file, reason, tutor or accessibility key in any row', $leaked, array() );

$flat = serialize( $list );
ck( 'no free text answer anywhere in the list', false === strpos( $flat, $free_text ), true );
ck( 'no accessibility disclosure anywhere in the list', false === strpos( $flat, $access_text ), true );
ck( 'no file name anywhere in the list (item 41)', false === strpos( $flat, $file_name ), true );
ck( 'no reason anywhere in the list', false === strpos( $flat, $reason_text ), true );
ck( 'no feedback answer anywhere in the list', false === strpos( $flat, $note_text ), true );
ck( 'no tutor anywhere in the list', false === strpos( $flat, 'Tutor A' ), true );

ck(
	'Student A\'s row is the record\'s, post ID and author as integers',
	$list['enrollments']['recREPORTSROWA001'],
	array(
		'key'         => 'recREPORTSROWA001',
		'post_id'     => $id_a,
		'user_id'     => 11,
		'name'        => 'Student A',
		'email'       => 'student.a@example.test',
		'username'    => 'studenta',
		'track'       => 'developer',
		'state'       => 'enrolled',
		'institution' => $school_a,
		'mentor'      => $mentor_a,
		'start'       => '2026-09-01',
		'hours'       => '12.5',
	)
);
ck(
	'Student C, held by address, has author 0 and empty fields as \'\' (item 36)',
	$list['enrollments']['recSTUDENTSROWC01'],
	array(
		'key'         => 'recSTUDENTSROWC01',
		'post_id'     => $id_c,
		'user_id'     => 0,
		'name'        => 'Student C',
		'email'       => 'student.c@example.test',
		'username'    => '',
		'track'       => '',
		'state'       => 'spam',
		'institution' => $school_a,
		'mentor'      => '',
		'start'       => '2026-09-15',
		'hours'       => '',
	)
);
ck(
	'Mentor A\'s row is the record\'s',
	$list['mentors'][ $mentor_a ],
	array(
		'key'     => $mentor_a,
		'post_id' => $mid_a,
		'user_id' => 21,
		'name'    => 'Mentor A',
		'email'   => 'mentor.a@example.test',
		'state'   => 'active',
		'country' => 'recCOUNTRYA000001',
		'since'   => '1736899200',
	)
);
ck( 'an inactive mentor is listed too, with its state', $list['mentors'][ $mentor_b ]['state'], 'inactive' );

ck( 'two queries: one of every enrollment, one of every mentor record', count( $made ), 2 );
ck( 'the first is every enrollment', isset( $made[0]['post_type'] ) ? $made[0]['post_type'] : '', WPCPM_Enrollments::POST_TYPE );
ck( 'the second is every mentor record', isset( $made[1]['post_type'] ) ? $made[1]['post_type'] : '', WPCPM_Mentor_Records::POST_TYPE );

$named = array();
foreach ( $made as $query ) {
	$named[] = array(
		'statuses' => isset( $query['post_status'] ) ? $query['post_status'] : 'none named',
		'every'    => isset( $query['numberposts'] ) ? (int) $query['numberposts'] : 0,
		'narrowed' => array_values( array_intersect( array_keys( $query ), array( 'author', 'author__in', 'meta_key', 'meta_value', 'title', 'meta_query' ) ) ),
		'meta'     => ! empty( $query['update_post_meta_cache'] ),
		'ids'      => isset( $query['fields'] ) && 'ids' === $query['fields'],
	);
}
$expected_query = array(
	'statuses' => array( 'private' ),
	'every'    => -1,
	'narrowed' => array(),
	'meta'     => true,
	'ids'      => false,
);
ck( 'each names the read status alone, asks for every post, narrows by no person and primes the post and meta caches (items 32, 44)', $named, array( $expected_query, $expected_query ) );

echo "\n-- the queries do not grow with the rows (item 44)\n";

$bulk = array();
for ( $i = 1; $i <= 20; $i++ ) {
	$bulk[] = enrollment(
		'private',
		100 + $i,
		array(
			'key'         => sprintf( 'recBULKROW%07d', $i ),
			'name'        => 'Student D',
			'email'       => sprintf( 'student.d%02d@example.test', $i ),
			'status'      => 'Developer Track',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'current'     => '1',
			'institution' => $school_b,
			'start'       => '2026-09-01',
		),
		array(
			'students' => sprintf( 'recBULKSTD%07d', $i ),
			'reports'  => sprintf( 'recBULKROW%07d', $i ),
		)
	);
}

queries_since();
$wide = WPCPM_People_Views::build_list();
ck( 'twenty more enrollments are listed', count( $wide['enrollments'] ), 25 );
ck( 'and the build still makes two queries', count( queries_since() ), 2 );

WPCPM_People_Views::rosters();
ck( 'rosters() right after, in the same request, makes no query: one scan per request', count( queries_since() ), 0 );

posts_changed();
WPCPM_People_Views::rosters();
ck( 'a fresh rosters() makes two queries over the same rows', count( queries_since() ), 2 );

posts_changed();
WPCPM_People_Views::roster_rows_for( $school_b );
ck( 'a fresh roster_rows_for() makes two queries too', count( queries_since() ), 2 );

// The bulk rows go: the checks below read the six of the fixture.
foreach ( $bulk as $bulk_id ) {
	unset( $GLOBALS['posts'][ $bulk_id ], $GLOBALS['pmeta'][ $bulk_id ] );
}
posts_changed();

$source = (string) file_get_contents( $views_file );
// Item 44: the lists are built from the two queries alone. The lookups of one person are called by
// records_of() only, which is for one person (behind account_keys_for() and the waiting-to-graduate stamp of one
// person's rebuild), and by no other method, by_email() by none.
$per_person = array();
foreach ( preg_split( '/\n\t(?=(?:public|private) static function )/', $source ) as $chunk ) {
	if ( preg_match( '/^(?:public|private) static function (\w+)/', $chunk, $m ) && preg_match( '/::(by_person|by_email|current_of)\s*\(/', $chunk ) ) {
		$per_person[] = $m[1];
	}
}
ck( 'only records_of() calls a per-person lookup (by_person, current_of), and nothing calls by_email', $per_person, array( 'records_of' ) );
ck( 'by_email() is called nowhere', preg_match( '/::by_email\s*\(/', $source ), 0 );
ck( 'the source counts no notes per row (item 22)', preg_match( '/count_for\s*\(/', $source ), 0 );
ck( 'the source never names the status any', preg_match( "/'any'/", $source ), 0 );
ck( 'the source prints nothing (items 41, 45)', preg_match( '/\b(echo|print|printf|esc_html_e|_e)\b\s*[\(\'"]/', $source ), 0 );
ck( 'the setting is asked of WPCPM_People::on_site() directly, through no call_user_func() (plan section 11, hand-overs)', array( preg_match( '/return\s+WPCPM_People::on_site\(\s*\)\s*;/', $source ), preg_match( '/call_user_func\(\s*array\(\s*\'WPCPM_People\'/', $source ) ), array( 1, 0 ) );

echo "\n-- write_list() and list_view()\n";

$GLOBALS['opts']       = array();
$GLOBALS['opt_writes'] = array();

ck( 'write_list() answers true', WPCPM_People_Views::write_list(), true );
ck( 'it writes wpcpm_people_list once, with autoload off', $GLOBALS['opt_writes'], array( array( 'wpcpm_people_list', false ) ) );

$stored = get_option( WPCPM_People_Views::OPT_LIST );
ck( 'the stored list is the built one', isset( $stored['enrollments'], $stored['mentors'] ) ? array( $stored['enrollments'], $stored['mentors'] ) : null, array( $list['enrollments'], $list['mentors'] ) );
ck( 'the stored option holds no free text, disclosure or file name', false === strpos( serialize( $stored ), $free_text ) && false === strpos( serialize( $stored ), $access_text ) && false === strpos( serialize( $stored ), $file_name ), true );

// Marked, so the read below can only be the stored one.
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]['built'] = 1;
queries_since();
$GLOBALS['opt_writes'] = array();
$read                  = WPCPM_People_Views::list_view();
ck( 'list_view() reads the stored list back', $read, $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
ck( 'reading the stored list queries nothing', count( queries_since() ), 0 );

unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
$built = WPCPM_People_Views::list_view();
ck( 'with none stored, list_view() builds', array( $built['enrollments'], $built['mentors'] ), array( $list['enrollments'], $list['mentors'] ) );
ck( 'and writes nothing', $GLOBALS['opt_writes'], array() );

$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = 'not a list';
ck( 'a stored value that is no list is built over, not answered', array_keys( WPCPM_People_Views::list_view() ), array( 'built', 'enrollments', 'mentors' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );

echo "\n-- roster_rows_for(): School A\n";

$rows_a = WPCPM_People_Views::roster_rows_for( $school_a );

ck( 'one row per enrollment with a Students row, keyed by the enrollment\'s key: Spam, the report row alone and the removed one have none', array_keys( $rows_a ), array( 'recREPORTSROWA001', 'recREPORTSROWB001' ) );

foreach ( $rows_a as $key => $row ) {
	ck( 'row ' . $key . ' holds exactly WPCPM_Roster_Index::KEYS, in order', array_keys( $row ), WPCPM_Roster_Index::KEYS );
	ck( 'row ' . $key . '\'s record_id is its key', $row['record_id'], $key );
}

ck( 'the enrolled one says its track, the stored track status (item 10)', $rows_a['recREPORTSROWA001']['status'], 'Developer Track' );
ck( 'the graduated one says Graduate', $rows_a['recREPORTSROWB001']['status'], 'Graduate' );

ck(
	'Student A\'s row is computed from the record, field for field',
	$rows_a['recREPORTSROWA001'],
	array(
		'record_id'      => 'recREPORTSROWA001',
		'name'           => 'Student A',
		'email'          => 'student.a@example.test',
		'email_key'      => 'student.a@example.test',
		'status'         => 'Developer Track',
		'institution'    => $school_a,
		'start'          => '2026-09-01',
		'end'            => '2027-01-31',
		'has_mentor'     => true,
		'username'       => 'studenta',
		'field_of_study' => 'Computer science',
		'tutor'          => 'Tutor A',
		'mentor_name'    => 'Mentor A',
		'team'           => 'Polyglots',
		'website'        => 'https://student-a.example.test',
		'hours'          => '12.5',
		'import_key'     => 'import-a',
		'reports'        => array( 'recREPORTSROWA001' ),
		'user_id'        => 11,
		'touched'        => 0,
	)
);

$flat_rows = serialize( $rows_a );
ck( 'no free text answer, disclosure, file name, reason or feedback in the roster rows', false === strpos( $flat_rows, $free_text ) && false === strpos( $flat_rows, $access_text ) && false === strpos( $flat_rows, $file_name ) && false === strpos( $flat_rows, $reason_text ) && false === strpos( $flat_rows, $note_text ), true );
ck( 'the roster rows go through the index\'s clean() unchanged', WPCPM_Roster_Index::KEYS === array_keys( $rows_a['recREPORTSROWB001'] ) && is_bool( $rows_a['recREPORTSROWB001']['has_mentor'] ) && is_int( $rows_a['recREPORTSROWB001']['user_id'] ), true );
ck( 'Student B\'s mentor is named from Mentor B\'s record', $rows_a['recREPORTSROWB001']['mentor_name'], 'Mentor B' );

$rows_b = WPCPM_People_Views::roster_rows_for( $school_b );
ck( 'School B has Student E', array_keys( $rows_b ), array( 'recREPORTSROWE001' ) );
ck( 'a paused enrollment says Paused', $rows_b['recREPORTSROWE001']['status'], 'Paused' );
ck(
	'fields never written read as \'\', no mentor as false, the report row\'s ID kept (item 36)',
	array_intersect_key( $rows_b['recREPORTSROWE001'], array_flip( array( 'end', 'has_mentor', 'field_of_study', 'tutor', 'mentor_name', 'team', 'website', 'hours', 'import_key', 'reports' ) ) ),
	array(
		'end'            => '',
		'has_mentor'     => false,
		'field_of_study' => '',
		'tutor'          => '',
		'mentor_name'    => '',
		'team'           => '',
		'website'        => '',
		'hours'          => '',
		'import_key'     => '',
		'reports'        => array( 'recREPORTSROWE001' ),
	)
);

ck( 'a school with no rows has none', WPCPM_People_Views::roster_rows_for( 'recSCHOOLC0000001' ), array() );
ck( 'a value that is no record ID has none', WPCPM_People_Views::roster_rows_for( 'School A' ), array() );

// The words come from the record: an enrolled enrollment with no stored track status is named by the track it holds, and
// one that holds no track says '' honestly (item 10).
$GLOBALS['pmeta'][ $id_a ][ WPCPM_Enrollments::META_STATUS ] = array( '' );
posts_changed();
ck( 'an enrolled one with no stored track status says the track the record holds', WPCPM_People_Views::roster_rows_for( $school_a )['recREPORTSROWA001']['status'], 'Developer Track' );
$track_of_a = $GLOBALS['pmeta'][ $id_a ][ WPCPM_Enrollments::META_TRACK ];
$GLOBALS['pmeta'][ $id_a ][ WPCPM_Enrollments::META_TRACK ] = array( '' );
posts_changed();
ck( 'an enrolled one with no stored track status and no track says \'\', inventing no track', WPCPM_People_Views::roster_rows_for( $school_a )['recREPORTSROWA001']['status'], '' );
$GLOBALS['pmeta'][ $id_a ][ WPCPM_Enrollments::META_TRACK ] = $track_of_a;
posts_changed();
$GLOBALS['pmeta'][ $id_a ][ WPCPM_Enrollments::META_STATUS ] = array( 'Developer Track' );
posts_changed();

echo "\n-- rosters()\n";

// Student E's earlier enrollment: dropped out, no school, and its author's account is gone (item 38).
$id_e_old = enrollment(
	'private',
	999,
	array(
		'key'         => 'recREPORTSROWE000',
		'name'        => 'Student E',
		'email'       => 'student.e@example.test',
		'track'       => 'developer',
		'status'      => 'Developer Track',
		'state'       => WPCPM_Enrollment_States::DROPPED_OUT,
		'closed_from' => WPCPM_Enrollment_States::ENROLLED,
		'reason'      => $reason_text,
		'start'       => '2025-02-01',
	),
	array(
		'students' => 'recSTUDENTSROWE00',
		'reports'  => 'recREPORTSROWE000',
	)
);

$GLOBALS['user_reads'] = array();
$after_gone            = WPCPM_People_Views::build_list();
ck( 'an enrollment whose author is no account any more is listed under that author ID (item 38)', isset( $after_gone['enrollments']['recREPORTSROWE000'] ) ? $after_gone['enrollments']['recREPORTSROWE000']['user_id'] : null, 999 );
ck( 'and the build goes on: every other row is still there', count( $after_gone['enrollments'] ), 6 );

$rosters = WPCPM_People_Views::rosters();
ck( 'nothing here asks whether an account exists', $GLOBALS['user_reads'], array() );

ck( 'rosters() gives by_institution, unlinked and counts', array_keys( $rosters ), array( 'by_institution', 'unlinked', 'counts' ) );
ck( 'by_institution holds the two schools', array_keys( $rosters['by_institution'] ), array( $school_a, $school_b ) );
ck( 'School A\'s rows are roster_rows_for()\'s', $rosters['by_institution'][ $school_a ], WPCPM_People_Views::roster_rows_for( $school_a ) );
ck( 'School B\'s rows are roster_rows_for()\'s', $rosters['by_institution'][ $school_b ], WPCPM_People_Views::roster_rows_for( $school_b ) );
ck( 'the row with no school is apart, keyed by its enrollment\'s key', array_keys( $rosters['unlinked'] ), array( 'recREPORTSROWE000' ) );
ck( 'it says Dropped out, under the author ID it carries', array( $rosters['unlinked']['recREPORTSROWE000']['status'], $rosters['unlinked']['recREPORTSROWE000']['user_id'], $rosters['unlinked']['recREPORTSROWE000']['institution'] ), array( 'Dropped out', 999, '' ) );

$expected_counts = array();
foreach ( $rosters['by_institution'] as $institution => $rows ) {
	$keys = array();
	foreach ( $rows as $row ) {
		$keys[ WPCPM_Cohort::key( $row['start'] ) ] = true;
	}
	$keys = array_keys( $keys );
	usort( $keys, array( 'WPCPM_Cohort', 'compare' ) );
	foreach ( $keys as $key ) {
		$expected_counts[ $institution ][ $key ] = WPCPM_Cohort::participation( $rows, $key );
	}
}
ck( 'the counts equal WPCPM_Cohort::participation() of each school\'s rows per cohort key, in cohort order', $rosters['counts'], $expected_counts );
ck( 'School A has two cohorts, the earlier first', array_keys( $rosters['counts'][ $school_a ] ), array( '2026-H1', '2026-H2' ) );
ck( 'School A\'s spring: one signed up, one graduated', array( $rosters['counts'][ $school_a ]['2026-H1']['signed_up'], $rosters['counts'][ $school_a ]['2026-H1']['graduated'] ), array( 1, 1 ) );
ck( 'School A\'s autumn: one signed up, active (the Spam one counted nowhere)', array( $rosters['counts'][ $school_a ]['2026-H2']['signed_up'], $rosters['counts'][ $school_a ]['2026-H2']['active'] ), array( 1, 1 ) );
ck( 'School B: one paused student, counted active', array( $rosters['counts'][ $school_b ]['2025-H2']['signed_up'], $rosters['counts'][ $school_b ]['2025-H2']['active'] ), array( 1, 1 ) );
ck( 'no counts for the rows with no school', isset( $rosters['counts'][''] ), false );

echo "\n-- write_rosters(): refused while the setting is off\n";

$reconciliation = array(
	'students_without_reports' => array( 'Developer Track' => 2 ),
	'reports_without_students' => array(),
	'status_disagreements'     => 3,
	'no_institution'           => 1,
);

$GLOBALS['opts']       = array(
	WPCPM_Roster_Index::OPT_COUNTS => array(
		'v'              => WPCPM_Roster_Index::VERSION,
		'read'           => 1700000000,
		'institutions'   => array(
			$school_a => array(),
			$school_b => array(),
		),
		'reconciliation' => $reconciliation,
	),
);
$GLOBALS['opt_writes'] = array();

$refused = WPCPM_People_Views::write_rosters();
ck( 'with the setting off, write_rosters() answers wpcpm_people_views_off', is_wp_error( $refused ) ? $refused->get_error_code() : $refused, 'wpcpm_people_views_off' );
ck( 'with its sentence', is_wp_error( $refused ) ? $refused->get_error_message() : '', 'The site does not keep the students\' and mentors\' record yet, so the views were not written.' );
ck( 'and writes no option', $GLOBALS['opt_writes'], array() );

$wrong = WPCPM_People_Views::write_rosters( 'Switch' );
ck( 'a token that is not FOR_SWITCH is refused too', is_wp_error( $wrong ) ? $wrong->get_error_code() : $wrong, 'wpcpm_people_views_off' );
$not_a_string = WPCPM_People_Views::write_rosters( true );
ck( 'and true is no token', is_wp_error( $not_a_string ) ? $not_a_string->get_error_code() : $not_a_string, 'wpcpm_people_views_off' );
ck( 'still no option written', $GLOBALS['opt_writes'], array() );

echo "\n-- write_rosters(): with FOR_SWITCH\n";

$t0      = time();
$written = WPCPM_People_Views::write_rosters( WPCPM_People_Views::FOR_SWITCH );
$t1      = time();

ck( 'with FOR_SWITCH it answers true', $written, true );

$names = array();
foreach ( $GLOBALS['opt_writes'] as $write ) {
	$names[] = $write[0] . ( false === $write[1] ? '' : ' (autoloaded)' );
}
ck(
	'write_all() writes both schools\' rosters, the rows with no school and the counts, each with autoload off',
	$names,
	array( WPCPM_Roster_Index::option_name( $school_a ), WPCPM_Roster_Index::option_name( $school_b ), WPCPM_Roster_Index::OPT_UNLINKED, WPCPM_Roster_Index::OPT_COUNTS )
);

$roster_a = get_option( WPCPM_Roster_Index::option_name( $school_a ) );
$counts   = get_option( WPCPM_Roster_Index::OPT_COUNTS );
$unlinked = get_option( WPCPM_Roster_Index::OPT_UNLINKED );

ck( 'School A\'s option holds the computed rows', $roster_a['rows'], $rosters['by_institution'][ $school_a ] );
ck( 'School B\'s option holds the computed rows', get_option( WPCPM_Roster_Index::option_name( $school_b ) )['rows'], $rosters['by_institution'][ $school_b ] );
ck( 'the rows with no school are the computed ones', $unlinked['rows'], $rosters['unlinked'] );
ck( 'the counts are the computed ones', $counts['institutions'], $rosters['counts'] );
ck( 'the stored reconciliation is written back unchanged', $counts['reconciliation'], $reconciliation );
ck( 'the read time is now', $roster_a['read'] >= $t0 && $roster_a['read'] <= $t1 && $counts['read'] >= $t0 && $counts['read'] <= $t1, true );
ck( 'the roster index reads the rows back as written', WPCPM_Roster_Index::rows( $school_a ), $rosters['by_institution'][ $school_a ] );

echo "\n-- write_rosters(): with the setting on\n";

$GLOBALS['people_on_site'] = true;
$GLOBALS['opt_writes']     = array();
ck( 'with the setting on and no token it answers true', WPCPM_People_Views::write_rosters(), true );
ck( 'and writes the four options', count( $GLOBALS['opt_writes'] ), 4 );
$GLOBALS['people_on_site'] = false;

echo "\n-- a roster row says the status the base said, while the state still agrees\n";

$fixture     = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/students-table-fields.json' ), true );
$choices     = isset( $fixture['choices']['Status'] ) && is_array( $fixture['choices']['Status'] ) ? $fixture['choices']['Status'] : array();
$track_names = array_keys( WPCPM_Tracks::live() );
$school_d    = 'recSCHOOLD0000001';
$by_choice   = array();

ck( 'the fixture holds the Status choices', count( $choices ) > 10, true );

foreach ( array_merge( array( '' ), $choices ) as $i => $choice ) {
	$state = WPCPM_Enrollment_States::from_airtable( $choice, $track_names );

	// The cohort's name maps to no state and "Duplicated" makes no enrollment: the fill writes neither.
	if ( '' === $state || WPCPM_Enrollment_States::ARCHIVED === $state ) {
		continue;
	}

	$students = sprintf( 'recCHOICESTD%05d', $i );

	enrollment(
		'private',
		0,
		array(
			'key'         => $students,
			'name'        => 'Student A',
			'email'       => sprintf( 'student.a%02d@example.test', $i ),
			'status'      => $choice,
			'state'       => $state,
			'institution' => $school_d,
			'start'       => '2026-09-01',
		),
		array( 'students' => $students )
	);

	$by_choice[ $students ] = $choice;
}

ck( 'every choice but the cohort\'s name and Duplicated makes an enrollment', count( $by_choice ), count( $choices ) - 1 );

$rows_d = WPCPM_People_Views::roster_rows_for( $school_d );

foreach ( $by_choice as $students => $choice ) {
	if ( in_array( $choice, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
		ck( 'a row from "' . $choice . '" is kept out, as NEVER_SHOWN keeps it out', isset( $rows_d[ $students ] ), false );
		continue;
	}

	ck( 'a row from "' . ( '' === $choice ? 'an empty cell' : $choice ) . '" says it as written', isset( $rows_d[ $students ] ) ? $rows_d[ $students ]['status'] : null, $choice );
}

ck( 'an enrollment stored as "Developer Track" and since moved to paused says Paused', WPCPM_People_Views::roster_rows_for( $school_b )['recREPORTSROWE001']['status'], 'Paused' );

$school_e = 'recSCHOOLE0000001';
$three    = array(
	'recTHREESTD000001' => array( 'Interested', WPCPM_Enrollment_States::REGISTERED ),
	'recTHREESTD000002' => array( '', WPCPM_Enrollment_States::REGISTERED ),
	'recTHREESTD000003' => array( 'Developer Track', WPCPM_Enrollment_States::ENROLLED ),
);
$today    = array();

foreach ( $three as $students => $pair ) {
	enrollment(
		'private',
		0,
		array(
			'key'         => $students,
			'name'        => 'Student B',
			'email'       => strtolower( $students ) . '@example.test',
			'status'      => $pair[0],
			'state'       => $pair[1],
			'institution' => $school_e,
			'start'       => '2026-09-01',
		),
		array( 'students' => $students )
	);

	$today[] = array(
		'status' => $pair[0],
		'start'  => '2026-09-01',
	);
}

$counted = WPCPM_People_Views::rosters()['counts'];
ck( 'one Interested, one empty-cell and one Developer Track row count what participation() counts of the three statuses today', isset( $counted[ $school_e ]['2026-H2'] ) ? $counted[ $school_e ]['2026-H2'] : null, WPCPM_Cohort::participation( $today, '2026-H2' ) );
ck( 'that is two signed up: Interested is no enrollment', isset( $counted[ $school_e ]['2026-H2']['signed_up'] ) ? $counted[ $school_e ]['2026-H2']['signed_up'] : null, 2 );

posts_changed();
queries_since();
WPCPM_People_Views::rosters();
ck( 'the live tracks are read once per build, the queries still two', count( queries_since() ), 2 );

echo "\n-- nothing leaves the site\n";

ck( 'no email', $GLOBALS['mails'], array() );
ck( 'no post or post meta written, no option deleted', $GLOBALS['writes'], array() );
ck( 'no account read', $GLOBALS['user_reads'], array() );

/*
 * Task A12a: the copies a reader reads today, computed from the record, each in the shape the syncs write it,
 * and written only in site mode or for the switch.
 */

/**
 * The keys of an array literal in a source file, at its top level, in order: the shape a sync writes, read from the
 * code that writes it.
 *
 * @param string $file   A file under the plugin.
 * @param string $after  Text the literal comes after (a function's name).
 * @param string $marker The text that opens the literal, ending in `array(`.
 * @return string[]
 */
function wpcpm_test_literal_keys( $file, $after, $marker ) {
	$code  = (string) file_get_contents( WPCPM_PLUGIN_DIR . $file );
	$start = strpos( $code, $marker, (int) strpos( $code, $after ) );

	if ( false === $start ) {
		return array();
	}

	$tokens = token_get_all( '<?php ' . substr( $code, $start + strlen( $marker ) - 1 ) );
	$depth  = 0;
	$keys   = array();
	$last   = null;

	foreach ( $tokens as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG ), true ) ) {
			continue;
		}

		if ( '(' === $token ) {
			++$depth;
		} elseif ( ')' === $token ) {
			--$depth;

			if ( 0 === $depth ) {
				break;
			}
		} elseif ( 1 === $depth && is_array( $token ) && T_DOUBLE_ARROW === $token[0] && is_array( $last ) && T_CONSTANT_ENCAPSED_STRING === $last[0] ) {
			$keys[] = trim( $last[1], '\'"' );
		}

		$last = $token;
	}

	return $keys;
}

/**
 * The names a source line takes out of a row with `unset()`: `unset( $row['a'], $row['b'] )`.
 *
 * @param string $file  A file under the plugin.
 * @param string $after Text the line comes after.
 * @param string $var   The row's variable name, without `$`.
 * @return string[]
 */
function wpcpm_test_unset_keys( $file, $after, $var ) {
	$code = (string) file_get_contents( WPCPM_PLUGIN_DIR . $file );
	$code = substr( $code, (int) strpos( $code, $after ) );

	if ( ! preg_match( '/unset\(\s*(\$' . $var . '\[[^;]*)\);/', $code, $line ) ) {
		return array();
	}

	preg_match_all( '/\$' . $var . "\\['(\\w+)'\\]/", $line[1], $names );

	return $names[1];
}

echo "\n-- A12a: today's shapes, read from the code that writes them\n";

$mentee_keys = array_values(
	array_diff(
		wpcpm_test_literal_keys( 'includes/modules/class-wpcpm-mentors-sync.php', 'function phase_reports', '$row = array(' ),
		wpcpm_test_unset_keys( 'includes/modules/class-wpcpm-mentors-sync.php', 'function phase_assign', 'row' )
	)
);
ck(
	'a mentee row as the mentors sync writes it: the row of phase_reports() less what phase_assign() takes out',
	$mentee_keys,
	array( 'record_id', 'name', 'email', 'status', 'is_past', 'start', 'end', 'institution', 'profile', 'username', 'slack', 'team', 'website', 'hours', 'link', 'tutor', 'field_of_study', 'accessibility' )
);

$program_keys   = array_values(
	array_diff(
		wpcpm_test_literal_keys( 'includes/modules/class-wpcpm-students-sync.php', 'function phase_reports', "\$state['students'][] = array(" ),
		wpcpm_test_unset_keys( 'includes/modules/class-wpcpm-students-sync.php', 'function phase_provision', 'program' )
	)
);
$program_keys[] = 'institution_source';
ck(
	'a program row as the students sync writes it: the student of phase_reports() less what phase_provision() takes out, and institution_source',
	$program_keys,
	array( 'record_id', 'name', 'email', 'program', 'is_past', 'start', 'end', 'institution', 'profile', 'username', 'slack', 'team', 'website', 'hours', 'link', 'tutor', 'field_of_study', 'accessibility', 'report_files', 'institution_source' )
);
ck( 'the students sync adds institution_source to the row it writes', 1 === preg_match( "/\\\$program\\['institution_source'\\]\\s*=/", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php' ) ), true );

$card_keys = wpcpm_test_literal_keys( 'includes/modules/class-wpcpm-students-sync.php', 'function phase_mentors', '$card = array(' );
ck( 'a mentor card as the students sync writes it', $card_keys, array( 'record_id', 'name', 'email', 'username', 'profile', 'slack', 'jobline', 'location', 'website', 'website_label', 'github', 'teams', 'avatar' ) );

// The rows the record's two lists are compared with are made by the sync's own functions from the cells the Mentors
// table holds for Mentor A.
$fields  = WPCPM_Mentors_Sync::fields();
$cells_a = array(
	$fields['mentor_name']          => 'Mentor A',
	$fields['mentor_profile']       => 'mentor-one',
	$fields['mentor_email']         => 'mentor.a@example.test',
	$fields['mentor_country']       => array( 'recCOUNTRYA000001' ),
	$fields['mentor_languages']     => array( 'English' ),
	$fields['mentor_expertise']     => array( 'Polyglots' ),
	$fields['mentor_sponsored']     => 'Yes',
	$fields['mentor_wants_sponsor'] => 'No',
);
$today_directory   = WPCPM_Mentor_Directory::row(
	$cells_a,
	$fields,
	array(
		'country'   => array( 'recCOUNTRYA000001' => 'Country A' ),
		'languages' => array(),
	)
);
$today_sponsorship = WPCPM_Mentors_Sync::sponsorship_row( $cells_a, $fields, 21, 'Active' );

// What the record is read with: the stored lookups the sync resolves its links by, the countries map, and one
// WordPress.org profile the profile reader has cached.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array(
		$school_a => 'School A',
		$school_b => 'School B',
	),
	'teams'        => array(),
);
$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ]       = array(
	'v'    => WPCPM_Countries::VERSION,
	'read' => 1700000000,
	'rows' => array(
		'recCOUNTRYA000001' => array(
			'name'     => 'Country A',
			'manager'  => '',
			'email'    => '',
			'calendly' => '',
		),
	),
);

$profile_a = array(
	'username'      => 'mentor-one',
	'url'           => 'https://profiles.wordpress.org/mentor-one/',
	'name'          => 'Mentor A',
	'handle'        => '@mentor-one',
	'jobline'       => 'Developer at Example',
	'location'      => 'Example City',
	'joined'        => 'joined Sep 2014',
	'slack'         => 'mentor-one-chat',
	'website'       => 'https://mentor-a.example.test',
	'website_label' => 'mentor-a.example.test',
	'github'        => 'https://github.example.test/mentor-one',
	'teams'         => array( 'Polyglots' ),
	'avatar'        => 'https://example.test/avatar-a.png',
);
$GLOBALS['transients'][ WPCPM_WPorg_Profile::CACHE_PREFIX . md5( 'mentor-one' ) ] = $profile_a;

// Student A's earlier take, with Mentor A: dropped out; its team holds a backslash, so a writer that forgets
// wp_slash() loses it.
enrollment(
	'private',
	11,
	array(
		'key'         => 'recREPORTSROWA000',
		'name'        => 'Student A',
		'email'       => 'student.a@example.test',
		'username'    => 'studenta',
		'track'       => 'developer',
		'status'      => 'Developer Track',
		'state'       => WPCPM_Enrollment_States::DROPPED_OUT,
		'closed_from' => WPCPM_Enrollment_States::ENROLLED,
		'reason'      => $reason_text,
		'institution' => $school_a,
		'mentor'      => $mentor_a,
		'start'       => '2025-02-01',
		'end'         => '2025-06-30',
		'hours'       => '40',
		'answers'     => array( 'Main Contribution Team' => 'Docs\\Training' ),
	),
	array(
		'students' => 'recSTUDENTSROWA00',
		'reports'  => 'recREPORTSROWA000',
	)
);

// A removed enrollment with Mentor A, and a Spam one: neither is on the list (item 14; NEVER_SHOWN).
enrollment(
	$removed,
	16,
	array(
		'key'         => 'recREPORTSROWF002',
		'name'        => 'Student F',
		'email'       => 'student.f@example.test',
		'status'      => 'Developer Track',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'current'     => '1',
		'institution' => $school_a,
		'mentor'      => $mentor_a,
		'start'       => '2026-09-01',
	),
	array(
		'students' => 'recSTUDENTSROWF02',
		'reports'  => 'recREPORTSROWF002',
	)
);
enrollment(
	'private',
	0,
	array(
		'key'         => 'recSTUDENTSROWC02',
		'name'        => 'Student C',
		'email'       => 'student.c@example.test',
		'status'      => 'SPAM',
		'state'       => WPCPM_Enrollment_States::SPAM,
		'closed_from' => WPCPM_Enrollment_States::REGISTERED,
		'institution' => $school_a,
		'mentor'      => $mentor_a,
		'start'       => '2026-09-15',
	),
	array( 'students' => 'recSTUDENTSROWC02' )
);

// Student D's own registration, waiting for a decision: no school, no mentor, no track.
enrollment(
	'private',
	31,
	array(
		'key'      => 'recSTUDENTSROWD02',
		'name'     => 'Student D',
		'email'    => 'student.d@example.test',
		'username' => 'studentd',
		'status'   => 'Interested',
		'state'    => WPCPM_Enrollment_States::REGISTERED,
		'current'  => '1',
		'start'    => '2026-10-01',
	),
	array( 'students' => 'recSTUDENTSROWD02' )
);

// Three more with Mentor A whose statuses are on neither of the sync's lists: today's list holds none of them (item 70).
foreach (
	array(
		'recREPORTSROWN001' => array( 'Not moving forward', WPCPM_Enrollment_States::NOT_MOVING_FORWARD, '' ),
		'recREPORTSROWX001' => array( 'Fail', WPCPM_Enrollment_States::FAILED, '' ),
		'recREPORTSROWR001' => array( 'Interested', WPCPM_Enrollment_States::REGISTERED, '1' ),
	) as $key => $triple
) {
	enrollment(
		'private',
		0,
		array(
			'key'         => $key,
			'name'        => 'Student C',
			'email'       => strtolower( $key ) . '@example.test',
			'status'      => $triple[0],
			'state'       => $triple[1],
			'current'     => $triple[2],
			'institution' => $school_a,
			'mentor'      => $mentor_a,
			'start'       => '2026-09-01',
		),
		array( 'reports' => $key )
	);
}

// Mentor B, inactive, has a student waiting to graduate too: on the first list, so not past.
enrollment(
	'private',
	0,
	array(
		'key'         => 'recREPORTSROWP001',
		'name'        => 'Student E',
		'email'       => 'student.e.pending@example.test',
		'track'       => 'developer',
		'status'      => 'Pending graduation',
		'state'       => WPCPM_Enrollment_States::PENDING,
		'current'     => '1',
		'institution' => $school_b,
		'mentor'      => $mentor_b,
		'start'       => '2026-02-01',
		'end'         => '2026-12-31',
	),
	array( 'reports' => 'recREPORTSROWP001' )
);

// Which enrollment an account follows (item 71). Account 41: a newer registration on no list, and an older take
// that dropped out: the one on a list wins. Account 42: two past takes, the later start wins. Account 43: two past
// takes on one day, the greater key wins, as newest() breaks a tie by record ID.
foreach (
	array(
		array( 41, 'recREPORTSROWQ001', 'Interested', WPCPM_Enrollment_States::REGISTERED, '1', '2026-09-01' ),
		array( 41, 'recREPORTSROWQ000', 'Dropped out', WPCPM_Enrollment_States::DROPPED_OUT, '', '2026-02-01' ),
		array( 42, 'recREPORTSROWS000', 'Dropped out', WPCPM_Enrollment_States::DROPPED_OUT, '', '2026-02-01' ),
		array( 42, 'recREPORTSROWS001', 'Graduate', WPCPM_Enrollment_States::GRADUATED, '', '2025-02-01' ),
		array( 43, 'recREPORTSROWT002', 'Graduate', WPCPM_Enrollment_States::GRADUATED, '', '2025-09-01' ),
		array( 43, 'recREPORTSROWT001', 'Dropped out', WPCPM_Enrollment_States::DROPPED_OUT, '', '2025-09-01' ),
		array( 44, 'recREPORTSROWU001', 'Developer Track', WPCPM_Enrollment_States::ENROLLED, '1', '2026-09-01' ),
		array( 44, 'recREPORTSROWU000', 'Graduate', WPCPM_Enrollment_States::GRADUATED, '', '2025-02-01' ),
		array( 45, 'recREPORTSROWV001', 'Developer Track', WPCPM_Enrollment_States::ENROLLED, '1', '2026-09-01' ),
		array( 45, 'recREPORTSROWV002', 'Paused', WPCPM_Enrollment_States::PAUSED, '1', '2026-02-01' ),
		array( 46, 'recREPORTSROWW001', 'Dropped out', WPCPM_Enrollment_States::DROPPED_OUT, '', '2025-09-01' ),
		array( 46, 'recREPORTSROWW002', 'Graduate', WPCPM_Enrollment_States::GRADUATED, '', '' ),
	) as $take
) {
	enrollment(
		'private',
		$take[0],
		array(
			'key'         => $take[1],
			'name'        => 'Student F',
			'email'       => 'student.f' . $take[0] . '@example.test',
			'status'      => $take[2],
			'state'       => $take[3],
			'current'     => $take[4],
			'institution' => $school_b,
			'start'       => $take[5],
		),
		array(
			'reports'  => $take[1],
			'students' => 'recSTUDENTSROW' . substr( $take[1], 13, 1 ) . substr( $take[1], -2 ),
		)
	);
}

$GLOBALS['user_reads'] = array();

echo "\n-- the mentors sync's two status lists, read once (item 4 of fix round 2)\n";

ck( 'the views read the lists through WPCPM_Mentors_Sync::tracked_statuses() alone', array( 1 === preg_match( '/WPCPM_Mentors_Sync::tracked_statuses\(/', $source = (string) file_get_contents( $views_file ) ), $class->hasMethod( 'tracked' ), preg_match( "/'(student|past)_statuses'/", $source ) ), array( true, false, 0 ) );

echo "\n-- mentees_for(): a mentor's list, from one query of every enrollment\n";

posts_changed();
queries_since();
$list_a = WPCPM_People_Views::mentees_for( $mentor_a );
$made   = queries_since();

ck( 'Mentor A\'s list is a list, current first: the enrollment now, then the one dropped out', array_map( static function ( $row ) { return $row['record_id']; }, $list_a ), array( 'recREPORTSROWA001', 'recREPORTSROWA000' ) );
ck( 'the list is numbered from 0, as the sync stores it', array_keys( $list_a ), array( 0, 1 ) );

foreach ( $list_a as $row ) {
	ck( 'row ' . $row['record_id'] . ' holds exactly today\'s keys, in order', array_keys( $row ), $mentee_keys );
}

ck(
	'the current row is computed from the record, field for field; link and accessibility \'\' (section 5, item 7)',
	$list_a[0],
	array(
		'record_id'      => 'recREPORTSROWA001',
		'name'           => 'Student A',
		'email'          => 'student.a@example.test',
		'status'         => 'Developer Track',
		'is_past'        => false,
		'start'          => '2026-09-01',
		'end'            => '2027-01-31',
		'institution'    => 'School A',
		'profile'        => '',
		'username'       => 'studenta',
		'slack'          => 'studenta-chat',
		'team'           => 'Polyglots',
		'website'        => 'https://student-a.example.test',
		'hours'          => '12.5',
		'link'           => '',
		'tutor'          => 'Tutor A',
		'field_of_study' => 'Computer science',
		'accessibility'  => '',
	)
);
ck(
	'the closed row is past, says the state\'s words, and keeps its backslash',
	$list_a[1],
	array(
		'record_id'      => 'recREPORTSROWA000',
		'name'           => 'Student A',
		'email'          => 'student.a@example.test',
		'status'         => 'Dropped out',
		'is_past'        => true,
		'start'          => '2025-02-01',
		'end'            => '2025-06-30',
		'institution'    => 'School A',
		'profile'        => '',
		'username'       => 'studenta',
		'slack'          => '',
		'team'           => 'Docs\\Training',
		'website'        => '',
		'hours'          => '40',
		'link'           => '',
		'tutor'          => '',
		'field_of_study' => '',
		'accessibility'  => '',
	)
);

$sorted = $list_a;
usort( $sorted, array( 'WPCPM_Mentors_Sync', 'compare_mentees' ) );
ck( 'the order is the sync\'s own compare_mentees()', $list_a, $sorted );

$flat_mentees = serialize( $list_a );
ck( 'no free text answer, disclosure, file name, reason or feedback in a mentee row', false === strpos( $flat_mentees, $free_text ) && false === strpos( $flat_mentees, $access_text ) && false === strpos( $flat_mentees, $file_name ) && false === strpos( $flat_mentees, $reason_text ) && false === strpos( $flat_mentees, $note_text ), true );

ck( 'Mentor A\'s list holds no enrollment whose status is on neither list: Not moving forward, Fail and Interested are on no list today (item 70)', array_values( array_intersect( array_map( static function ( $row ) { return $row['record_id']; }, $list_a ), array( 'recREPORTSROWN001', 'recREPORTSROWX001', 'recREPORTSROWR001', 'recSTUDENTSROWC02' ) ) ), array() );

$list_b = WPCPM_People_Views::mentees_for( $mentor_b );
ck( 'mentees_for() still computes inactive Mentor B\'s list, writing nothing: the student waiting to graduate, not past, then Student B, past; none of Mentor A\'s', array_map( static function ( $row ) { return array( $row['record_id'], $row['is_past'], $row['status'] ); }, $list_b ), array( array( 'recREPORTSROWP001', false, 'Pending graduation' ), array( 'recREPORTSROWB001', true, 'Graduate' ) ) );
ck( 'a key no enrollment names has an empty list', WPCPM_People_Views::mentees_for( 'recMENTORC0000001' ), array() );
ck( 'a value that is no mentor key has an empty list', WPCPM_People_Views::mentees_for( 'Mentor A' ), array() );
ck( 'and so has a key that is not a string', WPCPM_People_Views::mentees_for( array( $mentor_a ) ), array() );

ck( 'mentees_for() makes one query', count( $made ), 1 );
ck(
	'of every enrollment, at the read status, narrowed by no person, priming the meta cache (items 32, 44)',
	isset( $made[0] ) ? array( $made[0]['post_type'], $made[0]['post_status'], (int) $made[0]['numberposts'], array_values( array_intersect( array_keys( $made[0] ), array( 'author', 'author__in', 'meta_key', 'meta_value', 'meta_query' ) ) ), ! empty( $made[0]['update_post_meta_cache'] ) ) : null,
	array( WPCPM_Enrollments::POST_TYPE, array( 'private' ), -1, array(), true )
);

posts_changed();
queries_since();
for ( $i = 1; $i <= 110; $i++ ) {
	WPCPM_People_Views::mentees_for( 0 === $i % 2 ? $mentor_a : $mentor_b );
}
ck( '110 lists in one request make one scan of every enrollment (item 3)', count( queries_since() ), 1 );
update_post_meta( $id_a, WPCPM_Enrollments::META_HOURS, '13' );
array_pop( $GLOBALS['writes'] );
WPCPM_People_Views::mentees_for( $mentor_a );
WPCPM_People_Views::mentees_for( $mentor_a );
ck( 'a write to an enrollment\'s meta moves the posts cache, so the next list scans once more', count( queries_since() ), 1 );
WPCPM_People_Views::mentees_for( $mentor_a );
ck( 'and with no write the list scans no more', count( queries_since() ), 0 );

$bulk = array();
for ( $i = 1; $i <= 20; $i++ ) {
	$bulk[] = enrollment(
		'private',
		200 + $i,
		array(
			'key'         => sprintf( 'recBULKMNT%07d', $i ),
			'name'        => 'Student E',
			'email'       => sprintf( 'student.e%02d@example.test', $i ),
			'status'      => 'Developer Track',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'current'     => '1',
			'institution' => $school_b,
			'mentor'      => $mentor_a,
			'start'       => '2026-09-01',
		),
		array( 'reports' => sprintf( 'recBULKMNT%07d', $i ) )
	);
}
queries_since();
ck( 'twenty more students of Mentor A are on the list', count( WPCPM_People_Views::mentees_for( $mentor_a ) ), 22 );
ck( 'and the list still makes one query', count( queries_since() ), 1 );
foreach ( $bulk as $bulk_id ) {
	unset( $GLOBALS['posts'][ $bulk_id ], $GLOBALS['pmeta'][ $bulk_id ] );
}
posts_changed();

echo "\n-- mentor_card_for(): a student's mentor card\n";

queries_since();
$card_a = WPCPM_People_Views::mentor_card_for( 'recREPORTSROWA001' );
$made   = queries_since();

ck( 'Student A\'s card holds exactly the keys of wpcpm_student_mentor, in order', array_keys( $card_a ), $card_keys );
ck(
	'it is Mentor A\'s record, with the profile facts the profile reader has cached',
	$card_a,
	array(
		'record_id'     => $mentor_a,
		'name'          => 'Mentor A',
		'email'         => 'mentor.a@example.test',
		'username'      => 'mentor-one',
		'profile'       => 'https://profiles.wordpress.org/mentor-one/',
		'slack'         => 'mentor-one-chat',
		'jobline'       => 'Developer at Example',
		'location'      => 'Example City',
		'website'       => 'https://mentor-a.example.test',
		'website_label' => 'mentor-a.example.test',
		'github'        => 'https://github.example.test/mentor-one',
		'teams'         => array( 'Polyglots' ),
		'avatar'        => 'https://example.test/avatar-a.png',
	)
);
ck( 'two queries, each narrowed by a key: the enrollment, then its mentor record', array_map( static function ( $query ) { return array( $query['post_type'], isset( $query['meta_key'] ) ); }, $made ), array( array( WPCPM_Enrollments::POST_TYPE, true ), array( WPCPM_Mentor_Records::POST_TYPE, true ) ) );
ck( 'an old Students ID finds the same enrollment and the same card', WPCPM_People_Views::mentor_card_for( 'recSTUDENTSROWA01' ), $card_a );

ck(
	'a mentor with no profile and none cached: the record\'s name and address, every profile fact empty',
	WPCPM_People_Views::mentor_card_for( 'recREPORTSROWB001' ),
	array(
		'record_id'     => $mentor_b,
		'name'          => 'Mentor B',
		'email'         => 'mentor.b@example.test',
		'username'      => '',
		'profile'       => '',
		'slack'         => '',
		'jobline'       => '',
		'location'      => '',
		'website'       => '',
		'website_label' => '',
		'github'        => '',
		'teams'         => array(),
		'avatar'        => '',
	)
);
ck( 'an enrollment with no mentor has an empty card', WPCPM_People_Views::mentor_card_for( 'recREPORTSROWE001' ), array() );
ck( 'a key no enrollment holds has an empty card', WPCPM_People_Views::mentor_card_for( 'recREPORTSROWZ001' ), array() );
ck( 'a removed enrollment has none (item 14)', WPCPM_People_Views::mentor_card_for( 'recREPORTSROWF002' ), array() );
ck( 'a value that is no key has none', WPCPM_People_Views::mentor_card_for( 'Student A' ), array() );

$GLOBALS['pmeta'][ $id_d ][ WPCPM_Enrollments::META_MENTOR ] = array( 'recMENTORB0000OLD' );
posts_changed();
ck( 'a mentor whose record was removed gives an empty card (item 14)', WPCPM_People_Views::mentor_card_for( 'recREPORTSROWD001' ), array() );
unset( $GLOBALS['pmeta'][ $id_d ][ WPCPM_Enrollments::META_MENTOR ] );
posts_changed();

ck( 'no profile is fetched: the cache is read, never the network', $GLOBALS['fetches'], array() );

echo "\n-- account_keys_for(): a person's account keys\n";

$student_keys = array( 'wpcpm_student_record_id', 'wpcpm_student_program', 'wpcpm_student_mentor', 'wpcpm_student_course', 'wpcpm_student_institution', 'wpcpm_student_active' );
$mentor_keys  = array( 'wpcpm_mentor_record_id', 'wpcpm_mentor_active', 'wpcpm_mentee_count', 'wpcpm_mentee_past_count' );

// The students sync is not loaded here: its key names are read from its source.
$students_sync = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php' );
$sync_keys     = array();
foreach ( array( 'META_RECORD_ID', 'META_PROGRAM', 'META_MENTOR', 'META_COURSE', 'META_INSTITUTION', 'META_ACTIVE' ) as $constant ) {
	$sync_keys[] = preg_match( '/const ' . $constant . "\\s*=\\s*'([^']+)'/", $students_sync, $m ) ? $m[1] : '';
}
ck( 'the student keys are the students sync\'s own', $sync_keys, $student_keys );
ck( 'the mentor keys are the mentors sync\'s own', array( WPCPM_Mentors_Sync::META_RECORD_ID, WPCPM_Mentors_Sync::META_ACTIVE, WPCPM_Mentors_Sync::META_COUNT, WPCPM_Mentors_Sync::META_PAST_COUNT ), $mentor_keys );

queries_since();
$keys_a = WPCPM_People_Views::account_keys_for( 11 );
$made   = queries_since();

ck( 'Student A: the six student keys, in 4.8\'s order', array_keys( $keys_a ), $student_keys );
ck( 'the record ID is the current enrollment\'s key, not the older one\'s', $keys_a['wpcpm_student_record_id'], 'recREPORTSROWA001' );
ck( 'active is 1 while an enrollment is current', $keys_a['wpcpm_student_active'], 1 );
ck( 'the program row holds exactly today\'s keys, in order', array_keys( $keys_a['wpcpm_student_program'] ), $program_keys );
ck(
	'the program row is the current enrollment\'s, field for field',
	$keys_a['wpcpm_student_program'],
	array(
		'record_id'          => 'recREPORTSROWA001',
		'name'               => 'Student A',
		'email'              => 'student.a@example.test',
		'program'            => 'Developer Track',
		'is_past'            => false,
		'start'              => '2026-09-01',
		'end'                => '2027-01-31',
		'institution'        => 'School A',
		'profile'            => '',
		'username'           => 'studenta',
		'slack'              => 'studenta-chat',
		'team'               => 'Polyglots',
		'website'            => 'https://student-a.example.test',
		'hours'              => '12.5',
		'link'               => '',
		'tutor'              => 'Tutor A',
		'field_of_study'     => 'Computer science',
		'accessibility'      => '',
		'report_files'       => array( 'Screenshot' => 1 ),
		'institution_source' => 'students',
	)
);
ck( 'the mentor card is mentor_card_for()\'s of that enrollment', $keys_a['wpcpm_student_mentor'], $card_a );
ck( 'the course is the current enrollment\'s status, as remember_course() writes it', $keys_a['wpcpm_student_course'], 'Developer Track' );
ck( 'the institution is the school\'s record ID', $keys_a['wpcpm_student_institution'], $school_a );
ck( 'no free text answer, disclosure, file name, reason or feedback in the keys', false === strpos( serialize( $keys_a ), $free_text ) && false === strpos( serialize( $keys_a ), $access_text ) && false === strpos( serialize( $keys_a ), $file_name ) && false === strpos( serialize( $keys_a ), $reason_text ) && false === strpos( serialize( $keys_a ), $note_text ), true );

$narrowed = array();
foreach ( $made as $query ) {
	$narrowed[] = isset( $query['author'] ) || isset( $query['meta_key'] );
}
ck( 'three queries for one student, each narrowed by the person or a key: one by_person(), no list of everyone (item 3)', $narrowed, array( true, true, true ) );

$keys_b = WPCPM_People_Views::account_keys_for( 12 );
ck( 'a graduate with no current enrollment: the latest\'s key and 0', array( $keys_b['wpcpm_student_record_id'], $keys_b['wpcpm_student_active'] ), array( 'recREPORTSROWB001', 0 ) );
ck( 'its program row says Graduate and is past', array( $keys_b['wpcpm_student_program']['program'], $keys_b['wpcpm_student_program']['is_past'] ), array( 'Graduate', true ) );
ck( 'a past enrollment names no course: the key is left out and the stored course stays (item 5)', array_keys( $keys_b ), array( 'wpcpm_student_record_id', 'wpcpm_student_program', 'wpcpm_student_mentor', 'wpcpm_student_institution', 'wpcpm_student_active' ) );
ck( 'and Mentor B\'s card', $keys_b['wpcpm_student_mentor']['record_id'], $mentor_b );

$keys_e = WPCPM_People_Views::account_keys_for( 15 );
ck( 'a paused student is current, its row says Paused, it has no mentor card', array( $keys_e['wpcpm_student_active'], $keys_e['wpcpm_student_program']['program'], $keys_e['wpcpm_student_mentor'], $keys_e['wpcpm_student_institution'] ), array( 1, 'Paused', array(), $school_b ) );
ck( 'Paused names no course, as remember_course() keeps the stored one for a status on no track', isset( $keys_e['wpcpm_student_course'] ), false );

$keys_d = WPCPM_People_Views::account_keys_for( 31 );
ck( 'a registration with no school and no track: no course key, and the institution stamp answered \'\' (item 72)', array_keys( $keys_d ), array( 'wpcpm_student_record_id', 'wpcpm_student_program', 'wpcpm_student_mentor', 'wpcpm_student_institution', 'wpcpm_student_active' ) );
ck( 'a registered student is 0, on no list, as today (item 70); its row says the base\'s Interested', array( $keys_d['wpcpm_student_active'], $keys_d['wpcpm_student_institution'], $keys_d['wpcpm_student_program']['program'], $keys_d['wpcpm_student_program']['is_past'], $keys_d['wpcpm_student_program']['institution'], $keys_d['wpcpm_student_program']['institution_source'] ), array( 0, '', 'Interested', false, '', 'students' ) );

$keys_gone = WPCPM_People_Views::account_keys_for( 999 );
ck( 'an author that is no account any more is computed under the ID it carries (item 38)', array( $keys_gone['wpcpm_student_record_id'], $keys_gone['wpcpm_student_active'], $keys_gone['wpcpm_student_program']['program'], $keys_gone['wpcpm_student_institution'] ), array( 'recREPORTSROWE000', 0, 'Dropped out', '' ) );

$keys_q = WPCPM_People_Views::account_keys_for( 41 );
ck( 'an account follows its enrollment on a list over a newer, current one on none (item 71)', array( $keys_q['wpcpm_student_record_id'], $keys_q['wpcpm_student_active'], $keys_q['wpcpm_student_program']['program'], $keys_q['wpcpm_student_program']['is_past'] ), array( 'recREPORTSROWQ000', 0, 'Dropped out', true ) );
ck( 'with none on the first list, the newest by start date', WPCPM_People_Views::account_keys_for( 42 )['wpcpm_student_record_id'], 'recREPORTSROWS000' );
ck( 'two on one start date: the greater key, as newest() breaks a tie by record ID', WPCPM_People_Views::account_keys_for( 43 )['wpcpm_student_record_id'], 'recREPORTSROWT002' );
ck( 'an undated take never wins over a dated one (item 5)', WPCPM_People_Views::account_keys_for( 46 )['wpcpm_student_record_id'], 'recREPORTSROWW001' );

// The stamp rule (item 2): choose_report()'s first step.
$GLOBALS['umeta'][42]['wpcpm_student_record_id'] = 'recREPORTSROWS001';
ck( 'with none on the first list, the account keeps the stamped one on a list, older or not', WPCPM_People_Views::account_keys_for( 42 )['wpcpm_student_record_id'], 'recREPORTSROWS001' );
$GLOBALS['umeta'][45]['wpcpm_student_record_id'] = 'recSTUDENTSROWV02';
ck( 'a stamp found by an Airtable ID the enrollment came from, on the first list, is kept over a newer one', WPCPM_People_Views::account_keys_for( 45 )['wpcpm_student_record_id'], 'recREPORTSROWV002' );
$GLOBALS['umeta'][44]['wpcpm_student_record_id'] = 'recREPORTSROWU000';
ck( 'a stamped past take gives way to one on the first list', WPCPM_People_Views::account_keys_for( 44 )['wpcpm_student_record_id'], 'recREPORTSROWU001' );
$GLOBALS['umeta'][41]['wpcpm_student_record_id'] = 'recREPORTSROWQ001';
ck( 'a stamped enrollment on no list is not kept: item 71\'s order', WPCPM_People_Views::account_keys_for( 41 )['wpcpm_student_record_id'], 'recREPORTSROWQ000' );
$GLOBALS['umeta'][42]['wpcpm_student_record_id'] = 'recREPORTSROWZ999';
ck( 'a stamp no enrollment holds: item 71\'s order', WPCPM_People_Views::account_keys_for( 42 )['wpcpm_student_record_id'], 'recREPORTSROWS000' );
unset( $GLOBALS['umeta'][41], $GLOBALS['umeta'][42], $GLOBALS['umeta'][44], $GLOBALS['umeta'][45] );

$keys_ma = WPCPM_People_Views::account_keys_for( 21 );
ck(
	'Mentor A: the five mentor keys, the profile as provisioning writes it, the counts from the list',
	$keys_ma,
	array(
		'wpcpm_mentor_record_id'  => $mentor_a,
		'wpcpm_mentor_profile'    => 'mentor-one',
		'wpcpm_mentor_active'     => 1,
		'wpcpm_mentee_count'      => 1,
		'wpcpm_mentee_past_count' => 1,
	)
);
ck(
	'Mentor B, inactive: 0, no profile, and the counts mentees_for() computes',
	WPCPM_People_Views::account_keys_for( 22 ),
	array(
		'wpcpm_mentor_record_id'  => $mentor_b,
		'wpcpm_mentor_profile'    => '',
		'wpcpm_mentor_active'     => 0,
		'wpcpm_mentee_count'      => 1,
		'wpcpm_mentee_past_count' => 1,
	)
);
ck( 'an account with no enrollment and no mentor record has no keys', WPCPM_People_Views::account_keys_for( 77 ), array() );
ck( 'nobody\'s keys for 0', WPCPM_People_Views::account_keys_for( 0 ), array() );
ck( 'nor for a value that is no account ID', WPCPM_People_Views::account_keys_for( 'Student A' ), array() );
ck( 'the builders read nothing of an account but its stamp and its stored mentor card', array_values( array_diff( array_unique( $GLOBALS['user_reads'] ), array( 'get_user_meta wpcpm_student_record_id', 'get_user_meta wpcpm_student_mentor' ) ) ), array() );

// A card never loses its facts (item 74): with nothing cached for the mentor, the account's stored card for the same
// mentor lends its profile facts; a stored card of another mentor lends nothing; mentor_card_for() reads no account.
$cache_key = WPCPM_WPorg_Profile::CACHE_PREFIX . md5( 'mentor-one' );
unset( $GLOBALS['transients'][ $cache_key ] );
$GLOBALS['umeta'][11]['wpcpm_student_mentor'] = $card_a;
$GLOBALS['user_reads']                        = array();
$bare_card                                    = WPCPM_People_Views::mentor_card_for( 'recREPORTSROWA001' );
ck( 'with nothing cached, mentor_card_for() has the record\'s facts alone and reads no account', array( $bare_card['slack'], $bare_card['teams'], $GLOBALS['user_reads'] ), array( '', array(), array() ) );
ck( 'and account_keys_for() carries over the stored card\'s facts for the same mentor', WPCPM_People_Views::account_keys_for( 11 )['wpcpm_student_mentor'], $card_a );
$GLOBALS['umeta'][11]['wpcpm_student_mentor'] = array_merge( $card_a, array( 'record_id' => 'recMENTORC0000001' ) );
ck( 'a stored card of another mentor lends nothing', WPCPM_People_Views::account_keys_for( 11 )['wpcpm_student_mentor'], $bare_card );
$GLOBALS['umeta'][11]['wpcpm_student_mentor'] = $card_a;
$GLOBALS['transients'][ $cache_key ]          = array();
ck( 'a cached "no profile" lends nothing either, as the profile reader answers null for it (item 6)', WPCPM_People_Views::account_keys_for( 11 )['wpcpm_student_mentor'], $bare_card );
unset( $GLOBALS['umeta'][11] );
$GLOBALS['transients'][ $cache_key ] = $profile_a;
$GLOBALS['user_reads']               = array();

// The report of differences (plan task A19, its first fix round, point 9b) reads the card's record ID, name, address and
// username only, and must not touch the profile cache: core deletes an expired transient on read. With `$profiles`
// false, account_keys_for() builds the card without the profile reader's cache and lends nothing from the stored card.
$GLOBALS['umeta'][11]['wpcpm_student_mentor'] = $card_a;
$with_facts                                   = WPCPM_People_Views::account_keys_for( 11 );
$GLOBALS['transient_reads']                   = array();
$bare_keys                                    = WPCPM_People_Views::account_keys_for( 11, false );
$facts                                        = array( 'slack', 'jobline', 'location', 'website', 'website_label', 'github', 'teams', 'avatar' );
ck( 'account_keys_for( $id, false ) reads no transient', $GLOBALS['transient_reads'], array() );
ck( 'its card keeps the record ID, name, address, username and profile, with every profile fact empty', array( array_intersect_key( $bare_keys['wpcpm_student_mentor'], array_flip( array( 'record_id', 'name', 'email', 'username', 'profile' ) ) ) === array_intersect_key( $with_facts['wpcpm_student_mentor'], array_flip( array( 'record_id', 'name', 'email', 'username', 'profile' ) ) ), array_filter( array_intersect_key( $bare_keys['wpcpm_student_mentor'], array_flip( $facts ) ) ), '' !== $with_facts['wpcpm_student_mentor']['slack'] ), array( true, array(), true ) );
ck( 'and every other key is the default call\'s', array_diff_key( $bare_keys, array( 'wpcpm_student_mentor' => 1 ) ) === array_diff_key( $with_facts, array( 'wpcpm_student_mentor' => 1 ) ), true );
unset( $GLOBALS['umeta'][11] );
$GLOBALS['user_reads'] = array();

echo "\n-- directory() and sponsorship(): the mentors' two lists\n";

posts_changed();
queries_since();
$t0        = time();
$directory = WPCPM_People_Views::directory();
$t1        = time();
$made      = queries_since();

ck( 'the directory has the stored option\'s shape: v, read, rows', array_keys( $directory ), array( 'v', 'read', 'rows' ) );
ck( 'its version is the directory\'s', $directory['v'], WPCPM_Mentor_Directory::VERSION );
ck( 'read is now', $directory['read'] >= $t0 && $directory['read'] <= $t1, true );
ck( 'its rows are the active records alone, by key: Mentor B is inactive, the removed one gone', array_keys( $directory['rows'] ), array( $mentor_a ) );
ck( 'Mentor A\'s row is the one the directory makes of the same Mentors cells today', $directory['rows'][ $mentor_a ], $today_directory );
ck( 'one query, of every mentor record', array_map( static function ( $query ) { return array( $query['post_type'], $query['post_status'], (int) $query['numberposts'] ); }, $made ), array( array( WPCPM_Mentor_Records::POST_TYPE, array( 'private' ), -1 ) ) );

posts_changed();
queries_since();
$sponsorship = WPCPM_People_Views::sponsorship();
$made        = queries_since();

ck( 'the sponsorship has the stored option\'s shape: v 1, read, rows', array( array_keys( $sponsorship ), $sponsorship['v'] ), array( array( 'v', 'read', 'rows' ), 1 ) );
ck( 'its rows are the active records, by key, as the sync reads Active mentors only', array_keys( $sponsorship['rows'] ), array( $mentor_a ) );
ck( 'Mentor A\'s row is the one sponsorship_row() makes of the same cells today, types and all', $sponsorship['rows'][ $mentor_a ], $today_sponsorship );
ck( 'one query, of every mentor record', count( $made ), 1 );

$flat_lists = serialize( array( $directory, $sponsorship ) );
ck( 'no application answer or address in either list', false === strpos( $flat_lists, $free_text ) && false === strpos( $flat_lists, 'mentor.a@example.test' ), true );

echo "\n-- the three writers: refused while the setting is off\n";

$GLOBALS['umeta_writes']  = array();
$GLOBALS['umeta_deletes'] = array();
$GLOBALS['opt_writes']    = array();
$GLOBALS['users']         = array( 11, 12, 15, 21, 22, 23, 31, 77 );
$GLOBALS['umeta'][22]['wpcpm_mentees'] = array( array( 'record_id' => 'recREPORTSROWB001' ) );
$sentence                = 'The site does not keep the students\' and mentors\' record yet, so the views were not written.';

foreach (
	array(
		'write_mentees'      => array( 21 ),
		'write_account_keys' => array( 11 ),
		'write_directory'    => array(),
	) as $writer => $args
) {
	foreach ( array( 'no token' => null, 'Switch' => 'Switch', 'true' => true ) as $label => $token ) {
		$answer = call_user_func_array( array( 'WPCPM_People_Views', $writer ), null === $token ? $args : array_merge( $args, array( $token ) ) );
		ck( $writer . '() with ' . $label . ' answers wpcpm_people_views_off and its sentence', is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer, array( 'wpcpm_people_views_off', $sentence ) );
	}
}
ck( 'and none writes user meta', $GLOBALS['umeta_writes'], array() );
ck( 'or deletes any', $GLOBALS['umeta_deletes'], array() );
ck( 'or an option', $GLOBALS['opt_writes'], array() );
ck( 'or asks for an account first', $GLOBALS['user_reads'], array() );

echo "\n-- the three writers: with FOR_SWITCH\n";

$t0 = time();
ck( 'write_mentees() of Mentor A answers true', WPCPM_People_Views::write_mentees( 21, WPCPM_People_Views::FOR_SWITCH ), true );
$t1 = time();
ck( 'it writes the list, its two counts and its time, as the sync does', $GLOBALS['umeta_writes'], array( array( 21, 'wpcpm_mentees' ), array( 21, 'wpcpm_mentee_count' ), array( 21, 'wpcpm_mentee_past_count' ), array( 21, 'wpcpm_mentees_updated' ) ) );
ck( 'the list stored is mentees_for()\'s, its backslash kept: slashed for storage', $GLOBALS['umeta'][21]['wpcpm_mentees'], WPCPM_People_Views::mentees_for( $mentor_a ) );
ck( 'the counts are the list\'s', array( $GLOBALS['umeta'][21]['wpcpm_mentee_count'], $GLOBALS['umeta'][21]['wpcpm_mentee_past_count'] ), array( 1, 1 ) );
ck( 'the time is now', $GLOBALS['umeta'][21]['wpcpm_mentees_updated'] >= $t0 && $GLOBALS['umeta'][21]['wpcpm_mentees_updated'] <= $t1, true );

$GLOBALS['umeta_writes']  = array();
$GLOBALS['umeta_deletes'] = array();
ck( 'write_mentees() of inactive Mentor B answers true', WPCPM_People_Views::write_mentees( 22, WPCPM_People_Views::FOR_SWITCH ), true );
ck( 'it deletes the old list, as the revoke does: the list is what lets an account read a student\'s report', array( $GLOBALS['umeta_deletes'], isset( $GLOBALS['umeta'][22]['wpcpm_mentees'] ) ), array( array( array( 22, 'wpcpm_mentees' ) ), false ) );
ck( 'and writes the two counts computed and the time, no list', $GLOBALS['umeta_writes'], array( array( 22, 'wpcpm_mentee_count' ), array( 22, 'wpcpm_mentee_past_count' ), array( 22, 'wpcpm_mentees_updated' ) ) );
ck( 'the counts are those of the list mentees_for() still computes', array( $GLOBALS['umeta'][22]['wpcpm_mentee_count'], $GLOBALS['umeta'][22]['wpcpm_mentee_past_count'], count( WPCPM_People_Views::mentees_for( $mentor_b ) ) ), array( 1, 1, 2 ) );

$GLOBALS['umeta_writes']               = array();
$GLOBALS['umeta_deletes']              = array();
$GLOBALS['umeta'][11]['wpcpm_mentees'] = array( array( 'record_id' => 'recREPORTSROWA001' ) );
$no_record                             = WPCPM_People_Views::write_mentees( 11, WPCPM_People_Views::FOR_SWITCH );
ck( 'write_mentees() of an account with no mentor record answers wpcpm_people_views_no_mentor', is_wp_error( $no_record ) ? array( $no_record->get_error_code(), $no_record->get_error_message() ) : $no_record, array( 'wpcpm_people_views_no_mentor', 'That account holds no mentor record, so no list was written.' ) );
$no_account = WPCPM_People_Views::write_mentees( 88, WPCPM_People_Views::FOR_SWITCH );
ck( 'write_mentees() of an account that does not exist answers wpcpm_people_views_account', is_wp_error( $no_account ) ? array( $no_account->get_error_code(), $no_account->get_error_message() ) : $no_account, array( 'wpcpm_people_views_account', 'That account does not exist, so nothing was written to it.' ) );
ck( 'neither writes anything', $GLOBALS['umeta_writes'], array() );
ck( 'the account with no mentor record loses any list it held: the list fails closed', array( $GLOBALS['umeta_deletes'], isset( $GLOBALS['umeta'][11]['wpcpm_mentees'] ) ), array( array( array( 11, 'wpcpm_mentees' ) ), false ) );
unset( $GLOBALS['umeta'][11] );

// An active mentor with no students yet.
mentor(
	'private',
	23,
	array(
		'key'   => 'recMENTORC0000001',
		'state' => WPCPM_Mentor_Records::ACTIVE,
		'name'  => 'Mentor C',
		'email' => 'mentor.c@example.test',
	)
);
$GLOBALS['umeta_writes'] = array();
ck( 'an active mentor with no students: an empty list, 0 and 0', array( WPCPM_People_Views::write_mentees( 23, WPCPM_People_Views::FOR_SWITCH ), $GLOBALS['umeta'][23]['wpcpm_mentees'], $GLOBALS['umeta'][23]['wpcpm_mentee_count'], $GLOBALS['umeta'][23]['wpcpm_mentee_past_count'], WPCPM_People_Views::mentees_for( 'recMENTORC0000001' ) ), array( true, array(), 0, 0, array() ) );

foreach ( array( 11, 12, 21, 31 ) as $account ) {
	$GLOBALS['umeta_writes']  = array();
	$GLOBALS['umeta_deletes'] = array();
	unset( $GLOBALS['umeta'][ $account ] );
	$expected = WPCPM_People_Views::account_keys_for( $account );
	// An old stamp, which the write must take away when the enrollment names no school.
	$GLOBALS['umeta'][ $account ]['wpcpm_student_institution'] = $school_a;
	$t0       = time();
	$answer   = WPCPM_People_Views::write_account_keys( $account, WPCPM_People_Views::FOR_SWITCH );
	$t1       = time();
	$student  = isset( $expected['wpcpm_student_record_id'] );
	$updated  = isset( $GLOBALS['umeta'][ $account ]['wpcpm_student_updated'] ) ? $GLOBALS['umeta'][ $account ]['wpcpm_student_updated'] : null;
	unset( $GLOBALS['umeta'][ $account ]['wpcpm_student_updated'] );
	$written  = array();
	foreach ( $GLOBALS['umeta_writes'] as $write ) {
		$written[] = $write[1];
	}
	$stamp = isset( $expected['wpcpm_student_institution'] ) ? $expected['wpcpm_student_institution'] : null;
	$kept  = $expected;
	if ( '' === $stamp ) {
		unset( $kept['wpcpm_student_institution'] );
	}
	if ( null === $stamp ) {
		$kept['wpcpm_student_institution'] = $school_a;
	}
	ck( 'write_account_keys( ' . $account . ' ) answers true', $answer, true );
	ck( 'it writes the keys account_keys_for() answers, once each, an empty stamp never, then a student\'s time (item 7)', $written, array_merge( array_keys( array_diff_key( $expected, '' === $stamp ? array( 'wpcpm_student_institution' => true ) : array() ) ), $student ? array( 'wpcpm_student_updated' ) : array() ) );
	ck( 'the time is now for a student, and none for a mentor alone', $student ? is_int( $updated ) && $updated >= $t0 && $updated <= $t1 : null === $updated, true );
	$held = isset( $GLOBALS['umeta'][ $account ] ) ? $GLOBALS['umeta'][ $account ] : array();
	ksort( $held );
	ksort( $kept );
	ck( 'each with the value computed, an old stamp left only where no stamp is answered', $held, $kept );
	ck( 'it deletes the stamp when the school is \'\', and nothing else', $GLOBALS['umeta_deletes'], '' === $stamp ? array( array( $account, 'wpcpm_student_institution' ) ) : array() );
}

ck( 'Student D\'s old stamp is gone: an empty stamp fails open, so it is deleted (item 72)', isset( $GLOBALS['umeta'][31]['wpcpm_student_institution'] ), false );

$GLOBALS['umeta_writes'] = array();
$gone                    = WPCPM_People_Views::write_account_keys( 999, WPCPM_People_Views::FOR_SWITCH );
ck( 'an account that does not exist (item 38) answers wpcpm_people_views_account', is_wp_error( $gone ) ? array( $gone->get_error_code(), $gone->get_error_message() ) : $gone, array( 'wpcpm_people_views_account', 'That account does not exist, so nothing was written to it.' ) );
ck( 'and no user meta is written for it, though its keys are computed', array( $GLOBALS['umeta_writes'], isset( $GLOBALS['umeta'][999] ) ), array( array(), false ) );

ck( 'an account that holds nothing: true, nothing written', array( WPCPM_People_Views::write_account_keys( 77, WPCPM_People_Views::FOR_SWITCH ), $GLOBALS['umeta_writes'] ), array( true, array() ) );

$touched = array();
foreach ( $GLOBALS['umeta'] as $account => $meta ) {
	$touched = array_merge( $touched, array_keys( $meta ) );
}
$touched = array_values( array_unique( $touched ) );
sort( $touched );
$allowed = array_merge( $student_keys, $mentor_keys, array( 'wpcpm_mentor_profile', 'wpcpm_mentees', 'wpcpm_mentees_updated', 'wpcpm_student_updated' ) );
sort( $allowed );
ck( 'every key written is one the syncs write: no role, password, address or core field', array_values( array_diff( $touched, $allowed ) ), array() );

// The lists as they stand now, with the mentor added above.
$directory   = WPCPM_People_Views::directory();
$sponsorship = WPCPM_People_Views::sponsorship();
$t0          = time();
ck( 'write_directory() answers true', WPCPM_People_Views::write_directory( WPCPM_People_Views::FOR_SWITCH ), true );
$t1 = time();
ck( 'it writes the directory and the sponsorship, each with autoload off', $GLOBALS['opt_writes'], array( array( WPCPM_Mentor_Directory::OPTION, false ), array( WPCPM_Mentors_Sync::OPT_SPONSORSHIP, false ) ) );
$stored_directory   = get_option( WPCPM_Mentor_Directory::OPTION );
$stored_sponsorship = get_option( WPCPM_Mentors_Sync::OPT_SPONSORSHIP );
ck( 'the directory stored is directory()\'s', array( $stored_directory['v'], $stored_directory['rows'] ), array( $directory['v'], $directory['rows'] ) );
ck( 'the sponsorship stored is sponsorship()\'s', array( $stored_sponsorship['v'], $stored_sponsorship['rows'] ), array( $sponsorship['v'], $sponsorship['rows'] ) );
ck( 'each read time is now', $stored_directory['read'] >= $t0 && $stored_directory['read'] <= $t1 && $stored_sponsorship['read'] >= $t0 && $stored_sponsorship['read'] <= $t1, true );
ck( 'the directory\'s readers read it back as written', array_map( static function ( $row ) { unset( $row['sponsors'] ); return $row; }, (array) WPCPM_Mentor_Directory::rows() ), array_values( $directory['rows'] ) );
ck( 'the sync\'s own reader reads the sponsorship back', WPCPM_Mentors_Sync::sponsorship(), $sponsorship['rows'] );

echo "\n-- the three writers: with the setting on\n";

$GLOBALS['people_on_site'] = true;
$GLOBALS['umeta_writes']   = array();
$GLOBALS['opt_writes']     = array();
ck( 'write_mentees() with no token answers true', WPCPM_People_Views::write_mentees( 21 ), true );
ck( 'write_account_keys() with no token answers true', WPCPM_People_Views::write_account_keys( 11 ), true );
ck( 'write_directory() with no token answers true', WPCPM_People_Views::write_directory(), true );
ck( 'and each wrote: four list keys, six student keys and the time, two options', array( count( $GLOBALS['umeta_writes'] ), count( $GLOBALS['opt_writes'] ) ), array( 11, 2 ) );
$GLOBALS['people_on_site'] = false;

echo "\n-- A12a: nothing leaves the site\n";

ck( 'no email', $GLOBALS['mails'], array() );
ck( 'no post, post meta, role, account or transient written; no user meta or option deleted', $GLOBALS['writes'], array() );
ck( 'no profile fetched', $GLOBALS['fetches'], array() );
ck( 'the only account reads are the writers\' checks that the account exists, the stamp and the stored mentor card', array_values( array_diff( array_unique( $GLOBALS['user_reads'] ), array( 'get_user_meta wpcpm_student_record_id', 'get_user_meta wpcpm_student_mentor', 'get_userdata' ) ) ), array() );
$deleted = array_values( array_unique( $GLOBALS['deleted_user_keys'] ) );
sort( $deleted );
ck( 'no key but the institution stamp and a mentor\'s list was ever deleted (items 72, 73)', $deleted, array( 'wpcpm_mentees', 'wpcpm_student_institution' ) );

echo "\n-- the views read what the fill plans: rows through WPCPM_People_Fill::plan(), field for field\n";

/*
 * The agreement case (plan section 11, items 62, 84 and 109). No record here is made by hand: Airtable-shaped
 * rows, by the fill's own column names, go through the real `WPCPM_People_Fill::context()` and `plan()`, as the
 * fill's suite plans them, and each planned unit's `fields` is written into this suite's record store the way a
 * fill writes it (the post's author is the account, the Airtable rows one meta row each, `current` only for a
 * current one, every other field under its meta key). Then every view a reader reads is asserted field by field.
 *
 * Student G: a Students row and its report row, linked, both "Developer Track", at School A, with Mentor G. The
 * tutor cell is empty, so today's text is the "Tutors official" record IDs joined by ", " (item 84). The team is a
 * record ID the lookups name. Mentor G: Active, one linked country and one linked language that the context's
 * links name, two areas of expertise, sponsored. Each has an account, found by the stamp the syncs write.
 */
$agree_columns = WPCPM_People_Fill::COLUMNS;
$agree_s       = 'recAGREESTD000001';
$agree_r       = 'recAGREERPT000001';
$agree_m       = 'recAGREEMNT000001';
$agree_team    = 'recTEAMA000000001';
$agree_country = 'recCOUNTRYC000001';
$agree_lang    = 'recLANGUAGE000001';
$agree_tutors  = array( 'recTUTORA00000001', 'recTUTORB00000001' );
$agree_created = '2025-03-01T09:00:00.000Z';

// The site the context reads: the mentors sync's lookups (School A by name, the team by name), and two accounts
// stamped as the syncs stamp them.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array(
		$school_a => 'School A',
		$school_b => 'School B',
	),
	'teams'        => array( $agree_team => 'Polyglots' ),
);
$GLOBALS['users'][]                                  = 51;
$GLOBALS['users'][]                                  = 52;
$GLOBALS['user_emails'][51]                          = 'student.g@example.test';
$GLOBALS['user_emails'][52]                          = 'mentor.g@example.test';
$GLOBALS['user_roles'][51]                           = array( WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['user_roles'][52]                           = array( 'subscriber' );
$GLOBALS['umeta'][51][ WPCPM_Students_Sync::META_RECORD_ID ] = $agree_r;
$GLOBALS['umeta'][52][ WPCPM_Mentors_Sync::META_RECORD_ID ]  = $agree_m;

$agree_students_cells = array(
	$agree_columns['students']['name']            => 'Student G',
	$agree_columns['students']['email']           => 'student.g@example.test',
	$agree_columns['students']['username']        => 'https://profiles.wordpress.org/agree-one/',
	$agree_columns['students']['status']          => 'Developer Track',
	$agree_columns['students']['reports_link']    => array( $agree_r ),
	$agree_columns['students']['institution']     => array( $school_a ),
	$agree_columns['students']['tutors_official'] => $agree_tutors,
	$agree_columns['students']['start']           => '2026-09-01',
	$agree_columns['students']['end']             => '2027-01-31',
	$agree_columns['students']['field_of_study']  => 'Mathematics',
	$agree_columns['students']['import_key']      => 'import-g',
);
$agree_reports_cells  = array(
	$agree_columns['reports']['name']        => 'Student G',
	$agree_columns['reports']['email']       => 'student.g@example.test',
	$agree_columns['reports']['username']    => 'https://profiles.wordpress.org/agree-one/',
	$agree_columns['reports']['status']      => 'Developer Track',
	$agree_columns['reports']['institution'] => array( $school_a ),
	$agree_columns['reports']['mentor']      => array( $agree_m ),
	$agree_columns['reports']['start']       => '2026-09-01',
	$agree_columns['reports']['end']         => '2027-01-31',
	$agree_columns['reports']['hours']       => 42,
	$agree_columns['reports']['chat']        => 'studentg-chat',
	$agree_columns['reports']['website']     => 'https://student-g.example.test',
	$agree_columns['reports']['team']        => array( $agree_team ),
);
$agree_mentor_cells   = array(
	$agree_columns['mentors']['name']         => 'Mentor G',
	$agree_columns['mentors']['email']        => 'mentor.g@example.test',
	$agree_columns['mentors']['profile']      => 'mentor-two',
	$agree_columns['mentors']['status']       => 'Active',
	$agree_columns['mentors']['country']      => array( $agree_country ),
	$agree_columns['mentors']['languages']    => array( $agree_lang ),
	$agree_columns['mentors']['expertise']    => array( 'Polyglots', 'Training' ),
	$agree_columns['mentors']['sponsored']    => 'Yes',
	$agree_columns['mentors']['sponsor_list'] => 'No',
	$agree_columns['mentors']['hours']        => '3',
);
$agree_rows = array(
	'students' => array(
		$agree_s => array(
			'id'          => $agree_s,
			'createdTime' => $agree_created,
			'fields'      => $agree_students_cells,
		),
	),
	'reports'  => array(
		$agree_r => array(
			'id'          => $agree_r,
			'createdTime' => $agree_created,
			'fields'      => $agree_reports_cells,
		),
	),
	'feedback' => array(),
	'mentors'  => array(
		$agree_m => array(
			'id'          => $agree_m,
			'createdTime' => $agree_created,
			'fields'      => $agree_mentor_cells,
		),
	),
);

// As the fill's suite plans: the context `context()` reads from the site, the linked tables' names the run reads
// (item 96), its own encoder, and a stand-in sealer.
$agree_context           = array_merge(
	WPCPM_People_Fill::context( $agree_rows ),
	array(
		'links' => array(
			$agree_country => 'Country C',
			$agree_lang    => 'Language A',
		),
	)
);
$agree_context['encode'] = 'json_encode';
$agree_plan              = WPCPM_People_Fill::plan(
	$agree_rows,
	$agree_context,
	static function ( $code ) {
		return 'sealed:' . strrev( (string) $code );
	}
);

ck( 'the plan places one enrollment and one mentor record, and lists no problem', array( array_keys( $agree_plan['enrollments'] ), array_keys( $agree_plan['mentors'] ), $agree_plan['problems'] ), array( array( $agree_r ), array( $agree_m ), array() ) );
ck( 'each on the account its stamp names', array( $agree_plan['enrollments'][ $agree_r ]['user_id'], $agree_plan['mentors'][ $agree_m ]['user_id'] ), array( 51, 52 ) );

$agree_e_fields = $agree_plan['enrollments'][ $agree_r ]['fields'];
$agree_m_fields = $agree_plan['mentors'][ $agree_m ]['fields'];

// The planned shapes the readers read (items 84 and 109), so a change in the fill shows here first.
ck( 'the fill plans the tutor as name, email and the official record IDs', $agree_e_fields['tutor'], array( 'name' => '', 'email' => '', 'official' => $agree_tutors ) );
ck( 'the fill plans the country as one name and the languages as a list of names', array( $agree_m_fields['country'], $agree_m_fields['languages'] ), array( 'Country C', array( 'Language A' ) ) );
ck( 'the fill plans since as a Unix time', $agree_m_fields['since'], strtotime( $agree_created ) );

// Written as a fill writes them: the account is the author, the Airtable rows one meta row each, `current` only for
// a current enrollment (`WPCPM_Enrollments::insert()`), every other field under its meta key.
$agree_airtable = $agree_e_fields['airtable'];
$agree_author   = $agree_e_fields['user_id'];
unset( $agree_e_fields['user_id'], $agree_e_fields['airtable'] );
if ( '1' !== $agree_e_fields['current'] ) {
	unset( $agree_e_fields['current'] );
}
$agree_e_post = enrollment( 'private', $agree_author, $agree_e_fields, $agree_airtable );

$agree_m_author = $agree_m_fields['user_id'];
unset( $agree_m_fields['user_id'] );
$agree_m_post = mentor( 'private', $agree_m_author, $agree_m_fields );

$agree_tutor_text = implode( ', ', $agree_tutors );

ck(
	'the roster row of Student G, from the planned record, field for field',
	WPCPM_People_Views::roster_rows_for( $school_a )[ $agree_r ],
	array(
		'record_id'      => $agree_r,
		'name'           => 'Student G',
		'email'          => 'student.g@example.test',
		'email_key'      => 'student.g@example.test',
		'status'         => 'Developer Track',
		'institution'    => $school_a,
		'start'          => '2026-09-01',
		'end'            => '2027-01-31',
		'has_mentor'     => true,
		'username'       => 'agree-one',
		'field_of_study' => 'Mathematics',
		'tutor'          => $agree_tutor_text,
		'mentor_name'    => 'Mentor G',
		'team'           => 'Polyglots',
		'website'        => 'https://student-g.example.test',
		'hours'          => '42',
		'import_key'     => 'import-g',
		'reports'        => array( $agree_r ),
		'user_id'        => 51,
		'touched'        => 0,
	)
);

ck(
	'the mentee row on Mentor G\'s list, field for field',
	WPCPM_People_Views::mentees_for( $agree_m ),
	array(
		array(
			'record_id'      => $agree_r,
			'name'           => 'Student G',
			'email'          => 'student.g@example.test',
			'status'         => 'Developer Track',
			'is_past'        => false,
			'start'          => '2026-09-01',
			'end'            => '2027-01-31',
			'institution'    => 'School A',
			'profile'        => '',
			'username'       => 'agree-one',
			'slack'          => 'studentg-chat',
			'team'           => 'Polyglots',
			'website'        => 'https://student-g.example.test',
			'hours'          => '42',
			'link'           => '',
			'tutor'          => $agree_tutor_text,
			'field_of_study' => 'Mathematics',
			'accessibility'  => '',
		),
	)
);

$agree_keys = WPCPM_People_Views::account_keys_for( 51 );

ck(
	'the program row of Student G\'s account, field for field',
	$agree_keys['wpcpm_student_program'],
	array(
		'record_id'          => $agree_r,
		'name'               => 'Student G',
		'email'              => 'student.g@example.test',
		'program'            => 'Developer Track',
		'is_past'            => false,
		'start'              => '2026-09-01',
		'end'                => '2027-01-31',
		'institution'        => 'School A',
		'profile'            => '',
		'username'           => 'agree-one',
		'slack'              => 'studentg-chat',
		'team'               => 'Polyglots',
		'website'            => 'https://student-g.example.test',
		'hours'              => '42',
		'link'               => '',
		'tutor'              => $agree_tutor_text,
		'field_of_study'     => 'Mathematics',
		'accessibility'      => '',
		'report_files'       => array(),
		'institution_source' => 'students',
	)
);

$agree_card = array(
	'record_id'     => $agree_m,
	'name'          => 'Mentor G',
	'email'         => 'mentor.g@example.test',
	'username'      => 'mentor-two',
	'profile'       => 'https://profiles.wordpress.org/mentor-two/',
	'slack'         => '',
	'jobline'       => '',
	'location'      => '',
	'website'       => '',
	'website_label' => '',
	'github'        => '',
	'teams'         => array(),
	'avatar'        => '',
);
ck( 'the mentor card of Student G\'s enrollment, field for field, nothing cached', WPCPM_People_Views::mentor_card_for( $agree_r ), $agree_card );
ck( 'and the same card in the account\'s keys', $agree_keys['wpcpm_student_mentor'], $agree_card );

// Today's own row makers, handed Mentor G's cells and the names the sync reads, give the same two entries.
$agree_sync_fields = WPCPM_Mentors_Sync::fields();
$agree_sync_cells  = array(
	$agree_sync_fields['mentor_name']          => $agree_mentor_cells[ $agree_columns['mentors']['name'] ],
	$agree_sync_fields['mentor_profile']       => $agree_mentor_cells[ $agree_columns['mentors']['profile'] ],
	$agree_sync_fields['mentor_email']         => $agree_mentor_cells[ $agree_columns['mentors']['email'] ],
	$agree_sync_fields['mentor_country']       => $agree_mentor_cells[ $agree_columns['mentors']['country'] ],
	$agree_sync_fields['mentor_languages']     => $agree_mentor_cells[ $agree_columns['mentors']['languages'] ],
	$agree_sync_fields['mentor_expertise']     => $agree_mentor_cells[ $agree_columns['mentors']['expertise'] ],
	$agree_sync_fields['mentor_sponsored']     => $agree_mentor_cells[ $agree_columns['mentors']['sponsored'] ],
	$agree_sync_fields['mentor_wants_sponsor'] => $agree_mentor_cells[ $agree_columns['mentors']['sponsor_list'] ],
);
$agree_directory   = array(
	'name'      => 'Mentor G',
	'profile'   => 'https://profiles.wordpress.org/mentor-two/',
	'country'   => 'Country C',
	'languages' => array( 'Language A' ),
	'sponsored' => true,
);
$agree_sponsorship = array(
	'name'      => 'Mentor G',
	'profile'   => 'mentor-two',
	'status'    => 'Active',
	'user_id'   => 52,
	'sponsored' => true,
	'wants'     => false,
	'expertise' => array( 'Polyglots', 'Training' ),
);

ck( 'the directory entry of Mentor G, field for field: the stored country name passed through', WPCPM_People_Views::directory()['rows'][ $agree_m ], $agree_directory );
ck( 'which is today\'s directory row of the same cells', WPCPM_Mentor_Directory::row( $agree_sync_cells, $agree_sync_fields, array( 'country' => array( $agree_country => 'Country C' ), 'languages' => array( $agree_lang => 'Language A' ) ) ), $agree_directory );
ck( 'the sponsorship entry of Mentor G, field for field', WPCPM_People_Views::sponsorship()['rows'][ $agree_m ], $agree_sponsorship );
ck( 'which is today\'s sponsorship row of the same cells', WPCPM_Mentors_Sync::sponsorship_row( $agree_sync_cells, $agree_sync_fields, 52, 'Active' ), $agree_sponsorship );
ck(
	'the list view\'s rows of the two, since a Unix time as text',
	array( WPCPM_People_Views::build_list()['enrollments'][ $agree_r ]['hours'], WPCPM_People_Views::build_list()['mentors'][ $agree_m ] ),
	array(
		'42',
		array(
			'key'     => $agree_m,
			'post_id' => $agree_m_post,
			'user_id' => 52,
			'name'    => 'Mentor G',
			'email'   => 'mentor.g@example.test',
			'state'   => 'active',
			'country' => 'Country C',
			'since'   => (string) strtotime( $agree_created ),
		),
	)
);

// A tutor whose name the Students row holds: the name, not the IDs (item 84), through the same plan.
$agree_rows['students'][ $agree_s ]['fields'][ $agree_columns['students']['tutor'] ] = 'Tutor G';
$agree_named = WPCPM_People_Fill::plan( $agree_rows, $agree_context );
$GLOBALS['pmeta'][ $agree_e_post ][ WPCPM_Enrollments::META_TUTOR ] = array( $agree_named['enrollments'][ $agree_r ]['fields']['tutor'] );
posts_changed();
ck( 'with the tutor cell filled the roster row says the name', WPCPM_People_Views::roster_rows_for( $school_a )[ $agree_r ]['tutor'], 'Tutor G' );

echo "\n-- the whole rebuild: rebuild_all() and write_stamps()\n";

/**
 * Empty the site and seed one of the size asked: students on the schools in turn, each its own account, each
 * enrolled on a track with a mentor taken in turn; the first `$active` mentors active, the rest inactive. Every
 * other option but the tracks is taken away.
 *
 * @param int $students How many students.
 * @param int $schools  How many schools.
 * @param int $active   Active mentors.
 * @param int $inactive Inactive mentors.
 * @return array `schools` (record IDs), `mentors` (account => key) and `students` (account => key).
 */
function rebuild_site( $students, $schools, $active, $inactive ) {
	$GLOBALS['posts'] = array();
	$GLOBALS['pmeta'] = array();
	$GLOBALS['umeta'] = array();
	$GLOBALS['users'] = array();

	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 'wpcpm_tracks' !== $name ) {
			unset( $GLOBALS['opts'][ $name ] );
		}
	}

	posts_changed();

	$site = array(
		'schools'  => array(),
		'mentors'  => array(),
		'students' => array(),
	);

	for ( $s = 1; $s <= $schools; $s++ ) {
		$site['schools'][] = sprintf( 'recRUNSCHOOL%05d', $s );
	}

	for ( $m = 1; $m <= $active + $inactive; $m++ ) {
		$account = 200000 + $m;
		$key     = sprintf( 'recRUNMENTOR%05d', $m );

		mentor(
			'private',
			$account,
			array(
				'key'     => $key,
				'state'   => $m <= $active ? WPCPM_Mentor_Records::ACTIVE : WPCPM_Mentor_Records::INACTIVE,
				'name'    => sprintf( 'Mentor %03d', $m ),
				'email'   => sprintf( 'mentor%03d@example.org', $m ),
				'profile' => sprintf( 'mentor-%03d', $m ),
			)
		);

		$GLOBALS['users'][]          = $account;
		$site['mentors'][ $account ] = $key;
	}

	$mentor_keys = array_values( $site['mentors'] );

	for ( $i = 1; $i <= $students; $i++ ) {
		$account = 100000 + $i;
		$key     = sprintf( 'recRUNREPORT%05d', $i );

		enrollment(
			'private',
			$account,
			array(
				'key'         => $key,
				'name'        => sprintf( 'Student %04d', $i ),
				'email'       => sprintf( 'student%04d@example.edu', $i ),
				'username'    => sprintf( 'student%04d', $i ),
				'track'       => 'developer',
				'status'      => 'Developer Track',
				'state'       => WPCPM_Enrollment_States::ENROLLED,
				'current'     => '1',
				'institution' => $site['schools'][ ( $i - 1 ) % $schools ],
				'mentor'      => $mentor_keys ? $mentor_keys[ ( $i - 1 ) % count( $mentor_keys ) ] : '',
				'start'       => '2026-09-01',
				'hours'       => '3',
			),
			array(
				'students' => sprintf( 'recRUNSTUDNT%05d', $i ),
				'reports'  => $key,
			)
		);

		$GLOBALS['users'][]           = $account;
		$site['students'][ $account ] = $key;
	}

	return $site;
}

/** Set one field of a seeded post, as the fill would have stored it. */
function rebuild_field( $post_id, $meta_key, $value ) {
	$GLOBALS['pmeta'][ $post_id ][ $meta_key ] = array( $value );
	posts_changed();
}

/** The post of a seeded key. */
function rebuild_post( $key ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $post->post_title === $key ) {
			return $post->ID;
		}
	}

	return 0;
}

/** An answer as a check reads it: a refusal as its code and sentence. */
function rebuild_answer( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/**
 * The kind of view a recorded write is of, or '' for none of the five: the list view, the rosters, the directory and
 * the sponsorship index, the mentors' lists (the list and its time; the two counts are written with the keys too),
 * and the accounts' keys (by the two record IDs, which every account's keys hold).
 */
function rebuild_kind( array $write ) {
	list( $kind, $name ) = $write;

	if ( 0 === strpos( $kind, 'option' ) ) {
		if ( WPCPM_People_Views::OPT_LIST === $name ) {
			return 'list';
		}

		if ( 0 === strpos( $name, 'wpcpm_roster_' ) ) {
			return 'rosters';
		}

		return in_array( $name, array( WPCPM_Mentor_Directory::OPTION, WPCPM_Mentors_Sync::OPT_SPONSORSHIP ), true ) ? 'directory' : '';
	}

	if ( in_array( $name, array( 'wpcpm_mentees', 'wpcpm_mentees_updated' ), true ) ) {
		return 'mentors';
	}

	return in_array( $name, array( 'wpcpm_student_record_id', 'wpcpm_mentor_record_id' ), true ) ? 'keys' : '';
}

/**
 * One kind of view as the site holds it now, its times set to 0 so two runs a second apart compare byte for byte:
 * the options' `built` and `read`, and the two user meta times.
 *
 * @param string $kind `list`, `rosters`, `directory`, `mentors`, `keys`, or `all` for every option but the tracks
 *                     and every user meta row.
 * @return string The serialized view.
 */
function rebuild_view( $kind ) {
	$times = array( 'wpcpm_mentees_updated', 'wpcpm_student_updated' );
	$held  = array(
		'opts'  => array(),
		'umeta' => array(),
	);

	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( 'wpcpm_tracks' === $name || ( 'all' !== $kind && rebuild_kind( array( 'option', $name ) ) !== $kind ) ) {
			continue;
		}

		if ( is_array( $value ) ) {
			foreach ( array( 'built', 'read' ) as $time ) {
				if ( isset( $value[ $time ] ) ) {
					$value[ $time ] = 0;
				}
			}
		}

		$held['opts'][ $name ] = $value;
	}

	$mine = array(
		'mentors' => array( 'wpcpm_mentees', 'wpcpm_mentees_updated' ),
		'keys'    => array( 'wpcpm_student_record_id', 'wpcpm_student_program', 'wpcpm_student_mentor', 'wpcpm_student_course', 'wpcpm_student_institution', 'wpcpm_student_active', 'wpcpm_student_updated', 'wpcpm_mentor_record_id', 'wpcpm_mentor_profile', 'wpcpm_mentor_active' ),
	);

	foreach ( $GLOBALS['umeta'] as $account => $meta ) {
		foreach ( $meta as $key => $value ) {
			if ( 'all' !== $kind && ( ! isset( $mine[ $kind ] ) || ! in_array( $key, $mine[ $kind ], true ) ) ) {
				continue;
			}

			$held['umeta'][ $account ][ $key ] = in_array( $key, $times, true ) ? 0 : $value;
		}
	}

	ksort( $held['opts'] );
	ksort( $held['umeta'] );

	foreach ( $held['umeta'] as $account => $meta ) {
		ksort( $held['umeta'][ $account ] );
	}

	return serialize( $held );
}

/** Reset the recordings a run is read by. */
function rebuild_record() {
	queries_since();
	$GLOBALS['write_log']       = array();
	$GLOBALS['umeta_writes']    = array();
	$GLOBALS['umeta_deletes']   = array();
	$GLOBALS['opt_writes']      = array();
	$GLOBALS['transient_reads'] = array();
	$GLOBALS['user_queries']    = array();
}

$off_sentence = 'The site does not keep the students\' and mentors\' record yet, so the views were not written.';

// Off: with the setting off and no switch, nothing is written, whatever the token.
rebuild_site( 6, 2, 2, 1 );
$GLOBALS['people_on_site'] = false;
$GLOBALS['umeta'][100001]['wpcpm_mentees'] = array( array( 'record_id' => 'recRUNREPORT00001' ) );
$off_before                = rebuild_view( 'all' );
rebuild_record();
$off_answers = array();
foreach ( array( 'rebuild_all', 'write_stamps' ) as $off_method ) {
	foreach ( array( 'no token' => null, '\'yes\'' => 'yes', '\'Switch\'' => 'Switch' ) as $off_label => $off_token ) {
		$off_answers[ $off_method . ' with ' . $off_label ] = rebuild_answer( null === $off_token ? call_user_func( array( 'WPCPM_People_Views', $off_method ) ) : call_user_func( array( 'WPCPM_People_Views', $off_method ), $off_token ) );
	}
}
ck( 'with the setting off, rebuild_all() and write_stamps() with no token, \'yes\' or a near miss answer wpcpm_people_views_off and its sentence', $off_answers, array_fill_keys( array_keys( $off_answers ), array( 'wpcpm_people_views_off', $off_sentence ) ) );
ck( 'and the recording of writes is empty: no option, no user meta written or deleted', array( $GLOBALS['write_log'], $GLOBALS['opt_writes'], $GLOBALS['umeta_writes'], $GLOBALS['umeta_deletes'] ), array( array(), array(), array(), array() ) );
ck( 'and nothing is read to refuse: no post query, no account query', array( count( queries_since() ), $GLOBALS['user_queries'] ), array( 0, array() ) );
ck( 'the site holds what it held', rebuild_view( 'all' ), $off_before );

// The live site's size: 1,250 enrollments at 40 schools, 110 mentor records of which 10 inactive. Four names in four
// scripts, on four students and four mentors.
$big     = rebuild_site( 1250, 40, 100, 10 );
$scripts = array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子' );
foreach ( $scripts as $n => $script ) {
	rebuild_field( rebuild_post( sprintf( 'recRUNREPORT%05d', $n + 1 ) ), WPCPM_Enrollments::META_NAME, $script );
	rebuild_field( rebuild_post( sprintf( 'recRUNMENTOR%05d', $n + 1 ) ), WPCPM_Mentor_Records::META_NAME, $script );
}
// Each mentor's profile cached, as the students sync left it.
foreach ( range( 1, 110 ) as $m ) {
	$GLOBALS['transients'][ WPCPM_WPorg_Profile::CACHE_PREFIX . md5( sprintf( 'mentor-%03d', $m ) ) ] = array( 'name' => 'Cached', 'slack' => sprintf( 'chat-%03d', $m ) );
}
$GLOBALS['writes'] = array();
$GLOBALS['mails']  = array();
$GLOBALS['fetches'] = array();
rebuild_record();
$big_memory = memory_get_usage();
$big_start  = microtime( true );
$big_answer = WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
$big_took   = microtime( true ) - $big_start;
$big_peak   = memory_get_peak_usage();
$big_log    = $GLOBALS['write_log'];
$big_scans  = array();
foreach ( queries_since() as $query ) {
	if ( ! isset( $query['author'] ) && ! isset( $query['meta_key'] ) ) {
		$big_scans[ $query['post_type'] ] = ( isset( $big_scans[ $query['post_type'] ] ) ? $big_scans[ $query['post_type'] ] : 0 ) + 1;
	}
}
echo '     rebuild_all() on 1,250 enrollments, 110 mentor records and 40 schools: ' . ( is_array( $big_answer ) && isset( $big_answer['seconds'] ) ? $big_answer['seconds'] : 'no answer' ) . ' seconds by its own answer, ' . round( $big_took, 3 ) . ' measured; peak memory ' . round( $big_peak / 1048576, 1 ) . ' MB (' . round( ( $big_peak - $big_memory ) / 1048576, 1 ) . " MB above the suite's own)\n";

$big_shape = is_array( $big_answer ) ? $big_answer : array();
unset( $big_shape['seconds'] );
ck(
	'it answers the list, the schools written, the lists written (the 100 active mentors\', not the 10 inactive ones deleted), the accounts written, the refusals and the accounts cleared, then seconds',
	array( is_array( $big_answer ) ? array_keys( $big_answer ) : rebuild_answer( $big_answer ), $big_shape ),
	array(
		array( 'list', 'rosters', 'mentors', 'accounts', 'refused', 'cleared', 'seconds' ),
		array(
			'list'     => true,
			'rosters'  => 40,
			'mentors'  => 100,
			'accounts' => 1360,
			'refused'  => array(),
			'cleared'  => 0,
		),
	)
);
ck( 'its seconds are a number', is_array( $big_answer ) && ( is_float( $big_answer['seconds'] ) || is_int( $big_answer['seconds'] ) ), true );

$big_firsts = array();
$big_keyed  = false;
$big_after  = 0;
foreach ( $big_log as $write ) {
	$kind = rebuild_kind( $write );
	if ( '' !== $kind && ! in_array( $kind, $big_firsts, true ) ) {
		$big_firsts[] = $kind;
	}
	$big_keyed = $big_keyed || 'keys' === $kind;
	if ( $big_keyed && 'mentors' === $kind && 'user meta' === $write[0] ) {
		++$big_after;
	}
}
ck( 'the writes come in 4.9\'s order: the list view, the rosters, the directory and the sponsorship index, the mentors\' lists, the accounts\' keys', $big_firsts, array( 'list', 'rosters', 'directory', 'mentors', 'keys' ) );
ck( 'and no mentor\'s list is written after the first account\'s keys', $big_after, 0 );
$big_rosters = array();
foreach ( $big_log as $write ) {
	if ( 'rosters' === rebuild_kind( $write ) ) {
		$big_rosters[ $write[1] ] = true;
	}
}
ck( 'the 40 roster options, the rows with no school and the counts are written', array( count( $big_rosters ), isset( $big_rosters[ WPCPM_Roster_Index::OPT_COUNTS ], $big_rosters[ WPCPM_Roster_Index::OPT_UNLINKED ] ) ), array( 42, true ) );
ck( 'each post type is read whole once for the whole run (one scan per process), never once per mentor or per account', $big_scans, array( WPCPM_Enrollments::POST_TYPE => 1, WPCPM_Mentor_Records::POST_TYPE => 1 ) );
ck( 'the profile cache is read once per mentor at most, never once per student', array( count( $GLOBALS['transient_reads'] ) <= 110, count( $GLOBALS['transient_reads'] ), count( array_unique( $GLOBALS['transient_reads'] ) ) ), array( true, count( array_unique( $GLOBALS['transient_reads'] ) ), count( array_unique( $GLOBALS['transient_reads'] ) ) ) );
ck(
	'the accounts that hold a mentor\'s list, a student\'s stamp or a mentor\'s stamp are asked once, in one query, IDs only',
	$GLOBALS['user_queries'],
	array(
		array(
			'meta_query'  => array(
				'relation' => 'OR',
				array(
					'key'     => 'wpcpm_mentees',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => 'wpcpm_student_record_id',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => 'wpcpm_mentor_record_id',
					'compare' => 'EXISTS',
				),
			),
			'fields'      => 'ID',
			'count_total' => false,
		),
	)
);

$big_directory = get_option( WPCPM_Mentor_Directory::OPTION );
$big_list      = get_option( WPCPM_People_Views::OPT_LIST );
$big_names     = array();
foreach ( $scripts as $n => $script ) {
	$mentor_account  = 200001 + $n;
	$student_account = 100001 + $n;
	$on_list         = array();
	foreach ( $GLOBALS['umeta'][ $mentor_account ]['wpcpm_mentees'] as $row ) {
		if ( $row['record_id'] === sprintf( 'recRUNREPORT%05d', $n + 1 ) ) {
			$on_list = $row;
		}
	}
	$big_names[ $script ] = array(
		$big_directory['rows'][ sprintf( 'recRUNMENTOR%05d', $n + 1 ) ]['name'],
		isset( $on_list['name'] ) ? $on_list['name'] : null,
		$GLOBALS['umeta'][ $student_account ]['wpcpm_student_program']['name'],
		$GLOBALS['umeta'][ $student_account ]['wpcpm_student_mentor']['name'],
		$big_list['enrollments'][ sprintf( 'recRUNREPORT%05d', $n + 1 ) ]['name'],
	);
}
ck( 'names in four scripts reach the directory, the mentor\'s list, the program row, the mentor card and the list view byte for byte', $big_names, array_combine( $scripts, array_map( static function ( $script ) { return array_fill( 0, 5, $script ); }, $scripts ) ) );
ck( 'no request, no email, no post, post meta, role or account written', array( $GLOBALS['fetches'], $GLOBALS['mails'], $GLOBALS['writes'] ), array( array(), array(), array() ) );
ck( 'the source asks for no client and no network, and sends no mail', preg_match( '/WPCPM_Airtable|wp_remote_|wp_safe_remote_|wp_mail\s*\(|WPCPM_WPorg_Profile::get\s*\(/', (string) file_get_contents( $views_file ) ), 0 );

rebuild_record();
ck( 'write_stamps() after rebuild_all() on the same site: every student looked at, none changed, nothing written (step 4 left none behind)', array( rebuild_answer( WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH ) ), $GLOBALS['write_log'] ), array( array( 'accounts' => 1250, 'changed' => 0 ), array() ) );

// A small site with what a run meets on the live one.
$small = rebuild_site( 12, 3, 3, 1 );
// An account that is a student and a mentor at once: Mentor 001 takes a track, with Mentor 002.
enrollment( 'private', 200001, array( 'key' => 'recRUNREPORT90001', 'name' => 'Mentor 001', 'email' => 'mentor001@example.org', 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => 'recRUNSCHOOL00001', 'mentor' => 'recRUNMENTOR00002', 'start' => '2026-10-01' ), array( 'students' => 'recRUNSTUDNT90001', 'reports' => 'recRUNREPORT90001' ) );
// A mentor record whose account was deleted.
mentor( 'private', 299999, array( 'key' => 'recRUNMENTOR90001', 'state' => WPCPM_Mentor_Records::ACTIVE, 'name' => 'Mentor 099', 'email' => 'mentor099@example.org' ) );
// An enrollment held by an address with no account.
enrollment( 'private', 0, array( 'key' => 'recRUNREPORT90002', 'name' => 'Student 9002', 'email' => 'student9002@example.edu', 'status' => '', 'state' => WPCPM_Enrollment_States::REGISTERED, 'current' => '1', 'institution' => 'recRUNSCHOOL00002' ), array( 'students' => 'recRUNSTUDNT90002', 'reports' => '' ) );
// Student 0005's earlier take, closed, at another school with another mentor.
enrollment( 'private', 100005, array( 'key' => 'recRUNREPORT90003', 'name' => 'Student 0005', 'email' => 'student0005@example.edu', 'track' => 'developer', 'status' => 'Dropped out', 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'institution' => 'recRUNSCHOOL00003', 'mentor' => 'recRUNMENTOR00003', 'start' => '2025-02-01' ), array( 'students' => 'recRUNSTUDNT90003', 'reports' => 'recRUNREPORT90003' ) );
// An enrollment whose account was deleted.
enrollment( 'private', 199999, array( 'key' => 'recRUNREPORT90004', 'name' => 'Student 9004', 'email' => 'student9004@example.edu', 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => 'recRUNSCHOOL00001', 'mentor' => 'recRUNMENTOR00001', 'start' => '2026-09-01' ), array( 'students' => 'recRUNSTUDNT90004', 'reports' => 'recRUNREPORT90004' ) );
// Student 0007's enrollment names no school now, and the account still holds the old stamp.
rebuild_field( rebuild_post( 'recRUNREPORT00007' ), WPCPM_Enrollments::META_INSTITUTION, '' );
$GLOBALS['umeta'][100007]['wpcpm_student_institution'] = 'recRUNSCHOOL00001';
// Student 0006 holds a mentor's list and no mentor record; inactive Mentor 004 still holds its list.
$GLOBALS['umeta'][100006]['wpcpm_mentees'] = array( array( 'record_id' => 'recRUNREPORT00001' ) );
$GLOBALS['umeta'][200004]['wpcpm_mentees'] = array( array( 'record_id' => 'recRUNREPORT00004' ) );
// The stamps: Student 0002 stamped with the Students row ID, Student 0003 with its key already.
$GLOBALS['umeta'][100002]['wpcpm_student_record_id'] = 'recRUNSTUDNT00002';
$GLOBALS['umeta'][100003]['wpcpm_student_record_id'] = 'recRUNREPORT00003';
// Student 0004's stamp is its key with spaces around it, and Student 0011's its key in an array: neither is the key.
$GLOBALS['umeta'][100004]['wpcpm_student_record_id'] = ' recRUNREPORT00004 ';
$GLOBALS['umeta'][100011]['wpcpm_student_record_id'] = array( 'recRUNREPORT00011' );
// A school whose last student left: the last sync wrote it a roster, and nobody is on it now.
$empty_school = 'recRUNSCHOOL00009';
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $empty_school ) ] = array(
	'v'    => WPCPM_Roster_Index::VERSION,
	'read' => 1,
	'rows' => array(
		'recRUNSTUDNT99999' => array(
			'record_id' => 'recRUNSTUDNT99999',
			'name'      => 'Student 9999',
			'touched'   => 0,
		),
	),
);
$GLOBALS['opts'][ WPCPM_Roster_Index::OPT_COUNTS ] = array(
	'v'              => WPCPM_Roster_Index::VERSION,
	'read'           => 1,
	'institutions'   => array( $empty_school => array() ),
	'reconciliation' => array(),
);
$start = array(
	'opts'  => $GLOBALS['opts'],
	'umeta' => $GLOBALS['umeta'],
);

/** Put the small site's views back as they were before any run. */
function rebuild_restore( array $start ) {
	$GLOBALS['opts']  = $start['opts'];
	$GLOBALS['umeta'] = $start['umeta'];
}

rebuild_record();
$stamps = WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH );
$stamped = array();
foreach ( $GLOBALS['umeta_writes'] as $write ) {
	$stamped[] = $write[1];
}
ck( 'write_stamps() looks at each existing author of a live enrollment once (the deleted account and the address with no account passed over) and changes all but the one stamped already', rebuild_answer( $stamps ), array( 'accounts' => 13, 'changed' => 12 ) );
ck( 'the account stamped with its Students row ID gets its enrollment\'s key, its Students Reports ID', $GLOBALS['umeta'][100002]['wpcpm_student_record_id'], 'recRUNREPORT00002' );
ck( 'the account stamped with its key already is not written', in_array( array( 100003, 'wpcpm_student_record_id' ), $GLOBALS['umeta_writes'], true ), false );
ck( 'a stamp of the key with spaces around it, or of the key in an array, is rewritten as the key itself', array( $GLOBALS['umeta'][100004]['wpcpm_student_record_id'], $GLOBALS['umeta'][100011]['wpcpm_student_record_id'] ), array( 'recRUNREPORT00004', 'recRUNREPORT00011' ) );
ck( 'the student whose earlier take closed is stamped with the current one', $GLOBALS['umeta'][100005]['wpcpm_student_record_id'], 'recRUNREPORT00005' );
ck( 'only the stamp is written: no other key, nothing deleted, no option', array( array_values( array_unique( $stamped ) ), $GLOBALS['umeta_deletes'], $GLOBALS['opt_writes'] ), array( array( 'wpcpm_student_record_id' ), array(), array() ) );
ck( 'nothing is written for the deleted account or for account 0', array( isset( $GLOBALS['umeta'][199999] ), isset( $GLOBALS['umeta'][0] ) ), array( false, false ) );
rebuild_record();
ck( 'a second write_stamps() changes none and writes nothing', array( rebuild_answer( WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH ) ), $GLOBALS['umeta_writes'] ), array( array( 'accounts' => 13, 'changed' => 0 ), array() ) );

rebuild_restore( $start );
rebuild_record();
$small_answer = WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
$small_shape  = is_array( $small_answer ) ? $small_answer : rebuild_answer( $small_answer );
unset( $small_shape['seconds'] );
ck(
	'on the small site: three schools, the three active mentors\' lists, sixteen accounts; refused the deleted mentor\'s and the deleted student\'s accounts, in the order met; the list holder with no record cleared',
	$small_shape,
	array(
		'list'     => true,
		'rosters'  => 3,
		'mentors'  => 3,
		'accounts' => 16,
		'refused'  => array(
			299999 => 'wpcpm_people_views_account',
			199999 => 'wpcpm_people_views_account',
		),
		'cleared'  => 1,
	)
);
ck( 'the list held with no mentor record is deleted and the mark written 0, and that student\'s keys are written all the same', array( isset( $GLOBALS['umeta'][100006]['wpcpm_mentees'] ), $GLOBALS['umeta'][100006]['wpcpm_mentor_active'], $GLOBALS['umeta'][100006]['wpcpm_student_record_id'] ), array( false, 0, 'recRUNREPORT00006' ) );
ck( 'the inactive mentor\'s list is deleted and its two counts written', array( isset( $GLOBALS['umeta'][200004]['wpcpm_mentees'] ), isset( $GLOBALS['umeta'][200004]['wpcpm_mentee_count'], $GLOBALS['umeta'][200004]['wpcpm_mentee_past_count'] ), $GLOBALS['umeta'][200004]['wpcpm_mentor_active'] ), array( false, true, 0 ) );
ck( 'the student whose enrollment names no school has the stamp deleted, never written empty', array( isset( $GLOBALS['umeta'][100007]['wpcpm_student_institution'] ), in_array( array( 100007, 'wpcpm_student_institution' ), $GLOBALS['umeta_writes'], true ), in_array( array( 100007, 'wpcpm_student_institution' ), $GLOBALS['umeta_deletes'], true ) ), array( false, false, true ) );
ck( 'nothing is written for the deleted accounts, student or mentor, or for account 0', array( isset( $GLOBALS['umeta'][199999] ), isset( $GLOBALS['umeta'][299999] ), isset( $GLOBALS['umeta'][0] ) ), array( false, false, false ) );
ck( 'the account that is a student and a mentor holds both keys and its list', array( $GLOBALS['umeta'][200001]['wpcpm_student_record_id'], $GLOBALS['umeta'][200001]['wpcpm_mentor_record_id'], is_array( $GLOBALS['umeta'][200001]['wpcpm_mentees'] ) ), array( 'recRUNREPORT90001', 'recRUNMENTOR00001', true ) );
ck( 'and its keys were written once, not once as a student and once as a mentor', count( array_keys( $GLOBALS['umeta_writes'], array( 200001, 'wpcpm_student_record_id' ), true ) ), 1 );
ck( 'the student with two enrollments follows the current one', array( $GLOBALS['umeta'][100005]['wpcpm_student_record_id'], $GLOBALS['umeta'][100005]['wpcpm_student_program']['record_id'], $GLOBALS['umeta'][100005]['wpcpm_student_institution'] ), array( 'recRUNREPORT00005', 'recRUNREPORT00005', 'recRUNSCHOOL00002' ) );
$empty_roster = get_option( WPCPM_Roster_Index::option_name( $empty_school ) );
$counts_after = get_option( WPCPM_Roster_Index::OPT_COUNTS );
ck( 'the school with no students left: its roster written empty, as the sync\'s write_all() empties a stale one, and no counts entry', array( $empty_roster['rows'], array_key_exists( $empty_school, $counts_after['institutions'] ) ), array( array(), false ) );
rebuild_record();
ck( 'write_stamps() after rebuild_all() changes none', rebuild_answer( WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH ) ), array( 'accounts' => 13, 'changed' => 0 ) );

$once = rebuild_view( 'all' );
rebuild_record();
WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
ck( 'a second run leaves every option and every user meta row as one run left them, byte for byte (the times aside)', rebuild_view( 'all' ), $once );

// A run killed between two kinds of write, then run again.
$kinds = array( 'list', 'rosters', 'directory', 'mentors', 'keys' );
rebuild_restore( $start );
$start_views = array();
foreach ( $kinds as $kind ) {
	$start_views[ $kind ] = rebuild_view( $kind );
}
rebuild_restore( $start );
WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
$once_views = array();
foreach ( $kinds as $kind ) {
	$once_views[ $kind ] = rebuild_view( $kind );
}

foreach ( array( 'rosters', 'directory', 'mentors', 'keys', 'the fifth account\'s keys', 'the clearing' ) as $at => $kill_at ) {
	rebuild_restore( $start );
	$GLOBALS['kill_seen'] = 0;
	$GLOBALS['kill']      = static function ( $kind, $name, $id ) use ( $kill_at ) {
		$reached = rebuild_kind( array( $kind, $name ) );
		if ( 'keys' === $reached ) {
			++$GLOBALS['kill_seen'];
		}
		// The clearing comes after the keys: its first write is the stale list's deletion.
		$clearing = 'the clearing' === $kill_at && 'mentors' === $reached && 'user meta deleted' === $kind && $GLOBALS['kill_seen'] > 0;
		if ( $reached === $kill_at || $clearing || ( 'the fifth account\'s keys' === $kill_at && 'keys' === $reached && 5 === $GLOBALS['kill_seen'] ) ) {
			throw new RuntimeException( 'killed' );
		}
	};
	$killed = false;
	try {
		WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
	} catch ( RuntimeException $e ) {
		$killed = 'killed' === $e->getMessage();
	}
	unset( $GLOBALS['kill'] );

	$held = array();
	foreach ( $kinds as $n => $kind ) {
		$now = rebuild_view( $kind );
		if ( $now === $once_views[ $kind ] ) {
			$held[ $kind ] = 'rebuilt';
		} elseif ( $now === $start_views[ $kind ] ) {
			$held[ $kind ] = 'as before';
		} else {
			$held[ $kind ] = 'part';
		}
	}
	// Killed at the first write of the kind at `$at + 1`, every kind before it is rebuilt and the rest as before;
	// killed inside the accounts' keys, the kinds before them are rebuilt and the keys are part old, part new. The
	// stale list of the account with no mentor record goes at the clearing, after the keys, so from the keys on the
	// lists are part rebuilt; killed at the clearing, that account's mark of 0 is not written yet either.
	$want = array();
	foreach ( $kinds as $n => $kind ) {
		$want[ $kind ] = $n <= $at ? 'rebuilt' : 'as before';
	}
	if ( $at >= 3 ) {
		$want['mentors'] = 'part';
	}
	if ( $at >= 4 ) {
		$want['keys'] = 'part';
	}
	ck( 'killed at ' . ( $at >= 4 ? '' : 'the first write of ' ) . $kill_at . ': ' . implode( ', ', array_map( static function ( $kind, $held ) { return $kind . ' ' . $held; }, array_keys( $want ), $want ) ), array( $killed, $held ), array( true, $want ) );
	WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
	ck( 'and run again, every option and user meta row is what one clean run leaves', rebuild_view( 'all' ), $once );
}

$GLOBALS['people_on_site'] = true;
rebuild_restore( $start );
rebuild_record();
$on_answer = WPCPM_People_Views::rebuild_all();
ck( 'with the setting on and no token it runs', array( is_array( $on_answer ), rebuild_view( 'all' ) ), array( true, $once ) );
$GLOBALS['people_on_site'] = false;

echo "\n-- one person's views rebuilt on each change\n";

/**
 * The lock, stood in as `WPCPM_Lock` keeps it: one holder a name, not re-entrant, every take and release logged. A
 * check holds a person's lock by writing the name into `$GLOBALS['locks']` itself, as another request would.
 */
class WPCPM_Lock {
	public static function take( $name, $ttl ) {
		$GLOBALS['lock_log'][] = array( 'take', $name );

		// What another request does in the moment before a lock is taken, when a check asks for it.
		if ( isset( $GLOBALS['on_take'] ) && is_callable( $GLOBALS['on_take'] ) ) {
			call_user_func( $GLOBALS['on_take'], $name );
		}

		if ( isset( $GLOBALS['locks'][ $name ] ) ) {
			return '';
		}

		$GLOBALS['locks'][ $name ] = 'token-' . count( $GLOBALS['lock_log'] );

		return $GLOBALS['locks'][ $name ];
	}

	// As WPCPM_Lock::extend(): a new token while the caller's token still holds the row, '' once another holds it.
	public static function extend( $name, $token, $ttl ) {
		$GLOBALS['lock_log'][] = array( 'extend', $name );

		if ( '' === (string) $token || ! isset( $GLOBALS['locks'][ $name ] ) || $GLOBALS['locks'][ $name ] !== $token ) {
			return '';
		}

		$GLOBALS['locks'][ $name ] = $token . '+';

		return $GLOBALS['locks'][ $name ];
	}

	public static function release( $name, $token ) {
		$GLOBALS['lock_log'][] = array( 'release', $name );

		if ( isset( $GLOBALS['locks'][ $name ] ) && $GLOBALS['locks'][ $name ] === $token ) {
			unset( $GLOBALS['locks'][ $name ] );
			return true;
		}

		return false;
	}
}

// The object cache's runtime flush, as core keeps it: `wp_cache_supports()` says whether the cache offers it, and
// `wp_cache_flush_runtime()` without it is core's compatibility version, which calls `_doing_it_wrong()` and flushes
// nothing. Offered only when a check says so.
function wp_cache_supports( $feature ) {
	return 'flush_runtime' === $feature && ! empty( $GLOBALS['cache_supports'] );
}

function wp_cache_flush_runtime() {
	$GLOBALS['runtime_flushes'][] = empty( $GLOBALS['cache_supports'] ) ? 'doing it wrong' : 'flushed';
	return ! empty( $GLOBALS['cache_supports'] );
}

// The single events, as WP-Cron keeps them: by hook, time and arguments.
$GLOBALS['cron']     = array();
$GLOBALS['locks']    = array();
$GLOBALS['lock_log'] = array();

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

/** Fire a hook as WordPress does: each callback hooked to it, handed as many arguments as it accepts. */
function person_fire( $hook, ...$args ) {
	foreach ( $GLOBALS['hooks'] as $added ) {
		if ( $added[0] === $hook ) {
			call_user_func_array( $added[1], array_slice( $args, 0, (int) $added[3] ) );
		}
	}
}

/** How many callbacks are hooked to a hook. */
function person_hooked( $hook ) {
	return count(
		array_filter(
			$GLOBALS['hooks'],
			static function ( $added ) use ( $hook ) {
				return $added[0] === $hook;
			}
		)
	);
}

/** Fire WP-Cron's due event of a hook as WordPress runs it: taken off the schedule first, then run. */
function person_run_event( $hook ) {
	foreach ( $GLOBALS['cron'] as $n => $event ) {
		if ( $event['hook'] === $hook ) {
			unset( $GLOBALS['cron'][ $n ] );
			$GLOBALS['cron'] = array_values( $GLOBALS['cron'] );
			person_fire( $hook, ...$event['args'] );
			return true;
		}
	}

	return false;
}

/** Set one field of a seeded enrollment or mentor record by its key. */
function person_set( $key, $meta_key, $value ) {
	rebuild_field( rebuild_post( $key ), $meta_key, $value );
}

/** The names of the options and the (account, key) pairs of the user meta written since the recording was reset. */
function person_written() {
	$options = array();
	$meta    = array();

	foreach ( $GLOBALS['write_log'] as $write ) {
		if ( 0 === strpos( $write[0], 'option' ) ) {
			$options[] = $write[1];
		} else {
			$meta[] = array( $write[2], $write[1], $write[0] );
		}
	}

	return array(
		'options' => $options,
		'meta'    => $meta,
	);
}

/** The keys of the rows on one school's stored roster. */
function person_roster( $school ) {
	return array_keys( WPCPM_Roster_Index::rows( $school ) );
}

/** The enrollment keys on a mentor account's stored list. */
function person_mentees( $account ) {
	$keys = array();

	foreach ( isset( $GLOBALS['umeta'][ $account ]['wpcpm_mentees'] ) && is_array( $GLOBALS['umeta'][ $account ]['wpcpm_mentees'] ) ? $GLOBALS['umeta'][ $account ]['wpcpm_mentees'] : array() as $row ) {
		$keys[] = $row['record_id'];
	}

	return $keys;
}

/** The locks taken and let go, without the views lock's extensions, which every shared write makes. */
function person_locks() {
	return array_values(
		array_filter(
			$GLOBALS['lock_log'],
			static function ( $entry ) {
				return 'extend' !== $entry[0];
			}
		)
	);
}

/** Reset the recordings a rebuild is read by: the writes, the queries, the reads, the locks taken, the events. */
function person_record() {
	rebuild_record();
	$GLOBALS['user_reads'] = array();
	$GLOBALS['lock_log']   = array();
	$GLOBALS['writes']     = array();
	$GLOBALS['fetches']    = array();
	$GLOBALS['mails']      = array();
}

/** The scans of a post type made since the last reset: the queries of every post, by no author and no meta. */
function person_scans( array $queries, $post_type ) {
	$scans = 0;

	foreach ( $queries as $query ) {
		if ( $post_type === $query['post_type'] && ! isset( $query['author'] ) && ! isset( $query['meta_key'] ) && ! isset( $query['author__in'] ) ) {
			++$scans;
		}
	}

	return $scans;
}

$school_one = 'recRUNSCHOOL00001';
$school_two = 'recRUNSCHOOL00002';

// Six students, alternately at School 1 and School 2, with Mentor 001, 002 and 003 in turn (003 inactive); every
// view written once, as the switch's whole rebuild leaves the site.
$GLOBALS['people_on_site'] = true;
rebuild_site( 6, 2, 2, 1 );
WPCPM_People_Views::rebuild_all();
$GLOBALS['hooks'] = array();
WPCPM_People_Views::init();

$person_hooks = array();
foreach ( $GLOBALS['hooks'] as $added ) {
	$person_hooks[] = array( $added[0], $added[3], is_callable( $added[1] ) );
}
ck(
	'init() hooks the four actions with the arguments each fires, and the catch-up event with its one key',
	$person_hooks,
	array(
		array( 'wpcpm_enrollment_made', 4, true ),
		array( 'wpcpm_enrollment_moved', 4, true ),
		array( 'wpcpm_enrollment_changed', 3, true ),
		array( 'wpcpm_mentor_rec_changed', 3, true ),
		array( 'wpcpm_people_views_catchup', 1, true ),
	)
);
$person_listeners = array();
foreach ( $GLOBALS['hooks'] as $added ) {
	$person_listeners[] = $added[1];
}

// Each listener's first act is the one test of the mode, and nothing is read or called before it.
$person_firsts = array();
foreach ( $person_listeners as $listener ) {
	$method = new ReflectionMethod( $listener[0], $listener[1] );
	$lines  = array_slice( file( $method->getFileName() ), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 );
	$body   = implode( '', $lines );
	$body   = substr( $body, strpos( $body, '{' ) + 1 );
	$body   = preg_replace( '#//[^\n]*|/\*.*?\*/#s', '', $body );
	$body   = preg_replace( '/\s+/', '', $body );

	$person_firsts[ $listener[1] ] = 0 === strpos( $body, 'if(!WPCPM_People::on_site()){return;}' );
}
ck( 'each listener\'s first act is to return unless WPCPM_People::on_site(), with nothing read before it', $person_firsts, array_fill_keys( array_keys( $person_firsts ), true ) );

$person_loader = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$person_boot   = preg_match( '/function wpcpm_bootstrap\(\) \{(.*?)\n\}/s', $person_loader, $person_match ) ? preg_replace( '#\s*//[^\n]*#', '', $person_match[1] ) : '';
ck( 'the plugin boots the listeners on every request, right after the person notes', false !== strpos( $person_boot, "WPCPM_Person_Notes::init();\n\tWPCPM_People_Views::init();" ), true );
ck( 'the catch-up event is the one the plugin clears at deactivation and at uninstall', array( substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ), "wp_unschedule_hook( 'wpcpm_people_views_catchup' )" ), substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' ), "wp_unschedule_hook( 'wpcpm_people_views_catchup' )" ), substr_count( (string) file_get_contents( $views_file ), "'wpcpm_people_views_catchup'" ) ), array( 1, 1, 1 ) );
$person_pending = ( new ReflectionClass( 'WPCPM_People_Views' ) )->getReflectionConstant( 'META_STUDENT_PENDING' );
ck( 'the waiting-to-graduate stamp is the students sync\'s own key', $person_pending && $person_pending->isPrivate() ? $person_pending->getValue() : null, WPCPM_Students_Sync::META_PENDING );

// Off: each of the four actions, and the catch-up event, fired with the setting off.
$GLOBALS['people_on_site'] = false;
$person_before             = rebuild_view( 'all' );
$person_hooks_before       = count( $GLOBALS['hooks'] );
person_record();
person_fire( 'wpcpm_enrollment_made', 'recRUNREPORT00001', 'enrolled', 0, 'administrator' );
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT00001', 'enrolled', 'paused', 0 );
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00001',
	array(
		'institution' => array(
			'from' => $school_one,
			'to'   => $school_two,
		),
	),
	0
);
person_fire(
	'wpcpm_mentor_rec_changed',
	'recRUNMENTOR00001',
	array(
		'state' => array(
			'from' => 'active',
			'to'   => 'inactive',
		),
	),
	0
);
person_fire( 'wpcpm_people_views_catchup', 'recRUNREPORT00001' );
ck( 'with the setting off the four actions and the catch-up event write no option and no user meta', array( $GLOBALS['write_log'], $GLOBALS['opt_writes'], $GLOBALS['umeta_writes'], $GLOBALS['umeta_deletes'] ), array( array(), array(), array(), array() ) );
ck( 'and schedule nothing, hook nothing, take no lock', array( $GLOBALS['cron'], count( $GLOBALS['hooks'] ) - $person_hooks_before, $GLOBALS['lock_log'] ), array( array(), 0, array() ) );
ck( 'and read nothing: no post query, no account, no profile', array( count( queries_since() ), $GLOBALS['user_reads'], $GLOBALS['transient_reads'] ), array( 0, array(), array() ) );
ck( 'rebuild_person() itself refuses with the setting off and writes nothing', array( rebuild_answer( WPCPM_People_Views::rebuild_person( 'recRUNREPORT00001' ) ), $GLOBALS['write_log'] ), array( array( 'wpcpm_people_views_off', $off_sentence ), array() ) );
ck( 'the site holds what it held', rebuild_view( 'all' ), $person_before );

$GLOBALS['people_on_site'] = true;

// The hours a mentor gave are on no list, no card and no directory: saving them rebuilds nothing (1.123.164).
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'given' => array( 'from' => '', 'to' => array( '2026-11' => array( 'hours' => 2, 'areas' => array(), 'at' => 1 ) ) ) ), 200001 );
ck( 'a mentor\'s own hours rebuild nothing: no write, no lock, no query', array( $GLOBALS['write_log'], $GLOBALS['lock_log'], count( queries_since() ) ), array( array(), array(), 0 ) );
// Nor does the number of students they can take, which the cohort timeline reads from the record itself (1.123.183).
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'places' => array( 'from' => '', 'to' => 4 ) ), 200001 );
ck( 'the number of students a mentor can take rebuilds nothing either', array( $GLOBALS['write_log'], $GLOBALS['lock_log'], count( queries_since() ) ), array( array(), array(), 0 ) );

// A move of a School 1 student to Paused.
$person_list          = get_option( WPCPM_People_Views::OPT_LIST );
$person_list['built'] = 12345;
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $person_list;
$person_two_before    = get_option( WPCPM_Roster_Index::option_name( $school_two ) );
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::PAUSED );
person_record();
$person_held     = array();
$GLOBALS['kill'] = static function ( $kind, $name, $id ) use ( &$person_held ) {
	$person_held[] = isset( $GLOBALS['locks']['wpcpm_person_100001'] );
};
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT00001', 'enrolled', 'paused', 0 );
unset( $GLOBALS['kill'] );
$person_queries = queries_since();
$person_written = person_written();
$person_after   = get_option( WPCPM_People_Views::OPT_LIST );

ck( 'a move to Paused rewrites that enrollment\'s row of the list view: state paused', $person_after['enrollments']['recRUNREPORT00001']['state'], 'paused' );
$person_rest_before = $person_list;
$person_rest_after  = $person_after;
unset( $person_rest_before['enrollments']['recRUNREPORT00001'], $person_rest_after['enrollments']['recRUNREPORT00001'] );
ck( 'and leaves every other row byte for byte, and the list\'s built time: no whole build', array( serialize( $person_rest_after ) === serialize( $person_rest_before ), $person_after['built'] ), array( true, 12345 ) );
ck( 'School 1\'s roster is written, and says the state\'s words; School 2\'s is not written', array( in_array( WPCPM_Roster_Index::option_name( $school_one ), $person_written['options'], true ), WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00001']['status'], in_array( WPCPM_Roster_Index::option_name( $school_two ), $person_written['options'], true ), get_option( WPCPM_Roster_Index::option_name( $school_two ) ) === $person_two_before ), array( true, WPCPM_Enrollment_States::airtable_words( 'paused', 'Developer Track' ), false, true ) );
ck( 'the mentor\'s list and the account\'s keys are written', array( in_array( array( 200001, 'wpcpm_mentees', 'user meta' ), $person_written['meta'], true ), in_array( array( 100001, 'wpcpm_student_record_id', 'user meta' ), $person_written['meta'], true ), $GLOBALS['umeta'][100001]['wpcpm_student_program']['program'] ), array( true, true, WPCPM_Enrollment_States::airtable_words( 'paused', 'Developer Track' ) ) );
ck( 'one scan of every enrollment and one of every mentor record, no more', array( person_scans( $person_queries, WPCPM_Enrollments::POST_TYPE ), person_scans( $person_queries, WPCPM_Mentor_Records::POST_TYPE ) ), array( 1, 1 ) );
ck( 'every write is made while the person\'s lock wpcpm_person_100001 is held, the views lock taken after it, and both let go after', array( count( $person_held ) > 0, array_unique( $person_held ), $GLOBALS['locks'], person_locks() ), array( true, array( true ), array(), array( array( 'take', 'wpcpm_person_100001' ), array( 'take', 'wpcpm_people_views' ), array( 'release', 'wpcpm_people_views' ), array( 'release', 'wpcpm_person_100001' ) ) ) );
ck( 'no list view row is built whole, no roster of every school written, no request, no email, no post written', array( in_array( WPCPM_Roster_Index::OPT_UNLINKED, $person_written['options'], true ), $GLOBALS['fetches'], $GLOBALS['mails'], $GLOBALS['writes'] ), array( false, array(), array(), array() ) );

// A change of school, from School 1 to School 2.
person_set( 'recRUNREPORT00003', WPCPM_Enrollments::META_INSTITUTION, $school_two );
person_record();
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00003',
	array(
		'institution' => array(
			'from' => $school_one,
			'to'   => $school_two,
		),
	),
	0
);
$person_written = person_written();
ck( 'a change of school from School 1 to School 2 writes both schools\' rosters', array( in_array( WPCPM_Roster_Index::option_name( $school_one ), $person_written['options'], true ), in_array( WPCPM_Roster_Index::option_name( $school_two ), $person_written['options'], true ) ), array( true, true ) );
ck( 'the row leaves School 1 and is on School 2, and the stamp follows', array( in_array( 'recRUNREPORT00003', person_roster( $school_one ), true ), in_array( 'recRUNREPORT00003', person_roster( $school_two ), true ), $GLOBALS['umeta'][100003]['wpcpm_student_institution'], get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00003']['institution'] ), array( false, true, $school_two, $school_two ) );
ck( 'both schools\' counts entries follow the rows', array( WPCPM_Roster_Index::counts()['institutions'][ $school_one ]['2026-H2']['signed_up'], WPCPM_Roster_Index::counts()['institutions'][ $school_two ]['2026-H2']['signed_up'] ), array( 2, 4 ) );

// The school it left is told by the action alone when no list view is stored: the list is then built whole once.
unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
person_set( 'recRUNREPORT00003', WPCPM_Enrollments::META_INSTITUTION, $school_one );
person_record();
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00003',
	array(
		'institution' => array(
			'from' => $school_two,
			'to'   => $school_one,
		),
	),
	0
);
ck( 'with no list view stored, the school left is read from the action, and the list view is built once', array( in_array( 'recRUNREPORT00003', person_roster( $school_one ), true ), in_array( 'recRUNREPORT00003', person_roster( $school_two ), true ), get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00003']['institution'], person_scans( queries_since(), WPCPM_Enrollments::POST_TYPE ) ), array( true, false, $school_one, 1 ) );

// A change of mentor, from Mentor 001 to Mentor 002.
person_set( 'recRUNREPORT00004', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00002' );
person_record();
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00004',
	array(
		'mentor' => array(
			'from' => 'recRUNMENTOR00001',
			'to'   => 'recRUNMENTOR00002',
		),
	),
	0
);
$person_written = person_written();
ck( 'a change of mentor writes both mentors\' lists', array( in_array( array( 200001, 'wpcpm_mentees', 'user meta' ), $person_written['meta'], true ), in_array( array( 200002, 'wpcpm_mentees', 'user meta' ), $person_written['meta'], true ) ), array( true, true ) );
ck( 'the student is on Mentor 002\'s list and not on Mentor 001\'s, the counts follow, and the card names the new mentor', array( in_array( 'recRUNREPORT00004', person_mentees( 200002 ), true ), in_array( 'recRUNREPORT00004', person_mentees( 200001 ), true ), $GLOBALS['umeta'][100004]['wpcpm_student_mentor']['record_id'], $GLOBALS['umeta'][200001]['wpcpm_mentee_count'], $GLOBALS['umeta'][200002]['wpcpm_mentee_count'] ), array( true, false, 'recRUNMENTOR00002', 1, 3 ) );

// One change of both: School 1 to School 2 and Mentor 002 to Mentor 001 at once.
person_set( 'recRUNREPORT00005', WPCPM_Enrollments::META_INSTITUTION, $school_two );
person_set( 'recRUNREPORT00005', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00001' );
person_record();
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00005',
	array(
		'mentor'      => array(
			'from' => 'recRUNMENTOR00002',
			'to'   => 'recRUNMENTOR00001',
		),
		'institution' => array(
			'from' => $school_one,
			'to'   => $school_two,
		),
	),
	0
);
$person_written = person_written();
ck( 'one change of school and mentor at once: both schools\' rosters and both mentors\' lists written, from one scan', array( count( array_intersect( array( WPCPM_Roster_Index::option_name( $school_one ), WPCPM_Roster_Index::option_name( $school_two ) ), $person_written['options'] ) ), in_array( array( 200001, 'wpcpm_mentees', 'user meta' ), $person_written['meta'], true ), in_array( array( 200002, 'wpcpm_mentees', 'user meta' ), $person_written['meta'], true ), person_scans( queries_since(), WPCPM_Enrollments::POST_TYPE ) ), array( 2, true, true, 1 ) );
ck( 'and the student is on School 2 and Mentor 001 alone', array( in_array( 'recRUNREPORT00005', person_roster( $school_one ), true ), in_array( 'recRUNREPORT00005', person_roster( $school_two ), true ), in_array( 'recRUNREPORT00005', person_mentees( 200001 ), true ), in_array( 'recRUNREPORT00005', person_mentees( 200002 ), true ) ), array( false, true, true, false ) );

// A move to Pending graduation, and back.
person_set( 'recRUNREPORT00005', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::PENDING );
$person_now = time();
person_record();
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT00005', 'enrolled', 'pending', 0 );
$person_stamp = isset( $GLOBALS['umeta'][100005][ WPCPM_Students_Sync::META_PENDING ] ) ? $GLOBALS['umeta'][100005][ WPCPM_Students_Sync::META_PENDING ] : null;
ck( 'a move to Pending graduation stamps the account as the students sync does: the time, and not before', array( is_array( $person_stamp ) ? array_keys( $person_stamp ) : $person_stamp, is_array( $person_stamp ) && $person_stamp['at'] >= $person_now, is_array( $person_stamp ) ? $person_stamp['before'] : null ), array( array( 'at', 'before' ), true, false ) );
$GLOBALS['umeta'][100005][ WPCPM_Students_Sync::META_PENDING ] = array(
	'at'     => 1700000000,
	'before' => false,
);
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00005', array( 'hours' => array( 'from' => '3', 'to' => '3' ) ), 0 );
ck( 'a later change while still pending keeps the stamp it found, and writes none', array( $GLOBALS['umeta'][100005][ WPCPM_Students_Sync::META_PENDING ]['at'], in_array( array( 100005, WPCPM_Students_Sync::META_PENDING, 'user meta' ), person_written()['meta'], true ) ), array( 1700000000, false ) );
person_set( 'recRUNREPORT00005', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::ENROLLED );
person_record();
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT00005', 'pending', 'enrolled', 0 );
ck( 'a move back to Enrolled deletes the stamp', array( isset( $GLOBALS['umeta'][100005][ WPCPM_Students_Sync::META_PENDING ] ), in_array( array( 100005, WPCPM_Students_Sync::META_PENDING, 'user meta deleted' ), person_written()['meta'], true ) ), array( false, true ) );

// An enrollment that names no school now.
person_set( 'recRUNREPORT00002', WPCPM_Enrollments::META_INSTITUTION, '' );
person_record();
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00002',
	array(
		'institution' => array(
			'from' => $school_two,
			'to'   => '',
		),
	),
	0
);
$person_written = person_written();
ck( 'an enrollment that names no school: the institution stamp is deleted, never written empty', array( isset( $GLOBALS['umeta'][100002]['wpcpm_student_institution'] ), in_array( array( 100002, 'wpcpm_student_institution', 'user meta' ), $person_written['meta'], true ), in_array( array( 100002, 'wpcpm_student_institution', 'user meta deleted' ), $person_written['meta'], true ) ), array( false, false, true ) );
ck( 'and its row leaves School 2 for the rows that name no school, both written', array( in_array( 'recRUNREPORT00002', person_roster( $school_two ), true ), array_keys( WPCPM_Roster_Index::unlinked() ), in_array( WPCPM_Roster_Index::OPT_UNLINKED, $person_written['options'], true ), in_array( WPCPM_Roster_Index::option_name( $school_two ), $person_written['options'], true ) ), array( false, array( 'recRUNREPORT00002' ), true, true ) );

// An enrollment made on the site, with a site key and no Students row, for an account of its own.
$GLOBALS['users'][] = 100099;
enrollment( 'private', 100099, array( 'key' => 'enrABCDEFGHIJKLMN', 'name' => 'Student 0099', 'email' => 'student0099@example.edu', 'track' => 'developer', 'status' => '', 'state' => WPCPM_Enrollment_States::REGISTERED, 'current' => '1', 'institution' => $school_one, 'mentor' => '', 'start' => '2026-09-01' ), array() );
// And one imported from a Students Reports row alone, with no Students row either.
enrollment( 'private', 0, array( 'key' => 'recRUNREPORT77777', 'name' => 'Student 7777', 'email' => 'student7777@example.edu', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => $school_one, 'start' => '2026-09-01' ), array( 'reports' => 'recRUNREPORT77777' ) );
person_record();
person_fire( 'wpcpm_enrollment_made', 'enrABCDEFGHIJKLMN', 'registered', 0, 'registration' );
$person_rows = WPCPM_Roster_Index::rows( $school_one );
ck( 'an enrollment made on the site with no Students row is on its school\'s roster, keyed and named by its own key', array( isset( $person_rows['enrABCDEFGHIJKLMN'] ), isset( $person_rows['enrABCDEFGHIJKLMN'] ) ? $person_rows['enrABCDEFGHIJKLMN']['record_id'] : null, isset( $person_rows['enrABCDEFGHIJKLMN'] ) ? $person_rows['enrABCDEFGHIJKLMN']['reports'] : null ), array( true, 'enrABCDEFGHIJKLMN', array() ) );
ck( 'and on the list view, and its account holds its key', array( isset( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['enrABCDEFGHIJKLMN'] ), $GLOBALS['umeta'][100099]['wpcpm_student_record_id'] ), array( true, 'enrABCDEFGHIJKLMN' ) );
// It waits for a decision and holds a track, as after its school chose one (1.123.162): the track is a choice, not a place.
person_fire( 'wpcpm_enrollment_changed', 'enrABCDEFGHIJKLMN', array( 'track' => array( 'from' => '', 'to' => 'developer' ) ), 0 );
$person_waits = WPCPM_Roster_Index::rows( $school_one )['enrABCDEFGHIJKLMN'] ?? array();
ck( 'a student who waits and holds a track has no status on the roster and none on their account, so every page reads "Waiting for a decision"',
	array( $person_waits['status'] ?? null, isset( $person_waits['enrolled'] ), $GLOBALS['umeta'][100099][ WPCPM_Students_Sync::META_PROGRAM ]['program'] ?? null, get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['enrABCDEFGHIJKLMN']['state'] ?? null ),
	array( '', false, '', 'registered' ) );
ck( 'and it is on that roster once: not in "Enrollment not recorded yet" too, whose sentence is about a student with no enrollment', array_map( static function ( $row ) { return $row['name']; }, WPCPM_Roster_Index::unlinked_for( $school_one ) ), array() );
// The school's roster without the student's row, as a save the host dropped or a rebuild cut short leaves it, while the
// account still holds what it held: the record itself says whether the student is this school's.
$person_kept = get_option( WPCPM_Roster_Index::option_name( $school_one ) );
$person_lost = $person_kept;
unset( $person_lost['rows']['enrABCDEFGHIJKLMN'] );
update_option( WPCPM_Roster_Index::option_name( $school_one ), $person_lost, false );
$person_second = static function ( $school ) {
	return array_values( array_map( static function ( $row ) { return $row['name']; }, WPCPM_Roster_Index::unlinked_for( $school ) ) );
};
ck( 'its row lost from the roster, the student is listed under "Enrollment not recorded yet", so the school still sees them', $person_second( $school_one ), array( 'Student 0099' ) );
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_INSTITUTION, $school_two );
ck( 'moved to another school, with the account not written yet: the old school does not see the student', $person_second( $school_one ), array() );
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_INSTITUTION, '' );
ck( 'nor when the enrollment names no school now', $person_second( $school_one ), array() );
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_INSTITUTION, $school_one );
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::SPAM );
ck( 'nor when it is marked as spam now', $person_second( $school_one ), array() );
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::REGISTERED );
ck( 'and once it is this school\'s again, the student is listed', $person_second( $school_one ), array( 'Student 0099' ) );
$GLOBALS['posts'][ rebuild_post( 'enrABCDEFGHIJKLMN' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_HOURS, '1' );
ck( 'a removed enrollment is on neither list, though the account still names it', $person_second( $school_one ), array() );
$GLOBALS['people_on_site'] = false;
ck( 'while the site does not keep the record, the account is what is asked, as before', $person_second( $school_one ), array( 'Student 0099' ) );
$GLOBALS['people_on_site'] = true;
$GLOBALS['posts'][ rebuild_post( 'enrABCDEFGHIJKLMN' ) ]->post_status = 'private';
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_HOURS, '' );
// However many students of the school are missing from its roster, the record is read as often for all as for one.
$person_reads = array();
foreach ( array( 1, 40 ) as $person_many ) {
	for ( $n = 0; $n < $person_many; $n++ ) {
		$GLOBALS['users'][]               = 100500 + $n;
		$GLOBALS['umeta'][ 100500 + $n ] = array(
			WPCPM_Students_Sync::META_INSTITUTION => $school_one,
			WPCPM_Students_Sync::META_PROGRAM     => array( 'institution_source' => 'reports', 'record_id' => sprintf( 'enrMISSING%07d', $n ), 'name' => 'Student Missing' ),
		);
	}
	person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_HOURS, (string) $person_many );
	queries_since();
	$person_found   = $person_second( $school_one );
	$person_reads[] = array( count( queries_since() ), $person_found );
	for ( $n = 0; $n < $person_many; $n++ ) {
		unset( $GLOBALS['umeta'][ 100500 + $n ] );
	}
	$GLOBALS['users'] = array_values( array_diff( $GLOBALS['users'], range( 100500, 100500 + $person_many ) ) );
}
ck( 'with 1 or 40 students missing from the roster the record is read the same number of times, twice at most, and a key no enrollment holds is not listed', array( $person_reads[0][0] === $person_reads[1][0], $person_reads[1][0] <= 2, $person_reads[0][1], $person_reads[1][1] ), array( true, true, array( 'Student 0099' ), array( 'Student 0099' ) ) );
person_set( 'enrABCDEFGHIJKLMN', WPCPM_Enrollments::META_HOURS, '' );
update_option( WPCPM_Roster_Index::option_name( $school_one ), $person_kept, false );
// The same for one that came from a report alone: the record says whether the student is this school's.
$GLOBALS['users'][]        = 100098;
$GLOBALS['umeta'][100098] = array(
	WPCPM_Students_Sync::META_INSTITUTION => $school_one,
	WPCPM_Students_Sync::META_PROGRAM     => array( 'institution_source' => 'reports', 'record_id' => 'recRUNREPORT77777', 'name' => 'Student 7777' ),
);
$person_lost = $person_kept;
unset( $person_lost['rows']['recRUNREPORT77777'] );
update_option( WPCPM_Roster_Index::option_name( $school_one ), $person_lost, false );
ck( 'a student who came from a report alone, whose row was lost: listed here', $person_second( $school_one ), array( 'Student 7777' ) );
person_set( 'recRUNREPORT77777', WPCPM_Enrollments::META_INSTITUTION, $school_two );
ck( 'and not once the enrollment names another school', $person_second( $school_one ), array() );
person_set( 'recRUNREPORT77777', WPCPM_Enrollments::META_INSTITUTION, $school_one );
$GLOBALS['umeta'][100098][ WPCPM_Students_Sync::META_PROGRAM ]['record_id'] = 'recRUNREPORT66666';
ck( 'nor one whose report no enrollment holds: the site keeps no record of such a student', $person_second( $school_one ), array() );
unset( $GLOBALS['umeta'][100098] );
$GLOBALS['users'] = array_values( array_diff( $GLOBALS['users'], array( 100098 ) ) );
update_option( WPCPM_Roster_Index::option_name( $school_one ), $person_kept, false );
ck( 'an imported enrollment with no Students row is on the roster of the school it names, once the site keeps the record', array( in_array( 'recRUNREPORT77777', array_column( WPCPM_People_Views::roster_rows_for( $school_one ), 'record_id' ), true ), in_array( 'recRUNREPORT77777', array_column( $person_rows, 'record_id' ), true ) ), array( true, true ) );
$GLOBALS['people_on_site'] = false;
ck( 'and on none while the site does not keep the record: the base has no Students row to compare it with', isset( WPCPM_People_Views::roster_rows_for( $school_one )['recRUNREPORT77777'] ), false );
$GLOBALS['people_on_site'] = true;

// An enrollment held by an address with no account: the list view, the roster and the mentor's list, under the
// address's lock; no account key and no stamp, since there is no account to hold one.
person_set( 'recRUNREPORT77777', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00001' );
person_set( 'recRUNREPORT77777', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::PENDING );
person_record();
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT77777', 'enrolled', 'pending', 0 );
$person_written = person_written();
$person_address = WPCPM_Enrollments::lock_name( 0, 'student7777@example.edu' );
ck( 'an enrollment held by an address: its list view row, its school\'s roster and its mentor\'s list, under the address\'s lock', array( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT77777']['state'], in_array( WPCPM_Roster_Index::option_name( $school_one ), $person_written['options'], true ), in_array( 'recRUNREPORT77777', person_mentees( 200001 ), true ), person_locks() ), array( 'pending', true, true, array( array( 'take', $person_address ), array( 'take', 'wpcpm_people_views' ), array( 'release', 'wpcpm_people_views' ), array( 'release', $person_address ) ) ) );
ck( 'and no account key, no stamp: only the mentor\'s account is written to', array_values( array_unique( array_column( $person_written['meta'], 0 ) ) ), array( 200001 ) );

// Two changes of two people in one request, and two of the same person: each rebuild reads the record again.
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '10' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '10' ) ), 0 );
person_set( 'recRUNREPORT00004', WPCPM_Enrollments::META_HOURS, '20' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00004', array( 'hours' => array( 'from' => '3', 'to' => '20' ) ), 0 );
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '30' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '10', 'to' => '30' ) ), 0 );
$person_list  = get_option( WPCPM_People_Views::OPT_LIST );
$person_hours = array();
foreach ( array( 200001, 200002 ) as $account ) {
	foreach ( $GLOBALS['umeta'][ $account ]['wpcpm_mentees'] as $row ) {
		$person_hours[ $row['record_id'] ] = $row['hours'];
	}
}
ck(
	'two changes of two people and a second change of the first, in one request: the list view, the program rows, the mentors\' lists and the rosters hold the last values',
	array( $person_list['enrollments']['recRUNREPORT00001']['hours'], $person_list['enrollments']['recRUNREPORT00004']['hours'], $GLOBALS['umeta'][100001]['wpcpm_student_program']['hours'], $GLOBALS['umeta'][100004]['wpcpm_student_program']['hours'], $person_hours['recRUNREPORT00001'], $person_hours['recRUNREPORT00004'], WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00001']['hours'], WPCPM_Roster_Index::rows( $school_two )['recRUNREPORT00004']['hours'] ),
	array( '30', '20', '30', '20', '30', '20', '30', '20' )
);

// The list view row and every option a rebuild writes keep no answer, note, reason, tutor or accessibility need.
foreach ( array( WPCPM_Enrollments::META_ACCESS => 'Rampă de acces', WPCPM_Enrollments::META_REASON => 'A reason kept', WPCPM_Enrollments::META_HELP_DESK => 'https://example.org/desk' ) as $meta_key => $value ) {
	person_set( 'recRUNREPORT00001', $meta_key, $value );
}
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_ANSWERS, array( 'Why are you joining?' => 'An answer kept' ) );
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'reason' => array( 'changed' => true ) ), 0 );
$person_dump = '';
foreach ( array_unique( person_written()['options'] ) as $name ) {
	$person_dump .= serialize( get_option( $name ) );
}
foreach ( person_written()['meta'] as $write ) {
	$person_dump .= isset( $GLOBALS['umeta'][ $write[0] ][ $write[1] ] ) ? serialize( $GLOBALS['umeta'][ $write[0] ][ $write[1] ] ) : '';
}
ck( 'the list view row keeps exactly its twelve fields', array_keys( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001'] ), array( 'key', 'post_id', 'user_id', 'name', 'email', 'username', 'track', 'state', 'institution', 'mentor', 'start', 'hours' ) );
ck( 'the accessibility need, the reason, the help desk link and the answer are in nothing the rebuild wrote', array( strpos( $person_dump, 'Rampă de acces' ), strpos( $person_dump, 'A reason kept' ), strpos( $person_dump, 'example.org/desk' ), strpos( $person_dump, 'An answer kept' ) ), array( false, false, false, false ) );

// An enrollment removed: its rows leave the list view, its school's roster and its mentor's list.
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT00004' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00004', array( 'name' => array( 'changed' => true ) ), 0 );
ck( 'an enrollment removed leaves the list view, its school\'s roster and its mentor\'s list', array( isset( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00004'] ), in_array( 'recRUNREPORT00004', person_roster( $school_two ), true ), in_array( 'recRUNREPORT00004', person_mentees( 200002 ), true ) ), array( false, false, false ) );

// A listener that throws: the change it follows stays made, nothing is thrown at the writer that fired it, and the
// catch-up event is booked for the key.
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '40' );
person_record();
$GLOBALS['cron'] = array();
$GLOBALS['kill'] = static function () {
	throw new RuntimeException( 'the database went away' );
};
$person_thrown = null;
try {
	person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '30', 'to' => '40' ) ), 0 );
} catch ( Throwable $e ) {
	$person_thrown = $e->getMessage();
}
unset( $GLOBALS['kill'] );
ck( 'a rebuild that throws throws nothing at the writer that fired it, lets the lock go and books one catch-up event for the key', array( $person_thrown, $GLOBALS['locks'], $GLOBALS['cron'] ), array( null, array(), array( array( 'time' => $GLOBALS['cron'][0]['time'], 'hook' => 'wpcpm_people_views_catchup', 'args' => array( 'recRUNREPORT00001' ) ) ) ) );
person_run_event( 'wpcpm_people_views_catchup' );
ck( 'and the catch-up puts the views right', array( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001']['hours'], $GLOBALS['umeta'][100001]['wpcpm_student_program']['hours'], $GLOBALS['cron'] ), array( '40', '40', array() ) );

// The person's lock held by another request.
$GLOBALS['locks']['wpcpm_person_100006'] = 'another request';
person_set( 'recRUNREPORT00006', WPCPM_Enrollments::META_INSTITUTION, $school_one );
$person_shutdowns = person_hooked( 'shutdown' );
person_record();
person_fire(
	'wpcpm_enrollment_changed',
	'recRUNREPORT00006',
	array(
		'institution' => array(
			'from' => $school_two,
			'to'   => $school_one,
		),
	),
	0
);
person_set( 'recRUNREPORT00006', WPCPM_Enrollments::META_HOURS, '9' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00006', array( 'hours' => array( 'from' => '3', 'to' => '9' ) ), 0 );
ck( 'with the person\'s lock held elsewhere nothing is written in the action, and the key waits for shutdown, hooked once', array( $GLOBALS['write_log'], person_hooked( 'shutdown' ) - $person_shutdowns, $GLOBALS['cron'] ), array( array(), 1, array() ) );
$person_now = time();
person_fire( 'shutdown' );
ck( 'refused again at shutdown, one catch-up event is booked a minute on, with the key as its one argument', array( count( $GLOBALS['cron'] ), $GLOBALS['cron'][0]['hook'], $GLOBALS['cron'][0]['args'], $GLOBALS['cron'][0]['time'] >= $person_now + 60 && $GLOBALS['cron'][0]['time'] <= time() + 60, $GLOBALS['write_log'] ), array( 1, 'wpcpm_people_views_catchup', array( 'recRUNREPORT00006' ), true, array() ) );
ck( 'the event holds no name and no address', array( strpos( serialize( $GLOBALS['cron'] ), 'Student' ), strpos( serialize( $GLOBALS['cron'] ), chr( 64 ) ), strpos( serialize( $GLOBALS['cron'] ), 'example' ) ), array( false, false, false ) );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00006', array( 'hours' => array( 'from' => '9', 'to' => '9' ) ), 0 );
person_fire( 'shutdown' );
ck( 'a second refusal of the same key books nothing more', array( count( $GLOBALS['cron'] ), person_hooked( 'shutdown' ) - $person_shutdowns ), array( 1, 1 ) );
person_fire( 'shutdown' );
ck( 'and a shutdown with nothing waiting does nothing', count( $GLOBALS['cron'] ), 1 );

unset( $GLOBALS['locks']['wpcpm_person_100006'] );
person_record();
$person_held     = array();
$GLOBALS['kill'] = static function ( $kind, $name, $id ) use ( &$person_held ) {
	$person_held[] = isset( $GLOBALS['locks']['wpcpm_person_100006'] );
};
person_run_event( 'wpcpm_people_views_catchup' );
unset( $GLOBALS['kill'] );
ck( 'the catch-up event, run with the lock free, writes what the change would have: the row leaves School 2 for School 1', array( in_array( 'recRUNREPORT00006', person_roster( $school_one ), true ), in_array( 'recRUNREPORT00006', person_roster( $school_two ), true ), $GLOBALS['umeta'][100006]['wpcpm_student_institution'], get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00006']['institution'], $GLOBALS['umeta'][100006]['wpcpm_student_program']['hours'] ), array( true, false, $school_one, $school_one, '9' ) );
ck( 'under the person\'s lock, and nothing is left booked', array( array_unique( $person_held ), $GLOBALS['cron'] ), array( array( true ), array() ) );

// A catch-up event that meets the lock held again books one more, and only one.
$GLOBALS['locks']['wpcpm_person_100006'] = 'another request';
wp_schedule_single_event( time(), 'wpcpm_people_views_catchup', array( 'recRUNREPORT00006' ) );
person_run_event( 'wpcpm_people_views_catchup' );
ck( 'a catch-up event that meets the lock held books the next one, a minute on', array( count( $GLOBALS['cron'] ), $GLOBALS['cron'][0]['args'] ), array( 1, array( 'recRUNREPORT00006' ) ) );
unset( $GLOBALS['locks']['wpcpm_person_100006'] );
$GLOBALS['cron'] = array();

// A mentor made inactive.
person_set( 'recRUNMENTOR00002', WPCPM_Mentor_Records::META_STATE, WPCPM_Mentor_Records::INACTIVE );
person_record();
person_fire(
	'wpcpm_mentor_rec_changed',
	'recRUNMENTOR00002',
	array(
		'state' => array(
			'from' => WPCPM_Mentor_Records::ACTIVE,
			'to'   => WPCPM_Mentor_Records::INACTIVE,
		),
	),
	0
);
$person_written = person_written();
ck( 'a mentor made inactive: the list deleted, the two counts written, and the account\'s keys say inactive', array( isset( $GLOBALS['umeta'][200002]['wpcpm_mentees'] ), in_array( array( 200002, 'wpcpm_mentees', 'user meta deleted' ), $person_written['meta'], true ), in_array( array( 200002, 'wpcpm_mentee_count', 'user meta' ), $person_written['meta'], true ), in_array( array( 200002, 'wpcpm_mentee_past_count', 'user meta' ), $person_written['meta'], true ), $GLOBALS['umeta'][200002]['wpcpm_mentor_active'] ), array( false, true, true, true, 0 ) );
ck( 'the directory and the sponsorship index without that mentor, the other active one still in both', array( array_keys( get_option( WPCPM_Mentor_Directory::OPTION )['rows'] ), array_keys( get_option( WPCPM_Mentors_Sync::OPT_SPONSORSHIP )['rows'] ) ), array( array( 'recRUNMENTOR00001' ), array( 'recRUNMENTOR00001' ) ) );
ck( 'and the list view\'s mentor row says inactive', get_option( WPCPM_People_Views::OPT_LIST )['mentors']['recRUNMENTOR00002']['state'], WPCPM_Mentor_Records::INACTIVE );
ck( 'under the mentor\'s account\'s lock and the views lock, then its one student\'s lock alone for its keys; the rows of that student\'s school (none: the rows with no school) rewritten', array( person_locks(), array_values( preg_grep( '/^wpcpm_roster_/', $person_written['options'] ) ) ), array( array( array( 'take', 'wpcpm_person_200002' ), array( 'take', 'wpcpm_people_views' ), array( 'release', 'wpcpm_people_views' ), array( 'take', 'wpcpm_person_100002' ), array( 'release', 'wpcpm_person_100002' ), array( 'release', 'wpcpm_person_200002' ) ), array( WPCPM_Roster_Index::OPT_UNLINKED ) ) );

// After all of it, the views are what a whole rebuild of the same record writes.
$person_each = rebuild_view( 'all' );
WPCPM_People_Views::rebuild_all();
ck( 'after every change above, each rebuilt for its person, the site holds what one whole rebuild writes', $person_each, rebuild_view( 'all' ) );

// The cost of one change on a site of the live site's size.
rebuild_site( 1250, 40, 100, 10 );
WPCPM_People_Views::rebuild_all();
person_set( 'recRUNREPORT00640', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::PAUSED );
person_record();
$person_start = microtime( true );
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT00640', 'enrolled', 'paused', 0 );
$person_took    = microtime( true ) - $person_start;
$person_queries = queries_since();
echo '     one move rebuilt on 1,250 enrollments, 110 mentor records and 40 schools: ' . round( $person_took, 3 ) . ' seconds, ' . count( $person_queries ) . " queries\n";
ck( 'one move on the live site\'s size: one scan of each post type, the student\'s school and no other roster', array( person_scans( $person_queries, WPCPM_Enrollments::POST_TYPE ), person_scans( $person_queries, WPCPM_Mentor_Records::POST_TYPE ), array_values( array_unique( preg_grep( '/^wpcpm_roster_/', person_written()['options'] ) ) ) ), array( 1, 1, array( WPCPM_Roster_Index::option_name( 'recRUNSCHOOL00040' ), WPCPM_Roster_Index::OPT_COUNTS ) ) );
$GLOBALS['people_on_site'] = false;

echo "\n-- a whole rebuild clears the keys of an account that holds no record any more\n";

/** One account's keys as a check reads them, key by key, the times left out. */
function cleared_keys( $account ) {
	$held = isset( $GLOBALS['umeta'][ $account ] ) ? $GLOBALS['umeta'][ $account ] : array();
	unset( $held['wpcpm_student_updated'], $held['wpcpm_mentees_updated'] );
	ksort( $held );

	return array_keys( $held );
}

$GLOBALS['people_on_site'] = false;
rebuild_site( 12, 3, 3, 1 );
// Mentor 001 and Mentor 002 are students too; account 100099 exists and holds nothing yet; Student 0010's one
// enrollment is closed.
enrollment( 'private', 200001, array( 'key' => 'recRUNREPORT90001', 'name' => 'Mentor 001', 'email' => 'mentor001@example.org', 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => 'recRUNSCHOOL00001', 'mentor' => 'recRUNMENTOR00002', 'start' => '2026-10-01' ), array( 'students' => 'recRUNSTUDNT90001', 'reports' => 'recRUNREPORT90001' ) );
enrollment( 'private', 200002, array( 'key' => 'recRUNREPORT90005', 'name' => 'Mentor 002', 'email' => 'mentor002@example.org', 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => 'recRUNSCHOOL00002', 'mentor' => 'recRUNMENTOR00001', 'start' => '2026-10-01' ), array( 'students' => 'recRUNSTUDNT90005', 'reports' => 'recRUNREPORT90005' ) );
$GLOBALS['users'][] = 100099;
person_set( 'recRUNREPORT00010', WPCPM_Enrollments::META_STATUS, 'Dropped out' );
person_set( 'recRUNREPORT00010', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::DROPPED_OUT );
unset( $GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00010' ) ][ WPCPM_Enrollments::META_CURRENT ] );
posts_changed();
WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
ck( 'after a first run, the accounts the checks below change hold their keys', array( cleared_keys( 100008 ) !== array(), cleared_keys( 200003 ) !== array(), isset( $GLOBALS['umeta'][100009]['wpcpm_student_record_id'] ) ), array( true, true, true ) );

// What changes before the second run: Student 0008's enrollment removed; Student 0009's given to account 100099;
// Mentor 003's record removed; Mentor 001's enrollment removed (still a mentor); Mentor 002's record removed (still
// a student).
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT00008' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT00009' ) ]->post_author = '100099';
$GLOBALS['posts'][ rebuild_post( 'recRUNMENTOR00003' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT90001' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
$GLOBALS['posts'][ rebuild_post( 'recRUNMENTOR00002' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();

rebuild_record();
$cleared_would = WPCPM_People_Views::to_clear( WPCPM_People_Views::FOR_SWITCH );
ck( 'to_clear() before the second run says how many accounts it would clear, and writes nothing', array( rebuild_answer( $cleared_would ), $GLOBALS['write_log'] ), array( 5, array() ) );
rebuild_record();
$cleared_answer = WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
ck( 'the second run clears five accounts: two students with no enrollment, the one whose enrollment went to another account, and two mentors with no record', is_array( $cleared_answer ) ? $cleared_answer['cleared'] : rebuild_answer( $cleared_answer ), 5 );
ck( 'the removed enrollment\'s account, key by key: every student key gone, the stamp too, and the active mark written 0', array( cleared_keys( 100008 ), $GLOBALS['umeta'][100008]['wpcpm_student_active'] ), array( array( 'wpcpm_student_active' ), 0 ) );
ck( 'the account whose enrollment went to another: no stamp, no program row, no mentor card, active 0', array( cleared_keys( 100009 ), $GLOBALS['umeta'][100009]['wpcpm_student_active'] ), array( array( 'wpcpm_student_active' ), 0 ) );
ck( 'and the new holder holds them: its stamp, its program row and its card, of that enrollment', array( $GLOBALS['umeta'][100099]['wpcpm_student_record_id'], $GLOBALS['umeta'][100099]['wpcpm_student_program']['record_id'], $GLOBALS['umeta'][100099]['wpcpm_student_mentor']['record_id'], $GLOBALS['umeta'][100099]['wpcpm_student_active'] ), array( 'recRUNREPORT00009', 'recRUNREPORT00009', 'recRUNMENTOR00001', 1 ) );
ck( 'the removed mentor record\'s account, key by key: no list, no stamp, no profile, no counts, the mark written 0', array( cleared_keys( 200003 ), $GLOBALS['umeta'][200003]['wpcpm_mentor_active'] ), array( array( 'wpcpm_mentor_active' ), 0 ) );
ck( 'the account that holds a closed enrollment is an author: written, not cleared', array( $GLOBALS['umeta'][100010]['wpcpm_student_record_id'], $GLOBALS['umeta'][100010]['wpcpm_student_program']['record_id'], $GLOBALS['umeta'][100010]['wpcpm_student_active'] ), array( 'recRUNREPORT00010', 'recRUNREPORT00010', 0 ) );
ck( 'a student no more and still a mentor keeps the mentor\'s keys and loses the student\'s', array( $GLOBALS['umeta'][200001]['wpcpm_mentor_record_id'], is_array( $GLOBALS['umeta'][200001]['wpcpm_mentees'] ), isset( $GLOBALS['umeta'][200001]['wpcpm_student_record_id'] ), isset( $GLOBALS['umeta'][200001]['wpcpm_student_program'] ), $GLOBALS['umeta'][200001]['wpcpm_student_active'] ), array( 'recRUNMENTOR00001', true, false, false, 0 ) );
ck( 'a mentor no more and still a student keeps the student\'s keys and loses the mentor\'s', array( $GLOBALS['umeta'][200002]['wpcpm_student_record_id'], isset( $GLOBALS['umeta'][200002]['wpcpm_mentor_record_id'] ), isset( $GLOBALS['umeta'][200002]['wpcpm_mentees'] ), isset( $GLOBALS['umeta'][200002]['wpcpm_mentee_count'] ), $GLOBALS['umeta'][200002]['wpcpm_mentor_active'] ), array( 'recRUNREPORT90005', false, false, false, 0 ) );
ck( 'no role is changed', $GLOBALS['writes'], array() );
rebuild_record();
ck( 'write_stamps() after it changes none: no stale stamp is left', rebuild_answer( WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH ) ), array( 'accounts' => 12, 'changed' => 0 ) );
$cleared_once = rebuild_view( 'all' );
rebuild_record();
ck( 'on a site with none to clear, to_clear() says 0', rebuild_answer( WPCPM_People_Views::to_clear( WPCPM_People_Views::FOR_SWITCH ) ), 0 );
$cleared_again = WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
ck( 'a third run clears none and leaves the same bytes', array( is_array( $cleared_again ) ? $cleared_again['cleared'] : null, rebuild_view( 'all' ) ), array( 0, $cleared_once ) );

$GLOBALS['umeta'][100008]['wpcpm_student_record_id'] = 'recRUNREPORT00008';
rebuild_record();
ck( 'write_stamps() deletes a stamp held by an account that holds no live enrollment, and counts it', array( rebuild_answer( WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH ) ), isset( $GLOBALS['umeta'][100008]['wpcpm_student_record_id'] ), $GLOBALS['umeta_deletes'] ), array( array( 'accounts' => 13, 'changed' => 1 ), false, array( array( 100008, 'wpcpm_student_record_id' ) ) ) );

$GLOBALS['umeta'][100008]['wpcpm_student_record_id'] = 'recRUNREPORT00008';
rebuild_record();
$cleared_off = array( rebuild_answer( WPCPM_People_Views::clear_account_keys( 100008 ) ), rebuild_answer( WPCPM_People_Views::rebuild_all() ), rebuild_answer( WPCPM_People_Views::write_stamps() ), rebuild_answer( WPCPM_People_Views::to_clear() ) );
ck( 'with the setting off nothing is cleared and nothing read: the clearing, the rebuild, the stamps and the count refuse', array( $cleared_off, $GLOBALS['write_log'], $GLOBALS['user_queries'], count( queries_since() ) ), array( array_fill( 0, 4, array( 'wpcpm_people_views_off', $off_sentence ) ), array(), array(), 0 ) );
ck( 'clear_account_keys() for one account, with the switch\'s token: the student\'s keys only', array( rebuild_answer( WPCPM_People_Views::clear_account_keys( 100008, WPCPM_People_Views::FOR_SWITCH ) ), cleared_keys( 100008 ) ), array( array( 'student' => true, 'mentor' => false ), array( 'wpcpm_student_active' ) ) );
ck( 'clear_account_keys() for an account that does not exist refuses', rebuild_answer( WPCPM_People_Views::clear_account_keys( 299998, WPCPM_People_Views::FOR_SWITCH ) ), array( 'wpcpm_people_views_account', 'That account does not exist, so nothing was written to it.' ) );

// An account that holds a student's stamp and a mentor's list and no record of either kind is one account to clear.
$GLOBALS['umeta'][100008]['wpcpm_student_record_id'] = 'recRUNREPORT00008';
$GLOBALS['umeta'][100008]['wpcpm_mentees']           = array( array( 'record_id' => 'recRUNREPORT00001' ) );
rebuild_record();
$both_would = WPCPM_People_Views::to_clear( WPCPM_People_Views::FOR_SWITCH );
$both_done  = WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
ck( 'an account cleared of both kinds counts once, in to_clear() as in the run that follows', array( rebuild_answer( $both_would ), is_array( $both_done ) ? $both_done['cleared'] : null ), array( 1, 1 ) );

echo "\n-- the command puts right what changed while it ran\n";

if ( ! class_exists( 'WP_CLI' ) ) {
	/** What WP_CLI::error() does, as something a check can catch. */
	class Views_Exit extends Exception {}

	/** WP-CLI's output, kept as lines. */
	class WP_CLI {
		public static $lines = array();
		public static function log( $message ) { self::$lines[] = 'log: ' . $message; }
		public static function success( $message ) { self::$lines[] = 'success: ' . $message; }
		public static function error( $message ) { self::$lines[] = 'error: ' . $message; throw new Views_Exit( $message ); }

		public static function get_config( $key = null ) {
			return false;
		}
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = null ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';

/**
 * A history row as another request writes it: the post and its key, with nothing this request's caches would see,
 * so the posts' last-changed value does not move.
 */
function views_history_row( $key, $meta_key ) {
	$GLOBALS['next_id'] = $GLOBALS['next_id'] + 1;

	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id'];
	$post->post_type   = WPCPM_Institution_Audit::POST_TYPE;
	$post->post_status = 'private';
	// Dated by the writing server's clock, now.
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s' );

	$GLOBALS['posts'][ $post->ID ]                = $post;
	$GLOBALS['pmeta'][ $post->ID ][ $meta_key ] = array( $key );
}

/** A change another request saves: one enrollment field, and its history row, unseen by this request's caches. */
function views_change( $key, $meta_key, $value ) {
	$GLOBALS['pmeta'][ rebuild_post( $key ) ][ $meta_key ] = array( $value );
	views_history_row( $key, WPCPM_Institution_Audit::META_ENROLLMENT );
}

/** Run the command on the site as it is; its lines, the time made a pattern, and whether it ended in an error. */
function views_command( array $assoc = array( 'rebuild' => true, 'yes' => true ) ) {
	WP_CLI::$lines = array();

	try {
		WPCPM_People_Views::command( array(), $assoc );
	} catch ( Views_Exit $e ) {
		unset( $e );
	}

	return array_map(
		static function ( $line ) {
			return preg_replace( '/^log: Took \d+\.\d\d seconds\.$/', 'log: Took N seconds.', $line );
		},
		WP_CLI::$lines
	);
}

/** Who the stored lists of a mentor's account hold, by enrollment key. */
function views_mentees( $account ) {
	return isset( $GLOBALS['umeta'][ $account ]['wpcpm_mentees'] ) ? array_column( $GLOBALS['umeta'][ $account ]['wpcpm_mentees'], 'record_id' ) : array();
}

rebuild_site( 12, 3, 3, 1 );
$GLOBALS['umeta'][100006]['wpcpm_mentees'] = array( array( 'record_id' => 'recRUNREPORT00001' ) );
// A history row written before the command, in the same second: not a change made while it ran.
views_history_row( 'recRUNREPORT00012', WPCPM_Institution_Audit::META_ENROLLMENT );
$command_site = array(
	'posts' => array_map(
		static function ( $post ) {
			return clone $post;
		},
		$GLOBALS['posts']
	),
	'pmeta' => $GLOBALS['pmeta'],
	'opts'  => $GLOBALS['opts'],
	'umeta' => $GLOBALS['umeta'],
	'next'  => $GLOBALS['next_id'],
	'users' => $GLOBALS['users'],
);

/** Put the command's site back as it was before any run. */
function views_command_site( array $site ) {
	$GLOBALS['posts']   = array_map(
		static function ( $post ) {
			return clone $post;
		},
		$site['posts']
	);
	$GLOBALS['pmeta']   = $site['pmeta'];
	$GLOBALS['opts']    = $site['opts'];
	$GLOBALS['umeta']   = $site['umeta'];
	$GLOBALS['next_id'] = $site['next'];
	$GLOBALS['users']   = $site['users'];
	$GLOBALS['locks']   = array();
	posts_changed();
	rebuild_record();
}

$GLOBALS['people_on_site'] = true;
views_command_site( $command_site );
$command_plain = views_command();
echo "     the command's whole output on the small site:\n       " . implode( "\n       ", $command_plain ) . "\n";
ck(
	'with no change meanwhile: the lines in order, the cleared account in its singular, no pass line',
	$command_plain,
	array( 'log: List view: written.', 'log: Rosters: 3 schools.', 'log: Mentors\' lists: 3.', 'log: Accounts\' keys: 16.', 'log: Refused: 0 accounts.', 'log: Cleared: 1 account.', 'log: Took N seconds.', 'success: The views were rebuilt.' )
);

views_command_site( $command_site );
$GLOBALS['changed_once'] = false;
$GLOBALS['kill']         = static function ( $kind, $name, $id ) {
	// After Student 0002's and Student 0003's keys are written, another request moves Student 0002 to Mentor 003 and
	// Student 0003 to School 001.
	if ( ! $GLOBALS['changed_once'] && 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id ) {
		$GLOBALS['changed_once'] = true;
		views_change( 'recRUNREPORT00002', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00003' );
		views_change( 'recRUNREPORT00003', WPCPM_Enrollments::META_INSTITUTION, 'recRUNSCHOOL00001' );
	}
};
$command_moved = views_command();
unset( $GLOBALS['kill'] );
$moved_list = get_option( WPCPM_People_Views::OPT_LIST );
ck( 'a change saved meanwhile adds the pass line, two people', array_slice( $command_moved, -2 ), array( 'log: Put right after a change made meanwhile: 2 people.', 'success: The views were rebuilt.' ) );
ck( 'the student moved between two mentors: on the new mentor\'s list and off the old one\'s, in the list view, on the roster and in the keys', array( in_array( 'recRUNREPORT00002', views_mentees( 200003 ), true ), in_array( 'recRUNREPORT00002', views_mentees( 200002 ), true ), $moved_list['enrollments']['recRUNREPORT00002']['mentor'], get_option( WPCPM_Roster_Index::option_name( 'recRUNSCHOOL00002' ) )['rows']['recRUNREPORT00002']['mentor_name'], $GLOBALS['umeta'][100002]['wpcpm_student_mentor']['record_id'] ), array( true, false, 'recRUNMENTOR00003', 'Mentor 003', 'recRUNMENTOR00003' ) );
ck( 'the student moved between two schools: on the new school\'s roster and off the old one\'s, in the list view and in the keys', array( isset( get_option( WPCPM_Roster_Index::option_name( 'recRUNSCHOOL00001' ) )['rows']['recRUNREPORT00003'] ), isset( get_option( WPCPM_Roster_Index::option_name( 'recRUNSCHOOL00003' ) )['rows']['recRUNREPORT00003'] ), $moved_list['enrollments']['recRUNREPORT00003']['institution'], $GLOBALS['umeta'][100003]['wpcpm_student_institution'] ), array( true, false, 'recRUNSCHOOL00001', 'recRUNSCHOOL00001' ) );

views_command_site( $command_site );
$GLOBALS['changed_once'] = false;
$GLOBALS['kill']         = static function ( $kind, $name, $id ) {
	if ( ! $GLOBALS['changed_once'] && 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id ) {
		$GLOBALS['changed_once'] = true;
		views_change( 'recRUNREPORT00002', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00003' );
	}
};
$GLOBALS['locks'][ WPCPM_Enrollments::lock_name( 100002, 'student0002@example.edu' ) ] = 'another request';
$command_locked = views_command();
unset( $GLOBALS['kill'] );
ck( 'a person whose lock is held is left to the listener\'s catch-up and not counted: no pass line', $command_locked[ count( $command_locked ) - 2 ], 'log: Took N seconds.' );

views_command_site( $command_site );
$GLOBALS['list_writes'] = 0;
$GLOBALS['kill']        = static function ( $kind, $name, $id ) {
	// Each write of the list view after the whole one is a rebuilt person's; at each, another request changes the
	// next student, so every pass finds a change the one before it did not.
	if ( 'option' === $kind && WPCPM_People_Views::OPT_LIST === $name ) {
		++$GLOBALS['list_writes'];
		if ( $GLOBALS['list_writes'] > 1 ) {
			views_change( sprintf( 'recRUNREPORT%05d', $GLOBALS['list_writes'] ), WPCPM_Enrollments::META_HOURS, '9' );
		}
	}
	if ( 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id && 1 === $GLOBALS['list_writes'] && ! isset( $GLOBALS['first_change'] ) ) {
		$GLOBALS['first_change'] = true;
		views_change( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '9' );
	}
};
$command_chain = views_command();
unset( $GLOBALS['kill'], $GLOBALS['first_change'] );
ck( 'a change made during a pass is taken by the next, three passes at most: three people put right, the fourth change left to its listener', array( $GLOBALS['list_writes'], $command_chain[ count( $command_chain ) - 2 ], get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00003']['hours'], get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00004']['hours'] ), array( 4, 'log: Put right after a change made meanwhile: 3 people.', '9', '3' ) );

views_command_site( $command_site );
$GLOBALS['changed_once'] = false;
$GLOBALS['kill']         = static function ( $kind, $name, $id ) {
	if ( ! $GLOBALS['changed_once'] && 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id ) {
		$GLOBALS['changed_once'] = true;
		views_change( 'recRUNREPORT00002', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00003' );
	}
};
WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );
unset( $GLOBALS['kill'] );
$switch_history = 0;
foreach ( queries_since() as $query ) {
	if ( WPCPM_Institution_Audit::POST_TYPE === $query['post_type'] ) {
		++$switch_history;
	}
}
ck( 'rebuild_all( FOR_SWITCH ) called directly makes no pass: no history read, the old mentor\'s list as the scan read it', array( $switch_history, in_array( 'recRUNREPORT00002', views_mentees( 200002 ), true ) ), array( 0, true ) );

views_command_site( $command_site );
$GLOBALS['kill'] = static function ( $kind, $name, $id ) {
	if ( 'option' === $kind && 0 === strpos( $name, 'wpcpm_roster_' ) ) {
		$GLOBALS['people_on_site'] = false;
	}
};
$command_stopped = views_command();
unset( $GLOBALS['kill'] );
ck( 'the setting turned off between two writers stops the run, and the command says what is true', array( $command_stopped, isset( $GLOBALS['opts'][ WPCPM_Mentor_Directory::OPTION ] ) ), array( array( 'error: The site stopped keeping the students\' and mentors\' record while the views were being written. Run it again once the site keeps it.' ), false ) );
$GLOBALS['people_on_site'] = true;

views_command_site( $command_site );
WPCPM_People_Views::rebuild_all();
$GLOBALS['transient_reads'] = array();
WPCPM_People_Views::mentor_card_for( 'recRUNREPORT00001' );
ck( 'the profile cache\'s memo is let go after a run: a read after it reaches the cache', count( $GLOBALS['transient_reads'] ), 1 );

ck( 'a missing --rebuild names the dry run first', views_command( array( 'yes' => true ) ), array( 'error: Say what to do: wp wpcredits people_views --rebuild.' ) );
$GLOBALS['people_on_site'] = false;

echo "\n-- the shared views under one lock, a mentor's change reaches their students, many changes rebuild once\n";

/** A change another request saves: one field of a seeded post, unseen by this request's caches. */
function shared_elsewhere( $key, $meta_key, $value ) {
	$GLOBALS['pmeta'][ rebuild_post( $key ) ][ $meta_key ] = array( $value );
}

/**
 * Run the first request's change; at the moment its rebuild is about to store its first shared view, run the second
 * request's (its change and its listener, in this process); then the `shutdown` try and any catch-up event due, as
 * the two requests' ends would run them.
 *
 * @param callable $first  The first request's change and its action.
 * @param callable $second The second request's change and its action.
 * @return bool Whether the second ran inside the first.
 */
function shared_overlap( callable $first, callable $second ) {
	$GLOBALS['cron']   = array();
	$GLOBALS['locks']  = array();
	$GLOBALS['second'] = $second;
	$GLOBALS['kill']   = static function ( $kind, $name, $id ) {
		$shared = ( 'option' === $kind && ( WPCPM_People_Views::OPT_LIST === $name || 0 === strpos( $name, 'wpcpm_roster_' ) || WPCPM_Mentor_Directory::OPTION === $name ) ) || 'wpcpm_mentees' === $name;
		if ( $shared && isset( $GLOBALS['second'] ) ) {
			$run = $GLOBALS['second'];
			unset( $GLOBALS['second'] );
			call_user_func( $run );
		}
	};
	call_user_func( $first );
	unset( $GLOBALS['kill'] );
	$ran = ! isset( $GLOBALS['second'] );
	unset( $GLOBALS['second'] );
	person_fire( 'shutdown' );
	while ( person_run_event( 'wpcpm_people_views_catchup' ) ) {
		// Each catch-up due runs once; one refused again books the next, run here too.
	}

	return $ran;
}

/**
 * The site as the per-person rebuilds left it, and as one whole rebuild of the same record writes it. The counts'
 * schools are compared by school: a whole rebuild lists them in the order it meets them, a per-person rebuild keeps
 * each in its place, and every reader looks a school up by its ID.
 */
function shared_against_whole() {
	$view = static function () {
		$held = unserialize( rebuild_view( 'all' ) );
		if ( isset( $held['opts'][ WPCPM_Roster_Index::OPT_COUNTS ]['institutions'] ) ) {
			ksort( $held['opts'][ WPCPM_Roster_Index::OPT_COUNTS ]['institutions'] );
		}
		return serialize( $held );
	};
	posts_changed();
	$each = $view();
	WPCPM_People_Views::rebuild_all();

	return array( $each, $view() );
}

/** Seed the overlap site: eight students at two schools, with Mentor 001, 002 and 003 (inactive) in turn. */
function shared_site() {
	rebuild_site( 8, 2, 2, 1 );
	$GLOBALS['people_on_site'] = true;
	WPCPM_People_Views::rebuild_all();
	$GLOBALS['cron']  = array();
	$GLOBALS['locks'] = array();
	person_record();
}

$school_one = 'recRUNSCHOOL00001';
$school_two = 'recRUNSCHOOL00002';

// Feedback is held on the enrollment, but no view reads it.
shared_site();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'feedback' => array( 'changed' => true ) ), 0 );
$feedback_written = person_written();
$feedback_counts = array(
	'listings'       => count( $GLOBALS['queries'] ),
	'meta primings'  => count( $GLOBALS['meta_primed'] ),
	'account reads'  => count( $GLOBALS['user_reads'] ),
	'profile reads'  => count( $GLOBALS['transient_reads'] ),
	'locks'          => count( array_filter( $GLOBALS['lock_log'], static function ( $entry ) { return 'take' === $entry[0]; } ) ),
	'account writes' => count( $feedback_written['meta'] ),
	'option writes'  => count( $feedback_written['options'] ),
	'post writes'    => count( $GLOBALS['writes'] ),
	'events'         => count( $GLOBALS['cron'] ),
);
ck( 'a feedback-only change does no view work: no reads, locks, writes or events', $feedback_counts, array_fill_keys( array_keys( $feedback_counts ), 0 ) );

// A field used by the views still rebuilds them, with feedback beside it in either order or on its own.
foreach ( array( 'hours alone', 'feedback then hours', 'hours then feedback' ) as $feedback_order ) {
	shared_site();
	person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '27' );
	$feedback_changes = array( 'hours' => array( 'from' => '3', 'to' => '27' ) );
	if ( 'feedback then hours' === $feedback_order ) {
		$feedback_changes = array( 'feedback' => array( 'changed' => true ) ) + $feedback_changes;
	} elseif ( 'hours then feedback' === $feedback_order ) {
		$feedback_changes['feedback'] = array( 'changed' => true );
	}
	person_record();
	person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', $feedback_changes, 0 );
	$feedback_written = person_written();
	ck( 'an enrollment change of ' . $feedback_order . ' rebuilds the program and list view, with reads, locks and writes',
		array( $GLOBALS['umeta'][100001]['wpcpm_student_program']['hours'], get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001']['hours'], count( $GLOBALS['queries'] ) > 0, count( person_locks() ) > 0, count( $feedback_written['meta'] ) > 0, count( $feedback_written['options'] ) > 0 ),
		array( '27', '27', true, true, true, true ) );
}

// Two students of one school changed at once.
shared_site();
$shared_ran = shared_overlap(
	static function () {
		person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '11' );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '11' ) ), 0 );
	},
	static function () {
		shared_elsewhere( 'recRUNREPORT00003', WPCPM_Enrollments::META_HOURS, '33' );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00003', array( 'hours' => array( 'from' => '3', 'to' => '33' ) ), 0 );
	}
);
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'two students of one school changed at once: every view equals a whole rebuild\'s', array( $shared_ran, $shared_each === $shared_whole, WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00003']['hours'] ), array( true, true, '33' ) );

// Two students moved into one school at once.
shared_site();
$shared_ran = shared_overlap(
	static function () use ( $school_one, $school_two ) {
		person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_INSTITUTION, $school_two );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'institution' => array( 'from' => $school_one, 'to' => $school_two ) ), 0 );
	},
	static function () use ( $school_one, $school_two ) {
		shared_elsewhere( 'recRUNREPORT00003', WPCPM_Enrollments::META_INSTITUTION, $school_two );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00003', array( 'institution' => array( 'from' => $school_one, 'to' => $school_two ) ), 0 );
	}
);
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'two students moved into one school at once: both on its roster, neither on the old one, every view a whole rebuild\'s', array( $shared_ran, $shared_each === $shared_whole, array_values( array_intersect( array( 'recRUNREPORT00001', 'recRUNREPORT00003' ), person_roster( $school_two ) ) ), array_values( array_intersect( array( 'recRUNREPORT00001', 'recRUNREPORT00003' ), person_roster( $school_one ) ) ) ), array( true, true, array( 'recRUNREPORT00001', 'recRUNREPORT00003' ), array() ) );

// One student moved from Mentor 001 to Mentor 002 while another of Mentor 001's students changes.
shared_site();
$shared_ran = shared_overlap(
	static function () {
		person_set( 'recRUNREPORT00004', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00002' );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00004', array( 'mentor' => array( 'from' => 'recRUNMENTOR00001', 'to' => 'recRUNMENTOR00002' ) ), 0 );
	},
	static function () {
		shared_elsewhere( 'recRUNREPORT00007', WPCPM_Enrollments::META_HOURS, '77' );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00007', array( 'hours' => array( 'from' => '3', 'to' => '77' ) ), 0 );
	}
);
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'a student moved between two mentors while another of the first mentor\'s students changes: off the first list for good, every view a whole rebuild\'s', array( $shared_ran, $shared_each === $shared_whole, in_array( 'recRUNREPORT00004', person_mentees( 200001 ), true ) ), array( true, true, false ) );

// A mentor made inactive while another mentor's record changes.
shared_site();
$shared_ran = shared_overlap(
	static function () {
		person_set( 'recRUNMENTOR00002', WPCPM_Mentor_Records::META_STATE, WPCPM_Mentor_Records::INACTIVE );
		person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00002', array( 'state' => array( 'from' => 'active', 'to' => 'inactive' ) ), 0 );
	},
	static function () {
		shared_elsewhere( 'recRUNMENTOR00001', WPCPM_Mentor_Records::META_NAME, 'Mentor Renamed' );
		person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'name' => array( 'changed' => true ) ), 0 );
	}
);
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'a mentor made inactive while another mentor\'s record changes: out of the public directory, every view a whole rebuild\'s', array( $shared_ran, $shared_each === $shared_whole, array_keys( get_option( WPCPM_Mentor_Directory::OPTION )['rows'] ) ), array( true, true, array( 'recRUNMENTOR00001' ) ) );

// The views lock held by another request: the keys are written in the action, nothing shared; one shutdown try, then
// one catch-up event, which writes it all.
shared_site();
$GLOBALS['locks']['wpcpm_people_views'] = 'another request';
$shared_shutdowns                        = person_hooked( 'shutdown' );
person_set( 'recRUNREPORT00002', WPCPM_Enrollments::META_INSTITUTION, $school_one );
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00002', array( 'institution' => array( 'from' => $school_two, 'to' => $school_one ) ), 0 );
$shared_written = person_written();
ck( 'the views lock held elsewhere: no shared view written in the action, the account\'s keys are, under the person\'s lock', array( $shared_written['options'], in_array( 'wpcpm_mentees', array_column( $shared_written['meta'], 1 ), true ), in_array( array( 100002, 'wpcpm_student_record_id', 'user meta' ), $shared_written['meta'], true ), $GLOBALS['umeta'][100002]['wpcpm_student_institution'] ), array( array(), false, true, $school_one ) );
person_fire( 'shutdown' );
ck( 'one shutdown try, refused again, books one catch-up event', array( person_hooked( 'shutdown' ) - $shared_shutdowns <= 1, count( $GLOBALS['cron'] ), $GLOBALS['cron'][0]['args'] ), array( true, 1, array( 'recRUNREPORT00002' ) ) );
unset( $GLOBALS['locks']['wpcpm_people_views'] );
person_run_event( 'wpcpm_people_views_catchup' );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and the catch-up writes every shared view as a whole rebuild would', array( $shared_each === $shared_whole, in_array( 'recRUNREPORT00002', person_roster( $school_one ), true ), $GLOBALS['cron'] ), array( true, true, array() ) );

// The order of the two locks, by the log and in the source.
shared_site();
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '12' );
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '12' ) ), 0 );
ck( 'the person\'s lock is taken first, the views lock after it and let go before it', person_locks(), array( array( 'take', 'wpcpm_person_100001' ), array( 'take', 'wpcpm_people_views' ), array( 'release', 'wpcpm_people_views' ), array( 'release', 'wpcpm_person_100001' ) ) );

// A shared save the host refuses (WordPress.com's limit on how much is written to one option in a minute): the rest is
// written, the list view keeps what the person left, and the person is tried again until the save is kept.
foreach ( array( 'school\'s roster' => WPCPM_Roster_Index::option_name( $school_one ), 'counts' => WPCPM_Roster_Index::OPT_COUNTS, 'list view' => WPCPM_People_Views::OPT_LIST ) as $refused_name => $refused_option ) {
	$GLOBALS['cron']        = array();
	// Counts read long ago, so writing them again is a change to keep.
	$GLOBALS['opts'][ WPCPM_Roster_Index::OPT_COUNTS ]['read'] = 1;
	$refused_before         = get_option( $refused_option );
	$refused_list           = get_option( WPCPM_People_Views::OPT_LIST );
	$GLOBALS['opt_refused'] = array( $refused_option );
	$refused_hours          = 'counts' === $refused_name ? '41' : ( 'list view' === $refused_name ? '42' : '43' );
	person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, $refused_hours );
	person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => $refused_hours ) ), 0 );
	$refused_kept = array( get_option( $refused_option ) === $refused_before, get_option( WPCPM_People_Views::OPT_LIST ) === $refused_list, $GLOBALS['umeta'][100001]['wpcpm_student_program']['hours'] ?? null );
	person_fire( 'shutdown' );
	ck( 'the ' . $refused_name . ' refused by the host: the account is written, the list view is not, and the person is booked again', array( $refused_kept, array_column( $GLOBALS['cron'], 'args' ) ), array( array( true, true, $refused_hours ), array( array( 'recRUNREPORT00001' ) ) ) );
	unset( $GLOBALS['opt_refused'] );
	person_run_event( 'wpcpm_people_views_catchup' );
	ck( 'and once the host takes it, all of it holds the change', array( WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00001']['hours'] ?? null, get_option( WPCPM_People_Views::OPT_LIST ) !== $refused_list, $GLOBALS['cron'] ), array( $refused_hours, true, array() ) );
}
$shared_source = (string) file_get_contents( $views_file );
$shared_takes  = array();
foreach ( preg_split( '/\n\t(?=(?:public|private) static function )/', $shared_source ) as $chunk ) {
	if ( preg_match( '/^(?:public|private) static function (\w+)/', $chunk, $m ) && false !== strpos( $chunk, 'WPCPM_Lock::take( self::VIEWS_LOCK' ) ) {
		$person_take            = strpos( $chunk, 'WPCPM_Lock::take( $name' );
		$shared_takes[ $m[1] ] = false === $person_take ? 'no person\'s lock' : ( $person_take < strpos( $chunk, 'WPCPM_Lock::take( self::VIEWS_LOCK' ) ? 'after the person\'s lock' : 'before the person\'s lock' );
	}
}
ck( 'in the source the views lock is taken in two places: the whole rebuild, which takes no person\'s lock, and the per-person rebuild, after the person\'s', $shared_takes, array( 'rebuild_all' => 'no person\'s lock', 'rebuild_set' => 'after the person\'s lock' ) );

// The list view's row is written last: a throw at the roster write leaves the stored row naming the school and the
// mentor the student left, and the catch-up puts both right.
shared_site();
person_set( 'recRUNREPORT00005', WPCPM_Enrollments::META_INSTITUTION, $school_two );
person_set( 'recRUNREPORT00005', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00001' );
$GLOBALS['kill'] = static function ( $kind, $name ) {
	if ( 'option' === $kind && 0 === strpos( $name, 'wpcpm_roster_' ) ) {
		throw new RuntimeException( 'the database went away' );
	}
};
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00005', array( 'institution' => array( 'from' => $school_one, 'to' => $school_two ), 'mentor' => array( 'from' => 'recRUNMENTOR00002', 'to' => 'recRUNMENTOR00001' ) ), 0 );
unset( $GLOBALS['kill'] );
ck( 'a throw at the roster write leaves the list view\'s row as it was, and books the catch-up', array( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00005']['institution'], get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00005']['mentor'], count( $GLOBALS['cron'] ), $GLOBALS['locks'] ), array( $school_one, 'recRUNMENTOR00002', 1, array() ) );
person_run_event( 'wpcpm_people_views_catchup' );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'the catch-up takes the student off the old school\'s roster and the old mentor\'s list, the counts right', array( in_array( 'recRUNREPORT00005', person_roster( $school_one ), true ), in_array( 'recRUNREPORT00005', person_mentees( 200002 ), true ), $shared_each === $shared_whole ), array( false, false, true ) );

// A mentor's change reaches their students: a name in another script, then an erasure.
shared_site();
person_set( 'recRUNMENTOR00001', WPCPM_Mentor_Records::META_NAME, '架空 花子' );
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'name' => array( 'changed' => true ) ), 0 );
$shared_cards = array();
foreach ( array( 100001, 100004, 100007 ) as $account ) {
	$shared_cards[] = $GLOBALS['umeta'][ $account ]['wpcpm_student_mentor']['name'];
}
$shared_rows = array( WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00001']['mentor_name'], WPCPM_Roster_Index::rows( $school_two )['recRUNREPORT00004']['mentor_name'], WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00007']['mentor_name'] );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'a mentor\'s new name reaches each student\'s card and each roster row, byte for byte, as a whole rebuild writes them', array( $shared_cards, $shared_rows, $shared_each === $shared_whole ), array( array_fill( 0, 3, '架空 花子' ), array_fill( 0, 3, '架空 花子' ), true ) );

shared_site();
foreach ( array( WPCPM_Mentor_Records::META_NAME => 'Erased', WPCPM_Mentor_Records::META_EMAIL => '', WPCPM_Mentor_Records::META_PROFILE => '' ) as $meta_key => $value ) {
	person_set( 'recRUNMENTOR00002', $meta_key, $value );
}
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00002', array( 'name' => array( 'changed' => true ), 'email' => array( 'changed' => true ), 'profile' => array( 'changed' => true ) ), 0 );
$shared_dump = '';
foreach ( array( 100002, 100005, 100008 ) as $account ) {
	$shared_dump .= serialize( $GLOBALS['umeta'][ $account ]['wpcpm_student_mentor'] );
}
$shared_dump .= serialize( get_option( WPCPM_Roster_Index::option_name( $school_one ) ) ) . serialize( get_option( WPCPM_Roster_Index::option_name( $school_two ) ) );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'a mentor erased: no student\'s card and no roster row keeps the old name, address or profile', array( strpos( $shared_dump, 'Mentor 002' ), strpos( $shared_dump, 'mentor002@example.org' ), strpos( $shared_dump, 'mentor-002' ), $shared_each === $shared_whole ), array( false, false, false, true ) );

shared_site();
$GLOBALS['locks']['wpcpm_person_100004'] = 'another request';
person_set( 'recRUNMENTOR00001', WPCPM_Mentor_Records::META_NAME, 'Mentor Renamed' );
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'name' => array( 'changed' => true ) ), 0 );
ck( 'a student whose lock is held waits: the other students\' cards are written, that one\'s is not', array( $GLOBALS['umeta'][100001]['wpcpm_student_mentor']['name'], $GLOBALS['umeta'][100004]['wpcpm_student_mentor']['name'] ), array( 'Mentor Renamed', 'Mentor 001' ) );
person_fire( 'shutdown' );
unset( $GLOBALS['locks']['wpcpm_person_100004'] );
person_run_event( 'wpcpm_people_views_catchup' );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and is put right by the catch-up', array( $GLOBALS['umeta'][100004]['wpcpm_student_mentor']['name'], $shared_each === $shared_whole, $GLOBALS['cron'] ), array( 'Mentor Renamed', true, array() ) );

shared_site();
$GLOBALS['users'][] = 200009;
mentor( 'private', 200009, array( 'key' => 'recRUNMENTOR00009', 'state' => WPCPM_Mentor_Records::ACTIVE, 'name' => 'Mentor 009', 'email' => 'mentor009@example.org', 'profile' => 'mentor-009' ) );
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00009', array( 'made' => array( 'from' => false, 'to' => true ) ), 0 );
ck( 'a mentor with no students costs nothing more: no roster written, no other person\'s lock taken', array( array_values( preg_grep( '/^wpcpm_roster_/', person_written()['options'] ) ), person_locks() ), array( array(), array( array( 'take', 'wpcpm_person_200009' ), array( 'take', 'wpcpm_people_views' ), array( 'release', 'wpcpm_people_views' ), array( 'release', 'wpcpm_person_200009' ) ) ) );

// Many changes in one request rebuild once.
shared_site();
$shared_answer = WPCPM_People_Views::batch(
	static function () {
		for ( $n = 1; $n <= 60; $n++ ) {
			$account            = 150000 + $n;
			$GLOBALS['users'][] = $account;
			$key                = sprintf( 'enrBATCHSTUDENT%02d', $n );
			enrollment( 'private', $account, array( 'key' => $key, 'name' => sprintf( 'Student B%02d', $n ), 'email' => sprintf( 'batch%02d@example.edu', $n ), 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => 0 === $n % 2 ? 'recRUNSCHOOL00002' : 'recRUNSCHOOL00001', 'mentor' => 'recRUNMENTOR00001', 'start' => '2026-09-01', 'hours' => '1' ), array() );
			person_fire( 'wpcpm_enrollment_made', $key, 'enrolled', 0, 'import' );
		}
		return 'imported';
	}
);
$shared_queries = queries_since();
$shared_writes  = array_count_values( person_written()['options'] );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'batch() answers what its work answered, and 60 enrollments made in it are rebuilt in one pass: one scan of each post type', array( $shared_answer, person_scans( $shared_queries, WPCPM_Enrollments::POST_TYPE ), person_scans( $shared_queries, WPCPM_Mentor_Records::POST_TYPE ) ), array( 'imported', 1, 1 ) );
ck( 'one write of the list view, one of each touched roster, and the counts with each', array( $shared_writes[ WPCPM_People_Views::OPT_LIST ], $shared_writes[ WPCPM_Roster_Index::option_name( $school_one ) ], $shared_writes[ WPCPM_Roster_Index::option_name( $school_two ) ], $shared_writes[ WPCPM_Roster_Index::OPT_COUNTS ] ), array( 1, 1, 1, 2 ) );
ck( 'and every view equals a whole rebuild\'s', $shared_each === $shared_whole, true );

shared_site();
$shared_thrown = null;
try {
	WPCPM_People_Views::batch(
		static function () {
			person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '44' );
			person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '44' ) ), 0 );
			throw new RuntimeException( 'the import stopped' );
		}
	);
} catch ( RuntimeException $e ) {
	$shared_thrown = $e->getMessage();
}
ck( 'a throw inside the work still rebuilds what was queued, and is thrown on', array( $shared_thrown, get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001']['hours'] ), array( 'the import stopped', '44' ) );

shared_site();
$shared_inner = null;
WPCPM_People_Views::batch(
	static function () use ( &$shared_inner ) {
		WPCPM_People_Views::batch(
			static function () {
				person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '55' );
				person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '55' ) ), 0 );
			}
		);
		$shared_inner = $GLOBALS['write_log'];
	}
);
ck( 'nested batches rebuild once, at the outermost', array( $shared_inner, get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001']['hours'] ), array( array(), '55' ) );

shared_site();
$GLOBALS['people_on_site'] = false;
person_record();
$shared_off = WPCPM_People_Views::batch(
	static function () {
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '3' ) ), 0 );
		return 7;
	}
);
ck( 'with the setting off batch() runs its work and nothing else', array( $shared_off, $GLOBALS['write_log'], count( queries_since() ), $GLOBALS['lock_log'] ), array( 7, array(), 0, array() ) );
$GLOBALS['people_on_site'] = true;

// An account the record left: its keys are cleared, from the change's before and from the stored row alone.
shared_site();
$GLOBALS['users'][]                                         = 100088;
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT00008' ) ]->post_author = '100088';
posts_changed();
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00008', array( 'user_id' => array( 'from' => 100008, 'to' => 100088 ) ), 0 );
ck( 'the account a record left is cleared, and the new one written', array( isset( $GLOBALS['umeta'][100008]['wpcpm_student_record_id'] ), $GLOBALS['umeta'][100008]['wpcpm_student_active'], $GLOBALS['umeta'][100088]['wpcpm_student_record_id'] ), array( false, 0, 'recRUNREPORT00008' ) );
shared_site();
$GLOBALS['users'][]                                         = 100088;
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT00008' ) ]->post_author = '100088';
posts_changed();
person_fire( 'wpcpm_people_views_catchup', 'recRUNREPORT00008' );
ck( 'and from the stored row alone, as the catch-up knows it', array( isset( $GLOBALS['umeta'][100008]['wpcpm_student_record_id'] ), $GLOBALS['umeta'][100088]['wpcpm_student_record_id'] ), array( false, 'recRUNREPORT00008' ) );

// The mentor's path clears too: a mentor record removed leaves its account with no mentor's keys.
shared_site();
$GLOBALS['posts'][ rebuild_post( 'recRUNMENTOR00002' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00002', array( 'name' => array( 'changed' => true ) ), 0 );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'a mentor record removed: its account\'s mentor\'s keys cleared, as a whole rebuild clears them', array( isset( $GLOBALS['umeta'][200002]['wpcpm_mentor_record_id'] ), $GLOBALS['umeta'][200002]['wpcpm_mentor_active'], $shared_each === $shared_whole ), array( false, 0, true ) );

// The mentor the student left, from the change's before alone (the stored row already naming the new one), and from
// the stored row alone (no before).
shared_site();
$shared_list = get_option( WPCPM_People_Views::OPT_LIST );
$shared_list['enrollments']['recRUNREPORT00004']['mentor'] = 'recRUNMENTOR00002';
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]           = $shared_list;
person_set( 'recRUNREPORT00004', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00002' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00004', array( 'mentor' => array( 'from' => 'recRUNMENTOR00001', 'to' => 'recRUNMENTOR00002' ) ), 0 );
ck( 'the mentor left, from the change\'s before alone, loses the student', in_array( 'recRUNREPORT00004', person_mentees( 200001 ), true ), false );
shared_site();
person_set( 'recRUNREPORT00004', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00002' );
person_fire( 'wpcpm_people_views_catchup', 'recRUNREPORT00004' );
ck( 'and from the stored row alone', in_array( 'recRUNREPORT00004', person_mentees( 200001 ), true ), false );

// The pending stamp follows the enrollment the account follows, not the one that changed.
shared_site();
enrollment( 'private', 100002, array( 'key' => 'recRUNREPORT90020', 'name' => 'Student 0002', 'email' => 'student0002@example.edu', 'status' => 'Dropped out', 'state' => WPCPM_Enrollment_States::DROPPED_OUT, 'institution' => $school_two, 'start' => '2025-02-01' ), array( 'students' => 'recRUNSTUDNT90020', 'reports' => 'recRUNREPORT90020' ) );
person_set( 'recRUNREPORT00002', WPCPM_Enrollments::META_STATE, WPCPM_Enrollment_States::PENDING );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT90020', array( 'hours' => array( 'from' => '', 'to' => '' ) ), 0 );
ck( 'a change of a closed earlier enrollment stamps the account, whose current one waits to graduate', is_array( isset( $GLOBALS['umeta'][100002][ WPCPM_Students_Sync::META_PENDING ] ) ? $GLOBALS['umeta'][100002][ WPCPM_Students_Sync::META_PENDING ] : null ), true );

// The before is kept for the shutdown try, the stored row disagreeing.
shared_site();
$shared_list = get_option( WPCPM_People_Views::OPT_LIST );
$shared_list['enrollments']['recRUNREPORT00003']['institution'] = $school_two;
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]                = $shared_list;
$GLOBALS['locks']['wpcpm_person_100003']                       = 'another request';
person_set( 'recRUNREPORT00003', WPCPM_Enrollments::META_INSTITUTION, $school_two );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00003', array( 'institution' => array( 'from' => $school_one, 'to' => $school_two ) ), 0 );
unset( $GLOBALS['locks']['wpcpm_person_100003'] );
person_fire( 'shutdown' );
ck( 'the school left, carried by the before to the shutdown try, loses the student', array( in_array( 'recRUNREPORT00003', person_roster( $school_one ), true ), in_array( 'recRUNREPORT00003', person_roster( $school_two ), true ), $GLOBALS['cron'] ), array( false, true, array() ) );

// An account given between the read and the lock: the lock held is not the person's, so the rebuild waits.
shared_site();
enrollment( 'private', 0, array( 'key' => 'recRUNREPORT90030', 'name' => 'Student 9030', 'email' => 'student9030@example.edu', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => $school_one, 'start' => '2026-09-01' ), array( 'students' => 'recRUNSTUDNT90030', 'reports' => 'recRUNREPORT90030' ) );
$GLOBALS['users'][] = 100030;
$GLOBALS['on_take'] = static function ( $name ) {
	unset( $GLOBALS['on_take'] );
	$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT90030' ) ]->post_author = '100030';
	posts_changed();
};
person_record();
$shared_shutdowns = person_hooked( 'shutdown' );
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT90030', 'enrolled', 'paused', 0 );
ck( 'an account given between the read and the lock: nothing written in the action', array( $GLOBALS['write_log'], isset( $GLOBALS['umeta'][100030] ) ), array( array(), false ) );
person_fire( 'shutdown' );
ck( 'and the shutdown try writes it under the account\'s lock', array( $GLOBALS['umeta'][100030]['wpcpm_student_record_id'], in_array( array( 'take', 'wpcpm_person_100030' ), $GLOBALS['lock_log'], true ) ), array( 'recRUNREPORT90030', true ) );

// A catch-up that throws stays quiet and books nothing.
shared_site();
$GLOBALS['kill'] = static function () {
	throw new RuntimeException( 'the database went away' );
};
$shared_thrown = null;
try {
	person_fire( 'wpcpm_people_views_catchup', 'recRUNREPORT00001' );
} catch ( Throwable $e ) {
	$shared_thrown = $e->getMessage();
}
unset( $GLOBALS['kill'] );
ck( 'a catch-up that throws stays quiet, books nothing and lets every lock go', array( $shared_thrown, $GLOBALS['cron'], $GLOBALS['locks'] ), array( null, array(), array() ) );

// The whole rebuild holds the views lock for its shared writes and lets it go before the accounts' keys.
shared_site();
$GLOBALS['held_at'] = array();
$GLOBALS['kill']    = static function ( $kind, $name ) {
	$GLOBALS['held_at'][ rebuild_kind( array( $kind, $name ) ) ][] = isset( $GLOBALS['locks']['wpcpm_people_views'] );
};
WPCPM_People_Views::rebuild_all();
unset( $GLOBALS['kill'] );
$shared_held = array();
foreach ( array( 'list', 'rosters', 'directory', 'mentors', 'keys' ) as $kind ) {
	$shared_held[ $kind ] = array_values( array_unique( $GLOBALS['held_at'][ $kind ] ) );
}
ck( 'the whole rebuild writes the list view, the rosters, the directory and the lists under the views lock, the keys after it', $shared_held, array( 'list' => array( true ), 'rosters' => array( true ), 'directory' => array( true ), 'mentors' => array( true ), 'keys' => array( false ) ) );
$GLOBALS['locks']['wpcpm_people_views'] = 'another request';
person_record();
ck( 'and with the views lock held elsewhere it writes nothing and says so', array( rebuild_answer( WPCPM_People_Views::rebuild_all() ), $GLOBALS['write_log'] ), array( array( 'wpcpm_people_views_busy', 'Another change is being written to the students\' and mentors\' views. Try again in a minute.' ), array() ) );
$GLOBALS['locks'] = array();

// The whole rebuild with its pass is one public method; the command calls it.
$whole_method = new ReflectionMethod( 'WPCPM_People_Views', 'rebuild_whole' );
ck( 'rebuild_whole( $token ) is public and static, the token defaulting to empty', array( $whole_method->isPublic(), $whole_method->isStatic(), $whole_method->getParameters()[0]->getName(), $whole_method->getParameters()[0]->getDefaultValue() ), array( true, true, 'token', '' ) );
shared_site();
$whole_answer = WPCPM_People_Views::rebuild_whole();
ck( 'it answers rebuild_all()\'s counts and the number put right', is_array( $whole_answer ) ? array_keys( $whole_answer ) : rebuild_answer( $whole_answer ), array( 'list', 'rosters', 'mentors', 'accounts', 'refused', 'cleared', 'seconds', 'put_right' ) );
ck( 'the command calls it, and calls neither rebuild_all() nor the pass itself', ( static function () use ( $shared_source ) {
	$command = substr( $shared_source, (int) strpos( $shared_source, 'public static function command(' ) );
	$command = substr( $command, 0, (int) strpos( $command, "\n\t}\n" ) );
	return array( substr_count( $command, 'self::rebuild_whole()' ), substr_count( $command, 'self::rebuild_all(' ), substr_count( $command, 'self::put_right(' ) );
} )(), array( 1, 0, 0 ) );
$GLOBALS['people_on_site'] = false;

echo "\n-- the second pass names what a person left; the account a record left is cleared\n";

/**
 * Play another request inside this one: its change and its listener. The run's views lock is let go for it, as it is
 * once the lock has run out on a run that took longer than its time, and comes back afterwards.
 */
function second_elsewhere( callable $other ) {
	$lock = isset( $GLOBALS['locks']['wpcpm_people_views'] ) ? $GLOBALS['locks']['wpcpm_people_views'] : null;
	$kill = isset( $GLOBALS['kill'] ) ? $GLOBALS['kill'] : null;

	unset( $GLOBALS['locks']['wpcpm_people_views'], $GLOBALS['kill'] );
	call_user_func( $other );

	if ( null !== $lock ) {
		$GLOBALS['locks']['wpcpm_people_views'] = $lock;
	}

	if ( null !== $kill ) {
		$GLOBALS['kill'] = $kill;
	}
}

/** Run the command on the command site with a hook, and the views as it left them and as a whole rebuild writes them. */
function second_command( callable $hook ) {
	global $command_site;

	views_command_site( $command_site );
	$GLOBALS['people_on_site'] = true;
	$GLOBALS['once']           = false;
	$GLOBALS['kill']           = $hook;
	$lines                     = views_command();
	unset( $GLOBALS['kill'] );

	return $lines;
}

// Another request moves Student 0002 from Mentor 002 to Mentor 003 and Student 0003 from School 003 to School 001, and
// its own listeners run while this run writes the rosters, after its list view: they store the new rows, and this run
// then writes the old mentor's list and the old school's roster from its older scan. One process plays both: the two
// fields are put back to what this run's scan holds once the other request is done, and the change stands again
// before this run writes the accounts' keys, as the record holds it from the other request's save on.
$second_lines = second_command(
	static function ( $kind, $name, $id ) {
		if ( ! $GLOBALS['once'] && 'option' === $kind && 0 === strpos( $name, 'wpcpm_roster_' ) ) {
			$GLOBALS['once'] = true;
			second_elsewhere(
				static function () {
					views_change( 'recRUNREPORT00002', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00003' );
					person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00002', array( 'mentor' => array( 'from' => 'recRUNMENTOR00002', 'to' => 'recRUNMENTOR00003' ) ), 0 );
					views_change( 'recRUNREPORT00003', WPCPM_Enrollments::META_INSTITUTION, 'recRUNSCHOOL00001' );
					person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00003', array( 'institution' => array( 'from' => 'recRUNSCHOOL00003', 'to' => 'recRUNSCHOOL00001' ) ), 0 );
				}
			);
			$GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00002' ) ][ WPCPM_Enrollments::META_MENTOR ]      = array( 'recRUNMENTOR00002' );
			$GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00003' ) ][ WPCPM_Enrollments::META_INSTITUTION ] = array( 'recRUNSCHOOL00003' );
			// This run reads its own older scan again, not the one the other request's listener left in this process.
			posts_changed();
			$GLOBALS['stands_again'] = true;
		}
		if ( isset( $GLOBALS['stands_again'] ) && 'user meta' === $kind && 'wpcpm_student_record_id' === $name ) {
			unset( $GLOBALS['stands_again'] );
			$GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00002' ) ][ WPCPM_Enrollments::META_MENTOR ]      = array( 'recRUNMENTOR00003' );
			$GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00003' ) ][ WPCPM_Enrollments::META_INSTITUTION ] = array( 'recRUNSCHOOL00001' );
		}
	}
);
ck( 'the other request\'s listeners ran in the middle of the run, and the pass put both right', array( $GLOBALS['once'], $second_lines[ count( $second_lines ) - 2 ] ), array( true, 'log: Put right after a change made meanwhile: 2 people.' ) );
ck( 'the old mentor\'s list no longer holds the student, and the new one\'s does', array( in_array( 'recRUNREPORT00002', views_mentees( 200002 ), true ), in_array( 'recRUNREPORT00002', views_mentees( 200003 ), true ) ), array( false, true ) );
ck( 'the old school\'s roster no longer holds the student, and the new one\'s does', array( in_array( 'recRUNREPORT00003', person_roster( 'recRUNSCHOOL00003' ), true ), in_array( 'recRUNREPORT00003', person_roster( 'recRUNSCHOOL00001' ), true ) ), array( false, true ) );
$second_views = shared_against_whole();
ck( 'and every view is what a whole rebuild writes', $second_views[0], $second_views[1] );

// A history row whose key is not written yet when the first pass reads it: its key lands during that pass.
$second_lines = second_command(
	static function ( $kind, $name, $id ) {
		if ( ! $GLOBALS['once'] && 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id ) {
			$GLOBALS['once'] = true;
			views_change( 'recRUNREPORT00002', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00003' );
			// Student 0003's change and its row, the row's key not written yet.
			$GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00003' ) ][ WPCPM_Enrollments::META_INSTITUTION ] = array( 'recRUNSCHOOL00001' );
			views_history_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_KIND );
			$GLOBALS['half_row']    = $GLOBALS['next_id'];
			$GLOBALS['list_writes'] = 0;
		}
		// The first list view write after the run's is the first pass's: the half row's key lands then.
		if ( isset( $GLOBALS['half_row'] ) && 'option' === $kind && WPCPM_People_Views::OPT_LIST === $name && 1 === ++$GLOBALS['list_writes'] ) {
			$GLOBALS['pmeta'][ $GLOBALS['half_row'] ][ WPCPM_Institution_Audit::META_ENROLLMENT ] = array( 'recRUNREPORT00003' );
		}
	}
);
unset( $GLOBALS['half_row'] );
ck( 'a row with no key at the first pass and its key at the second is put right by the second', array( $second_lines[ count( $second_lines ) - 2 ], in_array( 'recRUNREPORT00003', person_roster( 'recRUNSCHOOL00001' ), true ), in_array( 'recRUNREPORT00003', person_roster( 'recRUNSCHOOL00003' ), true ) ), array( 'log: Put right after a change made meanwhile: 2 people.', true, false ) );

// The run's only change: its row is written during the run with its kind and no key yet, and the key lands after the
// first pass read the history (at the second pass's read), so only a pass that waits for it puts it right.
$GLOBALS['audit_reads'] = 0;
$GLOBALS['on_query']    = static function ( $args ) {
	if ( isset( $GLOBALS['only_row'], $args['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $args['post_type'] && 2 === ++$GLOBALS['audit_reads'] ) {
		$GLOBALS['pmeta'][ $GLOBALS['only_row'] ][ WPCPM_Institution_Audit::META_ENROLLMENT ] = array( 'recRUNREPORT00002' );
	}
};
$second_lines = second_command(
	static function ( $kind, $name, $id ) {
		if ( ! $GLOBALS['once'] && 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id ) {
			$GLOBALS['once'] = true;
			$GLOBALS['pmeta'][ rebuild_post( 'recRUNREPORT00002' ) ][ WPCPM_Enrollments::META_MENTOR ] = array( 'recRUNMENTOR00003' );
			views_history_row( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_KIND );
			$GLOBALS['only_row']    = $GLOBALS['next_id'];
			$GLOBALS['audit_reads'] = 0;
		}
	}
);
unset( $GLOBALS['on_query'], $GLOBALS['only_row'] );
ck( 'the run\'s only change, its row\'s key written after the first pass: the second pass puts it right', array( $second_lines[ count( $second_lines ) - 2 ], in_array( 'recRUNREPORT00002', views_mentees( 200003 ), true ), in_array( 'recRUNREPORT00002', views_mentees( 200002 ), true ) ), array( 'log: Put right after a change made meanwhile: 1 person.', true, false ) );

// A row written during the run by a server whose clock is two seconds behind.
$second_lines = second_command(
	static function ( $kind, $name, $id ) {
		if ( ! $GLOBALS['once'] && 'user meta' === $kind && 'wpcpm_student_record_id' === $name && 100005 === $id ) {
			$GLOBALS['once'] = true;
			views_change( 'recRUNREPORT00002', WPCPM_Enrollments::META_MENTOR, 'recRUNMENTOR00003' );
			$GLOBALS['posts'][ $GLOBALS['next_id'] ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - 2 );
		}
	}
);
ck( 'a row dated two seconds before the start, written after it, is put right', array( $second_lines[ count( $second_lines ) - 2 ], in_array( 'recRUNREPORT00002', views_mentees( 200003 ), true ) ), array( 'log: Put right after a change made meanwhile: 1 person.', true ) );

// The account a record left, rebuilt per person through the real listeners.
/** The keys an account holds, the times left out, key => value. */
function second_keys( $account ) {
	$held = isset( $GLOBALS['umeta'][ $account ] ) ? $GLOBALS['umeta'][ $account ] : array();
	unset( $held['wpcpm_student_updated'], $held['wpcpm_mentees_updated'] );
	ksort( $held );

	return $held;
}

/** Seed the small site, whole rebuilt, with three more accounts and a second enrollment for Student 0010. */
function second_site() {
	rebuild_site( 12, 3, 3, 1 );
	enrollment( 'private', 100010, array( 'key' => 'recRUNREPORT90010', 'name' => 'Student 0010', 'email' => 'student0010@example.edu', 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => 'recRUNSCHOOL00002', 'mentor' => 'recRUNMENTOR00001', 'start' => '2026-11-01' ), array( 'students' => 'recRUNSTUDNT90010', 'reports' => 'recRUNREPORT90010' ) );
	$GLOBALS['users']          = array_merge( $GLOBALS['users'], array( 100096, 100097, 100099, 200098 ) );
	$GLOBALS['people_on_site'] = true;
	WPCPM_People_Views::rebuild_all();
	$GLOBALS['cron']  = array();
	$GLOBALS['locks'] = array();
	person_record();
}

/** Give a record to another account, as core moves posts on an account's deletion, and say so through the action. */
function second_give( $key, $to, $hook ) {
	$post = rebuild_post( $key );
	$from = (int) $GLOBALS['posts'][ $post ]->post_author;

	$GLOBALS['posts'][ $post ]->post_author = (string) $to;
	posts_changed();
	person_fire( $hook, $key, array( 'user_id' => array( 'from' => $from, 'to' => $to ) ), 0 );
}

second_site();
second_give( 'recRUNREPORT00009', 100099, 'wpcpm_enrollment_changed' );
ck( 'an enrollment given to another account: the old one holds no stamp, no school, no program row and active 0', second_keys( 100009 ), array( 'wpcpm_student_active' => 0 ) );
ck( 'and the new one holds them', array( $GLOBALS['umeta'][100099]['wpcpm_student_record_id'], $GLOBALS['umeta'][100099]['wpcpm_student_institution'], $GLOBALS['umeta'][100099]['wpcpm_student_active'] ), array( 'recRUNREPORT00009', 'recRUNSCHOOL00003', 1 ) );
$second_views = shared_against_whole();
ck( 'key by key what a whole rebuild writes', $second_views[0], $second_views[1] );

second_site();
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT00008' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00008', array( 'name' => array( 'changed' => true ) ), 0 );
ck( 'an enrollment removed: its account holds no student key and active 0', second_keys( 100008 ), array( 'wpcpm_student_active' => 0 ) );
$second_views = shared_against_whole();
ck( 'key by key what a whole rebuild writes', $second_views[0], $second_views[1] );

second_site();
$GLOBALS['posts'][ rebuild_post( 'recRUNMENTOR00003' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00003', array( 'name' => array( 'changed' => true ) ), 0 );
ck( 'a mentor record removed: its account holds no list, no mentor stamp and active 0', second_keys( 200003 ), array( 'wpcpm_mentor_active' => 0 ) );
$second_views = shared_against_whole();
ck( 'key by key what a whole rebuild writes', $second_views[0], $second_views[1] );

second_site();
second_give( 'recRUNMENTOR00002', 200098, 'wpcpm_mentor_rec_changed' );
ck( 'a mentor record given to another account: the old one holds no list, no stamp and active 0', second_keys( 200002 ), array( 'wpcpm_mentor_active' => 0 ) );
ck( 'and the new one holds the list and the stamp', array( $GLOBALS['umeta'][200098]['wpcpm_mentor_record_id'], person_mentees( 200098 ) === array( 'recRUNREPORT00002', 'recRUNREPORT00006', 'recRUNREPORT00010' ) ), array( 'recRUNMENTOR00002', true ) );
$second_views = shared_against_whole();
ck( 'key by key what a whole rebuild writes', $second_views[0], $second_views[1] );

second_site();
$second_before = second_keys( 100010 );
second_give( 'recRUNREPORT00010', 100097, 'wpcpm_enrollment_changed' );
ck( 'an account that left one enrollment and holds another keeps its keys, of the other', array( $GLOBALS['umeta'][100010]['wpcpm_student_record_id'], $GLOBALS['umeta'][100010]['wpcpm_student_active'], $GLOBALS['umeta'][100097]['wpcpm_student_record_id'] ), array( 'recRUNREPORT90010', 1, 'recRUNREPORT00010' ) );
$second_views = shared_against_whole();
ck( 'key by key what a whole rebuild writes', $second_views[0], $second_views[1] );

// The stored list view row names the new account already, as a rebuild run between the move and its action leaves
// it: the old account is known from the action alone.
second_site();
foreach ( array( 'recRUNREPORT00012' => 100096, 'recRUNMENTOR00001' => 200098 ) as $second_key => $second_to ) {
	$second_list = get_option( WPCPM_People_Views::OPT_LIST );
	$second_list[ 0 === strpos( $second_key, 'recRUNMENTOR' ) ? 'mentors' : 'enrollments' ][ $second_key ]['user_id'] = $second_to;
	$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $second_list;
	second_give( $second_key, $second_to, 0 === strpos( $second_key, 'recRUNMENTOR' ) ? 'wpcpm_mentor_rec_changed' : 'wpcpm_enrollment_changed' );
}
ck( 'the account a record left, known from the action\'s user_id alone, is cleared: an enrollment\'s and a mentor record\'s', array( second_keys( 100012 ), array_keys( second_keys( 200001 ) ) ), array( array( 'wpcpm_student_active' => 0 ), array( 'wpcpm_mentor_active' ) ) );

second_site();
$GLOBALS['locks'][ WPCPM_Enrollments::lock_name( 100011, '' ) ] = 'another request';
second_give( 'recRUNREPORT00011', 100096, 'wpcpm_enrollment_changed' );
ck( 'the old account\'s lock held: its keys are not touched yet', $GLOBALS['umeta'][100011]['wpcpm_student_record_id'], 'recRUNREPORT00011' );
person_fire( 'shutdown' );
// The catch-up has the key alone: the old account is known from the stored list view's row, and its lock is still held.
person_run_event( 'wpcpm_people_views_catchup' );
ck( 'the catch-up, knowing the old account from the stored list view alone, waits for its lock: untouched, booked again', array( $GLOBALS['umeta'][100011]['wpcpm_student_record_id'], count( $GLOBALS['cron'] ) ), array( 'recRUNREPORT00011', 1 ) );
unset( $GLOBALS['locks'][ WPCPM_Enrollments::lock_name( 100011, '' ) ] );
while ( person_run_event( 'wpcpm_people_views_catchup' ) ) {
	// Each catch-up due runs once.
}
ck( 'put right by the catch-up: the old account cleared, the new one written', array( second_keys( 100011 ), $GLOBALS['umeta'][100096]['wpcpm_student_record_id'] ), array( array( 'wpcpm_student_active' => 0 ), 'recRUNREPORT00011' ) );
$second_views = shared_against_whole();
ck( 'key by key what a whole rebuild writes', $second_views[0], $second_views[1] );
$GLOBALS['people_on_site'] = false;

echo "\n-- a batch that dies, the runtime cache, the views lock kept while it writes, a mentor's students locked one at a time\n";

// A batch whose work ends the request: PHP runs no `finally` after a fatal error, but it runs the `shutdown`
// callbacks. Played here by running `shutdown` from inside the work, while the batch is still open and its queue
// still held, as a fatal leaves them; the work then returns, as nothing would after a real fatal.
shared_site();
$GLOBALS['cache_supports'] = false;
$dies_at_shutdown          = null;
// A request of its own: nothing is hooked to its shutdown yet.
$GLOBALS['hooks'] = array_values(
	array_filter(
		$GLOBALS['hooks'],
		static function ( $added ) {
			return 'shutdown' !== $added[0];
		}
	)
);
WPCPM_People_Views::batch(
	static function () use ( &$dies_at_shutdown, $school_one, $school_two ) {
		person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_INSTITUTION, $school_two );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'institution' => array( 'from' => $school_one, 'to' => $school_two ) ), 0 );
		person_set( 'recRUNREPORT00003', WPCPM_Enrollments::META_HOURS, '13' );
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00003', array( 'hours' => array( 'from' => '3', 'to' => '13' ) ), 0 );
		$GLOBALS['locks']['wpcpm_person_100003'] = 'another request';
		person_fire( 'shutdown' );
		unset( $GLOBALS['locks']['wpcpm_person_100003'] );
		$dies_at_shutdown = array( in_array( 'recRUNREPORT00001', person_roster( $school_two ), true ), in_array( 'recRUNREPORT00001', person_roster( $school_one ), true ), array_column( $GLOBALS['cron'], 'args' ) );
	}
);
ck( 'a batch whose work dies: at shutdown its people are rebuilt, and one whose lock is held is booked', $dies_at_shutdown, array( true, false, array( array( 'recRUNREPORT00003' ) ) ) );
while ( person_run_event( 'wpcpm_people_views_catchup' ) ) {
	// The catch-up booked at shutdown.
}
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and the catch-up leaves what a whole rebuild writes', $shared_each === $shared_whole, true );

// The views lock held when a batch ends: the keys are written, nothing shared; each person booked once.
shared_site();
$GLOBALS['locks']['wpcpm_people_views'] = 'another request';
person_record();
WPCPM_People_Views::batch(
	static function () {
		foreach ( array( 1, 3, 5 ) as $n ) {
			person_set( sprintf( 'recRUNREPORT%05d', $n ), WPCPM_Enrollments::META_HOURS, '21' );
			person_fire( 'wpcpm_enrollment_changed', sprintf( 'recRUNREPORT%05d', $n ), array( 'hours' => array( 'from' => '3', 'to' => '21' ) ), 0 );
		}
	}
);
$batch_written = person_written();
ck( 'the views lock held when a batch ends: nothing shared written, the keys are', array( $batch_written['options'], in_array( 'wpcpm_mentees', array_column( $batch_written['meta'], 1 ), true ), $GLOBALS['umeta'][100003]['wpcpm_student_program']['hours'] ), array( array(), false, '21' ) );
person_fire( 'shutdown' );
$batch_booked = array_column( $GLOBALS['cron'], 'args' );
sort( $batch_booked );
ck( 'each person booked once, after the shutdown try', $batch_booked, array( array( 'recRUNREPORT00001' ), array( 'recRUNREPORT00003' ), array( 'recRUNREPORT00005' ) ) );
unset( $GLOBALS['locks']['wpcpm_people_views'] );
while ( person_run_event( 'wpcpm_people_views_catchup' ) ) {
	// Each catch-up due runs once.
}
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'with the lock free the catch-ups write what a whole rebuild writes', array( $shared_each === $shared_whole, $GLOBALS['cron'] ), array( true, array() ) );

// The runtime cache is flushed only where the cache offers it.
shared_site();
$GLOBALS['cache_supports']  = false;
$GLOBALS['runtime_flushes'] = array();
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '7' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '3', 'to' => '7' ) ), 0 );
WPCPM_People_Views::rebuild_whole();
ck( 'a cache that offers no runtime flush: a rebuild and a whole rebuild call nothing, so nothing is done wrong', $GLOBALS['runtime_flushes'], array() );
$GLOBALS['cache_supports'] = true;
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_HOURS, '8' );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'hours' => array( 'from' => '7', 'to' => '8' ) ), 0 );
ck( 'a cache that offers it: flushed once per set', $GLOBALS['runtime_flushes'], array( 'flushed' ) );
$GLOBALS['runtime_flushes'] = array();
WPCPM_People_Views::rebuild_all();
ck( 'and once by the whole rebuild, right after it takes the views lock', $GLOBALS['runtime_flushes'], array( 'flushed' ) );
$GLOBALS['cache_supports'] = false;

// The whole rebuild reads the record again once it holds the views lock: a scan taken earlier in the process, and a
// change another request committed since, then the whole rebuild.
shared_site();
WPCPM_People_Views::roster_rows_for( $school_one );
shared_elsewhere( 'recRUNREPORT00003', WPCPM_Enrollments::META_HOURS, '66' );
WPCPM_People_Views::rebuild_all();
ck( 'a whole rebuild after another request\'s change holds the change, not the scan taken before', array( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00003']['hours'], WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00003']['hours'] ), array( '66', '66' ) );

// The views lock is kept while it writes: its time ran out between two shared writes, another request took it and
// wrote School 1's roster from the record; the first writes nothing more, and waits.
shared_site();
person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_INSTITUTION, $school_two );
$GLOBALS['expired'] = false;
$GLOBALS['kill']    = static function ( $kind, $name ) use ( $school_one, $school_two ) {
	if ( ! $GLOBALS['expired'] && 'option' === $kind && WPCPM_Roster_Index::option_name( $school_two ) === $name ) {
		$GLOBALS['expired']                     = true;
		$GLOBALS['locks']['wpcpm_people_views'] = 'another request';
		shared_elsewhere( 'recRUNREPORT00003', WPCPM_Enrollments::META_HOURS, '35' );
		posts_changed();
		WPCPM_Roster_Index::write_one( $school_one, WPCPM_People_Views::roster_rows_for( $school_one ) );
		// That request's own listener, which finds the views lock held by its own request and waits like any other.
		person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00003', array( 'hours' => array( 'from' => '3', 'to' => '35' ) ), 0 );
	}
};
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT00001', array( 'institution' => array( 'from' => $school_one, 'to' => $school_two ) ), 0 );
unset( $GLOBALS['kill'] );
ck( 'the views lock lost mid-write: the later state wins on School 1\'s roster and the first set waits', array( WPCPM_Roster_Index::rows( $school_one )['recRUNREPORT00003']['hours'], isset( get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001'] ) ? get_option( WPCPM_People_Views::OPT_LIST )['enrollments']['recRUNREPORT00001']['institution'] : null ), array( '35', $school_one ) );
unset( $GLOBALS['locks']['wpcpm_people_views'] );
person_fire( 'shutdown' );
while ( person_run_event( 'wpcpm_people_views_catchup' ) ) {
	// Each catch-up due runs once.
}
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and its people are rebuilt after: off School 1, every view a whole rebuild\'s', array( in_array( 'recRUNREPORT00001', person_roster( $school_one ), true ), $shared_each === $shared_whole ), array( false, true ) );

// A mentor's students are locked one at a time, for their own keys only, after the shared writes.
shared_site();
person_set( 'recRUNMENTOR00001', WPCPM_Mentor_Records::META_NAME, 'Mentor Renamed' );
$GLOBALS['saved_meanwhile'] = null;
$GLOBALS['kill']            = static function ( $kind, $name ) {
	if ( null === $GLOBALS['saved_meanwhile'] && 'option' === $kind && 0 === strpos( $name, 'wpcpm_roster_' ) ) {
		$token                      = WPCPM_Lock::take( 'wpcpm_person_100004', 30 );
		$GLOBALS['saved_meanwhile'] = '' !== $token;
		WPCPM_Lock::release( 'wpcpm_person_100004', $token );
	}
};
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'name' => array( 'changed' => true ) ), 0 );
unset( $GLOBALS['kill'] );
$mentor_takes = array();
foreach ( $GLOBALS['lock_log'] as $entry ) {
	if ( 'extend' !== $entry[0] ) {
		$mentor_takes[] = $entry[0] . ' ' . $entry[1];
	}
}
ck( 'a student who saves during a mentor\'s set is not refused', $GLOBALS['saved_meanwhile'], true );
ck( 'the mentor\'s lock and the views lock for the shared writes; then each student\'s lock alone, for its keys, let go at once', $mentor_takes, array( 'take wpcpm_person_200001', 'take wpcpm_people_views', 'take wpcpm_person_100004', 'release wpcpm_person_100004', 'release wpcpm_people_views', 'take wpcpm_person_100001', 'release wpcpm_person_100001', 'take wpcpm_person_100004', 'release wpcpm_person_100004', 'take wpcpm_person_100007', 'release wpcpm_person_100007', 'release wpcpm_person_200001' ) );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and every view is a whole rebuild\'s', $shared_each === $shared_whole, true );
$GLOBALS['people_on_site'] = true;
// An account that is a person of the set whose lock is refused, and also a student of the mentor whose change it is:
// Mentor 001's own account takes a track with Mentor 001. Its keys wait for its lock, then the catch-up writes them.
shared_site();
enrollment( 'private', 200001, array( 'key' => 'recRUNREPORT90040', 'name' => 'Mentor 001', 'email' => 'mentor001@example.org', 'track' => 'developer', 'status' => 'Developer Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => $school_one, 'mentor' => 'recRUNMENTOR00001', 'start' => '2026-09-01' ), array( 'students' => 'recRUNSTUDNT90040', 'reports' => 'recRUNREPORT90040' ) );
WPCPM_People_Views::rebuild_all();
$GLOBALS['cron']                         = array();
$GLOBALS['locks']['wpcpm_person_200001'] = 'another request';
person_set( 'recRUNMENTOR00001', WPCPM_Mentor_Records::META_NAME, 'Mentor Renamed' );
person_record();
person_fire( 'wpcpm_mentor_rec_changed', 'recRUNMENTOR00001', array( 'name' => array( 'changed' => true ) ), 0 );
ck( 'a student of the changed mentor whose lock the set was refused: no student key of its account is written without the lock (its mentor\'s list, a shared view, is)', array( array_values( array_filter( person_written()['meta'], static function ( $write ) { return 200001 === $write[0] && 0 === strpos( $write[1], 'wpcpm_student_' ); } ) ), $GLOBALS['umeta'][200001]['wpcpm_student_mentor']['name'], $GLOBALS['umeta'][100001]['wpcpm_student_mentor']['name'] ), array( array(), 'Mentor 001', 'Mentor Renamed' ) );
person_fire( 'shutdown' );
$refused_booked = array_column( $GLOBALS['cron'], 'args' );
sort( $refused_booked );
ck( 'it is deferred: booked by the shutdown try with the mentor', $refused_booked, array( array( 'recRUNMENTOR00001' ), array( 'recRUNREPORT90040' ) ) );
unset( $GLOBALS['locks']['wpcpm_person_200001'] );
while ( person_run_event( 'wpcpm_people_views_catchup' ) ) {
	// Each catch-up due runs once.
}
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and the catch-up writes its keys once the lock is free: every view a whole rebuild\'s', array( $GLOBALS['umeta'][200001]['wpcpm_student_mentor']['name'], $shared_each === $shared_whole ), array( 'Mentor Renamed', true ) );
$GLOBALS['people_on_site'] = false;

echo "\n-- one roster row per enrollment: two programs that came from one Students row\n";

/**
 * The facts a school reads of a roster row, null for a row the roster does not hold.
 *
 * @param array  $rows Rows keyed as the roster files them.
 * @param string $key  The key looked up.
 * @return array|null
 */
function per_enrollment_facts( array $rows, $key ) {
	if ( ! isset( $rows[ $key ] ) || ! is_array( $rows[ $key ] ) ) {
		return null;
	}

	return array_intersect_key( $rows[ $key ], array_flip( array( 'record_id', 'status', 'institution', 'start', 'end', 'mentor_name', 'team', 'hours', 'reports', 'user_id' ) ) );
}

/** The signed-up count of each cohort on one school's stored counts. */
function per_enrollment_signed_up( $school ) {
	$counts = WPCPM_Roster_Index::counts()['institutions'];
	$out    = array();

	foreach ( isset( $counts[ $school ] ) ? $counts[ $school ] : array() as $cohort => $entry ) {
		$out[ $cohort ] = $entry['signed_up'];
	}

	ksort( $out );

	return $out;
}

/**
 * Seed the second-program site: four students at two schools, with Mentor 001, 002 and 003 (inactive) in turn.
 * Student 0001 took a second program after the first, made in the base by switching the same Students row, so both
 * enrollments carry recRUNSTUDNT00001: the current one at School 1, the closed one at School 2, apart in every fact
 * a school reads. Student 0002 took two programs at School 2, a cohort apart. Student 0003 has a second program made
 * on the site, at School 1.
 */
function per_enrollment_site() {
	rebuild_site( 4, 2, 2, 1 );
	person_set( 'recRUNREPORT00001', WPCPM_Enrollments::META_ANSWERS, array( 'Main Contribution Team' => 'Polyglots' ) );
	enrollment( 'private', 100001, array( 'key' => 'recRUNREPORT80001', 'name' => 'Student 0001', 'email' => 'student0001@example.edu', 'username' => 'student0001', 'track' => 'designer', 'status' => 'Designer Track', 'state' => WPCPM_Enrollment_States::GRADUATED, 'closed_from' => WPCPM_Enrollment_States::ENROLLED, 'institution' => 'recRUNSCHOOL00002', 'mentor' => 'recRUNMENTOR00002', 'start' => '2026-02-01', 'end' => '2026-06-30', 'hours' => '88', 'answers' => array( 'Main Contribution Team' => 'Training' ) ), array( 'students' => 'recRUNSTUDNT00001', 'reports' => 'recRUNREPORT80001' ) );
	enrollment( 'private', 100002, array( 'key' => 'recRUNREPORT80002', 'name' => 'Student 0002', 'email' => 'student0002@example.edu', 'username' => 'student0002', 'track' => 'designer', 'status' => 'Designer Track', 'state' => WPCPM_Enrollment_States::GRADUATED, 'closed_from' => WPCPM_Enrollment_States::ENROLLED, 'institution' => 'recRUNSCHOOL00002', 'mentor' => 'recRUNMENTOR00001', 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '60' ), array( 'students' => 'recRUNSTUDNT00002', 'reports' => 'recRUNREPORT80002' ) );
	enrollment( 'private', 100003, array( 'key' => 'enrSITEMADEROW003', 'name' => 'Student 0003', 'email' => 'student0003@example.edu', 'username' => 'student0003', 'track' => 'developer', 'status' => '', 'state' => WPCPM_Enrollment_States::REGISTERED, 'current' => '', 'institution' => 'recRUNSCHOOL00001', 'mentor' => '', 'start' => '2027-02-01' ), array() );
	$GLOBALS['cron']  = array();
	$GLOBALS['locks'] = array();
}

$school_one = 'recRUNSCHOOL00001';
$school_two = 'recRUNSCHOOL00002';

$GLOBALS['people_on_site'] = true;
per_enrollment_site();

$two_one = WPCPM_People_Views::roster_rows_for( $school_one );
$two_two = WPCPM_People_Views::roster_rows_for( $school_two );

ck( 'two programs of one Students row at two schools: each school\'s roster holds one row per enrollment, filed by the enrollment\'s key', array( array_keys( $two_one ), array_keys( $two_two ) ), array( array( 'recRUNREPORT00001', 'recRUNREPORT00003', 'enrSITEMADEROW003' ), array( 'recRUNREPORT00002', 'recRUNREPORT00004', 'recRUNREPORT80001', 'recRUNREPORT80002' ) ) );
ck( 'School 1 holds the current program\'s row, with its own facts', per_enrollment_facts( $two_one, 'recRUNREPORT00001' ), array( 'record_id' => 'recRUNREPORT00001', 'status' => 'Developer Track', 'institution' => $school_one, 'start' => '2026-09-01', 'end' => '', 'mentor_name' => 'Mentor 001', 'team' => 'Polyglots', 'hours' => '3', 'reports' => array( 'recRUNREPORT00001' ), 'user_id' => 100001 ) );
ck( 'School 2 holds the closed program\'s row, with its own facts', per_enrollment_facts( $two_two, 'recRUNREPORT80001' ), array( 'record_id' => 'recRUNREPORT80001', 'status' => 'Graduate', 'institution' => $school_two, 'start' => '2026-02-01', 'end' => '2026-06-30', 'mentor_name' => 'Mentor 002', 'team' => 'Training', 'hours' => '88', 'reports' => array( 'recRUNREPORT80001' ), 'user_id' => 100001 ) );
ck( 'and neither holds the other\'s: no row of School 1 says Training or 88 hours, no row of School 2 is the current program\'s', array( in_array( 'Training', array_column( $two_one, 'team' ), true ), in_array( '88', array_column( $two_one, 'hours' ), true ), in_array( 'recRUNREPORT00001', array_column( $two_two, 'record_id' ), true ), in_array( 'recRUNSTUDNT00001', array_column( $two_one + $two_two, 'record_id' ), true ) ), array( false, false, false, false ) );
ck(
	'two programs of one Students row at one school: two rows, each in its own cohort with its own facts',
	array( per_enrollment_facts( $two_two, 'recRUNREPORT00002' ), per_enrollment_facts( $two_two, 'recRUNREPORT80002' ), isset( $two_two['recRUNREPORT00002'], $two_two['recRUNREPORT80002'] ) ? array( WPCPM_Cohort::key( $two_two['recRUNREPORT00002']['start'] ), WPCPM_Cohort::key( $two_two['recRUNREPORT80002']['start'] ) ) : null ),
	array(
		array( 'record_id' => 'recRUNREPORT00002', 'status' => 'Developer Track', 'institution' => $school_two, 'start' => '2026-09-01', 'end' => '', 'mentor_name' => 'Mentor 002', 'team' => '', 'hours' => '3', 'reports' => array( 'recRUNREPORT00002' ), 'user_id' => 100002 ),
		array( 'record_id' => 'recRUNREPORT80002', 'status' => 'Graduate', 'institution' => $school_two, 'start' => '2025-09-01', 'end' => '2026-01-31', 'mentor_name' => 'Mentor 001', 'team' => '', 'hours' => '60', 'reports' => array( 'recRUNREPORT80002' ), 'user_id' => 100002 ),
		array( '2026-H2', '2025-H2' ),
	)
);
ck(
	'a site-made enrollment\'s row is as before: filed and named by its own key, no Students Reports row',
	isset( $two_one['enrSITEMADEROW003'] ) ? $two_one['enrSITEMADEROW003'] : null,
	array(
		'record_id'      => 'enrSITEMADEROW003',
		'name'           => 'Student 0003',
		'email'          => 'student0003@example.edu',
		'email_key'      => 'student0003@example.edu',
		'status'         => '',
		'institution'    => $school_one,
		'start'          => '2027-02-01',
		'end'            => '',
		'has_mentor'     => false,
		'username'       => 'student0003',
		'field_of_study' => '',
		'tutor'          => '',
		'mentor_name'    => '',
		'team'           => '',
		'website'        => '',
		'hours'          => '',
		'import_key'     => '',
		'reports'        => array(),
		'user_id'        => 100003,
		'touched'        => 0,
	)
);

WPCPM_People_Views::rebuild_all();
ck( 'the whole rebuild stores each school\'s roster with those rows', array( person_roster( $school_one ), person_roster( $school_two ), per_enrollment_facts( WPCPM_Roster_Index::rows( $school_one ), 'recRUNREPORT00001' ) === per_enrollment_facts( $two_one, 'recRUNREPORT00001' ), per_enrollment_facts( WPCPM_Roster_Index::rows( $school_two ), 'recRUNREPORT80001' ) === per_enrollment_facts( $two_two, 'recRUNREPORT80001' ) ), array( array( 'recRUNREPORT00001', 'recRUNREPORT00003', 'enrSITEMADEROW003' ), array( 'recRUNREPORT00002', 'recRUNREPORT00004', 'recRUNREPORT80001', 'recRUNREPORT80002' ), true, true ) );
ck( 'and each school\'s counts count its enrollments, cohort by cohort', array( per_enrollment_signed_up( $school_one ), per_enrollment_signed_up( $school_two ) ), array( array( '2026-H2' => 2, '2027-H1' => 1 ), array( '2025-H2' => 1, '2026-H1' => 1, '2026-H2' => 2 ) ) );

// One person's rebuild: the closed program moves from School 2 to School 1, where the current program is.
$two_kept = WPCPM_Roster_Index::rows( $school_one );
$two_kept = isset( $two_kept['recRUNREPORT00001'] ) ? serialize( $two_kept['recRUNREPORT00001'] ) : null;
person_set( 'recRUNREPORT80001', WPCPM_Enrollments::META_INSTITUTION, $school_one );
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT80001', array( 'institution' => array( 'from' => $school_two, 'to' => $school_one ) ), 0 );
$two_rows = WPCPM_Roster_Index::rows( $school_one );
ck( 'one enrollment moved to another school: its row leaves the old school with no copy left, and joins the new one', array( person_roster( $school_one ), person_roster( $school_two ) ), array( array( 'recRUNREPORT00001', 'recRUNREPORT00003', 'recRUNREPORT80001', 'enrSITEMADEROW003' ), array( 'recRUNREPORT00002', 'recRUNREPORT00004', 'recRUNREPORT80002' ) ) );
ck( 'the moved row keeps its own facts on its new school', per_enrollment_facts( $two_rows, 'recRUNREPORT80001' ), array( 'record_id' => 'recRUNREPORT80001', 'status' => 'Graduate', 'institution' => $school_one, 'start' => '2026-02-01', 'end' => '2026-06-30', 'mentor_name' => 'Mentor 002', 'team' => 'Training', 'hours' => '88', 'reports' => array( 'recRUNREPORT80001' ), 'user_id' => 100001 ) );
ck( 'and the other enrollment of the same Students row keeps its row untouched, byte for byte', null !== $two_kept && isset( $two_rows['recRUNREPORT00001'] ) && serialize( $two_rows['recRUNREPORT00001'] ) === $two_kept, true );
ck( 'and each school\'s counts follow', array( per_enrollment_signed_up( $school_one ), per_enrollment_signed_up( $school_two ) ), array( array( '2026-H1' => 1, '2026-H2' => 2, '2027-H1' => 1 ), array( '2025-H2' => 1, '2026-H2' => 2 ) ) );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and every view is a whole rebuild\'s', $shared_each === $shared_whole, true );

// One person's rebuild: the closed program is removed.
$two_kept = WPCPM_Roster_Index::rows( $school_one );
$two_kept = isset( $two_kept['recRUNREPORT00001'] ) ? serialize( $two_kept['recRUNREPORT00001'] ) : null;
$GLOBALS['posts'][ rebuild_post( 'recRUNREPORT80001' ) ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
person_record();
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT80001', array( 'name' => array( 'changed' => true ) ), 0 );
$two_rows = WPCPM_Roster_Index::rows( $school_one );
ck( 'one enrollment removed: its row goes, and the other enrollment of the same Students row keeps its row untouched', array( person_roster( $school_one ), null !== $two_kept && isset( $two_rows['recRUNREPORT00001'] ) && serialize( $two_rows['recRUNREPORT00001'] ) === $two_kept ), array( array( 'recRUNREPORT00001', 'recRUNREPORT00003', 'enrSITEMADEROW003' ), true ) );
list( $shared_each, $shared_whole ) = shared_against_whole();
ck( 'and every view is a whole rebuild\'s', $shared_each === $shared_whole, true );

echo "\n-- one roster row per enrollment: with the setting off, nothing changes\n";

// The sync's rows, filed by Students ID, as it writes them today; the record holds two programs of one Students row.
$GLOBALS['people_on_site'] = false;
per_enrollment_site();
$GLOBALS['hooks'] = array();
WPCPM_People_Views::init();
$off_sync = static function ( $students, $school, $hours ) {
	return array_combine( WPCPM_Roster_Index::KEYS, array( $students, 'Student', 'student@example.edu', 'student@example.edu', 'Developer Track', $school, '2026-09-01', '', true, 'student', '', '', 'Mentor 001', '', '', $hours, '', array(), 100001, 0 ) );
};
WPCPM_Roster_Index::write_all(
	array(
		$school_one => array( 'recRUNSTUDNT00001' => $off_sync( 'recRUNSTUDNT00001', $school_one, '3' ), 'recRUNSTUDNT00003' => $off_sync( 'recRUNSTUDNT00003', $school_one, '3' ) ),
		$school_two => array( 'recRUNSTUDNT00002' => $off_sync( 'recRUNSTUDNT00002', $school_two, '3' ), 'recRUNSTUDNT00004' => $off_sync( 'recRUNSTUDNT00004', $school_two, '3' ) ),
	),
	array(),
	array(),
	array(),
	1764000000
);
$off_options = static function () {
	$held = array();
	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( 0 === strpos( $name, WPCPM_Roster_Index::OPT_PREFIX ) ) {
			$held[ $name ] = $value;
		}
	}
	ksort( $held );
	return serialize( $held );
};
$off_before = $off_options();
person_record();
$off_answers = array( WPCPM_People_Views::rebuild_all(), WPCPM_People_Views::write_rosters() );
person_set( 'recRUNREPORT80001', WPCPM_Enrollments::META_INSTITUTION, $school_one );
person_fire( 'wpcpm_enrollment_changed', 'recRUNREPORT80001', array( 'institution' => array( 'from' => $school_two, 'to' => $school_one ) ), 0 );
person_fire( 'wpcpm_enrollment_moved', 'recRUNREPORT00001', 'enrolled', 'paused', 0 );
person_fire( 'wpcpm_enrollment_made', 'enrSITEMADEROW003', 'registered', 0, 'registration' );
$off_roster_writes = array_values( array_filter( person_written()['options'], static function ( $name ) { return 0 === strpos( $name, WPCPM_Roster_Index::OPT_PREFIX ); } ) );
ck( 'with the setting off, the whole rebuild and write_rosters() are refused and the listeners write no roster', array( is_wp_error( $off_answers[0] ) ? $off_answers[0]->get_error_code() : $off_answers[0], is_wp_error( $off_answers[1] ) ? $off_answers[1]->get_error_code() : $off_answers[1], $off_roster_writes ), array( 'wpcpm_people_views_off', 'wpcpm_people_views_off', array() ) );
ck( 'and every stored roster option, the sync\'s rows filed by Students ID, is byte for byte as before', $off_options() === $off_before, true );
ck( 'the sync\'s rows are still filed by Students ID', array( person_roster( $school_one ), person_roster( $school_two ) ), array( array( 'recRUNSTUDNT00001', 'recRUNSTUDNT00003' ), array( 'recRUNSTUDNT00002', 'recRUNSTUDNT00004' ) ) );

// ---------------------------------------------------------------------------
// Enrolled again: a move writes the state and never the track's status, so the words an enrollment stores can be those of
// the state it left. An enrolled student is named by the track the record holds, never by "Dropped out" or "Paused", is
// current, and is on the mentor's list; one with no track the site knows says none and is still current and listed.
// ---------------------------------------------------------------------------
$again_mentor = 'recMENTORAGAIN001';
$again_left   = array(
	'recAGAINREPRT0001' => array( 100101, 'Dropped out', 'developer', 'Developer Track' ),
	'recAGAINREPRT0002' => array( 100102, 'Paused', 'designer', 'Designer Track' ),
	'recAGAINREPRT0003' => array( 100103, 'Pending graduation', 'developer', 'Developer Track' ),
	'recAGAINREPRT0004' => array( 100104, 'Interested', 'designer', 'Designer Track' ),
	'recAGAINREPRT0005' => array( 100105, '', 'developer', 'Developer Track' ),
	'recAGAINREPRT0006' => array( 100106, 'Dropped out', '', '' ),
	'recAGAINREPRT0007' => array( 100107, 'Paused', 'a-track-taken-down', '' ),
);

foreach ( $again_left as $again_key => $again_row ) {
	enrollment( 'private', $again_row[0], array( 'key' => $again_key, 'name' => 'Student Again', 'email' => strtolower( $again_key ) . '@example.test', 'track' => $again_row[2], 'status' => $again_row[1], 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => $school_a, 'mentor' => $again_mentor, 'start' => '2026-09-01' ), array( 'students' => str_replace( 'REPRT', 'STUDN', $again_key ), 'reports' => $again_key ) );
}

// One the fill keeps as it is: enrolled, at a status that is on neither of the sync's lists and maps to enrolled.
enrollment( 'private', 100108, array( 'key' => 'recAGAINREPRT0008', 'name' => 'Student Again', 'email' => 'again-eight@example.test', 'track' => '', 'status' => 'Translator Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => $school_a, 'mentor' => $again_mentor, 'start' => '2026-09-01' ), array( 'students' => 'recAGAINSTUDN0008', 'reports' => 'recAGAINREPRT0008' ) );
posts_changed();

// And one on a track taken down since: its words map to no state, are its own, and stay.
enrollment( 'private', 100109, array( 'key' => 'recAGAINREPRT0009', 'name' => 'Student Again', 'email' => 'again-nine@example.test', 'track' => 'old', 'status' => 'Old Track', 'state' => WPCPM_Enrollment_States::ENROLLED, 'current' => '1', 'institution' => $school_a, 'mentor' => $again_mentor, 'start' => '2026-09-01' ), array( 'students' => 'recAGAINSTUDN0009', 'reports' => 'recAGAINREPRT0009' ) );
posts_changed();

$again_list = array_column( WPCPM_People_Views::mentees_for( $again_mentor ), null, 'record_id' );

foreach ( $again_left as $again_key => $again_row ) {
	$again_said = '' === $again_row[1] ? 'no words' : '"' . $again_row[1] . '"';
	$again_on   = '' === $again_row[3] ? 'no track the site knows' : $again_row[3];
	$again_keys = WPCPM_People_Views::account_keys_for( $again_row[0] );

	ck( "enrolled again, stored with $again_said and $again_on: the mentor's list has the student, under the track, as current", isset( $again_list[ $again_key ] ) ? array( $again_list[ $again_key ]['status'], $again_list[ $again_key ]['is_past'] ) : 'not on the list', array( $again_row[3], false ) );
	ck( "enrolled again, stored with $again_said and $again_on: the account is current and its program row says the track", array( $again_keys['wpcpm_student_active'], $again_keys['wpcpm_student_program']['program'], $again_keys['wpcpm_student_program']['is_past'] ), array( 1, $again_row[3], false ) );
	ck( "enrolled again, stored with $again_said and $again_on: a course is named only when there is a track", isset( $again_keys['wpcpm_student_course'] ) ? $again_keys['wpcpm_student_course'] : '', $again_row[3] );
}

// Their rows on the school's roster: one with a track says it, and one with none says it is enrolled, which an empty
// status alone does not, and is counted and grouped as on the program.
$again_rows  = WPCPM_People_Views::roster_rows_for( $school_a );
$again_flags = array();

foreach ( $again_left as $again_key => $again_row ) {
	$again_flags[] = isset( $again_rows[ $again_key ] ) ? array( $again_rows[ $again_key ]['status'], WPCPM_Roster_Index::is_enrolled_bare( $again_rows[ $again_key ] ) ) : 'no row';
}

ck( 'enrolled again, the school\'s rows: the track where there is one, and "enrolled" said only where there is none', $again_flags, array( array( 'Developer Track', false ), array( 'Designer Track', false ), array( 'Developer Track', false ), array( 'Designer Track', false ), array( 'Developer Track', false ), array( '', true ), array( '', true ) ) );
ck( 'and such a row is on the program, no registration in review', array( WPCPM_Cohort::participation( array( $again_rows['recAGAINREPRT0006'] ), '2026-H2' )['active'], WPCPM_Cohort::participation( array( $again_rows['recAGAINREPRT0006'] ), '2026-H2' )['other'] ), array( 1, 0 ) );

$again_other = WPCPM_People_Views::account_keys_for( 100108 );
ck( 'an enrolled status on neither of the sync\'s lists is left as the fill found it: its own words, on no list', array( $again_other['wpcpm_student_program']['program'], $again_other['wpcpm_student_active'], isset( $again_list['recAGAINREPRT0008'] ) ), array( 'Translator Track', 0, false ) );
ck( 'an enrolled student whose track was taken down keeps that track\'s words', WPCPM_People_Views::account_keys_for( 100109 )['wpcpm_student_program']['program'], 'Old Track' );

// The list is kept while what it was made of is the same: a track or a status changed in the same request is in the next one.
$again_says   = static function ( $key ) use ( $again_mentor ) {
	$row = array_column( WPCPM_People_Views::mentees_for( $again_mentor ), null, 'record_id' )[ $key ] ?? null;

	return null === $row ? 'not on the list' : array( $row['status'], $row['is_past'] );
};
$again_tracks = WPCPM_Tracks::live();
$again_words  = $GLOBALS['settings'];
$again_read   = array( $again_says( 'recAGAINREPRT0002' ) );
$GLOBALS['opts']['wpcpm_tracks'] = array_diff_key( $again_tracks, array( 'Designer Track' => true ) );
WPCPM_Tracks::flush();
$again_read[]                    = $again_says( 'recAGAINREPRT0002' );
$GLOBALS['opts']['wpcpm_tracks'] = $again_tracks;
WPCPM_Tracks::flush();
$again_read[] = $again_says( 'recAGAINREPRT0002' );
ck( 'a track taken down in the same request is off the mentor\'s list, and back on it with the track', $again_read, array( array( 'Designer Track', false ), array( '', false ), array( 'Designer Track', false ) ) );

$again_read                       = array( $again_says( 'recAGAINREPRT0008' ) );
$GLOBALS['settings']['past_statuses'][] = 'Translator Track';
$again_read[]                     = $again_says( 'recAGAINREPRT0008' );
$GLOBALS['settings']              = $again_words;
$again_read[]                     = $again_says( 'recAGAINREPRT0008' );
ck( 'and a status put on the settings\' past list in the same request brings its student onto it', $again_read, array( 'not on the list', array( 'Translator Track', true ), 'not on the list' ) );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail > 0 ? 1 : 0 );
