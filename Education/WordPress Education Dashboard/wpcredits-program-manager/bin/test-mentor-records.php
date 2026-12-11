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
 * - **Nothing leaves the site:** no email, no Airtable request, no lock, no history row.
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
	public $post_name   = '';
	public $post_author = '0';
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

function get_userdata( $id ) {
	return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_insert_post', $postarr );

	if ( ! empty( $GLOBALS['insert_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name' ) as $field ) {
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

	foreach ( array( 'post_title', 'post_status', 'post_name' ) as $field ) {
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

function get_post_meta( $id, $key = '', $single = false ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : '';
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

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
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
	if ( 'source' === $field ) {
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
	$expected_get[ $field ] = 'source' === $field ? $source : $expected_meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ];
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
	'the class names no mail, no Airtable, no HTTP, no lock, no audit, no action, no option, no status registration, no trash, and never any',
	array(
		'wp_mail'                 => false !== strpos( $code, 'wp_mail' ),
		'WPCPM_Airtable'          => false !== strpos( $code, 'WPCPM_Airtable' ),
		'wp_remote_'              => false !== strpos( $code, 'wp_remote_' ),
		'WPCPM_Lock'              => false !== strpos( $code, 'WPCPM_Lock' ),
		'WPCPM_Institution_Audit' => false !== strpos( $code, 'WPCPM_Institution_Audit' ),
		'do_action'               => false !== strpos( $code, 'do_action' ),
		'option'                  => 1 === preg_match( '/\b(update|add|delete)_option\s*\(/', $code ),
		'register_post_status'    => false !== strpos( $code, 'register_post_status' ),
		'wp_trash_post'           => false !== strpos( $code, 'wp_trash_post' ),
		'any'                     => false !== strpos( $code, "'any'" ),
	),
	array(
		'wp_mail'                 => false,
		'WPCPM_Airtable'          => false,
		'wp_remote_'              => false,
		'WPCPM_Lock'              => false,
		'WPCPM_Institution_Audit' => false,
		'do_action'               => false,
		'option'                  => false,
		'register_post_status'    => false,
		'wp_trash_post'           => false,
		'any'                     => false,
	)
);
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

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
