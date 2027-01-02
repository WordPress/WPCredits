<?php
/**
 * The site's record of a mentor (Students and mentors off Airtable, release 1, task A7): one private post of
 * the type `wpcpm_mentor_rec` per mentor, never two per account.
 *
 * What is pinned here and why:
 *
 * - **The type is invisible everywhere.** Private, not public, not queryable, not searchable, no UI, no
 *   REST route, no archive, no rewrite, no query variable, out of the export file, never deleted with a
 *   user, and a capability pair of its own that nobody is granted.
 * - **`fill()` writes by hash.** A new key writes every field given under its meta key, at `private`, the
 *   account as the post's author and the key alone as its title. The same hash again writes nothing at all;
 *   a changed hash writes and keeps the new hash. The key is written after the fields and the hash last
 *   (section 11, item 165): a write cut short leaves a post no reader answers, taken up by the next fill.
 * - **`fill()` refuses** a key that is not a mentor key, a state that is neither `active` nor `inactive`,
 *   and a second record for an account that already holds one under another key.
 * - **The readers** (`find_by_key()`, `for_user()`, `all()`) leave a removed record out, and
 *   `find_by_key( $key, true )` finds it. Every query names its statuses; none asks for `any`.
 * - **`remove()` only moves a record to `wpcpm_removed`**: nothing is deleted or trashed.
 * - **Names in every script come back byte for byte.**
 * - **`delete_all()`** removes every post of the type at both statuses, with its meta. Uninstall only.
 * - **Nothing leaves the site:** no email, no Airtable request, no option but the lock's row. `fill()` and
 *   `remove()` take no lock, write no history row and fire no action (read off their bodies).
 * - **The site's writers** (`insert()`, `patch()`, `set_state()`, `erase()`) each take the mentor's own lock
 *   (`WPCPM_Lock` on the options stand-in of `bin/stubs/options-lock-wpdb.php`), refuse before it what they can,
 *   write one `mentor_rec_changed` row through the real audit log while the lock is held, and fire
 *   `wpcpm_mentor_rec_changed` once after it is let go. A row the log refuses (`insert_fails_type`) puts back what
 *   was written and fires nothing. No row holds a personal value. No file under includes/ calls them but the
 *   activation.
 *
 * The status `wpcpm_removed` is registered by `WPCPM_Enrollments` (task A3), through its real
 * `register_post_status()` here, as `init` does; the class only writes the status. The query stand-in drops a
 * status not registered when it runs, as WP_Query does (plan section 11, item 32).
 *
 * Run from the plugin root:  php bin/test-mentor-records.php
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
$GLOBALS['remote']        = array();
$GLOBALS['actions']       = array(); // Each action fired, with its arguments and the mentor locks held as it fired.
$GLOBALS['opts']          = array(); // The options table, as far as the mentor's lock (WPCPM_Lock) reaches it.
$GLOBALS['events']        = array(); // The order of the lock's statements, the history rows and the actions.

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
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_name   = '';
	public $post_author  = '0';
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
	$held = array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, 'wpcpm_mrec_' ); } ) );
	$GLOBALS['actions'][] = array( 'hook' => $hook, 'args' => $args, 'locks' => $held );
	$GLOBALS['events'][]  = 'action ' . $hook;
}

// What the audit log's writer calls, as core's do for the values the suite gives them.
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
	return '2026-12-01 10:00';
}

function register_post_type( $type, $args ) {
	$GLOBALS['post_types'][ $type ] = $args;
}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

function update_meta_cache( $type, $ids ) {}

// The post cache, as a site keeps one per request: a get_post() of a post not in it reads the database and caches
// it, and core's _prime_post_caches() reads every post a lookup found that is not cached yet in one query (and,
// asked, primes their meta). Each read of the posts table is counted in `$GLOBALS['post_reads']`. A write to a post
// drops it from the cache, as clean_post_cache() does.
$GLOBALS['post_cache'] = array();
$GLOBALS['post_reads'] = 0;

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	$missing = array();

	foreach ( array_map( 'intval', (array) $ids ) as $id ) {
		if ( isset( $GLOBALS['posts'][ $id ] ) && ! isset( $GLOBALS['post_cache'][ $id ] ) ) {
			$missing[] = $id;
		}
	}

	if ( array() !== $missing ) {
		++$GLOBALS['post_reads'];

		foreach ( $missing as $id ) {
			$GLOBALS['post_cache'][ $id ] = true;
		}
	}

	if ( $update_meta_cache ) {
		update_meta_cache( 'post', array_map( 'intval', (array) $ids ) );
	}
}

function clean_post_cache( $id ) {
	unset( $GLOBALS['post_cache'][ (int) $id ] );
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

/** Core's `wp_cache_delete()` as far as this suite reads it: a user's copy and a post's meta copy are dropped. */
function wp_cache_delete( $key, $group = '' ) {
	if ( 'users' === $group ) {
		unset( $GLOBALS['guard_user_copies'][ (int) $key ] );
	}

	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['meta_copy'][ (int) $key ] );
	}

	return true;
}

function get_userdata( $id ) {
	if ( isset( $GLOBALS['guard_user_copies'][ (int) $id ] ) ) {
		return $GLOBALS['guard_user_copies'][ (int) $id ];
	}
	return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_insert_post', $postarr );

	// A history row is marked among the events, so a check can say it was written under the lock, before the action.
	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['events'][] = 'history row';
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
	clean_post_cache( $id );

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', $postarr );
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	// The words too: since eraser fix 7 a history row's are written by an update, after the key that lists it.
	foreach ( array( 'post_title', 'post_status', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = $postarr[ $field ];
		}
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	clean_post_cache( $id );

	return $id;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	$id = (int) $id;

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return null;
	}

	// A post not in the cache is read from the database, as a site reads it.
	if ( ! isset( $GLOBALS['post_cache'][ $id ] ) ) {
		++$GLOBALS['post_reads'];
		$GLOBALS['post_cache'][ $id ] = true;
	}

	return $GLOBALS['posts'][ $id ];
}

function get_post_status( $id ) {
	$post = get_post( $id );

	return $post ? $post->post_status : false;
}

// One row per key, as the class keeps it: read single, the value or ''; read whole, a list of its one row or none.
// A request's own copy of a post's meta, when a scenario plants one, answers before the table until the request drops it.
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$from = isset( $GLOBALS['meta_copy'][ (int) $id ] ) && array_key_exists( $key, $GLOBALS['meta_copy'][ (int) $id ] ) ? $GLOBALS['meta_copy'][ (int) $id ] : ( isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array() );
	$has  = array_key_exists( $key, $from );

	if ( ! $single ) {
		return $has ? array( $from[ $key ] ) : array();
	}

	return $has ? $from[ $key ] : '';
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
	// A request cut short at this write: nothing after it runs.
	if ( ( $GLOBALS['dies_at_key'] ?? '' ) === $key ) {
		$GLOBALS['dies_at_key'] = '';
		throw new RuntimeException( 'The request was cut short.' );
	}
	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}
	// The Nth write of one key refused, the writes before it taken: a put-back's write, for one.
	if ( isset( $GLOBALS['meta_fails_nth'] ) && $GLOBALS['meta_fails_nth'][0] === $key && 0 === --$GLOBALS['meta_fails_nth'][1] ) {
		unset( $GLOBALS['meta_fails_nth'] );
		return false;
	}
	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) && serialize( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) === serialize( $value ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $value;
	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key ) );
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = wpcpm_test_as_meta( wp_unslash( $value ) );
	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return true;
}

function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );
	clean_post_cache( $id );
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

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['remote'][] = $url;
	return new WP_Error( 'http_request_failed', 'no network in a suite' );
}

function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

/** The statuses a query knows: WordPress's own, and those registered so far in this request. */
function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

/**
 * The query, stood in: by type, by the statuses named (an unregistered one dropped, as WP_Query drops it), by
 * author and by one meta pair, in post ID order. It records every call, so a check can read the statuses each one
 * named.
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

		// The database compares a title without regard to letter case, so the stand-in does too.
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

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}

	if ( isset( $args['posts_per_page'] ) && (int) $args['posts_per_page'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['posts_per_page'] );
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
 * The Airtable client, stood in whole (the class is not loaded here): every request fails and is recorded,
 * so the last check can say the record asked Airtable nothing.
 */
class WPCPM_Airtable {
	public static $asked = array();

	public function __construct( ...$args ) {
		self::$asked[] = '__construct';
	}

	public function __call( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}

	public static function __callStatic( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}
}

require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';

// The status is registered by its real call, as `init` does: the class under test writes it and never registers it.
WPCPM_Enrollments::register_post_status();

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

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

// The mark an erasure writes on a record first (`WPCPM_People_Privacy::mark()`), as `wp_hash()` of an address.
const WPCPM_TEST_MARK = 'a-hash-of-the-address';

/**
 * The store's erase as the eraser calls it: the record marked first, unless it carries a mark already, erased under
 * that mark, and the mark the call put on it taken off again, as the eraser's read-back takes it off.
 *
 * @param int $post_id The mentor record's post ID.
 * @param int $actor   Who erases.
 * @return array|WP_Error What the store answers.
 */
function wpcpm_test_mrec_erase( $post_id, $actor ) {
	$marked = isset( $GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_erasing'] );

	if ( ! $marked ) {
		$GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_erasing'] = WPCPM_TEST_MARK;
	}

	$answer = WPCPM_Mentor_Records::erase( $post_id, $actor, WPCPM_TEST_MARK );

	if ( ! $marked ) {
		unset( $GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_erasing'] );
	}

	return $answer;
}

// The accounts used by the store fixtures exist independently of the records they hold.
foreach ( range( 1, 1500 ) as $fixture_account ) {
	$GLOBALS['users'][ $fixture_account ] = (object) array( 'ID' => $fixture_account, 'user_email' => '' );
}


foreach ( array( 7, 8, 9, 10, 11, 12 ) as $uid ) {
	$user               = new stdClass();
	$user->ID           = $uid;
	$user->display_name = 'Mentor ' . chr( 58 + $uid );
	$GLOBALS['users'][ $uid ] = $user;
}

$mentor_a = 'recMNTA000000000A';
$mentor_b = 'recMNTB000000000B';
$mentor_c = 'mntSITE00000000C1';
$mentor_d = 'recMNTD000000000D';

/** The Mentors "Anything else" column, byte for byte the base's: its apostrophe is U+2019. */
const MENTOR_ANYTHING_ELSE = "Anything else you\xE2\x80\x99d like us to know?";

/**
 * Every field of a mentor record, as the fill gives it (`WPCPM_People_Fill::mentor_fields()`): the address trimmed
 * and lowercased; the country as the linked country's name (section 11, item 122); `sponsorship` and `answers` each
 * a map of the Mentors column name to its cell's text, non-empty cells only (a single select its choice, a checkbox
 * ticked "1", a linked record its record ID); the hours as text; `since` a Unix time (1 March 2026, 10:00 UTC).
 */
function mentor_fields( $key, $user_id, $state = 'active', array $over = array() ) {
	if ( is_int( $user_id ) && $user_id > 0 && ! isset( $GLOBALS['users'][ $user_id ] ) ) {
		$GLOBALS['users'][ $user_id ] = (object) array( 'ID' => $user_id, 'user_email' => 'account.' . $user_id . '@example.org' );
	}
	return array_merge(
		array(
			'user_id'     => $user_id,
			'key'         => $key,
			'state'       => $state,
			'name'        => 'Mentor A',
			'email'       => 'mentor.a@example.org',
			'profile'     => 'mentor-a',
			'country'     => 'Poland',
			'languages'   => array( 'English', 'Polish' ),
			'expertise'   => array( 'Core', 'Polyglots' ),
			'sponsorship' => array(
				'Sponsored'                                    => 'Yes',
				'Sponsor company'                              => 'Company A',
				'Sponsor Company Name'                         => 'recSPNS00000000A1',
				'Wants to be in the looking for sponsors list' => 'No',
			),
			'hours'       => '2',
			'answers'     => array(
				'Teacher from a participating institution?' => 'No',
				MENTOR_ANYTHING_ELSE                        => 'Nothing else.',
				'GPL & Trademark'                           => '1',
				'Privacy Policy Compliance'                 => '1',
			),
			'application' => 0,
			'help_desk'   => 'https://example.org/help/1',
			'since'       => 1772359200,
			'airtable'    => $key,
		),
		$over
	);
}

echo "=== The type is invisible everywhere ===\n";

WPCPM_Mentor_Records::init();
ck( 'init() registers the type on init, and nothing else', $GLOBALS['hooks'], array( array( 'init', array( 'WPCPM_Mentor_Records', 'register_post_type' ) ) ) );

WPCPM_Mentor_Records::register_post_type();
$args = isset( $GLOBALS['post_types']['wpcpm_mentor_rec'] ) ? $GLOBALS['post_types']['wpcpm_mentor_rec'] : array();
ck( 'the type is wpcpm_mentor_rec, within WordPress\'s twenty characters', array( WPCPM_Mentor_Records::POST_TYPE, strlen( WPCPM_Mentor_Records::POST_TYPE ) <= 20, isset( $GLOBALS['post_types']['wpcpm_mentor_rec'] ) ), array( 'wpcpm_mentor_rec', true, true ) );
ck(
	'not public, not queryable, not searchable, no UI, no menu, no REST, no menus screen, no archive, no rewrite, no query variable, not exported, not deleted with a user',
	array(
		$args['public'] ?? null,
		$args['publicly_queryable'] ?? null,
		$args['exclude_from_search'] ?? null,
		$args['show_ui'] ?? null,
		$args['show_in_menu'] ?? null,
		$args['show_in_rest'] ?? null,
		$args['show_in_nav_menus'] ?? null,
		$args['has_archive'] ?? null,
		$args['rewrite'] ?? null,
		$args['query_var'] ?? null,
		$args['can_export'] ?? null,
		$args['delete_with_user'] ?? null,
	),
	array( false, false, true, false, false, false, false, false, false, false, false, false )
);
ck( 'a capability pair of its own, mapped', array( $args['capability_type'] ?? null, $args['map_meta_cap'] ?? null ), array( array( 'wpcpm_mentor_rec', 'wpcpm_mentor_recs' ), true ) );
ck( 'the two states', array( WPCPM_Mentor_Records::ACTIVE, WPCPM_Mentor_Records::INACTIVE ), array( 'active', 'inactive' ) );
// The fill stores one country: its name where it resolved the link, else its record ID (plan section 11, item 109).
$country_doc = ( new ReflectionClassConstant( 'WPCPM_Mentor_Records', 'META_COUNTRY' ) )->getDocComment();
ck( 'META_COUNTRY says it holds a name where the fill resolved one, else a Countries record ID', 1 === preg_match( '/\bname\b.*\belse\b.*Countries record ID/', (string) $country_doc ), true );
ck( 'the statuses: readers at private, the removed lookups and delete_all() at private and wpcpm_removed', array( WPCPM_Mentor_Records::READ_STATUSES, WPCPM_Mentor_Records::ALL_STATUSES, WPCPM_Mentor_Records::ALL_STATUSES[1] === WPCPM_People_Keys::STATUS_REMOVED ), array( array( 'private' ), array( 'private', 'wpcpm_removed' ), true ) );
ck(
	'the fields by name, each under its meta key, in the order of the plan',
	WPCPM_Mentor_Records::FIELDS,
	array(
		'key'         => '_wpcpm_mrec_key',
		'state'       => '_wpcpm_mrec_state',
		'name'        => '_wpcpm_mrec_name',
		'email'       => '_wpcpm_mrec_email',
		'profile'     => '_wpcpm_mrec_profile',
		'country'     => '_wpcpm_mrec_country',
		'languages'   => '_wpcpm_mrec_languages',
		'expertise'   => '_wpcpm_mrec_expertise',
		'sponsorship' => '_wpcpm_mrec_sponsorship',
		'hours'       => '_wpcpm_mrec_hours',
		'answers'     => '_wpcpm_mrec_answers',
		'application' => '_wpcpm_mrec_application',
		'help_desk'   => '_wpcpm_mrec_help_desk',
		'since'       => '_wpcpm_mrec_since',
		'given'       => '_wpcpm_mrec_given',
		'places'      => '_wpcpm_mrec_places',
		'airtable'    => '_wpcpm_mrec_airtable',
		'source'      => '_wpcpm_mrec_source',
	)
);
$constants = array();
foreach ( array_keys( WPCPM_Mentor_Records::FIELDS ) as $field ) {
	$constants[ $field ] = constant( 'WPCPM_Mentor_Records::META_' . strtoupper( $field ) );
}
ck( 'one META_ constant per meta key, each the field\'s', $constants, WPCPM_Mentor_Records::FIELDS );
ck( 'the status is registered by another class (A3), WPCPM_Enrollments, never by this one', isset( $GLOBALS['post_statuses']['wpcpm_removed'] ), true );

echo "\n=== fill() of a new key ===\n";

$GLOBALS['calls'] = array();
// The address as a person might type it, so the class's own trimming and lowercasing is seen; the fill gives it so.
$given            = mentor_fields( $mentor_a, 7, 'active', array( 'email' => '  Mentor.A@Example.ORG ' ) );
$first            = WPCPM_Mentor_Records::fill( $given, 'hash-1' );
ck( 'answers the new post and written true', is_array( $first ) ? array( is_int( $first['post_id'] ) && $first['post_id'] > 0, $first['written'] ) : said( $first ), array( true, true ) );
$a_id = is_array( $first ) ? $first['post_id'] : 0;
$post = get_post( $a_id );
ck( 'a private post of the type, the account its author, the key alone its title', $post ? array( $post->post_type, $post->post_status, $post->post_author, $post->post_title ) : null, array( 'wpcpm_mentor_rec', 'private', '7', $mentor_a ) );

$expected_meta = array();
foreach ( WPCPM_Mentor_Records::FIELDS as $field => $meta_key ) {
	// The hours given are the mentor's own answers (1.123.164), and so are the places (1.123.183): no fill gives them.
	if ( in_array( $field, array( 'source', 'given', 'places' ), true ) ) {
		continue;
	}
	$expected_meta[ $meta_key ] = 'email' === $field ? 'mentor.a@example.org' : wpcpm_test_as_meta( $given[ $field ] );
}
$written_meta = array();
foreach ( $expected_meta as $meta_key => $unused ) {
	$written_meta[ $meta_key ] = get_post_meta( $a_id, $meta_key, true );
}
ck( 'every field given is written under its meta key, the address trimmed and lowercased', $written_meta, $expected_meta );
$source = get_post_meta( $a_id, '_wpcpm_mrec_source', true );
ck( 'the hash is kept with the time it was written', array( is_array( $source ) ? $source['hash'] : null, is_array( $source ) && is_int( $source['at'] ) && $source['at'] > 0 ), array( 'hash-1', true ) );
ck( 'the key is written before the hash, so a write cut short is written again by the next fill', array_search( '_wpcpm_mrec_key', array_keys( $GLOBALS['pmeta'][ $a_id ] ), true ) < array_search( '_wpcpm_mrec_source', array_keys( $GLOBALS['pmeta'][ $a_id ] ), true ), true );
ck( 'no user_id meta: the account is the post\'s author', isset( $GLOBALS['pmeta'][ $a_id ]['_wpcpm_mrec_user_id'] ), false );

$got = WPCPM_Mentor_Records::get( $a_id );
$expected_get = array();
foreach ( array_keys( WPCPM_Mentor_Records::FIELDS ) as $field ) {
	$expected_get[ $field ] = 'source' === $field ? $source : ( $expected_meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] ?? '' );
}
$expected_get['application'] = 0;
$expected_get['post_id']     = $a_id;
$expected_get['user_id'] = 7;
$expected_get['removed'] = false;
ck( 'get() answers the fields by name, with post_id, user_id and removed false', $got, $expected_get );
ck( 'get() of a post that is not a mentor record is null', array( WPCPM_Mentor_Records::get( wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Other' ) ) ), WPCPM_Mentor_Records::get( 99999 ), WPCPM_Mentor_Records::get( 'x' ) ), array( null, null, null ) );

echo "\n=== fill() writes by hash ===\n";

$GLOBALS['calls'] = array();
$again            = WPCPM_Mentor_Records::fill( $given, 'hash-1' );
ck( 'the same hash answers written false for the same post', $again, array( 'post_id' => $a_id, 'written' => false ) );
ck( 'and makes no write at all: no update_post_meta(), add_post_meta(), wp_insert_post() or wp_update_post()', array( wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'add_post_meta' ), wpcpm_test_calls( 'wp_insert_post' ), wpcpm_test_calls( 'wp_update_post' ) ), array( 0, 0, 0, 0 ) );
ck( 'the same hash with the post ID given writes nothing either', array( WPCPM_Mentor_Records::fill( $given, 'hash-1', $a_id ), wpcpm_test_calls( 'update_post_meta' ) ), array( array( 'post_id' => $a_id, 'written' => false ), 0 ) );

$GLOBALS['calls'] = array();
$changed          = WPCPM_Mentor_Records::fill( mentor_fields( $mentor_a, 7, 'inactive', array( 'hours' => '4' ) ), 'hash-2' );
ck( 'a changed hash writes the same post and answers written true', $changed, array( 'post_id' => $a_id, 'written' => true ) );
ck( 'with the new values and the new hash kept', array( get_post_meta( $a_id, '_wpcpm_mrec_state', true ), get_post_meta( $a_id, '_wpcpm_mrec_hours', true ), get_post_meta( $a_id, '_wpcpm_mrec_source', true )['hash'] ), array( 'inactive', '4', 'hash-2' ) );
ck( 'and no second post is made for the key', array( wpcpm_test_calls( 'wp_insert_post' ), count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_mentor_rec' === $p->post_type; } ) ) ), array( 0, 1 ) );

$GLOBALS['calls'] = array();
$partial          = WPCPM_Mentor_Records::fill( array( 'user_id' => 7, 'key' => $mentor_a, 'hours' => '5' ), 'hash-3' );
ck( 'a fill that gives some fields writes those (the key among them) and the hash only', array( $partial, wpcpm_test_calls( 'update_post_meta' ), get_post_meta( $a_id, '_wpcpm_mrec_hours', true ), get_post_meta( $a_id, '_wpcpm_mrec_state', true ) ), array( array( 'post_id' => $a_id, 'written' => true ), 3, '5', 'inactive' ) );
$GLOBALS['calls'] = array();
$unknown_field    = WPCPM_Mentor_Records::fill( array( 'user_id' => 7, 'key' => $mentor_a, 'hours' => '9', 'nickname' => 'x' ), 'hash-4' );
ck( 'wpcpm_mrec_field: a field not in FIELDS is refused, before anything is written', array( said( $unknown_field ), wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'wp_insert_post' ), wpcpm_test_calls( 'wp_update_post' ), isset( $GLOBALS['pmeta'][ $a_id ]['_wpcpm_mrec_nickname'] ), get_post_meta( $a_id, '_wpcpm_mrec_hours', true ) ), array( array( 'wpcpm_mrec_field', 'The mentor record has no field nickname.' ), 0, 0, 0, false, '5' ) );
ck( 'and a new key with such a field makes no post', array( said( WPCPM_Mentor_Records::fill( mentor_fields( 'mntFIELD0000000X1', 0, 'active', array( 'mentor_id' => 3 ) ), 'h' ) )[0] ?? null, wpcpm_test_calls( 'wp_insert_post' ) ), array( 'wpcpm_mrec_field', 0 ) );
ck( 'a source given in the fields is not written over the hash', array( WPCPM_Mentor_Records::fill( array( 'user_id' => 7, 'key' => $mentor_a, 'source' => 'forged' ), 'hash-5' )['written'], get_post_meta( $a_id, '_wpcpm_mrec_source', true )['hash'] ), array( true, 'hash-5' ) );

echo "\n=== fill() refuses ===\n";

$before_posts = count( $GLOBALS['posts'] );
$GLOBALS['calls'] = array();
$bad = array(
	'a key too short'                 => WPCPM_Mentor_Records::fill( mentor_fields( 'recSHORT', 8 ), 'h' ),
	'a key with a trailing newline'   => WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b . "\n", 8 ), 'h' ),
	'a key with space around it'      => WPCPM_Mentor_Records::fill( mentor_fields( ' ' . $mentor_b, 8 ), 'h' ),
	'an enrollment key'               => WPCPM_Mentor_Records::fill( mentor_fields( 'enrSITE00000000A1', 8 ), 'h' ),
	'a key that is not a string'      => WPCPM_Mentor_Records::fill( mentor_fields( 12345678901234567, 8 ), 'h' ),
	'no key at all'                   => WPCPM_Mentor_Records::fill( array( 'user_id' => 8, 'state' => 'active' ), 'h' ),
);
foreach ( $bad as $why => $answer ) {
	ck( 'wpcpm_mrec_key: ' . $why, said( $answer ), array( 'wpcpm_mrec_key', 'That is not a mentor key.' ) );
}
foreach (
	array(
		'paused'                    => WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8, 'paused' ), 'h' ),
		'Active, capitalized'       => WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8, 'Active' ), 'h' ),
		'empty'                     => WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8, '' ), 'h' ),
		'not a string'              => WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8, array( 'active' ) ), 'h' ),
		'missing on a new record'   => WPCPM_Mentor_Records::fill( array( 'user_id' => 8, 'key' => $mentor_b, 'name' => 'Mentor B' ), 'h' ),
		'bad on an existing record' => WPCPM_Mentor_Records::fill( array( 'user_id' => 7, 'key' => $mentor_a, 'state' => 'gone' ), 'h' ),
	) as $why => $answer
) {
	ck( 'wpcpm_mrec_state: a state ' . $why, said( $answer ), array( 'wpcpm_mrec_state', 'A mentor is active or inactive.' ) );
}
$twice = WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 7 ), 'h' );
ck( 'wpcpm_mrec_twice: a second record for an account that holds one under another key', said( $twice ), array( 'wpcpm_mrec_twice', 'This account already has a mentor record.' ) );
ck( 'wpcpm_mrec_unknown: a post ID given that is not a mentor record, or is another key\'s', array( said( WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8 ), 'h', 99999 ) ), said( WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8 ), 'h', $a_id ) ) ), array( array( 'wpcpm_mrec_unknown', 'The mentor record was not found.' ), array( 'wpcpm_mrec_unknown', 'The mentor record was not found.' ) ) );
ck( 'and nothing refused was written', array( count( $GLOBALS['posts'] ), wpcpm_test_calls( 'wp_insert_post' ), wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'wp_update_post' ) ), array( $before_posts, 0, 0, 0 ) );
ck( 'the account\'s own record under its own key is still one record', WPCPM_Mentor_Records::fill( mentor_fields( $mentor_a, 7 ), 'hash-6' ), array( 'post_id' => $a_id, 'written' => true ) );

$GLOBALS['meta_fails_key'] = '_wpcpm_mrec_name';
$refused_write              = WPCPM_Mentor_Records::fill( mentor_fields( $mentor_a, 7, 'active', array( 'name' => 'Mentor A, renamed' ) ), 'hash-7' );
$GLOBALS['meta_fails_key'] = '';
ck( 'a meta write the database refuses is said, and the hash is not kept, so the next fill writes again', array( said( $refused_write ), get_post_meta( $a_id, '_wpcpm_mrec_source', true ) ), array( array( 'wpcpm_mrec_write', 'The mentor record could not be written. Try again in a while.' ), '' ) );
ck( 'and the next fill does', WPCPM_Mentor_Records::fill( mentor_fields( $mentor_a, 7 ), 'hash-7' ), array( 'post_id' => $a_id, 'written' => true ) );

$GLOBALS['insert_fails'] = true;
ck( 'a new record the database refuses is said, never answered as written', is_wp_error( WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8 ), 'h' ) ), true );
$GLOBALS['insert_fails'] = false;

// A new record whose key meta is refused leaves its post behind: it is taken up again, never doubled.
$orphan_key                = 'mntORPHAN00000001';
$GLOBALS['meta_fails_key'] = '_wpcpm_mrec_key';
$orphan_first              = WPCPM_Mentor_Records::fill( mentor_fields( $orphan_key, 11, 'active', array( 'name' => 'Mentor O' ) ), 'hash-o' );
$GLOBALS['meta_fails_key'] = '';
$orphan_ids                = static function () use ( $orphan_key ) {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) use ( $orphan_key ) { return 'wpcpm_mentor_rec' === $p->post_type && $p->post_title === $orphan_key; } ) );
};
$orphan_id                 = (int) ( $orphan_ids()[0] ?? 0 );
ck( 'orphan: the refused key write is said, and its post is left with no key', array( said( $orphan_first )[0] ?? null, count( $orphan_ids() ), get_post_meta( $orphan_id, '_wpcpm_mrec_key', true ) ), array( 'wpcpm_mrec_write', 1, '' ) );
ck( 'orphan: no reader answers a row with no key', array( WPCPM_Mentor_Records::for_user( 11 ), WPCPM_Mentor_Records::get( $orphan_id ), in_array( '', array_column( WPCPM_Mentor_Records::all(), 'key' ), true ), WPCPM_Mentor_Records::find_by_key( $orphan_key, true ) ), array( 0, null, false, 0 ) );
$orphan_again = WPCPM_Mentor_Records::fill( mentor_fields( $orphan_key, 11, 'active', array( 'name' => 'Mentor O' ) ), 'hash-o' );
ck( 'orphan: the next fill takes the same post up again, with no twice refusal, and stores the key', array( said( $orphan_again ), count( $orphan_ids() ), get_post_meta( $orphan_id, '_wpcpm_mrec_key', true ), WPCPM_Mentor_Records::find_by_key( $orphan_key ), WPCPM_Mentor_Records::for_user( 11 ) ), array( array( 'post_id' => $orphan_id, 'written' => true ), 1, $orphan_key, $orphan_id, $orphan_id ) );
ck( 'orphan: and a fill after that is by hash again', WPCPM_Mentor_Records::fill( mentor_fields( $orphan_key, 11, 'active', array( 'name' => 'Mentor O' ) ), 'hash-o' ), array( 'post_id' => $orphan_id, 'written' => false ) );
ck( 'orphan: a post given by ID with no key yet but the key as its title is taken up too', array( WPCPM_Mentor_Records::fill( mentor_fields( $orphan_key, 11 ), 'hash-o2', $orphan_id ), WPCPM_Mentor_Records::fill( mentor_fields( 'mntORPHAN00000002', 0 ), 'h', $orphan_id ) instanceof WP_Error ), array( array( 'post_id' => $orphan_id, 'written' => true ), true ) );

// The key is written after the fields and the stamp last (section 11, item 165), as an enrollment's: a request cut
// short after the first field leaves a post no reader answers, which the next fill takes up and completes.
$cut_key                = 'mntCUTSHORT000001';
$cut_posts              = static function () use ( $cut_key ) {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) use ( $cut_key ) { return 'wpcpm_mentor_rec' === $p->post_type && $p->post_title === $cut_key; } ) );
};
$GLOBALS['calls']       = array();
$GLOBALS['dies_at_key'] = '_wpcpm_mrec_name';
try {
	WPCPM_Mentor_Records::fill( mentor_fields( $cut_key, 13, 'active', array( 'name' => 'Mentor K' ) ), 'hash-k' );
	$cut_died = false;
} catch ( RuntimeException $e ) {
	$cut_died = true;
}
$GLOBALS['dies_at_key'] = '';
$cut_id                 = (int) ( $cut_posts()[0] ?? 0 );
ck( 'cut short after the first field: the post holds that field, and no key and no stamp', array( $cut_died, count( $cut_posts() ), get_post_meta( $cut_id, '_wpcpm_mrec_state', true ), get_post_meta( $cut_id, '_wpcpm_mrec_key', true ), get_post_meta( $cut_id, '_wpcpm_mrec_source', true ) ), array( true, 1, 'active', '', '' ) );
ck( 'and no reader answers it', array( WPCPM_Mentor_Records::for_user( 13 ), WPCPM_Mentor_Records::get( $cut_id ), in_array( $cut_id, array_column( WPCPM_Mentor_Records::all(), 'post_id' ), true ), in_array( $cut_id, array_column( WPCPM_Mentor_Records::all( 'active' ), 'post_id' ), true ), WPCPM_Mentor_Records::find_by_key( $cut_key, true ) ), array( 0, null, false, false, 0 ) );
$GLOBALS['calls'] = array();
$cut_again        = WPCPM_Mentor_Records::fill( mentor_fields( $cut_key, 13, 'active', array( 'name' => 'Mentor K' ) ), 'hash-k' );
$cut_order        = array_values( array_map( static function ( $c ) { return $c[1][1]; }, array_filter( $GLOBALS['calls'], static function ( $c ) use ( $cut_id ) { return 'update_post_meta' === $c[0] && $cut_id === (int) $c[1][0]; } ) ) );
ck( 'the next fill completes the same post: one record, found by its key and its account', array( said( $cut_again ), count( $cut_posts() ), wpcpm_test_calls( 'wp_insert_post' ), WPCPM_Mentor_Records::find_by_key( $cut_key ), WPCPM_Mentor_Records::for_user( 13 ), get_post_meta( $cut_id, '_wpcpm_mrec_name', true ), get_post_meta( $cut_id, '_wpcpm_mrec_source', true )['hash'] ?? null ), array( array( 'post_id' => $cut_id, 'written' => true ), 1, 0, $cut_id, $cut_id, 'Mentor K', 'hash-k' ) );
ck( 'the key is written after every field, the stamp last', array_slice( $cut_order, -2 ), array( '_wpcpm_mrec_key', '_wpcpm_mrec_source' ) );
// Out of the suite's store again, as the decoy below, so the readers' checks count the records they always have.
unset( $GLOBALS['posts'][ $cut_id ], $GLOBALS['pmeta'][ $cut_id ] );

// A half-written post that holds a field row an earlier attempt left (the wave's review): the take-up deletes it, so
// the post's record is this fill's fields alone.
$left_key = 'mntLEFTOVER000001';
$left_id  = wp_insert_post( array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => 'private', 'post_title' => $left_key, 'post_author' => 0 ) );
update_post_meta( $left_id, '_wpcpm_mrec_state', 'inactive' );
update_post_meta( $left_id, '_wpcpm_mrec_application', 4242 );
$left_fill = WPCPM_Mentor_Records::fill( array( 'user_id' => 0, 'key' => $left_key, 'state' => 'active', 'name' => 'Mentor H' ), 'hash-h' );
ck( 'a half-written post taken up: the leftover application row is gone, the fields given are written, the key and the stamp', array( said( $left_fill ), isset( $GLOBALS['pmeta'][ $left_id ]['_wpcpm_mrec_application'] ), get_post_meta( $left_id, '_wpcpm_mrec_state', true ), get_post_meta( $left_id, '_wpcpm_mrec_name', true ), WPCPM_Mentor_Records::find_by_key( $left_key ) ), array( array( 'post_id' => $left_id, 'written' => true ), false, 'active', 'Mentor H', $left_id ) );
unset( $GLOBALS['posts'][ $left_id ], $GLOBALS['pmeta'][ $left_id ] );

// A half-written post given no state is refused: it is written whole, as a new record is, and keeps its rows.
$nostate_key = 'mntNOSTATE0000001';
$nostate_id  = wp_insert_post( array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => 'private', 'post_title' => $nostate_key, 'post_author' => 0 ) );
update_post_meta( $nostate_id, '_wpcpm_mrec_state', 'active' );
update_post_meta( $nostate_id, '_wpcpm_mrec_name', 'Mentor N' );
$nostate_rows = $GLOBALS['pmeta'][ $nostate_id ];
ck( 'a half-written post given no state: refused wpcpm_mrec_state, its rows kept as they were, still no key', array( said( WPCPM_Mentor_Records::fill( array( 'user_id' => 0, 'key' => $nostate_key, 'name' => 'Mentor N' ), 'hash-n' ) ), $GLOBALS['pmeta'][ $nostate_id ] === $nostate_rows, get_post_meta( $nostate_id, '_wpcpm_mrec_key', true ) ), array( array( 'wpcpm_mrec_state', 'A mentor is active or inactive.' ), true, '' ) );
ck( 'and given by its ID, the same', array( said( WPCPM_Mentor_Records::fill( array( 'user_id' => 0, 'key' => $nostate_key, 'name' => 'Mentor N' ), 'hash-n', $nostate_id ) ), $GLOBALS['pmeta'][ $nostate_id ] === $nostate_rows ), array( array( 'wpcpm_mrec_state', 'A mentor is active or inactive.' ), true ) );
unset( $GLOBALS['posts'][ $nostate_id ], $GLOBALS['pmeta'][ $nostate_id ] );

// The database finds a title without regard to letter case, and keys are case-sensitive: a half-written post whose
// title differs from the key only in letter case is another key's, never taken up.
$case_key   = 'mntCaseKey0000001';
$case_decoy = wp_insert_post( array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => 'private', 'post_title' => strtolower( $case_key ), 'post_author' => 0 ) );
$case_fill  = WPCPM_Mentor_Records::fill( mentor_fields( $case_key, 0, 'active', array( 'name' => 'Mentor C' ) ), 'hash-c' );
ck( 'orphan: a half-written post whose title differs from the key only in letter case is not taken up', array( is_array( $case_fill ) && $case_fill['post_id'] !== $case_decoy, get_post( $case_decoy )->post_title, get_post_meta( $case_decoy, '_wpcpm_mrec_key', true ), WPCPM_Mentor_Records::find_by_key( $case_key ) === ( is_array( $case_fill ) ? $case_fill['post_id'] : -1 ) ), array( true, strtolower( $case_key ), '', true ) );
// Out of the suite's store again, so the readers' checks below count the records they always have.
foreach ( array( $case_decoy, is_array( $case_fill ) ? $case_fill['post_id'] : 0 ) as $case_id ) {
	unset( $GLOBALS['posts'][ $case_id ], $GLOBALS['pmeta'][ $case_id ] );
}

// The same hash with an account found later still writes the account.
$late_key   = 'mntLATE0000000001';
$late_first = WPCPM_Mentor_Records::fill( mentor_fields( $late_key, 0, 'active', array( 'name' => 'Mentor L' ) ), 'hash-l' );
$late_id    = is_array( $late_first ) ? $late_first['post_id'] : 0;
$GLOBALS['calls'] = array();
ck( 'same hash, an account found later: the author is written, and written true', array( WPCPM_Mentor_Records::fill( mentor_fields( $late_key, 12, 'active', array( 'name' => 'Mentor L' ) ), 'hash-l' ), get_post( $late_id )->post_author, wpcpm_test_calls( 'wp_update_post' ) ), array( array( 'post_id' => $late_id, 'written' => true ), '12', 1 ) );
ck( 'and the same again writes nothing', WPCPM_Mentor_Records::fill( mentor_fields( $late_key, 12, 'active', array( 'name' => 'Mentor L' ) ), 'hash-l' ), array( 'post_id' => $late_id, 'written' => false ) );
ck( 'and a fill with no user_id leaves the author as it is, by hash', array( WPCPM_Mentor_Records::fill( array( 'key' => $late_key, 'name' => 'Mentor L' ), 'hash-l' ), get_post( $late_id )->post_author ), array( array( 'post_id' => $late_id, 'written' => false ), '12' ) );

echo "\n=== The readers, and a removed record in none of them ===\n";

$b_id = WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8, 'inactive', array( 'name' => 'Mentor B', 'email' => 'mentor.b@example.org' ) ), 'hash-b' )['post_id'];
$c_id = WPCPM_Mentor_Records::fill( mentor_fields( $mentor_c, 0, 'active', array( 'name' => 'Mentor C', 'email' => 'mentor.c@example.org' ) ), 'hash-c' )['post_id'];
$d_id = WPCPM_Mentor_Records::fill( mentor_fields( $mentor_d, 9, 'active', array( 'name' => 'Mentor D', 'email' => 'mentor.d@example.org' ) ), 'hash-d' )['post_id'];
ck( 'a mentor with no account is held with author 0', get_post( $c_id )->post_author, '0' );

$GLOBALS['calls'] = array();
ck( 'the account found later is written as the author, by a changed hash', array( WPCPM_Mentor_Records::fill( mentor_fields( $mentor_c, 10, 'active', array( 'name' => 'Mentor C' ) ), 'hash-c2' )['written'], get_post( $c_id )->post_author ), array( true, '10' ) );
ck( 'and another key moving onto that account is refused while it holds a record', said( WPCPM_Mentor_Records::fill( mentor_fields( $mentor_d, 10 ), 'hash-d2' ) )[0] ?? null, 'wpcpm_mrec_twice' );
ck( 'and the refused key keeps its own account', get_post( $d_id )->post_author, '9' );
WPCPM_Mentor_Records::fill( mentor_fields( $mentor_c, 0, 'active', array( 'name' => 'Mentor C', 'email' => 'mentor.c@example.org' ) ), 'hash-c3' );
ck( 'an author can go back to 0', get_post( $c_id )->post_author, '0' );

$GLOBALS['queries'] = array();
ck( 'find_by_key() finds each key', array( WPCPM_Mentor_Records::find_by_key( $mentor_a ), WPCPM_Mentor_Records::find_by_key( $mentor_b ), WPCPM_Mentor_Records::find_by_key( $mentor_c ) ), array( $a_id, $b_id, $c_id ) );
// Two record IDs can differ by letter case alone, and the database finds either for the other (item 9 of A12a's
// second fix round): only the record whose key is the one asked, byte for byte, is answered.
$case_lower = WPCPM_Mentor_Records::fill( mentor_fields( 'mntMENTORCASEaaaa', 61 ), 'hash-case-lower' );
$case_upper = WPCPM_Mentor_Records::fill( mentor_fields( 'mntMENTORCASEAAAA', 62 ), 'hash-case-upper' );
ck(
	'two keys one letter case apart are two records, each found by its own key alone',
	array(
		is_array( $case_lower ) && is_array( $case_upper ) && $case_lower['post_id'] !== $case_upper['post_id'],
		WPCPM_Mentor_Records::find_by_key( 'mntMENTORCASEaaaa' ) === ( is_array( $case_lower ) ? $case_lower['post_id'] : -1 ),
		WPCPM_Mentor_Records::find_by_key( 'mntMENTORCASEAAAA' ) === ( is_array( $case_upper ) ? $case_upper['post_id'] : -1 ),
		WPCPM_Mentor_Records::find_by_key( 'mntMENTORCASEAAAA', true ) === ( is_array( $case_upper ) ? $case_upper['post_id'] : -1 ),
	),
	array( true, true, true, true )
);
ck( 'a key that differs from every stored one in letter case alone finds none', WPCPM_Mentor_Records::find_by_key( 'mntMENTORCASEAaAa' ), 0 );

// Out of the tables again, so the lists pinned below hold the suite's own records only.
foreach ( array_keys( $GLOBALS['posts'] ) as $case_id ) {
	if ( in_array( $GLOBALS['posts'][ $case_id ]->post_title, array( 'mntMENTORCASEaaaa', 'mntMENTORCASEAAAA' ), true ) ) {
		unset( $GLOBALS['posts'][ $case_id ], $GLOBALS['pmeta'][ $case_id ] );
	}
}

ck( 'find_by_key() answers 0 for a key it does not hold, and for no key', array( WPCPM_Mentor_Records::find_by_key( 'recNONE0000000000' ), WPCPM_Mentor_Records::find_by_key( 'nope' ), WPCPM_Mentor_Records::find_by_key( null ), WPCPM_Mentor_Records::find_by_key( array( $mentor_a ) ) ), array( 0, 0, 0, 0 ) );
ck( 'for_user() answers the account\'s one record, 0 for none', array( WPCPM_Mentor_Records::for_user( 7 ), WPCPM_Mentor_Records::for_user( 8 ), WPCPM_Mentor_Records::for_user( 9 ), WPCPM_Mentor_Records::for_user( 0 ), WPCPM_Mentor_Records::for_user( 42 ), WPCPM_Mentor_Records::for_user( 'x' ) ), array( $a_id, $b_id, $d_id, 0, 0, 0 ) );

$keys_of = static function ( array $rows ) {
	return array_column( $rows, 'key' );
};
ck( 'all( \'active\' )', $keys_of( WPCPM_Mentor_Records::all( 'active' ) ), array( $mentor_a, $orphan_key, $late_key, $mentor_c, $mentor_d ) );
ck( 'all( \'inactive\' )', $keys_of( WPCPM_Mentor_Records::all( 'inactive' ) ), array( $mentor_b ) );
ck( 'all(), in the order the records were made', $keys_of( WPCPM_Mentor_Records::all() ), array( $mentor_a, $orphan_key, $late_key, $mentor_b, $mentor_c, $mentor_d ) );
ck( 'all() of a state that is none is empty', WPCPM_Mentor_Records::all( 'paused' ), array() );
ck(
	'each row: key, post_id, user_id, name, email, state, country, since',
	WPCPM_Mentor_Records::all( 'inactive' ),
	array(
		array(
			'key'     => $mentor_b,
			'post_id' => $b_id,
			'user_id' => 8,
			'name'    => 'Mentor B',
			'email'   => 'mentor.b@example.org',
			'state'   => 'inactive',
			'country' => 'Poland',
			'since'   => '1772359200',
		),
	)
);

// all() reads its posts in one go, however many records there are: the ids-only query primes nothing, so the class
// primes the post and meta caches for the IDs it found, as WPCPM_Enrollments does (a cold cache: a new request).
$reads_of_all = static function () {
	$GLOBALS['post_cache'] = array();
	$GLOBALS['post_reads'] = 0;
	$rows                  = WPCPM_Mentor_Records::all();

	return array( count( $rows ), $GLOBALS['post_reads'] );
};
$few = $reads_of_all();
$more_ids = array();
foreach ( array( 'recMNTE000000000E', 'recMNTF000000000F', 'recMNTG000000000G', 'recMNTH000000000H' ) as $more_key ) {
	$more_ids[] = WPCPM_Mentor_Records::fill( mentor_fields( $more_key, 0, 'active', array( 'name' => 'Mentor E' ) ), 'hash-more' )['post_id'];
}
$many = $reads_of_all();
ck( 'all() reads the posts table once, with six records and with ten: no get_post() per row misses the cache', array( $few, $many ), array( array( 6, 1 ), array( 10, 1 ) ) );
foreach ( $more_ids as $more_id ) {
	unset( $GLOBALS['posts'][ $more_id ], $GLOBALS['pmeta'][ $more_id ] );
}

echo "\n=== remove() ===\n";

$GLOBALS['calls'] = array();
ck( 'remove() answers true', WPCPM_Mentor_Records::remove( $mentor_b ), true );
ck( 'the post moves to wpcpm_removed', get_post( $b_id )->post_status, 'wpcpm_removed' );
ck( 'and nothing is deleted or trashed: no wp_delete_post(), wp_trash_post() or delete_post_meta()', array( wpcpm_test_calls( 'wp_delete_post' ), wpcpm_test_calls( 'wp_trash_post' ), wpcpm_test_calls( 'delete_post_meta' ) ), array( 0, 0, 0 ) );
ck( 'its meta stays', get_post_meta( $b_id, '_wpcpm_mrec_name', true ), 'Mentor B' );
ck( 'no action is fired and no history row is written', wpcpm_test_calls( 'do_action' ), 0 );
ck( 'wpcpm_mrec_unknown for a key nothing holds, and for no key', array( said( WPCPM_Mentor_Records::remove( 'recNONE0000000000' ) ), said( WPCPM_Mentor_Records::remove( 'nope' ) ) ), array( array( 'wpcpm_mrec_unknown', 'The mentor record was not found.' ), array( 'wpcpm_mrec_unknown', 'The mentor record was not found.' ) ) );
ck( 'removing a removed record again answers true and changes nothing', array( WPCPM_Mentor_Records::remove( $mentor_b ), get_post( $b_id )->post_status ), array( true, 'wpcpm_removed' ) );

ck( 'find_by_key() leaves a removed record out', WPCPM_Mentor_Records::find_by_key( $mentor_b ), 0 );
// As WP_Query, a query keeps only the statuses registered when it runs (plan section 11, item 32): with
// wpcpm_removed not registered, a lookup that lists it finds no removed record; registered again, it does.
$held_status = $GLOBALS['post_statuses'][ WPCPM_People_Keys::STATUS_REMOVED ];
unset( $GLOBALS['post_statuses'][ WPCPM_People_Keys::STATUS_REMOVED ] );
$unregistered = WPCPM_Mentor_Records::find_by_key( $mentor_b, true );
$GLOBALS['post_statuses'][ WPCPM_People_Keys::STATUS_REMOVED ] = $held_status;
ck( 'a status not registered is dropped from a query\'s list, as WP_Query drops it: found only while wpcpm_removed is registered', array( $unregistered, WPCPM_Mentor_Records::find_by_key( $mentor_b, true ) ), array( 0, $b_id ) );
ck( 'find_by_key( $key, true ) finds it', WPCPM_Mentor_Records::find_by_key( $mentor_b, true ), $b_id );
ck( 'for_user() leaves it out', WPCPM_Mentor_Records::for_user( 8 ), 0 );
ck( 'all() and all( \'inactive\' ) leave it out', array( $keys_of( WPCPM_Mentor_Records::all() ), WPCPM_Mentor_Records::all( 'inactive' ) ), array( array( $mentor_a, $orphan_key, $late_key, $mentor_c, $mentor_d ), array() ) );
ck( 'get() still reads it, removed true', array( WPCPM_Mentor_Records::get( $b_id )['removed'] ?? null, WPCPM_Mentor_Records::get( $b_id )['key'] ?? null ), array( true, $mentor_b ) );

$GLOBALS['calls'] = array();
ck( 'a fill of a removed record\'s key writes nothing and brings nothing back', array( WPCPM_Mentor_Records::fill( mentor_fields( $mentor_b, 8, 'active' ), 'hash-b2' ), get_post( $b_id )->post_status, wpcpm_test_calls( 'update_post_meta' ), wpcpm_test_calls( 'wp_insert_post' ) ), array( array( 'post_id' => $b_id, 'written' => false ), 'wpcpm_removed', 0, 0 ) );
ck( 'an account whose record was removed may hold a new one under another key', is_array( WPCPM_Mentor_Records::fill( mentor_fields( 'mntSITE00000000B2', 8 ), 'hash-b3' ) ), true );

$statuses_named = array_map(
	static function ( $query ) {
		return isset( $query['post_status'] ) ? $query['post_status'] : '(none)';
	},
	$GLOBALS['queries']
);
ck( 'every query names its statuses, never any: private, or private and wpcpm_removed', array_values( array_unique( array_map( 'json_encode', $statuses_named ) ) ), array( '["private"]', '["private","wpcpm_removed"]' ) );
ck( 'and each query is of this type only', array_values( array_unique( array_column( $GLOBALS['queries'], 'post_type' ) ) ), array( 'wpcpm_mentor_rec' ) );

echo "\n=== Names in every script come back byte for byte ===\n";

$names = array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子', 'A "quoted" C:\\path\\ and it\'s' );
foreach ( $names as $i => $name ) {
	$key    = sprintf( 'mntNAME0000000%03d', $i );
	$filled = WPCPM_Mentor_Records::fill( mentor_fields( $key, 0, 'active', array( 'name' => $name, 'answers' => array( MENTOR_ANYTHING_ELSE => $name ) ) ), 'hash-n' . $i );
	$back   = WPCPM_Mentor_Records::get( is_array( $filled ) ? $filled['post_id'] : 0 );
	$row    = array_values( array_filter( WPCPM_Mentor_Records::all(), static function ( $r ) use ( $key ) { return $r['key'] === $key; } ) );
	ck( 'byte for byte: ' . bin2hex( substr( $name, 0, 6 ) ), array( bin2hex( (string) ( $back['name'] ?? '' ) ), bin2hex( (string) ( $back['answers'][ MENTOR_ANYTHING_ELSE ] ?? '' ) ), bin2hex( (string) ( $row[0]['name'] ?? '' ) ) ), array( bin2hex( $name ), bin2hex( $name ), bin2hex( $name ) ) );
}

echo "\n=== A country the fill keeps as its record ID ===\n";

// Section 11, item 122: the fill gives a record ID where one linked country has no name in its map.
$id_country = WPCPM_Mentor_Records::fill( mentor_fields( 'mntCTRY00000000K1', 0, 'active', array( 'name' => 'Mentor K', 'country' => 'recCTRY00000000XX' ) ), 'hash-country-id' );
$id_back    = WPCPM_Mentor_Records::get( is_array( $id_country ) ? $id_country['post_id'] : 0 );
$id_row     = array_values( array_filter( WPCPM_Mentor_Records::all(), static function ( $r ) { return 'mntCTRY00000000K1' === $r['key']; } ) );
ck( 'a country kept as a record ID is stored and read back unchanged, by get() and all()', array( is_array( $id_country ) ? $id_country['written'] : said( $id_country ), get_post_meta( is_array( $id_country ) ? $id_country['post_id'] : 0, '_wpcpm_mrec_country', true ), $id_back['country'] ?? null, $id_row[0]['country'] ?? null ), array( true, 'recCTRY00000000XX', 'recCTRY00000000XX', 'recCTRY00000000XX' ) );

echo "\n=== Nothing leaves the site ===\n";

ck( 'no email was sent', $GLOBALS['mails'], array() );
ck( 'the Airtable client that fails every request was never asked', WPCPM_Airtable::$asked, array() );
ck( 'no HTTP request was made', $GLOBALS['remote'], array() );
ck( 'no option was written', wpcpm_test_calls( 'update_option' ), 0 );

$src  = (string) file_get_contents( $class_file );
$code = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $src );
ck(
	'the class names no mail, no Airtable, no HTTP, no option, no status registration, no trash, and never any',
	array(
		'wp_mail'              => false !== strpos( $code, 'wp_mail' ),
		'WPCPM_Airtable'       => false !== strpos( $code, 'WPCPM_Airtable' ),
		'wp_remote_'           => false !== strpos( $code, 'wp_remote_' ),
		'option'               => 1 === preg_match( '/\b(update|add|delete)_option\s*\(/', $code ),
		'register_post_status' => false !== strpos( $code, 'register_post_status' ),
		'wp_trash_post'        => false !== strpos( $code, 'wp_trash_post' ),
		'any'                  => false !== strpos( $code, "'any'" ),
	),
	array(
		'wp_mail'              => false,
		'WPCPM_Airtable'       => false,
		'wp_remote_'           => false,
		'option'               => false,
		'register_post_status' => false,
		'wp_trash_post'        => false,
		'any'                  => false,
	)
);

/**
 * The code of one method of the class, comments left out, read off the file's tokens: from its name to the brace that
 * closes its body. '' when the class has no such method.
 */
function wpcpm_test_method_code( $src, $name ) {
	$tokens = token_get_all( $src );
	$count  = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		if ( ! is_array( $tokens[ $i ] ) || T_FUNCTION !== $tokens[ $i ][0] ) {
			continue;
		}

		$j = $i + 1;
		while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			++$j;
		}

		if ( ! is_array( $tokens[ $j ] ) || T_STRING !== $tokens[ $j ][0] || $name !== $tokens[ $j ][1] ) {
			continue;
		}

		$code  = '';
		$depth = 0;
		$open  = false;

		for ( $k = $j; $k < $count; $k++ ) {
			$text = is_array( $tokens[ $k ] ) ? $tokens[ $k ][1] : $tokens[ $k ];

			if ( is_array( $tokens[ $k ] ) && in_array( $tokens[ $k ][0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
				$code .= "\n" === substr( $tokens[ $k ][1], -1 ) ? "\n" : '';
				continue;
			}

			$code .= $text;

			if ( '{' === $text || ( is_array( $tokens[ $k ] ) && in_array( $tokens[ $k ][0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
				++$depth;
				$open = true;
			} elseif ( '}' === $text ) {
				--$depth;

				if ( $open && 0 === $depth ) {
					return $code;
				}
			}
		}
	}

	return '';
}

// The fill's writer and remove() stay as release 1 built them: no lock (the fill's caller holds the mentor's), no
// history row (the fill's caller writes it), no action (a fill is not a change made on the site).
$fill_code   = wpcpm_test_method_code( $src, 'fill' );
$remove_code = wpcpm_test_method_code( $src, 'remove' );
ck( 'fill() and remove() are found in the file, each with its body', array( 0 === strpos( $fill_code, 'fill(' ) && false !== strpos( $fill_code, 'wp_insert_post' ), 0 === strpos( $remove_code, 'remove(' ) && false !== strpos( $remove_code, 'wp_update_post' ) ), array( true, true ) );
foreach ( array( 'fill()' => $fill_code, 'remove()' => $remove_code ) as $method => $body ) {
	ck(
		$method . ' names no lock, no audit and no action',
		array(
			'WPCPM_Lock'              => false !== strpos( $body, 'WPCPM_Lock' ),
			'WPCPM_Institution_Audit' => false !== strpos( $body, 'WPCPM_Institution_Audit' ),
			'do_action'               => false !== strpos( $body, 'do_action' ),
		),
		array(
			'WPCPM_Lock'              => false,
			'WPCPM_Institution_Audit' => false,
			'do_action'               => false,
		)
	);
}
ck( 'wp_delete_post() is called in one place only, delete_all()', substr_count( $code, 'wp_delete_post(' ), 1 );
ck( 'the class is final', 1 === preg_match( '/\bfinal\s+class\s+WPCPM_Mentor_Records\b/', $src ), true );

echo "\n=== delete_all() ===\n";

$keep = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not a mentor record' ) );
update_post_meta( $keep, '_other', 'kept' );
$ours = array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_mentor_rec' === $p->post_type; } ) );
ck( 'the suite holds records at both statuses before', array_values( array_unique( array_map( static function ( $id ) { return $GLOBALS['posts'][ $id ]->post_status; }, $ours ) ) ), array( 'private', 'wpcpm_removed' ) );
$GLOBALS['queries'] = array();
$GLOBALS['calls']   = array();
ck( 'every record goes, the removed one too, and the count is said', WPCPM_Mentor_Records::delete_all(), count( $ours ) );
ck( 'none is left, and none of their meta', array( count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_mentor_rec' === $p->post_type; } ) ), count( array_intersect( $ours, array_keys( $GLOBALS['pmeta'] ) ) ) ), array( 0, 0 ) );
ck( 'deleted for good, by wp_delete_post( $id, true ), not trashed', array( wpcpm_test_calls( 'wp_delete_post' ), count( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_delete_post' === $c[0] && true === $c[1][1]; } ) ), wpcpm_test_calls( 'wp_trash_post' ) ), array( count( $ours ), count( $ours ), 0 ) );
ck( 'found at both statuses by name', array_column( $GLOBALS['queries'], 'post_status' ), array( array( 'private', 'wpcpm_removed' ) ) );
ck( 'a post of another type stays, with its meta', array( null !== get_post( $keep ), get_post_meta( $keep, '_other', true ) ), array( true, 'kept' ) );
ck( 'a second delete_all() finds nothing', WPCPM_Mentor_Records::delete_all(), 0 );

echo "\n=== The writers: the mentor's lock ===\n";

/** The mentor record posts the suite holds now. */
function wpcpm_test_mrec_posts() {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_mentor_rec' === $p->post_type; } ) );
}

/** The history rows about a mentor key, oldest first: message and data. */
function wpcpm_test_mrec_rows( $key ) {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'wpcpm_audit_entry' === $post->post_type && ( $GLOBALS['pmeta'][ $id ]['_wpcpm_log_mentor_rec'] ?? null ) === $key ) {
			$rows[] = array(
				'kind'    => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_kind'] ?? null,
				'subject' => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_subject'] ?? null,
				'actor'   => (int) $post->post_author,
				'ground'  => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_ground'] ?? null,
				'message' => $post->post_content,
				'data'    => $GLOBALS['pmeta'][ $id ]['_wpcpm_log_data'] ?? null,
			);
		}
	}
	return $rows;
}

/** The last of a list, null for none. */
function wpcpm_test_last( array $list ) {
	return array() === $list ? null : $list[ count( $list ) - 1 ];
}

/** Every audit row the suite holds. */
function wpcpm_test_audit_count() {
	return count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type; } ) );
}

/** The writes the class made to a mentor record since the calls were cleared: its posts and its meta. */
function wpcpm_test_mrec_writes() {
	return count(
		array_filter(
			$GLOBALS['calls'],
			static function ( $c ) {
				if ( in_array( $c[0], array( 'update_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) ) {
					return 0 === strpos( (string) $c[1][1], '_wpcpm_mrec_' );
				}
				if ( 'wp_insert_post' === $c[0] ) {
					return 'wpcpm_mentor_rec' === ( $c[1]['post_type'] ?? '' );
				}
				return 'wp_update_post' === $c[0];
			}
		)
	);
}

/** The mentor locks held now. */
function wpcpm_test_mrec_locks() {
	return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, 'wpcpm_mrec_' ); } ) );
}

/** Start a check afresh: no calls, no actions, no events. */
function wpcpm_test_fresh() {
	$GLOBALS['calls']   = array();
	$GLOBALS['actions'] = array();
	$GLOBALS['events']  = array();
}

ck( 'LOCK_PREFIX is wpcpm_mrec_, the name the fill locks by', WPCPM_Mentor_Records::LOCK_PREFIX, 'wpcpm_mrec_' );

$w_key  = 'mntSITE00000000A1';
$w_lock = 'wpcpm_mrec_' . $w_key;
$seen   = array();
$GLOBALS['wpdb']->statements = array();
$answer = WPCPM_Mentor_Records::with_lock(
	$w_key,
	static function () use ( &$seen, $w_lock ) {
		$seen = array( $GLOBALS['opts'][ $w_lock ] ?? null, $GLOBALS['wpdb']->autoload[ $w_lock ] ?? null );
		return 'the work';
	}
);
ck( 'with_lock() answers what the work returns, and lets the lock go', array( $answer, array_key_exists( $w_lock, $GLOBALS['opts'] ) ), array( 'the work', false ) );
ck( 'the row is taken with autoload off and a time 30 seconds on', array( $seen[1], abs( (int) $seen[0] - ( time() + 30 ) ) <= 1, 1 === preg_match( "/^INSERT IGNORE INTO wp_options .* VALUES \\('" . $w_lock . "', '\\d+', 'off'\\)$/", (string) ( $GLOBALS['wpdb']->statements[0] ?? '' ) ) ), array( 'off', true, true ) );

$GLOBALS['opts'][ $w_lock ] = (string) ( time() + 600 );
$ran                        = false;
$held                       = WPCPM_Mentor_Records::with_lock(
	$w_key,
	static function () use ( &$ran ) {
		$ran = true;
		return 'ran';
	}
);
ck( 'held by another: wpcpm_mrec_locked with its sentence, and the work never runs', array( said( $held ), $ran ), array( array( 'wpcpm_mrec_locked', 'Somebody else is changing this mentor\'s record. Try again in a minute.' ), false ) );
unset( $GLOBALS['opts'][ $w_lock ] );

$thrown = null;
try {
	WPCPM_Mentor_Records::with_lock(
		$w_key,
		static function () {
			throw new RuntimeException( 'thrown in the work' );
		}
	);
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}
ck( 'a work that throws lets the lock go, and the exception reaches the caller', array( $thrown, wpcpm_test_mrec_locks() ), array( 'thrown in the work', array() ) );
$GLOBALS['wpdb']->statements = array();
ck( 'a key that is no mentor key: wpcpm_mrec_key, before any lock', array( said( WPCPM_Mentor_Records::with_lock( ' ' . $w_key, static function () { return 'x'; } ) ), $GLOBALS['wpdb']->statements ), array( array( 'wpcpm_mrec_key', 'That is not a mentor key.' ), array() ) );

echo "\n=== insert() ===\n";

wpcpm_test_fresh();
$GLOBALS['users'][41] = (object) array( 'ID' => 41 );
$w_id = WPCPM_Mentor_Records::insert(
	array(
		'key'     => $w_key,
		'user_id' => 41,
		'state'   => 'active',
		'name'    => 'Źdźbło Łąkowe',
		'email'   => ' Ada@Example.ORG ',
		'hours'   => '3',
		'country' => 'Poland',
	),
	7,
	'manager',
	'activation'
);
$w_post = is_int( $w_id ) ? get_post( $w_id ) : null;
ck( 'answers an integer: a private post, author 41, the key its title', $w_post ? array( $w_post->post_type, $w_post->post_status, $w_post->post_author, $w_post->post_title ) : said( $w_id ), array( 'wpcpm_mentor_rec', 'private', '41', $w_key ) );
ck(
	'the meta holds every field given, the address trimmed and lowercased, and no source row',
	array( get_post_meta( $w_id, '_wpcpm_mrec_key', true ), get_post_meta( $w_id, '_wpcpm_mrec_state', true ), get_post_meta( $w_id, '_wpcpm_mrec_name', true ), get_post_meta( $w_id, '_wpcpm_mrec_email', true ), get_post_meta( $w_id, '_wpcpm_mrec_hours', true ), get_post_meta( $w_id, '_wpcpm_mrec_country', true ), array_key_exists( '_wpcpm_mrec_source', $GLOBALS['pmeta'][ $w_id ] ?? array() ) ),
	array( $w_key, 'active', 'Źdźbło Łąkowe', 'ada@example.org', '3', 'Poland', false )
);
$w_meta_order = array_keys( $GLOBALS['pmeta'][ $w_id ] ?? array() );
ck( 'the key is written last of the record', end( $w_meta_order ), '_wpcpm_mrec_key' );
ck( 'the readers answer it', array( WPCPM_Mentor_Records::find_by_key( $w_key ), WPCPM_Mentor_Records::for_user( 41 ) ), array( $w_id, $w_id ) );
$w_rows = wpcpm_test_mrec_rows( $w_key );
ck( 'one mentor_rec_changed row keyed by the key, its subject the key, actor 7 on the manager ground', $w_rows, array( array( 'kind' => 'mentor_rec_changed', 'subject' => $w_key, 'actor' => 7, 'ground' => 'manager', 'message' => 'The mentor\'s record was made on the site.', 'data' => array( 'made' => 'activation' ) ) ) );
ck( 'a row stored in the older, shorter words says what was made too; every other row keeps its own words', array_map( array( 'WPCPM_Mentor_Records', 'history_sentence' ), array(
	array( 'kind' => 'mentor_rec_changed', 'message' => 'Made on the site.', 'data' => array( 'made' => 'activation' ) ),
	array( 'kind' => 'mentor_rec_changed', 'message' => 'Country changed.', 'data' => array( 'changes' => array() ) ),
	array( 'kind' => 'mentor_rec_changed' ),
) ), array( 'The mentor\'s record was made on the site.', 'Country changed.', '' ) );
ck( 'one action, with made, for actor 7', array_map( static function ( $a ) { return array_merge( array( $a['hook'] ), $a['args'] ); }, $GLOBALS['actions'] ), array( array( 'wpcpm_mentor_rec_changed', $w_key, array( 'made' => array( 'from' => false, 'to' => true ) ), 7 ) ) );
ck( 'the action is fired after the lock row is gone, the history row written while it was held', array( $GLOBALS['actions'][0]['locks'] ?? null, $GLOBALS['events'] ), array( array(), array( 'lock insert', 'lock insert', 'history row', 'lock delete', 'lock delete', 'action wpcpm_mentor_rec_changed' ) ) );

foreach ( array( 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子', 'Mentor \\ with a backslash' ) as $i => $name ) {
	$n_key = sprintf( 'mntWRITE000000%03d', $i );
	$n_id  = WPCPM_Mentor_Records::insert( array( 'key' => $n_key, 'state' => 'active', 'name' => $name ), 7, 'manager' );
	$n_row = array_values( array_filter( WPCPM_Mentor_Records::all(), static function ( $r ) use ( $n_key ) { return $r['key'] === $n_key; } ) );
	ck( 'byte for byte through get() and all(): ' . bin2hex( substr( $name, 0, 6 ) ), array( bin2hex( (string) ( WPCPM_Mentor_Records::get( $n_id )['name'] ?? '' ) ), bin2hex( (string) ( $n_row[0]['name'] ?? '' ) ) ), array( bin2hex( $name ), bin2hex( $name ) ) );
}

$removed_key = 'mntSITE00000000R1';
WPCPM_Mentor_Records::insert( array( 'key' => $removed_key, 'state' => 'active', 'user_id' => 51 ), 7, 'manager' );
WPCPM_Mentor_Records::remove( $removed_key );

$refusals = array(
	'a malformed key'                => array( array( 'key' => 'mntSHORT', 'state' => 'active' ), 7, 'manager', 'wpcpm_mrec_key' ),
	'state paused'                   => array( array( 'key' => 'mntSITE00000000A2', 'state' => 'paused' ), 7, 'manager', 'wpcpm_mrec_state' ),
	'field colour'                   => array( array( 'key' => 'mntSITE00000000A2', 'state' => 'active', 'colour' => 'blue' ), 7, 'manager', 'wpcpm_mrec_field' ),
	'a key held by a live record'    => array( array( 'key' => $w_key, 'state' => 'active' ), 7, 'manager', 'wpcpm_mrec_exists' ),
	'a key held by a removed record' => array( array( 'key' => $removed_key, 'state' => 'active' ), 7, 'manager', 'wpcpm_mrec_exists' ),
	'user 41 again, under a second key' => array( array( 'key' => 'mntSITE00000000A2', 'state' => 'active', 'user_id' => 41 ), 7, 'manager', 'wpcpm_mrec_twice' ),
	'actor -1'                       => array( array( 'key' => 'mntSITE00000000A2', 'state' => 'active' ), -1, 'manager', 'wpcpm_move_ground' ),
	'ground nobody'                  => array( array( 'key' => 'mntSITE00000000A2', 'state' => 'active' ), 7, 'nobody', 'wpcpm_audit_ground' ),
);
foreach ( $refusals as $why => $case ) {
	wpcpm_test_fresh();
	$posts_before = wpcpm_test_mrec_posts();
	$rows_before  = wpcpm_test_audit_count();
	$refused      = WPCPM_Mentor_Records::insert( $case[0], $case[1], $case[2] );
	ck( 'insert() refuses ' . $why . ': ' . $case[3] . ', writing nothing (no post, no meta, no row, no action)', array( said( $refused )[0] ?? $refused, wpcpm_test_mrec_posts() === $posts_before, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ) ), array( $case[3], true, 0, 0, 0 ) );
}
ck(
	'the sentences of the new refusals',
	array( said( WPCPM_Mentor_Records::insert( array( 'key' => $w_key, 'state' => 'active' ), 7, 'manager' ) ), said( WPCPM_Mentor_Records::insert( array( 'key' => 'mntSITE00000000A2', 'state' => 'active', 'user_id' => 41 ), 7, 'manager' ) ), said( WPCPM_Mentor_Records::insert( array( 'key' => 'mntSITE00000000A2', 'state' => 'active' ), -1, 'manager' ) ) ),
	array( array( 'wpcpm_mrec_exists', 'This mentor key is already in use.' ), array( 'wpcpm_mrec_twice', 'This account already has a mentor record.' ), array( 'wpcpm_move_ground', 'That change is not yours to make.' ) )
);
$half_key = 'mntHALF0000000001';
$half_id  = wp_insert_post( array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => 'private', 'post_title' => $half_key, 'post_author' => 0 ) );
ck( 'a half-written post of that title: wpcpm_mrec_exists, the post left to the fill', array( said( WPCPM_Mentor_Records::insert( array( 'key' => $half_key, 'state' => 'active' ), 7, 'manager' ) )[0] ?? null, $GLOBALS['pmeta'][ $half_id ] ?? array() ), array( 'wpcpm_mrec_exists', array() ) );
ck( 'user 51, whose record was removed, takes a new record', is_int( WPCPM_Mentor_Records::insert( array( 'key' => 'mntSITE00000000R2', 'state' => 'inactive', 'user_id' => 51 ), 7, 'manager' ) ), true );
ck( 'a source given is not written', array_key_exists( '_wpcpm_mrec_source', $GLOBALS['pmeta'][ WPCPM_Mentor_Records::insert( array( 'key' => 'mntSOURCE00000001', 'state' => 'active', 'source' => array( 'hash' => 'forged' ) ), 7, 'manager' ) ] ?? array() ), false );

$made = array();
foreach ( array( 'activation' => 'mntMADE0000000001', '' => 'mntMADE0000000002', 'Bad Source' => 'mntMADE0000000003' ) as $source => $m_key ) {
	WPCPM_Mentor_Records::insert( array( 'key' => $m_key, 'state' => 'active' ), 0, 'system', $source );
	$made[] = wpcpm_test_mrec_rows( $m_key )[0]['data'] ?? null;
}
ck( 'made is the source given, of lowercase letters and underscores, else system', $made, array( array( 'made' => 'activation' ), array( 'made' => 'system' ), array( 'made' => 'system' ) ) );

echo "\n=== patch() ===\n";

wpcpm_test_fresh();
$patched = WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 5, 'country' => 'Polska' ), 7, 'manager' );
ck( 'answers the fields changed, in FIELDS order', $patched, array( 'country' => array( 'from' => 'Poland', 'to' => 'Polska' ), 'hours' => array( 'from' => '3', 'to' => 5 ) ) );
ck( 'and writes them', array( get_post_meta( $w_id, '_wpcpm_mrec_country', true ), get_post_meta( $w_id, '_wpcpm_mrec_hours', true ) ), array( 'Polska', '5' ) );
$p_rows = wpcpm_test_mrec_rows( $w_key );
ck( 'one row: the hours from and to, the country only changed', array( count( $p_rows ), end( $p_rows )['message'], end( $p_rows )['data'] ), array( 2, 'Country changed. Available hours per week changed.', array( 'country' => array( 'changed' => true ), 'hours' => array( 'from' => '3', 'to' => 5 ) ) ) );
ck( 'one action with those changes, after the lock', array_map( static function ( $a ) { return array( $a['hook'], $a['args'], $a['locks'] ); }, $GLOBALS['actions'] ), array( array( 'wpcpm_mentor_rec_changed', array( $w_key, $patched, 7 ), array() ) ) );
wpcpm_test_fresh();
ck( 'a second identical patch answers array(), with no write, no row and no action', array( WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 5, 'country' => 'Polska' ), 7, 'manager' ), wpcpm_test_mrec_writes(), count( wpcpm_test_mrec_rows( $w_key ) ), count( $GLOBALS['actions'] ) ), array( array(), 0, 2, 0 ) );

wpcpm_test_fresh();
WPCPM_Mentor_Records::patch( $w_id, array( 'name' => 'Pădure Înaltă' ), 7, 'manager' );
$name_row = wpcpm_test_last( wpcpm_test_mrec_rows( $w_key ) );
ck( 'a patch of the name keeps only changed, and says "Name changed."', array( $name_row['data'], $name_row['message'] ), array( array( 'name' => array( 'changed' => true ) ), 'Name changed.' ) );

foreach ( array( 'key' => 'mntSITE00000000Z9', 'state' => 'inactive', 'airtable' => 'recMNTZ000000000Z', 'source' => 'x', 'user_id' => 99, 'colour' => 'blue' ) as $field => $value ) {
	wpcpm_test_fresh();
	ck( 'patch() refuses ' . $field . ' with wpcpm_mrec_field, writing nothing', array( said( WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 9, $field => $value ), 7, 'manager' ) )[0] ?? null, wpcpm_test_mrec_writes(), get_post_meta( $w_id, '_wpcpm_mrec_hours', true ), count( $GLOBALS['actions'] ) ), array( 'wpcpm_mrec_field', 0, '5', 0 ) );
}
$removed_id = WPCPM_Mentor_Records::find_by_key( $removed_key, true );
ck( 'an unknown post and a removed record: wpcpm_mrec_unknown', array( said( WPCPM_Mentor_Records::patch( 99999, array( 'hours' => 1 ), 7, 'manager' ) ), said( WPCPM_Mentor_Records::patch( $removed_id, array( 'hours' => 1 ), 7, 'manager' ) )[0] ?? null ), array( array( 'wpcpm_mrec_unknown', 'The mentor record was not found.' ), 'wpcpm_mrec_unknown' ) );

echo "\n=== The hours a mentor gave (1.123.164) ===\n";

$gv_key   = 'mntGIVEN000000001';
$gv_id    = WPCPM_Mentor_Records::insert( array( 'key' => $gv_key, 'state' => 'active', 'name' => 'Example Giver', 'email' => 'giver@example.org' ), 0, 'system' );
$gv_first = array( '2026-11' => array( 'hours' => 3.5, 'areas' => array( 'Polyglots' ), 'at' => 1796083200 ) );
wpcpm_test_fresh();
$gv_done = WPCPM_Mentor_Records::patch( $gv_id, array( 'given' => $gv_first ), 7, 'mentor', array( 'given' => '' ) );
$gv_row  = wpcpm_test_last( wpcpm_test_mrec_rows( $gv_key ) );
ck( 'a month is kept with the record, on the mentor\'s own ground', array( is_array( $gv_done ) ? array_keys( $gv_done ) : said( $gv_done ), get_post_meta( $gv_id, '_wpcpm_mrec_given', true )['2026-11']['areas'] ?? null, $gv_row['ground'], $gv_row['actor'] ), array( array( 'given' ), array( 'Polyglots' ), 'mentor', 7 ) );
ck( 'its history row says that the hours given changed, and never how many', array( $gv_row['message'], $gv_row['data'] ), array( 'Hours given changed.', array( 'given' => array( 'changed' => true ) ) ) );
wpcpm_test_fresh();
$gv_late = WPCPM_Mentor_Records::patch( $gv_id, array( 'given' => array() ), 7, 'mentor', array( 'given' => '' ) );
ck( 'a save made on what the record no longer holds writes nothing', array( said( $gv_late )[0] ?? null, wpcpm_test_mrec_writes(), get_post_meta( $gv_id, '_wpcpm_mrec_given', true )['2026-11']['areas'] ?? null ), array( 'wpcpm_mrec_changed', 0, array( 'Polyglots' ) ) );

echo "\n=== How many students a mentor can take (1.123.183) ===\n";

$pl_row = static function () use ( $gv_key ) {
	$row = wpcpm_test_last( wpcpm_test_mrec_rows( $gv_key ) );
	return array( $row['message'], $row['data'], $row['ground'] );
};
$pl_set = static function ( $to, $was, $ground = 'mentor' ) use ( $gv_id, $pl_row ) {
	wpcpm_test_fresh();
	$done = WPCPM_Mentor_Records::patch( $gv_id, array( 'places' => $to ), 7, $ground, array( 'places' => $was ) );
	return array_merge( array( is_array( $done ) ? array_keys( $done ) : said( $done ), get_post_meta( $gv_id, '_wpcpm_mrec_places', true ) ), $pl_row() );
};
ck( 'a record with no answer holds an empty one', WPCPM_Mentor_Records::get( $gv_id )['places'], '' );
ck( 'a number is kept, on the mentor\'s own ground, and the history says the value before and after', $pl_set( 5, '' ), array( array( 'places' ), '5', 'Number of students the mentor can take changed from not said to 5.', array( 'places' => array( 'from' => '', 'to' => 5 ) ), 'mentor' ) );
ck( 'an Administrator changes it on theirs', $pl_set( 3, '5', 'manager' ), array( array( 'places' ), '3', 'Number of students the mentor can take changed from 5 to 3.', array( 'places' => array( 'from' => '5', 'to' => 3 ) ), 'manager' ) );
ck( '0 is an answer of its own, not an empty one', $pl_set( 0, '3' ), array( array( 'places' ), '0', 'Number of students the mentor can take changed from 3 to 0.', array( 'places' => array( 'from' => '3', 'to' => 0 ) ), 'mentor' ) );
ck( 'and it can be emptied again', $pl_set( '', '0' ), array( array( 'places' ), '', 'Number of students the mentor can take changed from 0 to not said.', array( 'places' => array( 'from' => '0', 'to' => '' ) ), 'mentor' ) );
wpcpm_test_fresh();
$pl_late = WPCPM_Mentor_Records::patch( $gv_id, array( 'places' => 4 ), 7, 'mentor', array( 'places' => '9' ) );
ck( 'a number saved over one the record no longer holds writes nothing', array( said( $pl_late )[0] ?? null, wpcpm_test_mrec_writes(), get_post_meta( $gv_id, '_wpcpm_mrec_places', true ) ), array( 'wpcpm_mrec_changed', 0, '' ) );
WPCPM_Mentor_Records::patch( $gv_id, array( 'places' => 0 ), 7, 'mentor' );

echo "\n=== set_state() ===\n";

wpcpm_test_fresh();
$moved = WPCPM_Mentor_Records::set_state( $w_key, 'inactive', array( 'actor' => 7, 'ground' => 'manager', 'note' => '  Away until March  ' ) );
$s_row = wpcpm_test_last( wpcpm_test_mrec_rows( $w_key ) );
ck( 'answers true, and the state is inactive', array( $moved, get_post_meta( $w_id, '_wpcpm_mrec_state', true ) ), array( true, 'inactive' ) );
ck( 'one row: "Moved from Active to Inactive.", the state from and to, the note trimmed', array( $s_row['message'], $s_row['data'] ), array( 'Moved from Active to Inactive.', array( 'state' => array( 'from' => 'active', 'to' => 'inactive' ), 'note' => 'Away until March' ) ) );
ck( 'one action with the state', array_map( static function ( $a ) { return $a['args']; }, $GLOBALS['actions'] ), array( array( $w_key, array( 'state' => array( 'from' => 'active', 'to' => 'inactive' ) ), 7 ) ) );
wpcpm_test_fresh();
$rows_before = count( wpcpm_test_mrec_rows( $w_key ) );
ck( 'to the state held: true, with no write, no row and no action', array( WPCPM_Mentor_Records::set_state( $w_key, 'inactive', array( 'actor' => 7, 'ground' => 'manager' ) ), wpcpm_test_mrec_writes(), count( wpcpm_test_mrec_rows( $w_key ) ) - $rows_before, count( $GLOBALS['actions'] ) ), array( true, 0, 0, 0 ) );
WPCPM_Mentor_Records::set_state( $w_key, 'active', array( 'actor' => 7, 'ground' => 'manager', 'note' => '   ' ) );
$blank_note = wpcpm_test_last( wpcpm_test_mrec_rows( $w_key ) );
WPCPM_Mentor_Records::set_state( $w_key, 'inactive', array( 'actor' => 7, 'ground' => 'manager' ) );
ck( 'a note of spaces alone is no note: the row\'s data holds the state alone', $blank_note['data'], array( 'state' => array( 'from' => 'inactive', 'to' => 'active' ) ) );
ck( 'a state other than the two: wpcpm_mrec_state; an unknown or removed key: wpcpm_mrec_unknown', array( said( WPCPM_Mentor_Records::set_state( $w_key, 'paused' ) )[0] ?? null, said( WPCPM_Mentor_Records::set_state( 'mntNONE0000000001', 'active' ) )[0] ?? null, said( WPCPM_Mentor_Records::set_state( $removed_key, 'inactive' ) )[0] ?? null ), array( 'wpcpm_mrec_state', 'wpcpm_mrec_unknown', 'wpcpm_mrec_unknown' ) );
ck( 'set_state() checks the actor and the ground', array( said( WPCPM_Mentor_Records::set_state( $w_key, 'active', array( 'actor' => 'x' ) ) )[0] ?? null, said( WPCPM_Mentor_Records::set_state( $w_key, 'active', array( 'ground' => 'nobody' ) ) )[0] ?? null, get_post_meta( $w_id, '_wpcpm_mrec_state', true ) ), array( 'wpcpm_move_ground', 'wpcpm_audit_ground', 'inactive' ) );

// A record whose erasure has begun, or that is erased, takes no new state: the privacy tools' own answers are asked.
if ( ! class_exists( 'WPCPM_People_Privacy', false ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
}

$held_state = get_post_meta( $w_id, '_wpcpm_mrec_state', true );
$was_name   = get_post_meta( $w_id, '_wpcpm_mrec_name', true );
$was_email  = get_post_meta( $w_id, '_wpcpm_mrec_email', true );
$the_other  = 'inactive' === $held_state ? 'active' : 'inactive';
$GLOBALS['pmeta'][ $w_id ]['_wpcpm_erasing'] = 'a-hash-of-the-address';
wpcpm_test_fresh();
$rows_before = wpcpm_test_audit_count();
$to_other    = said( WPCPM_Mentor_Records::set_state( $w_key, $the_other, array( 'actor' => 7, 'ground' => 'manager', 'note' => 'Away' ) ) );
$to_held     = said( WPCPM_Mentor_Records::set_state( $w_key, $held_state, array( 'actor' => 7, 'ground' => 'manager' ) ) );
ck( 'a record marked for erasure: wpcpm_mrec_erased for a new state and for the state held, no write, no row, no action, the lock let go', array( $to_other[0] ?? null, $to_held[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ), get_post_meta( $w_id, '_wpcpm_mrec_state', true ), wpcpm_test_mrec_locks() ), array( 'wpcpm_mrec_erased', 'wpcpm_mrec_erased', 0, 0, 0, $held_state, array() ) );
$was_hours   = get_post_meta( $w_id, '_wpcpm_mrec_hours', true );
$rows_before = wpcpm_test_audit_count();
$patched_marked = said( WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 97 ), 7, 'manager' ) );
ck( 'patch() of a record marked for erasure: wpcpm_mrec_erased, no write, no row, no action, the lock let go', array( $patched_marked[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ), get_post_meta( $w_id, '_wpcpm_mrec_hours', true ), wpcpm_test_mrec_locks() ), array( 'wpcpm_mrec_erased', 0, 0, 0, $was_hours, array() ) );
unset( $GLOBALS['pmeta'][ $w_id ]['_wpcpm_erasing'] );

// The mark is read past this request's copy of the record's meta: a request whose copy holds none, since the eraser
// marked the record after the request read it, is refused all the same.
$GLOBALS['meta_copy'][ $w_id ]['_wpcpm_erasing'] = '';
$GLOBALS['pmeta'][ $w_id ]['_wpcpm_erasing']     = 'a-hash-of-the-address';
wpcpm_test_fresh();
$rows_before = wpcpm_test_audit_count();
$stale_mark  = said( WPCPM_Mentor_Records::set_state( $w_key, $the_other, array( 'actor' => 7, 'ground' => 'manager' ) ) );
ck( 'a request whose copy of the record\'s meta holds no mark is refused a new state once the record is marked: wpcpm_mrec_erased, no write, no row', array( $stale_mark[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, get_post_meta( $w_id, '_wpcpm_mrec_state', true ) ), array( 'wpcpm_mrec_erased', 0, 0, $held_state ) );
$rows_before   = wpcpm_test_audit_count();
$patched_stale = said( WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 96 ), 7, 'manager' ) );
ck( 'patch() with a copy of the record\'s meta that holds no mark, once the record is marked: wpcpm_mrec_erased, no write, no row', array( $patched_stale[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, get_post_meta( $w_id, '_wpcpm_mrec_hours', true ) ), array( 'wpcpm_mrec_erased', 0, 0, $was_hours ) );
unset( $GLOBALS['pmeta'][ $w_id ]['_wpcpm_erasing'], $GLOBALS['meta_copy'] );

// What the store's erase() blanks, as the privacy tools read it.
$blanked_was = array();

foreach ( array( 'name' => 'Erased', 'email' => '', 'profile' => '', 'sponsorship' => array(), 'answers' => array(), 'help_desk' => '' ) as $field => $blank ) {
	$blanked_was[ $field ] = get_post_meta( $w_id, WPCPM_Mentor_Records::FIELDS[ $field ], true );
	update_post_meta( $w_id, WPCPM_Mentor_Records::FIELDS[ $field ], $blank );
}

wpcpm_test_fresh();
$rows_before = wpcpm_test_audit_count();
$to_other    = said( WPCPM_Mentor_Records::set_state( $w_key, $the_other, array( 'actor' => 7, 'ground' => 'manager' ) ) );
ck( 'an erased record: wpcpm_mrec_erased, no write, no row, no action', array( $to_other[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ), get_post_meta( $w_id, '_wpcpm_mrec_state', true ) ), array( 'wpcpm_mrec_erased', 0, 0, 0, $held_state ) );
$rows_before    = wpcpm_test_audit_count();
$patched_erased = said( WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 95 ), 7, 'manager' ) );
ck( 'patch() of an erased record: wpcpm_mrec_erased, no write, no row, no action', array( $patched_erased[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ), get_post_meta( $w_id, '_wpcpm_mrec_hours', true ) ), array( 'wpcpm_mrec_erased', 0, 0, 0, $was_hours ) );
foreach ( $blanked_was as $field => $was ) {
	update_post_meta( $w_id, WPCPM_Mentor_Records::FIELDS[ $field ], $was );
}

wpcpm_test_fresh();
ck( 'the record put back takes a state again', array( WPCPM_Mentor_Records::set_state( $w_key, $the_other, array( 'actor' => 7, 'ground' => 'manager' ) ), get_post_meta( $w_id, '_wpcpm_mrec_state', true ) ), array( true, $the_other ) );
WPCPM_Mentor_Records::set_state( $w_key, $held_state, array( 'actor' => 7, 'ground' => 'manager' ) );

echo "\n=== blank_address() ===\n";

if ( ! class_exists( 'WPCPM_People_Privacy', false ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
}

wpcpm_test_fresh();
$b_email = get_post_meta( $w_id, '_wpcpm_mrec_email', true );
$b_other = array_map(
	static function ( $field ) use ( $w_id ) {
		return get_post_meta( $w_id, WPCPM_Mentor_Records::FIELDS[ $field ], true );
	},
	array( 'name', 'country', 'hours', 'profile', 'state' )
);
$b_rows  = count( wpcpm_test_mrec_rows( $w_key ) );
$blanked = WPCPM_Mentor_Records::blank_address( $w_id, $b_email, 7, 'manager' );
$b_row   = wpcpm_test_last( wpcpm_test_mrec_rows( $w_key ) );
ck( 'blank_address() answers the address taken off, from what it was to nothing', array( '' !== $b_email, $blanked ), array( true, array( 'email' => array( 'from' => $b_email, 'to' => '' ) ) ) );
ck( 'it blanks only the address: the record\'s name, country, hours, profile and state are as they were',
	array( get_post_meta( $w_id, '_wpcpm_mrec_email', true ), array_map( static function ( $field ) use ( $w_id ) { return get_post_meta( $w_id, WPCPM_Mentor_Records::FIELDS[ $field ], true ); }, array( 'name', 'country', 'hours', 'profile', 'state' ) ) ),
	array( '', $b_other ) );
ck( 'one history row, as patch() writes it: "Email address changed.", the field marked changed and the address itself not kept, by the actor and the ground given',
	array( count( wpcpm_test_mrec_rows( $w_key ) ) - $b_rows, $b_row['message'], $b_row['data'], $b_row['actor'], $b_row['ground'] ),
	array( 1, 'Email address changed.', array( 'email' => array( 'changed' => true ) ), 7, 'manager' ) );
ck( 'one action with that change, after the lock', array_map( static function ( $a ) { return array( $a['hook'], $a['args'], $a['locks'] ); }, $GLOBALS['actions'] ), array( array( 'wpcpm_mentor_rec_changed', array( $w_key, $blanked, 7 ), array() ) ) );
ck( 'the lock is taken before the history row is written and let go before the action: lock, row, unlock, action', $GLOBALS['events'], array( 'lock insert', 'history row', 'lock delete', 'action wpcpm_mentor_rec_changed' ) );
wpcpm_test_fresh();
ck( 'a second call, the address being blank: array(), no write, no row, no action, the lock let go', array( WPCPM_Mentor_Records::blank_address( $w_id, $b_email, 7, 'manager' ), wpcpm_test_mrec_writes(), count( wpcpm_test_mrec_rows( $w_key ) ) - $b_rows - 1, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ), array( array(), 0, 0, 0, array() ) );

// A record whose erasure has begun is that erasure's alone: the address stays for its erase, as every other value does.
update_post_meta( $w_id, '_wpcpm_mrec_email', $b_email );
$GLOBALS['pmeta'][ $w_id ]['_wpcpm_erasing'] = 'a-hash-of-the-address';
wpcpm_test_fresh();
$b_rows  = count( wpcpm_test_mrec_rows( $w_key ) );
$marked  = said( WPCPM_Mentor_Records::blank_address( $w_id, $b_email, 0, 'system' ) );
ck( 'blank_address() refuses a record marked for erasure, as every writer but the erase does: wpcpm_mrec_erased, the address and the mark kept, no write, no row, the lock let go',
	array( $marked, get_post_meta( $w_id, '_wpcpm_mrec_email', true ), WPCPM_People_Privacy::erasing( $w_id ), wpcpm_test_mrec_writes(), count( wpcpm_test_mrec_rows( $w_key ) ) - $b_rows, wpcpm_test_mrec_locks() ),
	array( array( 'wpcpm_mrec_erased', 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.' ), $b_email, true, 0, 0, array() ) );
ck( 'and patch() refuses that record too: wpcpm_mrec_erased, nothing written', array( said( WPCPM_Mentor_Records::patch( $w_id, array( 'email' => 'back@example.org' ), 7, 'manager' ) )[0] ?? null, get_post_meta( $w_id, '_wpcpm_mrec_email', true ) ), array( 'wpcpm_mrec_erased', $b_email ) );
unset( $GLOBALS['pmeta'][ $w_id ]['_wpcpm_erasing'] );
update_post_meta( $w_id, '_wpcpm_mrec_email', $b_email );

// An unknown or a removed record: wpcpm_mrec_unknown, as patch() answers, and nothing written.
wpcpm_test_fresh();
$rows_before = wpcpm_test_audit_count();
ck( 'an unknown post and a removed record: wpcpm_mrec_unknown, no write, no row, no action',
	array( said( WPCPM_Mentor_Records::blank_address( 99999, $b_email, 7, 'manager' ) ), said( WPCPM_Mentor_Records::blank_address( $removed_id, $b_email, 7, 'manager' ) )[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ) ),
	array( array( 'wpcpm_mrec_unknown', 'The mentor record was not found.' ), 'wpcpm_mrec_unknown', 0, 0, 0 ) );
ck( 'it checks the actor and the ground', array( said( WPCPM_Mentor_Records::blank_address( $w_id, $b_email, 'x', 'manager' ) )[0] ?? null, said( WPCPM_Mentor_Records::blank_address( $w_id, $b_email, 7, 'nobody' ) )[0] ?? null, get_post_meta( $w_id, '_wpcpm_mrec_email', true ) ), array( 'wpcpm_move_ground', 'wpcpm_audit_ground', $b_email ) );

// Only the address it is given: a record at another address, or given none, is left as it is.
wpcpm_test_fresh();
$rows_before = wpcpm_test_audit_count();
$other_calls = array(
	WPCPM_Mentor_Records::blank_address( $w_id, 'someone.else@example.org', 7, 'manager' ),
	WPCPM_Mentor_Records::blank_address( $w_id, '', 7, 'manager' ),
	WPCPM_Mentor_Records::blank_address( $w_id, null, 7, 'manager' ),
);
ck( 'an address the record does not hold, an empty one and one that is no string: array() each, the record\'s address kept, no write, no row, no action, the lock let go',
	array( $other_calls, get_post_meta( $w_id, '_wpcpm_mrec_email', true ), wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ),
	array( array( array(), array(), array() ), $b_email, 0, 0, 0, array() ) );

// An empty address on a record that holds none is no match: nothing is written.
update_post_meta( $w_id, '_wpcpm_mrec_email', '' );
wpcpm_test_fresh();
$rows_before = wpcpm_test_audit_count();
$none_call   = WPCPM_Mentor_Records::blank_address( $w_id, '', 7, 'manager' );
ck( 'an empty address on a record with no address: array(), no write, no history row, no action, the lock let go',
	array( $none_call, get_post_meta( $w_id, '_wpcpm_mrec_email', true ), wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ),
	array( array(), '', 0, 0, 0, array() ) );

// The address is compared as the eraser cleans one: trimmed and in lower case, on both sides.
update_post_meta( $w_id, '_wpcpm_mrec_email', '  Ada.Cased@Example.org ' );
wpcpm_test_fresh();
$cased = WPCPM_Mentor_Records::blank_address( $w_id, ' ADA.cased@example.org', 7, 'manager' );
ck( 'an address in other letters and with spaces about it is the same address: it is taken off, from what the record held',
	array( $cased, get_post_meta( $w_id, '_wpcpm_mrec_email', true ) ),
	array( array( 'email' => array( 'from' => '  Ada.Cased@Example.org ', 'to' => '' ) ), '' ) );
update_post_meta( $w_id, '_wpcpm_mrec_email', $b_email );

echo "\n=== erase() ===\n";

$e_key    = 'mntERASE000000001';
$e_fields = mentor_fields( $e_key, 0, 'active', array( 'name' => 'Erasable Mentor', 'email' => 'erasable@example.org', 'profile' => 'erasable-profile', 'help_desk' => 'https://example.org/help/erasable', 'application' => 12 ) );
$e_fields['answers'][ MENTOR_ANYTHING_ELSE ] = 'Erasable answer.';
$e_id     = WPCPM_Mentor_Records::insert( $e_fields, 0, 'system' );
$e_before = WPCPM_Mentor_Records::get( $e_id );
wpcpm_test_fresh();
$erased   = wpcpm_test_mrec_erase( $e_id, 7 );
$e_after  = WPCPM_Mentor_Records::get( $e_id );
ck( 'answers the fields blanked, in FIELDS order', $erased, array( 'name', 'email', 'profile', 'sponsorship', 'answers', 'help_desk' ) );
ck( 'the name reads Erased; the address, the profile and the help desk link are empty; the sponsorship and the answers are empty lists', array( $e_after['name'], $e_after['email'], $e_after['profile'], $e_after['help_desk'], $e_after['sponsorship'], $e_after['answers'] ), array( 'Erased', '', '', '', array(), array() ) );
$kept = array();
foreach ( array( 'key', 'state', 'country', 'since', 'languages', 'expertise', 'hours', 'application', 'airtable' ) as $field ) {
	$kept[ $field ] = $e_after[ $field ] === $e_before[ $field ];
}
ck( 'the key, the state, the country, since, the languages, the expertise, the hours, the application and the Airtable ID are kept', $kept, array_fill_keys( array_keys( $kept ), true ) );
$e_row = wpcpm_test_last( wpcpm_test_mrec_rows( $e_key ) );
ck( 'one row, "Erased.", data erased true, actor 7 on the manager ground', array( count( wpcpm_test_mrec_rows( $e_key ) ), $e_row['message'], $e_row['data'], $e_row['actor'], $e_row['ground'] ), array( 2, 'Erased.', array( 'erased' => true ), 7, 'manager' ) );
ck( 'one action carrying each field blanked', array( count( $GLOBALS['actions'] ), array_keys( $GLOBALS['actions'][0]['args'][1] ?? array() ), $GLOBALS['actions'][0]['args'][1]['name'] ?? null ), array( 1, $erased, array( 'from' => 'Erasable Mentor', 'to' => 'Erased' ) ) );
wpcpm_test_fresh();
$gv_erased = wpcpm_test_mrec_erase( $gv_id, 7 );
ck( 'erase() takes the hours given and the places, a 0 among them, with the name and the address', array( is_array( $gv_erased ) ? $gv_erased : said( $gv_erased ), WPCPM_Mentor_Records::get( $gv_id )['given'] ?? null, WPCPM_Mentor_Records::get( $gv_id )['places'] ?? null ), array( array( 'name', 'email', 'sponsorship', 'answers', 'given', 'places' ), '', '' ) );
$e2_id = WPCPM_Mentor_Records::insert( array( 'key' => 'mntERASE000000002', 'state' => 'active', 'name' => 'Second Erasable' ), 0, 'system' );
wpcpm_test_mrec_erase( $e2_id, 0 );
ck( 'erase() by the system writes its row on the system ground', wpcpm_test_last( wpcpm_test_mrec_rows( 'mntERASE000000002' ) )['ground'], 'system' );
ck( 'erase() refuses an actor that is no whole number, and an unknown post', array( said( wpcpm_test_mrec_erase( $e_id, -3 ) )[0] ?? null, said( wpcpm_test_mrec_erase( 99999, 7 ) )[0] ?? null ), array( 'wpcpm_move_ground', 'wpcpm_mrec_unknown' ) );

$er_key = 'mntERASE000000009';
$er_id  = WPCPM_Mentor_Records::insert( array( 'key' => $er_key, 'state' => 'inactive', 'name' => 'Removed Erasable', 'email' => 'removed@example.org', 'profile' => 'removed-profile', 'sponsorship' => array( 'Sponsored' => 'Yes' ), 'answers' => array( 'Question' => 'Removed answer' ), 'help_desk' => 'https://example.org/removed' ), 0, 'system' );
WPCPM_Mentor_Records::remove( $er_key );
wpcpm_test_fresh();
$er_rows   = count( wpcpm_test_mrec_rows( $er_key ) );
$er_answer = wpcpm_test_mrec_erase( $er_id, 7 );
ck( 'erase() of a removed record: its fields blanked, the name Erased, still removed, one row, one action', array( $er_answer, WPCPM_Mentor_Records::get( $er_id )['name'] ?? null, get_post_status( $er_id ), count( wpcpm_test_mrec_rows( $er_key ) ) - $er_rows, count( $GLOBALS['actions'] ) ), array( array( 'name', 'email', 'profile', 'sponsorship', 'answers', 'help_desk' ), 'Erased', 'wpcpm_removed', 1, 1 ) );
wpcpm_test_fresh();
ck( 'and a second erase() answers array(), with no row and no action', array( wpcpm_test_mrec_erase( $er_id, 7 ), count( wpcpm_test_mrec_rows( $er_key ) ) - $er_rows, count( $GLOBALS['actions'] ) ), array( array(), 1, 0 ) );

// The address is written last: a request cut short at any write before it leaves the address the record is found by.
$ml_make  = static function ( $n ) {
	$fields                                     = mentor_fields( sprintf( 'mntERASELAST%05d', $n ), 0, 'active', array( 'name' => 'Cut Mentor', 'email' => sprintf( 'cut.mentor.%d@example.org', $n ), 'profile' => 'cut-mentor', 'help_desk' => 'https://example.org/help/cut' ) );
	$fields['answers'][ MENTOR_ANYTHING_ELSE ] = 'Cut answer.';

	return WPCPM_Mentor_Records::insert( $fields, 0, 'system' );
};
$ml_part  = static function ( $record ) {
	return array_intersect_key( (array) $record, array_flip( array( 'name', 'email', 'profile', 'sponsorship', 'answers', 'help_desk' ) ) );
};
$ml_twin  = $ml_make( 1 );
$ml_from  = count( $GLOBALS['calls'] );
$ml_order = wpcpm_test_mrec_erase( $ml_twin, 7 );
$ml_keys  = array();
foreach ( array_slice( $GLOBALS['calls'], $ml_from ) as $ml_call ) {
	if ( 'update_post_meta' === $ml_call[0] && (int) $ml_call[1][0] === $ml_twin ) {
		$ml_keys[] = $ml_call[1][1];
	}
}
$ml_done = $ml_part( WPCPM_Mentor_Records::get( $ml_twin ) );
ck( 'erase() writes the record\'s address last of its fields, and still answers them in FIELDS order',
	array( count( $ml_keys ), end( $ml_keys ), $ml_order ),
	array( 6, '_wpcpm_mrec_email', array( 'name', 'email', 'profile', 'sponsorship', 'answers', 'help_desk' ) ) );
$ml_got    = array();
$ml_wanted = array();
foreach ( $ml_keys as $ml_i => $ml_key ) {
	$ml_id                  = $ml_make( 2 + $ml_i );
	$GLOBALS['dies_at_key'] = $ml_key;
	$ml_cut                 = false;
	try {
		wpcpm_test_mrec_erase( $ml_id, 7 );
	} catch ( RuntimeException $ml_stop ) {
		$ml_cut = true;
	}
	$GLOBALS['dies_at_key'] = '';
	$ml_got[ $ml_key ]      = array( $ml_cut, WPCPM_Mentor_Records::get( $ml_id )['email'] ?? null );
	$ml_wanted[ $ml_key ]   = array( true, sprintf( 'cut.mentor.%d@example.org', 2 + $ml_i ) );
}
ck( 'a request cut short at each of erase()\'s writes, up to the address\'s own: the address kept, so the record is found again by it', $ml_got, $ml_wanted );
$ml_id                  = $ml_make( 2 + count( $ml_keys ) );
$GLOBALS['dies_at_key'] = '_wpcpm_log_kind';
$ml_cut                 = false;
try {
	wpcpm_test_mrec_erase( $ml_id, 7 );
} catch ( RuntimeException $ml_stop ) {
	$ml_cut = true;
}
$GLOBALS['dies_at_key'] = '';
ck( 'a request cut short at erase()\'s history row, after the address: every field blank as a whole erasure leaves it', array( $ml_cut, $ml_part( WPCPM_Mentor_Records::get( $ml_id ) ) === $ml_done ), array( true, true ) );

// Every other field first, then the name and the address last: a mentor record stored with no address reads "Erased"
// only once every other field is blank.
ck( 'erase() writes the mentor\'s name and address as its last two fields, in that order',
	array_slice( $ml_keys, -2 ),
	array( WPCPM_Mentor_Records::META_NAME, WPCPM_Mentor_Records::META_EMAIL ) );

$mn_make = static function ( $n ) {
	$fields                                     = mentor_fields( sprintf( 'mntNOADDR%08d', $n ), 0, 'active', array( 'name' => 'No Address Mentor', 'email' => '', 'profile' => 'noaddr-mentor', 'help_desk' => 'https://example.org/help/noaddr' ) );
	$fields['answers'][ MENTOR_ANYTHING_ELSE ] = 'No address answer.';

	return WPCPM_Mentor_Records::insert( $fields, 0, 'system' );
};
$mn_twin = $mn_make( 1 );
$mn_from = count( $GLOBALS['calls'] );
$mn_ans  = wpcpm_test_mrec_erase( $mn_twin, 7 );
$mn_keys = array();
foreach ( array_slice( $GLOBALS['calls'], $mn_from ) as $mn_call ) {
	if ( 'update_post_meta' === $mn_call[0] && (int) $mn_call[1][0] === $mn_twin ) {
		$mn_keys[] = $mn_call[1][1];
	}
}
$mn_done = $ml_part( WPCPM_Mentor_Records::get( $mn_twin ) );
ck( 'erase() of a mentor record stored with no address writes the name last, with no address write, and still answers in FIELDS order',
	array( count( $mn_keys ), in_array( WPCPM_Mentor_Records::META_EMAIL, $mn_keys, true ), end( $mn_keys ), $mn_ans ),
	array( 5, false, WPCPM_Mentor_Records::META_NAME, array( 'name', 'profile', 'sponsorship', 'answers', 'help_desk' ) ) );

$mn_got    = array();
$mn_wanted = array();
foreach ( $mn_keys as $mn_i => $mn_key ) {
	$mn_id                  = $mn_make( 2 + $mn_i );
	$GLOBALS['dies_at_key'] = $mn_key;
	$mn_cut                 = false;
	try {
		wpcpm_test_mrec_erase( $mn_id, 7 );
	} catch ( RuntimeException $mn_stop ) {
		$mn_cut = true;
	}
	$GLOBALS['dies_at_key'] = '';
	$mn_record              = WPCPM_Mentor_Records::get( $mn_id );
	$mn_got[ $mn_key ]      = array( $mn_cut, 'Erased' === ( $mn_record['name'] ?? '' ) );
	$mn_wanted[ $mn_key ]   = array( true, false );
}
ck( 'a mentor record stored with no address, cut short at each of erase()\'s writes: the name is not Erased before the last write finishes',
	$mn_got, $mn_wanted );

$mn_id                  = $mn_make( 2 + count( $mn_keys ) );
$GLOBALS['dies_at_key'] = '_wpcpm_log_kind';
$mn_cut                 = false;
try {
	wpcpm_test_mrec_erase( $mn_id, 7 );
} catch ( RuntimeException $mn_stop ) {
	$mn_cut = true;
}
$GLOBALS['dies_at_key'] = '';
$mn_record              = WPCPM_Mentor_Records::get( $mn_id );
ck( 'the same mentor record cut short at erase()\'s history row, after the last write: every field blank as a whole erasure leaves it',
	array( $mn_cut, $ml_part( $mn_record ) === $mn_done, $mn_record['name'] ?? null ),
	array( true, true, 'Erased' ) );

echo "\n=== A history row nobody's personal value is in ===\n";

$pv_key = 'mntPRIVATE0000001';
$pv_id  = WPCPM_Mentor_Records::insert( array( 'key' => $pv_key, 'state' => 'active', 'name' => 'Marker Name Before', 'email' => 'marker.before@example.org', 'profile' => 'marker-profile-before', 'help_desk' => 'https://example.org/marker-desk-before', 'answers' => array( 'Question' => 'Marker answer before' ) ), 7, 'manager' );
WPCPM_Mentor_Records::patch( $pv_id, array( 'name' => 'Marker Name After', 'email' => 'marker.after@example.org', 'profile' => 'marker-profile-after', 'help_desk' => 'https://example.org/marker-desk-after', 'answers' => array( 'Question' => 'Marker answer after' ) ), 7, 'manager' );
wpcpm_test_mrec_erase( $pv_id, 7 );
$pv_text = serialize( wpcpm_test_mrec_rows( $pv_key ) );
ck( 'three rows, and none holds a value written or blanked', array( count( wpcpm_test_mrec_rows( $pv_key ) ), preg_match_all( '/[Mm]arker/', $pv_text ) ), array( 3, 0 ) );

echo "\n=== A change the history cannot hold did not happen ===\n";

$refuse_row = static function ( callable $write ) {
	wpcpm_test_fresh();
	$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry';
	try {
		$answer = $write();
	} finally {
		$GLOBALS['insert_fails_type'] = '';
	}
	return $answer;
};
$sentence = array( 'wpcpm_mrec_write', 'The mentor record could not be written. Try again in a while.' );

$f_answer = $refuse_row( static function () { return WPCPM_Mentor_Records::insert( array( 'key' => 'mntREFUSED0000001', 'state' => 'active', 'user_id' => 61, 'name' => 'Refused Mentor' ), 7, 'manager' ); } );
$f_posts  = array_values( array_filter( wpcpm_test_mrec_posts(), static function ( $id ) { return 'mntREFUSED0000001' === $GLOBALS['posts'][ $id ]->post_title; } ) );
ck( 'insert(): wpcpm_mrec_write, a post with no meta that no reader answers, no action, the lock let go', array( said( $f_answer ), count( $f_posts ), $GLOBALS['pmeta'][ $f_posts[0] ?? 0 ] ?? array(), WPCPM_Mentor_Records::find_by_key( 'mntREFUSED0000001', true ), WPCPM_Mentor_Records::for_user( 61 ), count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ), array( $sentence, 1, array(), 0, 0, 0, array() ) );

$before_meta = $GLOBALS['pmeta'][ $w_id ];
$before_auth = get_post( $w_id )->post_author;
$p_answer    = $refuse_row( static function () use ( $w_id ) { return WPCPM_Mentor_Records::patch( $w_id, array( 'name' => 'Refused Name', 'hours' => 8, 'answers' => array( 'New' => 'answer' ) ), 7, 'manager' ); } );
ck( 'patch(): wpcpm_mrec_write, every meta row and the author as before, no action, the lock let go', array( said( $p_answer ), $GLOBALS['pmeta'][ $w_id ] === $before_meta, get_post( $w_id )->post_author, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ), array( $sentence, true, $before_auth, 0, array() ) );

$s_answer = $refuse_row( static function () use ( $w_key ) { return WPCPM_Mentor_Records::set_state( $w_key, 'active', array( 'actor' => 7, 'ground' => 'manager' ) ); } );
ck( 'set_state(): wpcpm_mrec_write, every meta row as before, no action, the lock let go', array( said( $s_answer ), $GLOBALS['pmeta'][ $w_id ] === $before_meta, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ), array( $sentence, true, 0, array() ) );

$e3_id     = WPCPM_Mentor_Records::insert( mentor_fields( 'mntERASE000000003', 0, 'active', array( 'name' => 'Third Erasable' ) ), 0, 'system' );
$e3_before = $GLOBALS['pmeta'][ $e3_id ];
$e_answer  = $refuse_row( static function () use ( $e3_id ) { return wpcpm_test_mrec_erase( $e3_id, 7 ); } );
ck( 'erase(): wpcpm_mrec_write, every meta row as before, no action, the lock let go', array( said( $e_answer ), $GLOBALS['pmeta'][ $e3_id ] === $e3_before, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ), array( $sentence, true, 0, array() ) );

// A meta write refused part way: what was written before it is put back, and nothing is announced.
wpcpm_test_fresh();
$part_meta = $GLOBALS['pmeta'][ $w_id ];
$part_rows = count( wpcpm_test_mrec_rows( $w_key ) );
$GLOBALS['meta_fails_key'] = '_wpcpm_mrec_hours';
$part      = WPCPM_Mentor_Records::patch( $w_id, array( 'name' => 'Part Written Name', 'hours' => 13 ), 7, 'manager' );
$GLOBALS['meta_fails_key'] = '';
ck( 'a write refused part way: wpcpm_mrec_write, the meta as before, no row, no action, no lock left', array( said( $part ), $GLOBALS['pmeta'][ $w_id ] === $part_meta, count( wpcpm_test_mrec_rows( $w_key ) ) - $part_rows, count( $GLOBALS['actions'] ), wpcpm_test_mrec_locks() ), array( $sentence, true, 0, 0, array() ) );

// The row refused and a put-back write refused too: the field that stayed changed is the refusal's data, and the
// action announces it, as WPCPM_Enrollments announces a partial write.
$stay_meta = $GLOBALS['pmeta'][ $w_id ];
$stay_rows = count( wpcpm_test_mrec_rows( $w_key ) );
$stay      = $refuse_row(
	static function () use ( $w_id ) {
		$GLOBALS['meta_fails_nth'] = array( '_wpcpm_mrec_hours', 2 );
		try {
			return WPCPM_Mentor_Records::patch( $w_id, array( 'name' => 'Stayed Name', 'hours' => 14 ), 7, 'manager' );
		} finally {
			unset( $GLOBALS['meta_fails_nth'] );
		}
	}
);
$stay_pair = array( 'hours' => array( 'from' => $stay_meta['_wpcpm_mrec_hours'], 'to' => 14 ) );
ck( 'a put-back refused: wpcpm_mrec_write carrying the field that stayed changed', array( said( $stay ), $stay instanceof WP_Error ? $stay->get_error_data() : null ), array( $sentence, array( 'changes' => $stay_pair ) ) );
ck( 'the name put back, the hours stayed, no row, one action announcing the hours, after the lock', array( get_post_meta( $w_id, '_wpcpm_mrec_name', true ) === $stay_meta['_wpcpm_mrec_name'], get_post_meta( $w_id, '_wpcpm_mrec_hours', true ), count( wpcpm_test_mrec_rows( $w_key ) ) - $stay_rows, array_map( static function ( $a ) { return array( $a['hook'], $a['args'], $a['locks'] ); }, $GLOBALS['actions'] ) ), array( true, '14', 0, array( array( 'wpcpm_mentor_rec_changed', array( $w_key, $stay_pair, 7 ), array() ) ) ) );
update_post_meta( $w_id, '_wpcpm_mrec_hours', $stay_meta['_wpcpm_mrec_hours'] );

echo "\n=== Two writers at once ===\n";

$GLOBALS['opts'][ $w_lock ] = (string) ( time() + 600 );
foreach (
	array(
		'patch()'     => static function () use ( $w_id ) { return WPCPM_Mentor_Records::patch( $w_id, array( 'hours' => 11 ), 7, 'manager' ); },
		'set_state()' => static function () use ( $w_key ) { return WPCPM_Mentor_Records::set_state( $w_key, 'active', array( 'actor' => 7, 'ground' => 'manager' ) ); },
		'blank_address()' => static function () use ( $w_id, $b_email ) { return WPCPM_Mentor_Records::blank_address( $w_id, $b_email, 7, 'manager' ); },
		'erase()'     => static function () use ( $w_id ) { return wpcpm_test_mrec_erase( $w_id, 7 ); },
	) as $writer => $write
) {
	wpcpm_test_fresh();
	$rows_before = wpcpm_test_audit_count();
	ck( $writer . ' of a key whose lock another holds: wpcpm_mrec_locked, writing nothing', array( said( $write() )[0] ?? null, wpcpm_test_mrec_writes(), wpcpm_test_audit_count() - $rows_before, count( $GLOBALS['actions'] ) ), array( 'wpcpm_mrec_locked', 0, 0, 0 ) );
}
unset( $GLOBALS['opts'][ $w_lock ] );

echo "\n=== An account deleted: release_account() ===\n";

// The method is called through this, so a site without it fails each check below rather than stopping the suite.
$release = static function ( ...$args ) {
	return is_callable( array( 'WPCPM_Mentor_Records', 'release_account' ) ) ? WPCPM_Mentor_Records::release_account( ...$args ) : new WP_Error( 'wpcpm_test_missing', 'release_account() is not there' );
};
$r_said  = 'The mentor\'s account was deleted, so nobody holds this mentor record now.';

$r_live      = WPCPM_Mentor_Records::insert( mentor_fields( 'mntRELEASE0000001', 471, 'active', array( 'since' => 1772359200 ) ), 0, 'system' );
$r_before    = WPCPM_Mentor_Records::get( $r_live );
$r_rows      = count( wpcpm_test_mrec_rows( 'mntRELEASE0000001' ) );
wpcpm_test_fresh();
$r_answer    = $release( $r_live, 7, 'manager' );
$r_after     = WPCPM_Mentor_Records::get( $r_live );
$r_order     = array();
foreach ( $GLOBALS['calls'] as $r_call ) {
	if ( 'wp_insert_post' === $r_call[0] && 'wpcpm_audit_entry' === ( $r_call[1]['post_type'] ?? '' ) ) {
		$r_order[] = 'row';
	} elseif ( 'wp_update_post' === $r_call[0] && (int) ( $r_call[1]['ID'] ?? 0 ) === $r_live ) {
		$r_order[] = 'author ' . ( $r_call[1]['post_author'] ?? '?' );
	}
}
ck( 'a live record: true, the author 0, every field and the state as they were', array( $r_answer, $r_after['user_id'] ?? null, array_diff_key( (array) $r_after, array( 'user_id' => 1 ) ) === array_diff_key( (array) $r_before, array( 'user_id' => 1 ) ) ), array( true, 0, true ) );
ck( 'one row, the row before the author: mentor_rec_changed, the sentence, data exactly the account taken off, actor 7 on the manager ground', array( count( wpcpm_test_mrec_rows( 'mntRELEASE0000001' ) ) - $r_rows, wpcpm_test_last( wpcpm_test_mrec_rows( 'mntRELEASE0000001' ) ), $r_order ), array( 1, array( 'kind' => 'mentor_rec_changed', 'subject' => 'mntRELEASE0000001', 'actor' => 7, 'ground' => 'manager', 'message' => $r_said, 'data' => array( 'account' => false ) ), array( 'row', 'author 0' ) ) );
ck( 'one wpcpm_mentor_rec_changed, user_id from the account to 0, after the lock is let go', array_map( static function ( $a ) { return array( $a['hook'], $a['args'], $a['locks'] ); }, $GLOBALS['actions'] ), array( array( 'wpcpm_mentor_rec_changed', array( 'mntRELEASE0000001', array( 'user_id' => array( 'from' => 471, 'to' => 0 ) ), 7 ), array() ) ) );
ck( 'for_user() of the account finds it no more', WPCPM_Mentor_Records::for_user( 471 ), 0 );

wpcpm_test_fresh();
ck( 'an author already 0: true, with no write, no row and no action', array( $release( $r_live, 7, 'manager' ), wpcpm_test_mrec_writes(), count( wpcpm_test_mrec_rows( 'mntRELEASE0000001' ) ) - $r_rows, $GLOBALS['actions'] ), array( true, 0, 1, array() ) );

$r_removed = WPCPM_Mentor_Records::insert( mentor_fields( 'mntRELEASE0000003', 473, 'inactive' ), 0, 'system' );
WPCPM_Mentor_Records::remove( 'mntRELEASE0000003' );
$r_rows = count( wpcpm_test_mrec_rows( 'mntRELEASE0000003' ) );
wpcpm_test_fresh();
ck( 'a removed record: true, the author 0, still removed, no row and no action', array( $release( $r_removed, 0, 'system' ), WPCPM_Mentor_Records::get( $r_removed )['user_id'] ?? null, get_post_status( $r_removed ), count( wpcpm_test_mrec_rows( 'mntRELEASE0000003' ) ) - $r_rows, $GLOBALS['actions'] ), array( true, 0, 'wpcpm_removed', 0, array() ) );

$r_refused = WPCPM_Mentor_Records::insert( mentor_fields( 'mntRELEASE0000004', 474 ), 0, 'system' );
$r_rows    = count( wpcpm_test_mrec_rows( 'mntRELEASE0000004' ) );
$r_answer  = $refuse_row( static function () use ( $release, $r_refused ) { return $release( $r_refused, 7, 'manager' ); } );
ck( 'a row the log refuses: wpcpm_mrec_write, nothing written, the author as it was, no action, no lock left', array( said( $r_answer ), wpcpm_test_mrec_writes(), get_post( $r_refused )->post_author, count( wpcpm_test_mrec_rows( 'mntRELEASE0000004' ) ) - $r_rows, $GLOBALS['actions'], wpcpm_test_mrec_locks() ), array( array( 'wpcpm_mrec_write', 'The mentor record could not be written. Try again in a while.' ), 0, '474', 0, array(), array() ) );

$r_held = WPCPM_Mentor_Records::insert( mentor_fields( 'mntRELEASE0000005', 475 ), 0, 'system' );
$GLOBALS['opts']['wpcpm_mrec_mntRELEASE0000005'] = (string) ( time() + 600 );
wpcpm_test_fresh();
ck( 'a lock another request holds: wpcpm_mrec_locked, nothing written, no action', array( said( $release( $r_held, 7, 'manager' ) )[0] ?? null, wpcpm_test_mrec_writes(), get_post( $r_held )->post_author, $GLOBALS['actions'] ), array( 'wpcpm_mrec_locked', 0, '475', array() ) );
unset( $GLOBALS['opts']['wpcpm_mrec_mntRELEASE0000005'] );

wpcpm_test_fresh();
ck(
	'an unknown record, a post of another type, an actor that is no whole number, a ground no row can carry: each refused, nothing written',
	array(
		said( $release( 999999, 7, 'manager' ) )[0] ?? null,
		said( $release( wpcpm_test_last( array_keys( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type; } ) ) ), 7, 'manager' ) )[0] ?? null,
		said( $release( $r_held, 'x', 'manager' ) )[0] ?? null,
		said( $release( $r_held, 7, 'nobody' ) )[0] ?? null,
		wpcpm_test_mrec_writes(),
		get_post( $r_held )->post_author,
	),
	array( 'wpcpm_mrec_unknown', 'wpcpm_mrec_unknown', 'wpcpm_move_ground', 'wpcpm_audit_ground', 0, '475' )
);

ck( 'the writer documentation names the account release', false !== strpos( (string) file_get_contents( $class_file ), '`set_state()`, `erase()`, `release_account()`' ), true );
ck( 'the mentor lock name is supplied by its store', is_callable( array( 'WPCPM_Mentor_Records', 'lock_name' ) ) ? WPCPM_Mentor_Records::lock_name( 'mntRELEASE0000005' ) : null, 'wpcpm_mrec_mntRELEASE0000005' );
$r_locked = WPCPM_Mentor_Records::insert( mentor_fields( 'mntRELEASE0000006', 476 ), 0, 'system' );
$r_rows = count( wpcpm_test_mrec_rows( 'mntRELEASE0000006' ) );
wpcpm_test_fresh();
$r_result = WPCPM_Mentor_Records::with_lock( 'mntRELEASE0000006', static function () use ( $r_locked ) {
    return is_callable( array( 'WPCPM_Mentor_Records', 'release_account_locked' ) ) ? WPCPM_Mentor_Records::release_account_locked( $r_locked, 7, 'manager' ) : null;
} );
ck( 'release under a caller held lock takes no second lock and defers its action', array( $r_result, get_post( $r_locked )->post_author, count( wpcpm_test_mrec_rows( 'mntRELEASE0000006' ) ) - $r_rows, $GLOBALS['actions'], wpcpm_test_mrec_locks() ), array( array( 'key' => 'mntRELEASE0000006', 'from' => 476 ), '0', 1, array(), array() ) );

$r_callers = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $r_file ) {
	if ( 'php' === $r_file->getExtension() && realpath( (string) $r_file ) !== realpath( $class_file ) && 1 === preg_match( '/WPCPM_Mentor_Records::release_account_locked\s*\(/', (string) file_get_contents( (string) $r_file ) ) ) {
		$r_callers[] = substr( (string) $r_file, strlen( WPCPM_PLUGIN_DIR ) );
	}
}
ck( 'release_account_locked() is called by the coordinated account release alone', $r_callers, array( 'includes/modules/class-wpcpm-enrollments.php' ) );

echo "\n=== Off: who calls the writers ===\n";

$callers = array();
$it      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( 'php' !== $file->getExtension() || realpath( (string) $file ) === realpath( $class_file ) ) {
		continue;
	}
	if ( 1 === preg_match( '/WPCPM_Mentor_Records::(insert|patch|set_state|blank_address|erase)\s*\(/', (string) file_get_contents( (string) $file ) ) ) {
		$callers[] = substr( (string) $file, strlen( WPCPM_PLUGIN_DIR ) );
	}
}
sort( $callers );
// Widened by each task that calls a writer, naming itself. The accounts' class writes the address alone, when its
// person changes it on their account: it asks the setting and the freeze first (bin/test-people-accounts.php).
// The hours' class writes the hours a mentor gave alone, as the mentor saves them (bin/test-mentor-hours.php).
// The places' class writes how many students a mentor can take alone, as the mentor saves it (bin/test-mentor-places.php).
ck( 'no file under includes/ but this class, the activation, the mentor card, the mentor\'s hours and places, the accounts\' class and the eraser of WordPress\'s privacy tools call insert(), patch(), set_state(), blank_address() or erase()', $callers, array( 'includes/modules/class-wpcpm-mentor-activation.php', 'includes/modules/class-wpcpm-mentor-card.php', 'includes/modules/class-wpcpm-mentor-hours.php', 'includes/modules/class-wpcpm-mentor-places.php', 'includes/modules/class-wpcpm-people-accounts.php', 'includes/modules/class-wpcpm-people-privacy.php' ) );

$blankers = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( 'php' === $file->getExtension() && 1 === preg_match( '/blank_address\s*\(/', (string) file_get_contents( (string) $file ) ) ) {
		$blankers[] = substr( (string) $file, strlen( WPCPM_PLUGIN_DIR ) );
	}
}
sort( $blankers );
ck( 'blank_address() is named by its class and the eraser of WordPress\'s privacy tools only', $blankers, array( 'includes/modules/class-wpcpm-mentor-records.php', 'includes/modules/class-wpcpm-people-privacy.php' ) );

ck( 'and still no email, no Airtable request, no HTTP request, no option write', array( $GLOBALS['mails'], WPCPM_Airtable::$asked, $GLOBALS['remote'], wpcpm_test_calls( 'update_option' ), $GLOBALS['wpdb']->unmodeled ), array( array(), array(), array(), 0, array() ) );


$guard_fields = mentor_fields( 'mntGUARD000000000', 9901 );
foreach ( array( true, false ) as $held ) {
	$GLOBALS['users'][9901] = (object) array( 'ID' => 9901, 'user_email' => 'guard@example.org' );
	if ( $held ) {
		$guard_token = WPCPM_Lock::take( 'wpcpm_account_delete_9901', 30 );
	} else {
		unset( $GLOBALS['users'][9901] );
		$GLOBALS['guard_user_copies'][9901] = (object) array( 'ID' => 9901 );
	}
	$guard_saved = array( $GLOBALS['posts'], $GLOBALS['pmeta'] );
	$guard_before = serialize( $guard_saved );
	$guard_result = WPCPM_Mentor_Records::insert( $guard_fields );
	ck( 'insert refuses a held guard or a missing account before any write', array( is_wp_error( $guard_result ) ? $guard_result->get_error_code() : null, serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $guard_before ), array( $held ? 'wpcpm_mrec_locked' : 'wpcpm_mrec_write', true ) );
	if ( $held ) {
		WPCPM_Lock::release( 'wpcpm_account_delete_9901', $guard_token );
	}
	unset( $GLOBALS['guard_user_copies'][9901] );
	list( $GLOBALS['posts'], $GLOBALS['pmeta'] ) = unserialize( $guard_before );
	$GLOBALS['pcopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['qcopies'] = array();
}
$guard_fields = mentor_fields( 'mntGUARD000000001', 9901 );
foreach ( array( true, false ) as $held ) {
	$GLOBALS['users'][9901] = (object) array( 'ID' => 9901, 'user_email' => 'guard@example.org' );
	if ( $held ) {
		$guard_token = WPCPM_Lock::take( 'wpcpm_account_delete_9901', 30 );
	} else {
		unset( $GLOBALS['users'][9901] );
		$GLOBALS['guard_user_copies'][9901] = (object) array( 'ID' => 9901 );
	}
	$guard_saved = array( $GLOBALS['posts'], $GLOBALS['pmeta'] );
	$guard_before = serialize( $guard_saved );
	$guard_result = WPCPM_Mentor_Records::fill( $guard_fields, 'guard' );
	ck( 'fill refuses a held guard or a missing account before any write', array( is_wp_error( $guard_result ) ? $guard_result->get_error_code() : null, serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $guard_before ), array( $held ? 'wpcpm_mrec_locked' : 'wpcpm_mrec_write', true ) );
	if ( $held ) {
		WPCPM_Lock::release( 'wpcpm_account_delete_9901', $guard_token );
	}
	unset( $GLOBALS['guard_user_copies'][9901] );
	list( $GLOBALS['posts'], $GLOBALS['pmeta'] ) = unserialize( $guard_before );
	$GLOBALS['pcopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['qcopies'] = array();
}

echo "\n=== A writer lets go of the answers kept in this request ===\n";

// From here on WordPress says when a post was written, so the answers are kept. Another request's write does not move the
// value this one holds.
if ( ! function_exists( 'wp_cache_get_last_changed' ) ) {
	function wp_cache_get_last_changed( $group ) { return '0.1 100'; }
}
$kept_key = 'mntLETGO000000001';
$kept_id  = WPCPM_Mentor_Records::fill( mentor_fields( $kept_key, 0 ), 'guard' )['post_id'];
$kept_was = WPCPM_Mentor_Records::find_by_key( $kept_key );
$GLOBALS['pmeta'][ $kept_id ][ WPCPM_Mentor_Records::META_KEY ] = 'mntLETGO000000002';
$kept_old = WPCPM_Mentor_Records::find_by_key( $kept_key );
$kept_now = WPCPM_Mentor_Records::patch( $kept_id, array(), 0, 'manager' );
ck( 'the key another request took off a record still finds it, until a writer reads the record under its lock', array( $kept_was, $kept_old, $kept_now, WPCPM_Mentor_Records::find_by_key( $kept_key ) ), array( $kept_id, $kept_id, array(), 0 ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
