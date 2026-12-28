<?php
/**
 * The Mentors view of the Administrator Dashboard: every live mentor record with its country, current students, start
 * and state, filtered by state and found by name, address or WordPress.org username, from the record in both modes.
 *
 * What is pinned here and why:
 *
 * - **The public face:** `render()`, `rows()`, `counts()` and `forget()`, a final class, no hook and no `init()`; the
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
function add_query_arg( $args, $url_or_value = null, $url = null ) {
	if ( ! is_array( $args ) ) {
		$args = array( $args => $url_or_value );
	} else {
		$url = $url_or_value;
	}

	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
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

/** The dashboard's address of a view, as the page prints it. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG = 'wpcpm_view';

	public static function view_url( $view = 'overview' ) {
		return 'https://example.org/administrator-dashboard/?wpcpm_view=' . $view;
	}
}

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

mentor( 'private', 21, mentor_fields( $m1, 'Pădure Înaltă', 'active', 'padure@example.org', array( 'profile' => 'https://profiles.wordpress.org/padure-example/', 'country' => 'Romania', 'since' => 1798423200 ) ) );
mentor( 'private', 22, mentor_fields( $m2, 'Źdźbło Łąkowe', 'active', 'zdzblo@example.org', array( 'country' => $country_id ) ) );
mentor( 'private', 0, mentor_fields( $m3, 'الواحة الخضراء', 'inactive', 'alwaha@example.org', array( 'country' => 'Poland' ) ) );
mentor( $removed, 0, mentor_fields( $m4, '架空 花子', 'active', 'hanako@example.org', array( 'country' => 'Japan' ) ) );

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

function view_rows( $show = 'active', $find = '' ) {
	if ( ! class_exists( 'WPCPM_Mentors_View' ) ) {
		return array( array( 'no class' => 1 ) );
	}

	WPCPM_Mentors_View::forget();

	return WPCPM_Mentors_View::rows( $show, $find );
}

/** The cells of a table's body rows, as the words a reader reads. */
function table_rows( $html ) {
	$rows = array();

	if ( ! preg_match( '#<tbody[^>]*>(.*)</tbody>#s', $html, $body ) ) {
		return $rows;
	}

	preg_match_all( '#<tr role="row">(.*?)</tr>#s', $body[1], $trs );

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

$line  = 'Read only until the site keeps the record on 28 December. Until then, change students and mentors in Airtable.';
$none  = '<p class="wpcpm-ui-list__empty">No mentor matches.</p>';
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
	ck( 'the public methods are render, rows, counts and forget, and no init', $methods, array( 'counts', 'forget', 'render', 'rows' ) );
	$signature = array();
	foreach ( array( 'render', 'rows', 'counts' ) as $name ) {
		$params = array();
		foreach ( $class->getMethod( $name )->getParameters() as $param ) {
			$params[] = ( $param->getType() ? $param->getType() . ' ' : '' ) . '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
		}
		$signature[ $name ] = array( $params, (string) $class->getMethod( $name )->getReturnType() );
	}
	ck(
		'render( array $frame = array() ): void, rows( $show = \'active\', $find = \'\' ): array, counts(): array',
		$signature,
		array(
			'render' => array( array( "array \$frame = array (\n)" ), 'void' ),
			'rows'   => array( array( "\$show = 'active'", "\$find = ''" ), 'array' ),
			'counts' => array( array(), 'array' ),
		)
	);
	$constants = $class->getConstants();
	ck( 'the constants are all private', array_map( 'strval', array_map( static function ( $c ) { return $c->isPrivate() ? 'private' : 'public'; }, $class->getReflectionConstants() ) ), array_fill( 0, 5, 'private' ) );
	ck(
		'the constants are the dashboard\'s strings and the three states',
		$constants,
		array(
			'VIEW'       => 'mentors',
			'ARG_MENTOR' => 'wpcpm_mentor',
			'ARG_SHOW'   => 'wpcpm_mentors_show',
			'ARG_FIND'   => 'wpcpm_mentors_find',
			'SHOW'       => array( 'active', 'inactive', 'all' ),
		)
	);
	ck( 'the class is final', $class->isFinal(), true );
	$source = (string) file_get_contents( $view_file );
	ck( 'no hook, no write, no request, no Airtable in the file', array( 0, 0, 0, 0 ), array(
		preg_match( '/\b(add_action|add_filter|do_action|apply_filters)\s*\(/', $source ),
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
ck( 'the filter\'s current choice is Active, and only it', array( substr_count( $site, 'aria-current="page"' ), 1 === preg_match( '#aria-current="page" data-wpcpm-filter="active"#', $site ) ), array( 1, true ) );
ck( 'the table: Mentor, Country, Current students, Since, State, captioned Mentors, five columns', array( preg_match_all( '#<th scope="col"#', $site ), preg_match_all( '#<th scope="col" role="columnheader" class="[^"]*">([^<]*)</th>#', $site, $th ) ? $th[1] : array(), 1 === preg_match( '#<caption class="screen-reader-text">Mentors</caption>#', $site ), false === strpos( $site, 'wpcpm-ui-table--wide' ) ), array( 5, array( 'Mentor', 'Country', 'Current students', 'Since', 'State' ), true, true ) );
ck( 'the rows: Pădure Înaltă (2 students), then Źdźbło Łąkowe (0), by name without regard to accents', table_rows( $site ), array( array( 'Pădure Înaltă', 'Romania', '2', 'December 28, 2026', 'Active' ), array( 'Źdźbło Łąkowe', 'Not recorded', '0', 'Not recorded', 'Active' ) ) );
ck( 'the first column is the row header, drawn as a body cell', 2, substr_count( $site, '<th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead">' ) );
ck( 'the state column joins the header line when stacked, and the students are a number column, the start a date column', array( 2, 2, 2 ), array( substr_count( $site, 'wpcpm-ui-cell--joins' ), substr_count( $site, '<td class="wpcpm-ui-cell--num' ), substr_count( $site, '<td class="wpcpm-ui-cell--date' ) ) );
ck( 'a country kept as a Countries record ID is "Not recorded", muted, and the ID is nowhere in the drawing', array( false === strpos( $site, $country_id ), 1 === preg_match( '#<td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty"[^>]*>Not recorded</td>#', $site ), 1 === preg_match( '#<td class="wpcpm-ui-cell--date wpcpm-ui-cell--empty"[^>]*>Not recorded</td>#', $site ) ), array( true, true, true ) );
$links = array();
if ( preg_match_all( '#<a href="([^"]*)">([^<]*)</a>#', $site, $lm, PREG_SET_ORDER ) ) {
	foreach ( $lm as $one ) {
		if ( false !== strpos( $one[1], 'wpcpm_mentor=' ) ) {
			$links[ html_entity_decode( $one[2] ) ] = html_entity_decode( $one[1] );
		}
	}
}
ck( 'each name is a link to the mentor\'s card, the row\'s one link', array( $links, 2 === preg_match_all( '#<th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead"><a #', $site ), 2 === preg_match_all( '#<tr role="row"><th scope="row"#', $site ) ), array( array( 'Pădure Înaltă' => 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $m1, 'Źdźbło Łąkowe' => 'https://example.org/administrator-dashboard/?wpcpm_view=mentors&wpcpm_mentor=' . $m2 ), true, true ) );
ck( 'the state is a green "Active" tag', 2, substr_count( $site, '<span class="wpcpm-status wpcpm-status--green">Active</span>' ) );
ck( 'no address, no profile and no account login in a drawing that holds the rows', array( true, false, false, false, false ), array( false !== strpos( $site, 'Pădure Înaltă' ), false !== strpos( $site, '@example.org' ), false !== strpos( $site, 'padure-example' ), false !== strpos( $site, 'padure_login' ), false !== strpos( $site, 'profiles.wordpress.org' ) ) );

$inactive = draw( array( 'wpcpm_mentors_show' => 'inactive' ) );
ck( 'Inactive: the one inactive mentor, with 1 current student, "Poland", since "Not recorded" and a neutral tag', array( table_rows( $inactive ), substr_count( $inactive, '<span class="wpcpm-status">Inactive</span>' ), 1 === preg_match( '#aria-current="page" data-wpcpm-filter="inactive"#', $inactive ), false !== strpos( $inactive, $lede ) ), array( array( array( 'الواحة الخضراء', 'Poland', '1', 'Not recorded', 'Inactive' ) ), 1, true, true ) );
$all = draw( array( 'wpcpm_mentors_show' => 'all' ) );
ck( 'All: three rows, the Arabic name after the Latin ones; the removed mentor in none of the three', array( names_of( $all ), false === strpos( $site . $inactive . $all, '架空' ) ), array( array( 'Pădure Înaltă', 'Źdźbło Łąkowe', 'الواحة الخضراء' ), true ) );
$unknown = draw( array( 'wpcpm_mentors_show' => 'everyone' ) );
ck( 'an unknown show is active', array( names_of( $unknown ), preg_match( '#aria-current="page" data-wpcpm-filter="active"#', $unknown ), 1 === preg_match( '#name="wpcpm_mentors_show" value="active"#', $unknown ) ), array( array( 'Pădure Înaltă', 'Źdźbło Łąkowe' ), 1, true ) );

// ------------------------------------------------------------------ rows() and counts()
echo "--- rows and counts\n";
ck(
	'rows() shapes each mentor: key, name, state, country, since (an int), current',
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
ck( 'find " zdzblo " finds Źdźbło Łąkowe, accents and case aside', names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => ' zdzblo ' ) ) ), array( 'Źdźbło Łąkowe' ) );
ck( 'a find of the name alone, not the address, takes the accents off: "zdzblo lakowe" finds Źdźbło Łąkowe', names_of( draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'zdzblo lakowe' ) ) ), array( 'Źdźbło Łąkowe' ) );
ck( 'find by an address finds the mentor in the state shown only: an inactive mentor\'s address in Active finds nothing', array( names_of( draw( array( 'wpcpm_mentors_find' => 'alwaha@example' ) ) ), names_of( draw( array( 'wpcpm_mentors_find' => 'zdzblo@example' ) ) ) ), array( array(), array( 'Źdźbło Łąkowe' ) ) );
$nobody = draw( array( 'wpcpm_mentors_show' => 'all', 'wpcpm_mentors_find' => 'nobody' ) );
ck( 'find "nobody" draws "No mentor matches." and no table', array( false !== strpos( $nobody, $none ), false === strpos( $nobody, '<table' ) ), array( true, true ) );
$arabic = draw( array( 'wpcpm_mentors_show' => 'active', 'wpcpm_mentors_find' => 'الواحة' ) );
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
	WPCPM_Mentors_View::rows( 'all', 'PADURE' );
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
ck( 'one form: a GET form, the search landmark, holding the bar', 1 === preg_match( '#<form method="get" role="search"><input type="hidden" name="wpcpm_view" value="mentors" /><input type="hidden" name="wpcpm_mentors_show" value="active" /><div class="wpcpm-ui-bar"><div class="wpcpm-ui-filter" role="group" aria-label="Show">.*</div><div class="wpcpm-ui-search">.*</div></div></form>#s', $site ), true );
ck( 'the bar is the only form', substr_count( $site, '<form' ), 1 );
ck( 'the box is labelled "Find a mentor", is a search box named wpcpm_mentors_find, and is tied to its hint', array(
	1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-mentors-find">Find a mentor</label>#', $site ),
	1 === preg_match( '#<input type="search" class="wpcpm-ui-field__control" id="wpcpm-mentors-find" name="wpcpm_mentors_find"[^>]* aria-describedby="wpcpm-mentors-find-hint"#', $site ),
	substr_count( $site, '<p class="wpcpm-ui-field__hint" id="wpcpm-mentors-find-hint">' . $hint . '</p>' ),
), array( true, true, 1 ) );
ck( 'the hint stands after the Find button, under the box and the button', 1 === preg_match( '#<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Find</button><p class="wpcpm-ui-field__hint" id="wpcpm-mentors-find-hint">#', $site ), true );
ck( 'the box holds what was typed, and the form keeps the state shown', array( 1 === preg_match( '# value="PADURE">#', $with_find ), 1 === preg_match( '#name="wpcpm_mentors_show" value="all"#', $with_find ) ), array( true, true ) );
ck( 'the one button is Find, a submit', array( substr_count( $site, '<button' ), substr_count( $site, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Find</button>' ) ), array( 1, 1 ) );

// ------------------------------------------------------------------ the setting off
echo "--- the setting off\n";
$off = draw( array(), 7, false );
$line_p = '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . $line . '</p>';
ck( 'the muted line is drawn once, right after the head and the messages', array( substr_count( $off, $line ), 1 === preg_match( '#</header><div class="frame-messages">MESSAGES</div>' . preg_quote( $line_p, '#' ) . '<form #', $off ) ), array( 1, true ) );
ck( 'with the setting on, no such line', array( '' !== $site, false === strpos( $site, 'Read only until' ), false === strpos( $site, 'Airtable' ) ), array( true, true, true ) );
ck( 'with the setting off, the same drawing otherwise', array( '' !== $off, str_replace( $line_p, '', $off ) ), array( true, $site ) );
ck( 'off, no form but the one that gets, no button but Find', array( false === strpos( $off, 'method="post"' ), substr_count( $off, '<form' ), substr_count( $off, '<button' ), false === strpos( $off, 'admin-post' ) ), array( true, 1, 1, true ) );
ck( 'on, no post form and no button but Find either', array( false === strpos( $site, 'method="post"' ), substr_count( $site, '<button' ) ), array( true, 1 ) );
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
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	$_GET = array();
	$GLOBALS['uid'] = 7;
	ob_start();
	WPCPM_Mentors_View::render( array() );
	WPCPM_Mentors_View::rows( 'all' );
	WPCPM_Mentors_View::counts();
	WPCPM_Mentors_View::rows( 'inactive' );
	ob_end_clean();
}
ck( 'a drawing, two row reads and the counts read the list view once, and no record at a time', array( $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0, $GLOBALS['queries'], $GLOBALS['meta_reads'], $GLOBALS['meta_primed'] ), array( 1, array(), array(), array() ) );
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	WPCPM_Mentors_View::counts();
}
ck( 'forget() makes the next read go to the list view again', $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0, 2 );
$GLOBALS['meta_reads']  = array();
$GLOBALS['meta_primed'] = array();
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	WPCPM_Mentors_View::forget();
	WPCPM_Mentors_View::rows( 'all', 'PADURE' );
	WPCPM_Mentors_View::rows( 'all', 'nobody' );
	WPCPM_Mentors_View::rows( 'active', 'padure-example' );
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
ck( 'a stored row with only its key is drawn under All by its key, "Not recorded" for country and start, neutral tag, 0 students', $odd_rows[ $sk3 ] ?? null, array( $sk3, 'Not recorded', '0', 'Not recorded', 'Inactive' ) );
ck( 'a stored row with only its key counts in All only', array( $odd_counts['all'] ?? null, $odd_counts['active'] ?? null, $odd_counts['inactive'] ?? null, in_array( $sk3, names_of( $odd_active ), true ) ), array( 8, 6, 1, false ) );
ck( 'the idle count: a mentor with exactly one current student (its enrollment\'s mentor padded) is not idle', array( $odd_counts['idle'] ?? null, false !== strpos( $odd_active, '<p class="wpcpm-head__lede">6 active mentors; 4 with no current student.</p>' ) ), array( 4, true ) );
ck( 'exactly one current student is drawn "1", the padded country ID is drawn "Not recorded" and never as the ID, the padded name is trimmed', array( $odd_rows['Padded Person'] ?? null, false === strpos( $odd_all, $country_id ) ), array( array( 'Padded Person', 'Not recorded', '1', 'Not recorded', 'Active' ), true ) );
ck( 'rows() keeps the padded country as stored and counts the padded enrollment', array_values( array_filter( view_rows( 'all' ), static function ( $row ) use ( $sk2 ) { return $sk2 === $row['key']; } ) ), array( array( 'key' => $sk2, 'name' => '  Padded Person  ', 'state' => 'active', 'country' => ' ' . $country_id . ' ', 'since' => 0, 'current' => 1 ) ) );
ck( 'a padded name is found by its words', array_column( view_rows( 'all', 'padded person' ), 'key' ), array( $sk2 ) );
ck( 'a stored address with capitals is found by its lower-case form, and by its upper-case form', array( array_column( view_rows( 'all', 'mixed.case@example' ), 'key' ), array_column( view_rows( 'all', 'MIXED.CASE@EXAMPLE.ORG' ), 'key' ) ), array( array( $sk1 ), array( $sk1 ) ) );
ck( 'a name and a country that hold markup print escaped, never as markup', array(
	false !== strpos( $odd_all, '&lt;b&gt;Bold&lt;/b&gt; Name' ),
	false === strpos( $odd_all, '<b>Bold' ),
	false !== strpos( $odd_all, '&lt;i&gt;Land&lt;/i&gt;' ),
	false === strpos( $odd_all, '<i>Land' ),
), array( true, true, true, true ) );
ck( 'the row link prints through esc_url(): its ampersand is &amp;', array(
	false !== strpos( $odd_all, '<a href="https://example.org/administrator-dashboard/?wpcpm_view=mentors&amp;wpcpm_mentor=' . $sk1 . '">' ),
	false === strpos( $odd_all, 'wpcpm_view=mentors&wpcpm_mentor=' ),
), array( true, true ) );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $stored_base;
WPCPM_Mentors_View::forget();

// A date text must not become a small Unix time, while numeric text keeps its day.
foreach ( array( '2026-10-01' => array( 0, 'Not recorded' ), '1798423200' => array( 1798423200, 'December 28, 2026' ) ) as $since => $expected ) {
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
	ck( 'the stored start ' . $since . ' has the expected numeric value and date cell', array( $since_rows[0]['since'] ?? null, table_rows( $since_html )[0][3] ?? null ), $expected );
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

echo "\n" . ( $fail ? "$fail of $total checks FAILED" : "all $total checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
