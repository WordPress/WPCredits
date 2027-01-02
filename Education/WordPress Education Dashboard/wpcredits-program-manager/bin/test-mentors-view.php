<?php
/**
 * The Mentors view of the Administrator Dashboard: every live mentor record with its country, current students, start
 * and state, filtered by state and found by name, address or WordPress.org username, from the record in both modes.
 *
 * What is pinned here and why:
 *
 * - **The public face:** `render()`, `counts()` and `forget()`, a final class, no hook and no `init()`; the
 *   four private names of the view and its three states, equal to the dashboard's own where it defines them.
 * - **The lede and the filter** count from the list view: the active mentors and those of them with no current student
 *   (the lede's two counts), Active, Inactive and All, which a search never narrows. A mentor's current students are the
 *   list's enrollments at a current state whose mentor is the key, compared exactly; a removed enrollment is not in the
 *   list, a graduated one is not current.
 * - **The rows:** ordered by name without regard to accents or letter case, then by key; a removed mentor in none; the
 *   name the row's one link to the card; a country kept as a Countries record ID, or none, is drawn "Not recorded",
 *   never the ID; a start of 0 is "Not recorded"; the state a green or a neutral tag; the address and the profile never
 *   leave the class.
 * - **Find:** a name (accents and letter case aside), an address (letter case aside) or a WordPress.org username, typed
 *   as the username, an address of the profile or with an at sign; never an account's login. The profiles are read only
 *   when a find is asked, from the meta primed once.
 * - **The read:** the list view is read once a request, never a record at a time.
 * - **The setting off:** the same drawing and, once, after the head and the messages, the muted line; no form but the one
 *   that gets, no button but Find, nothing written, no request. A viewer who does not manage the program gets nothing.
 * - **The card:** with a mentor asked for and the card's class loaded, only the card's `render()` runs, with the key
 *   trimmed and the frame; with the class not loaded, the list.
 * - **Layout:** five cases the harness draws, on the `administrator/mentors` surface.
 *
 * The stand-ins and the record are those of bin/test-people-views.php: the real store, the mentor records, the people
 * and the views run here, the list written by `write_list()`.
 *
 * Run from the plugin root:  php bin/test-mentors-view.php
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

	// As core fills an account: its address and roles, from the stand-in's users table.
	public function __construct( $id = 0 ) {
		$this->ID         = (int) $id;
		$this->user_email = isset( $GLOBALS['user_emails'][ $this->ID ] ) ? $GLOBALS['user_emails'][ $this->ID ] : '';
		$this->roles      = isset( $GLOBALS['user_roles'][ $this->ID ] ) ? $GLOBALS['user_roles'][ $this->ID ] : array();
		$this->user_login = isset( $GLOBALS['user_logins'][ $this->ID ] ) ? $GLOBALS['user_logins'][ $this->ID ] : '';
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

require_once __DIR__ . '/stubs/plain-address.php';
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

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

// ------------------------------------------------------------------ what the view reads of WordPress and the parts
define( 'DAY_IN_SECONDS', 86400 );

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function is_admin() { return false; }
function wp_date( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function date_i18n( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
require_once __DIR__ . '/stubs/add-query-arg.php';
// The letters of the suite's names, taken off as core's own takes them.
function remove_accents( $text, $locale = '' ) {
	$GLOBALS['accent_calls'] = ( $GLOBALS['accent_calls'] ?? 0 ) + 1;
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

function get_current_user_id() {
	return (int) ( $GLOBALS['uid'] ?? 0 );
}

// What the list's foot and its file ask of WordPress.
$GLOBALS['nonce_ok'] = true;
$GLOBALS['referer']  = array();
$GLOBALS['sent']     = array();
$GLOBALS['died']     = '';
$GLOBALS['combos']   = array();
define( 'OBJECT', 'OBJECT' );
define( 'ARRAY_N', 'ARRAY_N' );

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}

function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" id="' . $name . '" name="' . $name . '" value="nonce-' . $action . '" />';

	if ( $display ) {
		echo $field;
	}

	return $field;
}

function wp_create_nonce( $action = -1 ) {
	return 'nonce-' . $action;
}

// Passes only for the action the foot is made with, in the query argument the foot prints, holding the value it prints.
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$GLOBALS['referer'][] = array( $action, $query_arg );

	if ( empty( $GLOBALS['nonce_ok'] ) || 'wpcpm_mentors_csv' !== $action || '_wpnonce' !== $query_arg || ( $_REQUEST[ $query_arg ] ?? null ) !== 'nonce-wpcpm_mentors_csv' ) {
		throw new Exception( 'wp_die:403:The link you followed has expired.' );
	}

	return 1;
}

function wp_die( $message = '', $code = 0 ) {
	throw new Exception( 'wp_die:' . $code . ':' . $message );
}

function nocache_headers() {
	$GLOBALS['sent'][] = 'nocache_headers';
}

function maybe_unserialize( $value ) {
	return is_string( $value ) && 1 === preg_match( '/^(a|s|i|b|d|N)[:;]/', $value ) ? unserialize( $value ) : $value;
}

/** The database as far as the list reads it: each query kept, and one meta key of some posts answered from the suite's post meta, a list as the database holds one (serialized). */
class Suite_Wpdb {
	public $postmeta = 'wp_postmeta';
	public $queries  = array();

	public function prepare( $query, ...$args ) {
		if ( isset( $args[0] ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$at = 0;

		return preg_replace_callback(
			'/%[sd]/',
			static function ( $mark ) use ( &$args, &$at ) {
				$value = $args[ $at++ ];

				return '%d' === $mark[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

	public function get_results( $query, $output = OBJECT ) {
		$this->queries[] = $query;
		$out             = array();

		if ( 1 !== preg_match( "/meta_key = '([^']*)'/", $query, $key ) || 1 !== preg_match( '/post_id IN \( ?([0-9, ]*) ?\)/', $query, $ids ) ) {
			return $out;
		}

		foreach ( array_filter( array_map( 'trim', explode( ',', $ids[1] ) ), 'strlen' ) as $id ) {
			if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key[1] ] ) ) {
				$held = $GLOBALS['pmeta'][ (int) $id ][ $key[1] ][0];
				$row  = array( 'post_id' => (string) (int) $id, 'meta_value' => is_array( $held ) ? serialize( $held ) : (string) $held );

				if ( ARRAY_N === $output ) {
					$row = array_values( $row );
				} elseif ( OBJECT === $output ) {
					$row = (object) $row;
				}

				$out[] = $row;
			}
		}

		return $out;
	}
}

$GLOBALS['wpdb'] = new Suite_Wpdb();

/** The one combobox of the dashboards, as far as the view draws it: a select that says what it was asked. */
class WPCPM_Dashboards {
	public static function render_combo( array $args ) {
		$GLOBALS['combos'][] = $args;
		$label_class = '' !== (string) ( $args['label_class'] ?? '' ) ? ' class="' . esc_attr( $args['label_class'] ) . '"' : '';
		$box_class   = '' !== (string) ( $args['box_class'] ?? '' ) ? ' class="' . esc_attr( $args['box_class'] ) . '"' : '';
		echo '<label' . $label_class . ' for="' . esc_attr( $args['id'] ) . '">' . esc_html( $args['label'] ) . '</label><select' . $box_class . ' name="' . esc_attr( $args['name'] ) . '" id="' . esc_attr( $args['id'] ) . '">';

		foreach ( $args['options'] as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . ( (string) $value === (string) $args['current'] ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}

		echo '</select>';
	}
}

/** The dashboard's address of a view, as the page prints it. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG = 'wpcpm_view';

	public static function view_url( $view = 'overview' ) {
		return wpcpm_test_view_address( 'https://example.org/administrator-dashboard/?wpcpm_view=' . $view, (string) $view );
	}
}

/** The mail, with nothing in its queue and nothing on hold. */
class WPCPM_Mail {
	const STAMPS = array( 'wpcpm_mentor' => 'wpcpm_mentor_invited' );
	public static function invite_progress() { return array( 'running' => false, 'sent' => 0, 'total' => 0, 'waiting' => 0, 'count' => '', 'detail' => '' ); }
	public static function queue() { return array(); }
	public static function run() { return array(); }
	public static function is_held( $id ) { return false; }
}
function cache_users( $ids ) {}
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function esc_attr_e( $s, $d = null ) { echo esc_attr( $s ); }
function esc_html_e( $s, $d = null ) { echo esc_html( $s ); }
function selected( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? ' selected="selected"' : ''; if ( $echo ) { echo $out; } return $out; }
function checked( $a, $b = true, $echo = true ) { $out = (string) $a === (string) $b ? ' checked="checked"' : ''; if ( $echo ) { echo $out; } return $out; }
function wp_enqueue_script( $handle = '' ) {}
function wp_style_is( $handle, $list = 'enqueued' ) { return true; }
function wp_script_is( $handle, $list = 'enqueued' ) { return true; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( (string) $url, $part ); }
function wp_parse_str( $input, &$result ) { parse_str( (string) $input, $result ); }
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); }

/** The freeze of the record, as the release's own class answers it; the view never asks. */
class WPCPM_People_Freeze {
	public static function holds() {
		return ! empty( $GLOBALS['frozen'] );
	}

	public static function holds_fresh() {
		return self::holds();
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
// What the list asks beside the store (1.123.141): the invitations, when each was last seen, and several mentors at once.
// Their own suite is bin/test-mentors-bulk.php; here they are the real ones, over a store in which nobody was invited.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-sign-ins.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-engagement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-bulk-view.php';

$view_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-view.php';
$view_here = file_exists( $view_file );

if ( $view_here ) {
	require_once $view_file;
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
function seed( $type, $status, $title, $author, array $meta ) {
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

/** A mentor's fields: the ones the view reads, the rest as the record keeps them. */
function mentor_fields( $key, $name, $state, $email, array $over = array() ) {
	return array_merge(
		array(
			'key'     => $key,
			'state'   => $state,
			'name'    => $name,
			'email'   => $email,
			'profile' => '',
			'country' => '',
			'since'   => 0,
		),
		$over
	);
}

function enrollment_fields( $key, $state, $mentor, $n ) {
	return array(
		'key'         => $key,
		'name'        => 'Student ' . $n,
		'email'       => 'student.' . $n . '@example.org',
		'track'       => 'developer',
		'status'      => 'Developer Track',
		'state'       => $state,
		'institution' => 'recSCHOOLA0000001',
		'mentor'      => $mentor,
		'start'       => '2026-09-01',
	);
}

WPCPM_Enrollments::register_post_status();

$removed = WPCPM_People_Keys::STATUS_REMOVED;

$m1 = 'mntSITE0000000001';
$m2 = 'mntSITE0000000002';
$m3 = 'mntSITE0000000003';
$m4 = 'mntSITE0000000004';
$country_id = 'recCTY00000000001';

$GLOBALS['user_logins'] = array( 21 => 'padure_login', 22 => 'lonely-login' );
$GLOBALS['users']       = array( 21, 22 );

mentor( 'private', 21, mentor_fields( $m1, 'Pădure Înaltă', 'active', 'padure@example.org', array( 'profile' => 'https://profiles.wordpress.org/padure-example/', 'country' => 'Romania', 'since' => 1798423200, 'hours' => '4', 'languages' => array( 'Romanian', 'English' ) ) ) );
mentor( 'private', 22, mentor_fields( $m2, 'Źdźbło Łąkowe', 'active', 'zdzblo@example.org', array( 'country' => $country_id, 'languages' => array( 'Polish' ) ) ) );
mentor( 'private', 0, mentor_fields( $m3, 'الواحة الخضراء', 'inactive', 'alwaha@example.org', array( 'country' => 'Poland', 'languages' => 'Arabic, English' ) ) );
mentor( $removed, 0, mentor_fields( $m4, '架空 花子', 'active', 'hanako@example.org', array( 'country' => 'Japan', 'languages' => array( 'Japanese' ) ) ) );

enrollment( 'private', enrollment_fields( 'enrSITE0000000001', WPCPM_Enrollment_States::ENROLLED, $m1, 1 ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000002', WPCPM_Enrollment_States::PAUSED, $m1, 2 ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000003', WPCPM_Enrollment_States::GRADUATED, $m2, 3 ) );
enrollment( 'private', enrollment_fields( 'enrSITE0000000004', WPCPM_Enrollment_States::ENROLLED, $m3, 4 ) );
enrollment( $removed, enrollment_fields( 'enrSITE0000000005', WPCPM_Enrollment_States::ENROLLED, $m1, 5 ) );
// A mentor's key in another letter case is another key: it counts for nobody.
enrollment( 'private', enrollment_fields( 'enrSITE0000000006', WPCPM_Enrollment_States::ENROLLED, strtoupper( $m1 ), 6 ) );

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

$GLOBALS['writes']     = array();
$GLOBALS['opt_writes'] = array();
$GLOBALS['umeta_writes'] = array();
$GLOBALS['fetches']    = array();
$GLOBALS['mails']      = array();
$quiet = recorded();

// The CSV's handler ends the request after it has sent the file, so the suite reads what it sent from a second run of
// itself: the same stand-ins, a list kept by hand, the handler called once with what the first run asks for, and what
// it did printed as one line of JSON.
if ( isset( $argv[1] ) && 'csv-child' === $argv[1] ) {
	$spec = json_decode( (string) ( $argv[2] ?? '{}' ), true );

	$GLOBALS['uid']            = $spec['uid'] ?? 7;
	$GLOBALS['people_on_site'] = $spec['on_site'] ?? true;
	$GLOBALS['nonce_ok']       = $spec['nonce_ok'] ?? true;
	$_GET                      = $spec['get'] ?? array();
	$_REQUEST                  = array_key_exists( 'request', $spec ) ? $spec['request'] : array( '_wpnonce' => 'nonce-wpcpm_mentors_csv' );

	if ( isset( $spec['many'] ) ) {
		many_mentors( (int) $spec['many'] );
	} else {
		five_mentors();

		// The hours a week the first mentors gave, as their records keep them.
		foreach ( $spec['hours'] ?? array() as $n => $hours ) {
			$GLOBALS['pmeta'][ $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]['mentors'][ $n ]['post_id'] ][ WPCPM_Mentor_Records::META_HOURS ] = array( $hours );
		}
	}

	$GLOBALS['opt_reads']     = array();
	$GLOBALS['meta_reads']    = array();
	$GLOBALS['meta_primed']   = array();
	$GLOBALS['queries']       = array();
	$GLOBALS['umeta_writes']  = array();
	$GLOBALS['writes']        = array();
	$GLOBALS['wpdb']->queries = array();
	$GLOBALS['died']          = '';
	ob_start();
	register_shutdown_function(
		static function () {
			$body = (string) ob_get_clean();

			fwrite(
				STDOUT,
				json_encode(
					array(
						'body'         => base64_encode( $body ),
						'sent'         => $GLOBALS['sent'],
						'died'         => $GLOBALS['died'],
						'referer'      => $GLOBALS['referer'],
						'list_reads'   => $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0,
						'meta_reads'   => $GLOBALS['meta_reads'],
						'meta_primed'  => $GLOBALS['meta_primed'],
						'posts_read'   => $GLOBALS['queries'],
						'queries'      => $GLOBALS['wpdb']->queries,
						'umeta_writes' => $GLOBALS['umeta_writes'],
						'writes'       => $GLOBALS['writes'],
					)
				)
			);
		}
	);

	try {
		if ( is_callable( array( 'WPCPM_Mentors_View', 'handle_csv' ) ) ) {
			WPCPM_Mentors_View::handle_csv();
		} else {
			$GLOBALS['died'] = 'no handler';
		}
	} catch ( Exception $e ) {
		$GLOBALS['died'] = $e->getMessage();
	}

	exit( 0 );
}

/**
 * The view as one request draws it: the viewer, the setting, the arguments of the address; the view's memory is
 * cleared first, as a new request has none.
 */
function draw( array $get = array(), $viewer = 7, $on_site = true, ?array $frame = null ) {
	if ( ! class_exists( 'WPCPM_Mentors_View' ) ) {
		return '';
	}

	$GLOBALS['uid']            = $viewer;
	$GLOBALS['people_on_site'] = $on_site;
	$_GET                      = $get;
	$frame                     = null === $frame ? array(
		'page_name' => 'Administrator Dashboard',
		'messages'  => static function () {
			echo '<div class="frame-messages">MESSAGES</div>';
		},
	) : $frame;

	WPCPM_Mentors_View::forget();
	ob_start();
	WPCPM_Mentors_View::render( $frame );

	return (string) ob_get_clean();
}

/** The rows the list holds for a state, a find and a narrowing, by name: what the page sorts and draws, and the file holds. */
function held_rows( $show, $find = '', array $narrow = array() ) {
	$picked = new ReflectionMethod( 'WPCPM_Mentors_View', 'picked' );
	if ( PHP_VERSION_ID < 80100 ) { $picked->setAccessible( true ); }

	return array_column( $picked->invoke( null, $show, $find, $narrow ), 'row' );
}

function view_rows( $show = 'active', $find = '', array $narrow = array() ) {
	if ( ! class_exists( 'WPCPM_Mentors_View' ) ) {
		return array( array( 'no class' => 1 ) );
	}

	WPCPM_Mentors_View::forget();

	return held_rows( $show, $find, $narrow );
}

/** The names of a table's column headings, a heading that sorts read from its plain words. */
function heading_names( $html ) {
	preg_match_all( '#<th scope="col" role="columnheader" class="[^"]*"[^>]*>(.*?)</th>#s', $html, $m );

	return array_map(
		static function ( $cell ) {
			return preg_match( '#<span class="wpcpm-ui-sort__plain">([^<]*)</span>#', $cell, $plain ) ? $plain[1] : trim( strip_tags( $cell ) );
		},
		$m[1]
	);
}

/** A drawing without the bar of several mentors at once, its way back at the foot and the box that holds both with the table. */
function without_bar( $html ) {
	return (string) preg_replace( array( '#<div class="wpcpm-ui-picks"><form method="post".*?</form>#s', '#<div class="wpcpm-ui-pick-jump".*?</div></div>#s' ), '', $html );
}

/** A drawing without the form that asks for the file. */
function without_foot( $html ) {
	return (string) preg_replace( '#<form method="get" action="https://example\.test/wp-admin/admin-post\.php">.*?</form>#s', '', $html );
}

/** A mentor of a list kept by hand: a post that holds only the languages, and the row the list keeps of it. */
function listed_mentor( $n, $name, $state, $country, $languages = null, $since = 0 ) {
	$key  = sprintf( 'mntLIST%010d', $n );
	$post = seed( WPCPM_Mentor_Records::POST_TYPE, 'private', $key, 0, null === $languages ? array() : array( WPCPM_Mentor_Records::META_LANGUAGES => $languages ) );

	return array( 'key' => $key, 'post_id' => $post, 'user_id' => 0, 'name' => $name, 'email' => 'mentor.' . $n . '@example.org', 'state' => $state, 'country' => $country, 'since' => (string) $since );
}

/** Keep a list by hand: these mentors, and for each key named as many current students as said. */
function keep_mentors( array $mentors, array $current = array() ) {
	$enrollments = array();
	$at          = 0;

	foreach ( $current as $key => $count ) {
		for ( $i = 0; $i < $count; $i++ ) {
			$enrollments[] = array( 'key' => sprintf( 'enrLIST%010d', ++$at ), 'mentor' => $key, 'state' => WPCPM_Enrollment_States::ENROLLED );
		}
	}

	$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = array( 'built' => 1, 'enrollments' => $enrollments, 'mentors' => array_values( $mentors ) );

	if ( class_exists( 'WPCPM_Mentors_View' ) ) {
		WPCPM_Mentors_View::forget();
	}
}

/**
 * Five mentors, A to E. A: Poland, Polish and English, 3 current students, a start day. B: Romania, Romanian, none.
 * C: no country, no language, 1. D: a country kept as a Countries record ID, its languages one text with a comma, none.
 * E: inactive, Poland with spaces around it, English twice, Polish with spaces and a record ID among them, 2, a start day.
 */
function five_mentors() {
	$mentors = array(
		listed_mentor( 1, 'Mentor A', 'active', 'Poland', array( 'Polish', 'English' ), 1798423200 ),
		listed_mentor( 2, 'Mentor B', 'active', 'Romania', array( 'Romanian' ) ),
		listed_mentor( 3, 'Mentor C', 'active', '' ),
		listed_mentor( 4, 'Mentor D', 'active', 'recCTY00000000001', 'English, Hindi' ),
		listed_mentor( 5, 'Mentor E', 'inactive', ' Poland ', array( 'English', 'recLNG00000000001', ' Polish ', 'English' ), 1798423200 ),
	);

	keep_mentors( $mentors, array( $mentors[0]['key'] => 3, $mentors[2]['key'] => 1, $mentors[4]['key'] => 2 ) );
}

/**
 * A long list: this many active mentors, named so that they sort in the order of their numbers. The odd ones are in
 * Poland, the even ones in Romania; every third speaks English, the others Polish; mentor n has n % 5 current students.
 */
function many_mentors( $count ) {
	$mentors = array();
	$current = array();

	for ( $i = 1; $i <= $count; $i++ ) {
		$one       = listed_mentor( 1000 + $i, sprintf( 'Mentor %04d', $i ), 'active', 1 === $i % 2 ? 'Poland' : 'Romania', array( 0 === $i % 3 ? 'English' : 'Polish' ) );
		$mentors[] = $one;

		if ( $i % 5 > 0 ) {
			$current[ $one['key'] ] = $i % 5;
		}
	}

	keep_mentors( $mentors, $current );
}

/** The cells of a table's body rows, as the words a reader reads. */
function table_rows( $html ) {
	$rows = array();

	if ( ! preg_match( '#<tbody[^>]*>(.*)</tbody>#s', $html, $body ) ) {
		return $rows;
	}

	// A box's label names its row for a screen reader: it is no part of the cell's words. The languages under a name are
	// `spoken_of()`'s.
	preg_match_all( '#<tr role="row">(.*?)</tr>#s', (string) preg_replace( '#<label class="wpcpm-ui-pick">.*?</label>|<span class="wpcpm-ui-cell__sub">.*?</span>#s', '', $body[1] ), $trs );

	foreach ( $trs[1] as $tr ) {
		preg_match_all( '#<t[dh] [^>]*>(.*?)</t[dh]>#s', $tr, $tds );
		$rows[] = array_map(
			static function ( $cell ) {
				return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<wbr>', '', $cell ) ) ) ) );
			},
			$tds[1]
		);
	}

	return $rows;
}

/** The line under each name, in the list's order; '' for a mentor with none. */
function spoken_of( $html ) {
	preg_match_all( '#<th scope="row"[^>]*>(.*?)</th>#s', $html, $ths );

	return array_map(
		static function ( $cell ) {
			return preg_match( '#<span class="wpcpm-ui-cell__sub">(.*?)</span>#s', $cell, $m ) ? html_entity_decode( $m[1] ) : '';
		},
		$ths[1]
	);
}

function names_of( $html ) {
	return array_map(
		static function ( $row ) {
			return $row[0];
		},
		table_rows( $html )
	);
}

function filter_counts( $html ) {
	$out = array();

	if ( preg_match_all( '#data-wpcpm-filter="([^"]*)"><span class="wpcpm-ui-filter__label">([^<]*)</span> <span class="wpcpm-ui-count">([^<]*)</span>#', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $one ) {
			$out[ $one[1] ] = array( $one[2], $one[3] );
		}
	}

	return $out;
}

$line  = 'Read only: the site does not keep the record now. Change students and mentors in Airtable.';
$none  = '<p class="wpcpm-ui-list__empty">No mentor matches.';
$hint  = 'A name, an email address or a WordPress.org username.';
$lede  = '<p class="wpcpm-head__lede">2 active mentors; 1 with no current student.</p>';

// ------------------------------------------------------------------ the public face
echo "--- the public face\n";
ck( 'the class is there', array( $view_here, class_exists( 'WPCPM_Mentors_View' ) ), array( true, true ) );

if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	$class   = new ReflectionClass( 'WPCPM_Mentors_View' );
	$methods = array();
	foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		$methods[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
	}
	sort( $methods );
	ck( 'the public methods are render, counts and forget, the file\'s two, and what the bar, the invitations, the cards and the mentor\'s own page ask', $methods, array( 'address_from', 'counts', 'current', 'forget', 'handle_csv', 'hours_cell', 'hours_column', 'init', 'invited_last', 'keys', 'list_url', 'render', 'spoken', 'state_tag' ) );
	$signature = array();
	foreach ( array( 'render', 'counts' ) as $name ) {
		$params = array();
		foreach ( $class->getMethod( $name )->getParameters() as $param ) {
			$params[] = ( $param->getType() ? $param->getType() . ' ' : '' ) . '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
		}
		$signature[ $name ] = array( $params, (string) $class->getMethod( $name )->getReturnType() );
	}
	ck(
		'render( array $frame = array() ): void, counts(): array',
		$signature,
		array(
			'render' => array( array( "array \$frame = array (\n)" ), 'void' ),
			'counts' => array( array(), 'array' ),
		)
	);
	$constants = $class->getConstants();
	ck( 'the constants are all private', array_map( 'strval', array_map( static function ( $c ) { return $c->isPrivate() ? 'private' : 'public'; }, $class->getReflectionConstants() ) ), array_fill( 0, 17, 'private' ) );
	ck(
		'the constants are the dashboard\'s strings and the three states',
		$constants,
		array(
			'VIEW'         => 'mentors',
			'ARG_MENTOR'   => 'wpcpm_mentor',
			'ARG_SHOW'     => 'wpcpm_mentors_show',
			'ARG_FIND'     => 'wpcpm_mentors_find',
			'ARG_COUNTRY'  => 'wpcpm_mentors_country',
			'ARG_LANGUAGE' => 'wpcpm_mentors_language',
			'ARG_STUDENTS' => 'wpcpm_mentors_students',
			'ARG_INVITE'   => 'wpcpm_mentors_invite',
			'ARG_FOLLOW'   => 'wpcpm_mentors_follow',
			'FOLLOW'       => array( 'no-hours', 'quiet', 'never', 'idle' ),
			'PREFIX'       => 'wpcpm_mentors',
			'INVITED'      => 'invited',
			'ACTION_CSV'   => 'wpcpm_mentors_csv',
			'LOT'          => 500,
			'SPOKEN'       => 44,
			'NONE'         => 'none',
			'SHOW'         => array( 'active', 'inactive', 'all' ),
		)
	);
	ck( 'the class is final', $class->isFinal(), true );
	$source = (string) file_get_contents( $view_file );
	ck( 'one hook (the file\'s own action), no write, no request, no Airtable in the file', array( 1, 0, 0, 0, 0 ), array(
		preg_match_all( '/\badd_action\s*\(/', $source ),
		preg_match( '/\b(add_filter|do_action|apply_filters)\s*\(/', $source ),
		preg_match( '/\b(update_option|add_option|delete_option|update_post_meta|add_post_meta|delete_post_meta|wp_insert_post|wp_update_post|update_user_meta|wp_mail|wp_remote_[a-z]+|set_transient)\s*\(/', $source ),
		preg_match( '/<form[^>]*method="post"|<button/i', $source ),
		preg_match( '/new WPCPM_Airtable|WPCPM_Airtable::(?!is_record_id)/', $source ),
	) );
}

// The dashboard's own strings, where it defines them (the suite holds after the dashboard brings them).
ck(
	'the dashboard\'s view and argument names, where it defines them, are the view\'s',
	array(
		defined( 'WPCPM_Administrators_Dashboard::VIEW_MENTORS' ) ? constant( 'WPCPM_Administrators_Dashboard::VIEW_MENTORS' ) : 'mentors',
		defined( 'WPCPM_Administrators_Dashboard::ARG_MENTOR' ) ? constant( 'WPCPM_Administrators_Dashboard::ARG_MENTOR' ) : 'wpcpm_mentor',
	),
	class_exists( 'WPCPM_Mentors_View' )
		? array( ( new ReflectionClass( 'WPCPM_Mentors_View' ) )->getConstant( 'VIEW' ), ( new ReflectionClass( 'WPCPM_Mentors_View' ) )->getConstant( 'ARG_MENTOR' ) )
		: array( 'no class', 'no class' )
);

// ------------------------------------------------------------------ the card, asked for
echo "--- the card\n";
$GLOBALS['hooks']  = array();
$not_loaded        = draw( array( 'wpcpm_mentor' => $m1 ) );
ck( 'with the card\'s class not loaded, the list is drawn', array( false !== strpos( $not_loaded, $lede ), false !== strpos( $not_loaded, 'Pădure Înaltă' ) ), array( true, true ) );

if ( ! class_exists( 'WPCPM_Mentor_Card' ) ) {
	/** The card, stood in by a recorder of its calls. */
	class WPCPM_Mentor_Card {
		public static $calls = array();

		public static function render( $key, array $frame = array() ) {
			self::$calls[] = array( $key, array_keys( $frame ) );
			echo '<div class="mentor-card-stand-in">' . $key . '</div>';
		}
	}
}

$card = draw( array( 'wpcpm_mentor' => ' ' . $m1 . ' ' ) );
ck( 'with a mentor asked for (padded) and the card loaded: the card renders once, with the trimmed key and the frame', WPCPM_Mentor_Card::$calls, array( array( $m1, array( 'page_name', 'messages' ) ) ) );
ck( 'and nothing more is drawn: no list, no head, no form', $card, '<div class="mentor-card-stand-in">' . $m1 . '</div>' );
WPCPM_Mentor_Card::$calls = array();
$blank = draw( array( 'wpcpm_mentor' => '   ' ) );
ck( 'a blank mentor argument is no mentor: the list', array( WPCPM_Mentor_Card::$calls, false !== strpos( $blank, $lede ) ), array( array(), true ) );
$gone = draw( array( 'wpcpm_mentor' => $m1 ), 31 );
ck( 'a viewer without the capability reaches no card, where the manager does', array( WPCPM_Mentor_Card::$calls, $gone, '' !== $card ), array( array(), '', true ) );
WPCPM_Mentor_Card::$calls = array();

// ------------------------------------------------------------------ site mode, account 7
echo "--- site mode\n";
$site = draw();
ck( 'the lede counts the active mentors and those with no current student, each as the site writes a number', false !== strpos( $site, $lede ), true );
ck( 'the head: the frame\'s page name in the head row, the title Mentors, the lede, in that order', 1 === preg_match( '#^<header class="wpcpm-head"><div class="wpcpm-head__copy"><div class="wpcpm-ui-head-row">Administrator Dashboard</div><p class="wpcpm-head__title">Mentors</p>' . preg_quote( $lede, '#' ) . '</div></header>#', $site ), true );
ck( 'the frame\'s messages come right after the head, once', array( substr_count( $site, 'MESSAGES' ), 1 === preg_match( '#</header><div class="frame-messages">MESSAGES</div><form #', $site ) ), array( 1, true ) );
ck( 'the filter: Active 2 (current), Inactive 1, All 3', filter_counts( $site ), array( 'active' => array( 'Active', '2' ), 'inactive' => array( 'Inactive', '1' ), 'all' => array( 'All', '3' ) ) );
ck( 'the languages stand under each name, and a mentor with none has no line', array( spoken_of( $site ), spoken_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'Mentor nobody' ) ) ) ), array( array( 'Romanian, English', 'Polish' ), array() ) );
ck( 'the filter\'s current choice is Active, and only it', array( substr_count( $site, 'aria-current="page"' ), 1 === preg_match( '#aria-current="page" data-wpcpm-filter="active"#', $site ) ), array( 1, true ) );
ck( 'the table: Mentor, Country, Hours a week, Current students, Last seen, State, captioned Mentors, six columns', array( preg_match_all( '#<th scope="col"#', $site ), heading_names( $site ), 1 === preg_match( '#<caption class="screen-reader-text">Mentors</caption>#', $site ), false === strpos( $site, 'wpcpm-ui-table--wide' ) ), array( 6, array( 'Mentor', 'Country', 'Hours a week', 'Current students', 'Last seen', 'State' ), true, true ) );
ck( 'the rows: Pădure Înaltă (2 students), then Źdźbło Łąkowe (0), by name without regard to accents', table_rows( $site ), array( array( 'Pădure Înaltă', 'Romania', '4', '2', 'Not on record', 'Active' ), array( 'Źdźbło Łąkowe', 'Not recorded', 'Not recorded', '0', 'Not on record', 'Active' ) ) );
ck( 'the first column is the row header, drawn as a body cell', 2, substr_count( $site, '<th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead">' ) );
ck( 'the state column joins the header line when stacked, the hours and the students are number columns, and Last seen a date column', array( 2, 4, 2 ), array( substr_count( $site, 'wpcpm-ui-cell--joins' ), substr_count( $site, '<td class="wpcpm-ui-cell--num' ), substr_count( $site, '<td class="wpcpm-ui-cell--date' ) ) );
ck( 'a country kept as a Countries record ID is "Not recorded", muted, and the ID is nowhere in the drawing', array( false === strpos( $site, $country_id ), 1 === preg_match( '#<td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty"[^>]*>Not recorded</td>#', $site ), 1 === preg_match( '#<td class="wpcpm-ui-cell--num wpcpm-ui-cell--empty" role="cell" data-label="Hours a week">Not recorded</td>#', $site ) ), array( true, true, true ) );
$links = array();
if ( preg_match_all( '#<a href="([^"]*)">([^<]*)</a>#', $site, $lm, PREG_SET_ORDER ) ) {
	foreach ( $lm as $one ) {
		if ( false !== strpos( $one[1], 'wpcpm_mentor=' ) ) {
			$links[ html_entity_decode( $one[2] ) ] = html_entity_decode( $one[1] );
		}
	}
}
ck( 'each name is a link to the mentor\'s card, the row\'s one link, beside the row\'s box', array( $links, 2 === preg_match_all( '#<th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead"><div class="wpcpm-ui-pick-cell"><label class="wpcpm-ui-pick">(?:(?!</label>).)*</label><div class="wpcpm-ui-pick-cell__name"><a #', $site ), 2 === preg_match_all( '#<tr role="row"><th scope="row"#', $site ) ), array( array( 'Pădure Înaltă' => 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $m1, 'Źdźbło Łąkowe' => 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $m2 ), true, true ) );
ck( 'the state is a green "Active" tag', 2, substr_count( $site, '<span class="wpcpm-status wpcpm-status--green">Active</span>' ) );
ck( 'no address, no profile and no account login in a drawing that holds the rows', array( true, false, false, false, false ), array( false !== strpos( $site, 'Pădure Înaltă' ), false !== strpos( $site, '@example.org' ), false !== strpos( $site, 'padure-example' ), false !== strpos( $site, 'padure_login' ), false !== strpos( $site, 'profiles.wordpress.org' ) ) );

$inactive = draw( array( 'wpcpm_mentors_show' => 'inactive' ) );
ck( 'Inactive: the one inactive mentor, with 1 current student, "Poland", since "Not recorded" and a neutral tag', array( table_rows( $inactive ), substr_count( $inactive, '<span class="wpcpm-status">Inactive</span>' ), 1 === preg_match( '#aria-current="page" data-wpcpm-filter="inactive"#', $inactive ), false !== strpos( $inactive, $lede ) ), array( array( array( 'الواحة الخضراء', 'Poland', 'Not recorded', '1', 'No account', 'Inactive' ) ), 1, true, true ) );
$all = draw( array( 'wpcpm_mentors_show' => 'all' ) );
ck( 'All: three rows, the Arabic name after the Latin ones; the removed mentor in none of the three', array( names_of( $all ), false === strpos( $site . $inactive . $all, '架空' ) ), array( array( 'Pădure Înaltă', 'Źdźbło Łąkowe', 'الواحة الخضراء' ), true ) );
$unknown = draw( array( 'wpcpm_mentors_show' => 'everyone' ) );
ck( 'an unknown show is active', array( names_of( $unknown ), preg_match( '#aria-current="page" data-wpcpm-filter="active"#', $unknown ), 1 === preg_match( '#name="wpcpm_mentors_show" value="active"#', $unknown ) ), array( array( 'Pădure Înaltă', 'Źdźbło Łąkowe' ), 1, true ) );

// ------------------------------------------------------------------ the rows and counts()
echo "--- rows and counts\n";
ck(
	'a row of each mentor: key, name, state, country, since (an int), current',
	view_rows( 'all' ),
	array(
		array( 'key' => $m1, 'name' => 'Pădure Înaltă', 'state' => 'active', 'country' => 'Romania', 'since' => 1798423200, 'current' => 2 ),
		array( 'key' => $m2, 'name' => 'Źdźbło Łąkowe', 'state' => 'active', 'country' => $country_id, 'since' => 0, 'current' => 0 ),
		array( 'key' => $m3, 'name' => 'الواحة الخضراء', 'state' => 'inactive', 'country' => 'Poland', 'since' => 0, 'current' => 1 ),
	)
);
ck( 'the default is the active mentors', array_column( view_rows(), 'key' ), array( $m1, $m2 ) );
ck( 'an unknown show is active', array_column( view_rows( 'nobody' ), 'key' ), array( $m1, $m2 ) );
ck( 'no row carries the address or the profile out', array_unique( array_merge( ...array_map( 'array_keys', view_rows( 'all' ) ) ) ), array( 'key', 'name', 'state', 'country', 'since', 'current' ) );
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
}
ck( 'counts(): active, inactive, all, and idle (the active mentors with no current student)', class_exists( 'WPCPM_Mentors_View' ) ? WPCPM_Mentors_View::counts() : array(), array( 'active' => 2, 'inactive' => 1, 'all' => 3, 'idle' => 1 ) );
ck( 'a mentor\'s key in another letter case, a graduated student and a removed enrollment do not count: mentor 1 has 2, mentor 2 has 0', array_column( view_rows( 'all' ), 'current', 'key' ), array( $m1 => 2, $m2 => 0, $m3 => 1 ) );

// ------------------------------------------------------------------ Find
echo "--- find\n";
foreach ( array( 'PADURE', 'padure@example', 'padure-example', '@padure-example', ' Padure ', 'PADURE@EXAMPLE.ORG', 'https://profiles.wordpress.org/padure-example/' ) as $find ) {
	ck( 'find "' . $find . '" in all finds Pădure Înaltă alone', names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => $find ) ) ), array( 'Pădure Înaltă' ) );
}
ck( 'a record\'s ID finds its mentor, exactly as it is written: an answer to an Administrator\'s question names a mentor by it alone', array( array_column( view_rows( 'all', ' ' . $m1 . ' ' ), 'key' ), view_rows( 'all', strtolower( $m1 ) . 'x' ), view_rows( 'all', substr( $m1, 0, -1 ) ) ), array( array( $m1 ), array(), array() ) );
ck( 'find " zdzblo " finds Źdźbło Łąkowe, accents and case aside', names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => ' zdzblo ' ) ) ), array( 'Źdźbło Łąkowe' ) );
ck( 'a find of the name alone, not the address, takes the accents off: "zdzblo lakowe" finds Źdźbło Łąkowe', names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'zdzblo lakowe' ) ) ), array( 'Źdźbło Łąkowe' ) );
ck( 'find by an address finds the mentor in the state shown only: an inactive mentor\'s address in Active finds nothing', array( names_of( draw( array( 'wpcpm_mentors_find' => 'alwaha@example' ) ) ), names_of( draw( array( 'wpcpm_mentors_find' => 'zdzblo@example' ) ) ) ), array( array(), array( 'Źdźbło Łąkowe' ) ) );
$nobody = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'nobody' ) );
ck( 'find "nobody" draws "No mentor matches." and no table', array( false !== strpos( $nobody, $none ), false === strpos( $nobody, '<table' ) ), array( true, true ) );
$arabic = draw( array( 'wpcpm_mentors_show' => 'active', 'wpcpm_mentors_find' => 'الواحة' ) );
ck( 'it says where it looked, and the same search in All is a link', array( 1 === preg_match( '#No mentor matches\. Searched for &quot;[^&]+&quot; under Active\. <a href="[^"]*wpcpm_mentors_show=all[^"]*wpcpm_mentors_find=[^"]*">Show 1 under All</a>#', $arabic ), false !== strpos( $nobody, 'Searched for &quot;nobody&quot; under ' ) ), array( true, true ) );
ck( 'with Active shown, a find that only an inactive mentor holds draws "No mentor matches."', array( false !== strpos( $arabic, $none ), false === strpos( $arabic, '<table' ) ), array( true, true ) );
ck( 'an account\'s login finds nothing: it is no profile\'s username', array( names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'padure_login' ) ) ), names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'lonely-login' ) ) ), '' !== $site ), array( array(), array(), true ) );
ck( 'a part of a username is not the username', array( names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'padure-exam' ) ) ), '' !== $site ), array( array(), true ) );
$with_find = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'PADURE' ) );
ck( 'the counts are the same with a find and without', array( filter_counts( $with_find ), false !== strpos( $with_find, $lede ) ), array( filter_counts( $site ), true ) );
$counts_plain = array( 'before' );
$counts_after = array( 'after' );
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	$counts_plain = WPCPM_Mentors_View::counts();
	held_rows( 'all', 'PADURE' );
	$counts_after = WPCPM_Mentors_View::counts();
}
ck( 'counts() is the same after a find, and is the filter\'s', array( $counts_after, $counts_plain['active'] ?? 0 ), array( $counts_plain, 2 ) );
ck( 'the filter\'s links keep the search: Inactive carries the words typed, and its own show', array(
	1 === preg_match( '#<a class="wpcpm-ui-filter__item" href="https://example.org/administrator-dashboard/\?wpcpm_view=mentors&amp;wpcpm_mentors_show=inactive&amp;wpcpm_mentors_find=PADURE" data-wpcpm-filter="inactive">#', $with_find ),
	1 === preg_match( '#<a class="wpcpm-ui-filter__item wpcpm-ui-filter__item--current" href="[^"]*wpcpm_mentors_show=all&amp;wpcpm_mentors_find=PADURE" aria-current="page" data-wpcpm-filter="all">#', $with_find ),
), array( true, true ) );
ck( 'with no find, the links carry no find', array( '' !== $site, false === strpos( $site, 'wpcpm_mentors_find=' ) ), array( true, true ) );

// ------------------------------------------------------------------ the search
echo "--- the search\n";
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return draw( array( 'wpcpm_mentors_show' => 'all' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'mentors', 'wpcpm_mentors_show' => 'all' ) );
ck( 'the list\'s form: a GET form, the search landmark, holding the bar with the filter and under it the fields that narrow', 1 === preg_match( '#<form method="get" role="search"><input type="hidden" name="wpcpm_view" value="mentors" /><input type="hidden" name="wpcpm_mentors_show" value="active" /><div class="wpcpm-ui-bar"><div class="wpcpm-ui-filter" role="group" aria-label="Show">(?:(?!wpcpm-ui-narrow).)*</div></div><div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">.*</button></div></div></form>#s', $site ), true );
ck( 'three forms: the list\'s, over the table the file\'s, after the count and the note, and the bar\'s', array( substr_count( $site, '<form' ), 1 === preg_match( '#</form><div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">\d+ mentors</p><p class="wpcpm-ui-list-head__note">[^<]*</p><form method="get" action="https://example\.test/wp-admin/admin-post\.php">.*</form></div><div class="wpcpm-ui-picks"><form method="post"#s', $site ) ), array( 3, true ) );
ck( 'the box is labelled "Find a mentor", is a search box named wpcpm_mentors_find, says what it takes while it is empty, and carries no hint under it, so it stands level with the fields beside it', array(
	1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-mentors-find">Find a mentor</label>#', $site ),
	1 === preg_match( '#<input type="search" class="wpcpm-ui-field__control" id="wpcpm-mentors-find" name="wpcpm_mentors_find" placeholder="Name, email or username"#', $site ),
	false === strpos( $site, 'wpcpm-ui-field__hint' ),
), array( true, true, true ) );
ck( 'the box holds what was typed, and the form keeps the state shown', array( 1 === preg_match( '# value="PADURE">#', $with_find ), 1 === preg_match( '#name="wpcpm_mentors_show" value="all"#', $with_find ) ), array( true, true ) );
ck( 'two buttons beside the bar\'s, each a submit: Show for the list\'s form, and Download as CSV', array( substr_count( without_bar( $site ), '<button' ), substr_count( $site, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button>' ), substr_count( $site, '<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Download as CSV</button>' ) ), array( 2, 1, 1 ) );

// ------------------------------------------------------------------ the setting off
echo "--- the setting off\n";
$off = draw( array(), 7, false );
$line_p = '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . $line . '</p>';
ck( 'the muted line is drawn once, right after the head and the messages', array( substr_count( $off, $line ), 1 === preg_match( '#</header><div class="frame-messages">MESSAGES</div>' . preg_quote( $line_p, '#' ) . '<form #', $off ) ), array( 1, true ) );
ck( 'with the setting on, no such line', array( '' !== $site, false === strpos( $site, 'Read only until' ), false === strpos( $site, 'Airtable' ) ), array( true, true, true ) );
// What a press needs goes with the setting: the file, the note on changing details, the bar with its boxes, and the field Invitation.
$less = (string) preg_replace( array( '#<p class="wpcpm-ui-list-head__note">[^<]*</p>#', '#<div class="wpcpm-ui-pick-cell"><label class="wpcpm-ui-pick">(?:(?!</label>).)*</label><div class="wpcpm-ui-pick-cell__name">(.*?)</div></div>#s', '#<div class="wpcpm-ui-field">(?:(?!</div>).)*name="wpcpm_mentors_invite".*?</div>#s' ), array( '', '$1', '' ), without_bar( without_foot( $site ) ) );
ck( 'with the setting off, the same drawing otherwise, without what a press needs', array( '' !== $off, str_replace( $line_p, '', $off ), $off !== $site ), array( true, $less, true ) );
ck( 'off, no form but the list\'s, no button but Show, no file', array( false === strpos( $off, 'method="post"' ), substr_count( $off, '<form' ), substr_count( $off, '<button' ), false === strpos( $off, 'admin-post' ), false === stripos( $off, 'csv' ) ), array( true, 1, 1, true, true ) );
ck( 'on, the one form that posts is the bar\'s', array( substr_count( $site, 'method="post"' ), false === strpos( without_bar( $site ), 'method="post"' ) ), array( 1, true ) );
$off_find = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'nobody' ), 7, false );
ck( 'off, with no match: the line and "No mentor matches."', array( substr_count( $off_find, $line ), false !== strpos( $off_find, $none ) ), array( 1, true ) );
ck( 'the view reads from the record in both modes: the same rows off and on', array( count( table_rows( $off ) ), table_rows( $off ), filter_counts( $off ) ), array( 2, table_rows( $site ), filter_counts( $site ) ) );
$GLOBALS['frozen'] = true;
$frozen_off = draw( array(), 7, false );
$frozen_on  = draw();
unset( $GLOBALS['frozen'] );
ck( 'frozen, the drawing is byte for byte the unfrozen one, off and on', array( '' !== $off, $frozen_off, $frozen_on ), array( true, $off, $site ) );
ck( 'nothing was written by any drawing: no post, no option, no user meta, no request, no mail', array( '' !== $site, recorded() ), array( true, $quiet ) );
$GLOBALS['uid'] = 31;
ck( 'account 31 gets \'\' in both modes, and with a find and a card asked', array( draw( array(), 31 ), draw( array(), 31, false ), draw( array( 'wpcpm_mentors_find' => 'a', 'wpcpm_mentor' => $m1 ), 31 ), '' !== $site ), array( '', '', '', true ) );
ck( 'a viewer with no id at all gets nothing', array( draw( array(), 0 ), '' !== $site ), array( '', true ) );
$GLOBALS['uid'] = 7;

// ------------------------------------------------------------------ one read a request
echo "--- one read\n";
$GLOBALS['opt_reads']  = array();
$GLOBALS['meta_reads'] = array();
$GLOBALS['queries']    = array();
$GLOBALS['meta_primed'] = array();
$GLOBALS['wpdb']->queries = array();
$drawn_queries            = array( 'not drawn' );
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	$_GET = array();
	$GLOBALS['uid'] = 7;
	ob_start();
	WPCPM_Mentors_View::render( array() );
	$drawn_queries = $GLOBALS['wpdb']->queries;
	held_rows( 'all' );
	WPCPM_Mentors_View::counts();
	held_rows( 'inactive' );
	ob_end_clean();
}
ck( 'a drawing, two row reads and the counts read the list view once, and no record at a time', array( $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0, $GLOBALS['queries'], $GLOBALS['meta_reads'], $GLOBALS['meta_primed'] ), array( 1, array(), array(), array() ) );
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	WPCPM_Mentors_View::counts();
}
ck( 'a drawing reads the languages of the list\'s three mentors in one query of that meta key alone and the hours in another, and the row reads and the counts add none', array( count( $drawn_queries ), preg_replace( "/^SELECT post_id, meta_value FROM wp_postmeta WHERE meta_key = '([^']*)' AND post_id IN \( \d+, \d+, \d+ \)$/", '$1', $drawn_queries ), count( $GLOBALS['wpdb']->queries ) ), array( 2, array( WPCPM_Mentor_Records::META_LANGUAGES, WPCPM_Mentor_Records::META_HOURS ), 2 ) );
ck( 'forget() makes the next read go to the list view again', $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0, 2 );
$GLOBALS['meta_reads']  = array();
$GLOBALS['meta_primed'] = array();
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	held_rows( 'all', 'PADURE' );
	held_rows( 'all', 'nobody' );
	held_rows( 'active', 'padure-example' );
}
ck( 'a find primes the mentor posts\' meta once, for all three live mentors, and reads only the profile', array( count( $GLOBALS['meta_primed'] ), array_map( 'count', array_column( $GLOBALS['meta_primed'], 1 ) ), array_unique( $GLOBALS['meta_reads'] ) ), array( 1, array( 3 ), array( WPCPM_Mentor_Records::META_PROFILE ) ) );
ck( 'and a find that holds a username reads each live mentor\'s profile, not each mentor\'s whole record', count( array_filter( $GLOBALS['meta_reads'], static function ( $key ) { return WPCPM_Mentor_Records::META_PROFILE === $key; } ) ) > 0, true );

// ------------------------------------------------------------------ singular lede
echo "--- the lede in the singular\n";
$post_of = static function ( $key ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $post->post_title === $key ) {
			return $post->ID;
		}
	}

	return 0;
};
$GLOBALS['pmeta'][ $post_of( $m2 ) ][ WPCPM_Mentor_Records::META_STATE ] = array( 'inactive' );
posts_changed();
WPCPM_People_Views::write_list();
$one_mentor = draw();
ck( 'one active mentor with two current students: "1 active mentor; 0 with no current student."', false !== strpos( $one_mentor, '<p class="wpcpm-head__lede">1 active mentor; 0 with no current student.</p>' ), true );
$GLOBALS['pmeta'][ $post_of( $m2 ) ][ WPCPM_Mentor_Records::META_STATE ] = array( 'active' );
$GLOBALS['pmeta'][ $post_of( $m1 ) ][ WPCPM_Mentor_Records::META_STATE ] = array( 'inactive' );
posts_changed();
WPCPM_People_Views::write_list();
$idle_one = draw();
ck( 'one active mentor with no current student: "1 active mentor; 1 with no current student."', false !== strpos( $idle_one, '<p class="wpcpm-head__lede">1 active mentor; 1 with no current student.</p>' ), true );
$GLOBALS['pmeta'][ $post_of( $m1 ) ][ WPCPM_Mentor_Records::META_STATE ] = array( 'active' );
posts_changed();
WPCPM_People_Views::write_list();
ck( 'the record put back: the lede reads as at first', false !== strpos( draw(), $lede ), true );

// ------------------------------------------------------------------ layout cases
echo "--- layout cases\n";
$cases = array(
	'Active'                      => draw(),
	'Inactive'                    => draw( array( 'wpcpm_mentors_show' => 'inactive' ) ),
	'a find with no match'        => draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'nobody' ) ),
	'the setting off, with its line' => draw( array(), 7, false ),
);
$long = str_repeat( 'Abcdefghij', 10 );
// The long name is made up, and nobody's: a fixture may not be built on a real person's name. The check prints no name.
ck( 'the long name is a hundred made-up letters with no break, the alphabet\'s first ten written ten times', array( strlen( $long ), 1 === preg_match( '/^(?:Abcdefghij){10}$/', $long ) ), array( 100, true ) );
mentor( 'private', 0, mentor_fields( 'mntSITE0000000005', $long, 'active', 'long@example.org', array( 'country' => 'Liechtenstein', 'since' => 1798423200 ) ) );
WPCPM_People_Views::write_list();
$cases['a long unbroken name'] = draw();
ck( 'five cases, the long name broken at the parts\' break points and never cut', array( count( $cases ), 1 === preg_match( '#<wbr>#', $cases['a long unbroken name'] ), false !== strpos( str_replace( '<wbr>', '', $cases['a long unbroken name'] ), '>' . $long . '</a>' ) ), array( 5, true, true ) );
// The order: by name, accents and case aside, whatever the keys; the same name by key, whatever the order of the posts.
mentor( 'private', 0, mentor_fields( 'mntSITE0000000000', 'Pădure Înaltă', 'active', 'twin@example.org', array( 'country' => 'Romania' ) ) );
WPCPM_People_Views::write_list();
ck( 'by name, then by key: the long name stands first, though its key is the last, then the twin of the first name before it for its key, then Źdźbło', array_column( view_rows(), 'key' ), array( 'mntSITE0000000005', 'mntSITE0000000000', $m1, $m2 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $cases as $name => $html ) {
		wpcpm_layout_keep( 'Mentors view: ' . $name, $html, 'administrator/mentors' );
	}
}

// ------------------------------------------------------------------ a stored list with odd rows (review 1, notes 1 to 4)
echo "--- a stored list with odd rows\n";
$sk1 = 'mntSTOR000000001';
$sk2 = 'mntSTOR000000002';
$sk3 = 'mntSTOR000000003';
$stored_list = get_option( WPCPM_People_Views::OPT_LIST );
$stored_base = $stored_list;
// Markup in a name and a country, and an address with capitals.
$stored_list['mentors'][] = array( 'key' => $sk1, 'post_id' => 0, 'user_id' => 0, 'name' => '<b>Bold</b> Name', 'email' => 'Mixed.Case@Example.ORG', 'state' => 'active', 'country' => '<i>Land</i>', 'since' => '0' );
// Padded values: the name, the country (a Countries record ID), and one enrollment whose mentor is padded: exactly one current student.
$stored_list['mentors'][] = array( 'key' => $sk2, 'post_id' => 0, 'user_id' => 0, 'name' => '  Padded Person  ', 'email' => ' padded@example.org ', 'state' => 'active', 'country' => ' ' . $country_id . ' ', 'since' => '0' );
$stored_list['enrollments'][] = array( 'key' => 'enrSTOR000000001', 'mentor' => ' ' . $sk2 . ' ', 'state' => WPCPM_Enrollment_States::ENROLLED );
// A row that holds only its key, as a hand-edited option can.
$stored_list['mentors'][] = array( 'key' => $sk3 );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $stored_list;

$warned = array();
set_error_handler(
	static function ( $no, $text, $file, $line ) use ( &$warned ) {
		$warned[] = $text . ' at ' . basename( $file ) . ':' . $line;

		return true;
	}
);
$odd_all    = draw( array( 'wpcpm_mentors_show' => 'all' ) );
$odd_find   = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'zzz' ) );
$odd_user   = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => '@padure-example' ) );
$odd_active = draw();
$odd_counts = array();
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	$odd_counts = WPCPM_Mentors_View::counts();
}
restore_error_handler();
$odd_rows = array();
foreach ( table_rows( $odd_all ) as $cells ) {
	$odd_rows[ $cells[0] ] = $cells;
}

ck( 'a stored row with only its key raises no warning in a drawing, a find, a username find or the counts', array( '' !== $odd_all, $warned ), array( true, array() ) );
ck( 'a stored row with only its key is drawn under All by its key, "Not recorded" for country and start, neutral tag, 0 students', $odd_rows[ $sk3 ] ?? null, array( $sk3, 'Not recorded', 'Not recorded', '0', 'No account', 'Inactive' ) );
ck( 'a stored row with only its key counts in All only', array( $odd_counts['all'] ?? null, $odd_counts['active'] ?? null, $odd_counts['inactive'] ?? null, in_array( $sk3, names_of( $odd_active ), true ) ), array( 8, 6, 1, false ) );
ck( 'the idle count: a mentor with exactly one current student (its enrollment\'s mentor padded) is not idle', array( $odd_counts['idle'] ?? null, false !== strpos( $odd_active, '<p class="wpcpm-head__lede">6 active mentors; 4 with no current student.</p>' ) ), array( 4, true ) );
ck( 'exactly one current student is drawn "1", the padded country ID is drawn "Not recorded" and never as the ID, the padded name is trimmed', array( $odd_rows['Padded Person'] ?? null, false === strpos( $odd_all, $country_id ) ), array( array( 'Padded Person', 'Not recorded', 'Not recorded', '1', 'No account', 'Active' ), true ) );
ck( 'the list keeps the padded country as stored and counts the padded enrollment', array_values( array_filter( view_rows( 'all' ), static function ( $row ) use ( $sk2 ) { return $sk2 === $row['key']; } ) ), array( array( 'key' => $sk2, 'name' => '  Padded Person  ', 'state' => 'active', 'country' => ' ' . $country_id . ' ', 'since' => 0, 'current' => 1 ) ) );
ck( 'a padded name is found by its words', array_column( view_rows( 'all', 'padded person' ), 'key' ), array( $sk2 ) );
ck( 'a stored address with capitals is found by its lower-case form, and by its upper-case form', array( array_column( view_rows( 'all', 'mixed.case@example' ), 'key' ), array_column( view_rows( 'all', 'MIXED.CASE@EXAMPLE.ORG' ), 'key' ) ), array( array( $sk1 ), array( $sk1 ) ) );
ck( 'a name and a country that hold markup print escaped, never as markup', array(
	false !== strpos( $odd_all, '&lt;b&gt;Bold&lt;/b&gt; Name' ),
	false === strpos( $odd_all, '<b>Bold' ),
	false !== strpos( $odd_all, '&lt;i&gt;Land&lt;/i&gt;' ),
	false === strpos( $odd_all, '<i>Land' ),
), array( true, true, true, true ) );
ck( 'a name opens the mentor\'s page with what is chosen in the list beside the key, for the way back; the link prints through esc_url(): its ampersand is &amp;', array(
	false !== strpos( $odd_all, '<a href="https://example.org/administrator-dashboard/?wpcpm_view=mentors&amp;wpcpm_mentors_show=all&amp;wpcpm_mentor=' . $sk1 . '">' ),
	false === strpos( $odd_all, '&wpcpm_mentor=' ),
), array( true, true ) );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $stored_base;
WPCPM_Mentors_View::forget();

// A date text must not become a small Unix time, while numeric text keeps its day.
foreach ( array( '2026-10-01' => array( 0, false ), '1798423200' => array( 1798423200, false ) ) as $since => $expected ) {
	$since_list = $stored_base;
	foreach ( $since_list['mentors'] as &$row ) {
		if ( $m1 === $row['key'] ) {
			$row['since'] = (string) $since;
		}
	}
	unset( $row );
	$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $since_list;
	$since_rows = view_rows( 'all', 'padure@example.org' );
	$since_html = draw( array( 'wpcpm_mentors_find' => 'padure@example.org' ) );
	ck( 'the stored start ' . $since . ' has the expected numeric value, for the file, and is no part of the row', array( $since_rows[0]['since'] ?? null, false !== strpos( $since_html, 'December 28, 2026' ) ), $expected );
}
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $stored_base;
WPCPM_Mentors_View::forget();

// The sort folds each name once; the meta is primed only when a profile is read.
$GLOBALS['accent_calls'] = 0;
$sorted_rows             = view_rows( 'all' );
ck( 'the sort folds each name once: as many folds as rows, not two a comparison', array( count( $sorted_rows ), $GLOBALS['accent_calls'] ), array( 5, 5 ) );
$GLOBALS['meta_primed'] = array();
view_rows( 'all', 'zdzblo lakowe' );
view_rows( 'all', 'padure@example' );
ck( 'a find that is no username (words, an address) primes no meta', $GLOBALS['meta_primed'], array() );
view_rows( 'all', 'padure-example' );
ck( 'a find that is a username primes the mentor posts\' meta once', count( $GLOBALS['meta_primed'] ), 1 );

// ------------------------------------------------------------------ country, language and students
echo "--- country, language and students\n";
$base = 'https://example.org/administrator-dashboard/?wpcpm_view=mentors';
five_mentors();
$letters_of = static function ( array $rows ) {
	return implode(
		'',
		array_map(
			static function ( $row ) {
				return substr( (string) ( $row['name'] ?? '?' ), -1 );
			},
			$rows
		)
	);
};
$in_view = static function ( $html ) {
	return 1 === preg_match( '#<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list"><div class="wpcpm-ui-field#', $html ) && false === strpos( $html, 'wpcpm-ui-fold--inner' );
};
ck( 'narrowed to a country: the mentors whose country is that name, each compared trimmed', array( $letters_of( view_rows( 'all', '', array( 'country' => 'Poland' ) ) ), $letters_of( view_rows( 'all', '', array( 'country' => ' Romania ' ) ) ) ), array( 'AE', 'B' ) );
ck( '"none" narrows to the mentors with no country, or one kept as a Countries record ID', $letters_of( view_rows( 'all', '', array( 'country' => 'none' ) ) ), 'CD' );
ck( 'a country no mentor is in, and a record ID asked as a country: nobody', array( view_rows( 'all', '', array( 'country' => 'Atlantis' ) ), view_rows( 'all', '', array( 'country' => 'recCTY00000000001' ) ) ), array( array(), array() ) );
ck( 'narrowed to a language: the mentors who hold it, in a list or in a text with commas, each name trimmed', array( $letters_of( view_rows( 'all', '', array( 'language' => 'English' ) ) ), $letters_of( view_rows( 'all', '', array( 'language' => ' Polish ' ) ) ), $letters_of( view_rows( 'all', '', array( 'language' => 'Hindi' ) ) ) ), array( 'ADE', 'AE', 'D' ) );
ck( '"none" narrows to the mentors with no language recorded; a record ID among the languages is no language', array( $letters_of( view_rows( 'all', '', array( 'language' => 'none' ) ) ), view_rows( 'all', '', array( 'language' => 'recLNG00000000001' ) ) ), array( 'C', array() ) );
ck( 'a language no mentor holds: nobody', view_rows( 'all', '', array( 'language' => 'Esperanto' ) ), array() );
ck( 'with current students, and with none', array( $letters_of( view_rows( 'all', '', array( 'students' => 'with' ) ) ), $letters_of( view_rows( 'all', '', array( 'students' => 'without' ) ) ) ), array( 'ACE', 'BD' ) );
ck( 'a word that is neither narrows nothing, nor does an array', array( $letters_of( view_rows( 'all', '', array( 'students' => 'many' ) ) ), $letters_of( view_rows( 'all', '', array( 'country' => array( 'Poland' ), 'language' => array( 'English' ) ) ) ) ), array( 'ABCDE', 'ABCDE' ) );
ck( 'a country, a language, students and a find together, in the state shown', array( $letters_of( view_rows( 'all', 'mentor', array( 'country' => 'Poland', 'language' => 'English', 'students' => 'with' ) ) ), $letters_of( view_rows( 'active', 'mentor', array( 'country' => 'Poland', 'language' => 'English', 'students' => 'with' ) ) ), view_rows( 'all', '', array( 'country' => 'Romania', 'language' => 'English' ) ) ), array( 'AE', 'A', array() ) );
ck( 'a narrowed row carries no language, no post and no address out', array_unique( array_merge( ...array_map( 'array_keys', view_rows( 'all', '', array( 'language' => 'English' ) ) ) ) ), array( 'key', 'name', 'state', 'country', 'since', 'current' ) );
$GLOBALS['wpdb']->queries = array();
view_rows( 'all', '', array( 'country' => 'Poland', 'students' => 'with' ) );
$no_language_queries = count( $GLOBALS['wpdb']->queries );
view_rows( 'all', '', array( 'language' => 'English' ) );
ck( 'the languages are read only when a language is asked, in one query', array( $no_language_queries, count( $GLOBALS['wpdb']->queries ) ), array( 0, 1 ) );

$opens      = draw();
$by_country = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_country' => 'Poland' ) );
ck( 'the view narrows by wpcpm_mentors_country, and the fields stay in view', array( names_of( $by_country ), $in_view( $by_country ) ), array( array( 'Mentor A', 'Mentor E' ), true ) );
$by_language = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_language' => 'English' ) );
ck( 'the view narrows by wpcpm_mentors_language, and the fields stay in view', array( names_of( $by_language ), $in_view( $by_language ) ), array( array( 'Mentor A', 'Mentor D', 'Mentor E' ), true ) );
$by_students = draw( array( 'wpcpm_mentors_students' => 'without' ) );
ck( 'the view narrows by wpcpm_mentors_students, in the state shown, and the fields stay in view', array( names_of( $by_students ), $in_view( $by_students ) ), array( array( 'Mentor B', 'Mentor D' ), true ) );
ck( 'as the list opens the fields are in view, in no fold', $in_view( $opens ), true );
ck( 'its fields, the search first and Sort by last, stand in the one grid the lists share, and one Show ends it', 1 === preg_match( '~aria-label="Narrow the list"><div class="wpcpm-ui-field(?:(?!wpcpm-btn).)*id="wpcpm-mentors-find"(?:(?!wpcpm-btn).)*id="wpcpm-mentors-students"(?:(?!wpcpm-btn).)*<div class="wpcpm-ui-sort-by">(?:(?!wpcpm-btn).)*</div></div><div class="wpcpm-ui-narrow__send"><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button></div></div></form>~s', $opens ), true );
$GLOBALS['combos'] = array();
$no_country        = draw( array( 'wpcpm_mentors_country' => 'Atlantis' ) );
$asked_country     = array_column( $GLOBALS['combos'], 'current', 'id' )['wpcpm-mentors-country'] ?? null;
ck( 'a country no mentor is in: the line that says none matches, the fields in view, the field holding what was asked', array( false !== strpos( $no_country, $none ), false === strpos( $no_country, '<table' ), $in_view( $no_country ), $asked_country ), array( true, true, true, 'Atlantis' ) );
$GLOBALS['combos'] = array();
$no_language       = draw( array( 'wpcpm_mentors_language' => 'Esperanto' ) );
$asked_language    = array_column( $GLOBALS['combos'], 'current', 'id' )['wpcpm-mentors-language'] ?? null;
ck( 'a language no mentor holds: the same, with the language asked', array( false !== strpos( $no_language, $none ), $in_view( $no_language ), $asked_language ), array( true, true, 'Esperanto' ) );
$bad_students = draw( array( 'wpcpm_mentors_students' => 'many' ) );
ck( 'a students word that is neither leaves the list as it opens, the fields in view', array( names_of( $bad_students ) === names_of( $opens ), $in_view( $bad_students ) ), array( true, true ) );
ck( 'the filter\'s counts and the lede are the whole list\'s, whatever is narrowed', array( filter_counts( $by_country ), filter_counts( $by_students ), false !== strpos( $by_language, '<p class="wpcpm-head__lede">4 active mentors; 2 with no current student.</p>' ) ), array( array( 'active' => array( 'Active', '4' ), 'inactive' => array( 'Inactive', '1' ), 'all' => array( 'All', '5' ) ), array( 'active' => array( 'Active', '4' ), 'inactive' => array( 'Inactive', '1' ), 'all' => array( 'All', '5' ) ), true ) );

$GLOBALS['combos'] = array();
$fields_html         = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'mentor', 'wpcpm_mentors_country' => 'Poland', 'wpcpm_mentors_language' => 'English', 'wpcpm_mentors_students' => 'with' ) );
$fields            = array();
foreach ( $GLOBALS['combos'] as $combo ) {
	$fields[ $combo['id'] ] = array( $combo['name'], $combo['label'], $combo['options'], $combo['current'] );
}
ck( 'Country is the one combobox: All, the countries the list\'s mentors are in, by name and each once, then Not recorded', $fields['wpcpm-mentors-country'] ?? null, array( 'wpcpm_mentors_country', 'Country', array( '' => 'All', 'Poland' => 'Poland', 'Romania' => 'Romania', 'none' => 'Not recorded' ), 'Poland' ) );
ck( 'Language is the one combobox: All, the languages the list\'s mentors hold, by name and each once, never a record ID, then Not recorded', $fields['wpcpm-mentors-language'] ?? null, array( 'wpcpm_mentors_language', 'Language', array( '' => 'All', 'English' => 'English', 'Hindi' => 'Hindi', 'Polish' => 'Polish', 'Romanian' => 'Romanian', 'none' => 'Not recorded' ), 'English' ) );
ck( 'two comboboxes, Country then Language', array_keys( $fields ), array( 'wpcpm-mentors-country', 'wpcpm-mentors-language' ) );
ck( 'Students is a select: All, With current students, With no current student; it holds what was asked', 1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-mentors-students">Students</label><select class="[^"]*" id="wpcpm-mentors-students" name="wpcpm_mentors_students"><option value="">All</option><option value="with" selected>With current students</option><option value="without">With no current student</option></select>#', $fields_html ), true );
ck( 'the fields stand in this order, the search first, before the one Show, inside the list\'s form', 1 === preg_match( '#<form method="get" role="search">.*<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">.*id="wpcpm-mentors-find".*id="wpcpm-mentors-country".*id="wpcpm-mentors-language".*id="wpcpm-mentors-students".*id="wpcpm-mentors-sort".*<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button></div></div></form>#s', $fields_html ), true );
ck( 'a state of the filter keeps the search and the narrowing', 1 === preg_match( '#<a class="wpcpm-ui-filter__item" href="' . preg_quote( $base . '&amp;wpcpm_mentors_show=inactive&amp;wpcpm_mentors_find=mentor&amp;wpcpm_mentors_country=Poland&amp;wpcpm_mentors_language=English&amp;wpcpm_mentors_students=with', '#' ) . '" data-wpcpm-filter="inactive">#', $fields_html ), true );


/** The addresses of a drawing's links to the list, each as the arguments a browser sends. */
function asked_by_links( $html ) {
	preg_match_all( '#<a [^>]*href="([^"]*[?&;]wpcpm_view=mentors[^"]*)"#', $html, $m );

	return array_map(
		static function ( $href ) {
			parse_str( (string) parse_url( html_entity_decode( $href, ENT_QUOTES ), PHP_URL_QUERY ), $args );

			return $args;
		},
		$m[1]
	);
}
$pair  = 'Trinidad & Tobago';
$both  = 'Sign & Speech';
$odd   = array();
for ( $i = 1; $i <= 60; $i++ ) {
	$odd[] = listed_mentor( $i, sprintf( 'R&D Mentor %02d', $i ), 'active', $pair, array( $both ) );
}
keep_mentors( $odd );
$carried = array();
$drawn   = draw( array( 'wpcpm_mentors_find' => 'R&D', 'wpcpm_mentors_country' => $pair, 'wpcpm_mentors_language' => $both, 'wpcpm_mentors_sort' => 'country' ) );
$taken   = asked_by_links( preg_match( '#<div class="wpcpm-ui-chosen">.*?</ul>.*?</div>#s', $drawn, $m ) ? $m[0] : '' );
foreach ( asked_by_links( (string) preg_replace( '#<div class="wpcpm-ui-chosen">.*?</ul>.*?</div>#s', '', $drawn ) ) as $args ) {
	if ( isset( $args['wpcpm_mentor'] ) ) {
		continue; // A mentor's card.
	}

	$carried[] = array( $args['wpcpm_mentors_find'] ?? null, $args['wpcpm_mentors_country'] ?? null, $args['wpcpm_mentors_language'] ?? null );
}
ck( 'names with "&" in the search, the country and the language: every link of the list (states, headings, pages, sizes) carries them whole, and a link that takes one off carries the other two', array( count( $carried ) >= 11, array_values( array_unique( $carried, SORT_REGULAR ) ), array_map( static function ( $args ) { return array( $args['wpcpm_mentors_find'] ?? null, $args['wpcpm_mentors_country'] ?? null, $args['wpcpm_mentors_language'] ?? null, $args['wpcpm_mentors_sort'] ?? null ); }, $taken ) ), array( true, array( array( 'R&D', $pair, $both ) ), array( array( null, $pair, $both, 'country' ), array( 'R&D', null, $both, 'country' ), array( 'R&D', $pair, null, 'country' ), array( null, null, null, 'country' ) ) ) );

// ------------------------------------------------------------------ sort
echo "--- sort\n";
five_mentors();
$letters = static function ( array $get = array() ) use ( $letters_of ) {
	return implode(
		'',
		array_map(
			static function ( $name ) {
				return substr( $name, -1 );
			},
			names_of( draw( array( 'wpcpm_mentors_show' => 'all' ) + $get ) )
		)
	);
};
ck( 'by mentor, as the list opens, and reversed', array( $letters(), $letters( array( 'wpcpm_mentors_dir' => 'desc' ) ), $letters( array( 'wpcpm_mentors_sort' => 'mentor', 'wpcpm_mentors_dir' => 'desc' ) ) ), array( 'ABCDE', 'EDCBA', 'EDCBA' ) );
ck( 'by country: its name, a country not recorded last both ways, equal countries in name order both ways', array( $letters( array( 'wpcpm_mentors_sort' => 'country' ) ), $letters( array( 'wpcpm_mentors_sort' => 'country', 'wpcpm_mentors_dir' => 'desc' ) ) ), array( 'AEBCD', 'BAECD' ) );
ck( 'by current students, as numbers (0, 0, 1, 2, 3), equal numbers in name order both ways', array( $letters( array( 'wpcpm_mentors_sort' => 'current' ) ), $letters( array( 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc' ) ) ), array( 'BDCEA', 'AECBD' ) );
ck( 'a sort the list does not have, a direction that is none, an array: the list as it opens, or the sort ascending', array( $letters( array( 'wpcpm_mentors_sort' => 'email' ) ), $letters( array( 'wpcpm_mentors_sort' => 'country', 'wpcpm_mentors_dir' => 'sideways' ) ), $letters( array( 'wpcpm_mentors_sort' => array( 'country' ) ) ) ), array( 'ABCDE', 'AEBCD', 'ABCDE' ) );
$_GET = array( 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc' );
ck( 'the rows the list holds are not sorted by the address: by name, as before', $letters_of( class_exists( 'WPCPM_Mentors_View' ) ? held_rows( 'all' ) : array() ), 'ABCDE' );
$_GET = array();

/** Each heading that sorts: its name => its address, its classes, the cell's aria-sort and the link's name. */
function headings_of( $html ) {
	$out = array();

	if ( preg_match_all( '#<th scope="col" role="columnheader" class="[^"]*"( aria-sort="([a-z]*)")?><a class="([^"]*)" href="([^"]*)" aria-label="([^"]*)"><span class="wpcpm-ui-sort__label">([^<]*)</span>#', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $one ) {
			$out[ $one[6] ] = array( $one[4], $one[3], $one[2], $one[5] );
		}
	}

	return $out;
}

$heads = headings_of( draw() );
ck( 'five headings sort: Mentor, Country, Hours a week, Current students, Last seen; State is a plain word', array( array_keys( $heads ), heading_names( draw() ) ), array( array( 'Mentor', 'Country', 'Hours a week', 'Current students', 'Last seen' ), array( 'Mentor', 'Country', 'Hours a week', 'Current students', 'Last seen', 'State' ) ) );
ck( 'as the list opens, Mentor is the sorted column, ascending, and a press reverses it', $heads['Mentor'] ?? null, array( $base . '&amp;wpcpm_mentors_dir=desc', 'wpcpm-ui-sort wpcpm-ui-sort--asc', 'ascending', 'Mentor, sort descending' ) );
ck( 'another column\'s press sorts by it, ascending; its address leaves the direction out', $heads['Country'] ?? null, array( $base . '&amp;wpcpm_mentors_sort=country', 'wpcpm-ui-sort', '', 'Country, sort ascending' ) );
$by_current = headings_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'mentor', 'wpcpm_mentors_language' => 'English', 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc', 'wpcpm_mentors_page' => '1' ) ) );
ck( 'sorted by Current students, most first: its heading says so, and a press sorts it ascending', $by_current['Current students'] ?? null, array( $base . '&amp;wpcpm_mentors_show=all&amp;wpcpm_mentors_find=mentor&amp;wpcpm_mentors_language=English&amp;wpcpm_mentors_sort=current', 'wpcpm-ui-sort wpcpm-ui-sort--desc', 'descending', 'Current students, sort ascending' ) );
ck( 'the other headings keep the state shown, the search and the narrowing, and Mentor\'s goes back to the list\'s own order', array( $by_current['Mentor'] ?? null, $by_current['Country'][0] ?? null ), array( array( $base . '&amp;wpcpm_mentors_show=all&amp;wpcpm_mentors_find=mentor&amp;wpcpm_mentors_language=English', 'wpcpm-ui-sort', '', 'Mentor, sort ascending' ), $base . '&amp;wpcpm_mentors_show=all&amp;wpcpm_mentors_find=mentor&amp;wpcpm_mentors_language=English&amp;wpcpm_mentors_sort=country' ) );
$sort_fields = draw( array( 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc' ) );
ck( 'the fields hold Sort by, with what the list is sorted by, each column both ways', array(
	1 === preg_match( '#<div class="wpcpm-ui-sort-by"><div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-mentors-sort">Sort by</label><select class="[^"]*" id="wpcpm-mentors-sort" name="wpcpm_mentors_sort"><option value="mentor-asc">Mentor, A to Z</option><option value="mentor-desc">Mentor, Z to A</option><option value="country-asc">Country, A to Z</option><option value="country-desc">Country, Z to A</option><option value="hours-asc">Hours a week, fewest first</option><option value="hours-desc">Hours a week, most first</option><option value="current-asc">Current students, fewest first</option><option value="current-desc" selected>Current students, most first</option><option value="seen-asc">Last seen, oldest first</option><option value="seen-desc">Last seen, newest first</option></select></div></div>#', $sort_fields ),
	draw( array( 'wpcpm_mentors_sort' => 'current-desc' ) ) === $sort_fields,
	$in_view( $sort_fields ),
), array( true, true, true ) );
ck( 'a state of the filter keeps the sort', 1 === preg_match( '#href="' . preg_quote( $base . '&amp;wpcpm_mentors_show=all&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc', '#' ) . '" data-wpcpm-filter="all">#', $sort_fields ), true );

// ------------------------------------------------------------------ paging
echo "--- paging\n";
many_mentors( 120 );
$GLOBALS['umeta']        = array();
$GLOBALS['umeta_writes'] = array();
$writes_before           = $GLOBALS['writes'];

/** The paging line of a drawing: its words, each step's address (null for one that is off), the page said, each size's address and the current size. */
function paging_of( $html ) {
	if ( ! preg_match( '#<nav class="wpcpm-ui-paging" aria-label="([^"]*)">(.*?)</nav>#s', $html, $nav ) ) {
		return null;
	}

	$steps = array();
	preg_match_all( '#<(a|span) class="wpcpm-ui-paging__step[^"]*"(?: href="([^"]*)")?[^>]*>([^<]*)</(?:a|span)>#', $nav[2], $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$steps[ $one[3] ] = 'a' === $one[1] ? $one[2] : null;
	}

	$sizes   = array();
	$current = null;
	preg_match_all( '#<a class="wpcpm-ui-paging__size( wpcpm-ui-paging__size--current)?" href="([^"]*)"[^>]*>([^<]*)</a>#', $nav[2], $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$sizes[ $one[3] ] = $one[2];
		$current          = '' !== $one[1] ? $one[3] : $current;
	}

	return array(
		'label'   => $nav[1],
		'line'    => preg_match( '#<p class="wpcpm-ui-paging__line">([^<]*)</p>#', $nav[2], $line ) ? $line[1] : null,
		'now'     => preg_match( '#<span class="wpcpm-ui-paging__now">([^<]*)</span>#', $nav[2], $now ) ? $now[1] : null,
		'steps'   => $steps,
		'sizes'   => $sizes,
		'current' => $current,
	);
}

$p1 = draw();
ck( '120 mentors: the page holds the first 20, in the list\'s order', array( count( names_of( $p1 ) ), names_of( $p1 )[0] ?? null, names_of( $p1 )[19] ?? null ), array( 20, 'Mentor 0001', 'Mentor 0020' ) );
ck( 'the paging line stands after the table and ends the view; over the table, how many mentors the choices leave, not the page\'s 20', array( 1 === preg_match( '#</table><nav class="wpcpm-ui-paging" aria-label="Mentors, pages">(?:(?!</nav>).)*</nav>$#s', without_bar( draw() ) ), false !== strpos( draw(), '<p class="wpcpm-ui-list-head__count">120 mentors</p>' ) ), array( true, true ) );
ck( 'page 1 of 6: its words, First and Previous off, Next and Last with the page and the rows', paging_of( $p1 ), array(
	'label'   => 'Mentors, pages',
	'line'    => '1 to 20 of 120',
	'now'     => 'Page 1 of 6',
	'steps'   => array( 'First' => null, 'Previous' => null, 'Next' => $base . '&amp;wpcpm_mentors_page=2&amp;wpcpm_mentors_rows=20', 'Last' => $base . '&amp;wpcpm_mentors_page=6&amp;wpcpm_mentors_rows=20' ),
	'sizes'   => array( '20' => $base . '&amp;wpcpm_mentors_rows=20', '50' => $base . '&amp;wpcpm_mentors_rows=50', '100' => $base . '&amp;wpcpm_mentors_rows=100' ),
	'current' => '20',
) );
$p3   = draw( array( 'wpcpm_mentors_page' => '6' ) );
$p3_p = paging_of( $p3 );
ck( 'page 6: the 20 left, Next and Last off, First the list\'s own address', array( count( names_of( $p3 ) ), names_of( $p3 )[0] ?? null, $p3_p['line'] ?? null, $p3_p['now'] ?? null, $p3_p['steps']['First'] ?? null, $p3_p['steps']['Next'] ?? 'off', $p3_p['steps']['Last'] ?? 'off' ), array( 20, 'Mentor 0101', '101 to 120 of 120', 'Page 6 of 6', $base, 'off', 'off' ) );
ck( 'a page past the last is the last; page 0, a word and an array are the first', array( names_of( draw( array( 'wpcpm_mentors_page' => '9' ) ) ) === names_of( $p3 ), names_of( draw( array( 'wpcpm_mentors_page' => '0' ) ) ) === names_of( $p1 ), names_of( draw( array( 'wpcpm_mentors_page' => 'two' ) ) ) === names_of( $p1 ), names_of( draw( array( 'wpcpm_mentors_page' => array( '2' ) ) ) ) === names_of( $p1 ) ), array( true, true, true, true ) );
ck( 'reading the pages wrote nothing', array( $GLOBALS['writes'], $GLOBALS['umeta_writes'] ), array( $writes_before, array() ) );
$r50   = draw( array( 'wpcpm_mentors_rows' => '50' ) );
$r50_p = paging_of( $r50 );
ck( '50 rows a page: 50 rows, three pages, 50 the current size', array( count( names_of( $r50 ) ), $r50_p['line'] ?? null, $r50_p['now'] ?? null, $r50_p['current'] ?? null ), array( 50, '1 to 50 of 120', 'Page 1 of 3', '50' ) );
ck( 'the choice is kept for the reader and this list, in one user meta, and nothing else is written', array( $GLOBALS['umeta'], $GLOBALS['umeta_writes'] ), array( array( 7 => array( 'wpcpm_list_rows' => array( 'wpcpm_mentors' => 50 ) ) ), array( array( 7, 'wpcpm_list_rows' ) ) ) );
$GLOBALS['manage'] = array( 7, 8 );
ck( 'so the list opens at 50 rows the next time, and for nobody else', array( count( names_of( draw() ) ), count( names_of( draw( array(), 8 ) ) ) ), array( 50, 20 ) );
$GLOBALS['manage'] = array( 7 );
ck( 'a size that is not offered is the kept one', count( names_of( draw( array( 'wpcpm_mentors_rows' => '30' ) ) ) ), 50 );
ck( 'with a kept size that is not 20, every link says the rows', array( paging_of( draw() )['steps']['Next'] ?? null, headings_of( draw() )['Country'][0] ?? null ), array( $base . '&amp;wpcpm_mentors_page=2&amp;wpcpm_mentors_rows=50', $base . '&amp;wpcpm_mentors_sort=country&amp;wpcpm_mentors_rows=50' ) );
$GLOBALS['umeta']        = array();
$GLOBALS['umeta_writes'] = array();

// The sixty mentors in Poland, by most current students first and then by name, worked out here apart from the view.
$expected = array();
for ( $i = 1; $i <= 120; $i += 2 ) {
	$expected[] = array( $i % 5, sprintf( 'Mentor %04d', $i ) );
}
usort(
	$expected,
	static function ( $a, $b ) {
		return $b[0] <=> $a[0] ?: strcmp( $a[1], $b[1] );
	}
);
$tail    = '&amp;wpcpm_mentors_show=all&amp;wpcpm_mentors_find=mentor&amp;wpcpm_mentors_country=Poland';
$carry   = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'mentor', 'wpcpm_mentors_country' => 'Poland', 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc', 'wpcpm_mentors_page' => '2', 'wpcpm_mentors_rows' => '20' ) );
$carry_p = paging_of( $carry );
ck( 'narrowed, found, sorted and paged together: 60 mentors, the second 20, most current students first', array( $carry_p['line'] ?? null, names_of( $carry ) ), array( '21 to 40 of 60', array_column( array_slice( $expected, 20, 20 ), 1 ) ) );
ck( 'every step keeps the state shown, the search, the narrowing and the sort', $carry_p['steps'] ?? null, array(
	'First'    => $base . $tail . '&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc',
	'Previous' => $base . $tail . '&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc',
	'Next'     => $base . $tail . '&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc&amp;wpcpm_mentors_page=3&amp;wpcpm_mentors_rows=20',
	'Last'     => $base . $tail . '&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc&amp;wpcpm_mentors_page=3&amp;wpcpm_mentors_rows=20',
) );
ck( 'a size goes back to the first page and keeps the rest', $carry_p['sizes']['100'] ?? null, $base . $tail . '&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc&amp;wpcpm_mentors_rows=100' );
ck( 'a heading goes back to the first page and keeps the rest', headings_of( $carry )['Country'][0] ?? null, $base . $tail . '&amp;wpcpm_mentors_sort=country' );
ck( 'a state of the filter goes back to the first page and keeps the rest', 1 === preg_match( '#href="' . preg_quote( $base . str_replace( 'show=all', 'show=inactive', $tail ) . '&amp;wpcpm_mentors_sort=current&amp;wpcpm_mentors_dir=desc', '#' ) . '" data-wpcpm-filter="inactive">#', $carry ), true );
ck( 'and the filter\'s counts are still the whole list\'s', filter_counts( $carry )['all'] ?? null, array( 'All', '120' ) );
$GLOBALS['umeta']        = array();
$GLOBALS['umeta_writes'] = array();
$few = draw( array( 'wpcpm_mentors_find' => 'Mentor 000' ) );
ck( 'nine mentors: one line, no steps, no sizes', array( paging_of( $few )['line'] ?? null, paging_of( $few )['steps'] ?? null, paging_of( $few )['sizes'] ?? null ), array( '1 to 9 of 9', array(), array() ) );
ck( 'nobody: no paging line at all', paging_of( draw( array( 'wpcpm_mentors_find' => 'nobody at all' ) ) ), null );
ck( 'with the setting off the list is paged the same, and has no file', array( paging_of( draw( array(), 7, false ) )['line'] ?? null, substr_count( draw( array(), 7, false ), 'admin-post' ) ), array( '1 to 20 of 120', 0 ) );

// ------------------------------------------------------------------ what is chosen
echo "--- what is chosen\n";
five_mentors();
/** What the view says is chosen: the words of each choice => the address without it, then Clear all's. */
function chosen_of( $html ) {
	$out  = array();
	$part = preg_match( '#<div class="wpcpm-ui-chosen">.*?</ul>.*?</div>#s', (string) $html, $m ) ? $m[0] : '';
	preg_match_all( '#<a class="(?:wpcpm-ui-chosen__item|wpcpm-btn wpcpm-btn--quiet)" href="([^"]*)"[^>]*>(?:<span class="wpcpm-ui-chosen__words">([^<]*)</span>|(Clear all))#', $part, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$out[ html_entity_decode( '' !== $one[2] ? $one[2] : $one[3], ENT_QUOTES ) ] = html_entity_decode( $one[1], ENT_QUOTES );
	}
	return $out;
}
$bare = html_entity_decode( $base, ENT_QUOTES );
ck( 'as the list opens, on another state of the filter, on another page and at another size, and with a sort alone: nothing is said to be chosen, no Clear all', array_map( static function ( $get ) { return array( chosen_of( draw( $get ) ), substr_count( draw( $get ), 'Clear all' ) ); }, array( array(), array( 'wpcpm_mentors_show' => 'all' ), array( 'wpcpm_mentors_show' => 'inactive', 'wpcpm_mentors_page' => '2', 'wpcpm_mentors_rows' => '20' ), array( 'wpcpm_mentors_sort' => 'country', 'wpcpm_mentors_dir' => 'desc' ) ) ), array_fill( 0, 4, array( array(), 0 ) ) );
$GLOBALS['umeta']        = array();
$GLOBALS['umeta_writes'] = array();
ck( 'each choice is said by its field and its words, with the address that takes it off; the state shown and the sort stay', chosen_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'mentor', 'wpcpm_mentors_country' => 'none', 'wpcpm_mentors_language' => 'English', 'wpcpm_mentors_students' => 'with', 'wpcpm_mentors_sort' => 'country' ) ) ), array(
	'Find a mentor: mentor'           => $bare . '&wpcpm_mentors_show=all&wpcpm_mentors_country=none&wpcpm_mentors_language=English&wpcpm_mentors_students=with&wpcpm_mentors_sort=country',
	'Country: Not recorded'           => $bare . '&wpcpm_mentors_show=all&wpcpm_mentors_find=mentor&wpcpm_mentors_language=English&wpcpm_mentors_students=with&wpcpm_mentors_sort=country',
	'Language: English'               => $bare . '&wpcpm_mentors_show=all&wpcpm_mentors_find=mentor&wpcpm_mentors_country=none&wpcpm_mentors_students=with&wpcpm_mentors_sort=country',
	'Students: With current students' => $bare . '&wpcpm_mentors_show=all&wpcpm_mentors_find=mentor&wpcpm_mentors_country=none&wpcpm_mentors_language=English&wpcpm_mentors_sort=country',
	'Clear all'                       => $bare . '&wpcpm_mentors_show=all&wpcpm_mentors_sort=country',
) );
$nobody_left = draw( array( 'wpcpm_mentors_language' => 'Esperanto' ) );
ck( 'right under the form; with nobody left it still stands, so the way back is in view, and there is no count and no file', array( 1 === preg_match( '#</form><div class="wpcpm-ui-chosen">.*</div><p class="wpcpm-ui-list__empty">#s', $nobody_left ), array_keys( chosen_of( $nobody_left ) ), substr_count( $nobody_left, 'wpcpm-ui-list-head' ), substr_count( $nobody_left, 'admin-post' ) ), array( true, array( 'Language: Esperanto', 'Clear all' ), 0, 0 ) );

// ------------------------------------------------------------------ the CSV
echo "--- the CSV\n";

/** Run the handler in a run of its own and say what it did. */
function csv_run( array $spec = array() ) {
	$line = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' csv-child ' . escapeshellarg( (string) json_encode( $spec ) ) . ' 2>/dev/null' );
	$out  = json_decode( (string) $line, true );

	if ( ! is_array( $out ) ) {
		return array( 'body' => '', 'sent' => array(), 'died' => 'no answer', 'referer' => array(), 'list_reads' => -1, 'meta_reads' => array( 'no answer' ), 'meta_primed' => array(), 'posts_read' => array(), 'queries' => array(), 'umeta_writes' => array( 'no answer' ), 'writes' => array() );
	}

	$out['body'] = (string) base64_decode( (string) $out['body'] );

	return $out;
}

/** A file's lines, each as the cells a spreadsheet reads. */
function csv_cells( $body ) {
	$text  = 0 === strpos( $body, "\xEF\xBB\xBF" ) ? substr( $body, 3 ) : $body;
	$lines = '' === $text ? array() : explode( "\r\n", rtrim( $text, "\r\n" ) );

	return array_map(
		static function ( $one ) {
			return str_getcsv( $one, ',', '"', '' );
		},
		$lines
	);
}

$csv_heads = array( 'Mentor', 'State', 'Country', 'Languages', 'Mentor since', 'Current students', 'Hours a week' );

ck(
	'init() hooks admin_post_wpcpm_mentors_csv to handle_csv() and nothing else',
	class_exists( 'WPCPM_Mentors_View' ) && is_callable( array( 'WPCPM_Mentors_View', 'init' ) ) ? ( function () {
		$GLOBALS['hooks'] = array();
		WPCPM_Mentors_View::init();

		return $GLOBALS['hooks'];
	} )() : 'no init',
	array( array( 'admin_post_wpcpm_mentors_csv', array( 'WPCPM_Mentors_View', 'handle_csv' ), 10, 1 ) )
);

// The foot, in site mode only.
five_mentors();
$foot_pat  = '#<form method="get" action="https://example\.test/wp-admin/admin-post\.php">(.*?)</form>#s';
$foot_site = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'mentor', 'wpcpm_mentors_country' => 'Poland', 'wpcpm_mentors_language' => 'English', 'wpcpm_mentors_students' => 'with', 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc', 'wpcpm_mentors_page' => '1' ) );
$foot_off  = draw( array(), 7, false );
ck( 'with the setting off there is no foot: no admin-post form, no word of CSV or download', array( preg_match( $foot_pat, $foot_off ), false === stripos( $foot_off, 'csv' ), false === stripos( $foot_off, 'download' ) ), array( 0, true, true ) );
$foot   = preg_match( $foot_pat, $foot_site, $foot_parts ) ? $foot_parts[1] : '';
$hidden = array();
preg_match_all( '#<input type="hidden" name="([a-z_]+)" value="([^"]*)"#', $foot, $m, PREG_SET_ORDER );
foreach ( $m as $one ) {
	$hidden[ $one[1] ] = $one[2];
}
ck( 'in site mode the file is one GET form to admin-post.php, at the end of the line over the list, outside the list\'s own form', array( preg_match_all( $foot_pat, $foot_site ), 1 === preg_match( '#</form>(?:(?!<form).)*<div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">[^<]*</p><p class="wpcpm-ui-list-head__note">[^<]*</p><form method="get" action="https://example\.test/wp-admin/admin-post\.php">.*?</form></div><div class="wpcpm-ui-picks">#s', $foot_site ) ), array( 1, true ) );
ck( 'the foot carries the action, the state shown, the search, the narrowing and the sort as hidden fields, neither the page nor the rows, and the nonce of the action with no id', array( $hidden, false === strpos( $foot, 'id="_wpnonce"' ) ), array( array(
	'action'                 => 'wpcpm_mentors_csv',
	'wpcpm_mentors_show'     => 'all',
	'wpcpm_mentors_find'     => 'mentor',
	'wpcpm_mentors_country'  => 'Poland',
	'wpcpm_mentors_language' => 'English',
	'wpcpm_mentors_students' => 'with',
	'wpcpm_mentors_invite'   => '',
	'wpcpm_mentors_follow'   => '',
	'wpcpm_mentors_sort'     => 'current',
	'wpcpm_mentors_dir'      => 'desc',
	'_wpnonce'               => 'nonce-wpcpm_mentors_csv',
), true ) );
ck(
	'one quiet submit button "Download as CSV" ends it',
	array( substr_count( $foot, '<button' ), 1 === preg_match( '#<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Download as CSV</button>$#', $foot ) ),
	array( 1, true )
);

// The file.
$csv_all = csv_run( array( 'get' => array( 'wpcpm_mentors_show' => 'all' ), 'hours' => array( '5', '0', '2.5' ) ) );
ck( 'the file: the headings, then every mentor of the state shown, in name order; a country, a day and the hours a week not recorded are empty cells, a 0 too, and the hours come last, so the other columns keep their places', csv_cells( $csv_all['body'] ), array(
	$csv_heads,
	array( 'Mentor A', 'Active', 'Poland', 'Polish, English', '2026-12-28', '3', '5' ),
	array( 'Mentor B', 'Active', 'Romania', 'Romanian', '', '0', '' ),
	array( 'Mentor C', 'Active', '', '', '', '1', '2.5' ),
	array( 'Mentor D', 'Active', '', 'English, Hindi', '', '0', '' ),
	array( 'Mentor E', 'Inactive', 'Poland', 'English, Polish', '2026-12-28', '2', '' ),
) );
ck( 'it starts with the BOM, is never cached, and nothing stops it', array( 0 === strpos( $csv_all['body'], "\xEF\xBB\xBF" ), $csv_all['sent'], $csv_all['died'] ), array( true, array( 'nocache_headers' ), '' ) );
ck( 'no address, no key and no record ID in the file', array( false === strpos( $csv_all['body'], '@' ), false === strpos( $csv_all['body'], 'mntLIST' ), false === strpos( $csv_all['body'], 'rec' ) ), array( true, true, true ) );
ck( 'the nonce is checked first, for the file\'s own action', $csv_all['referer'], array( array( 'wpcpm_mentors_csv', '_wpnonce' ) ) );
ck( 'the file reads the list once, and the languages and the hours in one query of each key; no record at a time, nothing written', array( $csv_all['list_reads'], count( $csv_all['queries'] ), $csv_all['meta_reads'], $csv_all['meta_primed'], $csv_all['posts_read'], $csv_all['writes'], $csv_all['umeta_writes'] ), array( 1, 2, array(), array(), array(), array(), array() ) );
$csv_active = csv_run();
ck( 'with no state asked, the active mentors', array_column( csv_cells( $csv_active['body'] ), 0 ), array( 'Mentor', 'Mentor A', 'Mentor B', 'Mentor C', 'Mentor D' ) );
$csv_narrow = csv_run( array( 'get' => array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_language' => 'English', 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc' ) ) );
ck( 'narrowed and sorted as the list: who speaks English, most current students first', array_column( csv_cells( $csv_narrow['body'] ), 0 ), array( 'Mentor', 'Mentor A', 'Mentor E', 'Mentor D' ) );
$csv_none = csv_run( array( 'get' => array( 'wpcpm_mentors_country' => 'Atlantis' ) ) );
ck( 'nobody matches: the headings alone', csv_cells( $csv_none['body'] ), array( $csv_heads ) );
$csv_many  = csv_run( array( 'many' => 120, 'get' => array( 'wpcpm_mentors_page' => '2', 'wpcpm_mentors_rows' => '20' ) ) );
$many_rows = csv_cells( $csv_many['body'] );
ck( 'every page of the list is in the file, whatever page and rows the address names, and no size is kept', array( count( $many_rows ), $many_rows[1][0] ?? null, $many_rows[120][0] ?? null, $csv_many['umeta_writes'] ), array( 121, 'Mentor 0001', 'Mentor 0120', array() ) );
$csv_bad = csv_run( array( 'nonce_ok' => false ) );
ck( 'a nonce that does not pass: stopped before anything is read', array( $csv_bad['died'], $csv_bad['body'], $csv_bad['list_reads'], $csv_bad['queries'] ), array( 'wp_die:403:The link you followed has expired.', '', 0, array() ) );
$csv_other = csv_run( array( 'request' => array( '_wpnonce' => 'nonce-wpcpm_students_csv' ) ) );
ck( 'another action\'s nonce does not pass', array( $csv_other['died'], $csv_other['body'] ), array( 'wp_die:403:The link you followed has expired.', '' ) );
$csv_31 = csv_run( array( 'uid' => 31 ) );
ck( 'a signed-in person who does not manage the program is refused, with nothing read and nothing sent', array( $csv_31['died'], $csv_31['body'], $csv_31['list_reads'], $csv_31['queries'], $csv_31['sent'] ), array( 'wp_die:403:You do not have permission to manage the program.', '', 0, array(), array() ) );
$csv_off = csv_run( array( 'on_site' => false ) );
ck( 'with the setting off a hand-made request with a good nonce is answered with the read-only line, nothing sent, no list read', array( $csv_off['died'], $csv_off['body'], $csv_off['list_reads'], $csv_off['queries'] ), array( 'wp_die:403:' . $line, '', 0, array() ) );

// ------------------------------------------------------------------ the list's layout cases, and the time a long list takes
echo "--- the list's layout cases\n";
five_mentors();
$list_cases = array(
	'narrowed'                              => draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_country' => 'Poland', 'wpcpm_mentors_language' => 'English' ) ),
	'sorted by current students'            => draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc' ) ),
	'a narrowing nobody matches'            => draw( array( 'wpcpm_mentors_language' => 'Esperanto' ) ),
);
many_mentors( 120 );
$list_cases['120 mentors, the first page of three'] = draw();
ck( 'four more cases for the harness, each a drawing', array( count( $list_cases ), count( array_filter( $list_cases, 'strlen' ) ) ), array( 4, 4 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $list_cases as $name => $html ) {
		wpcpm_layout_keep( 'Mentors view: ' . $name, $html, 'administrator/mentors' );
	}
}
many_mentors( 600 );
$started = microtime( true );
$long    = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_language' => 'Polish', 'wpcpm_mentors_sort' => 'current', 'wpcpm_mentors_dir' => 'desc', 'wpcpm_mentors_rows' => '100' ) );
$took    = microtime( true ) - $started;
ck( '600 mentors, narrowed by a language, sorted and paged at 100: one page drawn, in under a quarter of a second', array( count( names_of( $long ) ), paging_of( $long )['line'] ?? null, $took < 0.25 ), array( 100, '1 to 100 of 400', true ) );
$GLOBALS['umeta']        = array();
$GLOBALS['umeta_writes'] = array();

echo "\n" . ( $fail ? "$fail of $total checks FAILED" : "all $total checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
