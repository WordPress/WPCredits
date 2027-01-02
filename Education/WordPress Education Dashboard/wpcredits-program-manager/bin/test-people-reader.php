<?php
/**
 * WPCPM_People: the one reader of students and mentors, and the five old getters that ask it first (task A9).
 *
 * What each block pins, and why:
 *
 * - **The doors answer what they answered.** `WPCPM_Students_Sync::get_program()`, `::get_mentor()`,
 *   `::user_for_record()`, `::counts_by_status()` and `WPCPM_Mentors_Dashboard::get_mentees()` are read on every
 *   dashboard of the live site. Their answers on the stand-in site below were printed from the getters as they
 *   were before the change, and are written here as literals. They hold with the class loaded, and in a second
 *   process of this suite that leaves `class-wpcpm-people.php` out (`--without-people`), as the 33 suites that load
 *   the students sync or the mentors dashboard on their own do.
 * - **The request cache.** `counts_by_status()` walks the accounts once a request, whoever asks: the door, the
 *   copy reader, the reader's own method and `count_on_status()` share it.
 * - **The copies branch.** With the setting off (absent, or false) every method of `WPCPM_People` answers the copy
 *   reader's answer, or what 4.7 builds from it. The record (below) is seeded before every check, and disagrees
 *   with the copies on purpose, so each copies check runs beside it and a method given no source is shown to
 *   answer the copies and not the record.
 * - **The record branch (A10).** Each method given `record` answers from the enrollments and the mentor records
 *   through the views' builders: the program row and the card from `account_keys_for()`, a mentor's list from
 *   `mentees_for()` for an active record only (item 85), the roster from `roster_rows_for()`, the enrollments in
 *   their order with what release 1 holds back taken out (the accessibility needs, the sealed code, the reason
 *   but at Dropped out), `is_student()` and `is_mentor()` from the record alone (each with the accounts for which
 *   today's copies answer otherwise), the mentors in `all()`'s shape, the counts from the list view. The queries
 *   of each answer are pinned, and a list's do not grow with its rows (items 44 and 88).
 * - **The agreement case.** A record built to agree with copies written in the syncs' full shapes: each method's
 *   two answers are equal (the mentors and the enrollments on the fields A19 compares, item 68); then one
 *   enrollment's mentor is changed in the record only, and the answers differ by exactly that.
 * - **The public face** is plan 4.7's, read by reflection.
 * - **No loop.** Read off the files: each door is the guarded call, no copy reader names `WPCPM_People`, and the
 *   reader calls the copy readers and the record's readers, never a door or a writer.
 *
 * Run from the plugin root:  php bin/test-people-reader.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

// The second process: the same site and the same literals, with the reader's class left out.
$without_people = in_array( '--without-people', isset( $argv ) ? (array) $argv : array(), true );

// ---- The stand-in site (the suite's own) --------------------------------------------------

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']    = array();
$GLOBALS['umeta']   = array();
$GLOBALS['users']   = array();
$GLOBALS['queries'] = array();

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
function is_email( $s ) { return false !== strpos( (string) $s, '@' ); }
$GLOBALS['option_reads'] = array();
function get_option( $key, $fallback = false ) { $GLOBALS['option_reads'][ $key ] = ( $GLOBALS['option_reads'][ $key ] ?? 0 ) + 1; return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && $user->user_email === $value ) || ( 'login' === $field && $user->user_login === $value ) ) {
			return $user;
		}
	}
	return false;
}
function wp_get_current_user() { return isset( $GLOBALS['current'] ) ? $GLOBALS['current'] : new WP_User( 0 ); }
function get_current_user_id() { return wp_get_current_user()->ID; }

/**
 * The users query, for the arguments the five getters and the copies branch send: a meta key with a value, a meta
 * key that exists, a role; `number`, `fields` (`ID` answers `stdClass` rows, as this program's site has), and the
 * display name order. Every query is recorded, so a suite can count the walks.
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

/** How many queries walked every account that holds a program row. */
function program_walks() {
	return count(
		array_filter(
			$GLOBALS['queries'],
			static function ( $args ) {
				return isset( $args['meta_query'][0]['key'] ) && 'wpcpm_student_program' === $args['meta_query'][0]['key'];
			}
		)
	);
}

// ---- The record's stand-ins (task A10) ------------------------------------------------------
//
// The posts and their meta, as the views suite keeps them: `$GLOBALS['posts']` (objects keyed by ID) and
// `$GLOBALS['pmeta']` (`[ $id ][ $key ] = list of rows`). Every scalar comes back from post meta as a string, as core
// gives it (plan section 11, item 18). The query drops a status nobody registered, as WP_Query does (item 32), and
// records every call in `$GLOBALS['pqueries']`, so a check can count the queries a record answer makes. The posts
// group's last-changed value moves on every edit of the tables, as core moves it on a write (item 88).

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

// The object cache as far as the settings' copies go: what was dropped, and the lists held by group.
$GLOBALS['cache_dropped'] = array();
$GLOBALS['cached']        = array();
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['cache_dropped'][] = $group . ':' . $key; unset( $GLOBALS['cached'][ $group ][ $key ] ); return true; }
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { return $GLOBALS['cached'][ $group ][ $key ] ?? false; }
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { $GLOBALS['cache_set'][] = $group . ':' . $key; $GLOBALS['cached'][ $group ][ $key ] = $value; return true; }
function wp_cache_get_last_changed( $group ) { return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1'; }
function posts_changed() { ++$GLOBALS['last_changed']; }
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $terms = true, $meta = true ) { $GLOBALS['meta_primed'][] = array( $ids, $meta ); }
function get_transient( $name ) { return false; }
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
		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) ) {
			$match = false;
			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				// The database compares a meta value without regard to letter case.
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) ) ) {
					$match = true;
				}
			}
			if ( ! $match ) {
				continue;
			}
		}
		foreach ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() as $clause ) {
			$have = array_map( 'strtolower', array_filter( get_post_meta( $post->ID, $clause['key'], false ), 'is_scalar' ) );
			if ( array() === array_intersect( $have, array_map( 'strtolower', (array) $clause['value'] ) ) ) {
				continue 2;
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

/** How many post queries were made since the last call. */
function post_queries_since() {
	$made                  = count( $GLOBALS['pqueries'] );
	$GLOBALS['pqueries']   = array();
	return $made;
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

// The removed status is registered by its real call, as `init` does.
WPCPM_Enrollments::register_post_status();

wpcpm_seed_compiled_options( $GLOBALS['opts'] );

// School A, Mentor A and B, Student A, B and C. No real person's or school's name.
$school_a = 'recSCHOOLA0000001';
$GLOBALS['users'] = array(
	11 => new WP_User( 11, 'Student A', 'student.a@example.test', array( 'wpcpm_student' ) ),
	12 => new WP_User( 12, 'Student B', 'Student.B@example.test', array( 'subscriber' ) ),
	13 => new WP_User( 13, 'Student C', 'student.c@example.test', array( 'wpcpm_student' ) ),
	21 => new WP_User( 21, 'Mentor A', 'Mentor.A@example.test', array( 'wpcpm_mentor' ) ),
	22 => new WP_User( 22, 'Mentor B', 'mentor.b@example.test', array( 'subscriber' ) ),
	30 => new WP_User( 30, 'Mentor C', 'mentor.c@example.test', array( 'wpcpm_mentor' ) ),
);

// Student A: on a track, a mentor, and an accessibility need only the mentor's copy holds (heal() fills it).
$GLOBALS['umeta'][11] = array(
	'wpcpm_student_record_id'   => 'recSTUDENTA000001',
	'wpcpm_student_program'     => array(
		'record_id'      => 'recREPORTA0000001',
		'name'           => 'Student A',
		'email'          => 'student.a@example.test',
		'program'        => 'Designer Track',
		'field_of_study' => 'Design',
		'accessibility'  => '',
		'hours'          => '12',
		'institution'    => 'School A',
	),
	'wpcpm_student_mentor'      => array(
		'record_id' => 'recMENTORA0000001',
		'name'      => 'Mentor A',
		'email'     => 'mentor.a@example.test',
	),
	'wpcpm_student_institution' => $school_a,
);

// Student B: linked by the record alone (no role), paused, no mentor card; a mentor card that is no array.
$GLOBALS['umeta'][12] = array(
	'wpcpm_student_record_id' => ' recSTUDENTB000001 ',
	'wpcpm_student_program'   => array(
		'record_id'      => 'recREPORTB0000001',
		'program'        => 'Paused',
		'field_of_study' => '',
		'accessibility'  => '',
	),
	'wpcpm_student_mentor'    => 'not a card',
);

// Student C: the role, no record, and a program row with no status (counted by nobody), never synced.
$GLOBALS['umeta'][13] = array(
	'wpcpm_student_program' => array(
		'record_id' => '',
		'program'   => '',
	),
);

// Mentor A: the role, active, two mentees. Mentor B: no role, linked, inactive, a mentee list that is no array.
// Mentor C: the role and nothing else.
$GLOBALS['umeta'][21] = array(
	'wpcpm_mentor_record_id' => 'recMENTORA0000001',
	'wpcpm_mentor_active'    => '1',
	'wpcpm_mentees'          => array(
		array(
			'record_id'     => 'recSTUDENTA000001',
			'name'          => 'Student A',
			'status'        => 'Designer Track',
			'accessibility' => 'Captions',
			'field_of_study' => 'Graphic design',
		),
		array(
			'record_id' => 'recSTUDENTB000001',
			'name'      => 'Student B',
			'status'    => 'Paused',
		),
	),
	'wpcpm_mentee_count'     => '2',
);
$GLOBALS['umeta'][22] = array(
	'wpcpm_mentor_record_id' => 'recMENTORB0000001',
	'wpcpm_mentor_active'    => '0',
	'wpcpm_mentees'          => 'not a list',
);

// School A's roster.
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $school_a ) ] = array(
	'v'    => WPCPM_Roster_Index::VERSION,
	'read' => 1764000000,
	'rows' => array(
		'recSTUDENTA000001' => array( 'record_id' => 'recSTUDENTA000001', 'name' => 'Student A', 'status' => 'Designer Track' ),
	),
);

// ---- The record (task A10), seeded before any check, so every copies check runs beside it ----------------

/**
 * Put a post and its meta straight into the stand-in's tables.
 *
 * @param string $type   Post type.
 * @param string $status Post status.
 * @param string $title  Title: the key.
 * @param int    $author The author.
 * @param array  $meta   Meta key => one value, or => a list of rows for a key named in `$rows`.
 * @param array  $rows   Meta keys whose value is a list of rows.
 * @return int The post ID.
 */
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

/**
 * An enrollment as the fill leaves it.
 *
 * @param int    $author   The account, 0 for a person held by address.
 * @param array  $fields   Field names of `WPCPM_Enrollments::FIELDS`.
 * @param array  $airtable `students` and `reports` record IDs.
 * @param string $status   Post status.
 * @return int
 */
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

/**
 * A mentor record as the fill leaves it.
 *
 * @param int    $author The account.
 * @param array  $fields Field names of `WPCPM_Mentor_Records::FIELDS`.
 * @param string $status Post status.
 * @return int
 */
function rec_mentor( $author, array $fields, $status = 'private' ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] = $value;
	}

	return rec_post( WPCPM_Mentor_Records::POST_TYPE, $status, $fields['key'], $author, $meta );
}

/** Edit one meta value of a post in place, as a write would, and move the posts group's last-changed value. */
function rec_set( $post_id, $meta_key, $value ) {
	$GLOBALS['pmeta'][ $post_id ][ $meta_key ] = array( $value );
	posts_changed();
}

// The accounts only the record speaks of. None holds a program row or a mentor record ID, so no copies answer of A9's
// changes: Student G (three closed enrollments and a current one), Student H (two current ones, no role, no stamp:
// a registered student), Student J (the role and a stamp, only a Dropped out enrollment), Student M (a graduate, no
// role, no stamp) and Mentor R (a removed mentor record).
$GLOBALS['users'][17] = new WP_User( 17, 'Student G', 'student.g@example.test', array( 'wpcpm_student' ) );
$GLOBALS['users'][18] = new WP_User( 18, 'Student J', 'student.j@example.test', array( 'wpcpm_student' ) );
$GLOBALS['users'][19] = new WP_User( 19, 'Student H', 'student.h@example.test', array( 'subscriber' ) );
$GLOBALS['users'][20] = new WP_User( 20, 'Student M', 'student.m@example.test', array( 'subscriber' ) );
$GLOBALS['users'][31] = new WP_User( 31, 'Mentor R', 'mentor.r@example.test', array( 'subscriber' ) );
$GLOBALS['users'][32] = new WP_User( 32, 'Mentor N', 'mentor.n@example.test', array( 'subscriber' ) );
$GLOBALS['umeta'][18] = array( 'wpcpm_student_record_id' => 'recSTUDENTJ000001' );

$sealed_marker = 'SEALED-VALUE-1';
$access_marker = 'Accessibility disclosure of Student A';
$reason_kept   = 'Moved to another program';
$reason_held   = 'A reason only the record keeps';

$mr_a = rec_mentor( 21, array( 'key' => 'recMENTORA0000001', 'state' => 'active', 'name' => 'Mentor A', 'email' => 'mentor.a@example.test', 'profile' => 'mentor-one', 'country' => 'Country A', 'since' => '2025-01-01' ) );
$mr_b = rec_mentor( 22, array( 'key' => 'recMENTORB0000001', 'state' => 'inactive', 'name' => 'Mentor B', 'email' => 'mentor.b@example.test', 'since' => '2024-05-01' ) );
// Mentor N: an active record on an account with neither the role nor a stamp, so the copies know nothing of it.
$mr_n = rec_mentor( 32, array( 'key' => 'recMENTORN0000001', 'state' => 'active', 'name' => 'Mentor N', 'email' => 'mentor.n@example.test', 'since' => '2026-01-01' ) );
$mr_r = rec_mentor( 31, array( 'key' => 'recMENTORR0000001', 'state' => 'active', 'name' => 'Mentor R', 'email' => 'mentor.r@example.test' ), WPCPM_People_Keys::STATUS_REMOVED );

// Student A: enrolled, Mentor A, School A; reopened once, so a reason is kept on the record, and an accessibility
// disclosure the record holds (release 1 writes none; it is here to prove no answer carries it).
$e_a = rec_enrollment(
	11,
	array( 'key' => 'recREPORTA0000001', 'name' => 'Student A', 'email' => 'student.a@example.test', 'username' => 'studenta', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => $school_a, 'mentor' => 'recMENTORA0000001', 'start' => '2026-09-01', 'end' => '2027-01-31', 'hours' => '12', 'access' => $access_marker, 'reason' => $reason_held, 'source' => array( 'hash' => str_repeat( 'b', 64 ), 'at' => 1764000000 ) ),
	array( 'students' => 'recSTUDENTA000001', 'reports' => 'recREPORTA0000001' )
);
// Student B: paused, Mentor A, no school.
$e_b = rec_enrollment(
	12,
	array( 'key' => 'recREPORTB0000001', 'name' => 'Student B', 'email' => 'student.b@example.test', 'status' => 'Paused', 'state' => 'paused', 'current' => '1', 'mentor' => 'recMENTORA0000001', 'start' => '2026-03-01' ),
	array( 'students' => 'recSTUDENTB000001', 'reports' => 'recREPORTB0000001' )
);
// Student G: dropped out (with a reason), graduated (with a sealed code), enrolled now on the oldest start date, and
// dropped out again with no start date. The first two on inactive Mentor B's list.
$e_g1 = rec_enrollment( 17, array( 'key' => 'recREPORTG0000001', 'name' => 'Student G', 'email' => 'student.g@example.test', 'track' => 'dev', 'status' => 'Dropped out', 'state' => 'dropped_out', 'closed_from' => 'enrolled', 'reason' => $reason_kept, 'mentor' => 'recMENTORB0000001', 'start' => '2025-01-10' ) );
$e_g2 = rec_enrollment( 17, array( 'key' => 'recREPORTG0000002', 'name' => 'Student G', 'email' => 'student.g@example.test', 'track' => 'dev', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'mentor' => 'recMENTORB0000001', 'start' => '2025-09-01', 'reason' => $reason_held, 'graduation' => array( 'date' => '2026-06-30', 'code_date' => '2026-06-30', 'code' => $sealed_marker ) ) );
$e_g3 = rec_enrollment( 17, array( 'key' => 'recREPORTG0000003', 'name' => 'Student G', 'email' => 'student.g@example.test', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'current' => '1', 'mentor' => 'recMENTORB0000001', 'start' => '2024-02-01' ) );
$e_g4 = rec_enrollment( 17, array( 'key' => 'recREPORTG0000004', 'name' => 'Student G', 'email' => 'student.g@example.test', 'status' => 'Dropped out', 'state' => 'dropped_out', 'closed_from' => 'registered', 'reason' => $reason_kept ) );
// Student G again: a second Dropped out enrollment on the first one's start date, made later under a smaller key. Two
// enrollments of one start date are ordered by the greater key, as the views' `newest()` orders them.
$e_g0 = rec_enrollment( 17, array( 'key' => 'recREPORTG0000000', 'name' => 'Student G', 'email' => 'student.g@example.test', 'track' => 'dev', 'status' => 'Dropped out', 'state' => 'dropped_out', 'closed_from' => 'enrolled', 'reason' => $reason_kept, 'start' => '2025-01-10' ) );
// Student H: two current enrollments, which no writer allows: both listed, the newer first.
$e_h1 = rec_enrollment( 19, array( 'key' => 'recREPORTH0000001', 'name' => 'Student H', 'email' => 'student.h@example.test', 'status' => '', 'state' => 'registered', 'current' => '1', 'start' => '2026-01-01' ) );
$e_h2 = rec_enrollment( 19, array( 'key' => 'recREPORTH0000002', 'name' => 'Student H', 'email' => 'student.h@example.test', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'mentor' => 'recMENTORN0000001', 'start' => '2026-02-01' ) );
// Student J: only Dropped out. Student M: only Graduated.
$e_j = rec_enrollment( 18, array( 'key' => 'recREPORTJ0000001', 'name' => 'Student J', 'email' => 'student.j@example.test', 'status' => 'Dropped out', 'state' => 'dropped_out', 'closed_from' => 'enrolled', 'start' => '2025-03-01' ), array( 'students' => 'recSTUDENTJ000001' ) );
$e_m = rec_enrollment( 20, array( 'key' => 'recREPORTM0000001', 'name' => 'Student M', 'email' => 'student.m@example.test', 'track' => 'design', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'start' => '2025-02-01' ) );
// Student K, held by address (no account); Student L, whose author is an account that is gone (item 38).
$e_k = rec_enrollment( 0, array( 'key' => 'recREPORTK0000001', 'name' => 'Student K', 'email' => 'student.k@example.test', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => 'recSCHOOLC0000001', 'start' => '2026-09-01' ), array( 'students' => 'recSTUDENTK000001' ) );
$e_l = rec_enrollment( 98, array( 'key' => 'recREPORTL0000001', 'name' => 'Student L', 'email' => 'student.l@example.test', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ) );
// A removed enrollment of Student A's account: in no answer.
$e_r = rec_enrollment( 11, array( 'key' => 'recREPORTR0000001', 'name' => 'Student A', 'email' => 'student.a@example.test', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'start' => '2027-01-01' ), array(), WPCPM_People_Keys::STATUS_REMOVED );

if ( ! $without_people ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
}

$fails = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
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

/** An account's ID, or what was answered in its place. */
function user_id_of( $user ) {
	return $user instanceof WP_User ? $user->ID : $user;
}

echo $without_people ? "=== The doors, with WPCPM_People left out ===\n" : "=== The doors, with WPCPM_People loaded ===\n";

ck( $without_people ? 'WPCPM_People is not loaded in this process' : 'WPCPM_People is loaded in this process', class_exists( 'WPCPM_People' ), ! $without_people );

// The literals below were printed from the five getters as they were before the doors (head 7754943f), on this
// site, and pasted here unchanged.
$program_a = array(
	'record_id'      => 'recREPORTA0000001',
	'name'           => 'Student A',
	'email'          => 'student.a@example.test',
	'program'        => 'Designer Track',
	'field_of_study' => 'Design',
	'accessibility'  => 'Captions',
	'hours'          => '12',
	'institution'    => 'School A',
);
$program_b = array(
	'record_id'      => 'recREPORTB0000001',
	'program'        => 'Paused',
	'field_of_study' => '',
	'accessibility'  => '',
);
$program_c = array(
	'record_id' => '',
	'program'   => '',
);
$mentor_a_card = array(
	'record_id' => 'recMENTORA0000001',
	'name'      => 'Mentor A',
	'email'     => 'mentor.a@example.test',
);
$mentees_a = array(
	array(
		'record_id'      => 'recSTUDENTA000001',
		'name'           => 'Student A',
		'status'         => 'Designer Track',
		'accessibility'  => 'Captions',
		'field_of_study' => 'Graphic design',
	),
	array(
		'record_id' => 'recSTUDENTB000001',
		'name'      => 'Student B',
		'status'    => 'Paused',
	),
);
$counts = array(
	'Designer Track' => 1,
	'Paused'         => 1,
);

$walks = program_walks();
ck( 'counts_by_status() counts each status a program row holds once, the empty one by none', WPCPM_Students_Sync::counts_by_status(), $counts );
ck( 'with one walk of the accounts that hold a program row', program_walks() - $walks, 1 );
ck( 'and answers a second call from its request cache, with no second walk', array( WPCPM_Students_Sync::counts_by_status(), program_walks() - $walks ), array( $counts, 1 ) );
ck( 'count_on_status() reads the same cache, with no walk', array( WPCPM_Students_Sync::count_on_status( 'Paused' ), WPCPM_Students_Sync::count_on_status( 'Developer Track' ), program_walks() - $walks ), array( 1, 0, 1 ) );

ck(
	'get_program(): Student A\'s row, its accessibility filled from the mentor\'s copy; Student B\'s and C\'s as stored; nobody else holds one, Students G and M among them, whom only the record knows',
	array_map( array( 'WPCPM_Students_Sync', 'get_program' ), array( 11, 12, 13, 21, 0, 99, 17, 20 ) ),
	array( $program_a, $program_b, $program_c, array(), array(), array(), array(), array() )
);
ck(
	'get_mentor(): Student A\'s mentor card; a card that is no array, and none, are array(), Students G and H\'s too, whose cards only the record holds',
	array_map( array( 'WPCPM_Students_Sync', 'get_mentor' ), array( 11, 12, 13, 21, 0, 99, 17, 19 ) ),
	array( $mentor_a_card, array(), array(), array(), array(), array(), array(), array() )
);
ck(
	'get_mentees(): Mentor A\'s two rows; a list that is no array, and none, are array(), Mentor N\'s too, whose list only the record holds',
	array_map( array( 'WPCPM_Mentors_Dashboard', 'get_mentees' ), array( 21, 22, 30, 11, 0, 32 ) ),
	array( $mentees_a, array(), array(), array(), array(), array() )
);
ck(
	'user_for_record(): the account of a record ID, trimmed first; a stored ID with spaces is found by nobody; nothing for no ID, a number or null, or a key only the record knows',
	array_map(
		static function ( $record ) {
			return user_id_of( WPCPM_Students_Sync::user_for_record( $record ) );
		},
		array( 'recSTUDENTA000001', ' recSTUDENTA000001 ', 'recSTUDENTB000001', ' recSTUDENTB000001 ', 'recNOBODY00000001', '', 5, null, 'recREPORTG0000001' )
	),
	array( 11, 11, null, null, null, null, null, null, null )
);
ck( 'and no getter wrote anything', array( array_keys( $GLOBALS['umeta'][11] ), $GLOBALS['umeta'][22]['wpcpm_mentees'] ), array( array( 'wpcpm_student_record_id', 'wpcpm_student_program', 'wpcpm_student_mentor', 'wpcpm_student_institution' ), 'not a list' ) );

if ( $without_people ) {
	printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
	exit( $fails ? 1 : 0 );
}

echo "\n=== The source ===\n";

$opt = WPCPM_Settings::OPT_NAME;
unset( $GLOBALS['opts'][ $opt ] );
ck( 'with no settings stored, on_site() is false and source() is copies', array( WPCPM_People::on_site(), WPCPM_People::source(), WPCPM_People::source( '' ) ), array( false, 'copies', 'copies' ) );
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => false );
ck( 'with people_on_site false, the same', array( WPCPM_People::on_site(), WPCPM_People::source() ), array( false, 'copies' ) );
ck( 'source( \'record\' ) is record; anything else is copies', array( WPCPM_People::source( 'record' ), WPCPM_People::source( 'copies' ), WPCPM_People::source( 'other' ), WPCPM_People::source( 'Record' ), WPCPM_People::source( null ), WPCPM_People::source( 1 ) ), array( 'record', 'copies', 'copies', 'copies', 'copies', 'copies' ) );
ck( 'the constants are 4.7\'s', array( WPCPM_People::SETTING, WPCPM_People::SOURCE_COPIES, WPCPM_People::SOURCE_RECORD ), array( 'people_on_site', 'copies', 'record' ) );

echo "\n=== The copies branch ===\n";

ck( 'program_row() is program_copy()', array( WPCPM_People::program_row( 11 ), WPCPM_People::program_row( 12 ), WPCPM_People::program_row( 99 ) ), array( WPCPM_Students_Sync::program_copy( 11 ), WPCPM_Students_Sync::program_copy( 12 ), WPCPM_Students_Sync::program_copy( 99 ) ) );
ck( 'and both are the old getter\'s answer', array( WPCPM_Students_Sync::program_copy( 11 ), WPCPM_People::program_row( 11, 'copies' ) ), array( $program_a, $program_a ) );
ck( 'mentor_card() is mentor_copy()', array( WPCPM_People::mentor_card( 11 ), WPCPM_People::mentor_card( 12 ) ), array( WPCPM_Students_Sync::mentor_copy( 11 ), WPCPM_Students_Sync::mentor_copy( 12 ) ) );
ck( 'user_for_key() is record_copy_user()', array( user_id_of( WPCPM_People::user_for_key( ' recSTUDENTA000001' ) ), user_id_of( WPCPM_People::user_for_key( 'recNOBODY00000001' ) ) ), array( user_id_of( WPCPM_Students_Sync::record_copy_user( ' recSTUDENTA000001' ) ), user_id_of( WPCPM_Students_Sync::record_copy_user( 'recNOBODY00000001' ) ) ) );
ck( 'mentees_of() is mentees_copy()', array( WPCPM_People::mentees_of( 21 ), WPCPM_People::mentees_of( 22 ) ), array( WPCPM_Mentors_Dashboard::mentees_copy( 21 ), WPCPM_Mentors_Dashboard::mentees_copy( 22 ) ) );
ck( 'roster_rows() is WPCPM_Roster_Index::rows()', array( WPCPM_People::roster_rows( 'recSCHOOLA0000001' ), WPCPM_People::roster_rows( 'not an ID' ) ), array( WPCPM_Roster_Index::rows( 'recSCHOOLA0000001' ), WPCPM_Roster_Index::rows( 'not an ID' ) ) );
ck( 'and School A\'s roster is its one row', array_keys( WPCPM_People::roster_rows( 'recSCHOOLA0000001' ) ), array( 'recSTUDENTA000001' ) );

$walks = program_walks();
ck( 'counts_by_status() is counts_copy(), from the cache every caller shares: no walk', array( WPCPM_People::counts_by_status(), WPCPM_Students_Sync::counts_copy(), program_walks() - $walks ), array( $counts, $counts, 0 ) );

$someone = array( 11, 12, 13, 21, 22, 30, 99, $GLOBALS['users'][12], null );
ck(
	'is_student() is WPCPM_Students_Dashboard::is_student(): by the role or a record ID; an ID, an account or null (the current account, here nobody)',
	array_map( array( 'WPCPM_People', 'is_student' ), $someone ),
	array( true, true, true, false, false, false, false, true, false )
);
ck( 'and each answer equals the dashboard\'s', array_map( array( 'WPCPM_People', 'is_student' ), $someone ), array_map( array( 'WPCPM_Students_Dashboard', 'is_student' ), $someone ) );
ck(
	'is_mentor() is WPCPM_Mentors_Dashboard::is_mentor(): by the role or a mentor record ID',
	array_map( array( 'WPCPM_People', 'is_mentor' ), $someone ),
	array( false, false, false, true, true, true, false, false, false )
);
ck( 'and each answer equals the dashboard\'s', array_map( array( 'WPCPM_People', 'is_mentor' ), $someone ), array_map( array( 'WPCPM_Mentors_Dashboard', 'is_mentor' ), $someone ) );

$mentor_a = array(
	'key'     => 'recMENTORA0000001',
	'post_id' => 0,
	'user_id' => 21,
	'name'    => 'Mentor A',
	'email'   => 'mentor.a@example.test',
	'state'   => 'active',
	'country' => '',
	'since'   => '',
);
$mentor_b = array(
	'key'     => 'recMENTORB0000001',
	'post_id' => 0,
	'user_id' => 22,
	'name'    => 'Mentor B',
	'email'   => 'mentor.b@example.test',
	'state'   => 'inactive',
	'country' => '',
	'since'   => '',
);
// Mentor D: linked by a record ID with no Active flag at all. Every other reader of the flag takes only 1 as active.
$GLOBALS['users'][23] = new WP_User( 23, 'Mentor D', 'mentor.d@example.test', array( 'subscriber' ) );
$GLOBALS['umeta'][23] = array( 'wpcpm_mentor_record_id' => 'recMENTORD0000001' );
$mentor_d             = array(
	'key'     => 'recMENTORD0000001',
	'post_id' => 0,
	'user_id' => 23,
	'name'    => 'Mentor D',
	'email'   => 'mentor.d@example.test',
	'state'   => 'inactive',
	'country' => '',
	'since'   => '',
);
ck( 'mentors(): a row of 4.5\'s all() shape for each of all_mentors() with a record ID, by name; Mentor C, with the role and no record ID, has none', WPCPM_People::mentors(), array( $mentor_a, $mentor_b, $mentor_d ) );
ck( 'and the rows\' keys are 4.5\'s', array_keys( WPCPM_People::mentors()[0] ), array( 'key', 'post_id', 'user_id', 'name', 'email', 'state', 'country', 'since' ) );
ck( 'mentors( \'active\' ) and mentors( \'inactive\' ) by the sync\'s Active flag, active only at 1: a flag of 0 and no flag are inactive; a state that is none, nobody', array( WPCPM_People::mentors( 'active' ), WPCPM_People::mentors( 'inactive' ), WPCPM_People::mentors( 'paused' ) ), array( array( $mentor_a ), array( $mentor_b, $mentor_d ), array() ) );
ck( 'mentor() of Mentor D: inactive, with no flag', WPCPM_People::mentor( 'recMENTORD0000001' ), $mentor_d );
unset( $GLOBALS['users'][23], $GLOBALS['umeta'][23] );
ck( 'mentor(): that row for its key; null for a key nobody holds, a key with spaces, \'\' and a number', array( WPCPM_People::mentor( 'recMENTORB0000001' ), WPCPM_People::mentor( 'recNOBODY00000001' ), WPCPM_People::mentor( ' recMENTORA0000001' ), WPCPM_People::mentor( '' ), WPCPM_People::mentor( 5 ) ), array( $mentor_b, null, null, null, null ) );

ck(
	'enrollments_of(): one row from the program row, keyed by its record_id, its state read from its status; none for a row with no key, or no row',
	array( WPCPM_People::enrollments_of( 11 ), WPCPM_People::enrollments_of( 12 ), WPCPM_People::enrollments_of( 13 ), WPCPM_People::enrollments_of( 21 ) ),
	array(
		array(
			array(
				'key'     => 'recREPORTA0000001',
				'user_id' => 11,
				'state'   => 'enrolled',
				'status'  => 'Designer Track',
			),
		),
		array(
			array(
				'key'     => 'recREPORTB0000001',
				'user_id' => 12,
				'state'   => 'paused',
				'status'  => 'Paused',
			),
		),
		array(),
		array(),
	)
);
$GLOBALS['umeta'][12]['wpcpm_student_program']['program'] = 'Duplicated';
$duplicated = WPCPM_People::enrollments_of( 12 );
$GLOBALS['umeta'][12]['wpcpm_student_program']['program'] = 'Institution 84';
$cohort = WPCPM_People::enrollments_of( 12 );
$GLOBALS['umeta'][12]['wpcpm_student_program']['program'] = '  Paused ';
$padded = WPCPM_People::enrollments_of( 12 );
$GLOBALS['umeta'][12]['wpcpm_student_program']['program'] = 'Paused';
ck( 'and a status with spaces is answered trimmed, as its state is read', isset( $padded[0] ) ? array( $padded[0]['state'], $padded[0]['status'] ) : 'no row', array( 'paused', 'Paused' ) );
ck( 'and none for a status no state holds: Duplicated (archived), a cohort\'s name', array( $duplicated, $cohort ), array( array(), array() ) );
ck( 'enrollment() is null: the copies hold no enrollment of their own', array( WPCPM_People::enrollment( 'recREPORTA0000001' ), WPCPM_People::enrollment( 'recSTUDENTA000001' ) ), array( null, null ) );
ck( 'counts_by_status(): the accounts that hold a program row, by the status it says', WPCPM_People::counts_by_status(), array( 'Designer Track' => 1, 'Paused' => 1 ) );

echo "\n=== The source: with the setting off and no source, the copies, never the record ===\n";

// The record above disagrees with the copies on purpose; each method given no source answers what it answers given
// `copies`, and not the record's answer.
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => false );
$asked = array(
	'program_row( 11 )'       => array( 'program_row', 11 ),
	'enrollments_of( 17 )'    => array( 'enrollments_of', 17 ),
	'enrollment( A\'s key )'  => array( 'enrollment', 'recREPORTA0000001' ),
	'mentor_card( 12 )'       => array( 'mentor_card', 12 ),
	'mentees_of( 21 )'        => array( 'mentees_of', 21 ),
	'roster_rows( School A )' => array( 'roster_rows', $school_a ),
	'is_student( 19 )'        => array( 'is_student', 19 ),
	'is_mentor( 22 )'         => array( 'is_mentor', 22 ),
	'mentor( Mentor A )'      => array( 'mentor', 'recMENTORA0000001' ),
	'mentors()'               => array( 'mentors', '' ),
	'counts_by_status()'      => array( 'counts_by_status' ),
	// Where the copies answer empty and the record answers something: a leak that fills an empty copy is caught.
	// mentors() and the counts have no such case: the copies answer something for this site.
	'program_row( 17 )'         => array( 'program_row', 17 ),
	'program_row( 20 )'         => array( 'program_row', 20 ),
	'mentor_card( 17 )'         => array( 'mentor_card', 17 ),
	'mentor_card( 19 )'         => array( 'mentor_card', 19 ),
	'mentees_of( 32 )'          => array( 'mentees_of', 32 ),
	'roster_rows( School C )'   => array( 'roster_rows', 'recSCHOOLC0000001' ),
	'user_for_key( G\'s key )'  => array( 'user_for_key', 'recREPORTG0000001' ),
	'is_mentor( 32 )'           => array( 'is_mentor', 32 ),
	'mentor( Mentor N )'        => array( 'mentor', 'recMENTORN0000001' ),
);
// A mentor's key: the copies know no student by it, and from release 2 the record answers no mentor's account for it
// either, so the two agree on null and the check is made here, not in the loop.
ck( 'user_for_key( M\'s key ) given no source is the copies\' answer, null, and so is the record\'s: a mentor key answers no account', array( user_id_of( WPCPM_People::user_for_key( 'recMENTORA0000001' ) ), user_id_of( WPCPM_People::user_for_key( 'recMENTORA0000001', 'copies' ) ), user_id_of( WPCPM_People::user_for_key( 'recMENTORA0000001', 'record' ) ) ), array( null, null, null ) );
foreach ( $asked as $label => $call ) {
	$method = array_shift( $call );
	$plain  = call_user_func_array( array( 'WPCPM_People', $method ), $call );
	$copies = call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $call, array( 'copies' ) ) );
	$record = call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $call, array( 'record' ) ) );
	$plain  = $plain instanceof WP_User ? $plain->ID : $plain;
	$copies = $copies instanceof WP_User ? $copies->ID : $copies;
	$record = $record instanceof WP_User ? $record->ID : $record;
	ck( $label . ' given no source is the copies\' answer, which is not the record\'s', array( $plain === $copies, $plain !== $record ), array( true, true ) );
	$empty_copy = array() === $copies || null === $copies || false === $copies;
	if ( $empty_copy && ! in_array( $method, array( 'enrollments_of', 'enrollment', 'user_for_key', 'mentor_card', 'is_student' ), true ) ) {
		ck( '  and there the copies answer empty, the record something', array( $empty_copy, array() !== $record && null !== $record && false !== $record ), array( true, true ) );
	}
}

echo "\n=== The record branch (A10) ===\n";

// program_row() and mentor_card(): the account keys the views compute for the account, never a written key.
$keys_a = WPCPM_People_Views::account_keys_for( 11 );
ck( 'program_row( record ) is account_keys_for()\'s wpcpm_student_program, the enrollment the account is stamped with', array( WPCPM_People::program_row( 11, 'record' ) === $keys_a['wpcpm_student_program'], $keys_a['wpcpm_student_program']['record_id'], $keys_a['wpcpm_student_program']['program'] ), array( true, 'recREPORTA0000001', 'Designer Track' ) );
ck( 'and it carries no accessibility disclosure, though the record holds one', array( WPCPM_People::program_row( 11, 'record' )['accessibility'], false !== strpos( serialize( WPCPM_People::program_row( 11, 'record' ) ), $access_marker ) ), array( '', false ) );
ck( 'program_row( record ) is array() for an account with no enrollment: the role alone, a mentor, nobody, a removed enrollment\'s key is no account', array( WPCPM_People::program_row( 13, 'record' ), WPCPM_People::program_row( 21, 'record' ), WPCPM_People::program_row( 0, 'record' ), WPCPM_People::program_row( 99, 'record' ) ), array( array(), array(), array(), array() ) );
ck( 'mentor_card( record ) is account_keys_for()\'s wpcpm_student_mentor: Mentor A\'s live record', array( WPCPM_People::mentor_card( 11, 'record' ) === $keys_a['wpcpm_student_mentor'], $keys_a['wpcpm_student_mentor']['record_id'], $keys_a['wpcpm_student_mentor']['name'], $keys_a['wpcpm_student_mentor']['profile'] ), array( true, 'recMENTORA0000001', 'Mentor A', 'https://profiles.wordpress.org/mentor-one/' ) );
ck( 'mentor_card( record ) is array() for an enrollment with no mentor, and for an account with none', array( WPCPM_People::mentor_card( 20, 'record' ), WPCPM_People::mentor_card( 13, 'record' ) ), array( array(), array() ) );

// mentees_of(): today's rule, an inactive mentor holds no list (item 85).
ck( 'mentees_of( record ) of an active mentor is mentees_for() of its record key: Student A, then Student B', array( WPCPM_People::mentees_of( 21, 'record' ) === WPCPM_People_Views::mentees_for( 'recMENTORA0000001' ), array_column( WPCPM_People::mentees_of( 21, 'record' ), 'record_id' ) ), array( true, array( 'recREPORTA0000001', 'recREPORTB0000001' ) ) );
ck( 'mentees_of( record ) of an inactive mentor is array(), though mentees_for() computes three students for its key', array( WPCPM_People::mentees_of( 22, 'record' ), count( WPCPM_People_Views::mentees_for( 'recMENTORB0000001' ) ) ), array( array(), 3 ) );
ck( 'mentees_of( record ) is array() for a removed record, a role with no record, a student and nobody', array( WPCPM_People::mentees_of( 31, 'record' ), WPCPM_People::mentees_of( 30, 'record' ), WPCPM_People::mentees_of( 11, 'record' ), WPCPM_People::mentees_of( 0, 'record' ) ), array( array(), array(), array(), array() ) );

// roster_rows(): the views' rows for the school.
ck( 'roster_rows( record ) is roster_rows_for(): School A\'s one row, keyed by the enrollment\'s key', array( WPCPM_People::roster_rows( $school_a, 'record' ) === WPCPM_People_Views::roster_rows_for( $school_a ), array_keys( WPCPM_People::roster_rows( $school_a, 'record' ) ), WPCPM_People::roster_rows( 'not an ID', 'record' ) ), array( true, array( 'recREPORTA0000001' ), array() ) );

// enrollments_of() and enrollment(): get()'s fields, with what release 1 holds back taken out.
$keys_of = static function ( $rows ) {
	return array_column( $rows, 'key' );
};
ck( 'enrollments_of( record ): the current one first, though its start is the oldest, then by start newest first, one start date by the greater key (as the views\' newest(), not the later post), one with no start last', $keys_of( WPCPM_People::enrollments_of( 17, 'record' ) ), array( 'recREPORTG0000003', 'recREPORTG0000002', 'recREPORTG0000001', 'recREPORTG0000000', 'recREPORTG0000004' ) );
ck( 'a second current enrollment is listed, never hidden, the newer first; current read from the state, the flag missing on one', $keys_of( WPCPM_People::enrollments_of( 19, 'record' ) ), array( 'recREPORTH0000002', 'recREPORTH0000001' ) );
ck( 'a removed enrollment is in no answer; an author that is no account any more is answered under the ID it carries (item 38)', array( $keys_of( WPCPM_People::enrollments_of( 11, 'record' ) ), $keys_of( WPCPM_People::enrollments_of( 98, 'record' ) ), ( WPCPM_People::enrollments_of( 98, 'record' )[0]['user_id'] ?? 'no row' ) ), array( array( 'recREPORTA0000001' ), array( 'recREPORTL0000001' ), 98 ) );
ck( 'enrollments_of( record ) is array() for an account with none, for 0 and for no ID', array( WPCPM_People::enrollments_of( 13, 'record' ), WPCPM_People::enrollments_of( 0, 'record' ), WPCPM_People::enrollments_of( 'x', 'record' ) ), array( array(), array(), array() ) );
$row_g = WPCPM_People::enrollments_of( 17, 'record' );
$get_a = WPCPM_Enrollments::get( $e_a );
ck( 'each row has get()\'s fields, in its order', array( array_keys( (array) ( $row_g[0] ?? null ) ), array_keys( (array) WPCPM_People::enrollment( 'recREPORTA0000001', 'record' ) ) ), array( array_keys( $get_a ), array_keys( $get_a ) ) );
ck( 'the accessibility field is always \'\': release 1 lets no disclosure out of a record answer', array( $get_a['access'], WPCPM_People::enrollment( 'recREPORTA0000001', 'record' )['access'] ), array( $access_marker, '' ) );
ck( 'the reason is kept at Dropped out only (item 50): a reason kept through a Reopen is \'\' at a current state, and at Graduated', array( $get_a['reason'], WPCPM_People::enrollment( 'recREPORTA0000001', 'record' )['reason'], WPCPM_Enrollments::get( $e_g2 )['reason'], $row_g[1]['reason'], WPCPM_People::enrollment( 'recREPORTG0000002', 'record' )['reason'], $row_g[2]['reason'], $row_g[3]['reason'], $row_g[4]['reason'] ), array( $reason_held, '', $reason_held, '', '', $reason_kept, $reason_kept, $reason_kept ) );
ck( 'the fill\'s stamp is held back: source is array(), in its place among get()\'s keys', array( $get_a['source'], WPCPM_People::enrollment( 'recREPORTA0000001', 'record' )['source'], WPCPM_People::enrollments_of( 11, 'record' )[0]['source'] ?? 'no row' ), array( array( 'hash' => str_repeat( 'b', 64 ), 'at' => 1764000000 ), array(), array() ) );
ck( 'the graduation keeps its date and the code\'s date, never the sealed code', array( $row_g[1]['graduation'], WPCPM_People::enrollment( 'recREPORTG0000002', 'record' )['graduation'] ), array( array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' ), array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' ) ) );
ck( 'and no record answer holds the disclosure, the held reason or the sealed code anywhere', (bool) preg_match( '/' . preg_quote( $access_marker, '/' ) . '|' . preg_quote( $reason_held, '/' ) . '|' . preg_quote( $sealed_marker, '/' ) . '/', serialize( array( WPCPM_People::enrollments_of( 11, 'record' ), WPCPM_People::enrollments_of( 17, 'record' ), WPCPM_People::enrollment( 'recSTUDENTA000001', 'record' ), WPCPM_People::enrollment( 'recREPORTG0000002', 'record' ), WPCPM_People::program_row( 11, 'record' ), WPCPM_People::program_row( 17, 'record' ) ) ) ), false );
ck( 'every other field is get()\'s value', array_diff_key( (array) WPCPM_People::enrollment( 'recREPORTA0000001', 'record' ), array( 'access' => 1, 'reason' => 1, 'source' => 1 ) ), array_diff_key( $get_a, array( 'access' => 1, 'reason' => 1, 'source' => 1 ) ) );
ck( 'enrollment( record ) by an old Students ID answers the enrollment (A3\'s lookup); by its key; a key with spaces is trimmed, as the copies trim', array( WPCPM_People::enrollment( 'recSTUDENTA000001', 'record' )['post_id'], WPCPM_People::enrollment( 'recREPORTA0000001', 'record' )['post_id'], WPCPM_People::enrollment( ' recREPORTA0000001 ', 'record' )['post_id'] ), array( $e_a, $e_a, $e_a ) );
ck( 'enrollments() is enrollment( record ) of each key, in the order asked; a removed one, one nobody holds and one asked twice add nothing', WPCPM_People::enrollments( array( 'recREPORTG0000002', 'recREPORTR0000001', 'enrNOBODY00000001', 'recREPORTA0000001', 'recREPORTG0000002' ) ), array( 'recREPORTG0000002' => WPCPM_People::enrollment( 'recREPORTG0000002', 'record' ), 'recREPORTA0000001' => WPCPM_People::enrollment( 'recREPORTA0000001', 'record' ) ) );
ck( 'enrollment( record ) is null for a removed one, a key nobody holds, \'\', a number and null', array( WPCPM_People::enrollment( 'recREPORTR0000001', 'record' ), WPCPM_People::enrollment( 'recNOBODY00000001', 'record' ), WPCPM_People::enrollment( '', 'record' ), WPCPM_People::enrollment( 5, 'record' ), WPCPM_People::enrollment( null, 'record' ) ), array( null, null, null, null, null ) );

// user_for_key(): the enrollment's author, and nothing else: a mentor key answers null.
ck(
	'user_for_key( record ): the author of the enrollment by a Students ID or its key (trimmed, as the copies trim); null for a live mentor record\'s key, an enrollment held by address, an author that is gone, a removed one, nothing',
	array_map(
		static function ( $key ) {
			return user_id_of( WPCPM_People::user_for_key( $key, 'record' ) );
		},
		array( 'recSTUDENTA000001', 'recREPORTA0000001', ' recSTUDENTA000001 ', 'recMENTORA0000001', 'recREPORTK0000001', 'recSTUDENTK000001', 'recREPORTL0000001', 'recREPORTR0000001', 'recMENTORR0000001', 'recNOBODY00000001', '', 5, null )
	),
	array( 11, 11, 11, null, null, null, null, null, null, null, null, null, null )
);

// is_student() and is_mentor(): who the record says reaches each dashboard.
$someone = array( 11, 12, 13, 17, 18, 19, 20, 21, 98, 99, $GLOBALS['users'][12], null );
ck(
	'is_student( record ): true for a current or a graduated enrollment (A enrolled, B paused, G, H registered, M graduated), false for only Dropped out (J), the role alone (C), a mentor, an author that is gone, nobody',
	array_map( static function ( $user ) { return WPCPM_People::is_student( $user, 'record' ); }, $someone ),
	array( true, true, false, true, false, true, true, false, false, false, true, false )
);
ck(
	'and today\'s copies differ for exactly these: the role alone (C), the role and a stamp with only Dropped out (J), a registered student with no role or stamp (H), a graduate with no role or stamp (M)',
	array_keys(
		array_filter(
			array( 11 => 11, 12 => 12, 13 => 13, 17 => 17, 18 => 18, 19 => 19, 20 => 20, 21 => 21, 98 => 98, 99 => 99 ),
			static function ( $user ) {
				return WPCPM_People::is_student( $user, 'record' ) !== WPCPM_People::is_student( $user, 'copies' );
			}
		)
	),
	array( 13, 18, 19, 20 )
);
$mentorish = array( 21, 22, 30, 31, 32, 11, 99, null );
ck(
	'is_mentor( record ): true for an active mentor record only: Mentor A, Mentor N (no role, no stamp); not inactive B, the role alone (C), a removed record (R), a student, nobody',
	array_map( static function ( $user ) { return WPCPM_People::is_mentor( $user, 'record' ); }, $mentorish ),
	array( true, false, false, false, true, false, false, false )
);
ck(
	'and today\'s copies differ for: the inactive mentor who keeps the stamp (B), the role alone (C), an active record on an account with neither (N)',
	array_values( array_filter( array( 21, 22, 30, 31, 32, 11, 99 ), static function ( $user ) { return WPCPM_People::is_mentor( $user, 'record' ) !== WPCPM_People::is_mentor( $user, 'copies' ); } ) ),
	array( 22, 30, 32 )
);

// mentor() and mentors(): 4.5's all() shape, from the record.
$rec_mentor_a = array( 'key' => 'recMENTORA0000001', 'post_id' => $mr_a, 'user_id' => 21, 'name' => 'Mentor A', 'email' => 'mentor.a@example.test', 'state' => 'active', 'country' => 'Country A', 'since' => '2025-01-01' );
$rec_mentor_b = array( 'key' => 'recMENTORB0000001', 'post_id' => $mr_b, 'user_id' => 22, 'name' => 'Mentor B', 'email' => 'mentor.b@example.test', 'state' => 'inactive', 'country' => '', 'since' => '2024-05-01' );
$rec_mentor_n = array( 'key' => 'recMENTORN0000001', 'post_id' => $mr_n, 'user_id' => 32, 'name' => 'Mentor N', 'email' => 'mentor.n@example.test', 'state' => 'active', 'country' => '', 'since' => '2026-01-01' );
ck( 'mentors( record ): every live mentor record in all()\'s shape, in post order; the removed one left out', WPCPM_People::mentors( '', 'record' ), array( $rec_mentor_a, $rec_mentor_b, $rec_mentor_n ) );
ck( 'mentors( record ) by state; a state that is none answers nobody', array( WPCPM_People::mentors( 'active', 'record' ), WPCPM_People::mentors( 'inactive', 'record' ), WPCPM_People::mentors( 'paused', 'record' ) ), array( array( $rec_mentor_a, $rec_mentor_n ), array( $rec_mentor_b ), array() ) );
ck( 'mentor( record ): that row for its key; null for a removed one, a key with spaces, \'\', a number, a key nobody holds', array( WPCPM_People::mentor( 'recMENTORA0000001', 'record' ), WPCPM_People::mentor( 'recMENTORB0000001', 'record' ), WPCPM_People::mentor( 'recMENTORR0000001', 'record' ), WPCPM_People::mentor( ' recMENTORA0000001', 'record' ), WPCPM_People::mentor( '', 'record' ), WPCPM_People::mentor( 5, 'record' ), WPCPM_People::mentor( 'recNOBODY00000001', 'record' ) ), array( $rec_mentor_a, $rec_mentor_b, null, null, null, null, null ) );

// counts_by_status(): the list view's rows counted, every live enrollment.
ck( 'counts_by_status( record ): by the status words a state says (a track\'s own status for an enrolled one), Waiting for a decision by none', WPCPM_People::counts_by_status( 'record' ), array( 'Designer Track' => 2, 'Paused' => 1, 'Dropped out' => 4, 'Graduate' => 2, 'Developer Track' => 3 ) );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = array(
	'built'       => 1,
	'enrollments' => array( 'recSTORED00000001' => array( 'key' => 'recSTORED00000001', 'state' => 'paused', 'track' => '' ) ),
	'mentors'     => array(),
);
post_queries_since();
ck( 'and it reads the stored list view when one is stored, with no query of the record', array( WPCPM_People::counts_by_status( 'record' ), post_queries_since() ), array( array( 'Paused' => 1 ), 0 ) );

// counts_by_track(): who is on a track now, and who was on it once: their answers are read with its questions.
$on = static function ( $state, $track, $account = 0, $post = 0 ) {
	return array( 'state' => $state, 'track' => $track, 'user_id' => $account, 'post_id' => $post );
};
$declined = rec_enrollment( 0, array( 'key' => 'recREPORTDECLIN01', 'track' => 'example', 'state' => 'not_moving_forward', 'closed_from' => 'registered' ) );
$began    = rec_enrollment( 0, array( 'key' => 'recREPORTBEGAN001', 'track' => 'example', 'state' => 'not_moving_forward', 'closed_from' => 'enrolled' ) );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]['enrollments'] = array(
	$on( 'registered', 'example' ), $on( 'enrolled', 'example', 41 ), $on( 'paused', 'example' ), $on( 'pending', 'example', 42 ),
	$on( 'graduated', 'example', 43 ), $on( 'dropped_out', 'example', 44 ), $on( 'not_moving_forward', 'example', 45 ), $on( 'failed', 'example', 46 ),
	$on( 'graduated', 'example' ), $on( 'spam', 'example', 47 ), $on( 'pending', 'waiting', 48 ), $on( 'graduated', 'finished' ),
	$on( 'not_moving_forward', 'example', 0, $declined ), $on( 'not_moving_forward', 'example', 52, $declined ), $on( 'not_moving_forward', 'example', 0, $began ),
	$on( 'enrolled', '', 50 ), $on( 'nonsense', 'example', 51 ), array( 'state' => 'enrolled' ),
);
ck(
	'counts_by_track(): on a track now is every state whose program is not over, Pending graduation among them; who waits for a decision is on none yet and is counted apart; past is every closed one that entered the program, with an account or without, so neither spam nor one declined while it waited for a decision; no track counts for none',
	WPCPM_People::counts_by_track(),
	array(
		'example'  => array( 'now' => 3, 'past' => 6, 'waiting' => 1 ),
		'waiting'  => array( 'now' => 1, 'past' => 0, 'waiting' => 0 ),
		'finished' => array( 'now' => 0, 'past' => 1, 'waiting' => 0 ),
	)
);
$GLOBALS['meta_primed'] = array();
WPCPM_People::counts_by_track();
ck( 'and what those declined were closed from is loaded for all of them at once, not one by one', $GLOBALS['meta_primed'], array( array( array( $declined, $began ), true ) ) );

// count_on_track(): the same rule, read from the enrollments, whatever the list holds: what decides that a track goes.
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ]['enrollments'] = array();
$behind = array();
foreach ( array( 'registered', 'paused', 'graduated', 'spam' ) as $at => $state ) {
	$behind[] = rec_enrollment( 0, array( 'key' => 'recREPORTBEHIND0' . $at, 'track' => 'example', 'state' => $state ) );
}
ck( 'count_on_track(): the list says that nobody was ever on the track, and the enrollments say who is and who was', array( WPCPM_People::counts_by_track(), WPCPM_People::count_on_track( 'example' ), WPCPM_People::count_on_track( 'nobody' ) ), array( array(), array( 'now' => 1, 'past' => 2, 'waiting' => 1 ), array( 'now' => 0, 'past' => 0, 'waiting' => 0 ) ) );
foreach ( $behind as $one ) { unset( $GLOBALS['posts'][ $one ], $GLOBALS['pmeta'][ $one ] ); }
unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ], $GLOBALS['posts'][ $declined ], $GLOBALS['pmeta'][ $declined ], $GLOBALS['posts'][ $began ], $GLOBALS['pmeta'][ $began ] );
posts_changed();

echo "\n=== The record's queries: one person at a time, or one scan for a list ===\n";

// A list answer makes the same number of queries however many rows the record holds (items 44 and 88).
$list_queries = static function () use ( $school_a ) {
	$made = array();
	foreach ( array( 'mentees_of' => array( 21 ), 'roster_rows' => array( $school_a ), 'mentors' => array( '' ), 'counts_by_status' => array() ) as $method => $args ) {
		posts_changed();
		post_queries_since();
		call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $args, array( 'record' ) ) );
		$made[ $method ] = post_queries_since();
	}
	return $made;
};
$before = $list_queries();
$extra  = array();
foreach ( array( 'X', 'Y', 'Z' ) as $letter ) {
	$extra[] = rec_enrollment( 0, array( 'key' => 'recREPORT' . $letter . '0000001', 'name' => 'Student ' . $letter, 'email' => 'student.' . strtolower( $letter ) . '@example.test', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => $school_a, 'mentor' => 'recMENTORA0000001', 'start' => '2026-09-01' ), array( 'students' => 'recSTUDENT' . $letter . '000001' ) );
}
$after = $list_queries();
ck( 'the list answers make as many queries with three more enrollments as before: none per row', $after, $before );
ck( 'and the three are in them', array( count( WPCPM_People::mentees_of( 21, 'record' ) ), count( WPCPM_People::roster_rows( $school_a, 'record' ) ) ), array( 5, 4 ) );
foreach ( $extra as $id ) {
	unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
}
posts_changed();


// The queries each record answer makes with nothing read yet this request (the views' memo empty), and again: the
// lookups of one person's enrollments are made each time; a key's, an account's mentor record and a list's scan are made
// once while nothing is written.
$made = array();
foreach ( array( array( 'program_row', 11 ), array( 'mentor_card', 11 ), array( 'enrollments_of', 17 ), array( 'enrollment', 'recREPORTA0000001' ), array( 'enrollment', 'recSTUDENTA000001' ), array( 'user_for_key', 'recSTUDENTA000001' ), array( 'user_for_key', 'recMENTORA0000001' ), array( 'mentees_of', 21 ), array( 'mentees_of', 22 ), array( 'roster_rows', $school_a ), array( 'is_student', 11 ), array( 'is_mentor', 21 ), array( 'mentor', 'recMENTORA0000001' ), array( 'mentors', '' ), array( 'counts_by_status' ) ) as $call ) {
	$method = array_shift( $call );
	posts_changed();
	post_queries_since();
	call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $call, array( 'record' ) ) );
	$fresh = post_queries_since();
	call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $call, array( 'record' ) ) );
	$made[] = $method . ' ' . $fresh . '/' . post_queries_since();
}
ck(
	'the queries of each record answer, first and again: by_person() and the two lookups of the card for a program row or a card, one by_person() for a list of enrollments or a yes or no, up to three find_by_key() for an old ID or a mentor key (no mentor record looked up), one for_user() and the enrollments\' scan once for a list of mentees (none for an inactive mentor), the two scans once for a roster, the mentors or a count',
	$made,
	array( 'program_row 3/0', 'mentor_card 3/0', 'enrollments_of 1/0', 'enrollment 1/0', 'enrollment 3/0', 'user_for_key 3/0', 'user_for_key 3/0', 'mentees_of 2/0', 'mentees_of 1/0', 'roster_rows 2/0', 'is_student 1/0', 'is_mentor 1/0', 'mentor 1/0', 'mentors 1/0', 'counts_by_status 2/0' )
);

echo "\n=== What a page asks for many times is worked out once, and a write in the same request is seen (1.123.186) ===\n";

// The mentors' list reads the mentor records alone: no enrollment is asked for.
posts_changed();
post_queries_since();
WPCPM_People::mentors( '', 'record' );
ck( 'the list of mentors asks for the mentor records and for no enrollment', array_column( $GLOBALS['pqueries'], 'post_type' ), array( WPCPM_Mentor_Records::POST_TYPE ) );

// A scan of the enrollments tells where each of them is.
posts_changed();
WPCPM_People_Views::roster_rows_for( $school_a );
post_queries_since();
ck( 'after a list was read, a listed enrollment is found by its key with no query', array( WPCPM_Enrollments::find_by_key( 'recREPORTA0000001' ), WPCPM_Enrollments::find_by_key( 'recREPORTB0000001' ), post_queries_since() ), array( $e_a, $e_b, 0 ) );
ck( 'a removed one is still not found, and is found where removed ones are asked for too', array( WPCPM_Enrollments::find_by_key( 'recREPORTR0000001' ), WPCPM_Enrollments::find_by_key( 'recREPORTR0000001', true ) ), array( 0, $e_r ) );
rec_set( $e_a, WPCPM_Enrollments::META_KEY, 'recREPORTA0000009' );
ck( 'a key written in the same request is seen: the old one is found no more, and the new one is', array( WPCPM_Enrollments::find_by_key( 'recREPORTA0000009' ), WPCPM_Enrollments::find_by_key( 'recREPORTB0000001' ) ), array( $e_a, $e_b ) );
rec_set( $e_a, WPCPM_Enrollments::META_KEY, 'recREPORTA0000001' );

// Two posts of one key: the first is the one found, whether it is looked for or read with the list.
$twin = rec_enrollment( 0, array( 'key' => 'recREPORTB0000001', 'name' => 'Student B', 'state' => 'enrolled' ) );
$one  = WPCPM_Enrollments::find_by_key( 'recREPORTB0000001' );
posts_changed();
WPCPM_People_Views::roster_rows_for( $school_a );
ck( 'of two posts with one key the first is found, looked for or read with the list', array( $one, WPCPM_Enrollments::find_by_key( 'recREPORTB0000001' ) ), array( $e_b, $e_b ) );
unset( $GLOBALS['posts'][ $twin ], $GLOBALS['pmeta'][ $twin ] );

// Many keys in one pass: what find_by_key() answers one by one, in two queries.
$asked = array( 'recREPORTA0000001', 'recSTUDENTA000001', 'recSTUDENTB000001', 'recREPORTG0000002', 'recREPORTR0000001', 'recNOBODY00000001', strtolower( 'recREPORTA0000001' ), 'not a key', '' );
posts_changed();
$singly = array_map( array( 'WPCPM_Enrollments', 'find_by_key' ), $asked );
posts_changed();
post_queries_since();
WPCPM_Enrollments::look_up( $asked );
$passes = post_queries_since();
ck( 'many keys are found in two queries, whatever their number', $passes, 2 );
ck( 'and each is answered as it is when asked alone, with no query: its own key, an old ID, a removed one, one nobody has, other letter case', array( array_map( array( 'WPCPM_Enrollments', 'find_by_key' ), $asked ), post_queries_since() ), array( $singly, 0 ) );
ck( 'of which four are there', $singly, array( $e_a, $e_a, $e_b, $e_g2, 0, 0, 0, 0, 0 ) );
rec_set( $e_g2, WPCPM_Enrollments::META_KEY, 'recREPORTG0000009' );
ck( 'and one written after the pass is looked for again', array( WPCPM_Enrollments::find_by_key( 'recREPORTG0000002' ), WPCPM_Enrollments::find_by_key( 'recREPORTG0000009' ) ), array( 0, $e_g2 ) );
rec_set( $e_g2, WPCPM_Enrollments::META_KEY, 'recREPORTG0000002' );

// One old ID that is a Students ID of one enrollment and a Reports ID of a later one: the Reports ID goes first.
$both_s = rec_enrollment( 0, array( 'key' => 'enrBOTHIDS0000001', 'name' => 'Student B', 'state' => 'enrolled' ), array( 'students' => 'recBOTHIDS0000001' ) );
$both_r = rec_enrollment( 0, array( 'key' => 'enrBOTHIDS0000002', 'name' => 'Student B', 'state' => 'enrolled' ), array( 'reports' => 'recBOTHIDS0000001' ) );
$both   = array( WPCPM_Enrollments::find_by_key( 'recBOTHIDS0000001' ) );
posts_changed();
WPCPM_Enrollments::look_up( array( 'recBOTHIDS0000001' ) );
$both[] = WPCPM_Enrollments::find_by_key( 'recBOTHIDS0000001' );
ck( 'an old ID that is one enrollment\'s Students ID and another\'s Reports ID finds the second, alone and among many', $both, array( $both_r, $both_r ) );
unset( $GLOBALS['posts'][ $both_s ], $GLOBALS['pmeta'][ $both_s ], $GLOBALS['posts'][ $both_r ], $GLOBALS['pmeta'][ $both_r ] );
posts_changed();

// The database lists a post whose key differs in letter case alone. It is no answer, to the key asked or under its own.
$holding = new ReflectionMethod( 'WPCPM_Enrollments', 'holding' );
if ( PHP_VERSION_ID < 80100 ) {
	$holding->setAccessible( true );
}
ck( 'a search of many keys answers the very letters asked for and nothing else', array( $holding->invoke( null, WPCPM_Enrollments::META_KEY, array( strtolower( 'recREPORTA0000001' ) ) ), $holding->invoke( null, WPCPM_Enrollments::META_KEY, array( 'recREPORTA0000001' ) ) ), array( array(), array( 'recREPORTA0000001' => $e_a ) ) );

// The mentor of an account and the record of a mentor's key.
posts_changed();
$first = array( WPCPM_Mentor_Records::for_user( 21 ), WPCPM_Mentor_Records::find_by_key( 'recMENTORA0000001' ) );
post_queries_since();
$again = array( WPCPM_Mentor_Records::for_user( 21 ), WPCPM_Mentor_Records::find_by_key( 'recMENTORA0000001' ) );
ck( 'an account\'s mentor record and a mentor\'s key are looked for once', array( $first, $again, post_queries_since() ), array( array( $mr_a, $mr_a ), array( $mr_a, $mr_a ), 0 ) );
ck( 'a removed mentor, found where removed ones are asked for too, is still no live one, and the other way round', array( WPCPM_Mentor_Records::find_by_key( 'recMENTORR0000001', true ), WPCPM_Mentor_Records::find_by_key( 'recMENTORR0000001' ), WPCPM_Mentor_Records::find_by_key( 'recMENTORR0000001', true ) ), array( $mr_r, 0, $mr_r ) );
$GLOBALS['posts'][ $mr_a ]->post_author = '0';
posts_changed();
ck( 'an account let go in the same request is seen', WPCPM_Mentor_Records::for_user( 21 ), 0 );
$GLOBALS['posts'][ $mr_a ]->post_author = '21';
posts_changed();
WPCPM_Mentor_Records::for_user( 21 );
$GLOBALS['posts'][ $mr_a ]->post_author = '0';
ck( 'what another request wrote is read by the fresh question alone, and by the next one after it', array( WPCPM_Mentor_Records::for_user( 21 ), WPCPM_Mentor_Records::for_user( 21, true ), WPCPM_Mentor_Records::for_user( 21 ) ), array( $mr_a, 0, 0 ) );
$GLOBALS['posts'][ $mr_a ]->post_author = '21';
posts_changed();

// The key an account's calls are kept by: the Mentor Report Card asks it for each student of its list.
if ( ! class_exists( 'WPCPM_Mentor_Calls' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php';
}
$held_stamp = $GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_RECORD_ID ] ?? null;
$stamped    = static function ( $key ) {
	$GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_RECORD_ID ] = $key;
	posts_changed();
	WPCPM_People_Views::roster_rows_for( 'recSCHOOLA0000001' );
	post_queries_since();
	return array( WPCPM_Mentor_Calls::student_record( 11 ), post_queries_since() );
};
$held_settings           = $GLOBALS['opts'][ $opt ] ?? array();
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => true );
ck( 'after a list was read, a listed student\'s key needs no query, and a removed one is searched for as before', array( $stamped( 'recREPORTA0000001' ), $stamped( 'recREPORTR0000001' )[0] ), array( array( 'recREPORTA0000001', 0 ), 'recREPORTR0000001' ) );
$GLOBALS['opts'][ $opt ] = $held_settings;
if ( null === $held_stamp ) {
	unset( $GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_RECORD_ID ] );
} else {
	$GLOBALS['umeta'][11][ WPCPM_Students_Sync::META_RECORD_ID ] = $held_stamp;
}

// The enrollments of one account.
posts_changed();
$held = WPCPM_Enrollments::by_person( 11 );
post_queries_since();
ck( 'an account\'s enrollments are asked of the posts once', array( count( $held ) > 0, WPCPM_Enrollments::by_person( 11 ) === $held, post_queries_since() ), array( true, true, 0 ) );
$gone = $held[0];
$GLOBALS['posts'][ $gone ]->post_author = '0';
posts_changed();
ck( 'one let go in the same request is held no more', in_array( $gone, WPCPM_Enrollments::by_person( 11 ), true ), false );
$GLOBALS['posts'][ $gone ]->post_author = '11';
ck( 'what another request wrote is read by the fresh question alone, and by the next one after it', array( in_array( $gone, WPCPM_Enrollments::by_person( 11 ), true ), in_array( $gone, WPCPM_Enrollments::by_person( 11, true ), true ), in_array( $gone, WPCPM_Enrollments::by_person( 11 ), true ) ), array( false, true, true ) );
posts_changed();

// A mentor's list, asked for several times for each student.
$held_lookups = $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] ?? null;
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'institutions' => array( $school_a => 'School A' ) );
posts_changed();
$schools = static function () {
	return array_column( WPCPM_People_Views::mentees_for( 'recMENTORA0000001' ), 'institution', 'record_id' );
};
$reads_of_names = static function () use ( $schools ) {
	$GLOBALS['option_reads'] = array();
	$schools();
	return $GLOBALS['option_reads'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ];
};
$list = WPCPM_People_Views::mentees_for( 'recMENTORA0000001' );
$once = $reads_of_names();
ck( 'a mentor\'s list asked for again is the same list, and no student\'s row is made again', array( WPCPM_People_Views::mentees_for( 'recMENTORA0000001' ), $once ), array( $list, 1 ) );
ck( 'it names Student A\'s school', $schools()['recREPORTA0000001'] ?? null, 'School A' );
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ]['institutions'][ $school_a ] = 'School A, renamed';
ck( 'a school renamed in the same request is named so', $schools()['recREPORTA0000001'] ?? null, 'School A, renamed' );
rec_set( $e_a, WPCPM_Enrollments::META_MENTOR, 'recMENTORN0000001' );
ck( 'a student moved to another mentor in the same request leaves the one list and is on the other', array( isset( $schools()['recREPORTA0000001'] ), in_array( 'recREPORTA0000001', array_column( WPCPM_People_Views::mentees_for( 'recMENTORN0000001' ), 'record_id' ), true ) ), array( false, true ) );
rec_set( $e_a, WPCPM_Enrollments::META_MENTOR, 'recMENTORA0000001' );
$held_settings = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? null;
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'student_statuses' => array( 'Developer Track' ), 'past_statuses' => array( 'Designer Track' ) ) + (array) $held_settings;
ck( 'a status the settings move to the past in the same request is past on the list', array_column( WPCPM_People_Views::mentees_for( 'recMENTORA0000001' ), 'is_past', 'record_id' )['recREPORTA0000001'] ?? null, true );
foreach ( array( WPCPM_Settings::OPT_NAME => $held_settings, WPCPM_Mentors_Sync::OPT_LOOKUPS => $held_lookups ) as $name => $value ) {
	if ( null === $value ) {
		unset( $GLOBALS['opts'][ $name ] );
	} else {
		$GLOBALS['opts'][ $name ] = $value;
	}
}
posts_changed();

// The doors ask the reader first: with the setting on, which nothing does in release 1, they answer the record's.
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => true );
// Another request turned the setting off, and this one holds its copy of the options loaded at the start.
$GLOBALS['cached']['options']['alloptions'] = array( $opt => 'the copy', 'blogname' => 'kept' );
$reader_dropped                             = count( $GLOBALS['cache_dropped'] );
$reader_fresh                               = WPCPM_People::on_site_fresh();
// The list that names the settings is dropped whole and never written back with the name taken out: another request
// may change another option between the read of the list and that write, and the write would put the older value back.
ck( 'on_site_fresh() asks once this request\'s own copy of the settings and the list of loaded options that names them are let go, and writes no list back',
	array( $reader_fresh, array_slice( $GLOBALS['cache_dropped'], $reader_dropped ), $GLOBALS['cached']['options']['alloptions'] ?? null, $GLOBALS['cache_set'] ?? array() ),
	array( true, array( 'options:' . $opt, 'options:alloptions' ), null, array() ) );
$GLOBALS['cached']['options']['alloptions'] = array( 'blogname' => 'kept' );
$reader_dropped                             = count( $GLOBALS['cache_dropped'] );
WPCPM_People::on_site_fresh();
ck( 'and a list of loaded options that does not name the settings is left as it is',
	array( array_slice( $GLOBALS['cache_dropped'], $reader_dropped ), $GLOBALS['cached']['options']['alloptions'], $GLOBALS['cache_set'] ?? array() ),
	array( array( 'options:' . $opt ), array( 'blogname' => 'kept' ), array() ) );
$GLOBALS['cached'] = array();
ck( 'with people_on_site on, source() is record', array( WPCPM_People::on_site(), WPCPM_People::source(), WPCPM_People::source( 'copies' ) ), array( true, 'record', 'copies' ) );
ck(
	'and each door answers the reader\'s record answer: the doors ask WPCPM_People first',
	array( WPCPM_Students_Sync::get_program( 11 ) === WPCPM_People::program_row( 11, 'record' ), WPCPM_Students_Sync::get_mentor( 11 ) === WPCPM_People::mentor_card( 11, 'record' ), user_id_of( WPCPM_Students_Sync::user_for_record( 'recREPORTG0000001' ) ), user_id_of( WPCPM_Students_Sync::record_copy_user( 'recREPORTG0000001' ) ), WPCPM_Students_Sync::counts_by_status() === WPCPM_People::counts_by_status( 'record' ), WPCPM_Mentors_Dashboard::get_mentees( 21 ) === WPCPM_People::mentees_of( 21, 'record' ), WPCPM_Students_Sync::get_program( 11 ) !== $program_a ),
	array( true, true, 17, null, true, true, true )
);
// Student D is read first here, through the copy reader, while the record is in charge: the copies' heal() must still
// fill the row from the mentor's copy, never from the record's (empty) mentor card.
$GLOBALS['users'][14] = new WP_User( 14, 'Student D', 'student.d@example.test', array( 'wpcpm_student' ) );
$GLOBALS['umeta'][14] = array(
	'wpcpm_student_record_id' => 'recSTUDENTD000001',
	'wpcpm_student_program'   => array(
		'record_id'      => 'recREPORTD0000001',
		'program'        => 'Developer Track',
		'field_of_study' => '',
		'accessibility'  => '',
	),
	'wpcpm_student_mentor'    => array( 'record_id' => 'recMENTORA0000001' ),
);
$mentees_saved                           = $GLOBALS['umeta'][21]['wpcpm_mentees'];
$GLOBALS['umeta'][21]['wpcpm_mentees'][] = array(
	'record_id'      => 'recSTUDENTD000001',
	'name'           => 'Student D',
	'accessibility'  => 'Large print',
	'field_of_study' => 'Computing',
);
ck(
	'a healable row read first through program_copy() with the record in charge is healed from the mentor\'s copy',
	WPCPM_Students_Sync::program_copy( 14 ),
	array(
		'record_id'      => 'recREPORTD0000001',
		'program'        => 'Developer Track',
		'field_of_study' => 'Computing',
		'accessibility'  => 'Large print',
	)
);
$GLOBALS['umeta'][21]['wpcpm_mentees'] = $mentees_saved;
unset( $GLOBALS['users'][14], $GLOBALS['umeta'][14] );
ck( 'and the copy readers still answer the copies', array( WPCPM_Students_Sync::program_copy( 11 ), WPCPM_Students_Sync::mentor_copy( 11 ), user_id_of( WPCPM_Students_Sync::record_copy_user( 'recSTUDENTA000001' ) ), WPCPM_Students_Sync::counts_copy(), WPCPM_Mentors_Dashboard::mentees_copy( 21 ) ), array( $program_a, $mentor_a_card, 11, $counts, $mentees_a ) );
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => false );
ck( 'and with it off again the doors answer the literals', array( WPCPM_Students_Sync::get_program( 11 ), WPCPM_Students_Sync::get_mentor( 11 ), user_id_of( WPCPM_Students_Sync::user_for_record( 'recSTUDENTA000001' ) ), WPCPM_Students_Sync::counts_by_status(), WPCPM_Mentors_Dashboard::get_mentees( 21 ) ), array( $program_a, $mentor_a_card, 11, $counts, $mentees_a ) );

echo "\n=== The agreement case: a record built to agree with the copies ===\n";

// School B, Students E and F, Mentors E and F: copies written in the full shapes the two syncs write, and a record
// that holds the same people. Every enrollment and mentor record of the cases above that the copies do not hold is
// removed here, so the counts and the mentors agree over the whole site.
$school_b = 'recSCHOOLB0000001';
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
	'v'            => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
	'institutions' => array( $school_b => 'School B' ),
	'teams'        => array(),
);
foreach ( array( $e_g0, $e_g1, $e_g2, $e_g3, $e_g4, $e_h1, $e_h2, $e_j, $e_m, $e_k, $e_l, $mr_n ) as $id ) {
	$GLOBALS['posts'][ $id ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
}
posts_changed();

$GLOBALS['users'][15] = new WP_User( 15, 'Student E', 'student.e@example.test', array( 'wpcpm_student' ) );
$GLOBALS['users'][16] = new WP_User( 16, 'Student F', 'student.f@example.test', array( 'wpcpm_student' ) );
$GLOBALS['users'][25] = new WP_User( 25, 'Mentor E', 'mentor.e@example.test', array( 'wpcpm_mentor' ) );
$GLOBALS['users'][26] = new WP_User( 26, 'Mentor F', 'mentor.f@example.test', array( 'wpcpm_mentor' ) );

$program_e = array( 'record_id' => 'recREPORTE0000001', 'name' => 'Student E', 'email' => 'student.e@example.test', 'program' => 'Developer Track', 'is_past' => false, 'start' => '2026-09-01', 'end' => '2027-01-31', 'institution' => 'School B', 'profile' => '', 'username' => 'studente', 'slack' => 'studente-chat', 'team' => 'Polyglots', 'website' => 'https://student-e.example.test', 'hours' => '20', 'link' => '', 'tutor' => 'Tutor A', 'field_of_study' => 'Design', 'accessibility' => '', 'report_files' => array(), 'institution_source' => 'students' );
$program_f = array( 'record_id' => 'recREPORTF0000001', 'name' => 'Student F', 'email' => 'student.f@example.test', 'program' => 'Designer Track', 'is_past' => false, 'start' => '2026-10-01', 'end' => '', 'institution' => 'School B', 'profile' => '', 'username' => 'studentf', 'slack' => '', 'team' => '', 'website' => '', 'hours' => '', 'link' => '', 'tutor' => '', 'field_of_study' => '', 'accessibility' => '', 'report_files' => array(), 'institution_source' => 'students' );
$card_of   = static function ( $letter, $handle ) {
	return array( 'record_id' => 'recMENTOR' . $letter . '0000001', 'name' => 'Mentor ' . $letter, 'email' => 'mentor.' . strtolower( $letter ) . '@example.test', 'username' => $handle, 'profile' => 'https://profiles.wordpress.org/' . $handle . '/', 'slack' => '', 'jobline' => '', 'location' => '', 'website' => '', 'website_label' => '', 'github' => '', 'teams' => array(), 'avatar' => '' );
};
$card_e    = $card_of( 'E', 'mentor-five' );
$card_f    = $card_of( 'F', 'mentor-six' );
$mentee_of = static function ( array $program ) {
	$row = array_diff_key( $program, array( 'report_files' => 1, 'institution_source' => 1, 'program' => 1, 'is_past' => 1 ) );
	return array_slice( $row, 0, 3, true ) + array( 'status' => $program['program'], 'is_past' => false ) + array_slice( $row, 3, null, true );
};
$row_e     = $mentee_of( $program_e );
$row_f     = $mentee_of( $program_f );
$roster_of = static function ( array $program, $students, $user_id, $mentor ) use ( $school_b ) {
	return array( 'record_id' => $students, 'name' => $program['name'], 'email' => $program['email'], 'email_key' => $program['email'], 'status' => $program['program'], 'institution' => $school_b, 'start' => $program['start'], 'end' => $program['end'], 'has_mentor' => true, 'username' => $program['username'], 'field_of_study' => $program['field_of_study'], 'tutor' => $program['tutor'], 'mentor_name' => $mentor, 'team' => $program['team'], 'website' => $program['website'], 'hours' => $program['hours'], 'import_key' => '', 'reports' => array( $program['record_id'] ), 'user_id' => $user_id, 'touched' => 0 );
};
$roster_e  = $roster_of( $program_e, 'recSTUDENTE000001', 15, 'Mentor E' );
$roster_f  = $roster_of( $program_f, 'recSTUDENTF000001', 16, 'Mentor F' );

$GLOBALS['umeta'][15] = array( 'wpcpm_student_record_id' => 'recREPORTE0000001', 'wpcpm_student_program' => $program_e, 'wpcpm_student_mentor' => $card_e, 'wpcpm_student_institution' => $school_b );
$GLOBALS['umeta'][16] = array( 'wpcpm_student_record_id' => 'recREPORTF0000001', 'wpcpm_student_program' => $program_f, 'wpcpm_student_mentor' => $card_f, 'wpcpm_student_institution' => $school_b );
$GLOBALS['umeta'][25] = array( 'wpcpm_mentor_record_id' => 'recMENTORE0000001', 'wpcpm_mentor_active' => '1', 'wpcpm_mentees' => array( $row_e ), 'wpcpm_mentee_count' => '1' );
$GLOBALS['umeta'][26] = array( 'wpcpm_mentor_record_id' => 'recMENTORF0000001', 'wpcpm_mentor_active' => '1', 'wpcpm_mentees' => array( $row_f ), 'wpcpm_mentee_count' => '1' );
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $school_b ) ] = array(
	'v'    => WPCPM_Roster_Index::VERSION,
	'read' => 1764000000,
	'rows' => array( 'recSTUDENTE000001' => $roster_e, 'recSTUDENTF000001' => $roster_f ),
);

$mr_e = rec_mentor( 25, array( 'key' => 'recMENTORE0000001', 'state' => 'active', 'name' => 'Mentor E', 'email' => 'mentor.e@example.test', 'profile' => 'mentor-five', 'since' => '2025-06-01' ) );
$mr_f = rec_mentor( 26, array( 'key' => 'recMENTORF0000001', 'state' => 'active', 'name' => 'Mentor F', 'email' => 'mentor.f@example.test', 'profile' => 'mentor-six', 'since' => '2025-07-01' ) );
$e_e  = rec_enrollment(
	15,
	array( 'key' => 'recREPORTE0000001', 'name' => 'Student E', 'email' => 'student.e@example.test', 'username' => 'studente', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => $school_b, 'mentor' => 'recMENTORE0000001', 'tutor' => array( 'name' => 'Tutor A', 'email' => 'tutor.a@example.test', 'official' => array() ), 'start' => '2026-09-01', 'end' => '2027-01-31', 'hours' => '20', 'answers' => array( 'Slack Name' => 'studente-chat', 'Main Contribution Team' => 'Polyglots', 'Personal Website URL' => 'https://student-e.example.test' ), 'registration' => array( 'Your field of study' => 'Design' ) ),
	array( 'students' => 'recSTUDENTE000001', 'reports' => 'recREPORTE0000001' )
);
$e_f  = rec_enrollment(
	16,
	array( 'key' => 'recREPORTF0000001', 'name' => 'Student F', 'email' => 'student.f@example.test', 'username' => 'studentf', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'institution' => $school_b, 'mentor' => 'recMENTORF0000001', 'start' => '2026-10-01' ),
	array( 'students' => 'recSTUDENTF000001', 'reports' => 'recREPORTF0000001' )
);

// The copies' counts are read once a request; this case adds two program rows, so the cache is emptied first.
$counts_cache = new ReflectionProperty( 'WPCPM_Students_Sync', 'counts' );
if ( PHP_VERSION_ID < 80100 ) {
	$counts_cache->setAccessible( true );
}
$counts_cache->setValue( null, null );

$both = static function ( $method, array $args ) {
	$copies = call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $args, array( 'copies' ) ) );
	$record = call_user_func_array( array( 'WPCPM_People', $method ), array_merge( $args, array( 'record' ) ) );
	return array( $copies instanceof WP_User ? $copies->ID : $copies, $record instanceof WP_User ? $record->ID : $record );
};
$agree = static function ( $label, $method, array $args, $want ) use ( $both ) {
	$pair = $both( $method, $args );
	ck( $label, array( $pair[0] === $pair[1], $pair[1] ), array( true, $want ) );
};
$agree( 'program_row(): Student E\'s record answer equals the copy, key for key', 'program_row', array( 15 ), $program_e );
$agree( 'program_row(): Student F\'s', 'program_row', array( 16 ), $program_f );
$agree( 'mentor_card(): Student E\'s', 'mentor_card', array( 15 ), $card_e );
$agree( 'mentor_card(): Student F\'s', 'mentor_card', array( 16 ), $card_f );
$agree( 'mentees_of(): Mentor E\'s', 'mentees_of', array( 25 ), array( $row_e ) );
$agree( 'mentees_of(): Mentor F\'s', 'mentees_of', array( 26 ), array( $row_f ) );
// The record files a row by its enrollment's key, the copies by the Students ID it came from: else the same rows.
$roster_e_record = array_replace( $roster_e, array( 'record_id' => 'recREPORTE0000001' ) );
$roster_f_record = array_replace( $roster_f, array( 'record_id' => 'recREPORTF0000001' ) );
ck( 'roster_rows(): School B\'s, the copies\' rows, each filed and named by its enrollment\'s key in the record', $both( 'roster_rows', array( $school_b ) ), array( array( 'recSTUDENTE000001' => $roster_e, 'recSTUDENTF000001' => $roster_f ), array( 'recREPORTE0000001' => $roster_e_record, 'recREPORTF0000001' => $roster_f_record ) ) );
$agree( 'user_for_key(): Student E\'s key', 'user_for_key', array( 'recREPORTE0000001' ), 15 );
$agree( 'user_for_key(): Student F\'s key', 'user_for_key', array( 'recREPORTF0000001' ), 16 );
foreach ( array( 15, 16 ) as $user ) {
	$agree( 'is_student(): account ' . $user, 'is_student', array( $user ), true );
}
foreach ( array( 25, 26 ) as $user ) {
	$agree( 'is_mentor(): account ' . $user, 'is_mentor', array( $user ), true );
}
$agree( 'counts_by_status(), over the whole site', 'counts_by_status', array(), array( 'Designer Track' => 2, 'Paused' => 1, 'Developer Track' => 1 ) );
// The two shapes differ where 4.7 says they do: the copies hold no post, no country and no start for a mentor, and an
// enrollment's row from the copies is four fields. They agree on what A19 compares (item 68).
$compared = static function ( $rows, array $fields ) {
	return array_map(
		static function ( $row ) use ( $fields ) {
			$kept = array();
			foreach ( $fields as $field ) {
				$kept[ $field ] = is_array( $row ) && array_key_exists( $field, $row ) ? $row[ $field ] : 'missing';
			}
			return $kept;
		},
		$rows
	);
};
$pair = $both( 'mentors', array( '' ) );
ck( 'mentors(): the same mentors in the same order, on key, state, account, name and address', array( $compared( $pair[0], array( 'key', 'state', 'user_id', 'name', 'email' ) ) === $compared( $pair[1], array( 'key', 'state', 'user_id', 'name', 'email' ) ), array_column( $pair[1], 'key' ) ), array( true, array( 'recMENTORA0000001', 'recMENTORB0000001', 'recMENTORE0000001', 'recMENTORF0000001' ) ) );
$pair = $both( 'mentor', array( 'recMENTORE0000001' ) );
ck( 'mentor(): Mentor E, on the same fields', $compared( array( $pair[0] ), array( 'key', 'state', 'user_id', 'name', 'email' ) ) === $compared( array( $pair[1] ), array( 'key', 'state', 'user_id', 'name', 'email' ) ), true );
$pair = $both( 'enrollments_of', array( 15 ) );
ck( 'enrollments_of(): Student E\'s one enrollment, on key, account and state', $compared( $pair[0], array( 'key', 'user_id', 'state' ) ) === $compared( $pair[1], array( 'key', 'user_id', 'state' ) ), true );

echo "\n=== One enrollment's mentor changed in the record only ===\n";

rec_set( $e_e, WPCPM_Enrollments::META_MENTOR, 'recMENTORF0000001' );
$moved = array( $row_e, $row_f );
usort( $moved, array( 'WPCPM_Mentors_Sync', 'compare_mentees' ) );
ck( 'mentees_of( record ) of Mentor E is its copy less Student E', array( $both( 'mentees_of', array( 25 ) ) ), array( array( array( $row_e ), array() ) ) );
ck( 'mentees_of( record ) of Mentor F is its copy and Student E, in the sync\'s order', array( $both( 'mentees_of', array( 26 ) ) ), array( array( array( $row_f ), $moved ) ) );
ck( 'program_row( record ) of Student E still equals its copy: the program row holds no mentor', $both( 'program_row', array( 15 ) ), array( $program_e, $program_e ) );
ck( 'mentor_card( record ) of Student E is Mentor F\'s card, the copy still Mentor E\'s: the one place the student\'s side shows the mentor', $both( 'mentor_card', array( 15 ) ), array( $card_e, $card_f ) );
ck( 'roster_rows( record ) differs on Student E\'s mentor name alone', $both( 'roster_rows', array( $school_b ) ), array( array( 'recSTUDENTE000001' => $roster_e, 'recSTUDENTF000001' => $roster_f ), array( 'recREPORTE0000001' => array_replace( $roster_e_record, array( 'mentor_name' => 'Mentor F' ) ),'recREPORTF0000001' => $roster_f_record ) ) );
rec_set( $e_e, WPCPM_Enrollments::META_MENTOR, 'recMENTORE0000001' );

unset( $GLOBALS['users'][15], $GLOBALS['users'][16], $GLOBALS['users'][25], $GLOBALS['users'][26], $GLOBALS['umeta'][15], $GLOBALS['umeta'][16], $GLOBALS['umeta'][25], $GLOBALS['umeta'][26] );
$counts_cache->setValue( null, null );

echo "\n=== The public face (4.7) ===\n";

$class = new ReflectionClass( 'WPCPM_People' );
ck( 'a final class', $class->isFinal(), true );
ck( 'its public constants are 4.7\'s three, and any other is private', array_values( array_map( static function ( $c ) { return $c->getName(); }, array_filter( $class->getReflectionConstants(), static function ( $c ) { return $c->isPublic(); } ) ) ), array( 'SETTING', 'SOURCE_COPIES', 'SOURCE_RECORD' ) );
ck( 'only private static deletion tokens are stored', array_map( static function ( $property ) { return array( $property->getName(), $property->isPrivate(), $property->isStatic() ); }, $class->getProperties() ), array( array( 'deletion_guards', true, true ) ) );
$face = array();
foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$params = array();
	foreach ( $method->getParameters() as $param ) {
		$params[] = '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
	}
	$type   = $method->getReturnType();
	$face[] = ( $method->isStatic() ? 'static ' : '' ) . $method->getName() . '( ' . implode( ', ', $params ) . ' ): ' . ( null === $type ? 'none' : ( $type->allowsNull() && 'null' !== $type->getName() ? '?' : '' ) . $type->getName() );
}
ck(
	'its public methods are 4.7\'s and the listener of an account\'s deletion, with their parameters and return types, in its order',
	$face,
	array(
		'static on_site(  ): bool',
		'static on_site_fresh(  ): bool',
		'static source( $source = \'\' ): string',
		'static program_row( $user_id, $source = \'\' ): array',
		'static enrollments_of( $user_id, $source = \'\' ): array',
		'static enrollment( $key, $source = \'\' ): ?array',
		'static enrollments( $keys ): array',
		'static user_for_key( $key, $source = \'\' ): ?WP_User',
		'static mentor_card( $user_id, $source = \'\' ): array',
		'static mentees_of( $mentor_user_id, $source = \'\' ): array',
		'static roster_rows( $institution, $source = \'\' ): array',
		'static is_student( $user, $source = \'\' ): bool',
		'static is_mentor( $user, $source = \'\' ): bool',
		'static mentor( $key, $source = \'\' ): ?array',
		'static mentors( $state = \'\', $source = \'\' ): array',
		'static counts_by_status( $source = \'\' ): array',
		'static counts_by_track(  ): array',
		'static count_on_track( $track ): array',
		'static has_card( $user, $source = \'\' ): bool',
		'static access_of( $key, $viewer = NULL ): string',
		'static may_turn_on( $options = array (
) ): none',
		'static init(  ): void',
		'static on_account_deleted( $user_id, $reassign = NULL, $user = NULL ): void',
		'static after_account_deleted( $user_id ): void',
		'static release_deletion_guards(  ): void',
	)
);
ck(
	'the five copy readers are public, with the getters\' parameters',
	array_map(
		static function ( $pair ) {
			$method = new ReflectionMethod( $pair[0], $pair[1] );
			return array( $method->isPublic() && $method->isStatic(), array_map( static function ( $p ) { return $p->getName(); }, $method->getParameters() ) );
		},
		array( array( 'WPCPM_Students_Sync', 'program_copy' ), array( 'WPCPM_Students_Sync', 'mentor_copy' ), array( 'WPCPM_Students_Sync', 'record_copy_user' ), array( 'WPCPM_Students_Sync', 'counts_copy' ), array( 'WPCPM_Mentors_Dashboard', 'mentees_copy' ) )
	),
	array( array( true, array( 'user_id' ) ), array( true, array( 'user_id' ) ), array( true, array( 'record_id' ) ), array( true, array() ), array( true, array( 'user_id' ) ) )
);

echo "\n=== Read off the files: the doors, the copy readers, no loop ===\n";

/**
 * A function's body in a file's source, between its braces, trimmed; '' when there is none.
 *
 * @param string $src  Source.
 * @param string $name Function name.
 * @return string
 */
function body_of( $src, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)[^{]*\{/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}
	$start = $m[0][1] + strlen( $m[0][0] );
	$depth = 1;
	for ( $i = $start, $n = strlen( $src ); $i < $n; $i++ ) {
		if ( '{' === $src[ $i ] ) {
			++$depth;
		} elseif ( '}' === $src[ $i ] && 0 === --$depth ) {
			return trim( substr( $src, $start, $i - $start ) );
		}
	}
	return '';
}

$sync_src   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php' );
$mentor_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php' );
$people_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php' );
$doors      = array(
	array( $sync_src, 'get_program', 'program_row( $user_id )', 'program_copy( $user_id )' ),
	array( $sync_src, 'get_mentor', 'mentor_card( $user_id )', 'mentor_copy( $user_id )' ),
	array( $sync_src, 'user_for_record', 'user_for_key( $record_id )', 'record_copy_user( $record_id )' ),
	array( $sync_src, 'counts_by_status', 'counts_by_status()', 'counts_copy()' ),
	array( $mentor_src, 'get_mentees', 'mentees_of( $user_id )', 'mentees_copy( $user_id )' ),
);
foreach ( array( 'heal', 'mentor_side_row', 'mentor_user_id' ) as $helper ) {
	$body = body_of( $sync_src, $helper );
	ck( 'program_copy()\'s helper ' . $helper . '() holds a body, and names neither WPCPM_People nor a door', array( '' !== $body, false !== strpos( $body, 'WPCPM_People' ), (bool) preg_match( '/::(get_program|get_mentor|user_for_record|counts_by_status|get_mentees)\s*\(/', $body ) ), array( true, false, false ) );
}
foreach ( $doors as $door ) {
	ck( $door[1] . '() is the guarded call, and nothing else', body_of( $door[0], $door[1] ), "return class_exists( 'WPCPM_People' ) ? WPCPM_People::" . $door[2] . ' : self::' . $door[3] . ';' );
	$copy = substr( $door[3], 0, strpos( $door[3], '(' ) );
	$body = body_of( $door[0], $copy );
	ck( $copy . '() holds a body, and names neither WPCPM_People nor a door', array( '' !== $body, false !== strpos( $body, 'WPCPM_People' ), (bool) preg_match( '/::(get_program|get_mentor|user_for_record|counts_by_status|get_mentees)\s*\(/', $body ) ), array( true, false, false ) );
}
$people_code = preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $people_src );

// The one listener, read apart: it hands an account's deletion to the stores' writers, so the reader's pins below are
// of the class without it, and its own calls are pinned here.
$listener_code = '';
foreach ( array( 'init', 'on_account_deleted', 'after_account_deleted', 'release_deletion_guards' ) as $listener ) {
	if ( preg_match( '/public static function ' . $listener . '\s*\([^)]*\)[^{]*\{/', $people_code, $m, PREG_OFFSET_CAPTURE ) ) {
		$from = $m[0][1];
		$body = body_of( substr( $people_code, $from ), $listener );
		$to   = strpos( $people_code, $body, $from ) + strlen( $body );
		$to   = strpos( $people_code, '}', $to ) + 1;

		$listener_code .= substr( $people_code, $from, $to - $from ) . "\n";
		$people_code    = substr( $people_code, 0, $from ) . substr( $people_code, $to );
	}
}
preg_match_all( '/(WPCPM_[A-Za-z_]+)::([a-z_]+)\s*\(/', $listener_code, $listener_called, PREG_SET_ORDER );
$listener_calls = array();
foreach ( $listener_called as $call ) {
	$listener_calls[ $call[1] . '::' . $call[2] ] = true;
}
$listener_calls = array_keys( $listener_calls );
sort( $listener_calls );
ck( 'the listener of an account\'s deletion asks the freeze and the views\' batch, and reads each mentor record and calls the coordinated release, and nothing else of the plugin', $listener_calls, array( 'WPCPM_Enrollments::account_guard_name', 'WPCPM_Enrollments::release_account', 'WPCPM_Lock::release', 'WPCPM_Lock::take', 'WPCPM_Mentor_Records::get', 'WPCPM_People_Freeze::holds', 'WPCPM_People_Keys::is_mentor_key', 'WPCPM_People_Views::batch' ) );
ck( 'init() hooks deletion and its cleanup', body_of( $listener_code, 'init' ), "add_action( 'delete_user', array( __CLASS__, 'on_account_deleted' ), 5, 3 );\n\t\tadd_action( 'deleted_user', array( __CLASS__, 'after_account_deleted' ), 5, 1 );\n\t\tadd_action( 'shutdown', array( __CLASS__, 'release_deletion_guards' ), 5 );" );
preg_match_all( '/(WPCPM_[A-Za-z_]+)::([a-z_]+)\s*\(/', $people_code, $called, PREG_SET_ORDER );
$calls = array();
foreach ( $called as $call ) {
	$calls[ $call[1] . '::' . $call[2] ] = true;
}
$calls = array_keys( $calls );
sort( $calls );
ck(
	'the reader calls the copy readers and the copies\' own readers, the record\'s readers and the views\' builders, never a door or a writer',
	$calls,
	array( 'WPCPM_Enrollment_States::airtable_words', 'WPCPM_Enrollment_States::closed_states', 'WPCPM_Enrollment_States::current_states', 'WPCPM_Enrollment_States::from_airtable', 'WPCPM_Enrollment_States::is_current', 'WPCPM_Enrollment_States::states', 'WPCPM_Enrollments::by_person', 'WPCPM_Enrollments::find_by_key', 'WPCPM_Enrollments::get', 'WPCPM_Enrollments::on_track', 'WPCPM_Mentor_Records::find_by_key', 'WPCPM_Mentor_Records::for_user', 'WPCPM_Mentor_Records::get', 'WPCPM_Mentors_Dashboard::all_mentors', 'WPCPM_Mentors_Dashboard::is_mentor', 'WPCPM_Mentors_Dashboard::mentees_copy', 'WPCPM_People_Guard::facts', 'WPCPM_People_Guard::judge', 'WPCPM_People_Views::account_keys_for', 'WPCPM_People_Views::list_view', 'WPCPM_People_Views::mentees_for', 'WPCPM_People_Views::mentor_rows', 'WPCPM_People_Views::roster_rows_for', 'WPCPM_Roles::resolve_user', 'WPCPM_Roster_Index::rows', 'WPCPM_Settings::get_value', 'WPCPM_Students_Dashboard::is_student', 'WPCPM_Students_Sync::counts_copy', 'WPCPM_Students_Sync::mentor_copy', 'WPCPM_Students_Sync::program_copy', 'WPCPM_Students_Sync::record_copy_user', 'WPCPM_Tracks::live' )
);
ck( 'and none of those is a door, a view\'s writer, the stored list\'s writer, or a lookup by address', (bool) preg_match( '/::(get_program|get_mentor|user_for_record|counts_by_status|get_mentees|write_[a-z_]+|by_email|current_of)\s*\(/', $people_code ), false );
ck( 'and it writes nothing: no update, add or delete call, no mail, no Airtable request', (bool) preg_match( '/\b(update_|add_|delete_|wp_mail|wp_insert|wp_update|WPCPM_Airtable)/', $people_code ), false );
ck( 'its source declares three constants without a visibility, 4.7\'s, and every other one private const', array( preg_match_all( '/^\s*const\s/m', $people_code ), preg_match_all( '/^\s*(public|protected)\s+const\s/m', $people_code ) ), array( 3, 0 ) );
ck( 'no dash a copy rule refuses, in the class or this suite', (bool) preg_match( '/\x{2014}|\x{2013}/u', $people_src . file_get_contents( __FILE__ ) ), false );

echo "\n=== has_card() and access_of() (release 2) ===\n";

// A school's member is told apart by the record ID on the account; the class is stood in when this suite has not
// loaded it, declared here so nothing before this point sees it.
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	class WPCPM_Institution_Members {
		const META_RECORD_ID = 'wpcpm_institution_record_id';
	}
}

/** Whether an account holds a capability: the suite's own grants, by account. */
function user_can( $user, $capability ) {
	$id = is_object( $user ) ? (int) $user->ID : (int) $user;
	return in_array( $capability, $GLOBALS['caps'][ $id ] ?? array(), true );
}

$has_card = static function ( $user, $source = '' ) {
	return method_exists( 'WPCPM_People', 'has_card' ) ? WPCPM_People::has_card( $user, $source ) : 'no has_card()';
};
$access_of = static function ( $key, $viewer = null ) {
	return method_exists( 'WPCPM_People', 'access_of' ) ? WPCPM_People::access_of( $key, $viewer ) : 'no access_of()';
};

// The accounts of the record's states: one enrollment each.
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => false );
$card_states = array( 'registered', 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed', 'spam' );
$card_users  = array();
foreach ( $card_states as $i => $card_state ) {
	$card_user                      = 60 + $i;
	$GLOBALS['users'][ $card_user ] = new WP_User( $card_user, 'Student S' . $i, 'student.s' . $i . '@example.test', array( 'subscriber' ) );
	$card_users[ $card_state ]      = $card_user;
	rec_enrollment( $card_user, array( 'key' => sprintf( 'recREPORTS%07d', $i ), 'name' => 'Student S' . $i, 'email' => 'student.s' . $i . '@example.test', 'state' => $card_state ) );
}
$GLOBALS['users'][70] = new WP_User( 70, 'Student V', 'student.v@example.test', array( 'subscriber' ) );
rec_enrollment( 70, array( 'key' => 'recREPORTV0000001', 'name' => 'Student V', 'email' => 'student.v@example.test', 'state' => 'enrolled' ), array(), WPCPM_People_Keys::STATUS_REMOVED );

ck( 'has_card() from the copies is is_student() for Student A, B and C', array( $has_card( 11, 'copies' ), $has_card( 12, 'copies' ), $has_card( 13, 'copies' ) ), array( WPCPM_Students_Dashboard::is_student( 11 ), WPCPM_Students_Dashboard::is_student( 12 ), WPCPM_Students_Dashboard::is_student( 13 ) ) );
ck( 'and with the setting off and no source, the same', array( $has_card( 11 ), $has_card( 13 ), $has_card( 60 ) ), array( WPCPM_Students_Dashboard::is_student( 11 ), WPCPM_Students_Dashboard::is_student( 13 ), WPCPM_Students_Dashboard::is_student( 60 ) ) );
$card_answers = array();
foreach ( $card_users as $card_state => $card_user ) {
	$card_answers[ $card_state ] = $has_card( $card_user, 'record' );
}
ck( 'has_card() from the record: true for the author of an enrollment at every state but Waiting for a decision and Spam', $card_answers, array( 'registered' => false, 'enrolled' => true, 'paused' => true, 'pending' => true, 'graduated' => true, 'dropped_out' => true, 'not_moving_forward' => true, 'failed' => true, 'spam' => false ) );
ck( 'false for the author of a removed one alone, and for an account that does not exist (an author that is gone, nobody)', array( $has_card( 70, 'record' ), $has_card( 98, 'record' ), $has_card( 99, 'record' ) ), array( false, false, false ) );

// access_of(): one enrollment of Student W with an accessibility need, Mentor A's.
$access_text          = 'Rampă de acces';
$GLOBALS['users'][71] = new WP_User( 71, 'Student W', 'student.w@example.test', array( 'subscriber' ) );
$GLOBALS['users'][72] = new WP_User( 72, 'Administrator A', 'administrator.a@example.test', array( 'administrator' ) );
$GLOBALS['users'][73] = new WP_User( 73, 'School Member A', 'member.a@example.test', array( 'wpcpm_institution' ) );
$GLOBALS['caps'][72]  = array( WPCPM_Roles::CAP_MANAGE );
$GLOBALS['caps'][73]  = array( WPCPM_Roles::CAP_MANAGE );
$GLOBALS['umeta'][73] = array( WPCPM_Institution_Members::META_RECORD_ID => 'recSCHOOLA0000001' );
$access_key           = 'recREPORTW0000001';
rec_enrollment( 71, array( 'key' => $access_key, 'name' => 'Student W', 'email' => 'student.w@example.test', 'state' => 'enrolled', 'mentor' => 'recMENTORA0000001', 'access' => $access_text ) );
ck( 'from the copies (the setting off), \'\' for every viewer, the enrollment\'s own account and an Administrator among them', array( $access_of( $access_key, 71 ), $access_of( $access_key, 72 ) ), array( '', '' ) );
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => true );
ck( 'access_of() from the record is read by the enrollment\'s own account, by the account of its mentor\'s active record and by an account that may manage the program', array( $access_of( $access_key, 71 ), $access_of( $access_key, 21 ), $access_of( $access_key, $GLOBALS['users'][72] ) ), array( $access_text, $access_text, $access_text ) );
$GLOBALS['current'] = $GLOBALS['users'][71];
ck( 'with no viewer given, the current account is the viewer', $access_of( $access_key ), $access_text );
$GLOBALS['current'] = new WP_User( 0 );
ck( 'and with nobody signed in, \'\'', $access_of( $access_key ), '' );
ck( 'another student, a school\'s member who may manage the program, and an account that does not exist read \'\'', array( $access_of( $access_key, 12 ), $access_of( $access_key, 73 ), $access_of( $access_key, 99 ) ), array( '', '', '' ) );
rec_set( $mr_a, WPCPM_Mentor_Records::FIELDS['state'], 'inactive' );
ck( 'the mentor of an inactive record reads \'\'', $access_of( $access_key, 21 ), '' );
rec_set( $mr_a, WPCPM_Mentor_Records::FIELDS['state'], 'active' );
ck( 'a key no live enrollment holds reads \'\'', array( $access_of( 'recNOBODY00000001', 72 ), $access_of( 'recREPORTV0000001', 72 ) ), array( '', '' ) );
ck( 'the answers of enrollment() and enrollments_of() still hold access \'\'', array( WPCPM_People::enrollment( $access_key, 'record' )['access'] ?? 'none', WPCPM_People::enrollments_of( 71, 'record' )[0]['access'] ?? 'none' ), array( '', '' ) );
$GLOBALS['opts'][ $opt ] = array( 'people_on_site' => false );

echo "\n=== The second process: the doors with the class left out ===\n";

$lines = array();
$code  = 1;
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --without-people 2>&1', $lines, $code );
$last = '';
foreach ( $lines as $line ) {
	if ( '' !== trim( $line ) ) {
		$last = trim( $line );
	}
	if ( 0 === strpos( $line, 'FAIL' ) ) {
		echo '  ' . $line . "\n";
	}
}
echo '  ' . $last . "\n";
ck( 'it passes, every door answering the same literals', array( $code, 0 === strpos( $last, 'ALL PASS (' ) ), array( 0, true ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
