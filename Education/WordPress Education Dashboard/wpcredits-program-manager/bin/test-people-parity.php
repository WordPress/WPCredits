<?php
/**
 * WPCPM_People_Parity: the report of differences after each fill, and the body of wp wpcredits people_parity
 * (task A19, plan 4.11 and section 11, items 61, 63, 68 to 76, 85, 87 to 90, 98, 101, 108, 112 and 113).
 *
 * What each block pins, and why:
 *
 * - **An agreeing site.** Three students (E and F with a Students row on School B's roster, G from a report row
 *   alone), two mentors (E and F), one school: the copies written in the two syncs' shapes, a record that agrees.
 *   No `answers_differ` row, no answer, and `answers_compared` is the six subjects compared. Student F's enrollment
 *   holds a site key while the copies name it by its Students Reports ID: the lists still agree, since a copy's key
 *   is paired through `WPCPM_Enrollments::find_by_key()`'s rule, never by equality (item 68).
 * - **One difference at a time**, each put back after: a start date in the record (Student G alone: one row naming
 *   start; Student E: the student and the school), a mentor's list with one key more (and none for a list that
 *   differs in `link` or `accessibility` alone), a tutor on the roster (`tutor_differs` once), a name and a username
 *   on the roster (counted, not blocking, item 69), the roster's status (by its state, and not at all for a pair the
 *   plan lists as `status_disagree`), `has_mentor` (a case of its own, not blocking), an inactive mentor's list
 *   (both empty is compared and agrees; a stale copy differs), the counts as whole numbers.
 * - **What is not compared, and counted:** an account whose followed status is on neither of the sync's lists
 *   (`not_read_today`), an account with a program row and no enrollment (`no_enrollment`, listed, not blocking).
 * - **The plan's problems** are carried with their `blocks`; `blocking()` and `good_to_know()` split them.
 * - **A fill that failed, was not complete, covered one group, or never ran** still gets a report that says so,
 *   and never one whose comparison looks whole when it is not.
 * - **Private and small:** one option, autoload off; `read()` is `array()` before the first; `lines( $report, true )`
 *   holds no name, no address and no record ID (the suite's markers searched for); nothing else is written.
 * - **The command** prints the lines, `--counts` the counts only, and one sentence when no report is stored.
 * - **Its queries**, counted on the stand-ins, and the dashboard's one line.
 *
 * Run from the plugin root:  php bin/test-people-parity.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

// ---- The stand-in site, as bin/test-people-reader.php keeps it --------------------------------------------

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$GLOBALS['umeta']    = array();
$GLOBALS['users']    = array();
$GLOBALS['queries']  = array();
$GLOBALS['oreads']   = array();
$GLOBALS['writes']   = array();
$GLOBALS['mails']    = array();
$GLOBALS['cli']      = array();

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_User {
	public $ID           = 0;
	public $display_name = '';
	public $user_email   = '';
	public $user_login   = '';
	public $roles        = array();
	public function __construct( $id = 0, $name = '', $email = '', array $roles = array() ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( str_replace( ' ', '', $name ) );
		$this->roles        = $roles;
	}
	public function exists() { return $this->ID > 0; }
}

/** Thrown by the stand-in `WP_CLI::error()`, as WP-CLI stops the command. */
class Parity_CLI_Stop extends Exception {}

class WP_CLI {
	public static function log( $text ) { $GLOBALS['cli'][] = array( 'log', (string) $text ); }
	public static function success( $text ) { $GLOBALS['cli'][] = array( 'success', (string) $text ); }
	public static function warning( $text ) { $GLOBALS['cli'][] = array( 'warning', (string) $text ); }
	public static function error( $text ) {
		$GLOBALS['cli'][] = array( 'error', (string) $text );
		throw new Parity_CLI_Stop( (string) $text );
	}

	public static function get_config( $key = null ) {
		return false;
	}
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function apply_filters( $tag, $value ) { return $value; }
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function do_action() {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function is_email( $s ) { return false !== strpos( (string) $s, '@' ); }
function get_option( $key, $fallback = false ) {
	$GLOBALS['oreads'][] = $key;
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback;
}
// As core's: false for a value already held as well as for a refused write; the autoload argument is kept.
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['writes'][] = array( 'update_option', $key );
	if ( ! empty( $GLOBALS['option_refused'] ) ) {
		return false;
	}
	$GLOBALS['autoload'][ $key ] = $autoload;
	if ( array_key_exists( $key, $GLOBALS['opts'] ) && serialize( $GLOBALS['opts'][ $key ] ) === serialize( $value ) ) {
		return false;
	}
	$GLOBALS['opts'][ $key ] = $value;
	return true;
}
function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) { $GLOBALS['writes'][] = array( 'add_option', $key ); return false; }
function delete_option( $key ) { $GLOBALS['writes'][] = array( 'delete_option', $key ); return false; }
function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function update_user_meta( $id, $key, $value ) { $GLOBALS['writes'][] = array( 'update_user_meta', $key ); return false; }
function delete_user_meta( $id, $key, $value = '' ) { $GLOBALS['writes'][] = array( 'delete_user_meta', $key ); return false; }
function add_user_meta( $id, $key, $value, $unique = false ) { $GLOBALS['writes'][] = array( 'add_user_meta', $key ); return false; }
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && $user->user_email === $value ) || ( 'login' === $field && $user->user_login === $value ) ) {
			return $user;
		}
	}
	return false;
}
function get_userdata( $id ) { return get_user_by( 'id', $id ); }
function wp_get_current_user() { return isset( $GLOBALS['current'] ) ? $GLOBALS['current'] : new WP_User( 0 ); }
function get_current_user_id() { return wp_get_current_user()->ID; }
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) { $GLOBALS['mails'][] = array( $to, $subject ); return true; }
function wp_insert_post( $postarr, $wp_error = false ) { $GLOBALS['writes'][] = array( 'wp_insert_post', '' ); return 0; }
function wp_update_post( $postarr, $wp_error = false ) { $GLOBALS['writes'][] = array( 'wp_update_post', '' ); return 0; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['writes'][] = array( 'update_post_meta', $key ); return false; }
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['writes'][] = array( 'add_post_meta', $key ); return false; }
function delete_post_meta( $id, $key, $value = '' ) { $GLOBALS['writes'][] = array( 'delete_post_meta', $key ); return false; }

/**
 * The users query, for the arguments the copies send: a meta key with a value, a meta key that exists, a role;
 * `number`, `fields` (`ID` answers `stdClass` rows, as this program's site has), the display name order.
 */
function get_users( $args = array() ) {
	$GLOBALS['queries'][] = $args;
	$found                = array();

	foreach ( $GLOBALS['users'] as $user ) {
		$meta = isset( $GLOBALS['umeta'][ $user->ID ] ) ? $GLOBALS['umeta'][ $user->ID ] : array();

		if ( isset( $args['role'] ) && ! in_array( $args['role'], $user->roles, true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && ( ! array_key_exists( $args['meta_key'], $meta ) || (string) $meta[ $args['meta_key'] ] !== (string) $args['meta_value'] ) ) {
			continue;
		}
		if ( isset( $args['meta_query'][0]['key'] ) && ! array_key_exists( $args['meta_query'][0]['key'], $meta ) ) {
			continue;
		}

		$found[] = $user;
	}

	if ( isset( $args['orderby'] ) && 'display_name' === $args['orderby'] ) {
		usort( $found, static function ( $a, $b ) { return strcmp( $a->display_name, $b->display_name ); } );
	}
	if ( isset( $args['number'] ) && $args['number'] > 0 ) {
		$found = array_slice( $found, 0, (int) $args['number'] );
	}
	if ( isset( $args['fields'] ) && 'ID' === $args['fields'] ) {
		$found = array_map( static function ( $user ) { return (object) array( 'ID' => (string) $user->ID ); }, $found );
	}

	return $found;
}

// The posts and their meta: `$GLOBALS['posts']` (objects keyed by ID) and `$GLOBALS['pmeta']` (`[ $id ][ $key ] =
// list of rows`). Every scalar comes back from post meta as a string (item 18); the query drops a status nobody
// registered (item 32) and compares a meta value without regard to letter case, as the database does; the posts
// group's last-changed value moves on every edit of the tables (item 88).
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['pqueries']      = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['last_changed']  = 1;

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_author = '0';
}

function wp_cache_get_last_changed( $group ) { return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1'; }
function posts_changed() { ++$GLOBALS['last_changed']; }
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) { $GLOBALS['primed'][] = array( $type, count( (array) $ids ) ); }
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}
// The profile reader's cache: a read is recorded, since core deletes an expired transient on read (point 9b).
function get_transient( $name ) { $GLOBALS['transient_calls'][] = array( 'get_transient', $name ); return false; }
function delete_transient( $name ) { $GLOBALS['transient_calls'][] = array( 'delete_transient', $name ); return false; }
function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	$rows = array_map(
		static function ( $value ) {
			return is_array( $value ) ? $value : ( null === $value ? '' : (string) $value );
		},
		$rows
	);
	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}
	return $rows;
}
function get_posts( $args = array() ) {
	$GLOBALS['pqueries'][] = $args;
	$known                 = array_merge( array( 'publish', 'draft', 'pending', 'private', 'trash' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out                   = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( ! in_array( $post->post_status, array_intersect( (array) ( isset( $args['post_status'] ) ? $args['post_status'] : 'publish' ), $known ), true ) ) {
			continue;
		}
		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) ) {
			$match = false;
			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) ) ) {
					$match = true;
				}
			}
			if ( ! $match ) {
				continue;
			}
		}
		$out[] = $post;
	}

	usort( $out, static function ( $a, $b ) { return $a->ID - $b->ID; } );

	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		$out = array_map( static function ( $post ) { return $post->ID; }, $out );
	}

	return $out;
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-files.php';

WPCPM_Enrollments::register_post_status();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		echo 'ok   ' . $label . "\n";
		return;
	}
	++$fails;
	echo 'FAIL ' . $label . "\n";
	echo '       expected: ' . var_export( $want, true ) . "\n";
	echo '       actual:   ' . var_export( $got, true ) . "\n";
}

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

// ---- The site: School B, Students E, F and G, Mentors E and F. No real person's or school's name. ----------

const SCHOOL_B = 'recSCHOOLB0000001';
const T_FILL   = 1764590400; // Monday 1 December 2025, 12:00 UTC.

/** A post and its meta, straight into the stand-in's tables. */
function rec_post( $type, $status, $title, $author, array $meta, array $rows = array() ) {
	$GLOBALS['next_id'] = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 100;

	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id'];
	$post->post_type   = $type;
	$post->post_status = $status;
	$post->post_title  = $title;
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;

	foreach ( $meta as $key => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ $key ] = in_array( $key, $rows, true ) ? array_values( $value ) : array( $value );
	}

	posts_changed();

	return $post->ID;
}

/** An enrollment as the fill leaves it, read back through the real classes. */
function rec_enrollment( $author, array $fields, array $airtable = array(), $status = 'private' ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Enrollments::FIELDS[ $field ] ] = $value;
	}

	$meta[ WPCPM_Enrollments::META_AIRTABLE ] = array();

	foreach ( $airtable as $table => $record ) {
		$meta[ WPCPM_Enrollments::META_AIRTABLE ][] = $table . ':' . $record;
	}

	return rec_post( WPCPM_Enrollments::POST_TYPE, $status, $fields['key'], $author, $meta, array( WPCPM_Enrollments::META_AIRTABLE ) );
}

/** A mentor record as the fill leaves it. */
function rec_mentor( $author, array $fields, $status = 'private' ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] = $value;
	}

	return rec_post( WPCPM_Mentor_Records::POST_TYPE, $status, $fields['key'], $author, $meta );
}

/** Edit one meta value of a post, as a write would, and move the posts group's last-changed value. */
function rec_set( $post_id, $meta_key, $value ) {
	$GLOBALS['pmeta'][ $post_id ][ $meta_key ] = array( $value );
	posts_changed();
}

$program_e = array( 'record_id' => 'recREPORTE0000001', 'name' => 'Student E', 'email' => 'student.e@example.test', 'program' => 'Developer Track', 'is_past' => false, 'start' => '2026-09-01', 'end' => '2027-01-31', 'institution' => 'School B', 'profile' => '', 'username' => 'studente', 'slack' => 'studente-chat', 'team' => 'Polyglots', 'website' => 'https://student-e.example.test', 'hours' => '20', 'link' => '', 'tutor' => 'Tutor A', 'field_of_study' => 'Design', 'accessibility' => '', 'report_files' => array(), 'institution_source' => 'students' );
$program_f = array( 'record_id' => 'recREPORTF0000001', 'name' => 'Student F', 'email' => 'Student.F@example.test', 'program' => 'Designer Track', 'is_past' => false, 'start' => '2026-10-01', 'end' => '', 'institution' => 'School B', 'profile' => '', 'username' => 'studentf', 'slack' => '', 'team' => '', 'website' => '', 'hours' => '', 'link' => '', 'tutor' => '', 'field_of_study' => '', 'accessibility' => '', 'report_files' => array(), 'institution_source' => 'students' );
$program_g = array( 'record_id' => 'recREPORTG0000001', 'name' => 'Student G', 'email' => 'student.g@example.test', 'program' => 'Graduate', 'is_past' => true, 'start' => '2025-09-01', 'end' => '2026-01-31', 'institution' => 'School B', 'profile' => '', 'username' => 'studentg', 'slack' => '', 'team' => '', 'website' => '', 'hours' => '150', 'link' => '', 'tutor' => '', 'field_of_study' => '', 'accessibility' => '', 'report_files' => array(), 'institution_source' => 'reports' );
$card_of   = static function ( $letter, $handle ) {
	return array( 'record_id' => 'recMENTOR' . $letter . '0000001', 'name' => 'Mentor ' . $letter, 'email' => 'mentor.' . strtolower( $letter ) . '@example.test', 'username' => $handle, 'profile' => 'https://profiles.wordpress.org/' . $handle . '/', 'slack' => '', 'jobline' => '', 'location' => '', 'website' => '', 'website_label' => '', 'github' => '', 'teams' => array(), 'avatar' => '' );
};
$card_e    = $card_of( 'E', 'mentor-five' );
$card_f    = $card_of( 'F', 'mentor-six' );
$mentee_of = static function ( array $program ) {
	$row = array_diff_key( $program, array( 'report_files' => 1, 'institution_source' => 1, 'program' => 1, 'is_past' => 1 ) );
	return array_slice( $row, 0, 3, true ) + array( 'status' => $program['program'], 'is_past' => $program['is_past'] ) + array_slice( $row, 3, null, true );
};
$roster_of = static function ( array $program, $students, $user_id, $mentor ) {
	return array( 'record_id' => $students, 'name' => $program['name'], 'email' => $program['email'], 'email_key' => strtolower( $program['email'] ), 'status' => $program['program'], 'institution' => SCHOOL_B, 'start' => $program['start'], 'end' => $program['end'], 'has_mentor' => true, 'username' => $program['username'], 'field_of_study' => $program['field_of_study'], 'tutor' => $program['tutor'], 'mentor_name' => $mentor, 'team' => $program['team'], 'website' => $program['website'], 'hours' => $program['hours'], 'import_key' => '', 'reports' => array( $program['record_id'] ), 'user_id' => $user_id, 'touched' => 0 );
};

/**
 * The agreeing site, fresh: the copies as the syncs write them and the record as the fill leaves it.
 * Answers the post IDs by name.
 */
function fresh_site() {
	global $program_e, $program_f, $program_g, $card_e, $card_f, $mentee_of, $roster_of;

	$GLOBALS['posts']    = array();
	$GLOBALS['pmeta']    = array();
	$GLOBALS['umeta']    = array();
	$GLOBALS['writes']   = array();
	$GLOBALS['mails']    = array();
	$GLOBALS['cli']      = array();
	$GLOBALS['autoload'] = array();
	unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ], $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ], $GLOBALS['opts'][ WPCPM_People_Files::OPT ], $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( $name, WPCPM_Roster_Index::OPT_PREFIX ) ) {
			unset( $GLOBALS['opts'][ $name ] );
		}
	}
	posts_changed();

	$counts_cache = new ReflectionProperty( 'WPCPM_Students_Sync', 'counts' );
	if ( PHP_VERSION_ID < 80100 ) {
		$counts_cache->setAccessible( true );
	}
	$counts_cache->setValue( null, null );

	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
		'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
		'institutions' => array( SCHOOL_B => 'School B' ),
		'teams'        => array(),
	);

	$GLOBALS['users'] = array(
		15 => new WP_User( 15, 'Student E', 'student.e@example.test', array( 'wpcpm_student' ) ),
		16 => new WP_User( 16, 'Student F', 'student.f@example.test', array( 'wpcpm_student' ) ),
		17 => new WP_User( 17, 'Student G', 'student.g@example.test', array( 'wpcpm_student' ) ),
		25 => new WP_User( 25, 'Mentor E', 'mentor.e@example.test', array( 'wpcpm_mentor' ) ),
		26 => new WP_User( 26, 'Mentor F', 'mentor.f@example.test', array( 'wpcpm_mentor' ) ),
	);

	$row_e = $mentee_of( $program_e );
	$row_f = $mentee_of( $program_f );
	$row_g = $mentee_of( $program_g );
	$list_e = array( $row_e, $row_g );
	usort( $list_e, array( 'WPCPM_Mentors_Sync', 'compare_mentees' ) );

	$GLOBALS['umeta'][15] = array( 'wpcpm_student_record_id' => 'recREPORTE0000001', 'wpcpm_student_program' => $program_e, 'wpcpm_student_mentor' => $card_e, 'wpcpm_student_institution' => SCHOOL_B );
	$GLOBALS['umeta'][16] = array( 'wpcpm_student_record_id' => 'recREPORTF0000001', 'wpcpm_student_program' => $program_f, 'wpcpm_student_mentor' => $card_f, 'wpcpm_student_institution' => SCHOOL_B );
	$GLOBALS['umeta'][17] = array( 'wpcpm_student_record_id' => 'recREPORTG0000001', 'wpcpm_student_program' => $program_g, 'wpcpm_student_mentor' => $card_e );
	// Mentor E's list in the order the sync writes it; Mentor F's count stored as the string user meta gives back.
	$GLOBALS['umeta'][25] = array( 'wpcpm_mentor_record_id' => 'recMENTORE0000001', 'wpcpm_mentor_active' => '1', 'wpcpm_mentees' => $list_e, 'wpcpm_mentee_count' => '1', 'wpcpm_mentee_past_count' => '1' );
	$GLOBALS['umeta'][26] = array( 'wpcpm_mentor_record_id' => 'recMENTORF0000001', 'wpcpm_mentor_active' => '1', 'wpcpm_mentees' => array( $row_f ), 'wpcpm_mentee_count' => '1' );
	$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( SCHOOL_B ) ] = array(
		'v'    => WPCPM_Roster_Index::VERSION,
		'read' => 1764000000,
		'rows' => array(
			'recSTUDENTE000001' => $roster_of( $program_e, 'recSTUDENTE000001', 15, 'Mentor E' ),
			'recSTUDENTF000001' => $roster_of( $program_f, 'recSTUDENTF000001', 16, 'Mentor F' ),
		),
	);
	$GLOBALS['opts'][ WPCPM_Roster_Index::OPT_COUNTS ] = array(
		'v'              => WPCPM_Roster_Index::VERSION,
		'read'           => 1764000000,
		'institutions'   => array( SCHOOL_B => array() ),
		'reconciliation' => array(),
	);

	$ids         = array();
	$ids['mr_e'] = rec_mentor( 25, array( 'key' => 'recMENTORE0000001', 'state' => 'active', 'name' => 'Mentor E', 'email' => 'mentor.e@example.test', 'profile' => 'mentor-five', 'since' => '2025-06-01' ) );
	$ids['mr_f'] = rec_mentor( 26, array( 'key' => 'recMENTORF0000001', 'state' => 'active', 'name' => 'Mentor F', 'email' => 'mentor.f@example.test', 'profile' => 'mentor-six', 'since' => '2025-07-01' ) );
	$ids['e_e']  = rec_enrollment(
		15,
		array( 'key' => 'recREPORTE0000001', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => SCHOOL_B, 'mentor' => 'recMENTORE0000001', 'tutor' => array( 'name' => 'Tutor A', 'email' => 'tutor.a@example.test', 'official' => array() ), 'start' => '2026-09-01', 'end' => '2027-01-31', 'hours' => '20', 'answers' => array( 'Slack Name' => 'studente-chat', 'Main Contribution Team' => 'Polyglots', 'Personal Website URL' => 'https://student-e.example.test' ), 'registration' => array( 'Your field of study' => 'Design' ) ),
		array( 'students' => 'recSTUDENTE000001', 'reports' => 'recREPORTE0000001' )
	);
	// Student F's enrollment holds a site key; the copies name it by its Students Reports ID (item 68).
	$ids['e_f']  = rec_enrollment(
		16,
		array( 'key' => 'enrSTUDENTF000001', 'name' => 'Student F', 'email' => 'student.f@example.test', 'username' => 'studentf', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => SCHOOL_B, 'mentor' => 'recMENTORF0000001', 'start' => '2026-10-01' ),
		array( 'students' => 'recSTUDENTF000001', 'reports' => 'recREPORTF0000001' )
	);
	// Student G: a report row alone (no Students row), so no roster row on either side.
	$ids['e_g']  = rec_enrollment(
		17,
		array( 'key' => 'recREPORTG0000001', 'name' => 'Student G', 'email' => 'student.g@example.test', 'username' => 'studentg', 'track' => 'dev', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => SCHOOL_B, 'mentor' => 'recMENTORE0000001', 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '150' ),
		array( 'reports' => 'recREPORTG0000001' )
	);

	return $ids;
}

/** The fill's run row, newest first, as A15b writes `OPT_RUNS`. */
function fill_ran( array $groups, $complete = true, array $short = array(), $error = '', $skipped = false, $finished = T_FILL ) {
	$runs   = isset( $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] ) ? $GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] : array();
	$runs[] = array( 'started' => $finished - 60, 'finished' => $finished, 'groups' => $groups, 'complete' => $complete, 'short' => $short, 'written' => 3, 'unchanged' => 0, 'error' => $error, 'skipped' => $skipped );

	$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] = $runs;
}

/** A plan of the fill, in 4.9's shape, for the groups named. */
function a_plan( array $groups, array $problems = array(), array $counts = array() ) {
	$base = array(
		'students_rows'    => 2,
		'reports_rows'     => 3,
		'feedback_rows'    => 0,
		'mentors_rows'     => 2,
		'persons'          => 3,
		'by_state'         => array( 'enrolled' => 2, 'graduated' => 1 ),
		'mentors_by_state' => array( 'active' => 2 ),
		'codes_held'       => 0,
	);

	return array(
		'read'        => T_FILL - 30,
		'groups'      => $groups,
		'enrollments' => in_array( 'students', $groups, true ) ? array( 'recREPORTE0000001' => array(), 'enrSTUDENTF000001' => array(), 'recREPORTG0000001' => array() ) : array(),
		'mentors'     => in_array( 'mentors', $groups, true ) ? array( 'recMENTORE0000001' => array(), 'recMENTORF0000001' => array() ) : array(),
		'problems'    => $problems,
		'gone'        => array(),
		'counts'      => array_replace( $base, $counts ),
	);
}

/** One problem row of the plan, as `WPCPM_People_Fill::problem()` writes one. */
function a_problem( $case, $blocks, $who, array $records, $note = '' ) {
	return array( 'case' => $case, 'blocks' => $blocks, 'who' => $who, 'records' => $records, 'note' => $note );
}

/** The report's rows of one case. */
function rows_of( array $report, $case ) {
	return array_values(
		array_filter(
			$report['problems'],
			static function ( $row ) use ( $case ) {
				return $row['case'] === $case;
			}
		)
	);
}

/** The answers of one subject, as field => array( copies, record ). */
function answers_of( array $report, $subject ) {
	$out = array();
	foreach ( $report['answers'] as $answer ) {
		if ( $answer['subject'] === $subject ) {
			$out[ $answer['field'] ] = array( $answer['copies'], $answer['record'] );
		}
	}
	return $out;
}

/** The rows only the record shows, over every school, by their answers' field (`row:<enrollment key>`). */
function record_only_rows( array $report ) {
	$out = array();
	foreach ( $report['answers'] as $answer ) {
		if ( 0 === strpos( $answer['field'], 'row:' ) && '' === $answer['copies'] ) {
			$out[] = $answer['field'];
		}
	}
	return $out;
}

/** The subjects that differ on a blocking field: the records of each answers_differ row's first entry. */
function differing( array $report ) {
	return array_map(
		static function ( $row ) {
			return array( $row['who'], $row['blocks'] );
		},
		rows_of( $report, 'answers_differ' )
	);
}

$both = array( 'students', 'mentors' );

/** A report of both groups from an agreeing plan, for a check that reads one subject's answers. */
function probe() {
	return WPCPM_People_Parity::build( a_plan( array( 'students', 'mentors' ) ) );
}

echo "=== Before the first report ===\n";

fresh_site();
ck( 'read() answers array() before the first report', WPCPM_People_Parity::read(), array() );
ck( 'blocking() and good_to_know() of no report are empty', array( WPCPM_People_Parity::blocking(), WPCPM_People_Parity::good_to_know() ), array( array(), array() ) );

echo "\n=== An agreeing record ===\n";

$ids = fresh_site();
fill_ran( $both );
$GLOBALS['pqueries'] = array();
$GLOBALS['queries']  = array();
$GLOBALS['oreads']   = array();
$report              = WPCPM_People_Parity::build( a_plan( $both ) );
$cost                = array( count( $GLOBALS['pqueries'] ), count( $GLOBALS['queries'] ), count( $GLOBALS['oreads'] ) );
ck( 'no answers_differ row and no answer', array( rows_of( $report, 'answers_differ' ), $report['answers'] ), array( array(), array() ) );
ck( 'answers_compared is the six subjects compared: three students, two mentors, one school', $report['counts']['answers_compared'], 6 );
ck( 'answers_differ, and every pair count, is 0', array( $report['counts']['answers_differ'], $report['counts']['school_differs'], $report['counts']['tutor_differs'], $report['counts']['dates_differ'], $report['counts']['name_differs'], $report['counts']['username_differs'], $report['counts']['status_differs'] ), array( 0, 0, 0, 0, 0, 0, 0 ) );
ck( 'the report holds the keys the move card reads, and its own', array_keys( $report ), array( 'built', 'fill', 'compared', 'parts', 'problems', 'answers', 'files', 'counts' ) );
ck( 'fill is the newest run row, with every key the card reads', array( $report['fill']['finished'], $report['fill']['complete'], $report['fill']['short'], $report['fill']['error'], $report['fill']['skipped'], $report['fill']['groups'] ), array( T_FILL, true, array(), '', false, $both ) );
ck( 'both groups were compared', $report['compared'], $both );
ck( 'the plan\'s counts the card reads are carried: persons, by_state, mentors_by_state', array( $report['counts']['persons'], $report['counts']['by_state'], $report['counts']['mentors_by_state'] ), array( 3, array( 'enrolled' => 2, 'graduated' => 1 ), array( 'active' => 2 ) ) );
ck( 'the counts by state, like with like: each compared account\'s followed status, on both sides (item 113)', $report['counts']['compared_by_state'], array( 'copies' => array( 'enrolled' => 2, 'graduated' => 1 ), 'record' => array( 'enrolled' => 2, 'graduated' => 1 ) ) );
ck( 'files is WPCPM_People_Files::progress()', $report['files'], WPCPM_People_Files::progress() );
ck( 'Student F\'s enrollment, keyed enrSTUDENTF000001, is the one find_by_key() gives the copies\' key, so Mentor F\'s list agrees', array( (string) get_post_meta( WPCPM_Enrollments::find_by_key( 'recREPORTF0000001' ), WPCPM_Enrollments::META_KEY, true ), answers_of( $report, 'mentor:26' ) ), array( 'enrSTUDENTF000001', array() ) );
ck( 'an address in another letter case is the same address (Student F)', answers_of( $report, 'student:16' ), array() );
ck( 'build() writes nothing: no option, no meta, no post, no email', array( $GLOBALS['writes'], $GLOBALS['mails'] ), array( array(), array() ) );

echo "\n=== The plan's problems, with their blocks ===\n";

$problems = array(
	a_problem( 'cannot_pair', true, 'student.x@example.test', array( 'recSTUDENTX000001', 'recREPORTX0000001' ), 'These rows of one address cannot be told apart.' ),
	a_problem( 'past_take', false, 'student.y@example.test', array( 'recREPORTY0000001' ), 'Kept as a past take.' ),
	a_problem( 'same_person', false, 'mentor.e@example.test', array( 'recMENTORE0000001' ), 'Two accounts carry this Mentors row\'s record ID.' ),
);
$report   = WPCPM_People_Parity::build( a_plan( $both, $problems ) );
ck( 'the plan\'s problems come first, each as the plan wrote it', array_slice( $report['problems'], 0, 3 ), $problems );
ck( 'blocking() is the one blocking row; good_to_know() the two others', array( WPCPM_People_Parity::blocking( $report ), WPCPM_People_Parity::good_to_know( $report ) ), array( array( $problems[0] ), array( $problems[1], $problems[2] ) ) );
ck( 'the problems are counted by case, split by blocks (item 83)', $report['counts']['by_case'], array( 'cannot_pair' => array( 'blocking' => 1, 'good_to_know' => 0 ), 'past_take' => array( 'blocking' => 0, 'good_to_know' => 1 ), 'same_person' => array( 'blocking' => 0, 'good_to_know' => 1 ) ) );
ck( 'the plan\'s problems are kept apart by group, so a fill of one group keeps the other\'s', array( count( $report['parts']['students']['problems'] ), $report['parts']['mentors']['problems'] ), array( 2, array( $problems[2] ) ) );

echo "\n=== One student's start changed in the record ===\n";

rec_set( $ids['e_g'], WPCPM_Enrollments::META_START, '2025-10-01' );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'answers_differ' );
ck( 'Student G (a report row alone, on no roster): one answers_differ row, blocking, for G\'s address and records', array( count( $row ), $row[0]['blocks'], $row[0]['who'], $row[0]['records'] ), array( 1, true, 'student.g@example.test', array( 'recREPORTG0000001' ) ) );
ck( 'its sentence names the start date and says what to do, in Airtable, with no name and no address', array( $row[0]['note'], false !== strpos( $row[0]['note'], 'Student G' ) || false !== strpos( $row[0]['note'], '@' ) ), array( 'What this student sees today and what the record holds differ on the start date. Correct the row in Airtable; the next fill compares again.', false ) );
ck( 'the answers keep the copies\' and the record\'s values', answers_of( $report, 'student:17' ), array( 'start' => array( '2025-09-01', '2025-10-01' ) ) );
ck( 'answers_differ counts the one subject; the school is not flagged for G', array( $report['counts']['answers_differ'], answers_of( $report, 'institution:' . SCHOOL_B ) ), array( 1, array() ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_START, '2025-09-01' );

rec_set( $ids['e_e'], WPCPM_Enrollments::META_START, '2026-09-15' );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'Student E (on the roster): the student and the school differ, each one row', array( answers_of( $report, 'student:15' ), answers_of( $report, 'institution:' . SCHOOL_B ), count( rows_of( $report, 'answers_differ' ) ), $report['counts']['dates_differ'] ), array( array( 'start' => array( '2026-09-01', '2026-09-15' ) ), array( 'start:recSTUDENTE000001' => array( '2026-09-01', '2026-09-15' ) ), 2, 1 ) );
$school = rows_of( $report, 'answers_differ' )[1];
ck( 'the school\'s row: no address, the school\'s and both rows\' IDs, the dates named (round 1, point 6)', array( $school['who'], $school['records'], $school['note'] ), array( '', array( SCHOOL_B, 'recSTUDENTE000001', 'recREPORTE0000001' ), 'The school sees the Students row\'s dates today, and the record holds others. Make the Students row and the Students Reports row agree in Airtable.' ) );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_START, '2026-09-01' );

echo "\n=== Each field of the program row and the mentor card ===\n";

$program_fields = array(
	'name'        => array( WPCPM_Enrollments::META_NAME, 'Student G Other', 'Student G' ),
	'email'       => array( WPCPM_Enrollments::META_EMAIL, 'student.g2@example.test', 'student.g@example.test' ),
	'end'         => array( WPCPM_Enrollments::META_END, '2026-02-28', '2026-01-31' ),
	'hours'       => array( WPCPM_Enrollments::META_HOURS, '149', '150' ),
	'institution' => array( WPCPM_Enrollments::META_INSTITUTION, 'recSCHOOLC0000001', SCHOOL_B ),
);
$seen = array();
foreach ( $program_fields as $field => $change ) {
	rec_set( $ids['e_g'], $change[0], $change[1] );
	$seen[ $field ] = array_keys( answers_of( probe(), 'student:17' ) );
	rec_set( $ids['e_g'], $change[0], $change[2] );
}
ck( 'name, address, end, hours and school: each differs alone', $seen, array( 'name' => array( 'name' ), 'email' => array( 'email' ), 'end' => array( 'end' ), 'hours' => array( 'hours' ), 'institution' => array( 'institution' ) ) );

rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATUS, 'Dropped out' );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATE, 'dropped_out' );
ck( 'the status, by its state', answers_of( probe(), 'student:17' ), array( 'status' => array( 'graduated', 'dropped_out' ) ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATUS, 'Graduate' );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATE, 'graduated' );

rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATUS, 'Designer Track' );
ck( 'the track: one state (enrolled), another track\'s status', answers_of( probe(), 'student:15' ), array( 'track' => array( 'Developer Track', 'Designer Track' ) ) );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATUS, 'Developer Track' );

rec_set( $ids['e_g'], WPCPM_Enrollments::META_MENTOR, 'recMENTORF0000001' );
$probe = probe();
ck( 'the mentor through the card: its record ID, name, address and username', answers_of( $probe, 'student:17' ), array( 'mentor.record_id' => array( 'recMENTORE0000001', 'recMENTORF0000001' ), 'mentor.name' => array( 'Mentor E', 'Mentor F' ), 'mentor.email' => array( 'mentor.e@example.test', 'mentor.f@example.test' ), 'mentor.username' => array( 'mentor-five', 'mentor-six' ) ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_MENTOR, 'recMENTORE0000001' );

$GLOBALS['umeta'][17]['wpcpm_student_mentor']['slack']  = 'mentor-five-chat';
$GLOBALS['umeta'][17]['wpcpm_student_mentor']['avatar'] = 'https://example.test/avatar.png';
$GLOBALS['umeta'][17]['wpcpm_student_mentor']['email']  = ' Mentor.E@example.test ';
$GLOBALS['umeta'][17]['wpcpm_student_program']['link']          = 'https://example.test/form';
$GLOBALS['umeta'][17]['wpcpm_student_program']['accessibility'] = 'Captions';
$GLOBALS['umeta'][17]['wpcpm_student_program']['profile']       = 'https://profiles.wordpress.org/student-seven/';
$GLOBALS['umeta'][17]['wpcpm_student_program']['report_files']  = array( 'Screenshot' => 2 );
$GLOBALS['umeta'][17]['wpcpm_student_program']['institution_source'] = 'students';
$GLOBALS['umeta'][17]['wpcpm_student_program']['team']         = 'Another team';
ck( 'never compared: profile, link, accessibility, report_files, institution_source, the card\'s profile facts, a field outside the list; an address in other case and spaces', answers_of( probe(), 'student:17' ), array() );
$ids = fresh_site();
fill_ran( $both );

echo "\n=== A mentor's list ===\n";

// One key more on Mentor E's list in the record: an enrollment held by its address, from a report row alone.
$extra = rec_enrollment( 0, array( 'key' => 'recREPORTH0000001', 'name' => 'Student H', 'email' => 'student.h@example.test', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'mentor' => 'recMENTORE0000001', 'start' => '2026-11-01' ), array( 'reports' => 'recREPORTH0000001' ) );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'answers_differ' );
ck( 'one row, for Mentor E alone, blocking, with the mentor\'s address and key', array( count( $row ), $row[0]['who'], $row[0]['records'], $row[0]['blocks'] ), array( 1, 'mentor.e@example.test', array( 'recMENTORE0000001' ), true ) );
ck( 'the list differs by one student, its own field (round 2): the count that differs with it only restates the list, counted with it', array( answers_of( $report, 'mentor:25' ), $report['counts']['mentee_counts_with_list'] ), array( array( 'mentees:recREPORTH0000001' => array( '', 'current' ) ), 1 ) );
ck( 'its sentence names the list', $row[0]['note'], 'What this mentor sees today and what the record holds differ on the list of students. Correct the row in Airtable; the next fill compares again.' );
$GLOBALS['posts'][ $extra ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();

foreach ( $GLOBALS['umeta'][25]['wpcpm_mentees'] as $i => $mentee ) {
	$GLOBALS['umeta'][25]['wpcpm_mentees'][ $i ]['link']          = 'https://example.test/personal-form';
	$GLOBALS['umeta'][25]['wpcpm_mentees'][ $i ]['accessibility'] = 'Captions';
	$GLOBALS['umeta'][25]['wpcpm_mentees'][ $i ]['name']          = 'Another name';
}
$GLOBALS['umeta'][25]['wpcpm_mentees'] = array_reverse( $GLOBALS['umeta'][25]['wpcpm_mentees'] );
ck( 'a list that differs only in link, accessibility, another field or its order gives none', answers_of( probe(), 'mentor:25' ), array() );

$GLOBALS['umeta'][25]['wpcpm_mentees'][0]['is_past'] = ! $GLOBALS['umeta'][25]['wpcpm_mentees'][0]['is_past'];
ck( 'a past flag that differs is a difference of the list, for that student alone', array_map( static function ( $f ) { return 0 === strpos( $f, 'mentees:rec' ); }, array_keys( answers_of( probe(), 'mentor:25' ) ) ), array( true ) );
$GLOBALS['umeta'][25]['wpcpm_mentees'][0]['is_past'] = ! $GLOBALS['umeta'][25]['wpcpm_mentees'][0]['is_past'];

unset( $GLOBALS['umeta'][26]['wpcpm_mentee_count'] );
ck( 'an absent count is 0, against the record\'s 1', answers_of( probe(), 'mentor:26' ), array( 'mentee_count' => array( 0, 1 ) ) );
$GLOBALS['umeta'][26]['wpcpm_mentee_count'] = '1';
$GLOBALS['umeta'][26]['wpcpm_mentee_past_count'] = '0';
ck( 'a count stored as a string equals the record\'s number; a past count of 0 equals an absent one', answers_of( probe(), 'mentor:26' ), array() );

echo "\n=== An inactive mentor holds no list on either side (item 85) ===\n";

rec_set( $ids['mr_f'], WPCPM_Mentor_Records::META_STATE, 'inactive' );
$GLOBALS['umeta'][26]['wpcpm_mentor_active'] = '0';
unset( $GLOBALS['umeta'][26]['wpcpm_mentees'] );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'both lists empty: compared, and they agree; the stale counts are not compared and are counted', array( answers_of( $report, 'mentor:26' ), $report['counts']['answers_compared'], $report['counts']['mentor_counts_not_read_today'] ), array( array(), 6, 1 ) );
$GLOBALS['umeta'][26]['wpcpm_mentees'] = array( $mentee_of( $program_f ) );
ck( 'a list the copies still hold for an inactive mentor is a difference: the record holds none', answers_of( probe(), 'mentor:26' ), array( 'mentees:enrSTUDENTF000001' => array( 'current', '' ) ) );
rec_set( $ids['mr_f'], WPCPM_Mentor_Records::META_STATE, 'active' );
ck( 'and the state is a difference of its own: the copies inactive, the record active', array_keys( answers_of( probe(), 'mentor:26' ) ), array( 'state' ) );
$GLOBALS['umeta'][26]['wpcpm_mentor_active'] = '1';

echo "\n=== Mentors paired by key (item 68) ===\n";

$GLOBALS['umeta'][26]['wpcpm_mentor_record_id'] = 'recMENTORZ0000001';
$probe = probe();
ck( 'a key only the copies hold, and the record\'s key on the same account: the account differs on its key', answers_of( $probe, 'mentor:26' ), array( 'key' => array( 'recMENTORZ0000001', 'recMENTORF0000001' ) ) );
$GLOBALS['umeta'][26]['wpcpm_mentor_record_id'] = 'recMENTORF0000001';
rec_set( $ids['mr_f'], WPCPM_Mentor_Records::META_EMAIL, 'mentor.f.other@example.test' );
ck( 'the address of a paired mentor', answers_of( probe(), 'mentor:26' ), array( 'email' => array( 'mentor.f@example.test', 'mentor.f.other@example.test' ) ) );
rec_set( $ids['mr_f'], WPCPM_Mentor_Records::META_EMAIL, 'mentor.f@example.test' );
$held = rec_mentor( 0, array( 'key' => 'recMENTORH0000001', 'state' => 'active', 'name' => 'Mentor H', 'email' => 'mentor.h@example.test' ) );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a mentor record held by its address, with no account, is not compared and is counted', array( rows_of( $report, 'answers_differ' ), $report['counts']['mentors_no_account'] ), array( array(), 1 ) );
$GLOBALS['posts'][ $held ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();

echo "\n=== A school's roster ===\n";

$roster = WPCPM_Roster_Index::option_name( SCHOOL_B );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['tutor'] = 'Tutor B';
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a pair whose tutor differs counts tutor_differs once, one row for the school, blocking', array( $report['counts']['tutor_differs'], answers_of( $report, 'institution:' . SCHOOL_B ), count( rows_of( $report, 'answers_differ' ) ) ), array( 1, array( 'tutor:recSTUDENTE000001' => array( 'Tutor B', 'Tutor A' ) ), 1 ) );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['tutor'] = 'Tutor A';

$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['name']     = 'Student E Other';
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTF000001']['username'] = 'studentf-other';
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a name and a username that differ on the roster are counted, not blocking (item 69)', array( $report['counts']['name_differs'], $report['counts']['username_differs'], rows_of( $report, 'answers_differ' ), count( answers_of( $report, 'institution:' . SCHOOL_B ) ) ), array( 1, 1, array(), 2 ) );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['name']     = 'Student E';
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTF000001']['username'] = 'studentf';

$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Paused';
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'the status by its state: counted, not blocking', array( $report['counts']['status_differs'], rows_of( $report, 'answers_differ' ), answers_of( $report, 'institution:' . SCHOOL_B ) ), array( 1, array(), array( 'status:recSTUDENTE000001' => array( 'paused', 'enrolled' ) ) ) );
$report = WPCPM_People_Parity::build( a_plan( $both, array( a_problem( 'status_disagree', false, 'student.e@example.test', array( 'recSTUDENTE000001', 'recREPORTE0000001' ) ) ) ) );
ck( 'and not compared at all for a pair the plan lists as status_disagree', array( $report['counts']['status_differs'], answers_of( $report, 'institution:' . SCHOOL_B ) ), array( 0, array() ) );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Interested';
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATUS, '' );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATE, 'registered' );
ck( 'two words of one state are one state: Interested and an empty status', answers_of( probe(), 'institution:' . SCHOOL_B ), array() );
$ids = fresh_site();
fill_ran( $both );

$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['has_mentor'] = false;
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'mentor_link_disagrees' );
ck( 'has_mentor differing is a case of its own, not blocking, with the row\'s address and IDs, and no answers_differ row', array( count( $row ), $row[0]['blocks'], $row[0]['who'], $row[0]['records'], rows_of( $report, 'answers_differ' ), $report['counts']['mentor_link_differs'] ), array( 1, false, 'student.e@example.test', array( 'recSTUDENTE000001', 'recREPORTE0000001' ), array(), 1 ) );
ck( 'its sentence', $row[0]['note'], 'The Students row\'s Mentor link and the Students Reports row disagree on whether a mentor is assigned. The record follows the Students Reports row; make the two rows agree in Airtable.' );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['has_mentor'] = true;

$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['email_key'] = 'other@example.test';
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['email']     = 'SOMETHING ELSE';
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['reports']   = array( 'recREPORTZ0000001', 'recREPORTE0000001' );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['mentor_name'] = 'Mentor Z';
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['team']    = 'Another team';
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'email_key and never email; reports by the first row; mentor_name: each counted, not blocking', array( array_keys( answers_of( $report, 'institution:' . SCHOOL_B ) ), $report['counts']['email_differs'], $report['counts']['reports_differs'], $report['counts']['mentor_name_differs'], rows_of( $report, 'answers_differ' ) ), array( array( 'email_key:recSTUDENTE000001', 'mentor_name:recSTUDENTE000001', 'reports:recSTUDENTE000001' ), 1, 1, 1, array() ) );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_MENTOR, 'recMENTORQ0000001' );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['email_key'] = 'student.e@example.test';
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['reports']   = array( 'recREPORTE0000001' );
ck( 'mentor_name only when the mentor has a live record', array_keys( answers_of( probe(), 'institution:' . SCHOOL_B ) ), array() );
$ids = fresh_site();
fill_ran( $both );

$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTS000001'] = array_replace( $GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001'], array( 'record_id' => 'recSTUDENTS000001', 'status' => 'SPAM', 'name' => 'Student S' ) );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTD000001'] = array_replace( $GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001'], array( 'record_id' => 'recSTUDENTD000001', 'status' => ' Duplicated ', 'name' => 'Student D' ) );
ck( 'today\'s side is filtered through NEVER_SHOWN: a Spam and a Duplicated row are on neither side', answers_of( probe(), 'institution:' . SCHOOL_B ), array() );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTW000001'] = array_replace( $GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001'], array( 'record_id' => 'recSTUDENTW000001', 'name' => 'Student W' ) );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a row on one side only blocks', array( answers_of( $report, 'institution:' . SCHOOL_B ), $report['counts']['rows_copies_only'], rows_of( $report, 'answers_differ' )[0]['records'] ), array( array( 'row:recSTUDENTW000001' => array( 'recSTUDENTW000001', '' ) ), 1, array( SCHOOL_B, 'recSTUDENTW000001', 'recREPORTE0000001' ) ) );
unset( $GLOBALS['opts'][ $roster ]['rows']['recSTUDENTW000001'] );

rec_set( $ids['e_e'], WPCPM_Enrollments::META_INSTITUTION, 'recSCHOOLC0000001' );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recSCHOOLC0000001'] = 'School C';
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a pair whose school differs is paired across the schools, counted school_differs once, under today\'s school', array( $report['counts']['school_differs'], answers_of( $report, 'institution:' . SCHOOL_B ), answers_of( $report, 'institution:recSCHOOLC0000001' ), answers_of( $report, 'student:15' ) ), array( 1, array( 'institution:recSTUDENTE000001' => array( SCHOOL_B, 'recSCHOOLC0000001' ) ), array(), array( 'institution' => array( 'School B', 'School C' ) ) ) );
ck( 'and the other school is compared too', $report['counts']['answers_compared'], 7 );
$ids = fresh_site();
fill_ran( $both );

echo "\n=== Two programs of one Students row ===\n";

// Student E took a program before the current one, made in the base by switching the same Students row: both
// enrollments carry recSTUDENTE000001, and the base's row shows the current one, at School B and enrolled.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recSCHOOLC0000001'] = 'School C';
$ids['e_e2'] = rec_enrollment(
	15,
	array( 'key' => 'recREPORTE0000002', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => 'recSCHOOLC0000001', 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '40' ),
	array( 'students' => 'recSTUDENTE000001', 'reports' => 'recREPORTE0000002' )
);
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'second_enrollment' );
ck( 'at two schools: the base\'s row is paired with the enrollment on its school and in its state, and they agree', array( answers_of( $report, 'institution:' . SCHOOL_B ), $report['counts']['school_differs'], $report['counts']['status_differs'], $report['counts']['dates_differ'] ), array( array(), 0, 0, 0 ) );
ck( 'the other enrollment\'s row is a row only the record shows, on its own school, named by its enrollment\'s key', array( answers_of( $report, 'institution:recSCHOOLC0000001' ), $report['counts']['rows_record_only'], $report['counts']['rows_copies_only'] ), array( array( 'row:recREPORTE0000002' => array( '', 'recREPORTE0000002' ) ), 1, 0 ) );
ck( 'it is good to know, not blocking: one second_enrollment row for that school, byte for byte, with the school, the Students row and the enrollment\'s Students Reports row, and the sentence that nothing needs correcting',
	$row,
	array( array( 'case' => 'second_enrollment', 'blocks' => false, 'who' => '', 'records' => array( 'recSCHOOLC0000001', 'recSTUDENTE000001', 'recREPORTE0000002' ), 'note' => 'This Students row has a second enrollment at this school on the site, so the roster shows one more row than Airtable. Nothing needs correcting.' ) ) );
ck( 'nothing blocks, so the guard is not held by it: no answers_differ row, no blocking row, and the counts-only lines say so under the case\'s own name',
	array( rows_of( $report, 'answers_differ' ), WPCPM_People_Parity::blocking( $report ), in_array( 'Blocking rows: 0.', WPCPM_People_Parity::lines( $report, true ), true ), in_array( 'by_case second_enrollment: 0 blocking, 1 good to know', WPCPM_People_Parity::lines( $report, true ), true ) ),
	array( array(), array(), true, true ) );

// The base's row names a school but a state neither enrollment is in: paired with the enrollment on its school.
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Paused';
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a base row whose state neither enrollment is in is paired by its school: the status differs, and the other is a row only the record shows', array( answers_of( $report, 'institution:' . SCHOOL_B ), answers_of( $report, 'institution:recSCHOOLC0000001' ) ), array( array( 'status:recSTUDENTE000001' => array( 'paused', 'enrolled' ) ), array( 'row:recREPORTE0000002' => array( '', 'recREPORTE0000002' ) ) ) );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Developer Track';

// Both programs at one school, a cohort apart: the school is the same, so the state decides.
rec_set( $ids['e_e2'], WPCPM_Enrollments::META_INSTITUTION, SCHOOL_B );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'at one school: the base\'s row is paired with the enrollment in its state; the other is a row only the record shows', array( answers_of( $report, 'institution:' . SCHOOL_B ), $report['counts']['rows_record_only'], $report['counts']['status_differs'], $report['counts']['dates_differ'] ), array( array( 'row:recREPORTE0000002' => array( '', 'recREPORTE0000002' ) ), 1, 0, 0 ) );

// The base's row on a school neither enrollment is on and in a state neither is in: the current enrollment is
// paired, though the closed one started later and was made later, so neither the start nor the post would take it.
rec_set( $ids['e_e'], WPCPM_Enrollments::META_INSTITUTION, 'recSCHOOLC0000001' );
rec_set( $ids['e_e2'], WPCPM_Enrollments::META_INSTITUTION, 'recSCHOOLC0000001' );
rec_set( $ids['e_e2'], WPCPM_Enrollments::META_START, '2026-10-01' );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Paused';
ck( 'a base row whose school and state both miss: the current enrollment is paired, and the closed one is the second enrollment', record_only_rows( WPCPM_People_Parity::build( a_plan( $both ) ) ), array( 'row:recREPORTE0000002' ) );

// Both closed: the later start is paired, though it was made first.
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATUS, 'Graduate' );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATE, 'graduated' );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_CURRENT, '' );
rec_set( $ids['e_e2'], WPCPM_Enrollments::META_START, '2025-09-01' );
ck( 'two closed enrollments, the base row\'s school and state both missing: the later start is paired, though it is the older post', record_only_rows( WPCPM_People_Parity::build( a_plan( $both ) ) ), array( 'row:recREPORTE0000002' ) );

// Alike in all but their post: the newer post is paired.
rec_set( $ids['e_e2'], WPCPM_Enrollments::META_START, '2026-09-01' );
ck( 'two closed enrollments with one start: the newer post is paired', record_only_rows( WPCPM_People_Parity::build( a_plan( $both ) ) ), array( 'row:recREPORTE0000001' ) );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Developer Track';
$ids = fresh_site();
fill_ran( $both );

// The base's row shows the closed program: Graduate, at School B. The current enrollment is at School C, so the
// current one first would take it; the school and the state pair the closed one.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recSCHOOLC0000001'] = 'School C';
rec_set( $ids['e_e'], WPCPM_Enrollments::META_INSTITUTION, 'recSCHOOLC0000001' );
$ids['e_e2'] = rec_enrollment(
	15,
	array( 'key' => 'recREPORTE0000002', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => SCHOOL_B, 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '40' ),
	array( 'students' => 'recSTUDENTE000001', 'reports' => 'recREPORTE0000002' )
);
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001'] = array_replace( $GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001'], array( 'status' => 'Graduate', 'start' => '2025-09-01', 'end' => '2026-01-31' ) );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'the base row shows the closed program at School B and the current enrollment is at School C: the closed one is paired by its school and state, and the current one is the second enrollment',
	array( record_only_rows( $report ), array_column( rows_of( $report, 'second_enrollment' ), 'records' ) ),
	array( array( 'row:recREPORTE0000001' ), array( array( 'recSCHOOLC0000001', 'recSTUDENTE000001', 'recREPORTE0000001' ) ) ) );

// The base's row in a state neither enrollment is in: the school alone pairs the closed one at School B.
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Paused';
ck( 'the base row at School B in a state neither enrollment is in: the school alone pairs the closed enrollment there over the current one at School C', record_only_rows( WPCPM_People_Parity::build( a_plan( $both ) ) ), array( 'row:recREPORTE0000001' ) );

// Both at School B: the state alone pairs the closed one, which the base's row shows.
rec_set( $ids['e_e'], WPCPM_Enrollments::META_INSTITUTION, SCHOOL_B );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['status'] = 'Graduate';
ck( 'both at School B and the base row Graduate: the state alone pairs the closed enrollment over the current one', record_only_rows( WPCPM_People_Parity::build( a_plan( $both ) ) ), array( 'row:recREPORTE0000001' ) );
$ids = fresh_site();
fill_ran( $both );

// The base holds no row of this Students row at all: no row of Airtable is shown, so there is no "one more row".
// Each record row keeps the blocking row of a row on one side only.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recSCHOOLC0000001'] = 'School C';
$ids['e_e2'] = rec_enrollment(
	15,
	array( 'key' => 'recREPORTE0000002', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => 'recSCHOOLC0000001', 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '40' ),
	array( 'students' => 'recSTUDENTE000001', 'reports' => 'recREPORTE0000002' )
);
unset( $GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001'] );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'answers_differ' );
ck( 'a Students row with no base row and two enrollments: no second_enrollment row; each record row blocks with today\'s sentence, one row a school',
	array( rows_of( $report, 'second_enrollment' ), array_column( $row, 'blocks' ), array_column( $row, 'records' ), array_unique( array_column( $row, 'note' ) ), record_only_rows( $report ) ),
	array( array(), array( true, true ), array( array( SCHOOL_B, 'recSTUDENTE000001', 'recREPORTE0000001' ), array( 'recSCHOOLC0000001', 'recSTUDENTE000001', 'recREPORTE0000002' ) ), array( 'What this school sees today and what the record holds differ on a row on one side only. Correct the row in Airtable; the next fill compares again.' ), array( 'row:recSTUDENTE000001', 'row:recREPORTE0000002' ) ) );
$ids = fresh_site();
fill_ran( $both );

// A stale second record of one enrollment, which the fill names in a two_posts row with its own remedy: that row
// alone carries it. No second_enrollment row saying nothing needs correcting, and no row on one side only sending an
// Administrator to Airtable, which is right.
$ids['e_e2'] = rec_enrollment(
	15,
	array( 'key' => 'recREPORTE0000002', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => SCHOOL_B, 'start' => '2026-08-01', 'end' => '2027-01-31', 'hours' => '20' ),
	array( 'students' => 'recSTUDENTE000001', 'reports' => 'recREPORTE0000002' )
);
$stale  = a_problem( 'two_posts', true, 'student.e@example.test', array( 'recREPORTE0000001', 'recREPORTE0000002' ), 'Two records hold this enrollment\'s rows.' );
$report = WPCPM_People_Parity::build( a_plan( $both, array( $stale ) ) );
ck( 'a stale record the fill names in a two_posts row: the two_posts row alone, which is the only blocking row; no answers_differ or second_enrollment row, no answer and no count of a row on one side only',
	array( rows_of( $report, 'second_enrollment' ), rows_of( $report, 'answers_differ' ), record_only_rows( $report ), $report['counts']['rows_record_only'], array_column( WPCPM_People_Parity::blocking( $report ), 'case' ), array_column( rows_of( $report, 'two_posts' ), 'records' ) ),
	array( array(), array(), array(), 0, array( 'two_posts' ), array( array( 'recREPORTE0000001', 'recREPORTE0000002' ) ) ) );
$ids = fresh_site();
fill_ran( $both );

// A row only the record shows for any other reason still blocks: an enrollment from a Students row of its own that
// the base has no row of.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions']['recSCHOOLC0000001'] = 'School C';
rec_enrollment(
	15,
	array( 'key' => 'recREPORTV0000001', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => 'recSCHOOLC0000001', 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '40' ),
	array( 'students' => 'recSTUDENTV000001', 'reports' => 'recREPORTV0000001' )
);
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'answers_differ' );
ck( 'a record row with no base row of its own, and no other enrollment of its Students row: still one blocking row, with today\'s sentence, and no second_enrollment row',
	array( count( $row ), isset( $row[0] ) ? $row[0]['blocks'] : null, isset( $row[0] ) ? $row[0]['records'] : null, isset( $row[0] ) ? $row[0]['note'] : null, rows_of( $report, 'second_enrollment' ), count( WPCPM_People_Parity::blocking( $report ) ) ),
	array( 1, true, array( 'recSCHOOLC0000001', 'recSTUDENTV000001', 'recREPORTV0000001' ), 'What this school sees today and what the record holds differ on a row on one side only. Correct the row in Airtable; the next fill compares again.', array(), 1 ) );
$ids = fresh_site();
fill_ran( $both );

echo "\n=== What is not compared, each counted ===\n";

rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATUS, 'Fail' );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATE, 'failed' );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'an account whose followed status is on neither list is not compared: not_read_today', array( $report['counts']['not_read_today'], answers_of( $report, 'student:17' ), $report['counts']['answers_compared'] ), array( 1, array(), 5 ) );
ck( 'and it is left out of the counts by state, on both sides', $report['counts']['compared_by_state'], array( 'copies' => array( 'enrolled' => 2 ), 'record' => array( 'enrolled' => 2 ) ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATUS, 'Graduate' );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_STATE, 'graduated' );

$GLOBALS['posts'][ $ids['e_g'] ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'no_enrollment' );
ck( 'an account with a program row and no enrollment: no_enrollment, listed, not blocking (item 101)', array( count( $row ), $row[0]['blocks'], $row[0]['who'], $row[0]['records'], $report['counts']['no_enrollment'], answers_of( $report, 'student:17' ) ), array( 1, false, 'student.g@example.test', array( 'recREPORTG0000001' ), 1, array() ) );
ck( 'its sentence', $row[0]['note'], 'This account holds a program row from the sync, but the record holds no enrollment for it. Check that the student\'s rows in Airtable carry the account\'s address.' );
ck( 'Mentor E\'s list then differs by that key: the record holds no enrollment for it', answers_of( $report, 'mentor:25' ), array( 'mentees:recREPORTG0000001' => array( 'past', '' ) ) );
$GLOBALS['posts'][ $ids['e_g'] ]->post_status = 'private';
posts_changed();

echo "\n=== A fill that failed, was not complete, covered one group, or never ran ===\n";

$no_fill = array(
	'The site was not compared with the record for the students: no complete fill has compared them yet. The next complete fill of the students compares them.',
	'The site was not compared with the record for the mentors: no complete fill has compared them yet. The next complete fill of the mentors compares them.',
);

fresh_site();
$report = WPCPM_People_Parity::build( array() );
ck( 'before any fill: no fill row, nothing compared, and a blocking sentence for each group', array( $report['fill'], $report['compared'], array_column( $report['problems'], 'case' ), array_column( $report['problems'], 'blocks' ), array_column( $report['problems'], 'note' ) ), array( array(), array(), array( 'not_compared', 'not_compared' ), array( true, true ), $no_fill ) );

fresh_site();
fill_ran( $both, false, array(), 'Airtable answered 503.' );
$report = WPCPM_People_Parity::build( array() );
ck( 'a fill that ended with an error and left no plan: the run row is carried for the card, and nothing is compared', array( $report['fill']['error'], $report['fill']['complete'], $report['compared'], array_column( rows_of( $report, 'not_compared' ), 'note' ), $report['answers'] ), array( 'Airtable answered 503.', false, array(), $no_fill, array() ) );

fresh_site();
fill_ran( $both, false, array( 'reports' ) );
$report = WPCPM_People_Parity::build( array() );
ck( 'an incomplete fill with no complete one before it: nothing is compared, each group says so', array( $report['compared'], count( rows_of( $report, 'not_compared' ) ), $report['fill']['short'], $report['answers'] ), array( array(), 2, array( 'reports' ), array() ) );

fresh_site();
fill_ran( $both, true, array(), '', false, T_FILL - 3600 );
fill_ran( $both, false, array( 'reports' ) );
$report = WPCPM_People_Parity::build( a_plan( $both ) );
$row    = rows_of( $report, 'fill_incomplete' );
WPCPM_People_Parity::save( $report );
ck( 'an incomplete fill after a complete one: both compared, against the record as it stands, and the short group blocks with its tables named', array( $report['compared'], count( $row ), $row[0]['blocks'], $row[0]['note'], rows_of( $report, 'not_compared' ) ), array( $both, 1, true, 'The last fill of the students did not finish: it ended with an error, or did not read every row of Students Reports. The next complete fill of the students compares them again.', array() ) );
fill_ran( $both, false, array(), 'Airtable answered 503.', false, T_FILL + 60 );
ck( 'a fill that ended with an error names every table of each group it ran', array_column( rows_of( WPCPM_People_Parity::build( array() ), 'fill_incomplete' ), 'note' ), array( 'The last fill of the students did not finish: it ended with an error, or did not read every row of Students, Students Reports, and Feedback. The next complete fill of the students compares them again.', 'The last fill of the mentors did not finish: it ended with an error, or did not read every row of Mentors. The next complete fill of the mentors compares them again.' ) );

fresh_site();
fill_ran( $both, true, array(), '', false, T_FILL - 3600 );
$first = WPCPM_People_Parity::build( a_plan( $both, $problems ) );
WPCPM_People_Parity::save( $first );
fill_ran( array( 'mentors' ) );
$report = WPCPM_People_Parity::build( a_plan( array( 'mentors' ), array( a_problem( 'no_address', false, '', array( 'recMENTORF0000001' ), 'This Mentors row has no address and no account.' ) ), array( 'mentors_rows' => 9, 'persons' => 99 ) ) );
ck( 'a fill of the mentors alone: the mentors compared, the students\' part carried with its problems, the mentors\' replaced', array( $report['compared'], array_column( $report['problems'], 'case' ) ), array( array( 'mentors' ), array( 'cannot_pair', 'past_take', 'no_address' ) ) );
ck( 'and the counts each group owns: the mentors\' from this plan, the students\' from the stored report', array( $report['counts']['mentors_rows'], $report['counts']['persons'] ), array( 9, 3 ) );
WPCPM_People_Parity::save( $report );
fill_ran( array( 'students' ), false, array(), 'Airtable answered 503.', false, T_FILL + 60 );
$report = WPCPM_People_Parity::build( array() );
ck( 'then a students fill that failed with no plan: every group\'s problems carried from the stored report, and the failure blocks', array( array_column( $report['problems'], 'case' ), $report['fill']['error'] ), array( array( 'cannot_pair', 'past_take', 'no_address', 'fill_incomplete' ), 'Airtable answered 503.' ) );

fresh_site();
fill_ran( array( 'students' ), true, array(), '', true );
$report = WPCPM_People_Parity::build( array() );
ck( 'a skipped fill: the card is told it was skipped, and a skipped fill counts as no complete one', array( $report['fill']['skipped'], $report['compared'] ), array( true, array() ) );

echo "\n=== Round 1, point 1: a fill compares its own groups only ===\n";

$ids = fresh_site();
fill_ran( $both );
$base = WPCPM_People_Parity::build( a_plan( $both ) );
WPCPM_People_Parity::save( $base );
// The mentors sync puts Student F on Mentor E's list (the copies), and a mentors-only fill runs.
$GLOBALS['umeta'][25]['wpcpm_mentees'][] = $mentee_of( $program_f );
$GLOBALS['umeta'][25]['wpcpm_mentee_count'] = '2';
// And the students sync changed a tutor on School B's roster since the students fill: not this fill's to compare.
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( SCHOOL_B ) ]['rows']['recSTUDENTE000001']['tutor'] = 'Tutor B';
fill_ran( array( 'mentors' ), true, array(), '', false, T_FILL + 3600 );
$report  = WPCPM_People_Parity::build( a_plan( array( 'mentors' ) ) );
$student = array_values( array_filter( $report['answers'], static function ( $a ) { return 0 === strpos( $a['subject'], 'student:' ) || 0 === strpos( $a['subject'], 'institution:' ); } ) );
ck( 'a mentors-only fill compares the mentors alone: no answer and no row about a student or a school', array( $report['compared'], $student, rows_of( $report, 'answers_differ' ) ), array( array( 'mentors' ), array(), array() ) );
ck( 'the students\' part is carried as it was: the time it was compared, its answers and its counts', array( ! empty( $base['parts']['students']['compared'] ), $report['parts']['students']['compared'], $report['parts']['students']['answers'], $report['parts']['students']['counts'] ), array( true, $base['parts']['students']['compared'] ?? 'none', $base['parts']['students']['answers'] ?? 'none', $base['parts']['students']['counts'] ?? 'none' ) );
ck( 'the mentor\'s list and count are the mentors group\'s: compared, a first sighting each', array( array_keys( answers_of( $report, 'mentor:25' ) ), $report['counts']['seen_once'] ), array( array( 'mentees:enrSTUDENTF000001' ), 1 ) );
WPCPM_People_Parity::save( $report );
$GLOBALS['umeta'][15]['wpcpm_student_program']['hours'] = '25';
rec_set( $ids['e_g'], WPCPM_Enrollments::META_MENTOR, 'recMENTORF0000001' );
fill_ran( array( 'mentors' ), true, array(), '', false, T_FILL + 7200 );
$report = WPCPM_People_Parity::build( a_plan( array( 'mentors' ) ) );
ck( 'a student\'s hours changed on the site, then a mentors-only fill: no answer about the student; the card stays the students group\'s', array( answers_of( $report, 'student:15' ), answers_of( $report, 'student:17' ), isset( answers_of( $report, 'mentor:26' )['mentees:recREPORTG0000001'] ) ), array( array(), array(), true ) );

echo "\n=== Round 1, point 2: a difference blocks once two fills in a row found it ===\n";

$ids = fresh_site();
fill_ran( $both );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $both ) ) );
$students = array( 'students' );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_START, '2025-10-01' );
fill_ran( $students, true, array(), '', false, T_FILL + 3 * 3600 );
$first = WPCPM_People_Parity::build( a_plan( $students ) );
$seen  = array_values( array_filter( $first['answers'], static function ( $a ) { return 'student:17' === $a['subject']; } ) );
ck( 'a sync\'s fill with a new difference lists nothing and counts it once', array( rows_of( $first, 'answers_differ' ), $first['counts']['seen_once'] ), array( array(), 1 ) );
ck( 'the sighting is kept in answers with first_seen, this fill\'s start', array( count( $seen ), $seen[0]['field'], $seen[0]['first_seen'] ), array( 1, 'start', T_FILL + 3 * 3600 - 60 ) );
WPCPM_People_Parity::save( $first );
$again = WPCPM_People_Parity::build( a_plan( $students ) );
ck( 'build() called twice for one fill does not turn a first sighting into a row', array( rows_of( $again, 'answers_differ' ), $again['counts']['seen_once'] ), array( array(), 1 ) );
WPCPM_People_Parity::save( $again );
fill_ran( $students, true, array(), '', false, T_FILL + 6 * 3600 );
$second = WPCPM_People_Parity::build( a_plan( $students ) );
$row    = rows_of( $second, 'answers_differ' );
ck( 'the same difference at the next fill of that group is a blocking row, the sighting kept from the first', array( count( $row ), $row[0]['blocks'], $row[0]['who'], $second['counts']['seen_once'], array_column( array_filter( $second['answers'], static function ( $a ) { return 'student:17' === $a['subject']; } ), 'first_seen' ) ), array( 1, true, 'student.g@example.test', 0, array( T_FILL + 3 * 3600 - 60 ) ) );
WPCPM_People_Parity::save( $second );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_START, '2025-09-01' );
fill_ran( $students, true, array(), '', false, T_FILL + 9 * 3600 );
$gone = WPCPM_People_Parity::build( a_plan( $students ) );
ck( 'one that went away is not listed and leaves no trace', array( rows_of( $gone, 'answers_differ' ), answers_of( $gone, 'student:17' ), $gone['counts']['seen_once'] ), array( array(), array(), 0 ) );
WPCPM_People_Parity::save( $gone );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_HOURS, '149' );
fill_ran( $students, true, array(), '', false, T_FILL + 12 * 3600 );
$mixed = WPCPM_People_Parity::build( a_plan( $students ) );
WPCPM_People_Parity::save( $mixed );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_END, '2026-02-28' );
fill_ran( $students, true, array(), '', false, T_FILL + 15 * 3600 );
$mixed = WPCPM_People_Parity::build( a_plan( $students ) );
ck( 'a subject\'s row names only the fields that block now: the hours seen twice, the end date once', array( count( rows_of( $mixed, 'answers_differ' ) ), rows_of( $mixed, 'answers_differ' )[0]['note'], $mixed['counts']['seen_once'] ), array( 1, 'What this student sees today and what the record holds differ on the hours. Correct the row in Airtable; the next fill compares again.', 1 ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_HOURS, '150' );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_END, '2026-01-31' );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $students ) ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_HOURS, '149' );
fill_ran( $both, true, array(), '', false, T_FILL + 18 * 3600 );
$whole = WPCPM_People_Parity::build( a_plan( $both ) );
ck( 'a fill of both groups lists a new difference at once', array( count( rows_of( $whole, 'answers_differ' ) ), $whole['counts']['seen_once'] ), array( 1, 0 ) );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_HOURS, '150' );

echo "\n=== Round 1, point 3: a short fill's flag follows its own group ===\n";

fresh_site();
fill_ran( $both, true, array(), '', false, T_FILL - 3600 );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $both ) ) );
fill_ran( array( 'students' ), false, array( 'reports' ) );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( array() ) );
fill_ran( array( 'mentors' ), true, array(), '', false, T_FILL + 600 );
$report = WPCPM_People_Parity::build( a_plan( array( 'mentors' ) ) );
ck( 'a short students fill, then a whole mentors fill: the students part still says it was not read whole, and its note names its group (item 168)', array_column( rows_of( $report, 'fill_incomplete' ), 'note' ), array( 'The last fill of the students did not finish: it ended with an error, or did not read every row of Students Reports. The next complete fill of the students compares them again.' ) );

// The probe of the review (item 168): the first fill of both groups reads every row and ends with an error at its
// write. Nothing was compared, and the note speaks of comparing, never of reading.
fresh_site();
fill_ran( $both, false, array(), 'The record could not be written.', false, T_FILL );
$report = WPCPM_People_Parity::build( array() );
ck( 'a first fill that read every row and ended with an error: each group says no complete fill has compared it', array_column( rows_of( $report, 'not_compared' ), 'note' ), $no_fill );
ck( 'and no note says a fill did not read every row: the fill\'s own line says what it read', false !== strpos( (string) json_encode( array_column( $report['problems'], 'note' ) ), 'no fill has read' ), false );

echo "\n=== Round 1, point 4: a problem row is filed by its group ===\n";

fresh_site();
fill_ran( $both );
$gone_mentor = array_replace( a_problem( 'gone', false, '', array( 'recMENTORX0000001' ), 'Gone from Airtable.' ), array( 'group' => 'mentors' ) );
$students_row = array_replace( a_problem( 'past_take', false, 'student.y@example.test', array( 'recREPORTY0000001' ) ), array( 'group' => 'students' ) );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $both, array( $students_row, $gone_mentor ) ) ) );
fill_ran( array( 'mentors' ), true, array(), '', false, T_FILL + 600 );
$report = WPCPM_People_Parity::build( a_plan( array( 'mentors' ), array( $gone_mentor ) ) );
ck( 'a gone mentor row, tagged, is not listed twice by the next mentors-only fill', count( rows_of( $report, 'gone' ) ), 1 );
fill_ran( array( 'students' ), true, array(), '', false, T_FILL + 1200 );
$report = WPCPM_People_Parity::build( a_plan( array( 'students' ), array( $students_row ) ) );
ck( 'and a students-only fill drops no mentor row', array_column( $report['problems'], 'case' ), array( 'past_take', 'gone' ) );
$untagged = WPCPM_People_Parity::build( a_plan( $both, array( a_problem( 'same_person', false, '', array( 'recMENTORE0000001' ) ), a_problem( 'past_take', false, '', array( 'recREPORTY0000001' ) ) ) ) );
ck( 'with no group, the rule of the records stays as the fallback', array( count( $untagged['parts']['mentors']['problems'] ), count( $untagged['parts']['students']['problems'] ) ), array( 1, 1 ) );

echo "\n=== Round 1, point 5: waiting for graduation ===\n";

$ids = fresh_site();
fill_ran( $both );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATUS, 'Pending graduation' );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_STATE, 'pending' );
$GLOBALS['umeta'][15][ WPCPM_Students_Sync::META_PENDING ] = array( 'at' => T_FILL - 86400, 'before' => false );
$report = probe();
ck( 'a copy still on its track on an account with the pending stamp reads as waiting for graduation: no difference', array( answers_of( $report, 'student:15' ), rows_of( $report, 'pending_not_shown' ) ), array( array(), array() ) );
unset( $GLOBALS['umeta'][15][ WPCPM_Students_Sync::META_PENDING ] );
$report = probe();
$row    = rows_of( $report, 'pending_not_shown' );
ck( 'without the stamp: pending_not_shown, not blocking, counted, its sentence, and no answers_differ row for it', array( count( $row ), $row[0]['blocks'], $row[0]['who'], $row[0]['note'], $report['counts']['pending_not_shown'], answers_of( $report, 'student:15' ), rows_of( $report, 'answers_differ' ) ), array( 1, false, 'student.e@example.test', 'Airtable says this student waits for graduation and the site does not show it yet. After the move the site follows the Airtable row.', 1, array(), array() ) );

echo "\n=== Round 1, points 6 and 7: the row names both Airtable rows; a school by its ID ===\n";

$ids = fresh_site();
fill_ran( $both );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_START, '2026-09-15' );
$report  = probe();
$student = array_values( array_filter( rows_of( $report, 'answers_differ' ), static function ( $r ) { return 'student.e@example.test' === $r['who']; } ) );
$school  = array_values( array_filter( rows_of( $report, 'answers_differ' ), static function ( $r ) { return '' === $r['who']; } ) );
ck( 'the student\'s row names the Students row and the Students Reports row, and says the two disagree', array( $student[0]['records'], $student[0]['note'] ), array( array( 'recSTUDENTE000001', 'recREPORTE0000001' ), 'The Students row and the Students Reports row disagree on the start date: the student sees the Students Reports row\'s today, and the record keeps the Students row\'s. Make the two rows agree in Airtable.' ) );
ck( 'the school\'s row names the school and both rows, and says what the school sees', array( $school[0]['records'], $school[0]['note'] ), array( array( SCHOOL_B, 'recSTUDENTE000001', 'recREPORTE0000001' ), 'The school sees the Students row\'s dates today, and the record holds others. Make the Students row and the Students Reports row agree in Airtable.' ) );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_START, '2026-09-01' );
rec_set( $ids['e_f'], WPCPM_Enrollments::META_END, '2027-02-28' );
$school = array_values( array_filter( rows_of( probe(), 'answers_differ' ), static function ( $r ) { return '' === $r['who']; } ) );
ck( 'where today\'s roster has none, the sentence says the Students row has none', $school[0]['note'], 'The Students row has no dates, so the record keeps the Students Reports row\'s, which the school does not see today. Fill in the Students row in Airtable, or make the two rows agree.' );
rec_set( $ids['e_f'], WPCPM_Enrollments::META_END, '' );
$GLOBALS['umeta'][15]['wpcpm_student_program']['institution'] = 'School B, its old name';
$report = probe();
ck( 'a school whose name differs while both sides hold the same one school ID is no difference: counted school_renamed', array( answers_of( $report, 'student:15' ), $report['counts']['school_renamed'] ), array( array(), 1 ) );
$GLOBALS['umeta'][15]['wpcpm_student_institution'] = 'recSCHOOLC0000001';
ck( 'with another ID it is a difference, named with both rows', array_keys( answers_of( probe(), 'student:15' ) ), array( 'institution' ) );

echo "\n=== Round 1, point 8: accounts only the record would give a row ===\n";

$ids = fresh_site();
fill_ran( $both );
$GLOBALS['users'][18] = new WP_User( 18, 'Student J', 'student.j@example.test', array( 'subscriber' ) );
rec_enrollment( 18, array( 'key' => 'recREPORTJ0000001', 'name' => 'Student J', 'email' => 'student.j@example.test', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ), array( 'reports' => 'recREPORTJ0000001' ) );
rec_enrollment( 0, array( 'key' => 'recREPORTK0000001', 'name' => 'Student K', 'email' => 'student.k@example.test', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ), array( 'reports' => 'recREPORTK0000001' ) );
$report = probe();
ck( 'the author of a live enrollment with no copy is counted by state, with no row; one held by address is not an account', array( $report['counts']['record_only'], $report['counts']['record_only_by_state'], array_column( $report['problems'], 'case' ) ), array( 1, array( 'enrolled' => 1 ), array() ) );

echo "\n=== Round 1, point 9: what the comparison may touch ===\n";

$ids = fresh_site();
fill_ran( $both );
$GLOBALS['transient_calls'] = array();
$GLOBALS['writes']          = array();
$GLOBALS['queries']         = array();
$report                     = probe();
ck( 'one whole build() reads no transient and deletes none, and writes nothing', array( $GLOBALS['transient_calls'], $GLOBALS['writes'] ), array( array(), array() ) );
$psrc = (string) file_get_contents( $class_file );
ck( 'the copies\' program rows are read straight from user meta, never through program_copy() and its heal()', array( 1 === preg_match( '/get_user_meta\(\s*\$id,\s*self::KEY_PROGRAM,\s*true\s*\)/', $psrc ), preg_match( '/program_copy\(|program_row\(/', $psrc ) ), array( true, 0 ) );
$fields = ( new ReflectionClass( 'WPCPM_People_Parity' ) )->hasConstant( 'PROGRAM_FIELDS' ) ? ( new ReflectionClassConstant( 'WPCPM_People_Parity', 'PROGRAM_FIELDS' ) )->getValue() : array( 'no such constant' );
ck( 'no compared field of the program row is one heal() fills, so reading past heal() changes no answer', array_values( array_intersect( $fields, WPCPM_Students_Sync::HEALABLE ) ), array() );
ck( 'and the fields the comparison reads are the program row\'s eight', $fields, array( 'name', 'email', 'program', 'start', 'end', 'institution', 'hours', 'record_id' ) );

echo "\n=== Round 1, point 10: the small ones ===\n";

$ids = fresh_site();
fill_ran( $both );
$GLOBALS['posts'][ $ids['mr_f'] ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
$report = probe();
ck( 'a mentor account with no live record: its counts are not compared, and counted', array( array_keys( answers_of( $report, 'mentor:26' ) ), $report['counts']['mentor_counts_no_record'] ), array( array( 'key', 'mentees:enrSTUDENTF000001' ), 1 ) );
$GLOBALS['posts'][ $ids['mr_f'] ]->post_status = 'private';
posts_changed();
unset( $GLOBALS['umeta'][26]['wpcpm_mentor_active'] );
$report = probe();
ck( 'an account with no Active flag at all is not read today: not compared, counted', array( answers_of( $report, 'mentor:26' ), $report['counts']['mentors_not_read_today'], $report['counts']['answers_compared'] ), array( array(), 1, 5 ) );
$GLOBALS['umeta'][26]['wpcpm_mentor_active'] = '1';
$GLOBALS['users'][27] = new WP_User( 27, 'Mentor E Again', 'mentor.e2@example.test', array( 'wpcpm_mentor' ) );
$GLOBALS['umeta'][27] = array( 'wpcpm_mentor_record_id' => 'recMENTORE0000001', 'wpcpm_mentor_active' => '1' );
$report = probe();
ck( 'two mentor accounts on one stamp: the second is counted', array( $report['counts']['mentors_shared_stamp'], answers_of( $report, 'mentor:27' ) ), array( 1, array() ) );
unset( $GLOBALS['users'][27], $GLOBALS['umeta'][27] );
$odd   = array_replace( probe(), array() );
$odd['counts']['by_state']['student.x@example.test'] = 1;
$odd['counts']['by_case']['recSTUDENTX000001']        = array( 'blocking' => 1, 'good_to_know' => 0 );
$lines = implode( "\n", WPCPM_People_Parity::lines( $odd, true ) );
ck( 'the counts-only lines print known state and case keys only: the planted keys, as they would print, are not there, and are counted as other', array( false !== strpos( $lines, 'student.x@example.test' ), false !== strpos( $lines, 'recSTUDENTX000001' ), false !== strpos( $lines, 'other 1' ) ), array( false, false, true ) );
// The two cases the fill lists since section 11, items 162 and 163: each counted under its own name, none as other.
$new_cases                                       = array_replace( probe(), array() );
$new_cases['counts']['by_case']['link_other_address']  = array( 'blocking' => 2, 'good_to_know' => 0 );
$new_cases['counts']['by_case']['duplicated_recorded'] = array( 'blocking' => 3, 'good_to_know' => 0 );
$new_lines                                       = WPCPM_People_Parity::lines( $new_cases, true );
ck( 'the counts-only lines count link_other_address and duplicated_recorded under their own names, never as other', array( in_array( 'by_case link_other_address: 2 blocking, 0 good to know', $new_lines, true ), in_array( 'by_case duplicated_recorded: 3 blocking, 0 good to know', $new_lines, true ), count( preg_grep( '/^by_case other:/', $new_lines ) ) ), array( true, true, 0 ) );
// Two rows, two schools (section 11, item 179): counted under its own name, never as other.
$disagree_cases                                                    = array_replace( probe(), array() );
$disagree_cases['counts']['by_case']['institution_disagree']        = array( 'blocking' => 4, 'good_to_know' => 0 );
$disagree_lines                                                    = WPCPM_People_Parity::lines( $disagree_cases, true );
ck( 'the counts-only lines count institution_disagree under its own name, never as other', array( in_array( 'by_case institution_disagree: 4 blocking, 0 good to know', $disagree_lines, true ), count( preg_grep( '/^by_case other:/', $disagree_lines ) ) ), array( true, 0 ) );
$report = probe();
WPCPM_People_Parity::save( $report );
$stored = $GLOBALS['opts'][ WPCPM_People_Parity::OPT ];
ck( 'the problems are stored once, in the parts: the option holds no top-level problems or answers, and read() puts them together', array( array_key_exists( 'problems', $stored ), array_key_exists( 'answers', $stored ), WPCPM_People_Parity::read() === $report ), array( false, false, true ) );

echo "\n=== Round 2, point 1: a mentor's list is one sighting per student ===\n";

$ids = fresh_site();
fill_ran( $both );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $both ) ) );
$mentors = array( 'mentors' );
// Cycle 1: Student F is added to Mentor E's copies; a first sighting, no row. Then the record follows.
$GLOBALS['umeta'][25]['wpcpm_mentees'][] = $mentee_of( $program_f );
fill_ran( $mentors, true, array(), '', false, T_FILL + 3 * 3600 );
$cycle = WPCPM_People_Parity::build( a_plan( $mentors ) );
ck( 'cycle 1: a student added to a mentor\'s copies is a first sighting, no row', array( rows_of( $cycle, 'answers_differ' ), array_keys( answers_of( $cycle, 'mentor:25' ) ) ), array( array(), array( 'mentees:enrSTUDENTF000001' ) ) );
WPCPM_People_Parity::save( $cycle );
rec_set( $ids['e_f'], WPCPM_Enrollments::META_MENTOR, 'recMENTORE0000001' );
$GLOBALS['umeta'][26]['wpcpm_mentees'] = array();
unset( $GLOBALS['umeta'][26]['wpcpm_mentee_count'] );
// Cycle 2: another student, Student G, drops off the same mentor's copies.
$GLOBALS['umeta'][25]['wpcpm_mentees'] = array_values( array_filter( $GLOBALS['umeta'][25]['wpcpm_mentees'], static function ( $row ) { return 'recREPORTG0000001' !== $row['record_id']; } ) );
fill_ran( $mentors, true, array(), '', false, T_FILL + 6 * 3600 );
$cycle = WPCPM_People_Parity::build( a_plan( $mentors ) );
ck( 'cycle 2: another student of the same mentor differs: no row, since neither difference lasted two fills', array( rows_of( $cycle, 'answers_differ' ), array_keys( answers_of( $cycle, 'mentor:25' ) ) ), array( array(), array( 'mentees:recREPORTG0000001' ) ) );
WPCPM_People_Parity::save( $cycle );
fill_ran( $mentors, true, array(), '', false, T_FILL + 9 * 3600 );
$cycle = WPCPM_People_Parity::build( a_plan( $mentors ) );
$row   = array_values( array_filter( rows_of( $cycle, 'answers_differ' ), static function ( $r ) { return 'mentor.e@example.test' === $r['who']; } ) );
ck( 'cycle 3: the same student differing at two fills in a row blocks, the sentence still the list of students', array( count( $row ), isset( $row[0] ) ? $row[0]['note'] : '' ), array( 1, 'What this mentor sees today and what the record holds differ on the list of students. Correct the row in Airtable; the next fill compares again.' ) );

$ids = fresh_site();
fill_ran( $both );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $both ) ) );
$GLOBALS['umeta'][26]['wpcpm_mentee_count'] = '5';
fill_ran( $mentors, true, array(), '', false, T_FILL + 3 * 3600 );
$cycle = WPCPM_People_Parity::build( a_plan( $mentors ) );
ck( 'a count that differs while the two lists agree is a difference of its own: first sighting, no row', array( rows_of( $cycle, 'answers_differ' ), answers_of( $cycle, 'mentor:26' ), $cycle['counts']['mentee_counts_with_list'] ), array( array(), array( 'mentee_count' => array( 5, 1 ) ), 0 ) );
WPCPM_People_Parity::save( $cycle );
fill_ran( $mentors, true, array(), '', false, T_FILL + 6 * 3600 );
$row = rows_of( WPCPM_People_Parity::build( a_plan( $mentors ) ), 'answers_differ' );
ck( 'and on its second sighting it blocks', array( count( $row ), isset( $row[0] ) ? $row[0]['note'] : '' ), array( 1, 'What this mentor sees today and what the record holds differ on the count of current students. Correct the row in Airtable; the next fill compares again.' ) );

echo "\n=== Round 2, point 2: a skipped run is passed over ===\n";

fresh_site();
fill_ran( $both );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( a_plan( $both ) ) );
fill_ran( array( 'students' ), false, array(), '', true, T_FILL + 600 );
$report = WPCPM_People_Parity::build( array() );
ck( 'a skipped students run after a complete one leaves no flag', array( rows_of( $report, 'fill_incomplete' ), rows_of( $report, 'not_compared' ) ), array( array(), array() ) );
fill_ran( array( 'students' ), false, array( 'feedback' ), '', false, T_FILL + 1200 );
WPCPM_People_Parity::save( WPCPM_People_Parity::build( array() ) );
fill_ran( array( 'students' ), false, array(), '', true, T_FILL + 1800 );
ck( 'a skipped run after a short one leaves the short one\'s flag', array_column( rows_of( WPCPM_People_Parity::build( array() ), 'fill_incomplete' ), 'note' ), array( 'The last fill of the students did not finish: it ended with an error, or did not read every row of Feedback. The next complete fill of the students compares them again.' ) );

echo "\n=== Round 2, point 3: an empty name on the mentor record ===\n";

$ids = fresh_site();
fill_ran( $both );
rec_set( $ids['mr_e'], WPCPM_Mentor_Records::META_NAME, '' );
$report = probe();
ck( 'a mentor record with no name is no difference of the card: skipped, counted mentor_name_from_profile', array( answers_of( $report, 'student:15' ), answers_of( $report, 'student:17' ), $report['counts']['mentor_name_from_profile'] ), array( array(), array(), 2 ) );

echo "\n=== Round 2, point 4: the sentence for a blank field names only the blank fields ===\n";

$ids = fresh_site();
fill_ran( $both );
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( SCHOOL_B ) ]['rows']['recSTUDENTE000001']['tutor'] = '';
rec_set( $ids['e_e'], WPCPM_Enrollments::META_START, '2026-09-15' );
$school = array_values( array_filter( rows_of( probe(), 'answers_differ' ), static function ( $r ) { return '' === $r['who']; } ) );
ck( 'a blank tutor and dates that differ otherwise: one sentence for each', $school[0]['note'], 'The Students row has no tutor, so the record keeps the Students Reports row\'s, which the school does not see today. Fill in the Students row in Airtable, or make the two rows agree. The school sees the Students row\'s dates today, and the record holds others. Make the Students row and the Students Reports row agree in Airtable.' );

echo "\n=== The counts only: no name, no address, no record ID ===\n";

$ids = fresh_site();
fill_ran( $both );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array( 'attFILEFAILED0001' => array( 'column' => 'Screenshot', 'name' => 'Student E screenshot.png', 'failed' => 'The file at https://example.test/x could not be read.' ) );
rec_set( $ids['e_e'], WPCPM_Enrollments::META_START, '2026-09-15' );
$GLOBALS['opts'][ $roster ]['rows']['recSTUDENTE000001']['has_mentor'] = false;
$report = WPCPM_People_Parity::build( a_plan( $both, $problems ) );
$counts = WPCPM_People_Parity::lines( $report, true );
$full   = WPCPM_People_Parity::lines( $report );
$markers = array( 'Student E', 'Student G', 'Mentor E', 'Mentor F', 'School B', 'Tutor A', '@', 'example.test', 'Screenshot', 'screenshot.png', '2026-09-15', 'https://' );
$found   = array();
foreach ( $markers as $marker ) {
	if ( false !== strpos( implode( "\n", $counts ), $marker ) ) {
		$found[] = $marker;
	}
}
if ( preg_match( '/(rec|enr|mnt|att)[A-Za-z0-9]{14}/', implode( "\n", $counts ) ) ) {
	$found[] = 'a record ID';
}
ck( 'the markers are in the report itself, so the search can find them', array( false !== strpos( serialize( $report ), 'student.x@example.test' ), false !== strpos( serialize( $report ), 'recSTUDENTX000001' ), false !== strpos( serialize( $report ), 'attFILEFAILED0001' ), false !== strpos( implode( "\n", $full ), 'student.x@example.test' ) ), array( true, true, true, true ) );
ck( 'lines( $report, true ) holds none of the markers: names, addresses, record IDs, file names, values', $found, array() );
ck( 'the counts only still say what blocks: the rows by case, the subjects that differ, the fill', array( in_array( 'Blocking rows: 3.', $counts, true ), in_array( 'Good to know: 3.', $counts, true ), in_array( 'answers_differ: 2', $counts, true ), in_array( 'Last fill: finished Monday 1 December 2025, 12:00 UTC; complete.', $counts, true ) ), array( true, true, true, true ) );
ck( 'the full lines hold the counts, then each blocking row, then the good to know rows, then the answers', array( 0 === strpos( implode( "\n", $full ), implode( "\n", $counts ) ), in_array( 'Blocking: cannot_pair | student.x@example.test | recSTUDENTX000001, recREPORTX0000001 | These rows of one address cannot be told apart.', $full, true ), in_array( 'Good to know: past_take | student.y@example.test | recREPORTY0000001 | Kept as a past take.', $full, true ), in_array( 'Differs: student:15 start: the site 2026-09-01, the record 2026-09-15', $full, true ) ), array( true, true, true, true ) );
$order = array_values( array_filter( array_map( static function ( $line ) { return 0 === strpos( $line, 'Blocking: ' ) ? 'b' : ( 0 === strpos( $line, 'Good to know: ' ) ? 'g' : ( 0 === strpos( $line, 'Differs: ' ) ? 'd' : '' ) ); }, array_slice( $full, count( $counts ) ) ) ) );
ck( 'in that order', implode( '', array_unique( $order ) ), 'bgd' );
ck( 'no line carries an em dash or an en dash, and no line links to Airtable', 0 === preg_match( '/\x{2014}|\x{2013}|airtable\.com/u', implode( "\n", $full ) ), true );

echo "\n=== save() and read() ===\n";

$GLOBALS['writes'] = array();
ck( 'save() writes the one option, autoload off, and says so', array( WPCPM_People_Parity::save( $report ), $GLOBALS['autoload'][ WPCPM_People_Parity::OPT ], $GLOBALS['writes'] ), array( true, false, array( array( 'update_option', WPCPM_People_Parity::OPT ) ) ) );
ck( 'read() answers it back', WPCPM_People_Parity::read() === $report, true );
ck( 'saving the same report again is still a yes', WPCPM_People_Parity::save( $report ), true );
$GLOBALS['option_refused'] = true;
ck( 'a write the database refuses is a no', WPCPM_People_Parity::save( array_replace( $report, array( 'built' => 1 ) ) ), false );
$GLOBALS['option_refused'] = false;
ck( 'blocking() and good_to_know() read the stored report when given none', array( count( WPCPM_People_Parity::blocking() ), count( WPCPM_People_Parity::good_to_know() ) ), array( 3, 3 ) );
$GLOBALS['opts'][ WPCPM_People_Parity::OPT ] = 'not a report';
ck( 'read() of a stored value that is no report answers array()', WPCPM_People_Parity::read(), array() );
$GLOBALS['opts'][ WPCPM_People_Parity::OPT ] = $report;

echo "\n=== The command ===\n";

$GLOBALS['cli'] = array();
WPCPM_People_Parity::command( array(), array( 'counts' => true ) );
ck( 'with --counts it prints the counts only', array_column( $GLOBALS['cli'], 1 ), $counts );
$GLOBALS['cli'] = array();
WPCPM_People_Parity::command( array(), array() );
ck( 'without, every line', array_column( $GLOBALS['cli'], 1 ), $full );
unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ] );
$GLOBALS['cli'] = array();
$GLOBALS['writes'] = array();
WPCPM_People_Parity::command( array(), array() );
ck( 'with none stored it says so in one sentence, and builds nothing', array( $GLOBALS['cli'], $GLOBALS['writes'] ), array( array( array( 'log', 'No report of differences is stored yet: a fill builds one when it finishes. Run wp wpcredits people_fill to fill the record now.' ) ), array() ) );
$GLOBALS['cli'] = array();
try {
	WPCPM_People_Parity::command( array(), array( 'yes' => true ) );
	$stopped = false;
} catch ( Parity_CLI_Stop $e ) {
	$stopped = true;
}
ck( 'an option it does not have stops the command', array( $stopped, $GLOBALS['cli'] ), array( true, array( array( 'error', 'people_parity has no option --yes.' ) ) ) );

echo "\n=== Fix 11: the keys the privacy tools read, kept as this fill read them ===\n";

/** The keys each answer of one subject carries, field => keys, null for an answer that carries none. */
function keys_of( array $report, $subject ) {
	$out = array();
	foreach ( $report['answers'] as $answer ) {
		if ( $answer['subject'] === $subject ) {
			$out[ $answer['field'] ] = isset( $answer['keys'] ) ? $answer['keys'] : null;
		}
	}
	return $out;
}

$ids = fresh_site();
fill_ran( $both );
$f11_roster = WPCPM_Roster_Index::option_name( SCHOOL_B );
$f11_e      = 'recMENTORE0000001';
$f11_f      = 'recMENTORF0000001';

// Mentor E's record renamed: the two cards that name E, and Student E's roster row, differ on the name alone.
rec_set( $ids['mr_e'], WPCPM_Mentor_Records::FIELDS['name'], 'Mentor E Renamed' );
$report = probe();
ck(
	'F11 ruling 1: a card whose two sides name one mentor record keeps both record IDs on each of its mentor answers',
	array( keys_of( $report, 'student:15' ), keys_of( $report, 'student:17' ) ),
	array( array( 'mentor.name' => array( 'copies' => $f11_e, 'record' => $f11_e ) ), array( 'mentor.name' => array( 'copies' => $f11_e, 'record' => $f11_e ) ) )
);
ck(
	'F11 ruling 1: a roster row\'s mentor_name keeps today\'s row\'s mentor key (by the account\'s card and Mentor E\'s list), the paired enrollment\'s mentor key and that enrollment\'s key',
	keys_of( $report, 'institution:' . SCHOOL_B ),
	array( 'mentor_name:recSTUDENTE000001' => array( 'copies' => $f11_e, 'record' => $f11_e, 'enrollment' => 'recREPORTE0000001' ) )
);
// Student E's Students Reports row on Mentor F's list too: two mentors' keys tie it, so today's row is tied to neither.
$GLOBALS['umeta'][26]['wpcpm_mentees'][] = $mentee_of( $program_e );
ck(
	'F11 ruling 1: a Students Reports row that two mentors\' keys tie leaves today\'s row with no key',
	keys_of( probe(), 'institution:' . SCHOOL_B ),
	array( 'mentor_name:recSTUDENTE000001' => array( 'copies' => '', 'record' => $f11_e, 'enrollment' => 'recREPORTE0000001' ) )
);
$ids = fresh_site();
fill_ran( $both );

// Student G's mentor and start moved in the record: the card's sides name two mentor records.
rec_set( $ids['e_g'], WPCPM_Enrollments::META_MENTOR, $f11_f );
rec_set( $ids['e_g'], WPCPM_Enrollments::META_START, '2025-10-01' );
$f11_two = array( 'copies' => $f11_e, 'record' => $f11_f );
ck(
	'F11 ruling 1: a card whose sides name two mentor records keeps the two IDs on each mentor answer, and no other answer carries keys',
	keys_of( probe(), 'student:17' ),
	array( 'start' => null, 'mentor.record_id' => $f11_two, 'mentor.name' => $f11_two, 'mentor.email' => $f11_two, 'mentor.username' => $f11_two )
);
$ids = fresh_site();
fill_ran( $both );

// Two mentors of one name: Mentor F's record named as Mentor E's is.
rec_set( $ids['mr_f'], WPCPM_Mentor_Records::FIELDS['name'], 'Mentor E' );
ck(
	'F11 ruling 4: when two mentors share one name, the record side\'s key is the paired enrollment\'s mentor, not the mentor the name matches',
	keys_of( probe(), 'institution:' . SCHOOL_B ),
	array( 'mentor_name:recSTUDENTF000001' => array( 'copies' => $f11_f, 'record' => $f11_f, 'enrollment' => 'enrSTUDENTF000001' ) )
);
$ids = fresh_site();
fill_ran( $both );

// Student H, with no account: one Students row, graduated with Mentor E and now enrolled with Mentor F. Today's row
// names the second Students Reports row, which Mentor F's list names; no card names a key.
$GLOBALS['opts'][ $f11_roster ]['rows']['recSTUDENTH000001'] = array_replace( $roster_of( $program_f, 'recSTUDENTH000001', 0, 'Mentor F on Airtable' ), array( 'name' => 'Student H', 'email' => 'student.h@example.test', 'email_key' => 'student.h@example.test', 'username' => 'studenth', 'reports' => array( 'recREPORTH0000002' ) ) );
$f11_h1 = rec_enrollment( 0, array( 'key' => 'recREPORTH0000001', 'name' => 'Student H', 'email' => 'student.h@example.test', 'username' => 'studenth', 'track' => 'design', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => SCHOOL_B, 'mentor' => $f11_e, 'start' => '2025-10-01' ), array( 'students' => 'recSTUDENTH000001', 'reports' => 'recREPORTH0000001' ) );
rec_enrollment( 0, array( 'key' => 'recREPORTH0000002', 'name' => 'Student H', 'email' => 'student.h@example.test', 'username' => 'studenth', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => SCHOOL_B, 'mentor' => $f11_f, 'start' => '2026-10-01' ), array( 'students' => 'recSTUDENTH000001', 'reports' => 'recREPORTH0000002' ) );
$GLOBALS['umeta'][26]['wpcpm_mentees'][] = array_replace( $mentee_of( $program_f ), array( 'record_id' => 'recREPORTH0000002', 'name' => 'Student H', 'email' => 'student.h@example.test' ) );
$f11_two_mentors = keys_of( probe(), 'institution:' . SCHOOL_B );
rec_set( $f11_h1, WPCPM_Enrollments::META_MENTOR, $f11_f );
$f11_one_mentor = keys_of( probe(), 'institution:' . SCHOOL_B );
// The students sync writes a card's mentor name and a roster row's from one read of the mentor: Student F's card names
// Mentor F as Student H's roster row does.
$GLOBALS['umeta'][16]['wpcpm_student_mentor']['name'] = 'Mentor F on Airtable';
$f11_carded = keys_of( probe(), 'institution:' . SCHOOL_B );
ck(
	'F11 ruling 2: today\'s row tied by a mentors list alone keeps no key while the Students row\'s enrollments name two mentors, and the list\'s mentor once they name one and a card of that mentor carries the row\'s name',
	array( array_key_exists( 'mentor_name:recSTUDENTH000001', $f11_two_mentors ) ? $f11_two_mentors['mentor_name:recSTUDENTH000001'] : 'no answer', array_key_exists( 'mentor_name:recSTUDENTH000001', $f11_carded ) ? $f11_carded['mentor_name:recSTUDENTH000001'] : 'no answer' ),
	array( array( 'copies' => '', 'record' => $f11_f, 'enrollment' => 'recREPORTH0000002' ), array( 'copies' => $f11_f, 'record' => $f11_f, 'enrollment' => 'recREPORTH0000002' ) )
);
ck(
	'F11 look N1: a key a mentors list alone ties stands only when a card of that key carries the row\'s mentor name: with no such card, today\'s row keeps no key',
	array_key_exists( 'mentor_name:recSTUDENTH000001', $f11_one_mentor ) ? $f11_one_mentor['mentor_name:recSTUDENTH000001'] : 'no answer',
	array( 'copies' => '', 'record' => $f11_f, 'enrollment' => 'recREPORTH0000002' )
);
$ids = fresh_site();
fill_ran( $both );

echo "\n=== Its queries (item 113) ===\n";

ck( 'the agreeing site of three students, two mentors and one school: post queries, user queries, option reads (round 1: no heal(), no profile cache)', $cost, array( 12, 3, 27 ) );

echo "\n=== The source ===\n";

$src  = (string) file_get_contents( $class_file );
$dash = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-dashboard.php' );
ck( 'the one write is the report option: no user meta, post, roster, view or setting writer, no email, no Airtable', array( preg_match_all( '/\b(update|add|delete)_option\s*\(/', $src ), 1 === preg_match( '/update_option\(\s*self::OPT\s*,\s*\$report\s*,\s*false\s*\)/', $src ), preg_match( '/\b(update|add|delete)_(user|post)_meta\s*\(|wp_(insert|update|delete)_post\s*\(|wp_mail\s*\(|WPCPM_Airtable|write_(list|rosters|mentees|account_keys|directory)\s*\(|WPCPM_Settings::(set|update)/', $src ) ), array( 1, true, 0 ) );
ck( 'never the reader\'s two counts against each other (item 113)', preg_match( '/counts_by_(state|status)\s*\(/', $src ), 0 );
ck( 'no internal constant is public but OPT', preg_match_all( '/^\s*const\s+(?!OPT\b)\w+/m', $src ), 0 );
ck( 'no em dash or en dash in the class or this suite', preg_match( '/\x{2014}|\x{2013}/u', $src . (string) file_get_contents( __FILE__ ) ), 0 );
ck( 'the move card is handed WPCPM_People_Parity::read() when the class is loaded, else array()', array( 1 === preg_match( '/WPCPM_People_Move_Card::render\(\s*class_exists\(\s*\'WPCPM_People_Parity\'\s*\)\s*\?\s*WPCPM_People_Parity::read\(\)\s*:\s*array\(\)\s*\)/', $dash ), false !== strpos( $dash, 'Plan task A19 passes' ) ), array( true, false ) );
$reflection = new ReflectionClass( 'WPCPM_People_Parity' );
$public     = array_map( static function ( $m ) { return $m->getName(); }, array_filter( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ), static function ( $m ) { return $m->isStatic(); } ) );
sort( $public );
ck( 'the typo of the first round is gone', false !== strpos( $src, 'disagreing' ), false );
ck( 'the public face is 4.11\'s seven static methods', $public, array( 'blocking', 'build', 'command', 'good_to_know', 'lines', 'read', 'save' ) );

echo "\n=== Never written back once deleted 30 days after the switch (owner, 16 Dec 2026) ===\n";
// Loaded here, after every check above, when it is there: the checks below fail, and none dies, on a tree without it.
$retention_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php';
if ( file_exists( $retention_file ) ) {
	require_once $retention_file;
}
// The object cache, as far as a read past the request's copies lets one go: each key let go is kept.
$GLOBALS['cache_deletes'] = array();
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) { $GLOBALS['cache_deletes'][] = $group . ':' . $key; return true; }
}
if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $found = false; return false; }
}
if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { return true; }
}
$kept_report = array(
	'built'    => 1797000000,
	'fill'     => array( 'started' => 1796999900, 'finished' => 1796999990, 'groups' => array( 'students' ), 'complete' => true ),
	'compared' => array( 'students' ),
	'parts'    => array( 'students' => array( 'problems' => array( array( 'case' => 'no_account', 'blocks' => true, 'who' => 'Zofia Wymyślona, zofia.wymyslona@example.org', 'records' => array( 'recINVENTEDZW0001' ), 'note' => '' ) ) ) ),
	'files'    => array(),
);
$switched = array();
foreach ( range( 1, 8 ) as $n ) {
	$switched[ $n ] = array( 'at' => time() - 31 * DAY_IN_SECONDS + $n * 60, 'by' => 3, 'facts' => array() );
}
$gone = array_replace( $switched, array( 'parity' => array( 'deleted' => time() - DAY_IN_SECONDS, 'built' => 1796000000, 'counts' => array( 'persons' => 2 ) ) ) );
// The site keeps the record: the deletion holds only then (fix 3 of the look).
$GLOBALS['opts']['wpcpm_settings'] = array_merge( isset( $GLOBALS['opts']['wpcpm_settings'] ) && is_array( $GLOBALS['opts']['wpcpm_settings'] ) ? $GLOBALS['opts']['wpcpm_settings'] : array(), array( 'people_on_site' => true ) );

unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ] );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = $gone;
$GLOBALS['writes']                            = array();
$GLOBALS['oreads']                            = array();
$refused                                      = WPCPM_People_Parity::save( $kept_report );
$refused_reads                                = array( $GLOBALS['cache_deletes'], $GLOBALS['oreads'] );
ck( 'item 3: once the switch\'s record holds the deletion, save() answers false and writes nothing, so the comparison stays deleted',
	array( $refused, $GLOBALS['writes'], array_key_exists( WPCPM_People_Parity::OPT, $GLOBALS['opts'] ), WPCPM_People_Parity::read() ),
	array( false, array(), false, array() ) );
ck( 'item 3: and it reads the setting and the switch\'s record past the request\'s copies, so a long fill that read them early cannot write it back',
	$refused_reads,
	array( array( 'options:wpcpm_settings', 'options:wpcpm_people_switch_steps' ), array( 'wpcpm_settings', 'wpcpm_people_switch_steps' ) ) );
ck( 'item 3: the switch\'s record is left as it was', $GLOBALS['opts']['wpcpm_people_switch_steps'], $gone );

$GLOBALS['opts']['wpcpm_people_switch_steps'] = $switched;
$GLOBALS['writes']                            = array();
ck( 'item 3: before the deletion, in the 30 days, save() writes as before',
	array( WPCPM_People_Parity::save( $kept_report ), $GLOBALS['writes'], ( WPCPM_People_Parity::read()['built'] ?? 0 ) ),
	array( true, array( array( 'update_option', WPCPM_People_Parity::OPT ) ), 1797000000 ) );

unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ] );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = array( 'earlier' => array( array( 'at' => time() - 2 * DAY_IN_SECONDS, 'by' => 3, 'back' => array(), 'steps' => $gone ) ) );
$GLOBALS['writes']                            = array();
ck( 'item 3: a sitting a way back set aside with its deletion holds back nothing: the next sitting\'s fills save again',
	array( WPCPM_People_Parity::save( $kept_report ), $GLOBALS['writes'] ),
	array( true, array( array( 'update_option', WPCPM_People_Parity::OPT ) ) ) );

// Fix 3 of the look: while the site does not keep the record, the deletion holds nothing back. A way back cut short
// (its marker kept, the sitting not yet set aside) and the setting turned off outside the switch read Airtable again,
// so a fill's comparison is saved and the command reads as before the switch; on again in that sitting, it holds again.
$GLOBALS['opts']['wpcpm_settings']['people_on_site'] = false;
foreach ( array(
	'a way back cut short after the deletion, its marker kept'     => $gone + array( 'back' => array( 'at' => time() - 600, 'by' => 3, 'kept' => 0 ) ),
	'no way back begun after the deletion'                         => $gone,
) as $cut_label => $cut_record ) {
	unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ] );
	$GLOBALS['opts']['wpcpm_people_switch_steps'] = $cut_record;
	$GLOBALS['writes']                            = array();
	$GLOBALS['cli']                               = array();
	WPCPM_People_Parity::command( array(), array() );
	ck( 'fix 3: ' . $cut_label . ', the setting off: save() saves again, people_parity says no report is stored, and the record is left as it was',
		array( WPCPM_People_Parity::save( $kept_report ), $GLOBALS['writes'], array_column( $GLOBALS['cli'], 1 ), $GLOBALS['opts']['wpcpm_people_switch_steps'] === $cut_record ),
		array( true, array( array( 'update_option', WPCPM_People_Parity::OPT ) ), array( 'No report of differences is stored yet: a fill builds one when it finishes. Run wp wpcredits people_fill to fill the record now.' ), true ) );
}
$GLOBALS['opts']['wpcpm_settings']['people_on_site'] = true;
$GLOBALS['writes']                                   = array();
ck( 'fix 3: turned on again in the sitting that was deleted, save() refuses again and writes nothing',
	array( WPCPM_People_Parity::save( array_replace( $kept_report, array( 'built' => 1797000002 ) ) ), $GLOBALS['writes'] ),
	array( false, array() ) );
unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ] );

$GLOBALS['opts']['wpcpm_people_switch_steps'] = 'not a record';
ck( 'item 3: a switch\'s record that is no array holds no deletion', WPCPM_People_Parity::save( array_replace( $kept_report, array( 'built' => 1797000001 ) ) ), true );
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'] );

// Fix 2 of the look: `wp wpcredits people_parity` once the comparison was deleted after the switch, on a site that keeps
// the record: when it was deleted, in UTC, in one sentence that asks for no fill; with --counts, the counts kept.
$GLOBALS['opts']['wpcpm_settings'] = array_merge( isset( $GLOBALS['opts']['wpcpm_settings'] ) && is_array( $GLOBALS['opts']['wpcpm_settings'] ) ? $GLOBALS['opts']['wpcpm_settings'] : array(), array( 'people_on_site' => true ) );
unset( $GLOBALS['opts'][ WPCPM_People_Parity::OPT ] );
$gone_counts = array( 'persons' => 2, 'students_rows' => 3, 'by_state' => array( 'enrolled' => 1, 'graduated' => 1 ), 'by_case' => array( 'no_account' => array( 'blocking' => 1, 'good_to_know' => 0 ) ) );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = array_replace( $switched, array( 'parity' => array( 'deleted' => gmmktime( 3, 10, 0, 1, 25, 2027 ), 'built' => 1796000000, 'counts' => $gone_counts ) ) );
$gone_line         = 'The saved comparison was deleted on Monday 25 January 2027, 03:10 UTC, once 30 days had passed since the switch, as planned.';
$GLOBALS['cli']    = array();
$GLOBALS['writes'] = array();
WPCPM_People_Parity::command( array(), array() );
ck( 'fix 2: once the comparison was deleted after the switch, people_parity says when, in UTC, in one sentence that asks for no fill, and writes nothing',
	array( $GLOBALS['cli'], $GLOBALS['writes'] ),
	array( array( array( 'log', $gone_line ) ), array() ) );
$GLOBALS['cli'] = array();
WPCPM_People_Parity::command( array(), array( 'counts' => true ) );
ck( 'fix 2: with --counts, that sentence, then the counts the switch\'s record kept, each line as the report\'s counts print it',
	array_column( $GLOBALS['cli'], 1 ),
	array_merge( array( $gone_line ), array_slice( WPCPM_People_Parity::lines( array( 'counts' => $gone_counts ), true ), 5, -1 ) ) );
$gone_src = file_exists( $retention_file ) ? (string) file_get_contents( $retention_file ) : '';
ck( 'fix 2: the sentence holds no dash, and the deletion\'s class says it in the plugin\'s text domain', array( preg_match( '/\x{2014}|\x{2013}|-/u', $gone_line ), false !== strpos( $gone_src, "'The saved comparison was deleted on %s, once 30 days had passed since the switch, as planned.', 'wpcredits-program-manager'" ) ), array( 0, true ) );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = $switched;
$GLOBALS['cli']                               = array();
WPCPM_People_Parity::command( array(), array() );
ck( 'fix 2: in the 30 days, with no report stored, it says no report is stored, as before', array_column( $GLOBALS['cli'], 1 ), array( 'No report of differences is stored yet: a fill builds one when it finishes. Run wp wpcredits people_fill to fill the record now.' ) );
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'] );

$fill_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php' );
ck( 'item 3: the fill reads save()\'s answer as a failed build only while the comparison was not deleted, so a save the deletion refuses changes nothing else of its run (bin/test-people-fill.php runs both)',
	array( substr_count( $fill_src, 'WPCPM_People_Parity::save(' ), 1 === preg_match( '/! WPCPM_People_Parity::save\( WPCPM_People_Parity::build\( \$report \) \) && ! self::comparison_deleted\(\) \)/', $fill_src ), 1 === preg_match( '/WPCPM_People_Parity_Retention::deleted\( true \) > 0/', $fill_src ) ),
	array( 1, true, true ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
