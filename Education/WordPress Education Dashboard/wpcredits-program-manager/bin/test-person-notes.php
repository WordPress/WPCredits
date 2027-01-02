<?php
/**
 * Administrators' notes about a person (Students and mentors off Airtable, release 1, task A8): one private
 * post of the type `wpcpm_person_note` per note, keyed by an enrollment key or a mentor key, added and never
 * edited.
 *
 * What is pinned here and why:
 *
 * - **The type is invisible everywhere.** Private, not public, not queryable, not searchable, no UI, no REST
 *   route, no archive, no rewrite, no query variable, out of the export file, never deleted with a user, and
 *   a capability pair of its own that nobody is granted.
 * - **`add()` keeps what it is given**, for an enrollment key and for a mentor key the site holds: the text
 *   (trimmed, as typed), the author's account or the name it came with, the date given (UTC) or now, and the
 *   source. It refuses a key the site does not know (an institution's record ID, a lead key, a malformed
 *   key, a removed person's key), an empty text, and one over 5,000 characters (5,000 is taken).
 * - **`for_key()` reads newest first,** the ID breaking a tie; `count_for()` counts the same notes;
 *   `has_source()` tells an import whether a note it would write is already there.
 * - **`remove_for()`** gives every note of a key `wpcpm_removed` and says how many; a removed note counts as
 *   gone for every reader.
 * - **A note half written is read by nobody.** The key is written last: a note whose meta write was refused,
 *   or whose request died half way, has no key, so no reader answers it and `has_source()` does not find it,
 *   and the next add writes a whole one. Nothing is deleted for it.
 * - **A note is never edited:** the class calls no `update_post_meta()`, and `wp_update_post()` once, in
 *   `remove_for()`, for the status alone.
 * - **The words survive the round trip,** in every script, a quote and a backslash, byte for byte.
 * - **Every query names its statuses**; none asks for `any`.
 * - **`delete_all()`** removes every note at both statuses, a removed one included. Uninstall only.
 * - **`delete_for()`**, for the eraser of WordPress's privacy tools, deletes for good every note of one key, the key
 *   trimmed and compared exactly: at both statuses, and a note half written under it (its title the key, no key
 *   written). Another key's notes stay, one a letter case apart among them, whole or half written. It answers how
 *   many it deleted and how many it could not: a delete the database refused, or a note still there when read
 *   again after it.
 * - **Nothing calls `add()`** outside this class and this suite in release 1 (read off `includes/`).
 * - **Nothing leaves the site:** no email, no option.
 *
 * The suite runs on the real `WPCPM_Enrollments`, whose `find_by_key()` the notes ask directly: the enrollments
 * the site holds are its posts, put straight into the stand-in's tables. The status `wpcpm_removed` is registered
 * by that class's own `register_post_status()`, as `init` does. The query stand-in drops a status not registered
 * when it runs, as WP_Query does (plan section 11, item 32).
 *
 * Run from the plugin root:  php bin/test-person-notes.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_types']    = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['hooks']         = array();
$GLOBALS['users']         = array();
$GLOBALS['calls']         = array();
$GLOBALS['queries']       = array();
$GLOBALS['mails']         = array();
$GLOBALS['clock']         = '2026-11-30 10:00:00';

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
	public $ID            = 0;
	public $post_type     = 'post';
	public $post_status   = 'draft';
	public $post_title    = '';
	public $post_name     = '';
	public $post_author   = '0';
	public $post_date     = '0000-00-00 00:00:00';
	public $post_date_gmt = '0000-00-00 00:00:00';
}

/** A request that dies: once more writes are asked for than `$GLOBALS['kill_after']` allows, the next one never lands. */
class Killed extends Exception {}

function wpcpm_test_tick() {
	$GLOBALS['ticks'] = isset( $GLOBALS['ticks'] ) ? $GLOBALS['ticks'] + 1 : 1;

	if ( isset( $GLOBALS['kill_after'] ) && null !== $GLOBALS['kill_after'] && $GLOBALS['ticks'] > $GLOBALS['kill_after'] ) {
		throw new Killed( 'killed' );
	}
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

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback );
}

function do_action( $hook, ...$args ) {
	wpcpm_test_call( 'do_action', array( $hook ) );
}

function register_post_type( $type, $args ) {
	$GLOBALS['post_types'][ $type ] = $args;
}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

function update_meta_cache( $type, $ids ) {}

function current_time( $type, $gmt = false ) {
	return $GLOBALS['clock'];
}

// The site's zone, two hours ahead, so a check sees the local column is not the UTC one.
function get_date_from_gmt( $date, $format = 'Y-m-d H:i:s' ) {
	return gmdate( $format, strtotime( $date . ' UTC' ) + 2 * 3600 );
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

function get_userdata( $id ) {
	return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_insert_post', $postarr );
	wpcpm_test_tick();

	if ( ! empty( $GLOBALS['insert_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_date', 'post_date_gmt' ) as $field ) {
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

// One row per key, as the class writes them: `$single` answers the row or '', a list answers the rows, as core does.
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$held = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	if ( $single ) {
		return $held ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : '';
	}

	return $held ? array( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) : array();
}

// A scalar comes back from post meta as a string, as core gives it (false and null as ''); an array is
// serialized and comes back with its own types.
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return null === $value ? '' : (string) $value;
}

// As core's: false for a write the database refuses, and false too for a value already held.
function update_post_meta( $id, $key, $value ) {
	wpcpm_test_call( 'update_post_meta', array( $id, $key ) );
	wpcpm_test_tick();
	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}
	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) && serialize( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) === serialize( $value ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $value;
	return true;
}

// As core's: false for a write the database refuses, and false for a unique key the post already holds.
function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key ) );
	wpcpm_test_tick();
	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}
	if ( $unique && isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = wpcpm_test_as_meta( wp_unslash( $value ) );
	return 1000 + (int) $id;
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return true;
}

// As core's: the post deleted, and true. A delete the suite plants to fail answers false and deletes nothing, as one
// the database refuses; one planted to stay answers true and deletes nothing, as one a filter stopped would.
function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );

	if ( isset( $GLOBALS['delete_fails'][ (int) $id ] ) ) {
		return 'refused' === $GLOBALS['delete_fails'][ (int) $id ] ? false : true;
	}

	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );
	return true;
}

function wp_trash_post( $id ) {
	wpcpm_test_call( 'wp_trash_post', array( $id ) );
	return false;
}

function update_option( $name, $value, $autoload = null ) {
	wpcpm_test_call( 'update_option', array( $name ) );
	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name ) );
	return true;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
}

/** The statuses a query knows: WordPress's own, and those registered so far in this request. */
function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

/**
 * The query, stood in: by type, by the statuses named (an unregistered one dropped, as WP_Query drops it), by
 * title (without regard to letter case, as the database), by author and by one meta pair, in post ID order. It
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
			// As WP_Query: a status not registered when the query runs is dropped from its list (item 32).
			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( (string) $post->post_title, (string) $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$have = get_post_meta( $post->ID, $args['meta_key'], true );

			// The database compares a meta value without regard to letter case, so the stand-in does too.
			if ( '' === $have || 0 !== strcasecmp( (string) $have, (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) ) ) {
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

	foreach ( array( 'numberposts', 'posts_per_page' ) as $limit ) {
		if ( isset( $args[ $limit ] ) && (int) $args[ $limit ] > 0 ) {
			$out = array_slice( $out, 0, (int) $args[ $limit ] );
		}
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

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';

// The status is registered by its real call, as `init` does: the class under test writes it and never registers it.
WPCPM_Enrollments::register_post_status();

/**
 * An enrollment as the site holds it, put straight into the stand-in's tables: a private post whose title is its key,
 * the key under its meta key, and the old Airtable row it came from, if any, as `WPCPM_Enrollments` keeps it.
 *
 * @param int    $id       The post ID.
 * @param string $key      The enrollment key.
 * @param string $airtable `students:rec...` or `reports:rec...`, '' for none.
 */
function enrollment_post( $id, $key, $airtable = '' ) {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = 'private';
	$post->post_title  = $key;

	$GLOBALS['posts'][ $id ]                                   = $post;
	$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_KEY ] = $key;

	if ( '' !== $airtable ) {
		$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_AIRTABLE ] = $airtable;
	}
}

$total = 0;
$fails = 0;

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

function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

function code_of( $answer ) {
	return $answer instanceof WP_Error ? $answer->get_error_code() : ( is_int( $answer ) ? 'kept' : gettype( $answer ) );
}

function note_ids( array $notes ) {
	return array_map(
		static function ( $note ) {
			return $note['id'];
		},
		$notes
	);
}

function note_posts() {
	return array_keys(
		array_filter(
			$GLOBALS['posts'],
			static function ( $p ) {
				return 'wpcpm_person_note' === $p->post_type;
			}
		)
	);
}

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-person-notes.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

$src = (string) file_get_contents( $class_file );

foreach ( array( 7, 8 ) as $uid ) {
	$user               = new stdClass();
	$user->ID           = $uid;
	$user->display_name = 'Administrator ' . chr( 58 + $uid );
	$GLOBALS['users'][ $uid ] = $user;
}

// The people the site holds: two enrollments (an Airtable one and a site one) and a mentor record of the
// real class, one mentor removed.
$student_a = 'recSTUA000000000A';
$student_b = 'enrSTUb000000000B';
$mentor_a  = 'mntMNTa000000000A';
$mentor_x  = 'recMNTX000000000X';
$school    = 'recINST000000001A';
$lead      = 'lead-5';

enrollment_post( 501, $student_a );
enrollment_post( 502, $student_b );

// A third enrollment, made on the site, that an old Students ID still finds (4.4): release 2's import brings the
// Students table's Notes cells under that old ID.
$student_c     = 'enrSTUc000000000C';
$student_c_old = 'recSTUCOLD000000C';
enrollment_post( 503, $student_c, 'students:' . $student_c_old );

$GLOBALS['calls'] = array();
WPCPM_Mentor_Records::fill( array( 'key' => $mentor_a, 'state' => 'active', 'name' => 'Mentor A', 'user_id' => 0 ), 'h-a' );
WPCPM_Mentor_Records::fill( array( 'key' => $mentor_x, 'state' => 'active', 'name' => 'Mentor X', 'user_id' => 0 ), 'h-x' );
WPCPM_Mentor_Records::remove( $mentor_x );

echo "=== The type is invisible everywhere ===\n";

WPCPM_Person_Notes::init();
ck( 'init() registers the type on init', $GLOBALS['hooks'], array( array( 'init', array( 'WPCPM_Person_Notes', 'register_post_type' ) ) ) );

WPCPM_Person_Notes::register_post_type();
$args = isset( $GLOBALS['post_types']['wpcpm_person_note'] ) ? $GLOBALS['post_types']['wpcpm_person_note'] : array();
ck(
	'the constants, as 4.6 names them',
	array( WPCPM_Person_Notes::POST_TYPE, WPCPM_Person_Notes::MAX_LENGTH, WPCPM_Person_Notes::META_FOR, WPCPM_Person_Notes::META_AUTHOR, WPCPM_Person_Notes::META_AUTHOR_NAME, WPCPM_Person_Notes::META_SOURCE, WPCPM_Person_Notes::META_TEXT, WPCPM_Person_Notes::READ_STATUSES, WPCPM_Person_Notes::ALL_STATUSES ),
	array( 'wpcpm_person_note', 5000, '_wpcpm_pnote_for', '_wpcpm_pnote_author', '_wpcpm_pnote_author_name', '_wpcpm_pnote_source', '_wpcpm_pnote_text', array( 'private' ), array( 'private', 'wpcpm_removed' ) )
);
ck( 'the type name fits WordPress\'s twenty characters', strlen( WPCPM_Person_Notes::POST_TYPE ) <= 20, true );
ck(
	'private: not public, not queryable, not searchable, no UI, no REST, no archive, no rewrite, no query variable, not exported, not deleted with a user',
	array(
		$args['public'] ?? null,
		$args['publicly_queryable'] ?? null,
		$args['exclude_from_search'] ?? null,
		$args['show_ui'] ?? null,
		$args['show_in_menu'] ?? null,
		$args['show_in_rest'] ?? null,
		$args['show_in_nav_menus'] ?? null,
		$args['can_export'] ?? null,
		$args['has_archive'] ?? null,
		$args['rewrite'] ?? null,
		$args['query_var'] ?? null,
		$args['delete_with_user'] ?? null,
	),
	array( false, false, true, false, false, false, false, false, false, false, false, false )
);
ck( 'a capability pair of its own, its meta caps mapped', array( $args['capability_type'] ?? null, $args['map_meta_cap'] ?? null ), array( array( 'wpcpm_person_note', 'wpcpm_person_notes' ), true ) );

$reflection = new ReflectionClass( 'WPCPM_Person_Notes' );
$public     = array_map(
	static function ( $c ) {
		return $c->getName();
	},
	array_filter(
		$reflection->getReflectionConstants(),
		static function ( $c ) {
			return $c->isPublic();
		}
	)
);
sort( $public );
ck( 'no public constant beyond 4.6\'s nine (section 11, item 12)', array_values( $public ), array( 'ALL_STATUSES', 'MAX_LENGTH', 'META_AUTHOR', 'META_AUTHOR_NAME', 'META_FOR', 'META_SOURCE', 'META_TEXT', 'POST_TYPE', 'READ_STATUSES' ) );
$methods = array_map(
	static function ( $m ) {
		return $m->getName();
	},
	array_filter(
		$reflection->getMethods( ReflectionMethod::IS_PUBLIC ),
		static function ( $m ) {
			return 'WPCPM_Person_Notes' === $m->getDeclaringClass()->getName();
		}
	)
);
sort( $methods );
ck( 'the public methods include the source text reader, every one static', array( $methods, count( array_filter( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ), static function ( $m ) { return ! $m->isStatic(); } ) ) ), array( array( 'add', 'count_for', 'delete_all', 'delete_for', 'delete_imported', 'for_key', 'has_source', 'held_for', 'init', 'register_post_type', 'remove_for', 'text_of_source' ), 0 ) );
ck( 'the class is final', $reflection->isFinal(), true );

echo "\n=== add() keeps what it is given ===\n";

$GLOBALS['calls'] = array();
$first            = WPCPM_Person_Notes::add( $student_a, '  Asked for a later start date.  ', 7, array( 'date' => '2026-11-02 09:15:00' ) );
ck( 'a note for an enrollment key is a post ID', is_int( $first ) && $first > 0, true );
$post = is_int( $first ) ? get_post( $first ) : null;
ck( 'a private post of the type, titled by its key alone, naming nobody as its author', $post ? array( $post->post_type, $post->post_status, $post->post_title, $post->post_author ) : null, array( 'wpcpm_person_note', 'private', $student_a, '0' ) );
ck( 'its date is the one given, UTC, and the site\'s own beside it', $post ? array( $post->post_date_gmt, $post->post_date ) : null, array( '2026-11-02 09:15:00', '2026-11-02 11:15:00' ) );
ck( 'its key, its text trimmed and its author\'s account are kept; a scalar comes back a string', is_int( $first ) ? array( get_post_meta( $first, '_wpcpm_pnote_for', true ), get_post_meta( $first, '_wpcpm_pnote_text', true ), get_post_meta( $first, '_wpcpm_pnote_author', true ) ) : null, array( $student_a, 'Asked for a later start date.', '7' ) );
ck( 'no name and no source are written for a note that has none', is_int( $first ) ? array( isset( $GLOBALS['pmeta'][ $first ]['_wpcpm_pnote_author_name'] ), isset( $GLOBALS['pmeta'][ $first ]['_wpcpm_pnote_source'] ) ) : null, array( false, false ) );
ck( 'inserted once, written by add_post_meta() alone, never updated, nothing deleted', array( wpcpm_test_calls( 'wp_insert_post' ), wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'wp_update_post' ), wpcpm_test_calls( 'wp_delete_post' ), wpcpm_test_calls( 'add_post_meta' ) ), array( 1, 0, 0, 0, 3 ) );

$imported = WPCPM_Person_Notes::add(
	$mentor_a,
	'Imported: prefers calls in the morning.',
	0,
	array(
		'author_name' => 'A former Administrator',
		'date'        => '2026-10-01 08:00:00',
		'source'      => 'airtable-notes:recMNTA000000000A',
	)
);
ck( 'a note for a mentor key, signed with a name and no account, is kept', is_int( $imported ) && $imported > 0, true );
ck( 'with its name, its source and author 0', is_int( $imported ) ? array( get_post_meta( $imported, '_wpcpm_pnote_author_name', true ), get_post_meta( $imported, '_wpcpm_pnote_source', true ), get_post_meta( $imported, '_wpcpm_pnote_author', true ) ) : null, array( 'A former Administrator', 'airtable-notes:recMNTA000000000A', '0' ) );

$now = WPCPM_Person_Notes::add( $student_a, 'Call booked for Monday.', 7 );
ck( 'a note given no date is dated now, UTC', is_int( $now ) ? get_post( $now )->post_date_gmt : null, '2026-11-30 10:00:00' );
$same_time = WPCPM_Person_Notes::add( $student_a, 'And the follow-up sent.', 8 );
$site_key  = WPCPM_Person_Notes::add( $student_b, 'A site enrollment\'s note.', 7, array( 'date' => '2026-11-20 12:00:00' ) );
ck( 'a site enrollment key is a key', is_int( $site_key ), true );

echo "\n=== add() refuses ===\n";

$before  = count( $GLOBALS['posts'] );
$refused = array(
	'an institution\'s record ID'      => array( WPCPM_Person_Notes::add( $school, 'Text', 7 ), 'wpcpm_pnote_key' ),
	'a lead key'                       => array( WPCPM_Person_Notes::add( $lead, 'Text', 7 ), 'wpcpm_pnote_key' ),
	'a malformed key'                  => array( WPCPM_Person_Notes::add( 'enrSHORT', 'Text', 7 ), 'wpcpm_pnote_key' ),
	'a key of the wrong prefix'        => array( WPCPM_Person_Notes::add( 'xyzSTUa000000000A', 'Text', 7 ), 'wpcpm_pnote_key' ),
	'a key that is not a string'       => array( WPCPM_Person_Notes::add( array( $student_a ), 'Text', 7 ), 'wpcpm_pnote_key' ),
	'a removed mentor\'s key'          => array( WPCPM_Person_Notes::add( $mentor_x, 'Text', 7 ), 'wpcpm_pnote_key' ),
	'an empty text'                    => array( WPCPM_Person_Notes::add( $student_a, '', 7 ), 'wpcpm_pnote_empty' ),
	'a text of spaces only'            => array( WPCPM_Person_Notes::add( $student_a, "   \n\t ", 7 ), 'wpcpm_pnote_empty' ),
	'a text that is not a string'      => array( WPCPM_Person_Notes::add( $student_a, array( 'x' ), 7 ), 'wpcpm_pnote_empty' ),
	'a text that is not UTF-8'         => array( WPCPM_Person_Notes::add( $student_a, "Bad \xC3\x28 bytes", 7 ), 'wpcpm_pnote_empty' ),
	'5,001 characters'                 => array( WPCPM_Person_Notes::add( $student_a, str_repeat( 'a', 5001 ), 7 ), 'wpcpm_pnote_long' ),
	'5,001 characters of two bytes'    => array( WPCPM_Person_Notes::add( $student_a, str_repeat( 'Ł', 5001 ), 7 ), 'wpcpm_pnote_long' ),
	'a date that is no date'           => array( WPCPM_Person_Notes::add( $student_a, 'Text', 7, array( 'date' => '2026-02-30 10:00:00' ) ), 'wpcpm_pnote_date' ),
	'a date in another shape'          => array( WPCPM_Person_Notes::add( $student_a, 'Text', 7, array( 'date' => '2026-11-02' ) ), 'wpcpm_pnote_date' ),
	'a note nobody wrote'              => array( WPCPM_Person_Notes::add( $student_a, 'Text', 0 ), 'wpcpm_pnote_author' ),
	'a note by an account not there'   => array( WPCPM_Person_Notes::add( $student_a, 'Text', 99 ), 'wpcpm_pnote_author' ),
);

foreach ( $refused as $why => $pair ) {
	ck( 'refused: ' . $why, code_of( $pair[0] ), $pair[1] );
}

ck( 'and nothing refused was written', count( $GLOBALS['posts'] ), $before );
ck(
	'the refusals say 4.6\'s words',
	array( said( $refused['a lead key'][0] ), said( $refused['an empty text'][0] ), said( $refused['5,001 characters'][0] ) ),
	array(
		array( 'wpcpm_pnote_key', 'The note is for nobody the site knows.' ),
		array( 'wpcpm_pnote_empty', 'Write the note first.' ),
		array( 'wpcpm_pnote_long', 'A note is at most 5,000 characters.' ),
	)
);
$at_limit     = WPCPM_Person_Notes::add( $student_b, str_repeat( 'a', 5000 ), 7, array( 'date' => '2026-01-01 00:00:00' ) );
$at_limit_two = WPCPM_Person_Notes::add( $student_b, str_repeat( 'Ł', 5000 ), 7, array( 'date' => '2026-01-01 00:00:01' ) );
ck( '5,000 characters are taken, of one byte and of two, counted in characters', array( is_int( $at_limit ), is_int( $at_limit_two ) ), array( true, true ) );
ck( 'a padded key is the key, trimmed', code_of( WPCPM_Person_Notes::add( ' ' . $student_b . ' ', 'Padded.', 7, array( 'date' => '2026-01-01 00:00:02' ) ) ), 'kept' );

// The length and the UTF-8 test share one guard, as the partnership notes': without mbstring both take the PCRE way.
$multibyte = new ReflectionProperty( 'WPCPM_Person_Notes', 'multibyte' );
if ( PHP_VERSION_ID < 80100 ) {
	$multibyte->setAccessible( true );
}
$multibyte->setValue( null, false );
$no_mb_before = count( $GLOBALS['posts'] );
ck(
	'without mbstring the same guard measures: 5,000 characters of two bytes kept, 5,001 refused, bad bytes refused as empty',
	array(
		code_of( $no_mb = WPCPM_Person_Notes::add( $student_b, str_repeat( 'Ł', 5000 ), 7, array( 'date' => '2026-01-01 00:00:03' ) ) ),
		code_of( WPCPM_Person_Notes::add( $student_b, str_repeat( 'Ł', 5001 ), 7 ) ),
		code_of( WPCPM_Person_Notes::add( $student_b, "Bad \xC3\x28 bytes", 7 ) ),
		count( $GLOBALS['posts'] ) - $no_mb_before,
	),
	array( 'kept', 'wpcpm_pnote_long', 'wpcpm_pnote_empty', 1 )
);
$multibyte->setValue( null, null );

echo "\n=== for_key(), count_for(), has_source() ===\n";

$notes = WPCPM_Person_Notes::for_key( $student_a );
ck( 'every note of the key, newest first, and of two at the same second the later added first', note_ids( $notes ), array( $same_time, $now, $first ) );
ck(
	'each note as id, text, author_id, author_name, date and source',
	$notes[2] ?? null,
	array(
		'id'          => $first,
		'text'        => 'Asked for a later start date.',
		'author_id'   => 7,
		'author_name' => 'Administrator A',
		'date'        => '2026-11-02 09:15:00',
		'source'      => '',
	)
);
$mentor_notes = WPCPM_Person_Notes::for_key( $mentor_a );
ck( 'an imported note is signed with the name it came with, author 0, and keeps its source', $mentor_notes[0] ?? null, array( 'id' => $imported, 'text' => 'Imported: prefers calls in the morning.', 'author_id' => 0, 'author_name' => 'A former Administrator', 'date' => '2026-10-01 08:00:00', 'source' => 'airtable-notes:recMNTA000000000A' ) );
ck( 'a key\'s notes are its own; a key of neither shape has none', array( note_ids( WPCPM_Person_Notes::for_key( $mentor_a ) ), WPCPM_Person_Notes::for_key( 'anything' ), WPCPM_Person_Notes::for_key( $school ) ), array( array( $imported ), array(), array() ) );
ck( 'count_for() counts the same notes', array( WPCPM_Person_Notes::count_for( $student_a ), WPCPM_Person_Notes::count_for( $mentor_a ), WPCPM_Person_Notes::count_for( 'anything' ), WPCPM_Person_Notes::count_for( 'mntNOBODY00000001' ) ), array( 3, 1, 0, 0 ) );
ck( 'has_source() is false before a note with that source', WPCPM_Person_Notes::has_source( 'airtable-notes:recSTUA000000000A' ), false );
$sourced = WPCPM_Person_Notes::add( $student_a, 'Imported: switched tracks once.', 0, array( 'author_name' => 'A former Administrator', 'date' => '2026-09-01 08:00:00', 'source' => 'airtable-notes:recSTUA000000000A' ) );
ck( 'and true after it', WPCPM_Person_Notes::has_source( 'airtable-notes:recSTUA000000000A' ), true );
ck( 'an empty source and one never written are never found', array( WPCPM_Person_Notes::has_source( '' ), WPCPM_Person_Notes::has_source( 'airtable-notes:recNEVER00000000' ), WPCPM_Person_Notes::has_source( array( 'x' ) ) ), array( false, false, false ) );


/** Missing reader answers a sentinel so every check can fail before the reader is built. */
function source_text( $source ) { return is_callable( array( 'WPCPM_Person_Notes', 'text_of_source' ) ) ? WPCPM_Person_Notes::text_of_source( $source ) : 'missing source reader'; }
ck( 'text_of_source is a public static nullable string reader', method_exists( 'WPCPM_Person_Notes', 'text_of_source' ) ? array( $reflection->getMethod( 'text_of_source' )->isPublic(), $reflection->getMethod( 'text_of_source' )->isStatic(), ( $reflection->getMethod( 'text_of_source' )->getReturnType()->allowsNull() ? '?' : '' ) . $reflection->getMethod( 'text_of_source' )->getReturnType()->getName() ) : null, array( true, true, '?string' ) ); // getName() and allowsNull(): PHP 7.4 casts ?string to plain string.
ck( 'the source reader answers the whole note exactly', source_text( 'airtable-notes:recSTUA000000000A' ), 'Imported: switched tracks once.' );
ck( 'an empty, unknown or nonscalar source has no text', array( source_text( '' ), source_text( 'never-written' ), source_text( array( 'x' ) ) ), array( null, null, null ) );
$GLOBALS['posts'][990] = new WP_Post();
$GLOBALS['posts'][990]->ID = 990;
$GLOBALS['posts'][990]->post_type = WPCPM_Person_Notes::POST_TYPE;
$GLOBALS['posts'][990]->post_status = 'private';
$GLOBALS['pmeta'][990] = array( WPCPM_Person_Notes::META_SOURCE => 'unfinished-source', WPCPM_Person_Notes::META_TEXT => 'Unfinished.' );
ck( 'the unfinished source fixture is reachable by its source', get_posts( array( 'post_type' => WPCPM_Person_Notes::POST_TYPE, 'post_status' => array( 'private' ), 'meta_key' => WPCPM_Person_Notes::META_SOURCE, 'meta_value' => 'unfinished-source', 'fields' => 'ids' ) ), array( 990 ) );
ck( 'a source without its final key has no text', source_text( 'unfinished-source' ), null );

echo "\n=== A note given an old ID is kept under its person's own key ===\n";

$by_old = WPCPM_Person_Notes::add( $student_c_old, 'Imported: asked about the evening group.', 0, array( 'author_name' => 'A former Administrator', 'date' => '2026-09-15 08:00:00', 'source' => 'airtable-notes:' . $student_c_old ) );
ck( 'a live enrollment found by its old Students ID takes the note', code_of( $by_old ), 'kept' );
ck( 'kept under the enrollment\'s own key, in its meta and its title', is_int( $by_old ) ? array( get_post_meta( $by_old, '_wpcpm_pnote_for', true ), get_post( $by_old )->post_title ) : null, array( $student_c, $student_c ) );
ck( 'for_key() and count_for() of the own key find it', array( note_ids( WPCPM_Person_Notes::for_key( $student_c ) ), WPCPM_Person_Notes::count_for( $student_c ) ), array( array( $by_old ), 1 ) );
ck( 'for_key() and count_for() of the old ID give the same, through the same lookup', array( note_ids( WPCPM_Person_Notes::for_key( $student_c_old ) ), WPCPM_Person_Notes::count_for( $student_c_old ) ), array( array( $by_old ), 1 ) );
ck( 'has_source() is true for its source', WPCPM_Person_Notes::has_source( 'airtable-notes:' . $student_c_old ), true );

echo "\n=== Two keys one letter case apart each have their own notes ===\n";

// The database finds a meta value without regard to letter case, and two keys can differ by case alone: each key's
// notes are read, counted and removed by that key alone, byte for byte.
$case_lower = 'enrCASEaaaaaaaaaa';
$case_upper = 'enrCASEAAAAAAAAAA';
enrollment_post( 511, $case_lower );
enrollment_post( 512, $case_upper );

$lower_one = WPCPM_Person_Notes::add( $case_lower, 'Lower case, first.', 7, array( 'date' => '2026-11-04 08:00:00', 'source' => 'case-source:abc' ) );
$lower_two = WPCPM_Person_Notes::add( $case_lower, 'Lower case, second.', 7, array( 'date' => '2026-11-04 09:00:00' ) );
$upper_one = WPCPM_Person_Notes::add( $case_upper, 'Upper case, only.', 7, array( 'date' => '2026-11-04 10:00:00' ) );
ck( 'three notes kept under the two keys', array( code_of( $lower_one ), code_of( $lower_two ), code_of( $upper_one ) ), array( 'kept', 'kept', 'kept' ) );
ck(
	'for_key() and count_for() of each key find its own notes alone',
	array( note_ids( WPCPM_Person_Notes::for_key( $case_lower ) ), WPCPM_Person_Notes::count_for( $case_lower ), note_ids( WPCPM_Person_Notes::for_key( $case_upper ) ), WPCPM_Person_Notes::count_for( $case_upper ) ),
	array( array( $lower_two, $lower_one ), 2, array( $upper_one ), 1 )
);
ck( 'has_source() of a source that differs from a stored one by letter case alone is false', array( WPCPM_Person_Notes::has_source( 'case-source:abc' ), WPCPM_Person_Notes::has_source( 'case-source:ABC' ), WPCPM_Person_Notes::has_source( 'CASE-SOURCE:abc' ) ), array( true, false, false ) );
ck( 'source text compares letter case exactly', array( source_text( 'case-source:abc' ), source_text( 'case-source:ABC' ), source_text( 'CASE-SOURCE:abc' ) ), array( 'Lower case, first.', null, null ) );
ck(
	'remove_for() of one key removes its notes alone; the other key\'s stay read',
	array( WPCPM_Person_Notes::remove_for( $case_lower ), get_post_status( $lower_one ), get_post_status( $lower_two ), get_post_status( $upper_one ), note_ids( WPCPM_Person_Notes::for_key( $case_upper ) ), WPCPM_Person_Notes::count_for( $case_lower ) ),
	array( 2, 'wpcpm_removed', 'wpcpm_removed', 'private', array( $upper_one ), 0 )
);

echo "\n=== The words survive the round trip ===\n";

$words = array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子', 'The "quoted" C:\\path\\ and it\'s' );

foreach ( $words as $i => $word ) {
	$id   = WPCPM_Person_Notes::add( $student_b, 'Talked about ' . $word, 0, array( 'author_name' => $word, 'source' => 'words:' . $word, 'date' => sprintf( '2026-12-01 10:00:%02d', $i ) ) );
	$back = WPCPM_Person_Notes::for_key( $student_b );
	ck( 'byte for byte: ' . bin2hex( substr( $word, 0, 6 ) ), array( bin2hex( $back[0]['text'] ?? '' ), bin2hex( $back[0]['author_name'] ?? '' ), bin2hex( $back[0]['source'] ?? '' ), $back[0]['id'] ?? 0 ), array( bin2hex( 'Talked about ' . $word ), bin2hex( $word ), bin2hex( 'words:' . $word ), $id ) );
}

echo "\n=== A note half written is read by nobody (section 11, item 17) ===\n";

$refusal = array( 'wpcpm_pnote_write', 'The note could not be kept. Try again in a while.' );
$half    = array();

foreach ( array( '_wpcpm_pnote_text', '_wpcpm_pnote_author', '_wpcpm_pnote_author_name', '_wpcpm_pnote_source', '_wpcpm_pnote_for' ) as $meta_key ) {
	$key                       = $mentor_a;
	$source                    = 'half:' . $meta_key;
	$posts_before              = count( note_posts() );
	$count_before              = WPCPM_Person_Notes::count_for( $key );
	$GLOBALS['meta_fails_key'] = $meta_key;
	$GLOBALS['calls']          = array();
	$answer                    = WPCPM_Person_Notes::add( $key, 'A half note.', 0, array( 'author_name' => 'Imported', 'source' => $source, 'date' => '2026-11-03 08:00:00' ) );
	$GLOBALS['meta_fails_key'] = '';
	$left                      = array_diff( note_posts(), array_slice( note_posts(), 0, $posts_before ) );
	$left_id                   = (int) reset( $left );
	$half[ $meta_key ]         = array(
		said( $answer ),
		count( note_posts() ) - $posts_before,
		get_post_meta( $left_id, '_wpcpm_pnote_for', true ),
		WPCPM_Person_Notes::count_for( $key ) - $count_before,
		in_array( $left_id, note_ids( WPCPM_Person_Notes::for_key( $key ) ), true ),
		WPCPM_Person_Notes::has_source( $source ),
		wpcpm_test_calls( 'wp_delete_post' ) + wpcpm_test_calls( 'wp_trash_post' ),
	);
}

ck(
	'a refused write of any meta: refused, its post left with no key, no reader answers it, has_source() does not find it, nothing deleted',
	$half,
	array_fill_keys( array( '_wpcpm_pnote_text', '_wpcpm_pnote_author', '_wpcpm_pnote_author_name', '_wpcpm_pnote_source', '_wpcpm_pnote_for' ), array( $refusal, 1, '', 0, false, false, 0 ) )
);
$again = WPCPM_Person_Notes::add( $mentor_a, 'A half note.', 0, array( 'author_name' => 'Imported', 'source' => 'half:_wpcpm_pnote_source', 'date' => '2026-11-03 08:00:00' ) );
ck( 'and the next add writes a whole one, found by its source', array( code_of( $again ), WPCPM_Person_Notes::has_source( 'half:_wpcpm_pnote_source' ), in_array( $again, note_ids( WPCPM_Person_Notes::for_key( $mentor_a ) ), true ) ), array( 'kept', true, true ) );

$GLOBALS['insert_fails'] = true;
$posts_before            = count( note_posts() );
ck( 'an insert the database refuses is said, and nothing is kept', array( said( WPCPM_Person_Notes::add( $mentor_a, 'Refused.', 7 ) ), count( note_posts() ) - $posts_before ), array( $refusal, 0 ) );
$GLOBALS['insert_fails'] = false;

// A request that dies after the insert and after each meta write: the key comes last, so nothing is read.
$GLOBALS['ticks']      = 0;
$GLOBALS['kill_after'] = null;
$whole                 = WPCPM_Person_Notes::add( $student_b, 'A whole note.', 0, array( 'author_name' => 'Imported', 'source' => 'kill:whole', 'date' => '2026-11-04 08:00:00' ) );
$whole_order           = is_int( $whole ) ? array_keys( $GLOBALS['pmeta'][ $whole ] ) : array();
ck( 'six writes, the key the last of them, the source after the text', array( $GLOBALS['ticks'], end( $whole_order ), array_search( '_wpcpm_pnote_source', $whole_order, true ) > array_search( '_wpcpm_pnote_text', $whole_order, true ) ), array( 6, '_wpcpm_pnote_for', true ) );

$killed = array();
for ( $at = 1; $at <= 5; $at++ ) {
	$source                = 'kill:' . $at;
	$count_before          = WPCPM_Person_Notes::count_for( $student_b );
	$GLOBALS['ticks']      = 0;
	$GLOBALS['kill_after'] = $at;
	try {
		WPCPM_Person_Notes::add( $student_b, 'Killed note.', 0, array( 'author_name' => 'Imported', 'source' => $source, 'date' => '2026-11-04 08:00:00' ) );
		$died = false;
	} catch ( Killed $e ) {
		$died = true;
	}
	$GLOBALS['kill_after'] = null;
	$seen                  = array( $died, WPCPM_Person_Notes::count_for( $student_b ) - $count_before, WPCPM_Person_Notes::has_source( $source ) );
	$rerun                 = WPCPM_Person_Notes::add( $student_b, 'Killed note.', 0, array( 'author_name' => 'Imported', 'source' => $source, 'date' => '2026-11-04 08:00:00' ) );
	$killed[]              = array_merge( $seen, array( WPCPM_Person_Notes::count_for( $student_b ) - $count_before, WPCPM_Person_Notes::has_source( $source ), is_int( $rerun ) ? get_post( $rerun )->post_status : null ) );
}
ck( 'killed after the insert and after each meta: nothing is read, the source is not found, and the rerun writes one whole note', $killed, array_fill( 0, 5, array( true, 0, false, 1, true, 'private' ) ) );

echo "\n=== remove_for() ===\n";

$a_before         = WPCPM_Person_Notes::count_for( $student_a );
$m_before         = WPCPM_Person_Notes::count_for( $mentor_a );
$GLOBALS['calls'] = array();
$removed          = WPCPM_Person_Notes::remove_for( $student_a );
ck( 'every note of the key gets wpcpm_removed, and the count is said', array( $removed, $a_before ), array( 4, 4 ) );
ck( 'they leave for_key() and count_for(); another key\'s stay', array( WPCPM_Person_Notes::for_key( $student_a ), WPCPM_Person_Notes::count_for( $student_a ), WPCPM_Person_Notes::count_for( $mentor_a ) ), array( array(), 0, $m_before ) );
ck( 'a removed note counts as gone for has_source() too', WPCPM_Person_Notes::has_source( 'airtable-notes:recSTUA000000000A' ), false );
ck( 'a removed source has no text', source_text( 'airtable-notes:recSTUA000000000A' ), null );
ck( 'the posts are kept, at wpcpm_removed, with their text', array( get_post_status( $first ), get_post_status( $sourced ), get_post_meta( $first, '_wpcpm_pnote_text', true ) ), array( 'wpcpm_removed', 'wpcpm_removed', 'Asked for a later start date.' ) );
ck( 'only the status is written: no meta write, nothing deleted or trashed', array( wpcpm_test_calls( 'wp_update_post' ), wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'add_post_meta' ), wpcpm_test_calls( 'delete_post_meta' ), wpcpm_test_calls( 'wp_delete_post' ), wpcpm_test_calls( 'wp_trash_post' ) ), array( 4, 0, 0, 0, 0, 0 ) );
ck( 'each update names the status alone', array_values( array_unique( array_map( static function ( $c ) { $k = array_keys( $c[1] ); sort( $k ); return implode( ',', $k ); }, array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_update_post' === $c[0]; } ) ) ) ), array( 'ID,post_status' ) );
ck( 'a second remove_for() finds nothing left; a key of neither shape none', array( WPCPM_Person_Notes::remove_for( $student_a ), WPCPM_Person_Notes::remove_for( 'anything' ), WPCPM_Person_Notes::remove_for( $school ) ), array( 0, 0, 0 ) );

ck( 'remove_for() of the own key removes a note given the old ID, and has_source() no longer finds it', array( WPCPM_Person_Notes::remove_for( $student_c ), is_int( $by_old ) ? get_post_status( $by_old ) : null, WPCPM_Person_Notes::for_key( $student_c_old ), WPCPM_Person_Notes::has_source( 'airtable-notes:' . $student_c_old ) ), array( 1, 'wpcpm_removed', array(), false ) );

$GLOBALS['update_fails'] = true;
$m_count                 = WPCPM_Person_Notes::count_for( $mentor_a );
ck( 'a status write the database refuses is not counted, and the note stays read', array( WPCPM_Person_Notes::remove_for( $mentor_a ), WPCPM_Person_Notes::count_for( $mentor_a ) ), array( 0, $m_count ) );
$GLOBALS['update_fails'] = false;

echo "\n=== A removed record's notes stay under its own key ===\n";

// P2 holds the key S and is then removed; P1, live, holds R and carries S among its old Students IDs. The key S is
// P2's own, so the notes kept under S are P2's: S never becomes R, though the live P1 answers find_by_key( S ).
$key_s = 'recSTUS000000000S';
$key_r = 'enrSTUr000000000R';
enrollment_post( 602, $key_s );
enrollment_post( 601, $key_r, 'students:' . $key_s );
$note_s = WPCPM_Person_Notes::add( $key_s, 'A note on P2.', 7 );
$note_r = WPCPM_Person_Notes::add( $key_r, 'A note on P1.', 7 );
ck( 'while P2 is live, each note is kept under its own record\'s key', array( get_post_meta( $note_s, '_wpcpm_pnote_for', true ), get_post_meta( $note_r, '_wpcpm_pnote_for', true ) ), array( $key_s, $key_r ) );
$GLOBALS['posts'][602]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
ck( 'with P2 removed, the live P1 answers find_by_key( S ) through its old ID', WPCPM_Enrollments::find_by_key( $key_s ), 601 );
ck( 'for_key( S ) and count_for( S ) read S\'s note, not R\'s', array( note_ids( WPCPM_Person_Notes::for_key( $key_s ) ), WPCPM_Person_Notes::count_for( $key_s ) ), array( array( $note_s ), 1 ) );
ck( 'remove_for( S ) removes S\'s note and leaves R\'s', array( WPCPM_Person_Notes::remove_for( $key_s ), get_post_status( $note_s ), get_post_status( $note_r ), WPCPM_Person_Notes::count_for( $key_r ) ), array( 1, 'wpcpm_removed', 'private', 1 ) );
// A key that is nobody's own still becomes the live record's key through its old ID (item 21).
$key_t_old = 'recSTUTOLD000000T';
$key_t     = 'enrSTUt000000000T';
enrollment_post( 603, $key_t, 'students:' . $key_t_old );
$note_t = WPCPM_Person_Notes::add( $key_t, 'A note on P3.', 7 );
ck( 'a key that is nobody\'s own and an old ID of a live record reads that record\'s notes', array( note_ids( WPCPM_Person_Notes::for_key( $key_t_old ) ), WPCPM_Person_Notes::count_for( $key_t_old ) ), array( array( $note_t ), 1 ) );

echo "\n=== Every query names its statuses ===\n";

$statuses = array_map(
	static function ( $q ) {
		return $q['post_status'] ?? null;
	},
	array_filter(
		$GLOBALS['queries'],
		static function ( $q ) {
			return 'wpcpm_person_note' === ( $q['post_type'] ?? '' );
		}
	)
);
ck( 'no note query asks for any, and each names private or both statuses', array_values( array_unique( array_map( 'serialize', $statuses ) ) ), array( serialize( array( 'private' ) ) ) );
ck( 'the source names no any', 1 === preg_match( "/'any'/", $src ), false );

echo "\n=== A note is never edited ===\n";

ck( 'the class calls no update_post_meta() and no delete_post_meta(), and wp_update_post() once', array( substr_count( $src, 'update_post_meta(' ), substr_count( $src, 'delete_post_meta(' ), substr_count( $src, 'wp_update_post(' ) ), array( 0, 0, 1 ) );
ck( 'wp_delete_post() only in delete_all(), delete_for() and delete_imported(), and no wp_trash_post()', array( substr_count( $src, 'wp_delete_post(' ), 1 === preg_match( '/function delete_all\(\)[^{]*\{(?:(?!function ).)*wp_delete_post\(/s', $src ), 1 === preg_match( '/function delete_for\([^)]*\)[^{]*\{(?:(?!function ).)*wp_delete_post\(/s', $src ), 1 === preg_match( '/function delete_imported\([^)]*\)[^{]*\{(?:(?!function ).)*wp_delete_post\(/s', $src ), substr_count( $src, 'wp_trash_post(' ) ), array( 3, true, true, true, 0 ) );
ck( 'no internal constant is public: every other one is private const', preg_match_all( '/^\s*const\s+(?!POST_TYPE|MAX_LENGTH|META_FOR|META_AUTHOR|META_AUTHOR_NAME|META_SOURCE|META_TEXT|READ_STATUSES|ALL_STATUSES)\w+/m', $src ), 0 );

echo "\n=== Nothing calls add() outside this class and its suite in release 1 ===\n";

$callers = array();
$rii     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
$read    = 0;

foreach ( $rii as $file ) {
	if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
		continue;
	}

	++$read;
	$path = $file->getPathname();

	if ( realpath( $path ) === realpath( $class_file ) ) {
		continue;
	}

	$text = (string) file_get_contents( $path );

	if ( 1 === preg_match( '/WPCPM_Person_Notes\s*::\s*add\s*\(|[\'"]WPCPM_Person_Notes[\'"]\s*,\s*[\'"]add[\'"]|WPCPM_Person_Notes::class\s*,\s*[\'"]add[\'"]/', $text ) ) {
		$callers[] = substr( $path, strlen( WPCPM_PLUGIN_DIR ) );
	}
}

sort( $callers );

ck( 'includes/ was read (more than a hundred files)', $read > 100, true );
ck( 'the enrollment card, the import and the mentor card are the callers under includes/', $callers, array( 'includes/modules/class-wpcpm-enrollment-card.php', 'includes/modules/class-wpcpm-mentor-card.php', 'includes/modules/class-wpcpm-people-move.php' ) );
ck( 'inside the class, add() is not called either', preg_match_all( '/(?:self|static|WPCPM_Person_Notes)\s*::\s*add\s*\(/', $src ), 0 );

echo "\n=== delete_all() ===\n";

$keep = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not a note' ) );
update_post_meta( $keep, '_other', 'kept' );
$ours = note_posts();
ck( 'the suite holds notes at both statuses before, half-written ones among them', array( ( static function ( $s ) { sort( $s ); return $s; } )( array_values( array_unique( array_map( static function ( $id ) { return $GLOBALS['posts'][ $id ]->post_status; }, $ours ) ) ) ), count( array_filter( $ours, static function ( $id ) { return '' === get_post_meta( $id, '_wpcpm_pnote_for', true ); } ) ) > 0 ), array( array( 'private', 'wpcpm_removed' ), true ) );
$GLOBALS['queries'] = array();
$GLOBALS['calls']   = array();
ck( 'every note goes, removed and half-written ones too, and the count is said', WPCPM_Person_Notes::delete_all(), count( $ours ) );
ck( 'none is left, and none of their meta', array( count( note_posts() ), count( array_intersect( $ours, array_keys( $GLOBALS['pmeta'] ) ) ) ), array( 0, 0 ) );
ck( 'deleted for good, by wp_delete_post( $id, true ), not trashed', array( count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_delete_post' === $c[0] && true === $c[1][1]; } ) ), wpcpm_test_calls( 'wp_trash_post' ) ), array( count( $ours ), 0 ) );
ck( 'found at both statuses by name', array_column( $GLOBALS['queries'], 'post_status' ), array( array( 'private', 'wpcpm_removed' ) ) );
ck( 'a post of another type stays, with its meta', array( null !== get_post( $keep ), get_post_meta( $keep, '_other', true ) ), array( true, 'kept' ) );
ck( 'a second delete_all() finds nothing', WPCPM_Person_Notes::delete_all(), 0 );

// Item 32's lesson: WP_Query keeps only the statuses registered when it runs, so delete_all() run before the
// status is registered leaves every removed note behind. The query stand-in drops it as WordPress does.
$late_kept    = WPCPM_Person_Notes::add( $student_b, 'Kept for the status check.', 7 );
$late_removed = WPCPM_Person_Notes::add( $mentor_a, 'Removed for the status check.', 7 );
WPCPM_Person_Notes::remove_for( $mentor_a );
$held_status = $GLOBALS['post_statuses'][ WPCPM_People_Keys::STATUS_REMOVED ];
unset( $GLOBALS['post_statuses'][ WPCPM_People_Keys::STATUS_REMOVED ] );
$unregistered = WPCPM_Person_Notes::delete_all();
$left         = get_post_status( $late_removed );
$GLOBALS['post_statuses'][ WPCPM_People_Keys::STATUS_REMOVED ] = $held_status;
ck( 'with wpcpm_removed not registered, delete_all() deletes the read note alone and the removed one stays, as on a site', array( is_int( $late_kept ), $unregistered, $left ), array( true, 1, 'wpcpm_removed' ) );
ck( 'registered again, delete_all() takes the removed one too', WPCPM_Person_Notes::delete_all(), 1 );

echo "\n=== delete_for(): a person's notes deleted for good, for the eraser ===\n";

// Two people, and a third whose key is the first's one letter case apart: the database finds a title and a meta
// value without regard to letter case, so only the key itself is the person's.
$erased_key = 'enrSITE0000000001';
$other_key  = 'enrSITE0000000002';
$cased_key  = 'enrsite0000000001';
enrollment_post( 701, $erased_key );
enrollment_post( 702, $other_key );
enrollment_post( 703, $cased_key );

$gone_removed = WPCPM_Person_Notes::add( $erased_key, 'Removed before the erasure.', 7, array( 'date' => '2026-11-05 08:00:00' ) );
WPCPM_Person_Notes::remove_for( $erased_key );
$gone_live = WPCPM_Person_Notes::add( $erased_key, 'Called on Monday', 7, array( 'date' => '2026-11-06 08:00:00' ) );
// Half written: its post and its words, and no key, as a request killed before the last write leaves it.
$gone_half = wp_insert_post( array( 'post_type' => 'wpcpm_person_note', 'post_status' => 'private', 'post_title' => $erased_key, 'post_author' => 0 ) );
add_post_meta( $gone_half, '_wpcpm_pnote_text', 'Half written about the person', true );
$kept_other      = WPCPM_Person_Notes::add( $other_key, 'About somebody else.', 7, array( 'date' => '2026-11-06 09:00:00' ) );
$kept_cased      = WPCPM_Person_Notes::add( $cased_key, 'About the key one letter case apart.', 7, array( 'date' => '2026-11-06 10:00:00' ) );
$kept_cased_half = wp_insert_post( array( 'post_type' => 'wpcpm_person_note', 'post_status' => 'private', 'post_title' => $cased_key, 'post_author' => 0 ) );
add_post_meta( $kept_cased_half, '_wpcpm_pnote_text', 'Half written about the key one letter case apart', true );

ck(
	'the fixture: a removed note, a live note and a half-written note of the key, and notes of two other keys, one of them half written',
	array( get_post_status( $gone_removed ), get_post_status( $gone_live ), get_post_meta( $gone_half, '_wpcpm_pnote_for', true ), code_of( $kept_other ), code_of( $kept_cased ), get_post_status( $kept_cased_half ) ),
	array( 'wpcpm_removed', 'private', '', 'kept', 'kept', 'private' )
);

$GLOBALS['calls'] = array();
ck(
	'held_for() finds the removed, the live and the half-written note of the key alike, and writes nothing',
	array( WPCPM_Person_Notes::held_for( ' ' . $erased_key . ' ' ), wpcpm_test_calls( 'wp_delete_post' ), wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'add_post_meta' ), wpcpm_test_calls( 'delete_post_meta' ) ),
	array( true, 0, 0, 0, 0 )
);

$GLOBALS['calls']   = array();
$GLOBALS['queries'] = array();
$deleted_for        = WPCPM_Person_Notes::delete_for( ' ' . $erased_key . ' ' );

ck( 'the key trimmed: its three notes are deleted, the removed and the half-written one among them, and the count is said, none left', $deleted_for, array( 'deleted' => 3, 'left' => 0 ) );
ck( 'none of them is left, nor any of their meta', array( get_post( $gone_removed ), get_post( $gone_live ), get_post( $gone_half ), isset( $GLOBALS['pmeta'][ $gone_removed ] ) || isset( $GLOBALS['pmeta'][ $gone_live ] ) || isset( $GLOBALS['pmeta'][ $gone_half ] ) ), array( null, null, null, false ) );
ck( 'deleted for good, by wp_delete_post( $id, true ), never trashed, and nothing else written', array( count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_delete_post' === $c[0] && true === $c[1][1]; } ) ), wpcpm_test_calls( 'wp_trash_post' ), wpcpm_test_calls( 'wp_update_post' ), wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'add_post_meta' ), wpcpm_test_calls( 'delete_post_meta' ) ), array( 3, 0, 0, 0, 0, 0 ) );
ck(
	'the other keys\' notes stay, with their words: another person\'s, and the key one letter case apart, whole or half written',
	array( get_post_status( $kept_other ), get_post_meta( $kept_other, '_wpcpm_pnote_text', true ), get_post_status( $kept_cased ), get_post_meta( $kept_cased, '_wpcpm_pnote_text', true ), get_post_status( $kept_cased_half ), get_post_meta( $kept_cased_half, '_wpcpm_pnote_text', true ) ),
	array( 'private', 'About somebody else.', 'private', 'About the key one letter case apart.', 'private', 'Half written about the key one letter case apart' )
);
ck(
	'found at both statuses by name, by the key under its meta key and by the title of a half-written one, never any',
	array_map(
		static function ( $q ) {
			return array( $q['post_type'] ?? '', $q['post_status'] ?? null, isset( $q['meta_key'] ) ? $q['meta_key'] . '=' . $q['meta_value'] : '', $q['title'] ?? '' );
		},
		array_values(
			array_filter(
				$GLOBALS['queries'],
				static function ( $q ) {
					return 'wpcpm_person_note' === ( $q['post_type'] ?? '' );
				}
			)
		)
	),
	array(
		array( 'wpcpm_person_note', array( 'private', 'wpcpm_removed' ), '_wpcpm_pnote_for=' . $erased_key, '' ),
		array( 'wpcpm_person_note', array( 'private', 'wpcpm_removed' ), '', $erased_key ),
	)
);
ck( 'a second delete_for() finds nothing left', WPCPM_Person_Notes::delete_for( $erased_key ), array( 'deleted' => 0, 'left' => 0 ) );
ck( 'and held_for() holds none of the key, while the key one letter case apart still holds its own', array( WPCPM_Person_Notes::held_for( $erased_key ), WPCPM_Person_Notes::held_for( $cased_key ), WPCPM_Person_Notes::held_for( '' ), WPCPM_Person_Notes::held_for( 'anything' ) ), array( false, true, false, false ) );

$GLOBALS['queries'] = array();
ck( 'a key of neither shape, an institution\'s record ID and nothing at all delete nothing', array( WPCPM_Person_Notes::delete_for( 'anything' ), WPCPM_Person_Notes::delete_for( '' ), WPCPM_Person_Notes::delete_for( null ), WPCPM_Person_Notes::delete_for( array( $other_key ) ) ), array_fill( 0, 4, array( 'deleted' => 0, 'left' => 0 ) ) );
ck( 'and a value that is no key asks no note query', count( array_filter( $GLOBALS['queries'], static function ( $q ) { return 'wpcpm_person_note' === ( $q['post_type'] ?? '' ); } ) ), 0 );

// A note kept under a mentor key goes the same way.
$mentor_note = WPCPM_Person_Notes::add( $mentor_a, 'Good with beginners', 7, array( 'date' => '2026-11-06 11:00:00' ) );
ck( 'a mentor key\'s notes are deleted too', array( WPCPM_Person_Notes::delete_for( $mentor_a ), get_post( $mentor_note ) ), array( array( 'deleted' => 1, 'left' => 0 ), null ) );

// A delete the database refuses, and one that answers yes while the note is still there.
$stay_refused = WPCPM_Person_Notes::add( $erased_key, 'Refused delete.', 7, array( 'date' => '2026-11-07 08:00:00' ) );
$stay_kept    = WPCPM_Person_Notes::add( $erased_key, 'Delete that answers yes.', 7, array( 'date' => '2026-11-07 09:00:00' ) );
$stay_gone    = WPCPM_Person_Notes::add( $erased_key, 'Deleted.', 7, array( 'date' => '2026-11-07 10:00:00' ) );
$GLOBALS['delete_fails'] = array(
	$stay_refused => 'refused',
	$stay_kept    => 'kept',
);

ck( 'a delete refused, and one whose note is still there when read again, are each said as left; the third is deleted', array( WPCPM_Person_Notes::delete_for( $erased_key ), null !== get_post( $stay_refused ), null !== get_post( $stay_kept ), get_post( $stay_gone ) ), array( array( 'deleted' => 1, 'left' => 2 ), true, true, null ) );
ck( 'the notes left are held still', WPCPM_Person_Notes::held_for( $erased_key ), true );

$GLOBALS['delete_fails'] = array();

ck( 'once the deletes go through, the next call deletes both', array( WPCPM_Person_Notes::delete_for( $erased_key ), get_post( $stay_refused ), get_post( $stay_kept ) ), array( array( 'deleted' => 2, 'left' => 0 ), null, null ) );

echo "\n=== Nothing leaves the site ===\n";

ck( 'no email, no option, no action fired', array( $GLOBALS['mails'], wpcpm_test_calls( 'update_option' ) + wpcpm_test_calls( 'add_option' ), wpcpm_test_calls( 'do_action' ) ), array( array(), 0, 0 ) );
ck( 'the enrollments are asked directly, WPCPM_Enrollments::find_by_key(), through no call_user_func() (plan section 11, hand-overs)', array( preg_match( '/WPCPM_Enrollments::find_by_key\(\s*\$key\s*\)/', $src ), preg_match( '/call_user_func\(\s*array\(\s*(?:\$enrollments|\'WPCPM_Enrollments\')/', $src ) ), array( 1, 0 ) );
ck( 'the suite runs on the real WPCPM_Enrollments, no stand-in of the class', str_replace( '\\', '/', (string) ( new ReflectionClass( 'WPCPM_Enrollments' ) )->getFileName() ), WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php' );
ck( 'the class names no option writer and no Airtable client', array( 1 === preg_match( '/\b(update|add)_option\s*\(/', $src ), false !== strpos( $src, 'WPCPM_Airtable' ) ), array( false, false ) );

$order_key = $mentor_a;
$order_sources = array();
foreach ( array( 1, 2, 10 ) as $part ) {
	$order_sources[] = WPCPM_Person_Notes::add( $order_key, 'Part ' . $part, 0, array( 'author_name' => 'Imported from Airtable', 'source' => 'airtable-notes:recORDER000000001:' . $part, 'date' => '2026-12-01 10:00:00' ) );
}
$other_source = WPCPM_Person_Notes::add( $order_key, 'Another source.', 0, array( 'author_name' => 'Imported from Airtable', 'source' => 'airtable-notes:recOTHER000000001:1', 'date' => '2026-12-01 10:00:00' ) );
$newer_note = WPCPM_Person_Notes::add( $order_key, 'Newer.', 0, array( 'author_name' => 'Imported from Airtable', 'date' => '2026-12-02 10:00:00' ) );
ck( 'same-second source parts read in numeric order while other notes keep their date and ID order', array_slice( note_ids( WPCPM_Person_Notes::for_key( $order_key ) ), 0, 5 ), array_merge( array( $newer_note, $other_source ), $order_sources ) );

// A pass that resumes writes the later parts of a source at a later second: the parts of one second read in part order, and a later one stays where its date puts it.
$resume = array();
foreach ( array( array( 1, '2026-11-20 10:00:00' ), array( 2, '2026-11-20 10:00:00' ), array( 3, '2026-11-21 10:00:00' ) ) as list( $part, $date ) ) {
	$resume[ $part ] = WPCPM_Person_Notes::add( $order_key, 'Resumed ' . $part, 0, array( 'author_name' => 'Imported from Airtable', 'source' => 'airtable-notes:recRESUME00000001:' . $part, 'date' => $date ) );
}
ck( 'parts of one source written at different seconds read by date first, and by part number within a second', note_ids( array_values( array_filter( WPCPM_Person_Notes::for_key( $order_key ), static function ( $n ) { return 0 === strpos( $n['source'], 'airtable-notes:recRESUME00000001' ); } ) ) ), array( $resume[3], $resume[1], $resume[2] ) );

echo "\n=== delete_imported(): one imported note taken away again ===\n";

$gone_source = 'airtable-notes:recGONE000000001';
$gone_note   = WPCPM_Person_Notes::add( $student_b, 'Imported once.', 0, array( 'author_name' => 'Imported from Airtable', 'source' => $gone_source, 'date' => '2026-12-03 10:00:00' ) );
$typed_note  = WPCPM_Person_Notes::add( $student_b, 'Written by hand.', 0, array( 'author_name' => 'An Administrator', 'date' => '2026-12-03 11:00:00' ) );
$other_note  = WPCPM_Person_Notes::add( $student_a, 'Imported for another.', 0, array( 'author_name' => 'Imported from Airtable', 'source' => $gone_source . 'x', 'date' => '2026-12-03 12:00:00' ) );
$refused     = array(
	'another source'   => WPCPM_Person_Notes::delete_imported( $student_b, $gone_note, 'airtable-notes:recOTHER000000009' ),
	'another key'      => WPCPM_Person_Notes::delete_imported( $student_a, $gone_note, $gone_source ),
	'no source at all' => WPCPM_Person_Notes::delete_imported( $student_b, $typed_note, '' ),
	'a note by hand'   => WPCPM_Person_Notes::delete_imported( $student_b, $typed_note, $gone_source ),
	'no such note'     => WPCPM_Person_Notes::delete_imported( $student_b, 987654, $gone_source ),
	'a key unknown'    => WPCPM_Person_Notes::delete_imported( 'nobody', $gone_note, $gone_source ),
);
ck( 'a note is taken away only by its own key and its own source: every other ask is refused and deletes nothing', array( $refused, null !== get_post( $gone_note ), null !== get_post( $typed_note ), null !== get_post( $other_note ) ), array( array_fill_keys( array_keys( $refused ), false ), true, true, true ) );
ck( 'the note of its key and source is deleted for good, and the others stay', array( WPCPM_Person_Notes::delete_imported( ' ' . $student_b . ' ', $gone_note, $gone_source ), get_post( $gone_note ), null !== get_post( $typed_note ), null !== get_post( $other_note ), WPCPM_Person_Notes::has_source( $gone_source ) ), array( true, null, true, true, false ) );
$GLOBALS['delete_fails'] = array( $other_note => 'refused' );
ck( 'a delete the database refuses is said as false and the note stays', array( WPCPM_Person_Notes::delete_imported( $student_a, $other_note, $gone_source . 'x' ), null !== get_post( $other_note ) ), array( false, true ) );
$GLOBALS['delete_fails'] = array();
$GLOBALS['delete_fails'] = array( $other_note => 'stays' );
ck( 'a delete that answers true but leaves the note is not believed: false, and the note stays', array( WPCPM_Person_Notes::delete_imported( $student_a, $other_note, $gone_source . 'x' ), null !== get_post( $other_note ) ), array( false, true ) );
$GLOBALS['delete_fails'] = array();
$page_id = max( array_keys( $GLOBALS['posts'] ) ) + 1;
$GLOBALS['posts'][ $page_id ] = clone $GLOBALS['posts'][ $other_note ];
$GLOBALS['posts'][ $page_id ]->post_type = 'page';
$GLOBALS['pmeta'][ $page_id ] = $GLOBALS['pmeta'][ $other_note ];
ck( 'a post of another type with the same key and source is never deleted', array( WPCPM_Person_Notes::delete_imported( $student_a, $page_id, $gone_source . 'x' ), null !== get_post( $page_id ) ), array( false, true ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
