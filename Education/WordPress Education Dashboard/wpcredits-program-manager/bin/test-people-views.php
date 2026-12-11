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
 * - **A school's roster rows** hold exactly `WPCPM_Roster_Index::KEYS`, keyed by the enrollment's Students row ID;
 *   the status is `airtable_words()` of the state with the stored track status (item 10); an enrollment made from a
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

function add_action() {}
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
	$GLOBALS['writes'][] = 'delete_option ' . $name;
	unset( $GLOBALS['opts'][ $name ] );
	return true;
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
ck( 'the public methods are 4.8\'s fourteen: A11\'s six and A12a\'s eight', $methods, array( 'account_keys_for', 'build_list', 'directory', 'list_view', 'mentees_for', 'mentor_card_for', 'roster_rows_for', 'rosters', 'sponsorship', 'write_account_keys', 'write_directory', 'write_list', 'write_mentees', 'write_rosters' ) );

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

foreach ( array( 'build_list', 'list_view', 'rosters', 'roster_rows_for', 'mentees_for', 'mentor_card_for', 'account_keys_for', 'directory', 'sponsorship' ) as $name ) {
	ck( $name . '() answers an array', $class->hasMethod( $name ) ? (string) $class->getMethod( $name )->getReturnType() : 'no such method', 'array' );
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
ck( 'write_list() answers a bool', (string) $class->getMethod( 'write_list' )->getReturnType(), 'bool' );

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
// account_keys_for() only, which is for one person, and by no other method, by_email() by none.
$per_person = array();
foreach ( preg_split( '/\n\t(?=(?:public|private) static function )/', $source ) as $chunk ) {
	if ( preg_match( '/^(?:public|private) static function (\w+)/', $chunk, $m ) && preg_match( '/::(by_person|by_email|current_of)\s*\(/', $chunk ) ) {
		$per_person[] = $m[1];
	}
}
ck( 'only account_keys_for() calls a per-person lookup (by_person, current_of), and nothing calls by_email', $per_person, array( 'account_keys_for' ) );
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

ck( 'one row per enrollment with a Students row, keyed by that Students ID: Spam, the report row alone and the removed one have none', array_keys( $rows_a ), array( 'recSTUDENTSROWA01', 'recSTUDENTSROWB01' ) );

foreach ( $rows_a as $key => $row ) {
	ck( 'row ' . $key . ' holds exactly WPCPM_Roster_Index::KEYS, in order', array_keys( $row ), WPCPM_Roster_Index::KEYS );
	ck( 'row ' . $key . '\'s record_id is its key', $row['record_id'], $key );
}

ck( 'the enrolled one says its track, the stored track status (item 10)', $rows_a['recSTUDENTSROWA01']['status'], 'Developer Track' );
ck( 'the graduated one says Graduate', $rows_a['recSTUDENTSROWB01']['status'], 'Graduate' );

ck(
	'Student A\'s row is computed from the record, field for field',
	$rows_a['recSTUDENTSROWA01'],
	array(
		'record_id'      => 'recSTUDENTSROWA01',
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
ck( 'the roster rows go through the index\'s clean() unchanged', WPCPM_Roster_Index::KEYS === array_keys( $rows_a['recSTUDENTSROWB01'] ) && is_bool( $rows_a['recSTUDENTSROWB01']['has_mentor'] ) && is_int( $rows_a['recSTUDENTSROWB01']['user_id'] ), true );
ck( 'Student B\'s mentor is named from Mentor B\'s record', $rows_a['recSTUDENTSROWB01']['mentor_name'], 'Mentor B' );

$rows_b = WPCPM_People_Views::roster_rows_for( $school_b );
ck( 'School B has Student E', array_keys( $rows_b ), array( 'recSTUDENTSROWE01' ) );
ck( 'a paused enrollment says Paused', $rows_b['recSTUDENTSROWE01']['status'], 'Paused' );
ck(
	'fields never written read as \'\', no mentor as false, the report row\'s ID kept (item 36)',
	array_intersect_key( $rows_b['recSTUDENTSROWE01'], array_flip( array( 'end', 'has_mentor', 'field_of_study', 'tutor', 'mentor_name', 'team', 'website', 'hours', 'import_key', 'reports' ) ) ),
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

// The words come from the states: an enrolled enrollment with no stored track status says '' honestly (item 10).
$GLOBALS['pmeta'][ $id_a ][ WPCPM_Enrollments::META_STATUS ] = array( '' );
posts_changed();
ck( 'an enrolled one with no stored track status says \'\', inventing no track', WPCPM_People_Views::roster_rows_for( $school_a )['recSTUDENTSROWA01']['status'], '' );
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
ck( 'the row with no school is apart, keyed by its Students ID', array_keys( $rosters['unlinked'] ), array( 'recSTUDENTSROWE00' ) );
ck( 'it says Dropped out, under the author ID it carries', array( $rosters['unlinked']['recSTUDENTSROWE00']['status'], $rosters['unlinked']['recSTUDENTSROWE00']['user_id'], $rosters['unlinked']['recSTUDENTSROWE00']['institution'] ), array( 'Dropped out', 999, '' ) );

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

ck( 'an enrollment stored as "Developer Track" and since moved to paused says Paused', WPCPM_People_Views::roster_rows_for( $school_b )['recSTUDENTSROWE01']['status'], 'Paused' );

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
	WPCPM_People_Views::roster_rows_for( $school_a )[ $agree_s ],
	array(
		'record_id'      => $agree_s,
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
ck( 'with the tutor cell filled the roster row says the name', WPCPM_People_Views::roster_rows_for( $school_a )[ $agree_s ]['tutor'], 'Tutor G' );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail > 0 ? 1 : 0 );
